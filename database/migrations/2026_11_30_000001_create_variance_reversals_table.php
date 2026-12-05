<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('variance_reversals', function (Blueprint $table) {
            $table->foreignId('variance_id')->primary()->constrained()->restrictOnDelete();
            $table->foreignId('replacement_id')->unique()->constrained('variances')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('action', ['reopened', 'voided']);
            $table->string('reason', 500);
            $table->timestamp('created_at');
        });
    }
};
