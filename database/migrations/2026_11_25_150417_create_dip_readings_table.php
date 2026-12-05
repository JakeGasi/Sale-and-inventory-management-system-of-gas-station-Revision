<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('dip_readings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fuel_tank_id')->constrained()->cascadeOnDelete();
            $t->enum('reading_type', ['opening', 'closing']);
            $t->unsignedInteger('dip_mm');
            $t->decimal('liters', 12, 2);
            $t->foreignId('recorded_by')->constrained('users');
            $t->timestamp('recorded_at');
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['shift_id', 'fuel_tank_id', 'reading_type']);
        });
    }
    public function down(): void { Schema::dropIfExists('dip_readings'); }
};
