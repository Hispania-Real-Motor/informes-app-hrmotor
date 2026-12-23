# Informe de Campañas

## Integridad de huellas económicas y transición de atribución — 2027-01

La huella económica de un mes abierto usa únicamente las métricas efectivas y
la cobertura auditable del período solicitado. No incorpora IDs de ejecuciones,
fechas de actualización, horas de sincronización ni mensajes diagnósticos
globales que puedan cambiar cuando Meta o Google vuelven a descargar la misma
ventana móvil de 120 días. Un cambio real de importe, campaña o cobertura del
mismo mes sí cambia la huella; una variación exclusiva de diciembre no invalida
noviembre. Los meses cerrados continúan leyendo su snapshot y sus revisiones
aprobadas, sin reabrirse ni reescribirse.

Las ventanas de plataforma se comparan como intervalos `[inicio, fin)`:
`period_end_at` es exclusivo y no acredita un segmento que comience exactamente
en ese extremo. La disponibilidad sigue resolviéndose por plataforma y cuenta;
la ausencia de evidencia se muestra como parcial o bloqueada, nunca como
inversión cero.

Una petición HTTP nunca promociona un run legacy de relaciones. Los runs v1 se
leen de forma fail-closed hasta una transición administrativa explícita: el
HTTP solo comprueba la huella v2 persistida, sin recalcular el journal en caché
fría; el builder fuerza evidencia fresca y compara las atribuciones materializadas
con la evidencia mensual,
bloquea la discrepancia y, si coincide, actualiza de forma idempotente la huella
v2 y `relationship_fingerprint_migrated_at` dentro de una transacción con
bloqueo de fila. La migración es aditiva y conserva atribuciones, snapshots y
cierres. Un fallo de transición no cambia la evidencia publicada.

La regresión de volumen utiliza 25.547 Interests sintéticos, materialización
por lotes y una lectura HTTP sin consultas a
`salesforce_interest_operational_rows`. En la ejecución de validación registró
27.555 ms de build, 451 ms de HTTP, 90 consultas HTTP y 72 MB de memoria pico
del build; son medidas locales de SQLite y no una certificación productiva.
La recuperación de evidencia histórica que no exista en la fuente publicitaria
requiere una operación de proveedor autorizada o un snapshot certificado; una
revisión manual no convierte datos no verificables en métricas certificadas.

## Revisión de presentación, periodo y diagnóstico — 2026-12-23

Esta revisión contrasta el diff actual de Campañas con el servicio backend, la
vista Blade, el frontend, la configuración compartida y sus regresiones. No
añade KPI ni cambia las fórmulas, fuentes, universos, deduplicación o cierres;
actualiza el fallback de disponibilidad, el gate de lectura/auditoría, la
orquestación operacional y el contrato de presentación.

Esta entrada supersede únicamente las reglas anteriores de estado inicial y
límite de fecha de las secciones fechadas 2026-12-02 y 2026-12-03; el resto de
su historia, incluidos los límites de disponibilidad y auditoría, permanece
vigente según cada sección.

- El estado inicial de la interfaz es **Consolidado** (`consolidated`). La
  selección explícita `business_scope` de una URL se conserva; sin ese
  parámetro, la vista fija Consolidado y el frontend lo envía en la petición.
  Esta regla visual no elimina el fallback fail-closed del backend:
  `CampaignDashboardDatasetService::filters()` sigue normalizando una petición
  que no contenga el parámetro a `hr_motor`. **Limpiar filtros** también vuelve
  a Consolidado. La diferencia entre ambos comportamientos queda intencionada
  y debe conservarse al integrar otros consumidores del servicio.
- La tabla de **Detalle de campañas** incorpora la columna visible **Negocio**.
  Su etiqueta procede de `business_scope_label` cuando está disponible y, en
  otro caso, de la traducción local de `business_scope`; no crea un indicador
  nuevo ni reinterpreta la identidad económica. Las filas conservan además una
  clase visual por plataforma.
- El selector de **Plataforma** es un control visual accesible con opciones
  respaldadas por el catálogo recibido. Los logos locales de Google Ads, Meta
  Ads y ChatGPT se mantienen para las superficies que los presentan, sin
  convertir ChatGPT en una opción si el catálogo no lo devuelve. El `select`
  nativo permanece como estado interno y el fallback textual se conserva si un
  logo no carga. No se consultan proveedores desde la interfaz ni se amplía el
  catálogo por conjetura.
- El periodo implícito del backend, el preset **Mes actual** y el reset de la
  interfaz terminan en el último día civil completo de `Europe/Madrid`, no en
  el día corriente. La prueba PHP fija `2026-12-15` y obtiene `2026-12-14`; la
  prueba JavaScript verifica el mismo límite. Si se abre el día uno, el
  frontend no solicita el resumen y muestra que todavía no existe un día
  completo disponible. Esta evidencia cubre las fechas omitidas y el preset
  automático. El diff no recorta una `end_date` escrita explícitamente por el
  usuario; queda pendiente decidir y probar si esa entrada también debe
  limitarse a ayer antes de documentarla como regla global.
- El diagnóstico autorizado y de lectura local añade la tarea
  `salesforce-sync-interest-operational-current` junto con su último éxito y
  último intento. Cuando existe `campaign_operational_runs`, también expone el
  último run completado de atribución, su mes, identificador, cutoff, cobertura
  de Opportunities e incidencias. La interfaz muestra estos datos junto a
  Meta y Google. La evidencia no certifica por sí sola la cobertura productiva,
  no realiza llamadas a proveedores y no sustituye los controles de readiness.
- `MonthlyOperationalPeriod` acepta el token explícito `current` en la
  allowlist de Campañas y de Leads/Intereses. El token resuelve al mes natural
  actual de `Europe/Madrid` en el momento de leer la configuración y no crea
  una bandera mensual específica. La allowlist solo habilita la selección: no
  demuestra que exista un run, un puntero activo ni cobertura válida.

## Fallback automático, lectura funcional y orquestación diaria — 2026-12-23

Esta entrada supersede únicamente las afirmaciones anteriores que limitaban la
lectura de Campañas a Administración/Dirección o que describían la recuperación
implícita como una elección exclusiva del controlador. La documentación
histórica de la atribución operativa se conserva, pero la regla vigente es la
siguiente:

- `summary`, `campaigns` y `rankings` intentan primero la fuente oficial
  (`CampaignDashboardDatasetService::payload()`). Si esa fuente lanza
  `InterestDatasetUnavailable`, el servicio solo intenta automáticamente la
  atribución mensual activa cuando la petición corresponde exactamente al
  comienzo de un mes `YYYY-MM` habilitado por `MonthlyOperationalPeriod` y su
  `end_date` está vacío o permanece dentro de ese mismo mes. El servicio fuerza
  internamente `source=operational`; no acepta un rango arbitrario para ampliar
  el alcance ni elegir otra fuente.
- La lectura mensual no usa la generación oficial F2/F5: abre el run/proyección
  mensual local mediante `OperationalInterestSourceReader`, exige el contrato
  UTM v2, puntero activo, evidencia económica y fingerprint de relaciones
  vigente. Esta fuente sigue siendo provisional y no certifica F2, F5 ni la
  generación oficial. Si la lectura operativa no puede acreditarse, se conserva
  el payload seguro de métricas de plataforma con aviso; no se fabrica un cero
  de Interests.
- El gate de lectura de la vista, summary, detalle y rankings es
  `ReportUserAccess::canViewCampaigns()`. Conserva Administración y Dirección y
  admite explícitamente el rol funcional Marketing para Campañas. La prueba
  demuestra lectura de KPI provisionales, pero no concede escritura: la
  clasificación y la preparación de cierre siguen respondiendo `403`.
- La auditoría de atribución operativa y su CSV mantienen un gate adicional:
  aunque el lector tenga acceso al informe, `source=operational` solo se admite
  para Administración o Dirección. La auditoría KPI individual continúa
  separada y no se abre para esta fuente. El CSV ordinario de campañas es un
  contrato distinto, pero `CampaignDashboardDatasetService::exportRows()` aplica
  el mismo fallback mensual que el resumen, el detalle y los rankings: solo
  devuelve la proyección cuando el payload queda en
  `operational_provisional`; si la proyección no puede acreditarse, no sustituye
  los datos faltantes por métricas de plataforma ni por ceros y mantiene el
  error de fuente no disponible.
- La automatización diaria es una tarea de scheduler independiente, no una
  lectura HTTP. Con `campaigns-sync-daily-operational` habilitada, la cadena
  reclama y ejecuta, en orden, Meta, Google, Interests operacional,
  Opportunities, snapshot directo Opportunity–Interest y estado actual; solo
  después prepara el run de atribución. Una dependencia fallida detiene la
  preparación y conserva el run activo anterior. `daily_automation_enabled` y
  `daily_automation_auto_activate_enabled` permanecen desactivados por defecto;
  la preparación no activa el puntero salvo que la segunda bandera se habilite
  explícitamente, la cobertura de Opportunities sea completa y la política de
  calidad se cumpla. Con esa activación opt-in, el run preparado pasa a ser el
  activo y el dashboard conserva el aislamiento por `business_scope`. La tarea
  excluye `salesforce-sync-interest-reporting`.
- En escritorio, `.campaigns-filter-bar` tiene seis columnas y
  `.campaign-filter-actions` ocupa ahora `grid-column: 5 / -1`: **Limpiar
  filtros** queda alineado a la derecha en las columnas 5–6. Las reglas de
  tablet y móvil siguen ocupando el ancho previsto y este ajuste no cambia
  filtros de backend, KPI ni exportaciones.

Los artefactos generados de esta revisión deben viajar con el mismo release.
El manifest actual apunta a `assets/app-nsHzapZ0.css`,
`assets/leads-dashboard-vjO-6WId.css` y
`assets/campaigns-dashboard-6WHmzUcm.js`; los hashes anteriores descritos en
la sección histórica de alineación de artefactos no son los activos de este
diff. La compilación local con Vite 8.3.7 y la comprobación de coherencia se
ejecutan como parte de la validación del cambio.

No se requieren migraciones, backfills, sincronizaciones, consultas a
Salesforce o bases de datos productivas ni acciones de producción para la
documentación. La matriz añade la trazabilidad de estos contratos de
presentación y diagnóstico sin inventar nuevos KPI.

## Corrección integral de cobertura multinegocio y revisiones económicas — 2026-12-16

La lectura del ámbito es fail-closed en backend: si `business_scope` falta, se
normaliza a `hr_motor`; solo `business_scope=consolidated` explícito combina
HR Motor, HR New Cars y HR Renting. Cambiar o limpiar filtros no puede ampliar
el ámbito por accidente. La ausencia de `campaign_status` equivale a no aplicar
filtro; `active` e `inactive` solo restringen cuando se solicitan explícitamente.
Al cambiar de ámbito, la interfaz limpia los filtros incompatibles, vuelve a la
fuente oficial y recarga el resumen. En el detalle publicitario, las filas Meta
y Google con `spend` numérico finito y no negativo, incluido `0`, siguen
visibles aunque no tengan resultados comerciales; se excluyen gasto negativo,
ausente o inválido y procedencias Salesforce. Las métricas no aplicables de New
Cars, Renting y Consolidado son `null`/ausentes en payload, gráficos, funnels,
rankings y exportaciones, no ceros fabricados.

La disponibilidad se verifica por `platform + account_id` y por cada segmento
del período. Un run que solo declara HR Motor no acredita New Cars ni Renting.
En un cierre con cobertura parcial se muestran únicamente las cuentas con
evidencia y un aviso de cuentas faltantes; no se presenta la ausencia como
inversión cero. En Consolidado cada fila mantiene su negocio real derivado de
la pareja de plataforma y cuenta, también en el CSV.

La fuente mensual operativa se prepara y activa mediante runs versionados y
se construye con el ámbito Consolidado para que una misma preparación pueda
contener las tres cuentas. La lectura vuelve a filtrar por el ámbito solicitado,
sin duplicar Interests ni mezclar campañas con el mismo ID en cuentas distintas.
Administración y Dirección conservan el acceso operacional existente; los
permisos no se modifican y las vistas siguen fallando de forma segura ante
fuentes incoherentes.

Para corregir una fuente económica de un mes cerrado existe una revisión
aditiva y versionada: Administración prepara filas con motivo, cutoff,
`base_version`, `source_type` y evidencia de origen. La identidad canónica es
`(platform, account_id, campaign_id)`; el nombre es descriptivo y no crea otra
fila cuando la campaña cambia de nombre. Una revisión de proveedor exige runs
completados, cuenta/plataforma/mes cubiertos y métricas iguales al histórico
local; un ajuste manual exige una referencia de autorización y queda etiquetado
como `manual_adjustment`, nunca como Meta/Google. Cada revisión aprobada parte
de la anterior y todas se aplican en orden en una lectura derivada.
El cierre, su `snapshot_version`, sus filas certificadas y su auditoría original
no se reabren, sobrescriben ni eliminan. La migración
`2026_12_16_120000_create_campaign_investment_closure_reviews.php` junto con
`2026_12_16_130000_harden_campaign_investment_closure_reviews.php` y las rutas
de revisión son aditivas y administrativas; no autorizan sincronizaciones,
backfills ni cambios de Comisiones. Si la cobertura de una cuenta histórica no
puede reconstruirse con evidencia, el informe lo declara como bloqueado o
parcial.

La evidencia es sintética y local: esta corrección no consulta Salesforce,
Meta ni Google, no ejecuta sincronizaciones y no certifica por sí sola la
cobertura productiva.

La regla vigente del detalle publicitario sustituye la visibilidad histórica de
la Fase A que exigía gasto estrictamente positivo y un resultado comercial. No
cambia el dataset económico, las fórmulas, los KPI ni la exportación; solo
amplía la presentación de filas publicitarias locales admisibles.

## Corrección de identidad de matching y admisión operativa — 2026-12-15

Esta corrección deja vigente una identidad de campaña acotada por plataforma y
cuenta. Para una fila con `campaign_id`, la clave es
`(platform, account_id, campaign_id)`; cuando no existe `campaign_id`, la clave
es `(platform, account_id, campaign_name normalizado)`. El mismo `campaign_id`
no es global entre cuentas y nunca permite reconciliar una cuenta con otra.

La fuente local de candidatos sigue siendo `campaign_platform_daily_metrics` y,
cuando existe, `campaign_platform_identifiers`, con sus columnas
`platform`, `account_id`, `campaign_id`, `campaign_name`, `ad_id`,
`adset_id` y `ad_group_id`. Los valores de campaña del Interest siguen
procediendo de `salesforce_interests.utm_campaign`, `utm_id` y `utm_content`.
`CampaignAttributionBuilderService::resolveCampaign()` conserva la precedencia
`ad_id` → `adset_id`/`ad_group_id` → `campaign_id`; sus candidatos se comparan
con la identidad completa antes de aceptar un nombre exacto o flexible. Si dos
identificadores apuntan al mismo `campaign_id` en cuentas distintas, son
identidades distintas y el resultado es `ambiguous`, sin atribución cruzada ni
resolución posterior por nombre.

La admisión operativa usa la misma frontera: `operationalMetricLookup()` solo
conserva una fila de métricas si coincide con la clave económica de
`platform + account_id + campaign_id + nombre normalizado`, usando el nombre
como parte de la identidad cuando falta el ID, además de pertenecer a la
plataforma disponible. Por tanto, una campaña económica de la cuenta A no
admite la fila homónima de la cuenta B aunque compartan `campaign_id`; si ambas
cuentas están realmente presentes en el universo económico y los identificadores
del Interest las cruzan, la atribución operativa permanece `ambiguous` con
`ambiguous_attribution`.

La identidad usada en la simulación de reconciliación también incorpora la
cuenta. Esto puede mover un Interest desde `attributed` a `ambiguous` y cambia
solo la evidencia de matching y admisión: no modifica fuente externa, fecha
pivote, universo temporal, filtros de negocio, deduplicación, fórmulas de KPI,
umbrales, nulos, redondeos, exportaciones, cierres ni permisos. No hay migración,
backfill, sincronización ni consulta productiva asociada a esta corrección.
Las regresiones añadidas en `CampaignCommandsTest` y
`CampaignOperationalAttributionTest` cubren, respectivamente, el mismo ID en
dos cuentas para el matching oficial y la admisión/ambigüedad operativa.

## Cierre de revisión multinegocio de PR #188 — 2026-12-15

El ámbito omitido se resuelve en backend como `hr_motor`; únicamente
`business_scope=consolidated` explícito combina negocios. Una atribución
Salesforce sin cuenta publicitaria permanece sin clasificar, aunque sus UTM
contengan marcadores de HR New Cars o HR Renting; no se asigna automáticamente
a HR Motor. La compatibilidad histórica de HR Motor se conserva mediante sus
cuentas Meta/Google registradas y la identidad canónica `(platform, account_id,
campaign_id)`.

La cobertura económica de cierres se valida por cada combinación
`mes+plataforma+account_id`. Si una cuenta falta en un snapshot mensual, el
período se bloquea con el mes y las cuentas faltantes; no se reabre ni se
reescribe el snapshot. Las filas abiertas siguen mostrando su cobertura
separada y los avisos correspondientes.

