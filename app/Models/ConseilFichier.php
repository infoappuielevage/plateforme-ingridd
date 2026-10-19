<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un fichier d'un App\Models\Conseil — voir le docblock de la migration
 * 2026_10_30_000007_create_conseil_fichiers_table.php. MIROIR EXACT de
 * App\Models\ReunionFichier, voir son docblock pour le détail des deux
 * rôles (`rapport`, case fixe unique ; `piece_jointe`, liste libre). Pas de
 * SoftDeletes ici, comme les autres tables de "cases" du projet : une ligne
 * n'a aucun sens indépendamment de son conseil parent.
 */
class ConseilFichier extends Model
{
    use HasFactory;

    /** Case fixe, unique, pré-créée vide à la création du conseil. */
    public const ROLE_RAPPORT = 'rapport';

    /** Liste libre, aucune case pré-créée — une ligne par pièce jointe réellement ajoutée. */
    public const ROLE_PIECE_JOINTE = 'piece_jointe';

    protected $table = 'conseil_fichiers';

    protected $fillable = [
        'conseil_id',
        'role',
        'numero',
        'libelle',
        'document_id',
    ];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
        ];
    }

    public function conseil(): BelongsTo
    {
        return $this->belongsTo(Conseil::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function estRemplie(): bool
    {
        return $this->document_id !== null;
    }

    /**
     * "Rapport du conseil" pour la case fixe ; pour une pièce jointe, le
     * libellé saisi à l'ajout (ex. "Liste de présence") ou, à défaut, le nom
     * original du fichier déposé.
     */
    public function libelle(): string
    {
        if ($this->role === self::ROLE_RAPPORT) {
            return 'Rapport du conseil';
        }

        return $this->libelle ?: ($this->document?->nom_original ?? 'Pièce jointe');
    }
}
