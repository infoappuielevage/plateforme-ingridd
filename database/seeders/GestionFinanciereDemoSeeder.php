<?php

namespace Database\Seeders;

use App\Models\AnneeAcademique;
use App\Models\Assurance;
use App\Models\CertificatSalubrite;
use App\Models\ClassementMesri;
use App\Models\Contrat;
use App\Models\ContratFichier;
use App\Models\CourrierArrivee;
use App\Models\CourrierDepart;
use App\Models\Depense;
use App\Models\Document;
use App\Models\EtatFinancier;
use App\Models\ListeFinanceEtudiant;
use App\Models\ListeFinanceEtudiantFichier;
use App\Models\NoteInformation;
use App\Models\Ost;
use App\Models\RecetteDossier;
use App\Models\RecetteDossierFichier;
use App\Models\RecetteScolarite;
use App\Models\RecetteScolariteFichier;
use App\Models\TypeContrat;
use App\Models\TypeDepense;
use App\Models\TypeDocument;
use App\Models\User;
use App\Models\VisaPublicite;
use App\Support\FichiersDemo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Données de démonstration pour les cinq écrans "Gestion financière" les
 * plus récents — Contrats, États financiers, Recettes (Scolarité et
 * Dossier), Listes des étudiants (finances) — qu'App\Database\Seeders\
 * DocumentSeeder ne couvre PAS : ces modules sont arrivés après lui (voir
 * le docblock de App\Support\TypesEcranDedie pour l'historique), et leurs
 * propres écrans restaient donc vides après un `migrate:fresh --seed` suivi
 * de `db:seed --class=DocumentSeeder` — demande explicite du client ("met a
 * jour les demos et les seeders pour qu'on puisse voir ce que sa donne").
 *
 * Complété ensuite (sections G à K) avec les cinq nouveaux menus annuels
 * "Conformité réglementaire" — Classement MESRI, Certificat de salubrité,
 * Visa de publicité, Assurances, OST — EXACT MIROIR de la section B
 * (États financiers) dont ils reprennent la structure, APRÈS la nouvelle
 * demande explicite du client ("actualise les démos pour tout harmoniser").
 * Comme la section B, le plus récent exercice de chaque module reste
 * volontairement "non rempli" (le dernier `annee` ne dépasse jamais l'année
 * civile en cours, cf. le garde-fou ajouté à chaque contrôleur ::valider()).
 *
 * Complété une nouvelle fois (sections L à N) avec les trois registres
 * "Courrier & notes" — Courrier Arrivée, Courrier Départ, Notes
 * d'information — demande explicite du client ("readapte les demos"),
 * APRÈS leur création en écrans dédiés SANS document (voir le docblock
 * d'App\Http\Controllers\CourrierArriveeController et consorts). Contrairement
 * aux sections G-K, PLUSIEURS enregistrements par année (ce n'est pas "un par
 * année civile" mais un vrai registre), donc aucun appel à creerDocument() ici
 * — juste des fiches de saisie, pas de fichier à illustrer "déposé/vide".
 * Courrier Arrivée n'a pas de champ `observation` (voir son contrôleur) : le
 * marqueur de démonstration est donc ajouté à la fin de `objet` pour ce
 * module précis, alors que Courrier Départ et Notes d'information le portent
 * sur `observation`, comme les autres sections de ce seeder.
 *
 * Dépenses (App\Models\Depense) n'a VOLONTAIREMENT aucune ligne créée ici :
 * ses lignes existent déjà automatiquement (une par catégorie active ×
 * année académique, voir App\Models\TypeDepense::synchroniserPourAnnee()/
 * synchroniserCasesRetroactives(), déclenchées dès TypeDepenseSeeder/
 * AnneeAcademiqueSeeder) — ce seeder se contente d'y déposer quelques
 * fichiers de démonstration (voir section E). Aucune mise à la corbeille
 * n'est générée pour les Dépenses : ce module n'a pas d'écran de corbeille
 * (voir App\Support\ResourceAccess::ACTIONS, commentaire sur
 * "delete_definitif") — y mettre un enregistrement de démonstration
 * laisserait un compteur sur Administration > Corbeilles sans aucun moyen
 * de l'ouvrir pour de vrai.
 *
 * VOLONTAIREMENT PAS appelé depuis DatabaseSeeder, comme DocumentSeeder (voir
 * son docblock) : à lancer à la demande, APRÈS les seeders de référentiels
 * (déjà joués par défaut) :
 *
 *     php artisan db:seed --class=GestionFinanciereDemoSeeder
 *
 * Chaque document créé ici a un vrai (petit) fichier PDF valide écrit sur le
 * disque `documents` (voir App\Support\FichiersDemo, partagée avec
 * DocumentSeeder::creerDocument()), pour que "Télécharger" ET "Voir" (aperçu
 * navigateur) fonctionnent réellement — pas un simple texte de remplacement
 * sous une extension .pdf.
 */
class GestionFinanciereDemoSeeder extends Seeder
{
    protected const MARQUEUR_DEMO = '(démonstration — généré par GestionFinanciereDemoSeeder, à supprimer avant la mise en production réelle)';

    public function run(): void
    {
        // Garde-fou UNIQUE pour tout ce seeder (comme DocumentSeeder) : un
        // seul marqueur suffit, tous les enregistrements créés ici en
        // portent un (observations/observation/libellé selon le modèle).
        if (Contrat::query()->withTrashed()->where('observations', 'like', '%'.self::MARQUEUR_DEMO.'%')->exists()) {
            $this->command?->warn('GestionFinanciereDemoSeeder a déjà été exécuté : rien à refaire.');

            return;
        }

        $admin = User::query()->where('role', User::ROLE_ADMIN)->first();
        $anneesAcademiques = AnneeAcademique::query()->where('actif', true)->orderByDesc('libelle')->get();

        if (! $admin || $anneesAcademiques->isEmpty()) {
            $this->command?->warn('GestionFinanciereDemoSeeder : référentiels manquants (jouer RoleSeeder/AnneeAcademiqueSeeder d\'abord) — rien de généré.');

            return;
        }

        $nombreContrats = $this->seederContrats($admin);
        $nombreEtatsFinanciers = $this->seederEtatsFinanciers($admin);
        $nombreRecettesScolarite = $this->seederRecettesScolarite($admin, $anneesAcademiques);
        $nombreRecettesDossier = $this->seederRecettesDossier($admin, $anneesAcademiques);
        $nombreListesFinances = $this->seederListesFinancesEtudiants($admin, $anneesAcademiques);
        $nombreDepensesEnrichies = $this->enrichirDepenses($admin, $anneesAcademiques);
        $nombreClassementsMesri = $this->seederClassementsMesri($admin);
        $nombreCertificatsSalubrite = $this->seederCertificatsSalubrite($admin);
        $nombreVisasPublicite = $this->seederVisasPublicite($admin);
        $nombreAssurances = $this->seederAssurances($admin);
        $nombreOst = $this->seederOst($admin);
        $nombreCourriersArrivee = $this->seederCourriersArrivee($admin);
        $nombreCourriersDepart = $this->seederCourriersDepart($admin);
        $nombreNotesInformation = $this->seederNotesInformation($admin);

        $this->command?->info("{$nombreContrats} contrat(s), {$nombreEtatsFinanciers} état(s) financier(s), {$nombreRecettesScolarite} dossier(s) Recette Scolarité, {$nombreRecettesDossier} dossier(s) Recette (diplôme/soutenance), {$nombreListesFinances} liste(s) de finances étudiants créé(s), {$nombreDepensesEnrichies} dépense(s) existante(s) complétée(s) d'un bordereau/excel de démonstration, {$nombreClassementsMesri} classement(s) MESRI, {$nombreCertificatsSalubrite} certificat(s) de salubrité, {$nombreVisasPublicite} visa(s) de publicité, {$nombreAssurances} assurance(s), {$nombreOst} fiche(s) OST, {$nombreCourriersArrivee} courrier(s) arrivée, {$nombreCourriersDepart} courrier(s) départ et {$nombreNotesInformation} note(s) d'information créé(s).");
    }

    // --------------------------------------------------------------
    // A) Contrats — deux par catégorie active, statuts variés, deux mis à
    // la corbeille pour illustrer l'écran Corbeille (demande explicite du
    // client, discussion sur la corbeille des contrats/documents).
    // --------------------------------------------------------------
    protected function seederContrats(User $admin): int
    {
        $typeDocumentContrat = TypeDocument::query()->where('code', 'CONTRAT')->first();
        $categories = TypeContrat::query()->where('actif', true)->orderBy('ordre')->get();

        if (! $typeDocumentContrat || $categories->isEmpty()) {
            return 0;
        }

        // Deux partenaires/prestataires plausibles par catégorie — juste de
        // quoi illustrer chaque catégorie, pas une liste exhaustive.
        $partenairesParCode = [
            'PARTENARIAT' => ['Université de Ouagadougou', 'ONG Plan International Burkina Faso'],
            'PRESTATION_SERVICE' => ['SOBUAD Nettoyage & Services', 'Cabinet ComptaPlus SARL'],
            'BAIL_LOCATION' => ['SCI Immobilière du Kadiogo', 'M. OUEDRAOGO Boureima (bailleur)'],
            'CONVENTION_STAGE_FORMATION' => ['Lycée Technique de Ouagadougou', 'Centre de Formation Professionnelle de Kossodo'],
            'CONTRAT_ENSEIGNANT' => ['Dr. SAWADOGO Paul', 'Mme KABORE Aïcha'],
            'CONTRAT_PERSONNEL' => ['M. TRAORE Issa (agent d\'entretien)', 'Mme ZONGO Rita (secrétaire)'],
        ];
        $statuts = array_keys(Contrat::STATUTS);

        $contratsCrees = [];
        $compteur = 0;

        foreach ($categories as $categorie) {
            $partenaires = $partenairesParCode[$categorie->code] ?? ["Partenaire {$categorie->libelle} A", "Partenaire {$categorie->libelle} B"];

            foreach ($partenaires as $index => $partenaire) {
                $statut = $statuts[$compteur % count($statuts)];
                $aUnMontant = $categorie->code !== 'PARTENARIAT'; // un partenariat n'a pas forcément de valeur monétaire (voir form.blade.php)

                // Dates cohérentes avec le statut (demande implicite — des
                // données de démo crédibles) : un contrat "Expiré"/"Résilié"
                // a une échéance déjà passée, "Actif" une échéance future
                // (ou indéterminée), "En négociation" aucune date encore
                // arrêtée.
                $dateFin = match ($statut) {
                    Contrat::STATUT_EN_NEGOCIATION => null,
                    Contrat::STATUT_ACTIF => now()->addMonths(random_int(1, 18))->toDateString(),
                    default => now()->subMonths(random_int(1, 6))->toDateString(),
                };

                $contrat = Contrat::create([
                    'type_contrat_id' => $categorie->id,
                    'partenaire_prestataire' => $partenaire,
                    'objet' => "Objet du contrat — {$categorie->libelle} #".($index + 1).' '.self::MARQUEUR_DEMO,
                    'montant' => $aUnMontant ? random_int(50, 500) * 10000 : null,
                    'date_signature' => $statut === Contrat::STATUT_EN_NEGOCIATION ? null : now()->subMonths(random_int(12, 24))->toDateString(),
                    'date_debut' => $statut === Contrat::STATUT_EN_NEGOCIATION ? null : now()->subMonths(random_int(6, 12))->toDateString(),
                    'date_fin' => $dateFin,
                    'statut' => $statut,
                    'responsable_id' => $admin->id,
                    'contact_nom' => $index === 0 ? 'Contact '.$partenaire : null,
                    'contact_email' => $index === 0 ? Str::slug($partenaire, '.').'@exemple.test' : null,
                    'contact_telephone' => $index === 0 ? '+226 70 00 00 0'.$compteur : null,
                    'observations' => self::MARQUEUR_DEMO,
                    'created_by' => $admin->id,
                ]);
                $contratsCrees[] = $contrat;
                $compteur++;

                // Case fixe "Contrat signé" — toujours déposée.
                $documentSigne = $this->creerDocument($admin, $typeDocumentContrat, "Contrat signé — {$categorie->libelle} — {$partenaire}");
                ContratFichier::create([
                    'contrat_id' => $contrat->id,
                    'role' => ContratFichier::ROLE_CONTRAT_SIGNE,
                    'numero' => null,
                    'libelle' => null,
                    'document_id' => $documentSigne->id,
                ]);

                // Un avenant sur un contrat sur deux, pour illustrer la liste libre.
                if ($index === 0) {
                    $documentAvenant = $this->creerDocument($admin, $typeDocumentContrat, "Avenant n°1 — {$categorie->libelle} — {$partenaire}");
                    ContratFichier::create([
                        'contrat_id' => $contrat->id,
                        'role' => ContratFichier::ROLE_AVENANT,
                        'numero' => 1,
                        'libelle' => 'Avenant n°1 — prolongation',
                        'document_id' => $documentAvenant->id,
                    ]);
                }
            }
        }

        // Deux contrats mis à la corbeille (catégories différentes, pour
        // que "Corbeilles" montre bien plusieurs lignes "Gestion des
        // contrats" avec un compteur chacune).
        collect($contratsCrees)
            ->random(min(2, count($contratsCrees)))
            ->each(fn (Contrat $contrat) => $contrat->delete());

        return count($contratsCrees);
    }

    // --------------------------------------------------------------
    // B) États financiers — un par année civile sur les quatre dernières,
    // document déposé sur trois d'entre eux (le quatrième reste "non
    // rempli", pour montrer les deux états), un mis à la corbeille.
    // --------------------------------------------------------------
    protected function seederEtatsFinanciers(User $admin): int
    {
        $typeDocument = TypeDocument::query()->where('code', 'ETAT_FINANCIER')->first();

        if (! $typeDocument) {
            return 0;
        }

        $anneeCourante = (int) now()->format('Y');
        $etatsCrees = [];

        foreach (range($anneeCourante - 3, $anneeCourante) as $index => $annee) {
            $etat = EtatFinancier::create([
                'annee' => $annee,
                'observation' => "État financier de l'exercice {$annee}. ".self::MARQUEUR_DEMO,
                'created_by' => $admin->id,
            ]);

            // Les trois exercices les plus anciens ont leur état déposé, le
            // plus récent reste volontairement vide (en cours de clôture).
            if ($annee !== $anneeCourante) {
                $document = $this->creerDocument($admin, $typeDocument, "État financier {$annee}");
                $etat->update(['document_id' => $document->id]);
            }

            $etatsCrees[] = $etat;
        }

        collect($etatsCrees)->random(min(1, count($etatsCrees)))->each(fn (EtatFinancier $etat) => $etat->delete());

        return count($etatsCrees);
    }

    // --------------------------------------------------------------
    // G) Classement du MESRI — EXACT MIROIR de la section B ci-dessus
    // (un par année civile sur les quatre dernières, document déposé sur
    // trois d'entre elles, une mise à la corbeille) — demande explicite du
    // client ("actualise les démos pour tout harmoniser").
    // --------------------------------------------------------------
    protected function seederClassementsMesri(User $admin): int
    {
        $typeDocument = TypeDocument::query()->where('code', 'CLASSEMENT_MESRI')->first();

        if (! $typeDocument) {
            return 0;
        }

        $anneeCourante = (int) now()->format('Y');
        $lignesCreees = [];

        foreach (range($anneeCourante - 3, $anneeCourante) as $annee) {
            $ligne = ClassementMesri::create([
                'annee' => $annee,
                'observation' => "Classement MESRI de l'année {$annee}. ".self::MARQUEUR_DEMO,
                'created_by' => $admin->id,
            ]);

            if ($annee !== $anneeCourante) {
                $document = $this->creerDocument($admin, $typeDocument, "Classement MESRI {$annee}");
                $ligne->update(['document_id' => $document->id]);
            }

            $lignesCreees[] = $ligne;
        }

        collect($lignesCreees)->random(min(1, count($lignesCreees)))->each(fn (ClassementMesri $ligne) => $ligne->delete());

        return count($lignesCreees);
    }

    // --------------------------------------------------------------
    // H) Certificat de salubrité — EXACT MIROIR de la section G ci-dessus.
    // --------------------------------------------------------------
    protected function seederCertificatsSalubrite(User $admin): int
    {
        $typeDocument = TypeDocument::query()->where('code', 'CERTIFICAT_SALUBRITE')->first();

        if (! $typeDocument) {
            return 0;
        }

        $anneeCourante = (int) now()->format('Y');
        $lignesCreees = [];

        foreach (range($anneeCourante - 3, $anneeCourante) as $annee) {
            $ligne = CertificatSalubrite::create([
                'annee' => $annee,
                'observation' => "Certificat de salubrité de l'année {$annee}. ".self::MARQUEUR_DEMO,
                'created_by' => $admin->id,
            ]);

            if ($annee !== $anneeCourante) {
                $document = $this->creerDocument($admin, $typeDocument, "Certificat de salubrité {$annee}");
                $ligne->update(['document_id' => $document->id]);
            }

            $lignesCreees[] = $ligne;
        }

        collect($lignesCreees)->random(min(1, count($lignesCreees)))->each(fn (CertificatSalubrite $ligne) => $ligne->delete());

        return count($lignesCreees);
    }

    // --------------------------------------------------------------
    // I) Visa de publicité — EXACT MIROIR de la section G ci-dessus.
    // --------------------------------------------------------------
    protected function seederVisasPublicite(User $admin): int
    {
        $typeDocument = TypeDocument::query()->where('code', 'VISA_PUBLICITE')->first();

        if (! $typeDocument) {
            return 0;
        }

        $anneeCourante = (int) now()->format('Y');
        $lignesCreees = [];

        foreach (range($anneeCourante - 3, $anneeCourante) as $annee) {
            $ligne = VisaPublicite::create([
                'annee' => $annee,
                'observation' => "Visa de publicité de l'année {$annee}. ".self::MARQUEUR_DEMO,
                'created_by' => $admin->id,
            ]);

            if ($annee !== $anneeCourante) {
                $document = $this->creerDocument($admin, $typeDocument, "Visa de publicité {$annee}");
                $ligne->update(['document_id' => $document->id]);
            }

            $lignesCreees[] = $ligne;
        }

        collect($lignesCreees)->random(min(1, count($lignesCreees)))->each(fn (VisaPublicite $ligne) => $ligne->delete());

        return count($lignesCreees);
    }

    // --------------------------------------------------------------
    // J) Assurances — EXACT MIROIR de la section G ci-dessus.
    // --------------------------------------------------------------
    protected function seederAssurances(User $admin): int
    {
        $typeDocument = TypeDocument::query()->where('code', 'ASSURANCE')->first();

        if (! $typeDocument) {
            return 0;
        }

        $anneeCourante = (int) now()->format('Y');
        $lignesCreees = [];

        foreach (range($anneeCourante - 3, $anneeCourante) as $annee) {
            $ligne = Assurance::create([
                'annee' => $annee,
                'observation' => "Assurance de l'année {$annee}. ".self::MARQUEUR_DEMO,
                'created_by' => $admin->id,
            ]);

            if ($annee !== $anneeCourante) {
                $document = $this->creerDocument($admin, $typeDocument, "Assurance {$annee}");
                $ligne->update(['document_id' => $document->id]);
            }

            $lignesCreees[] = $ligne;
        }

        collect($lignesCreees)->random(min(1, count($lignesCreees)))->each(fn (Assurance $ligne) => $ligne->delete());

        return count($lignesCreees);
    }

    // --------------------------------------------------------------
    // K) OST — variante à DEUX fichiers par ligne (Visite médicale / Visite
    // des locaux — voir le docblock d'App\Http\Controllers\OstController) :
    // la visite médicale est déposée sur les trois exercices les plus
    // anciens (comme les autres modules), la visite des locaux ne l'est que
    // sur les deux plus anciens, pour bien montrer les trois états possibles
    // (aucun fichier / un seul / les deux) sur la liste.
    // --------------------------------------------------------------
    protected function seederOst(User $admin): int
    {
        $typeDocument = TypeDocument::query()->where('code', 'OST')->first();

        if (! $typeDocument) {
            return 0;
        }

        $anneeCourante = (int) now()->format('Y');
        $lignesCreees = [];

        foreach (range($anneeCourante - 3, $anneeCourante) as $index => $annee) {
            $ligne = Ost::create([
                'annee' => $annee,
                'observation' => "OST de l'année {$annee} — visite médicale et visite des locaux. ".self::MARQUEUR_DEMO,
                'created_by' => $admin->id,
            ]);

            if ($annee !== $anneeCourante) {
                $documentMedicale = $this->creerDocument($admin, $typeDocument, "OST {$annee} — Visite médicale");
                $misesAJour = ['document_id_visite_medicale' => $documentMedicale->id];

                // Visite des locaux : un exercice de moins que la visite
                // médicale (voir le commentaire de la méthode ci-dessus).
                if ($annee !== $anneeCourante - 1) {
                    $documentLocaux = $this->creerDocument($admin, $typeDocument, "OST {$annee} — Visite des locaux");
                    $misesAJour['document_id_visite_locaux'] = $documentLocaux->id;
                }

                $ligne->update($misesAJour);
            }

            $lignesCreees[] = $ligne;
        }

        collect($lignesCreees)->random(min(1, count($lignesCreees)))->each(fn (Ost $ligne) => $ligne->delete());

        return count($lignesCreees);
    }

    // --------------------------------------------------------------
    // L) Courrier — Arrivée : deux courriers par année sur les trois
    // dernières années civiles (demande explicite du client, "readapte les
    // demos", APRÈS la création de ce registre dédié SANS document) — à la
    // différence des sections G-K, `annee` n'est PAS unique ici (plusieurs
    // courriers par an), donc pas de boucle "un par année" mais deux
    // créations par année. Un courrier mis à la corbeille pour illustrer
    // l'écran Corbeille.
    // --------------------------------------------------------------
    protected function seederCourriersArrivee(User $admin): int
    {
        $anneeCourante = (int) now()->format('Y');

        $expediteurs = [
            'Ministère de l\'Enseignement Supérieur, de la Recherche et de l\'Innovation',
            'Ambassade de France au Burkina Faso',
            'Université Joseph KI-ZERBO',
            'ONG Plan International Burkina Faso',
            'Caisse Nationale de Sécurité Sociale (CNSS)',
            'Direction Régionale des Enseignements Secondaire et Supérieur',
        ];

        $courriersCrees = [];
        $compteur = 0;

        foreach (range($anneeCourante - 2, $anneeCourante) as $annee) {
            foreach (range(1, 2) as $i) {
                $dateCorrespondance = \Illuminate\Support\Carbon::create($annee, random_int(1, 11), random_int(1, 25));
                $dateArrivee = $dateCorrespondance->copy()->addDays(random_int(1, 5));

                $courriersCrees[] = CourrierArrivee::create([
                    'annee' => $annee,
                    'date_arrivee' => $dateArrivee->toDateString(),
                    'date_correspondance' => $dateCorrespondance->toDateString(),
                    'numero_correspondance' => 'REF-'.$annee.'-'.str_pad((string) ($i + 10), 3, '0', STR_PAD_LEFT),
                    'expediteur' => $expediteurs[$compteur % count($expediteurs)],
                    'objet' => "Courrier reçu n°{$i} de l'année {$annee}. ".self::MARQUEUR_DEMO,
                    'service_destination' => $i === 1 ? 'Direction générale' : 'Secrétariat',
                    'created_by' => $admin->id,
                ]);

                $compteur++;
            }
        }

        collect($courriersCrees)->random(min(1, count($courriersCrees)))->each(fn (CourrierArrivee $courrier) => $courrier->delete());

        return count($courriersCrees);
    }

    // --------------------------------------------------------------
    // M) Courrier — Départ : EXACT MIROIR de la section L ci-dessus, avec
    // `numero_ordre` unique PAR ANNÉE (voir le docblock de
    // database/migrations/2026_11_03_000003_create_courriers_depart_table.php) :
    // numéroté "001", "002"... à l'intérieur de chaque année plutôt qu'avec
    // un index global.
    // --------------------------------------------------------------
    protected function seederCourriersDepart(User $admin): int
    {
        $anneeCourante = (int) now()->format('Y');

        $destinataires = [
            'Ministère de l\'Enseignement Supérieur, de la Recherche et de l\'Innovation',
            'Agence Nationale de la Promotion des TIC',
            'Université Joseph KI-ZERBO',
            'Chambre de Commerce et d\'Industrie du Burkina Faso',
        ];

        $courriersCrees = [];
        $compteur = 0;

        foreach (range($anneeCourante - 2, $anneeCourante) as $annee) {
            foreach (range(1, 2) as $i) {
                $courriersCrees[] = CourrierDepart::create([
                    'annee' => $annee,
                    'numero_ordre' => str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                    'date_depart' => \Illuminate\Support\Carbon::create($annee, random_int(1, 11), random_int(1, 25))->toDateString(),
                    'destinataire' => $destinataires[$compteur % count($destinataires)],
                    'objet' => "Courrier envoyé n°{$i} de l'année {$annee}.",
                    'observation' => self::MARQUEUR_DEMO,
                    'created_by' => $admin->id,
                ]);

                $compteur++;
            }
        }

        collect($courriersCrees)->random(min(1, count($courriersCrees)))->each(fn (CourrierDepart $courrier) => $courrier->delete());

        return count($courriersCrees);
    }

    // --------------------------------------------------------------
    // N) Notes d'information : EXACT MIROIR de la section M ci-dessus
    // (même structure, demande explicite du client "même structure que le
    // courrier de départ"), `destinataire` devenant `destinataire_service`.
    // --------------------------------------------------------------
    protected function seederNotesInformation(User $admin): int
    {
        $anneeCourante = (int) now()->format('Y');

        $destinatairesServices = [
            'Tout le personnel',
            'Enseignants',
            'Secrétariat',
            'Direction générale',
        ];

        $notesCreees = [];
        $compteur = 0;

        foreach (range($anneeCourante - 2, $anneeCourante) as $annee) {
            foreach (range(1, 2) as $i) {
                $notesCreees[] = NoteInformation::create([
                    'annee' => $annee,
                    'numero_ordre' => str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                    'date_note' => \Illuminate\Support\Carbon::create($annee, random_int(1, 11), random_int(1, 25))->toDateString(),
                    'destinataire_service' => $destinatairesServices[$compteur % count($destinatairesServices)],
                    'objet' => "Note d'information n°{$i} de l'année {$annee}.",
                    'observation' => self::MARQUEUR_DEMO,
                    'created_by' => $admin->id,
                ]);

                $compteur++;
            }
        }

        collect($notesCreees)->random(min(1, count($notesCreees)))->each(fn (NoteInformation $note) => $note->delete());

        return count($notesCreees);
    }

    // --------------------------------------------------------------
    // C) Recettes — Scolarité : un dossier par année académique (les trois
    // plus récentes — contrainte d'unicité "un dossier par année"), avec
    // les trois cases fixes (Orange/Moov/Telecel Money) partiellement
    // remplies + un bordereau en plus sur le dossier le plus récent, un
    // dossier mis à la corbeille.
    // --------------------------------------------------------------
    protected function seederRecettesScolarite(User $admin, $anneesAcademiques): int
    {
        $typeDocument = TypeDocument::query()->where('code', 'RECETTE')->first();

        if (! $typeDocument) {
            return 0;
        }

        $dossiersCrees = [];

        foreach ($anneesAcademiques->take(3) as $index => $annee) {
            $dossier = RecetteScolarite::create([
                'annee_academique_id' => $annee->id,
                'created_by' => $admin->id,
            ]);
            $dossiersCrees[] = $dossier;

            // Trois cases fixes pré-créées vides, comme RecetteScolariteController::creerCasesFixes().
            $casesParRole = [];
            foreach (RecetteScolariteFichier::ROLES_FIXES as $role) {
                $casesParRole[$role] = RecetteScolariteFichier::create([
                    'recette_scolarite_id' => $dossier->id,
                    'role' => $role,
                    'numero' => null,
                    'libelle' => null,
                    'document_id' => null,
                ]);
            }

            // Orange Money toujours rempli, Moov Money un dossier sur deux,
            // Telecel Money volontairement jamais (case vide à montrer).
            $rolesRemplis = $index % 2 === 0
                ? [RecetteScolariteFichier::ROLE_ORANGE_MONEY, RecetteScolariteFichier::ROLE_MOOV_MONEY]
                : [RecetteScolariteFichier::ROLE_ORANGE_MONEY];

            foreach ($rolesRemplis as $role) {
                $document = $this->creerDocument($admin, $typeDocument, "Recette Scolarité {$annee->libelle} — ".RecetteScolariteFichier::LIBELLES_FIXES[$role]);
                $casesParRole[$role]->update(['document_id' => $document->id]);
            }

            // Un bordereau (liste libre) sur le dossier le plus récent.
            if ($index === 0) {
                $documentBordereau = $this->creerDocument($admin, $typeDocument, "Recette Scolarité {$annee->libelle} — Bordereau 1");
                RecetteScolariteFichier::create([
                    'recette_scolarite_id' => $dossier->id,
                    'role' => RecetteScolariteFichier::ROLE_BORDEREAU,
                    'numero' => 1,
                    'libelle' => null,
                    'document_id' => $documentBordereau->id,
                ]);
            }
        }

        collect($dossiersCrees)->random(min(1, count($dossiersCrees)))->each(fn (RecetteScolarite $dossier) => $dossier->delete());

        return count($dossiersCrees);
    }

    // --------------------------------------------------------------
    // D) Recettes — Dossier : un par type (Retrait diplôme / Frais de
    // soutenance) × les deux années académiques les plus récentes, avec
    // quelques fichiers de liste libre, un dossier mis à la corbeille.
    // --------------------------------------------------------------
    protected function seederRecettesDossier(User $admin, $anneesAcademiques): int
    {
        $typeDocument = TypeDocument::query()->where('code', 'RECETTE')->first();

        if (! $typeDocument) {
            return 0;
        }

        $dossiersCrees = [];

        foreach (RecetteDossier::TYPES as $type => $libelleType) {
            foreach ($anneesAcademiques->take(2) as $annee) {
                $dossier = RecetteDossier::create([
                    'annee_academique_id' => $annee->id,
                    'type' => $type,
                    'created_by' => $admin->id,
                ]);
                $dossiersCrees[] = $dossier;

                foreach (range(1, 2) as $numero) {
                    $libelle = "{$libelleType} {$annee->libelle} — Lot {$numero}";
                    $document = $this->creerDocument($admin, $typeDocument, $libelle);
                    RecetteDossierFichier::create([
                        'recette_dossier_id' => $dossier->id,
                        'numero' => $numero,
                        'libelle' => $libelle,
                        'document_id' => $document->id,
                    ]);
                }
            }
        }

        collect($dossiersCrees)->random(min(1, count($dossiersCrees)))->each(fn (RecetteDossier $dossier) => $dossier->delete());

        return count($dossiersCrees);
    }

    // --------------------------------------------------------------
    // E) Listes des étudiants (finances) — une par année académique (les
    // trois plus récentes), quelques fichiers de liste libre, une liste
    // mise à la corbeille.
    // --------------------------------------------------------------
    protected function seederListesFinancesEtudiants(User $admin, $anneesAcademiques): int
    {
        $typeDocument = TypeDocument::query()->where('code', 'LISTE_ETUDIANTS_FINANCES')->first();

        if (! $typeDocument) {
            return 0;
        }

        $listesCreees = [];

        foreach ($anneesAcademiques->take(3) as $annee) {
            $liste = ListeFinanceEtudiant::create([
                'annee_academique_id' => $annee->id,
                'created_by' => $admin->id,
            ]);
            $listesCreees[] = $liste;

            foreach (range(1, 2) as $numero) {
                $libelle = "Liste des étudiants (finances) {$annee->libelle} — Fichier {$numero}";
                $document = $this->creerDocument($admin, $typeDocument, $libelle);
                ListeFinanceEtudiantFichier::create([
                    'liste_finance_etudiant_id' => $liste->id,
                    'numero' => $numero,
                    'libelle' => $libelle,
                    'document_id' => $document->id,
                ]);
            }
        }

        collect($listesCreees)->random(min(1, count($listesCreees)))->each(fn (ListeFinanceEtudiant $liste) => $liste->delete());

        return count($listesCreees);
    }

    // --------------------------------------------------------------
    // F) Dépenses — AUCUNE nouvelle ligne (voir le docblock de la classe) :
    // juste un bordereau/fichier Excel déposé sur quelques lignes déjà
    // créées automatiquement, pour illustrer les deux états (déposé/vide).
    // --------------------------------------------------------------
    protected function enrichirDepenses(User $admin, $anneesAcademiques): int
    {
        $typeDocument = TypeDocument::query()->where('code', 'DEPENSE')->first();
        $anneeRecente = $anneesAcademiques->first();

        if (! $typeDocument || ! $anneeRecente) {
            return 0;
        }

        $categories = TypeDepense::query()->where('actif', true)->orderBy('ordre')->get();
        $compteur = 0;

        foreach ($categories as $index => $categorie) {
            $depense = Depense::query()
                ->where('annee_academique_id', $anneeRecente->id)
                ->where('type_depense_id', $categorie->id)
                ->first();

            if (! $depense) {
                continue;
            }

            // Bordereau sur toutes, fichier Excel seulement une catégorie
            // sur deux — pour montrer les deux états dans la liste.
            $documentBordereau = $this->creerDocument($admin, $typeDocument, "{$categorie->libelle} {$anneeRecente->libelle} — Bordereau");
            $depense->update(['bordereau_document_id' => $documentBordereau->id]);

            if ($index % 2 === 0) {
                $documentExcel = $this->creerDocument($admin, $typeDocument, "{$categorie->libelle} {$anneeRecente->libelle} — Fichier Excel");
                $depense->update(['excel_document_id' => $documentExcel->id]);
            }

            $compteur++;
        }

        return $compteur;
    }

    /**
     * Crée un document de démo avec un vrai fichier physique sur le disque
     * `documents` — même principe que DocumentSeeder::creerDocument() (voir
     * son docblock), simplifié : pas besoin ici d'antidater `created_at`
     * (ces modules n'ont pas de graphique "par mois" à alimenter). Un VRAI
     * PDF minimal (voir App\Support\FichiersDemo), pas un texte de
     * remplacement sous une extension .pdf — même correction que
     * DocumentSeeder, pour que "Voir" (aperçu navigateur) fonctionne aussi
     * sur ces documents.
     */
    protected function creerDocument(User $admin, TypeDocument $typeDocument, string $libelle): Document
    {
        $nomOriginal = Str::limit(Str::slug($libelle, '-'), 80, '').'.pdf';
        $chemin = 'uploads/'.Str::uuid().'.pdf';

        Storage::disk('documents')->put($chemin, FichiersDemo::pdf($libelle, [self::MARQUEUR_DEMO]));

        return Document::create([
            'description' => $libelle.' — '.self::MARQUEUR_DEMO,
            'type_document_id' => $typeDocument->id,
            'chemin' => $chemin,
            'nom_original' => $nomOriginal,
            'extension' => 'pdf',
            'taille' => Storage::disk('documents')->size($chemin),
            'uploaded_by' => $admin->id,
        ]);
    }
}
