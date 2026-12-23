# Contexto técnico del proyecto

Actualizado: 2026-12-15.

## Cierre de revisión de Campañas multinegocio — 2026-12-15

La identidad de negocio requiere `(platform, account_id)` verificable. Las
atribuciones Salesforce sin cuenta permanecen sin clasificar incluso cuando
contienen UTM que sugieren New Cars o Renting; el ámbito omitido no las hereda
a HR Motor. Los snapshots económicos cerrados se validan por mes, plataforma y
cuenta, y un período con una cuenta faltante queda bloqueado sin alterar el
snapshot.

Los sincronizadores económicos de Meta y Google declaran `account_ids` en
`report_sync_runs.stats`. La lectura exige esa evidencia del run además de las
filas locales; los runs históricos que no la tienen no certifican cobertura.
New Cars, Renting y Consolidado muestran solo adquisición en gráficos, funnels,
rankings y exportaciones; HR Motor conserva sus métricas comerciales.

## Motor multinegocio de Campañas — 2026-12-14

Campañas resuelve el ámbito de negocio mediante el registro central
CampaignBusinessScope y la configuración config/campaigns.php. El backend
normaliza la ausencia de business_scope a HR Motor; solo consolidated explícito
combina HR Motor, HR New Cars y HR Renting. Los lectores de métricas,
atribuciones, auditoría, filtros, rankings y exportaciones filtran por pareja
exacta de plataforma/cuenta. La migración de identidad es aditiva: las filas
históricas sin cuenta se leen con fallback canónico acotado por plataforma, sin
backfill ni mutación de cierres.

El contrato de capacidades separa adquisición de resultados comerciales:
HR Motor conserva el comportamiento anterior; HR New Cars y HR Renting solo
exponen adquisición e Interests certificados; Consolidado agrega únicamente
las métricas comparables y recalcula sus ratios. Los campos comerciales no
aplicables son null/blanco en payload, gráficos, rankings y CSV; limpiar filtros
conserva el ámbito. La disponibilidad se verifica por cuenta: un snapshot
cerrado sin la cuenta solicitada bloquea explícitamente ese histórico y no se
reabre. La lectura operativa mantiene el acceso existente de
Administración/Dirección y solo publica provisionalidad para HR Motor. Los
índices de lookup de 2026_12_14_130000 reducen el coste de las consultas nuevas.
No se modifican Comisiones, permisos ni sincronizadores de producción.
## Identidad canónica económica y física de Comisiones (2026-12-14)

`CommercialCommissionFormulaConfigService` es la fuente central del catálogo
de identidades acreditadas de delegaciones y de las equivalencias económicas
explícitas. Rivas, Málaga Ortega, Málaga Almacha y Málaga Santa Bárbara
mantienen claves físicas independientes; `Malga` continúa siendo ambiguo.
La identidad física se resuelve por ID de Salesforce o por alias acreditado,
sin sobrescribir la evidencia bruta ni fusionar objetivos o cierres.

Las excepciones económicas y equivalencias de usuario se aplican por ID y
periodo, nunca por nombre. Desde noviembre de 2026 Jimmy tiene atribución
económica autorizada a Villarreal; Omar queda excluido con ambas cuentas;
Marian queda excluida con ambas cuentas desde octubre; y las dos cuentas de
Ernesto se consolidan en la identidad económica representada por la cuenta
primaria. La consolidación deduplica por `Opportunity.Id`, conserva los IDs
fuente y no altera la atribución física ni los históricos aprobados.

Los diagnósticos de Comisiones son read-only y permiten filtrar por
delegación, responsable, identidad, miembro, pendientes económicos,
conflictos de identidad e incidencias globales. La reconciliación expone
`Opportunity.Id` y la identidad económica representada para que las
incidencias sean auditables sin consultar Salesforce durante HTTP.

## Resultado operativo de Store Manager y entregas compartidas (2026-12-10)

La pestaña **Comisiones → Delegaciones** separa la atribución física de una
entrega de la pertenencia económica del comercial. Una entrega compartida se
cuenta una sola vez en la delegación física; el propietario y el participante
conservan sus delegaciones económicas. Si el participante pertenece a otra
delegación, se muestra como externo en el detalle, no entra en el equipo
económico de la tienda física y no genera allí incentivos, penalizaciones ni
bloqueo. La ausencia de ese participante en el roster de la tienda física no
es por sí misma una incidencia de adscripción. Las reglas individuales de
financiación y garantías de entregas compartidas permanecen sin cambios.

`DelegationManagerHistoryResolver::resolveOperational()` prioriza la identidad
de cierre histórica verificada. Un candidato histórico único o la última
observación actual inequívoca son provisionales y nunca mutan
`history_verified`; una rotación parcial es alerta de auditoría, no bloqueo
autónomo del resultado operativo. `StoreManagerTeamRosterService` compone el
roster operativo desde evidencia verificada, observaciones con identidad válida
y usuarios locales activos elegibles (`Compra/Venta`, `Comerciales Partner
Community` o `commission_appraiser`). El resultado operativo no es por sí mismo
certificable ni definitivo.

El dashboard expone estados y campos separados para subtotal parcial, total
operativo, certificación y total definitivo. El comando
`commissions:diagnose-store-manager YYYY-MM` es read-only y no materializa
objetivos. `SalesforceMonthlyUsersSyncService` rastrea en lotes los User ID de
propietarios y participantes compartidos existentes en la réplica local, sin
llamadas remotas por usuario durante el render.

## Cierre de auditoría del roster automático (2026-12-10)

La evidencia temporal mínima se amplió con
`commercial_delegation_snapshots.last_observed_at`: es el último instante de
observación real y no cierra una fila abierta. Un snapshot abierto solo puede
verificar un mes cerrado cuando esa observación alcanza el fin del mes; sin
seguimiento, con huecos o con origen histórico insuficiente queda provisional.
No se usa `User.CreatedDate` ni la delegación actual para certificar historia
de roster, delegaciones o responsables. Una excepción separada permite usarlo
solo como antigüedad económica de Comisiones cuando está configurado y aprobado
según la sección vigente de evidencia laboral.

`SalesforceStoreManagerRosterSyncService` valida que las migraciones de valor
bruto y última observación estén instaladas. Un esquema incompleto devuelve
`technical_failure/schema_missing`; `salesforce:sync-monthly-commercial` guarda
el estado independiente del roster, mantiene el run general como `completed`
para no bloquear esos informes, marca `stats.overall_status=partial` y devuelve
fallo para reintento, mientras continúa Leads, Tasks, Events y summaries. Las identidades, objetivos y filas
de roster se precargan por mes y se protegen con una transacción mensual para
evitar consultas N+1 sin eliminar comprobaciones de identidad o conflictos.

## Roster automático de Store Manager desde Salesforce local (2026-12-10)

La cadena mensual existente `salesforce:sync-monthly-commercial` sincroniza
primero `salesforce_users` y captura sus cambios en
`commercial_delegation_snapshots`. `SalesforceStoreManagerRosterSyncService`
consume exclusivamente esas réplicas y los objetivos locales; no consulta
Salesforce ni se ejecuta durante el render HTTP. Los snapshots conservan el
valor bruto de delegación en `delegation_source_value`, separado de la
normalización usada por Reservas/Ventas.

La evidencia automática se persiste en
`store_manager_commission_roster_members` con procedencia propia y una
identidad que incluye mes, tienda, User ID, inicio de cobertura y fuente. Las
filas manuales y automáticas pueden coexistir para auditoría; una ausencia
incremental no borra filas. Un intervalo abierto o incompleto, una
transferencia, una tienda ambigua (`Malga` incluido), una identidad local
ausente o una contradicción física deja la asignación provisional/pending.
Un usuario inactivo sigue siendo utilizable solo si existe evidencia histórica
que cubre el periodo. El propietario actual no certifica un mes cerrado.

El dashboard distingue miembros observados/verificados, estado local/global,
total local provisional y total definitivo. Solo intervalos con
`history_verified=true` pueden cubrir operaciones remunerables; los estados
provisionales son visibles para diagnóstico y nunca habilitan una liquidación.
Los cierres definitivos de Delegaciones protegen sus filas y no se alteran.
Las migraciones aditivas son
`2026_12_10_090000_add_source_value_to_commercial_delegation_snapshots.php`,
`2026_12_10_100000_allow_multiple_roster_sources.php` y
`2026_12_10_110000_add_last_observed_at_to_commercial_delegation_snapshots.php`.

## Resolución mensual operativa compartida (2026-12-01)

La habilitación mensual de Intereses/Leads y Campañas comparte
`MonthlyOperationalPeriod`, con meses canónicos `YYYY-MM` desde `2026-10` y
un mapa finito de aliases históricos (`october_2026` y `november_2026`). Las
allowlists se mantienen separadas por dominio:
`SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS` controla la selección HTTP de
Intereses y `CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` la lectura operativa de
Campañas. Los flags específicos de octubre/noviembre son compatibilidad
histórica; no existe compatibilidad para una variable mensual específica de
diciembre.

La allowlist es admisión, no disponibilidad. Los lectores requieren evidencia
local validada y punteros actuales; en Campañas, `prepared` permanece separado
de `active` y solo la activación revalidada mueve `active_run_id`. Punteros,
claves de proyección, runs de actividad, cutoffs y fingerprints económicos o
relacionales se comprueban antes y durante las lecturas/activaciones para
evitar servir una mezcla de revisiones. La selección de `2026-12` no implica
que exista evidencia activa de ese mes.

La implementación actual contiene una asimetría que debe conservarse como
hecho pendiente de aclaración: `ProjectOperationalInterestKpisCommand` y
`OperationalInterestCurrentAutomation` validan el mes compartido usando el
dominio de Campañas, mientras el controlador HTTP de Intereses consulta la
allowlist de Leads. Esta documentación no cambia esa decisión funcional. El
cambio no añade migraciones ni altera Comisiones, Stock, atribución oficial o
fórmulas KPI.

## Objetivos mensuales de jefes de tienda (2026-11-27)

El plan `october_2026` conserva octubre como referencia importada inmutable
para edición administrativa. Desde noviembre, `StoreManagerCommissionTargetService`
resuelve y materializa la herencia secuencial en
`store_manager_commission_targets` antes de que el dashboard o un snapshot de
Delegaciones use los objetivos. La materialización es transaccional, inserta
solo claves ausentes y conserva los valores propios de cada mes; los estados
`pending_approval` y `definitive` de Delegaciones no se completan
automáticamente.

La procedencia persistida distingue `imported`, `inherited` y
`admin_override`, con `source_month` cuando aplica. La migración aditiva añade
`store_manager_commission_target_events` para operación, actor, mes de origen y
valores anteriores/nuevos. La pantalla administrativa Coeficientes expone un
formulario separado para estos objetivos; el backend acepta únicamente valores
enteros por `store_key`, autoriza solo Admin y vuelve a comprobar el cierre
económico dentro de la transacción. Area Manager, el plan histórico de
Delegaciones, fórmulas, snapshots y otros informes permanecen separados. Desde
este delta, la resolución física del plan es contextual: IDs confirmados de
Rivas, Málaga Ortega, Málaga Almacha y Málaga Santa Bárbara prevalecen sobre
nombres desconocidos o ambiguos, pero un alias inequívoco de otra tienda
confirmada produce `contradiction`; `Malga` es ambiguo. Un ID Salesforce no
confirmado no se sustituye silenciosamente por un alias físico confirmado. Para
compras, el dashboard y el diagnóstico pasan el conjunto autorizado del mes y
permiten que un ID Salesforce no catalogado use solo un nombre histórico
normalizado que no corresponda a esos cuatro alias y coincida con una clave
autorizada; el ID original queda como evidencia y no se añade al catálogo. Las
altas posteriores a octubre pueden ampliar el conjunto autorizado solo mediante
`admin_override` auditado, y la materialización posterior hereda esas claves sin
alterar octubre.

