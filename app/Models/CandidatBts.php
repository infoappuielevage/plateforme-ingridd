<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Candidats BTS — voir le docblock de la migration
 * 2026_11_07_000004_restructurer_candidats_bts.php pour le contexte complet
 * (demande explicite du client, "les candidat du BTS sont par anné
 * academique et un fichier a importer") : `annee_academique_id` (relation)
 * remplace l'ancien `annee` civil, structure sinon inchangée — un seul
 * enregistrement par année académique (`document_id` + `observation`),
 * EXACT MIROIR d'App\Models\SortieEtude (avant sa propre restructuration) :
 * `document_id` vit directement ici, voir App\Http\Controllers\CandidatBtsController.
 */
class CandidatBts extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'candidats_bts';

    protected $fillable = [
        'annee_academique_id',
        'document_id',
        'observation',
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
