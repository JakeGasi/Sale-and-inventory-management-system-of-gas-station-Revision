<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('tank_charts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fuel_tank_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('mm');                 // dipstick reading in mm
            $t->decimal('liters', 12, 2);
            $t->timestamps();
            $t->unique(['fuel_tank_id', 'mm']);
            $t->index(['fuel_tank_id', 'mm']);
        });
    }
    public function down(): void { Schema::dropIfExists('tank_charts'); }
};
