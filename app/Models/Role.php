<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A role a user holds (users.role = roles.code). Its permissions decide what
 * the user can see and do on the dashboard.
 *
 * @property string $code Stable identifier stored on users; never changes after creation.
 * @property bool $is_system Code depends on the role (ADMIN, SUPERVISOR, CSA): it cannot be deleted.
 * @property bool $district_scoped The user only sees data of their own district.
 */
class Role extends Model
{
    /** The role that always keeps system.roles.manage, so the roles screen cannot be locked. */
    public const ADMIN = 'ADMIN';

    /** The mobile app role. */
    public const CSA = 'CSA';

    protected $fillable = ['code', 'name', 'description', 'color', 'is_system', 'district_scoped'];

    protected $casts = [
        'is_system' => 'boolean',
        'district_scoped' => 'boolean',
    ];

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role', 'code');
    }
}

// TODO: None
