@extends('layouts.gestion')

@section('title', 'Données de démonstration')

@section('content')
<div class="page-header-hero mb-3">
    <h1 class="h3 mb-0">Données de démonstration</h1>
</div>

@if ($adminsParDefaut->isNotEmpty())
    <div class="alert alert-danger d-flex gap-2">
        <i class="bi bi-shield-exclamation fs-5"></i>
        <div>
            <strong>Mot de passe d'installation encore actif</strong> pour :
            {{ $adminsParDefaut->pluck('email')->implode(', ') }}.
            N'importe qui connaissant ce mot de passe peut se connecter en administrateur.
            Changez-le depuis <a href="{{ route('gestion.utilisateurs.index') }}">Utilisateurs</a> (ou votre profil).
        </div>
    </div>
@endif

@if ($inventaire['total'] === 0)
    <div class="card shadow-sm">
        <div class="card-body text-center py-5">
            <i class="bi bi-check2-circle fs-1 text-success"></i>
            <p class="mb-0 mt-2">Aucune donnée de démonstration sur cette plateforme.</p>
        </div>
    </div>
@else
    <p class="text-muted small">
        Éléments créés par les jeux d'essai, reconnus par leurs marqueurs (« document de démonstration », adresses <code>@ingridd.local</code>...).
        Les vraies données ne sont jamais concernées. Une sauvegarde de la base est faite automatiquement avant chaque nettoyage.
    </p>

    <div class="row g-3">
        {{-- Contenus --}}
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <h2 class="h6"><i class="bi bi-file-earmark-text"></i> Documents et fiches</h2>
                    @php $nombreFiches = array_sum($inventaire['fiches']) + $inventaire['champs']; @endphp
                    @if ($inventaire['documents'] + $nombreFiches === 0)
                        <p class="text-muted small mb-0"><i class="bi bi-check2"></i> Rien à nettoyer.</p>
                    @else
                        <p class="small mb-2"><strong>{{ $inventaire['documents'] }}</strong> document(s) et <strong>{{ $nombreFiches }}</strong> fiche(s) liée(s).</p>
                        <details class="small mb-3">
                            <summary class="text-muted">Détail</summary>
                            <ul class="mb-0 mt-1">
                                @foreach ($inventaire['fiches'] as $table => $nombre)
                                    <li>{{ ucfirst(str_replace('_', ' ', $table)) }} : {{ $nombre }}</li>
                                @endforeach
                                @if ($inventaire['champs'])
                                    <li>Champs supplémentaires « Démo » : {{ $inventaire['champs'] }}</li>
                                @endif
                            </ul>
                        </details>
                        <form method="POST" action="{{ route('gestion.donnees-demo.contenus') }}"
                              onsubmit="return confirm('Supprimer définitivement ces documents et fiches de démonstration (fichiers compris) ? Une sauvegarde de la base sera faite juste avant.');">
                            @csrf
                            <button type="submit" class="btn btn-danger btn-sm"><i class="bi bi-trash3"></i> Supprimer</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- Comptes --}}
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <h2 class="h6"><i class="bi bi-people"></i> Comptes de démonstration</h2>
                    @if ($inventaire['comptes']->isEmpty() && ! $inventaire['fiches_rh'])
                        <p class="text-muted small mb-0"><i class="bi bi-check2"></i> Rien à nettoyer.</p>
                    @else
                        <form method="POST" action="{{ route('gestion.donnees-demo.comptes') }}"
                              onsubmit="return confirm('Bloquer les comptes cochés (nouveau mot de passe aléatoire) et supprimer les fiches RH de démonstration ?');">
                            @csrf
                            <p class="small text-muted mb-2">Mot de passe connu de tous (« password »). Ils sont bloqués, pas supprimés (ils restent visibles dans l'historique). Décochez un compte réellement utilisé.</p>
                            <div class="small mb-3" style="max-height: 12rem; overflow:auto;">
                                @foreach ($inventaire['comptes'] as $compte)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="comptes[]" value="{{ $compte->id }}" id="compte{{ $compte->id }}" @checked(! $compte->estBloque())>
                                        <label class="form-check-label" for="compte{{ $compte->id }}">
                                            {{ $compte->email }}
                                            @if ($compte->estBloque())<span class="badge text-bg-secondary">déjà bloqué</span>@endif
                                        </label>
                                    </div>
                                @endforeach
                                @if ($inventaire['fiches_rh'])
                                    <div class="text-muted mt-1">+ {{ $inventaire['fiches_rh'] }} fiche(s) personnel/enseignant de démonstration.</div>
                                @endif
                            </div>
                            <button type="submit" class="btn btn-warning btn-sm"><i class="bi bi-person-lock"></i> Bloquer la sélection</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- Fausses sauvegardes --}}
        @if (count($inventaire['sauvegardes']))
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <h2 class="h6"><i class="bi bi-archive"></i> Fausses sauvegardes</h2>
                        <p class="small mb-3"><strong>{{ count($inventaire['sauvegardes']) }}</strong> fichier(s) « sauvegarde-demo » (inutilisables : ce ne sont pas de vraies archives).</p>
                        <form method="POST" action="{{ route('gestion.donnees-demo.sauvegardes') }}">
                            @csrf
                            <button type="submit" class="btn btn-danger btn-sm"><i class="bi bi-trash3"></i> Supprimer</button>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endif
@endsection
