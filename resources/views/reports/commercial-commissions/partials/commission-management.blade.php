@php
    $closureStatusLabels = [
        'provisional' => 'Cálculo en curso',
        'pending_approval' => 'Pendiente de aprobación',
        'definitive' => 'Definitivo',
        'reopened' => 'Reabierto',
    ];
    $managementRows = $commissionManagementOverview ?? [];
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
                            @if ($status === 'pending_approval' && $isPrepared && $canApproveRow)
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

                            @if ($isPrepared && in_array($status, ['pending_approval', 'definitive'], true) && ($canReopenEconomicClosures ?? false))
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
