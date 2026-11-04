<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une catégorie de congé (ex. "Congé annuel", "Congé maladie"...) — voir le
 * docblock de la migration 2026_11_10_000008_create_types_conges_table.php
 * pour le contexte complet. EXACT MIROIR d'App\Models\TypeDepense.
 */
class TypeConge extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    // Explicite par cohérence/prudence — voir App\Models\TypeDepense pour la
    // même précaution.
    protected $table = 'types_conges';

    protected $fillable = [
        'code',
        'libelle',
        'ordre',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'actif' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    public function conges(): HasMany
    {
        return $this->hasMany(Conge::class);
    }

    /**
     * Ajoute une ligne App\Models\Conge (vide) pour CETTE catégorie sur
     * CHAQUE année académique déjà existante — demande explicite du client,
     * même principe que App\Models\TypeDepense::synchroniserCasesRetroactives() :
     * une catégorie ajoutée (ou réactivée) après coup doit aussi profiter aux
     * années académiques déjà créées, pas seulement aux nouvelles. Ne retire
     * JAMAIS une ligne existante, même si la catégorie est désactivée
     * ensuite.
     *
     * Appelée par App\Http\Controllers\TypeCongeController::store()/
     * update()/restore() ET le pendant pour une NOUVELLE année académique est
     * synchroniserPourAnnee(), appelée depuis App\Models\AnneeAcademique::booted().
     */
    public function synchroniserCasesRetroactives(): void
    {
        if (! $this->actif) {
            return;
        }

        AnneeAcademique::query()->each(function (AnneeAcademique $annee) {
            $this->creerCongeSiAbsent($annee);
        });
    }

    /**
     * Pendant de synchroniserCasesRetroactives() ci-dessus, pour UNE SEULE
     * année académique (celle qui vient d'être créée) : ajoute une ligne
     * App\Models\Conge (vide) pour CHAQUE catégorie active — voir
     * App\Models\AnneeAcademique::booted().
     */
    public static function synchroniserPourAnnee(AnneeAcademique $anneeAcademique): void
    {
        self::query()->where('actif', true)->get()->each(
            fn (self $type) => $type->creerCongeSiAbsent($anneeAcademique)
        );
    }

    protected function creerCongeSiAbsent(AnneeAcademique $anneeAcademique): void
    {
        Conge::query()->firstOrCreate([
            'annee_academique_id' => $anneeAcademique->id,
            'type_conge_id' => $this->id,
        ]);
    }

    /**
     * Index de couleur (0 à 5) pour les onglets de
     * resources/views/gestion/conges/_onglets.blade.php (classes
     * .palette-tab-N, voir public/css/style.css) — EXACT MIROIR
     * d'App\Models\TypeDepense::paletteIndex() : ce référentiel est OUVERT
     * (une catégorie peut être ajoutée à tout moment depuis Administration >
     * Référentiels > Catégories de congés), impossible de réserver une
     * couleur dédiée à chacune à l'avance.
     */
    public function paletteIndex(): int
    {
        return crc32($this->libelle) % 6;
    }
}
