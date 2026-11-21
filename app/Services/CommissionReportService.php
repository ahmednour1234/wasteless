<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Builds per-company sales / commission figures from order_details.
 * Commission per line = line total * order.commission_percentage / 100.
 */
class CommissionReportService
{
    public static function baseQuery(Request $request)
    {
        return DB::table('order_details as d')
            ->join('orders as o', 'o.id', '=', 'd.order_id')
            ->leftJoin('companies as c', 'c.id', '=', 'd.company_id')
            ->when($request->filled('from'), fn ($q) => $q->whereDate('o.created_at', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('o.created_at', '<=', $request->input('to')))
            ->when($request->filled('company_id'), fn ($q) => $q->where('d.company_id', $request->input('company_id')))
            ->when(
                $request->filled('status'),
                fn ($q) => $q->where('o.status', $request->input('status')),
                fn ($q) => $q->where('o.status', '!=', 'cancelled')
            );
    }

    private const COMMISSION = 'd.total * COALESCE(o.commission_percentage, 0) / 100';

    public static function summary(Request $request)
    {
        $c = self::COMMISSION;

        return self::baseQuery($request)
            ->groupBy('d.company_id', 'c.name')
            ->selectRaw("d.company_id, COALESCE(c.name, 'N/A') as company_name,
                COUNT(DISTINCT d.order_id) as orders_count,
                SUM(d.quantity) as items_count,
                SUM(d.price * d.quantity) as gross_sales,
                SUM(d.total) as net_sales,
                SUM($c) as commission,
                SUM(d.total) - SUM($c) as company_due,
                CASE WHEN SUM(d.total) > 0 THEN SUM($c) * 100 / SUM(d.total) ELSE 0 END as commission_rate")
            ->orderByDesc('net_sales')
            ->get();
    }

    public static function details(Request $request)
    {
        $c = self::COMMISSION;

        return self::baseQuery($request)
            ->leftJoin('branches as b', 'b.id', '=', 'd.branch_id')
            ->leftJoin('bundles as bu', 'bu.id', '=', 'd.bundle_id')
            ->selectRaw("d.order_id, o.created_at, o.status, o.name as customer_name,
                COALESCE(c.name, 'N/A') as company_name, b.name as branch_name, bu.name as bundle_name,
                d.quantity, d.price, d.discount, d.total,
                COALESCE(o.commission_percentage, 0) as commission_percentage,
                $c as commission, d.total - $c as company_due")
            ->orderByDesc('o.created_at')
            ->orderBy('d.order_id');
    }
}
