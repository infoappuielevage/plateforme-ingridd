<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Enseignant;
use App\Models\EnseignantFichier;
use App\Models\Grade;
use App\Models\TypeDocument;
use App\Models\TypePieceEnseignant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * App\Http\Controllers\Portail\PortailController — espace personnel des
 * enseignants (module "Ressources humaines"). Couvre surtout ce qui est
 * nouveau/sensible dans ce module : l'accès réservé aux seuls comptes
 * "enseignant" (App\Http\Middleware\RestreindrePortailAuxEnseignants) et le
 * contrôle de PROPRIÉTÉ sur les pièces (jamais celle d'un autre enseignant).
 */
class PortailControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function creerEnseignantConnecte(): Enseignant
    {
        $compte = User::factory()->enseignant()->create();

        return Enseignant::factory()->create(['user_id' => $compte->id]);
    }

    public function test_un_compte_non_enseignant_ne_peut_pas_ouvrir_lespace_personnel(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('portail.profil.edit'))
            ->assertRedirect(route('gestion.dashboard'));
    }

    public function test_un_enseignant_peut_voir_et_modifier_son_profil(): void
    {
        $enseignant = $this->creerEnseignantConnecte();

        $this->actingAs($enseignant->utilisateur)
            ->get(route('portail.profil.edit'))
            ->assertOk();

        $this->actingAs($enseignant->utilisateur)
            ->put(route('portail.profil.update'), [
                'nom' => 'Nouveau nom',
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
                'telephone' => '70000000',
            ])
            ->assertRedirect();

        $enseignant->refresh();
        $this->assertSame('Nouveau nom', $enseignant->nom);
        // Le compte de connexion reste synchronisé avec la fiche.
        $this->assertSame($enseignant->nomComplet(), $enseignant->utilisateur->fresh()->name);
    }

    /**
     * Cœur de la sécurité de ce module : un enseignant ne doit JAMAIS pouvoir
     * déposer/retirer/télécharger une pièce du dossier d'un AUTRE enseignant,
     * même en devinant l'id de sa case dans l'URL — voir le docblock de la
     * classe (contrôle de propriété, pas de droit ResourceAccess).
     */
    public function test_un_enseignant_ne_peut_pas_toucher_au_dossier_dun_autre_enseignant(): void
    {
        $moi = $this->creerEnseignantConnecte();

        $autreCompte = User::factory()->enseignant()->create();
        $autre = Enseignant::factory()->create(['user_id' => $autreCompte->id]);

        // Les cases ne sont PAS créées par un simple ::create() direct ici
        // (contrairement à EnseignantController::store(), voir son docblock)
        // — on reproduit donc explicitement la synchronisation rétroactive,
        // exactement comme le ferait un administrateur en ajoutant ce type
        // depuis Référentiels > Types de pièces (enseignant).
        $type = TypePieceEnseignant::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);
        $type->synchroniserCasesRetroactives();
        $caseAutre = EnseignantFichier::query()->where('enseignant_id', $autre->id)->firstOrFail();

        $this->actingAs($moi->utilisateur)
            ->post(route('portail.documents.store', $caseAutre), [
                'fichier' => UploadedFile::fake()->create('cnib.pdf', 100, 'application/pdf'),
            ])
            ->assertNotFound();

        $this->actingAs($moi->utilisateur)
            ->delete(route('portail.documents.destroy', $caseAutre))
            ->assertNotFound();

        $this->assertNull($caseAutre->fresh()->document_id);
    }

    /**
     * Nouvelle page d'accueil de l'espace enseignant (demande explicite du
     * client, "le tableau de bord enseignant n'est pas assez riche") : doit
     * lister NOMMÉMENT les pièces manquantes et afficher les compteurs, voir
     * PortailController::tableauDeBord().
     */
    public function test_le_tableau_de_bord_affiche_les_compteurs_et_les_pieces_manquantes_nommees(): void
    {
        $enseignant = $this->creerEnseignantConnecte();

        $typeDepose = TypePieceEnseignant::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);
        $typeManquant = TypePieceEnseignant::query()->create(['code' => 'DIPLOME', 'libelle' => 'Diplôme le plus élevé', 'ordre' => 2, 'actif' => true]);
        $typeDepose->synchroniserCasesRetroactives();
        $typeManquant->synchroniserCasesRetroactives();

        $caseDeposee = EnseignantFichier::query()->where('enseignant_id', $enseignant->id)->where('type_piece_enseignant_id', $typeDepose->id)->firstOrFail();
        $document = Document::factory()->create();
        $caseDeposee->update(['document_id' => $document->id]);

        $reponse = $this->actingAs($enseignant->utilisateur)->get(route('portail.tableau-de-bord'));

        $reponse->assertOk()
            ->assertSee('1 / 2', false)
            ->assertSee('Diplôme le plus élevé')
            ->assertSee('#fichier-'.EnseignantFichier::query()->where('enseignant_id', $enseignant->id)->where('type_piece_enseignant_id', $typeManquant->id)->value('id'), false);
    }

    /** Un enseignant ne doit voir QUE ses propres compteurs/pièces sur son tableau de bord, jamais ceux d'un autre. */
    public function test_le_tableau_de_bord_nest_jamais_celui_dun_autre_enseignant(): void
    {
        $moi = $this->creerEnseignantConnecte();

        $autreCompte = User::factory()->enseignant()->create();
        $autre = Enseignant::factory()->create(['user_id' => $autreCompte->id, 'nom' => 'AutrePersonne']);

        $this->actingAs($moi->utilisateur)
            ->get(route('portail.tableau-de-bord'))
            ->assertOk()
            ->assertDontSee('AutrePersonne');
    }

    /**
     * Demande explicite du client : "permettre à l'enseignant de modifier
     * lui-même [sa spécialité]", "renseigner une liste de modules" et
     * "permettre à l'enseignant de sélectionner son grade" — REVIREMENT
     * explicite par rapport à la décision initiale (grade réservé à
     * l'administration) : voir le docblock de PortailController::
     * profilMettreAJour() et de la migration
     * 2026_10_30_000002_remplacer_grade_texte_par_grade_id_sur_enseignants.php.
     */
    public function test_un_enseignant_peut_modifier_sa_specialite_ses_modules_et_son_grade(): void
    {
        $enseignant = $this->creerEnseignantConnecte();
        $grade = Grade::factory()->create(['libelle' => 'Professeur titulaire', 'actif' => true]);

        $this->actingAs($enseignant->utilisateur)
            ->put(route('portail.profil.update'), [
                'nom' => $enseignant->nom,
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
                'specialite' => 'Informatique',
                'modules_enseignables' => ['Algorithmique', 'Bases de données'],
                'grade_id' => $grade->id,
            ])
            ->assertRedirect();

        $enseignant->refresh();
        $this->assertSame('Informatique', $enseignant->specialite);
        $this->assertSame(['Algorithmique', 'Bases de données'], $enseignant->modulesEnseignablesListe());
        $this->assertSame($grade->id, $enseignant->grade_id);
        $this->assertSame('Professeur titulaire', $enseignant->gradeLibelle());
    }

    /**
     * Demande explicite du client : "renseigner plusieurs adresses mail et
     * plusieurs contacts" — même principe côté portail que côté
     * administration (voir EnseignantControllerTest équivalent).
     */
    public function test_un_enseignant_peut_renseigner_ses_emails_et_contacts_secondaires(): void
    {
        $enseignant = $this->creerEnseignantConnecte();

        $this->actingAs($enseignant->utilisateur)
            ->put(route('portail.profil.update'), [
                'nom' => $enseignant->nom,
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
                'emails_secondaires' => ['perso@exemple.com', ''],
                'contacts_secondaires' => ['', '71111111'],
            ])
            ->assertRedirect();

        $enseignant->refresh();
        $this->assertSame(['perso@exemple.com'], $enseignant->emailsSecondairesListe());
        $this->assertSame(['71111111'], $enseignant->contactsSecondairesListe());
    }

    /**
     * Changement de mot de passe depuis "Mon profil" — demande explicite du
     * client, "intègre la gestion des mots de passe également pour leur
     * permettre de pouvoir changer de mot de passe" : MÊME garanties de
     * sécurité que son équivalent administrateur, voir
     * tests/Feature/ProfilControllerTest.php (mot de passe actuel exigé),
     * et son docblock pour pourquoi "nouveau-mot-de-passe" seul ne suffirait
     * pas (politique App\Providers\AppServiceProvider, min 10 + casse mixte
     * + chiffre).
     */
    private const NOUVEAU_MOT_DE_PASSE_VALIDE = 'NouveauMotDePasse123';

    public function test_le_mot_de_passe_actuel_est_exige_pour_en_changer_depuis_mon_profil(): void
    {
        $enseignant = $this->creerEnseignantConnecte();
        $enseignant->utilisateur->update(['password' => Hash::make('ancien-mot-de-passe')]);

        $this->actingAs($enseignant->utilisateur)
            ->put(route('portail.profil.update'), [
                'nom' => $enseignant->nom,
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
                'nouveau_mot_de_passe' => self::NOUVEAU_MOT_DE_PASSE_VALIDE,
                'nouveau_mot_de_passe_confirmation' => self::NOUVEAU_MOT_DE_PASSE_VALIDE,
            ])
            ->assertSessionHasErrors('mot_de_passe_actuel');

        $this->assertTrue(Hash::check('ancien-mot-de-passe', $enseignant->utilisateur->fresh()->password));
    }

    public function test_le_mot_de_passe_change_avec_le_bon_mot_de_passe_actuel_depuis_mon_profil(): void
    {
        $enseignant = $this->creerEnseignantConnecte();
        $enseignant->utilisateur->update(['password' => Hash::make('ancien-mot-de-passe')]);

        $this->actingAs($enseignant->utilisateur)
            ->put(route('portail.profil.update'), [
                'nom' => $enseignant->nom,
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
                'mot_de_passe_actuel' => 'ancien-mot-de-passe',
                'nouveau_mot_de_passe' => self::NOUVEAU_MOT_DE_PASSE_VALIDE,
                'nouveau_mot_de_passe_confirmation' => self::NOUVEAU_MOT_DE_PASSE_VALIDE,
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check(self::NOUVEAU_MOT_DE_PASSE_VALIDE, $enseignant->utilisateur->fresh()->password));
    }

    public function test_un_mauvais_mot_de_passe_actuel_est_refuse_depuis_mon_profil(): void
    {
        $enseignant = $this->creerEnseignantConnecte();
        $enseignant->utilisateur->update(['password' => Hash::make('ancien-mot-de-passe')]);

        $this->actingAs($enseignant->utilisateur)
            ->put(route('portail.profil.update'), [
                'nom' => $enseignant->nom,
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
                'mot_de_passe_actuel' => 'mauvais-mot-de-passe',
                'nouveau_mot_de_passe' => self::NOUVEAU_MOT_DE_PASSE_VALIDE,
                'nouveau_mot_de_passe_confirmation' => self::NOUVEAU_MOT_DE_PASSE_VALIDE,
            ])
            ->assertSessionHasErrors('mot_de_passe_actuel');

        $this->assertTrue(Hash::check('ancien-mot-de-passe', $enseignant->utilisateur->fresh()->password));
    }

    /** Laissés vides, les champs mot de passe ne doivent rien changer — demande explicite "laissez ces champs vides pour ne pas changer votre mot de passe". */
    public function test_le_mot_de_passe_nest_pas_touche_si_les_champs_sont_laisses_vides(): void
    {
        $enseignant = $this->creerEnseignantConnecte();
        $enseignant->utilisateur->update(['password' => Hash::make('ancien-mot-de-passe')]);

        $this->actingAs($enseignant->utilisateur)
            ->put(route('portail.profil.update'), [
                'nom' => 'Nouveau nom',
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('ancien-mot-de-passe', $enseignant->utilisateur->fresh()->password));
    }

    public function test_un_enseignant_peut_deposer_sa_propre_piece(): void
    {
        $enseignant = $this->creerEnseignantConnecte();
        TypeDocument::query()->create(['code' => 'DOSSIER_ENSEIGNANT', 'libelle' => 'Dossier enseignant', 'ordre' => 1, 'actif' => true]);
        $type = TypePieceEnseignant::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);
        $type->synchroniserCasesRetroactives();
        $case = EnseignantFichier::query()->where('enseignant_id', $enseignant->id)->firstOrFail();

        $this->actingAs($enseignant->utilisateur)
            ->post(route('portail.documents.store', $case), [
                'fichier' => UploadedFile::fake()->create('cnib.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $case->refresh();
        $this->assertNotNull($case->document_id);
        $this->assertSame(1, Document::query()->where('type_document_id', TypeDocument::where('code', 'DOSSIER_ENSEIGNANT')->value('id'))->count());
    }
}
