<?php

namespace Tests\Unit;

use App\Models\AnneeAcademique;
use App\Models\CanevasMemoire;
use App\Models\Document;
use App\Models\Filiere;
use App\Models\Niveau;
use App\Models\Programme;
use App\Models\ProgrammeModule;
use App\Models\RapportIngridd;
use App\Models\StatistiqueIngridd;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests unitaires des modèles "Document INGRIDD" (voir le docblock de
 * App\Http\Controllers\StatistiqueIngriddController pour le contexte
 * général) — les méthodes d'aide (estRemplie()/curriculumDepose()/
 * syllabusDepose()/libelleAffiche()/synchroniserPourAnnee()/actuel()),
 * indépendamment des contrôleurs déjà couverts par les tests Feature.
 */
class DocumentIngriddTest extends TestCase
{
    use RefreshDatabase;

    public function test_statistique_ingridd_est_remplie(): void
    {
        $annee = AnneeAcademique::factory()->create();
        $statistique = StatistiqueIngridd::query()->where('annee_academique_id', $annee->id)->firstOrFail();

        $this->assertFalse($statistique->estRemplie());

        $statistique->update(['document_id' => Document::factory()->create()->id]);
        $this->assertTrue($statistique->fresh()->estRemplie());
    }

    /** synchroniserPourAnnee() est idempotente — un second appel ne crée pas de doublon. */
    public function test_statistique_ingridd_synchroniser_pour_annee_est_idempotente(): void
    {
        $annee = AnneeAcademique::factory()->create();

        StatistiqueIngridd::synchroniserPourAnnee($annee);
        StatistiqueIngridd::synchroniserPourAnnee($annee);

        $this->assertSame(1, StatistiqueIngridd::query()->where('annee_academique_id', $annee->id)->count());
    }

    public function test_rapport_ingridd_synchroniser_pour_annee_est_idempotente(): void
    {
        $annee = AnneeAcademique::factory()->create();

        RapportIngridd::synchroniserPourAnnee($annee);
        RapportIngridd::synchroniserPourAnnee($annee);

        $this->assertSame(1, RapportIngridd::query()->where('annee_academique_id', $annee->id)->count());
    }

    /** CanevasMemoire::actuel() crée la ligne unique id=1 au premier appel, puis la réutilise. */
    public function test_canevas_memoire_actuel_cree_puis_reutilise_la_ligne_unique(): void
    {
        $premier = CanevasMemoire::actuel();
        $second = CanevasMemoire::actuel();

        $this->assertSame(1, $premier->id);
        $this->assertSame($premier->id, $second->id);
        $this->assertSame(1, CanevasMemoire::query()->count());
    }

    public function test_programme_libelle_affiche_personnalise_prime_sur_niveau_filiere(): void
    {
        $niveau = Niveau::factory()->create(['libelle' => 'Licence 1']);
        $filiere = Filiere::factory()->create(['libelle' => 'EGEO']);
        $programme = Programme::factory()->create([
            'niveau_id' => $niveau->id,
            'filiere_id' => $filiere->id,
            'libelle' => 'Parcours spécial',
        ]);

        $this->assertSame('Parcours spécial', $programme->libelleAffiche());
    }

    public function test_programme_curriculum_depose(): void
    {
        $programme = Programme::factory()->create(['curriculum_document_id' => null]);
        $this->assertFalse($programme->curriculumDepose());

        $programme->update(['curriculum_document_id' => Document::factory()->create()->id]);
        $this->assertTrue($programme->fresh()->curriculumDepose());
    }

    public function test_programme_module_syllabus_depose(): void
    {
        $module = ProgrammeModule::factory()->create(['syllabus_document_id' => null]);
        $this->assertFalse($module->syllabusDepose());

        $module->update(['syllabus_document_id' => Document::factory()->create()->id]);
        $this->assertTrue($module->fresh()->syllabusDepose());
    }

    /** Unicité (niveau_id, filiere_id) au niveau base — garde-fou SQL en plus de la validation applicative. */
    public function test_unicite_niveau_filiere_est_imposee_en_base(): void
    {
        $programme = Programme::factory()->create();

        $this->expectException(\Illuminate\Database\QueryException::class);

        Programme::query()->create([
            'niveau_id' => $programme->niveau_id,
            'filiere_id' => $programme->filiere_id,
            'ordre' => 0,
            'actif' => true,
        ]);
    }
}
