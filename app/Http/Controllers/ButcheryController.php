<?php

namespace App\Http\Controllers;

use App\Models\Helpers;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Exports\DeboningReportSummaryExport;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;

class ButcheryController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function dashboard(Helpers $helpers)
    {
        $title = 'Butchery Dashboard';
        $scale_filter = 'butchery';

        return view('butchery.dashboard', compact('title', 'helpers', 'scale_filter'));
        
    }

    public function scale2(Helpers $helpers)
    {
        $title = 'Butchery Scale 2';
        $scale_filter = 'butchery';

        $configs = Cache::remember('butch-scale_configs', now()->addHours(10), function () use($scale_filter) {
            return DB::table('scale_configs')
                ->where('section', $scale_filter)
                ->get();
        });

        $data = DB::table('butchery_sides')
            ->select('id', 'carcass_count', 'product_code', 'scale_reading', 'tareweight', 'netweight', 'is_manual', 'created_at')
            ->whereDate('created_at', today())
            ->orderBy('id', 'desc')
            ->get();

        return view('butchery.scale2', compact('title', 'scale_filter', 'configs', 'data', 'helpers'));
    }

    public function scale2Save(Request $request)
    {
        // dd($request->all());

        $validatedData = $this->validate($request, [
            'side_count' => 'required',
            'net_weight' => 'required|numeric',
        ]);

        if (!$validatedData) {
            return redirect()->back()->withErrors($validatedData)->withInput();
        }

        $manual_weight = 0;
        if ($request->manual_weight == 'on') {
            $manual_weight = 1;
        }
        try {
            DB::table('butchery_sides')->insert([
            'carcass_count'=> $request->side_count,
            'product_code'=> 'BG1021',
            'scale_reading'=> $request->reading,
            'tareweight'=> $request->tare_weight,
            'netweight'=> $request->net_weight,
            'is_manual'=> $manual_weight,
            'user_id' => Auth::id(),
            ]);

            Toastr::success('Butchery side weight saved successfully', 'Success');
            return redirect()->back()->withInput();

        } catch (\Exception $e) {
            Log::error($e->getMessage());
            Toastr::error($e->getMessage(), 'Error!');
            return redirect()->back();
        }
    }    

    public function scale3()
    {
        $title = 'Butchery';
        $scale_filter = 'butchery';

        $deboning_data = DB::table('deboning as a')
            ->leftJoin('items as b', 'a.product_code', '=', 'b.code' )
            ->select('a.id', 'b.description', 'a.product_code', 'a.scale_reading', 'a.tareweight', 'a.netweight', 'a.is_manual', 'a.no_of_pieces', 'a.process_code', 'a.narration', 'a.created_at')
            ->whereDate('a.created_at', today())
            ->orderBy('a.id', 'desc')
            ->get();

        $products = DB::table('items')
            ->select('id', 'code', 'description')
            ->where('category', 'cm-prod')
            ->orderBy('code', 'asc')
            ->get();

        $configs = Cache::remember('butch-scale_configs', now()->addHours(10),  function () use($scale_filter) {
                return DB::table('scale_configs')
                    ->where('section', $scale_filter)
                    ->get();
            });

        $vessels = Cache::remember('vessels', now()->addHours(12), function () {
            return DB::table('transfer_vessels')
                ->select('name', 'tare_weight')
                ->orderBy('id', 'asc')
                ->get();
        });

        return view('butchery.scale3', compact('title', 'scale_filter', 'products', 'configs', 'deboning_data', 'vessels'));
    }

    public function scale3Save(Request $request)
    {
        // dd($request->all());

        $validatedData = $this->validate($request, [
            'product' => 'required',
            'net' => 'required|numeric',
        ]);


        if (!$validatedData) {
            return redirect()->back()->withErrors($validatedData)->withInput();
        }

        // dd('validated');

        $manual_weight = 0;
        if ($request->manual_weight == 'on') {
            $manual_weight = 1;
        }
        try {
            DB::table('deboning')->insert([
                'no_of_pieces'=> $request->no_of_pieces,
                'product_code'=> $request->product,
                'scale_reading'=> $request->reading,
                'tareweight'=> $request->tareweight,
                'netweight'=> $request->net,
                'process_code'=> $request->production_process_code,
                'is_manual'=> $manual_weight,
                'narration'=> $request->desc,
                'user_id' => Auth::id(),
            ]);

            Toastr::success('Deboning weight saved successfully', 'Success');
            return redirect()->back()->withInput();

        } catch (\Exception $e) {
            Log::error($e->getMessage());
            Toastr::error($e->getMessage(), 'Error!');
            return redirect()->back();
        }
    } 

    public function scale3Update(Request $request)
    {
        $data = $request->validate([
            'item_id' => 'required|integer',
            'edit_product' => 'required|exists:items,code',
            'edit_weight' => 'required|numeric|gt:0',
            'edit_tareweight' => 'required|numeric|min:0|lt:edit_weight',
            'edit_no_pieces' => 'nullable|integer|min:0',
            'edit_narration' => 'nullable|string|max:255',
        ]);

        try {
            // The page only offers today's entries for editing
            $updated = DB::table('deboning')->where('id', $data['item_id'])->whereDate('created_at', today())->update([
                'product_code' => $data['edit_product'],
                'scale_reading' => $data['edit_weight'],
                'tareweight' => $data['edit_tareweight'],
                'netweight' => round($data['edit_weight'] - $data['edit_tareweight'], 2),
                'no_of_pieces' => $data['edit_no_pieces'] ?? null,
                'narration' => $data['edit_narration'] ?? null,
                'updated_at' => now(),
            ]);

            if (!$updated) {
                Toastr::error('Only entries weighed today can be edited.', 'Error!');
                return redirect()->back();
            }

            Toastr::success('Deboning weight updated successfully', 'Success');
            return redirect()->back()->withInput();

        } catch (\Exception $e) {
            Log::error($e->getMessage());
            Toastr::error($e->getMessage(), 'Error!');
            return redirect()->back();
        }
    }

    public function deboningReport(Request $request, $filter = null) { 
        $title = 'Deboning report'; 
        
        $scale_filter = 'butchery';

        $report_data = DB::table('deboning as a') 
            ->leftJoin('items as b', 'a.product_code', '=', 'b.code' ) 
            ->select('a.id', 'b.description', 'a.product_code', 'a.scale_reading', 'a.tareweight', 'a.netweight', 'a.is_manual', 'a.no_of_pieces', 'a.process_code', 'a.narration', 'a.created_at') 
            ->orderBy('a.created_at', 'desc') 
            ->when(is_null($filter), function ($query) {
                return $query->whereDate('a.created_at', '>=', now()->subDays(3)->toDateString());
            })
            ->when($filter === 'today', function ($query) {
                return $query->whereDate('a.created_at', today());
            })
            ->when(!is_null($filter) && $filter !== 'today', function ($query) {
                return $query->whereDate('a.created_at', '>=', now()->subWeek()->toDateString());
            })
            ->orderByDesc('id')
            ->get();

        // dd($report_data);
        
        return view('butchery.scale3-report', compact('title', 'report_data', 'scale_filter', 'filter')); 
    }  

    public function deboningReportExport(Request $request) {

        $request->validate([
            'item_code' => 'nullable|string',
            'from_date' => 'required|date',
            'to_date' => 'required|date',
        ]);

        $fromDate = Carbon::parse($request->from_date)->startOfDay();
        $toDate = Carbon::parse($request->to_date)->endOfDay();

        $query = DB::table('deboning as a') 
            ->leftJoin('items as b', 'a.product_code', '=', 'b.code' ) 
            ->select('a.id', 'b.description', 'a.product_code', 'a.scale_reading', 'a.tareweight', 'a.netweight', 'a.is_manual', 'a.no_of_pieces', 'a.process_code', 'a.narration', 'a.created_at') 
            ->orderBy('a.created_at', 'desc');

        if ($request->item_code) {
            $query->where('a.product_code', $request->item_code);
        }

        if ($request->from_date && $request->to_date) {
            $query->whereBetween('a.created_at', [$fromDate, $toDate]);
        }

        $report_data = $query->get();

        $export = new \App\Exports\DeboningReportExport($report_data);
        return \Maatwebsite\Excel\Facades\Excel::download($export, 'deboning_report.xlsx');
    }

    public function deboningReportExportSummary(Request $request){
        $request->validate([
            'item_code' => 'nullable|string',
            'from_date' => 'required|date',
            'to_date' => 'required|date',
        ]);

        $fromDate = Carbon::parse($request->from_date)->startOfDay();
        $toDate = Carbon::parse($request->to_date)->endOfDay();

        $query = DB::table('deboning as a') 
            ->leftJoin('items as b', 'a.product_code', '=', 'b.code' ) 
            ->select('a.product_code', 'b.description', DB::raw('SUM(a.netweight) as total_netweight'), DB::raw('SUM(a.no_of_pieces) as total_pieces'), DB::raw('COUNT(a.id) as total_records'))
            ->groupBy('a.product_code', 'b.description')
            ->orderBy('a.product_code', 'asc');

        if ($request->item_code) {
            $query->where('a.product_code', $request->item_code);
        }

        if ($request->from_date && $request->to_date) {
            $query->whereBetween('a.created_at', [$fromDate, $toDate]);
        }

        $report_data = $query->get();

        $export = new DeboningReportSummaryExport($report_data);
        return Excel::download($export, 'deboning_report_summary.xlsx');
    }
}
