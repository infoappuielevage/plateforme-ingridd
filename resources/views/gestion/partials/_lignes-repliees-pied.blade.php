{{--
    Pied de tableau "Voir plus" — pour une liste qui affiche UNE LIGNE PAR
    ANNÉE ACADÉMIQUE et grandit donc chaque année (Statistiques INGRIDD,
    Rapports de rentrée/fin d'année...) : demande explicite du client ("si
    les années académiques s'accumulent ça sera difficile de se repérer").

    Le tableau appelant affiche les années les plus récentes dans un premier
    <tbody> (déjà trié de la plus récente à la plus ancienne), puis les
    années plus anciennes dans un second <tbody class="lignes-repliees
    d-none" data-lignes-repliees> — ce pied bascule ce second <tbody> d'un
    bloc via un script délégué PARTAGÉ (voir resources/views/layouts/
    gestion.blade.php, ".lignes-repliees-basculer"), même principe de
    délégation déjà utilisé pour x-repeteur-texte, plutôt que Bootstrap
    Collapse (pas adapté à un <tbody> entier) ou un rechargement de page.

    Variable attendue : $nombreReplie (int) — le pied ne s'affiche pas si 0
    (toutes les années tiennent déjà dans le premier tbody).
--}}
@if ($nombreReplie > 0)
    <div class="card-footer bg-transparent text-center">
        <button type="button" class="btn btn-sm btn-outline-secondary lignes-repliees-basculer">
            <span class="texte-plus">
                <i class="bi bi-chevron-down"></i> Voir les {{ $nombreReplie }} année(s) précédente(s)
            </span>
            <span class="texte-moins d-none">
                <i class="bi bi-chevron-up"></i> Réduire
            </span>
        </button>
    </div>
@endif
