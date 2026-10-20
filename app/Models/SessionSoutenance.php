<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * "Sessions de soutenance" — un "dossier" représentant toute une période de
 * soutenances (type normale/spéciale, du/au), demande explicite du client.
 * Voir le docblock de la migration
 * 2026_10_31_000006_create_sessions_soutenance_table.php pour le contexte
 * complet, notamment la distinction avec App\Models\PvSoutenance (un
 * enregistrement par étudiant) et avec App\Models\SessionDeliberation/
 * SessionReleve ('premiere'/'deuxieme', notion différente malgré le mot
 * "session" commun).
 *
 * Les deux fichiers (programme de soutenance, liste des attestations) sont
 * rattachés DIRECTEMENT à deux colonnes `document_id` (voir
 * programme()/listeAttestations() ci-dessous) plutôt qu'à une table de
 * "cases" séparée — EXACT MIROIR de App\Models\RapportIngridd, voir son
 * docblock.
 *
 * pvSoutenances() est le lien INVERSE du rattachement optionnel porté par
 * App\Models\PvSoutenance::session_soutenance_id — utilisé par la fiche de
 * détail (second tableau filtrable + compteur d'étudiants, demande explicite
 * du client).
 */
class SessionSoutenance extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'sessions_soutenance';

    public const TYPE_NORMALE = 'normale';

    public const TYPE_SPECIALE = 'speciale';

    /** @var array<string, string> valeur enregistrée => libellé affiché */
    public const TYPES = [
        self::TYPE_NORMALE => 'Normale',
        self::TYPE_SPECIALE => 'Spéciale',
    ];

    protected $fillable = [
        'type',
        'date_debut',
        'date_fin',
        'programme_document_id',
        'liste_attestations_document_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'deleted_at' => 'datetime',
        ];
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'programme_document_id');
    }

    public function listeAttestations(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'liste_attestations_document_id');
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Tous les PV de soutenance rattachés à cette session (lien optionnel, voir le docblock de la classe). */
    public function pvSoutenances(): HasMany
    {
        return $this->hasMany(PvSoutenance::class, 'session_soutenance_id');
    }

    public function typeLibelle(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** "10/08/2026 - 15/08/2026" — la "période de soutenance" demandée par le client. */
    public function periodeLibelle(): string
    {
        return trim(($this->date_debut?->format('d/m/Y') ?? '?').' - '.($this->date_fin?->format('d/m/Y') ?? '?'));
    }

    /** "Session normale — 10/08/2026 - 15/08/2026" — affiché dans les listes/sélecteurs. */
    public function libelleAffiche(): string
    {
        return 'Session '.mb_strtolower($this->typeLibelle()).' — '.$this->periodeLibelle();
    }
}
