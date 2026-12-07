<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un relevé bancaire — voir le docblock de la migration
 * 2026_12_07_000001_create_releves_bancaires_et_impots_documents_tables.php.
 * Par année CIVILE, plusieurs relevés possibles la même année ; `mois`
 * (1 à 12, facultatif) précise la période couverte.
 */
class ReleveBancaire extends Model
{
    use Auditable, SoftDeletes;

    protected $table = 'releves_bancaires';

    public const MOIS = [
        1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
        5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
        9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre',
    ];

    protected $fillable = [
        'annee',
        'mois',
        'document_id',
        'observation',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'annee' => 'integer',
            'mois' => 'integer',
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

    /** Ex. "Mars 2025", ou "2025" si le mois n'est pas renseigné. */
    public function periodeLibelle(): string
    {
        return trim((self::MOIS[$this->mois] ?? '').' '.$this->annee);
    }
}
