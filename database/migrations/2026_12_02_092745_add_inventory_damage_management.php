<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('inventories', 'damaged_value_minor')) {
            Schema::table('inventories', function (Blueprint $table): void {
                $table->unsignedBigInteger('damaged_value_minor')->default(0)->after('damaged_quantity');
            });
        }

        if (! Schema::hasColumn('sale_return_items', 'damage_reason')) {
            Schema::table('sale_return_items', function (Blueprint $table): void {
                $table->index('sale_return_id', 'sale_return_items_return_fk_index');
                $table->dropUnique('sale_return_items_sale_return_id_sale_item_id_unique');
                $table->string('damage_reason', 500)->nullable()->after('recoverable_minor');
                $table->text('condition_notes')->nullable()->after('damage_reason');
                $table->unique(['sale_return_id', 'sale_item_id', 'condition'], 'sale_return_item_condition_unique');
            });
        }

        if (! Schema::hasTable('inventory_damage_cases')) {
            Schema::create('inventory_damage_cases', function (Blueprint $table): void {
                $table->id();
                $table->uuid('client_uuid')->unique();
                $table->char('request_hash', 64);
                $table->foreignId('branch_id')->constrained()->restrictOnDelete();
                $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
                $table->foreignId('sale_return_item_id')->nullable()->unique()->constrained()->restrictOnDelete();
                $table->string('origin', 30);
                $table->string('status', 30)->default('pending');
                $table->string('stock_bucket', 20);
                $table->unsignedInteger('initial_quantity');
                $table->unsignedInteger('remaining_quantity');
                $table->unsignedBigInteger('initial_cost_minor');
                $table->unsignedBigInteger('carrying_value_minor');
                $table->unsignedBigInteger('recoverable_value_minor');
                $table->string('reason', 500);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
                $table->index(['branch_id', 'status']);
                $table->index(['product_variant_id', 'status']);
            });
        }

        if (! Schema::hasTable('inventory_damage_events')) {
            Schema::create('inventory_damage_events', function (Blueprint $table): void {
                $table->id();
                $table->uuid('client_uuid')->unique();
                $table->char('request_hash', 64);
                $table->foreignId('inventory_damage_case_id')->constrained()->restrictOnDelete();
                $table->string('action', 30);
                $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
                $table->unsignedInteger('quantity');
                $table->unsignedBigInteger('cost_minor');
                $table->unsignedBigInteger('recoverable_minor');
                $table->string('from_bucket', 20)->nullable();
                $table->string('to_bucket', 20)->nullable();
                $table->date('transaction_date');
                $table->string('reason', 500);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('inventory_damage_events')->restrictOnDelete();
                $table->timestamps();
                $table->index(['inventory_damage_case_id', 'created_at'], 'damage_events_case_created_index');
            });
        }

        if (! $this->constraintExists('inventory_damage_cases', 'inventory_damage_case_values_check')) {
            DB::statement("ALTER TABLE inventory_damage_cases ADD CONSTRAINT inventory_damage_case_values_check CHECK (initial_quantity > 0 AND remaining_quantity <= initial_quantity AND carrying_value_minor <= initial_cost_minor AND recoverable_value_minor <= carrying_value_minor AND stock_bucket IN ('quarantine','damaged'))");
        }
        if (! $this->constraintExists('inventory_damage_events', 'inventory_damage_event_values_check')) {
            DB::statement("ALTER TABLE inventory_damage_events ADD CONSTRAINT inventory_damage_event_values_check CHECK (quantity > 0 AND recoverable_minor <= cost_minor AND action IN ('inspect','repair','mark_damaged','restore','dispose','supplier_return','reverse'))");
        }
        $this->provisionDamagedInventoryAccount();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('inventory_damage_cases')->exists()
            || DB::table('sale_return_items')->select('sale_return_id', 'sale_item_id')->groupBy('sale_return_id', 'sale_item_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new LogicException('Cannot remove damage management while damage cases or split return conditions depend on it.');
        }
        Schema::dropIfExists('inventory_damage_events');
        Schema::dropIfExists('inventory_damage_cases');
        Schema::table('sale_return_items', function (Blueprint $table): void {
            $table->dropUnique('sale_return_item_condition_unique');
            $table->dropColumn(['damage_reason', 'condition_notes']);
            $table->unique(['sale_return_id', 'sale_item_id']);
            $table->dropIndex('sale_return_items_return_fk_index');
        });
        Schema::table('inventories', fn (Blueprint $table) => $table->dropColumn('damaged_value_minor'));
    }

    private function provisionDamagedInventoryAccount(): void
    {
        $existing = DB::table('financial_accounts')->where('code', 'damaged_inventory')->first();
        if ($existing) {
            if ($existing->type !== 'system' || $existing->branch_id !== null || ! $existing->is_active
                || (Schema::hasColumn('financial_accounts', 'account_group') && ($existing->account_group !== 'asset'
                    || $existing->normal_balance !== 'debit' || ! $existing->is_posting || ! $existing->is_protected))) {
                throw new LogicException('Financial account damaged_inventory has an incompatible definition.');
            }

            return;
        }
        $account = ['code' => 'damaged_inventory', 'name' => 'بضاعة تالفة قابلة للاسترداد', 'type' => 'system',
            'branch_id' => null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
        if (Schema::hasColumn('financial_accounts', 'account_group')) {
            $account += ['account_group' => 'asset', 'normal_balance' => 'debit', 'is_posting' => true, 'is_protected' => true];
        }
        DB::table('financial_accounts')->insert($account);
    }

    private function constraintExists(string $table, string $constraint): bool
    {
        return DB::table('information_schema.table_constraints')
            ->where('constraint_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('constraint_name', $constraint)
            ->exists();
    }
};
