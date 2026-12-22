<?php

namespace App\Http\Controllers;

use App\Exports\QAGradingReportExport;
use App\Exports\SlaughterGradingReportExport;
use App\Models\CarcassGradingService;
use App\Models\Helpers;
use App\Models\GradingLock;
use App\Models\GradingSetting;
use App\Models\LambGradingService;
use App\Models\User;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

class QAController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, Helpers $helpers)
    {
        $title = "dashboard";

        // Today by default; ?date=YYYY-MM-DD shows a past day.
        $date = $this->selectedDate($request) ?? today();

        // Cached per date — the old single 'lined_up' key served one day's
        // figure for every date.
        $lined_up = Cache::remember('lined_up_' . $date->toDateString(), now()->addMinutes(120), function () use ($date) {
            return DB::table('receipts')
                ->whereDate('slaughter_date', $date)
                ->sum('receipts.received_qty');
        });

        $slaughtered = DB::table('slaughter_data')
            ->whereDate('created_at', $date)
            ->where('deleted', '!=', 1)
            ->count();

        // By slaughter_date, the same as the grading worksheet the "More info" link opens.
        $graded = DB::table('qa_grading')
            ->whereDate('slaughter_date', $date)
            ->whereNotNull('graded_by')
            ->count();

        return view('QA.dashboard', compact('title', 'helpers', 'lined_up', 'slaughtered', 'graded', 'date'));
    }

    /** A valid, non-future ?date=YYYY-MM-DD, or null when absent/invalid. */
    private function selectedDate(Request $request): ?\Carbon\Carbon
    {
        $raw = $request->query('date');
        if (!is_string($raw) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return null;
        }

        try {
            $date = \Carbon\Carbon::createFromFormat('Y-m-d', $raw)->startOfDay();
        } catch (\Exception $e) {
            return null;
        }

        // Carbon rolls impossible dates over (2026-02-30 -> 2026-03-02); reject them.
        if ($date->format('Y-m-d') !== $raw) {
            return null;
        }

        return $date->greaterThan(today()) ? today() : $date;
    }

    public function grade(Helpers $helpers)
    {
        $title = "Grading";

        $slaughter_data = DB::table('slaughter_data')
            ->whereDate('slaughter_data.created_at', today())
            ->leftJoin('carcass_types', 'slaughter_data.item_code', '=', 'carcass_types.code')
            ->select('slaughter_data.*', 'carcass_types.description AS item_name')
            ->orderBy('slaughter_data.created_at', 'DESC')
            ->get();

        $classifications = DB::table('fat_groups')
            ->select('code')
            ->get();

        return view('QA.grading', compact('title', 'helpers', 'slaughter_data', 'classifications'));
    }

    public function gradeV2(Request $request, Helpers $helpers)
    {
        $title = "Grading V2";

        // Worksheet covers yesterday + today so QA can finish carcasses that
        // spilled over. ?date=YYYY-MM-DD (from the dashboard) shows that one
        // day; the older ?day=today means the same for today.
        $status = in_array($request->query('status'), ['graded', 'pending'], true) ? $request->query('status') : null;
        $selectedDate = $this->selectedDate($request) ?? ($request->query('day') === 'today' ? today() : null);
        $singleDay = $selectedDate !== null;
        $metricsDate = $selectedDate ?? today();
        $fromDate = $selectedDate ?? today()->subDay();
        $toDate = $selectedDate ?? today();

        $grading_data = DB::table('qa_grading as a')
            ->select('a.*', 'b.vendor_no', 'ct.description', 'c.settlement_weight', 'c.agg_no as slaughter_agg_no', 'c.classification_code as weigh_classification_code', 'gu.username as graded_by_name')
            ->join(DB::raw('(SELECT DISTINCT receipt_no, slaughter_date, vendor_no FROM receipts) as b'), function ($join) {
                $join->on('a.receipt_no', '=', 'b.receipt_no')
                    ->on('a.slaughter_date', '=', 'b.slaughter_date');
            })
            ->leftJoin('carcass_types as ct', 'a.item_code', '=', 'ct.code')
            ->leftJoin('users as gu', 'gu.id', '=', 'a.graded_by')
            ->leftJoin('slaughter_data as c', function ($join) {
                // Deliberately NOT matched on item_code: it's computed
                // independently on each side (receipt-declared vs. what the
                // weigh-in operator actually selects) and can legitimately
                // differ when a carcass is reclassified at weigh-in. agg_no
                // is already unique per receipt_no per day, so that pair
                // alone is the correct — and more reliable — match key.
                $join->on('a.agg_no', '=', 'c.agg_no')
                    ->on('a.receipt_no', '=', 'c.receipt_no')
                    ->on(DB::raw('CAST(c.created_at AS DATE)'), '=', 'a.slaughter_date');
            })
            ->whereDate('a.slaughter_date', '>=', $fromDate)
            ->whereDate('a.slaughter_date', '<=', $toDate)
            ->when($status === 'graded', fn ($q) => $q->whereNotNull('a.graded_by'))
            ->when($status === 'pending', fn ($q) => $q->whereNull('a.graded_by'))
            ->orderBy('a.slaughter_date', 'desc')
            ->orderBy('a.created_at', 'asc')
            ->get()
            ->each(function ($row) {
                $row->waiting_for = $this->waitingParameters($row->item_code, [
                    'dentition' => $row->dentition, 'fat_cover' => $row->fat_cover, 'fat_color' => $row->fat_color,
                    'meat_color' => $row->meat_color, 'bruising' => $row->bruising, 'muscle' => $row->muscle_conformation,
                ], $row->graded_by !== null);
                $closes = GradingLock::closesAt($row);
                $row->locked = GradingLock::isLocked($row);
                $row->closes_at = $closes?->format('d-m-Y H:i');
            });

        // Every grade, regrade and reopening of the carcasses on the page, oldest first.
        $history = DB::table('qa_grading_history as h')
            ->leftJoin('users as u', 'u.id', '=', 'h.user_id')
            ->whereIn('h.qa_grading_id', function ($q) use ($fromDate, $toDate) {
                $q->select('id')->from('qa_grading')
                    ->whereDate('slaughter_date', '>=', $fromDate)
                    ->whereDate('slaughter_date', '<=', $toDate);
            })
            ->orderBy('h.id')
            ->select('h.qa_grading_id', 'h.action', 'h.qa_classification', 'h.dead_before_slaughter', 'h.narration', 'h.created_at', 'u.username')
            ->get()
            ->groupBy('qa_grading_id');
        $canReopen = GradingLock::canReopen(Auth::user()->username ?? null);
        $editMinutes = GradingLock::minutes();

        // Metrics bar is one day's numbers (the selected day, else today),
        // regardless of the status filter.
        $todayStats = DB::table('qa_grading')
            ->whereDate('slaughter_date', $metricsDate)
            ->selectRaw('COUNT(*) as total,
                SUM(CASE WHEN graded_by IS NOT NULL THEN 1 ELSE 0 END) as graded,
                SUM(CASE WHEN is_downgraded = 1 THEN 1 ELSE 0 END) as downgraded')
            ->first();
        $metrics = [
            'total' => (int) $todayStats->total,
            'graded' => (int) $todayStats->graded,
            'pending' => (int) $todayStats->total - (int) $todayStats->graded,
            'downgraded' => (int) $todayStats->downgraded,
            // Carcasses actually weighed that day (vs total = receipt placeholders)
            'weighed' => DB::table('slaughter_data')
                ->whereDate('created_at', $metricsDate)
                ->where('deleted', '!=', 1)
                ->count(),
        ];

        // Weighed carcasses with no matching qa_grading placeholder at all —
        // e.g. more animals were weighed against a receipt than its
        // received_qty declared. These never appear in $grading_data above
        // (it's driven FROM qa_grading), so they'd otherwise vanish silently.
        $unmatched_weighins = DB::table('slaughter_data as sd')
            ->whereDate('sd.created_at', '>=', $fromDate)
            ->whereDate('sd.created_at', '<=', $toDate)
            ->where('sd.deleted', '!=', 1)
            ->leftJoin('qa_grading as qg', function ($join) {
                $join->on('qg.agg_no', '=', 'sd.agg_no')
                    ->on('qg.receipt_no', '=', 'sd.receipt_no')
                    ->on('qg.slaughter_date', '=', DB::raw('CAST(sd.created_at AS DATE)'));
            })
            ->whereNull('qg.id')
            ->select('sd.receipt_no', 'sd.agg_no', 'sd.item_code', 'sd.vendor_no', 'sd.vendor_name', 'sd.settlement_weight', 'sd.created_at')
            ->get();

        $beefHeavyKg = GradingSetting::get('beef_max_weight');

        $classNames = self::CLASS_NAMES;

        return view('QA.grading-v2', compact('title', 'helpers', 'grading_data', 'unmatched_weighins', 'metrics', 'status', 'singleDay', 'metricsDate', 'beefHeavyKg', 'history', 'canReopen', 'editMinutes', 'classNames'));
    }

    /** QA classification id => name, as the grading page and report show it. */
    private const CLASS_NAMES = [1 => 'Premium', 2 => 'High Grade', 3 => 'Commercial', 4 => 'Poor C', 5 => '1st Grade', 6 => '2nd Grade', 7 => 'Class R', 8 => 'FAQ', 9 => 'Standard', 10 => 'Condemned'];

    /**
     * Reopen a locked carcass for another edit window. Approvers and IT users only; when an IT
     * user who is not also an approver does it, every approver is emailed.
     */
    public function reopenGrading(Request $request, int $id)
    {
        $user = Auth::user();
        abort_unless(GradingLock::canReopen($user->username ?? null), 403, 'Only the grading approvers or IT can reopen a carcass.');

        $row = DB::table('qa_grading')->where('id', $id)->first();
        abort_if($row === null, 404);

        $until = now()->addMinutes(GradingLock::minutes());
        if (GradingLock::isLocked($row)) {
            DB::transaction(function () use ($row, $until, $user) {
                DB::table('qa_grading')->where('id', $row->id)->update(['reopened_until' => $until]);
                $this->recordHistory($row->id, 'reopened', $row, $user->id);
            });

            if (! GradingLock::isApprover($user->username)) {
                $this->tellApprovers($row, $user, $until);
            }
        } else {
            $until = GradingLock::closesAt($row) ?? $until;
        }

        $message = "Carcass no. {$row->agg_no} ({$row->receipt_no}) can be graded until " . $until->format('H:i');
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $message, 'closes_at' => $until->format('d-m-Y H:i')]);
        }

        Toastr::success($message, 'Reopened');
        return back();
    }

    /** Email every approver that an IT user reopened a carcass. A mail failure never stops the reopening. */
    private function tellApprovers(object $row, User $by, \Carbon\Carbon $until): void
    {
        $emails = User::whereIn('username', config('grading.approvers', []))
            ->whereNotNull('email')->pluck('email')->filter()->unique()->values()->all();
        if (! $emails) {
            Log::warning("Carcass {$row->receipt_no}/{$row->agg_no} was reopened by {$by->username}, but no approver has an email address");

            return;
        }

        $grade = self::CLASS_NAMES[$row->qa_classification] ?? '--';
        $body = "{$by->username} (IT) reopened the grading of carcass no. {$row->agg_no}, receipt {$row->receipt_no}, "
            . 'slaughtered on ' . \Carbon\Carbon::parse($row->slaughter_date)->format('d-m-Y') . ".\n"
            . "Current grade: {$grade}.\n"
            . 'QA can change the grade until ' . $until->format('d-m-Y H:i') . ". Every change is listed under \"Graded by\" on the grading page.";

        try {
            Mail::to($emails)->send(new \App\Mail\GradingReopened("Grading reopened by IT: carcass {$row->agg_no}, receipt {$row->receipt_no}", $body));
        } catch (\Throwable $e) {
            Log::error('Could not email the grading approvers: ' . $e->getMessage());
        }
    }

    /** One line of a carcass's grading history, from the values it has now. */
    private function recordHistory(int $gradingId, string $action, object $values, ?int $userId): void
    {
        DB::table('qa_grading_history')->insert([
            'qa_grading_id' => $gradingId,
            'action' => $action,
            'qa_classification' => $values->qa_classification ?? null,
            'classification_code' => $values->classification_code ?? null,
            'dentition' => $values->dentition ?? null,
            'fat_cover' => $values->fat_cover ?? null,
            'fat_color' => $values->fat_color ?? null,
            'meat_color' => $values->meat_color ?? null,
            'bruising' => $values->bruising ?? null,
            'muscle_conformation' => $values->muscle_conformation ?? null,
            'dead_before_slaughter' => $values->dead_before_slaughter ?? null,
            'narration' => isset($values->narration) ? mb_substr((string) $values->narration, 0, 255) : null,
            'user_id' => $userId,
            'created_at' => now(),
        ]);
    }

    public function updateGrading(Request $request, Helpers $helpers)
    {
        try {
            // Same one-hour rule as the scorecard page: approvers and IT may still change an older grade.
            $gradedAt = DB::table('slaughter_data')->where('id', $request->item_id)->value('graded_at');
            if ($gradedAt && now()->greaterThanOrEqualTo(\Carbon\Carbon::parse($gradedAt)->addMinutes(GradingLock::minutes()))
                && ! GradingLock::canReopen(Auth::user()->username ?? null)) {
                Toastr::error("Carcass no. {$request->agg_no} was graded more than " . GradingLock::minutes() . ' minutes ago. Ask a grading approver to change it.', 'Locked');
                return back();
            }

            DB::transaction(function () use ($request, $helpers) {
                DB::table('slaughter_data')
                    ->where('id', $request->item_id)
                    ->update([
                        'fat_group' => $request->fat_group,
                        'narration' => $request->narration,
                        'grading_user' =>  Auth::id(),
                        'graded_at' => now(),
                    ]);
                $desc = 'new fat_group:' . $request->fat_group . ', narration: ' . $request->narration;

                $helpers->insertChangeDataLogs('slaughter_data', $request->item_id, '3', $desc);
            });

            Toastr::success("Carcass no. {$request->agg_no} graded successfully", 'Success');
            return redirect()->back();
        } catch (\Exception $e) {
            Toastr::error($e->getMessage(), 'Error!');
            Log::error($e->getMessage());
            return back();
        }
    }

    public function runGradingClasses()
    {
        $qa_graded = DB::table('qa_grading')
            ->whereDate('slaughter_date', today())
            ->select('receipt_no', 'agg_no', 'item_code', 'qa_classification')
            ->get();

        if ($qa_graded->isEmpty()) {
            app(\App\Http\Controllers\SlaughterController::class)->insertForQAGrading(today());

            $qa_graded = DB::table('qa_grading')
                ->whereDate('slaughter_date', today())
                ->select('receipt_no', 'agg_no', 'item_code', 'qa_classification')
                ->get();
        }

        // if ($qa_graded->isNotEmpty()) {
            // Combine receipt_no and agg_no into pairs — not item_code, which is
            // computed independently on each side (receipt-declared vs. what
            // weigh-in actually selects) and can legitimately differ.
            $combined_pairs = $qa_graded->map(function ($item) {
                return $item->receipt_no . '_' . $item->agg_no;
            });

            $slaughter_data = DB::table('slaughter_data as a')
                ->whereDate('a.created_at', today())
                ->whereIn(DB::raw("CONCAT(a.receipt_no, '_', a.agg_no)"), $combined_pairs)
                ->join('qa_grading as b', function ($join) {
                    $join->on('b.receipt_no', '=', 'a.receipt_no')
                        ->on('b.agg_no', '=', 'a.agg_no')
                        ->on('b.slaughter_date', '=', DB::raw('CAST(a.created_at AS DATE)'));
                })
                // Receipt numbers are reused on later days, so always match the day too
                ->leftJoin('receipts', function ($join) {
                    $join->on('a.receipt_no', '=', 'receipts.receipt_no')
                        ->on('receipts.slaughter_date', '=', 'b.slaughter_date');
                })
                ->select('b.id as grading_id', 'a.settlement_weight', 'a.receipt_no', 'a.agg_no', 'a.item_code', 'a.classification_code as weigh_classification_code', 'b.qa_classification', 'receipts.description as receipt_description')
                ->get();

            foreach ($slaughter_data as $d) {
                $classification = $d->qa_classification ?? $d->receipt_description;

                $class_type = $this->getClassificationCode($classification, $d->settlement_weight, $d->item_code);

                $this->updateClassificationCode((int) $d->grading_id, $d->qa_classification, $class_type, $d->weigh_classification_code);
            }


        return 1;
    }

    private function getClassificationCode($class_type, $settlement_weight, $item_code)
    {
        if ($settlement_weight <= 1 || empty($item_code)) {
            return '--';
        }

        switch ($item_code) {
            //lamb
            case 'BG1900':
                return $this->lambClassificationCode($class_type, (float) $settlement_weight);

            //Goat
            case 'BG1202':
                return 'GOATLCL'; // Direct return for goat classification

            default:
                break;
        }

        // Beef codes only — BG1900 (lamb) and BG1202 (goat) already returned above.
        // runGradingClasses() can pass the receipt description instead of a grade id.
        if (is_string($class_type) && !is_numeric($class_type)) {
            $class_type = match (true) {
                str_contains($class_type, 'High Grade') => 2,
                str_contains($class_type, 'Comm')       => 3,
                str_contains($class_type, 'Condemned')  => CarcassGradingService::CONDEMNED,
                default                                 => null,
            };
        }

        $qaRank = self::BEEF_GRADE_RANK[(int) $class_type] ?? null;
        if ($class_type === null || $qaRank === null) {
            return '**';
        }

        // Poor C and Condemned come from QA alone — weight doesn't apply.
        if ($qaRank <= 0) {
            return self::BEEF_CODE_BY_RANK[$qaRank];
        }

        $weightRank = $this->beefWeightRank((float) $settlement_weight);
        if ($weightRank === null) {
            return '**'; // above the top band — needs checking
        }

        // Weight can only pull the code down, never up: a Premium carcass
        // under 200kg gets the code its weight supports.
        return self::BEEF_CODE_BY_RANK[min($qaRank, $weightRank)];
    }

    /** Beef weight classes, same as weigh.blade.php's beefWeightClass(). */
    private const BEEF_CODE_BY_RANK = [
        5  => 'PG+200',  // 200-300kg
        4  => 'HG+170',  // 170-199.9kg
        3  => 'FAQ+150', // 150-169.9kg
        2  => 'STD+120', // 120-149.9kg
        1  => 'COMM',    // below 120kg
        0  => 'POORC',   // QA grade only, no weight band
        -1 => 'CONDEMNED',
    ];

    /** Lamb weigh-in codes, same as weigh.blade.php's lambWeightClass(). */
    private const LAMB_CODE_BY_RANK = [
        3 => 'LAMB-PMX', // Class 1: 15-35kg by default
        2 => 'LAMB-STD', // Class 2: 11-14.9kg, or above 35kg
        1 => 'LAMB-RTS', // Class R: below 11kg
        0 => 'CONDEMNED',
    ];

    /** QA lamb classification id => rank, best first. */
    private const LAMB_GRADE_RANK = [
        LambGradingService::CLASS_1   => 3,
        LambGradingService::CLASS_2   => 2,
        LambGradingService::CLASS_R   => 1,
        LambGradingService::CONDEMNED => 0,
    ];

    /** Weight bands from QA > Settings (GradingSetting); weigh.blade.php uses the same values. */
    private function lambWeightRank(float $weight): int
    {
        $s = GradingSetting::all();

        return match (true) {
            $weight > $s['lamb_max_weight']         => 2,
            $weight >= $s['lamb_class1_min_weight'] => 3,
            $weight >= $s['lamb_min_weight']        => 2,
            default                                 => 1,
        };
    }

    /**
     * QA's lamb code: QA's grade, pulled down to what the weight allows (same
     * rule as beef). Ungraded carcasses just get their weight's code.
     */
    private function lambClassificationCode($class_type, float $weight): string
    {
        $weightRank = $this->lambWeightRank($weight);
        $qaRank = is_numeric($class_type) ? (self::LAMB_GRADE_RANK[(int) $class_type] ?? null) : null;

        if ($qaRank === 0) {
            return self::LAMB_CODE_BY_RANK[0]; // condemned — weight doesn't apply
        }

        return self::LAMB_CODE_BY_RANK[$qaRank === null ? $weightRank : min($qaRank, $weightRank)];
    }

    private const PARAMETER_LABELS = [
        'dentition'  => 'Dentition',
        'fat_cover'  => 'Fat cover',
        'fat_color'  => 'Fat colour',
        'meat_color' => 'Meat colour',
        'bruising'   => 'Bruising',
        'muscle'     => 'Muscle',
    ];

    /**
     * Parameters QA still has to fill in before the scorecard can give a
     * final grade — only once QA has started (saved the carcass or set at
     * least one parameter), and not when a hard rule already decided it.
     * Empty when nothing is waiting or the item has no scorecard (goat).
     *
     * @return string[] labels, e.g. ['Fat colour', 'Muscle']
     */
    private function waitingParameters(?string $itemCode, array $attributes, bool $saved): array
    {
        $scorecard = $this->scorecardFor($itemCode);
        if (!$scorecard) {
            return [];
        }

        $result = $scorecard::compute($attributes, null);
        $started = $saved || count($result['missing']) < count($scorecard::POINTS);
        $decidedByRule = $result['classification'] !== null && $result['verdict1'] === null;

        if (!$started || !$result['missing'] || $decidedByRule) {
            return [];
        }

        return array_map(fn ($field) => self::PARAMETER_LABELS[$field] ?? $field, $result['missing']);
    }

    /** CarcassGradingService (beef) or LambGradingService, or null when neither scorecard applies. */
    private function scorecardFor(?string $itemCode): ?string
    {
        return match (true) {
            CarcassGradingService::appliesTo($itemCode) => CarcassGradingService::class,
            LambGradingService::appliesTo($itemCode)    => LambGradingService::class,
            default                                     => null,
        };
    }

    /** Weight bands from QA > Settings > Beef; weigh.blade.php uses the same values. */
    private function beefWeightRank(float $weight): ?int
    {
        $s = GradingSetting::all();

        return match (true) {
            // Over the ceiling still counts as the top band (graded, marked heavy).
            $weight >= $s['beef_premium_min_weight']   => 5,
            $weight >= $s['beef_highgrade_min_weight'] => 4,
            $weight >= $s['beef_faq_min_weight']       => 3,
            $weight >= $s['beef_standard_min_weight']  => 2,
            default                                    => 1,
        };
    }

    /**
     * A carcass is "downgraded" when the QA-decided classification's expected
     * code family doesn't include the code the carcass was assessed at when it
     * was weighed in — i.e. QA's final grade disagrees with (is lower/higher
     * than) what intake expected. $referenceCode MUST be that independent,
     * pre-QA weigh-time code (slaughter_data.classification_code) — comparing
     * against a code generated from $classification itself is circular, since
     * getClassificationCode()'s High Grade/Commercial branches cover every
     * possible weight and its Premium/Poor C/lamb branches are fixed strings,
     * so a self-generated code would always "match" and never flag a downgrade.
     */
    private function computeIsDowngraded(int $classification, ?string $referenceCode): ?int
    {
        if ($referenceCode === null || $referenceCode === '' || $referenceCode === '--') {
            return null;
        }

        // Only a QA grade BELOW what intake expected is a downgrade. A QA
        // grade at or above it (e.g. Premium on a carcass weighed in as
        // HG+170) is not. The weigh-in code tells us lamb vs beef, since
        // Condemned (10) is shared by both.
        if (str_starts_with($referenceCode, 'LAMB-')) {
            $qaRank = self::LAMB_GRADE_RANK[$classification] ?? null;
            // LAMB-PRM was the old edit screen's name for LAMB-PMX.
            $weighRank = $referenceCode === 'LAMB-PRM' ? 3 : array_search($referenceCode, self::LAMB_CODE_BY_RANK, true);
            $weighRank = $weighRank === false ? null : $weighRank;
        } else {
            $qaRank = self::BEEF_GRADE_RANK[$classification] ?? null;
            $weighRank = $this->weighCodeRank($referenceCode);
        }
        if ($qaRank === null || $weighRank === null) {
            return null;
        }

        return $qaRank < $weighRank ? 1 : 0;
    }

    /**
     * QA classification id => rank, best first. FAQ and Standard sit between
     * High Grade and Commercial, matching CarcassGradingService's tiers.
     */
    private const BEEF_GRADE_RANK = [
        1  => 5, // Premium
        2  => 4, // High Grade
        8  => 3, // FAQ
        9  => 2, // Standard
        3  => 1, // Commercial
        4  => 0, // Poor C
        10 => -1, // Condemned
    ];

    /**
     * Rank of the weight band a weigh-in code stands for. Covers the current
     * codes plus the retired ones (STDB-119, STDA-149, HG+160, CG*, FAQ+160)
     * so older carcasses still resolve if they're re-synced.
     */
    private function weighCodeRank(string $code): ?int
    {
        $rank = array_search($code, self::BEEF_CODE_BY_RANK, true);
        if ($rank !== false) {
            return $rank;
        }

        return match (true) {
            $code === 'STDA-149'                                 => 2,
            in_array($code, ['HG+160', 'FAQ+160'], true)         => 3,
            $code === 'STDB-119', str_starts_with($code, 'CG')   => 1,
            $code === 'Poor C'                                   => 0,
            default                                              => null,
        };
    }

    /**
     * Recompute and persist is_downgraded for one carcass. Call this
     * whenever either side of the comparison could have just changed — QA
     * saving/changing a grade, or a weigh-in being recorded/edited — in
     * whichever order they happen to occur. Silent (no-op, returns null)
     * until BOTH the QA classification and the weigh-in classification_code
     * exist; that's deliberate, not a bug: there's nothing to compare yet.
     */
    public function syncIsDowngraded(string $receipt_no, int $agg_no, ?string $day = null): ?int
    {
        $grading = DB::table('qa_grading')
            ->where('receipt_no', $receipt_no)
            ->where('agg_no', $agg_no)
            ->when($day, fn ($q) => $q->whereDate('slaughter_date', $day))
            ->orderByDesc('slaughter_date')
            ->first(['id', 'qa_classification', 'slaughter_date']);

        if (!$grading || $grading->qa_classification === null) {
            return null; // QA hasn't graded this carcass yet
        }

        $weighClassificationCode = DB::table('slaughter_data')
            ->where('receipt_no', $receipt_no)
            ->where('agg_no', $agg_no)
            ->whereDate('created_at', $grading->slaughter_date)
            ->value('classification_code');

        if (!$weighClassificationCode) {
            return null; // not weighed yet
        }

        $isDowngraded = $this->computeIsDowngraded((int) $grading->qa_classification, $weighClassificationCode);
        if ($isDowngraded !== null) {
            DB::table('qa_grading')->where('id', $grading->id)->update(['is_downgraded' => $isDowngraded]);
        }

        return $isDowngraded;
    }

    /**
     * Recompute and persist the system's auto-grade suggestion for one
     * carcass once its settlement weight becomes known or changes — weight
     * is now mandatory to finalize a beef auto-grade (see
     * CarcassGradingService), so grading done before the weigh-in only
     * produces a provisional, awaiting_weight suggestion until this runs.
     * Call this alongside syncIsDowngraded() wherever slaughter_data's
     * settlement_weight is written. Silent no-op if QA hasn't graded this
     * carcass yet, or it isn't beef.
     */
    public function recomputeAutoGrading(string $receipt_no, int $agg_no, ?string $day = null): void
    {
        $grading = DB::table('qa_grading')
            ->where('receipt_no', $receipt_no)
            ->where('agg_no', $agg_no)
            ->when($day, fn ($q) => $q->whereDate('slaughter_date', $day))
            ->orderByDesc('slaughter_date')
            ->first();

        $scorecard = $grading ? $this->scorecardFor($grading->item_code) : null;
        if (!$scorecard) {
            return;
        }

        // Nothing graded yet — nothing to recompute.
        if ($grading->dentition === null && $grading->fat_cover === null
            && $grading->fat_color === null && $grading->meat_color === null
            && $grading->bruising === null && $grading->muscle_conformation === null) {
            return;
        }

        $settlementWeight = DB::table('slaughter_data')
            ->where('agg_no', $agg_no)
            ->where('receipt_no', $receipt_no)
            ->whereDate('created_at', $grading->slaughter_date)
            ->value('settlement_weight');

        $autoGrading = $scorecard::compute([
            'dentition' => $grading->dentition,
            'fat_cover' => $grading->fat_cover,
            'fat_color' => $grading->fat_color,
            'meat_color' => $grading->meat_color,
            'bruising' => $grading->bruising,
            'muscle' => $grading->muscle_conformation,
        ], $settlementWeight !== null ? (float) $settlementWeight : null);

        $classificationCode = $grading->qa_classification !== null
            ? $this->getClassificationCode($grading->qa_classification, $settlementWeight, $grading->item_code)
            : $grading->classification_code;

        DB::table('qa_grading')->where('id', $grading->id)->update([
            'verdict1' => $autoGrading['verdict1'],
            'verdict2' => $autoGrading['verdict2'],
            'auto_classification' => $autoGrading['classification'] !== null
                ? $scorecard::label($autoGrading['classification'])
                : null,
            'is_indeterminate' => $autoGrading['is_indeterminate'],
            'awaiting_weight' => $autoGrading['awaiting_weight'],
            'classification_code' => $classificationCode,
            'classification_source' => ($grading->qa_classification !== null && $autoGrading['classification'] !== null)
                ? (((int) $grading->qa_classification === (int) $autoGrading['classification']) ? 'auto' : 'manual')
                : null,
        ]);
    }

    private function updateClassificationCode(int $gradingId, $qaClassification, string $classType, ?string $weighClassificationCode): void
    {
        $changes = ['classification_code' => $classType];

        if ($qaClassification) {
            $isDowngraded = $this->computeIsDowngraded((int) $qaClassification, $weighClassificationCode);
            if ($isDowngraded !== null) {
                $changes['is_downgraded'] = $isDowngraded;
            }
        }

        DB::table('qa_grading')->where('id', $gradingId)->update($changes);
    }

    public function updateGradingV2(Request $request, Helpers $helpers)
    {
        // A condemned carcass must say whether the animal was dead before slaughter.
        $condemned = (int) $request->fat_group === CarcassGradingService::CONDEMNED;
        if ($condemned && ! in_array((string) $request->dead_before_slaughter, ['0', '1'], true)) {
            $message = 'Condemned: please answer whether the animal was dead before slaughter.';
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }
            Toastr::error($message, 'Error!');
            return back();
        }
        $deadBeforeSlaughter = $condemned ? (int) $request->dead_before_slaughter : null;

        try {
            $autoGrading = [
                'verdict1' => null,
                'verdict2' => null,
                'classification' => null,
                'is_indeterminate' => false,
                'awaiting_weight' => false,
            ];
            $classificationCode = null;
            $receiptNo = null;
            $aggNo = null;
            $day = null;

            $scorecard = null;
            $itemCode = null;

            DB::transaction(function () use ($request, $helpers, $deadBeforeSlaughter, &$autoGrading, &$classificationCode, &$receiptNo, &$aggNo, &$day, &$scorecard, &$itemCode) {
                $existing = DB::table('qa_grading')->where('id', $request->item_id)->lockForUpdate()->first();
                if ($existing && GradingLock::isLocked($existing)) {
                    abort(423, "Carcass no. {$existing->agg_no} was locked at " . GradingLock::closesAt($existing)->format('H:i')
                        . '. Ask a grading approver to reopen it.');
                }
                $itemCode = $existing->item_code ?? null;
                $receiptNo = $existing->receipt_no ?? null;
                $aggNo = $existing->agg_no ?? null;
                $day = $existing ? \Carbon\Carbon::parse($existing->slaughter_date)->toDateString() : null;

                $settlementWeight = null;
                if ($existing) {
                    // Matched on agg_no + receipt_no only — not item_code, which
                    // is computed independently on each side and can legitimately
                    // differ if the carcass was reclassified at weigh-in.
                    $settlementWeight = DB::table('slaughter_data')
                        ->where('agg_no', $existing->agg_no)
                        ->where('receipt_no', $existing->receipt_no)
                        ->whereDate('created_at', $existing->slaughter_date)
                        ->value('settlement_weight');
                }

                // Beef (BG1021) and lamb (BG1900) have scorecards; goat keeps
                // the manual flow.
                $scorecard = $existing ? $this->scorecardFor($existing->item_code) : null;
                if ($scorecard) {
                    $autoGrading = $scorecard::compute([
                        'dentition' => $request->dentition,
                        'fat_cover' => $request->fat_cover,
                        'fat_color' => $request->fat_color,
                        'meat_color' => $request->meat_color,
                        'bruising' => $request->bruising,
                        'muscle' => $request->muscle,
                    ], $settlementWeight !== null ? (float) $settlementWeight : null);
                }

                // Classification code (SKU string, e.g. "HG+170") used to only get
                // filled in later by the separate "Generate Classifications" bulk
                // step — computed here instead so it's available immediately.
                if ($existing) {
                    $classificationCode = $this->getClassificationCode($request->fat_group, $settlementWeight, $existing->item_code);
                }

                DB::table('qa_grading')
                    ->where('id', $request->item_id)
                    ->update([
                        'qa_classification' => $request->fat_group, //qa grade
                        'classification_code' => $classificationCode, //computed classification code
                        'narration' => $request->narration,
                        'dentition' => $request->dentition,
                        'fat_cover' => $request->fat_cover,
                        'fat_color' => $request->fat_color,
                        'meat_color' => $request->meat_color,
                        'bruising' => $request->bruising,
                        'muscle_conformation' => $request->muscle,
                        'dead_before_slaughter' => $deadBeforeSlaughter,
                        'graded_by' => Auth::id(),
                        'first_graded_at' => $existing && $existing->first_graded_at ? $existing->first_graded_at : now(),
                        // Shadow mode: record what the scorecard computed alongside
                        // whatever QA actually saved, without overriding their choice.
                        'verdict1' => $autoGrading['verdict1'],
                        'verdict2' => $autoGrading['verdict2'],
                        // Stored as the grade name itself (e.g. "High Grade"),
                        // not the ID — reads directly, no LABELS lookup needed.
                        'auto_classification' => $autoGrading['classification'] !== null
                            ? $scorecard::label($autoGrading['classification'])
                            : null,
                        'is_indeterminate' => $autoGrading['is_indeterminate'],
                        'awaiting_weight' => $autoGrading['awaiting_weight'],
                        'classification_source' => $autoGrading['classification'] !== null
                            ? (((int) $request->fat_group === (int) $autoGrading['classification']) ? 'auto' : 'manual')
                            : null,
                    ]);

                $desc = 'new fat_group:' . $request->fat_group . ', narration: ' . $request->narration;
                $helpers->insertChangeDataLogs('qa_grading', $request->item_id, '3', $desc);

                if ($existing) {
                    $saved = DB::table('qa_grading')->where('id', $existing->id)->first();
                    $this->recordHistory($existing->id, $existing->graded_by === null ? 'graded' : 'regraded', $saved, Auth::id());
                }
            });

            // Recompute is_downgraded now that QA's classification is saved —
            // stays silent (null) if the weigh-in isn't recorded yet.
            $isDowngraded = $receiptNo !== null ? $this->syncIsDowngraded($receiptNo, (int) $aggNo, $day) : null;

            if ($request->ajax()) {
                return response()->json([
                    'success'          => true,
                    'message'          => "Carcass no. {$request->agg_no} graded successfully",
                    'is_downgraded'    => $isDowngraded,
                    'graded_by'        => Auth::user()->username,
                    'graded_at'        => now()->format('d-m-Y H:i'),
                    'dead_before_slaughter' => $deadBeforeSlaughter,
                    'auto_classification'      => $autoGrading['classification'],
                    'auto_classification_label' => $scorecard ? $scorecard::label($autoGrading['classification']) : '--',
                    'is_indeterminate' => $autoGrading['is_indeterminate'],
                    'awaiting_weight'  => $autoGrading['awaiting_weight'],
                    'verdict1'         => $autoGrading['verdict1'],
                    'verdict2'         => $autoGrading['verdict2'],
                    'waiting_for'      => $this->waitingParameters($itemCode, [
                        'dentition' => $request->dentition, 'fat_cover' => $request->fat_cover, 'fat_color' => $request->fat_color,
                        'meat_color' => $request->meat_color, 'bruising' => $request->bruising, 'muscle' => $request->muscle,
                    ], true),
                ]);
            }

            Toastr::success("Carcass no. {$request->agg_no} graded successfully", 'Success');
            return redirect()->back();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
            }

            Toastr::error($e->getMessage(), 'Locked');
            return back();
        } catch (\Exception $e) {
            Log::error($e->getMessage());

            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }

            Toastr::error($e->getMessage(), 'Error!');
            return back();
        }
    }

    public function qaGradingReportExport(Request $request)
    {
        [$from, $to] = $this->reportDates($request);
        $vendorNos = $this->parseVendorNos($request->vendor_no);

        $dentitionMap  = [1 => 'Full mouth', 2 => '3 pairs', 3 => '2 pairs', 4 => '1 pair', 5 => 'Milk Teeth'];
        $fatCoverMap   = [4 => 'Marbling', 1 => 'Good', 2 => 'Fair', 3 => 'Inadequate', 0 => 'None'];
        $fatColorMap   = [1 => 'Cream white', 3 => 'Light yellow', 2 => 'Deep yellow'];
        $meatColorMap  = [1 => 'Bright red', 2 => 'Dark'];
        $bruisingMap   = [0 => 'No Bruises', 1 => 'Mild', 3 => 'Severe', 4 => 'Detained', 5 => 'Condemned'];
        $muscleMap     = [1 => 'Well finished', 2 => 'Fairly conformed', 3 => 'Poorly conformed'];
        $classMap      = [1 => 'Premium', 2 => 'High Grade', 3 => 'Commercial', 4 => 'Poor C', 5 => '1st Grade', 6 => '2nd Grade', 7 => 'Class R', 8 => 'FAQ', 9 => 'Standard', 10 => 'Condemned'];

        $rows = DB::table('qa_grading as a')
            ->join(DB::raw('(SELECT DISTINCT receipt_no, slaughter_date, vendor_no, vendor_name FROM receipts) as r'), function ($join) {
                $join->on('a.receipt_no', '=', 'r.receipt_no')
                     ->on('a.slaughter_date', '=', 'r.slaughter_date');
            })
            // Deliberately NOT matched on item_code — see gradeV2()'s join for why.
            ->leftJoin('slaughter_data as sd', function ($join) {
                $join->on('sd.agg_no', '=', 'a.agg_no')
                     ->on('sd.receipt_no', '=', 'a.receipt_no')
                     ->on(DB::raw('CAST(sd.created_at AS DATE)'), '=', 'a.slaughter_date');
            })
            ->leftJoin('users as gu', 'gu.id', '=', 'a.graded_by')
            ->whereBetween(DB::raw('CAST(a.slaughter_date AS DATE)'), [$from, $to])
            ->when($vendorNos, fn ($q) => $q->whereIn('r.vendor_no', $vendorNos))
            ->orderBy('a.receipt_no')->orderBy('a.agg_no')
            ->select('r.vendor_no', 'r.vendor_name', 'a.receipt_no', 'a.agg_no',
                     'sd.settlement_weight', 'a.dentition', 'a.fat_cover', 'a.fat_color',
                     'a.meat_color', 'a.bruising', 'a.muscle_conformation', 'a.qa_classification',
                     'sd.classification_code as weigh_classification_code', 'a.auto_classification', 'a.verdict1', 'a.verdict2',
                     'a.narration', 'a.dead_before_slaughter', 'gu.username as graded_by_name', 'a.first_graded_at')
            ->get()
            ->map(fn($row) => [
                $row->vendor_no,
                $row->vendor_name,
                $row->receipt_no,
                $row->agg_no,
                $row->settlement_weight !== null ? number_format($row->settlement_weight, 2) : '--',
                $dentitionMap[$row->dentition]         ?? '--',
                $fatCoverMap[$row->fat_cover]          ?? '--',
                $fatColorMap[$row->fat_color]          ?? '--',
                $meatColorMap[$row->meat_color]        ?? '--',
                $bruisingMap[$row->bruising]           ?? '--',
                $muscleMap[$row->muscle_conformation]  ?? '--',
                $classMap[$row->qa_classification]        ?? '--',
                // Weigh-in code (slaughter_data), same source as grading-v2's
                // "Weight Classification" column — not qa_grading's QA-derived
                // code, which is '--'/'**' until regenerated after weigh-in.
                $row->weigh_classification_code        ?? '--',
                // System (auto-computed) grade, shown alongside QA's own call
                // for now — kept until QA vs. system grading is streamlined.
                $row->auto_classification              ?? '--',
                // Raw scorecard scores behind the system grade — verdict1 is
                // the visual-attribute point sum, verdict2 adds the weight
                // tier. Requested by UAT to help trace HighGrade/FAQ ties.
                $row->verdict1                          ?? '--',
                $row->verdict2                          ?? '--',
                trim(($row->dead_before_slaughter ? 'Dead before slaughter. ' : '') . ($row->narration ?? '')),
                $row->graded_by_name                    ?? '',
                $row->first_graded_at ? \Carbon\Carbon::parse($row->first_graded_at)->format('d-m-Y H:i') : '',
            ]);

        return Excel::download(new QAGradingReportExport($rows), "QA-Grading-Report-{$from}-to-{$to}.xlsx");
    }

    /**
     * Parses a free-text, comma-separated vendor number filter (e.g.
     * "BT00995, BT01137") into a clean array, or null when nothing was
     * entered — the caller then skips the whereIn filter entirely.
     */
    private function parseVendorNos(?string $raw): ?array
    {
        if (!$raw) {
            return null;
        }

        $vendorNos = collect(explode(',', $raw))
            ->map(fn ($v) => trim($v))
            ->filter()
            ->values()
            ->all();

        return $vendorNos ?: null;
    }

    public function slaughterGradingReportExport(Request $request)
    {
        [$from, $to] = $this->reportDates($request);
        $vendorNos = $this->parseVendorNos($request->vendor_no);

        // Pre-aggregate CDW per (receipt_no, item_code) to prevent row multiplication
        // when joined against qa_grading's many rows.
        $rows = DB::table('qa_grading as a')
            ->join(
                // receipts holds one row per receipt line; roll the lines up to
                // one row per receipt and day first, so carcasses on a
                // multi-line receipt are counted once and received_qty is the
                // receipt's total.
                DB::raw('(SELECT receipt_no, slaughter_date, MAX(vendor_no) AS vendor_no, MAX(vendor_name) AS vendor_name,
                                 SUM(received_qty) AS received_qty
                          FROM receipts
                          GROUP BY receipt_no, slaughter_date) as r'),
                function ($join) {
                    $join->on('a.receipt_no', '=', 'r.receipt_no')
                         ->on('a.slaughter_date', '=', 'r.slaughter_date');
                }
            )
            ->leftJoin(
                // Sum CDW once per (receipt_no, item_code) — scoped to the same date
                // range as the outer filter so historical re-entries don't inflate totals.
                DB::raw("(SELECT receipt_no, item_code, ROUND(SUM(settlement_weight), 2) AS cdw
                          FROM slaughter_data
                          WHERE (deleted IS NULL OR deleted != 1)
                            AND CAST(created_at AS DATE) BETWEEN '{$from}' AND '{$to}'
                          GROUP BY receipt_no, item_code) AS sd"),
                function ($join) {
                    $join->on('a.receipt_no', '=', 'sd.receipt_no')
                         ->on('a.item_code', '=', 'sd.item_code');
                }
            )
            ->whereBetween(DB::raw('CAST(a.slaughter_date AS DATE)'), [$from, $to])
            ->when($vendorNos, fn ($q) => $q->whereIn('r.vendor_no', $vendorNos))
            ->groupBy('r.vendor_no', 'r.vendor_name', 'a.receipt_no', 'r.received_qty')
            ->orderBy('a.receipt_no')
            ->select(
                'r.vendor_no', 'r.vendor_name', 'a.receipt_no',
                'r.received_qty',                               // source-of-truth from receipts
                DB::raw('MAX(sd.cdw) AS total_cdw'),            // unique per receipt after pre-agg
                DB::raw('SUM(CASE WHEN a.qa_classification = 1 THEN 1 ELSE 0 END) as premium'),
                DB::raw('SUM(CASE WHEN a.qa_classification = 2 THEN 1 ELSE 0 END) as high_grade'),
                DB::raw('SUM(CASE WHEN a.qa_classification = 8 THEN 1 ELSE 0 END) as faq'),
                DB::raw('SUM(CASE WHEN a.qa_classification = 9 THEN 1 ELSE 0 END) as standard'),
                DB::raw('SUM(CASE WHEN a.qa_classification = 3 THEN 1 ELSE 0 END) as commercial'),
                DB::raw('SUM(CASE WHEN a.qa_classification = 4 THEN 1 ELSE 0 END) as poor_c'),
                DB::raw('SUM(CASE WHEN a.qa_classification = 10 THEN 1 ELSE 0 END) as condemned'),
                DB::raw('SUM(CASE WHEN a.qa_classification = 5 THEN 1 ELSE 0 END) as first_grade'),
                DB::raw('SUM(CASE WHEN a.qa_classification = 6 THEN 1 ELSE 0 END) as second_grade'),
                DB::raw('SUM(CASE WHEN a.qa_classification = 7 THEN 1 ELSE 0 END) as class_r'),
                DB::raw('SUM(CASE WHEN a.is_downgraded = 1 THEN 1 ELSE 0 END) as downgraded_count')
            )
            ->get()
            ->map(fn($row) => [
                $row->vendor_no, $row->vendor_name, $row->receipt_no,
                $row->received_qty, $row->total_cdw,
                $row->premium, $row->high_grade, $row->faq, $row->standard,
                $row->commercial, $row->poor_c, $row->condemned,
                $row->first_grade, $row->second_grade, $row->class_r,
                $row->downgraded_count,
            ]);

        return Excel::download(new SlaughterGradingReportExport($rows), "Slaughter-Grading-Summary-{$from}-to-{$to}.xlsx");
    }
}
