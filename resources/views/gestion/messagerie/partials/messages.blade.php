{{--
    Bulles d'une liste de messages — partagée entre l'affichage initial du
    fil (gestion/messagerie/index.blade.php) et le fragment HTML renvoyé par
    le sondage périodique (MessagerieController::messagesRecents(), voir le
    script en bas de index.blade.php qui l'injecte via innerHTML).

    Variables attendues : $messages (collection de App\Models\Message, avec
    `auteur` chargée), $utilisateurConnecte, $conversation (nécessaire pour
    construire l'URL de suppression d'un message).

    "mine" (bulle à droite, en bleu) ne dépend pas de l'identité exacte de
    l'auteur mais de son CÔTÔ : pour un administrateur qui consulte, tous les
    messages envoyés par N'IMPORTE QUEL administrateur sont "les siens" (côté
    institution, boîte de réception partagée — voir le docblock de
    MessagerieController) ; pour l'utilisateur non-admin, seuls SES PROPRES
    messages le sont. Même conversation, donc, mais pas la même bulle "à
    droite" selon qui regarde — comme dans une vraie messagerie de support.

    Le nom de l'auteur réel (`Message::nomAuteur()`) est affiché sur TOUTE
    bulle, "mine" ou pas, sans substitution par "Vous" pour ses propres
    messages — y compris côté institution, où plusieurs administrateurs
    partagent la même boîte de réception et où "mine" ne dit donc PAS quel
    administrateur précis a écrit : c'est ce nom, toujours visible, qui lève
    l'ambiguïté.

    Suppression d'UN message (voir MessagerieController::supprimerMessage()) :
    réservée à son auteur ou à un administrateur. Un message déjà supprimé
    (`supprime_le` renseigné — manuellement ou par la purge automatique des
    messages éphémères, voir App\Console\Commands\PurgerMessagesEphemeres)
    affiche un texte de substitution à la place de son contenu, sans bouton
    de suppression (rien à supprimer deux fois).
--}}
@foreach ($messages as $message)
    @php
        $coteInstitution = $message->auteur && $message->auteur->role === \App\Models\User::ROLE_ADMIN;
        $estMien = $utilisateurConnecte->role === \App\Models\User::ROLE_ADMIN
            ? $coteInstitution
            : $message->auteur_id === $utilisateurConnecte->id;
        $peutSupprimer = ! $message->estSupprime()
            && ($message->auteur_id === $utilisateurConnecte->id || $utilisateurConnecte->role === \App\Models\User::ROLE_ADMIN);
    @endphp
    <div class="msg-rangee {{ $estMien ? 'mine' : '' }}" data-message-id="{{ $message->id }}">
        <div class="msg-bloc">
            <div class="msg-auteur">{{ $message->nomAuteur() }}</div>
            @if ($message->estSupprime())
                <div class="msg-bulle msg-bulle-supprime">
                    <em>Message supprimé</em>
                    <span class="msg-heure">{{ $message->created_at->diffForHumans() }}</span>
                </div>
            @else
                <div class="msg-bulle">
                    @if ($message->titre)
                        <span class="msg-titre">{{ $message->titre }}</span>
                    @endif
                    {{ $message->contenu }}
                    <span class="msg-heure">{{ $message->created_at->diffForHumans() }}</span>
                </div>
                @if ($peutSupprimer)
                    <form method="POST"
                          action="{{ route('gestion.messagerie.message.destroy', ['conversation' => $conversation->id, 'message' => $message->id]) }}"
                          class="msg-actions"
                          onsubmit="return confirm('Supprimer ce message ?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="msg-action-supprimer" title="Supprimer ce message">
                            <i class="bi bi-trash3"></i> Supprimer
                        </button>
                    </form>
                @endif
            @endif
        </div>
    </div>
@endforeach
