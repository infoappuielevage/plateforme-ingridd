<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Verrouille immédiatement l'écran Attestations — demande explicite du
 * client ("Verouiller la partie attestation pour le moment"), via le
 * mécanisme générique ajouté par
 * 2026_11_16_000001_add_menus_verrouilles_to_parametres_table.php (voir
 * App\Support\VerrouillageMenu). Une MIGRATION plutôt qu'une simple valeur
 * par défaut dans App\Models\Parametre::VALEURS_PAR_DEFAUT : ce tableau ne
 * s'applique qu'à une toute première installation (voir le docblock de la
 * classe) — sur la base déjà en service, la ligne `parametres` existe
 * déjà, elle ne serait jamais recréée avec cette valeur par défaut.
 * Déverrouillable à tout moment depuis Administration > Paramètres >
 * Verrouillage des menus, sans avoir besoin de revenir sur cette
 * migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->modifierListe(function (array $cles) {
            if (! in_array('attestations', $cles, true)) {
                $cles[] = 'attestations';
            }

            return $cles;
        });
    }

    public function down(): void
    {
        $this->modifierListe(fn (array $cles) => array_values(array_diff($cles, ['attestations'])));
    }

    /** @param callable(array<int, string>): array<int, string> $transformation */
    protected function modifierListe(callable $transformation): void
    {
        $ligne = DB::table('parametres')->where('id', 1)->first();

        if (! $ligne) {
            return;
        }

        $clesActuelles = $ligne->menus_verrouilles ? json_decode($ligne->menus_verrouilles, true) : [];

        DB::table('parametres')->where('id', 1)->update([
            'menus_verrouilles' => json_encode(array_values($transformation($clesActuelles ?? []))),
        ]);
    }
};
