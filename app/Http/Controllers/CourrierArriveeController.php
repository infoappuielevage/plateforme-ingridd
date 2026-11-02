<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\CourrierArrivee;
use App\Models\Document;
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
 * Gestion des courriers — volet "Arrivée", demande explicite du client
 * ("revons sur... la gestion des courrier d'arrivé (elle se fait par année;
 * la date d'arrivée, date et N° de la correspondance, Expéditeur, objet,
 * service de destination)"). Remplace l'ancien mécanisme "COURRIER" épinglé
 * au Secrétariat (voir
 * database/migrations/2026_11_03_000001_retirer_courrier_note_information_du_secretariat.php).
 *
 * `document_id` : fichier joint OPTIONNEL — demande explicite du client, qui
 * est revenu sur le choix initial "sans document" (voir le docblock de
 * database/migrations/2026_11_04_000001_add_document_id_to_courriers_arrivee_table.php) :
 * un enregistrement peut rester une simple ligne de registre, mais peut
 * désormais aussi recevoir le scan/la photo du courrier reçu, EXACT MIROIR
 * du principe déjà en place sur App\Http\Controllers\ClassementMesriController
 * et consorts (uploaderFichier()/supprimerFichier()/typeDocument() ci-dessous).
 *
 * Plusieurs courriers par année (contrairement à App\Models\EtatFinancier,
 * un seul enregistrement par année) : `annee` n'est donc pas unique, juste un
 * filtre de classement (voir index()) — EXACT MIROIR du principe de
 * numérotation "par année" repris par App\Http\Controllers\
 * CourrierDepartController/NoteInformationController.
 */
