@php
    /** @var array<string, mixed> $summary */
    $metrics = $summary['metrics'];
    $campaignSummary = $summary['campaign_summary'] ?? [];
    $campaignPlatforms = $campaignSummary['platforms'] ?? [];
    $campaignLabels = ['google_ads' => 'Google Ads', 'meta' => 'Meta Ads'];
@endphp

<x-reports.app-shell
    title="Resumen Ejecutivo"
    current-report="summary"
    :updated-badge-text="'Periodo mensual: '.$summary['mtd_period']['display_range']"
>
    <div class="wrap">
        <main>
            <x-reports.ui.page-header
                eyebrow="Visión estratégica"
                title="Resumen Ejecutivo"
                description="Acumulado mensual de Intereses, Reservas y Ventas hasta el último día cerrado disponible."
            >
                <x-slot:actions>
                    <span class="report-ui-badge">{{ $summary['mtd_period']['display_range'] }}</span>
                </x-slot:actions>
            </x-reports.ui.page-header>

            <section aria-labelledby="executive-kpis-title">
                <x-reports.ui.section-header
                    title="Resultados mensuales"
                    description="Acumulado del primer día del mes al último día cerrado, sin estimaciones diarias."
                />
                <div class="report-ui-kpi-strip" id="executive-kpis-title">
                    @foreach ($metrics as $metric)
                        <article class="report-ui-kpi-strip__item" aria-labelledby="executive-metric-{{ $metric['metric_key'] }}">
                            <div class="report-ui-kpi-strip__label" id="executive-metric-{{ $metric['metric_key'] }}">{{ $metric['label'] }}</div>
                            <div class="report-ui-kpi-strip__value">{{ $metric['display']['mtd'] }}</div>
                            @if ($metric['display']['mtd'] === '-')
                                <div class="report-ui-kpi-strip__meta">No disponible para este periodo</div>
                            @else
                                <div class="report-ui-kpi-strip__meta">Acumulado mensual</div>
                            @endif
                            @if ($metric['provisional'] ?? false)
                                <div class="report-ui-kpi-strip__meta">Dato provisional</div>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>

            <section aria-labelledby="executive-campaigns-title">
                <x-reports.ui.section-header
                    title="Resumen de campañas"
                    description="Inversión mensual de las plataformas con cobertura económica disponible."
                />
                <div class="report-ui-data-panel">
                    <div class="report-ui-data-panel__scroll" tabindex="0">
                        <table class="report-ui-table">
                            <thead>
                                <tr>
                                    <th scope="col" id="executive-campaigns-title">Fuente</th>
                                    <th scope="col" class="num">Inversión mensual</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($campaignLabels as $platform => $label)
                                    @php $campaign = $campaignPlatforms[$platform] ?? ['value' => null, 'available' => false]; @endphp
                                    <tr>
                                        <th scope="row">{{ $label }}</th>
                                        <td class="num">
                                            @if (($campaign['available'] ?? false) && ($campaign['currency'] ?? null) === 'EUR' && $campaign['value'] !== null)
                                                {{ number_format((float) $campaign['value'], 2, ',', '.') }} €
                                            @else
                                                — <span class="report-ui-kpi-strip__meta">No disponible</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

        </main>
    </div>
</x-reports.app-shell>
