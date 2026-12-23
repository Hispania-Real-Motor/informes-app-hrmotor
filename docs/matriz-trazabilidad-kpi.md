# Matriz de trazabilidad de KPIs

## Estabilidad económica abierta y transición de atribución — 2027-01

Estas filas documentan la corrección de invalidaciones por sincronizaciones
repetidas de Meta/Google. No cambian fórmulas, permisos ni snapshots cerrados.

| KPI/contrato | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Huella económica mensual | `CampaignDashboardDatasetService::operationalEconomicContext()` → filas económicas canónicas y `economicAvailabilityFingerprint()` | Excluye IDs de runs, timestamps, fechas de consulta y diagnósticos volátiles; mantiene gasto, métricas y cobertura efectiva por plataforma/cuenta/mes. Un cambio material del mismo mes invalida; una descarga idéntica o un cambio exclusivo de otro mes no. |
| Disponibilidad por intervalo | `platformSyncEvidence()` → solapamiento `[period_start_at, period_end_at)` → cobertura por cuenta | `period_end_at` es exclusivo. Una cuenta sin filas o sin declaración auditable queda parcial/bloqueada y nunca se representa como inversión cero. Los meses cerrados siguen usando snapshots y revisiones aprobadas. |
| Transición de fingerprint legacy | `CampaignPublicationReadiness::operationalRelationshipIsCurrent()` → lectura HTTP por versión persistida; `promoteLegacyOperationalRelationship()` y `operationalOpportunityEvidenceForMonth(..., refresh: true)` → builder administrativo transaccional | HTTP no recalcula el journal ni escribe. El builder fuerza evidencia fresca, compara filas materializadas, bloquea el run y persiste v2 junto con `relationship_fingerprint_migrated_at` solo si la evidencia coincide; un fallo conserva el run y el puntero publicado. |
| Coste de lectura | `CampaignOperationalAttributionTest::test_more_than_two_pages_are_staged_without_journal_reads_in_http` con 25.547 Interests sintéticos | La medición local registró 27.555 ms de build, 451 ms de HTTP, 90 consultas HTTP y 72 MB de memoria pico, sin leer `salesforce_interest_operational_rows` durante HTTP. Es evidencia sintética local, no certificación de producción. |

## Alimentación explícita de clasificación financiera VN/VO — 2026-12-24

Estas filas describen la cadena de evidencia local incorporada por la PR #200.
No certifican valores VO productivos ni activan el flag Salesforce.

| KPI/contrato | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Family → segmento financiero | `SalesforceOpportunitySyncService::buildOpportunitySoql()` selecciona `OPP_BUS_Vehiculo_de_interes__c`, `OPP_BUS_Vehiculo_de_interes__r.Name` y `OPP_BUS_Vehiculo_de_interes__r.Family`; `saveRecord()` conserva el registro completo en `raw_payload` y `FinancialVehicleClassificationResolver` aplica valores exactos centralizados. | `Nuevo` → `vn`; `Ocasión`/`Seminuevo` → `vo`; Family nulo/vacío → `vo` solo con relación recuperada. `Moto`, `Renting`, `Depósito`, desconocido, relación incompleta o sin vehículo quedan pendientes, sin heurísticas. |
| Importe → estado de financiación | `saveRecord()` deriva `financial_financing_status` exclusivamente de `Importe_financiado__c`. | Positivo → `financed`, cero explícito → `not_financed`, nulo/negativo/inválido → pendiente. `Financiaci_n_pagada__c` no se usa como sustituto. |
| Diagnóstico de conciliación | `FinancialVehicleClassificationDiagnosticService` → `FinancialCommissionDashboardService::diagnosticRows()` → `FinancialVehicleClassificationResolver`; las atribuciones se cargan por periodo y se resuelven en memoria. | Comparte periodo, etapa/tipo, universo y beneficiario con el dashboard. Es solo lectura: no consulta Salesforce, no escribe, no reconstruye snapshots y distingue razones `vn_nuevo`, `vo_ocasion`, `vo_seminuevo`, `vo_empty_family_normalized`, `pending_family` y `no_vehicle`. |
| Actualización controlada | `salesforce:sync-opportunities --from=2026-12-01 --to=2027-01-01` reutiliza el sincronizador por lotes, `updateOrCreate` por `salesforce_id` y `ReportSyncRun`. | El modo por periodo relee alta/reserva/firma y detecta cambios de Product2.Family aunque no cambie `Opportunity.LastModifiedDate`; `--modified` solo cubre cambios con LastModifiedDate y no sustituye el refresco del periodo abierto. No usa `--fresh`/`--all-history`, no modifica snapshots definitivos y no se ejecuta contra producción en esta PR. |
| Certificación y atribución | `FinancialCommissionDashboardService` mantiene las vigencias, fórmulas independientes VN/VO y el bloqueo de contrato; la atribución Denisse/Cristina no se recalcula por el diagnóstico. | `SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false` no restaura la lógica anterior ni habilita heurísticas. Los permisos, cierres y candidatos siguen fail-closed. |

## Integridad histórica de la atribución operativa de Campañas — 2027-01

Estas filas documentan la estabilización de la evidencia mensual de
`source=operational`. No certifican datos externos, no reconstruyen meses
cerrados y no cambian las fórmulas ni los permisos de los informes.

| KPI/contrato | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Identidad y versión mensual | `CampaignOperationalRelationshipEvidence` lee el run mensual fijado por `OperationalInterestSourceReader`, contrasta Opportunities y referencias directas disponibles y calcula un fingerprint versionado por Interest y relación. `CampaignOperationalAttributionBuilder` persiste `relationship_fingerprint_version=2`; la migración añade el índice de búsqueda inversa sin alterar snapshots anteriores. | El fingerprint no incluye identificadores globales de runs de otros periodos. Un cambio material en el mismo mes exige una nueva versión; una sincronización global de otro periodo no invalida una versión mensual vigente. La evidencia sigue siendo local, sintética y fail-closed cuando falta cobertura. |
| Readiness, dashboard y exportación | `CampaignPublicationReadiness::operationalRelationshipIsCurrent()` exige una huella v2 persistida en HTTP; el builder compara la evidencia mensual antes de preparar/activar. `CampaignDashboardDatasetService` restringe el fingerprint económico de meses abiertos a runs cuya ventana se solapa con el periodo solicitado. | Resumen, detalle, rankings y exportaciones conservan la misma versión mensual. La lectura HTTP no hace un fingerprint masivo en caché fría. Los meses cerrados permanecen basados en snapshots; no se reabren, reescriben ni completan por inferencia. |
| Automatización diaria y retención | `CampaignDailyOperationalAutomation` evalúa dependencias con el final del mes calculado y conserva el último run activo si una preparación o validación falla. `docs/operaciones-produccion.md` describe la retención del run, sus detalles y la limitación de recuperar evidencia histórica externa. | El scheduler sigue deshabilitado por defecto y la activación requiere la política de cobertura existente. No se ejecutan sincronizaciones, backfills ni operaciones productivas como parte de esta corrección. |

## Exportación general financiera P7 — 2026-12-21

Esta ficha documenta la disponibilidad parcial del libro general; no cambia
fórmulas, fuentes Salesforce, cierres ni permisos.

| Contrato | Implementación y evidencia | Estado y límites |
| --- | --- | --- |
| Resolución única | `CommercialCommissionDashboardController::exportCommissionsXlsx()` reutiliza `financialExportPayload()` para la rama general y `financialExportSheets()` para las hojas financieras. | Se prioriza snapshot definitivo y después candidato válido; un definitivo no se recalcula en vivo. Pantalla, auditoría y XLSX reciben el mismo payload. |
| Hojas financieras | `financialExportSheets()` conserva `Financieros` y genera `Financieros detalle`/`Detalle financieros` cuando hay filas; `CommercialCommissionDashboardTest::test_general_export_uses_definitive_financial_snapshot_for_director_and_admin_with_vn_vo_breakdown` inspecciona el ZIP real. | VN/VO e IDs proceden del snapshot. Los niveles incluyen una nota de no suma para evitar dobles contabilizaciones; no se añaden hojas históricas alternativas. |
| Financieros no certificable | `financialUnavailableSheet()` produce una única hoja textual `Financieros` con estado pendiente cuando el payload no está listo. `test_general_export_keeps_other_scopes_when_december_financials_are_not_certifiable` comprueba el libro real. | Dirección/Administración conserva los demás ámbitos certificables. La hoja financiera no contiene celdas numéricas, ceros ni importes parciales y no expone incidencias internas. La exportación financiera dedicada sigue fail-closed con conflicto. |
| Flag y autorización | `financialExportPayload()` conserva las guardas del servicio financiero y `canExportReport()`/la rama dedicada no cambian. | `SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false` no restaura la lógica anterior ni crea heurísticas. No se concede acceso a Comerciales, Delegaciones, Área Manager, Financiero o Auditor fuera de sus permisos vigentes. |
| Candidatos y regresiones | `test_general_export_uses_a_valid_financial_candidate_and_replaces_a_stale_candidate_with_pending_sheet` cubre candidato válido y obsoleto; `CommissionScopeApproverTest` y `CommissionVisibilitySecurityTest` cubren alcance. | La evidencia local es sintética y no certifica el contrato Salesforce productivo. No hay migraciones ni sincronización Salesforce en esta corrección. |
## Revisión actual de Campañas: presentación, periodo y diagnóstico — 2026-12-23

La evidencia se limita al diff local de Campañas y sus pruebas. No se añaden KPI
ni se certifican datos de Salesforce, Meta, Google o producción; estas filas
trazan los contratos de presentación, disponibilidad, acceso y auditoría que
afectan a los KPI existentes.

| Contrato afectado | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Ámbito inicial y columna Negocio | `resources/views/reports/campaigns/index.blade.php` inicializa el selector en `consolidated`; `resources/js/reports/campaigns-dashboard.js::applyInitialCampaignPeriod()` conserva un `business_scope` explícito, `currentFilters()` envía Consolidado por defecto y `columnDefinitions` presenta `business_scope` como **Negocio**. `tests/js/campaign-presentation.test.mjs` cubre el deep link y el render del detalle. | Es un cambio de presentación y selección inicial. El backend sigue normalizando una petición sin `business_scope` a `hr_motor`; la interfaz no asigna negocios por nombre y no cambia KPI, fórmula, identidad económica, CSV o permisos. |
| Periodo implícito y día completo | `CampaignDashboardDatasetService::period()` usa como fallback el día anterior en `Europe/Madrid`; `currentMonthPeriod()`/`lastCompleteDay()` y el reset del frontend usan el mismo límite. `CampaignDashboardTest::test_omitted_dashboard_dates_end_on_the_last_complete_madrid_day` y los casos de `campaign-presentation.test.mjs` fijan el contrato. | El alcance acreditado es fechas omitidas, **Mes actual** y reset. El día uno no solicita resumen. Una `end_date` explícita no se documenta como recortada porque este diff no cambia esa rama; queda pendiente una decisión/prueba si se requiere ese comportamiento. |
| Selector de plataformas y filas | `platforms` proviene de las opciones filtradas del backend; el frontend renderiza un control accesible con logos locales para las opciones recibidas y mantiene las referencias locales de Google Ads, Meta Ads y ChatGPT en las superficies que las presentan. Conserva fallback textual y añade clases de fila por plataforma. | Solo cambia presentación. ChatGPT no se incorpora como opción si el catálogo no lo devuelve. No se incorporan plataformas no respaldadas ni llamadas de proveedor; el catálogo, las métricas y sus nulos siguen siendo los del payload existente. |
| Diagnóstico de sync y atribución | `CampaignDashboardDatasetService::campaignSyncOperations()` añade el task key `salesforce-sync-interest-operational-current` y, si existe `campaign_operational_runs`, lee el último run local completado con mes, cutoff, cobertura de Opportunities e incidencias. `renderDiagnostics()` lo muestra junto a Meta/Google y conserva la guardia de evidencia útil. | La lectura es local, read-only y sujeta al permiso existente. La fecha de run, el estado del último intento o un contador positivo no certifican Salesforce, la cobertura productiva ni un KPI oficial; no autorizan sync, build o activación. |
| Allowlist mensual compartida | `MonthlyOperationalPeriod::configuredMonths()` reconoce el token explícito `current` y lo resuelve al mes natural de `Europe/Madrid` para los dominios `campaigns` y `leads`; `MonthlyOperationalPeriodTest::test_explicit_current_token_tracks_the_madrid_month_without_month_specific_configuration` cubre ambos. | `current` elimina la necesidad de una bandera mensual específica, pero solo habilita una selección. Se mantienen `YYYY-MM`, aliases históricos y la validación independiente de run, puntero y cobertura. |
| Fallback oficial → atribución mensual activa | `CampaignDashboardDatasetService::{summary,campaignRows,rankings,exportRows}` intenta primero `payload()`; al capturar `InterestDatasetUnavailable`, `automaticOperationalPayload()` solo acepta el primer día de un mes habilitado y una fecha final vacía o del mismo mes, clona la petición y fija `source=operational`. `operationalPayload()` abre `OperationalInterestSourceReader` sobre el run/proyección mensual activa. `CampaignOperationalAttributionTest::test_admin_sees_provisional_interest_counts_with_unknown_opportunities_and_version_invalidation` cubre el KPI/fallback implícito y `test_automatic_monthly_fallback_keeps_detail_rankings_and_export_on_the_same_source` cubre detalle, rankings y CSV. | La ruta mensual es provisional: exige run activo/completado, UTM v2, evidencia económica y relaciones vigentes. Es independiente de la generación oficial F2/F5 y no la certifica. Si la proyección no puede acreditarse, resumen/detalle/rankings conservan el payload seguro de plataforma con aviso; la exportación ordinaria no degrada silenciosamente a esa cobertura y mantiene el error de fuente no disponible. No se fabrica cero de Interests y los rangos arbitrarios no seleccionan otra fuente. |
| Gate de lectura funcional | `CampaignDashboardController` y `CampaignDashboardDataController` usan `ReportUserAccess::canViewCampaigns()`; `canViewReport()` conserva Administración/Dirección y admite el rol explícito Marketing para `campaigns`. `CampaignOperationalAttributionTest::test_marketing_reader_can_read_active_monthly_kpis_without_operational_write_privileges` verifica summary, KPI y evidencia pública mínima. | La lectura de KPI provisionales no concede clasificación ni preparación de cierres: la regresión obtiene `403` en ambas escrituras. No se amplían otros roles por conjetura; el resto sigue el mapeo vigente de `canViewReport()`. |
| Bloqueo de auditoría operativa | `CampaignDashboardDataController::{attributionAudit,exportAttributionsCsv}` conserva `canAuditReport()` y añade `403` cuando `source=operational` y el actor no es Administración/Dirección. La misma regresión verifica `403` en JSON y CSV. | Un lector funcional puede leer el dashboard, pero no la auditoría de atribución operativa ni su exportación. La auditoría KPI individual y su CSV siguen cerrados para la fuente provisional; el CSV ordinario de campañas es un contrato distinto. |
| Orquestación diaria operacional | `CampaignDailyOperationalAutomation::SOURCE_TASKS` y `run()` → `OperationalTaskService::claim/execute()` encadenan `campaigns-sync-meta`, `campaigns-sync-google`, `salesforce-sync-interest-operational-current`, `salesforce-sync-opportunities`, `salesforce-sync-opportunity-interest-direct` y `campaigns-sync-current-status`; después llaman a `CampaignOperationalAttributionBuilder::build()`. `CampaignDailyOperationalAutomationTest::test_scheduler_runs_sources_in_order_prepares_attribution_and_keeps_activation_separate` verifica orden, seis runs exitosos, `prepared_pending_approval` y puntero aún nulo; `test_scheduler_auto_activates_a_complete_attribution_and_dashboard_reads_each_business_scope` verifica la activación opt-in con cobertura completa y el aislamiento de los tres negocios. `CampaignOperationalAttributionTest::test_scheduler_failure_preserves_the_last_active_attribution_version` verifica que una dependencia fallida no sustituye el puntero activo. | `campaigns-sync-daily-operational` está en `OperationalTaskCatalog` a las `20 9 * * *` de `Europe/Madrid`, ventana 300/gracia 120, deshabilitada por defecto y sin ejecución manual. Una dependencia fallida detiene el build y conserva el run activo anterior; no se incluye `salesforce-sync-interest-reporting`. La autoactivación requiere el flag separado, cobertura de Opportunities completa y la política de calidad; permanece desactivada por defecto. |
| Alineación de Limpiar filtros | `resources/css/reports/leads-dashboard.css::.campaigns-filter-bar` define seis columnas y `.campaign-filter-actions` usa `grid-column: 5 / -1`; las reglas de tablet/móvil conservan sus overrides. | Ajuste visual de las columnas 5–6 y alineación a la derecha; no cambia el universo, filtros backend, KPI, exportaciones ni auditorías. |

La matriz no modifica las fichas de fórmula, fuente, universo o cálculo de los
KPI existentes. Los nuevos contratos de UI y diagnóstico deben seguir
apuntando a las pestañas reales de Campañas y conservar la separación entre
regla vigente, historial y pendiente.

## Compatibilidad retroactiva de snapshots de Comisiones — 2026-12-23

Estas entradas documentan una corrección de lectura sobre evidencia congelada;
no cambian fórmulas, fuentes, universos, cierres, permisos ni snapshots.

| KPI/contrato | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Tipo de salida en Rapidez de Tasadores | `resources/views/reports/commercial-commissions/index.blade.php` consume `details.appraiser_speed[*].exit_operation_type` con coalescencia nula; `CommercialCommissionDashboardService` sigue aportando el valor live cuando existe. `CommercialCommissionDashboardTest::test_snapshot_historico_de_rapidez_tolera_tipo_de_salida_ausente_o_nulo_y_no_infiere_venta_o_cambio` inspecciona el HTML de un snapshot definitivo. | Una clave ausente o nula se presenta como `—`; solo los valores explícitos se muestran como `Venta` o `Cambio`. No se consulta Salesforce, no se infiere el tipo y no se reescribe la evidencia histórica. La tabla vacía conserva `colspan=9`. |
| Paridad económica de snapshot y XLSX | `CommercialCommissionClosureService::definitiveSnapshot()` mantiene el payload autorizado; `CommercialCommissionDashboardController::exportCommissionsXlsx()` y `commercialCommissionSheet()` reutilizan los importes del snapshot. `CommercialCommissionDashboardTest::test_snapshot_historico_mantiene_importes_penalizaciones_y_estructura_en_xlsx_general` inspecciona `xl/worksheets/sheet1.xml`. | Noviembre congelado conserva comisión, penalizaciones, estructura histórica y ausencia de duplicidades. Los candidatos, definitivos y extraordinarios no cambian de prioridad ni se reconstruyen. Diciembre live mantiene HTTP 200 en su regresión específica. |

## Comisiones: penalizaciones visibles y regularización reconciliada — 2026-12-24

Estas filas describen la presentación vigente y no certifican datos
productivos. El importe de la comisión sigue procediendo del payload/snapshot
autorizado; el impacto de penalizaciones añadido aquí es informativo.

| KPI/contrato | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Desglose de penalizaciones comerciales | `CommercialCommissionDashboardController::commercialCommissionSheet()` y `resources/views/reports/commercial-commissions/index.blade.php` leen `discount_penalty_amount`, `delivery_bracket_percent`, `guarantee_penalty`, `reviews_penalty`, `financing_penalty`, `financing_cancellation_penalty_amount` y `total_penalties`; `resources/js/reports/commercial-commissions-dashboard.js` conserva selector y ordenación. | `Pen. descuentos` es nominal antes del tramo; `Pen. posteriores` conserva exactamente `total_penalties`; garantías, reseñas, financiación y cancelación no se duplican. Las columnas nuevas son visibles por defecto. El impacto informativo es descuento × tramo + `total_penalties`; nunca cambia `final_commission`. |
| Impacto acumulado y ausencia de evidencia | Las tarjetas, filas de detalle y XLSX derivan el impacto con `delivery_bracket_percent`; `CommercialCommissionDashboardTest::test_commercial_penalties_are_visible_in_screen_and_real_xlsx_from_the_same_definitive_snapshot` inspecciona el HTML y `xl/worksheets/sheet1.xml`. | 100 % produce 295,41 EUR en el fixture de José Luis Mejías; un tramo inferior reduce solo el impacto del descuento. Importe/tramo incompleto se muestra como `Pendiente`, no cero. No hay recalculo de snapshots ni consulta Salesforce. |
| Regularización histórica de appraiser-speed | `CommercialCommissionAdjustmentService::register()` pasa la evidencia local a `CommercialCommissionClosureService::reconcileAppraiserSpeedOriginal()`, que contrasta el detalle único del snapshot definitivo y la primera salida `Cambio`; `CommercialCommissionAdjustmentTest` cubre 20 - 0 e identidad incompleta. | Un snapshot legado que omitió el primer Cambio se puede reconciliar solo con evidencia local exacta y no reescribe el snapshot. Un agregado sin detalle, salida parcial o duplicidad bloquea el registro; Jesús Herrera requiere el procedimiento read-only y no ejecuta pagos. |

## Corrección integral de Campañas: cobertura, presentación y revisiones — 2026-12-16

Base contrastada: `origin/main` (`f18efca9ec033bbf26d27a54f8f9a62042e0aa92`) y
el diff de la rama de Campañas; la evidencia es local y sintética. Estas entradas documentan
contratos de presentación, disponibilidad y auditoría; no certifican datos
productivos ni sincronizaciones externas.

| Contrato afectado | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Ámbito, estado histórico y cambio de filtros | `CampaignDashboardDatasetService::filters()` normaliza `business_scope` omitido a `hr_motor` y `normalizeCampaignStatus()` deja sin filtro la ausencia de estado; `resources/js/reports/campaigns-dashboard.js::bindFilters()` limpia plataforma, tipo, tipo de Interest, estado, búsqueda y fuente operativa al cambiar de ámbito, y recarga. `CampaignDashboardTest::test_missing_campaign_status_means_all_and_explicit_status_filters_remain_narrow` y `campaign-presentation.test.mjs` cubren el contrato. | Solo `business_scope=consolidated` combina los tres negocios. `active`/`inactive` siguen siendo filtros históricos explícitos. El cambio de ámbito no amplía silenciosamente el universo ni altera fórmulas, deduplicación, exportación o permisos. |
| Detalle publicitario y filas sin resultado | `resources/js/reports/campaign-presentation.js::{advertisingEligibility,advertisingDetailRows}` admite Meta/Google con `spend` decimal finito no negativo, incluido cero; `campaigns-dashboard.js::renderCampaignTables()` presenta todas las filas admitidas y ya no aplica `commercialResultDetailRows()`. Salesforce, gasto ausente/ inválido o negativo quedan fuera. `tests/js/campaign-presentation.test.mjs` cubre cero, ausencia de resultados, escape y no mutación. | Es una regla de presentación local: una campaña con gasto cero o sin conversión puede seguir visible; no se infiere inversión desde CRM. No cambia el dataset económico, KPI, fórmulas, rankings de servidor ni CSV. La regla histórica de Fase A, que exigía gasto positivo, queda conservada como antecedente. |
| Cobertura por cuenta y mes | `CampaignDashboardDatasetService::{platformSyncEvidence,platformAvailability,availablePlatformRows,metricRows,attributionRows}` conserva cuentas acreditadas por segmento, filtra filas por `available_accounts_by_month` y expone `available`, `partial` o `blocked`. Los snapshots cerrados siguen siendo inmutables; los runs abiertos exigen estado completado y cobertura declarada. `CampaignDashboardTest::test_closed_snapshot_coverage_is_required_per_month_and_account` verifica la lectura parcial. | Una cuenta faltante no convierte la ausencia en inversión cero ni descarta la cobertura válida de otro mes/cuenta: se muestra `partial` con aviso y solo las filas respaldadas. Si no queda cobertura admisible, el estado es `blocked`. No hay prorrateo, reapertura, backfill ni sustitución silenciosa del snapshot. |
| Revisión económica de un cierre | `CampaignInvestmentClosureController::{prepareReview,approveReview}` → `CampaignInvestmentClosureService::{prepareReview,validateReviewEvidence,approveReview,effectiveEconomicRows}` → `campaign_investment_closure_reviews`/`campaign_investment_closure_review_rows`; rutas administrativas y migraciones de creación/endurecimiento. La identidad es `(platform, account_id, campaign_id)`, independiente del nombre. | `provider` exige runs completados, plataforma/cuenta/mes/cutoff cubiertos y métricas iguales a `campaign_platform_daily_metrics`; `manual_adjustment` exige `authorization_reference`. Valores negativos/no finitos y cuentas no configuradas se rechazan. Preparar no cambia el dashboard; aprobar aplica versiones acumulativas en orden, invalida caché, conserva `closed`, snapshot y auditoría originales. Las pruebas cubren base obsoleta, nombre cambiado, proveedor válido y rechazo. |
| Atribución operativa multinegocio | `CampaignOperationalAttributionBuilder::{build,activate}` obtiene el contexto económico con `CampaignBusinessScope::CONSOLIDATED`, admite plataformas `available`/`partial` y el lector vuelve a filtrar por ámbito/cuenta; `CampaignOperationalAttributionTest` cubre HR Motor, HR New Cars, HR Renting, Consolidado y noviembre cerrado con revisiones de proveedor. | Una preparación común evita duplicar Interests; el ámbito solicitado conserva la identidad por plataforma/cuenta. Un run preparado no es activo y cualquier fingerprint/cutoff incoherente bloquea. La evidencia es sintética: no demuestra Salesforce, Meta, Google ni cobertura productiva. |
## Flujo de candidatos y readiness live — 2026-12-18

| Contrato | Implementación y evidencia | Límite vigente |
| --- | --- | --- |
| Fuente de preparación | `CommercialCommissionDashboardController` conserva el snapshot para importes y pasa a `managementOverview()` el dashboard live del único ámbito activo cuando Administración puede preparar. `CommissionMonthClosureTest` cubre candidato inválido/validado con readiness live y snapshot congelado. | No se reconstruyen los seis dashboards, no se recalculan definitivos y una consulta GET no escribe ni modifica snapshots. |
| Compatibilidad por ámbito | `CommercialCommissionClosureService::isCandidateFormulaCompatible()` se reutiliza por la proyección y `assertCandidateEconomicIntegrity()`. La versión por periodo se exige solo para Comerciales, Delegaciones y Área Manager; Financieros, Call Center y Contact Center mantienen su contrato server-side. | Snapshot, componentes, integridad económica y permisos continúan siendo guardas independientes y fail-closed. |
| Call Center personalizado | `commission-management.blade.php` prioriza `customRangeBlocksPrepare` también para candidatos inválidos y muestra el restablecimiento del mes natural; las regresiones cubren preparación normal y re-preparación. | No se habilita preparación con filtros contractuales parciales; no cambia la aprobación server-side ni el cierre natural. |

## Corrección de identidad de matching y admisión operativa de Campañas — 2026-12-15

| Contrato | Implementación y evidencia | Límite vigente |
| --- | --- | --- |
| Identidad de reconciliación | `campaign_platform_daily_metrics` y `campaign_platform_identifiers` entregan `platform`, `account_id`, `campaign_id` y `campaign_name`; `CampaignAttributionBuilderService::candidateCampaignIdentity()` y `campaignIdentity()` forman `(platform, account_id, campaign_id)` o `(platform, account_id, nombre normalizado)`. | `campaign_id` no es único entre cuentas. No se usa el nombre, UTM, plataforma sola ni una cuenta distinta para completar la identidad; la ausencia de cuenta no se rellena por inferencia. |
| Matching oficial | `resolveCampaign()` conserva la precedencia `ad_id` → `adset_id`/`ad_group_id` → `campaign_id` y compara los candidatos por la identidad anterior antes del fallback de nombre. `CampaignCommandsTest::test_official_matching_keeps_same_campaign_id_across_accounts_ambiguous` comprueba el caso cruzado. | El mismo ID en dos cuentas produce candidatos distintos; identificadores contradictorios quedan `ambiguous` y no incrementan `attributed`. El nombre exacto o flexible solo puede resolver un candidato único dentro de la cuenta y plataforma. |
| Admisión operativa | `operationalMetricLookup()` construye la allowlist económica con `platform + account_id + campaign_id + nombre normalizado` (el nombre funciona como identidad cuando falta el ID) y filtra la lookup por esa misma clave y por plataforma disponible. `CampaignOperationalAttributionBuilder` reutiliza `resolveOperationalCampaign()`. | La campaña de una cuenta no admite métricas de otra aunque compartan ID/nombre. Si el Interest cruza identificadores de dos cuentas, el resultado queda `ambiguous_attribution` y conserva `match_candidate_count`; no se publica una atribución cruzada. |
| Evidencia de entrada y salida | Interest: `salesforce_interests.utm_campaign`, `utm_id` y `utm_content`; métricas locales: `campaign_platform_daily_metrics`/`campaign_platform_identifiers`; resultado auditable: método, estado, candidatos y contadores de simulación/operativa. | No cambian fecha pivote, universo temporal, filtros, deduplicación, fórmulas, umbrales, nulos, redondeos, exportaciones, cierres ni permisos. Las pruebas son sintéticas y no acreditan Salesforce ni cobertura productiva. |

## Corrección final de Campañas multinegocio — 2026-12-15

