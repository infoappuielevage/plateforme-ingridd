<?php

namespace App\Console\Commands;

use App\Support\Sauvegardes\ServiceSauvegarde;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Restauration en ligne de commande (08/12/2026) — pour le cas où la base
 * est perdue ou hors d'usage et où l'écran Sauvegardes n'est donc plus
 * accessible (il faut une base pour se connecter).
 *
 *   php artisan ingridd:restaurer                 → choisit dans la liste
 *   php artisan ingridd:restaurer --derniere      → la plus récente contenant une base
 *   php artisan ingridd:restaurer NOM.zip --documents   → base + documents
 *
 * Préalable : la base vide doit exister (même nom que DB_DATABASE dans
 * .env). Si elle contient encore des tables, une sauvegarde de sécurité de
 * l'état actuel est faite d'abord (comme depuis l'écran).
 */
class RestaurerSauvegarde extends Command
{
    protected $signature = 'ingridd:restaurer
        {fichier? : nom du fichier .zip dans storage/app/sauvegardes}
        {--derniere : prendre la sauvegarde la plus récente qui contient la base}
        {--documents : restaurer aussi les documents (si la sauvegarde en contient)}
        {--force : ne pas demander de confirmation}';

    protected $description = 'Restaure une sauvegarde (base de données, et documents sur demande) — utilisable même si la base est perdue';

    public function handle(ServiceSauvegarde $service): int
    {
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $exception) {
            $this->error('Connexion à la base impossible : '.$exception->getMessage());
            $this->line('Créez d\'abord la base vide « '.DB::connection()->getDatabaseName().' » (phpMyAdmin > Nouvelle base, interclassement utf8mb4_unicode_ci), puis relancez.');

            return self::FAILURE;
        }

        $avecBase = collect($service->lister())
            ->filter(fn ($s) => in_array($s['type'] ?? null, ['base', 'complete'], true))
            ->values();

        $nom = $this->argument('fichier');

        if (! $nom && $this->option('derniere')) {
            $nom = $avecBase->first()['nom'] ?? null;
        }

        if (! $nom) {
            if ($avecBase->isEmpty()) {
                $this->error('Aucune sauvegarde contenant une base dans '.$service->dossier().'.');

                return self::FAILURE;
            }

            $nom = $this->choice(
                'Quelle sauvegarde restaurer ? (la plus récente en premier)',
                $avecBase->map(fn ($s) => $s['nom'])->all(),
                0
            );
        }

        $baseVide = Schema::getTables() === [];
        $this->info("Sauvegarde : {$nom}");
        $this->line($baseVide
            ? 'La base actuelle est vide : pas de sauvegarde de sécurité nécessaire.'
            : 'La base actuelle contient des tables : elle sera d\'abord sauvegardée (sauvegarde « securite »), puis REMPLACÉE.');

        if (! $this->option('force') && ! $this->confirm('Restaurer cette sauvegarde maintenant ?', true)) {
            $this->line('Annulé.');

            return self::SUCCESS;
        }

        try {
            $compteRendu = $service->restaurer($nom, true, (bool) $this->option('documents'), null, ! $baseVide);
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($compteRendu as $ligne) {
            $this->line('  • '.$ligne);
        }
        $this->info('Restauration terminée. Vous pouvez vous reconnecter avec les comptes de la sauvegarde.');

        return self::SUCCESS;
    }
}
