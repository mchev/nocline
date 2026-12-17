<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Explicit "depends on" link between checks (e.g. a site behind a load balancer or a VPN).
 * Monitors attached to a server also depend implicitly on that server's agent check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checks', function (Blueprint $table) {
            $table->foreignId('depends_on_check_id')->nullable()->after('host_id')->constrained('checks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('checks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('depends_on_check_id');
        });
    }
};
