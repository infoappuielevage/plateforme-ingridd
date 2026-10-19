<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Le dossier d'un enseignant INGRIDD — MIROIR volontaire de App\Models\Personnel
 * (voir son docblock pour le détail des choix communs). Table séparée
 * (demande explicite du client, deux modules distincts).
 *
 * `user_id` : contrairement à Personnel, le compte créé ici a TOUJOURS le
 * rôle App\Models\User::ROLE_ENSEIGNANT (voir EnseignantController::store())
 * — un enseignant ne se connecte qu'à son propre espace restreint, voir
 * App\Http\Controllers\Portail\PortailController.
 */
class Enseignant extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'nom',
        'prenoms',
        'email',
        'emails_secondaires',
        'telephone',
        'contacts_secondaires',
        'date_naissance',
        'lieu_naissance',
        'adresse',
        'specialite',
        'grade_id',
        'modules_enseignables',
        'date_embauche',
        'photo',
        'user_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date_naissance' => 'date',
            'date_embauche' => 'date',
            'valide_le' => 'datetime',
            'deleted_at' => 'datetime',
            // Voir le docblock de 2026_10_30_000003_add_contacts_multiples_to_enseignants_table.php
            // et 2026_10_30_000004_convertir_modules_enseignables_en_json_sur_enseignants.php.
            'emails_secondaires' => 'array',
            'contacts_secondaires' => 'array',
            'modules_enseignables' => 'array',
        ];
    }

    public function fichiers(): HasMany
    {
        return $this->hasMany(EnseignantFichier::class);
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Voir le docblock de 2026_10_30_000002_remplacer_grade_texte_par_grade_id_sur_enseignants.php — remplace l'ancienne colonne `grade` (texte libre). */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Voir le docblock de la migration 2026_10_28_000002_add_validation_to_enseignants_table.php — `valide_le`/`valide_par_id` sont volontairement HORS $fillable, seuls EnseignantController::valider()/invalider() les modifient, via forceFill(). */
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
     * TypePieceEnseignant::synchroniserCasesRetroactives()) ont un document
     * déposé — demande explicite du client : "permettre à l'administrateur
     * de valider le dossier... d'un enseignant si le dossier est complet".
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

    /**
     * `modules_enseignables` est désormais directement un tableau (voir le
     * cast ci-dessus et le docblock de
     * 2026_10_30_000004_convertir_modules_enseignables_en_json_sur_enseignants.php,
     * qui remplace la virgule par une liste de lignes +Ajouter/Retirer,
     * demande explicite du client) — cette méthode ne fait plus que
     * sécuriser le null, gardée pour ne rien changer aux vues qui
     * l'appellent déjà (ex. une puce par module sur le tableau de bord
     * enseignant).
     *
     * @return array<int, string>
     */
    public function modulesEnseignablesListe(): array
    {
        return $this->modules_enseignables ?? [];
    }

    /** Voir modulesEnseignablesListe() ci-dessus — même principe pour les adresses mail secondaires. */
    public function emailsSecondairesListe(): array
    {
        return $this->emails_secondaires ?? [];
    }

    /** Voir modulesEnseignablesListe() ci-dessus — même principe pour les contacts (téléphone) secondaires. */
    public function contactsSecondairesListe(): array
    {
        return $this->contacts_secondaires ?? [];
    }

    /** Libellé du grade, ou un texte générique si aucun grade n'est encore renseigné — voir App\Models\Grade. */
    public function gradeLibelle(): ?string
    {
        return $this->grade?->libelle;
    }

    /**
     * Nettoie la liste brute soumise par le composant répéteur (voir
     * resources/views/components/repeteur-texte.blade.php) — des lignes
     * vides restent possibles (une ligne ajoutée puis jamais remplie, une
     * ligne retirée côté JS mais dont l'utilisateur a soumis le formulaire
     * avant que le DOM ne se mette à jour...) : on les retire ici plutôt que
     * de les valider comme "required", et on réindexe (array_values) pour
     * toujours stocker un tableau JSON propre (['a', 'b'], jamais
     * {"0": "a", "2": "b"}). Utilisée à l'identique par
     * EnseignantController::validerIdentite() et
     * App\Http\Controllers\Portail\PortailController::profilMettreAJour().
     *
     * @param  array<int, string|null>|null  $valeurs
     * @return array<int, string>
     */
    public static function nettoyerListeTextuelle(?array $valeurs): array
    {
        return collect($valeurs ?? [])
            ->map(fn (?string $valeur) => trim((string) $valeur))
            ->filter(fn (string $valeur) => $valeur !== '')
            ->values()
            ->all();
    }
}
