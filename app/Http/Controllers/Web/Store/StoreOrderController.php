<?php

namespace App\Http\Controllers\Web\Store;

use App\Actions\Search\SearchTerm;
use App\Actions\Store\ManageStoreOrder;
use App\Actions\Store\ReconcileStoreReservations;
use App\Actions\Store\StoreContext;
use App\Actions\Store\StoreOrderFinance;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\CompleteStoreOrderRequest;
use App\Http\Requests\Store\OrderTransitionRequest;
use App\Models\FinancialAccount;
use App\Models\StoreSetting;
use App\Support\Sales\SalesReports;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StoreOrderController extends Controller
{
    public function index(Request $request, StoreContext $store): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:new,confirmed,dispatched,delivered,refused,return_pending,cancelled'],
            'expense_period' => ['nullable', 'in:day,week,month']]);
        $query = $store->orders($request->user());
        if (filled($filters['q'] ?? null)) {
            SearchTerm::apply($query, $filters['q'], ['customer_name', 'phone'], ['id']);
        }
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        $expenseGroups = collect();
        if ($request->user()->can('finance.view')) {
            $period = $filters['expense_period'] ?? 'month';
            $expression = match ($period) {
                'day' => "DATE_FORMAT(expenses.transaction_date, '%Y-%m-%d')",
                'week' => 'YEARWEEK(expenses.transaction_date, 3)',
                default => "DATE_FORMAT(expenses.transaction_date, '%Y-%m')",
            };
            $expenseGroups = DB::table('store_orders as orders')->join('expenses', 'expenses.id', '=', 'orders.courier_expense_id')
                ->whereIn('orders.branch_id', SalesReports::branches($request->user(), false)->modelKeys())
                ->where('expenses.status', 'approved')
                ->selectRaw($expression.' as period_key, COUNT(*) as order_count, SUM(expenses.amount_minor) as total_minor')
                ->groupBy('period_key')->orderByDesc('period_key')->limit(12)->get();
        }

        return view('store.admin.orders.index', ['entries' => $query->with(['invoice', 'items'])->latest('id')->paginate(20)->withQueryString(),
            'filters' => $filters, 'newCount' => $store->orders($request->user())->where('status', 'new')->count(),
            'storeName' => StoreSetting::find(1)?->name, 'expenseGroups' => $expenseGroups]);
    }

    public function show(Request $request, StoreContext $store, int $order): View
    {
        $entry = $store->orders($request->user())->with(['items.variant.product.images', 'events', 'payments', 'zone', 'invoice'])->findOrFail($order);
        $accounts = ($request->user()->can('sales.collect') || $request->user()->can('store.courier_settle')) ? FinancialAccount::where('branch_id', $entry->branch_id)
            ->whereIn('type', ['cash', 'bank', 'wallet'])->where('is_active', true)->where('is_posting', true)->get(['id', 'name', 'type']) : collect();

        $finance = app(StoreOrderFinance::class);
        $balances = $finance->balances($entry);
        $accountIssues = in_array($entry->status, ['new', 'confirmed', 'dispatched'], true) ? $finance->accountIssues() : [];
        if (! $request->user()->can('finance.view')) {
            $entry->setRelation('payments', $entry->payments->where('kind', 'collect')->values());
        }

        $storeName = StoreSetting::find(1)?->name;

        return view('store.admin.orders.show', compact('entry', 'accounts', 'balances', 'accountIssues', 'storeName'));
    }

    public function transition(OrderTransitionRequest $request, int $order, StoreContext $store, ManageStoreOrder $manage): RedirectResponse|JsonResponse
    {
        $entry = $store->orders($request->user())->findOrFail($order);
        try {
            $manage->transition($entry, $request->validated(), $request->user());
        } catch (AuthorizationException $exception) {
            return $this->orderError($request, $order, new HttpException(403, 'لا تملك الصلاحية المطلوبة لهذه الخطوة. اطلب من المالك مراجعة صلاحياتك.'));
        } catch (HttpException $exception) {
            if (! in_array($exception->getStatusCode(), [403, 409, 422], true)) {
                throw $exception;
            }

            return $this->orderError($request, $order, $exception);
        }

        return redirect()->to($this->orderUrl($request, $entry->id))->with('success', 'تم تحديث الطلب بنجاح.');
    }

    public function payment(OrderTransitionRequest $request, int $order, StoreContext $store, ManageStoreOrder $manage): RedirectResponse|JsonResponse
    {
        $entry = $store->orders($request->user())->findOrFail($order);
        try {
            $manage->payment($entry, $request->validated(), $request->user());
        } catch (AuthorizationException $exception) {
            return $this->orderError($request, $order, new HttpException(403, 'لا تملك الصلاحية المطلوبة لهذه العملية. اطلب من المالك مراجعة صلاحياتك.'));
        } catch (HttpException $exception) {
            if (! in_array($exception->getStatusCode(), [403, 409, 422], true)) {
                throw $exception;
            }

            return $this->orderError($request, $order, $exception);
        }

        return redirect()->to($this->orderUrl($request, $entry->id))->with('success', 'تم تسجيل العملية المالية مرة واحدة.');
    }

    public function reconcileReservations(Request $request, int $order, StoreContext $store, ReconcileStoreReservations $reconcile): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $entry = $store->orders($request->user())->findOrFail($order);
        try {
            $count = $reconcile->release($entry, $request->user(), $data['reason']);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return redirect()->route('inventory.review.index')->withErrors(['reservations' => $exception->getMessage()]);
        }

        return redirect()->route('inventory.review.index')->with('success', 'تم تحرير '.$count.' حجزًا عالقًا بعد التحقق من المستند والحركات.');
    }

    public function complete(CompleteStoreOrderRequest $request, int $order, StoreContext $store, ManageStoreOrder $manage): RedirectResponse|JsonResponse
    {
        $entry = $store->orders($request->user())->findOrFail($order);
        try {
            $manage->complete($entry, $request->validated(), $request->user());
        } catch (AuthorizationException $exception) {
            return $this->orderError($request, $order, new HttpException(403, 'لا تملك صلاحيات البيع والتحصيل أو تسوية المندوب المطلوبة.'));
        } catch (HttpException $exception) {
            if (! in_array($exception->getStatusCode(), [403, 409, 422], true)) {
                throw $exception;
            }

            return $this->orderError($request, $order, $exception);
        }

        return redirect()->to($this->orderUrl($request, $entry->id))
            ->with('success', 'تم تسجيل التسليم والبيع وما حدث فعليًا من قبض وتسوية مرة واحدة.');
    }

    private function orderError(Request $request, int $order, HttpException $exception): RedirectResponse|JsonResponse
    {
        $message = $exception->getMessage() ?: 'تغيّرت حالة الطلب. راجع الخطوة الحالية ثم أعد المحاولة.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $exception->getStatusCode());
        }

        return redirect()->to($this->orderUrl($request, $order))
            ->withInput()->withErrors(['order_action' => $message]);
    }

    private function orderUrl(Request $request, int $order): string
    {
        return route($request->routeIs('store.admin.*') ? 'store.admin.orders.show' : 'store.orders.show',
            ['order' => $order] + ($request->boolean('quick') ? ['quick' => 1] : []));
    }
}
