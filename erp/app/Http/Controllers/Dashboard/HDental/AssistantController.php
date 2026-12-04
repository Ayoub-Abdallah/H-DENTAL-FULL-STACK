<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\HDental\ChatConversation;
use App\Models\HDental\ChatMessage;
use App\Models\HDental\KbArticle;
use App\Models\HDental\WebOrder;
use App\Services\HDental\Assistant\AssistantAnalytics;
use App\Services\HDental\Assistant\AssistantService;
use App\Services\HDental\Assistant\AssistantSettings;
use App\Services\HDental\Assistant\GeminiClient;
use App\Services\HDental\Assistant\KnowledgeBase;
use App\Services\HDental\Assistant\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Administration of the AI assistant: settings, knowledge base,
 * conversations inbox (take over / reply), playground and analytics.
 */
class AssistantController extends DashboardController
{
    use Concerns;

    public function __construct(
        protected AssistantSettings $settings,
        protected AssistantService $assistant,
        protected GeminiClient $gemini,
        protected KnowledgeBase $knowledge,
        protected WhatsAppService $whatsApp,
    ) {
        // ...
    }

    public function summary()
    {
        return [
            'attention' => ChatConversation::where( 'needs_attention', true )->where( 'channel', '!=', ChatConversation::CHANNEL_TEST )->count(),
            'human' => ChatConversation::where( 'status', ChatConversation::STATUS_HUMAN )->count(),
            'web_orders_unseen' => WebOrder::whereNull( 'seen_at' )->count(),
            'web_orders_pending' => WebOrder::where( 'status', WebOrder::STATUS_PENDING )->count(),
        ];
    }

    public function settings()
    {
        return array_merge( $this->settings->forAdmin(), [
            'ready' => $this->settings->isReady(),
            'whatsapp_webhook_url' => $this->whatsApp->webhookUrl(),
            'whatsapp_ready' => $this->whatsApp->isEnabled(),
            'widget_script_url' => asset( 'hdental-chat.js' ),
            'widget_snippet' => $this->widgetSnippet(),
            'knowledge_count' => KbArticle::where( 'is_active', true )->count(),
        ] );
    }

