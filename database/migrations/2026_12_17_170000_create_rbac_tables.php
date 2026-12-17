<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moves roles, permissions and the sidebar menu into the database.
 *
 * users.role stays a role code but becomes a plain string so admins can add
 * roles. The catalogue in config/rbac.php is installed with `rbac:sync`,
 * which reproduces the access the hardcoded role checks gave.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('color', 20)->default('gray');
            $table->boolean('is_system')->default(false);
            $table->boolean('district_scoped')->default(false);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('group', 50);
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->string('label');
            $table->string('icon', 50)->default('circle');
            $table->string('route_name')->nullable();
            $table->string('active_pattern')->nullable();
            $table->foreignId('permission_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->index(['parent_id', 'sort_order']);
        });

        // On SQLite (tests) the users migration's index on the missing zone_id
        // column became an index on a constant, which the table rebuild done by
        // change() cannot copy. MySQL alters the column in place and keeps it.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS users_zone_id_index');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 50)->default('CSA')->change();
        });

        Artisan::call('rbac:sync');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['CSA', 'SUPERVISOR', 'ADMIN', 'COMMERCIAL', 'MD', 'FINANCE', 'HR', 'TECHNICAL', 'IT', 'OTHER'])->default('CSA')->change();
        });

        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};

// TODO: down() fails if a user holds a custom role; move those users to a built-in role first.
