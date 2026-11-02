<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Bilan des cours du soir — anciennement "Bilan des cours en ligne" (voir le
 * docblock de la migration
 * 2026_11_07_000002_renommer_et_restructurer_bilans_cours_soir.php pour le
 * contexte complet du renommage et de la restructuration, demande explicite
 * du client). Remplace App\Models\BilanCoursLigne (devenu orphelin, plus
 * aucune route ne le référence, voir routes/web.php).
 *
 * Structure : `libelle` + `annee_academique_id` (relation) + `date_bilan` +
 * fichier + `observation` — EXACT MIROIR d'App\Models\SortieEtude, sans
 * `lieu_sortie` (non pertinent ici). `document_id` vit directement ici, voir
 * App\Http\Controllers\BilanCoursSoirController.
 */
class BilanCoursSoir extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'bilans_cours_soir';

    protected $fillable = [
        'libelle',
        'annee_academique_id',
        'date_bilan',
        'document_id',
        'observation',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date_bilan' => 'date',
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
