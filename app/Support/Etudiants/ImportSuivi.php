<?php

namespace App\Support\Etudiants;

use App\Http\Controllers\EtudiantController;
use App\Models\Etudiant;
use App\Models\EtudiantParcours;
use App\Models\Filiere;
use App\Support\FichiersExcel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Import du suivi des étudiants (07/12/2026) : un classeur à trois onglets
 * — « Etudiants », « Parcours », « Stages » — (voir modele() et le fichier
 * préparé à partir des bases historiques du client). Un onglet
 * « A corriger » éventuel est ignoré.
 *
 * Règles (validées avec le client : « ne rien créer en double, ne jamais
 * remplacer une information déjà saisie ») :
 *  - Étudiants : par matricule. Inconnu = dossier créé (sans inscription :
 *    les inscriptions annuelles restent gérées à part). Connu = seuls les
 *    champs encore VIDES sont complétés ; nom et prénoms jamais modifiés.
 *    Un matricule dans la corbeille est signalé, jamais restauré.
 *  - Parcours : par étudiant + diplôme + filière. Existant = champs vides
 *    complétés ; sinon créé. Filière inconnue du référentiel = parcours
 *    importé sans filière, code d'origine noté en observation.
 *  - Stages : par étudiant + structure (casse/accents ignorés).
 *  - Ensuite, rattachement automatique des PV et attestations
 *    (correspondances certaines uniquement, voir Rattachement).
 * Une ligne invalide est signalée et ignorée, sans bloquer le reste.
 */
class ImportSuivi
{
    public const COLONNES_ETUDIANTS = [
        'matricule' => ['Matricule', 'Matricules', 'Mle'],
        'nom' => ['Nom', 'Noms'],
        'prenoms' => ['Prénoms', 'Prénom'],
        'sexe' => ['Sexe'],
        'date_naissance' => ['Date de naissance', 'Né le'],
        'lieu_naissance' => ['Lieu de naissance'],
        'nationalite' => ['Nationalité'],
        'telephone' => ['Téléphone', 'Contact', 'Contacts'],
        'telephone_secondaire' => ['Autre téléphone', 'Téléphone 2'],
        'email' => ['E-mail', 'Email', 'Mail'],
        'matricule_bibliotheque' => ['N° bibliothèque', 'Numéro bibliothèque', 'N° lecteur'],
        'annee_entree' => ["Année d'entrée", "Date d'entrée à INGRIDD", "Date d'entrée"],
        'statut_entree' => ["Statut à l'entrée", 'Statut de départ'],
        'situation_actuelle' => ['Situation actuelle', 'Situation'],
        'employeur_actuel' => ['Employeur', 'Employeur actuel', 'Structure'],
    ];

    public const COLONNES_PARCOURS = [
        'matricule' => ['Matricule'],
        'diplome' => ['Diplôme', 'Diplome préparé', 'Cursus'],
        'filiere' => ['Filière', 'Filière (code)'],
        'annee_debut' => ['Année de début', 'Début'],
        'annee_fin' => ['Année de fin', 'Fin'],
        'statut' => ['Statut'],
        'diplome_obtenu' => ['Diplôme obtenu', 'Intitulé du diplôme'],
        'date_soutenance' => ['Date de soutenance'],
        'date_retrait_diplome' => ['Date de retrait du diplôme', 'Date de retrait'],
        'observation' => ['Observation', 'Observations'],
    ];

    public const COLONNES_STAGES = [
        'matricule' => ['Matricule'],
        'structure' => ['Structure', "Structure d'accueil"],
        'lieu' => ['Lieu'],
        'duree' => ['Durée'],
        'date_debut' => ['Début', 'Date de début'],
        'date_fin' => ['Fin', 'Date de fin'],
    ];

    /** @var array<string, int> */
    protected array $resultat = [
        'etudiants_crees' => 0, 'etudiants_completes' => 0,
        'parcours_crees' => 0, 'parcours_completes' => 0,
        'stages_crees' => 0, 'pv_rattaches' => 0, 'attestations_rattachees' => 0,
        // Déjà présents et déjà complets : rien à faire (relance d'un import).
        'etudiants_inchanges' => 0, 'parcours_inchanges' => 0, 'stages_inchanges' => 0,
    ];

