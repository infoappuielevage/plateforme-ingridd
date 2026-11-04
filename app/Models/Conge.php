<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un congé = une catégorie (App\Models\TypeConge) × une année académique,
 * avec ses deux cases fixes (autorisation + reprise) — voir le docblock de
 * la migration 2026_11_10_000009_create_conges_table.php. EXACT MIROIR
 * d'App\Models\Depense.
 *
 * Une ligne est créée AUTOMATIQUEMENT (jamais par un formulaire "Nouveau
 * congé") — voir TypeConge::synchroniserCasesRetroactives()/
 * synchroniserPourAnnee() et App\Models\AnneeAcademique::booted().
 */
class Conge extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'conges';

    protected $fillable = [
        'annee_academique_id',
        'type_conge_id',
        'autorisation_document_id',
        'reprise_document_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'deleted_at' => 'datetime',
        ];
    }

    public function anneeAcademique(): BelongsTo
    {
        return $this->belongsTo(AnneeAcademique::class);
    }

    public function typeConge(): BelongsTo
    {
        return $this->belongsTo(TypeConge::class);
    }

    public function autorisationDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'autorisation_document_id');
    }

    public function repriseDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'reprise_document_id');
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function autorisationRemplie(): bool
    {
        return $this->autorisation_document_id !== null;
    }

    public function repriseRemplie(): bool
    {
        return $this->reprise_document_id !== null;
    }
}
