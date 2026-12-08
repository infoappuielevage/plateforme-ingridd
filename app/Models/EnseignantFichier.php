<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une case du dossier d'un App\Models\Enseignant — MIROIR volontaire de
 * App\Models\PersonnelFichier (voir son docblock pour le détail des choix
 * communs, y compris pourquoi `type_piece_enseignant_id` reste nullable).
 */
class EnseignantFichier extends Model
{
    use HasFactory;

    protected $fillable = [
        'enseignant_id',
        'numero',
        'type_piece_enseignant_id',
        // Pièce libre (07/12/2026) : nom saisi à l'ajout, sans type de pièce.
        'libelle',
        'document_id',
    ];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
        ];
    }

    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Enseignant::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function typePieceEnseignant(): BelongsTo
    {
        return $this->belongsTo(TypePieceEnseignant::class);
    }

    public function estRemplie(): bool
    {
        return $this->document_id !== null;
    }

    public function libelle(): string
    {
        return $this->typePieceEnseignant?->libelle
            ?? ($this->libelle ?: ($this->document?->nom_original ?? 'Pièce du dossier'));
    }

    /**
     * Pièce ajoutée librement (libellé + fichier) plutôt que case prévue par
     * un type de pièce : toujours remplie (créée avec son fichier), et
     * supprimée entièrement quand on retire son fichier — elle ne laisse
     * jamais de case vide qui rendrait le dossier « incomplet ».
     */
    public function estPieceLibre(): bool
    {
        return $this->type_piece_enseignant_id === null && $this->libelle !== null;
    }
}
