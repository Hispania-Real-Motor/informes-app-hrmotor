<?php

namespace App\Http\Controllers\Reports\ReservationsSales;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReservationsSales\ReservationsSalesPeriodService;
use App\Support\ReportUserAccess;
use Illuminate\Http\Request;

class ReservationsSalesDashboardController extends Controller
{
    public function __construct(
        private readonly ReservationsSalesPeriodService $periods,
    ) {}

    public function index(Request $request)
    {
        return view('reports.reservations-sales.index', [
            'reportUserCanExport' => ReportUserAccess::canExport($request),
            'reportUserCanViewCommercialPerformance' => ReportUserAccess::canViewCommercialPerformance($request),
            'reportUserCanManageCommercialPerformanceTarget' => ReportUserAccess::canManageCommercialPerformanceTarget($request),
            'reportUserCanAuditCommercialPerformance' => ReportUserAccess::canAuditCommercialPerformance($request),
            'monthlyPeriods' => $this->periods->availablePeriods(),
            'initialPeriod' => $this->periods->normalize($request->query('period'), null, true),
        ]);
    }
}