class CourrierArriveeController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        $anneeFiltre = $request->integer('annee') ?: null;
        // Filtres supplémentaires — demande explicite du client ("ajoute
        // d'autre filtres... pour faciliter les recherches") : une
        // recherche libre (sur l'expéditeur, le n° de correspondance,
        // l'objet et le service de destination à la fois, pour ne pas
        // obliger l'utilisateur à savoir dans quel champ chercher), une
        // plage de dates sur la date d'arrivée, et l'état du fichier joint
        // (déposé/vide) — même principe que le filtre "Recherche"
        // d'App\Http\Controllers\PvSoutenanceController::index() et que le
        // filtre "Fichier" d'App\Http\Controllers\ClassementMesriController::index().
        $recherche = trim((string) $request->string('recherche'));
        $dateArriveeDebut = $request->date('date_arrivee_debut');
        $dateArriveeFin = $request->date('date_arrivee_fin');
        $fichierFiltre = $request->string('fichier')->toString();

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'date_arrivee', 'desc');

        $courriers = CourrierArrivee::query()
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($dateArriveeDebut, fn ($q) => $q->whereDate('date_arrivee', '>=', $dateArriveeDebut))
            ->when($dateArriveeFin, fn ($q) => $q->whereDate('date_arrivee', '<=', $dateArriveeFin))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(function ($sousRequete) use ($recherche) {
                    $sousRequete->where('expediteur', 'like', "%{$recherche}%")
                        ->orWhere('numero_correspondance', 'like', "%{$recherche}%")
                        ->orWhere('objet', 'like', "%{$recherche}%")
                        ->orWhere('service_destination', 'like', "%{$recherche}%");
                });
            });

        $this->appliquerTri($courriers, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $courriers = $courriers->paginate(15)->withQueryString();

        return view('gestion.courriers-arrivee.index', [
            'courriers' => $courriers,
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'recherche' => $recherche,
            'dateArriveeDebut' => $dateArriveeDebut?->toDateString(),
            'dateArriveeFin' => $dateArriveeFin?->toDateString(),
            'fichierFiltre' => $fichierFiltre,
            // Liste des années déjà utilisées (hors corbeille), pour le filtre
            // — jamais figée dans le code, un nouveau courrier peut toujours
            // ouvrir une nouvelle année.
            'anneesDisponibles' => CourrierArrivee::query()->distinct()->orderByDesc('annee')->pluck('annee'),
            'corbeillePeutEtreVidee' => $corbeille && CourrierArrivee::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, string> */
    protected function colonnesTriables(): array
    {
        return [
            'annee' => 'annee',
            'date_arrivee' => 'date_arrivee',
            'date_correspondance' => 'date_correspondance',
            'numero_correspondance' => 'numero_correspondance',
            'expediteur' => 'expediteur',
            'service_destination' => 'service_destination',
            'fichier' => 'document_id',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'create'), 403);

        return view('gestion.courriers-arrivee.form', [
            'courrier' => null,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    /**
     * Fichier joint FACULTATIF dès la création (demande explicite du client,
     * "lors de la creation du courrier on puisse ajouter le fichier
     * directement") — auparavant, le dépôt n'était possible qu'en un second
     * temps depuis la fiche (uploaderFichier() ci-dessous, toujours
     * disponible pour déposer/remplacer après coup).
     *
     * Le fichier est validé AVANT CourrierArrivee::create() ci-dessous (voir
     * validerFichier()) : si le fichier est refusé (taille/format), la
     * requête échoue avant même que la fiche de registre existe — jamais de
     * fiche orpheline créée puis bloquée sur un fichier invalide.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $fichierValide = $request->hasFile('fichier') ? $this->validerFichier($request) : null;

        $courrier = CourrierArrivee::create($donnees);

        if ($fichierValide) {
            $document = $this->enregistrerDocument($fichierValide['fichier'], $courrier);
            $courrier->update(['document_id' => $document->id]);
        }

        return redirect()->route('gestion.courriers-arrivee.show', $courrier)->with('succes', 'Courrier arrivée enregistré.');
    }

    public function show(CourrierArrivee $courrier): View
    {
        $courrier->load(['creePar', 'document']);

        return view('gestion.courriers-arrivee.show', [
            'courrier' => $courrier,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function edit(CourrierArrivee $courrier): View
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'edit'), 403);

        return view('gestion.courriers-arrivee.form', ['courrier' => $courrier]);
    }

    public function update(Request $request, CourrierArrivee $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'edit'), 403);

        $courrier->update($this->valider($request, $courrier));

        return redirect()->route('gestion.courriers-arrivee.show', $courrier)->with('succes', 'Courrier arrivée modifié.');
    }

    public function destroy(CourrierArrivee $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'delete'), 403);

        $courrier->delete();
        $this->mettreDocumentALaCorbeille($courrier);

        return redirect()->route('gestion.courriers-arrivee.index')->with('succes', 'Courrier arrivée mis à la corbeille.');
    }

    public function restore(int $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'delete'), 403);

        $trouve = CourrierArrivee::onlyTrashed()->findOrFail($courrier);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Courrier arrivée restauré.');
    }

    public function forceDestroy(int $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'delete_definitif'), 403);

        $trouve = CourrierArrivee::onlyTrashed()->findOrFail($courrier);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.courriers-arrivee.index', ['corbeille' => 1])->with('succes', 'Courrier arrivée supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'delete_definitif'), 403);

        $courriers = CourrierArrivee::onlyTrashed()->get();

        foreach ($courriers as $courrier) {
            if ($courrier->document_id) {
                Document::query()->find($courrier->document_id)?->delete();
            }

            $courrier->forceDelete();
        }

        return redirect()
            ->route('gestion.courriers-arrivee.index', ['corbeille' => 1])
            ->with('succes', $courriers->count().' courrier(s) arrivée supprimé(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles.
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $courriers = CourrierArrivee::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($courriers as $courrier) {
            if ($courrier->document_id) {
                Document::query()->find($courrier->document_id)?->delete();
            }

            $courrier->forceDelete();
        }

        return ['supprimes' => $courriers->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'delete'), 403);

        $donnees = $request->validate([
            'courriers_arrivee' => ['required', 'array', 'min:1'],
            'courriers_arrivee.*' => ['integer'],
        ]);

        $courriers = CourrierArrivee::query()->whereIn('id', $donnees['courriers_arrivee'])->get();

        foreach ($courriers as $courrier) {
            $courrier->delete();
            $this->mettreDocumentALaCorbeille($courrier);
        }

        return back()->with('succes', $courriers->count().' courrier(s) arrivée mis à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'delete'), 403);

        $donnees = $request->validate([
            'courriers_arrivee' => ['required', 'array', 'min:1'],
            'courriers_arrivee.*' => ['integer'],
        ]);

        $courriers = CourrierArrivee::onlyTrashed()->whereIn('id', $donnees['courriers_arrivee'])->get();

        foreach ($courriers as $courrier) {
            $courrier->restore();
            $this->restaurerDocument($courrier);
        }

        return back()->with('succes', $courriers->count().' courrier(s) arrivée restauré(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'courriers_arrivee' => ['required', 'array', 'min:1'],
            'courriers_arrivee.*' => ['integer'],
        ]);

        $courriers = CourrierArrivee::onlyTrashed()->whereIn('id', $donnees['courriers_arrivee'])->get();

        foreach ($courriers as $courrier) {
            if ($courrier->document_id) {
                Document::query()->find($courrier->document_id)?->delete();
            }

            $courrier->forceDelete();
        }

        return back()->with('succes', $courriers->count().' courrier(s) arrivée supprimé(s) définitivement.');
    }

    /** Dépose (ou remplace) le fichier joint — case fixe unique, EXACT MIROIR d'App\Http\Controllers\ClassementMesriController::uploaderFichier(). */
    public function uploaderFichier(Request $request, CourrierArrivee $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($courrier->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $courrier);

        $ancienDocumentId = $courrier->document_id;
        $courrier->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(CourrierArrivee $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_arrivee', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($courrier->document);
        if ($reponse) {
            return $reponse;
        }

        if ($courrier->document_id) {
            Document::query()->find($courrier->document_id)?->delete();
            $courrier->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?CourrierArrivee $courrier = null): array
    {
        return $request->validate([
            // max dynamique = année civile en cours — même garde-fou que
            // partout ailleurs (incohérence signalée sur les champs
            // date/année).
            'annee' => ['required', 'integer', 'min:2000', 'max:'.now()->year],
            'date_arrivee' => ['required', 'date', 'before_or_equal:today'],
            // Ne peut pas être postérieure à la date d'arrivée elle-même
            // (une correspondance ne peut pas arriver avant d'avoir été
            // écrite) — comparaison directe avec un autre champ du MÊME
            // formulaire, donc une règle native suffit ici (pas besoin de
            // closure comme sur PvSoutenanceController).
            'date_correspondance' => ['required', 'date', 'before_or_equal:date_arrivee'],
            'numero_correspondance' => ['required', 'string', 'max:100'],
            'expediteur' => ['required', 'string', 'max:200'],
            'objet' => ['required', 'string', 'max:2000'],
            'service_destination' => ['required', 'string', 'max:150'],
        ]);
    }

    /** Cascade MISE À LA CORBEILLE sur le fichier déjà déposé — EXACT MIROIR d'App\Http\Controllers\ClassementMesriController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(CourrierArrivee $courrier): void
    {
        if (! $courrier->document_id) {
            return;
        }

        $document = Document::query()->find($courrier->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(CourrierArrivee $courrier): void
    {
        if ($courrier->document_id) {
            Document::onlyTrashed()->find($courrier->document_id)?->restore();
        }
    }

    /**
     * Valide le fichier envoyé — extrait de l'ancien creerDocumentDepose()
     * (toujours EXACT MIROIR d'App\Http\Controllers\ClassementMesriController)
     * pour être appelable SANS avoir encore de App\Models\CourrierArrivee en
     * base : store() ci-dessus s'en sert pour valider le fichier facultatif
     * AVANT de créer la fiche (voir son docblock), uploaderFichier() ci-
     * dessous s'en sert pour le dépôt/remplacement après coup.
     *
     * @return array{fichier: \Illuminate\Http\UploadedFile}
     */
    protected function validerFichier(Request $request): array
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"COURRIER_ARRIVEE\" est introuvable — contactez l'administrateur.");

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

    /** Crée le App\Models\Document à partir d'un fichier déjà validé (voir validerFichier() ci-dessus) — ne touche jamais à $courrier->document_id, laissé à l'appelant (store()/uploaderFichier()). */
    protected function enregistrerDocument(\Illuminate\Http\UploadedFile $fichierUploade, CourrierArrivee $courrier): Document
    {
        $type = $this->typeDocument();
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => 'Courrier arrivée '.$courrier->annee.' — '.$courrier->numero_correspondance,
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Dépose (ou remplace) le fichier joint depuis la fiche — EXACT MIROIR d'App\Http\Controllers\ClassementMesriController::creerDocumentDepose(), désormais en deux étapes (validerFichier() + enregistrerDocument() ci-dessus) pour être partagé avec store(). */
    protected function creerDocumentDepose(Request $request, CourrierArrivee $courrier): Document
    {
        $donnees = $this->validerFichier($request);

        return $this->enregistrerDocument($donnees['fichier'], $courrier);
    }

    /** Type de document COURRIER_ARRIVEE — voir le docblock de database/seeders/TypeDocumentSeeder.php. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'COURRIER_ARRIVEE')->first();
    }
}
