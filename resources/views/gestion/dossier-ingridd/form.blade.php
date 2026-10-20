@extends('layouts.gestion')

@section('title', ($piece ? 'Modifier — ' : 'Ajouter — ').'une pièce du Dossier INGRIDD')

@section('content')
<h1 class="h3">Dossier INGRIDD</h1>
<h2 class="h5">{{ $piece ? 'Modifier' : 'Ajouter' }} une pièce</h2>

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
      action="{{ $piece ? route('gestion.dossier-ingridd.update', $piece->id) : route('gestion.dossier-ingridd.store') }}">
    @csrf
    @if ($piece) @method('PUT') @endif

    <div class="row g-3">
        <div class="col-md-8">
            <label class="form-label">Libellé <span class="text-danger">*</span></label>
            <input type="text" name="libelle" class="form-control" maxlength="150"
                   value="{{ old('libelle', $piece->libelle ?? '') }}" required>
            <div class="form-text">Le nom de la pièce (ex. « RCCM de INGRIDD »).</div>
        </div>

        <div class="col-md-4">
            <label class="form-label">Ordre d'affichage <span class="text-danger">*</span></label>
            <input type="number" name="ordre" class="form-control" min="0"
                   value="{{ old('ordre', $piece->ordre ?? 0) }}" required>
        </div>

        <div class="col-12">
            <div class="form-check">
                <input type="hidden" name="actif" value="0">
                <input type="checkbox" name="actif" id="actif" class="form-check-input" value="1"
                       @checked(old('actif', $piece->actif ?? true))>
                <label class="form-check-label" for="actif">Actif</label>
            </div>
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary">{{ $piece ? 'Enregistrer' : 'Ajouter' }}</button>
        <a href="{{ route('gestion.dossier-ingridd.index') }}" class="btn btn-outline-secondary">Annuler</a>
    </div>
</form>
</div>
</div>
@endsection
