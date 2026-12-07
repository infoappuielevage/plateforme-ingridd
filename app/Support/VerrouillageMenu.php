<?php

namespace App\Support;

use App\Models\Parametre;

/**
 * Verrouillage de menu — demande explicite du client ("integre l'option
 * verrouillage de menue dans l'admin pour me permettre de verrouiller un
 * menu (un menu verrouiller est visible mais innaccessible)"). DÉLIBÉRÉMENT
 * INDÉPENDANT de App\Support\ResourceAccess::can() : can() retourne TOUJOURS
 * vrai pour le rôle admin (garde-fou documenté, voir son docblock) ET sert
 * aussi à décider si un lien de menu doit être AFFICHÉ dans la barre latérale
 * — y accrocher ce verrou y aurait AUSSI masqué le lien, ce qui contredit
 * exactement l'exigence du client ("visible mais inaccessible"). Un menu
 * verrouillé reste donc listé normalement dans la sidebar, mais toute
 * tentative d'accéder à son écran — y compris pour l'administrateur qui a
 * posé le verrou lui-même (demande explicite du client, confirmée via
 * AskUserQuestion : "Oui, même l'administrateur") — retombe sur la vue
 * dédiée resources/views/gestion/menu-verrouille.blade.php, appliquée par
 * App\Http\Middleware\VerifierMenuNonVerrouille.
 *
 * Ce middleware est posé UNE SEULE FOIS sur le groupe `web` global
 * (bootstrap/app.php, même principe que App\Http\Middleware\
 * RejeterUtilisateurBloque) plutôt que répété sur chacun des ~50 groupes de
 * routes gestion.* dans routes/web.php : il retrouve lui-même la ressource
 * concernée à partir du NOM de la route courante (voir
 * ressourcePourRoute() ci-dessous), donc verrouille correctement tout
 * nouvel écran ajouté plus tard SANS modifier ce fichier ni routes/web.php,
 * à condition que son nom de route suive la convention déjà universelle
 * "gestion.{segment}.*" (vérifiée route par route dans routes/web.php avant
 * d'écrire cette classe — jamais supposée, même principe que
 * App\Support\CorbeillesGlobales::action(), voir son docblock : aucune
 * convention de nommage n'est fiable à 100 % dans cette base de code).
 */
class VerrouillageMenu
{
    /**
     * Ressources App\Support\ResourceAccess::RESSOURCES qui ne correspondent
     * à AUCUN écran propre (droits "logiques" uniquement — historique en
     * lecture seule, geste de verrouillage de document, alerte RH) : jamais
     * proposées dans Administration > Paramètres > Verrouillage des menus,
     * les verrouiller n'aurait aucun effet (aucune route nommée
     * "gestion.{cle}.*" ne leur correspond).
     */
    public const NON_VERROUILLABLES = ['audit_logs', 'verrouillage_documents', 'alertes_rh'];

    /**
     * Exceptions où le premier segment du nom de route ne correspond PAS
     * directement (à la casse tiret/underscore près) à une clé
     * ResourceAccess::RESSOURCES — vérifiées une par une dans routes/web.php
     * avant d'écrire cette classe, jamais devinées.
     */
    protected const CORRESPONDANCE_SEGMENT = [
        'types-fiche-renseignement' => 'types_fiches_renseignement',
        'canevas-memoire' => 'canevas_memoires',
        'sortie-etude' => 'sorties_etude',
        'bilan-cours-soir' => 'bilans_cours_soir',
        'impots' => 'dossier_impots',
    ];