| Contrato | Implementación y evidencia | Límite vigente |
| --- | --- | --- |
| Identidad y aislamiento | `CampaignBusinessScope` y `CampaignDashboardDatasetService::applyBusinessScopeFilter()` usan pares exactos `(platform, account_id)`; el ámbito omitido es HR Motor y `consolidated` solo es válido si se solicita explícitamente. | Salesforce sin cuenta, incluidos registros con UTM de New Cars/Renting, queda sin clasificar; no se usa el nombre o UTM como sustituto de cuenta. |
| Exclusiones históricas y excepción HR Renting | `CampaignTypeResolver::excludedReasonForIdentity()` conserva `excluded_campaign_hrrenting` y `excluded_campaign_ren2click` salvo que `CampaignBusinessScope::matches(hr_renting, platform, account_id)` confirme la cuenta publicitaria registrada; `CampaignAttributionBuilderService` aplica la decisión al resultado del matching y `CampaignDashboardDatasetService`/`CampaignOperationalAttributionBuilder` reutilizan la identidad resuelta. | El nombre `hrrenting` o `ren2click` no asigna negocio. Motor, cuentas desconocidas o ausencia de cuenta siguen excluidos; solo una cuenta HR Renting inequívoca puede entrar. La excepción no prueba cobertura productiva ni cambia la exclusión histórica de otros nombres. |
| Precedencia de matching | `CampaignAttributionBuilderService::resolveCampaign()` intenta `ad_id`, `adset_id`/`ad_group_id` y `campaign_id`, resuelve contradicciones/ambigüedades antes de aceptar un nombre y solo después permite `campaign_name_exact_match` o `campaign_name_flexible_match`; la misma resolución se reutiliza en `CampaignOperationalAttributionBuilder`. | Un nombre no puede sobreescribir identificadores contradictorios ni crear identidad de cuenta. La cuenta y plataforma del candidato único son la evidencia que habilita la excepción HR Renting; el nombre solo aporta el valor de campaña y su traza. |
| Cobertura de cierres | `economicEvidence()` conserva cuentas por `month+platform`; `platformAvailability()` calcula cobertura por mes/cuenta y `availablePlatformRows()` retiene solo filas respaldadas por la cuenta del segmento. | Una cuenta faltante produce `partial` y aviso cuando queda cobertura válida en otro mes/cuenta; sin cobertura admisible produce `blocked`. No hay prorrateo, reapertura, backfill ni sustitución por datos diarios. La cuenta incorporada después del cierre requiere evidencia y revisión autorizada; el snapshot certificado permanece intacto. |
| Evidencia de runs | `MetaCampaignSyncService` y `GoogleCampaignSyncService` persisten `stats.account_ids`; `platformSyncEvidence()` exige que el run completado declare la cuenta y que existan sus filas locales en el segmento. | Runs antiguos sin `account_ids` quedan no certificables hasta una ejecución posterior auditable; no se infiere relación por presencia global de métricas. |
| Métricas aplicables | `metricChartDefinitions()` limita New Cars, Renting y Consolidado a inversión e Interests; las capacidades backend ya representan resultados no aplicables como `null` y los consumidores mantienen funnel/rankings/CSV sin ceros comerciales ficticios. | HR Motor conserva el comportamiento comercial anterior; no se modifican contratos económicos ni permisos. |
| Regresiones | `CampaignDashboardTest` cubre Salesforce-only con UTM, snapshots por mes/cuenta, run de cuenta incompatible y conservación de cierres; `CampaignClosedPeriodSyncTest` verifica `stats.account_ids`; `campaign-presentation.test.mjs` cubre definiciones de gráficos. | La evidencia local usa fixtures aislados; no acredita sincronización ni cobertura productiva. |
## Acceso de Contact Center de solo lectura — 2026-12-15

Este cambio es de autorización y presentación; no promueve una ficha KPI a
verificada ni modifica las fórmulas, fuentes, universos, snapshots o cierres
descritos en las filas de Contact Center.

| Contrato | Implementación y evidencia | Límite vigente |
| --- | --- | --- |
| Rol operativo Contact Center de solo lectura | `ReportUser::ROLE_CONTACT_CENTER_VIEWER` y `ReportUserAccess::canViewReport()` conceden únicamente `commercial-commissions`; `CommercialCommissionDashboardController::renderContactCenterViewer()` sirve `contact-center-viewer.blade.php`. `CommercialCommissionDashboardTest`, `ReportAccessManagementTest` y `ReportUserManagementTest` cubren acceso, navegación y asignación sin campos de ámbito. | La autorización es explícita e independiente de jerarquía. El parámetro `tab` distinto de `contact-center`, las exportaciones XLSX/CSV, cierres, ajustes, auditorías y rutas administrativas responden `403`; el rol no es opción de mínimo configurable. No hay cambio de KPI, fórmula, fuente, universo o cierre. |
| Fuente visible y coste de lectura | La vista reutiliza `CommercialCommissionClosureService::candidateOrDefinitiveSnapshot()` para `contact_center` cuando el scope está disponible y usa `ContactCenterCommissionDashboardService::build()` como fallback; no llama a los builders de las otras pestañas. | Se conserva el contrato vigente de agentes, Responsable Contact Center y selector mensual. La lectura no escribe, no consulta Salesforce durante el render y no cambia la certificación de snapshots. |

## Corrección de universo comercial y consulta por identidad económica — 2026-12-14

| Contrato | Implementación y evidencia | Límite vigente |
| --- | --- | --- |
| Universo mensual de Comerciales | `CommercialCommissionDashboardService::monthlyCommercialOperations()` conserva `owner_is_active=true` y abre únicamente los `owner_id` incluidos en `commercialEconomicIdentityAccountIdsForMonth()` para el periodo autorizado. `buildLegacySummaryRows()`, `buildMonthlyOperationSummaryRows()` y `diagnostics()` reutilizan esta consulta. | Una cuenta inactiva ordinaria no entra por el mero hecho de existir una Opportunity histórica. Store Manager mantiene su consulta histórica separada y no cambia. |
| Consulta por identidad económica | `CommercialCommissionApiController::monthlyResult()`, `CommercialCommissionDashboardService::{finalCommissionForCommercial,hasEligibleCommercial}` y `AreaRestrictedCommissionScope::commercialDashboardByUser()` resuelven la fila representativa mediante los IDs de identidad económica almacenados. | El ID solicitado se conserva como entrada pública; la fila muestra el representante y los IDs contribuyentes. Un snapshot aprobado no se reinterpreta con una equivalencia posterior. |
| Integridad del candidato | `CommercialCommissionClosureService::assertCommercialDashboardEconomicIntegrity()` rechaza filas con representante/secundaria duplicados, metadatos inconsistentes o una cuenta compartida por dos representantes. | La aprobación falla cerrada y no muta cierres ni snapshots definitivos. |

## Actualización de excepciones económicas autorizadas — 2026-12-14

| Contrato | Implementación y evidencia | Límite vigente |
| --- | --- | --- |
| Atribución económica mensual excepcional | `CommercialCommissionFormulaConfigService::commercialEconomicExceptionFor()` resuelve por Salesforce ID y mes. `005Qx00000FZT3JIAX` se atribuye económicamente a `malaga-santa-barbara` solo en `2026-11`; el roster observado en Almacha no se modifica ni se verifica. | La excepción no cambia `delivery_store`, no mueve entregas físicas, no crea una segunda componente en Almacha y no se hereda a octubre/diciembre. La falta de roster histórico estricto puede mantener el resultado no certificable. |
| Exclusión por función comercial | El mismo contrato identifica `005Qx00000CXrufIAD` como `eligibility_exclusion` desde `2026-11`. Resumen, roster operativo, incentivos y penalización lo excluyen; conciliación y diagnóstico conservan `owner_not_eligible` y el motivo `Formador`. | Es una excepción por ID, no por nombre ni perfil genérico. Las operaciones físicas permanecen y octubre no cambia; usuarios formadores no incluidos en la allowlist no se excluyen. |
| Auditoría y cierre | `economic_attribution_exception`, `economic_exception`, `owner_not_eligible` y sus razones viajan en dashboard, desglose XLSX y `commissions:diagnose-store-manager`. | La excepción no marca `history_verified`, no cambia fórmulas, objetivos, Sevilla, readiness general ni snapshots definitivos. |

## Actualización final de Comisiones → Delegaciones — 2026-12-11

Esta ficha prevalece sobre las filas históricas de la revisión del 2026-12-10.
No convierte fixtures en evidencia productiva ni modifica snapshots aprobados.

| Contrato | Implementación y evidencia | Límite vigente |
| --- | --- | --- |
| Universo físico | `EligibleDeliveryOpportunityQuery::forPeriod()` y `CommercialCommissionDashboardService::buildStoreManagerProvisionalRows()` resuelven `delivery_store`; una compartida entra una vez en la tienda física y no incrementa `individual_deliveries`. | Propietario y tienda física pueden pertenecer a delegaciones distintas; no se sustituye la tienda física por `owner_id`. |
| Universo económico | `monthlyOpportunities()` se precarga una vez para el periodo sin descartar propietarios históricos por `owner_is_active`, filtra entregas elegibles, deduplica por `salesforce_id` y agrupa por propietario/equipo económico. La conciliación posterior expone por Opportunity el estado de atribución. | La pertenencia debe estar acreditada por el roster/identidad local; una identidad desconocida no se inventa ni crea penalización ni desaparece sin diagnóstico. |
| Compartidas | `financial_commission` y `garantia_total` se atribuyen una sola vez y al 100 % a `OwnerId`; el secundario recibe 0 %. | La entrega no cuenta como entrega individual; su operación puede aparecer solo como detalle informativo en la tienda física. |
| Penalización ordinaria | Desde `2026-10-01`, un KPI cumplido (10 entregas individuales, financiación zonal o garantías zonales) da 0; solo tres incumplimientos acreditados con más de tres meses dan una penalización única de 100. | Jefe de tienda seleccionado/verificado, antiguo jefe en transición, tasador y hasta tres meses están exentos. KPI desconocido sin ninguno cumplido queda pendiente; un KPI cumplido permite 0 aun con antigüedad desconocida. |
| Santa Bárbara | Alta administrativa de noviembre con `0/0` se conserva como `admin_not_applicable`/`not_applicable`, neutra para incentivos y con compras físicas independientes; `objective_status=not_applicable` y `objective_reached=false`. | No se inserta automáticamente ni se hereda a diciembre; los objetivos reales posteriores requieren confirmación administrativa. |
| Estado del objetivo | `objective_status` distingue `reached`, `not_reached`, `not_applicable` y `pending`; la interfaz, el XLSX y el diagnóstico usan `objective_status_label`. | `not_applicable` no se presenta como objetivo alcanzado ni altera el ajuste neutro 0/0. |
| Traslado laboral | `storeManagerTransferClassification()` usa intervalos verificados, consecutivos, completos y no solapados; un traslado válido conserva el contador y marca `transfer_manual_review` sin dividir subtotales. | La revisión no depende del número de tiendas físicas; intervalos solapados o contradictorios son `double_attribution_risk`. |
| Estado y auditoría | Subtotal aritmético parcial sin suelo; `store_manager_partial_estimate_total = max(0, subtotal)` solo para presentación. Live completo `calculated`; `definitive` solo snapshot aprobado. Diagnóstico `--owner` read-only. | No se aprueban parciales, no se escriben bases/Salesforce y no se alteran cierres definitivos. |

La entrega documental de esta actualización incluye `informe-comisiones.md`,
`Calculo_comisiones_comerciales.txt`, `decisiones-negocio-pendientes.md`,
`docs/ai/DECISIONS.md` y `docs/ai/HANDOFF.md`. El contrato de PR declara
`Docs-Impact: updated` y `Docs-Matrix-Impact: updated`.

## Presentación ejecutiva y exportación de Delegaciones — 2026-12-17

Esta ficha documenta únicamente la presentación y el exportador ejecutivo; no
reinterpreta la matriz económica ni los snapshots aprobados.

| Contrato | Implementación y evidencia | Límite vigente |
| --- | --- | --- |
| Tabla ejecutiva | `resources/views/reports/commercial-commissions/index.blade.php` ordena Tienda, Jefe, Meta entregas, Entregas, Ventas, Meta compras, Compras, Incentivo entregas, Incentivo compras, Reseñas, Equipo económico, Total e Incidencias. | Solo desaparecen `Compartidas` y `Estado`; `Entregas` y `Ventas` son etiquetas, no nuevos campos ni fórmulas. |
| Desglose económico | La vista usa `Ventas como propietario`, `Ventas compartidas propias`, `Total ventas`, `Incentivo ventas`, financiación, garantías, penalización, fecha laboral, antigüedad y subtotal; desde noviembre no repite el contador computable histórico. | Se conserva la distinción histórica cuando la exige el periodo; la atribución económica y la física siguen separadas. |
| Exportación ejecutiva | `CommercialCommissionDashboardController::exportDelegationsXlsx()` y `SimpleXlsxWorkbookWriter` generan `Delegaciones` con las 13 columnas ejecutivas, tipos numéricos, nulos, metadatos de periodo/estado, autofiltro y fila de subtotal conocido cuando procede. | Excluye Equipo económico, Incidencias, IDs y evidencia técnica. El exportador XLSX histórico permanece intacto y no se crean fórmulas paralelas. |
| Ámbito y cierre | El endpoint reutiliza `CommercialCommissionDashboardService`, `AreaRestrictedCommissionScope` y el snapshot candidato/definitivo del scope Delegaciones; mantiene permisos y controles de cierre. | Una exportación incompleta nunca es aprobable; los cierres definitivos no se recalculan ni se modifican. |
| Incidencias | La vista agrupa los avisos globales en un diálogo compacto `Incidencias globales (N)` y mantiene el backend, los botones locales y las restricciones por rol. | Ocultar/reagrupar avisos no cambia `dashboard.ready`, readiness, certificación ni el contrato interno. |

## Coherencia económica y candidato de cierre — 2026-12-18

| Contrato | Implementación y evidencia | Límite vigente |
| --- | --- | --- |
| Categorías visibles | `CommercialCommissionDashboardController::storeManagerEconomicPresentation()` clasifica cada fila una sola vez como `calculated`, `definitive`, `operational_provisional`, `partial_estimate` o `no_visible_amount`. El contador separado `pending_certification_count` se deriva de estados de certificación reales; `no_visible_amount_count` solo cuenta filas sin importe visible. | Un importe visible no es aprobación. Una fila operativa provisional o parcial puede contar como visible y pendiente de certificación simultáneamente; no se suman como categorías duplicadas. |
| Subtotales y auditoría | La misma proyección alimenta Blade y `storeManagerExecutiveCommissionSheet()`: ajuste de reseñas, calculado, operativo provisional adicional, estimación parcial, suma visible no certificable, total operativo completo, total calculado certificable y total definitivo. `partial_arithmetic_subtotal` y su contador recorren todas las filas con `store_manager_partial_total` numérico, sin mezclar el suelo visual. | El subtotal aritmético negativo es únicamente auditable. El parcial visible usa `max(0, subtotal)`, no puede aprobarse y no altera `total_commission`, snapshots ni cierres. |
| Gestión de aprobación | `CommercialCommissionClosureService::managementOverview()` lee el snapshot de `snapshot_version`, valida existencia, componentes requeridos, fórmula por mes/ámbito y `assertCandidateEconomicIntegrity()`; `can_approve` solo es verdadero con permiso y candidato íntegro. | No se construyen seis dashboards live para pintar la tarjeta. Readiness live solo corresponde al scope activo; `approve()` mantiene su validación server-side y falla cerrado. |
| Regresiones | `CommercialCommissionDashboardTest` cubre el reparto 16/18/1, filas desconocidas, cero real, parcial negativo/fallback, universo de auditoría, paridad de presentación XLSX y total definitivo. `CommissionMonthClosureTest` cubre candidato ausente, incompatible y válido. | Las pruebas son locales/sintéticas; no acreditan datos productivos ni autorizan despliegue. No hay migraciones ni cambios de fórmula. |

> La nueva fuente `salesforce_interest_operational_*` es independiente de la
> revisión F2 mensual estricta descrita abajo. Solo su versión activa puede
> alimentar el dashboard **administrativo provisional de un mes habilitado**: el
> universo visible son filas admitidas y no borradas, con `observed`,
> `admitted`, `quarantined` y cambios entre lecturas expuestos por separado.
> No certifica historia al cutoff, F5 ni generación oficial. Campañas puede
> consumir únicamente una **atribución provisional derivada**, con puntero,
> fuente económica y controles de disponibilidad propios; sus KPI oficiales
> conservan la generación publicada.

> La allowlist de mes solo habilita una selección; no demuestra disponibilidad
> ni evidencia. El contrato canónico usa `YYYY-MM` y conserva únicamente los
> aliases históricos `october_2026`/`november_2026`. No se declara aquí
> disponibilidad de diciembre de 2026.

> Inventario mensual provisional de Interests: `salesforce_interest_monthly_recoveries`
> no es fuente de KPI ni de informes. Solo registra inventario actual por mes
> y revisión, con soft deletes observables. Su cutoff limita `CreatedDate`, pero
> no congela el contenido actual ni certifica una lectura histórica `as-of`,
> hard deletes, F5 o cierre histórico.
> La verificación remota mensual guarda solo contadores agregados de discrepancias
> y no habilita ninguna métrica aunque resulte limpia.
> Su evidencia persistente está minimizada a metadatos técnicos y hash canónico;
> no almacena payload Salesforce ni datos personales de la respuesta remota.
> Los fallos del journal se clasifican por etapa con metadatos seguros y
> conservan checkpoint/reanudación; no activan KPI, lectores ni publicación.
> Una revisión F2 mensual aún abierta con hasta 100 diferencias de hash, sin
> diferencias de pertenencia, puede releer sólo esas identidades y debe pasar
> una segunda verificación completa antes de `verified=true`. `verified_at`
> prueba presencia, no igualdad; `hash_matched_at` distingue coincidencia y
> los IDs divergentes quedan sólo en filas restringidas del journal. Las
> huellas y `SystemModstamp` iniciales se conservan antes del ajuste. El cutoff
> limita `CreatedDate`, mientras extracción y verificación observan estado
> actual posiblemente posterior. Una F2 no verificada sigue bloqueando F2M/F5;
> la F2M vuelve a detectar cambios posteriores. No cambia ninguna ficha KPI.
> `InterestMonthlyConsolidationService` añade una etapa local de referencias a
> revisiones F2M/F5 verificadas. Su manifiesto y sus controles de identidad
> no prueban cobertura global, borrados físicos ni estado histórico `as-of`;
> no crean una generación ni cambian el puntero publicado. Ninguna ficha KPI
> adopta esta etapa como fuente: Intereses, Reservas/Ventas, Llamadas y Campañas
> conservan sus lectores y criterios de disponibilidad vigentes.

### Dependencias de Campañas e Interests durante recuperación

| Sección / evidencia | Condición de disponibilidad | Limitación |
|---|---|---|
| Campañas: summary, detalle y rankings nativos | `CampaignDashboardDatasetService::{economicEvidence,platformAvailability,metricRows}` divide el intervalo civil `Europe/Madrid` en meses cerrados completos y tramos abiertos. Un cierre exige el snapshot vigente no vacío y válido; acredita solo las plataformas que contiene. Un tramo abierto exige por plataforma el run de mayor ID con cobertura completa, `completed` y finalizado; `stats.range_start/range_end_exclusive` presentes son autoritativos y, si uno es inválido/incompleto, bloquean sin fallback a timestamps. En legado sin rango explícito, una única interpretación completa (DATETIME civil Madrid o UTC convertido) debe formar ambos límites de inicio de día; no se elige la más amplia. El fin es exclusivo y la conversión cubre DST, incluidos octubre/noviembre. `availability.platforms.*.evidence` expone `closure_snapshot`, `sync_run` o `mixed`; un bloqueo por día parcial añade `availability.period_advice.type=partial_closed_month` y los meses afectados. | El fin de cobertura es exclusivo. Un snapshot ausente/vacío/inválido, un día parcial de mes cerrado, run fallido/incompleto, límites nulos/inválidos o hueco bloquean sin usar filas diarias como sustituto del cierre. La UI ofrece el mes cerrado completo o el actual; solo la carga implícita sin parámetros puede recuperarse una vez a `current_month`, mientras una selección explícita conserva el bloqueo. `period_end_at=1970-01-01` es una incidencia histórica independiente: no se reinterpreta y solo puede diagnosticarse en lectura antes de una corrección aislada autorizada. Meta y Google se validan por separado; la evidencia económica no certifica Salesforce, atribución ni estado histórico. Leads/conversiones nativos no equivalen a Interests ni conversiones atribuidas. |
| Campañas oficiales: Interests, Opportunities, resultados comerciales, auditoría y exportaciones dependientes | Requieren generación certificada de Interests; las auditorías la comprueban explícitamente y la exportación ordinaria conserva su contrato. | La nueva atribución operativa es una fuente administrativa separada. No modifica publicación, readiness ni auditoría oficial. |
| Interests: informe y auditoría | `InterestGenerationReader` requiere publicación certificada. | El modo parcial de Campañas no publica ni certifica Interests. |

### Campañas: atribución operativa provisional por mes habilitado

Esta ficha corresponde exclusivamente a `source=operational`, lectura autorizada
por `ReportUserAccess::canViewCampaigns` (incluido el rol funcional Marketing
según la regresión actual) y clasificación permitida a los roles autorizados, y
mes habilitado en `CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` o, solo para los aliases
históricos, mediante `CAMPAIGN_OPERATIONAL_OCTOBER_2026_ENABLED` y
`CAMPAIGN_OPERATIONAL_NOVEMBER_2026_ENABLED` (todos `false` por defecto).
La resolución canónica mínima es `YYYY-MM` desde `2026-10`; no se reconoce una
variable mensual específica de diciembre. La allowlist no sustituye al run
`completed`, al puntero activo ni a la evidencia económica/relacional.
Los flags provisionales de Interests no habilitan esta fuente. La auditoría de
atribución operativa y su CSV mantienen, sin embargo, el gate adicional de
Administración/Dirección; la lectura del dashboard no implica acceso de
auditoría.
El builder deja el run `prepared`; solo
`campaigns:activate-operational-attribution` puede mover el puntero tras
revalidar las fuentes. La fuente externa es `Interes__c` con
`IN_utm_campaign__c`, `IN_utm_id__c`, `IN_utm_source__c`,
`IN_utm_medium__c`, `IN_utm_content__c`, `IN_utm_term__c` y origen original,
ya consultados por `OperationalInterestMonthlySync` y cifrados en
`salesforce_interest_operational_rows` de contrato UTM v2. El
`OperationalInterestSourceReader` fija run, mes, proyección, cutoff,
observación y cobertura; rechaza v1 y entrega únicamente Interests activos
admitidos en lotes de 500. `CampaignOperationalAttributionBuilder::build()`
descifra UTM solo durante la preparación CLI, reutiliza el matching de
`CampaignAttributionBuilderService` y persiste una fila por Interest con
adquisición válida en `campaign_operational_attributions`. `interest_key` y
`opportunity_key` son HMAC; no se guardan UTM crudos ni payloads.

| Indicador / contrato | Fuente, cálculo y evidencia local | Disponibilidad, filtros y límites |
|---|---|---|
| Habilitación mensual y disponibilidad operativa | `MonthlyOperationalPeriod` resuelve `YYYY-MM` desde `2026-10`; `CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` y los flags históricos alimentan la allowlist de Campañas. `config/monthly_operational.php` solo traduce `october_2026` y `november_2026`. | La allowlist permite seleccionar/solicitar un mes, pero no acredita evidencia. Campañas exige `campaign_operational_months.active_run_id`, run `completed`, fuente Interest/UTM, evidencia económica y relaciones vigentes. Un run `prepared` no es activo. La activación y la lectura revalidan fingerprints y cutoffs; si no coinciden, se bloquea o conserva el puntero anterior. No se afirma disponibilidad de `2026-12`. |
| Intereses atribuidos y convertidos | `Interes__c` activo del mes funcional (`functional_created_at`), origen/UTM y estado; `CampaignOperationalAttributionBuilder::{asMatchingInterest,hasAcquisitionEvidence}` y matching compartido; una fila por identidad HMAC en `campaign_operational_attributions`. El lector `CampaignDashboardDatasetService` agrupa la versión activa. | Una atribución requiere evidencia de adquisición; ausencia de UTM no significa cero del universo mensual. Tipo Venta/Tasación usa `LeadRecordTypeNormalizer` y el normalizador de campaña vigente; estado desconocido no se convierte por suposición. Desduplicación por run e Interest. Conteos enteros, sin redondeo. Solo mes, plataforma/campaña, contexto, tipo, estado, procedencia y búsqueda respaldados por columnas persistidas. |
| Campaña y método de atribución | `utm_id`, `utm_campaign`, `utm_content`, fuente/medio/canal y catálogo económico Meta/Google → `CampaignAttributionBuilderService::{operationalMetricLookup,resolveOperationalCampaign}` → `platform`, `campaign_id`, `campaign_name`, `campaign_source_type`, `attribution_method`, `match_status`. | Matching exacto/flexible, ambigüedad, exclusión y solo Salesforce conservan las reglas compartidas. No se atribuye por aproximación no acreditada. Un mes cerrado exige snapshot de cierre válido y no vacío; un mes abierto emplea únicamente runs/plataformas disponibles del tramo abierto. La evidencia económica no certifica el estado histórico de Salesforce. |
| Opportunity, reservas, ventas, compras e importe | Último run completado `report_sync_runs` de `salesforce_opportunities` y último snapshot directo completado `salesforce_opportunity_interest_direct_runs`, posterior al run Opportunity, con `stats.reference_fingerprint` hexadecimal válido de 64 caracteres; cutoff directo ≥ cutoff Opportunity ≥ observación Interest. Relación directa e inversa concordante y Opportunity no borrada observable → `CampaignPublicationReadiness::operationalOpportunityEvidence`, `CampaignOperationalAttributionBuilder::opportunitiesForBatch` y `CampaignAttributionBuilderService::operationalOpportunityFlags` → booleanos y `sale_amount` locales. | Si falta cobertura temporal, huella de referencias válida o hay relación ambigua/contradictoria, `opportunity_coverage_complete=false` y los KPI Opportunity del run se muestran nulos. El fingerprint de relación invalida la lectura ante cambio del snapshot de referencias. No se infiere por Account ni se confunde propietario actual con atribución histórica. Tasación no suma ventas; Venta no suma compras. Importes usan decimal local a dos posiciones; no se crea una fórmula económica nueva. |
| Inversión, plataformas y ratios publicitarios | `campaign_investment_closure_snapshots` para un mes cerrado; runs y métricas locales Meta/Google para un mes abierto; `CampaignDashboardDatasetService::{operationalEconomicContext,operationalSummary}` conserva fórmulas nativas de gasto y ratios. La huella del cierre incluye versión, cutoff, regla y contenido del snapshot vigente; la fuente abierta incluye runs y disponibilidad por plataforma. | La disponibilidad se determina por plataforma y cobertura efectiva. Sincronizaciones de plataforma posteriores no invalidan por sí solas un cierre; modificar el contenido del snapshot sí lo invalida aun con igual recuento. No se trata un proveedor ausente como cero. La atribución provisional no cambia cierres ni sustituye resultados nativos por conversiones Salesforce. Filtros adquiridos fuente/medio, cuenta, comercial y vehículo no están soportados y se rechazan, no se ignoran. |

**Presentación vigente de la ficha «Intereses generados».** La tarjeta de
`resources/js/reports/campaigns-dashboard.js::kpiCardsForContext()` usa el
`leads_salesforce` ya calculado por el dataset para el contexto y filtros
seleccionados: Interests atribuidos a campañas, no leads nativos de plataforma
ni universo mensual total. En la fuente oficial conserva la generación
certificada; en `operational_provisional` exige conjuntamente
`interest_dependent.status=available` y `attribution.status=available` de la
respuesta vigente y muestra la advertencia provisional. En
`platform_independent_only` muestra `—` con causa, sin convertir `null` en
cero. Las columnas y filtros de Opportunity requieren además
`opportunity_dependent.status=available`; un mes puede mostrar Interests
atribuidos sin resultados comerciales y solo muestra estos últimos cuando su
respuesta acredita cobertura. Los controles de plataforma conservan
su fuente y los CSV/auditorías conservan autorización y contrato existentes.
El contrato oficial completo se reconoce por `period_mode=interest_pivot` en
el payload legado sin `availability.mode`, o por `mode=official_complete` si
se declara; los modos desconocidos sin `interest_pivot`, la ausencia de ambos
identificadores y los fallos definitivos cierran las capacidades comerciales
hasta la siguiente respuesta
válida. En series mensuales, `result_count=null` no se recompone desde otros
campos, y un numerador o denominador ausente no se convierte en cero ni en
coste calculado; los ceros acreditados siguen siendo cero.
La tarjeta ChatGPT es exclusivamente visual, con cinco valores `—` por
contexto; no es una fuente de KPI, coste, ranking, atribución ni exportación.
En `source=operational`, `CampaignDashboardDatasetService::operationalPlatformBars()`
construye `platform_comparison` agrupando por plataforma las mismas filas de
campaña ya filtradas que alimentan los KPI. Por eso el recuento de Interests
atribuidos conserva el universo de filtros y contexto; las métricas y ratios
de Opportunity permanecen `null` si su cobertura está bloqueada. Reutiliza
filas locales en memoria, sin otro matching por nombre ni consultas adicionales.
La tarjeta ChatGPT no entra en esta agregación.
El nuevo orden Detalle → Rankings, la retirada del scroll proxy superior y
del texto agregado de exclusiones no cambian `advertisingDetailRows()`, sus
metadatos ni los universos de las fichas anteriores.

El puntero `campaign_operational_months.active_run_id` solo cambia después de
revalidar Interest, proyección, evidencia económica y relaciones dentro de una
activación fenced. Una fuente cambiada deja el run anterior visible o bloquea
la lectura dependiente; el HTTP consulta proyecciones locales, nunca Salesforce.
El CSV de campañas sigue el run fijado; la auditoría de atribución y su CSV
provisional muestran solo agregados por campaña, sin identidad individual.
La auditoría KPI individual/CSV permanece indisponible para esta fuente.
`CampaignOperationalAttributionTest` cubre las reglas sintéticas y el job
MariaDB 11 de CI añade la compatibilidad del esquema. La cobertura y las
cifras reales de cada mes habilitado requieren validación administrativa
autorizada; estas fichas no se promueven a auditoría histórica integral.

