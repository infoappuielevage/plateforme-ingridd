<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Attestations (hors "Succès", prise en charge par le PV de soutenance) —
 * voir le docblock de la migration 2026_11_10_000001_create_attestations_table.php
 * pour le détail complet. Structure reprenant les colonnes "diplôme/attestation"
 * déjà présentes sur App\Models\Document (nom_titulaire/numero/date_delivrance/
 * mention/statut_retrait/date_retrait/retrait_enregistre_par_id), plutôt que
 * d'en inventer de nouvelles — `document_id` pointe vers le fichier scanné
 * (un vrai App\Models\Document), même principe que App\Models\SortieEtude.
 */
class Attestation extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    public const STATUT_RETRAIT_NON_RETIRE = 'non_retire';

    public const STATUT_RETRAIT_RETIRE = 'retire';

    protected $table = 'attestations';

    protected $fillable = [
        'sous_type_document_id',
        'nom_titulaire',
        'numero',
        'date_delivrance',
        'mention',
        'filiere_id',
        'niveau_id',
        'annee_academique_id',
        'statut_retrait',
        'date_retrait',
        'retrait_enregistre_par_id',
        'document_id',
        'observation',
        'created_by',
        // Rattachement au dossier de l'étudiant (suivi des étudiants, 07/12/2026).
        'etudiant_id',
    ];

    protected function casts(): array
    {
        return [
            'date_delivrance' => 'date',
            'date_retrait' => 'date',
            'deleted_at' => 'datetime',
        ];
    }

    public function sousTypeDocument(): BelongsTo
    {
        return $this->belongsTo(SousTypeDocument::class);
    }

    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class);
    }

    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    public function anneeAcademique(): BelongsTo
    {
        return $this->belongsTo(AnneeAcademique::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function retraitEnregistrePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retrait_enregistre_par_id');
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function estRempli(): bool
    {
        return $this->document_id !== null;
    }

    public function estRetire(): bool
    {
        return $this->statut_retrait === self::STATUT_RETRAIT_RETIRE;
    }

    /** Libellé lisible du statut de retrait, ou null si jamais renseigné. */
    public function statutRetraitLibelle(): ?string
    {
        return match ($this->statut_retrait) {
            self::STATUT_RETRAIT_RETIRE => 'Retiré',
            self::STATUT_RETRAIT_NON_RETIRE => 'Non retiré',
            default => null,
        };
    }

    /**
     * Vrai si ce sous-type est "Succès" — seul cas où l'enregistrement est en
     * LECTURE SEULE pour le sous-type (voir le docblock de la migration de
     * création de cette table) : migré depuis l'ancien formulaire général,
     * jamais créable depuis cet écran. Comparaison par libellé plutôt que par
     * un code dédié : App\Models\SousTypeDocument n'a pas de colonne `code`
     * (seulement `libelle`, référentiel 100% administrable).
     */
    public function sousTypeEstSucces(): bool
    {
        return $this->sousTypeDocument && $this->sousTypeDocument->libelle === 'Succès';
    }

    /** Dossier de l'étudiant (suivi des étudiants, 07/12/2026) — facultatif. */
    public function etudiant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }
}
