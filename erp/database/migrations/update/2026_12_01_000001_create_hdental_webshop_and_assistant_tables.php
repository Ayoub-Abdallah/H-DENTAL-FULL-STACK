<?php

use App\Classes\Schema;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * H Dental Products — online shop link (web orders, product matching)
 * and the AI assistant (conversations, messages, knowledge base, demand analytics).
 */
return new class extends Migration
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    private function permissions(): array
    {
        return [
            'hdental.read.web-orders' => [ 'Consulter les commandes web', 'Permet de consulter les commandes de la boutique en ligne.' ],
            'hdental.manage.web-orders' => [ 'Traiter les commandes web', 'Permet de confirmer, facturer et mettre à jour les commandes web.' ],
            'hdental.manage.webshop' => [ 'Configurer la boutique en ligne', 'Permet de configurer la connexion et la correspondance des produits.' ],
            'hdental.read.assistant' => [ 'Consulter l\'assistant IA', 'Permet de consulter les conversations et les statistiques de l\'assistant.' ],
            'hdental.reply.assistant' => [ 'Répondre aux conversations', 'Permet de reprendre une conversation et de répondre aux clients.' ],
            'hdental.manage.assistant' => [ 'Configurer l\'assistant IA', 'Permet de configurer l\'assistant, sa base de connaissances et WhatsApp.' ],
        ];
    }

    public function up(): void
    {
        Schema::createIfMissing( 'hdental_web_orders', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'number' )->unique();
            $table->unsignedBigInteger( 'web_id' )->nullable();
            $table->string( 'source', 20 )->default( 'web' )->index();
            $table->string( 'status', 20 )->default( 'pending' )->index();
            $table->string( 'customer_name' );
            $table->string( 'email' )->nullable();
            $table->string( 'phone', 40 )->nullable()->index();
            $table->string( 'company' )->nullable();
            $table->string( 'country', 4 )->default( 'DZ' );
            $table->string( 'wilaya' )->nullable();
            $table->string( 'commune' )->nullable();
            $table->string( 'address' )->nullable();
            $table->text( 'notes' )->nullable();
            $table->string( 'payment_method', 30 )->nullable();
            $table->string( 'locale', 4 )->default( 'fr' );
            $table->decimal( 'subtotal', 18, 5 )->default( 0 );
            $table->decimal( 'shipping_fee', 18, 5 )->default( 0 );
            $table->decimal( 'total', 18, 5 )->default( 0 );
            $table->json( 'items' )->nullable();
            $table->json( 'events' )->nullable();
            $table->unsignedBigInteger( 'customer_id' )->nullable();
            $table->unsignedBigInteger( 'order_id' )->nullable()->index();
            $table->unsignedBigInteger( 'conversation_id' )->nullable();
            $table->timestamp( 'placed_at' )->nullable()->index();
            $table->timestamp( 'web_updated_at' )->nullable();
            $table->timestamp( 'seen_at' )->nullable();
            $table->text( 'push_error' )->nullable();
            $table->timestamps();
        } );

        if ( Schema::hasTable( 'nexopos_products' ) && ! Schema::hasColumn( 'nexopos_products', 'hd_web_sku' ) ) {
            Schema::table( 'nexopos_products', function ( Blueprint $table ) {
                $table->string( 'hd_web_sku' )->nullable()->index();
            } );
        }

        Schema::createIfMissing( 'hdental_kb_articles', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'title' );
            $table->text( 'content' );
            $table->string( 'category', 60 )->nullable();
            $table->string( 'tags' )->nullable();
            $table->boolean( 'is_active' )->default( true );
            $table->unsignedInteger( 'usage_count' )->default( 0 );
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_chat_conversations', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'token', 64 )->unique();
            $table->string( 'channel', 20 )->index();
            $table->string( 'contact_id' )->nullable()->index();
            $table->string( 'contact_name' )->nullable();
            $table->string( 'contact_phone', 40 )->nullable();
            $table->unsignedBigInteger( 'customer_id' )->nullable();
            $table->string( 'status', 20 )->default( 'bot' )->index();
            $table->boolean( 'needs_attention' )->default( false )->index();
            $table->string( 'language', 8 )->nullable();
            $table->unsignedInteger( 'messages_count' )->default( 0 );
            $table->string( 'last_message' )->nullable();
            $table->timestamp( 'last_message_at' )->nullable()->index();
            $table->timestamp( 'last_customer_message_at' )->nullable();
            $table->string( 'page_url' )->nullable();
            $table->string( 'ip_address', 64 )->nullable();
            $table->unsignedBigInteger( 'assigned_to' )->nullable();
            $table->json( 'meta' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_chat_messages', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'conversation_id' )->index();
            $table->string( 'role', 20 );
            $table->text( 'content' )->nullable();
            $table->json( 'parts' )->nullable();
            $table->json( 'products' )->nullable();
            $table->unsignedInteger( 'tokens_in' )->default( 0 );
            $table->unsignedInteger( 'tokens_out' )->default( 0 );
            $table->unsignedInteger( 'latency_ms' )->default( 0 );
            $table->string( 'external_id' )->nullable()->index();
            $table->string( 'delivery_status', 20 )->nullable();
            $table->text( 'error' )->nullable();
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_chat_demands', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'conversation_id' )->index();
            $table->unsignedBigInteger( 'message_id' )->nullable();
            $table->string( 'channel', 20 )->nullable();
            $table->string( 'type', 30 )->index();
            $table->string( 'query' )->nullable();
            $table->unsignedBigInteger( 'product_id' )->nullable()->index();
            $table->unsignedInteger( 'results_count' )->default( 0 );
            $table->timestamp( 'created_at' )->nullable()->index();
        } );

        if ( DB::getDriverName() === 'mysql' ) {
            $articles = DB::getTablePrefix() . 'hdental_kb_articles';
            $exists = collect( DB::select( "SHOW INDEX FROM `{$articles}` WHERE Key_name = 'hdental_kb_fulltext'" ) )->isNotEmpty();

            if ( ! $exists ) {
                DB::statement( "ALTER TABLE `{$articles}` ADD FULLTEXT hdental_kb_fulltext (title, content, tags)" );
            }
        }

        foreach ( $this->permissions() as $namespace => [ $name, $description ] ) {
            $permission = Permission::firstOrNew( [ 'namespace' => $namespace ] );

            if ( ! $permission->exists && Permission::where( 'name', $name )->exists() ) {
                $name = $name . ' (H Dental)';
            }

            $permission->name = $permission->exists ? $permission->name : $name;
            $permission->namespace = $namespace;
            $permission->description = $description;
            $permission->save();
        }

        foreach ( [ Role::ADMIN, Role::STOREADMIN ] as $roleNamespace ) {
            Role::namespace( $roleNamespace )?->addPermissions( array_keys( $this->permissions() ) );
        }

        Role::namespace( Role::STORECASHIER )?->addPermissions( [
            'hdental.read.web-orders',
            'hdental.manage.web-orders',
            'hdental.read.assistant',
            'hdental.reply.assistant',
        ] );
    }

    public function down(): void
    {
        foreach ( [ 'hdental_chat_demands', 'hdental_chat_messages', 'hdental_chat_conversations', 'hdental_kb_articles', 'hdental_web_orders' ] as $table ) {
            Schema::dropIfExists( $table );
        }

        foreach ( array_keys( $this->permissions() ) as $namespace ) {
            Permission::namespace( $namespace )?->delete();
        }
    }
};
