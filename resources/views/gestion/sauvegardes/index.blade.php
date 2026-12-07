@extends('layouts.gestion')

@section('title', 'Sauvegardes')

@section('content')
@php
    $enCours = ($etat['statut'] ?? null) === 'en_cours';
    $libellesFrequence = [
        'quotidienne' => 'chaque jour',
        'hebdomadaire' => 'chaque lundi',
        'mensuelle' => 'le 1er du mois',
        'annuelle' => 'le 1er janvier',
    ];
@endphp

<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Sauvegardes</h1>
    <div class="d-flex flex-wrap gap-2">
        <div class="dropdown">
            <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" @disabled($enCours)>
                <i class="bi bi-plus-lg"></i> Créer une sauvegarde
            </button>
            <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 22rem;">
                @foreach ([
                    'base' => ['Base de données', 'Rapide et légère : toutes les informations saisies (sans les fichiers).'],
                    'documents' => ['Documents', 'Tous les fichiers déposés (PDF, Excel...). Plus longue.'],
                    'complete' => ['Complète', 'Base de données + documents dans une seule archive.'],
                ] as $type => [$titre, $aide])
                    <form method="POST" action="{{ route('gestion.sauvegardes.store') }}">
                        @csrf
                        <input type="hidden" name="type" value="{{ $type }}">
                        <button type="submit" class="dropdown-item rounded py-2 text-wrap">
                            <div class="fw-semibold"><i class="bi {{ \App\Support\Sauvegardes\ServiceSauvegarde::TYPES[$type]['icone'] }}"></i> {{ $titre }}</div>
                            <div class="small text-muted">{{ $aide }}</div>
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalImporter" @disabled($enCours)>
            <i class="bi bi-upload"></i> Importer
        </button>
        <form method="POST" action="{{ route('gestion.sauvegardes.store-projet') }}">
            @csrf
            <button type="submit" class="btn btn-outline-secondary" @disabled($enCours) title="Copie du code de l'application (sans base ni documents)">
                <i class="bi bi-file-earmark-zip"></i> Sauvegarde du projet
            </button>
        </form>
    </div>
</div>

