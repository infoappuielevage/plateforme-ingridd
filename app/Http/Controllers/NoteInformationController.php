<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Document;
use App\Models\NoteInformation;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Gestion des notes d'information — EXACT MIROIR
 * d'App\Http\Controllers\CourrierDepartController (même structure, demande
 * explicite du client : "même structure que le courrier de départ", y
 * compris pour le fichier joint optionnel `document_id`), voir le docblock
 * de CourrierArriveeController pour le contexte complet. `destinataire` est
 * ici `destinataire_service` (une note d'information vise souvent un
 * service entier).
 *
 * typeDocument() réutilise directement le code NOTE_INFORMATION déjà
 * présent dans le référentiel (libellé déjà "Note d'information") plutôt
 * qu'un nouveau code dédié — voir le docblock de
 * database/seeders/TypeDocumentSeeder.php (même principe que SYLLABUS_FILIERES
 * avant lui).
 */
class NoteInformationController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('notes_information', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        $anneeFiltre = $request->integer('annee') ?: null;
        // Filtres supplémentaires — demande explicite du client ("ajoute
        // d'autre filtres... pour faciliter les recherches"), EXACT MIROIR
        // de CourrierDepartController::index() : recherche libre (n°
        // d'ordre, destinataire/service, objet, observation), plage de
        // dates, et état du fichier joint (déposé/vide).
        $recherche = trim((string) $request->string('recherche'));
        $dateNoteDebut = $request->date('date_note_debut');
        $dateNoteFin = $request->date('date_note_fin');
        $fichierFiltre = $request->string('fichier')->toString();

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'date_note', 'desc');

        $notes = NoteInformation::query()
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($dateNoteDebut, fn ($q) => $q->whereDate('date_note', '>=', $dateNoteDebut))
            ->when($dateNoteFin, fn ($q) => $q->whereDate('date_note', '<=', $dateNoteFin))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(function ($sousRequete) use ($recherche) {
                    $sousRequete->where('numero_ordre', 'like', "%{$recherche}%")
                        ->orWhere('destinataire_service', 'like', "%{$recherche}%")
                        ->orWhere('objet', 'like', "%{$recherche}%")
                        ->orWhere('observation', 'like', "%{$recherche}%");
                });
            });

        $this->appliquerTri($notes, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $notes = $notes->paginate(15)->withQueryString();

        return view('gestion.notes-information.index', [
            'notes' => $notes,
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'recherche' => $recherche,
            'dateNoteDebut' => $dateNoteDebut?->toDateString(),
            'dateNoteFin' => $dateNoteFin?->toDateString(),
            'fichierFiltre' => $fichierFiltre,
            'anneesDisponibles' => NoteInformation::query()->distinct()->orderByDesc('annee')->pluck('annee'),
            'corbeillePeutEtreVidee' => $corbeille && NoteInformation::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, string> */
    protected function colonnesTriables(): array
    {
        return [
            'annee' => 'annee',
            'numero_ordre' => 'numero_ordre',
            'date_note' => 'date_note',
            'destinataire_service' => 'destinataire_service',
            'fichier' => 'document_id',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('notes_information', 'create'), 403);

        return view('gestion.notes-information.form', [
            'note' => null,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    /**
     * Fichier joint FACULTATIF dès la création — EXACT MIROIR de
     * CourrierDepartController::store() (demande explicite du client,
     * "lors de la creation du courrier on puisse ajouter le fichier
     * directement", étendue aux notes d'information). Validé AVANT
     * NoteInformation::create() ci-dessous (voir validerFichier()) : jamais
     * de fiche orpheline créée puis bloquée sur un fichier invalide.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $fichierValide = $request->hasFile('fichier') ? $this->validerFichier($request) : null;

        $note = NoteInformation::create($donnees);

        if ($fichierValide) {
            $document = $this->enregistrerDocument($fichierValide['fichier'], $note);
            $note->update(['document_id' => $document->id]);
        }

        return redirect()->route('gestion.notes-information.show', $note)->with('succes', "Note d'information enregistrée.");
    }

    public function show(NoteInformation $note): View
    {
        $note->load(['creePar', 'document']);

        return view('gestion.notes-information.show', [
            'note' => $note,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function edit(NoteInformation $note): View
    {
        abort_unless(ResourceAccess::can('notes_information', 'edit'), 403);

        return view('gestion.notes-information.form', ['note' => $note]);
    }

    public function update(Request $request, NoteInformation $note): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'edit'), 403);

        $note->update($this->valider($request, $note));

        return redirect()->route('gestion.notes-information.show', $note)->with('succes', "Note d'information modifiée.");
    }

    public function destroy(NoteInformation $note): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'delete'), 403);

        $note->delete();
        $this->mettreDocumentALaCorbeille($note);

        return redirect()->route('gestion.notes-information.index')->with('succes', "Note d'information mise à la corbeille.");
    }

    public function restore(int $note): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'delete'), 403);

        $trouve = NoteInformation::onlyTrashed()->findOrFail($note);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', "Note d'information restaurée.");
    }

    public function forceDestroy(int $note): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'delete_definitif'), 403);

        $trouve = NoteInformation::onlyTrashed()->findOrFail($note);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.notes-information.index', ['corbeille' => 1])->with('succes', "Note d'information supprimée définitivement.");
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'delete_definitif'), 403);

        $notes = NoteInformation::onlyTrashed()->get();

        foreach ($notes as $note) {
            if ($note->document_id) {
                Document::query()->find($note->document_id)?->delete();
            }

            $note->forceDelete();
        }

        return redirect()
            ->route('gestion.notes-information.index', ['corbeille' => 1])
            ->with('succes', $notes->count()." note(s) d'information supprimée(s) définitivement.");
    }

    /** @return array{supprimes: int, ignores: int} */
    public function purgerAnciennes(int $jours): array
    {
        $notes = NoteInformation::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($notes as $note) {
            if ($note->document_id) {
                Document::query()->find($note->document_id)?->delete();
            }

            $note->forceDelete();
        }

        return ['supprimes' => $notes->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'delete'), 403);

        $donnees = $request->validate([
            'notes_information' => ['required', 'array', 'min:1'],
            'notes_information.*' => ['integer'],
        ]);

        $notes = NoteInformation::query()->whereIn('id', $donnees['notes_information'])->get();

        foreach ($notes as $note) {
            $note->delete();
            $this->mettreDocumentALaCorbeille($note);
        }

        return back()->with('succes', $notes->count()." note(s) d'information mise(s) à la corbeille.");
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'delete'), 403);

        $donnees = $request->validate([
            'notes_information' => ['required', 'array', 'min:1'],
            'notes_information.*' => ['integer'],
        ]);

        $notes = NoteInformation::onlyTrashed()->whereIn('id', $donnees['notes_information'])->get();

        foreach ($notes as $note) {
            $note->restore();
            $this->restaurerDocument($note);
        }

        return back()->with('succes', $notes->count()." note(s) d'information restaurée(s).");
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'notes_information' => ['required', 'array', 'min:1'],
            'notes_information.*' => ['integer'],
        ]);

        $notes = NoteInformation::onlyTrashed()->whereIn('id', $donnees['notes_information'])->get();

        foreach ($notes as $note) {
            if ($note->document_id) {
                Document::query()->find($note->document_id)?->delete();
            }

            $note->forceDelete();
        }

        return back()->with('succes', $notes->count()." note(s) d'information supprimée(s) définitivement.");
    }

    /** Dépose (ou remplace) le fichier joint — EXACT MIROIR de CourrierDepartController::uploaderFichier(). */
    public function uploaderFichier(Request $request, NoteInformation $note): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($note->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $note);

        $ancienDocumentId = $note->document_id;
        $note->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(NoteInformation $note): RedirectResponse
    {
        abort_unless(ResourceAccess::can('notes_information', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($note->document);
        if ($reponse) {
            return $reponse;
        }

        if ($note->document_id) {
            Document::query()->find($note->document_id)?->delete();
            $note->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?NoteInformation $note = null): array
    {
        return $request->validate([
            'annee' => ['required', 'integer', 'min:2000', 'max:'.now()->year],
            // Unique PAR ANNÉE — EXACT MIROIR de CourrierDepartController::valider().
            // BUG CORRIGÉ ICI : même correction que CourrierDepartController
            // (l'unicité ignorait les lignes à la corbeille, alors que la
            // table n'a plus de contrainte unique brute en base).
            'numero_ordre' => [
                'required', 'string', 'max:50',
                Rule::unique('notes_information', 'numero_ordre')
                    ->where(fn ($q) => $q->where('annee', $request->input('annee'))->whereNull('deleted_at'))
                    ->ignore($note?->id),
            ],
            'date_note' => ['required', 'date', 'before_or_equal:today'],
            'destinataire_service' => ['required', 'string', 'max:200'],
            'objet' => ['required', 'string', 'max:2000'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR de CourrierDepartController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(NoteInformation $note): void
    {
        if (! $note->document_id) {
            return;
        }

        $document = Document::query()->find($note->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(NoteInformation $note): void
    {
        if ($note->document_id) {
            Document::onlyTrashed()->find($note->document_id)?->restore();
        }
    }

    /**
     * Valide le fichier envoyé — EXACT MIROIR de
     * CourrierDepartController::validerFichier(), extrait de l'ancien
     * creerDocumentDepose() pour être appelable SANS avoir encore de
     * App\Models\NoteInformation en base (voir store() ci-dessus).
     *
     * @return array{fichier: \Illuminate\Http\UploadedFile}
     */
    protected function validerFichier(Request $request): array
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"NOTE_INFORMATION\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;
        $mimesAutorises = TypesFichiers::mimesPour($parametres->types_fichiers_autorises);

        return $request->validate([
            'fichier' => [
                'required',
                'file',
                'max:'.$tailleMaxKo,
                Rule::when(! empty($mimesAutorises), ['mimetypes:'.implode(',', $mimesAutorises)]),
            ],
        ]);
    }

    /** Crée le App\Models\Document à partir d'un fichier déjà validé — EXACT MIROIR de CourrierDepartController::enregistrerDocument(). */
    protected function enregistrerDocument(\Illuminate\Http\UploadedFile $fichierUploade, NoteInformation $note): Document
    {
        $type = $this->typeDocument();
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => "Note d'information ".$note->annee.' — '.$note->numero_ordre,
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Dépose (ou remplace) le fichier joint depuis la fiche — EXACT MIROIR de CourrierDepartController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, NoteInformation $note): Document
    {
        $donnees = $this->validerFichier($request);

        return $this->enregistrerDocument($donnees['fichier'], $note);
    }

    /** Type de document NOTE_INFORMATION — réutilise le code déjà existant, voir le docblock de la classe. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'NOTE_INFORMATION')->first();
    }
}
