<?php

namespace App\Support\Sauvegardes;

use RuntimeException;

/**
 * Verrou + état de l'opération de sauvegarde/restauration en cours —
 * refonte des sauvegardes (07/12/2026).
 *
 * Pourquoi : une sauvegarde complète (base + tous les documents) prend du
 * temps. Lancée DANS la requête web (ancien fonctionnement), elle dépassait
 * les limites de temps de l'hébergeur ; la requête était coupée, et
 * l'utilisateur se retrouvait sur une page d'erreur ou déconnecté. Désormais
 * l'opération tourne APRÈS l'envoi de la réponse, et cette classe :
 *
 *  - empêche deux opérations simultanées (deux clics, ou la sauvegarde
 *    automatique pendant une sauvegarde manuelle) grâce à un verrou de
 *    fichier (flock) — libéré AUTOMATIQUEMENT par le système si le
 *    processus meurt, donc jamais de verrou « coincé » ;
 *  - garde l'état (en cours / réussie / échec + message) dans un petit
 *    fichier JSON, que l'écran Sauvegardes interroge toutes les quelques
 *    secondes pour afficher la progression ;
 *  - détecte une opération interrompue (état « en cours » mais verrou
 *    libre : le processus a été tué par l'hébergeur).
 *
 * Volontairement sans dépendance à Laravel (testable seule).
 */
class EtatOperation
{
    /** @var resource|null */
    protected $verrou = null;

    public function __construct(protected string $dossier)
    {
        if (! is_dir($dossier) && ! @mkdir($dossier, 0755, true) && ! is_dir($dossier)) {
            throw new RuntimeException("Dossier des sauvegardes inaccessible : {$dossier}");
        }
    }

    /**
     * Prend le verrou et marque l'opération « en cours ».
     *
     * @throws RuntimeException si une autre opération est déjà en cours
     */
    public function demarrer(string $operation, string $libelle, ?string $par = null): void
    {
        $verrou = fopen($this->cheminVerrou(), 'c');

        if (! $verrou || ! flock($verrou, LOCK_EX | LOCK_NB)) {
            if ($verrou) {
                fclose($verrou);
            }

            $etat = $this->lire();
            $enCours = $etat['libelle'] ?? 'une autre opération';

            throw new RuntimeException("Une opération est déjà en cours ({$enCours}). Patientez jusqu'à la fin avant d'en lancer une nouvelle.");
        }

        $this->verrou = $verrou;

        $this->ecrire([
            'operation' => $operation,
            'libelle' => $libelle,
            'statut' => 'en_cours',
            'etape' => 'Démarrage...',
            'debut' => date(DATE_ATOM),
            'fin' => null,
            'message' => null,
            'fichier' => null,
            'par' => $par,
        ]);
    }

    public function etape(string $etape): void
    {
        $etat = $this->lire();
        $etat['etape'] = $etape;
        $this->ecrire($etat);
    }

    public function terminer(bool $succes, string $message, ?string $fichier = null): void
    {
        $etat = $this->lire();
        $etat['statut'] = $succes ? 'reussi' : 'echec';
        $etat['etape'] = null;
        $etat['fin'] = date(DATE_ATOM);
        $etat['message'] = $message;
        $etat['fichier'] = $fichier;
        $this->ecrire($etat);

        $this->liberer();
    }

    public function liberer(): void
    {
        if ($this->verrou) {
            flock($this->verrou, LOCK_UN);
            fclose($this->verrou);
            $this->verrou = null;
        }
    }

    public function detientLeVerrou(): bool
    {
        return $this->verrou !== null;
    }

    /** Une opération tourne-t-elle réellement en ce moment (n'importe quel processus) ? */
    public function operationEnCours(): bool
    {
        if ($this->verrou) {
            return true;
        }

        $verrou = @fopen($this->cheminVerrou(), 'c');

        if (! $verrou) {
            return false;
        }

        $libre = flock($verrou, LOCK_EX | LOCK_NB);

        if ($libre) {
            flock($verrou, LOCK_UN);
        }

        fclose($verrou);

        return ! $libre;
    }

    /**
     * État à afficher. Une opération notée « en cours » dont le verrou est
     * libre a été interrompue (processus tué) : elle est marquée en échec.
     *
     * @return array<string, mixed>|null
     */
    public function etat(): ?array
    {
        $etat = $this->lire();

        if ($etat === [] ) {
            return null;
        }

        if (($etat['statut'] ?? null) === 'en_cours' && ! $this->operationEnCours()) {
            $etat['statut'] = 'echec';
            $etat['fin'] = date(DATE_ATOM);
            $etat['interrompue'] = true;
            $etat['message'] = "L'opération a été interrompue avant la fin (le serveur a probablement arrêté le traitement : durée maximale ou mémoire dépassée). "
                .'Dernière étape atteinte : '.($etat['etape'] ?? 'inconnue').'.';
            $etat['etape'] = null;
            $this->ecrire($etat);
        }

        return $etat;
    }

    /** @return array<string, mixed> */
    protected function lire(): array
    {
        $chemin = $this->cheminEtat();

        if (! is_file($chemin)) {
            return [];
        }

        $donnees = json_decode((string) @file_get_contents($chemin), true);

        return is_array($donnees) ? $donnees : [];
    }

    /** @param  array<string, mixed>  $etat */
    protected function ecrire(array $etat): void
    {
        // Écriture atomique (fichier temporaire + renommage) : l'écran qui
        // interroge l'état ne lit jamais un fichier à moitié écrit.
        $temporaire = $this->cheminEtat().'.'.getmypid().'.tmp';
        file_put_contents($temporaire, json_encode($etat, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if (! @rename($temporaire, $this->cheminEtat())) {
            // Windows : rename() échoue si la cible existe déjà et est ouverte.
            @copy($temporaire, $this->cheminEtat());
            if (is_file($temporaire)) {
                @unlink($temporaire);
            }
        }
    }

    protected function cheminEtat(): string
    {
        return $this->dossier.DIRECTORY_SEPARATOR.'.operation.json';
    }

    protected function cheminVerrou(): string
    {
        return $this->dossier.DIRECTORY_SEPARATOR.'.operation.lock';
    }
}