{{-- Opération en cours / dernier résultat --}}
<div id="etat-operation">
    @if ($enCours)
        <div class="alert alert-primary d-flex align-items-center gap-3">
            <div class="spinner-border spinner-border-sm flex-shrink-0" role="status"></div>
            <div>
                <div class="fw-semibold">{{ $etat['libelle'] }} en cours...</div>
                <div class="small"><span data-etape>{{ $etat['etape'] }}</span> — démarrée {{ \Illuminate\Support\Carbon::parse($etat['debut'])->diffForHumans() }}{{ $etat['par'] ? ' par '.$etat['par'] : '' }}.</div>
                <div class="small text-muted">Vous pouvez quitter cet écran ou continuer à travailler : l'opération continue sur le serveur.</div>
            </div>
        </div>
    @elseif ($etat && $etat['fin'] && \Illuminate\Support\Carbon::parse($etat['fin'])->gt(now()->subDay()))
        <div class="alert {{ $etat['statut'] === 'reussi' ? 'alert-success' : 'alert-danger' }} alert-dismissible">
            <i class="bi {{ $etat['statut'] === 'reussi' ? 'bi-check-circle' : 'bi-x-octagon' }}"></i>
            <strong>{{ $etat['libelle'] }}</strong> — {{ $etat['statut'] === 'reussi' ? 'terminée' : 'échec' }}
            le {{ \Illuminate\Support\Carbon::parse($etat['fin'])->format('d/m/Y à H:i') }} :
            {{ $etat['message'] }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
</div>

{{-- Bandeau d'état : tout l'essentiel sur une seule ligne --}}
<div class="card shadow-sm mb-3">
    <div class="card-body py-2">
        <div class="d-flex flex-wrap align-items-center gap-3 gap-lg-4 small">
            <div class="d-flex align-items-center gap-2" title="La tâche cron lance les sauvegardes automatiques">
                <i class="bi {{ $planificateurActif ? 'bi-check-circle-fill text-success' : 'bi-exclamation-triangle-fill text-danger' }} fs-5"></i>
                <div>
                    <div class="text-muted lh-1">Automatique</div>
                    @if ($planificateurActif)
                        <span class="fw-semibold">Active</span>
                    @else
                        <a href="#aide-cron" data-bs-toggle="collapse" class="fw-semibold text-danger">À l'arrêt — activer</a>
                    @endif
                </div>
            </div>
            <div class="vr d-none d-md-block"></div>
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-database fs-5 text-primary"></i>
                <div>
                    <div class="text-muted lh-1">Base</div>
                    <span class="fw-semibold {{ $derniereBase && $derniereBase->gt(now()->subDays(2)) ? '' : 'text-danger' }}">{{ $derniereBase ? $derniereBase->diffForHumans() : 'Aucune' }}</span>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-folder2-open fs-5 text-primary"></i>
                <div>
                    <div class="text-muted lh-1">Documents</div>
                    <span class="fw-semibold {{ $derniersDocuments && $derniersDocuments->gt(now()->subDays(9)) ? '' : 'text-danger' }}">{{ $derniersDocuments ? $derniersDocuments->diffForHumans() : 'Aucune' }}</span>
                </div>
            </div>
            <div class="vr d-none d-md-block"></div>
            <div class="d-flex align-items-center gap-2" title="{{ $rappelCopieExterne ?? 'Dernier téléchargement ou import d\'une sauvegarde' }}">
                <i class="bi bi-cloud-arrow-down fs-5 {{ $rappelCopieExterne ? 'text-warning' : 'text-success' }}"></i>
                <div>
                    <div class="text-muted lh-1">Copie hors serveur</div>
                    <span class="fw-semibold {{ $rappelCopieExterne ? 'text-warning-emphasis' : '' }}">{{ $derniereCopieExterne ? $derniereCopieExterne->diffForHumans() : 'Jamais' }}</span>
                    @if ($rappelCopieExterne)<span class="badge text-bg-warning ms-1">à faire : téléchargez une sauvegarde</span>@endif
                </div>
            </div>
            <div class="ms-lg-auto d-flex align-items-center gap-2">
                <i class="bi bi-hdd fs-5 text-muted"></i>
                <div>
                    <div class="text-muted lh-1">Espace utilisé</div>
                    <span class="fw-semibold">{{ $espaceUtilise }}</span>@if ($espaceLibre)<span class="text-muted"> · {{ $espaceLibre }} libres</span>@endif
                </div>
            </div>
            <a href="#reglagesSauvegardes" data-bs-toggle="collapse" class="btn btn-sm btn-light border"><i class="bi bi-gear"></i> Réglages</a>
            <a href="#aideFonctionnement" data-bs-toggle="collapse" class="btn btn-sm btn-light border"><i class="bi bi-question-circle"></i> Aide</a>
        </div>
    </div>
</div>

<div class="collapse {{ $errors->hasAny(['frequence_sauvegarde_auto', 'frequence_sauvegarde_documents', 'retention_sauvegardes_nombre', 'rappel_copie_externe_jours', 'mysqldump_chemin']) ? 'show' : '' }} mb-3" id="reglagesSauvegardes" style="max-width: 760px;">
    @include('gestion.parametres._sauvegardes')
</div>

<div class="collapse mb-3" id="aideFonctionnement">
    <div class="card card-body small">
        <h2 class="h6"><i class="bi bi-info-circle"></i> Comment ça marche</h2>
        <ul class="mb-0">
                    <li><strong>Base de données</strong> : toutes les informations saisies (étudiants, archives, finances, comptes...). Légère : sauvegardée automatiquement {{ $libellesFrequence[$frequenceBase] ?? $frequenceBase }}.</li>
                    <li><strong>Documents</strong> : tous les fichiers déposés. Lourde : sauvegardée automatiquement {{ $libellesFrequence[$frequenceDocuments] ?? $frequenceDocuments }}. Rythmes et nombre de sauvegardes conservées (par type) : bouton <strong>Réglages</strong> en haut de cet écran.</li>
                    <li>Les sauvegardes tournent <strong>en arrière-plan</strong> : l'écran affiche l'avancement, vous pouvez continuer à travailler.</li>
                    <li><strong>Vérifier</strong> <i class="bi bi-patch-check"></i> contrôle qu'une sauvegarde est intacte et restaurable, sans rien modifier.</li>
                    <li><strong>Restaurer</strong> <i class="bi bi-arrow-counterclockwise"></i> : vous choisissez la base, les documents, ou les deux. La sauvegarde est d'abord vérifiée, puis une <strong>sauvegarde de sécurité</strong> de l'état actuel est créée, puis la plateforme passe en maintenance le temps de l'opération. Une sauvegarde plus ancienne que l'application est automatiquement mise à niveau. Les connexions en cours ne sont pas coupées.</li>
                    <li><strong>Importer</strong> <i class="bi bi-upload"></i> : remet sur le serveur une sauvegarde gardée sur votre ordinateur (.zip), ou une base de données exportée (.sql), pour la restaurer. Taille maximale acceptée par le serveur : <strong>{{ $limiteEnvoi ? \App\Support\Formatage::octets($limiteEnvoi) : 'inconnue' }}</strong>. Au-delà, déposez le .zip avec le Gestionnaire de fichiers de cPanel dans <code>storage/app/sauvegardes</code> : il apparaîtra dans cette liste.</li>
                    <li><strong>Téléchargez régulièrement</strong> une sauvegarde complète et gardez-la ailleurs (ordinateur, clé USB, Google Drive) : une sauvegarde qui reste sur le serveur disparaît avec lui. Un rappel s'affiche si la dernière copie est trop ancienne.</li>
                    <li><strong>Sauvegarde du projet</strong> : le code de l'application (sans base ni documents, sans le fichier <code>.env</code> qui contient les mots de passe — à garder séparément, en lieu sûr).</li>
                    <li>Une sauvegarde <strong>verrouillée</strong> <i class="bi bi-lock-fill"></i> ou <strong>importée</strong> n'est jamais supprimée automatiquement.</li>
                </ul>
    </div>
</div>

<div class="collapse mb-3" id="aide-cron">
    <div class="card card-body small border-danger-subtle">
        <h2 class="h6"><i class="bi bi-clock-history"></i> Activer les sauvegardes automatiques (tâche cron)</h2>
        <p class="mb-2">
            Les sauvegardes automatiques, les alertes et la purge de la corbeille ne tournent que si l'hébergeur lance la plateforme régulièrement.
            En attendant, une sauvegarde en retard est lancée quand un administrateur ouvre le tableau de bord (simple dépannage).
        </p>
        <ol class="mb-2">
            <li>Dans <strong>cPanel</strong> (Bluehost : <em>Avancé &gt; Tâches Cron</em>), « Ajouter une nouvelle tâche cron ».</li>
            <li>Paramètre commun : <strong>Une fois par minute</strong> (<code>* * * * *</code>) — ou toutes les 5/15 minutes si l'hébergeur l'impose.</li>
            <li>Commande à copier telle quelle :</li>
        </ol>
        <div class="input-group input-group-sm mb-2">
            <input type="text" class="form-control font-monospace" value="{{ $commandeCron }}" readonly id="commande-cron">
            <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('commande-cron').value); this.innerHTML='<i class=\'bi bi-check\'></i> Copiée';">
                <i class="bi bi-clipboard"></i> Copier
            </button>
        </div>
        <p class="text-muted mb-0">
            Si PHP est ailleurs chez votre hébergeur, remplacez <code>/usr/local/bin/php</code> par le chemin indiqué dans cPanel (ex. <code>/usr/local/bin/ea-php82</code>).
            Le voyant « Automatique » passe au vert dans les minutes qui suivent. En local (Laragon) : <code>php artisan schedule:work</code>.
        </p>
    </div>
