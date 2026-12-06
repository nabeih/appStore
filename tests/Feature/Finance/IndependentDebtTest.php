<?php

namespace Tests\Feature\Finance;

use App\Actions\Finance\FinanceReports;
use App\Actions\Finance\ManageFinancialAccountsAction;
use App\Actions\Finance\ManageIndependentDebt;
use App\Models\FinancialAccount;
use App\Models\IndependentDebt;
use App\Models\IndependentDebtCollection;
use App\Models\Inventory;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Guidance\GuidanceException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Sales\SalesTestCase;

class IndependentDebtTest extends SalesTestCase
{
    private Supplier $supplier;

    public function refreshDatabase(): void
    {
        $connection = DB::connection();
        if (! app()->environment('testing') || app()->configurationIsCached() || $connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== 'appstore_account_status_20261118_tests'
            || $connection->getConfig('host') !== '127.0.0.1' || $connection->getConfig('url')
            || ! RefreshDatabaseState::$migrated) {
            throw new \LogicException('Use the guarded isolated MySQL test database.');
        }
        parent::refreshDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->supplier = Supplier::factory()->create();
        app(ManageFinancialAccountsAction::class)->opening($this->cash, [
            'opening_balance' => '0', 'confirm_opening' => true, 'reason' => 'رصيد صفر موثق للاختبار المعزول',
        ], $this->owner);
    }

    public function test_migration_provisions_protected_classified_accounts(): void
    {
        $supplierReceivables = FinancialAccount::where('code', 'supplier_receivables')->sole();
        $compensation = FinancialAccount::where('code', 'compensation_revenue')->sole();
        $this->assertSame(['system', 'asset', 'debit', true, true], [$supplierReceivables->type, $supplierReceivables->account_group,
            $supplierReceivables->normal_balance, $supplierReceivables->is_posting, $supplierReceivables->is_protected]);
        $this->assertSame(['system', 'revenue', 'credit', true, true], [$compensation->type, $compensation->account_group,
            $compensation->normal_balance, $compensation->is_posting, $compensation->is_protected]);
    }

    public function test_customer_compensation_posts_once_without_touching_cash_or_stock(): void
    {
        $action = app(ManageIndependentDebt::class);
        $data = $this->debtData('customer', $this->customer->id, 'compensation', '1000.00');
        $inventory = Inventory::count();
        $movements = StockMovement::count();
        $cash = $this->balance('CASH-TEST');
        $draft = $action->save($data, $this->owner);
        $review = $action->review($draft, $this->owner);
        $this->assertSame([], $review['issues']);
        $this->assertSame('reviewed', $draft->fresh()->status);
        $approved = $action->approve($draft, ['revision' => $review['revision'], 'confirmed' => true], $this->owner);
        $action->approve($approved, ['revision' => $review['revision'], 'confirmed' => true], $this->owner);

        $this->assertSame('approved', $approved->status);
        $this->assertSame(1, JournalEntry::where('source_type', $draft->getMorphClass())->where('source_id', $draft->id)->count());
        $this->assertSame(100000, $this->balance('receivables'));
        $this->assertSame(-100000, $this->balance('compensation_revenue'));
        $this->assertSame($cash, $this->balance('CASH-TEST'));
        $this->assertSame($inventory, Inventory::count());
        $this->assertSame($movements, StockMovement::count());
        $this->assertBalanced();
    }

    public function test_supplier_opening_partial_collection_replay_and_full_reversal(): void
    {
        $action = app(ManageIndependentDebt::class);
        $inventory = Inventory::all()->toArray();
        $movements = StockMovement::all()->toArray();
        $draft = $action->save($this->debtData('supplier', $this->supplier->id, 'opening', '5000.00'), $this->owner);
        $review = $action->review($draft, $this->owner);
        $debt = $action->approve($draft, ['revision' => $review['revision'], 'confirmed' => true], $this->owner);
        $collectionData = ['client_uuid' => (string) Str::uuid(), 'collection_date' => now()->toDateString(),
            'amount' => '1500.00', 'account_id' => $this->cash->id, 'reason' => 'تحصيل جزئي موثق', 'reference' => 'RC-1'];
        $collection = $action->collect($debt, $collectionData, $this->owner);
        $action->collect($debt, $collectionData, $this->owner);
        $finalCollection = $action->collect($debt, array_replace($collectionData, [
            'client_uuid' => (string) Str::uuid(), 'amount' => '3500.00', 'reference' => 'RC-2',
        ]), $this->owner);

        $this->assertSame(2, IndependentDebtCollection::count());
        $this->assertSame(0, $this->balance('supplier_receivables'));
        $this->assertSame(500000, $this->balance('CASH-TEST'));
        try {
            $action->reverse($debt, $this->owner, 'عكس الأصل قبل التحصيل');
            $this->fail('Debt reversal must require reversing collections first.');
        } catch (ValidationException) {
            $this->assertSame('approved', $debt->fresh()->status);
        }
        $action->reverseCollection($finalCollection, $this->owner, 'إلغاء التحصيل الكامل');
        $action->reverseCollection($collection, $this->owner, 'إلغاء التحصيل الموثق');
        $action->reverseCollection($collection->fresh(), $this->owner, 'إعادة طلب العكس');
        $action->reverse($debt, $this->owner, 'عكس المديونية بعد عكس التحصيل');
        $action->reverse($debt->fresh(), $this->owner, 'إعادة طلب العكس');

        $this->assertSame(0, $this->balance('supplier_receivables'));
        $this->assertSame(0, $this->balance('opening_equity'));
        $this->assertSame(0, $this->balance('CASH-TEST'));
        $this->assertSame($inventory, Inventory::all()->toArray());
        $this->assertSame($movements, StockMovement::all()->toArray());
        $this->assertBalanced();
    }