El cambio introduce un contrato de disponibilidad, no audita las fichas KPI.
La comparación de inversión, impresiones, clics, leads de plataforma, CTR y CPC
en el modo parcial y su comportamiento con datos vacíos o filtros se prueba en
`CampaignDashboardTest`; la recuperación sintética cubre snapshot cerrado,
intervalo abierto, fallo y mezcla de evidencia, sin acreditar importes ni
cobertura productiva. No se infieren fórmulas o coberturas externas no
verificadas aquí.

#### Actualización focal de acceso, periodo y presentación — 2026-11-26

Esta actualización no crea un KPI ni modifica fuente, fecha pivote, universo,
deduplicación, fórmula, umbral o exportación económica. Documenta contratos de
lectura y presentación que sí cambiaron en el diff funcional:

| Contrato | Evidencia comprobada | Estado / límite |
| --- | --- | --- |
| Lectura y mutación | `CampaignDashboardController::index()` habilita la lectura operativa para `ReportUserAccess::isAdmin()` o `isDirector()`; `CampaignDashboardDatasetService::operationalPayload()` aplica la misma autorización; `classify()` permite Administración y Dirección. | Dirección conserva la clasificación, pero recibe solo evidencia operativa resumida. `CampaignOperationalAttributionTest::test_director_can_read_provisional_attribution_and_classify_without_technical_evidence` usa fixtures y contrasta lectura sin evidencia técnica completa y clasificación permitida; no acredita producción. |
| Evidencia expuesta | Administración recibe `operational_evidence` con run, cutoff, cobertura e incidencias; Dirección recibe solo `month`, `economic_state` y `provisional`, con aviso público resumido. | Es un contrato de exposición/auditoría, no evidencia productiva. No se promueve ninguna ficha KPI. |
| Periodo inicial | `CampaignDashboardController::operationalDefaultMonth()` cruza meses habilitados con `campaign_operational_months.active_run_id` y `campaign_operational_runs.status = completed`; prioriza el mes actual `Europe/Madrid` y después el más reciente. `applyInitialCampaignPeriod()` conserva `current_month` como periodo inicial; `defaultCampaignSourceForCurrentSelection()` solo fija `operational` si el usuario está autorizado y el mes natural seleccionado coincide con el mes completado expuesto por el controlador. `operationalMonthForSelection()` incluye `current_month` y comprueba la allowlist y el rango mensual. | Si el controlador solo encuentra un mes anterior, la UI no salta a él: mantiene el mes natural y `official`. Los parámetros explícitos, cambios manuales y reset conservan sus contratos; al salir del ámbito permitido el origen vuelve a `official`. La consulta es local y no ejecuta sincronizaciones. No cambia ningún KPI, fórmula, fuente, universo, exportación ni auditoría. Evidencia sintética: `tests/js/campaign-presentation.test.mjs` cubre mes natural disponible/no completado, deep links, cambios manuales y reset. |
| Fallback | `operationalBlockedPayload()` entrega el resumen de plataforma con `operational_fallback`; el JS cambia a `official` y recarga solo si el origen operativo era implícito. Con `source=operational` explícito conserva la petición y muestra el aviso del fallback de plataforma. | No se interpreta el fallback como atribución comercial certificada ni como cero. La documentación conserva esta diferencia pendiente de verificación UI end-to-end. |
| Rankings y detalle | `mandatoryRankingKeys = []`; `loadVisibleRankings()` restaura preferencias válidas, incluido el array vacío, o usa definiciones `visible` cuando no hay preferencia utilizable; `renderRankings()` excluye fichas sin filas válidas. `sortedCampaignRows()` prioriza filas con alguna métrica comercial positiva confirmada en el detalle general. `renderCampaignTables()` aplica el selector visual `campaignDetailFilter` (`with_results`/`all`) sobre `advertisingDetailRows()` mediante `commercialResultDetailRows()`. | Preferencia de presentación, no cambio de KPI. El valor inicial `with_results` y la opción `all` se conservan en `localStorage` como `campaigns.detailFilter.v1`; no alteran el dataset, CSV ni auditoría. `campaign-presentation.test.mjs` cubre el filtro visual, la selección, la persistencia del estado vacío, el ocultamiento de vacíos y el preset inicial. |
| Exportación / auditoría | El diff no cambia los endpoints CSV ni el contrato de auditoría; la clasificación sigue siendo una mutación permitida a Administración y Dirección. | Las pruebas de acceso de `CampaignDashboardTest` contrastan lectura/exportación de Dirección, pero no acreditan datos productivos. |

#### Actualización focal de habilitación mensual — 2026-12-01

El diff funcional amplía el contrato de selección y disponibilidad, no crea un
KPI ni modifica fuente, fecha pivote, universo, deduplicación, fórmula,
umbral, nulos o redondeos. `SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS`
controla la selección HTTP de Intereses y
`CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` la de Campañas; los flags específicos de
octubre/noviembre son compatibilidad histórica y no existe una variable
mensual específica de diciembre. Los aliases solo traducen los identificadores
históricos y no prueban que haya evidencia de `2026-12`.

La matriz distingue ahora explícitamente allowlist y disponibilidad: la primera
admite el mes, mientras los lectores necesitan una proyección/run validado y
los punteros, fingerprints y cutoffs actuales. En Campañas, `prepared` no es
`active`; solo la activación revalidada puede mover el puntero. En HTTP se
mantienen los controles de acceso, `no-store, private` y el cierre de auditorías
individuales/exportación provisional ya documentados. El comando de proyección
KPI de Intereses y la automatización operativa compartida validan actualmente
el mes mediante el dominio de Campañas; esta divergencia frente a la selección
HTTP de Intereses queda pendiente de aclaración y no cambia ninguna ficha KPI.

### Interests: recuperación inicial desde estado actual

`InterestInitialCurrentRecoveryService::recover()` construye una candidata
desde una semilla inicial no publicada, reconcilia `Interes__c` con el mapeo
F2 existente y reconstruye F5 para esa candidata. La certificación específica
precede a una publicación separada. Las lecturas actuales F2/F5 no están
acotadas por `SystemModstamp` al watermark: no acreditan fotografía histórica
ni simultaneidad exacta. `InterestGenerationTest` cubre semilla, ausencia de
publicación y autorización explícita con cliente simulado; la cobertura real
y el rendimiento quedan pendientes. Esta nota no audita ni modifica fórmulas,
filtros o universo de los KPIs.

Estado: **estructura pendiente de auditoría inicial**. Esta entrega no certifica
ningún KPI ni traslada reglas históricas sin comprobarlas con código, pruebas y
fuentes. Las fichas se incorporarán en una tarea posterior, una por KPI y
siempre asociadas a una pestaña o sección real.

## Contrato de ficha KPI

Cada ficha verificada debe contener estos campos, con referencias concretas y
valor `No aplica` justificado cuando corresponda:

1. Informe.
2. Pestaña o sección real.
3. Identificador estable del KPI.
4. Nombre visible del KPI.
5. Descripción y significado.
6. Fuente externa.
7. Objeto y campo API de Salesforce, si aplica.
8. Tabla y columna local, si aplica.
9. Sincronizador responsable.
10. Fecha pivote y zona horaria.
11. Universo de registros.
12. Filtros e inclusiones.
13. Exclusiones.
14. Deduplicación y clave de identidad.
15. Fórmula exacta explicada, sin copiar el archivo PHP.
16. Redondeos, umbrales y coeficientes.
17. Tratamiento de nulos y división por cero.
18. Configuración y vigencia de parámetros.
19. Archivo y método PHP responsables.
20. Tests que validan el cálculo.
21. Exportación o auditoría disponible.
22. Estado de verificación: pendiente, verificado o discrepancia.
23. Commit de referencia comprobado.

Un cambio funcional que altere KPI, fuente, universo, filtro, fórmula o
trazabilidad debe actualizar el documento del informe y esta matriz en el mismo
diff. Si todavía no existe ficha verificada, se registra la evidencia y el
impacto como pendiente; no se crea una ficha de 23 campos por conjetura. Si el
cambio documentado no afecta a ningún KPI, la descripción de la PR declara
`Docs-Matrix-Impact: unchanged` con razón técnica y ruta de evidencia revisable.
La matriz indexa la evidencia y no crea una segunda especificación
contradictoria. Una discrepancia conserva referencias a las dos evidencias y
queda pendiente de decisión humana.

## Índice de informes y secciones pendientes

### Intereses (ruta histórica Leads)

Auditoría inicial pendiente. Secciones y KPIs concretos por verificar contra
la interfaz actual. Referencias: [reglas vigentes de Intereses](reglas-negocio-leads.md)
y [documentación general](Documentacion_general_informes_y_contraste_salesforce.md).

### Reservas / Ventas

Auditoría inicial pendiente. Pestañas y KPIs concretos por verificar contra la
interfaz actual. Referencias: [informe de Reservas / Ventas](informe-reservas-ventas.md)
y [documentación general](Documentacion_general_informes_y_contraste_salesforce.md).

### Llamadas

Auditoría inicial pendiente. Secciones y KPIs concretos por verificar contra
la interfaz actual. Referencias: [informe de Llamadas](informe-llamadas.md)
y [documentación general](Documentacion_general_informes_y_contraste_salesforce.md).

### Campañas

Auditoría inicial pendiente. Secciones y KPIs concretos por verificar contra
la interfaz actual. Referencias: [informe de Campañas](informe-campanas.md)
y [documentación general](Documentacion_general_informes_y_contraste_salesforce.md).

#### Registro focalizado: Detalle y Campañas a revisar

Base contrastada: 01d3aa8ad428ad413f184741d9a4f2314696f1fe más diff Fase A.

| Contrato afectado | Evidencia implementada | Impacto y estado de auditoría |
| --- | --- | --- |
| Universo del detalle | advertisingEligibility()/advertisingDetailRows(), resources/js/reports/campaign-presentation.js; renderCampaignTables(), campaigns-dashboard.js | Meta/Google, sin procedencias Salesforce sin gasto atribuible y spend finito > 0; solo presentación. No cambia API/CSV/atribución. Auditada la exclusión visual sintética; trazabilidad completa de adquisición pendiente. |
| Coste por compra | CampaignDashboardDatasetService::withRatios()/divide(); cost_per_purchase = spend / purchases | Fórmula existente intacta; denominador cero o null produce null; divide redondea a cuatro decimales. Solo selección y presentación monetaria cambian. Auditoría integral de compras/origen/fecha/deduplicación pendiente. |
| Resultados y coste por resultado | resultCountForRow()/costPerResultForRow(); columnDefinitions y columnAllowedInContext() JS | Se retiran solo del detalle/selector; permanecen fórmulas funcionales y datos de API/CSV y otros bloques. No equivale a compras. |
| Benchmark y top 8 de Campañas a revisar | CampaignDashboardDatasetService::reviewCampaigns() | Elegibilidad publicitaria antes de medias por tipo; promedio de costes por resultado positivos no nulos, cuatro decimales; Coste alto > 2 × media. Mismos motivos y prioridad; universo cambia solo aquí. |
| Estado publicitario | historicalStatusPresentation(); MetaCampaignSyncService, GoogleCampaignSyncService y clientes | Sigue histórico, no remoto vigente. Fase B pendiente de aprobación, sin nueva fuente implementada. |

##### Fuentes contrastadas y límites de esta revisión

MetaAdsClient consulta insights y campañas; MetaCampaignSyncService persiste
metric_date, spend, campaign_status y campaign_effective_status en métricas
diarias. GoogleAdsClient consulta campaign.status con segmentos/métricas;
GoogleCampaignSyncService persiste metric_date y campaign_status. El dataset
usa el período solicitado y snapshots aprobados cuando proceden; no se cambian
fechas pivote, zonas, identidades, reglas de atribución, first touch ni deduplicación.
La fuente CRM canónica documentada es Interest (aliases técnicos leads_salesforce
no significan Lead); no se ha hecho una auditoría nueva de los campos API CRM
ni se ha consultado Salesforce. La clasificación funcional no se deduce aquí del
nombre. Configuración y sincronizaciones permanecen intactas.

El costo visible conserva el valor backend; Intl.NumberFormat es-ES/EUR muestra
dos decimales y los inválidos del detalle usan — con motivo. No se convierte null
en cero. El conjunto recibido no se muta. exportRows() y los CSV conservan filas
ocultas del detalle. Pruebas: CampaignDashboardTest (integridad cerrada y
exportación, denominadores aprobados, benchmarks/top 8 publicitarios) y
campaign-presentation.test.mjs (elegibilidad, formato y migración de columnas).

Pendiente: fichas completas por KPI (fuente/campo API, tabla/columna, fecha
pivote, universo/deduplicación y configuración de extremo a extremo) y auditoría
de otros informes, fuera del alcance. Este registro no certifica esos contratos.
La propuesta de estado actual se detalla en
[CAMPAIGN_CURRENT_STATUS_PROPOSAL](ai/CAMPAIGN_CURRENT_STATUS_PROPOSAL.md).
Reglas funcionales vigentes: [Informe de Campañas](informe-campanas.md).

#### Iteración UX de rankings y filtros (2026-11-19)

| Contrato afectado | Evidencia implementada | Impacto y estado de auditoría |
| --- | --- | --- |
| Rankings de CTR, CPC y conversión Interest → Opportunity | `CampaignDashboardDatasetService::platformOnlyRankings()`; `withRatios()`; `resources/js/reports/campaigns-dashboard.js::rankingDefinitions()/loadVisibleRankings()/renderRankings()` | Se muestran por defecto mejor/peor CTR, mejor/peor CPC y mayor/menor `lead_to_opportunity`; cada lista toma hasta cinco filas y exige valor no nulo. CTR/CPC conservan sus métricas existentes; `lead_to_opportunity = opportunities / leads_salesforce`, donde el alias público `leads_salesforce` representa Interests. No cambian fuente, universo, deduplicación, fórmula económica, API, CSV ni auditoría. Auditoría completa de los KPI de adquisición y campos externos/API pendiente. |
| Formato de porcentajes | `campaigns-dashboard.js::percentFormatter()/formatPercentRatio()`; `tests/js/campaign-presentation.test.mjs` | La presentación pasa de una a dos cifras decimales con `Intl.NumberFormat('es-ES')`. No cambia el valor JSON, el redondeo backend ni la ordenación numérica. Verificado mediante prueba JavaScript sintética; no es certificación productiva. |
| Detalle y filtros de presentación | `resources/views/reports/campaigns/index.blade.php`; `campaigns-dashboard.js::renderCampaignTable()`; `resources/css/reports/leads-dashboard.css` | La tabla queda siempre visible con scroll interno; se retira la columna Estado actual de la UI, se elimina el cajón de Filtros avanzados y «Columnas» se etiqueta «Filtro». El backend conserva sus parámetros y contratos de filtrado; API/CSV y persistencia no cambian. Estado actual sigue siendo un contrato histórico documentado, no un KPI auditado. |
| Limpieza de filtros y período seleccionado | `campaigns-dashboard.js::bindResetFilters()`; `campaign-presentation.test.mjs` | «Limpiar filtros» vacía solo los filtros aplicables y conserva el preset, `source` y las fechas vigentes. Un mes operativo válido no se sustituye por `last_30_days` ni cruza cierres económicos. Es una regla visual: no cambia el dataset, KPI, exportaciones, cierres o snapshots. |

La prueba `campaign-presentation.test.mjs` es la evidencia disponible para esta
iteración. No se consultaron Salesforce ni bases de datos y no se ejecutaron
sincronizaciones. La matriz conserva la auditoría inicial como pendiente y no
rellena los 23 campos de una ficha KPI por inferencia.


### Comisiones

Auditoría inicial pendiente en cada una de las seis pestañas reales:

| Pestaña | Estado | Referencia funcional |
| --- | --- | --- |
| Comerciales | Pendiente | [Comisiones](informe-comisiones.md) y [cálculo comercial](Calculo_comisiones_comerciales.txt) |
| Delegaciones | Pendiente | [Comisiones](informe-comisiones.md) |
| Call Center | Pendiente | [Comisiones](informe-comisiones.md) |
| Contact Center | Pendiente | [Comisiones](informe-comisiones.md) |
| Área Manager | Pendiente | [Comisiones](informe-comisiones.md) |
| Financieros | Pendiente | [Comisiones](informe-comisiones.md) y [guía financiera](informe-comisiones-financieras.md) |

#### Financieros — staging VN/VO y sustitución temporal de Cristina (2026-12-15)

Esta revisión contrasta el comportamiento local implementado y sus tests. No
promueve la pestaña a KPI certificado: el contrato Salesforce/API de la
clasificación VN/VO y del indicador canónico de financiación sigue pendiente.
La documentación histórica de julio se conserva separada de esta regla de
diciembre. No se consultaron Salesforce, bases de datos ni producción.

| Campo del contrato | Cadena contrastada | Estado y límites de auditoría |
| --- | --- | --- |
| Informe y pestaña real | `Comisiones Comerciales → Financieros` → `FinancialCommissionDashboardService::build()` → `financial-tab.blade.php`; exportación XLSX `Financieros`, `Financieros detalle` y `Detalle financieros` | Desde `2026-12-01` se muestran filas por segmento y un total consolidado. El total consolidado y el desglose de segmentos no se deben sumar entre sí. Las filas en revisión no entran en los agregados; sus Opportunity IDs quedan en `diagnostics`. |
| Fuente externa y campos API | Opportunity Salesforce para `Fecha_firma_contrato__c`, `StageName`, `Tipo_de_registro_oportunidad__c`, `RecordType.Name`, `Owner.USR_SEL_Delegacion__c`, `Delegacion_del_propietario__c`, `zona_financiera__c`, `OPP_BUS_Vehiculo_de_interes__c`, `OPP_BUS_Vehiculo_de_interes__r.Name`, `OPP_BUS_Vehiculo_de_interes__r.Family`, `OPO_FOR_Importe_total__c`, `Importe_financiado__c`, `Comisi_n_Financiera__c`, `OPO_DIV_Descuento_financiera__c`, `Garant_a_Total__c`, `Inter_s_elegido__c` | El contrato real confirmado para esta PR usa `Product2.Family`: `Nuevo`, `Ocasión`, `Seminuevo` y vacío/null con relación recuperada. Otros valores siguen pendientes; la activación continúa bloqueada por `contract_verified=false`. |
| Persistencia y sincronización | `SalesforceOpportunitySyncService::buildOpportunitySoql()` → `queryOpportunities()`/`syncBySalesforceIds()` → `saveRecord()` → `FinancialVehicleClassificationResolver` → `salesforce_opportunities`; comando `SalesforceSyncOpportunitiesCommand` | La clasificación y financiación se materializan en la misma sincronización, se conserva el payload crudo y `updateOrCreate` es idempotente. El modo por periodo vuelve a leer alta/reserva/firma para detectar cambios de Family sin depender de `LastModifiedDate`; no se añade N+1 ni scheduler global. |
| Migraciones y rollback local | `2026_12_15_090000_add_financial_vehicle_classification_to_salesforce_opportunities.php` y `2026_12_15_091000_create_commercial_commission_financial_attributions.php` → `FinancialCommissionAttributionMigrationTest` | El `down` retira únicamente las columnas/índices de staging y la tabla de atribuciones de esta feature. No elimina `salesforce_opportunities` ni cierres o snapshots compartidos; la prueba local verifica la restauración y la reaplicación idempotente. No se ejecutó rollback productivo. |
| Columnas y atribución local | `salesforce_opportunities.financial_vehicle_segment`, `salesforce_opportunities.financial_financing_status` → `FinancialCommissionDashboardService`; `commercial_commission_financial_attributions` (`portfolio_key`, `segment`, responsables original/efectivo, `effective_from`, `effective_until`, `reason`, actores) → `FinancialCommissionAttributionService::periodIndex()` + resolución por fecha | `effective_until` es exclusivo y `NULL` abierto. La migración inicial registra `vn_financiado|vn` y `zona_cristina|vo` hacia `denisse_aguirre` desde `2026-12-01`; el responsable original de VO Cristina se conserva. La atribución se resuelve con `cv_signed_date` de cada Opportunity; intervalos inválidos/solapados fallan cerrado. La tabla local no sustituye evidencia Salesforce. |
| Fecha pivote y universo | `cv_signed_date` dentro de `[inicio del mes, inicio del siguiente)`; `stage_name` distinto de `Cerrada perdida`; fórmula de tipo `Venta`/`Cambio` y fallback a `record_type_name` | El contrato histórico de Financieros se mantiene. Desde diciembre se exige además clasificación VN/VO; no se mezclan `CreatedDate`/`CloseDate` y no se exige CV firmado, owner activo, gestión de venta ni financiación pagada. |
| Filtros y exclusiones VN/VO | `normalizeVehicleSegment()` y `normalizeFinancingStatus()` → `mapOperation()` | Para VN, la financiada exige `status=financed` e importe financiado positivo y usa cartera transversal Denisse; la no financiada con importe no positivo queda excluida; estado ausente/contradictorio queda en revisión. VO no se infiere desde una clasificación ausente y VO Cristina solo se reasigna mediante vigencia local. Zona desconocida sigue sin responsable automático. |
| Identidad y deduplicación | `Opportunity.Id` → `SalesforceOpportunity.salesforce_id`; sync `updateOrCreate()` por `salesforce_id` y deduplicación de respuestas por ID; agregación financiera por `responsible_key|segment` y delegación | `OwnerId` conserva la identidad del comercial propietario y no selecciona al responsable financiero. Denisse es una clave local de atribución efectiva, no un API name Salesforce verificado. |
| Fórmula, umbrales y redondeo | `aggregateMetrics()` → `summarizeResponsible()` por segmento → `consolidateResponsibleSegments()`; configuración mensual de tramos | No se crean tramos VN/VO nuevos. Cada segmento aplica los bloques vigentes: porcentaje financiado, beneficio/rentabilidad válido y garantía; el interés vacío/excluido solo retira el bloque 2. La rentabilidad consolidada es informativa y usa únicamente `profitability_eligible_amount_financed`; no selecciona coeficientes combinados. Importes y comisiones se redondean a 2 decimales; ratios a 2; la vista muestra coeficientes como porcentajes con 4 decimales en el desglose. |
| Nulos y estado de publicación | Opportunity local → `FinancialCommissionDashboardService::mapOperation()` conserva `NULL`; `VN + not_financed + importe explícito 0` se excluye antes de exigir campos económicos irrelevantes; contradicciones, clasificación/financiación ausente o atribución inválida → `integrityIssues`; candidato persistido → `CommercialCommissionClosureService::financialDashboardIntegrityIssues()` | `contract_verified=false` por defecto, `ready=false` para diciembre y posteriores. La integridad también consulta el flag vigente: si se desactiva, el candidato no definitivo falla cerrado en aprobación, exportación, auditoría y pestaña financiera; el snapshot definitivo histórico se conserva. No se convierte una fila incompleta en VO ni un `NULL` económico en cero. |
| Componentes de cierre y regularización | `CommercialCommissionClosureService::REQUIRED_COMPONENTS_BY_SCOPE` y `financialDashboardIntegrityIssues()` | El scope `financials` exige `sales` e `incentives`. `cancellations` y `adjustments` pertenecen al cierre de Comerciales y no se aplican automáticamente a VN/VO. El guard afecta al candidato no definitivo de diciembre o posterior; un snapshot definitivo histórico no se reinterpreta ni se invalida por esta regla. Cualquier regularización sigue pendiente de decisión, evidencia y pruebas. |
| Presentación, exportación y auditoría | Blade de Financieros; `financialExportPayload()` reutiliza snapshot candidato/definitivo si existe y, si no, live; `financialBreakdownSheet()` y `financialDetailSheet()` conservan origen y vigencia | Auditor activo de `financials` puede exportar solo el XLSX financiero; no recibe otros scopes/CSV. La hoja histórica `Financieros` mantiene su formato; el desglose identifica tipo de fila, responsable efectivo/original, cartera, regla, financiado elegible B2 y observaciones de no suma. Los coeficientes se rotulan como decimales y los ratios como porcentajes. VN financiada se presenta como cartera transversal; una mezcla se etiqueta `Varias carteras`. |
| Evidencia de tests | `FinancialVehicleClassificationResolverTest` y `SalesforceOpportunitySyncServiceTest`: valores exactos, familia vacía/null, relación incompleta/ausente, no verificados, financiación e idempotencia; `FinancialVehicleClassificationDiagnosticTest`: universo común y razones; `CommercialCommissionDashboardTest`: separación VN/VO, atribución Denisse, exclusión VN no financiada incluso con campos ausentes, contradicción, compatibilidad histórica y bloqueo sin contrato; las suites existentes cubren permisos, XLSX, cierres y atribución. | Evidencia sintética/local. La carga de vigencias es una consulta por informe, sin N+1. No hay sincronización productiva, datos productivos ni aprobación productiva de cierre. |
#### Correcciones de integridad económica y preparación autorizada — PR #201

Esta actualización documenta contratos vigentes y no promueve ninguna ficha a
KPI certificado. La evidencia es local/sintética; no acredita una ejecución
productiva ni una clasificación VN/VO de Salesforce.

| Contrato afectado | Cadena funcional contrastada | Estado y límites de auditoría |
| --- | --- | --- |
| Rapidez de Tasadores | `CommercialCommissionDashboardService::speedVehicleId()`/`speedVehiclePlate()` → identidad entrante de Cambio; `sameVehicle()` → coincidencia estricta ID/matrícula; `resolveAppraiserSpeedDetails()` → primera salida válida y deduplicación por ciclo físico. | Tasación usa el vehículo adquirido; Cambio como compra usa `appraised_*`; Venta/Cambio como salida usa `vehicle_interest_id`/`vehicle_plate`. Identidad ausente o contradictoria no genera incentivo. Los límites `<30`, `30-60` y `>60` permanecen en la fórmula vigente. |
| Preparación autorizada de Delegaciones | `CommercialCommissionSourceReadinessService` → `historicalAuthorizationAvailable()`/`resolveHistoricalAuthorization()` → `assertAuthorizedStoreManagerDashboardEconomicIntegrity()` → snapshot con `closure_authorization` y proyección de pantalla/XLSX. | El importe operativo completo se conserva separado del total técnico; `NULL`, estados e incidencias originales permanecen. La autorización no verifica fuentes bloqueadas ni permite incidencias económicas, globales, duplicidades o identidades incompletas. Castellón extraordinario sigue limitado a noviembre de 2026. |
| Exportación financiera general | Snapshot definitivo/candidato válido → `CommercialCommissionClosureService::financialExportPayload()` → `CommercialCommissionDashboardController::financialExportSheets()` → hoja histórica `Financieros` y detalle `Financieros VN VO`. | Un definitivo no se recalcula. Si Financieros no es certificable, Dirección/Administración conserva los demás ámbitos y recibe una hoja inequívoca sin importe económico. La clasificación VN/VO solo acepta el valor explícito de Salesforce; no hay heurísticas. |
| Incompletitud financiera | Opportunity local → `FinancialCommissionDashboardService::mapOperation()` conserva `NULL`; cualquier campo económico obligatorio ausente deja `ready=false` y vacía las filas económicas. | Un `NULL` no se presenta como cero, definitivo ni aprobado. Un cero explícito sí es un valor económico válido. La exportación específica de Financiero responde conflicto hasta completar evidencia. |
| Regularización económica | `CommercialCommissionAdjustmentService::appraiserSpeedAdjustmentEvidence()` → clave canónica/idempotencia → estado `pending` → `authorize()` → confirmación externa `apply()`. | Beneficiario, oportunidades, vehículo, fechas, banda e importe se verifican server-side. El mes de aplicación es explícito y abierto; no se desplaza. No se ejecutan pagos ni se modifican snapshots. Registros históricos sin clave/evidencia suficiente bloquean duplicados. |
| Flag VN/VO de diciembre | `SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false` → bloqueo fail-closed desde diciembre de 2026. | El flag no restaura la lógica anterior, no habilita heurísticas y no autoriza sincronización Salesforce. |

#### Revisión focal del hotfix de Intereses, Resumen y Comisiones — 2026-11-27

Las fichas KPI completas siguen pendientes: esta sección indexa únicamente los
contratos afectados por el diff frente a `b563137` y no inventa los 23 campos
de una ficha verificada. La evidencia funcional y los tests tienen prioridad
sobre las descripciones históricas anteriores de esta matriz. No se consultaron
Salesforce, bases de datos ni producción.

