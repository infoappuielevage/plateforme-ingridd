<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Le self-service "Mon dossier" (App\Http\Controllers\
 * MonDossierPersonnelController) a été entièrement retiré (demande
 * explicite du client : "retirer Mon dossier : les RH gèrent tout" — un
 * membre du personnel ne dépose/retire plus lui-même les pièces de son
 * propre dossier, c'est désormais toujours fait depuis l'écran de gestion
 * normal, voir App\Http\Controllers\PersonnelController). Retiré :
 * - la route `gestion.mon-dossier-personnel.*` (voir routes/web.php) ;
 * - le lien "Mon dossier" et sa carte sur le tableau de bord (voir
 *   resources/views/layouts/gestion.blade.php/gestion/dashboard.blade.php
 *   et App\Http\Controllers\DashboardController::index()).
 *
 * Fichiers devenus du code mort, qu'il est possible de supprimer du disque
 * sans risque (cette session n'a pas pu les supprimer elle-même) :
 * - app/Http/Controllers/MonDossierPersonnelController.php
 * - resources/views/gestion/mon-dossier-personnel/ (tout le dossier)
 *
 * Les accès de Personnel pour d'AUTRES fonctions (secrétariat, comptabilité...)
 * restent, eux, entièrement inchangés — seul ce self-service est retiré.
 */
class MonDossierPersonnelControllerTest extends TestCase
{
    // Intentionnellement sans test : voir le docblock de la classe.
}
