<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AnneeAcademique;
use App\Models\Attestation;
use App\Models\Document;
use App\Models\Filiere;
use App\Models\Niveau;
use App\Models\Parametre;
use App\Models\SousTypeDocument;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Gestion des Attestations — demande explicite du client ("peut tu creer un
 * ecran dedier uniquement pour les attestations a part, a l'exception de
 * l'attestation de succes qui sera inclut dans les PV de soutenance") : voir
 * le docblock de la migration 2026_11_10_000001_create_attestations_table.php
 * pour le détail complet de la structure retenue.
 *
 * EXACT MIROIR structurel de App\Http\Controllers\SortieEtudeController pour
 * tout ce qui est CRUD/corbeille/dépôt de fichier (fichier facultatif dès la
 * création), avec en plus le suivi de retrait physique déjà présent sur le
 * formulaire général "Document" pour ce type (voir App\Models\Document,
 * colonnes nom_titulaire/numero_diplome/date_delivrance/mention/
 * statut_retrait/date_retrait/retrait_enregistre_par_id) — EXACT MIROIR,
 * cette fois, de App\Http\Controllers\DocumentController::store()/
 * basculerRetrait() pour cette partie-là.
 *
 * Le sous-type "Succès" n'est JAMAIS proposable dans le formulaire de cet
 * écran (voir sousTypesSelectionnables() ci-dessous) — l'attestation de
 * succès est désormais prise en charge par le PV de soutenance (voir
 * App\Models\PvSoutenance). Les attestations déjà migrées avec ce sous-type
 * (voir 2026_11_10_000002_migrer_documents_attestation.php) restent
 * visibles dans la liste et modifiables, SAUF pour leur sous-type : la
 * valeur "Succès" déjà en place reste affichée/conservée tant qu'elle n'est
 * pas explicitement changée vers un autre sous-type (une fois changée,
 * impossible de revenir à "Succès" depuis cet écran) — même principe que
 * App\Http\Controllers\DocumentController::donneesFormulaire()/valider() pour
 * l'exclusion des types à écran dédié lors d'une modification.
 */
class AttestationController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('attestations', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        $sousTypeFiltre = $request->integer('sous_type_document_id') ?: null;
        $filiereFiltre = $request->integer('filiere_id') ?: null;
        $niveauFiltre = $request->integer('niveau_id') ?: null;
        $anneeAcademiqueFiltre = $request->integer('annee_academique_id') ?: null;
        $statutRetraitFiltre = $request->string('statut_retrait')->toString();
        $fichierFiltre = $request->string('fichier')->toString();
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'created_at', 'desc');

        $attestations = Attestation::query()
            ->with(['document', 'sousTypeDocument', 'filiere', 'niveau', 'anneeAcademique'])
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($sousTypeFiltre, fn ($q) => $q->where('sous_type_document_id', $sousTypeFiltre))
            ->when($filiereFiltre, fn ($q) => $q->where('filiere_id', $filiereFiltre))
            ->when($niveauFiltre, fn ($q) => $q->where('niveau_id', $niveauFiltre))
            ->when($anneeAcademiqueFiltre, fn ($q) => $q->where('annee_academique_id', $anneeAcademiqueFiltre))
            ->when($statutRetraitFiltre !== '', fn ($q) => $q->where('statut_retrait', $statutRetraitFiltre))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', function (Builder $q) use ($recherche) {
                $terme = "%{$recherche}%";
                $q->where(function (Builder $q2) use ($terme) {
                    $q2->where('nom_titulaire', 'like', $terme)
                        ->orWhere('numero', 'like', $terme)
                        ->orWhere('observation', 'like', $terme);
                });
            });

        $this->appliquerTri($attestations, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $attestations = $attestations->paginate(10)->withQueryString();

        return view('gestion.attestations.index', [
            'attestations' => $attestations,
            'corbeille' => $corbeille,
            'sousTypeFiltre' => $sousTypeFiltre,
            'filiereFiltre' => $filiereFiltre,
            'niveauFiltre' => $niveauFiltre,
            'anneeAcademiqueFiltre' => $anneeAcademiqueFiltre,
            'statutRetraitFiltre' => $statutRetraitFiltre,
            'fichierFiltre' => $fichierFiltre,
            'recherche' => $recherche,
            // Tous les sous-types actifs du référentiel pour le FILTRE
            // (contrairement au formulaire — voir sousTypesSelectionnables()
            // ci-dessous — "Succès" reste un filtre valide : les anciennes
            // attestations migrées avec ce sous-type doivent rester
            // retrouvables).
            'sousTypes' => $this->sousTypesDuReferentiel(),
            'filieres' => Filiere::query()->orderBy('ordre')->get(),
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
            'corbeillePeutEtreVidee' => $corbeille && Attestation::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, string|\Closure> */
    protected function colonnesTriables(): array
    {
        return [
            'nom_titulaire' => 'nom_titulaire',
            'sous_type' => function (Builder $query, string $direction) {
                $query->leftJoin('sous_types_documents', 'sous_types_documents.id', '=', 'attestations.sous_type_document_id')
                    ->orderBy('sous_types_documents.libelle', $direction)
                    ->select('attestations.*');
            },
            'numero' => 'numero',
            'date_delivrance' => 'date_delivrance',
            'annee_academique' => function (Builder $query, string $direction) {
                $query->leftJoin('annees_academiques', 'annees_academiques.id', '=', 'attestations.annee_academique_id')
                    ->orderBy('annees_academiques.libelle', $direction)
                    ->select('attestations.*');
            },
            'statut_retrait' => 'statut_retrait',
            'fichier' => 'document_id',
            'created_at' => 'created_at',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('attestations', 'create'), 403);

        return view('gestion.attestations.form', $this->donneesFormulaire(new Attestation()));
    }

    /**
     * Fichier joint FACULTATIF dès la création — EXACT MIROIR de
     * SortieEtudeController::store().
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'create'), 403);

        $donnees = $this->valider($request, null);
        $donnees['created_by'] = Auth::id();
        $donnees = $this->appliquerRetraitAutomatique($donnees, null);

        $fichierValide = $request->hasFile('fichier') ? $this->validerFichier($request) : null;

        $attestation = Attestation::create($donnees);

        if ($fichierValide) {
            $document = $this->enregistrerDocument($fichierValide['fichier'], $attestation);
            $attestation->update(['document_id' => $document->id]);
        }

        return redirect()
            ->route('gestion.attestations.show', $attestation)
            ->with('succes', 'Attestation créée.');
    }

    public function show(Attestation $attestation): View
    {
        $attestation->load(['document', 'sousTypeDocument', 'filiere', 'niveau', 'anneeAcademique', 'retraitEnregistrePar', 'creePar']);

        return view('gestion.attestations.show', [
            'attestation' => $attestation,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function edit(Attestation $attestation): View
    {
        abort_unless(ResourceAccess::can('attestations', 'edit'), 403);

        return view('gestion.attestations.form', $this->donneesFormulaire($attestation));
    }

    public function update(Request $request, Attestation $attestation): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'edit'), 403);

        $donnees = $this->valider($request, $attestation);
        $donnees = $this->appliquerRetraitAutomatique($donnees, $attestation);

        $attestation->update($donnees);

        return redirect()
            ->route('gestion.attestations.show', $attestation)
            ->with('succes', 'Attestation modifiée.');
    }

    /**
     * Renseigne automatiquement `retrait_enregistre_par_id`/`date_retrait`
     * quand le statut bascule vers "Retiré" — EXACT MIROIR de
     * App\Http\Controllers\DocumentController::store()/update() pour ce
     * champ précis. Efface les deux à l'inverse, pour ne jamais garder une
     * date/un enregistreur obsolète si le statut repasse à "Non retiré".
     */
    protected function appliquerRetraitAutomatique(array $donnees, ?Attestation $attestation): array
    {
        if (! array_key_exists('statut_retrait', $donnees)) {
            return $donnees;
        }

        if ($donnees['statut_retrait'] === Attestation::STATUT_RETRAIT_RETIRE) {
            if (! $attestation || $attestation->statut_retrait !== Attestation::STATUT_RETRAIT_RETIRE) {
                $donnees['retrait_enregistre_par_id'] = Auth::id();
                $donnees['date_retrait'] = $donnees['date_retrait'] ?? now();
            }
        } else {
            $donnees['date_retrait'] = null;
            $donnees['retrait_enregistre_par_id'] = null;
        }

        return $donnees;
    }

    /**
     * Bouton rapide "Marquer comme retiré"/"Annuler le retrait" — EXACT
     * MIROIR de DocumentController::basculerRetrait().
     */
    public function basculerRetrait(Attestation $attestation): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'edit'), 403);

        if ($attestation->estRetire()) {
            $attestation->update([
                'statut_retrait' => Attestation::STATUT_RETRAIT_NON_RETIRE,
                'date_retrait' => null,
                'retrait_enregistre_par_id' => null,
            ]);
        } else {
            $attestation->update([
                'statut_retrait' => Attestation::STATUT_RETRAIT_RETIRE,
                'date_retrait' => now(),
                'retrait_enregistre_par_id' => Auth::id(),
            ]);
        }

        return back()->with('succes', 'Statut de retrait mis à jour.');
    }

    public function destroy(Attestation $attestation): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'delete'), 403);

        $attestation->delete();
        $this->mettreDocumentALaCorbeille($attestation);

        return redirect()->route('gestion.attestations.index')->with('succes', 'Attestation mise à la corbeille.');
    }

    public function restore(int $attestation): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'delete'), 403);

        $trouve = Attestation::onlyTrashed()->findOrFail($attestation);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Attestation restaurée.');
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR de SortieEtudeController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(Attestation $attestation): void
    {
        if (! $attestation->document_id) {
            return;
        }

        $document = Document::query()->find($attestation->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(Attestation $attestation): void
    {
        if ($attestation->document_id) {
            Document::onlyTrashed()->find($attestation->document_id)?->restore();
        }
    }

    public function forceDestroy(int $attestation): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'delete_definitif'), 403);

        $trouve = Attestation::onlyTrashed()->findOrFail($attestation);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.attestations.index', ['corbeille' => 1])->with('succes', 'Attestation supprimée définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'delete_definitif'), 403);

        $attestations = Attestation::onlyTrashed()->get();

        foreach ($attestations as $attestation) {
            if ($attestation->document_id) {
                Document::query()->find($attestation->document_id)?->delete();
            }

            $attestation->forceDelete();
        }

        return redirect()
            ->route('gestion.attestations.index', ['corbeille' => 1])
            ->with('succes', $attestations->count().' attestation(s) supprimée(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles — EXACT MIROIR de SortieEtudeController::purgerAnciennes().
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $attestations = Attestation::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($attestations as $attestation) {
            if ($attestation->document_id) {
                Document::query()->find($attestation->document_id)?->delete();
            }

            $attestation->forceDelete();
        }

        return ['supprimes' => $attestations->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'delete'), 403);

        $donnees = $request->validate([
            'attestations' => ['required', 'array', 'min:1'],
            'attestations.*' => ['integer'],
        ]);

        $attestations = Attestation::query()->whereIn('id', $donnees['attestations'])->get();

        foreach ($attestations as $attestation) {
            $attestation->delete();
            $this->mettreDocumentALaCorbeille($attestation);
        }

        return back()->with('succes', $attestations->count().' attestation(s) mise(s) à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'delete'), 403);

        $donnees = $request->validate([
            'attestations' => ['required', 'array', 'min:1'],
            'attestations.*' => ['integer'],
        ]);

        $attestations = Attestation::onlyTrashed()->whereIn('id', $donnees['attestations'])->get();

        foreach ($attestations as $attestation) {
            $attestation->restore();
            $this->restaurerDocument($attestation);
        }

        return back()->with('succes', $attestations->count().' attestation(s) restaurée(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'attestations' => ['required', 'array', 'min:1'],
            'attestations.*' => ['integer'],
        ]);

        $attestations = Attestation::onlyTrashed()->whereIn('id', $donnees['attestations'])->get();

        foreach ($attestations as $attestation) {
            if ($attestation->document_id) {
                Document::query()->find($attestation->document_id)?->delete();
            }

            $attestation->forceDelete();
        }

        return back()->with('succes', $attestations->count().' attestation(s) supprimée(s) définitivement.');
    }

    /** Dépose (ou remplace) LE fichier de l'attestation — case fixe unique, voir le docblock de la classe. */
    public function uploaderFichier(Request $request, Attestation $attestation): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($attestation->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $attestation);

        $ancienDocumentId = $attestation->document_id;
        $attestation->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(Attestation $attestation): RedirectResponse
    {
        abort_unless(ResourceAccess::can('attestations', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($attestation->document);
        if ($reponse) {
            return $reponse;
        }

        if ($attestation->document_id) {
            Document::query()->find($attestation->document_id)?->delete();
            $attestation->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function donneesFormulaire(Attestation $attestation): array
    {
        return [
            'attestation' => $attestation,
            'sousTypes' => $this->sousTypesSelectionnables($attestation),
            'filieres' => Filiere::query()->orderBy('ordre')->get(),
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ];
    }

    /**
     * Sous-types du référentiel ATTESTATION proposables dans le formulaire —
     * TOUJOURS sans "Succès" (voir le docblock de la classe), SAUF quand
     * l'attestation en cours de modification a déjà ce sous-type : elle doit
     * alors rester sélectionnée dans la liste (sinon le formulaire
     * afficherait un dropdown ne contenant pas sa propre valeur actuelle),
     * EXACT MIROIR du traitement de `type_document_id` dans
     * App\Http\Controllers\DocumentController::donneesFormulaire().
     *
     * @return \Illuminate\Support\Collection<int, SousTypeDocument>
     */
    protected function sousTypesSelectionnables(Attestation $attestation): \Illuminate\Support\Collection
    {
        return $this->sousTypesDuReferentiel()
            ->filter(fn (SousTypeDocument $sousType) => $sousType->libelle !== 'Succès'
                || $sousType->id === $attestation->sous_type_document_id);
    }

    /** @return \Illuminate\Support\Collection<int, SousTypeDocument> */
    protected function sousTypesDuReferentiel(): \Illuminate\Support\Collection
    {
        $type = $this->typeDocument();
        if (! $type) {
            return collect();
        }

        return SousTypeDocument::query()
            ->where('type_document_id', $type->id)
            ->where('actif', true)
            ->orderBy('ordre')
            ->get();
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?Attestation $attestation): array
    {
        $sousTypesValides = $this->sousTypesSelectionnables($attestation ?? new Attestation())->pluck('id')->all();

        return $request->validate([
            'sous_type_document_id' => ['nullable', 'integer', Rule::in($sousTypesValides)],
            'nom_titulaire' => ['required', 'string', 'max:255'],
            'numero' => ['nullable', 'string', 'max:100'],
            'date_delivrance' => ['nullable', 'date'],
            'mention' => ['nullable', 'string', 'max:100'],
            'filiere_id' => ['nullable', 'integer', Rule::exists('filieres', 'id')],
            'niveau_id' => ['nullable', 'integer', Rule::exists('niveaux', 'id')],
            'annee_academique_id' => ['nullable', 'integer', Rule::exists('annees_academiques', 'id')],
            'statut_retrait' => ['nullable', Rule::in([Attestation::STATUT_RETRAIT_NON_RETIRE, Attestation::STATUT_RETRAIT_RETIRE])],
            'date_retrait' => ['nullable', 'date'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /**
     * Valide le fichier envoyé — EXACT MIROIR de SortieEtudeController::validerFichier().
     *
     * @return array{fichier: UploadedFile}
     */
    protected function validerFichier(Request $request): array
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"ATTESTATION\" est introuvable — contactez l'administrateur.");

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

    /** Crée le App\Models\Document à partir d'un fichier déjà validé — EXACT MIROIR de SortieEtudeController::enregistrerDocument(). */
    protected function enregistrerDocument(UploadedFile $fichierUploade, Attestation $attestation): Document
    {
        $type = $this->typeDocument();
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => $attestation->nom_titulaire ?: 'Attestation',
            'type_document_id' => $type->id,
            'sous_type_document_id' => $attestation->sous_type_document_id,
            'filiere_id' => $attestation->filiere_id,
            'niveau_id' => $attestation->niveau_id,
            'annee_academique_id' => $attestation->annee_academique_id,
            'nom_titulaire' => $attestation->nom_titulaire,
            'numero_diplome' => $attestation->numero,
            'date_delivrance' => $attestation->date_delivrance,
            'mention' => $attestation->mention,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Dépose (ou remplace) le fichier joint depuis la fiche — EXACT MIROIR de SortieEtudeController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, Attestation $attestation): Document
    {
        $donnees = $this->validerFichier($request);

        return $this->enregistrerDocument($donnees['fichier'], $attestation);
    }

    /** Type de document ATTESTATION déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'ATTESTATION')->first();
    }
}
