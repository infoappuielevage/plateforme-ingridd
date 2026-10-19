<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Document INGRIDD" — une case (voir le docblock de la migration
 * 2026_10_29_000005_create_rapports_ingridd_table.php) pour les DEUX
 * rapports (rentrée, fin d'année) d'UNE année académique — EXACT MIROIR du
 * principe de App\Models\StatistiqueIngridd, voir son docblock.
 */
class RapportIngridd extends Model
{
    protected $table = 'rapports_ingridd';

    protected $fillable = [
        'annee_academique_id',
        'rapport_rentree_document_id',
        'rapport_fin_annee_document_id',
        'created_by',
    ];

    public function anneeAcademique(): BelongsTo
    {
        return $this->belongsTo(AnneeAcademique::class);
    }

    public function rapportRentree(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'rapport_rentree_document_id');
    }

    public function rapportFinAnnee(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'rapport_fin_annee_document_id');
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** EXACT MIROIR de StatistiqueIngridd::synchroniserPourAnnee(). */
    public static function synchroniserPourAnnee(AnneeAcademique $anneeAcademique): void
    {
        self::query()->firstOrCreate(['annee_academique_id' => $anneeAcademique->id]);
    }
}
