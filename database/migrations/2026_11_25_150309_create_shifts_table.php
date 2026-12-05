<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->string('shift_code', 30)->unique();
            $t->date('shift_date');
            $t->enum('slot', ['morning', 'evening']);          // two shifts
            $t->foreignId('opened_by')->constrained('users');
            $t->foreignId('closed_by')->nullable()->constrained('users');
            $t->timestamp('opened_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->decimal('opening_cash', 12, 2)->default(0);
            $t->decimal('expected_cash', 12, 2)->default(0);
            $t->decimal('physical_cash', 12, 2)->nullable();
            $t->decimal('cash_variance', 12, 2)->nullable();
            $t->enum('status', ['open', 'closed'])->default('open');
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['shift_date', 'status']);
        });
    }
    public function down(): void { Schema::dropIfExists('shifts'); }
};
