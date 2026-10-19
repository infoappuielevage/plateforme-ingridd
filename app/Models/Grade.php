<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Référentiel des grades académiques (ex. Assistant, Maître de
 * conférences...) — voir le docblock de la migration
 * 2026_10_30_000001_create_grades_table.php. Même pattern que Niveau/Filiere,
 * géré par App\Http\Controllers\ReferentielController.
 *
 * Pas de relation `documents()` (contrairement à Niveau/Filiere) : un grade
 * ne classe jamais de document, voir le docblock de la migration.
 */
class Grade extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'libelle',
        'ordre',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'ordre' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    public function enseignants(): HasMany
    {
        return $this->hasMany(Enseignant::class);
    }
}
