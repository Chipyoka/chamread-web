<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingCycle extends Model
{
    /**
     * Statuses in which a cycle still accepts CSA assignments.
     * Locked and closed cycles are frozen.
     */
    public const ASSIGNABLE_STATUSES = ['pending', 'active'];

    protected $casts = [
        'start_date' => 'datetime',
        'end_date' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'can_upload' => 'boolean',
        'can_download' => 'boolean',
    ];


    protected $fillable = [
        'name',
        'start_date',
        'end_date',
        'can_download',
        'can_upload',
        'status'
    ];

    public function gpsChecks()
    {
        return $this->hasMany(ReadingGpsCheck::class);
    }

    public function readings(){
        return $this->hasMany(Reading::class);
    }

    public function exceptions()
    {
        return $this->hasMany(SystemException::class);
    }

    public function readingResolves()
    {
        return $this->hasMany(
            ReadingResolve::class
        );
    }



    public function readingRereads()
    {
        return $this->hasMany(
            ReadingReread::class
        );
    }
}