| Contrato afectado | Cadena funcional contrastada | Estado y límites de auditoría |
| --- | --- | --- |
| Resumen Ejecutivo — métrica visible «Intereses» y fallback operativo mensual | `Interes__c`/generación publicada → `InterestGenerationReader` → `SalesforceInterestDashboardDatasetService::executiveLeadTotal()`; si lanza `InterestDatasetUnavailable`, `OperationalInterestMonthlyReader::executiveDailyTotal()` lee `salesforce_interest_operational_rows` del run/proyección activos, `is_deleted=false` y rango de `functional_created_at` en `Europe/Madrid`, con revalidación de puntero de mes y actividad. `ExecutiveDailyDatasetService` conserva la evaluación, el baseline y el redondeo del motor ejecutivo; `ExecutiveSummaryService` presenta la etiqueta «Intereses». | Vigente para el hotfix; el fallback solo afecta a Intereses. Cuenta filas locales cubiertas y devuelve estado provisional/parcial. Sin fuente o cobertura válida, la muestra queda no evaluable/incidente y su valor presentado es `null`, no cero. Reservas y Ventas mantienen sus lectores. No hay ficha KPI de 23 campos verificada ni test nuevo específico de toda la cadena en este diff; `ExecutiveSummaryPageTest` sí contrasta la etiqueta visible. |
| Intereses provisionales — octubre/noviembre, acceso y ámbito Comercial | Flag mensual → `LeadDashboardController`/`LeadDashboardDataController` → `ReportUserAccess::canViewInterestDashboard()`; Comercial exige `salesforce_user_id`. `ObservedInterestOwnerProjection::ownerKey()` calcula HMAC-SHA256 con `app.key`; `SalesforceInterestDashboardDatasetService::filters()` y `October2026ProvisionalInterestDashboardDatasetService::projectionRows()` fijan el ámbito antes de filtros/agregados. Lectura local: `OperationalInterestMonthlyReader` o proyección mensual/administrativa validada. | Vigente; Administrador, Dirección y Comercial con owner Salesforce acceden, Viewer y Comercial sin owner no. El ID Salesforce y la clave HMAC no se muestran como nombres ni en controles visuales; los contratos internos conservan sus claves técnicas. `MonthlyInterestProvisionalReaderTest` y `October2026ProvisionalInterestReaderTest` cubren acceso, ámbito y ausencia de escaneo de journals mensuales. Auditoría histórica, exportación provisional y certificación as-of siguen pendientes/no disponibles. |
| Intereses provisionales — nombres, técnicos y delegaciones comerciales | `InterestTechnicalOwnerClassifier` añade `desbloqueos hr`; `decorateLead()` deriva `owner_key`, `owner_is_technical` y nombre seguro; `October2026ProvisionalInterestDashboardDatasetService::commercialRows()` excluye técnicos y `missing`; sus agrupaciones por delegación excluyen `Asignación no acreditada`, sin modificar el bucket global. Los nombres persistidos continúan cifrados en la tabla de propietarios. | Vigente para presentación y alcance comercial observado, no asignación histórica. La suma de la pestaña Comercial no representa el total global cuando existen propietarios técnicos/ausentes. No se promueve elegibilidad histórica ni delegación al cierre. Las regresiones de octubre comprueban la reducción de filas de distribución y la identidad HMAC. |
| Intereses provisionales — mensajes y presentación | `resources/js/reports/leads-dashboard.js::renderSummary()` muestra período, `provisional` y corte; `resources/views/reports/leads/index.blade.php` retira el banner provisional extenso y el aviso de zona. La tarjeta de Intereses sin asignar conserva la semántica de owner técnico observado; los metadatos globales se acotan en ámbito Comercial. | Cambio de presentación vigente; no modifica fórmula, fuente ni exportación oficial. `tests/js/leads-unavailable.test.mjs` y los tests de lectores comprueban la retirada del banner y los mensajes sanitizados. |
| Comisiones — pestañas Call Center y Contact Center para Dirección | `ReportUserAccess::canViewCallContactCommissionDetails()` permite rol Dirección además de Administrador; el controlador/vista conserva la pestaña solicitada y el detalle existente. | Cambio de acceso/presentación vigente. No cambia fuente, universo, fórmula, readiness, cierres, auditoría, exportaciones ni acciones administrativas. `CallCenterCommissionDashboardTest` y `CommissionVisibilitySecurityTest` comprueban ambos accesos y que Dirección no recibe acciones administrativas. |

| Resumen Ejecutivo — simplificación mensual y resumen de campañas | `ExecutiveSummaryService` conserva el dataset diario y expone sus acumulados MTD para las tres tarjetas visibles; `CampaignDashboardDatasetService::monthlyPlatformInvestment()` reutiliza `economicEvidence()`, `platformAvailability()` y `metricRows()` por plataforma, manteniendo el universo económico de Google Ads y Meta Ads. | Vigente para presentación mensual. No cambia las fórmulas de Intereses, Reservas o Ventas ni la deduplicación económica. Cada plataforma mantiene disponibilidad independiente; una fuente bloqueada conserva `null`, mientras un cero acreditado sigue siendo cero. La UI ya no muestra salud técnica, alertas o cobertura, que permanecen en el contrato interno. |
| Intereses — asignación operativa observada de Call/Contact Center | `ObservedInterestDelegationResolver` reutiliza el roster temporal de `ContactCenterCommissionRosterService`, las identidades acreditadas de `CallCenterCommissionDashboardService` y `ObservedInterestOwnerProjection::ownerKey()` para las claves HMAC existentes. `SalesforceInterestDashboardDatasetService` y `October2026ProvisionalInterestDashboardDatasetService` aplican el resultado antes de filtros, selectores y agrupaciones; una asignación de equipo no sustituye la zona almacenada. | Vigente solo como presentación operativa en lectura. No modifica owner keys, snapshots, delegaciones de origen ni certifica responsables históricos. Los propietarios técnicos siguen fuera de tablas/selectores de Comerciales y dentro del total global. Los nombres ambiguos, los tramos de roster no vigentes y los usuarios no acreditados no se convierten en Call/Contact Center. |

La apertura de Call/Contact para Dirección y la visibilidad provisional de
Intereses son contratos de acceso/presentación; no se deben convertir en fichas
KPI económicas. La documentación histórica que aún diga «solo Administrador»
o «datos reconstruidos» queda supersedida para este hotfix y se conserva solo
como histórico cuando así se indique en el documento funcional.

#### Importación externa de responsables — noviembre de 2026 (2026-12-15)

Esta evidencia empresarial se mantiene fuera de Git y no acredita por sí sola
una liquidación productiva.

| Campo del contrato | Evidencia comprobada | Estado / límite |
| --- | --- | --- |
| Archivo y forma | `commissions:import-delegation-manager-evidence <csv> --contract=store-manager-2026-11 --dry-run`; cabeceras `delegation_id,delegation_name,manager_id,manager_name,month,source,reference,recorded_by,evidence_type`. | 34 filas `2026-11`, 30 `month_end`, 4 `provisional_month_end`, 26 responsables distintos, `source=it_confirmation` y delegaciones únicas; no se versionan las asignaciones del CSV. |
| Responsable de cierre | `DelegationManagerEvidenceService` persiste `confirmed-close` o `provisional-close`; `DelegationManagerHistoryResolver::resolveOperational()` selecciona una confirmación única al último instante del mes. | `month_end` y `provisional_month_end` no promueven `history_verified`; contradicciones quedan `ambiguous`; el contrato excluye Badajoz y no altera Málaga física. |
| Persistencia y protección | `validateBatch()`, `recordBatch()` y `CommercialCommissionClosure::STATUS_DEFINITIVE`. | Dry-run read-only; persistencia atómica/idempotente; un cierre definitivo del periodo aborta el lote. No hay Salesforce HTTP ni sincronización productiva. |
| Validación posterior | `commissions:diagnose-store-manager 2026-11 --global-incidents`. | Expone responsable anterior/nuevo, tipo/procedencia, provisionalidad, conflictos, incidencias y cierre; no habilita aprobación ni convierte una asignación en cobertura histórica completa. |

#### Plan de jefes de tienda desde octubre de 2026 — evidencia local y roster automático (2026-12-10)

Esta sección no es una ficha KPI verificada. El código conecta el cálculo con la
pestaña **Delegaciones**, el snapshot de cierre y la hoja XLSX. La fuente de
adscripción automática es la réplica local de Salesforce (`salesforce_users` y
`commercial_delegation_snapshots`), no una consulta durante la lectura; no se
ha ejecutado una conciliación productiva ni se promueve el plan a certificado.
La discrepancia de tiendas de entrega y de roster se conserva explícitamente.

| Campo del contrato | Evidencia comprobada | Estado / límite |
| --- | --- | --- |
| Informe | Comisiones. | Focal; no certificado. |
| Pestaña o sección real | Delegaciones; plan `october_2026`, con objetivos variables posteriores a octubre; diagnóstico read-only de entregas. | Confirmado en `CommercialCommissionDashboardService`, `ReconcileStoreManagerDeliveries` y Blade. |
| Identificador estable | `store_deliveries_incentive`, `store_purchases_incentive`, `store_deliveries_incentive_status`, `store_purchases_incentive_status`, `deliveries_count`, `individual_deliveries_count`, `shared_deliveries_count`, `objective_status`, `objective_status_label`, `team_components.<salesforce_user_id>.subtotal`, `team_subtotals.<salesforce_user_id>`, `total_commission`, `target_source`, `diagnostics.store_manager_delivery_reconciliation`, `diagnostics.store_manager_economic_reconciliation`, `diagnostics.store_manager_purchase_reconciliation`. | Claves de payload; los diagnósticos añaden recuentos, evidencias y filas pendientes por Opportunity/tasación. La conciliación económica clasifica `economic_team_attributed`, `owner_not_eligible`, `identity_unknown`, `economic_membership_unknown`, `transfer_manual_review`, `excluded_by_eligibility_rule` y `double_attribution_risk`; el diagnóstico de compras incluye `eligible_unique_by_store` para comparar cada `purchases_count` del dashboard con el mismo conjunto resuelto. Los incentivos individuales pueden estar calculados mientras el total de tienda sigue pendiente; no se declaran KPIs oficiales. |
| Estado derivado de roster | `team_roster_status`, `team_member_count`, `team_observed_member_count`, `team_provisional_member_count`, `store_manager_local_status`, `store_manager_local_status_code`, `store_manager_global_status`, `total_commission_local_provisional`, `total_commission`. | El Team/State/Total separa observado, verificado, provisional, estado local/global y total calculado/definitivo. El total local provisional es diagnóstico; un cálculo completo live puede mostrar `total_commission` como `calculated`, pero solo un snapshot de Delegaciones efectivamente aprobado se etiqueta como definitivo. |
| Nombre visible | Incentivos entregas tienda, Incentivos compras tienda, Reseñas/Ajuste reseñas, Entregas físicas, Entregas individuales, Desglose equipo, Total final. El desglose principal del equipo se limita a número efectivo, entregas, financiación, garantías, penalización, subtotal, fecha laboral y antigüedad. | La vista distingue entregas propias no compartidas, compartidas propias, total como propietario y `Entregas propias computables`; desde `2026-11` el último incluye compartidas propias. Los contadores observados y las participaciones secundarias siguen en diagnóstico/auditoría y XLSX. |
| Significado | Incentivos por volumen de la tienda, ajuste de reseñas, subtotales individuales y suma final conciliada. Una transferencia real que cruza tiendas conserva el contador mensual y el incentivo teórico, pero marca revisión manual y no presenta dos subtotales completos. | Vigente en código; pendiente de evidencia productiva. |
| Fuente externa | Opportunity; endpoint interno de reseñas; referencia aprobada de objetivos de octubre controlada por el repositorio; `User` sincronizado a `salesforce_users`; `commercial_delegation_snapshots` con `delegation_source_value` y `last_observed_at`; metadata de `User` descubierta por `describe('User')` y campo de antigüedad confirmado/configurado por negocio. Desde `2026-11-01`, `User.CreatedDate` es una excepción explícita adicional solo para antigüedad de Comisiones. | El roster automático consume solo la réplica local después del sync mensual; no hay SOQL en el dashboard. Un snapshot abierto solo se verifica si una observación real posterior cubre el fin del mes; sin ella queda provisional. La procedencia productiva, la cobertura histórica real y la acreditación de una ejecución productiva siguen pendientes. Un candidato técnico nunca equivale a aprobación; `CreatedDate` solo se admite con configuración literal, metadata accesible `date`/`datetime` y estado `approved`; la referencia de octubre es independiente de la tabla mutable y su ausencia o invalidez bloquea el cierre. |
| Objeto/campo API Salesforce | `User.Id`, `User.Name`, `User.Profile.Name`, `User.USR_SEL_Delegacion__c`, `User.IsActive`; `Opportunity.Fecha_firma_contrato__c`, `OPO_CAS_Contrato_CV_firmado__c`, `RecordType.Name`, `StageName`, `Tienda_de_entrega__c`, `OPP_BUS_Tasacion__c`, `OPP_BUS_Tasacion__r.TAS_BUS_Delegacion_de_compra__c`, `Delegacion_de_la_tasacion__c`, `Entrega_Compartida__c`, `Garant_a_Total__c`, `Comisi_n_Financiera__c`; `User.<employment_date_field>` tras coincidencia con `SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD`, incluido `User.CreatedDate` únicamente con configuración literal y `describe('User')` compatible. | Mapeo de identidad y adscripción contrastado en `SalesforceMonthlyUsersSyncService`; el roster automático consume la réplica local y no hace SOQL en el dashboard. Mapeo económico contrastado en `SalesforceOpportunitySyncService::saveRecord()` y resolución en `SalesforceUserEmploymentDateFieldResolver`. `Entrega_Compartida__c` solo participa en volumen/desglose físico; reseñas no usan `Resena__c` en este plan. La detección semántica ordinaria excluye `CreatedDate`, login y actividad; la excepción no sirve para responsables, snapshots, roster ni otros informes. |
| Tabla/columna local | `salesforce_opportunities.*`, incluido `delivery_store`, `owner_delegation`, `report_owner_delegation`, `purchase_*`; `store_manager_commission_targets.*` incluido `source_type`, `source_month`, `modified_by`, `imported_by`; `commercial_commission_target_events.*`; `commercial_commission_closures.*`, `commercial_commission_snapshots.*`, `store_manager_commission_roster_members.*` incluido `source`, `coverage_from`, `coverage_to`, `imported_by`, `salesforce_delegation_manager_history.*`, `commercial_delegation_snapshots.*` incluido `delegation_source_value`, `last_observed_at`, `hr_employment_dates.*`; `salesforce_users.salesforce_id`, `name`, `user_delegation`, `is_active`, `employment_date`, `employment_date_field`, `employment_date_source`, `employment_date_synced_at`, `employment_date_evidence_status`; reseñas en caché interna. | Los objetivos de noviembre y posteriores se materializan por cadena desde la referencia persistida anterior, pero el conjunto puede ampliarse por alta administrativa. Cierres/snapshots gobiernan la escritura y la coincidencia del candidato; desde noviembre `hr_employment_dates` es histórico, no fallback. Las migraciones del roster son aditivas y no eliminan evidencia. |
| Sincronizador/importador | `SalesforceOpportunitySyncService`; `ImportStoreManagerCommissionTargets`; `StoreManagerCommissionTargetService::materializeForMonth()`, `resolvePhysicalStore()` y `addForMonth()`; editor `CommercialCommissionFormulaSettingsController::updateTargets()`; diagnóstico `ReconcileStoreManagerDeliveries`/`reconcileStoreManagerDeliveries()`; `ImportHrEmploymentDates`; `ImportStoreManagerCommissionRoster`/`StoreManagerTeamRosterEvidenceService`; `SalesforceUserEmploymentDateFieldResolver`/`SalesforceMonthlyUsersSyncService`; `CommercialDelegationSnapshotService`; `SalesforceStoreManagerRosterSyncService`; `salesforce:sync-monthly-commercial`; endpoint vía `CommercialCommissionDelegationReviewsService`; refresco `commissions:refresh-internal-reviews`. | Los objetivos guardan hash/etiqueta/procedencia. El importador exige `YYYY-MM`, protege octubre con 34/907/499 y permite conjuntos no vacíos desde noviembre. La alta posterior exige zona y objetivos enteros, rechaza `Malga` ambiguo/duplicados y registra actor, operación y evento. El diagnóstico es read-only; owner/report-owner son evidencia, no fallback. El sync mensual precarga objetivos, usuarios, identidades y filas de roster por mes, mantiene una transacción mensual y mide ausencia de N+1; un fallo técnico del roster conserva `report_sync_run.status=completed` para no bloquear los datasets generales, marca `stats.overall_status=partial`, devuelve fallo para reintento y continúa Leads/Tasks/Events/summaries. No hay evidencia de ejecución productiva. |
| Fecha pivote/zona | `cv_signed_date` en `[inicio del mes, inicio del siguiente)`; cobertura roster por mes e intervalo `[coverage_from, coverage_to)` evaluada contra cada operación; fecha laboral Salesforce evaluada al último día natural del mes; reseñas solicitadas por `m-y` y `fetched_at`. En la excepción `User.CreatedDate`, el `datetime` externo se normaliza a fecha civil `Europe/Madrid` antes de persistirse. | Fechas de Opportunity son DATE; una fecha laboral posterior al cierre es `pending_future` y no genera penalización. La acreditación del timezone externo real queda pendiente de verificación productiva, aunque la normalización local está fijada explícitamente en `Europe/Madrid`. |
| Universo | Octubre mantiene 34 objetivos y 907/499; desde noviembre el conjunto autorizado es el de filas materializadas/importadas del mes, potencialmente variable. Entregas `Venta`/`Cambio` o nombre Facilitea, firmadas y no perdidas; compras `Tasacion`/`Cambio` firmadas, no perdidas y con los tres campos de atribución física presentes para atribuirlas. | `EligibleDeliveryOpportunityQuery` no filtra owner activo, delegación, zona ni gestión. El resolvedor de compras recibe todas las oportunidades del periodo con tasación, incluidas las que tienen evidencia física incompleta, para impedir que una fila válida del mismo grupo certifique la tasación; una fila sin tasación conserva una incidencia de fuente separada. |
| Filtros/inclusiones | Resolución contextual de `delivery_store` y de `purchase_delegation_id`/nombre; requisitos de tres campos de compra; roster verificado y User ID con identidad local; responsable histórico de cierre verificado; cobertura de rotaciones verificada para todo el mes; reseña disponible con snapshot técnico válido. Las compartidas cuentan una vez como volumen físico y sus bases económicas del propietario resuelto entran en su equipo. `resolvePurchaseAttributions()` resuelve una sola atribución por tasación para dashboard y diagnóstico y sus resultados se exponen por tienda en `diagnostics.store_manager_purchase_reconciliation`. | La cobertura de fuente es bloqueante para certificación. Desde noviembre, tienda de entrega vacía, `Malga`, desconocida, ambigua, una contradicción ID/nombre o una tasación con cualquier oportunidad incompleta es `delegation_global_issues`; owner/report-owner solo se conservan como evidencia. Un User ID del roster sin identidad local mantiene el componente pendiente. |
| Exclusiones | Contrato no firmado, fecha fuera del mes, `Cerrada Perdida`, tipo no elegible, compra sin identidad física, identidad `missing`/`unknown`/`ambiguous`/`contradiction`, conflicto, repetición intermensual o tienda de compra no objetivo; referencia aprobada de octubre ausente/inválida; objetivo con SHA-256/etiqueta distinta; métricas de reseñas ausentes o incoherentes; histórico de responsable no verificable; fecha laboral no aprobada o futura. | Un pendiente o conflicto se retira del conteo y de `eligible_unique`, bloquea el total mediante `delegation_global_issues` y conserva `unresolved_evidence`/`purchase_conflict_evidence` con todas las referencias de Opportunity de la tasación. Una contradicción conserva el ID y el nombre originales y no permite certificar por preferencia silenciosa del ID. El diagnóstico separa `other_configured_delegation` de `unknown_delegation`; no trata otra tienda configurada como desconocida ni certifica ninguna cifra productiva. |
| Deduplicación/identidad | Objetivos por `month/store_key`; compras por `purchase_appraisal_id` y la identidad física `purchase_delegation_id` + clave canónica de `purchase_delegation_name`; filas y entregas por `salesforce_id`; roster automático/manual por `(month, delegation_key, salesforce_user_id, coverage_from, source)`. Los cuatro IDs confirmados prevalecen sobre nombres solo cuando no existe una contradicción: un alias inequívoco de otra tienda produce `contradiction`; un ID Salesforce no catalogado solo puede usar un nombre histórico no perteneciente a esos cuatro alias cuando coincide con una clave autorizada del mes; `Malga` no produce clave salvo que un ID confirmado resuelva la tienda. Palma/Mallorca convergen en `store_key = palma`. La resolución compartida compara todas las identidades físicas de una tasación; el mismo ID físico y clave es duplicado, pero IDs físicos distintos son conflicto y se retiran del conteo. Una tasación firmada en más de un mes también queda fuera. Coberturas solapadas del mismo usuario y mes bloquean el componente; fuentes automáticas y manuales corroborativas se conservan y las tiendas distintas quedan en conflicto pendiente. | En la identidad física de compra no se usa `User.CreatedDate`, owner como fallback ni `delivery_store`; el ID físico original se conserva como evidencia aunque la clave provenga del nombre histórico autorizado. La excepción de `User.CreatedDate` solo afecta a la antigüedad de Comisiones y un User ID actual no sustituye un intervalo histórico cerrado. |
| Fórmula | Tramos de objetivo 90/100 % sobre el volumen físico de tienda; desde `2026-11` el incentivo de entregas propias usa `<10/10--11/12/13+` sobre no compartidas más compartidas propias del propietario, deduplicadas por Opportunity; octubre conserva la regla anterior. Los mínimos zonales usan el mismo contador computable; las bases financieras y de garantía del propietario entran una vez. La antigüedad usa `fecha + 3 meses naturales < fin de mes`: `<=3` no penaliza; `>3` con los tres KPI acreditados como incumplidos aplica una sola penalización de 100 EUR, y un KPI cumplido la neutraliza; desconocido sin cumplido queda pendiente. Jefe verificado, antiguo jefe en transición y `commission_appraiser` están exentos. El ajuste de reseñas es `-150` con cero reseñas y media nula, `+150` con media `>=4` y `-150` con media válida inferior a 4. | Fórmula del calculador contrastada; no implica datos reales. |
| Redondeo/umbrales | Incentivo de mínimo y subtotal a dos decimales; media de reseñas sin redondeo previo; `max(0)` solo en total final. La aprobación compara el ajuste derivado con tolerancia de 0,009. | Umbrales confirmados por `StoreManagerCommissionPlanCalculator`; `3.995` queda bajo 4. |
| Nulos/división por cero | Objetivo/financiación/roster incompletos mantienen `null`, `pending_source` o total local provisional; objetivo cero es `not_applicable`. En Store Manager, `Garant_a_Total__c = NULL` explícito en Salesforce equivale a garantía `0,00 €` válida para incentivo, penalización, subtotal y total operativo; campo no recuperado o error de mapeo mantienen la garantía pendiente. `financial_commission` conserva su nulidad pendiente y la excepción no se extiende a Financieros ni reseñas. Evidencia laboral `candidate_unapproved`, `discovery_*`, `approved_missing_value`, `approved_invalid_value` o fecha futura mantiene el componente pendiente; una fecha válida conservada de una ejecución anterior no se reutiliza si el estado dejó de ser `approved`. En octubre, una referencia aprobada ausente/inválida falla cerrado. Recuento cero con media nula es reseña válida; métricas ausentes, payload contradictorio o media fuera de 0--5 mantienen el ajuste nulo y rechazan el snapshot. | La incidencia global de fuente bloquea Delegaciones y mantiene el total definitivo nulo; el total local provisional es solo diagnóstico y no remunera intervalos no verificados. |
| Configuración/vigencia | `StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM = 2026-10-01`; referencia aprobada de octubre independiente de la tabla mutable, validada a 34/907/499 con SHA-256/etiqueta repetidos por fila; roster importable con procedencias admitidas y cobertura por mes; `source-scoped` automático; cierres definitivos protegidos; caché interna según `services.internal_reviews`; versión de snapshot vigente. Cada fila del snapshot conserva objetivos, fuente y claves de tienda; `team_subtotals` queda indexado por usuario. Las migraciones aditivas son `2026_12_10_090000_add_source_value_to_commercial_delegation_snapshots.php`, `2026_12_10_100000_allow_multiple_roster_sources.php` y `2026_12_10_110000_add_last_observed_at_to_commercial_delegation_snapshots.php`. | No hay ejecución productiva ni autorización externa del roster documentada; tampoco se acreditó la procedencia empresarial del archivo de objetivos. |
| PHP responsable | `SalesforceUserEmploymentDateFieldResolver`; `SalesforceMonthlyUsersSyncService`; `CommercialDelegationSnapshotService`; `SalesforceStoreManagerRosterSyncService`; `StoreManagerTeamRosterEvidenceService`; `StoreManagerTeamRosterService`; `ImportStoreManagerCommissionTargets::assertWriteAllowed()` y `canonicalTargetDefinitions()`; `StoreManagerCommissionTargetService::materializeForMonth()`, `resolvePhysicalStore()`, `addForMonth()` y `updateForMonth()`; `CommercialCommissionDashboardService::reconcileStoreManagerPurchases()`, `reconcileStoreManagerDeliveries()`, `resolvePurchaseAttributions()`, `purchaseAuditEvidence()`, `buildStoreManagerProvisionalRows()` y `storeManagerTeamComponents()`; `ReconcileStoreManagerDeliveries`; `DelegationManagerHistoryResolver`; `StoreManagerCommissionPlanCalculator`; `CommercialCommissionClosureService`; `StoreManagerCommissionTargetService::approvedReferenceForMonth()`; `CommercialCommissionDashboardController::storeManagerCommissionSheet()`. | La guarda de importación y el editor bloquean la fila de cierre de Delegaciones bajo transacción; la materialización y el roster automático no alteran cierres/snapshots definitivos y el candidato pending queda protegido. El cierre exige evidencia laboral aprobada y no futura para meses post-corte, salvo exenciones. |
| Tests | `SalesforceStoreManagerRosterSyncTest`, `StoreManagerCommissionPlanCalculatorTest`, `StoreManagerSettlementIntegrationTest`, `StoreManagerCommissionTargetImportTest`, `StoreManagerCommissionTargetInheritanceTest`, `SalesforceUsersDelegationSyncTest`, `CommercialCommissionSourceReadinessTest`, `CommissionGovernanceEvolutionTest`, `StoreManagerTeamRosterEvidenceImportTest`, `CommercialCommissionDelegationReviewsServiceTest`, `ImportHrEmploymentDatesTest` y regresiones de cierre. | Cubren reconstrucción e idempotencia, observación posterior real y ausencia de seguimiento, transferencia posterior al cierre, hueco sin fallback actual, esquema incompleto, medición de consultas por volumen, `Malga` ambiguo, coexistencia/conflicto manual/automático, IDs/nombres físicos confirmados, IDs Salesforce sintéticos de 15/18 caracteres para Palma y Pamplona, deduplicación y conflicto por tasación, diagnóstico de entregas missing/ambiguous, evidencia owner sin fallback, nuevas tiendas sin objetivo, herencia variable, alta administrativa auditada, protección de octubre/cierres y regresiones previas. Son fixtures/simulaciones y no acreditan Salesforce, roster real ni autorización productiva. |
| Exportación/auditoría | Payload de Delegaciones con `purchase_conflict_evidence` por fila, `diagnostics.store_manager_purchase_reconciliation` con `eligible_unique_by_store`/`unresolved_evidence`, diagnóstico de compras con `conflict_evidence`/`unresolved_evidence` y diagnóstico read-only de entregas con `rows`/`pending_rows`; tabla Blade y hoja XLSX `Delegaciones` con `Entregas físicas`, `Entregas individuales`, `Compartidas`, subtotales por usuario, roster verificado/observado, estado local/global, total local provisional, total definitivo e incidencias; snapshot de cierre y auditoría de entregas existente. | La vista y el XLSX muestran estado, contador/texto de incidencias y las incidencias globales; el comando de compras y el dashboard conservan el detalle técnico por tasación sin escribir. La evidencia bruta y los IDs técnicos no se proyectan como columna XLSX. Los miembros observados se muestran para diagnóstico pero los intervalos no verificados no producen economía. El contrato de responsables es un CSV externo, no una exportación del informe, y se valida con `--contract=store-manager-2026-11`. |
| Estado de verificación | `observed`, `provisional`, `conflict`, `invalid_identity` o `verified` por componente; la pestaña sigue sin ficha KPI certificada. | La excepción está definida en código y documentación, pero falta acreditar en producción el campo Salesforce real, una ejecución autorizada, cobertura histórica completa, identidades locales completas, conciliación productiva y cifras reales de noviembre/Palma. Un total local provisional no equivale a liquidación. |
| Commit de referencia | Base de esta tarea `608370e9a3b1fa6a9dbf4e7a950ff6dd1f631d95`; implementación y documentación entregadas en `f4055ded4c3b12075cc7b4fa2dce684b4bfe10a3`. | El validador de PR requiere el cuerpo real de la PR. La delegación documental fue invocada pero no devolvió resultado utilizable; el agente principal aplicó el fallback y revisó el diff. |

#### Actualización focal — resultado operativo y compartidas entre delegaciones (2026-12-10)

Esta actualización supersede las filas de estado/roster del corte anterior para
la lectura vigente. No promueve ninguna ficha a KPI verificado: la pestaña
`Delegaciones` sigue pendiente de auditoría productiva y no se consultaron
Salesforce, bases de datos ni producción.

