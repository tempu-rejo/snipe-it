<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumables_users', function (Blueprint $table) {
            $table->string('assigned_type')->nullable()->after('assigned_to');
        });

        DB::table('consumables_users')
            ->whereNull('assigned_type')
            ->update(['assigned_type' => User::class]);
    }

    public function down(): void
    {
        Schema::table('consumables_users', function (Blueprint $table) {
            $table->dropColumn('assigned_type');
        });
    }
};
