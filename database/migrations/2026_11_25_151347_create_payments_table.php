<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->enum('method', ['cash', 'card', 'gcash', 'maya', 'pricelocq']);
            $t->decimal('amount', 12, 2);
            $t->decimal('tendered', 12, 2)->nullable();
            $t->decimal('change_amount', 12, 2)->default(0);
            $t->string('reference_no', 80)->nullable();
            $t->timestamps();
            $t->index(['method', 'created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('payments'); }
};
