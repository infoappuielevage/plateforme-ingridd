<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un conseil scientifique OU un conseil d'établissement (colonne `type`,
 * voir TYPE_*) — voir le docblock de la migration
 * 2026_10_30_000006_create_conseils_table.php pour le contexte complet.
 * MIROIR de App\Models\Reunion, sans `sous_type_document_id` (pas de "type
 * de conseil" à préciser).
 */
class Conseil extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    public const TYPE_SCIENTIFIQUE = 'scientifique';

    public const TYPE_ETABLISSEMENT = 'etablissement';

    protected $table = 'conseils';

    protected $fillable = [
        'type',
        'annee_academique_id',
        'date_conseil',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date_conseil' => 'date',
            'deleted_at' => 'datetime',
        ];
    }

    public function anneeAcademique(): BelongsTo
    {
        return $this->belongsTo(AnneeAcademique::class);
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fichiers(): HasMany
    {
        return $this->hasMany(ConseilFichier::class);
    }

    /** Limite la requête aux conseils d'UN SEUL type (voir App\Http\Controllers\ConseilController::DEFINITIONS). */
    public function scopeDuType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /** "Conseil scientifique" ou "Conseil d'établissement" — pour l'affichage (titre de page, export Excel...). */
    public function libelleType(): string
    {
        return $this->type === self::TYPE_SCIENTIFIQUE ? 'Conseil scientifique' : "Conseil d'établissement";
    }
}
