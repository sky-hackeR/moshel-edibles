<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateIdempotencyKeysTable extends Migration
{
    public function up()
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 100);
            $table->string('key', 191);
            $table->string('request_hash', 64);
            $table->string('status', 20)->default('processing');
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->json('response')->nullable();
            $table->timestamps();
            $table->unique(['scope', 'key']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('idempotency_keys');
    }
}
