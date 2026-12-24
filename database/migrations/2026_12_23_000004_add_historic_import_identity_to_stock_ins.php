<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_ins', function (Blueprint $table) {
            $table->string('source_document_reference', 120)->nullable()->after('reference');
            $table->char('source_document_key', 64)->nullable()->after('source_document_reference');
            $table->unique('source_document_key');
        });
    }

    public function down(): void
    {
        Schema::table('stock_ins', function (Blueprint $table) {
            $table->dropUnique(['source_document_key']);
            $table->dropColumn(['source_document_reference', 'source_document_key']);
        });
    }
};
