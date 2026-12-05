<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->enum('item_type', ['fuel', 'lubricant', 'other']);
            $t->foreignId('fuel_tank_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('lubricant_product_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description');
            $t->decimal('qty', 12, 2);
            $t->string('unit', 10)->default('L');      // L, pc, pcs
            $t->decimal('unit_price', 10, 4);
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('line_total', 12, 2);
            $t->timestamps();
            $t->index(['sale_id', 'item_type']);
        });
    }
    public function down(): void { Schema::dropIfExists('sale_items'); }
};
