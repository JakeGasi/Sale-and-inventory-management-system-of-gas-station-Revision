<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('fuel_tanks', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();          // T1, T2...
            $t->string('name');                        // Extreme 91 ...
            $t->string('product_type', 50);            // gasoline / diesel
            $t->decimal('capacity_liters', 12, 2)->default(0);
            $t->decimal('current_liters', 12, 2)->default(0);
            $t->decimal('low_stock_threshold', 12, 2)->default(500);
            $t->decimal('price_per_liter', 10, 4)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['is_active', 'product_type']);
        });
    }
    public function down(): void { Schema::dropIfExists('fuel_tanks'); }
};
