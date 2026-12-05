<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('users', function (Blueprint $t) {
            $t->string('employee_id', 30)->nullable()->unique()->after('id');
            $t->string('phone', 30)->nullable()->after('email');
          $t->string('shift_slot')->nullable()->after('phone');
            $t->boolean('is_active')->default(true)->after('shift_slot');
            $t->timestamp('last_login_at')->nullable();
        });
    }
    public function down(): void {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['employee_id', 'phone', 'shift_slot', 'is_active', 'last_login_at']);
        });
    }
};
