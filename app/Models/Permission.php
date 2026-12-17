<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An ability the code checks, such as `readings.csas.edit`. Permissions are
 * defined in config/rbac.php and installed by `rbac:sync`; admins grant them
 * to roles but cannot invent new ones, since no code would check them.
 */
class Permission extends Model
{
    protected $fillable = ['key', 'group', 'name', 'description', 'sort_order'];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }
}

// TODO: None
