@php
    $managementRows = $commissionManagementOverview ?? [];
    $managementStateClasses = [
        'definitive' => 'group',
        'approved_with_authorized_incidents' => 'group',
        'prepared_with_authorized_incidents' => 'warning',
        'prepared_pending_approval' => 'pending',
        'reopened' => 'pending',
        'ready_to_prepare' => 'group',
        'requires_review' => 'warning',
        'sources_pending' => 'pending',
        'unprepared' => 'pending',
    ];
    $managementStatusText = static fn (mixed $value): string => match ((string) $value) {
        'calculated' => 'Calculado',
        'estimated_provisional' => 'Provisional estimado',
        'pending_source' => 'Fuente pendiente',
        'partial' => 'Parcial',
        'calculated_provisional' => 'Provisional calculado',
        default => 'Revisado',
    };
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
                    <th>Estado económico</th>
                    <th class="num">Importe</th>
                    <th>Preparación / aprobación</th>
                    <th>Responsable</th>
                    <th>Acción</th>
                    <th>Incidencias</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($managementRows as $management)
                    @php
                        $status = data_get($management, 'status.status');
                        $scope = (string) ($management['scope'] ?? '');
                        $exceptional = $management['exceptional'] ?? null;
                        $isExceptional = is_array($exceptional);
                        $exceptionalStatus = (string) data_get($exceptional, 'status', 'unprepared');
                        $isExceptionalPrepared = $isExceptional && $exceptionalStatus !== 'unprepared';
                        $isPrepared = (bool) data_get($management, 'status.is_prepared') || $isExceptionalPrepared;
                        $readiness = $management['readiness'] ?? null;
                        $isActiveScope = ($management['scope'] ?? null) === ($closureScope ?? null);
                        $customRangeBlocksPrepare = $isActiveScope
                            && ($management['scope'] ?? null) === 'call_center'
                            && ($hasCustomCallCenterFilters ?? false);
                        $formulaCompatible = ($management['formula_compatible'] ?? true) === true;
                        $candidateReady = ($management['candidate_ready'] ?? true) === true;
                        $canApproveRow = ($management['can_approve'] ?? false) === true;
                        $approvalMetadataVisible = ($canSeeClosureApprovalMetadata ?? false) || $canApproveRow;
                        $effectiveStatusCode = (string) ($management['effective_status_code'] ?? 'unprepared');
                        $displayStatus = (string) ($management['effective_status_label'] ?? 'Sin preparar');
                        $statusVariant = $managementStateClasses[$effectiveStatusCode] ?? 'pending';
                        $incidentSummary = $management['incident_summary'] ?? [];
                        $preparedBy = data_get($exceptional, 'closure.prepared_by.name')
                            ?? data_get($management, 'status.prepared_by.name')
                            ?? data_get($management, 'status.approved_by.name')
                            ?? '—';
                        $preparedAt = data_get($exceptional, 'closure.prepared_at')
                            ?? data_get($management, 'status.prepared_at')
                            ?? data_get($management, 'status.approved_at');
                        $detailId = 'commission-management-detail-'.$scope;
                    @endphp
                    <tr>
                        <td>
                            <strong>{{ $management['label'] }}</strong>
                            @foreach (($management['alerts'] ?? []) as $alert)
                                <div class="small commission-source-warning">{{ $alert }}</div>
                            @endforeach
                        </td>
                        <td>
                            @if ($isExceptionalPrepared)
                                <span class="type-pill group">Snapshot congelado</span>
                                <div class="small">Evidencia capturada en la preparación extraordinaria.</div>
                            @elseif ($isExceptional)
                                @if (($exceptional['blocking'] ?? []) !== [])
                                    <span class="type-pill pending">Revisión excepcional</span>
                                    @foreach ($exceptional['blocking'] as $blocking)
                                        <div class="small commission-source-error">{{ $blocking }}</div>
                                    @endforeach
                                @elseif (count(data_get($exceptional, 'accepted_amounts.rows', [])) > 0)
                                    <span class="type-pill warning">Propuesta excepcional</span>
                                    <div class="small">Importes operativos identificados; falta la autorización y el snapshot.</div>
                                @else
                                    <span class="small">La evidencia extraordinaria se mostrará al abrir el bloque de Delegaciones.</span>
                                @endif
                            @elseif ($readiness !== null)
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
                                <span class="small">Snapshot congelado; fotografía preparada y fuentes congeladas.</span>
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
                        <td>{{ $approvalMetadataVisible && $preparedAt ? \Carbon\CarbonImmutable::parse($preparedAt)->format('d/m/Y H:i') : '—' }}</td>
                        <td>{{ $approvalMetadataVisible ? $preparedBy : '—' }}</td>
                        <td>
                            @if ($isExceptional)
                                @if ($exceptionalStatus === 'unprepared' && ($exceptional['can_prepare'] ?? false))
                                    <details class="commission-exception-actions">
                                        <summary>Preparar excepcionalmente</summary>
                                        <form method="POST" action="{{ route('reports.commercial-commissions.closure.prepare-exceptional-delegations') }}" class="commission-exception-form">
                                            @csrf
                                            <input type="hidden" name="month" value="{{ $management['month'] }}">
                                            <input type="hidden" name="dataset_fingerprint" value="{{ $management['dataset_fingerprint'] ?? data_get($exceptional, 'dataset_fingerprint', '') }}">
                                            <div class="small">La confirmación queda vinculada a la huella del dataset mostrado; si cambia algún importe, identidad, objetivo, componente o incidencia deberá revisarse de nuevo.</div>
                                            <label>Justificación de autorización<textarea name="authorization_reason" minlength="10" maxlength="2000" required></textarea></label>
                                            <label>Referencia de autorización<input name="authorization_reference" maxlength="255" required></label>
                                            <label><input type="checkbox" name="accept_provisional_amounts" value="1" required> Acepto los importes operativos provisionales propuestos.</label>
                                            <label><input type="checkbox" name="accept_castellon" value="1" required> Confirmo expresamente el importe propuesto para Castellón.</label>
                                            <button class="main-tab active" type="submit">Preparar</button>
                                        </form>
                                    </details>
                                @elseif ($exceptionalStatus === 'unprepared' && ($exceptional['blocking'] ?? []) !== [])
                                    <span class="small commission-source-warning">Preparación excepcional bloqueada hasta resolver las incidencias indicadas.</span>
                                @elseif ($exceptionalStatus === 'unprepared')
                                    <span class="small">Selecciona Delegaciones para verificar la evidencia antes de preparar.</span>
                                @elseif ($exceptionalStatus === 'pending_approval' && ($exceptional['can_approve'] ?? false))
                                    <details class="commission-exception-actions">
                                        <summary>Aprobar excepcionalmente</summary>
                                        <form method="POST" action="{{ route('reports.commercial-commissions.closure.approve-exceptional-delegations') }}" class="commission-exception-form">
                                            @csrf
                                            <input type="hidden" name="month" value="{{ $management['month'] }}">
                                            <label>Motivo de aprobación<textarea name="approval_reason" minlength="10" maxlength="2000" required></textarea></label>
                                            <label>Referencia de aprobación<input name="approval_reference" maxlength="255" required></label>
                                            <label><input type="checkbox" name="accept_provisional_amounts" value="1" required> Confirmo los importes operativos provisionales congelados.</label>
                                            <label><input type="checkbox" name="accept_castellon" value="1" required> Confirmo el importe extraordinario congelado de Castellón.</label>
                                            <button class="main-tab active" type="submit">Aprobar</button>
                                        </form>
                                    </details>
                                @elseif ($exceptionalStatus === 'pending_approval')
                                    <span class="small">Preparado excepcionalmente; pendiente de aprobación explícita.</span>
                                @elseif ($exceptionalStatus === 'definitive')
                                    <span class="small">Aprobación extraordinaria definitiva.</span>
                                @endif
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
                            @elseif (($canPrepareEconomicClosures ?? false) && $isActiveScope && ($management['historical_authorization_available'] ?? false))
                                <details class="commission-exception-actions">
                                    <summary>Preparar excepcionalmente · autorizar incidencia histórica</summary>
                                    <form method="POST" action="{{ route('reports.commercial-commissions.closure.prepare') }}" class="commission-exception-form">
                                        @csrf
                                        <input type="hidden" name="month" value="{{ $approvalMonth }}"><input type="hidden" name="closure_scope" value="{{ $management['scope'] }}"><input type="hidden" name="dataset_fingerprint" value="{{ $management['dataset_fingerprint'] ?? '' }}">
                                        <label>Motivo de autorización<textarea name="authorization_reason" minlength="10" maxlength="2000" required></textarea></label>
                                        <label>Referencia de autorización<input name="authorization_reference" maxlength="255" required></label>
                                        <label><input type="checkbox" name="accept_historical_incidents" value="1" required> Confirmo que la autorización se limita a estas incidencias históricas.</label>
                                        <button class="main-tab active" type="submit">Preparar con incidencia autorizada</button>
                                    </form>
                                </details>
                            @elseif (($canPrepareEconomicClosures ?? false) && $readiness !== null && ($readiness['ready'] ?? false) && ($status !== 'pending_approval' || ! $isPrepared || ! $formulaCompatible))
                                <form method="POST" action="{{ route('reports.commercial-commissions.closure.prepare') }}">@csrf<input type="hidden" name="month" value="{{ $approvalMonth }}"><input type="hidden" name="closure_scope" value="{{ $management['scope'] }}"><button type="submit" class="main-tab active">{{ $isPrepared ? 'Preparar de nuevo' : 'Preparar' }} {{ $management['label'] }}</button></form>
                            @elseif ($readiness !== null)
                                <span class="small">{{ $readiness['presentation_status_label'] ?? 'Fuentes pendientes' }}</span>
                            @else
                                <span class="small">Pendiente de verificación</span>
                            @endif

                            @if (! $isExceptional && $isPrepared && in_array($status, ['pending_approval', 'definitive'], true) && ($canReopenEconomicClosures ?? false))
                                <details class="commission-exception-actions">
                                    <summary>{{ $status === 'pending_approval' ? 'Reabrir preparación' : 'Reabrir' }}</summary>
                                    <form method="POST" action="{{ route('reports.commercial-commissions.closure.reopen') }}" class="commission-exception-form">@csrf<input type="hidden" name="month" value="{{ $management['month'] }}"><input type="hidden" name="closure_scope" value="{{ $management['scope'] }}"><label>Motivo de reapertura<input name="reason" minlength="10" required></label><button class="filter-reset" type="submit">Confirmar reapertura</button></form>
                                </details>
                            @endif
                        </td>
                        <td>
                            @php
                                $incidentCount = (int) data_get($incidentSummary, 'count', 0);
                                $affectedCount = (int) data_get($incidentSummary, 'affected_delegations', 0);
                                $historicalAuthorization = $management['historical_authorization'] ?? null;
                                $exceptionalIncidents = data_get($exceptional, 'original_incidents', []);
                                $exceptionalRows = data_get($exceptional, 'accepted_amounts.rows', []);
                            @endphp
                            @if ($incidentCount > 0 || is_array($historicalAuthorization))
                                <span class="small commission-source-warning">{{ $incidentCount }} incidencia(s){{ $affectedCount > 0 ? ' · ' . $affectedCount . ' bloque(s) afectado(s)' : '' }}.</span>
                                @if (is_array($historicalAuthorization))
                                    <div class="small">Incidencias históricas autorizadas; no se ha relajado la integridad económica.</div>
                                @endif
                                @if ($exceptionalIncidents !== [] || $exceptionalRows !== [])
                                    <details class="commission-exception-actions">
                                        <summary>Ver evidencia y desglose</summary>
                                        @foreach ($exceptionalIncidents as $incident)
                                            <div class="small commission-source-warning">{{ $incident['delegation'] ?? '' }}{{ ! empty($incident['delegation']) ? ' · ' : '' }}{{ $incident['type'] ?? 'Incidencia' }}: {{ $incident['message'] ?? '—' }}</div>
                                        @endforeach
                                        @if ($exceptionalRows !== [])
                                            <div class="small">Importes aceptados en el snapshot:</div>
                                            @foreach ($exceptionalRows as $acceptedRow)
                                                <div class="small">{{ $acceptedRow['delegation'] ?? $acceptedRow['store_key'] ?? '—' }} · {{ is_numeric($acceptedRow['visible_amount'] ?? null) ? number_format((float) $acceptedRow['visible_amount'], 2, ',', '.') . ' EUR' : 'Pendiente' }} · {{ $acceptedRow['source_field'] ?? '—' }}</div>
                                            @endforeach
                                        @endif
                                    </details>
                                @endif
                            @elseif ($isExceptional)
                                <span class="small">Sin incidencias registradas en la evidencia disponible.</span>
                            @else
                                <span class="small">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

