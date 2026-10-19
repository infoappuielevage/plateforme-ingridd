@extends('layouts.gestion')

@section('title', 'Syllabus — '.$programme->libelleAffiche())

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Syllabus — {{ $programme->libelleAffiche() }}</h1>
        <p class="text-muted small mb-0">La liste des modules de ce programme, chacun son syllabus{{ $corbeille ? ' — corbeille' : '' }}.</p>
    </div>
    @php
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('syllabus', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('syllabus', 'delete_definitif');
        $peutModifier = \App\Support\ResourceAccess::can('syllabus', 'edit');
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.syllabus.show', $programme->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.syllabus.corbeille.vider', $programme->id) }}" class="d-inline"
                      onsubmit="return confirm('Tous les modules actuellement dans la corbeille de ce programme seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.syllabus.show', ['programme' => $programme->id, 'corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            <a href="{{ route('gestion.syllabus.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Tous les programmes
            </a>
        @endif
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-danger">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

@if (session('succes'))
    <div class="alert alert-success">{{ session('succes') }}</div>
@endif

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 90px;">Code</th>
                    <th>Module</th>
                    <th>Syllabus</th>
                    <th style="width: 90px;">Ordre</th>
                    <th style="width: 90px;">Actif</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($modules as $module)
                    <tr>
                        <td class="text-muted small">{{ $module->code }}</td>
                        <td>
                            @if (! $corbeille && $peutModifier)
                                <button type="button" class="btn btn-link btn-sm p-0" data-bs-toggle="collapse" data-bs-target="#modifierModule{{ $module->id }}">
                                    {{ $module->libelle }}
                                </button>
                            @else
                                {{ $module->libelle }}
                            @endif
                        </td>
                        <td style="min-width: 260px;">
                            @if (! $corbeille)
                                @include('gestion.partials._case_document', [
                                    'document' => $module->syllabus,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutMettreCorbeille,
                                    'routeStore' => route('gestion.syllabus.modules.fichier.store', ['programme' => $programme->id, 'module' => $module->id]),
                                    'routeDestroy' => route('gestion.syllabus.modules.fichier.destroy', ['programme' => $programme->id, 'module' => $module->id]),
                                    'idSuffix' => 'Syllabus'.$module->id,
                                ])
                            @else
                                <span class="text-muted small">{{ $module->syllabus?->nom_original ?? 'Aucun document déposé.' }}</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ $module->ordre }}</td>
                        <td>
                            @if ($module->actif)
                                <span class="badge text-bg-success">Actif</span>
                            @else
                                <span class="badge text-bg-secondary">Inactif</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.syllabus.modules.destroy', ['programme' => $programme->id, 'module' => $module->id]) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce module à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.syllabus.modules.restore', ['programme' => $programme->id, 'module' => $module->id]) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.syllabus.modules.force-destroy', ['programme' => $programme->id, 'module' => $module->id]) }}" class="d-inline"
                                              onsubmit="return confirm('Supprimer définitivement ? Cette action est irréversible.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Supprimer définitivement">
                                                <i class="bi bi-x-circle"></i>
                                            </button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                    @if (! $corbeille && $peutModifier)
                        <tr class="collapse" id="modifierModule{{ $module->id }}">
                            <td colspan="6" class="bg-light">
                                <form method="POST" action="{{ route('gestion.syllabus.modules.update', ['programme' => $programme->id, 'module' => $module->id]) }}" class="row g-2 align-items-end">
                                    @csrf
                                    @method('PUT')
                                    <div class="col-md-2">
                                        <label class="form-label small">Code</label>
                                        <input type="text" name="code" class="form-control form-control-sm" maxlength="50" value="{{ $module->code }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small">Libellé</label>
                                        <input type="text" name="libelle" class="form-control form-control-sm" maxlength="150" value="{{ $module->libelle }}" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label small">Ordre</label>
                                        <input type="number" name="ordre" class="form-control form-control-sm" min="0" value="{{ $module->ordre }}" required>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-check">
                                            <input type="hidden" name="actif" value="0">
                                            <input type="checkbox" name="actif" class="form-check-input" value="1" @checked($module->actif)>
                                            <label class="form-check-label small">Actif</label>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <button type="submit" class="btn btn-sm btn-primary w-100">Enregistrer</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="6">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-book fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun module pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if (! $corbeille && \App\Support\ResourceAccess::can('syllabus', 'create'))
        <div class="card-footer bg-transparent">
            <form method="POST" action="{{ route('gestion.syllabus.modules.store', $programme->id) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-2">
                    <label class="form-label small">Code (optionnel)</label>
                    <input type="text" name="code" class="form-control form-control-sm" maxlength="50">
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Libellé du module <span class="text-danger">*</span></label>
                    <input type="text" name="libelle" class="form-control form-control-sm" maxlength="150" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Ordre</label>
                    <input type="number" name="ordre" class="form-control form-control-sm" min="0" value="0" required>
                </div>
                <div class="col-md-2">
                    <div class="form-check">
                        <input type="hidden" name="actif" value="0">
                        <input type="checkbox" name="actif" class="form-check-input" value="1" checked>
                        <label class="form-check-label small">Actif</label>
                    </div>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-primary w-100">
                        <i class="bi bi-plus-lg"></i> Ajouter
                    </button>
                </div>
            </form>
            <div class="form-text">Taille maximale par fichier de syllabus : {{ $tailleMaxMo }} Mo.</div>
        </div>
    @endif
</div>
@endsection
