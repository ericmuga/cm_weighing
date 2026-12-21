<?php

namespace App\Http\Controllers;

use App\Events\ReceiptsUploadCompleted;
use App\Exports\OffalsDataExport;
use App\Exports\OffalsDataExportSummary;
use App\Exports\SlaughterSummaryExport;
use App\Models\Customer;
use App\Models\Helpers;
use App\Models\Item;
use App\Models\Offal;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Dflydev\DotAccessData\Data;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;

class SlaughterController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Helpers $helpers)
    {
        $title = "dashboard";

        $lined_up = Cache::remember('lined_up', now()->addMinutes(120), function () {
            return DB::table('receipts')
                ->whereDate('slaughter_date', today())
                ->sum('receipts.received_qty');
        });

        $slaughtered = DB::table('slaughter_data')
            ->whereDate('created_at', today())
            ->where('deleted', '!=', 1)
            ->count();

        $total_weight = DB::table('slaughter_data')
            ->whereDate('created_at', today())
            ->where('deleted', '!=', 1)
            ->sum('slaughter_data.total_net');

        return view('slaughter.dashboard', compact('title', 'helpers', 'lined_up', 'slaughtered', 'total_weight'));
    }

    public function weigh(Helpers $helpers)
    {
        $title = "weigh";

        $configs = Cache::remember('weigh_configs', now()->addMinutes(120), function () {
            return DB::table('scale_configs')
                ->where('scale', 'Scale 1')
                ->where('section', 'slaughter')
                ->select('tareweight', 'comport')
                ->get()->toArray();
        });

        $receipts = Cache::remember('weigh_receipts', now()->addMinutes(120), function () {
            return DB::table('receipts')
                ->whereDate('slaughter_date', today())
                ->select('receipt_no', 'vendor_name')
                ->get();
        });

        $slaughter_data = DB::table('slaughter_data')
            ->whereDate('slaughter_data.created_at', today())
            ->where('slaughter_data.deleted', '!=', 1)
            ->leftJoin('carcass_types', 'slaughter_data.item_code', '=', 'carcass_types.code')
            ->select('slaughter_data.*', 'carcass_types.description')
            ->orderBy('slaughter_data.created_at', 'ASC')
            ->get();

        return view('slaughter.weigh', compact('title', 'configs', 'receipts', 'helpers', 'slaughter_data'));
    }

    public function viewFarmersReport(Helpers $helpers)
    {
        $title = "farmers_view";

        $slaughter_data = DB::table('slaughter_data')
            ->whereDate('slaughter_data.created_at', today())
            ->where('slaughter_data.deleted', '!=', 1)
            ->leftJoin('carcass_types', 'slaughter_data.item_code', '=', 'carcass_types.code')
            ->select('slaughter_data.*', 'carcass_types.description')
            ->orderBy('slaughter_data.created_at', 'ASC')
            ->get();

        return view('slaughter.farmers-view', compact('title',  'helpers', 'slaughter_data'));
    }

    public function weighOffals(Helpers $helpers, $customer = null) {
        $title = "Offals";

        $offals_products = Item::where('category', 'cm-offals')->get();

        $customers = Customer::where('active', 1)->get();

        $configs = DB::table('scale_configs')->where('section', 'offals')->get();
        // dd($configs);

        $entries = Offal::leftJoin('users', 'offals.user_id', '=', 'users.id')
            ->leftJoin('customers', 'offals.customer_id', '=', 'customers.id')
            ->join('items', 'offals.product_code', '=', 'items.code')
            ->where('offals.archived', 0)
            ->select('offals.*', 'users.username', 'customers.name AS customer_name', 'customers.customer_code', 'items.description AS product_name')
            ->orderBy('offals.created_at', 'DESC')
            ->when($customer, function ($query, $customer) {
                return $query->where('offals.customer_id', $customer);
            })
            ->when(in_array(
                strtolower((string) Session::get('auth_username', '')),
                config('offals.extended_history_users', []),
                true
            ),
                function ($query) {
                    return $query->whereDate('offals.created_at', '>=', today()->subDays(4));
                },
                function ($query) {
                    return $query->whereDate('offals.created_at', '>=', today()->subDays(1));
                }
            )
            ->get();

        $entryCustomers = $entries->pluck('customer_id', 'customer_name')->unique();

        return view('slaughter.weigh_offals', compact('title', 'customers', 'entryCustomers', 'configs', 'offals_products', 'entries', 'helpers'));
    }

    public function saveOffalsWeights(Request $request, Helpers $helpers) {
        $manual_weight = 0;
        if ($request->manual_weight == 'on') {
            $manual_weight = 1;
        }
        // dd($request->all());
        try {
            Offal::create([
                'customer_id' => $request->weigh_customer_id,
                'product_code'=> $request->weigh_product_code,
                'scale_reading'=> $request->reading,
                'net_weight'=> $request->net_weight,
                'is_manual'=> $manual_weight,
                'grade' => $request->grade,
                'user_id' => Auth::id(),
            ]);

            Toastr::success('Offal weight saved successfully', 'Success');
            return redirect()->back()->withInput();

        } catch (\Exception $e) {
            Log::error($e->getMessage());
            Toastr::error($e->getMessage(), 'Error!');
            return redirect()->back()->withInput();
        }
    }

    public function updateOffals(Request $request) {
        try {
            if (Offal::where('id', $request->id)->where('published', 1)->exists()) {
                Toastr::error('Cannot update published offal weight', 'Error!');
                return redirect()->back();
            }
            Offal::where('id', $request->id)->update([
                'customer_id' => $request->customer_id,
                'updated_by' => Auth::id(),
            ]);

            Toastr::success('Offal weight updated successfully', 'Success');
            return redirect()->back();
        } catch (\Exception $e) {
            Log::error($e->getMessage());
            Toastr::error($e->getMessage(), 'Error!');
            return redirect()->back();
        }
    }

    public function archiveOffals(Request $request) {
        try {
            if (Offal::where('id', $request->id)->where('published', 1)->exists()) {
                Toastr::error('Cannot delete published offal weight', 'Error!');
                return redirect()->back();
            }
            Offal::where('id', $request->id)->update(['archived' => 1]);
            Toastr::success('Offal weight deleted successfully', 'Success');
            return redirect()->back();
        } catch (\Exception $e) {
            Log::error($e->getMessage());
            Toastr::error($e->getMessage(), 'Error!');
            return redirect()->back();
        }
    }

    public function publishOffals(Request $request) {
        try {
            if (empty($request->entries) || !is_array($request->entries)) {
                return response()->json(['success' => false, 'message' => 'No entries to publish']);
            }

            $weights = [];
            $customerData = null;

            foreach ($request->entries as $entry) {
                $offalRecord = DB::table('offals')
                    ->where('offals.id', $entry['id'] ?? null)
                    ->where('offals.published', 0)
                    ->where('offals.archived', 0)
                    ->leftJoin('customers', 'offals.customer_id', '=', 'customers.id')
                    ->select('offals.*', 'customers.customer_code', 'customers.name AS customer_name')
                    ->first();

                if (!$offalRecord) {
                    continue;
                }

                if (!$customerData) {
                    $customerData = [
                        'customer_name' => $offalRecord->customer_name,
                        'customer_code' => $offalRecord->customer_code,
                    ];
                }

                // Map BG1054 by grade to correct bc_code and price
                $mapped = $this->mapPriceAndBcCode($entry['product_code'] ?? null, $entry['grade'] ?? null);

                // Fallback for other products: fetch price/bc_code from offal_prices
                if (!$mapped['bc_code'] || !$mapped['unit_price']) {
                    $priceRow = DB::table('offal_prices')
                        ->where('product_code', $entry['product_code'] ?? '')
                        ->first();
                    $mapped['bc_code']    = $mapped['bc_code']    ?: ($priceRow->bc_code ?? null);
                    $mapped['unit_price'] = $mapped['unit_price'] ?: ($priceRow->unit_price ?? 0);
                }

                // If bc_code is still missing, exit and notify the user
                if (!$mapped['bc_code']) {
                    Log::warning('Missing bc_code for product_code: ' . ($entry['product_code'] ?? 'UNKNOWN'));
                    return response()->json([
                        'success' => false,
                        'message' => 'Cannot publish offals: product_code ' . ($entry['product_code'] ?? 'UNKNOWN') . ' does not have a bc_code configured'
                    ]);
                }

                // Apply invoice weight exceptions (no 0.975 for specific product codes)
                $invoiceExceptions = ['BG1051','BG1060','BG1054','BG1254'];
                $net = (float) ($entry['net_weight'] ?? 0);
                $productCode = $entry['product_code'] ?? '';
                $invWeight  = round(in_array($productCode, $invoiceExceptions) ? $net : $net * 0.975, 1);
                $unitPrice  = (float) $mapped['unit_price'];
                $lineAmount = round($invWeight * $unitPrice, 2);

                $weights[] = [
                    'entry_id'      => $entry['id'] ?? null,
                    'product_code'  => $entry['product_code'] ?? null,
                    'product_name'  => $entry['product_name'] ?? null,
                    'bc_code'       => $mapped['bc_code'],
                    'invoice_weight'=> $invWeight,
                    'unit_price'    => $unitPrice,
                    'line_amount'   => $lineAmount,
                    'grade'         => $entry['grade'] ?? null,
                    'created_at'    => $offalRecord->created_at,
                ];
            }

            if (count($weights) === 0) {
                return response()->json(['success' => false, 'message' => 'No eligible offals to publish']);
            }

            // Group by created_at date (Y-m-d) to avoid batching across days
            $groups = [];
            foreach ($weights as $w) {
                $dateKey = Carbon::parse($w['created_at'])->format('Y-m-d');
                if (!isset($groups[$dateKey])) {
                    $groups[$dateKey] = [];
                }
                $groups[$dateKey][] = $w;
            }

            $publishedIds = [];
            $totalCount   = 0;
            foreach ($groups as $dateKey => $groupWeights) {
                $extdocDate = Carbon::parse($dateKey)->format('Ymd');
                $data = [
                    'extdocno'      => 'IV-' . ($customerData['customer_code'] ?? 'NA') . '-' . $extdocDate,
                    'customer_name' => $customerData['customer_name'] ?? null,
                    'customer_code' => $customerData['customer_code'] ?? null,
                    'weights'       => $groupWeights,
                ];

                // info('Publishing offals data for ' . $dateKey . ': ' . json_encode($data));
                // Write this date group to BC database
                $this->writeToDb($data);

                $publishedIds = array_merge($publishedIds, array_column($groupWeights, 'entry_id'));
                $totalCount  += count($groupWeights);
            }

            // Mark only published entries as published
            if (!empty($publishedIds)) {
                DB::table('offals')
                    ->whereIn('id', $publishedIds)
                    ->update([
                        'published' => 1,
                        'updated_by' => Auth::id(),
                        'updated_at' => now(),
                    ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Offals published successfully',
                'count'   => $totalCount,
                'dates'   => array_keys($groups),
            ]);
        } catch (\Exception $e) {
            Log::error($e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to publish offals. Error: ' . $e->getMessage()]);
        }
    }

    // Map BG1054 grade to specific bc_code and unit price
    private function mapPriceAndBcCode(?string $productCode, ?string $grade): array
    {
        if ($productCode !== 'BG1054') {
            return ['bc_code' => null, 'unit_price' => null];
        }

        $grades = config('offals.hide_grades');
        $gradeConfig = $grades[$grade] ?? $grades['reject'];

        switch ($grade) {
            case '0':
            case 'edge':
            case 'reject':
                return $gradeConfig;
            default:
                return $grades['reject'];
        }
    }

    private function writeToDb($data) {
        // Group weights by bc_code to avoid repeated lines per customer
        $grouped = [];
        foreach ($data['weights'] as $w) {
            // Guard: bc_code must be present
            if (empty($w['bc_code'])) {
                throw new \RuntimeException('Cannot publish offals: product_code ' . ($w['product_code'] ?? 'UNKNOWN') . ' does not have a bc_code & prices configured.');
            }

            $key = $w['bc_code'];
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'bc_code'        => $w['bc_code'],
                    'invoice_weight' => 0.0,
                    'unit_price'     => (float) $w['unit_price'],
                    'line_amount'    => 0.0,
                    'created_at'     => $w['created_at'], // use date from first occurrence
                ];
            }

            $grouped[$key]['invoice_weight'] += (float) $w['invoice_weight'];
            // Sum per-line amounts to preserve any price variations safely
            $grouped[$key]['line_amount']    += (float) $w['line_amount'];
        }

        // Compute header totals from grouped lines
        $totalAmount = (float) array_sum(array_column($grouped, 'line_amount'));
        $totalQty    = (float) array_sum(array_column($grouped, 'invoice_weight'));

        DB::connection('bc240')->transaction(function () use ($data, $grouped, $totalAmount, $totalQty) {
            info('Inserting grouped weights to BC DB: ' . json_encode(array_values($grouped)));
            $lineNo = 1;
            foreach ($grouped as $gw) {
                DB::connection('bc240')
                    ->table('CM3$Imported SalesAL$23dc970e-11e8-4d9b-8613-b7582aec86ba')
                    ->insert([
                        'ExtDocNo'           => strtoupper($data['extdocno']),
                        'LineNo'             => $lineNo++,
                        'CustNO'             => $data['customer_code'],
                        'Date'               => Carbon::parse($gw['created_at'])->format('Y-m-d'), // use date not datetime
                        'SPCode'             => '001',
                        'ItemNo'             => $gw['bc_code'],
                        'Qty'                => (float) $gw['invoice_weight'],
                        'UnitPrice'          => (float) $gw['unit_price'],
                        'LineAmount'         => (float) $gw['line_amount'],
                        'TotalHeaderAmount'  => $totalAmount,
                        'TotalHeaderQty'     => $totalQty,
                        'Type'               => 2,
                        'Executed'           => 0,
                        'Posted'             => 0,
                        'ItemBlockedStatus'  => 0,
                        'RevertFlag'         => 0,
                    ]);
            }
        });
    }

    public function loadWeighDataAjax(Request $request)
    {
        $total_weighed_per_vendor = DB::table('slaughter_data')
            ->whereDate('created_at', today())
            ->where('deleted', '!=', 1)
            ->where('receipt_no', $request->receipt)
            ->count();

        $agg_count = DB::table('slaughter_data')
            ->whereDate('created_at', today())
            ->where('deleted', '!=', 1)
            ->where('receipt_no', $request->receipt)
            ->count();

        $weighed_net = DB::table('slaughter_data')
            ->whereDate('created_at', today())
            ->where('deleted', '!=', 1)
            ->where('receipt_no', $request->receipt)
            ->sum('total_net');

        $vendor_data = DB::table('receipts')
            ->whereDate('slaughter_date', today())
            ->where('receipt_no', $request->receipt)
            ->select('vendor_no', 'vendor_name', 'item_code', 'description', DB::raw('SUM(received_qty) as total_received'))
            ->groupBy('vendor_no', 'vendor_name', 'item_code', 'description')
            ->get()->toArray();

        $dataArray = array('agg_count' => $agg_count, 'total_weighed' => $total_weighed_per_vendor, 'weighed_net' => $weighed_net, 'vendor' => $vendor_data);

        return response()->json($dataArray);
    }

    public function nextReceiptAjax(Request $request)
    {
        $receipts_arr = DB::table('receipts')
            ->whereDate('created_at', '>=', today())
            ->select('receipt_no')
            ->get()->toArray();

        $request_receipt_index = array_search($request->receipt_no, array_column($receipts_arr, 'receipt_no'));

        $selected_receipt = $receipts_arr[$request_receipt_index + 1]->receipt_no;

        return response()->json($selected_receipt);
    }

    public function saveWeighData(Request $request, Helpers $helpers)
    {
        try {
            if (!($request->item_code == 'BG1101') && !($request->item_code == 'BG1201')) {
                # insert for beef
                $data = [
                    'agg_no' => $request->agg_no,
                    'receipt_no' => $request->receipt_no,
                    'item_code' => $helpers->transformToCarcassCode($request->item_code),
                    'vendor_no' => $request->vendor_no,
                    'vendor_name' => $request->vendor_name,
                    'sideA_weight' => $request->side_A,
                    'sideB_weight' => $request->side_B,
                    'total_weight' => $request->total_weight,
                    'tare_weight' => $request->tare_weight,
                    'total_net' => $request->total_net, //updated
                    'settlement_weight' => $request->settlement_weight,
                    'classification_code' => $request->classification_code,
                    'user_id' => Auth::id(),
                ];

                // whole carcass weighed in one go: the two sides are equal halves of the total
                if ($request->weigh_mode === 'whole') {
                    [$data['sideA_weight'], $data['sideB_weight']] = $this->splitEqually($request->total_weight);
                }

                DB::table('slaughter_data')->insert($data);
            } else {
                # insert for lamb/goat
                $data = [
                    'agg_no' => $request->agg_no,
                    'receipt_no' => $request->receipt_no,
                    'item_code' => $helpers->transformToCarcassCode($request->item_code),
                    'vendor_no' => $request->vendor_no,
                    'vendor_name' => $request->vendor_name,
                    'total_weight' => $request->total_weight2,
                    'tare_weight' => $request->tare_weight,
                    'total_net' => $request->total_net,
                    'settlement_weight' => $request->settlement_weight,
                    'classification_code' => $request->classification_code,
                    'user_id' => Auth::id(),
                ];
                DB::table('slaughter_data')->insert($data);
            }

            // Sync the carcass item_code into qa_grading for this animal
            DB::table('qa_grading')
                ->where('receipt_no', $request->receipt_no)
                ->where('agg_no', $request->agg_no)
                ->whereDate('slaughter_date', today())
                ->update(['item_code' => $data['item_code']]);

            // Settlement weight just became known — finalize the auto-grade
            // suggestion (and qa_grading.classification_code) first, since
            // syncIsDowngraded below reads qa_grading's state and must not
            // run against a row that's mid-recompute. Silent no-op if QA
            // hasn't graded yet.
            app(\App\Http\Controllers\QAController::class)->recomputeAutoGrading($request->receipt_no, (int) $request->agg_no);

            // The weigh-in classification_code just became available for this
            // carcass — if QA already graded it (grade came in before the
            // weight), resolve is_downgraded now, after recomputeAutoGrading
            // has finished writing. Silent no-op if QA hasn't graded yet.
            app(\App\Http\Controllers\QAController::class)->syncIsDowngraded($request->receipt_no, (int) $request->agg_no);

            //$helpers->publishToQueue($data, 'cm_slaughter.bc');

            Toastr::success('record added successfully', 'Success');
            return redirect()
                ->back()
                ->withInput();
        } catch (\Exception $e) {
            Toastr::error($e->getMessage(), 'Error!');
            return back()
                ->withInput();
        }
    }

    /** Side A gets half of the weight (to 0.01 kg), side B the rest, so the two add up to the total. */
    private function splitEqually($total): array
    {
        $cents = (int) round((float) $total * 100);
        $a = (int) round($cents / 2);

        return [$a / 100, ($cents - $a) / 100];
    }

    public function edit(Request $request, Helpers $helpers)
    {
        try {
            // Retrieve the current data
            $itemId = $request->item_id;
            $currentData = DB::table('slaughter_data')->where('id', $itemId)->first();

            // update
            DB::transaction(function () use ($request, $helpers, $itemId, $currentData) {
                DB::table('slaughter_data')
                    ->where('id', $itemId)
                    ->update([
                        'tare_weight' => $request->edit_tareweight,
                        'total_weight' => $request->edit_total,
                        'total_net' => $request->edit_net,
                        'sideA_weight' => $request->edit_weigh_mode === 'whole' ? $this->splitEqually($request->edit_total)[0] : $request->edit_A,
                        'sideB_weight' => $request->edit_weigh_mode === 'whole' ? $this->splitEqually($request->edit_total)[1] : $request->edit_B,
                        'settlement_weight' => $request->edit_settlement,
                        'classification_code' => $request->edit_classification_code,
                        'updated_at' => now(),
                    ]);

                // previous data
                $desc = json_encode($currentData);

                $helpers->insertChangeDataLogs('slaughter_data', $request->item_id, '3', $desc);
            });

            // Weight/settlement may have just been corrected — finalize the
            // auto-grade suggestion first, then re-resolve is_downgraded
            // against whatever QA grade already exists, only once that
            // recompute has finished writing. Silent no-op if QA hasn't
            // graded yet.
            if ($currentData) {
                app(\App\Http\Controllers\QAController::class)->recomputeAutoGrading($currentData->receipt_no, (int) $currentData->agg_no);
                app(\App\Http\Controllers\QAController::class)->syncIsDowngraded($currentData->receipt_no, (int) $currentData->agg_no);
            }

            Toastr::success("record {$request->edit_item_name} updated successfully", 'Success');
            return redirect()->back();
        } catch (\Exception $e) {
            Toastr::error($e->getMessage(), 'Error!');
            return back()
                ->withErrors($e)
                ->withInput();
        }
    }

    public function receipts(Helpers $helpers, $filter = null)
    {
        $title = "receipts";

        if (!$filter) {
            $receipts = Cache::remember('imported_receipts', now()->addMinutes(360), function () {
                return DB::table('receipts')
                    ->orderBy('created_at', 'DESC')
                    ->take(100)
                    ->get();
            });
        } elseif ($filter == 'today') {
            $receipts =  DB::table('receipts')
                ->orderBy('created_at', 'DESC')
                ->whereDate('receipts.slaughter_date', today())
                ->get();
        }

        return view('slaughter.receipts', compact('title', 'receipts', 'helpers', 'filter'));
    }

    public function importReceipts(Request $request, Helpers $helpers)
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|mimes:csv,txt',
            'slaughter_date' => 'required',
        ]);

        if ($validator->fails()) {
            $messages = $validator->errors();
            foreach ($messages->all() as $message) {
                Toastr::error($message, 'Error!');
            }
            return back();
        }

        $database_date = Carbon::parse($request->slaughter_date);

        $helpers->forgetCache('lined_up');
        $helpers->forgetCache('weigh_receipts');
        $helpers->forgetCache('imported_receipts');

        try {
            DB::transaction(function () use ($request, $helpers, $database_date) {
                DB::table('receipts')->where('slaughter_date', $database_date)->delete();

                $fileD = fopen($request->file, "r");
                $rowData = [];
                while (!feof($fileD)) {
                    $rowData[] = fgetcsv($fileD);
                }

                foreach ($rowData as $key => $row) {
                    if (empty($row) || count($row) < 8) {
                        Log::warning('Skipping invalid row: ', $row);
                        continue;
                    }

                    try {
                        // Sanitize the vendor_name to remove invalid characters
                        $row[3] = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $row[3]);

                        // Parse the receipt_date with the correct format (mm/dd/yy)
                        try {
                            // Sanitize the date string
                            $cleanDate = str_replace('\\', '', trim($row[4]));
                            $receiptDate = Carbon::createFromFormat('m/d/y', $cleanDate)->format('d/m/Y');

                            // info('Parsed db date: ' . $receiptDate);
                        } catch (\Exception $e) {
                            Log::error('Invalid date format for row: ' . json_encode($row) . ' - ' . $e->getMessage());
                            continue; // Skip this row
                        }

                        DB::table('receipts')->insert([
                            'receipt_no' => $row[0],
                            'vendor_no' => $row[2],
                            'vendor_name' => $row[3], // Sanitized name
                            'receipt_date' => $receiptDate,
                            'item_code' => $row[5],
                            'description' => $row[6],
                            'received_qty' => $row[7],
                            'user_id' => Auth::id(),
                            'slaughter_date' => $database_date,
                        ]);
                    } catch (\Exception $e) {
                        Log::error('Error inserting row: ' . json_encode($row) . ' - ' . $e->getMessage());
                    }
                }
            });

            event(new ReceiptsUploadCompleted($database_date));

            Toastr::success('Receipts uploaded successfully', 'Success');
            return redirect()->back();
        } catch (\Exception $e) {
            Log::error('Error in importReceipts: ' . $e->getMessage());
            Toastr::error('Error occurred. Wrong data format! Records not saved!');
            return back()->withInput();
        }
    }

    public function insertForQAGrading($database_date)
    {
        $helpers = app(\App\Models\Helpers::class);

        $getReceipts = DB::table('receipts')
            ->where('slaughter_date', $database_date)
            ->get();

        if ($getReceipts->count() > 0) {
            foreach ($getReceipts as $receipt) {
                $receivedQty = intval($receipt->received_qty);
                $carcassCode = $helpers->transformToCarcassCode($receipt->item_code);

                for ($i = 1; $i <= $receivedQty; $i++) {
                    $exists = DB::table('qa_grading')
                        ->where('receipt_no', $receipt->receipt_no)
                        ->where('agg_no', $i)
                        ->where('slaughter_date', $database_date)
                        ->exists();

                    if (!$exists) {
                        DB::table('qa_grading')->insert([
                            'receipt_no' => $receipt->receipt_no,
                            'agg_no'     => $i,
                            'item_code'  => $carcassCode,
                            'slaughter_date' => $database_date,
                        ]);
                    }
                }
            }
        }

        // Safety-net: backfill any remaining NULLs for already-weighed animals
        DB::statement("
            UPDATE qg
            SET qg.item_code = sd.item_code
            FROM qa_grading qg
            INNER JOIN slaughter_data sd
                ON qg.agg_no = sd.agg_no
                AND qg.receipt_no = sd.receipt_no
                AND CAST(sd.created_at AS DATE) = CAST(qg.slaughter_date AS DATE)
            WHERE qg.item_code IS NULL
        ");
    }

    public function slaughterReport(Helpers $helpers, $filter = null)
    {
        $title = "Slaughter Data";

        if (!$filter) {
            $slaughter_data = DB::table('slaughter_data')
                ->where('slaughter_data.deleted', '!=', 1)
                ->leftJoin('carcass_types', 'slaughter_data.item_code', '=', 'carcass_types.code')
                ->leftJoin('qa_grading as qg', fn ($join) => $this->joinQaGrading($join))
                ->select('slaughter_data.*', 'carcass_types.description AS item_name', 'qg.auto_classification AS system_classification')
                ->orderBy('slaughter_data.created_at', 'DESC')
                ->take(5000)
                ->get();
        } elseif ($filter == 'today') {
            $slaughter_data = DB::table('slaughter_data')
                ->where('slaughter_data.deleted', '!=', 1)
                ->leftJoin('carcass_types', 'slaughter_data.item_code', '=', 'carcass_types.code')
                ->leftJoin('qa_grading as qg', fn ($join) => $this->joinQaGrading($join))
                ->select('slaughter_data.*', 'carcass_types.description AS item_name', 'qg.auto_classification AS system_classification')
                ->orderBy('slaughter_data.id', 'ASC')
                ->whereDate('slaughter_data.created_at', today())
                ->get();
        }

        return view('slaughter.report', compact('title', 'helpers', 'slaughter_data', 'filter'));
    }

    public function offalsReport(Helpers $helpers, $filter = null)
    {
        $title = "Offals Data";

        if (!$filter) {
            $offals_data = DB::table('offals')
                ->where('offals.archived', 0)
                ->whereDate('offals.created_at', '>=', today()->subDays(30)) //default 3 days
                ->leftJoin('customers', 'offals.customer_id', '=', 'customers.id')
                ->leftJoin('items', 'offals.product_code', '=', 'items.code')
                ->leftJoin('users', 'offals.user_id', '=', 'users.id')
                ->select('offals.*', 'customers.name AS customer_name', 'items.description AS product_name', 'users.username AS username')
                ->orderBy('offals.created_at', 'DESC')
                ->get();
        } elseif ($filter == 'today') {
            $offals_data = DB::table('offals')
                ->where('offals.archived', 0)
                ->leftJoin('customers', 'offals.customer_id', '=', 'customers.id')
                ->leftJoin('items', 'offals.product_code', '=', 'items.code')
                ->leftJoin('users', 'offals.user_id', '=', 'users.id')
                ->select('offals.*', 'customers.name AS customer_name', 'items.description AS product_name','users.username AS username')
                ->orderBy('offals.id', 'ASC')
                ->whereDate('offals.created_at', today())
                ->get();
        }

        return view('slaughter.offals-report', compact('title', 'helpers', 'offals_data', 'filter'));
    }

    /**
     * Join a slaughter_data query to its carcass's qa_grading row — same
     * carcass number, receipt and slaughter day.
     */
    private function joinQaGrading($join): void
    {
        $join->on('qg.agg_no', '=', 'slaughter_data.agg_no')
            ->on('qg.receipt_no', '=', 'slaughter_data.receipt_no')
            ->on('qg.slaughter_date', '=', DB::raw('CAST(slaughter_data.created_at AS DATE)'));
    }

    public function slaughterSummaryReport(Request $request, Helpers $helpers)
    {

        $from = date($request->from_date);
        $to = date($request->to_date);

        // One count column per system (auto) grade — the same labels the
        // grading scorecards store in qa_grading.auto_classification.
        $gradeCounts = [];
        foreach (SlaughterSummaryExport::SYSTEM_GRADES as $alias => $label) {
            $gradeCounts[] = DB::raw("SUM(CASE WHEN qg.auto_classification = '{$label}' THEN 1 ELSE 0 END) as {$alias}");
        }

        $data = DB::table('slaughter_data')
            // Each weighed carcass has at most one grading row, so the join
            // doesn't change the counts or weight totals.
            ->leftJoin('qa_grading as qg', fn ($join) => $this->joinQaGrading($join))
            ->whereDate('slaughter_data.created_at', '>=', $from)
            ->whereDate('slaughter_data.created_at', '<=', $to)
            ->select(array_merge([
                'slaughter_data.receipt_no',
                'slaughter_data.vendor_no',
                'slaughter_data.vendor_name',
                'slaughter_data.item_code',
                DB::raw('MIN(CAST(slaughter_data.created_at AS DATE)) as first_date'),
                DB::raw('MAX(CAST(slaughter_data.created_at AS DATE)) as last_date'),
                DB::raw('COUNT(slaughter_data.id) as qty'),
                DB::raw('SUM(slaughter_data.total_net) as total_net'),
                DB::raw('ROUND(SUM(slaughter_data.total_net * 0.975), 2) as total_settlement'),
            ], $gradeCounts, [
                DB::raw('SUM(CASE WHEN qg.auto_classification IS NULL THEN 1 ELSE 0 END) as not_graded'),
            ]))
            ->groupBy('slaughter_data.receipt_no', 'slaughter_data.vendor_no', 'slaughter_data.vendor_name', 'slaughter_data.item_code')
            ->get();

        $exports = Session::put('session_export_data', $data);

        return Excel::download(new SlaughterSummaryExport, 'SlaughterReportSummaryFrom-' . $request->from_date . '-To-' . $request->to_date . '.xlsx');
    }

    public function offalsReportExport(Request $request, Helpers $helpers)
    {

        $from = date($request->from_date);
        $to = date($request->to_date);

        $data = DB::table('offals')
            ->where('offals.archived', 0)
            ->leftJoin('customers', 'offals.customer_id', '=', 'customers.id')
            ->leftJoin('items', 'offals.product_code', '=', 'items.code')
            ->leftJoin('users', 'offals.user_id', '=', 'users.id')
            ->select('offals.id', 'customers.name AS customer_name', 'offals.product_code','items.description AS product_name', 'offals.scale_reading', 'offals.net_weight', 'offals.is_manual', 'users.username AS username', 'offals.created_at as Timestamps')
            ->orderBy('offals.id', 'ASC')
            ->whereDate('offals.created_at', '>=', $from)
            ->whereDate('offals.created_at', '<=', $to)
            ->get();

        $exports = Session::put('session_export_data', $data);

        return Excel::download(new OffalsDataExport, 'OffalsDataExportFrom-' . $request->from_date . '-To-' . $request->to_date . '.xlsx');
    }

    public function offalsReportExportSummary(Request $request, Helpers $helpers)
    {

        $from = date($request->from_date);
        $to = date($request->to_date);

        $data = DB::table('offals')
            ->where('offals.archived', 0)
            ->leftJoin('customers', 'offals.customer_id', '=', 'customers.id')
            ->leftJoin('items', 'offals.product_code', '=', 'items.code')
            ->select('customers.name AS cust', 'offals.product_code','items.description AS product_name', DB::raw('SUM(offals.net_weight) as total_net_weight'), DB::raw('COUNT(offals.id) as total_records'))
            ->orderBy('customers.name', 'ASC')
            ->whereDate('offals.created_at', '>=', $from)
            ->whereDate('offals.created_at', '<=', $to)
            ->groupBy('customers.name', 'offals.product_code','items.description')
            ->get();

        // dd($data);

        $exports = Session::put('session_export_data', $data);

        return Excel::download(new OffalsDataExportSummary, 'OffalsDataExportSummaryFrom-' . $request->from_date . '-To-' . $request->to_date . '.xlsx');
    }

    public function scaleConfigs(Helpers $helpers, $section = null)
    {
        $title = "scale";

        $scale_settings = DB::table('scale_configs')
            ->where('section', $section)
            ->get();

        return view('slaughter.scale_configs', compact('title', 'section', 'scale_settings', 'helpers'));
    }

    public function updateScaleConfigs(Request $request, Helpers $helpers)
    {
        try {
            // update
            DB::table('scale_configs')
                ->where('id', $request->item_id)
                ->update([
                    'comport' => $request->edit_comport,
                    'baudrate' => $request->edit_baud,
                    'tareweight' => $request->edit_tareweight,
                    'updated_at' => now(),
                ]);

            // This form serves every section, so clear each section's cached configs.
            // Done after the update so a concurrent page load can't re-cache the old values.
            foreach (['weigh_configs', 'transfer-scale_configs', 'butch-scale_configs'] as $key) {
                $helpers->forgetCache($key);
            }

            Toastr::success("record {$request->item_name} updated successfully", 'Success');
            return redirect()->back();
        } catch (\Exception $e) {
            Toastr::error($e->getMessage(), 'Error!');
            return back()
                ->withInput();
        }
    }

    public function readScaleApiService(Request $request, Helpers $helpers)
    {
        $result = $helpers->get_scale_read($request->comport);
        return response()->json($result);
    }

    public function comportListApiService(Helpers $helpers)
    {
        $result = $helpers->get_comport_list();

        return response()->json($result);
    }

    public function pendingEtimsData(Helpers $helpers)
    {
        $title = "Purchases for Etims Update";

       $results = DB::connection('main')->table('CM$Purch_ Inv_ Header as a')
            ->select(
                'v.Phone No_ as phonenumber',
                'a.Uncommitted as is_sms_sent',
                DB::raw('a.[Buy-from Vendor No_] as vendor_no'),
                DB::raw('a.[Buy-from Vendor Name] as vendor_name'),
                DB::raw('a.[Your Reference] as settlement_no'),
                DB::raw('SUM(CASE WHEN b.[Type] <> 1 THEN b.Quantity ELSE 0 END) AS totalWeight'),
                DB::raw('COALESCE(SUM(b.Amount), 0) - 
                    (SELECT ISNULL(SUM(Amount), 0) 
                        FROM [CM$Purch_ Cr_ Memo Line] as c 
                        INNER JOIN [CM$Purch_ Cr_ Memo Hdr_] as d 
                            ON d.No_ = c.[Document No_] 
                            AND RIGHT(d.[Vendor Cr_ Memo No_], 2) <> \'-R\'
                            AND d.[Your Reference] = a.[Your Reference]) AS netAmount'),
                    DB::raw('(CASE WHEN SUM(CASE WHEN b.[Type] <> 1 THEN b.Quantity ELSE 0 END) = 0 THEN 0 ELSE
                        (COALESCE(SUM(b.Amount), 0) - 
                            (SELECT ISNULL(SUM(Amount), 0) 
                                FROM [CM$Purch_ Cr_ Memo Line] as c 
                                INNER JOIN [CM$Purch_ Cr_ Memo Hdr_] as d 
                                    ON d.No_ = c.[Document No_] 
                                    AND d.[Your Reference] = a.[Your Reference])) / 
                        (SUM(CASE WHEN b.[Type] <> 1 THEN b.Quantity ELSE 0 END)) END) AS unitPrice')

        )
        ->join('CM$Purch_ Inv_ Line as b', 'a.No_', '=', 'b.Document No_')
        ->join('CM$Vendor as v', 'a.Pay-to Vendor No_', '=', 'v.No_')
        ->where('a.Vendor Posting Group', '=', 'COWFARMERS')
        ->where('a.Buy-from County', '=', '')
        ->where('a.Posting Date', '>=', '2024-05-02 00:00:00.000')
        ->where('a.Your Reference', '<>', '')
        ->where(function ($query) {
            $query->whereRaw('(
                SELECT COUNT(*) 
                FROM [CM$Purch_ Cr_ Memo Hdr_] as e 
                WHERE e.[Vendor Cr_ Memo No_] = CONCAT(a.[Your Reference], \'-R\')
            ) = 0');
        })
        ->groupBy('a.Your Reference', 'a.Buy-from Vendor No_', 'v.Phone No_', 'a.Buy-from Vendor No_', 'a.Buy-from Vendor Name', 'a.Your Reference', 'a.Uncommitted')
        ->orderBy('a.Buy-from Vendor No_')
        ->get();

        return view('slaughter.pending-etims', compact('title', 'results', 'helpers'));
    }

    public function updatePendingEtimsData(Request $request, Helpers $helpers)
    {
        try {
            
            info($request->item_name.':'.$request->cu_inv_no);            
            // $helpers->forgetCache('pendings_for_etims');

            DB::transaction(function () use ($request, $helpers) {
                DB::connection('main')
                    ->table('CM$Purch_ Inv_ Header')
                    ->where('Your Reference', $request->item_name) // Use column name directly without alias
                    ->update([
                        'Buy-from County' => $request->cu_inv_no,
                    ]);
                
                DB::table('settlement_purchase_invoices')
                    ->insert([
                        'settlement_no' => $request->item_name,
                        'cu_inv_no' => $request->cu_inv_no,
                        'user_id' => Auth::id(),
                    ]);
            });

            Toastr::success("Purchase Invoice no for  {$request->item_name} updated successfully", 'Success');
            return redirect()->back();
        } catch (\Exception $e) {
            Toastr::error($e->getMessage(), 'Error!');
            $helpers->CustomErrorlogger($e->getMessage(),  __FUNCTION__);
            return back();
        }
    }

    public function sendSmsCurl(Request $request)
    {
        $message = $request->validate([
            'MessageParameters' => 'required|array',
            'MessageParameters.*.Number' => ['required', 'regex:/^\d{9,15}$/'],
            'MessageParameters.*.Text' => 'required|string',
        ]);

        // The credentials are added here so they never reach the browser.
        $payload = [
            'SenderId' => config('app.sms_sender_id'),
            'MessageParameters' => $message['MessageParameters'],
            'ApiKey' => config('app.sms_api_key'),
            'ClientId' => config('app.sms_client_id'),
        ];

        $curl = curl_init();

        curl_setopt_array($curl, array(
            CURLOPT_URL => config('app.sms_send_url'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => array(
                'Content-Type: application/json'
            ),
            CURLOPT_SSL_VERIFYPEER => false, // Disable SSL certificate verification
            CURLOPT_SSL_VERIFYHOST => false
        ));

        $response = curl_exec($curl);
        if (curl_errno($curl)) {
            $error_msg = curl_error($curl);
            info("CURL Error: {$error_msg}");
        }
        
        curl_close($curl);
        // info($response);
        return $response;
    }

    public function updateSmsSentStatus(Request $request)
    {
        try {
            $settlementNo = $request->input('settlement_no');

            DB::connection('main')
                ->table('CM$Purch_ Inv_ Header')
                ->where('Your Reference', $settlementNo)
                ->update(['Uncommitted' => true]);

            return response()->json(['success' => true, 'message' => 'SMS status for ' . $settlementNo . ' updated successfully']);
        } catch (\Exception $e) {
            Log::error($e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to update SMS status. Error: ' . $e->getMessage()]);
        }
    }

    public function farmersViewData(Helpers $helpers)
    {
        $slaughter_data = DB::table('slaughter_data')
            ->whereDate('slaughter_data.created_at', today())
            ->where('slaughter_data.deleted', '!=', 1)
            ->leftJoin('carcass_types', 'slaughter_data.item_code', '=', 'carcass_types.code')
            ->select('slaughter_data.*', 'carcass_types.description')
            ->orderBy('slaughter_data.created_at', 'desc')
            ->get();
        
        // Format dates
        foreach ($slaughter_data as $data) {
            $data->created_at_formatted = $helpers->shortDateTime($data->created_at);
        }
        
        return response()->json([
            'success' => true,
            'data' => $slaughter_data,
            'count' => $slaughter_data->count(),
            'timestamp' => now()->toDateTimeString()
        ], 200, [
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0'
        ]);
    }
}
