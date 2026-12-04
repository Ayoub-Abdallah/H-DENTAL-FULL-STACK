<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Panier mis en attente au point de vente (aucun impact sur le stock).
 *
 * @property array<string, mixed> $payload
 */
class HeldSale extends NsModel
{
    protected $table = 'hdental_held_sales';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'total' => 'float',
    ];

    public function author(): BelongsTo
    {
        return $this->belongsTo( User::class, 'author_id' );
    }
}
