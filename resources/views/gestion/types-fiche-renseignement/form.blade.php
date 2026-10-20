@extends('layouts.gestion')

@section('title', ($type ? 'Modifier — ' : 'Ajouter — ').'un type de fiche de renseignement')

@section('content')
<h1 class="h3">Types de fiches de renseignement</h1>
<h2 class="h5">{{ $type ? 'Modifier' : 'Ajouter' }}</h2>

@if ($errors->any())
    <div class="alert alert-danger" style="max-width: 780px;">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

<div class="card shadow-sm" style="max-width: 780px;">
<div class="card-body">
<form method="POST"
      action="{{ $type ? route('gestion.types-fiche-renseignement.update', $type->id) : route('gestion.types-fiche-renseignement.store') }}">
    @csrf
    @if ($type) @method('PUT') @endif

    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label">Code <span class="text-danger">*</span></label>
            <input type="text" name="code" class="form-control" maxlength="50"
                   value="{{ old('code', $type->code ?? '') }}"
                   {{ $type ? 'disabled' : 'required' }}>
            @if ($type)
                <div class="form-text">Le code ne peut plus être modifié après création.</div>
            @endif
        </div>

        <div class="col-md-6">
            <label class="form-label">Ordre d'affichage <span class="text-danger">*</span></label>
            <input type="number" name="ordre" class="form-control" min="0"
                   value="{{ old('ordre', $type->ordre ?? 0) }}" required>
        </div>

        <div class="col-md-8">
            <label class="form-label">Libellé <span class="text-danger">*</span></label>
            <input type="text" name="libelle" class="form-control" maxlength="150"
                   value="{{ old('libelle', $type->libelle ?? '') }}" required>
            <div class="form-text">Le nom affiché (ex. « Fiche de renseignement — inscription »).</div>
        </div>

        <div class="col-12">
            <div class="form-check">
                <input type="hidden" name="lie_a_filiere" value="0">
                <input type="checkbox" name="lie_a_filiere" id="lie_a_filiere" class="form-check-input" value="1"
                       @checked(old('lie_a_filiere', $type->lie_a_filiere ?? false)) {{ $type ? 'disabled' : '' }}>
                <label class="form-check-label" for="lie_a_filiere">Une fiche par filière</label>
            </div>
            <div class="form-text">
                Cochée : une case est créée automatiquement pour chaque filière active (et pour toute nouvelle filière créée ensuite).
                Décochée : une seule fiche générique, sans lien avec les filières.
                @if ($type)
                    Ce choix ne peut plus être modifié après création.
                @endif
            </div>
        </div>

        <div class="col-12">
            <div class="form-check">
                <input type="hidden" name="actif" value="0">
                <input type="checkbox" name="actif" id="actif" class="form-check-input" value="1"
                       @checked(old('actif', $type->actif ?? true))>
                <label class="form-check-label" for="actif">Actif</label>
            </div>
            <div class="form-text">Un type inactif n'apparaît plus sur les nouvelles fiches et n'est plus ajouté rétroactivement — les cases déjà créées restent inchangées.</div>
        </div>

        <div class="col-12">
            <div class="alert alert-info mb-0 small">
                <i class="bi bi-info-circle"></i>
                Ajouter (ou réactiver) un type crée automatiquement sa/ses case(s) — voir ci-dessus. Les cases déjà créées ne sont jamais retirées automatiquement.
            </div>
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary">{{ $type ? 'Enregistrer' : 'Ajouter' }}</button>
        <a href="{{ route('gestion.types-fiche-renseignement.index') }}" class="btn btn-outline-secondary">Annuler</a>
    </div>
</form>
</div>
</div>
@endsection
