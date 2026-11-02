<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un courrier envoyé — EXACT MIROIR d'App\Models\CourrierArrivee (voir son
 * docblock, y compris pour le fichier joint optionnel `document_id`) ; voir
 * le docblock de la migration 2026_11_03_000003_create_courriers_depart_table.php
 * pour `numero_ordre` (unique par année).
 */
class CourrierDepart extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'courriers_depart';

    protected $fillable = [
        'annee',
        'numero_ordre',
        'date_depart',
        'destinataire',
        'objet',
        'observation',
        'document_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'annee' => 'integer',
            'date_depart' => 'date',
            'deleted_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function estRempli(): bool
    {
        return $this->document_id !== null;
    }
}
