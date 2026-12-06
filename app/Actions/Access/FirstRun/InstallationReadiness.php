<?php

namespace App\Actions\Access\FirstRun;

use App\Actions\Finance\ChartOfAccounts;
use App\Models\ApplicationInstallation;
use App\Models\FinancialAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InstallationReadiness
{
    private const MIGRATION_ACCOUNTS = ['supplier_receivables', 'compensation_revenue', 'cash_rounding_income', 'cash_rounding_expense', 'damaged_inventory'];

    public function state(): ?ApplicationInstallation
    {
        if (! Schema::hasTable('application_installations')) {
            return null;
        }
        $states = ApplicationInstallation::limit(2)->useWritePdo()->get();

        return $states->count() === 1 && (int) $states->first()->id === 1 ? $states->first() : null;
    }

    public function available(): bool
    {
        return $this->canBootstrap($this->state());
    }

    public function canBootstrap(?ApplicationInstallation $state): bool
    {
        return $state && $state->completed_at === null && in_array($state->status, ['unprepared', 'pending'], true)
            && $this->isPristine();
    }

    public function isPristine(): bool
    {
        foreach (['users', 'roles', 'permissions', 'permission_role', 'product_code_counters', 'sales_controls'] as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }
        if (! Schema::hasColumns('product_code_counters', ['last_number', 'lock_version'])
            || ! Schema::hasColumns('sales_controls', ['activated_at', 'owner_id'])) {
            return false;
        }
        if (! $this->hasOnlyMigrationAccounts()) {
            return false;
        }
        $ignored = ['application_installations', 'migrations', 'sessions', 'cache', 'cache_locks', 'product_code_counters', 'sales_controls', 'financial_accounts', 'mobile_sync_changes', 'mobile_sync_clock'];
        $tables = array_diff(Schema::getTableListing(schema: Schema::getCurrentSchemaName(), schemaQualified: false), $ignored);
        $grammar = DB::connection()->getQueryGrammar();
        $query = DB::query()->useWritePdo();
        foreach (array_values($tables) as $index => $table) {
            $query->selectRaw('EXISTS (SELECT 1 FROM '.$grammar->wrapTable($table).') AS occupied_'.$index);
        }
        foreach ((array) $query->first() as $occupied) {
            if ((bool) $occupied) {
                return false;
            }
        }
        $counter = DB::table('product_code_counters')->useWritePdo()->where('id', 1)->first();
        $control = DB::table('sales_controls')->useWritePdo()->where('id', 1)->first();

        return $counter && (int) $counter->last_number === 0 && (int) $counter->lock_version === 0
            && DB::table('product_code_counters')->useWritePdo()->count() === 1
            && $control && $control->activated_at === null && $control->owner_id === null
            && DB::table('sales_controls')->useWritePdo()->count() === 1;
    }

    private function hasOnlyMigrationAccounts(): bool
    {
        if (! Schema::hasTable('financial_accounts')) {
            return false;
        }

        $accounts = FinancialAccount::query()->useWritePdo()->get();
        if ($accounts->isNotEmpty() && $accounts->count() !== count(self::MIGRATION_ACCOUNTS)) {
            return false;
        }

        foreach ($accounts as $account) {
            if (! in_array($account->code, self::MIGRATION_ACCOUNTS, true)
                || $account->type !== 'system' || $account->branch_id !== null
                || ! $account->is_active || ! $account->is_posting || ! $account->is_protected) {
                return false;
            }
            $classification = ChartOfAccounts::classification($account->code, 'system');
            if ($account->account_group !== $classification['account_group']
                || $account->normal_balance !== $classification['normal_balance']) {
                return false;
            }
        }

        if (! Schema::hasTable('mobile_sync_changes') || ! Schema::hasTable('mobile_sync_clock')) {
            return $accounts->isEmpty();
        }

        $changes = DB::table('mobile_sync_changes')->useWritePdo()->get();
        if ($changes->count() !== $accounts->count()) {
            return false;
        }
        $accountIds = $accounts->modelKeys();
        $changedAccountIds = [];
        foreach ($changes as $change) {
            if ($change->entity !== 'accounts' || (int) $change->branch_id !== 0
                || ! in_array((int) $change->record_id, $accountIds, true)) {
                return false;
            }
            $changedAccountIds[] = (int) $change->record_id;
        }
        sort($accountIds);
        sort($changedAccountIds);
        if ($accountIds !== $changedAccountIds) {
            return false;
        }

        $clock = DB::table('mobile_sync_clock')->useWritePdo()->where('id', 1)->first();

        return $clock !== null && (int) $clock->version === $accounts->count()
            && DB::table('mobile_sync_clock')->useWritePdo()->count() === 1;
    }
}
