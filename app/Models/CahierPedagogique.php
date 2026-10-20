<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * "Document INGRIDD" — un "cahier pédagogique" = la combinaison d'UNE année
 * académique, D'UN niveau ET D'UNE filière — voir le docblock de la
 * migration 2026_10_31_000002_create_cahiers_pedagogiques_table.php pour le
 * contexte complet. EXACT MIROIR de App\Models\Programme (une dimension de
 * plus : l'année académique).
 */
class CahierPedagogique extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    // Explicite : le pluriel par défaut d'Eloquent pour "CahierPedagogique"
    // ne pluralise que le dernier mot ("cahier_pedagogiques"), alors que la
    // table réelle (voir 2026_10_31_000002_create_cahiers_pedagogiques_table.php)
    // pluralise "cahier" en "cahiers" — même convention que tous les autres
    // modèles de ce projet (PvSoutenance, DossierIngriddPiece, etc.), qui
    // déclarent tous leur $table explicitement pour cette même raison.
    protected $table = 'cahiers_pedagogiques';

    protected $fillable = [
        'annee_academique_id',
        'niveau_id',
        'filiere_id',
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

    public function anneeAcademique(): BelongsTo
    {
        return $this->belongsTo(AnneeAcademique::class);
    }

    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class);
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

    /** "{libellé personnalisé}" si renseigné, sinon "{année} — {niveau} — {filière}" — voir le docblock de la migration pour le détail du choix (même principe que Programme::libelleAffiche()). */
    public function libelleAffiche(): string
    {
        return $this->libelle ?: trim(
            ($this->anneeAcademique?->libelle ?? '?').' — '.($this->niveau?->libelle ?? '?').' — '.($this->filiere?->libelle ?? '?')
        );
    }
}
