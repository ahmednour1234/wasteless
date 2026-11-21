<?php

namespace App\Exports;

use App\Services\CommissionReportService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class CommissionReportExport implements WithMultipleSheets
{
    public function __construct(protected Request $request) {}

    public function sheets(): array
    {
        $summary = CommissionReportService::summary($this->request);

        $summaryRows = $summary->map(fn ($r) => [
            $r->company_name, (int) $r->orders_count, (int) $r->items_count,
            round($r->gross_sales, 2), round($r->net_sales, 2),
            round($r->commission_rate, 2), round($r->commission, 2), round($r->company_due, 2),
        ])->all();
        $summaryRows[] = [
            'TOTAL', (int) $summary->sum('orders_count'), (int) $summary->sum('items_count'),
            round($summary->sum('gross_sales'), 2), round($summary->sum('net_sales'), 2), '',
            round($summary->sum('commission'), 2), round($summary->sum('company_due'), 2),
        ];

        $detailRows = CommissionReportService::details($this->request)->get()->map(fn ($r) => [
            $r->order_id, (string) $r->created_at, $r->status, $r->customer_name,
            $r->company_name, $r->branch_name, $r->bundle_name,
            (int) $r->quantity, round($r->price, 2), round($r->discount, 2), round($r->total, 2),
            round($r->commission_percentage, 2), round($r->commission, 2), round($r->company_due, 2),
        ])->all();

        return [
            new CommissionSheet('Summary by Company', [
                'Company', 'Orders', 'Items', 'Gross Sales', 'Net Sales',
                'Commission %', 'Commission', 'Company Due',
            ], $summaryRows),
            new CommissionSheet('Order Details', [
                'Order #', 'Date', 'Status', 'Customer', 'Company', 'Branch', 'Bundle',
                'Qty', 'Price', 'Discount', 'Total', 'Commission %', 'Commission', 'Company Due',
            ], $detailRows),
        ];
    }
}
