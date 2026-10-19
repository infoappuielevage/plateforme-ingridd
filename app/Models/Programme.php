<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * "Document INGRIDD" — un "programme" = la combinaison d'UN niveau ET d'UNE
 * filière (ex. "Licence 1, filière EGEO") — voir le docblock de la migration
 * 2026_10_29_000007_create_programmes_table.php pour le contexte complet
 * (notamment pourquoi c'est un référentiel EXPLICITEMENT créé par
 * l'administration, pas une combinaison automatique).
 *
 * Porte à la fois le curriculum (volet "Curricula", `curriculum_document_id`
 * directement ici) et la liste des modules/syllabus (volet "Syllabus", voir
 * modules() ci-dessous) — un seul référentiel sous-jacent pour les deux
 * écrans, chacun gardant son propre droit App\Support\ResourceAccess
 * ('curricula'/'syllabus').
 */
class Programme extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'niveau_id',
        'filiere_id',
        'libelle',
        'ordre',
        'actif',
        'curriculum_document_id',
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

    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class);
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'curriculum_document_id');
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(ProgrammeModule::class);
    }

    public function curriculumDepose(): bool
    {
        return $this->curriculum_document_id !== null;
    }

    /** "{libellé personnalisé}" si renseigné, sinon "{niveau} — {filière}" — voir le docblock de la migration pour le détail du choix. */
    public function libelleAffiche(): string
    {
        return $this->libelle ?: trim(($this->niveau?->libelle ?? '?').' — '.($this->filiere?->libelle ?? '?'));
    }
}
