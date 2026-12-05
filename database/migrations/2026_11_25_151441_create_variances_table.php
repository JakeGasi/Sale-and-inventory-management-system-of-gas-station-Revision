<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('variances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $t->enum('variance_type', ['fuel_dip', 'lubricant', 'cash', 'delivery']);
            $t->foreignId('fuel_tank_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('lubricant_product_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('expected_value', 14, 2);
            $t->decimal('actual_value', 14, 2);
            $t->decimal('variance_value', 14, 2);
            $t->decimal('threshold', 14, 2)->default(0);
            $t->boolean('is_flagged')->default(false);
            $t->enum('status', ['open', 'approved', 'rejected'])->default('open');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['variance_type', 'status']);
        });
    }
    public function down(): void { Schema::dropIfExists('variances'); }
};
