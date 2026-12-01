<?php

namespace App\Http\Controllers\Reports\Leads;

use App\Http\Controllers\Controller;
use App\Services\Reports\Leads\InterestDatasetUnavailable;
use App\Services\Reports\Leads\MonthlyInterestProvisionalPeriod;
use App\Services\Reports\Leads\MonthlyInterestProvisionalReader;
use App\Services\Reports\Leads\October2026ProvisionalInterestReader;
use App\Services\Reports\Leads\OperationalInterestMonthlyReader;
use App\Services\Reports\Leads\ProvisionalInterestSourceUnavailable;
use App\Services\Reports\MonthlyOperationalPeriod;
use App\Services\Salesforce\InterestGenerationReader;
use App\Support\ReportUserAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class LeadDashboardController extends Controller
{
    private const OCTOBER_2026_PROVISIONAL_PERIOD = 'october_2026';

    public function index(
        Request $request,
        October2026ProvisionalInterestReader $octoberReader,
        MonthlyInterestProvisionalReader $monthlyReader,
        OperationalInterestMonthlyReader $operationalReader,
        InterestGenerationReader $interestGenerations,
    ) {
        abort_unless(ReportUserAccess::canViewInterestReport($request), 403);

        $requestedPeriod = $request->query('period');
        $requestedPeriod = is_string($requestedPeriod) ? $requestedPeriod : null;
        $requestedMonth = MonthlyInterestProvisionalPeriod::forKey($requestedPeriod);
        abort_if(
            $requestedPeriod !== null
                && $requestedMonth === null
                && MonthlyOperationalPeriod::resemblesIdentifier($requestedPeriod),
            404,
        );
        $requestedOctober = $requestedMonth !== null && $requestedMonth['month_key'] === '2026-10';
        $requestedMonthly = $requestedMonth !== null && ! $requestedOctober;
        if ($requestedOctober) {
            $this->assertOctoberAccess($request, $octoberReader);
        }
        if ($requestedMonthly) {
            $this->assertMonthlyAccess($request, $octoberReader, $monthlyReader, $operationalReader, $requestedMonth);
        }
        $officialAvailable = $requestedPeriod === null && $this->officialGenerationAvailable($interestGenerations);
        $defaultMonthly = null;
        if ($requestedPeriod === null && ! $officialAvailable) {
            foreach (array_reverse(MonthlyInterestProvisionalPeriod::enabledPeriods()) as $period) {
                $available = $period['month_key'] === '2026-10'
                    ? $this->canUseOctober($request, $octoberReader)
                    : $this->canUseMonthly($request, $octoberReader, $monthlyReader, $operationalReader, $period);
                if ($available) {
                    $defaultMonthly = $period;
                    break;
                }
            }
        }
        $usesOctober = $requestedOctober || ($defaultMonthly !== null && $defaultMonthly['month_key'] === '2026-10');
        $usesMonthly = $requestedMonthly || ($defaultMonthly !== null && $defaultMonthly['month_key'] !== '2026-10');
        $usesProvisional = $usesOctober || $usesMonthly;
        $monthlyPeriod = $requestedMonth ?? $defaultMonthly;
        $monthlySnapshot = $monthlyPeriod !== null
            ? $this->monthlySnapshot($octoberReader, $monthlyReader, $operationalReader, $monthlyPeriod) : null;
        $operationalMonth = isset($monthlySnapshot['operational_month']);
        $monthlyTimestamp = $operationalMonth
            ? data_get($monthlySnapshot, 'overview.validated_at')
            : data_get($monthlySnapshot, 'overview.period.effective_cutoff');

        $response = view('reports.leads.index', [
            'reportUserCanExport' => ReportUserAccess::canExportReport($request, 'leads'),
            'reportUserCanAudit' => ! $usesProvisional && ReportUserAccess::canAuditReport($request, 'leads'),
            'monthlyProvisionalPeriods' => ReportUserAccess::canViewInterestDashboard($request)
                ? MonthlyInterestProvisionalPeriod::enabledPeriods() : [],
            'initialLeadPeriod' => $usesProvisional
                ? ($monthlyPeriod['identifier'] ?? self::OCTOBER_2026_PROVISIONAL_PERIOD)
                : $this->officialInitialPeriod($requestedPeriod),
            'isOctoberProvisional' => $usesProvisional,
            'provisionalPeriodLabel' => $monthlyPeriod['label'] ?? 'Octubre 2026',
            'isOperationalMonthly' => $operationalMonth,
            'provisionalUpdatedUntil' => is_string($monthlyTimestamp) && $monthlyTimestamp !== ''
                ? CarbonImmutable::parse($monthlyTimestamp, 'UTC')->setTimezone('Europe/Madrid')->format('d/m/Y H:i')
                : null,
        ]);

        return $usesProvisional ? response($response)->header('Cache-Control', 'no-store, private') : $response;
    }

    private function assertOctoberAccess(Request $request, October2026ProvisionalInterestReader $reader): void
    {
        $period = MonthlyInterestProvisionalPeriod::forKey(self::OCTOBER_2026_PROVISIONAL_PERIOD);
        abort_unless($period !== null && MonthlyInterestProvisionalPeriod::isEnabled($period), 404);
        abort_unless(ReportUserAccess::canViewInterestDashboard($request), 403);

        try {
            $operational = app(OperationalInterestMonthlyReader::class);
            $operational->hasActiveForMonth(2026, 10)
                ? $operational->latestForMonth(2026, 10) : $reader->dashboardProjection();
        } catch (ProvisionalInterestSourceUnavailable) {
            abort(503, 'Los datos de octubre están pendientes de actualización.');
        }
    }

    private function canUseOctober(Request $request, October2026ProvisionalInterestReader $reader): bool
    {
        $period = MonthlyInterestProvisionalPeriod::forKey(self::OCTOBER_2026_PROVISIONAL_PERIOD);
        if ($period === null || ! MonthlyInterestProvisionalPeriod::isEnabled($period)
            || ! ReportUserAccess::canViewInterestDashboard($request)) {
            return false;
        }

        try {
            $operational = app(OperationalInterestMonthlyReader::class);
            $operational->hasActiveForMonth(2026, 10)
                ? $operational->latestForMonth(2026, 10) : $reader->dashboardProjection();

            return true;
        } catch (ProvisionalInterestSourceUnavailable) {
            return false;
        }
    }

    /** @param array{identifier:string,month_key:string,year:int,month:int,label:string} $period */
    private function assertMonthlyAccess(Request $request, October2026ProvisionalInterestReader $octoberReader, MonthlyInterestProvisionalReader $reader, OperationalInterestMonthlyReader $operational, array $period): void
    {
        abort_unless(MonthlyInterestProvisionalPeriod::isEnabled($period), 404);
        abort_unless(ReportUserAccess::canViewInterestDashboard($request), 403);

        try {
            $this->monthlySnapshot($octoberReader, $reader, $operational, $period);
        } catch (ProvisionalInterestSourceUnavailable) {
            abort(503, 'Los datos mensuales están pendientes de validación.');
        }
    }

    /** @param array{identifier:string,month_key:string,year:int,month:int,label:string} $period */
    private function canUseMonthly(Request $request, October2026ProvisionalInterestReader $octoberReader, MonthlyInterestProvisionalReader $reader, OperationalInterestMonthlyReader $operational, array $period): bool
    {
        if (! MonthlyInterestProvisionalPeriod::isEnabled($period)
            || ! ReportUserAccess::canViewInterestDashboard($request)) {
            return false;
        }

        try {
            $this->monthlySnapshot($octoberReader, $reader, $operational, $period);

            return true;
        } catch (ProvisionalInterestSourceUnavailable) {
            // An activated operational pointer must never silently fall back to October.
            if ($operational->hasActiveForMonth($period['year'], $period['month'])) {
                abort(503, 'Los datos mensuales están pendientes de validación.');
            }

            return false;
        }
    }

    /** @param array{identifier:string,month_key:string,year:int,month:int,label:string} $period */
    private function monthlySnapshot(October2026ProvisionalInterestReader $octoberReader, MonthlyInterestProvisionalReader $reader, OperationalInterestMonthlyReader $operational, array $period): array
    {
        if ($operational->hasActiveForMonth($period['year'], $period['month'])) {
            return $operational->latestForMonth($period['year'], $period['month']);
        }

        if ($period['month_key'] === '2026-10') {
            return $octoberReader->dashboardProjection();
        }

        return $reader->latestForMonth($period['year'], $period['month']);
    }

    private function officialGenerationAvailable(InterestGenerationReader $reader): bool
    {
        try {
            $reader->generation();

            return true;
        } catch (InterestDatasetUnavailable) {
            return false;
        }
    }

    private function officialInitialPeriod(?string $period): ?string
    {
        return in_array($period, ['last_30_days', 'current_month', 'previous_month', 'custom'], true) ? $period : null;
    }
}