## Atribución operativa de Campañas (2026-11-13, PR Draft pendiente)

`CampaignOperationalAttributionBuilder` consume lotes de la versión mensual
Interest UTM v2 y reutiliza el matching existente. El build deja un run
`prepared`; una CLI posterior lo activa y mueve un puntero separado por mes
tras revalidar fuentes dentro de la transacción. `campaign_operational_*` no reemplaza la
atribución oficial. El dashboard conserva la UI y añade `source=operational`
para administración y flags propios de Campañas, desactivados por defecto e
independientes de los flags provisionales de Interests. El dato publicitario procede
del cierre válido en octubre o de runs por plataforma en noviembre; los KPI
Opportunity requieren relaciones directas/inversas, snapshot directo posterior
al último run Opportunity, huella de referencias válida y cutoffs compatibles.
Octubre cerrado fija la versión y el contenido de su snapshot económico; una
sincronización publicitaria posterior no altera esa huella, una edición del
snapshot sí. La migración conserva sus tablas en `down()` para no borrar
evidencia durante un rollback de código.
El HTTP no descifra UTM ni consulta Salesforce. La validación de producción,
la latencia real y la activación quedan pendientes de autorización.

## Fuente operativa compartida y proyección KPI (2026-11-13, PR Draft pendiente)

- `OperationalInterestSourceReader` fija un run mensual activo de octubre o
  noviembre, su clave y puntero Task/Event; entrega solo almacenamiento local
  por lotes de 500 con revalidación de versión. Los siete valores originales
  de adquisición/UTM se descifran en memoria; `requireUtm` rechaza runs v1
  que nunca los materializaron. No constituye generación oficial ni conexión
  automática con Campañas o Reservas/Ventas.
- `OperationalInterestKpiProjector` es una preparación CLI separada para la
  pareja Interest/actividad. Reutiliza `decorateLead`, observa usuarios
  comerciales locales, materializa booleanos/nulos por clave HMAC y completa
  la cabecera solo tras controles de recuento, huella de usuarios, punteros y
  lease. HTTP une esa proyección al scope categórico activo; cobertura parcial
  de Task/Event mantiene indeterminada la ausencia de gestión para los
  potenciales afectados; `new_during_verify` puede aislarse por `WhatId`,
  otros motivos hacen indeterminada la ausencia globalmente.
- Octubre solo emplea esta fuente si existe run operativo activo propio; de
  otro modo permanece en la proyección administrativa previa. Flags/admin,
  `no-store, private`, prioridad de generación publicada y aislamiento de
  lectores económicos continúan vigentes. Los runs completados anteriores a
  las migraciones conservan contrato UTM v1 y no se reescriben. Los v1
  preparados/fallidos también mantienen v1 al reanudarse.

## Cobertura de actividad operativa (2026-11-13, PR #147 en revisión)

- `OperationalInterestActivitySync` guarda en la fila restringida
  `quarantined_at` y un código de motivo para identidades nuevas en la segunda
  lectura, ausencias y cambios de `WhatId`. El run cuantifica cuarentena y
  `coverage_complete`; los resúmenes HMAC incluyen solo filas verificadas y
  activas. Una ejecución parcial no desplaza una actividad completa compatible,
  pero puede exponer un subconjunto si no existe otra versión compatible.
- `OperationalInterestMonthlyReader` exige que la actividad completada apunte
  al run de Intereses activo; el estado administrativo separa puntero guardado
  (`pointer_recorded`) y fuente usable (`active`). El dashboard muestra la
  cobertura y califica los recuentos parciales como mínimos observados sobre
  la cohorte de Intereses, sin restringir la fecha de ejecución de actividades.
  HTTP no escanea filas de actividad ni consulta Salesforce.

## Fuente operativa mensual provisional de Interests (2026-11-12, en revisión)

- La extensión de actividad operativa fija un `source_run_id` activo y guarda
  observaciones Task/Event en runs, filas y resúmenes independientes. La
  relación se comprueba mediante `WhatId` y se agrupa con una clave HMAC por
  `(run_id, Interest.Id)` sin exponer el ID en el dataset HTTP. El puntero
  mensual `active_activity_run_id` referencia una ejecución completada y puede
  indicar cobertura parcial explícita; el lector exige coincidencia con el run
  de Intereses actual y vuelve a
  comprobar el puntero. Una versión nueva de Intereses no reutiliza la
  actividad previa. El snapshot local de calidad de delegación se liga a run
  y clave de proyección. Ambos son fuentes provisionales, no `F5` certificado
  ni publicación global. Las CLI de calidad y actividad son administrativas,
  sin scheduler.

- `OperationalInterestMonthlySync` reutiliza la consulta y el mapeo de
  `SalesforceInterestSyncService`, con meses civiles Madrid, cutoff de
  pertenencia por `CreatedDate`, `queryPages(..., true)` y dos lecturas
  paginadas por `Id`. Sus propias tablas `salesforce_interest_operational_*`
  separan puntero mensual, runs, filas admitidas e incidencias; no utilizan F2
  estricta, F2M, F5 ni `InterestGenerationStore`/puntero oficial.
- Los cambios de hash por ID conservan la última observación válida con
  categorías HMAC sin valores. Mapeos fallidos cuya pertenencia se conoce
  quedan en cuarentena. Pérdida de cobertura, identidad, página, lease o SQL
  impide la activación. Filas/checkpoints se confirman por lote; el puntero
  pasa atómicamente a un run completo y preserva la versión anterior en fallo.
- El dashboard administrativo de noviembre, tras flag y rol, prefiere la
  versión operativa activa si existe y usa el lector mensual estricto cuando
  aún no hay puntero operativo. Un puntero activo incoherente falla cerrado.
  HTTP solo lee resumen y proyección categórica versionada. La fuente oficial
  prevalece sin período explícito; otros informes no adoptan esta fuente.
  `verified_at` operativo significa presencia, nunca coincidencia de hash o
  certificación histórica. El scheduler permanece sin registrar.

## Staging local de revisiones mensuales de Interests

- `InterestMonthlyConsolidationService` consume IDs explícitos de F2M mensual
  y su F5 verificada, registra orígenes y referencias por Salesforce ID en
  `salesforce_interest_monthly_consolidation_*` y produce un manifiesto
  reanudable. La CLI `salesforce:stage-interest-months` es administrativa y
  solo local: no consulta Salesforce ni crea una generación global.
- El staging se mantiene separado de `InterestGenerationStore` y de
  `InterestGenerationReader`; no concede certificación, publicación o KPI.
  La integridad se revalida durante la operación, pero la cobertura global,
  hard deletes y simultaneidad F2/F5 siguen pendientes de evidencia.

## Publicación verificable y cierres de Campañas

- `CampaignOpenInvestmentWindow` toma `campaign_investment_closures` como
  límite de escritura para Meta, Google y atribución. Cierre/reapertura y
  escritores comparten bloqueo asesor MariaDB/MySQL; las lecturas históricas
  conservan snapshots aprobados. Un mes reabierto anterior a otro cerrado
  requiere un rango aislado autorizado.
- `CampaignPublicationReadiness` usa los `report_sync_runs` de Meta, Google,
  F2 y Opportunities, y el run del snapshot directo con huella de referencias.
  Los runs publicitarios deben cubrir el tramo abierto solicitado. El builder
  automático guarda linaje y rango de atribución; F2/Opportunity sin cambios
  materiales no fuerzan reconstrucción. Los manuales completos pueden servir
  como fuente; un build sin evidencia queda `unverified`.
- El refresco con `--store` solo publica un snapshot tras verificar fuentes,
  atribución y cobertura. El run de publicación guarda ID del snapshot, ID
  del build y fuentes. `dataset_cutoff_at` se acredita desde esa publicación
  para el período consultado o queda nulo; no se infiere desde la última fila
  de métricas. No hay consultas a proveedores en HTTP ni modificación de
  fórmulas o cierres aprobados.

## ROT-4 — Campañas con Interest como entidad de adquisición

- `/informes/campanas`, el builder y las auditorías consumen exclusivamente
  `salesforce_interests` activos. El período se basa en
  `functional_created_at`: persistencia UTC y límites de negocio
  `Europe/Madrid` convertidos explícitamente a UTC.
- La persistencia mantiene los nombres históricos `campaign_attributions` y
  `campaign_lead_attributions` por compatibilidad. Las filas ROT-4 usan
  columnas Interest explícitas y dejan `lead_id` y demás identidad Lead a
  `NULL`; las claves técnicas `leads_*` de payload son aliases temporales. Las
  filas Lead previas se conservan para rollback y no bloquean el claim ROT-4;
  ambas identidades pueden coexistir para una misma Opportunity.
- La relación exacta Opportunity↔Interest usa el servicio compartido y solo
  `both_match` autoriza atribución. El first touch por Account es una heurística
  distinta: compara exclusivamente IDs Account, aplica la precedencia de
  calidad existente y queda identificado con menor confianza. No utiliza PII.
- Status, tipo, fuente, UTM, procedencia, lifecycle y owner proceden del último
  F2. No existe fallback a Lead, Account o Contact para completar dimensiones
  Interest. La inferencia histórica Meta basada en campos Lead no se reproduce
  sin evidencia Interest equivalente. Solo `utm_campaign`, `utm_id` o
  `utm_content` admiten un Interest al universo Campañas; las procedencias
  genéricas se mantienen como contexto pero no crean campañas.
- `opportunity_relationship_status` conserva la evidencia CRM original y
  `opportunity_attribution_method` conserva por separado el método Campañas.
  First touch puede complementar estados no conflictivos sin reescribirlos;
  `contradiction` e `inverse_shared` no eligen ganador automáticamente.
- El builder fija y revalida el F2 y el contexto Opportunity↔Interest antes de
  publicar. La caché versiona IDs, status, cutoffs, disponibilidad y razón; una
  transición `running → completed` no puede reutilizar un payload degradado.
- `CampaignLeadSyncService`, su comando y `campaign_salesforce_leads` quedan
  aislados como infraestructura legacy/rollback y ya no forman parte del
  scheduler funcional. Google/Meta mantienen sus fuentes y Opportunity sigue
  aportando resultados. No existe consulta Salesforce en HTTP.

## ROT-3 — Reservas/Ventas con Opportunity como hecho e Interest como dimensión

- `/informes/reservas-ventas` mantiene Opportunity como hecho y resuelve portal
  en memoria por lotes. El lado directo procede del último run completed de
  `salesforce_opportunity_interest_directs`; el inverso procede del F2 local
  vigente. Solo la coincidencia exacta bidireccional `both_match` habilita
  `Interest.source`.
- La fotografía legacy `salesforce_opportunities.portal_resolved` no es
  autoridad ROT-3. Permanece disponible para compatibilidad histórica, pero
  ROT-4 ya no usa matching Lead como autoridad de Campañas.
- Direct/F2 se fijan y revalidan por ID, status y cutoff. Evidencia directa
  ausente o obsoleta degrada a reglas propias de Opportunity y queda explícita
  en data quality, sin fallback Lead ni error de negocio ficticio.
- Rendimiento comercial cuenta Interests activos de Venta mediante
  `functional_created_at` (persistencia UTC, mes Europe/Madrid) y atribuye al
  owner actual del último F2. No existe evidencia histórica del owner Interest.
  Las claves `leads` y `lead_to_reservation_*` son aliases internos de
  compatibilidad, no contrato para APIs futuras.

## ROT-2 — atribución CRM de Llamadas mediante Interest