    /** @var array<int, string> */
    protected array $erreurs = [];

    /**
     * Résultat de chaque ligne lue (aperçu avant import, 08/12/2026) :
     * onglet, n° de ligne Excel, matricule, nom, résultat (nouveau,
     * complete, inchange, erreur), détail, remarque éventuelle.
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $lignes = [];

    public const RESULTATS = [
        'nouveau' => 'Nouveau',
        'complete' => 'Complété',
        'inchange' => 'Déjà à jour',
        'erreur' => 'Erreur (ignorée)',
    ];

    protected const LIBELLES_CHAMPS = [
        'sexe' => 'sexe', 'date_naissance' => 'date de naissance', 'lieu_naissance' => 'lieu de naissance',
        'nationalite' => 'nationalité', 'telephone' => 'téléphone', 'telephone_secondaire' => 'autre téléphone',
        'email' => 'e-mail', 'matricule_bibliotheque' => 'n° bibliothèque', 'annee_entree' => "année d'entrée",
        'statut_entree' => "statut à l'entrée", 'situation_actuelle' => 'situation', 'employeur_actuel' => 'employeur',
        'annee_debut' => 'année de début', 'annee_fin' => 'année de fin', 'diplome_obtenu' => 'diplôme obtenu',
        'date_soutenance' => 'date de soutenance', 'date_retrait_diplome' => 'retrait du diplôme', 'observation' => 'observation', 'statut' => 'statut (achevé)',
    ];

    /**
     * Aperçu : exécute tout l'import dans une transaction ANNULÉE à la fin —
     * même résultat ligne par ligne que l'import réel, sans rien enregistrer.
     *
     * @return array<string, mixed>
     */
    public function simuler(string $chemin): array
    {
        DB::beginTransaction();

        try {
            return $this->importer($chemin);
        } finally {
            DB::rollBack();
        }
    }

    protected function noter(string $onglet, int $numero, ?string $matricule, ?string $nom, string $resultat, string $detail, ?string $remarque = null): void
    {
        $this->lignes[] = [
            'onglet' => $onglet,
            'ligne' => $numero,
            'matricule' => (string) $matricule,
            'nom' => trim((string) $nom),
            'resultat' => $resultat,
            'detail' => $detail,
            'remarque' => $remarque,
        ];

        if ($resultat === 'erreur') {
            $this->erreurs[] = "{$onglet}, ligne {$numero} : ".lcfirst($detail);
        }
    }

    /** @param  array<string, mixed>  $donnees */
    protected function libellesChamps(array $donnees): string
    {
        return collect(array_keys($donnees))->map(fn ($c) => self::LIBELLES_CHAMPS[$c] ?? $c)->implode(', ');
    }

    /** @var array<string, true> */
    protected array $filieresInconnues = [];

    /** @var array<string, Etudiant> matricule (majuscules) => étudiant */
    protected array $etudiants = [];

    /** @return array{resultat: array<string, int>, erreurs: array<int, string>, filieres_inconnues: array<int, string>} */
    public function importer(string $chemin): array
    {
        @set_time_limit(600);

        $classeur = IOFactory::load($chemin);

        $this->etudiants = Etudiant::query()->get()
            ->keyBy(fn (Etudiant $e) => Str::upper(trim($e->matricule)))
            ->all();

        $this->importerEtudiants(FichiersExcel::lireClasseur($classeur, array_values(self::COLONNES_ETUDIANTS), 'Etudiants'));
        $this->importerParcours(FichiersExcel::lireClasseur($classeur, array_values(self::COLONNES_PARCOURS), 'Parcours'));
        $this->importerStages(FichiersExcel::lireClasseur($classeur, array_values(self::COLONNES_STAGES), 'Stages'));

        $rattachement = Rattachement::tout();
        $this->resultat['pv_rattaches'] = $rattachement['pv'];
        $this->resultat['attestations_rattachees'] = $rattachement['attestations'];

        return [
            'resultat' => $this->resultat,
            'erreurs' => $this->erreurs,
            'filieres_inconnues' => array_keys($this->filieresInconnues),
            'lignes' => $this->lignes,
        ];
    }

