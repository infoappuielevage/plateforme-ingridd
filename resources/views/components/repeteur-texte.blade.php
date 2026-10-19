{{--
    Composant générique "liste de lignes +Ajouter/Retirer" pour saisir
    PLUSIEURS valeurs d'un même champ (adresses mail secondaires, contacts
    secondaires, modules enseignés...) — demande explicite du client, "pour
    les modules enseignés, propose autre chose que la virgule pour séparer",
    et choix explicite ensuite ("liste à lignes") pour les coordonnées
    multiples. Remplace un unique <textarea> séparé par des virgules par un
    <input> PAR VALEUR, soumis comme un tableau HTML classique (`name="xxx[]"`)
    — chaque valeur est ainsi individuellement modifiable/retirable/validable
    (ex. `type="email"`), et le stockage est un vrai tableau JSON côté base
    (voir App\Models\Enseignant, cast 'array' sur modules_enseignables/
    emails_secondaires/contacts_secondaires) plutôt qu'un bloc de texte à
    redécouper.

    AUCUN script par instance : un seul script délégué (voir
    resources/views/layouts/gestion.blade.php et layouts/portail.blade.php,
    cherche "repeteur-ajouter"/"repeteur-retirer") gère TOUTES les instances
    de ce composant sur une même page, en s'appuyant sur `data-repeteur`
    comme périmètre (closest()) — ce composant peut donc être utilisé
    librement, autant de fois que nécessaire sur un même formulaire, sans
    jamais dupliquer de JavaScript.

    Props :
    - nom (obligatoire) : nom du champ HTML, SANS les crochets (ex.
      "modules_enseignables" — le composant ajoute lui-même "[]" à chaque
      <input>).
    - libelle (obligatoire) : texte au-dessus de la liste.
    - valeurs : tableau des valeurs déjà enregistrées (ex.
      $enseignant->modules_enseignables ?? []) — old($nom, $valeurs) gère la
      resoumission après une erreur de validation.
    - type : type HTML de chaque <input> ("text" par défaut, "email" pour
      les adresses mail secondaires...).
    - placeholder / aide / maxlength : voir les champs classiques du projet.
--}}
@props([
    'nom',
    'libelle',
    'valeurs' => [],
    'type' => 'text',
    'placeholder' => null,
    'aide' => null,
    'maxlength' => 150,
])

@php
    $valeursActuelles = old($nom, $valeurs ?? []);
    if (! is_array($valeursActuelles)) {
        $valeursActuelles = [];
    }
@endphp

<div data-repeteur>
    <label class="form-label">{{ $libelle }}</label>

    <div class="repeteur-lignes">
        @forelse ($valeursActuelles as $valeur)
            <div class="input-group mb-2 repeteur-ligne">
                <input type="{{ $type }}" name="{{ $nom }}[]" class="form-control" value="{{ $valeur }}" placeholder="{{ $placeholder }}" maxlength="{{ $maxlength }}">
                <button type="button" class="btn btn-outline-danger repeteur-retirer" title="Retirer cette ligne">
                    <i class="bi bi-dash-circle"></i>
                </button>
            </div>
        @empty
        @endforelse
    </div>

    <button type="button" class="btn btn-sm btn-outline-secondary repeteur-ajouter">
        <i class="bi bi-plus-lg"></i> Ajouter
    </button>

    @if ($aide)
        <div class="form-text">{{ $aide }}</div>
    @endif

    {{-- Modèle de ligne vide, cloné par le script délégué — jamais soumis tel quel (en dehors de .repeteur-lignes, donc hors du <form>... en réalité un <template> n'est jamais soumis de toute façon, même à l'intérieur d'un <form>, c'est une garantie native du navigateur). --}}
    <template class="repeteur-modele">
        <div class="input-group mb-2 repeteur-ligne">
            <input type="{{ $type }}" name="{{ $nom }}[]" class="form-control" placeholder="{{ $placeholder }}" maxlength="{{ $maxlength }}">
            <button type="button" class="btn btn-outline-danger repeteur-retirer" title="Retirer cette ligne">
                <i class="bi bi-dash-circle"></i>
            </button>
        </div>
    </template>
</div>
