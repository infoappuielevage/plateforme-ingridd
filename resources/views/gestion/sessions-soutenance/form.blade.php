@extends('layouts.gestion')

@section('title', ($session ? 'Modifier — ' : 'Nouvelle — ').'session de soutenance')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $session ? 'Modifier la session de soutenance' : 'Nouvelle session de soutenance' }}</h1>
    <a href="{{ $session ? route('gestion.sessions-soutenance.show', $session->id) : route('gestion.sessions-soutenance.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@if ($errors->any())
    <div class="alert alert-danger">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

@php $v = fn (string $champ, $defaut = null) => old($champ, $session->{$champ} ?? $defaut); @endphp

<div class="card shadow-sm" style="max-width: 780px;">
    <div class="card-body">
        <form method="POST"
              action="{{ $session ? route('gestion.sessions-soutenance.update', $session->id) : route('gestion.sessions-soutenance.store') }}">
            @csrf
            @if ($session) @method('PUT') @endif

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Session de soutenance <span class="text-danger">*</span></label>
                    <select name="type" class="form-select" required>
                        @foreach ($types as $valeur => $libelle)
                            <option value="{{ $valeur }}" @selected($v('type', \App\Models\SessionSoutenance::TYPE_NORMALE) === $valeur)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Période — du <span class="text-danger">*</span></label>
                    <input type="date" name="date_debut" class="form-control"
                           value="{{ $v('date_debut') instanceof \Illuminate\Support\Carbon ? $v('date_debut')->format('Y-m-d') : $v('date_debut') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Période — au <span class="text-danger">*</span></label>
                    <input type="date" name="date_fin" class="form-control"
                           value="{{ $v('date_fin') instanceof \Illuminate\Support\Carbon ? $v('date_fin')->format('Y-m-d') : $v('date_fin') }}" required>
                    <div class="form-text">Exemple : « 10 Août 2026 - 15 Août 2026 ».</div>
                </div>
            </div>

            <div class="mt-4">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg"></i> {{ $session ? 'Enregistrer' : 'Créer la session' }}
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
