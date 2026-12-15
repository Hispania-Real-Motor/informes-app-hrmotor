<x-reports.app-shell
    title="Comisiones Contact Center"
    current-report="commercial-commissions"
    body-class="campaigns-report commercial-commissions-report"
>
    <x-slot:head>
    @vite([
        'resources/css/reports/leads-dashboard.css',
        'resources/js/reports/commercial-commissions-dashboard.js',
    ])
    <script>
        window.reportUserRole = @json($reportUserRole ?? \App\Models\ReportUser::ROLE_CONTACT_CENTER_VIEWER);
    </script>
    </x-slot:head>

    @php
        $contactCenterDashboard = $contactCenterDashboard ?? [];
        $selectedMonth = $contactCenterDashboard['month'] ?? now()->format('Y-m');
    @endphp

    <div class="wrap">
        <main>
            <section class="tab-panel active">
                <section class="filters card commission-filters">
                    <form method="GET" class="commission-filter-form">
                        <div class="filter-group">
                            <label for="month">Mes del informe</label>
                            <input type="month" id="month" name="month" value="{{ $selectedMonth }}">
                        </div>
                        <div class="filter-actions commission-filter-actions">
                            <button type="submit" class="main-tab">Cargar informe</button>
                            <span class="small">Acceso de solo lectura</span>
                        </div>
                    </form>
                </section>

                <section class="card panel">
                    <div class="panel-title compact">
                        <div>
                            <h2>Comisiones Contact Center</h2>
                            <div class="small">Agentes y Responsable Contact Center del mes seleccionado.</div>
                        </div>
                    </div>

                    @foreach ($contactCenterDashboard['issues'] ?? [] as $issue)
                        <div class="notice">{{ $issue }}</div>
                    @endforeach

                    @foreach ($contactCenterDashboard['warnings'] ?? [] as $warning)
                        <div class="notice commission-warning">{{ $warning }}</div>
                    @endforeach

                    @include('reports.commercial-commissions.partials.contact-center-tab')
                </section>
            </section>
        </main>
    </div>
</x-reports.app-shell>
