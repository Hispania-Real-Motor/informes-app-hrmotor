<x-reports.app-shell :title="'Campa'.mb_chr(241).'as'" current-report="campaigns" body-class="campaigns-report" :updated-badge-text="'Cargando fotograf'.mb_chr(237).'a local...'">
    <x-slot:head>
    @vite([
        'resources/css/reports/leads-dashboard.css',
        'resources/js/reports/campaigns-dashboard.js'
    ])
    <script>
        window.reportUserRole = @json($reportUserRole ?? 'viewer');
        window.reportUserCanExport = @json($reportUserCanExport ?? false);
        window.reportUserCanAudit = @json($reportUserCanAudit ?? false);
        window.reportUserCanViewOperationalCampaigns = @json($reportUserCanViewOperationalCampaigns ?? false);
        window.reportUserIsAdmin = @json($reportUserIsAdmin ?? false);
        window.reportUserIsDirector = @json($reportUserIsDirector ?? false);
        window.campaignOperationalDefaultMonth = @json($campaignOperationalDefaultMonth ?? null);
        window.campaignOperationalOctoberEnabled = @json($campaignOperationalOctoberEnabled ?? false);
        window.campaignOperationalNovemberEnabled = @json($campaignOperationalNovemberEnabled ?? false);
        window.campaignOperationalEnabledMonths = @json($campaignOperationalEnabledMonths ?? []);
        window.campaignOperationalPeriodAliases = @json($campaignOperationalPeriodAliases ?? []);
    </script>
    </x-slot:head>
