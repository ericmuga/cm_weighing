<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** QA grading data for Business Central — the same rows and descriptions as QA > Grading V2. */
class QAGradingApiController extends Controller
{
    private const DENTITION = [1 => 'Full mouth', 2 => '3 pairs', 3 => '2 pairs', 4 => '1 pair', 5 => 'Milk Teeth'];
    private const FAT_COVER = [4 => 'Marbling', 1 => 'Good', 2 => 'Fair', 3 => 'Inadequate', 0 => 'None'];
    private const FAT_COLOR = [1 => 'Cream white', 3 => 'Light yellow', 2 => 'Deep yellow'];
    private const MEAT_COLOR = [1 => 'Bright red', 2 => 'Dark'];
    private const BRUISING = [0 => 'No Bruises', 1 => 'Mild', 3 => 'Severe', 4 => 'Detained', 5 => 'Condemned'];
    private const MUSCLE = [1 => 'Well finished', 2 => 'Fairly conformed', 3 => 'Poorly conformed'];
    private const CLASSIFICATION = [1 => 'Premium', 2 => 'High Grade', 3 => 'Commercial', 4 => 'Poor C', 5 => '1st Grade', 6 => '2nd Grade', 7 => 'Class R', 8 => 'FAQ', 9 => 'Standard', 10 => 'Condemned'];

    public function index(Request $request)
    {
        $data = $request->validate([
            'from_date' => 'required|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'receipt_no' => 'nullable|string',
            'vendor_no' => 'nullable|string',
            'per_page' => 'nullable|integer|min:1|max:1000',
        ]);

        $from = Carbon::parse($data['from_date'])->toDateString();
        $to = Carbon::parse($data['to_date'] ?? $data['from_date'])->toDateString();
        $receiptNos = $this->csv($data['receipt_no'] ?? null);
        $vendorNos = $this->csv($data['vendor_no'] ?? null);

        $page = DB::table('qa_grading as a')
            ->select('a.*', 'r.vendor_no', 'r.vendor_name', 'ct.description as item_description', 'sd.settlement_weight',
                'sd.classification_code as weigh_classification_code', 'gu.username as graded_by_name')
            ->join(DB::raw('(SELECT DISTINCT receipt_no, slaughter_date, vendor_no, vendor_name FROM receipts) as r'), function ($join) {
                $join->on('a.receipt_no', '=', 'r.receipt_no')
                    ->on('a.slaughter_date', '=', 'r.slaughter_date');
            })
            ->leftJoin('carcass_types as ct', 'a.item_code', '=', 'ct.code')
            ->leftJoin('users as gu', 'gu.id', '=', 'a.graded_by')
            // Matched on receipt_no + agg_no + weigh-in day, never item_code — see QAController::gradeV2().
            ->leftJoin('slaughter_data as sd', function ($join) {
                $join->on('sd.agg_no', '=', 'a.agg_no')
                    ->on('sd.receipt_no', '=', 'a.receipt_no')
                    ->on(DB::raw('CAST(sd.created_at AS DATE)'), '=', 'a.slaughter_date');
            })
            ->whereBetween(DB::raw('CAST(a.slaughter_date AS DATE)'), [$from, $to])
            ->when($receiptNos, fn ($q) => $q->whereIn('a.receipt_no', $receiptNos))
            ->when($vendorNos, fn ($q) => $q->whereIn('r.vendor_no', $vendorNos))
            ->orderBy('a.slaughter_date')
            ->orderBy('a.receipt_no')
            ->orderBy('a.agg_no')
            ->paginate($data['per_page'] ?? 500);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($row) => $this->present($row))->values(),
            'meta' => [
                'from_date' => $from,
                'to_date' => $to,
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    private function present(object $row): array
    {
        return [
            'id' => $row->id,
            'receipt_no' => $row->receipt_no,
            'agg_no' => $row->agg_no,
            'slaughter_date' => Carbon::parse($row->slaughter_date)->toDateString(),
            'vendor_no' => $row->vendor_no,
            'vendor_name' => $row->vendor_name,
            'item_code' => $row->item_code,
            'item_description' => $row->item_description,
            'settlement_weight' => $row->settlement_weight,
            'weigh_classification_code' => $row->weigh_classification_code,
            'dentition' => $row->dentition,
            'dentition_description' => self::DENTITION[$row->dentition] ?? null,
            'fat_cover' => $row->fat_cover,
            'fat_cover_description' => self::FAT_COVER[$row->fat_cover] ?? null,
            'fat_color' => $row->fat_color,
            'fat_color_description' => self::FAT_COLOR[$row->fat_color] ?? null,
            'meat_color' => $row->meat_color,
            'meat_color_description' => self::MEAT_COLOR[$row->meat_color] ?? null,
            'bruising' => $row->bruising,
            'bruising_description' => self::BRUISING[$row->bruising] ?? null,
            'muscle_conformation' => $row->muscle_conformation,
            'muscle_conformation_description' => self::MUSCLE[$row->muscle_conformation] ?? null,
            'qa_classification' => $row->qa_classification,
            'qa_classification_name' => self::CLASSIFICATION[$row->qa_classification] ?? null,
            'auto_classification' => $row->auto_classification,
            'classification_code' => $row->classification_code,
            'verdict1' => $row->verdict1,
            'verdict2' => $row->verdict2,
            'is_downgraded' => (bool) $row->is_downgraded,
            'dead_before_slaughter' => isset($row->dead_before_slaughter) ? (bool) $row->dead_before_slaughter : null,
            'narration' => $row->narration,
            'is_graded' => $row->graded_by !== null,
            'graded_by' => $row->graded_by,
            'graded_by_name' => $row->graded_by_name,
            'first_graded_at' => isset($row->first_graded_at) ? Carbon::parse($row->first_graded_at)->toDateTimeString() : null,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ];
    }

    /** "A, B" => ['A', 'B']; null when nothing was given so the filter is skipped. */
    private function csv(?string $raw): ?array
    {
        $values = array_values(array_filter(array_map('trim', explode(',', (string) $raw)), 'strlen'));

        return $values ?: null;
    }
}
