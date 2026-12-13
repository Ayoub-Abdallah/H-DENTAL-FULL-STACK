<?php

namespace App\Models\HDental;

use App\Models\Customer;
use App\Models\NsModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * BL or facture of the virtual edition (red app): own numbering, no stock, sale or payment.
 *
 * @property int    $id
 * @property string $type      invoice|delivery
 * @property string $number
 * @property float  $total
 * @property float  $tax_rate
 */
class VirtualDocument extends NsModel
{
    const TYPE_INVOICE = 'invoice';

    const TYPE_DELIVERY = 'delivery';

    const STATUS_ISSUED = 'issued';

    const STATUS_CANCELLED = 'cancelled';

    protected $table = 'hdental_virtual_documents';

    protected $guarded = [];

    protected $casts = [
        'issue_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'subtotal' => 'float',
        'discount_value' => 'float',
        'discount_amount' => 'float',
        'tax_rate' => 'float',
        'tax_amount' => 'float',
        'total' => 'float',
        'paid' => 'float',
    ];

    public function items(): HasMany
    {
        return $this->hasMany( VirtualDocumentItem::class, 'document_id' )->orderBy( 'position' );
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo( Customer::class, 'customer_id' );
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo( User::class, 'author_id' );
    }
}