<div class="wrap">
    <section class="filters card campaigns-filter-bar">
        @php
            $requestedBusinessScope = request()->query('business_scope');
            $validBusinessScopes = collect($campaignBusinessScopes ?? [])->pluck('value')->all();
            $initialBusinessScope = in_array($requestedBusinessScope, $validBusinessScopes, true)
                ? $requestedBusinessScope
                : 'consolidated';
        @endphp
        @if ($reportUserCanViewOperationalCampaigns ?? false)
            <input type="hidden" id="campaignDataSource" value="official">
        @endif
        <div class="filter-group">
            <label for="businessScope">Ámbito de negocio</label>
            <select id="businessScope">
                @foreach (($campaignBusinessScopes ?? []) as $businessScope)
                    <option value="{{ $businessScope['value'] }}" @selected($businessScope['value'] === $initialBusinessScope)>{{ $businessScope['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="periodPreset">Periodo</label>
            <select id="periodPreset"></select>
        </div>
        <div class="filter-group">
            <label for="startDate">Inicio</label>
            <input type="date" id="startDate" min="2026-01-01" max="2099-12-31">
        </div>
        <div class="filter-group">
            <label for="endDate">Fin</label>
            <input type="date" id="endDate" min="2026-01-01" max="2099-12-31">
        </div>
        <div class="filter-group">
            <label for="platform">Plataforma</label>
            <div class="campaign-platform-select" id="platformSelectRoot">
                <button type="button" class="campaign-platform-trigger" id="platformSelectButton" aria-haspopup="listbox" aria-expanded="false" aria-controls="platformSelectOptions" aria-label="Plataforma: Todas">
                    <span>Todas</span>
                </button>
                <div class="campaign-platform-options" id="platformSelectOptions" role="listbox" aria-label="Plataforma" hidden></div>
                <select id="platform" class="campaign-platform-native" tabindex="-1" aria-hidden="true"><option value="">Todas</option></select>
            </div>
        </div>
        <div class="filter-group">
            <label for="campaignType">Tipo de campaña</label>
            <select id="campaignType">
                <option value="all" selected>Todos</option>
                <option value="venta">Venta</option>
                <option value="tasacion">Tasación</option>
            </select>
        </div>
        <div class="filter-group">
            <label for="leadType">Tipo de interés</label>
            <select id="leadType"><option value="">Todos</option></select>
        </div>
        <div class="filter-group" id="saleSubcategoryGroup">
            <label for="saleSubcategory">Subcategoría venta</label>
            <select id="saleSubcategory">
                <option value="venta" selected>Todos</option>
                <option value="ventas">Ventas</option>
                <option value="exposicion">Exposición</option>
                <option value="branding">Branding</option>
                <option value="otros">Otros</option>
            </select>
        </div>
        <div class="filter-group">
            <label for="campaignStatus">Estado</label>
            <select id="campaignStatus">
                <option value="" selected>Todas</option>
                <option value="active">Activas según criterio histórico</option>
                <option value="inactive">Inactivas según criterio histórico</option>
            </select>
        </div>
        <div class="filter-group campaign-search">
            <label for="campaignSearch">Buscar campaña</label>
            <input type="search" id="campaignSearch" placeholder="Nombre, ID, fuente o medio">
        </div>
        <div class="filter-actions campaign-filter-actions">
            <button type="button" class="filter-reset" id="resetFilters">Limpiar filtros</button>
        </div>
    </section>

    <div class="notice is-hidden" id="periodGuidance" role="status" aria-live="polite"></div>
    <section class="card panel is-hidden" id="platformComparisonPanel">
        <div class="panel-title">
            <div>
                <h2>Comparativa por plataforma</h2>
                <div class="small">Datos disponibles por plataforma</div>
            </div>
        </div>
        <div class="campaign-bar-list platform-comparison-grid" id="platformComparison"></div>
    </section>

    @if (\App\Support\ReportUserAccess::canSeeSyncDiagnostics(request()))
    <aside class="campaign-drawer campaign-diagnostics-drawer" id="campaignDiagnosticsModal" aria-hidden="true">
        <div class="campaign-drawer-backdrop" id="campaignDiagnosticsCloseBackdrop"></div>
        <section class="campaign-drawer-panel card" aria-label="Diagnóstico de sincronización">
            <div class="panel-title">
                <div>
                    <h2>Diagnóstico de sincronización</h2>
                    <div class="small">Estado de inversión, atribución y calidad de tracking</div>
                </div>
                <button type="button" class="main-tab" id="campaignDiagnosticsClose">Cerrar</button>
            </div>
            <div class="campaign-diagnostics" id="campaignDiagnostics"></div>
        </section>
    </aside>
    @endif

    <main>
        <section class="tab-panel active">
            <div class="notice" id="loadingMessage">Cargando datos de campañas...</div>
            <div class="notice is-hidden" id="emptyMessage">No hay campañas de plataforma para el periodo seleccionado.</div>
            <div id="warnings"></div>
            <div class="campaign-legacy-context" aria-hidden="true">
                <span id="periodLabel"></span>
                <span id="pivotLabel"></span>
                <span id="selectedContextLabel"></span>
                <span id="campaignUpdatedBadge"></span>
            </div>

            <section class="campaign-topbar">
                @if (\App\Support\ReportUserAccess::canSeeSyncDiagnostics(request()))
                <div class="campaign-topbar-actions">
                    <button type="button" class="main-tab" id="diagnosticsOpen">Ver diagnóstico</button>
                </div>
                @endif
            </section>

            <section class="kpis dashboard-kpis" id="summaryKpis"></section>
            <section class="campaign-charts-grid" id="campaignCharts"></section>

            <section id="campaignTables"></section>

            <section class="card panel">
                <div class="panel-title">
                    <div>
                        <h2>Rankings</h2>
                        <div class="small">Campañas reales de Google Ads y Meta Ads</div>
                    </div>
                    <div class="ranking-settings">
                        <button type="button" class="main-tab" id="rankingsToggle">Filtro</button>
                        <div class="ranking-popover card is-hidden" id="rankingsPopover"></div>
                    </div>
                </div>
                <div class="priority-grid" id="rankingsGrid"></div>
            </section>

        </section>
    </main>
</div>
</x-reports.app-shell>
