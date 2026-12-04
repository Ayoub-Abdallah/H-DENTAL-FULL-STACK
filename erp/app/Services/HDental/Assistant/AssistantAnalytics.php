<?php

namespace App\Services\HDental\Assistant;

use App\Models\HDental\ChatConversation;
use App\Models\HDental\ChatDemand;
use App\Models\HDental\ChatMessage;
use App\Models\HDental\KbArticle;
use App\Models\HDental\WebOrder;
use App\Models\Product;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What customers ask for: conversations, product demand, unanswered
 * questions, automation rate and online orders over a period.
 */
class AssistantAnalytics
{
    /**
     * @return array<string, mixed>
     */
    public function overview( Carbon $from, Carbon $to ): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $conversations = ChatConversation::where( 'channel', '!=', ChatConversation::CHANNEL_TEST )->whereBetween( 'created_at', [ $from, $to ] );
        $conversationCount = ( clone $conversations )->count();

        $demands = fn() => ChatDemand::where( 'channel', '!=', ChatConversation::CHANNEL_TEST )->whereBetween( 'created_at', [ $from, $to ] );
        $messages = fn() => ChatMessage::query()
            ->join( 'hdental_chat_conversations as c', 'c.id', '=', 'hdental_chat_messages.conversation_id' )
            ->where( 'c.channel', '!=', ChatConversation::CHANNEL_TEST )
            ->whereBetween( 'hdental_chat_messages.created_at', [ $from, $to ] );

        $handedOver = ( clone $conversations )
            ->where( fn( $query ) => $query
                ->whereIn( 'id', ChatDemand::select( 'conversation_id' )->where( 'type', ChatDemand::TYPE_HANDOFF ) )
                ->orWhereIn( 'id', ChatMessage::select( 'conversation_id' )->where( 'role', ChatMessage::ROLE_AGENT ) ) )
            ->count();

        $assistantMessages = $messages()->where( 'hdental_chat_messages.role', ChatMessage::ROLE_ASSISTANT );
        $orders = WebOrder::whereBetween( 'placed_at', [ $from, $to ] )->get();
        $assistantOrders = $orders->whereIn( 'source', [ WebOrder::SOURCE_ASSISTANT, WebOrder::SOURCE_WHATSAPP ] );