La exclusión histórica de las campañas cuyo nombre normalizado es `hrrenting`
o `ren2click` se mantiene por defecto. Solo se levanta cuando el matching ha
resuelto inequívocamente una cuenta publicitaria registrada como HR Renting
(`platform + account_id`), nunca por el nombre de la campaña ni por una UTM.
Las mismas etiquetas en cuentas de HR Motor o en una cuenta desconocida siguen
excluidas. La cuenta y la plataforma se conservan en la identidad de la fila;
el nombre únicamente participa después de agotar la precedencia de
identificadores publicitarios.

Meta y Google registran en `report_sync_runs.stats.account_ids` las cuentas
incluidas en cada ejecución económica. La disponibilidad solo usa un run
completado que declara la cuenta solicitada y contiene filas locales para ella;
los runs históricos sin esa relación auditable no certifican cobertura. Este
campo JSON es una ampliación aditiva, sin migración ni backfill.

En HR New Cars, HR Renting y Consolidado los gráficos de evolución exponen
solo adquisición (`spend` e `leads_salesforce`); resultados comerciales no
aplicables siguen ausentes en payload, funnel, rankings y CSV. HR Motor conserva
sus métricas comerciales y no se cambian permisos, fórmulas, Comisiones ni
snapshots certificados.

## Metadatos de sincronización compartidos — 2026-12-10

La ampliación opcional de `ReportSyncRunService` permite registrar un estado
técnico parcial en `stats` sin cambiar el contrato de las ejecuciones existentes.
El comando mensual comercial puede continuar sus fases de Leads/Tasks/Events y
summaries aunque el roster independiente falle; Campañas no consume ese roster
ni el nuevo dato de snapshots. No cambian sus fuentes, fechas, filtros, KPI,
atribuciones, cierres ni exportaciones.

## Compatibilidad del esquema temporal

Las tablas operativas de campañas usan `DATETIME` para los instantes que no
deben recibir un valor implícito del motor. Esto permite ejecutar el esquema
completo en MariaDB 10.6 con modo estricto sin crear fechas cero; no cambia la
fecha pivote, el universo, las fórmulas ni el contenido económico del informe.

## Refinamiento visual y estado inicial vigente (2026-12-02)

Esta sección describe el comportamiento vigente de la interfaz tras el
refinamiento del informe. Las secciones fechadas anteriormente que mencionen
persistencia de preferencias, avisos genéricos, evolución mensual vacía o
acciones de exportación/auditoría dentro del detalle se conservan como
histórico y quedan supersedidas por estas reglas de presentación. No cambia el
dataset, las fórmulas, los cierres, la atribución, los contratos JSON ni los
endpoints.

- El bloque técnico superior de disponibilidad y el aviso genérico inferior de
  provisionalidad no se renderizan en la interfaz. El summary conserva la
  disponibilidad, la evidencia y los avisos accionables para que los controles
  puedan aplicar sus restricciones; los endpoints, permisos y evidencias de
  exportación/auditoría permanecen vigentes. La indicación contextual de una
  métrica operativa provisional no certificada no convierte esa fuente en
  histórica ni certificada.
- La fuente mensual del backend permanece en
  `CampaignDashboardDatasetService` y conserva `charts.monthly_evolution`.
  La sección **Evolución mensual** solo se crea cuando existen filas y al menos
  un valor numérico utilizable en las métricas visibles. El cero numérico es un
  valor válido; valores nulos, ausentes o no numéricos no fabrican una serie.
  La regla se aplica a todos los roles y no altera la respuesta del servicio.
- La cabecera del detalle usa exactamente **Detalle de campañas**; mantiene el
  selector visual de detalle y el botón **Filtro** a la derecha en escritorio,
  con apilado responsive en móvil. Los enlaces **Export CSV** y **Auditar
  atribuciones** se retiran únicamente de esta cabecera; sus rutas, controles
  de autorización, exportaciones y auditorías internas no se eliminan.
- Una visita nueva parte del mes natural actual calculado en `Europe/Madrid`,
  desde el primer hasta el último día del mes. Plataformas, tipos, estado y
  búsqueda empiezan sin restricción; el detalle comienza en **Con resultados
  comerciales**. Los parámetros iniciales `period`, `start_date`, `end_date` y
  `source` siguen siendo compatibles para la primera carga y se consumen de la
  URL después de aplicarse, por lo que no restauran estado al recargar.
- La interfaz ya no escribe preferencias de Campañas en `localStorage` y al
  iniciar elimina solo las claves históricas de este informe, sin limpiar el
  almacenamiento global ni tocar preferencias de otros informes. El contexto,
  columnas, gráficos, detalle, nombres, filtros y rankings viven únicamente
  durante la visita actual. El conjunto inicial de rankings, en este orden, es:
  `top_spend`, `top_impressions`, `top_leads_salesforce`,
  `top_opportunities`, `top_reservations`, `top_sales`, `top_purchases`,
  `best_ctr` y `best_cpc`. Las fichas adicionales siguen disponibles desde su
  control y las que no tienen datos válidos se omiten sin inventar ceros.
- **Limpiar filtros** conserva el ancho natural y la alineación responsive: el
  bloque ocupa las columnas 5–6 del grid de seis en escritorio mediante
   `grid-column: 5 / -1`, el rango completo
  en tablet con contenido a la derecha y el comportamiento de contenedor en
  móvil. La rejilla de KPI comparte `14px` de separación horizontal y vertical
  con Rankings; los títulos de las fichas no reservan una altura mínima
  artificial.

No se requieren migraciones, backfills, nuevas variables de entorno,
sincronizaciones ni acciones sobre producción. La matriz de trazabilidad no
cambia las definiciones de fuente, KPI, universo, filtro de backend o fórmula;
sí registra el nuevo fallback de disponibilidad, los gates de lectura/auditoría,
la orquestación diaria y la alineación de presentación. El contrato de
auditoría operativa se restringe expresamente para lectores funcionales.

## Refinamiento UX/UI de detalle, comparativa, columnas y rankings (2026-12-03)

Esta revisión es la regla vigente para la presentación de la pestaña Campañas
y sus zonas de detalle, tabla, comparación por plataformas, selector de
columnas y rankings. Solo cambia el HTML/CSS generado por el frontend y sus
guardas de presentación; no cambia el payload, la petición, el dataset ni los
contratos de negocio. Las secciones anteriores se conservan como historia y
solo quedan supersedidas cuando describen una forma visual distinta de estos
controles.

- El control **Detalle** usa ahora el patrón visual común de filtros:
  `filter-group` con la etiqueta asociada al selector. Conserva el mismo
  evento `change` y exactamente las opciones **Con resultados comerciales**
  (`with_results`, predeterminada) y **Todas las campañas** (`all`), y sigue
  manteniendo el botón **Filtro** para abrir el selector de columnas. En móvil
  (hasta `650px`) el control ocupa el ancho disponible y el selector pasa a
  ocupar toda la fila; en escritorio mantiene un ancho mínimo de `13rem`.
- El título del panel de detalle queda separado `20px` de la tabla. La tabla
  usa `border-collapse: separate` y `border-spacing: 0`, sin alterar columnas,
  filas, ordenación, valores ni el desplazamiento horizontal de la tabla.
- En la comparación de plataformas, el logo de Google Ads se renderiza con
  altura de `60px`. El fallback que oculta la imagen y muestra su etiqueta
  textual si falla la carga se mantiene. Meta Ads y ChatGPT conservan su
  tratamiento de `34px` y sus recursos/etiquetas actuales; no cambia la
  presencia o el estado pendiente de ChatGPT.
- El selector de columnas solo genera opciones que pertenecen a la vista
  actual y están disponibles según el contexto y la respuesta cargada. Una
  columna seleccionada que queda temporalmente no disponible no se elimina de
  `visibleColumns`: deja de aparecer en el selector y vuelve a aparecer
  seleccionada cuando recupera disponibilidad. Un evento manipulado que intente
  activar una columna no permitida se rechaza, se desmarca y no modifica la
  selección efectiva. Las etiquetas de las seis conversiones usan el carácter
  Unicode `→`: **Interés → oportunidad**, **Oportunidad → reserva**,
  **Reserva → venta**, **Interés → venta**, **Interés → compra** y
  **Oportunidad → compra**.
- El selector de rankings expone exactamente estas 13 definiciones, en este
  orden:

  ```text
  top_spend, top_impressions, top_leads_salesforce, top_opportunities,
  top_reservations, top_sales, top_purchases, best_ctr, best_cpc,
  best_cost_per_lead, best_cost_per_opportunity, high_spend_low_conversion,
  review_tracking
  ```

  Mantiene como predeterminadas las primeras nueve (`top_spend` a `best_cpc`)
  en el orden existente y deja como adicionales opt-in
  `best_cost_per_lead`, `best_cost_per_opportunity`,
  `high_spend_low_conversion` y `review_tracking`. Las 17 claves que no se
  exponen son `top_sale_amount`, `best_roas`, `worst_ctr`, `worst_cpc`,
  `best_lead_to_opportunity`, `worst_lead_to_opportunity`,
  `best_cost_per_sale`, `best_cost_per_purchase`, `best_cost_per_result`,
  `best_lead_to_purchase`, `worst_cost_per_sale`, `many_leads_few_sales`,
  `many_leads_few_purchases`, `review_campaigns`, `boost`, `review` y `stop`.
  La guardia de cambio rechaza también la activación manipulada de cualquiera
  de esas claves. Las restricciones ya existentes por contexto y disponibilidad
  siguen aplicándose al render y las fichas sin filas válidas se ocultan; no se
  cambia ninguna definición, fórmula, ordenación ni universo de ranking.

La evidencia de presentación es `resources/js/reports/campaigns-dashboard.js`,
`resources/css/reports/leads-dashboard.css` y
`tests/js/campaign-presentation.test.mjs`, que cubre el patrón del filtro, el
fallback de logos, el catálogo de 13 rankings, la selección/restauración de
columnas y el rechazo de eventos manipulados. Los artefactos generados de esta
revisión dejan `public/build/manifest.json` apuntando a
`assets/app-_yTmnPyL.css`, `assets/leads-dashboard-DuuN-UNK.css` y
`assets/campaigns-dashboard-CZ4ff3fA.js`; los hashes `app-BLouh41I.css`,
`leads-dashboard-BTnaqA1L.css` y `campaigns-dashboard-BXjVG1r7.js` descritos en
la alineación anterior pertenecen al build previo y se conservan como historia.
Aunque la hoja `leads-dashboard.css` es compartida por otros informes, las
reglas de esta revisión están acotadas a `.campaigns-report`; no se identifica
un cambio efectivo en Intereses, Llamadas, Comisiones, Stock o Reservas/Ventas.

No se modifican fuente externa ni campo API, sincronizadores, tablas o columnas
locales, normalizadores, configuración de negocio, fecha pivote, universo,
filtros de backend, exclusiones, identidad, deduplicación, fórmulas, umbrales,
nulos, redondeos, auditorías o exportaciones. El filtro **Detalle** y los
selectores de columnas/rankings actúan sobre la presentación y las filas ya
cargadas. Por tanto, el contrato de PR es:

```text
Docs-Impact: updated
Docs-Matrix-Impact: unchanged
Docs-Matrix-Reason: El cambio ajusta exclusivamente la presentación UX/UI de Campañas y sus guardas de selección; no cambia origen, cálculo, universo, filtros de backend, fórmulas ni contratos KPI o de auditoría.
Docs-Matrix-Evidence: ["resources/js/reports/campaigns-dashboard.js", "resources/css/reports/leads-dashboard.css"]
```

No requiere migraciones, backfills, variables de entorno, sincronizaciones,
consultas a Salesforce/bases de datos ni acciones sobre producción.

## Corrección de compatibilidad de `current_month` y fuente operativa (2026-12-03)

Esta corrección afecta únicamente al contrato de presentación y disponibilidad
inicial del informe de Campañas. No cambia fuentes externas, sincronizadores,
tablas, columnas, normalizadores, fecha pivote, universo, deduplicación,
fórmulas, umbrales, nulos, redondeos, exportaciones ni auditorías.

- Una visita sin `period`, fechas ni `source`, y **Limpiar filtros**, conservan
  siempre `current_month` como periodo: el primer y último día del mes natural
  actual en `Europe/Madrid`. El controlador solo expone
  `campaignOperationalDefaultMonth` para un mes de Campañas habilitado cuyo
  `active_run_id` apunta a una ejecución `completed`, priorizando el mes actual
  y después el más reciente.
- El cliente selecciona automáticamente `operational` únicamente cuando el
  usuario está autorizado, el rango mensual actual está en la allowlist y el
  mes natural seleccionado coincide exactamente con
  `campaignOperationalDefaultMonth`. Si el controlador solo encuentra una
  ejecución completada de un mes anterior, la interfaz no cambia de periodo:
  mantiene el mes natural actual y `official`. La allowlist por sí sola no
  acredita disponibilidad.
- Los deep links explícitos se respetan una vez: `period` o fechas fijan el
  periodo indicado y evitan la selección operativa implícita; `source=operational`
  conserva el origen solicitado solo si el rango mensual está permitido por la
  selección local y después supera la revalidación del servidor. La query se
  consume de la URL tras inicializar el estado.
- Un cambio manual de `campaignDataSource` se marca como explícito y recarga el
  informe. La selección manual no se sustituye por el helper de default mientras
  el usuario siga autorizado y el mes/rango siga siendo elegible; al salir de
  ese ámbito el control se oculta y vuelve a `official`. El reset recalcula la
  misma regla para el mes natural actual y limpia el estado de campaña asociado
  al origen operativo.

La evidencia sintética es `tests/js/campaign-presentation.test.mjs`: los casos
`the current natural month keeps an authorized operational default available`,
`an enabled current month without a completed operational default stays official`,
`manual source changes are explicit and cannot survive an unavailable month` y
`reset filters restores the current natural month and clears campaign state`.
No se consultaron Salesforce ni bases de datos productivas.

## Alineación de artefactos compilados (2026-12-03)

La reconstrucción y limpieza de `public/build` alinea los hashes del
`manifest.json` con las fuentes vigentes; no añade una fuente de datos ni un
contrato KPI. El entry de Campañas pasa a
`assets/campaigns-dashboard-BXjVG1r7.js` y el CSS compartido pasa a
`assets/leads-dashboard-BTnaqA1L.css`. El delta efectivo de ese CSS se limita a
selectores de `.campaigns-report` y `.campaign-filter-actions`, y el bundle JS
recoge el comportamiento de periodo y estado ya descrito arriba. Los artefactos
históricos duplicados de `public/build/assets` se eliminan por limpieza del
conjunto versionado, no como una eliminación de una pestaña o de un KPI.

`leads-dashboard.css` también se carga en Intereses, Llamadas, Comisiones y
Stock; la comparación de reglas no muestra cambios efectivos fuera de
Campañas. Reservas/Ventas usa su hoja específica. Las seis superficies sí
comparten `x-reports.app-shell` y, por tanto, el parcial de fuentes: ahora
resuelve `fonts-manifest.json` y solo emite el CSS de fuentes si la referencia
validada existe. Esto afecta a la entrega tipográfica, no al origen, universo,
filtros, fórmula, nulos, redondeos, auditoría o exportación de ningún informe.
La evidencia es `resources/views/components/reports/app-shell.blade.php`,
`resources/views/partials/font-assets.blade.php`,
`tests/Feature/FontAssetsTest.php` y
`tests/js/compiled-assets.test.mjs`.

## Contrato vigente de habilitación mensual reutilizable (2026-12-01)

La habilitación operativa de Campañas se resuelve por mes mediante el contrato
canónico `CAMPAIGN_OPERATIONAL_ENABLED_MONTHS`, una allowlist separada por comas
con valores `YYYY-MM`. El resolutor común acepta meses desde `2026-10`; la
entrada en la allowlist solo admite el mes para la selección y la petición, no
prueba que exista disponibilidad ni evidencia local. No se afirma aquí que
diciembre de 2026 tenga un run activo, una proyección válida o cobertura
económica: si el mes está configurado pero no tiene evidencia completada y
vigente, la lectura queda bloqueada o muestra el fallback documentado, nunca un
cero inventado.

Los aliases son únicamente históricos: `october_2026` → `2026-10` y
`november_2026` → `2026-11`. Los flags
`CAMPAIGN_OPERATIONAL_OCTOBER_2026_ENABLED` y
`CAMPAIGN_OPERATIONAL_NOVEMBER_2026_ENABLED` se conservan para esa
compatibilidad; no se reconoce ninguna variable mensual específica de
diciembre. Los meses nuevos deben aparecer como `YYYY-MM` y los flags de
Intereses no habilitan Campañas.

