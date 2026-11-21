@extends('layouts/layoutMaster')

@section('title', 'Companies Commission Report')

@section('content')
@php $fmt = fn ($v) => number_format((float) $v, 2); @endphp

{{-- Filters --}}
<div class="card mb-4">
  <div class="card-body">
    <form method="GET" action="{{ route('reports.commissions') }}" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label">@lang('Company')</label>
        <select name="company_id" class="form-select">
          <option value="">@lang('All Companies')</option>
          @foreach($companies as $company)
            <option value="{{ $company->id }}" @selected(request('company_id') == $company->id)>{{ $company->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label">@lang('From')</label>
        <input type="date" name="from" value="{{ request('from') }}" class="form-control">
      </div>
      <div class="col-md-2">
        <label class="form-label">@lang('To')</label>
        <input type="date" name="to" value="{{ request('to') }}" class="form-control">
      </div>
      <div class="col-md-2">
        <label class="form-label">@lang('Order Status')</label>
        <select name="status" class="form-select">
          <option value="">@lang('All (except cancelled)')</option>
          @foreach(['pending', 'completed', 'delivered', 'cancelled'] as $s)
            <option value="{{ $s }}" @selected(request('status') == $s)>{{ ucfirst($s) }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-3 d-flex gap-2">
        <button class="btn btn-primary">@lang('Filter')</button>
        <a href="{{ route('reports.commissions') }}" class="btn btn-label-secondary">@lang('Reset')</a>
        <a href="{{ route('reports.commissions.export', request()->query()) }}" class="btn btn-success">
          <i class="ti ti-file-spreadsheet me-1"></i>@lang('Export Excel')
        </a>
      </div>
    </form>
  </div>
</div>

{{-- Totals --}}
<div class="row g-4 mb-4">
  @foreach([
    ['Orders', number_format($totals['orders']), 'ti-shopping-cart', 'primary'],
    ['Net Sales', '$' . $fmt($totals['net_sales']), 'ti-currency-dollar', 'info'],
    ['Total Commission', '$' . $fmt($totals['commission']), 'ti-percentage', 'success'],
    ['Due to Companies', '$' . $fmt($totals['due']), 'ti-building-store', 'warning'],
  ] as [$label, $value, $icon, $color])
    <div class="col-sm-6 col-xl-3">
      <div class="card"><div class="card-body d-flex justify-content-between">
        <div><span>@lang($label)</span><h4 class="mb-0 mt-1">{{ $value }}</h4></div>
        <span class="badge bg-label-{{ $color }} rounded p-2"><i class="ti {{ $icon }} ti-md"></i></span>
      </div></div>
    </div>
  @endforeach
</div>

{{-- Summary per company --}}
<div class="card mb-4">
  <h5 class="card-header">@lang('Commission by Company')</h5>
  <div class="table-responsive">
    <table class="table table-hover">
      <thead>
        <tr>
          <th>@lang('Company')</th><th>@lang('Orders')</th><th>@lang('Items')</th>
          <th>@lang('Gross Sales')</th><th>@lang('Net Sales')</th><th>@lang('Commission %')</th>
          <th>@lang('Commission')</th><th>@lang('Company Due')</th><th></th>
        </tr>
      </thead>
      <tbody>
        @forelse($summary as $row)
          <tr>
            <td class="fw-semibold">{{ $row->company_name }}</td>
            <td>{{ $row->orders_count }}</td>
            <td>{{ $row->items_count }}</td>
            <td>${{ $fmt($row->gross_sales) }}</td>
            <td>${{ $fmt($row->net_sales) }}</td>
            <td>{{ $fmt($row->commission_rate) }}%</td>
            <td class="text-success fw-semibold">${{ $fmt($row->commission) }}</td>
            <td>${{ $fmt($row->company_due) }}</td>
            <td>
              @if($row->company_id)
                <a href="{{ route('reports.commissions', array_merge(request()->except('page'), ['company_id' => $row->company_id])) }}"
                   class="btn btn-sm btn-label-primary">@lang('Details')</a>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="9" class="text-center text-muted">@lang('No data for the selected filters')</td></tr>
        @endforelse
      </tbody>
      @if($summary->count())
        <tfoot class="table-light fw-bold">
          <tr>
            <td>@lang('Total')</td>
            <td>{{ $summary->sum('orders_count') }}</td>
            <td>{{ $summary->sum('items_count') }}</td>
            <td>${{ $fmt($summary->sum('gross_sales')) }}</td>
            <td>${{ $fmt($totals['net_sales']) }}</td>
            <td></td>
            <td>${{ $fmt($totals['commission']) }}</td>
            <td>${{ $fmt($totals['due']) }}</td>
            <td></td>
          </tr>
        </tfoot>
      @endif
    </table>
  </div>
</div>

{{-- Detailed lines --}}
<div class="card">
  <h5 class="card-header">@lang('Detailed Order Lines')</h5>
  <div class="table-responsive">
    <table class="table table-sm table-striped">
      <thead>
        <tr>
          <th>@lang('Order #')</th><th>@lang('Date')</th><th>@lang('Status')</th><th>@lang('Customer')</th>
          <th>@lang('Company')</th><th>@lang('Branch')</th><th>@lang('Bundle')</th><th>@lang('Qty')</th>
          <th>@lang('Price')</th><th>@lang('Discount')</th><th>@lang('Total')</th>
          <th>@lang('Comm. %')</th><th>@lang('Commission')</th><th>@lang('Company Due')</th>
        </tr>
      </thead>
      <tbody>
        @forelse($details as $d)
          <tr>
            <td><a href="{{ route('orders.show', $d->order_id) }}">#{{ $d->order_id }}</a></td>
            <td>{{ \Carbon\Carbon::parse($d->created_at)->format('Y-m-d H:i') }}</td>
            <td><span class="badge bg-label-secondary">{{ $d->status }}</span></td>
            <td>{{ $d->customer_name }}</td>
            <td>{{ $d->company_name }}</td>
            <td>{{ $d->branch_name ?? '-' }}</td>
            <td>{{ $d->bundle_name ?? '-' }}</td>
            <td>{{ $d->quantity }}</td>
            <td>${{ $fmt($d->price) }}</td>
            <td>${{ $fmt($d->discount) }}</td>
            <td>${{ $fmt($d->total) }}</td>
            <td>{{ $fmt($d->commission_percentage) }}%</td>
            <td class="text-success">${{ $fmt($d->commission) }}</td>
            <td>${{ $fmt($d->company_due) }}</td>
          </tr>
        @empty
          <tr><td colspan="14" class="text-center text-muted">@lang('No data for the selected filters')</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  <div class="card-footer">{{ $details->links() }}</div>
</div>
@endsection