    /**
     * Premier segment de route (après "gestion.") qui ne correspond à AUCUNE
     * ressource ResourceAccess — écrans d'administration réservés en dur au
     * rôle admin (voir leurs contrôleurs respectifs, abort_unless(... ===
     * User::ROLE_ADMIN)), jamais soumis à ResourceAccess::can() non plus :
     * jamais verrouillables par ce mécanisme. "parametres" DOIT rester ici :
     * l'administrateur doit TOUJOURS pouvoir rouvrir cet écran pour
     * déverrouiller ce qu'il vient de verrouiller ailleurs.
     */
    protected const SEGMENTS_NON_VERROUILLABLES = [
        'profil', 'notifications', 'parametres', 'sauvegardes', 'corbeilles',
        'maintenance', 'mises-a-jour', 'roles', 'utilisateurs',
        // Nouvel écran (voir App\Http\Controllers\FichiersTemporairesController) :
        // même raisonnement que les autres entrées ci-dessus, aucune
        // ressource ResourceAccess ne lui correspond.
        'fichiers-temporaires',
        // Écran « Données de démonstration » (07/12/2026), réservé en dur à
        // l'administrateur — voir App\Http\Controllers\DonneesDemoController.
        'donnees-demo',
    ];

    /** Vrai si la ressource $ressource est actuellement verrouillée (voir App\Models\Parametre::menusVerrouillesEffectifs()). */
    public static function estVerrouille(string $ressource): bool
    {
        if (! Parametre::estDisponible()) {
            return false;
        }

        return in_array($ressource, Parametre::actuel()->menusVerrouillesEffectifs(), true);
    }

    /**
     * Retrouve la clé ResourceAccess::RESSOURCES concernée par la route
     * nommée $nomRoute (ex. "gestion.attestations.index" -> "attestations")
     * — ou null si cette route ne correspond à aucune ressource
     * verrouillable (écran d'administration, route hors "gestion.*",
     * segment inconnu...). Utilisée par App\Http\Middleware\
     * VerifierMenuNonVerrouille.
     *
     * @param  array<string, mixed>  $parametresRoute  Paramètres résolus de la route courante (voir Illuminate\Routing\Route::parameters()).
     */
    public static function ressourcePourRoute(?string $nomRoute, array $parametresRoute = []): ?string
    {
        if (! $nomRoute || ! str_starts_with($nomRoute, 'gestion.')) {
            return null;
        }

        $segment = explode('.', substr($nomRoute, strlen('gestion.')))[0] ?? '';

        if ($segment === '' || in_array($segment, self::SEGMENTS_NON_VERROUILLABLES, true)) {
            return null;
        }

        // Un seul contrôleur sert PLUSIEURS ressources distinctes selon un
        // paramètre de route — voir App\Http\Controllers\ConseilController/
        // ReferentielController, même distinction que App\Support\
        // CorbeillesGlobales::ecransSimples() pour ces deux mêmes écrans.
        if ($segment === 'conseils') {
            return match ($parametresRoute['typeConseil'] ?? null) {
                'scientifique' => 'conseil_scientifique',
                'etablissement' => 'conseil_etablissement',
                default => null,
            };
        }

        if ($segment === 'referentiels') {
            return match ($parametresRoute['referentiel'] ?? null) {
                'filieres' => 'filieres',
                'niveaux' => 'niveaux',
                'annees-academiques' => 'annees_academiques',
                // Quatrième référentiel servi par ce même contrôleur (voir
                // ReferentielController::DEFINITIONS/'grades') — découvert en
                // vérifiant routes/web.php avant d'écrire cette classe,
                // jamais supposé.
                'grades' => 'grades',
                default => null,
            };
        }

        $cle = self::CORRESPONDANCE_SEGMENT[$segment] ?? str_replace('-', '_', $segment);

        return array_key_exists($cle, ResourceAccess::RESSOURCES) ? $cle : null;
    }

    /**
     * Liste des ressources proposées dans Administration > Paramètres >
     * Verrouillage des menus — toutes celles de ResourceAccess::RESSOURCES
     * sauf NON_VERROUILLABLES ci-dessus, dans le même ordre (déjà groupé
     * par thème, voir le docblock de ResourceAccess::RESSOURCES).
     *
     * @return array<string, string>
     */
    public static function ressourcesVerrouillables(): array
    {
        return array_diff_key(ResourceAccess::RESSOURCES, array_flip(self::NON_VERROUILLABLES));
    }
}
