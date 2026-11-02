<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une note d'information — EXACT MIROIR d'App\Models\CourrierDepart (voir
 * son docblock, y compris pour le fichier joint optionnel `document_id`) et
 * celui de la migration 2026_11_03_000004_create_notes_information_table.php,
 * même structure choisie par le client ("même structure que le courrier de
 * départ"), sauf `destinataire` renommé `destinataire_service`.
 */
class NoteInformation extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'notes_information';

    protected $fillable = [
        'annee',
        'numero_ordre',
        'date_note',
        'destinataire_service',
        'objet',
        'observation',
        'document_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'annee' => 'integer',
            'date_note' => 'date',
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

    public function estRempli(): bool
    {
        return $this->document_id !== null;
    }
}