    /** @param  array<int, array<int, mixed>>  $lignes */
    protected function importerEtudiants(array $lignes): void
    {
        $corbeille = Etudiant::onlyTrashed()->pluck('matricule')->map(fn ($m) => Str::upper(trim($m)))->flip();
        $controleur = app(EtudiantController::class);

        foreach ($lignes as $numero => $brute) {
            $l = $this->nommer($brute, self::COLONNES_ETUDIANTS);
            $matricule = Str::upper(trim((string) $l['matricule']));

            if ($matricule === '' || trim((string) $l['nom']) === '' || trim((string) $l['prenoms']) === '') {
                $this->noter('Etudiants', $numero, $matricule, $l['nom'].' '.$l['prenoms'], 'erreur', 'Matricule, nom et prénoms sont obligatoires.');

                continue;
            }

            if (isset($corbeille[$matricule])) {
                $this->noter('Etudiants', $numero, $matricule, $l['nom'].' '.$l['prenoms'], 'erreur', "Matricule dans la corbeille — restaurez le dossier puis relancez l'import.");

                continue;
            }

            $donnees = array_filter([
                'sexe' => $this->sexe($l['sexe']),
                'date_naissance' => FichiersExcel::date($l['date_naissance']),
                'lieu_naissance' => $this->texte($l['lieu_naissance'], 150),
                'nationalite' => $this->texte($l['nationalite'], 100),
                'telephone' => $this->texte($l['telephone'], 50),
                'telephone_secondaire' => $this->texte($l['telephone_secondaire'], 50),
                'email' => filter_var(trim((string) $l['email']), FILTER_VALIDATE_EMAIL) ?: null,
                'matricule_bibliotheque' => $this->texte($l['matricule_bibliotheque'], 50),
                'annee_entree' => $this->annee($l['annee_entree']),
                'statut_entree' => $this->valeurListe($l['statut_entree'], Etudiant::STATUTS_ENTREE),
                'situation_actuelle' => $this->valeurListe($l['situation_actuelle'], Etudiant::SITUATIONS),
                'employeur_actuel' => $this->texte($l['employeur_actuel'], 150),
            ], fn ($v) => $v !== null);

            try {
                DB::transaction(function () use ($matricule, $l, $donnees, $controleur, $numero) {
                    $etudiant = $this->etudiants[$matricule] ?? null;

                    if ($etudiant === null) {
                        if (isset($donnees['situation_actuelle']) || isset($donnees['employeur_actuel'])) {
                            $donnees['situation_mise_a_jour_le'] = now()->toDateString();
                        }
                        $etudiant = Etudiant::create($donnees + [
                            'matricule' => $matricule,
                            'nom' => $this->texte($l['nom'], 150),
                            'prenoms' => $this->texte($l['prenoms'], 150),
                            'created_by' => Auth::id(),
                        ]);
                        $controleur->creerCasesIdentite($etudiant);
                        $this->etudiants[$matricule] = $etudiant;
                        $this->resultat['etudiants_crees']++;
                        $this->noter('Etudiants', $numero, $matricule, $etudiant->nom.' '.$etudiant->prenoms, 'nouveau', 'Dossier créé'.($donnees !== [] ? ' avec : '.$this->libellesChamps($donnees) : '').'.');

                        return;
                    }

                    $manquants = array_filter($donnees, fn ($v, $champ) => blank($etudiant->{$champ}), ARRAY_FILTER_USE_BOTH);
                    if ($manquants !== []) {
                        $etudiant->update($manquants);
                        $this->resultat['etudiants_completes']++;
                        $this->noter('Etudiants', $numero, $matricule, $etudiant->nom.' '.$etudiant->prenoms, 'complete', 'Complété : '.$this->libellesChamps($manquants).'.');
                    } else {
                        $this->resultat['etudiants_inchanges']++;
                        $this->noter('Etudiants', $numero, $matricule, $etudiant->nom.' '.$etudiant->prenoms, 'inchange', 'Déjà à jour.');
                    }
                });
            } catch (\Throwable $exception) {
                report($exception);
                $this->noter('Etudiants', $numero, $matricule, $l['nom'].' '.$l['prenoms'], 'erreur', 'Erreur inattendue — voir les journaux du serveur.');
            }
        }
    }

