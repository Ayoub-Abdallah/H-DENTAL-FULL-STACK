<?php

namespace App\Models\HDental;

use App\Models\Customer;
use App\Models\NsModel;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bon de livraison.
 *
 * @property int    $id
 * @property string $code
 * @property string $status
 * @property bool   $stock_moved
 */
class DeliveryNote extends NsModel
{
    const STATUS_DRAFT = 'draft';

    const STATUS_PARTIAL = 'partial';

    const STATUS_DELIVERED = 'delivered';

    const STATUS_INVOICED = 'invoiced';

    const STATUS_CANCELLED = 'cancelled';

    protected $table = 'hdental_delivery_notes';

    protected $guarded = [];

    protected $casts = [
        'delivery_date' => 'date:Y-m-d',
        'validated_at' => 'datetime',
        'stock_moved' => 'boolean',
        'total' => 'float',
        'tax_rate' => 'float',
    ];

    public function items(): HasMany
    {
        return $this->hasMany( DeliveryNoteItem::class, 'delivery_note_id' )->orderBy( 'position' );
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo( Customer::class, 'customer_id' );
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo( Quote::class, 'quote_id' );
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo( Order::class, 'order_id' );
    }

    public function invoicedOrder(): BelongsTo
    {
        return $this->belongsTo( Order::class, 'invoiced_order_id' );
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo( User::class, 'author_id' );
    }

    public function isValidated(): bool
    {
        return in_array( $this->status, [ self::STATUS_PARTIAL, self::STATUS_DELIVERED, self::STATUS_INVOICED ] );
    }
}
