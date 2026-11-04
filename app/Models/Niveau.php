<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Référentiel des niveaux (ex. Licence 1, Licence 2, Master 1...) — même pattern que TypeDocument.
 *
 * `SoftDeletes` : voir TypeDocument (même principe, corbeille pour les
 * référentiels — NiveauResource::table()).
 */
class Niveau extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    /**
     * Crée automatiquement une case App\Models\ListeEtudiant (vide) pour
     * chaque filière/année académique actives, dès qu'un NOUVEAU niveau est
     * créé — demande explicite du client, "COMME POUR LES FICHES DE
     * RENSEIGNEMENTS... FAIT DE MEME POUR LA GESTION DE LA LISTE DES
     * ETUDIANTS". Pendant de App\Models\Filiere::booted()/AnneeAcademique::
     * booted() pour les deux autres axes, même principe de hook sur le
     * modèle — voir le docblock d'App\Models\ListeEtudiant.
     */
    protected static function booted(): void
    {
        static::created(function (self $niveau) {
            ListeEtudiant::synchroniserPourNiveau($niveau);
        });
    }

    protected $fillable = [
        'code',
        'libelle',
        'ordre',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'ordre' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
