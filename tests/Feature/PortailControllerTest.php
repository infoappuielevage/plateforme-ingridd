<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * L'espace personnel des enseignants (App\Http\Controllers\Portail\
 * PortailController, préfixe `/mon-espace`) a été entièrement retiré —
 * demande explicite du client : "dans la gestion des enseignants,
 * j'aimerais que ça reste en interne au lieu qu'on ouvre un compte pour
 * eux, que ce soit les ressources humaines qui gèrent ces documents". Un
 * enseignant n'a donc plus AUCUN compte de connexion, ni créé
 * automatiquement ni lié à un compte existant (voir le docblock de
 * App\Models\Enseignant et la migration
 * 2026_10_31_000011_retirer_comptes_enseignants.php, qui a supprimé les
 * comptes qui existaient avant ce changement et retiré la colonne
 * `enseignants.user_id`) — c'est désormais toujours les Ressources humaines
 * qui déposent/retirent les pièces de son dossier, depuis l'écran de
 * gestion normal (voir App\Http\Controllers\EnseignantController).
 *
 * Retiré en même temps :
 * - tout le groupe de routes `portail.*` (préfixe `/mon-espace`, voir
 *   routes/web.php) ;
 * - le middleware App\Http\Middleware\RedirigerEnseignantVersPortail,
 *   retiré du groupe de routes `gestion.*` (devenu sans objet : aucun
 *   compte n'a plus jamais le rôle App\Models\User::ROLE_ENSEIGNANT).
 *
 * Fichiers devenus du code mort, qu'il est possible de supprimer du disque
 * sans risque (cette session n'a pas pu les supprimer elle-même) :
 * - app/Http/Controllers/Portail/PortailController.php
 * - app/Http/Middleware/RestreindrePortailAuxEnseignants.php
 * - app/Http/Middleware/RedirigerEnseignantVersPortail.php
 * - resources/views/layouts/portail.blade.php
 * - resources/views/portail/ (tout le dossier)
 */
class PortailControllerTest extends TestCase
{
    // Intentionnellement sans test : voir le docblock de la classe.
}
