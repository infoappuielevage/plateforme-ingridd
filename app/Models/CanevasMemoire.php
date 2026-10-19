<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Document INGRIDD" — le canevas des mémoires (voir le docblock de la
 * migration 2026_10_29_000006_create_canevas_memoire_table.php), UN SEUL
 * fichier pour toute la plateforme. EXACT MIROIR du principe de
 * App\Models\Parametre::actuel() pour la ligne unique id=1 — voir actuel()
 * ci-dessous.
 */
class CanevasMemoire extends Model
{
    protected $table = 'canevas_memoire';

    protected $fillable = [
        'document_id',
        'created_by',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function estRemplie(): bool
    {
        return $this->document_id !== null;
    }

    /** La ligne unique (id=1), créée au premier appel si elle n'existe pas encore — voir App\Models\Parametre::actuel(). */
    public static function actuel(): self
    {
        return self::query()->firstOrCreate(['id' => 1]);
    }
}
