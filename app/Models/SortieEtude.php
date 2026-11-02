<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Sortie d'étude — voir le docblock de la migration
 * 2026_11_07_000001_restructurer_sorties_etude.php pour le contexte complet
 * de la restructuration (demande explicite du client, revient sur le choix
 * initial "registre annuel simple"). Structure désormais : `libelle` +
 * `annee_academique_id` (relation, remplace l'ancien `annee` civil) +
 * `date_sortie` + `lieu_sortie` + fichier + `observation` — plusieurs
 * sorties peuvent désormais partager la même année académique, d'où
 * l'absence de contrainte unique (contrairement à l'ancienne structure).
 * `document_id` vit directement ici, voir App\Http\Controllers\SortieEtudeController.
 */
class SortieEtude extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'sorties_etude';

    protected $fillable = [
        'libelle',
        'annee_academique_id',
        'date_sortie',
        'lieu_sortie',
        'document_id',
        'observation',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date_sortie' => 'date',
            'deleted_at' => 'datetime',
        ];
    }

    public function anneeAcademique(): BelongsTo
    {
        return $this->belongsTo(AnneeAcademique::class);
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
