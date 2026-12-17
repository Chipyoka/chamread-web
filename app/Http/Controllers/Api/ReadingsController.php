<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reading;
use App\Models\ReadingReread;
use App\Models\MeterReadingCode;
use App\Models\BillingCycle;
use App\Models\CustomerAccount;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;








class ReadingsController extends Controller
{
    /**
     * Fetch all reasons for not reading a meter
     */
    public function reasons()
    {
        $items = MeterReadingCode::where('status', 'active')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'type'])
            ->groupBy('type');

        return response()->json([
            'success' => true,
            'data' => [
                'codes' => $items->get('reading', collect())->values(),
                'comments' => $items->get('explanation', collect())->values(),
            ],
        ]);
    }

    /**
     * Normalize a validated date value into a Carbon instance.
     * Laravel's validate() does not cast 'date' rule fields, so this
     * guards against getting a raw string vs a DateTimeInterface.
     */
    private function resolveReadingTime($value): Carbon
    {
        return $value instanceof \DateTimeInterface
            ? Carbon::instance($value)
            : Carbon::parse($value);
    }

    /**
     * Store a new reading
     * This endpoint is for syncing a single reading from the mobile app
     */
    public function store(Request $request)
    {
        Log::info('Reading sync request received', [
            'account_number' => $request->account_number,
            'billing_cycle_id' => $request->billing_cycle_id,
            'csa_id' => auth()->id(),
        ]);

        $validated = $request->validate([
            'account_id'     => 'required|exists:customer_accounts,id',
            'account_number' => 'required|string|max:255',

            'billing_cycle_id'  => 'required|exists:billing_cycles,id',

            'current_reading'   => 'nullable|numeric',

            'status'            => 'required|in:read,not_read',
            'meter_reading_code' => 'nullable|exists:meter_reading_codes,id',
            'comment'           => 'nullable|string|max:255',

            'photo'             => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',

            'latitude'          => 'nullable|numeric',
            'longitude'         => 'nullable|numeric',

            'reading_time'      => 'required|date',
        ]);

        $readingTime = $this->resolveReadingTime($validated['reading_time']);

        DB::beginTransaction();

        $photoPath = null;

        try {
            /*
            |--------------------------------------------------------------------------
            | Prevent Duplicate Reading Per Billing Cycle
            |--------------------------------------------------------------------------
            */

            $existingReading = Reading::where('account_id', $validated['account_id'])
                ->where('billing_cycle_id', $validated['billing_cycle_id'])
                ->first();

            if ($existingReading) {

                DB::rollBack();

                Log::warning('Duplicate reading attempt blocked', [
                    'account_id' => $validated['account_id'],
                    'billing_cycle_id' => $validated['billing_cycle_id'],
                    'existing_reading_id' => $existingReading->id,
                    'csa_id' => auth()->id(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'A reading for this account already exists in the current cycle.',
                    'error_code' => 'DUPLICATE_READING',
                    'data' => [
                        'reading_id' => $existingReading->id,
                    ]
                ], 409);
            }

            /*
            |--------------------------------------------------------------------------
            | Resolve Previous Reading
            |--------------------------------------------------------------------------
            */

            $lastReading = Reading::where('account_id', $validated['account_id'])
                ->where('billing_cycle_id', '<', $validated['billing_cycle_id'])
                ->whereNotNull('current_reading')
                ->orderByDesc('billing_cycle_id')
                ->first();

            $previousReading = $lastReading
                ? $lastReading->current_reading
                : $validated['current_reading'];

            Log::info('Previous reading resolved', [
                'account_id' => $validated['account_id'],
                'previous_reading' => $previousReading,
            ]);

            /*
            |--------------------------------------------------------------------------
            | Handle Photo Upload
            |--------------------------------------------------------------------------
            */

            if ($request->hasFile('photo')) {

                $photo = $request->file('photo');

                $hash = strtoupper(Str::random(6));

                $filename = sprintf(
                    '%s_%s_%s.%s',
                    $validated['account_number'],
                    $readingTime->format('Ymd_His'),
                    $hash,
                    $photo->getClientOriginalExtension()
                );

                $photoPath = $photo->storeAs(
                    'readings',
                    $filename,
                    'public'
                );

                Log::info('Photo stored successfully', [
                    'photo_path' => $photoPath,
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Save Reading
            |--------------------------------------------------------------------------
            */

            $reading = Reading::create([
                'account_id'    => $validated['account_id'],
                'csa_id'        => auth()->id(),
                'billing_cycle_id' => $validated['billing_cycle_id'],

                'reading_date' => now()->toDateString(),
                'previous_reading' => $previousReading,
                'current_reading' => $validated['current_reading'],
                'meter_status' => null,

                'this_month_code' => null,

                'status' => $validated['status'],
                'meter_reading_code' => $validated['meter_reading_code'] ?? null,
                'comment' => $validated['comment'] ?? null,
                'consumption' => $validated['current_reading'] && $previousReading
                    ? $validated['current_reading'] - $previousReading
                    : null,

                'photo_path' => $photoPath,

                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,

                'reading_time' => $readingTime,
                'synced_at' => now(),
            ]);

            DB::commit();

            Log::info('Reading saved successfully', [
                'reading_id' => $reading->id,
                'account_id' => $reading->account_id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Reading synced successfully',
                'data' => [
                    'id' => $reading->id,
                ]
            ], 201);

        } catch (Throwable $e) {

            DB::rollBack();

            Log::error('Reading sync failed', [
                'account_id' => $request->account_id,
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
            ]);

            /*
            |--------------------------------------------------------------------------
            | Cleanup orphaned photo
            |--------------------------------------------------------------------------
            */

            if ($photoPath && Storage::disk('public')->exists($photoPath)) {

                Storage::disk('public')->delete($photoPath);

                Log::warning('Orphaned photo deleted', [
                    'photo_path' => $photoPath,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to sync reading',
                'error' => app()->environment('production')
                    ? 'Internal server error'
                    : $e->getMessage(),
            ], 500);
        }
    }
    /**
     * Batch reading processing
     * This endpoint is for storing multiple readings in one request
     * Mobile app can send an array of readings to this endpoint for bulk sync
     *
     * Mirrors store() for validation, duplicate protection, and persistence -
     * the only differences are: it loops over many readings, and photos arrive
     * as base64 strings (photo_base64) instead of multipart file uploads.
     */
    public function batchStore(Request $request)
    {
        $request->validate([
            'readings' => 'required|array|min:1',
        ]);

        Log::info('Batch reading sync started', [
            'total_readings' => count($request->readings),
            'csa_id' => auth()->id(),
        ]);

        $processed = 0;
        $failed = 0;

        $results = [];

        $currentCycle = BillingCycle::where('status', 'active')->latest()->first();

        if ($currentCycle->can_upload === false) {
            return response()->json([
                'success' => false,
                'message' => 'Upload is locked',
            ], 423);
        }

        foreach ($request->readings as $index => $readingData) {

            DB::beginTransaction();

            $photoPath = null;

            try {

                /*
                |--------------------------------------------------------------------------
                | Validate Individual Reading
                |--------------------------------------------------------------------------
                */

                $validated = validator($readingData, [
                    'account_id'     => 'required|exists:customer_accounts,id',
                    'account_number' => 'required|string|max:255',

                    'billing_cycle_id'  => 'required|exists:billing_cycles,id',

                    'current_reading'   => 'nullable|numeric',

                    'status'            => 'required|in:read,not_read',
                    'meter_reading_code' => 'required|exists:meter_reading_codes,id',
                    'comment'           => 'nullable|string|max:255',

                    'latitude'          => 'nullable|numeric',
                    'longitude'         => 'nullable|numeric',

                    'reading_time'      => 'required|date',

                ])->validate();

                $readingTime = $this->resolveReadingTime($validated['reading_time']);

                Log::info('Processing batch reading', [
                    'account_number' => $validated['account_number'],
                ]);

                Log::info('Request Data', [
                    'account_number' => $validated['account_number'],
                    'billing_cycle_id' => $validated['billing_cycle_id'],
                    'current_reading' => $validated['current_reading'],
                    'meter_reading_code' => $validated['meter_reading_code'],
                ]);

                /*
                |--------------------------------------------------------------------------
                | Prevent Duplicate Reading Per Billing Cycle
                |--------------------------------------------------------------------------
                */

                $existingReading = Reading::where('account_id', $validated['account_id'])
                    ->where('billing_cycle_id', $validated['billing_cycle_id'])
                    ->first();

                if ($existingReading) {

                    DB::rollBack();

                    $failed++;

                    Log::warning('Duplicate reading attempt blocked (batch)', [
                        'index' => $index,
                        'account_id' => $validated['account_id'],
                        'billing_cycle_id' => $validated['billing_cycle_id'],
                        'existing_reading_id' => $existingReading->id,
                        'csa_id' => auth()->id(),
                    ]);

                    $results[] = [
                        'account_number' => $validated['account_number'],
                        'success' => false,
                        'message' => 'A reading for this account already exists in the current cycle.',
                        'error_code' => 'DUPLICATE_READING',
                        'reading_id' => $existingReading->id,
                    ];

                    continue;
                }

                /*
                |--------------------------------------------------------------------------
                | Resolve Previous Reading
                |--------------------------------------------------------------------------
                */

                $lastReading = Reading::where('account_id', $validated['account_id'])
                    ->where('billing_cycle_id', '<', $validated['billing_cycle_id'])
                    ->whereNotNull('current_reading')
                    ->orderByDesc('billing_cycle_id')
                    ->first();

                $previousReading = $lastReading
                    ? $lastReading->current_reading
                    : $validated['current_reading'];

                /*
                |--------------------------------------------------------------------------
                | Handle Photo
                |--------------------------------------------------------------------------
                |
                | Mobile app should send:
                | photo_base64
                |--------------------------------------------------------------------------
                */

                // validate photo if missing return error
                if (!isset($readingData['photo_base64'])) {

                    Log::warning('Batch photo missing', [
                        'account_number' => $validated['account_number'],
                        'csa_id' => auth()->id(),
                        'timestamp' => now()->toDateTimeString(),
                    ]);
                }

                if (!empty($readingData['photo_base64'])) {

                    Log::info('Processing batch photo', [
                        'account_number' => $validated['account_number'],
                    ]);

                    $base64Image = $readingData['photo_base64'];

                    /*
                    |--------------------------------------------------------------------------
                    | Remove base64 metadata
                    |--------------------------------------------------------------------------
                    */

                    if (preg_match('/^data:image\/(\w+);base64,/', $base64Image, $type)) {

                        $base64Image = substr($base64Image, strpos($base64Image, ',') + 1);

                        $extension = strtolower($type[1]);

                    } else {

                        $extension = 'jpg';
                    }

                    $imageData = base64_decode($base64Image);

                    if ($imageData === false) {
                        throw new \Exception('Invalid base64 image');
                    }

                    $hash = strtoupper(Str::random(6));

                    $filename = sprintf(
                        '%s_%s_%s.%s',
                        $validated['account_number'],
                        $readingTime->format('Ymd_His'),
                        $hash,
                        $extension
                    );

                    $photoPath = 'readings/' . $filename;

                    Storage::disk('public')->put($photoPath, $imageData);

                    Log::info('Batch photo stored', [
                        'photo_path' => $photoPath,
                    ]);
                }

                /*
                |--------------------------------------------------------------------------
                | Save Reading
                |--------------------------------------------------------------------------
                */

                $reading = Reading::create([
                    'account_id' => $validated['account_id'],
                    'csa_id' => auth()->id(),
                    'billing_cycle_id' => $validated['billing_cycle_id'],

                    'reading_date' => now()->toDateString(),
                    'previous_reading' => $previousReading,
                    'current_reading' => $validated['current_reading'],
                    'meter_status' => null,

                    'this_month_code' =>  $validated['meter_reading_code'] ?? null,

                    'status' => $validated['status'],
                    'meter_reading_code' => $validated['meter_reading_code'] ?? null,
                    'comment' => $validated['comment'] ?? null,
                    'consumption' => $validated['current_reading'] && $previousReading
                        ? $validated['current_reading'] - $previousReading
                        : null,

                    'photo_path' => $photoPath,

                    'latitude' => $validated['latitude'] ?? null,
                    'longitude' => $validated['longitude'] ?? null,

                    'reading_time' => $readingTime,
                    'synced_at' => now(),
                ]);

                DB::commit();

                $processed++;

                $results[] = [
                    'account_number' => $validated['account_number'],
                    'success' => true,
                    'reading_id' => $reading->id,
                    'message' => 'Reading synced successfully',
                ];

                Log::info('Batch reading synced successfully', [
                    'reading_id' => $reading->id,
                    'account_number' => $validated['account_number'],
                ]);

            } catch (Throwable $e) {

                DB::rollBack();

                $failed++;

                /*
                |--------------------------------------------------------------------------
                | Cleanup orphaned photo
                |--------------------------------------------------------------------------
                */

                if ($photoPath && Storage::disk('public')->exists($photoPath)) {

                    Storage::disk('public')->delete($photoPath);

                    Log::warning('Orphaned batch photo deleted', [
                        'photo_path' => $photoPath,
                    ]);
                }

                Log::error('Batch reading failed', [
                    'index' => $index,
                    'account_number' => $readingData['account_number'] ?? null,
                    'error' => $e->getMessage(),
                    'line' => $e->getLine(),
                ]);

                $results[] = [
                    'account_number' => $readingData['account_number'] ?? null,
                    'success' => false,
                    'message' => app()->environment('production')
                        ? 'Failed to sync reading'
                        : $e->getMessage(),
                ];
            }
        }

        Log::info('Batch reading sync completed', [
            'processed' => $processed,
            'failed' => $failed,
        ]);

        return response()->json([
            'success' => $failed === 0,

            'summary' => [
                'total' => count($request->readings),
                'processed' => $processed,
                'failed' => $failed,
            ],

            'results' => $results,
        ]);
    }

    /**
     * Batch store re-reads 
     */
    public function batchStoreRereads(Request $request)
    {
        $request->validate([
            'readings' => 'required|array|min:1',
        ]);

        Log::info('Batch reread sync started', [
            'total_readings' => count($request->readings),
            'csa_id' => auth()->id(),
        ]);

        $processed = 0;
        $failed = 0;

        $results = [];

        $currentCycle = BillingCycle::where('status', 'active')->latest()->first();

        if ($currentCycle->can_upload === false) {
            Log::warning('Upload is locked.', [
                'cycle' => $currentCycle->name,
                'csa_id' => auth()->id(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Upload is locked',
            ], 423);
        }

        foreach ($request->readings as $index => $readingData) {

            DB::beginTransaction();

            $photoPath = null;
            $oldPhotoPath = null;

            try {

                /*
                |--------------------------------------------------------------------------
                | Validate Individual Reread
                |--------------------------------------------------------------------------
                */

                $validated = validator($readingData, [
                    'reading_id'      => 'required|exists:readings,id',
                    'account_id'      => 'required|exists:customer_accounts,id',
                    'account_number'  => 'required|string|max:255',
                    'current_reading' => 'required|numeric',
                    'meter_reading_code' => 'required|exists:meter_reading_codes,id',
                    'comment'           => 'nullable|string|max:255',
                    'reading_time'    => 'required|date',
                ])->validate();

                $readingTime = $this->resolveReadingTime($validated['reading_time']);

                Log::info('Processing batch reread', [
                    'reading_id' => $validated['reading_id'],
                    'account_number' => $validated['account_number'],
                ]);

                /*
                |--------------------------------------------------------------------------
                | Fetch Pending Reread Record
                |--------------------------------------------------------------------------
                */

                $reread = ReadingReread::where('reading_id', $validated['reading_id'])
                    ->where('status', 'pending')
                    ->first();

                if (!$reread) {

                    DB::rollBack();

                    $failed++;

                    Log::warning('No pending reread found for reading (batch)', [
                        'index' => $index,
                        'reading_id' => $validated['reading_id'],
                        'account_id' => $validated['account_id'],
                        'csa_id' => auth()->id(),
                    ]);

                    $results[] = [
                        'account_number' => $validated['account_number'],
                        'success' => false,
                        'message' => 'No pending reread request found for this reading.',
                        'error_code' => 'NO_PENDING_REREAD',
                        'reading_id' => $validated['reading_id'],
                    ];

                    continue;
                }

                /*
                |--------------------------------------------------------------------------
                | Fetch the Reading Being Re-read
                |--------------------------------------------------------------------------
                */

                $reading = Reading::where('id', $validated['reading_id'])
                    ->where('account_id', $validated['account_id'])
                    ->first();

                if (!$reading) {

                    DB::rollBack();

                    $failed++;

                    Log::warning('Reading not found for reread (batch)', [
                        'index' => $index,
                        'reading_id' => $validated['reading_id'],
                        'account_id' => $validated['account_id'],
                        'csa_id' => auth()->id(),
                    ]);

                    $results[] = [
                        'account_number' => $validated['account_number'],
                        'success' => false,
                        'message' => 'Original reading not found for this account.',
                        'error_code' => 'READING_NOT_FOUND',
                        'reading_id' => $validated['reading_id'],
                    ];

                    continue;
                }

                /*
                |--------------------------------------------------------------------------
                | Handle Photo
                |--------------------------------------------------------------------------
                |
                | Mobile app should send:
                | photo_base64
                |--------------------------------------------------------------------------
                */

                if (!empty($readingData['photo_base64'])) {

                    Log::info('Processing batch reread photo', [
                        'account_number' => $validated['account_number'],
                    ]);

                    $base64Image = $readingData['photo_base64'];

                    if (preg_match('/^data:image\/(\w+);base64,/', $base64Image, $type)) {

                        $base64Image = substr($base64Image, strpos($base64Image, ',') + 1);

                        $extension = strtolower($type[1]);

                    } else {

                        $extension = 'jpg';
                    }

                    $imageData = base64_decode($base64Image);

                    if ($imageData === false) {
                        throw new \Exception('Invalid base64 image');
                    }

                    $hash = strtoupper(Str::random(6));

                    $filename = sprintf(
                        '%s_%s_%s.%s',
                        $validated['account_number'],
                        $readingTime->format('Ymd_His'),
                        $hash,
                        $extension
                    );

                    $photoPath = 'readings/' . $filename;

                    Storage::disk('public')->put($photoPath, $imageData);

                    $oldPhotoPath = $reading->photo_path;

                    Log::info('Batch reread photo stored', [
                        'photo_path' => $photoPath,
                    ]);
                }

                /*
                |--------------------------------------------------------------------------
                | Update Reading
                |--------------------------------------------------------------------------
                */

                $reading->update([
                    'current_reading' => $validated['current_reading'],
                    'meter_reading_code' => $validated['meter_reading_code'] ?? null,
                    'comment' => $validated['comment'] ?? null,
                    'consumption' => $reading->previous_reading !== null
                        ? $validated['current_reading'] - $reading->previous_reading
                        : null,
                    'photo_path' => $photoPath ?? $reading->photo_path,
                    'reading_time' => $readingTime,
                    'synced_at' => now(),
                ]);

                /*
                |--------------------------------------------------------------------------
                | Update Reread Record
                |--------------------------------------------------------------------------
                */

                $reread->update([
                    'new_value' => $validated['current_reading'],
                    'status' => 'completed',
                ]);

                /*
                |--------------------------------------------------------------------------
                | Cleanup replaced photo
                |--------------------------------------------------------------------------
                */

                if ($oldPhotoPath && Storage::disk('public')->exists($oldPhotoPath)) {

                    Storage::disk('public')->delete($oldPhotoPath);

                    Log::info('Old reading photo replaced (batch reread)', [
                        'old_photo_path' => $oldPhotoPath,
                    ]);
                }

                DB::commit();

                $processed++;

                $results[] = [
                    'account_number' => $validated['account_number'],
                    'success' => true,
                    'reading_id' => $reading->id,
                    'reread_id' => $reread->id,
                    'message' => 'Reread synced successfully',
                ];

                Log::info('Batch reread synced successfully', [
                    'reading_id' => $reading->id,
                    'reread_id' => $reread->id,
                    'account_number' => $validated['account_number'],
                ]);

            } catch (Throwable $e) {

                DB::rollBack();

                $failed++;

                /*
                |--------------------------------------------------------------------------
                | Cleanup orphaned photo
                |--------------------------------------------------------------------------
                */

                if ($photoPath && Storage::disk('public')->exists($photoPath)) {

                    Storage::disk('public')->delete($photoPath);

                    Log::warning('Orphaned batch reread photo deleted', [
                        'photo_path' => $photoPath,
                    ]);
                }

                Log::error('Batch reread failed', [
                    'index' => $index,
                    'account_number' => $readingData['account_number'] ?? null,
                    'reading_id' => $readingData['reading_id'] ?? null,
                    'error' => $e->getMessage(),
                    'line' => $e->getLine(),
                ]);

                $results[] = [
                    'account_number' => $readingData['account_number'] ?? null,
                    'success' => false,
                    'message' => app()->environment('production')
                        ? 'Failed to sync reread'
                        : $e->getMessage(),
                ];
            }
        }

        Log::info('Batch reread sync completed', [
            'processed' => $processed,
            'failed' => $failed,
        ]);

        return response()->json([
            'success' => $failed === 0,

            'summary' => [
                'total' => count($request->readings),
                'processed' => $processed,
                'failed' => $failed,
            ],

            'results' => $results,
        ]);
    }


    /**
     * ******************************************
     * Get pending rereads
     */
    public function pendingRereads(Request $request)
    {
        $csaId = auth()->id();

        $currentCycle = BillingCycle::where('status', 'active')->latest()->first();

        if (!$currentCycle) {
            return response()->json([
                'success' => false,
                'message' => 'No active billing cycle found',
            ], 500);
        }

        Log::info('Fetching pending rereads', [
            'csa_id' => $csaId,
            'billing_cycle_id' => $currentCycle->id,
        ]);

        $readings = Reading::where('csa_id', $csaId)
            ->where('billing_cycle_id', $currentCycle->id)
            ->whereHas('rereads', function ($query) {
                $query->where('status', 'pending');
            })
            ->with([
                'account:id,account_number,customer_name',
                'rereads' => function ($query) {
                    $query->where('status', 'pending');
                },
            ])
            ->get();

        $data = $readings->map(function ($reading) {

            $pendingReread = $reading->rereads->first();

            return [
                'reading_id'      => $reading->id,
                'account_id'      => $reading->account_id,
                'account_number'  => $reading->account?->account_number,
                'customer_name'   => $reading->account?->customer_name,
                'previous_reading' => $reading->previous_reading,
                'meter_reading_code' => $reading->code?->code,
                'current_reading' => $reading->current_reading,
                'reread_id'       => $pendingReread?->id,
                'reread_reason'   => $pendingReread?->reason,
                'photo_path'      => $reading->photo_path,
                'reading_time'    => $reading->reading_time,
            ];
        });

        Log::info('Pending rereads fetched', [
            'csa_id' => $csaId,
            'billing_cycle_id' => $currentCycle->id,
            'total' => $data->count(),
        ]);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Correct a stale cycle id sent by the mobile client.
     *
     * The app only learns about a new cycle when the user manually refreshes
     * online, so readings captured in the new cycle can still carry the previous
     * cycle's id. We remap ONLY when all of these hold:
     *   1. incoming id is the cycle immediately before the current one
     *      (resolved by lookup, not id - 1, so gaps in ids are safe), and
     *   2. the reading was captured on/after the current cycle's start_date,
     *      so a genuinely late reading from the old cycle is NOT pulled forward.
     * Anything else is returned unchanged and falls through to the normal
     * wrong-cycle rejection.
     */
    private function reconcileStaleCycle(int $incomingCycleId, BillingCycle $currentCycle, Carbon $readingTime): int
    {
        $currentCycleId = (int) $currentCycle->id;

        if ($incomingCycleId === $currentCycleId) {
            return $incomingCycleId;
        }

        $previousCycleId = Cache::remember(
            "billing_cycle:previous:{$currentCycleId}",
            600,
            fn () => BillingCycle::where('id', '<', $currentCycleId)->orderByDesc('id')->value('id')
        );

        if ($previousCycleId === null || $incomingCycleId !== (int) $previousCycleId) {
            return $incomingCycleId;
        }

        $currentCycleStart = Carbon::parse($currentCycle->start_date)->startOfDay();

        if ($readingTime->lt($currentCycleStart)) {
            return $incomingCycleId; // captured before the new cycle began: genuine old-cycle reading
        }

        return $currentCycleId;
    }

    /**
     * Single reading sync endpoint (multipart/form-data).
     *
     * Replaces batchStore()'s base64-in-JSON approach: the app now sends one
     * reading per request, with the photo (when present) as a real multipart
     * file instead of a base64 string. This drops the ~33% base64 size
     * overhead, avoids holding the image twice in memory on both ends
     * (encoded string + decoded bytes), and means a network drop only costs
     * one reading instead of a whole batch of five.
     *
     * Route: POST /readings/sync
     *
     * batchStore() can stay in place unchanged during rollout — point the
     * app at this endpoint via a feature flag / config value, confirm it
     * behaves in the field, then retire batchStore() once nothing calls it.
     */

    public function syncReading(Request $request)
    {
        $currentCycle = BillingCycle::where('status', 'active')->latest()->first();

        if (! $currentCycle) {
            Log::warning('Reading sync blocked: no active billing cycle', [
                'csa_id' => auth()->id(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No active billing cycle',
            ], 409);
        }

        if (! $currentCycle->can_upload) {
            return response()->json([
                'success' => false,
                'message' => 'Upload is locked',
            ], 423);
        }

        $validated = $request->validate([
            'account_id'         => 'required|exists:customer_accounts,id',
            'account_number'     => 'required|string|max:255',
            'billing_cycle_id'   => 'required|exists:billing_cycles,id',
            'current_reading'    => 'nullable|numeric',
            'status'             => 'required|in:read,not_read',
            'meter_reading_code' => 'required|exists:meter_reading_codes,id',
            'comment'            => 'nullable|string|max:255',
            'latitude'           => 'nullable|numeric',
            'longitude'          => 'nullable|numeric',
            'reading_time'       => 'required|date',
            'photo'              => 'nullable|image|max:8192', // 8MB ceiling
            // Sent by mobile 2.1.15+ when the CSA records the meter number of an
            // account that has none on record; saved as a pending new_meter_number.
            'meter_number'       => 'nullable|string|max:255',
        ]);

        $readingTime = $this->resolveReadingTime($validated['reading_time']);

        // ------------------------------------------------------------------
        // Stale-cycle reconciliation. From here on, $validated['billing_cycle_id']
        // is the EFFECTIVE cycle, so the cycle gate, duplicate check, previous-
        // reading lookup and the saved row all agree.
        // ------------------------------------------------------------------
        $clientCycleId    = (int) $validated['billing_cycle_id'];
        $effectiveCycleId = $this->reconcileStaleCycle($clientCycleId, $currentCycle, $readingTime);
        $remappedFrom     = null;

        if ($effectiveCycleId !== $clientCycleId) {
            $remappedFrom = $clientCycleId;

            Log::notice('Stale cycle reading detected', [
                'account_id'        => $validated['account_id'],
                'account_number'    => $validated['account_number'],
                'incoming_cycle_id' => $clientCycleId,
                'current_cycle_id'  => (int) $currentCycle->id,
                'reading_time'      => $readingTime->toDateTimeString(),
                'csa_id'            => auth()->id(),
            ]);
        }

        $validated['billing_cycle_id'] = $effectiveCycleId;

        // block upload to wrong cycle (anything not remappable above)
        if ($effectiveCycleId !== (int) $currentCycle->id) {
            Log::warning('Reading sync blocked: wrong billing cycle', [
                'account_id'       => $validated['account_id'],
                'billing_cycle_id' => $clientCycleId,
                'current_cycle_id' => (int) $currentCycle->id,
                'csa_id'           => auth()->id(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Wrong billing cycle',
            ], 400);
        }

        // ------------------------------------------------------------------
        // Duplicate check — same rule as batchStore(), returned as a normal
        // 200 response (not an exception) so the client treats it as
        // "already synced" rather than something worth retrying.
        // ------------------------------------------------------------------
        $existingReading = Reading::where('account_id', $validated['account_id'])
            ->where('billing_cycle_id', $validated['billing_cycle_id'])
            ->first();

        if ($existingReading) {
            Log::warning('Duplicate reading attempt blocked', [
                'account_id'          => $validated['account_id'],
                'billing_cycle_id'    => $validated['billing_cycle_id'],
                'existing_reading_id' => $existingReading->id,
                'was_remapped'        => $remappedFrom !== null,
                'csa_id'              => auth()->id(),
            ]);

            return response()->json([
                'success'    => false,
                'error_code' => 'DUPLICATE_READING',
                'message'    => 'A reading for this account already exists in the current cycle.',
                'reading_id' => $existingReading->id,
            ]);
        }

        $lastReading = Reading::where('account_id', $validated['account_id'])
            ->where('billing_cycle_id', '<', $validated['billing_cycle_id'])
            ->whereNotNull('current_reading')
            ->orderByDesc('billing_cycle_id')
            ->first();

        $previousReading = $lastReading ? $lastReading->current_reading : $validated['current_reading'];

        $photoPath = null;

        DB::beginTransaction();

        try {
            if ($request->hasFile('photo')) {
                $hash = strtoupper(Str::random(6));
                $extension = $request->file('photo')->getClientOriginalExtension() ?: 'jpg';

                $filename = sprintf(
                    '%s_%s_%s.%s',
                    $validated['account_number'],
                    $readingTime->format('Ymd_His'),
                    $hash,
                    $extension
                );

                // Laravel streams the uploaded file straight to disk here —
                // no base64 decode step, no holding the full image as a string.
                $photoPath = $request->file('photo')->storeAs('readings', $filename, 'public');
            }

            $reading = Reading::create([
                'account_id'             => $validated['account_id'],
                'csa_id'                 => auth()->id(),
                'billing_cycle_id'       => $validated['billing_cycle_id'],
                'remapped_from_cycle_id' => $remappedFrom,
                'reading_date'           => now()->toDateString(),
                'previous_reading'       => $previousReading,
                'current_reading'        => $validated['current_reading'],
                'meter_status'           => null,
                'this_month_code'        => $validated['meter_reading_code'] ?? null,
                'status'                 => $validated['status'],
                'meter_reading_code'     => $validated['meter_reading_code'] ?? null,
                'comment'                => $validated['comment'] ?? null,
                'consumption'            => $validated['current_reading'] && $previousReading
                    ? $validated['current_reading'] - $previousReading
                    : null,
                'photo_path'             => $photoPath,
                'latitude'               => $validated['latitude'] ?? null,
                'longitude'              => $validated['longitude'] ?? null,
                'reading_time'           => $readingTime,
                'synced_at'              => now(),
            ]);

            $this->recordFieldMeterNumber((int) $validated['account_id'], $validated['meter_number'] ?? null);

            DB::commit();

            Log::info('Reading synced successfully', [
                'reading_id'     => $reading->id,
                'account_number' => $validated['account_number'],
                'was_remapped'   => $remappedFrom !== null,
            ]);

            return response()->json([
                'success'    => true,
                'reading_id' => $reading->id,
                'message'    => 'Reading synced successfully',
            ]);
        } catch (Throwable $e) {
            DB::rollBack();

            if ($photoPath && Storage::disk('public')->exists($photoPath)) {
                Storage::disk('public')->delete($photoPath);
                Log::warning('Orphaned photo deleted', ['photo_path' => $photoPath]);
            }

            Log::error('Reading sync failed', [
                'account_number' => $validated['account_number'] ?? null,
                'error'          => $e->getMessage(),
                'line'           => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => app()->environment('production') ? 'Failed to sync reading' : $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a meter number captured in the field as the account's pending
     * new_meter_number, for the office to confirm (it appears in the accounts
     * "new meter number" export). meter_number itself is left to the ERP.
     *
     * Ignored when blank or identical to the meter number on record. A later
     * capture replaces an earlier pending value. Runs inside the reading's
     * transaction, so a failed upload saves neither.
     *
     * @param  int  $accountId  customer_accounts.id of the uploaded reading.
     * @param  string|null  $meterNumber  Value sent by the app, if any.
     */
    private function recordFieldMeterNumber(int $accountId, ?string $meterNumber): void
    {
        $meterNumber = trim((string) $meterNumber);

        if ($meterNumber === '') {
            return;
        }

        $account = CustomerAccount::find($accountId);

        if (! $account || strcasecmp((string) $account->meter_number, $meterNumber) === 0) {
            return;
        }

        $previous = $account->new_meter_number;

        $account->update(['new_meter_number' => $meterNumber]);

        Log::info('Field meter number recorded', [
            'csa_id'                    => auth()->id(),
            'account_number'            => $account->account_number,
            'meter_number'              => $account->meter_number,
            'new_meter_number'          => $meterNumber,
            'replaced_new_meter_number' => $previous,
        ]);
    }
}

// TODO: None
