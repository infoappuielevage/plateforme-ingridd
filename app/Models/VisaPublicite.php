<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Visa de publicité — voir le docblock de la migration
 * 2026_11_02_000005_create_visas_publicite_table.php pour le contexte
 * complet. Structure volontairement minimale (année + fichier + observation,
 * EXACT MIROIR d'App\Models\EtatFinancier) : `document_id` vit directement
 * ici, voir App\Http\Controllers\VisaPubliciteController.
 */
class VisaPublicite extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'visas_publicite';

    protected $fillable = [
        'annee',
        'document_id',
        'observation',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'annee' => 'integer',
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
