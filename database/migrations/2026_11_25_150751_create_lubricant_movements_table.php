<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('lubricant_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lubricant_product_id')->constrained()->cascadeOnDelete();
            $t->enum('movement_type', ['in', 'out', 'adjustment', 'crew_tally']);
            $t->integer('qty');                        // +in, -out
            $t->string('reference_type', 50)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['lubricant_product_id', 'created_at']);
            $t->index(['reference_type', 'reference_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('lubricant_movements'); }
};