| Campo del contrato | Evidencia contrastada y límite |
| --- | --- |
| Informe y pestaña real | **Comisiones → Delegaciones**; tabla Blade, resumen de Store Manager, hoja XLSX `Delegaciones` y comando `commissions:diagnose-store-manager YYYY-MM`. Las otras cinco pestañas no cambian. |
| Identificadores/estado | `store_manager_operational_status`, `store_manager_operational_complete`, `store_manager_partial_total`, `store_manager_operational_total`, `store_manager_display_status_code`, `store_manager_status`, `team_operational_member_count`, `team_external_participant_count`, `team_unresolved_participant_count`, `store_manager_created_date_exclusions` e `issues_by_category` del diagnóstico read-only. `estimated_provisional`, `partial` y `pending_economic` son estados de presentación; `certifiable_complete` es una guarda interna. Un cálculo live completo se presenta como `calculated`; `definitive` solo se añade al payload servido desde un snapshot de Delegaciones efectivamente aprobado. No se crea un KPI oficial nuevo. |
| Fuente/API externa | `Opportunity.Fecha_firma_contrato__c`, `OPO_CAS_Contrato_CV_firmado__c`, `RecordType.Name`, `StageName`, `Tienda_de_entrega__c`, `Entrega_Compartida__c`, `Garant_a_Total__c` y `Comisi_n_Financiera__c`; `User.Id`, `Name`, `Profile.Name`, `USR_SEL_Delegacion__c`, `IsActive`, `CreatedDate` aprobado y `Comision_Tasador__c`. El responsable usa evidencia local derivada de histórico; el dashboard no consulta Salesforce. |
| Tabla/columna local | `salesforce_opportunities.owner_id`, `shared_delivery_id`, `cv_signed_date`, `delivery_store`, `financial_commission`, `garantia_total`, `raw_payload`; `salesforce_users.salesforce_id`, `name`, `created_date`, `profile_name`, `user_delegation`, `is_active`, `commission_appraiser`, `employment_date`, `employment_date_field`, `employment_date_source`, `employment_date_evidence_status`; `salesforce_delegation_manager_history.*`; `store_manager_commission_roster_members.*`. |
| Sincronizador | `SalesforceMonthlyUsersSyncService::trackedUserIds()` incorpora los `owner_id` y `shared_delivery_id` locales a un refresco `WHERE Id IN (...)` por lotes, sin duplicar la consulta de refresco. `CommercialCommissionDelegationReviewsService::forMonthAndDelegations()`/`normalizePayload()` conserva `technical_status`, `technical_reason`, ubicación y estado HTTP de la reseña. Las pruebas `SalesforceUsersDelegationSyncTest::test_oportunidades_compartidas_recuperan_owner_y_participante_en_un_batch` y `CommercialCommissionDelegationReviewsServiceTest` lo contrastan con datos sintéticos. |
| Responsable de cierre | `DelegationManagerHistoryResolver::resolveOperational()`: cierre `history_verified` → `verified_closing`/`historical_closing_evidence`; candidato histórico único → `provisional_candidate`/`partial_historical_evidence`; última observación inequívoca → `provisional_current`/`latest_current_observation`; varios o ninguno → `ambiguous`/`unresolved`. Nunca promueve `history_verified`. Rotación parcial es alerta, no bloqueo autónomo desde octubre. |
| Roster operativo | `StoreManagerTeamRosterService::resolveOperational()` usa miembros verificados, observaciones con identidad válida y usuarios locales activos con delegación normalizada coincidente y perfil comercial o `commission_appraiser`. La resolución estricta exige cobertura verificada por usuario e intervalo; una evidencia provisional distinta mantiene la fila provisional aunque exista otra verificada. Una transferencia acreditada con intervalos consecutivos y no solapados une la cobertura del periodo sin exigir mes completo en cada tienda, conserva la vigencia por delegación y atribuye operaciones por fecha; no es conflicto ni fallback. Desde noviembre un CreatedDate aprobado posterior al cierre excluye el candidato y conserva su procedencia en el diagnóstico. |
| Fecha pivote/zona | Entregas por `cv_signed_date` en `[inicio, siguiente mes)`; cobertura del roster por el día completo dentro de `[coverage_from, coverage_to)`; el responsable se evalúa al último instante del mes. La normalización laboral previa conserva `Europe/Madrid`; no cambia en este diff. |
| Universo/filtros | Entregas elegibles firmadas, no perdidas, Venta/Cambio o Facilitea, atribuidas por `delivery_store`; no se filtra owner activo para el volumen físico. Las oportunidades compartidas se cuentan una vez en la tienda. |
| Exclusiones | Tienda física vacía/desconocida/ambigua, conflictos globales, datos económicos faltantes, roster económico individual no resoluble, operación individual de propietario fuera del contrato e incertidumbre material de participante mantienen el contrato pendiente según corresponda. Un propietario individual fuera del equipo conserva `economic_attribution_contract` y `penalty_applied=0.0`; no se incorpora por la entrega física. Un participante externo compartido no se excluye del detalle físico ni bloquea la tienda por sí mismo; uno desconocido que solo aparece en compartidas se diagnostica sin crear automáticamente un miembro económico. |
| Identidad/deduplicación | Operaciones por `salesforce_id`; owner y participante compartido se muestran como relación física informativa. La clasificación externa exige una adscripción válida a otra delegación, por roster operativo o `salesforce_users.user_delegation`; una delegación nula, vacía, desconocida o ambigua queda `membership_unknown`, sin penalización ni adscripción inventada. No usa el owner como fallback de tienda ni duplica el volumen. |
| Regla económica compartida | El participante externo no entra en `team_components` de la tienda física y no genera allí incentivo, penalización ni bloqueo. Cada comercial conserva su delegación económica. La financiación y la garantía de la compartida se acumulan una sola vez en el equipo económico del propietario resuelto, incluso si la tienda física es otra. |
| Fórmula | `store_manager_partial_total` suma componentes numéricos conocidos; el total operativo exige equipo operativo, KPI de entregas/compras y reseñas disponibles; el total definitivo exige la guarda certificable, fuentes locales completas, ausencia de incidencias de certificación y ausencia de incidencias globales. Una transferencia cuyo reparto de penalización pueda cambiar el importe mantiene esa penalización pendiente y evita dos cargos independientes al mismo comercial/mes. |
| Umbrales/redondeo | No cambia el calculador de objetivos ni los mínimos individuales. El parcial conocido se redondea a dos decimales y el total operativo aplica `max(0)`. Las reglas de media de reseñas y de financiación/garantías permanecen las documentadas. |
| Nulos | Componente desconocido permanece `null`; el diagnóstico distingue `partial`, `pending_economic` y estado canónico pendiente. Para Store Manager, `salesforce_null` en `Garant_a_Total__c` se calcula como cero válido; `field_not_retrieved` y `sync_mapping_error` permanecen pendientes. `available_zero` y `available` siguen distinguidos, y la regla no altera `financial_commission`, Financieros ni reseñas. |
| Configuración/vigencia | Plan desde `StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM`; la preparación/readiness sigue esperando el estado canónico calculado, aunque la presentación pueda mostrar un resultado operativo o parcial. |
| PHP responsable | `CommercialCommissionDashboardService::{buildStoreManagerProvisionalRows,storeManagerTeamComponents,opportunityFieldDiagnostic,classifySharedParticipantMembership,operationCoveredByOperationalRoster}`; `DelegationManagerHistoryResolver::{resolve,resolveOperational}`; `StoreManagerTeamRosterService::{resolve,resolveOperational,verifiedCoverageCoversPeriod}`; `CommercialCommissionDelegationReviewsService::{forMonthAndDelegations,normalizePayload}`; `CommercialCommissionSourceReadinessService::inspect`; `DiagnoseStoreManagerCommissionsCommand::handle`; exportador `CommercialCommissionDashboardController::storeManagerCommissionSheet()`. |
| Tests | `StoreManagerSettlementIntegrationTest` cubre `CreatedDate` posterior con/sin evidencia del periodo, hueco compatible/contradictorio, candidato actual sin historia, transferencia consecutiva, no duplicación de penalización, `Garant_a_Total__c` nulo válido/cero y mínimos/nulos faltantes; `CommercialCommissionDelegationReviewsServiceTest` distingue cero válido, mapping ausente y error remoto; `DiagnoseStoreManagerCommissionsCommandTest` cubre el diagnóstico read-only por categorías. `CommissionGovernanceEvolutionTest` y `SalesforceUsersDelegationSyncTest` cubren, respectivamente, candidato/rotación y precarga owner/participante. Son regresiones sintéticas, no evidencia productiva. |
| Exportación/auditoría | Blade muestra procedencia del jefe, miembros económicos/verificados/provisionales, participantes externos, desglose compartido, estados, subtotal parcial, total operativo e incidencias; la hoja XLSX añade incidencias de pertenencia, exclusiones temporales, causas de subtotales y estados de campos económicos dentro del diagnóstico exportado. El total live se etiqueta como calculado; «Total definitivo» y `definitive` se reservan al snapshot de Delegaciones aprobado. El comando read-only emite JSON local por categorías y consulta el estado de cierre sin materializar objetivos. |
| Seguridad/rendimiento | Se mantienen IDs técnicos solo en el detalle autorizado; no se añaden secretos, PII ni datos productivos. El refresco de usuarios agrupa owner/participante en lotes y la lectura del dashboard usa réplica local. |
| Estado y referencia | Ficha KPI no verificada; falta conciliación productiva, fuente externa autorizada, cobertura histórica completa y cifras reales. Base de comparación de esta revisión: `b7d9d270b9c84adda2a91015e50b47eccbe94ad8`; el worktree no tiene commit de la tarea y el SHA final queda pendiente. |

#### Actualización focal — economía de compartidas, reseñas confirmadas y excepción de Badajoz (2026-12-11)

Esta adenda actualiza la trazabilidad de la pestaña **Comisiones →
Delegaciones** sin convertir fixtures en evidencia productiva ni alterar
snapshots aprobados.

| Campo del contrato | Evidencia contrastada y límite |
| --- | --- |
| Entregas compartidas | La entrega entra una vez en `deliveries_count`; `individual_deliveries_count` conserva el contador físico no compartido. Desde `2026-11`, `computable_individual_deliveries` y el KPI/incentivo económico del propietario incluyen también la compartida propia una sola vez; octubre conserva la exclusión. `financial_commission` y `garantia_total` entran una sola vez en la economía del propietario `OwnerId`; el secundario recibe 0 y no se añade al equipo físico. |
| Reseñas | `CommercialCommissionFormulaConfigService::GOOGLE_REVIEWS_LOCATION_BY_DELEGATION` conserva Málaga/Málaga Centro, añade Almacha → Málaga Centro, Ortega → Málaga, Santa Bárbara → Málaga Santa Barbara y corrige Manresa → `HR Motor Manresa`. Son alias del endpoint, no identidades físicas/económicas ni objetivos. La respuesta acreditada de noviembre para Manresa (9, media 4,11) usa la fórmula vigente y produce `+150 EUR`. |
| Excepción Badajoz | `storeManagerReviewExceptionFor()` autoriza únicamente `badajoz`, desde `2026-11`, con `remote_error`/`transport_error`: ajuste 0, `not_applicable`, etiqueta «No aplicable — delegación cerrada». Readiness y cierre exigen código/etiqueta/importe coherentes; otras delegaciones siguen bloqueando. |
| Parciales/estados | `store_manager_partial_total` conserva el subtotal aritmético; `store_manager_partial_estimate_total` aplica suelo cero solo a la presentación y no es aprobable. El live completo es `calculated`; `definitive` solo procede de snapshot aprobado. |
| Diagnóstico/exportación | Blade, XLSX y `commissions:diagnose-store-manager` exponen estado técnico, motivo, localización, HTTP, fecha, estado económico y excepción de reseñas; también separan subtotal aritmético, estimación visible y total canónico. Los logs remotos no incluyen credenciales, cabeceras ni cuerpos. |
| Tests | `StoreManagerSettlementIntegrationTest`, `CommercialCommissionSourceReadinessTest`, `CommercialCommissionDelegationReviewsServiceTest`, `CommercialCommissionDashboardTest`, `DiagnoseStoreManagerCommissionsCommandTest` y `CredentialSecurityTest` cubren alias, mes `11-26`, Manresa con localización válida y ajuste calculado por la función existente, cero válido/error, Badajoz 404, excepción autorizada/no autorizada, compartidas y parciales. Son pruebas sintéticas; la evidencia remota de Manresa no se hardcodea en el cálculo. |
| Pendientes | El reparto interdelegación deja de ser pendiente cuando OwnerId, elegibilidad y pertenencia económica están resueltos. Málaga Santa Bárbara tiene autorización transitoria administrativa 0/0 desde noviembre, no heredable a diciembre; los objetivos reales posteriores siguen pendientes de confirmación. No se modifican cierres ni sincronizaciones productivas. |

#### Actualización focal del importador de objetivos (2026-11-26)

El diff sin commit frente a `8ae9cf6998343a73d077f5f2ace02a4b18e955a2`
mantiene la fuente administrativa del CSV y los contratos de objetivos de
octubre, pero hace explícita su dependencia del cierre de Delegaciones. La
guarda se evalúa dentro de la transacción que hace el `upsert` y bloquea la fila
del cierre; no introduce una nueva fuente, KPI, fórmula, fecha pivote,
universo, filtro o exportación. Un candidato `pending_approval` es inmutable
respecto de sus objetivos congelados: para cambiarlo hay que preparar de nuevo
el candidato. El test nuevo es evidencia de estos límites de gobierno, no de
datos productivos ni de una ejecución de importación.

#### Corte de evidencia laboral de Delegaciones (2026-12-09)

La implementación añade una evidencia local aditiva para la atribución de
antigüedad del equipo: `SalesforceUserEmploymentDateFieldResolver` ejecuta
`SalesforceClient::describe('User')`, considera candidatos solo los campos de
tipo fecha con semántica explícita de empleo/inicio y no confunde el candidato
con aprobación empresarial. El API name solo se usa cuando coincide con
`SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD` configurado tras la confirmación
del negocio; entonces el estado es `approved`. `CreatedDate`, login, actividad y
campos de Opportunity/delegación/tienda se rechazan como candidatos semánticos
ordinarios; `CreatedDate` solo tiene la excepción explícita documentada abajo y
el API name no se infiere.
La implementación distingue `candidate`, `ambiguous`, `unavailable`,
`approved_field_unavailable` y `approved`, además de estados por usuario como
`approved_missing_value`, `approved_invalid_value` y `candidate_unapproved`.
La migración
`2026_12_09_120000_add_employment_evidence_to_salesforce_users_table` añade la
columna de fecha, API name, procedencia, instante de sincronización, estado de
evidencia e índices.

El corte funcional es `2026-11-01`: noviembre y meses posteriores usan solo
esta evidencia Salesforce sincronizada localmente, mientras que los meses
anteriores conservan la evidencia histórica de RR. HH. La regla de cierre es
la de tres meses naturales al último día del mes; menor o igual a tres meses no
recibe la penalización ordinaria por mínimos, y solo una antigüedad superior a
tres meses con algún mínimo individual incumplido aplica 100 EUR. Responsable
verificado y tasador marcado `commission_appraiser` quedan exentos. Una fecha
posterior al cierre queda `pending_future` y no penaliza. Si una ejecución
posterior invalida el descubrimiento o el valor, la última fecha válida se
conserva para auditoría pero no se reutiliza para calcular. Los datos económicos
ausentes siguen siendo nulos/pendientes.

#### Excepción explícita `User.CreatedDate` para antigüedad (2026-12-10)

Desde `2026-11-01`, la configuración literal
`SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD=CreatedDate` habilita una ruta
separada de la detección semántica ordinaria. `SalesforceUserEmploymentDateFieldResolver`
solo devuelve `approved` si `describe('User')` encuentra el campo exacto,
accesible y de tipo `date`/`datetime`; no basta con que el nombre exista en la
configuración. `SalesforceMonthlyUsersSyncService` lo proyecta una sola vez en
el SOQL, conserva la identidad por `User.Id`, y guarda la fecha normalizada en
`salesforce_users.employment_date` con API name, procedencia
`salesforce.User.CreatedDate`, instante de sync y estado de evidencia. Un valor
nulo o inválido queda `approved_missing_value`/`approved_invalid_value`; no
habilita el cálculo. La regla de tres meses naturales, penalización, exenciones,
nulos y redondeos es la ya documentada, sin KPI nuevo ni cambio de fórmula.

La excepción no autoriza a usar `CreatedDate` para `salesforce_delegation_manager_history`,
`commercial_delegation_snapshots`, `store_manager_commission_roster_members` ni
para reconstruir responsables, delegaciones o coberturas históricas. Tampoco
afecta a las otras cinco pestañas. Los tests nuevos son sintéticos y cubren
metadata inaccesible/no compatible, aprobación explícita, ausencia/invalidación,
SOQL sin duplicado, idempotencia y conversión `Europe/Madrid`; la autorización y
la ejecución productiva siguen pendientes.

Las incidencias de fuente de Delegaciones se separan en el contrato
`delegation_global_issues`: bloquean readiness y cierre y dejan el total de
tienda pendiente sin duplicar la misma incidencia en cada fila. En particular,
la resolución global compartida por dashboard y diagnóstico compara la
identidad física completa de cada tasación; un conflicto cruzado bloquea el
total, excluye la tasación y conserva `purchase_conflict_evidence` y
`conflict_evidence` con referencias de Opportunity. La vista y el XLSX exponen
estado e incidencias, no el detalle bruto de esa evidencia; la fecha laboral y
su API name se limitan a roles de auditoría.
`commissions:reconcile-store-manager-purchases` es un diagnóstico read-only de
la réplica para deduplicación por tasación y no certifica el recuento
productivo de Palma. La identidad física combina tasación, ID de delegación y
clave canónica; Palma/Mallorca usan `palma`, y el diagnóstico separa
`other_configured_delegation` de `unknown_delegation`. El sincronizador
refresca directamente los User ID del roster; una identidad ausente en la
réplica queda pendiente. Tests de resolver, sync, fórmula, exenciones,
Palma/Mallorca, deduplicación, conflictos cruzados con ambas superficies,
otras/desconocidas y cierre son sintéticos; el campo Salesforce real, el
roster productivo y las cifras de noviembre siguen pendientes.

#### Plan económico de Contact Center — roster y evidencia (2026-09)

| Contrato comprobado | Evidencia implementada y límites |
| --- | --- |
| KPI / pestaña | Tabla de agentes Contact Center y bloque independiente `Responsable Contact Center`; se activan desde `2026-09`. Meses anteriores conservan el plan legado. |
| Fuente, réplica y fecha pivote | Agentes: `salesforce_leads` alimentado por `report_sync_runs.dataset = leads_dashboard`, filtrado por `appointment_setter_id`, `appointment_capture_date` y marca `appointment_call`/`appointment_store`; reservas y entregas: `salesforce_opportunities` por fecha de reserva/firma. Responsable y bonus: Opportunities elegibles por `cv_signed_date` con `EligibleDeliveryOpportunityQuery`. `salesforce_users.created_date` determina el umbral. No hay consulta Salesforce durante el render. |
| Universo, exclusiones e identidad | Sólo los User IDs de `contact_center_commission_roster_members`; no existe fallback por nombre, alias, Lead o teléfono. Se excluyen Leads con `is_deleted` o `salesforce_master_record_id`, y los Leads sin marca de cita. Los hechos se deduplican por `salesforce_id` y por mes de su evento, y cuentan solo si caen en alguno de los tramos vigentes. La etiqueta visible es la del tramo más reciente; no divide la comisión. Las entregas de compañía se deduplican por `salesforce_id`; Product2 es conciliación informativa. |
| Fórmula, nulos y redondeo | Conversión entera `reservas*100 >= citas*umbral`, con 5 % antes del tercer aniversario mensual de alta y 7 % desde él. Sin User/CreatedDate o sin objetivo positivo: no certificable y total nulo. El incentivo de entregas es incremental 10/15/20 EUR por bandas 1--9/10--20/21+. El bonus de compañía requiere conversión y aplica 0/50/80/150 EUR en los tramos publicados. Vanesa: <90 %=0, 90--<100 %=350, >=100 %=500 + 5 EUR por excedente; sin cobertura de Opportunities u objetivo válido sus importes dependientes y total son `null`. Porcentajes sólo se redondean al presentar. |
| Readiness, cierre, exportación y auditoría | Los agentes exigen cobertura completada del mes para `leads_dashboard` y Opportunities; la query de Leads debe conservar los campos de cita y registrar `appointment_fields_available = true`. Los runs históricos sin ese indicador o con query degradada exigen una nueva sincronización. Una cobertura válida con cero hechos sigue siendo un cero válido y no genera importes ficticios. Vanesa exige solo Opportunities y objetivo mensual, por lo que puede ser certificable cuando falte evidencia de citas. Desde septiembre el cierre exige `appointments` + `sales`, congela `contact_center` y los settings efectivos, y solo aprueba candidato persistido con todas las filas exigibles y Responsable certificables y sin total `null`; la reapertura conserva V1 y genera una versión nueva. El XLSX definitivo consume solo ese snapshot; sin definitivo, un live no certificable devuelve HTTP 409. Un snapshot definitivo malformado o no certificable se rechaza con el mismo 409 y no se sustituye por datos vivos. La pantalla y el snapshot exponen detalle por Lead, User ID, CreatedDate, objetivo, períodos y conciliaciones Product2; el XLSX expone el resumen económico, no una hoja de detalle separada. `USER_NOT_IN_ROSTER` y `EVENT_OUTSIDE_ROSTER_EFFECTIVE_RANGE` mantienen evento, User ID, referencia y fecha. Julio/agosto mantienen contrato legacy. Pruebas: `ContactCenterCommissionDashboardTest`, `CommissionMonthClosureTest`, `CommercialCommissionDashboardTest` y `ContactCenterCommissionPlanCalculatorTest`. |

### Stock

Auditoría inicial pendiente. Secciones y KPIs concretos por verificar contra
la interfaz actual. Referencias: [informe de Stock](informe-stock.md)
y [documentación general](Documentacion_general_informes_y_contraste_salesforce.md).

#### Impacto focal — identidad operativa de delegaciones (2026-11-16)

No se promueve ninguna ficha a `verificado`: falta la auditoría inicial de 23
campos y no se han consultado datos productivos. El cambio sí modifica la
trazabilidad de la dimensión delegación que alimenta stock, capacidad,
ocupación, filtros, rankings y alertas.

| Contrato contrastado | Evidencia implementada y límites |
| --- | --- |
| Identidad y deduplicación | `Product2.PRO_BUS_Delegacion__c` es la identidad externa estable cuando existe; `PRO_BUS_Delegacion__r.Name` se conserva como nombre recibido. `StockDelegationService::resolveSalesforce()` combina Salesforce ID con `StockDelegationNormalizer`/`LeadDelegationNormalizer`, y solo `merged_into_id IS NULL` es operativo. Los aliases actuales de Rivas y Villarreal, incluida la grafía `Villareal`, convergen en `Rivas` y `Villarreal/Almassora`. Málaga Santa Bárbara no se fusiona ni recibe metadatos inferidos. |
| Persistencia y reparación | La migración añade `stock_delegations.merged_into_id`, FK nullable e índice operativo. El campo queda fuera de `$fillable`. `stock:repair-delegation-identities` es dry-run por defecto; `--apply` usa reglas verificadas, transacción y `lockForUpdate()`, exige destino raíz y rechaza capacidades/IDs incompatibles, destino inexistente o fusionado y ciclos. La FK impide destino ausente; triggers MySQL/MariaDB/SQLite impiden autoenlace y PostgreSQL usa `CHECK`. MariaDB rechazó el `CHECK` sobre la clave `AUTO_INCREMENT`; los ciclos multirregistro se impiden en aplicación, no por SQL. Reasigna `salesforce_vehicles`, `stock_daily_snapshots`, `salesforce_sale_snapshots` y `stock_availability_alerts`; conserva la fila histórica. No modifica Salesforce ni nombres históricos de snapshots. |
| Serialización de escritores | `StockDelegationMutex` cubre sincronización Product2, captura de snapshots de venta que resuelve tienda, consolidación, importación y edición manual de capacidades antes de sus transacciones. Usa `stock:delegation-writes` en store compartido (`database`, Redis, Memcached o DynamoDB); configuración recomendada `database`, espera 5 s limitada a 30, TTL 14.400 s y mínimo productivo 10.800. El orden es `stock-analysis-daily-sync` → mutex de delegaciones. Contención rechaza la operación para reintento; `finally` y token de propietario evitan liberar un lock ajeno, y el TTL recupera abandono. La prueba usa propietarios independientes del backend `array`, no procesos ni infraestructura distribuida reales. |
| Cálculos y presentación afectados | Dashboard, pestaña Capacidades, calidad, importador y alertas excluyen filas fusionadas. Stock y capacidad se agregan una sola vez por identidad operativa; una delegación sin capacidad mantiene ocupación no evaluable. Las fórmulas de stock, capacidad libre, ocupación, ventas/stock y recomendaciones no cambian. `StockDelegationIdentityRepairTest`, `LeadDelegationNormalizerTest`, `StockDataFoundationTest`, `StockAvailabilityAlertServiceTest` y `StockDashboardTest` cubren idempotencia, referencias, capacidades, alias e independencia de Málaga Santa Bárbara con datos sintéticos. |
| Riesgo y verificación pendiente | La ejecución productiva requiere backup de delegaciones, las cuatro tablas referenciantes y `operational_alerts`, migración, store compartido verificado en todas las réplicas, dry-run, revisión de candidatos/recuentos y `--apply` antes del contraste posterior. No se validó MariaDB ni concurrencia multiproceso real. Si una operación puede superar cuatro horas debe elevarse antes el TTL y medirse. SQL privilegiado puede eludir la validación de ciclos multirregistro. Los recuentos de incidencia son un corte, no constantes. Tras `--apply`, el rollback de datos exige backup coherente o plan conjunto revisado; el `down` no separa referencias consolidadas. |
| Recuperación de DDL parcial | `2026_11_16_090000_add_merge_tracking_to_stock_delegations::up()` inspecciona columna, FK, índice y guards antes de DDL; crea solo componentes ausentes y conserva filas, capacidades y referencias. `StockDelegationMigrationRecoveryTest` cubre esquema de columna aislada, parcial, completo, reintento, un guard existente y definiciones incompatibles; `StockDelegationMariaDbTest` reproduce 43 filas en MySQL 8.0/MariaDB 10.6. |

La recuperación DDL es un control de integridad y trazabilidad, no una nueva
fórmula ni un cambio de universo KPI. La migración nunca registra manualmente
su propia fila en `migrations`; si el servidor rechaza `CREATE TRIGGER`, falla
de forma explícita y requiere autorización DBA. La cobertura de motores queda
acreditada por los jobs aislados `stock-mysql-8-0` y `stock-mariadb-10-6` de la
PR, no por datos productivos.

La salida JSON de `stock:repair-delegation-identities` forma parte de la
evidencia administrativa del procedimiento, no de un KPI publicado. El modo
`dry-run` es de solo lectura y expone `target_id`, `source_ids`, conflictos de
capacidad o identidad, recuentos de referencias y operaciones pendientes;
`--apply` informa las escrituras realizadas y reconcilia las alertas abiertas
de disponibilidad. La ampliación del análisis evita declarar
`already_consolidated` mientras queden alertas operativas abiertas. La prueba
`StockDelegationIdentityRepairTest` cubre estos estados y abortos atómicos con
datos sintéticos; `StockDelegationMutexTest` cubre propietarios, expiración,
reintento y rechazo de stores no compartidos. La prueba
`StockDelegationMariaDbTest` es opt-in para MariaDB 10.6 local aislada y no se
considera ejecutada en esta revisión.

## Fichas verificadas

Ninguna todavía. La auditoría inicial de los seis informes es una tarea
posterior independiente. No se deben promover fichas a `verificado` sin
comprobar implementación, fuentes y tests.

## Decisiones y discrepancias

Consultar [decisiones de negocio pendientes](decisiones-negocio-pendientes.md).
Las discrepancias nuevas se registrarán aquí con evidencia y responsable de
resolución, sin alterar retrospectivamente reglas históricas.

## Impacto focal Fase B — metadatos y presentación de Campañas

No se audita aquí una nueva fórmula económica ni se promueven fichas KPI a verificadas. Cambia la fuente de la **columna no KPI Estado actual** y el formato visual de números; inversión, intereses, oportunidades, reservas, ventas, compras, importes, costes, ROAS y ROI conservan universo, fecha pivote, denominadores y valores. Las reglas de elegibilidad de Fase A siguen acotadas a Detalle/Campañas a revisar.

