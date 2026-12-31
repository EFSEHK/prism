<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('module_settings', function (Blueprint $table) {
            $table->json('role_access')->nullable()->after('visible_roles');
        });
    }

    public function down(): void
    {
        Schema::table('module_settings', function (Blueprint $table) {
            $table->dropColumn('role_access');
        });
    }
};
