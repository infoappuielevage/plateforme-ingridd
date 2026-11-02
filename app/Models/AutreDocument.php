<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une case d'un document divers — voir le docblock de la migration
 * 2026_10_31_000009_create_autres_documents_table.php. MIROIR volontaire de
 * App\Models\FicheRenseignement.
 */
class AutreDocument extends Model
{
    use HasFactory;

    protected $table = 'autres_documents';

    protected $fillable = [
        'type_autre_document_id',
        'filiere_id',
        'document_id',
        'created_by',
    ];

    public function typeAutreDocument(): BelongsTo
    {
        return $this->belongsTo(TypeAutreDocument::class);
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

    /** Libellé du type, suivi du nom de la filière le cas échéant (ex. « Type X — Informatique »), pour l'affichage. */
    public function libelle(): string
    {
        $libelle = $this->typeAutreDocument?->libelle ?? 'Autre document';

        return $this->filiere ? "{$libelle} — {$this->filiere->libelle}" : $libelle;
    }
}
