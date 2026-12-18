<?php

namespace App\Http\Controllers;

use App\Models\Helpers;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Brian2694\Toastr\Facades\Toastr;

class CustomerController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function listCustomers(Helpers $helpers) {
        $title = 'Customers';
        $entries = Customer::all();
        return view('customer-list', compact('title', 'entries', 'helpers'));

    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'phone_number' => 'required|string|max:20',
            'location' => 'nullable|string|max:50',
            'kra_pin' => 'nullable|string|max:11',
        ]);
    }

    public function createCustomer(Request $request) {
        $data = $this->validated($request);

        try {
            Customer::create($data);
            Toastr::success('Customer created successfully', 'Success');
            return redirect()->back();

        } catch (\Exception $e) {
            Log::error($e->getMessage());
            Toastr::error($e->getMessage(), 'Error!');
            return redirect()->back();
        }
    }

    public function updateCustomer(Request $request, $id = null) {
        $data = $this->validated($request);
        $customer = Customer::findOrFail($id);

        try {
            $customer->fill($data);

            // Get only the changed fields
            if ($customer->isDirty()) {
                // Save only the changed attributes to the database
                $customer->save();
                Toastr::success('Customer updated successfully', 'Success');
                return redirect()->back();
            } else {
                Toastr::info('No changes made', 'Info');
                return redirect()->back();
            }
        } catch (\Exception $e) {
            Log::error($e->getMessage());
            Toastr::error($e->getMessage(), 'Error!');
            return redirect()->back();
        }
        
    }
}
