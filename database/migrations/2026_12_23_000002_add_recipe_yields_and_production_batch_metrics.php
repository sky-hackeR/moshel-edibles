<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            // Existing formulas are deliberately left null. An owner must review
            // their intended output before they can be used in production.
            $table->decimal('standard_yield_quantity', 15, 3)->nullable()->after('product_id');
            $table->timestamp('yield_confirmed_at')->nullable()->after('standard_yield_quantity');
        });

        Schema::table('productions', function (Blueprint $table) {
            // quantity remains for backwards-compatible reporting. The precise
            // output column preserves sub-unit output without changing historic
            // records that were stored at two decimal places.
            $table->decimal('batch_count', 15, 3)->nullable()->after('quantity');
            $table->decimal('expected_output_quantity', 15, 3)->nullable()->after('batch_count');
            $table->decimal('actual_output_quantity', 15, 3)->nullable()->after('expected_output_quantity');
            $table->decimal('waste_quantity', 15, 3)->nullable()->after('actual_output_quantity');
            $table->decimal('yield_variance_quantity', 15, 3)->nullable()->after('waste_quantity');
            $table->string('recipe_name_snapshot')->nullable()->after('notes');
            $table->decimal('recipe_yield_quantity_snapshot', 15, 3)->nullable()->after('recipe_name_snapshot');
            $table->string('product_unit_snapshot', 60)->nullable()->after('recipe_yield_quantity_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('productions', function (Blueprint $table) {
            $table->dropColumn([
                'batch_count',
                'expected_output_quantity',
                'actual_output_quantity',
                'waste_quantity',
                'yield_variance_quantity',
                'recipe_name_snapshot',
                'recipe_yield_quantity_snapshot',
                'product_unit_snapshot',
            ]);
        });

        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn(['standard_yield_quantity', 'yield_confirmed_at']);
        });
    }
};