</div>


<div class="card shadow-sm">
    <div class="card-header bg-transparent border-0 pt-3 pb-0">
        <ul class="nav nav-pills nav-sm small gap-1">
            @foreach (['' => 'Toutes', 'base' => 'Base', 'documents' => 'Documents', 'complete' => 'Complètes', 'projet' => 'Projet'] as $cle => $libelle)
                <li class="nav-item">
                    <a class="nav-link py-1 px-3 {{ ($filtreType ?? '') === $cle ? 'active' : '' }}"
                       href="{{ route('gestion.sauvegardes.index', $cle === '' ? [] : ['type' => $cle]) }}">{{ $libelle }}</a>
                </li>
            @endforeach
        </ul>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Nom du fichier</th>
                    <th>Contenu</th>
                    <th>Taille</th>
                    <th>Créée le</th>
                    <th>Copie hors serveur</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sauvegardes as $sauvegarde)
                    <tr>
                        <td>
                            <span class="small text-body-secondary font-monospace">{{ $sauvegarde['nom'] }}</span>
                            @if ($sauvegarde['verrouillee'])
                                <span class="badge text-bg-warning text-dark" title="Verrouillée : protégée contre la suppression manuelle et automatique"><i class="bi bi-lock-fill"></i> Verrouillée</span>
                            @endif
                            @if ($sauvegarde['importee'])
                                <span class="badge text-bg-light border" title="Envoyée depuis un ordinateur — jamais supprimée automatiquement"><i class="bi bi-upload"></i> Importée</span>
                            @endif
                            @if ($sauvegarde['securite'])
                                <span class="badge text-bg-light border" title="Créée automatiquement juste avant une restauration"><i class="bi bi-shield-check"></i> Sécurité</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $sauvegarde['type'] === 'projet' ? 'text-bg-secondary' : 'text-bg-info' }}">
                                <i class="bi {{ $sauvegarde['icone'] }}"></i> {{ $sauvegarde['libelle_type'] }}
                            </span>
                        </td>
                        <td class="text-muted small">{{ $sauvegarde['taille'] }}</td>
                        <td class="text-muted small">{{ $sauvegarde['date'] }}</td>
                        <td class="small">
                            @if ($sauvegarde['telechargee_le'])
                                <span class="text-success" title="Téléchargée le {{ $sauvegarde['telechargee_le'] }}"><i class="bi bi-check2"></i> {{ $sauvegarde['telechargee_le'] }}</span>
                            @elseif ($sauvegarde['type'] !== 'projet')
                                <span class="text-muted">Non</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('sauvegardes.telecharger', $sauvegarde['nom']) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger (à garder hors du serveur)">
                                <i class="bi bi-download"></i>
                            </a>
                            @if ($sauvegarde['type'] !== 'projet')
                                <button type="button" class="btn btn-sm btn-outline-primary" title="Restaurer..."
                                        data-bs-toggle="modal" data-bs-target="#modalRestaurer"
                                        data-nom="{{ $sauvegarde['nom'] }}"
                                        data-action="{{ route('gestion.sauvegardes.restaurer', $sauvegarde['nom']) }}"
                                        data-base="{{ $sauvegarde['contient_base'] ? 1 : 0 }}"
                                        data-documents="{{ $sauvegarde['contient_documents'] ? 1 : 0 }}"
                                        @disabled($enCours)>
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                </button>
                            @endif
                            <div class="dropdown d-inline-block">
                                <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="dropdown" title="Plus d'actions">
                                    <i class="bi bi-three-dots"></i>
                                </button>
                                <div class="dropdown-menu dropdown-menu-end">
                                    @if ($sauvegarde['type'] !== 'projet')
                                        <form method="POST" action="{{ route('gestion.sauvegardes.verifier', $sauvegarde['nom']) }}">
                                            @csrf
                                            <button type="submit" class="dropdown-item"><i class="bi bi-patch-check"></i> Vérifier qu'elle est intacte</button>
                                        </form>
                                    @endif
                                    @if ($sauvegarde['verrouillee'])
                                        <form method="POST" action="{{ route('gestion.sauvegardes.deverrouiller', $sauvegarde['nom']) }}"
                                              onsubmit="return confirm('Déverrouiller cette sauvegarde ? Elle pourra ensuite être supprimée.');">
                                            @csrf
                                            <button type="submit" class="dropdown-item"><i class="bi bi-unlock"></i> Déverrouiller</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('gestion.sauvegardes.verrouiller', $sauvegarde['nom']) }}">
                                            @csrf
                                            <button type="submit" class="dropdown-item"><i class="bi bi-lock"></i> Verrouiller (protéger)</button>
                                        </form>
                                        <div class="dropdown-divider"></div>
                                        <form method="POST" action="{{ route('gestion.sauvegardes.destroy', $sauvegarde['nom']) }}"
                                              onsubmit="return confirm('Supprimer définitivement cette sauvegarde ? Cette action est irréversible.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="dropdown-item text-danger"><i class="bi bi-trash3"></i> Supprimer</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-archive fs-1 text-muted"></i>
                                <p class="text-muted mb-0">Aucune sauvegarde pour l'instant.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($sauvegardes->hasPages())
        <div class="card-footer bg-transparent">
            {{ $sauvegardes->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>

{{-- Restauration --}}
<div class="modal fade" id="modalRestaurer" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content" id="formRestaurer">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-arrow-counterclockwise"></i> Restaurer une sauvegarde</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Depuis : <code data-nom-sauvegarde></code></p>
                <p class="small mb-1">Que voulez-vous remettre en place ?</p>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="base" value="1" id="restaurerBase">
                    <label class="form-check-label" for="restaurerBase"><strong>Base de données</strong> — remplace toutes les informations saisies depuis par celles de la sauvegarde.</label>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="documents" value="1" id="restaurerDocuments">
                    <label class="form-check-label" for="restaurerDocuments"><strong>Documents</strong> — remplace tous les fichiers déposés par ceux de la sauvegarde.</label>
                </div>
                <div class="alert alert-warning small mb-3">
                    Tout ce qui a été ajouté ou modifié <strong>après</strong> cette sauvegarde sera perdu pour les éléments cochés.
                    Une sauvegarde de sécurité de l'état actuel est créée juste avant (pour pouvoir revenir en arrière), et la plateforme est en maintenance pendant l'opération.
                </div>
                <label class="form-label small" for="confirmationRestaurer">Pour confirmer, tapez <strong>RESTAURER</strong> :</label>
                <input type="text" class="form-control" name="confirmation" id="confirmationRestaurer" autocomplete="off" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-danger" id="boutonRestaurer" disabled>Restaurer</button>
            </div>
        </form>
    </div>
</div>

{{-- Import --}}
<div class="modal fade" id="modalImporter" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('gestion.sauvegardes.importer') }}" enctype="multipart/form-data" class="modal-content"
              onsubmit="this.querySelector('[type=submit]').disabled = true; this.querySelector('[type=submit]').innerHTML = '<span class=\'spinner-border spinner-border-sm\'></span> Envoi et vérification...';">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-upload"></i> Importer une sauvegarde</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="file" name="archive" class="form-control" accept=".zip,.sql" required>
                <div class="form-text">
                    Une sauvegarde .zip de cette plateforme (téléchargée auparavant), ou un fichier .sql de la base (export phpMyAdmin par exemple).
                    Le fichier est vérifié avant d'être ajouté ; rien n'est restauré tant que vous ne cliquez pas sur « Restaurer ».
                    Taille maximale : <strong>{{ $limiteEnvoi ? \App\Support\Formatage::octets($limiteEnvoi) : 'inconnue' }}</strong>.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary">Importer</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
