<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un cursus suivi par un étudiant (suivi des étudiants, 07/12/2026) — voir
 * la migration 2026_12_07_000005_add_suivi_to_etudiants_table.php.
 *
 * Diplôme préparé : BTS / DTS / Licence / Master / Doctorat (validé par le
 * client ; « Licence 1 », « Master 2 »... sont des NIVEAUX annuels, portés
 * par les inscriptions). Quand un PV de soutenance est relié, la date de
 * soutenance, la mention et le retrait du diplôme viennent du PV.
 */
class EtudiantParcours extends Model
{
    use Auditable, HasFactory;

    protected $table = 'etudiant_parcours';

    public const DIPLOMES = PvSoutenance::NIVEAUX;

    public const STATUT_EN_COURS = 'en_cours';

    public const STATUT_ACHEVE = 'acheve';

    public const STATUT_ABANDON = 'abandon';

    public const STATUTS = [
        self::STATUT_EN_COURS => 'En cours',
        self::STATUT_ACHEVE => 'Achevé',
        self::STATUT_ABANDON => 'Abandon',
    ];

    protected $fillable = [
        'etudiant_id',
        'filiere_id',
        'diplome',
        'annee_debut',
        'annee_fin',
        'statut',
        'pv_soutenance_id',
        'diplome_obtenu',
        'date_soutenance',
        'date_retrait_diplome',
        'observation',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'annee_debut' => 'integer',
            'annee_fin' => 'integer',
            'date_soutenance' => 'date',
            'date_retrait_diplome' => 'date',
        ];
    }

    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }

    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class);
    }

    public function pvSoutenance(): BelongsTo
    {
        return $this->belongsTo(PvSoutenance::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(EtudiantStage::class, 'etudiant_parcours_id');
    }

    public function libelle(): string
    {
        return trim((self::DIPLOMES[$this->diplome] ?? $this->diplome).' '.($this->filiere?->code ?? $this->filiere?->libelle ?? ''));
    }

    public function statutLibelle(): string
    {
        return self::STATUTS[$this->statut] ?? (string) $this->statut;
    }

    public function periode(): string
    {
        if (! $this->annee_debut && ! $this->annee_fin) {
            return '—';
        }

        return ($this->annee_debut ?? '?').($this->annee_fin && $this->annee_fin !== $this->annee_debut ? ' – '.$this->annee_fin : '');
    }

    /** Date de soutenance : celle du PV relié, sinon celle saisie. */
    public function dateSoutenanceEffective(): ?\Carbon\CarbonInterface
    {
        return $this->pvSoutenance?->date_soutenance ?? $this->date_soutenance;
    }

    /** Date de retrait du diplôme : celle du PV relié, sinon celle saisie. */
    public function dateRetraitEffective(): ?\Carbon\CarbonInterface
    {
        return $this->pvSoutenance?->diplome_date_retrait ?? $this->date_retrait_diplome;
    }
}
