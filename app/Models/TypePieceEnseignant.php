<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un type de pièce attendue dans un dossier "Enseignant" — MIROIR volontaire
 * de App\Models\TypePiecePersonnel (voir son docblock pour le détail des
 * choix communs). Référentiel séparé (demande explicite du client, deux
 * modules distincts).
 */
class TypePieceEnseignant extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'types_pieces_enseignant';

    protected $fillable = [
        'code',
        'libelle',
        'ordre',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'actif' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    public function fichiers(): HasMany
    {
        return $this->hasMany(EnseignantFichier::class);
    }

    /** Voir App\Models\TypePiecePersonnel::synchroniserCasesRetroactives() — même principe. */
    public function synchroniserCasesRetroactives(): void
    {
        if (! $this->actif) {
            return;
        }

        Enseignant::query()->each(function (Enseignant $enseignant) {
            if (EnseignantFichier::query()
                ->where('enseignant_id', $enseignant->id)
                ->where('type_piece_enseignant_id', $this->id)
                ->exists()) {
                return;
            }

            EnseignantFichier::create([
                'enseignant_id' => $enseignant->id,
                'numero' => $this->prochainNumero($enseignant->id),
                'type_piece_enseignant_id' => $this->id,
                'document_id' => null,
            ]);
        });
    }

    protected function prochainNumero(int $enseignantId): int
    {
        return (int) EnseignantFichier::query()->where('enseignant_id', $enseignantId)->max('numero') + 1;
    }
}
