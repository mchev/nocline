<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Incident timeline: who resolved and how, root-cause link (check dependencies), operator notes.
 * The timeline itself is rebuilt from existing rows (check_events, alert_deliveries): no event log table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->foreignId('resolved_by')->nullable()->after('resolved_at')->constrained('users')->nullOnDelete();
            $table->string('resolution', 16)->nullable()->after('resolved_by');
            $table->foreignId('caused_by_incident_id')->nullable()->after('check_id')->constrained('incidents')->nullOnDelete();
        });

        Schema::create('incident_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_notes');

        Schema::table('incidents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('caused_by_incident_id');
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn('resolution');
        });
    }
};
