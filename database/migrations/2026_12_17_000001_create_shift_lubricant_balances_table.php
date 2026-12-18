<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_lubricant_balances', function (Blueprint $table) {
            $table->foreignId('shift_id')->constrained();
            $table->foreignId('lubricant_product_id')->constrained();
            $table->unsignedInteger('expected');
            $table->unsignedBigInteger('pos_quantity');
            $table->primary(['shift_id', 'lubricant_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_lubricant_balances');
    }
};