    public function test_request_replay_conflict_and_branch_isolation(): void
    {
        $action = app(ManageIndependentDebt::class);
        $data = $this->debtData('customer', $this->customer->id, 'compensation', '100.00');
        $draft = $action->save($data, $this->owner);
        $this->assertTrue($draft->is($action->save($data, $this->owner)));
        try {
            $action->save(array_replace($data, ['amount' => '101.00']), $this->owner);
            $this->fail('A reused operation UUID must reject changed data.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        try {
            $action->save(array_replace($data, ['client_uuid' => (string) Str::uuid(), 'amount' => '101.00']), $this->owner);
            $this->fail('The same supporting reference must not create another debt with a changed amount.');
        } catch (ValidationException) {
            $this->assertSame(1, IndependentDebt::count());
        }

        $otherBranch = DB::table('branches')->insertGetId(['name' => 'فرع آخر']);
        $role = Role::create(['name' => 'independent-debt-branch-test', 'display_name' => 'اختبار فرع', 'is_active' => true]);
        $role->permissions()->sync($this->owner->role->permissions->where('name', '!=', 'sales.all_branches')->pluck('id'));
        $other = User::factory()->create(['branch_id' => $otherBranch, 'role_id' => $role->id]);
        $this->expectException(HttpException::class);
        $action->review($draft, $other);
    }

    public function test_mysql_party_constraint_and_closed_period_guard(): void
    {
        $base = ['client_uuid' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64),
            'origin_fingerprint' => str_repeat('b', 64), 'branch_id' => $this->branchId, 'supplier_id' => $this->supplier->id,
            'customer_id' => $this->customer->id, 'created_by' => $this->owner->id, 'status' => 'draft', 'kind' => 'compensation',
            'origin_date' => now()->toDateString(), 'posting_date' => now()->toDateString(), 'amount_minor' => 100,
            'reference' => 'INVALID', 'reason' => 'اختبار قيد قاعدة البيانات', 'created_at' => now(), 'updated_at' => now()];
        try {
            DB::table('independent_debts')->insert($base);
            $this->fail('MySQL must reject a document with two parties.');
        } catch (QueryException) {
            $this->assertSame(0, IndependentDebt::where('reference', 'INVALID')->count());
        }

        DB::table('branches')->where('id', $this->branchId)->update(['financial_closed_through' => now()->toDateString()]);
        $this->expectException(GuidanceException::class);
        app(ManageIndependentDebt::class)->save($this->debtData('customer', $this->customer->id, 'compensation', '50.00'), $this->owner);
    }

    public function test_financial_permission_cannot_bypass_party_access(): void
    {
        $role = Role::create(['name' => 'independent-debt-finance-only', 'display_name' => 'مالية دون وصول للجهات', 'is_active' => true]);
        $role->permissions()->sync($this->owner->role->permissions->where('name', 'finance.transition_review')->pluck('id'));
        $restricted = User::factory()->create(['branch_id' => $this->branchId, 'role_id' => $role->id]);

        $this->expectException(AuthorizationException::class);
        app(ManageIndependentDebt::class)->save($this->debtData('supplier', $this->supplier->id, 'compensation', '50.00'), $restricted);
    }

    public function test_new_debt_rejects_historical_tracking_field_with_a_clear_arabic_message(): void
    {
        $data = $this->debtData('supplier', $this->supplier->id, 'compensation', '50.00');
        $data['tracking_started_on'] = now()->subYear()->toDateString();

        $this->post(route('finance.independent-debts.store'), $data)
            ->assertSessionHasErrors(['tracking_started_on' => 'لا تستخدم تاريخ بدء التتبع مع مبلغ جديد مستحق؛ سجله كتاريخ اليوم.']);
        $this->assertDatabaseCount('independent_debts', 0);
    }

