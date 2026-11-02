<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * OST ("Office de santé des travailleurs") — voir le docblock de la
 * migration 2026_11_02_000007_create_ost_table.php pour le contexte complet.
 * Même principe qu'App\Models\EtatFinancier (année + observation), mais DEUX
 * fichiers par enregistrement (visite médicale/visite des locaux) au lieu
 * d'un seul — voir App\Http\Controllers\OstController.
 */
class Ost extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'ost';

    protected $fillable = [
        'annee',
        'document_id_visite_medicale',
        'document_id_visite_locaux',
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

    public function documentVisiteMedicale(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id_visite_medicale');
    }

    public function documentVisiteLocaux(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id_visite_locaux');
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function estRempliVisiteMedicale(): bool
    {
        return $this->document_id_visite_medicale !== null;
    }

    public function estRempliVisiteLocaux(): bool
    {
        return $this->document_id_visite_locaux !== null;
    }
}
