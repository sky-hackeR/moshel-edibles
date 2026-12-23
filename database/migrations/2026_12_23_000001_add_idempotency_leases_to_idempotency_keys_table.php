<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIdempotencyLeasesToIdempotencyKeysTable extends Migration
{
    public function up()
    {
        Schema::table('idempotency_keys', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('status');
            $table->uuid('lease_token')->nullable()->after('expires_at');
            $table->index(['status', 'expires_at']);
        });
    }

    public function down()
    {
        Schema::table('idempotency_keys', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn(['expires_at', 'lease_token']);
        });
    }
}
