<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Garde-fou (07/12/2026, vérification complète des corbeilles) : tout
 * élément qu'on peut mettre à la corbeille doit apparaître dans la vue
 * d'ensemble Système > Corbeilles (App\Support\CorbeillesGlobales) et, si son
 * écran sait purger, dans la purge automatique (App\Console\Commands\
 * PurgerCorbeilles). Ce test échoue dès qu'un futur module l'oublie.
 *
 * Lecture du code source (pas de base de données) : rapide et sans
 * dépendance.
 */
class CorbeillesCompletesTest extends TestCase
{
    /**
     * Modèles « SoftDeletes » volontairement absents de la vue d'ensemble,
     * avec la raison. En ajouter un ici doit rester une décision consciente.
     */
    protected const EXCEPTIONS = [
        // Cases de fichiers : suivent leur fiche parente (mise à la corbeille avec elle).
        'ConseilFichier', 'ContratFichier', 'EtudiantFichier', 'ListeFinanceEtudiantFichier',
        'PersonnelFichier', 'PvSoutenanceFichier', 'RecetteScolariteFichier', 'ReunionFichier',
        'SessionDeliberationFichier', 'SessionReleveFichier',
        // Lignes générées automatiquement, jamais mises à la corbeille depuis un écran.
        'Depense', 'Conge', 'ListeEtudiant', 'StatistiqueIngridd', 'EtudiantInscription',
        // Ancien module remplacé par BilanCoursSoir (table renommée), plus routé.
        'BilanCoursLigne',
    ];

    protected function racine(): string
    {
        return dirname(__DIR__, 2);
    }

    public function test_chaque_modele_a_corbeille_figure_dans_la_vue_densemble(): void
    {
        $source = (string) file_get_contents($this->racine().'/app/Support/CorbeillesGlobales.php');
        $oublies = [];

        foreach (glob($this->racine().'/app/Models/*.php') as $fichier) {
            $modele = basename($fichier, '.php');

            if (! str_contains((string) file_get_contents($fichier), 'SoftDeletes') || in_array($modele, self::EXCEPTIONS, true)) {
                continue;
            }

            if (! str_contains($source, $modele.'::onlyTrashed()')) {
                $oublies[] = $modele;
            }
        }

        $this->assertSame([], $oublies, 'Absents de Système > Corbeilles (App\Support\CorbeillesGlobales) : '.implode(', ', $oublies));
    }

    public function test_chaque_ecran_qui_sait_purger_est_branche_sur_la_purge_automatique(): void
    {
        $corbeilles = (string) file_get_contents($this->racine().'/app/Support/CorbeillesGlobales.php');
        $purge = (string) file_get_contents($this->racine().'/app/Console/Commands/PurgerCorbeilles.php');

        preg_match_all('/use App\\\\Http\\\\Controllers\\\\(\w+);/', $corbeilles, $correspondances);
        $oublies = [];

        foreach ($correspondances[1] as $controleur) {
            $chemin = $this->racine().'/app/Http/Controllers/'.$controleur.'.php';

            if (is_file($chemin) && str_contains((string) file_get_contents($chemin), 'function purgerAnciennes') && ! str_contains($purge, $controleur.'::class')) {
                $oublies[] = $controleur;
            }
        }

        $this->assertSame([], $oublies, 'Non branchés sur la purge automatique (PurgerCorbeilles) : '.implode(', ', $oublies));
    }
}
