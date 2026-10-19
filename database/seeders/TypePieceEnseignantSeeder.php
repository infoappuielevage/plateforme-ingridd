<?php

namespace Database\Seeders;

use App\Models\TypePieceEnseignant;
use Illuminate\Database\Seeder;

/**
 * Liste de départ des pièces attendues dans un dossier "Enseignant" —
 * MIROIR volontaire de TypePiecePersonnelSeeder (voir son docblock), même
 * six pièces citées par le client — rien n'indique qu'un enseignant en
 * aurait besoin de différentes, et garder exactement la même liste de
 * départ évite toute confusion ; librement différenciée ensuite depuis
 * Référentiels > Types de pièces (enseignant) si besoin.
 */
class TypePieceEnseignantSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1],
            ['code' => 'ACTE_NAISSANCE', 'libelle' => 'Acte de naissance', 'ordre' => 2],
            // Libellé précisé (demande explicite du client, "au niveau du
            // diplôme que l'enseignant doit importer, c'est le dernier
            // diplôme") : une seule case par dossier (voir le mécanisme de
            // "case" partagé avec les autres pièces du dossier enseignant,
            // App\Models\EnseignantFichier) — toujours le DERNIER diplôme
            // obtenu, jamais un historique de plusieurs diplômes.
            ['code' => 'DIPLOME', 'libelle' => 'Diplôme (le plus récent obtenu)', 'ordre' => 3],
            ['code' => 'NUMERO_CNSS', 'libelle' => 'Numéro CNSS', 'ordre' => 4],
            ['code' => 'CV', 'libelle' => 'CV', 'ordre' => 5],
            ['code' => 'CONTRAT', 'libelle' => 'Contrat de travail', 'ordre' => 6],
        ];

        foreach ($types as $type) {
            $modele = TypePieceEnseignant::query()->updateOrCreate(['code' => $type['code']], $type);
            $modele->synchroniserCasesRetroactives();
        }
    }
}
