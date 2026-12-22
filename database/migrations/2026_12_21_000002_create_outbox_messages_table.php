<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOutboxMessagesTable extends Migration
{
    public function up()
    {
        Schema::create('outbox_messages', function (Blueprint $table) {
            $table->id();
            $table->string('deduplication_key', 191)->unique();
            $table->string('type', 100);
            $table->json('payload');
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('outbox_messages');
    }
}
