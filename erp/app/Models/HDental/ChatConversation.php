<?php

namespace App\Models\HDental;

use App\Models\Customer;
use App\Models\NsModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conversation de l'assistant (site web, WhatsApp ou test depuis le POS).
 */
class ChatConversation extends NsModel
{
    const CHANNEL_WEB = 'web';

    const CHANNEL_WHATSAPP = 'whatsapp';

    const CHANNEL_TEST = 'test';

    /**
     * bot: the assistant answers; human: a team member took over; closed.
     */
    const STATUS_BOT = 'bot';

    const STATUS_HUMAN = 'human';

    const STATUS_CLOSED = 'closed';

    protected $table = 'hdental_chat_conversations';

    protected $guarded = [];

    protected $casts = [
        'meta' => 'array',
        'needs_attention' => 'boolean',
        'last_message_at' => 'datetime',
        'last_customer_message_at' => 'datetime',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany( ChatMessage::class, 'conversation_id' );
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo( Customer::class, 'customer_id' );
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo( User::class, 'assigned_to' );
    }
}