(function () {
    // Fenêtre de restauration : remplie selon la ligne cliquée.
    const modal = document.getElementById('modalRestaurer');
    const formulaire = document.getElementById('formRestaurer');
    const confirmation = document.getElementById('confirmationRestaurer');
    const bouton = document.getElementById('boutonRestaurer');
    const caseBase = document.getElementById('restaurerBase');
    const caseDocuments = document.getElementById('restaurerDocuments');

    const majBouton = () => {
        bouton.disabled = confirmation.value.trim().toUpperCase() !== 'RESTAURER' || (!caseBase.checked && !caseDocuments.checked);
    };

    modal.addEventListener('show.bs.modal', (evenement) => {
        const declencheur = evenement.relatedTarget;
        formulaire.action = declencheur.dataset.action;
        modal.querySelector('[data-nom-sauvegarde]').textContent = declencheur.dataset.nom;
        const avecBase = declencheur.dataset.base === '1';
        const avecDocuments = declencheur.dataset.documents === '1';
        caseBase.disabled = !avecBase;
        caseBase.checked = avecBase;
        caseDocuments.disabled = !avecDocuments;
        caseDocuments.checked = false;
        confirmation.value = '';
        majBouton();
    });

    [confirmation, caseBase, caseDocuments].forEach((element) => element.addEventListener('input', majBouton));
    [caseBase, caseDocuments].forEach((element) => element.addEventListener('change', majBouton));

    // Suivi de l'opération en arrière-plan.
    @if ($enCours)
        const etape = document.querySelector('#etat-operation [data-etape]');
        const suivre = () => {
            fetch(@json(route('gestion.sauvegardes.etat')), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then((reponse) => reponse.ok ? reponse.json() : null)
                .then((donnees) => {
                    if (!donnees) { return; } // Serveur occupé (restauration) : on réessaie.
                    if (donnees.statut !== 'en_cours') { window.location.reload(); return; }
                    if (etape && donnees.etape) { etape.textContent = donnees.etape; }
                })
                .catch(() => {})
                .finally(() => setTimeout(suivre, 4000));
        };
        setTimeout(suivre, 3000);
    @endif
})();
</script>
@endsection
