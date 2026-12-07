<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\User;
use App\Support\TypesFichiers;
use App\Support\VerrouillageMenu;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Réglages de la plateforme (une seule ligne en base, voir App\Models\Parametre)
 * — remplace App\Filament\Pages\Parametres. Réservé en dur au rôle admin, comme
 * la page Filament d'origine (pas de clé ResourceAccess ici : certains de ces
 * réglages, en particulier la rétention de l'historique, ne doivent jamais
 * pouvoir être accordés à un rôle par une simple mauvaise configuration des
 * permissions).
 *
 * Demande explicite du client ("je ne veux pas que tout soit sur la même
 * page") : cet écran, auparavant un unique formulaire géant, est désormais
 * découpé en sections indépendantes (voir self::SECTIONS), chacune avec son
 * propre sous-menu, son propre <form> et son propre enregistrement — plutôt
 * que de valider/réenregistrer TOUS les réglages à chaque sauvegarde, y
 * compris ceux qu'on ne regardait pas. Toujours une seule ligne/un seul
 * modèle Parametre en base (aucun changement de schéma) : seules la
 * présentation et la validation sont scindées par section.
 */
class ParametresController extends Controller
{
    /**
     * Clé de section => libellé affiché dans le sous-menu (voir
     * resources/views/gestion/parametres/index.blade.php). L'ORDRE de ce
     * tableau est celui du sous-menu.
     *
     * 'corbeille'/'sauvegardes' : libellés volontairement DIFFÉRENTS de
     * "Corbeilles"/"Sauvegardes", les deux écrans de même nom du groupe
     * "Administration" juste au-dessus dans la sidebar (voir
     * resources/views/layouts/gestion.blade.php, routes gestion.corbeilles.*
     * / gestion.sauvegardes.*) — demande explicite du client ("les
     * corbeilles et les sauvegardes sont deux fois dans le menu... ça porte
     * confusion") : ces deux-ci sont de simples RÉGLAGES (purge automatique/
     * fréquence de sauvegarde), pas les écrans d'action eux-mêmes, d'où un
     * libellé qui commence par un mot différent plutôt qu'un simple
     * sous-titre entre parenthèses (ex. l'ancien "Corbeilles (purge
     * automatique)", encore trop proche visuellement de "Corbeilles" en
     * lecture rapide dans une liste verticale).
     */
    public const SECTIONS = [
        'identite' => "Identité de l'application",
        'fichiers' => 'Fichiers & uploads',
        // Réorganisation du 07/12/2026 (demande du client) : 5 pages au lieu
        // de 9 — « Doctorat » devient « Scolarité » (prête pour les futurs
        // réglages du suivi des étudiants), les deux verrouillages sont
        // réunis, le serveur mail et la conservation de l'historique aussi.
        'scolarite' => 'Scolarité',
        'verrouillages' => 'Verrouillages',
        'messagerie' => 'Messagerie & historique',
    ];

    /**
     * Formulaires enregistrables (clé de update()) => où revenir après
     * l'enregistrement : une page de SECTIONS, ou une route (réglages
     * affichés sur l'écran qu'ils concernent : Sauvegardes, Corbeilles).
     * Les anciennes adresses (…/parametres/doctorat, /menus…) redirigent
     * vers la page qui contient désormais leur formulaire.
     */
    public const FORMULAIRES = [
        'identite' => 'identite',
        'fichiers' => 'fichiers',
        'doctorat' => 'scolarite',
        'verrouillage' => 'verrouillages',
        'menus' => 'verrouillages',
        'mail' => 'messagerie',
        'historique' => 'messagerie',
        'sauvegardes' => 'route:gestion.sauvegardes.index',
        'corbeille' => 'route:gestion.corbeilles.index',
    ];

    public function index(?string $section = null): View|RedirectResponse
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        // Ancienne adresse d'un formulaire déplacé : redirection vers sa page.
        if ($section !== null && ! array_key_exists($section, self::SECTIONS) && array_key_exists($section, self::FORMULAIRES)) {
            return redirect($this->destination($section));
        }

        $section = $this->sectionValide($section);

        return view('gestion.parametres.index', [
            'parametres' => Parametre::actuel(),
            'familles' => TypesFichiers::optionsPourFormulaire(),
            // Uniquement utile à la section "verrouillage" (voir le @case
            // correspondant dans la vue), mais sans coût réel à charger à
            // chaque affichage — même principe que "familles" ci-dessus,
            // utilisée uniquement par la section "fichiers".
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
            // Idem : uniquement calculé pour la section "verrouillage" (4
            // requêtes COUNT supplémentaires, inutiles sur les 6 autres
            // sections) — voir statistiquesVerrouillage() ci-dessous.
            'statistiquesVerrouillage' => $section === 'verrouillages' ? $this->statistiquesVerrouillage() : null,
            // Uniquement utile à la section "menus" — voir le @case
            // correspondant dans la vue.
            'ressourcesVerrouillables' => $section === 'verrouillages' ? VerrouillageMenu::ressourcesVerrouillables() : null,
            'section' => $section,
        ]);
    }

    /**
     * Compteurs affichés en haut de la section "Verrouillage des documents"
     * — demande explicite du client ("améliore-la, de part ses
     * fonctionnalités et son design") : l'administration voit d'un coup
     * d'œil combien de documents sont concernés par chaque mécanisme, avant
     * de modifier les seuils. Reproduit en SQL la même logique que
     * App\Support\Verrouillage::estVerrouille() (manuel > seuils
     * automatiques > déverrouillage explicite), sans jamais charger les
     * documents eux-mêmes.
     *
     * Le seuil "par année académique" (comparaison lexicographique sur
     * `libelle`, voir Verrouillage::bloqueParAnnee()) est résolu via une
     * liste d'identifiants pré-calculée plutôt qu'une jointure SQL brute —
     * plus simple à lire et le référentiel des années académiques est de
     * toute façon minuscule.
     */
    protected function statistiquesVerrouillage(): array
    {
        $parametres = Parametre::actuel();

        $anneesConcernees = [];
        if ($parametres->verrouillage_annee_academique_id) {
            $seuil = AnneeAcademique::find($parametres->verrouillage_annee_academique_id);
            if ($seuil) {
                $anneesConcernees = AnneeAcademique::query()
                    ->where('libelle', '<=', $seuil->libelle)
                    ->pluck('id')
                    ->all();
            }
        }

        $seuilDate = $parametres->verrouillage_date;

        // Aucun des deux seuils actif : pas la peine d'interroger la base,
        // la réponse est 0 (et surtout, un where() sans condition à
        // l'intérieur matcherait TOUT — à éviter).
        $verrouillesAutomatiquement = 0;
        if ($anneesConcernees || $seuilDate) {
            $verrouillesAutomatiquement = Document::query()
                ->whereNull('verrouille_le')
                ->whereNull('deverrouille_le')
                ->where(function ($requete) use ($anneesConcernees, $seuilDate) {
                    if ($anneesConcernees) {
                        $requete->orWhereIn('annee_academique_id', $anneesConcernees);
                    }
                    if ($seuilDate) {
                        $requete->orWhere('created_at', '<', $seuilDate);
                    }
                })
                ->count();
        }

        return [
            'total' => Document::query()->count(),
            'manuel' => Document::query()->whereNotNull('verrouille_le')->count(),
            'automatique' => $verrouillesAutomatiquement,
            'derogations' => Document::query()->whereNotNull('deverrouille_le')->count(),
        ];
    }

    public function update(Request $request, string $section): RedirectResponse
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        abort_unless(array_key_exists($section, self::FORMULAIRES), 404);
        $parametres = Parametre::actuel();

        match ($section) {
            'identite' => $this->enregistrerIdentite($request, $parametres),
            'fichiers' => $this->enregistrerFichiers($request, $parametres),
            'doctorat' => $this->enregistrerDoctorat($request, $parametres),
            'historique' => $this->enregistrerHistorique($request, $parametres),
            'corbeille' => $this->enregistrerCorbeille($request, $parametres),
            'verrouillage' => $this->enregistrerVerrouillage($request, $parametres),
            'menus' => $this->enregistrerMenus($request, $parametres),
            'sauvegardes' => $this->enregistrerSauvegardes($request, $parametres),
            'mail' => $this->enregistrerMail($request, $parametres),
        };

        Parametre::oublierCache();

        return redirect($this->destination($section))
            ->with('succes', 'Paramètres enregistrés.');
    }

    /**
     * Une clé de section inconnue (URL modifiée à la main, lien gardé en
     * favori d'une version antérieure...) retombe silencieusement sur la
     * première section plutôt que de lever une 404 — même tolérance que
     * Parametre::actuel() ailleurs sur cet écran.
     */
    /** Adresse de la page (ou de l'écran) qui affiche le formulaire $formulaire. */
    protected function destination(string $formulaire): string
    {
        $cible = self::FORMULAIRES[$formulaire] ?? array_key_first(self::SECTIONS);

        return str_starts_with($cible, 'route:')
            ? route(substr($cible, 6))
            : route('gestion.parametres.index', ['section' => $cible]);
    }

    protected function sectionValide(?string $section): string
    {
        return array_key_exists($section, self::SECTIONS) ? $section : array_key_first(self::SECTIONS);
    }

    protected function enregistrerIdentite(Request $request, Parametre $parametres): void
    {
        $donnees = $request->validate([
            'nom_application' => ['required', 'string', 'max:150'],
            // "svg" volontairement RETIRÉ de la liste (revue de sécurité
            // demandée par le client) : un SVG peut contenir du JavaScript
            // inline, exécuté par le navigateur si le fichier est ouvert
            // directement via son URL publique (voir config/filesystems.php
            // — le logo est stocké sur le disque "public", donc accessible
            // par lien direct) — risque faible ici (upload réservé à
            // l'admin) mais autant l'éliminer simplement.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'couleur_principale' => ['required', 'string', 'max:20'],
        ]);

        $ancienLogo = null;

        if ($request->hasFile('logo')) {
            $ancienLogo = $parametres->logo;
            $donnees['logo'] = $request->file('logo')->store('logo', 'public');
        } else {
            // Pas de nouveau logo : on garde celui déjà enregistré, jamais
            // touché par ce formulaire (le champ `logo` n'est pas envoyé du
            // tout quand aucun fichier n'est choisi — voir gestion/
            // parametres/index.blade.php).
            unset($donnees['logo']);
        }

        $parametres->fill($donnees)->save();

        if ($ancienLogo) {
            Storage::disk('public')->delete($ancienLogo);
        }
    }

    protected function enregistrerFichiers(Request $request, Parametre $parametres): void
    {
        $donnees = $request->validate([
            'types_fichiers_autorises' => ['required', 'array', 'min:1'],
            'types_fichiers_autorises.*' => ['string', 'in:'.implode(',', TypesFichiers::toutesLesCles())],
            'taille_max_document_mo' => ['required', 'integer', 'min:1', 'max:500'],
            'taille_max_avatar_mo' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $parametres->fill($donnees)->save();
    }

    protected function enregistrerDoctorat(Request $request, Parametre $parametres): void
    {
        $donnees = $request->validate([
            // Nullable : SessionDeliberation::nombreAnneesTheseDoctorat()
            // retombe de toute façon sur 3 si la valeur est vide.
            'nombre_annees_these_doctorat' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        $parametres->fill($donnees)->save();
    }

    protected function enregistrerHistorique(Request $request, Parametre $parametres): void
    {
        $donnees = $request->validate([
            'retention_audit_jours' => ['required', 'integer', 'min:30'],
        ]);

        $parametres->fill($donnees)->save();
    }

    /**
     * Purge automatique de la corbeille — demande explicite du client, voir
     * le docblock de la migration qui ajoute `purge_corbeille_jours` et
     * App\Console\Commands\PurgerCorbeilles. "nullable" (contrairement à
     * `retention_audit_jours`, "required") : laisser ce champ vide
     * DÉSACTIVE la purge automatique plutôt que de retomber sur une valeur
     * par défaut — supprimer définitivement du contenu est irréversible,
     * ça ne doit jamais se déclencher sans que l'administrateur ait
     * explicitement renseigné un nombre de jours. min:7 : même ordre de
     * grandeur que les autres délais de ce type sur cet écran, pour éviter
     * qu'une faute de frappe (ex. "1" au lieu de "100") ne vide la
     * corbeille de tout le monde dès le lendemain.
     */
    protected function enregistrerCorbeille(Request $request, Parametre $parametres): void
    {
        $donnees = $request->validate([
            'purge_corbeille_jours' => ['nullable', 'integer', 'min:7'],
        ]);

        $parametres->fill($donnees)->save();
    }

    /** Voir App\Support\Verrouillage — les deux seuils sont nullable : laisser un champ vide revient à désactiver cette règle-là, l'autre pouvant rester active indépendamment. */
    protected function enregistrerVerrouillage(Request $request, Parametre $parametres): void
    {
        $donnees = $request->validate([
            'verrouillage_annee_academique_id' => ['nullable', 'integer', Rule::exists('annees_academiques', 'id')],
            'verrouillage_date' => ['nullable', 'date'],
        ]);

        $parametres->fill($donnees)->save();
    }

    /**
     * Voir App\Support\VerrouillageMenu — liste à cocher plutôt libre
     * (checkboxes), aucune case cochée par défaut n'est une erreur de
     * validation (laisser la liste entièrement vide revient simplement à ne
     * rien verrouiller) : le champ est donc "nullable", pas "required".
     * `in:` restreint aux seules clés réellement verrouillables (voir
     * VerrouillageMenu::ressourcesVerrouillables()) — une valeur inconnue
     * glissée dans la requête (formulaire modifié à la main) est rejetée
     * plutôt que silencieusement acceptée.
     */
    protected function enregistrerMenus(Request $request, Parametre $parametres): void
    {
        $clesValides = array_keys(VerrouillageMenu::ressourcesVerrouillables());

        $donnees = $request->validate([
            'menus_verrouilles' => ['nullable', 'array'],
            'menus_verrouilles.*' => ['string', 'in:'.implode(',', $clesValides)],
        ]);

        $parametres->fill(['menus_verrouilles' => $donnees['menus_verrouilles'] ?? []])->save();
    }

    protected function enregistrerSauvegardes(Request $request, Parametre $parametres): void
    {
        $donnees = $request->validate([
            'frequence_sauvegarde_auto' => ['required', 'string', 'in:quotidienne,hebdomadaire,mensuelle,annuelle'],
            'retention_sauvegardes_nombre' => ['required', 'integer', 'min:1'],
            'mysqldump_chemin' => ['nullable', 'string', 'max:255'],
            // Refonte des sauvegardes (07/12/2026).
            'frequence_sauvegarde_documents' => ['nullable', 'string', 'in:quotidienne,hebdomadaire,mensuelle,annuelle'],
            'rappel_copie_externe_jours' => ['nullable', 'integer', 'min:0', 'max:365'],
        ]);

        $parametres->fill($donnees)->save();
    }

    protected function enregistrerMail(Request $request, Parametre $parametres): void
    {
        $donnees = $request->validate([
            // Configuration mail (SMTP), voir le docblock de
            // Parametre::appliquerConfigurationMail() — tous nullable :
            // laisser "Hôte SMTP" vide revient à ne pas utiliser ce
            // réglage et continuer avec le fichier .env, exactement comme
            // avant l'ajout de cette section.
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            // "nullable" ici aussi (pas "required_with:mail_host") : un mot
            // de passe déjà enregistré doit pouvoir être conservé SANS le
            // ressaisir à chaque modification des autres réglages mail — le
            // champ laissé vide est ignoré plus bas (unset), même principe
            // que UserController::update() pour le mot de passe d'un compte.
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_encryption' => ['nullable', 'string', 'in:tls,ssl'],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:150'],
        ]);

        // Laissé vide : on ne touche pas au mot de passe SMTP déjà
        // enregistré, comme UserController::update() pour le mot de passe
        // d'un compte (voir le commentaire de la règle de validation
        // ci-dessus).
        if (blank($donnees['mail_password'] ?? null)) {
            unset($donnees['mail_password']);
        }

        $parametres->fill($donnees)->save();
    }
}
