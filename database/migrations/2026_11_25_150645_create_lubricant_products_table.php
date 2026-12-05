<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('lubricant_products', function (Blueprint $t) {
            $t->id();
            $t->string('sku', 40)->unique();
            $t->string('name');
            $t->string('brand')->nullable();
            $t->enum('category', ['fully_synthetic', 'multigrade', '4t_motorcycle', 'gear_oil', 'other']);
            $t->enum('pack_size', ['1L', '4L'])->default('1L');
            $t->decimal('unit_price', 10, 2)->default(0);
            $t->decimal('cost_price', 10, 2)->default(0);
            $t->integer('current_stock')->default(0);
            $t->integer('low_stock_threshold')->default(6);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['category', 'is_active']);
        });
    }
    public function down(): void { Schema::dropIfExists('lubricant_products'); }
};
