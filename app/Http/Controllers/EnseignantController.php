<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Enseignant;
use App\Models\EnseignantFichier;
use App\Models\Grade;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Models\TypePieceEnseignant;
use App\Support\AlerteDossierRh;
use App\Support\ResourceAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Module "Ressources humaines" > Enseignant — MIROIR volontaire de
 * App\Http\Controllers\PersonnelController (voir son docblock pour le
 * détail des choix communs). Module séparé (demande explicite du client,
 * deux modules distincts).
 *
 * SEULE différence de fond avec Personnel : un enseignant n'a JAMAIS de
 * compte de connexion, ni créé automatiquement ni lié à un compte existant
 * (contrairement à Personnel, voir App\Models\Personnel::$compte_cree_automatiquement)
 * — demande explicite du client : "dans la gestion des enseignants,
 * j'aimerais que ça reste en interne au lieu qu'on ouvre un compte pour eux,
 * que ce soit les ressources humaines qui gèrent ces documents". C'est donc
 * TOUJOURS depuis cet écran de gestion (jamais depuis un espace personnel,
 * qui n'existe plus pour ce module) que les pièces du dossier sont
 * déposées/retirées — voir uploaderFichier()/supprimerFichier() ci-dessous.
 * Voir la migration 2026_10_31_000011_retirer_comptes_enseignants.php, qui a
 * retiré la colonne `enseignants.user_id` (et supprimé les comptes qui
 * existaient avant ce changement).
 *
 * `statut` (voir App\Models\Enseignant::STATUTS) distingue un enseignant
 * réellement EN POSTE d'un simple CANDIDAT à une vacation — demande
 * explicite du client, filtrable depuis index() ci-dessous.
 */
class EnseignantController extends Controller
{
    use ListeTriable;

    protected const TYPES_PHOTO_ACCEPTES = ['image/png', 'image/jpeg', 'image/webp'];

    public function __construct()
    {
        abort_unless(ResourceAccess::can('enseignants', 'view'), 403);
    }

    /** MIROIR de PersonnelController::colonnesTriables() — voir son docblock. "grade" trie sur le libellé du référentiel lié (jointure), pas sur `grade_id` qui n'a pas de sens pour la personne qui consulte la liste. */
    protected function colonnesTriables(): array
    {
        return [
            'nom' => function (Builder $query, string $direction) {
                $query->orderBy('nom', $direction)->orderBy('prenoms', $direction);
            },
            'specialite' => 'specialite',
            'grade' => function (Builder $query, string $direction) {
                $query->leftJoin('grades', 'grades.id', '=', 'enseignants.grade_id')
                    ->orderBy('grades.ordre', $direction)
                    ->select('enseignants.*');
            },
            'date_embauche' => 'date_embauche',
            'valide' => 'valide_le',
        ];
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');

        // Filtre "grade" — demande explicite du client ("ajoute d'autre
        // filtres... pour faciliter les recherches"), en plus du filtre
        // "statut" déjà existant.
        $gradeFiltre = $request->integer('grade_id') ?: null;

        // Filtre "validation" — MIROIR du même filtre sur Personnel (voir
        // PersonnelController::index()).
        $valideFiltre = $request->string('valide')->toString();

        $triResolu = $this->resoudreTri($request, $this->colonnesTriables(), 'nom');

        $requete = Enseignant::query()
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            // Filtre "en poste" / "candidat à une vacation" — demande
            // explicite du client, voir App\Models\Enseignant::STATUTS.
            ->when($request->filled('statut'), fn ($q) => $q->where('statut', $request->string('statut')))
            ->when($gradeFiltre, fn ($q) => $q->where('grade_id', $gradeFiltre))
            ->when($valideFiltre === '1', fn ($q) => $q->whereNotNull('valide_le'))
            ->when($valideFiltre === '0', fn ($q) => $q->whereNull('valide_le'))
            ->when($request->filled('recherche'), function ($q) use ($request) {
                $terme = $request->string('recherche');
                $q->where(function ($q2) use ($terme) {
                    $q2->where('nom', 'like', "%{$terme}%")
                        ->orWhere('prenoms', 'like', "%{$terme}%")
                        ->orWhere('email', 'like', "%{$terme}%")
                        ->orWhere('specialite', 'like', "%{$terme}%");
                });
            });

        $this->appliquerTri($requete, $this->colonnesTriables(), $triResolu);

        $enseignants = $requete->paginate(\App\Support\ParPage::valeur(8))->withQueryString();

        return view('gestion.enseignants.index', [
            'enseignants' => $enseignants,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && Enseignant::onlyTrashed()->exists(),
            'statutActuel' => $request->string('statut')->toString(),
            'gradeFiltre' => $gradeFiltre,
            'valideFiltre' => $valideFiltre,
            'grades' => Grade::query()->orderBy('ordre')->get(),
            'triActuel' => $triResolu[0],
            'directionActuelle' => $triResolu[1],
        ]);
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('enseignants', 'create'), 403);

        return view('gestion.enseignants.form', ['enseignant' => null, 'grades' => $this->gradesDisponibles(null)]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'create'), 403);

        $donnees = $this->validerIdentite($request, null);

        $fichierPhoto = $request->file('photo');
        unset($donnees['photo']);

        $donnees['created_by'] = Auth::id();

        // Plus de création de compte ici (voir le docblock de la classe) —
        // la transaction ne couvre donc plus que la fiche + ses cases de
        // pièces, pas un compte à créer en même temps.
        $enseignant = DB::transaction(function () use ($donnees, $fichierPhoto) {
            $enseignant = Enseignant::create($donnees);

            if ($fichierPhoto) {
                $enseignant->forceFill(['photo' => $fichierPhoto->store('enseignant-photos', 'public')])->save();
            }

            $this->creerCasesIdentite($enseignant);

            return $enseignant;
        });

        return redirect()
            ->route('gestion.enseignants.show', $enseignant)
            ->with('succes', 'Fiche enseignant créée.');
    }

    public function show(Enseignant $enseignant): View
    {
        $enseignant->load(['fichiers.document', 'fichiers.typePieceEnseignant']);

        $fichiers = $enseignant->fichiers->sortBy(fn (EnseignantFichier $f) => $f->typePieceEnseignant?->ordre ?? PHP_INT_MAX);

        return view('gestion.enseignants.show', [
            'enseignant' => $enseignant,
            'fichiers' => $fichiers,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function edit(Enseignant $enseignant): View
    {
        abort_unless(ResourceAccess::can('enseignants', 'edit'), 403);

        return view('gestion.enseignants.form', ['enseignant' => $enseignant, 'grades' => $this->gradesDisponibles($enseignant)]);
    }

    /** Grades actifs + le grade actuel de la fiche même s'il est devenu inactif entre-temps — même principe que PersonnelController pour un champ référentiel comparable. */
    protected function gradesDisponibles(?Enseignant $enseignant): \Illuminate\Database\Eloquent\Collection
    {
        return Grade::query()
            ->where(fn ($q) => $q->where('actif', true)->when($enseignant?->grade_id, fn ($q2) => $q2->orWhere('id', $enseignant->grade_id)))
            ->orderBy('ordre')
            ->get();
    }

    public function update(Request $request, Enseignant $enseignant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'edit'), 403);

        $donnees = $this->validerIdentite($request, $enseignant);

        $fichierPhoto = $request->file('photo');
        unset($donnees['photo']);

        $enseignant->update($donnees);

        if ($fichierPhoto) {
            $ancienne = $enseignant->photo;
            $enseignant->forceFill(['photo' => $fichierPhoto->store('enseignant-photos', 'public')])->save();

            if ($ancienne) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($ancienne);
            }
        }

        return redirect()->route('gestion.enseignants.show', $enseignant)->with('succes', 'Fiche enseignant modifiée.');
    }

    public function destroy(Enseignant $enseignant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'delete'), 403);

        $enseignant->delete();
        $this->mettreFichiersALaCorbeille($enseignant);

        return redirect()->route('gestion.enseignants.index')->with('succes', 'Fiche enseignant mise à la corbeille.');
    }

    public function restore(int $enseignant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'delete'), 403);

        $enseignantTrouve = Enseignant::onlyTrashed()->findOrFail($enseignant);
        $enseignantTrouve->restore();
        $this->restaurerFichiers($enseignantTrouve);

        return back()->with('succes', 'Fiche enseignant restaurée.');
    }

    public function forceDestroy(int $enseignant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'delete_definitif'), 403);

        $enseignantTrouve = Enseignant::onlyTrashed()->with('fichiers')->findOrFail($enseignant);

        foreach ($enseignantTrouve->fichiers as $fichier) {
            if ($fichier->document_id) {
                Document::query()->find($fichier->document_id)?->delete();
            }
        }

        $enseignantTrouve->forceDelete();

        return redirect()->route('gestion.enseignants.index', ['corbeille' => 1])->with('succes', 'Fiche enseignant supprimée définitivement.');
    }

    /**
     * Purge automatique de la corbeille (07/12/2026, voir App\Console\
     * Commands\PurgerCorbeilles) — même traitement que forceDestroy() :
     * une fiche enseignant n'a pas de compte de connexion propre.
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $enseignants = Enseignant::onlyTrashed()->with('fichiers')->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($enseignants as $enseignant) {
            foreach ($enseignant->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $enseignant->forceDelete();
        }

        return ['supprimes' => $enseignants->count(), 'ignores' => 0];
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'delete_definitif'), 403);

        $enseignants = Enseignant::onlyTrashed()->with('fichiers')->get();

        foreach ($enseignants as $enseignant) {
            foreach ($enseignant->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $enseignant->forceDelete();
        }

        return redirect()
            ->route('gestion.enseignants.index', ['corbeille' => 1])
            ->with('succes', $enseignants->count().' fiche(s) enseignant supprimée(s) définitivement.');
    }

    /**
     * Mise à la corbeille groupée (sélection multiple sur la liste) —
     * demande explicite du client, MIROIR de PersonnelController::
     * mettreCorbeilleGroupee() (voir son docblock). AUCUNE garde "encore
     * utilisé" ici : même comportement que destroy() ci-dessus.
     */
    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $enseignants = Enseignant::query()->whereIn('id', $donnees['ids'])->get();

        foreach ($enseignants as $enseignant) {
            $enseignant->delete();
            $this->mettreFichiersALaCorbeille($enseignant);
        }

        return redirect()->route('gestion.enseignants.index')->with('succes', $this->messageGroupe($enseignants->count(), 'mis(e)(s) à la corbeille'));
    }

    /** Restauration groupée — pendant de mettreCorbeilleGroupee() ci-dessus pour la corbeille. */
    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $enseignants = Enseignant::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($enseignants as $enseignant) {
            $enseignant->restore();
            $this->restaurerFichiers($enseignant);
        }

        return back()->with('succes', $this->messageGroupe($enseignants->count(), 'restauré(e)(s)'));
    }

    /**
     * Suppression définitive groupée — MIROIR de PersonnelController::
     * forceDestroyGroupe(), SANS le garde-fou "pas soi-même" : un enseignant
     * n'a jamais de compte de connexion (voir le docblock de la classe),
     * cette situation ne peut donc pas se produire ici.
     */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $enseignants = Enseignant::onlyTrashed()->with('fichiers')->whereIn('id', $donnees['ids'])->get();

        foreach ($enseignants as $enseignant) {
            foreach ($enseignant->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $enseignant->forceDelete();
        }

        return redirect()
            ->route('gestion.enseignants.index', ['corbeille' => 1])
            ->with('succes', $this->messageGroupe($enseignants->count(), 'supprimé(e)(s) définitivement'));
    }

    /** Message de retour générique des trois actions groupées ci-dessus — même principe que TypeContratController::messageGroupe(). */
    protected function messageGroupe(int $traites, string $action, int $ignores = 0): string
    {
        $message = "{$traites} élément(s) {$action}.";

        if ($ignores > 0) {
            $message .= " {$ignores} ignoré(s).";
        }

        return $message;
    }

    protected function creerCasesIdentite(Enseignant $enseignant): void
    {
        $numero = 0;

        TypePieceEnseignant::query()
            ->where('actif', true)
            ->orderBy('ordre')
            ->get()
            ->each(function (TypePieceEnseignant $type) use ($enseignant, &$numero) {
                EnseignantFichier::create([
                    'enseignant_id' => $enseignant->id,
                    'numero' => ++$numero,
                    'type_piece_enseignant_id' => $type->id,
                    'document_id' => null,
                ]);
            });
    }

    /**
     * Dépose (ou remplace) le fichier d'une case — depuis cet écran de
     * gestion UNIQUEMENT (voir le docblock de la classe : un enseignant n'a
     * plus d'espace personnel d'où déposer lui-même ses pièces, c'est
     * désormais toujours les Ressources humaines qui s'en chargent ici).
     */
    public function uploaderFichier(Request $request, Enseignant $enseignant, EnseignantFichier $fichier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'edit'), 403);
        abort_if($fichier->enseignant_id !== $enseignant->id, 404);

        $document = $this->creerDocumentDepose($request, $enseignant, $fichier, Auth::id());

        $ancienDocumentId = $fichier->document_id;
        $fichier->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        AlerteDossierRh::apresModificationDossier($enseignant);

        return back()->with('succes', 'Fichier déposé.');
    }

    /**
     * Ajoute une pièce LIBRE au dossier (07/12/2026, demande du client) :
     * un libellé saisi + un fichier, pour tout document qui n'a pas de case
     * prévue (attestation ponctuelle, courrier, arrêté...). Même principe que
     * les pièces jointes des PV de réunion.
     */
    public function ajouterPiece(Request $request, Enseignant $enseignant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'edit'), 403);

        $donnees = $request->validate([
            'libelle' => ['required', 'string', 'max:150'],
        ], [
            'libelle.required' => 'Indiquez le libellé du document (ex. Arrêté de nomination).',
        ]);

        $piece = new EnseignantFichier([
            'enseignant_id' => $enseignant->id,
            'type_piece_enseignant_id' => null,
            'libelle' => trim($donnees['libelle']),
        ]);

        $document = $this->creerDocumentDepose($request, $enseignant, $piece, Auth::id());

        $piece->fill([
            'numero' => (int) EnseignantFichier::query()->where('enseignant_id', $enseignant->id)->max('numero') + 1,
            'document_id' => $document->id,
        ])->save();

        AlerteDossierRh::apresModificationDossier($enseignant);

        return back()->with('succes', "Document « {$piece->libelle} » ajouté au dossier.");
    }

    public function supprimerFichier(Enseignant $enseignant, EnseignantFichier $fichier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'delete'), 403);
        abort_if($fichier->enseignant_id !== $enseignant->id, 404);

        // Pièce libre : retirée entièrement (pas de case vide laissée derrière).
        if ($fichier->estPieceLibre()) {
            if ($fichier->document_id) {
                Document::query()->find($fichier->document_id)?->delete();
            }

            $libelle = $fichier->libelle;
            $fichier->delete();
            AlerteDossierRh::apresModificationDossier($enseignant);

            return back()->with('succes', "Document « {$libelle} » retiré du dossier.");
        }

        if ($fichier->document_id) {
            Document::query()->find($fichier->document_id)?->delete();
            $fichier->update(['document_id' => null]);
        }

        AlerteDossierRh::apresModificationDossier($enseignant);

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }

    /** MIROIR de PersonnelController::valider() — voir son docblock. */
    public function valider(Enseignant $enseignant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'edit'), 403);

        if (! $enseignant->estComplet()) {
            return back()->withErrors(['dossier' => 'Ce dossier est encore incomplet — impossible de le valider.']);
        }

        $enseignant->forceFill([
            'valide_le' => now(),
            'valide_par_id' => Auth::id(),
        ])->save();

        AuditLog::create([
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name,
            'action' => 'dossier_enseignant_valide',
            'model_type' => Enseignant::class,
            'model_id' => $enseignant->id,
            'resume' => "Dossier enseignant de {$enseignant->nomComplet()} validé",
        ]);

        return back()->with('succes', 'Dossier validé.');
    }

    /** MIROIR de PersonnelController::invalider() — voir son docblock. */
    public function invalider(Enseignant $enseignant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'edit'), 403);

        $enseignant->forceFill([
            'valide_le' => null,
            'valide_par_id' => null,
        ])->save();

        AuditLog::create([
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name,
            'action' => 'dossier_enseignant_invalide',
            'model_type' => Enseignant::class,
            'model_id' => $enseignant->id,
            'resume' => "Validation du dossier enseignant de {$enseignant->nomComplet()} annulée",
        ]);

        return back()->with('succes', 'Validation annulée.');
    }

    /** $uploadePar en paramètre (plutôt que Auth::id() en dur) — même convention que les autres contrôleurs "dossier" du module Ressources humaines (voir PersonnelController). */
    protected function creerDocumentDepose(Request $request, Enseignant $enseignant, EnseignantFichier $fichier, ?int $uploadePar): Document
    {
        $type = TypeDocument::query()->where('code', 'DOSSIER_ENSEIGNANT')->first();
        abort_if(! $type, 500, "Le type de document \"DOSSIER_ENSEIGNANT\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;

        $donnees = $request->validate([
            'fichier' => [
                'required', 'file', 'max:'.$tailleMaxKo,
                \App\Support\TypesFichiers::regle($parametres->types_fichiers_autorises),
            ],
        ]);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => $enseignant->nomComplet().' — '.$fichier->libelle(),
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => $uploadePar,
        ]);
    }

    protected function mettreFichiersALaCorbeille(Enseignant $enseignant): void
    {
        $enseignant->loadMissing('fichiers');

        foreach ($enseignant->fichiers as $fichier) {
            if (! $fichier->document_id) {
                continue;
            }

            $document = Document::query()->find($fichier->document_id);
            if ($document && ! $document->trashed()) {
                $document->delete();
            }
        }
    }

    protected function restaurerFichiers(Enseignant $enseignant): void
    {
        $enseignant->loadMissing('fichiers');

        foreach ($enseignant->fichiers as $fichier) {
            if ($fichier->document_id) {
                Document::onlyTrashed()->find($fichier->document_id)?->restore();
            }
        }
    }

    /** @return array<string, mixed> */
    protected function validerIdentite(Request $request, ?Enseignant $enseignant): array
    {
        $parametres = Parametre::actuel();
        $tailleMaxPhotoKo = $parametres->taille_max_avatar_mo * 1024;

        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prenoms' => ['required', 'string', 'max:150'],
            'email' => [
                'required', 'email', 'max:150',
                Rule::unique('enseignants', 'email')->ignore($enseignant?->id),
            ],
            // "en poste" / "candidat à une vacation" — demande explicite du
            // client, voir App\Models\Enseignant::STATUTS. `in()` plutôt
            // qu'un simple `string` : ce champ est un select, pas du texte
            // libre.
            'statut' => ['required', Rule::in(array_keys(\App\Models\Enseignant::STATUTS))],
            'emails_secondaires' => ['nullable', 'array'],
            'emails_secondaires.*' => ['nullable', 'email', 'max:150'],
            'telephone' => ['nullable', 'string', 'max:50'],
            'contacts_secondaires' => ['nullable', 'array'],
            'contacts_secondaires.*' => ['nullable', 'string', 'max:50'],
            'date_naissance' => ['nullable', 'date'],
            'lieu_naissance' => ['nullable', 'string', 'max:150'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'specialite' => ['nullable', 'string', 'max:150'],
            // `grade_id` : liste déroulante (référentiel App\Models\Grade,
            // voir le docblock de
            // 2026_10_30_000002_remplacer_grade_texte_par_grade_id_sur_enseignants.php)
            // — renseigné/modifié ici par les Ressources humaines.
            'grade_id' => ['nullable', Rule::exists('grades', 'id')],
            'modules_enseignables' => ['nullable', 'array'],
            'modules_enseignables.*' => ['nullable', 'string', 'max:150'],
            'date_embauche' => ['nullable', 'date'],
            'photo' => ['nullable', 'image', 'mimetypes:'.implode(',', self::TYPES_PHOTO_ACCEPTES), 'max:'.$tailleMaxPhotoKo],
        ]);

        $donnees['emails_secondaires'] = Enseignant::nettoyerListeTextuelle($donnees['emails_secondaires'] ?? []);
        $donnees['contacts_secondaires'] = Enseignant::nettoyerListeTextuelle($donnees['contacts_secondaires'] ?? []);
        $donnees['modules_enseignables'] = Enseignant::nettoyerListeTextuelle($donnees['modules_enseignables'] ?? []);

        return $donnees;
    }
}
