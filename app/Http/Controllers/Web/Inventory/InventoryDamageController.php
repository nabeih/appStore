<?php

namespace App\Http\Controllers\Web\Inventory;

use App\Actions\Inventory\ManageInventoryDamage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\ProcessInventoryDamageRequest;
use App\Http\Requests\Inventory\ReverseInventoryDamageRequest;
use App\Http\Requests\Inventory\StoreInventoryDamageRequest;
use App\Models\Inventory;
use App\Models\InventoryDamageCase;
use App\Models\InventoryDamageEvent;
use App\Models\Supplier;
use App\Support\Sales\SalesReports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryDamageController extends Controller
{
    public function index(Request $request): View
    {
        $branches = SalesReports::branches($request->user(), false);
        $branchIds = $branches->modelKeys();
        $cases = InventoryDamageCase::with(['branch', 'variant.product', 'variant.color', 'variant.size', 'saleReturnItem.saleReturn', 'events'])
            ->whereIn('branch_id', $branchIds)->when($request->integer('branch_id'), fn ($query, $branchId) => $query->where('branch_id', $branchId))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest('id')->paginate(30)->withQueryString();
        $stocks = Inventory::with(['branch', 'productVariant.product', 'productVariant.color', 'productVariant.size'])
            ->whereIn('branch_id', $branchIds)->where('quantity', '>', 0)->orderBy('branch_id')->limit(500)->get();
        $suppliers = Supplier::orderBy('name')->get(['id', 'name']);

        return view('inventory.damage.index', compact('cases', 'stocks', 'suppliers', 'branches'));
    }

    public function store(StoreInventoryDamageRequest $request, ManageInventoryDamage $damage): RedirectResponse
    {
        $case = $damage->store($request->validated(), $request->user());

        return redirect()->route('inventory.damage.index', ['case' => $case->id])->with('success', 'عُزلت البضاعة عن الرصيد المتاح ووُثّقت تكلفتها.');
    }

    public function process(ProcessInventoryDamageRequest $request, InventoryDamageCase $damageCase, ManageInventoryDamage $damage): RedirectResponse
    {
        $damage->process($damageCase, $request->validated(), $request->user());

        return back()->with('success', 'حُفظت معالجة البضاعة وسُجل أثرها المخزني والمالي.');
    }

    public function reverse(ReverseInventoryDamageRequest $request, InventoryDamageEvent $damageEvent, ManageInventoryDamage $damage): RedirectResponse
    {
        $damage->reverse($damageEvent, $request->validated(), $request->user());

        return back()->with('success', 'عُكست آخر معالجة مع الحفاظ على سجلها.');
    }
}
