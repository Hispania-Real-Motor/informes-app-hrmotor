<x-reports.app-shell title="Coeficientes de comisiones" current-admin-page="commission-settings" body-class="campaigns-report report-users-page">
    <x-slot:head>
    @vite(['resources/css/reports/leads-dashboard.css'])
    </x-slot:head>
@php
    $selectedMonthKey = $selectedMonth->format('Y-m');
    $openMonthKey = $openMonth->format('Y-m');
    $financingLabels = [
        'Tramo 1 (> 50000)',
        'Tramo 2 (>= 30001)',
        'Tramo 3 (>= 25001)',
        'Tramo 4 (>= 17001)',
        'Tramo 5 (>= 12001)',
        'Tramo 6 (>= 8001)',
        'Tramo 7 (>= 5001)',
        'Tramo 8 (>= 1)',
    ];
    $guaranteeLabels = [
        'Tramo 1 (> 20400)',
        'Tramo 2 (>= 14401)',
        'Tramo 3 (>= 9601)',
        'Tramo 4 (>= 5401)',
        'Tramo 5 (>= 3501)',
        'Tramo 6 (>= 1)',
    ];
    $canEditOrganizationObjectives = ($canEditOrganization ?? false)
        && ($canEditOrganizationObjectives ?? true);
@endphp
<div class="wrap">
    <main>
        <section class="header">
            <div>
                <div class="eyebrow">Administracion</div>
                <h1>Coeficientes de comisiones</h1>
                <p class="sub">Solo el rol administrador puede editar coeficientes. El mes en curso permanece abierto y cualquier mes cerrado puede abrirse temporalmente para revision.</p>
            </div>
            <div class="filter-actions">
                <a class="main-tab" href="{{ route('reports.commission-settings.contact-center-roster.index') }}">Roster Contact Center</a>
            </div>
        </section>

        @if (session('status'))
            <div class="notice notice-success">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="notice">{{ $errors->first() }}</div>
        @endif

        <section class="filters card commission-settings-filter">
            <form method="GET" class="commission-settings-month-form">
                <div class="filter-group">
                    <label for="month">Mes a revisar</label>
                    <input type="month" id="month" name="month" value="{{ $selectedMonthKey }}">
                </div>
                <div class="filter-group">
                    <label>Mes abierto</label>
                    <input type="text" value="{{ $openMonthKey }}" disabled>
                </div>
                <div class="filter-group">
                    <label>Estado</label>
                    <input type="text" value="{{ $isEditableMonth ? 'Editable' : 'Cerrado' }}" disabled>
                </div>
                <div class="filter-actions commission-filter-actions">
                    <button type="submit" class="main-tab">Cargar configuracion</button>
                </div>
            </form>
            @if (! $isEditableMonth)
                <div class="commission-settings-status-block">
                    <div class="notice commission-settings-inline-notice">
                        El mes {{ $selectedMonthKey }} esta cerrado. Puedes revisar su configuracion historica y, si lo necesitas, abrirlo temporalmente para editarlo.
                    </div>

                    @if ($canTemporarilyUnlockMonth)
                        <div class="commission-settings-inline-unlock">
                            <div class="small">
                                {{ $isTemporarilyUnlocked
                                    ? 'Este mes esta abierto temporalmente para esta sesion. Guarda los cambios para que vuelva a cerrarse.'
                                    : 'Puedes abrir temporalmente cualquier mes cerrado para verificar calculos. Al guardar se volvera a cerrar automaticamente.' }}
                            </div>

                            @if (! $isTemporarilyUnlocked)
                                <form method="POST" action="{{ route('reports.commission-settings.unlock') }}">
                                    @csrf
                                    <input type="hidden" name="month" value="{{ $selectedMonthKey }}">
                                    <button type="submit" class="main-tab active">Abrir mes temporalmente</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </section>

        <form method="POST" action="{{ route('reports.commission-settings.update') }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="month" value="{{ $selectedMonthKey }}">
            <section class="card panel">
                <div class="panel-title compact">
                    <div>
                        <h3>Objetivo general de compañía</h3>
                        <div class="small">Se utiliza en la comisión de Responsable Contact Center y en el bonus de compañía de sus agentes; vacío significa pendiente de configurar.</div>
                    </div>
                </div>
                <div class="filter-group">
                    <label for="company_delivery_target">Objetivo entregas compañía</label>
                    <input id="company_delivery_target" name="company_delivery_target" type="number" step="1" min="1" value="{{ old('company_delivery_target', $settings['company_delivery_target'] ?? '') }}" @disabled(! $isEditableMonth)>
                </div>
            </section>

            <section class="card panel">
                <div class="panel-title">
                    <div>
                        <h2>Ventas, compras, stock y bonus</h2>
                        <div class="small">Importes directos y reglas base del mes seleccionado.</div>
                    </div>
                </div>

                <div class="report-user-form-grid">
                    <div class="filter-group">
                        <label for="sales_solo_delivery_amount">Entrega normal</label>
                        <input id="sales_solo_delivery_amount" name="sales[solo_delivery_amount]" type="number" step="0.01" min="0" value="{{ old('sales.solo_delivery_amount', $settings['sales']['solo_delivery_amount']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="sales_shared_owner_delivery_amount">Entrega compartida owner</label>
                        <input id="sales_shared_owner_delivery_amount" name="sales[shared_owner_delivery_amount]" type="number" step="0.01" min="0" value="{{ old('sales.shared_owner_delivery_amount', $settings['sales']['shared_owner_delivery_amount']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="sales_shared_secondary_delivery_amount">Entrega compartida secundario</label>
                        <input id="sales_shared_secondary_delivery_amount" name="sales[shared_secondary_delivery_amount]" type="number" step="0.01" min="0" value="{{ old('sales.shared_secondary_delivery_amount', $settings['sales']['shared_secondary_delivery_amount']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="purchases_commission_percent">Comision compra</label>
                        <input id="purchases_commission_percent" name="purchases[commission_percent]" type="number" step="0.0001" min="0" max="1" value="{{ old('purchases.commission_percent', $settings['purchases']['commission_percent']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="stock_days_threshold">Stock dias minimo</label>
                        <input id="stock_days_threshold" name="stock[days_threshold]" type="number" step="1" min="0" value="{{ old('stock.days_threshold', $settings['stock']['days_threshold']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="stock_amount">Stock importe</label>
                        <input id="stock_amount" name="stock[amount]" type="number" step="0.01" min="0" value="{{ old('stock.amount', $settings['stock']['amount']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="bonus_start_after_delivery">Bonus desde entrega</label>
                        <input id="bonus_start_after_delivery" name="bonus[start_after_delivery]" type="number" step="1" min="0" value="{{ old('bonus.start_after_delivery', $settings['bonus']['start_after_delivery']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="bonus_amount_per_delivery">Bonus por entrega extra</label>
                        <input id="bonus_amount_per_delivery" name="bonus[amount_per_delivery]" type="number" step="0.01" min="0" value="{{ old('bonus.amount_per_delivery', $settings['bonus']['amount_per_delivery']) }}" @disabled(! $isEditableMonth)>
                    </div>
                </div>
            </section>

            <section class="card panel">
                <div class="panel-title">
                    <div>
                        <h2>Tramos y penalizaciones</h2>
                        <div class="small">Los tramos solo aplican a perfiles que no tengan 100% fijo por regla de negocio.</div>
                    </div>
                </div>

                <div class="report-user-form-grid">
                    <div class="filter-group">
                        <label for="delivery_brackets_0_max">Tramo 1 max entregas</label>
                        <input id="delivery_brackets_0_max" name="delivery_brackets[0][max_deliveries]" type="number" step="1" min="0" value="{{ old('delivery_brackets.0.max_deliveries', $settings['delivery_brackets'][0]['max_deliveries']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="delivery_brackets_0_percent">Tramo 1 porcentaje</label>
                        <input id="delivery_brackets_0_percent" name="delivery_brackets[0][percent]" type="number" step="0.0001" min="0" max="1" value="{{ old('delivery_brackets.0.percent', $settings['delivery_brackets'][0]['percent']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="delivery_brackets_1_max">Tramo 2 max entregas</label>
                        <input id="delivery_brackets_1_max" name="delivery_brackets[1][max_deliveries]" type="number" step="1" min="0" value="{{ old('delivery_brackets.1.max_deliveries', $settings['delivery_brackets'][1]['max_deliveries']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="delivery_brackets_1_percent">Tramo 2 porcentaje</label>
                        <input id="delivery_brackets_1_percent" name="delivery_brackets[1][percent]" type="number" step="0.0001" min="0" max="1" value="{{ old('delivery_brackets.1.percent', $settings['delivery_brackets'][1]['percent']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="delivery_brackets_2_percent">Tramo 3 porcentaje</label>
                        <input id="delivery_brackets_2_percent" name="delivery_brackets[2][percent]" type="number" step="0.0001" min="0" max="1" value="{{ old('delivery_brackets.2.percent', $settings['delivery_brackets'][2]['percent']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="penalties_guarantee_total_threshold">Garantias minimo sin penalizar</label>
                        <input id="penalties_guarantee_total_threshold" name="penalties[guarantee_total_threshold]" type="number" step="0.01" min="0" value="{{ old('penalties.guarantee_total_threshold', $settings['penalties']['guarantee_total_threshold']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="penalties_guarantee_percent">Penalizacion garantias</label>
                        <input id="penalties_guarantee_percent" name="penalties[guarantee_percent]" type="number" step="0.0001" min="0" max="1" value="{{ old('penalties.guarantee_percent', $settings['penalties']['guarantee_percent']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="penalties_reviews_low_threshold">Resenas tramo 1 hasta</label>
                        <input id="penalties_reviews_low_threshold" name="penalties[reviews_low_threshold]" type="number" step="0.01" min="0" max="100" value="{{ old('penalties.reviews_low_threshold', $settings['penalties']['reviews_low_threshold']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="penalties_reviews_low_percent">Penalizacion resenas tramo 1</label>
                        <input id="penalties_reviews_low_percent" name="penalties[reviews_low_percent]" type="number" step="0.0001" min="0" max="1" value="{{ old('penalties.reviews_low_percent', $settings['penalties']['reviews_low_percent']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="penalties_reviews_mid_threshold">Resenas tramo 2 hasta</label>
                        <input id="penalties_reviews_mid_threshold" name="penalties[reviews_mid_threshold]" type="number" step="0.01" min="0" max="100" value="{{ old('penalties.reviews_mid_threshold', $settings['penalties']['reviews_mid_threshold']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="penalties_reviews_mid_percent">Penalizacion resenas tramo 2</label>
                        <input id="penalties_reviews_mid_percent" name="penalties[reviews_mid_percent]" type="number" step="0.0001" min="0" max="1" value="{{ old('penalties.reviews_mid_percent', $settings['penalties']['reviews_mid_percent']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="penalties_financing_percentage_threshold">Financiacion minima</label>
                        <input id="penalties_financing_percentage_threshold" name="penalties[financing_percentage_threshold]" type="number" step="0.01" min="0" max="100" value="{{ old('penalties.financing_percentage_threshold', $settings['penalties']['financing_percentage_threshold']) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="penalties_financing_percent">Penalizacion financiacion</label>
                        <input id="penalties_financing_percent" name="penalties[financing_percent]" type="number" step="0.0001" min="0" max="1" value="{{ old('penalties.financing_percent', $settings['penalties']['financing_percent']) }}" @disabled(! $isEditableMonth)>
                    </div>
                </div>
            </section>
            <section class="card panel">
                <div class="panel-title">
                    <div>
                        <h2>Producto financiacion</h2>
                        <div class="small">Cada fila representa el importe minimo del tramo y su porcentaje aplicado.</div>
                    </div>
                </div>
                <div class="report-settings-brackets-grid">
                    @foreach ($settings['financing_product_brackets'] as $index => $bracket)
                        <article class="card report-access-card">
                            <strong>{{ $financingLabels[$index] ?? 'Tramo '.($index + 1) }}</strong>
                            <div class="filter-group">
                                <label for="financing_product_brackets_{{ $index }}_min">Importe minimo</label>
                                <input id="financing_product_brackets_{{ $index }}_min" name="financing_product_brackets[{{ $index }}][min_amount]" type="number" step="0.01" min="0" value="{{ old("financing_product_brackets.$index.min_amount", $bracket['min_amount']) }}" @disabled(! $isEditableMonth)>
                            </div>
                            <div class="filter-group">
                                <label for="financing_product_brackets_{{ $index }}_percent">Porcentaje</label>
                                <input id="financing_product_brackets_{{ $index }}_percent" name="financing_product_brackets[{{ $index }}][percent]" type="number" step="0.0001" min="0" max="1" value="{{ old("financing_product_brackets.$index.percent", $bracket['percent']) }}" @disabled(! $isEditableMonth)>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

            <section class="card panel">
                <div class="panel-title">
                    <div>
                        <h2>Producto garantias</h2>
                        <div class="small">Cada fila representa el importe minimo del tramo y su porcentaje aplicado.</div>
                    </div>
                </div>
                <div class="report-settings-brackets-grid">
                    @foreach ($settings['guarantee_product_brackets'] as $index => $bracket)
                        <article class="card report-access-card">
                            <strong>{{ $guaranteeLabels[$index] ?? 'Tramo '.($index + 1) }}</strong>
                            <div class="filter-group">
                                <label for="guarantee_product_brackets_{{ $index }}_min">Importe minimo</label>
                                <input id="guarantee_product_brackets_{{ $index }}_min" name="guarantee_product_brackets[{{ $index }}][min_amount]" type="number" step="0.01" min="0" value="{{ old("guarantee_product_brackets.$index.min_amount", $bracket['min_amount']) }}" @disabled(! $isEditableMonth)>
                            </div>
                            <div class="filter-group">
                                <label for="guarantee_product_brackets_{{ $index }}_percent">Porcentaje</label>
                                <input id="guarantee_product_brackets_{{ $index }}_percent" name="guarantee_product_brackets[{{ $index }}][percent]" type="number" step="0.0001" min="0" max="1" value="{{ old("guarantee_product_brackets.$index.percent", $bracket['percent']) }}" @disabled(! $isEditableMonth)>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

            <section class="card panel commission-organization-panel">
                <div class="panel-title">
                    <div>
                        <h2>Organización y objetivos por delegación</h2>
                        <div class="small">Panel mensual único: cada zona tiene un Area Manager, cada delegación conserva su responsable de tienda y las metas compartidas se editan una sola vez. Las divergencias históricas se muestran, no se sobrescriben automáticamente.</div>
                    </div>
                </div>

                <div class="report-user-form-grid">
                    <div class="filter-group">
                        <label for="area_manager_base_deliveries">Base entregas Area Manager</label>
                        <input id="area_manager_base_deliveries" name="area_manager[kpi_bases][deliveries]" type="number" step="0.01" min="0" value="{{ old('area_manager.kpi_bases.deliveries', $settings['area_manager']['kpi_bases']['deliveries'] ?? 150) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="area_manager_base_benefit">Base beneficio</label>
                        <input id="area_manager_base_benefit" name="area_manager[kpi_bases][benefit]" type="number" step="0.01" min="0" value="{{ old('area_manager.kpi_bases.benefit', $settings['area_manager']['kpi_bases']['benefit'] ?? 150) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="area_manager_base_guarantee">Base garantía premium</label>
                        <input id="area_manager_base_guarantee" name="area_manager[kpi_bases][guarantee]" type="number" step="0.01" min="0" value="{{ old('area_manager.kpi_bases.guarantee', $settings['area_manager']['kpi_bases']['guarantee'] ?? 100) }}" @disabled(! $isEditableMonth)>
                    </div>
                    <div class="filter-group">
                        <label for="area_manager_base_purchases">Base compras</label>
                        <input id="area_manager_base_purchases" name="area_manager[kpi_bases][purchases]" type="number" step="0.01" min="0" value="{{ old('area_manager.kpi_bases.purchases', $settings['area_manager']['kpi_bases']['purchases'] ?? 100) }}" @disabled(! $isEditableMonth)>
                    </div>
                </div>

                <div class="report-settings-brackets-grid">
                    @foreach (($settings['area_manager']['zone_keys'] ?? []) as $index => $zoneKey)
                        <article class="card report-access-card">
                            <strong>Llave zona {{ $index + 1 }}</strong>
                            <div class="filter-group">
                                <label for="area_manager_zone_{{ $index }}_min">Cumplimiento mínimo %</label>
                                <input id="area_manager_zone_{{ $index }}_min" name="area_manager[zone_keys][{{ $index }}][min_percent]" type="number" step="0.01" min="0" value="{{ old("area_manager.zone_keys.$index.min_percent", $zoneKey['min_percent'] ?? 0) }}" @disabled(! $isEditableMonth)>
                            </div>
                            <div class="filter-group">
                                <label for="area_manager_zone_{{ $index }}_multiplier">Multiplicador</label>
                                <input id="area_manager_zone_{{ $index }}_multiplier" name="area_manager[zone_keys][{{ $index }}][multiplier]" type="number" step="0.01" min="0" value="{{ old("area_manager.zone_keys.$index.multiplier", $zoneKey['multiplier'] ?? 0) }}" @disabled(! $isEditableMonth)>
                            </div>
                        </article>
                    @endforeach
                </div>

                @if (($organization['target_reconciliation']['divergent_count'] ?? 0) > 0)
                    <div class="notice">Hay {{ $organization['target_reconciliation']['divergent_count'] }} divergencias históricas entre objetivos. Se conservan para auditoría; solo se sincronizan al guardar el mes editable.</div>
                @endif

                @forelse (($organization['zones'] ?? []) as $zone)
                    <details class="card report-access-card" open>
                        <summary>
                            <strong>{{ $zone['label'] }}</strong>
                            <span class="small">{{ $zone['delegation_count'] }} delegaciones · {{ $zone['assignment_state'] === 'mixed' ? 'asignación mixta' : ($zone['assignment_state'] === 'partial' ? 'asignación parcial' : ($zone['area_manager_label'] ?: 'sin Area Manager')) }}</span>
                        </summary>
                        <div class="filter-group" style="margin-top: .75rem;">
                            <label for="zone_manager_{{ $zone['key'] }}">Area Manager de la zona</label>
                            <select id="zone_manager_{{ $zone['key'] }}" name="organization[zone_managers][{{ $zone['key'] }}]" @disabled(! ($canEditOrganization ?? false))>
                                <option value="">{{ in_array($zone['assignment_state'], ['mixed', 'partial'], true) ? ucfirst($zone['assignment_state']).' — conservar asignaciones' : 'Sin asignar' }}</option>
                                @foreach (($organization['area_manager_definitions'] ?? []) as $manager)
                                    @if (($manager['selectable'] ?? false) || ($manager['key'] ?? '') === ($zone['area_manager_key'] ?? ''))
                                        <option value="{{ $manager['key'] }}" @selected(! in_array($zone['assignment_state'], ['mixed', 'partial'], true) && ($zone['area_manager_key'] ?? '') === $manager['key'])>{{ $manager['label'] }}{{ ! ($manager['active'] ?? true) ? ' (histórico)' : '' }}</option>
                                    @endif
                                @endforeach
                            </select>
                            <div class="small">La selección se aplicará a {{ $zone['delegation_count'] }} delegaciones al confirmar el guardado mensual.</div>
                        </div>

                        <div class="table-responsive">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th>Delegación</th>
                                        <th>Area Manager</th>
                                        <th>Store Manager</th>
                                        <th>{{ ($organization['shared_targets'] ?? false) ? 'Entrega compartida' : 'Meta entregas' }}</th>
                                        <th>Compra compartida</th>
                                        <th>Beneficio</th>
                                        <th>Garantía premium</th>
                                        <th>Origen / estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($zone['delegations'] as $row)
                                        @php
                                            $rowKey = $row['delegation_key'];
                                            $target = $row['target'];
                                            $currentStoreManagerId = $row['store_manager']['salesforce_user_id'] ?? '';
                                            $hasCurrentStoreManagerCandidate = collect($organization['store_manager_candidates'] ?? [])->contains('id', $currentStoreManagerId);
                                        @endphp
                                        <tr>
                                            <td>
                                                <strong>{{ $row['delegation_label'] }}</strong>
                                                <input type="hidden" name="area_manager[assignments][{{ $rowKey }}][label]" value="{{ $row['delegation_label'] }}">
                                                <input type="hidden" name="area_manager[assignments][{{ $rowKey }}][manager_key]" value="{{ $row['area_manager_key'] }}">
                                                <input type="hidden" name="area_manager[assignments][{{ $rowKey }}][active]" value="{{ $row['area_manager_active'] ? 1 : 0 }}">
                                                <input type="hidden" name="area_manager[assignments][{{ $rowKey }}][objectives][deliveries]" value="{{ $row['area_manager_objectives']['deliveries'] ?? '' }}">
                                                <input type="hidden" name="area_manager[assignments][{{ $rowKey }}][objectives][benefit]" value="{{ $row['area_manager_objectives']['benefit'] ?? '' }}">
                                                <input type="hidden" name="area_manager[assignments][{{ $rowKey }}][objectives][guarantee]" value="{{ $row['area_manager_objectives']['guarantee'] ?? '' }}">
                                                <input type="hidden" name="area_manager[assignments][{{ $rowKey }}][objectives][purchases]" value="{{ $row['area_manager_objectives']['purchases'] ?? '' }}">
                                            </td>
                                            <td>
                                                {{ $row['area_manager_label'] ?: 'Sin asignar' }}
                                                <div class="small">{{ $row['assignment_provenance'] }} · {{ $row['area_manager_inclusion_state'] }}</div>
                                            </td>
                                            <td>
                                                <select name="organization[store_manager][{{ $rowKey }}][manager_id]" @disabled(! ($canEditOrganization ?? false))>
                                                    <option value="" selected>Sin cambio{{ $currentStoreManagerId !== '' ? ' (actual: '.($row['store_manager']['name'] ?: $currentStoreManagerId).')' : '' }}</option>
                                                    @if ($currentStoreManagerId !== '' && ! $hasCurrentStoreManagerCandidate)
                                                        <option value="{{ $currentStoreManagerId }}">{{ $row['store_manager']['name'] ?: $currentStoreManagerId }} (actual)</option>
                                                    @endif
                                                    @foreach (($organization['store_manager_candidates'] ?? []) as $candidate)
                                                        <option value="{{ $candidate['id'] }}">{{ $candidate['name'] }} — {{ $candidate['kind'] }}</option>
                                                    @endforeach
                                                </select>
                                                <select name="organization[store_manager][{{ $rowKey }}][mode]" @disabled(! ($canEditOrganization ?? false))>
                                                    <option value="manual">Confirmación manual</option>
                                                    <option value="automatic">Recuperar automático</option>
                                                </select>
                                                <select name="organization[store_manager][{{ $rowKey }}][evidence_type]" @disabled(! ($canEditOrganization ?? false))>
                                                    <option value="month_end">Cierre mensual confirmado</option>
                                                    <option value="provisional_month_end">Cierre provisional (solo noviembre 2026)</option>
                                                </select>
                                                <input name="organization[store_manager][{{ $rowKey }}][reference]" type="text" maxlength="255" placeholder="Referencia / motivo" @disabled(! ($canEditOrganization ?? false))>
                                            </td>
                                            <td>
                                                @if (($organization['shared_targets'] ?? false) && $target !== null)
                                                    @if (($target['target_status'] ?? null) === 'not_applicable')
                                                        <span class="small">No aplicable</span>
                                                    @else
                                                        <input name="organization[targets][{{ $target['store_key'] }}][delivery_target]" type="number" step="1" min="0" value="{{ $target['target_deliveries'] ?? '' }}" @disabled(! $canEditOrganizationObjectives)>
                                                        <label class="small"><input name="organization[target_confirmations][{{ $target['store_key'] }}][delivery_target]" type="checkbox" value="1" @disabled(! $canEditOrganizationObjectives)> Confirmar objetivo común</label>
                                                    @endif
                                                    <div class="small">Store Manager: {{ $target['target_deliveries'] ?? '—' }} · Area Manager: {{ $row['area_manager_objectives']['deliveries'] ?? '—' }} · {{ $row['delivery_reconciliation']['status'] }}</div>
                                                @elseif (($organization['shared_targets'] ?? false) && ! ($organization['store_manager_target_plan'] ?? false))
                                                    <input name="organization[shared_goals][{{ $rowKey }}][delivery_target]" type="number" step="1" min="0" value="{{ $row['area_manager_objectives']['deliveries'] ?? '' }}" @disabled(! $canEditOrganizationObjectives)>
                                                    <label class="small"><input name="organization[target_confirmations][{{ $rowKey }}][delivery_target]" type="checkbox" value="1" @disabled(! $canEditOrganizationObjectives)> Confirmar objetivo común</label>
                                                    <div class="small">Area Manager: {{ $row['area_manager_objectives']['deliveries'] ?? '—' }} · Store Manager: no materializado · {{ $row['delivery_reconciliation']['status'] }}</div>
                                                @elseif (($organization['shared_targets'] ?? false))
                                                    <span class="small">Pendiente de objetivo Store Manager materializado</span>
                                                @elseif (! ($organization['shared_targets'] ?? false))
                                                    <input type="hidden" name="organization[legacy_goals][{{ $rowKey }}][label]" value="{{ $row['delegation_label'] }}">
                                                    <input name="organization[legacy_goals][{{ $rowKey }}][target_deliveries]" type="number" step="1" min="0" value="{{ $row['legacy_delivery_target'] ?? '' }}" @disabled(! ($canEditOrganization ?? false))>
                                                    <div class="small">{{ $row['legacy_goal_exists'] ? 'Fuente legacy' : 'missing — configurar explícitamente' }}</div>
                                                @else
                                                    <span class="small">Pendiente de objetivo</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if (($organization['shared_targets'] ?? false) && $target !== null)
                                                    @if (($target['target_status'] ?? null) === 'not_applicable')
                                                        <span class="small">No aplicable</span>
                                                    @else
                                                        <input name="organization[targets][{{ $target['store_key'] }}][purchase_target]" type="number" step="1" min="0" value="{{ $target['target_purchases'] ?? '' }}" @disabled(! $canEditOrganizationObjectives)>
                                                        <label class="small"><input name="organization[target_confirmations][{{ $target['store_key'] }}][purchase_target]" type="checkbox" value="1" @disabled(! $canEditOrganizationObjectives)> Confirmar objetivo común</label>
                                                    @endif
                                                    <div class="small">Store Manager: {{ $target['target_purchases'] ?? '—' }} · Area Manager: {{ $row['area_manager_objectives']['purchases'] ?? '—' }} · {{ $row['purchase_reconciliation']['status'] }}</div>
                                                @elseif (($organization['shared_targets'] ?? false) && ! ($organization['store_manager_target_plan'] ?? false))
                                                    <input name="organization[shared_goals][{{ $rowKey }}][purchase_target]" type="number" step="1" min="0" value="{{ $row['area_manager_objectives']['purchases'] ?? '' }}" @disabled(! $canEditOrganizationObjectives)>
                                                    <label class="small"><input name="organization[target_confirmations][{{ $rowKey }}][purchase_target]" type="checkbox" value="1" @disabled(! $canEditOrganizationObjectives)> Confirmar objetivo común</label>
                                                    <div class="small">Area Manager: {{ $row['area_manager_objectives']['purchases'] ?? '—' }} · Store Manager: no materializado · {{ $row['purchase_reconciliation']['status'] }}</div>
                                                @elseif (($organization['shared_targets'] ?? false))
                                                    <span class="small">Pendiente de objetivo Store Manager materializado</span>
                                                @elseif ($target !== null)
                                                    <input name="organization[targets][{{ $target['store_key'] }}][purchase_target]" type="number" step="1" min="0" value="{{ $target['target_purchases'] ?? '' }}" @disabled(! $canEditOrganizationObjectives)>
                                                    <label class="small"><input name="organization[target_confirmations][{{ $target['store_key'] }}][purchase_target]" type="checkbox" value="1" @disabled(! $canEditOrganizationObjectives)> Confirmar objetivo común</label>
                                                    <div class="small">Store Manager: {{ $target['target_purchases'] ?? '—' }} · {{ $row['purchase_reconciliation']['status'] }}</div>
                                                @else
                                                    <span class="small">Pendiente de objetivo</span>
                                                @endif
                                            </td>
                                            <td><input name="organization[benefit_targets][{{ $rowKey }}]" type="number" step="0.01" min="0" value="{{ $row['benefit_target'] ?? '' }}" @disabled(! ($canEditOrganization ?? false))></td>
                                            <td><input name="organization[guarantee_targets][{{ $rowKey }}]" type="number" step="0.01" min="0" value="{{ $row['premium_guarantee_target'] ?? '' }}" @disabled(! ($canEditOrganization ?? false))></td>
                                            <td>
                                                {{ $target['origin_label'] ?? 'Sin objetivo materializado' }}
                                                <div class="small">{{ $row['store_manager']['status'] }}{{ $row['store_manager']['provisional'] ? ' · provisional' : '' }}</div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @empty
                    <div class="notice">No hay delegaciones materializadas para organizar en el mes seleccionado.</div>
                @endforelse

                <label class="switch-option" style="margin-top: 1rem;">
                    <input type="checkbox" name="organization[confirm_zone_managers]" value="1" @disabled(! ($canEditOrganization ?? false))>
                    <span>Confirmo las reasignaciones mensuales de zona mostradas arriba.</span>
                </label>

                @if (($canEditOrganization ?? false) && ($organization['store_manager_target_plan'] ?? false))
                    <details class="card report-access-card" style="margin-top: 1rem;">
                        <summary><strong>Alta administrativa de una tienda física</strong></summary>
                        <div class="small" style="margin-top: .75rem;">Solo se incorporará cuando se indiquen expresamente zona, identidad física y ambos objetivos. No se asignan valores por defecto.</div>
                        <div class="report-user-form-grid" style="margin-top: .75rem;">
                            <label>
                                Nombre de la tienda
                                <input name="organization[new_targets][0][store_name]" type="text" maxlength="120" value="{{ old('organization.new_targets.0.store_name') }}">
                            </label>
                            <label>
                                Zona
                                <select name="organization[new_targets][0][zone]">
                                    <option value="">Seleccionar…</option>
                                    @foreach (['Levante', 'Norte', 'Cataluña', 'Sur', 'Madrid'] as $zone)
                                        <option value="{{ $zone }}" @selected(old('organization.new_targets.0.zone') === $zone)>{{ $zone }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>
                                Objetivo entregas
                                <input name="organization[new_targets][0][delivery_target]" type="number" step="1" min="0" value="{{ old('organization.new_targets.0.delivery_target') }}">
                            </label>
                            <label>
                                Objetivo compras
                                <input name="organization[new_targets][0][purchase_target]" type="number" step="1" min="0" value="{{ old('organization.new_targets.0.purchase_target') }}">
                            </label>
                        </div>
                    </details>
                @endif

                @if (($canEditOrganization ?? false))
                    <div class="report-user-form-actions">
                        <button type="submit" class="main-tab active" name="organization_update" value="1" formaction="{{ route('reports.commission-settings.organization.update') }}">Guardar organización y objetivos</button>
                    </div>
                @endif
            </section>

            <section class="card panel">
                <div class="panel-title">
                    <div>
                        <h2>Financieros</h2>
                        <div class="small">Tramos configurables por periodo para % financiado, rentabilidad y % garantias premium.</div>
                    </div>
                </div>

                <div class="report-settings-brackets-grid">
                    <article class="card report-access-card">
                        <strong>% financiado</strong>
                        <div class="small">Se aplica sobre la comision neta = Comision financiera - Descuento financiero.</div>
                        @foreach (($settings['financials']['financed_percentage_brackets'] ?? []) as $index => $bracket)
                            <div class="filter-group">
                                <label for="financials_financed_{{ $index }}_min">Min % tramo {{ $index + 1 }}</label>
                                <input id="financials_financed_{{ $index }}_min" name="financials[financed_percentage_brackets][{{ $index }}][min_percent]" type="number" step="0.0001" min="0" value="{{ old("financials.financed_percentage_brackets.$index.min_percent", $bracket['min_percent'] ?? 0) }}" @disabled(! $isEditableMonth)>
                            </div>
                            <div class="filter-group">
                                <label for="financials_financed_{{ $index }}_incentive">Incentivo tramo {{ $index + 1 }}</label>
                                <input id="financials_financed_{{ $index }}_incentive" name="financials[financed_percentage_brackets][{{ $index }}][incentive]" type="number" step="0.0001" min="0" max="1" value="{{ old("financials.financed_percentage_brackets.$index.incentive", $bracket['incentive'] ?? 0) }}" @disabled(! $isEditableMonth)>
                            </div>
                        @endforeach
                    </article>

                    <article class="card report-access-card">
                        <strong>Rentabilidad</strong>
                        <div class="small">Solo cuentan operaciones con tipo de interes informado y distinto de los excluidos.</div>
                        @foreach (($settings['financials']['profitability_brackets'] ?? []) as $index => $bracket)
                            <div class="filter-group">
                                <label for="financials_profitability_{{ $index }}_min">Min % tramo {{ $index + 1 }}</label>
                                <input id="financials_profitability_{{ $index }}_min" name="financials[profitability_brackets][{{ $index }}][min_percent]" type="number" step="0.0001" min="0" value="{{ old("financials.profitability_brackets.$index.min_percent", $bracket['min_percent'] ?? 0) }}" @disabled(! $isEditableMonth)>
                            </div>
                            <div class="filter-group">
                                <label for="financials_profitability_{{ $index }}_incentive">Incentivo tramo {{ $index + 1 }}</label>
                                <input id="financials_profitability_{{ $index }}_incentive" name="financials[profitability_brackets][{{ $index }}][incentive]" type="number" step="0.0001" min="0" max="1" value="{{ old("financials.profitability_brackets.$index.incentive", $bracket['incentive'] ?? 0) }}" @disabled(! $isEditableMonth)>
                            </div>
                        @endforeach
                    </article>

                    <article class="card report-access-card">
                        <strong>% garantias premium</strong>
                        <div class="small">Se aplica sobre la suma de `Garant_a_Total__c` de la zona.</div>
                        @foreach (($settings['financials']['guarantee_percentage_brackets'] ?? []) as $index => $bracket)
                            <div class="filter-group">
                                <label for="financials_guarantee_{{ $index }}_min">Min % tramo {{ $index + 1 }}</label>
                                <input id="financials_guarantee_{{ $index }}_min" name="financials[guarantee_percentage_brackets][{{ $index }}][min_percent]" type="number" step="0.0001" min="0" value="{{ old("financials.guarantee_percentage_brackets.$index.min_percent", $bracket['min_percent'] ?? 0) }}" @disabled(! $isEditableMonth)>
                            </div>
                            <div class="filter-group">
                                <label for="financials_guarantee_{{ $index }}_incentive">Incentivo tramo {{ $index + 1 }}</label>
                                <input id="financials_guarantee_{{ $index }}_incentive" name="financials[guarantee_percentage_brackets][{{ $index }}][incentive]" type="number" step="0.0001" min="0" max="1" value="{{ old("financials.guarantee_percentage_brackets.$index.incentive", $bracket['incentive'] ?? 0) }}" @disabled(! $isEditableMonth)>
                            </div>
                        @endforeach
                    </article>

                    <article class="card report-access-card">
                        <strong>Tipos excluidos en rentabilidad</strong>
                        <div class="small">Si coinciden con `Inter_s_elegido__c`, la operacion sale del bloque 2.</div>
                        @foreach (($settings['financials']['excluded_interest_rates'] ?? []) as $index => $interestRate)
                            <div class="filter-group">
                                <label for="financials_interest_excluded_{{ $index }}">Tipo {{ $index + 1 }}</label>
                                <input id="financials_interest_excluded_{{ $index }}" name="financials[excluded_interest_rates][{{ $index }}]" type="text" value="{{ old("financials.excluded_interest_rates.$index", $interestRate) }}" @disabled(! $isEditableMonth)>
                            </div>
                        @endforeach
                    </article>

                    <article class="card report-access-card">
                        <strong>Reglas por responsable financiero</strong>
                        <div class="small">Las reglas especiales se resuelven mediante claves estables de zona financiera desde la configuración de aplicación. El OwnerId comercial y el nombre visible no seleccionan la regla.</div>
                    </article>
                </div>
            </section>

            @if ($isEditableMonth)
                <div class="report-user-form-actions">
                    <button type="submit" class="main-tab active">Guardar coeficientes del mes</button>
                </div>
            @endif
        </form>

    </main>
</div>
</x-reports.app-shell>
