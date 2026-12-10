<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_checklist_submissions', function (Blueprint $table) {
            $table->unsignedInteger('asset_maintenance_id')->nullable()->after('asset_id');
            $table->index(['asset_maintenance_id', 'asset_id']);
            $table->foreign('asset_maintenance_id')->references('id')->on('asset_maintenances')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('event_checklist_submissions', function (Blueprint $table) {
            $table->dropForeign(['asset_maintenance_id']);
            $table->dropIndex(['asset_maintenance_id', 'asset_id']);
            $table->dropColumn('asset_maintenance_id');
        });
    }
};
