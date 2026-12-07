<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un document du "Dossier impôts" — attestation OU correspondance (colonne
 * `type`), voir le docblock de la migration
 * 2026_12_07_000001_create_releves_bancaires_et_impots_documents_tables.php.
 * Par année CIVILE, plusieurs documents possibles la même année.
 */
class ImpotDocument extends Model
{
    use Auditable, SoftDeletes;

    protected $table = 'impots_documents';

    public const TYPE_ATTESTATION = 'attestation';

    public const TYPE_CORRESPONDANCE = 'correspondance';

    /**
     * Segment d'URL (gestion/impots/{volet}) => définition du volet.
     *
     * @var array<string, array{type: string, singulier: string, pluriel: string, code_document: string, icone: string}>
     */
    public const VOLETS = [
        'attestations' => [
            'type' => self::TYPE_ATTESTATION,
            'singulier' => 'attestation',
            'pluriel' => 'Attestations',
            'code_document' => 'IMPOT_ATTESTATION',
            'icone' => 'bi-patch-check',
        ],
        'correspondances' => [
            'type' => self::TYPE_CORRESPONDANCE,
            'singulier' => 'correspondance',
            'pluriel' => 'Correspondances',
            'code_document' => 'IMPOT_CORRESPONDANCE',
            'icone' => 'bi-envelope-paper',
        ],
    ];

    protected $fillable = [
        'type',
        'annee',
        'date_document',
        'document_id',
        'observation',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'annee' => 'integer',
            'date_document' => 'date',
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

    public function scopeDuType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function estRempli(): bool
    {
        return $this->document_id !== null;
    }

    /** Segment d'URL du volet de ce document ("attestations"/"correspondances"). */
    public function volet(): string
    {
        foreach (self::VOLETS as $volet => $definition) {
            if ($definition['type'] === $this->type) {
                return $volet;
            }
        }

        return 'attestations';
    }

    public function typeLibelle(): string
    {
        return $this->type === self::TYPE_CORRESPONDANCE ? 'Correspondance' : 'Attestation';
    }
}
