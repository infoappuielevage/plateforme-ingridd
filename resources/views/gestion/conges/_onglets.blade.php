{{--
    Onglets de navigation entre les catégories de congés — EXACT MIROIR de
    resources/views/gestion/depenses/_onglets.blade.php (voir son docblock
    pour le contexte complet) : liste DYNAMIQUE (voir App\Models\TypeConge,
    gérée depuis Administration > Référentiels > Catégories de congés), un
    onglet par catégorie ACTIVE, dans l'ordre défini par `ordre`, couleur par
    rotation (App\Models\TypeConge::paletteIndex()).

    Variables attendues : $categories (catégories actives, voir
    App\Http\Controllers\CongeController::categoriesActives()), $typeConge
    (catégorie actuellement affichée).
--}}
<ul class="nav nav-tabs-niveaux nav-tabs-scroll mb-3">
    @foreach ($categories as $categorie)
        <li class="nav-item">
            <a href="{{ route('gestion.conges.index', ['typeConge' => $categorie->code]) }}"
               class="nav-link palette-tab-{{ $categorie->paletteIndex() }} {{ $categorie->id === $typeConge->id ? 'active' : '' }}">
                {{ $categorie->libelle }}
            </a>
        </li>
    @endforeach
</ul>
