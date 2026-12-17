<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records accounts the balance API does not know as a final 'not_found'
 * item status, counted separately on the run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('balance_sync_items', function (Blueprint $table) {
            $table->enum('status', ['pending', 'success', 'failed', 'not_attempted', 'not_found'])
                ->default('pending')
                ->change();
        });

        Schema::table('balance_sync_runs', function (Blueprint $table) {
            $table->unsignedInteger('not_found_count')->default(0)->after('failed_count');
        });
    }

    public function down(): void
    {
        // Not-found items were never retried; failed is the closest earlier status.
        DB::table('balance_sync_items')->where('status', 'not_found')->update(['status' => 'failed']);

        Schema::table('balance_sync_items', function (Blueprint $table) {
            $table->enum('status', ['pending', 'success', 'failed', 'not_attempted'])
                ->default('pending')
                ->change();
        });

        Schema::table('balance_sync_runs', function (Blueprint $table) {
            $table->dropColumn('not_found_count');
        });
    }
};

// TODO: None
