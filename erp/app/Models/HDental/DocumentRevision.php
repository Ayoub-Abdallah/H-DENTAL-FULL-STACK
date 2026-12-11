<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change of an issued invoice or of a validated delivery note: who, when, why,
 * the lines and totals before and after, the documents updated with it and the
 * money given back to the customer (refund or credit on the customer account).
 *
 * @property string                    $document_type
 * @property int                       $document_id
 * @property int|null                  $order_id
 * @property int                       $revision
 * @property string|null               $reason
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property array<string, mixed>|null $linked
 * @property float                     $total_before
 * @property float                     $total_after
 * @property float                     $refunded_amount
 * @property string|null               $refund_method
 */
class DocumentRevision extends NsModel
{
    const TYPE_INVOICE = 'invoice';

    const TYPE_DELIVERY_NOTE = 'delivery_note';

    protected $table = 'hdental_document_revisions';

    protected $guarded = [];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'linked' => 'array',
        'total_before' => 'float',
        'total_after' => 'float',
        'refunded_amount' => 'float',
    ];

    public function author(): BelongsTo
    {
        return $this->belongsTo( User::class, 'author_id' );
    }
}