- `/informes/llamadas` conserva Task como hecho, `Task.CreatedDate` como pivote,
  el universo CallObject y todas las reglas operativas. La única atribución CRM
  es `salesforce_calls.what_id = salesforce_interests.salesforce_id` exacta.
- Sync y reproceso cargan únicamente `salesforce_id`, `source` e `is_deleted`
  de los Interests referenciados por cada lote. No existe consulta Salesforce
  `FROM Lead`/`Interes__c`, lookup por WhoId, N+1 ni dependencia runtime F5.
- Task reconocido prevalece; `Interest.source` es fallback exclusivo del Task
  informado pero no clasificable. Lifecycle eliminado permanece auditable y
  no excluye la llamada. Owner y procedencia Interest no alteran identidad ni
  geografía operativas.
- La auditoría existente conserva una fila por Task y publica relación,
  lifecycle y provenance sin PII. La versión vigente es `2026-10-08.1` y el
  historial registra cambios funcionales derivados del Interest aunque no
  cambie la Task. Esa procedencia solo se afirma si cambia la huella Interest
  usada; otros cambios con Task estable quedan `local_classification_changed`.
  `exact_interest` requiere igualdad limpia de ambos IDs y una entrada
  incoherente queda `interest_mismatch` sin usar su source. La conservación
  `historical_preserved` es evidencia auditable, no participación Interest: la
  causalidad exige `exact_interest`, `interest_source_used=true` y cambio real
  en `portal_resolved` o `call_origin`. Overflow, su motivo, duración ajustada,
  equipo, delegación, zona, estado e inclusión no prueban por sí solos
  causalidad Interest.

## ROT-1 — dataset funcional Interest

- `SalesforceInterestDashboardDatasetService` mantiene separado el cutover de
  `SalesforceLeadDashboardDatasetService`. `/informes/leads`, Monthly
  Commercial y Executive consumen Interest; Campañas también ha rotado en
  ROT-4 mediante su propio contrato Interest, sin reutilizar el dataset Lead.
- Se conservan ruta, permiso `leads` y claves KPI legacy. Un render Interest
  exige F2 `completed` y F5 `completed` ligado al mismo run/cutoff; su caché se
  versiona con F2, F5 y usuarios comerciales. Salesforce solo se invoca en el
  pipeline programado F2 → F5, nunca durante HTTP.
- Los períodos de negocio se definen en `Europe/Madrid`; sus límites se
  convierten explícitamente a UTC antes de consultar `functional_created_at`,
  que se persiste en UTC. Los cutoffs se exponen en ISO-8601 con offset.
- La métrica ejecutiva técnica `leads` es una excepción deliberada al contrato
  operativo: solo necesita F2 estable y cuenta Interests activos, por lo que no
  consulta ni exige F5. Auditorías y dashboard operativo mantienen F2/F5.
- Las exportaciones de auditoría Interest iteran por cursor/chunks. La
  conciliación aplica primero el scope de autorización y después explica la
  exclusión funcional, incluyendo lifecycle eliminado.
- En F5, Task conserva una fecha civil: `ActivityDate` es su único día
  funcional y `CreatedDate` solo ordena Tasks del mismo día. Event usa el
  instante `StartDateTime`. Monthly Commercial deriva sus fechas y
  `fecha_analisis` en `Europe/Madrid`, convirtiendo límites a UTC únicamente al
  consultar `functional_created_at`.

## Autenticación de Informes y recuperación de contraseña

- El acceso real a Informes sigue siendo manual y basado en `ReportUser`; no se
  ha migrado al guard/broker estándar de Laravel ni se usa `App\Models\User`
  para usuarios de Informes.
- La recuperación de contraseña está desplegada y validada operacionalmente en
  producción. Requiere `QUEUE_CONNECTION=database` y un worker Laravel Queue
  dedicado (`laravel-informes-queue-worker`) consumiendo la cola `default`.
- La recuperación de contraseña usa rutas públicas propias, un Job Laravel
  cifrado (`ShouldBeEncrypted`) y una tabla dedicada
  `report_user_password_reset_tokens`. El endpoint HTTP solo valida, aplica
  rate limiting, encola el Job y responde con mensaje genérico; no abre SMTP ni
  consulta existencia de usuario. Los tokens se generan con fuente
  criptográficamente segura dentro del Job, se envían únicamente por Laravel
  Mail, y en base de datos solo se conserva `token_hash` SHA-256, nunca el token
  plano.
- Cada nueva solicitud activa invalida tokens previos no consumidos del mismo
  `ReportUser`. La creación se serializa con `lockForUpdate()` sobre la fila del
  usuario, sin locks globales. El consumo exige token no usado, no caducado,
  usuario activo y email actual coincidente con el hash de email guardado; un
  cambio posterior de email invalida el enlace.
- La expiración centralizada vive en `auth.report_password_reset.expire_minutes`
  y por defecto es de 60 minutos. La solicitud y el consumo aplican rate limit
  con claves que combinan IP y email/token hasheados.
- El cambio de password actualiza `password_changed_at`. El middleware de
  informes compara esa marca con la sesión, por lo que sesiones autenticadas
  antes del cambio se rechazan en su siguiente petición. La cookie remember ya
  queda inválida porque su HMAC incluye el hash actual de contraseña.

## Motor Ejecutivo V1

- `App\Services\Analytics\Executive\ExecutiveMetricRulesEngine` es el core puro
  de EXE-1. Evalúa métricas ejecutivas ya preparadas y es agnóstico de Leads,
  Reservas, Ventas o cualquier módulo futuro.
- El motor no realiza IO: no consulta BD, no usa Eloquent, Salesforce, HTTP,
  Mail, Cache, filesystem, IA, Request, rutas, vistas ni fecha actual.
- El baseline V1 exige D-7, D-14, D-21 y D-28. D-364 es referencia
  complementaria y no altera estado ni dirección. La versión de reglas publicada
  es `executive_metric_rules_v1`.
- La dirección queda definida sin tolerancia: actual mayor que baseline es
  `favorable`, igual es `estable` y menor es `desfavorable`.
- Los estados combinan banda porcentual y puerta absoluta por configuración. Una
  puerta no cumplida degrada al máximo nivel inferior válido o a `correcto`.
  `actual = 0` con baseline evaluable devuelve `critico/desfavorable`.
- `no_evaluable` conserva salud y reason codes, pero no genera alerta de
  negocio. El motor no infiere causas ni recomendaciones; esos campos permanecen
  separados y nulos hasta que exista evidencia o catálogo aprobado.
- `App\Services\Analytics\Executive\ExecutiveDailyDatasetService` es el dataset
  local de EXE-2 para la visión global V1 de Leads, Reservas y Ventas. Resuelve
  el último día cerrado en `Europe/Madrid`, referencias D-7/D-14/D-21/D-28,
  D-364 complementario y MTD hasta el mismo corte.
- EXE-2 reutiliza los servicios canónicos vigentes:
  `SalesforceInterestDashboardDatasetService` para la métrica técnica `leads` y
  `ReservationsSalesDashboardDatasetService` para Reservas/Ventas. `leads`
  cuenta únicamente `salesforce_interests` activos por `functional_created_at`,
  exige el último F2 `salesforce_interests/salesforce` estable y no consulta ni
  exige F5. No duplica thresholds de EXE-1 ni fórmulas de dashboards; la etiqueta
  visible «Leads» permanece por compatibilidad hasta una fase UX específica.
- La salida ejecutiva distingue `0` real de `null` por ausencia de cobertura,
  publica `data_health`, `day_complete`, `data_incident`, `coverage`,
  `source_cutoff` y un `engine_input` listo para EXE-1. No contiene PII ni IDs
  Salesforce y no realiza llamadas Salesforce, HTTP externo, IA, correo,
  scheduler o persistencia diaria.
- Para Reservas/Ventas, la cobertura base ejecutiva se acredita con
  `ReportSyncRun` del dataset `salesforce_opportunities` en modo `period` o
  `all_history` que cubra el rango; un run `modified` no cubre histórico y solo
  puede aportar frescura incremental. `updated_at` local de Opportunities es
  solo diagnóstico. `engine_input.data_health` y `engine_input.day_complete`
  dependen de `current` y D-7/D-14/D-21/D-28, no de D-364 ni del MTD.
- `App\Services\Analytics\Executive\ExecutiveSummaryService` compone EXE-3 para
  `/informes`. Ejecuta EXE-2 una vez, evalúa Leads/Reservas/Ventas con EXE-1 y
  entrega un payload de vista con métricas, alertas, salud agregada y metadatos.
  No crea rutas nuevas, no consulta Salesforce/HTTP, no usa IA, no envía correo
  y no implementa scheduler.
- El Resumen Ejecutivo V1 reutiliza la autorización estratégica existente:
  `ReportUserAccess::canViewReport($request, 'summary')`. Solo Administrador y
  Dirección pueden visualizar `/informes`; los roles operacionales conservan
  su redirección al primer módulo permitido.

## Reconciliación local Interest–Opportunity

- FOUNDATION-4A materializa una vista auditable y unidireccional basada
  exclusivamente en `salesforce_interests.inverse_opportunity_salesforce_id`.
  Presence/lifecycle se valida mediante el snapshot separado
  `salesforce_interest_opportunity_dependencies`, no contra la réplica legacy
  `salesforce_opportunities`. Produce una fila por Interest y solo consulta las
  Opportunities referenciadas. Salesforce ID es la única identidad.
- Cada run exige como fuente el último run FOUNDATION-2, que debe ser completed
  y conservar cutoff. El dependency run debe ser el último, completed, estar
  ligado al mismo ID/cutoff y cubrir cada referencia. Antes de publicar 4A se
  revalidan F2, dependency run y cobertura.
- El dependency sync siembra IDs distinct con SQL, acepta solo IDs REST
  alfanuméricos de 18 caracteres y usa queryAll en lotes máximos de 100.
  Materializa `active`, `deleted`, `missing` e `invalid`, sin PII, dimensiones
  comerciales o raw payload. Su coste depende de las referencias de Interest,
  no de las 42.634 filas Opportunity legacy.
- Relación (`no_inverse`, `inverse_unique`, `inverse_shared`) y presencia
  (`not_applicable`, `present_active`, `present_deleted`, `salesforce_missing`,
  `invalid_reference`, `present_unresolved`) son ejes separados para snapshots
  nuevos. `requires_review` es un
  indicador diagnóstico y no una declaración de cardinalidad o conflicto de
  negocio. Lifecycle de Interest también permanece separado.
- Las métricas `opportunities_present_active`,
  `opportunities_present_deleted`, `opportunities_salesforce_missing`,
  `opportunities_invalid_reference` y `opportunities_present_unresolved` cuentan
  resoluciones/referencias Interest→Opportunity, no Opportunities distintas.
  `distinct_opportunities_referenced` es la métrica explícita de Salesforce IDs
  de Opportunity distintos referenciados por el snapshot.
- Runs y detalle son propios; solo completed publica snapshot. Los detalles
  superseded se retiran por PK en chunks de 1.000 sin borrar métricas históricas.
  El comando es manual, no tiene scheduler ni consumidor funcional.
- Antes de automatizar F2→dependencias Opportunity→4A debe evaluarse un lock
  compartido o serialización equivalente; por ahora cada paso es manual, tiene
  lock propio y revalida su fuente antes de publicar.
- `salesforce_opportunities` no se amplía, no se rellena mediante
  `syncBySalesforceIds()` y no prevalece como autoridad secundaria. Sus runs 4A
  históricos permanecen auditables; su metadata nullable no clasifica nuevas
  resoluciones. El detalle nuevo registra evidence source dependency explícita.
- FOUNDATION-4B conserva separadamente la evidencia confirmada
  `Opportunity.HRM_Interes_Origen__c → Interes__c`. El snapshot directo consulta
  solo Id, lookup, lifecycle, LastModifiedDate y SystemModstamp mediante
  queryAll paginado con cutoff UTC fijo; no copia PII, payloads o dimensiones
  comerciales y no modifica `salesforce_opportunities`.
