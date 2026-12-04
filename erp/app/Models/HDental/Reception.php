<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\Procurement;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bon de réception (entrée en stock d'une commande fournisseur).
 */
class Reception extends NsModel
{
    protected $table = 'hdental_receptions';

    protected $guarded = [];

    protected $casts = [
        'reception_date' => 'date:Y-m-d',
        'total_cost' => 'float',
    ];

    public function items(): HasMany
    {
        return $this->hasMany( ReceptionItem::class, 'reception_id' );
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo( PurchaseOrder::class, 'purchase_order_id' );
    }

    public function procurement(): BelongsTo
    {
        return $this->belongsTo( Procurement::class, 'procurement_id' );
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo( User::class, 'author_id' );
    }
}
