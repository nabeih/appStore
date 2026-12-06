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
        if (DB::getDriverName() !== 'mysql' && ! (DB::getDriverName() === 'sqlite' && app()->environment('testing'))) {
            throw new LogicException('Independent debt safeguards require MySQL.');
        }
        if (DB::getDriverName() === 'mysql') {
            $version = DB::selectOne('SELECT VERSION() AS version')->version;
            if (str_contains(strtolower($version), 'mariadb') || version_compare($version, '8.0.16', '<')) {
                throw new LogicException('Independent debt safeguards require MySQL 8.0.16+.');
            }
        }

        $this->provisionAccount('supplier_receivables', 'ذمم مدينة لدى الموردين', 'asset', 'debit');
        $this->provisionAccount('compensation_revenue', 'إيرادات التعويضات المستحقة', 'revenue', 'credit');

        Schema::create('independent_debts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->char('request_hash', 64);
            $table->char('origin_fingerprint', 64)->unique();
            $table->char('approval_scope', 64)->nullable()->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->string('kind', 20);
            $table->date('origin_date');
            $table->date('tracking_started_on')->nullable();
            $table->date('posting_date');
            $table->unsignedBigInteger('amount_minor');
            $table->string('reference', 150);
            $table->string('reason', 500);
            $table->text('notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('financial_posted_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->index(['supplier_id', 'branch_id', 'status']);
            $table->index(['customer_id', 'branch_id', 'status']);
            $table->unique(['id', 'branch_id'], 'independent_debt_id_branch_unique');
        });

        Schema::create('independent_debt_collections', function (Blueprint $table): void {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->char('request_hash', 64);
            $table->foreignId('independent_debt_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('financial_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('approved');
            $table->date('collection_date');
            $table->unsignedBigInteger('amount_minor');
            $table->string('reference', 150)->nullable();
            $table->string('reason', 500);
            $table->timestamp('financial_posted_at');
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->index(['independent_debt_id', 'status']);
            $table->foreign(['independent_debt_id', 'branch_id'], 'independent_collection_debt_branch_fk')
                ->references(['id', 'branch_id'])->on('independent_debts')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE independent_debts ADD CONSTRAINT independent_debt_integrity CHECK (amount_minor > 0 AND ((supplier_id IS NULL) <> (customer_id IS NULL)) AND kind IN ('opening', 'compensation') AND status IN ('draft', 'reviewed', 'approved', 'reversed') AND ((kind = 'opening' AND tracking_started_on IS NOT NULL AND origin_date < tracking_started_on AND posting_date >= tracking_started_on) OR (kind = 'compensation' AND tracking_started_on IS NULL AND origin_date = posting_date)) AND ((status = 'draft' AND approval_scope IS NULL AND reviewed_by IS NULL AND reviewed_at IS NULL AND approved_by IS NULL AND financial_posted_at IS NULL AND reversed_by IS NULL AND reversed_at IS NULL) OR (status = 'reviewed' AND approval_scope IS NOT NULL AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND approved_by IS NULL AND financial_posted_at IS NULL AND reversed_by IS NULL AND reversed_at IS NULL) OR (status = 'approved' AND approval_scope IS NOT NULL AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND approved_by IS NOT NULL AND financial_posted_at IS NOT NULL AND reversed_by IS NULL AND reversed_at IS NULL) OR (status = 'reversed' AND approval_scope IS NOT NULL AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND approved_by IS NOT NULL AND financial_posted_at IS NOT NULL AND reversed_by IS NOT NULL AND reversed_at IS NOT NULL))) ENFORCED");
            DB::statement("ALTER TABLE independent_debt_collections ADD CONSTRAINT independent_debt_collection_integrity CHECK (amount_minor > 0 AND status IN ('approved', 'reversed') AND ((status = 'approved' AND reversed_by IS NULL AND reversed_at IS NULL) OR (status = 'reversed' AND reversed_by IS NOT NULL AND reversed_at IS NOT NULL))) ENFORCED");
            DB::unprepared("CREATE TRIGGER independent_debt_history_update BEFORE UPDATE ON independent_debts FOR EACH ROW BEGIN
                IF NOT ((OLD.status = 'draft' AND NEW.status = 'reviewed'
                    AND NEW.approval_scope IS NOT NULL AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_at IS NOT NULL)
                    OR (OLD.status = 'reviewed' AND NEW.status = 'reviewed'
                    AND NEW.approval_scope IS NOT NULL AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_at IS NOT NULL)
                    OR (OLD.status = 'reviewed' AND NEW.status = 'approved'
                    AND NEW.approved_by IS NOT NULL AND NEW.financial_posted_at IS NOT NULL
                    AND (NEW.approval_scope <=> OLD.approval_scope) AND (NEW.reviewed_by <=> OLD.reviewed_by)
                    AND (NEW.reviewed_at <=> OLD.reviewed_at))
                    OR (OLD.status = 'approved' AND NEW.status = 'reversed'
                    AND NEW.reversed_by IS NOT NULL AND NEW.reversed_at IS NOT NULL
                    AND (NEW.approval_scope <=> OLD.approval_scope) AND (NEW.approved_by <=> OLD.approved_by)
                    AND (NEW.reviewed_by <=> OLD.reviewed_by) AND (NEW.reviewed_at <=> OLD.reviewed_at)
                    AND (NEW.financial_posted_at <=> OLD.financial_posted_at))) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Independent debt history is immutable';
                END IF;
                IF NOT (NEW.client_uuid <=> OLD.client_uuid) OR NOT (NEW.request_hash <=> OLD.request_hash)
                    OR NOT (NEW.origin_fingerprint <=> OLD.origin_fingerprint) OR NOT (NEW.branch_id <=> OLD.branch_id)
                    OR NOT (NEW.supplier_id <=> OLD.supplier_id) OR NOT (NEW.customer_id <=> OLD.customer_id)
                    OR NOT (NEW.created_by <=> OLD.created_by) OR NOT (NEW.kind <=> OLD.kind)
                    OR NOT (NEW.origin_date <=> OLD.origin_date) OR NOT (NEW.tracking_started_on <=> OLD.tracking_started_on)
                    OR NOT (NEW.posting_date <=> OLD.posting_date) OR NOT (NEW.amount_minor <=> OLD.amount_minor)
                    OR NOT (NEW.reference <=> OLD.reference) OR NOT (NEW.reason <=> OLD.reason) OR NOT (NEW.notes <=> OLD.notes) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Independent debt facts are immutable';
                END IF;
            END");
            DB::unprepared("CREATE TRIGGER independent_debt_history_delete BEFORE DELETE ON independent_debts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Independent debt documents must be retained'");
            DB::unprepared("CREATE TRIGGER independent_debt_collection_update BEFORE UPDATE ON independent_debt_collections FOR EACH ROW BEGIN
                IF OLD.status <> 'approved' OR NEW.status <> 'reversed' OR NEW.reversed_by IS NULL OR NEW.reversed_at IS NULL
                    OR NOT (NEW.client_uuid <=> OLD.client_uuid) OR NOT (NEW.request_hash <=> OLD.request_hash)
                    OR NOT (NEW.independent_debt_id <=> OLD.independent_debt_id) OR NOT (NEW.branch_id <=> OLD.branch_id)
                    OR NOT (NEW.financial_account_id <=> OLD.financial_account_id) OR NOT (NEW.created_by <=> OLD.created_by)
                    OR NOT (NEW.collection_date <=> OLD.collection_date) OR NOT (NEW.amount_minor <=> OLD.amount_minor)
                    OR NOT (NEW.reference <=> OLD.reference) OR NOT (NEW.reason <=> OLD.reason)
                    OR NOT (NEW.financial_posted_at <=> OLD.financial_posted_at) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Independent debt collection history is immutable';
                END IF;
            END");
            DB::unprepared("CREATE TRIGGER independent_debt_collection_delete BEFORE DELETE ON independent_debt_collections FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Independent debt collections must be retained'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if ((Schema::hasTable('independent_debts') && DB::table('independent_debts')->exists())
            || (Schema::hasTable('independent_debt_collections') && DB::table('independent_debt_collections')->exists())) {
            throw new LogicException('Independent debt history exists; rollback would destroy financial records.');
        }
        $accountIds = DB::table('financial_accounts')->whereIn('code', ['supplier_receivables', 'compensation_revenue'])
            ->where('reference', 'independent_debts_system_account')->pluck('id');
        if ($accountIds->isNotEmpty() && DB::table('journal_lines')->whereIn('financial_account_id', $accountIds)->exists()) {
            throw new LogicException('Independent debt accounts have journal history; rollback is prohibited.');
        }
        if (DB::getDriverName() === 'mysql') {
            foreach (['independent_debt_collection_delete', 'independent_debt_collection_update', 'independent_debt_history_delete', 'independent_debt_history_update'] as $trigger) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
            }
        }
        Schema::dropIfExists('independent_debt_collections');
        Schema::dropIfExists('independent_debts');
        DB::table('financial_accounts')->whereIn('id', $accountIds)->delete();
    }

    private function provisionAccount(string $code, string $name, string $group, string $normalBalance): void
    {
        $existing = DB::table('financial_accounts')->where('code', $code)->first();
        if ($existing) {
            if ($existing->type !== 'system' || $existing->branch_id !== null || ! $existing->is_active
                || (Schema::hasColumn('financial_accounts', 'account_group') && ($existing->account_group !== $group
                    || $existing->normal_balance !== $normalBalance || ! $existing->is_posting || ! $existing->is_protected))) {
                throw new LogicException("Financial account {$code} exists with an incompatible definition.");
            }

            return;
        }
        $attributes = ['code' => $code, 'name' => $name, 'type' => 'system', 'branch_id' => null,
            'reference' => 'independent_debts_system_account', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
        if (Schema::hasColumn('financial_accounts', 'account_group')) {
            $attributes += ['account_group' => $group, 'normal_balance' => $normalBalance, 'is_posting' => true, 'is_protected' => true];
        }
        DB::table('financial_accounts')->insert($attributes);
    }
};