        return [
            'period' => [ 'from' => $from->toDateString(), 'to' => $to->toDateString() ],
            'kpis' => [
                'conversations' => $conversationCount,
                'customer_messages' => $messages()->where( 'hdental_chat_messages.role', ChatMessage::ROLE_USER )->count(),
                'automation_rate' => $conversationCount > 0 ? round( ( $conversationCount - $handedOver ) / $conversationCount * 100, 1 ) : null,
                'handoffs' => $handedOver,
                'unanswered' => $demands()->where( 'type', ChatDemand::TYPE_UNANSWERED )->count(),
                'missed_searches' => $demands()->where( 'type', ChatDemand::TYPE_PRODUCT_SEARCH )->where( 'results_count', 0 )->count(),
                'order_requests' => $assistantOrders->count(),
                'order_requests_value' => round( (float) $assistantOrders->sum( 'total' ), 2 ),
                'avg_latency_ms' => (int) round( (float) ( clone $assistantMessages )->where( 'hdental_chat_messages.latency_ms', '>', 0 )->avg( 'hdental_chat_messages.latency_ms' ) ),
                'tokens' => (int) ( clone $assistantMessages )->sum( DB::raw( 'hdental_chat_messages.tokens_in + hdental_chat_messages.tokens_out' ) ),
                'failures' => ( clone $assistantMessages )->whereNotNull( 'hdental_chat_messages.error' )->where( 'hdental_chat_messages.error', '!=', 'mode-sans-cle' )->count(),
                'web_orders' => $orders->where( 'source', WebOrder::SOURCE_WEB )->count(),
                'web_orders_value' => round( (float) $orders->where( 'source', WebOrder::SOURCE_WEB )->where( 'status', '!=', WebOrder::STATUS_CANCELLED )->sum( 'total' ), 2 ),
            ],
            'channels' => ( clone $conversations )
                ->select( 'channel', DB::raw( 'COUNT(*) as total' ) )
                ->groupBy( 'channel' )
                ->pluck( 'total', 'channel' ),
            'daily' => $this->daily( $from, $to ),
            'hours' => $this->hours( $messages() ),
            'top_searches' => $this->topQueries( $demands()->where( 'type', ChatDemand::TYPE_PRODUCT_SEARCH ) ),
            'missed_searches' => $this->topQueries( $demands()->where( 'type', ChatDemand::TYPE_PRODUCT_SEARCH )->where( 'results_count', 0 ) ),
            'top_products' => $this->topProducts( $demands() ),
            'ordered_products' => $this->orderedProducts( $orders ),
            'unanswered' => $demands()
                ->whereIn( 'type', [ ChatDemand::TYPE_UNANSWERED, ChatDemand::TYPE_HANDOFF ] )
                ->orderByDesc( 'id' )
                ->limit( 25 )
                ->get()
                ->map( fn( ChatDemand $demand ) => [
                    'type' => $demand->type,
                    'query' => $demand->query,
                    'conversation_id' => $demand->conversation_id,
                    'channel' => $demand->channel,
                    'created_at' => $demand->created_at?->toDateTimeString(),
                ] ),
            'knowledge' => KbArticle::where( 'usage_count', '>', 0 )
                ->orderByDesc( 'usage_count' )
                ->limit( 8 )
                ->get( [ 'id', 'title', 'usage_count' ] ),
        ];
    }

    /**
     * @return array<int, array{date: string, conversations: int, messages: int, orders: int}>
     */
    protected function daily( Carbon $from, Carbon $to ): array
    {
        $conversations = ChatConversation::where( 'channel', '!=', ChatConversation::CHANNEL_TEST )
            ->whereBetween( 'created_at', [ $from, $to ] )
            ->select( DB::raw( 'DATE(created_at) as day' ), DB::raw( 'COUNT(*) as total' ) )
            ->groupBy( 'day' )
            ->pluck( 'total', 'day' );

        $messages = ChatMessage::query()
            ->join( 'hdental_chat_conversations as c', 'c.id', '=', 'hdental_chat_messages.conversation_id' )
            ->where( 'c.channel', '!=', ChatConversation::CHANNEL_TEST )
            ->where( 'hdental_chat_messages.role', ChatMessage::ROLE_USER )
            ->whereBetween( 'hdental_chat_messages.created_at', [ $from, $to ] )
            ->select( DB::raw( 'DATE(hdental_chat_messages.created_at) as day' ), DB::raw( 'COUNT(*) as total' ) )
            ->groupBy( 'day' )
            ->pluck( 'total', 'day' );

        $orders = WebOrder::whereBetween( 'placed_at', [ $from, $to ] )
            ->select( DB::raw( 'DATE(placed_at) as day' ), DB::raw( 'COUNT(*) as total' ) )
            ->groupBy( 'day' )
            ->pluck( 'total', 'day' );

        $days = [];

        foreach ( CarbonPeriod::create( $from->copy()->startOfDay(), $to->copy()->startOfDay() ) as $day ) {
            $key = $day->toDateString();
            $days[] = [
                'date' => $key,
                'conversations' => (int) ( $conversations[ $key ] ?? 0 ),
                'messages' => (int) ( $messages[ $key ] ?? 0 ),
                'orders' => (int) ( $orders[ $key ] ?? 0 ),
            ];
        }

        return array_slice( $days, -92 );
    }

    /**
     * Customer messages per hour of the day (0-23).
     *
     * @return array<int, int>
     */
    protected function hours( $messages ): array
    {
        $rows = $messages
            ->where( 'hdental_chat_messages.role', ChatMessage::ROLE_USER )
            ->select( DB::raw( 'HOUR(hdental_chat_messages.created_at) as hour' ), DB::raw( 'COUNT(*) as total' ) )
            ->groupBy( 'hour' )
            ->pluck( 'total', 'hour' );

        return collect( range( 0, 23 ) )->map( fn( $hour ) => (int) ( $rows[ $hour ] ?? 0 ) )->toArray();
    }

    /**
     * Searches grouped case- and accent-insensitively.
     *
     * @return array<int, array{query: string, count: int, results: int, last_at: ?string}>
     */
    protected function topQueries( $query, int $limit = 15 ): array
    {
        return $query->whereNotNull( 'query' )
            ->orderByDesc( 'id' )
            ->limit( 3000 )
            ->get( [ 'query', 'results_count', 'created_at' ] )
            ->groupBy( fn( ChatDemand $demand ) => Str::lower( Str::ascii( trim( (string) $demand->query ) ) ) )
            ->map( fn( $group ) => [
                'query' => (string) $group->first()->query,
                'count' => $group->count(),
                'results' => (int) round( (float) $group->avg( 'results_count' ) ),
                'last_at' => $group->first()->created_at?->toDateTimeString(),
            ] )
            ->sortByDesc( 'count' )
            ->take( $limit )
            ->values()
            ->toArray();
    }

    /**
     * Products the assistant presented most (best search match or detail view).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function topProducts( $query, int $limit = 12 ): array
    {
        $rows = $query->whereNotNull( 'product_id' )
            ->select( 'product_id', DB::raw( 'COUNT(*) as total' ) )
            ->groupBy( 'product_id' )
            ->orderByDesc( 'total' )
            ->limit( $limit )
            ->pluck( 'total', 'product_id' );

        $products = Product::with( 'unit_quantities' )->whereIn( 'id', $rows->keys() )->get()->keyBy( 'id' );

        return $rows->map( function ( $total, $productId ) use ( $products ) {
            $product = $products->get( $productId );

            return [
                'id' => (int) $productId,
                'name' => $product?->name ?? __( 'Produit supprimé' ),
                'sku' => $product?->sku,
                'stock' => $product ? (float) $product->unit_quantities->sum( 'quantity' ) : null,
                'count' => (int) $total,
            ];
        } )->values()->toArray();
    }

    /**
     * Quantities ordered online (web shop + assistant order requests).
     *
     * @return array<int, array{sku: string, name: string, quantity: float, orders: int, value: float}>
     */
    protected function orderedProducts( $orders, int $limit = 12 ): array
    {
        return $orders
            ->where( 'status', '!=', WebOrder::STATUS_CANCELLED )
            ->flatMap( fn( WebOrder $order ) => collect( $order->items ?? [] )->map( fn( $item ) => $item + [ '_order' => $order->id ] ) )
            ->groupBy( fn( $item ) => $item[ 'sku' ] ?: $item[ 'name' ] )
            ->map( fn( $lines, $key ) => [
                'sku' => (string) ( $lines->first()[ 'sku' ] ?? '' ),
                'name' => (string) ( $lines->first()[ 'name' ] ?? $key ),
                'quantity' => (float) $lines->sum( 'quantity' ),
                'orders' => $lines->pluck( '_order' )->unique()->count(),
                'value' => round( (float) $lines->sum( 'line_total' ), 2 ),
            ] )
            ->sortByDesc( 'quantity' )
            ->take( $limit )
            ->values()
            ->toArray();
    }
}
