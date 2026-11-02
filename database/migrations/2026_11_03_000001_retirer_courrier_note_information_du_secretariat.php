<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retire COURRIER et NOTE_INFORMATION du menu "Secrétariat" — demande
 * explicite du client ("pour la gestion des courriers je ne veut pas que sa
 * soit relier au document de meme que pour les notes d'information") : ces
 * deux volets avaient été activés par
 * 2026_10_31_000013_activer_courrier_note_information.php comme de simples
 * types de App\Models\Document épinglés au Secrétariat (voir le docblock de
 * cette migration) — ils reçoivent maintenant chacun un véritable écran dédié
 * (App\Models\CourrierArrivee/CourrierDepart/NoteInformation, SANS aucun lien
 * vers App\Models\Document), EXACT MIROIR du chemin déjà suivi par
 * PV_SOUTENANCE/RELEVE_NOTES/PV_DELIBERATION (voir le docblock de
 * database/seeders/TypeDocumentSeeder.php, section CONFIGURATION).
 *
 * `actif` n'est PAS touché ici : ces deux types restent utilisables comme
 * type générique depuis l'écran "Documents" si quelqu'un veut un jour y
 * classer un courrier/une note isolée en dehors du nouveau registre structuré
 * (COURRIER est d'ailleurs réutilisé pour "Correspondance et lettre de
 * partenariat", voir le docblock de TypeDocumentSeeder) — seul le RACCOURCI
 * "Secrétariat" (qui servait jusqu'ici de SEULE interface de gestion) est
 * retiré. Réversible via `down()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('type_documents')
            ->whereIn('code', ['COURRIER', 'NOTE_INFORMATION'])
            ->update(['epingle_secretariat' => false]);
    }

    public function down(): void
    {
        DB::table('type_documents')
            ->whereIn('code', ['COURRIER', 'NOTE_INFORMATION'])
            ->update(['epingle_secretariat' => true]);
    }
};
