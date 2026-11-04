<?php

namespace Tests\Feature;

use App\Models\TypeDocument;
use Database\Seeders\TypeDocumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TypeDocumentSeeder — refonte complète du référentiel des types de
 * documents (liste recensée par le client). Voir son docblock : les codes
 * déjà existants (ATTESTATION, PV_SOUTENANCE, PV_DELIBERATION, CONTRAT,
 * COURRIER, RELEVE_NOTES) sont réutilisés (renommés au besoin) plutôt que
 * recréés, pour ne jamais faire perdre son type à un document déjà classé ;
 * les types sans équivalent évident (LISTE_ETUDIANTS, DIPLOME, FACTURE,
 * RAPPORT) sont désactivés, jamais supprimés. Menu allégé (voir aussi le
 * docblock de la classe) : sur une base neuve, seuls PV_SOUTENANCE/
 * PV_DELIBERATION/RELEVE_NOTES/AUTRE sont créés actifs, tout le reste de la
 * liste est créé désactivé (réactivable sans toucher au code).
 */
class TypeDocumentSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_types_reutilises_sont_renommes(): void
    {
        (new TypeDocumentSeeder)->run();

        $this->assertDatabaseHas('type_documents', ['code' => 'ATTESTATION', 'libelle' => 'Attestation']);
        $this->assertDatabaseHas('type_documents', ['code' => 'PV_SOUTENANCE', 'libelle' => 'PV de soutenance']);
        $this->assertDatabaseHas('type_documents', ['code' => 'PV_DELIBERATION', 'libelle' => 'Délibération']);
        $this->assertDatabaseHas('type_documents', ['code' => 'CONTRAT', 'libelle' => 'Contrats']);
        $this->assertDatabaseHas('type_documents', ['code' => 'COURRIER', 'libelle' => 'Correspondance et lettre de partenariat']);
        $this->assertDatabaseHas('type_documents', ['code' => 'RELEVE_NOTES', 'libelle' => 'Relevés de notes']);
    }

    public function test_les_nouveaux_types_sont_crees(): void
    {
        (new TypeDocumentSeeder)->run();

        $this->assertDatabaseHas('type_documents', ['code' => 'BORDEREAU', 'libelle' => 'Bordereau']);
        $this->assertDatabaseHas('type_documents', ['code' => 'CONGE', 'libelle' => 'Autorisation de congé']);
        $this->assertDatabaseHas('type_documents', ['code' => 'LISTE_DIPLOME']);
        $this->assertDatabaseHas('type_documents', ['code' => 'AUTRE', 'libelle' => 'Autre']);
    }

    /**
     * Menu allégé (demande explicite du client, "trop d'éléments dont on a
     * plus besoin pour le moment") : sur une installation neuve, les écrans
     * dédiés déjà construits et "Autre" (filet de sécurité) sont actifs —
     * tout le reste est créé désactivé, réactivable individuellement depuis
     * Administration > Référentiels > Types de documents sans toucher au
     * code (voir CODES_ACTIFS_PAR_DEFAUT).
     */
    public function test_seuls_les_ecrans_dedies_et_autre_sont_actifs_sur_une_base_neuve(): void
    {
        (new TypeDocumentSeeder)->run();

        // CONTRAT a rejoint les écrans dédiés depuis (voir la migration
        // 2026_10_23_000004_activer_contrat.php et le docblock de
        // TypeDocumentSeeder::CODES_ACTIFS_PAR_DEFAUT) : actif par défaut sur
        // une base neuve, comme PV_REUNION/DOSSIER_ETUDIANT ci-dessous.
        // CONSEIL_SCIENTIFIQUE/CONSEIL_ETABLISSEMENT ont rejoint la liste de
        // la même façon (voir 2026_10_30_000005_activer_conseils.php et le
        // docblock d'App\Http\Controllers\ConseilController). NOTE_INFORMATION/
        // SORTIE_ETUDE ont rejoint la liste à leur tour (demande explicite du
        // client), tout comme ATTESTATION/CONGE depuis qu'ils ont chacun reçu
        // leur propre écran dédié (voir 2026_11_10_000004_activer_attestation.php
        // et 2026_11_10_000010_activer_conge.php). COURRIER, lui, n'EN FAIT
        // PLUS PARTIE : réactivé à l'origine par
        // 2026_10_31_000013_activer_courrier_note_information.php, il a depuis
        // été redésactivé par
        // 2026_11_09_000001_cloturer_audit_tous_les_documents.php une fois
        // Courrier Arrivée/Départ en place (voir la liste ci-dessous).
        foreach (['PV_SOUTENANCE', 'PV_DELIBERATION', 'RELEVE_NOTES', 'PV_REUNION', 'DOSSIER_ETUDIANT', 'CONTRAT', 'CONSEIL_SCIENTIFIQUE', 'CONSEIL_ETABLISSEMENT', 'NOTE_INFORMATION', 'SORTIE_ETUDE', 'ATTESTATION', 'CONGE', 'AUTRE'] as $code) {
            $this->assertDatabaseHas('type_documents', ['code' => $code, 'actif' => true]);
        }

        foreach (['COURRIER', 'BORDEREAU', 'LISTE_DIPLOME', 'ORGANIGRAMME'] as $code) {
            $this->assertDatabaseHas('type_documents', ['code' => $code, 'actif' => false]);
        }
    }

    /**
     * "Gestion des courriers" / "gestion des sorties d'étude" / "gestion des
     * notes d'information" — demande explicite du client. À l'origine, une
     * simple liste administrative gérée par le Secrétariat (voir App\Http\
     * Controllers\SecretariatController), même mécanisme qu'ATTESTATION à
     * l'époque. Les trois ont depuis chacun reçu un véritable écran dédié
     * (CourrierArrivee/CourrierDepart/NoteInformation/SortieEtude) et ont été
     * retirés du Secrétariat (voir
     * 2026_11_03_000001_retirer_courrier_note_information_du_secretariat.php
     * et 2026_11_05_000002_retirer_sortie_etude_du_secretariat.php) — même
     * principe que
     * test_les_types_avec_ecran_dedie_ne_sont_plus_epingles_au_secretariat
     * dans SecretariatControllerTest.
     */
    public function test_courrier_note_information_et_sortie_etude_ne_sont_plus_epingles_secretariat(): void
    {
        (new TypeDocumentSeeder)->run();

        foreach (['COURRIER', 'NOTE_INFORMATION', 'SORTIE_ETUDE'] as $code) {
            $this->assertDatabaseHas('type_documents', ['code' => $code, 'epingle_secretariat' => false]);
        }
    }

    /**
     * Une fois une ligne créée, `actif` appartient à l'administrateur — un
     * type que le client a réactivé lui-même depuis Administration >
     * Référentiels > Types de documents ne doit jamais être redésactivé en
     * silence par un futur `php artisan db:seed` (ex. lors d'un déploiement).
     * BORDEREAU sert ici d'exemple (toujours désactivé par défaut, jamais
     * repris dans CODES_ACTIFS_PAR_DEFAUT) — ATTESTATION, utilisée ici
     * auparavant, est désormais active par défaut elle-même depuis
     * 2026_11_10_000004_activer_attestation.php.
     */
    public function test_rejouer_le_seeder_ne_touche_plus_a_lactif_dun_type_deja_existant(): void
    {
        (new TypeDocumentSeeder)->run();

        $bordereau = TypeDocument::query()->where('code', 'BORDEREAU')->firstOrFail();
        $this->assertFalse($bordereau->actif);
        $bordereau->update(['actif' => true]);

        $releve = TypeDocument::query()->where('code', 'RELEVE_NOTES')->firstOrFail();
        $releve->update(['actif' => false]);

        (new TypeDocumentSeeder)->run();

        $this->assertTrue($bordereau->fresh()->actif);
        $this->assertFalse($releve->fresh()->actif);
    }

    /**
     * Un document déjà classé "Diplôme" (code DIPLOME) avant la refonte ne
     * doit pas perdre son type : la ligne référentielle reste en base,
     * juste désactivée (pas de nouveau document ne pourra plus choisir ce
     * type, mais les documents déjà classés restent valides).
     */
    public function test_les_types_sans_equivalent_sont_desactives_pas_supprimes(): void
    {
        (new TypeDocumentSeeder)->run();

        foreach (['LISTE_ETUDIANTS', 'DIPLOME', 'FACTURE', 'RAPPORT'] as $code) {
            $this->assertDatabaseHas('type_documents', ['code' => $code, 'actif' => false]);
        }
    }

    public function test_rejouer_le_seeder_ne_duplique_rien(): void
    {
        (new TypeDocumentSeeder)->run();
        $premierTotal = TypeDocument::query()->count();

        (new TypeDocumentSeeder)->run();
        $secondTotal = TypeDocument::query()->count();

        $this->assertSame($premierTotal, $secondTotal);
    }

    /**
     * Les quatre types désignés comme priorité par le client ("PV de
     * délibération, relevés de notes, diplômes, registre des soutenances —
     * avant de revoir les autres") reçoivent, pour ceux qui en ont besoin,
     * les champs complémentaires correspondants — voir
     * TypeDocumentSeeder::CONFIGURATION et la migration
     * 2026_09_29_000021_.... Les quatre ont depuis chacun reçu un écran
     * dédié à part entière (AttestationController/PvSoutenanceController/
     * SessionDeliberationController/SessionReleveController) et ne reçoivent
     * donc plus aucun `epingle_secretariat` (voir
     * 2026_11_10_000003_retirer_attestation_du_secretariat.php pour
     * ATTESTATION, dernier des quatre à l'avoir perdu), voir
     * test_les_types_avec_ecran_dedie_ne_sont_plus_epingles_au_secretariat
     * dans SecretariatControllerTest pour la vérification bout en bout.
     * (COURRIER/NOTE_INFORMATION/SORTIE_ETUDE n'en reçoivent pas non plus,
     * voir test_courrier_note_information_et_sortie_etude_ne_sont_plus_epingles_secretariat
     * plus haut — ils n'étaient de toute façon pas parmi les quatre
     * priorités d'origine.)
     */
    public function test_les_quatre_types_prioritaires_recoivent_leurs_champs_complementaires(): void
    {
        (new TypeDocumentSeeder)->run();

        $this->assertDatabaseHas('type_documents', [
            'code' => 'ATTESTATION',
            'champs_diplome_actifs' => true,
            'epingle_secretariat' => false,
        ]);
        $this->assertDatabaseHas('type_documents', [
            'code' => 'PV_SOUTENANCE',
            'champs_soutenance_actifs' => true,
            'epingle_secretariat' => false,
        ]);
        $this->assertDatabaseHas('type_documents', [
            'code' => 'RELEVE_NOTES',
            'champ_semestre_actif' => true,
            'epingle_secretariat' => false,
        ]);
        $this->assertDatabaseHas('type_documents', [
            'code' => 'PV_DELIBERATION',
            'champs_diplome_actifs' => false,
            'champs_soutenance_actifs' => false,
            'champ_semestre_actif' => false,
            'epingle_secretariat' => false,
        ]);
    }

    /**
     * "Diplôme" (code historique, désactivé — voir plus haut) reçoit quand
     * même les champs complémentaires "Diplôme" : les documents déjà
     * classés dedans avant la refonte doivent continuer d'afficher
     * titulaire/numéro/mention/statut de retrait sur leur fiche. Pas
     * épinglé au menu Secrétariat en revanche (type désactivé, retrouvable
     * via la liste générale filtrée par type).
     */
    public function test_le_type_diplome_retire_garde_les_champs_diplome_mais_nest_pas_epingle(): void
    {
        (new TypeDocumentSeeder)->run();

        $this->assertDatabaseHas('type_documents', [
            'code' => 'DIPLOME',
            'actif' => false,
            'champs_diplome_actifs' => true,
            'epingle_secretariat' => false,
        ]);
    }

    /** Un type sans configuration particulière (ex. "Contrats") reste générique : aucun drapeau activé. */
    public function test_un_type_sans_configuration_particuliere_reste_generique(): void
    {
        (new TypeDocumentSeeder)->run();

        $this->assertDatabaseHas('type_documents', [
            'code' => 'CONTRAT',
            'champs_diplome_actifs' => false,
            'champs_soutenance_actifs' => false,
            'champ_semestre_actif' => false,
            'epingle_secretariat' => false,
        ]);
    }
}