    /** @param  array<int, array<int, mixed>>  $lignes */
    protected function importerParcours(array $lignes): void
    {
        $filieres = Filiere::query()->get()->keyBy(fn (Filiere $f) => Str::upper(trim($f->code)));

        foreach ($lignes as $numero => $brute) {
            $l = $this->nommer($brute, self::COLONNES_PARCOURS);
            $etudiant = $this->etudiant($l['matricule'], 'Parcours', $numero);
            $diplome = $this->valeurListe($l['diplome'], EtudiantParcours::DIPLOMES);

            if ($etudiant === null) {
                continue;
            }

            if ($diplome === null) {
                $this->noter('Parcours', $numero, $etudiant->matricule, $etudiant->nom.' '.$etudiant->prenoms, 'erreur', "Diplôme « {$l['diplome']} » non reconnu (BTS, DTS, Licence, Master ou Doctorat).");

                continue;
            }

            $observation = $this->texte($l['observation'], 2000);
            $code = Str::upper(trim((string) $l['filiere']));
            $filiere = $code === '' ? null : $filieres->get($code);

            $remarque = null;
            if ($code !== '' && $filiere === null) {
                $this->filieresInconnues[$code] = true;
                $remarque = "Filière {$code} absente du référentiel : parcours importé sans filière (code noté en observation).";
                $observation = trim('Filière : '.$code.($observation ? ' — '.$observation : ''));
            }

            $donnees = array_filter([
                'annee_debut' => $this->annee($l['annee_debut']),
                'annee_fin' => $this->annee($l['annee_fin']),
                'diplome_obtenu' => $this->texte($l['diplome_obtenu'], 150),
                'date_soutenance' => FichiersExcel::date($l['date_soutenance']),
                'date_retrait_diplome' => FichiersExcel::date($l['date_retrait_diplome']),
                'observation' => $observation,
            ], fn ($v) => $v !== null);
            $statutFichier = $this->valeurListe($l['statut'], EtudiantParcours::STATUTS);
            $statut = $statutFichier ?? EtudiantParcours::STATUT_EN_COURS;

            $existant = $etudiant->parcours()
                ->where('diplome', $diplome)
                ->where(fn ($q) => $filiere ? $q->where('filiere_id', $filiere->id) : $q->whereNull('filiere_id'))
                ->first();

            if ($existant) {
                $manquants = array_filter($donnees, fn ($v, $champ) => blank($existant->{$champ}), ARRAY_FILTER_USE_BOTH);
                // « En cours » est la valeur par défaut : un fichier qui indique « Achevé » (soutenance passée) la met à jour.
                if ($statutFichier === EtudiantParcours::STATUT_ACHEVE && $existant->statut === EtudiantParcours::STATUT_EN_COURS) {
                    $manquants['statut'] = EtudiantParcours::STATUT_ACHEVE;
                }
                $libelle = (EtudiantParcours::DIPLOMES[$diplome]).($filiere ? ' '.$filiere->code : ($code !== '' ? ' '.$code : ''));
                if ($manquants !== []) {
                    $existant->update($manquants);
                    $this->resultat['parcours_completes']++;
                    $this->noter('Parcours', $numero, $etudiant->matricule, $etudiant->nom.' '.$etudiant->prenoms, 'complete', $libelle.' — complété : '.$this->libellesChamps($manquants).'.', $remarque);
                } else {
                    $this->resultat['parcours_inchanges']++;
                    $this->noter('Parcours', $numero, $etudiant->matricule, $etudiant->nom.' '.$etudiant->prenoms, 'inchange', $libelle.' — déjà présent.');
                }

                continue;
            }

            $etudiant->parcours()->create($donnees + [
                'diplome' => $diplome,
                'filiere_id' => $filiere?->id,
                'statut' => $statut,
                'created_by' => Auth::id(),
            ]);
            $this->resultat['parcours_crees']++;
            $this->noter('Parcours', $numero, $etudiant->matricule, $etudiant->nom.' '.$etudiant->prenoms, 'nouveau',
                EtudiantParcours::DIPLOMES[$diplome].($filiere ? ' '.$filiere->code : ($code !== '' ? ' '.$code : '')).' — '.Str::lower(EtudiantParcours::STATUTS[$statut])
                .(isset($donnees['date_soutenance']) ? ', soutenu le '.\Illuminate\Support\Carbon::parse($donnees['date_soutenance'])->format('d/m/Y') : '').'.', $remarque);
        }
    }

