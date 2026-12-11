<?php

namespace App\Services\HDental\Assistant;

use App\Models\HDental\ChatConversation;
use App\Models\HDental\ChatDemand;
use App\Models\HDental\ChatMessage;
use App\Models\HDental\KbArticle;
use App\Models\HDental\WebOrder;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\HDental\ActivityLogger;
use App\Services\HDental\StockInsightService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Functions the assistant can call. Every answer about price or stock comes
 * from here (never from the model's memory) and every call is recorded for
 * the demand analytics.
 */
class AssistantTools
{
    /**
     * Products surfaced during the current turn (shown as cards in the widget).
     *
     * @var array<int, array<string, mixed>>
     */
    public array $surfaced = [];

    public ?ChatConversation $conversation = null;

    public function __construct(
        protected AssistantSettings $settings,
        protected StockInsightService $stock,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * Function declarations in the Gemini format.
     *
     * @return array<int, array<string, mixed>>
     */
    public function declarations(): array
    {
        $tools = [
            [
                'name' => 'search_products',
                'description' => 'Recherche des produits dentaires du catalogue H Dental par nom, usage, marque, catégorie ou référence. À utiliser avant toute réponse sur un produit, un prix ou une disponibilité.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'query' => [ 'type' => 'STRING', 'description' => 'Mots-clés en français (ex. "composite A2", "gants nitrile", "anesthésie articaïne").' ],
                        'category' => [ 'type' => 'STRING', 'description' => 'Catégorie facultative (ex. Endodontie, Anesthésie, Consommables).' ],
                        'max_price' => [ 'type' => 'NUMBER', 'description' => 'Prix maximum en DA, facultatif.' ],
                    ],
                    'required' => [ 'query' ],
                ],
            ],
            [
                'name' => 'get_product_details',
                'description' => 'Détails complets d\'un produit (description, marque, unités, prix, disponibilité) à partir de sa référence.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'reference' => [ 'type' => 'STRING', 'description' => 'Référence du produit (ex. HD-0105).' ],
                    ],
                    'required' => [ 'reference' ],
                ],
            ],
            [
                'name' => 'search_knowledge',
                'description' => 'Cherche dans la base de connaissances H Dental : livraison, paiement, retours, garanties, horaires, conseils d\'utilisation, informations société.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'query' => [ 'type' => 'STRING', 'description' => 'La question ou ses mots-clés.' ],
                    ],
                    'required' => [ 'query' ],
                ],
            ],
            [
                'name' => 'handoff_to_human',
                'description' => 'Transfère la conversation à un conseiller humain : réclamation, demande de devis complexe, question sans réponse fiable, ou si le client le demande.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'reason' => [ 'type' => 'STRING', 'description' => 'Résumé court de la demande pour le conseiller.' ],
                    ],
                    'required' => [ 'reason' ],
                ],
            ],
            [
                'name' => 'report_unanswered',
                'description' => 'Signale une question à laquelle tu ne peux pas répondre avec les outils, pour enrichir la base de connaissances.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'question' => [ 'type' => 'STRING', 'description' => 'La question du client, reformulée.' ],
                    ],
                    'required' => [ 'question' ],
                ],
            ],
        ];

        if ( $this->settings->get( 'allow_orders' ) ) {
            $tools[] = [
                'name' => 'create_order_request',
                'description' => 'Enregistre une demande de commande pour l\'équipe H Dental, UNIQUEMENT après que le client a confirmé le récapitulatif (produits, quantités, nom, téléphone, wilaya, adresse).',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'customer_name' => [ 'type' => 'STRING', 'description' => 'Nom du client ou du cabinet.' ],
                        'phone' => [ 'type' => 'STRING', 'description' => 'Téléphone du client.' ],
                        'wilaya' => [ 'type' => 'STRING', 'description' => 'Wilaya de livraison.' ],
                        'address' => [ 'type' => 'STRING', 'description' => 'Adresse de livraison.' ],
                        'notes' => [ 'type' => 'STRING', 'description' => 'Précisions éventuelles.' ],
                        'new_order' => [ 'type' => 'BOOLEAN', 'description' => 'true seulement si le client veut une commande SÉPARÉE alors qu\'une demande est déjà en attente dans la conversation.' ],
                        'items' => [
                            'type' => 'ARRAY',
                            'description' => 'Produits commandés.',
                            'items' => [
                                'type' => 'OBJECT',
                                'properties' => [
                                    'reference' => [ 'type' => 'STRING', 'description' => 'Référence du produit.' ],
                                    'quantity' => [ 'type' => 'NUMBER', 'description' => 'Quantité.' ],
                                ],
                                'required' => [ 'reference', 'quantity' ],
                            ],
                        ],
                    ],
                    'required' => [ 'customer_name', 'phone', 'wilaya', 'address', 'items' ],
                ],
            ];
            $tools[] = [
                'name' => 'update_order_request',
                'description' => 'Complète ou corrige une demande de commande déjà enregistrée dans cette conversation (adresse, téléphone, nom, wilaya, notes, ou liste complète des produits). À utiliser au lieu de créer un doublon.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'number' => [ 'type' => 'STRING', 'description' => 'Numéro de la demande (AI-…). Par défaut la dernière demande en attente de la conversation.' ],
                        'customer_name' => [ 'type' => 'STRING', 'description' => 'Nom du client ou du cabinet.' ],
                        'phone' => [ 'type' => 'STRING', 'description' => 'Téléphone.' ],
                        'wilaya' => [ 'type' => 'STRING', 'description' => 'Wilaya de livraison.' ],
                        'address' => [ 'type' => 'STRING', 'description' => 'Adresse de livraison complète.' ],
                        'notes' => [ 'type' => 'STRING', 'description' => 'Précisions éventuelles.' ],
                        'items' => [
                            'type' => 'ARRAY',
                            'description' => 'Nouvelle liste COMPLÈTE des produits (remplace l\'ancienne).',
                            'items' => [
                                'type' => 'OBJECT',
                                'properties' => [
                                    'reference' => [ 'type' => 'STRING', 'description' => 'Référence du produit.' ],
                                    'quantity' => [ 'type' => 'NUMBER', 'description' => 'Quantité.' ],
                                ],
                                'required' => [ 'reference', 'quantity' ],
                            ],
                        ],
                    ],
                ],
            ];
        }

        return $tools;
    }

    /**
     * @param  array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function call( string $name, array $args, ?int $messageId = null ): array
    {
        return match ( $name ) {
            'search_products' => $this->searchProducts( (string) ( $args[ 'query' ] ?? '' ), $args[ 'category' ] ?? null, isset( $args[ 'max_price' ] ) ? (float) $args[ 'max_price' ] : null, $messageId ),
            'get_product_details' => $this->productDetails( (string) ( $args[ 'reference' ] ?? '' ), $messageId ),
            'search_knowledge' => $this->searchKnowledge( (string) ( $args[ 'query' ] ?? '' ), $messageId ),
            'create_order_request' => $this->createOrderRequest( $args, $messageId ),
            'update_order_request' => $this->updateOrderRequest( $args ),
            'handoff_to_human' => $this->handoff( (string) ( $args[ 'reason' ] ?? '' ), $messageId ),
            'report_unanswered' => $this->reportUnanswered( (string) ( $args[ 'question' ] ?? '' ), $messageId ),
            default => [ 'error' => 'Outil inconnu.' ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function searchProducts( string $query, ?string $category = null, ?float $maxPrice = null, ?int $messageId = null ): array
    {
        $products = $this->findProducts( $query, $category, $maxPrice );
        $rows = $products->map( fn( Product $product ) => $this->describe( $product ) )->values();

        $this->surface( $rows->take( 4 ) );
        $this->record( ChatDemand::TYPE_PRODUCT_SEARCH, $query, $products->first()?->id, $rows->count(), $messageId );

        return [
            'count' => $rows->count(),
            'products' => $rows->toArray(),
            'note' => $rows->isEmpty() ? 'Aucun produit trouvé : propose une alternative proche, ou un transfert vers un conseiller.' : null,
        ];
    }

    /**
     * @return Collection<int, Product>
     */
    /**
     * Search words of a customer sentence ("Bonjour, vous avez des gants
     * nitrile ?" → "gants nitrile").
     */
    public function keywords( string $text ): string
    {
        $kept = $this->terms( $text );

        return collect( preg_split( '/[\s\'’]+/u', $text ) )
            ->map( fn( $word ) => trim( $word, " \t\n\r\0\x0B.,;:!?()\"'-" ) )
            ->filter( fn( $word ) => $kept->contains( Str::lower( Str::ascii( $word ) ) ) )
            ->unique( fn( $word ) => Str::lower( Str::ascii( $word ) ) )
            ->implode( ' ' );
    }

    /**
     * @return Collection<int, string>
     */
    protected function terms( string $text ): Collection
    {
        $stopWords = [
            'de', 'du', 'des', 'le', 'la', 'les', 'un', 'une', 'pour', 'avec', 'et', 'en', 'je', 'j', 'veux', 'voudrais', 'cherche',
            'besoin', 'avez', 'vous', 'il', 'y', 'a', 'est', 'ce', 'que', 'qui', 'quoi', 'on', 'au', 'aux', 'mon', 'ma', 'mes',
            'bonjour', 'bonsoir', 'salut', 'svp', 'stp', 'merci', 'please', 'hello', 'hey', 'hi', 'coucou', 'salam', 'slt', 'bjr', 'cc',
            'ok', 'oui', 'non', 'do', 'you', 'have', 'the', 'is', 'any', 'ca', 'va', 'comment',
            'auriez', 'disponible', 'dispo', 'possible', 'prix', 'combien', 'quel', 'quelle', 'quels', 'quelles',
        ];

        return collect( preg_split( '/[\s\'’]+/u', Str::lower( Str::ascii( $text ) ) ) )
            ->map( fn( $term ) => trim( $term, " \t\n\r\0\x0B.,;:!?()\"'-" ) )
            ->filter( fn( $term ) => mb_strlen( $term ) >= 2 && ! in_array( $term, $stopWords ) )
            ->unique()
            ->take( 6 )
            ->values();
    }

    public function findProducts( string $query, ?string $category = null, ?float $maxPrice = null, int $limit = 8 ): Collection
    {
        $terms = $this->terms( $query );

        $base = Product::query()
            ->with( [ 'unit_quantities.unit', 'category', 'brand', 'galleries' ] )
            ->excludeVariations()
            ->where( 'status', 'available' );

        if ( $category ) {
            $categoryIds = ProductCategory::where( 'name', 'like', '%' . $category . '%' )->pluck( 'id' );

            if ( $categoryIds->isNotEmpty() ) {
                $base->whereIn( 'category_id', $categoryIds );
            }
        }

        $candidates = ( clone $base )->where( function ( Builder $builder ) use ( $terms, $query ) {
            $builder->where( 'sku', $query )->orWhere( 'barcode', $query );

            foreach ( $terms as $term ) {
                $builder->orWhere( 'name', 'like', '%' . $term . '%' )
                    ->orWhere( 'sku', 'like', '%' . $term . '%' )
                    ->orWhere( 'description', 'like', '%' . $term . '%' )
                    ->orWhereHas( 'brand', fn( Builder $brand ) => $brand->where( 'name', 'like', '%' . $term . '%' ) )
                    ->orWhereHas( 'category', fn( Builder $categoryQuery ) => $categoryQuery->where( 'name', 'like', '%' . $term . '%' ) );
            }
        } )->limit( 60 )->get();

        return $candidates
            ->filter( fn( Product $product ) => $maxPrice === null || (float) ( $product->unit_quantities->first()->sale_price ?? 0 ) <= $maxPrice )
            ->sortByDesc( function ( Product $product ) use ( $terms, $query ) {
                $haystack = Str::lower( Str::ascii( $product->name . ' ' . ( $product->brand->name ?? '' ) . ' ' . ( $product->category->name ?? '' ) . ' ' . $product->sku ) );
                $score = $terms->sum( fn( $term ) => str_contains( $haystack, $term ) ? ( str_contains( Str::lower( Str::ascii( $product->name ) ), $term ) ? 3 : 1 ) : 0 );

                return $score + ( strcasecmp( $product->sku, $query ) === 0 ? 10 : 0 );
            } )
            ->take( $limit )
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function describe( Product $product, bool $details = false ): array
    {
        $unitQuantity = $product->unit_quantities->first();
        $quantity = (float) ( $unitQuantity->quantity ?? 0 );
        $threshold = $unitQuantity ? $this->stock->threshold( $unitQuantity ) : 0;
        $status = $product->stock_management === Product::STOCK_MANAGEMENT_ENABLED ? $this->stock->statusFor( $quantity, $threshold ) : 'ok';
        $availability = match ( $status ) {
            'out' => 'Rupture de stock',
            'critical', 'low' => 'Stock limité',
            default => 'En stock',
        };

        $row = [
            'reference' => $product->sku,
            'name' => $product->name,
            'brand' => $product->brand->name ?? null,
            'category' => $product->category->name ?? null,
            'unit' => $unitQuantity->unit->name ?? null,
            'availability' => $availability,
        ];

        if ( $this->settings->get( 'show_prices' ) ) {
            $row[ 'price_da' ] = (float) ( $unitQuantity->sale_price ?? 0 );
        }

        if ( $this->settings->get( 'show_stock' ) && $product->stock_management === Product::STOCK_MANAGEMENT_ENABLED ) {
            $row[ 'quantity_available' ] = max( 0, $quantity );
        }

        if ( $details ) {
            $row[ 'description' ] = Str::limit( strip_tags( (string) $product->description ), 600 );
            $row[ 'units' ] = $product->unit_quantities->map( fn( $uq ) => [
                'unit' => $uq->unit->name ?? '',
                'price_da' => $this->settings->get( 'show_prices' ) ? (float) $uq->sale_price : null,
            ] )->values()->toArray();
        }

        $featured = $product->relationLoaded( 'galleries' ) ? $product->galleries->firstWhere( 'featured', 1 ) : null;
        $row[ '_card' ] = [
            'id' => $product->id,
            'reference' => $product->sku,
            'name' => $product->name,
            'brand' => $product->brand->name ?? null,
            'price' => $this->settings->get( 'show_prices' ) ? (float) ( $unitQuantity->sale_price ?? 0 ) : null,
            'unit' => $unitQuantity->unit->name ?? null,
            'availability' => $availability,
            'status' => $status,
            'image' => $featured->url ?? ( $unitQuantity->preview_url ?? null ) ?: null,
            'url' => $this->productUrl( $product ),
        ];

        return $row;
    }

    /**
     * Link to the product page of the online shop, from the configured
     * template ({sku}, {slug}), when the product is published there.
     */
    public function productUrl( Product $product ): ?string
    {
        $template = trim( (string) $this->settings->get( 'product_url_template' ) );

        if ( $template === '' || ( str_contains( $template, '{sku}' ) && ! $product->hd_web_sku ) ) {
            return null;
        }

        return strtr( $template, [
            '{sku}' => rawurlencode( (string) $product->hd_web_sku ),
            '{slug}' => Str::slug( (string) $product->name ),
        ] );
    }

    /**
     * @return array<string, mixed>
     */
    public function productDetails( string $reference, ?int $messageId = null ): array
    {
        $product = Product::with( [ 'unit_quantities.unit', 'category', 'brand', 'galleries' ] )
            ->where( fn( $query ) => $query->where( 'sku', $reference )->orWhere( 'barcode', $reference )->orWhere( 'hd_web_sku', $reference ) )
            ->first();

        if ( ! $product ) {
            return [ 'found' => false, 'note' => 'Référence inconnue : utilise search_products.' ];
        }

        $row = $this->describe( $product, true );
        $this->surface( collect( [ $row ] ) );
        $this->record( ChatDemand::TYPE_PRODUCT_VIEW, $product->name, $product->id, 1, $messageId );

        return [ 'found' => true, 'product' => $row ];
    }

    /**
     * @return array<string, mixed>
     */
    public function searchKnowledge( string $query, ?int $messageId = null ): array
    {
        $articles = $this->findArticles( $query );

        if ( $articles->isNotEmpty() ) {
            KbArticle::whereIn( 'id', $articles->pluck( 'id' ) )->increment( 'usage_count' );
        }

        $this->record( ChatDemand::TYPE_KNOWLEDGE, $query, null, $articles->count(), $messageId );

        return [
            'count' => $articles->count(),
            'articles' => $articles->map( fn( KbArticle $article ) => [
                'title' => $article->title,
                'content' => Str::limit( $article->content, 1500 ),
            ] )->values()->toArray(),
        ];
    }

    /**
     * @return Collection<int, KbArticle>
     */
    public function findArticles( string $query, int $limit = 3 ): Collection
    {
        $query = trim( $query );

        if ( $query === '' ) {
            return collect();
        }

        if ( DB::getDriverName() === 'mysql' ) {
            $fulltext = KbArticle::where( 'is_active', true )
                ->whereRaw( 'MATCH(title, content, tags) AGAINST (? IN NATURAL LANGUAGE MODE)', [ $query ] )
                ->orderByRaw( 'MATCH(title, content, tags) AGAINST (? IN NATURAL LANGUAGE MODE) DESC', [ $query ] )
                ->limit( $limit )
                ->get();

            if ( $fulltext->isNotEmpty() ) {
                return $fulltext;
            }
        }

        $terms = collect( preg_split( '/\s+/', Str::lower( $query ) ) )->filter( fn( $term ) => mb_strlen( $term ) >= 4 )->take( 6 );

        if ( $terms->isEmpty() ) {
            return collect();
        }

        return KbArticle::where( 'is_active', true )
            ->where( function ( Builder $builder ) use ( $terms ) {
                foreach ( $terms as $term ) {
                    $builder->orWhere( 'title', 'like', '%' . $term . '%' )
                        ->orWhere( 'tags', 'like', '%' . $term . '%' )
                        ->orWhere( 'content', 'like', '%' . $term . '%' );
                }
            } )
            ->limit( $limit )
            ->get();
    }

    /**
     * A phone number in local Algerian form (0XXXXXXXXX), whatever way it was written (+213, spaces, dots,
     * Arabic-Indic digits).
     */
    public static function localPhone( string $text ): string
    {
        $text = strtr( $text, [ '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ] );
        $digits = preg_replace( '/\D/', '', $text );

        if ( str_starts_with( $digits, '00213' ) ) {
            return '0' . substr( $digits, 5 );
        }

        if ( str_starts_with( $digits, '213' ) && strlen( $digits ) >= 11 ) {
            return '0' . substr( $digits, 3 );
        }

        return $digits;
    }

    /**
     * A real-looking Algerian number: mobile 05/06/07 + 8 digits or landline, not 0555555555 or 0123456789.
     */
    public static function isPlausiblePhone( string $local ): bool
    {
        if ( preg_match( '/^0[5-7]\d{8}$/', $local ) !== 1 && preg_match( '/^0[1-4]\d{7,8}$/', $local ) !== 1 ) {
            return false;
        }

        if ( preg_match( '/^(\d)\1+$/', substr( $local, 2 ) ) === 1 ) {
            return false;
        }

        return ! str_contains( '0123456789012', substr( $local, 1 ) ) && ! str_contains( '9876543210987', substr( $local, 1 ) );
    }

    /**
     * Phone numbers the customer wrote (local form).
     *
     * @param  array<int, string> $messages
     * @return array<int, string>
     */
    public static function phonesWritten( array $messages ): array
    {
        $found = [];

        foreach ( $messages as $message ) {
            $message = strtr( $message, [ '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ] );
            preg_match_all( '/(?:\+|00)?\d[\d\s.\-()\/]{6,22}\d/', $message, $matches );

            foreach ( $matches[ 0 ] as $match ) {
                $local = self::localPhone( $match );

                if ( strlen( $local ) >= 9 ) {
                    $found[] = $local;
                }
            }
        }

        return array_values( array_unique( $found ) );
    }

    /**
     * True when one word (3+ letters) of the value appears in what the customer wrote.
     *
     * @param array<int, string> $messages
     */
    public static function writtenByCustomer( string $value, array $messages ): bool
    {
        $fold = fn( string $text ) => mb_strtolower( Str::ascii( $text ) );
        $words = array_filter(
            preg_split( '/[^\p{L}\p{N}]+/u', $fold( $value ) ) ?: [],
            fn( $word ) => mb_strlen( $word ) >= 3 && ! in_array( $word, [ 'docteur', 'cabinet', 'clinique', 'rue', 'cite', 'wilaya' ], true )
        );

        if ( empty( $words ) ) {
            return true;
        }

        $written = $fold( implode( ' ', $messages ) );

        foreach ( $words as $word ) {
            if ( str_contains( $written, $word ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The order details must come from the customer, never from the model (same rules as the assistant
     * hosted with the shop). Returns what to ask for, or null.
     *
     * @param array<string, mixed> $args
     */
    public function customerDetailsError( array $args, bool $creating ): ?string
    {
        $written = ChatMessage::where( 'conversation_id', $this->conversation->id )
            ->where( 'role', ChatMessage::ROLE_USER )
            ->pluck( 'content' )
            ->map( fn( $text ) => (string) $text )
            ->toArray();
        $arabicScript = collect( $written )->contains( fn( $text ) => preg_match( '/\p{Arabic}/u', $text ) === 1 );
        $phoneArg = trim( (string) ( $args[ 'phone' ] ?? '' ) );

        if ( $creating || $phoneArg !== '' ) {
            $phone = self::localPhone( $phoneArg );
            $known = self::phonesWritten( $written );

            if ( $this->conversation->contact_phone ) {
                $known[] = self::localPhone( (string) $this->conversation->contact_phone );
            }

            if ( $phone === '' ) {
                return 'Le client n\'a pas encore donné son numéro de téléphone : demande-le-lui avant d\'enregistrer la commande. N\'invente jamais de numéro.';
            }

            if ( ! in_array( $phone, $known, true ) ) {
                return 'Ce numéro n\'a pas été écrit par le client dans cette conversation : demande-lui son numéro de téléphone. N\'invente jamais de numéro et ne prétends pas le connaître.';
            }

            if ( ! self::isPlausiblePhone( $phone ) ) {
                return 'Le numéro donné ne ressemble pas à un numéro algérien valide (ex. 05 55 12 34 56) : redemande-le au client.';
            }
        }

        $name = trim( (string) ( $args[ 'customer_name' ] ?? '' ) );

        if ( $creating && $name === '' ) {
            return 'Demande au client son nom (ou celui du cabinet) avant d\'enregistrer la commande.';
        }

        if ( $name !== '' && ! $arabicScript && $this->conversation->contact_name !== $name && ! self::writtenByCustomer( $name, $written ) ) {
            return 'Ce nom n\'a pas été donné par le client dans la conversation : demande-lui son nom. N\'invente jamais d\'information.';
        }

        $address = trim( (string) ( $args[ 'address' ] ?? '' ) );

        if ( $creating && ( $address === '' || trim( (string) ( $args[ 'wilaya' ] ?? '' ) ) === '' ) ) {
            return 'Demande au client sa wilaya et son adresse de livraison avant d\'enregistrer la commande.';
        }

        if ( $address !== '' && ! $arabicScript && ! self::writtenByCustomer( $address, $written ) ) {
            return 'Cette adresse n\'a pas été donnée par le client : demande-lui son adresse de livraison. N\'invente jamais d\'information.';
        }

        return null;
    }

    /**
     * @param  array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function createOrderRequest( array $args, ?int $messageId = null ): array
    {
        if ( ! $this->conversation ) {
            return [ 'created' => false, 'error' => 'Conversation inconnue.' ];
        }

        $open = $this->openOrderRequest();

        if ( $open && empty( $args[ 'new_order' ] ) ) {
            return [
                'created' => false,
                'existing_number' => $open->number,
                'note' => 'Une demande en attente existe déjà dans cette conversation : utilise update_order_request pour la compléter ou la corriger. Ne crée une nouvelle demande (new_order=true) que si le client veut explicitement une commande séparée.',
            ];
        }

        [ $lines, $missing ] = $this->orderLines( (array) ( $args[ 'items' ] ?? [] ) );

        if ( empty( $lines ) ) {
            return [ 'created' => false, 'error' => 'Aucun produit valide. Vérifie les références avec search_products.', 'unknown_references' => $missing ];
        }

        if ( $error = $this->customerDetailsError( $args, true ) ) {
            return [ 'created' => false, 'error' => $error ];
        }

        $phone = self::localPhone( (string) ( $args[ 'phone' ] ?? '' ) );

        $subtotal = round( collect( $lines )->sum( 'line_total' ), 2 );
        $source = $this->conversation->channel === ChatConversation::CHANNEL_WHATSAPP ? WebOrder::SOURCE_WHATSAPP : WebOrder::SOURCE_ASSISTANT;

        $order = WebOrder::create( [
            'number' => 'AI-' . ns()->date->format( 'ymd' ) . '-' . strtoupper( Str::random( 5 ) ),
            'source' => $source,
            'status' => WebOrder::STATUS_PENDING,
            'customer_name' => Str::limit( trim( (string) ( $args[ 'customer_name' ] ?? '' ) ) ?: 'Client', 190, '' ),
            'phone' => $phone,
            'country' => 'DZ',
            'wilaya' => Str::limit( (string) ( $args[ 'wilaya' ] ?? '' ), 100, '' ),
            'address' => Str::limit( (string) ( $args[ 'address' ] ?? '' ), 250, '' ),
            'notes' => Str::limit( (string) ( $args[ 'notes' ] ?? '' ), 1000, '' ) ?: null,
            'payment_method' => 'cod',
            'subtotal' => $subtotal,
            'shipping_fee' => 0,
            'total' => $subtotal,
            'items' => $lines,
            'events' => [ [ 'status' => 'pending', 'note' => 'Demande créée par l\'assistant', 'createdAt' => now()->toDateTimeString() ] ],
            'conversation_id' => $this->conversation->id,
            'placed_at' => now(),
        ] );

        $this->conversation->needs_attention = true;
        $this->conversation->contact_name = $this->conversation->contact_name ?: $order->customer_name;
        $this->conversation->contact_phone = $this->conversation->contact_phone ?: $phone;
        $this->conversation->save();

        $this->record( ChatDemand::TYPE_ORDER_REQUEST, $order->number, null, count( $lines ), $messageId );

        $this->logger->log( 'created', 'assistant', sprintf( __( 'Demande de commande %s créée par l\'assistant pour %s (%s)' ), $order->number, $order->customer_name, ns()->currency->define( $subtotal )->format() ), $order, $order->number );

        return [
            'created' => true,
            'number' => $order->number,
            'total_da' => $subtotal,
            'unknown_references' => $missing,
            'next_step' => 'Annonce le numéro au client et précise qu\'un conseiller le rappelle pour confirmer la livraison et les frais de port.',
        ];
    }

    /**
     * @param  array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function updateOrderRequest( array $args ): array
    {
        if ( ! $this->conversation ) {
            return [ 'updated' => false, 'error' => 'Conversation inconnue.' ];
        }

        $order = ! empty( $args[ 'number' ] )
            ? WebOrder::where( 'conversation_id', $this->conversation->id )->where( 'number', strtoupper( trim( (string) $args[ 'number' ] ) ) )->first()
            : $this->openOrderRequest();

        if ( ! $order ) {
            return [ 'updated' => false, 'error' => 'Aucune demande de cette conversation à modifier : utilise create_order_request.' ];
        }

        if ( $order->status !== WebOrder::STATUS_PENDING ) {
            return [ 'updated' => false, 'error' => 'Cette demande est déjà prise en charge par l\'équipe : propose de transférer à un conseiller (handoff_to_human).' ];
        }

        $changes = [];

        if ( $error = $this->customerDetailsError( $args, false ) ) {
            return [ 'updated' => false, 'error' => $error ];
        }

        if ( isset( $args[ 'phone' ] ) && trim( (string) $args[ 'phone' ] ) !== '' ) {
            $order->phone = self::localPhone( (string) $args[ 'phone' ] );
            $changes[] = 'téléphone';
        }

        foreach ( [ 'customer_name' => [ 190, 'nom' ], 'wilaya' => [ 100, 'wilaya' ], 'address' => [ 250, 'adresse' ], 'notes' => [ 1000, 'notes' ] ] as $field => [ $limit, $label ] ) {
            if ( isset( $args[ $field ] ) && trim( (string) $args[ $field ] ) !== '' ) {
                $order->{$field} = Str::limit( trim( (string) $args[ $field ] ), $limit, '' );
                $changes[] = $label;
            }
        }

        $missing = [];

        if ( ! empty( $args[ 'items' ] ) ) {
            [ $lines, $missing ] = $this->orderLines( (array) $args[ 'items' ] );

            if ( empty( $lines ) ) {
                return [ 'updated' => false, 'error' => 'Aucun produit valide. Vérifie les références avec search_products.', 'unknown_references' => $missing ];
            }

            $order->items = $lines;
            $order->subtotal = round( collect( $lines )->sum( 'line_total' ), 2 );
            $order->total = $order->subtotal + (float) $order->shipping_fee;
            $changes[] = 'produits';
        }

        if ( empty( $changes ) ) {
            return [ 'updated' => false, 'error' => 'Aucune modification fournie.' ];
        }

        $order->events = array_merge( $order->events ?? [], [ [ 'status' => 'pending', 'note' => 'Modifiée par l\'assistant : ' . implode( ', ', $changes ), 'createdAt' => now()->toDateTimeString() ] ] );
        $order->seen_at = null;
        $order->save();

        $this->conversation->forceFill( [ 'needs_attention' => true ] )->save();

        return [
            'updated' => true,
            'number' => $order->number,
            'changes' => $changes,
            'total_da' => (float) $order->subtotal,
            'unknown_references' => $missing,
        ];
    }

    /**
     * Pending order request of the current conversation (to avoid duplicates).
     */
    protected function openOrderRequest(): ?WebOrder
    {
        return WebOrder::where( 'conversation_id', $this->conversation->id )
            ->where( 'status', WebOrder::STATUS_PENDING )
            ->whereIn( 'source', [ WebOrder::SOURCE_ASSISTANT, WebOrder::SOURCE_WHATSAPP ] )
            ->orderByDesc( 'id' )
            ->first();
    }

    /**
     * @param  array<int, mixed>                                                    $items
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>}
     */
    protected function orderLines( array $items ): array
    {
        $lines = [];
        $missing = [];

        foreach ( $items as $item ) {
            $reference = (string) ( $item[ 'reference' ] ?? '' );
            $quantity = max( 0, (float) ( $item[ 'quantity' ] ?? 0 ) );
            $product = Product::with( 'unit_quantities' )->where( fn( $query ) => $query->where( 'sku', $reference )->orWhere( 'hd_web_sku', $reference ) )->first();

            if ( ! $product || $quantity <= 0 ) {
                $missing[] = $reference;

                continue;
            }

            $price = (float) ( $product->unit_quantities->first()->sale_price ?? 0 );
            $lines[] = [
                'sku' => $product->hd_web_sku ?: $product->sku,
                'name' => $product->name,
                'image' => null,
                'unit_price' => $price,
                'quantity' => $quantity,
                'line_total' => round( $price * $quantity, 2 ),
            ];
        }

        return [ $lines, $missing ];
    }

    /**
     * @return array<string, mixed>
     */
    public function handoff( string $reason, ?int $messageId = null ): array
    {
        if ( $this->conversation && $this->conversation->channel !== ChatConversation::CHANNEL_TEST ) {
            $this->conversation->status = ChatConversation::STATUS_HUMAN;
            $this->conversation->needs_attention = true;
            $this->conversation->meta = array_merge( $this->conversation->meta ?? [], [ 'handoff_reason' => Str::limit( $reason, 300 ) ] );
            $this->conversation->save();
        }

        $this->record( ChatDemand::TYPE_HANDOFF, Str::limit( $reason, 190, '' ), null, 0, $messageId );

        return [ 'transferred' => true, 'say' => $this->settings->get( 'handoff_message' ) ];
    }

    /**
     * @return array<string, mixed>
     */
    public function reportUnanswered( string $question, ?int $messageId = null ): array
    {
        $this->record( ChatDemand::TYPE_UNANSWERED, Str::limit( $question, 190, '' ), null, 0, $messageId );

        return [ 'recorded' => true ];
    }

    /**
     * @param Collection<int, array<string, mixed>> $rows
     */
    protected function surface( Collection $rows ): void
    {
        foreach ( $rows as $row ) {
            $card = $row[ '_card' ] ?? null;

            if ( $card && ! collect( $this->surfaced )->contains( 'id', $card[ 'id' ] ) ) {
                $this->surfaced[] = $card;
            }
        }

        $this->surfaced = array_slice( $this->surfaced, 0, 6 );
    }

    protected function record( string $type, ?string $query, ?int $productId, int $results, ?int $messageId ): void
    {
        if ( ! $this->conversation ) {
            return;
        }

        ChatDemand::create( [
            'conversation_id' => $this->conversation->id,
            'message_id' => $messageId,
            'channel' => $this->conversation->channel,
            'type' => $type,
            'query' => $query ? Str::limit( trim( $query ), 190, '' ) : null,
            'product_id' => $productId,
            'results_count' => $results,
            'created_at' => now(),
        ] );
    }

    /**
     * Results sent back to the model: internal card data is removed.
     *
     * @param  array<string, mixed> $result
     * @return array<string, mixed>
     */
    public static function forModel( array $result ): array
    {
        $strip = function ( $value ) use ( &$strip ) {
            if ( ! is_array( $value ) ) {
                return $value;
            }

            unset( $value[ '_card' ] );

            return array_map( $strip, $value );
        };

        return $strip( $result );
    }
}
