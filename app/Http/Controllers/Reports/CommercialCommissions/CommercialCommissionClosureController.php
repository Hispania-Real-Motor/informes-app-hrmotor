<?php

namespace App\Http\Controllers\Reports\CommercialCommissions;

use App\Http\Controllers\Controller;
use App\Models\CommercialCommissionAdjustment;
use App\Models\CommercialCommissionApprover;
use App\Models\CommercialCommissionClosure;
use App\Models\ReportUser;
use App\Services\Reports\CommercialCommissions\CommercialCommissionAdjustmentService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Support\ReportUserAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CommercialCommissionClosureController extends Controller
{
    public function status(Request $request, CommercialCommissionClosureService $closures): JsonResponse
    {
        abort_unless(
            ReportUserAccess::canViewCommercialCommissions($request)
            && ! ReportUserAccess::isContactCenterViewer($request),
            403,
        );
        $statuses = $closures->statuses($request->query('month'));

        if (ReportUserAccess::isCommissionAuditor($request)) {
            $statuses = collect($statuses)->map(fn (array $status): array => [
                'month' => $status['month'],
                'closure_scope' => $status['closure_scope'],
                'status' => $status['status'],
                'effective_status' => $status['effective_status'] ?? $status['status'],
                'effective_status_label' => $status['effective_status_label'] ?? null,
                'effective_closure_scope' => $status['effective_closure_scope'] ?? $status['closure_scope'],
                'approved_by' => isset($status['approved_by']['name'])
                    ? ['name' => $status['approved_by']['name']]
                    : null,
                'approved_at' => $status['approved_at'],
            ])->all();
        }

        return response()->json([
            'ok' => true,
            'closures' => $statuses,
        ]);
    }

    public function prepare(Request $request, CommercialCommissionClosureService $closures): RedirectResponse
    {
        abort_unless(ReportUserAccess::canPrepareEconomicClosures($request), 403);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'closure_scope' => ['required', Rule::in(CommercialCommissionClosure::CLOSABLE_SCOPES)],
            'authorization_reason' => ['nullable', 'string', 'min:10', 'max:2000'],
            'authorization_reference' => ['nullable', 'string', 'max:255'],
            'dataset_fingerprint' => ['nullable', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
            'accept_historical_incidents' => ['sometimes', 'accepted'],
        ]);
        $authorization = collect([
            'authorization_reason' => $data['authorization_reason'] ?? null,
            'authorization_reference' => $data['authorization_reference'] ?? null,
            'dataset_fingerprint' => $data['dataset_fingerprint'] ?? null,
            'accept_historical_incidents' => array_key_exists('accept_historical_incidents', $data) ? true : null,
        ])->filter(fn (mixed $value): bool => $value !== null)->all();
        $closures->prepare(
            $data['month'],
            $data['closure_scope'],
            $this->currentUser($request),
            null,
            $authorization === [] ? null : $authorization,
        );

        return back()->with('status', $authorization === []
            ? 'Mes preparado y pendiente de aprobación.'
            : 'Mes preparado con incidencias históricas autorizadas y pendiente de aprobación.');
    }

    public function prepareExceptionalDelegations(Request $request, CommercialCommissionClosureService $closures): RedirectResponse
    {
        abort_unless(ReportUserAccess::canPrepareEconomicClosures($request), 403);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m', Rule::in([CommercialCommissionClosureService::EXCEPTIONAL_DELEGATIONS_MONTH])],
            'authorization_reason' => ['required', 'string', 'min:10', 'max:2000'],
            'authorization_reference' => ['required', 'string', 'max:255'],
            'dataset_fingerprint' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
            'accept_provisional_amounts' => ['required', 'accepted'],
            'accept_castellon' => ['required', 'accepted'],
        ]);
        $closures->prepareExceptionalDelegations(
            $data['month'],
            $data['authorization_reason'],
            $data['authorization_reference'],
            $data['dataset_fingerprint'],
            true,
            true,
            $this->currentUser($request),
        );

        return back()->with('status', 'Delegaciones de noviembre preparadas excepcionalmente y pendientes de aprobación extraordinaria.');
    }

    public function approve(Request $request, CommercialCommissionClosureService $closures): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'closure_scope' => ['required', Rule::in(CommercialCommissionClosure::CLOSABLE_SCOPES)]]);
        DB::transaction(function () use ($request, $data, $closures): void {
            // Assignment -> active actor -> closure: same order as administrative edits.
            $assignment = CommercialCommissionApprover::query()->where('closure_scope', $data['closure_scope'])->lockForUpdate()->first();
            abort_unless($assignment !== null, 403);
            $actor = ReportUser::query()->whereKey($request->session()->get('report_user_id'))->where('is_active', true)->lockForUpdate()->first();
            abort_unless($actor !== null, 403);
            $request->attributes->set('resolved_report_user', $actor);
            $request->attributes->remove('commission_approvers');
            abort_unless(ReportUserAccess::canApproveCommissionClosure($request, $data['closure_scope']), 403);
            $closures->approve($data['month'], $data['closure_scope'], $actor);
        }, 3);

        return back()->with('status', 'Cierre económico aprobado y fotografiado como definitivo.');
    }

    public function approveExceptionalDelegations(Request $request, CommercialCommissionClosureService $closures): RedirectResponse
    {
        abort_unless(ReportUserAccess::canApproveExceptionalDelegations($request), 403);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m', Rule::in([CommercialCommissionClosureService::EXCEPTIONAL_DELEGATIONS_MONTH])],
            'approval_reason' => ['required', 'string', 'min:10', 'max:2000'],
            'approval_reference' => ['required', 'string', 'max:255'],
            'accept_provisional_amounts' => ['required', 'accepted'],
            'accept_castellon' => ['required', 'accepted'],
        ]);
        DB::transaction(function () use ($request, $data, $closures): void {
            $assignment = CommercialCommissionApprover::query()
                ->where('closure_scope', CommercialCommissionClosure::SCOPE_DELEGATIONS)
                ->lockForUpdate()
                ->first();
            abort_unless($assignment !== null, 403);
            $actor = ReportUser::query()
                ->whereKey($request->session()->get('report_user_id'))
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();
            abort_unless($actor !== null, 403);
            $request->attributes->set('resolved_report_user', $actor);
            $request->attributes->remove('commission_approvers');
            abort_unless(ReportUserAccess::canApproveExceptionalDelegations($request), 403);
            $closures->approveExceptionalDelegations(
                $data['month'],
                $data['approval_reason'],
                $data['approval_reference'],
                true,
                true,
                $actor,
            );
        }, 3);

        return back()->with('status', 'Delegaciones de noviembre aprobadas extraordinariamente; el importe aceptado ha quedado congelado.');
    }

    public function reopen(Request $request, CommercialCommissionClosureService $closures): RedirectResponse
    {
        abort_unless(ReportUserAccess::canReopenEconomicClosures($request), 403);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'closure_scope' => ['required', Rule::in(CommercialCommissionClosure::CLOSABLE_SCOPES)],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $closures->reopen($data['month'], $data['closure_scope'], $data['reason'], $this->currentUser($request));

        return back()->with('status', 'Mes reabierto. El cierre anterior permanece en el historial.');
    }

    public function adjustments(Request $request): JsonResponse
    {
        abort_unless(ReportUserAccess::canManageEconomicClosures($request), 403);

        $query = CommercialCommissionAdjustment::query()->latest('created_at');
        if ($request->filled('original_month')) {
            $query->where('original_month', $request->query('original_month'));
        }
        if ($request->filled('operation_id')) {
            $query->where('operation_id', $request->query('operation_id'));
        }

        return response()->json([
            'ok' => true,
            'adjustments' => $query->limit(200)->get()->map(fn (CommercialCommissionAdjustment $adjustment): array => [
                'id' => $adjustment->id,
                'operation_id' => $adjustment->operation_id,
                'idempotency_key' => $adjustment->idempotency_key,
                'original_month' => $adjustment->original_month,
                'application_month' => $adjustment->application_month,
                'amount' => $adjustment->amount,
                'reason' => $adjustment->reason,
                'status' => $adjustment->status,
                'authorized_by' => $adjustment->authorized_by,
                'authorized_at' => $adjustment->authorized_at?->toIso8601String(),
                'authorization_reason' => $adjustment->authorization_reason,
                'authorization_reference' => $adjustment->authorization_reference,
                'source_context' => $adjustment->source_context,
                'created_at' => $adjustment->created_at?->toIso8601String(),
                'applied_at' => $adjustment->applied_at?->toIso8601String(),
                'applied_by' => $adjustment->applied_by,
                'application_reference' => $adjustment->application_reference,
            ])->values()->all(),
        ]);
    }

    public function storeAdjustment(Request $request, CommercialCommissionAdjustmentService $adjustments): RedirectResponse
    {
        abort_unless(ReportUserAccess::canManageEconomicClosures($request), 403);
        $data = $request->validate([
            'operation_id' => ['required', 'string', 'max:64'],
            'beneficiary_salesforce_id' => ['required', 'string', 'max:64'],
            'beneficiary_name' => ['required', 'string', 'max:255'],
            'concept' => ['required', 'string', 'max:64'],
            'vehicle_plate' => ['required', 'string', 'max:32'],
            'purchase_opportunity_id' => ['required', 'string', 'max:64'],
            'exit_opportunity_id' => ['required', 'string', 'max:64'],
            'original_month' => ['required', 'date_format:Y-m'],
            'application_month' => ['required', 'date_format:Y-m'],
            'original_amount' => ['required', 'numeric'],
            'correct_amount' => ['required', 'numeric'],
            'amount' => ['required', 'numeric'],
            'pending_difference' => ['nullable', 'numeric'],
            'authorization_reference' => ['required', 'string', 'max:255'],
            'responsible_actor' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $adjustment = $adjustments->register($data, $this->currentUser($request));
        $message = $adjustment->wasRecentlyCreated
            ? 'Ajuste económico pendiente registrado con evidencia e idempotencia. No se ha aplicado ningún pago.'
            : 'El ajuste económico ya estaba registrado; no se ha creado un duplicado.';

        return back()->with('status', $message);
    }

    public function authorizeAdjustment(
        Request $request,
        CommercialCommissionAdjustment $adjustment,
        CommercialCommissionAdjustmentService $adjustments,
    ): RedirectResponse {
        abort_unless(ReportUserAccess::canManageEconomicClosures($request), 403);
        $data = $request->validate([
            'authorization_reason' => ['required', 'string', 'min:10', 'max:2000'],
            'authorization_reference' => ['required', 'string', 'max:255'],
        ]);
        $adjustments->authorize(
            $adjustment,
            $this->currentUser($request),
            $data['authorization_reason'],
            $data['authorization_reference'],
        );

        return back()->with('status', 'Regularización autorizada y pendiente de confirmación externa. No se ha ejecutado ningún pago.');
    }

    public function applyAdjustment(
        Request $request,
        CommercialCommissionAdjustment $adjustment,
        CommercialCommissionAdjustmentService $adjustments,
    ): RedirectResponse {
        abort_unless(ReportUserAccess::canPrepareEconomicClosures($request), 403);
        $data = $request->validate([
            'application_reference' => ['required', 'string', 'max:255'],
        ]);
        $adjustments->apply(
            $adjustment,
            $this->currentUser($request),
            $data['application_reference'],
        );

        return back()->with('status', 'Regularización marcada como aplicada con referencia externa. La aplicación no ejecuta pagos desde la aplicación.');
    }

    private function currentUser(Request $request): ReportUser
    {
        $user = ReportUser::query()->find((int) $request->session()->get('report_user_id'));
        abort_unless($user !== null, 403, 'No se ha podido resolver el usuario de auditoría.');

        return $user;
    }
}
