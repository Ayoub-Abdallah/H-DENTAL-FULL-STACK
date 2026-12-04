<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\Controller;
use App\Models\HDental\ChatConversation;
use App\Models\HDental\ChatMessage;
use App\Services\HDental\Assistant\AssistantService;
use App\Services\HDental\Assistant\AssistantSettings;
use App\Services\HDental\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Public API of the chat widget embedded on the online shop.
 * Protected by the widget key, the allowed origins and rate limits.
 */
class PublicChatController extends Controller
{
    public function __construct(
        protected AssistantSettings $settings,
        protected AssistantService $assistant,
    ) {
        // ...
    }

    public function config( Request $request ): JsonResponse
    {
        if ( $denied = $this->guard( $request ) ) {
            return $denied;
        }

        return response()->json( [
            'name' => $this->settings->get( 'name' ),
            'title' => $this->settings->get( 'widget_title' ),
            'subtitle' => $this->settings->get( 'widget_subtitle' ),
            'color' => $this->settings->get( 'widget_color' ),
            'position' => $this->settings->get( 'widget_position' ),
            'greeting' => $this->settings->get( 'greeting' ),
            'logo' => app( CompanyService::class )->appLogo(),
            'whatsapp' => $this->settings->get( 'wa_enabled' ) ? preg_replace( '/\D/', '', (string) $this->settings->get( 'wa_display_phone' ) ) : null,
        ] );
    }

    public function session( Request $request ): JsonResponse
    {
        if ( $denied = $this->guard( $request ) ) {
            return $denied;
        }

        if ( $limited = $this->limit( 'hd-chat-session:' . $request->ip(), 10, 600 ) ) {
            return $limited;
        }

        $data = $request->validate( [
            'page_url' => 'nullable|string|max:500',
            'language' => 'nullable|string|max:8',
        ] );

        $conversation = $this->assistant->startConversation( ChatConversation::CHANNEL_WEB, null, [
            'page_url' => isset( $data[ 'page_url' ] ) ? Str::limit( $data[ 'page_url' ], 250, '' ) : null,
            'language' => $data[ 'language' ] ?? null,
            'ip_address' => $request->ip(),
            'meta' => [ 'user_agent' => Str::limit( (string) $request->userAgent(), 250, '' ) ],
        ] );

        return response()->json( [
            'token' => $conversation->token,
            'greeting' => $this->settings->get( 'greeting' ),
        ] );
    }

    public function message( Request $request ): JsonResponse
    {
        if ( $denied = $this->guard( $request ) ) {
            return $denied;
        }

        $data = $request->validate( [
            'token' => 'required|string|max:64',
            'message' => 'required|string|max:1000',
            'language' => 'nullable|string|max:8',
        ] );

        $conversation = $this->find( $data[ 'token' ] );

        if ( ! $conversation ) {
            return response()->json( [ 'message' => __( 'Conversation expirée, rechargez la page.' ) ], 404 );
        }

        if ( $limited = $this->limit( 'hd-chat-ip:' . $request->ip(), 20, 60 ) ?? $this->limit( 'hd-chat-conv:' . $conversation->id, 8, 60 ) ) {
            return $limited;
        }

        if ( $conversation->messages_count >= 300 ) {
            return response()->json( [ 'message' => __( 'Cette conversation est trop longue : ouvrez-en une nouvelle.' ) ], 422 );
        }

        if ( ! empty( $data[ 'language' ] ) && $conversation->language !== $data[ 'language' ] ) {
            $conversation->language = substr( strtolower( $data[ 'language' ] ), 0, 2 );
            $conversation->save();
        }

        $reply = $this->assistant->reply( $conversation, strip_tags( $data[ 'message' ] ) );
        $conversation->refresh();

        return response()->json( [
            'reply' => $reply ? $this->present( $reply ) : null,
            'status' => $conversation->status,
            'last_id' => (int) ChatMessage::where( 'conversation_id', $conversation->id )->max( 'id' ),
        ] );
    }

    /**
     * Messages after a given id: lets the widget show the replies of a
     * team member who took over the conversation.
     */
    public function messages( Request $request ): JsonResponse
    {
        if ( $denied = $this->guard( $request ) ) {
            return $denied;
        }

        $conversation = $this->find( (string) $request->query( 'token', '' ) );

        if ( ! $conversation ) {
            return response()->json( [ 'message' => __( 'Conversation introuvable.' ) ], 404 );
        }

        if ( $limited = $this->limit( 'hd-chat-poll:' . $request->ip(), 40, 60 ) ) {
            return $limited;
        }

        $messages = ChatMessage::where( 'conversation_id', $conversation->id )
            ->where( 'id', '>', (int) $request->query( 'after', 0 ) )
            ->whereIn( 'role', [ ChatMessage::ROLE_ASSISTANT, ChatMessage::ROLE_AGENT ] )
            ->orderBy( 'id' )
            ->limit( 50 )
            ->get();

        return response()->json( [
            'data' => $messages->map( fn( ChatMessage $message ) => $this->present( $message ) ),
            'status' => $conversation->status,
        ] );
    }

    protected function find( string $token ): ?ChatConversation
    {
        if ( strlen( $token ) < 32 ) {
            return null;
        }

        return ChatConversation::where( 'token', $token )->where( 'channel', ChatConversation::CHANNEL_WEB )->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function present( ChatMessage $message ): array
    {
        return [
            'id' => $message->id,
            'role' => $message->role,
            'content' => $message->content,
            'products' => collect( $message->products ?? [] )->map( fn( $product ) => collect( $product )->only( [ 'name', 'reference', 'brand', 'price', 'unit', 'availability', 'status', 'image', 'url' ] ) )->values(),
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    protected function guard( Request $request ): ?JsonResponse
    {
        $key = (string) ( $request->header( 'X-HDental-Widget-Key' ) ?: $request->input( 'key', '' ) );

        if ( ! $this->settings->get( 'widget_enabled' ) ) {
            return response()->json( [ 'message' => __( 'Le chat est désactivé.' ) ], 403 );
        }

        if ( $key === '' || ! hash_equals( (string) $this->settings->get( 'widget_key' ), $key ) ) {
            return response()->json( [ 'message' => __( 'Clé du widget invalide.' ) ], 401 );
        }

        $allowed = $this->settings->allowedOrigins();

        if ( ! empty( $allowed ) ) {
            $origin = rtrim( strtolower( (string) ( $request->header( 'Origin' ) ?: $this->originOf( (string) $request->header( 'Referer' ) ) ) ), '/' );

            if ( ! in_array( $origin, $allowed, true ) ) {
                return response()->json( [ 'message' => __( 'Origine non autorisée pour ce widget.' ) ], 403 );
            }
        }

        return null;
    }

    protected function limit( string $key, int $max, int $decaySeconds ): ?JsonResponse
    {
        if ( RateLimiter::tooManyAttempts( $key, $max ) ) {
            return response()->json( [
                'message' => __( 'Trop de messages, patientez quelques secondes.' ),
                'retry_after' => RateLimiter::availableIn( $key ),
            ], 429 );
        }

        RateLimiter::hit( $key, $decaySeconds );

        return null;
    }

    protected function originOf( string $url ): string
    {
        $parts = parse_url( $url );

        if ( empty( $parts[ 'scheme' ] ) || empty( $parts[ 'host' ] ) ) {
            return '';
        }

        return $parts[ 'scheme' ] . '://' . $parts[ 'host' ] . ( isset( $parts[ 'port' ] ) ? ':' . $parts[ 'port' ] : '' );
    }
}