- La reconciliación 4A↔4B materializa una fila por Opportunity presente en
  cualquiera de las evidencias. Conserva el ID/cutoff del snapshot directo y el
  ID/run/cutoff Interest de 4A, y distingue `both_match`, `direct_only`,
  `inverse_only`, `contradiction`, `inverse_shared` y `unresolved`. Ningún lado
  sobrescribe al otro y una contradicción nunca se resuelve por heurística.
- El lifecycle Opportunity permanece separado como
  `direct_opportunity_is_deleted`, `inverse_opportunity_is_deleted` e
  `inverse_opportunity_presence_status`; diferencias debidas a cutoffs distintos
  son auditables y pueden requerir revisión, pero no se convierten en
  contradicción de identidad. No existe precedencia silenciosa entre 4A y 4B.
  La señal `requires_review` de F4A y sus estados missing/invalid/unresolved se
  conservan en 4B sin alterar la clasificación de identidad.
- El acceso de 4B a `salesforce_interests` queda anclado al run F2 exacto que
  declara 4A. Antes de leer y antes de publicar, el último run por ID de
  `salesforce_interests/salesforce` debe seguir completed y coincidir en ID y
  cutoff. Un F2 posterior running, failed o completed invalida la publicación.
- No se impone unicidad Interest→Opportunity: un Interest directo puede aparecer
  en varias Opportunities y una Opportunity puede tener varias referencias
  inversas. Solo Salesforce ID REST canónico es identidad. Runs y detalles son
  propios, completed es el único snapshot válido, el cleanup es chunked y los
  comandos siguen siendo manuales sin consumidor funcional ni scheduler.

## Evidencia directa Task/Event–Interest

- FOUNDATION-5 mantiene una fuente propia y separada de
  `salesforce_activities` y `salesforce_calls`. Materializa exclusivamente
  relaciones explícitas `Task.What → Interes__c` y
  `Event.What → Interes__c`; Salesforce ID es la única identidad y quedan
  prohibidas inferencias por WhoId, persona, owner, PII, Opportunity o cercanía
  temporal.
- La adquisición remota consta de una consulta queryAll paginada por objeto,
  filtrada mediante `What.Type = 'Interes__c'` y un cutoff UTC fijo. No usa
  `TYPEOF`, prefijos de ID ni lotes remotos por cada Interest. Los `WhatId` de
  cada página se deduplican y resuelven localmente mediante `whereIn` acotados.
- `resolved` acredita que el Interest existe en el snapshot F2 local;
  `interest_not_in_source` conserva una relación directa Salesforce cuyo
  Interest no está en ese F2; `invalid_activity_id` e
  `invalid_interest_reference` conservan evidencia no canónica sin matching
  alternativo. `interest_is_deleted` es nullable para no equiparar ausencia con
  lifecycle activo.
- Task conserva `ActivityDate` y `CreatedDate` por separado. Event conserva
  `StartDateTime` y `CreatedDate`. LastModifiedDate y SystemModstamp son marcas
  técnicas; FOUNDATION-5 no fabrica una fecha funcional ni almacena Subject,
  Description, nombres, payload o PII.
- Cada run registra el ID/cutoff del F2 más reciente, que debe ser completed al
  inicio y seguir siendo exactamente el último antes de publicar. Solo
  completed es snapshot válido; fallos preservan el completed anterior y el
  cleanup elimina detalle superseded por PK en chunks de 1.000.
- El comando es manual, sin scheduler, endpoints ni consumidores funcionales.
  FOUNDATION-5 prepara la fuente para ROT-1, pero no cambia informes ni KPIs.

## Dependencias Lead de Salesforce Interest

- `SalesforceInterestLeadDependencySyncService` construye una fuente local
  mínima y separada para cada migration origin y sus masters. No modifica
  `salesforce_leads`: las tablas propias conservan solo IDs, lifecycle y marcas
  temporales Salesforce, sin PII ni payloads.
- Cada run se ancla al ID y cutoff del run más reciente y estable de
  `salesforce_interests/salesforce`. La fuente se comprueba antes de construir y
  antes de publicar; una sincronización Interest concurrente invalida el run 3A.
- Origins se siembran con SQL bulk y se procesan como cola por PK, sin OFFSET.
  queryAll recibe como máximo 100 IDs REST canónicos de exactamente 18
  caracteres alfanuméricos por llamada y descubre masters recursivamente. Un ID
  de 15 caracteres se clasifica invalid sin consulta ni conversión. Estados
  finales: active, deleted, missing e invalid; pending no puede existir en un
  completed.
- Solo el último run 3A completed y ligado al snapshot F2 current puede alimentar
  FOUNDATION-3. Toda migration origin debe tener fila. Lifecycle y masters 3A
  prevalecen sobre legacy para ese Interest; Leads sin Interest siguen usando
  `salesforce_leads`. La evidencia queda materializada por run y resolución;
  `is_deleted` es false para active, true para deleted y null para
  missing/invalid.
- Publicación, parciales failed, cleanup por 1.000 PKs, lock y riesgo de SIGKILL
  siguen la política de FOUNDATION-3. El comando es manual y no tiene scheduler.
- Antes de automatizar F2→3A→3 debe evaluarse un lock compartido o mecanismo
  equivalente que serialice el pipeline. Esta deuda no cambia los locks locales
  ni el flujo manual actual.
- La certificación shadow del run 3A número 1, ligado al run F2 número 2688 y su
  cutoff `2026-09-29T11:28:13+00:00`, resolvió los 4 migration origins que no
  pertenecían al universo legacy: 3 activos y 1 eliminado. Se descubrió además
  1 master activo; no hubo missing, invalid, pending ni errores. La evidencia se
  obtuvo sin ampliar `salesforce_leads`.

## Reconciliación local Lead–Interest

- `SalesforceInterestReconciliationService` identifica exclusivamente mediante
  Salesforce ID. Para migration origins usa el snapshot FOUNDATION-3A; para
  Leads legacy sin Interest conserva `salesforce_leads`. Ambas fuentes son
  read-only y la salida vive en runs/resoluciones sin PII ni payloads.
- El snapshot se construye por cursor PK y chunks de 200. Una fila representa
  cada Lead y solo se añaden filas de tipo Interest para origen nulo o ausente.
  Las cadenas de master se cargan por fronteras en lote, con límite de 100
  saltos y estados explícitos para ausencia, self-reference, ciclo y exceso.
  El algoritmo mantiene conjuntos separados `loaded`/`expanded`, por lo que un
  master ya cargado también descubre su siguiente salto en una frontera batch.
- Solo las resoluciones asociadas a un run `completed` forman un snapshot
  válido. Un fallo conserva su parcial para diagnóstico bajo `failed`; al
  fallar otro run se elimina el parcial fallido anterior. Al completar un run
  se retiran todos los detalles superseded. Así coexisten como máximo dos
  snapshots detallados —completed vigente y failed reciente— y tras éxito solo
  uno. La limpieza recorre PKs en chunks de 1.000 y transacciones acotadas, sin
  OFFSET ni DELETE monolítico; protege por ID el run actual y, en la ruta
  failed, el último completed válido. El resto de runs finalizados son
  candidatos, incluidos completed residuales. El histórico agregado se conserva.
- La publicación precede al garbage collection. Si el cleanup posterior falla,
  el nuevo run continúa `completed`, su snapshot íntegro sigue válido y
  `cleanup_errors` registra el incidente sin detalle sensible. El siguiente run
  vuelve a intentar los restos superseded aunque su reconciliación falle.
- `has_conflict` procede de una única matriz: contradicción canónica, master
  inválido, origen huérfano, alignment `other` o vínculo todavía al origen
  cuando ya existe master resuelto. Ausencia de Interest, ausencia de migration
  origin y `no_current_lead` no bastan por sí solas para afirmar conflicto.
- La capa no valida Accounts, no infiere el universo `DuplicateReviewed__c`, no
  fusiona Interests por persona/Account y no tiene consumidores funcionales.
- La certificación shadow del run 3 produjo 1.059.486 resoluciones sobre
  1.059.421 Leads y 65 Interests. Los 4 migration origins quedaron `exact` con
  evidencia FOUNDATION-3A y `interest_origin_missing_lead=0`; 3 estaban activos,
  1 eliminado y uno tenía master directo. El único conflicto fue alignment
  `other`, conservado como hallazgo de integridad. `lead_merged=5904` coincide
  con 5.387 masters directos y 517 cadenas.
- Tras publicar el run certificado solo permaneció su detalle; el snapshot
  superseded fue retirado y sus métricas agregadas se conservaron. No existe
  scheduler ni consumidor funcional y producción permanece intacta.
- El máximo de dos snapshots detallados corresponde a rutas gestionadas. Un
  segundo fallo del propio cleanup puede exceder temporalmente esa cota sin
  destruir el último completed. Un `SIGKILL`, caída del host o terminación
  abrupta puede dejar un run `running` y su parcial hasta intervención
  operativa; FOUNDATION-3 no añade recovery automático ni scheduler.

## Sincronización local de Salesforce Interest

- `SalesforceInterestSyncService` mantiene una réplica read-only mediante
  bootstrap completo o incremental UTC por `SystemModstamp`. El incremental
  usa como watermark solo `source_cutoff_at` de un `report_sync_runs`
  completado, aplica un solape configurable y fija el límite superior al inicio
  de cada ejecución.
- Activos y eliminados se procesan por páginas. El endpoint queryAll aporta los
  eliminados confirmados; `SystemModstamp` se reserva como cursor/evidencia de
  borrado y `LastModifiedDate` mantiene su columna semántica independiente.
- Cada array se materializa antes de persistirse en chunks máximos de 200. El
  persister específico evita `upsert()`: precarga identidades/orígenes, usa
  `insert()` bulk para altas y actualiza cambios exclusivamente por PK local.
  Así ningún UNIQUE alternativo de MySQL puede seleccionar otra fila. Los runs
  fallidos no avanzan el watermark y los errores seguros pueden auditarse por
  run, fase y Salesforce ID sin almacenar SQL, bindings, tokens, SOQL ni
  payloads en logs. La FK local elimina la auditoría subordinada al podar el run.
- `salesforce_interests.raw_payload` aplica la política transversal vigente de
  dos meses: se anula el JSON, nunca la fila ni sus columnas normalizadas.
- El comando es manual y no está programado en scheduler. Esta capa no alimenta
  todavía ningún informe ni inicia reconciliaciones o cutover.
- La lectura real se certificó contra Salesforce SandboxRefreshed mediante
  OAuth `client_credentials` y un usuario técnico `Run As` de mínimo privilegio.
  `Interes__c` es consultable pero no permite create/update/delete para ese
  usuario. Los 26 campos requeridos, query estándar, queryAll y `Owner.Name`
  quedaron verificados; no hubo escrituras Salesforce. Los métodos genéricos de
  escritura del cliente no sustituyen esta barrera efectiva de permisos.
- El bootstrap full certificado fijó cutoff UTC
  `2026-09-28T14:31:28+00:00` y procesó 65 registros en dos páginas: 65 altas y
  cero cambios, eliminados, reactivados o errores. El run quedó `completed`, sin
  error y con watermark persistido. El primer incremental real cubrió
  `2026-09-28T14:26:28+00:00` → `2026-09-28T15:06:10+00:00`: los 300 segundos
  entre el watermark previo y el inicio certifican el overlap. Recorrió dos
  páginas sin registros modificados, terminó `completed`, sin error, avanzó el
  cutoff a `15:06:10 UTC` y mantuvo 65 Interests activos, ninguno eliminado y
  cero errores de sync. Quedan certificados full e incremental, watermark,
  overlap, query/queryAll, lifecycle, persistencia, auditoría y read-only.
