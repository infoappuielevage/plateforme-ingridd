<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * "Document INGRIDD" — un module enseigné au sein d'un App\Models\Programme,
 * avec son propre syllabus (`syllabus_document_id`) — voir le docblock de la
 * migration 2026_10_29_000008_create_programme_modules_table.php. Demande
 * explicite du client : "chaque filière et chaque niveau aura sa liste de
 * module et chaque module son syllabus... si un jour d'autre filière
 * s'ajoute on puisse les intégrer avec la liste de leur module" — géré
 * entièrement depuis Document INGRIDD > Syllabus (App\Http\Controllers\
 * SyllabusController), un vrai CRUD plutôt qu'une case fixe.
 */
class ProgrammeModule extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'programme_id',
        'code',
        'libelle',
        'ordre',
        'actif',
        'syllabus_document_id',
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

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    public function syllabus(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'syllabus_document_id');
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function syllabusDepose(): bool
    {
        return $this->syllabus_document_id !== null;
    }
}
