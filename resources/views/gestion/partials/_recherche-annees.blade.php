{{--
    Barre de recherche par année académique — pour une liste "un
    enregistrement par année académique" qui grandit donc chaque année
    (Statistiques INGRIDD, Rapports de rentrée/fin d'année...), en
    COMPLÉMENT du repli par défaut (voir _lignes-repliees-pied.blade.php) :
    retour du client sur l'écran Statistiques INGRIDD ("si l'année
    académique augmente à un niveau donné ça risque d'être difficile de se
    repérer") — le repli masque déjà les années anciennes, mais pour
    RETROUVER directement l'une d'elles il fallait jusqu'ici cliquer "Voir
    plus" puis chercher à l'œil dans une liste qui s'allonge chaque année.

    Filtre côté client UNIQUEMENT (aucun rechargement de page, la liste est
    déjà entièrement chargée dans la page) via un script délégué PARTAGÉ
    (voir resources/views/layouts/gestion.blade.php,
    "[data-recherche-annees]"), même principe de délégation que le repli
    ci-dessus : tape une année ou un fragment (ex. "2022") → les lignes dont
    la première colonne ne correspond pas sont masquées, le bloc replié est
    automatiquement déplié le temps de la recherche (pour rester
    cherchable), et le pied "Voir plus" est masqué tant qu'une recherche est
    active (il redevient sans objet). Le tableau appelant doit prévoir une
    ligne "Aucune année ne correspond" (voir resources/views/gestion/
    statistiques-ingridd/index.blade.php pour un exemple), affichée par ce
    même script quand le filtre ne trouve rien.
--}}
<div class="card-header bg-transparent">
    <div class="input-group input-group-sm" style="max-width: 280px;">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="text" class="form-control" placeholder="Rechercher une année (ex. 2022)" data-recherche-annees>
    </div>
</div>
