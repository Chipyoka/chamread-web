<?php

namespace App\Exports;

use App\Models\BillingCycle;
use App\Models\CustomerAccount;
use App\Models\MeterReadingCode;
use App\Models\Reading;
use App\Models\Unmetered;
use Illuminate\Support\Collection;

/**
 * ERP meter reading file for one billing cycle: one row for every customer
 * account, in the same columns and styling as MeterReadingsExport.
 *
 * Each account's row comes from, in order:
 *   1. its metered reading in the cycle;
 *   2. otherwise its unmetered capture in the cycle (code, comment, CSA, time;
 *      no reading values);
 *   3. otherwise code 28 "Reading Not Picked", with the last known reading
 *      from earlier cycles as PREVIOUS_READING and no current reading.
 *
 * Used by Admin\MonthlyTemplateController::exportExcel() (ERP screen,
 * "Export Readings"). Loads the cycle's captures once and joins them in
 * memory, so the query count does not grow with the number of accounts.
 */
class CycleMeterReadingFileExport extends MeterReadingsExport
{
    /** meter_reading_codes.code used for accounts with nothing captured in the cycle. */
    public const NOT_PICKED_CODE = '28';

    /** Label used if code 28 is missing from meter_reading_codes. */
    private const NOT_PICKED_FALLBACK = '28 Reading Not Picked';

    public function __construct(private BillingCycle $billingCycle)
    {
        parent::__construct($billingCycle->id);
    }

    /**
     * One prepared row per account, ordered by account number.
     *
     * @return Collection<int, array<int, mixed>>
     */
    public function collection()
    {
        $cycleId = $this->billingCycle->id;

        $readings = Reading::with(['code', 'csa'])
            ->where('billing_cycle_id', $cycleId)
            ->orderBy('id')
            ->get()
            ->keyBy('account_id');

        $unmetered = Unmetered::with(['code', 'csa'])
            ->where('billing_cycle_id', $cycleId)
            ->orderBy('id')
            ->get()
            ->keyBy('account_id');

        // Latest earlier reading per account: ordered by cycle, keyBy keeps the last.
        $lastKnown = Reading::query()
            ->where('billing_cycle_id', '<', $cycleId)
            ->whereNotNull('current_reading')
            ->orderBy('billing_cycle_id')
            ->orderBy('id')
            ->toBase()
            ->get(['account_id', 'current_reading'])
            ->keyBy('account_id');

        $notPicked = MeterReadingCode::where('code', self::NOT_PICKED_CODE)->first();
        $notPickedLabel = $notPicked ? "{$notPicked->code} {$notPicked->name}" : self::NOT_PICKED_FALLBACK;

        return CustomerAccount::with('zone')
            ->orderBy('account_number')
            ->get()
            ->map(function (CustomerAccount $account) use ($readings, $unmetered, $lastKnown, $notPickedLabel) {
                if ($reading = $readings->get($account->id)) {
                    return $this->readingRow($account, $reading);
                }

                if ($entry = $unmetered->get($account->id)) {
                    return $this->accountRow($account, [
                        null, null, null,
                        $this->codeLabel($entry->code),
                        $entry->comment ?? '',
                        $entry->captured_at?->format('Y-m-d H:i:s') ?? '',
                        $entry->csa->name ?? '',
                        $entry->created_at?->format('Y-m-d H:i:s') ?? '',
                        $entry->updated_at?->format('Y-m-d H:i:s') ?? '',
                    ]);
                }

                return $this->accountRow($account, [
                    $lastKnown->get($account->id)?->current_reading,
                    null, null,
                    $notPickedLabel,
                    '', '', '', '', '',
                ]);
            });
    }

    /**
     * Rows are prepared in collection(); the parent's reading mapping does not apply.
     *
     * @param  array<int, mixed>  $row
     * @return array<int, mixed>
     */
    public function map($row): array
    {
        return $row;
    }

    /**
     * Row for an account with a metered reading in the cycle, matching
     * MeterReadingsExport::map().
     *
     * @return array<int, mixed>
     */
    private function readingRow(CustomerAccount $account, Reading $reading): array
    {
        return $this->accountRow($account, [
            $reading->previous_reading ?? 0,
            $reading->current_reading ?? 0,
            ($reading->current_reading ?? 0) - ($reading->previous_reading ?? 0),
            $this->codeLabel($reading->code),
            $reading->comment ?? '',
            $reading->reading_time ? (string) $reading->reading_time : '',
            $reading->csa->name ?? '',
            $reading->created_at?->format('Y-m-d H:i:s') ?? '',
            $reading->updated_at?->format('Y-m-d H:i:s') ?? '',
        ]);
    }

    /**
     * Account columns, then the given capture columns (PREVIOUS_READING ..
     * READING_TIME, CSA_NAME, CREATED_AT, UPDATED_AT) with BILLING_CYCLE in
     * its heading position.
     *
     * @param  array<int, mixed>  $capture  9 values: previous, current, consumption, code, comment, time, CSA, created, updated.
     * @return array<int, mixed>
     */
    private function accountRow(CustomerAccount $account, array $capture): array
    {
        [$previous, $current, $consumption, $code, $comment, $time, $csa, $created, $updated] = $capture;

        return [
            $account->account_number ?? '',
            $account->customer_name ?? '',
            $account->meter_number ?? '',
            $account->phone ?? '',
            $account->address ?? '',
            $account->zone->name ?? '',
            $account->zone->district ?? '',
            $previous,
            $current,
            $consumption,
            $code,
            $comment,
            $time,
            $csa,
            $this->billingCycle->name ?? '',
            $created,
            $updated,
        ];
    }

    /**
     * "CODE NAME" as in MeterReadingsExport, or '' when the code is unknown.
     */
    private function codeLabel(?MeterReadingCode $code): string
    {
        return $code?->code && $code?->name ? "{$code->code} {$code->name}" : '';
    }
}

// TODO: None
