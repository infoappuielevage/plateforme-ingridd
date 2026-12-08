<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un PV de soutenance = UN étudiant, UNE soutenance — structure dédiée
 * demandée explicitement par le client ("PV DE SOUTENANCE, a cet niveau on
 * aura besoin de..."), en remplacement du simple "un document = un fichier"
 * utilisé jusqu'ici pour le type PV_SOUTENANCE. Voir le docblock de la
 * migration 2026_10_04_000001_create_pv_soutenances_table.php pour le
 * contexte complet (notamment pourquoi `niveau` est un référentiel
 * volontairement séparé de App\Models\Niveau).
 *
 * Contrairement à App\Models\SessionDeliberation/SessionReleve (un
 * enregistrement = une filière entière pour une session), un enregistrement
 * ici ne concerne qu'un seul étudiant, d'où les champs d'identité
 * directement sur cette classe plutôt que sur une table à part.
 *
 * Les fichiers proprement dits (diplôme, image du registre, champs
 * supplémentaires) sont gérés séparément, voir fichiers() et
 * App\Models\PvSoutenanceFichier.
 *
 * `photo` (portrait de l'étudiant, demande explicite du client) suit EXACTEMENT
 * le même principe que `avatar` sur App\Models\User (voir son docblock) :
 * volontairement ABSENTE de $fillable, modifiable uniquement via forceFill()
 * dans PvSoutenanceController::store()/update(), jamais par un simple
 * ->update() de masse — le chemin stocké ne doit provenir que d'un fichier
 * réellement uploadé et validé (voir TYPES_PHOTO_ACCEPTES dans le
 * contrôleur), jamais d'un champ texte arbitraire du formulaire.
 *
 * Retrait du diplôme (demande explicite du client, allant plus loin qu'un
 * simple "Retiré/Non retiré") : `diplome_retirant`/`diplome_nom_retirant`/
 * `diplome_date_retrait` directement sur CETTE classe plutôt que sur
 * App\Models\PvSoutenanceFichier — un PV de soutenance n'a qu'un seul
 * diplôme (case fixe, jamais répétée), inutile de passer par le fichier pour
 * ces champs. Voir le docblock de la migration
 * 2026_10_05_000001_add_retrait_diplome_to_pv_soutenances_table.php pour le
 * détail complet, notamment la distinction entre `diplome_date_retrait`
 * (saisie à la main, la date où la personne a physiquement pris le diplôme)
 * et `diplome_retrait_enregistre_le` (toujours "maintenant", jamais modifiable
 * à la main — quand un utilisateur connecté a saisi cette information).
 *
 * Retrait de l'attestation de succès : EXACT MIROIR du mécanisme ci-dessus
 * (demande explicite du client, "comme pour le diplôme") — voir le docblock
 * de la migration
 * 2026_10_29_000002_add_retrait_attestation_succes_to_pv_soutenances_table.php.
 * `attestation_succes_retirant`/`attestation_succes_nom_retirant` réutilisent
 * les MÊMES constantes RETIRANT_ETUDIANT, RETIRANT_AUTRE et RETIRANTS que le
 * diplôme (le sens de "qui est venu le chercher" ne change pas selon le
 * document), seules les colonnes de date/case/enregistrement sont dédiées.
 *
 * `session_soutenance_id` : rattachement OPTIONNEL à une
 * App\Models\SessionSoutenance (demande explicite du client, "intègre les
 * periode de soutenance dans le PV de soutenance") — voir le docblock de la
 * migration 2026_10_31_000007_add_session_soutenance_id_to_pv_soutenances_table.php
 * pour le choix explicite du client de le laisser facultatif.
 *
 * `contact_etudiant`/`nationalite`/`structure_stage` — demande explicite du
 * client ("ajoute le contact de l'étudiant, la structure de stage, la
 * nationalité"), voir le docblock de la migration
 * 2026_11_02_000001_add_contact_structure_nationalite_to_pv_soutenances_table.php.
 * Simples champs texte facultatifs, aucun référentiel dédié demandé.
 *
 * `{diplome|attestation_succes}_contact_retirant`/`_champ_libre_libelle`/
 * `_champ_libre_valeur`/`_retrait_document_id` — enrichissement du retrait
 * (demande explicite du client : "il faudrait renseigner le contact de celui
 * qui est venu prendre, en plus de la date, et permettre d'ajouter un champ
 * (libellé à renseigner) et une option pour importer le fichier (exemple :
 * procuration)"), EN MIROIR pour le diplôme et l'attestation de succès, voir
 * le docblock de la migration
 * 2026_11_02_000002_add_contact_champ_libre_fichier_retrait_to_pv_soutenances_table.php.
 * Le champ libre est volontairement un COUPLE libellé+valeur tous deux
 * saisis par l'utilisateur (pas une liste de libellés figée dans le code) :
 * demande explicite "un champ (libellé à renseigner)", donc le libellé
 * lui-même fait partie de la saisie.
 */
class PvSoutenance extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    public const NIVEAU_BTS = 'bts';

    /**
     * Ajouté sur demande explicite du client, après coup ("intègre également
     * le DTS également qui est un niveau qu'on avait pas mentionné") — DTS et
     * BTS sont deux diplômes de cycle court équivalents, d'où leur position
     * côte à côte dans NIVEAUX/les onglets de la liste (voir
     * PvSoutenanceController::requeteListe()).
     */
    public const NIVEAU_DTS = 'dts';

    public const NIVEAU_LICENCE = 'licence';

    public const NIVEAU_MASTER = 'master';

    public const NIVEAU_DOCTORAT = 'doctorat';

    /** @var array<string, string> valeur enregistrée => libellé affiché */
    public const NIVEAUX = [
        self::NIVEAU_BTS => 'BTS',
        self::NIVEAU_DTS => 'DTS',
        self::NIVEAU_LICENCE => 'Licence',
        self::NIVEAU_MASTER => 'Master',
        self::NIVEAU_DOCTORAT => 'Doctorat',
    ];

    public const DECISION_ADMIS = 'admis';

    public const DECISION_AJOURNE = 'ajourne';

    /** @var array<string, string> valeur enregistrée => libellé affiché — "Admis" par défaut (demande explicite du client). */
    public const DECISIONS = [
        self::DECISION_ADMIS => 'Admis',
        self::DECISION_AJOURNE => 'Ajourné',
    ];

    public const MENTION_PASSABLE = 'passable';

    public const MENTION_ASSEZ_BIEN = 'assez_bien';

    public const MENTION_BIEN = 'bien';

    public const MENTION_TRES_BIEN = 'tres_bien';

    /** @var array<string, string> valeur enregistrée => libellé affiché — liste exacte donnée par le client, pas de mention supplémentaire. */
    public const MENTIONS = [
        self::MENTION_PASSABLE => 'Passable',
        self::MENTION_ASSEZ_BIEN => 'Assez bien',
        self::MENTION_BIEN => 'Bien',
        self::MENTION_TRES_BIEN => 'Très bien',
    ];

    public const RETIRANT_ETUDIANT = 'etudiant';

    public const RETIRANT_AUTRE = 'autre';

    /** @var array<string, string> valeur enregistrée => libellé affiché */
    public const RETIRANTS = [
        self::RETIRANT_ETUDIANT => "L'étudiant lui-même",
        self::RETIRANT_AUTRE => 'Une autre personne',
    ];

    protected $table = 'pv_soutenances';

    protected $fillable = [
        'niveau',
        'date_soutenance',
        'numero_ordre_registre',
        'nom',
        'prenoms',
        'date_naissance',
        'lieu_naissance',
        'contact_etudiant',
        'nationalite',
        'numero_pv',
        'session_soutenance_id',
        'filiere_id',
        'theme',
        'decision_jury',
        'moyenne',
        'mention',
        'president_jury',
        'directeur_memoire',
        'rapporteur',
        'maitre_stage',
        'structure_stage',
        'created_by',
        'diplome_retirant',
        'diplome_nom_retirant',
        'diplome_contact_retirant',
        'diplome_champ_libre_libelle',
        'diplome_champ_libre_valeur',
        'diplome_retrait_document_id',
        'diplome_date_retrait',
        'diplome_retrait_enregistre_par_id',
        // Rattachement au dossier de l'étudiant (suivi des étudiants, 07/12/2026).
        'etudiant_id',
        'diplome_retrait_enregistre_le',
        'attestation_succes_retirant',
        'attestation_succes_nom_retirant',
        'attestation_succes_contact_retirant',
        'attestation_succes_champ_libre_libelle',
        'attestation_succes_champ_libre_valeur',
        'attestation_succes_retrait_document_id',
        'attestation_succes_date_retrait',
        'attestation_succes_retrait_enregistre_par_id',
        'attestation_succes_retrait_enregistre_le',
    ];

    protected function casts(): array
    {
        return [
            'date_soutenance' => 'date',
            'date_naissance' => 'date',
            'moyenne' => 'decimal:2',
            'diplome_date_retrait' => 'date',
            'diplome_retrait_enregistre_le' => 'datetime',
            'attestation_succes_date_retrait' => 'date',
            'attestation_succes_retrait_enregistre_le' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class);
    }

    /** Session de soutenance rattachée — facultative, voir le docblock de la classe. */
    public function sessionSoutenance(): BelongsTo
    {
        return $this->belongsTo(SessionSoutenance::class);
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** L'utilisateur connecté qui a SAISI le retrait du diplôme — pas la personne physiquement venue le chercher, voir diplomeRetirantLibelle(). */
    public function diplomeRetraitEnregistrePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diplome_retrait_enregistre_par_id');
    }

    /** Pièce justificative du retrait du diplôme (ex. une procuration) — facultative, voir le docblock de la classe. */
    public function diplomeRetraitDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'diplome_retrait_document_id');
    }

    public function fichiers(): HasMany
    {
        return $this->hasMany(PvSoutenanceFichier::class);
    }

    public function nomComplet(): string
    {
        return trim("{$this->prenoms} {$this->nom}");
    }

    public function niveauLibelle(): string
    {
        return self::NIVEAUX[$this->niveau] ?? $this->niveau;
    }

    /**
     * Classe CSS (voir public/css/style.css, section "PV de soutenance :
     * repères de couleur par niveau") pour afficher ce niveau sous forme de
     * badge coloré plutôt qu'en texte brut — demande explicite du client
     * ("il n'y a pas de point de repère, tout se ressemble"). Un repère
     * visuel rapide entre niveaux, surtout utile dans l'onglet "Tous" de la
     * liste où ils se mélangent (voir resources/views/gestion/pv-soutenances/index.blade.php).
     */
    public function niveauBadgeClasse(): string
    {
        return array_key_exists($this->niveau, self::NIVEAUX) ? 'bg-niveau-'.$this->niveau : 'text-bg-secondary';
    }

    public function decisionLibelle(): string
    {
        return self::DECISIONS[$this->decision_jury] ?? $this->decision_jury;
    }

    public function mentionLibelle(): string
    {
        return self::MENTIONS[$this->mention] ?? $this->mention;
    }

    /** Le diplôme a-t-il été physiquement retiré ? Basé sur diplome_date_retrait plutôt qu'un booléen dédié : renseignée <=> retiré. */
    public function estDiplomeRetire(): bool
    {
        return $this->diplome_date_retrait !== null;
    }

    /** "L'étudiant lui-même" ou le nom précisé pour "Une autre personne" — null si le diplôme n'a pas encore été retiré. */
    public function diplomeRetirantLibelle(): ?string
    {
        if ($this->diplome_retirant === self::RETIRANT_AUTRE) {
            return $this->diplome_nom_retirant ?: 'Autre personne (nom non précisé)';
        }

        if ($this->diplome_retirant === self::RETIRANT_ETUDIANT) {
            return self::RETIRANTS[self::RETIRANT_ETUDIANT];
        }

        return null;
    }

    /** L'utilisateur connecté qui a SAISI le retrait de l'attestation de succès — EXACT MIROIR de diplomeRetraitEnregistrePar(). */
    public function attestationSuccesRetraitEnregistrePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attestation_succes_retrait_enregistre_par_id');
    }

    /** Pièce justificative du retrait de l'attestation de succès — EXACT MIROIR de diplomeRetraitDocument(). */
    public function attestationSuccesRetraitDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'attestation_succes_retrait_document_id');
    }

    /** L'attestation de succès a-t-elle été physiquement retirée ? EXACT MIROIR de estDiplomeRetire(). */
    public function estAttestationSuccesRetiree(): bool
    {
        return $this->attestation_succes_date_retrait !== null;
    }

    /** "L'étudiant lui-même" ou le nom précisé pour "Une autre personne" — null si l'attestation n'a pas encore été retirée. EXACT MIROIR de diplomeRetirantLibelle(). */
    public function attestationSuccesRetirantLibelle(): ?string
    {
        if ($this->attestation_succes_retirant === self::RETIRANT_AUTRE) {
            return $this->attestation_succes_nom_retirant ?: 'Autre personne (nom non précisé)';
        }

        if ($this->attestation_succes_retirant === self::RETIRANT_ETUDIANT) {
            return self::RETIRANTS[self::RETIRANT_ETUDIANT];
        }

        return null;
    }

    /** Dossier de l'étudiant (suivi des étudiants, 07/12/2026) — facultatif. */
    public function etudiant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }
}
