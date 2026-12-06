<?php

namespace App\Http\Controllers\Web\Finance;

use App\Actions\Finance\ManageIndependentDebt;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\ApproveIndependentDebtRequest;
use App\Http\Requests\Finance\CollectIndependentDebtRequest;
use App\Http\Requests\Finance\ReverseIndependentDebtRequest;
use App\Http\Requests\Finance\StoreIndependentDebtRequest;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\IndependentDebt;
use App\Models\IndependentDebtCollection;
use App\Models\Supplier;
use App\Support\Sales\OperationContext;
use App\Support\Sales\SalesReports;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IndependentDebtController extends Controller
{
    public function createSupplier(Request $request, Supplier $supplier, ManageIndependentDebt $action): View
    {
        return $this->create($request, $supplier, 'supplier', $action);
    }

    public function createCustomer(Request $request, Customer $customer, ManageIndependentDebt $action): View
    {
        return $this->create($request, $customer, 'customer', $action);
    }

    public function store(StoreIndependentDebtRequest $request, ManageIndependentDebt $action): RedirectResponse
    {
        $debt = $action->save($request->validated(), $request->user());

        return redirect()->route('finance.independent-debts.show', $debt)
            ->with('success', 'حُفظت المديونية كمسودة. راجع أثرها ثم اعتمدها صراحةً.');
    }

    public function show(Request $request, IndependentDebt $debt): View
    {
        $this->authorizeDocument($request, $debt);
        $debt->load(['branch', 'supplier', 'customer', 'collections.account']);
        $collected = (int) $debt->collections->where('status', 'approved')->sum('amount_minor');
        $remaining = max(0, $debt->amount_minor - $collected);
        $accounts = FinancialAccount::where('branch_id', $debt->branch_id)->where('is_active', true)
            ->whereIn('type', ['cash', 'bank', 'wallet'])->orderBy('name')->get(['id', 'name', 'type']);

        return view('finance.independent-debts.show', compact('debt', 'collected', 'remaining', 'accounts'));
    }

    public function review(Request $request, IndependentDebt $debt, ManageIndependentDebt $action): RedirectResponse
    {
        $review = $action->review($debt, $request->user());
        if ($review['issues'] !== []) {
            return back()->withErrors(['review' => implode(' ', $review['issues'])]);
        }

        return redirect()->route('finance.independent-debts.show', $debt)
            ->with('success', 'اكتملت المعاينة. راجع الأثر الظاهر ثم أكد الاعتماد.');
    }

    public function approve(ApproveIndependentDebtRequest $request, IndependentDebt $debt, ManageIndependentDebt $action): RedirectResponse
    {
        $action->approve($debt, $request->validated(), $request->user());

        return redirect()->route('finance.independent-debts.show', $debt)
            ->with('success', 'اعتمدت المديونية ورُحّل قيدها المتوازن دون حركة مخزون أو صندوق.');
    }

    public function collect(CollectIndependentDebtRequest $request, IndependentDebt $debt, ManageIndependentDebt $action): RedirectResponse
    {
        $action->collect($debt, $request->validated(), $request->user());

        return redirect()->route('finance.independent-debts.show', $debt)
            ->with('success', 'سُجل التحصيل وتحدّث الرصيد المتبقي.');
    }

    public function reverseCollection(ReverseIndependentDebtRequest $request, IndependentDebtCollection $collection, ManageIndependentDebt $action): RedirectResponse
    {
        $action->reverseCollection($collection, $request->user(), $request->validated('reason'));

        return redirect()->route('finance.independent-debts.show', $collection->independent_debt_id)
            ->with('success', 'عُكس التحصيل بقيد عكسي مع الاحتفاظ بسجله.');
    }

    public function reverse(ReverseIndependentDebtRequest $request, IndependentDebt $debt, ManageIndependentDebt $action): RedirectResponse
    {
        $action->reverse($debt, $request->user(), $request->validated('reason'));

        return redirect()->route('finance.independent-debts.show', $debt)
            ->with('success', 'عُكست المديونية رسميًا مع الاحتفاظ بالمستند والقيد الأصليين.');
    }

    private function create(Request $request, Model $party, string $partyType, ManageIndependentDebt $action): View
    {
        abort_unless($action->installed(), 503, 'تحديث مستندات المديونية المستقلة لم يُطبق على هذه البيئة بعد.');
        abort_if(method_exists($party, 'trashed') && $party->trashed(), 409, 'استعد الجهة المؤرشفة قبل تسجيل مديونية جديدة.');
        $branches = SalesReports::branches($request->user(), false);

        return view('finance.independent-debts.create', compact('party', 'partyType', 'branches'));
    }

    private function authorizeDocument(Request $request, IndependentDebt $debt): void
    {
        $ability = collect(['finance.view', 'finance.transition_review', 'finance.treasury.manage', 'finance.reverse'])
            ->first(fn (string $permission): bool => $request->user()->can($permission));
        abort_unless($ability, 403);
        OperationContext::branch($request->user(), $debt->branch_id, $ability, false);
        abort_unless($request->user()->can($debt->supplier_id ? 'purchases.view' : 'sales.customers'), 403);
    }
}
