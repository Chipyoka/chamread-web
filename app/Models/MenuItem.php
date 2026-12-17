<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A sidebar entry. Top-level rows (no parent) are groups; their children are
 * pages, each tied to a route and the permission that shows it.
 *
 * Pages come from config/rbac.php (`rbac:sync`); admins change their label,
 * icon, order, group and visibility, and may add or remove empty groups.
 */
class MenuItem extends Model
{
    protected $fillable = ['key', 'parent_id', 'label', 'icon', 'route_name', 'active_pattern', 'permission_id', 'sort_order', 'is_visible'];

    protected $casts = [
        'is_visible' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }

    /** Whether this row is a group (holds pages) rather than a page. */
    public function isGroup(): bool
    {
        return $this->route_name === null;
    }
}

// TODO: None