    /** @param  array<int, array<int, mixed>>  $lignes */
    protected function importerStages(array $lignes): void
    {
        foreach ($lignes as $numero => $brute) {
            $l = $this->nommer($brute, self::COLONNES_STAGES);
            $etudiant = $this->etudiant($l['matricule'], 'Stages', $numero);
            $structure = $this->texte($l['structure'], 150);

            if ($etudiant === null) {
                continue;
            }

            if ($structure === null) {
                $this->noter('Stages', $numero, $etudiant->matricule, $etudiant->nom.' '.$etudiant->prenoms, 'erreur', "Structure d'accueil manquante.");

                continue;
            }

            $cle = Str::lower(Str::ascii($structure));
            if ($etudiant->stages()->get(['structure'])->contains(fn ($s) => Str::lower(Str::ascii($s->structure)) === $cle)) {
                $this->resultat['stages_inchanges']++;
                $this->noter('Stages', $numero, $etudiant->matricule, $etudiant->nom.' '.$etudiant->prenoms, 'inchange', $structure.' — déjà présent.');

                continue;
            }

            $etudiant->stages()->create([
                'structure' => $structure,
                'lieu' => $this->texte($l['lieu'], 150),
                'duree' => $this->texte($l['duree'], 50),
                'date_debut' => FichiersExcel::date($l['date_debut']),
                'date_fin' => FichiersExcel::date($l['date_fin']),
            ]);
            $this->resultat['stages_crees']++;
            $this->noter('Stages', $numero, $etudiant->matricule, $etudiant->nom.' '.$etudiant->prenoms, 'nouveau', $structure.($l['duree'] ? ' ('.$this->texte($l['duree'], 50).')' : '').'.');
        }
    }

    protected function etudiant(mixed $matricule, string $onglet, int $numero): ?Etudiant
    {
        $matricule = Str::upper(trim((string) $matricule));
        $etudiant = $this->etudiants[$matricule] ?? null;

        if ($etudiant === null) {
            $this->noter($onglet, $numero, $matricule, '', 'erreur', $matricule === '' ? 'Matricule manquant.' : "Aucun dossier étudiant pour le matricule {$matricule}.");
        }

        return $etudiant;
    }

    /**
     * @param  array<int, mixed>  $brute
     * @param  array<string, array<int, string>>  $colonnes
     * @return array<string, mixed>
     */
    protected function nommer(array $brute, array $colonnes): array
    {
        return array_combine(array_keys($colonnes), array_pad(array_slice(array_values($brute), 0, count($colonnes)), count($colonnes), null));
    }

    protected function texte(mixed $valeur, int $max): ?string
    {
        $texte = trim(preg_replace('/\s+/u', ' ', (string) $valeur));

        return $texte === '' ? null : Str::limit($texte, $max - 3, '...');
    }

    protected function annee(mixed $valeur): ?int
    {
        return preg_match('/(19[89]\d|20\d\d)/', (string) $valeur, $m) ? (int) $m[1] : null;
    }

    protected function sexe(mixed $valeur): ?string
    {
        $v = Str::upper(Str::ascii(trim((string) $valeur)));

        return match (true) {
            $v === '' => null,
            str_starts_with($v, 'M') || str_starts_with($v, 'H') => 'M',
            str_starts_with($v, 'F') => 'F',
            default => null,
        };
    }

    /**
     * Retrouve la clé d'une liste à partir de la clé elle-même ou de son
     * libellé (« Achevé », « acheve », « En recherche d'emploi »...).
     *
     * @param  array<string, string>  $liste
     */
    protected function valeurListe(mixed $valeur, array $liste): ?string
    {
        $simplifier = fn ($t) => preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii((string) $t)));
        $v = $simplifier($valeur);

        if ($v === '') {
            return null;
        }

        foreach ($liste as $cle => $libelle) {
            if ($v === $simplifier($cle) || $v === $simplifier($libelle)) {
                return $cle;
            }
        }

        return null;
    }
}
