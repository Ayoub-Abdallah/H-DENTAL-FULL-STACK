<?php

use App\Classes\Schema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * H Dental Products — the assistant runs with the online shop: conversations, messages
 * and demands are mirrored in the POS inbox. remote_id is the id on the shop.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ( [ 'hdental_chat_messages', 'hdental_chat_demands' ] as $table ) {
            if ( Schema::hasTable( $table ) && ! Schema::hasColumn( $table, 'remote_id' ) ) {
                Schema::table( $table, function ( Blueprint $blueprint ) {
                    $blueprint->unsignedBigInteger( 'remote_id' )->nullable()->unique();
                } );
            }
        }

        if ( Schema::hasTable( 'hdental_chat_messages' ) && ! Schema::hasColumn( 'hdental_chat_messages', 'author_name' ) ) {
            Schema::table( 'hdental_chat_messages', function ( Blueprint $blueprint ) {
                $blueprint->string( 'author_name' )->nullable();
            } );
        }
    }

    public function down(): void
    {
        foreach ( [ 'hdental_chat_messages', 'hdental_chat_demands' ] as $table ) {
            if ( Schema::hasColumn( $table, 'remote_id' ) ) {
                Schema::table( $table, fn( Blueprint $blueprint ) => $blueprint->dropColumn( 'remote_id' ) );
            }
        }

        if ( Schema::hasColumn( 'hdental_chat_messages', 'author_name' ) ) {
            Schema::table( 'hdental_chat_messages', fn( Blueprint $blueprint ) => $blueprint->dropColumn( 'author_name' ) );
        }
    }
};
