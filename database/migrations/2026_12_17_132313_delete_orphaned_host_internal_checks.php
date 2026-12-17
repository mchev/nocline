<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agent presence / server load checks left behind by deleted hosts (host_id nulled on delete):
 * they stayed enabled and reported "down" forever on the wallboard. State, incidents and events cascade.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('checks')
            ->whereNull('host_id')
            ->whereIn('type', ['agent', 'host_resources'])
            ->delete();
    }

    public function down(): void
    {
        //
    }
};
