<?php

namespace App\Http\Controllers\dashboard;

use App\Exports\CommissionReportExport;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\CommissionReportService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class CommissionReportController extends Controller
{
    public function index(Request $request)
    {
        $summary   = CommissionReportService::summary($request);
        $details   = CommissionReportService::details($request)->paginate(25)->withQueryString();
        $companies = Company::orderBy('name')->get(['id', 'name']);

        $totals = [
            'orders'     => $summary->sum('orders_count'),
            'net_sales'  => $summary->sum('net_sales'),
            'commission' => $summary->sum('commission'),
            'due'        => $summary->sum('company_due'),
        ];

        return view('content.reports.commission', compact('summary', 'details', 'companies', 'totals'));
    }

    public function export(Request $request)
    {
        $name = 'commission-report-' . now()->format('Y-m-d_His') . '.xlsx';

        return Excel::download(new CommissionReportExport($request), $name);
    }
}
