<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une case d'une fiche de renseignement — voir le docblock de la migration
 * 2026_10_31_000005_create_fiches_renseignement_table.php. MIROIR
 * volontaire de App\Models\EnseignantFichier.
 */
class FicheRenseignement extends Model
{
    use HasFactory;

    protected $table = 'fiches_renseignement';

    protected $fillable = [
        'type_fiche_renseignement_id',
        'filiere_id',
        'document_id',
        'created_by',
    ];

    public function typeFicheRenseignement(): BelongsTo
    {
        return $this->belongsTo(TypeFicheRenseignement::class);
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

    /** Libellé du type, suivi du nom de la filière le cas échéant (ex. « Fiche X — Informatique »), pour l'affichage. */
    public function libelle(): string
    {
        $libelle = $this->typeFicheRenseignement?->libelle ?? 'Fiche de renseignement';

        return $this->filiere ? "{$libelle} — {$this->filiere->libelle}" : $libelle;
    }
}
