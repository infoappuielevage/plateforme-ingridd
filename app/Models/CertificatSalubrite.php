<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Certificat de salubrité — voir le docblock de la migration
 * 2026_11_02_000004_create_certificats_salubrite_table.php pour le contexte
 * complet. Structure volontairement minimale (année + fichier + observation,
 * EXACT MIROIR d'App\Models\EtatFinancier) : `document_id` vit directement
 * ici, voir App\Http\Controllers\CertificatSalubriteController.
 */
class CertificatSalubrite extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'certificats_salubrite';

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