La preparación y la disponibilidad son estados distintos. El builder y la CLI
pueden dejar un run en `prepared`, pero solo una activación administrativa,
tras revisión, lo convierte en `completed` y mueve el puntero mensual
`active_run_id`. La activación y la lectura vuelven a comprobar la identidad
del run/proyección de Interests, el contrato UTM, la evidencia y cutoff
económicos, el fingerprint de relaciones y los cutoffs de Opportunity. Un
cambio concurrente o una huella distinta invalida la lectura y conserva el
puntero anterior; una preparación no activa no se sirve por HTTP.

Las operaciones administrativas usan el mes canónico. El comando
`campaigns:build-operational-attribution <YYYY-MM> --confirm` prepara el run y
`campaigns:activate-operational-attribution <YYYY-MM> <run_id> --confirm` lo
activa después de las revalidaciones. El primer comando no mueve el puntero y
el segundo no puede publicar un candidato preparado si las fuentes ya no
coinciden.

En la interfaz, el selector construye meses canónicos habilitados y mantiene
los dos aliases históricos para URLs anteriores. La fuente operativa continúa
siendo un control interno: `/informes/campanas` y sus respuestas de resumen,
detalle, rankings y comparativa revalidan en servidor `canViewCampaigns`, el
mes completo y el run activo. El CSV de campañas usa el mismo run. La auditoría
de atribución operativa solo expone agregados y añade un gate: sus respuestas
JSON y CSV con `source=operational` quedan reservadas a Administración o
Dirección, aunque un rol funcional pueda leer el dashboard. La auditoría KPI
individual y su CSV siguen cerrados para esta fuente. Las respuestas
provisionales son privadas y no cacheables. La atribución oficial, sus fórmulas
y sus KPI no cambian.

El diff funcional no añade migraciones, datos productivos ni sincronizaciones
ejecutadas. La inclusión de `2026-12` en la allowlist, por sí sola, no es
evidencia de que el mes pueda publicarse.

## Historial de la habilitación inicial: octubre y noviembre de 2026

Esta sección conserva el contrato de la primera implementación. La limitación de
lectura a Administración/Dirección y la recuperación implícita descritas aquí
quedan supersedidas por la entrada vigente de fallback, lectura funcional y
orquestación diaria anterior; se conservan como historia para explicar el
cambio. El informe original admite una **lectura explícita o inicial** de origen comercial
«Operativo provisional» para administradores y Dirección, condicionada al mes
presente en `CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` o a los flags heredados
`CAMPAIGN_OPERATIONAL_OCTOBER_2026_ENABLED`/
`CAMPAIGN_OPERATIONAL_NOVEMBER_2026_ENABLED` (todos desactivados por defecto).
Los flags de Interests no habilitan Campañas. Para un usuario
autorizado, la vista sin periodo explícito prioriza el mes actual si existe una
atribución activa y completada; si no, usa el último mes habilitado válido. Esto
evita que «Últimos 30 días» cruce un cierre económico. Una selección explícita
de URL conserva periodo y origen. El parámetro `source=operational` no cambia
`CampaignPublicationReadiness`. Dirección recibe los mismos KPI comerciales
confirmados que Administración, pero no recibe identificadores de runs,
cutoffs, cobertura o incidencias técnicas. Sin run provisional activo, ante
versión obsoleta o ante fallo de integridad la selección implícita vuelve al
dataset oficial con un aviso conciso; una petición explícita puede devolver el
fallback de plataforma descrito abajo. No se convierte la ausencia comercial
en cero.

### Presentación y disponibilidad de la atribución operativa

El origen no se presenta como un selector visible en el Blade actual:
`campaignDataSource` es un control interno oculto y la elección se materializa
por `source=operational` en la URL. Solo Administración o Dirección pueden
activar esa lectura, siempre que el mes esté habilitado y el rango empiece el
día 1 y termine dentro del mismo mes. Los alias de octubre/noviembre conservan
sus flags históricos; los demás meses dependen de la lista configurada.
Una URL con `period=october_2026` o `period=november_2026` conserva la selección
mensual; las fechas personalizadas válidas se reflejan en la URL. Fuera del mes
admitido la fuente vuelve a `official`. El servidor vuelve a comprobar permisos,
período y vigencia del run; el control interno no autoriza por sí solo una
lectura provisional. La respuesta vigente del summary, no el período por sí
solo, determina las capacidades de la pantalla. Una respuesta anterior de red
no puede sustituir la más reciente.

Si la vista se abre sin `period`, fechas ni `source`, el controlador busca un
mes habilitado con run activo `completed`: prioriza el mes actual de
`Europe/Madrid` y, si no existe, el más reciente. La interfaz mantiene siempre
`current_month` como periodo inicial; solo elige `operational` si el mes natural
seleccionado coincide con el mes completado que el controlador expone. Si el
controlador solo expone un mes anterior, el periodo no salta a ese mes y la
fuente queda en `official`. Ante un bloqueo de la lectura operativa, la
recuperación automática a `official` solo se aplica cuando la selección
operativa era implícita; con `source=operational` explícito el servicio devuelve
el payload de fallback de métricas de plataforma y un aviso público, sin
presentarlo como atribución comercial certificada.

Con `availability.mode=operational_provisional`, las columnas, el filtro de tipo
y la tarjeta **Intereses generados** se habilitan solo si
`interest_dependent` y `attribution` están `available`. El número usa el
`leads_salesforce` atribuido a campañas del run activo y se marca como
operativo provisional, no certificado. No equivale a leads nativos de
Meta/Google ni al total mensual de Interests. Las columnas y filtros de
Opportunity, reservas, ventas, compras, importes y ratios dependientes se
habilitan solo si `opportunity_dependent` también está `available`. Así,
octubre puede mostrar Intereses con Opportunity bloqueada; noviembre puede
mostrar ambas familias cuando su respuesta acredita cobertura completa. Si
falta atribución o la fuente oficial carece de generación certificada, la
tarjeta de Intereses muestra `—` con motivo, no cero, y las columnas
dependientes permanecen cerradas. La fuente oficial completa conserva sus
contratos originales; no cambia `CampaignPublicationReadiness` ni se abren
auditorías individuales de la fuente operativa.

El payload oficial anterior no incluye siempre `availability.mode`: la UI
reconoce su contrato completo mediante `period_mode=interest_pivot` (o
`availability.mode=official_complete` cuando se declara expresamente). Una
respuesta sin ninguno de esos contratos o con error definitivo mantiene
cerradas las capacidades comerciales hasta recibir una respuesta
completa válida; al fallar se retiran además el aviso operativo y los datos
anteriores sin borrar las preferencias de columnas. Un `null` de resultados,
ventas, compras o costes mensuales permanece ausente en los gráficos y en la
comparativa, aunque otra métrica de la misma fila sea un cero acreditado.

En la comparativa visual aparecen Google Ads y Meta Ads únicamente cuando
existen en la respuesta, seguidos de una tarjeta ChatGPT **pendiente de
integración** con todos sus valores en `—`. Los tres encabezados usan los
logotipos aportados para Google Ads, Meta Ads y ChatGPT, servidos como recursos
locales con texto alternativo y fallback textual; ChatGPT no participa
en sincronización, atribución, filtros, exportaciones, rankings ni totales.
El detalle de campañas usa solo el desplazamiento horizontal natural de su
tabla, conserva la posición al cambiar columnas y precede a Rankings. Ya no
muestra el contador ni el desglose agregado de filas excluidas; los criterios
de `advertisingDetailRows()`, sus metadatos y las auditorías permanecen.
Esta mejora es de presentación y disponibilidad; no modifica fórmulas,
fuentes económicas, cierres, snapshots, JSON ni CSV.

`campaigns:build-operational-attribution <YYYY-MM> --confirm` usa
`OperationalInterestSourceReader::open(year, month, true)`: fija mes, run,
`projection_key`, contrato UTM v2, cutoff, observación, cobertura e incidencias.
Procesa como máximo 500 Interests activos por lote; la desencriptación de
`original_source` y los seis UTM ocurre solo en la preparación administrativa.
Exige al menos `utm_campaign`, `utm_id` o `utm_content` válido para crear una
fila atribuible. No convierte un run v1 con UTM desconocido en un run v2.
El matcher del builder oficial conserva prioridad ID de anuncio, conjunto,
grupo y campaña, seguida de nombre exacto/flexible; clasifica exclusiones,
ambigüedad y campañas Salesforce sin inversión mediante las mismas reglas.
Solo se admite un cruce con una plataforma que tenga cobertura económica y
campaña observable en el período. Los no atribuidos no se cuentan como
campañas pagadas.

Octubre cerrado toma exclusivamente `economic_rows` de la versión vigente de
`campaign_investment_closure_snapshots` y exige un snapshot válido; no abre el
cierre, no prorratea, no reconsulta datos diarios para inversión y no escribe
atribuciones publicadas. El matching por identificador de anuncio/conjunto
solo puede acreditarse si el snapshot cerrado conserva dichos identificadores;
si no, se aplican los niveles de matching disponibles, sin inventarlos.
La huella económica del mes cerrado fija versión, cutoff, reglas y contenido
del snapshot vigente: una sincronización publicitaria posterior no invalida
por sí sola octubre, pero un cambio de contenido del snapshot, aun sin variar
el número de filas, sí invalida la atribución operativa.
Noviembre abierto usa la cobertura de runs Meta y Google verificada por separado
hasta el fin efectivo derivado del cutoff Interest, sujeto a la cobertura
económica de cada plataforma; los datos posteriores no
amplían el cutoff del informe. Una plataforma bloqueada no acredita sus
campañas comerciales aunque la otra sí esté disponible.

La atribución se prepara en `campaign_operational_runs` y
`campaign_operational_attributions` con estado `prepared`, sin mover
`campaign_operational_months.active_run_id`. Un comando administrativo
separado activa un run revisado y revalida fuentes bajo transacción antes de
mover el puntero. Un fallo de preparación o activación conserva la última
versión activa, aunque su lectura falla de forma segura si sus fuentes
quedaron obsoletas.
Las filas conservan claves HMAC de Interest y Opportunity, campaña resuelta,
categorías y banderas funcionales, sin payload ni UTM crudos. Un run nuevo de
Interests, una versión económica diferente o un snapshot Opportunity/directo
posterior invalida la lectura del run anterior; la última versión materializada
se conserva, pero no se muestra si ya no corresponde a las fuentes activas.
La solicitud HTTP consulta tablas locales versionadas y agregados económicos;
no descifra UTM ni ejecuta Salesforce. Respuesta HTML/JSON/CSV provisional:
`no-store, private`.

Opportunity solo habilita KPI cuando el último run de Opportunity está
completado y el último snapshot directo también está completado, fue
terminado después de aquel, conserva una huella válida de referencias y
su cutoff es al menos el de Opportunity; ambos cutoffs deben ser no anteriores
a la observación Interest. Además,
cada referencia relevante del mes coincide de forma unívoca con
`Interes__c.IN_VEN_Oportunidad__c` y
`Opportunity.HRM_Interes_Origen__c`. Una relación directa/inversa
contradictoria, ausente o duplicada impide declarar cobertura comercial
completa; Opportunities, reservas, ventas, compras, importes y ratios
dependientes son entonces `null`, no cero. Las banderas de reserva/venta y el
importe se calculan con `CampaignAttributionBuilderService::opportunityFlags()`
y `CampaignSaleAmountResolver`, sin cambiar las fórmulas oficiales. No se usa
fallback débil por cuenta para dar por completa esta proyección provisional.

Los filtros visibles de plataforma, campaña, contexto, tipo, estado y búsqueda
se aplican a la atribución del mismo run; los filtros de Opportunity solo se
admiten cuando su cobertura es completa. Una petición que exige dimensiones
no persistidas en la proyección provisional responde 422 en vez de aplicar el
filtro silenciosamente. Tarjetas, desglose, rankings y CSV de campañas usan
el mismo run fijado. La auditoría de atribución y su CSV provisional devuelven
únicamente agregados administrativos por campaña, sin IDs individuales;
la auditoría KPI individual y su CSV siguen cerrados para esta fuente. Leads
nativos de Meta/Google son distintos de
Interests de Salesforce y no se suman entre sí. Las series temporales de
atribución provisional y una auditoría individual siguen pendientes;
los gráficos económicos conservan su contrato de plataforma.

La **Comparativa por plataforma** de la fuente operativa se agrega a partir de
las mismas filas de campaña, filtros y contexto que los KPI provisionales. Por
tanto, Google Ads y Meta muestran sus Interests atribuidos y, solo con
`opportunity_dependent.status=available`, Opportunities, reservas, ventas, compras,
importes y ratios correspondientes. Si Opportunity no tiene cobertura, esas
métricas permanecen `null` (no cero), aun cuando el Interest atribuido sí se
pueda mostrar. La agregación reutiliza las filas en memoria sin consultas SQL
ni Salesforce adicionales y no vuelve a aplicar
matching por nombre y no incorpora ChatGPT: esa tarjeta sigue «Pendiente de
integración» sin participar en sumas ni ratios.

La activación requiere la migración aditiva, preparación, revisión y comando
administrativo supervisado por separado; véase
[operación y reversión](operaciones-produccion.md). La
cobertura productiva de octubre aún no se da por realizada mediante esta PR.
CI sintético no acredita los UTM, cierres, relaciones ni cutoffs reales.

## Dependencia de la nueva fuente operativa mensual de Interests

**Estado anterior a esta integración:** la fuente `salesforce_interest_operational_*` conservaba en noviembre observaciones
actuales de `Interes__c` con fuente, medio, canal y algunas referencias, pero solo
alimentaba el dashboard provisional de Interests. Los UTM participan en la huella
de cambio de `mapRecord()` y no se almacenaban como columnas operativas antes de
UTM v2. El builder de atribución oficial y
`CampaignPublicationReadiness` mantienen su fuente Interest publicada y las
comprobaciones propias de Opportunity, plataformas y cobertura. La vía
provisional descrita arriba es separada y no modifica ese contrato oficial.

## Nota técnica — materialización F2 mensual provisional

El journal F2 mensual conserva campos de atribución ya existentes del Interest
(fuente, medio, canal, delegación y UTM), junto con identidad y relaciones
comerciales, para una futura lectura mensual controlada. No alimenta atribución,
readiness, detalle, rankings, auditorías ni CSV de Campañas: el informe mantiene
la generación Interest publicada como fuente. Diferencias, ausencias o soft
deletes observados bloquean la verificación del journal y no habilitan KPI,
publicación ni certificación histórica.

Sus revisiones limitan `CreatedDate` por cutoff UTC, sin limitar
`SystemModstamp` ni congelar el contenido actual. No son evidencia histórica
`as-of`, no cambian los journals fijos de octubre ni la generación publicada,
atribución, readiness, snapshots, KPI, filtros o CSV de Campañas.
El lector administrativo provisional de octubre se limita a cobertura y
delegación de Interests; no habilita atribución, readiness, snapshots, rankings,
KPI ni CSV de Campañas.

El lector administrativo mensual de noviembre conserva esta separación: su
validación F2/F2M/F5 y proyección local no alimentan plataforma, CRM, atribución,
readiness, KPI, rankings, auditoría ni CSV de Campañas. No acredita cobertura
de noviembre ni sustituye una generación Interest publicada.
El requisito de snapshot validado es local a esa pantalla y no invalida ni
actualiza generación, readiness o snapshots publicados de Campañas.
El refresco opcional F2/F2M/F5 del mes abierto sólo mantiene esos journals
aislados tras autorización de lectura; deshabilitado por defecto, no altera
atribución, readiness, cobertura, KPI, auditoría ni CSV de Campañas.

Si la primera verificación F2 detecta hasta 100 diferencias de contenido sin
ausencias, una revisión aún en curso puede releer selectivamente esas IDs y
exige otra verificación completa. Si persiste cualquier discrepancia, la
revisión `completed` queda no verificada y conserva su evidencia; F2M/F5 no
pueden prepararse sobre ella. Sólo un cutoff posterior permite otra revisión
aislada. Esto no cambia la fuente Interest publicada ni habilita atribución,
readiness, snapshots o KPI de Campañas.

La etapa administrativa de consolidación por meses sólo referencia F2M/F5
verificados y falla ante colisiones de identidad o manifiestos cambiados.
No construye ni publica la generación global, no acredita hard deletes ni
cobertura histórica, y no alimenta atribución, readiness, snapshots, KPI,
rankings, auditoría o CSV de Campañas.
La proyección categórica versionada de octubre sólo sirve el dashboard de
Interests; sus filtros no alimentan atribución, KPI, readiness, ranking, CSV ni
certificación de Campañas, que mantienen sus fuentes y contratos publicados.

## Disponibilidad con Interests no certificado

Si el lector de la generación certificada de Interests devuelve
`InterestDatasetUnavailable`, summary, campañas y rankings pueden responder en
modo `platform_independent_only`. Este es un estado técnico de disponibilidad,
no un error público por sí mismo: si Meta/Google tienen evidencia económica
válida, la vista muestra los KPI y campañas nativos sin el aviso permanente de
recuperación. `availability`, los warnings del contrato JSON y el diagnóstico
administrativo se conservan. Solo una plataforma realmente bloqueada muestra
una indicación discreta de su causa; los errores de carga reales conservan el
tratamiento de error. El botón «Ver diagnóstico» sigue limitado al permiso
administrativo existente.