- Históricamente, cuatro Leads referenciados por migration origin no estaban en
  `salesforce_leads`. FOUNDATION-3A confirmó mediante queryAll que existían en
  SandboxRefreshed —tres activos y uno eliminado— y los materializó en su fuente
  separada; el bloqueo quedó resuelto sin alterar el sincronizador de Interest ni
  el universo legacy.

## Foundation local de Salesforce Interest

- `salesforce_interests` representa de forma aditiva `Interes__c` mediante PK
  local y Salesforce ID externo. Es la fuente CRM de los informes rotados en
  ROT-1/2/3/4; las estructuras legacy se conservan únicamente para consumidores
  aún no rotados, compatibilidad o rollback explícito.
- La identidad analítica de persona se materializa en el propio Interest:
  Account prevalece sobre Lead y la ausencia se representa con `NULL`. No se ha
  creado una tabla Persona ni se utiliza teléfono, email o nombre como identidad.
- La fecha funcional se materializa como fecha de creación de origen con
  fallback a `Interes__c.CreatedDate`. El cálculo de persona y fecha está
  centralizado en `SalesforceInterestFoundationResolver::materialize()`. El
  evento `SalesforceInterest::saving` lo aplica a escrituras Eloquent como
  safety net. Toda escritura bulk debe invocarlo antes de `insert`/`upsert`, ya
  que esas operaciones no ejecutan eventos Eloquent.
- Las relaciones con Lead, Account, Product2 y Opportunity se conservan como
  Salesforce IDs sin FK locales. La foundation no incorpora acceso Salesforce,
  SOQL, sincronización, reconciliación ni cambios de dashboard.

## Autoridad Salesforce y lifecycle vigente

- El refactor técnico de campos Salesforce está desplegado. Leads resuelve
  fuente, canal, medio y delegación de forma independiente: el campo nuevo gana
  cuando no es null, vacío o whitespace; cualquier placeholder no vacío es
  autoritativo y el fallback conserva la prioridad legacy de cada informe.
- Campañas ROT-4 resuelve adquisición exclusivamente desde columnas canónicas
  del Interest y no aplica el antiguo gate Lead ni fallback UTM legacy.
  Llamadas ROT-2 usa `Task.WhatId → Interest` exacto. Reservas/Ventas ROT-3
  mantiene Opportunity como hecho y solo `both_match` habilita
  `Interest.source`. Los índices y resolvers Lead/PII legacy no participan en
  estas superficies rotadas.
- El lifecycle de Opportunities está reconciliado en producción.
  `query_all_deleted` representa borrado confirmado y se excluye de los
  consumidores dependientes de Opportunity; `presence_reconciliation_missing`
  es una ausencia diagnóstica y continúa reportable. Solo el mapper completo de
  `SalesforceOpportunitySyncService` puede reactivar una fila.
- El API Name real es `SystemModstamp`. Su valor se guarda exclusivamente en
  `salesforce_deleted_at` como evidencia técnica de modificación detectada, no
  como fecha contractual de borrado. `salesforce_last_modified_at` conserva la
  semántica de `Opportunity.LastModifiedDate`.
- Fase 7A y Fase 7B aportan herramientas históricas terminadas, pero no consta
  su ejecución. Esa operación pendiente no reabre el refactor de código.

## Resumen Dirección de Reservas / Ventas

- El Resumen separa Producción, Cohorte de creación y Estado actual. Producción
  imputa reservas por `reservation_date` y ventas firmadas no perdidas de tipo
  Venta/Cambio por `cv_signed_date`; la cohorte se fija siempre por
  `created_date` y muestra los resultados actuales de esas oportunidades.
  Tasación, otros tipos y tipo ausente no son venta producida, sin alterar el
  KPI legacy. Reservas vivas actuales de todas las fechas es contexto
  independiente.
- Los períodos usan `[start,end)` y publican metadata técnica aditiva de inicio,
  fin exclusivo y timezone, manteniendo las fechas visibles y las claves JSON
  legacy. El criterio temporal legacy no gobierna el Resumen, pero sigue activo
  en las pestañas de desglose.
- La deduplicación conserva vehículo + fecha de hito y fallback a Opportunity.
  Las clasificaciones contradictorias de una venta se excluyen y se auditan
  como incidencia, sin elegir por orden técnico. La auditoría JSON/CSV admite
  `cv_firmados_periodo` sin añadir PII.
- El dataset usa `reservas-ventas-dashboard-v7`; el catálogo de filtros une las
  dimensiones relevantes de Producción y Cohorte después de aplicar el scope
  de servidor. La identidad de caché usa fechas canónicas estables y el payload
  conserva sus límites técnicos exactos. No cambia la caché V4 de Rendimiento
  comercial.

## Rendimiento comercial de Reservas / Ventas

- Permisos vigentes: Administrador tiene lectura global, auditoría y edición del
  objetivo; Director tiene lectura global y auditoría con objetivo de solo
  lectura; Area Manager tiene lectura limitada en servidor a su zona, objetivo
  de solo lectura y sin auditoría. Los parámetros HTTP no amplían su ámbito y,
  sin zona configurada, recibe 403. No se amplía el acceso a otros roles.
- El objetivo es un único valor por mes aplicado individualmente a todos los
  comerciales evaluables; Zona, Delegación y Comercial no cambian el objetivo
  almacenado y solo Administrador puede editarlo.
- La mecánica retroactiva quedó validada satisfactoriamente en producción, en
  solo lectura y sin PII: una Opportunity permanece única y conserva su fecha de
  reserva original, el estado actual puede reclasificar el mes original como
  caída y excluirlo del cumplimiento, y la cancelación histórica permanece en
  el mes de `transitioned_at`. La comprobación valida la mecánica, no certifica
  todo el histórico.

- `CommercialPerformanceDatasetService` agrega cuatro meses de actividad local
  por fecha propia de Lead, Opportunity, reserva, firma y cancelación; la unidad
  es Salesforce User ID + mes, nunca delegación, y no altera la cohorte legacy.
- La evaluación mensual se resuelve después de agregar hechos: exige identidad,
  actividad real (Lead, Opportunity, reserva total, venta válida o caída) y
  asignación `observed` o `bootstrap_approved`. El roster sin actividad solo se
  conserva como exclusión auditable. La comparación de equipo y ranking usan
  exclusivamente esas filas evaluables, se preagrupan en memoria por delegación
  tras Zona/Delegación y antes de Comercial; Comercial solo limita las filas
  visibles. El cumplimiento global se expone en `universe`, separado de
  `summary`, e Incidencia de datos no se renderiza como comercial.
- El selector de Rendimiento comercial abre en el último mes natural cerrado de
  `Europe/Madrid`; el mes actual sigue seleccionable y se identifica en la UI
  como resultado provisional. Esta distinción es solo de presentación: objetivo
  completo, cumplimiento, semáforo, ranking y comparativas no se prorratean ni
  proyectan.
- La base cacheada usa `reservas-ventas-commercial-performance-base-v4` y no
  persiste objetos: `rowsByMonth` y calidad son arrays de escalares. Las
  Collections se reconstruyen en presentación, manteniendo
  `cache.serializable_classes=false` también con stores persistentes. La calidad
  se conserva por mes de hito/grupo y el payload público expone solo el mes
  seleccionado. Auditoría recibe Zona, Delegación y Comercial y los aplica en
  memoria tras atribución, antes de ordenar/paginar.
- `salesforce_opportunities` conserva lifecycle mediante `is_deleted`,
  `salesforce_deleted_at` y `deletion_detection_source`. El modelo aplica scope
  activo por defecto solo para `query_all_deleted`; una ausencia conciliada no
  equivale a borrado y continúa reportable. Solo el mapper completo del sync
  canónico puede reactivar una fila. Stock puede localizarla sin scope, pero no
  limpia lifecycle; invalida snapshots por borrado confirmado y mantiene
  `unchecked` una ausencia real de la réplica. Rendimiento excluye también
  transiciones pertenecientes a una Opportunity con borrado confirmado.
- `salesforce_opportunity_stage_transitions` materializa cambios demostrables de
  `OpportunityHistory` hacia Cerrada Perdida con estado de calidad; solo cuentan
  si la reserva no es posterior. `salesforce_opportunity_history_sync_intervals`
  acredita cobertura continua antes de devolver cero cancelaciones. El mes
  actual termina en el último cutoff diario certificado; meses cerrados exigen
  el mes completo. Una Opportunity local ausente invalida el intervalo para KPI
  y queda auditada, sin transformar la dependencia en cero. Durante el comando,
  los IDs locales ausentes se recuperan en lotes mediante el mapeo canónico de
  Opportunities y se reclasifican en la misma ejecución.
- `commercial_delegation_snapshots` mantiene intervalos observados por Salesforce
  User y un bootstrap de negocio distinguible (`business_bootstrap_2026_04`)
  desde 2026-04-01 cuando la primera asignación fiable carece de contradicciones.
  Bootstrap y observación son evaluables; los períodos sin intervalo completo y
  estable quedan no certificables. Los cambios abren una alerta operacional y
  nunca fuerzan una delegación mensual. El roster conserva comerciales sin
  actividad únicamente para explicar su exclusión; no forman parte del universo
  evaluable final. La captura periódica solo crea observaciones; el bootstrap se
  solicita una vez y de forma explícita con
  `--bootstrap-performance-history`. Auditoría y calidad distinguen
  `observed`, `bootstrap_approved` y `not_certifiable`, además de publicar por
  separado el inicio evaluable, observado y bootstrap.
  Una reejecución solo considera usuarios cuyo primer snapshot observado tenga
  el `observed_from` mínimo global de la fotografía inicial; altas posteriores
  se informan como `not_initial_cohort` y nunca se retroatribuyen.
- `commercial_performance_monthly_targets` materializa el objetivo efectivo al
  primer uso y distingue default congelado de edición explícita.
- El scheduler monitorizado ejecuta `salesforce:sync-opportunities --days=2
  --modified` a las 07:10 Europe/Madrid. Solo el sync mensual captura intervalos
  de delegación y su scheduler no ejecuta bootstrap. El sync refresca por ID usuarios conocidos que salgan del
  perfil comercial, mantiene su `IsActive` real y cierra su snapshot. Render,
  auditoría y filtros consumen solo tablas locales.

## Comisiones financieras

- `FinancialCommissionDashboardService` construye un unico universo mensual de
  Opportunities firmadas Venta/Cambio y deriva resumen por responsable,
  agregados por delegacion, detalle por Opportunity y diagnostico.
- El responsable financiero se identifica mediante claves estables de zona
  (`zona_carlos`, `zona_cristina`, `zona_irene`, `zona_nuria`). `OwnerId` sigue
  siendo el comercial propietario y no selecciona reglas financieras.
- Carlos/Cristina usan los tres bloques configurables. Desde 2026-06,
  Irene/Nuria usan exclusivamente `(comision financiera - descuento) * 0.005`.
- Una zona explicita desconocida no usa fallback: con impacto economico deja el
  payload no conciliado y bloquea exportaciones; sin impacto queda excluida y
  visible solo en el diagnostico autorizado.
- El sincronizador de Opportunities permite un unico reintento sin el email
  opcional de Account cuando Salesforce rechaza la consulta; nunca elimina
  campos financieros ni consulta Salesforce durante el render.

## SEO/Analytics

- `App\Services\SeoAnalytics` separa clientes HTTP, sincronización/persistencia
  y dataset de render. `GET /informes/seo-analytics` solo lee BD local y config.
