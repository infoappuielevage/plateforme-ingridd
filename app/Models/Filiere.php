<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Référentiel des filières (ex. Informatique, Gestion...) — même pattern que TypeDocument.
 *
 * `SoftDeletes` : voir TypeDocument (même principe, corbeille pour les
 * référentiels — FiliereResource::table()).
 */
class Filiere extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'libelle',
        'ordre',
        'actif',
    ];

    /**
     * Crée automatiquement une case App\Models\FicheRenseignement (vide)
     * pour chaque type de fiche de renseignement ACTIF et `lie_a_filiere`,
     * dès qu'une NOUVELLE filière est créée — demande explicite du client
     * ("Oui, génération automatique", voir le docblock de
     * 2026_10_31_000004_create_types_fiche_renseignement_table.php). Pendant
     * de App\Models\TypeFicheRenseignement::synchroniserCasesRetroactives()
     * (son inverse, pour un NOUVEAU type sur toutes les filières déjà
     * existantes) — même principe de hook sur le modèle que
     * App\Models\AnneeAcademique::booted() (voir son docblock).
     */
    protected static function booted(): void
    {
        static::created(function (self $filiere) {
            TypeFicheRenseignement::synchroniserPourFiliere($filiere);
            TypeAutreDocument::synchroniserPourFiliere($filiere);
            // "Liste des étudiants" (demande explicite du client, "COMME
            // POUR LES FICHES DE RENSEIGNEMENTS... FAIT DE MEME POUR LA
            // GESTION DE LA LISTE DES ETUDIANTS") — pendant de
            // App\Models\Niveau::booted()/AnneeAcademique::booted()
            // ci-dessous pour les deux autres axes, voir le docblock
            // d'App\Models\ListeEtudiant.
            ListeEtudiant::synchroniserPourFiliere($filiere);
        });
    }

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
