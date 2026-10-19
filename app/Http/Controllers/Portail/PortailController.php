<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Enseignant;
use App\Models\EnseignantFichier;
use App\Models\Grade;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Support\AlerteDossierRh;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Espace personnel, minimal, réservé aux comptes "enseignant" (voir
 * App\Models\User::ROLE_ENSEIGNANT) — demande explicite du client : "les
 * enseignants pourront seulement se connecter à leur compte pour intégrer
 * leur document ou pour actualiser les informations de leur compte ou pour
 * télécharger un document". Routes `/mon-espace/*` (voir routes/web.php),
 * HORS du préfixe `/gestion` et rendues avec resources/views/layouts/portail.blade.php
 * (un layout entièrement neuf, minimal — pas la sidebar/topbar habituelle
 * de layouts/gestion.blade.php, qui exposerait tout le reste de la
 * plateforme).
 *
 * Toutes les vérifications ici portent sur la PROPRIÉTÉ de la fiche
 * (`$enseignant->user_id === Auth::id()`), jamais sur
 * App\Support\ResourceAccess (qui n'a aucune notion de "son propre
 * dossier") — MÊME PRINCIPE que le seul précédent de ce genre dans le
 * projet, App\Http\Controllers\MessagerieController (vérifications
 * ponctuelles `$conversation->utilisateur_id === $utilisateur->id`, jamais
 * via ResourceAccess). La fiche App\Models\Enseignant du visiteur est déjà
 * résolue et déposée sur la requête par
 * App\Http\Middleware\RestreindrePortailAuxEnseignants (clé
 * "enseignantConnecte") : AUCUNE méthode ci-dessous ne doit accepter un id
 * de fiche depuis l'URL/le formulaire — toujours celle de la session en
 * cours, jamais une autre (ce qui exclurait toute fuite vers le dossier
 * d'un autre enseignant).
 */
class PortailController extends Controller
{
    protected const TYPES_PHOTO_ACCEPTES = ['image/png', 'image/jpeg', 'image/webp'];

    protected function enseignantConnecte(Request $request): Enseignant
    {
        return $request->attributes->get('enseignantConnecte');
    }

    /**
     * Tableau de bord — nouvelle page d'accueil de l'espace enseignant
     * (demande explicite du client, "le tableau de bord enseignant n'est
     * pas assez riche") : identité + statut du dossier (validé/incomplet,
     * avec la liste NOMMÉE des pièces manquantes, lien direct vers chacune)
     * plutôt que de renvoyer directement sur "Mon profil", qui n'est qu'un
     * formulaire — voir routes/web.php (remplace la redirection de
     * `portail.index`).
     */
    public function tableauDeBord(Request $request): View
    {
        $enseignant = $this->enseignantConnecte($request);
        $enseignant->load(['fichiers.typePieceEnseignant']);

        $fichiers = $enseignant->fichiers->sortBy(fn (EnseignantFichier $f) => $f->typePieceEnseignant?->ordre ?? PHP_INT_MAX);
        $piecesManquantes = $fichiers->reject(fn (EnseignantFichier $f) => $f->estRemplie());

        return view('portail.tableau-de-bord', [
            'enseignant' => $enseignant,
            'piecesDeposees' => $fichiers->count() - $piecesManquantes->count(),
            'piecesTotal' => $fichiers->count(),
            'piecesManquantes' => $piecesManquantes,
        ]);
    }

    public function profil(Request $request): View
    {
        $enseignant = $this->enseignantConnecte($request);

        return view('portail.profil', [
            'enseignant' => $enseignant,
            'grades' => $this->gradesDisponibles($enseignant),
        ]);
    }

    /**
     * Grades actifs + le grade actuel de l'enseignant même s'il est devenu
     * inactif entre-temps (sinon son grade actuel disparaîtrait purement et
     * simplement de la liste déroulante) — MÊME PRINCIPE que partout
     * ailleurs dans ce projet où un référentiel désactivé reste affiché pour
     * la ligne qui l'utilise déjà (ex. ProgrammeController). Partagée avec
     * EnseignantController (admin), voir son docblock.
     */
    protected function gradesDisponibles(Enseignant $enseignant): \Illuminate\Database\Eloquent\Collection
    {
        return Grade::query()
            ->where(fn ($q) => $q->where('actif', true)->when($enseignant->grade_id, fn ($q2) => $q2->orWhere('id', $enseignant->grade_id)))
            ->orderBy('ordre')
            ->get();
    }

    /**
     * "Actualiser les informations de leur compte" — demande explicite du
     * client. LIMITÉ aux informations personnelles/de contact (nom,
     * prénoms, email + adresses mail secondaires, téléphone + contacts
     * secondaires, naissance, adresse, photo) PLUS `specialite`/
     * `modules_enseignables` (demande explicite du client, "permettre à
     * l'enseignant de modifier lui-même [sa spécialité]" et "lui permettre
     * de renseigner une liste de modules auquel il peut enseigner") —
     * `date_embauche` reste réservée à l'administration.
     *
     * `grade_id` : CONTRAIREMENT au choix initial (texte libre réservé à
     * l'administration, voir le docblock de 2026_10_29_000001_add_grade_et_modules_to_enseignants_table.php),
     * l'enseignant peut désormais choisir lui-même son grade dans la liste
     * déroulante de App\Models\Grade — demande explicite du client, "pour
     * le grade, mettre en place une liste déroulante et permettre à
     * l'enseignant de sélectionner son grade" (voir le docblock de
     * 2026_10_30_000002_remplacer_grade_texte_par_grade_id_sur_enseignants.php).
     * Reste aussi modifiable par l'administration en cas de correction
     * (voir EnseignantController::validerIdentite()).
     *
     * Changement de mot de passe — demande explicite du client, "intègre la
     * gestion des mots de passe également pour leur permettre de pouvoir
     * changer de mot de passe" : MÊME PRINCIPE de sécurité que
     * App\Http\Controllers\ProfilController::update() (équivalent
     * administrateur de cet écran), voir son docblock — resaisie du mot de
     * passe ACTUEL obligatoire ('current_password') avant tout changement,
     * jamais un simple nouveau mot de passe sans vérification. Champs
     * optionnels : laissés vides, rien ne change (voir 'required_with' et
     * le `filled()` plus bas) — jusqu'ici le seul moyen pour un enseignant
     * de changer son mot de passe était "Mot de passe oublié" depuis l'écran
     * de connexion (voir resources/views/portail/profil.blade.php, note
     * retirée en bas de page).
     */
    public function profilMettreAJour(Request $request): RedirectResponse
    {
        $enseignant = $this->enseignantConnecte($request);

        $parametres = Parametre::actuel();
        $tailleMaxPhotoKo = $parametres->taille_max_avatar_mo * 1024;

        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prenoms' => ['required', 'string', 'max:150'],
            'email' => [
                'required', 'email', 'max:150',
                Rule::unique('enseignants', 'email')->ignore($enseignant->id),
                Rule::unique('users', 'email')->ignore($enseignant->user_id),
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
            'grade_id' => ['nullable', Rule::exists('grades', 'id')],
            'modules_enseignables' => ['nullable', 'array'],
            'modules_enseignables.*' => ['nullable', 'string', 'max:150'],
            'photo' => ['nullable', 'image', 'mimetypes:'.implode(',', self::TYPES_PHOTO_ACCEPTES), 'max:'.$tailleMaxPhotoKo],
            'mot_de_passe_actuel' => ['required_with:nouveau_mot_de_passe', 'nullable', 'current_password'],
            'nouveau_mot_de_passe' => ['nullable', Password::default(), 'confirmed'],
        ]);

        $donnees['emails_secondaires'] = Enseignant::nettoyerListeTextuelle($donnees['emails_secondaires'] ?? []);
        $donnees['contacts_secondaires'] = Enseignant::nettoyerListeTextuelle($donnees['contacts_secondaires'] ?? []);
        $donnees['modules_enseignables'] = Enseignant::nettoyerListeTextuelle($donnees['modules_enseignables'] ?? []);

        $fichierPhoto = $request->file('photo');
        $nouveauMotDePasse = $donnees['nouveau_mot_de_passe'] ?? null;
        unset($donnees['photo'], $donnees['mot_de_passe_actuel'], $donnees['nouveau_mot_de_passe']);

        $enseignant->update($donnees);

        if ($fichierPhoto) {
            $ancienne = $enseignant->photo;
            $enseignant->forceFill(['photo' => $fichierPhoto->store('enseignant-photos', 'public')])->save();

            if ($ancienne) {
                Storage::disk('public')->delete($ancienne);
            }
        }

        // Le compte de connexion suit toujours le nom/l'email de la fiche —
        // même principe que EnseignantController::update() côté
        // administration. Mot de passe inclus dans la MÊME mise à jour
        // quand renseigné, plutôt qu'un second update() séparé.
        $attributsCompte = [
            'name' => $enseignant->nomComplet(),
            'email' => $enseignant->email,
        ];
        if (filled($nouveauMotDePasse)) {
            $attributsCompte['password'] = Hash::make($nouveauMotDePasse);
        }
        $enseignant->utilisateur?->update($attributsCompte);

        return back()->with('succes', 'Vos informations ont été mises à jour.');
    }

    public function documents(Request $request): View
    {
        $enseignant = $this->enseignantConnecte($request);
        $enseignant->load(['fichiers.document', 'fichiers.typePieceEnseignant']);

        $fichiers = $enseignant->fichiers->sortBy(fn (EnseignantFichier $f) => $f->typePieceEnseignant?->ordre ?? PHP_INT_MAX);

        return view('portail.documents', [
            'enseignant' => $enseignant,
            'fichiers' => $fichiers,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    /** Dépose (ou remplace) le fichier d'une de SES cases — jamais celle d'un autre enseignant (voir abort_if ci-dessous). */
    public function uploaderFichier(Request $request, EnseignantFichier $fichier): RedirectResponse
    {
        $enseignant = $this->enseignantConnecte($request);
        abort_if($fichier->enseignant_id !== $enseignant->id, 404);

        $type = TypeDocument::query()->where('code', 'DOSSIER_ENSEIGNANT')->first();
        abort_if(! $type, 500, "Le type de document \"DOSSIER_ENSEIGNANT\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;
        $mimesAutorises = TypesFichiers::mimesPour($parametres->types_fichiers_autorises);

        $donnees = $request->validate([
            'fichier' => [
                'required', 'file', 'max:'.$tailleMaxKo,
                Rule::when(! empty($mimesAutorises), ['mimetypes:'.implode(',', $mimesAutorises)]),
            ],
        ]);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        $document = Document::create([
            'description' => $enseignant->nomComplet().' — '.$fichier->libelle(),
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $fichier->document_id;
        $fichier->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        AlerteDossierRh::apresModificationDossier($enseignant);

        return back()->with('succes', 'Fichier déposé.');
    }

    /** Retire SA PROPRE pièce — la case reste disponible pour un nouveau dépôt. */
    public function supprimerFichier(Request $request, EnseignantFichier $fichier): RedirectResponse
    {
        $enseignant = $this->enseignantConnecte($request);
        abort_if($fichier->enseignant_id !== $enseignant->id, 404);

        if ($fichier->document_id) {
            Document::query()->find($fichier->document_id)?->delete();
            $fichier->update(['document_id' => null]);
        }

        AlerteDossierRh::apresModificationDossier($enseignant);

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }

    /**
     * Téléchargement d'UNE de SES pièces — route dédiée, distincte de la
     * route générale `documents.telecharger` (voir routes/web.php) : celle-ci
     * exige le droit ResourceAccess "documents" -> "Voir", qu'un enseignant
     * n'a jamais (voir database/seeders/RoleSeeder.php) — le contrôle
     * d'accès ici porte sur la PROPRIÉTÉ de la pièce, pas sur un droit de
     * ressource (voir le docblock de la classe).
     */
    public function telechargerFichier(Request $request, EnseignantFichier $fichier): StreamedResponse
    {
        $enseignant = $this->enseignantConnecte($request);
        abort_if($fichier->enseignant_id !== $enseignant->id, 404);
        abort_unless($fichier->document_id, 404);

        $document = $fichier->document;
        abort_unless($document && Storage::disk('documents')->exists($document->chemin), 404);

        return Storage::disk('documents')->download($document->chemin, $document->nom_original);
    }
}