| Campo del contrato | Evidencia focal comprobada |
| --- | --- |
| Informe / sección | Campañas / Detalle de campañas, columna Estado actual; formatos compartidos por tarjetas, rankings, gráficos, revisión y auxiliares del mismo informe. |
| Identificador / nombre / significado | `current_status` / Estado actual / observación operativa local verificable, no KPI ni estado histórico. |
| Fuente externa / campo Salesforce | Meta Campaign `id,account_id,status,effective_status`; Google `customer.id,campaign.id,campaign.status`. Salesforce: no aplica, no se consulta para estado publicitario. |
| Persistencia / sincronizador | `campaign_current_statuses` raw/configured/last_valid/last_observed_at/last_verified_at; `CampaignCurrentStatusService::sync`, clientes `currentStatusPages`. Auditoría `report_sync_runs` dataset `campaign_current_status`, source plataforma:cuenta. |
| Fecha pivote / zona | Tiempo real de consulta satisfactoria en DATETIME civil UTC; las cuatro fechas nuevas usan DATETIME, sin conversión por zona de sesión MariaDB; tooltip Europe/Madrid. No usa fecha de inversión ni `functional_created_at` de Interest. |
| Universo / filtros / exclusiones | Cuentas configuradas Meta/Google, lectura sin período ni métricas. Códigos explícitos; identificadores ausentes/malformados y Salesforce neutrales. Filtros históricos intactos. Identidad no inferida por nombre ni intereses. |
| Deduplicación / identidad | Única plataforma + cuenta canónica + Campaign ID textual; duplicado de campaña en inventario invalida cuenta. No modifica deduplicación económica. |
| Fórmula / umbral / redondeo | No aplica fórmula económica. Fresco si edad UTC desde último válido >=0 y <86400 s, código reconocido y referencias no nulas de fila/último run de cuenta coincidentes, con último run completed. Ausencia de auditoría o run fallido: stale. A 24h: stale. Sin redondeo de edad. |
| Nulos | Desconocido/nunca verificado/fecha futura: unavailable; antiguo o intento posterior: stale. No fallback histórico ni conversión a cero. |
| Configuración | `config/campaign_current_status.php`, `CAMPAIGN_CURRENT_STATUS_ENABLED=false`; catálogo central cada seis horas minuto37. No activa al desplegar. La primera lectura requiere autorización separada, tarea habilitada y reserva operacional; se ejecuta por `operations:run campaigns-sync-current-status` y se contrasta el run por plataforma/cuenta, las filas locales y `fresh`/`stale`/`unavailable` durante <24 h. No reactiva scheduler, workers ni sincronizaciones económicas. |
| PHP / pruebas | `CampaignCurrentStatusService::{sync,decorate,identifier}`, `CampaignDashboardDatasetService::{summary,campaignRows}`; `CampaignCurrentStatusTest`, regresión `test_current_status_sync_changes_only_additive_metadata_outside_economic_cache_and_csv` y JS real del dashboard. |
| Exportación / auditoría | Metadata solo en summary.campaigns/items; CSV no se amplía. Última observación y último válido separados en tabla; auditoría por cuenta existente reutilizada. |
| Estado / referencia | Verificación focal de implementación y tests sintéticos; auditoría integral KPI y acceso real pendientes. Integración limpia sobre main 89282a32b79060fca671adee4bc49741c954308f (Fase A/PR #85 ya incorporados), rama feat/campaign-current-status-ready; solo commits B, sin repetir dependencia 2f3791e. Pruebas MariaDB locales aisladas adicionales; SHA y resultados finales en HANDOFF, sin promover auditoría KPI. |

Formato histórico de Fase B: `campaigns-dashboard.js` NumberFormat es-ES con agrupación explícita, moneda dos decimales, porcentajes uno y multiplicadores dos. Desde la iteración UX del 2026-11-19, los porcentajes visibles usan dos decimales; los ejes muestran miles completos en vez de k/M, y null, guiones, JSON, IDs y ordenación numérica mantienen su contrato. Evidencia: pruebas JS ejecutan formateadores y renderizadores reales, no solo un auxiliar aislado. [Contrato vigente](informe-campanas.md); evidencia de ejecución en docs/ai/HANDOFF.md.

### Corrección focal de fuentes publicitarias para estado actual (2026-10-27)

Este cambio afecta a la adquisición de metadatos operativos y al endpoint de lectura de métricas Google, no a las fichas económicas auditadas. La trazabilidad integral de inversión y demás KPI de Campañas sigue pendiente. En `MetaAdsClient::currentStatusPages()`, `fields` conserva `id,account_id,name,status,effective_status`, pero la petición ya no incluye el parámetro de filtro `effective_status`, rechazado por la cuenta observada. La validación local en `CampaignCurrentStatusService::sync()` mantiene los códigos reconocidos, identidad textual plataforma/cuenta/Campaign ID, paginación completa y escritura por cuenta en `campaign_current_statuses`; no cambia el criterio de frescura de 24 horas ni el filtro histórico. `CampaignCurrentStatusTest` cubre la petición simulada, campañas pausadas, cuentas con/sin `act_`, respuesta vacía y cursor repetido. La lectura productiva comunicada sin el filtro obtuvo 189 campañas en una página (10 ACTIVE, 179 PAUSED), pero la sincronización operativa completa y la disponibilidad final en el informe no se han verificado en esta tarea.

`config/services.php` cambia el valor **predeterminado** de `GOOGLE_ADS_API_VERSION` de `v22` a `v25`; `GoogleAdsClient::currentStatusPages()` usa `googleAds:search` sin métricas ni fecha y `GoogleAdsClient::search()` usa la misma versión para `googleAds:searchStream`, tanto en métricas diarias como en identificadores de atribución. Una configuración explícita prevalece sobre el predeterminado. `CampaignCurrentStatusTest` y `CampaignDashboardTest` prueban URLs, GAQL, respuesta vacía y preservación textual de Campaign ID/costMicros con HTTP simulado; no certifican la compatibilidad de los datos económicos reales con `v25`. No se modifican normalización económica, fecha `segments.date`, esquema ni semántica de `campaign_platform_daily_metrics`, universo, deduplicación, fórmulas, redondeos, API/CSV ni exportación. La sincronización económica programada existente sí puede escribir las métricas del intervalo autorizado después del despliegue; este cambio no autoriza reconstruir períodos cerrados. El error `UNSUPPORTED_VERSION` simulado produce advertencia sanitizada y cero escrituras económicas; el resultado operacional fallido con código de comando cero ya se interpreta mediante `OperationalTaskOutput` y ahora tiene prueba específica. La fuente, tabla y método de cada KPI permanecen como estaban; no se promueven sus fichas a auditadas.

### Corrección focal posterior: fechas GAQL económicas Google Ads v25 (2026-10-27)

La incompatibilidad adicional comunicada de producción fue `UNRECOGNIZED_FIELD`
en `campaign.start_date` y `campaign.end_date` para la consulta económica
completa. `GoogleAdsClient::gaql()` pide ahora
`campaign.start_date_time`/`campaign.end_date_time`; el JSON usa
`campaign.startDateTime`/`campaign.endDateTime`. El sincronizador
`GoogleCampaignSyncService::campaignDate()` valida fecha y hora civil de la
cuenta y conserva solo `YYYY-MM-DD` en las columnas DATE
`campaign_platform_daily_metrics.campaign_start_date`/`campaign_end_date`.
Ausencia de fecha produce `NULL`, no una fecha inferida. `segments.date` sigue
siendo el pivote diario; `metrics.cost_micros`, impresiones, clics,
`all_conversions` y fallback a `conversions` conservan los campos y fórmulas
anteriores. La identidad textual de Campaign ID y la tabla de identificadores
de atribución tampoco cambian. `GoogleAdsClient::search()` rechaza bloques HTTP
200 incompletos antes de sustituir datos; una fecha inválida revierte la
transacción por cuenta. La respuesta vacía válida mantiene el contrato de cero
filas del intervalo autorizado.

Evidencia: `GoogleAdsClient::{gaql,search}`, `GoogleCampaignSyncService::{sync,campaignDate}`
y `CampaignDashboardTest::{test_google_ads_query_usa_campaign_para_incluir_performance_max,test_google_v25_economic_dates_keep_provider_day_and_existing_metric_semantics,test_google_invalid_v25_datetime_rolls_back_existing_metrics,test_google_incomplete_success_response_preserves_previous_investment,test_google_valid_empty_stream_saves_no_metrics}`.
La verificación es sintética con HTTP simulado. No hay cambio de fuente de KPI,
universo, deduplicación, denominador, redondeo, API/CSV ni cierres; las fichas
económicas completas siguen pendientes. La consulta real v25 completa y la
comparación productiva anterior/posterior requieren autorización operacional.

### Protección focal posterior a 46f283f — identidad de Estado actual

Columna no KPI del Detalle de campañas: `CampaignDashboardDatasetService::mergeRows()` registra cuentas normalizadas de contribuciones métricas por la misma clave económica; `rowKey()` no cambia. Varias cuentas (incluida desconocida junto con conocida) producen `current_status.identity_ambiguous:true`. `CampaignCurrentStatusService::decorate()` omite la consulta de esa identidad y devuelve unavailable/reason `ambiguous_account_identity`, sin cuenta, estado bruto o fechas operativas. Tooltip neutral en `currentStatusPresentation()`. Las filas inequívocas mantienen su contrato; Salesforce no acredita estado publicitario.

No cambian fuentes, fechas pivote, universos, deduplicación, atribución, denominadores, importes, redondeos ni fórmulas de KPIs. Payload v6 evita reutilizar filas v5 sin marca; `exportRows()` excluye metadata y preserva CSV. Evidencia focal: `CampaignDashboardTest::test_current_status_is_neutral_for_merged_accounts_without_changing_economics`, `test_same_campaign_id_with_different_names_keeps_independent_account_identity`, `CampaignCurrentStatusTest::test_ambiguous_identity_does_not_query_an_arbitrary_account` y prueba JS de tooltip ambiguo. No se promueve ninguna ficha a auditoría integral; datos productivos no consultados.

### Impacto focal Fase C — universo de entidades de campaña

El registro de Fase A anterior describe su contrato en aquel momento. En el
contrato nuevo, `CampaignDashboardDatasetService::campaignEntityRows()` restringe
**entidades campaña** a Meta/Google y descarta procedencias Salesforce. Afecta
`summary.campaigns`, `data/campaigns`, exportación de campañas, rankings y
universos de entidades; `campaign_universes.salesforce_only` queda vacío por
compatibilidad. El snapshot nuevo de `reports:refresh-campaigns --store`
filtra su arreglo `campaigns`, sin modificar snapshots anteriores. Las opciones
de ID/nombre salen de `campaign_platform_daily_metrics` de Meta/Google;
`CampaignDashboardController::classify()` impide nuevas clasificaciones
operativas Salesforce. Versiones de caché `campaign-dashboard-v7` y
`campaign-dashboard-filter-options-v3` separan el catálogo anterior.

Esto **sí cambia el universo de filas de entidades, rankings y CSV de campañas**;
no debe describirse como un ajuste meramente visual ni como un CSV idéntico.
Los KPI agregados y auditorías de atribución siguen tomando los registros
comerciales legítimos de `campaign_attributions` y
`campaign_lead_attributions`, incluidos `platform=salesforce` y los aliases
históricos `leads_salesforce` que significan Interest. `source_reconciliation`
permanece en JSON. No cambia fuente CRM `Interes__c`, sincronizador F2, fecha
funcional UTC, ventana, first touch, deduplicación, fórmulas, nulos,
redondeos, cierres ni importes por esta regla de elegibilidad. La identidad de
campaña real continúa siendo plataforma/cuenta/ID, con agregación económica
`rowKey()` sin cambios. Evidencia sintética:
`CampaignDashboardTest::test_salesforce_origin_remains_attributed_but_is_not_a_campaign_entity`
y `CampaignCommandsTest::test_refresh_snapshot_keeps_salesforce_attribution_without_storing_it_as_campaign`.
No hay contraste productivo ni auditoría integral de esos KPI; las fichas
pendientes conservan su estado. [Contrato funcional](informe-campanas.md);
propuesta de saneamiento pendiente: `docs/ai/CAMPAIGN_SALESFORCE_CLEANUP_PROPOSAL.md`.

La etiqueta del filtro pasa a **Estado**, pero los valores `active`/`inactive`,
el universo económico y el criterio histórico son los mismos. La columna
independiente `current_status` no cambia ni gana cobertura real por esta
iteración. Retirar el subtítulo local de cada tarjeta y ajustar el botón de
auditoría tampoco modifican fuentes ni cálculos. Esas afirmaciones se apoyan
en la vista, el renderizador y los tests PHP/JS de Fase C, no en una consulta
a cuentas publicitarias.

### Impacto focal: guarda de cierres y evidencia de actualización automática

Base `493e6052ef499c74e56d563b937365f4b06f29a0`. La fuente y campos
económicos siguen siendo Meta insights diarios y Google Ads
`googleAds:searchStream` (`segments.date`, `metrics.costMicros`, impresiones,
clics y conversiones), persistidos por `MetaCampaignSyncService` y
`GoogleCampaignSyncService` en `campaign_platform_daily_metrics`. No cambian
normalización de IDs, clasificación Venta/Tasación, fecha pivote diaria,
deduplicación comercial, fórmulas, redondeos, nulos de coste ni exportación.
La novedad es el **intervalo que los escritores pueden sustituir**: la última
fila mensual `closed` anterior al fin en `campaign_investment_closures` fija
el primer día escribible. `CampaignOpenInvestmentWindow` coordina el cierre
con Meta, Google y `CampaignAttributionBuilderService` sin reescribir
`campaign_investment_closure_snapshots`. Los filtros y lecturas de históricos
aprobados mantienen su contrato. La evidencia son
`CampaignClosedPeriodSyncTest` (intervalo mixto/cerrado, conservación de
métrica y snapshot, fallo de paginación/fecha) y las pruebas de Campañas y
comandos de la misma PR. La revisión de cierre económico y concurrencia real
MariaDB está cubierta solo por una prueba aislada de dos procesos; la
verificación productiva y la auditoría económica integral siguen pendientes.
No se elevan fichas KPI a `verificado`.

| Contrato no económico o de auditoría | Cambio contrastado | Límite pendiente |
| --- | --- | --- |
| Runs de inversión Meta/Google | `report_sync_runs` registra resultado y estadísticas del intento iniciado (`range_start`, `range_end_exclusive`, `accounts`, `processed`, `saved`, `warnings`); una cuenta fallida no acredita run completo. Un rango totalmente cerrado queda como `skipped` con motivo `closed_period` y `OperationalTaskOutput` lo marca omitido. | No equivale a comparar datos productivos con el proveedor ni demuestra completitud de una respuesta vacía estructuralmente válida. |
| Aviso Salesforce Interests posterior a atribución | `CampaignDashboardDatasetService::warnings()` exige un F2 completado posterior y evidencia persistida en `salesforce_interests.updated_at`, dentro del período o vinculada a una atribución anterior de ese período. Un F2 sin cambios no crea el aviso ni borra un cambio material previo pendiente. La fuente es `salesforce_interests`/`report_sync_runs`, no Lead legacy. | Cambios de Opportunity y del enlace directo tienen otra procedencia; esta comprobación aislada no certifica su frescura. |
| «Datos actualizados» | `CampaignPublicationReadiness::published(start,end,filters)` exige último snapshot persistido que cubra el período seleccionado, huella SHA-256 de filtros normalizados coincidente (sin fechas), atribución vigente que también cubra ese período, run de publicación `completed` del mismo linaje y últimos Meta/Google con cobertura del tramo abierto, F2, Opportunities y snapshot directo. `campaignDatasetMetadata()` toma su cutoff o deja `dataset_cutoff_at` nulo y añade `dataset_freshness_reason`; la caché versiona los runs. `CampaignDashboardTest` comprueba subperíodo y contexto distinto; `CampaignPublicationReadinessTest` comprueba la huella. | Un período totalmente cerrado, un filtro ajeno al snapshot o un rango fuera de su cobertura no acreditan actualidad operativa en esta marca, aunque los datos históricos siguen consultables. La fecha tampoco certifica integridad externa/productiva ni corrección de Google Venta. |
| Google Ads Venta con gasto y cero comerciales | `CampaignDashboardDatasetService::attributionRows()` aplica `applyCampaignContextFilter()` sobre cada `campaign_lead_attributions` antes de agrupar por plataforma/Campaign ID/nombre; `MIN(campaign_type)` de una campaña con Venta y Tasación ya no puede excluir todas sus atribuciones del contexto Venta. La comparativa, detalle y CSV de campañas comparten el payload; el KPI deduplicado conserva su recorrido independiente. `CampaignDashboardTest` cubre campaña Google mixta, cero Google legítimo y Meta sin regresión. Claves de caché `campaign-dashboard-v8` y `campaign-dashboard-kpi-audit-v2` evitan respuestas anteriores durante el TTL. | El esquema CSV, matching, first touch, fórmulas, atribuciones persistidas y cierres no cambian; los recuentos presentados/CSV pueden corregirse en campañas mixtas. Sin consulta productiva autorizada, ni su existencia en octubre ni la causa del cero ni las cifras esperadas están verificadas; véase el procedimiento agregado de solo lectura en `docs/operaciones-produccion.md`. |

La secuencia operacional sigue F2 horario, Meta/Google y Opportunities en
sus horarios de catálogo, atribución y refresco; la guarda de cierres actúa
también si el comando se invoca manualmente. Los estados, resultados y
consultas del tablero no incorporan una fuente externa nueva ni consultan
proveedores durante HTTP. Las fichas KPI de Campañas siguen pendientes de la
auditoría completa de 23 campos, incluida comparación productiva antes y
después del período abierto.

La reconciliación añadida a `OperationalTaskCatalog` comprueba de 09:20 a
23:20 en Madrid una dependencia por pasada y la reintenta con la reserva de su
tarea original; máximo tres runs diarios por tarea con origen `scheduler` y
estado no omitido, incluida la ejecución ordinaria. `CampaignPublicationRetryTest`
y `OperationalTasksTest` prueban selección, límite, ocupación y estado de
omisión. Es política de recuperación/publicación, no una nueva fuente, filtro,
fórmula o universo económico. No garantiza que la cadena completa termine el
mismo día ni acredita publicación de un contexto filtrado diferente.

Linaje nuevo: `report_sync_runs` de métricas Meta/Google
(`campaign_platform_daily_metrics`), F2 (`salesforce_interests`) y Opportunity
(`salesforce_opportunities`) conservan los últimos intentos; el snapshot
directo añade `reference_fingerprint` a sus estadísticas. El run de builder
`campaign_attributions/campaigns` registra `source_ids` y
`range_start/range_end_exclusive`; el run de publicación
`campaign_report_snapshots/campaigns` registra `snapshot_id`,
`attribution_run_id` y `source_ids`. La sincronización F2 y la de Opportunity
sin cambios materiales no invalidan por su hora una atribución previa; cambios
de referencias directas sí lo hacen mediante huella. El comando automático
exige fuentes listas y salta si el linaje material y la cobertura permanecen
válidos. El refresco con `--store` falla sin cobertura publicitaria del tramo
abierto y sin atribución vigente que cubra el rango; la fecha visible exige
además cobertura del período consultado por el snapshot. Estos son contratos
de publicación/auditoría, no cambios de la
fuente API, fecha pivote, fórmula ni universo de los KPI históricos.

## PR #92 — cambio de trazabilidad de Interest por generaciones

Referencia: `edf2d97b6e5624936ed5cfd12fa790889fea3df2` más diff de esta iteración,
pendiente de SHA final. Registro focalizado de fuente/versionado; no es una ficha
KPI completa ni certifica fórmulas no auditadas.

| Contrato o sección | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Interests: resumen, comparativas, tablas y auditorías KPI/conciliación | `Interes__c.Id`, `SystemModstamp`, `IN_Lead_Origen_Migracion__c` → `SalesforceInterestSyncService::mapRecord/persistChunk` → versiones/pertenencias → `InterestGenerationReader` → `SalesforceInterestDashboardDatasetService`; `Task/Event.WhatId` → F5 de la misma candidata | Cambia fuente local/versionado, no reglas ROT-1. `generation_id` fija AJAX y CSV. Tests de generaciones, dashboard y JS; fuente externa real no consultada. |
| Métrica ejecutiva `leads` y Monthly Commercial | `executiveLeadTotal` y precheck `RefreshMonthlyCommercialReportCommand` leen F2 de generación publicada, cuyo F5 ya está certificado | Conteo activo por fecha funcional preservado; no consulta detalle de actividades para contar. Test de zona mensual adaptado. |
| Reservas/Ventas: atribución y Rendimiento comercial/auditoría | En modo completo: `OpportunityInterestAttributionService`, `CommercialPerformanceDatasetService::aggregateInterests/interestSourceContext`, `CommercialPerformanceAuditService::appendInterests` → `InterestGenerationReader` y generación publicada. Desde la revisión focal 2026-12-04, `availableInterestSourceContext()` permite modo parcial para Rendimiento y la auditoría omite `appendInterests()` cuando no hay generación publicada. | La fuente provisional operativa no sustituye F2/F5 ni alimenta portal. En modo parcial sólo continúan métricas independientes locales de Opportunity, reservas/ventas, margen y cancelaciones según cobertura; Interests, interés→reserva, ranking, comparativas de equipo y cumplimiento global quedan `null`/N/D. La caché incluye disponibilidad, generación y cutoff; no se modifica el lector global ni se publica automáticamente. |
| Campañas: atribución, detalle, opciones y readiness | `CampaignAttributionBuilderService::candidateInterests/latestInterestRun`; dashboard y `CampaignPublicationReadiness` → lector y runs publicados | Fórmulas y universos de atribución intactos; cambia trazabilidad local. Auditoría integral de campos API, materializaciones, exportación y cargas compuestas pendiente. |
| Llamadas: procedencia de Interest relacionado | `SalesforceCallSyncService::relatedInterestMatches` y reproceso → `salesforce_id/source/is_deleted` de generación publicada | No cambia fórmula ni clasificación; regresión de consumidores pendiente del cierre de pruebas. |
| SEO: proyección orgánica y estado Salesforce | `SalesforceOrganicInterestProjectionService::aggregate/latestStableInterestRun` → generación publicada | Conserva medio Orgánico, activos y fecha funcional. No certifica GA4/Search Console. |
| Recuperación inicial F2/F5 (operación, no KPI) | Semilla `salesforce_interest_generations` en `validating` → `InterestInitialCurrentRecoveryService` → journal `salesforce_interest_initial_recoveries` (cursores `Id` de extracción y verificación, lease renovado/fenced, cobertura `getDeleted`, contadores/progreso F5) → candidata/versiones/memberships y run F2; F5 aislado `Task/Event.WhatId` → `salesforce_interest_activity_runs`. El cutoff solicitado (`UTC now - 2 min`, al minuto) exige `latestDateCovered` igual o posterior antes de crear candidata: no se degrada al límite devuelto. El `completed` del run y `finishF5` se confirman juntos bajo guardia fenced; `associated_unverified` obliga a completar verificación/certificación al reanudar. | No cambia fuente, universo, fecha funcional, fórmula, filtros, redondeos, nulos, exportación ni presentación de los seis informes. No publica ni mueve el puntero. Un journal heredado con watermark menor al cutoff solicitado no se reanuda ni certifica; una recuperación solo certificada sigue requiriendo evidencia revisada y `publish-initial` explícito. No hay datos Salesforce productivos contrastados ni benchmark acreditado. |
| Inventario y materialización mensual F2/F5 aislados (operación, no KPI) | `monthly-prepare` crea revisión 1 de `salesforce_interest_monthly_recoveries`; tras `completed`, `monthly-revision-prepare` sólo admite cutoff estrictamente posterior y conserva las revisiones previas. `salesforce:sync-interest-monthly-current --allow-salesforce-read` puede, si se habilita expresamente, reanudar la F2 del mes civil abierto o preparar su siguiente revisión con cutoff UTC de seguridad de dos minutos, releyendo el inventario F2 actual acotado al mes y su F5 selectiva; termina y verifica F2M/F5, construye o revalida la proyección administrativa y sólo entonces informa finalización; si la revisión completada cubre el cutoff y conserva la proyección válida, no relee. F2 mensual consulta `Interes__c` de estado actual por período funcional y, si existe cutoff, `CreatedDate <= effective_cutoff_at` → filas `_rows`. F2M toma exclusivamente esas IDs y llama por bloques a `SalesforceInterestSyncService::mapRecord()` → `_materialized_rows`; desde revisión 2 puede copiar sólo filas sin cambio de la materialización `completed` de la revisión inmediatamente anterior, con F2 y materialización verificadas y snapshot/manifiesto aún iguales. Guarda los IDs y huellas de esa procedencia y consulta remotamente los IDs nuevos, cambiados o no verificables. F5 `selective_whatid_v1` toma bloques de hasta 250 IDs F2 → `MonthlyInterestActivityRecoveryService` → `_activity_recoveries/_rows`, con checkpoint de Interest y cursor de Activity bajo el mismo lease. `MonthlyInterestReconciliationService` compara sólo diarios de la misma F2 y expone agregados, hashes y ausencia local acotada. | La tarea está preparada y deshabilitada por defecto; requiere flag, allowlist si se configura y revisión/autorización separadas, y no autoriza activación ni lecturas productivas. No es motor delta por `SystemModstamp`: el cutoff no limita ese campo y las filas creadas antes pueden contener estado actual posterior, de modo que incluso `month_closed_at_cutoff=true` no es evidencia `as-of`; `as_of_cutoff_certified=false` y certificación histórica `unavailable`. Una reutilización cuya procedencia ya no concuerde deja F2M no verificada; no crea pertenencia ni evita la lectura de una fila cambiada. F2M/F5 `completed` sólo terminan evidencia operativa. F2M detecta ausencia, cambio, inesperado, duplicado, soft delete y fecha funcional distinta sin ampliar pertenencia. La reconciliación es de solo lectura: no reconstruye discrepancias F5 que sólo se contaron ni atribuye hashes F2 a campos históricos. No conserva `raw_payload`, no escribe generaciones/publicación ni cambia lectores o fuentes oficiales, KPI, universo, filtros, fórmulas, auditorías o CSV. La proyección mensual provisional se activa sólo después de validación completa. La revisión mensual no cambia el journal fijo del dashboard administrativo de octubre. Sus campos alimentan únicamente el lector mensual provisional autorizado; Interests/Dirección y KPI comercial requerirán aún generación publicada; Reservas/Ventas y Rendimiento, Campañas, Llamadas y SEO mantienen dependencias de F2/F5 publicado, Opportunities, Calls y proyecciones. Sin fuente as-of, `getDeleted` ni evidencia independiente, certificación histórica es `unavailable`. |
| Dashboard administrativo provisional de octubre de 2026 (presentación, no KPI oficial) | F2, F2M y F5 mensuales con ID interno fijo `1` → validación explícita `reports:validate-october-2026-provisional --confirm` → evidencia con revisión/clave de proyección → filas categóricas `salesforce_interest_october_provisional_projection_rows` y etiquetas cifradas `salesforce_interest_october_provisional_owners` → `October2026ProvisionalInterestDashboardDatasetService` y `/informes/leads?period=october_2026`. Sólo proyecta F2M activo/coincidente: estado, tipo por `LeadRecordTypeNormalizer`, fuente, medio, canal y procedencia normalizada (delegación/grupo/zona), sin ID de Interest ni payload. Fase 3 cuenta `channel = 'Llamada'` y `channel = 'Formulario'` en el universo filtrado y calcula `% = conteo / total filtrado`, redondeado a dos decimales (0 % si el total es 0); conversión y descarte se redondean igual. La variante `observed_owners_v1` agrupa owner por HMAC (`owner_key`), con nombre cifrado; delegación/zona comercial vienen sólo de un intervalo único de `commercial_delegation_snapshots` que cubra el corte `2026-10-31T23:00:00Z`. `leads_unassigned` cuenta únicamente `Potencial` con owner técnico clasificado. Los filtros se combinan por clave+revisión; las rutas Laravel autorizadas invalidan por lote y transaccionalmente journals y, sólo si cambia el intervalo del corte, snapshots de delegación. No hay triggers `FOR EACH ROW`; SQL directo exige revocación y nueva validación. | Flag apagado 404, no administrador 403 y revisión/proyección ausente o cambiante 503; `no-store, private`. HTTP no lee journals ni generación oficial mientras sirve la proyección. El nombre sólo se descifra para administrador; no se expone ID Salesforce. Llamadas/Formularios son canales de Interest, no `Task`, `CallObject`, F5, llamadas atendidas ni gestión; no alimentan el informe de Llamadas. La agrupación observada no certifica owner histórico, comercial elegible, delegación histórica ni organigrama. Siguen no disponibles comparativa, comercial elegible, sin comercial/delegación comercial, potenciales sin trabajar, gestionados y detalle de actividad (nulos, no cero). No publica ni modifica lectores/KPI/CSV/auditorías oficiales: Dirección, Reservas/Ventas/Rendimiento, Campañas, Llamadas, SEO, Comisiones y Stock no la consumen. Migración de proyección y validación CLI son precondiciones de activación. |
| Dashboard administrativo mensual provisional: noviembre de 2026 (presentación, no KPI oficial) | Revisión `completed` más reciente con proyección validada de noviembre en `Europe/Madrid`, con F2/F2M/F5 `completed` y verificadas → validación automática tras `salesforce:sync-interest-monthly-current --allow-salesforce-read` o validación administrativa `reports:validate-monthly-interest-provisional --recovery-id=<id> --confirm` → proyección ligada a `monthly_recovery_<id>`, clave y revisión → `MonthlyInterestProvisionalReader` y `/informes/leads?period=november_2026`. Valida evidencia F2M `Id|content_hash|is_deleted` y F5 `Id:is_deleted`; proyecta sólo F2M activo/coincidente, con estado, tipo por `LeadRecordTypeNormalizer`, fuente, medio, canal y procedencia materializada, sin IDs ni payload. `observed_owners_v1` reutiliza octubre: owner observado por HMAC de Salesforce User ID, nombre cifrado, técnico/ausente distinguido, y delegación/zona comercial sólo con intervalo único de `commercial_delegation_snapshots` al fin funcional mensual; filtros comerciales sobre las mismas filas elegibles. | Flag apagado 404, no administrador 403 y revisión/evidencia ausente, cambiada o no vigente 503; `no-store, private`. HTTP no escanea journals ni hace SOQL. Una F2 nueva sin proyección no desplaza la última validada, que conserva su cutoff real; si ésta pierde integridad, falla 503 sin retroceder más. Mutaciones autorizadas invalidan por transacción; SQL directo exige `reports:invalidate-monthly-interest-provisional --recovery-id=<id> --confirm` y nueva validación. F5 no acredita actividad histórica: elegibilidad comercial, gestión/actividad, comparativas, auditoría y CSV siguen nulos/no disponibles. Una observación comercial autorizada que afecte un owner de la validación mensual antes del fin funcional revoca transaccionalmente esa revisión; rollback la conserva. La UI identifica noviembre sin reclamar cierre y muestra el cutoff real si consta. No hay publicación ni lectores/KPI oficiales nuevos; Llamadas, Campañas, Reservas/Ventas, Comisiones y Stock no consumen la proyección. |
| Presentación UX: octubre de Interests, estado actual de Campañas, Comisiones y Rendimiento comercial | Las vistas y mensajes reutilizan los mismos snapshots, respuestas y estados: octubre sólo muestra su proyección validada; `current_status` de Campañas conserva `fresh`/`stale`/`unavailable`; Comisiones conserva el estado persistido de cierre; Rendimiento conserva sus agregados y objetivo mensual. | «Datos reconstruidos», «Sin datos suficientes», «Cálculo en curso» y «Mes en curso» son etiquetas de presentación. La comparativa de octubre se oculta sin fuente comparable y el 503 conserva el fallo cerrado. No cambian fuentes, universos, filtros, fórmulas, redondeos, nulos, permisos, CSV ni auditorías. Las pantallas de Interests no declaran disponibilidad de Reservas/Ventas, Campañas, Llamadas, SEO, Comisiones o Stock: cada uno mantiene controles propios. |
| Stock: `ventas/stock` en período histórico, incluido enlace de octubre de 2026 | `/informes/stock?date_from=2026-10-01&date_to=2026-10-31` → `StockDashboardDatasetService` → ventas válidas de `salesforce_sale_snapshots.signed_date` y disponibilidad diaria de `stock_daily_snapshots.snapshot_date`, con filtros de stock. El rango civil inclusivo se consulta como `[date_from, date_to + 1 día)`, por lo que incluye el 31 de octubre y excluye el 1 de noviembre aun con casts de fecha. El denominador es el promedio de `Disponible` sólo si la cobertura diaria es al menos 80 % de los días esperados; cada fecha con snapshot pero sin `Disponible` aporta cero, mientras una fecha sin snapshot reduce cobertura. El stock de `salesforce_vehicles` permanece como tarjeta de estado actual. | Si `date_to` es anterior a hoy y falta cobertura suficiente, denominador y ratio son `null`/no disponibles: nunca se usa el stock actual como sustituto histórico. Para presente/futuro el fallback actual se conserva únicamente como aproximación. El enlace no acredita completitud de snapshots o ventas, ni consume Interests; no cambian ventas válidas, deduplicación, filtros, exportación, permisos ni la fotografía actual de stock. |
| Llamadas: preset `period=october_2026` | `/informes/llamadas` → `CallDashboardDatasetService::periods()` → `salesforce_calls.created_date`. El período civil de Madrid es actual `[2026-10-01, 2026-11-01)` y comparado `[2026-09-01, 2026-10-01)`; para consultar se convierten a UTC, respectivamente `[2026-09-30 22:00:00Z, 2026-10-31 23:00:00Z)` y `[2026-08-31 22:00:00Z, 2026-09-30 22:00:00Z)`. Resumen, agentes, delegaciones, portales y auditoría aplican el mismo inicio inclusivo/fin exclusivo; `inicio`/`fin` de API se muestran en fecha civil Madrid. La URL directa inicializa el selector antes de la primera petición; al abandonar el preset se borra el parámetro. | Es un filtro de fecha sobre la réplica local nativa, no una acreditación de cobertura de octubre ni una fuente Interest nueva. Las reglas de `CallObject`, clasificación, duración, ámbitos, KPI, CSV y auditoría no cambian. Los totales nativos no exigen Interest publicado, pero el portal dependiente de `WhatId` no queda certificado ni se resuelve de nuevo: conserva la coincidencia local/generación publicada de sincronización o reproceso. No consume F2/F2M/F5 mensual ni la proyección provisional. Sólo hay prueba con fixtures; sin verificación Salesforce o producción. |
| Scheduler operacional de noviembre de 2026 (operación, no KPI) | `OPERATIONS_SCHEDULED_TASK_KEYS` → `config/operations.php` → `OperationalTaskCatalog::isScheduled()` → evaluación de `routes/console.php`, reserva y arranque de `OperationalTaskService`. Una lista de claves permite sólo esas tareas; vacío bloquea nuevas reservas del scheduler; ausencia conserva el calendario del catálogo. | No cambia comandos, fuentes, lectores, universos, filtros, fórmulas, redondeos, nulos, CSV, auditorías ni permisos manuales de los seis informes. Una allowlist puede detener actualizaciones futuras y por tanto exige revisar la freshness/cobertura propia de cada informe antes de usarlo, pero no certifica ni invalida retroactivamente datos. No interrumpe un run ya iniciado ni borra runs, snapshots o journals. |
| Comisiones: refresco de reseñas internas (operación, no KPI) | `commercial-commissions-refresh-internal-reviews` → `routes/console.php`/`OperationalTaskCatalog` → `operations:run` → `commissions:refresh-internal-reviews --months=2` → `CommercialCommissionDelegationReviewsService` y caché del endpoint interno. `config/operations.php` lee `OPERATIONS_SCHEDULED_TASK_KEYS`: ausente conserva el catálogo, lista explícita debe contener la clave y vacío bloquea reservas nuevas. Horario `02:30 Europe/Madrid`, ventana/gracia de 30 minutos y reserva persistente. | La tarea refresca evidencia técnica de reseñas para el plan de Comisiones; la ejecución manual sigue separada. No modifica fuentes económicas, fórmulas, umbrales, nulos, cierres, snapshots, exportaciones ni contratos de otros informes. La disponibilidad del endpoint, su roster y cualquier cifra productiva continúan pendientes de verificación. |
| Histórico — Reservas/Ventas: preset `period=october_2026` | `/informes/reservas-ventas` → `ReservationsSalesDashboardDatasetService::periods()` → `salesforce_opportunities`. El período civil de Madrid es actual `[2026-10-01, 2026-11-01)` y comparado `[2026-09-01, 2026-10-01)`. Producción mantiene esos límites en los campos de fecha `reservation_date`/`cv_signed_date`; Cohorte consulta `created_date` con datetimes UTC, respectivamente `[2026-09-30 22:00:00Z, 2026-10-31 23:00:00Z)` y `[2026-08-31 22:00:00Z, 2026-09-30 22:00:00Z)`. El payload técnico declara `Europe/Madrid`; las pestañas legacy conservan su criterio elegido. La URL directa inicializa el selector antes de la primera petición; al abandonar el preset se borra el parámetro. | Regla histórica del alias de octubre, conservada por compatibilidad. El selector vigente es dinámico desde `2026-01` hasta el mes natural actual; la cadena actual y el impacto de Rendimiento parcial se registran en la revisión focal 2026-12-04. |

## Revisión focal — selector mensual y disponibilidad parcial de Reservas/Ventas (2026-12-04)

Base contrastada: `363d3624b6f1f1bdbf1176d19765bb18b3b767fa` y árbol de trabajo
sin commit; el SHA final queda pendiente. Estas entradas son evidencia de
impacto y no fichas KPI verificadas de 23 campos; la auditoría inicial de los
seis informes sigue pendiente.

| Contrato afectado | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Selector de períodos en Resumen, Comerciales y Portales | `ReservationsSalesPeriodService::{availablePeriods,forIdentifier,normalize}` → `ReservationsSalesDashboardController::index()` → Blade `$monthlyPeriods`/`$initialPeriod` → `reservations-sales-dashboard.js` (`syncPeriodUrl`, `currentFilters`) → `ReservationsSalesDashboardDatasetService::filters/periods` | Vigente: catálogo `YYYY-MM` descendente desde `2026-01` hasta el mes natural actual de `Europe/Madrid`; alias histórico `october_2026` → `2026-10`; límites `[start,end)` con fechas civiles para `reservation_date`/`cv_signed_date` y UTC convertido para `created_date`. Futuro, formato inválido o mes anterior al mínimo devuelve `422`, sin fallback silencioso. No cambia fuente, fórmula, universo, deduplicación, auditoría o exportación de los KPI legacy. |
| Producción y cohorte de las pestañas legacy | `Opportunity.CreatedDate`, `OPO_FEC_Fecha_de_reserva__c`, `Fecha_firma_contrato__c` → sincronizador existente → `salesforce_opportunities` (`created_date`, `reservation_date`, `cv_signed_date`, flags/etapa/owner/vehículo) → `ReservationsSalesDashboardDatasetService::{aggregate,productionSalesQuery,reservationEventsQuery}`; portal continúa por `OpportunityPortalNormalizer` | El cambio sólo amplía la selección mensual y serializa límites técnicos/timezone. La deduplicación por identidad de vehículo/fecha, filtros de tipo/ámbito, nulos, redondeos y auditoría JSON/CSV se mantienen. No se toca sincronización ni se ejecutan consultas externas. |
| Rendimiento completo/parcial | Interest materializado por `SalesforceInterestSyncService`/versiones-pertenencias → `InterestGenerationReader` → `CommercialPerformanceDatasetService::aggregateInterests` y `CommercialPerformanceAuditService::appendInterests`; Opportunity local → `aggregateOpportunities`; `commercial_performance_monthly_targets`, `commercial_delegation_snapshots` y `salesforce_opportunity_stage_transitions` completan objetivo, roster y cancelación | Con generación publicada: contrato completo vigente. Sin ella: `dataset_mode=partial`, `availability.status=partial`; se conservan Opportunities, reservas/ventas, margen y cancelaciones según cobertura, mientras Interests, `lead_to_reservation_pct`/interés→reserva, ranking, comparativas de equipo/delegación y cumplimiento global son `null`/N/D. `excluded_no_activity_commercials` también es `null`: la falta de Interests no prueba ausencia de actividad. No se usa la proyección operativa, no se inventan ceros y el objetivo/cumplimiento individual puede mantenerse para una fila evaluable. |
| Auditoría, incidencias y caché de Rendimiento | `CommercialPerformanceAuditService::payload` omite `appendInterests()` en parcial y mantiene eventos locales, transiciones, deduplicación y evaluación; `CommercialPerformanceDatasetService::dataIncidentSummary()` recibe `currentRows` antes de los filtros organizativos; JS presenta disponibilidad/N/D. `reservas-ventas-commercial-performance-base-v6` incluye mes, versión y contexto de fuente disponible/no disponible | La auditoría parcial no lista eventos Interest ni presenta su ausencia como cero o certificación; run/cutoff Interest quedan nulos. En completo, `data_incident` conserva el alcance anterior a Zona/Delegación/Comercial y sigue fuera del universo evaluable. Una generación explícita inválida responde `503 interest_dataset_unavailable`. El lector global y el puntero de publicación no cambian; no hay publicación automática. |
| Presentación del universo y peticiones obsoletas | `resources/js/reports/reservations-sales-dashboard.js::{renderPerformanceUniverse,formatAvailableNumber,reloadCommercialPerformance}` → `performanceUniverse`, aviso parcial y estado de carga/error; `tests/js/reservations-sales-commercial-performance.test.mjs` | Los contadores sin evidencia suficiente se presentan como **N/D**, nunca como cero, guion ambiguo o `undefined`. El `requestId` monotónico impide que un error de una petición obsoleta reemplace el estado de la última petición; no cambia el payload ni la auditoría. |
| Evidencia de pruebas | `tests/Feature/ReservationsSalesPeriodSelectorTest.php`, `tests/Feature/ReservationsSalesCommercialPerformanceTest.php`, `tests/js/reservations-sales-period-selector.test.mjs`, `tests/js/reservations-sales-commercial-performance.test.mjs` | La evidencia de HEAD cubre meses dinámicos, alias/canónico, DST y límites, `422`, modo parcial, auditoría sin Interests, aislamiento de caché, retorno a completo, token explícito inválido y presentación parcial. La corrección añade el ratio nulo, la ausencia no demostrable y la incidencia filtrada; la prueba JS cubre N/D y el error obsoleto. Los recuentos finales se registran en `docs/ai/HANDOFF.md` y deben confirmarse en CI. |

La evidencia operativa aportada por el usuario indica ausencia de generación
Interest publicada en producción, con una generación `validating` sin fecha de
publicación y otras en `failed`; no se incluyen IDs ni payloads y no se verificó
contra producción desde esta revisión.

### F2 mensual completada sin verificación (operación, no KPI)

| Contrato | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Revisión mensual F2 | `SalesforceInterestSyncService::functionalPeriodSoql()` → `Interes__c` por mes funcional y `CreatedDate <= effective_cutoff_at` → `mapRecord()` → `InterestMonthlyContentHasher` compartido por extracción y verificación de `InterestMonthlyRecoveryService` → `evidence.verification`. `SyncCurrentMonthInterestsCommand` conserva la revisión `completed` no verificada y llama a `prepare(newRevision=true)` sólo con cutoff posterior. F2M y F5 exigen ahora `verification.verified=true` en sus propios `prepare()`. `MonthlyInterestProvisionalReader` sólo valida F2/F2M/F5 verificadas. | Una revisión inválida no alimenta F2M, F5, proyección ni generación oficial. La siguiente relee el mes completo por lotes; no cambia universo, fórmula, filtro, exportación ni lector oficial. El cutoff limita pertenencia, no congela el contenido actual; el contador de diferencias no acredita campo ni causa. No hay certificación histórica ni publicación automática. |
| Dashboard administrativo operativo de noviembre: total, estados, tipos, origen y procedencia | `Interes__c` mediante `SalesforceInterestSyncService::functionalPeriodSoql()` con mes funcional Madrid y `CreatedDate <= cutoff`, `SalesforceClient::queryPages(..., true)` y `mapRecord()` → `OperationalInterestMonthlySync` → `salesforce_interest_operational_runs/rows/incidents` → `LeadRecordTypeNormalizer`, `LeadDelegationNormalizer` y `ObservedInterestOwnerProjection` → `salesforce_interest_october_provisional_projection_rows` bajo scope `operational_2026_11` y clave de versión → puntero `salesforce_interest_operational_months` → `OperationalInterestMonthlyReader` → `October2026ProvisionalInterestDashboardDatasetService` → tarjetas, tablas y filtros combinados de `/informes/leads?period=november_2026`. Los estados `Convertido`, `Descartado` y `Potencial`, y canal `Llamada`/`Formulario`, agregan solo las filas activas admitidas de la misma clave; porcentajes dividen por ese total y redondean a dos decimales. | `observed = admitted + quarantined` incluye soft deletes observados; el total visible `eligible_active_matching` excluye borrados y cuarentena. La segunda lectura exige identidades y cobertura completas; cambio de hash individual registra máscara HMAC y conserva última observación válida sin afirmar igualdad. Los filtros cruzados operan sobre la fila proyectada, nunca sobre distribuciones marginales. Ausencias categóricas son «Sin clasificar». Task/Event solo aporta recuentos cuando un run operativo completado está fijado al mismo origen y comunica su cobertura completa o parcial; gestión y elegibilidad operativa siguen `null` hasta una proyección KPI administrativa de la misma pareja de runs; comparativa y elegibilidad histórica continúan no disponibles. Flag y admin limitan acceso; sin fuente activa se conserva el lector mensual estricto, mientras un puntero operativo incoherente falla cerrado. No cambia KPI, fórmula, auditoría ni CSV oficiales; no se publica generación. |

| Interests noviembre: calidad de procedencia y recuento de actividades operativo provisional | `Interes__c.IN_Delegacion_Procedencia__c` → `OperationalInterestMonthlySync` → `salesforce_interest_operational_rows.origin_delegation` → `OperationalInterestQualitySnapshot` + `LeadDelegationNormalizer` → `salesforce_interest_operational_quality.delegation_quality`, anclado a run/proyección. Un comando administrativo local produce conteos de vacío, `General`, otros desconocidos y reconocidos; HTTP lee solo el snapshot compatible. `Task/Event` con `WhatId` de Interests de ese run → `OperationalInterestActivitySync` (bloques `WhatId`, `queryPages(..., true)`, dos lecturas, `Id` keyset, lease y checkpoints) → `salesforce_interest_operational_activity_rows` (`verified_at` o `quarantined_at` y motivo por identidad) → resumen solo de filas verificadas y no borradas por Interest y run en `salesforce_interest_operational_activity_summaries` con clave HMAC → unión uno a uno en `October2026ProvisionalInterestDashboardDatasetService` sobre `operational_2026_11`. `activities` suma actividades no borradas; `interests_with_activity` cuenta Interests filtrados con resumen positivo. Ambos usan los filtros combinados y el total de la misma proyección. La fecha funcional Task es `ActivityDate` Madrid; la de Event es `StartDateTime` UTC. | El diagnóstico de delegación no guarda valores originales ni acredita la distribución productiva detallada. `General` permanece no reconocido y ninguna delegación se infiere de propietario comercial. Los contadores Task/Event son `null` sin una ejecución compatible. `coverage_complete=false` y `quarantined_count` señalan un subconjunto admitido: sus recuentos y cualquier cero son mínimos observados, no prueba de ausencia total. Una identidad nueva, ausente o con `WhatId` cambiado, incluso entre bloques de extracción, queda en cuarentena individual y no aporta al agregado; una ejecución parcial no reemplaza un run completo aún compatible. `status.active` exige compatibilidad con el run actual de Intereses, además del puntero almacenado. Cambios de contenido admitidos se cuentan y conservan como última observación; no existe certificación histórica ni garantía después de la segunda lectura. Un Task/Event posterior al mes del Interest puede estar incluido porque no se filtra por fecha de actividad. No hay evidencia de comercial ejecutor, llamada atendida ni primer contacto. La gestión según fórmula oficial sólo se deriva tras una proyección administrativa compatible, con nulos para ausencias no demostrables en actividad parcial. No cambia generación publicada, CSV, lectores ni métricas de Llamadas u otros informes. Pruebas sintéticas `OperationalInterestMonthlySyncTest` y `OperationalInterestActivitySyncTest`; lectura Salesforce productiva y latencia real no verificadas. |

| Intereses operativos de octubre/noviembre: gestión y calidad comercial | `Interes__c.IN_Estado__c`, `OwnerId`, `Owner.Name`, `IN_Delegacion_Procedencia__c`, `CreatedDate`/fecha origen → `SalesforceInterestSyncService::mapRecord()` → `salesforce_interest_operational_rows` y proyección categórica del run activo. `Task.ActivityDate` (día Madrid) y `Event.StartDateTime` (UTC) → `OperationalInterestActivitySync` → resúmenes no borrados, verificados y unidos por `interest_key` HMAC de la misma pareja de runs. `reports:project-operational-interest-kpis <YYYY-MM> --confirm` aplica `SalesforceInterestDashboardDatasetService::decorateLead()` a lotes de 500, consulta `salesforce_users` local (activo; perfiles `Compra/Venta`/`Comerciales Partner Community`) y guarda booleanos/nulos por Interest, cabecera con referencia temporal, huella de usuarios y cobertura. `October2026ProvisionalInterestDashboardDatasetService` agrega por filtro y versión las mismas filas que total, procedencia, fuente y comerciales. | `gestionados` = Convertido + Descartado + Potencial con última actividad funcional en los tres días anteriores a la referencia, sin sumar estados fuera de esos casos; `% gestionados` = gestionados / total filtrado, redondeado a dos decimales. `potenciales_sin_trabajar` = Potencial no técnico sin actividad reciente demostrable; `leads_unassigned` = Potencial con owner técnico. Sin run Task/Event compatible, los primeros KPI quedan nulos; si toda cuarentena es `new_during_verify`, la ausencia solo es indeterminada para el `WhatId` conservado de cada incidencia; con otro motivo, los potenciales sin actividad reciente quedan globalmente indeterminados. Un filtro con alguna fila desconocida devuelve `null` para ese agregado. Actividad reciente verificada y estados Convertido/Descartado siguen acreditables. `without_eligible_commercial` cuenta owner sin usuario local elegible; `without_commercial_delegation` cuenta usuario elegible sin delegación reconocida por `LeadDelegationNormalizer` (incluido `General`). Usuarios actuales observados al proyectar no certifican elegibilidad histórica ni actor de Task/Event. Octubre requiere run operativo suyo completado/activado; hasta entonces conserva su fuente administrativa previa. Flag/admin/no-store/fail-closed, sin CSV provisional ni cambio oficial. |
| Fuente compartida operativa para futuras Campañas y Reservas/Ventas | `Interes__c.IN_RP_Fuente_Original__c`, `IN_utm_campaign__c`, `IN_utm_content__c`, `IN_utm_id__c`, `IN_utm_medium__c`, `IN_utm_source__c` e `IN_utm_term__c`, ya seleccionados/mapeados/hasheados en `SalesforceInterestSyncService` → `OperationalInterestMonthlySync::storedRow()` → siete columnas cifradas `*_ciphertext` de `salesforce_interest_operational_rows` en runs **v2 futuros**. `OperationalInterestSourceReader::open(year, month, requireUtm)` fija run/proyección/actividad y entrega por `eachBatch` hasta 500 filas activas con identidad, fecha funcional, estado/tipo/fuente/medio/canal, procedencia/owner, Lead/Account, vehículos, `IN_VEN_Oportunidad__c`, UTM, cutoff, cobertura e incidencias agregadas. | Runs v1 completados o ya preparados/fallidos quedan en v1 al reanudarse, sin escrituras UTM nuevas, y `requireUtm=true` los rechaza; null en v1 no prueba ausencia de UTM. El lector es local y revalida punteros antes/después de cada lote; un futuro consumidor debe construir staging y comprobar versión al final antes de activar. No modifica actualmente `CampaignAttributionBuilderService`, `CampaignPublicationReadiness` ni `OpportunityInterestAttributionService`: continúan con generación publicada y fuentes económicas propias. Se debe contrastar `Opportunity.HRM_Interes_Origen__c` frente a `Interes__c.IN_VEN_Oportunidad__c`, unicidad, cutoffs, UTM y cobertura de Opportunities antes de atribuir o publicar. No hay ventas/campañas inferidas ni cierres alterados. |

La selección de la versión operativa que alimenta ese mismo universo avanza
solo por `(effective_cutoff_at UTC, run_id)`. Una ejecución fallida superada
queda como `failed/superseded` con sus incidencias y checkpoints y no hace
SOQL al reintentarse; la transacción de activación revalida la precedencia con
el mes bloqueado. Los filtros, denominadores, fórmulas y KPI no cambian.

Los normalizadores funcionales, configuración de clasificaciones, umbrales,
redondeos, nulos de KPIs y fechas pivote no cambian en este diff. No se han
reauditado todas sus cadenas de 23 campos. Origen vacío se normaliza a null en
persistencia; unicidad y cuarentena son por generación. Las pruebas sintéticas
no demuestran que los 270.000 cambios procedieran de una actualización masiva
legítima. Detalle operativo, esquema, evidencias iniciales, borrados y limitaciones
en [generaciones F2/F5](salesforce-interest-generations.md).

### Scheduler de la fuente operacional de Interests (orquestación, no KPI)

| Contrato | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Automatización del mes actual | `OperationalTaskCatalog` → `operations:run` → `salesforce:sync-interest-operational-current --allow-salesforce-read` → `OperationalInterestCurrentAutomation::run()` encadena `OperationalInterestMonthlySync`, `OperationalInterestQualitySnapshot`, `OperationalInterestActivitySync` y `OperationalInterestKpiProjector`. La configuración `OPERATIONS_INTEREST_OPERATIONAL_CURRENT_SYNC_ENABLED` está apagada por defecto; la reserva es exclusiva/persistente y la ventana es de 240 minutos. | Coordina únicamente los contratos operativos ya descritos: mes `Europe/Madrid`, runs/proyección locales compatibles y contrato KPI explícito para el mes canónico habilitado. La implementación actual valida ese mes con el dominio de Campañas (`CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` y flags históricos), aunque la selección HTTP de Intereses usa su propia allowlist. Reanudar o preparar evidencia no publica generaciones ni mueve punteros oficiales, y no altera fórmulas, universos, filtros, redondeos, nulos, exportaciones o auditorías oficiales. Requiere flag, allowlist y autorización explícita de lectura; la ausencia de contrato o una incoherencia falla cerrada. Las pruebas de catálogo/autorización son sintéticas; no hay evidencia Salesforce ni productiva. |

### Automatización diaria operacional de Campañas (orquestación, no KPI)

`campaigns-sync-daily-operational` (`20 9 * * *`, `Europe/Madrid`, ventana de
300 minutos y gracia de 120) está deshabilitada por
`CAMPAIGN_OPERATIONAL_DAILY_AUTOMATION_ENABLED=false` y no admite ejecución
manual. Cuando se habilita, `CampaignDailyOperationalAutomation::run()` reclama
y ejecuta en orden `campaigns-sync-meta`, `campaigns-sync-google`,
`salesforce-sync-interest-operational-current`,
`salesforce-sync-opportunities`, `salesforce-sync-opportunity-interest-direct` y
`campaigns-sync-current-status`; después invoca
`CampaignOperationalAttributionBuilder::build()` para el mes actual. No depende
de `salesforce-sync-interest-reporting`. Una dependencia con salida distinta de
cero detiene la cadena antes de preparar la atribución. El resultado queda
`prepared_pending_approval` y el puntero mensual sigue sin moverse; solo un flag
separado de autoactivación puede cambiar ese estado y está desactivado por
defecto. La tarea no cambia KPI, lectores, exportaciones, auditorías,
universos, filtros, fórmulas, nulos o redondeos oficiales de Campañas. Esta evidencia
corresponde a `app/Services/Campaigns/CampaignDailyOperationalAutomation.php`,
`app/Services/Operations/OperationalTaskCatalog.php`,
`config/campaign_operational.php` y
`tests/Feature/CampaignDailyOperationalAutomationTest.php`.

### Campañas multinegocio — ámbito, identidad y capacidades (2026-12-14)

| Contrato | Cadena contrastada | Estado y límites |
| --- | --- | --- |
| Selector y scope de negocio | CampaignBusinessScope → config/campaigns.php → CampaignDashboardDatasetService::filters() y applyBusinessScopeFilter() → selector businessScope en Blade/JS. | Vigente para hr_motor, hr_new_cars, hr_renting y consolidated. Una petición sin business_scope se normaliza a hr_motor; solo consolidated explícito combina los tres negocios. La identidad es exactamente proveedor/cuenta; no se usa el nombre de campaña. |
| Identidad y aislamiento | campaign_platform_daily_metrics.account_id, campaign_attributions.account_id, nueva campaign_lead_attributions.account_id y campaign_operational_attributions.account_id; rowKey() incluye cuenta y CampaignBusinessScope::scopeFor(platform, account_id) conserva el negocio real. | Evita mezclar el mismo Campaign ID entre negocios, también en Consolidado y CSV. El fallback canónico de atribuciones se acota por interest_id y plataforma; los índices de 2026_12_14_130000 reducen el coste de esa consulta. |
| Capacidades New Cars/Renting | applyBusinessScopeCapabilities() y monthlyDefinitionsForScope() conservan adquisición e Interests y dejan en null oportunidades, reservas, ventas, compras, contratos, ROAS/ROI y ratios comerciales no certificados. | No se reutiliza cv_signed como contrato de Renting ni se inventa una fuente de compras. La cobertura de Salesforce se mantiene certificada antes de mostrar CPL. |
| Consolidado | summaryFromRows() y withRatios() agregan inversión, impresiones, clics e Interests y calculan CTR/CPC/CPL sobre los denominadores agregados. | Solo incluye las seis cuentas del registro. Un ámbito sin Interest certificado permanece incompleto; los KPI comerciales no aplicables no se muestran como cero. |
| Disponibilidad por cuenta y cierres | platformAvailability() contrasta cada cuenta configurada con filas de métricas por segmento abierto y con snapshot_accounts_by_platform en meses cerrados. | Una ejecución de Meta/Google de HR Motor no acredita New Cars o Renting. Si una cuenta nueva no existe en el snapshot cerrado, el histórico queda bloqueado con aviso explícito; no se reabre ni se reescribe. |
| Revisión económica cerrada | `CampaignInvestmentClosureService::prepareReview()` → `campaign_investment_closure_reviews`/`campaign_investment_closure_review_rows` → aprobación administrativa → `effectiveEconomicRows()` en la evidencia de lectura. | Es una proyección aditiva y acumulativa: cada versión declara `base_version`/`base_snapshot_version`; la lectura aplica todas las aprobadas en orden sobre el snapshot inmutable, con identidad canónica `(platform, account_id, campaign_id)`. `provider` exige runs, cuenta, mes, cutoff y métricas verificables; `manual_adjustment` exige autorización y no se presenta como métrica Meta/Google. La cobertura se expone por mes/cuenta y la ausencia queda parcial/bloqueada, nunca como cero. |
| Presentación y limpieza | applyBusinessScopeCapabilities(), charts(), rankings, CampaignDashboardDataController y resetFilters() preservan el ámbito seleccionado. | New Cars, Renting y Consolidado ocultan resultados comerciales no aplicables y los serializan como null/blanco, no cero, en gráficos, funnels, rankings y CSV. Limpiar filtros no cambia el negocio. |
| Operativa, auditoría y exportación | operationalPayload() conserva isAdmin() || isDirector(); la preparación usa el contexto económico Consolidado y la lectura filtra por cuenta/ámbito; CampaignDashboardDataController sanitiza todos los CSV. | Dirección conserva el acceso operacional existente. HR Motor, New Cars, Renting y Consolidado comparten una preparación versionada sin duplicar filas; los ámbitos nuevos mantienen solo métricas aplicables y avisos de cobertura. No se cambian permisos, fórmulas económicas ni Comisiones, y no se ejecutan sincronizaciones. |
### PR #189 — conciliación económica, entregas compartidas e identidad física

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Store Manager: entregas propias | `salesforce_opportunities` elegibles → `monthlyOpportunities(..., false)` + `isDelivery` + `OwnerId` → componente económico | `own_non_shared_deliveries`, `own_shared_deliveries` y `owner_total_deliveries` se conservan separados; desde `2026-11`, `computable_individual_deliveries` deduplica ambos conjuntos por `Opportunity.Id` y alimenta incentivo/KPI. Octubre y anteriores mantienen la exclusión histórica; participantes secundarios nunca computan. |
| Store Manager: financiación/garantías compartidas | `financial_commission` (`Comisi_n_Financiera__c`) y `garantia_total` (`Garant_a_Total__c`) de operaciones cuyo `OwnerId` es el propietario | La operación compartida pertenece económicamente al propietario; el secundario recibe 0 %. `NULL` de garantía Salesforce equivale a cero; financiación desconocida no se convierte en cero. |
| Excepciones económicas | `COMMERCIAL_ECONOMIC_EXCEPTIONS` → roster operativo efectivo → reconciliación por Opportunity → cierre | La excepción exige identidad, destino, incorporación efectiva y ausencia de doble atribución. Jimmy se atribuye a Villarreal solo en 2026-11; Omar queda excluido desde 2026-11 y las dos cuentas de Marian desde 2026-10. |
| Identidad física y responsable de Store Manager | `Delegacion__c.Id`/nombre → `CommercialCommissionFormulaConfigService::STORE_MANAGER_DELEGATION_IDENTITIES` → objetivos, `DelegationManagerHistoryResolver`, roster, entregas y compras | Rivas, Málaga Ortega, Málaga Almacha y Málaga Santa Bárbara tienen claves independientes; la lectura histórica consulta IDs/alias en lote sin reescribir evidencia. `Malga` es ambiguo. |
| Equivalencia económica de cuentas Salesforce | `COMMERCIAL_ECONOMIC_IDENTITY_EQUIVALENCES` → universo mensual, roster, KPI, penalización, exención y conciliación | Ernesto se representa por `005Qx00000L0XPhIAN` en noviembre; se consolidan ambas cuentas, se conservan IDs de origen y se deduplica por `Opportunity.Id`. No hay agrupación por nombre. |
| Diagnóstico read-only de conciliación | `CommercialCommissionDashboardService::summarizeStoreManagerEconomicReconciliation` → `commissions:diagnose-store-manager` | Cada fila conserva `operation_id`/`opportunity_id`, propietario origen y representante económico. Los filtros compactos no escriben ni consultan Salesforce; `--global-incidents` evita repetir incidencias por tienda. |
| Identidad física de Málaga | `Delegacion` ID/nombre → `StoreManagerCommissionTargetService::resolvePhysicalStore` | Ortega, Almacha y Santa Bárbara mantienen claves/IDs independientes; `Malga` es ambiguo y no se remapea automáticamente. |
| Normalización de leads | `LeadDelegationNormalizer` → alias de nombre visible/grupo/zona | Reconoce los tres nombres nuevos sin cambiar el contrato regional ni fusionar su identidad física con los alias históricos. |
| Rivas: responsable de cierre | `salesforce_delegation_manager_history` → `DelegationManagerHistoryResolver` | El nombre informado no basta: sin User ID/evidencia el estado es `unresolved`; no se usa Area Manager como sustituto. |

### Continuación posterior a PR #190

| Contrato/KPI | Fuente y transformación | Estado y límites |
| --- | --- | --- |
| Identidad económica consolidada de Ernesto | `COMMERCIAL_ECONOMIC_IDENTITY_EQUIVALENCES` + `COMMERCIAL_ECONOMIC_EXCEPTIONS` → representante económico y cuentas originales → reconciliación/Store Manager | Rivas solo para `2026-11`; la cuenta secundaria no crea un segundo componente ni altera la tienda física. La atribución exige destino y roster operativo efectivos. |
| Equipo económico vacío | Operaciones físicas del establecimiento + excepciones económicas autorizadas → `economic_team_status` / `economic_team_subtotal` | `empty_justified` permite subtotal `0,00` y resultado operativo provisional; nunca certifica. La ausencia de evidencia queda `empty_pending` y bloquea. |
| Diagnóstico compacto | Filas de dashboard → filtros de delegación, responsable, identidad, propietario, miembro, pendientes y conflictos → conciliación económica proyectada | El modo sin filtros conserva el universo completo. Los modos filtrados no devuelven operaciones, contadores ni incidencias económicas fuera del alcance; el comando no escribe ni consulta Salesforce. |

### Organización y objetivos por delegación — diciembre de 2026

| Contrato/KPI | Fuente y transformación | Estado y límites |
| --- | --- | --- |
| Panel mensual único | `CommercialCommissionOrganizationService::forMonth()` → `CommercialCommissionFormulaConfigService::forMonth()` + `StoreManagerCommissionTargetService::forMonth()` + `DelegationManagerHistoryResolver::resolveOperational()` → `settings.blade.php` | Agrupa por zona canónica y muestra Area Manager, responsable de tienda, inclusión, procedencia, objetivos y estado. La lectura no materializa ni escribe objetivos; es configuración/diagnóstico y no calcula ni aprueba comisiones. |
| Catálogo estable de Area Manager | `ReportUser` con rol efectivo Area Manager/legacy y `SalesforceUser` local activo acreditado → `areaManagerKeyForReportUser()` (`report-user-{id}`) → configuración mensual | Solo la identidad activa acreditada es seleccionable para una nueva asignación. Las claves legacy, usuarios inactivos y claves históricas con cambio de rol se conservan para lectura; no se fusionan por nombre ni se mutan roles, permisos o `area_zone`. |
| Objetivos compartidos | `commercial_commission_month_settings.area_manager.assignments.objectives` antes de octubre; `store_manager_commission_targets` + `store_manager_commission_target_events` desde octubre → `CommercialCommissionOrganizationService::saveForMonth()` | Solo los cambios efectivos se persisten y requieren confirmación explícita por KPI desde octubre; `missing`, cero, `not_applicable`, coherente y divergente permanecen diferenciados. No se actualiza una fuente aislada sin fila Store Manager materializada, y octubre/cierres protegidos no se reescriben. Beneficio/garantía premium no se reemplazan por entregas/compras. |
| Responsables manuales y automático | SalesforceUser/ReportUser locales elegibles + `salesforce_delegation_manager_history` → `DelegationManagerEvidenceService`/`DelegationManagerHistoryResolver` | No se fabrican IDs ni se crea histórico paralelo. `automatic-recovery` conserva la decisión manual y libera únicamente el resolver operativo; evidencias provisionales no acreditan cobertura histórica. |
| Protección de cierres | `CommercialCommissionClosure` scopes `legacy`, `commercials`, `delegations`, `area_manager` y estados candidato/definitivo → controlador, servicio de organización, `StoreManagerCommissionTargetService` y evidencia | Los objetivos directos también quedan protegidos por los cierres de Delegaciones y Area Manager. Financials, Call Center y Contact Center son cierres independientes. La protección es server-side y transaccional; no se reabre ni se modifica ningún snapshot. |

### Revisión final PR #195 — presentación ejecutiva y exportación

Esta sección no crea un KPI ni una fuente nueva: traza la presentación de los
campos económicos ya documentados en la actualización focal de Store Manager.

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Fuente API y réplica local | `SalesforceOpportunitySyncService::{buildOpportunitySoql,saveRecord}` consulta `Opportunity.Fecha_firma_contrato__c`, `OPO_CAS_Contrato_CV_firmado__c`, `RecordType.Name`, `StageName`, `OwnerId`, `Owner.Name`, `Owner.IsActive`, `Owner.USR_SEL_Delegacion__c`, `Delegacion_del_propietario__c`, `Tienda_de_entrega__c`, `Entrega_Compartida__c`, `Garant_a_Total__c`, `Comisi_n_Financiera__c` y `Gestion_de_venta__c`; `SalesforceSyncOpportunitiesCommand` los normaliza a `salesforce_opportunities.cv_signed`, `cv_signed_date`, `record_type_name`, `stage_name`, `owner_id`, `owner_name`, `owner_is_active`, `owner_delegation`, `report_owner_delegation`, `delivery_store`, `shared_delivery_id`, `garantia_total`, `financial_commission` y `gestion_de_venta`. | El dashboard lee la réplica local; esta revisión no ejecuta sincronizaciones ni consulta Salesforce. `raw_payload` queda como evidencia local, no como columna de la tabla ejecutiva. |
| Pivote, universo y filtros | `EligibleDeliveryOpportunityQuery::forPeriod()` usa `cv_signed`, `cv_signed_date` en `[inicio, siguiente mes)`, excluye `Cerrada perdida` y admite `Venta`, `Cambio` o nombre `Facilitea`; la compra mensual usa `CommercialCommissionDashboardService::monthlyStoreManagerPurchaseOpportunities()`. `CommercialCommissionFormulaConfigService` normaliza la delegación y `StoreManagerCommissionTargetService` aporta metas por mes. | La tienda física procede de `delivery_store`; no se sustituye por la delegación del propietario. Las compartidas entran una vez en el volumen físico y la identidad económica/OwnerId se deduplica por `Opportunity.Id` según la adenda vigente. Los filtros de ámbito y snapshot se aplican antes de exportar. |
| Total visible de Delegaciones | `CommercialCommissionDashboardController::storeManagerExecutiveTotalCell()` y la rama ejecutiva de `index.blade.php` seleccionan `total_commission` → `store_manager_operational_total` → `store_manager_partial_estimate_total` → `store_manager_partial_total` → `Pendiente`; los dos parciales aplican `max(0)` solo a la presentación y conservan el subtotal aritmético original. | `Definitivo` solo identifica un snapshot aprobado. `Calculada · pendiente de aprobación`, `Cálculo reabierto`, `Cálculo provisional`, `Operativo provisional`, `Estimación parcial · no aprobable`, `Subtotal parcial · no aprobable` y `Pendiente` no son liquidaciones aprobables; no se repite el cálculo. |
| Total económico XLSX | `storeManagerExecutiveCommissionSheet()` prepara las 13 columnas y `SimpleXlsxWorkbookWriter::cell_formats` conserva enteros, decimales y EUR como celdas numéricas. `currency_definitive`, `currency_pending`, `currency_reopened`, `currency_provisional`, `currency_operational` y `currency_partial` añaden el estado al formato de la celda `Total`. | `null` queda sin valor numérico (celda vacía/no numérica), nunca cero; un cero acreditado sigue siendo numérico. La fila final distingue `Total`, `Subtotal conocido`, `Total operativo provisional`, `Subtotal operativo conocido`, `Estimación parcial · no aprobable`, `Estimación parcial conocida · no aprobable`, `Pendiente` y `Sin datos`, sin mezclar niveles de prioridad. El exportador técnico histórico permanece intacto. |
| Compatibilidad histórica | Cuando `store_manager_plan` no es `october_2026`, el exportador completa únicamente celdas equivalentes ausentes: `deliveries_count` → Ventas, `prima_final` → Incentivo entregas y `reviews_commission_amount` → Reseñas — importe. | No se reutilizan campos históricos como fórmulas del plan vigente ni se reinterpretan snapshots anteriores; la pantalla y el XLSX consumen el mismo payload y snapshot aplicable. |
| Cierre, permisos y seguridad | `exportDelegationsXlsx()` reutiliza `CommercialCommissionDashboardService`, `CommercialCommissionClosureService::candidateOrDefinitiveSnapshot()`, `AreaRestrictedCommissionScope`, `ReportUserAccess::canExportReport()` y el middleware de la ruta `reports.commercial-commissions.export.delegations`. | El recorte server-side por rol/zona/delegación y la selección de snapshot no cambian. No se exponen IDs, equipo económico ni incidencias en la hoja ejecutiva; no se modifican snapshots, cierres, permisos ni datos productivos. |
| Regresión de presentación y permisos | `CommercialCommissionDashboardTest` cubre final pendiente, operativo, parcial, desconocido, cero, dataset vacío, legacy y columnas/avisos de la vista; `SimpleXlsxWorkbookWriterTest` verifica metadatos, congelación, filtro, valores `<v>` y formato; `CommissionVisibilitySecurityTest` y `CommissionMonthClosureTest` cubren acceso/cierre. | Son pruebas sintéticas; no acreditan datos productivos ni sustituyen la revisión remota de la PR. |

### Comprobación técnica posterior — PR #195

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Totales históricos del XLSX | Valores resueltos por fila en `storeManagerExecutiveCommissionSheet()` → agregación de las mismas columnas exportadas | Los fallbacks legacy de `deliveries_count`, `prima_final` y `reviews_commission_amount` se reflejan también en los totales; `null` no se convierte en cero y el cero real permanece sumable. |
| Prioridad de snapshot | `CommissionMonthResolver` → `CommercialCommissionClosureService::candidateOrDefinitiveSnapshot()` → dashboard live solo si no existe snapshot válido | Definitivo y candidato pendiente se exportan desde su snapshot sin reconstrucción. Los ámbitos de zona y delegación se aplican después y siguen siendo server-side. |

### Corrección de exclusiones económicas y readiness — 2026-12-17

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Exclusión económica de Opportunity | `CommercialCommissionFormulaConfigService::COMMERCIAL_OPPORTUNITY_ECONOMIC_EXCLUSIONS` → ID exacto, periodo y scope → `monthlyCommercialOperations()`, `buildStoreManagerProvisionalRows()` y `AreaManagerCommissionDashboardService::build()` | `006Qx00000cB9q6IAC` queda fuera solo en `2026-11` y en `commercials`, `delegations` y `area_manager`. El nombre es informativo; no se usan prefijos, nombres parecidos ni ausencia de tienda. Stock, Campañas, Reservas/Ventas, Llamadas y Contact Center no consumen la entrada. |
| Conciliación y auditoría de exclusiones | Colecciones económicas ya consultadas → partición read-only → `diagnostics.economic_exclusions`, `delegationDeliveriesAudit()` y conciliadores de Store Manager | La Opportunity original no se borra ni se altera; se conserva ID, nombre de origen, motivo, universo, periodo y decisión aplicada. No se crean atribuciones, objetivos, tiendas ni importes y los snapshots no se reinterpretan. |
| Readiness de Delegaciones | `CommercialCommissionSourceReadinessService::inspect()` → componentes de fuente + `delegation_global_issues` + `store_manager_local_status_code` → `preparationOverview()` y Blade | Se distinguen fuentes pendientes, bloqueos globales e incidencias económicas locales. Una fila localmente calculada no se duplica como pendiente por un bloqueo global. `ready` y Preparar siguen siendo gates server-side y fail-closed. |
| Presentación ejecutiva numérica | `resources/views/reports/commercial-commissions/index.blade.php` → clases existentes `num`/`team` sobre cabeceras y celdas de la tabla ejecutiva | Los numéricos quedan alineados a la derecha y Tienda, Jefe y Equipo económico a la izquierda. Es solo presentación: no cambia contadores, fórmulas, XLSX, permisos, cierres ni snapshots. |

### Revisión técnica final PR #196 — integridad de exclusiones y cierres

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Comparación exacta de Opportunity | `CommercialCommissionDashboardService::applyExactOpportunityExclusion()` → comparación binaria en MySQL/MariaDB y comparación binaria de SQLite | Solo coincide el ID completo, incluido el caso de las letras. Un ID similar, el mismo nombre o un prefijo no activa la exclusión; no se modifica la colación ni el esquema. |
| Evidencia de exclusión | `auditCommercialOpportunityExclusions()` + `partitionEconomicOpportunityRows()` + `AreaManagerCommissionDashboardService::economicOpportunityExclusionDiagnostics()` | `configured`, `applied`, `not_present`, universo, motivo, decisión, recuentos de origen y IDs únicos permanecen read-only. `applied_count`/`not_present_count` deduplican IDs y `economic_affectation_count` conserva la aparición económica por universo. |
| Seguridad de diagnóstico | `AreaRestrictedCommissionScope::scopedDiagnostics()` + `AreaManagerCommissionDashboardService::scopeSourceRows()` | Un rol restringido no recibe el catálogo económico global ni IDs de otra zona/delegación/comercial. La autorización server-side y los snapshots no se relajan. |
| Compatibilidad de cierre por versión | `CommercialCommissionFormulaConfigService::isEconomicFormulaVersionCompatibleForMonth()` → `CommercialCommissionClosureService::assertCandidateEconomicIntegrity()` | `2026-12-14.1` conserva periodos/ámbitos no afectados; noviembre afectado exige preparar de nuevo y versiones desconocidas fallan cerradas. `2026-12-17.1` es la versión vigente. Los snapshots definitivos no se reinterpretan. |

### Gestión unificada de comisiones y exportación ejecutiva — 2026-12-18

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Estado y acción por ámbito | `CommercialCommissionClosureService::managementOverview()` → `CommercialCommissionDashboardController::index()` → `partials/commission-management.blade.php` | Una fila por ámbito disponible, recortada por permisos. Reutiliza cierres/snapshots y solo inspecciona readiness del ámbito activo; no construye los seis dashboards live ni concede Preparar/Aprobar por presentación. Candidato incompatible, reapertura y definitivo conservan sus gates server-side. `CommissionMonthClosureTest`, `CommercialCommissionDashboardTest` y `CommissionVisibilitySecurityTest` cubren el contrato. |
| Incidencias de preparación de Delegaciones | Campos existentes de readiness, `store_manager_global_issues`, `store_manager_local_status` y causas locales → `index.blade.php` | La UI agrupa bloqueos globales, incidencias locales y advertencias/fuentes. No elimina el contrato interno, no inventa ceros y no altera la certificación. La agrupación es presentacional y mantiene el recorte de permisos. |
| Representación económica compartida | `storeManagerEconomicPresentation()` → tabla de Delegaciones y `storeManagerExecutiveCommissionSheet()` | Calculado/definitivo, operativo provisional, estimación parcial no aprobable y pendiente son categorías mutuamente excluyentes. El subtotal aritmético parcial se conserva para auditoría y el suelo cero solo afecta a la estimación visible; no se suma dos veces ni se aprueba un parcial. Las regresiones de `CommercialCommissionDashboardTest` cubren exclusividad, auditoría y total visible. |
| Totales y snapshot del XLSX | `exportDelegationsXlsx()` → `CommissionMonthResolver`/snapshot válido → dataset live solo como fallback → escritor compartido | La fila de totales usa los mismos valores resueltos que las filas. Los fallbacks legacy solo completan campos históricos ausentes; `null` sigue siendo desconocido y el cero acreditado es numérico. Zona/delegación y permisos se aplican server-side después de seleccionar la fuente. `CommercialCommissionDashboardTest` cubre exportación histórica y `SimpleXlsxWorkbookWriterTest` el contrato del escritor. |
| Compatibilidad OOXML | `SimpleXlsxWorkbookWriter::workbook()`/`sheet()`/`styles()` | El libro declara `bookViews`, la hoja declara dimensión incluyendo totales y mantiene orden de `autoFilter`/`mergeCells`, congelación y celdas numéricas con formatos de estado. No se modifican assets frontend ni se introduce dependencia. La prueba del escritor es sintética y no certifica un archivo productivo. |

### Preparación extraordinaria de Delegaciones — noviembre de 2026

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Preparación extraordinaria | `CommercialCommissionClosureController::prepareExceptionalDelegations()` → `CommercialCommissionClosureService::prepareExceptionalDelegations()` → dashboard local, readiness y `StoreManagerCommissionTargetService` | Exclusiva de Administración, Delegaciones y `2026-11`; exige razón, referencia, aceptación del provisional y confirmación de Castellón. Valida objetivos completos, una fila física por tienda, fuentes esenciales y ausencia de bloqueos no autorizados. No prepara datos automáticamente ni modifica el cierre ordinario. |
| Snapshot e importes aceptados | `CommercialCommissionClosure` scope `delegations_exceptional` + `CommercialCommissionSnapshot.payload.exceptional` | Las filas y los importes originales permanecen separados de `accepted_amounts`; se conservan `NULL`, estados e incidencias. Se comprueba unicidad, total y correspondencia con los componentes congelados. No se permite sobrescritura ni reapertura del snapshot extraordinario. |
| Excepciones auditables | `store_manager_certification_issues` históricas y causa explícita `empty_pending` de Castellón | Solo se toleran los motivos históricos autorizados y la excepción local de Castellón con confirmación expresa. Incidencias económicas, de identidad, pertenencia, incertidumbre, conciliación o fuentes no autorizadas bloquean fail-closed; no se inventan objetivos, miembros ni importes. |
| Aprobación extraordinaria | `ReportUserAccess::canApproveExceptionalDelegations()` → `CommercialCommissionClosureController::approveExceptionalDelegations()` → validación del snapshot | Solo Director Comercial con autorización efectiva del ámbito Delegaciones. La aprobación no reconstruye live ni consulta Salesforce, registra una auditoría diferenciada y cambia únicamente el estado del scope extraordinario. Los cierres y snapshots ordinarios quedan intactos. |
| Presentación y exportación | `exceptionalDelegationsOverview()` → Blade de gestión → `exportDelegationsXlsx()`/`exportCommissionsXlsx()` | Usuarios autorizados leen primero el snapshot extraordinario; la hoja ejecutiva usa el total aceptado congelado y la hoja técnica mantiene el desglose original. Los recortes server-side por zona/delegación se aplican después. Otros roles conservan el flujo ordinario. |

### Correcciones de aceptación PR #198 — noviembre extraordinario

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Incidencias históricas autorizadas | `CommercialCommissionClosureService::isHistoricalAccreditationIssue()` → normalización estricta de las seis causas históricas → candidato extraordinario | Solo se excluyen del bloqueo las causas de acreditación histórica acreditadas. Los bloqueos económicos, globales, de identidad, pertenencia e incertidumbre permanecen fail-closed; la causa de equipo vacío es exclusiva de Castellón. |
| Huella de dataset aceptado | `exceptionalDatasetFingerprint()` → periodo, objetivos, filas, componentes, importes e incidencias → POST de preparación y `assertExceptionalSnapshotIntegrity()` | Un cambio entre la vista de Administración y el POST rechaza la preparación. El snapshot conserva valores `NULL`, ceros, identidades e incidencias; la canonización numérica solo evita diferencias de tipo JSON equivalentes. |
| Exclusión de doble liquidación | `CommercialCommissionApprover` de Delegaciones bloqueado en transacción → preparación/aprobación/reapertura ordinaria y scope `delegations_exceptional` | Noviembre no puede tener liquidación ordinaria y extraordinaria coexistentes, incluso bajo carrera. La guarda no afecta a diciembre ni a otros ámbitos. |
| Flujo HTTP y fotografía congelada | `CommercialCommissionClosureController` + `commission-management.blade.php` + `CommercialCommissionDashboardController` | Administración prepara y el Director Comercial asignado aprueba solo el snapshot persistido. Tabla y XLSX distinguen `extraordinaria · no certificación técnica`; `Definitivo` sigue reservado al snapshot ordinario aprobado. |

### Readiness real y bloqueos derivados — PR #198

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Clasificación estructurada de readiness | `CommercialCommissionSourceReadinessService::inspect()` → `blocking_details` por fuente, dashboard, conciliación global o fila local → `CommercialCommissionClosureService::buildExceptionalDelegationsCandidate()` | El flujo ordinario conserva `blocking`; la excepción solo tolera filas locales cuyas causas son históricas autorizadas o la causa específica de Castellón. No se autoriza por texto genérico y las fuentes bloqueadas siguen siendo bloqueantes. |
| Integración con datos de readiness | `ReportSyncRun` + objetivos persistidos + 35 filas sintéticas + reseñas verificadas → `ExceptionalDelegationsClosureTest` | Se verifican 19 mensajes locales agregados, readiness ordinario bloqueado, preparación/aprobación HTTP, huella estable e importe congelado. No certifica datos productivos ni ejecuta escrituras externas. |
| Incidencias agregadas respaldadas | `blocking_details.underlying.store_manager_issues` → comparación semántica con `store_manager_certification_issues`/`store_manager_economic_issues` | Cada mensaje agregado debe tener origen estructurado. Solo se toleran duplicados históricos autorizados y la causa explícita de Castellón; mensajes desconocidos y campos bloqueantes conservan el rechazo fail-closed. El snapshot mantiene todos los campos originales. |
| Regresión de 35 delegaciones | Fixture de `ExceptionalDelegationsClosureTest` → 16 calculadas, 18 provisionales y Castellón parcial → preparación HTTP | Comprueba confirmación explícita de Castellón, aceptación de duplicados históricos, rechazo de incidencias económicas/operativas/de identidad/pertenencia/globales y mensajes desconocidos. Son datos sintéticos; no ejecuta preparación productiva. |
| Incidencias operativas duplicadas | `store_manager_operational_issues` + `store_manager_certification_issues` + `store_manager_issues` → `isAuthorizedExceptionalLocalReadinessRow()` | Solo se aceptan la confirmación de cierre y la asignación provisional de cierre cuando coinciden semánticamente en los tres campos. Un mensaje operativo diferente o no respaldado bloquea; no se alteran importes ni snapshots. |
| Casuística productiva de siete delegaciones | `ExceptionalDelegationsClosureTest::representativeProductionDashboard()` → Badalona, Girona, Lliçà de Vall, Málaga Almacha, Málaga Ortega, Málaga Santa Bárbara y Villalba | La fixture conserva 16 calculadas, 18 provisionales, Castellón parcial, cuatro `confirmed_closing`, tres `provisional_closing`, campos económicos/globales vacíos y la aprobación HTTP con snapshot inmutable. |

### Correcciones finales PR #201 — cierre mixto y conciliación por operación

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Cierre mixto de Delegaciones | `blocking_details` local + `delegation_rows` → `historicalAuthorizationAvailable()`/`resolveHistoricalAuthorization()` → `historical_store_keys` y `accepted_totals` → aprobación/pantalla/XLSX | Las filas calculadas mantienen el contrato ordinario y las filas históricas usan el contrato operativo autorizado. El mapa aceptado contiene cada tienda una vez; el snapshot técnico conserva `NULL`, estados e incidencias. Incidencias económicas, globales o identidades duplicadas siguen bloqueando. `ExceptionalDelegationsClosureTest` comprueba 16 calculadas + 19 históricas con readiness real y HTTP completo. |
| Importe original de rapidez | Snapshot definitivo `commercials.summary_rows[].details.appraiser_speed[]` o `original_amount_reconciliation` de un ajuste previo → `CommercialCommissionClosureService::reconcileAppraiserSpeedOriginal()` → `CommercialCommissionAdjustmentService::register()` | La coincidencia exige beneficiario, compra, salida, matrícula y mes, con un único detalle y `commission_amount` numérico. Si no consta importe anterior, el caso verificado es `20 - 0 = 20 EUR`; un agregado de otras operaciones no se reutiliza. Snapshot agregado sin detalle bloquea y requiere evidencia externa autorizada; no se acepta una cifra manual. |
| Auditoría e idempotencia de regularización | Contexto versionado, clave SHA-256 e historial de estados → `commercial_commission_adjustments` | Se mantienen `pending`/`authorized`/`applied`, confirmación externa sin pago y bloqueo de equivalentes históricos incompletos. `CommercialCommissionAdjustmentTest` cubre 20-0, rechazo de 50-70, agregado sin detalle, reintento y permisos. |

### Mejora de tasadores, regularizaciones y cierres — 2026-12-21

| Contrato/KPI | Fuente y transformación | Estado y límites |
|---|---|---|
| Incentivo de rapidez de tasador | `SalesforceOpportunity` local con `cv_signed`, `cv_signed_date`, `record_type_name`, `vehicle_interest_id`/`vehicle_plate`, `appraised_vehicle_id`/`appraised_vehicle_plate` → `CommercialCommissionDashboardService::salesForPurchasedVehicles()` y `resolveAppraiserSpeedDetails()` | La salida válida es la primera `Venta` o `Cambio` firmada después de la compra, excluye perdidas/eliminadas y autorrelación, deduplica la salida y conserva la imputación al mes de compra. En `Cambio` se usa la identidad saliente; `<30`=20 EUR, `30-60`=10 EUR, `>60`=0 EUR. |
| Versionado de rapidez | `CommercialCommissionFormulaConfigService::APPRAISER_SPEED_RULE_VERSION` → compatibilidad de candidatos en `CommercialCommissionClosureService::isCandidateFormulaCompatible()` | Solo bloquea candidatos de Comerciales que contengan compras Cambio de tasador sin la versión independiente. No recalcula definitivos ni invalida candidatos no afectados; una nueva preparación es el mecanismo de corrección. |
| Diferencia económica | Datos autorizados de identidad, operación, vehículo, meses, importes y motivo → `CommercialCommissionAdjustmentService::register()` → `commercial_commission_adjustments` | `amount` y `pending_difference` deben ser `correct_amount - original_amount`; cero se rechaza. El primer mes abierto se calcula server-side y el registro nace `pending`; no modifica dashboards, snapshots ni pagos. |
| Idempotencia y auditoría | SHA-256 de beneficiario, concepto, matrícula, compra, salida y mes original → columna única `idempotency_key` y `source_context` versionado | Una repetición compatible reutiliza el ajuste; evidencia incompatible falla. La ruta GET solo lista ajustes a perfiles con gestión económica y las rutas POST mantienen autorización, CSRF y validación. |
| Gestión de cierres | `CommercialCommissionClosureService::managementOverview()` → `CommercialCommissionDashboardController::index()` → `commission-management.blade.php` | Una sola tarjeta y una fila por ámbito disponible/permitido. Estado de fuentes, estado económico efectivo, importe conocido, fechas, responsable, acción e incidencias se separan; la preparación extraordinaria se integra en Delegaciones. |
| Autorización histórica | `CommercialCommissionSourceReadinessService::blocking_details` + filas locales + `exceptionalDatasetFingerprint()` → `resolveHistoricalAuthorization()` | Solo se autoriza acreditación histórica local con importe completo, identidad y huella coincidente. Fuentes, desconocidos, economía, identidad, duplicidades, conciliación global y mensajes no clasificados mantienen el bloqueo fail-closed; Castellón sigue siendo una excepción de noviembre localizada. |
| Equipo económico | `store_manager_economic_team_status` → clasificación de incidencia de `index.blade.php` y readiness | `populated`, `empty_justified` y `complete` son estados normales; `empty_pending` y desconocido se muestran como bloqueantes. No se convierten importes desconocidos en cero. |
| Estados efectivos y API | Estado ordinario, snapshot extraordinario y eventos de cierre → `statuses()`/`statusPayload()` y `CommercialCommissionClosureController::status()` | Se exponen `effective_status`, etiqueta y scope efectivo sin datos económicos internos para auditoría. La precedencia no convierte un extraordinario en cierre ordinario definitivo y no amplía permisos. |
| Pruebas y exportación | `CommercialCommissionDashboardTest`, cierres, seguridad, ajustes y `SimpleXlsxWorkbookWriterTest` | Se verifican límites Venta/Cambio, deduplicación, autorización fail-closed, estados, permisos, idempotencia y escritor XLSX. Las pruebas son sintéticas; no acreditan datos productivos ni ejecutan ajustes. |