- Search Console conserva agregados diarios exactos finales separados de
  rankings top 7/28/90 reemplazables. Desde ROT-5, Salesforce SEO proyecta
  exclusivamente el último F2 local estable: `salesforce_interests` activos con
  `medium = 'Orgánico'`, agrupados por `functional_created_at` en días
  `Europe/Madrid` y consultados mediante límites UTC. No consulta Salesforce ni
  altera las réplicas Lead/Interest.
- La proyección `seo_salesforce_organic_interest_daily_metrics` conserva en
  cada día el ID y cutoff F2 utilizado; el día máximo es el menor entre ayer
  Madrid y el día local del cutoff menos uno. El F2 se revalida antes de
  publicar y cualquier run posterior invalida el build de forma fail-safe.
- La serie vigente tiene identidad `salesforce_organic_interests` /
  `salesforce-organic-interests`. Tabla, snapshots, evaluaciones y reglas
  `salesforce_organic_leads` previas permanecen como histórico aislado. La
  rotación crea una nueva versión activa de reglas copiando umbrales sin
  reinterpretar el histórico.
- GA4 persiste `keyEvents` Organic Search/web como decimal, con totales ALL/ESP
  separados del detalle España por evento. Usa timezone de property, lag
  operativo y rolling refresh; nunca se suma con Interests Salesforce. Cada página
  Data API supera una quality gate de thresholding, data loss y sampling antes
  de que una ausencia pueda convertirse en cero. Sus strings `TYPE_FLOAT` se
  normalizan a escala 6 mediante aritmética decimal textual, sin redondeo ni
  conversión IEEE-754.
- Las fuentes se sincronizan por comandos independientes y scheduler monitorizado;
  cada cutoff visible procede del último `ReportSyncRun` completado. La
  disponibilidad de KPI exige además cobertura diaria local completa.
  Resumen/Tráfico usan el cutoff común mínimo; rankings usan el periodo propio
  de Search Console y su property configurada.
- Salud técnica está implementada como monitor acotado y persistido. El motor
  comparativo transversal persiste snapshots diarios SEO con D-7/D-14/D-21/
  D-28, mínimo 3/4 y D-364 opcional usando el cutoff propio de cada fuente. El
  Lote 6 mantiene esos hechos intactos y añade evaluaciones versionadas locales,
  configurables por Administrador/Director, sin scoring IA. SISTRIX AI permanece
  fuera. Contrato: `docs/ai/SEO_ANALYTICS.md`.

### Snapshots analíticos transversales

- `App\Services\Analytics\SameWeekdayComparisonEngine` es un core sin queries,
  modelos ni conceptos SEO. `same_weekday_v1` conserva ausencia distinta de
  cero y deja sin porcentaje las referencias cero.
- `analytical_metric_snapshots` es una proyección transversal e idempotente con
  rolling upsert, no un histórico append-only. SEO es el primer adaptador con
  seis métricas y properties aisladas mediante una identidad técnica y su hash
  SHA-256.
- `seo:build-analytical-snapshots --days=30` carga una serie por fuente local,
  hace rolling rebuild sin borrar historia y se ejecuta a las 06:15 Madrid.
  Estos snapshots quedan fuera de pruning hasta aprobar una política propia.
  El builder admite 1–90 días y su default operativo consume la configuración
  interna de 30; los comandos de ingesta mantienen su contrato separado de
  1–480 días y scheduler de 120.

### Evaluaciones analíticas SEO

- `AnalyticalEvaluationEngine` es un core transversal sin Eloquent, Request ni
  conceptos SEO. Recibe snapshot y regla resueltos y devuelve estado, dirección,
  banda y reason code cerrados.
- `analytical_rule_sets` y `analytical_metric_rules` conservan versiones
  inmutables; `analytical_metric_evaluations` mantiene auditoría por snapshot y
  versión. `seo_rules_v1` contiene exactamente seis reglas.
- Cada evaluación captura sus cuatro magnitudes factuales, evaluabilidad, motivo
  y fingerprint SHA-256. Una revisión rolling invalida temporalmente la unión
  visible hasta reevaluar; las señales históricas leen la captura, no el
  snapshot mutable. Recalcular solo timestamps o D-364 no invalida v1.
- La configuración vive en BD, no `.env`. Solo Administrador/Director pueden
  crear la siguiente versión; cada cambio exige motivo y reevalúa el estado
  actual sin reescribir el histórico.
- `seo:evaluate-analytical-snapshots` es local, idempotente y se ejecuta a las
  06:30 Madrid. El panel de señales limita la lectura a 30 días/50 filas y usa
  las properties actualmente configuradas.

### Correo ejecutivo SEO

- `SeoExecutiveDailyReportDatasetService` compone solo las seis comparativas,
  la frescura compartida de Search Console/Salesforce/GA4 y Salud técnica
  factual. No construye el dashboard descriptivo ni llama proveedores.
- Los destinatarios (1–10) viven en `seo_executive_email_settings`; solo
  Administrador/Director los gestionan. SMTP y remitente permanecen en `MAIL_*`.
- `seo_executive_daily_reports` congela un payload por fecha y
  `seo_executive_email_deliveries` aporta ledger idempotente individual. Un
  retry no reconstruye el contenido ni reenvía estados `sent`/`sending`. El
  retorno correcto del SMTP cierra la fase reintentable: si la confirmación
  local de `sent` queda incierta, el ledger conserva `sending` y requiere
  reconciliación manual.
- `seo:send-executive-daily-email` usa Laravel Mail síncrono, registra
  `ReportSyncRun` y se ejecuta a las 08:00 Madrid con lock de 30 minutos. Solo el
  fallo técnico del scheduler participa en `OperationalAlert`.

### Salud técnica SEO

- Un comando programado monitoriza únicamente Home, configuración estratégica
  y páginas del ranking local Search Console; no recorre enlaces ni infiere URLs
  de Stock.
- Robots y sitemap describen infraestructura y membership del conjunto
  seleccionado. Los checks HTTP diarios persisten hechos técnicos, no severidad
  analítica.
- Todo fetch usa allowlist exacta, host DNS ASCII canónico, todas las IP
  globales, proxy desactivado, pin `CURLOPT_RESOLVE`, TLS verificado y redirects
  manuales. La lectura streaming es acotada y un body parcial nunca acredita
  conclusiones negativas de noindex/canonical. El dashboard sigue leyendo
  exclusivamente BD/config y queda fuera del common cutoff.

## Design System de informes

- `resources/css/reports/design-system.css` define tokens `--report-ui-*` y
  primitives `report-ui-*` aislados del CSS legacy. Se carga antes del CSS del
  Application Shell y no contiene selectores globales de elementos o clases
  genéricas.
- Los componentes Blade visuales viven en `resources/views/components/reports/ui`.
  Son presentacionales, conservan el escape de Blade y no consultan datos.
- Los patrones analíticos compartidos viven en el mismo bundle: KPI strip, data
  panel, section header, tabla densa, tabs lineales, filter bar, highlight neutral
  y source status. No incluyen datos, comportamiento JavaScript ni taxonomías
  funcionales propias.
- Summary, SEO/Analytics y Reservas/Ventas consumen el Design System.
  OPS-1 migra Alertas operativas; Intereses, Llamadas, Campañas, Comisiones y
  Stock conservan deuda legacy para lotes propios.
- Los estados analíticos oficiales son `ok`, `observation`, `deviation`,
  `critical` y `not-evaluable`; cualquier clave desconocida usa el último como
  fallback seguro. El contrato operativo está en `docs/ai/DESIGN_SYSTEM.md`.

## Application shell de informes

- Las paginas autenticadas de informes y administracion usan el componente
  Blade anonimo `x-reports.app-shell`. El componente centraliza `head`,
  branding, topbar, usuario, logout, sidebar y contenedor de contenido; cada
  pagina aporta titulo, modulo activo, clases de `body`, assets y contenido.
- `resources/css/reports/app-shell.css` consume los tokens compartidos y mantiene
  la estructura responsive. No existe modo oscuro todavia. El contenido analitico
  no recibe un `max-width` global; los limites de lectura deben seguir siendo
  especificos de cada pagina cuando sean necesarios.
- `resources/js/reports/app-shell.js` gestiona exclusivamente la sidebar. En
  escritorio persiste el estado abierto/cerrado en `localStorage`; en movil es
  un drawer superpuesto. Los fallos de almacenamiento se ignoran de forma
  segura y no existe estado de navegacion en servidor.
- `resources/views/partials/font-assets.blade.php` resuelve el CSS de fuentes
  desde `public/build/fonts-manifest.json`, valida que la referencia sea un
  asset CSS compilado existente y omite el enlace si el manifiesto no es
  legible. El parcial lo consume el `app-shell` compartido por las seis áreas
  de informes y por las pantallas de autenticación; no es una fuente de KPI.
- La navegacion se resuelve en servidor mediante `ReportUserAccess` y se
  materializa una sola vez por request. Ocultar un enlace no sustituye al
  middleware o control de autorizacion de la ruta.

## Operación transversal

- GitHub Actions es la CI canónica: PHP 8.4, Composer bloqueado, audit runtime
  `composer audit --locked --no-dev`, SQLite de testing, suite, Pint, Vite,
  verificación de assets y `git diff --check` con permisos de solo lectura.
- `.nvmrc` y `actions/setup-node` fijan Node.js `22.12.0` para compilaciones
  reproducibles. `public/build` y sus manifests son artefactos versionados;
  producción no dispone de Node/npm y despliega exclusivamente el conjunto
  construido y validado que llega por Git.
- Las APIs internas entrantes usan credenciales de entorno identificables por
  integración/versión, rate limit por integración y audit log diario sin body.
- `OperationalAlert` centraliza alertas técnicas deduplicadas visibles solo a
  administradores. No se usan email, Slack, SMS ni Salesforce como canales.
- `reports:prune-transversal-data` es la única entrada de retención de datos:
  chunks, dry-run e índices dedicados. Solo anula los ocho payloads sin lecturas
  funcionales. Los cinco payloads aún consumidos quedan bloqueados y documentados.
- `/up` es liveness, no readiness de dependencias.
- En producción, Laravel está detrás de terminación TLS y solo confía en `X-Forwarded-*` de las IP/CIDR declaradas en `TRUSTED_PROXIES`. El proxy debe enviar `X-Forwarded-Proto: https`; no se usa confianza global ni `forceScheme`.

## Convenciones de exportación auditada

- Los CSV con valores compuestos deben usar `App\Support\CsvValueSerializer`;
  no deben pasar arrays u objetos directamente a `fputcsv`.
- Las exportaciones voluminosas deben escribir directamente al stream mediante
  cursor o lotes, con ámbitos resueltos en servidor antes de producir filas.
- KPI, JSON de auditoría y CSV deben consumir la misma resolución de cohorte o
  de evento, según la semántica temporal explícita de la métrica.
- Los CSV estándar de auditoría no deben seleccionar datos personales que no
  sean imprescindibles para explicar la métrica.
# Comisiones: cierres y responsables temporales

Los cierres económicos de Comisiones son independientes para `commercials`, `delegations`, `area_manager`, `financials`, `call_center` y `contact_center`. Los responsables de delegación se sincronizan en `salesforce_delegation_manager_history`; el dashboard nunca consulta Salesforce bajo demanda.

## Evidencia laboral Salesforce para Delegaciones (2026-12-09)

El plan de jefes de tienda usa una resolución explícita y aditiva de la fecha
laboral de `User`: `SalesforceUserEmploymentDateFieldResolver` llama a
`SalesforceClient::describe('User')` y considera candidatos ordinarios los
campos accesibles de tipo fecha con señales de empleo/inicio. Un candidato no
es aprobación empresarial: el API name debe ser confirmado por negocio y
coincidir con `SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD`; solo entonces el
estado es `approved` y el sincronizador mensual incluye el campo exacto en su
SOQL. `CreatedDate`, login y actividad no entran en esa detección semántica. La
excepción vigente desde `2026-11-01` permite configurar literalmente
`CreatedDate` solo cuando `describe('User')` confirma un campo exacto, accesible
y `date`/`datetime`; no se adivinan otros API name. La evidencia se persiste en
`salesforce_users` con fecha, API name, procedencia, instante y estado; el
modelo la oculta por defecto.

