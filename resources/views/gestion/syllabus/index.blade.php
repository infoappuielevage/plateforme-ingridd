@extends('layouts.gestion')

@section('title', 'Syllabus')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Syllabus</h1>
        <p class="text-muted small mb-0">Choisissez un programme pour gérer la liste de ses modules et leurs syllabus.</p>
    </div>
    @if (\App\Support\ResourceAccess::can('curricula', 'view'))
        <a href="{{ route('gestion.curricula.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-signpost-split"></i> Curricula
        </a>
    @endif
</div>

{{-- Filtres — demande explicite du client ("ajoute d'autre filtres... pour
     faciliter les recherches") : par niveau, par filière, et une recherche
     libre sur le libellé du programme. --}}
<div class="card shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="GET" id="formFiltresSyllabusIndex" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">Niveau</label>
                <select name="niveau_id" class="form-select form-select-sm filtre-auto-syllabus-index">
                    <option value="">Tous</option>
                    @foreach ($niveaux as $niveau)
                        <option value="{{ $niveau->id }}" @selected((int) $niveauFiltre === $niveau->id)>{{ $niveau->libelle }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Filière</label>
                <select name="filiere_id" class="form-select form-select-sm filtre-auto-syllabus-index">
                    <option value="">Toutes</option>
                    @foreach ($filieres as $filiere)
                        <option value="{{ $filiere->id }}" @selected((int) $filiereFiltre === $filiere->id)>{{ $filiere->libelle }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Recherche (programme)</label>
                <input type="text" name="recherche" id="rechercheFiltreSyllabusIndex" class="form-control form-control-sm" value="{{ $recherche }}">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                @if ($niveauFiltre || $filiereFiltre || $recherche !== '')
                    <a href="{{ route('gestion.syllabus.index') }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                        <i class="bi bi-arrow-clockwise"></i>
                    </a>
                @endif
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Programme</th>
                    <th>Modules</th>
                    <th>Syllabus déposés</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($programmes as $programme)
                    <tr>
                        <td class="fw-semibold">
                            {{ $programme->libelleAffiche() }}
                            @unless ($programme->actif)
                                <span class="badge text-bg-secondary ms-1">Inactif</span>
                            @endunless
                        </td>
                        <td class="text-muted small">{{ $programme->modules_count }}</td>
                        <td class="text-muted small">{{ $programme->modules_avec_syllabus_count }}</td>
                        <td class="text-end">
                            <a href="{{ route('gestion.syllabus.show', $programme->id) }}" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-book-half"></i> Gérer
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-book fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    Aucun programme pour l'instant
                                    @if (\App\Support\ResourceAccess::can('curricula', 'create'))
                                        — créez-en un depuis <a href="{{ route('gestion.curricula.create') }}">Curricula</a>.
                                    @else
                                        .
                                    @endif
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@section('scripts')
    {{-- Filtres auto-filtrants — EXACT MIROIR de
         resources/views/gestion/classement-mesri/index.blade.php. --}}
    <script>
        (function () {
            const formulaire = document.getElementById('formFiltresSyllabusIndex');
            if (! formulaire) return;

            formulaire.querySelectorAll('.filtre-auto-syllabus-index').forEach(function (champ) {
                champ.addEventListener('change', function () { formulaire.submit(); });
            });

            const champRecherche = document.getElementById('rechercheFiltreSyllabusIndex');
            if (champRecherche) {
                let delai;
                champRecherche.addEventListener('input', function () {
                    clearTimeout(delai);
                    delai = setTimeout(function () { formulaire.submit(); }, 600);
                });
            }
        })();
    </script>
@endsection
