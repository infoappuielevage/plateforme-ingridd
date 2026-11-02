<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un courrier reçu — voir le docblock de la migration
 * 2026_11_03_000002_create_courriers_arrivee_table.php. Fichier joint
 * OPTIONNEL (`document_id`) — demande explicite du client, qui est revenu
 * sur le choix initial "sans document" : voir le docblock de
 * 2026_11_04_000001_add_document_id_to_courriers_arrivee_table.php.
 */
class CourrierArrivee extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'courriers_arrivee';

    protected $fillable = [
        'annee',
        'date_arrivee',
        'date_correspondance',
        'numero_correspondance',
        'expediteur',
        'objet',
        'service_destination',
        'document_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'annee' => 'integer',
            'date_arrivee' => 'date',
            'date_correspondance' => 'date',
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
