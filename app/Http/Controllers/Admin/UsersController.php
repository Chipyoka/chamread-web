<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Device;
use App\Models\District;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class UsersController extends Controller
{
    /** Positions a user can hold in a district (district_user.role). */
    public const DISTRICT_POSITIONS = ['dm', 'cso', 'cra', 'wqo', 'wos', 'ds', 'other'];

    /**
     * Display a listing of users.
     */
    public function index(Request $request)
    {
        $users = User::query()
            ->where('role', '!=', 'CSA')
            ->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($request->role, function ($query, $role) {
                $query->where('role', $role);
            })
            ->when($request->status, function ($query, $status) {
                $query->where('status', $status);
            })
            ->with('device')
            ->latest()
            ->paginate(10)
            ->withQueryString();

        // Get filter options
        $roles = User::where('role', '!=', 'CSA')
        ->select('role')
        ->distinct()
        ->pluck('role');
        $statuses = User::select('status')->distinct()->pluck('status');
        $devices = Device::where('status', 'active')->orderBy('name')->get(['id', 'name']);
        $districts = District::where('status', 'active')->orderBy('name')->get(['id', 'name', 'short_code']);

        return view('system.users.index', compact('users', 'roles', 'statuses', 'devices', 'districts'));
    }

    /**
     * Store a newly created user.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'               => ['required', 'string', 'max:255'],
            'email'              => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'username'           => ['required', 'string', 'max:255', 'unique:users'],
            'role'               => ['required', 'string', Rule::in(['CSA','SUPERVISOR','ADMIN','COMMERCIAL','MD','FINANCE','HR','TECHNICAL','IT','OTHER'])],
            'status'             => ['required', 'string', Rule::in(['ACTIVE','SUSPENDED','INACTIVE'])],
            'password'           => ['required', 'confirmed', Rules\Password::defaults()],
            'district_id'        => ['nullable', 'exists:districts,id'],
            'district_position'  => ['nullable', 'string', Rule::in(self::DISTRICT_POSITIONS)],
        ]);

        // If a district is provided, a position must accompany it.
        if (!empty($validated['district_id']) && empty($validated['district_position'])) {
            return redirect()->back()
            ->with('error', 'Role is required');
        }

        DB::beginTransaction();

        try {
            $user = User::create([
                'name'      => $validated['name'],
                'email'     => $validated['email'],
                'username'  => $validated['username'],
                'role'      => $validated['role'],
                'status'    => $validated['status'],
                'password'  => Hash::make($validated['password']),
                'photo_url' => $request->photo_url ?? null,
            ]);

            // Conditional assignment
            if (!empty($validated['district_id'])) {
                $user->districts()->attach($validated['district_id'], [
                    'role'        => $validated['district_position'],
                    'status'      => 'active',
                    'assigned_at' => now(),
                ]);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Failed to create user: ' . $e->getMessage());
        }

        return redirect()
            ->back()
            ->with('success', "User created successfully.");
    }

    /**
     * Update the specified user.
     */
    public function update(Request $request, User $user)
    {
        // check user role
        if(!in_array(Auth::user()->role, ['ADMIN'])){
            return redirect()->back()
            ->with('error', 'Insufficient permissions.');
        };

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'username' => ['required', 'string', 'max:255', Rule::unique('users')->ignore($user->id)],
            'role' => ['required', 'string', Rule::in(['CSA','SUPERVISOR','ADMIN', 'COMMERCIAL', 'MD', 'FINANCE', 'HR', 'TECHNICAL','IT', 'OTHER'])],
            'status' => ['required', 'string', Rule::in(['ACTIVE','SUSPENDED','INACTIVE'])],
            'password' => ['nullable', 'confirmed', Rules\Password::defaults()],
            'device_id' => ['nullable', 'exists:devices,id'],
            'district_id' => ['nullable', 'exists:districts,id'],
            'district_position' => ['nullable', 'required_with:district_id', 'string', Rule::in(self::DISTRICT_POSITIONS)],
        ], [
            'district_position.required_with' => 'Choose a position for the district.',
        ]);

        $updateData = [
            'name' => $request->name,
            'email' => $request->email,
            'username' => $request->username,
            'role' => $request->role,
            'status' => $request->status,
            'device_id' => $request->device_id,
            'photo_url' => $request->photo_url ?? $user->photo_url,
        ];

        // Only update password if provided
        if ($request->filled('password')) {
            $updateData['password'] = Hash::make($request->password);
        }

        DB::transaction(function () use ($user, $updateData, $request) {
            $user->update($updateData);
            $this->syncDistrict($user, $request->input('district_id'), $request->input('district_position'));
        });

        return redirect()
            ->back()
            ->with('success', "User {$user->name} updated successfully.");
    }

    /**
     * Toggle user status (ACTIVE <-> SUSPENDED).
     */
    public function toggleStatus(User $user)
    {
           // check user role
        if(!in_array(Auth::user()->role, ['ADMIN'])){
            return redirect()->back()
            ->with('error', 'Insufficient permissions.');
        };

        // Prevent toggling if already INACTIVE
        if ($user->status === 'INACTIVE') {
            return redirect()
                ->back()
                ->with('error', "Cannot toggle status for inactive users. Please edit the user directly.");
        }

        $newStatus = $user->status === 'ACTIVE' ? 'SUSPENDED' : 'ACTIVE';
        $user->update(['status' => $newStatus]);

        $action = $newStatus === 'ACTIVE' ? 'activated' : 'suspended';
        
        return redirect()
            ->back()
            ->with('success', "User {$user->name} has been {$action}.");
    }

    /**
     * Remove the specified user.
     */
    public function destroy(User $user)
    {
           // check user role
        if(!in_array(Auth::user()->role, ['ADMIN'])){
            return redirect()->back()
            ->with('error', 'Insufficient permissions.');
        };
        
        // Prevent deleting yourself
        if ($user->id === auth()->id()) {
            return redirect()
                ->back()
                ->with('error', 'You cannot delete your own account.');
        }

        $userName = $user->name;
        $user->delete();

        return redirect()
            ->back()
            ->with('success', "User {$userName} has been deleted.");
    }

    /**
     * Make $districtId (with $position) the user's only active district, or
     * remove the active district when $districtId is empty.
     *
     * A replaced assignment is revoked (status inactive, revoked_at set), not
     * deleted, so the history stays. district_user is unique per district and
     * user, so returning to an earlier district reactivates its row.
     *
     * @param  int|string|null  $districtId  districts.id, or null/'' for none.
     * @param  string|null  $position  One of DISTRICT_POSITIONS; required with a district.
     */
    private function syncDistrict(User $user, int|string|null $districtId, ?string $position): void
    {
        $districtId = filled($districtId) ? (int) $districtId : null;
        $current = $user->activeDistrictAssignment();

        if ($current && $current->id === $districtId) {
            if ($current->pivot->role !== $position) {
                $user->districts()->updateExistingPivot($districtId, ['role' => $position]);
            }

            return;
        }

        if ($current) {
            $user->districts()->updateExistingPivot($current->id, ['status' => 'inactive', 'revoked_at' => now()]);
        }

        if ($districtId === null) {
            return;
        }

        $assignment = ['role' => $position, 'status' => 'active', 'assigned_at' => now(), 'revoked_at' => null];

        if ($user->districts()->whereKey($districtId)->exists()) {
            $user->districts()->updateExistingPivot($districtId, $assignment);
        } else {
            $user->districts()->attach($districtId, $assignment);
        }
    }
}

// TODO: None
