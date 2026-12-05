<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('cash_deposits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $t->string('bank_name');
            $t->string('reference_no')->nullable();
            $t->decimal('amount', 12, 2);
            $t->foreignId('deposited_by')->constrained('users');
            $t->timestamp('deposited_at');
            $t->timestamps();
            $t->index(['shift_id', 'deposited_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('cash_deposits'); }
};
