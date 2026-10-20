<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une pièce du "Dossier INGRIDD" — voir le docblock de la migration
 * 2026_10_31_000001_create_dossier_ingridd_pieces_table.php pour le contexte
 * complet (notamment pourquoi une seule table, `document_id` directement
 * ici, plutôt qu'un référentiel + une table de cases séparée).
 */
class DossierIngriddPiece extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'dossier_ingridd_pieces';

    protected $fillable = [
        'libelle',
        'ordre',
        'actif',
        'document_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'actif' => 'boolean',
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

    public function estRemplie(): bool
    {
        return $this->document_id !== null;
    }
}
