<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un stage d'un étudiant (suivi des étudiants, 07/12/2026) — plusieurs par étudiant. */
class EtudiantStage extends Model
{
    use Auditable, HasFactory;

    protected $table = 'etudiant_stages';

    protected $fillable = [
        'etudiant_id',
        'etudiant_parcours_id',
        'structure',
        'lieu',
        'duree',
        'date_debut',
        'date_fin',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
        ];
    }

    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }

    public function parcours(): BelongsTo
    {
        return $this->belongsTo(EtudiantParcours::class, 'etudiant_parcours_id');
    }

    /** « 3 mois », ou « 02/01/2018 → 30/03/2018 », ou les deux. */
    public function periode(): string
    {
        $dates = $this->date_debut
            ? $this->date_debut->format('d/m/Y').($this->date_fin ? ' → '.$this->date_fin->format('d/m/Y') : '')
            : null;

        return collect([$this->duree, $dates])->filter()->implode(' · ') ?: '—';
    }
}
