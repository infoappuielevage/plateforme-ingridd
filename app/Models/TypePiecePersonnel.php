<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un type de pièce attendue dans un dossier "Personnel" (ex. "CNIB",
 * "Diplôme"...) — voir le docblock de la migration
 * 2026_10_15_000001_create_types_pieces_personnel_table.php. MÊME PRINCIPE
 * que App\Models\TypePieceEtudiant, en version simplifiée : pas de colonne
 * `recurrente` (un membre du personnel n'a qu'une seule case par type, pour
 * tout son passage à INGRIDD — pas de notion d'année académique ici).
 */
class TypePiecePersonnel extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'types_pieces_personnel';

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

    /** Toutes les cases créées pour ce type, qu'elles soient remplies ou non. */
    public function fichiers(): HasMany
    {
        return $this->hasMany(PersonnelFichier::class);
    }

    /**
     * Ajoute une case vide pour ce type sur CHAQUE fiche Personnel déjà
     * existante — même raisonnement que App\Models\TypePieceEtudiant::
     * synchroniserCasesRetroactives() (demande explicite du client : un type
     * ajouté/réactivé après coup doit aussi profiter aux fiches déjà
     * créées), simplifié ici (pas d'inscription/récurrence à gérer, ni de
     * pièce "historique" à rattacher par libellé — table neuve).
     */
    public function synchroniserCasesRetroactives(): void
    {
        if (! $this->actif) {
            return;
        }

        Personnel::query()->each(function (Personnel $personnel) {
            if (PersonnelFichier::query()
                ->where('personnel_id', $personnel->id)
                ->where('type_piece_personnel_id', $this->id)
                ->exists()) {
                return;
            }

            PersonnelFichier::create([
                'personnel_id' => $personnel->id,
                'numero' => $this->prochainNumero($personnel->id),
                'type_piece_personnel_id' => $this->id,
                'document_id' => null,
            ]);
        });
    }

    /** Prochain numéro libre pour cette fiche — simple compteur technique, même rôle que sur etudiant_fichiers. */
    protected function prochainNumero(int $personnelId): int
    {
        return (int) PersonnelFichier::query()->where('personnel_id', $personnelId)->max('numero') + 1;
    }
}
