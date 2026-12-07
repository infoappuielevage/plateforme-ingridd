<?php

namespace App\Console\Commands;

use App\Models\Parametre;
use App\Support\Sauvegardes\ServiceSauvegarde;
use Illuminate\Console\Command;

/**
 * Crée une sauvegarde (base, documents, ou complète) — reconstruite le
 * 07/12/2026 sur App\Support\Sauvegardes\ServiceSauvegarde (voir son
 * docblock pour tout ce qui a changé : export de la base en PHP sans
 * mysqldump, archive écrite directement à sa place, contrôle de l'espace
 * disque, trois types de sauvegarde, rétention par type).
 *
 * Planifiée dans routes/console.php : base selon
 * Parametre::doitSauvegarderAujourdhui() (quotidienne par défaut), documents
 * selon Parametre::doitSauvegarderDocumentsAujourdhui() (hebdomadaire par
 * défaut). Lançable à la main :
 *
 *   php artisan ingridd:sauvegarde                  (complète)
 *   php artisan ingridd:sauvegarde --type=base
 *   php artisan ingridd:sauvegarde --type=documents
 *
 * Partage le verrou de l'écran Sauvegardes (App\Support\Sauvegardes\
 * EtatOperation) : jamais deux sauvegardes/restaurations en même temps.
 */
class CreerSauvegarde extends Command
{
    protected $signature = 'ingridd:sauvegarde
        {--type=complete : base, documents ou complete}
        {--conserver= : Nombre de sauvegardes à conserver PAR TYPE (par défaut : Administration > Paramètres)}';

    protected $description = 'Crée une sauvegarde (base de données, documents, ou complète) et purge les plus anciennes au-delà du nombre à conserver';

    public function handle(ServiceSauvegarde $service): int
    {
        $type = (string) $this->option('type');

        if (! array_key_exists($type, ServiceSauvegarde::TYPES)) {
            $this->error("Type inconnu « {$type} » : utilisez base, documents ou complete.");

            return self::FAILURE;
        }

        try {
            $etat = $service->etat();
            $etat->demarrer('sauvegarde', 'Sauvegarde '.mb_strtolower(ServiceSauvegarde::TYPES[$type]['libelle']), 'Commande / planificateur');
        } catch (\Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $resultat = null;

        $succes = $service->executerEnArrierePlan($etat, function ($etat) use ($service, $type, &$resultat) {
            $resultat = $service->creer($type, $etat);

            $conserver = $this->option('conserver') !== null
                ? (int) $this->option('conserver')
                : (int) (Parametre::actuel()->retention_sauvegardes_nombre ?: 10);

            $service->purger($conserver);

            $message = "Sauvegarde créée : {$resultat['fichier']}.";

            foreach ($resultat['avertissements'] as $avertissement) {
                $message .= ' '.$avertissement;
            }

            return [$message, $resultat['fichier']];
        });

        $final = $etat->etat();

        if (! $succes) {
            $this->error('Échec de la sauvegarde : '.($final['message'] ?? 'erreur inconnue'));

            return self::FAILURE;
        }

        foreach ($resultat['avertissements'] ?? [] as $avertissement) {
            $this->warn($avertissement);
        }

        $this->info("Sauvegarde créée : {$resultat['fichier']}");

        return self::SUCCESS;
    }
}
