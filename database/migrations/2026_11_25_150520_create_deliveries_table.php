<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('deliveries', function (Blueprint $t) {
            $t->id();
            $t->string('delivery_no', 30)->unique();
            $t->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('fuel_tank_id')->constrained();
            $t->string('supplier');
            $t->string('po_number')->nullable();
            $t->string('invoice_number')->nullable();
            $t->decimal('invoice_liters', 12, 2);
            $t->unsignedInteger('pre_dip_mm')->nullable();
            $t->unsignedInteger('post_dip_mm')->nullable();
            $t->decimal('pre_liters', 12, 2)->nullable();
            $t->decimal('post_liters', 12, 2)->nullable();
            $t->decimal('computed_liters', 12, 2)->nullable();
            $t->decimal('variance_liters', 12, 2)->nullable();
            $t->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['status', 'delivered_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('deliveries'); }
};
