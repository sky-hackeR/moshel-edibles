<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddStaffActorToOpeningStock extends Migration
{
    public function up()
    {
        Schema::table('opening_stocks', function (Blueprint $table) {
            $table->foreignId('staff_id')->nullable()->after('admin_id')->constrained('staff')->nullOnDelete();
        });

        Schema::table('stock_ins', function (Blueprint $table) {
            $table->foreignId('staff_id')->nullable()->after('created_by')->constrained('staff')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::table('opening_stocks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('staff_id');
        });

        Schema::table('stock_ins', function (Blueprint $table) {
            $table->dropConstrainedForeignId('staff_id');
        });
    }
}
