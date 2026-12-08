<?php

namespace App\Support\Etudiants;

use App\Models\Attestation;
use App\Models\Etudiant;
use App\Models\PvSoutenance;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Rattachement des PV de soutenance et des attestations au dossier d'un
 * étudiant (suivi des étudiants, 07/12/2026).
 *
 * Les PV et les attestations ont toujours enregistré le titulaire en TEXTE
 * (nom, prénoms...). Pour les relier à un dossier sans jamais se tromper,
 * on ne rattache QUE les correspondances certaines :
 *  - mêmes nom + prénoms, une fois simplifiés (majuscules, accents,
 *    espaces, ordre des prénoms ignorés) ;
 *  - ET un seul dossier étudiant porte ce nom (un homonyme = pas de
 *    rattachement automatique) ;
 *  - ET, quand les deux dates de naissance sont connues, elles sont égales.
 * Tout le reste se rattache à la main (fiche du PV / de l'attestation).
 * Un PV ou une attestation déjà rattaché n'est jamais modifié.
 */
class Rattachement
{
    /** Nom + prénoms simplifiés, prénoms triés : « KABORE W. Ezechias » = « kabore ezechias w ». */
    public static function cle(?string $nom, ?string $prenoms): string
    {
        $mots = fn (?string $texte) => collect(preg_split('/[^a-z0-9]+/', strtolower(Str::ascii((string) $texte))))
            ->filter(fn ($mot) => $mot !== '')
            ->values();

        return trim($mots($nom)->implode(' ').' | '.$mots($prenoms)->sort()->implode(' '));
    }

    /** Clé pour un « nom complet » en un seul champ (titulaire d'attestation) : tous les mots, triés. */
    public static function cleNomComplet(?string $nomComplet): string
    {
        return collect(preg_split('/[^a-z0-9]+/', strtolower(Str::ascii((string) $nomComplet))))
            ->filter(fn ($mot) => $mot !== '')
            ->sort()
            ->implode(' ');
    }

    /**
     * Rattache les PV et attestations libres qui correspondent à CET étudiant.
     *
     * @return array{pv: int, attestations: int}
     */
    public static function pourEtudiant(Etudiant $etudiant): array
    {
        $cle = self::cle($etudiant->nom, $etudiant->prenoms);
        $cleComplete = self::cleNomComplet($etudiant->nom.' '.$etudiant->prenoms);

        if ($cle === ' | ' || self::homonymes($etudiant)) {
            return ['pv' => 0, 'attestations' => 0];
        }

        $pv = PvSoutenance::query()->whereNull('etudiant_id')->get()
            ->filter(fn (PvSoutenance $p) => self::cle($p->nom, $p->prenoms) === $cle && self::datesCompatibles($etudiant, $p))
            ->each(fn (PvSoutenance $p) => $p->forceFill(['etudiant_id' => $etudiant->id])->saveQuietly());

        $attestations = Attestation::query()->whereNull('etudiant_id')->whereNotNull('nom_titulaire')->get()
            ->filter(fn (Attestation $a) => self::cleNomComplet($a->nom_titulaire) === $cleComplete)
            ->each(fn (Attestation $a) => $a->forceFill(['etudiant_id' => $etudiant->id])->saveQuietly());

        return ['pv' => $pv->count(), 'attestations' => $attestations->count()];
    }

    /**
     * Passage global (après un import, ou depuis la commande
     * ingridd:rattacher-etudiants) : tous les PV/attestations libres.
     *
     * @return array{pv: int, attestations: int, ambigus: int}
     */
    public static function tout(): array
    {
        $parCle = Etudiant::query()->get(['id', 'nom', 'prenoms', 'date_naissance'])
            ->groupBy(fn (Etudiant $e) => self::cle($e->nom, $e->prenoms));
        $parCleComplete = Etudiant::query()->get(['id', 'nom', 'prenoms'])
            ->groupBy(fn (Etudiant $e) => self::cleNomComplet($e->nom.' '.$e->prenoms));

        $resultat = ['pv' => 0, 'attestations' => 0, 'ambigus' => 0];

        foreach (PvSoutenance::query()->whereNull('etudiant_id')->cursor() as $pv) {
            $candidats = self::uniquement($parCle->get(self::cle($pv->nom, $pv->prenoms)));

            if ($candidats === null) {
                $resultat['ambigus'] += $parCle->has(self::cle($pv->nom, $pv->prenoms)) ? 1 : 0;

                continue;
            }

            if (self::datesCompatibles($candidats, $pv)) {
                $pv->forceFill(['etudiant_id' => $candidats->id])->saveQuietly();
                $resultat['pv']++;
            }
        }

        foreach (Attestation::query()->whereNull('etudiant_id')->whereNotNull('nom_titulaire')->cursor() as $attestation) {
            $candidat = self::uniquement($parCleComplete->get(self::cleNomComplet($attestation->nom_titulaire)));

            if ($candidat === null) {
                $resultat['ambigus'] += $parCleComplete->has(self::cleNomComplet($attestation->nom_titulaire)) ? 1 : 0;

                continue;
            }

            $attestation->forceFill(['etudiant_id' => $candidat->id])->saveQuietly();
            $resultat['attestations']++;
        }

        return $resultat;
    }

    protected static function homonymes(Etudiant $etudiant): bool
    {
        $cle = self::cle($etudiant->nom, $etudiant->prenoms);

        // Tous les dossiers sont comparés (accents et majuscules ignorés par
        // la clé, ce qu'un simple LIKE en base ne garantit pas) : quelques
        // milliers de lignes, deux colonnes — négligeable.
        return Etudiant::query()
            ->where('id', '!=', $etudiant->id)
            ->get(['id', 'nom', 'prenoms'])
            ->contains(fn (Etudiant $autre) => self::cle($autre->nom, $autre->prenoms) === $cle);
    }

    /** @param  Collection<int, Etudiant>|null  $groupe */
    protected static function uniquement(?Collection $groupe): ?Etudiant
    {
        return $groupe !== null && $groupe->count() === 1 ? $groupe->first() : null;
    }

    protected static function datesCompatibles(Etudiant $etudiant, PvSoutenance $pv): bool
    {
        if (! $etudiant->date_naissance || ! $pv->date_naissance) {
            return true;
        }

        return $etudiant->date_naissance->isSameDay($pv->date_naissance);
    }
}
