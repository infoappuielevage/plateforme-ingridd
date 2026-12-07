@extends('layouts.gestion')

@section('title', 'Rôles & permissions')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Rôles &amp; permissions</h1>
    <a href="{{ route('gestion.roles.create') }}" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Ajouter
    </a>
</div>

<form id="formSelectionRole" method="POST" class="d-none">
    @csrf
</form>

<div id="barreActionsGroupeesRole" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
    <span><strong id="compteurSelectionRole">0</strong> élément(s) sélectionné(s)</span>
    <div class="d-flex gap-2">
        <button type="submit" form="formSelectionRole" formaction="{{ route('gestion.roles.supprimer-groupe') }}"
                class="btn btn-sm btn-outline-danger"
                onclick="return confirm('Supprimer définitivement les rôles sélectionnés ? Cette action est irréversible (le rôle \'admin\' sera ignoré s\'il est sélectionné).');">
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
                        <input type="checkbox" class="form-check-input" id="selectionnerTousRole" title="Tout sélectionner">
                    </th>
                    <x-th-triable cle="slug" libelle="Identifiant" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.roles.index" />
                    <x-th-triable cle="name" libelle="Nom" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.roles.index" />
                    <x-th-triable cle="users_count" libelle="Utilisateurs" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.roles.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($roles as $role)
                    <tr>
                        <td>
                            @unless ($role->slug === \App\Models\User::ROLE_ADMIN)
                                <input type="checkbox" class="form-check-input case-selection-role"
                                       name="ids[]" value="{{ $role->id }}" form="formSelectionRole">
                            @endunless
                        </td>
                        <td><code>{{ $role->slug }}</code></td>
                        <td>{{ $role->name }}</td>
                        <td class="text-muted small">{{ $role->users_count }}</td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('gestion.roles.edit', $role->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                @unless ($role->slug === \App\Models\User::ROLE_ADMIN)
                                    <form method="POST" action="{{ route('gestion.roles.destroy', $role->id) }}" class="d-inline"
                                          onsubmit="return confirm('Supprimer ce rôle ? Les utilisateurs qui l\'ont encore perdront tous leurs droits (sauf connexion).');">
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
                        <td colspan="5">
                            <div class="empty-state text-center py-5">
                                <p class="text-muted mb-0">Aucun rôle.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($roles->hasPages())
        <div class="card-footer bg-transparent">
            {{ $roles->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    {{-- Sélection groupée — même principe que gestion/referentiels/index.blade.php. --}}
    <script>
        (function () {
            const casesLigne = document.querySelectorAll('.case-selection-role');
            if (! casesLigne.length) return;

            const caseTout = document.getElementById('selectionnerTousRole');
            const barre = document.getElementById('barreActionsGroupeesRole');
            const compteur = document.getElementById('compteurSelectionRole');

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
