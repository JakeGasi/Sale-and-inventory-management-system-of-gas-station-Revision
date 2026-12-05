<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('station_settings', function (Blueprint $table) {
            $table->id();
            $table->string('promotion')->nullable();
            $table->decimal('discount_percent', 5, 2)->default(0);
        });
        DB::table('station_settings')->insert(['id' => 1]);

        Schema::table('sales', fn (Blueprint $t) => $t->uuid('checkout_key')->nullable()->unique());
        Schema::table('fuel_tanks', fn (Blueprint $t) => $t->json('calibration')->nullable());
        Schema::table('dip_readings', fn (Blueprint $t) => $t->json('measurement_details')->nullable());
        Schema::table('deliveries', function (Blueprint $t) {
            $t->decimal('posted_liters', 12, 2)->nullable();
            $t->string('posting_basis')->nullable();
            $t->json('measurement_details')->nullable();
        });

        Schema::create('inventory_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shift_id')->nullable()->constrained();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('item_type', 15);
            $t->unsignedBigInteger('item_id');
            $t->string('kind', 20);
            $t->decimal('before_qty', 12, 2);
            $t->decimal('change_qty', 12, 2);
            $t->decimal('after_qty', 12, 2);
            $t->string('reference');
            $t->timestamps();
            $t->index(['item_type', 'item_id', 'created_at']);
        });
        // Start the ledger from the balances on hand. Historical movement cannot be inferred safely.
        $recordedAt = now();
        foreach (['fuel' => ['fuel_tanks', 'current_liters'], 'lubricant' => ['lubricant_products', 'current_stock']] as $type => [$table, $stock]) {
            DB::table($table)->select('id', $stock)->chunkById(100, function ($items) use ($type, $stock, $recordedAt) {
                DB::table('inventory_entries')->insert($items->map(fn ($item) => [
                    'item_type' => $type, 'item_id' => $item->id, 'kind' => 'baseline',
                    'before_qty' => $item->$stock, 'change_qty' => 0, 'after_qty' => $item->$stock,
                    'reference' => 'Balance at station upgrade', 'created_at' => $recordedAt, 'updated_at' => $recordedAt,
                ])->all());
            });
        }

        Schema::create('shift_cash_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shift_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->decimal('amount', 12, 2);
            $t->string('reason');
            $t->timestamps();
        });
        Schema::create('lubricant_counts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shift_id')->constrained();
            $t->foreignId('lubricant_product_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->unsignedInteger('physical');
            $t->unsignedInteger('expected');
            $t->unsignedInteger('crew_quantity');
            $t->unsignedInteger('pos_quantity');
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->unique(['shift_id', 'lubricant_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lubricant_counts');
        Schema::dropIfExists('shift_cash_movements');
        Schema::dropIfExists('inventory_entries');
        Schema::table('deliveries', fn (Blueprint $t) => $t->dropColumn(['posted_liters', 'posting_basis', 'measurement_details']));
        Schema::table('dip_readings', fn (Blueprint $t) => $t->dropColumn('measurement_details'));
        Schema::table('fuel_tanks', fn (Blueprint $t) => $t->dropColumn('calibration'));
        Schema::table('sales', function (Blueprint $t) {
            $t->dropUnique(['checkout_key']);
            $t->dropColumn('checkout_key');
        });
        Schema::dropIfExists('station_settings');
    }
};