La evidencia económica se resuelve por tramos de días civiles de
`Europe/Madrid`. Un mes **cerrado completo** solo se lee desde la versión
vigente de `campaign_investment_closure_snapshots.economic_rows` enlazada a
`campaign_investment_closures.snapshot_version`. El snapshot debe ser JSON no
vacío y estructuralmente válido; solo acredita las plataformas con filas en él.
No se exige un run nuevo para esos importes, no se sustituyen por métricas
diarias y `meta_synced_at`/`google_synced_at` quedan nulos cuando la única
evidencia es histórica. El estado aditivo
`availability.platforms.{meta,google_ads}.evidence` distingue
`closure_snapshot`, `sync_run` y `mixed`; `closure_months` identifica los
meses cerrados usados. Un snapshot ausente, vacío o inválido bloquea el tramo,
nunca habilita una vuelta a datos vivos.

Los tramos abiertos exigen, por plataforma, el run de mayor ID que cubra todo
cada tramo y que esté `completed` con finalización. Se usa primero
`stats.range_start`/`range_end_exclusive`, que son días de proveedor y, cuando
aparecen, son autoritativos: si falta uno o es inválido, no se recurre a los
timestamps. Para runs históricos sin rango explícito, los límites solo se
aceptan si **una única** interpretación de los `DATETIME` (civil
`Europe/Madrid` o UTC heredado convertido a Madrid) forma ambos límites de
inicio de día; no se escoge la interpretación más amplia. La fecha de fin es
exclusiva. Así no se confunde el inicio civil de Madrid con su instante UTC ni
se presupone que todos los timestamps almacenados sean UTC; los cambios DST,
incluidos los tramos de octubre/noviembre, quedan cubiertos por la conversión
de zona. Un run incompleto, fallido, sin límites acreditables o que deja un
hueco bloquea exclusivamente esa plataforma, incluso si existen filas locales.

`period_end_at=1970-01-01` se conserva como incidencia histórica de calidad
del dato independiente de esta corrección: no se corrige ni se reinterpreta
como cobertura. Debe diagnosticarse en modo solo lectura antes de aplicar una
corrección aislada y autorizada.

Los rangos mixtos agregan snapshots de meses cerrados completos y métricas
diarias únicamente de sus tramos abiertos, sin solapar días ni sustituir
importes cerrados. Un rango que tome días parciales de un mes cerrado se
bloquea: el snapshot mensual no se prorratea. En ese caso el summary conserva
`ok=false` y expone `availability.period_advice.type=partial_closed_month` con
los meses cerrados afectados; no se sustituyen silenciosamente las fechas
solicitadas ni se convierten los KPI en cero. La interfaz muestra una guía
para ir al mes cerrado completo o al mes actual. Solo cuando la petición no
incluye `period`, `start_date` ni `end_date` y el preset implícito es
`last_30_days`, el primer bloqueo recupera automáticamente el preset
`current_month` una sola vez; una selección explícita del usuario conserva el
bloqueo y la guía. Los meses recibidos por la interfaz se validan como
`YYYY-MM-01` o `YYYY-MM`, se normalizan a `YYYY-MM` y los valores inválidos se
descartan antes de enlazar el selector mensual. Por ello el caso 18/10–17/11
mantiene el bloqueo y ofrece las dos acciones verificables, mientras que
01/11–17/11 puede mostrar sus métricas disponibles. Varios meses cerrados completos
pueden agregarse si cada snapshot vigente es válido. La cobertura de Meta y
Google se evalúa independientemente; no se inventan proveedores, campañas,
inversión, clics ni impresiones ausentes. La evidencia económica no certifica
Salesforce ni atribución.

La vista muestra inversión, impresiones, clics, CTR, CPC y leads propios de
plataforma cuando existan. Los leads y conversiones nativos de plataforma no
son Interests ni conversiones comerciales atribuidas. Interests,
Opportunities, reservas, ventas, importes, ratios dependientes y atribución
quedan bloqueados; sus valores no deben interpretarse como cero. Se deshabilitan
los filtros dependientes y se ocultan las opciones de auditoría de atribución;
si llegan en la petición se ignoran y se informa en un aviso;
la auditoría KPI y de atribución requieren generación certificada, y el CSV de
campañas conserva el camino ordinario y puede responder 503. La ausencia de
certificación no se presenta como aviso rojo permanente: queda expresada en el
metadato de disponibilidad y el diagnóstico autorizado.

### Enlace directo de octubre de 2026

`/informes/campanas?period=october_2026` es sólo un atajo de presentación: antes
de la primera carga convierte el parámetro en el preset existente
`month_2026_10`, con `start_date=2026-10-01` y `end_date=2026-10-31`. No
introduce un nuevo período para el backend; éste conserva el intervalo civil de
Madrid que ya procesa esas fechas, incluido el fin exclusivo de la evidencia
económica al iniciar el 1 de noviembre. Si el preset mensual no está disponible
en el selector, el parámetro no se aplica. Al escoger otro preset o editar las
fechas, la URL elimina `period=october_2026`.

El enlace no relaja el contrato de cobertura: Meta y Google sólo muestran sus
métricas nativas cuando la evidencia económica existente las acredita por
plataforma (cierre válido o run completo, según corresponda). Si Interests no
está certificado, el modo `platform_independent_only` conserva exactamente sus
límites. Los KPI CRM, resultados comerciales, atribución, auditorías y ROI
siguen bloqueados; no se consultan ni certifican fuentes nuevas, F2/F2M/F5
mensuales o la proyección provisional de Interests. La regresión JavaScript
cubre la selección y la retirada del parámetro con DOM sintético; no acredita
cobertura de octubre en proveedores, Salesforce ni producción.

Actualizado: 2026-11-18. URL: `/informes/campanas`.

## Iteración UX de rankings y filtros — 2026-11-19

La pestaña de Campañas mantiene el mismo dataset, periodo, filtros de servidor,
fuentes locales, atribución, auditoría y exportaciones. El cambio es de
presentación: la tabla de detalle permanece abierta y usa desplazamiento
interno; el control que antes decía «Columnas» se presenta como «Filtro» y
continúa gestionando la visibilidad de columnas. La columna **Estado actual**
deja de estar disponible en el selector y en la tabla de esta vista. El estado
histórico/operativo documentado en las secciones anteriores no se recalcula ni
se borra de persistencia; simplemente ya no se muestra aquí.

El cajón de **Filtros avanzados** se retira de la interfaz. No se modifican los
parámetros ni el filtrado que el servicio PHP admite: nombre, oportunidad,
reserva, venta y clasificación siguen siendo contratos de backend/exportación
cuando se reciben por las vías existentes, pero esta iteración no ofrece sus
controles avanzados en el DOM. El botón de limpieza general permanece.
Al pulsarlo, solo se limpian esos filtros aplicables: se conserva el período
que el usuario está consultando, junto con `source` y sus fechas compatibles.
En particular, un mes operativo válido no vuelve a `last_30_days` ni cruza
meses económicos cerrados; tampoco cambia el dataset, los KPI ni las
exportaciones.

La tabla de detalle incorpora además el filtro visual **Detalle**, con las
opciones **Con resultados comerciales** (predeterminada) y **Todas las
campañas**. La primera aplica en el navegador `commercialResultDetailRows()`
después de `advertisingDetailRows()` y conserva solo filas con un valor
numérico positivo confirmado en alguna métrica comercial (`leads_salesforce`,
`interests_salesforce`, `opportunities`, `reservations`, `sales` o
`purchases`); la segunda vuelve a mostrar todas las filas publicitarias
elegibles. La preferencia se guarda en `localStorage` bajo
`campaigns.detailFilter.v1`. Es una regla de presentación: no cambia la
petición PHP, el dataset en memoria, la exportación CSV ni la auditoría.

### Rankings visibles y formato

Todos los rankings son opcionales: no existe una clave obligatoria y el usuario
puede marcar o desmarcar cada ficha. Las selecciones, incluido el estado vacío,
se conservan en `localStorage`; si no hay una preferencia utilizable, la
interfaz vuelve a las definiciones con `visible: true`. La vista oculta las fichas cuya
fuente no aporta datos válidos, sin crear filas nulas. El detalle inicial ordena
primero las campañas con al menos un interés, oportunidad, reserva, venta o
compra atribuida y confirmada, pero mantiene todas las campañas consultables
mediante la vista general.

Los títulos de las fichas usan `h3`, son menores que el encabezado principal y
mantienen separación horizontal/vertical uniforme y comportamiento responsive.
Las columnas Cuenta, Fecha inicio y Última fecha con inversión comienzan ocultas
pero siguen disponibles individualmente desde el filtro de columnas. Limpiar
filtros permanece alineado a la derecha en escritorio, tablet y móvil.

Cada ranking toma como máximo cinco filas y excluye valores `null` cuando el
backend exige valor. `lead_to_opportunity` es la razón existente de
`opportunities / leads_salesforce`; en el contrato ROT-4, `leads_salesforce`
representa Interests, no una entidad Salesforce Lead. El servicio no convierte
ausencias en cero ni cambia el universo, deduplicación o fórmula económica.
Los porcentajes de la presentación usan agrupación española y dos decimales;
el valor JSON y la ordenación numérica no se alteran. Los demás rankings
existentes siguen sujetos a la configuración de visibilidad y a la
disponibilidad de sus métricas.

La regresión JavaScript cubre el formato, la exclusión visual de Estado actual,
la compatibilidad de identificadores legacy, la disponibilidad parcial y los
rankings/renderizadores reales. No acredita cobertura de proveedores,
Salesforce ni producción. Evidencia funcional: `CampaignDashboardDatasetService::platformOnlyRankings()`;
evidencia de presentación: `campaigns-dashboard.js`, la vista Blade y
`tests/js/campaign-presentation.test.mjs`. No se promueve ninguna ficha KPI a
auditada: la trazabilidad completa de fuentes y campos API continúa pendiente.

## Simplificación del contexto visible — 2026-12-01

Sobre los KPI, el selector `campaignType` es el único control visible de contexto
y conserva las opciones **Todos**, **Venta** y **Tasación**. Cuando se elige
**Venta**, `saleSubcategory` mantiene sus subcontextos de venta, incluidos
**Exposición**, **Branding** y **Otros**. Los botones visuales duplicados de
contexto se retiraron sin eliminar el modelo interno de `currentContext`, su
persistencia en `localStorage`, los filtros, rankings o la carga de datos.

El botón **Limpiar filtros** conserva su identificador y comportamiento, usa su
ancho natural y queda alineado a la derecha en los tres tamaños de interfaz.
El espaciado de las fichas de rankings se mantiene mediante el `gap` de su
rejilla; el cambio de margen de los paneles no altera el radio ni los márgenes
de las tarjetas restantes. **Ver diagnóstico** continúa sujeto al permiso
administrativo existente. Este ajuste no cambia el payload, el dataset, los KPI,
las exportaciones, los endpoints ni la auditoría.

## Lectura operativa para Dirección y fallback — 2026-11-26

Administración y Dirección pueden leer el dataset operativo habilitado. La
clasificación de campañas (`POST /informes/campanas/classifications`) continúa
siendo una mutación permitida a Administración y Dirección; Dirección conserva
la clasificación, aunque no recibe la evidencia técnica completa. Esto no cambia
activación, publicación, cierres ni snapshots. El
payload de Administración conserva `interest_run_id`, `attribution_run_id`,
cutoffs, cobertura e incidencias técnicas. Dirección recibe los KPI comerciales
confirmados del mismo run, pero solo la evidencia resumida (`month`,
`economic_state`, `provisional`) y un aviso público no técnico.

El periodo inicial y el fallback no cambian el universo ni las fórmulas. La
selección inicial se resuelve con `CampaignDashboardController::operationalDefaultMonth()`
y el estado local de `campaign_operational_months`/`campaign_operational_runs`;
la UI fija el periodo mensual y solicita el origen operativo solo para un mes
habilitado. Si la lectura implícita queda obsoleta o falla la integridad, el
cliente cambia a `official` y recarga con un aviso. Una URL que pidió
`source=operational` de forma explícita conserva la petición, pero el servicio
devuelve el fallback de plataforma y su advertencia, no una atribución parcial
presentada como certificada. No se ejecuta Salesforce ni una sincronización
desde la vista.

Los rankings y las columnas siguen siendo preferencias de presentación. No hay
rankings obligatorios; las fichas sin filas con valores válidos se ocultan y el
detalle general prioriza filas con alguna métrica comercial positiva confirmada
sin eliminar campañas que solo tengan inversión. La prueba
`CampaignOperationalAttributionTest::test_director_can_read_provisional_attribution_and_classify_without_technical_evidence`
contrasta lectura resumida y clasificación permitida de Dirección; las pruebas
de `CampaignDashboardTest` contrastan vista, permisos y exportación, mientras
`tests/js/campaign-presentation.test.mjs` contrasta el periodo inicial y la
selección/ocultamiento de rankings. Son pruebas sintéticas: no acreditan
cobertura productiva ni cifras reales.

## Contrato funcional ROT-4

La entidad CRM de adquisición es `Interes__c`, replicada localmente en
`salesforce_interests`. El informe solo incluye Interests activos del período
solicitado; usa `functional_created_at` persistido en UTC y convierte los
límites de negocio `Europe/Madrid` a UTC antes de consultar.

Google Ads y Meta Ads siguen aportando inversión, impresiones, clics y métricas
diarias. Opportunity continúa aportando reservas, ventas, compras e importes.
No se consulta Salesforce durante una petición HTTP ni durante el builder.

La réplica local de Opportunity materializa `Captador_de_cita__c` y el nombre de
su relación como `appointment_setter_id` y `appointment_setter_name` para
atribuciones futuras. No modifica KPIs, filtros, fórmulas ni cálculos de
Campañas.

La ruta administrativa del roster de Contact Center está restringida a
administradores y solo mantiene identidad/vigencia para el refresco local de
Users; no altera las fuentes, cálculos ni KPIs de Campañas.

### Fechas de campaña en la sincronización económica Google Ads v25

`GoogleAdsClient::searchDailyMetrics()` consulta `campaign.start_date_time` y
`campaign.end_date_time` junto a `segments.date` y las mismas métricas de
`googleAds:searchStream`. Google Ads devuelve esas fechas y horas en la zona
horaria de la cuenta cliente; el sincronizador valida el formato
`YYYY-MM-DD HH:MM:SS` y el día/hora real, y guarda solo la fecha civil en los
campos DATE contractuales `campaign_platform_daily_metrics.campaign_start_date`
y `campaign_end_date`. No convierte la zona horaria ni modifica la fecha diaria
`segments.date`. Un valor ausente o vacío queda `NULL`; un valor malformado
aborta el reemplazo transaccional de métricas de esa cuenta e intervalo.

