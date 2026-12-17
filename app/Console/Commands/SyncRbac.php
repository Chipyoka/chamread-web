<?php

namespace App\Console\Commands;

use App\Services\Rbac\RbacSync;
use Illuminate\Console\Command;

/**
 * Installs or updates the roles, permissions and menu defined in
 * config/rbac.php. Run it after deploying code that adds a permission or a
 * page; it never removes grants or undoes an admin's menu edits.
 */
class SyncRbac extends Command
{
    protected $signature = 'rbac:sync';

    protected $description = 'Adds missing roles, permissions and menu pages from config/rbac.php';

    public function handle(RbacSync $sync): int
    {
        $created = $sync->sync();

        $this->info(sprintf(
            'RBAC synced: %d permissions, %d roles, %d grants, %d menu entries added.',
            $created['permissions'], $created['roles'], $created['grants'], $created['menu'],
        ));

        return self::SUCCESS;
    }
}

// TODO: None
