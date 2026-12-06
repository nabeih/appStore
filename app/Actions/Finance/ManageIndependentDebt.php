<?php

namespace App\Actions\Finance;

use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\IndependentDebt;
use App\Models\IndependentDebtCollection;
use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Sales\OperationContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ManageIndependentDebt
{
    public function installed(): bool
    {
        return Schema::hasTable('independent_debts') && Schema::hasTable('independent_debt_collections');
    }

    /** @param array<string, mixed> $data */
    public function save(array $data, User $actor): IndependentDebt
    {
        abort_unless($this->installed(), 503, 'تحديث مستندات المديونية المستقلة لم يُطبق على هذه البيئة بعد.');

        return OperationContext::run(function () use ($data, $actor): IndependentDebt {
            FinanceContext::authorize($actor, (int) $data['branch_id'], 'finance.transition_review', $data['posting_date'], false);
            $normalized = $this->normalize($data);
            $this->authorizeParty($actor, $normalized['branch_id'], $normalized['party_type'] === 'supplier');
            $hash = OperationContext::hash($normalized);
            if ($existing = IndependentDebt::where('client_uuid', $normalized['client_uuid'])->first()) {
                return OperationContext::replay($existing, $hash);
            }
            $party = $this->lockParty($normalized['party_type'], (int) $normalized['party_id']);
            $amount = FinanceContext::amount($normalized['amount']);
            $this->validateDates($normalized);
            $fingerprint = OperationContext::hash([
                $normalized['party_type'], $party->id, $normalized['branch_id'], $normalized['kind'], $normalized['origin_date'],
                mb_strtolower($normalized['reference']),
            ]);
            if (IndependentDebt::where('origin_fingerprint', $fingerprint)->exists()) {
                FinanceContext::fail('هذه المديونية مسجلة مسبقًا للجهة والفرع والمرجع نفسيهما. راجع المستند السابق بدل تكرارها.');
            }
            $document = IndependentDebt::create([
                'client_uuid' => $normalized['client_uuid'], 'request_hash' => $hash, 'origin_fingerprint' => $fingerprint,
                'branch_id' => $normalized['branch_id'], 'supplier_id' => $normalized['party_type'] === 'supplier' ? $party->id : null,
                'customer_id' => $normalized['party_type'] === 'customer' ? $party->id : null, 'created_by' => $actor->id,
                'status' => 'draft', 'kind' => $normalized['kind'], 'origin_date' => $normalized['origin_date'],
                'tracking_started_on' => $normalized['tracking_started_on'], 'posting_date' => $normalized['posting_date'],
                'amount_minor' => $amount, 'reference' => $normalized['reference'], 'reason' => $normalized['reason'],
                'notes' => $normalized['notes'],
            ]);
            OperationContext::audit($document, $actor, 'independent_debt.drafted', $document->reason, ['request_hash' => $hash]);

            return $document;
        });
    }

    /** @return array{revision:string, issues:list<string>, debit_account:string, credit_account:string} */
    public function review(IndependentDebt $document, User $actor): array
    {
        return OperationContext::run(function () use ($document, $actor): array {
            $current = IndependentDebt::whereKey($document->id)->lockForUpdate()->firstOrFail();
            OperationContext::branch($actor, $current->branch_id, 'finance.transition_review', false);
            $this->authorizeParty($actor, $current->branch_id, $current->supplier_id !== null);
            $plan = $this->reviewPlan($current);
            if (in_array($current->status, ['approved', 'reversed'], true)) {
                return $plan;
            }
            abort_unless(in_array($current->status, ['draft', 'reviewed'], true), 409, 'المستند غير قابل للمراجعة.');
            if ($plan['issues'] === []) {
                $current->update(['status' => 'reviewed', 'approval_scope' => $plan['revision'], 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
                OperationContext::audit($current, $actor, 'independent_debt.reviewed', $current->reason, ['revision' => $plan['revision']]);
            }

            return $plan;
        });
    }

    /** @return array{revision:string, issues:list<string>, debit_account:string, credit_account:string} */
    private function reviewPlan(IndependentDebt $current): array
    {
        $issues = [];
        $party = $current->supplier_id
            ? Supplier::withTrashed()->find($current->supplier_id)
            : Customer::withTrashed()->find($current->customer_id);
        if (! $party || $party->trashed()) {
            $issues[] = 'الجهة مؤرشفة أو غير متاحة؛ استعدها قبل اعتماد المديونية.';
        }
        [$debit, $credit] = $this->accounts($current);
        $accountEvidence = [];
        foreach ([$debit, $credit] as $code) {
            $account = FinancialAccount::where('code', $code)->first();
            $accountEvidence[$code] = $account?->only(['id', 'code', 'type', 'branch_id', 'is_active', 'account_group', 'normal_balance', 'is_posting', 'is_protected']);
            $expectedGroup = in_array($code, ['receivables', 'supplier_receivables'], true) ? 'asset'
                : ($code === 'opening_equity' ? 'equity' : 'revenue');
            $expectedNormal = $expectedGroup === 'asset' ? 'debit' : 'credit';
            if (! $account || $account->type !== 'system' || $account->branch_id !== null || ! $account->is_active
                || ! $account->is_posting || ! $account->is_protected || $account->account_group !== $expectedGroup
                || $account->normal_balance !== $expectedNormal) {
                $issues[] = "الحساب النظامي {$code} غير مجهز بتعريف صالح؛ أوقف الاعتماد وراجع شجرة الحسابات.";
            }
        }
        $revision = OperationContext::hash([
            $current->only(['client_uuid', 'request_hash', 'origin_fingerprint', 'branch_id', 'supplier_id', 'customer_id', 'created_by',
                'kind', 'origin_date', 'tracking_started_on', 'posting_date', 'amount_minor', 'reference', 'reason', 'notes']),
            $party?->only(['id', 'name', 'deleted_at']), $accountEvidence, $issues,
        ]);

        return ['revision' => $revision, 'issues' => $issues, 'debit_account' => $debit, 'credit_account' => $credit];
    }

    /** @param array{revision:string,confirmed:mixed} $data */
    public function approve(IndependentDebt $document, array $data, User $actor): IndependentDebt
    {
        return OperationContext::run(function () use ($document, $data, $actor): IndependentDebt {
            $current = IndependentDebt::whereKey($document->id)->lockForUpdate()->firstOrFail();
            $date = FinanceContext::authorize($actor, $current->branch_id, 'finance.transition_review', $current->posting_date->toDateString(), false);
            $this->authorizeParty($actor, $current->branch_id, $current->supplier_id !== null);
            if (filter_var($data['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN) !== true) {
                FinanceContext::fail('أكد أن المديونية مستقلة وموثقة وغير مسجلة في فاتورة أو مرتجع أو سلفة أو تصحيح آخر.');
            }
            if ($current->status === 'approved') {
                abort_unless(hash_equals((string) $current->approval_scope, (string) ($data['revision'] ?? '')), 409, 'المستند معتمد بمعاينة مختلفة.');

                return $current;
            }
            abort_unless($current->status === 'reviewed', 409, 'راجع المستند بنجاح قبل اعتماده.');
            $review = $this->reviewPlan($current);
            abort_unless(hash_equals((string) $current->approval_scope, (string) ($data['revision'] ?? ''))
                && hash_equals($review['revision'], (string) ($data['revision'] ?? '')), 409, 'تغيرت بيانات المعاينة؛ أعد المراجعة قبل الاعتماد.');
            if ($review['issues'] !== []) {
                FinanceContext::fail(implode(' ', $review['issues']));
            }
            $current->update(['status' => 'approved', 'approval_scope' => $review['revision'], 'approved_by' => $actor->id, 'financial_posted_at' => now()]);
            $dimensions = $this->dimensions($current);
            app(PostJournalAction::class)->execute($current, 'independent_debt', $current->branch_id, $actor, $date, [
                ['account' => $review['debit_account'], 'amount' => $current->amount_minor] + $dimensions,
                ['account' => $review['credit_account'], 'amount' => -$current->amount_minor],
            ], 'إثبات مديونية مستقلة '.$current->number.' — '.$current->reference);
            OperationContext::audit($current, $actor, 'independent_debt.approved', $current->reason, ['revision' => $review['revision']]);

            return $current->fresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function collect(IndependentDebt $document, array $data, User $actor): IndependentDebtCollection
    {
        return OperationContext::run(function () use ($document, $data, $actor): IndependentDebtCollection {
            $current = IndependentDebt::whereKey($document->id)->lockForUpdate()->firstOrFail();
            $date = FinanceContext::authorize($actor, $current->branch_id, 'finance.treasury.manage', $data['collection_date'] ?? null);
            $this->authorizeParty($actor, $current->branch_id, $current->supplier_id !== null);
            $hash = OperationContext::hash([$current->id, $data]);
            if ($existing = IndependentDebtCollection::where('client_uuid', $data['client_uuid'])->first()) {
                return OperationContext::replay($existing, $hash);
            }
            abort_unless($current->status === 'approved', 409, 'اعتمد المديونية قبل تحصيلها.');
            if ($date < $current->posting_date->toDateString()) {
                FinanceContext::fail('تاريخ التحصيل لا يسبق تاريخ إثبات المديونية.');
            }
            $amount = FinanceContext::amount($data['amount']);
            $collected = (int) $current->collections()->where('status', 'approved')->lockForUpdate()->sum('amount_minor');
            if ($amount > $current->amount_minor - $collected) {
                FinanceContext::fail('مبلغ التحصيل يتجاوز الرصيد المتبقي للمديونية.');
            }
            if (mb_strlen(trim((string) ($data['reason'] ?? ''))) < 3) {
                FinanceContext::fail('أدخل سببًا واضحًا للتحصيل.');
            }
            $account = FinanceContext::account((int) $data['account_id'], $current->branch_id);
            if ($account->type !== 'cash' && filter_var($data['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN) !== true) {
                FinanceContext::fail('أكد وصول التحويل فعليًا إلى الحساب قبل تسجيل التحصيل.');
            }
            $collection = IndependentDebtCollection::create([
                'client_uuid' => $data['client_uuid'], 'request_hash' => $hash, 'independent_debt_id' => $current->id,
                'branch_id' => $current->branch_id, 'financial_account_id' => $account->id, 'created_by' => $actor->id,
                'status' => 'approved', 'collection_date' => $date, 'amount_minor' => $amount,
                'reference' => $data['reference'] ?? null, 'reason' => trim((string) $data['reason']), 'financial_posted_at' => now(),
            ]);
            $receivable = $current->supplier_id ? 'supplier_receivables' : 'receivables';
            app(PostJournalAction::class)->execute($collection, 'independent_debt_collection', $current->branch_id, $actor, $date, [
                ['account' => $account->id, 'amount' => $amount],
                ['account' => $receivable, 'amount' => -$amount] + $this->dimensions($current),
            ], 'تحصيل المديونية '.$current->number.' — '.$collection->number);
            OperationContext::audit($collection, $actor, 'independent_debt_collection.approved', $collection->reason);

            return $collection;
        });
    }

    public function reverseCollection(IndependentDebtCollection $collection, User $actor, string $reason): IndependentDebtCollection
    {
        return OperationContext::run(function () use ($collection, $actor, $reason): IndependentDebtCollection {
            $current = IndependentDebtCollection::whereKey($collection->id)->lockForUpdate()->firstOrFail();
            $debt = IndependentDebt::whereKey($current->independent_debt_id)->lockForUpdate()->firstOrFail();
            $date = FinanceContext::authorize($actor, $debt->branch_id, 'finance.reverse');
            $this->authorizeParty($actor, $debt->branch_id, $debt->supplier_id !== null);
            if ($current->status === 'reversed') {
                return $current;
            }
            abort_unless($current->status === 'approved' && mb_strlen(trim($reason)) >= 3, 409, 'سبب العكس مطلوب.');
            $account = FinancialAccount::whereKey($current->financial_account_id)->lockForUpdate()->firstOrFail();
            FinanceContext::funds($account, $current->amount_minor);
            $entry = $this->collectionJournal($current);
            app(PostJournalAction::class)->reverse($entry, $actor, $reason, $date);
            $current->update(['status' => 'reversed', 'reversed_by' => $actor->id, 'reversed_at' => now()]);
            OperationContext::audit($current, $actor, 'independent_debt_collection.reversed', $reason);

            return $current->fresh();
        });
    }

    public function reverse(IndependentDebt $document, User $actor, string $reason): IndependentDebt
    {
        return OperationContext::run(function () use ($document, $actor, $reason): IndependentDebt {
            $current = IndependentDebt::whereKey($document->id)->lockForUpdate()->firstOrFail();
            $date = FinanceContext::authorize($actor, $current->branch_id, 'finance.reverse');
            $this->authorizeParty($actor, $current->branch_id, $current->supplier_id !== null);
            if ($current->status === 'reversed') {
                return $current;
            }
            abort_unless($current->status === 'approved' && mb_strlen(trim($reason)) >= 3, 409, 'سبب العكس مطلوب.');
            if ($current->collections()->where('status', 'approved')->lockForUpdate()->exists()) {
                FinanceContext::fail('اعكس التحصيلات المرتبطة أولًا قبل عكس أصل المديونية.');
            }
            app(PostJournalAction::class)->reverse($this->debtJournal($current), $actor, $reason, $date);
            $current->update(['status' => 'reversed', 'reversed_by' => $actor->id, 'reversed_at' => now()]);
            OperationContext::audit($current, $actor, 'independent_debt.reversed', $reason);

            return $current->fresh();
        });
    }

    private function debtJournal(IndependentDebt $debt): JournalEntry
    {
        return JournalEntry::where('source_type', $debt->getMorphClass())->where('source_id', $debt->id)
            ->where('event', 'independent_debt')->where('branch_id', $debt->branch_id)->whereDoesntHave('reversals')->firstOrFail();
    }

    private function collectionJournal(IndependentDebtCollection $collection): JournalEntry
    {
        return JournalEntry::where('source_type', $collection->getMorphClass())->where('source_id', $collection->id)
            ->where('event', 'independent_debt_collection')->where('branch_id', $collection->branch_id)->whereDoesntHave('reversals')->firstOrFail();
    }

    /** @return array{0:string,1:string} */
    private function accounts(IndependentDebt $debt): array
    {
        return [$debt->supplier_id ? 'supplier_receivables' : 'receivables', $debt->kind === 'opening' ? 'opening_equity' : 'compensation_revenue'];
    }

    /** @return array<string, int> */
    private function dimensions(IndependentDebt $debt): array
    {
        return $debt->supplier_id ? ['supplier_id' => $debt->supplier_id] : ['customer_id' => $debt->customer_id];
    }

    private function lockParty(string $type, int $id): Model
    {
        if (! in_array($type, ['supplier', 'customer'], true)) {
            throw ValidationException::withMessages(['party_type' => 'اختر موردًا أو عميلًا صحيحًا.']);
        }
        $party = $type === 'supplier' ? Supplier::whereKey($id)->lockForUpdate()->first() : Customer::whereKey($id)->lockForUpdate()->first();
        if (! $party) {
            throw ValidationException::withMessages(['party_id' => 'الجهة غير موجودة أو مؤرشفة.']);
        }

        return $party;
    }

    private function authorizeParty(User $actor, int $branchId, bool $isSupplier): void
    {
        OperationContext::branch($actor, $branchId, $isSupplier ? 'purchases.view' : 'sales.customers', false);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        return [
            'client_uuid' => (string) $data['client_uuid'], 'branch_id' => (int) $data['branch_id'],
            'party_type' => (string) $data['party_type'], 'party_id' => (int) $data['party_id'], 'kind' => (string) $data['kind'],
            'amount' => (string) $data['amount'], 'origin_date' => (string) $data['origin_date'],
            'tracking_started_on' => empty($data['tracking_started_on']) ? null : (string) $data['tracking_started_on'],
            'posting_date' => (string) $data['posting_date'], 'reference' => trim((string) $data['reference']),
            'reason' => trim((string) $data['reason']), 'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
        ];
    }

    /** @param array<string, mixed> $data */
    private function validateDates(array $data): void
    {
        if (! in_array($data['kind'], ['opening', 'compensation'], true) || mb_strlen($data['reference']) < 2 || mb_strlen($data['reason']) < 3) {
            FinanceContext::fail('حدد نوع المديونية ومرجعها وسببها الموثق بوضوح.');
        }
        if ($data['kind'] === 'opening' && (! $data['tracking_started_on'] || $data['origin_date'] >= $data['tracking_started_on'] || $data['posting_date'] < $data['tracking_started_on'])) {
            throw ValidationException::withMessages(['origin_date' => 'الدين الافتتاحي يجب أن يكون قد نشأ قبل بداية التتبع، ويُسجل محاسبيًا في تاريخ مفتوح عند بداية التتبع أو بعدها.']);
        }
        if ($data['kind'] === 'compensation' && ($data['tracking_started_on'] !== null || $data['origin_date'] !== $data['posting_date'])) {
            throw ValidationException::withMessages(['origin_date' => 'التعويض الجديد يُثبت في تاريخ نشوء المطالبة الفعلي، ولا يستخدم تاريخ بداية التتبع الافتتاحي.']);
        }
    }
}
