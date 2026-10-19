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