En la excepción, la procedencia es `salesforce.User.CreatedDate` y el valor se
normaliza a fecha civil `Europe/Madrid`. El SOQL evita duplicar el campo y los
estados de ausencia/invalidación dejan la componente pendiente. La excepción
solo alimenta antigüedad y penalización de Comisiones → Delegaciones; no
reescribe `salesforce_delegation_manager_history`, snapshots o roster, no
certifica responsables y no cambia los otros informes ni la fórmula existente.

La migración `2026_12_09_120000_add_employment_evidence_to_salesforce_users_table`
es aditiva. El corte de negocio es `2026-11-01`: noviembre y meses posteriores
no hacen fallback a `hr_employment_dates`; los meses anteriores mantienen la
compatibilidad histórica. El sincronizador refresca directamente los User ID
del roster y del histórico; si falta la identidad en la réplica, queda
pendiente. Si una ejecución posterior es ambigua, inaccesible o inválida,
conserva la última fecha válida para auditoría pero no la reutiliza mientras el
estado no sea `approved`. La UI y el XLSX muestran la fecha/API name/fuente
solo con `ReportUserAccess::canAudit()`; el estado de evidencia queda local para
el cálculo y la auditoría, y puede mostrarse por separado un estado de
presentación. Una fecha futura es
`pending_future`, no penaliza y no permite certificar. Cierres y snapshots no se
reescriben.

El builder de Delegaciones separa incidencias globales de fuente de las locales,
deduplica compras por tasación e identidad física mediante una resolución
compartida con el diagnóstico, conserva la normalización de Palma/Mallorca en
la clave canónica `palma` y ofrece un diagnóstico read-only. La resolución
mensual recibe también las claves de objetivos autorizadas: un ID Salesforce de
15/18 caracteres que no esté catalogado puede recuperar una denominación
histórica inequívoca solo cuando coincide con una de esas claves y no es uno de
los cuatro alias físicos confirmados. La identidad original se conserva para
deduplicación y auditoría; no se registra un ID nuevo como confirmado. La resolución
agrupa todas las oportunidades de una tasación antes de filtrar evidencia
incompleta; una sola fila pendiente retira toda la tasación del conteo y
conserva la evidencia de todas las Opportunities. Los conflictos entre tiendas
y las contradicciones ID/nombre bloquean el total y conservan la evidencia en
`purchase_conflict_evidence`/`conflict_evidence`; no se resuelven por conjetura
ni por `delivery_store`.
Ese diagnóstico separa otras tiendas configuradas de desconocidas, no certifica
datos productivos ni ejecuta sincronizaciones; la conciliación real de Palma,
el roster productivo y la aprobación/configuración empresarial del campo
Salesforce permanecen pendientes.

## Capa operacional OPS-1 (2026-10-15)

- OperationalTaskCatalog concentra comandos, argumentos fijos, cron Madrid, márgenes, riesgo y permiso manual. routes/console.php registra wrappers operations:run manteniendo los mutex previos.
- operational_task_runs es el ledger común; operational_task_states tiene punteros al último run/éxito/fallo y reserva activa. Las transacciones con bloqueo de fila coordinan scheduler y Queue sin depender de TTL de caché.
- Admin solicita por POST/CSRF una clave y confirmación; ExecuteOperationalTask usa conexión database operations, cola operations, un intento y timeout 14400 s; retry_after 14700 s. El worker default permanece separado.
- La reserva comienza al encolar. Una solicitud manual de más de 15 min no se ejecuta; el worker revalida admin activo. Un proceso con terminación incierta conserva su reserva. Liberación CLI exige verificación humana previa.
- operations:check-health consulta evidencia cada cinco minutos. El panel solo lee punteros y 25 ejecuciones por página; no llama a integraciones. No existe prueba externa de vida del propio cron.
- Stdout se descarta; solo se retienen flags para omisiones documentadas SEO/Ads y fallos parciales Ads. Errores operacionales usan mensajes constantes. Los ledgers de fuentes/readiness siguen independientes.
- Retención transversal incorpora runs terminales de más de 90 días conservando reservas, evidencia apuntada e incidencias abiertas. El actor se conserva como identificador numérico histórico.

### Semántica operacional tras revisión 41c1e7a

El monitor finaliza como success (0), unhealthy (5: evaluación con incidencias)
o failed (1: fallo técnico). unhealthy no acredita éxito de tareas ni actualiza
last_success_id. operational_task_states añade last_completed_id y fecha persistente
monitoring_started_at; la primera exigencia usa la primera ocurrencia futura más
margen, sin reiniciar observación existente. Recuperaciones reconcilian solo una
tarea. operational_task_releases registra de forma transaccional las intervenciones
CLI confirmadas, con motivo cerrado, momento y principal OS cuando es verificable;
la identidad humana no se infiere del entorno. No cambia el catálogo ni Queue.

### Actualización OPS-1 del 19/10/2026

PR #78 integrado; infraestructura y bootstrap F2/F5 verificados por el operador,
con evidencia detallada en operaciones-produccion.md (no inspección de Codex).
Worker Docker OPS independiente del default: conexión/cola operations, proyecto
informes-ops. Correctivo local: flag CLI --scheduler solo para el monitor programado,
traduce unhealthy/5 completo a 0 técnico sin cambiar ledger ni checker directo.
La finalización auditada propaga sus fallos. Sin cambios de datasets, horarios,
permisos o UX; certificación de host/reinicio/timeout largo sigue pendiente.

## Aprobadores por scope de Comisiones (2026-10-19)

La asignación administrativa vive en commercial_commission_approvers (seis filas únicas) y sus cambios en commercial_commission_approver_events. ReportUserAccess::commissionApprovalScopes / canApproveCommissionClosure centralizan la resolución por request. configured_at nulo conserva legacy; asignación explícita con usuario ausente/inactivo bloquea. Esta identidad administrativa es independiente del rol mínimo del informe y de los permisos de gestión económica. El partial closure-approval permite aprobar snapshots desde la vista normal y la del auditor, sin conceder detalles adicionales.

## 2026-10-23 — Metadatos operativos actuales de Campañas (Fase B)

Una tabla independiente `campaign_current_statuses` mantiene estado publicitario por plataforma/cuenta/Campaign ID textual. `CampaignCurrentStatusService` comparte clientes Meta/Google, reutiliza `report_sync_runs` para auditoría por cuenta y el catálogo operacional para reservas/ejecuciones. `campaigns-sync-current-status` queda deshabilitada salvo activación explícita de `CAMPAIGN_CURRENT_STATUS_ENABLED`.

La metadata `current_status` se une por lote después de la caché económica en summary.campaigns/items; no entra en CSV ni sustituye campos históricos. TTL de 24 horas con degradación conservadora ante intentos posteriores o códigos desconocidos. La sincronización escribe solo inventario operativo y su auditoría; métricas, atribuciones y cierres están aislados. Los detalles y límites están en [informe](../informe-campanas.md) y [runbook](../operaciones-produccion.md). Los formateadores numéricos de Campañas se agrupan explícitamente, sin modificar convenciones de otros informes.

## 2026-10-28 — núcleo de generaciones Interests (PR #92)

La fuente Interest se almacena en versiones inmutables compartidas, pertenencias
por generación y puntero único publicado. `InterestGenerationStore` implementa
preparación por bloques, deltas, cuarentena cifrada, certificación F2/F5 y
publicación transaccional con comparación de base. `InterestGenerationReader`
es scoped y fija las lecturas; no hay importación automática de la tabla legacy.
El watermark certificado avanza solo al publicar. F5 se asocia al candidato
exacto y conserva detalle de generaciones anteriores. La inicialización usa CLI
con autorización de lectura, revisión independiente y aprobación explícita.
Esta arquitectura está implementada en revisión, no desplegada ni habilitada
para producción; subsisten bloqueos de rendimiento/regresión/conciliación.
[Esquema, límites y procedimientos](../salesforce-interest-generations.md).

### Revisiones de inventario mensual aislado

`InterestMonthlyRecoveryService` conserva revisiones inmutables por período
funcional mensual y cutoff efectivo UTC. La pertenencia se limita por
`CreatedDate <= cutoff`, pero la réplica sigue conteniendo el estado actual de
Salesforce: no se filtra `SystemModstamp` ni se obtiene una versión histórica
del contenido. Por ello `month_closed_at_cutoff` no habilita certificación
`as-of`, publicación global ni consumidores oficiales. Una revisión nueva sólo
puede seguir a otra `completed` y con cutoff posterior; las anteriores se
conservan. El lector administrativo fijo de octubre permanece separado.

### Proyección administrativa mensual validada

`MonthlyInterestProvisionalReader` materializa una proyección administrativa por
recuperación mensual y revisión, con alcance `monthly_recovery_<id>`. Una
validación CLI explícita o el comando operativo autorizado exigen F2, F2M y F5
terminadas/verificadas y sus
manifiestos correspondientes; HTTP sólo lee la proyección con clave y revisión
vigentes, sin escanear journals. Las mutaciones autorizadas invalidan la revisión
en su transacción y el SQL directo requiere revocación y revalidación manual.
La revisión visible es la más reciente `completed` que tiene una proyección
validada; una F2 posterior sin F2M/F5/proyección no desplaza la anterior. Si la
última evidencia validada se invalida, la lectura falla cerrada en vez de
retroceder a otra más antigua. El comando operativo construye la proyección
antes de informar finalización.
La primera exposición configurada es noviembre de 2026, sujeta a flag apagado
por defecto y administrador; no publica ni sustituye `InterestGenerationReader`.
La proyección mensual reutiliza el componente de propietarios observados de
octubre (HMAC de User ID, nombre cifrado e intervalo de delegación al fin
funcional), con períodos visibles enumerados y sujetos a su flag. La captura
autorizada de un cambio relevante de delegación invalida transaccionalmente la
evidencia mensual afectada.

### Proyección administrativa aislada de octubre de 2026

`October2026ProvisionalInterestReader` valida journals mensuales aislados y
materializa una proyección categórica versionada en
`salesforce_interest_october_provisional_projection_rows`. El lector HTTP
`October2026ProvisionalInterestDashboardDatasetService` sólo consulta esa
proyección ligada a su `projection_key` y revisión de integridad; nunca lee
F2/F2M/F5 al servir el dashboard. Es un módulo administrativo aislado y no
extiende `InterestGenerationReader`: una generación publicada conserva
precedencia, y la proyección no se convierte en publicación ni en fuente de
otros informes.

## Integridad de identidades de delegación de Stock (2026-11-16)

`stock_delegations` distingue raíces operativas (`merged_into_id IS NULL`) de
filas históricas fusionadas. `StockDelegationConsolidationService` es la única
ruta funcional autorizada para escribir esa relación; conserva las filas y
reasigna referencias sin cambiar fórmulas de Stock. La FK protege el destino;
triggers protegen el autoenlace en MySQL/MariaDB/SQLite y PostgreSQL usa
`CHECK`. Destino raíz y ciclos multirregistro se validan bajo transacción y
bloqueo de filas. No debe asumirse que SQL impide por sí solo todos los ciclos.

El scope `operational` es explícito, no global, para que reparación y auditoría
puedan inspeccionar las filas históricas. El resolver sigue la raíz fusionada y,
en la ventana previa a la reparación, prefiere una fila canónica ya existente
sin apropiarse silenciosamente del Salesforce ID único del duplicado.

