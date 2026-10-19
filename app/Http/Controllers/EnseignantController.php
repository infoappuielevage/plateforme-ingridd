<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Enseignant;
use App\Models\EnseignantFichier;
use App\Models\Grade;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Models\TypePieceEnseignant;
use App\Models\User;
use App\Notifications\CompteCreeNotification;
use App\Notifications\DossierRhValideNotification;
use App\Notifications\MotDePasseReinitialiseParAdminNotification;
use App\Support\AlerteDossierRh;
use App\Support\ResourceAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as BrokerMotDePasse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Module "Ressources humaines" > Enseignant — MIROIR volontaire de
 * App\Http\Controllers\PersonnelController (voir son docblock pour le
 * détail des choix communs). Module séparé (demande explicite du client,
 * deux modules distincts).
 *
 * SEULE différence de fond avec Personnel : le compte créé ici a TOUJOURS
 * le rôle App\Models\User::ROLE_ENSEIGNANT (jamais de choix dans le
 * formulaire, contrairement à Personnel) — demande explicite du client,
 * "les enseignants pourront seulement se connecter à leur compte pour
 * intégrer leur document ou pour actualiser les informations de leur
 * compte ou pour télécharger un document". Ce rôle n'ouvre jamais l'espace
 * de gestion (voir App\Http\Middleware\RedirigerEnseignantVersPortail) : la
 * personne n'accède qu'à son propre espace restreint, voir
 * App\Http\Controllers\Portail\PortailController.
 */
class EnseignantController extends Controller
{
    protected const TYPES_PHOTO_ACCEPTES = ['image/png', 'image/jpeg', 'image/webp'];

