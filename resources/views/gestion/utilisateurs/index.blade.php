@extends('layouts.gestion')

@section('title', 'Utilisateurs')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Utilisateurs</h1>
    <a href="{{ route('gestion.utilisateurs.create') }}" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Ajouter
    </a>
</div>

{{-- Filtres nom/rôle/email — demande explicite du client, même pattern que
     resources/views/gestion/etudiants/index.blade.php. --}}
<div class="card shadow-sm p-3 mb-3">
    <form method="GET" action="{{ route('gestion.utilisateurs.index') }}" class="row g-2 align-items-end" id="formFiltresUtilisateurs">
        <div class="col-md-4">
            <label class="form-label small">Nom</label>
            <input type="text" name="name" id="rechercheNomFiltreUtilisateurs" class="form-control" value="{{ request('name') }}">
        </div>
        <div class="col-md-3">
            <label class="form-label small">Rôle</label>
            <select name="role" class="form-select filtre-auto">
                <option value="">Tous</option>
                @foreach ($roles as $slug => $nom)
                    <option value="{{ $slug }}" @selected(request('role') === $slug)>{{ $nom }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small">Email</label>
            <input type="text" name="email" id="rechercheEmailFiltreUtilisateurs" class="form-control" value="{{ request('email') }}">
        </div>
        <div class="col-12 d-flex gap-2">
            <button type="submit" class="btn btn-primary" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->hasAny(['name', 'role', 'email']))
                <a href="{{ route('gestion.utilisateurs.index') }}" class="btn btn-outline-secondary" title="Réinitialiser les filtres">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            @endif
        </div>
    </form>
</div>

<script>
    document.querySelectorAll('#formFiltresUtilisateurs .filtre-auto').forEach(function (select) {
        select.addEventListener('change', function () {
            document.getElementById('formFiltresUtilisateurs').submit();
        });
    });

    ['rechercheNomFiltreUtilisateurs', 'rechercheEmailFiltreUtilisateurs'].forEach(function (id) {
        var champ = document.getElementById(id);
        if (! champ) {
            return;
        }
        var delai;
        champ.addEventListener('input', function () {
            clearTimeout(delai);
            delai = setTimeout(function () {
                document.getElementById('formFiltresUtilisateurs').submit();
            }, 600);
        });
    });
</script>

<form id="formSelectionUtilisateur" method="POST" class="d-none">
    @csrf
</form>

<div id="barreActionsGroupeesUtilisateur" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
    <span><strong id="compteurSelectionUtilisateur">0</strong> élément(s) sélectionné(s)</span>
    <div class="d-flex gap-2">
        <button type="submit" form="formSelectionUtilisateur" formaction="{{ route('gestion.utilisateurs.supprimer-groupe') }}"
                class="btn btn-sm btn-outline-danger"
                onclick="return confirm('Supprimer définitivement les utilisateurs sélectionnés ? Cette action est irréversible (votre propre compte sera ignoré s\'il est sélectionné).');">
            <i class="bi bi-trash3"></i> Supprimer la sélection
        </button>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 2rem;">
                        <input type="checkbox" class="form-check-input" id="selectionnerTousUtilisateur" title="Tout sélectionner">
                    </th>
                    <x-th-triable cle="name" libelle="Nom" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.utilisateurs.index" />
                    <x-th-triable cle="email" libelle="Email" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.utilisateurs.index" />
                    <x-th-triable cle="role" libelle="Rôle" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.utilisateurs.index" />
                    <x-th-triable cle="bloque_at" libelle="Statut" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.utilisateurs.index" />
                    <x-th-triable cle="derniere_connexion_at" libelle="Dernière connexion" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.utilisateurs.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($utilisateurs as $utilisateur)
                    <tr>
                        <td>
                            @unless ($utilisateur->id === auth()->id())
                                <input type="checkbox" class="form-check-input case-selection-utilisateur"
                                       name="ids[]" value="{{ $utilisateur->id }}" form="formSelectionUtilisateur">
                            @endunless
                        </td>
                        <td>{{ $utilisateur->name }}</td>
                        <td>{{ $utilisateur->email }}</td>
                        <td><span class="badge text-bg-secondary">{{ $utilisateur->role }}</span></td>
                        <td>
                            @if ($utilisateur->estBloque())
                                <span class="badge text-bg-danger" title="Bloqué le {{ $utilisateur->bloque_at->format('d/m/Y H:i') }}">
                                    <i class="bi bi-slash-circle"></i> Bloqué
                                </span>
                            @else
                                <span class="badge text-bg-success">Actif</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ $utilisateur->derniere_connexion_at?->format('d/m/Y H:i') ?? '—' }}</td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('gestion.utilisateurs.edit', $utilisateur->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="POST" action="{{ route('gestion.utilisateurs.reinitialiser-mot-de-passe', $utilisateur->id) }}" class="d-inline"
                                      onsubmit="return confirm('Envoyer un lien de réinitialisation du mot de passe à {{ $utilisateur->email }} ?');">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-secondary" title="Réinitialiser le mot de passe">
                                        <i class="bi bi-key"></i>
                                    </button>
                                </form>
                                @unless ($utilisateur->id === auth()->id())
                                    <form method="POST" action="{{ route('gestion.utilisateurs.bloquer', $utilisateur->id) }}" class="d-inline"
                                          onsubmit="return confirm('{{ $utilisateur->estBloque() ? 'Débloquer' : 'Bloquer' }} ce compte ?');">
                                        @csrf
                                        <button type="submit" class="btn {{ $utilisateur->estBloque() ? 'btn-outline-success' : 'btn-outline-warning' }}"
                                                title="{{ $utilisateur->estBloque() ? 'Débloquer' : 'Bloquer' }}">
                                            <i class="bi {{ $utilisateur->estBloque() ? 'bi-unlock' : 'bi-lock' }}"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('gestion.utilisateurs.destroy', $utilisateur->id) }}" class="d-inline"
                                          onsubmit="return confirm('Supprimer cet utilisateur ?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger" title="Supprimer">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </form>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="empty-state text-center py-5">
                                <p class="text-muted mb-0">Aucun utilisateur.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($utilisateurs->hasPages())
        <div class="card-footer bg-transparent">
            {{ $utilisateurs->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    {{-- Sélection groupée — même principe que gestion/referentiels/index.blade.php. --}}
    <script>
        (function () {
            const casesLigne = document.querySelectorAll('.case-selection-utilisateur');
            if (! casesLigne.length) return;

            const caseTout = document.getElementById('selectionnerTousUtilisateur');
            const barre = document.getElementById('barreActionsGroupeesUtilisateur');
            const compteur = document.getElementById('compteurSelectionUtilisateur');

            function casesCochees() {
                return Array.from(casesLigne).filter(function (c) { return c.checked; });
            }

            function actualiserBarre() {
                const nombre = casesCochees().length;
                barre.classList.toggle('d-none', nombre === 0);
                barre.classList.toggle('d-flex', nombre > 0);
                compteur.textContent = nombre;
                if (caseTout) {
                    caseTout.checked = nombre > 0 && nombre === casesLigne.length;
                    caseTout.indeterminate = nombre > 0 && nombre < casesLigne.length;
                }
            }

            casesLigne.forEach(function (c) {
                c.addEventListener('change', actualiserBarre);
            });

            if (caseTout) {
                caseTout.addEventListener('change', function () {
                    casesLigne.forEach(function (c) { c.checked = caseTout.checked; });
                    actualiserBarre();
                });
            }

            actualiserBarre();
        })();
    </script>
@endsection