@php
    $economicAdjustments = $recentCommercialCommissionAdjustments ?? collect();
    $adjustmentStatusText = static fn (mixed $value): string => match ((string) $value) {
        'pending' => 'Pendiente de autorización',
        'authorized' => 'Autorizada · pendiente de aplicación externa',
        'applied' => 'Aplicada · confirmación externa registrada',
        default => 'Revisión requerida',
    };
@endphp

@if (($canManageEconomicClosures ?? false) && $economicAdjustments->isNotEmpty())
    <section class="card panel commission-closure-panel" aria-labelledby="commission-adjustments-title">
        <div class="panel-title">
            <div>
                <h2 id="commission-adjustments-title">Regularizaciones económicas</h2>
                <div class="small">Este circuito registra una diferencia auditada, su autorización y la confirmación externa. No ejecuta pagos desde la aplicación ni modifica snapshots.</div>
            </div>
        </div>
        <div class="table-shell commission-closure-table-shell">
            <table class="commission-closure-table">
                <thead>
                <tr>
                    <th>Operación</th>
                    <th>Devengo / aplicación</th>
                    <th class="num">Diferencia</th>
                    <th>Estado</th>
                    <th>Acción</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($economicAdjustments as $adjustment)
                    <tr>
                        <td>
                            <strong>{{ $adjustment->operation_id }}</strong>
                            <div class="small">{{ data_get($adjustment->source_context, 'concept', 'Regularización auditada') }}</div>
                        </td>
                        <td>{{ $adjustment->original_month }} → {{ $adjustment->application_month }}</td>
                        <td class="num">{{ number_format((float) $adjustment->amount, 2, ',', '.') }} EUR</td>
                        <td><span class="type-pill {{ $adjustment->status === 'applied' ? 'group' : ($adjustment->status === 'authorized' ? 'warning' : 'pending') }}">{{ $adjustmentStatusText($adjustment->status) }}</span></td>
                        <td>
                            @if ($adjustment->status === 'pending')
                                <details class="commission-exception-actions">
                                    <summary>Autorizar regularización</summary>
                                    <form method="POST" action="{{ route('reports.commercial-commissions.adjustments.authorize', $adjustment) }}" class="commission-exception-form">
                                        @csrf
                                        <label>Motivo de autorización<textarea name="authorization_reason" minlength="10" maxlength="2000" required></textarea></label>
                                        <label>Referencia de autorización<input name="authorization_reference" maxlength="255" required></label>
                                        <button class="main-tab active" type="submit">Autorizar</button>
                                    </form>
                                </details>
                            @elseif ($adjustment->status === 'authorized' && ($canPrepareEconomicClosures ?? false))
                                <details class="commission-exception-actions">
                                    <summary>Confirmar aplicación externa</summary>
                                    <form method="POST" action="{{ route('reports.commercial-commissions.adjustments.apply', $adjustment) }}" class="commission-exception-form">
                                        @csrf
                                        <div class="small">Registra la referencia de nómina o procedimiento externo. La aplicación no realiza pagos.</div>
                                        <label>Referencia de aplicación externa<input name="application_reference" maxlength="255" required></label>
                                        <button class="main-tab active" type="submit">Registrar confirmación</button>
                                    </form>
                                </details>
                            @else
                                <span class="small">Consulta y trazabilidad conservadas.</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
