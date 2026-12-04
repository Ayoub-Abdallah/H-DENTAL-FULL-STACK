<?php

namespace App\Models\HDental;

use App\Models\Customer;
use App\Models\NsModel;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Devis / proforma.
 *
 * @property int    $id
 * @property string $code
 * @property int    $customer_id
 * @property string $status
 * @property float  $total
 */
class Quote extends NsModel
{
    const STATUS_DRAFT = 'draft';

    const STATUS_SENT = 'sent';

    const STATUS_ACCEPTED = 'accepted';

    const STATUS_REFUSED = 'refused';

    const STATUS_EXPIRED = 'expired';

    const STATUS_CONVERTED = 'converted';

    protected $table = 'hdental_quotes';

    protected $guarded = [];

    protected $casts = [
        'issue_date' => 'date:Y-m-d',
        'valid_until' => 'date:Y-m-d',
        'sent_at' => 'datetime',
        'accepted_at' => 'datetime',
        'refused_at' => 'datetime',
        'subtotal' => 'float',
        'discount_value' => 'float',
        'discount_amount' => 'float',
        'tax_rate' => 'float',
        'tax_amount' => 'float',
        'total' => 'float',
    ];

    public function items(): HasMany
    {
        return $this->hasMany( QuoteItem::class, 'quote_id' )->orderBy( 'position' );
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo( Customer::class, 'customer_id' );
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo( User::class, 'author_id' );
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo( Order::class, 'converted_order_id' );
    }

    public function deliveryNotes(): HasMany
    {
        return $this->hasMany( DeliveryNote::class, 'quote_id' );
    }

    public function isEditable(): bool
    {
        return in_array( $this->status, [ self::STATUS_DRAFT, self::STATUS_SENT, self::STATUS_EXPIRED ] ) && empty( $this->converted_order_id );
    }
}
