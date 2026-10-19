<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une case du dossier d'un App\Models\Personnel — voir le docblock de la
 * migration 2026_10_15_000003_create_personnel_fichiers_table.php. Pas de
 * SoftDeletes (même convention que App\Models\EtudiantFichier) : la case
 * elle-même n'est jamais "à la corbeille", seul le App\Models\Document
 * qu'elle référence peut l'être.
 *
 * `type_piece_personnel_id` reste nullable en pratique uniquement après la
 * suppression définitive de son type (voir `nullOnDelete()` sur la
 * migration) — jamais à la création d'une case (toujours un type valide à
 * ce moment-là, voir PersonnelController::creerCasesIdentite()/
 * TypePiecePersonnel::synchroniserCasesRetroactives()).
 */
class PersonnelFichier extends Model
{
    use HasFactory;

    protected $fillable = [
        'personnel_id',
        'numero',
        'type_piece_personnel_id',
        'document_id',
    ];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
        ];
    }

    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function typePiecePersonnel(): BelongsTo
    {
        return $this->belongsTo(TypePiecePersonnel::class);
    }

    /** Une case pré-créée commence toujours vide — détermine l'affichage (lien de téléchargement ou formulaire de dépôt). */
    public function estRemplie(): bool
    {
        return $this->document_id !== null;
    }

    /** Le libellé du type de pièce rattaché (ex. "CNIB") — repli sur le nom du fichier déposé (ou un texte générique) dans le cas résiduel d'un type supprimé définitivement, voir le docblock de la classe. */
    public function libelle(): string
    {
        return $this->typePiecePersonnel?->libelle ?? ($this->document?->nom_original ?? 'Pièce du dossier');
    }
}
