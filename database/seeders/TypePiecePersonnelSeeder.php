<?php

namespace Database\Seeders;

use App\Models\TypePiecePersonnel;
use Illuminate\Database\Seeder;

/**
 * Liste de départ des pièces attendues dans un dossier "Personnel" —
 * demande explicite du client, qui a cité lui-même ces six pièces ("cnib,
 * diplôme, acte de naissance, numéro cnss, CV, son contrat"). Librement
 * complétée ensuite depuis Référentiels > Types de pièces (personnel), même
 * principe que TypePieceEtudiantSeeder (voir son docblock) — `code` sert de
 * clé stable, `updateOrCreate()` ne duplique donc jamais au rejeu.
 *
 * Appelle ensuite TypePiecePersonnel::synchroniserCasesRetroactives() pour
 * chaque type, pour que ce seeder profite aussi aux fiches Personnel déjà
 * créées (même raisonnement que TypePieceEtudiantSeeder).
 */
class TypePiecePersonnelSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1],
            ['code' => 'ACTE_NAISSANCE', 'libelle' => 'Acte de naissance', 'ordre' => 2],
            ['code' => 'DIPLOME', 'libelle' => 'Diplôme', 'ordre' => 3],
            ['code' => 'NUMERO_CNSS', 'libelle' => 'Numéro CNSS', 'ordre' => 4],
            ['code' => 'CV', 'libelle' => 'CV', 'ordre' => 5],
            ['code' => 'CONTRAT', 'libelle' => 'Contrat de travail', 'ordre' => 6],
        ];

        foreach ($types as $type) {
            $modele = TypePiecePersonnel::query()->updateOrCreate(['code' => $type['code']], $type);
            $modele->synchroniserCasesRetroactives();
        }
    }
}