Los escritores de identidad/asociación/capacidad comparten
`StockDelegationMutex` antes de sus transacciones: vehículos Salesforce,
snapshots de ventas que resuelven tienda, consolidación, importación y edición
manual. Requiere un cache lock store compartido entre réplicas y falla cerrado
con stores locales. El sync diario conserva el orden lock exterior → mutex de
Stock. Esta convención es propia del dominio y no bloquea el resto de informes.
## Plan provisional de jefes de tienda (octubre de 2026)

El plan `october_2026` se construye en
`CommercialCommissionDashboardService` sobre objetivos persistidos, entregas,
compras físicas elegibles y deduplicadas por `purchase_appraisal_id`, reseñas
del endpoint interno, histórico local de responsables, fechas RR. HH. y roster
histórico de equipo. Las entregas compartidas se cuentan una vez en el volumen
físico de tienda y se exponen como contadores individual/compartido; quedan
fuera de los incentivos económicos individuales. La adscripción del equipo se
separa de la actividad y se guarda en
`store_manager_commission_roster_members`; cada operación debe caer dentro de
la cobertura `[coverage_from, coverage_to)` y los solapamientos contradictorios
del mismo usuario bloquean el componente.

`commissions:import-store-manager-roster` valida evidencia auditable por defecto
sin escribir; `--apply` exige y persiste `--imported-by`, rechaza conflictos y
protege periodos definitivos. No se ha acreditado la fuente externa autorizada
ni una ejecución productiva. Sin evidencia verificada el dashboard puede
mostrar componentes observados, pero el total y la certificación fallan
cerrados. La financiación individual usa `financial_commission`, y la
aprobación valida un snapshot congelado con objetivos/fuentes, 34 identidades
de tienda en octubre, subtotales por usuario, contadores coherentes,
componentes y conciliación matemática. El plan permanece provisional por falta
de evidencia externa autorizada; el código conserva el flujo de aprobación
para un snapshot íntegro, pero esta revisión no importó datos ni aprobó
octubre.

### Integridad residual del plan y procedencia congelada (2026-11-23)

Las entregas físicas se resuelven contra el conjunto autorizado del mes por
clave canónica y nombre normalizado. Un valor vacío, desconocido o ambiguo se
conserva como incidencia bloqueante con su Salesforce Opportunity ID y no se
redirige al propietario ni a otra tienda. Como `cv_signed_date` solo contiene
fecha, una operación se atribuye al roster únicamente si el día completo
`[00:00, 00:00 del día siguiente)` queda contenido en `[coverage_from,
coverage_to)`.

La evidencia de roster requiere una identidad local única y nombrada en
`salesforce_users`; la ausencia, ambigüedad o discrepancia deja el componente
pendiente incluso si el ID tiene formato Salesforce válido. El actor que
ejecuta la importación se identifica mediante `report-user:<id>` verificable,
separado del `recorded_by` que documenta quién registró la evidencia.

El snapshot de Delegaciones conserva el conjunto completo de objetivos y su
procedencia. La aprobación valida ese contenido contra los objetivos
autorizados del periodo y, para octubre de 2026, contra el CSV de referencia
versionado con SHA-256, 34 tiendas y totales 907/499. No se fija 34 para meses
posteriores: cada mes debe usar su propio conjunto persistido y congelado.

## PR #150 — CI y reparación auditable de identidades Stock (2026-11-30)

`StockDelegationConsolidationService` comparte el análisis entre `dry-run` y
`--apply`: informa destino, orígenes, conflictos, referencias en las cuatro
tablas de Stock, alertas operativas y operaciones pendientes sin escribir en
modo simulación. La aplicación conserva filas históricas, reasigna referencias
de forma transaccional y reconcilia alertas; no cambia las fórmulas ni los
consumidores KPI. Rivas y Villarreal siguen las reglas canónicas existentes y
Málaga Santa Bárbara mantiene su identidad independiente.

Los workflows comparan Pint con referencias válidas específicas del evento y
rechazan referencias ausentes; el dispatch manual exige un número de PR y
confirma la cabeza mediante la API. `stock-mariadb-10-6` valida la migración y
el mutex entre procesos con una base efímera dedicada. La prueba es opt-in
fuera de CI y no acredita datos productivos. La preparación de esos servicios
usa root solo dentro del contenedor efímero para crear los triggers; MySQL 8.4
activa `log_bin_trust_function_creators` únicamente en ese contenedor y las
pruebas posteriores usan el usuario de aplicación. Producción requiere una
cuenta de despliegue y privilegios aprobados por DBA. Las fechas obligatorias
de alertas operativas, histórico de responsables, `campaign_operational_runs`
y evidencia de entregas usan `DATETIME` explícitos para mantener compatibilidad
con MariaDB 10.6 estricto.

### Recuperación de migraciones parciales de Stock (2026-11-30)

Las migraciones de identidad de `stock_delegations` pueden encontrar una
aplicación parcial del DDL. La migración de `merged_into_id` es idempotente y
autoverificable: inspecciona columna, FK, índice y guards, crea únicamente lo
ausente y rechaza definiciones incompatibles sin sustituirlas. Nunca se debe
marcar manualmente una migración como aplicada. La reversión solo procede con
componentes completos y compatibles; en producción no se revierte después de
que existan fusiones.

El contrato de compatibilidad de esta ruta se prueba en jobs aislados
`stock-mysql-8-0` (MySQL 8.0.46) y `stock-mariadb-10-6` (MariaDB 10.6), además
de la cobertura SQLite. La preparación de triggers con binlog activo usa root
solo en los contenedores efímeros de CI; producción depende de una cuenta y
privilegios aprobados por DBA.

## Convención de testing aislado — integración Fase 04.3 (2026-12-04)

La rama de infraestructura se integra sobre el `main` vigente mediante merge
normal, conservando el `composer.lock`, `package-lock.json`, Actions y assets
versionados que llegan desde `main`. El repositorio principal permanece en su
checkout de `main`; la preparación y las comprobaciones se ejecutan en el
worktree de la PR.

La infraestructura local de PHP/Laravel continúa ejecutándose por worktree y
por proceso con `scripts/setup-worktree.ps1`, `scripts/test-preflight.ps1`,
`scripts/run-testing-command.ps1`, `scripts/run-testing-tests.ps1` y
`scripts/testing-env.ps1`. Se valida antes del bootstrap que las cachés,
reparse points, bases SQLite, `.env*`, dependencias y variables heredadas
pertenezcan al entorno sintético admisible. El mecanismo protege configuración,
filesystem y datos de prueba conocidos; no es un sandbox de seguridad ni un
aislamiento absoluto de red.

El estado PHP y frontend se acredita de forma independiente: Composer exige
autoload e instalación completa y el frontend exige su lockfile, procedencia y
metadatos actuales. Un cambio exclusivo de `package-lock.json` invalida la
evidencia frontend sin forzar una reinstalación de Composer. Las cachés de
testing no verificables, incluyendo `testing-config.php`, se bloquean antes de
arrancar Laravel. Los runners aceptan únicamente argumentos explícitos y
seguros por runner, validan archivos dentro del worktree, conservan el código
de salida y no ejecutan setup completo antes de cada test.

La actualización de `main` incorpora Laravel `v13.45.0` y los assets/lockfiles
vigentes; no se ejecuta `composer update` ni se modifica la lógica funcional.
La matriz de trazabilidad de los seis informes no cambia por esta integración.

## Organización mensual de Comisiones — 2026-12-16

La administración de coeficientes expone un único panel servido por
`CommercialCommissionOrganizationService`. Es un read model que agrupa las
delegaciones por zona canónica y combina, sin calcular comisiones, la
configuración mensual de Area Manager, los objetivos materializados de Store
Manager y la resolución local de responsables. La ruta de escritura del panel
mantiene la autorización existente del controlador y delega la persistencia
transaccional en el servicio.

Las identidades nuevas de Area Manager se derivan de `ReportUser.id`; el nombre
solo es presentación. Las asignaciones legacy y las referencias históricas
desconocidas se conservan en `commercial_commission_month_settings`. Las zonas
son decisiones mensuales y no sincronizan los campos de autorización de
`ReportUser`.

La fuente compartida anterior a octubre se mantiene en los objetivos del
Area Manager. Desde octubre, `StoreManagerCommissionTargetService` proporciona
filas materializadas y eventos auditables; el servicio de organización
sincroniza los objetivos de entregas/compras con la configuración Area Manager
en una transacción. No se crea una tabla paralela de responsables: la
recuperación automática se audita con un marcador en
`salesforce_delegation_manager_history`.

Los alcances de cierre se comprueban antes de modificar objetivos, asignaciones
o evidencia. La vista precarga candidatos locales y no consulta Salesforce ni
llama a APIs externas. Octubre, snapshots definitivos y datos importados
existentes permanecen protegidos.

## Entregas propias computables de Store Manager — desde 2026-11

`CommercialCommissionDashboardService::storeManagerTeamComponents()` conserva
los conjuntos físicos y económicos separados. Para cada identidad económica,
`primary_deliveries`/`individual_deliveries` son las entregas propias no
compartidas; `owner_shared_deliveries` son las compartidas cuyo propietario es
esa identidad. Desde noviembre, la unión deduplicada por `Opportunity.Id` se
expone como `computable_individual_deliveries` y alimenta el incentivo por
entregas, el KPI mínimo y la penalización. En octubre y meses anteriores la
entrada computable sigue siendo solo `primary_deliveries`.

El payload añade `own_non_shared_deliveries`,
`monthly_computable_deliveries`, `computable_delivery_semantics` y la marca de
vigencia de compartidas propias. La vista, la hoja XLSX y
`commissions:diagnose-store-manager` conservan la distinción entre propietario
y participante secundario. El informe individual de comerciales y el volumen
físico de cada tienda no consumen esta regla.

## Campañas: evidencia operativa mensual versionada

`CampaignOperationalAttributionBuilder` conserva runs y filas materializadas
por mes. La integridad comercial de una lectura activa se valida mediante
`CampaignOperationalRelationshipEvidence`, que recorre el run mensual de
Interests por lotes y usa una huella de relaciones independiente de los IDs de
sincronización globales. `CampaignPublicationReadiness` mantiene la transición
de runs legacy y el `CampaignDashboardDatasetService` exige la misma evidencia
antes de construir el payload operativo.

Las huellas económicas abiertas se restringen a runs de plataforma que cubren
el período solicitado; los cierres siguen utilizando snapshots versionados.
Las nuevas preparaciones registran `relationship_fingerprint_version=2` y la
migración correspondiente añade el índice `(run_id,
inverse_opportunity_salesforce_id)`. La disponibilidad de Opportunities y de
la relación directa permanece fail-closed.

## Campañas: estabilidad económica abierta y transición de huellas — 2027-01

El contexto económico abierto se identifica por métricas efectivas y cobertura
auditable de cuenta/mes, no por el ID o timestamp de la última sincronización.
Las ventanas de plataforma usan intervalos con fin exclusivo. Los meses
cerrados siguen anclados a snapshots y revisiones aprobadas.

La lectura HTTP trata `relationship_fingerprint_version < 2` como legacy no
publicable y no escribe en `campaign_operational_runs`. El builder administrativo
puede ejecutar una transición v1→v2 después de comparar la materialización
mensual, en una transacción con bloqueo de fila; la marca
`relationship_fingerprint_migrated_at` mantiene la trazabilidad. La migración es
aditiva y no modifica snapshots, atribuciones oficiales, permisos ni módulos de
Comisiones o Contact Center.

La caché de evidencia de relaciones se ancla al run mensual de Interests y a
su fecha de cobertura; el builder solicita una renovación controlada para
preparar/activar y el dashboard no recalcula el journal completo en HTTP.
