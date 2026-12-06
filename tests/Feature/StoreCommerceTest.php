<?php

namespace Tests\Feature;

use App\Actions\Customers\RecordCustomerReceiptAction;
use App\Actions\Finance\Expenses\ManageExpenseAction;
use App\Actions\Finance\FinanceReports;
use App\Actions\Finance\PostJournalAction;
use App\Actions\Store\ManageStoreContent;
use App\Actions\Store\ReconcileStoreReservations;
use App\Actions\Store\StoreContext;
use App\Actions\Store\StoreOrderFinance;
use App\Actions\Store\StorePricing;
use App\Models\AppAlertEvent;
use App\Models\AuditEvent;
use App\Models\DeliveryZone;
use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Models\FinancialAccount;
use App\Models\Inventory;
use App\Models\ProductVariant;
use App\Models\StoreListing;
use App\Models\StoreOffer;
use App\Models\StoreOrder;
use App\Models\StoreSetting;
use App\Models\User;
use App\Support\Sales\OperationContext;
use App\Support\Sales\SalesAccess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Sales\SalesTestCase;

class StoreCommerceTest extends SalesTestCase
{
    private ProductVariant $variant;

    private DeliveryZone $zone;

    private StoreSetting $settings;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'appstore_golive_20261031_tests') {
            throw new \LogicException('Isolated MySQL store tests only.');
        }
        $this->variant = $this->stock('35.00', '20.00', 10, 'STORE-TEST');
        $this->settings = StoreSetting::factory()->create(['branch_id' => $this->branchId]);
        $this->zone = DeliveryZone::factory()->create();
        StoreListing::factory()->create(['product_id' => $this->variant->product_id, 'slug' => 'store-test']);
        app(StoreOrderFinance::class)->provision();
        $this->actingAs($this->owner);
    }

    private function orderData(array $changes = []): array
    {
        $data = array_replace(['client_uuid' => (string) Str::uuid(), 'customer_name' => 'عميل موقع تجريبي', 'phone' => '0599000123', 'address' => 'عنوان تجريبي واضح',
            'delivery_zone_id' => $this->zone->id, 'accepted' => true, 'policy_version' => hash('sha256', $this->settings->policy),
            'rows' => [['product_variant_id' => $this->variant->id, 'quantity' => 1]]], $changes);
        $pricing = app(StorePricing::class);
        $data['quote_revision'] = $pricing->revision($pricing->quote($data));

        return $data;
    }

    private function order(array $changes = []): StoreOrder
    {
        $this->postJson(route('store.place'), $this->orderData($changes))->assertOk();

        return StoreOrder::latest('id')->firstOrFail();
    }

    public function test_checkout_rejects_price_change_after_quote_without_creating_an_order(): void
    {
        $data = $this->orderData();
        $this->variant->update(['selling_price' => '45.00']);
        $this->postJson(route('store.place'), $data)->assertUnprocessable()->assertJsonValidationErrors('quote_revision');
        $this->assertDatabaseCount('store_orders', 0);
        $fresh = $this->orderData();
        $response = $this->postJson(route('store.place'), $fresh)->assertOk();
        $this->getJson(route('store.status', $fresh['client_uuid']))->assertOk()->assertJsonPath('url', $response->json('url'));
        $this->flushSession();
        $this->getJson(route('store.status', $fresh['client_uuid']))->assertNotFound();
    }

    public function test_delivery_below_minimum_requires_a_cart_bound_confirmation_without_duplicate_sale_or_alert(): void
    {
        $order = $this->dispatched();
        $this->variant->update(['minimum_selling_price' => '36']);
        $data = ['operation_uuid' => (string) Str::uuid(), 'action' => 'deliver', 'version' => $order->version,
            'reason' => 'تسليم طلب الموقع', 'below_minimum_confirmed' => true];
        $response = $this->postJson(route('store.orders.transition', $order), $data)->assertUnprocessable();
        $warning = json_decode($response->json('errors.minimum_quote.0'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('dispatched', $order->fresh()->status);
        $this->assertDatabaseCount('sale_invoices', 0);
        $this->assertSame(1, (int) Inventory::where('product_variant_id', $this->variant->id)->value('reserved_quantity'));
        $this->from(route('store.orders.show', $order))->post(route('store.orders.transition', $order), $data)
            ->assertRedirect()->assertSessionHasErrors(['minimum_quote', 'below_minimum_confirmed']);
        $review = $this->withCookie(config('session.cookie'), session()->getId())->get(route('store.orders.show', $order))->assertOk();
        $this->assertTrue(app('view')->shared('errors')->has('minimum_quote'), 'The view must receive the minimum quote from the session.');
        $this->assertTrue(str_contains($review->getContent(), 'name="below_minimum_confirmation"'), 'The confirmation token input must be rendered.');
        $review->assertSee('35.000000');
        $visibleHtml = preg_replace('/<script\b[^>]*>.*?<\/script>/s', '', $review->getContent());
        $this->assertStringNotContainsString('minimum_quote', $visibleHtml);
        $this->flushSession();
        $this->actingAs($this->owner);
        $data['below_minimum_confirmation'] = $warning['token'];
        $this->post(route('store.orders.transition', $order), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('store.orders.transition', $order), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('sale_invoices', 1);
        $this->assertSame(1, AppAlertEvent::where('type', 'minimum_price')->count());
        $this->assertSame(9, (int) Inventory::where('product_variant_id', $this->variant->id)->value('quantity'));
    }

    private function step(StoreOrder $order, string $action, array $changes = []): TestResponse
    {
        return $this->postJson(route('store.orders.transition', $order), array_replace(['operation_uuid' => (string) Str::uuid(), 'version' => $order->fresh()->version, 'action' => $action, 'reason' => 'مراجعة تجريبية موثقة'], $changes));
    }

    private function dispatched(): StoreOrder
    {
        $order = $this->order();
        $this->step($order, 'confirm')->assertRedirect();
        $this->step($order, 'dispatch', ['courier_name' => 'مزود مستقل تجريبي'])->assertRedirect();

        return $order->fresh();
    }

    private function pay(StoreOrder $order, string $kind, string $amount, array $changes = []): TestResponse
    {
        return $this->postJson(route('store.orders.payment', $order), array_replace(['operation_uuid' => (string) Str::uuid(), 'kind' => $kind, 'received_by' => 'store', 'amount' => $amount,
            'method' => 'cash', 'account_id' => $this->cash->id, 'reason' => 'تحصيل وتسوية تجريبية موثقة'], $changes));
    }

    public function test_public_pages_admin_forms_and_sitemap_use_actual_published_data_without_cost(): void
    {
        foreach (['store.home', 'store.checkout'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('store.product', 'store-test'))->assertOk()->assertSee('STORE-TEST')->assertDontSee('average_cost')->assertDontSee('minimum_selling_price')->assertSee('application/ld+json', false);
        $this->get(route('store.sitemap'))->assertOk()->assertSee('/shop/products/store-test')->assertDontSee('/site-admin')->assertDontSee('/checkout');
        foreach (array_keys(ManageStoreContent::TYPES) as $type) {
            $this->get(route('store.admin.content.index', $type))->assertOk();
            $this->get(route('store.admin.content.create', $type))->assertOk();
        }
        $listing = StoreListing::where('product_id', $this->variant->product_id)->firstOrFail();
        $this->get(route('store.admin.content.edit', ['products', $listing->id]))
            ->assertOk()->assertSee('صور المنتج على الموقع')->assertSee('data-store-product', false)
            ->assertSee('data-store-gallery-upload', false);
        $this->get(route('catalog.product-images.index', $this->variant->product_id))
            ->assertOk()->assertJsonStructure(['data', 'product' => ['image_url', 'colors']]);
        $this->get(route('store.orders.index'))->assertOk()->assertSee('الخطوة التالية');
        $order = $this->order();
        $this->get(route('store.orders.show', $order))->assertOk();
        $this->get(route('store.admin.orders.show', $order))->assertOk();
    }

    public function test_payment_is_hidden_until_delivery_and_conflict_returns_to_order_page(): void
    {
        $order = $this->order();
        $showUrl = route('store.orders.show', $order);
        $this->get($showUrl)->assertOk()->assertSee('الخطوة المطلوبة الآن')
            ->assertSee('store-order-action-choices')->assertSee('name="action" value="confirm"', false)
            ->assertDontSee('<select name="action"', false)->assertDontSee('data-order-payment', false);

        $payload = ['operation_uuid' => (string) Str::uuid(), 'kind' => 'collect', 'received_by' => 'store', 'amount' => '1.00',
            'method' => 'cash', 'account_id' => $this->cash->id, 'reason' => 'تحصيل تجريبي قبل التسليم'];
        $this->post(route('store.orders.payment', $order), $payload)
            ->assertRedirect($showUrl)->assertSessionHasErrors('order_action');
        $this->assertDatabaseCount('store_order_payments', 0);

        $this->step($order, 'confirm')->assertRedirect();
        $this->step($order, 'dispatch', ['courier_name' => 'مزوّد تجريبي'])->assertRedirect();
        $this->step($order, 'deliver')->assertRedirect();
        $this->get($showUrl)->assertOk()->assertSee('data-order-payment', false)
            ->assertSee('المحل مباشرة')->assertSee('مزوّد التوصيل')
            ->assertSee('فاتورة البيع')->assertSee('التحصيل من الزبون')
            ->assertSee('من المقبوض ما زال لدى المزوّد');
    }

    public function test_order_page_hides_delivery_when_operator_cannot_post_sale(): void
    {
        $order = $this->dispatched();
        $role = SalesAccess::provisionRole('store_order_operator');
        $role->permissions()->sync(DB::table('permissions')->whereIn('name', ['store.orders.view', 'store.orders.manage'])->pluck('id'));
        $operator = User::factory()->create(['role_id' => $role->id, 'branch_id' => $this->branchId]);
        $this->actingAs($operator);

        $this->get(route('store.orders.show', $order))->assertOk()
            ->assertSee('إتمام التسليم والبيع يحتاج صلاحية إتمام البيع')
            ->assertDontSee('value="deliver"', false)
            ->assertSee('value="cancel"', false);
        $this->step($order, 'deliver')->assertForbidden();
        $showUrl = route('store.orders.show', $order);
        $this->from($showUrl)->post(route('store.orders.transition', $order), [
            'operation_uuid' => (string) Str::uuid(), 'version' => $order->fresh()->version,
            'action' => 'deliver', 'reason' => 'تجربة منع التسليم بلا صلاحية',
        ])->assertRedirect($showUrl)->assertSessionHasErrors('order_action');
        $this->assertDatabaseCount('sale_invoices', 0);
    }

    public function test_dispatch_error_is_shown_on_order_page_without_changing_status(): void
    {
        $order = $this->order();
        $this->step($order, 'confirm')->assertRedirect();
        $showUrl = route('store.orders.show', $order);

        $this->from($showUrl)->post(route('store.orders.transition', $order), [
            'operation_uuid' => (string) Str::uuid(), 'version' => $order->fresh()->version,
            'action' => 'dispatch', 'reason' => 'تجربة رسالة منع الإخراج',
        ])->assertRedirect($showUrl)->assertSessionHasErrors('order_action');
        $this->assertSame('confirmed', $order->fresh()->status);
    }

    public function test_delivery_identifies_missing_financial_account_and_rolls_back_everything(): void
    {
        $order = $this->dispatched();
        DB::table('financial_accounts')->where('code', 'delivery_revenue')->delete();
        $showUrl = route('store.orders.show', $order);

        $this->from($showUrl)->post(route('store.orders.transition', $order), [
            'operation_uuid' => (string) Str::uuid(), 'version' => $order->version,
            'action' => 'deliver', 'reason' => 'تسليم تجريبي مع حساب توصيل غير موجود',
        ])->assertRedirect($showUrl)->assertSessionHasErrors('account');

        $page = $this->withCookie(config('session.cookie'), session()->getId())->get($showUrl)->assertOk();
        $this->assertTrue(str_contains($page->getContent(), 'delivery_revenue'));
        $this->assertTrue(str_contains($page->getContent(), 'مفقود'));
        $this->assertTrue(str_contains($page->getContent(), 'اطلب من مسؤول النظام تهيئتها'));
        $page->assertDontSee('value="deliver"', false);
        $this->assertArrayHasKey('delivery_revenue', app(StoreOrderFinance::class)->accountIssues());
        $this->assertTrue(StoreSetting::where('is_open', true)->exists());
        $auditExitCode = Artisan::call('app:finance-audit', ['--json' => true]);
        $auditOutput = Artisan::output();
        $this->assertSame(1, $auditExitCode, $auditOutput);
        $this->assertArrayHasKey('delivery_revenue', json_decode($auditOutput, true)['store_account_issues'] ?? [], $auditOutput);
        $this->assertSame('dispatched', $order->fresh()->status);
        $this->assertDatabaseCount('sale_invoices', 0);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertSame(10, (int) Inventory::where('product_variant_id', $this->variant->id)->value('quantity'));
    }

    public function test_missing_order_account_blocks_dispatch_before_goods_leave(): void
    {
        $order = $this->order();
        $this->step($order, 'confirm')->assertRedirect();
        DB::table('financial_accounts')->where('code', 'delivery_revenue')->delete();

        $this->get(route('store.orders.show', $order))->assertOk()->assertDontSee('value="dispatch"', false);
        $this->from(route('store.orders.show', $order))->post(route('store.orders.transition', $order), [
            'operation_uuid' => (string) Str::uuid(), 'version' => $order->fresh()->version,
            'action' => 'dispatch', 'courier_name' => 'مزوّد تجريبي', 'reason' => 'تجربة منع الإخراج عند غياب الحساب',
        ])->assertRedirect()->assertSessionHasErrors('account');

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertDatabaseCount('sale_invoices', 0);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_opening_store_settings_repair_missing_delivery_account_once_without_posting_a_journal(): void
    {
        DB::table('financial_accounts')->where('code', 'delivery_revenue')->delete();
        $journalCount = DB::table('journal_entries')->count();
        $this->assertSame('accounts_not_ready', app(StoreContext::class)->checkoutState()['code']);
        $this->postJson(route('store.place'), $this->orderData())->assertUnprocessable()->assertJsonValidationErrors('checkout');

        $settings = ['name' => $this->settings->name, 'branch_id' => $this->branchId,
            'policy' => $this->settings->policy, 'is_open' => true];
        app(ManageStoreContent::class)->save('settings', $settings, $this->owner);
        $accountId = FinancialAccount::where('code', 'delivery_revenue')->firstOrFail()->id;
        app(ManageStoreContent::class)->save('settings', $settings, $this->owner);

        $this->assertSame($accountId, FinancialAccount::where('code', 'delivery_revenue')->firstOrFail()->id);
        $this->assertSame(1, FinancialAccount::where('code', 'delivery_revenue')->count());
        $this->assertSame($journalCount, DB::table('journal_entries')->count());
        $this->assertSame('ready', app(StoreContext::class)->checkoutState()['code']);
    }

    public function test_store_access_command_repairs_missing_delivery_account_without_duplicate_or_journal(): void
    {
        DB::table('financial_accounts')->where('code', 'delivery_revenue')->delete();
        $journalCount = DB::table('journal_entries')->count();

        $commandOptions = ['--owner' => $this->owner->username, '--confirm' => true];
        $this->assertSame(0, Artisan::call('app:store-access', $commandOptions));
        $accountId = FinancialAccount::where('code', 'delivery_revenue')->firstOrFail()->id;
        $this->assertSame(0, Artisan::call('app:store-access', $commandOptions));

        $this->assertSame($accountId, FinancialAccount::where('code', 'delivery_revenue')->firstOrFail()->id);
        $this->assertSame(1, FinancialAccount::where('code', 'delivery_revenue')->count());
        $this->assertSame($journalCount, DB::table('journal_entries')->count());
    }

    public function test_invalid_existing_delivery_account_blocks_activation_without_rewriting_it(): void
    {
        $this->settings->update(['is_open' => false]);
        DB::table('financial_accounts')->where('code', 'delivery_revenue')->delete();
        $invalid = FinancialAccount::create(['code' => 'delivery_revenue', 'name' => 'حساب قديم يحتاج مراجعة',
            'type' => 'cash', 'branch_id' => $this->branchId]);
        $journalCount = DB::table('journal_entries')->count();

        try {
            app(ManageStoreContent::class)->save('settings', ['name' => $this->settings->name, 'branch_id' => $this->branchId,
                'policy' => $this->settings->policy, 'is_open' => true], $this->owner);
            $this->fail('An invalid historical account must block store activation.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('delivery_revenue', $exception->errors()['account'][0]);
        }

        $this->assertFalse($this->settings->fresh()->is_open);
        $this->assertSame($invalid->id, FinancialAccount::where('code', 'delivery_revenue')->firstOrFail()->id);
        $this->assertSame($journalCount, DB::table('journal_entries')->count());
    }

    public function test_journal_error_names_the_aggregate_account_without_posting_to_it(): void
    {
        $aggregate = new FinancialAccount(['code' => 'TEST-GROUP', 'name' => 'حساب تجميعي تجريبي', 'type' => 'cash', 'branch_id' => $this->branchId]);
        $aggregate->forceFill(['is_posting' => false, 'is_protected' => false, 'account_group' => 'asset', 'normal_balance' => 'debit'])->save();
        $before = DB::table('journal_entries')->count();

        try {
            DB::transaction(fn () => app(PostJournalAction::class)->execute($aggregate, 'test', $this->branchId, $this->owner,
                OperationContext::today(), [['account' => $aggregate->id, 'amount' => 100], ['account' => 'sales', 'amount' => -100]], 'اختبار منع الحساب التجميعي'));
            $this->fail('Posting to an aggregate account must fail.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($aggregate->name, $exception->errors()['account'][0]);
            $this->assertStringContainsString('رقم '.$aggregate->id, $exception->errors()['account'][0]);
            $this->assertStringContainsString('تجميعي ولا يستقبل قيودًا', $exception->errors()['account'][0]);
        }

        $this->assertSame($before, DB::table('journal_entries')->count());
    }

    public function test_order_collection_does_not_offer_an_aggregate_receiving_account(): void
    {
        $aggregate = new FinancialAccount(['code' => 'CASH-TEST-GROUP', 'name' => 'صندوق تجميعي تجريبي', 'type' => 'cash', 'branch_id' => $this->branchId]);
        $aggregate->forceFill(['is_posting' => false, 'is_protected' => false, 'account_group' => 'asset', 'normal_balance' => 'debit'])->save();
        $order = $this->dispatched();
        $this->step($order, 'deliver')->assertRedirect();

        $this->get(route('store.orders.show', $order))->assertOk()->assertSee('درج المتجر')
            ->assertDontSee('صندوق تجميعي تجريبي');
    }

    public function test_announcement_text_and_visibility_are_managed_from_site_settings(): void
    {
        $this->get(route('store.home'))->assertOk()->assertSee('اختيارات تشبهك، وتفاصيل تحبّها')->assertSee('shop-announcement-track', false);
        $settings = ['name' => 'متجرنا', 'branch_id' => $this->branchId, 'policy' => $this->settings->policy, 'is_open' => '1'];
        $this->put(route('store.admin.content.update', ['settings', 1]), $settings + ['announcement' => "شحن مجاني فوق 200\r\n\r\n  <b>خصم</b> الموسم  ", 'announcement_visible' => '1'])->assertRedirect();
        $this->assertSame(['شحن مجاني فوق 200', '<b>خصم</b> الموسم'], $this->settings->fresh()->announcementPhrases());
        $this->get(route('store.home'))->assertOk()->assertSee('شحن مجاني فوق 200')->assertSee('&lt;b&gt;خصم&lt;/b&gt; الموسم', false)->assertDontSee('اختيارات تشبهك، وتفاصيل تحبّها');
        $this->get(route('store.admin.content.edit', ['settings', 1]))->assertOk()->assertSee('name="announcement"', false)->assertSee('شحن مجاني فوق 200');
        $this->put(route('store.admin.content.update', ['settings', 1]), $settings + ['announcement_visible' => '0'])->assertRedirect();
        $this->assertFalse($this->settings->fresh()->announcement_visible);
        $this->get(route('store.home'))->assertOk()->assertDontSee('shop-announcement-track', false);
        $this->put(route('store.admin.content.update', ['settings', 1]), $settings + ['announcement' => str_repeat('أ', 501)])->assertSessionHasErrors('announcement');
    }

    public function test_footer_shows_fixed_platform_copyright_and_facebook_link(): void
    {
        $this->settings->update(['name' => 'متجر تجريبي']);
        $this->get(route('store.home'))->assertOk()->assertSee('تطبيق الأناقة الذكي')
            ->assertSee('href="https://www.facebook.com/profile.php?id=61596779331108"', false)->assertSee('rel="noopener"', false);
        config(['app.facebook_url' => '']);
        $this->get(route('store.home'))->assertOk()->assertSee('تطبيق الأناقة الذكي')->assertDontSee('shop-social', false);
    }

    public function test_new_order_has_no_reservation_or_financial_effect_and_replay_is_once(): void
    {
        $before = [DB::table('journal_entries')->count(), DB::table('stock_movements')->count()];
        $data = $this->orderData();
        $this->postJson(route('store.place'), $data)->assertOk();
        $this->postJson(route('store.place'), $data)->assertOk();
        $this->assertDatabaseCount('store_orders', 1);
        $this->assertDatabaseCount('store_order_items', 1);
        $this->assertDatabaseCount('app_alert_events', 1);
        $this->assertSame($before, [DB::table('journal_entries')->count(), DB::table('stock_movements')->count()]);
        $this->assertDatabaseCount('store_reservations', 0);
        $this->assertDatabaseCount('sale_invoices', 0);
        $data['address'] = 'عنوان مختلف';
        $this->postJson(route('store.place'), $data)->assertConflict();
    }

    public function test_confirmation_reserves_stock_and_blocks_pos_but_does_not_post_sale(): void
    {
        $order = $this->order(['rows' => [['product_variant_id' => $this->variant->id, 'quantity' => 10]]]);
        $this->step($order, 'confirm')->assertRedirect();
        $stock = Inventory::where('product_variant_id', $this->variant->id)->firstOrFail();
        $this->assertSame(10, (int) $stock->quantity);
        $this->assertSame(10, (int) $stock->reserved_quantity);
        $this->postJson(route('sales.invoices.complete'), $this->saleData($this->variant))->assertUnprocessable();
        $this->assertDatabaseCount('sale_invoices', 0);
    }

    public function test_confirmed_cancellation_releases_once_and_stale_transitions_are_rejected(): void
    {
        $order = $this->order();
        $this->step($order, 'confirm')->assertRedirect();
        $uuid = (string) Str::uuid();
        $version = $order->fresh()->version;
        $this->step($order, 'cancel', ['operation_uuid' => $uuid, 'version' => $version])->assertRedirect();
        $this->step($order, 'cancel', ['operation_uuid' => $uuid, 'version' => $version])->assertRedirect();
        $this->assertSame(0, (int) Inventory::where('product_variant_id', $this->variant->id)->value('reserved_quantity'));
        $this->assertDatabaseCount('store_order_events', 3);
        $this->step($order, 'confirm', ['version' => $version])->assertConflict();
    }

    public function test_dispatched_cancellation_keeps_goods_unavailable_until_physical_return(): void
    {
        $order = $this->dispatched();
        $this->step($order, 'cancel')->assertRedirect();
        $this->assertSame('return_pending', $order->fresh()->status);
        $this->assertSame(1, (int) Inventory::where('product_variant_id', $this->variant->id)->value('reserved_quantity'));
        $this->step($order, 'return_received')->assertRedirect();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(0, (int) Inventory::where('product_variant_id', $this->variant->id)->value('reserved_quantity'));
        $this->assertDatabaseCount('sale_invoices', 0);
    }

    public function test_delivery_reuses_sale_and_posts_fee_and_provider_cost_once_then_settles_separately(): void
    {
        $order = $this->dispatched();
        $uuid = (string) Str::uuid();
        $version = $order->version;
        $this->step($order, 'deliver', ['operation_uuid' => $uuid, 'version' => $version])->assertRedirect();
        $this->step($order, 'deliver', ['operation_uuid' => $uuid, 'version' => $version])->assertRedirect();
        $order->refresh();
        $this->assertDatabaseCount('sale_invoices', 1);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertSame(9, (int) Inventory::where('product_variant_id', $this->variant->id)->value('quantity'));
        $this->assertSame(3500, $order->invoice->due_minor);
        $this->assertSame(2000, (int) $order->fee_due_minor);
        $this->assertSame(1200, (int) $order->courier_due_minor);
        $paymentUuid = (string) Str::uuid();
        $this->pay($order, 'collect', '55.00', ['received_by' => 'courier', 'operation_uuid' => $paymentUuid])->assertRedirect();
        $this->pay($order, 'collect', '55.00', ['received_by' => 'courier', 'operation_uuid' => $paymentUuid])->assertRedirect();
        $this->assertSame(0, $order->invoice->fresh()->due_minor);
        $this->assertSame(0, app(PostJournalAction::class)->balance($this->cash->id));
        $this->pay($order, 'remit', '55.00')->assertRedirect();
        $this->pay($order, 'provider_pay', '12.00')->assertRedirect();
        $this->assertSame(4300, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertSame('settled', $order->fresh()->settlement_status);
        $this->assertDatabaseCount('customer_receipts', 1);
        $this->assertSame((int) DB::table('journal_lines')->sum('debit_minor'), (int) DB::table('journal_lines')->sum('credit_minor'));
        $period = app(FinanceReports::class)->period(['branch_id' => $this->branchId, 'from' => OperationContext::today(), 'to' => OperationContext::today()]);
        $this->assertSame(2000, $period['delivery_revenue_minor']);
        $this->assertSame(2300, $period['result_minor']);
    }

    public function test_courier_can_retain_approved_fee_from_actual_collections_without_false_cash_movement(): void
    {
        $order = $this->dispatched();
        $this->step($order, 'deliver')->assertRedirect();
        $this->pay($order, 'collect', '55.00', ['received_by' => 'courier'])->assertRedirect();
        $uuid = (string) Str::uuid();
        $offset = ['operation_uuid' => $uuid, 'received_by' => 'courier', 'method' => 'offset', 'account_id' => null, 'confirmed' => true];
        $this->pay($order, 'provider_offset', '12.00', $offset)->assertRedirect();
        $this->pay($order, 'provider_offset', '12.00', $offset)->assertRedirect();
        $this->assertSame(0, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertSame(4300, app(StoreOrderFinance::class)->balances($order->fresh())['held_minor']);
        $this->assertSame(0, app(StoreOrderFinance::class)->balances($order->fresh())['provider_due_minor']);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertSame(1, DB::table('expense_payments')->count());
        $this->pay($order, 'provider_offset', '1.00', ['received_by' => 'courier', 'method' => 'offset', 'account_id' => null, 'confirmed' => true])->assertUnprocessable();
        $this->pay($order, 'remit', '43.00')->assertRedirect();
        $this->assertSame(4300, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertSame('settled', $order->fresh()->settlement_status);
        $this->assertSame((int) DB::table('journal_lines')->sum('debit_minor'), (int) DB::table('journal_lines')->sum('credit_minor'));
    }

    public function test_reservation_review_releases_only_proven_stale_reservation_without_reposting_sale(): void
    {
        $active = $this->order();
        $this->step($active, 'confirm')->assertRedirect();
        $this->assertTrue(app(ReconcileStoreReservations::class)->issues($this->owner)->isEmpty());

        $this->step($active, 'cancel')->assertRedirect();
        $reservation = $active->reservations()->firstOrFail();
        $reservation->update(['released_at' => null, 'state' => 'reserved']);
        $review = app(ReconcileStoreReservations::class)->issues($this->owner);
        $this->assertSame('releasable', $review->first()['state']);
        $this->get(route('inventory.review.index'))->assertOk()->assertSee('WEB-'.$active->id);
        $beforeMovements = DB::table('stock_movements')->count();
        $this->post(route('store.orders.reconcile-reservations', $active), ['reason' => 'تحرير حجز طلب ملغى بعد مراجعة حالته'])->assertRedirect();
        $this->assertNotNull($reservation->fresh()->released_at);
        $this->assertSame($beforeMovements, DB::table('stock_movements')->count());
        $this->assertDatabaseCount('sale_invoices', 0);
        $this->post(route('store.orders.reconcile-reservations', $active), ['reason' => 'إعادة طلب التصحيح'])->assertRedirect()->assertSessionHasErrors('reservations');
        $this->assertDatabaseCount('sale_invoices', 0);
        $this->assertSame($beforeMovements, DB::table('stock_movements')->count());
    }

    public function test_delivered_stale_reservation_needs_matching_sale_evidence_before_release(): void
    {
        $order = $this->dispatched();
        $this->step($order, 'deliver')->assertRedirect();
        $reservation = $order->reservations()->firstOrFail();
        $reservation->refresh()->update(['released_at' => null, 'state' => 'in_transit']);
        $action = app(ReconcileStoreReservations::class);
        $this->assertSame('releasable', $action->issues($this->owner)->first()['state']);
        $before = DB::table('stock_movements')->count();
        $this->post(route('store.orders.reconcile-reservations', $order), ['reason' => 'تحرير حجز بيع مثبت بالحركات'])->assertRedirect();
        $this->assertNotNull($reservation->fresh()->released_at);
        $this->assertSame($before, DB::table('stock_movements')->count());
        $this->assertDatabaseCount('sale_invoices', 1);

        $reservation->refresh()->update(['released_at' => null, 'state' => 'in_transit']);
        $order->refresh()->update(['sale_invoice_id' => null]);
        $this->assertSame('review', $action->issues($this->owner)->first()['state']);
    }

    public function test_unified_completion_allows_zero_or_partial_collection_without_false_receipts(): void
    {
        $order = $this->dispatched();
        $this->post(route('store.orders.complete', $order), ['operation_uuid' => (string) Str::uuid(),
            'version' => $order->version, 'reason' => 'تسليم دون تحصيل فعلي', 'amount' => '0.00'])->assertRedirect();
        $this->assertDatabaseCount('store_order_payments', 0);
        $this->assertSame(5500, app(StoreOrderFinance::class)->balances($order->fresh())['due_minor']);

        $next = $this->dispatched();
        $this->post(route('store.orders.complete', $next), ['operation_uuid' => (string) Str::uuid(),
            'version' => $next->version, 'reason' => 'تسليم مع تحصيل جزئي فعلي', 'amount' => '10.00',
            'received_by' => 'store', 'method' => 'cash', 'account_id' => $this->cash->id])->assertRedirect();
        $this->assertSame(4500, app(StoreOrderFinance::class)->balances($next->fresh())['due_minor']);
        $this->assertSame(1000, app(PostJournalAction::class)->balance($this->cash->id));
    }

    public function test_unified_completion_posts_sale_collection_courier_offset_and_actual_remittance_once(): void
    {
        $order = $this->dispatched();
        $request = ['operation_uuid' => (string) Str::uuid(), 'version' => $order->version,
            'reason' => 'تسليم وتحصيل وتوريد تجريبي موثق', 'amount' => '55.00',
            'received_by' => 'courier', 'method' => 'cash', 'provider_offset' => true,
            'remitted_amount' => '43.00', 'remit_account_id' => $this->cash->id, 'remit_method' => 'cash', 'confirmed' => true];
        $this->post(route('store.orders.complete', $order), $request)->assertRedirect();
        $this->post(route('store.orders.complete', $order), $request)->assertRedirect();
        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertDatabaseCount('sale_invoices', 1);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertSame(3, $order->payments()->count());
        $this->assertSame(1, DB::table('expense_payments')->count());
        $this->assertSame(4300, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertSame(0, app(StoreOrderFinance::class)->balances($order)['held_minor']);
        $this->assertSame(0, app(StoreOrderFinance::class)->balances($order)['due_minor']);
        $this->assertSame((int) DB::table('journal_lines')->sum('debit_minor'), (int) DB::table('journal_lines')->sum('credit_minor'));
        $this->assertSame(0, Artisan::call('app:finance-audit', ['--json' => true]), Artisan::output());
        $this->assertSame(0, Artisan::call('app:sales-audit', ['--json' => true]), Artisan::output());
        $this->get(route('store.orders.index', ['expense_period' => 'day']))->assertOk()
            ->assertSee('ملخص أجور التوصيل المعتمدة')->assertSee('12.00');
    }

    public function test_unified_completion_rolls_back_sale_stock_and_expense_if_collection_account_fails(): void
    {
        $order = $this->dispatched();
        $before = (int) Inventory::where('product_variant_id', $this->variant->id)->value('quantity');
        $this->postJson(route('store.orders.complete', $order), ['operation_uuid' => (string) Str::uuid(),
            'version' => $order->version, 'reason' => 'تجربة تراجع كامل بعد خطأ حساب',
            'amount' => '55.00', 'received_by' => 'store', 'method' => 'cash', 'account_id' => 999999])
            ->assertUnprocessable();
        $this->assertSame('dispatched', $order->fresh()->status);
        $this->assertSame($before, (int) Inventory::where('product_variant_id', $this->variant->id)->value('quantity'));
        $this->assertDatabaseCount('sale_invoices', 0);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('store_order_payments', 0);
    }

    public function test_unified_completion_rolls_back_all_prior_steps_if_final_remittance_fails(): void
    {
        $order = $this->dispatched();
        $before = Inventory::where('product_variant_id', $this->variant->id)->firstOrFail();
        $this->postJson(route('store.orders.complete', $order), ['operation_uuid' => (string) Str::uuid(),
            'version' => $order->version, 'reason' => 'فشل توريد بعد القبض والمقاصة',
            'amount' => '55.00', 'received_by' => 'courier', 'method' => 'cash', 'provider_offset' => true,
            'remitted_amount' => '43.00', 'remit_account_id' => 999999, 'remit_method' => 'cash', 'confirmed' => true])
            ->assertUnprocessable();
        $this->assertSame('dispatched', $order->fresh()->status);
        $this->assertSame((int) $before->quantity, (int) $before->fresh()->quantity);
        $this->assertSame((int) $before->reserved_quantity, (int) $before->fresh()->reserved_quantity);
        $this->assertDatabaseCount('sale_invoices', 0);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('store_order_payments', 0);
        $this->assertSame(0, DB::table('expense_payments')->count());
    }

    public function test_reversing_courier_offset_restores_held_funds_and_provider_due(): void
    {
        $order = $this->dispatched();
        $this->step($order, 'deliver')->assertRedirect();
        $this->pay($order, 'collect', '55.00', ['received_by' => 'courier'])->assertRedirect();
        $this->pay($order, 'provider_offset', '12.00', ['received_by' => 'courier', 'method' => 'offset',
            'account_id' => null, 'confirmed' => true])->assertRedirect();
        $payment = ExpensePayment::firstOrFail();
        app(ManageExpenseAction::class)->reversePayment($payment, $this->owner, 'عكس مقاصة لم تحدث فعليًا');
        $balances = app(StoreOrderFinance::class)->balances($order->fresh());
        $this->assertSame(5500, $balances['held_minor']);
        $this->assertSame(1200, $balances['provider_due_minor']);
        $this->assertSame('pending', $order->fresh()->settlement_status);
        $this->assertSame(0, app(PostJournalAction::class)->balance($this->cash->id));
    }

    public function test_order_contact_actions_require_international_whatsapp_number_and_allow_local_call(): void
    {
        $order = $this->order();
        $this->get(route('store.orders.index'))->assertOk()->assertSee('tel:0599000123', false)->assertDontSee('wa.me/599000123', false);
        $order->update(['phone' => '+970599000123']);
        $this->get(route('store.orders.show', $order))->assertOk()->assertSee('wa.me/970599000123', false)
            ->assertSee('tel:+970599000123', false)->assertSee('WEB-'.$order->id);
        $this->get(route('store.orders.show', ['order' => $order->id, 'quick' => 1]))->assertOk()
            ->assertSee('store-order-embedded', false)->assertDontSee('sidebar-overlay', false);
        $this->post(route('store.orders.transition', ['order' => $order->id, 'quick' => 1]), [
            'operation_uuid' => (string) Str::uuid(), 'version' => $order->version,
            'action' => 'confirm', 'reason' => 'تأكيد من نافذة الطلبات',
        ])->assertRedirect(route('store.orders.show', ['order' => $order->id, 'quick' => 1]));
    }

    public function test_refusal_charges_original_delivery_even_when_free_without_selling_goods(): void
    {
        StoreOffer::factory()->create(['minimum_minor' => 0]);
        $order = $this->dispatched();
        $this->assertSame(0, (int) $order->delivery_minor);
        $this->step($order, 'refuse')->assertRedirect();
        $order->refresh();
        $this->assertSame(2000, (int) $order->fee_due_minor);
        $this->assertSame(700, (int) $order->courier_due_minor);
        $this->assertDatabaseCount('sale_invoices', 0);
        $this->assertSame(1, (int) Inventory::where('product_variant_id', $this->variant->id)->value('reserved_quantity'));
        $this->pay($order, 'collect', '20.00')->assertRedirect();
        $this->step($order, 'return_received')->assertRedirect();
        $this->assertSame(10, (int) Inventory::where('product_variant_id', $this->variant->id)->value('quantity'));
        $this->assertDatabaseCount('customer_receipts', 0);
    }

    public function test_delivery_offer_threshold_uses_net_products_and_explicit_inclusive_boundary(): void
    {
        $this->variant->update(['selling_price' => '100.00']);
        StoreOffer::factory()->create(['type' => 'product', 'percent_basis_points' => 1000]);
        $offer = StoreOffer::factory()->create(['minimum_minor' => 18000, 'minimum_inclusive' => true, 'zone_ids' => [$this->zone->id]]);
        $input = ['delivery_zone_id' => $this->zone->id, 'rows' => [['product_variant_id' => $this->variant->id, 'quantity' => 2]]];
        $quote = app(StorePricing::class)->quote($input);
        $this->assertSame(18000, $quote['products_minor']);
        $this->assertSame(0, $quote['delivery_minor']);
        $offer->update(['minimum_inclusive' => false]);
        $this->assertSame(2000, app(StorePricing::class)->quote($input)['delivery_minor']);
        $offer->update(['minimum_inclusive' => true, 'ends_at' => now()->subMinute()]);
        $this->assertSame(2000, app(StorePricing::class)->quote($input)['delivery_minor']);
    }

    public function test_provider_prices_and_policy_are_frozen_after_confirmation(): void
    {
        $order = $this->dispatched();
        $this->zone->update(['fee_minor' => 9000, 'courier_delivery_minor' => 8000]);
        $this->settings->update(['policy' => 'سياسة مختلفة تخص الطلبات الجديدة فقط.']);
        $this->step($order, 'deliver')->assertRedirect();
        $order->refresh();
        $this->assertSame(2000, (int) $order->fee_due_minor);
        $this->assertSame(1200, (int) $order->courier_due_minor);
        $this->assertNotSame($this->settings->policy, $order->accepted_policy);
        $this->assertSame(StoreOrderFinance::POLICY, $order->delivery_snapshot['fee_policy']);
    }

    public function test_failure_rolls_back_delivery_invoice_stock_journal_reservation_and_cost(): void
    {
        $order = $this->dispatched();
        $before = DB::table('journal_entries')->count();
        Event::listen('eloquent.creating: '.AuditEvent::class, function (AuditEvent $event): void {
            if ($event->action === 'store_order.deliver') {
                throw new \RuntimeException('Injected audit failure');
            }
        });
        try {
            $this->step($order, 'deliver')->assertStatus(500);
        } finally {
            Event::forget('eloquent.creating: '.AuditEvent::class);
        }
        $this->assertSame('dispatched', $order->fresh()->status);
        $this->assertDatabaseCount('sale_invoices', 0);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertSame($before, DB::table('journal_entries')->count());
        $this->assertSame(1, (int) Inventory::where('product_variant_id', $this->variant->id)->value('reserved_quantity'));
    }

    public function test_cashier_cannot_manage_website_or_read_orders_and_receipts_are_session_scoped(): void
    {
        $order = $this->order();
        $this->get(route('store.receipt', $order))->assertOk();
        $this->flushSession();
        $this->get(route('store.receipt', $order))->assertNotFound();
        $cashier = User::factory()->create(['role_id' => SalesAccess::provisionRole('sales_cashier')->id, 'branch_id' => $this->branchId]);
        $this->actingAs($cashier);
        foreach (['store.orders.index', 'store.admin.home'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->get(route('store.orders.show', $order))->assertForbidden();
    }

    public function test_unknown_provider_cost_prevents_dispatch_and_quote_policy_change_prevents_checkout(): void
    {
        $this->zone->update(['courier_refusal_minor' => null]);
        $order = $this->order();
        $this->step($order, 'confirm')->assertRedirect();
        $this->step($order, 'dispatch', ['courier_name' => 'مزوّد تجريبي'])->assertUnprocessable();
        $this->assertSame('confirmed', $order->fresh()->status);
        $data = $this->orderData();
        $data['policy_version'] = str_repeat('0', 64);
        $this->postJson(route('store.place'), $data)->assertUnprocessable();
    }

    public function test_existing_collection_and_expense_screens_remain_authoritative_for_order_balances(): void
    {
        $order = $this->dispatched();
        $this->step($order, 'deliver')->assertRedirect();
        $order->refresh();
        app(RecordCustomerReceiptAction::class)->execute([
            'client_uuid' => (string) Str::uuid(), 'branch_id' => $this->branchId, 'customer_id' => $order->customer_id,
            'allocations' => [['sale_invoice_id' => $order->sale_invoice_id, 'amount' => '35.00']],
            'payments' => [['account_id' => $this->cash->id, 'amount' => '35.00']],
        ], $this->owner);
        app(ManageExpenseAction::class)->pay(Expense::findOrFail($order->courier_expense_id), [
            'client_uuid' => (string) Str::uuid(), 'amount' => '12.00', 'account_id' => $this->cash->id, 'reason' => 'سداد من شاشة المصروفات القائمة',
        ], $this->owner);
        $balances = app(StoreOrderFinance::class)->balances($order->fresh());
        $this->assertSame(1200, $balances['provider_paid_minor']);
        $this->assertSame(0, $balances['provider_due_minor']);
        $this->assertSame(3500, $balances['collected_minor']);
        $this->assertSame(5500, $balances['agreed_total_minor']);
        $this->assertSame(2000, $balances['fee_remaining_minor']);
        $this->assertSame(2000, $balances['due_minor']);
        $this->assertSame('partial', $order->fresh(['invoice'])->collection_state);
        $this->pay($order, 'provider_pay', '1.00')->assertUnprocessable();
        $this->pay($order, 'collect', '20.00')->assertRedirect();
        $this->assertSame(4300, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertSame('settled', $order->fresh()->settlement_status);
        $this->get(route('store.orders.show', $order))->assertOk()->assertViewHas('balances', fn (array $values): bool => $values['collected_minor'] === 5500 && $values['provider_due_minor'] === 0);
    }
}
