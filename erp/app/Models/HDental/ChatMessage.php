<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message d'une conversation. "parts" garde la réponse brute du modèle
 * (appels d'outils inclus) pour la rejouer telle quelle dans l'historique.
 */
class ChatMessage extends NsModel
{
    const ROLE_USER = 'user';

    const ROLE_ASSISTANT = 'assistant';

    const ROLE_AGENT = 'agent';

    const ROLE_SYSTEM = 'system';

    protected $table = 'hdental_chat_messages';

    protected $guarded = [];

    protected $casts = [
        'parts' => 'array',
        'products' => 'array',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo( ChatConversation::class, 'conversation_id' );
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo( User::class, 'author_id' );
    }
}
