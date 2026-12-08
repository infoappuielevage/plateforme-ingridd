<?php

use App\Http\Controllers\AssuranceController;
use App\Http\Controllers\AttestationController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\AutreDocumentController;
use App\Http\Controllers\BilanCoursSoirController;
use App\Http\Controllers\CahierPedagogiqueController;
use App\Http\Controllers\CandidatBtsController;
use App\Http\Controllers\CanevasMemoireController;
use App\Http\Controllers\CertificatSalubriteController;
use App\Http\Controllers\ChampSupplementaireController;
use App\Http\Controllers\ClassementMesriController;
use App\Http\Controllers\CongeController;
use App\Http\Controllers\ConseilController;
use App\Http\Controllers\ContratController;
use App\Http\Controllers\CorbeilleGlobaleController;
use App\Http\Controllers\CourrierArriveeController;
use App\Http\Controllers\CourrierDepartController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepenseController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DossierIngriddController;
use App\Http\Controllers\EnseignantController;
use App\Http\Controllers\EtatFinancierController;
use App\Http\Controllers\EtudiantController;
use App\Http\Controllers\FicheRenseignementController;
use App\Http\Controllers\FichiersTemporairesController;
use App\Http\Controllers\DonneesDemoController;
use App\Http\Controllers\ListeEtudiantController;
use App\Http\Controllers\ImpotDocumentController;
use App\Http\Controllers\ListeFinanceEtudiantController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MiseAJourController;
use App\Http\Controllers\NoteInformationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OstController;
use App\Http\Controllers\ParametresController;
use App\Http\Controllers\PersonnelController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\ProgrammeController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PvSoutenanceController;
use App\Http\Controllers\RapportIngriddController;
use App\Http\Controllers\RecetteDossierController;
use App\Http\Controllers\RecetteScolariteController;
use App\Http\Controllers\ReferentielController;
use App\Http\Controllers\ReleveBancaireController;
use App\Http\Controllers\ReunionController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SauvegardeController;
use App\Http\Controllers\SecretariatController;
use App\Http\Controllers\SessionDeliberationController;
use App\Http\Controllers\SessionReleveController;
use App\Http\Controllers\SessionSoutenanceController;
use App\Http\Controllers\SortieEtudeController;
use App\Http\Controllers\StatistiqueEtudiantController;
use App\Http\Controllers\StatistiqueIngriddController;
use App\Http\Controllers\SuiviEtudiantController;
use App\Http\Controllers\SyllabusController;
use App\Http\Controllers\TypeAutreDocumentController;
use App\Http\Controllers\TypeContratController;
use App\Http\Controllers\TypeCongeController;
use App\Http\Controllers\TypeDepenseController;
use App\Http\Controllers\TypeDocumentController;
use App\Http\Controllers\TypeFicheRenseignementController;
use App\Http\Controllers\TypePieceEnseignantController;
use App\Http\Controllers\TypePieceEtudiantController;
use App\Http\Controllers\TypePiecePersonnelController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VisaPubliciteController;
use App\Models\Document;
use App\Models\TypeContrat;
use App\Models\TypeConge;
use App\Models\TypeDepense;
use App\Models\User;
use App\Support\ResourceAccess;
use App\Support\TypesEcranDedie;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
|--------------------------------------------------------------------------
| Espace de gestion (remplace le panneau Filament)
|--------------------------------------------------------------------------
|
| Sur demande explicite du client ("je ne veux plus utiliser Filament dans
| mon projet, trop complexe à modifier"), reconstruit en Blade + Bootstrap
| classique, dans le style de son projet "bibliothèque numérique" — voir
| resources/views/layouts/gestion.blade.php pour le détail.
|
| Préfixe `/gestion` VOLONTAIREMENT différent de `/admin` (toujours occupé
| par le panneau Filament, laissé en place le temps de la validation) : les
| deux coexistent sans se marcher dessus pendant la transition. Une fois
| cette nouvelle interface validée par le client, `/admin` sera libéré
| (Filament retiré) et ce préfixe pourra devenir `/admin` à son tour.
|
| Le nom de route `login` (et lui seul) est important : c'est celui que le
| middleware `auth` de Laravel utilise par défaut pour rediriger un visiteur
| non connecté.
*/

// Page d'accueil : renvoie directement vers la connexion (sur demande du
// client) — cette plateforme n'a pas de vitrine publique, la page par
// défaut de Laravel (resources/views/welcome.blade.php) n'a donc aucune
// utilité ici. `Auth::check()` redirige un utilisateur déjà connecté droit
// vers son tableau de bord plutôt que de lui remontrer l'écran de
// connexion inutilement.
Route::get('/', function () {
    return redirect()->route(Auth::check() ? 'gestion.dashboard' : 'login');
});

Route::middleware('web')->group(function () {
    Route::get('/connexion', [AuthController::class, 'formulaire'])->name('login');
    Route::post('/gestion/connexion', [AuthController::class, 'connexion'])->name('gestion.connexion.soumettre');

    // Mot de passe oublié : s'appuie sur le broker Laravel standard déjà
    // configuré (config/auth.php, table password_reset_tokens — rien de
    // nouveau à migrer). Noms de routes volontairement différents des noms
    // par défaut de Laravel ("password.request"/"password.reset") pour
    // rester dans le style français du reste du projet — voir
    // AppServiceProvider::boot() qui indique à Laravel d'utiliser
    // "mot-de-passe.reinitialiser" (ResetPassword::createUrlUsing) à la
    // place du nom par défaut pour construire le lien envoyé par email.
    Route::get('/mot-de-passe-oublie', [AuthController::class, 'formulaireOubli'])->name('mot-de-passe.oublie');
    Route::post('/mot-de-passe-oublie', [AuthController::class, 'envoyerLienReinitialisation'])->name('mot-de-passe.envoyer');
    Route::get('/reinitialiser-mot-de-passe/{token}', [AuthController::class, 'formulaireReinitialisation'])->name('mot-de-passe.reinitialiser');
    Route::post('/reinitialiser-mot-de-passe', [AuthController::class, 'reinitialiserMotDePasse'])->name('mot-de-passe.mettre-a-jour');
});

Route::middleware(['web', 'auth'])->prefix('gestion')->name('gestion.')->group(function () {
    Route::post('/deconnexion', [AuthController::class, 'deconnexion'])->name('deconnexion');
    Route::get('/tableau-de-bord', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/historique', [AuditLogController::class, 'index'])->name('historique.index');

    // Mon profil — chaque utilisateur connecté modifie son propre compte ici,
    // voir le docblock de App\Http\Controllers\ProfilController.
    Route::prefix('profil')->name('profil.')->group(function () {
        Route::get('/', [ProfilController::class, 'edit'])->name('edit');
        Route::put('/', [ProfilController::class, 'update'])->name('update');
    });

    // Cloche de notifications (voir layouts/gestion.blade.php) — chacun ne
    // gère que les SIENNES, voir le docblock de NotificationController.
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/tout-marquer-comme-lu', [NotificationController::class, 'toutMarquerCommeLue'])->name('tout-marquer-comme-lu');
        Route::post('/{notification}/marquer-comme-lue', [NotificationController::class, 'marquerCommeLue'])->name('marquer-comme-lue');
        // Sondage sitewide de la pastille/son (voir NotificationController::nombreNonLues()).
        Route::get('/non-lues/nombre', [NotificationController::class, 'nombreNonLues'])->name('nombre-non-lues');
    });

    Route::prefix('documents')->name('documents.')->group(function () {
        Route::get('/', [DocumentController::class, 'index'])->name('index');
        Route::get('/creer', [DocumentController::class, 'create'])->name('create');
        Route::post('/', [DocumentController::class, 'store'])->name('store');
        // Export Excel — demandé par le client, voir le docblock de export().
        Route::get('/export', [DocumentController::class, 'export'])->name('export');
        // Avant les routes `{document}` ci-dessous : "corbeille" ne doit
        // jamais être interprété comme un id de document.
        Route::delete('/corbeille/vider', [DocumentController::class, 'viderCorbeille'])->name('corbeille.vider');
        // Actions groupées (sélection multiple via cases à cocher, voir
        // resources/views/gestion/documents/index.blade.php) — en POST,
        // jamais DELETE : un même <form> partage plusieurs boutons de
        // soumission avec des `formaction` différents, et HTML ne connaît
        // pas de `formmethod="delete"`.
        Route::post('/corbeille-groupee', [DocumentController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [DocumentController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [DocumentController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::get('/{document}/modifier', [DocumentController::class, 'edit'])->name('edit');
        Route::put('/{document}', [DocumentController::class, 'update'])->name('update');
        Route::delete('/{document}', [DocumentController::class, 'destroy'])->name('destroy');
        // `{document}` non typé (int, pas Document $document) sur restaurer/
        // supprimer définitivement : la liaison de route implicite habituelle
        // exclut les enregistrements corbeillés (SoftDeletes), voir
        // DocumentController::restore()/forceDestroy() qui vont chercher
        // eux-mêmes avec onlyTrashed().
        Route::post('/{document}/restaurer', [DocumentController::class, 'restore'])->name('restore');
        Route::delete('/{document}/definitivement', [DocumentController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{document}/basculer-retrait', [DocumentController::class, 'basculerRetrait'])->name('basculer-retrait');
        // Verrouillage des documents (voir App\Support\Verrouillage) —
        // verrouillage manuel et déverrouillage explicite, gérés par le droit
        // ResourceAccess "verrouillage_documents" > "Modifier" (voir
        // DocumentController::verrouiller()/deverrouiller()).
        Route::post('/{document}/verrouiller', [DocumentController::class, 'verrouiller'])->name('verrouiller');
        Route::post('/{document}/deverrouiller', [DocumentController::class, 'deverrouiller'])->name('deverrouiller');
    });

    // Gestion des PV de délibération — structure dédiée (voir le docblock de
    // App\Http\Controllers\SessionDeliberationController), remplace le simple
    // "un document = un fichier" utilisé jusqu'ici pour ce type. Chaque
    // fichier déposé (note d'information, PV par semestre/année de thèse)
    // reste un App\Models\Document ordinaire, d'où les deux sous-routes
    // `fichiers/{fichier}` qui délèguent le dépôt/retrait à ce contrôleur
    // plutôt qu'à DocumentController.
    Route::prefix('sessions-deliberation')->name('sessions-deliberation.')->group(function () {
        Route::get('/', [SessionDeliberationController::class, 'index'])->name('index');
        Route::get('/creer', [SessionDeliberationController::class, 'create'])->name('create');
        Route::post('/', [SessionDeliberationController::class, 'store'])->name('store');
        // Export Excel — demandé par le client, AVANT "/{sessionDeliberation}"
        // pour les mêmes raisons que les actions groupées ci-dessous.
        Route::get('/export', [SessionDeliberationController::class, 'export'])->name('export');
        // "Vider la corbeille" — MÊME PRINCIPE que documents.corbeille.vider
        // plus haut, déclarée AVANT les routes `{sessionDeliberation}` pour
        // que "corbeille" ne soit jamais pris pour un id.
        Route::delete('/corbeille/vider', [SessionDeliberationController::class, 'viderCorbeille'])->name('corbeille.vider');
        // Actions groupées (sélection multiple via cases à cocher, voir
        // resources/views/gestion/sessions-deliberation/index.blade.php) —
        // MÊME PRINCIPE que documents.corbeille-groupee et consorts plus
        // haut, déclarées AVANT les routes `{sessionDeliberation}` pour que
        // "corbeille-groupee" ne soit jamais pris pour un id.
        Route::post('/corbeille-groupee', [SessionDeliberationController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [SessionDeliberationController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [SessionDeliberationController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::get('/{sessionDeliberation}', [SessionDeliberationController::class, 'show'])->name('show');
        Route::put('/{sessionDeliberation}', [SessionDeliberationController::class, 'update'])->name('update');
        Route::delete('/{sessionDeliberation}', [SessionDeliberationController::class, 'destroy'])->name('destroy');
        // Non typés (int), comme les autres restaurer/définitivement : la
        // liaison de route implicite exclut les enregistrements corbeillés.
        Route::post('/{sessionDeliberation}/restaurer', [SessionDeliberationController::class, 'restore'])->name('restore');
        Route::delete('/{sessionDeliberation}/definitivement', [SessionDeliberationController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{sessionDeliberation}/fichiers/{fichier}', [SessionDeliberationController::class, 'uploaderFichier'])->name('fichiers.store');
        Route::delete('/{sessionDeliberation}/fichiers/{fichier}', [SessionDeliberationController::class, 'supprimerFichier'])->name('fichiers.destroy');
    });

    // Gestion des Relevés de notes — MIROIR volontaire du groupe
    // "sessions-deliberation" ci-dessus (voir le docblock de
    // App\Http\Controllers\SessionReleveController), "même chose que pour le
    // PV de délibération" sur demande explicite du client.
    Route::prefix('sessions-releves')->name('sessions-releves.')->group(function () {
        Route::get('/', [SessionReleveController::class, 'index'])->name('index');
        Route::get('/creer', [SessionReleveController::class, 'create'])->name('create');
        Route::post('/', [SessionReleveController::class, 'store'])->name('store');
        // Export Excel — même principe que "sessions-deliberation" ci-dessus.
        Route::get('/export', [SessionReleveController::class, 'export'])->name('export');
        // "Vider la corbeille" — même principe que le groupe "sessions-deliberation" ci-dessus.
        Route::delete('/corbeille/vider', [SessionReleveController::class, 'viderCorbeille'])->name('corbeille.vider');
        // Actions groupées — même principe que le groupe "sessions-deliberation" ci-dessus.
        Route::post('/corbeille-groupee', [SessionReleveController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [SessionReleveController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [SessionReleveController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::get('/{sessionReleve}', [SessionReleveController::class, 'show'])->name('show');
        Route::put('/{sessionReleve}', [SessionReleveController::class, 'update'])->name('update');
        Route::delete('/{sessionReleve}', [SessionReleveController::class, 'destroy'])->name('destroy');
        Route::post('/{sessionReleve}/restaurer', [SessionReleveController::class, 'restore'])->name('restore');
        Route::delete('/{sessionReleve}/definitivement', [SessionReleveController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{sessionReleve}/fichiers/{fichier}', [SessionReleveController::class, 'uploaderFichier'])->name('fichiers.store');
        Route::delete('/{sessionReleve}/fichiers/{fichier}', [SessionReleveController::class, 'supprimerFichier'])->name('fichiers.destroy');
    });

    // Gestion des PV de soutenance — structure dédiée (demande explicite du
    // client, à partir d'un exemple de registre papier), voir le docblock de
    // App\Http\Controllers\PvSoutenanceController. Contrairement aux deux
    // groupes ci-dessus, UN enregistrement = UN étudiant (pas une filière
    // entière pour une session), d'où une route `/{pvSoutenance}/modifier`
    // classique en plus (tous les champs restent modifiables ici, voir le
    // docblock de update() sur le contrôleur).
    Route::prefix('pv-soutenances')->name('pv-soutenances.')->group(function () {
        Route::get('/', [PvSoutenanceController::class, 'index'])->name('index');
        Route::get('/creer', [PvSoutenanceController::class, 'create'])->name('create');
        Route::post('/', [PvSoutenanceController::class, 'store'])->name('store');
        // Export Excel — demandé par le client, AVANT "/{pvSoutenance}" pour
        // les mêmes raisons que les actions groupées ci-dessous.
        Route::get('/export', [PvSoutenanceController::class, 'export'])->name('export');
        // Import Excel (liste des étudiants avec toutes leurs informations) —
        // demande explicite du client ("importer la liste des étudiants avec
        // tout les information a traver un fichier excel, après on pourrai
        // importer les fichier comme ce qui est deja en place"), MÊME
        // PRINCIPE que etudiants.import.* ci-dessous : déclarées AVANT
        // "/{pvSoutenance}" pour que "import"/"export" ne soient jamais pris
        // pour un id.
        // Statistiques — demande explicite du client ("un onglet ou bouton
        // pour qu'on puisse avoir les statistiques de soutenance"), déclarée
        // AVANT "/{pvSoutenance}" pour les mêmes raisons que "/export" plus
        // haut (qu'elle ne soit jamais prise pour un id).
        Route::get('/statistiques', [PvSoutenanceController::class, 'statistiques'])->name('statistiques');
        Route::get('/import', [PvSoutenanceController::class, 'formulaireImport'])->name('import.formulaire');
        Route::get('/import/modele', [PvSoutenanceController::class, 'modeleImport'])->name('import.modele');
        Route::post('/import', [PvSoutenanceController::class, 'import'])->name('import');
        // Aperçu avant import (08/12/2026) : envoyer → voir ligne par ligne → confirmer ou annuler.
        Route::post('/import/apercu', [PvSoutenanceController::class, 'apercuImport'])->name('import.envoyer');
        Route::get('/import/apercu/{jeton}', [PvSoutenanceController::class, 'afficherApercuImport'])->name('import.apercu');
        Route::post('/import/apercu/{jeton}/confirmer', [PvSoutenanceController::class, 'confirmerImport'])->name('import.confirmer');
        Route::post('/import/apercu/{jeton}/annuler', [PvSoutenanceController::class, 'annulerImport'])->name('import.annuler');
        // "Vider la corbeille" — MÊME PRINCIPE que documents.corbeille.vider plus haut.
        Route::delete('/corbeille/vider', [PvSoutenanceController::class, 'viderCorbeille'])->name('corbeille.vider');
        // Actions groupées (sélection multiple via cases à cocher, voir
        // resources/views/gestion/pv-soutenances/index.blade.php) — MÊME
        // PRINCIPE que documents.corbeille-groupee et consorts plus haut.
        Route::post('/corbeille-groupee', [PvSoutenanceController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [PvSoutenanceController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [PvSoutenanceController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::get('/{pvSoutenance}', [PvSoutenanceController::class, 'show'])->name('show');
        // PDF récapitulatif — demande explicite du client, voir le docblock
        // d'App\Http\Controllers\PvSoutenanceController::telechargerPdf().
        Route::get('/{pvSoutenance}/pdf', [PvSoutenanceController::class, 'telechargerPdf'])->name('pdf');
        Route::get('/{pvSoutenance}/modifier', [PvSoutenanceController::class, 'edit'])->name('edit');
        Route::put('/{pvSoutenance}', [PvSoutenanceController::class, 'update'])->name('update');
        Route::delete('/{pvSoutenance}', [PvSoutenanceController::class, 'destroy'])->name('destroy');
        Route::post('/{pvSoutenance}/restaurer', [PvSoutenanceController::class, 'restore'])->name('restore');
        Route::delete('/{pvSoutenance}/definitivement', [PvSoutenanceController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{pvSoutenance}/fichiers/{fichier}', [PvSoutenanceController::class, 'uploaderFichier'])->name('fichiers.store');
        Route::delete('/{pvSoutenance}/fichiers/{fichier}', [PvSoutenanceController::class, 'supprimerFichier'])->name('fichiers.destroy');
        // Retrait PHYSIQUE du diplôme — qui est venu le chercher et quand
        // (demande explicite du client), voir le docblock de
        // PvSoutenanceController::enregistrerRetraitDiplome(). Rattaché au PV
        // lui-même (pas à une case), voir le docblock d'App\Models\PvSoutenance.
        Route::post('/{pvSoutenance}/retrait-diplome', [PvSoutenanceController::class, 'enregistrerRetraitDiplome'])->name('retrait-diplome.store');
        Route::delete('/{pvSoutenance}/retrait-diplome', [PvSoutenanceController::class, 'annulerRetraitDiplome'])->name('retrait-diplome.destroy');
        // Retrait PHYSIQUE de l'attestation de succès — EXACT MIROIR des deux
        // routes ci-dessus (demande explicite du client, "comme pour le
        // diplôme"), voir PvSoutenanceController::enregistrerRetraitAttestationSucces().
        Route::post('/{pvSoutenance}/retrait-attestation-succes', [PvSoutenanceController::class, 'enregistrerRetraitAttestationSucces'])->name('retrait-attestation-succes.store');
        Route::delete('/{pvSoutenance}/retrait-attestation-succes', [PvSoutenanceController::class, 'annulerRetraitAttestationSucces'])->name('retrait-attestation-succes.destroy');
    });

    // "Sessions de soutenance" — demande explicite du client, menu distinct
    // de pv-soutenances (un enregistrement par étudiant) ci-dessus. Voir le
    // docblock de App\Http\Controllers\SessionSoutenanceController. Deux
    // sous-routes fichiers distinctes (programme/liste-attestations) — MÊME
    // PRINCIPE que rapports-ingridd.fichier-rentree/fichier-fin-annee plus
    // bas (deux volets fixes par ligne).
    Route::prefix('sessions-soutenance')->name('sessions-soutenance.')->group(function () {
        Route::get('/', [SessionSoutenanceController::class, 'index'])->name('index');
        Route::get('/creer', [SessionSoutenanceController::class, 'create'])->name('create');
        Route::post('/', [SessionSoutenanceController::class, 'store'])->name('store');
        Route::delete('/corbeille/vider', [SessionSoutenanceController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{session}', [SessionSoutenanceController::class, 'show'])->name('show');
        Route::get('/{session}/modifier', [SessionSoutenanceController::class, 'edit'])->name('edit');
        Route::put('/{session}', [SessionSoutenanceController::class, 'update'])->name('update');
        Route::delete('/{session}', [SessionSoutenanceController::class, 'destroy'])->name('destroy');
        Route::post('/{session}/restaurer', [SessionSoutenanceController::class, 'restore'])->name('restore');
        Route::delete('/{session}/definitivement', [SessionSoutenanceController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-contrats.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [SessionSoutenanceController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [SessionSoutenanceController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [SessionSoutenanceController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::post('/{session}/programme', [SessionSoutenanceController::class, 'uploaderProgramme'])->name('programme.store');
        Route::delete('/{session}/programme', [SessionSoutenanceController::class, 'supprimerProgramme'])->name('programme.destroy');
        Route::post('/{session}/liste-attestations', [SessionSoutenanceController::class, 'uploaderListeAttestations'])->name('liste-attestations.store');
        Route::delete('/{session}/liste-attestations', [SessionSoutenanceController::class, 'supprimerListeAttestations'])->name('liste-attestations.destroy');
    });

    // Gestion des PV de réunion — structure dédiée (demande explicite du
    // client, "avançons sur le PV des réunions"), voir le docblock de
    // App\Http\Controllers\ReunionController. Comme PvSoutenanceController,
    // TOUS les champs restent modifiables après création, d'où la route
    // `/{reunion}/modifier` classique. Contrairement aux trois groupes
    // ci-dessus, deux sous-routes fichiers distinctes : `rapport` (case fixe
    // unique) et `pieces-jointes` (liste en nombre libre, voir le docblock
    // du contrôleur).
    Route::prefix('reunions')->name('reunions.')->group(function () {
        Route::get('/', [ReunionController::class, 'index'])->name('index');
        Route::get('/creer', [ReunionController::class, 'create'])->name('create');
        Route::post('/', [ReunionController::class, 'store'])->name('store');
        // Export Excel — demandé par le client, AVANT "/{reunion}" pour les
        // mêmes raisons que les actions groupées ci-dessous.
        Route::get('/export', [ReunionController::class, 'export'])->name('export');
        // "Vider la corbeille" — même principe que les autres écrans dédiés ci-dessus.
        Route::delete('/corbeille/vider', [ReunionController::class, 'viderCorbeille'])->name('corbeille.vider');
        // Actions groupées — même principe que les autres écrans dédiés ci-dessus.
        Route::post('/corbeille-groupee', [ReunionController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [ReunionController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [ReunionController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::get('/{reunion}', [ReunionController::class, 'show'])->name('show');
        Route::get('/{reunion}/modifier', [ReunionController::class, 'edit'])->name('edit');
        Route::put('/{reunion}', [ReunionController::class, 'update'])->name('update');
        Route::delete('/{reunion}', [ReunionController::class, 'destroy'])->name('destroy');
        Route::post('/{reunion}/restaurer', [ReunionController::class, 'restore'])->name('restore');
        Route::delete('/{reunion}/definitivement', [ReunionController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{reunion}/rapport', [ReunionController::class, 'uploaderRapport'])->name('rapport.store');
        Route::delete('/{reunion}/rapport', [ReunionController::class, 'supprimerRapport'])->name('rapport.destroy');
        Route::post('/{reunion}/pieces-jointes', [ReunionController::class, 'ajouterPieceJointe'])->name('pieces-jointes.store');
        Route::delete('/{reunion}/pieces-jointes/{fichier}', [ReunionController::class, 'supprimerPieceJointe'])->name('pieces-jointes.destroy');
    });

    // Gestion du dossier étudiant — structure dédiée (demande explicite du
    // client, "travaillons sur le dossier étudiant"), voir le docblock de
    // App\Http\Controllers\EtudiantController. Particularité propre à cet
    // écran : un historique d'inscriptions par année académique (niveau +
    // filière changent chaque année) en plus des pièces en liste libre déjà
    // vues sur les réunions.
    // Statistiques des étudiants (07/12/2026) — voir
    // App\Http\Controllers\StatistiqueEtudiantController.
    Route::get('/statistiques-etudiants', [StatistiqueEtudiantController::class, 'index'])->name('statistiques-etudiants.index');
    Route::get('/statistiques-etudiants/export', [StatistiqueEtudiantController::class, 'export'])->name('statistiques-etudiants.export');

    Route::prefix('etudiants')->name('etudiants.')->group(function () {
        Route::get('/', [EtudiantController::class, 'index'])->name('index');
        Route::get('/creer', [EtudiantController::class, 'create'])->name('create');
        Route::post('/', [EtudiantController::class, 'store'])->name('store');
        // Actions groupées (sélection multiple via cases à cocher, voir
        // resources/views/gestion/etudiants/index.blade.php) — MÊME PRINCIPE
        // que documents.corbeille-groupee/corbeille.restaurer-groupe/
        // corbeille.force-destroy-groupe ci-dessus : toujours en POST (un
        // même <form> partage plusieurs boutons avec des `formaction`
        // différentes, et HTML ne connaît pas de `formmethod="delete"`), et
        // déclarées AVANT les routes `{etudiant}` ci-dessous pour que
        // "corbeille-groupee" ne soit jamais pris pour un id d'étudiant.
        Route::post('/corbeille-groupee', [EtudiantController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/actions-groupees', [EtudiantController::class, 'actionGroupee'])->name('actions-groupees');
        Route::post('/corbeille/restaurer-groupe', [EtudiantController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [EtudiantController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        // "Vider la corbeille" — même principe que les actions groupées ci-dessus.
        Route::delete('/corbeille/vider', [EtudiantController::class, 'viderCorbeille'])->name('corbeille.vider');
        // Export/import Excel — demandés par le client, voir le docblock de
        // export()/import() ci-dessous. Mêmes précautions d'ordre que les
        // actions groupées plus haut : déclarées AVANT "/{etudiant}" pour
        // que "export"/"import" ne soient jamais pris pour un id.
        Route::get('/export', [EtudiantController::class, 'export'])->name('export');
        Route::get('/import', [EtudiantController::class, 'formulaireImport'])->name('import.formulaire');
        Route::get('/import/modele', [EtudiantController::class, 'modeleImport'])->name('import.modele');
        Route::post('/import', [EtudiantController::class, 'import'])->name('import');
        // Import du suivi (identité complète, parcours, stages) — 07/12/2026,
        // voir App\Support\Etudiants\ImportSuivi.
        Route::get('/import-suivi/modele', [SuiviEtudiantController::class, 'modeleImport'])->name('import-suivi.modele');
        Route::post('/import-suivi', [SuiviEtudiantController::class, 'import'])->name('import-suivi');
        // Aperçu avant import (08/12/2026) : envoi → aperçu simulé → confirmer / annuler.
        Route::post('/import-suivi/apercu', [SuiviEtudiantController::class, 'apercuImport'])->name('import-suivi.envoyer');
        Route::get('/import-suivi/apercu/{jeton}', [SuiviEtudiantController::class, 'afficherApercu'])->name('import-suivi.apercu');
        Route::post('/import-suivi/apercu/{jeton}/confirmer', [SuiviEtudiantController::class, 'confirmerImport'])->name('import-suivi.confirmer');
        Route::post('/import-suivi/apercu/{jeton}/annuler', [SuiviEtudiantController::class, 'annulerImport'])->name('import-suivi.annuler');
        Route::get('/{etudiant}', [EtudiantController::class, 'show'])->name('show');
        // Archive ZIP du dossier complet — demande explicite du client, voir
        // le docblock d'App\Http\Controllers\EtudiantController::telechargerZip().
        Route::get('/{etudiant}/zip', [EtudiantController::class, 'telechargerZip'])->name('zip');
        // Le même PDF que celui inclus dans l'archive ci-dessus, mais
        // téléchargé seul — demande explicite du client, voir le docblock
        // d'App\Http\Controllers\EtudiantController::telechargerPdf().
        Route::get('/{etudiant}/pdf', [EtudiantController::class, 'telechargerPdf'])->name('pdf');
        Route::get('/{etudiant}/modifier', [EtudiantController::class, 'edit'])->name('edit');
        Route::put('/{etudiant}', [EtudiantController::class, 'update'])->name('update');
        Route::delete('/{etudiant}', [EtudiantController::class, 'destroy'])->name('destroy');
        Route::post('/{etudiant}/restaurer', [EtudiantController::class, 'restore'])->name('restore');
        Route::delete('/{etudiant}/definitivement', [EtudiantController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{etudiant}/inscriptions', [EtudiantController::class, 'ajouterInscription'])->name('inscriptions.store');
        Route::put('/{etudiant}/inscriptions/{inscription}', [EtudiantController::class, 'modifierInscription'])->name('inscriptions.update');
        Route::delete('/{etudiant}/inscriptions/{inscription}', [EtudiantController::class, 'supprimerInscription'])->name('inscriptions.destroy');
        Route::post('/{etudiant}/fichiers/{fichier}', [EtudiantController::class, 'uploaderFichier'])->name('fichiers.store');
        Route::delete('/{etudiant}/fichiers/{fichier}', [EtudiantController::class, 'supprimerFichier'])->name('fichiers.destroy');
        // Suivi des étudiants (07/12/2026) — parcours, stages, rattachement
        // des PV/attestations, voir App\Http\Controllers\SuiviEtudiantController.
        Route::post('/{etudiant}/parcours', [SuiviEtudiantController::class, 'ajouterParcours'])->name('parcours.store');
        Route::put('/{etudiant}/parcours/{parcours}', [SuiviEtudiantController::class, 'modifierParcours'])->name('parcours.update');
        Route::delete('/{etudiant}/parcours/{parcours}', [SuiviEtudiantController::class, 'supprimerParcours'])->name('parcours.destroy');
        Route::post('/{etudiant}/stages', [SuiviEtudiantController::class, 'ajouterStage'])->name('stages.store');
        Route::put('/{etudiant}/stages/{stage}', [SuiviEtudiantController::class, 'modifierStage'])->name('stages.update');
        Route::delete('/{etudiant}/stages/{stage}', [SuiviEtudiantController::class, 'supprimerStage'])->name('stages.destroy');
        Route::post('/{etudiant}/rattacher', [SuiviEtudiantController::class, 'rattacher'])->name('rattacher');
        Route::post('/{etudiant}/pv/{pv}', [SuiviEtudiantController::class, 'lierPv'])->name('pv.lier');
        Route::delete('/{etudiant}/pv/{pv}', [SuiviEtudiantController::class, 'delierPv'])->name('pv.delier');
        Route::post('/{etudiant}/attestations/{attestation}', [SuiviEtudiantController::class, 'lierAttestation'])->name('attestations.lier');
        Route::delete('/{etudiant}/attestations/{attestation}', [SuiviEtudiantController::class, 'delierAttestation'])->name('attestations.delier');
    });

    // Ressources humaines > Personnel — module dédié (demande explicite du
    // client, "créer une gestion des ressources humaines... pour gérer la
    // liste des personnel de INGRIDD"), voir le docblock de
    // App\Http\Controllers\PersonnelController. Pas d'actions groupées/
    // d'export-import (hors périmètre exprimé par le client pour ce module,
    // contrairement au dossier étudiant ci-dessus) : structure volontairement
    // plus légère.
    Route::prefix('personnel')->name('personnel.')->group(function () {
        Route::get('/', [PersonnelController::class, 'index'])->name('index');
        Route::get('/creer', [PersonnelController::class, 'create'])->name('create');
        Route::post('/', [PersonnelController::class, 'store'])->name('store');
        // "Vider la corbeille" — déclarée AVANT "/{personnel}" ci-dessous
        // pour que "corbeille" ne soit jamais pris pour un id, même principe
        // que les autres écrans dédiés.
        Route::delete('/corbeille/vider', [PersonnelController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{personnel}', [PersonnelController::class, 'show'])->name('show');
        Route::get('/{personnel}/modifier', [PersonnelController::class, 'edit'])->name('edit');
        Route::put('/{personnel}', [PersonnelController::class, 'update'])->name('update');
        Route::delete('/{personnel}', [PersonnelController::class, 'destroy'])->name('destroy');
        Route::post('/{personnel}/restaurer', [PersonnelController::class, 'restore'])->name('restore');
        Route::delete('/{personnel}/definitivement', [PersonnelController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-contrats.corbeille-groupee
        // ci-dessous (sélection multiple sur la liste, demande explicite du
        // client).
        Route::post('/corbeille-groupee', [PersonnelController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [PersonnelController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [PersonnelController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::post('/{personnel}/renvoyer-invitation', [PersonnelController::class, 'renvoyerInvitation'])->name('renvoyer-invitation');
        Route::post('/{personnel}/fichiers/{fichier}', [PersonnelController::class, 'uploaderFichier'])->name('fichiers.store');
        // Pièce libre : libellé + fichier (07/12/2026, demande du client).
        Route::post('/{personnel}/pieces', [PersonnelController::class, 'ajouterPiece'])->name('pieces.store');
        Route::delete('/{personnel}/fichiers/{fichier}', [PersonnelController::class, 'supprimerFichier'])->name('fichiers.destroy');
        // Validation du dossier (demande explicite du client, "permettre à
        // l'administrateur de valider le dossier d'un agent... si le
        // dossier est complet") — voir PersonnelController::valider().
        Route::post('/{personnel}/valider', [PersonnelController::class, 'valider'])->name('valider');
        Route::post('/{personnel}/invalider', [PersonnelController::class, 'invalider'])->name('invalider');
    });

    // Ressources humaines > Enseignant — MIROIR volontaire du groupe
    // "personnel" ci-dessus (voir le docblock de
    // App\Http\Controllers\EnseignantController), module séparé (demande
    // explicite du client).
    Route::prefix('enseignants')->name('enseignants.')->group(function () {
        Route::get('/', [EnseignantController::class, 'index'])->name('index');
        Route::get('/creer', [EnseignantController::class, 'create'])->name('create');
        Route::post('/', [EnseignantController::class, 'store'])->name('store');
        Route::delete('/corbeille/vider', [EnseignantController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{enseignant}', [EnseignantController::class, 'show'])->name('show');
        Route::get('/{enseignant}/modifier', [EnseignantController::class, 'edit'])->name('edit');
        Route::put('/{enseignant}', [EnseignantController::class, 'update'])->name('update');
        Route::delete('/{enseignant}', [EnseignantController::class, 'destroy'])->name('destroy');
        Route::post('/{enseignant}/restaurer', [EnseignantController::class, 'restore'])->name('restore');
        Route::delete('/{enseignant}/definitivement', [EnseignantController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MIROIR du groupe "personnel" ci-dessus.
        Route::post('/corbeille-groupee', [EnseignantController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [EnseignantController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [EnseignantController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::post('/{enseignant}/fichiers/{fichier}', [EnseignantController::class, 'uploaderFichier'])->name('fichiers.store');
        // Pièce libre : libellé + fichier (07/12/2026, demande du client).
        Route::post('/{enseignant}/pieces', [EnseignantController::class, 'ajouterPiece'])->name('pieces.store');
        Route::delete('/{enseignant}/fichiers/{fichier}', [EnseignantController::class, 'supprimerFichier'])->name('fichiers.destroy');
        // MIROIR du groupe "personnel" ci-dessus — voir EnseignantController::valider().
        Route::post('/{enseignant}/valider', [EnseignantController::class, 'valider'])->name('valider');
        Route::post('/{enseignant}/invalider', [EnseignantController::class, 'invalider'])->name('invalider');
    });

    // Référentiel des pièces attendues dans un dossier "Personnel"/
    // "Enseignant" — même principe que le groupe "types-pieces-etudiants"
    // plus bas, deux référentiels séparés (demande explicite du client).
    Route::prefix('types-pieces-personnel')->name('types-pieces-personnel.')->group(function () {
        Route::get('/', [TypePiecePersonnelController::class, 'index'])->name('index');
        Route::get('/creer', [TypePiecePersonnelController::class, 'create'])->name('create');
        Route::post('/', [TypePiecePersonnelController::class, 'store'])->name('store');
        Route::delete('/corbeille/vider', [TypePiecePersonnelController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{typePiecePersonnel}/modifier', [TypePiecePersonnelController::class, 'edit'])->name('edit');
        Route::put('/{typePiecePersonnel}', [TypePiecePersonnelController::class, 'update'])->name('update');
        Route::delete('/{typePiecePersonnel}', [TypePiecePersonnelController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restaurer', [TypePiecePersonnelController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [TypePiecePersonnelController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées (sélection multiple) — MÊME PRINCIPE que
        // documents.corbeille-groupee et consorts (voir plus haut) : demande
        // explicite du client ("permettre de faire des sélections pour des
        // actions sur les tableaux différents"), étendue à ce référentiel.
        Route::post('/corbeille-groupee', [TypePiecePersonnelController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [TypePiecePersonnelController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [TypePiecePersonnelController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
    });

    Route::prefix('types-pieces-enseignant')->name('types-pieces-enseignant.')->group(function () {
        Route::get('/', [TypePieceEnseignantController::class, 'index'])->name('index');
        Route::get('/creer', [TypePieceEnseignantController::class, 'create'])->name('create');
        Route::post('/', [TypePieceEnseignantController::class, 'store'])->name('store');
        Route::delete('/corbeille/vider', [TypePieceEnseignantController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{typePieceEnseignant}/modifier', [TypePieceEnseignantController::class, 'edit'])->name('edit');
        Route::put('/{typePieceEnseignant}', [TypePieceEnseignantController::class, 'update'])->name('update');
        Route::delete('/{typePieceEnseignant}', [TypePieceEnseignantController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restaurer', [TypePieceEnseignantController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [TypePieceEnseignantController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-pieces-personnel.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [TypePieceEnseignantController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [TypePieceEnseignantController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [TypePieceEnseignantController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
    });

    // Référentiel des types de fiche de renseignement — voir le docblock de
    // App\Http\Controllers\TypeFicheRenseignementController. Le dépôt des
    // fiches elles-mêmes est une route séparée, "fiches-renseignement",
    // voir plus bas avec le reste de "Document INGRIDD".
    Route::prefix('types-fiche-renseignement')->name('types-fiche-renseignement.')->group(function () {
        Route::get('/', [TypeFicheRenseignementController::class, 'index'])->name('index');
        Route::get('/creer', [TypeFicheRenseignementController::class, 'create'])->name('create');
        Route::post('/', [TypeFicheRenseignementController::class, 'store'])->name('store');
        Route::delete('/corbeille/vider', [TypeFicheRenseignementController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{typeFicheRenseignement}/modifier', [TypeFicheRenseignementController::class, 'edit'])->name('edit');
        Route::put('/{typeFicheRenseignement}', [TypeFicheRenseignementController::class, 'update'])->name('update');
        Route::delete('/{typeFicheRenseignement}', [TypeFicheRenseignementController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restaurer', [TypeFicheRenseignementController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [TypeFicheRenseignementController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-pieces-personnel.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [TypeFicheRenseignementController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [TypeFicheRenseignementController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [TypeFicheRenseignementController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
    });

    // Référentiel des types de document divers — voir le docblock de
    // App\Http\Controllers\TypeAutreDocumentController. Le dépôt des
    // documents eux-mêmes est une route séparée, "autres-documents", voir
    // plus bas avec le reste de "Document INGRIDD". Même structure que
    // "types-fiche-renseignement" ci-dessus.
    Route::prefix('types-autres-documents')->name('types-autres-documents.')->group(function () {
        Route::get('/', [TypeAutreDocumentController::class, 'index'])->name('index');
        Route::get('/creer', [TypeAutreDocumentController::class, 'create'])->name('create');
        Route::post('/', [TypeAutreDocumentController::class, 'store'])->name('store');
        Route::delete('/corbeille/vider', [TypeAutreDocumentController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{typeAutreDocument}/modifier', [TypeAutreDocumentController::class, 'edit'])->name('edit');
        Route::put('/{typeAutreDocument}', [TypeAutreDocumentController::class, 'update'])->name('update');
        Route::delete('/{typeAutreDocument}', [TypeAutreDocumentController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restaurer', [TypeAutreDocumentController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [TypeAutreDocumentController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-pieces-personnel.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [TypeAutreDocumentController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [TypeAutreDocumentController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [TypeAutreDocumentController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
    });

    // "Document INGRIDD" (demande explicite du client, "comme pour les PV de
    // soutenance, je veux un menu pour Document INGRIDD") — voir le docblock
    // de App\Http\Controllers\StatistiqueIngriddController pour le contexte
    // général des cinq volets ci-dessous.
    Route::prefix('statistiques-ingridd')->name('statistiques-ingridd.')->group(function () {
        Route::get('/', [StatistiqueIngriddController::class, 'index'])->name('index');
        Route::post('/{statistique}/fichier', [StatistiqueIngriddController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{statistique}/fichier', [StatistiqueIngriddController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Deux volets fixes par année (rentrée/fin d'année) — voir le docblock
    // de App\Http\Controllers\RapportIngriddController.
    Route::prefix('rapports-ingridd')->name('rapports-ingridd.')->group(function () {
        Route::get('/', [RapportIngriddController::class, 'index'])->name('index');
        Route::post('/{rapport}/fichier-rentree', [RapportIngriddController::class, 'uploaderRentree'])->name('fichier-rentree.store');
        Route::delete('/{rapport}/fichier-rentree', [RapportIngriddController::class, 'supprimerRentree'])->name('fichier-rentree.destroy');
        Route::post('/{rapport}/fichier-fin-annee', [RapportIngriddController::class, 'uploaderFinAnnee'])->name('fichier-fin-annee.store');
        Route::delete('/{rapport}/fichier-fin-annee', [RapportIngriddController::class, 'supprimerFinAnnee'])->name('fichier-fin-annee.destroy');
    });

    // Un seul fichier pour TOUTE la plateforme (pas d'id dans l'URL) — voir
    // App\Models\CanevasMemoire::actuel().
    Route::prefix('canevas-memoire')->name('canevas-memoire.')->group(function () {
        Route::get('/', [CanevasMemoireController::class, 'show'])->name('show');
        Route::post('/fichier', [CanevasMemoireController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/fichier', [CanevasMemoireController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Curricula — référentiel "programme" (niveau + filière), voir le
    // docblock de App\Http\Controllers\ProgrammeController.
    Route::prefix('curricula')->name('curricula.')->group(function () {
        Route::get('/', [ProgrammeController::class, 'index'])->name('index');
        Route::get('/creer', [ProgrammeController::class, 'create'])->name('create');
        Route::post('/', [ProgrammeController::class, 'store'])->name('store');
        Route::delete('/corbeille/vider', [ProgrammeController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{programme}/modifier', [ProgrammeController::class, 'edit'])->name('edit');
        Route::put('/{programme}', [ProgrammeController::class, 'update'])->name('update');
        Route::delete('/{programme}', [ProgrammeController::class, 'destroy'])->name('destroy');
        Route::post('/{programme}/restaurer', [ProgrammeController::class, 'restore'])->name('restore');
        Route::delete('/{programme}/definitivement', [ProgrammeController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-contrats.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [ProgrammeController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [ProgrammeController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [ProgrammeController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::post('/{programme}/curriculum', [ProgrammeController::class, 'uploaderCurriculum'])->name('curriculum.store');
        Route::delete('/{programme}/curriculum', [ProgrammeController::class, 'supprimerCurriculum'])->name('curriculum.destroy');
    });

    // Syllabus — droit SÉPARÉ de 'curricula' (voir le docblock de
    // App\Http\Controllers\SyllabusController), nested sous chaque programme :
    // la liste des modules n'a aucun sens hors de son programme.
    Route::prefix('syllabus')->name('syllabus.')->group(function () {
        Route::get('/', [SyllabusController::class, 'index'])->name('index');
        Route::get('/{programme}', [SyllabusController::class, 'show'])->name('show');
        Route::post('/{programme}/modules', [SyllabusController::class, 'store'])->name('modules.store');
        Route::put('/{programme}/modules/{module}', [SyllabusController::class, 'update'])->name('modules.update');
        Route::delete('/{programme}/modules/{module}', [SyllabusController::class, 'destroy'])->name('modules.destroy');
        Route::post('/{programme}/modules/{module}/restaurer', [SyllabusController::class, 'restore'])->name('modules.restore');
        Route::delete('/{programme}/modules/{module}/definitivement', [SyllabusController::class, 'forceDestroy'])->name('modules.force-destroy');
        Route::delete('/{programme}/corbeille/vider', [SyllabusController::class, 'viderCorbeille'])->name('corbeille.vider');
        // Actions groupées — MÊME PRINCIPE que types-contrats.corbeille-groupee
        // ci-dessus, bornées à CE programme (voir le docblock de
        // SyllabusController::mettreCorbeilleGroupee()).
        Route::post('/{programme}/modules-corbeille-groupee', [SyllabusController::class, 'mettreCorbeilleGroupee'])->name('modules.corbeille-groupee');
        Route::post('/{programme}/modules-corbeille/restaurer-groupe', [SyllabusController::class, 'restaurerGroupe'])->name('modules.corbeille.restaurer-groupe');
        Route::post('/{programme}/modules-corbeille/definitivement-groupe', [SyllabusController::class, 'forceDestroyGroupe'])->name('modules.corbeille.force-destroy-groupe');
        Route::post('/{programme}/modules/{module}/fichier', [SyllabusController::class, 'uploaderFichier'])->name('modules.fichier.store');
        Route::delete('/{programme}/modules/{module}/fichier', [SyllabusController::class, 'supprimerFichier'])->name('modules.fichier.destroy');
    });

    // Conseil scientifique / Conseil d'établissement — sixième et septième
    // volets de "Document INGRIDD" (demande explicite du client, "on a la
    // gestion du conseil scientifique et la gestion du conseil
    // d'établissement"), voir le docblock de App\Http\Controllers\
    // ConseilController. UN SEUL contrôleur pour les deux (comme
    // ReferentielController pour filières/niveaux/années académiques/grades
    // ci-dessous), `{typeConseil}` est un simple slug ('scientifique' |
    // 'etablissement'), PAS un paramètre lié à un modèle — même principe que
    // `{referentiel}` plus bas : un slug inconnu échoue simplement dans
    // ConseilController::definition() (404 applicatif), inutile de dupliquer
    // la contrainte ici.
    Route::prefix('conseils/{typeConseil}')->name('conseils.')->group(function () {
        Route::get('/', [ConseilController::class, 'index'])->name('index');
        Route::get('/creer', [ConseilController::class, 'create'])->name('create');
        Route::post('/', [ConseilController::class, 'store'])->name('store');

        // Export Excel — demandé par le client, même principe que "reunions"
        // plus haut. Déclarée AVANT "/{conseil}" pour les mêmes raisons que
        // les actions groupées ci-dessous.
        Route::get('/export', [ConseilController::class, 'export'])->name('export');

        // "Vider la corbeille" / actions groupées — même principe que
        // "reunions" plus haut, déclarées AVANT "/{conseil}" pour que
        // "corbeille-groupee" ne soit jamais pris pour un id de conseil.
        Route::delete('/corbeille/vider', [ConseilController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::post('/corbeille-groupee', [ConseilController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [ConseilController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [ConseilController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');

        Route::get('/{conseil}', [ConseilController::class, 'show'])->name('show');
        Route::get('/{conseil}/modifier', [ConseilController::class, 'edit'])->name('edit');
        Route::put('/{conseil}', [ConseilController::class, 'update'])->name('update');
        Route::delete('/{conseil}', [ConseilController::class, 'destroy'])->name('destroy');
        Route::post('/{conseil}/restaurer', [ConseilController::class, 'restore'])->name('restore');
        Route::delete('/{conseil}/definitivement', [ConseilController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{conseil}/rapport', [ConseilController::class, 'uploaderRapport'])->name('rapport.store');
        Route::delete('/{conseil}/rapport', [ConseilController::class, 'supprimerRapport'])->name('rapport.destroy');
        Route::post('/{conseil}/pieces-jointes', [ConseilController::class, 'ajouterPieceJointe'])->name('pieces-jointes.store');
        Route::delete('/{conseil}/pieces-jointes/{fichier}', [ConseilController::class, 'supprimerPieceJointe'])->name('pieces-jointes.destroy');
    });

    // Fiches de renseignement — dépôt des fiches elles-mêmes (le référentiel
    // des types est "types-fiche-renseignement", voir plus haut). Pas de
    // création/suppression de case ici, voir le docblock de
    // App\Http\Controllers\FicheRenseignementController.
    Route::prefix('fiches-renseignement')->name('fiches-renseignement.')->group(function () {
        Route::get('/', [FicheRenseignementController::class, 'index'])->name('index');
        Route::post('/{ficheRenseignement}/fichier', [FicheRenseignementController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{ficheRenseignement}/fichier', [FicheRenseignementController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Liste des étudiants — dépôt des cases, EXACT MIROIR structurel de
    // "fiches-renseignement" ci-dessus (demande explicite du client, "COMME
    // POUR LES FICHES DE RENSEIGNEMENTS... FAIT DE MEME POUR LA GESTION DE
    // LA LISTE DES ETUDIANTS DANS UN ECRAN A PART"). Pas de référentiel
    // "Types" séparé ici (voir le docblock d'App\Models\ListeEtudiant) : les
    // cases se synchronisent directement sur Filière/Niveau/Année
    // académique, donc pas de route "types-liste-etudiants" équivalente à
    // "types-fiche-renseignement".
    Route::prefix('listes-etudiants')->name('listes-etudiants.')->group(function () {
        Route::get('/', [ListeEtudiantController::class, 'index'])->name('index');
        Route::post('/{listeEtudiant}/fichier', [ListeEtudiantController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{listeEtudiant}/fichier', [ListeEtudiantController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Autres documents — dépôt des documents divers eux-mêmes (le
    // référentiel des types est "types-autres-documents", voir plus haut).
    // Pas de création/suppression de case ici, voir le docblock de
    // App\Http\Controllers\AutreDocumentController.
    Route::prefix('autres-documents')->name('autres-documents.')->group(function () {
        Route::get('/', [AutreDocumentController::class, 'index'])->name('index');
        Route::post('/{autreDocument}/fichier', [AutreDocumentController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{autreDocument}/fichier', [AutreDocumentController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Dossier INGRIDD — référentiel administrable des pièces archivées pour
    // l'institution, voir le docblock de App\Http\Controllers\DossierIngriddController.
    Route::prefix('dossier-ingridd')->name('dossier-ingridd.')->group(function () {
        Route::get('/', [DossierIngriddController::class, 'index'])->name('index');
        Route::get('/creer', [DossierIngriddController::class, 'create'])->name('create');
        Route::post('/', [DossierIngriddController::class, 'store'])->name('store');
        Route::delete('/corbeille/vider', [DossierIngriddController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{piece}/modifier', [DossierIngriddController::class, 'edit'])->name('edit');
        Route::put('/{piece}', [DossierIngriddController::class, 'update'])->name('update');
        Route::delete('/{piece}', [DossierIngriddController::class, 'destroy'])->name('destroy');
        Route::post('/{piece}/restaurer', [DossierIngriddController::class, 'restore'])->name('restore');
        Route::delete('/{piece}/definitivement', [DossierIngriddController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{piece}/fichier', [DossierIngriddController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{piece}/fichier', [DossierIngriddController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Cahier pédagogique — référentiel "cahier" (année académique + niveau +
    // filière), voir le docblock de App\Http\Controllers\CahierPedagogiqueController.
    Route::prefix('cahiers-pedagogiques')->name('cahiers-pedagogiques.')->group(function () {
        Route::get('/', [CahierPedagogiqueController::class, 'index'])->name('index');
        Route::get('/creer', [CahierPedagogiqueController::class, 'create'])->name('create');
        Route::post('/', [CahierPedagogiqueController::class, 'store'])->name('store');
        Route::delete('/corbeille/vider', [CahierPedagogiqueController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{cahierPedagogique}/modifier', [CahierPedagogiqueController::class, 'edit'])->name('edit');
        Route::put('/{cahierPedagogique}', [CahierPedagogiqueController::class, 'update'])->name('update');
        Route::delete('/{cahierPedagogique}', [CahierPedagogiqueController::class, 'destroy'])->name('destroy');
        Route::post('/{cahierPedagogique}/restaurer', [CahierPedagogiqueController::class, 'restore'])->name('restore');
        Route::delete('/{cahierPedagogique}/definitivement', [CahierPedagogiqueController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-contrats.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [CahierPedagogiqueController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [CahierPedagogiqueController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [CahierPedagogiqueController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::post('/{cahierPedagogique}/fichier', [CahierPedagogiqueController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{cahierPedagogique}/fichier', [CahierPedagogiqueController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // États financiers — structure dédiée (demande explicite du client,
    // "intègre la gestion des États financières"), voir le docblock de
    // App\Http\Controllers\EtatFinancierController. Un seul fichier par
    // enregistrement (pas de table de "cases" séparée) : les routes
    // `fichier` ci-dessous visent directement l'état financier, sans
    // {fichier} dans l'URL — même raisonnement que `rapport` sur les PV de
    // réunion.
    Route::prefix('etats-financiers')->name('etats-financiers.')->group(function () {
        Route::get('/', [EtatFinancierController::class, 'index'])->name('index');
        Route::get('/creer', [EtatFinancierController::class, 'create'])->name('create');
        Route::post('/', [EtatFinancierController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [EtatFinancierController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [EtatFinancierController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [EtatFinancierController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [EtatFinancierController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{etatFinancier}', [EtatFinancierController::class, 'show'])->name('show');
        Route::get('/{etatFinancier}/modifier', [EtatFinancierController::class, 'edit'])->name('edit');
        Route::put('/{etatFinancier}', [EtatFinancierController::class, 'update'])->name('update');
        Route::delete('/{etatFinancier}', [EtatFinancierController::class, 'destroy'])->name('destroy');
        Route::post('/{etatFinancier}/restaurer', [EtatFinancierController::class, 'restore'])->name('restore');
        Route::delete('/{etatFinancier}/definitivement', [EtatFinancierController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{etatFinancier}/fichier', [EtatFinancierController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{etatFinancier}/fichier', [EtatFinancierController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // "Conformité réglementaire" — cinq nouveaux menus "annuels" (demande
    // explicite du client, "comme pour la gestion des états financiers,
    // j'ai besoin d'un menu pour la Gestion Classement du MESRI... Gestion
    // Certificat de Salubrité... Gestion Visa de Publicité... Gestion des
    // Assurances... Gestion OST"). QUATRE d'entre eux sont l'EXACT MIROIR
    // des routes "etats-financiers" ci-dessus (un seul fichier par
    // enregistrement) ; "ost" a DEUX routes fichier distinctes (visite
    // médicale/visite des locaux) au lieu d'une — voir le docblock
    // d'App\Http\Controllers\OstController.
    Route::prefix('classement-mesri')->name('classement-mesri.')->group(function () {
        Route::get('/', [ClassementMesriController::class, 'index'])->name('index');
        Route::get('/creer', [ClassementMesriController::class, 'create'])->name('create');
        Route::post('/', [ClassementMesriController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [ClassementMesriController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [ClassementMesriController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [ClassementMesriController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [ClassementMesriController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{classement}', [ClassementMesriController::class, 'show'])->name('show');
        Route::get('/{classement}/modifier', [ClassementMesriController::class, 'edit'])->name('edit');
        Route::put('/{classement}', [ClassementMesriController::class, 'update'])->name('update');
        Route::delete('/{classement}', [ClassementMesriController::class, 'destroy'])->name('destroy');
        Route::post('/{classement}/restaurer', [ClassementMesriController::class, 'restore'])->name('restore');
        Route::delete('/{classement}/definitivement', [ClassementMesriController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{classement}/fichier', [ClassementMesriController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{classement}/fichier', [ClassementMesriController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    Route::prefix('certificats-salubrite')->name('certificats-salubrite.')->group(function () {
        Route::get('/', [CertificatSalubriteController::class, 'index'])->name('index');
        Route::get('/creer', [CertificatSalubriteController::class, 'create'])->name('create');
        Route::post('/', [CertificatSalubriteController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [CertificatSalubriteController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [CertificatSalubriteController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [CertificatSalubriteController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [CertificatSalubriteController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{certificat}', [CertificatSalubriteController::class, 'show'])->name('show');
        Route::get('/{certificat}/modifier', [CertificatSalubriteController::class, 'edit'])->name('edit');
        Route::put('/{certificat}', [CertificatSalubriteController::class, 'update'])->name('update');
        Route::delete('/{certificat}', [CertificatSalubriteController::class, 'destroy'])->name('destroy');
        Route::post('/{certificat}/restaurer', [CertificatSalubriteController::class, 'restore'])->name('restore');
        Route::delete('/{certificat}/definitivement', [CertificatSalubriteController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{certificat}/fichier', [CertificatSalubriteController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{certificat}/fichier', [CertificatSalubriteController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    Route::prefix('visas-publicite')->name('visas-publicite.')->group(function () {
        Route::get('/', [VisaPubliciteController::class, 'index'])->name('index');
        Route::get('/creer', [VisaPubliciteController::class, 'create'])->name('create');
        Route::post('/', [VisaPubliciteController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [VisaPubliciteController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [VisaPubliciteController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [VisaPubliciteController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [VisaPubliciteController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{visa}', [VisaPubliciteController::class, 'show'])->name('show');
        Route::get('/{visa}/modifier', [VisaPubliciteController::class, 'edit'])->name('edit');
        Route::put('/{visa}', [VisaPubliciteController::class, 'update'])->name('update');
        Route::delete('/{visa}', [VisaPubliciteController::class, 'destroy'])->name('destroy');
        Route::post('/{visa}/restaurer', [VisaPubliciteController::class, 'restore'])->name('restore');
        Route::delete('/{visa}/definitivement', [VisaPubliciteController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{visa}/fichier', [VisaPubliciteController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{visa}/fichier', [VisaPubliciteController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    Route::prefix('assurances')->name('assurances.')->group(function () {
        Route::get('/', [AssuranceController::class, 'index'])->name('index');
        Route::get('/creer', [AssuranceController::class, 'create'])->name('create');
        Route::post('/', [AssuranceController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [AssuranceController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [AssuranceController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [AssuranceController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [AssuranceController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{assurance}', [AssuranceController::class, 'show'])->name('show');
        Route::get('/{assurance}/modifier', [AssuranceController::class, 'edit'])->name('edit');
        Route::put('/{assurance}', [AssuranceController::class, 'update'])->name('update');
        Route::delete('/{assurance}', [AssuranceController::class, 'destroy'])->name('destroy');
        Route::post('/{assurance}/restaurer', [AssuranceController::class, 'restore'])->name('restore');
        Route::delete('/{assurance}/definitivement', [AssuranceController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{assurance}/fichier', [AssuranceController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{assurance}/fichier', [AssuranceController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // "OST" — DEUX routes fichier distinctes (visite médicale/visite des
    // locaux) au lieu d'une, voir le docblock d'App\Http\Controllers\OstController.
    Route::prefix('ost')->name('ost.')->group(function () {
        Route::get('/', [OstController::class, 'index'])->name('index');
        Route::get('/creer', [OstController::class, 'create'])->name('create');
        Route::post('/', [OstController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [OstController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [OstController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [OstController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [OstController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{ligne}', [OstController::class, 'show'])->name('show');
        Route::get('/{ligne}/modifier', [OstController::class, 'edit'])->name('edit');
        Route::put('/{ligne}', [OstController::class, 'update'])->name('update');
        Route::delete('/{ligne}', [OstController::class, 'destroy'])->name('destroy');
        Route::post('/{ligne}/restaurer', [OstController::class, 'restore'])->name('restore');
        Route::delete('/{ligne}/definitivement', [OstController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{ligne}/fichier-visite-medicale', [OstController::class, 'uploaderFichierVisiteMedicale'])->name('fichier-visite-medicale.store');
        Route::delete('/{ligne}/fichier-visite-medicale', [OstController::class, 'supprimerFichierVisiteMedicale'])->name('fichier-visite-medicale.destroy');
        Route::post('/{ligne}/fichier-visite-locaux', [OstController::class, 'uploaderFichierVisiteLocaux'])->name('fichier-visite-locaux.store');
        Route::delete('/{ligne}/fichier-visite-locaux', [OstController::class, 'supprimerFichierVisiteLocaux'])->name('fichier-visite-locaux.destroy');
    });

    // Sortie d'étude — demande explicite du client ("ajoute un menu pour les
    // sorties d'étude"), promu depuis l'ancien fonctionnement "épinglé
    // Secrétariat" (voir le docblock d'App\Http\Controllers\SortieEtudeController)
    // vers un écran dédié, EXACT MIROIR des routes "classement-mesri"
    // ci-dessus (choix explicite du client, "registre annuel simple").
    Route::prefix('sortie-etude')->name('sortie-etude.')->group(function () {
        Route::get('/', [SortieEtudeController::class, 'index'])->name('index');
        Route::get('/creer', [SortieEtudeController::class, 'create'])->name('create');
        Route::post('/', [SortieEtudeController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [SortieEtudeController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [SortieEtudeController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [SortieEtudeController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [SortieEtudeController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{sortie}', [SortieEtudeController::class, 'show'])->name('show');
        Route::get('/{sortie}/modifier', [SortieEtudeController::class, 'edit'])->name('edit');
        Route::put('/{sortie}', [SortieEtudeController::class, 'update'])->name('update');
        Route::delete('/{sortie}', [SortieEtudeController::class, 'destroy'])->name('destroy');
        Route::post('/{sortie}/restaurer', [SortieEtudeController::class, 'restore'])->name('restore');
        Route::delete('/{sortie}/definitivement', [SortieEtudeController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{sortie}/fichier', [SortieEtudeController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{sortie}/fichier', [SortieEtudeController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Attestations — demande explicite du client ("peut tu creer un ecran
    // dedier uniquement pour les attestations a part, a l'exception de
    // l'attestation de succes qui sera inclut dans les PV de soutenance"),
    // EXACT MIROIR des routes "sortie-etude" ci-dessus, avec en plus
    // "basculer-retrait" (EXACT MIROIR de la route équivalente du groupe
    // "documents" plus haut) pour le suivi de retrait physique — voir le
    // docblock d'App\Http\Controllers\AttestationController.
    Route::prefix('attestations')->name('attestations.')->group(function () {
        Route::get('/', [AttestationController::class, 'index'])->name('index');
        Route::get('/creer', [AttestationController::class, 'create'])->name('create');
        Route::post('/', [AttestationController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [AttestationController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [AttestationController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [AttestationController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [AttestationController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{attestation}', [AttestationController::class, 'show'])->name('show');
        Route::get('/{attestation}/modifier', [AttestationController::class, 'edit'])->name('edit');
        Route::put('/{attestation}', [AttestationController::class, 'update'])->name('update');
        Route::delete('/{attestation}', [AttestationController::class, 'destroy'])->name('destroy');
        Route::post('/{attestation}/restaurer', [AttestationController::class, 'restore'])->name('restore');
        Route::delete('/{attestation}/definitivement', [AttestationController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{attestation}/fichier', [AttestationController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{attestation}/fichier', [AttestationController::class, 'supprimerFichier'])->name('fichier.destroy');
        Route::post('/{attestation}/basculer-retrait', [AttestationController::class, 'basculerRetrait'])->name('basculer-retrait');
    });

    // Bilan des cours du soir / Candidats BTS — types trouvés sans écran
    // dédié lors de l'audit du menu "Tous les documents" (demande explicite
    // du client, "verifiont le MENU tous les document pour les types qui
    // n'on pas d'ecran sur le menue creons en comme comme pour les
    // autres"), confirmés par le client comme vraiment nouveaux (ni
    // redondants avec un écran existant, ni à ranger dans "Dossier INGRIDD"
    // ou "Fiche de renseignement" comme les autres types examinés lors de
    // cet audit) — EXACT MIROIR des routes "sortie-etude" ci-dessus (même
    // principe "registre annuel simple"). Module renommé de "bilan-cours-
    // ligne" à "bilan-cours-soir" (demande explicite du client, "FAIT DE
    // MEME POUR LE BILAN DES COURS en ligne revoir remplacer en ligne par
    // du soir") — voir le docblock de la migration 2026_11_07_000002_
    // renommer_et_restructurer_bilans_cours_soir.php.
    Route::prefix('bilan-cours-soir')->name('bilan-cours-soir.')->group(function () {
        Route::get('/', [BilanCoursSoirController::class, 'index'])->name('index');
        Route::get('/creer', [BilanCoursSoirController::class, 'create'])->name('create');
        Route::post('/', [BilanCoursSoirController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [BilanCoursSoirController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [BilanCoursSoirController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [BilanCoursSoirController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [BilanCoursSoirController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{bilan}', [BilanCoursSoirController::class, 'show'])->name('show');
        Route::get('/{bilan}/modifier', [BilanCoursSoirController::class, 'edit'])->name('edit');
        Route::put('/{bilan}', [BilanCoursSoirController::class, 'update'])->name('update');
        Route::delete('/{bilan}', [BilanCoursSoirController::class, 'destroy'])->name('destroy');
        Route::post('/{bilan}/restaurer', [BilanCoursSoirController::class, 'restore'])->name('restore');
        Route::delete('/{bilan}/definitivement', [BilanCoursSoirController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{bilan}/fichier', [BilanCoursSoirController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{bilan}/fichier', [BilanCoursSoirController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    Route::prefix('candidats-bts')->name('candidats-bts.')->group(function () {
        Route::get('/', [CandidatBtsController::class, 'index'])->name('index');
        Route::get('/creer', [CandidatBtsController::class, 'create'])->name('create');
        Route::post('/', [CandidatBtsController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [CandidatBtsController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [CandidatBtsController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [CandidatBtsController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [CandidatBtsController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{candidat}', [CandidatBtsController::class, 'show'])->name('show');
        Route::get('/{candidat}/modifier', [CandidatBtsController::class, 'edit'])->name('edit');
        Route::put('/{candidat}', [CandidatBtsController::class, 'update'])->name('update');
        Route::delete('/{candidat}', [CandidatBtsController::class, 'destroy'])->name('destroy');
        Route::post('/{candidat}/restaurer', [CandidatBtsController::class, 'restore'])->name('restore');
        Route::delete('/{candidat}/definitivement', [CandidatBtsController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{candidat}/fichier', [CandidatBtsController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{candidat}/fichier', [CandidatBtsController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Gestion des courriers (arrivée/départ) et des notes d'information —
    // demande explicite du client ("pour la gestion des couriers je ne veux
    // pas que sa soit relier au document... Il y'a la gestion des courrier
    // d'arrivé... et la gestion des courrier de depart"), REMPLACE l'ancien
    // mécanisme générique "COURRIER"/"NOTE_INFORMATION" épinglé au
    // Secrétariat (voir database/migrations/
    // 2026_11_03_000001_retirer_courrier_note_information_du_secretariat.php).
    // Routes `fichier` ajoutées depuis (demande explicite du client, qui est
    // revenu sur le choix initial "sans document" — voir le docblock
    // d'App\Http\Controllers\CourrierArriveeController) — en plus des routes
    // CRUD + corbeille + actions groupées habituelles. Les trois groupes
    // sont par ailleurs l'EXACT MIROIR les uns des autres.
    Route::prefix('courriers-arrivee')->name('courriers-arrivee.')->group(function () {
        Route::get('/', [CourrierArriveeController::class, 'index'])->name('index');
        Route::get('/creer', [CourrierArriveeController::class, 'create'])->name('create');
        Route::post('/', [CourrierArriveeController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [CourrierArriveeController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [CourrierArriveeController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [CourrierArriveeController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [CourrierArriveeController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{courrier}', [CourrierArriveeController::class, 'show'])->name('show');
        Route::get('/{courrier}/modifier', [CourrierArriveeController::class, 'edit'])->name('edit');
        Route::put('/{courrier}', [CourrierArriveeController::class, 'update'])->name('update');
        Route::delete('/{courrier}', [CourrierArriveeController::class, 'destroy'])->name('destroy');
        Route::post('/{courrier}/restaurer', [CourrierArriveeController::class, 'restore'])->name('restore');
        Route::delete('/{courrier}/definitivement', [CourrierArriveeController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{courrier}/fichier', [CourrierArriveeController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{courrier}/fichier', [CourrierArriveeController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    Route::prefix('courriers-depart')->name('courriers-depart.')->group(function () {
        Route::get('/', [CourrierDepartController::class, 'index'])->name('index');
        Route::get('/creer', [CourrierDepartController::class, 'create'])->name('create');
        Route::post('/', [CourrierDepartController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [CourrierDepartController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [CourrierDepartController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [CourrierDepartController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [CourrierDepartController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{courrier}', [CourrierDepartController::class, 'show'])->name('show');
        Route::get('/{courrier}/modifier', [CourrierDepartController::class, 'edit'])->name('edit');
        Route::put('/{courrier}', [CourrierDepartController::class, 'update'])->name('update');
        Route::delete('/{courrier}', [CourrierDepartController::class, 'destroy'])->name('destroy');
        Route::post('/{courrier}/restaurer', [CourrierDepartController::class, 'restore'])->name('restore');
        Route::delete('/{courrier}/definitivement', [CourrierDepartController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{courrier}/fichier', [CourrierDepartController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{courrier}/fichier', [CourrierDepartController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    Route::prefix('notes-information')->name('notes-information.')->group(function () {
        Route::get('/', [NoteInformationController::class, 'index'])->name('index');
        Route::get('/creer', [NoteInformationController::class, 'create'])->name('create');
        Route::post('/', [NoteInformationController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [NoteInformationController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [NoteInformationController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [NoteInformationController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [NoteInformationController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{note}', [NoteInformationController::class, 'show'])->name('show');
        Route::get('/{note}/modifier', [NoteInformationController::class, 'edit'])->name('edit');
        Route::put('/{note}', [NoteInformationController::class, 'update'])->name('update');
        Route::delete('/{note}', [NoteInformationController::class, 'destroy'])->name('destroy');
        Route::post('/{note}/restaurer', [NoteInformationController::class, 'restore'])->name('restore');
        Route::delete('/{note}/definitivement', [NoteInformationController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{note}/fichier', [NoteInformationController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{note}/fichier', [NoteInformationController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Gestion des Recettes — demande explicite du client ("intègre la
    // Gestion des Recette qui est composer de : la Scolarité... le retrait
    // diplome... Frais de soutenance"), DEUX contrôleurs pour trois volets
    // (voir leurs docblocks respectifs) : Scolarité a sa propre structure de
    // cases (bordereaux + 3 relevés Mobile Money fixes + autres documents),
    // Retrait diplôme/Frais de soutenance partagent EXACTEMENT la même
    // structure (une liste libre de fichiers par année académique) via
    // RecetteDossierController, `{type}` ("retrait-diplome"|
    // "frais-soutenance") contraint ci-dessous.
    //
    // Route d'accueil "/recettes" : simple redirection vers l'onglet
    // Scolarité (premier des trois, voir resources/views/gestion/recettes/
    // _onglets.blade.php) — le lien de la sidebar pointe directement vers
    // scolarite.index, cette route ne sert qu'aux liens/favoris pointant
    // vers la racine du module.
    Route::get('/recettes', function () {
        abort_unless(ResourceAccess::can('recettes', 'view'), 403);

        return redirect()->route('gestion.recettes.scolarite.index');
    })->name('recettes.index');

    // Contrainte sur {role}/{type} : appliquée directement sur chaque route
    // qui déclare le paramètre (et non en la chaînant sur
    // Route::prefix(...)->name(...)->where(...)->group(...), qui casse le
    // merge interne des groupes de routes — RouteGroup::formatWhere() reçoit
    // alors le tableau d'attributs brut au lieu du sous-tableau "where" et
    // ça fait planter array_merge() ; vu en pratique au `php artisan
    // migrate` du client) — défense en profondeur, en plus de la liste
    // blanche déjà vérifiée côté contrôleur (RecetteScolariteFichier::
    // ROLES_FIXES, RecetteDossierController::TYPES_URL, etc.).
    Route::prefix('recettes/scolarite')->name('recettes.scolarite.')
        ->group(function () {
            Route::get('/', [RecetteScolariteController::class, 'index'])->name('index');
            Route::get('/creer', [RecetteScolariteController::class, 'create'])->name('create');
            Route::post('/', [RecetteScolariteController::class, 'store'])->name('store');
            // "Vider la corbeille" — déclarée AVANT "/{recetteScolarite}"
            // ci-dessous pour que "corbeille" ne soit jamais pris pour un id.
            Route::delete('/corbeille/vider', [RecetteScolariteController::class, 'viderCorbeille'])->name('corbeille.vider');
            Route::get('/{recetteScolarite}', [RecetteScolariteController::class, 'show'])->name('show');
            Route::delete('/{recetteScolarite}', [RecetteScolariteController::class, 'destroy'])->name('destroy');
            Route::post('/{recetteScolarite}/restaurer', [RecetteScolariteController::class, 'restore'])->name('restore');
            Route::delete('/{recetteScolarite}/definitivement', [RecetteScolariteController::class, 'forceDestroy'])->name('force-destroy');
            // Les trois cases fixes (Orange/Moov/Telecel Money).
            Route::post('/{recetteScolarite}/case/{role}', [RecetteScolariteController::class, 'uploaderCaseFixe'])->name('case.store')
                ->where('role', 'orange_money|moov_money|telecel_money');
            Route::delete('/{recetteScolarite}/case/{role}', [RecetteScolariteController::class, 'supprimerCaseFixe'])->name('case.destroy')
                ->where('role', 'orange_money|moov_money|telecel_money');
            // Les deux listes en nombre libre (bordereau/autre).
            Route::post('/{recetteScolarite}/liste/{role}', [RecetteScolariteController::class, 'ajouterDocumentListe'])->name('liste.store')
                ->where('role', 'bordereau|autre');
            Route::delete('/{recetteScolarite}/liste/{role}/{fichier}', [RecetteScolariteController::class, 'supprimerDocumentListe'])->name('liste.destroy')
                ->where('role', 'bordereau|autre');
        });

    Route::prefix('recettes/{type}')->name('recettes.dossiers.')
        ->group(function () {
            Route::get('/', [RecetteDossierController::class, 'index'])->name('index')
                ->where('type', 'retrait-diplome|frais-soutenance');
            Route::get('/creer', [RecetteDossierController::class, 'create'])->name('create')
                ->where('type', 'retrait-diplome|frais-soutenance');
            Route::post('/', [RecetteDossierController::class, 'store'])->name('store')
                ->where('type', 'retrait-diplome|frais-soutenance');
            // "Vider la corbeille" — déclarée AVANT "/{dossier}" ci-dessous
            // pour que "corbeille" ne soit jamais pris pour un id.
            Route::delete('/corbeille/vider', [RecetteDossierController::class, 'viderCorbeille'])->name('corbeille.vider')
                ->where('type', 'retrait-diplome|frais-soutenance');
            Route::get('/{dossier}', [RecetteDossierController::class, 'show'])->name('show')
                ->where('type', 'retrait-diplome|frais-soutenance');
            Route::delete('/{dossier}', [RecetteDossierController::class, 'destroy'])->name('destroy')
                ->where('type', 'retrait-diplome|frais-soutenance');
            Route::post('/{dossier}/restaurer', [RecetteDossierController::class, 'restore'])->name('restore')
                ->where('type', 'retrait-diplome|frais-soutenance');
            Route::delete('/{dossier}/definitivement', [RecetteDossierController::class, 'forceDestroy'])->name('force-destroy')
                ->where('type', 'retrait-diplome|frais-soutenance');
            Route::post('/{dossier}/fichiers', [RecetteDossierController::class, 'ajouterFichier'])->name('fichiers.store')
                ->where('type', 'retrait-diplome|frais-soutenance');
            Route::delete('/{dossier}/fichiers/{fichier}', [RecetteDossierController::class, 'supprimerFichier'])->name('fichiers.destroy')
                ->where('type', 'retrait-diplome|frais-soutenance');
        });

    // Gestion des Dépenses — demande explicite du client ("intègre la
    // GESTION des DEPENSES... avec la possibilité d'integrer d'autre
    // depenses comme ce qui est en place pour champs supplementaire"), voir
    // le docblock de App\Http\Controllers\DepenseController. `{typeDepense}`
    // est lié directement SUR LE CODE (`{typeDepense:code}`, voir
    // App\Models\TypeDepense) plutôt que contraint par une regex fixe
    // (impossible ici : les catégories sont une liste OUVERTE, gérée depuis
    // l'administration — voir types-depenses ci-dessous) — un code inconnu
    // échoue simplement la liaison de modèle (404 automatique de Laravel),
    // aucun risque de retomber dans le piège ->where()->group() déjà
    // rencontré avec les Recettes.
    Route::prefix('depenses')->name('depenses.')->group(function () {
        Route::get('/{typeDepense:code}', [DepenseController::class, 'index'])->name('index');
        Route::post('/{typeDepense:code}/{depense}/bordereau', [DepenseController::class, 'uploaderBordereau'])->name('bordereau.store');
        Route::delete('/{typeDepense:code}/{depense}/bordereau', [DepenseController::class, 'supprimerBordereau'])->name('bordereau.destroy');
        Route::post('/{typeDepense:code}/{depense}/excel', [DepenseController::class, 'uploaderExcel'])->name('excel.store');
        Route::delete('/{typeDepense:code}/{depense}/excel', [DepenseController::class, 'supprimerExcel'])->name('excel.destroy');
    });

    // Route d'accueil "/depenses" : redirige vers la première catégorie
    // active (par `ordre`), même principe que "/recettes" ci-dessus — sauf
    // s'il n'en existe encore aucune (base fraîchement migrée, pas encore
    // seedée), auquel cas un message explicite vaut mieux qu'une redirection
    // en boucle vers une page 404.
    Route::get('/depenses', function () {
        abort_unless(ResourceAccess::can('depenses', 'view'), 403);

        $premiere = TypeDepense::query()->where('actif', true)->orderBy('ordre')->first();

        abort_if(! $premiere, 404, "Aucune catégorie de dépense n'est encore configurée — voir Administration > Référentiels > Catégories de dépenses.");

        return redirect()->route('gestion.depenses.index', ['typeDepense' => $premiere->code]);
    })->name('depenses.accueil');

    // "Liste des étudiants (finances)" — demande explicite du client
    // ("intègre également la GESTION de la listes des etudiant... dans la
    // partie Finance"), voir le docblock de
    // App\Http\Controllers\ListeFinanceEtudiantController. Écran séparé de
    // Gestion des recettes (confirmé en amont), mais structure identique à
    // "recettes/{type}" ci-dessus — sans le segment `{type}`, un seul volet
    // ici.
    Route::prefix('listes-finances-etudiants')->name('listes-finances-etudiants.')->group(function () {
        Route::get('/', [ListeFinanceEtudiantController::class, 'index'])->name('index');
        Route::get('/creer', [ListeFinanceEtudiantController::class, 'create'])->name('create');
        Route::post('/', [ListeFinanceEtudiantController::class, 'store'])->name('store');
        // "Vider la corbeille" — déclarée AVANT "/{listeFinanceEtudiant}"
        // ci-dessous pour que "corbeille" ne soit jamais pris pour un id.
        Route::delete('/corbeille/vider', [ListeFinanceEtudiantController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{listeFinanceEtudiant}', [ListeFinanceEtudiantController::class, 'show'])->name('show');
        Route::delete('/{listeFinanceEtudiant}', [ListeFinanceEtudiantController::class, 'destroy'])->name('destroy');
        Route::post('/{listeFinanceEtudiant}/restaurer', [ListeFinanceEtudiantController::class, 'restore'])->name('restore');
        Route::delete('/{listeFinanceEtudiant}/definitivement', [ListeFinanceEtudiantController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-contrats.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [ListeFinanceEtudiantController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [ListeFinanceEtudiantController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [ListeFinanceEtudiantController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::post('/{listeFinanceEtudiant}/fichiers', [ListeFinanceEtudiantController::class, 'ajouterFichier'])->name('fichiers.store');
        Route::delete('/{listeFinanceEtudiant}/fichiers/{fichier}', [ListeFinanceEtudiantController::class, 'supprimerFichier'])->name('fichiers.destroy');
    });

    // Finances > Relevés bancaires (07/12/2026) — par année civile,
    // plusieurs relevés possibles par année. Voir ReleveBancaireController.
    // Routes "corbeille" déclarées AVANT "/{releve}" (même principe que
    // "sortie-etude" plus bas).
    Route::prefix('releves-bancaires')->name('releves-bancaires.')->group(function () {
        Route::get('/', [ReleveBancaireController::class, 'index'])->name('index');
        Route::get('/creer', [ReleveBancaireController::class, 'create'])->name('create');
        Route::post('/', [ReleveBancaireController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [ReleveBancaireController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [ReleveBancaireController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [ReleveBancaireController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [ReleveBancaireController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{releve}', [ReleveBancaireController::class, 'show'])->name('show');
        Route::get('/{releve}/modifier', [ReleveBancaireController::class, 'edit'])->name('edit');
        Route::put('/{releve}', [ReleveBancaireController::class, 'update'])->name('update');
        Route::delete('/{releve}', [ReleveBancaireController::class, 'destroy'])->name('destroy');
        Route::post('/{releve}/restaurer', [ReleveBancaireController::class, 'restore'])->name('restore');
        Route::delete('/{releve}/definitivement', [ReleveBancaireController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{releve}/fichier', [ReleveBancaireController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{releve}/fichier', [ReleveBancaireController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Finances > Dossier impôts (07/12/2026) — deux volets, attestations et
    // correspondances, par année civile. Voir ImpotDocumentController.
    Route::get('/impots', fn () => redirect()->route('gestion.impots.index', ['volet' => 'attestations']))->name('impots');
    Route::prefix('impots/{volet}')->name('impots.')->where(['volet' => 'attestations|correspondances'])->group(function () {
        Route::get('/', [ImpotDocumentController::class, 'index'])->name('index');
        Route::get('/creer', [ImpotDocumentController::class, 'create'])->name('create');
        Route::post('/', [ImpotDocumentController::class, 'store'])->name('store');
        Route::post('/corbeille-groupee', [ImpotDocumentController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [ImpotDocumentController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [ImpotDocumentController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [ImpotDocumentController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{impot}', [ImpotDocumentController::class, 'show'])->name('show');
        Route::get('/{impot}/modifier', [ImpotDocumentController::class, 'edit'])->name('edit');
        Route::put('/{impot}', [ImpotDocumentController::class, 'update'])->name('update');
        Route::delete('/{impot}', [ImpotDocumentController::class, 'destroy'])->name('destroy');
        Route::post('/{impot}/restaurer', [ImpotDocumentController::class, 'restore'])->name('restore');
        Route::delete('/{impot}/definitivement', [ImpotDocumentController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{impot}/fichier', [ImpotDocumentController::class, 'uploaderFichier'])->name('fichier.store');
        Route::delete('/{impot}/fichier', [ImpotDocumentController::class, 'supprimerFichier'])->name('fichier.destroy');
    });

    // Référentiel des pièces attendues dans un dossier étudiant — voir le
    // docblock de App\Http\Controllers\TypePieceEtudiantController, même
    // principe que le groupe "champs-supplementaires" ci-dessus.
    Route::prefix('types-pieces-etudiants')->name('types-pieces-etudiants.')->group(function () {
        Route::get('/', [TypePieceEtudiantController::class, 'index'])->name('index');
        Route::get('/creer', [TypePieceEtudiantController::class, 'create'])->name('create');
        Route::post('/', [TypePieceEtudiantController::class, 'store'])->name('store');
        // "Vider la corbeille" — déclarée AVANT "/{typePieceEtudiant}"
        // ci-dessous pour que "corbeille" ne soit jamais pris pour un id.
        Route::delete('/corbeille/vider', [TypePieceEtudiantController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{typePieceEtudiant}/modifier', [TypePieceEtudiantController::class, 'edit'])->name('edit');
        Route::put('/{typePieceEtudiant}', [TypePieceEtudiantController::class, 'update'])->name('update');
        Route::delete('/{typePieceEtudiant}', [TypePieceEtudiantController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restaurer', [TypePieceEtudiantController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [TypePieceEtudiantController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-pieces-personnel.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [TypePieceEtudiantController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [TypePieceEtudiantController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [TypePieceEtudiantController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
    });

    // Référentiel des catégories de dépenses — voir le docblock de
    // App\Http\Controllers\TypeDepenseController, même principe que le
    // groupe "types-pieces-etudiants" ci-dessus.
    Route::prefix('types-depenses')->name('types-depenses.')->group(function () {
        Route::get('/', [TypeDepenseController::class, 'index'])->name('index');
        Route::get('/creer', [TypeDepenseController::class, 'create'])->name('create');
        Route::post('/', [TypeDepenseController::class, 'store'])->name('store');
        // "Vider la corbeille" — déclarée AVANT "/{typeDepense}" ci-dessous
        // pour que "corbeille" ne soit jamais pris pour un id.
        Route::delete('/corbeille/vider', [TypeDepenseController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{typeDepense}/modifier', [TypeDepenseController::class, 'edit'])->name('edit');
        Route::put('/{typeDepense}', [TypeDepenseController::class, 'update'])->name('update');
        Route::delete('/{typeDepense}', [TypeDepenseController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restaurer', [TypeDepenseController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [TypeDepenseController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-pieces-personnel.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [TypeDepenseController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [TypeDepenseController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [TypeDepenseController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
    });

    // Gestion des congés — demande explicite du client ("FAIT un autre
    // ecrran pour les AUTORISATION DE congés et reprise comme pour la
    // gestion des depenses"), voir le docblock de
    // App\Http\Controllers\CongeController. `{typeConge}` lié directement
    // SUR LE CODE (`{typeConge:code}`), EXACTEMENT comme `{typeDepense:code}`
    // ci-dessus (catégories en liste OUVERTE, gérée depuis l'administration
    // — voir types-conges ci-dessous) : un code inconnu échoue simplement la
    // liaison de modèle (404 automatique de Laravel), aucun risque de
    // retomber dans le piège ->where()->group() déjà rencontré avec les
    // Recettes.
    Route::prefix('conges')->name('conges.')->group(function () {
        Route::get('/{typeConge:code}', [CongeController::class, 'index'])->name('index');
        Route::post('/{typeConge:code}/{conge}/autorisation', [CongeController::class, 'uploaderAutorisation'])->name('autorisation.store');
        Route::delete('/{typeConge:code}/{conge}/autorisation', [CongeController::class, 'supprimerAutorisation'])->name('autorisation.destroy');
        Route::post('/{typeConge:code}/{conge}/reprise', [CongeController::class, 'uploaderReprise'])->name('reprise.store');
        Route::delete('/{typeConge:code}/{conge}/reprise', [CongeController::class, 'supprimerReprise'])->name('reprise.destroy');
    });

    // Route d'accueil "/conges" : redirige vers la première catégorie active
    // (par `ordre`), même principe que "/depenses" ci-dessus — sauf s'il
    // n'en existe encore aucune (base fraîchement migrée, ou catégories pas
    // encore créées côté administration — contrairement aux Dépenses, les
    // congés ne sont pas seedés par défaut, voir TypeDocumentSeeder), auquel
    // cas un message explicite vaut mieux qu'une redirection en boucle vers
    // une page 404.
    Route::get('/conges', function () {
        abort_unless(ResourceAccess::can('conges', 'view'), 403);

        $premiere = TypeConge::query()->where('actif', true)->orderBy('ordre')->first();

        abort_if(! $premiere, 404, "Aucune catégorie de congé n'est encore configurée — voir Administration > Référentiels > Catégories de congés.");

        return redirect()->route('gestion.conges.index', ['typeConge' => $premiere->code]);
    })->name('conges.accueil');

    // Référentiel des catégories de congés — voir le docblock de
    // App\Http\Controllers\TypeCongeController, même principe que le groupe
    // "types-depenses" ci-dessus.
    Route::prefix('types-conges')->name('types-conges.')->group(function () {
        Route::get('/', [TypeCongeController::class, 'index'])->name('index');
        Route::get('/creer', [TypeCongeController::class, 'create'])->name('create');
        Route::post('/', [TypeCongeController::class, 'store'])->name('store');
        // "Vider la corbeille" — déclarée AVANT "/{typeConge}" ci-dessous
        // pour que "corbeille" ne soit jamais pris pour un id.
        Route::delete('/corbeille/vider', [TypeCongeController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{typeConge}/modifier', [TypeCongeController::class, 'edit'])->name('edit');
        Route::put('/{typeConge}', [TypeCongeController::class, 'update'])->name('update');
        Route::delete('/{typeConge}', [TypeCongeController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restaurer', [TypeCongeController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [TypeCongeController::class, 'forceDestroy'])->name('force-destroy');
    });

    // Gestion des contrats — demande explicite du client ("intègre à
    // présent la gestion des contrat, on aurait les partenariat... les
    // contrat de prestation de Service, et tout autre contrat dont tu pense
    // que c'est necessaire"), voir le docblock de
    // App\Http\Controllers\ContratController. `{typeContrat:code}` lié
    // directement SUR LE CODE, EXACTEMENT comme `{typeDepense:code}`
    // ci-dessus (catégories en liste OUVERTE, gérée depuis l'administration
    // — voir types-contrats plus bas) : un code inconnu échoue simplement la
    // liaison de modèle (404 automatique), aucun risque du piège
    // ->where()->group() déjà rencontré avec les Recettes. Contrairement aux
    // Dépenses (lignes auto-générées, pas de création manuelle), un contrat
    // est créé À LA DEMANDE — d'où le CRUD complet ci-dessous, même
    // structure que "reunions" plus haut, simplement préfixée par l'onglet
    // de catégorie.
    Route::prefix('contrats')->name('contrats.')->group(function () {
        // "Tous les contrats" — vue d'ensemble TOUTES CATÉGORIES confondues
        // (demande explicite du client, "ajoute un autre tableau pour tout
        // les contrat") : simple consultation/navigation (pas d'actions de
        // suppression/restauration groupées ici, pour ne pas dupliquer toute
        // la logique de corbeille par catégorie déjà gérée par index()
        // ci-dessous) — chaque ligne renvoie vers la fiche du contrat dans
        // SA catégorie, où toutes les actions habituelles restent
        // disponibles. Déclarée AVANT "/{typeContrat:code}" pour que "tous"
        // ne soit jamais pris pour un code de catégorie — même raison que
        // "corbeille" plus bas (voir le commentaire sur "types-contrats").
        Route::get('/tous', [ContratController::class, 'tous'])->name('tous');
        Route::get('/tous/export', [ContratController::class, 'exportTous'])->name('tous.export');
        Route::get('/{typeContrat:code}', [ContratController::class, 'index'])->name('index');
        Route::get('/{typeContrat:code}/creer', [ContratController::class, 'create'])->name('create');
        Route::post('/{typeContrat:code}', [ContratController::class, 'store'])->name('store');
        Route::get('/{typeContrat:code}/export', [ContratController::class, 'export'])->name('export');
        Route::delete('/{typeContrat:code}/corbeille/vider', [ContratController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::post('/{typeContrat:code}/corbeille-groupee', [ContratController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/{typeContrat:code}/corbeille/restaurer-groupe', [ContratController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/{typeContrat:code}/corbeille/definitivement-groupe', [ContratController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::get('/{typeContrat:code}/{contrat}', [ContratController::class, 'show'])->name('show');
        Route::get('/{typeContrat:code}/{contrat}/modifier', [ContratController::class, 'edit'])->name('edit');
        Route::put('/{typeContrat:code}/{contrat}', [ContratController::class, 'update'])->name('update');
        Route::delete('/{typeContrat:code}/{contrat}', [ContratController::class, 'destroy'])->name('destroy');
        Route::post('/{typeContrat:code}/{contrat}/restaurer', [ContratController::class, 'restore'])->name('restore');
        Route::delete('/{typeContrat:code}/{contrat}/definitivement', [ContratController::class, 'forceDestroy'])->name('force-destroy');
        Route::post('/{typeContrat:code}/{contrat}/contrat-signe', [ContratController::class, 'uploaderContratSigne'])->name('contrat-signe.store');
        Route::delete('/{typeContrat:code}/{contrat}/contrat-signe', [ContratController::class, 'supprimerContratSigne'])->name('contrat-signe.destroy');
        Route::post('/{typeContrat:code}/{contrat}/avenants', [ContratController::class, 'ajouterAvenant'])->name('avenants.store');
        Route::delete('/{typeContrat:code}/{contrat}/avenants/{fichier}', [ContratController::class, 'supprimerAvenant'])->name('avenants.destroy');
    });

    // Route d'accueil "/contrats" : redirige vers la première catégorie
    // active (par `ordre`), même principe que "/depenses" ci-dessus.
    Route::get('/contrats', function () {
        abort_unless(ResourceAccess::can('contrats', 'view'), 403);

        $premiere = TypeContrat::query()->where('actif', true)->orderBy('ordre')->first();

        abort_if(! $premiere, 404, "Aucune catégorie de contrat n'est encore configurée — voir Administration > Référentiels > Catégories de contrats.");

        return redirect()->route('gestion.contrats.index', ['typeContrat' => $premiere->code]);
    })->name('contrats.accueil');

    // Référentiel des catégories de contrats — voir le docblock de
    // App\Http\Controllers\TypeContratController, même principe que le
    // groupe "types-depenses" ci-dessus.
    Route::prefix('types-contrats')->name('types-contrats.')->group(function () {
        Route::get('/', [TypeContratController::class, 'index'])->name('index');
        Route::get('/creer', [TypeContratController::class, 'create'])->name('create');
        Route::post('/', [TypeContratController::class, 'store'])->name('store');
        // "Vider la corbeille" — déclarée AVANT "/{typeContrat}" ci-dessous
        // pour que "corbeille" ne soit jamais pris pour un id.
        Route::delete('/corbeille/vider', [TypeContratController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{typeContrat}/modifier', [TypeContratController::class, 'edit'])->name('edit');
        Route::put('/{typeContrat}', [TypeContratController::class, 'update'])->name('update');
        Route::delete('/{typeContrat}', [TypeContratController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restaurer', [TypeContratController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [TypeContratController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-pieces-personnel.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [TypeContratController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [TypeContratController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [TypeContratController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
    });

    // Une page par type de document "épinglé" (voir
    // App\Models\TypeDocument::$epingle_secretariat) — remplace le menu
    // "Secrétariat" et App\Filament\Pages\DocumentsParType. `{sousType?}`
    // reste un paramètre OPTIONNEL classique ici (contrairement à
    // l'ancienne page Filament) : voir le docblock de
    // App\Http\Controllers\SecretariatController pour pourquoi le bug de
    // paramètre de route optionnel qui touchait Livewire ne s'applique pas
    // à un contrôleur Laravel ordinaire.
    Route::get('/secretariat/{code}/{sousType?}', [SecretariatController::class, 'index'])->name('secretariat');

    // Filières / Niveaux / Années académiques — un seul contrôleur pour les
    // trois, voir le docblock de App\Http\Controllers\ReferentielController.
    // Le type de document (champs et sous-référentiel en plus) a son propre
    // contrôleur dédié, voir plus bas.
    Route::prefix('referentiels/{referentiel}')->name('referentiels.')->group(function () {
        Route::get('/', [ReferentielController::class, 'index'])->name('index');
        Route::get('/creer', [ReferentielController::class, 'create'])->name('create');
        Route::post('/', [ReferentielController::class, 'store'])->name('store');

        // Export/import Excel — demandés par le client, voir le docblock de
        // export()/import() ci-dessous. Déclarés AVANT "/{id}" plus bas pour
        // les mêmes raisons que les actions groupées.
        Route::get('/export', [ReferentielController::class, 'export'])->name('export');
        Route::get('/import', [ReferentielController::class, 'formulaireImport'])->name('import.formulaire');
        Route::get('/import/modele', [ReferentielController::class, 'modeleImport'])->name('import.modele');
        Route::post('/import', [ReferentielController::class, 'import'])->name('import');

        // Actions groupées : MÊME PRINCIPE que documents.corbeille-groupee et
        // consorts plus haut — toujours en POST (un navigateur ne peut pas
        // envoyer de corps avec DELETE sur un <form> HTML classique) et
        // déclarées AVANT les routes à "/{id}" ci-dessous, pour que
        // "corbeille-groupee" ne soit jamais pris pour un id de référentiel.
        Route::post('/corbeille-groupee', [ReferentielController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [ReferentielController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [ReferentielController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
        Route::delete('/corbeille/vider', [ReferentielController::class, 'viderCorbeille'])->name('corbeille.vider');

        Route::get('/{id}/modifier', [ReferentielController::class, 'edit'])->name('edit');
        Route::put('/{id}', [ReferentielController::class, 'update'])->name('update');
        Route::delete('/{id}', [ReferentielController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restaurer', [ReferentielController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [ReferentielController::class, 'forceDestroy'])->name('force-destroy');
    });

    // Types de documents — contrôleur dédié (champs + sous-types en plus),
    // voir le docblock de App\Http\Controllers\TypeDocumentController.
    Route::prefix('types-documents')->name('types-documents.')->group(function () {
        Route::get('/', [TypeDocumentController::class, 'index'])->name('index');
        Route::get('/creer', [TypeDocumentController::class, 'create'])->name('create');
        Route::post('/', [TypeDocumentController::class, 'store'])->name('store');
        // Export Excel — demandé par le client, voir le docblock de export().
        Route::get('/export', [TypeDocumentController::class, 'export'])->name('export');
        // "Vider la corbeille" — déclarée AVANT "/{type}" ci-dessous pour
        // que "corbeille" ne soit jamais pris pour un id/code.
        Route::delete('/corbeille/vider', [TypeDocumentController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{type}/modifier', [TypeDocumentController::class, 'edit'])->name('edit');
        Route::put('/{type}', [TypeDocumentController::class, 'update'])->name('update');
        Route::delete('/{type}', [TypeDocumentController::class, 'destroy'])->name('destroy');
        // `{id}` non typé sur restaurer/supprimer définitivement, comme pour
        // les autres référentiels (voir plus haut) : la liaison de route
        // implicite exclut les enregistrements corbeillés par défaut.
        Route::post('/{id}/restaurer', [TypeDocumentController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [TypeDocumentController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-pieces-personnel.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [TypeDocumentController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [TypeDocumentController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [TypeDocumentController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');

        // Sous-types — gérés directement sur la page de modification du type
        // parent (voir gestion/types-documents/form.blade.php), pas de liste
        // ni de corbeille propres.
        Route::prefix('/{type}/sous-types')->name('sous-types.')->group(function () {
            Route::post('/', [TypeDocumentController::class, 'storeSousType'])->name('store');
            Route::put('/{sousType}', [TypeDocumentController::class, 'updateSousType'])->name('update');
            Route::delete('/{sousType}', [TypeDocumentController::class, 'destroySousType'])->name('destroy');
        });
    });

    // Champs supplémentaires — documents propres ajoutables aux PV de
    // délibération et/ou aux Relevés de notes depuis l'administration, sans
    // toucher au code (voir le docblock de
    // App\Http\Controllers\ChampSupplementaireController). `{id}` non typé
    // sur restaurer/supprimer définitivement, comme pour les autres
    // référentiels (voir plus haut) : la liaison de route implicite exclut
    // les enregistrements corbeillés par défaut.
    Route::prefix('champs-supplementaires')->name('champs-supplementaires.')->group(function () {
        Route::get('/', [ChampSupplementaireController::class, 'index'])->name('index');
        Route::get('/creer', [ChampSupplementaireController::class, 'create'])->name('create');
        Route::post('/', [ChampSupplementaireController::class, 'store'])->name('store');
        // "Vider la corbeille" — déclarée AVANT "/{champSupplementaire}"
        // ci-dessous pour que "corbeille" ne soit jamais pris pour un id.
        Route::delete('/corbeille/vider', [ChampSupplementaireController::class, 'viderCorbeille'])->name('corbeille.vider');
        Route::get('/{champSupplementaire}/modifier', [ChampSupplementaireController::class, 'edit'])->name('edit');
        Route::put('/{champSupplementaire}', [ChampSupplementaireController::class, 'update'])->name('update');
        Route::delete('/{champSupplementaire}', [ChampSupplementaireController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restaurer', [ChampSupplementaireController::class, 'restore'])->name('restore');
        Route::delete('/{id}/definitivement', [ChampSupplementaireController::class, 'forceDestroy'])->name('force-destroy');
        // Actions groupées — MÊME PRINCIPE que types-contrats.corbeille-groupee ci-dessus.
        Route::post('/corbeille-groupee', [ChampSupplementaireController::class, 'mettreCorbeilleGroupee'])->name('corbeille-groupee');
        Route::post('/corbeille/restaurer-groupe', [ChampSupplementaireController::class, 'restaurerGroupe'])->name('corbeille.restaurer-groupe');
        Route::post('/corbeille/definitivement-groupe', [ChampSupplementaireController::class, 'forceDestroyGroupe'])->name('corbeille.force-destroy-groupe');
    });

    // Réglages de la plateforme — une seule ligne en base, réservée en dur au
    // rôle admin (voir le docblock de App\Http\Controllers\ParametresController).
    //
    // {section?}/{section} (plutôt qu'un unique "/") : demande explicite du
    // client ("je ne veux pas que tout soit sur la même page") — chaque
    // section (voir ParametresController::SECTIONS) a sa propre URL, son
    // propre sous-menu et son propre enregistrement.
    Route::prefix('parametres')->name('parametres.')->group(function () {
        Route::get('/{section?}', [ParametresController::class, 'index'])->name('index');
        Route::put('/{section}', [ParametresController::class, 'update'])->name('update');
    });

    // Sauvegardes — fichiers sur le disque `sauvegardes`, pas de modèle
    // Eloquent (voir le docblock de App\Http\Controllers\SauvegardeController).
    Route::prefix('sauvegardes')->name('sauvegardes.')->group(function () {
        Route::get('/', [SauvegardeController::class, 'index'])->name('index');
        Route::post('/', [SauvegardeController::class, 'store'])->name('store');
        // Sauvegarde du PROJET (code source) — voir le docblock de
        // SauvegardeController::storeProjet() et de App\Console\Commands\
        // CreerSauvegardeProjet.
        Route::post('/projet', [SauvegardeController::class, 'storeProjet'])->name('store-projet');
        // Refonte du 07/12/2026 : suivi de l'opération en arrière-plan,
        // import d'une sauvegarde depuis l'ordinateur, vérification d'une
        // archive (voir le docblock de SauvegardeController).
        Route::get('/etat', [SauvegardeController::class, 'etat'])->name('etat');
        Route::post('/importer', [SauvegardeController::class, 'importer'])->name('importer');
        Route::post('/{nom}/verifier', [SauvegardeController::class, 'verifier'])->name('verifier');
        Route::delete('/{nom}', [SauvegardeController::class, 'destroy'])->name('destroy');
        // Restauration (base de données UNIQUEMENT, jamais les documents —
        // voir le docblock de SauvegardeController::restaurer()) et
        // verrouillage contre la suppression (voir App\Support\
        // SauvegardesVerrouillees) — demandes explicites du client.
        Route::post('/{nom}/restaurer', [SauvegardeController::class, 'restaurer'])->name('restaurer');
        Route::post('/{nom}/verrouiller', [SauvegardeController::class, 'verrouiller'])->name('verrouiller');
        Route::post('/{nom}/deverrouiller', [SauvegardeController::class, 'deverrouiller'])->name('deverrouiller');
    });

    // Corbeilles — vue d'ensemble de toutes les corbeilles de l'application
    // (voir le docblock de App\Http\Controllers\CorbeilleGlobaleController).
    Route::prefix('corbeilles')->name('corbeilles.')->group(function () {
        Route::get('/', [CorbeilleGlobaleController::class, 'index'])->name('index');
        // Actions groupées multi-écrans — demande explicite du client, voir
        // le docblock de CorbeilleGlobaleController::viderSelection()/
        // restaurerSelection().
        Route::post('/vider-selection', [CorbeilleGlobaleController::class, 'viderSelection'])->name('vider-selection');
        Route::post('/restaurer-selection', [CorbeilleGlobaleController::class, 'restaurerSelection'])->name('restaurer-selection');
    });

    // Mode maintenance — demande explicite du client ("également une
    // option maintenance"), à activer avant une mise à jour de
    // l'application (voir Administration > Mises à jour, ci-dessous) ou
    // toute autre intervention technique — réservé en dur au rôle admin,
    // comme Sauvegardes/Corbeilles ci-dessus (voir le docblock de
    // App\Http\Controllers\MaintenanceController).
    Route::prefix('maintenance')->name('maintenance.')->group(function () {
        Route::get('/', [MaintenanceController::class, 'index'])->name('index');
        Route::post('/activer', [MaintenanceController::class, 'activer'])->name('activer');
        Route::post('/desactiver', [MaintenanceController::class, 'desactiver'])->name('desactiver');
    });

    // Mises à jour de l'application — demande explicite du client
    // ("mise à jour de l'application elle-même"), réservé en dur au
    // rôle admin, comme Sauvegardes/Corbeilles/Mode maintenance
    // ci-dessus (voir le docblock de App\Http\Controllers\
    // MiseAJourController).
    Route::prefix('mises-a-jour')->name('mises-a-jour.')->group(function () {
        Route::get('/', [MiseAJourController::class, 'index'])->name('index');
        Route::post('/', [MiseAJourController::class, 'appliquer'])->name('appliquer');
    });

    // Fichiers temporaires & cache — demande explicite du client ("intégrer
    // la gestion des fichiers temporaires, le nettoyage du cache"), réservé
    // en dur au rôle admin, comme Sauvegardes/Corbeilles/Mode maintenance/
    // Mises à jour ci-dessus (voir le docblock de App\Http\Controllers\
    // FichiersTemporairesController).
    Route::prefix('fichiers-temporaires')->name('fichiers-temporaires.')->group(function () {
        Route::get('/', [FichiersTemporairesController::class, 'index'])->name('index');
        Route::post('/vider-cache', [FichiersTemporairesController::class, 'viderCache'])->name('vider-cache');
        Route::post('/nettoyer', [FichiersTemporairesController::class, 'nettoyerFichiersTemporaires'])->name('nettoyer');
    });

    // Données de démonstration — repérage et nettoyage, réservé en dur au
    // rôle admin (voir le docblock de App\Http\Controllers\DonneesDemoController).
    Route::prefix('donnees-demo')->name('donnees-demo.')->group(function () {
        Route::get('/', [DonneesDemoController::class, 'index'])->name('index');
        Route::post('/contenus', [DonneesDemoController::class, 'supprimerContenus'])->name('contenus');
        Route::post('/comptes', [DonneesDemoController::class, 'neutraliserComptes'])->name('comptes');
        Route::post('/sauvegardes', [DonneesDemoController::class, 'supprimerSauvegardes'])->name('sauvegardes');
    });

    // Rôles & permissions — réservé en dur au rôle admin (voir le docblock de
    // App\Http\Controllers\RoleController).
    Route::prefix('roles')->name('roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::get('/creer', [RoleController::class, 'create'])->name('create');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::get('/{role}/modifier', [RoleController::class, 'edit'])->name('edit');
        Route::put('/{role}', [RoleController::class, 'update'])->name('update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
        // Suppression groupée — demande explicite du client, même principe
        // que les actions groupées des autres écrans (pas de corbeille ici,
        // voir le docblock de RoleController::supprimerGroupe()).
        Route::post('/supprimer-groupe', [RoleController::class, 'supprimerGroupe'])->name('supprimer-groupe');
    });

    // Utilisateurs — réservé en dur au rôle admin (voir le docblock de
    // App\Http\Controllers\UserController).
    Route::prefix('utilisateurs')->name('utilisateurs.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/creer', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{utilisateur}/modifier', [UserController::class, 'edit'])->name('edit');
        Route::put('/{utilisateur}', [UserController::class, 'update'])->name('update');
        Route::delete('/{utilisateur}', [UserController::class, 'destroy'])->name('destroy');
        // Blocage/déblocage et réinitialisation du mot de passe par un
        // administrateur — voir les docblocks de UserController::
        // basculerBlocage() et reinitialiserMotDePasse().
        Route::post('/{utilisateur}/bloquer', [UserController::class, 'basculerBlocage'])->name('bloquer');
        Route::post('/{utilisateur}/reinitialiser-mot-de-passe', [UserController::class, 'reinitialiserMotDePasse'])->name('reinitialiser-mot-de-passe');
        // Suppression groupée — demande explicite du client, même principe
        // que les actions groupées des autres écrans (pas de corbeille ici,
        // voir le docblock de UserController::supprimerGroupe()).
        Route::post('/supprimer-groupe', [UserController::class, 'supprimerGroupe'])->name('supprimer-groupe');
    });
});

/*
|--------------------------------------------------------------------------
| Téléchargement d'un document
|--------------------------------------------------------------------------
|
| Le disque `documents` (voir config/filesystems.php) est privé — aucune
| URL publique ne sert ces fichiers directement. Cette route, protégée par
| le middleware `auth` et par ResourceAccess::can(), est le seul moyen
| d'obtenir le contenu d'un document.
|
| `{document}` est résolu manuellement avec `withTrashed()` plutôt que via
| la liaison de route implicite habituelle (`Document $document`) : celle-ci
| exclut les documents corbeillés par défaut (SoftDeletes), ce qui ferait
| échouer le téléchargement (404) depuis la corbeille — voir le filtre
| "Corbeille" de gestion/documents/index.blade.php.
|
| Route PARTAGÉE par tous les écrans (générale ET dédiés, voir
| gestion/etudiants/_fichier.blade.php, sessions-deliberation/_case.blade.php...) :
| le droit générique "documents" -> "Voir" seul ne suffit PAS pour une pièce
| d'un écran dédié (dossier étudiant, PV de soutenance...) — voir
| App\Support\TypesEcranDedie::ressourcePourCode(), faille corrigée sur
| demande explicite du client ("revoir la sécurité pour éviter
| l'accessibilité à des pages confidentielles sans autorisation") : un rôle
| ayant seulement "documents" (ex. "Gestionnaire", voir
| database/seeders/RoleSeeder.php) pouvait jusqu'ici télécharger n'importe
| quelle pièce d'étudiant ou de soutenance via cette route partagée, sans
| avoir le droit du module correspondant.
*/
Route::middleware(['web', 'auth'])
    ->get('/documents/{document}/telecharger', function (int $document): StreamedResponse {
        abort_unless(ResourceAccess::can('documents', 'view'), 403);

        $document = Document::withTrashed()->with('typeDocument')->findOrFail($document);

        // Une pièce d'un écran dédié (dossier étudiant, PV de soutenance...)
        // exige AUSSI le droit "Voir" du module propriétaire, en plus du
        // droit générique "documents" ci-dessus — voir le docblock de
        // App\Support\TypesEcranDedie::RESSOURCE_PAR_CODE.
        $ressourceDediee = TypesEcranDedie::ressourcePourCode($document->typeDocument?->code);
        abort_unless(! $ressourceDediee || ResourceAccess::can($ressourceDediee, 'view'), 403);

        abort_unless(Storage::disk('documents')->exists($document->chemin), 404);

        return Storage::disk('documents')->download($document->chemin, $document->nom_original);
    })
    ->name('documents.telecharger');

/*
| Abonnement/désabonnement "Web Push" (demande explicite du client,
| "intégrer des notifications push") — voir App\Http\Controllers\
| PushSubscriptionController. MÊME PRINCIPE que la route partagée
| "documents.telecharger" ci-dessus : un groupe à PART, HORS du préfixe
| `gestion.`, accessible à tout compte connecté quel qu'il soit.
*/
Route::middleware(['web', 'auth'])->prefix('notifications-push')->name('notifications-push.')->group(function () {
    Route::post('/abonner', [PushSubscriptionController::class, 'abonner'])->name('abonner');
    Route::post('/desabonner', [PushSubscriptionController::class, 'desabonner'])->name('desabonner');
});

/*
|--------------------------------------------------------------------------
| Aperçu d'un document (ouverture dans un nouvel onglet, sans téléchargement)
|--------------------------------------------------------------------------
|
| Même contrôle d'accès que le téléchargement ci-dessus, mais avec
| "Content-Disposition: inline" (comportement par défaut de
| Storage::response(), contrairement à Storage::download() qui force
| "attachment") — demande explicite du client : pouvoir consulter un PDF/une
| image directement dans le navigateur plutôt que d'avoir à d'abord le
| télécharger. Pour les types que le navigateur ne sait pas afficher
| nativement (.docx, .xlsx, .csv, .txt...), on affiche une page d'aperçu
| (gestion.documents.apercu) qui les rend côté client en JavaScript, sans
| jamais les convertir/stocker sur le serveur. Pour le reste (vieux .doc,
| .ppt...), cette page affiche un message de repli avec un lien de
| téléchargement.
*/
Route::middleware(['web', 'auth'])
    ->get('/documents/{document}/voir', function (int $document) {
        abort_unless(ResourceAccess::can('documents', 'view'), 403);

        $document = Document::withTrashed()->with('typeDocument')->findOrFail($document);

        // Même contrôle supplémentaire que documents.telecharger ci-dessus.
        $ressourceDediee = TypesEcranDedie::ressourcePourCode($document->typeDocument?->code);
        abort_unless(! $ressourceDediee || ResourceAccess::can($ressourceDediee, 'view'), 403);

        abort_unless(Storage::disk('documents')->exists($document->chemin), 404);

        $extension = strtolower($document->extension ?? '');

        $typesNatifs = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'bmp', 'svg'];
        if (in_array($extension, $typesNatifs, true)) {
            return Storage::disk('documents')->response($document->chemin, $document->nom_original);
        }

        $typeApercu = match (true) {
            in_array($extension, ['xlsx', 'xls', 'csv'], true) => 'tableur',
            $extension === 'docx' => 'docx',
            $extension === 'txt' => 'texte',
            default => 'indisponible',
        };

        return view('gestion.documents.apercu', [
            'document' => $document,
            'typeApercu' => $typeApercu,
            'extension' => $extension,
        ]);
    })
    ->name('documents.voir');

/*
|--------------------------------------------------------------------------
| Téléchargement d'une sauvegarde
|--------------------------------------------------------------------------
|
| Même logique que le téléchargement de document ci-dessus, mais réservée en
| dur au rôle admin (comme App\Filament\Pages\Sauvegardes) : une sauvegarde
| contient l'intégralité de la base de données et de tous les documents.
*/
Route::middleware(['web', 'auth'])
    // Refonte du 07/12/2026 : passe par SauvegardeController::telecharger(),
    // qui note la date du téléchargement (rappel « copie hors serveur », voir
    // App\Support\Sauvegardes\SuiviCopiesExternes) en plus des mêmes
    // contrôles qu'avant (admin uniquement, nom sans chemin).
    ->get('/sauvegardes/{nom}/telecharger', [SauvegardeController::class, 'telecharger'])
    ->name('sauvegardes.telecharger');
