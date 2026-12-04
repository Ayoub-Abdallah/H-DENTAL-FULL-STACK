<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\OrderPayment;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Receipt number and bank details of an order payment.
 */
class PaymentDetail extends NsModel
{
    protected $table = 'hdental_payment_details';

    protected $guarded = [];

    protected $casts = [
        'payment_date' => 'date:Y-m-d',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo( OrderPayment::class, 'payment_id' );
    }
}
