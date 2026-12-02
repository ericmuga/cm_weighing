<?php

namespace App\Http\Controllers;

use App\Models\Helpers;
use App\Models\KitchenReceiver;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class KitchenReceiverController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Helpers $helpers)
    {
        $this->authorizeManager();

        $title = 'Kitchen Receivers';
        $receivers = KitchenReceiver::orderBy('name')->get();

        return view('stocks.kitchen_receivers', compact('title', 'helpers', 'receivers'));
    }

    public function store(Request $request)
    {
        $this->authorizeManager();

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'employee_number' => 'nullable|string|max:50|unique:kitchen_receivers,employee_number',
            'identity_number' => 'required|string|min:4|max:100',
            'active' => 'nullable|boolean',
        ]);

        KitchenReceiver::create([
            'name' => $validated['name'],
            'employee_number' => $validated['employee_number'] ?? null,
            'identity_hash' => Hash::make(KitchenReceiver::normalizeIdentifier($validated['identity_number'])),
            'active' => $request->boolean('active'),
        ]);

        Toastr::success('Kitchen receiver created successfully.', 'Success');

        return redirect()->route('kitchen_receivers');
    }

    public function update(Request $request, KitchenReceiver $receiver)
    {
        $this->authorizeManager();

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'employee_number' => 'nullable|string|max:50|unique:kitchen_receivers,employee_number,' . $receiver->id,
            'identity_number' => 'nullable|string|min:4|max:100',
            'active' => 'nullable|boolean',
        ]);

        $receiver->name = $validated['name'];
        $receiver->employee_number = $validated['employee_number'] ?? null;
        $receiver->active = $request->boolean('active');

        if (!empty($validated['identity_number'])) {
            $receiver->identity_hash = Hash::make(
                KitchenReceiver::normalizeIdentifier($validated['identity_number'])
            );
        }

        $receiver->save();

        Toastr::success('Kitchen receiver updated successfully.', 'Success');

        return redirect()->route('kitchen_receivers');
    }

    public function destroy(KitchenReceiver $receiver)
    {
        $this->authorizeManager();

        if ($receiver->transfers()->exists()) {
            $receiver->update(['active' => false]);
            Toastr::info('Receiver deactivated because they are linked to existing transfers.', 'Receiver retained');
        } else {
            $receiver->delete();
            Toastr::success('Kitchen receiver deleted successfully.', 'Success');
        }

        return redirect()->route('kitchen_receivers');
    }

    private function authorizeManager(): void
    {
        abort_unless(
            KitchenReceiver::canManage(Auth::user()->username ?? null),
            403,
            'You are not allowed to manage kitchen receivers.'
        );
    }
}
