@php
    $closureStatusLabels = [
        'provisional' => 'Cálculo en curso',
        'pending_approval' => 'Pendiente de aprobación',
        'definitive' => 'Definitivo',
        'reopened' => 'Reabierto',
    ];
    $managementRows = $commissionManagementOverview ?? [];
    $ordinaryDelegationBlocked = data_get($exceptionalDelegationsOverview ?? null, 'has_snapshot') === true;
@endphp

@if ($managementRows !== [])
    <section class="card panel commission-closure-panel" aria-labelledby="commission-management-title">
        <div class="panel-title">
            <div>
                <h2 id="commission-management-title">Gestión de comisiones · {{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $approvalMonth)->locale('es')->translatedFormat('F \d\e Y') }}</h2>
                <div class="small">Una fila por bloque. La Preparación de comisiones y la Aprobación de comisiones conservan sus permisos y validaciones server-side.</div>
            </div>
        </div>
        @if (($hasCustomCallCenterFilters ?? false) && $closureScope === 'call_center')
            <div class="notice commission-warning" role="alert">
                La vista contiene filtros contractuales personalizados. El cierre siempre congelará el mes natural completo
                ({{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $approvalMonth)->startOfMonth()->format('d/m/Y') }} -
                {{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $approvalMonth)->endOfMonth()->format('d/m/Y') }})
                por {{ number_format(data_get($canonicalCallCenterClosureSummary, 'final_total', 0), 2, ',', '.') }} EUR.
                Restablece el rango mensual antes de preparar.
            </div>
        @endif
        <div class="table-shell commission-closure-table-shell">
            <table class="commission-closure-table">
                <thead>
                <tr>
                    <th>Bloque</th>
                    <th>Fuentes</th>
                    <th>Estado</th>
                    <th class="num">Importe</th>
                    <th>Aprobado por</th>
                    <th>Fecha</th>
                    <th>Acción</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($managementRows as $management)
                    @php
                        $status = data_get($management, 'status.status');
                        $isPrepared = (bool) data_get($management, 'status.is_prepared');
                        $readiness = $management['readiness'] ?? null;
                        $isActiveScope = ($management['scope'] ?? null) === ($closureScope ?? null);
                        $customRangeBlocksPrepare = $isActiveScope
                            && ($management['scope'] ?? null) === 'call_center'
                            && ($hasCustomCallCenterFilters ?? false);
                        $formulaCompatible = ($management['formula_compatible'] ?? true) === true;
                        $candidateReady = ($management['candidate_ready'] ?? true) === true;
                        $canApproveRow = ($management['can_approve'] ?? false) === true
                            && $formulaCompatible
                            && $candidateReady;
                        $approvalMetadataVisible = ($canSeeClosureApprovalMetadata ?? false) || $canApproveRow;
                        $ordinaryDelegationBlockedForRow = $ordinaryDelegationBlocked
                            && ($management['scope'] ?? null) === 'delegations';
                        $displayStatus = $isPrepared
                            ? (! $candidateReady
                                ? ($formulaCompatible ? 'Candidato no aprobable' : 'Requiere nueva preparación')
                                : ($formulaCompatible ? ($closureStatusLabels[$status] ?? $status) : 'Requiere nueva preparación'))
                            : 'Sin preparar';
                        $statusVariant = $status === 'definitive' && $formulaCompatible ? 'group' : 'pending';
                    @endphp
                    <tr>
                        <td>
                            <strong>{{ $management['label'] }}</strong>
                            @foreach (($management['alerts'] ?? []) as $alert)
                                <div class="small commission-source-warning">{{ $alert }}</div>
                            @endforeach
                        </td>
                        <td>
                            @if ($readiness !== null)
                                @foreach (($readiness['components'] ?? []) as $source)
                                    <div class="commission-source-state"><span class="type-pill {{ ($source['blocking'] ?? false) ? 'pending' : 'group' }}">{{ ($source['blocking'] ?? false) ? 'Revisar' : 'OK' }}</span> {{ $source['label'] }}@if(! empty($source['updated_at'])) · {{ \Carbon\CarbonImmutable::parse($source['updated_at'])->format('d/m/Y H:i') }}@endif</div>
                                @endforeach
                                @foreach (($readiness['blocking'] ?? []) as $blocking)
                                    <div class="small commission-source-error">{{ $blocking }}</div>
                                @endforeach
                                @foreach (($readiness['warnings'] ?? []) as $warning)
                                    <div class="small commission-source-warning">{{ $warning }}</div>
                                @endforeach
                                @if (($readiness['presentation_message'] ?? null) !== null && ($management['scope'] ?? null) === 'delegations')
                                    <div class="small commission-source-{{ ($readiness['ready'] ?? false) ? 'state' : 'error' }}">{{ $readiness['presentation_message'] }}</div>
                                    @if (! ($readiness['ready'] ?? false))
                                        <a class="small" href="{{ route('reports.commercial-commissions.index', ['month' => $approvalMonth, 'tab' => 'delegations']) }}#commissionDelegationTable">Abrir diagnóstico de Delegaciones</a>
                                    @endif
                                @endif
                            @elseif ($isPrepared && $status !== 'reopened')
                                <span class="small">Fotografía preparada; fuentes congeladas en el snapshot.</span>
                                @if (! $candidateReady)
                                    <div class="small commission-source-error">{{ $management['candidate_blocking_message'] ?? 'El candidato no está listo para aprobar.' }}</div>
                                @elseif (! $formulaCompatible)
                                    <div class="small commission-source-error">{{ $management['formula_blocking_message'] }}</div>
                                @endif
                            @else
                                @php
                                    $componentLabels = data_get($management, 'status.component_labels', []);
                                    $componentStatuses = data_get($management, 'status.component_statuses', []);
                                    $sourceIssues = data_get($management, 'status.issues', []);
                                @endphp
                                @foreach ($componentLabels as $component => $label)
                                    <div class="commission-source-state"><span class="type-pill {{ data_get($componentStatuses, $component, false) ? 'group' : 'pending' }}">{{ data_get($componentStatuses, $component, false) ? 'OK' : 'Pendiente' }}</span> {{ $label }}</div>
                                @endforeach
                                @foreach ($sourceIssues as $sourceIssue)
                                    <div class="small commission-source-error">{{ $sourceIssue }}</div>
                                @endforeach
                                @if ($componentLabels === [] && $sourceIssues === [])
                                    <span class="small">Abre el bloque para verificar sus fuentes.</span>
                                @endif
                            @endif
                        </td>
                        <td><span class="type-pill {{ $statusVariant }}">{{ $displayStatus }}</span></td>
                        <td class="num">
                            @if (is_numeric($management['final_total'] ?? null))
                                {{ number_format((float) $management['final_total'], 2, ',', '.') }} EUR
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $approvalMetadataVisible ? data_get($management, 'status.approved_by.name', '—') : '—' }}</td>
                        <td>{{ $approvalMetadataVisible && data_get($management, 'status.approved_at') ? \Carbon\CarbonImmutable::parse(data_get($management, 'status.approved_at'))->format('d/m/Y H:i') : '—' }}</td>
                        <td>
                            @if ($ordinaryDelegationBlockedForRow)
                                <span class="small commission-source-warning">Existe una liquidación extraordinaria de Delegaciones para noviembre de 2026; este cierre ordinario no puede prepararse, aprobarse ni reabrirse.</span>
                            @elseif ($status === 'pending_approval' && $isPrepared && $canApproveRow)
                                <form method="POST" action="{{ route('reports.commercial-commissions.closure.approve') }}">@csrf<input type="hidden" name="month" value="{{ $management['month'] }}"><input type="hidden" name="closure_scope" value="{{ $management['scope'] }}"><button class="main-tab active" type="submit">Aprobar</button></form>
                            @elseif ($status === 'pending_approval' && $isPrepared && ! $candidateReady && $customRangeBlocksPrepare)
                                <span class="small">Restablece el rango mensual para preparar</span>
                            @elseif ($status === 'pending_approval' && $isPrepared && ! $candidateReady && ($canPrepareEconomicClosures ?? false) && $readiness !== null && ($readiness['ready'] ?? false))
                                <form method="POST" action="{{ route('reports.commercial-commissions.closure.prepare') }}">@csrf<input type="hidden" name="month" value="{{ $approvalMonth }}"><input type="hidden" name="closure_scope" value="{{ $management['scope'] }}"><button type="submit" class="main-tab active">Preparar de nuevo {{ $management['label'] }}</button></form>
                            @elseif ($status === 'pending_approval' && $isPrepared && ! $candidateReady)
                                <span class="small">Preparar de nuevo antes de aprobar</span>
                            @elseif ($status === 'pending_approval' && $isPrepared)
                                <span class="small">Pendiente del aprobador</span>
                            @elseif ($status === 'definitive')
                                <span class="small">Cierre definitivo</span>
                            @elseif ($isPrepared && $status === 'reopened' && ! $isActiveScope)
                                <span class="small">Selecciona su pestaña para preparar</span>
                            @elseif (! $isActiveScope)
                                <span class="small">Selecciona su pestaña para verificar</span>
                            @elseif ($customRangeBlocksPrepare)
                                <span class="small">Restablece el rango mensual para preparar</span>
                            @elseif (($canPrepareEconomicClosures ?? false) && $readiness !== null && ($readiness['ready'] ?? false) && ($status !== 'pending_approval' || ! $isPrepared || ! $formulaCompatible))
                                <form method="POST" action="{{ route('reports.commercial-commissions.closure.prepare') }}">@csrf<input type="hidden" name="month" value="{{ $approvalMonth }}"><input type="hidden" name="closure_scope" value="{{ $management['scope'] }}"><button type="submit" class="main-tab active">{{ $isPrepared ? 'Preparar de nuevo' : 'Preparar' }} {{ $management['label'] }}</button></form>
                            @elseif ($readiness !== null)
                                <span class="small">{{ $readiness['presentation_status_label'] ?? 'Fuentes pendientes' }}</span>
                            @else
                                <span class="small">Pendiente de verificación</span>
                            @endif

                            @if (! $ordinaryDelegationBlockedForRow && $isPrepared && in_array($status, ['pending_approval', 'definitive'], true) && ($canReopenEconomicClosures ?? false))
                                <details class="commission-exception-actions">
                                    <summary>{{ $status === 'pending_approval' ? 'Reabrir preparación' : 'Reabrir' }}</summary>
                                    <form method="POST" action="{{ route('reports.commercial-commissions.closure.reopen') }}" class="commission-exception-form">@csrf<input type="hidden" name="month" value="{{ $management['month'] }}"><input type="hidden" name="closure_scope" value="{{ $management['scope'] }}"><label>Motivo de reapertura<input name="reason" minlength="10" required></label><button class="filter-reset" type="submit">Confirmar reapertura</button></form>
                                </details>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

