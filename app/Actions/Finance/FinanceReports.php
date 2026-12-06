<?php

namespace App\Actions\Finance;

use App\Actions\Finance\Expenses\RecognizePrepaidExpense;
use App\Actions\Inventory\ProgressiveOperation;
use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\IndependentDebt;
use App\Models\JournalLine;
use App\Models\OpeningStockEntry;
use App\Models\PurchaseInvoice;
use App\Models\SupplierDebtSettlement;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Sales\Money;
use App\Support\Sales\OperationContext;
use App\Support\Sales\SalesReports;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class FinanceReports
{
    public function supplier(int $supplierId, int $branchId): array
    {
        FinanceContext::ready();
        $operational = (int) PurchaseInvoice::where('supplier_id', $supplierId)->where('branch_id', $branchId)->where('status', 'approved')->with('corrections')->get()
            ->sum(fn ($invoice): int => $invoice->effective_total_minor - (int) $invoice->paid_minor);
        $ledger = Money::integer((string) JournalLine::where('supplier_id', $supplierId)->whereHas('entry', fn ($query) => $query->where('branch_id', $branchId))
            ->whereHas('account', fn ($query) => $query->where('code', 'supplier_payables'))->selectRaw('COALESCE(SUM(credit_minor),0)-COALESCE(SUM(debit_minor),0) AS due')->value('due'));
        $invoices = PurchaseInvoice::where('supplier_id', $supplierId)->where('branch_id', $branchId)->where('status', 'approved')->withSum(['payments as actual_paid' => fn ($query) => $query->where('status', 'approved')], 'amount_minor')->get(['id', 'paid_minor']);
        $settlementDrift = [];
        if (app(ManageSupplierDebtSettlement::class)->installed()) {
            $settlements = SupplierDebtSettlement::where('supplier_id', $supplierId)->where('branch_id', $branchId)->where('status', 'approved')
                ->withSum(['payments as actual_paid' => fn ($q) => $q->where('status', 'approved')], 'amount_minor')->get();
            $operational = Money::add($operational, Money::sum($settlements->map(fn ($row): int => $row->amount_minor - $row->paid_minor)->all()));
            $settlementDrift = $settlements->filter(fn ($row): bool => $row->paid_minor !== (int) $row->actual_paid)->pluck('id')->all();
        }
        $receivableOperational = 0;
        $receivableLedger = 0;
        if (app(ManageIndependentDebt::class)->installed()) {
            $debts = IndependentDebt::where('supplier_id', $supplierId)->where('branch_id', $branchId)->where('status', 'approved')
                ->withSum(['collections as collected_minor' => fn ($query) => $query->where('status', 'approved')], 'amount_minor')->get();
            $receivableOperational = Money::sum($debts->map(fn (IndependentDebt $debt): int => $debt->amount_minor - (int) $debt->collected_minor)->all());
            $receivableLedger = Money::integer((string) JournalLine::where('supplier_id', $supplierId)
                ->whereHas('entry', fn ($query) => $query->where('branch_id', $branchId))
                ->whereHas('account', fn ($query) => $query->where('code', 'supplier_receivables'))
                ->selectRaw('COALESCE(SUM(debit_minor),0)-COALESCE(SUM(credit_minor),0) AS due')->value('due'));
        }

        return ['operational_minor' => $operational, 'ledger_minor' => $ledger, 'difference_minor' => $operational - $ledger,
            'payment_cache_drift' => $invoices->filter(fn ($invoice) => (int) $invoice->paid_minor !== (int) $invoice->actual_paid)->pluck('id')->all(),
            'settlement_payment_cache_drift' => $settlementDrift, 'receivable_operational_minor' => $receivableOperational,
            'receivable_ledger_minor' => $receivableLedger, 'receivable_difference_minor' => $receivableOperational - $receivableLedger];
    }

    public function completeness(?array $branchIds = null): array
    {
        if (! FinanceContext::installed()) {
            return ['complete' => false, 'legacy_invoices' => null, 'legacy_payments' => null, 'message' => 'التحديث المالي لم يُطبق على هذه القاعدة بعد.'];
        }
        $unsupported = function ($query, string $table, string $class, string $event): void {
            $query->selectRaw('1')->from('journal_entries as posted')->whereColumn('posted.source_id', $table.'.id')
                ->whereColumn('posted.branch_id', $table.'.branch_id')
                ->where('posted.source_type', $class)->where('posted.event', $event)
                ->whereNotExists(fn ($reversal) => $reversal->selectRaw('1')->from('journal_entries as reversed')->whereColumn('reversed.reversal_of_id', 'posted.id'));
        };
        $invoices = PurchaseInvoice::where('status', 'approved')->where(fn ($q) => $q->whereNull('financial_posted_at')
            ->orWhereNotExists(fn ($proof) => $unsupported($proof, 'purchase_invoices', PurchaseInvoice::class, 'purchase')))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))->count();
        $payments = SupplierPayment::where('status', 'approved')->where(fn ($q) => $q->whereNull('financial_posted_at')
            ->orWhereNotExists(fn ($proof) => $unsupported($proof, 'supplier_payments', SupplierPayment::class, 'supplier_payment')))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))->count();
        $openings = OpeningStockEntry::where('status', 'approved')->whereNotExists(fn ($q) => $unsupported($q, 'opening_stock_entries', OpeningStockEntry::class, 'opening'))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))->count();
        $unknownAccounts = FinancialAccount::whereIn('type', ['cash', 'bank', 'wallet'])->where('is_active', true)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->whereNotExists(fn ($q) => $unsupported($q, 'financial_accounts', FinancialAccount::class, 'opening'))->count();
        $missingAccounts = array_diff(array_keys(ManageFinancialAccountsAction::SYSTEM), FinancialAccount::where('type', 'system')->pluck('code')->all());
        $history = DB::table('stock_movements')->where('stock_bucket', 'available')->groupBy('branch_id', 'product_variant_id')
            ->select('branch_id', 'product_variant_id')->selectRaw('SUM(quantity_change) AS quantity, SUM(value_change_minor) AS value_minor, SUM(value_change_minor IS NULL) AS unknown_values');
        $unreadyStocks = DB::table('inventories as stock')->leftJoinSub($history, 'history', fn ($join) => $join->on('history.branch_id', '=', 'stock.branch_id')->on('history.product_variant_id', '=', 'stock.product_variant_id'))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('stock.branch_id', $branchIds))
            ->where(fn ($q) => $q->whereNull('stock.value_minor')->orWhereRaw('stock.quantity <> COALESCE(history.quantity,0)')
                ->orWhereRaw('stock.value_minor <> COALESCE(history.value_minor,0)')->orWhere('history.unknown_values', '>', 0))->count();
        $progressiveIds = AuditEvent::where('subject_type', Branch::class)->where('action', 'operation.progressive_started')
            ->whereIn('subject_id', Branch::whereNull('opening_stock_closed_at')->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds))->select('id'))->distinct()->pluck('subject_id')->all();
        $dueAllocations = RecognizePrepaidExpense::overdue($branchIds);
        $complete = $invoices === 0 && $payments === 0 && $openings === 0 && $unknownAccounts === 0 && $missingAccounts === [] && $unreadyStocks === 0 && $progressiveIds === [] && $dueAllocations === 0;

        return ['complete' => $complete, 'legacy_invoices' => $invoices, 'legacy_payments' => $payments,
            'legacy_openings' => $openings, 'unknown_account_openings' => $unknownAccounts, 'missing_system_accounts' => array_values($missingAccounts),
            'unready_inventory_positions' => $unreadyStocks, 'progressive_branches' => $progressiveIds, 'due_expense_allocations' => $dueAllocations,
            'message' => $dueAllocations > 0 ? 'توجد حصص مصروفات مستحقة غير مرحلة؛ راجع توزيع المصروفات قبل اعتماد نتائج الفترة.' : ($progressiveIds !== [] ? ProgressiveOperation::WARNING : (! $complete ? 'بيانات مالية غير مكتملة: توجد مصادر بلا قيد فعال أو أرصدة بداية غير معتمدة. الأرقام جزئية وليست رصيدًا أو ربحًا نهائيًا؛ راجع الانتقال وجاهزية المخزون.' : 'المصادر المسجلة مدمجة؛ مطابقة الرصيد بالنقد وكشف البنك حكم مستقل.'))];
    }

    public function periodFor(User $actor, array $filters): array
    {
        OperationContext::branch($actor, (int) $filters['branch_id'], 'finance.view', false);

        return $this->buildPeriod($filters, $actor->can('sales.view_cost'));
    }

    public function period(array $filters): array
    {
        return $this->buildPeriod($filters, true);
    }

    private function buildPeriod(array $filters, bool $includeCost): array
    {
        $sales = app(SalesReports::class)->summary($filters, $includeCost);
        $base = DB::table('journal_lines as lines')->join('journal_entries as entries', 'entries.id', '=', 'lines.journal_entry_id')
            ->join('financial_accounts as accounts', 'accounts.id', '=', 'lines.financial_account_id')
            ->where('entries.branch_id', $filters['branch_id'])->where('entries.transaction_date', '>=', $filters['from'])->where('entries.transaction_date', '<', CarbonImmutable::parse($filters['to'])->addDay()->toDateString());
        $expenses = Money::integer((string) (clone $base)->where('accounts.code', 'operating_expenses')->selectRaw('COALESCE(SUM(debit_minor),0)-COALESCE(SUM(credit_minor),0) AS amount')->value('amount'));
        $variance = Money::integer((string) (clone $base)->where('accounts.code', 'cash_variance')->selectRaw('COALESCE(SUM(debit_minor),0)-COALESCE(SUM(credit_minor),0) AS amount')->value('amount'));

        $delivery = -Money::integer((string) (clone $base)->where('accounts.code', 'delivery_revenue')->selectRaw('COALESCE(SUM(debit_minor),0)-COALESCE(SUM(credit_minor),0) AS amount')->value('amount'));
        $report = $sales + ['expenses_minor' => $expenses, 'variance_minor' => $variance, 'delivery_revenue_minor' => $delivery, 'operating_income_minor' => Money::add($sales['net_sales_minor'], $delivery)];
        if ($includeCost) {
            $result = $sales['gross_profit_minor'] + $delivery - $expenses - $sales['inventory_loss_minor'] - $variance;
            $report += ['result_minor' => $result,
                'gross_margin_percent' => $this->percentage($sales['gross_profit_minor'], $sales['net_sales_minor']),
                'operating_margin_percent' => $this->percentage($result, $report['operating_income_minor'])];
        }

        return $report;
    }

    private function percentage(int $numerator, int $netSales): ?string
    {
        if ($netSales === 0) {
            return null;
        }

        return (string) BigDecimal::of($numerator)->multipliedBy(100)->dividedBy($netSales, 2, RoundingMode::HalfUp);
    }
}
