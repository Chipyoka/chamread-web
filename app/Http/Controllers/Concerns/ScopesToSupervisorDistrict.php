<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CsaAssignment;
use App\Models\Zone;

/**
 * Limits what a district-scoped user (role setting; SUPERVISOR by default)
 * can see and change to their own district.
 *
 * A supervisor is restricted to the zones whose `zones.district` matches
 * auth()->user()->district (case-insensitive). Every other role, and a
 * supervisor with no district, is unrestricted (null).
 *
 * A CSA has no district of its own; it is tied to zones only through
 * CsaAssignment. "This CSA is in my district" therefore means "this CSA has,
 * or has ever had, an assignment in one of my district's zones".
 */
trait ScopesToSupervisorDistrict
{
    /**
     * Zone ids the current user may see.
     *
     * @return array<int>|null Null when unrestricted.
     */
    private function scopedZoneIds(): ?array
    {
        $user = auth()->user();

        if (!$user || !$user->isDistrictScoped()) {
            return null;
        }

        $districtName = strtolower($user->district->name);

        return Zone::whereRaw('LOWER(district) = ?', [$districtName])
            ->pluck('id')
            ->toArray();
    }

    /**
     * Ids of CSAs who have ever been assigned to one of $zoneIds.
     *
     * @param  array<int>|null  $zoneIds  Result of scopedZoneIds().
     * @return array<int>|null Null when $zoneIds is null (unrestricted).
     */
    private function scopedCsaIds(?array $zoneIds): ?array
    {
        if ($zoneIds === null) {
            return null;
        }

        return CsaAssignment::whereIn('zone_id', $zoneIds)
            ->distinct()
            ->pluck('csa_id')
            ->toArray();
    }
}

// TODO: Supervisors cannot see a CSA until the CSA has an assignment in their district, so new CSAs can only be assigned by unrestricted roles.
