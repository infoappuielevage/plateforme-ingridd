<?php

namespace Tests\Unit;

use App\Models\Enseignant;
use App\Models\Grade;
use Tests\TestCase;

/**
 * App\Models\Enseignant — tests unitaires purs (sans accès base de données,
 * comme tests/Unit/EtudiantTest.php) pour modulesEnseignablesListe(),
 * emailsSecondairesListe(), contactsSecondairesListe(), gradeLibelle() et
 * nettoyerListeTextuelle().
 *
 * `modules_enseignables`/`emails_secondaires`/`contacts_secondaires` sont
 * désormais des colonnes JSON (voir les migrations
 * 2026_10_30_000003_add_contacts_multiples_to_enseignants_table.php et
 * 2026_10_30_000004_convertir_modules_enseignables_en_json_sur_enseignants.php),
 * castées en tableau PHP — modulesEnseignablesListe() n'a donc plus à
 * découper une chaîne comma/retour-à-la-ligne (ancien comportement,
 * remplacé par nettoyerListeTextuelle() côté contrôleur avant écriture).
 */
class EnseignantTest extends TestCase
{
    public function test_modules_enseignables_liste_est_vide_sans_valeur_renseignee(): void
    {
        $enseignant = new Enseignant(['modules_enseignables' => null]);

        $this->assertSame([], $enseignant->modulesEnseignablesListe());
    }

    public function test_modules_enseignables_liste_renvoie_le_tableau_tel_quel(): void
    {
        $enseignant = new Enseignant(['modules_enseignables' => ['Algorithmique', 'Bases de données', 'Analyse']]);

        $this->assertSame(['Algorithmique', 'Bases de données', 'Analyse'], $enseignant->modulesEnseignablesListe());
    }

    public function test_emails_secondaires_liste_est_vide_sans_valeur_renseignee(): void
    {
        $enseignant = new Enseignant(['emails_secondaires' => null]);

        $this->assertSame([], $enseignant->emailsSecondairesListe());
    }

    public function test_emails_secondaires_liste_renvoie_le_tableau_tel_quel(): void
    {
        $enseignant = new Enseignant(['emails_secondaires' => ['a@exemple.com', 'b@exemple.com']]);

        $this->assertSame(['a@exemple.com', 'b@exemple.com'], $enseignant->emailsSecondairesListe());
    }

    public function test_contacts_secondaires_liste_est_vide_sans_valeur_renseignee(): void
    {
        $enseignant = new Enseignant(['contacts_secondaires' => null]);

        $this->assertSame([], $enseignant->contactsSecondairesListe());
    }

    public function test_contacts_secondaires_liste_renvoie_le_tableau_tel_quel(): void
    {
        $enseignant = new Enseignant(['contacts_secondaires' => ['70000000', '71111111']]);

        $this->assertSame(['70000000', '71111111'], $enseignant->contactsSecondairesListe());
    }

    public function test_grade_libelle_est_nul_sans_grade_associe(): void
    {
        $enseignant = new Enseignant(['grade_id' => null]);

        $this->assertNull($enseignant->gradeLibelle());
    }

    public function test_grade_libelle_reprend_le_libelle_du_grade_associe(): void
    {
        $enseignant = new Enseignant();
        $enseignant->setRelation('grade', new Grade(['libelle' => 'Maître de conférences']));

        $this->assertSame('Maître de conférences', $enseignant->gradeLibelle());
    }

    /**
     * nettoyerListeTextuelle() — utilisé par EnseignantController::
     * validerIdentite() et PortailController::profilMettreAJour() pour
     * nettoyer les listes répétées (voir resources/views/components/
     * repeteur-texte.blade.php) avant écriture en JSON : trim, retire les
     * lignes vides, ré-indexe à partir de 0.
     */
    public function test_nettoyer_liste_textuelle_retire_les_espaces_et_les_entrees_vides(): void
    {
        $this->assertSame(
            ['Algorithmique', 'Analyse'],
            Enseignant::nettoyerListeTextuelle(['  Algorithmique  ', '', '  ', 'Analyse  '])
        );
    }

    public function test_nettoyer_liste_textuelle_est_vide_sans_valeur(): void
    {
        $this->assertSame([], Enseignant::nettoyerListeTextuelle(null));
        $this->assertSame([], Enseignant::nettoyerListeTextuelle([]));
    }
}
