<?php

namespace App\Models\HDental;

use App\Models\Customer;
use App\Models\NsModel;
use App\Models\Order;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Commande passée sur la boutique en ligne (ou via l'assistant), synchronisée avec le POS.
 *
 * @property array<int, array<string, mixed>> $items
 */
class WebOrder extends NsModel
{
    const STATUS_PENDING = 'pending';

    const STATUS_CONFIRMED = 'confirmed';

    const STATUS_PROCESSING = 'processing';

    const STATUS_SHIPPED = 'shipped';

    const STATUS_DELIVERED = 'delivered';

    const STATUS_CANCELLED = 'cancelled';

    const STATUSES = [ self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_PROCESSING, self::STATUS_SHIPPED, self::STATUS_DELIVERED, self::STATUS_CANCELLED ];

    const SOURCE_WEB = 'web';

    const SOURCE_ASSISTANT = 'assistant';

    const SOURCE_WHATSAPP = 'whatsapp';

    protected $table = 'hdental_web_orders';

    protected $guarded = [];

    protected $casts = [
        'items' => 'array',
        'events' => 'array',
        'subtotal' => 'float',
        'shipping_fee' => 'float',
        'total' => 'float',
        'placed_at' => 'datetime',
        'web_updated_at' => 'datetime',
        'seen_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo( Customer::class, 'customer_id' );
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo( Order::class, 'order_id' );
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo( ChatConversation::class, 'conversation_id' );
    }

    /**
     * The order exists on the online shop (placed on the site, or taken there by the hosted
     * assistant): its status changes are pushed back to the shop.
     */
    public function isFromWeb(): bool
    {
        return $this->source === self::SOURCE_WEB || $this->web_id !== null;
    }
}
