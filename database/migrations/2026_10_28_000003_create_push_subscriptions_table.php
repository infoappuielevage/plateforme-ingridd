<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Abonnements "Web Push" du navigateur (demande explicite du client,
 * "intégrer des notifications push") — voir App\Support\WebPushService et
 * App\Models\PushSubscription. Un utilisateur peut avoir PLUSIEURS lignes
 * (un par navigateur/appareil abonné : PC du bureau, portable...) — jamais
 * une seule par compte.
 *
 * `endpoint` est un TEXT (l'URL fournie par le service push du navigateur,
 * Chrome/Firefox/Edge — taille variable, pas toujours courte) : ne peut
 * donc pas porter directement un index UNIQUE (limite de taille d'index
 * MySQL sur un TEXT). `endpoint_hash` (sha256, taille fixe) porte cet index
 * à sa place — même abonnement envoyé deux fois (ex. un même navigateur qui
 * se réabonne) : `updateOrCreate` sur ce hash évite le doublon (voir
 * App\Http\Controllers\PushSubscriptionController::abonner()).
 *
 * `cle_publique`/`jeton_auth` : les deux clés de chiffrement envoyées par
 * le navigateur avec l'abonnement (PushSubscription.getKey('p256dh')/
 * ('auth') côté JavaScript) — nécessaires pour chiffrer chaque notification
 * envoyée (voir minishlink/web-push, protocole Web Push standard).
 *
 * cascadeOnDelete() sur `user_id` : un compte supprimé n'a plus de sens à
 * conserver ses abonnements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->string('endpoint_hash', 64)->unique();
            $table->string('cle_publique');
            $table->string('jeton_auth');
            $table->string('navigateur')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
