{{--
    Pied des tableaux de listes (07/12/2026) : nombre total de lignes,
    choix du nombre de lignes par page, et pages. Toujours affiché dès qu'il
    y a au moins une ligne (le total est utile même sur une seule page).
    Utilisation : <x-pied-liste :liste="$documents" />
--}}
@props(['liste', 'libelle' => 'résultat(s)'])

@if ($liste instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $liste->total() > 0)
    @php
        $parPageActuel = $liste->perPage();
        $choixParPage = \App\Support\ParPage::choix($parPageActuel);
        $champsCaches = \Illuminate\Support\Arr::dot(request()->except(['par_page', 'page']));
    @endphp
    <div class="card-footer bg-transparent pied-liste d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="small text-muted d-flex flex-wrap align-items-center gap-2">
            <span>
                {{ $liste->firstItem() }}–{{ $liste->lastItem() }} sur
                <strong class="text-body">{{ number_format($liste->total(), 0, ',', ' ') }}</strong> {{ $libelle }}
            </span>
            <form method="GET" class="d-flex align-items-center gap-1 mb-0">
                @foreach ($champsCaches as $cle => $valeur)
                    @if (is_scalar($valeur))
                        @php $nom = preg_replace('/\.([^.]+)/', '[$1]', $cle); $nom = preg_replace('/\[\d+\]$/', '[]', $nom); @endphp
                        <input type="hidden" name="{{ $nom }}" value="{{ $valeur }}">
                    @endif
                @endforeach
                <span class="text-nowrap">— afficher</span>
                <select name="par_page" class="form-select form-select-sm w-auto" onchange="this.form.submit()" aria-label="Lignes par page">
                    @foreach ($choixParPage as $n)
                        <option value="{{ $n }}" @selected($parPageActuel === $n)>{{ $n }}</option>
                    @endforeach
                </select>
                <span>par page</span>
            </form>
        </div>
        @if ($liste->hasPages())
            <div class="pied-liste-pages">{{ $liste->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endif
