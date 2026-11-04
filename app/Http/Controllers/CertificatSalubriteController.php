<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\CertificatSalubrite;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Gestion du Certificat de salubrité — demande explicite du client ("comme
 * pour la gestion des états financiers, j'ai besoin d'un menu pour... la
 * Gestion Certificat de Salubrité qui est par année"), EXACT MIROIR
 * d'App\Http\Controllers\EtatFinancierController (voir son docblock pour le
 * détail complet des choix de structure) : un enregistrement = une année
 * civile + un fichier déposé (un vrai App\Models\Document) + une observation,
 * UN SEUL fichier par enregistrement (`document_id` directement sur
 * App\Models\CertificatSalubrite, pas de table de "cases" séparée).
 */
class CertificatSalubriteController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        // Filtres — EXACT MIROIR de ClassementMesriController::index() (demande
        // explicite du client, "ajoute d'autre filtres... pour faciliter les
        // recherches").
        $anneeFiltre = $request->integer('annee') ?: null;
        $fichierFiltre = $request->string('fichier')->toString();
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'annee', 'desc');

        $certificats = CertificatSalubrite::query()
            ->with('document')
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', fn ($q) => $q->where('observation', 'like', "%{$recherche}%"));

        $this->appliquerTri($certificats, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $certificats = $certificats->paginate(10)->withQueryString();

        return view('gestion.certificats-salubrite.index', [
            'certificats' => $certificats,
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'fichierFiltre' => $fichierFiltre,
            'recherche' => $recherche,
            'anneesDisponibles' => CertificatSalubrite::query()->distinct()->orderByDesc('annee')->pluck('annee'),
            'corbeillePeutEtreVidee' => $corbeille && CertificatSalubrite::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, string> */
    protected function colonnesTriables(): array
    {
        return [
            'annee' => 'annee',
            'fichier' => 'document_id',
            'observation' => 'observation',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'create'), 403);

        return view('gestion.certificats-salubrite.form', ['certificat' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $certificat = CertificatSalubrite::create($donnees);

        return redirect()
            ->route('gestion.certificats-salubrite.show', $certificat)
            ->with('succes', 'Certificat de salubrité créé. Vous pouvez maintenant y déposer le fichier.');
    }

    public function show(CertificatSalubrite $certificat): View
    {
        $certificat->load(['document', 'creePar']);

        $parametres = Parametre::actuel();

        return view('gestion.certificats-salubrite.show', [
            'certificat' => $certificat,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    public function edit(CertificatSalubrite $certificat): View
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'edit'), 403);

        return view('gestion.certificats-salubrite.form', ['certificat' => $certificat]);
    }

    public function update(Request $request, CertificatSalubrite $certificat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'edit'), 403);

        $certificat->update($this->valider($request, $certificat));

        return redirect()
            ->route('gestion.certificats-salubrite.show', $certificat)
            ->with('succes', 'Certificat de salubrité modifié.');
    }

    public function destroy(CertificatSalubrite $certificat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'delete'), 403);

        $certificat->delete();
        $this->mettreDocumentALaCorbeille($certificat);

        return redirect()->route('gestion.certificats-salubrite.index')->with('succes', 'Certificat de salubrité mis à la corbeille.');
    }

    public function restore(int $certificat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'delete'), 403);

        $trouve = CertificatSalubrite::onlyTrashed()->findOrFail($certificat);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Certificat de salubrité restauré.');
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR d'EtatFinancierController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(CertificatSalubrite $certificat): void
    {
        if (! $certificat->document_id) {
            return;
        }

        $document = Document::query()->find($certificat->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(CertificatSalubrite $certificat): void
    {
        if ($certificat->document_id) {
            Document::onlyTrashed()->find($certificat->document_id)?->restore();
        }
    }

    public function forceDestroy(int $certificat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'delete_definitif'), 403);

        $trouve = CertificatSalubrite::onlyTrashed()->findOrFail($certificat);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.certificats-salubrite.index', ['corbeille' => 1])->with('succes', 'Certificat de salubrité supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'delete_definitif'), 403);

        $certificats = CertificatSalubrite::onlyTrashed()->get();

        foreach ($certificats as $certificat) {
            if ($certificat->document_id) {
                Document::query()->find($certificat->document_id)?->delete();
            }

            $certificat->forceDelete();
        }

        return redirect()
            ->route('gestion.certificats-salubrite.index', ['corbeille' => 1])
            ->with('succes', $certificats->count().' certificat(s) de salubrité supprimé(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles — EXACT MIROIR d'EtatFinancierController::purgerAnciennes().
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $certificats = CertificatSalubrite::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($certificats as $certificat) {
            if ($certificat->document_id) {
                Document::query()->find($certificat->document_id)?->delete();
            }

            $certificat->forceDelete();
        }

        return ['supprimes' => $certificats->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'delete'), 403);

        $donnees = $request->validate([
            'certificats' => ['required', 'array', 'min:1'],
            'certificats.*' => ['integer'],
        ]);

        $certificats = CertificatSalubrite::query()->whereIn('id', $donnees['certificats'])->get();

        foreach ($certificats as $certificat) {
            $certificat->delete();
            $this->mettreDocumentALaCorbeille($certificat);
        }

        return back()->with('succes', $certificats->count().' certificat(s) de salubrité mis à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'delete'), 403);

        $donnees = $request->validate([
            'certificats' => ['required', 'array', 'min:1'],
            'certificats.*' => ['integer'],
        ]);

        $certificats = CertificatSalubrite::onlyTrashed()->whereIn('id', $donnees['certificats'])->get();

        foreach ($certificats as $certificat) {
            $certificat->restore();
            $this->restaurerDocument($certificat);
        }

        return back()->with('succes', $certificats->count().' certificat(s) de salubrité restauré(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'certificats' => ['required', 'array', 'min:1'],
            'certificats.*' => ['integer'],
        ]);

        $certificats = CertificatSalubrite::onlyTrashed()->whereIn('id', $donnees['certificats'])->get();

        foreach ($certificats as $certificat) {
            if ($certificat->document_id) {
                Document::query()->find($certificat->document_id)?->delete();
            }

            $certificat->forceDelete();
        }

        return back()->with('succes', $certificats->count().' certificat(s) de salubrité supprimé(s) définitivement.');
    }

    /** Dépose (ou remplace) LE fichier du certificat — case fixe unique, voir le docblock de la classe. */
    public function uploaderFichier(Request $request, CertificatSalubrite $certificat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($certificat->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $certificat);

        $ancienDocumentId = $certificat->document_id;
        $certificat->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(CertificatSalubrite $certificat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('certificats_salubrite', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($certificat->document);
        if ($reponse) {
            return $reponse;
        }

        if ($certificat->document_id) {
            Document::query()->find($certificat->document_id)?->delete();
            $certificat->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?CertificatSalubrite $certificat = null): array
    {
        return $request->validate([
            // max dynamique = année civile en cours — EXACT MIROIR du garde-fou
            // ajouté à EtatFinancierController::valider() (demande explicite
            // du client, incohérence signalée sur les champs date/année).
            // BUG CORRIGÉ ICI : l'unicité ignorait les lignes à la corbeille,
            // alors que la table n'a plus de contrainte unique brute en base
            // (voir le docblock de la migration create_certificats_salubrite_table) —
            // sans ce ->whereNull('deleted_at'), impossible de recréer un
            // enregistrement pour une année dont l'ancien est seulement à la
            // corbeille.
            'annee' => [
                'required', 'integer', 'min:2000', 'max:'.now()->year,
                Rule::unique('certificats_salubrite', 'annee')
                    ->where(fn ($q) => $q->whereNull('deleted_at'))
                    ->ignore($certificat?->id),
            ],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** Dépose le fichier envoyé et crée le App\Models\Document derrière — EXACT MIROIR d'EtatFinancierController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, CertificatSalubrite $certificat): Document
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"CERTIFICAT_SALUBRITE\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;
        $mimesAutorises = TypesFichiers::mimesPour($parametres->types_fichiers_autorises);

        $donnees = $request->validate([
            'fichier' => [
                'required',
                'file',
                'max:'.$tailleMaxKo,
                Rule::when(! empty($mimesAutorises), ['mimetypes:'.implode(',', $mimesAutorises)]),
            ],
        ]);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => 'Certificat de salubrité '.$certificat->annee,
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Type de document CERTIFICAT_SALUBRITE déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'CERTIFICAT_SALUBRITE')->first();
    }
}
