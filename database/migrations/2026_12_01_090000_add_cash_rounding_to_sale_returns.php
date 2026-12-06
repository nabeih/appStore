<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->bigInteger('rounding_minor')->default(0)->after('discount_snapshot');
            $table->json('rounding_snapshot')->nullable()->after('rounding_minor');
        });

        $this->provision('cash_rounding_income', 'إيراد فروق التقريب النقدي', 'revenue', 'credit');
        $this->provision('cash_rounding_expense', 'مصروف فروق التقريب النقدي', 'expense', 'debit');
    }

    public function down(): void
    {
        if (DB::table('sale_returns')->where('rounding_minor', '!=', 0)->orWhereNotNull('rounding_snapshot')->exists()) {
            throw new LogicException('Cannot remove cash-rounding tracking while return history depends on it.');
        }

        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->dropColumn(['rounding_minor', 'rounding_snapshot']);
        });
    }

    private function provision(string $code, string $name, string $group, string $normalBalance): void
    {
        $existing = DB::table('financial_accounts')->where('code', $code)->first();
        if ($existing) {
            if ($existing->type !== 'system' || $existing->branch_id !== null) {
                throw new LogicException("Financial account {$code} has an incompatible definition.");
            }

            return;
        }
        $account = ['code' => $code, 'name' => $name, 'type' => 'system', 'branch_id' => null, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now()];
        if (Schema::hasColumn('financial_accounts', 'account_group')) {
            $account += ['account_group' => $group, 'normal_balance' => $normalBalance, 'is_posting' => true, 'is_protected' => true];
        }
        DB::table('financial_accounts')->insert($account);
    }
};
