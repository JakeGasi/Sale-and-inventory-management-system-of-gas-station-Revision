<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuel_products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('product_type', 50);
            $table->unique(['name', 'product_type']);
            $table->timestamps();
        });
        Schema::table('fuel_tanks', fn (Blueprint $table) => $table->foreignId('fuel_product_id')->nullable()->constrained());
        $now = now();
        DB::table('fuel_tanks')->select('id', 'name', 'product_type')->chunkById(100, function ($tanks) use ($now) {
            foreach ($tanks as $tank) {
                $grade = ['name' => $tank->name, 'product_type' => $tank->product_type];
                DB::table('fuel_products')->insertOrIgnore($grade + ['created_at' => $now, 'updated_at' => $now]);
                $id = DB::table('fuel_products')->where($grade)->value('id');
                DB::table('fuel_tanks')->where('id', $tank->id)->update(['fuel_product_id' => $id]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('fuel_tanks', fn (Blueprint $table) => $table->dropConstrainedForeignId('fuel_product_id'));
        Schema::dropIfExists('fuel_products');
    }
};
