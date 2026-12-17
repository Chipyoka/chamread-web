<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds 'paused' for runs paused by a user. Unlike 'paused_api_down', it is
 * never resumed automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('balance_sync_runs', function (Blueprint $table) {
            $table->enum('status', [
                'pending', 'running', 'paused', 'paused_api_down',
                'completed', 'completed_with_gaps', 'failed', 'cancelled',
            ])->default('pending')->change();
        });
    }

    public function down(): void
    {
        // A manually paused run continues as running under the old schema.
        DB::table('balance_sync_runs')->where('status', 'paused')->update(['status' => 'running']);

        Schema::table('balance_sync_runs', function (Blueprint $table) {
            $table->enum('status', [
                'pending', 'running', 'paused_api_down',
                'completed', 'completed_with_gaps', 'failed', 'cancelled',
            ])->default('pending')->change();
        });
    }
};

// TODO: None
