<?php

namespace App\Http\Controllers\Reports\Campaigns;

use App\Http\Controllers\Controller;
use App\Models\ReportUser;
use App\Services\Campaigns\CampaignInvestmentClosureService;
use App\Support\ReportUserAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CampaignInvestmentClosureController extends Controller
{
    public function status(Request $request, CampaignInvestmentClosureService $closures): JsonResponse
    {
        abort_unless(ReportUserAccess::canViewCampaigns($request), 403);

        return response()->json($closures->status($request->string('month')->toString() ?: now()->toDateString()));
    }

    public function close(Request $request, CampaignInvestmentClosureService $closures): JsonResponse
    {
        abort_unless(ReportUserAccess::isAdmin($request), 403);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m-d']]);

        return $this->runClosureAction(fn (): array => $closures->close($data['month'], $this->reportUser($request)));
    }

    public function reopen(Request $request, CampaignInvestmentClosureService $closures): JsonResponse
    {
        abort_unless(ReportUserAccess::isAdmin($request), 403);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'min:10', 'max:2000']]);

        return $this->runClosureAction(fn (): array => $closures->reopen($data['month'], $data['reason'], $this->reportUser($request)));
    }

    public function prepareReview(Request $request, CampaignInvestmentClosureService $closures): JsonResponse
    {
        abort_unless(ReportUserAccess::isAdmin($request), 403);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'source_cutoff_at' => ['required', 'date'],
            'base_version' => ['required', 'integer', 'min:0'],
            'source_type' => ['required', 'in:provider,manual_adjustment'],
            'source_run_ids' => ['required_if:source_type,provider', 'array', 'min:1'],
            'source_run_ids.*' => ['integer', 'min:1'],
            'authorization_reference' => ['required_if:source_type,manual_adjustment', 'string', 'min:10', 'max:255'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.platform' => ['required', 'in:meta,google_ads'],
            'rows.*.account_id' => ['required', 'string', 'max:128'],
            'rows.*.campaign_id' => ['required', 'string', 'max:191'],
            'rows.*.campaign_name' => ['required', 'string', 'max:191'],
            'rows.*.spend' => ['required', 'numeric'],
            'rows.*.impressions' => ['required', 'numeric'],
            'rows.*.clicks' => ['required', 'numeric'],
            'rows.*.platform_leads' => ['required', 'numeric'],
            'rows.*.platform_leads_rows' => ['required', 'numeric'],
            'rows.*.platform_conversions' => ['required', 'numeric'],
        ]);

        return $this->runClosureAction(fn (): array => $closures->prepareReview(
            $data['month'], $data['rows'], $this->reportUser($request), $data['reason'], $data['source_cutoff_at'],
            (int) $data['base_version'], $data['source_type'], $data['source_run_ids'] ?? [], $data['authorization_reference'] ?? null,
        ));
    }

    public function approveReview(Request $request, CampaignInvestmentClosureService $closures): JsonResponse
    {
        abort_unless(ReportUserAccess::isAdmin($request), 403);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m-d'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        return $this->runClosureAction(fn (): array => $closures->approveReview($data['month'], $data['version'], $this->reportUser($request)));
    }

    private function reportUser(Request $request): ReportUser
    {
        $user = ReportUserAccess::reportUser($request);
        abort_unless($user !== null, 403);

        return $user;
    }

    private function runClosureAction(callable $action): JsonResponse
    {
        try {
            return response()->json($action());
        } catch (\LogicException|\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