    public function saveSettings( Request $request )
    {
        $data = $request->validate( [
            'enabled' => 'nullable|boolean',
            'api_key' => 'nullable|string|min:20|max:200',
            'clear_api_key' => 'nullable|boolean',
            'model' => 'nullable|string|max:80',
            'temperature' => 'nullable|numeric|min:0|max:2',
            'max_tokens' => 'nullable|integer|min:128|max:8192',
            'history_size' => 'nullable|integer|min:2|max:40',
            'name' => 'nullable|string|max:60',
            'role' => 'nullable|string|max:160',
            'tone' => 'nullable|string|max:160',
            'greeting' => 'nullable|string|max:600',
            'instructions' => 'nullable|string|max:6000',
            'shop_info' => 'nullable|string|max:4000',
            'forbidden_topics' => 'nullable|string|max:1500',
            'handoff_message' => 'nullable|string|max:600',
            'offline_message' => 'nullable|string|max:600',
            'allow_orders' => 'nullable|boolean',
            'show_prices' => 'nullable|boolean',
            'show_stock' => 'nullable|boolean',
            'widget_enabled' => 'nullable|boolean',
            'widget_origins' => 'nullable|string|max:1000',
            'widget_color' => [ 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/' ],
            'widget_position' => 'nullable|in:left,right',
            'widget_title' => 'nullable|string|max:60',
            'widget_subtitle' => 'nullable|string|max:80',
            'product_url_template' => [ 'nullable', 'string', 'max:255', 'regex:/^https?:\/\//' ],
            'wa_enabled' => 'nullable|boolean',
            'wa_phone_number_id' => [ 'nullable', 'string', 'max:40', 'regex:/^\d*$/' ],
            'wa_business_account_id' => [ 'nullable', 'string', 'max:40', 'regex:/^\d*$/' ],
            'wa_access_token' => 'nullable|string|min:20|max:1000',
            'clear_wa_access_token' => 'nullable|boolean',
            'wa_app_secret' => 'nullable|string|min:16|max:200',
            'clear_wa_app_secret' => 'nullable|boolean',
            'wa_graph_version' => [ 'nullable', 'string', 'regex:/^v\d{1,2}\.\d$/' ],
            'wa_display_phone' => 'nullable|string|max:40',
        ], [
            'widget_color.regex' => __( 'Couleur invalide (format #RRGGBB).' ),
            'product_url_template.regex' => __( 'Le lien produit doit commencer par http:// ou https://.' ),
            'wa_phone_number_id.regex' => __( 'L\'identifiant du numéro WhatsApp ne contient que des chiffres.' ),
            'wa_business_account_id.regex' => __( 'L\'identifiant du compte WhatsApp Business ne contient que des chiffres.' ),
            'wa_graph_version.regex' => __( 'Version de l\'API Graph invalide (ex. v21.0).' ),
            'api_key.min' => __( 'Clé API Gemini trop courte.' ),
        ] );

        $this->settings->save( $data );

        if ( ! empty( $data[ 'enabled' ] ) && $this->settings->secret( 'api_key' ) === '' ) {
            return $this->success( __( 'Paramètres enregistrés. Sans clé API, l\'assistant répond en mode simplifié (catalogue et base de connaissances).' ), $this->settings() );
        }

        return $this->success( __( 'Paramètres de l\'assistant enregistrés.' ), $this->settings() );
    }

    public function regenerate( Request $request )
    {
        $data = $request->validate( [ 'key' => 'required|in:widget_key,wa_verify_token' ] );
        $this->settings->regenerate( $data[ 'key' ] );

        return $this->success( $data[ 'key' ] === 'widget_key'
            ? __( 'Nouvelle clé du widget générée : mettez à jour le code intégré au site.' )
            : __( 'Nouveau jeton de vérification généré : mettez-le à jour dans Meta.' ), $this->settings() );
    }

    public function models( Request $request )
    {
        $apiKey = trim( (string) $request->input( 'api_key', '' ) ) ?: $this->settings->secret( 'api_key' );

        if ( $apiKey === '' ) {
            throw new NotAllowedException( __( 'Renseignez d\'abord la clé API Gemini.' ) );
        }

        return [ 'data' => $this->gemini->models( $apiKey ) ];
    }

    public function playground( Request $request )
    {
        $data = $request->validate( [
            'message' => 'required|string|max:2000',
            'token' => 'nullable|string|max:64',
        ] );

        $conversation = ! empty( $data[ 'token' ] )
            ? ChatConversation::where( 'token', $data[ 'token' ] )->where( 'channel', ChatConversation::CHANNEL_TEST )->first()
            : null;

        $conversation = $conversation ?? $this->assistant->startConversation( ChatConversation::CHANNEL_TEST, 'user-' . Auth::id(), [
            'contact_name' => Auth::user()?->username,
        ] );

        $reply = $this->assistant->reply( $conversation, $data[ 'message' ] );

        return [
            'token' => $conversation->token,
            'reply' => $reply ? $this->message( $reply ) : null,
            'trace' => $reply ? $this->trace( $reply ) : [],
            'mode' => $this->settings->secret( 'api_key' ) === '' ? 'offline' : 'ai',
        ];
    }

    public function testWhatsApp()
    {
        $details = $this->whatsApp->check();

        return $this->success( sprintf( __( 'Numéro WhatsApp connecté : %s' ), $details[ 'display_phone_number' ] ?? $details[ 'verified_name' ] ?? '—' ), $details );
    }

    public function knowledgeIndex( Request $request )
    {
        $articles = KbArticle::query()
            ->when( trim( (string) $request->query( 'search' ) ), fn( $query, $search ) => $query->where( fn( $query ) => $query
                ->where( 'title', 'like', "%{$search}%" )
                ->orWhere( 'content', 'like', "%{$search}%" )
                ->orWhere( 'tags', 'like', "%{$search}%" ) ) )
            ->when( $request->query( 'category' ), fn( $query, $category ) => $query->where( 'category', $category ) )
            ->orderByDesc( 'is_active' )
            ->orderBy( 'category' )
            ->orderBy( 'title' )
            ->get();

        return [
            'data' => $articles->map( fn( KbArticle $article ) => $this->article( $article ) ),
            'categories' => KbArticle::whereNotNull( 'category' )->distinct()->orderBy( 'category' )->pluck( 'category' ),
        ];
    }

    public function knowledgeStore( Request $request )
    {
        $article = $this->knowledge->save( $this->validateArticle( $request ) );

        return $this->success( __( 'Article ajouté à la base de connaissances.' ), $this->article( $article ) );
    }

    public function knowledgeUpdate( Request $request, KbArticle $article )
    {
        $article = $this->knowledge->save( $this->validateArticle( $request ), $article );

        return $this->success( __( 'Article mis à jour.' ), $this->article( $article ) );
    }

    public function knowledgeDestroy( KbArticle $article )
    {
        $article->delete();

        return $this->success( __( 'Article supprimé.' ) );
    }

    public function knowledgeStarter()
    {
        $count = $this->knowledge->importStarter();

        return $this->success( $count > 0
            ? sprintf( __( '%d article(s) modèle(s) ajouté(s) : adaptez-les à vos conditions.' ), $count )
            : __( 'Les articles modèles sont déjà dans la base.' ) );
    }

    public function conversations( Request $request )
    {
        $query = ChatConversation::query()
            ->where( 'channel', '!=', ChatConversation::CHANNEL_TEST )
            ->when( $request->query( 'channel' ), fn( $query, $channel ) => $query->where( 'channel', $channel ) )
            ->when( $request->query( 'status' ), fn( $query, $status ) => $status === 'attention'
                ? $query->where( 'needs_attention', true )
                : $query->where( 'status', $status ) )
            ->when( trim( (string) $request->query( 'search' ) ), fn( $query, $search ) => $query->where( fn( $query ) => $query
                ->where( 'contact_name', 'like', "%{$search}%" )
                ->orWhere( 'contact_phone', 'like', "%{$search}%" )
                ->orWhere( 'last_message', 'like', "%{$search}%" )
                ->orWhereIn( 'id', ChatMessage::select( 'conversation_id' )->where( 'content', 'like', "%{$search}%" ) ) ) )
            ->orderByDesc( 'needs_attention' )
            ->orderByDesc( 'last_message_at' );

        return $this->paginated( $query->paginate( 30 ), fn( ChatConversation $conversation ) => $this->conversation( $conversation ), [
            'counts' => [
                'attention' => ChatConversation::where( 'needs_attention', true )->where( 'channel', '!=', ChatConversation::CHANNEL_TEST )->count(),
                'human' => ChatConversation::where( 'status', ChatConversation::STATUS_HUMAN )->count(),
                'bot' => ChatConversation::where( 'status', ChatConversation::STATUS_BOT )->where( 'channel', '!=', ChatConversation::CHANNEL_TEST )->count(),
                'closed' => ChatConversation::where( 'status', ChatConversation::STATUS_CLOSED )->count(),
            ],
        ] );
    }

    public function showConversation( ChatConversation $conversation )
    {
        $messages = ChatMessage::with( 'author' )
            ->where( 'conversation_id', $conversation->id )
            ->orderBy( 'id' )
            ->get();

        return array_merge( $this->conversation( $conversation ), [
            'messages' => $messages->map( fn( ChatMessage $message ) => $this->message( $message ) ),
            'orders' => WebOrder::where( 'conversation_id', $conversation->id )->get( [ 'id', 'number', 'status', 'total', 'placed_at' ] ),
            'meta' => $conversation->meta,
            'can_reply' => $this->canReply( $conversation ),
        ] );
    }

    public function replyConversation( Request $request, ChatConversation $conversation )
    {
        $data = $request->validate( [ 'message' => 'required|string|max:4000' ] );

        if ( ! $this->canReply( $conversation ) ) {
            throw new NotAllowedException( __( 'Plus de 24 h depuis le dernier message du client : WhatsApp n\'autorise plus de réponse libre.' ) );
        }

        $message = $this->assistant->agentReply( $conversation, $data[ 'message' ], (int) Auth::id() );

        if ( $conversation->channel === ChatConversation::CHANNEL_WHATSAPP && $conversation->contact_id ) {
            $message = $this->whatsApp->deliver( $message, $conversation->contact_id );

            if ( $message->delivery_status === 'failed' ) {
                return response()->json( [
                    'status' => 'error',
                    'message' => $message->error ?: __( 'Le message n\'a pas pu être envoyé sur WhatsApp.' ),
                    'data' => $this->message( $message->fresh( 'author' ) ),
                ], 422 );
            }
        }

        return $this->success( __( 'Réponse envoyée.' ), $this->message( $message->fresh( 'author' ) ) );
    }

    public function updateConversation( Request $request, ChatConversation $conversation )
    {
        $data = $request->validate( [
            'status' => 'nullable|in:bot,human,closed',
            'needs_attention' => 'nullable|boolean',
        ] );

        if ( isset( $data[ 'status' ] ) ) {
            $conversation->status = $data[ 'status' ];
            $conversation->assigned_to = $data[ 'status' ] === ChatConversation::STATUS_HUMAN ? Auth::id() : $conversation->assigned_to;

            if ( $data[ 'status' ] !== ChatConversation::STATUS_HUMAN ) {
                $conversation->needs_attention = false;
            }
        }

        if ( array_key_exists( 'needs_attention', $data ) && $data[ 'needs_attention' ] !== null ) {
            $conversation->needs_attention = (bool) $data[ 'needs_attention' ];
        }

        $conversation->save();

        $message = match ( $data[ 'status' ] ?? null ) {
            ChatConversation::STATUS_HUMAN => __( 'Vous avez repris la conversation : l\'assistant ne répond plus.' ),
            ChatConversation::STATUS_BOT => __( 'L\'assistant reprend la conversation.' ),
            ChatConversation::STATUS_CLOSED => __( 'Conversation clôturée.' ),
            default => __( 'Conversation mise à jour.' ),
        };

        return $this->success( $message, $this->conversation( $conversation ) );
    }

    public function analytics( Request $request, AssistantAnalytics $analytics )
    {
        $from = $request->query( 'from' ) ? Carbon::parse( $request->query( 'from' ) ) : now()->subDays( 29 );
        $to = $request->query( 'to' ) ? Carbon::parse( $request->query( 'to' ) ) : now();

        if ( $from->greaterThan( $to ) ) {
            [ $from, $to ] = [ $to, $from ];
        }

        return $analytics->overview( $from, $to );
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateArticle( Request $request ): array
    {
        return $request->validate( [
            'title' => 'required|string|max:190',
            'content' => 'required|string|max:8000',
            'category' => 'nullable|string|max:60',
            'tags' => 'nullable|string|max:250',
            'is_active' => 'nullable|boolean',
        ], [
            'title.required' => __( 'Le titre est obligatoire.' ),
            'content.required' => __( 'Le contenu est obligatoire.' ),
        ] );
    }

    protected function canReply( ChatConversation $conversation ): bool
    {
        if ( $conversation->channel !== ChatConversation::CHANNEL_WHATSAPP ) {
            return true;
        }

        return $conversation->last_customer_message_at !== null && $conversation->last_customer_message_at->greaterThan( now()->subHours( 24 ) );
    }

    protected function widgetSnippet(): string
    {
        return sprintf(
            '<script src="%s" data-key="%s" data-api="%s" defer></script>',
            asset( 'hdental-chat.js' ),
            $this->settings->get( 'widget_key' ),
            rtrim( ns()->url( '/api/hdental/public/chat' ), '/' )
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function article( KbArticle $article ): array
    {
        return [
            'id' => $article->id,
            'title' => $article->title,
            'content' => $article->content,
            'category' => $article->category,
            'tags' => $article->tags,
            'is_active' => (bool) $article->is_active,
            'usage_count' => (int) $article->usage_count,
            'updated_at' => $article->updated_at?->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function conversation( ChatConversation $conversation ): array
    {
        return [
            'id' => $conversation->id,
            'channel' => $conversation->channel,
            'status' => $conversation->status,
            'needs_attention' => (bool) $conversation->needs_attention,
            'contact_name' => $conversation->contact_name,
            'contact_phone' => $conversation->contact_phone,
            'contact_id' => $conversation->contact_id,
            'customer_id' => $conversation->customer_id,
            'messages_count' => (int) $conversation->messages_count,
            'last_message' => $conversation->last_message,
            'last_message_at' => $conversation->last_message_at?->toDateTimeString(),
            'last_customer_message_at' => $conversation->last_customer_message_at?->toDateTimeString(),
            'page_url' => $conversation->page_url,
            'created_at' => $conversation->created_at?->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function message( ChatMessage $message ): array
    {
        return [
            'id' => $message->id,
            'role' => $message->role,
            'content' => $message->content,
            'products' => $message->products ?? [],
            'author' => $message->author?->username,
            'delivery_status' => $message->delivery_status,
            'error' => $message->error && $message->error !== 'mode-sans-cle' ? $message->error : null,
            'offline' => $message->error === 'mode-sans-cle',
            'tokens' => (int) $message->tokens_in + (int) $message->tokens_out,
            'latency_ms' => (int) $message->latency_ms,
            'tools' => collect( $this->trace( $message ) )->pluck( 'name' )->values(),
            'created_at' => $message->created_at?->toDateTimeString(),
        ];
    }

    /**
     * Tools called by the model to build an answer.
     *
     * @return array<int, array{name: string, args: mixed}>
     */
    protected function trace( ChatMessage $message ): array
    {
        return collect( $message->parts ?? [] )
            ->where( 'role', 'model' )
            ->flatMap( fn( $turn ) => $turn[ 'parts' ] ?? [] )
            ->filter( fn( $part ) => isset( $part[ 'functionCall' ] ) )
            ->map( fn( $part ) => [ 'name' => (string) $part[ 'functionCall' ][ 'name' ], 'args' => $part[ 'functionCall' ][ 'args' ] ?? [] ] )
            ->values()
            ->toArray();
    }
}
