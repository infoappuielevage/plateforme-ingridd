<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Purge de l'historique
|--------------------------------------------------------------------------
|
| Pour éviter une table `audit_logs` qui grossit indéfiniment — durée de
| rétention réglable dans Administration > Paramètres (voir
| App\Models\Parametre::retention_audit_jours).
*/
Schedule::command('model:prune', ['--model' => [\App\Models\AuditLog::class]])->daily();

/*
|--------------------------------------------------------------------------
| Sauvegarde automatique
|--------------------------------------------------------------------------
|
| Voir App\Console\Commands\CreerSauvegarde et App\Filament\Pages\Sauvegardes
| (Administration > Sauvegardes, pour créer/télécharger/supprimer
| manuellement). Le nombre de sauvegardes conservées ET la fréquence
| (quotidienne/hebdomadaire/mensuelle/annuelle) sont réglables dans
| Administration > Paramètres — voir Parametre::doitSauvegarderAujourdhui() : la planification
| Laravel elle-même reste quotidienne (elle ne peut pas changer de fréquence
| dynamiquement sans redéployer), c'est ce ->when() qui décide si le jour
| convient à la fréquence choisie.
|
| ⚠️ Cette planification ne s'exécute que si le planificateur Laravel
| tourne réellement sur le serveur (`php artisan schedule:work` en
| développement, ou une tâche cron/planificateur de tâches appelant
| `php artisan schedule:run` chaque minute en production — voir la
| documentation Laravel "Task Scheduling").
*/
//
// Refonte du 07/12/2026 : deux rythmes séparés, pour ne pas recopier tous
// les documents chaque jour (lourd, risque de dépasser les limites de
// l'hébergeur) — la BASE (légère) selon frequence_sauvegarde_auto
// (quotidienne par défaut), les DOCUMENTS selon
// frequence_sauvegarde_documents (hebdomadaire par défaut). À des heures
// différentes, la nuit, pour ne jamais se chevaucher ni gêner les
// utilisateurs.
Schedule::command('ingridd:sauvegarde', ['--type' => 'base'])
    ->dailyAt('01:00')
    ->when(fn () => \App\Models\Parametre::actuel()->doitSauvegarderAujourdhui());

Schedule::command('ingridd:sauvegarde', ['--type' => 'documents'])
    ->dailyAt('02:00')
    ->when(fn () => \App\Models\Parametre::actuel()->doitSauvegarderDocumentsAujourdhui());

/*
|--------------------------------------------------------------------------
| Battement du planificateur
|--------------------------------------------------------------------------
|
| Voir App\Support\Sauvegardes\Planificateur : prouve que la tâche cron
| tourne réellement (affiché dans Administration > Sauvegardes, avec les
| instructions cPanel si ce n'est pas le cas).
*/
Schedule::call(fn () => \App\Support\Sauvegardes\Planificateur::battement())
    ->everyMinute()
    ->name('battement-planificateur');

/*
|--------------------------------------------------------------------------
| Alertes sauvegarde / espace disque
|--------------------------------------------------------------------------
|
| Voir App\Console\Commands\VerifierAlertes — pousse en notification (cloche,
| voir layouts/gestion.blade.php) les mêmes alertes déjà visibles sur le
| tableau de bord de l'administrateur, pour ne pas dépendre d'y penser.
*/
Schedule::command('ingridd:verifier-alertes')->daily();

/*
|--------------------------------------------------------------------------
| Purge automatique de la corbeille
|--------------------------------------------------------------------------
|
| Voir App\Console\Commands\PurgerCorbeilles — supprime définitivement les
| éléments de la corbeille (tous écrans confondus) plus anciens que le
| nombre de jours réglé dans Administration > Paramètres > Corbeilles (voir
| App\Models\Parametre::$purge_corbeille_jours). DÉSACTIVÉE PAR DÉFAUT
| (réglage vide) : le ->when() ci-dessous évite même de lancer la commande
| tant que l'administrateur n'a pas explicitement renseigné un nombre de
| jours — même principe que ->when(doitSauvegarderAujourdhui()) ci-dessus,
| mais ici pour ne jamais déclencher une suppression définitive par défaut
| plutôt que pour choisir une fréquence.
*/
Schedule::command('ingridd:purger-corbeilles')
    ->daily()
    ->when(fn () => \App\Models\Parametre::actuel()->purge_corbeille_jours !== null);
