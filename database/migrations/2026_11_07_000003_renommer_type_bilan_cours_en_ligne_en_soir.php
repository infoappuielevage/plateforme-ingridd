<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Renomme le code/libellé TypeDocument BILAN_COURS_LIGNE → BILAN_COURS_SOIR
 * ("Bilan des cours en ligne" → "Bilan des cours du soir") — voir le
 * docblock de 2026_11_07_000002_renommer_et_restructurer_bilans_cours_soir.php
 * pour le contexte complet (demande explicite du client).
 *
 * Une simple mise à jour de la ligne existante (pas un
 * updateOrCreate/nouveau code) : le code garde son `id`, donc tout document
 * déjà déposé sous BILAN_COURS_LIGNE reste rattaché au même type, seul son
 * code/libellé changent. database/seeders/TypeDocumentSeeder.php est mis à
 * jour en parallèle (même principe que les autres renommages de ce
 * fichier) : son `$types`/`CODES_ACTIFS_PAR_DEFAUT` utilisent désormais
 * directement BILAN_COURS_SOIR, cette migration gère donc uniquement la
 * transition sur une base déjà en service.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('type_documents')->where('code', 'BILAN_COURS_LIGNE')->update([
            'code' => 'BILAN_COURS_SOIR',
            'libelle' => 'Bilan des cours du soir',
        ]);
    }

    public function down(): void
    {
        DB::table('type_documents')->where('code', 'BILAN_COURS_SOIR')->update([
            'code' => 'BILAN_COURS_LIGNE',
            'libelle' => 'Bilan des cours en ligne',
        ]);
    }
};
