<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\Order;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Invoice header linked to a NexoPOS order (the order holds lines,
 * payments and stock movements).
 *
 * @property int    $order_id
 * @property string $number
 * @property string $source_type
 */
class Invoice extends NsModel
{
    const SOURCE_DIRECT = 'direct';

    const SOURCE_QUOTE = 'quote';

    const SOURCE_DELIVERY = 'delivery';

    const SOURCE_POS = 'pos';

    const SOURCE_WEB = 'web';

    protected $table = 'hdental_invoices';

    protected $guarded = [];

    protected $casts = [
        'issue_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo( Order::class, 'order_id' );
    }
}
