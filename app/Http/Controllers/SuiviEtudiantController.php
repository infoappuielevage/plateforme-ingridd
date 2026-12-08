<?php

namespace App\Http\Controllers;

use App\Models\Attestation;
use App\Models\Etudiant;
use App\Models\EtudiantParcours;
use App\Models\EtudiantStage;
use App\Models\PvSoutenance;
use App\Support\Etudiants\ImportSuivi;
use App\Support\Etudiants\Rattachement;
use App\Support\ResourceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Suivi des étudiants (07/12/2026) — parcours (cursus), stages et
 * rattachement des PV de soutenance / attestations, gérés depuis la fiche
 * de l'étudiant (resources/views/gestion/etudiants/show.blade.php).
 *
 * Mêmes droits que la fiche elle-même : « etudiants / edit » pour ajouter,
 * modifier ou rattacher, « etudiants / delete » pour retirer un parcours ou
 * un stage. Les inscriptions annuelles restent gérées par
 * EtudiantController (une par année académique, inchangé).
 */
class SuiviEtudiantController extends Controller
{
    public function ajouterParcours(Request $request, Etudiant $etudiant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'edit'), 403);

        $etudiant->parcours()->create($this->validerParcours($request, $etudiant) + ['created_by' => Auth::id()]);

        return $this->retour($etudiant, 'Parcours ajouté.');
    }

    public function modifierParcours(Request $request, Etudiant $etudiant, EtudiantParcours $parcours): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'edit'), 403);
        abort_if($parcours->etudiant_id !== $etudiant->id, 404);

        $parcours->update($this->validerParcours($request, $etudiant));

        return $this->retour($etudiant, 'Parcours modifié.');
    }

    public function supprimerParcours(Etudiant $etudiant, EtudiantParcours $parcours): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'delete'), 403);
        abort_if($parcours->etudiant_id !== $etudiant->id, 404);

        // Les stages rattachés à ce parcours restent (rattachement remis à
        // vide par la base, `nullOnDelete()`).
        $parcours->delete();

        return $this->retour($etudiant, 'Parcours retiré.');
    }

    public function ajouterStage(Request $request, Etudiant $etudiant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'edit'), 403);

        $etudiant->stages()->create($this->validerStage($request, $etudiant));

        return $this->retour($etudiant, 'Stage ajouté.');
    }

    public function modifierStage(Request $request, Etudiant $etudiant, EtudiantStage $stage): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'edit'), 403);
        abort_if($stage->etudiant_id !== $etudiant->id, 404);

        $stage->update($this->validerStage($request, $etudiant));

        return $this->retour($etudiant, 'Stage modifié.');
    }

    public function supprimerStage(Etudiant $etudiant, EtudiantStage $stage): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'delete'), 403);
        abort_if($stage->etudiant_id !== $etudiant->id, 404);

        $stage->delete();

        return $this->retour($etudiant, 'Stage retiré.');
    }

    /** « Rechercher ses PV et attestations » : rattache les correspondances certaines (voir App\Support\Etudiants\Rattachement). */
    public function rattacher(Etudiant $etudiant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'edit'), 403);

        $resultat = Rattachement::pourEtudiant($etudiant);
        $total = $resultat['pv'] + $resultat['attestations'];

        return $this->retour($etudiant, $total === 0
            ? 'Aucun PV ni attestation à rattacher automatiquement. Les correspondances possibles (homonymes, nom écrit autrement) sont listées dans la section « Soutenances & attestations ».'
            : $resultat['pv'].' PV de soutenance et '.$resultat['attestations'].' attestation(s) rattaché(s) au dossier.', 'soutenances');
    }

    public function lierPv(Etudiant $etudiant, PvSoutenance $pv): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'edit'), 403);
        abort_if($pv->etudiant_id !== null && $pv->etudiant_id !== $etudiant->id, 422, 'Ce PV est déjà rattaché à un autre étudiant.');

        $pv->forceFill(['etudiant_id' => $etudiant->id])->save();

        return $this->retour($etudiant, 'PV de soutenance rattaché au dossier.', 'soutenances');
    }

    public function delierPv(Etudiant $etudiant, PvSoutenance $pv): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'edit'), 403);
        abort_if($pv->etudiant_id !== $etudiant->id, 404);

        $pv->forceFill(['etudiant_id' => null])->save();
        // Un parcours qui pointait vers ce PV ne doit plus en lire les dates.
        $etudiant->parcours()->where('pv_soutenance_id', $pv->id)->update(['pv_soutenance_id' => null]);

        return $this->retour($etudiant, 'PV de soutenance détaché du dossier.', 'soutenances');
    }

    public function lierAttestation(Etudiant $etudiant, Attestation $attestation): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'edit'), 403);
        abort_if($attestation->etudiant_id !== null && $attestation->etudiant_id !== $etudiant->id, 422, 'Cette attestation est déjà rattachée à un autre étudiant.');

        $attestation->forceFill(['etudiant_id' => $etudiant->id])->save();

        return $this->retour($etudiant, 'Attestation rattachée au dossier.', 'soutenances');
    }

    public function delierAttestation(Etudiant $etudiant, Attestation $attestation): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'edit'), 403);
        abort_if($attestation->etudiant_id !== $etudiant->id, 404);

        $attestation->forceFill(['etudiant_id' => null])->save();

        return $this->retour($etudiant, 'Attestation détachée du dossier.', 'soutenances');
    }

    /**
     * Modèle du classeur d'import du suivi : onglets Etudiants, Parcours,
     * Stages (voir App\Support\Etudiants\ImportSuivi), avec une ligne
     * d'exemple et un onglet « Aide » listant les valeurs acceptées.
     */
    public function modeleImport(): StreamedResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'create'), 403);

        $classeur = new Spreadsheet;
        $classeur->removeSheetByIndex(0);
        $exemples = [
            'Etudiants' => [ImportSuivi::COLONNES_ETUDIANTS, ['12ING0001', 'KABORE', 'Awa', 'F', '12/04/1998', 'Koudougou', 'Burkinabè', '70 00 00 00', '', 'awa@example.com', '', 2018, 'Étudiant', 'En emploi', 'SONABEL']],
            'Parcours' => [ImportSuivi::COLONNES_PARCOURS, ['12ING0001', 'Licence', 'GAE', 2018, 2021, 'Achevé', 'Licence GAE', '15/07/2021', '02/12/2021', '']],
            'Stages' => [ImportSuivi::COLONNES_STAGES, ['12ING0001', 'SOFITEX', 'Bobo-Dioulasso', '3 mois', '', '']],
        ];

        foreach ($exemples as $titre => [$colonnes, $exemple]) {
            $feuille = $classeur->createSheet();
            $feuille->setTitle($titre);
            $feuille->fromArray(array_map(fn ($alias) => $alias[0], array_values($colonnes)), null, 'A1');
            $feuille->fromArray($exemple, null, 'A2');
            $feuille->getStyle('A1:'.$feuille->getHighestColumn().'1')->getFont()->setBold(true);
            foreach (range(1, count($colonnes)) as $i) {
                $feuille->getColumnDimensionByColumn($i)->setAutoSize(true);
            }
        }

        $aide = $classeur->createSheet();
        $aide->setTitle('Aide');
        $aide->fromArray([
            ['Colonne', 'Valeurs acceptées'],
            ['Sexe', 'M ou F'],
            ["Statut à l'entrée", implode(' / ', Etudiant::STATUTS_ENTREE)],
            ['Situation actuelle', implode(' / ', Etudiant::SITUATIONS)],
            ['Diplôme', implode(' / ', EtudiantParcours::DIPLOMES)],
            ['Statut (parcours)', implode(' / ', EtudiantParcours::STATUTS)],
            ['Filière', 'Code du référentiel (Référentiels > Filières)'],
            ['Dates', 'jj/mm/aaaa'],
            ['Matricule', 'Relie les onglets Parcours et Stages au dossier de l\'onglet Etudiants (ou déjà existant)'],
        ]);
        $aide->getStyle('A1:B1')->getFont()->setBold(true);
        $aide->getColumnDimension('A')->setAutoSize(true);
        $aide->getColumnDimension('B')->setAutoSize(true);
        $classeur->setActiveSheetIndex(0);

        $writer = new Xlsx($classeur);

        return response()->streamDownload(fn () => $writer->save('php://output'), 'modele-import-suivi-etudiants.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Import direct, sans aperçu (gardé pour compatibilité : l'écran passe
     * désormais par apercuImport() puis confirmerImport()).
     */
    public function import(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'create'), 403);

        $donnees = $request->validate([
            'fichier' => ['required', 'file', \App\Rules\FichierAutorise::pourExtensions(['xlsx', 'xls', 'xlsm', 'ods'])],
        ]);

        return $this->executerImport($request, $donnees['fichier']->getRealPath());
    }

    /**
     * Étape 1 (08/12/2026, même principe que l'import de la bibliothèque) :
     * le fichier est conservé, l'import est SIMULÉ (rien n'est enregistré)
     * et le résultat ligne par ligne est affiché avant confirmation.
     */
    public function apercuImport(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'create'), 403);

        $donnees = $request->validate([
            'fichier' => ['required', 'file', \App\Rules\FichierAutorise::pourExtensions(['xlsx', 'xls', 'xlsm', 'ods'])],
        ]);

        $disque = \Illuminate\Support\Facades\Storage::disk('local');
        // Aperçus abandonnés depuis plus d'un jour : supprimés.
        foreach ($disque->files('imports') as $ancien) {
            if (str_starts_with(basename($ancien), 'apercu-suivi-') && $disque->lastModified($ancien) < now()->subDay()->getTimestamp()) {
                $disque->delete($ancien);
            }
        }

        $jeton = \Illuminate\Support\Str::random(24);
        $extension = strtolower($donnees['fichier']->getClientOriginalExtension() ?: 'xlsx');
        $disque->putFileAs('imports', $donnees['fichier'], "apercu-suivi-{$jeton}.{$extension}");

        try {
            $rapport = (new ImportSuivi)->simuler($disque->path("imports/apercu-suivi-{$jeton}.{$extension}"));
        } catch (\Throwable $exception) {
            report($exception);
            $disque->delete("imports/apercu-suivi-{$jeton}.{$extension}");

            return redirect()->to(route('gestion.etudiants.import.formulaire').'#suivi')
                ->withErrors(['fichier' => 'Fichier illisible : '.$exception->getMessage()]);
        }

        $disque->put("imports/apercu-suivi-{$jeton}.json", json_encode([
            'nom' => $donnees['fichier']->getClientOriginalName(),
            'extension' => $extension,
            'rapport' => $rapport,
        ], JSON_UNESCAPED_UNICODE));

        return redirect()->route('gestion.etudiants.import-suivi.apercu', $jeton);
    }

    /** Étape 2 : l'aperçu (résultat simulé de chaque ligne). */
    public function afficherApercu(string $jeton): View
    {
        abort_unless(ResourceAccess::can('etudiants', 'create'), 403);
        $apercu = $this->apercu($jeton);

        return view('gestion.etudiants.import-apercu', [
            'jeton' => $jeton,
            'nomFichier' => $apercu['nom'],
            'rapport' => $apercu['rapport'],
        ]);
    }

    /** Étape 3 : import réel du fichier de l'aperçu. */
    public function confirmerImport(Request $request, string $jeton): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'create'), 403);
        $apercu = $this->apercu($jeton);
        $disque = \Illuminate\Support\Facades\Storage::disk('local');
        $fichier = "imports/apercu-suivi-{$jeton}.{$apercu['extension']}";

        try {
            return $this->executerImport($request, $disque->path($fichier));
        } finally {
            $disque->delete([$fichier, "imports/apercu-suivi-{$jeton}.json"]);
        }
    }

    public function annulerImport(string $jeton): RedirectResponse
    {
        abort_unless(ResourceAccess::can('etudiants', 'create'), 403);
        $apercu = $this->apercu($jeton);
        \Illuminate\Support\Facades\Storage::disk('local')->delete(["imports/apercu-suivi-{$jeton}.{$apercu['extension']}", "imports/apercu-suivi-{$jeton}.json"]);

        return redirect()->to(route('gestion.etudiants.import.formulaire').'#suivi')->with('succes', 'Import annulé : rien n\'a été enregistré.');
    }

    /** @return array{nom: string, extension: string, rapport: array<string, mixed>} */
    protected function apercu(string $jeton): array
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{24}$/', $jeton) === 1, 404);
        $disque = \Illuminate\Support\Facades\Storage::disk('local');

        if (! $disque->exists("imports/apercu-suivi-{$jeton}.json")) {
            abort(404, "Cet aperçu n'existe plus (déjà importé, annulé ou expiré) : renvoyez le fichier.");
        }

        return json_decode((string) $disque->get("imports/apercu-suivi-{$jeton}.json"), true);
    }

    protected function executerImport(Request $request, string $chemin): RedirectResponse
    {
        try {
            $rapport = (new ImportSuivi)->importer($chemin);
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->to(route('gestion.etudiants.import.formulaire').'#rapport-suivi')
                ->withErrors(['fichier' => "L'import du suivi a échoué : ".$exception->getMessage()]);
        }
        unset($rapport['lignes']);

        $r = $rapport['resultat'];
        $resume = "{$r['etudiants_crees']} dossier(s) créé(s), {$r['etudiants_completes']} complété(s), "
            ."{$r['parcours_crees']} parcours et {$r['stages_crees']} stage(s) ajoutés, "
            ."{$r['pv_rattaches']} PV et {$r['attestations_rattachees']} attestation(s) rattachés"
            .(($r['etudiants_inchanges'] + $r['parcours_inchanges'] + $r['stages_inchanges']) > 0
                ? " ; déjà présents et à jour : {$r['etudiants_inchanges']} dossier(s), {$r['parcours_inchanges']} parcours, {$r['stages_inchanges']} stage(s)"
                : '')
            .($rapport['erreurs'] ? ' — '.count($rapport['erreurs']).' ligne(s) ignorée(s).' : '.');

        // Le bilan reste consultable après coup (rapport du dernier import,
        // affiché en haut de l'écran d'import) et arrive dans la cloche.
        $rapport['date'] = now()->format('d/m/Y à H:i');
        $rapport['par'] = $request->user()?->name;
        \Illuminate\Support\Facades\Storage::disk('local')->put(self::FICHIER_RAPPORT, json_encode($rapport, JSON_UNESCAPED_UNICODE));
        $request->user()?->notify(new \App\Notifications\ImportSuiviTermineNotification($resume, $rapport['erreurs'] !== []));

        return redirect()->to(route('gestion.etudiants.import.formulaire').'#rapport-suivi')
            ->with('succes', 'Import du suivi terminé : '.$resume)
            ->with('resultatImportSuivi', $rapport);
    }

    public const FICHIER_RAPPORT = 'imports/dernier-import-suivi.json';

    /** Rapport du dernier import du suivi (affiché sur l'écran d'import), ou null. */
    public static function dernierRapport(): ?array
    {
        $disque = \Illuminate\Support\Facades\Storage::disk('local');

        if (! $disque->exists(self::FICHIER_RAPPORT)) {
            return null;
        }

        return json_decode((string) $disque->get(self::FICHIER_RAPPORT), true) ?: null;
    }

    /** @return array<string, mixed> */
    protected function validerParcours(Request $request, Etudiant $etudiant): array
    {
        $donnees = $request->validate([
            'filiere_id' => ['nullable', Rule::exists('filieres', 'id')],
            'diplome' => ['required', Rule::in(array_keys(EtudiantParcours::DIPLOMES))],
            'annee_debut' => ['nullable', 'integer', 'between:1980,2100'],
            'annee_fin' => ['nullable', 'integer', 'between:1980,2100', 'gte:annee_debut'],
            'statut' => ['required', Rule::in(array_keys(EtudiantParcours::STATUTS))],
            // Seul un PV déjà rattaché à CET étudiant peut être relié à un parcours.
            'pv_soutenance_id' => ['nullable', Rule::exists('pv_soutenances', 'id')->where('etudiant_id', $etudiant->id)],
            'diplome_obtenu' => ['nullable', 'string', 'max:150'],
            'date_soutenance' => ['nullable', 'date'],
            'date_retrait_diplome' => ['nullable', 'date'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ], [
            'annee_fin.gte' => "L'année de fin ne peut pas précéder l'année de début.",
            'pv_soutenance_id.exists' => "Ce PV n'est pas rattaché au dossier de cet étudiant.",
        ]);

        return $donnees;
    }

    /** @return array<string, mixed> */
    protected function validerStage(Request $request, Etudiant $etudiant): array
    {
        return $request->validate([
            'structure' => ['required', 'string', 'max:150'],
            'lieu' => ['nullable', 'string', 'max:150'],
            'duree' => ['nullable', 'string', 'max:50'],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'etudiant_parcours_id' => ['nullable', Rule::exists('etudiant_parcours', 'id')->where('etudiant_id', $etudiant->id)],
        ], [
            'date_fin.after_or_equal' => 'La date de fin ne peut pas précéder la date de début.',
        ]);
    }

    protected function retour(Etudiant $etudiant, string $message, string $onglet = 'parcours'): RedirectResponse
    {
        return redirect()->to(route('gestion.etudiants.show', $etudiant).'#'.$onglet)->with('succes', $message);
    }
}
