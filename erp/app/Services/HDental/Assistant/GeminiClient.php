<?php

namespace App\Services\HDental\Assistant;

use App\Exceptions\NotAllowedException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Minimal Google Gemini (Generative Language API) client over Laravel's HTTP client.
 */
class GeminiClient
{
    const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    /**
     * Current fast models, tried in this order when the configured model is
     * retired (404) or overloaded (5xx). "-latest" aliases never retire.
     *
     * @var array<int, string>
     */
    const FALLBACK_MODELS = [ 'gemini-flash-lite-latest', 'gemini-3.5-flash-lite', 'gemini-flash-latest' ];

    const DEFAULT_MODEL = 'gemini-flash-lite-latest';

    /**
     * @param  array<int, array<string, mixed>> $contents
     * @param  array<int, array<string, mixed>> $functions
     * @param  array<string, mixed>             $config
     * @return array{parts: array<int, array<string, mixed>>, finish_reason: ?string, tokens_in: int, tokens_out: int, blocked: ?string, model: string, retired: bool}
     */
    public function generate( string $apiKey, string $model, array $contents, string $system, array $functions = [], array $config = [] ): array
    {
        $body = [
            'contents' => $contents,
            'systemInstruction' => [ 'parts' => [ [ 'text' => $system ] ] ],
            'generationConfig' => array_filter( [
                'temperature' => $config[ 'temperature' ] ?? 0.4,
                'maxOutputTokens' => $config[ 'max_tokens' ] ?? 1024,
                'candidateCount' => 1,
            ], fn( $value ) => $value !== null ),
        ];

        if ( ! empty( $functions ) ) {
            $body[ 'tools' ] = [ [ 'functionDeclarations' => $functions ] ];
            $body[ 'toolConfig' ] = [ 'functionCallingConfig' => [ 'mode' => 'AUTO' ] ];
        }

        $model = $this->normalizeModel( $model ?: self::DEFAULT_MODEL );
        $candidates = array_values( array_unique( array_merge( [ $model ], self::FALLBACK_MODELS ) ) );
        $retired = false;
        $lastError = null;

        foreach ( $candidates as $candidate ) {
            try {
                $response = Http::withHeaders( [ 'x-goog-api-key' => $apiKey ] )
                    ->acceptJson()
                    ->asJson()
                    ->timeout( (int) ( $config[ 'timeout' ] ?? 30 ) )
                    ->connectTimeout( 10 )
                    ->post( self::BASE_URL . '/models/' . rawurlencode( $candidate ) . ':generateContent', $body );
            } catch ( ConnectionException $exception ) {
                $lastError = new NotAllowedException( __( 'Impossible de joindre l\'API Gemini (réseau ou délai dépassé).' ) );

                continue;
            }

            if ( $response->successful() ) {
                $candidateResult = $response->json( 'candidates.0' ) ?? [];

                return [
                    'parts' => $candidateResult[ 'content' ][ 'parts' ] ?? [],
                    'finish_reason' => $candidateResult[ 'finishReason' ] ?? null,
                    'tokens_in' => (int) $response->json( 'usageMetadata.promptTokenCount', 0 ),
                    'tokens_out' => (int) $response->json( 'usageMetadata.candidatesTokenCount', 0 ),
                    'blocked' => $response->json( 'promptFeedback.blockReason' ),
                    'model' => $candidate,
                    'retired' => $retired,
                ];
            }

            $lastError = new NotAllowedException( $this->errorMessage( $response->status(), (string) $response->json( 'error.message', $response->body() ) ) );

            /**
             * Retired / unknown model or temporary overload: try the next model.
             * Any other error (key, quota, request) is final.
             */
            if ( $response->status() === 404 ) {
                $retired = $retired || $candidate === $model;

                continue;
            }

            if ( $response->serverError() ) {
                continue;
            }

            throw $lastError;
        }

        throw $lastError ?? new NotAllowedException( __( 'Aucun modèle Gemini disponible.' ) );
    }

    /**
     * Models of the key that can generate content.
     *
     * @return array<int, array{id: string, name: string}>
     */
    public function models( string $apiKey ): array
    {
        $response = Http::withHeaders( [ 'x-goog-api-key' => $apiKey ] )
            ->acceptJson()
            ->timeout( 20 )
            ->get( self::BASE_URL . '/models', [ 'pageSize' => 200 ] );

        if ( $response->failed() ) {
            throw new NotAllowedException( $this->errorMessage( $response->status(), (string) $response->json( 'error.message', $response->body() ) ) );
        }

        $excluded = [ 'embedding', 'tts', 'image', 'banana', 'robotics', 'computer-use', 'transcribe', 'customtools', 'audio', 'live', 'omni' ];

        return collect( $response->json( 'models', [] ) )
            ->filter( fn( $model ) => in_array( 'generateContent', $model[ 'supportedGenerationMethods' ] ?? [] ) )
            ->filter( fn( $model ) => preg_match( '/^models\/gemini-.*(flash|pro)/', $model[ 'name' ] ?? '' ) === 1 )
            ->reject( fn( $model ) => collect( $excluded )->contains( fn( $word ) => str_contains( $model[ 'name' ], $word ) ) )
            ->reject( fn( $model ) => str_starts_with( $model[ 'name' ], 'models/gemini-2.' ) || str_starts_with( $model[ 'name' ], 'models/gemini-1.' ) )
            ->map( fn( $model ) => [
                'id' => $this->normalizeModel( $model[ 'name' ] ),
                'name' => $model[ 'displayName' ] ?? $model[ 'name' ],
            ] )
            ->sortBy( fn( $model ) => ( str_ends_with( $model[ 'id' ], '-latest' ) ? '0' : '1' ) . ( str_contains( $model[ 'id' ], 'preview' ) ? '1' : '0' ) . $model[ 'id' ] )
            ->values()
            ->toArray();
    }

    public function normalizeModel( string $model ): string
    {
        return str_starts_with( $model, 'models/' ) ? substr( $model, 7 ) : $model;
    }

    protected function errorMessage( int $status, string $detail ): string
    {
        return match ( true ) {
            $status === 400 && str_contains( strtolower( $detail ), 'api key' ) => __( 'Clé API Gemini invalide.' ),
            $status === 400 => sprintf( __( 'Requête refusée par Gemini : %s' ), $detail ),
            $status === 403 => __( 'Clé API Gemini refusée (accès non autorisé pour ce modèle).' ),
            $status === 404 => sprintf( __( 'Modèle Gemini indisponible (%s). Choisissez un modèle actuel dans la liste.' ), Str::limit( $detail, 120 ) ),
            $status === 503 => __( 'Gemini est momentanément surchargé : réessayez dans quelques instants.' ),
            $status === 429 => __( 'Quota Gemini atteint : réessayez dans quelques instants ou augmentez la limite.' ),
            default => sprintf( __( 'Erreur Gemini (%d) : %s' ), $status, $detail ),
        };
    }
}
