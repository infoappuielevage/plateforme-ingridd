<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Parametre;
use App\Models\Personnel;
use App\Models\PersonnelFichier;
use App\Models\TypeDocument;
use App\Support\AlerteDossierRh;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Mon dossier" — demande explicite du client : un membre du personnel qui a
 * AUSSI d'autres droits sur la plateforme (secrétariat, chargée de cours...)
 * doit pouvoir voir et modifier SON PROPRE dossier RH (infos, photo,
 * documents), EN PLUS de tout le reste de son accès normal — contrairement
 * au module Enseignant (toujours restreint à /mon-espace, voir
 * App\Http\Controllers\Portail\PortailController), le personnel garde ici
 * l'intégralité de son accès habituel à /gestion/*. D'où des routes DANS le
 * groupe `gestion.` (voir routes/web.php), rendues avec le layout habituel
 * (resources/views/layouts/gestion.blade.php), jamais le layout minimal
 * réservé aux enseignants.
 *
 * Même principe de contrôle d'accès que PortailController (voir son
 * docblock) : tout repose sur la PROPRIÉTÉ de la fiche
 * (`personnels.user_id === Auth::id()`), JAMAIS sur App\Support\ResourceAccess
 * (qui n'a aucune notion de "son propre dossier" — le droit "personnel" ->
 * "Voir"/"Modifier" gouverne la gestion des AUTRES fiches, pas la sienne).
 * Un utilisateur sans fiche Personnel liée reçoit un 404 sur toutes les
 * actions ci-dessous (voir personnelConnecte()) — cohérent avec le lien
 * "Mon dossier" du menu, lui aussi masqué dans ce cas (voir
 * resources/views/layouts/gestion.blade.php).
 */
class MonDossierPersonnelController extends Controller
{
    protected const TYPES_PHOTO_ACCEPTES = ['image/png', 'image/jpeg', 'image/webp'];

    protected function personnelConnecte(): Personnel
    {
        $personnel = Personnel::query()->where('user_id', Auth::id())->first();

        abort_unless($personnel, 404, "Aucun dossier personnel n'est associé à votre compte.");

        return $personnel;
    }

    public function show(): View
    {
        $personnel = $this->personnelConnecte();
        $personnel->load(['fichiers.document', 'fichiers.typePiecePersonnel']);

        $fichiers = $personnel->fichiers->sortBy(fn (PersonnelFichier $f) => $f->typePiecePersonnel?->ordre ?? PHP_INT_MAX);

        return view('gestion.mon-dossier-personnel.show', [
            'personnel' => $personnel,
            'fichiers' => $fichiers,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    /**
     * MÊME PRINCIPE que PortailController::profilMettreAJour() — volontairement
     * limité aux informations personnelles/de contact : `fonction`/
     * `date_embauche`/le rôle du compte restent réservés à l'administration
     * (Ressources humaines > Personnel), ce ne sont pas des informations
     * que la personne doit pouvoir changer elle-même.
     */
    public function update(Request $request): RedirectResponse
    {
        $personnel = $this->personnelConnecte();

        $parametres = Parametre::actuel();
        $tailleMaxPhotoKo = $parametres->taille_max_avatar_mo * 1024;

        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prenoms' => ['required', 'string', 'max:150'],
            'email' => [
                'required', 'email', 'max:150',
                Rule::unique('personnels', 'email')->ignore($personnel->id),
                Rule::unique('users', 'email')->ignore($personnel->user_id),
            ],
            'telephone' => ['nullable', 'string', 'max:50'],
            'date_naissance' => ['nullable', 'date'],
            'lieu_naissance' => ['nullable', 'string', 'max:150'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimetypes:'.implode(',', self::TYPES_PHOTO_ACCEPTES), 'max:'.$tailleMaxPhotoKo],
        ]);

        $fichierPhoto = $request->file('photo');
        unset($donnees['photo']);

        $personnel->update($donnees);

        if ($fichierPhoto) {
            $ancienne = $personnel->photo;
            $personnel->forceFill(['photo' => $fichierPhoto->store('personnel-photos', 'public')])->save();

            if ($ancienne) {
                Storage::disk('public')->delete($ancienne);
            }
        }

        // Le compte de connexion suit toujours le nom/l'email de la fiche —
        // jamais le rôle ici (contrairement à PersonnelController::update(),
        // réservé à l'administration) : la personne ne doit jamais pouvoir
        // changer ses propres permissions depuis son propre dossier.
        $personnel->utilisateur?->update([
            'name' => $personnel->nomComplet(),
            'email' => $personnel->email,
        ]);

        return back()->with('succes', 'Vos informations ont été mises à jour.');
    }

    /** Dépose (ou remplace) le fichier d'une de SES cases — jamais celle d'un autre membre du personnel (voir abort_if ci-dessous). */
    public function uploaderFichier(Request $request, PersonnelFichier $fichier): RedirectResponse
    {
        $personnel = $this->personnelConnecte();
        abort_if($fichier->personnel_id !== $personnel->id, 404);

        $type = TypeDocument::query()->where('code', 'DOSSIER_PERSONNEL')->first();
        abort_if(! $type, 500, "Le type de document \"DOSSIER_PERSONNEL\" est introuvable — contactez l'administrateur.");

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
            'description' => $personnel->nomComplet().' — '.$fichier->libelle(),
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

        AlerteDossierRh::apresModificationDossier($personnel);

        return back()->with('succes', 'Fichier déposé.');
    }

    /** Retire SA PROPRE pièce — la case reste disponible pour un nouveau dépôt. */
    public function supprimerFichier(PersonnelFichier $fichier): RedirectResponse
    {
        $personnel = $this->personnelConnecte();
        abort_if($fichier->personnel_id !== $personnel->id, 404);

        if ($fichier->document_id) {
            Document::query()->find($fichier->document_id)?->delete();
            $fichier->update(['document_id' => null]);
        }

        AlerteDossierRh::apresModificationDossier($personnel);

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }

    /**
     * Téléchargement d'UNE de SES pièces — route dédiée, distincte de la
     * route générale `documents.telecharger` (voir routes/web.php) : celle-ci
     * exige le droit ResourceAccess "personnel" -> "Voir", qu'un compte
     * "agent dossier uniquement" (voir App\Support\ResourceAccess::
     * roleADesDroits()) n'a jamais — MÊME PRINCIPE que
     * PortailController::telechargerFichier().
     */
    public function telechargerFichier(PersonnelFichier $fichier): StreamedResponse
    {
        $personnel = $this->personnelConnecte();
        abort_if($fichier->personnel_id !== $personnel->id, 404);
        abort_unless($fichier->document_id, 404);

        $document = $fichier->document;
        abort_unless($document && Storage::disk('documents')->exists($document->chemin), 404);

        return Storage::disk('documents')->download($document->chemin, $document->nom_original);
    }
}