    public function test_supplier_web_workflow_updates_statement_and_reconciliation(): void
    {
        $this->get(route('suppliers.independent-debts.create', $this->supplier))
            ->assertOk()->assertSee('تسجيل دين على المورد')->assertSee('مبلغ جديد مستحق للمحل')
            ->assertSee('رصيد سابق قبل استخدام النظام')->assertSee('independent-debt-form.js', false)
            ->assertSee('independent-debt-kind-options', false)->assertSee('date-picker.js', false)
            ->assertSee('data-independent-debt-section="opening"', false);
        $data = $this->debtData('supplier', $this->supplier->id, 'compensation', '1000.00');
        $this->post(route('finance.independent-debts.store'), $data)->assertRedirect();
        $debt = IndependentDebt::sole();
        $this->assertSame('draft', $debt->status);

        $this->post(route('finance.independent-debts.review', $debt))->assertRedirect(route('finance.independent-debts.show', $debt));
        $debt->refresh();
        $this->assertSame('reviewed', $debt->status);
        $this->get(route('finance.independent-debts.show', $debt))->assertOk()
            ->assertSee($debt->number)->assertSee('تعويض مستقل مستحق')->assertSee('لنا');
        $this->post(route('finance.independent-debts.approve', $debt), [
            'revision' => $debt->approval_scope, 'confirmed' => '1',
        ])->assertRedirect(route('finance.independent-debts.show', $debt));
        $this->post(route('finance.independent-debts.collect', $debt), [
            'client_uuid' => (string) Str::uuid(), 'collection_date' => now()->toDateString(), 'amount' => '250.00',
            'account_id' => $this->cash->id, 'reference' => 'WEB-COLLECT', 'reason' => 'تحصيل جزئي موثق',
        ])->assertRedirect(route('finance.independent-debts.show', $debt));

        $report = app(FinanceReports::class)->supplier($this->supplier->id, $this->branchId);
        $this->assertSame(75000, $report['receivable_operational_minor']);
        $this->assertSame(75000, $report['receivable_ledger_minor']);
        $this->assertSame(0, $report['receivable_difference_minor']);
        $this->get(route('suppliers.show', $this->supplier))->assertOk()->assertSee($debt->number)->assertSee('المتبقي لنا');
        $this->get(route('suppliers.index'))->assertOk()->assertSee('لنا على المورد')->assertSee('750.00');
        $this->get(route('finance.suppliers.show', [$this->supplier, 'branch_id' => $this->branchId]))
            ->assertOk()->assertSee('مبالغ لنا على المورد')->assertSee('750.00');
        $collection = IndependentDebtCollection::sole();
        $this->post(route('finance.independent-debt-collections.reverse', $collection), ['reason' => 'عكس تحصيل الواجهة'])
            ->assertRedirect(route('finance.independent-debts.show', $debt));
        $this->post(route('finance.independent-debts.reverse', $debt), ['reason' => 'عكس مديونية الواجهة'])
            ->assertRedirect(route('finance.independent-debts.show', $debt));
        $this->assertSame('reversed', $debt->fresh()->status);
        $this->assertSame('reversed', $collection->fresh()->status);
        $this->assertBalanced();
    }

    public function test_customer_web_workflow_appears_in_customer_ledger_with_authorized_link(): void
    {
        $this->get(route('customers.independent-debts.create', $this->customer))
            ->assertOk()->assertSee('تسجيل دين على العميل');
        $data = $this->debtData('customer', $this->customer->id, 'compensation', '120.00');
        $this->post(route('finance.independent-debts.store'), $data)->assertRedirect();
        $debt = IndependentDebt::sole();
        $this->post(route('finance.independent-debts.review', $debt))->assertRedirect();
        $debt->refresh();
        $this->post(route('finance.independent-debts.approve', $debt), [
            'revision' => $debt->approval_scope, 'confirmed' => '1',
        ])->assertRedirect();

        $this->get(route('customers.show', [$this->customer, 'branch_id' => $this->branchId]))
            ->assertOk()->assertSee($debt->number)->assertSee(route('finance.independent-debts.show', $debt), false)
            ->assertSee('120.00')->assertSee('المتبقي لنا');
        $this->get(route('customers.index'))->assertOk()->assertSee('120.00');
        $this->assertSame(12000, $this->balance('receivables'));
        $this->assertBalanced();
    }

    /** @return array<string, mixed> */
    private function debtData(string $partyType, int $partyId, string $kind, string $amount): array
    {
        $today = now()->toDateString();

        return ['client_uuid' => (string) Str::uuid(), 'branch_id' => $this->branchId, 'party_type' => $partyType,
            'party_id' => $partyId, 'kind' => $kind, 'amount' => $amount,
            'origin_date' => $kind === 'opening' ? now()->subYears(2)->toDateString() : $today,
            'tracking_started_on' => $kind === 'opening' ? now()->subYear()->toDateString() : null,
            'posting_date' => $today, 'reference' => Str::upper(Str::random(12)),
            'reason' => $kind === 'opening' ? 'رصيد سابق موثق وغير مسجل' : 'تعويض مستقل مستحق وموثق', 'notes' => 'اختبار معزول'];
    }

    private function assertBalanced(): void
    {
        $this->assertFalse(JournalLine::select('journal_entry_id')->groupBy('journal_entry_id')
            ->havingRaw('SUM(debit_minor) <> SUM(credit_minor)')->exists());
    }
}