@if (($exceptionalDelegationsOverview ?? null) !== null)
    @php
        $exceptional = $exceptionalDelegationsOverview;
        $exceptionalStatus = $exceptional['status'] ?? 'unprepared';
        $exceptionalAcceptedRows = data_get($exceptional, 'accepted_amounts.rows', []);
        $exceptionalTotal = $exceptional['proposed_visible_total'] ?? null;
    @endphp
    <section class="card panel commission-closure-panel" aria-labelledby="exceptional-delegations-title">
        <div class="panel-title">
            <div>
                <h2 id="exceptional-delegations-title">Preparación extraordinaria · Delegaciones · noviembre 2026</h2>
                <div class="small">Acción excepcional aislada del cierre ordinario. La preparación conserva la evidencia original y congela por separado los importes aceptados.</div>
            </div>
            <span class="type-pill {{ $exceptionalStatus === 'definitive' ? 'group' : 'pending' }}">{{ $exceptional['label'] }}</span>
        </div>

        <div class="kpi-grid">
            <div class="kpi-card"><span>Importe completo propuesto</span><strong>{{ is_numeric($exceptionalTotal) ? number_format((float) $exceptionalTotal, 2, ',', '.') . ' EUR' : 'Pendiente' }}</strong></div>
            <div class="kpi-card"><span>Delegaciones con importe aceptado</span><strong>{{ count($exceptionalAcceptedRows) }}</strong></div>
            <div class="kpi-card"><span>Snapshot</span><strong>{{ $exceptional['snapshot_version'] ?? '—' }}</strong></div>
        </div>

        @if (($exceptional['blocking'] ?? []) !== [])
            <div class="notice commission-warning" role="alert">
                <strong>Preparación bloqueada</strong>
                @foreach ($exceptional['blocking'] as $blocking)
                    <div class="small">{{ $blocking }}</div>
                @endforeach
            </div>
        @endif

        @if ($exceptionalAcceptedRows !== [])
            <div class="table-shell commission-closure-table-shell">
                <table class="commission-closure-table">
                    <thead><tr><th>Delegación</th><th>Estado original</th><th class="num">Importe aceptado</th><th>Origen</th></tr></thead>
                    <tbody>
                    @foreach ($exceptionalAcceptedRows as $acceptedRow)
                        <tr>
                            <td>{{ $acceptedRow['delegation'] ?? $acceptedRow['store_key'] ?? '—' }}</td>
                            <td>{{ data_get($acceptedRow, 'original_status.store_manager_status') ?? '—' }} · {{ data_get($acceptedRow, 'original_status.store_manager_operational_status') ?? '—' }}</td>
                            <td class="num">{{ is_numeric($acceptedRow['visible_amount'] ?? null) ? number_format((float) $acceptedRow['visible_amount'], 2, ',', '.') . ' EUR' : 'Pendiente' }}</td>
                            <td>{{ $acceptedRow['source_field'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if (($exceptional['original_incidents'] ?? []) !== [])
            <details class="commission-exception-actions">
                <summary>Incidencias originales conservadas ({{ count($exceptional['original_incidents']) }})</summary>
                @foreach ($exceptional['original_incidents'] as $incident)
                    <div class="small commission-source-warning">{{ $incident['delegation'] ? $incident['delegation'] . ' · ' : '' }}{{ $incident['type'] }}: {{ $incident['message'] }}</div>
                @endforeach
            </details>
        @endif

        @if ($exceptionalStatus === 'unprepared' && ($exceptional['can_prepare'] ?? false))
            <form method="POST" action="{{ route('reports.commercial-commissions.closure.prepare-exceptional-delegations') }}" class="commission-exception-form">
                @csrf
                <input type="hidden" name="month" value="2026-11">
                <input type="hidden" name="dataset_fingerprint" value="{{ $exceptional['dataset_fingerprint'] ?? '' }}">
                <div class="small">La confirmación queda vinculada a la huella del dataset mostrado; si cambia algún importe, identidad, objetivo, componente o incidencia deberá revisarse de nuevo.</div>
                <label>Justificación de autorización
                    <textarea name="authorization_reason" minlength="10" maxlength="2000" required></textarea>
                </label>
                <label>Referencia de autorización
                    <input name="authorization_reference" maxlength="255" required>
                </label>
                <label><input type="checkbox" name="accept_provisional_amounts" value="1" required> Acepto expresamente los importes operativos provisionales propuestos.</label>
                <label><input type="checkbox" name="accept_castellon" value="1" required> Confirmo expresamente el importe propuesto para Castellón.</label>
                <button class="main-tab active" type="submit">Preparar excepcionalmente</button>
            </form>
        @elseif ($exceptionalStatus === 'pending_approval' && ($exceptional['can_approve'] ?? false))
            <form method="POST" action="{{ route('reports.commercial-commissions.closure.approve-exceptional-delegations') }}" class="commission-exception-form">
                @csrf
                <input type="hidden" name="month" value="2026-11">
                <label>Motivo de aprobación extraordinaria
                    <textarea name="approval_reason" minlength="10" maxlength="2000" required></textarea>
                </label>
                <label>Referencia de aprobación
                    <input name="approval_reference" maxlength="255" required>
                </label>
                <label><input type="checkbox" name="accept_provisional_amounts" value="1" required> Confirmo los importes operativos provisionales congelados.</label>
                <label><input type="checkbox" name="accept_castellon" value="1" required> Confirmo el importe extraordinario congelado de Castellón.</label>
                <button class="main-tab active" type="submit">Aprobar extraordinariamente</button>
            </form>
        @elseif ($exceptionalStatus === 'pending_approval')
            <div class="small">Preparado excepcionalmente; pendiente de aprobación explícita del Director Comercial autorizado.</div>
        @elseif ($exceptionalStatus === 'definitive')
            <div class="small">Aprobación extraordinaria definitiva. El importe aceptado y el snapshot permanecen congelados; las incidencias originales siguen disponibles para auditoría.</div>
        @elseif (($exceptional['can_prepare'] ?? false) === false && ($exceptional['blocking'] ?? []) === [])
            <div class="small">La preparación extraordinaria solo está disponible para Administración, Delegaciones y noviembre de 2026.</div>
        @endif
    </section>
@endif