    public function __construct()
    {
        abort_unless(ResourceAccess::can('enseignants', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');

        $requete = Enseignant::query()
            ->with('utilisateur')
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($request->filled('recherche'), function ($q) use ($request) {
                $terme = $request->string('recherche');
                $q->where(function ($q2) use ($terme) {
                    $q2->where('nom', 'like', "%{$terme}%")
                        ->orWhere('prenoms', 'like', "%{$terme}%")
                        ->orWhere('email', 'like', "%{$terme}%")
                        ->orWhere('specialite', 'like', "%{$terme}%");
                });
            })
            ->orderBy('nom')->orderBy('prenoms');

        $enseignants = $requete->paginate(8)->withQueryString();

        return view('gestion.enseignants.index', [
            'enseignants' => $enseignants,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && Enseignant::onlyTrashed()->exists(),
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

        $enseignant = DB::transaction(function () use ($donnees, $fichierPhoto) {
            $utilisateur = User::create([
                'name' => trim("{$donnees['prenoms']} {$donnees['nom']}"),
                'email' => $donnees['email'],
                'password' => Hash::make(Str::random(40)),
                'role' => User::ROLE_ENSEIGNANT,
            ]);

            $donnees['user_id'] = $utilisateur->id;
            $donnees['created_by'] = Auth::id();

            $enseignant = Enseignant::create($donnees);

            if ($fichierPhoto) {
                $enseignant->forceFill(['photo' => $fichierPhoto->store('enseignant-photos', 'public')])->save();
            }

            $this->creerCasesIdentite($enseignant);

            return $enseignant;
        });

        $this->envoyerInvitation($enseignant);

        return redirect()
            ->route('gestion.enseignants.show', $enseignant)
            ->with('succes', 'Fiche enseignant créée. Un lien de définition de mot de passe a été envoyé à '.$enseignant->email.'.');
    }

    public function show(Enseignant $enseignant): View
    {
        $enseignant->load(['utilisateur', 'fichiers.document', 'fichiers.typePieceEnseignant']);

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

    /**
     * Grades actifs + le grade actuel de la fiche même s'il est devenu
     * inactif entre-temps — MIROIR EXACT de App\Http\Controllers\Portail\
     * PortailController::gradesDisponibles(), voir son docblock (même
     * raison : volontairement dupliquée plutôt que partagée entre les deux
     * contrôleurs, chacun vérifiant des droits d'accès complètement
     * différents, voir le docblock de creerDocumentDepose() plus bas).
     */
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

        // Le rôle du compte reste TOUJOURS "enseignant" ici (jamais
        // modifiable depuis ce formulaire, voir le docblock de la classe) —
        // seuls le nom/l'email sont synchronisés.
        $enseignant->utilisateur?->update([
            'name' => $enseignant->nomComplet(),
            'email' => $enseignant->email,
        ]);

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

        $utilisateurId = $enseignantTrouve->user_id;
        $enseignantTrouve->forceDelete();

        if ($utilisateurId) {
            User::query()->find($utilisateurId)?->delete();
        }

        return redirect()->route('gestion.enseignants.index', ['corbeille' => 1])->with('succes', 'Fiche enseignant supprimée définitivement.');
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

            $utilisateurId = $enseignant->user_id;
            $enseignant->forceDelete();

            if ($utilisateurId) {
                User::query()->find($utilisateurId)?->delete();
            }
        }

        return redirect()
            ->route('gestion.enseignants.index', ['corbeille' => 1])
            ->with('succes', $enseignants->count().' fiche(s) enseignant supprimée(s) définitivement.');
    }

    public function renvoyerInvitation(Enseignant $enseignant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'edit'), 403);
        abort_unless($enseignant->user_id, 404, 'Cette fiche n\'a pas de compte de connexion.');

        $this->envoyerInvitation($enseignant, reenvoi: true);

        return back()->with('succes', "Lien envoyé à {$enseignant->email}.");
    }

    /**
     * MÊME PRINCIPE que PersonnelController::envoyerInvitation() : on envoie
     * au compte lié (`$enseignant->utilisateur->email`), jamais à
     * `$enseignant->email` directement, car seul l'email réellement
     * enregistré sur la ligne `users` peut être reconnu par le broker.
     */
    protected function envoyerInvitation(Enseignant $enseignant, bool $reenvoi = false): void
    {
        $compte = $enseignant->utilisateur;

        BrokerMotDePasse::sendResetLink(['email' => $compte?->email ?? $enseignant->email]);

        if ($compte) {
            $compte->notify($reenvoi ? new MotDePasseReinitialiseParAdminNotification : new CompteCreeNotification);
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name,
            'action' => $reenvoi ? 'invitation_enseignant_renvoyee' : 'invitation_enseignant_envoyee',
            'model_type' => Enseignant::class,
            'model_id' => $enseignant->id,
            'resume' => ($reenvoi ? 'Lien de définition de mot de passe renvoyé à ' : 'Compte créé, lien de définition de mot de passe envoyé à ')
                .$enseignant->nomComplet()." ({$enseignant->email}) par ".(Auth::user()?->name ?? 'le système'),
        ]);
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
     * Dépose (ou remplace) le fichier d'une case, depuis l'écran de gestion
     * (un administrateur) — voir
     * App\Http\Controllers\Portail\PortailController::uploaderFichier()
     * pour le dépôt par l'enseignant lui-même depuis son propre espace,
     * MÊME LOGIQUE de création de App\Models\Document mais VOLONTAIREMENT
     * DUPLIQUÉE là-bas plutôt que réutilisée ici (creerDocumentDepose()
     * ci-dessous reste protected) : les deux contrôleurs vérifient des
     * droits d'accès complètement différents — ResourceAccess ici,
     * propriété de la fiche là-bas — les faire dépendre l'un de l'autre
     * risquerait de faire fuiter (ou de bloquer par erreur) l'un des deux
     * contrôles dans le contexte de l'autre.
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

    public function supprimerFichier(Enseignant $enseignant, EnseignantFichier $fichier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('enseignants', 'delete'), 403);
        abort_if($fichier->enseignant_id !== $enseignant->id, 404);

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

        $enseignant->utilisateur?->notify(new DossierRhValideNotification($enseignant));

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

    /** $uploadePar en paramètre (plutôt que Auth::id() en dur) uniquement pour rester cohérent avec le $uploadePar équivalent de PortailController — jamais appelée depuis là-bas (voir le docblock d'uploaderFichier() ci-dessus). */
    protected function creerDocumentDepose(Request $request, Enseignant $enseignant, EnseignantFichier $fichier, ?int $uploadePar): Document
    {
        $type = TypeDocument::query()->where('code', 'DOSSIER_ENSEIGNANT')->first();
        abort_if(! $type, 500, "Le type de document \"DOSSIER_ENSEIGNANT\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;
        $mimesAutorises = \App\Support\TypesFichiers::mimesPour($parametres->types_fichiers_autorises);

        $donnees = $request->validate([
            'fichier' => [
                'required', 'file', 'max:'.$tailleMaxKo,
                Rule::when(! empty($mimesAutorises), ['mimetypes:'.implode(',', $mimesAutorises)]),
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
                Rule::unique('users', 'email')->ignore($enseignant?->user_id),
            ],
            'emails_secondaires' => ['nullable', 'array'],
            'emails_secondaires.*' => ['nullable', 'email', 'max:150'],
            'telephone' => ['nullable', 'string', 'max:50'],
            'contacts_secondaires' => ['nullable', 'array'],
            'contacts_secondaires.*' => ['nullable', 'string', 'max:50'],
            'date_naissance' => ['nullable', 'date'],
            'lieu_naissance' => ['nullable', 'string', 'max:150'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'specialite' => ['nullable', 'string', 'max:150'],
            // `grade_id` : CONTRAIREMENT au choix initial (texte libre
            // réservé à l'administration), l'enseignant peut désormais le
            // choisir lui-même dans la liste déroulante — voir le docblock
            // de 2026_10_30_000002_remplacer_grade_texte_par_grade_id_sur_enseignants.php
            // et de PortailController::profilMettreAJour(). Reste modifiable
            // ici en cas de correction par l'administration.
            'grade_id' => ['nullable', Rule::exists('grades', 'id')],
            // `modules_enseignables` : déclaré par l'enseignant lui-même
            // (voir PortailController::profilMettreAJour()), modifiable
            // aussi ici en cas de correction par l'administration.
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
