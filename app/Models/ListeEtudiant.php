<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une case de la "Liste des étudiants" — un fichier par combinaison Filière
 * x Niveau x Année académique, voir le docblock de la migration
 * 2026_11_10_000005_create_listes_etudiants_table.php pour le contexte
 * complet. MIROIR volontaire de App\Models\FicheRenseignement (demande
 * explicite du client, "COMME POUR LES FICHES DE RENSEIGNEMENTS... FAIT DE
 * MEME POUR LA GESTION DE LA LISTE DES ETUDIANTS DANS UN ECRAN A PART") :
 * pas de création/suppression de case à la main, uniquement synchronisée
 * automatiquement — voir App\Http\Controllers\ListeEtudiantController, qui
 * ne fait que déposer/retirer le fichier d'une case déjà existante.
 *
 * DIFFÉRENCE avec "Fiches de renseignement" : pas de référentiel "Types"
 * séparé ici (contrairement à App\Models\TypeFicheRenseignement) — une
 * "Liste des étudiants" n'a aucune notion de type, elle se classe
 * directement sur TROIS référentiels déjà existants (Filière/Niveau/Année
 * académique, confirmé par le client lors d'une question de clarification),
 * d'où TROIS points de synchronisation ci-dessous au lieu d'un seul —
 * respectivement appelés depuis App\Models\Filiere::booted()/Niveau::
 * booted()/AnneeAcademique::booted() pour une NOUVELLE filière/un NOUVEAU
 * niveau/une NOUVELLE année académique.
 *
 * Pas de `SoftDeletes` (même principe que App\Models\FicheRenseignement) :
 * une case n'est jamais supprimée individuellement, seul son fichier peut
 * être retiré (elle reste alors vide, disponible pour un nouveau dépôt).
 */
class ListeEtudiant extends Model
{
    use HasFactory;

    protected $table = 'listes_etudiants';

    protected $fillable = [
        'filiere_id',
        'niveau_id',
        'annee_academique_id',
        'document_id',
        'created_by',
    ];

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

    /**
     * `withTrashed()` — voir le docblock de
     * 2026_11_10_000006_migrer_documents_liste_etudiants.php : une case
     * migrée depuis un document déjà à la corbeille avant que LISTE_ETUDIANTS
     * ne rejoigne App\Support\TypesEcranDedie doit rester consultable ici
     * (lecture seule en pratique, cet écran n'ayant pas de corbeille propre),
     * plutôt que de pointer vers un document devenu invisible partout
     * ailleurs.
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function estRemplie(): bool
    {
        return $this->document_id !== null;
    }

    /** "{filière} — {niveau} — {année}", pour l'affichage — un champ absent (case migrée depuis un ancien document incomplet, voir le docblock de la migration de backfill) est simplement omis plutôt que d'afficher un tiret. */
    public function libelle(): string
    {
        return collect([$this->filiere?->libelle, $this->niveau?->libelle, $this->anneeAcademique?->libelle])
            ->filter()
            ->implode(' — ') ?: 'Liste des étudiants';
    }

    /**
     * Crée les cases manquantes pour CETTE filière, sur chaque niveau et
     * chaque année académique actifs — pendant de synchroniserPourNiveau()/
     * synchroniserPourAnneeAcademique() ci-dessous, appelée depuis
     * App\Models\Filiere::booted() pour une NOUVELLE filière.
     */
    public static function synchroniserPourFiliere(Filiere $filiere): void
    {
        Niveau::query()->where('actif', true)->get()->each(
            fn (Niveau $niveau) => AnneeAcademique::query()->where('actif', true)->get()->each(
                fn (AnneeAcademique $annee) => self::creerSiAbsente($filiere, $niveau, $annee)
            )
        );
    }

    /** Pendant ci-dessus pour un NOUVEAU niveau — appelée depuis App\Models\Niveau::booted(). */
    public static function synchroniserPourNiveau(Niveau $niveau): void
    {
        Filiere::query()->where('actif', true)->get()->each(
            fn (Filiere $filiere) => AnneeAcademique::query()->where('actif', true)->get()->each(
                fn (AnneeAcademique $annee) => self::creerSiAbsente($filiere, $niveau, $annee)
            )
        );
    }

    /** Pendant ci-dessus pour une NOUVELLE année académique — appelée depuis App\Models\AnneeAcademique::booted(). */
    public static function synchroniserPourAnneeAcademique(AnneeAcademique $anneeAcademique): void
    {
        Filiere::query()->where('actif', true)->get()->each(
            fn (Filiere $filiere) => Niveau::query()->where('actif', true)->get()->each(
                fn (Niveau $niveau) => self::creerSiAbsente($filiere, $niveau, $anneeAcademique)
            )
        );
    }

    /**
     * Filet de sécurité — même principe défensif que
     * App\Http\Controllers\FicheRenseignementController::index() (rejouée à
     * chaque affichage de l'écran, idempotente) : synchronise TOUTES les
     * combinaisons Filière x Niveau x Année académique actives d'un coup,
     * couvre toute combinaison apparue par un chemin qui contourne les trois
     * hooks ci-dessus (restauration d'une sauvegarde, filière/niveau/année
     * réactivé après avoir été désactivé, import, ou donnée créée avant
     * l'introduction de cet écran).
     */
    public static function synchroniserToutesLesCases(): void
    {
        Filiere::query()->where('actif', true)->get()->each(
            fn (Filiere $filiere) => self::synchroniserPourFiliere($filiere)
        );
    }

    protected static function creerSiAbsente(Filiere $filiere, Niveau $niveau, AnneeAcademique $anneeAcademique): void
    {
        self::query()->firstOrCreate([
            'filiere_id' => $filiere->id,
            'niveau_id' => $niveau->id,
            'annee_academique_id' => $anneeAcademique->id,
        ]);
    }
}