La respuesta `searchStream` debe contener bloques estructuralmente válidos;
una respuesta HTTP 200 incompleta se rechaza con error genérico y conserva las
métricas anteriores. Una respuesta válida sin resultados sigue representando
cero filas para el intervalo consultado. `costMicros`, impresiones, clics y
conversiones mantienen su procesamiento anterior; tampoco cambian las
atribuciones, fórmulas, API, CSV, cierres ni snapshots. Las pruebas usan HTTP
simulado: la recuperación efectiva de la sincronización económica en cuentas
reales y la integridad de un intervalo productivo quedan pendientes de una
verificación operacional autorizada. No se autoriza por ello reprocesar meses
cerrados. La [referencia oficial de campos de Campaign v25](https://developers.google.com/google-ads/api/fields/v25/campaign)
documenta los campos y el formato horario del proveedor.

Los campos de adquisición proceden exclusivamente del Interest:

- `utm_campaign`, `utm_id`, `utm_source`, `utm_medium`, `utm_content` y
  `utm_term`;
- `source`, `original_source`, `medium` y `channel`;
- `status`, `type`, `origin_delegation` y owner actual;
- `sale_vehicle_salesforce_id` para Venta y
  `appraisal_vehicle_salesforce_id` para Tasación.

No existe fallback a Lead, Account o Contact para completar dimensiones del
Interest. Tampoco existe matching por nombre, email, teléfono o cualquier otra
PII.

## Persistencia y compatibilidad

Las tablas `campaign_attributions` y `campaign_lead_attributions` mantienen sus
nombres históricos, pero las nuevas filas ROT-4 usan columnas Interest
explícitas: identidad, fecha funcional, status, tipo, procedencia, owner,
lifecycle, run/cutoff F2 y estado de relación Opportunity. Las columnas Lead
legacy permanecen `NULL`; nunca almacenan un Interest ID disfrazado de Lead.

`leads_salesforce`, `lead_type`, `lead_status` y otras claves técnicas heredadas
se conservan temporalmente como aliases de compatibilidad. Su semántica ROT-4
es Interest. Las superficies visibles y los CSV muestran Interés/Intereses.

`campaign_salesforce_leads`, `CampaignLeadSyncService` y el comando
`salesforce:sync-campaign-leads` se conservan únicamente como infraestructura
legacy/de rollback. Ya no participan en el pipeline funcional ni están
programados.

## Matching de campañas

Se preservan los métodos auditables:

- `ad_id_match`;
- `adset_or_adgroup_id_match`;
- `campaign_id_match`;
- `campaign_name_exact_match`;
- `campaign_name_flexible_match`;
- `salesforce_only`;
- exclusión y ambigüedad.

La traza registra el campo Interest real ganador, su valor, candidatos, método,
confianza y versión de reglas. La admisión exige al menos una evidencia válida
en `utm_campaign`, `utm_id` o `utm_content`. `source`, `original_source`,
`medium` y `channel` permanecen como contexto auditable, pero no crean por sí
solos una campaña ni una pseudo-campaña `salesforce_origin`.

La precedencia de matching es `ad_id`, `adset_id`/`ad_group_id` y
`campaign_id`, en ese orden; si los identificadores son contradictorios o
ambiguos, la fila no obtiene un ganador por nombre. Agotados esos candidatos,
se permite nombre exacto normalizado y después nombre flexible, siempre con un
único candidato. Esta precedencia también gobierna la excepción de
`hrrenting`/`ren2click`: la identidad publicitaria verificada debe proceder del
matching, y nunca se fabrica a partir del texto del nombre.

Meta Instant Forms solo se identifica cuando el nombre de campaña aporta la
evidencia explícita `instantforms`/Formulario Directo Meta. La antigua
inferencia Lead `Portal_Text__c = Meta` + Facebook no tiene equivalente
Interest demostrado y no se reproduce mediante una heurística nueva.

## Interest ↔ Opportunity y first touch

La relación CRM exacta reutiliza `OpportunityInterestAttributionService`. Solo
`both_match` autoriza la asociación exacta. `direct_only`, `inverse_only`,
`contradiction`, `inverse_shared`, `unresolved` y `no_reference` nunca eligen
un Interest por sí solos.

Cuando no existe relación exacta, el first touch histórico por Account se
mantiene separado:

1. compara únicamente `Interest.account_salesforce_id` con
   `Opportunity.account_id`;
2. aplica la precedencia de calidad de campaña existente;
3. ordena por `functional_created_at`;
4. deja ambiguos los candidatos incompatibles de igual precedencia;
5. persiste un método `account_first_touch`/equivalente y confianza inferior a
   la relación exacta, conservando por separado el estado CRM original.

Esta heurística no se presenta como relación CRM bidireccional y no utiliza PII.
`contradiction` e `inverse_shared` no pueden seleccionar un ganador mediante
first touch; quedan visibles como evidencia CRM conflictiva.

## Estado, tipo, owner y lifecycle

- Estado visible: `SalesforceInterest.status`.
- Tipo visible: `SalesforceInterest.type`, normalizado mediante el contrato
  compartido de informes Interest.
- Comercial: owner actual del Interest en el último F2
  (`current_interest_owner_at_last_sync`), no owner histórico.
- Procedencia: `origin_delegation`, sin fallback Lead.
- Lifecycle: Interests eliminados quedan fuera del KPI activo.

`Tipo de campaña` y `Tipo del Interest` son filtros distintos. La clasificación
de campaña no reescribe el tipo CRM.

## Snapshot, caché y fallo seguro

El builder captura el último run F2 de `salesforce_interests/salesforce`, exige
`completed` y cutoff, y lo revalida antes de publicar. También captura y valida
el contexto Opportunity↔Interest directo/inverso. Si cualquiera cambia durante
la construcción, la transacción se revierte y no se mezcla evidencia.

La caché incluye IDs, estados, cutoffs, disponibilidad y razón del contexto de
atribución. Una misma fila que pasa `running → completed` produce una identidad
de caché distinta.

El procesamiento usa cursor PK y lotes; los lookups Opportunity e Interest son
bulk, sin N+1 ni funciones SQL sobre IDs Salesforce indexados.

## Métricas y auditoría

Interests, Opportunities y resultados se deduplican como entidades distintas.
Salesforce-only conserva trazabilidad sin presentar costes inexistentes como
cero. Las auditorías JSON/CSV publican identidad Interest, fecha funcional,
status, tipo, source/medium/UTM, campaña, método, confianza, candidatos,
Opportunity, relación, owner actual, lifecycle y F2; no incluyen PII.

Endpoints:

- JSON KPI: `/informes/campanas/data/kpi-audit`;
- CSV KPI: `/informes/campanas/export/kpi-audit.csv`;
- CSV campañas: `/informes/campanas/export/campaigns.csv`;
- CSV atribuciones: `/informes/campanas/export/attributions.csv`.

## Operación

El scheduler usa `Europe/Madrid`:

- Meta: 01:30;
- Google: 01:45;
- Opportunity legacy: 07:10;
- snapshot directo Opportunity→Interest: 07:35;
- F2/F5 canónicos: cadencia horaria en minuto `:05`, incluido 08:05;
- atribución Campañas: 08:30;
- snapshot del informe: 09:00.

No cambia la cadencia ordinaria de las fuentes ni de la atribución/refresco.
`campaigns-reconcile-publication` comprueba cada hora de 09:20 a 23:20
(`Europe/Madrid`) qué dependencia impide publicar. En cada pasada puede iniciar
**una sola** tarea pendiente, por orden de fuentes Meta, Google, F2 y
Opportunities, snapshot directo Opportunity→Interest, atribución y refresco.
La tarea hija se reserva mediante `OperationalTaskService` con su clave y
bloqueo persistente existentes; no se crea otro canal de escritura ni se
ejecutan varios proveedores en una pasada. Cuenta los intentos no omitidos
con origen `scheduler` desde el comienzo del día civil de Madrid y permite
como máximo **tres por tarea y día**, incluidas las ejecuciones ordinarias del
catálogo. Las ejecuciones manuales autorizadas no entran en ese contador. Una
reserva ocupada, un límite agotado o una dependencia sin tramo abierto
recuperable se omiten; un fallo deja pendiente la siguiente pasada. El ciclo
acaba a las 23:20 y puede no completar toda la cadena ese día.

### Protección de escritura y evidencia de actualización (iteración 2026-10-27)

Los comandos económicos programados conservan su ventana solicitada de 120
días, pero `CampaignOpenInvestmentWindow::start()` consulta
`campaign_investment_closures` en la conexión de escritura y acota el comienzo
al primer día posterior al **último mes cerrado anterior al fin del rango**.
La regla también rige las invocaciones manuales de Meta, Google y del builder
de atribuciones. Un rango totalmente cerrado no consulta al proveedor ni
reemplaza métricas: deja un `report_sync_runs` con estado `skipped` y motivo
`closed_period`. El builder en modo escritura lo rechaza, mientras
`--dry-run` permite leer y comparar históricos sin publicar cambios. Cerrar o
reabrir un mes y escribir métricas/atribuciones comparten un bloqueo asesor
MariaDB/MySQL y el comienzo se revalida dentro de la transacción antes de
reemplazar filas. La ventana efectiva se informa en la salida CLI y, para
sincronizaciones iniciadas, en `report_sync_runs.stats`. Este límite protege
las escrituras ordinarias de métricas y atribución; no sustituye la revisión
económica previa a un cierre ni reescribe snapshots existentes.

Si hay cierres no consecutivos, una solicitud ordinaria que alcance un mes
cerrado posterior comienza **después del último cierre**; no cruza hacia un
mes anterior reabierto. Ese mes reabierto solo puede procesarse mediante un
rango aislado que termine antes del siguiente cierre, con autorización
económica expresa. Reabrir una fila no reconstruye datos automáticamente.

Meta valida la paginación de `insights` y rechaza una respuesta incompleta
antes del reemplazo; Google conserva la validación estructural de
`searchStream`. Ambos sincronizadores validan `metric_date`/`date_start` como
día real dentro de la ventana y sustituyen por cuenta en transacción. Un fallo
de proveedor o inventario queda advertido sin renovar la ejecución como
completa; una fecha inválida revierte la cuenta. Una respuesta vacía **válida**
mantiene la semántica anterior de intervalo sin filas, por lo que el operador
debe contrastar su alcance antes de recuperar octubre. No se han consultado
proveedores ni datos productivos para este cambio.

El aviso de Interest posterior a la atribución deja de depender solo de la
hora de ejecución F2: exige una modificación persistida posterior a la
atribución en `salesforce_interests`, bien de un Interest actualmente dentro
del período o de uno previamente atribuido a él que haya cambiado de fecha
funcional. Un run horario sin cambios materiales no genera el aviso ni oculta
un cambio anterior todavía pendiente. La caché del
dashboard versiona el último run F2 y el estado operacional de Meta/Google;
no debe reciclar una marca de actualización verificada después de un fallo.

`CampaignPublicationReadiness` reúne los últimos runs persistidos y completos
de Meta, Google, F2 Interests y Opportunities en `report_sync_runs`, más el
snapshot directo Opportunity–Interest completo. Una ejecución manual válida
cuenta igual que una programada; un intento posterior fallido no acredita la
fuente. Los runs Meta/Google deben cubrir el tramo económico abierto del
rango solicitado; el día corriente puede ser parcial y no se presume
cobertura futura. La atribución automática usa `--require-ready`: exige esas fuentes,
reconstruye solo si cambia la evidencia material o falta cobertura del rango,
y registra en `report_sync_runs` la identidad de los runs fuente y el rango
efectivo. Un F2 posterior sin cambios persistidos y una sync de Opportunities
con `material_changed=0` y sin bajas no obligan por sí solos a reconstruir;
el snapshot directo compara su huella de referencias, no solo su ID/fecha.
Un run sin estadísticas suficientes queda conservadoramente pendiente.

`reports:refresh-campaigns --store` solo publica si encuentra fuentes
completas, una atribución vigente que cubre el rango abierto solicitado y el
mismo linaje antes/después del cálculo. Persiste el snapshot y su run de
publicación en una transacción; la ejecución fallida no acredita un dataset
nuevo. Si la publicación del contexto predeterminado ya es vigente, el comando
omite un snapshot duplicado. Guarda en `campaign_report_snapshots.filters_hash`
una huella SHA-256 de los filtros normalizados por
`CampaignDashboardDatasetService::filters()`, excluyendo `start_date` y
`end_date`; las fechas se comprueban por cobertura separada. Este cambio no
altera los filtros aplicados, las cifras ni el contenido económico del JSON o
CSV. `dataset_cutoff_at` y la etiqueta «Datos actualizados» derivan del
último **snapshot publicado** con linaje de fuentes y atribución verificable,
no de la hora de renderizado ni de `MAX(synced_at)`. Si falta evidencia, el
campo es nulo, `dataset_freshness_reason` expone un motivo genérico y la UI
muestra «Actualización del informe no verificada». La fecha usa el mínimo de
los cutoffs fuente del linaje válido. El snapshot debe cubrir además el
período seleccionado; para un período totalmente cerrado esta marca de
actualidad operativa queda no verificada sin impedir consultar el histórico
cerrado. Los campos de diagnóstico individuales
pueden conservar fechas anteriores. Esto acredita la publicación local y sus
dependencias registradas; la integridad real de datos productivos y el cero
Google Venta requieren contraste operacional separado.

La consulta del dashboard solo acredita esa marca cuando los filtros
normalizados coinciden con la huella del snapshot y el período seleccionado
está cubierto por el snapshot **y** la atribución vigente. Un subperíodo con el
mismo contexto puede aprovechar la publicación; otro contexto o un rango fuera
de cobertura queda neutral. No se reutiliza una publicación general para
certificar una selección filtrada que no se publicó. Los snapshots antiguos con
otra huella no se reescriben: permanecen consultables pero no certifican la
marca nueva.

La retención transversal existente elimina runs `completed` con más de un mes
y `failed`/`unverified` con más de 14 días. Si desaparece un run necesario
para acreditar el linaje, la marca de frescura se neutraliza o el builder
requiere una reconstrucción conservadora; no se amplía la retención en esta
iteración. Conservar evidencia de auditoría bajo el procedimiento autorizado
antes de cualquier purga que afecte una investigación.

La inversión Google positiva y los resultados comerciales cero en Venta no
autorizan una atribución nueva por nombre o por importe. El resultado depende
de la evidencia `utm_id`/`utm_content`/`utm_campaign` del Interest, el
inventario publicitario, la resolución de ambigüedades, el enlace
Opportunity–Interest y los filtros de período y tipo. Sin consulta productiva
autorizada no puede localizarse el paso en que se pierden registros ni afirmar
que el cero sea incorrecto. Seguir el [diagnóstico agregado de solo lectura](operaciones-produccion.md#diagnóstico-de-google-ads-venta-con-inversión-y-cero-resultados) antes de proponer cambios de matching o KPI.

**Corrección de presentación por contexto (2026-10-27).** En
`CampaignDashboardDatasetService::attributionRows()`, el filtro funcional
`applyCampaignContextFilter()` se aplica a cada registro de
`campaign_lead_attributions` **antes** del `GROUP BY` por plataforma, Campaign
ID y nombre. Anteriormente una campaña con Interests de Venta y Tasación
podía quedar etiquetada por `MIN(campaign_type)` como Tasación y excluirse
entera de la comparativa y del detalle Venta, aunque su gasto publicitario
permaneciera visible y el KPI deduplicado sí contara la venta. El test
sintético conserva el gasto Google y la atribución de Venta de esa campaña
mixta; otro test mantiene en cero Google sin Interests y conserva Meta. Cambian
las filas agregadas servidas a comparativa, detalle y exportación CSV de
campañas para ese contexto; las columnas y autorización del CSV permanecen.
No cambian matching, first touch, deduplicación, fórmulas, atribuciones e
importes persistidos, snapshots, cierres ni filtros seleccionables. Los KPIs
deduplicados usan su propio recorrido de atribuciones; los tests sintéticos
verifican la coherencia del caso mixto, no invariancia de todos los valores
productivos. Las claves de caché del payload y la auditoría KPI pasan
respectivamente a `campaign-dashboard-v8` y `campaign-dashboard-kpi-audit-v2`
para no servir resultados anteriores durante el TTL de diez minutos. **No se
ha comprobado** que el caso mixto exista en octubre productivo ni que explique
el cero comunicado.

Comandos locales del pipeline ROT-4:

```bash
php artisan campaigns:sync-meta --days=120
php artisan campaigns:sync-google --days=120
php -d memory_limit=512M artisan campaigns:build-attribution --days=120
php artisan reports:refresh-campaigns --days=120 --store
```

`campaigns:build-attribution --dry-run` reutiliza el builder real, compara por
`interest_id` y no escribe ninguna de las tres tablas de atribución/ambigüedad
ni invalida caché. El diagnóstico `excluded_by_reason` conserva por cada motivo
el conteo completo y hasta 20 Salesforce Interest IDs como muestra; esas
muestras son acotadas y no contienen PII. La CLI tolera además la ausencia de
una muestra diagnóstica sin derribar una simulación funcional completada. Antes
de habilitar ROT-4 en un
entorno debe aplicarse la migración aditiva, disponer de un F2 completo/estable,
un snapshot directo coherente y reconstruir el período bajo procedimiento
operacional revisado. Esta implementación no ejecuta backfill ni despliegue.


## Antecedentes de presentación (2026-10-21; detalle sustituido por Fase A de 2026-10-23)

La columna Estado histórico muestra Activa (histórico) o Inactiva (histórico) usando la etiqueta del backend cuando existe evidencia publicitaria local para el criterio de la plataforma. Sin esa evidencia, con etiqueta ausente, estados desconocidos o procedencias Salesforce, muestra Estado no disponible. Ninguna etiqueta garantiza el estado remoto vigente. El filtro conserva su criterio histórico por aprobación expresa; no es una consulta de estado vigente. MIN y el fallback legacy siguen limitados al contrato histórico y no se usan para verificar el estado mostrado. No se alteran universos económicos ni cierres.

Solo el detalle visual oculta filas sin ninguna actividad cuantitativa: inversión, impresiones, clics, leads/conversiones de plataforma, intereses, oportunidades, reservas, ventas, compras, tasaciones e importes asociados. Cualquier indicador distinto de cero mantiene la fila, con independencia del estado. Un null no se convierte en cero. Dataset, exportaciones, rankings y KPIs permanecen completos.

Los costes conocidos cero muestran 0,00 €; un denominador cero/ausente con inversión conocida muestra No calculable; inversión de origen desconocido muestra Sin datos; costes Salesforce-only muestran No aplica. No cambia ningún valor JSON ni fórmula económica. Los gráficos preservan null como ausencia de cálculo. Coste por resultado conserva ventas/compras/oportunidades/intereses según tipo funcional, y máximo para Otros; la columna sigue oculta por diseño en Venta/Tasación y otros contextos específicos.

Procedimiento para las dos campañas solicitadas, límites, evidencia y despliegue: [diagnóstico de presentación](ai/CAMPAIGN_PRESENTATION_DIAGNOSTIC.md).


## Revisión de presentación posterior a 681bfea (2026-10-21)

Se distinguen los dos tipos reales de procedencia: salesforce_campaign_without_spend muestra No aplica para costes publicitarios; salesforce_origin muestra Sin datos porque su inversión no está verificada, incluso si el JSON contiene un coste cero. Para otras procedencias, un cero solo se presenta como conocido con inversión conocida y denominador disponible distinto de cero. El valor JSON no se modifica.

El helper costPresentation centraliza texto, motivo y valor exclusivamente visual. Los tooltips distinguen divisor cero, denominador ausente, inversión desconocida, procedencia sin inversión verificable y métrica no aplicable. Los costes sin evidencia tampoco dibujan puntos cero en gráficos.

Las líneas se generan por tramos contiguos: un período null interrumpe la línea, incluso entre dos valores válidos. Una serie enteramente nula no dibuja líneas ni puntos; un final null no reutiliza el último valor conocido. Ceros legítimos y valores negativos se conservan. El recorrido sigue siendo lineal, sin consultas ni llamadas remotas.

El selector se titula Estado histórico (filtro) y sus opciones indican según criterio histórico. Sus valores active/inactive y su lógica permanecen idénticos; Estado no disponible sigue significando que NO se ha implementado la identificación del estado remoto vigente. Sin cambios de API, KPIs, fórmulas, snapshots, atribuciones o permisos.


## Visibilidad de la clasificación histórica (2026-10-22)

Se elimina la sustitución incondicional por Estado no disponible. El frontend traduce únicamente las etiquetas Activa/Inactiva ya recibidas; no replica campaignIsActive ni deduce actividad de intereses. Exige evidencia local de campaign_effective_status para Meta o campaign_status para Google; valores vacíos, UNKNOWN o UNSPECIFIED no justifican la etiqueta. Campañas Salesforce-only y salesforce_origin permanecen neutrales: no acreditan estado publicitario. El tooltip aclara que la clasificación no consulta actualmente Meta Ads ni Google Ads.

Se ha verificado que mergeRows asigna campaign_status_label antes de sumar atribuciones: una fila sin estados puede tener etiqueta Inactiva o null, mientras campaignIsActive final considera activa la fila por su fallback de intereses. Cambiar esa etiqueta afectaría el contrato API/CSV; no se modifica. Estas filas se muestran neutrales en lugar de reproducir una etiqueta potencialmente contradictoria. El selector histórico, sus valores active/inactive y todos los filtros permanecen intactos. Las filas con estado publicitario y etiqueta disponible conservan la coherencia con el filtro final. No se implementa consulta de estado remoto vigente.

Los assets de campañas se generan mediante npm run build y se incluyen junto con su referencia actualizada en public/build/manifest.json. Durante un despliegue autorizado se deben publicar bundle y manifest del mismo release de forma conjunta/atómica, comprobar que la URL del manifest responde y revisar el texto histórico servido. No se debe desplegar solo el código fuente o un manifest sin su bundle. No se ha ejecutado ningún despliegue.


## Lista explícita de estados históricos reconocidos (2026-10-22)

La evidencia se valida con conjuntos explícitos en memoria, usando los campos que las integraciones existentes persisten directamente: Meta campaign_effective_status desde effective_status y Google campaign_status desde campaign.status. Meta admite ACTIVE, PAUSED, DELETED, ARCHIVED, IN_PROCESS y WITH_ISSUES; Google admite ENABLED, PAUSED y REMOVED. Una vez validado el código, se conserva la etiqueta Activa/Inactiva del backend; el frontend no recalcula esa clasificación.

Se exige una cadena canónica exacta: valores vacíos, UNKNOWN, UNSPECIFIED, códigos de otra plataforma, códigos futuros, texto arbitrario, minúsculas, espacios añadidos y tipos no textuales muestran Estado no disponible, incluso cuando el backend envía Inactiva. No se convierte ni normaliza un valor malformado para aceptarlo. Las procedencias Salesforce siguen siendo neutrales. Nuevos códigos deben revisarse explícitamente antes de ampliarse la lista; esta cautela puede ocultar temporalmente una clasificación histórica, nunca confirmar un estado no reconocido. No se consulta el estado remoto vigente.

Fuentes oficiales contrastadas sin llamadas a cuentas publicitarias: [Meta Campaign.EffectiveStatus (SDK oficial)](https://github.com/facebook/facebook-python-business-sdk/blob/main/facebook_business/adobjects/campaign.py) y [Google CampaignStatus](https://developers.google.com/google-ads/api/reference/rpc/v26/CampaignStatusEnum.CampaignStatus). La documentación Google define UNKNOWN/UNSPECIFIED, pero no se admiten como evidencia de clasificación. Sin cambios en filtros, API/CSV, economía o sincronizaciones.


## Fase A histórica — detalle publicitario y campañas a revisar (2026-10-23; sustituida en 2026-12-16)

Esta sección conserva el contrato histórico de Fase A. Desde 2026-12-16 ya no
es vigente para la visibilidad del detalle publicitario: las reglas económicas,
los históricos y el resto de bloques no se sustituyen.

### Detalle de campañas

En el contrato histórico, advertisingEligibility() y advertisingDetailRows(),
en resources/js/reports/campaign-presentation.js, admitían exclusivamente filas
meta o google_ads, sin procedencia salesforce_campaign_without_spend ni
salesforce_origin, con spend numérico decimal finito estrictamente mayor que
cero en el período y después de los filtros funcionales existentes. Se admitían
números o cadenas decimales, incluida notación exponencial; booleanos,
hexadecimal, objetos, vacíos y valores no finitos no constituían evidencia. La
verificación se limitaba al dato local recibido, sin nueva certificación
externa del gasto.

En ese contrato histórico, la inversión cero, negativa, ausente o inválida
excluía visualmente la fila aunque tuviera intereses, oportunidades o ventas.
El gasto positivo sin conversiones o con datos parciales conservaba la fila. No
se infería inversión desde actividad CRM. Los intereses Salesforce atribuidos a
campañas publicitarias seguían siendo métricas de esas campañas. La Fase A
mostraba en el DOM un conteo agregado de exclusiones por motivo (otra
plataforma, procedencia no verificable, inversión desconocida, inválida,
negativa o cero), calculado sobre el conjunto recibido tras los filtros. La
presentación actual retira ese contador; el helper conserva las exclusiones y
sus metadatos, sin crear registros, logs ni métricas persistidas. Los gastos
negativos quedan disponibles en respuestas y auditorías para diagnóstico; no
se corrigen importes.

Se retiran result_count (Resultados) y cost_per_result (Coste por resultado) del detalle y su selector. Permanecen en backend, API/CSV, rankings, tarjetas y gráficos donde ya se utilizan. La única columna Coste por compra utiliza cost_per_purchase: inversión dividida entre compras según el backend. No se renombra el resultado funcional. Está disponible en Todos, Tasación y Otros; se conservan las restricciones de Venta, Exposición y Branding y sus subcontextos. Una selección v6 explícita puede ocultarla voluntariamente.

El selector de Columnas regenera inmediatamente el encabezado y las celdas del detalle con los datos ya cargados en memoria; no realiza una nueva petición de datos y conserva abierta la selección al activar varias columnas. Las columnas no aplicables al contexto actual se muestran deshabilitadas y no se presentan como activas, aunque la preferencia global se conserva para contextos donde sí sean válidas. La Fase A sincronizaba un proxy superior y el contenedor de tabla; la presentación actual retiró el proxy y conserva únicamente el desplazamiento horizontal natural de la tabla, incluida su posición al cambiar columnas. Las tablas anchas mantienen su anchura intrínseca para que la última columna siga siendo accesible.

Las preferencias de columnas migran de hrmotor_campaign_columns_v5 a hrmotor_campaign_columns_v6: se descartan claves no definidas, se deduplican y se añade Coste por compra una sola vez en la migración. Si v6 ya existe se respeta. No se borran preferencias ajenas, de rankings, contexto o gráficos; la clave anterior se conserva para compatibilidad de rollback.

Solo las celdas monetarias del detalle usan — cuando no hay cálculo válido: importe/coste ausente, inversión desconocida, denominador cero o desconocido y métrica no aplicable. El tooltip conserva el motivo concreto. Los valores válidos positivos, negativos o cero conservan el formato EUR existente; no se transforma null en cero ni se recalcula ningún coste. Una fila de inversión negativa se excluye aunque el formateador pueda representar importes negativos. Tarjetas, gráficos y exportaciones conservan sus formateadores previos.

### Campañas a revisar

CampaignDashboardDatasetService::reviewCampaigns() aplica elegibilidad publicitaria con inversión numérica finita positiva antes de calcular medias por tipo y seleccionar motivos/top 8. Excluye Salesforce y las dos procedencias sin gasto verificable. El frontend vuelve a comprobar plataforma e inversión antes de renderizar. Puede mostrar menos de ocho campañas; nunca se completa con Salesforce. Se conserva el orden de motivos, fórmulas, umbrales y prioridad por impacto económico. La media utiliza los costes por resultado positivos no nulos del tipo, redondeados a cuatro decimales como antes; el umbral Coste alto sigue siendo mayor que el doble de esa media.

Este cambio altera deliberadamente solo el contenido y benchmarks de este bloque. No altera el dataset general ni las filas económicas exportadas. La caché de payload pasa de campaign-dashboard-v4 a campaign-dashboard-v5 para no servir el bloque anterior desde caché; no se reconstruyen snapshots.

### Estado y fase pendiente

La columna y filtro siguen siendo históricos; no se ha implementado Estado actual. Se mantienen validación conservadora de estados reconocidos y tooltips sin promesa de vigencia remota. El estado actual requiere persistencia independiente y autorización explícita. Véase la [propuesta de Fase B](ai/CAMPAIGN_CURRENT_STATUS_PROPOSAL.md), no implementada.

### Evidencia y entrega

Regresiones en tests/js/campaign-presentation.test.mjs cubren elegibilidad, conteos, gasto sin resultados, escape HTML, columnas, preferencias y guiones monetarios. tests/Feature/CampaignDashboardTest.php cubre benchmarks/top 8 sin Salesforce y conserva las pruebas de API/CSV, atribuciones y cierres. Son pruebas sintéticas; no certifican datos productivos. Resultados de ejecución en [HANDOFF](ai/HANDOFF.md). La trazabilidad focalizada queda registrada como [pendiente de auditoría integral](matriz-trazabilidad-kpi.md).

Despliegue humano: publicar código y assets generados por npm run build con public/build/manifest.json del mismo release; comprobar que el bundle referenciado existe y se sirve. No requiere migraciones, nuevas variables, sincronizaciones ni operaciones sobre datos. Rollback: release anterior completo con su manifest/assets o reversión del commit y recompilación. No borrar ni regenerar cierres. Verificar visualmente columnas, conteos, filtros y tooltips.

## Fase B vigente — estado operativo y números (2026-10-23)

Esta sección sustituye el estado pendiente de Fase A. El encargo posterior autoriza implementar persistencia y automatización deshabilitada; no autoriza su activación ni un despliegue. La integración limpia se prepara en `feat/campaign-current-status-ready` desde `origin/main` 89282a32b79060fca671adee4bc49741c954308f, que ya contiene Fase A y la reconciliación documental del PR #85. Solo se trasladan los commits exclusivos B mediante cherry-pick con referencia de origen; no se incorpora de nuevo 2f3791e. La rama dependiente anterior se conserva intacta como antecedente. Los antecedentes anteriores se conservan como historia, no como contrato vigente.

### Estado actual independiente

El detalle muestra **Estado actual** mediante `current_status`, sin reinterpretar `campaign_status`, `campaign_effective_status` ni `campaign_status_label`. El selector **Estado** conserva exactamente sus valores y universo históricos: una campaña históricamente activa puede aparecer actualmente pausada. No se usa gasto ni actividad Salesforce para acreditar el estado operativo. Una fila sin cuenta/ID verificables o de Salesforce permanece neutral.

`MetaAdsClient::currentStatusPages()` consulta por cuenta `id,account_id,name,status,effective_status`, priorizando `effective_status`: ACTIVE → Activa; PAUSED → Pausada; DELETED → Eliminada; ARCHIVED → Archivada; IN_PROCESS → En proceso; WITH_ISSUES → Con incidencias. No restringe el inventario mediante el parámetro de consulta `effective_status`: la API de la cuenta productiva lo rechazó (HTTP 400, código 100, subcódigo 1815001), mientras la lectura sin él respondió HTTP 200 e incluyó campañas activas y pausadas. Se conserva la validación local de estados reconocidos y la normalización de cuentas `act_`. `GoogleAdsClient::currentStatusPages()` usa `googleAds:search` con `customer.id,campaign.id,campaign.name,campaign.status`, sin fechas ni métricas, incluyendo ENABLED/PAUSED/REMOVED: Activa/Pausada/Eliminada. UNKNOWN, UNSPECIFIED y códigos futuros no acreditan vigencia. La cobertura real de cuentas y permisos requiere verificación operacional autorizada; los tests simulados no la certifican.

`CampaignCurrentStatusService::sync()` persiste el inventario únicamente en `campaign_current_statuses`, con identidad única textual `(platform,account_id,campaign_id)`. El prefijo `act_` de cuenta Meta y guiones de cuenta Google se normalizan; no se unen nombres ni se convierten identificadores a números. La tabla guarda observación bruta/configurada, último par válido y sus fechas UTC. `last_observed_at`, `last_verified_at`, `created_at` y `updated_at` son DATETIME con valores civiles UTC (los dos últimos mediante `$table->datetimes()`), escritos por el servicio en UTC: se evita la conversión implícita de TIMESTAMP al cambiar la zona de sesión MariaDB. Las fechas de frescura no dependen de created_at/updated_at ni de la zona de la conexión. Un código nuevo conserva el último válido pero se presenta no disponible. Una respuesta incompleta o malformada no actualiza ninguna fila de esa cuenta; otras cuentas pueden completar. Una campaña ausente no se elimina ni se interpreta como eliminada.

La auditoría reutiliza `report_sync_runs`: dataset `campaign_current_status`, source `platform:account_id`, resultado por cuenta, conteos de páginas/campañas/estados reconocidos/no verificables, operational_run_id y error genérico. No se crea una segunda tabla de ejecuciones. La migración aditiva incorpora índice único de identidad, índice `sync_source` y referencia nullable a `report_sync_runs` con `nullOnDelete`; no modifica históricos económicos.

### Activación y primera verificación controladas

`CAMPAIGN_CURRENT_STATUS_ENABLED=false` es el valor inicial y debe permanecer
así hasta una autorización operacional separada; el despliegue no la activa ni
reactiva el scheduler. El scheduler puede seguir detenido. Cuando la tarea esté
habilitada y exista una reserva operacional válida, la primera lectura se
ejecuta exclusivamente por `php artisan operations:run
campaigns-sync-current-status` o por el mecanismo operacional autorizado
equivalente. No se llama al sincronizador interno directamente ni se fabrican
runs.

Tras un intento autorizado, revisar localmente y sin exponer credenciales ni
identificadores en canales compartidos: el run de
`report_sync_runs` con dataset `campaign_current_status` por source
`plataforma:cuenta`, las filas de `campaign_current_statuses` y la respuesta
JSON `current_status` durante las 24 horas siguientes. Solo una observación
reconocida, con run completado coherente y antigüedad menor de 24 horas se
presenta `fresh`; un intento posterior, ausencia/inventario incompleto, código
desconocido, identidad ambigua o falta de evidencia produce `stale` o
`unavailable`. El estado histórico no es fallback. Este procedimiento no toca
credenciales, workers ni scheduler, ni altera sincronizaciones económicas,
cierres o snapshots.

### Frescura y contrato aditivo

`CampaignDashboardDatasetService::summary()` decora solo `campaigns`; `campaignRows()` decora `items`, después de recuperar el payload económico cacheado. `exportRows()` y CSV conservan sus contratos. No se incorporan observaciones de estado actual a los rankings ni al dataset económico cacheado; este último conserva únicamente la marca de identidad ambigua calculada al agregar métricas (véase la protección posterior a 46f283f). La unión filtra identidades solicitadas en lotes de hasta 500 Campaign IDs (una consulta hasta ese límite), sin escanear el inventario completo de las cuentas, sin red durante la petición ni consultas por fila.

Cada fila incorpora `current_status` con `availability` (`fresh`, `stale`, `unavailable`), `label`, `verified_at` ISO UTC o null, `raw_status`, `configured_status`, `observed_at`, `last_valid_raw_status`, `platform`, `account_id`, `campaign_id` y `fresh_hours:24`. La identidad de la proyección es canónica textual, o null si no es verificable; la identidad legacy de la fila permanece intacta. Los campos existentes permanecen intactos.

Solo es fresco un estado reconocido con antigüedad `0 <= edad < 86400` segundos y cuya referencia de ejecución, no nula, coincide con el último intento registrado de la cuenta, también no nulo y completado (`completed`). Exactamente 24 horas, una ejecución posterior fallida/en curso o un inventario posterior que omite la campaña producen **Estado no actualizado**. Código no reconocido, ausencia de verificación o fecha futura producen **Estado no disponible**. Los fallos no renuevan la fecha previa. La conservación del último válido es diagnóstica, nunca un fallback de vigencia. El frontend vuelve a evaluar la edad al renderizar y muestra la fecha en Europe/Madrid, incluso en cambios de horario. El tooltip distingue estado observado, última verificación y filtro histórico. Si la auditoría desaparece por retención o la referencia queda nula, el dato se degrada a Estado no actualizado aunque la fecha sea reciente; un run fallido con el mismo ID tampoco acredita vigencia. No se modifica la retención en esta entrega.

El tooltip visible puede expresar esos dos casos como «Datos pendientes de
actualización» o «Sin datos suficientes del estado actual». Cambia sólo la
redacción: los estados `fresh`/`stale`/`unavailable`, el umbral de 24 horas, la
evidencia requerida y la clasificación histórica del filtro permanecen iguales.

### Formato numérico del informe

Los formateadores reales de `campaigns-dashboard.js` usan `Intl.NumberFormat('es-ES', {useGrouping:true})` para agrupar también cuatro cifras: 999 → 999; 1000 → 1.000; 1234 → 1.234; 9999 → 9.999; 1234567 → 1.234.567. Moneda EUR mantiene dos decimales y el espacio propio de Intl: 1234.56 → 1.234,56 €; -1234.5 → -1.234,50 €. Porcentajes mantienen una cifra decimal y multiplicadores dos; solo cambia presentación/localización, no fórmulas.

Se aplica a detalle, tarjetas, rankings, revisión, tablas auxiliares, contadores, tooltips y ejes. Los ejes dejan las abreviaturas k/M para mostrar miles explícitos. Las parejas numéricas de revisión también se agrupan. El guion monetario del detalle y sus motivos de Fase A se mantienen; otros bloques conservan su semántica de nulos. Identificadores, fechas, parámetros, valores JSON y ordenación numérica no se formatean ni alteran. Preferencias v7 sustituyen selectivamente `campaign_status_label` por `current_status` desde v6/v5; no borran preferencias ajenas y respetan la selección v6 de Coste por compra.

Operación, despliegue, rollback y resultados de pruebas: [validación de Fase B](ai/CAMPAIGN_PHASE_B_VALIDATION.md) y [operaciones](operaciones-produccion.md). No se han ejecutado integraciones ni migraciones productivas.

La interfaz mantiene un temporizador único hasta la próxima caducidad de las celdas frescas y reevalúa al recuperar visibilidad de pestaña. Solo modifica textContent/title de las celdas, sin fetch, reconstruir la tabla, recalcular métricas ni mutar el payload. Así una página abierta no mantiene una confirmación después del umbral. La regresión JavaScript cubre expiración con página abierta; la batería actual completa cuenta 20 pruebas correctas, comunicadas por el agente principal.

El tooltip genérico de celdas numéricas reutiliza el texto ya formateado (1.234, no1234); los tooltips explicativos de costes y estado se conservan y los valores originales no se mutan. La regresión ejecuta la tabla real y verifica el tooltip agrupado junto al motivo divisor cero.

### Completitud de atributos y contrato Meta contrastado

La lectura Meta solicita `effective_status` entre los campos de respuesta, pero no lo envía como parámetro de filtrado; tampoco usa `filtering` ni rango temporal. La regresión HTTP simulada verifica campos, inclusión de pausadas, cuenta con o sin `act_`, respuesta vacía y rechazo de cursores repetidos sin renovar estados previos. La evidencia productiva comunicada fue una página con 189 campañas (10 ACTIVE y 179 PAUSED) al omitir el filtro; no acredita por sí sola la cobertura de otras cuentas ni una ejecución completa de la sincronización de estados.

Cada elemento debe incluir la clave `status` y, en Meta, `effective_status`. Google valida que campaign incluya status antes de decodificar. Un atributo requerido ausente invalida el inventario completo de la cuenta y conserva sus filas previas. Un null explícito es distinto: constituye observación no verificable, no confirma estado ni renueva el último válido. Esta distinción se aplica exclusivamente a metadatos operativos.

### Alcance de la validación MariaDB de integración

La migración y el contrato B se verifican en MariaDB 11.4.13 local aislado: cuatro pruebas Integration/22 aserciones y focales B 67/844 correctas, con proveedores simulados. La batería amplia Dashboard no pasa completa en MariaDB: 19 errores se reproducen también en main 89282a3 sobre base nueva (8 por fechas ISO8601 con offset en DATETIME legacy interest_sync_cutoff_at; 11 por IDs sintéticos de más de 18 caracteres en interest_id/salesforce_id). El error adicional de la fixture B fue corregido sin cambiar lógica económica. Estos casos previos de compatibilidad/fixtures quedan fuera de Fase B para revisión separada; no acreditan una incidencia productiva ni se ocultan como éxito global. Véase el cierre de validación para la suite general SQLite.

La validación general definitiva de integración (Unit y Feature, SQLite) termina correctamente: 1458 pruebas/13447 aserciones, sin errores, fallos ni omitidas. Las pruebas específicas MariaDB se ejecutan aparte; la limitación legacy descrita no queda resuelta por el éxito SQLite. Resultados detallados, intento previo y evidencia sintética en el registro de validación B.

### Protección de identidad del estado actual (posterior a 46f283f)

La agrupación económica `rowKey()` permanece intacta: puede unir métricas de varias cuentas si coinciden plataforma, Campaign ID y nombre normalizado. `mergeRows()` registra, durante esa agregación existente, las cuentas canónicas de las contribuciones publicitarias. No cuenta como otra cuenta la atribución Salesforce que carece de cuenta publicitaria. Si hay más de una cuenta distinta, añade la marca `current_status.identity_ambiguous:true`. Una cuenta no normalizable se registra como desconocida: junto con una cuenta conocida también neutraliza el estado; una fila exclusivamente sin cuenta sigue sin estado verificable. Nombres diferentes mantienen las filas separadas según la regla histórica existente; no se identifica inventario operativo por nombre.

`CampaignCurrentStatusService::decorate()` omite el lookup operativo de las filas marcadas y devuelve `availability:unavailable`, `label:Estado no disponible`, `identity_ambiguous:true` y `reason:ambiguous_account_identity`. No devuelve cuenta, Campaign ID, estados ni fechas de verificación operativa para esa fila ambigua. El tooltip explica que la fila económica combina varias cuentas y no confirma el estado individual. Las identidades inequívocas mantienen la verificación por plataforma/cuenta/ID y la frescura de 24 horas.

La marca es información de presentación; no corrige ni divide importes, no reasigna atribuciones y no cambia filtros o fórmulas. El payload económico usa la clave de caché `campaign-dashboard-v6` para evitar reutilizar filas v5 sin esa marca. La lectura actual sigue fuera de la caché económica. `exportRows()` retira la metadata `current_status` antes de exportar, conservando el contrato CSV. No se añade persistencia, consulta por fila ni llamada remota. Las pruebas sintéticas reproducen inversión 120+230=350 de dos cuentas con nombres normalizados iguales y estados ACTIVE/PAUSED, con KPIs, filas económicas, CSV y métricas persistidas conservados; el filtro de una cuenta sigue devolviendo su inversión 230 y estado Pausada.

## Iteración visual y diagnóstico de sincronización (2026-10-26)

En `/informes/campanas`, la comparativa por plataforma aparece inmediatamente bajo los filtros. Solo se dibujan tarjetas de proveedores presentes en la respuesta (`meta` y/o `google_ads`); si falta uno, no se fabrica una tarjeta de importes cero. Los acentos visuales distinguen Meta en azul y Google en dorado. Los filtros conservan sus etiquetas, opciones y semántica, pero retiran las ayudas visibles y reducen su altura. «Auditar KPI» se sitúa en la cabecera superior derecha de cada tarjeta cuando el usuario ya dispone de ese permiso; mantiene el destino y la autorización existentes.

Se elimina del DOM «Conciliación por origen» y su renderizador. `source_reconciliation` sigue en el JSON del resumen para preservar consumidores existentes y conciliación económica; no se retiran sus cálculos del backend ni se modifican exportaciones, filtros, KPIs o atribuciones. La retirada es estrictamente visual. La presentación usa los formateadores `es-ES` del informe con agrupación explícita: 4.959, 5.040, 301.331 y 43.286,42 €; números pequeños, cero, negativos y precisión decimal siguen sus contratos. Identificadores técnicos y valores fuente permanecen literales. Se amplían pruebas de los renderizadores reales, no se cambia la fórmula ni el JSON numérico.

El panel administrativo de diagnóstico distingue ahora dos evidencias por proveedor. `last_meta_sync` y `last_google_sync` conservan su significado anterior: máximo `synced_at` de **filas de métricas** en `campaign_platform_daily_metrics`, que puede ser antiguo aunque una ejecución posterior no haya escrito filas. Los nuevos campos aditivos `meta_sync_operation` y `google_sync_operation` proceden de una única lectura local de `operational_task_states` unida a `operational_task_runs` para `campaigns-sync-meta` y `campaigns-sync-google`. Cada objeto presenta `verified_at` (ISO UTC o `null`) únicamente si `last_success_id` referencia una ejecución `success`, código de salida 0 y fecha de finalización; `last_attempt_status` indica el estado reconocido de `last_run_id` o `null`. La interfaz rotula la primera fecha «Última ejecución correcta», muestra el último intento y presenta el antiguo `synced_at` aparte como «Último dato de métricas». Convierte las fechas UTC a `Europe/Madrid`; tras 36 horas añade «Antigua». Sin ejecución acreditada indica «Sin ejecución verificada» y nunca promociona el `synced_at` de una fila a éxito operacional.

La consulta operacional se efectúa solo al solicitar diagnósticos con el permiso administrativo existente, después de leer el payload económico cacheado. Así no hereda su TTL ni añade consultas por campaña o llamadas a Meta/Google durante HTTP. El nuevo diagnóstico no interviene en `current_status`, cuya política de frescura de 24 horas es independiente, ni en las métricas históricas. Una ejecución directa fuera del sistema operacional puede no quedar acreditada en este panel; su ausencia no demuestra que el proveedor no se haya consultado. No se ha comprobado una cuenta productiva ni se ha ejecutado sincronización real: si Google parece desfasado, contrastar el último intento operacional, su resultado y la fecha de la última fila antes de diagnosticar el proveedor.

Cada apertura del panel solicita nuevamente el diagnóstico con caché HTTP deshabilitada; solo se comparte una petición aún en curso. De este modo, repetir la consulta con los mismos filtros no conserva indefinidamente un éxito o fallo anterior en el navegador.

Pruebas sintéticas: `CampaignDashboardTest::test_sync_diagnostic_uses_live_operational_evidence_without_changing_economics_or_csv` comprueba éxito Google, intento fallido posterior, ausencia Meta, caché económica, KPIs, campañas, `source_reconciliation` y CSV; `campaign-presentation.test.mjs` cubre casos de fecha antigua/ausente/fallo, agrupación numérica y tarjetas. Los resultados finales están en [HANDOFF](ai/HANDOFF.md). Despliegue futuro: publicar código, bundle Vite y manifest del mismo build; no se requieren migraciones, variables nuevas, activación ni reconstrucción histórica. Rollback: restaurar el release anterior completo con sus assets; reaparecerá la presentación previa del diagnóstico. Verificar escritorio/móvil y la fuente operacional con datos autorizados antes de interpretar el desfase de Google.

## Fase C — entidades publicitarias y procedencias comerciales (2026-10-26)

El catálogo expuesto como **campañas** se limita ahora a `meta` y `google_ads`.
`CampaignDashboardDatasetService::campaignEntityRows()` aplica esta condición
también a `summary.campaigns`, `data/campaigns`, CSV de campañas, rankings y
universos de entidades. Excluye además los tipos de procedencia
`salesforce_campaign_without_spend` y `salesforce_origin`. La clave
`campaign_universes.salesforce_only` se conserva por compatibilidad como lista
vacía; no debe interpretarse como ausencia de intereses de origen Salesforce.
Las opciones de nombre e ID de campaña se leen de
`campaign_platform_daily_metrics` para Meta/Google. La clasificación operativa
de nuevas entidades solo admite esas dos plataformas. La caché económica y de
opciones usa versiones `v7` y `v3`, respectivamente, para no reutilizar
catálogos anteriores. El snapshot **nuevo** de `reports:refresh-campaigns
--store` filtra su campo JSON `campaigns` por la misma elegibilidad; su resumen
y rankings siguen sus contratos propios. Los snapshots antiguos no se
reescriben ni se certifica que estén libres de identidades Salesforce.

El builder todavía persiste atribuciones de intereses sin plataforma real con
`platform=salesforce` y método `salesforce_only`. Esas filas son evidencia
comercial, no un catálogo físico de campañas. Se mantienen en
`campaign_attributions` y `campaign_lead_attributions`, así como en KPIs,
auditorías y `source_reconciliation`. No se borran ni se recalculan por esta
iteración. Los tests sintéticos comprueban que un interés Salesforce-only sigue
en ambas tablas y en los totales aunque no aparezca en API/CSV de entidades;
una reconstrucción de atribuciones no lo vuelve a mostrar como campaña. La
[propuesta de saneamiento](ai/CAMPAIGN_SALESFORCE_CLEANUP_PROPOSAL.md) separa
estas identidades legítimas de posibles clasificaciones y snapshots antiguos;
no hay limpieza física autorizada ni ejecutada.

La etiqueta visible del selector `campaignStatus` es **Estado**. Sus opciones
`active` e `inactive` siguen diciendo «según criterio histórico» y conservan
exactamente su filtro previo; la columna **Estado actual** usa únicamente
`current_status` y su frescura de 24 horas. El encabezado de cada tarjeta de
comparativa muestra solo Meta Ads o Google Ads, sin subtítulo lateral; permanece
el subtítulo general de la sección. El enlace «Auditar KPI» conserva permiso y
destino, con `min-height:10px`, `padding:0 9px` y `line-height:22px` para
alinear las cifras sin perder foco visible. La comprobación visual real en
escritorio/móvil queda pendiente del despliegue autorizado.

`Estado no disponible` es una respuesta correcta cuando no hay lectura local
verificable, el estado es desconocido, la identidad es ambigua o falta el run
válido; no acredita un fallo concreto de Meta/Google. La tarea de estado
actual está deshabilitada por defecto (`CAMPAIGN_CURRENT_STATUS_ENABLED=false`).
Esta iteración no inspecciona producción ni consulta proveedores; seguir el
[procedimiento operativo de diagnóstico](operaciones-produccion.md#fase-c--diagnóstico-y-saneamiento-controlado-de-campañas) antes de atribuir una causa o autorizar una primera lectura. Ninguna etiqueta histórica sustituye un estado remoto actual.

### Límite de integridad de la fuente compartida F2

**Referencia histórica anterior a generaciones:** la atribución y las consultas de Campañas que usaban `salesforce_interests` dependían de la tabla viva F2. Cada bloque de persistencia F2 se ejecutaba en una transacción y un fallo posterior podía dejar persistidos bloques anteriores. El último run completado por sí solo no certificaba el contenido de esa tabla. La respuesta HTTP 503 no se extendía a Campañas en aquel cambio; el contrato vigente se describe en [disponibilidad con Interests no certificado](#disponibilidad-con-interests-no-certificado).

## Fuente Interest por generación — PR #92 (2026-10-28)

Builder, consultas auxiliares del dashboard, diagnóstico y readiness obtienen
Interests y F2 mediante `InterestGenerationReader`. La selección deja de depender
del último intento F2 y usa la generación publicada fijada. El análisis de cambios
materiales para readiness considera runs F2 publicados; la caché de opciones
incluye generación. No cambian first touch, `functional_created_at`, filtros,
atribución, ratios ni deduplicación, y no se reabren snapshots económicos.

### Nota técnica PR #111 — inventario mensual provisional

La reconstrucción mensual de Interests conserva inventarios actuales aislados
por período funcional. Solo en ese flujo `functionalPeriodSoql()` puede incluir
soft deletes mediante un parámetro opcional; el comportamiento ordinario se
mantiene por defecto. No cambia la generación publicada usada por Campañas ni
habilita readiness, atribución o KPI: F5 no está certificado y los hard deletes
históricos no están acreditados.
La instrumentación mensual conserva checkpoint y reanudación con diagnósticos
internos por etapa, sin payloads ni excepciones sensibles; no publica el
inventario ni modifica readiness o KPI.

### Nota técnica — F5 mensual aislada (2026-11-07)

F5 mensual relaciona Task/Event exclusivamente con IDs de su F2 mensual de
origen y persiste esa evidencia fuera de las tablas de generación. No cambia
atribución, readiness, métricas, filtros ni exportaciones de Campañas. F5
`completed` no verifica/certifica F2, por lo que una F2 provisional no habilita
una fuente mensual en este informe.
La extracción selectiva por bloques de `WhatId` y la reconciliación local sólo
acotan esa evidencia; no cambian la generación publicada, atribución, readiness
ni snapshots de Campañas.

### Contrato operativo Interest preparado antes de su adopción provisional

En la fase previa a esta integración, las nuevas versiones de `OperationalInterestMonthlySync` comenzaron a conservar cifrados
`original_source` y los seis UTM que `SalesforceInterestSyncService::mapRecord()`
ya mapea. `OperationalInterestSourceReader` puede fijar octubre o noviembre y
entregar por lotes los valores descifrados en memoria administrativa, con run,
cutoff, cobertura e incidencias. El builder **oficial** sigue usando
`InterestGenerationReader::query()` y `CampaignPublicationReadiness`
continúa exigiendo F2 publicado; la nueva vía administrativa de arriba no
habilita publicación oficial. Un run anterior a la
migración no acredita UTM aunque su columna nueva esté vacía.

La vía provisional consumidora comprueba cobertura UTM v2, fecha funcional,
tipo, identidad Opportunity y cutoffs con Meta/Google y el snapshot de
inversión. Reutiliza resolución y deduplicación del builder; el readiness
oficial sigue independiente. Una campaña o venta no se infiere de un UTM
aislado. Las fuentes y cierres económicos existentes permanecen intactos.

Esta garantía corresponde a la fuente Interest. Las atribuciones materializadas,
fuentes publicitarias y otras fuentes conservan sus contratos de build/readiness;
no se afirma una transacción global sobre ellas ni un token de carga multipetición
para Campañas. Las regresiones integrales deben verificar esa composición y las
exportaciones. El texto anterior de la fase de transacciones por bloque describe
el estado previo a generaciones.
[Arquitectura y operación](salesforce-interest-generations.md).

La recuperación inicial reanudable de F2/F5 no modifica esta selección: sus
candidatas, checkpoints, leases y estados F5 solo son evidencia operativa hasta
la publicación explícita. Un candidato aislado, incluso certificado, no
alimenta atribución, opciones, readiness, snapshot, detalle, ratios ni CSV de
Campañas. Se conservan first touch, `functional_created_at`, filtros,
deduplicación, fórmulas y los límites de disponibilidad existentes.

### Recuperación diagnóstica progresiva de Interests (2026-11-03)

La recuperación diagnóstica por períodos de Interests no modifica atribución,
filtros, ratios ni resultados oficiales de Campañas. Las diferencias y la vista
provisional son aisladas; una fuente no certificada permanece bloqueada y no se
puede usar para sustituir la generación Interest publicada.

Cuando no existe base certificada o su evidencia F2 falta,
`CampaignPublicationReadiness` conserva su contrato de publicación bloqueada:
trata la fuente como no disponible sin adoptar legacy. No convierte un nuevo
intento F2 iniciado/fallido en una invalidación del snapshot publicado y fijado.
Las pruebas compartidas incorporan generaciones sintéticas explícitas para
representar estos estados, sin autorizar importaciones de datos vivos.

### Refresco operacional de Interests

La tarea operacional diaria puede actualizar localmente el mes vigente y su
proyección de calidad, actividades y KPI sin ejecutar el pipeline oficial F2/F5.
El resultado permanece provisional y no cambia atribución, readiness, snapshot,
detalle, ratios, CSV ni generaciones publicadas de Campañas. Si el run Interest,
la cobertura de actividades o la proyección no son compatibles, el lector
mantiene el último estado válido y falla cerrado, sin adoptar una fuente parcial.
### Automatización diaria operacional

La tarea `campaigns-sync-daily-operational` permanece desactivada por defecto
mediante `CAMPAIGN_OPERATIONAL_DAILY_AUTOMATION_ENABLED=false`. Cuando se
autoriza explícitamente, reserva una ejecución operacional y ejecuta en orden
Meta, Google, Interests operacional, Opportunities, relación directa
Opportunity–Interest y estados actuales mediante sus contratos existentes. Solo
después prepara la atribución provisional del mes vigente. Una dependencia
fallida detiene la cadena y conserva la atribución activa anterior.

La tarea no invoca `salesforce:sync-interest-reporting`, no publica la fuente
oficial y no activa automáticamente una atribución preparada. El builder acepta
meses canónicos `YYYY-MM` habilitados, pero la aceptación del identificador no
prueba disponibilidad: `2026-12` solo podría prepararse con allowlist,
dependencias y evidencia local compatibles, sin que este documento afirme que
exista esa evidencia. La activación requiere además incluir la
clave de la tarea y sus dependencias en `OPERATIONS_SCHEDULED_TASK_KEYS`; añadir
solo la clave del orquestador no ejecuta una cadena incompleta.
La tarea diaria operacional reutiliza ejecuciones exitosas del día antes de
reintentar una dependencia, verifica el estado persistido y solo prepara una
atribución con cobertura Opportunity completa y el límite de incidencias
configurado. La activación automática requiere explícitamente
`CAMPAIGN_OPERATIONAL_DAILY_AUTO_ACTIVATE_ENABLED=true`; permanece deshabilitada
por defecto y no modifica la atribución oficial. Las incidencias `salesforce_only`
son informativas cuando la cobertura de Opportunities y la integridad de fuentes
son completas; no se invalidan mediante un umbral numérico arbitrario.
Las tareas de Opportunities y Opportunity–Interest solo se reutilizan cuando su
evidencia persistida cubre el cutoff del Interest operacional seleccionado.
## Revisión final de presentación — 2026-11-19

- El diagnóstico de sincronización solo se considera disponible cuando contiene evidencia útil: una fecha real, una ejecución con estado/fecha o un contador positivo. Objetos vacíos, contadores cero y propiedades nulas no habilitan el botón. El panel lateral usa fondo blanco opaco, conserva apertura/cierre y no cambia autorización.
- La presentación distingue el payload certificado `period_mode=interest_pivot`, el payload provisional `operational_provisional` con `availability.attribution.status=available` y el modo `platform_independent_only`. Solo los dos primeros acreditan Interests; el último muestra guiones y no sustituye Interests por conversiones nativas de Ads.
- Los seis rankings obligatorios permanecen visibles con datos o con estado vacío. Los porcentajes de oportunidades excluyen valores nulos; no se inventan ceros ni resultados cuando faltan atribuciones.
- Las fechas ausentes (`null`, cero numérico, cadena `0` o cadena vacía) se muestran como `-`. `last_spend_date` mantiene la procedencia backend de la última fecha diaria con gasto positivo; `campaign_end_date` mantiene el campo de campaña recibido desde las métricas de plataforma.
## Ajustes visuales finales de Campañas — 2026-11-20

- La etiqueta informativa de cierre «Inversión: Abierta. Resultados comerciales: Abiertos.» deja de generarse en la vista. El estado económico y sus reglas de bloqueo permanecen en el payload y en las advertencias de integridad.
- El contexto `Todos` muestra un único H2 «Detalle de campañas»; no se renderiza un subtítulo idéntico. Los contextos con descripciones específicas conservan sus subtítulos útiles.
- `campaign_end_date` permanece en backend, métricas y contratos, pero se elimina de la configuración visual, del selector y de la migración de preferencias antiguas.
- La comparativa por plataforma usa el PNG facilitado para Google Ads en `/brand/google-ads-logo.png`, manteniendo `alt="Google Ads"`, dimensiones explícitas y fallback textual si la imagen falla.
### Alcance de la PR 158

La PR 158 no modifica las reglas, fuentes, atribución ni exportaciones de Campañas. Sus cambios de comisiones de jefes de tienda permanecen aislados del universo de campañas y no alteran sus snapshots ni sus KPIs.

## Revisión final de presentación para Dirección — 2026-11-27

- Dirección mantiene la lectura operacional habilitada y los mismos KPI comerciales confirmados que Administración. Este ajuste no modifica autorización, consultas, atribución, contratos económicos ni exportaciones.
- Cuando el summary operacional es válido y contiene evidencia utilizable, la interfaz de Dirección oculta los mensajes genéricos de provisionalidad. Los errores, bloqueos, fallback y avisos de cobertura incompleta permanecen visibles. Administración conserva su presentación anterior.
- La sección **Evolución mensual** se oculta para Dirección únicamente cuando no existe ninguna serie con valor numérico utilizable; los ceros numéricos reales siguen siendo datos válidos. Administración conserva el estado vacío existente.
- La bandera de Dirección se usa solo para presentación en la respuesta HTML. El servidor mantiene la comprobación `isAdmin() || isDirector()` al autorizar la lectura y clasificación operacional.

### Revisión de autorización compartida — 2026-11-30

La habilitación del Resumen e Intereses y de las pestañas de Comisiones no
modifica la fuente, filtros, atribución, cálculos, cierres ni exportaciones de
Campañas.

### Revisión de Resumen Ejecutivo mensual — 2026-11-30

El Resumen Ejecutivo solo reutiliza la inversión económica mensual de Google Ads
y Meta Ads mediante la evidencia y deduplicación ya vigentes. No modifica el
detalle, rankings, atribución, filtros ni exportaciones de este informe; una
fuente de plataforma sin cobertura se mantiene como no disponible.

## Ajuste correctivo de detalle y logos — 2026-12-09

El detalle de campañas muestra de forma permanente únicamente las filas que
superan primero `advertisingDetailRows()` y después
`commercialResultDetailRows()`. Se retiró el selector visual **Detalle** y su
estado activo; la clave legacy `campaigns.detailFilter.v1` se conserva solo
para que la limpieza de preferencias antiguas pueda seguir eliminándola. La
regla se aplica únicamente a la presentación del detalle: no muta el dataset
en memoria ni cambia KPI, rankings, gráficos, auditorías, exportaciones,
filtros generales, consultas o permisos. Las filas publicitarias elegibles
sin un resultado comercial numérico positivo confirmado permanecen fuera de
la tabla y la vista vacía conserva su mensaje existente. El botón **Filtro**
continúa gestionando exclusivamente las columnas y la regla se conserva al
ordenar o cambiar columnas, también en móvil.

El doble espaciado superior de la tabla se elimina retirando el margen de
`#campaignTables`; se conserva la separación de `20px` del título de la tarjeta
y el comportamiento responsive de las acciones de tabla.

La imagen de Google Ads mantiene su `alt` y fallback textual, pero ya no lleva
atributos HTML `width`/`height`; su CSS la presenta a `170px × 60px` con el
límite de ancho disponible. Meta Ads y ChatGPT conservan sus atributos HTML
`126px × 34px`, estilos y recursos actuales. El cambio queda acotado a la
presentación del informe de Campañas y no altera ningún contrato KPI, fuente,
universo o cálculo; por ello `Docs-Matrix-Impact: unchanged`.

## Informe multinegocio y selector de ámbito — 2026-12-14

Campañas incorpora un selector explícito business_scope con cuatro valores:
hr_motor, hr_new_cars, hr_renting y consolidated. La resolución se basa
únicamente en la identidad exacta (platform, account_id) registrada en
config/campaigns.php; no se asigna un negocio por el nombre de una campaña.
El registro conserva la identidad exacta de las cuentas, pero su presencia no
acredita por sí sola cobertura histórica. El backend normaliza una petición sin
business_scope a HR Motor; solo el valor explícito consolidated puede combinar
los tres negocios. Las cuentas nuevas no se activan ni se consideran cubiertas
por la existencia de una ejecución de otra cuenta:

| Ámbito | Meta | Google Ads |
| --- | --- | --- |
| HR Motor | 404401023373564 | 8747183148 |
| HR New Cars | 3255621857981389 | 5150085797 |
| HR Renting | 3623386994636303 | 4939488700 |

El consolidado reúne únicamente esas seis identidades y recalcula CTR, CPC y
coste por interés con los numeradores y denominadores agregados. Cada fila y
su exportación conservan el negocio real derivado de (platform, account_id).
HR New Cars y HR Renting exponen inversión, impresiones, clics, CTR, CPC,
Interests y CPL; no publican como certificados oportunidades, reservas,
ventas, compras, ROAS/ROI ni contratos. Los campos no aplicables permanecen en
null, no en cero, también en gráficos, funnels y rankings. La atribución de
Interests sigue usando su evidencia certificada y no inventa datos históricos.

La migración 2026_12_14_120000_add_campaign_business_scope_identity.php añade
account_id de forma aditiva a las atribuciones persistidas y a la tabla
operativa. La migración 2026_12_14_130000_add_campaign_scope_lookup_indexes.php
añade índices acotados para la consulta de atribución canónica y la consulta
operativa por cuenta. La lectura histórica usa una unión canónica uno-a-uno,
acotada también por plataforma, con campaign_attributions cuando la fila
antigua todavía no tiene cuenta; no ejecuta backfills, sincronizaciones ni
reabre cierres. La identidad de fila incluye cuenta incluso cuando el
consolidado agrega negocios.

La disponibilidad se verifica por cuenta publicitaria y por segmento abierto.
Los meses cerrados solo se consideran cubiertos si su snapshot certificado ya
contiene la cuenta solicitada. Una cuenta incorporada después del cierre queda
bloqueada para ese histórico y se muestra el aviso explícito; no se sustituye
ni se reescribe el snapshot. Su incorporación requiere un snapshot futuro
independientemente certificado o el procedimiento autorizado de cierre, fuera
de esta lectura.

El acceso a source=operational conserva el control existente para
Administración y Dirección. La publicación operativa sigue certificada solo
para HR Motor; los ámbitos nuevos muestran el fallback oficial y sus avisos
accionables. Todos los CSV de Campañas serializan valores y neutralizan
fórmulas de hoja de cálculo. La incorporación no modifica Comisiones,
permisos, cálculos económicos ni variables de producción.

### Revisión transversal de organización de comisiones — 2026-12-16

El panel mensual de organización y objetivos se limita al catálogo de
responsables, objetivos y evidencias de Comisiones. La ruta administrativa
compartida no lee ni modifica atribuciones de Campañas, sus cierres,
permisos, cálculos, exportaciones o fuentes operativas; las divergencias de
objetivos de Comisiones no se convierten en objetivos de Campañas.

### Aislamiento de la exportación ejecutiva de Delegaciones y preparación extraordinaria — 2026-12-18

La ruta añadida en `routes/web.php` solo sirve la exportación ejecutiva de
Comisiones → Delegaciones. No consume ni modifica fuentes, cálculos, permisos,
cierres o exportaciones del informe de Campañas.

Las rutas POST de preparación y aprobación extraordinarias pertenecen
exclusivamente a Comisiones → Delegaciones para noviembre de 2026. No añaden
acciones, fuentes, permisos, cierres ni datos al informe de Campañas.

### Aislamiento de la clasificación financiera VN/VO — 2026-12-21

La integración de comisiones financieras añade campos de staging local a
`SalesforceOpportunity` para la atribución VN/VO. No cambia la fuente, el
universo, los filtros, cálculos, cierres, snapshots, permisos ni exportaciones
de Campañas; el flag Salesforce permanece cerrado y no se ejecuta una
sincronización externa desde esta PR.
#### Impacto transversal de la gestión de comisiones — 2026-12-21

`routes/web.php` añade únicamente la ruta protegida de ajustes bajo el prefijo
de Comisiones. El informe de Campañas no consume esa ruta ni cambia sus
fuentes, cálculos, permisos, cierres o exportaciones.

## Integridad histórica de la atribución operativa — 2027-01

La atribución operativa mensual conserva ahora una huella de relaciones de
versión 2 calculada sobre el run fijado de Interests, las relaciones directas
del snapshot vigente y las Opportunities locales que corresponden a ese
universo. La huella no incluye el identificador de una ejecución global de
otro período: una sincronización de diciembre o enero no invalida noviembre si
las relaciones relevantes y sus campos comerciales no cambiaron. Un cambio
real de reserva, contrato, importe, eliminación, referencia directa o relación
bidireccional sí cambia la huella y exige preparar una nueva versión.

La disponibilidad sigue siendo fail-closed: las ejecuciones de Opportunities y
del snapshot directo deben estar completas y cubrir el cutoff del run de
Interests. El snapshot directo se limpia por retención en ejecuciones
posteriores, pero cada ejecución completada conserva la fotografía global
necesaria para reconstruir la huella mensual; si la última fotografía no está
completa, el run activo conserva sus filas y la lectura se bloquea, nunca se
presenta como cobertura completa.

Los runs históricos con la huella anterior se migran de forma compatible solo
cuando sus filas materializadas coinciden con la evidencia mensual actual;
entonces se registra `relationship_fingerprint_version=2`. No se reescriben
atribuciones, snapshots económicos ni cierres. La huella económica de meses
abiertos solo incorpora ejecuciones de plataforma cuyo período se solapa con
el mes consultado; los meses cerrados siguen dependiendo únicamente del
snapshot y sus revisiones aprobadas.

La migración aditiva
`2026_12_24_120000_add_relationship_fingerprint_version_to_campaign_operational_runs.php`
añade la versión de huella y el índice `(run_id,
inverse_opportunity_salesforce_id)` usado por la comprobación mensual. El
scheduler puede preparar y autoactivar el mes vigente únicamente con todas
las dependencias y cobertura completa habilitadas; una incidencia conserva el
puntero del último run activo. Esta validación local no ejecuta sincronizaciones
ni acredita por sí sola evidencia histórica que no exista en la base local.
