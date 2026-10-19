<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un abonnement "Web Push" du navigateur (demande explicite du client,
 * "intégrer des notifications push") — voir le docblock de la migration
 * 2026_10_28_000003_create_push_subscriptions_table.php pour le détail
 * complet des colonnes, et App\Support\WebPushService pour l'envoi.
 *
 * Un même utilisateur peut avoir PLUSIEURS lignes (un par navigateur/appareil
 * abonné) — jamais une seule par compte.
 */
class PushSubscription extends Model
{
    protected $fillable = [
        'user_id',
        'endpoint',
        'endpoint_hash',
        'cle_publique',
        'jeton_auth',
        'navigateur',
    ];

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
