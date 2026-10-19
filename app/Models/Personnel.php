<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Le dossier d'un membre du personnel INGRIDD (module "Ressources humaines",
 * demande explicite du client) — voir le docblock de la migration
 * 2026_10_15_000002_create_personnels_table.php pour le contexte complet.
 *
 * `user_id` : le compte de connexion lié, créé AUTOMATIQUEMENT en même temps
 * que la fiche (voir App\Http\Controllers\PersonnelController::store()) —
 * demande explicite du client, "chaque personnel aura son compte sur la
 * plateforme auquel on va affecter un rôle et les permissions en fonction
 * de ses autorisations à INGRIDD". `password`/`derniere_connexion_*`
 * restent entièrement gérés par App\Models\User lui-même.
 */
class Personnel extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'nom',
        'prenoms',
        'email',
        'telephone',
        'date_naissance',
        'lieu_naissance',
        'adresse',
        'fonction',
        'date_embauche',
        'photo',
        'user_id',
        'compte_cree_automatiquement',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date_naissance' => 'date',
            'date_embauche' => 'date',
            'compte_cree_automatiquement' => 'boolean',
            'valide_le' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function fichiers(): HasMany
    {
        return $this->hasMany(PersonnelFichier::class);
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Voir le docblock de la migration 2026_10_28_000001_add_validation_to_personnels_table.php — `valide_le`/`valide_par_id` sont volontairement HORS $fillable, seuls PersonnelController::valider()/invalider() les modifient, via forceFill(). */
    public function validateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'valide_par_id');
    }

    public function nomComplet(): string
    {
        return trim("{$this->prenoms} {$this->nom}");
    }

    /**
     * Vrai quand toutes les pièces attendues (une case par type actif, voir
     * TypePiecePersonnel::synchroniserCasesRetroactives()) ont un document
     * déposé — demande explicite du client : "permettre à l'administrateur
     * de valider le dossier d'un agent... si le dossier est complet".
     * Calculé à la volée depuis fichiers() plutôt que stocké : reste
     * toujours exact, jamais désynchronisé d'un dépôt/retrait de pièce.
     */
    public function estComplet(): bool
    {
        return $this->fichiers()->whereNull('document_id')->doesntExist();
    }

    public function estValide(): bool
    {
        return $this->valide_le !== null;
    }
}
