<?php

namespace App\Http\Controllers;

use App\Exports\IDTLinesExport;
use App\Exports\IDTSummaryExport;
use App\Models\Helpers;
use App\Models\KitchenReceiver;
use App\Models\Transfer;
use App\Models\Item;
use App\Models\Stock;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Session;

if (!defined('SOCKET_EAGAIN')) {
    define('SOCKET_EAGAIN', 11);
}

if (!defined('SOCKET_EWOULDBLOCK')) {
    define('SOCKET_EWOULDBLOCK', 11);
}

if (!defined('SOCKET_EINTR')) {
    define('SOCKET_EINTR', 4);
}
class StockController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function dashboard(Helpers $helpers)
    {
        $title = 'Stocks Dashboard';

        $todaysStockEntriesCount = Stock::where('stock_date', now()->toDateString())->count();

        $todaysStockTransferIssuesCount = Transfer::where('created_at', '>=', now()->toDateString())->count();

        $todaysStockTransferReceiptsCount = Transfer::where('received_date', '>=', now()->toDateString())->count();

        return view('stocks.dashboard', compact('title', 'helpers', 'todaysStockEntriesCount', 'todaysStockTransferIssuesCount', 'todaysStockTransferReceiptsCount'));
        
    }

    public function transfersIssue(Helpers $helpers)
    {
        $title = 'Transfers Issue';

        $products = Cache::remember('prod_items', now()->addMinutes(120), function () {
            return Item::get(['id', 'code', 'description']);
        });

        $configs = Cache::remember('transfer-scale_configs', now()->addMinutes(120), function () {
            return DB::table('scale_configs')
                ->where('section', 'transfers')
                ->get();
        });

        $transfer_locations = Cache::remember('transfer_locations', now()->addHours(12), function () {
            return DB::table('transfer_locations')
                ->select('name', 'location_code')
                ->orderBy('location_code', 'asc')
                ->get();
        });

        $vessels = Cache::remember('vessels', now()->addHours(12), function () {
            return DB::table('transfer_vessels')
                ->select('name', 'tare_weight')
                ->orderBy('id', 'asc')
                ->get();
        });

        $kitchenReceivers = KitchenReceiver::where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'employee_number']);

        $transfers = DB::table('transfers')
        ->whereDate('transfers.created_at', '>=', today()->subDays(2))
        ->leftJoin('items', 'transfers.item_code', '=', 'items.code')
        ->leftJoin('users', 'transfers.user_id', '=', 'users.id')
        ->leftJoin('transfer_locations as from_locations', 'transfers.from_location_code', '=', 'from_locations.location_code')
        ->leftJoin('transfer_locations as to_locations', 'transfers.to_location_code', '=', 'to_locations.location_code')
        ->leftJoin('kitchen_receivers', 'transfers.kitchen_receiver_id', '=', 'kitchen_receivers.id')
        ->select(
            'transfers.*',
            'items.description as item_description',
            'users.username as issuer',
            'from_locations.name as from_location_name',
            'to_locations.name as to_location_name',
            'kitchen_receivers.name as kitchen_receiver_name'
        )
        ->orderBy('transfers.created_at', 'desc')
        ->get();

        return view('stocks.issue_transfers', compact(
            'title',
            'configs',
            'transfer_locations',
            'products',
            'transfers',
            'helpers',
            'vessels',
            'kitchenReceivers'
        ));
        
    }

    public function transfersReceive(Helpers $helpers)
    {
        $title = 'Transfers Receive';

        $transfersDue = Transfer::where('received_date', null)
            ->where('created_at', '>=', now()->subDays(7))
            ->where('transfer_type', 'internal')
            ->orderBy('created_at', 'desc')
            ->limit(1000)
            ->get();


        $transfersReceived = Transfer::where('received_date', '>=', now()->subDays(7))
            ->where('transfer_type', 'internal')
            ->orderBy('received_date', 'desc')
            ->limit(1000)
            ->get();
        
        return view('stocks.receive_transfers', compact('title', 'transfersDue', 'transfersReceived', 'helpers'));
        
    }

    public function verifyKitchenReceiver(Request $request)
    {
        $validated = $request->validate([
            'kitchen_receiver_id' => 'required|integer|exists:kitchen_receivers,id',
            'kitchen_receiver_identity' => 'required|string|max:100',
        ]);

        $receiver = KitchenReceiver::where('id', $validated['kitchen_receiver_id'])
            ->where('active', true)
            ->first();

        $identifier = KitchenReceiver::normalizeIdentifier($validated['kitchen_receiver_identity']);
        if (!$receiver || !Hash::check($identifier, $receiver->identity_hash)) {
            return response()->json([
                'success' => false,
                'message' => 'The ID number does not match the selected receiver.',
            ], 422);
        }

        Session::put('kitchen_receiver_verification', [
            'receiver_id' => $receiver->id,
            'verified_at' => now()->timestamp,
        ]);

        return response()->json([
            'success' => true,
            'receiver' => $receiver->name,
        ]);
    }

    public function saveTransfer(Request $request, Helpers $helpers) {
        $validated = $request->validate([
            'item_code' => 'required|string|max:20',
            'batch_no' => 'nullable|string|max:20',
            'reading' => 'required|numeric|min:0',
            'net_weight' => 'required|numeric|min:0',
            'no_of_pieces' => 'nullable|integer|min:0',
            'from_location_code' => 'required|string|max:10',
            'to_location_code' => 'required|string|max:10|different:from_location_code',
            'narration' => 'nullable|string|max:255',
            'vehicle_no' => 'nullable|string|max:20',
            'kitchen_receiver_id' => 'required_if:to_location_code,B4400|nullable|integer|exists:kitchen_receivers,id',
        ]);

        $manual_weight = 0;
        if ($request->manual_weight == 'on') {
            $manual_weight = 1;
        }

        $kitchenReceiver = null;
        if ($validated['to_location_code'] === 'B4400') {
            $verification = Session::get('kitchen_receiver_verification', []);
            $verificationIsCurrent = isset($verification['receiver_id'], $verification['verified_at'])
                && (int) $verification['receiver_id'] === (int) $validated['kitchen_receiver_id']
                && (int) $verification['verified_at'] >= now()->subMinutes(5)->timestamp;

            $kitchenReceiver = KitchenReceiver::where('id', $validated['kitchen_receiver_id'])
                ->where('active', true)
                ->first();

            if (!$verificationIsCurrent || !$kitchenReceiver) {
                return back()
                    ->withErrors(['kitchen_receiver_id' => 'Receiver verification expired. Please verify the receiver again.'])
                    ->withInput();
            }

            Session::forget('kitchen_receiver_verification');
            $validated['vehicle_no'] = '--';
        }

        if ($request->to_location_code == "FCL") {
            $transfer_type = "external";
            $data = $request->all();
            $data['issuer'] = Auth::id();
            $data['manual_weight'] = $manual_weight;

            //write to queue
            try {
            //$helpers->publishToQueue($data, 'intercompany_transfers.wms');
            } catch (\Exception $e) {
            // Log the error but do not throw or fail the request
            Log::warning('Failed to publish to queue: ' . $e->getMessage());
            }
        } else {
            $transfer_type = "internal";
        }

        try {
            Transfer::create([
                'item_code'=> $validated['item_code'],
                'batch_no'=> $validated['batch_no'] ?? null,
                'scale_reading'=> $validated['reading'],
                'net_weight'=> $validated['net_weight'],
                'no_of_pieces'=> $validated['no_of_pieces'] ?? null,
                'from_location_code'=> $validated['from_location_code'],
                'to_location_code'=> $validated['to_location_code'],
                'transfer_type'=> $transfer_type,
                'narration'=> $validated['narration'] ?? null,
                'manual_weight'=> $manual_weight,
                'vehicle_no'=> $validated['vehicle_no'] ?? null,
                'user_id' => Auth::id(),
                'received_weight' => $kitchenReceiver ? $validated['net_weight'] : null,
                'received_pieces' => $kitchenReceiver ? ($validated['no_of_pieces'] ?? null) : null,
                'received_date' => $kitchenReceiver ? now() : null,
                'kitchen_receiver_id' => optional($kitchenReceiver)->id,
            ]);

            // return response()->json(['success' => true, 'message' => 'Transfer saved successfully']);
            Toastr::success("Transfer saved successfully", 'Success');
            return redirect()->back()->withInput();

        } catch (\Exception $e) {
            Log::error($e->getMessage());
            Toastr::error($e->getMessage(), 'Error!');
            return back()->withInput();
        }
    }

    public function printTransfer(Transfer $transfer)
    {
        $transfer = DB::table('transfers')
            ->leftJoin('items', 'transfers.item_code', '=', 'items.code')
            ->leftJoin('users', 'transfers.user_id', '=', 'users.id')
            ->leftJoin('users as receiving_users', 'transfers.received_by', '=', 'receiving_users.id')
            ->leftJoin('kitchen_receivers', 'transfers.kitchen_receiver_id', '=', 'kitchen_receivers.id')
            ->where('transfers.id', $transfer->id)
            ->select(
                'transfers.*',
                'items.description as item_description',
                'users.username as issued_by',
                'receiving_users.username as received_by_name',
                'kitchen_receivers.name as kitchen_receiver_name'
            )
            ->first();

        abort_if(!$transfer, 404);

        $locations = DB::table('transfer_locations')
            ->whereIn('location_code', [
                $transfer->from_location_code,
                $transfer->to_location_code,
            ])
            ->pluck('name', 'location_code');

        $fromLocationName = $locations[$transfer->from_location_code] ?? $transfer->from_location_code;
        $toLocationName = $locations[$transfer->to_location_code] ?? $transfer->to_location_code;

        return view('stocks.print_transfer', compact(
            'transfer',
            'fromLocationName',
            'toLocationName'
        ));
    }

    public function transferUpdate(Request $request, Helpers $helpers) {
        $request->validate([
            'transfer_id' => 'required|integer',
            'received_weight' => 'required|numeric|gt:0',
            'received_pieces' => 'nullable|integer|min:0',
        ]);

        try {
            $received = Transfer::where('id', $request->transfer_id)
                ->whereNull('received_date')
                ->update([
                    'received_weight' => $request->received_weight,
                    'received_pieces' => $request->received_pieces,
                    'received_date' => now(),
                    'received_by' => Auth::id(),
                ]);

            if (!$received) {
                return response()->json(['success' => false, 'message' => 'This transfer has already been received. Refresh the page.']);
            }

            return response()->json(['success' => true, 'message' => 'Transfer received successfully']);

        } catch (\Exception $e) {
            Log::error($e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to receive transfer. Error: ' . $e->getMessage()]);
        }
    }

    public function stockTake(Helpers $helpers)
    {
        $title = 'Stock Take';

        // Not 'prod_items': that key holds every item, for the transfers page
        $products = Cache::remember('stock_take_items', now()->addMinutes(120), function () {
            return Item::where('category', 'cm-prod')->get(['id', 'code', 'description', 'unit_of_measure']);
        });


        $entries = Stock::where('stock_date', '>=', now()->subDays(10))
                ->orderBy('stock_date', 'desc')
                ->limit(1000)
                ->get();

        return view('stocks.records', compact('title', 'products', 'helpers', 'entries'));
        
    }

    public function stockUpdate(Request $request) {
        $request->validate([
            'item_code' => 'required|exists:items,code',
            'unit_of_measure' => 'required|string',
            'weight' => 'required|numeric|min:0',
            'pieces' => 'nullable|numeric|min:0',
            'location_code' => 'required|string',
            'stock_date' => 'required|date|before_or_equal:today',
        ]);

        try {
            Stock::create([
                'item_code'=> $request->item_code,
                'unit_of_measure'=> $request->unit_of_measure,
                'weight'=> $request->weight,
                'pieces'=> $request->pieces,
                'location_code'=> $request->location_code,
                'stock_date'=> $request->stock_date,
                'user_id' => Auth::id(),
            ]);

            return response()->json(['status' => 'success', 'message' => 'Stock saved successfully']);

        } catch (\Exception $e) {
            Log::error($e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Failed to save stock. Error: ' . $e->getMessage()]);
        }
    }

    public function idtLinesReport(Request $request, Helpers $helpers, $filter = null)
    {
        $title = "IDT Report";

        $q = DB::table('transfers')
            ->leftJoin('users', 'transfers.user_id', '=', 'users.id')
            ->leftJoin('items', 'transfers.item_code', '=', 'items.code')
            ->select(
                'transfers.id',
                'transfers.item_code',
                'items.description as item_description',
                'transfers.net_weight',
                'transfers.no_of_pieces',
                'transfers.batch_no',
                'transfers.from_location_code',
                'transfers.to_location_code',
                'users.username as issuer',
                'transfers.narration',
                'transfers.created_at'
                )
            ->orderBy('transfers.created_at', 'DESC');
       
        if ($request->from_location) {
            $q->where('transfers.from_location_code', $request->from_location);
        }

        if ($request->to_location) {
            $q->where('transfers.to_location_code', $request->to_location);
        }

        if ($request->from_date) {
            $q->whereDate('transfers.created_at', '>=', $request->from_date);
        }

        if ($request->to_date) {
            $q->whereDate('transfers.created_at', '<=', $request->to_date);
        }

        if ($request->item_code) {
            $q->where('transfers.item_code', $request->item_code);
        }

        if ($request->user_id) {
            $q->where('transfers.user_id', $request->user_id);
        }

        if ($request->item_code) {
            $q->where('transfers.item_code', $request->item_code);
        }

        if (!$request->from_date && !$request->to_date && !$request->from_location && !$request->to_location && !$request->item_code && !$request->user_id && !$request->item_code) {
            $q->whereDate('transfers.created_at', '>=', now()->subDays(30));
        }

        $issuers = DB::table('transfers')
            ->leftJoin('users', 'transfers.user_id', '=', 'users.id')
            ->whereDate('transfers.created_at', '>=', now()->subDays(30))
            ->select('users.username', 'users.id')
            ->distinct()
            ->get();

        $entries = $q->get();

        $locations = [
            'B1020' => 'Slaughter',
            'B1570' => 'Butchery',
            'B3535' => 'Despatch',
            'FCL' => 'FCL',
        ];

        $products = Cache::remember('cm_items', now()->addMinutes(120), function () {
            return Item::get(['id', 'code', 'description']);
        });

        return view('stocks.idt_lines_report', compact('title', 'helpers', 'entries', 'locations', 'issuers', 'products'));
    }

    public function idtLinesReportExport(Request $request, Helpers $helpers)
    {
        $title = 'IDT Lines Report';
        $q = DB::table('transfers')
            ->leftJoin('users', 'transfers.user_id', '=', 'users.id')
            ->leftJoin('items', 'transfers.item_code', '=', 'items.code')
            ->select(
                'transfers.id',
                'transfers.item_code',
                'items.description as item_description',
                'transfers.net_weight',
                'transfers.no_of_pieces',
                'transfers.from_location_code',
                'transfers.to_location_code',
                'users.username as issuer',
                'transfers.narration',
                'transfers.created_at'
                )
            ->orderBy('transfers.created_at', 'DESC');
       
        if ($request->from_location) {
            $q->where('transfers.from_location_code', $request->from_location);
            $title .= ' from location ' . $request->from_location;
        }

        if ($request->to_location) {
            $q->where('transfers.to_location_code', $request->to_location);
            $title .= ' to location ' . $request->to_location;
        }

        if ($request->from_date) {
            $q->whereDate('transfers.created_at', '>=', $request->from_date);
            $title .= ' from ' . $request->from_date;
        }

        if ($request->to_date) {
            $q->whereDate('transfers.created_at', '<=', $request->to_date);
            $title .= ' to ' . $request->to_date;
        }

        if ($request->item_code) {
            $q->where('transfers.item_code', $request->item_code);
            $title .= ' for item ' . $request->item_code;
        }

        if ($request->from_idt_no) {
            $q->where('transfers.id', '>=', $request->from_idt_no);
            $title .= ' from IDT No. ' . $request->from_idt_no;
        }

        if ($request->to_idt_no) {
            $q->where('transfers.id', '<=', $request->to_idt_no);
            $title .= ' to IDT No. ' . $request->to_idt_no;
        }

        if ($request->user_id) {
            $q->where('transfers.user_id', $request->user_id);
            $username = DB::table('users')->where('id', $request->user_id)->value('username');
            $title .= ' issued by ' . $username;
        }

        if (!$request->from_date && !$request->to_date && !$request->from_location && !$request->to_location && !$request->item_code && !$request->user_id) {
            $q->whereDate('transfers.created_at', '>=', now()->subDays(30));
        }

        $data = $q->get();

        return Excel::download(new IDTLinesExport($data), $title . '.xlsx');
    }

    public function idtSummaryReport(Request $request, Helpers $helpers, $filter = null)
    {
        $title = "IDT Report";

        $q = DB::table('transfers')
        ->leftJoin('users', 'transfers.user_id', '=', 'users.id')
        ->leftJoin('items', 'transfers.item_code', '=', 'items.code')
        ->select(
            'transfers.item_code',
            'items.description as item_description',
            \DB::raw('SUM(net_weight) as total_weight'),
            \DB::raw('SUM(no_of_pieces) as total_pieces'),
            'transfers.from_location_code',
            'transfers.to_location_code',
            )
        ->groupBy('item_code', 'items.description', 'from_location_code', 'to_location_code');
       
        if ($request->from_location) {
            $q->where('transfers.from_location_code', $request->from_location);
        }

        if ($request->to_location) {
            $q->where('transfers.to_location_code', $request->to_location);
        }

        if ($request->from_date) {
            $q->whereDate('transfers.created_at', '>=', $request->from_date);
        }

        if ($request->to_date) {
            $q->whereDate('transfers.created_at', '<=', $request->to_date);
        }

        if ($request->item_code) {
            $q->where('transfers.item_code', $request->item_code);
        }

        if ($request->user_id) {
            $q->where('transfers.user_id', $request->user_id);
        }

        if (!$request->from_date && !$request->to_date && !$request->from_location && !$request->to_location && !$request->item_code && !$request->user_id) {
            $q->whereDate('transfers.created_at', '>=', now()->subDays(30));
        }

        $issuers = DB::table('transfers')
            ->leftJoin('users', 'transfers.user_id', '=', 'users.id')
            ->whereDate('transfers.created_at', '>=', now()->subDays(30))
            ->select('users.username', 'users.id')
            ->distinct()
            ->get();

        $summary = $q->get();

        $locations = [
            'B1020' => 'Slaughter',
            'B1570' => 'Butchery',
            'B3535' => 'Despatch',
            'FCL' => 'FCL',
        ];

        $products = Cache::remember('cm_items', now()->addMinutes(120), function () {
            return Item::get(['id', 'code', 'description']);
        });

        return view('stocks.idt_summary_report', compact('title', 'helpers', 'summary', 'locations', 'issuers', 'products'));
    }

    public function idtSummaryReportExport(Request $request, Helpers $helpers)
    {
        $title = 'IDT Summary Report';

        $q = DB::table('transfers')
            ->leftJoin('users', 'transfers.user_id', '=', 'users.id')
            ->leftJoin('items', 'transfers.item_code', '=', 'items.code')
            ->select(
                'transfers.item_code',
                'items.description as item_description',
                \DB::raw('SUM(net_weight) as total_weight'),
                \DB::raw('SUM(no_of_pieces) as total_pieces'),
                'transfers.from_location_code',
                'transfers.to_location_code',
                )
            ->groupBy('item_code', 'items.description', 'from_location_code', 'to_location_code');
       
        if ($request->from_location) {
            $q->where('transfers.from_location_code', $request->from_location);
            $title .= ' from location ' . $request->from_location;
        }

        if ($request->to_location) {
            $q->where('transfers.to_location_code', $request->to_location);
            $title .= ' to location ' . $request->to_location;
        }

        if ($request->from_date) {
            $q->whereDate('transfers.created_at', '>=', $request->from_date);
            $title .= ' from ' . $request->from_date;
        }

        if ($request->to_date) {
            $q->whereDate('transfers.created_at', '<=', $request->to_date);
            $title .= ' to ' . $request->to_date;
        }

        if ($request->item_code) {
            $q->where('transfers.item_code', $request->item_code);
            $title .= ' for item ' . $request->item_code;
        }

        if ($request->from_idt_no) {
            $q->where('transfers.id', '>=', $request->from_idt_no);
            $title .= ' from IDT No. ' . $request->from_idt_no;
        }

        if ($request->to_idt_no) {
            $q->where('transfers.id', '<=', $request->to_idt_no);
            $title .= ' to IDT No. ' . $request->to_idt_no;
        }

        if ($request->user_id) {
            $q->where('transfers.user_id', $request->user_id);
            $username = DB::table('users')->where('id', $request->user_id)->value('username');
            $title .= ' issued by ' . $username;
        }

        if (!$request->from_date && !$request->to_date && !$request->from_location && !$request->to_location && !$request->item_code && !$request->user_id) {
            $q->whereDate('transfers.created_at', '>=', now()->subDays(30));
        }

        $data = $q->get();

        return Excel::download(new IDTSummaryExport($data), $title . '.xlsx');
    }
}
