<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->string('receipt_no', 40)->unique();
            $t->foreignId('shift_id')->constrained();
            $t->foreignId('cashier_id')->constrained('users');
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('discount_total', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->enum('payment_status', ['pending', 'paid', 'partial'])->default('paid');
            $t->enum('status', ['completed', 'void'])->default('completed');
            $t->foreignId('voided_by')->nullable()->constrained('users');
            $t->timestamp('voided_at')->nullable();
            $t->text('void_reason')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['shift_id', 'status']);
            $t->index(['cashier_id', 'created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('sales'); }
};
