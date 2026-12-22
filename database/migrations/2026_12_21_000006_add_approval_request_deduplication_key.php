<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddApprovalRequestDeduplicationKey extends Migration
{
    public function up()
    {
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->string('dedupe_key', 150)->nullable()->after('action');
        });

        DB::table('approval_requests')->orderBy('id')->get()->each(function ($approval) {
            DB::table('approval_requests')
                ->where('id', $approval->id)
                ->update(['dedupe_key' => 'legacy-' . $approval->id]);
        });

        Schema::table('approval_requests', function (Blueprint $table) {
            $table->unique(['action', 'status', 'dedupe_key'], 'approval_action_status_dedupe_unique');
        });
    }

    public function down()
    {
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->dropUnique('approval_action_status_dedupe_unique');
            $table->dropColumn('dedupe_key');
        });
    }
}
