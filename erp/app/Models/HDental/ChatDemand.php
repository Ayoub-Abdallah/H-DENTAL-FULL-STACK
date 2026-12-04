<?php

namespace App\Models\HDental;

use App\Models\NsModel;

/**
 * Trace analytique: produits recherchés / consultés, demandes de commande,
 * questions sans réponse, transferts vers un humain.
 */
class ChatDemand extends NsModel
{
    const UPDATED_AT = null;

    const TYPE_PRODUCT_SEARCH = 'product_search';

    const TYPE_PRODUCT_VIEW = 'product_view';

    const TYPE_KNOWLEDGE = 'knowledge_search';

    const TYPE_ORDER_REQUEST = 'order_request';

    const TYPE_UNANSWERED = 'unanswered';

    const TYPE_HANDOFF = 'handoff';

    protected $table = 'hdental_chat_demands';

    protected $guarded = [];
}
