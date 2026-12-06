<li class="chart-node">
@if($node['children']!==[])<details open><summary>@endif
<div class="chart-account"><a href="{{ route('finance.chart.show',['account'=>$node['account']->id,'branch_id'=>$branchId]) }}"><bdi>{{ $node['account']->code }}</bdi> — {{ $node['account']->name }}</a><span class="sale-badge">{{ $node['account']->is_posting?'تفصيلي':'تجميعي' }}</span><span class="sale-muted">{{ $node['account']->is_active?'فعال':'معطل' }}</span><strong><x-money-flow :amount="abs((int) $node['balance_minor'])" :direction="((int) $node['balance_minor'] >= 0) === ($node['account']->normal_balance === 'debit') ? 'in' : 'out'" label="الرصيد" /></strong></div>
@if($node['children']!==[])</summary><ul>@foreach($node['children'] as $child)@include('finance.chart.node',['node'=>$child])@endforeach</ul></details>@endif
</li>
