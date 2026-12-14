# Handoff para agentes

## 2026-12-14 — excepciones autorizadas de adscripción económica y elegibilidad

La rama parte de `main` en `e638f772dbc1b7c0b43c22a086fb4365e623a251` y mantiene
la arquitectura de PR #187. Se centralizaron dos decisiones por Salesforce ID:
Juan Pablo Vasquez (`005Qx00000FZT3JIAX`) se atribuye económicamente a Málaga
Santa Bárbara solo en noviembre, sin mover sus entregas físicas ni modificar su
observación histórica de Málaga Almacha; Antonio Luis Domínguez
(`005Qx00000CXrufIAD`) se excluye como `Formador` desde noviembre, manteniendo
operaciones y conteos físicos y diagnosticando sus propietarios como
`owner_not_eligible`.

### Archivos modificados

- `app/Services/Reports/CommercialCommissions/CommercialCommissionFormulaConfigService.php`
- `app/Services/Reports/CommercialCommissions/StoreManagerTeamRosterService.php`
- `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`
- `app/Services/Reports/CommercialCommissions/CommercialCommissionClosureService.php`
- `app/Http/Controllers/Api/CommercialCommissionApiController.php`
- `app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php`
- `app/Console/Commands/DiagnoseStoreManagerCommissionsCommand.php`
- `resources/views/reports/commercial-commissions/index.blade.php`
- `tests/Feature/CommercialCommissionFormulaSettingsTest.php`
- `tests/Feature/StoreManagerSettlementIntegrationTest.php`
- `docs/informe-comisiones.md`
- `docs/Calculo_comisiones_comerciales.txt`
- `docs/decisiones-negocio-pendientes.md`
- `docs/matriz-trazabilidad-kpi.md`
- `docs/ai/DECISIONS.md`
- `docs/ai/HANDOFF.md`

### Datos, seguridad y rendimiento

No hay migraciones, variables de entorno, dependencias, escrituras Salesforce,
sincronizaciones productivas, reasignaciones físicas, objetivos nuevos ni
modificaciones de cierres/snapshots. La excepción se resuelve en memoria desde
configuración versionada y reutiliza las colecciones ya precargadas; no añade
consultas remotas ni N+1. Los diagnósticos exponen solo IDs técnicos, estados y
motivos sanitizados.

### Validación

El preflight confirmó aislamiento, ausencia de `.env` y ausencia de
credenciales heredadas; PHP y Composer no están disponibles en PATH, por lo
que las pruebas se ejecutaron con el PHP local autorizado a través de los
wrappers. Pasaron: `StoreManagerSettlementIntegrationTest` (96 tests, 604
assertions), `CommercialCommissionFormulaSettingsTest` (14 tests, 81
assertions), `CommercialCommissionDashboardTest` (63 tests, 538 assertions),
`CommercialCommissionApiTest` (23 tests, 160 assertions),
`DiagnoseStoreManagerCommissionsCommandTest` (3 tests, 18 assertions),
`CommercialCommissionSourceReadinessTest` (31 tests, 90 assertions) y
`CommercialCommissionMonthClosureTest` (23 tests, 200 assertions), además de
las regresiones nuevas de Juan (23 assertions) y Antonio (13 assertions).
Pint pasó sobre el PHP modificado; `git diff --check` y
`node scripts/verify-built-assets.mjs` también pasan. El validador documental
no pudo ejecutarse porque Python no está instalado en el entorno local y queda
para CI. El agente personalizado `report_docs_maintainer` no está expuesto en
esta sesión; se aplica el fallback manual y se conserva `Docs-Impact: updated`
/ `Docs-Matrix-Impact: updated`.

No hacer merge, despliegue, sincronización productiva ni aprobación de cierres.

## 2026-12-14 — últimos ajustes de aceptación de PR #187

Se mantiene la rama y la PR #187 en draft, sobre el SHA revisado
`1da3c8de6f3b49f5cc13b10ac3d122a621e7a66e`. La corrección es acotada y
conserva la separación físico/económica, las fórmulas, los cierres aprobados y
la configuración productiva.

### Cambios

- `CommercialCommissionDashboardService` decide `transfer_manual_review` por
  intervalos reales de adscripción verificados, consecutivos, completos y no
  solapados, sin usar el número de tiendas físicas. Las adscripciones
  solapadas o contradictorias quedan como `double_attribution_risk`.
- Un traslado válido conserva el contador y los componentes teóricos, pero no
  genera dos subtotales independientes ni importes aprobables; un propietario
  no trasladado con entregas en varias tiendas mantiene el cálculo normal.
- Los objetivos exponen `objective_status` (`reached`, `not_reached`,
  `not_applicable`, `pending`) y `objective_status_label`. La alta transitoria
  0/0 de Santa Bárbara conserva el ajuste neutro y deja
  `objective_reached=false`.
- La interfaz, el XLSX y `commissions:diagnose-store-manager` muestran el estado
  explícito del objetivo. Se añadieron regresiones para transferencias en una y
  varias tiendas, no traslado con varias tiendas, conflictos de intervalos y
  objetivo no aplicable.

### Archivos modificados

- `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`
- `app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php`
- `app/Console/Commands/DiagnoseStoreManagerCommissionsCommand.php`
- `resources/views/reports/commercial-commissions/index.blade.php`
- `tests/Feature/StoreManagerSettlementIntegrationTest.php`
- `tests/Feature/CommercialCommissionDashboardTest.php`
- `tests/Feature/DiagnoseStoreManagerCommissionsCommandTest.php`
- Documentación de comisiones, decisiones, matriz de trazabilidad y este HANDOFF.

### Seguridad, rendimiento y datos

No hay migraciones, dependencias, variables nuevas, escrituras Salesforce,
sincronizaciones ni despliegues. La clasificación es read-only y reutiliza las
colecciones ya precargadas; no introduce N+1 ni modifica snapshots definitivos.

### Validación

El preflight local confirmó el aislamiento, la ausencia de `.env` y la ausencia
de credenciales heredadas. También pasaron `git diff --check` y
`node scripts/verify-built-assets.mjs`; no fue necesario ejecutar un build de
Vite porque el cambio de presentación solo afecta a Blade y no a sus inputs.
La regresión focal mediante `scripts/run-testing-tests.ps1`, Pint/lint y el
validador documental local no pudieron ejecutarse porque este entorno no
dispone de PHP, Composer ni Python.

La validación canónica remota sobre el commit de código
`e40100b7bb8b2704d5da02d9d4d87b31e1ffcdca` quedó verde en los seis checks:
`october-provisional-mysql`, `stock-mariadb-10-6`,
`october-provisional-mariadb`, `test`, `stock-mysql-8-0` y `docs-integrity`.
La documentación se contrastó manualmente porque esta sesión no dispone del
agente `report_docs_maintainer`; el check remoto `docs-integrity` valida el
resultado publicado.

## 2026-12-11 — revisión final de aceptación de PR #187

La revisión se aplicó sobre la rama vigente de PR #187 sin rehacer la
arquitectura ni modificar fórmulas, dependencias, cierres aprobados o datos
productivos. El cambio mantiene separado el universo físico de entregas y el
universo económico por `OwnerId`.

### Cambios de esta revisión

- `CommercialCommissionDashboardService` conserva operaciones históricas aun
  cuando el propietario ya no esté activo en Salesforce y añade una
  conciliación mensual read-only por Opportunity. Cada operación queda
  clasificada como `economic_team_attributed`, `owner_not_eligible`,
  `identity_unknown`, `economic_membership_unknown`,
  `transfer_manual_review`, `excluded_by_eligibility_rule` o
  `double_attribution_risk`, según la evidencia disponible.
- Las transferencias temporales reales se determinan por intervalos verificados,
  no por el número de tiendas físicas; conservan el contador mensual y los
  componentes teóricos, pero dejan subtotales y atribución económica en
  revisión manual. Las tiendas no afectadas no reciben ese bloqueo.
- La penalización respeta la prioridad confirmada y permite `0,00 EUR` cuando
  existe un KPI cumplido aunque la antigüedad sea desconocida. Las fechas
  posteriores al cierre siguen siendo `pending_future`.
- La vista usa siempre `individual_deliveries` como contador efectivo y elimina
  del bloque principal las líneas informativas de compartidas. Los contadores
  observados y los detalles compartidos permanecen disponibles para auditoría.
- `commissions:diagnose-store-manager` expone la conciliación económica
  completa sin escribir en la base de datos.

### Archivos añadidos o modificados en esta revisión

- `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`
- `app/Console/Commands/DiagnoseStoreManagerCommissionsCommand.php`
- `resources/views/reports/commercial-commissions/index.blade.php`
- `tests/Feature/StoreManagerSettlementIntegrationTest.php`
- `tests/Feature/DiagnoseStoreManagerCommissionsCommandTest.php`
- `docs/informe-comisiones.md`
- `docs/Calculo_comisiones_comerciales.txt`
- `docs/decisiones-negocio-pendientes.md`
- `docs/matriz-trazabilidad-kpi.md`
- `docs/ai/DECISIONS.md`
- `docs/ai/HANDOFF.md`

### Base de datos, seguridad y rendimiento

No hay migraciones, configuración, dependencias ni variables nuevas. No se
realizaron escrituras Salesforce, sincronizaciones, despliegues ni cambios en
snapshots. La conciliación usa las consultas locales ya batcheadas y memoria
en proceso; no introduce N+1 ni consultas Salesforce durante HTTP. El JSON
read-only conserva únicamente identificadores técnicos y estados necesarios,
sin credenciales, cabeceras, cuerpos remotos ni datos de clientes.

### Verificación de esta revisión

El preflight local confirmó el aislamiento, la ausencia de `.env` y la
configuración segura del worktree. El entorno de esta sesión no expone
PHP/Composer ni el daemon Docker, por lo que las pruebas PHP, Pint y el lint no
pudieron ejecutarse localmente; `npm run build` tampoco estuvo disponible en
el shell actual. Sí pasaron `git diff HEAD^ HEAD --check` y
`node scripts/verify-built-assets.mjs`.

La validación canónica remota sobre el SHA `47ef7265628b3b35bbfcd8375a23f6385eed5ef2`
quedó verde en los seis checks: `october-provisional-mysql`,
`stock-mariadb-10-6`, `october-provisional-mariadb`, `test`,
`stock-mysql-8-0` y `docs-integrity`. La documentación se revisó con fallback
manual porque esta sesión no dispone del agente `report_docs_maintainer`.

## 2026-12-11 — cierre económico de Store Manager y alta transitoria de Santa Bárbara

### Resumen de la tarea

La rama `codex/commission-economic-universe-and-penalties` parte de
`319152c1ff86444170506bef97d0d93f8574202b`, el merge de PR #186 en `main`.
La implementación separa el universo físico de entregas del universo económico
agrupado por `owner_id`, incorpora las reglas finales de Dirección para
compartidas y penalización desde octubre de 2026, conserva `calculated` para el
resultado live y reserva `definitive` al snapshot aprobado. No se rehacen ni
alteran snapshots definitivos.

Las entregas compartidas cuentan una vez para la tienda física, no incrementan
entregas individuales y atribuyen `financial_commission` y `garantia_total` al
100 % del propietario. El participante secundario mantiene su delegación y
recibe 0 %; un propietario resuelto conserva sus componentes en su equipo
económico aunque la entrega sea en otra delegación. Las adscripciones
desconocidas siguen como `membership_unknown` y no se inventan.

Desde octubre, un KPI individual cumplido neutraliza la penalización ordinaria;
solo tres incumplimientos acreditados con más de tres meses producen una única
penalización de 100 EUR. Jefe seleccionado/verificado, antiguo jefe en
transición, tasador y hasta tres meses están exentos. Los traslados que puedan
cambiar el importe siguen requiriendo revisión manual.

Málaga Santa Bárbara se mantiene independiente desde noviembre. Administración
puede autorizar 0/0 mediante el editor existente, que lo persiste como
`admin_not_applicable`/`not_applicable`; es neutro, permite sus operaciones
físicas y no se hereda automáticamente a diciembre. No se ejecutó esa
configuración en producción.

### Archivos modificados

- `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`
- `app/Services/Reports/CommercialCommissions/StoreManagerCommissionTargetService.php`
- `app/Console/Commands/DiagnoseStoreManagerCommissionsCommand.php`
- `app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php`
- `resources/views/reports/commercial-commissions/index.blade.php`
- `resources/css/reports/leads-dashboard.css`
- `tests/Feature/StoreManagerSettlementIntegrationTest.php`
- `tests/Feature/StoreManagerCommissionTargetInheritanceTest.php`
- `tests/Feature/DiagnoseStoreManagerCommissionsCommandTest.php`
- `public/build/assets/leads-dashboard-CGF1jyNi.css`, `public/build/manifest.json`
- `docs/informe-comisiones.md`, `docs/Calculo_comisiones_comerciales.txt`,
  `docs/decisiones-negocio-pendientes.md`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/ai/DECISIONS.md` y este HANDOFF.

### Base de datos, seguridad y rendimiento

No hay migraciones, dependencias, variables de entorno ni configuración nueva.
No hubo escrituras Salesforce, consultas productivas, sincronizaciones,
despliegues ni modificaciones de cierres. El diagnóstico `--owner` es
read-only y no imprime PII, credenciales, cabeceras ni cuerpos remotos. El
universo económico se carga y agrupa una vez por cálculo; no se introducen
consultas Salesforce en HTTP ni N+1.

### Verificación local

- Preflight: aislamiento, raíz y ausencia de `.env` correctos; PHP/Composer no
  están en `PATH`, por lo que se usó el PHP 8.4 canónico de Herd.
- `StoreManagerSettlementIntegrationTest`: 89 tests, 519 assertions, OK.
- `StoreManagerCommissionTargetInheritanceTest`: 12 tests, 72 assertions, OK.
- `CommercialCommissionDashboardTest`: 63 tests, 536 assertions, OK.
- `DiagnoseStoreManagerCommissionsCommandTest`: 3 tests, 15 assertions, OK.
- `CommercialCommissionSourceReadinessTest`: 31 tests, 90 assertions, OK.
- `CommercialCommissionFormulaSettingsTest`: 13 tests, 70 assertions, OK.
- `CommissionMonthClosureTest`: 23 tests, 200 assertions, OK.
- `CommissionScopeApproverTest`: 26 tests, 253 assertions, OK.
- `CommissionVisibilitySecurityTest`: 13 tests, 99 assertions, OK.
- Regresión focal de compartidas/Santa: 6 tests, 62 assertions, OK.
- Pint y lint PHP afectados: OK; `git diff --check`: OK antes de la revisión
  documental final. `npm run build` con Node 22 canónico: OK.
- `npm run verify:assets` se ejecutará de nuevo tras versionar el CSS generado;
  el script exige que `public/build` coincida con el commit y por eso rechaza
  correctamente un árbol que aún tiene el artefacto recién generado.

### Documentación y contrato de PR

Se invocó `report_docs_maintainer`; finalizó por interrupción después de una
actualización parcial de `docs/informe-comisiones.md` y no ejecutó el validador.
El agente principal completó el procedimiento documental como fallback y revisó
el diff. La descripción de la única PR debe declarar:

```text
Docs-Impact: updated
Docs-Matrix-Impact: updated
Docs-Financial-Impact: updated
Docs-Matrix-Evidence: ["app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php", "app/Services/Reports/CommercialCommissions/StoreManagerCommissionTargetService.php", "tests/Feature/StoreManagerSettlementIntegrationTest.php"]
```

### Procedimiento manual de Santa Bárbara

En Administración: **Comisiones → Coeficientes**, seleccionar noviembre de
2026 y añadir **Málaga Santa Bárbara**, zona autorizada y objetivos 0/0. Verificar
que el origen sea `admin_not_applicable`, el estado `not_applicable`, el
incentivo de entregas/compras sea 0, sus compras físicas permanezcan en Santa
Bárbara y que diciembre no herede la fila. Los objetivos reales de diciembre
deben añadirse por el mismo mecanismo tras confirmación de Dirección.

### Entrega y pendientes

La PR debe permanecer en draft, sin merge, despliegue, sincronización
productiva, escritura Salesforce ni aprobación de liquidaciones. Antes de
finalizar hay que ejecutar el validador documental, versionar el build,
confirmar el SHA final y comprobar los seis checks de GitHub: CI/test, los
cuatro jobs de MariaDB/MySQL y Documentation integrity.

Docs-Impact: updated
Docs-Matrix-Impact: updated
Docs-Financial-Impact: updated


## 2026-12-11 — economía de entregas compartidas y excepción de reseñas de Badajoz

### Resumen

Se integró en la misma PR de Comisiones la regla confirmada de Dirección para
entregas compartidas: una única atribución física, cero incremento del contador
individual y financiación/garantía al 100 % del propietario `OwnerId`. El
participante secundario conserva su delegación y recibe 0 % de esos conceptos.
También se incorporaron los alias de reseñas confirmados de Málaga, la
excepción centralizada de Badajoz desde noviembre de 2026 y la presentación de
parciales con suelo visual cero sin alterar el subtotal de auditoría.

### Archivos modificados

- Servicios de dashboard, reseñas, fórmula, readiness y cierre de Comisiones.
- Comando read-only de diagnóstico, controlador de exportación XLSX y vista de
  Comisiones → Delegaciones.
- Regresiones de liquidación, reseñas, readiness, dashboard, diagnóstico y
  seguridad de credenciales.
- `docs/informe-comisiones.md`, `docs/Calculo_comisiones_comerciales.txt`,
  `docs/matriz-trazabilidad-kpi.md`, `docs/decisiones-negocio-pendientes.md`,
  `docs/ai/DECISIONS.md` y este HANDOFF.

### Decisiones y límites

- `financial_commission` y `garantia_total` se suman solo una vez para el
  propietario; una garantía Salesforce explícitamente nula es cero válido y una
  financiación desconocida sigue pendiente.
- Badajoz solo se exceptúa desde `2026-11` y solo ante `remote_error` o
  `transport_error`: ajuste 0, etiqueta «No aplicable — delegación cerrada» y
  estado técnico auditable. HTTP 404 no se transforma en cero reseñas. Otras
  delegaciones continúan bloqueando.
- Los alias de Málaga solo resuelven localizaciones de reseñas. Málaga Santa
  Bárbara mantiene identidad física independiente y no recibe objetivos.
- El reparto económico interdelegación de propietarios externos sigue pendiente;
  no se inventan adscripciones ni penalizaciones.
- `calculated` es live completo; `definitive` solo snapshot efectivamente
  aprobado. El subtotal parcial raw queda disponible y la estimación visible no
  es aprobable.

### Base de datos, seguridad y rendimiento

No hay migraciones, cambios de configuración, escrituras Salesforce, consultas
productivas, sincronizaciones, despliegues ni modificaciones de snapshots
aprobados. Los diagnósticos son read-only. Los logs de reseñas solo registran
delegación, localización, mes, estado HTTP y motivo técnico sanitizado; nunca
credenciales, cabeceras ni cuerpos. La consulta de usuarios compartidos sigue
agrupada en lote y el dashboard usa la réplica local, sin N+1 ni SOQL durante
HTTP.

### Verificación

Tests focales verdes en la verificación final: `CommercialCommissionDelegationReviewsServiceTest`
(10/10, 53 aserciones), `CommercialCommissionSourceReadinessTest` (31/31, 90),
`StoreManagerSettlementIntegrationTest` (81/81, 470),
`StoreManagerCommissionPlanCalculatorTest` (11/11, 30), `CredentialSecurityTest`
(5/5, 27), `DiagnoseStoreManagerCommissionsCommandTest` (2/2, 12) y
`CommercialCommissionDashboardTest` (61/61, 517): 201/201 tests y 1.199
aserciones. Pint focal, lint PHP y `git diff --check` pasaron sobre el estado
final. CI MariaDB detectó una incompatibilidad de fixture: `toArray()` serializa
`cv_signed_date` con formato ISO y zona UTC, que SQLite tolera pero MariaDB no
acepta para una columna DATE/DATETIME. La fixture de deduplicación normaliza
esa fecha antes del `upsert`; la prueba aislada pasó (1/1, 5) y la suite de
liquidación volvió a pasar (81/81, 470) con el PHP canónico.

### Documentación y acciones pendientes

Se invocó `report_docs_maintainer`, pero la sesión no devolvió un resultado
utilizable ni cambios verificables en este worktree; se aplicó el procedimiento
fallback desde el agente principal y se registra esta circunstancia sin afirmar
delegación completada. El validador documental local no pudo ejecutarse porque
el entorno solo expone el alias de Python de Microsoft Store. El primer job
remoto detectó que faltaba `Docs-Financial-Impact`; la descripción de la PR ya
incluye `Docs-Financial-Impact: unchanged` y se ha encolado una nueva ejecución.

No crear otra PR, no hacer merge, no desplegar, no ejecutar sincronizaciones
productivas ni aprobar liquidaciones. Antes de integrar, comprobar el SHA final,
los seis checks y que la PR permanezca en draft.

## 2026-12-10 — corrección de fixture MariaDB posterior a CI

CI detectó que dos fixtures de la regresión de transferencia usaban
`TEAM-TRANSFER-NOVEMBER` y `TEAM-TRANSFER-ECONOMIC` como `salesforce_user_id`.
Superaban el `varchar(18)` definido en las tablas de roster y
`hr_employment_dates`, aunque la ejecución local con SQLite no imponía ese
límite. Se sustituyeron únicamente por `TEAM-TRANSFER-NOV` y
`TEAM-TRANSFER-ECON`, con sus aserciones correspondientes; no cambia lógica
productiva, fórmulas, esquema ni datos reales.

La regresión focalizada volvió a quedar en verde: `StoreManagerSettlementIntegrationTest`,
73/73 tests y 410 aserciones. El job remoto que falló fue
`CI / october-provisional-mariadb`; los otros cinco checks de cada ejecución
estaban en verde. Tras acortar ambos fixtures, el SHA `55331479` obtuvo los
6/6 checks remotos en verde, incluidos `Documentation integrity / docs-integrity`
y las cinco variantes de CI.

## 2026-12-10 — revisión documental de bloqueos operativos de Store Manager

La revisión fue realizada por `report_docs_maintainer` y revisada por el agente
principal. En el momento de esa revisión se contrastó el diff completo del
worktree frente a `b7d9d270b9c84adda2a91015e50b47eccbe94ad8`; todavía no había
commit. El diff original contenía 13 rutas
modificadas: cinco de aplicación, tres de tests y cinco documentales. Tras esta
revisión el worktree contiene 14 rutas, con la actualización adicional de
`docs/decisiones-negocio-pendientes.md`. El agente documental solo modificó
documentación; no se modificaron PHP, Blade, JavaScript, configuración
funcional, migraciones, tests ni datos durante esa revisión.

### Evidencia contrastada y correcciones documentales

- `CommercialCommissionDashboardService::opportunityFieldDiagnostic()` lee
  `salesforce_opportunities.raw_payload` para distinguir
  `salesforce_null`, `available_zero`, `available`, `field_not_retrieved` y
  `sync_mapping_error`. La nulidad explícita de `Garant_a_Total__c` se mantiene
  como `0,00 EUR` solo en Store Manager; `financial_commission` nula y los
  campos no recuperados/error de mapeo siguen pendientes. La prueba
  `StoreManagerSettlementIntegrationTest` cubre nulidad explícita y cero real.
- `StoreManagerTeamRosterService` reconoce transferencias solo con intervalos
  `history_verified` consecutivos y sin solapamiento; el dashboard atribuye la
  operación por `cv_signed_date` a la vigencia correspondiente. La distribución
  económica de la penalización queda pendiente y el test de transferencia
  verifica que no se carguen dos penalizaciones independientes.
- `resolveOperational()` conserva como provisional la asignación actual y el
  fallback `current_salesforce_assignment_compatible_historical_gap`; un
  `CreatedDate` aprobado posterior al cierre se registra como exclusión. Un
  propietario individual fuera del equipo queda como
  `economic_attribution_contract`, con `penalty_applied=0.0`.
- Discrepancia pendiente: cuando un usuario con `CreatedDate` posterior al
  cierre solo tiene una operación individual y ninguna evidencia de roster, el
  código registra la exclusión y deja la operación como propietario fuera del
  equipo bajo `economic_attribution_contract`, pero no añade una incidencia
  específica de CreatedDate. El test existente cubre la variante con evidencia
  histórica; no se documenta una incidencia específica para la variante sin
  historial hasta que exista contrato o regresión que la confirme.
- `CommercialCommissionDelegationReviewsService` conserva motivos técnicos de
  `not_mapped`, `remote_error`, `transport_error` y `not_configured`; la
  respuesta de cero reseñas válida permanece separada de esos errores.
- La guarda del dashboard conserva `calculated` para un cálculo live completo;
  `definitive` solo se añade desde el snapshot de Delegaciones aprobado. La
  exportación XLSX y el comando read-only reflejan las nuevas categorías,
  exclusiones y causas de subtotal.

### Documentación actualizada

- `docs/informe-comisiones.md`: se corrigieron las frases históricas que
  trataban toda garantía nula como bloqueante y se detallaron el diagnóstico y
  la exportación vigente.
- `docs/Calculo_comisiones_comerciales.txt`: se acotó la regla general de
  nulidad económica a financiación/campo ausente/error y se conservó la
  excepción de `Garant_a_Total__c` explícitamente nulo para Store Manager.
- `docs/matriz-trazabilidad-kpi.md`: se añadieron columnas de evidencia laboral,
  el adaptador de reseñas, métodos responsables, tests focales, pertenencia
  individual y la referencia correcta de la base de comparación.
- `docs/decisiones-negocio-pendientes.md`: se registró como pendiente la
  atribución económica de propietarios fuera del roster y la distribución de
  penalización en transferencias.
- `docs/ai/DECISIONS.md`: revisado; ya conserva las decisiones vigentes sobre
  nulidad Salesforce, transferencias, fallback provisional y estados de cierre,
  por lo que no se duplicó una entrada.

### Verificación

- `git diff --check -- docs`: correcto.
- `git diff --check`: correcto.
- Se intentó ejecutar `python --version` y
  `python scripts/check_documentation_integrity.py --help`; ambos fallaron
  porque `python.exe` solo apunta al alias de Microsoft Store y el entorno no
  tiene un intérprete utilizable. El validador documental y sus pruebas no se
  ejecutaron; debe correr `docs-integrity` con base, HEAD y cuerpo real de la
  PR. No se ejecutaron PHP, tests, Pint, sincronizaciones, consultas externas,
  migraciones ni comandos productivos desde esta revisión.

### Pendientes de entrega

El cuerpo final de la PR debe declarar `Docs-Impact: updated`,
`Docs-Scope: commissions`, `Docs-Matrix-Impact: updated` y citar las rutas
funcionales modificadas como evidencia. La revisión productiva del roster,
las fuentes autorizadas y la decisión económica de transferencias siguen
pendientes; los fixtures no se consideran datos productivos.

## 2026-12-10 — corrección de bloqueos operativos restantes de Store Manager

### Resumen y resultado actual

Se corrigió la resolución operativa posterior a PR #183 sin rehacer fórmulas ni
ampliar el cierre económico. Desde noviembre, un candidato de adscripción
actual con `CreatedDate` aprobado posterior al cierre queda excluido solo del
mes afectado y conserva una exclusión auditable. Un histórico parcial compatible
con la delegación actual puede cubrir provisionalmente los huecos operativos,
sin promover `history_verified`. Una transferencia consecutiva y no solapada se
valida por la unión de sus intervalos verificados; los solapamientos, conflictos
e identidades ambiguas siguen pendientes.

Las entregas compartidas conservan la delegación económica propia de cada
comercial. Un externo acreditado no entra en el equipo económico ni penaliza la
tienda física; un participante desconocido que solo aparece en compartidas se
diagnostica sin crear automáticamente una obligación económica, aunque impide
la certificación. Los propietarios individuales fuera del roster se mantienen
como decisión pendiente del contrato económico, sin atribución inventada ni
penalización.

La adenda vigente trata `Garant_a_Total__c = NULL` explícito de Salesforce como
`0,00 €` válido únicamente para Store Manager: no bloquea mínimos, penalización,
subtotal ni total operativo. Campo no recuperado o error de mapeo sigue pendiente;
`financial_commission`, Financieros y reseñas no cambian. Las transferencias
temporales con intervalos verificados consecutivos y no solapados son válidas en
ambos equipos y se atribuyen por fecha de firma. La cobertura no exige mes completo
por tienda; si la distribución de penalización puede alterar el importe, queda
pendiente y no se aplican dos penalizaciones de 100 EUR.

El diagnóstico read-only separa incidencias económicas, pertenencia,
incertidumbre operativa, certificación y globales; agrega causas bloqueantes,
subtotales pendientes y exclusiones `CreatedDate`. La réplica de Opportunity
identifica la procedencia de nulos de garantía/financiación y el adaptador de
reseñas conserva motivos concretos para `not_mapped` y `remote_error`.

### Archivos modificados

- Código: `app/Services/Reports/CommercialCommissions/StoreManagerTeamRosterService.php`,
  `CommercialCommissionDashboardService.php`,
  `CommercialCommissionDelegationReviewsService.php` y
  `app/Console/Commands/DiagnoseStoreManagerCommissionsCommand.php`.
- Consumidor/exportación: `app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php`.
- Pruebas: `tests/Feature/StoreManagerSettlementIntegrationTest.php`,
  `DiagnoseStoreManagerCommissionsCommandTest.php` y
  `tests/Unit/CommercialCommissionDelegationReviewsServiceTest.php`.
- Documentación: `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt`,
  `docs/matriz-trazabilidad-kpi.md`, `docs/ai/DECISIONS.md` y este archivo.

### Decisiones, base de datos, seguridad y rendimiento

- No hay migraciones, cambios de dependencias, cambios de fórmula ni cambios
  de cierre. No se ejecutaron sincronizaciones Salesforce, escrituras
  productivas, aprobaciones ni despliegues.
- La evidencia histórica no se muta y el roster certificable permanece
  separado del operativo. Las exclusiones temporales son metadatos de salida,
  no borrados ni correcciones retroactivas.
- El cálculo sigue leyendo la réplica local y las precargas existentes. No se
  añaden llamadas remotas al dashboard ni consultas por usuario; el servicio de
  reseñas conserva su contrato/cache y no convierte un cero válido en error.
- No se exponen datos de clientes en el diagnóstico; los campos técnicos de
  usuario y Opportunity permanecen restringidos a las salidas autorizadas.

### Pruebas ejecutadas hasta ahora

- `StoreManagerSettlementIntegrationTest`: 73/73, 410 aserciones; incluye
  A Coruña en noviembre con dos participantes externos, `0,00 €` operativo,
  CreatedDate posterior, histórico parcial compatible/contradictorio, candidato
  actual sin historia, transferencias consecutivas sin conflicto, no duplicación
  de penalización y garantía nula válida/cero.
- `DiagnoseStoreManagerCommissionsCommandTest`: 2/2, 9 aserciones.
- `CommercialCommissionDelegationReviewsServiceTest`: 6/6, 22 aserciones.
- `CommercialCommissionSourceReadinessTest`: 30/30, 84 aserciones.
- `CommissionMonthClosureTest`: 23/23, 200 aserciones.
- `CommissionScopeApproverTest`: 26/26, 253 aserciones.
- `CommissionVisibilitySecurityTest`: 13/13, 99 aserciones.
- `CommercialCommissionApiTest`: 23/23, 160 aserciones.
- `CommercialCommissionDashboardTest`: 61/61, 511 aserciones.
- `CommercialCommissionEvidenceSyncServiceTest`: 6/6, 24 aserciones.
- `SalesforceUsersDelegationSyncTest`: 14/14, 98 aserciones.
- `StoreManagerCommissionPlanCalculatorTest`: 11/11, 30 aserciones.
- Suite completa serial: 2010 tests, 1943 pasaron, 17 fallaron, 49 errores,
  1 omitido, 22 riesgos y 17143 aserciones. Los fallos quedaron concentrados
  en `CampaignCurrentStatusTest`, `OperationalMonitorSchedulerTest`,
  `OperationalTaskReviewTest`, `OperationalTasksTest` y
  `SeoExecutiveDailyEmailTest`; la reproducción aislada confirmó que el
  entorno local no tiene habilitada la tarea del scheduler y no dispone del
  transporte de correo usado por ese test. Ninguna de las pruebas de
  comisiones focalizadas falló; no se modifica código ajeno para ocultar esta
  limitación del entorno.
- Pint sobre los ocho PHP modificados: correcto; `php -l` sobre los servicios y la
  integración: correcto; `git diff --check`: correcto.
- Documentation Integrity local no pudo iniciarse porque Windows solo expone el
  alias `python.exe` de Microsoft Store sin intérprete ejecutable. El contrato de
  la PR queda preparado para CI; `report_docs_maintainer` completó el contraste
  documental y el agente principal revisó sus cambios.

### Acciones manuales, riesgos y elementos pendientes

No ejecutar migraciones productivas, sincronizaciones, aprobaciones, cierres,
despliegues ni merge. La ausencia de evidencia productiva puede mantener
delegaciones parciales deliberadamente. No se afirma que las 29 parciales estén
resueltas; el diagnóstico debe respaldar cada mejora con evidencia.

El preflight local conserva el hallazgo de entorno: `php` y `composer` no
están en `PATH`; las pruebas se ejecutaron con el PHP canónico de Herd a través
del wrapper seguro. La revisión de `report_docs_maintainer` está completada;
falta ejecutar Documentation Integrity y confirmar los seis checks sobre el SHA
final de esta rama.

## 2026-12-10 — revisión final de aceptación de PR #183

### Resumen y resultado

Se corrigieron exclusivamente los tres hallazgos de aceptación del plan de
Comisiones de jefes de tienda. Un cálculo live completo conserva
`store_manager_status=calculated` y se presenta como «Calculada»; la etiqueta
`definitive`/«Definitiva» solo se añade al payload servido desde un snapshot de
Delegaciones cuyo cierre está aprobado. Los candidatos pendientes no se
promueven.

La resolución estricta del roster exige cobertura verificada continua por
usuario e intervalo. Una evidencia provisional distinta mantiene la
certificación pendiente, mientras que `resolveOperational()` conserva el
importe operativo. En entregas compartidas, una adscripción nula, vacía,
desconocida o ambigua queda `membership_unknown`; solo una adscripción válida a
otra delegación produce `external_participant`, sin equipo económico ni
penalización para la tienda física.

### Archivos modificados

- Código: `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`,
  `StoreManagerTeamRosterService.php`, `CommercialCommissionClosureService.php`,
  `app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php`.
- Diagnóstico y vista: `app/Console/Commands/DiagnoseStoreManagerCommissionsCommand.php`,
  `resources/views/reports/commercial-commissions/index.blade.php`.
- Pruebas: `tests/Feature/StoreManagerSettlementIntegrationTest.php`,
  `CommissionMonthClosureTest.php` y `CommercialCommissionDashboardTest.php`.
- Documentación: `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt`, `docs/matriz-trazabilidad-kpi.md`
  y este `HANDOFF`.

### Decisiones, base de datos, seguridad y rendimiento

- No se modificaron fórmulas, dependencias, configuración, migraciones,
  cierres definitivos ni funcionalidades ajenas.
- La decoración `definitive` se realiza al leer un snapshot aprobado y no
  muta el payload persistido ni la base de datos. El diagnóstico sigue siendo
  read-only y, si el cierre es definitivo, consulta el snapshot congelado.
- No se inventan adscripciones ni se penalizan participantes sin pertenencia
  resoluble. Las filas provisionales permanecen disponibles para diagnóstico y
  resultado operativo, pero no certifican.
- No se añadieron consultas Salesforce, secretos, PII ni escrituras
  productivas; la lectura continúa usando la réplica local.

### Pruebas y verificaciones ejecutadas

- `StoreManagerSettlementIntegrationTest`: 64/64, 352 assertions; incluye la
  aceptación de A Coruña con dos participantes externos y total operativo de
  `0,00 €`.
- `CommissionMonthClosureTest`: 23/23, 200 assertions.
- `DiagnoseStoreManagerCommissionsCommandTest`: 2/2, 6 assertions.
- `StoreManagerTeamRosterEvidenceImportTest`: 5/5, 14 assertions.
- `CommercialCommissionSourceReadinessTest`: 30/30, 84 assertions.
- `CommissionGovernanceEvolutionTest`: 19/19, 76 assertions.
- `CommercialCommissionDashboardTest`: 61/61, 511 assertions.
- `CommissionVisibilitySecurityTest`: 13/13, 99 assertions.
- `CommercialCommissionApiTest`: 23/23, 160 assertions.
- `CommercialCommissionAuditProjectionServiceTest`: 7/7, 56 assertions.
- `SalesforceUsersDelegationSyncTest`: 14/14, 98 assertions.
- Pint y lint PHP canónico: correctos; `git diff --check`: correcto.
- `npm run build`: correcto; manifests y conjunto de assets versionados sin
  cambios ni artefactos obsoletos.
- El preflight mantiene el hallazgo de entorno conocido: `php` y `composer`
  no están en `PATH`; las pruebas se ejecutaron con el PHP canónico de Herd
  mediante el wrapper seguro, sin modificar scripts ni configuración.
- Se invocó `report_docs_maintainer` para revisar el diff, pero no devolvió un
  resultado utilizable y fue cerrado por timeout; el agente principal aplicó
  el fallback documental y revisó el diff.
- Se intentó ejecutar localmente el validador documental y sus pruebas, pero
  este checkout no dispone de un intérprete Python ejecutable (el alias de
  WindowsApps no puede iniciar). El check remoto
  `Documentation integrity / docs-integrity` pasó sobre `75dc3be7`.

### Acciones manuales, riesgos y pendientes

No ejecutar migraciones productivas, sincronizaciones Salesforce, aprobaciones,
cierres, despliegues, merge ni abrir otra PR. El commit `75dc3be7` pasó los seis
checks de PR #183: `CI / october-provisional-mariadb`,
`CI / october-provisional-mysql`, `CI / stock-mariadb-10-6`,
`CI / stock-mysql-8-0`, `CI / test` y `Documentation integrity / docs-integrity`.
La PR debe seguir en draft. La validación continúa siendo sintética y no
sustituye la revisión productiva de identidades, roster y datos económicos.

## 2026-12-10 — resultado operativo de Store Manager y entregas compartidas entre delegaciones

### Resumen y resultado

Se integró en la PR en desarrollo la separación estricta entre atribución física
de entregas y pertenencia económica de comerciales en **Comisiones →
Delegaciones**. Una entrega compartida cuenta una sola vez en la delegación
física; cada comercial conserva su delegación; un participante externo no entra
en el equipo económico de la tienda física ni genera allí incentivos,
penalizaciones o bloqueo. El propietario y el participante se conservan en el
desglose informativo. Las reglas individuales de financiación y garantías de
entregas compartidas no se modificaron.

La lectura distingue roster operativo, resultado parcial, resultado operativo,
resultado certificable y total definitivo. El responsable de cierre se atribuye
al mes completo cuando existe evidencia histórica verificada; una rotación
parcial queda como alerta de auditoría. Candidatos históricos únicos y últimas
observaciones actuales solo se muestran como provisionales y nunca promueven
`history_verified`.

### Archivos modificados

- Código: `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`,
  `DelegationManagerHistoryResolver.php`, `StoreManagerTeamRosterService.php`,
  `CommercialCommissionSourceReadinessService.php`,
  `app/Services/Reports/MonthlyCommercial/Sync/SalesforceMonthlyUsersSyncService.php`,
  `app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php`.
- Comando: `app/Console/Commands/DiagnoseStoreManagerCommissionsCommand.php`.
- Vista: `resources/views/reports/commercial-commissions/index.blade.php`.
- Pruebas: `tests/Feature/StoreManagerSettlementIntegrationTest.php`,
  `CommissionGovernanceEvolutionTest.php`,
  `DiagnoseStoreManagerCommissionsCommandTest.php` y
  `tests/Unit/SalesforceUsersDelegationSyncTest.php`.
- Documentación: `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt`,
  `docs/Documentacion_general_informes_y_contraste_salesforce.md`,
  `docs/reglas-negocio-leads.md`, `docs/informe-reservas-ventas.md`,
  `docs/decisiones-negocio-pendientes.md`, `docs/matriz-trazabilidad-kpi.md`,
  este handoff, `docs/ai/PROJECT_CONTEXT.md` y `docs/ai/DECISIONS.md`.

### Decisiones, base de datos, seguridad y rendimiento

- La identidad física de la tienda no se deriva del propietario ni del
  participante compartido. La pertenencia económica usa el roster operativo y
  la delegación actual únicamente como evidencia local provisional.
- No hay migraciones nuevas ni cambios de esquema en esta tarea. Se leen las
  tablas locales existentes; el sincronizador mensual solo amplía la
  precarga de User IDs de `owner_id` y `shared_delivery_id`.
- El dashboard no consulta Salesforce durante el render ni escribe datos. El
  comando `commissions:diagnose-store-manager YYYY-MM` es read-only y fuerza
  explícitamente la no materialización de objetivos.
- El refresco de usuarios agrupa los IDs en lotes y evita llamadas remotas por
  usuario. Los participantes externos se mantienen separados de los
  componentes económicos; no se exponen secretos ni datos productivos en la
  documentación.

### Pruebas y verificaciones ejecutadas

- `StoreManagerSettlementIntegrationTest`: 58/58, 312 assertions.
- `StoreManagerTeamRosterEvidenceImportTest`: 5/5, 14 assertions.
- `CommissionGovernanceEvolutionTest`: 19/19, 72 assertions.
- `CommercialCommissionSourceReadinessTest`: 30/30, 84 assertions.
- `DiagnoseStoreManagerCommissionsCommandTest`: 2/2, 6 assertions.
- `SalesforceUsersDelegationSyncTest`: 14/14, 98 assertions.
- `CommissionMonthClosureTest`: 23/23, 197 assertions.
- `CommercialCommissionDashboardTest`: 60/60, 509 assertions.
- `CommissionVisibilitySecurityTest`: 13/13, 99 assertions.
- `CommercialCommissionApiTest`: 23/23, 160 assertions.
- PHP lint canónico: correcto en todos los PHP modificados.
- Laravel Pint: correcto después del formateo canónico.
- `npm run build`: correcto con Node `22.12.0`; manifests y assets de
  `public/build/` verificados, sin artefactos obsoletos nuevos.
- `git diff --check`: correcto.
- `scripts/check_documentation_integrity.py` sobre la base
  `500a9e3918c6e70f46ab7f454a1d0b19f3ee7e0d` y el HEAD final de esta tarea:
  PASS, 22 rutas cambiadas.
- `python -m unittest discover -s tests/documentation -p "test_*.py"`: 58
  pruebas correctas, 1 omitida.
- Suite completa vía `scripts/run-testing-tests.ps1 -Suite All`: 1.926/1.993
  tests pasaron; quedaron 17 fallos y 49 errores en Campaign/Operational
  Monitor/SEO porque el entorno seguro del runner fija la allowlist operativa
  vacía y algunos escenarios esperan el catálogo por defecto, además de un
  transporte de correo vacío. Ningún fallo pertenece a los módulos modificados
  por esta tarea; requiere validación con el entorno CI canónico.

### Acciones manuales, riesgos y pendientes

No ejecutar sincronizaciones Salesforce, migraciones productivas, aprobaciones,
cierres, despliegues ni merge desde esta rama. Antes de certificar noviembre,
  un responsable debe revisar la evidencia productiva del roster, responsables,
identidades físicas y datos económicos. CI debe ejecutar la suite completa, el
  validador documental sobre el SHA final y el contrato de PR con:

```text
Docs-Impact: updated
Docs-Matrix-Impact: updated
```

El agente `report_docs_maintainer` fue invocado con alcance documental, pero no
devolvió una respuesta utilizable dentro del tiempo de la sesión; el agente
principal revisó el diff y aplicó el fallback documental exigido por la guía.
No hay incompatibilidad de esquema conocida. El riesgo residual es que la
ausencia de evidencia productiva o de datos económicos mantenga la fila parcial
o pendiente deliberadamente.

## 2026-12-10 — excepción explícita de `User.CreatedDate` para Comisiones

### Objetivo y resultado

En la rama `codex/store-manager-employment-created-date`, basada en
`f683f918` (merge de PR 181), se habilita `salesforce.User.CreatedDate` como
fuente de antigüedad de **Comisiones → Delegaciones** desde `2026-11-01`, solo
con configuración literal, metadata compatible y estado `approved`. La
detección semántica ordinaria sigue excluyendo `CreatedDate`; la excepción no
es contractual, no certifica adscripciones ni responsables históricos y no se
extiende a otros informes.

### Archivos modificados

- Código: `app/Services/Reports/MonthlyCommercial/Sync/SalesforceUserEmploymentDateFieldResolver.php`,
  `app/Services/Reports/MonthlyCommercial/Sync/SalesforceMonthlyUsersSyncService.php` y
  `config/commercial_commissions.php`.
- Seguridad/CI: `composer.lock`, `.github/workflows/ci.yml` y
  `scripts/validate-composer-runtime-audit.php`.
- Pruebas: `tests/Unit/SalesforceUsersDelegationSyncTest.php` y
  `tests/Feature/StoreManagerSettlementIntegrationTest.php`.
- Documentación: `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/reglas-negocio-leads.md`, `docs/informe-reservas-ventas.md`,
  `docs/operaciones-produccion.md`, `docs/decisiones-negocio-pendientes.md`,
  `docs/ai/DECISIONS.md`, `docs/ai/PROJECT_CONTEXT.md` y este archivo.
  La guía y la prueba del contrato de Documentation Integrity también se
  actualizaron para describir y proteger la auditoría de dependencias.

### Decisiones, base de datos, seguridad y rendimiento

El resolver valida que `CreatedDate` exista en `User`, sea accesible y tenga
tipo `date`/`datetime`; sin `SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD=CreatedDate`
no se aprueba. El sincronizador reutiliza la columna ya proyectada, evita el
duplicado en SOQL normal e histórico, normaliza `datetime` a fecha civil
`Europe/Madrid` y conserva `employment_date`, API name, procedencia, instante y
estado existentes. Nulos/inválidos/futuros siguen pendientes. No hay migración:
el esquema de evidencia de PR 181 es suficiente.

La auditoría de dependencias descubrió avisos nuevos en el lock base. Se
actualizaron Laravel a `v13.46.0`, Guzzle a `7.17.5` y las dependencias
transitivas resueltas; la auditoría local deja únicamente dos rangos históricos
que Composer reporta contra la rama 13. El wrapper de CI solo acepta esos dos
IDs tras comprobar la versión segura del lock y mantiene cualquier otro hallazgo
como fallo. No se añadió una exclusión global ni se cambiaron dependencias de
producción mediante un despliegue.

No hay escrituras Salesforce, cambios de `.env`, llamadas remotas durante HTTP,
fórmulas, objetivos, compras, entregas, reseñas, identidades físicas, roster,
histórico de responsables ni cierres modificados. No se ejecutaron migraciones,
sincronizaciones productivas, aprobaciones ni despliegues. La configuración y
el sync productivos quedan descritos para una ventana autorizada en
`docs/operaciones-produccion.md`.

### Pruebas y verificaciones

- `SalesforceUsersDelegationSyncTest`: 13/13, 92 assertions.
- `StoreManagerSettlementIntegrationTest`: 54/54, 285 assertions.
- `SalesforceSyncMonthlyCommercialCommandTest`: 4/4, 64 assertions.
- `SalesforceStoreManagerRosterSyncTest`: 13/13, 79 assertions.
- `CommercialDelegationSnapshotServiceTest`: 6/6, 43 assertions.
- `CommissionMonthClosureTest`: 23/23, 197 assertions.
- `CommercialCommissionDashboardTest`: 60/60, 509 assertions.
- `CommercialCommissionSourceReadinessTest`: 30/30, 84 assertions.
- `CommissionVisibilitySecurityTest`: 13/13, 99 assertions.
- `SalesforceDelegationManagerSyncTest`: 2/2, 11 assertions.
- Total focalizado tras actualizar dependencias: 218 tests y 1.463 assertions,
  sin fallos.
- Pint sobre los PHP afectados: correcto; `git diff --check`: correcto.
- `composer validate --no-check-publish --strict`: correcto; el wrapper de
  auditoría de runtime pasa contra la salida JSON real y acepta únicamente los
  dos IDs verificados con Laravel `13.46.0`.
- El preflight confirmó aislamiento y ausencia de `.env`; el PATH canónico no
  expone PHP/Composer, por lo que las pruebas se ejecutaron con el wrapper y
  el PHP local de Herd, usando dependencias coherentes con `composer.lock`.
- El build de frontend no aplica: no se modificaron fuentes ni `public/build/`.
- `report_docs_maintainer` revisó y actualizó exclusivamente documentación;
  el validador oficial local no pudo ejecutarse porque Python/`py` no están
  disponibles. CI debe certificar el contrato sobre el cuerpo y SHA finales.

### Acciones manuales, riesgos y pendientes

En producción, un responsable debe autorizar la configuración literal, ejecutar
el diagnóstico read-only, comprobar `approved`, ejecutar el sync mensual y
revisar estados/procedencia antes de preparar o cerrar noviembre. No ejecutar
ese procedimiento desde esta rama. El validador documental y la matriz CI
deben ejecutarse sobre el commit final y el cuerpo real de la PR. No hay cambio
incompatible de esquema; el riesgo residual es que una configuración ausente,
metadata incompatible, valor inválido o fecha futura mantenga la liquidación
pendiente deliberadamente.

## 2026-12-10 — PR 181: cierre de auditoría del roster automático

### Objetivo y resultado de implementación

Se mantiene la implementación del roster de PR 181 y se corrigen tres riesgos
de auditoría: la verificación de meses cerrados con snapshots abiertos, el
aislamiento del roster dentro de `salesforce:sync-monthly-commercial` y las
consultas repetitivas por miembro. No se modifican fórmulas, objetivos,
compras de Palma, identidades Rivas/Málaga, cierres definitivos ni datos
productivos.

`CommercialDelegationSnapshot` conserva `last_observed_at`, el instante UTC de
la última observación real. Un snapshot abierto solo se verifica cuando esa
observación alcanza el fin del mes; de lo contrario queda provisional con
`open_snapshot_without_followup` u
`open_snapshot_observed_before_month_end`. Se eliminó el uso de la delegación
actual como fuente histórica alternativa y no se usa `User.CreatedDate` para
certificar el historial de roster/responsables.

El sincronizador valida la presencia de `delegation_source_value` y
`last_observed_at`. Si falta el esquema, devuelve `technical_failure` y abre
una alerta técnica. El comando captura únicamente esa fase: Leads, Tasks,
Events y summaries continúan. El `report_sync_run` conserva `status=completed`
para no retirar la disponibilidad de esos informes, pero registra
`stats.overall_status=partial`, el estado del roster como
`technical_failure` y un mensaje técnico sanitizado; si falla la preparación
de snapshots/bootstrap, se marca la misma fase independiente y se omite su
reconstrucción con datos incompletos. El comando devuelve `FAILURE` para
permitir el reintento. Las excepciones se reportan y no se convierten en
incidencias de negocio.

La carga mensual reutiliza objetivos, usuarios/identidades y filas de roster
precargadas. Las filas existentes se bloquean una vez por mes y se reutilizan
para escritura, validación y contradicciones; se conserva la unicidad
source-scoped, la idempotencia, la protección de cierres y la separación entre
observado/verificado.

### Archivos modificados

- Código: `app/Console/Commands/SalesforceSyncMonthlyCommercialCommand.php`,
  `app/Models/CommercialDelegationSnapshot.php`,
  `app/Services/Reports/CommercialCommissions/Sync/SalesforceStoreManagerRosterSyncService.php`,
  `app/Services/Reports/CommercialCommissions/StoreManagerTeamRosterEvidenceService.php`,
  `app/Services/Reports/ReservationsSales/CommercialDelegationSnapshotService.php`,
  `app/Services/Reports/ReportSyncRunService.php`.
- Base de datos:
  `database/migrations/2026_12_10_110000_add_last_observed_at_to_commercial_delegation_snapshots.php`.
- Pruebas: `tests/Feature/SalesforceStoreManagerRosterSyncTest.php` y
  `tests/Feature/SalesforceSyncMonthlyCommercialCommandTest.php`.
- Documentación: `docs/informe-comisiones.md`,
  `docs/informe-reservas-ventas.md`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/reglas-negocio-leads.md`, `docs/informe-llamadas.md`,
  `docs/informe-campanas.md`, `docs/informe-stock.md`,
  `docs/operaciones-produccion.md`, `docs/ai/PROJECT_CONTEXT.md`,
  `docs/ai/DECISIONS.md` y este `docs/ai/HANDOFF.md`.

### Base de datos, seguridad y rendimiento

La migración nueva es aditiva y usa `DATETIME` UTC para no depender de la zona
de sesión de MySQL/MariaDB. No se ejecutó ninguna migración productiva. La
recuperación del índice source-scoped exige inspeccionar colisiones antes de
volver a la unicidad anterior; no se deben borrar evidencias para forzar un
rollback. El roster sigue siendo de solo lectura respecto a Salesforce, no
expone payloads ni credenciales y falla cerrado cuando falta evidencia o
esquema. La consulta por objetivos, usuarios y roster se realiza por lote
lógico mensual; se mantiene la validación de identidad, objetivo, procedencia y
conflicto.

### Verificación ejecutada y pendientes

El preflight confirmó worktree aislado y sin `.env`. Los wrappers canónicos no
encontraron `php`/Composer en PATH ni el launcher Herd esperado, pero el runner
directo disponible en este checkout sí permitió ejecutar las comprobaciones
focalizadas:

- `php artisan test --filter=SalesforceStoreManagerRosterSyncTest`: 13/13,
  79 assertions.
- `php artisan test --filter=SalesforceSyncMonthlyCommercialCommandTest`: 4/4,
  45 assertions.
- `php artisan test --filter=CommercialDelegationSnapshotServiceTest`: 6/6,
  43 assertions.
- Regresión de comisiones y consumidores de `ReportSyncRunService`:
  93/93, 344 assertions.
- Regresión de sincronización de usuarios y settlement económico:
  63/63, 339 assertions.
- `php vendor/bin/pint` sobre los PHP afectados: correcto.
- `node scripts/verify-built-assets.mjs` y `git diff --check`: correctos.

No se ejecutó una matriz MySQL/MariaDB local. `composer audit --no-interaction`
detectó dos avisos medios pendientes en `nesbot/carbon` (CVE-2026-141398 y
CVE-2026-140253); no se modificó la dependencia porque esta tarea no autoriza
una actualización transversal. Debe revisarse con el responsable de
dependencias antes de integrar.

La primera ejecución de CI del commit `f882893e` completó los tests PHP y falló
solo en Pint por el orden de imports de
`tests/Feature/SalesforceSyncMonthlyCommercialCommandTest.php`; se corrigió con
Pint y el test focalizado volvió a pasar (4/4, 45 assertions). La comprobación
documental identificó que el cuerpo de PR debe declarar todas las rutas
funcionales sin mapa del diff completo desde `608370e9`: el comando mensual y
las tres migraciones de roster (`090000`, `100000` y `110000`).

También se debe ejecutar el validador documental sobre el SHA final y el cuerpo
real de PR 181. En este checkout no hay Python ejecutable ni cuerpo de PR
disponible para esa validación.

Se intentó invocar `report_docs_maintainer`, pero la sesión del subagente abrió
el checkout de PR 180 (`e176914`) y no el checkout de PR 181; su resultado se
descarta y no se considera validación delegada. Se aplica el fallback manual:
revisión del diff funcional y documental, contraste con la guía y preparación
del contrato de la PR. El validador documental sigue pendiente porque no hay
Python ejecutable ni cuerpo real de la PR disponible en este checkout.

No se han ejecutado sincronizaciones Salesforce, migraciones productivas,
despliegues, aprobaciones económicas ni merge. PR 181 debe permanecer draft.

## 2026-12-10 — roster automático de Store Manager desde Salesforce local

Commit local/publicado: `f4055ded4c3b12075cc7b4fa2dce684b4bfe10a3` en la rama
`codex/store-manager-roster-salesforce`; la PR aún debe crearse en draft.

### Resumen y archivos modificados

- Se añadió `SalesforceStoreManagerRosterSyncService` al flujo existente
  `salesforce:sync-monthly-commercial`, después del sync de usuarios y de la
  captura de snapshots. El servicio usa solo las réplicas locales y no hace
  SOQL durante el dashboard ni durante la lectura HTTP.
- `CommercialDelegationSnapshot` conserva el valor bruto de delegación en
  `delegation_source_value`. La evidencia automática queda source-scoped en
  `store_manager_commission_roster_members`, preservando las filas manuales,
  las fuentes, los intervalos y la idempotencia. La ausencia incremental no
  borra evidencia.
- El dashboard y el XLSX de Delegaciones distinguen Team/State/Total
  observado, verificado, provisional, estado local/global, total local
  provisional y total definitivo. Solo intervalos `history_verified` pueden
  remunerar operaciones; no se modifican fórmula, objetivos, compras,
  entregas físicas ni cierres.
- Archivos de aplicación: `app/Console/Commands/SalesforceSyncMonthlyCommercialCommand.php`,
  `app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php`,
  `app/Models/CommercialDelegationSnapshot.php`, los servicios de dashboard,
  roster, snapshots y el nuevo
  `app/Services/Reports/CommercialCommissions/Sync/SalesforceStoreManagerRosterSyncService.php`,
  la vista `resources/views/reports/commercial-commissions/index.blade.php`.
  Migraciones: `2026_12_10_090000_add_source_value_to_commercial_delegation_snapshots.php`
  y `2026_12_10_100000_allow_multiple_roster_sources.php`. Test nuevo:
  `tests/Feature/SalesforceStoreManagerRosterSyncTest.php`.

### Decisiones, base de datos, seguridad y rendimiento

- La verificación histórica exige cobertura civil, una tienda objetivo
  autorizada, identidad local única y periodo cerrado. Una transferencia
  consecutiva y no solapada puede cubrir el periodo por la unión de sus
  intervalos `history_verified`; `Malga`, Málaga sin valor bruto distinguible,
  huecos fuera de esa regla, solapamientos, contradicciones manual/automática e
  identidades ausentes quedan pendientes.
  Un usuario inactivo no se descarta si su snapshot cubre el periodo, pero el
  propietario actual no certifica noviembre.
- Las migraciones son aditivas: una columna raw para preservar evidencia y un
  índice único por fuente para permitir coexistencia manual/automática. Los
  cierres definitivos protegen sus filas. No hay credenciales, payloads
  Salesforce ni datos productivos en los documentos o fixtures.
- El sync hace una carga de usuarios por lote lógico, transacción por mes y
  avisos técnicos sin nombres; no introduce N+1 remoto, consultas Salesforce
  en render ni cron nuevo. Los estados provisionales son visibles pero no
  remunerables.

### Pruebas y verificaciones

- Pasaron: `SalesforceStoreManagerRosterSyncTest` (6 tests, 49 assertions),
  `CommercialDelegationSnapshotServiceTest` (6/39),
  `StoreManagerTeamRosterEvidenceImportTest` (5/14),
  `SalesforceSyncMonthlyCommercialCommandTest` (2/20),
  `SalesforceUsersDelegationSyncTest` (10/60),
  `StoreManagerSettlementIntegrationTest` (53/279),
  `CommercialCommissionDashboardTest` (60/509),
  `CommercialCommissionSourceReadinessTest` (30/84),
  `CommissionMonthClosureTest` (23/197),
  `CommissionVisibilitySecurityTest` (13/99),
  `CommissionGovernanceEvolutionTest` (19/72),
  `SalesforceDelegationManagerSyncTest` (2/11) y
  `CommercialPerformanceMonthlyRosterServiceTest` (2/6).
- `php -l` sobre todos los PHP afectados, Pint y
  `node scripts/verify-built-assets.mjs` pasaron. No hubo cambios en
  `public/build/` ni en inputs Vite.
- La suite completa aislada terminó con 1.973 tests: 1.906 pasaron, 17
  fallaron, 49 dieron error, 1 quedó omitido y 22 fueron risky. Los fallos
  reproducibles pertenecen a `CampaignCurrentStatusTest`,
  `OperationalMonitorSchedulerTest`, `OperationalTaskReviewTest`,
  `OperationalTasksTest` y `SeoExecutiveDailyEmailTest` (tarea no habilitada
  para scheduler y transporte de correo vacío), rutas no modificadas por esta
  tarea. Deben revisarse en CI/infraestructura antes de afirmar suite global
  verde; no se alteraron para ocultarlos.
- El preflight detectó que PHP/Composer no están en PATH y se usó el PHP 8.4
  local con el launcher seguro; Composer audit y matrices MySQL/MariaDB quedan
  pendientes de CI. El validador Python documental no pudo ejecutarse porque
  los shims `python.exe`/`python3.exe` no arrancan en este entorno.

### Acciones manuales, riesgos y contrato de PR

- No ejecutar migraciones productivas, sincronizaciones Salesforce,
  reconstrucciones de noviembre, aprobación económica, merge ni despliegue sin
  autorización. Validar antes el objetivo de Santa Bárbara, la independencia
  de Málaga, la conciliación de Palma y la evidencia física PR 179/180.
- La delegación `report_docs_maintainer` fue invocada con el diff y el alcance
  de Comisiones, pero no devolvió resultado utilizable tras varias esperas y
  fue cerrada; este handoff y los documentos funcionales/matriz se revisaron
  mediante fallback del agente principal. No se afirma que el agente haya
  validado los cambios.
- Contrato de PR: `Docs-Impact: updated`,
  `Docs-Matrix-Impact: updated`, `Docs-Scope: commissions`.

## 2026-12-10 — PR #180: compatibilidad histórica de compras con IDs Salesforce no catalogados

### Resumen y archivos modificados

- La regresión estaba en la guarda que trataba todo ID físico con formato
  Salesforce de 15/18 caracteres no incluido en el pequeño catálogo como
  `unknown`, aunque el nombre de una tienda histórica coincidiera sin
  ambigüedad con un objetivo autorizado del mes.
- `StoreManagerCommissionTargetService::resolvePhysicalStore()` acepta ahora
  opcionalmente las claves autorizadas del mes. Solo para la ruta mensual de
  compras, un ID Salesforce no catalogado puede resolverse por el nombre
  normalizado cuando no es uno de los cuatro alias confirmados y coincide con
  una clave autorizada; el ID original se mantiene como evidencia y no se
  incorpora al catálogo confirmado.
- `CommercialCommissionDashboardService` pasa el mismo conjunto de objetivos
  autorizado a la resolución compartida del dashboard y del diagnóstico,
  incluidas sus evidencias de pendientes/conflictos. Entregas y llamadas
  directas sin contexto autorizado conservan el comportamiento protegido.
- `tests/Feature/StoreManagerSettlementIntegrationTest.php` usa IDs Salesforce
  sintéticos de 15 caracteres para Palma, prueba Pamplona con uno de 18 y
  mantiene los casos de deduplicación, conflicto, contradicción, `Malga`,
  evidencia incompleta y Santa Bárbara sin objetivo.
- Documentación actualizada: `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/ai/DECISIONS.md`, `docs/ai/PROJECT_CONTEXT.md` y este handoff.

### Base de datos, seguridad y rendimiento

- No hay migraciones, cambios de esquema, objetivos, fórmulas, Carbon,
  variables de entorno, sincronizaciones Salesforce ni escrituras productivas.
  La PR #180 y el histórico de octubre no se reescriben.
- Los cuatro mappings confirmados siguen siendo autoritativos; un ID
  desconocido con Rivas, Málaga/Málaga Ortega, Málaga Centro/Málaga Almacha o
  Málaga Santa Bárbara permanece protegido, `Malga` sigue ambiguo y una
  contradicción ID/nombre continúa bloqueando la tasación. Las tasaciones
  incompletas y las identidades físicas distintas siguen bloqueadas y conservan
  Opportunity ID, ID físico y nombre originales en la evidencia.
- El conjunto autorizado se obtiene de los objetivos ya cargados del mes y se
  reutiliza en la resolución en memoria; no se añaden consultas remotas, N+1,
  dependencias ni llamadas a Salesforce.

### Pruebas y verificaciones disponibles

- `node --test tests/js/*.test.mjs`: **119/119**.
- `node scripts/verify-built-assets.mjs`: correcto; no se modificó
  `public/build/` porque no hay inputs frontend afectados.
- `git diff --check`: correcto.
- `pwsh -NoProfile -File scripts/test-preflight.ps1`: frontera de seguridad,
  raíz, ausencia de `.env` y ausencia de credenciales heredadas correctas;
  PHP y Composer no están disponibles en el PATH del worktree. Con el PHP 8.4
  local fuera del PATH, el launcher seguro ejecutó la suite focalizada con
  **53 tests, 279 assertions**, y Pint pasa tras aplicar su formato requerido.
  Composer audit y las matrices MySQL/MariaDB quedan pendientes de CI.
- En el primer CI de `43b9c74c15f222f7bf9c02a45a363ef4e4308bc7`, PHP tests pasó
  y Pint falló únicamente por formato (`braces_position`, espacios de operadores
  y separación PHPDoc). El formato se corrigió sin cambiar lógica; el nuevo
  SHA `06430583eda36bcd205f56988d169a5d35655a51` volvió a certificar los seis
  checks: CI run `48519921108` y `Documentation integrity` run `48519921068`
  terminaron en `success`. CI confirmó `test`, `stock-mysql-8-0`,
  `stock-mariadb-10-6`, `october-provisional-mysql` y
  `october-provisional-mariadb`.
- El mantenedor `report_docs_maintainer` fue invocado con el diff desde
  `f66943fcb75ca08d3430a14484c6051631089f77` y el alcance de Comisiones. Tras
  tres esperas de 60 segundos sin resultado ni cambios, se cerró y se aplicó
  el fallback documental por el agente principal, contrastando código, tests,
  informes, matriz, decisiones y contexto.

### Acciones manuales, riesgos y contrato de PR

- La rama existente de PR #180 queda publicada en el SHA
  `06430583eda36bcd205f56988d169a5d35655a51`; los seis checks están verdes y
  la PR se mantiene en draft.
- No ejecutar migraciones productivas, sincronizaciones Salesforce, aprobación
  económica, merge ni despliegue. La autorización productiva de nombres e IDs
  históricos sigue pendiente de una conciliación read-only con Salesforce; los
  fixtures solo demuestran el contrato del código.
- Contrato documental: `Docs-Impact: updated`,
  `Docs-Matrix-Impact: updated`, `Docs-Scope: commissions`.

## 2026-12-10 — PR #180: cierre de CI sobre el SHA final

- SHA final publicado: `e73d42ee370a021722ee75811ec9ce353d3cd5af`.
- CI run `48512711099` terminó en `success`: `test`,
  `stock-mysql-8-0`, `stock-mariadb-10-6`, `october-provisional-mysql` y
  `october-provisional-mariadb` pasan.
- `Documentation integrity` run `48512711111` terminó en `success`.
  Quedan certificados los seis checks exigidos sobre el mismo SHA.
- La PR #180 sigue abierta y en draft. No se hizo merge, despliegue,
  aprobación económica, migración ni sincronización Salesforce.
- El worktree está limpio y `git diff --check origin/main...HEAD` pasa. Las
  limitaciones locales siguen siendo la ausencia de PHP/Composer y de un
  daemon Docker funcional; las pruebas PHP, Pint, Composer, build y suites de
  base de datos quedaron validadas por CI.

## 2026-12-10 — PR #180: diagnóstico de compras con ceros explícitos

### Resumen y archivos modificados

- El CI del commit `cd8e56708adaf9b76a56d161b5d840aa7f487302` confirmó que
  `composer install` y `composer audit --locked --no-dev` ya pasan tras el
  parche de Carbon. El único fallo fue una aserción del test nuevo: cuando una
  tienda objetivo no tiene compras elegibles, el mapa
  `eligible_unique_by_store` omitía la clave y devolvía `null` al leerla.
- `CommercialCommissionDashboardService` inicializa ahora con cero las claves
  de todas las tiendas objetivo y después mezcla los recuentos reales. Así el
  dashboard y el diagnóstico exponen el mismo valor entero, incluido `0`, sin
  atribuir grupos pendientes.
- El agente `report_docs_maintainer` se invocó con el diff de Comisiones, pero
  tras tres esperas acotadas no devolvió resultado y se cerró. Como fallback,
  el agente principal contrastó el cambio con `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt` y
  `docs/matriz-trazabilidad-kpi.md`: ya describen los recuentos por tienda y
  la comparación con `purchases_count`, por lo que no se hizo una edición
  cosmética de esos documentos. Este handoff registra el resultado.

### Seguridad, rendimiento y validación

- No hay migraciones, cambios de esquema, variables de entorno,
  sincronizaciones Salesforce ni escrituras productivas. El cambio no altera
  fórmulas, deduplicación, bloqueo de pendientes ni evidencia física.
- La inicialización se hace sobre las claves de objetivos ya cargadas y no
  añade consultas ni llamadas externas.
- Verificado localmente: `git diff --check`, coherencia de assets y ausencia de
  llamadas adicionales al método; la prueba PHP correspondiente quedó cubierta
  por el fallo preciso del CI anterior y requiere el siguiente run tras este
  parche. El CI remoto pasó 1.964 tests hasta detectar exclusivamente esta
  aserción (`StoreManagerSettlementIntegrationTest`, línea 308).
- Mantener PR #180 en draft y comprobar en el nuevo SHA los seis checks antes
  de finalizar; no hacer merge, despliegue ni sincronización Salesforce.

## 2026-12-10 — PR #180: parche de dependencia bloqueado por auditoría

### Resumen y archivos modificados

- El job `CI / test` del SHA `e0ca928276f6155c330a31a2be790cec644300fc`
  falló en `Audit runtime dependencies`, antes de preparar la base de datos o
  ejecutar PHP, porque `nesbot/carbon` 3.11.4 tenía dos avisos nuevos de
  seguridad (`CVE-2026-141398` y `CVE-2026-140253`).
- Se actualizó `composer.lock` a `nesbot/carbon` 3.15.2, versión corregida, y
  se incorporó su dependencia transitoria `symfony/polyfill-time` v1.42.0.
  No se cambió `composer.json`: la restricción transitoria existente de Laravel
  ya permite la versión corregida y el `content-hash` permanece válido.
- También se actualizó este handoff. El cambio no altera la lógica, los datos,
  las fórmulas ni la documentación funcional de los seis informes, por lo que
  no requiere una nueva revisión documental de Comisiones.

### Base de datos, seguridad y rendimiento

- No hay migraciones, cambios de esquema, variables de entorno,
  sincronizaciones Salesforce ni escrituras productivas.
- El cambio elimina la exposición conocida de Carbon en el lockfile y conserva
  `composer audit --locked --no-dev` como control obligatorio; no se relajó ni
  se suprimió ninguna comprobación de seguridad.
- El parche solo cambia dependencias de ejecución y añade el polyfill requerido;
  no introduce consultas, llamadas de red en la aplicación ni coste de
  ejecución adicional fuera del comportamiento normal de Carbon.

### Pruebas y acciones pendientes

- Verificados localmente: parseo JSON completo de `composer.lock`, Carbon
  `3.15.2` y `symfony/polyfill-time` `v1.42.0` presentes, y `git diff --check`.
- No fue posible ejecutar Composer localmente: no hay PHP/Composer y Docker
  está instalado pero el daemon Linux no está disponible. La generación del
  bloque se contrastó con los metadatos publicados de Packagist; CI debe
  validar `composer install` y la auditoría en el nuevo SHA.
- El siguiente paso obligatorio es publicar el commit en la rama existente de
  PR #180 y comprobar de nuevo en el SHA final los seis checks, manteniendo el
  PR en draft y sin merge, despliegue o sincronización Salesforce.
- El job fallido de referencia es
  `https://github.com/Hispania-Real-Motor/informes-app-hrmotor/actions/runs/48509380852`;
  los cuatro jobs de base de datos/provisional estaban aún en curso al
  diagnosticar el bloqueo.

## 2026-12-10 — PR #180: consistencia final de compras físicas (worktree antes de CI)

### Resumen y archivos modificados

- Se corrigió la diferencia entre el recuento `purchases_count` del dashboard y
  `eligible_unique_count` del diagnóstico. Ambos caminos resuelven ahora el
  mismo conjunto mensual de oportunidades agrupadas por
  `purchase_appraisal_id`, incluyendo filas con evidencia física incompleta
  antes de decidir la atribución.
- Una tasación con cualquier oportunidad `missing`, `unknown`, `ambiguous` o
  `contradiction` queda pendiente, no cuenta como única elegible y conserva la
  evidencia de todas sus oportunidades. El dashboard expone el resumen común en
  `diagnostics.store_manager_purchase_reconciliation`, incluida la distribución
  `eligible_unique_by_store` y `unresolved_evidence`.
- `resolvePhysicalStore()` mantiene la preferencia del ID confirmado, pero
  devuelve `contradiction` cuando el nombre inequívoco pertenece a otra tienda
  confirmada. `Malga` con ID Santa Bárbara sigue resolviendo por ID. Un ID
  Salesforce no confirmado no se sustituye por alias físico confirmado; se
  conserva el fallback legacy necesario para no alterar las 23 compras válidas
  de Palma.
- Archivos funcionales/test: `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`,
  `app/Services/Reports/CommercialCommissions/StoreManagerCommissionTargetService.php`
  y `tests/Feature/StoreManagerSettlementIntegrationTest.php`.
- Documentación: `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/ai/DECISIONS.md`, `docs/ai/PROJECT_CONTEXT.md` y este handoff.

### Base de datos, seguridad y rendimiento

- No hay migraciones, cambios de esquema, variables de entorno, cambios de
  objetivos/fórmulas, sincronizaciones Salesforce ni escrituras productivas.
- La evidencia original de ID/nombre, estado, razón y claves derivadas queda en
  `unresolved_evidence`; una contradicción no puede producir comisión ni cero
  certificado. La incidencia se agrega a `delegation_global_issues` y mantiene
  el bloqueo de preparación/cierre.
- El dashboard reutiliza las oportunidades del periodo ya recuperadas y el
  resultado del resolvedor en memoria; no añade consultas N+1 ni llamadas
  Salesforce. El diagnóstico de consola sigue siendo read-only.

### Pruebas y verificaciones disponibles

- `pwsh -NoProfile -File scripts/test-preflight.ps1`: pasó la frontera de
  seguridad, ausencia de `.env` y credenciales heredadas; no pudo continuar
  porque este entorno no expone PHP ni Composer.
- `node --test tests/js/*.test.mjs`: **119/119**.
- `node scripts/verify-built-assets.mjs`: correcto; no se modificó
  `public/build/` porque el cambio no afecta inputs frontend.
- `git diff --check`: correcto.
- PHPUnit focalizado/completo, Pint, `php -l`, `composer validate`, build Vite,
  MariaDB/MySQL y validador documental local quedan pendientes del entorno/CI:
  no hay PHP, Composer, Docker, npm ni Python utilizables en este worktree.

### Mantenimiento documental y acciones pendientes

- Se invocó `report_docs_maintainer` con el diff funcional y el alcance de
  Comisiones. Tras tres esperas acotadas no devolvió resultado ni cambios y se
  cerró; el agente principal aplicó el procedimiento documental como fallback
  y revisó el diff de los informes, la matriz y las decisiones. No se afirma que
  el agente delegado haya completado la revisión.
- Contrato de PR: `Docs-Impact: updated`, `Docs-Matrix-Impact: updated`,
  `Docs-Scope: commissions`.
- Publicar únicamente en la rama existente de PR #180, mantenerla en draft y
  comprobar sobre el SHA final los seis checks: `CI / test`, los cuatro jobs de
  base de datos/provisional/Stock y `Documentation integrity`. No hacer merge,
  despliegue, aprobación económica ni sincronización Salesforce.
- Riesgo pendiente: los cuatro IDs/nombres físicos y el fallback legacy de Palma
  siguen acreditados por código/fixtures, no por una fuente productiva externa;
  la conciliación real debe continuar siendo read-only y cualquier incidencia
  permanecer pendiente.

## 2026-12-09 — Store Manager contextual y objetivos variables (worktree sin commit)

Se revisó el diff completo desde la base
`1e1b1684b7c1de0b15219885716b8d760d507cf4` hasta el estado actual del worktree.
La base coincide con `HEAD`; el cambio funcional está sin commit y contiene
modificaciones en importación, configuración, resolución del dashboard,
objetivos y pruebas, además del archivo no rastreado
`app/Console/Commands/ReconcileStoreManagerDeliveries.php`. Este pase solo
modifica documentación y deja intactos `app/`, `tests/`, Blade y assets.

### Contrato comprobado

- `StoreManagerCommissionTargetService::resolvePhysicalStore()` es contextual
  al plan. Los IDs físicos confirmados de Rivas, Málaga Ortega, Málaga Almacha
  y Málaga Santa Bárbara prevalecen sobre los nombres; `Malga` es ambiguo.
  Los alias de nombre se limitan a Store Manager y no se convierten en una
  normalización transversal.
- Las entregas se resuelven únicamente desde `delivery_store`. El diagnóstico
  read-only `commissions:reconcile-store-manager-deliveries YYYY-MM` devuelve
  estados `matched`, `missing`, `ambiguous` y `unknown`, recuentos, `rows` y
  `pending_rows`. Owner y report-owner son evidencia disponible, nunca
  fallback; una entrega no resuelta o sin objetivo autorizado bloquea el
  bloque y no fabrica una fila cero.
- Las compras no resolubles conservan `unresolved_appraisals` y
  `unresolved_evidence`; los conflictos mantienen la resolución global y sus
  evidencias ya documentadas.
- Octubre permanece protegido por 34 tiendas y totales 907/499; Palma no
  cambia de contrato. Desde noviembre, la importación acepta conjuntos no
  vacíos posteriores a octubre y la materialización hereda solo claves
  ausentes. Las altas administrativas exigen zona, objetivos completos,
  identidad no ambigua, permiso y cierre no protegido; persisten
  `admin_override`, actor, hash, operación y evento.
- Cierres `pending_approval` y `definitive` no se completan ni modifican por
  materialización; los snapshots siguen siendo la evidencia congelada. No se
  modificaron sincronizadores Salesforce ni configuración funcional fuera del
  módulo de Comisiones.

### Documentación actualizada

- `docs/informe-comisiones.md`.
- `docs/Calculo_comisiones_comerciales.txt`.
- `docs/decisiones-negocio-pendientes.md`.
- `docs/matriz-trazabilidad-kpi.md`.
- `docs/ai/PROJECT_CONTEXT.md`.
- `docs/ai/DECISIONS.md`.
- Este `docs/ai/HANDOFF.md`.
- `scripts/check_documentation_integrity.py` y
  `tests/documentation/test_check_documentation_integrity.py` para mapear el
  comando de diagnóstico como parte de Comisiones.
- `docs/guia-mantenimiento-documental.md` para conservar la trazabilidad del
  mapa de controles documentales.

### Discrepancias, seguridad y rendimiento

No se acreditó que los cuatro IDs/nombres físicos sean correctos en una fuente
productiva; la allowlist está demostrada únicamente por código y fixtures.
Tampoco se acreditó una autorización productiva para nuevas tiendas ni una
ejecución real del importador/diagnósticos. El riesgo de atribución silenciosa
se reduce manteniendo `Malga`, vacíos y tiendas sin objetivo en estado
pendiente. El diagnóstico solo lee la réplica local y conserva evidencia por
Opportunity; no consulta Salesforce ni introduce un listado global de usuarios.
El comando considera `ready=false` como salida no exitosa aunque el resultado
no tenga una clave `issues`, y el formulario limita explícitamente a una alta
administrativa por guardado para mantener alineados la validación y la vista.

### Contrato Docs-Impact

`Docs-Impact: updated`
`Docs-Matrix-Impact: updated`

### Validación y acciones pendientes

- Se revisaron las rutas funcionales modificadas y la adición de
  `ReconcileStoreManagerDeliveries.php`, junto con los tests focales,
  cierres/snapshots y documentación previa.
- Suites focales finales: `StoreManagerSettlementIntegrationTest` 48/48,
  214 assertions; `StoreManagerCommissionTargetImportTest` 6/6, 29
  assertions; `StoreManagerCommissionTargetInheritanceTest` 11/11, 64
  assertions; `CommercialCommissionDashboardTest` 60/60, 509 assertions;
  `CommissionMonthClosureTest` 23/23, 197 assertions;
  `CommissionVisibilitySecurityTest` 13/13, 99 assertions.
- También pasaron Pint, las comprobaciones PHP de sintaxis, `node --test
  tests/js/*.test.mjs` (119/119), `npm run build`,
  `npm run verify:assets` y `git diff --check`. El build no produjo cambios
  adicionales en `public/build/`.
- No se ejecutaron migraciones, comandos de sincronización, consultas
  Salesforce ni despliegues. MariaDB/MySQL no estuvo disponible localmente
  (Docker daemon y clientes no instalados); la cobertura remota quedó validada
  por CI.
- El validador documental y sus pruebas no pudieron ejecutarse porque este
- entorno no dispone de Python 3. En GitHub Actions, `Documentation integrity`
  pasó 57 pruebas y la validación del cuerpo de la PR; el workflow `CI` pasó
  `test`, `october-provisional-mariadb`, `october-provisional-mysql`,
  `stock-mariadb-10-6` y `stock-mysql-8-0` para el SHA final. La entrada exacta
  del comando se añadió al mapa para evitar una falsa excepción
  `Docs-Outside-*`.

## 2026-12-09 — conciliación física compartida de PR 179 (commit 1219e56)

El commit publicado
`1219e56f5436de3f87ba34a19bef9d8b97d2e934` contiene la corrección funcional en
`app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`
y cobertura añadida en
`tests/Feature/StoreManagerSettlementIntegrationTest.php`, junto con la
documentación de trazabilidad. El mantenimiento documental revisó esos cambios
junto con el diff completo desde
`f83dffd875f30d615ff1e298ccd1885c5708a53b` hasta el HEAD vigente
`1219e56f5436de3f87ba34a19bef9d8b97d2e934`; no modifica el código funcional ni
los tests del agente principal.

### Contrato documentado

- `resolvePurchaseAttributions()` es la resolución global única por
  `purchase_appraisal_id` que comparten dashboard y diagnóstico. Compara el ID
  físico de delegación y la clave canónica del nombre físico; Palma/Mallorca
  convergen en `palma`.
- Un conflicto cruzado de tiendas no se asigna a una de ellas: se excluye del
  conteo y de `eligible_unique`, bloquea el total mediante
  `delegation_global_issues`, y marca las filas de las tiendas implicadas.
- Se conserva `purchase_conflict_evidence` en cada fila afectada y
  `conflict_evidence` en el diagnóstico, con referencias a todas las
  Opportunities (`salesforce_id`, tasación, delegación física, clave
  normalizada y fecha). La vista/XLSX conservan estado e incidencias; la hoja
  no proyecta el detalle bruto.
- El test nuevo
  `test_cross_store_physical_conflict_blocks_dashboard_and_palma_diagnostic`
  comprueba el bloqueo cruzado, el recuento excluido y la presencia de ambas
  referencias de Opportunity en las dos superficies.

### Archivos documentales modificados en este pase

- `docs/informe-comisiones.md`.
- `docs/Calculo_comisiones_comerciales.txt`.
- `docs/decisiones-negocio-pendientes.md`.
- `docs/matriz-trazabilidad-kpi.md`.
- `docs/ai/PROJECT_CONTEXT.md`.
- `docs/ai/DECISIONS.md`.
- Este `docs/ai/HANDOFF.md`.

### Decisiones, seguridad, rendimiento y pendientes

La evidencia de conflicto se conserva por Opportunity para permitir auditoría
sin escoger silenciosamente una tienda; la documentación no contiene PII,
secretos ni datos productivos. La resolución común evita que dashboard y
diagnóstico diverjan y mantiene la consulta sobre la réplica local; no se
consultaron Salesforce ni bases de datos, no se ejecutaron sincronizaciones ni
migraciones y no se tocaron servicios de producción.
La decisión operativa sobre cómo corregir un conflicto productivo, la
conciliación real de Palma/Mallorca y la promoción del plan siguen pendientes.
El build canónico de Vite se ejecutó después del cambio; no generó diferencias
adicionales en `public/build`, `manifest.json` o `fonts-manifest.json`, y
`npm run verify:assets` confirmó la coherencia de los artefactos versionados.

`Docs-Impact: updated`
`Docs-Matrix-Impact: updated`

### Validación de este pase

- `scripts/test-preflight.ps1`: `READY`, con dos warnings informativos sobre
  frontend no requerido y caches Laravel por defecto.
- `StoreManagerSettlementIntegrationTest`: 42/42 tests, 185 assertions;
  `CommercialCommissionDashboardTest`: 60/60, 509 assertions;
  `CommercialCommissionApiTest`: 23/23, 160 assertions;
  `CommissionMonthClosureTest`: 23/23, 197 assertions;
  `CommercialCommissionSourceReadinessTest`: 30/30, 84 assertions; y
  `CommercialCommissionAuditProjectionServiceTest`: 7/7, 56 assertions.
- Suite PHP completa en SQLite aislado: 1.886/1.953 tests pasaron, con 17
  fallos, 49 errores, 1 omitido y 22 risky. Los fallos reproducidos pertenecen
  a scheduler/tareas operativas y transporte de correo, fuera del módulo de
  Comisiones; no se atribuyen al cambio de conciliación.
- `php -l` y Pint sobre los dos PHP modificados: correctos; `git diff --check`:
  correcto; `node --test tests/js/*.test.mjs`: 119/119; `npm run build` y
  `npm run verify:assets`: correctos.
- La matriz MariaDB/MySQL de CI no se ejecutó localmente: el launcher seguro
  del worktree solo admite SQLite aislado y el servicio local MySQL 8.4 no se
  utilizó. Debe quedar verificada por los jobs efímeros de CI antes de integrar.
- El validador documental y sus tests no pudieron ejecutarse porque Python 3 y
  `py` no están instalados en este entorno. Se revisó el diff completo y los
  enlaces Markdown locales sin destinos faltantes.

## 2026-12-09 — cierre documental de PR 179 (delta 4021eba → 5f7ca13)

### Alcance y documentos modificados

Revisión documental del diff final realizada por `report_docs_maintainer` y
revisada por el agente principal, desde
`f83dffd875f30d615ff1e298ccd1885c5708a53b`, con el commit documental previo
`4021eba3661aa04a46fd9ef263df5432bde8ce8b` y HEAD
`5f7ca13bc70685d57f82b2c52177f1679af24b24`. Solo se modifican documentos:

- `docs/informe-comisiones.md`.
- `docs/Calculo_comisiones_comerciales.txt`.
- `docs/decisiones-negocio-pendientes.md`.
- `docs/matriz-trazabilidad-kpi.md`.
- `docs/ai/PROJECT_CONTEXT.md`.
- `docs/ai/DECISIONS.md`.
- Este `docs/ai/HANDOFF.md`.

No se modificaron PHP, configuración funcional, Blade, JavaScript, tests,
migraciones, datos ni assets.

### Evidencia contrastada y decisiones documentadas

- `SalesforceUserEmploymentDateFieldResolver` distingue candidato técnico de
  aprobación empresarial. Solo la coincidencia entre el campo real confirmado
  por negocio y `SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD` produce
  `approved`; `candidate` no habilita el cálculo. La réplica conserva estados
  de descubrimiento y por usuario, sin ocultar ambigüedad, inaccesibilidad,
  valor vacío/inválido o campo configurado no disponible.
- `SalesforceMonthlyUsersSyncService` toma directamente los User ID del roster
  de Delegaciones y del histórico, los refresca en lotes y deja pendiente una
  identidad ausente de `salesforce_users`. Si una ejecución posterior falla,
  conserva la última fecha/API name/procedencia válida para auditoría, pero el
  estado deja de ser aprobado y el dashboard/cierre no reutiliza evidencia
  stale. El corte es `2026-11-01`: antes se conserva el contrato histórico de
  RR. HH.; desde noviembre no hay fallback.
- La antigüedad usa `fecha + 3 meses naturales < fin de mes`: `<=3` no aplica
  penalización; `>3` con mínimo individual incumplido aplica una sola penalización
  de 100 EUR. Una fecha posterior al cierre es `pending_future`, sin penalización.
  Responsables verificados y usuarios `commission_appraiser` están exentos.
- La compra física exige tasación, ID y nombre de delegación. La clave canónica
  sale del nombre físico y Palma/Mallorca convergen en `palma`; la deduplicación
  distingue duplicado con la misma identidad física de conflicto con ID físico
  distinto. El diagnóstico read-only separa `other_configured_delegation` de
  `unknown_delegation` y no certifica el recuento productivo de Palma.
- `delegation_global_issues` bloquea readiness/preparación/cierre sin duplicar la
  misma incidencia en cada fila. La vista/XLSX conservan estados e incidencias;
  fecha/API name/fuente solo se presentan a roles de auditoría. El estado de
  evidencia se conserva localmente para cálculo/auditoría y el estado de
  presentación puede ser visible.

### Migración, seguridad y rendimiento

La migración `2026_12_09_120000_add_employment_evidence_to_salesforce_users_table`
añade `employment_date_evidence_status` e índice de estados de forma aditiva,
además de las columnas de evidencia ya existentes. No se ejecutó migración ni
se consultaron Salesforce o bases de datos. El API name se valida como
identificador antes de entrar en SOQL, la evidencia laboral permanece oculta
por defecto y la consulta de usuarios está acotada a IDs rastreados, evitando
un escaneo implícito completo.

### Assets y contrato Docs-Impact

El delta `4021eba → HEAD` renombra el CSS global compilado
`public/build/assets/app-nsHzapZ0.css` a `public/build/assets/app-BF55ePsE.css`
y actualiza `public/build/manifest.json`; el manifest actual referencia
`app-BF55ePsE.css` y `commercial-commissions-dashboard-DRpevDYu.js`. El build
canónico se ejecutó con éxito, `npm run verify:assets` pasó después del commit
y el conjunto queda limpio y versionado.

La descripción de PR 179 debe conservar el contrato:

```text
Docs-Impact: updated
Docs-Matrix-Impact: updated
```

### Validaciones y pendientes

- El estado Git inicial estaba limpio antes de editar. Se revisó el diff
  completo de rutas funcionales, tests, migración, manifest y documentos desde
  la base indicada.
- `scripts/test-preflight.ps1` pasó (`READY`, dos warnings informativos).
  Pasaron las pruebas focalizadas de sincronización (10/10, 60 assertions),
  liquidación (41/41, 176), regresiones de dashboard/API/seguridad/cierre/
  readiness (60/509, 23/160, 13/99, 23/197, 30/84), exenciones (3/9) y
  auditoría (7/56). `node --test tests/js/*.test.mjs` pasó con 119/119.
  `php -l`, Pint focalizado, `composer audit --locked --no-dev` (sin avisos) y
  `git diff --check` pasaron.
- La suite PHP completa se ejecutó y quedó bloqueada por fallos preexistentes
  de infraestructura operativa fuera de Comisiones: 1.885/1.952 pasaron, con
  17 fallos, 49 errores, 1 omitido y 22 risky; la reproducción aislada confirmó
  los mismos errores en scheduler/tareas operativas y transporte de correo.
- El build canónico y `npm run verify:assets` pasaron con el árbol de assets
  limpio. La revisión de enlaces Markdown locales de los siete documentos no
  encontró destinos ausentes.
- `python scripts/check_documentation_integrity.py` y sus pruebas no pudieron
  ejecutarse porque
  Python/`py` no están instalados en este entorno. No se afirma un PASS del
  validador ni de su suite documental.
- La migración no se ejecutó; no se consultaron Salesforce ni datos
  productivos. Pendientes reales: confirmación empresarial del campo Salesforce y su
  configuración, sincronización autorizada, identidad local completa del
  roster, conciliación productiva de Palma/Mallorca, cifras de noviembre y
  prueba visual/CI del conjunto de assets. No se ejecutaron sincronizaciones,
  comandos contra Salesforce, consultas de base de datos ni migraciones.
- Los commits funcional y documentales (`5f7ca13`, `19bf7c8` y `fe49b8a`) se
  publicaron mediante push normal en la rama existente de la PR 179. La conexión de
  Code Review devolvió que la conexión GitHub no está disponible y el helper
  de navegador no pudo iniciar; por ello la descripción remota no pudo
  editarse desde esta sesión. El cuerpo con `Docs-Impact` y
  `Docs-Matrix-Impact` queda como acción manual pendiente antes de declarar
  la PR cerrada.

## 2026-12-09 — implementación integral inicial de Comisiones de noviembre de 2026 (histórico, 4021eba)

### Resumen y estado

Se implementó en la rama `codex/commissions-november-2026`, creada desde
`origin/main` (`f83dffd875f30d615ff1e298ccd1885c5708a53b`), la liquidación
provisional de noviembre para Delegaciones/jefes de tienda. No se hizo merge,
despliegue, sincronización, importación ni consulta de Salesforce o datos
productivos. El cierre definitivo y los snapshots existentes no se reescriben.

En ese ciclo inicial la revisión obligatoria de `report_docs_maintainer` fue
invocada con el diff y el alcance completo, pero el agente terminó sin editar
antes del límite; el agente principal aplicó entonces el fallback manual. La
revisión documental vigente de este cierre está registrada en la sección
superior de este archivo.

### Archivos modificados

Código y migración:

- `app/Console/Commands/DiscoverSalesforceUserEmploymentDateField.php`.
- `app/Console/Commands/ReconcileStoreManagerPurchases.php`.
- `app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php`.
- `app/Models/SalesforceUser.php`.
- `app/Services/Reports/CommercialCommissions/CommercialCommissionAuditProjectionService.php`.
- `app/Services/Reports/CommercialCommissions/CommercialCommissionClosureService.php`.
- `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`.
- `app/Services/Reports/CommercialCommissions/CommercialCommissionSourceReadinessService.php`.
- `app/Services/Reports/CommercialCommissions/StoreManagerCommissionTargetService.php`.
- `app/Services/Reports/CommercialCommissions/StoreManagerIndividualExemptionService.php`.
- `app/Services/Reports/MonthlyCommercial/Sync/SalesforceMonthlyUsersSyncService.php`.
- `app/Services/Reports/MonthlyCommercial/Sync/SalesforceUserEmploymentDateFieldResolver.php`.
- `database/migrations/2026_12_09_120000_add_employment_evidence_to_salesforce_users_table.php`.

Vistas, pruebas y assets:

- `resources/views/reports/commercial-commissions/index.blade.php`.
- `tests/Feature/CommercialCommissionSourceReadinessTest.php`.
- `tests/Feature/StoreManagerSettlementIntegrationTest.php`.
- `tests/Unit/SalesforceUsersDelegationSyncTest.php`.
- `tests/Unit/StoreManagerIndividualExemptionServiceTest.php`.
- `public/build/manifest.json` y el hash CSS generado en `public/build/assets/`.

Documentación:

- `docs/informe-comisiones.md`.
- `docs/Calculo_comisiones_comerciales.txt`.
- `docs/decisiones-negocio-pendientes.md`.
- `docs/matriz-trazabilidad-kpi.md`.
- `docs/ai/PROJECT_CONTEXT.md`.
- `docs/ai/DECISIONS.md`.
- Este archivo.

### Decisiones adoptadas

- El campo laboral Salesforce no se adivina: `describe('User')` debe devolver
  exactamente un candidato accesible de tipo fecha con semántica explícita de
  empleo/inicio. `CreatedDate`, login, actividad y campos de Opportunity,
  delegación o tienda se rechazan. La ausencia, ambigüedad o inaccesibilidad
  deja el componente pendiente.
- Desde `2026-11-01` se usa únicamente la evidencia Salesforce sincronizada a
  `salesforce_users`; `hr_employment_dates` solo conserva compatibilidad para
  meses anteriores. La fecha se evalúa al cierre con tres meses naturales sin
  desbordamiento: <3 o exactamente 3 no reciben penalización ordinaria; >3 con
  algún mínimo individual incumplido aplica una única penalización de 100 EUR.
  Jefes verificados y tasadores `commission_appraiser` están exentos.
- Las incidencias globales de fuente se separan de las locales, bloquean
  readiness/cierre, dejan total nulo y no se duplican en cada tienda. Palma y
  Mallorca usan la clave normalizada de configuración; las compras exigen los
  tres campos físicos y se deduplican por tasación.
- La evidencia laboral queda oculta en el modelo y solo se presenta a
  Administrador/Dirección mediante `ReportUserAccess::canAudit()`.

### Cambios de base de datos

La migración aditiva añade a `salesforce_users` `employment_date`,
`employment_date_field`, `employment_date_source` y
`employment_date_synced_at`, además del índice de fecha/identidad. No se ha
ejecutado en producción ni se ha importado ningún dato real. Debe ejecutarse
con la cuenta de despliegue autorizada antes de certificar noviembre; después
debe realizarse una sincronización controlada que confirme la disponibilidad
del campo Salesforce descubierto.

### Seguridad y rendimiento

La selección dinámica del API name se valida contra el formato de identificador
Salesforce antes de incorporarla al SOQL. No se usa un campo histórico engañoso
ni se exponen fechas laborales a roles no autorizados. El dashboard consulta
los usuarios del equipo en lote y el sincronizador refresca solo User ID
observados por contratos de Comisiones, evitando un escaneo productivo
indiscriminado. Los comandos nuevos son read-only.

### Pruebas y verificaciones

- `scripts/setup-worktree.ps1` y `scripts/test-preflight.ps1`: correctos, con
  avisos no bloqueantes de configuración local.
- `StoreManagerSettlementIntegrationTest`: 37/37, 162 assertions.
- `SalesforceUsersDelegationSyncTest`: 9/9, 49 assertions.
- `CommercialCommissionSourceReadinessTest`: 30/30, 84 assertions.
- `StoreManagerIndividualExemptionServiceTest`: 3/3, 9 assertions.
- `CommercialCommissionAuditProjectionServiceTest`: 7/7, 56 assertions.
- Regresiones: `CommercialCommissionDashboardTest` 60/60 y 509 assertions;
  `CommercialCommissionApiTest` 23/23 y 160 assertions;
  `CommissionVisibilitySecurityTest` 13/13 y 99 assertions;
  `CommissionMonthClosureTest` 23/23 y 197 assertions.
- Pint focal, lint PHP focal, `git diff --check`, `npm run build` y
  `npm run verify:assets`: correctos. El build actualiza `manifest.json` y
  sustituye únicamente el hash CSS obsoleto dentro de `public/build/`; la
  verificación final pasó sobre el commit limpio `e933afb`.
- No se ha ejecutado una sincronización real, el comando de descubrimiento con
  credenciales, una conciliación productiva de Palma ni una migración remota.

### Acciones manuales necesarias

1. Revisar/aplicar la migración en el entorno autorizado.
2. Ejecutar el descubrimiento read-only de `User` y confirmar un único campo
   laboral real antes de sincronizar noviembre.
3. Ejecutar el diagnóstico local de Palma con la réplica autorizada y comparar
   `--expected` solo cuando el negocio aporte un número verificable.
4. Esperar los checks de CI de tests, documentación y assets; no activar
   sincronizaciones ni cerrar noviembre desde esta rama.

### Riesgos y pendientes

- Salesforce real no se consultó; el campo laboral, su accesibilidad y su
  valor no están acreditados.
- El roster y el recuento productivo de Palma/Mallorca no están verificados;
  las cifras de pruebas son sintéticas.
- La delegación documental no pudo completar la edición; el agente principal
  aplicó el fallback y debe revisar el diff documental antes de abrir la PR.
- El validador documental y su suite deben ejecutarse con el cuerpo real de la
  PR y la pareja final base/HEAD; si Python no está disponible localmente, queda
  como check remoto pendiente.

### Entrega de la rama

La rama `codex/commissions-november-2026` está publicada en `origin` con
`e933afb3486f6b043aafc29a7247be462f06dda9`. `gh` no está instalado y el helper
de navegador no pudo iniciar (`CreateProcessWithLogonW failed: 1920`), por lo
que no se creó automáticamente una PR en borrador. El enlace de creación manual
es `https://github.com/Hispania-Real-Motor/informes-app-hrmotor/pull/new/codex/commissions-november-2026`.
No se hizo merge ni despliegue.

Docs-Impact: updated
Docs-Matrix-Impact: updated

## 2026-12-09 — Ajuste correctivo de detalle y logos de Campañas

- Alcance y estado: se trabajó desde `origin/main` en
  `43a6e0566a1795a2b1cda1e33b684a321308f5ac`, en el worktree independiente
  `C:\Users\Usuario\.codex\worktrees\campaign-logo-detail-fix\informes-app-hrmotor`,
  rama `fix/campaigns-logo-spacing-detail-simplification`. No se hizo merge,
  despliegue, acceso a producción, migración, sincronización ni publicación de
  generaciones.
- Cambios: Google Ads conserva `alt` y fallback, elimina solo sus atributos
  HTML `width`/`height` y pasa a `170px × 60px` en el CSS acotado de Campañas;
  Meta Ads y ChatGPT conservan `126px × 34px`. Se retiró únicamente el margen
  superior de `#campaignTables`, preservando el margen de título de `20px` y
  las acciones responsive. El detalle aplica siempre
  `advertisingDetailRows()` seguido de `commercialResultDetailRows()`; se
  retiraron estado, dropdown y binding del filtro obsoleto, conservando la
  clave legacy `campaigns.detailFilter.v1` para su limpieza.
- Archivos modificados: `resources/js/reports/campaigns-dashboard.js`,
  `resources/css/reports/leads-dashboard.css`,
  `tests/js/campaign-presentation.test.mjs`,
  `tests/Feature/CampaignDashboardTest.php`, `public/build/manifest.json`, los
  hashes Vite sustituidos bajo `public/build/assets/`,
  `docs/informe-campanas.md` y este handoff.
- Decisiones: se mantiene el orden de filtrado publicitario y resultado
  comercial; no se aplica el filtro a las filas originales, no se cambian
  KPI/rankings/gráficos/auditoría/exportaciones/filtros generales y no se
  toca backend, permisos, fuentes ni contratos de datos. El filtro permanece
  activo al ordenar y cambiar columnas; `Filtro` sigue siendo el control de
  columnas.
- Base de datos/configuración: sin migraciones, tablas, columnas, variables de
  entorno, configuración, sincronizadores o cambios de datos.
- Seguridad y rendimiento: no cambia autorización, consultas ni exposición de
  datos. Se mantiene la sanitización/fallback existente y se eliminan un
  control y listeners de presentación sin añadir peticiones ni estado mutable
  de datos.
- Validaciones locales: `node --test tests/js/campaign-presentation.test.mjs`
  pasa 69/69; la suite JS explícita de `tests/js/*.test.mjs` pasa 119/119;
  `pwsh -NoProfile -File scripts/run-testing-tests.ps1 -TestFile
  tests/Feature/CampaignDashboardTest.php -NoAnsi` pasa 74/74;
  `php -l tests/Feature/CampaignDashboardTest.php`, Pint en modo `--test` y
  `git diff --check` pasan. `npm run build` pasa y genera los hashes nuevos
  de Campañas; después del commit, `npm run verify:assets` también pasa con
  manifests y referencias coherentes.
- Documentación: `docs/informe-campanas.md` se actualizó con el comportamiento
  vigente y la no afectación de la matriz KPI. Se invocó
  `report_docs_maintainer`, pero quedó ejecutándose sin entregar resultado y
  fue cerrado; **fallback: revisión documental aplicada por el agente
  principal**. No se modifican `PROJECT_CONTEXT.md`, `DECISIONS.md` ni
  `docs/matriz-trazabilidad-kpi.md`, porque no cambia arquitectura ni ningún
  KPI, fuente, universo, fórmula o trazabilidad.
- Acciones manuales: hashes Vite versionados y verificados; crear la PR
  independiente y esperar los checks remotos. No se requiere configuración ni
  migración.
- Riesgos/pendientes: la verificación visual con navegador local no se ha
  ejecutado en esta sesión; la cobertura estática y las pruebas DOM sintéticas
  cubren el HTML, responsive CSS, fallback y persistencia de la regla al
  cambiar columnas. No hay datos pendientes ni riesgos de backend conocidos.

Docs-Impact: updated
Docs-Matrix-Impact: unchanged
Docs-Matrix-Reason: El cambio es de presentación de Campañas; conserva fuente, universo, filtros, cálculos, KPI y trazabilidad.
Docs-Matrix-Evidence: ["resources/js/reports/campaigns-dashboard.js", "resources/css/reports/leads-dashboard.css"]

## 2026-12-03 — Refinamiento UX/UI del informe de Campañas

- Alcance y estado: se revisó el diff completo desde la base indicada
  `43936688b56fc2c37dbf2a50c55cdadf1068967f` y se creó el commit local
  `29418c3` en la rama independiente
  `feat/campaigns-ux-filters-rankings-refinement`. El worktree
  `C:\Users\Usuario\.codex\worktrees\318b\informes-app-hrmotor` quedó limpio;
  no se modificó el otro worktree ni se hizo merge, despliegue o acceso a
  producción. El agente documental se limitó a modificar documentación.
- Delegación documental: se invocó `report_docs_maintainer` con el diff completo
  y el alcance de Campañas. El agente modificó exclusivamente este handoff y
  `docs/informe-campanas.md`, sin tocar código, tests, assets ni la matriz KPI.
- Presentación vigente documentada en `docs/informe-campanas.md`: Detalle usa
  el patrón común `filter-group`, conserva las opciones y el evento `change`,
  mantiene el botón Filtro y se adapta a móvil; el panel separa el título de la
  tabla `20px` y la tabla usa `border-collapse: separate` con
  `border-spacing: 0`. Google Ads usa logo de `60px`; Meta Ads y ChatGPT
  mantienen sus recursos, tamaño y fallback.
- El selector de columnas solo expone claves disponibles para la vista y la
  disponibilidad actual. Conserva en memoria las seleccionadas que quedan
  temporalmente fuera de disponibilidad para restaurarlas al volver, y rechaza
  eventos manipulados sin alterar `visibleColumns`. Las seis etiquetas de
  conversión usan `→`.
- El selector de rankings expone 13 claves exactas, oculta 17 claves, conserva
  nueve predeterminadas en su orden (`top_spend`, `top_impressions`,
  `top_leads_salesforce`, `top_opportunities`, `top_reservations`, `top_sales`,
  `top_purchases`, `best_ctr`, `best_cpc`) y deja cuatro opt-in
  (`best_cost_per_lead`, `best_cost_per_opportunity`,
  `high_spend_low_conversion`, `review_tracking`). La guardia rechaza la
  activación manipulada de las claves ocultas.
- Evidencia contrastada: `resources/js/reports/campaigns-dashboard.js`,
  `resources/css/reports/leads-dashboard.css` y
  `tests/js/campaign-presentation.test.mjs`. Las pruebas cubren el HTML del
  control Detalle, spacing y etiquetas, fallback de logos, catálogo de
  rankings, selección/restauración de columnas y eventos manipulados.
  Aunque la hoja CSS es compartida, el delta está acotado a `.campaigns-report`;
  no se identifica impacto efectivo en los otros cinco informes.
- Artefactos Vite: el `public/build/manifest.json` de este estado apunta a
  `assets/app-_yTmnPyL.css`, `assets/leads-dashboard-DuuN-UNK.css` y
  `assets/campaigns-dashboard-CZ4ff3fA.js`; los 27 assets y 2 manifests están
  versionados. La compilación posterior al commit fue reproducible después de
  completar Composer, que aporta las plantillas usadas por Tailwind.
- Trazabilidad y base de datos: no cambian fuente externa/campo API,
  sincronizadores, tablas/columnas locales, normalizadores, configuración,
  fecha pivote, universo, filtros de backend, exclusiones, identidad,
  deduplicación, fórmulas, umbrales, nulos, redondeos, auditorías,
  exportaciones, migraciones, backfills, variables de entorno ni datos. Se
  mantiene `Docs-Matrix-Impact: unchanged`; la razón y las rutas de evidencia
  quedaron en el documento funcional. No se modifica
  `docs/matriz-trazabilidad-kpi.md`, porque no hay discrepancia KPI real.
- Seguridad y rendimiento: no cambia autorización ni acceso a datos. Las
  guardas de presentación evitan activar claves no permitidas desde eventos
  manipulados y el selector filtra opciones sin realizar nuevas peticiones.
  No se consultaron Salesforce ni bases de datos, ni se ejecutaron
  sincronizaciones.
- Verificaciones: `php artisan test` pasa 1.915 pruebas (1.914 correctas y 1
  omitida); `node --test tests/js/campaign-presentation.test.mjs` pasa 69/69;
  `node --test tests/js/*.test.mjs` pasa 112/112; `node --check
  resources/js/reports/campaigns-dashboard.js`, `composer validate --strict`,
  `composer audit --locked --no-dev`, `git diff --check`, `npm run build` y
  `npm run verify:assets` pasan. El validador documental no pudo ejecutarse
  localmente porque este entorno no tiene `python` ni `py`, pero el check
  `docs-integrity` de la PR #176 terminó correctamente: sus 55 pruebas
  documentales y la validación del contrato de la PR pasaron en CI.
- Validación visual: se intentó iniciar la superficie CUA para revisar 1920,
  1440, 1024, 768 y 390px, pero el kernel Windows terminó con
  `CreateProcessWithLogonW failed: 32`; no se presenta esa comprobación como
  ejecutada. La hoja compartida queda acotada a `.campaigns-report`, por lo
  que no se requiere una corrección equivalente en los otros informes.
- Documentación modificada: `docs/informe-campanas.md` y este archivo.
  `PROJECT_CONTEXT.md`, `DECISIONS.md`, `docs/decisiones-negocio-pendientes.md`
  y `docs/matriz-trazabilidad-kpi.md` no cambian: no hay cambio de arquitectura,
  decisión irreversible, estado de negocio pendiente ni contrato KPI.

Docs-Impact: updated
Docs-Matrix-Impact: unchanged
Docs-Matrix-Reason: El cambio ajusta exclusivamente la presentación UX/UI de Campañas y sus guardas de selección; no cambia origen, cálculo, universo, filtros de backend, fórmulas ni contratos KPI o de auditoría.
Docs-Matrix-Evidence: ["resources/js/reports/campaigns-dashboard.js", "resources/css/reports/leads-dashboard.css"]

## 2026-12-03 — Corrección final de la PR #175

- Se continúa en la misma rama `fix/production-assets-consistency`, sin crear
  otra rama, worktree o PR, y sin force-push. La corrección parte del head
  publicado `b67d316e207d25194dfa48fbcbd44a069d650d1a`; no se accedió a
  producción ni se ejecutaron migraciones, sincronizaciones, backfills o
  despliegues.
- Causa del fallo documental: la prueba de limpieza de assets usaba
  `Docs-Impact: updated` con solo eliminaciones/renombrados de
  `public/build`, por lo que el validador rechazaba correctamente la ausencia
  de documentación. La fixture válida incorpora la guía y la prueba del
  validador; además se cubren la limpieza exclusiva con
  `Docs-Impact: none`/`outside-reports` y el rechazo negativo del contrato
  `updated` sin documento.
- El validador no se debilita: siguen bloqueadas eliminaciones de código o
  documentación, renombrados fuera de `public/build`, cambios de tipo,
  symlinks y controles documentales.
- El runbook de rollback TAR se corrige para validar metadatos de commit,
  contenido e inventario en una carpeta temporal, ambos manifests y todas las
  referencias antes de intercambiar directorios. Conserva el build sustituido,
  restaura automáticamente ante fallos parciales y solo elimina la carpeta
  temporal aislada después de validar el build activo. El rollback Git sigue
  siendo la vía preferida.
- Se añadió una prueba de integración aislada que copia el CSS real de Leads,
  ejecuta Vite, valida el build limpio, modifica el input y confirma que
  `verify:assets` detecta la compilación versionada obsoleta. No modifica los
  assets del repositorio.
- La descripción publicada de la PR #175 se revisó contra el validador:
  `Docs-Impact`, `Docs-Matrix-Impact` y la excepción
  `Docs-Outside-Paths` para `resources/views/partials/font-assets.blade.php`
  son compatibles; no requiere cambios de contrato. El parcial es
  infraestructura tipográfica sin lógica de negocio.
- Verificaciones de esta corrección: la prueba de assets aislada pasa 9/9;
  `node --test tests/js/*.test.mjs` pasa 107/107; `php artisan test` pasa con
  1.914 correctas, 1 omitida y 16.653 aserciones; `composer audit --locked --no-dev`,
  `npm run build`, `npm run verify:assets` y `git diff --check`
  también son correctos. El head publicado de la PR, `0bee9a1906fb1b2dce7a990cc6d46455b9abf4d7`,
  obtuvo los seis checks remotos en verde: `test`, `docs-integrity`,
  `october-provisional-mariadb`, `october-provisional-mysql`,
  `stock-mariadb-10-6` y `stock-mysql-8-0`. Este entorno sigue sin intérprete
  Python local; la evidencia CI cubre la suite documental y el validador real.
  La compilación versionada no se ha modificado.

## 2026-12-03 — Rebuild limpio y política de coherencia de assets

- Base y alcance: `origin/main` y `HEAD` partieron de
  `e88422766403598da726b61d3330158a7de633ad`; la rama de trabajo es
  `fix/production-assets-consistency` y el commit publicado de la implementación es
  `b67d316e207d25194dfa48fbcbd44a069d650d1a`. Se revisó el diff completo, sin acceso a
  producción, Salesforce ni bases de datos, y sin ejecutar migraciones,
  sincronizaciones, backfills o despliegues.
- Delegación documental: se invocó `report_docs_maintainer` con el diff y el
  alcance de los seis informes. El agente dejó las actualizaciones de
  `docs/informe-campanas.md` y `docs/ai/PROJECT_CONTEXT.md`, pero no entregó un
  cierre antes del límite de espera y fue cerrado. El agente principal revisó
  esos cambios, corrigió el estado de la delegación y completó el procedimiento
  de fallback manual conforme a `docs/guia-mantenimiento-documental.md`.
- Assets: el build canónico con Node `22.12.0` deja 29 ficheros en
  `public/build` (27 bajo `assets/` y dos manifiestos), frente a 62 ficheros
  previos. El tamaño pasa de 2.404.316 a 539.835 bytes. Se eliminaron 35
  hashes obsoletos y se incorporaron los dos hashes actuales de Campañas y
  Leads (Git detecta el CSS de Leads como un renombrado); `manifest.json` apunta a
  `campaigns-dashboard-BXjVG1r7.js` y `leads-dashboard-BTnaqA1L.css`.
  `fonts-manifest.json` permanece estable.
- Impacto de informes: Campañas es la única superficie con delta efectivo de
  presentación en los bundles recompilados; las diferencias CSS quedan
  limitadas a `.campaigns-report` y `.campaign-filter-actions`. Intereses,
  Llamadas, Comisiones y Stock comparten el CSS de Leads sin que las reglas
  modificadas seleccionen sus superficies; Reservas/Ventas mantiene su hoja
  específica. La resolución tipográfica común pasa a leer de forma determinista
  `fonts-manifest.json`, sin cambiar KPI, filtros de datos ni contratos.
- Trazabilidad: no cambian fuente externa/campo API, sincronizadores, tablas,
  columnas, normalizadores, configuración de negocio, fechas pivote, universos,
  exclusiones, identidad, deduplicación, fórmulas, redondeos, auditorías o
  exportaciones. `docs/matriz-trazabilidad-kpi.md` permanece sin cambios por
  `Docs-Matrix-Impact: unchanged`; `docs/informe-campanas.md` documenta el
  alcance de presentación y los artefactos vigentes.
- Política y seguridad: `.nvmrc` y CI fijan Node `22.12.0`; producción consume
  únicamente el build versionado y no ejecuta Node/npm/Vite. El parcial de
  fuentes usa `JSON_THROW_ON_ERROR`, valida el patrón de ruta y comprueba la
  existencia del fichero antes de emitir la URL. El verificador rechaza
  manifiestos incompletos, referencias fuera del build, assets no referenciados,
  symlinks, ficheros ignorados y diferencias respecto al árbol Git.
- Decisiones persistentes: `docs/ai/DECISIONS.md` registra el versionado
  canónico de assets, la paridad local/CI, la resolución determinista de fuentes
  y el rollback conjunto de código, manifiestos y assets. La guía documental
  permite la eliminación/renombrado de hashes únicamente dentro de
  `public/build`; documentos, código y controles siguen protegidos.
- Verificaciones ejecutadas:
  - `composer validate --strict`: correcto.
  - `composer audit --locked --no-dev`: correcto, sin advisories.
  - `php artisan test`: 1.915 pruebas, 1.914 correctas, 1 omitida y 16.653
    aserciones.
  - `php artisan test --filter=FontAssetsTest`: 1/1 correcta, 3 aserciones;
    Pint focal y `php -l` también correctos.
  - `node --test tests/js/*.test.mjs`: 106/106 correctas, incluidos los ocho
    casos del verificador de assets.
  - `npm run build`: correcto con Vite `8.3.4`; dos builds consecutivos con
    Node `22.12.0` produjeron hashes idénticos.
  - `npm run verify:assets`: correcto después del commit y después de una
    segunda compilación limpia; no quedan diferencias, ficheros no versionados
    ni ignorados bajo `public/build`.
  - `git diff --check`: correcto tras el último ajuste documental.
  - La suite completa de Pint se mantiene como deuda previa en ficheros PHP no
    modificados; el archivo PHP nuevo sí pasa Pint focal. No hay intérprete
    Python disponible para ejecutar localmente el validador documental y sus
    pruebas; CI debe ejecutarlos con el contrato de PR.
- Validación visual: el lanzador CUA de Windows falló con
  `CreateProcessWithLogonW failed: 32`; no se afirma validación visual. Quedan
  pendientes las comprobaciones manuales de los seis informes en los anchos
  definidos por la tarea.

Docs-Impact: updated
Docs-Matrix-Impact: unchanged
Docs-Matrix-Reason: El cambio actualiza artefactos versionados, resolución tipográfica y presentación de Campañas, sin alterar fuentes, universos, KPI, filtros de backend, fórmulas, redondeos ni auditorías.
Docs-Matrix-Evidence: ["resources/views/partials/font-assets.blade.php", "public/build/manifest.json"]

## 2026-12-03 — Integración del parche de seguridad en la PR de Campañas

- Alcance y ramas: se revisó la PR #173 (`fix/security-laravel-cve-2026-142611`)
  y se incorporó su merge de GitHub, `bdc2b873405d07b44e014eec8e2d75bd85eafa77`,
  en el worktree existente de `feat/campaign-dashboard-ui-refinement`. La rama
  de Campañas quedó integrada mediante `d3ddcea`; no se creó otra rama,
  worktree ni PR, no se utilizó force push y la PR #172 no se fusionó.
- Conflicto: el único conflicto fue `docs/ai/HANDOFF.md`. Se conservaron
  íntegramente la entrada de seguridad, las entradas de Campañas y el historial;
  se ordenó la entrada de seguridad antes de las de Campañas y no quedaron
  marcadores de conflicto ni duplicados producidos por la integración. No hubo
  conflictos en código de aplicación.
- Archivos de integración: `composer.lock` incorpora Laravel `v13.45.0` desde
  `origin/main` y `composer.json` permanece sin cambios; `docs/ai/HANDOFF.md`
  contiene la evidencia combinada y esta actualización. No se modificaron los
  archivos funcionales de Campañas durante la integración: se conserva
  `grid-column: span 3` en escritorio, el comportamiento de tablet/móvil y el
  resto de correcciones de la PR #172.
- Seguridad, base de datos y rendimiento: `composer audit --locked --no-dev`
  no encuentra advisories. No hay migraciones, backfills, cambios de variables
  de entorno, sincronizaciones, accesos a servicios externos ni despliegues;
  la actualización de framework no añade trabajo en runtime ni cambia
  autenticación, autorización, permisos, fórmulas o reglas de negocio.
- Dependencias: `composer install --prefer-dist --no-interaction` se intentó
  sobre este worktree, pero no terminó en un tiempo razonable; se detuvo solo
  el proceso exacto de Composer de esta tarea y se completó
  `composer install --prefer-dist --no-interaction --no-scripts`, con generación
  correcta del autoloader. No se ejecutó `composer update` en esta integración.
- Verificaciones locales del commit integrado:
  - `composer validate --strict`: correcto.
  - `composer audit --locked --no-dev`: correcto, sin advisories.
  - `php artisan test`: 1.913 correctas, 1 omitida, 1.914 pruebas y 16.650
    aserciones.
  - `node --test tests/js/*.test.mjs`: 98/98 correctas.
  - `npm run build`: correcto con Vite `8.3.4` en 3,43 s; el warning de
    deprecación de `module.register()` de Node no impidió el build. Los assets
    regenerados se restauraron y no forman parte del diff.
  - `git diff --check`: correcto y sin marcadores de conflicto.
- Validación visual: se intentó el navegador local, pero el lanzador CUA de
  Windows volvió a fallar con `trusted Node process exited unexpectedly` y
  `CreateProcessWithLogonW failed: 32`; no se afirma validación visual. Quedan
  pendientes las comprobaciones manuales en 1920, 1440, 1280, 1024, 768, 390 y
  360 px: alineación de Limpiar filtros, gaps, selector de detalle, rankings,
  recarga sin persistencia, fuente operativa inicial, navegación atrás/adelante
  y BFCache, errores JavaScript y desbordamientos.
- Documentación: la integración no cambia el origen, cálculo, presentación ni
  auditoría de los seis informes; por ello no se invoca `report_docs_maintainer`
  ni se modifican `docs/informe-*.md`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/ai/PROJECT_CONTEXT.md` o `docs/ai/DECISIONS.md`. La comprobación de
  protección de `main` mediante la API configurada devolvió 404, por lo que no
  se pudo confirmar su configuración desde este entorno; la PR #173 ya figuraba
  como `merged` al iniciar esta integración y no se forzó ningún bypass.
- GitHub: los seis jobs requeridos de la PR #172 terminaron correctamente sobre
  el head publicado: `test`, `docs-integrity`, `october-provisional-mariadb`,
  `october-provisional-mysql`, `stock-mariadb-10-6` y `stock-mysql-8-0`.
  El job `test` ejecutó y superó instalación PHP, `composer audit`, suite PHP,
  Pint, instalación frontend, build Vite y pruebas JavaScript. La PR #172
  permanece abierta y sin fusionar.

## 2026-12-03 — Parche de Laravel para CVE-2026-142611

- Base y alcance: worktree independiente desde `origin/main` actualizado en
  `924448163aade2c00e3d40607ca8744933770c2f`, rama
  `fix/security-laravel-cve-2026-142611`, ruta
  `C:\Users\Usuario\.codex\worktrees\fix-security-laravel-cve-2026-142611\informes-app-hrmotor`.
  No se modificó la PR #172 ni su worktree.
- Problema: `composer audit --locked --no-dev` detectaba
  `CVE-2026-142611` / `PKSA-nbbk-znnv-3y2b` en `laravel/framework v13.42.0`.
  El rango afectado comunicado por Composer es `<12.73.0|>=13.0.0,<13.43.0`.
- Solución: Composer resolvió `laravel/framework` a `v13.45.0`, primera versión
  disponible comprobada fuera del rango vulnerable y todavía dentro de
  Laravel 13. `composer.json` no cambia porque `^13.12` ya permite la versión
  corregida. Composer informó una operación de lockfile de una actualización,
  sin instalaciones ni eliminaciones; el diff solo contiene el registro de
  Laravel y una normalización de la URL de origen de `vlucas/phpdotenv` sin
  cambiar su versión.
- Seguridad: la auditoría base encontró una vulnerabilidad media; después de
  la actualización `composer audit --locked --no-dev` no encuentra advisories.
  No se ignoró el advisory, no se modificaron workflows, permisos ni controles
  de seguridad, y no se añadieron credenciales, secretos o excepciones.
- Compatibilidad y rendimiento: se mantiene PHP `^8.3`, Laravel 13 y todos los
  contratos de la aplicación. No hay cambios en autenticación, autorización,
  middleware, sesiones, consultas, sincronizadores, scheduler, comandos,
  informes ni lógica de negocio; el cambio no añade trabajo en runtime.
- Base de datos/configuración/operaciones: no hay migraciones, backfills,
  variables de entorno, sincronizaciones, accesos a Salesforce/Meta/Google ni
  acciones sobre producción. Las pruebas existentes usan fixtures y mocks.
- Verificaciones locales:
  - `composer validate --strict`: correcto.
  - `composer audit --locked --no-dev`: correcto, sin advisories.
  - `php artisan test`: 1.913 correctas, 1 omitida, 1.914 pruebas y 16.647
    aserciones.
  - `node --test tests/js/*.test.mjs`: 95/95 correctas.
  - `npm run build`: correcto con Vite; los artefactos generados se restauraron.
  - `git diff --check`: correcto.
- Nota de Composer: la primera actualización resolvió correctamente el lockfile,
  pero su hook existente `post-update-cmd` terminó con error porque ejecuta
  `php artisan boost:update` y este proyecto no tiene el namespace `boost`.
  La resolución final se verificó con la misma actualización localizada y
  `--no-scripts`; no se modificó ese hook porque es ajeno al CVE y CI instala
  desde el lockfile sin ejecutar `post-update-cmd`.
- Documentación: este handoff se actualiza por el protocolo del repositorio.
  No hay impacto documental en los seis informes, porque solo cambia una
  dependencia de infraestructura y no cambia su comportamiento, origen,
  cálculo, presentación, auditoría o trazabilidad KPI; por ello no se tocan
  `docs/informe-*.md`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/ai/PROJECT_CONTEXT.md` ni `docs/ai/DECISIONS.md`, y no se invoca
  `report_docs_maintainer`.
- Acciones manuales: desplegar el release aprobado con `composer.lock` y
  ejecutar `composer install --no-dev --prefer-dist --no-interaction`; no
  ejecutar migraciones ni sincronizaciones. Rollback: restaurar el release y
  lockfile anteriores y repetir `composer install`; esto reintroduce el riesgo
  CVE y requiere una nueva revisión de seguridad.
- Riesgos pendientes: el parche de framework puede cambiar detalles internos,
  aunque la suite local completa pasa. Debe completarse la CI remota de la PR;
  cualquier fallo de `composer audit` en GitHub debe tratarse como bloqueante.

## 2026-12-03 — Corrección de `current_month` y fuente operativa de Campañas

- Base y referencia revisada: `1891f846553aae177949780b7e7bdcb635041faf`, con
  `origin/main` en `924448163aade2c00e3d40607ca8744933770c2f`. La corrección
  funcional quedó publicada en `551b8b8fa4cae8c5d7f3281c3b6e3eb254ca13bc`
  dentro de `feat/campaign-dashboard-ui-refinement`, en el worktree aislado
  `C:\Users\Usuario\.codex\worktrees\campaign-ui-refinement\informes-app-hrmotor`.
- Resumen: la interfaz conserva el mes natural actual como `current_month` al
  iniciar y al resetear. Solo auto-selecciona `operational` para un usuario
  autorizado cuando el mes natural coincide con el mes completado que el
  controlador expone en `campaignOperationalDefaultMonth`; no salta a un mes
  anterior aunque exista una ejecución válida allí. Se respetan allowlist,
  permiso, deep links explícitos, cambios manuales y reset.
- Archivos documentales modificados: `docs/informe-campanas.md`,
  `docs/matriz-trazabilidad-kpi.md` y este handoff. No se modifican
  `docs/ai/PROJECT_CONTEXT.md` ni `docs/ai/DECISIONS.md`: no cambia arquitectura,
  módulos ni una decisión irreversible.
- Evidencia contrastada: `CampaignDashboardController::operationalDefaultMonth()`
  solo expone meses habilitados con `active_run_id` y run `completed`, con
  prioridad del mes actual; la vista expone permiso, allowlist y mes por defecto;
  `applyInitialCampaignPeriod()`, `defaultCampaignSourceForCurrentSelection()`,
  `operationalMonthForSelection()`, `syncCampaignOperationalSelector()`, el
  listener de `campaignDataSource` y el reset implementan la selección descrita.
  Los tests JS añadidos cubren mes natural operativo, mes sin ejecución
  completada, cambios manuales y reset; también se contrastó el deep link
  operativo existente.
- KPIs y auditoría: sin cambio de fuente externa/campo API, sincronizador,
  tabla/columna local, normalizador, fecha pivote, universo, filtros de datos,
  identidad, deduplicación, fórmula, umbral, nulos, redondeos, exportaciones ni
  auditorías. La matriz solo actualiza el contrato de presentación/selección
  inicial; no promueve ninguna ficha KPI.
- Base de datos/configuración/operaciones: sin migraciones, backfills, cambios
  de configuración, sincronizaciones, consultas Salesforce, consultas de base
  de datos ni datos productivos.
- Seguridad y rendimiento: se mantiene la allowlist y la autorización del
  controlador/servidor; el control cliente no concede acceso. La corrección no
  añade peticiones ni trabajo backend; el cambio manual recarga el dataset como
  antes y el reset limpia el estado operativo de presentación.
- Validación local completada: `node --test
  tests/js/campaign-presentation.test.mjs` — 64/64 correctas; `node --test
  tests/js/*.test.mjs` — 98/98 correctas; `php artisan test
  tests/Feature/CampaignDashboardTest.php` — 74/74, 785 aserciones; batería
  afectada de Campañas (10 archivos Feature) — 190/190, 1.857 aserciones;
  suite PHP completa — 1.913 correctas, 1 omitida, 1.914 pruebas y 16.764
  aserciones; `npm run build` — correcto con Vite; `git diff --check` —
  correcto. Los artefactos generados por Vite se restauraron y no forman parte
  del diff.
- Docs-Impact: `updated`.
- Docs-Matrix-Impact: `updated` (se corrige la trazabilidad del contrato de
  periodo/origen inicial; las fichas KPI permanecen sin cambios).
- Mantenimiento documental: se invocó `report_docs_maintainer` tras estabilizar
  código y pruebas. La ejecución quedó bloqueada sin devolver resultado final y
  se cerró; dejó cambios en `docs/informe-campanas.md`,
  `docs/matriz-trazabilidad-kpi.md` y este handoff, que fueron revisados por el
  agente principal. Se aplicó el fallback de revisión manual conforme a
  `docs/guia-mantenimiento-documental.md`. La matriz se actualiza únicamente
  en el contrato de periodo/origen inicial; las fichas KPI permanecen sin
  cambios. El validador documental Python queda pendiente: en este entorno no
  hay intérprete Python disponible.
- Validación visual: no pudo ejecutarse navegador end-to-end; el lanzador CUA
  falló con `trusted Node process exited unexpectedly; kernel reset` y el
  entorno registró `CreateProcessWithLogonW failed: 32`. No se afirma una
  comprobación visual ni se añadió un listener especulativo de `pageshow`/
  BFCache sin reproducibilidad. Las reglas de estado quedan cubiertas por los
  tests sintéticos y el build.
- GitHub final: la PR #172 permanece abierta, no es draft, no está mergeada y
  es mergeable; `base_sha` es `924448163aade2c00e3d40607ca8744933770c2f` y
  `head_sha` es `551b8b8fa4cae8c5d7f3281c3b6e3eb254ca13bc`. Los cuatro jobs de
  integración (`october-provisional-mariadb`, `october-provisional-mysql`,
  `stock-mariadb-10-6`, `stock-mysql-8-0`) terminaron en `success` y el último
  `Documentation integrity` (run 588) terminó en `success`. El job `test`
  terminó en `failure` antes de las pruebas, en `composer audit --locked
  --no-dev`, por el advisory medio `CVE-2026-142611` de
  `laravel/framework`; no se modifican dependencias ni workflows por esta
  tarea. El run documental anterior fallido (586) quedó superseded por los
  runs 587/588 tras corregir el contrato de la descripción. No se modifican
  workflows ni permisos, ni se hizo merge o despliegue.

## 2026-12-02 — Refinamiento visual y funcional del informe de Campañas

- Base, rama y worktree: `origin/main` en
  `924448163aade2c00e3d40607ca8744933770c2f`, rama
  `feat/campaign-dashboard-ui-refinement`, worktree aislado
  `C:\Users\Usuario\.codex\worktrees\campaign-ui-refinement\informes-app-hrmotor`.
- Resumen: se retiraron de la interfaz los bloques genéricos de aviso
  provisional; se ajustaron la rejilla de filtros, el espaciado KPI/Rankings y
  los títulos de las fichas; se normalizó la cabecera de detalle y se retiraron
  solo de ella los enlaces de exportación/auditoría; se establecieron defaults
  de Campañas sin persistencia entre visitas; y se ocultó Evolución mensual
  solo cuando no hay ningún valor numérico utilizable, aceptando el cero.
- Archivos de aplicación: `resources/css/reports/leads-dashboard.css`,
  `resources/js/reports/campaigns-dashboard.js` y
  `resources/views/reports/campaigns/index.blade.php`. Pruebas actualizadas:
  `tests/js/campaign-presentation.test.mjs` y
  `tests/Feature/CampaignDashboardTest.php`. Documentación actualizada:
  `docs/informe-campanas.md` y este handoff.
- Decisiones: se conserva sin cambios `CampaignDashboardDatasetService` y su
  `charts.monthly_evolution`, porque las pruebas del servicio ya acreditan la
  fuente mensual; la UI decide únicamente si existe una serie renderizable.
  El mes inicial es el mes natural actual de `Europe/Madrid`; una query inicial
  explícita se aplica una vez y se elimina de la URL. Las claves de preferencias
  de Campañas se eliminan/ignoran selectivamente y no se usa `localStorage.clear`.
  Los nueve rankings iniciales son, en orden: `top_spend`,
  `top_impressions`, `top_leads_salesforce`, `top_opportunities`,
  `top_reservations`, `top_sales`, `top_purchases`, `best_ctr`, `best_cpc`.
- Base de datos/configuración: sin migraciones, backfills, cambios de esquema,
  variables de entorno, sincronizaciones, comandos productivos ni despliegues.
- Seguridad: no se tocaron autenticación, autorización, CSRF, permisos,
  endpoints, rutas de exportación, auditorías internas ni el JSON del backend.
  No se añadieron secretos, datos productivos ni dependencias.
- Rendimiento: no se añadieron peticiones ni cálculos backend; se conservaron
  la cancelación de solicitudes, el identificador de versión de recarga y la
  protección contra respuestas tardías. La limpieza de almacenamiento se limita
  a las claves conocidas de Campañas.
- Pruebas y verificaciones:
  - `node --test tests/js/campaign-presentation.test.mjs`: 61/61 correctas.
  - `php artisan test tests/Feature/CampaignDashboardTest.php`: 74/74,
    785 aserciones.
  - Batería afectada de Campañas (10 archivos Feature): 190/190,
    1.857 aserciones.
  - `npm run build`: correcto con Vite; los artefactos generados se restauraron
    y no forman parte del diff de la PR.
  - `git diff --check`: correcto.
- Revisión documental: se invocó `report_docs_maintainer` conforme a la guía,
  pero no pudo iniciar ningún proceso por `CreateProcessWithLogonW failed: 32`
  y no modificó archivos. Se aplicó el fallback del agente principal: se revisó
  `docs/guia-mantenimiento-documental.md`, la evidencia de
  `CampaignDashboardDatasetService`, `docs/matriz-trazabilidad-kpi.md` y las
  secciones históricas de `docs/informe-campanas.md`; se añadió la sección
  vigente sin cambiar la matriz porque no cambian KPI, fuente, universo,
  fórmula, filtro backend ni auditoría. El validador Python queda pendiente si
  el intérprete no está disponible en el entorno local.
- Acciones manuales: ninguna. La inspección visual end-to-end en navegador no
  pudo ejecutarse por el mismo bloqueo del lanzador Windows; se cubrieron las
  reglas responsive mediante aserciones estáticas y el build Vite.
- Riesgos pendientes: validar visualmente en navegador la anchura natural del
  botón, el salto tablet/móvil y la cabecera del detalle. El comportamiento de
  ocultamiento contextual de rankings existente se conserva; el conjunto
  inicial del contexto `all` es el contrato de nueve fichas indicado arriba.

## 2026-12-02 — Alineación del botón «Limpiar filtros» de Campañas

- Base y rama: `origin/main` en `14fecd346fd5ea255586dad6d55b440d9fb7ae61`,
  rama aislada `codex/campaign-filter-actions-alignment`. El problema era que
  `.campaign-filter-actions` usaba `grid-column: span 2` en un grid de seis
  columnas y dejaba libre la última columna.
- Solución: `resources/css/reports/leads-dashboard.css` posiciona el bloque en
  las dos últimas columnas con `grid-column: -3 / -1`; en tablet usa
  `grid-column: 1 / -1` y conserva `justify-self: end`. La regla móvil sigue
  sobrescribiendo a `grid-column: auto`, con alineación derecha, ancho del
  contenedor y ancho natural del botón preservados.
- Alcance: no se modificaron Blade, JavaScript, componentes, filtros, lógica
  de datos, migraciones, configuración ni assets compilados. No cambia la
  arquitectura, un módulo ni una decisión técnica irreversible; por ello no
  se actualizan `PROJECT_CONTEXT.md` ni `DECISIONS.md`.
- Seguridad y rendimiento: el cambio es exclusivamente de layout CSS; no
  altera autenticación, autorización, datos, consultas, respuestas ni
  superficie de ataque, y no añade trabajo de runtime.
- Base de datos/configuración: sin migraciones, backfills, variables de
  entorno ni acciones manuales de despliegue. No se ejecutaron sincronizaciones,
  comandos productivos ni despliegues.
- Validación: `node --test tests/js/campaign-presentation.test.mjs` pasó con
  61/61; `php artisan test tests/Feature/GlobalResetFiltersUiTest.php` pasó con
  1/1 test y 8 aserciones; `npm run build` pasó; `git diff --check` pasó. El
  intento inicial con `--filter` no llegó a ejecutar tests por el descubrimiento
  de `tests/Unit/ExampleTest.php` en esta ruta de worktree; la ejecución directa
  del archivo afectado sí completó correctamente.
- Revisión documental: se invocó `report_docs_maintainer` para contrastar el
  diff con el informe de Campañas y la matriz; finalizó confirmando el impacto
  exclusivamente visual y sin cambios adicionales en esos documentos. No se
  hará merge ni despliegue desde esta tarea.
- Riesgos pendientes: el cambio depende de la estructura de seis columnas
  existente; si esa estructura cambia en una entrega posterior, habrá que
  revisar los límites explícitos y las sobrescrituras responsive.
- Revisión documental completada: `docs/informe-campanas.md` ya describe el
  ancho natural y la alineación derecha de «Limpiar filtros» en escritorio,
  tablet y móvil; `docs/matriz-trazabilidad-kpi.md` ya registra que esta regla
  de presentación no altera dataset, KPI, exportaciones, cierres ni snapshots.
  No se añaden cambios cosméticos a esos documentos, ni a
  `docs/decisiones-negocio-pendientes.md`.
- El validador `scripts/check_documentation_integrity.py` y sus pruebas quedan
  pendientes de ejecución local porque no hay intérprete Python disponible en
  este entorno (`python` solo resuelve al alias de WindowsApps). La revisión
  documental sí se realizó mediante el agente personalizado invocado; no fue
  necesario aplicar el fallback de agente no disponible.
- En la PR #171, el primer `docs-integrity` falló porque el validador exige un
  contrato distinto para el CSS no funcionalmente mapeado; se corrigió la
  descripción a `Docs-Impact: updated`, justificando el cambio del handoff y
  manteniendo `Docs-Matrix-Impact: unchanged`. El rerun de `docs-integrity`
  pasó. Los seis checks vigentes del SHA publicado —`test`,
  `october-provisional-mariadb`, `october-provisional-mysql`,
  `stock-mariadb-10-6`, `stock-mysql-8-0` y `docs-integrity`— quedaron en
  `success`; el fallo anterior queda histórico en GitHub y no corresponde al
  resultado vigente.

## 2026-12-01 — Corrección de la secuencia operativa de PR #169

- Base revisada: `a4bd3ebae5aca7d05a93541e32c718320090127a`; el commit anterior
  de la rama era `bad7a0f66716ca7c5246021ac7a3be695d49e1a5`. El ajuste es
  exclusivamente documental en `docs/operaciones-produccion.md` y este
  `HANDOFF.md`; no modifica PHP, JavaScript, migraciones, datos ni producción.
- Problema corregido: el runbook ordenaba preparar la atribución antes de
  añadir el mes a la allowlist, aunque
  `BuildCampaignOperationalAttributionCommand` exige que el mes ya esté
  habilitado. La secuencia vigente queda: verificar despliegue/backups/esquema
  y configuración; añadir las allowlists; ejecutar `config:cache`; comprobar
  el resolutor central; validar fuentes locales; preparar con `--confirm`;
  revisar incidencias/cobertura; activar solo con aprobación; validar UI y
  JSON; y documentar la reversión retirando la allowlist sin borrar datos.
- Se mantiene el fail closed, la separación entre habilitación y evidencia,
  preparación y activación: una allowlist no activa ni certifica una
  atribución comercial, y no se introducen permisos, flags específicos de
  diciembre ni activaciones automáticas. No cambia la ejecución productiva ni
  se ejecutan sincronizaciones, activaciones, despliegues o merge.
- `PROJECT_CONTEXT.md` y `DECISIONS.md` no se actualizan: no cambia la
  arquitectura, un módulo ni una decisión técnica irreversible.
- Validación local: `git diff --check` y la revisión del diff final son
  correctos. El validador documental y sus pruebas no arrancan localmente
  porque este entorno no tiene intérprete Python; el check remoto
  `docs-integrity` sí pasó en el commit publicado `3e1e631`. Los seis checks de
  la PR #169 sobre ese SHA —`test`, `october-provisional-mariadb`,
  `october-provisional-mysql`, `stock-mariadb-10-6`, `stock-mysql-8-0` y
  `docs-integrity`— finalizaron con `success`. Este registro documental no
  cambia la aplicación; se repetirá CI sobre el SHA final.

## 2026-12-01 — Habilitación mensual reutilizable de Leads y Campañas

- Base revisada: `a4bd3ebae5aca7d05a93541e32c718320090127a` (`origin/main`).
  La feature está publicada en la rama
  `codex/monthly-operational-periods-december-2026`; se leyó el diff completo y
  `git status`. No se hizo merge, despliegue, sincronización, consulta a
  Salesforce ni acceso a base de datos productiva.
- Alcance funcional contrastado: habilitación mensual reutilizable desde
  `2026-12` para Leads/Intereses y Campañas, aliases históricos
  `october_2026`/`november_2026`, allowlists canónicas `YYYY-MM`, resolutor
  común, selector frontend, lectores/proyecciones existentes, comandos y
  automatizaciones. Comisiones, Stock y atribución oficial quedan fuera; no
  hay migraciones ni acciones productivas.
- Se invocó el agente personalizado `report_docs_maintainer` sobre el diff
  completo y los informes afectados. Terminó modificando únicamente
  documentación; el agente principal revisó sus cambios y después ajustó el
  runbook y el mapa del validador para cubrir el contrato y la automatización
  compartida.
- Documentación actualizada: `docs/reglas-negocio-leads.md`,
  `docs/informe-campanas.md`,
  `docs/Documentacion_general_informes_y_contraste_salesforce.md`,
  `docs/matriz-trazabilidad-kpi.md`, `docs/operaciones-produccion.md`,
  `docs/informe-llamadas.md`, `docs/informe-reservas-ventas.md`,
  `docs/informe-comisiones.md`, `docs/informe-stock.md`,
  `docs/guia-mantenimiento-documental.md`,
  `docs/ai/PROJECT_CONTEXT.md`,
  `docs/ai/DECISIONS.md` y este `HANDOFF.md`. No se modifica
  `docs/decisiones-negocio-pendientes.md`: el diff no cambia una decisión de
  negocio; las discrepancias técnicas se conservan aquí y en las decisiones
  técnicas.
- Contrato vigente documentado: `SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS`
  gobierna la selección HTTP de Intereses y
  `CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` la de Campañas. Los flags mensuales
  específicos de octubre/noviembre son compatibilidad histórica; no se
  reconoce una variable mensual específica de diciembre. Los aliases solo
  traducen URLs históricas y no habilitan evidencia.
- La allowlist se distingue de disponibilidad/evidencia: un mes puede ser
  seleccionable sin tener proyección o run local activo. En Campañas,
  `prepared` no es `active`; la activación mueve el puntero solo después de
  revalidar fuente Interest, proyección, UTM, fingerprints, relaciones y
  cutoffs. Los lectores repiten la comprobación de punteros y referencias y
  fallan cerrado ante cambios. No se afirma disponibilidad de `2026-12`.
- Evidencia de presentación y auditoría: la selección de Intereses usa
  `/informes/leads?period=<alias|YYYY-MM>` y los JSON de resumen/KPI/tablas
  existentes; las rutas de auditoría y CSV oficial rechazan provisional. La
  fuente operativa de Campañas permanece bajo acceso de informe y
  Administración/Dirección, usa el mismo run para tarjetas/detalle/rankings y
  exporta solo agregados de auditoría; las respuestas provisionales son
  `no-store, private`. No se abren auditorías individuales ni se exponen UTM,
  IDs Salesforce o payloads.
- Discrepancia pendiente de implementación: `ProjectOperationalInterestKpisCommand`
  y `OperationalInterestCurrentAutomation` validan actualmente el mes mediante
  el dominio de Campañas (`CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` o flags
  históricos), mientras el controlador HTTP de Intereses consulta su allowlist
  de Leads. No se resolvió por documentación ni se debe interpretar como una
  afirmación de disponibilidad.
- Base de datos/configuración: ningún cambio documental describe una migración
  nueva, backfill, dato productivo o variable de entorno que no exista en el
  diff. La configuración de allowlists debe aplicarse únicamente en un
  despliegue autorizado; habilitar `2026-12` requiere evidencia local activa y
  la ejecución supervisada de build/activate según los comandos existentes.
- Riesgos y pendientes: la configuración de diciembre no implica disponibilidad
  de datos y requiere validación operativa supervisada. El pipeline compartido
  de proyección/automatización sigue validando el mes mediante el dominio de
  Campañas, mientras la selección HTTP de Intereses usa su allowlist propia;
  queda como diferencia técnica documentada para una decisión futura, sin
  cambiarla en esta entrega.
- Pruebas y verificaciones finales: lint PHP de 21 archivos sin errores; batería
  focal Pest de Leads/Campañas/CLI/automatizaciones `145` tests, `144` correctos,
  `1` omitido y `1.225` aserciones; tests JavaScript `94/94`; Pint `--test` y
  `git diff --check` correctos; `composer validate --strict` correcto; `composer
  audit --locked --no-dev` sin avisos; `npm run build` correcto y los 27 destinos
  del manifest existen. La suite PHP completa obtuvo `1.914` tests, `1.910`
  correctos, `3` fallos y `1` omitido; los tres fallos se reprodujeron aislados
  como `33/33` correctos y son una prueba de rendimiento de Stock y dos pruebas
  de monitorización operacional sensibles al estado/tiempo del entorno. CI
  confirmó correctamente el job `test` en el HEAD publicado.
- Validaciones documentales: `git diff --check` correcto tras la revisión y un
  comprobador local con Node confirmó los destinos Markdown de los trece
  documentos modificados. Se intentó ejecutar
  `scripts/check_documentation_integrity.py` con la base y HEAD indicados y una
  descripción temporal con `Docs-Impact: updated` y
  `Docs-Matrix-Impact: updated`, pero Python solo está disponible como stub de
  `WindowsApps`; el validador no arrancó. Las pruebas de
  `tests/documentation/` tampoco pudieron arrancar por la misma ausencia de
  intérprete. El job remoto `docs-integrity` ejecutó las 51 pruebas documentales
  y validó la PR correctamente sobre su base, HEAD y descripción reales.
- No se ejecutaron migraciones, sincronizaciones, comandos productivos ni
  consultas Salesforce externas. La suite local usa fixtures y bases de prueba;
  los seis checks CI del HEAD publicado —test, dos MariaDB, dos MySQL y
  docs-integrity— finalizaron correctamente.

## 2026-11-27 — Herencia mensual y edición de objetivos de jefes de tienda

- Rama: `codex/store-manager-targets-monthly-inheritance`, creada desde
  `origin/main` en `99f066021819743b07096956dc5e78033135fa35`. La entrega se
  publica con commits normales en la PR #163 hacia `main`; no se hace merge,
  despliegue, importación real ni cambio productivo.
- Objetivo: eliminar la necesidad de importar un CSV cada mes desde noviembre
  de 2026, manteniendo octubre como referencia importada inmutable y sin
  mezclar estos objetivos con Area Manager ni con el plan histórico de
  Delegaciones.
- Implementación: `StoreManagerCommissionTargetService` materializa la cadena
  mensual desde la primera referencia persistida disponible hasta el mes
  consultado, con límite de 120 meses, transacción, bloqueo de filas y una
  inserción únicamente de claves ausentes. Los valores propios existentes
  prevalecen; la cadena puede ser octubre → noviembre → diciembre → enero.
  `CommercialCommissionDashboardService` y la pantalla Coeficientes llaman al
  mismo flujo, de modo que un objetivo queda persistido antes de servirlo como
  evidencia económica. Una lectura posterior no reescribe un mes completo.
- Protección de cierres: no se materializan meses Delegaciones
  `pending_approval` ni `definitive`; `reopened`, `provisional` y una ausencia
  de fila de cierre permanecen utilizables. La edición vuelve a bloquear la
  fila de Delegaciones dentro de la transacción y rechaza cambios en
  `pending_approval`/`definitive`. El cierre Financieros no bloquea esta
  operación y no se modifica ningún cierre, snapshot o aprobación.
- Auditoría: la migración aditiva
  `2026_11_27_120000_add_monthly_provenance_to_store_manager_commission_targets.php`
  añade `source_type`, `source_month`, `modified_by` y la tabla
  `store_manager_commission_target_events`. Importación, herencia y edición
  administrativa conservan operación, actor cuando existe, mes de origen y
  valores anteriores/nuevos. Octubre mantiene el hash, etiqueta y contrato de
  referencia 34/907/499.
- Administración: la sección separada «Objetivos de jefes de tienda» reutiliza
  la ruta existente de configuración con un marcador explícito de formulario;
  solo acepta valores enteros no negativos por `store_key`. El servidor toma
  nombre, zona y procedencia de la fila persistida; solo Admin puede escribir.
  Octubre se muestra como solo lectura.
- Archivos funcionales modificados: servicio y modelo de objetivos, modelo de
  eventos, migración aditiva, importador histórico, dashboard, readiness,
  controlador/vista/ruta de Coeficientes y
  `tests/Feature/StoreManagerCommissionTargetInheritanceTest.php` y la guarda
  de procedencia de `CommercialCommissionClosureService`. No se
  modificaron Campañas, fórmulas económicas, assets compilados, permisos de
  otros informes ni fuentes externas.
- Documentación actualizada: `docs/informe-comisiones.md`,
  `docs/matriz-trazabilidad-kpi.md`, `docs/ai/PROJECT_CONTEXT.md`,
  `docs/ai/DECISIONS.md`, `docs/guia-mantenimiento-documental.md`, el mapa y
  la prueba del validador documental, y este handoff. El agente personalizado
  `report_docs_maintainer` se intentó invocar, pero la sesión alcanzó el límite
  de agentes; se aplicó el procedimiento documental como fallback del agente
  principal y se revisó el diff documental manualmente.
- Pruebas/verificaciones ejecutadas: `npm run build` correcto y los bundles
  históricos restaurados para no ampliar el diff; `git diff --check` correcto.
  El primer CI detectó un conflicto de visibilidad del helper del test y un
  nombre de índice demasiado largo en MariaDB; ambos se corrigieron en esta
  iteración. También se añadió el mapeo documental explícito de los modelos de
  objetivos y se eliminó el falso impacto transversal de una ruta nueva.
  La ejecución siguiente (`45971913928`) confirmó `docs-integrity` y
  `october-provisional-mariadb`, pero `test` encontró que los tres lotes de
  auditoría pasaban arrays PHP directamente a `insertOrIgnore()` para la
  columna JSON `metadata`; la serialización se corrigió en el importador y en
  el servicio de herencia/edición, manteniendo los lotes y la idempotencia.
  La ejecución posterior (`45974404618`) confirmó de nuevo los dos checks
  anteriores, pero el test local reveló que el `upsert` de edición necesitaba
  incluir las columnas no nulas de la fila en su inserción SQLite, aunque no
  formen parte de las columnas actualizadas; también se normalizó en el test
  la comparación de `updated_at` por valor, no por identidad de objeto Carbon.
  La corrección local pasa 9 pruebas/44 aserciones de herencia, 5/20 del
  importador y 102/660 de los tres focales restantes de Comisiones, usando
  únicamente la clave sintética de CI en el proceso de prueba.
  PHP/PHPUnit locales sí están disponibles mediante el PHP 8.4 de Herd y los
  focales indicados pasan; Pint local y la suite completa quedan pendientes de
  confirmación remota. No se ejecutó `php artisan migrate`, ningún comando de
  importación real ni sincronización externa.
- Pruebas focalizadas confirmadas localmente:
  `php artisan test --filter=StoreManagerCommissionTargetInheritanceTest`
  (9/9, 44 aserciones),
  `php artisan test --filter=StoreManagerCommissionTargetImportTest` (5/5,
  20 aserciones) y los focales de Fórmulas, Readiness y Dashboard (102/102,
  660 aserciones). Deben confirmarse Pint, la suite completa y CI, incluido
  el job MariaDB provisional.
- Operación posterior: desplegar código y migración en el mismo release,
  confirmar que octubre ya tiene sus 34 filas importadas y abrir Coeficientes
  en noviembre con un administrador. Validar primero lectura/dry-run y luego
  la edición de un valor sintético en un entorno autorizado; no ejecutar
  importaciones reales ni reabrir cierres desde esta tarea.

## 2026-11-27 — Revisión documental `report_docs_maintainer` (fallback local)

- Se invocó `report_docs_maintainer`; su resultado indicó que la revisión debía
  cerrarse mediante el procedimiento local de fallback. Se revisó el diff
  completo del worktree frente a `b563137` (HEAD del worktree: el mismo commit
  base, con cambios sin commit) y se preservaron los cambios ajenos.
- Documentación actualizada: `docs/reglas-negocio-leads.md`,
  `docs/informe-comisiones.md`,
  `docs/Documentacion_general_informes_y_contraste_salesforce.md` y
  `docs/matriz-trazabilidad-kpi.md`. No se tocaron PHP, JavaScript, Blade,
  configuración funcional, migraciones, tests ni datos. No se actualizó
  `PROJECT_CONTEXT.md`: no cambian módulos ni arquitectura. `DECISIONS.md` se
  actualizó separadamente para registrar el fallback ejecutivo.
- Evidencia contrastada: `ExecutiveDailyDatasetService` mantiene la generación
  oficial como preferente y usa `OperationalInterestMonthlyReader` solo como
  fallback local; la ausencia de fuente/cobertura queda como `null` presentado,
  no como cero. `ReportUserAccess`, los dos controladores de Intereses y los
  datasets aplican el acceso provisional de Admin/Dirección/Comercial con
  `salesforce_user_id`, el ámbito `owner_key` HMAC antes de filtros/agregados y
  exclusión de técnicos en distribuciones comerciales. Dirección abre Call
  Center y Contact Center sin recibir acciones de administración.
- Tests funcionales modificados que sustentan el cambio: `ExecutiveSummaryPageTest`,
  `MonthlyInterestProvisionalReaderTest`, `October2026ProvisionalInterestReaderTest`,
  `CallCenterCommissionDashboardTest`, `CommissionVisibilitySecurityTest` y
  `tests/js/leads-unavailable.test.mjs`. No se inventaron cifras, no se
  consultaron Salesforce/bases de datos ni se ejecutaron sincronizaciones.
- Validaciones documentales: `git diff --check` frente a `b563137` correcto y
  los destinos de enlaces Markdown locales revisados sin referencias faltantes.
  Se intentó ejecutar `scripts/check_documentation_integrity.py`, pero el único
  `python.exe` disponible es el stub de `WindowsApps` y no arranca; además no
  se dispone del cuerpo real de la PR para completar `--pr-body-file`. Queda
  pendiente ejecutarlo en CI con base,
  HEAD y la descripción real de PR. No se ejecutó ninguna prueba de aplicación
  ni comando de producción en esta revisión documental.
- Discrepancia técnica pendiente: la nueva ruta de fallback ejecutivo no tiene
  un test focalizado añadido en este diff que cubra toda la cadena de fuente
  operativa, revalidación de punteros y salida `null`; la documentación la
  mantiene como evidencia de implementación pendiente de auditoría, no como
  KPI verificado. También permanece pendiente la auditoría de 23 campos de la
  matriz para los KPI provisionales y de Comisiones.

## 2026-11-27 — Hotfix de Resumen, Intereses y Comisiones

- Base revisada: `b563137` (`origin/main`) durante la implementación y
  posteriormente integrada sobre `3a3486e` (`origin/main`) en la rama
  `codex/hotfix-summary-interests-commissions`; no se hizo despliegue ni
  operación sobre producción.
- Resumen: la clave interna `leads` se conserva por compatibilidad, pero su
  etiqueta visible es `Intereses`. Cuando no existe generación oficial, el
  motor puede leer únicamente el mes operativo validado localmente, con límites
  diarios reales y estado provisional/parcial; si la fuente no cubre el corte,
  el valor sigue siendo `null`, nunca un cero sustitutorio. Reservas y Ventas
  conservan sus lectores, fórmulas y controles de calidad.
- Intereses: Administración, Dirección y Comercial pueden consultar octubre y
  noviembre provisionales cuando el flag y la fuente son válidos. El Comercial
  requiere Salesforce User ID y queda restringido en servidor al `owner_key`
  HMAC de `ObservedInterestOwnerProjection` antes de agregaciones, filtros,
  opciones y metadatos. Los usuarios técnicos y «Desbloqueos HR» se excluyen
  de cuadros/rankings comerciales, sin alterar el total global; se eliminan
  códigos visibles, el sufijo HMAC, «Asignación no acreditada» del cuadro y los
  banners provisionales extensos. Las páginas administrativas siguen siendo
  solo de administración.
- Comisiones: Dirección puede abrir las pestañas Call Center y Contact Center;
  exportaciones, auditorías, cierres, snapshots y operaciones administrativas
  mantienen sus permisos existentes.
- Archivos funcionales: controladores de Intereses, `ReportUserAccess`,
  `ObservedInterestOwnerProjection`, lectores/datasets ejecutivo y provisional,
  vistas/JavaScript de Resumen e Intereses, y pruebas focalizadas de Intereses,
  Resumen y Comisiones.
- Base de datos/configuración: no hay migraciones ni variables nuevas. No se
  ejecutaron sincronizaciones, backfills, comandos de scheduler ni acceso a
  producción.
- Seguridad y rendimiento: el alcance comercial se aplica antes de SQL
  agregado y no depende de parámetros del cliente; no se consulta Salesforce
  en HTTP ni se exponen recuentos globales a Comerciales. La fuente operativa
  reutiliza filas locales y punteros existentes.
- Verificación disponible: `git diff --check` correcto y
  `node --test tests/js/leads-unavailable.test.mjs` correcto (27/27).
  PHP/Composer y npm no están disponibles en esta sesión; por ello no fue
  posible ejecutar lint PHP, la batería PHPUnit focalizada ni `npm run build`.
  Deben ejecutarse en Herd/CI antes de desplegar. El validador documental se
  intentó ejecutar, pero el entorno solo expone el stub de WindowsApps; queda
  pendiente en CI junto con el cuerpo real de la PR.
- Acciones pendientes: confirmar en CI las pruebas PHP focalizadas, el build y
  la disponibilidad real de generación/fuente operativa de Intereses. Si no
  existe ninguna fuente local válida, la recuperación mínima es completar y
  activar el run operativo mensual mediante el proceso administrativo existente;
  no se debe reconstruir ni certificar históricamente desde HTTP.

## 2026-11-30 — Correcciones finales del PR #166

- Se corrigió la asignación operativa en lectura de Call/Contact Center. El
  resolver reutiliza la vigencia del roster de Contact Center, las identidades
  acreditadas de Call Center y las claves HMAC existentes; no altera snapshots,
  no inventa zonas y no cambia la elegibilidad comercial.
- `ownerFilterOptions` vuelve a excluir en ámbito global las filas con
  `owner_is_technical`, `owner_key` nulo o `missing`, y conserva la clasificación
  por nombre para proyecciones antiguas. Desbloqueos HR continúa en los KPI
  globales, pero no en tablas o selectores de comerciales.
- El frontend oculta por completo conclusiones vacías, formatea agrupaciones
  numéricas con `Intl.NumberFormat('es-ES', { useGrouping: true })` y actualiza
  badge/período con la respuesta realmente seleccionada.
- Campañas no requirió cambios: `monthlyPlatformInvestment()` ya consume la
  evidencia económica y las exclusiones de `metricRows()` por plataforma; se
  mantienen moneda, universo, fórmulas y cierres existentes.
- Archivos funcionales: `ObservedInterestDelegationResolver`,
  `CallCenterCommissionDashboardService`,
  `October2026ProvisionalInterestDashboardDatasetService` y
  `resources/js/reports/leads-dashboard.js`. Regresiones añadidas en los
  lectores de octubre/noviembre, el resolver y el test JavaScript de Intereses.
- Base de datos/configuración: no hay migraciones ni variables nuevas; no se
  ejecutaron sincronizaciones, reconstrucciones, despliegues ni operaciones en
  producción.
- Verificación local: lint PHP y `git diff --check` correctos; `node --test
  tests/js/leads-unavailable.test.mjs` correcto (29/29). La batería PHPUnit
  focalizada no pudo arrancar porque falta `vendor/autoload.php`; `npm run
  build` queda pendiente de la disponibilidad de dependencias en CI.
- Seguridad/rendimiento: el ámbito del comercial sigue fijándose en servidor
  antes de agregados y opciones; el resolver usa consultas locales cacheadas
  por fecha, sin Salesforce en directo ni consultas N+1. La validación remota
  de la PR debe confirmar los tres checks habituales y el build.
- La primera ejecución remota del hotfix detectó una incompatibilidad de
  MariaDB strict mode al agrupar una delegación observada mediante `CASE`; la
  corrección añade el campo base requerido y fusiona los buckets efectivos, sin
  cambiar el resultado funcional. También se completó en la descripción del PR
  el bloque `Docs-Outside-*` para el servicio transversal del Resumen.
- `report_docs_maintainer` fue invocado para esta revisión, pero el entorno no
  pudo crear procesos (`CreateProcessWithLogonW failed: 32`) y no devolvió una
  revisión utilizable. Se aplicó el fallback local exigido: contraste del diff
  con las reglas y la matriz, actualización documental mínima y revisión de
  coherencia; no se hicieron cambios cosméticos.

## 2026-11-26 — Ajustes finales de revisión de Campañas

- La tabla de detalle de Campañas conserva el dataset compartido y las
  exportaciones, pero muestra inicialmente solo campañas con un resultado
  comercial confirmado positivo; el selector permite volver a todas las
  campañas y conserva la elección entre recargas y cambios de periodo.
- «Limpiar filtros» vacía únicamente los filtros aplicables y conserva el
  período, `source` y fechas seleccionados; en particular, no devuelve un mes
  operativo válido a `last_30_days` ni cruza cierres económicos.
- `CommercialCommissionDashboardTest` alinea el stub de reseñas con la firma
  vigente de `forMonthAndDelegations`, incluido el parámetro opcional
  `refresh`; es una corrección de compatibilidad del test y no cambia fórmulas,
  umbrales, cierres ni KPIs de Comisiones.
- Dirección recupera la clasificación operativa que ya tenía; las operaciones
  administrativas de construcción y activación siguen protegidas para Admin.
- Se documenta la activación explícita de
  `commercial-commissions-refresh-internal-reviews` mediante
  `OPERATIONS_SCHEDULED_TASK_KEYS`, sin tocar `.env` de producción, cierres ni
  snapshots. No hay migraciones ni cambios de base de datos.
- Seguridad: no se amplían permisos administrativos ni se modifican estados
  económicos. Rendimiento: el filtro reutiliza las filas ya cargadas y no
  añade consultas por campaña; los enlaces de exportación conservan su URL al
  cambiar el filtro.
- Pruebas ejecutadas: `node --test tests/js/*.test.mjs` (88/88),
  `node --check` de los módulos de Campañas, `npm run build`, coherencia del
  manifest con los archivos existentes y `git diff --check`. Los focales PHP
  `CampaignOperationalAttributionTest` (13/13, 115 aserciones) y
  `CampaignDashboardTest` (72/72, 767 aserciones), con la clave sintética de
  CI, y Pint sobre los PHP modificados también pasan; los checks remotos deben
  confirmar la suite Laravel completa.
- Validador documental y pruebas de `tests/documentation` pendientes en este
  entorno: el único `python.exe` disponible es el stub de WindowsApps y no se
  dispone del cuerpo real de la PR para completar el contrato. No se inventó
  una descripción ni se consultaron Salesforce o bases de datos.
- Tras corregir la firma del stub de reseñas, `CommercialCommissionDashboardTest`
  pasa 60/60 con 509 aserciones. La suite completa pasa 1.853 tests, con un
  caso omitido y 16.477 aserciones; localmente se ejecutó con
  `-d max_execution_time=0 -d disable_functions=set_time_limit` porque un
  controlador existente fija 120 segundos durante la suite Windows. Pint
  sobre la prueba PHP modificada también pasa.

## 2026-11-26 — Corrección de checks de la PR de Comisiones y Campañas

- Se mantuvieron los assets compilados nuevos y se conservaron byte a byte los
  hashes existentes de `public/build/assets`, evitando que el validador
  documental interprete una recompilación normal como eliminaciones o
  renombrados históricos.
- La descripción de la PR declara el impacto documental de Campañas y
  Comisiones, la ruta operativa transversal y la justificación de que no cambia
  ninguna fórmula comercial.
- No hay migraciones, cambios de configuración, permisos, aprobaciones,
  snapshots, cierres, importaciones ni despliegues. No se cambia la lógica
  económica ni se modifica ningún informe fuera del alcance declarado.
- El job remoto `october-provisional-mariadb` ya había pasado. La suite PHP
  remota quedó interrumpida tras `CommercialCommissionApiTest` sin resumen de
  aserciones; debe confirmarse en la nueva ejecución tras este commit.

## 2026-11-19 — Campañas: UX de filtros, tabla y rankings

### Revisión documental — report_docs_maintainer

- Se contrastó el diff completo frente a `dd30757f8966dc2cf33c276efd8e9dc982b33418`.
  El impacto real queda limitado a la presentación de la pestaña Campañas y a
  los rankings; no hay cambio de fuente, tabla, columna, sincronizador,
  fórmula económica, permisos, API, CSV, auditoría ni base de datos.
- Se actualizaron `docs/informe-campanas.md` y
  `docs/matriz-trazabilidad-kpi.md` con los seis rankings visibles, sus
  ordenaciones y nulos, el formato de porcentajes, la retirada visual de
  Estado actual/Filtros avanzados y los límites de auditoría. No se promovieron
  fichas KPI a verificadas.
- No se consultaron Salesforce ni bases de datos ni se ejecutaron
  sincronizaciones. El validador documental requiere una descripción de PR;
  queda pendiente ejecutarlo con `--pr-body-file` y los SHA disponibles.

- Rama: `feature/campanas-ux-rankings-filtros-20261119`. SHA base:
  `dd30757f8966dc2cf33c276efd8e9dc982b33418`.
- La revisión mantiene la atribución, los cierres económicos, permisos y fuentes
  locales. No hay migraciones, cambios de `.env`, sincronizaciones ni despliegue.
- La tabla de campañas queda siempre visible con scroll interno, elimina «Estado
  actual» del selector y de la vista, conserva Campaign ID oculto por defecto,
  renombra «Columnas» a «Filtro» y presenta CTR con dos decimales. Los filtros
  avanzados se desactivan retirando su interfaz y listeners exclusivos.
- Los rankings obligatorios (mejor/peor CTR, mejor/peor CPC y mayor/menor
  porcentaje de oportunidades) se normalizan frente a localStorage y se muestran
  por defecto. El backend ordena valores válidos y no convierte `null` en cero;
  el porcentaje usa el campo canónico `lead_to_opportunity` de las atribuciones.
- Se retiró el texto de integración pendiente y la etiqueta de vista general.
  Las tarjetas de ranking usan `h3`, estructura vertical común, Instrument Sans y
  barras rojas sólidas. El diagnóstico conserva su flujo autorizado y ahora
  gestiona payload vacío sin lanzar una excepción.
- Verificación: `node --check resources/js/reports/campaigns-dashboard.js`,
  `node --test tests/js/campaign-presentation.test.mjs` (44/44) y `git diff --check`
  correctos. PHP, Composer y npm no están disponibles en esta sesión; lint PHP,
  suite Laravel y build quedan pendientes de CI/Herd.
- Riesgo pendiente: validar visualmente la altura de tabla, el orden de los seis
  rankings y la presencia de intereses/costes con datos reales en Venta y
  Tasación. El SHA final se añadirá tras el commit de revisión.

## 2026-11-18 — Normalización de meses en guía de periodos cerrados

- Se normalizan estrictamente los meses públicos de `period_advice` aceptando
  `YYYY-MM-01` y `YYYY-MM`, con meses inválidos descartados antes de construir
  controles visuales. La guía vuelve a mostrar «Ver mes cerrado completo» para
  `2026-10-01` y conserva «Ver mes actual».
- Una selección explícita de «Últimos 30 días» ya no se confunde con la carga
  inicial implícita: muestra el bloqueo económico y ambas alternativas sin
  sustituir fechas. La recuperación automática inicial conserva su condición
  original y no cambia cierres, permisos, fuentes ni URL de selecciones
  explícitas.
- Pruebas añadidas en `tests/js/campaign-presentation.test.mjs` y
  `tests/Feature/CampaignDashboardTest.php`. JS focalizado: 44/44 correcto;
  `git diff --check` correcto. PHP, Pint y Vite no están disponibles en esta
  sesión y quedan pendientes para CI/Herd.

## 2026-11-18 — Selector de periodos y meses económicos cerrados

- El selector de Campañas identifica el bloqueo público del backend cuando un
  periodo predefinido cruza parcialmente un mes cerrado. El backend conserva
  la protección contra prorrateo y solo añade `availability.period_advice` con
  el tipo y los meses afectados; no expone snapshots, auditoría ni cifras.
- La UI distingue el bloqueo económico de una ausencia real de campañas,
  ofrece «Ver mes actual» y «Ver mes cerrado completo» cuando son verificables,
  y conserva intactas las selecciones personalizadas explícitas. El valor
  predeterminado «Últimos 30 días» se reubica una sola vez al mes actual ante
  este bloqueo, sincronizando Inicio, Fin, Periodo y URL antes de recargar.
- No hay migraciones, cambios de permisos, fuentes nuevas, prorrateos ni
  cambios de cifras. No se altera la protección del backend ni la selección de
  origen comercial. Las peticiones obsoletas siguen descartándose mediante el
  identificador de recarga existente.
- Archivos funcionales: `app/Services/Campaigns/CampaignDashboardDatasetService.php`,
  `resources/js/reports/campaigns-dashboard.js` y
  `resources/views/reports/campaigns/index.blade.php`.
- Verificación: `node --test tests/js/campaign-presentation.test.mjs` pasó (42/42)
  y `git diff --check` pasó. PHP no está disponible en el entorno de esta
  sesión, por lo que la lint/suite PHP queda pendiente de CI/Herd.
- Pendiente manual: validar visualmente 18/10–17/11 y 01/11–17/11 con datos de
  referencia y generar capturas antes/después para la PR independiente. No se
  hizo merge ni despliegue.

## 2026-11-18 — Activación segura de la cadena diaria de Campañas

- El orquestador reutiliza runs operacionales exitosos del día, comprueba el
  estado persistido de dependencias reintentadas y aplica una política de
  calidad antes de aceptar la atribución preparada; `salesforce_only` se trata
  como incidencia informativa cuando la cobertura e integridad son completas.
- La activación automática es una bandera separada y falsa por defecto:
  `CAMPAIGN_OPERATIONAL_DAILY_AUTO_ACTIVATE_ENABLED`; no se usa un umbral
  numérico arbitrario de incidencias. No se modifican fuentes oficiales ni
  cierres económicos.
- No se ejecutaron proveedores reales ni cambios de producción. PHP/Composer
  no están disponibles localmente; la validación completa queda para CI.
- Las dependencias se reclaman mediante `OperationalTaskService` con su reserva
  exacta; Opportunities y Opportunity–Interest se reutilizan solo si sus
  cutoffs persistidos cubren el Interest operacional actual.

## 2026-11-18 — Corrección del contrato documental de Campañas

- El mapeo de `config/campaign_operational.php` se mantiene explícitamente en
  el dominio `campaigns` del validador, con una prueba de regresión dedicada.
  La guía documental explica que esta ruta solo contiene configuración del
  orquestador y no constituye una excepción `Docs-Outside-Paths`.
- No hay cambios de base de datos, producción, credenciales ni proveedores.
- La validación local de Python no está disponible; se deja a CI junto con la
  suite documental. `git diff --check` debe ejecutarse antes de entregar.
- La excepción documental de esta entrega se limita al propio validador y sus
  evidencias de control; las rutas funcionales de Campañas permanecen mapeadas.
- La descripción de la PR no declara rutas funcionales fuera de informe.
- El contrato de descripción conserva `Docs-Impact: updated` para esta revisión.
- El catálogo compartido se declara como infraestructura fuera de informes.

## 2026-11-16 — Campañas: presentación y disponibilidad operativa

- Objetivo: hacer visible la atribución operativa respaldada por la respuesta
  vigente del summary y mejorar la presentación del informe sin modificar sus
  cálculos. Rama aislada `codex/campaign-ux-availability-20261116`, base
  `origin/main` `460b5e5` (incluye #146 y #149). El usuario abrió la PR Draft
  #151; no se fusionó ni desplegó desde esta tarea.
- Archivos funcionales: `resources/js/reports/campaigns-dashboard.js`,
  `resources/views/reports/campaigns/index.blade.php`,
  `resources/css/reports/leads-dashboard.css`, tres logotipos locales en
  `public/brand/` y `tests/js/campaign-presentation.test.mjs`. Documentos:
  `docs/informe-campanas.md`, `docs/matriz-trazabilidad-kpi.md` y este handoff.
- Decisión: la UI separa capacidades de Interest/atribución y Opportunity
  según `availability` de la respuesta actual. Octubre operativo puede
  presentar `leads_salesforce` atribuido y mantiene cerradas columnas/filtros
  comerciales si Opportunity está bloqueada; noviembre los habilita solo si
  su cobertura consta como disponible. Sin atribución, la tarjeta «Intereses
  generados» muestra `—`, nunca un cero inventado. La fuente oficial y sus
  auditorías conservan su contrato. La petición obsoleta no puede reponer un
  estado anterior; la URL conserva fuente y fechas personalizadas admisibles.
  La revisión posterior de #151 reconoce el payload oficial completo por
  `period_mode=interest_pivot` o `availability.mode=official_complete`; un
  modo ausente/desconocido sin ese contrato y un error definitivo cierran las
  capacidades comerciales hasta otra respuesta válida, sin borrar preferencias.
  Los resultados y costes mensuales nulos no se reconstruyen como cero desde
  otras columnas; un cero real permanece visible.
- Presentación: ChatGPT es una tercera tarjeta local con cinco guiones y aviso
  de integración pendiente, sin proveedor backend. Se retira el scroll proxy
  superior, Detalle precede a Rankings y se oculta únicamente el texto agregado
  de exclusiones; el helper de elegibilidad y sus metadatos siguen intactos.
  Los archivos de imagen suministrados por el usuario se incorporaron como
  `google-ads-logo.png`, `meta-logo.webp` y `chatgpt-logo.png` en `public/brand/`.
- Base de datos y configuración: ninguna migración, variable nueva, escritura
  de journal, cierre económico, sincronización ni cambio de permisos.
  En la revisión de la PR #151 se actualizó solo `composer.lock`: Laravel
  13.34.0 → 13.40.0 y `laravel/prompts` 0.3.17 → 0.3.25, requisitos mínimos
  para resolver GHSA-63hm-g96r-2m2q detectada por el audit de CI. No se cambió
  `composer.json` ni código PHP.
  Seguridad: selección operativa sujeta a rol/flag y validación backend;
  `no-store, private` y auditoría individual siguen sin ampliarse. Rendimiento:
  una sola petición de summary, sin nueva consulta remota ni SQL, y se eliminan
  listeners/cálculos de ancho del proxy.
- Verificación local comunicada: 39 pruebas JavaScript focalizadas y 70 pruebas
  JavaScript totales superadas; `node --check`, `git diff --check` y
  `pnpm run build` correctos. El build requirió instalar dependencias y descargar
  fuentes con acceso externo; sus artefactos generados se restauraron para no
  incluirlos en este commit. Laragon aporta PHP 8.3, Composer y Python fuera
  del PATH, mientras CI usa PHP 8.4. `composer audit --locked --no-dev` y
  `composer validate --strict` pasan tras el cambio mínimo de lock. Pasaron
  46 pruebas documentales (`unittest`, una omitida) y el validador local con
  `Docs-Impact: updated` y `Docs-Matrix-Impact: updated`. PHPUnit, MariaDB 11,
  Pint y los checks documentales del SHA final se comprobarán en CI de #151. Estas
  pruebas sintéticas no verifican el bundle desplegado ni los datos productivos.
   El SHA correctivo estabiliza también dos aserciones de
   `StockSaleValidityServiceTest`: los fixtures de julio usan un rango histórico
   explícito en vez de la ventana móvil de 120 días que dejó de incluir el 20 de
   julio al avanzar la fecha de CI. No cambia el servicio ni la semántica de Stock.
- Despliegue humano posterior a revisión: generar `npm run build`, publicar el
  bundle y `public/build/manifest.json` del mismo release y comprobar que la
  ruta del manifest sirve el asset de ese commit. Probar con administrador
  autorizado los meses octubre/noviembre, fuente oficial y provisional,
  columnas y filtros disponibles, tabla/Rankings, móvil y ausencia de datos
  inventados. Inspeccionar caché de navegador/intermediaria si el síntoma
  persiste. No se inspeccionó el asset productivo, por lo que no se atribuye
  el bloqueo observado a una única causa. Rollback: release previo completo,
  incluidos bundle y manifest; sin operación sobre datos.
- Riesgos: falta validación visual real y CI PHP/MariaDB; cobertura
  Opportunity de octubre continúa bloqueada hasta nueva evidencia, sin
  desbloqueo visual; comprobar las proporciones y el contraste de los logos
  entregados en escritorio y móvil antes de publicación.

## 2026-11-13 — Campañas operativas provisionales de octubre y noviembre

- Objetivo: atribuir en una fuente administrativa aislada Interests operativos
  UTM v2 sin modificar la atribución ni la publicación oficial. Archivos
  funcionales: `CampaignOperationalAttributionBuilder.php`, comandos
  `BuildCampaignOperationalAttributionCommand.php` y
  `ActivateCampaignOperationalAttributionCommand.php`, migración
  `2026_11_19_120000_create_campaign_operational_attributions.php`, ampliación
  del matcher/dataset/controladores/Blade/JS de Campañas y sus pruebas. CI
  añade la suite focal al job MariaDB 11. Documentos: informe de Campañas,
  matriz KPI, operaciones, generaciones de Interests y los tres documentos AI.
- Base de datos: tres tablas aditivas de mes, run y atribución. Lease y puntero
  se comprueban en transacción; `build()` deja el run `prepared` sin cambiar
  el puntero y la activación administrativa lo revalida antes de moverlo.
  Runs anteriores y cierres permanecen. La migración requiere inspección
  manual ante DDL parcial; su `down()` es inocuo y no borra evidencia.
- Seguridad: `source=operational` solo para administrador y flag propio de
  Campañas por mes, ambos desactivados por defecto e independientes de Interests;
  `no-store, private`, lectura local, UTM descifrados solo en CLI y claves HMAC
  persistidas. Auditoría y CSV de atribución solo exponen agregados por campaña;
  auditoría KPI individual y CSV individual no se abren. No hay
  credenciales, payloads ni datos personales en el nuevo diagnóstico HTTP.
- Rendimiento: lotes Interest de 500 e inserciones de 100, sin SOQL por fila ni
  sincronización en HTTP. Coste y latencia de producción pendientes de medición.
- Evidencia: pruebas sintéticas de atribución, filtros, seguridad y JS según
  `CampaignOperationalAttributionTest` y suite de Campañas; PHPUnit completo,
  Pint, build y MariaDB 11 deben confirmarse en CI del SHA final. No hay
  validación real de UTM, cierre ni relaciones productivas en esta PR.
- Operación manual: aplicar migración solo tras aprobación; revisar UTM v2,
  cierre de octubre, cobertura abierta de noviembre y snapshot directo
  posterior al último Opportunity con huella válida y cutoffs compatibles;
  ejecutar `campaigns:build-operational-attribution` por mes con `--confirm`,
  contrastar recuentos y activar el run revisado por separado mediante
  `campaigns:activate-operational-attribution <mes> <run> --confirm`.
  Después habilitar el flag propio del mes y probar vista administrativa.
  Reversión de lectura: apagar flag; conservar punteros y filas. Riesgos:
  cobertura histórica no certificada, relaciones ambiguas que anulan KPI
  Opportunity, cambio de fuentes que vuelve obsoleta la atribución y latencia
  productiva no medida. Octubre cerrado mantiene huella independiente de
  sincronizaciones publicitarias posteriores, pero una edición de contenido
  del snapshot vigente la invalida aunque el recuento no cambie.

## 2026-11-13 — PR #147: cobertura acotada de actividad Task/Event

- Objetivo: evitar que una Task/Event nueva, ausente o con `WhatId` cambiado
  bloquee toda la actividad válida, sin presentar una cobertura parcial como
  inventario completo. `OperationalInterestActivitySync` conserva la identidad
  afectada con `quarantined_at` y motivo seguro, cuantifica las filas admitidas
  y en cuarentena y proyecta solo las verificadas y no borradas. Las variaciones
  de hash admitidas se siguen contabilizando. `status.active` comprueba también
  la compatibilidad con la versión activa de Intereses; `pointer_recorded`
  identifica por separado un puntero histórico. El dashboard llama mínimos
  observados a los recuentos parciales y aclara que las actividades pertenecen
  a la cohorte de Intereses de noviembre, aunque su fecha sea otra.
- Archivos funcionales: `OperationalInterestActivitySync.php`,
  `OperationalInterestMonthlyReader.php`,
  `October2026ProvisionalInterestDashboardDatasetService.php`,
  `resources/js/reports/leads-dashboard.js`, sus pruebas PHP/JS y migración
  `2026_11_17_140000_add_operational_activity_quarantine.php`. Documentos:
  `docs/reglas-negocio-leads.md`, `docs/salesforce-interest-generations.md`,
  `docs/operaciones-produccion.md`, `docs/matriz-trazabilidad-kpi.md` y estos
  tres documentos de contexto/decisiones/traspaso.
- Base de datos: migración aditiva para dos columnas de cuarentena e índice en
  filas, y contador/indicador de completitud en runs. No reescribe actividades
  históricas ni toca la publicación oficial. Aplicar antes del código nuevo
  solo tras autorización de despliegue; una estructura parcial requiere
  inspección manual y no debe repararse borrando evidencia.
- Seguridad: los motivos de cuarentena son códigos cerrados; HTTP y estado
  administrativo entregan solo recuentos, nunca IDs, payloads, mensajes remotos
  ni relaciones individuales. Se mantienen rol, flag, lease fenced y bloqueo
  de activación. La observación no acredita historia ni gestión comercial.
- Rendimiento: sin SOQL por actividad ni relecturas indefinidas; bloques de 250
  `WhatId`, páginas de 500 y presupuesto de 3.000 consultas/páginas. La
  verificación añade consultas SQL acotadas por bloque y la lectura HTTP solo
  consulta resumen versionado. Medición real de MariaDB/API pendiente de CI y
  de una operación autorizada posterior; no afirmar benchmark productivo.
- Pruebas: escenarios sintéticos de alta tardía, ausencia, cambio de relación
  incluso entre bloques, soft delete, fecha ausente, reanudación, presupuesto y
  puntero incompatible. En el SHA funcional `39c5eb0`, GitHub Actions pasó
  PHPUnit completo (1.745 pruebas, una omitida, 15.586 aserciones), Pint (13
  archivos), build, 61 pruebas JavaScript, whitespace y la suite de actividad
  sobre MariaDB 11 (18 pruebas, 94 aserciones). Documentation integrity pasó
  tras actualizar `Docs-Outside` en la descripción de la PR (46 tests del
  validador y 26 rutas revisadas). Localmente pasaron 61 pruebas JavaScript,
  `node --check` y `git diff --check`; no hay PHP/Composer/npm/Python utilizables
  en este worktree. El commit documental final deberá comprobarse de nuevo en
  Actions. No se ejecutó Salesforce ni se cambió producción.
- Acción manual: revisar migración y CI, integrar/desplegar solo con aprobación
  posterior; mantener scheduler apagado y ejecutar la CLI remota solo después
  de autorización. Conservar los runs previos. Riesgo residual: Salesforce
  puede cambiar después de la segunda lectura; hard deletes purgados y
  relaciones no observables no se acreditan como historia exacta.

## 2026-11-12 — actividad operativa y calidad de noviembre de Interests (PR Draft pendiente)

- Tarea: completar el primer bloque del dashboard de noviembre sin alterar la
  generación publicada ni convertir actividad observada en gestión acreditada.
  Se añadió un snapshot administrativo local de calidad de procedencia y una
  fuente Task/Event aislada, fijada al run operativo de Intereses. Los nuevos
  KPI provisionales son recuento de actividades no borradas e Intereses
  filtrados con actividad; gestionados, potenciales sin trabajar, llamadas
  atendidas, elegibilidad comercial y comparativas siguen no disponibles.
- Código y tests: `OperationalInterestMonthlySync`,
  `OperationalInterestMonthlyReader`,
  `October2026ProvisionalInterestDashboardDatasetService`,
  `OperationalInterestQualitySnapshot`, `OperationalInterestIdentity`,
  `OperationalInterestActivitySync`, ambas CLI operativas, JS del dashboard,
  `OperationalInterestMonthlySyncTest`, `OperationalInterestActivitySyncTest`
  y JS de estados; CI amplía la suite MariaDB 11. Documentos: reglas de
  Interests, generaciones, operaciones, matriz, guía y los tres documentos
  `docs/ai` pertinentes.
- Base de datos: migraciones aditivas `2026_11_17_120000` (snapshot de calidad)
  y `2026_11_17_130000` (clave HMAC de vínculo, runs/filas/resúmenes de
  actividad y puntero compatible). Aplicar migraciones antes del código web
  en un despliegue autorizado; no reescriben runs antiguos ni borran evidencia
  al retroceder. La versión de #146 ya activa carece de clave y requiere una
  nueva sincronización operativa antes de preparar actividad.
- Seguridad e integridad: el diagnóstico conserva únicamente contadores,
  nunca procedencias originales desconocidas. La actividad vincula solo
  `WhatId` comprobado, con dos lecturas acotadas, lease fenced, checkpoints
  transaccionales y activación bajo bloqueo del puntero. Los IDs permanecen en
  tablas restringidas; HTTP recibe agregados. `APP_KEY` es parte de la identidad
  HMAC, por lo que una rotación exige un plan específico. Un fallo de actividad
  deja Intereses visibles y la actividad no se publica parcialmente.
- Rendimiento: bloques de 250 Interests, páginas de 500, presupuesto persistido
  de 3.000 consultas y 3.000 páginas/lotes por run; sin SOQL ni barrido del
  journal en HTTP. Medir API, SQL, memoria y latencia con volumen real tras
  autorización; no extrapolar el tiempo de fixtures sintéticas a producción.
- Pruebas: JS local, 61/61; `git diff --check`, correcto. Actions en
  `d8847a0`: PHPUnit completo, 1.735 superadas, una omitida y 15.535
  aserciones; MariaDB 11 correcto, incluida la suite nueva de actividad
  (8 pruebas, 43 aserciones); Documentation integrity correcto. Pint detectó
  una referencia de clase totalmente cualificada en el servicio nuevo;
  se corrigió el estilo y el SHA final deberá ejecutar de nuevo Pint, build,
  JavaScript y ambos workflows. No se ejecutó Salesforce real, migración
  productiva ni sincronización productiva.
- Manual/riesgos: mantener flag y scheduler apagados hasta autorización
  independiente. Auditar la distribución real de 4.431 sin clasificación y el
  contador de soft deletes antes de explicar la diferencia de siete; revisar
  reloj UTC/PHP/MariaDB/Madrid del cutoff observado. Task/Event puede cambiar
  después de la segunda lectura; no acredita historia al cutoff, actor,
  contacto ni resultado telefónico. Los demás informes siguen aislados y son
  bloques posteriores. No cerrar ni fusionar #145 de forma automática.

## 2026-11-12 — PR #146: precedencia de versiones operativas mensuales

- Tarea: impedir que un run antiguo reanudado sustituya una versión mensual
  operativa más reciente. El cambio en `OperationalInterestMonthlySync.php`
  ordena candidatas por `(effective_cutoff_at UTC, run_id)`, comprueba la
  precedencia en preparación y reclamación y la revalida con bloqueo en la
  transacción de activación. Una candidata superada conserva filas, incidencias,
  contadores, fase y checkpoint; queda `failed/superseded` sin nueva lectura
  Salesforce. La versión activa y la generación oficial permanecen intactas.
- Archivos funcionales modificados: servicio y
  `tests/Feature/OperationalInterestMonthlySyncTest.php`. Documentos: este
  handoff, `docs/operaciones-produccion.md`,
  `docs/salesforce-interest-generations.md`, `docs/reglas-negocio-leads.md`,
  `docs/matriz-trazabilidad-kpi.md` y `docs/ai/DECISIONS.md`.
- Base de datos/configuración: no se añade migración, tabla, índice, variable
  de entorno ni scheduler. La regla usa el puntero y runs existentes. No se
  modifica F2, F2M, F5, journals históricos ni publicaciones oficiales.
- Seguridad: comparación definitiva bajo `lockForUpdate` del mes y lease
  fenced; error de estado seguro sin IDs ni mensajes remotos. Las huellas HMAC
  diagnósticas actuales admiten correlación entre IDs con valores idénticos;
  se evalúa aislamiento por registro como trabajo versionado posterior, sin
  romper la semántica ni la reanudación de huellas persistidas.
- Rendimiento: una lectura acotada del run activo por prepare/claim/activate,
  ninguna consulta SQL por Interest ni SOQL adicional. `MAX_REMOTE_PAGES_PER_BATCH=10`
  permite nueve páginas completas y rechaza la décima sin persistir ese lote;
  las pruebas cubren ambos extremos.
- Pruebas añadidas: A falla tras checkpoint, B activa con cutoff posterior,
  A reintenta sin SOQL; empate de cutoff por ID; control final de activación;
  nueve páginas admitidas. Se conservan tests de lease/concurrencia y
  paginación. En el SHA `262c94c789f9e7e500e654d606d3556dcebf53be`,
  GitHub Actions CI pasó: PHPUnit completo 1.726 pruebas, 1 omitida y 15.480
  aserciones; MariaDB 11 (suite operativa 18 pruebas, 100 aserciones), Pint,
  build y whitespace pasaron. Documentation integrity también pasó. El
  ejecutable PHP local no estuvo disponible; `git diff --check` pasó en local.
- Acciones manuales/riesgos: revisar la PR y sus checks antes de integrar;
  desplegar y ejecutar cualquier lectura productiva solo bajo autorización
  independiente. Un cutoff posterior acredita una observación operativa más
  reciente, no una fotografía histórica. El aislamiento HMAC por registro
  requiere estrategia compatible de formato/rotación para runs preexistentes.

## 2026-11-12 — sincronización operativa mensual de Interests (en revisión)

- Objetivo y solución: nueva fuente provisional por mes para consultar
  `Interes__c`, mapear, comprobar dos veces cobertura/identidad, conservar
  última observación válida con incidencias por cambio, poner mapeos
  individuales en cuarentena y activar atómicamente una proyección de
  dashboard. No se reutiliza una F2 no verificada como F2M/F5 ni se modifica
  `verification.verified`; revisiones productivas 2–4 y límite de tres
  revisiones permanecen intactos. La PR Draft #145 no se modificó: solo se
  reutilizó `InterestMonthlyDifferenceClassifier`; su migración/flujo estricto
  no son necesarios para esta entrega operativa y podrían cerrarse como
  sustituidos después de revisión humana.
- Código/CI: `OperationalInterestMonthlySync.php`,
  `InterestMonthlyDifferenceClassifier.php`,
  `OperationalInterestMonthlyReader.php`,
  `SyncOperationalInterestsCommand.php`,
  `LeadDashboardController.php`,
  `October2026ProvisionalInterestDashboardDatasetService.php`, nueva migración
  `2026_11_16_120000_create_operational_interest_months.php`,
  `OperationalInterestMonthlySyncTest.php`, `resources/views/reports/leads/index.blade.php`,
  `.github/workflows/ci.yml`,
  validador documental y su prueba. Documentación: generaciones, operaciones,
  reglas de Interests, Campañas, Llamadas, Reservas/Ventas, matriz, guía y
  `docs/ai/{HANDOFF,PROJECT_CONTEXT,DECISIONS}.md`.
- Base de datos: cuatro tablas nuevas para puntero mensual, runs, filas
  funcionales minimizadas e incidencias por ID/categoría. No hay datos reales
  escritos. `owner_name_ciphertext` se cifra con `APP_KEY`; huellas de categorías
  usan HMAC. El `down()` no elimina evidencia. Migrar solo tras autorización
  independiente y con backup/preflight; no habilitar el flag sin un run activo
  revisado. No hay nuevas variables obligatorias; el flag de noviembre ya
  existe y permanece apagado por defecto.
- Seguridad: CLI exige `--allow-salesforce-read` para `run`/`sync-current`;
  status y HTTP no exponen IDs, valores de campos, payloads, SQL ni tokens.
  La vista conserva admin, feature flag, no-store/private y fallo cerrado.
  SQL directo fuera del contrato Laravel exige desactivar la vista y preparar
  una nueva versión revisada; la fuente no certifica hard deletes o historia.
- Rendimiento: lotes keyset de 500 filas, máximo 250 lotes confirmados y 300
  intentos remotos persistentes por run entre dos
  lecturas, escritura agrupada y checkpoint en una misma transacción; ninguna
  transacción SQL queda abierta durante SOQL. La proyección se construye fuera
  de HTTP en lotes; el lector usa puntero/resumen/proyección con comprobación
  final. Requiere medir duración, llamadas, memoria y latencia con volumen
  productivo después de un despliegue autorizado; no se ejecutó Salesforce.
- Verificaciones locales: catorce pruebas nuevas y 79
  aserciones correctas, incluido volumen sintético 9.330/4 cambios
  (38 consultas keyset simuladas; 49,35 s de pared en Windows),
  cuarentena, reanudación, lease, cobertura y HTTP ligero. Suite completa,
  MariaDB 11, Pint, build, documentación y CI deben confirmarse para el SHA
  final; no declararlos verdes antes de comprobarlos. `git diff --check` pasó
  en la revisión intermedia.
- Acciones manuales y riesgos: revisar PR y CI, autorizar despliegue/migración
  separadamente, presupuestar API, ejecutar `prepare/status/run/status` de
  noviembre bajo supervisión, conciliar `observed = admitted + quarantined` y
  habilitar el flag solo tras aprobar el run. F5/actividad, gestión comercial,
  generación oficial y otros informes no consumen este puntero. Cutoff limita
  pertenencia, no valores históricos; hard deletes y SQL directo no se
  detectan automáticamente. Rollback conserva tablas, runs y evidencia.

## 2026-11-12 — reapertura de candidatos y detalle financiero del aprobador

- Problema corregido: un candidato de Comisiones en `pending_approval` no se
  podía retirar sin aprobarlo primero, y el `commission_auditor` asignado como
  aprobador de Financieros solo recibía el resumen agregado, insuficiente para
  revisar la fotografía que iba a certificar.
- Comportamiento: Administrador/IT o Dirección pueden reabrir un candidato
  pendiente o un definitivo con motivo mínimo de diez caracteres. El cierre
  pasa a `reopened`, conserva snapshot y versión, registra evento con actor,
  motivo, scope y transición, y la siguiente preparación crea `N+1`.
  `provisional`/`reopened` se rechazan sin mutar el cierre.
- Autorización y datos: solo un `commission_auditor` que sea el aprobador activo
  asignado a `financials`, y solo al seleccionar ese scope, recibe el dashboard
  financiero completo de solo lectura. Usa candidato en `pending_approval`,
  definitivo en `definitive` y live en `provisional`/`reopened`. La vista
  financiera compartida fuerza diagnósticos ocultos; no amplía otros scopes,
  administración, reapertura, configuración, penalizaciones ni exportaciones.
  Asignaciones ajenas, inactivas, eliminadas o incoherentes fallan cerradas.
- Archivos funcionales y pruebas: se modifican
  `CommercialCommissionDashboardController.php`,
  `CommercialCommissionAuditProjectionService.php`,
  `CommercialCommissionClosureService.php`, las vistas de auditoría, preparación
  y aprobación, `CommissionMonthClosureTest.php` y
  `CommissionScopeApproverTest.php`. Se reutiliza `financial-tab.blade.php` sin
  alterar fórmulas financieras.
- Documentación: actualizados `docs/informe-comisiones.md`,
  `docs/informe-comisiones-financieras.md`, la documentación general y este
  handoff. `docs/matriz-trazabilidad-kpi.md` no cambia porque se conservan
  fuentes, campos, fecha pivote, universo, exclusiones, identidad, fórmulas,
  umbrales, nulos, redondeos y exportaciones; cambia el ciclo auditable y la
  presentación autorizada del mismo payload. `PROJECT_CONTEXT.md` y
  `DECISIONS.md` no cambian: no hay módulo, convención arquitectónica ni decisión
  irreversible nueva.
- Base de datos/configuración: sin migraciones, columnas, tablas, variables de
  entorno ni dependencias nuevas. No se ejecutan sincronizaciones, Salesforce,
  cierres ni snapshots reales. No hay pasos manuales de datos o despliegue
  específicos de esta corrección.
- Rendimiento: el detalle autorizado reutiliza el dashboard ya obtenido por la
  proyección; no añade una segunda construcción económica ni consultas por
  fila. La resolución de asignaciones mantiene la caché por request existente.
- Verificación disponible: Pint correcto; suites de cierre, aprobadores y
  visibilidad de Comisiones, 62 pruebas y 551 aserciones correctas; suite Pest
  global, 1.704 pruebas (1.703 correctas, 1 omitida) y 15.282 aserciones;
  `composer validate --strict` y `npm run build` correctos. El validador y los
  tests documentales no se pudieron ejecutar localmente porque el entorno no
  dispone de Python/`py`; `docs-integrity` los confirmó en la PR.
  `composer audit --locked --no-dev` fue correcto en GitHub CI, sin advisories
  de seguridad detectados en el `composer.lock` evaluado.
- Riesgos pendientes: el fallback live cuando falta el snapshot candidato sigue
  siendo el contrato vigente; no persiste ni reconstruye candidatos. Antes de
  fusionar, comprobar CI y `docs-integrity`. No hay merge ni despliegue
  autorizado en esta tarea.

## 2026-11-11 — F2 mensual completada sin verificación (correctivo en revisión)

- Problema: la F2 mensual podía terminar `completed` con
  `verification.verified=false` por una diferencia de contenido entre extracción
  y segunda lectura. `SyncCurrentMonthInterestsCommand` abortaba antes de
  preparar una revisión nueva. El hash canónico mensual ya excluye
  `synced_at` y otros tiempos técnicos; la causa exacta de la diferencia
  observada no se demuestra con contadores agregados. Una actualización
  concurrente de Salesforce es posible, sin acreditación del campo concreto.
- Código: `SyncCurrentMonthInterestsCommand.php` distingue F2 fallida,
  completada/verificada y completada/no verificada; clasifica la última como
  error de integridad, conserva su evidencia y permite otra revisión sólo con
  cutoff seguro posterior. `InterestMonthlyRecoveryService::prepare()` exige
  cutoff anterior registrado para crear nueva revisión. Los `prepare()` de
  `InterestMonthlyMaterializationService` y
  `MonthlyInterestActivityRecoveryService` bloquean fuentes F2 no verificadas.
  `MonthlyInterestEvidenceUnverified.php` es una excepción interna de salida
  segura. Pruebas en `SyncCurrentMonthInterestsCommandTest.php` simulan cambio
  funcional, revisión nueva, fallo/reanudación y dos revisiones inválidas;
  `InterestMonthlyRecoveryTest.php` amplía la caracterización de hash.
- Documentos: `docs/salesforce-interest-generations.md`,
  `docs/operaciones-produccion.md`, `docs/reglas-negocio-leads.md`,
  `docs/informe-reservas-ventas.md`, `docs/informe-llamadas.md`,
  `docs/informe-campanas.md`, matriz KPI, guía de mantenimiento documental y
  este handoff. El mapa del validador y su prueba reconocen tres servicios
  mensuales de Interests sin alterar el contrato del staging. No hay migración,
  nueva variable de entorno ni cambio de publicación, scheduler, lector oficial
  o interfaz. Las
  revisiones previas y los journals de octubre se conservan. La proyección
  mensual validada sólo cambia tras completar F2/F2M/F5 verificadas.
- Seguridad: ninguna discrepancia se resuelve editando hashes, marcando
  `verified=true` ni borrando la revisión anterior. La salida no incluye IDs,
  payloads, SQL, SOQL ni excepción remota. La consulta real requiere
  `--allow-salesforce-read` y autorización operativa independiente.
- Rendimiento: un nuevo intento relee F2 del mes en lotes de 500 y lo verifica
  por segunda vez; F2M/F5 y proyección sólo siguen si procede. No hay bucle de
  reintentos dentro de una invocación ni consultas por registro añadidas.
  Latencia y carga remota reales siguen sin medirse.
- Verificación: `git diff --check` local correcto. PHP/Composer y Python no
  disponibles localmente; se usó GitHub Actions. Sobre el commit de código
  `dd2bf705a68032f4da0f99a30c45e5563153aabe`, CI aprobó PHPUnit completo
  (1.698 pruebas, 15.232 aserciones, una omitida), cinco suites MariaDB 11,
  Pint de nueve PHP modificados, build y whitespace. Documentation integrity
  aprobó también ese SHA y la descripción final de la PR. El cambio posterior
  de este handoff requiere comprobar de nuevo los workflows del HEAD remoto.
- Acción manual tras aprobación y despliegue: comprobar la revisión de
  noviembre con `php artisan salesforce:interest-generation monthly-status
  --period-id=2`; verificar cutoff y ausencia de ejecución activa; bajo
  autorización de lectura, ejecutar una sola vez
  `php artisan salesforce:sync-interest-monthly-current
  --allow-salesforce-read`, revisar el ID nuevo, sus tres verificaciones y la
  proyección. Conservar recovery 2. Un nuevo fallo requiere diagnóstico y
  reanudación supervisada; no activar scheduler ni publicar generación.
- Riesgo pendiente: el estado actual de Salesforce no prueba una fotografía
  histórica al cutoff. Hard deletes y cambios concurrentes siguen fuera de
  certificación. SQL directo ajeno al invalidator Laravel exige revocación y
  revalidación de cualquier proyección afectada.

## 2026-11-11 — consistencia del candidato de Comisiones durante aprobación

- Corregida la divergencia económica entre la vista normal y Auditoría: el
  controlador normal resuelve ahora el snapshot visible mediante
  `candidateOrDefinitiveSnapshot()` para Comerciales, Delegaciones, Área
  Manager, Financieros, Call Center y Contact Center. `pending_approval`
  consume el candidato de `snapshot_version`, `definitive` conserva el
  definitivo y `provisional`/`reopened` usan cálculo live. Comerciales y
  Delegaciones conservan el estado real en `economic_status`; los
  `formula_settings` se toman del snapshot cuando existen.
- Archivos modificados:
  `app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php`,
  `tests/Feature/CommissionMonthClosureTest.php`,
  `docs/informe-comisiones.md` y este handoff. El agente
  `report_docs_maintainer` contrastó implementación, pruebas, documento
  funcional y matriz. `docs/matriz-trazabilidad-kpi.md`,
  `docs/informe-comisiones-financieras.md`, `docs/ai/PROJECT_CONTEXT.md` y
  `docs/ai/DECISIONS.md` no cambian: no varían KPI, arquitectura, fuentes,
  campos, universos, filtros, fórmulas, redondeos, nulos ni trazabilidad.
- Base de datos y configuración: sin migraciones, tablas, columnas,
  dependencias o variables de entorno nuevas. No se regeneraron, aprobaron,
  reabrieron ni modificaron snapshots reales; no se ejecutaron sincronizaciones
  ni accesos Salesforce. La API mantiene su contrato.
- Seguridad: no cambian autenticación, autorización, roles, permisos,
  aprobadores ni datos expuestos a Auditoría. Las pruebas usan usuarios,
  importes y payloads sintéticos. Si falta el snapshot de la versión indicada,
  normal y Auditoría conservan el fallback live existente sin inventar cero ni
  persistir un candidato.
- Rendimiento: cuando existe candidato o definitivo, las pestañas de Área
  Manager, Financieros, Call Center y Contact Center reutilizan el payload
  persistido y evitan construir su dashboard económico live. Se mantiene la
  construcción base existente para resolver mes y permisos, sin refactor
  transversal, consultas por fila, N+1 ni carga de otros meses.
- Pruebas y verificaciones: `CommissionMonthClosureTest` 21/21 (177
  aserciones); `CommercialCommissionAuditProjectionServiceTest` 7/7 (56
  aserciones); suite completa 1.695 pruebas, 1.694 correctas, 1 omitida y
  15.174 aserciones; Pint correcto; `composer validate
  --no-check-publish --strict` correcto; `composer audit --locked --no-dev`
  sin advisories; `npm ci --ignore-scripts` sin vulnerabilidades; `npm run
  build` correcto; `git diff --check` correcto. El build regeneró assets
  versionados, que se restauraron al `HEAD` porque no hay cambios frontend.
- Validación documental local pendiente: no hay `python`, `python3` ni `py`
  utilizable en el entorno, por lo que no se pudieron ejecutar
  `python -m unittest discover -s tests/documentation -p "test_*.py"` ni
  `scripts/check_documentation_integrity.py`. Deben confirmarse en el check
  `docs-integrity` de la PR. Acción manual restante: revisar los checks de
  GitHub. No hay despliegue ni merge autorizado.

## 2026-11-10 — staging local de consolidación mensual de Interests (Draft)

- Se añade `InterestMonthlyConsolidationService` y la CLI administrativa
  `salesforce:stage-interest-months`. Preparan una selección explícita de
  materializaciones F2M mensuales y sus F5 verificadas, luego guardan
  referencias de pertenencia por lotes de 500. Cada lote, checkpoint y
  contador se confirman juntos; lease y recuperación protegen reintentos.
  Verifica hashes/manifiestos, revisión de integridad, última revisión del mes,
  pertenencia funcional e identidad Salesforce/origen de migración. Colisiones
  y evidencias cambiadas bloquean; no se elige una fuente ganadora.
- Código y pruebas: `.github/workflows/ci.yml`,
  `app/Console/Commands/StageInterestMonthlyConsolidationCommand.php`,
  `app/Services/Salesforce/InterestMonthlyConsolidationService.php`,
  `database/migrations/2026_11_10_120000_create_interest_monthly_consolidation_staging.php`,
  `tests/Feature/InterestMonthlyConsolidationTest.php` y
  `tests/documentation/test_check_documentation_integrity.py` (esta última
  actualizada por el agente principal). Documentación: guía de generaciones,
  operaciones, reglas de Interests, Reservas/Ventas, Llamadas, Campañas, matriz,
  guía documental, DECISIONS, PROJECT_CONTEXT y este handoff.
- Base de datos: tres tablas aditivas de cabecera, orígenes y pertenencias.
  Se guardan IDs Salesforce técnicos y hashes en almacenamiento restringido;
  no se copian payloads personales. El rollback rechaza eliminar evidencia
  existente. No hay modificación de journals F2/F2M/F5 originales, generación
  global, publication pointer, lectores oficiales ni scheduler.
- Seguridad: la CLI no accede a Salesforce; errores de consola usan mensaje
  genérico, y el estado expone IDs de journals/manifiestos técnicos, sin
  payloads ni excepciones. Operación manual autorizada únicamente; no hay ruta
  HTTP nueva. Rendimiento: referencias por lotes y checkpoint keyset, sin
  cargar el universo completo en memoria ni consultar SQL por Interest. Los
  manifiestos de origen se vuelven a recorrer en CLI; la carga y el impacto
  real en MariaDB requieren medición representativa.
- Pruebas: el agente principal añadió regresiones de 501 filas, reanudación,
  contenido alterado sin cambio de cardinalidad, lease activo, revisión
  obsoleta, colisión entre meses y ausencia de publicación. Se incluyó el
  filtro en el job MariaDB 11. La prueba de estado usa ahora el ID de staging
  realmente generado y consultado en el journal, en lugar de suponer un autoincremental fijo
  entre pruebas de MariaDB; no cambia el servicio productivo. En
  `8aaf7c74c2c6b36f4498d60de2a5b752032fd327`, #140 pasó PHPUnit completo
  (1.691 pruebas, 15.123 aserciones, una omitida), MariaDB 11 incluido staging
  (6 pruebas, 26 aserciones), Pint, build, whitespace y documentación.
  `git diff --check` debe ejecutarse sobre el SHA final.
- Límite: el staging no acredita cobertura de todos los meses ni hard deletes,
  no reconcilia cambios funcionales entre meses y no alinea F2/F5 a un cutoff
  global. Su manifiesto declara `global_coverage_verified=false`; no se puede
  certificar ni publicar. Escrituras SQL directas ajenas a invalidadores
  Laravel requieren revocación/revalidación manual. Acciones futuras:
  revisar fuentes e intervalos, medir rendimiento, ejecutar CI, validar
  migración aislada y diseñar después la construcción/validación global con
  evidencia independiente. No se ejecutaron sincronizaciones ni migraciones
  productivas ni se consultó Salesforce.

## 2026-11-10 — transición segura entre revisiones mensuales (#139)

- Archivos funcionales revisados: `SyncCurrentMonthInterestsCommand.php`,
  `MonthlyInterestProvisionalReader.php` y
  `SyncCurrentMonthInterestsCommandTest.php`. Se conserva el merge de #138,
  incluido el lector con propietarios observados. Documentos modificados:
  reglas de Interests, generaciones Salesforce, operaciones, matriz KPI,
  DECISIONS y este handoff.
- El comando completa y verifica F2, F2M y F5 con estados devueltos por cada
  servicio, construye o revalida la proyección administrativa y sólo entonces
  informa finalización. Si el cutoff ya está cubierto y la proyección sigue
  válida, informa `SKIPPED:`. Una proyección reparada informa finalización sin
  releer Salesforce. Un fallo conserva journals y no comunica éxito falso.
- El lector HTTP escoge la revisión `completed` más reciente con proyección
  validada. Una nueva F2 sin proyección no desplaza la anterior; ésta mantiene
  su corte real y sólo es legible si su revisión de integridad sigue vigente.
  La nueva validación publica clave/revisión atómicamente; HTTP no reconstruye
  manifiestos ni consulta Salesforce. Evidencia revocada falla 503.
- Base de datos: sin migración nueva; se usan validaciones, proyecciones e
  índices existentes. Seguridad: autorización y flag administrativos,
  `no-store, private`, claves de revisión y fallo cerrado; ninguna generación
  oficial o puntero se publica. Rendimiento: una consulta acotada a revisiones
  validadas en HTTP; los manifiestos y filas se procesan fuera de HTTP. La
  validación administrativa puede ser costosa y requiere supervisión.
- Prueba añadida: transición de revisión 1 visible a revisión 2 con F2,
  F2M y F5 completas pero aún sin proyección, seguida de promoción e
  idempotencia, sin generación publicada. En #139,
  `b5e00bbc8ff700ffd0e38ace3eee2e6800f4328a` pasó CI y Documentation
  integrity: PHPUnit 1.685 pruebas, 15.097 aserciones, una omitida; MariaDB
  11, Pint, build y whitespace correctos. Esta evidencia pertenece a #139,
  no valida automáticamente el staging añadido en #140.
- Acción manual: mantener apagado el flag/scheduler, revisar el cutoff y las
  tres verificaciones antes de autorizar una lectura real; SQL directo exige
  revocación y revalidación. Riesgo: la revisión mensual es evidencia de estado
  observado, no fotografía histórica ni certificación F5.

## 2026-11-10 — refresco operativo mensual aislado de Interests

- `salesforce:sync-interest-monthly-current` orquesta sólo F2, F2M y F5 del
  mes civil abierto de Madrid. Exige `--allow-salesforce-read`, usa cutoff UTC
  con margen de dos minutos, reanuda el journal no completado y sólo informa
  éxito cuando las tres fases están verificadas. Antes del primer cutoff seguro
  no crea revisión; una revisión completada que ya cubre el cutoff no relee.
  Un fallo conserva checkpoints y emite un mensaje saneado, sin payloads, SOQL
  ni detalles remotos. Cada revisión relee el inventario F2 actual acotado al
  mes y su F5 selectiva; no es un delta por `SystemModstamp` ni sustituye el
  incremental publicado. Las dos omisiones sin lectura se emiten como
  `SKIPPED:` y no actualizan falsamente `last-success`.
- El task `salesforce-sync-interest-monthly-current` está deshabilitado por
  defecto, incluido el arranque manual operacional. Habilitarlo requeriría el
  flag `SALESFORCE_INTEREST_MONTHLY_CURRENT_SYNC_ENABLED=true` y que la
  allowlist del scheduler admita su clave cuando esté configurada; esta entrega
  no activa scheduler ni realiza lectura Salesforce. Sus parámetros propuestos son 03:10
  Europe/Madrid, ventana 240 min, gracia 90 y exclusión persistente.
- No escribe generación/puntero publicado ni convierte F2/F2M/F5 en
  certificación histórica, fuente oficial o KPI. Los seis informes preservan
  fuentes, universos, filtros, fórmulas, auditorías, CSV y presentación. La CI
  MariaDB 11 incluye el test de comando junto al test mensual; #139 lo validó
  en `b5e00bbc8ff700ffd0e38ace3eee2e6800f4328a`.
- Documentación modificada: `docs/operaciones-produccion.md`,
  `docs/salesforce-interest-generations.md`, `docs/reglas-negocio-leads.md`,
  `docs/informe-{reservas-ventas,llamadas,campanas,comisiones,stock}.md`,
  `docs/matriz-trazabilidad-kpi.md`, `docs/guia-mantenimiento-documental.md`
  y este handoff. No se modifica `PROJECT_CONTEXT.md` ni `DECISIONS.md`: es un
  comando/tarea reversible sobre el journal mensual existente, sin módulo ni
  contrato de datos nuevo.
- Según la entrega de código: `php -l`, Pint y `git diff --check` pasan. El
  runtime PHP 8.3 local no puede ejecutar la suite completa requerida por
  Composer; la CI posterior de #139 pasó (1.685 pruebas, 15.097 aserciones,
  una omitida; MariaDB 11, Pint, build, whitespace y documentación verdes).
  No se ejecutaron migraciones, base de datos,
  Salesforce, scheduler, benchmark ni producción en esta revisión documental.
- El contrato `Docs-Outside` de la PR completa contra `main` debe enumerar
  exactamente los servicios sin mapa documental de las entregas previas y
  `app/Services/Operations/OperationalTaskCatalog.php` y
  `app/Services/Operations/OperationalTaskOutput.php`; este último sólo
  interpreta la omisión controlada del task, sin afectar lectores/KPI.

## 2026-11-10 — corrección del lector mensual provisional (#138)

- Archivos funcionales: lector y dataset provisional de Interests, controladores
  de Leads, servicio de snapshots de delegación comercial, vista original y
  prueba `MonthlyInterestProvisionalReaderTest`; clases nuevas
  `ObservedInterestOwnerProjection` y `MonthlyInterestProvisionalPeriod`.
  Documentos revisados: reglas de Interests, generaciones Salesforce, informe
  Reservas/Ventas, matriz KPI, contexto, decisiones y este handoff.
- La proyección de noviembre comparte la regla observada de octubre: owner por
  HMAC de Salesforce User ID, nombre cifrado y asignación comercial sólo con
  intervalo único que cubra el fin funcional del mes. Conserva técnicos,
  ausentes y asignaciones no acreditadas, además de filtros comerciales sobre
  filas elegibles. Una observación autorizada que afecte el owner de la
  proyección revoca la revisión mensual en la transacción de la escritura;
  rollback la conserva. No hay inferencia de owner histórico ni KPI oficial.
- La selección mensual queda en una lista explícita con flag propio. Noviembre
  se titula «Noviembre de 2026» y el sello «Actualizado hasta» procede sólo del
  corte efectivo persistido. HTTP sigue leyendo la proyección, no journals.
- Base de datos: sin migración nueva; se reutilizan columnas, tabla cifrada de
  propietarios y revisiones existentes. Seguridad: administrador, flag,
  `no-store, private`, HMAC/cifrado y fallo cerrado conservados. Rendimiento:
  consultas de snapshots por lote de 500, sin consulta por Interest ni SOQL en
  HTTP. Acciones manuales: validar una recuperación mensual completa antes de
  habilitar la vista; mantener el flag apagado hasta autorización. SQL directo
  requiere revocación y revalidación explícita.
- Verificación de #138: PHPUnit, MariaDB 11, Pint, build, whitespace y
  documentación verdes en `a1531c5965e874ecc9aa38a26fa1e3f4facd23ac`.
  Riesgo: los intervalos observados no certifican historia y el
  desempeño productivo sólo podrá medirse tras despliegue autorizado.

## 2026-11-10 — lector mensual administrativo provisional de noviembre

- La ruta `period=november_2026` sólo se expone a administrador con
  `SALESFORCE_NOVEMBER_2026_PROVISIONAL_ENABLED` activo (por defecto apagado).
  Valida explícitamente una recuperación mensual concreta con F2/F2M/F5
  terminadas y verificadas, y persiste proyección local por alcance/revisión;
  HTTP no escanea journals. Si la revisión más reciente no tiene evidencia, no
  retrocede a otra y falla cerrado (404/403/503 según causa), con `no-store`.
- Las mutaciones Laravel autorizadas invalidan de forma transaccional. SQL
  directo requiere `reports:invalidate-monthly-interest-provisional --recovery-id=<id> --confirm`
  y posterior `reports:validate-monthly-interest-provisional --recovery-id=<id> --confirm`.
  No publica generaciones, no certifica historia/F5 ni habilita KPI, auditoría
  o CSV oficiales; los otros cinco informes no la consumen.
- Documentación modificada: `docs/reglas-negocio-leads.md`,
  `docs/salesforce-interest-generations.md`, los seis documentos funcionales,
  `docs/matriz-trazabilidad-kpi.md`, `docs/ai/PROJECT_CONTEXT.md`,
  `docs/ai/DECISIONS.md` y este handoff. Pasan `php -l` en los PHP nuevos y
  modificados, Pint, 61 pruebas JavaScript y `git diff --check`. No se
  ejecutaron migraciones, base de datos, Salesforce, benchmark ni producción.
  La CI posterior de #138 pasó PHPUnit, build, MariaDB 11 y validación
  documental en `a1531c5965e874ecc9aa38a26fa1e3f4facd23ac`; el runtime
  PHP local era 8.3 y Composer requería 8.4.
- El contrato documental de cada PR se calcula frente a su `main` actual. En
  #140, `Docs-Outside-Paths` enumera sólo el catálogo operacional, su salida y
  el servicio local de consolidación; los comandos de Interest ya tienen mapa.

## 2026-11-10 — reutilización F2M entre revisiones mensuales

- Una revisión F2M nueva puede reutilizar únicamente filas sin cambio de la
  materialización `completed` de la revisión inmediatamente anterior del mismo
  mes, si F2/F2M previas estaban verificadas y siguen coincidiendo su snapshot
  de fuente y manifiesto. Cada fila reutilizada conserva coincidencia de las
  huellas F2 y materializada; IDs cambiados, nuevos o no verificables se leen
  remotamente como antes.
- La evidencia persiste la procedencia reutilizada y el contador `reused`; antes
  de completar se vuelve a comprobar manifiesto/snapshot del origen. Cualquier
  diferencia deja la verificación F2M en falso. No es una fuente histórica ni
  reduce los límites de cutoff/estado actual, hard deletes, F5 o certificación.
  No hay publicación, generación global, lector ni KPI nuevos, y octubre fijo
  no cambia.
- Se actualizan runbook y matriz por el nuevo linaje operativo. No se añade
  `DECISIONS.md` ni `PROJECT_CONTEXT.md`: no hay módulo, configuración o
  decisión transversal nueva; es una condición de reutilización verificable
  dentro del journal existente. Cambio intermedio de B, no cierre de entrega.

## 2026-11-10 — optimización intermedia de verificación F2 mensual

- En cada página de verificación de hasta 500 filas, el journal mensual sustituye
  la selección y actualización por Interest por una selección y una actualización
  acotadas por lote. Conserva el mismo hash, contadores de remoto/ausente/cambio,
  `verified_at`, checkpoint, lease y evidencia final; no cambia fuente, cutoff,
  revisiones, F5, publicación ni lectores.
- La regresión sintética de 1.001 filas comprueba tres selecciones y tres
  actualizaciones por lote, además de los mismos contadores y verificación. Es
  una aserción de consultas locales, no un benchmark ni evidencia de rendimiento
  productivo. Este es un cambio intermedio de B: no declara B ni la entrega
  incremental cerradas.
- La optimización F2 por sí sola no cambia origen, universo, filtros, fórmulas,
  KPI, auditoría, presentación ni contrato de evidencia. En el diff combinado,
  la reutilización F2M sí actualiza runbook y matriz por su nuevo linaje. No se
  ejecutaron PHP, MariaDB, CI, migraciones, Salesforce, base de datos, benchmark
  ni producción en esta revisión documental. Contrato sugerido para el conjunto:
  `Docs-Impact: updated`, `Docs-Matrix-Impact: updated`.

## 2026-11-10 — revisiones de inventario mensual Interest

- `monthly-revision-prepare` crea una nueva revisión aislada sólo después de
  que la anterior esté `completed` y con `effective_cutoff_at` UTC estrictamente
  posterior; el mismo cutoff reutiliza la revisión existente. La migración
  reemplaza la unicidad de período por período+revisión y preserva la evidencia
  previa; su rollback rechaza eliminarla si existen filas.
- El cutoff limita exclusivamente `CreatedDate` en extracción y verificación.
  El contenido, lifecycle y hash son los observados en la consulta actual, sin
  límite `SystemModstamp`; por ello `month_closed_at_cutoff` no es fotografía
  `as-of`, `as_of_cutoff_certified` sigue falso, F5 no se inicia
  automáticamente y la certificación histórica sigue indisponible. No hay generación global,
  publicación, lectores oficiales ni KPI nuevos.
- Octubre provisional no cambia: mantiene sus journals F2/F2M/F5 fijos y su
  lector administrativo aislado. El cambio es CLI de operador, sin endpoint ni
  scheduler. La CI añade el test focal mensual MariaDB, previsto para la PR y
  no presentado como resultado ya superado.
- Documentación actualizada: `docs/salesforce-interest-generations.md`,
  `docs/operaciones-produccion.md`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/reglas-negocio-leads.md`, `docs/informe-reservas-ventas.md`,
  `docs/informe-llamadas.md`, `docs/informe-campanas.md`,
  `docs/ai/PROJECT_CONTEXT.md`, `docs/ai/DECISIONS.md` y este handoff. Esta
  revisión no ejecutó PHP, migraciones, MariaDB, Salesforce, CI, benchmark ni
  producción. Pendiente el validador documental sobre HEAD comprometido y cuerpo
  de PR; contrato sugerido: `Docs-Impact: updated`,
  `Docs-Matrix-Impact: updated`.

## 2026-11-10 — allowlist operacional para preparación de noviembre

- `OPERATIONS_SCHEDULED_TASK_KEYS` controla exclusivamente el scheduler del
  catálogo operativo. Si la variable no existe, conserva el calendario previo;
  si vale vacío, bloquea nuevas reservas del scheduler; una lista por comas
  permite únicamente sus claves. La comprobación se hace al evaluar el horario,
  reservar y arrancar; un run ya iniciado no se interrumpe.
- Las ejecuciones manuales conservan su autorización independiente. No cambian
  comandos, permisos, fuentes, lectores, KPI, fórmulas, universos, filtros,
  exportaciones ni auditorías de los seis informes. Una lista restrictiva puede
  dejar fuentes desactualizadas, por lo que cada informe mantiene su propia
  comprobación de cobertura/frescura y ninguna reserva acredita datos.
- `docs/operaciones-produccion.md` añade el procedimiento controlado de
  noviembre y esta revisión actualiza la matriz para su trazabilidad operativa.
  `DECISIONS.md` y `PROJECT_CONTEXT.md` no aplican: es una configuración
  reversible, compatible por ausencia y sin módulo o contrato de datos nuevo.
  No se ejecutaron PHP, migraciones, scheduler, workers, Salesforce, base de
  datos, benchmark ni producción durante esta revisión documental.
## 2026-11-10 — preparación de la PR #135 contra main

- La PR #133 fue fusionada en `main` (`2961d732a619af5b6d0012797ac89d2405486ac8`).
  La rama de propietarios observados incorporó ese HEAD con merge normal.
- CI y Documentation integrity vuelven a aceptar únicamente PR contra `main`;
  la prueba documental y la guía reflejan el contrato normal. No se modifica
  la implementación de propietarios, la migración aditiva ni los journals.
- Archivos modificados para este ajuste: `.github/workflows/ci.yml`,
  `.github/workflows/docs-integrity.yml`,
  `tests/documentation/test_check_documentation_integrity.py`,
  `docs/guia-mantenimiento-documental.md` y este handoff. No hay cambios de
  base de datos, seguridad de aplicación ni rendimiento HTTP por esta
  actualización. Acciones manuales: revisar e integrar la PR #135 antes de
  cualquier despliegue autorizado; la nueva validación administrativa de
  octubre se mantiene manual y posterior a la migración.
- Pruebas locales: 59/59 JavaScript y `git diff --check` correcto. El último
  SHA de la PR debe superar PHPUnit, MariaDB 11, Pint, build y Documentation
  integrity en GitHub Actions antes de integrarse. PHP y Composer no están
  disponibles en este worktree. Riesgo pendiente: los KPI de actividad y
  elegibilidad siguen sin evidencia
  histórica suficiente; la proyección de owners sigue siendo provisional.

## 2026-11-10 — CI de la PR apilada de propietarios

- Los workflows CI y Documentation integrity aceptan PR dirigidas a `main` y
  a la rama de canales de octubre, manteniendo el `push` de CI limitado a
  `main`. La PR Draft de propietarios
  permanece basada en la rama de canales de la PR #133. GitHub no ejecutaba los
  jobs porque ambos workflows filtraban `pull_request` a `main`.
- Archivos modificados: `.github/workflows/ci.yml`,
  `.github/workflows/docs-integrity.yml`, la guía, su prueba de control y este
  handoff. No hay cambios de base
  de datos, configuración de aplicación, permisos, consultas ni código de
  informes. El cambio permite validar PR apiladas y no altera la ejecución de
  los jobs ni elimina controles. La comprobación de `git diff --check` y los
  resultados de los workflows quedan registrados al cierre de esta revisión.
- Acción manual posterior: integrar primero la PR #133. Riesgo pendiente:
  antes de esa integración, la PR apilada debe contrastarse con la misma base
  y los resultados de CI deben corresponder a su último SHA.
- La primera ejecución remota detectó que el límite volumétrico de lectura
  quedó en 15 consultas cuando el filtro de propietarios requiere una lectura
  única del diccionario cifrado. La prueba exige ahora exactamente esa consulta
  y como máximo 16 en total, sin permitir N+1 ni acceso HTTP a journals.

## 2026-11-10 — propietarios observados en la proyección aislada de octubre

- La validación administrativa de Interests añade la variante
  `observed_owners_v1` sobre las mismas filas F2M activas y coincidentes. Agrupa
  por `owner_key` HMAC y guarda la etiqueta cifrada aparte; la respuesta de
  administrador puede descifrarla, pero no expone el ID Salesforce ni la
  convierte en asignación histórica certificada. Se habilitan filtros y
  desgloses de propietario observado, delegación comercial observada y zona.
- Delegación/zona proceden sólo de un intervalo único de
  `commercial_delegation_snapshots` que cubra el corte
  `2026-10-31T23:00:00Z`. Owner vacío, técnico, falta de intervalo o ambigüedad
  permanecen diferenciados, sin inferir organigrama. `leads_unassigned` cuenta
  sólo `Potencial` con owner técnico clasificado; siguen no disponibles comercial
  elegible, potenciales sin trabajar, gestión y actividad.
- Las mutaciones de snapshots por rutas Laravel autorizadas revocan la revisión
  de octubre en la misma transacción sólo si alteran el intervalo que cubre ese
  corte. HTTP falla cerrado hasta nueva validación y un rollback conserva la
  evidencia anterior; un cambio posterior que no afecta el intervalo no revoca
  la proyección. SQL directo no está cubierto. No hay publicación, cambio de
  lectores oficiales, CSV, auditorías ni KPI de los seis informes. El ajuste del
  servicio compartido de snapshots no altera los contratos de Reservas/Ventas.
- Documentación actualizada: `docs/reglas-negocio-leads.md`,
  `docs/salesforce-interest-generations.md`,
  `docs/informe-reservas-ventas.md`,
  `docs/matriz-trazabilidad-kpi.md`, `docs/ai/DECISIONS.md` y este handoff.
  `PROJECT_CONTEXT.md` no cambia: se extiende una proyección existente, no el
  módulo ni sus convenciones generales. Esta revisión documental no ejecutó
  PHP, JavaScript, migraciones, base de datos, Salesforce, benchmark, CI ni
  producción. Pendiente: validador documental sobre HEAD comprometido y cuerpo
  de PR. Contrato sugerido: `Docs-Impact: updated` y
  `Docs-Matrix-Impact: updated`.

## 2026-11-10 — Fase 3: canales Llamadas/Formularios en octubre

- El dashboard administrativo de Intereses de octubre cuenta `Llamadas` y
  `Formularios` exclusivamente desde `channel = 'Llamada'` y
  `channel = 'Formulario'` de la proyección F2M activa/coincidente. Aplica los
  filtros combinados antes de contar; el porcentaje usa el total filtrado,
  redondeado a dos decimales y es 0 % si dicho total es cero.
- No son actividades Salesforce: no se leen `salesforce_calls`, `Task`,
  `CallObject` ni F5, y no representan llamadas atendidas, gestión o formularios
  de actividad. El informe de Llamadas, sus filtros, clasificación, auditoría y
  CSV no cambian. Permanecen sin datos suficientes comerciales, delegaciones,
  owner/no asignados, potenciales sin trabajar, gestionados, detalle de actividad
  y comparativas; no se certifica ni publica la fuente.
- Se actualizaron `docs/reglas-negocio-leads.md`,
  `docs/salesforce-interest-generations.md`, `docs/informe-llamadas.md` y la
  matriz. No aplican `PROJECT_CONTEXT.md` ni `DECISIONS.md`. Esta revisión
  documental no ejecutó PHP, migraciones, Salesforce, base de datos,
  benchmark ni producción. `node --check` del JavaScript y `git diff --check`
  pasaron; PHP/Pint y la suite completa quedan para GitHub Actions por falta
  de PHP local. No hay migración ni cambio de configuración. La activación
  conserva el flag y la validación administrativa existentes.

## 2026-11-10 — limpieza de lenguaje UX en informes

- Intereses de octubre se presenta como «datos reconstruidos» y expresa sus
  límites con «Sin datos suficientes». La comparación se oculta si no existe
  una fuente comparable. El flag, acceso de administrador, snapshot/revisión,
  `no-store, private` y 503 fail-closed se conservan; el texto no certifica
  cobertura ni habilita KPI oficiales.
- Las vistas administrativas de Interests muestran sólo sus agregados y no
  declaran la disponibilidad de Reservas/Ventas, Campañas, Llamadas, SEO,
  Comisiones o Stock, que continúan con fuentes y controles propios.
- Comisiones presenta `provisional` como «Cálculo en curso» y simplifica el
  readiness sin cambiar estados, cobertura, frescura, preparación o cierre.
  Campañas simplifica el tooltip de estado actual sin variar frescura/evidencia;
  Rendimiento comercial dice «Mes en curso» sin convertir el acumulado en
  cierre ni prorratear objetivos.
- Se actualizaron `docs/reglas-negocio-leads.md`,
  `docs/salesforce-interest-generations.md`, `docs/informe-comisiones.md`,
  `docs/informe-campanas.md`, `docs/informe-reservas-ventas.md` y la matriz.
  Llamadas y Stock no tienen cambio de ruta, dato, cálculo ni presentación en
  este diff. No se requieren `PROJECT_CONTEXT.md` ni `DECISIONS.md`.
  `node --test` sobre `tests/js/*.test.mjs`: 57 pruebas superadas;
  `git diff --check`: correcto. PHP/Pint, MariaDB, build y validación documental
  quedan pendientes de GitHub Actions. No hubo migraciones, Salesforce,
  benchmark ni acceso a producción.
- La primera ejecución CI del SHA `b646049` señaló tres aserciones que aún
  esperaban el texto anterior (dos de readiness y una de la vista de octubre).
  Se actualizaron para comprobar los nuevos mensajes sin relajar estados ni
  permisos; la nueva ejecución CI es el criterio de validación.
## 2026-11-12 — acceso a octubre de 2026 en Comisiones

- El enlace «Octubre 2026» de `/informes/comisiones-comerciales` reutiliza el
  mes existente `2026-10` y conserva la pestaña activa. «Mes cerrado» pasa a
  llamarse «Mes del informe» para no sugerir una aprobación que el enlace no
  realiza.
- No cambian fuentes, cobertura/readiness, universos, fórmulas, cierres,
  reaperturas, exportaciones ni permisos. El acceso no acredita cobertura de
  octubre ni convierte ningún scope en definitivo; siguen aplicando los
  controles ordinarios por scope.
- Se actualizó `docs/informe-comisiones.md`. La matriz permanece sin cambios:
  el enlace y la etiqueta no alteran la trazabilidad ni el contrato de un KPI.
  `PROJECT_CONTEXT.md` y `DECISIONS.md` no aplican. Esta revisión documental no
  ejecutó PHP, migraciones, Salesforce, base de datos, benchmark ni producción.
## 2026-11-12 — período octubre y denominador histórico de Stock

- El enlace «Octubre 2026» conserva la pestaña y aplica `date_from=2026-10-01`
  y `date_to=2026-10-31`. Ventas válidas y snapshots diarios usan ese rango
  inclusivo, implementado como `[date_from, date_to + 1 día)` para incluir el
  31 de octubre con casts locales de fecha. Las tarjetas de inventario
  continúan describiendo stock actual.
- Para períodos pasados, si `stock_daily_snapshots` no cubre al menos el 80 %
  de días esperados, `ventas/stock` y su denominador quedan `null` y se muestra
  indisponibilidad. No se usa `salesforce_vehicles` actual como sustituto. El
  fallback al stock actual permanece sólo para períodos presente/futuro y se
  marca como aproximación.
- La media del denominador incluye cada fecha con snapshot: una fecha sin
  `Disponible` aporta cero; una fecha sin snapshot reduce cobertura y no se
  convierte en cero. Así se evita sobrestimar el stock disponible histórico.
- Se actualizaron `docs/informe-stock.md` y `docs/matriz-trazabilidad-kpi.md`.
  No hay migraciones, fuente Interest, permisos, exportación ni certificación
  de cobertura nuevos; `DECISIONS.md` no aplica. Esta revisión documental no
  ejecutó PHP, migraciones, Salesforce, benchmark ni producción.
## 2026-11-12 — selector de octubre de 2026 en Llamadas

- `period=october_2026` selecciona `[2026-10-01, 2026-11-01)` como período
  actual y `[2026-09-01, 2026-10-01)` como comparado, construidos en
  `Europe/Madrid`. Antes de filtrar `salesforce_calls.created_date`, los límites
  se convierten a UTC: octubre `[2026-09-30 22:00:00Z, 2026-10-31 23:00:00Z)` y
  comparado `[2026-08-31 22:00:00Z, 2026-09-30 22:00:00Z)`. Resumen, agentes,
  delegaciones, portales y auditoría aplican inicio inclusivo/fin exclusivo; la
  API conserva `inicio`/`fin` civiles de Madrid, de modo que `fin` sigue siendo
  frontera y no día incluido.
- La ruta directa inicializa el selector antes de cargar; cambiar a otro
  período o restablecer filtros elimina el parámetro. No cambian fuente,
  clasificación, duración, ámbitos, KPI, CSV, auditoría ni permisos. El preset
  lee sólo llamadas locales: no acredita cobertura completa de octubre.
- Una generación Interest ausente no bloquea totales nativos, pero no certifica
  ni re-resuelve portales basados en `WhatId`: la coincidencia local y la
  generación publicada siguen siendo el único contrato de fallback. F2/F2M/F5
  mensuales y la proyección provisional no se consumen. No se ejecutaron PHP,
  JavaScript, migraciones, Salesforce, benchmark ni producción en esta revisión
  documental; no se requiere `DECISIONS.md` por ser un preset reversible.
## 2026-11-12 — selector de octubre de 2026 en Reservas/Ventas

- `period=october_2026` añade al informe oficial el intervalo actual
  `[2026-10-01, 2026-11-01)` y el comparado `[2026-09-01, 2026-10-01)`, en
  `Europe/Madrid`. La URL directa inicializa el selector antes de la primera
  carga; cambiar a otro período o restablecer filtros elimina sólo ese
  parámetro.
- Producción, cohorte y pestañas legacy conservan sus fechas pivote actuales y
  consultan `salesforce_opportunities`. Los totales nativos no requieren una
  generación Interest publicada, pero la atribución de portal desde
  `Interest.source` sigue requiriendo snapshot directo completo y generación
  publicada; F2/F2M/F5 mensuales y la proyección provisional no se consumen.
- Los campos de fecha `reservation_date` y `cv_signed_date` conservan límites
  civiles de Madrid. Para `created_date`, los límites de consulta se convierten
  a UTC: octubre `[2026-09-30 22:00:00Z, 2026-10-31 23:00:00Z)` y comparado
  `[2026-08-31 22:00:00Z, 2026-09-30 22:00:00Z)`. El payload técnico declara
  `Europe/Madrid`; queda retirada la advertencia previa de offset pendiente.
- Documentación actualizada en `docs/informe-reservas-ventas.md` y
  `docs/matriz-trazabilidad-kpi.md`. No hay migraciones, cambios de permisos,
  fórmulas, deduplicación, CSV ni auditoría. Esta revisión documental no
  ejecutó PHP, JavaScript, migraciones, Salesforce, benchmark ni producción.

## 2026-11-12 — enlace directo de octubre en Campañas

- `period=october_2026` aplica antes de la primera carga el preset existente
  `month_2026_10` y sus fechas `2026-10-01` a `2026-10-31`; no crea un período
  backend ni cambia filtros, dataset, cierres, snapshots o readiness. Si el
  preset no existe no se aplica; cambiar preset o fechas elimina el parámetro.
- La evidencia económica y `platform_independent_only` conservan sus contratos:
  métricas nativas sólo aparecen con cobertura válida por plataforma. CRM,
  ROI, atribución, auditorías y exportaciones dependientes continúan bloqueados
  sin Interests certificado; no se consume la recuperación/proyección mensual
  de Interests ni se certifica cobertura de octubre.
- Se actualizó `docs/informe-campanas.md`. La matriz queda sin cambio porque el
  diff sólo conecta una URL con un preset de fechas preexistente: no altera
  fuente, universo, KPI, fórmula, disponibilidad ni trazabilidad. Evidencia:
  `resources/js/reports/campaigns-dashboard.js`. El responsable funcional
  informó `node --test tests/js/campaign-presentation.test.mjs` correcto
  (31 pruebas); esta revisión documental no ejecutó Node, PHP, migraciones,
  Salesforce, benchmark ni producción. No requiere `DECISIONS.md`.

## 2026-11-12 — correctivo UI tras PR #125

- La UI separa texto y ayuda de tarjetas oficiales frente a tarjetas de octubre
  provisional. Los agregados provisionales se identifican como período validado;
  las métricas sin evidencia siguen siendo `No disponible` y no heredan una
  definición oficial de owner, comercial o actividad.
- Salir de `october_2026` al seleccionar período oficial o restablecer filtros
  realiza navegación completa a `/informes/leads?period=…`; evita mezclar estado
  AJAX o filtros provisionales con el dashboard oficial. No cambian fuente,
  universo, cálculos, proyección, revisión, permisos ni consumidores oficiales,
  por lo que matriz, `PROJECT_CONTEXT.md` y `DECISIONS.md` permanecen vigentes.
- La prueba HTTP del período oficial comprueba el contrato de inicialización
  `window.initialLeadPeriod`, que el JavaScript aplica al selector; no depende
  de una serialización concreta del atributo HTML `selected`.
- PR #126 aplica `window.initialLeadPeriod` antes de la primera carga AJAX. Los
  períodos oficiales explícitos incluyen `last_30_days`, `current_month`,
  `previous_month` y `custom`; un valor no ofrecido por el selector no se
  aplica y conserva el valor seguro por defecto. Esto sólo alinea navegación,
  selector y primera petición; no cambia fuente, KPI, filtros de negocio,
  generación ni matriz de trazabilidad.
- Verificación local del correctivo de período inicial: `git diff --check` y
  `node --test tests/js/leads-unavailable.test.mjs` (22/22) correctos. PHPUnit
  completo, MariaDB 11, Pint, build y validación documental se ejecutan en CI.
  No se ejecutaron migraciones, Salesforce, benchmark ni producción.

## 2026-11-12 — PR A: dashboard de octubre mediante proyección provisional

- La validación `reports:validate-october-2026-provisional --confirm` construye
  una proyección categórica versionada de F2M activo/coincidente y la vincula a
  la revisión vigente. Sólo conserva categorías filtrables y normalizadas; no
  guarda ID de Interest ni payload. El dashboard y AJAX leen esa proyección, no
  los journals F2/F2M/F5, y comprueban otra vez clave/revisión antes de responder.
- Filtros disponibles y combinables: tipo, delegación/grupo/zona de
  procedencia, fuente, medio, canal y estado. Los agregados disponibles son
  total, Convertido, Descartado, Potencial, Sin clasificar y porcentajes de
  conversión/descarte sobre el resultado filtrado. Se mantienen `No disponible`
  owner/no asignados, comercial/delegación comercial, potenciales sin trabajar,
  gestión, llamadas, formularios, actividad y comparativa; no se convierten en
  cero ni se certifican.
- Precedencia/seguridad: la generación publicada sigue siendo oficial; sólo si
  falta puede elegirse automáticamente la proyección vigente para administrador
  con flag activo. `period=october_2026` es administrativo explícito. Flag
  apagado=404, no administrador=403 y proyección/revisión no vigente=503, con
  `no-store, private`. Ningún otro informe o consumidor oficial usa la fuente.
- Despliegue futuro: aplicar primero la migración aditiva
  `2026_11_12_120000_add_october_provisional_interest_projection.php`, desplegar
  código, ejecutar la validación CLI y sólo después autorizar el flag. El
  rollback conserva evidencia; una proyección ausente falla cerrada.
- Ajuste posterior de compatibilidad de UI: los controles exclusivos de octubre
  se cargan desde un script aislado y sólo se renderizan para el período
  provisional, conservando literalmente el contrato/HTML del dashboard oficial.
  La regresión JavaScript verifica que esos controles aplican parámetros
  combinados reales, no búsquedas sobre etiquetas renderizadas. La regresión
  HTTP comprueba el estado inicial de octubre y que el bloque de indisponibilidad
  queda oculto; no confunde ese markup estático de recuperación con un bloqueo
  mostrado al administrador.
- Verificación local posterior: `git diff --check`, sintaxis de ambos scripts y
  `node --test tests/js/leads-unavailable.test.mjs` (12/12) correctos. Pint
  local pasó sobre los dos controladores PHP modificados. La suite PHP completa,
  build, MariaDB 11 y documentación se validan obligatoriamente en GitHub
  Actions del SHA publicado. No se ejecutaron migraciones, Salesforce,
  benchmark ni producción desde esta revisión.

## 2026-11-06 — materialización funcional F2 mensual aislada

- Se añadió `InterestMonthlyMaterializationService`, su comando administrativo
  `interests:monthly-f2-materialization` y un journal propio. La fuente de
  identidad es exclusivamente `salesforce_interest_monthly_recovery_rows` de
  un F2 mensual ya completado; cada bloque de 50–500 IDs usa `queryAll` y una
  consulta Salesforce de solo lectura `Id IN (...)` acotada. No se consulta ni
  altera F5, no se incorporan IDs nuevos y no se han hecho lecturas remotas.
- La migración `2026_11_08_120000_create_salesforce_interest_monthly_materializations.php`
  crea cabecera y filas aisladas. Las filas conservan el contrato estructurado
  de `SalesforceInterestSyncService::mapRecord`, huella original y materializada,
  y excluyen `raw_payload`; no escriben generaciones, versiones, memberships,
  publicación ni el inventario F2 de origen. `down()` se niega si ya hay
  evidencia de materialización.
- Los lotes persisten junto al checkpoint dentro de una transacción fenced por
  lease. La reanudación usa el último ID F2 confirmado; renovaciones con cero
  filas afectadas verifican después la propiedad fenced. El manifiesto distingue
  finalización técnica, cobertura, hash/cambios, borrados observables,
  certificación histórica (`unavailable`) y publicación (`false`).
- Se añadieron regresiones sintéticas para contrato/hash, soft delete, ausencia,
  contenido cambiado, respuesta inesperada/duplicada, más de 500 registros,
  reanudación y pérdida de lease. No hay cambios en lectores o KPI: la matriz y
  los documentos de Interests, Reservas/Ventas, Llamadas y Campañas registran
  que ningún informe consume aún el journal. `PROJECT_CONTEXT.md` y
  `DECISIONS.md` no cambian porque no se alteró arquitectura publicada.
- Pendiente de CI: el entorno actual no expone un binario PHP aunque contiene
  dependencias compartidas, por lo que PHPUnit, Pint y la migración aislada de
  MariaDB no se ejecutaron aquí. Ejecutar CI antes de desplegar; no ejecutar la
  materialización de octubre sin autorización operativa explícita.

## 2026-11-05 — Hotfix de renovación fenced del lease mensual de Interests

- Problema: MariaDB/MySQL puede devolver cero filas afectadas cuando una renovación escribe los mismos valores de segundo. El recuperador trataba ese resultado como pérdida del lease y marcaba erróneamente la etapa de consulta Salesforce como fallida, pese a seguir siendo propietario del lease.
- Corrección: `renew()` conserva el `UPDATE` fenced por `id`, `lease_token` y `status=running`; si devuelve cero, realiza una única comprobación fenced de propiedad antes de decidir. La existencia del lease activo permite continuar; su ausencia genera una excepción tipada que se clasifica como `lease_lost`, sin usar mensajes de excepción. `owned`, finalización y registro de fallo también exigen `status=running`, por lo que un trabajador obsoleto no puede finalizar ni sobrescribir el estado de otro propietario.
- Alcance y seguridad: no cambian SOQL, mapeo, hash, F2/F5, checkpoints, inventarios oficiales, generaciones, puntero global, scheduler ni lectores de informes. No hay migración ni acceso a Salesforce, producción o datos reales. La categoría y los metadatos del diagnóstico continúan sin tokens, SQL, payloads ni mensajes de excepción.
- Pruebas añadidas: renovaciones consecutivas de un lease válido, revocación, sustitución por otro ejecutor y clasificación segura de `lease_lost`; la recuperación completa con `SalesforceClient` simulado permanece cubierta por la regresión existente. `git diff --check` pasó. PHPUnit y Pint requieren un binario PHP que este entorno no expone; deben ejecutarse en CI antes de desplegar. La validación documental local requiere una descripción de PR y un HEAD confirmado. Revisión documental realizada: no hay impacto en los seis informes ni en la matriz KPI; para la PR se debe declarar `Docs-Impact: none` y las dos rutas de servicio como `Docs-Outside-Paths`.
- Riesgo residual: la rama debe validar en CI contra MariaDB/MySQL la ruta de cero filas afectadas; no se ha ejecutado recuperación ni se ha modificado el `recovery_id=1` productivo.

## 2026-11-05 — inventario mensual provisional de Interests

- Se añadió un journal mensual aislado (`monthly-prepare`, `monthly-run`,
  `monthly-status`, `monthly-cancel`) con paginación por Id, lotes de 500,
  checkpoint transaccional, lease fenced, manifiesto y reanudación. No usa
  `getDeleted`, no copia la generación 1 y no modifica generaciones, puntero,
  scheduler ni lectores oficiales.
- El resultado es un inventario actual, no una fotografía histórica: conserva
  soft deletes observables, declara hard deletes no observables, F5 bloqueado
  y certificación histórica indisponible. No hay migración ejecutada ni acceso
  Salesforce/producción.
- Pruebas: sintaxis PHP de código, migración y regresión nueva correctas; la
  suite, MariaDB, Pint, benchmark, validador documental y CI quedan pendientes
  de un entorno con dependencias. Docs-Impact: updated; Docs-Matrix-Impact: updated.
- Correctivo posterior: un fallo conserva la fase y cursor pendientes; una
  verificación remota separada y reanudable registra discrepancias agregadas
  sin payloads. El lease se renueva antes/durante/después de lecturas y sigue
  fenced. No cambia el carácter provisional, `getDeleted`, F5 ni publicación.
- Endurecimiento final: el hash mensual ya no incluye `synced_at`, payload ni
  tiempos técnicos; se elimina la columna `payload` de la migración no
  desplegada. La evidencia persiste solo metadatos mínimos y hash determinista.
- Diagnóstico seguro: los fallos mensuales guardan etapa/categoría y metadatos
  permitidos; `monthly-status` y logs no incluyen mensajes, SQL, bindings, IDs
  ni payloads. La fase/checkpoint se conservan y una reanudación válida limpia
  el diagnóstico activo tras adquirir el lease.

## 2026-11-05 — hotfix de identificadores SQL de recuperación inicial Interest

- Problema: la migración `2026_11_04_120000_create_salesforce_interest_initial_recoveries`
  generaba implícitamente nombres de índices únicos de 65, 69 y 61 caracteres.
  MariaDB limita los identificadores a 64 caracteres y rechaza la creación antes
  de que la migración se registre como aplicada.
- Corrección: se fijaron nombres explícitos para los tres únicos y los índices
  simples `status` y `phase`: `sf_iir_recovery_identifier_uq`,
  `sf_iir_candidate_generation_uq`, `sf_iir_interest_run_uq`,
  `sf_iir_status_idx` y `sf_iir_phase_idx`. Todos los índices y FK de esta
  tabla quedan por debajo de 64 caracteres. No cambian columnas, unicidad,
  selectividad, claves foráneas, F2/F5, publicación ni datos de generaciones.
- Pruebas añadidas: `InterestInitialRecoverySchemaTest` comprueba el esquema,
  unicidad e integridad referencial en la suite ordinaria. La prueba opt-in
  `InterestInitialRecoveryMariaDbMigrationTest` comprueba `SHOW INDEX` e
  `information_schema` tras `RefreshDatabase` en MariaDB 11 y solo acepta una
  base local vacía, de entorno `testing`, con prefijo
  `hrmotor_interest_recovery_test_`.
- Verificación realizada: sintaxis PHP, Laravel Pint y `git diff --check`.
  La ejecución local de PHPUnit quedó bloqueada por un autoload de Composer
  temporal que no terminó en este host; Docker Desktop no expuso un daemon, por
  lo que la integración MariaDB 11 no se ejecutó. La CI y una instancia local
  efímera MariaDB 11 deben completar esas validaciones antes de despliegue.
- Procedimiento productivo seguro: no ejecutar `migrate` hasta inspeccionar
  manualmente la tabla pendiente con `SHOW TABLES` y `SHOW CREATE TABLE`. Si la
  tabla parcial contiene filas o la migración figura como aplicada, detenerse y
  escalar; este hotfix no borra ni repara automáticamente. Si sigue `Pending`
  y la tabla parcial está vacía, la reparación debe ser aprobada y ejecutada
  manualmente por operaciones antes de reintentar exclusivamente la migración.
  No ejecutar `recover-initial`, scheduler ni ninguna operación Salesforce.

## 2026-11-05 — revisión documental del hotfix de cobertura histórica de Campañas

- La base solicitada `888a52b003c640a20e781b49790f4175806177a3` es descendiente
  directa del `HEAD` del worktree (`2b62ee2f471ebf92ab8210c6d6e67370c264ad2f`);
  por tanto, el diff completo `base..HEAD` no contiene cambios de Campañas.
  El hotfix revisado es el merge #106 (`54814e22cf8c0375e4f6c812efa02c6ab7cafc7c`),
  ya presente en ambos árboles, contrastado contra su primer padre para no
  atribuirle cambios del merge posterior de Interests.
- La evidencia vigente sigue alineada: `CampaignDashboardDatasetService` separa
  snapshots de cierres y runs abiertos, exige rangos de proveedor explícitos o
  una única interpretación heredada válida en `Europe/Madrid`/UTC, conserva el
  fin exclusivo y bloquea snapshots inválidos, días parciales y coberturas no
  acreditables. `campaigns-dashboard.js` oculta únicamente el aviso genérico
  de recuperación cuando las plataformas están disponibles; los bloqueos reales
  se presentan con `campaign-availability-notice`, cuyo estilo está en
  `resources/css/reports/leads-dashboard.css`.
- `docs/informe-campanas.md` y `docs/matriz-trazabilidad-kpi.md` ya describen
  esas reglas, sus límites, la evidencia `closure_snapshot`/`sync_run`/`mixed`,
  el tratamiento independiente de Meta y Google y la ausencia de certificación
  de Salesforce/atribución. No se modifican: no hay discrepancia semántica que
  justifique cambios cosméticos.
- Evidencia revisada: `CampaignDashboardTest` contiene regresiones para rangos
  explícitos, DST, snapshots cerrados, tramos abiertos, mezcla sin duplicación y
  cierres inválidos; `campaign-presentation.test.mjs` cubre la presentación del
  modo de recuperación y plataformas bloqueadas. `node --test
  tests/js/campaign-presentation.test.mjs` pasó 27/27. No se ejecutó PHPUnit ni
  se consultaron bases de datos o Salesforce.
- `check_documentation_integrity.py` no pudo ejecutarse: no hay intérprete
  Python utilizable en el entorno (`python` resuelve a un alias inaccesible y
  `py`/`python3` no están disponibles). El reconocimiento de
  `report_docs_maintainer` queda `NO VERIFICADO`; esta revisión se realizó como
  fallback del agente principal. `git diff --check` no detectó errores.

## 2026-11-04 — Campañas — endurecimiento de cobertura heredada de runs

- Revisión de `CampaignDashboardDatasetService::syncRunCoverageRanges()`: los sincronizadores económicos invocan `ReportSyncRunService` con límites de días de proveedor `Europe/Madrid`; desde el contrato vigente persisten además `stats.range_start` y `stats.range_end_exclusive`. Esos campos son ahora autoritativos: una declaración presente pero inválida, incompleta o no creciente no puede ampliar el intervalo usando DATETIME heredados.
- Compatibilidad segura: los runs sin rango explícito solo admiten una única representación acreditable de sus dos límites —hora civil Madrid o UTC convertido a Madrid— y ambos deben resultar inicio de día con fin exclusivo creciente. Los registros con zona distinta, timestamps malformados/no alineados, ambigüedad o huecos bloquean la plataforma. Se preservan los intervalos UTC históricos de octubre/noviembre y los cambios DST de marzo y octubre, sin elegir el candidato que cubra más días.
- Se añadieron regresiones HTTP que prueban que un rango explícito parcial vence a timestamps aparentemente más amplios, que los límites UTC históricos reconocen ambos cambios DST y que un límite heredado no acreditable de noviembre se bloquea. No se modifican cierres, snapshots, datos económicos, contratos JSON, Interests, scheduler, credenciales ni registros productivos.
- `period_end_at=1970-01-01` se registra como incidencia histórica independiente: no se reinterpreta, normaliza ni corrige en esta entrega. Requiere diagnóstico de solo lectura antes de una corrección aislada autorizada. `docs/informe-campanas.md` y `docs/matriz-trazabilidad-kpi.md` reflejan el contrato; no cambia `PROJECT_CONTEXT.md` ni `DECISIONS.md`.
- Validación local: `node --test tests/js/campaign-presentation.test.mjs` 27/27 y `git diff --check` correctos. PHPUnit focal, suite PHP, Pint y validador documental quedan pendientes: el entorno no expone un binario PHP/Python utilizable. No se declara ninguna de esas comprobaciones como superada.

## 2026-11-04 — Campañas — diagnóstico de Estado actual no disponible

- Diagnóstico de implementación: `CampaignCurrentStatusService` mantiene un inventario operativo independiente de las métricas económicas. `CampaignDashboardDatasetService` solo realiza una unión local por lote, posterior a la caché económica, con la identidad textual canónica `(platform, account_id, campaign_id)`. Meta normaliza `act_`; Google elimina los guiones de la cuenta. La relación está cubierta para ambas plataformas y una fila económica agregada de varias cuentas se marca deliberadamente ambigua, sin elegir un estado arbitrario. No hay llamadas a Meta/Google en HTTP ni fallback desde `campaign_status`/`campaign_effective_status` históricos.
- Causa operacional esperable: `CAMPAIGN_CURRENT_STATUS_ENABLED` es `false` por defecto. Con la tarea deshabilitada, o sin una ejecución acreditada del dataset `campaign_current_status` por source `plataforma:cuenta`, el valor correcto es `unavailable` / «Estado no disponible», aunque se hayan sincronizado métricas económicas. El scheduler detenido impide las ejecuciones periódicas, pero no requiere ninguna modificación: la primera lectura autorizada debe usar exclusivamente `operations:run campaigns-sync-current-status`, que obtiene su reserva persistente. No se modificaron credenciales, workers, scheduler, configuración productiva, métricas, cierres, snapshots ni certificación de Interests.
- Contrato de presentación: `fresh` exige código reconocido, `last_verified_at` no futuro y menor de 24 h, último `report_sync_runs` completado y referencia de auditoría coincidente. Una lectura antigua, intento posterior fallido o auditoría ausente queda `stale` / «Estado no actualizado»; identidad inviable/ambigua, código desconocido, fecha futura o falta de evidencia queda `unavailable`. La tabla usa texto y tooltip discretos, conservando la separación del filtro histórico y los datos operativos.
- Documentación actualizada: `docs/informe-campanas.md` y `docs/matriz-trazabilidad-kpi.md` describen la activación autorizada, la primera comprobación local sin exponer IDs ni secretos y la ausencia de cambios en scheduler/workers. `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian: no se ha modificado arquitectura ni adoptado una decisión nueva. No hay migraciones ni assets.
- Validación: revisión estática de servicio, clientes, catálogo, dashboard, contratos JSON y regresiones existentes; `node --test tests/js/campaign-presentation.test.mjs` pasó 27/27; `git diff --check` pasó. La ejecución focal de PHPUnit quedó pendiente porque este entorno no tiene un binario PHP utilizable (`php` no está en PATH y el runtime Herd previamente configurado no está presente); no se declara una prueba PHP no ejecutada como superada. No se inspeccionó producción ni se invocaron proveedores.

## 2026-11-04 — Comisiones — compactación visual de Preparación/Aprobación y Contact Center

- Origen UX: `813baac7e65341144a4c09fa5c32c404abd306c6`; la rama de revisión actual reaplica el cambio sobre `origin/main` en `35de275b1ca652bbe2b7ed323aee5c5b32f9c6af`. Se compacta exclusivamente la presentación de Comisiones: las tablas dejan de reservar una altura fija cuando su contenido es corto, conservan un máximo con desplazamiento para listados extensos y se reducen espaciados de los controles de preparación, aprobación y detalle.
- En el plan de Contact Center desde `2026-09`, la tabla resumen del roster conserva sus mismas columnas y valores. El detalle usa ahora un selector buscable por nombre o Salesforce User ID y muestra un único panel de agente con las pestañas locales Citas, Reservas y Entregas; sustituye la repetición simultánea de los tres listados para todos los agentes. La regresión HTTP comprueba que la superficie se entrega para el mes de roster.
- No cambian datos, consultas, filtros, identidad, reglas de roster, fórmulas, objetivo mensual, readiness, certificación, cierres, snapshots ni XLSX. Tampoco se introducen sincronizaciones, llamadas Salesforce, migraciones, configuración ni permisos. La interacción reutiliza los controles locales ya existentes y Blade mantiene su escape de contenido.
- Documentación: `docs/informe-comisiones.md` describe la interacción compacta y el detalle navegable de Contact Center. La documentación general, `docs/matriz-trazabilidad-kpi.md`, `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian: no se modifica un KPI, su trazabilidad, contrato de auditoría, arquitectura ni una decisión irreversible. Para la descripción de la PR corresponde `Docs-Impact: updated` con `Docs-Matrix-Impact: unchanged`, indicando como evidencia la vista Contact Center y que universo, filtros y cálculos permanecen iguales.
- Validación: build Vite local correcto en un directorio temporal y `git diff --check` correcto. Este entorno no expone ejecutables PHP, Pint, npm ni Python utilizables, por lo que PHPUnit, Pint y `docs-integrity` quedan pendientes de una CI. La PR #97 ya constaba externamente como fusionada/cerrada antes de publicar este commit y no genera una ejecución para el HEAD nuevo; no se reabrió ni se creó otra PR. No se realizó sincronización, cierre, aprobación, despliegue ni modificación de producción.

## 2026-11-03 — Cierre de observaciones de revisión de Contact Center

- Alcance: se alinean fixtures de regresión con el contrato económico vigente
  (`company_delivery_target=1000`, 1.012 entregas, 12 adicionales y 560 EUR
  para Responsable), se cubre V1/V2 tras reapertura y se refuerza la validación
  del XLSX ante filas de snapshot malformadas. No cambian fórmulas, roster,
  fuentes, permisos, esquema ni snapshots reales.
- Exportación: antes de leer campos tipados, cada fila del snapshot definitivo
  debe ser una estructura válida. Una fila inválida devuelve HTTP 409 controlado
  y no activa fallback a datos vivos; el mismo contrato ya protege un cálculo
  live no certificable. V1 sigue inmutable tras cambio de target/datos locales,
  mientras V2 se calcula y exporta exclusivamente desde su snapshot.
- Archivos funcionales y de prueba: `CommercialCommissionDashboardController`,
  `CommercialCommissionDashboardTest`, `CommissionMonthClosureTest` y
  `ContactCenterCommissionDashboardTest`. Documentación focal: este handoff,
  `docs/informe-comisiones.md`, documentación general y matriz KPI. No cambian
  `PROJECT_CONTEXT.md` ni `DECISIONS.md`: no hay arquitectura ni decisión
  irreversible nueva.
- Seguridad y rendimiento: no se exponen datos adicionales ni se relajan roles;
  el rechazo temprano evita generar un libro XLSX con evidencia inválida. No se
  añaden consultas por agente ni llamadas Salesforce. La CI del SHA funcional
  ejecutó PHPUnit (1.589 pruebas, 14.270 aserciones), Pint, build, whitespace y
  `docs-integrity` correctamente; la comprobación local se limitó a sintaxis y
  Pint focal porque este worktree no contiene `vendor`. Sin sync, cierre,
  aprobación, despliegue ni modificación de producción.

## Comisiones — integridad de roster y readiness de Vanesa (2026-11-03)

- Base `f3b2e6a0e46801451baaccaf2caba551d76354d9`. El bloque 2/3 separa la certificación del Responsable Contact Center de la de agentes: Vanesa solo depende de la cobertura mensual de Opportunities y de `company_delivery_target`; la ausencia de evidencia de citas mantiene el dashboard de agentes no listo, pero no invalida su total si sus dependencias están completas.
- Los tramos no solapados de un mismo `salesforce_user_id` se agrupan antes de calcular conversión, progresivo, bonus y total. Se emite una única fila mensual por User ID; todos los períodos reales se exponen y el nombre visible procede del tramo más reciente, sin afectar atribución económica.
- La auditoría global distingue `USER_NOT_IN_ROSTER` de `EVENT_OUTSIDE_ROSTER_EFFECTIVE_RANGE` y conserva tipo de evento, User ID, referencia y fecha. No hay migraciones, syncs reales, Salesforce, cierres, snapshots ni XLSX. `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian.

## Comisiones — plan Contact Center por roster y evidencia (2026-11-03)

- Base de trabajo `cf18adc7bfd20ac343cc930c2142a227bb5ecc34`. Desde `2026-09`, `ContactCenterCommissionDashboardService` delega en el plan de roster: la identidad económica es únicamente `salesforce_user_id`; no hay fallback por nombre, alias, teléfono ni Lead. Los meses anteriores mantienen el dashboard legado.
- Las citas salen de `commercial_commission_appointment_evidences` por fecha de captación, y reservas/entregas de `salesforce_opportunities` por fecha de evento. La certificación requiere cobertura completada del mes de ambas fuentes. Product2 se conserva para contraste con sus clasificaciones, sin alterar el universo económico de Opportunities.
- El objetivo mensual entero positivo `company_delivery_target` no tiene default: si falta, bonus y totales quedan nulos/no certificables. La fórmula de agentes usa conversión exacta con umbral 5/7 % por `SalesforceUser.created_date`, incentivo incremental 10/15/20 EUR y bonus de compañía. Vanesa German Bielsa usa el mismo objetivo y entregas elegibles, sin año previo: <90 %=0, 90--<100 %=350, >=100 %=500 + 5 EUR por excedente. Los porcentajes se redondean sólo en presentación.
- No hay migraciones, cambios de configuración de entorno, sincronizaciones reales, Salesforce, cierre, snapshot ni XLSX en esta entrega. Documentación actualizada: `docs/informe-comisiones.md`, `docs/Documentacion_general_informes_y_contraste_salesforce.md`, `docs/matriz-trazabilidad-kpi.md` y este archivo. `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian: no hay una convención ni decisión arquitectónica nueva. Pendiente: validación final de la suite/Pint/CI por el agente principal y cualquier bloque posterior de cierres/exportación bajo encargo independiente.

## Campañas — comparativa Google Venta y agregación por contexto (2026-10-27)

- Rama/worktree de esta iteración: base `aa23c2d3acc0a1f9e380ceb4fb967e28bbee1cfd`, commit funcional `78536fe2bcb1c35b37a09e5080b808f1c9484fae` (PR #91). Cambian `CampaignDashboardDatasetService::attributionRows()` y sus tests: el contexto se aplica a cada `campaign_lead_attributions` antes de agrupar por plataforma/Campaign ID/nombre. En una campaña sintética mixta Venta/Tasación, el `MIN(campaign_type)` agregado podía excluir del detalle y de la comparativa Venta todas las atribuciones, aunque quedara inversión Google y el KPI deduplicado contara la venta. Otro test conserva un cero Google real sin Interests y Meta con venta. No se cambian first touch, matching, atribuciones persistidas, métricas históricas, fórmulas, snapshots ni cierres.
- El payload económico pasa de caché `campaign-dashboard-v7` a `v8` y la auditoría KPI de `campaign-dashboard-kpi-audit-v1` a `v2`, evitando servir respuestas anteriores durante su TTL de diez minutos. El esquema y permisos del CSV de campañas no cambian, pero sus recuentos en un contexto mixto pueden corregirse porque `exportRows()` usa el mismo payload que el detalle. No afirmar invariancia de los valores presentados. No hay migración, variable, dependencia, proveedor ni llamada adicional durante HTTP; la consulta SQL agrega el subconjunto filtrado.
- El diagnóstico de octubre sigue **pendiente**: no hubo acceso a datos productivos ni evidencia de que el caso sintético explique el cero Google comunicado. El [procedimiento de diagnóstico](../operaciones-produccion.md#diagnóstico-de-google-ads-venta-con-inversión-y-cero-resultados) fija el rango civil Madrid 1–27 octubre como UTC `[2026-09-30 22:00:00, 2026-10-27 23:00:00)`, con consultas parametrizadas y agregadas de `campaign_lead_attributions` y `campaign_attributions` por plataforma/tipo, campañas mixtas, filtros efectivos y linaje de sincronización. No devuelve PII ni identifica campañas en el resultado compartible. Distinguir cero legítimo, filtro/contexto y fuente no certificada antes de proponer otro cambio.
- Documentación modificada por el agente documental: `docs/informe-campanas.md`, `docs/operaciones-produccion.md`, `docs/matriz-trazabilidad-kpi.md` y este HANDOFF. No cambian módulos o convenciones (`PROJECT_CONTEXT.md`), ni se adopta una decisión arquitectónica nueva (`DECISIONS.md`). La suite PHP completa pasó con 1507/1507 pruebas y JavaScript con 25/25 antes de versionar las claves de caché; después pasaron 73/73 pruebas PHP focales, Pint y `git diff --check`. El validador local pasó con una descripción temporal que incluía `Docs-Impact: updated` y `Docs-Matrix-Impact: updated`, pero el PR #91 se abrió sin descripción: el job `Validate PR documentation` falló exclusivamente por ausencia de `Docs-Impact`. Esta corrección solo actualiza este HANDOFF y la descripción del PR: no cambia base de datos, configuración, permisos, seguridad ni rendimiento. Sus 38 pruebas documentales pasaron con una omisión por symlinks en Windows; `git diff --check` pasó. Quedan el validador integral sobre el commit definitivo y los checks remotos tras publicar. Sin consultas productivas, sincronización, despliegue ni limpieza de caché global desde esta tarea. Riesgo pendiente: comparar los recuentos autorizados de octubre y el CSV antes/después bajo filtros idénticos; rollback de código restaura la agregación anterior y puede volver a mostrar ceros incorrectos en campañas mixtas.

## Campañas — reconciliación horaria y contexto publicado (2026-10-27)

- Rama `fix/campaign-automatic-update-closures`, base de esta iteración `eb9ef9e69079433587f397345b109b7884b0470a`; diff sin commit al iniciar la revisión. Cambios de aplicación en `ReconcileCampaignPublicationCommand`, `CampaignPublicationReadiness`, comando de refresco, metadata del dashboard, catálogo y salida operacional. El agente documental modificó únicamente `docs/informe-campanas.md`, `docs/operaciones-produccion.md`, `docs/matriz-trazabilidad-kpi.md`, `docs/ai/DECISIONS.md` y este HANDOFF. `PROJECT_CONTEXT.md` permanece porque no cambian módulos ni convenciones generales.
- La nueva tarea del catálogo se programa cada hora de 09:20 a 23:20 en `Europe/Madrid`, sin disparo manual desde la interfaz; cada pasada reintenta una sola dependencia mediante su reserva operacional existente. No modifica los horarios ordinarios de las fuentes, la atribución ni el refresco. El límite de tres runs no omitidos por tarea y día civil, con origen `scheduler`, incluye la pasada ordinaria. Un fallo, una reserva ocupada o el límite pueden dejar la publicación pendiente después de las 23:20. Mantener el scheduler detenido durante la revisión previa al despliegue, autorizar por separado su reactivación y comprobar entonces que la tarea nueva esté habilitada y reserve a lo sumo una hija por pasada.
- El refresco omite snapshots duplicados si la publicación predeterminada ya es vigente. Guarda `filters_hash` SHA-256 de filtros normalizados sin fechas; `published(start,end,filters)` exige misma huella y cobertura del snapshot y atribución para acreditar `dataset_cutoff_at`. Un subperíodo cubierto con igual contexto puede usar la marca; filtros distintos, rango externo, huella histórica distinta y período totalmente cerrado quedan neutrales. No se modifican fórmulas, universo, atribuciones, cierres, CSV ni datos económicos; no hay migración, nueva variable ni petición externa durante HTTP. Los snapshots antiguos no se reescriben.
- Seguridad y rendimiento: una tarea hija por pasada y límites de reintentos acotan carga de proveedores; se conservan exclusión persistente, auditoría y permisos existentes. El código no garantiza recuperación de toda la cadena el mismo día ni calidad de datos productivos. El cero Google Ads Venta sigue pendiente de diagnóstico autorizado. Pruebas focales 155/155 y suite PHP completa 1505/1505 (13.890 aserciones); JS 25/25, Pint focalizado y `git diff --check` correctos. La suite detectó una expectativa de 21 alertas en `OperationalTaskReviewTest`; se actualizó a 22 para incluir el nuevo task y se repitió íntegramente. Validador de PR pendiente del HEAD y cuerpo definitivos. Sin sincronización real, base de datos productiva ni despliegue ejecutados.

## Revisión sénior de Campañas — linaje de fuentes y publicación (2026-10-27)

- Rama `fix/campaign-automatic-update-closures`, base `493e6052ef499c74e56d563b937365f4b06f29a0`, commit previo `0e007785aad3c53568b72c30c59a3bc1114baa80`. El diff nuevo incorpora `CampaignPublicationReadiness`, comandos de atribución/refresco, catálogo y salida operacional, contadores de Opportunity, huella del snapshot directo, metadata del dashboard, pruebas de publicación y prueba aislada MariaDB. El agente documental modificó exclusivamente `docs/informe-campanas.md`, `docs/informe-reservas-ventas.md`, `docs/informe-comisiones.md`, `docs/informe-stock.md`, `docs/matriz-trazabilidad-kpi.md`, `docs/operaciones-produccion.md`, `docs/guia-mantenimiento-documental.md`, `docs/ai/PROJECT_CONTEXT.md`, `docs/ai/DECISIONS.md` y este HANDOFF; el agente principal debe revisar el diff final. Los tres documentos funcionales adicionales explican que los metadatos compartidos de sincronización no cambian sus universos, fórmulas ni exportaciones. La guía registra el mapeo explícito del comando compartido `SalesforceSyncOpportunitiesCommand.php` a los cuatro informes: su nombre plural no coincidía con el prefijo reconocido por el validador. El agente principal añade el mapa y su regresión; la validación del PR debe repetirse con el HEAD definitivo.
- Decisión: `report_sync_runs` aporta linaje persistente para fuentes Meta, Google, F2 y Opportunities; el snapshot directo aporta ID/cutoff/huella. El builder automático exige fuentes completas mediante `--require-ready`, conserva en su run IDs de fuentes y rango y omite reconstrucción cuando F2/Opportunity no cambiaron materialmente, la huella directa sigue igual y el rango ya está cubierto. Un build manual sin evidencia completa se marca `unverified`, nunca certifica publicación. La tarea programada no se ejecuta si la evidencia falta.
- `reports:refresh-campaigns --store` requiere runs Meta/Google que cubran el tramo abierto y atribución vigente que cubra el rango; revalida linaje antes de insertar el snapshot y lo registra con su run de publicación en la misma transacción. `dataset_cutoff_at` depende de una publicación persistida que cubra el período consultado, con `dataset_freshness_reason` genérico en ausencia de evidencia. Un período totalmente cerrado conserva lectura del snapshot aprobado, pero no acredita frescura operativa en la marca. Los últimos runs de fuente pueden proceder de operación manual válida; el éxito operacional viejo no basta frente a un run fuente más reciente fallido. La caché versiona estados de runs para no conservar una fecha acreditada después de un fallo.
- Cierres no consecutivos: el rango ordinario comienza después del último mes cerrado; una reapertura anterior solo permite un rango aislado que acabe antes del cierre siguiente y requiere autorización económica. La prueba MariaDB aislada usa dos procesos para la carrera cierre/escritura; no se extrapola a carga productiva. Sin nueva migración, configuración, proveedor HTTP, permiso ni fórmula económica. El diagnóstico Google Ads Venta sigue pendiente de datos autorizados; no se cambió matching ni se certificaron KPI.
- Seguridad y rendimiento: errores del refresco no imprimen excepciones sensibles, consultas de linaje son locales y por dataset/source; los runs intermedios se recorren por lotes. No se añaden llamadas remotas al render ni consultas por campaña. La retención transversal de runs completados (~un mes) y fallidos/no verificados (14 días) permanece; la pérdida de evidencia requerida degrada frescura o fuerza reconstrucción, sin prolongar retención en este correctivo. El agente principal ejecutó la suite PHP completa: 1.493/1.493 pruebas y 13.680 aserciones correctas; tras añadir una regresión adicional, el archivo focal `CampaignPublicationReadinessTest` pasó 9/9. JavaScript: 25/25; Pint focalizado: correcto; sintaxis PHP: 16/16; MariaDB temporal: carrera de dos procesos superada (`entered`, `metric_written`, `closed`, espera de cierre 1,71 s y conexión de escritura fijada). La instancia MariaDB de prueba se detuvo. El agente documental ejecutó 37 pruebas documentales: 36 correctas y una omitida por restricción local de symlinks Windows. Queda la validación documental con HEAD y cuerpo de PR tras el commit. No declarar éxito productivo, reactivación del scheduler ni actualización de octubre.

## Campañas — guarda de cierres y evidencia de actualización (2026-10-27)

- Base comprobada por el agente principal: `origin/main` `493e6052ef499c74e56d563b937365f4b06f29a0`; rama aislada `fix/campaign-automatic-update-closures`. El agente documental recibió el diff de trabajo, incluidos los archivos nuevos, y solo modificó `docs/informe-campanas.md`, `docs/operaciones-produccion.md`, `docs/matriz-trazabilidad-kpi.md`, este HANDOFF y `docs/ai/DECISIONS.md`. Commit y validación final pendientes del agente principal.
- Problema y decisión: la lectura del informe respetaba snapshots cerrados, pero Meta/Google y el builder podían reemplazar el rango histórico solicitado por `--days=120`. El nuevo `CampaignOpenInvestmentWindow` consulta la última fila `closed` de `campaign_investment_closures` en la conexión de escritura, acota rangos mixtos y bloquea los totalmente cerrados. Sincronizadores, builder, cierre y reapertura comparten bloqueo asesor MariaDB/MySQL; se revalida la ventana antes de cada reemplazo transaccional. `--dry-run` de atribución permanece de solo lectura. No se cambian reglas de matching, KPIs, inversión cerrada ni snapshots.
- Observabilidad: Meta/Google declaran intervalo efectivo en CLI y guardan estadísticas sanitizadas en `report_sync_runs`; un rango totalmente cerrado queda `skipped` con motivo `closed_period`, y una cuenta/inventario fallido no constituye run completo. Meta rechaza paginación incompleta, y ambos validan fecha diaria antes de persistir. La ventana programada del catálogo sigue en 120 días: el servicio aplica el límite también en CLI manual. Los comandos calculan fecha civil por defecto en Europe/Madrid.
- Dashboard: el aviso de F2 posterior a atribución requiere evidencia persistida de Interest modificado dentro del período o previamente atribuido a él; una sincronización horaria sin cambios no lo dispara ni oculta cambios anteriores pendientes. La caché versiona run F2 y estado operacional Meta/Google. `dataset_cutoff_at` queda nulo y la UI dice «Actualización del informe no verificada» cuando falta alguna de las dependencias que el método verifica. **Límite:** esto todavía no certifica la última sincronización Opportunities/directa ni el último refresco del snapshot; no afirmar actualidad integral a partir de la etiqueta.
- Google Ads Venta: no hay acceso a registros productivos y la causa del cero comercial no está verificada. No se cambiaron atribución, first touch, denominadores ni clasificación. El procedimiento agregado de solo lectura en `docs/operaciones-produccion.md` sigue campaña/cuenta, UTM Interest, matching/ambigüedad, Opportunity, Venta y filtros sin exponer PII. Solo una pérdida reproducible con datos autorizados justificaría otro cambio funcional.
- Base de datos y configuración: ninguna migración ni variable nueva; no se modifican tablas históricas con datos reales en esta tarea. Las pruebas de aplicación usan datos sintéticos. Seguridad: sin credenciales, tokens, respuestas completas de proveedor, acceso remoto ni consultas productivas; errores sanitizados, guardas también para comandos manuales y sin permiso HTTP nuevo. Rendimiento: una consulta indexable de cierre por operación y procesamiento por cuenta existente; el bloqueo puede agotar su espera de 30 segundos bajo contención y aborta de forma segura. No se añaden consultas por campaña durante HTTP.
- Pruebas ejecutadas: suite PHP completa, 1.484 pruebas y 13.651 aserciones correctas; 51 pruebas focales de cierres y operaciones correctas tras el último ajuste; 25 pruebas JS de Campañas correctas; build Vite correcto con bundle y manifest comprobados; Pint focalizado, sintaxis PHP y `git diff --check` correctos. Las 37 pruebas documentales finalizaron con 36 correctas y una omitida por la limitación de symlinks de Windows. La comparación sintética conserva filas de inversión, atribuciones y snapshots cerrados. El validador integral de PR requiere HEAD del commit y descripción definitiva. No declarar validación MariaDB concurrente, recuperación de octubre ni causa productiva Google sin evidencia adicional.
- Operación pendiente: verificar inventario de cierres y procesos antiguos antes de reactivar el scheduler; publicar release con bundle/manifest; autorizar por separado cualquier recuperación del mes abierto; comparar huellas y KPIs cerrados antes/después. Rollback de código/assets únicamente, con escritores económicos desactivados si se vuelve a un release sin guarda. No se despliega, sincroniza ni altera producción aquí.

## Google Ads v25 — fechas de la sincronización económica (2026-10-27)

- Base `origin/main` `67e43f7cf9cc0b175d0c1ac4637095c8402b9267`; rama `fix/google-ads-v25-economic-dates`. El agente documental recibió el diff completo de los dos servicios y las pruebas; modificó únicamente `docs/informe-campanas.md`, `docs/matriz-trazabilidad-kpi.md`, `docs/operaciones-produccion.md` y este HANDOFF. Commit final pendiente del agente principal.
- Causa: según la evidencia productiva comunicada, Google v25 acepta una consulta económica mínima pero rechaza la completa con `INVALID_ARGUMENT / UNRECOGNIZED_FIELD` por `campaign.start_date`/`campaign.end_date`. La documentación oficial v25 define `campaign.start_date_time`/`campaign.end_date_time` en hora civil de la cuenta. El código pide esos campos y valida `startDateTime`/`endDateTime` como `YYYY-MM-DD HH:MM:SS`, fecha calendario y hora válidas; extrae la fecha sin convertir zona. Ausencia o vacío quedan `NULL` en los DATE existentes; una fecha inválida aborta el reemplazo transaccional por cuenta.
- Las respuestas `searchStream` HTTP 200 estructuralmente incompletas producen error genérico antes de sustituir métricas previas; una respuesta válida vacía conserva el contrato existente. No cambian `segments.date`, micros, impresiones, clics, conversiones, Campaign ID textual, atribuciones, fórmulas, API/CSV, snapshots ni cierres. No hay migración, dependencia, configuración nueva ni assets. El estado operativo actual conserva su inventario y sincronización separados.
- Seguridad/rendimiento: excepciones genéricas y advertencias existentes sin tokens ni respuestas completas; sin consulta adicional por campaña, llamadas HTTP del dashboard o cambios de permisos. Las pruebas usan HTTP simulado y SQLite; no se consultaron Google, Salesforce ni bases de datos productivas.
- Pruebas comunicadas por el agente principal antes de esta revisión: focal Google 8/8, focal campañas 161/161, suite PHP completa 1473/1473, Pint focal, sintaxis y `git diff --check` correctos. El agente documental ejecuta por separado las validaciones documentales. Ninguna prueba local certifica aún la recuperación productiva ni una comparación de métricas reales antes/después.
- Despliegue pendiente de autorización: publicar el código tras revisión, confirmar configuración efectiva v25 sin imprimir secretos, acordar intervalo abierto y supervisar la siguiente ejecución económica autorizada, cotejando run, advertencias y métricas por cuenta/día. No sincronizar ni reconstruir meses cerrados. Rollback de código restaura el release anterior sin tocar datos, pero reintroduce los campos GAQL rechazados; las escrituras productivas posteriores requieren evaluación separada. No hubo despliegue, merge, push, sincronización real ni operación destructiva en esta tarea.
- Riesgo pendiente: el comportamiento del proveedor y la integridad económica productiva tras la siguiente ejecución solo se podrán confirmar con evidencia operacional autorizada. La auditoría integral de KPIs de Campañas continúa pendiente. `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian: se corrigen campos y validación del cliente existente, sin arquitectura o decisión nueva difícil de revertir.

## Correctivo Meta Ads / Google Ads para estados actuales (2026-10-27)

- Base de trabajo comunicada: `main` en `6f80e06aa8ddf5e5510789ec1f1a11e6a7e9dbc2`; rama `fix/campaign-provider-current-status-v25`. Alcance de este registro: `MetaAdsClient`, `GoogleAdsClient`, `config/services.php` y pruebas focales de estado, dashboard y operación; documentación en `docs/informe-campanas.md`, `docs/matriz-trazabilidad-kpi.md`, `docs/operaciones-produccion.md` y este HANDOFF. El agente documental solo editó documentación. El SHA de commit resultante lo aporta el agente principal.
- Causa: Meta rechaza el parámetro de filtrado `effective_status` del inventario aunque permite devolver ese campo. Google `v22` devuelve `UNSUPPORTED_VERSION` pese a OAuth correcto; una GAQL de atributos en `v25` respondió HTTP 200 según evidencia productiva comunicada. La consulta Meta sin el parámetro devolvió 189 campañas, 10 ACTIVE y 179 PAUSED, en una página. Esa observación no demuestra todavía que el sincronizador completo funcione para todas las cuentas.
- Decisión: Meta mantiene `fields=id,account_id,name,status,effective_status` y quita solo el parámetro rechazado; conserva validación de estados, normalización `act_`, paginación y escritura atómica por cuenta. Google cambia el predeterminado `GOOGLE_ADS_API_VERSION` y los fallbacks del cliente a `v25` para inventario `search` y métricas/identificadores `searchStream`; una configuración explícita sigue prevaleciendo. No se modificaron fórmulas, normalizadores económicos, filtros históricos, API/CSV, atribuciones, snapshots o cierres. No hay migraciones ni nuevas dependencias.
- Seguridad y rendimiento: pruebas con HTTP simulado; no se ejecutaron APIs reales, sincronizaciones ni activación del scheduler. Las advertencias de integración son genéricas; el error simulado no expone tokens ni escribe métricas. No se añaden llamadas durante HTTP, nuevas consultas por campaña ni logs de payload. `OperationalTaskOutput` ya marca como fallida una ejecución `campaigns-sync-google` que comunica fallo aunque su comando salga con código 0; se añadió regresión, sin cambiar su contrato.
- Pruebas comunicadas por el agente principal antes de la revisión documental: suite PHP 1469/1469, JavaScript 25/25 y Pint focal correctos. El agente documental ejecuta por separado las pruebas y validaciones de documentación; la validación integral del PR requiere commit HEAD y descripción final. Ninguna prueba simulada acredita compatibilidad de `searchStream` económico con cuentas Google reales ni integridad productiva posterior a una sincronización autorizada.
- Acción operacional posterior, no realizada: revisar el valor efectivo de `services.google_ads.api_version`. Si producción define `GOOGLE_ADS_API_VERSION=v22`, el nuevo predeterminado no surte efecto; un responsable debe aprobar su cambio a `v25`, refrescar caché de configuración y reiniciar procesos persistentes. Mantener `CAMPAIGN_CURRENT_STATUS_ENABLED=false` al desplegar. La primera ejecución de estados requiere autorización separada y revisión por cuenta de `operational_task_runs`/`report_sync_runs`; la ejecución anterior ID 4728 falló y no dejó estados verificados, según contexto comunicado. Antes de cualquier nueva sincronización económica revisar rangos y cierres; no se autoriza reprocesar períodos cerrados. Rollback coordinado de código y configuración, sin borrado de tablas ni regeneración histórica.
- Riesgos pendientes: cobertura real de cuentas Meta, compatibilidad completa de Google `v25` para `searchStream` económico y recuperación del estado vigente en el dashboard requieren verificación operacional autorizada. La auditoría integral de KPIs de Campañas sigue pendiente; esta corrección no la certifica. `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian: se corrige el cliente existente y su versión predeterminada, sin arquitectura ni convención nueva.

## Cierre de seguridad del validador documental (2026-10-23)

- Estado inicial: rama `chore/report-docs-maintainer`, HEAD `0113146fe88750e5eaf76dbd679746856c2f571b`. Se conservaron las modificaciones previas en `.gitignore`, `AGENTS.md`, este HANDOFF y los seis archivos nuevos de infraestructura; sin limpieza, cambio de rama, commit ni push.
- Problema: el estado Git `T` pasaba; un symlink nuevo o modificado podía presentarse como `A` o `M` y pasar; `.gitignore` y la CI principal podían declararse `Docs-Impact: none` sin revisión de controles.
- Archivos ajustados ahora: `scripts/check_documentation_integrity.py`, `tests/documentation/test_check_documentation_integrity.py`, `.github/workflows/docs-integrity.yml`, `docs/guia-mantenimiento-documental.md` y este HANDOFF. El workflow conserva `contents: read`, checkout sin credenciales y `pull_request`; no se modificaron PHP de aplicación, reglas de negocio, documentos funcionales ni configuración de producción.
- Solución: `D`, `R`, `T` y estados inesperados fallan con ruta y causa. Para cada ruta no eliminada del diff NUL, `git ls-tree -z` consulta en lotes el modo de HEAD con pathspec literal; solo se aceptan archivos regulares `100644`/`100755`. Symlinks `120000`, gitlinks y modos no verificables fallan. Los documentos obligatorios y los enlaces locales de la matriz se comprueban sin seguir componentes symlink fuera del repositorio. `.gitignore` y `.github/workflows/ci.yml` se añaden a los controles exactos que exigen `Docs-Impact: updated`, guía y pruebas documentales en el diff; no se generaliza a otros workflows.
- Decisión HANDOFF: `AGENTS.md` mantiene la obligación de actualizarlo en tareas del proyecto. No se convierte en puerta automática para cada PR funcional: la comprobación por rutas no puede certificar el contenido ni distinguir de forma fiable todas las ediciones editoriales; el agente principal y el revisor humano deben verificarlo. La primera PR documental con `Docs-Impact: updated` sigue admitida por prueba específica.
- Base de datos/configuración: sin migraciones, cambios de datos, variables de entorno ni cachés. Seguridad: no se leen destinos de symlinks ni secretos; antes de Python, el workflow comprueba modos Git regulares del script y pruebas documentales y modo árbol de sus directorios. No se introducen permisos de escritura, `pull_request_target`, autoaprobación, commits, push o despliegues. Rendimiento: una consulta `ls-tree` por lote de hasta 64 rutas cambiadas; el preflight solo consulta los entry points y directorios de control, sin recorrido global del repositorio ni ejecución Laravel/Salesforce.
- Pruebas: antes de corregir, 34 pruebas con 9 fallos esperados en `T`, symlinks `A`/`M`, controles y estado inesperado. El control previo del workflow también falló en prueba focal antes de añadirse. Después, 35 pruebas descubiertas: 34 correctas y una omitida localmente porque Windows deniega crear un symlink real (WinError 1314). Las tres integraciones con repositorio Git temporal y entradas `120000` sí se ejecutaron y pasan, incluido `T` real. Las 27 pruebas anteriores siguen pasando. Pendiente verificar la prueba de symlink del sistema de archivos y el preflight Bash en Linux CI; la CI remota aún no se ha ejecutado.
- Acciones manuales: revisar el diff completo, incluidos archivos aún no rastreados, y configurar `docs-integrity` como required status check tras la primera PR. La carga efectiva del TOML del subagente sigue **NO VERIFICADA**. No se realizó la auditoría inicial de informes.

## Hardening de la infraestructura documental (2026-10-23)

- Estado inicial verificado antes de editar: rama `chore/report-docs-maintainer`, HEAD `0113146fe88750e5eaf76dbd679746856c2f571b`. Existían cambios sin confirmar en `.gitignore`, `AGENTS.md`, `docs/ai/HANDOFF.md` y seis archivos nuevos de infraestructura documental. Se conservaron. La referencia local `origin/main` es `72d7fb968bb61c168dcd38c9c624882380ab1b72`, distinta del SHA remoto comunicado `01d3aa8ad428ad413f184741d9a4f2314696f1fe`; no se hizo fetch y no se afirma el estado remoto actual.
- Problema: faltaba el evento `pull_request.edited`; un documento funcional actualizado bastaba sin matriz en el diff; rutas PHP/Blade/JS sin palabras clave podían escapar; el servicio financiero solo exigía la guía genérica de Comisiones. Los controles también podían alterarse desde sus pruebas o instrucciones sin revisión conjunta.
- Archivos ajustados dentro de la infraestructura: `.github/workflows/docs-integrity.yml`, `scripts/check_documentation_integrity.py`, `tests/documentation/test_check_documentation_integrity.py`, `docs/guia-mantenimiento-documental.md`, `docs/matriz-trazabilidad-kpi.md` y este HANDOFF. Se mantuvieron `.codex/agents/report_docs_maintainer.toml`, `.gitignore` y `AGENTS.md` tal como estaban al inicio de esta tarea. No hay archivos eliminados ni renombrados, ni cambios de PHP de aplicación.
- Decisiones: el workflow escucha `opened`, `synchronize`, `reopened`, `edited` y `ready_for_review` hacia `main`, con Python 3.12 mediante `actions/setup-python@v5`. Para código funcional mapeado con `Docs-Impact: updated`, `Docs-Matrix-Impact: updated` exige la matriz en el diff; `unchanged` exige razón técnica y evidencia en una ruta funcional modificada. La declaración no prueba la semántica y requiere revisión humana. Las rutas ejecutables sin mapa se detectan por directorio/extensión; `Docs-Outside-Paths` debe enumerarlas exactamente y justificar su pertenencia ajena a los seis informes. Las fuentes financieras requieren la guía financiera; rutas de fórmula comercial requieren el cálculo comercial, con excepciones `unchanged` justificadas. Workflow, script, pruebas, guía, TOML y `AGENTS.md` son controles que exigen revisar guía y pruebas conjuntamente.
- Base de datos, configuración y compatibilidad: ninguna migración, variable de entorno, dato o configuración productiva. Cambia el contrato de descripción de PR: las PR funcionales futuras necesitan los nuevos campos de matriz y, según la ruta, los campos especializados o de excepción. La guía contiene ejemplos. La política no crea fichas KPI inventadas; la auditoría inicial continúa pendiente. `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian porque no se altera la arquitectura de la aplicación ni se adopta una decisión arquitectónica irreversible.
- Seguridad: se conservan `permissions: contents: read`, `persist-credentials: false`, `fetch-depth: 0` y `pull_request` sin `pull_request_target`. No se introducen tokens de escritura, secretos, producción, commits, push, despliegues ni acceso a Salesforce o base de datos. El código de la PR se ejecutará sin privilegios elevados. La validez material de las excepciones sigue a cargo de revisión humana.
- Rendimiento: el validador procesa solo las rutas del diff NUL desde `merge-base` y lee los documentos exigidos; no recorre todo el repositorio ni ejecuta Laravel o sincronizaciones. Las pruebas documentales terminaron en segundos.
- Pruebas: primero se añadieron regresiones y se ejecutaron contra las reglas defectuosas: 24 tests, 9 fallos esperados que reprodujeron evento, matriz, ruta desconocida, documento especializado y protección de controles. Tras corregir: 27 tests documentales, todos correctos con Python 3.12.14; `git diff --check` correcto. Se revisaron `git status --short --untracked-files=all`, `git diff --name-status` y los seis archivos nuevos; comprobación de espacios en no rastreados sin incidencias. No se ejecutaron tests Laravel porque no cambió código de aplicación.
- Acciones manuales y límites: revisar el diff completo, incluidas rutas nuevas no rastreadas; redactar el bloque `Docs-Impact` de la futura PR según la guía; ejecutar el workflow en GitHub y configurar manualmente `docs-integrity` como required status check después de su primera aparición. La carga efectiva del TOML personalizado sigue **NO VERIFICADA** pese a la delegación previa. La CI remota y el SHA real de `main` no se comprobaron en esta tarea. No se creó PR, commit ni push.

## Infraestructura de mantenimiento documental (2026-10-22)

- Base verificada: rama `fix/campaign-historical-status-visibility`, HEAD inicial `0113146fe88750e5eaf76dbd679746856c2f571b`, árbol limpio. El commit orientativo de la tarea no era HEAD. Sin commits, push ni PR.
- Tarea: se creó el agente de proyecto `report_docs_maintainer`, el contrato y la estructura pendiente de la matriz de KPIs, guía de uso, validador determinista con pruebas y Action independiente `docs-integrity`. No se hizo la auditoría inicial ni se modificaron reglas de negocio.
- Archivos modificados: `AGENTS.md`, `.gitignore`, `docs/ai/HANDOFF.md`. Archivos nuevos: `.codex/agents/report_docs_maintainer.toml`, `.github/workflows/docs-integrity.yml`, `docs/matriz-trazabilidad-kpi.md`, `docs/guia-mantenimiento-documental.md`, `scripts/check_documentation_integrity.py`, `tests/documentation/test_check_documentation_integrity.py`. Sin eliminaciones ni renombrados.
- Decisiones: no se añade `.codex/config.toml` porque la configuración oficial actual habilita subagentes por defecto. `.gitignore` permite solo el TOML versionado y mantiene ignorado el entorno personal. El validador usa `merge-base` hasta HEAD, rutas terminadas en NUL y un contrato de PR `Docs-Impact`; las rutas funcionales no mapeadas fallan. La excepción `none` requiere alcance, razón técnica y evidencia. Los cambios en los controles requieren revisar guía y pruebas.
- Base de datos y configuración: ninguna migración ni variable de entorno. La protección de `main` requiere marcar manualmente `docs-integrity` como required status check.
- Seguridad: workflow `pull_request` con `contents: read`, checkout sin credenciales persistidas y sin disparadores privilegiados; no hay secretos ni servicios externos en el validador. El agente documental tiene límites por instrucciones, no por sandbox independiente; el principal revisa el diff. No se añadieron cifras internas nuevas.
- Rendimiento: análisis acotado a `git diff` y documentos concretos; sin Laravel, bases de datos, Salesforce ni APIs durante validación.
- Verificaciones: 17 tests Python del validador correctos; TOML parseado con `tomllib`; tests revisan permisos y triggers del workflow. Prueba de delegación de solo lectura ejecutada sin cambios, pero el agente resultante **no recibió** las instrucciones TOML como instrucciones efectivas; reconocimiento nativo **NO VERIFICADO**. `codex exec` de solo lectura no pudo conectarse por la restricción de red del entorno. `git diff --check`, estado y diff final se revisaron; no se ejecutó suite PHP porque no hay código de aplicación modificado.
- Pendiente: comprobar en una nueva sesión Codex con conectividad que el agente personalizado carga sus instrucciones, e incorporar el required status check en GitHub. La auditoría inicial de seis informes queda para otra tarea. Un revisor humano debe validar contenido y justificaciones `Docs-Impact: none`; la CI no prueba semántica.

## Endurecimiento de estados históricos reconocidos (2026-10-22)

- Inicio limpio en fix/campaign-historical-status-visibility, HEAD 9bbff3e40551958cd5c1150293bc02ecbf8a8d2d. Commit adicional en la misma rama, sin merge, push ni despliegue.
- Problema: excluir solo vacíos/UNKNOWN/UNSPECIFIED admitía cadenas arbitrarias y normalizaba tipos/formato inválidos, pudiendo mostrar Inactiva (histórico) sin evidencia válida.
- Integraciones inspeccionadas: MetaAdsClient solicita effective_status y MetaCampaignSyncService lo copia sin traducción; GoogleAdsClient solicita campaign.status y GoogleCampaignSyncService lo copia sin traducción. No hay enum local exhaustivo. Contraste con Campaign.EffectiveStatus del SDK oficial de Meta y referencia oficial Google CampaignStatus, enlazadas en docs/informe-campanas.md. Ninguna llamada a cuentas o sincronización ejecutada.
- Solución: sets privados creados una vez por módulo. Meta ACTIVE/PAUSED/DELETED/ARCHIVED/IN_PROCESS/WITH_ISSUES; Google ENABLED/PAUSED/REMOVED. Solo cadenas canónicas exactas permiten presentar la etiqueta del backend; otros códigos, campos de otra plataforma, tipos, espacios o minúsculas quedan neutrales. Salesforce sigue neutral. Sin duplicación de reglas de clasificación económica.
- Archivos: resources/js/reports/campaign-presentation.js; tests/js/campaign-presentation.test.mjs; docs/informe-campanas.md; docs/ai/CAMPAIGN_PRESENTATION_DIAGNOSTIC.md; docs/ai/HANDOFF.md; public/build/manifest.json; bundle de campañas sustituido por public/build/assets/campaigns-dashboard-DTHx9DKs.js.
- Pruebas: node --test tests/js/campaign-presentation.test.mjs => 10/10 correctos; PHP Herd 8.4 -d max_execution_time=0 vendor/bin/pest --filter=CampaignDashboardTest --compact => 49/49, 512 aserciones, 6,951 s. Incluye integridad económica y contrato API/CSV existentes. node --check resources/js/reports/campaign-presentation.js y git diff --check correctos. No PHP modificado; no se requiere Pint focalizado. No se repite suite global.
- Build npm run build correcto (Vite 8.3.4); aviso de deprecación module.register() de Node. Bundle/manifest actualizados. Verificación automática: solo cambia la entrada de campañas en el manifest, todos sus archivos existen y el bundle incluye los estados de la lista.
- Integridad/seguridad: git diff 9bbff3e --exit-code -- app database routes sin diferencias; sin cambios económicos, API, CSV, filtros, atribuciones, snapshots, cierres, sincronizaciones, migraciones, autenticación, permisos o CSP. Escape HTML probado también con texto arbitrario malicioso. Sin secretos o datos reales en fixtures/docs.
- Rendimiento: Set.has en memoria O(1) por fila; sin consultas ni llamadas remotas. Sin arquitectura o convención general nueva: PROJECT_CONTEXT.md y DECISIONS.md no cambian.
- Acciones manuales: publicar assets y manifest del mismo release conjuntamente durante despliegue autorizado; comprobar caché y texto servido. No se ejecuta despliegue. Sin migraciones, variables, dependencias o invalidación de caché económica. Rollback de código y assets juntos.
- Riesgo deliberado: códigos nuevos/no contemplados quedarán neutrales hasta revisión explícita. No se afirma estado remoto vigente. Sigue pendiente QA visual real; no se alteran las limitaciones legacy de etiquetas API/CSV ya documentadas.


## Visibilidad del estado histórico de campañas (2026-10-22)

- Base verificada tras git fetch origin: 72d7fb968bb61c168dcd38c9c624882380ab1b72. Árbol inicial limpio; rama nueva fix/campaign-historical-status-visibility desde origin/main. Sin merge, push ni despliegue.
- Causa: frontend sustituía incondicionalmente toda etiqueta por Estado no disponible. Además mergeRows asigna campaign_status_label antes de añadir intereses: una fila sin estados puede tener etiqueta Inactiva/null y ser activa para campaignIsActive final por fallback histórico. Confirmado con prueba sintética de métricas+atribución y atribución sin métricas.
- Corrección únicamente visual: historicalStatusPresentation traduce Activa/Inactiva recibidas a Activa (histórico)/Inactiva (histórico) cuando existe evidencia local del estado relevante de Meta/Google. No reproduce la regla activa/inactiva de PHP ni infiere estados por intereses. Sin evidencia, estados UNKNOWN/UNSPECIFIED, etiqueta ausente o procedencia Salesforce => Estado no disponible. Tooltip niega consulta actual a plataformas. Encabezado de columna Estado histórico; selector y filtros sin cambios.
- Parte detenida por restricción de contrato: recalcular la etiqueta después de atribuciones cambiaría campos de API/CSV. No se hace; las filas afectadas se presentan neutrales. Sigue pendiente cualquier corrección de esa semántica legacy bajo aprobación separada. No se identifica estado remoto vigente.
- Archivos fuente/pruebas/docs: resources/js/reports/campaign-presentation.js; resources/js/reports/campaigns-dashboard.js; tests/js/campaign-presentation.test.mjs; tests/Feature/CampaignDashboardTest.php; docs/informe-campanas.md; docs/ai/CAMPAIGN_PRESENTATION_DIAGNOSTIC.md; docs/ai/HANDOFF.md. Assets: public/build/manifest.json, bundle anterior sustituido por public/build/assets/campaigns-dashboard-AsPQb6SX.js.
- Integridad: app/, database/ y routes/ idénticos a la base; sin fórmulas, importes, universos, atribuciones, cierres, snapshots, sincronizaciones, migraciones ni configuración modificados. API/exportRows se comparan completos; CSV real mantiene Activa/Inactiva sin sufijo. Tests conservan comprobaciones de tablas económicas intactas. No se audita producción.
- Seguridad/rendimiento: escape HTML conservado y probado. Sin cambios de permisos, autenticación o CSP. Sin datos reales/secretos en fixtures/docs. Helper O(1) por fila; ninguna consulta, red o procesamiento dependiente de base de datos adicional.
- Pruebas: PHP Herd 8.4 -d max_execution_time=0 vendor/bin/pest --filter=CampaignDashboardTest --compact: 49/49 correctos, 512 aserciones, 39,073 s. node --test tests/js/campaign-presentation.test.mjs: 9/9 correctos. Pint --test del PHP modificado, node --check y git diff --check correctos. No se repite suite global ni Pint global al ser cambio focalizado; límites previos documentados en entradas anteriores.
- Build: npm run build correcto con Vite 8.3.4; aviso de deprecación module.register() de Node. Se incluye el bundle recién generado y su manifest, sin cambios de assets ajenos. Verificación automática del manifest: todos sus archivos existen, solo cambia la entrada de campañas respecto a la base, y el bundle contiene ambas etiquetas históricas. Ningún bundle obsoleto permanece referenciado para campañas.
- Despliegue manual: publicar bundle y manifest del mismo release conjuntamente/atómicamente; ejecutar el build habitual y comprobar la URL resultante, texto servido y caché del navegador. No desplegar solo fuentes ni solo manifest. Sin migraciones, .env, sincronizaciones o invalidación de caché económica. Rollback conjunto de código y assets del release anterior, sin operaciones de datos. No se ejecuta despliegue.
- Pendientes: revisión visual de escritorio/móvil en navegador; estado remoto vigente no consultado. Fallback histórico y etiqueta temprana API/CSV permanecen como estaban. La distinción histórica fiable se recupera; no se afirma actividad publicitaria actual. Sin cambios arquitectónicos: PROJECT_CONTEXT.md y DECISIONS.md no requieren actualización.


## Segunda revisión de presentación de campañas (2026-10-21)

- Inicio limpio en fix/campaign-status-empty-rows-cost-display, HEAD 681bfea30344ddb988702d87bf2c25dc572afa6e; segundo commit en la misma rama, sin merge, push ni despliegue.
- Problemas verificados: salesforce_origin no estaba contemplado por el helper y podía mostrar cero sin inversión verificable; eliminar puntos null de una sola polyline conectaba períodos separados; tooltip genérico no diferenciaba causas; opciones Activas/Inactivas podían sugerir vigencia remota.
- Corrección: costPresentation centraliza texto, motivo y valor visual; salesforce_campaign_without_spend => No aplica; salesforce_origin => Sin datos aunque el payload contenga cero. Cero confirmado exige inversión conocida y denominador disponible distinto de cero. Ninguna fórmula ni valor JSON se reescribe. Tooltips de tabla/gráfico distinguen inversión desconocida, divisor cero, denominador ausente y métrica no aplicable.
- Gráficos: tramos contiguos separados por null; no se dibujan costes sin evidencia ni ceros artificiales. Serie totalmente nula sin líneas/puntos; final null conserva ausencia; cero y negativos válidos permanecen. Render lineal, sin consultas ni llamadas remotas.
- Estado: etiqueta y opciones del selector indican explícitamente criterio histórico. Conserva valores active/inactive, lógica, universo y columna Estado no disponible. NO se implementa identificación real de estados remotos vigentes.
- Archivos: resources/js/reports/campaign-presentation.js; resources/js/reports/campaigns-dashboard.js; resources/views/reports/campaigns/index.blade.php; tests/js/campaign-presentation.test.mjs; docs/informe-campanas.md; docs/ai/CAMPAIGN_PRESENTATION_DIAGNOSTIC.md; docs/ai/HANDOFF.md.
- Base de datos/arquitectura: sin migraciones, configuración nueva, sincronizaciones, cierres ni datos históricos tocados. app/, database/ y routes/ idénticos a 681bfea. No cambian convenciones generales; PROJECT_CONTEXT.md y DECISIONS.md no requieren actualización.
- Seguridad: escape HTML conservado, autenticación/autorización/CSP intactas. Documentación y fixtures sin datos reales ni secretos.
- Pruebas ejecutadas: node --test tests/js/campaign-presentation.test.mjs => 9/9 correctos; PHP Herd 8.4 -d max_execution_time=0 vendor/bin/pest --filter=CampaignDashboardTest --compact => 47/47, 473 aserciones, 21,569 s; incluye las pruebas existentes de integridad de cierres/snapshots/atribución/exportación y fórmulas. No se modifica ningún test PHP.
- Verificaciones: node --check resources/js/reports/campaigns-dashboard.js y git diff --check correctos; git diff 681bfea --exit-code -- app database routes sin diferencias. npm run build final correcto; avisos deprecación module.register() y tiempo de plugins. Artefactos de QA restaurados/retirados para excluir cambios de compilación de otros informes.
- Alcance de validación: no se repite la suite completa ni Pint global en esta revisión solo frontend; sus limitaciones anteriores siguen documentadas en la entrada de 681bfea. No hay ESLint ni otro análisis estático JS configurado en package.json. Pruebas nuevas y existentes focalizadas pasan.
- Acciones manuales: compilar assets con npm run build durante el despliegue habitual; verificar visualmente tooltip y discontinuidad de series en escritorio/móvil. Rollback de este segundo commit y recompilación, sin operaciones de datos. No requiere variables, dependencias, migraciones ni invalidación de caché económica.
- Riesgos pendientes: no hay verificación de estado remoto vigente ni acceso a datos productivos de las dos campañas. La semántica histórica del filtro/API sigue vigente por aprobación. No se declara resuelto el estado real de campañas ni una auditoría productiva.


## Presentación conservadora de campañas y autenticación (2026-10-21)

- Base verificada tras git fetch origin: d459e9f68970e683b78bd552457089807cc9ab37. Árbol inicial limpio; rama fix/campaign-status-empty-rows-cost-display creada desde origin/main. Sin push, merge ni despliegue.
- Resumen: detalle oculta únicamente filas sin actividad cuantitativa; costes diferencian cero, ausencia, divisor cero y no aplicable; gráficos conservan null; login usa gradientes sin URL inexistente y sin autofocus automático.
- Decisión aprobada expresamente por el responsable: conservar filtros históricos. No existe fuente local independiente que garantice estado vigente para campañas sin métricas recientes. La UI muestra Estado no disponible y explica que el filtro conserva semántica histórica. MIN, fallback Salesforce, etiquetas legacy API/CSV y alertas permanecen intactos para no cambiar universos económicos. No se implementa un inventario de estados vigentes.
- Archivos: resources/js/reports/campaign-presentation.js; resources/js/reports/campaigns-dashboard.js; resources/css/app.css; resources/views/auth/informes-login.blade.php; resources/views/auth/informes-password-forgot.blade.php; resources/views/reports/campaigns/index.blade.php; tests/js/campaign-presentation.test.mjs; tests/Feature/CampaignDashboardTest.php; tests/Feature/ReportsAuthMiddlewareTest.php; docs/informe-campanas.md; docs/ai/CAMPAIGN_PRESENTATION_DIAGNOSTIC.md; docs/ai/HANDOFF.md.
- Base de datos: ninguna migración, escritura real, sincronización ni cambio de datos/atribución/cierres. app, database y routes idénticos a la base. Tests usan SQLite :memory:; crean únicamente fixtures sintéticos.
- Integridad: fixture cerrada inversión 125, interés 1, ventas 0 y coste por venta null; igualdad completa de cierres, snapshots, eventos, atribuciones y métricas antes/después de consultas. API y exportación conservan las mismas filas, incluida la vacía. Denominadores por tipo 2/3/4/5/5 y costes para gasto 120: 60/40/30/24/24. No equivale a una comparación de registros productivos, inaccesibles en esta tarea.
- Seguridad: escape HTML existente conservado y probado; autorización/CSRF/CSP/cabeceras sin cambios. Sin PII, credenciales ni tokens en documentación. Mensajes de extensiones externos salvo evidencia contraria.
- Rendimiento: predicado de actividad O(n) solo en render del detalle; ninguna consulta o llamada remota adicional. Sin invalidación de caché económica necesaria al no cambiar el dataset.
- Pruebas ejecutadas: CampaignDashboardTest inicial 45 tests/433 aserciones correctos; nuevas pruebas de integridad y fórmulas 2/40 correctas; ejecución conjunta CampaignDashboardTest|ReportsAuthMiddlewareTest|ReportUserPasswordResetTest 72/613 correcta (incluye cierre, permisos, login, credenciales incorrectas, recuperación y reset). node --test tests/js/campaign-presentation.test.mjs: 5/5 correctos. node --check y git diff --check correctos.
- Estilo: Pint --test de ambos PHP modificados correcto tras formato; Pint global falla por 61 archivos preexistentes fuera del diff. No se formatean archivos ajenos. Sin analizador estático adicional configurado en composer/package.
- Build final npm run build correcto, sin referencia a login-bg.jpg. Avisos de deprecación module.register() y tiempo de plugins del build. Artefactos generados restaurados/retirados después de verificar: se requiere compilar assets durante despliegue.
- Suite completa: php artisan test --compact terminó por FatalException de max_execution_time=120 en el proceso PHP, sin resumen válido de tests. Reejecución directa php -d max_execution_time=0 vendor/bin/pest --compact: 1.429 tests, 1.428 correctos, 13.085 aserciones, 694,884 s; un fallo en StockRecommendationCandidatePaginationTest::test_calcula_un_volumen_equivalente_a_produccion_sin_agotar_el_tiempo_de_peticion (43,0695531 s frente al límite <20 s). Archivo y servicios de stock sin cambios respecto a la base. No se cambia un módulo ajeno para hacer pasar el umbral. Repetición aislada php -d max_execution_time=0 vendor/bin/pest --filter=StockRecommendationCandidatePaginationTest --compact: 2/2 tests, 13 aserciones, 13,570 s, correctos. Compatible con sensibilidad a carga, causa no demostrada; la suite completa NO se declara completamente superada. Se inició una segunda ejecución por artisan y se canceló antes de terminar para evitar duplicar carga; no se cuenta como prueba superada.
- Acciones manuales: consultar las dos campañas mediante el procedimiento de solo lectura del diagnóstico; validar escritorio/móvil, teclado e iframe real, repetir sin extensiones. Sin migraciones, .env, nuevas dependencias, backfills ni caché económica que regenerar. Desplegar solo tras revisión con assets compilados; rollback de código y assets, sin rollback de datos. No se ejecuta despliegue.
- Riesgos pendientes: no se verifica estado remoto vigente ni datos productivos de las dos campañas; los filtros legacy y etiquetas API/CSV permanecen históricos por aprobación. QA HTTP/Node no verifica geometría ni foco real del navegador. Cifras productivas antes/después requieren acceso autorizado con idéntico corte; cualquier diferencia bloquea despliegue.
- Documentación de arquitectura/decisiones generales no cambia: corrección de presentación sin nueva convención o módulo de negocio. Diagnóstico completo y comandos en docs/ai/CAMPAIGN_PRESENTATION_DIAGNOSTIC.md.


## Hardening final de aprobadores por scope (2026-10-19)

- Base comprobada: feat/commission-approvers-by-scope, HEAD ec3cf5e132ea3f2a8cadd0f6482583706fac55ed, árbol limpio. No se cambia rama ni main. Commit independiente local; sin push, PR ni despliegue.
- Problemas confirmados: test de usuario inactivo sin comprobación de efectos; formulario sin aviso explícito del scope bloqueado ni error junto al selector; Administración aprobaba únicamente desde una acción excepcional sin resumen del candidato; una fila ausente/incoherente podía resolverse como legacy en la UI; resolución sin comprobar acceso al informe; lecturas repetidas de usuarios en edición y actor administrativo sin revalidación bajo bloqueo.
- Correcciones: comprobaciones económicas completas, resumen de aprobación también para Administración, una única acción por scope autorizado, preparación/reapertura conservadas en su tabla. Formulario con aviso persistente de bloqueo y errores por pestaña; solo acepta sustitutos activos, no borra la marca explícita. Guardado sin cambios no altera fecha ni auditoría. Configuración incompleta bloquea todo el guardado. Filas ausentes/incoherentes y roles sin acceso al informe reciben denegación.
- Seguridad: autorización central por scope y acceso al informe; POST valida scope, bloquea configuración y actor activo antes del cierre. Edición bloquea scopes primero, después todos los usuarios implicados ordenados por ID y revalida rol/actividad administrativa. Sin elevación de canManageEconomicClosures ni cambios de política en preparación/reapertura/ajustes.
- Concurrencia: edición y aprobación comparten orden configuración -> usuarios -> cierre; mantienen bloqueo de asignación durante la aprobación del snapshot. Tres intentos de la transacción completa ante deadlocks de motor (por ejemplo borrado de usuario con FK); rollback incluye auditoría. El servicio de cierre no cambia. Pruebas en SQLite en memoria no reproducen contención multiconexión de MySQL: no se afirma una prueba de carga/concurrencia real.
- Base de datos: ninguna migración nueva o modificada. Pruebas verifican seis filas iniciales, unicidad, FK de usuario inexistente, nullOnDelete conservando configured_at y rollback que solo elimina las dos tablas de la feature. Las migraciones solo se ejecutan mediante pruebas en SQLite :memory:.
- Rendimiento: resolución cacheada una vez por request y sin dashboards adicionales; test verifica una sola consulta de configuración tras múltiples comprobaciones. Edición carga usuarios bloqueados en una consulta compacta. Prueba con mock verifica que aprobar no invoca build del dashboard financiero.
- Integridad: pruebas comparan el estado completo de cierres, snapshots y eventos tras denegaciones e invalidaciones. Inactivos/eliminados redirigen a login; Administrador/Dirección reciben 403 para esos scopes. No cambian approved_by, approved_at ni snapshot_version y no aparecen eventos approved ni snapshots definitivos. Reasignación conserva exactamente todo el historial económico y verifica IDs anterior/nuevo/actor, scope y fecha del evento administrativo.
- Pruebas focalizadas ejecutadas mediante php artisan test --filter=...: CommissionScopeApproverTest 23/23, 223 aserciones; CommissionMonthClosureTest 16/16, 120; CommissionVisibilitySecurityTest 13/13, 101; ReportAccessManagementTest 9/9, 58. Total 61 tests y 502 aserciones correctos.
- Suite completa: php artisan test correcto: 1.426/1.426 tests, 13.037 aserciones, 295,531 segundos; SQLite en memoria.
- Pint: vendor/bin/pint --test global ejecutado y fallido por 61 archivos ajenos sin cambios respecto a ec3cf5e (incluye migraciones históricas, seeders y servicios externos a la feature). La comparación de la lista de fallos con git diff --name-only ec3cf5e confirma cero archivos propios con fallos. Pint --test de los seis PHP modificados pasa. No se formatean esos 61 archivos porque el alcance prohíbe cambios ajenos y modificar migraciones históricas.
- Build: npm run build correcto; avisos existentes de deprecación module.register() de Node y /images/login-bg.jpg sin resolver al compilar. Assets generados restaurados a HEAD y archivos nuevos del build retirados; no se incluyen cambios frontend compilados ajenos al hardening.
- git diff --check: correcto (revalidar al cerrar documentación).
- Configuración: no hay nuevas variables, dependencias, permisos sobre usuarios reales ni cambios de fórmulas/importes/universos/algoritmos/Salesforce/scheduler. No se migran bases reales ni se modifican datos históricos.

Archivos modificados:

- app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionClosureController.php
- app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php
- app/Http/Controllers/Reports/Settings/ReportAccessManagementController.php
- app/Models/CommercialCommissionApprover.php
- app/Support/ReportUserAccess.php
- resources/views/reports/commercial-commissions/index.blade.php
- resources/views/reports/commercial-commissions/partials/closure-approval.blade.php
- resources/views/reports/settings/access.blade.php
- tests/Feature/CommissionScopeApproverTest.php
- docs/informe-comisiones.md
- docs/ai/DECISIONS.md
- docs/ai/HANDOFF.md

Validación manual antes del despliegue (exclusivamente entorno local desechable con usuarios y economía sintéticos):

1. Confirmar las seis filas iniciales sin asignación; comprobar selección vacía y aprobación legacy por Administrador/Dirección sobre un mes terminado preparado.
2. Asignar Financieros a un usuario financiero activo; acceder con ese usuario, ver su candidato y aprobar; confirmar approved_by, approved_at y un único evento approved sin cambio del snapshot. Manipular POST a otro scope pendiente: 403, sin efectos.
3. Confirmar que el financiero no puede preparar/reabrir/ajustar ni gestionar fórmulas/usuarios/asignaciones o abrir detalles de otras pestañas. Asignar otro scope solo si su acceso por rol lo permite; no se amplían pestañas al asignarlo.
4. Verificar que Administración ve una única acción de aprobación para un scope legacy o asignado a sí misma y ninguna para uno asignado a otra persona; preparación y reapertura conservan sus reglas.
5. Desactivar y después eliminar un aprobador sintético: aviso de bloqueo en su selector; intentos con su sesión antigua redirigen a login y con Administración/Dirección son 403. Comprobar que cierre, fechas, eventos y snapshots siguen intactos.
6. Enviar un formulario con cambios en un scope válido y otro configurado vacío, inactivo o inexistente; comprobar error por pestaña y ausencia de cambios parciales/auditoría. Elegir un sustituto activo para recuperar el scope. Guardar sin cambios: sin nueva auditoría ni cambio de fecha.
7. Reasignar después de un cierre definitivo: comprobar trazabilidad administrativa e historial económico idéntico. En un MySQL local desechable, comprobar con dos conexiones que reasignación/aprobación serializan por fila de scope y que un deadlock no deja efectos parciales.

Riesgos residuales / revisión pendiente: Pint global sigue fallando por deuda de estilo preexistente (61 archivos); debe tratarse fuera de este commit conforme a la prohibición de cambios ajenos. No se valida contención real del motor productivo con SQLite ni se despliega nada. No hay migraciones adicionales ni acciones sobre datos reales necesarias para este hardening.


## Aprobadores de comisiones por scope (2026-10-19)

- Rama exclusiva: feat/commission-approvers-by-scope. Inicio limpio en d8cd17820523889fdcb84f87c57dd6cee3cb4b16. main local en 3154bd033671b4ad3bc5e5e06f93b39f51331c29 es antecesor de la base; no se modifica main ni se incorpora otro desarrollo.
- Resumen: configuración administrativa de seis aprobadores independientes por ID de ReportUser, validación de usuario activo, autorización server-side por scope y resumen de aprobación sobre el candidato preparado.
- Decisiones: persistencia separada, configured_at como marca de asignación explícita irreversible desde la UI, fallback legacy exclusivamente antes de primera asignación y bloqueo al desaparecer/desactivarse el usuario. Una asignación explícita prevalece sobre Administrador/Dirección. Resolver central con caché por request. Auditoría siguiendo patrón de eventos con contexto y actor.
- Base de datos: migración aditiva 2026_10_19_120000_create_commercial_commission_approvers.php. Crea commercial_commission_approvers (unicidad por scope, FK nullable con nullOnDelete, seis filas inicialmente legacy) y commercial_commission_approver_events (actor FK, IDs anterior/nuevo/actor en contexto JSON, fecha). No modifica tablas de cierres ni snapshots existentes.
- Seguridad: POST valida el scope antes de autorizarlo, bloquea fila de asignación y actor activo durante aprobación, CSRF intacto. Edición solo administrativa y transaccional, con revalidación bajo bloqueo. No usa correo/nombre para autorizar. El resumen compartido filtra scopes antes de consultar snapshots; Financiero solo conserva pestaña Financieros y auditor mantiene su proyección sin detalles. No concede permisos adicionales de preparación, reapertura, ajustes, fórmulas, usuarios ni penalizaciones. Las reglas de acceso al informe por rol siguen vigentes.
- Rendimiento: configuración cargada una vez por request con usuarios precargados; no se construyen dashboards para decidir permisos ni aprobar. No hay consultas de autorización por fila del dashboard.
- Integridad económica: no se cambian fórmulas, universos, importes, Salesforce, snapshots definitivos, approved_by histórico ni eventos existentes. Aprobar utiliza el snapshot candidato y registra actor real en approved_by y evento approved.
- Validación focalizada: 49 tests y 364 aserciones correctas con Pest (CommissionMonthClosureTest, CommissionVisibilitySecurityTest, ReportAccessManagementTest y CommissionScopeApproverTest). Pint --test correcto. git diff --check correcto. Build npm run build correcto; avisos de deprecación Node e imagen /images/login-bg.jpg preexistente sin resolver al compilar. Assets generados restaurados para evitar churn ajeno a esta feature.
- Suite completa: 1.414 tests correctos, 12.899 aserciones; duración 337,698 segundos (Pest --compact, SQLite en memoria).
- Acciones manuales: tras revisar y autorizar un despliegue, ejecutar php artisan migrate antes de servir este código. En Administración → Permisos por informe seleccionar los usuarios activos existentes por cada scope. No requiere variables de entorno, backfills ni creación automática de usuarios. No se ha desplegado ni migrado producción.
- Riesgos/pendientes: comprobar operativamente que el usuario deseado existe y está activo; si no existe o se desactiva, Administración debe resolver su configuración. El rollback de la migración elimina únicamente las dos tablas nuevas y su historial de asignación, por lo que debe preservarse dicho historial si se requiere rollback.

Archivos modificados:

- app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionClosureController.php
- app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php
- app/Http/Controllers/Reports/Settings/ReportAccessManagementController.php
- app/Services/Reports/CommercialCommissions/CommercialCommissionClosureService.php
- app/Support/ReportUserAccess.php
- resources/views/reports/commercial-commissions/index.blade.php
- resources/views/reports/commercial-commissions/audit-summary.blade.php
- resources/views/reports/settings/access.blade.php
- routes/web.php
- tests/Feature/CommissionMonthClosureTest.php
- docs/informe-comisiones.md
- docs/ai/HANDOFF.md
- docs/ai/PROJECT_CONTEXT.md
- docs/ai/DECISIONS.md

Archivos creados:

- app/Models/CommercialCommissionApprover.php
- database/migrations/2026_10_19_120000_create_commercial_commission_approvers.php
- resources/views/reports/commercial-commissions/partials/closure-approval.blade.php
- tests/Feature/CommissionScopeApproverTest.php

Comandos de validación (PHP 8.4 de Herd; Pest directo evita depender del PATH):

- php vendor/bin/pest --filter='CommissionMonthClosureTest|CommissionVisibilitySecurityTest|ReportAccessManagementTest|CommissionScopeApproverTest' --compact
- php vendor/bin/pest --compact
- php vendor/bin/pint --test [nueve archivos PHP de esta feature]
- npm run build
- npm run build -- --outDir storage/app/commission-scope-build (revalidación final correcta sin cambios en assets versionados)
- git diff --check


## Alineación de pruebas Executive con Interest (2026-10-14)

- No cambia runtime: `ExecutiveDailyDatasetService` ya inyectaba
  `SalesforceInterestDashboardDatasetService`. La métrica técnica `leads`
  continúa contando únicamente Interests activos por `functional_created_at`,
  bajo el último F2 canónico `salesforce_interests/salesforce` completed y
  estable; no consulta ni exige F5.
- `ExecutiveSummaryPageTest` reemplaza el fixture funcional Lead y el run
  `leads_dashboard` por `SalesforceInterest` y el F2 canónico. Una regresión
  prueba que un Interest del día produce `leads.current=1` y que insertar
  después un Lead legacy equivalente no altera el valor. Los fixtures base de
  Executive diario dejan de crear snapshots F5 accesorios y se denominan según
  la fuente Interest real; únicamente el test que invoca además el dashboard
  operativo crea explícitamente el F5 que ese contrato sí exige.
- Se mantienen sin cambios `metric_key=leads`, la etiqueta visible «Leads»,
  reglas, thresholds, baseline, D-7/D-14/D-21/D-28/D-364, MTD, rutas, UI, API,
  scheduler y autorización.
- Seguridad y rendimiento: no se añaden queries runtime, Salesforce, PII ni IDs
  al HTML. Las regresiones existentes siguen comprobando que la salida no expone
  emails, teléfonos, nombres sensibles, Salesforce IDs o IDs de sync runs.
- Cambios limitados a dos tests y documentación técnica; sin migraciones,
  configuración, dependencias ni acciones manuales.
- Validación: `ExecutiveSummaryPageTest` 4/50; `ExecutiveDailyDatasetTest`
  26/116; `ExecutiveSummaryServiceTest` 7/34;
  `SalesforceInterestDashboardDatasetTest` 16/80; suite Executive completa
  101/516. Pint sobre ambos PHP modificados y `git diff --check` correctos.

## ROT-5 — SEO Salesforce → Interests (2026-10-09)

### Hardening de igualdad literal e índice (2026-10-13)

- El predicado SQL `medium = 'Orgánico'` se conserva para reducir candidatos,
  pero el conteo exige además una comparación PHP estricta con el literal
  `Orgánico`. No se normaliza, recorta, cambia case ni elimina tildes; UTM,
  source y channel siguen fuera de la decisión. Así la igualdad funcional no
  depende de la collation `utf8mb4_unicode_ci` de MySQL.
- La migración correctiva
  `2026_10_13_090000_add_rot5_projection_index_to_salesforce_interests` añade
  únicamente `sf_interests_rot5_medium_date_id_idx` sobre `is_deleted`,
  `medium`, `functional_created_at`, `id`, en ese orden. Igualdades preceden al
  rango temporal y `id` mantiene la cobertura de la paginación estable. El
  rollback retira solo este índice y conserva los índices FOUNDATION.
- Seguridad y rendimiento: el cambio continúa siendo local, sin Salesforce,
  HTTP, PII, payloads ni concatenación SQL; procesa por cursor/chunks y no
  altera datos. La validación SQLite certifica esquema, orden y reversibilidad,
  pero no sustituye el plan del optimizador MySQL/MariaDB.
- Archivos del correctivo: servicio de proyección, nueva migración de índice,
  pruebas de sync/esquema y documentación `HANDOFF`/`SEO_ANALYTICS`; no cambian
  configuración, credenciales, scheduler, reglas, tablas de métricas ni datos.
- Validación: tests estrictos y de migración 26/71; focal ROT-5 74/697; SEO
  152/1.279; Foundation Interest 128/730; Campañas 89/737; Reservas/Ventas
  104/1.252; Llamadas 11/73; dashboard Leads 24/78; Monthly Commercial 15/61;
  Executive 100/509; suite completa 1.312/9.381. Composer validate/audit, Pint
  sobre PHP modificado, Vite, `migrate --pretend` y `git diff --check` pasan.
  El test de esquema ejecuta `down()`/`up()` reales exclusivamente sobre SQLite
  de tests y comprueba que los índices FOUNDATION permanecen.
- Acción manual posterior al merge: aplicar la migración en el entorno
  autorizado y ejecutar en shadow un `EXPLAIN` de la consulta ROT-5 equivalente
  para comprobar el uso efectivo del índice. Ese resultado no se presume ni se
  ha ejecutado durante este correctivo.

- Rama `feat/rot-5-seo-to-interests`, creada desde `main`
  `0d0bcb6577a687023de3e07e8447386eb694f58e` (merge ROT-4, PR #74). El lote
  rota exclusivamente la fuente Salesforce del informe SEO; no cambia Search
  Console, GA4, salud técnica ni consumidores ajenos.
- `seo:sync-salesforce-organic` conserva nombre, opción `--days=1..480`, lock y
  horario 05:30 por compatibilidad, pero ya no llama Salesforce. Proyecta desde
  `salesforce_interests` únicamente registros activos con
  `medium = 'Orgánico'`, usando `functional_created_at` y límites
  Europe/Madrid→UTC. UTM, source, channel y Lead no son fallbacks.
- La nueva tabla `seo_salesforce_organic_interest_daily_metrics` conserva un
  conteo por día, timezone, ID/cutoff F2 y fecha de extracción. El run propio es
  `seo_salesforce_organic_interests/local_database`; el último F2 por ID debe
  estar completed y con cutoff, y se revalida tras leer, antes de persistir y
  antes de completar. La publicación es transaccional e incluye ceros dentro
  de la cobertura efectiva.
- La métrica vigente es `salesforce_organic_interests`, con identidad
  `salesforce-organic-interests`, label «Interés orgánico (Salesforce)» y campo
  `interest_count`. Dashboard, snapshot, evaluación, señales y correo ejecutivo
  filtran el registry activo. Los aliases `salesforce_leads`/`leads` se mantienen
  solo en el payload descriptivo para compatibilidad.
- La tabla `seo_salesforce_organic_daily_metrics`, la identidad
  `salesforce_organic_leads`, sus snapshots/evaluaciones y `seo_rules_v1`
  permanecen intactos como histórico. La migración crea vN+1 copiando las seis
  reglas y todos sus umbrales, y cambia únicamente la regla Salesforce a la
  identidad Interest. El rollback solo reactiva el predecesor si no existe una
  versión posterior.
- Diagnóstico y readiness de esta fuente pasan a comprobar exclusivamente F2 y
  la proyección locales. No requieren credenciales Salesforce, no ejecutan
  describe y no realizan red. Los errores son sanitizados y no incluyen IDs,
  payloads, PII ni secretos.
- Rendimiento: cursor por PK en chunks de 1.000, agregación acotada de hasta 480
  días y un upsert transaccional; no se carga F2 completo, no hay N+1 ni una
  consulta por día. El índice ROT-5 específico acompaña lifecycle, literal de
  medium, rango de fecha funcional y cursor PK.
- Archivos principales: nuevo modelo y servicio de proyección, dos migraciones
  ROT-5, command/registry/dataset/snapshot/evaluación/readiness/diagnóstico SEO,
  vista, scheduler, pruebas focales y documentación contractual/operativa. Se
  eliminan el sync Lead SEO y su resolver describe, ya sin consumidores.
- Seguridad: ejecución 100 % local y read-only sobre F2; sin acceso Salesforce,
  shadow o producción, sin backfill real y sin migraciones persistentes durante
  la implementación. Search Console/GA4 conservan sus integraciones existentes.
- Validación: focal ROT-5/analítica/dashboard/diagnóstico/scheduler 64 tests y
  679 aserciones; suite SEO completa 142/1.261; Foundation Interest 128/730;
  Campañas 89/737; Reservas/Ventas 104/1.252; Llamadas 11/73; dashboard Leads
  24/78; Monthly Commercial 15/61; Executive 100/509; suite completa
  1.302/9.363. Composer validate y audit correctos sin advisories; Pint sobre
  todos los PHP modificados, Vite, `migrate --pretend` y
  `git diff --check` correctos. El Pint global conserva deuda de estilo previa
  en archivos no modificados, que no se corrigió fuera del alcance.
- Acciones manuales: aplicar las migraciones en el entorno autorizado, verificar
  un F2 completed con cutoff y ejecutar primero la proyección (ampliando
  `--days` si se requiere histórico) antes de construir snapshots/evaluaciones.
  Certificar en shadow antes de cualquier despliegue productivo. ROT-5 permanece
  `en_revision` hasta ese proceso.

## ROT-4 — Campañas → Interests (2026-10-09)

### Correctivo del diagnóstico de exclusiones en dry-run (2026-10-13)

- Causa raíz: el builder incrementaba únicamente
  `excluded_by_reason[reason].count`, mientras el comando asumía que cada motivo
  incluía también `sample_ids`; una exclusión válida completaba la simulación,
  pero el render CLI terminaba con `Undefined array key "sample_ids"`.
- El productor expone ahora un contrato estable `{count, sample_ids}` por motivo
  y recoge durante el recorrido existente un máximo de 20 Salesforce Interest
  IDs. El conteo no se trunca y se mantienen sin cambios
  `excluded_campaign_tasador`, `excluded_campaign_ren2click` y
  `excluded_campaign_hrrenting`; `null_empty_none` continúa fuera del universo
  funcional.
- La CLI conserva una defensa ante diagnósticos incompletos: una clave o muestra
  ausente se representa vacía y no derriba un dry-run ya completado. No cambia
  ninguna regla de campaña, matching u Opportunity.
- Seguridad y rendimiento: no hay consultas adicionales ni PII; la muestra se
  construye en memoria con coste O(1) por candidato y tamaño máximo constante.
  El dry-run sigue sin inserts, updates, upserts, deletes o invalidación de
  caché sobre las tablas funcionales.
- Archivos modificados: builder, comando CLI, `CampaignCommandsTest`, contrato
  operativo de Campañas y este handoff. No hay cambios de esquema,
  configuración, dependencias, scheduler ni consumers.
- Validación: `CampaignCommandsTest` 21/115; batería ROT-4 completa 88/731;
  suite PHP completa 1.314/9.398. Pint sobre los tres PHP modificados y
  `git diff --check` correctos. La regresión ejecuta el comando Artisan real con
  una exclusión y confirma exit 0, motivo/muestra,
  `source_type_salesforce_origin=0`, tablas sin cambios y versión de caché
  intacta.

### Hardening de revisión sénior

- El universo funcional vuelve a exigir evidencia explícita de campaña en
  `utm_campaign`, `utm_id` o `utm_content`. `source`, `original_source`,
  `medium` y `channel` continúan auditables, pero Google Maps, Chatbot,
  Exposición, Web y otras procedencias sin esa evidencia no materializan una
  campaña ni una pseudo-campaña `salesforce_origin`.
- Se retiró el UNIQUE histórico de `campaign_attributions.opportunity_id` y se
  sustituyó por un índice no único. Así una fila Lead legacy preservada para
  rollback puede coexistir con la fila Interest ROT-4 de la misma Opportunity;
  el claiming funcional filtra `interest_id IS NOT NULL` y mantiene una única
  asignación dentro del universo Interest. El rollback elimina primero filas
  ROT-4 y restaura el UNIQUE legacy.
- El `--dry-run` no escribe ni borra en `campaign_attributions`,
  `campaign_lead_attributions` o `campaign_unresolved_attributions`, incluso
  cuando simula crear o resolver una ambigüedad. Tampoco invalida caché.
- `opportunity_relationship_status` conserva la evidencia CRM obtenida del
  resolver y `opportunity_attribution_method` registra separadamente
  `both_match`/first touch. Los estados `contradiction` e `inverse_shared`
  quedan auditables y no reciben ganador Account; los estados no conflictivos
  pueden usar first touch sin perder su status original.
- El orden diario queda Opportunity 07:10, snapshot directo 07:35, F2/F5
  horario de las 08:05, builder Campañas 08:30 y refresh 09:00. No se añade
  otro sync F2 y el sync Lead de Campañas sigue fuera del scheduler.

- Rama `feat/rot-4-campaigns-to-interests`, creada desde `main`
  `bbb435ae3536e3d4f0d139b6b57caa48a370d07e` (merge ROT-3, PR #73).
  `/informes/campanas`, su builder y auditorías rotan a Interests activos del
  último F2 estable; no leen Lead, Account/Contact para completar el Interest ni
  usan PII.
- Nueva migración aditiva para `campaign_attributions` y
  `campaign_lead_attributions`: `lead_id` pasa a nullable y se añaden columnas
  explícitas de identidad, fecha funcional, status, tipo, adquisición, owner,
  lifecycle, F2 y relación Opportunity. Las filas ROT-4 dejan las columnas Lead
  a `NULL`; los nombres de tabla y aliases `leads_*` permanecen por
  compatibilidad.
- El builder procesa `salesforce_interests` por cursor PK y límites
  Europe/Madrid→UTC. Fija/revalida run y cutoff F2 y el contexto directo/inverso
  Opportunity↔Interest antes de publicar; un cambio concurrente revierte la
  transacción. La caché incorpora IDs, status, cutoffs, disponibilidad y razón,
  incluido el cambio sobre una misma fila `running → completed`.
- Solo `both_match` autoriza relación CRM exacta. El first touch por Account
  sigue separado, compara IDs Account, conserva precedencia/ambigüedad y tiene
  menor confianza; no emplea PII ni afirma relación bidireccional. Status, tipo,
  fuente/UTM, procedencia, owner y lifecycle proceden únicamente del Interest.
- Se mantienen Google Ads, Meta Ads y resultados Opportunity. La antigua
  inferencia Meta desde campos Lead no se replica sin evidencia Interest y las
  procedencias genéricas sin campaña explícita no entran en el universo. UI y
  CSV usan terminología Interest; las auditorías no exponen PII.
- `salesforce:sync-campaign-leads`, `CampaignLeadSyncService` y
  `campaign_salesforce_leads` quedan aislados como infraestructura legacy y se
  retira únicamente su entrada programada. El orden diario queda Opportunity
  07:10, snapshot directo 07:35, F2/F5 horario 08:05, atribución Campañas
  08:30 y refresh 09:00, conservando Google/Meta y la cadencia F2/F5 existente.
- Seguridad: no hay consultas/escrituras Salesforce nuevas, payloads, secretos,
  Lead fallback ni cambios de autorización. Rendimiento: cursor/chunks, lookups
  bulk, sin N+1 y sin funciones sobre IDs Salesforce indexados.
- Validación local del hardening: suite Campañas 86 tests/714 aserciones;
  regresiones Interest/F4/ROT-3/Executive 331/2.439; suite completa
  1.287/9.314. Composer validate correcto; Composer audit conserva
  dos advisories previos de `league/commonmark` (uno medium y uno high), ajenos
  al lote y sin cambios de lock. Pint, Vite, `migrate --pretend` y
  `git diff --check` correctos.
- Acción manual futura: aplicar la migración, disponer de F2 completo/estable y
  snapshot directo coherente, reconstruir el período y certificar en shadow
  antes de habilitar ROT-4. No se ejecutó backfill, migración persistente,
  despliegue, Salesforce, shadow ni producción durante esta implementación.

## Correctivo final ROT-3 — caché y lookup indexable (2026-10-09)

- La identidad de caché del dashboard incorpora el contexto completo y estable
  de atribución: IDs, status y cutoffs direct/F2, disponibilidad, razón de
  degradación y cutoff Opportunity requerido. Una transición sobre la misma
  fila `running → completed` genera una clave distinta y no reutiliza el
  payload degradado.
- El lookup inverso vuelve a usar directamente el índice existente sobre
  `salesforce_interests.inverse_opportunity_salesforce_id`; no aplica funciones
  SQL a la columna. Los valores no canónicos no se normalizan mediante scans o
  heurísticas en runtime.
- Cuando la atribución no está disponible, la resolución devuelve `unresolved`
  en memoria y no consulta detalles directos ni Interests. Con contexto válido
  conserva exactamente dos consultas bulk por chunk. Sin migraciones, índices,
  Salesforce, Lead fallback ni cambios funcionales de precedencia.
- Validación: focal de atribución 10 tests/37 aserciones; Reservas/Ventas
  104/1.252; Foundation 4A/4B, Campañas, Executive y Commercial Performance
  210/1.985; suite completa 1.284/9.278. Pint focal y `git diff --check`
  correctos. Archivos modificados: servicio de atribución, dataset del
  dashboard, regresiones focales y este HANDOFF. No hay acciones manuales ni
  cambios de base de datos para aplicar.

## ROT-3 — Reservas/Ventas → Interests (2026-10-09)

- Rama `feat/rot-3-reservations-sales-to-interests`, base exacta de `main`
  `dd6d3e1a68d3cfbf9118f178e8781adda67221fb`. Opportunity conserva universo,
  fechas, stages, reservas, ventas, caídas, vehículo, margen, deduplicación,
  responsable y geografía.
- La atribución ROT-3 es efímera y local: fija el último snapshot directo 4B y
  el F2 actual, carga por lote direct evidence e Interests inversos y solo usa
  `Interest.source` en `both_match`. Estados unilaterales, contradicción,
  multiplicidad, referencia inválida y ausencia nunca eligen un Interest.
- La precedencia es Portal Opportunity concluyente, Interest `both_match`,
  Fuente de origen Opportunity, Exposición, Web y Sin clasificar. El dashboard
  no usa `portal_resolved` ni `portal_resolution_lead_id` como autoridad ROT-3.
  El productor legacy y sus columnas permanecen intactos por Campañas hasta
  ROT-4.
- Snapshot directo missing/stale/failed/running degrada de forma segura: el
  informe sigue disponible sin atribución Interest y publica metadata de
  calidad. Direct/F2 se revalidan antes de devolver/cachear para impedir mezcla
  de snapshots.
- Rendimiento comercial consulta `SalesforceInterest` activo, fecha
  `functional_created_at` con límites Madrid→UTC, tipo normalizado compatible y
  owner actual `owner_salesforce_id/owner_name`. No consulta SalesforceLead ni
  inventa histórico: la semántica es `current_interest_owner_at_last_sync`.
  `leads` y ratios `lead_*` sobreviven solo como aliases técnicos; UI y auditoría
  muestran Interest e `interest_id`, sin PII.
- Cache base sube a v5 e incluye ID/cutoff F2. El snapshot directo se programa
  diariamente a las 07:35 Europe/Madrid, después del sync Opportunity 07:10,
  con `withoutOverlapping` y motivo auditable. No se modifican F2/F5.
- No hay migraciones, APIs, escrituras Salesforce ni cambios de Campañas,
  Comisiones, Stock, ROT-1 o ROT-2. Queda pendiente despliegue/certificación; no
  ejecutar bootstrap, reproceso ni sincronizaciones reales desde desarrollo.
- Validación local final: focal ROT-3/Rendimiento comercial 83 tests y 1.048
  aserciones; Reservas/Ventas 99/1.235; Foundations y regresiones transversales
  270/2.006; suite completa 1.279/9.261. Pint focal y `git diff --check`
  correctos; Vite compila correctamente. El `pint --test` global sigue
  señalando deuda histórica en archivos ajenos al lote, que no se reformateó.
- Archivos funcionales ROT-3: nuevo
  `OpportunityInterestAttributionService`; dataset/auditoría/controlador de
  Reservas/Ventas; rendimiento comercial; scheduler; UI y tests asociados.
  Documentación actualizada en ROADMAP, HANDOFF, PROJECT_CONTEXT, DECISIONS e
  `informe-reservas-ventas.md`. No hay cambios de base de datos ni variables de
  entorno. Acción manual futura: desplegar y certificar antes de cerrar ROT-3.

## ROT-2 — rotación de atribución de Llamadas a Interest (2026-10-08)

- Correctivo de revisión sobre `f7c70a65518a639b9052454bd4d4a12b3da9d899`:
  `exact_interest` exige igualdad limpia entre WhatId e Interest ID; una
  incoherencia queda `interest_mismatch` y nunca usa la fuente suministrada.
  El histórico compara la huella Interest previa/nueva y solo declara
  `interest_dependency_changed` cuando esa evidencia cambió y participó en la
  clasificación. Con Task estable, otros cambios se registran neutralmente
  como `local_classification_changed`; Task modificada conserva
  `salesforce_source_modified`. No hay queries, schema ni PII adicionales.
- Correctivo final sobre `dca6e91db82b80ad9a349dd0ce5914718dffbe8e`:
  `preserved_historical` continúa auditable pero deja de demostrar causalidad.
  Solo `exact_interest` junto con `interest_source_used=true` habilita
  `interest_dependency_changed`; un cambio local sobre una clasificación
  meramente preservada queda `local_classification_changed`.
- Hardening de causalidad sobre `a140725689009d50ec2980e3293a19fbc8856069`:
  incluso con huella Interest modificada y participación exacta, provenance
  Interest exige que cambie directamente `portal_resolved` o `call_origin`.
  Overflow, su motivo y la duración ajustada son efectos derivados con otras
  causas posibles y no demuestran causalidad por sí solos; cambios de
  equipo/delegación/zona permanecen locales.
- Rama `feat/rot-2-calls-to-interests`, creada desde `main`
  `dc8e7d59d7e5bdc6ce065a4ce873fb2364493eb1` (merge ROT-1, PR #71).
- Task sigue siendo el hecho y conserva universo, fecha, CallObject, equipos,
  duraciones, ABANDONED, filtros y scopes. La relación CRM única pasa a ser
  `Task.WhatId → salesforce_interests.salesforce_id` exacta; WhoId permanece
  como evidencia bruta y nunca atribuye.
- Se sustituye `CallLeadPortalResolver` por `CallInterestPortalResolver`. El
  sync deja de consultar `FROM Lead` y el reproceso deja de usar
  `SalesforceLead`; ambos cargan en lote solo ID, source y lifecycle de los
  Interests referenciados. No se consulta Salesforce Interest ni FOUNDATION-5.
- `Portales__c` null/directo y reconocido mantienen prioridad. Solo un valor
  Task no clasificable usa `Interest.source`. Interest eliminado es evidencia
  válida. La ausencia local no infiere otra relación y una clasificación previa
  solo puede conservarse con provenance `historical_preserved` explícita.
- Auditoría JSON/CSV añade WhatId, match exacto, ID/lifecycle/source Interest y
  provenance sin PII ni payload. El histórico se crea por diferencias en la
  clasificación funcional, incluida una modificación Interest-derived con Task
  estable, y no se duplica en reejecuciones idénticas.
- No hay migraciones, cambios de scheduler, frontend, rutas, informes ajenos ni
  ejecución real contra Salesforce. La versión de reglas es `2026-10-08.1`.
- Validación local final: focal resolver/sync/reproceso 24 pruebas y 138
  aserciones; batería completa de Llamadas 102/782; Foundations Interest
  relacionadas 147/874; suite completa 1.273 pruebas y 9.233 aserciones. Pint
  y `git diff --check` correctos. Vite no aplica porque no cambió frontend; no
  hay migración ni configuración manual.

## ROT-1 — rotación Leads → Interests (2026-10-08)

- Correctivo final de revisión: Task usa `ActivityDate` como día civil
  `Europe/Madrid`; `CreatedDate` solo desempata Tasks del mismo día y nunca se
  combina con la fecha para fabricar otro instante. Task sin `ActivityDate`
  cuenta en el total pero no acredita recencia. Event conserva
  `StartDateTime` como instante funcional.
- Monthly Commercial convierte el instante de ejecución a `Europe/Madrid`
  antes de derivar calendario y `fecha_analisis`; su precheck transforma los
  límites Madrid a UTC antes de consultar `functional_created_at`. Se cubrieron
  medianoche Madrid con día UTC anterior y cambio DST sin offsets fijos.
- `docs/reglas-negocio-leads.md` se reescribió como contrato ROT-1 vigente. La
  semántica Lead queda aislada como referencia para Campañas/consumidores no
  rotados y no se presenta como fuente de `/informes/leads`.
- Correctivo de revisión sénior sobre `620ad16f8a5a0a85e6e782f40bc5f7c2bcc14f06`:
  los límites funcionales se interpretan en `Europe/Madrid` y se convierten a
  UTC antes de consultar `functional_created_at`; los cutoffs se publican en
  ISO-8601 con offset. Se cubren explícitamente los bordes de día y mes.
- La métrica ejecutiva técnica `leads` cuenta Interests activos directamente
  sobre el F2 estable y no consulta ni exige F5. El dashboard operativo y sus
  auditorías sí conservan la exigencia F2/F5 alineada. Ambos caminos revalidan
  su fuente antes de publicar el resultado.
- KPI audit expone exclusivamente evidencia Interest y actividad directa, sin
  PII ni columnas Lead/Campañas. Conciliación incluye activos y eliminados
  dentro del scope autorizado, indica `included_in_active_dataset` y motivos de
  exclusión. Los CSV consumen cursores/chunks y no materializan toda la
  exportación en memoria.
- Antes de habilitar el consumo productivo del scheduler incremental
  `salesforce:sync-interest-reporting` se requiere un bootstrap F2 completo y
  un snapshot F5 alineado con ese mismo run/cutoff. Este correctivo no ejecutó
  bootstrap, Salesforce, shadow ni producción.
- Rama `feat/rot-1-leads-to-interests`, base
  `8a9d476b19d216167c5ebc82f99947393700ac5e`.
- `SalesforceInterestDashboardDatasetService` es un dataset funcional separado.
  El dataset Lead conserva su semántica para Campañas. Solo `/informes/leads`,
  Monthly Commercial y la métrica ejecutiva técnica `leads` se rewirean.
- El período usa `functional_created_at`; solo incluye Interests activos. Estado,
  tipo, fuente, medio, canal, procedencia y owner salen del Interest, sin
  fallback Lead/Account/Contact ni PII.
- La actividad se carga en bulk desde F5 `completed` ligado al mismo run/cutoff
  F2 vigente. Solo cuenta `resolved` no eliminada. Task usa `ActivityDate` con
  `CreatedDate` como desempate y Event usa `StartDateTime`. Si las fuentes se
  desalinean o cambian durante el render, el dataset falla de forma segura.
- La auditoría es Interest-centric y elimina nombre de persona, teléfono, móvil
  y email. Ruta, permiso `leads` y claves KPI legacy se conservan; `portal` es
  únicamente alias técnico de `source`.
- `salesforce:sync-interest-reporting` serializa con lock F2 incremental → F5 y
  valida el run/cutoff. Se programa cada hora al minuto 5, `Europe/Madrid`, con
  monitor operacional y `withoutOverlapping`. El scheduler legacy permanece.
- No hay migraciones ni rotación de Campañas, Llamadas o Reservas/Ventas. El
  filtro legacy Exposición se retiró de la UI porque Interest no ofrece una
  dimensión canónica equivalente; no se inventa un fallback desde `source`.
  No se accedió a Salesforce real, shadow o producción.
- Validación local final: focal Task/Monthly/Executive 46 pruebas/207
  aserciones; bloque ampliado ROT-1, Monthly, Executive, Dashboard, Campañas y
  Foundations 147/1.024; suite completa 1.261/9.169. Pint y
  `git diff --check` correctos. Vite no aplica porque este correctivo no modifica
  frontend. No hay migración ni configuración de entorno nueva.

## SF-INTEREST-FOUNDATION-5 — evidencia directa Task/Event–Interest (2026-10-07)

- Rama cerrada `feat/sf-interest-foundation-5-activities`, creada desde `main`
  `4eb62475184b29234024c94c8084174be8020ca5`. PR #69 fusionado mediante
  `543955975a2ca43c3b6e07b71400f437e6e3321f`; FOUNDATION-5 está desplegada y
  certificada operacionalmente en shadow. Producción permanece intacta.
- Se incorporan runs auditables y detalle materializado propios para
  `Task.What → Interes__c` y `Event.What → Interes__c`. La fuente no modifica ni
  sustituye `salesforce_activities`, `salesforce_calls` o cualquier consumidor
  legacy; no existe scheduler ni endpoint nuevo.
- El servicio usa exactamente dos consultas iniciales queryAll paginadas, una
  para Task y otra para Event, con cutoff UTC fijo y
  `What.Type = 'Interes__c'`. No usa `TYPEOF`, prefijos hardcodeados ni un
  fan-out por los IDs locales. Cada página deduplica sus `WhatId`, valida IDs y
  los resuelve contra `salesforce_interests` mediante `whereIn` en lotes de 500.
- Estados auditables: `resolved`, `interest_not_in_source`,
  `invalid_activity_id` e `invalid_interest_reference`. Una referencia directa
  devuelta por Salesforce pero ausente del F2 queda observable como
  `interest_not_in_source`, con `interest_is_deleted=null`; no se busca un
  Interest alternativo.
- Task conserva por separado `ActivityDate` y `CreatedDate`; Event conserva
  `StartDateTime` y `CreatedDate`. Ambos guardan lifecycle, LastModifiedDate y
  SystemModstamp técnicos. `WhoId` es evidencia técnica nullable y nunca una
  condición para procesar la relación directa.
- El run conserva ID/cutoff del F2 canónico y vuelve a comprobar antes de
  publicar que continúa siendo el último run completed. Cualquier F2 posterior
  running, failed o completed hace fallar de forma segura el snapshot sin
  sustituir el último completed.
- Persistencia bulk en chunks de 200, cleanup por PK en chunks de 1.000,
  transacciones cortas, lock de seis horas y errores sanitizados. No se guardan
  Subject, Description, nombres, PII, payloads ni credenciales; no existen
  escrituras Salesforce.
- Comando manual:
  `salesforce:sync-interest-activities --reason="..."`. Las métricas distinguen
  volumen fuente, páginas Task/Event, filas examinadas/materializadas,
  lifecycle y cada causa de referencia no resuelta sin persistir listas de IDs.
- Validación local del correctivo: focal FOUNDATION-5 `15/108`; bloque
  FOUNDATION-1/2/3/3A/4A/4B/5 más regresiones Activities/Calls `137/850`; suite
  completa `1.243/9.082`, todas verdes. Pint y `git diff --check` correctos. La
  migración no cambió y `migrate --pretend` confirmó nuevamente SQL aditiva; no
  se aplicó persistentemente durante esa validación local previa al merge.
- Despliegue shadow verificado: migración
  `2026_10_07_090000_create_salesforce_interest_activity_foundation_tables` en
  batch 69 con estado `Ran`; existen `salesforce_interest_activity_runs` y
  `salesforce_interest_activities`.
- Fuente definitiva: F2 run 2693 completed, cutoff
  `2026-10-07T14:23:10+00:00` y 96.778 Interests locales. El incremental previo
  cubrió `2026-10-07T10:06:26+00:00` →
  `2026-10-07T14:23:10+00:00`: 759 registros, 276 insertados, 468 actualizados,
  15 sin cambios, 0 eliminados, 0 reactivados y 0 errores.
- Certificación FOUNDATION-5 run 2: fuente F2 run 2693/cutoff
  `2026-10-07T14:23:10+00:00`, cutoff F5
  `2026-10-07T14:26:51+00:00`, 96.778 Interests fuente, 2 queryAll iniciales,
  3 páginas Task y 1 Event. Examinó 4.621 Tasks y 393 Events, materializó 5.014
  filas en 26 chunks y resolvió 5.012 relaciones; las 5.014 actividades estaban
  activas y no hubo eliminadas.
- Resultado de calidad: 2 unresolved, ambos `interest_not_in_source`; 0 IDs de
  actividad inválidos, 0 referencias Interest inválidas, 0 errores y 0 errores
  de cleanup. Duración observada: `3.825 s`.
- Los dos `interest_not_in_source` fueron comprobados directamente y read-only
  en Salesforce: los Interests y sus Tasks nacieron a las 14:24:00Z y
  14:24:06Z, después del cutoff F2 14:23:10Z y antes del cutoff F5 14:26:51Z.
  Son drift temporal esperado entre snapshots secuenciales, no referencias
  huérfanas ni errores de integridad. No se documentan sus IDs Salesforce. La
  primera ejecución, separada unas cuatro horas de F2 run 2692, había observado
  286 casos; actualizar F2 los redujo a estos 2 casos temporalmente explicados.
- Retención certificada: permanecen 2 runs históricos y solo 5.014 detalles,
  todos del run 2 vigente. El detalle superseded del primer snapshot se eliminó
  y la metadata histórica se conservó.
- La certificación Salesforce fue exclusivamente read-only. No existe scheduler
  ni consumidor funcional; no se modificaron informes, tablas legacy o
  producción.
- ROT-1 es el siguiente lote funcional previsto. FOUNDATION-5 solo prepara la
  evidencia inequívoca y no rota todavía dashboards ni KPIs. ROT-1 no se inicia
  en este cierre.

## Cierre SF-INTEREST-FOUNDATION-4B (2026-10-07)

- PR #68 fusionado en `main` mediante
  `4eb62475184b29234024c94c8084174be8020ca5`; FOUNDATION-4B queda cerrada y
  certificada en shadow.
- Fuente Interest/F4A: F2 run 2692, cutoff `2026-10-07T10:11:26Z`, 96.502
  Interests y 2.564 referencias inversas únicas y activas, sin review.
- Fuente directa 4B: cutoff `2026-10-07T10:27:24Z`, 2.561 referencias, 2.560
  activas y 1 eliminada.
- Resultado reconciliado: `both_match=2558`, `direct_only=3`,
  `inverse_only=6`, `contradiction=0`, `inverse_shared=0`, `unresolved=0`,
  `invalid_references=0`, `lifecycle_mismatches=0`, `requires_review=9`,
  `errors=0` y `cleanup_errors=0`. Los casos unilaterales no se interpretan como
  errores de integridad demostrados. No se añadió scheduler ni consumidor de
  informes.

## SF-INTEREST-FOUNDATION-4B — evidencia directa y reconciliación bidireccional (2026-10-06)

- Base verificada: `main` en `1813c9bd43a1d46ab8c086fd517aafdb96364217`;
  rama `feat/sf-interest-foundation-4b-opportunity-origin`. El describe
  productivo confirmó `Opportunity.HRM_Interes_Origen__c` como reference a
  `Interes__c` y legible por la integración, por lo que queda superado el
  bloqueo documental anterior.
- La auditoría read-only del 2026-10-06 observó aproximadamente 2.489 relaciones
  directas activas, al menos una eliminada, 2.459 pares coherentes en ambos
  sentidos, 30 solo directos, 6 solo inversos y cero contradicciones. Son cifras
  de certificación de un sistema vivo, no constantes ni cardinalidad contractual.
- Se crean runs y detalles propios para el snapshot directo. El servicio
  `SalesforceOpportunityInterestDirectSyncService` usa queryAll paginado y un
  cutoff UTC fijo; selecciona solo Id, `HRM_Interes_Origen__c`, IsDeleted,
  LastModifiedDate y SystemModstamp. Persiste IDs, validez de referencia y
  lifecycle, sin payload, PII ni datos comerciales.
- `SalesforceOpportunityInterestReconciliationService` procesa por chunks la
  unión de Opportunities del snapshot directo y del último snapshot 4A. Una
  fila por Opportunity conserva el Interest directo, la lista de Interests
  inversos, multiplicidad, lifecycle y `requires_review`. Estados:
  `both_match`, `direct_only`, `inverse_only`, `contradiction`,
  `inverse_shared` y `unresolved`.
- Los runs de reconciliación registran ID/cutoff directo e ID, run F2 y cutoff
  Interest de 4A. Antes de publicar se revalidan ambas fuentes. Cutoffs distintos
  permanecen visibles; no se finge un instante común ni se resuelve una
  contradicción mediante heurísticas.
- Correctivo sénior: antes de consultar `salesforce_interests` se exige que el
  último `ReportSyncRun` canónico sea el mismo F2 completed —ID y cutoff— usado
  por 4A, y se repite la comprobación justo antes de publicar. Un F2 posterior,
  incluso running o failed, impide combinar lifecycle mutable con evidencia 4A
  anterior y deja el run 4B failed sin sustituir el último completed.
- El detalle conserva separadamente `direct_opportunity_is_deleted`,
  `inverse_opportunity_is_deleted` e `inverse_opportunity_presence_status`. Una
  diferencia de lifecycle entre cutoffs se cuantifica en
  `lifecycle_mismatches` y requiere revisión, pero no transforma `both_match` en
  `contradiction` ni establece precedencia directa/inversa.
- Correctivo final: `requires_review` propaga tanto cualquier señal diagnóstica
  ya materializada por las filas F4A como los presence inversos
  `salesforce_missing`, `invalid_reference` y `present_unresolved`. La calidad
  de evidencia no modifica `relationship_status`: un par de IDs coincidente
  continúa `both_match` aunque su presence requiera revisión. El cálculo usa la
  colección inversa ya cargada y no añade queries.
- Se admiten varias Opportunities por Interest y varias referencias inversas
  por Opportunity. No existe constraint 1:1 basada en la fotografía observada.
  Salesforce ID canónico es la única identidad.
- Publicación y retención siguen el patrón probado: solo completed es válido,
  failed no sustituye el último completed, metadata histórica permanece y el
  detalle superseded se elimina por PK en chunks de 1.000 y transacciones
  breves. Un fallo de cleanup posterior no degrada el snapshot publicado.
- Comandos manuales: `salesforce:sync-opportunity-interest-direct --reason=...`
  y `salesforce:reconcile-opportunity-interests --reason=...`. Ambos exigen
  motivo, lock de seis horas y métricas JSON. No existe scheduler ni consumidor
  funcional.
- Seguridad: cero escrituras Salesforce, cero cambios en
  `salesforce_opportunities`, FOUNDATION-4A o informes; errores sanitizados y
  ausencia de credenciales, raw payload y PII. No se ejecutaron migraciones
  persistentes ni accesos Salesforce/producción durante la implementación.
- Validación inicial local: focales 4B `14/110`; FOUNDATION-1/2/3/3A/4A/4B
  `111/652`; suite completa `1.223/8.936`, todas verdes. El correctivo sénior
  amplía focales F4B a `18/138`, el bloque FOUNDATION-1/2/3/3A/4A/4B a
  `115/680` y la suite completa a `1.227/8.964`, todas verdes. Pint focal y
  `git diff --check` correctos. `migrate --pretend` revisado: las dos migraciones
  4B generan únicamente tablas, índices y FK aditivos; el entorno local mostró
  además una migración AUTH previa todavía pendiente, ajena a este cambio. No se
  aplicó ninguna migración persistente.
- Validación del correctivo final de propagación review: focales F4B `19/148`,
  FOUNDATION-1/2/3/3A/4A/4B `116/690` y suite completa `1.228/8.974`, todas
  verdes. No se modificó el esquema ni fue necesario repetir
  `migrate --pretend`.

## EXE-3 — Resumen Ejecutivo global (2026-10-02)

- Rama de trabajo: `feat/exe-3-executive-summary`, creada desde `main`
  `206e0c7b7c55e44e1e37935d59a37aaab44067ff` tras el merge del PR #66.
- EXE-2 queda cerrado documentalmente: PR #66 fusionado con head
  `f5413d594f53ddf09af9f5bfc6e52b964dead41e`, merge
  `206e0c7b7c55e44e1e37935d59a37aaab44067ff`, rama
  `feat/exe-2-executive-daily-data` cerrada.
- Se añade `App\Services\Analytics\Executive\ExecutiveSummaryService` como
  compositor EXE-3. `build()` ejecuta EXE-2 una sola vez por request y
  `compose()` permite probar payloads controlados. El controller no contiene
  thresholds, fórmulas, sorting complejo, queries directas ni lógica de alertas.
- El compositor evalúa cada `engine_input` de EXE-2 con
  `ExecutiveMetricRulesEngine`, conserva MTD y D-364 como contexto, traduce
  status/direction/health a presentación y ordena alertas exclusivamente cuando
  `business_alert=true`.
- Orden de alertas V1: severidad `Crítico > Desviación > Atención > Correcto`;
  a igual severidad, `Desfavorable` precede a `Favorable`; después se usa
  `absolute_difference`; último desempate determinista por `metric_key`. No se
  inventa impacto económico.
- `/informes` deja de ser placeholder y renderiza `reports.summary.index` con
  `x-reports.app-shell`, `x-reports.ui.page-header`, `x-reports.ui.status`,
  `report-ui-kpi-strip`, paneles y empty-state compartidos. No se crea ruta,
  endpoint JSON, JS, scheduler, correo ni migración.
- Acceso: se mantiene `reports.auth` y `ReportUserAccess::canViewReport(...,
  'summary')`. V1 sigue limitado a Administrador y Dirección; los roles
  operacionales continúan redirigiendo a su primer módulo permitido.
- Seguridad: la vista muestra agregados y textos de presentación. No expone PII,
  Salesforce IDs, IDs de `ReportSyncRun`, raw payloads, `error_message` ni
  reason codes técnicos `exe_v1_*`.
- Causas y acciones: EXE-3 no infiere causalidad ni prescribe acciones. Si no
  existe `confirmed_cause`, la alerta muestra revisión requerida sin fabricar
  causa. `recommended_action_key` permanece sin catálogo en V1.
- Pruebas focales iniciales: `ExecutiveSummaryServiceTest` correcto, 4 pruebas /
  18 aserciones; `ExecutiveSummaryPageTest` correcto, 3 pruebas / 43
  aserciones. La validación final completa se registra en la entrega de la
  rama.

## EXE-2 — Datos ejecutivos diarios (2026-10-01)

- Rama de trabajo: `feat/exe-2-executive-daily-data`, creada desde `main`
  `99fc0ee3973919cdfaa57389872b6cd89f480352` tras el merge del PR #65.
- Se añade `App\Services\Analytics\Executive\ExecutiveDailyDatasetService` como
  punto único de entrada del dataset ejecutivo V1 global para `leads`,
  `reservas` y `ventas`. No crea rutas, UI, correo, scheduler, snapshots
  persistentes ni migraciones.
- Cutoff: último día natural cerrado en `Europe/Madrid`, calculado en servidor
  con `CarbonImmutable`. Para una ejecución el 2026-10-01 evalúa 2026-09-30; el
  2027-01-01 evalúa 2026-12-31.
- Referencias: para el día D publica D, D-7, D-14, D-21, D-28 y D-364 opcional.
  D-364 se conserva como referencia complementaria y no forma parte del baseline
  de EXE-1.
- MTD: contexto acumulado `[primer día del mes de D 00:00, D+1 00:00)` en
  `Europe/Madrid`. MTD no sustituye `current` ni las referencias semanales.
- Desde ROT-1, la métrica técnica `leads` reutiliza el universo canónico de
  `SalesforceInterestDashboardDatasetService`. `executiveLeadTotal()` cuenta
  Interests activos por `functional_created_at`, exige el F2 exacto estable y no
  consulta F5 ni ejecuta el pipeline de insights/IA del dashboard. El nombre de
  la clave y su etiqueta visible siguen siendo compatibles con EXE-1/EXE-3.
- Reservas y Ventas reutilizan `ReservationsSalesDashboardDatasetService` vía
  `executiveProduction()`, que usa el agregado canónico. Reservas procede de
  `reservas_totales` por `reservation_date`; Ventas procede de
  `production_sales` por `cv_signed_date`, con deduplicación y exclusiones
  existentes.
- Cobertura/frescura: un sample solo publica valor numérico cuando existe
  evidencia de cutoff de fuente `>= endExclusive` y no hay incidencia de calidad
  real. En Reservas/Ventas se separa cobertura base histórica de frescura
  incremental: la cobertura base exige un `ReportSyncRun`
  `salesforce_opportunities` `completed`, con modo `period` o `all_history`, que
  cubra el rango funcional. Un run `modified` nunca sustituye esa cobertura
  base; solo puede aportar frescura incremental. Los runs `period`/`all_history`
  aportan frescura únicamente para los rangos que cubren. `updated_at` local
  queda solo como metadata diagnóstica. Sin cobertura base queda `parcial`; con
  cobertura base y cutoff/frescura insuficiente queda `desactualizado`; con run
  operativo no completado o incidencia real queda `incidencia`. No se inventan
  umbrales por horas.
- La salud agregada y `day_complete` del `engine_input` se calculan solo con
  `current` y las referencias obligatorias D-7/D-14/D-21/D-28. D-364 y MTD
  conservan cobertura individual, pero no degradan la evaluación diaria.
- Ausencia y cero quedan separados: `0` es válido si la fuente está cubierta y
  el universo canónico contiene cero hechos; `null` representa ausencia de
  cobertura, desactualización o incidencia.
- La salida incluye `cutoff`, `mtd_period`, `metrics.*.current`,
  `references.d7/d14/d21/d28/d364`, `mtd`, `data_health`, `day_complete`,
  `data_incident`, `coverage`, `source_cutoff` y `engine_input` listo para
  `ExecutiveMetricRulesEngine::evaluate()` con configuración tomada de
  `ExecutiveMetricRulesEngine::defaultMetricConfigs()`. EXE-2 no duplica
  thresholds.
- Seguridad: el dataset solo devuelve agregados y metadata técnica; las pruebas
  comprueban que no aparecen emails, teléfonos, nombres sensibles ni IDs
  Salesforce. No consulta Salesforce, no usa HTTP externo, no usa IA, no envía
  correo y no lee filesystem como fuente de negocio.
- Rendimiento: el dataset consulta un conjunto fijo de muestras (D, cuatro
  referencias semanales, D-364 y MTD) mediante los servicios canónicos locales.
  La metadata de `ReportSyncRun` para `salesforce_opportunities` se resuelve
  con consultas acotadas `first()`/`LIMIT 1` y caché interna por rango, sin
  cargar el histórico completo de sincronizaciones. El máximo actual es 14
  consultas de metadata por build de EXE-2 para Reservas/Ventas: cobertura base
  y frescura sobre los 7 rangos fijos. No hay N+1 por registro ni carga de
  tablas completas añadida por EXE-2.
- Pruebas focales iniciales: `php artisan test --filter=ExecutiveDailyDatasetTest`
  correcto, 26 pruebas / 114 aserciones. La validación final completa se registra
  en la entrega de la rama.
- EXE-1 queda cerrado documentalmente: PR #65 fusionado en
  `99fc0ee3973919cdfaa57389872b6cd89f480352`, CI verde, rama
  `feat/exe-1-executive-engine` cerrada. El motor disponible es
  `ExecutiveMetricRulesEngine` con versión `executive_metric_rules_v1`.
- COMM-CLOSE-SCHEDULE queda registrado únicamente como tarea futura pendiente.
  EXE-2 no implementa comando, scheduler ni snapshots de comisiones.

## EXE-1 — Motor Ejecutivo V1 (2026-09-30)

- Rama de trabajo: `feat/exe-1-executive-engine`, creada desde `main`
  `fb88b47551c05669c8c33ee16fc101067c6b08ba`.
- Se añade `App\Services\Analytics\Executive\ExecutiveMetricRulesEngine` como
  motor determinista, puro y agnóstico de módulo para evaluar una métrica
  ejecutiva ya preparada. No tiene IO, Eloquent, queries, HTTP, Salesforce,
  Cache, filesystem, Mail, IA, UI ni dependencia de fecha actual.
- Contrato de entrada: `metric_key`, `current`, referencias `d7`, `d14`, `d21`,
  `d28`, `d364` opcional, `config.minimum_baseline`,
  `config.absolute_gates`, `data_health`, `day_complete` y bandera opcional de
  incidencia. La configuración aprobada inicial para `leads`, `reservas` y
  `ventas` vive en helpers del motor para EXE-2, pero el algoritmo opera sobre
  la configuración recibida.
- Contrato de salida: `rule_version`, `evaluable`, `baseline`, referencias
  usadas, `d364_reference`, variación porcentual con signo, magnitud porcentual,
  diferencia absoluta, `status`, `direction`, `data_health`, `reason_codes`,
  `business_alert`, y campos nulos para causa confirmada, posible causa a
  revisar y acción recomendada. EXE-1 no inventa causalidad ni recomendaciones.
- Versión de reglas: `executive_metric_rules_v1`.
- Reason codes V1: `exe_v1_normal_evaluation`,
  `exe_v1_missing_weekly_reference:<d7|d14|d21|d28>`,
  `exe_v1_insufficient_baseline`, `exe_v1_incomplete_day`,
  `exe_v1_data_incident`, `exe_v1_zero_current`,
  `exe_v1_negative_value` y `exe_v1_missing_current`.
- Decisión funcional fijada: `actual > baseline` es `favorable`, `actual ==
  baseline` es `estable`, `actual < baseline` es `desfavorable`; no existe
  tolerancia de estabilidad ni dirección `revisar`.
- La matriz unitaria cubre igualdad/subida/bajada, `actual=0`, baseline mínimo
  exacto e insuficiente, límites 15/25/40 y superior a 40, degradación por
  puertas absolutas, ausencia individual y múltiple de referencias, D-364
  ausente/presente sin impacto, salud parcial/desactualizada/incidencia, día
  incompleto, ceros reales y negativos no evaluables.
- No hubo migraciones, rutas, controllers, Blade, scheduler, correo ejecutivo,
  datasets EXE-2/EXE-3, llamadas Salesforce ni cambios de runtime de módulos.
- Seguridad: el motor no necesita ni acepta PII por contrato funcional; no
  registra payloads; `no_evaluable` e incidencias no generan alertas de negocio.
- Rendimiento: evaluación O(1), solo arrays escalares pequeños y sin caché.
- Validación focal: `php artisan test --filter=ExecutiveMetricRulesEngineTest`
  correcto, 40 pruebas / 110 aserciones.
- Cierre real: PR #65 fusionado, CI verde, merge
  `99fc0ee3973919cdfaa57389872b6cd89f480352` y rama
  `feat/exe-1-executive-engine` cerrada. EXE-2 se aborda en lote posterior
  separado y EXE-3 sigue pendiente.

## AUTH-PASSWORD-RESET — Cierre operacional (2026-09-30)

- AUTH-PASSWORD-RESET queda `cerrada`: PR #63 fusionado en
  `fb14def6952606cb45c05b9f2d95cfe5e7494552`, CI verde, despliegue producción
  completado y validación operacional completada el 2026-09-30.
- Producción usa `QUEUE_CONNECTION=database` y un worker dedicado
  `laravel-informes-queue-worker`.
- Worker observado: container `laravel-informes-queue-worker`, image
  `app-informes-app`, network `app-informes_informes-network`, bind mount
  `/srv/production/laravel/app-informes -> /var/www`, queue `default`, restart
  `unless-stopped`.
- La validación real confirmó dispatch asíncrono, consumo del Job
  `SendReportUserPasswordResetLink`, tabla `jobs` sin acumulación, `failed_jobs`
  sin fallos durante la prueba, creación del token, nueva solicitud consumiendo
  el token anterior, SMTP aceptado y recepción final tras resolver una
  incidencia externa de Dinahosting/Dinaserver.
- Deuda de infraestructura: las labels históricas de `laravel-informes-app`
  apuntan a `/srv/production/laravel/app-informes/docker-compose.production.yml`
  y `/srv/production/laravel/app-informes/.env.docker`, pero esos ficheros no
  estaban presentes durante la validación operacional. Queda tarea independiente
  para recuperar IaC reproducible del stack de Informes; EXE-1 no reconstruye ni
  versiona Compose.

## AUTH-PASSWORD-RESET — Recuperación segura de contraseña (2026-09-30)

- Implementado el flujo completo para usuarios reales `ReportUser`: enlace desde
  login, formulario de solicitud, Job de envío de correo, formulario de reset,
  actualización de password y vuelta al login. No se toca `App\Models\User`, el
  guard estándar ni la lógica de dashboards/Salesforce.
- Arquitectura: solución dedicada de dominio Informes con
  `report_user_password_reset_tokens`. Se descartó usar el broker `users`
  porque apunta al modelo estándar y no al login manual de `ReportUser`.
- Archivos principales modificados/creados: rutas públicas en `routes/web.php`;
  controlador `ReportUserPasswordResetController`; servicio
  `ReportUserPasswordResetService`; modelo `ReportUserPasswordResetToken`;
  mailable `ReportUserPasswordResetMail`; vistas Blade de solicitud/reset y
  correo; migración `2026_09_30_090000_create_report_user_password_reset_tokens_table`;
  `ReportUser`, login/middleware, CSS del login, `.env.example`; pruebas
  `ReportUserPasswordResetTest`; documentación `ROADMAP`, `PROJECT_CONTEXT`,
  `DECISIONS` y este handoff.
- Base de datos: migración aditiva que añade `report_users.password_changed_at`
  nullable y crea `report_user_password_reset_tokens` con FK, `token_hash`
  único, `email_hash`, `expires_at`, `consumed_at` e índices de consumo/expiración.
- Seguridad: respuesta pública genérica para evitar enumeración; el request HTTP
  no conecta con SMTP y encola siempre el mismo Job para emails válidos no
  limitados; el Job implementa `ShouldBeEncrypted` para proteger el email en el
  payload persistido de cola; solo usuarios activos reciben email; tokens de 64
  caracteres aleatorios; persistencia solo por hash; expiración configurable de
  60 minutos; single use; nueva solicitud invalida anteriores; CSRF en POST;
  validación `min:12|max:255|confirmed`; rate limit por IP + email/token
  hasheados; no hay contraseñas temporales ni tokens en logs.
- Sesiones y remember: el reset actualiza `password_changed_at`; sesiones
  anteriores quedan rechazadas por middleware en la siguiente petición. Las
  cookies remember previas quedan criptográficamente inválidas porque el HMAC
  existente incluye el hash nuevo de la contraseña. No se borra físicamente toda
  la tabla de sesiones para evitar depender del driver/encriptación.
- Concurrencia: `createTokenFor()` bloquea únicamente la fila del `ReportUser`
  con `lockForUpdate()` antes de consumir tokens previos y crear el nuevo token,
  de modo que solicitudes concurrentes del mismo usuario quedan serializadas sin
  lock global ni bloqueo entre usuarios distintos.
- Rendimiento: el endpoint público responde sin esperar a SMTP; búsqueda por
  email usa el índice unique existente dentro del Job; validación de token usa
  `token_hash` único; no hay scans globales ni schedulers nuevos.
- Configuración: nuevas variables opcionales
  `REPORT_PASSWORD_RESET_EXPIRE_MINUTES`,
  `REPORT_PASSWORD_RESET_REQUEST_MAX_ATTEMPTS`,
  `REPORT_PASSWORD_RESET_REQUEST_DECAY_SECONDS`,
  `REPORT_PASSWORD_RESET_MAX_ATTEMPTS` y
  `REPORT_PASSWORD_RESET_DECAY_SECONDS`. Se reutilizan `APP_URL` y `MAIL_*`.
- Pruebas ejecutadas y resultado inicial del lote:
  `php artisan test --filter=ReportUserPasswordResetTest` correcto, 11 pruebas /
  70 aserciones; `php artisan test` correcto, 1.098 pruebas / 8.314 aserciones.
- Pint: el `--test` global sigue fallando por infracciones preexistentes en
  archivos ajenos al diff. La validación aplicable sobre todos los PHP
  modificados/creados en este lote pasó con
  `php .\vendor\bin\pint --test ...` y resultado correcto.
- Build frontend: `npm run build` correcto. Vite conserva los avisos no
  bloqueantes ya conocidos de `/images/login-bg.jpg` resuelto en runtime y
  deprecación Node `module.register()`.
- Acciones manuales necesarias: desplegar código, ejecutar migraciones en la base
  objetivo, limpiar config/cache si aplica y verificar `APP_URL`, `MAIL_*`,
  trusted proxies y `SESSION_SECURE_COOKIE` en staging/producción.
- Riesgos pendientes: no se ha introducido revocación física centralizada de
  todas las sesiones persistidas; la invalidación es efectiva al siguiente
  request mediante comparación de `password_changed_at`.
- Corrección sénior posterior: se eliminó del diff el cambio de rendimiento en
  Stock introducido durante el lote inicial; AUTH no modifica Stock.
- Corrección sénior de pre-PR: el envío pasa a `SendReportUserPasswordResetLink`,
  Job Laravel cifrado con `ShouldBeEncrypted` y `ShouldQueue`. El endpoint de
  solicitud ya no consulta usuarios ni abre SMTP; para cualquier email válido no
  bloqueado por rate limit solo encola el Job y devuelve el mensaje genérico.
  El Job busca por email exacto, exige `ReportUser` activo, genera el token y
  envía el correo. Si el usuario no existe, está inactivo, se desactivó o cambió
  de email antes de ejecutar el Job, termina sin enviar.
- Una incidencia SMTP ocurre fuera del request HTTP ya respondido y queda bajo
  el comportamiento estándar de retries/failures de Laravel Queue; no revela
  existencia de cuenta en la respuesta original.
- `createTokenFor()` bloquea la fila del usuario con `lockForUpdate()` dentro
  de la transacción antes de consumir tokens previos y crear el nuevo. Esto
  serializa solicitudes concurrentes del mismo `ReportUser` sin lock global.
- Validación de la corrección: `php artisan test --filter=ReportUserPasswordResetTest`
  correcto, 16 pruebas / 89 aserciones; `php artisan test --filter=StockRecommendationCandidatePaginationTest`
  correcto, 2 pruebas / 13 aserciones; `php artisan test` correcto, 1.103
  pruebas / 8.333 aserciones; `npm run build` correcto con los avisos no
  bloqueantes conocidos; `git diff --check` correcto. Pint focal sobre PHP
  modificado correcto. Pint global sigue fallando por infracciones preexistentes
  en archivos ajenos al diff.

## SF-INTEREST-FOUNDATION-4A — dependencias Opportunity read-only (2026-09-30)

- La primera versión 4A quedó aplicada y certificada en MySQL local y shadow:
  dos runs completed reprodujeron 65 Interests, 45 sin inversa, 20 referencias
  distintas, 20 `inverse_unique`, cero shared/errores y retención correcta. Las
  20 referencias se clasificaron `not_local` al no existir en la réplica legacy.
- La auditoría posterior contra SandboxRefreshed consultó por queryAll los 20
  IDs: todos eran REST canónicos de Opportunity, todos existían activos y no
  hubo deleted ni missing. Como control, una Opportunity de la réplica shadow
  no existía en ese Salesforce. La causa exacta no se presume; sí queda probado
  que ambas fuentes no sirven como evidencia autoritativa entre sí.
- Se añaden `salesforce_interest_opportunity_dependency_runs` y
  `salesforce_interest_opportunity_dependencies`. Sus semillas distinct
  proceden solo de `inverse_opportunity_salesforce_id`; procesa hasta 100 IDs
  REST canónicos por queryAll y conserva únicamente ID, estado, lifecycle,
  LastModifiedDate y SystemModstamp. Invalid no sale a Salesforce. No se copia
  PII, datos comerciales ni payloads, y nunca se modifica
  `salesforce_opportunities`.
- El pipeline manual queda FOUNDATION-2 → dependency Opportunity → 4A. Tanto el
  dependency run como 4A exigen el mismo ID/cutoff F2 completed y current, sin
  pending ni huecos de cobertura. Un cambio concurrente invalida la publicación.
- Estados dependency finales: `active`, `deleted`, `missing`, `invalid`;
  `pending` solo durante construcción. En 4A se proyectan como
  `present_active`, `present_deleted`, `salesforce_missing` e
  `invalid_reference`. El detalle registra
  `interest_opportunity_dependency_snapshot` como evidence source.
- El servicio `SalesforceInterestOpportunityReconciliationService` procesa
  Interests por PK en chunks de 200 y multiplicidades por lote. Presence y
  lifecycle proceden exclusivamente del dependency snapshot; la metadata
  legacy nullable queda solo para preservar el histórico de runs 1 y 2 y ya no
  bloquea ni clasifica nuevas ejecuciones.
- La identidad Opportunity se normaliza con `TRIM` de extremo a extremo: seed
  dependency, cobertura, recuento distinct, agrupación de multiplicidad y
  materialización. Variantes equivalentes con whitespace producen una única
  dependencia y una única Opportunity distinta, y comparten el mismo
  `inverse_reference_count`, sin modificar físicamente las fuentes.
- Relación y presencia permanecen separadas. Relación: `no_inverse`,
  `inverse_unique`, `inverse_shared`. Presencia: `not_applicable`,
  `present_active`, `present_deleted`, `salesforce_missing`,
  `invalid_reference` y `present_unresolved` para los runs dependency-backed.
  `requires_review` sigue siendo diagnóstico para shared, missing, invalid,
  inconsistencia y un Interest activo con Opportunity deleted.
- El comando manual `salesforce:sync-interest-opportunity-dependencies
  --reason=...` exige motivo auditable, usa lock de seis horas y emite métricas
  agregadas. El reconciliador 4A conserva su comando manual independiente.
- La retención protege el completed vigente; durante fallo protege además el
  parcial failed actual. El detalle superseded se elimina por PK en chunks de
  1.000 y transacciones breves. Un error de cleanup posterior no degrada el
  completed y solo incrementa `cleanup_errors`.
- En esta fase 4A FOUNDATION-4B quedó temporalmente bloqueada porque aquel
  usuario técnico no veía un lookup Opportunity → `Interes__c`. No se añadió un
  campo supuesto ni se tocó el sincronizador legacy. El bloqueo se resolvió
  posteriormente mediante describe productivo de `HRM_Interes_Origen__c`; el
  cierre y certificación 4B vigentes constan al inicio de este documento.
- No existe scheduler ni consumidor funcional. Las nuevas migraciones y el
  pipeline dependency-backed permanecen pendientes de revisión/aplicación
  runtime; producción continúa intacta.
- Validación local: 4A focal, 20 pruebas/112 aserciones; dependency Opportunity
  + 4A, 30/185; FOUNDATION-1/2/3/3A/4A y regresiones Opportunity/Stock,
  172/1.094; suite completa final, 1.117/8.429. El único fallo observado en una
  ejecución previa fue el umbral temporal ajeno de
  `StockRecommendationCandidatePaginationTest` (41,58 s frente a 20 s): pasó
  aislado (2/13) y la repetición completa quedó verde. Pint y
  `git diff --check HEAD` correctos.
  `migrate --pretend` generó únicamente las tablas dependency, sus índices/FK,
  el enlace nullable dependency run→4A, evidence source y la conversión nullable
  de metadata legacy para preservar los runs históricos; no se aplicó ninguna
  migración persistente.
- Certificación final shadow: dependency runs 1 y 2, ambos ligados al F2 run
  2688 y cutoff 2026-09-29T11:28:13+00:00, resolvieron 20 referencias como
  active, con 0 deleted, missing, invalid, errors y cleanup_errors. La retención
  dejó únicamente las 20 dependencias del run 2.
- Reconciliación final: runs 3 y 4 dependency-backed, ambos completed. El run 4
  quedó ligado al dependency run 2 y materializó 65 filas: 20 inverse_unique /
  present_active y 45 no_inverse / not_applicable, con 0 requires_review,
  errors y cleanup_errors. Solo permanecen los 65 detalles del run 4; la
  metadata histórica de los runs 1-4 se conserva.

## SF-INTEREST-FOUNDATION-3 — métrica `lead_merged` (2026-09-29)

- Se corrigió exclusivamente la agregación de `lead_merged` para las
  resoluciones dependency-only materializadas desde FOUNDATION-3A: cada fila con
  `immediate_master_lead_id` demostrado suma una vez, igual que la rama legacy.
- No cambian relaciones, estados master, lifecycle, evidencia ni matriz de
  conflictos. El cálculo permanece O(1) durante el procesamiento, sin queries o
  scans adicionales y sin doble conteo cuando el origin también existe en
  `salesforce_leads`.
- La revalidación final en shadow quedó certificada sobre el commit
  `636d0640c9c8dae7480bc3c7d95bfc046f7b0fea`: `lead_merged=5904`,
  `master_direct=5387`, `master_chain=517`, `exact=4`, `conflicts=1` y cero
  errores. La identidad `5387 + 517 = 5904` confirma la métrica corregida.
- Validación local: FOUNDATION-3, 25 pruebas/132 aserciones; FOUNDATION-3A +
  FOUNDATION-3, 40/215; FOUNDATION-1/2/3/3A, 67/356; suite completa,
  1.087/8.244. Pint y `git diff --check HEAD` correctos.

## SF-INTEREST-FOUNDATION-3A — dependencias Lead read-only (2026-09-29)

- Se añadieron `salesforce_interest_lead_dependency_runs` y
  `salesforce_interest_lead_dependencies` como snapshot separado. Las semillas
  proceden exclusivamente de `salesforce_interests.migration_origin_lead_id`;
  nunca se inserta ni modifica `salesforce_leads`.
- El comando manual `salesforce:sync-interest-lead-dependencies --reason=...`
  exige motivo, lock de seis horas y solo publica métricas agregadas. No existe
  scheduler.
- El servicio exige que el run más reciente de FOUNDATION-2 sea `completed` y
  tenga cutoff. Persiste su ID/cutoff, siembra origins mediante `INSERT … SELECT`
  y vuelve a validar la misma fuente antes de publicar. Un run F2 nuevo,
  running o failed impide producir un snapshot 3A válido.
- La cola persistente procesa hasta 100 pending por iteración y admite únicamente
  IDs REST canónicos de exactamente 18 caracteres alfanuméricos. Un ID de 15
  caracteres queda `invalid` y no se consulta ni se convierte. Se usa solo
  queryAll con `Id`,
  `IsDeleted`, `MasterRecordId`, `LastModifiedDate` y `SystemModstamp`. Invalid no
  sale a Salesforce; masters descubiertos vuelven a la cola sin duplicarse.
- Estados: pending transitorio, active, deleted, missing observable e invalid.
  No se almacenan Name, email, teléfono, dirección, Owner ni raw payload.
- Solo `completed` es snapshot válido. Los detalles superseded se borran por PK
  en chunks de 1.000 y transacciones cortas; un cleanup posterior fallido no
  degrada el nuevo completed y se conserva metadata histórica de runs. Un
  SIGKILL puede dejar running parcial; no hay recovery automático.
- FOUNDATION-3 exige el último 3A completed, current, completo y ligado al run
  exacto de FOUNDATION-2. Para migration origins, 3A prevalece sobre lifecycle y
  MasterRecordId legacy incluso si el ID también existe en `salesforce_leads`.
  Leads legacy sin Interest mantienen su comportamiento. Las resoluciones y el
  run registran `lead_evidence_source` y `lead_dependency_run_id`.
- El lifecycle 3A conserva su semántica nullable: active=false, deleted=true y
  missing/invalid=null, incluso si el mismo ID existe activo en la réplica
  legacy. `lead_deleted` solo cuenta evidencia estrictamente true.
- F2, 3A y 3 siguen siendo procesos manuales sin scheduler. Antes de automatizar
  el pipeline debe evaluarse un lock compartido o mecanismo equivalente que
  serialice FOUNDATION-2 → FOUNDATION-3A → FOUNDATION-3 y cierre la ventana
  entre la comprobación final de la fuente y la publicación.
- Las migraciones aditivas de FOUNDATION-3A y la ampliación nullable de
  FOUNDATION-3 fueron revisadas, aplicadas y verificadas en shadow; producción
  permanece intacta.
- La fuente certificada fue el run F2 número 2688, `completed`, con cutoff
  `2026-09-29T11:28:13+00:00`: 65 Interests activos, 0 eliminados, 0 errores e
  incremental con overlap de 300 segundos.
- Certificación real: run 3A número 1, ligado al run F2 número 2688 y cutoff
  `2026-09-29T11:28:13+00:00`, terminó completed. Sembró 4 origins, descubrió 5
  dependencias —incluido 1 master— y realizó 2 llamadas queryAll para 5 IDs.
  Totales: 4 activos, 1 eliminado, 0 missing, 0 invalid, 0 pending, 0 errores y
  0 errores de cleanup. Entre los origins hubo 3 activos y 1 eliminado; el
  master descubierto estaba activo. No se amplió `salesforce_leads`.

## SF-INTEREST-FOUNDATION-3 — reconciliación local Lead–Interest (2026-09-28)

- FOUNDATION-3 está revisada sénior y certificada en shadow. El hallazgo inicial
  de cuatro migration origins ausentes de `salesforce_leads` motivó
  FOUNDATION-3A; quedó resuelto sin ampliar el universo legacy y los cuatro se
  materializan ahora como relaciones `exact` con evidencia dependency snapshot.
- `salesforce:reconcile-interests-local --reason=...` es manual, no usa
  Salesforce ni scheduler y exige motivo auditable. Un lock de seis horas
  impide ejecuciones concurrentes; siempre se libera en `finally`.
- La clave histórica exclusiva sigue siendo el Salesforce ID de
  `migration_origin_lead_id`. FOUNDATION-3A aporta lifecycle/master autoritativo
  para esos IDs sin incorporarlos al universo `salesforce_leads`.
  No se usan nombre, teléfono, email, Owner, fecha, vehículo, fuente o UTM. Las
  fuentes Lead/Interest solo se leen y no se copian PII ni `raw_payload`.
- Cada run dedicado materializa un snapshot por chunks de 200 y cursor PK, sin
  OFFSET ni carga total. Cada Lead produce una resolución; los Interests con
  origen ausente o inexistente producen una resolución propia. Las relaciones
  exactas no se duplican. Un nuevo run completado sustituye las filas del
  snapshot completado anterior, pero conserva sus métricas históricas.
- Los estados documentados son: relación `exact`, `lead_without_interest`,
  `interest_origin_missing_lead`, `interest_without_migration_origin`; master
  `none`, `direct`, `chain`, `missing`, `self_reference`, `cycle`,
  `depth_exceeded`, `not_applicable`; persona `coherent_account`,
  `coherent_lead`, `coherent_none`, `inconsistent`, `not_applicable`; vínculo
  actual `matches_origin`, `matches_master`, `no_current_lead`, `other` y
  `not_applicable`.
- Un run fallido conserva filas parciales únicamente como diagnóstico ligado al
  run `failed`; nunca se presenta como snapshot válido. Solo se conserva el
  parcial del failed más reciente. Con un fallo pueden coexistir como máximo el
  completed vigente y ese failed; tras éxito queda únicamente el completed
  actual. Los detalles superseded se borran por PK en chunks de 1.000 y
  transacciones acotadas. La ruta failed protege por ID el failed actual y el
  último completed válido, y elimina detalles de cualquier otro run finalizado,
  incluidos restos de completed superseded. Las métricas históricas permanecen.
- Construcción/publicación y cleanup están separados: al terminar la
  reconciliación el run se publica `completed`; un fallo posterior tras uno o
  más chunks de cleanup solo incrementa `cleanup_errors`, no cambia el estado,
  no elimina el snapshot nuevo y deja restos superseded reintentables por el
  siguiente run, incluso cuando esa siguiente reconciliación falla durante la
  construcción.
- La matriz central de conflicto marca persona inconsistente, master
  missing/self/cycle/depth, origin huérfano, alignment `other`, o
  `matches_origin` con master direct/chain. No marca automáticamente
  `lead_without_interest`, `interest_without_migration_origin` ni
  `no_current_lead`.
- No se valida Accounts físicamente ni se convierte `converted_account_id` en
  regla. Un Lead sin Interest es un hecho local observable, no prueba de que el
  batch histórico lo omitiera, porque no existe réplica local verificada de
  `DuplicateReviewed__c`.
- FOUNDATION-3 no tiene consumidores funcionales y no cambia informes, KPIs,
  Leads, Interests, Opportunities, Activities ni tablas legacy.
- La resolución de masters diferencia IDs cargados e IDs ya expandidos. Así una
  cadena A→B→C resuelve C por lote aunque A/B estén en el chunk y C fuera.
- Límite operacional: la cota de dos snapshots detallados se garantiza en rutas
  gestionadas cuyo cleanup concluye. Si también falla el cleanup de una ruta
  failed, pueden persistir temporalmente restos superseded, sin eliminar el
  último completed válido. Un `SIGKILL` o caída abrupta puede dejar un run
  `running` parcial; no se implementa todavía recovery automático ni scheduler.
- Certificación final: run 3, ligado al dependency run 1, terminó completed en
  `363.401 s`. Examinó 1.059.421 Leads y 65 Interests y materializó 1.059.486
  filas: exact 4, lead_without_interest 1.059.421,
  interest_origin_missing_lead 0, interest_without_migration_origin 61,
  lead_deleted 6.477 y lead_merged 5.904. Masters: none 1.053.521, direct 5.387,
  chain 517, not_applicable 61 y cero missing/self/cycle/depth. Persona: 49
  coherent_account, 16 coherent_lead y 0 inconsistent. Hubo un único conflicto,
  correspondiente a alignment `other`; es una incidencia observable de
  integridad, no una regresión del reconciliador.
- Los cuatro origins quedaron exact con evidencia
  `interest_dependency_snapshot`: 3 activos, 1 eliminado, 1 master direct y 3
  sin master; alignments matches_master 1, matches_origin 2 y other 1. Tras
  publicar, solo permanecen las 1.059.486 resoluciones del run 3; el detalle del
  run 2 fue eliminado y sus métricas históricas se conservaron.

## SF-INTEREST-FOUNDATION-2 — sincronización local read-only (2026-09-28)

- Estado formal: **completada y certificada en shadow y contra Salesforce
  SandboxRefreshed en full + incremental**.
- Implementación y revisión sénior aprobadas.
- Commit funcional:
  b69f0f88435e7509a039d30e4d62bf64468cd87b.
- Validada en MySQL local y certificada en shadow.
- En shadow se aplicaron correctamente las migraciones 61 y 62.
- Verificados lifecycle, auditoría, índices, FK cascade y UNIQUE.
- Smoke MySQL shadow:
  insert bulk, idempotencia, update por PK y conflicto de migration origin.
- El smoke fue transaccional y terminó con 0 fixtures persistidas.
- Runtime shadow correcto: rutas OK, comando registrado, scheduler no registrado
  y HTTP 302.
- La autenticación real contra Salesforce SandboxRefreshed usa OAuth
  `client_credentials`: se obtuvo un token Bearer y la Connected App ejecutó
  mediante `Run As` con un usuario técnico específico. Laravel no usa
  username/password/security token de ese usuario y no se documentan secretos.
- Permisos efectivos verificados sobre `Interes__c`: `queryable=true` y
  `createable=false`, `updateable=false`, `deletable=false`. Los 26 campos
  requeridos estaban disponibles (`missing_fields=[]`); query estándar,
  queryAll y `Owner.Name` funcionaron. No se realizó ninguna escritura. Aunque
  el cliente PHP conserva métodos genéricos de escritura, los permisos del
  usuario técnico aportan la defensa efectiva de mínimo privilegio.
- El bootstrap real `salesforce:sync-interests --full` completó con cutoff
  `2026-09-28T14:31:28+00:00`: 2 páginas, 65 consultados, 65 insertados, 0
  actualizados, 0 sin cambios, 0 eliminados, 0 reactivados y 0 errores.
- Estado local posterior: 65 Interests activos, 0 eliminados y 0 errores de
  auditoría. El último run `salesforce_interests/salesforce` quedó `completed`,
  con `source_cutoff_at=2026-09-28 14:31:28 UTC` y `error_message=null`. Solo un
  run completado puede aportar el watermark; eliminados continúa usando
  queryAll.
- FOUNDATION-2 ofrece full e incremental por `SystemModstamp`, cutoff UTC fijo,
  overlap configurable, lectura paginada, chunks locales de 200, lifecycle de
  eliminados/reactivados, auditoría segura y materialización canónica previa.
  La primera ejecución incremental real completó la ventana
  `2026-09-28T14:26:28+00:00` → `2026-09-28T15:06:10+00:00`. Aplicó exactamente
  300 segundos de overlap sobre el watermark full de `14:31:28`, consultó 2
  páginas y 0 registros, con 0 insertados, actualizados, sin cambios, eliminados,
  reactivados y errores. El run terminó `completed`, `error_message=null`, avanzó
  `source_cutoff_at` a `2026-09-28 15:06:10 UTC` y mantuvo 65 Interests activos,
  0 eliminados y 0 errores de sync. La cardinalidad quedó estable y no se
  observaron duplicados.
- Quedan certificados full, incremental, watermark, overlap, query/queryAll,
  lifecycle, persistencia por chunks, auditoría y permisos Salesforce read-only.
- Producción permanece intacta.
- No se habilitó scheduler ni consumidor funcional de informes.
- FOUNDATION-3 es una fase local independiente. El hallazgo histórico de cuatro
  migration origins ausentes de la réplica legacy fue resuelto por la fuente
  FOUNDATION-3A separada; no fue un defecto del sync de Interests ni requirió
  ampliar `salesforce_leads`.
- Deuda operativa de shadow, fuera del comportamiento funcional: el contenedor
  conserva variables Salesforce antiguas inyectadas por Docker y las pruebas
  manuales requieren actualmente retirar esas variables para usar la
  configuración segura; además, el egress hacia Salesforce se añadió
  manualmente. Ambas cuestiones deben resolverse antes del despliegue
  productivo del conjunto, sin documentar credenciales ni valores de entorno.

### Contratos posteriores confirmados por Samu (no implementados)

- SandboxRefreshed usará un usuario técnico exclusivamente read-only y el batch
  histórico continúa desactivado. Su universo operativo son Leads no eliminados
  con `DuplicateReviewed__c=false`; eliminados/fusionados serán excepciones
  separadas. El batch requerirá ejecución persistente, métricas y rollback por
  ejecución.
- `IN_Lead_Origen_Migracion__c` identifica el Lead histórico concreto. Account
  mantiene prioridad canónica y distintos Leads históricos conservan distintos
  Interests. Contact se resolverá por Lead convertido o Account, sin elección
  arbitraria.
- Quote seguirá `Quote → Opportunity → HRM_Interes_Origen__c → Interes__c`.
  Task usará `ActivityDate` y `CreatedDate` como desempate del mismo día; Event,
  `StartDateTime`. Nunca se asociará automáticamente una actividad a un Interest
  posterior a ella. Contact Center continúa parcialmente bloqueado.
- Los pools productivos procederán de `HRM_Reparto_Regla__c`, sin IDs
  hardcodeados. El cutover registrará timestamps UTC y hora local. Opportunity
  fotografiará la atribución del Interest y cambios posteriores no reescribirán
  esa historia.
- Los tipos canónicos siguen siendo `Venta`, `Venta con cambio` y `Tasación`.
  El orden diario confirmado es Lead/Account/Contact → Interest →
  Opportunity/Quote → Task/Event → hitos → deletes/merges → integridad.

## SF-INTEREST-FOUNDATION-1 — persistencia local de Interest (2026-09-25)

- FOUNDATION-1 está implementada, revisada y aprobada. El commit publicado es
  `2b9ab559e1b1016e3e623fcd45462e1a0fd43541`
  (`feat: add local Salesforce interest foundation`). La fase queda validada
  en MySQL local y certificada en shadow; producción permanece intacta.
- Se añadió exclusivamente la foundation local y aditiva de `Interes__c` en
  `salesforce_interests`. No existe todavía sincronizador, SOQL, comando,
  scheduler, reconciliador, endpoint ni consumidor funcional; todas las tablas
  y funcionalidades legacy permanecen sin cambios.
- La tabla usa PK local y `salesforce_id` de 18 caracteres único. Conserva IDs
  externos de Lead, Account, Lead de migración, Owner, ambos vehículos y
  Opportunity inversa sin FK SQL. `migration_origin_lead_id` es nullable y
  único cuando existe; MySQL y SQLite permiten múltiples `NULL`.
- La persona canónica se materializa como tipo + Salesforce ID: Account tiene
  prioridad, Lead es fallback y ausencia se representa con `NULL`. No existe
  tabla Persona ni matching por teléfono, email o nombre. La fecha funcional
  se materializa con `origin_created_at ?? salesforce_created_at`; nunca usa
  timestamps locales.
- Corrección de revisión sénior: una fecha de origen `null`, vacía o compuesta
  solo por whitespace se considera ausente y cae correctamente a
  `salesforce_created_at`. `SalesforceInterestFoundationResolver::materialize()`
  es el contrato único para preparar los derivados. El evento Eloquent
  `saving` lo invoca como safety net; los futuros `insert`/`upsert` bulk no
  ejecutan eventos y deberán invocarlo explícitamente al construir cada fila.
- Estado, tipo, fuente, medio y canal son strings no restrictivos. No hay
  enum/check ni normalización silenciosa. Las seis UTMs respetan las longitudes
  confirmadas; `raw_payload` es JSON nullable y el futuro sync solo deberá
  guardar campos consultados explícitamente, sin registrarlo en logs.
- Los índices se limitan a identidades, fecha funcional, cursor incremental,
  Opportunity inversa y persona canónica + fecha. No se añadieron índices
  prematuros por Owner, estado, tipo, delegación, fuente, medio o canal.
- Los tipos de los campos de descarte continúan `PENDIENTE DE CONTRATO
  SALESFORCE`; no se inventaron columnas. También quedan pendientes rollback
  del batch, snapshot final legacy, sincronización continua y deletes/merges,
  atribución histórica mutable frente a fotografiada, fechas por actividad,
  controles de integridad, campos Contact Center, Quote, Contact, pools de
  producción y cutover.
- La migración `2026_09_25_090000_create_salesforce_interests_table` se aplicó
  correctamente únicamente sobre la base MySQL local
  `informes_intereses_local`. Se verificaron la PK, los ocho índices de
  FOUNDATION-1, las dos restricciones únicas y los índices incremental y de
  persona canónica. Dos fixtures sintéticas confirmaron Lead→Lead,
  Account→Account y el fallback de fecha funcional a Salesforce CreatedDate;
  ambas se eliminaron tras la comprobación.
- Seguridad: no se añadieron datos de contacto, secretos o credenciales. No se
  conectó a Salesforce, shadow o producción y no se ejecutaron backfills. La
  migración se certificó posteriormente en shadow y no se ha aplicado en
  producción; producción permanece intacta.
- Validación final tras las correcciones: test específico con 12 pruebas y 56
  aserciones; regresiones Salesforce con 43 pruebas y 296 aserciones; suite
  completa con 1.032 pruebas y 7.940 aserciones. Pint pasó sobre los PHP
  modificados, `git diff --check` fue correcto y `migrate --pretend` mantuvo el
  mismo `CREATE TABLE` y ocho índices. El literal `Tasación` se verificó en el
  archivo real como UTF-8 correcto. No se requirió build frontend.

## Cierre formal de RV-2 tras PR #59 (2026-09-23)

- El PR #59 se fusionó en
  `d57d460922cddbfe4e8abf4f9dceb9bffd134613`; la CI del PR y la CI posterior
  de `main` (`CI #132`) finalizaron correctamente.
- La rama `feat/rv-2-direction-summary-production-periods` fue eliminada y
  RV-2 queda formalmente `cerrada`, sin acciones funcionales pendientes. Con
  este cierre, RV-1, RV-2 y RV-3 están `cerradas`.
- RV-2 no incorporó migraciones propias ni realizó escrituras Salesforce,
  sincronizaciones o reprocesados. Tampoco se ha realizado todavía ningún
  despliegue.
- El siguiente paso operacional es el despliegue controlado del bloque
  Reservas/Ventas. La siguiente tarea de desarrollo prevista es SF-7A-OPS, que
  continúa `pendiente` y no ha sido activada.

## Aprobación sénior de RV-2 para PR (2026-09-23)

- La revisión sénior aprobó RV-2 sobre el HEAD
  `a07da5646b1ecdc5e1edee4ac6bb37bac8a17232`. Los cuatro defectos de la primera
  revisión quedaron corregidos y no existen bloqueantes funcionales conocidos.
- La suite completa pasó con 1.017/1.017 pruebas y 7.818 aserciones. La deuda
  global de Pint permanece en archivos ajenos al lote y no fue introducida por
  RV-2; todos los PHP modificados por RV-2 pasan Pint.
- RV-2 queda `aprobada`, no `cerrada`. La CI del PR está pendiente y es
  obligatoria antes de cualquier merge; SF-7A-OPS continúa `pendiente`.
- Este checkpoint no incorpora cambios runtime, datos productivos ni PII. No
  hubo despliegue, sincronizaciones, Salesforce ni otras operaciones
  productivas.

## Correcciones de revisión sénior de RV-2 (2026-09-23)

- Sobre el HEAD revisado `648751bbc260659396394b0ed1680e2a078ecde7` se
  publicó el commit funcional corregido
  `d6486ca3710c43e2a96a941338d17c46358b10aa`. RV-2 continúa `en_revision` en la
  misma rama y su punto de reanudación sigue siendo la revisión sénior previa al
  PR; no se abrió PR ni se inició SF-7A-OPS.
- `current_month` calcula los días completos incluidos y limita el fin candidato
  del tramo comparado a `currentStart`. La regresión del 31-03-2026 acredita
  actual `[2026-03-01, 2026-04-01)` y comparado
  `[2026-02-01, 2026-03-01)`, con `fin` visible 28-02-2026 y sin solapamiento.
- Ventas de Producción exige siempre RecordType Venta/Cambio además de firma,
  `cv_signed_date` y exclusión de `Cerrada Perdida`. Con filtro `all` solo esos
  dos tipos producen ventas; `Venta` conserva ambos y `Tasacion` produce cero.
  Tasación, Otro y tipo ausente siguen disponibles para el contrato legacy y no
  se redefinió `kpis.cv_firmados`.
- La identidad de `reservas-ventas-dashboard-v7` usa únicamente límites
  visibles/canónicos, no timestamps técnicos variables. El payload público
  conserva los límites exactos del cálculo cacheado. Dos peticiones
  `last_30_days` separadas cinco segundos devolvieron el mismo
  `dataset_generated_at` y la misma metadata técnica.
- En Resumen, `currentFilters()` envía explícitamente `created_date`; el valor
  DOM elegido para Comerciales/Portales no cambia ni se resetea al alternar
  pestañas. Así el filtro oculto no afecta al contrato ejecutivo ni fragmenta
  su caché.
- No se añadieron consultas, endpoints, permisos, PII, migraciones, schema,
  dependencias u operaciones productivas. Rendimiento comercial, Comisiones,
  Stock y Salesforce no fueron modificados.
- Pruebas específicas correctas: períodos/caché 4/4 (38 aserciones), tipos 2/2
  (19), Reservas totales/frontend 8/8 (85), cohorte/calidad 8/8 (102), endpoint
  3/3 (77), criterio de fecha 1/1 (8) y Rendimiento comercial 77/77 (1.020).
  `npm run build`, `node --check`, Pint sobre todos los PHP modificados y
  `git diff --check` fueron correctos.
- `./vendor/bin/pint --test` global continúa fallando por deuda de estilo
  preexistente en archivos ajenos a RV-2, incluidos módulos de Comisiones,
  Stock, migraciones y tests no modificados. No se amplió el alcance para
  reformatearlos. La suite completa sí pasó íntegra: 1.017/1.017 pruebas y
  7.818 aserciones en 359,109 s.

## RV-2 — Producción y períodos de Resumen Dirección (2026-09-23)

- RV-2 queda `en_revision` en
  `feat/rv-2-direction-summary-production-periods`, nacida de `main`
  `3d3354f6fd4a3605dd3207b9448fa5be114e8d80`. El HEAD funcional revisable es
  `ae09d4cb75bf50063cc8e78c3540ef70bc28d293`; el punto de reanudación es la
  revisión sénior previa al PR. No se abrió PR ni se inició SF-7A-OPS.
- Resumen Dirección separa visual y contractualmente **Producción del período**,
  **Cohorte de oportunidades creadas en el período** y **Reservas vivas
  actuales**. Se retiró la mezcla visual de Comparativa básica, sin eliminar ni
  redefinir `kpis`, `comparativa`, `universe_date_criterion`,
  `universe_date_label`, `periodo_actual` o `periodo_comparado`.
- El contrato aditivo publica `produccion_periodo` y `cohorte_creacion`.
  Producción reutiliza exactamente `reservas_totales` por `reservation_date` y
  calcula ventas válidas por `cv_signed_date`; Cohorte pertenece siempre a
  `created_date` y describe resultados actuales, aunque ocurran después.
- Ventas conserva `cv_signed = true`, fecha presente, etapa distinta de
  `Cerrada Perdida`, filtros/scopes existentes y deduplicación vehículo + fecha
  con fallback a Opportunity. Un grupo con clasificación contradictoria se
  excluye y se audita como incidencia; no se elige por orden técnico.
- Los períodos mantienen sus fechas visibles y añaden inicio técnico incluido,
  fin técnico excluido, semántica `[start,end)` y timezone `UTC`. Mes actual usa
  comienzo del día siguiente como fin exclusivo y compara el mismo número de
  días completos; mes anterior y custom conservan límites naturales, y últimos
  30 días mantiene su semántica previa.
- El selector `dateCriterion` se oculta solo en Resumen. Permanece intacto en
  las pestañas legacy y no se resetea al cambiar de pestaña. El catálogo de
  filtros une las dimensiones relevantes de cohorte, reservas y ventas después
  de aplicar el scope del servidor, incluida la restricción de Area Manager.
- La auditoría JSON/CSV existente admite `metric=cv_firmados_periodo`, consulta
  por `cv_signed_date`, conserva filas de grupos duplicados y reconstruye el KPI
  con `counted_in_kpi`. Las pruebas verifican que no incorpora nombres, datos de
  contacto ni otra PII nueva.
- La reconciliación fija que una operación creada en junio, reservada en julio
  y firmada en agosto pertenece a esas producciones por fecha de hito y no a la
  cohorte de agosto. Una fixture simple reconcilia con Reservas/Ventas de
  Rendimiento comercial; otra compatible con Comisiones confirma firma, mes y
  exclusión de perdida. Comisiones puede diferir por owner activo, gestión,
  elegibilidad, tipo y fórmulas económicas, que RV-2 no importa.
- Rendimiento: se reutiliza la consulta de reservas ya existente y se añaden dos
  consultas acotadas por `cv_signed_date` (actual/comparada). Solo si el criterio
  legacy no es `created_date` se añaden dos consultas acotadas para la Cohorte;
  con el valor por defecto se reutiliza el conjunto cargado. No hay N+1, nuevas
  peticiones HTTP ni lectura de todo el histórico. El namespace de Summary pasa
  a `reservas-ventas-dashboard-v7`; V6 expira por TTL y la caché V4 de
  Rendimiento comercial no cambia.
- Archivos modificados: servicio de dataset de Reservas/Ventas; Blade, JS y CSS
  de la pantalla; bundles JS/CSS y `manifest.json`; cuatro suites feature;
  `ROADMAP.md`, `HANDOFF.md`, `PROJECT_CONTEXT.md`, `DECISIONS.md` y
  `docs/informe-reservas-ventas.md`.
- Base de datos y operación: sin migraciones, schema, configuración,
  dependencias, consultas productivas, sincronizaciones, Salesforce ni
  despliegue. No se requieren acciones manuales antes de la revisión.
- Validaciones específicas: `OpportunityDateCriterionTest` 1/1 (8 aserciones),
  `ReservationsSalesTotalReservationsTest` 8/8 (83),
  `ReservationsSalesCohortAndDuplicateQualityTest` 8/8 (102),
  `OpportunitiesCustomPeriodFullMonthTest` 2/2 (25),
  `OpportunityDashboardEndpointTest` 3/3 (77) y
  `ReservationsSalesCommercialPerformanceTest` 77/77 (1.020), todas correctas.
  Pint, `npm run build`, `node --check` y `git diff --check` fueron correctos.
- Suite completa: 1.013/1.014 pruebas y 7.794 aserciones correctas; el único
  fallo fue el benchmark temporal ajeno
  `StockRecommendationCandidatePaginationTest` (44,9126338 s frente a 20 s).
  La repetición aislada pasó: 1/1, 3 aserciones, 12,829 s. No se modificó Stock.
- Riesgo residual: revisión sénior del contrato y la presentación antes del PR;
  la diferencia intencional de timezone con Rendimiento comercial permanece
  documentada y no se armonizó silenciosamente.

## Cierre formal de RV-1 tras el PR #57 (2026-09-23)

- El PR #57 se fusionó con CI verde en el merge SHA
  `f40637bfbab786f8909c2ce4e3b99435937542f6`; la rama funcional
  `feat/rv-1-commercial-performance-ux` fue eliminada después del merge.
- RV-1 queda formalmente `cerrada`, sin acciones operativas pendientes. No hubo
  cambios backend ni operaciones productivas; el detalle de implementación y
  validación permanece en las entradas siguientes de este documento.
- El siguiente lote previsto es RV-2, que continúa `pendiente`, sin rama ni SHA
  de activación. Este checkpoint no inicia su trabajo.

## Aprobación sénior de RV-1 para PR (2026-09-23)

- La revisión sénior aprobó RV-1 para abrir PR sobre el SHA revisado
  `7c4cb00d42b841ac2fe27ce3b0d52a91e077f3f7`; el estado pasa de
  `en_revision` a `aprobada`, no a `cerrada`. RV-2 continúa `pendiente`.
- No se detectaron vulnerabilidades, regresiones funcionales ni cambios
  backend. La implementación revisada, sus bundles y el manifest permanecen
  intactos en este checkpoint exclusivamente documental.
- Observación no bloqueante: los helpers compartidos de formato modificados por
  RV-1 afectan también a otras vistas de Reservas/Ventas, únicamente en su
  presentación `es-ES`; no cambian valores, fórmulas, universos ni contratos.
- La incidencia temporal ajena de Stock permanece documentada sin alterar su
  benchmark. La CI del PR debe estar completamente verde antes de cualquier
  autorización de merge.
- Punto de reanudación: abrir el PR contra `main`, esperar CI verde, realizar la
  revisión final del PR y fusionar solo tras autorización expresa.

## RV-1 — Cierre ejecutivo de Rendimiento comercial (2026-09-23)

### Resumen y decisiones

- RV-1 queda `en_revision` en `feat/rv-1-commercial-performance-ux`, nacida de
  `main` `6bebc0a1d9dc11ef9c5ebf62fcf7c16ea3c9e923`. El HEAD funcional probado es
  `521310b1730b68f0579b0f734101904f65955018`; el siguiente paso es la revisión
  sénior previa al PR. RV-2 continúa `pendiente` y no se creó PR.
- El KPI de cumplimiento muestra directamente `X reservas computables / Y de
  objetivo = Z %`. En global consume las tres claves canónicas de `universe` y,
  con filtro Comercial, las equivalentes de `summary`; no recalcula el
  porcentaje backend ni inventa valores para filas no evaluables.
- La presentación cambia **Semáforo** por **Estado** sin renombrar
  `traffic_light`, y denomina **Ratios de actividad mensual** a los ratios. La
  ayuda visible aclara que cada hito usa su fecha propia, no constituye cohorte
  y puede superar 100 %.
- `reservationsSalesCommercialPerformanceColumnsV5` inicia con una vista
  **Resumen** compacta. **Resumen**, **Actividad** y **Rentabilidad** cambian
  únicamente la visibilidad local, se persisten en V5 y conviven con la
  personalización individual. V4 no se lee, migra ni elimina.
- Ranking, Estado y Comercial son siempre visibles y sticky con anchos y offsets
  deterministas. El Salesforce User ID deja de renderizarse bajo el nombre en
  la tabla ejecutiva; continúa disponible en el payload/atributo técnico local
  y en la auditoría autorizada.
- Enteros, porcentajes, puntos porcentuales y moneda se presentan con `es-ES`.
  La cobertura de margen inferior a 100 % aparece junto al margen de cada fila
  y en el resumen agregado cuando existen ventas sin margen, sin extrapolar
  importes desconocidos. El margen medio sigue usando solo ventas informadas.
- Evolución mensual conserva `cancellations = null` como `N/D` y explica el
  estado real de `cancellation_coverage_by_month`, incluyendo la certificación
  disponible. Una cobertura completa sin eventos mantiene `0`; `sales_dropped
  = 0` también permanece como cero.
- No cambiaron backend, claves JSON, fórmulas, universos, objetivos, ranking,
  deduplicación, caché backend V4, permisos, endpoints, consultas ni peticiones.

### Archivos, seguridad, rendimiento y base de datos

- Fuentes modificadas: vista, JavaScript y CSS específicos de
  Reservas/Ventas; prueba feature; `docs/informe-reservas-ventas.md`,
  `docs/ai/ROADMAP.md` y este handoff. Vite sustituyó únicamente los bundles
  CSS/JS versionados del dashboard y sus dos referencias en el manifest; el
  bundle CSS global rehashado sin relación se restauró.
- No hay cambios de base de datos, migraciones, configuración, dependencias ni
  variables de entorno. No se ejecutaron migraciones, consultas productivas,
  sincronizaciones, conexiones Salesforce, despliegues ni escrituras de datos.
- No se añadieron IDs visibles, PII, payloads, secretos o credenciales. Los
  valores dinámicos nuevos se escapan antes de insertarse en HTML y la auditoría
  conserva su autorización existente.
- Presets, búsqueda, cobertura y formato se resuelven sobre las filas ya
  descargadas. No hay nuevos `fetch`, SQL, N+1, recálculo del dataset ni aumento
  del payload.

### Pruebas, acciones y riesgos

- `php artisan test tests/Feature/ReservationsSalesCommercialPerformanceTest.php`:
  correcto, `77` pruebas y `1.020` aserciones.
- `php artisan test tests/Unit/CommercialPerformanceKpiTest.php`: correcto, `1`
  prueba y `6` aserciones.
- `npm run build`: correcto. Se mantienen los avisos no bloqueantes conocidos
  de Node `module.register()`, `/images/login-bg.jpg` resuelto en runtime y
  tiempos de plugins de Vite.
- `php artisan test`: `1.008` pruebas correctas de `1.009`, con `7.668`
  aserciones. El único fallo fue ajeno a RV-1:
  `StockRecommendationCandidatePaginationTest` tardó `20,1037129 s` frente al
  límite de `20 s`. La repetición aislada del archivo pasó (`2` pruebas/`13`
  aserciones), por lo que se conserva como fluctuación temporal documentada y
  no se modificó Stock.
- `node --check resources/js/reports/reservations-sales-dashboard.js` y
  `git diff --check`: correctos.
- No hay acción manual de datos o configuración. Pendiente únicamente revisión
  sénior; no hacer PR, merge, despliegue ni activar RV-2 antes de la aprobación.

## Cierre formal de RV-3 tras el PR #55 (2026-09-23)

- El PR #55 se fusionó con CI verde en el merge SHA
  `8acb8e461cc675b32162f174af771a5cbc15e8e8`; la rama funcional
  `audit/rv-3-historical-validation` fue eliminada después del merge.
- RV-3 queda formalmente `cerrada`, sin acciones operativas pendientes y sin
  cambios runtime. La evidencia y conclusiones revisadas permanecen en las
  entradas siguientes de este documento.
- El siguiente lote previsto es RV-1, que continúa `pendiente`, sin rama ni SHA
  de activación. Este checkpoint no inicia su trabajo.

## Aprobación sénior de RV-3 para PR (2026-09-23)

- La revisión sénior aprobó RV-3 para abrir PR sobre el SHA revisado
  `821870a0252093dd5c0d50e044878549e8f99589`; el estado pasa de `en_revision` a
  `aprobada`, no a `cerrada`, porque todavía faltan PR, CI y merge.
- No se detectaron cambios runtime, vulnerabilidades, regresiones ni
  discrepancias funcionales. La evidencia productiva ya revisada permanece
  intacta y no se añadieron datos productivos ni PII.
- Punto de reanudación: abrir el PR contra `main`, esperar CI verde, hacer merge,
  eliminar la rama y registrar entonces RV-3 como `cerrada` antes de activar
  RV-1.

## Evidencia productiva y paso a revisión de RV-3 (2026-09-23)

### Resumen, evidencia y archivos

- La investigación histórica de RV-3 finalizó y su estado pasa a
  `en_revision`. La rama `audit/rv-3-historical-validation` queda pendiente
  únicamente de revisión sénior previa al PR; no se inicia RV-1.
- La evidencia se recogió manualmente el 2026-09-23 contra la réplica local
  productiva mediante operaciones exclusivamente de lectura. No hubo llamada a
  Salesforce, sincronización, escritura, modificación de datos ni despliegue.
- `migrate:status` confirmó que
  `2026_09_07_120000_add_lifecycle_fields_to_salesforce_opportunities_table`
  estaba aplicada en producción como lote `60` (`Ran`). El comando solo consultó
  el estado; no se ejecutó ninguna migración.
- Cobertura de julio de 2026: `status = partial`, rango
  `[2026-06-30T22:00:00Z, 2026-07-31T22:00:00Z)`,
  `source_cutoff_at = 2026-07-31T22:00:00Z`,
  `certified_until = 2026-07-15T00:00:00Z` y
  `unresolved_dependencies = 1`. Que la fuente llegue al final del mes no
  certifica el KPI: la dependencia bloqueante detiene la certificación y
  explica correctamente las cancelaciones `N/D`/`null`. No se convierten en
  cero ni se infiere el tramo no certificado.
- Cobertura de agosto de 2026: `status = covered`, rango
  `[2026-07-31T22:00:00Z, 2026-08-31T22:00:00Z)`, certificación y cutoff hasta
  `2026-08-31T22:00:00Z`, con `unresolved_dependencies = 0`. La cobertura de
  cancelaciones de agosto es completa.
- La consulta agregada previa a deduplicación de ventas caídas de agosto obtuvo
  `total_candidates = 0`, `candidates_with_reservation_date = 0` y
  `candidates_with_cv_signed_date_fallback = 0`. La normalización de posibles
  `SUM()` nulos a entero cero no altera el dato determinante: no existe ningún
  candidato bruto. Por ello, `sales_dropped = 0` está demostrado y debe
  conservarse; no hace falta una segunda conciliación de deduplicaciones o
  conflictos.
- Archivos modificados: `docs/ai/ROADMAP.md` y `docs/ai/HANDOFF.md`. No se
  modifican decisiones estables, contexto arquitectónico ni documentación
  funcional porque la evidencia confirma el contrato existente.

### Seguridad, rendimiento y operación

- Las salidas persistidas contienen únicamente estados y timestamps de
  cobertura, recuentos agregados y estado de migración. No contienen Salesforce
  IDs, Account IDs, nombres, matrículas, datos de clientes, `raw_payload`,
  secretos, credenciales ni otra PII.
- No hubo `INSERT`, `UPDATE`, `DELETE`, migración, limpieza de caché, endpoint de
  auditoría, construcción del dashboard completo ni conexión a Salesforce.
- No hay cambios de runtime, rendimiento, esquema, fórmulas, contratos JSON o
  UI. No se repitieron consultas productivas durante este checkpoint
  documental.
- No se intenta resolver la dependencia histórica de julio dentro de RV-3. La
  eventual presentación visible del motivo de `N/D` corresponde a RV-1.

### Validación y reanudación

- La evidencia es coherente con el contrato conservador implementado: solo
  `covered` habilita cancelaciones y la deduplicación no puede crear eventos de
  venta caída cuando el conjunto bruto está vacío.
- No existe una discrepancia que autorice modificar métricas. Punto exacto de
  reanudación: revisión sénior de esta rama; tras aprobación se podrá abrir el
  PR conforme al protocolo, sin marcar todavía RV-3 como `aprobada` o `cerrada`.

## Activación de RV-3 — Validación histórica (2026-09-23)

### Resumen, decisiones y archivos

- Se activó RV-3 como `en_progreso` en la rama
  `audit/rv-3-historical-validation`, nacida exactamente de `main` en
  `04367da61f15301f9d63bb480a5f907dc2caae9b`.
- Antes de crearla se verificó que la rama remota residual
  `docs/roadmap-executive-v1` seguía apuntando al commit aprobado
  `22e2f6496dc376ad6236854e56434e8a8aa0f3cc`; solo entonces se eliminó esa rama
  remota ya fusionada. El PR #54 queda registrado como cerrado y fusionado.
- `ROADMAP.md` identifica la nueva línea base, rama, fecha y punto exacto de
  reanudación. RV-3 no se marca en revisión, aprobada ni cerrada: falta obtener
  la evidencia productiva de solo lectura de julio y agosto.
- Se prepararon dos comandos explícitos: uno llama exclusivamente a
  `CommercialPerformanceDatasetService::historyCoverage()` para julio/agosto y
  otro agrega candidatos brutos a venta caída de agosto con
  `SalesforceOpportunity::query()` y el scope normal del modelo.
- Archivos modificados: `docs/ai/ROADMAP.md` y `docs/ai/HANDOFF.md`. No cambian
  `PROJECT_CONTEXT.md` ni `DECISIONS.md`, porque no se adopta una nueva decisión
  arquitectónica ni cambia la arquitectura implementada.

### Base de datos, seguridad, rendimiento y operación

- No hay migraciones, cambios de esquema, configuración, dependencias ni código
  productivo. No se ejecutaron los comandos de evidencia ni ninguna consulta
  contra datos productivos.
- Los comandos preparados contienen solo consultas `SELECT`: no llaman a los
  payloads de Rendimiento comercial o auditoría que pueden ejecutar
  `insertOrIgnore()`, ni a endpoints, sincronizadores o Salesforce.
- La salida queda limitada a metadatos de cobertura y tres recuentos agregados;
  no contiene nombres, matrículas, IDs de Salesforce o clientes, PII,
  `raw_payload`, secretos ni credenciales.
- Cobertura consulta solo los meses julio/agosto de 2026. La agregación de venta
  caída limita cada rama temporal a `[2026-08-01, 2026-09-01)`, usa los campos
  de fecha indexados y no carga Opportunities en memoria ni introduce N+1.
- No hubo despliegue, PR, merge, sincronización, escritura Salesforce, limpieza
  de caché ni operación de producción.

### Validación y reanudación

- Se revisaron el contrato actual de cobertura, el scope global de
  `SalesforceOpportunity`, la lógica de fecha de referencia y los índices
  existentes antes de redactar los comandos.
- Punto exacto de reanudación: una persona autorizada debe ejecutar ambos
  comandos contra la réplica local y devolver sus salidas agregadas. Si julio
  no está `covered`, se documentará el corte, hueco o dependencia; si el total
  bruto de agosto es mayor que cero, no se concluirá un bug sin autorizar una
  segunda conciliación exacta.
- Riesgo pendiente deliberado: todavía no existe evidencia de datos, por lo que
  no se concluye la causa de `N/D` ni la validez del cero y no se modifica
  ninguna métrica, UI o lógica de negocio.

## Roadmap controlado y decisiones del Resumen Ejecutivo V1 (2026-09-23)

### Resumen, decisiones y archivos

- Se creó `docs/ai/ROADMAP.md` como fuente única de verdad del trabajo pendiente.
  Distingue estados, dependencias, rama/SHA al activar, criterios de aceptación,
  bloqueos y punto exacto de reanudación.
- El roadmap registra como lote previo RV-3 (validación histórica), RV-1 (cierre
  ejecutivo de Rendimiento comercial) y RV-2 (producción y períodos de Resumen
  Dirección). El PR #53 permanece reconocido como fusionado y no se reabre.
- Se registró la secuencia posterior: cierres operacionales Salesforce 7A/7B,
  motor y datos ejecutivos, dashboard global, correo piloto, calibración,
  correctivos transversales, UX por módulo, simplificación SEO, ampliación
  analítica e iniciativas posteriores de IA y GEO/IA.
- `docs/ai/DECISIONS.md` incorpora únicamente el contrato funcional aprobado del
  Resumen Ejecutivo V1: acceso, referencias, evaluabilidad, umbrales,
  priorización, acciones/causas, exclusiones y piloto de correo.
- La revisión sénior precisó que el estado usa la magnitud absoluta de la
  variación y los mínimos usan la diferencia absoluta, manteniendo la dirección
  como dimensión separada y sin inventar tolerancia para `Estable`.
- La secuencia preferida quedó separada de las dependencias técnicas reales. Los
  cierres 7A/7B preceden al Resumen Ejecutivo por planificación, pero no son una
  dependencia técnica de EXE-1 ni de los datos globales de EXE-2.
- No se modificaron `PROJECT_CONTEXT.md`, `DESIGN_SYSTEM.md` ni
  `docs/informe-reservas-ventas.md`: se revisaron como fuentes, pero esta tarea no
  cambia arquitectura implementada, convenciones generales ni fórmulas actuales.
- Archivos modificados: `docs/ai/ROADMAP.md`, `docs/ai/DECISIONS.md` y
  `docs/ai/HANDOFF.md`.

### Base de datos, seguridad, rendimiento y operación

- No hay migraciones, cambios de esquema, variables de entorno, dependencias ni
  configuración.
- No se añadieron secretos, tokens, credenciales ni datos productivos sensibles.
  El único dato identificativo incorporado es el email corporativo expresamente
  aprobado como destinatario del piloto.
- No hubo conexiones a Salesforce, escrituras externas, operaciones sobre
  producción, despliegue, PR ni merge.
- No hay impacto de runtime o rendimiento: el cambio es exclusivamente
  documental y no implementa ninguna tarea del roadmap.

### Validación

- Base verificada antes de editar: `main` limpio en
  `0355dd688a352e9b5d3bc34e7ab98a308cec0498`, actualizado con
  `git pull --ff-only origin main`.
- Rama de trabajo: `docs/roadmap-executive-v1`.
- Rutas y enlaces documentales comprobados: los seis archivos referenciados
  existen. El diff contiene únicamente los tres archivos Markdown declarados y
  `git diff --check` finaliza correctamente. No existe un lint documental barato
  configurado en el repositorio.
- Después del commit y del push iniciales se comprobó que el working tree estaba
  limpio y la rama quedó sincronizada con `origin/docs/roadmap-executive-v1`.
- No se requieren acciones manuales, migraciones ni limpieza de caché. El riesgo
  pendiente está deliberadamente contenido en las fichas: ninguna rama futura,
  contrato no aprobado u operación queda activada por este documento.

## Reservas totales del período en Resumen Dirección (2026-09-22)

### Resumen, decisiones y archivos

- El dashboard legacy de Reservas / Ventas incorpora
  `kpis.reservas_totales`: reserva true con `reservation_date` dentro del rango,
  independientemente de su estado actual vivo, `Cerrada Perdida` o CV firmado.
  Las reservas sin fecha quedan fuera. La métrica siempre usa
  `reservation_date`, aunque la cohorte legacy use creación o firma.
- Se reutiliza `metricEventGroups(..., 'reservation_events')`: vehículo + fecha
  de reserva, matrícula normalizada como fallback de vehículo y Opportunity
  como fallback final. No cambian `reservas_vivas`,
  `reservas_vivas_actuales_salesforce`, oportunidades, caídas ni CV firmados.
- Resumen Dirección presenta seis KPI y distingue **Reservas totales del
  período**, **Reservas vivas del universo seleccionado** y **Reservas vivas
  actuales (todas las fechas)**. Comparativa básica añade la nueva métrica para
  período actual/comparado y diferencia absoluta, sin porcentaje, y mantiene
  las demás filas ancladas a la cohorte seleccionada.
- La auditoría JSON y CSV acepta `metric=reservas_totales`, selecciona por
  `reservation_date`, devuelve fecha métrica sin fallback y reconstruye el KPI
  mediante los metadatos de grupo y `counted_in_kpi`. No se añadió PII.
- Archivos modificados: servicio legacy del dataset, JS y Blade específicos de
  Reservas / Ventas, nueva regresión feature, documentación funcional/general
  y este handoff. Rendimiento comercial no cambia.

### Base de datos, seguridad, rendimiento y operación

- No hay migraciones, dependencias, configuración, SOQL, sincronizaciones ni
  llamadas Salesforce nuevas. El global scope de Opportunities activas se
  conserva.
- Se añaden dos consultas locales por payload no cacheado: una para el período
  actual y otra para el comparado. Ambas se acotan en SQL mediante
  `reservation_date >= start AND reservation_date < end`, aprovechan el índice
  existente, se procesan por lotes y reutilizan filtros de tipo, comercial,
  delegación, zona y scopes de acceso. No hay consultas por fila ni N+1.
- La versión de caché del payload pasa a `v6` para impedir que durante el TTL se
  sirvan respuestas anteriores sin la nueva clave. TTL y estrategia no cambian.
- Correctivo previo a PR: las filas autorizadas de eventos de reserva del
  período alimentan también las opciones de Comercial y Delegación. Así, una
  reserva realizada en el rango sigue siendo filtrable aunque su Opportunity
  quede fuera de la cohorte legacy. Las opciones se recogen después de
  `passesFilters()`, por lo que no amplían los scopes de comercial, delegación o
  zona ni revelan nombres fuera del ámbito autorizado.
- Los grupos de calidad de reserva unen por clave funcional los eventos de la
  cohorte legacy y los eventos que forman `reservas_totales`. Dentro de cada
  grupo, las filas se deduplican por Opportunity: un grupo presente en ambos
  universos genera una sola incidencia, mientras permanecen visibles los
  duplicados exclusivamente legacy y los exclusivos del período. La consulta
  acotada ya existente se reutiliza para KPI, filtros y calidad; siguen siendo
  dos consultas nuevas por payload no cacheado, una por período.
- No hay acciones manuales, variables de entorno ni riesgos de compatibilidad
  conocidos; consumidores de las claves existentes conservan sus contratos.

### Validación

- Regresión nueva tras el correctivo: 8/8 pruebas, 71 aserciones. Focales
  legacy obligatorias del correctivo: 10/10 pruebas, 99 aserciones. Suite
  completa final: 1.009/1.009 pruebas, 7.639 aserciones. El primer intento de
  suite tuvo un único timeout ajeno en el benchmark de Stock (23,19 s frente a
  20 s); el benchmark pasó aislado (2/2, 13 aserciones) y la repetición completa
  quedó verde sin relajar umbrales. Pint sobre ambos PHP modificados,
  `node --check`, Composer
  validate estricto, Composer audit, npm audit y build Vite correctos; los
  audits no informaron vulnerabilidades.
- El build mantiene los avisos no bloqueantes ya conocidos de
  `/images/login-bg.jpg` resuelto en runtime, deprecación `module.register()` y
  tiempos del plugin Tailwind. Solo sustituye el bundle JS de Reservas / Ventas
  y su entrada del manifest; el `app.css` rehashado sin cambio fuente fue
  restaurado. `git diff --check` correcto.

## Revisión final para managers de Rendimiento comercial (2026-09-22)

### Resumen, decisiones y archivos

- Rama `fix/commercial-performance-final-review`, base
  `2e305f44f2f6c6263ae274d2a897ac0ac7080b75`. Se separan tres capacidades:
  Admin ve, audita y modifica el objetivo; Director ve y audita con objetivo de
  solo lectura; Area Manager ve únicamente el agregado de su zona y el objetivo
  de solo lectura, sin auditoría. Delegation Manager, Viewer y el resto de roles
  no reciben acceso nuevo.
- El scope del Area Manager se deriva exclusivamente de
  `ReportUserAccess::areaZoneLabel()` en servidor. Se aplica antes de opciones,
  filtros, ranking, resumen y evolución; un parámetro HTTP de otra zona devuelve
  cero filas ajenas y nunca amplía el ámbito. Sin zona configurada se responde
  403. La base cacheada continúa siendo global e inmutable y el scope se aplica
  al presentar, sin crear variantes de caché ni consultas adicionales.
- Corrección de aislamiento posterior: `data_quality` ya no reutiliza para Area
  Manager los agregados corporativos cacheados. `observed_assignments` y
  `bootstrap_approved_assignments` se recalculan desde las filas ya limitadas a
  la zona; los demás contadores de negocio y
  `cancellation_unresolved_dependencies`, que no conservan una atribución zonal
  fiable, mantienen la clave con `null`. La UI no los convierte en avisos de
  cero. Cada mes de `cancellation_coverage_by_month` conserva su estructura,
  estado y fechas, pero también publica `unresolved_dependencies: null` para
  Area Manager. Estado, fuente y fechas técnicas de cobertura permanecen
  globales.
- El objetivo se presenta como **Objetivo mensual por comercial**: es un único
  valor individual para todos los comerciales evaluables del mes, independiente
  de Zona, Delegación o Comercial. Solo Admin obtiene campo editable y Guardar;
  el `PUT` se autoriza de nuevo en backend con permiso específico.
- Cobertura `covered` se presenta como histórico del período certificado, no
  como garantía sobre cambios futuros. Se explica que el sync incremental puede
  reclasificar retrospectivamente reservas/ventas. Caída sigue siendo la
  clasificación actual imputada al mes original y cancelación sigue siendo la
  transición histórica imputada a `transitioned_at`; no se fusionan métricas.
- Se distinguen **Datos de Salesforce sincronizados** (máximo `updated_at` local)
  e **Informe generado con la fotografía local** (`dataset_generated_at`). Las
  comparativas muestran ratio del comercial, referencia de delegación y flecha
  con texto por encima/por debajo/igual; `N/D` conserva null sin flecha. Las
  claves JSON `team_*`/`*_vs_team` y localStorage no cambian.
- `Comerciales Partner Community` conserva evaluación, objetivo y ranking con
  actividad y snapshot histórico válido, incluso inactivo. No se cambiaron
  fórmulas, ranking, semáforo, universo, payload, Salesforce, SOQL, scheduler ni
  sincronizaciones.
- Archivos fuente: `ReportUserAccess.php`, los requests de objetivo/auditoría,
  ambos controladores de Reservas/Ventas, `CommercialPerformanceDatasetService.php`,
  Blade/JS/CSS de Reservas/Ventas, la prueba feature y
  `docs/informe-reservas-ventas.md`; este handoff queda actualizado. Assets:
  salen `reservations-sales-dashboard-3boLO164.css` y
  `reservations-sales-dashboard-Bcj2yumC.js`; entran
  `reservations-sales-dashboard-CuCMlABp.css` y
  `reservations-sales-dashboard-DB44sp4k.js`; el manifest cambia solo esas dos
  entradas.

### Base de datos, seguridad, rendimiento y operación

- No hay migraciones, configuración, variables de entorno ni dependencias
  nuevas. No se ejecutaron sync, backfill, reproceso, escritura Salesforce ni
  cambio de datos. CSRF y escaping existentes se conservan; no se expone PII ni
  `raw_payload`.
- No se añaden fetch, consultas por fila, N+1 ni llamadas externas HTTP. La
  autorización real no depende del flag JavaScript y auditoría conserva su
  protección server-side.
- La regresión integrada mantiene la reserva de agosto descubierta por
  `LastModifiedDate` en septiembre, una única Opportunity, fecha original
  intacta, agosto total 1/válida 0/caída 1/cumplimiento 0 y septiembre una
  cancelación histórica. Las regresiones de Partner Community y cobertura
  `covered`/`partial`/`uncovered` permanecen verdes.
- Validación real completada satisfactoriamente en producción, en modo de solo
  lectura y sin registrar PII. Un caso real confirmó una única fila local, la
  fecha original de reserva intacta, la reclasificación retroactiva del mes de
  reserva como caída y su exclusión del cumplimiento. La transición histórica
  continúa imputada al mes de `transitioned_at`; la cobertura observada fue
  coherente con los intervalos almacenados. Esta evidencia valida la mecánica,
  no certifica por sí sola todo el histórico. Cualquier hueco futuro debe seguir
  el runbook y nunca marcarse `covered` sin intervalos certificados.

### Validación

- Rendimiento comercial: 77/77 pruebas, 991 aserciones. Opportunity sync: 21/21,
  151 aserciones. OpportunityHistory sync: 5/5, 39 aserciones.
- Suite completa: 1.001/1.001 pruebas, 7.568 aserciones. Pint sobre todos los PHP
  modificados, `node --check`, `composer validate --no-check-publish --strict` y
  `git diff --check`: correctos.
- `composer audit --locked --no-dev`: sin advisories. `npm audit --omit=dev`:
  0 vulnerabilidades. `npm run build`: correcto; conserva los avisos
  informativos del entorno sobre `module.register()` y `/images/login-bg.jpg`.
  La corrección de aislamiento no cambia fuentes ni assets frontend.
- No hay acciones manuales de base de datos o configuración. Mensaje de commit:
  `fix(reservations-sales): finalize performance manager review`.

## Finalización de Rendimiento comercial de Reservas/Ventas (2026-09-21)

### Resumen y archivos

- Rama `fix/commercial-performance-final`, base
  `b0596cfd7a82cdb8cbb86c865b7de12f1b4c46b3`. Se corrigió el KPI superior:
  sin Comercial muestra `universe.global_fulfillment_pct`; con Comercial muestra
  `summary.fulfillment_pct` bajo la etiqueta `Cumplimiento comercial`, incluido
  `N/D` para una fila no evaluable. El universo global, ranking y referencias de
  equipo continúan calculándose antes del filtro Comercial.
- La nueva regresión de ranking reprodujo un defecto concreto en la ordenación
  final: los puestos densos se asignaban correctamente, pero el `sortBy()` con
  callback podía intercalar un puesto 2 entre dos puestos 1. Un comparador
  explícito ordena ahora por ranking ascendente y después por el mismo nombre
  comercial ascendente; se conserva `100 %, 100 %, 80 % → 1, 1, 2` y filtrar a
  una persona no recalcula puesto ni medias.
- La UI usa `reservationsSalesCommercialPerformanceColumnsV4` y muestra Ranking
  por defecto sin migrar ni borrar V3. Añade búsqueda client-side O(n) por nombre
  o Salesforce User ID, estado vacío propio y sin `fetch`; Semáforo y Comercial
  quedan sticky solo dentro de `.performance-table`, con fondos opacos y niveles
  de apilado compatibles con el header sticky.
- `Zona Mediterraneo` permanece intacta como valor técnico y se presenta como
  `Zona Mediterráneo` en opción y tabla. Los estados técnicos de cobertura se
  traducen mediante un único formatter con fallback no afirmativo. Se muestra
  `dataset_generated_at` como generación de la fotografía local y se conserva el
  corte separado de OpportunityHistory.
- Una regresión integrada parte de una reserva válida de agosto, sincroniza en
  septiembre la misma Opportunity por `LastModifiedDate` como
  `Cerrada Perdida`, incrementa solo la versión compartida del dashboard y
  verifica: una fila local sin duplicado, `reservation_date` intacta, agosto con
  total 1/válida 0/caída 1/cumplimiento 0 y cancelaciones 0, y septiembre con una
  cancelación por `transitioned_at`. También congela que el comando no incremente
  adicionalmente `commercial_performance_cache_version`.
- Archivos fuente modificados:
  `CommercialPerformanceDatasetService.php`,
  `reservations-sales-dashboard.js`, `reservations-sales-dashboard.css`,
  `reservations-sales/index.blade.php`,
  `ReservationsSalesCommercialPerformanceTest.php` y
  `docs/informe-reservas-ventas.md`. Este handoff queda actualizado. Assets:
  entran `reservations-sales-dashboard-B1QzFSn3.js` y
  `reservations-sales-dashboard-BC2I2FYg.css`; salen
  `reservations-sales-dashboard-DxqPdbxo.js` y
  `reservations-sales-dashboard-BjVL1ck3.css`; el manifest solo cambia esas dos
  entradas.

### Base de datos, seguridad y rendimiento

- No hay migraciones, variables de entorno, dependencias, endpoints, permisos,
  cambios de Salesforce, SOQL, universos, atribución, objetivos ni umbrales. No
  se ejecutaron sincronizaciones reales, backfills, reprocesos ni escrituras
  Salesforce. `Comerciales Partner Community` conserva la regla histórica y su
  regresión permanece verde.
- Nombre, ID y resto de valores visibles se escapan antes de insertarse en HTML.
  La búsqueda opera solo sobre datos ya autorizados y renderizados. No se expone
  `raw_payload` ni nueva PII, y no se modifica CSRF/autorización.
- No se añaden consultas, N+1, llamadas HTTP al escribir, cachés ni
  invalidaciones. Se conserva `buildBase()` cacheado diez minutos y la versión
  compartida de Reservas/Ventas. El filtrado local recorre linealmente las filas
  existentes.

### Validación y operación

- `php artisan test --filter=ReservationsSalesCommercialPerformanceTest`:
  74/74, 866 aserciones.
- `php artisan test --filter=SalesforceOpportunitySyncServiceTest`: 21/21,
  151 aserciones. `SalesforceOpportunityHistorySyncServiceTest`: 5/5,
  39 aserciones.
- `php artisan test`: 998/998, 7.443 aserciones.
- `php vendor/bin/pint --test` sobre los PHP/Blade modificados, `node --check`,
  `composer validate --no-check-publish --strict`, `npm run build` y
  `git diff --check`: correctos.
- `composer audit --locked --no-dev`: sin advisories. `npm audit --omit=dev`:
  0 vulnerabilidades. Vite conserva sus avisos informativos preexistentes sobre
  `module.register()` y la resolución runtime de `/images/login-bg.jpg`; el build
  termina correctamente.
- No hay acciones manuales de base de datos o configuración. Riesgo residual:
  validar visualmente el sticky en los navegadores corporativos soportados tras
  el despliegue. Mensaje de commit: `fix(reservations-sales): finalize commercial performance`.

## Planificador de traslado dirigido de Stock (2026-09-21)

- Rama inicial `feature/stock-transfer-simulator`, HEAD inicial
  `7cdd2db178cb8a153b6aa04100db0dcfbc9b5c1a`, exactamente igual a
  `origin/main` tras `git fetch origin --prune` (0 detrás, 0 delante). Es el
  merge del PR #46 del rol `stock_only`.
- Se añade en Stock > Recomendaciones un planificador GET/read-only con origen,
  destino y unidades. El controlador valida IDs locales, delegaciones
  comerciales, exclusiones existentes, origen distinto de destino y 1–150
  unidades. No hay endpoint nuevo, sesión, persistencia, migración, orden,
  reserva, cambio de vehículo/capacidad ni escritura Salesforce.
- `StockRecommendationService::evaluateDestination()` reutiliza la única
  implementación privada de perfil/scoring. La prioridad existente también se
  centraliza en `reviewLevel()` y sigue usando edad, concentración del modelo y
  mejora clara sobre el perfil actual. No cambian pesos, horizonte de 120 días,
  normalización, penalización sin histórico ni configuración productiva.
- `StockDirectedTransferPlanner` es un componente puro, sin queries. Recibe la
  fotografía y el contexto ya cargados, filtra Disponible + `is_in_stock` +
  origen + catálogo operativo, evalúa cada candidato solo contra el destino y
  ordena por score, prioridad, días e identificador estable. La petición
  dirigida omite el cálculo y render del plan general candidato×delegaciones;
  el flujo normal conserva su plan conjunto y capacidad virtual.
- El destino dirigido mantiene las exclusiones funcionales existentes, pero no
  exige capacidad positiva. La capacidad es informativa: stock actual,
  capacidad/plazas, solicitados/propuestos/faltantes, stock y ocupación
  previstos y exceso actual/proyectado. Capacidad nula/cero, destino lleno o
  sobreocupado nunca eliminan candidatos.
- Seguridad: se conserva `report.access:stock`; `stock_only` puede simular y no
  gana Capacidades, administración ni aprobación de alias. No se aceptan
  nombres libres, `raw_payload`, mass assignment ni inputs no validados. Los
  filtros generales del informe no reducen el universo dirigido.
- Rendimiento: contexto y estadísticas se preparan una vez, relaciones se
  eager-load, no hay N+1 ni consultas por vehículo y el scoring dirigido es
  candidatos del origen × un destino (más el perfil actual necesario para la
  prioridad existente). No se añadieron cachés globales ni llamadas externas.
- Archivos productivos/documentales: controlador y dataset de Stock,
  `StockRecommendationService`, nuevo `StockDirectedTransferPlanner`,
  `config/stock.php`, índice/partial nuevo/partial de Recomendaciones, CSS de
  Stock, `docs/informe-stock.md`, este handoff y artefactos compilados propios
  de Stock (`stock-dashboard-B6I6fbqZ.css`, retirada de
  `stock-dashboard-CG-hvHJu.css` y hunk de Stock del manifest). Pruebas:
  `StockDirectedTransferPlannerTest`, `StockRecommendationServiceTest`,
  `StockRecommendationCandidatePaginationTest` y `StockDashboardTest`.
- Validación focal final: planificador 6/6 (37 aserciones), motor 2/2 (13),
  paginación/benchmark 2/2 (13) y Stock feature 14/14 (154). Suite completa:
  994/994 tests y 7.367 aserciones. `npm run build` y `git diff --check`,
  correctos. Pint pasa sobre los seis PHP sin deuda previa; el barrido de todos
  los PHP modificados conserva exclusivamente los mismos fixers preexistentes
  de `StockDashboardDatasetService` y `StockRecommendationService` ya
  registrados antes de esta rama, por lo que no se reformatearon masivamente.
- `composer audit` informa los cuatro advisories altos preexistentes de
  `league/commonmark` (DoS/XSS, corregidos según advisory en 2.9.1/2.10.0). La
  actualización de dependencias queda fuera de alcance y debe abordarse por
  separado con validación de compatibilidad.
- Correctivo semántico posterior: el plan dirigido muestra los niveles como
  `Prioritario`, `Revisión` y `Normal`, igual que el plan general, sin atribuir
  el nivel `priority` exclusivamente a 90 días. La prueba feature cubre un
  vehículo joven elevado por concentración de modelo. Es un cambio solo de
  Blade/prueba/documentación, sin alterar scoring, ranking, umbrales ni assets.
  Validación: `StockDirectedTransferPlannerTest` 6/6 (37 aserciones),
  `StockDashboardTest` 14/14 (156), Pint del test y `git diff --check`, todos
  correctos.
- Correctivo de CI posterior: Pint detectó deuda de estilo preexistente en
  `StockDashboardDatasetService` y `StockRecommendationService`, pero ambos
  archivos forman parte del PR y el workflow exige que queden completamente
  conformes. Pint normalizó únicamente formato; no cambió consultas, scoring,
  prioridad, capacidad ni comportamiento. Pasan Pint sobre los dos servicios y
  sobre los 11 PHP/Blade modificados respecto a `origin/main`, además de
  `StockRecommendationServiceTest` 2/2 (13 aserciones),
  `StockDirectedTransferPlannerTest` 6/6 (37),
  `StockRecommendationCandidatePaginationTest` 2/2 (13) y
  `StockDashboardTest` 14/14 (156).
- Cambios locales ajenos preservados y no incluidos: sustitución global
  `app-DzLCIK8P.css` → `app-CN9O6aR-.css` y su hunk en manifest, ya presentes
  antes de la tarea. Sin acciones manuales de base de datos/configuración. No se
  hizo push, PR, merge, despliegue ni operación Salesforce.

## Rol funcional de acceso exclusivo a Stock (2026-09-21)

- Rama inicial `feature/stock-only-access`, HEAD inicial
  `487eb6b85316db155b1eaf44672772d4f722c951`, coincidente con `origin/main`
  tras `git fetch` (0 commits delante y 0 detrás). El árbol ya contenía cambios
  ajenos en `public/build/manifest.json` y dos artefactos CSS; se preservaron y
  no forman parte de esta tarea.
- Se añade `ReportUser::ROLE_STOCK_ONLY` (`stock_only`) con el label
  `Stock exclusivamente`. El rol queda disponible en alta y edición mediante
  las opciones centralizadas existentes. No se añade a `ROLE_WEIGHTS` ni se
  convierte en un nivel de la jerarquía Viewer/Director/Admin.
- `ReportUserAccess` trata el rol como funcional aislado: solo autoriza `stock`.
  `accessibleReportKeys()` deja la navegación limitada a Stock y
  `defaultAccessibleRouteName()`/`defaultOperationalRouteName()` dirigen login
  y `/informes` a `/informes/stock`. El middleware existente mantiene
  redirección para HTML y 403 para endpoints JSON/data/export no autorizados.
- `reportMinimumRoleOptions()` excluye `stock_only`, igual que otros roles
  funcionales aislados. La validación del controlador rechaza también un valor
  manipulado. No cambian los mínimos existentes ni la configuración almacenada.
- Stock conserva sus reglas: lectura y pestañas operativas disponibles;
  Capacidades sigue siendo exclusiva de Admin tanto en UI como en POST/PUT; la
  aprobación de alias conserva su permiso independiente. Usuarios, permisos,
  coeficientes, penalizaciones y alertas siguen protegidos en servidor.
- Archivos modificados por la tarea: `app/Models/ReportUser.php`,
  `app/Support/ReportUserAccess.php`,
  `tests/Feature/ReportUserManagementTest.php`,
  `tests/Feature/ReportAccessManagementTest.php`,
  `tests/Feature/StrategicReportNavigationTest.php`,
  `tests/Feature/StockDashboardTest.php` y este handoff.
- Base de datos/configuración: sin migraciones, cambios de entorno, usuarios
  reales ni datos productivos. `report_users.role` ya es `VARCHAR(32)`. Al
  crear o convertir un usuario a `stock_only`, zona, delegación y Salesforce
  User ID quedan a `null` mediante el flujo existente.
- Seguridad y rendimiento: autorización exclusivamente server-side y sin reglas
  por email; no se añaden consultas, cargas de datasets, N+1, llamadas externas
  ni accesos Salesforce. Admin, Director, Viewer y los demás roles funcionales
  conservan la matriz previa.
- Validación: `ReportUserManagementTest` 6/6 (46 aserciones),
  `ReportAccessManagementTest` 9/9 (58), `StrategicReportNavigationTest` 7/7
  (119), `StockDashboardTest` 12/12 (118) y suite completa 985/985 (7.288),
  todas correctas. Pint focal sobre los seis PHP modificados y
  `git diff --check`, correctos. El Pint global falla por infracciones
  preexistentes en archivos ajenos al diff. `composer audit` informa cuatro
  avisos de severidad alta ya presentes en `league/commonmark` (DoS/XSS;
  corregidos en 2.9.1/2.10.0); no se actualizaron dependencias fuera de alcance.
  No se ejecutó `npm run build` porque no cambió ninguna fuente frontend.
- Acciones manuales: ninguna aparte del despliegue normal del código cuando sea
  aprobado. Riesgo pendiente: planificar por separado la actualización segura
  de `league/commonmark` y validar compatibilidad. No se hizo merge, push, PR,
  despliegue, creación de usuario ni escritura Salesforce.

## UX-1B - Autonomía CSS de Reservas / Ventas (2026-09-21)

### Resumen y alcance

- Reservas / Ventas deja de cargar
  `resources/css/reports/leads-dashboard.css`. La vista queda sustentada por el
  Design System, el Application Shell y
  `resources/css/reports/reservations-sales-dashboard.css`.
- No se modificó `leads-dashboard.css`, ningún controlador, servicio, modelo,
  ruta, middleware, permiso, payload, endpoint, fórmula, filtro funcional,
  caché ni integración Salesforce.
- Archivos fuente modificados:
  `resources/views/reports/reservations-sales/index.blade.php`,
  `resources/js/reports/reservations-sales-dashboard.js`,
  `resources/css/reports/reservations-sales-dashboard.css` y
  `tests/Feature/ReservationsSalesCommercialPerformanceTest.php`. También se
  actualizaron los dos bundles versionados de Reservas/Ventas,
  `public/build/manifest.json` y este handoff.

### Inventario legacy previo y decisión

| Selector / grupo | Clasificación | Decisión UX-1B |
|---|---|---|
| `.wrap` | Utility compartida del Application Shell | Se conserva: `app-shell.css` la consume para el layout principal; no depende de la regla homónima de Leads. |
| `.card` | Puramente visual | Retirada; `report-ui-card` o `report-ui-data-panel` cubren cada uso. |
| `.filters`, `.compact-filters` | Puramente visual / layout | Retiradas; se consumen `report-ui-filter-bar` y una variante local semántica para la búsqueda de comerciales. |
| `.filter-group` | Puramente visual | Retirada; `report-ui-field` cubre estructura y espaciado. |
| `.filter-actions` | Puramente visual | Retirada; sustituida por `report-ui-filter-bar__actions`. |
| `.filter-reset` | Puramente visual | Retirada; los botones usan únicamente las primitives `report-ui-button`. |
| `.tabs-main` | Puramente visual | Retirada; `report-ui-tabs` cubre el patrón. |
| `.main-tab` | Visual y hook JavaScript | Retirada; la presentación usa `report-ui-tab` y el hook es `data-report-tab`. |
| `.tab-panel` | Comportamiento estructural y hook JavaScript | Retirada; `data-report-panel` controla el conjunto y el CSS local explícita ocultación/activación. |
| `.kpis`, `.dashboard-kpis` | Puramente visual | Retiradas; `report-ui-kpi-strip` cubre el contenedor. |
| `.kpi`, `.kpi-copy`, `.kpi-label`, `.kpi-value`, `.kpi-hint` | Puramente visual, incluidas plantillas JS | Retiradas; el HTML dinámico usa directamente las subclases de `report-ui-kpi-strip`. |
| `.panel`, `.panel-title` | Puramente visual / estructura | Retiradas; `report-ui-data-panel` y sus subclases cubren el patrón. |
| `.table-wrap` | Comportamiento estructural de scroll | Retirada; `report-ui-data-panel__scroll` conserva overflow, altura máxima y foco, con límites locales para las tablas de Rendimiento. |
| `.num` | Utility visual | Retirada; sustituida en Blade y HTML dinámico por `report-ui-table__numeric`. |
| `.notice` | Puramente visual | Retirada; loading/empty consumen `report-ui-card` y `report-ui-empty-state`, manteniendo `reservations-message` para espaciado propio. |
| `.columns-menu` | Estructura y hook de click fuera | Renombrada a `.reservations-columns-menu`; el comportamiento usa `data-columns-menu`. |
| `.columns-popover` | Estructura específica | Renombrada a `.reservations-columns-popover` y definida íntegramente en el CSS del informe. |
| `.is-hidden` | Estado funcional compartido dentro del módulo | Se conserva y se define explícitamente bajo `.reservations-sales-report`, sin `!important`; se declara al final para vencer de forma determinista displays de variantes locales. |
| `.active`, `.is-active` | Estado funcional / visual de tabs | Se conservan como exige el contrato aprobado; no se usan para localizar nodos. |
| `.legacy-filter-control`, `.performance-filter-control` | Hooks JavaScript puros | Retirados; sustituidos por `data-filter-scope="standard"` y `data-filter-scope="performance"`. |
| `.period-strip`, `.period-card`, `.universe-definition-card` | Presentación específica de Reservas/Ventas | Se conservan, pero todas sus reglas necesarias están ahora en el CSS local; ya no heredan de Leads. |
| calidad, métricas, sorting y opciones de columnas | Presentación específica antes heredada parcialmente | Renombradas con prefijo `reservations-` y definidas localmente; sorting elimina su indicador mediante `data-sort-indicator`. |

No se encontró ninguna dependencia legacy que impida retirar completamente el
CSS de Leads. Las únicas coincidencias nominales restantes con selectores del
archivo legacy son estados con consumidor real, las tres clases específicas de
periodos y `.wrap`; todas tienen ahora un proveedor explícito en el Design
System, Application Shell o CSS propio del informe.

### Hooks y comportamiento preservado

- Hooks migrados: `.main-tab` → `data-report-tab`, `data-panel` →
  `data-report-panel-target`, `.tab-panel` → `data-report-panel`, controles de
  modo → `data-filter-scope`, `data-mode` → `data-filter-mode`,
  `.columns-menu` → `data-columns-menu` y `.sort-indicator` →
  `data-sort-indicator`.
- Las tabs siguen alternando `active` e `is-active`, conservan
  `aria-controls` y no introducen roles de tablist, `aria-current` ni un widget
  ARIA incompleto.
- Se conservaron los 60 IDs del HTML. El diff JavaScript no toca `fetchJson`,
  URLs, `URLSearchParams` ni `setParam`; no cambia el número ni contrato de las
  requests.
- Se mantienen scroll horizontal, altura máxima, cabeceras sticky mediante el
  modificador oficial, scroll superior sincronizado, sorting, selector de
  columnas, loading, empty, error, reintento y auditoría.

### CSS específico que permanece

- Layout raíz y panel activo del informe; mensajes, periodos y definición de
  universo; calidad de datos; acciones de auditoría KPI; altura/overflow de
  tablas; filtro compacto de comerciales; popovers de columnas; presentación
  de valor/porcentaje y sorting; orden del modo Rendimiento; objetivo;
  mensajes informativos/calidad/error; anchos de tablas, scroll superior,
  semáforos y ajustes móviles.
- Se eliminaron los overrides transitorios de UX-1A que neutralizaban inputs,
  selects, botones, tabs, KPI, paneles y tablas de Leads. No se añadió
  `!important`, selector global ni primitive duplicada.
- Correctivo final: se retiró el `max-width: 1600px` inefectivo de la raíz del
  informe. No se sustituyó por otra anchura; `.app-shell .wrap` continúa
  determinando `max-width: none`, por lo que la anchura efectiva no cambia.

### Seguridad, rendimiento y datos

- Sin cambios en autenticación, autorización, CSRF, sesiones, cookies,
  validación backend, permisos o exportaciones. La rama de permiso para
  Rendimiento comercial permanece intacta.
- El HTML dinámico existente mantiene `escapeHtml()`; no se añadió `innerHTML`
  nuevo con datos sin escapar, dependencia, listener duplicado,
  `MutationObserver`, polling, request, endpoint, consulta o llamada Salesforce.
- La hoja específica compilada baja respecto a UX-1A y el informe deja de
  solicitar el CSS legacy; no aumenta materialmente el coste frontend.
- Sin migraciones, variables de entorno ni cambios de base de datos.

### Validación ejecutada

- Precondiciones Git: rama
  `feature/ux-reservations-sales-remove-legacy`, worktree inicialmente limpio y
  UX-1A local `c3b6c3d` como `HEAD`; no se trabajó desde `main`.
- Baseline previo: el primer intento de la prueba focal no arrancó porque este
  worktree carecía de `vendor/autoload.php`. Se regeneró únicamente el autoload
  sobre el `vendor` ya presente con `composer dump-autoload --no-scripts`, sin
  descargar ni instalar dependencias. El baseline aprobado de UX-1A documentado
  en la sección anterior era 71 pruebas / 808 aserciones.
- `php artisan test tests/Feature/ReservationsSalesCommercialPerformanceTest.php`:
  71/71 pruebas y 814 aserciones, correcto.
- `php artisan test`: 982/982 pruebas y 7.237 aserciones, correcto; 281.051 ms.
- `vendor/bin/pint --test tests/Feature/ReservationsSalesCommercialPerformanceTest.php`:
  correcto mediante el mismo binario invocado con PHP de Herd.
- `composer validate --no-check-publish --strict`: correcto.
- `composer audit --locked --no-dev`: correcto, sin advisories.
- `node --check resources/js/reports/reservations-sales-dashboard.js`: correcto.
- `npm run build`: correcto con Vite 8.0.12, 15 módulos transformados y build
  final en 3,82 s. Se usó temporalmente un junction a las dependencias ya instaladas
  del checkout principal y se retiró después; no se instalaron paquetes.
- El build conserva los avisos ambientales conocidos de deprecación
  `module.register()` e imagen `/images/login-bg.jpg` resuelta en runtime.
- Bundles finales del módulo:
  `reservations-sales-dashboard-BjVL1ck3.css` y
  `reservations-sales-dashboard-DxqPdbxo.js`. Se retiraron sus dos versiones
  anteriores. El churn global `app-DzLCIK8P.css` → `app-CN9O6aR-.css` se
  descartó de forma específica y su manifest volvió a `HEAD`.
- `git diff --check`: correcto. Comprobaciones estáticas: ningún
  `!important`, selector global nuevo, clase legacy genérica en Blade/JS o
  cambio de IDs/requests.

### Acciones manuales y riesgos pendientes

- No hay migraciones, configuración ni limpieza de caché obligatoria. En el
  despliegue normal deben publicarse el manifest y los dos bundles nuevos.
- Riesgo residual exclusivamente visual: falta una pasada manual en navegador
  con datos representativos para usuario con/sin Rendimiento, cuatro tabs,
  custom period, filtros vacíos/con valores, loading/empty/error/reintento,
  objetivo disabled/habilitado/guardado, columnas, sorting, auditoría, mes
  provisional/cerrado, textos largos, portátil y móvil. Tests, contrato DOM,
  CSS compilado y scrolls están validados, pero no sustituyen esa inspección.
- `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian: no hay arquitectura,
  módulos, convenciones globales ni decisiones irreversibles nuevas.

## UX-1A - Migración visual de Reservas / Ventas al Design System (2026-09-18)

### Resumen y archivos

- Se migró presentacionalmente Reservas / Ventas al lenguaje visual compartido
  del Application Shell y SEO/Analytics. La vista adopta page header, tabs,
  filter bars, fields, controles, botones, KPI strips, data panels, section
  headers, tablas y empty/loading states del Design System existente.
- Archivos modificados: `resources/views/reports/reservations-sales/index.blade.php`,
  `resources/css/reports/reservations-sales-dashboard.css`,
  `resources/js/reports/reservations-sales-dashboard.js`,
  `tests/Feature/ReservationsSalesCommercialPerformanceTest.php`, los dos
  bundles de Reservas/Ventas y `public/build/manifest.json`, además de este
  handoff.
- `resources/css/reports/leads-dashboard.css` continúa en el `@vite` del informe.
  No se modificaron controladores, servicios, rutas, modelos, middleware,
  permisos, contratos API, fórmulas ni sincronizadores.

### Decisiones y contratos conservados

- Las primitives adoptadas son `report-ui-page-header`, `report-ui-tabs`,
  `report-ui-tab`, `report-ui-filter-bar`, `report-ui-field`, `report-ui-label`,
  `report-ui-input`, `report-ui-select`, `report-ui-button`,
  `report-ui-kpi-strip`, `report-ui-data-panel`, `report-ui-table`,
  `report-ui-table__numeric`, `report-ui-card` y `report-ui-badge`; los títulos
  de panel usan `<x-reports.ui.section-header>` y la cabecera usa
  `<x-reports.ui.page-header>`.
- Se conservaron sin renombrar todos los IDs. La comparación automatizada con
  `487eb6b` obtuvo cero IDs añadidos o retirados. También se conservan los hooks
  funcionales `.main-tab`, `.tab-panel`, `.legacy-filter-control`,
  `.performance-filter-control` e `.is-hidden`, con el mismo número de
  apariciones que en la base. La pestaña activa sincroniza ahora las clases
  legacy `active` y DS `is-active`, sin usar `aria-current` ni introducir roles
  o navegación de teclado nuevos. `aria-controls` conserva la asociación
  descriptiva con cada panel, sin cambiar qué carga cada pestaña.
- Los avisos de Rendimiento comercial conservan sus clases y significado. No se
  reutiliza `<x-reports.ui.status>` como decoración porque sus semáforos y notas
  no corresponden de forma directa a los cinco estados analíticos oficiales.
  Las notas informativa, de calidad y de error mantienen paletas locales y no
  consumen tokens `--report-ui-status-*`. Loading usa `report-ui-card`, mientras
  que `report-ui-empty-state` queda reservado al estado realmente vacío.
- Todas las cabeceras de las tablas que adoptan `report-ui-table`, incluida la
  tabla de auditoría construida dinámicamente, declaran `scope="col"` sin
  cambiar columnas, orden, textos, IDs o `data-column`.
- Se añadió una regresión focal pequeña para el contrato de primitives y hooks;
  no se introdujo un snapshot HTML.
- `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian: no hay arquitectura, módulo,
  convención transversal ni decisión irreversible nueva.

### Seguridad, datos y rendimiento

- No cambia autenticación, autorización, CSRF, sesiones, cookies, endpoints ni
  el control de acceso de Rendimiento comercial. La rama de Blade que oculta la
  pestaña y controles a usuarios sin permiso permanece intacta.
- El HTML dinámico existente conserva `escapeHtml()` y no se añadieron nuevas
  interpolaciones de datos sin escape. No se añadieron secretos, PII, llamadas
  HTTP, consultas, listeners globales, dependencias, CDN ni scripts externos.
- El diff JavaScript no modifica `fetchJson`, `URLSearchParams`, `setParam` ni
  los listeners de filtros. Solo añade clases de presentación/ARIA al cambio de
  pestaña y primitives al markup ya renderizado. No cambia caché, número de
  peticiones ni renderizados de datos.
- Las tablas anchas de Rendimiento, evolución y auditoría conservan sus anchos
  mínimos, alturas máximas, scroll horizontal y sincronización de scroll
  superior. Los contenedores de scroll reciben foco y nombre accesible.

### Validación ejecutada

- Verificación base previa: árbol limpio, rama
  `feature/ux-reservations-sales-design-system`, `HEAD` en `487eb6b`.
- `php artisan test tests/Feature/ReservationsSalesCommercialPerformanceTest.php`:
  71/71 pruebas y 808 aserciones, correcto.
- `php artisan test`: 982/982 pruebas y 7.231 aserciones, correcto; duración
  reportada de 532.308 ms.
- `php vendor/bin/pint --test tests/Feature/ReservationsSalesCommercialPerformanceTest.php`:
  correcto. Se usó la invocación explícita de PHP porque el wrapper directo no
  encontraba `php` en su `PATH`; el binario y modo de Pint son los mismos.
- `composer validate --no-check-publish --strict`: correcto.
- `composer audit --locked --no-dev`: correcto, sin advisories.
- `npm run build`: correcto con Vite 8.0.12, 15 módulos transformados y build en
  5,17 s. Conserva los avisos ambientales de deprecación `module.register()` e
  imagen `/images/login-bg.jpg` resuelta en runtime.
- Bundles finales: `reservations-sales-dashboard-D07LQtal.css` y
  `reservations-sales-dashboard-kuug831T.js`. Los bundles anteriores
  `reservations-sales-dashboard-DX5Bsl6G.css` y
  `reservations-sales-dashboard-4W-i5lqI.js` se retiraron porque el manifest ya
  no los referencia.
- El churn ajeno `app-DzLCIK8P.css` → `app-CN9O6aR-.css` se descartó de forma
  específica: el asset global y su entrada de manifest coinciden con `HEAD`.
  No cambió ningún asset de otro módulo.
- `node --check resources/js/reports/reservations-sales-dashboard.js`: correcto.
- Comprobación estática CSS: 65 llaves de apertura/cierre, ningún `!important`,
  token inexistente o selector global prohibido; correcto.
- Comparación de IDs/hooks y revisión de URLs/parámetros de `fetch`: correcto.
- Comprobación de cabeceras: ningún `<th>` de tablas DS sin `scope="col"`.
- `git diff --check`: correcto tras el build y saneamiento de assets.

### Acciones manuales y riesgos pendientes

- Antes de integrar, completar la validación visual en navegador con usuario
  sin/con permiso, cuatro pestañas,
  mes cerrado/actual provisional, loading/error/reintento/empty, columnas,
  filtros, objetivo disabled, viewport estrecho, scroll horizontal y consola
  limpia. Las pruebas y el build están completos, pero esta revisión final no
  sustituye esa inspección visual con datos representativos.
- Riesgo visual residual: `leads-dashboard.css` conserva selectores legacy
  genéricos. UX-1A los neutraliza de forma acotada bajo
  `.reservations-sales-report`, pero la validación visual debe confirmar la
  cascada real tras compilar assets.
- Propuesta UX-1B basada en el inventario real: sustituir primero los hooks DOM
  de `.main-tab`, `.tab-panel`, `.legacy-filter-control` y
  `.performance-filter-control` por atributos `data-*` explícitos; después
  retirar de este informe las clases visuales legacy `.wrap`, `.filters`,
  `.card`, `.filter-group`, `.filter-actions`, `.filter-reset`, `.tabs-main`,
  `.kpis`, `.dashboard-kpis`, `.kpi`, `.kpi-copy`, `.kpi-label`, `.kpi-value`,
  `.kpi-hint`, `.panel`, `.panel-title`, `.table-wrap`, `.num`, `.notice` y
  `.compact-filters`. Mantener `.is-hidden` hasta acordar una utility compartida
  y conservar las clases específicas `performance-*`, `data-quality-*` y de
  scroll/columnas mientras sigan aportando comportamiento o layout propio.
  Solo tras esa caracterización y validación se debe retirar
  `leads-dashboard.css` del `@vite` de Reservas/Ventas.

## Tarea 4 - Último mes cerrado y resultado provisional (2026-09-14)

- Rendimiento comercial calcula una sola vez en Blade el mes actual y el último
  mes natural cerrado de `Europe/Madrid`. El segundo es valor inicial y de
  reset; el primero se entrega como metadata descriptiva al JavaScript, sin
  consultar el reloj del navegador ni añadir endpoints.
- El mes actual sigue seleccionable. Tras una respuesta correcta para ese mes,
  la UI muestra `Mes en curso · Resultado provisional` y explica que actividad
  acumulada, objetivo mensual completo, cumplimiento y semáforo no se
  prorratean. El aviso se limpia durante loading/error y no aparece para meses
  cerrados. No cambian cache V4, filtros, auditoría, funnel, universo, calidad,
  ranking, equipo, objetivos ni umbrales.
- Pruebas temporales congelan septiembre de 2026, el primer día de octubre y el
  cambio de año de enero de 2027; además prueban 9/18 = 50 % y semáforo rojo en
  mes actual sin prorrateo. Validación final real: suite focal 72/72 pruebas,
  798 aserciones; Pint del test, `node --check`, `npm run build` y `composer
  audit --locked --no-dev` correctos/sin advisories. El churn de `app.css` del
  build se descartó específicamente tras comprobar que su fuente no cambió.

## Tarea 3 - Resiliencia de filtros y auditoría de Rendimiento comercial (2026-09-14)

- La base de `CommercialPerformanceDatasetService` pasa a
  `reservas-ventas-commercial-performance-base-v4`. Solo persiste arrays y
  escalares; `rowsByMonth` ya no contiene Collections y presentación las crea
  después del cache hit. Se conserva `cache.serializable_classes=false`, TTL de
  10 minutos, lock y versionadores. Las entradas V3 no se borran: expiran de
  forma natural.
- `data_quality` se acumula por mes: atribución no resuelta, conflictos
  duplicados y de margen, histórico no certificable, cronología inválida de
  cancelación, cambios organizativos y conteos observed/bootstrap. El payload
  publica solo el mes seleccionado; `data_incident` permanece separado y
  reconciliable.
- Auditoría acepta Zona, Delegación y Comercial, filtra la atribución resuelta
  en ese orden antes de sort/paginación, y conserva incidencias sin comercial
  cuando no hay filtro organizativo. La UI envía los tres filtros. Durante la
  carga borra la presentación anterior; ante fallo muestra un mensaje seguro y
  permite reintentar con los filtros actuales. El texto de auditoría ya no
  afirma erróneamente que los nombres de responsables no sean PII.
- Validación real: `ReservationsSalesCommercialPerformanceTest` y
  `CommercialPerformanceMonthlyRosterServiceTest`, 68/68 pruebas, 766
  aserciones; Pint focal de dataset, auditoría, request de auditoría y test,
  correcto; `node --check resources/js/reports/reservations-sales-dashboard.js`,
  correcto; `npm run build`, correcto; `composer audit --locked --no-dev`, sin
  advisories. Vite volvió a generar el hash global de `app.css` a causa del
  entorno local; se restauró exclusivamente `app-DzLCIK8P.css` y solo se
  conserva el bundle nuevo de Rendimiento comercial. `git diff --check`,
  correcto.
- Las cifras productivas de Incidencia de datos (por ejemplo Leads/Opportunities
  no atribuibles) no se verificaron ni se reasignaron desde tests locales.
- Correctivo posterior de integridad: `performanceTarget` y Guardar arrancan y
  permanecen deshabilitados durante carga/error; el valor se vacía y solo se
  habilitan tras una respuesta válida con objetivo entero positivo. El guard de
  guardado bloquea además controles deshabilitados o valores inválidos, evitando
  que un objetivo visualmente antiguo se persista para otro mes. Validación:
  69/69 pruebas focales, 774 aserciones; Pint del test, `node --check` y build
  Vite correctos. El churn global de `app.css` del build se descartó de forma
  específica.

## Universo evaluable de Rendimiento comercial (2026-09-11)

- Tarea 2: la evaluabilidad final se calcula tras agregar contadores. Requiere
  identidad, actividad real (Lead, Opportunity, reserva total, venta válida o
  caída) y snapshot mensual `observed`/`bootstrap_approved`. Cancelación aislada,
  margen y roster no activan objetivo ni ranking.
- Los comerciales certificados sin actividad quedan fuera de tabla, filtro,
  objetivo, ranking, equipo y cumplimiento global; las filas con actividad e
  histórico no certificable siguen visibles como `No evaluable`. Incidencia de
  datos se expone separada de la tabla y conserva sus métricas reconciliables.
- Equipo y ranking se calculan en memoria después de Zona/Delegación y antes de
  Comercial. El equipo se agrupa por delegación y contiene solo evaluables. El
  bloque `universe` incluye tamaño, exclusiones, objetivo global y cumplimiento
  global; Comercial no lo recalcula.
- Auditoría: `monthly_evaluable`, estado y objetivo se derivan una vez del
  comercial mensual, no de `counted_in_metric` de la fila. Por tanto, un evento
  deduplicado puede conservar `counted_in_metric=false` y seguir siendo
  evaluable; `data_incident` publica objetivo y cumplimiento como `null`.
- Se versionó la base cacheada a
  `reservas-ventas-commercial-performance-base-v3`; TTL, lock y versionadores
  O(1) se mantienen. No hay migraciones, dependencias, llamadas Salesforce ni
  cambios de rutas/controladores.
- Archivos modificados: dataset, roster, auditoría, JS/Blade de Reservas/Ventas,
  tests focales y documentación de Reservas/Ventas, decisiones, contexto y este
  handoff. Validación final real: suite focal (`ReservationsSalesCommercialPerformanceTest`
  y `CommercialPerformanceMonthlyRosterServiceTest`) 65/65 pruebas, 554
  aserciones y 0 fallos; Pint focal sobre los cinco PHP modificado, correcto;
  `git diff --check`, correcto y staging vacío antes del checkpoint. `node --check`
  y el build Vite se ejecutaron correctamente durante el cierre. El audit de
  Composer previo (`composer audit --locked --no-dev`) no informó advisories y
  `composer.json`/`composer.lock` siguen sin cambios. El hash global de
  `resources/css/app.css` generado por las vistas compiladas locales se descartó
  específicamente: se restauró `app-DzLCIK8P.css` y el manifest conserva esa
  referencia; solo cambia el bundle de Reservas/Ventas.

## Semántica de funnel en Rendimiento comercial (2026-09-10)

- Se distinguen Reservas totales, Reservas vivas, Ventas válidas, Reservas
  caídas y Ventas caídas. La caída depende del snapshot actual de Opportunity,
  es excluyente (Venta caída prevalece) y conserva deduplicación por
  vehículo+fecha y la exclusión lifecycle de Opportunities eliminadas.
- El cumplimiento y semáforo usan `reservations_valid_for_objective`: reservas
  con fecha en el mes cuya Opportunity no está actualmente perdida. Las ventas
  válidas siguen imputándose a su fecha de firma; por ello no se suman para
  reconstruir cumplimiento.
- Venta caída usa `reservation_date` como ancla y, si no existe, `cv_signed_date`.
  La auditoría expone la clasificación, contribución a cumplimiento y el caso
  `reservation_not_demonstrated`, sin consultar Salesforce ni crear tablas.
- Validado finalmente: `ReservationsSalesCommercialPerformanceTest`, 57 passed
  y 509 assertions; regresiones de rendimiento, presencia/reconciliación
  lifecycle y CampaignCommands, 98 passed y 739 assertions. Pint focal sobre
  `CommercialPerformanceDatasetService` y
  `CommercialPerformanceAuditService`, correcto. `composer audit --locked
  --no-dev` correcto y sin advisories. El build Vite final fue correcto. La suite completa sigue pendiente
  de CI por el límite PHP local de 120 s dentro de Laravel/Composer antes de
  emitir resultados; no se atribuye a una regresión funcional de esta rama.
- Política final de duplicados: si un grupo lógico tiene clasificación de funnel
  contradictoria se atribuye a Incidencia de datos; solo conserva la métrica
  demostrable y no aplica precedencia arbitraria. Para firmas, el conflicto se
  identifica por vehículo + `cv_signed_date`, mientras `sales_dropped` conserva
  su imputación por `reservation_date` cuando existe. Las métricas derivadas,
  como `sales_signed_reference`, no vuelven a incrementar incidencias ni conflictos.
  Un conflicto firmado válido/perdido invalida también la reserva demostrada
  para cumplimiento, incluso si `cv_signed_date` cae fuera del mes consultado.
  La auditoría propaga esa misma identidad de firma a las filas emitidas por
  reserva o por Venta caída, para no contar una caída cross-month que el dataset
  ya excluyó por conflicto.
- La clave de firma solo propaga el conflicto: no sustituye la deduplicación por
  `event_type` y fecha. Las Opportunities conservan su propia contabilización,
  las Reservas mantienen su representante demostrable y las categorías de venta
  conflictivas quedan excluidas.

## Rendimiento de Rendimiento comercial (2026-09-08)

- La base pesada de `CommercialPerformanceDatasetService` se cachea por mes y
  por tres versiones O(1): Leads, Reservas/Ventas y Rendimiento comercial. Los
  filtros Zona, Delegación y Comercial se aplican después en memoria; Comercial
  conserva su condición de filtro de display y no altera el ranking/equipo.
- En producción el store de caché por defecto es `file` (`FileStore`),
  compatible con `Cache::lock` sin Redis ni dependencias nuevas. El miss
  verifica caché antes y después de un lock de 30 segundos, con espera máxima
  de 10 segundos; solo entonces construye y hace `Cache::put`. `block()` libera
  el lock ante retorno o excepción. FileStore coordina procesos que comparten
  filesystem; si se escala a contenedores con almacenamiento no compartido,
  caché y lock deberán migrar conjuntamente a un backend distribuido.
- Se eliminó el versionado por `count`/`max`/`sum` de tablas. La actualización
  del objetivo incrementa la versión específica, mientras que los syncs y la
  reconciliación de Opportunities ya incrementan los versionadores reutilizados.
- Leads materializados se agregan en SQL por mes/responsable efectivo; los
  registros legacy con `record_type_normalized` nulo mantienen el fallback PHP
  anterior para no cambiar el universo. No se añadieron índices ni llamadas
  Salesforce desde HTTP.
- Producción, ventana junio--septiembre: 56.207 Leads por
  `fecha_asignacion`; 41.848 son elegibles materializados. Hay 11 filas con
  `record_type_normalized` nulo, todas Tasación, por lo que no pertenecen al
  universo del informe. El `EXPLAIN` del agregado SQL usa
  `type=range`, `key=sf_leads_asign_idx`, 30.720 filas estimadas,
  `filtered` aproximado del 26 % y
  `Extra=Using index condition; Using where; Using temporary`. No se añade un
  índice nuevo: la evidencia no lo justifica.
- Tiempos medidos del agregado SQL de Leads: junio 444,57 ms; julio 346,59 ms;
  agosto 235,42 ms; septiembre 88,91 ms; total aproximado 1.115,49 ms. No se
  implementa warming en esta PR; tras el despliegue se medirán el cold path y
  los cache hits del endpoint completo antes de decidirlo.
- Corrección posterior de calidad: el agregado SQL de Leads pasa el tamaño del
  grupo a `attribution`, para que `unresolved_attribution_events` y
  `uncertified_historical_events` sigan contando Leads/eventos y no grupos.
  Opportunities, cancelaciones y el fallback legacy conservan el peso por
  defecto de un evento.
- Validación final: `ReservationsSalesCommercialPerformanceTest` 40 passed,
  367 assertions; `CampaignCommandsTest` 19 passed, 92 assertions; y
  reconciliación de presencia de Opportunities 11 passed, 51 assertions. La
  suite completa obtuvo 944 passed; un benchmark de Stock falló una vez por
  22,56 s frente al límite de 20 s, pero pasó aislado después en 18,70 s. Se
  documenta como variabilidad ambiental conocida, no como regresión de esta
  rama.
- Pint limitado sobre
  `CommercialPerformanceDatasetService.php` y
  `ReservationsSalesCommercialPerformanceTest.php`, correcto. `composer audit
  --locked --no-dev` no detectó advisories y `git diff --check` fue correcto.

## Comparativa de equipo en Rendimiento comercial (2026-09-07)

- Tarea: se sustituyeron los cinco campos de comparación `delegation_*` sin
  consumidor real por nueve campos `team_*`/`*_vs_team_pp`. La referencia usa
  una sola población: `ranking_eligible=true` después de Zona/Delegación y
  antes de Comercial. Los ratios se agregan por contadores y las diferencias se
  calculan sin usar ratios redondeados; las filas no evaluables devuelven `null`.
- Archivos modificados: `CommercialPerformanceDatasetService`, el test feature
  de Rendimiento comercial, Blade, JavaScript y esta documentación.
- UI: se añadieron cinco columnas opcionales, no visibles por defecto, al
  selector persistente `reservationsSalesCommercialPerformanceColumnsV1`:
  Media equipo, Desviación reservas y los tres ratios frente al equipo. Usan un
  decimal español, `pp` y `N/D`; no alteran el semáforo.
- Correctivo posterior: el signo de las diferencias se decide después de
  redondear a una decimal, por lo que valores entre `-0,05` y `0,05` se
  presentan como `0,0`, sin signo. El helper de fixtures usa bucles `for`
  seguros cuando Leads u Opportunities valen cero.
- Base de datos/configuración: sin migraciones, backfill, endpoint, permisos,
  consultas Salesforce ni variables de entorno. El objetivo por defecto sigue
  siendo 18 y permanece editable.
- Seguridad/rendimiento: conserva la autorización Administrador/Dirección y no
  expone datos nuevos; los agregados se calculan una vez en memoria sobre el
  mismo Collection del ranking, sin N+1.
- Pruebas: se añadieron comprobaciones Ana/Bea para la agregación global,
  Zona, Delegación, intersección Zona+Delegación y Comercial, además del
  contrato de no evaluación y de `DEFAULT_RESERVATIONS_TARGET === 18`. El
  análisis sintáctico JavaScript con Node fue correcto. 
- Validación final:
  - suite completa: 926 tests, 6.663 aserciones, correcta;
  - composer audit --locked --no-dev: sin vulnerabilidades;
  - Pint limitado sobre PHP modificado: correcto;
  - build Vite: correcto;
  - git diff --check: correcto;
  - CI del PR: correcto.
- No quedan validaciones de runtime pendientes para esta implementación.

## Segunda iteración de Rendimiento comercial (2026-08-27)

- Bootstrap: `CommercialDelegationSnapshotService` materializa, de forma
  idempotente, un intervalo cerrado desde `2026-04-01 00:00 Europe/Madrid` hasta
  la primera observación fiable. Usa `business_bootstrap_2026_04`, no modifica
  observaciones reales y excluye IDs sin dimensiones o con historia previa
  contradictoria; este último caso abre `commercial_bootstrap_conflict` para
  conservar la incidencia. La réplica local inspeccionada tenía 0 snapshots, por lo que
  no existían usuarios locales bootstrapables ni IDs que clasificar sin ejecutar
  el sync Salesforce (prohibido en esta tarea). `captureCurrentUsers()` ya no
  invoca esta operación: el comando solo la ejecuta tras la captura observada
  cuando recibe `--bootstrap-performance-history`. El scheduler cada 15 minutos
  conserva `--days=2` sin la opción, por lo que altas posteriores no se
  retroatribuyen a abril. La reejecución explícita también está protegida: la
  cohorte inicial exige que el primer snapshot observado del usuario coincida
  exactamente con el mínimo `observed_from` global. Los usuarios posteriores
  se devuelven en `not_initial_cohort`; una observación inicial incompleta no se
  rellena usando otra posterior.
- Organización: bootstrap y observación son asignaciones evaluables y quedan
  diferenciados en `delegation_status`; los huecos/cambios son
  `not_certifiable`. Un cambio observado cierra/abre intervalos y genera una
  alerta `commercial_organisation_change` de severidad `low`, deduplicada por
  ID técnico, instante y dimensiones. Un cambio dentro del mes conserva la fila
  individual, excluye ranking y muestra una nota ámbar.
- Auditoría/calidad: cada evento conserva `delegation_certified` por
  compatibilidad y añade `delegation_status` (`observed`,
  `bootstrap_approved`, `not_certifiable`) y `delegation_issue`. La UI muestra
  Observada, Bootstrap aprobado o No certificable. El payload separa las fechas
  `delegation_history_evaluable_from`, `delegation_history_observed_from` y
  `delegation_history_bootstrap_from`; el nombre legacy se conserva sin usarlo
  para presentar el bootstrap como certificación Salesforce.
- Filtros: Comercial parte de todas las identidades comerciales válidas del mes,
  incluso sin delegación evaluable. Zona/Delegación solo parten de observación o
  bootstrap. No cambian los controles compartidos ni los datasets legacy.
- Cancelaciones: la inspección local contó 382 transiciones (291 `valid`, 80
  `opportunity_not_local`, 7 `reservation_not_demonstrated`, 3
  `reservation_after_transition` y 1 `previous_stage_not_demonstrated`). Había
  cuatro intervalos no certificados con 81 dependencias y uno certificado. La
  UI muestra `N/D` para null y reserva 0 a períodos cubiertos.
- Resolución por ID: History solicita solo Opportunities ausentes en chunks de
  100 mediante `SalesforceOpportunitySyncService::syncBySalesforceIds()`, que
  comparte SELECT, retry del email opcional, resolución de Lead y persistencia
  canónica. Recarga y reclasifica en el mismo run; los IDs no devueltos siguen
  como dependencia auditable.
- UI: se retiraron todas las medias de delegación; 11 columnas son visibles por
  defecto y Semáforo/Comercial son obligatorias. Las preferencias opcionales
  usan `reservationsSalesCommercialPerformanceColumnsV1`. Margen incluye ayuda,
  Evolución localiza el mes al español, los avisos separan información/calidad/
  error, la auditoría crea su tabla solo tras carga manual y se invalida al
  cambiar filtros. Las tres tablas anchas sincronizan scroll superior e inferior.
- Base de datos/configuración: sin migraciones, backfills, Salesforce ni cambios
  de entorno. No se alteró ningún snapshot local.
- Seguridad/rendimiento: no hay PII de cliente en alertas, IDs SOQL escapados,
  lotes acotados, ninguna red desde HTTP y ninguna petición nueva al cambiar
  columnas. Se mantienen autorización, CSRF y contratos existentes.
- Validación final de cohorte: snapshots/roster/comando 10/10 (74 aserciones);
  Rendimiento/CampaignCommands/Opportunity/History 61/61 (470); consumidores
  transversales de Leads, Comisiones, Area Manager y Llamadas 66/66 (474);
  suite completa 700/700 (5.267). Pint correcto y limitado a los cuatro PHP
  modificados en este correctivo. `composer audit --locked --no-dev` sin
  advisories. No se repitió Vite porque no cambió frontend: el último build
  aprobado permanece vigente y el manifest referencia únicamente los bundles
  `reservations-sales-dashboard-DX5Bsl6G.css` y
  `reservations-sales-dashboard-BXx1OBp9.js`. Los dos anteriores del módulo se
  eliminaron y los bundles de módulos ajenos generados por Vite se restauraron.
  La validación local en navegador confirmó la carga lazy de 8.011 eventos, el
  texto visible `No certificable · Cobertura incompleta` y cero errores de consola;
  las etiquetas Observada y Bootstrap aprobado están cubiertas por pruebas con
  snapshots controlados, sin modificar la BD local.
- Despliegue: revisar/aprobar todas las migraciones pendientes; ejecutar una vez
  `salesforce:sync-monthly-commercial --days=2 --bootstrap-performance-history`,
  conciliar observados/creados/omitidos/conflictos y dejar después el scheduler
  sin opción. Ejecutar rangos mensuales contiguos desde abril con `--to` exclusivo, medir filas,
  duración y llamadas, y validar por mes transiciones/calidad/cobertura antes de
  continuar. La recuperación por ID evita ampliar fechas a ciegas.
- Riesgos: la retención de OpportunityHistory y primeras filas sin etapa previa
  pueden impedir certificar meses; un usuario solo puede bootstrapearse después
  de existir una primera observación normalizada y no contradictoria.

## Aislamiento CI de salesforce:sync-opportunities (2026-08-27)

- Causa: `CampaignCommandsTest` mockeaba usuarios y Opportunities, pero no el
  nuevo `SalesforceOpportunityHistorySyncService`; el container resolvía el
  servicio real y el comando terminaba en FAILURE al intentar Salesforce.
- Corrección exclusivamente de test: History espera una llamada con
  `2026-01-01` / `2026-02-01`, devuelve el contrato neutro completo y se valida
  su salida. Opportunity espera además el tercer argumento `modified=false`.
- Seguridad/producción: sin credenciales, conexiones externas, migraciones,
  backfills ni cambios en comandos, servicios, workflows o lógica funcional.
- Validación: caso focal 1/1 (9 aserciones), `CampaignCommandsTest` 18/18 (81),
  Rendimiento 29/29 (246), HistorySync 4/4 (32), OpportunitySync 4/4 (48) y
  suite CI completa 687/687 (5.154). Pint se limitó al test modificado.

## Comisión de Dirección Comercial en Area Manager (2026-08-26)

- Tarea: se restaura la comisión de Oscar Ortega como el 40 % de la suma de los
  `final_total` de todos los Area Managers globales, redondeada a dos decimales.
- Identidad: Salesforce User ID funcional confirmado `0057R00000B2SGg`; el nombre
  `Oscar Ortega` es solo presentación. El usuario no estaba presente en la réplica
  local durante la comprobación de solo lectura, por lo que no se inventó otra
  identidad ni se bloqueó el cálculo.
- Diseño: `AreaManagerCommissionDashboardService` publica `commercial_director`
  solo en el dataset global. Front, XLSX y snapshot definitivo consumen ese dato;
  los builds por zona lo dejan en nulo y nunca calculan un Oscar parcial.
- Base de datos/configuración: sin migraciones, esquema, variables de entorno,
  rutas, permisos ni configuración administrativa nueva. No se modifican
  snapshots definitivos existentes.
- Seguridad/rendimiento: identidad por ID estable, sin exposición en vistas por
  zona, consultas adicionales, llamadas externas ni segundo build.
- Pruebas: cálculo 1.000 + 2.000 + 3.000 + 4.000 = 10.000 EUR y comisión de 4.000
  EUR; identidad, front global, restricción por zona, XLSX, snapshot y reapertura.
  Focalizadas: `area_manager` 19/19 (111 aserciones),
  `CommercialCommissionDashboardTest` 50/50 (398 aserciones) y
  `CommissionMonthClosureTest` 9/9 (72 aserciones). Suite completa: 687/687
  (5.152 aserciones). Pint y compilación Blade correctos.
- Acciones manuales: ninguna. No requiere migración, backfill ni sincronización.

## Rendimiento comercial en Reservas / Ventas (2026-08-25)

- Correctivo MySQL/UI 26/08: la migración evita los nombres automáticos de 72 y
  69 caracteres mediante `commercial_perf_target_updated_user_fk` y
  `sf_opp_stage_history_uq`. En `informes_local` estaba Pending y solo existía
  `commercial_performance_monthly_targets` parcial, sin índices/FK y con una fila
  local; se eliminó exclusivamente esa tabla y `php artisan migrate` terminó en
  batch 3. `SHOW CREATE TABLE` acredita FK `SET NULL`, UNIQUE e índices finales.
- Filtros: se retiró el bloque interno de Rendimiento. `zone`,
  `commercialDelegation` y `commercial` son controles físicos compartidos; el
  modo activo muestra controles legacy o mes/objetivo y despacha una sola carga.
  Cambios de universo limpian opciones inválidas y realizan una única recarga
  correctiva. Limpiar Rendimiento no altera el objetivo mensual.

- Revisión de integridad 26/08: el mes actual usa el último cutoff diario
  capturado al comenzar el sync, no `now()`; consultas e intervalos se recortan
  a ese instante y el dashboard nunca lo hace avanzar. El payload y la UI
  muestran corte fuente y continuidad certificada. Meses cerrados siguen
  exigiendo el mes completo y cualquier hueco anterior al cutoff deja N/A.
- Dependencias históricas: `reservation_date` NULL se preserva. Una candidata
  cuya Opportunity no está local queda persistida como `opportunity_not_local`;
  su intervalo guarda `unresolved_dependencies`, queda
  `is_kpi_certified=false` y nunca puede producir cancelaciones cero. El
  backfill debe abarcar también la cohorte de reservas anterior y repetir los
  intervalos pendientes tras resolver dependencias.
- Una candidata Cerrada Perdida sin etapa previa se persiste como
  `previous_stage_not_demonstrated` y bloquea el KPI. Si la etapa previa ya era
  Cerrada Perdida se clasifica como permanencia, no como transición ni bloqueo.
  La deuda actual sale de transiciones aún pendientes: intervalos antiguos no
  mantienen deuda después de una reejecución certificada que resuelve la calidad.
- Elegibilidad: el sync de usuarios refresca por ID solo usuarios locales
  relevantes/snapshots abiertos que hayan salido del filtro comercial. Mantiene
  `IsActive` real y cierra el snapshot por inactividad o pérdida de perfil, sin
  cambiar reglas de Leads, Comisiones, Llamadas ni Area Manager.
- El roster histórico carga la identidad desde `salesforce_users` cuando un
  snapshot solapa el período, aunque el perfil actual sea Marketing u otro no
  comercial. El usuario conserva actividad certificada pasada y no reaparece
  como miembro cero después del cierre del snapshot.
- Cumplimiento agregado: resumen y evolución suman los objetivos individuales
  de las filas comerciales incluidas por filtros. `Incidencia de datos` conserva
  eventos operativos cuando corresponde, pero objetivo, cumplimiento, semáforo
  y ranking son NULL. Owners API/Administrador/Marketing/Area Manager sin
  pertenencia demostrable usan esa incidencia y quedan auditados como
  `non_commercial_responsible` en todos los tipos de hito.
- Benchmark Stock comparado en condiciones equivalentes contra el worktree
  detached `5359646`: caso exacto aislado 6,311 s en working tree y 6,348 s en
  baseline, ambos por debajo de 20 s. Los fallos anteriores de 25–40 s se
  atribuyen a variabilidad ambiental, sin cambios en Stock ni en su umbral.
- Encoding real: no aparecen los tokens sospechosos indicados por revisión ni
  mojibake añadido en el diff de
  `app/`, `resources/`, `routes/`, `docs/` o `tests/`. Secuencias antiguas en
  documentación/tests ajenos no se modificaron. Los próximos patches deben
  exportarse preservando UTF-8.
- Auditoría y UI: todas las ventanas usan `>= start` y `< end`; el límite exacto
  del mes siguiente queda excluido. La UI explicita disponibilidad y cutoff de
  cancelaciones, y el asset versionado/manifest corresponde al JS actual.

- Tarea: pestaña funcional mensual solo para Administrador/Dirección, con
  Leads, Opportunities, reservas totales/activas, ventas, cancelaciones,
  objetivos, semáforo, medias de delegación, margen, ranking y cuatro meses de
  evolución. Las pestañas legacy conservan su cohorte y UI.
- Investigación Salesforce read-only: `OpportunityFieldHistory` devolvió cero;
  `OpportunityHistory` devolvió 500 filas recientes y diez cancelaciones
  reservadas en la muestra. Cinco secuencias completas acreditaron transiciones
  reales, incluida una reapertura con dos cancelaciones. La delegación de
  Opportunity es fórmula de `Owner.USR_SEL_Delegacion__c`; `UserFieldHistory` no
  está disponible y no hubo tracking útil de delegación.
- Integridad sénior: una fila por Salesforce User ID/mes. Huecos o cambios de
  delegación no duplican objetivo; conservan actividad individual y deshabilitan
  media/ranking. El roster certificado incluye ceros y participa en equipo.
- Cancelación solo desde transición persistida, con
  `reservation_date <= transitioned_at`; cronologías inválidas quedan auditadas.
  Cobertura continua se acredita en intervalos de sync: uncovered/partial es N/A.
- Persistencia: migración aditiva `2026_08_25_120000` crea objetivos congelados,
  snapshots con único abierto, transiciones de Stage e intervalos de cobertura; añade
  `salesforce_last_modified_at` indexado a Opportunities.
- Seguridad: dataset, auditoría GET y objetivo PUT autorizan servidor a
  Admin/Director; PUT valida CSRF, mes e integer >0. La auditoría paginada
  excluye PII de cliente y no se consulta Salesforce en HTTP.
- Rendimiento: ingesta incremental diaria por `LastModifiedDate`, agregación en
  batch de cuatro meses, sin query por comercial/mes, medias calculadas una vez
  por delegación y caché versionada por todas las fuentes/configuración.
- Scheduler: 07:10 Europe/Madrid, fuera de Campañas/Stock/SEO, comando
  `salesforce:sync-opportunities --days=2 --modified`.
- Verificación final del correctivo MySQL/UI 26/08: específicas de Rendimiento y
  filtros legacy 48/434 y transversales 59/428, correctas. La suite ejecutó 685
  pruebas y 5.123 aserciones: 684 pasaron y falló solo el benchmark Stock por
  latencia ambiental (63,02 s global; 29,51 s y 21,34 s aislado), sin modificar
  Stock ni su umbral; el comparativo controlado previo sigue siendo 6,311 s
  actual y 6,348 s base. Pint se limitó a la migración y al test PHP modificados.
  `composer audit --locked --no-dev` quedó limpio y el build Vite temporal pasó;
  solo se publicaron CSS/JS de Reservas/Ventas y sus entradas del manifest. Se
  ejecutó únicamente la migración local autorizada; no hubo Salesforce ni
  backfills.
- Despliegue: revisar `migrate:status`, enumerar/aprobar todas las pendientes y
  no ejecutar `migrate --force` antes. Backfill corto por `--from/--to`, con
  inicio suficientemente anterior para incluir las reservas de cancelaciones
  posteriores; medir filas/duración/llamadas, revisar dependencias no resueltas,
  repetir intervalos afectados y ampliar por lotes. No ejecutar `--fresh`.
- Riesgo: solo pueden certificarse delegaciones desde el primer snapshot y
  cancelaciones dentro de la retención disponible de OpportunityHistory.

## Presentacion financiera de Irene y Nuria (2026-08-24)

- Tarea: ajuste exclusivamente visual del cuadro `Irene y Nuria` en la pestaña
  Financieros. `Comision final` pasa a la segunda columna y se recuperan como
  contexto importe total, importe financiado, porcentaje financiado,
  rentabilidad, garantia y porcentaje de garantias.
- Decision: se reutilizan directamente las metricas existentes de `summary_rows`;
  no se modifican servicios, formulas, conciliacion, sincronizacion ni mappings.
  Los bloques 1, 2 y 3 siguen sin mostrarse ni aplicarse a Irene/Nuria, cuya regla
  exclusiva permanece en comision neta por 0,50%.
- Archivos: Blade financiero, prueba feature de Comisiones y este handoff.
- Base de datos/configuracion: sin migraciones, variables de entorno ni cambios de
  configuracion.
- Seguridad/rendimiento: sin cambios de autorizacion, consultas o volumen del
  payload; solo se presentan campos agregados ya calculados.
- Pruebas: la prueba focalizada valida el contrato y orden de las 13 columnas, los
  valores informativos formateados y que las tres comisiones estandar permanecen
  en cero. Las verificaciones completas de esta tarea se detallan en la entrega.
- Acciones manuales: ninguna. No requiere sincronizacion Salesforce.

## Auditoria y correccion de Financieros (2026-08-24)

- Tarea: se concilio julio de 2026 por `Opportunity.Id` contra Salesforce y se
  corrigieron la frescura de la replica, la resolucion del responsable financiero,
  la regla exclusiva de Irene/Nuria y la presentacion auditable por delegacion.
- Causa raiz: Salesforce rechazaba `Account.AC_C_EMA_email__c`, un campo opcional;
  el error sanitizado impedia activar el fallback y dejaba la replica incompleta.
  Tras reintentar una vez sin ese campo, el sync acotado guardo julio completo.
  Ademas, Irene/Nuria estaban asociadas al OwnerId comercial en lugar de a su
  zona financiera.
- Conciliacion: la SOQL de contraste Salesforce y la replica local contienen los
  mismos 680 IDs, con 0 ausentes, 0 extras y 0 diferencias en
  comision/descuento. Totales: 12.085.921,06 EUR de importe total,
  5.064.691,00 EUR financiado, 718.638,40 EUR de comision financiera,
  27.086,00 EUR de descuento y 243.080,00 EUR de garantia. Los 29 Sin Zona/General
  aportan cero a comision y descuento y quedan fuera de responsables.
- Resultado: Carlos 4.791,84 EUR; Cristina 1.350,77 EUR; Irene Simon 352,68 EUR
  sobre Alicante/Paterna; Nuria Moracho 149,03 EUR sobre Castellon/Sedavi. La
  suma final de responsables y delegaciones coincide en 6.644,32 EUR.
- Revision previa al commit: una zona financiera explicita desconocida queda
  excluida y visible en diagnostico con sus IDs. Si contiene comision o descuento,
  marca `ready=false` y bloquea el XLSX con HTTP 409. General/Sin Zona mantienen
  su exclusion permitida. Los ajustes de centimos se muestran por delegacion y
  se cuantifican en diagnostico.
- Delegacion de detalle: prioridad actual
  `Owner.USR_SEL_Delegacion__c`; `Delegacion_del_propietario__c` solo es fallback.
  No se certifica igualdad con la agrupacion del report porque no se obtuvo su
  metadata ni exportacion interna de IDs.
- Archivos: servicios financiero/configuracion/sync, controlador, Blade financiero,
  config de comisiones, pruebas de dashboard/sync y documentacion financiera,
  general, contexto, decisiones y este handoff.
- Base de datos: sin migraciones ni datos manuales. Config cambia de excepcion por
  Salesforce User ID a reglas por clave estable de responsable. No hay variables
  de entorno nuevas.
- Seguridad: Salesforce se uso solo en lectura; no se registraron payloads,
  credenciales ni IDs en documentos. Diagnosticos siguen limitados a Admin/IT y
  las autorizaciones de Comisiones no se ampliaron.
- Rendimiento: una consulta local mensual, sin N+1 ni Salesforce en render; los
  tres niveles del payload se derivan de la misma coleccion.
- Pruebas finales: focalizadas de Comisiones/sync/permisos 78/537 y suite completa
  640/4.710, correctas. Un primer pase completo tuvo un timeout del benchmark de
  Stock; paso aislado (2/13) y en la repeticion completa. Pint, Blade y
  `git diff --check` finales tambien son correctos.
- Acciones de despliegue: `php artisan optimize:clear` y sync acotado con
  `php artisan salesforce:sync-opportunities --from=2026-07-01 --to=2026-08-01 -vvv`.
- Riesgo: no se preservo el dataset incompleto anterior de produccion, por lo que
  el delta aproximado de 105.128,40 EUR no puede atribuirse honestamente a una
  lista historica exacta de IDs. La metadata/lista interna del report tampoco
  estuvo accesible; la SOQL produjo 680 IDs y los mismos sumatorios del report,
  pero no se afirma que sus IDs internos fueran exportados.

## Documentación de comisiones financieras (2026-08-24)

- Tarea: se auditó el flujo completo de la pestaña Financieros desde la SOQL de
  `Opportunity`, su materialización en `salesforce_opportunities`, la configuración
  mensual, el servicio de cálculo, el controlador, el front, la exportación XLSX y
  las pruebas. Se creó una guía de presentación/revisión con universo, diccionario
  Salesforce-local, query de contraste, zonas, tramos, fórmulas, ejemplo,
  explicación de cada dato visible y checklist de aprobación.
- Archivos modificados por esta tarea:
  `docs/informe-comisiones-financieras.md`, `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt`,
  `docs/Documentacion_general_informes_y_contraste_salesforce.md` y este handoff.
- Decisiones de aquella revisión documental: el bloque 2
  usa comisión financiera válida menos descuento financiero; los intereses vacíos
  o excluidos solo retiran la operación del bloque 2. La resolución anterior por
  Salesforce User ID fue reemplazada por la auditoría descrita arriba. También se
  corrigió la descripción de cierres: Financieros sigue operativo/provisional y no
  dispone de snapshot definitivo propio.
- Base de datos/configuración: sin migraciones, cambios de esquema, `.env`, datos
  ni configuración. Los tramos documentados son defaults; una revisión debe usar
  siempre `commercial_commission_month_settings` del mes seleccionado.
- Seguridad: no se añadieron credenciales, IDs personales ni datos de producción.
  Se documentó que el detalle contiene Opportunity ID/nombre y que el rol Financiero
  ve actualmente todas las zonas; debe validarse ese alcance con mínimo privilegio.
- Rendimiento: sin cambios de ejecución. Quedan documentados el cálculo mensual en
  memoria, el detalle sin paginación y la necesidad de vigilar el plan de la consulta
  por fecha si aumenta el volumen.
- Pruebas: `php artisan test --filter=financieros` correcto (7/41);
  `php artisan test tests/Feature/CommercialCommissionDashboardTest.php` correcto
  (45/294); `php artisan test tests/Feature/CommercialCommissionFormulaSettingsTest.php`
  correcto (10/51); `git diff --check` final correcto.
- Acciones manuales: ninguna para desplegar documentación. Para presentar un mes
  real, sincronizar el rango explícito de Opportunities, confirmar la configuración
  efectiva y conservar fecha/hora del corte y evidencias de conciliación.
- Riesgos/pendientes de aquella revisión: Sin Zona/General no aparecía en el detalle; el detalle no
  expone bases unitarias completas de bloques 1/3; una resincronización puede cambiar
  meses históricos. No se modificaron `PROJECT_CONTEXT.md` ni `DECISIONS.md` porque
  no cambió arquitectura, módulos, convenciones ni decisiones funcionales.

## SEO/Analytics Lote 7 - Correo ejecutivo diario (2026-08-21)

- Se separó el resultado del transporte de la confirmación local. Solo una
  excepción de SMTP permite `sending -> failed`; después de que el sender
  retorna, la transición `sending -> sent` comprueba filas afectadas y, si no
  puede demostrarse `sent`, conserva/restaura `sending`, incrementa
  `confirmation_pending_count` y hace fallar el comando. Así un posible correo
  aceptado no entra de nuevo en el circuito automático de retry.
- Se añadieron settings de 1–10 destinatarios en BD, gestionables únicamente
  por Administrador/Director desde la configuración SEO. La lista se normaliza
  por trim/lowercase y deduplicación; no usa DNS ni contiene secretos SMTP.
- El dataset ejecutivo consume las seis comparativas/evaluaciones actuales, la
  frescura compartida de Search Console/Salesforce/GA4 y un resumen factual de
  Salud técnica. Siempre representa seis filas, respeta fingerprints stale y no
  llama APIs, builders, evaluadores, IA ni SISTRIX.
- Un report diario congelado conserva payload y hash SHA-256. El ledger por
  fecha+recipient hash hace claim atómico antes del envío individual, evita
  duplicados y reintenta solo `failed`; `sending` exige revisión manual.
- `SeoExecutiveDailyReportMail` ofrece HTML y texto plano sin tracking, imágenes
  remotas, JavaScript ni contenido sin escapar. El transporte es síncrono y
  exige mailer distinto de `log`/`array` y remitente distinto del fallback.
- `seo:send-executive-daily-email` registra `ReportSyncRun` sin emails/secretos
  y se agenda a las 08:00 Europe/Madrid con `$monitor` y lock de 30 minutos. No
  crea alertas de negocio por métricas SEO.
- Migración aditiva `2026_08_21_120000`: settings, reports diarios y deliveries.
  No se ha migrado producción ni enviado correo real.
- Validación final: `SeoExecutive` 17 pruebas/183 aserciones,
  `AnalyticalEvaluation` 30/267, `SeoAnalytical` 21/295, SEO 123/1.179,
  patrones 5/46, Design System 5/54 y navegación 6/84, correctos. Suite
  completa: 635/4.682. Pint, Composer audit
  runtime (cero advisories), Vite y `git diff --check` correctos; el build no
  modificó assets versionados.

## SEO/Analytics Lote 6 - Evaluación analítica versionada (2026-08-21)

- Se mantiene `analytical_metric_snapshots` como capa factual separada. Es una
  proyección rolling mutable por identidad/fecha, no append-only. El
  core `AnalyticalEvaluationEngine`, sin DB/SEO/HTTP, aplica una regla resuelta y
  devuelve estado, dirección, banda y reason code cerrados.
- La migración aditiva `2026_08_21_090000` crea rule sets, seis reglas por
  versión y evaluaciones por snapshot/versión. Inicializa `seo_rules_v1` con
  10/20/35 % y materialidad para volúmenes, más 0,5/1/2 pp para CTR y
  0,5/1/2 posiciones. No modifica tablas del Lote 5.
- Baseline bajo no escala por encima de Observación; baseline cero no inventa
  infinito. Una mejora fuerte conserva su banda, pero aparece como Observación
  favorable «Oportunidad / posible anomalía». D-364 no interviene.
- `/informes/seo-analytics/configuracion` es server-side y solo permite
  Administrador/Director. Solo acepta los valores numéricos whitelisteados y un
  motivo; cada save crea vN, audita actor/fecha, bloquea ediciones obsoletas y
  reevalúa únicamente los seis snapshots actuales.
- Un conflicto concurrente redirige sin `withInput`: se descartan thresholds
  stale y la pantalla carga íntegramente la versión activa. Tras una validación
  ordinaria fallida, los hidden conservan con `old()` la identidad y versión de
  origen junto con los campos editables; un retry stale vuelve así a entrar en
  el control transaccional y no puede adoptar silenciosamente la versión nueva.
  Cada evaluación captura current/baseline/cambios/evaluabilidad/motivo y un
  SHA-256 canónico. El dashboard compara el hash con los hechos actuales,
  muestra pendiente si no coincide y las señales históricas usan exclusivamente
  valores capturados.
- El dashboard conserva la tabla factual, añade Estado/Lectura y hasta 50
  señales no `ok` de los últimos 30 días, siempre aisladas por la property
  configurada y escogiendo una sola evaluación reciente por snapshot.
- `seo:evaluate-analytical-snapshots` registra `ReportSyncRun`, no usa red y se
  agenda a las 06:30 Madrid con lock 120. Backfill 1–90 solo mientras v1 siga
  activa; versiones posteriores no reinterpretan automáticamente el histórico.
- No se generan `OperationalAlert` por señales de negocio, email, SISTRIX,
  scoring o recomendaciones. El monitor del scheduler conserva únicamente su
  alerta técnica habitual.
- Producción: migrar, comprobar `seo_rules_v1`/seis reglas, ejecutar
  opcionalmente `--days=30` antes de crear v2 y verificar scheduler/dashboard.
  No se desplegó ni se ejecutó ningún backfill real.
- Validación final: retry `ValidationException`/conflicto 1 prueba/21 aserciones,
  `AnalyticalEvaluation` 30/267, `SeoAnalytical` 21/295, SEO 106/996,
  patrones 5/46, Design System 5/54, navegación estratégica 6/84 y suite
  completa 618/4.499, correctos. Pint `--dirty --test`, Composer audit runtime
  (cero advisories) y `git diff --check` también correctos. El build Vite previo
  del mismo Lote 6 fue correcto y no modificó assets; este cierre no toca
  fuentes frontend compilables.

## API mensual canónica de Comisiones Comerciales (2026-08-20)

- `GET /api/comisiones_comercial` mantiene `salesforce_id` obligatorio y añade
  `month=YYYY-MM` opcional. El mes explícito se valida estrictamente: formato,
  mes real y no futuro; los errores son `422` sin fallback silencioso. Sin mes se
  usa `CommissionMonthResolver`.
- La fuente y la fila se resuelven antes que la elegibilidad actual. Una fila de
  snapshot definitivo se devuelve aunque el usuario haya quedado inactivo,
  cambiado a perfil no comercial o desaparecido de `salesforce_users`. Reopened
  continúa ignorando el snapshot anterior y usa el cálculo vivo.
- Si no existe fila canónica, la elegibilidad fallback exige coincidencia PHP
  exacta —también en mayúsculas/minúsculas—, `is_active=true` y las reglas ya
  usadas por `CommercialCommissionDashboardService`. No hay búsqueda por
  nombre/email, coincidencia parcial ni consulta Salesforce en vivo.
- La respuesta mensual expone metadatos no económicos, `has_data` y la `row`
  exacta de `summary_rows`, incluidos `details`. `200`/`row=null` significa solo
  usuario activo/elegible sin fila; IDs inexistentes, técnicos, inactivos o no
  elegibles reciben un `404` genérico si no existe fila congelada. Nunca se
  devuelven las demás filas del dataset.
- Los definitivos leen `definitiveSnapshot(month, commercials)` antes de
  construir el cálculo vivo. Provisional, pendiente y reabierto ejecutan
  `build(month, true, false, true)` una sola vez: sin Delegaciones ni las otras
  pestañas. No se copiaron ni modificaron fórmulas económicas.
- Un payload vivo con `ready !== true` devuelve `503` genérico, sin `issues`,
  filas ni importes. La compatibilidad sin `month` también falla completa si el
  mes actual o el mes anterior requerido no están disponibles; no fabrica cero.
- Las peticiones sin `month` conservan temporalmente `current_month` y
  `previous_closed_month`; además reciben el contrato mensual canónico. Las
  peticiones con `month` no calculan el mes anterior.
- Archivos modificados: controlador API, servicio de dashboard (consulta pública
  de elegibilidad exacta), test feature de API, documentación funcional,
  operativa, general, README y este handoff. Sin migraciones, dependencias,
  variables de entorno ni cambios en middleware, cierres, snapshots o SEO.
- Seguridad: se conservan `internal.api.audit`, `commissions.api.auth` e
  `internal.api.throttle`, `X-Request-ID` y el logging sin query/body/details ni
  secretos. Las pruebas usan exclusivamente credenciales y datos sintéticos.
- Rendimiento: un mes explícito realiza una sola construcción económica y una
  sola carga de sus `summary_rows`; un definitivo no ejecuta cálculo vivo. La
  compatibilidad sin mes mantiene dos meses por contrato legacy.
- Validación final de esta corrección: sintaxis PHP correcta; API 22 pruebas /
  138 aserciones (`8187 ms`); dashboard 45 / 294 (`12199 ms`); cierres 9 / 72
  (`5689 ms`); suite completa 586 / 4.206 (`261287 ms`), todo correcto.
  `vendor/bin/pint --dirty --test`, `git diff --check` y la ruta con
  `internal.api.audit`, `commissions.api.auth` e `internal.api.throttle`
  también correctos.
- Acciones manuales: ninguna migración ni configuración nueva. Antes de retirar
  los campos legacy debe identificarse y migrarse el consumidor externo.
- Riesgo residual: el consumidor externo no está localizado en el repositorio;
  por ello no se eliminó el contrato anterior. No se desplegó, sincronizó ni
  modificó información real.

## SEO/Analytics Lote 5 - Comparativa diaria (2026-08-19, histórico)

La identidad Salesforce Lead descrita aquí corresponde al contrato previo a
ROT-5. Los snapshots históricos permanecen válidos; los nuevos usan la identidad
Interest documentada al inicio.

- Se añadió el core transversal `SameWeekdayComparisonEngine`, sin queries ni
  conceptos SEO. `same_weekday_v1` usa D-7/D-14/D-21/D-28 exactos, mínimo 3/4,
  D-364 opcional, ausencia distinta de cero y variación relativa nula cuando el
  baseline es cero. No existen thresholds, scoring ni severidad.
- La migración aditiva `2026_08_19_090000` crea
  `analytical_metric_snapshots` con DECIMAL, unique por módulo/métrica/scope/
  hash de fuente/fecha e índices de lectura. No hay pruning aprobado.
- `SeoAnalyticalSnapshotService` carga una serie local por fuente, construye
  exactamente seis KPI y hace upsert transaccional por chunks. Search Console y
  GA4 se aíslan por property; Salesforce usa `salesforce-organic-leads` y scope
  `all`. Cada fuente conserva su cutoff propio.
- `seo:build-analytical-snapshots --days=30` admite 1–90, registra
  `ReportSyncRun`, no hace HTTP y se agenda a las 06:15 Madrid con lock 120. Un
  fallo interno se sanitiza; una fuente ausente no bloquea las disponibles.
- Resumen lee solo el último snapshot compatible mediante un dataset separado.
  La tabla factual es independiente de range 7/28/90, accesible, sin colores ni
  estados de severidad. Salud técnica queda fuera.
- Corrección de revisión: actual y D-364 conservan formato entero para métricas
  de conteo, pero baseline y diferencia muestran dos decimales (`9,50` y
  `+0,50`). Las constantes de `SameWeekdayComparisonEngine` son la única fuente
  del contrato y `config/seo_analytics.php` las referencia. El default del
  builder consume `snapshot_refresh_days=30` y el scheduler invoca ese default
  sin duplicarlo; ingestas admiten 1–480 y builder 1–90.
- Corrección CI: `SeoAnalyticalSnapshotsTest` configura credenciales sintéticas
  y properties locales para que los guards `configured()` no dependan del
  entorno, y bloquea cualquier request HTTP no simulada. Los casos que validan
  ausencia de fuentes limpian explícitamente toda esa configuración. No se
  añadieron secretos ni se modificó el builder productivo o el workflow.
- Seguridad/rendimiento: cero credenciales/PII, cero endpoints de escritura,
  cero requests, una query de serie por fuente, sin N+1 y transacción corta solo
  para persistencia. No se tocaron ingestas Search Console/Salesforce/GA4,
  normalizador científico, Salud técnica, CSS ni JavaScript.
- Operación pendiente: migrar; opcionalmente sincronizar 400 días para D-364;
  construir 30 días; verificar scheduler, run local y conteos. Producción no
  requiere Node y no debe borrar snapshots.
- Validación final: motor 7 pruebas/42 aserciones, SEO analítico 10/82, suite SEO
  95/771 y suite completa 569/4.081, correctos. Pint `--dirty --test`, Composer
  audit runtime (cero advisories), Vite 8.0.12 y `git diff --check`, correctos.
  El build regeneró únicamente el bundle CSS general: retiró el hash anterior,
  creó el nuevo y actualizó `public/build/manifest.json`; no cambió CSS o
  JavaScript fuente en esta corrección.

## Dependencias runtime sin advisories (2026-08-19)

- Actualización focalizada dentro de majors: Laravel 13.8.0 -> 13.12.0,
  CommonMark 2.8.2 -> 2.9.0, cinco componentes Symfony afectados -> 8.0.15 e
  `symfony/polyfill-intl-idn` 1.37.0 -> 1.38.1. No cambió ningún otro paquete
  del lock final.
- Guzzle permanece 7.15.3 y PSR-7 2.13.0. `composer.json` bloquea tanto sus
  rangos vulnerables como Guzzle 8/PSR-7 3 para conservar los majors aprobados.
- GitHub Actions ejecuta `composer audit --locked --no-dev` después de instalar
  dependencias, sin ignores ni tolerancia de fallo. Operación instala el lock y
  repite el audit; nunca ejecuta update en producción.
- Seguridad: `composer audit --locked --no-dev` y el audit completo devuelven
  cero advisories. No se añadieron dependencias, supresiones, secretos ni
  permisos de CI.
- Rendimiento/funcionalidad: no cambian aplicación, consultas, scheduler,
  sincronizadores, frontend, assets ni esquemas. Suite SEO 82/628,
  autenticación 8/43, navegación estratégica 6/84 y suite completa 545/3.836
  correctas (315,45 s). Pint, Vite 8.0.12 y `git diff --check`, correctos.
- Archivos: `composer.json`, `composer.lock`, `.github/workflows/ci.yml` y
  documentación operativa/AI. No hay migraciones ni configuración manual nueva;
  producción deberá desplegar el lock aprobado mediante
  `composer install --no-dev` y exigir audit runtime limpio.

## SEO/Analytics Lote 4 - Salud técnica acotada (hardening 2026-08-19)

- Selección cerrada: Home, URLs estratégicas configuradas y hasta 150 páginas
  del ranking local Search Console ESP/90; default 200 URLs y hard cap 500. No
  existe crawler, navegación de enlaces ni fuente Stock directa.
- El checker obtiene robots/sitemaps y realiza un GET por candidato más redirects
  válidos. Guard SSRF único: HTTP/S y puertos estándar, hosts exactos, DNS
  íntegramente público, IP fijada al transporte y redirects manuales. Bodies,
  cookies, Authorization y headers completos no se persisten.
- Dos migraciones aditivas crean el registro activo/inactivo y un check único por
  URL/día. Sitemap membership diferencia `true`, `false` y `null`; la red se
  completa antes de la transacción corta de upsert.
- `seo:sync-technical-health` publica `ReportSyncRun` con host y contadores no
  sensibles. Scheduler: 06:00 Madrid, lock 120 y monitor técnico. Los findings
  URL no generan alertas operativas ni estados analíticos.
- Salud técnica renderiza solo BD/config, fuera del common cutoff y sin selector
  7/28/90. Muestra métricas descriptivas, infraestructura y hasta 100 URLs.
- Config manual pendiente: `SEO_TECHNICAL_SITE_URL`, hosts adicionales, URLs
  estratégicas y sitemaps explícitos. No se inventaron valores. Pendiente de
  negocio: mapping verificable Stock -> URL pública y política de retención.
- Seguridad/rendimiento: límites de bodies/sitemaps, XML `LIBXML_NONET`, gzip
  acotado, cero dependencias nuevas, cero HTTP desde GET y ninguna transacción
  abierta durante red.
- Hardening final: Guzzle pasa de 7.10.0 a 7.15.3 y `composer.json` impide
  resolver `<7.15.2`. El guard exige hosts DNS ASCII canónicos y que todas las
  A/AAAA sean globales. El checker ignora proxies de entorno (`proxy=''`),
  mantiene TLS y `CURLOPT_RESOLVE`, y añade `read_timeout`.
- El streaming lee iterativamente hasta EOF/límite+1 y cierra en `finally`;
  `body_read_error` queda como finding aislado. Sobre HTML truncado solo se
  conservan señales positivas: noindex y canonical múltiple; las conclusiones
  negativas o de unicidad/coincidencia quedan no evaluables.
- Integridad de sitemap: el flag completo combina descubrimiento concluyente de
  robots y procesamiento íntegro de documentos. Un error/truncamiento de robots
  o una directiva `Sitemap:` bloqueada mantiene el scan parcial; los positivos
  hallados siguen siendo `true` y las ausencias quedan `null`.
- Hardening runtime final: Laravel 13.12.0, CommonMark 2.9.0, Symfony afectado
  8.0.15 e IDN polyfill 1.38.1 eliminan los 17 advisories restantes. Guzzle
  7.15.3 y PSR-7 2.13.0 se conservan; sus majors superiores quedan bloqueados
  por `composer.json`. CI ejecuta `composer audit --locked --no-dev` sin
  supresiones y producción debe instalar el lock, nunca actualizarlo.
- Archivos: configuración/env; comando, dos modelos y servicios
  `SeoTechnical*`; dos migraciones `2026_08_18_090000/090100`; integración
  acotada en dataset, vista y scheduler; cuatro tests SEO técnicos; documentación
  SEO/contexto/decisiones/operación. No se modificaron Stock, Search Console,
  GA4, Salesforce, CSS, JavaScript ni assets.
- Validación local de este cierre: sitemap 12 pruebas/40 aserciones,
  SeoTechnical 35/199, SEO 82/628 y suite completa 545/3.836, correctos. El
  presupuesto temporal ajeno de Stock falló en la primera ejecución, pero pasó
  aisladamente y en la repetición completa sin modificar Stock. Pint
  `--dirty --test`, Vite 8.0.12 y `git diff --check`, correctos. Vite no cambió
  `public/build`.
- Cambios de BD: migraciones aditivas pendientes de producción. El histórico no
  tiene todavía una retención aprobada y no debe purgarse por analogía. Acción
  manual: configurar/validar el origen, hosts, estratégicas y sitemaps; migrar,
  regenerar config cache y ejecutar la primera comprobación explícitamente.

Actualizado: 2026-08-19.

## SEO/Analytics Lote 3 - Conversiones web orgánicas GA4 (2026-08-17)

- Fix productivo de métricas: `Ga4MetricDecimalNormalizer` acepta decimal y
  notación científica `TYPE_FLOAT` mediante manipulación textual exacta. Los
  valores reales `2.6e-05` y `4e-06` persisten como `0.000026` y `0.000004`.
  No usa float; precisión real superior a seis decimales u overflow de
  `DECIMAL(18,6)` falla antes de la transacción y conserva datos anteriores.
- GA4 sincroniza exclusivamente `keyEvents` atribuidos a
  `defaultChannelGroup = Organic Search`, `platform = web`; España usa
  `countryId = ES`. Salesforce y GA4 siguen siendo métricas separadas y nunca se
  suman.
- Dos tablas nuevas conservan totales diarios ALL/ESP y detalle España por
  evento. `key_events` es `DECIMAL(18,6)`; los agregados cubiertos rellenan cero,
  pero el detalle no fabrica filas. El reemplazo del detalle ocurre dentro de la
  misma transacción que los upserts, después de completar las llamadas remotas.
- `seo:sync-ga4-organic --days=120` valida property, timezone, web streams y Key
  Events. Usa tres `runReport` habituales, paginación limit/offset y cutoff
  operativo con lag 2–7 días (default 3) en timezone de la property. Scheduler:
  05:45 Madrid, lock 120 y alerta técnica existente.
- `ReportSyncRun` guarda `stats.property_id` antes del primer HTTP y conserva
  estados por property. El dashboard incorpora GA4 al common cutoff, KPI, serie
  diaria, source status y breakdown limitado a 50 eventos; el GET continúa sin
  red.
- Seguridad: OAuth `analytics.readonly`, property y filtros solo desde config y
  código; no se consultan Measurement Protocol secrets ni se persisten tokens,
  credenciales o payloads raw. No hay dependencias nuevas ni cambios CSS/JS.
- Quality gate: cada página `runReport` se rechaza si GA4 declara thresholding,
  pérdida por fila `other` o sampling. La validación sucede antes de acumular
  filas y del zero filling; cualquier incidencia conserva todos los datos
  anteriores y usa el flujo de fallo técnico existente.
- Cambios de base de datos: dos migraciones aditivas crean exclusivamente los
  agregados diarios GA4 y su detalle diario por Key Event. No se ejecutaron
  migraciones ni sincronizaciones sobre producción.
- Acciones manuales: configurar `SEO_GA4_REPORTING_LAG_DAYS` (2–7, default 3),
  desplegar código y migraciones, refrescar la config cache, validar primero con
  `seo:diagnose-integrations --live` y ejecutar la primera
  `seo:sync-ga4-organic --days=120` solo tras aprobar la property. El riesgo
  residual principal es validar con datos reales que la taxonomía de Key Events
  y los valores `defaultChannelGroup`/`platform` coinciden con la property.
- Validación local tras el normalizador científico: normalizador 2 pruebas/34
  aserciones; sync GA4 11/119; GA4 20/178; SEO 85/679; suite completa
  550/3.921 (272,30 s). Pint `--dirty --test`, Vite 8.0.12,
  `composer audit --locked --no-dev` y `git diff --check`, correctos. El build no
  cambió `public/build` porque no existen cambios CSS/JS.

## SEO/Analytics Lote 2 - Search Console y Lead orgánico (2026-08-17, histórico)

Esta sección documenta el contrato anterior a ROT-5. La fuente Salesforce SEO
vigente es la proyección Interest local descrita al inicio de este HANDOFF; no
debe usarse esta sección para operar el pipeline actual.

- Tres tablas nuevas separan agregados diarios exactos Search Console,
  rankings top reemplazables y proyección diaria Salesforce. Las sync son
  idempotentes y los rankings solo se reemplazan después de completar todas las
  lecturas remotas.
- `seo:sync-search-console` determina cutoff final en timezone Los Ángeles,
  persiste ALL/ESP y brand/non-brand, y conserva rankings 7/28/90. La regex de
  marca procede únicamente de configuración.
- `seo:sync-salesforce-organic` consulta `Lead.Medio_origen__c = 'Orgánico'`,
  cuenta registros y agrupa `CreatedDate` en Madrid. No toca el mapping legacy
  `LEA_SEL_Medio_Origen__c -> salesforce_leads.medio_origen`.
- Scheduler: Search Console 05:15 y Salesforce 05:30, 120 días, zona Madrid,
  locks de 120 minutos y monitorización técnica existente.
- El dashboard usa solo BD local/config y acepta exclusivamente los rangos
  textuales 7/28/90. Cada KPI exige cobertura diaria completa acreditada por el
  último `ReportSyncRun` completado; runs fallidos/en curso posteriores conservan
  el último cutoff válido. Resumen/Tráfico usan periodo común y rankings el
  periodo propio de Search Console/property configurada.
- `ALL / all` y `ESP / all` son totales exactos. Marca/no marca son subconjuntos
  filtrados no exhaustivos: pueden sumar menos que España porque Search Console
  omite consultas anonimizadas al filtrar por query. No se fuerza conciliación ni
  se inventa un tercer segmento.
- El comando Search Console persiste `stats.property` al crear el run, antes de
  cualquier HTTP. Así los estados `running`/`failed` se atribuyen a su property
  sin guardar credenciales; completion sustituye esos stats por el resumen
  completo. Los contenedores de tablas SEO focalizables tienen nombre accesible
  y sus encabezados de columna declaran `scope="col"`.
- Deploy requiere las tres migraciones, config cache y primera sync manual por
  fuente solo después de validar configuración. No hay dependencias nuevas.
- Seguridad: credenciales solo en entorno, OAuth/SOQL read-only, errores
  sanitizados, inputs web whitelisteados y escaping Blade. Rendimiento: 14
  consultas Search Analytics acotadas por sync, una consulta Salesforce
  paginada por ventana y render exclusivamente sobre índices/BD local.
- Validación final: SEO 29 pruebas/268 aserciones; regresión del mapping
  Salesforce 2/17; suite completa 492/3.476. Pint
  `--dirty --test`, Vite 8.0.12 y `git diff --check`, correctos. El build no
  rotó assets porque no cambiaron fuentes CSS/JS.

## SEO/Analytics Lote 1 - fundamento de integraciones (2026-08-17)

- Configuración independiente para Search Console, GA4 y SISTRIX; Salesforce
  reutiliza `SalesforceClient::describe()`. No se modifica Google Ads.
- Clientes nuevos son exclusivamente read-only y usan Laravel Http, timeouts y
  `IntegrationErrorSanitizer`. Search Console lista sites; GA4 verifica property,
  metadata, timezone y Key Events paginados; SISTRIX solo llama `credits`.
- `seo:diagnose-integrations` es config-only por defecto. `--live` realiza las
  lecturas externas y aísla fallos por fuente sin imprimir credenciales, tokens,
  respuestas OAuth completas ni saldo SISTRIX.
- La pantalla muestra cuatro estados neutrales desde configuración local. No
  ejecuta HTTP externo, no afirma acceso verificado y conserva el mensaje de que
  todavía no existen métricas.
- No hay migraciones, tablas, scheduler, jobs, KPI, snapshots o alertas SEO. El
  contrato operativo y futuro está en `docs/ai/SEO_ANALYTICS.md`.
- Diagnóstico real read-only del 2026-08-17: Salesforce verificó
  `Medio_origen__c` (`Medio de origen`, picklist) como único candidato con el
  valor exacto `Orgánico`; `LEA_SEL_Medio_Origen__c` ofrece `Organic`. Search
  Console, GA4 y SISTRIX estaban sin configurar y no recibieron llamadas.
- Acciones manuales: completar variables de entorno cuando existan credenciales,
  refrescar config cache y ejecutar el diagnóstico live desde CLI. Nunca usar el
  resultado config-only como acreditación de acceso.
- Validación local final: filtro `Seo` (12 tests, 113 assertions), navegación
  estratégica (6 tests, 84 assertions), suite completa (475 tests, 3.321
  assertions), Pint `--dirty`, Vite 8.0.12 y `git diff --check`, correctos.

## Lote 1 Fase 1 - Application shell y navegacion estrategica (2026-08-13)

- Se incorpora `x-reports.app-shell` a Leads, Reservas/Ventas, Llamadas,
  Campanas, Stock, Comisiones y las paginas administrativas existentes. No se
  modifican datasets, endpoints, filtros, KPIs, reglas, exports ni integraciones.
- La sidebar agrupa Resumen; Comercial; Marketing; Operaciones; Comisiones; y
  Administracion. Solo renderiza rutas autorizadas. En escritorio puede
  ocultarse por completo para liberar ancho; en movil funciona como drawer con
  overlay, Escape y gestion de foco. El estado de escritorio usa la key local
  `hrmotor-report-sidebar` bajo `try/catch`, sin BD ni API.
- Resumen (`reports.index`) y SEO y Analytics
  (`reports.seo-analytics.index`) son pantallas estructurales sin consultas,
  metricas ficticias ni llamadas externas. Solo Administrador y Director
  acceden. La politica vive fuera de las definiciones editables y no puede
  rebajarse mediante `report_access_settings`.
- Para perfiles no estrategicos, `/informes` y el login siguen resolviendo el
  primer informe operativo permitido. Director no hereda paginas exclusivas de
  Administrador. Marketing no recibe SEO y Analytics.
- `ReportUserAccess` memoiza los minimos y las claves visibles en atributos del
  request, evitando consultar la configuracion una vez por enlace. No se usa
  estado estatico mutable ni se cargan datos de dashboards desde la navegacion.
- Assets nuevos: `resources/css/reports/app-shell.css` y
  `resources/js/reports/app-shell.js`, compilados por Vite. No hay dependencias,
  migraciones ni variables de entorno nuevas. Los artefactos de `public/build`
  deben desplegarse junto al codigo porque produccion no dispone de Node.
- El shell define `border-box` de forma acotada para su arbol y
  pseudo-elementos. Su geometria no depende del reset global de ningun
  dashboard, por lo que Resumen y SEO conservan la misma densidad de sidebar.
- Validacion focal previa al cierre: 24 pruebas de shell/acceso/login (189
  aserciones) y 99 pruebas de dashboards complejos (857 aserciones), todas
  correctas. Consultar la entrega de la tarea para suite completa, Pint, build
  y diff-check finales.

## Lote 2 Fase 1 - Design System compartido (2026-08-14)

- `resources/css/reports/design-system.css` introduce tokens
  `--report-ui-*` y primitives `report-ui-*` para cabeceras, superficies,
  botones, badges, formularios, empty states, skeletons y tablas. No contiene
  selectores globales legacy, `!important`, JavaScript ni dependencias nuevas.
- Controles y superficies nuevos usan radio discreto de 8 px. El radio pill se
  reserva a badges, estados y futuros chips; no se aplica globalmente al CSS
  legacy. El logout del shell consume el radio de control.
- El shell carga Design System antes de su CSS y conserva apariencia y
  comportamiento mediante aliases. `--app-sidebar-width` y
  `--app-topbar-height` siguen perteneciendo al shell. `updatedBadge` mantiene
  ID y clase `badge` junto al nuevo primitive.
- Componentes Blade nuevos: `x-reports.ui.page-header`,
  `x-reports.ui.empty-state` y `x-reports.ui.status`. No consultan datos y usan
  el escape estándar. Un estado desconocido cae en `not-evaluable`.
- Solo Resumen y SEO/Analytics adoptan los primitives; mantienen sus mensajes
  estructurales sin KPI, estados analíticos ni integraciones ficticias. Los seis
  dashboards y sus vistas internas no se migran en este lote.
- Contrato operativo: `docs/ai/DESIGN_SYSTEM.md`. No hay migraciones, cambios de
  autorización, endpoints, consultas ni configuración sensible.
- Verificación focal: Design System 5 pruebas/53 aserciones y navegación
  estratégica 6/84. Suite completa 458 pruebas/3.205 aserciones, Pint sobre PHP
  modificado y build Vite correctos. Consultar la entrega del lote para hashes
  finales.

## Lote 3 Fase 1 - Analytical UI Patterns (2026-08-14)

- El bundle existente `design-system.css` incorpora KPI strip continuo, data
  panels, section headers, tablas densas, tabs lineales, filter bar, row
  highlighting neutral y source status. No hay bundle, dependencia o JavaScript
  adicional.
- Componentes Blade nuevos: `x-reports.ui.section-header` y
  `x-reports.ui.source-status`; son presentacionales, escapan props y no leen
  request, sesión, BD o servicios. Source status no define estados funcionales.
- KPI items no son cards; tabs no son pills; sticky de tabla es opt-in; highlight
  significa énfasis y no estado. La identidad continúa siendo HR Motor y la
  referencia externa se usa solo para estructura y densidad.
- El cierre de revisión usa `--report-ui-text-muted: #5f6b7d` y
  `--report-ui-control-border: #8793a5` para cumplir contraste WCAG AA de texto
  secundario y límites de controles sin crear overrides por componente.
- Resumen/SEO no reciben datos, KPI, tablas, fuentes, tabs o estados ficticios.
  Los seis dashboards y CSS legacy permanecen sin migrar.
- Contratos y accesibilidad quedan documentados en `docs/ai/DESIGN_SYSTEM.md`.
  No hay cambios funcionales, rutas, autorización, queries o migraciones.
- Validación local: `ReportAnalyticalPatternsTest` (5 tests, 46 assertions),
  `ReportDesignSystemTest` (5 tests, 53 assertions),
  `StrategicReportNavigationTest` (6 tests, 84 assertions), suite completa
  (463 tests, 3.251 assertions), Pint `--dirty` y build Vite 8.0.12, correctos.
  El build sustituye únicamente el asset compilado del Design System y actualiza
  su referencia en `manifest.json`; no requiere acciones manuales distintas del
  despliegue habitual de assets versionados.

## Lote de cold-path: AI Leads y caches de Llamadas (2026-08-13)

- Leads devuelve inmediatamente el fallback de insights cuando no existe un
  resultado AI válido en caché. El refresco se difiere hasta después de enviar
  la respuesta (`defer()`), por lo que no requiere un worker permanente; si no
  llega a ejecutarse, el dashboard sigue devolviendo el mismo fallback. Un
  resultado AI cacheado mantiene `source=ai` sin red. Fallos de conexión,
  timeout, HTTP no exitoso o respuesta inválida abren un cooldown cacheado y
  evitan reintentos lentos durante `REPORT_AI_COOLDOWN_SECONDS` (60 por
  defecto). No se registran prompts, payloads ni secretos.
- La sincronización real de Llamadas (`SalesforceCallSyncService::sync()` vía
  `salesforce:sync-calls`) incrementa la versión de datos al finalizar. El
  comando intenta precalentar entonces, y de forma no crítica, los filtros
  `calls-dashboard:filters:<md5(version)>`; un error de precarga solo deja el
  fallback existente de construcción bajo demanda y se registra sin payload.
- `summary` y `/agents` comparten `calls-dashboard:shared:agents:<hash>`.
  El hash contiene filtros (incluyendo scope), periodo actual y data version;
  usa lock Laravel con espera acotada y fallback compatible si el store no
  soporta locks. TTL 10 minutos y versión aseguran invalidación en sync. No se
  comparte el agregado de delegaciones: rankings excluye etiquetas operativas
  inválidas y usa métricas diferentes de `/delegations`.
- Server-Timing permanece: distingue AI cache/fallback/refresh, filters hit/miss
  y agents shared hit/miss. No hay migraciones, índices, cambios de SQL, TTL
  del payload principal, frontend ni reglas funcionales.

## Diagnóstico temporal Server-Timing de Leads y Llamadas (2026-08-12)

- Se añade `REPORT_SERVER_TIMING=false` por defecto. Cuando se habilita, solo
  un administrador puede recibir la cabecera estándar `Server-Timing` en
  Leads summary y en Llamadas summary, agents y delegations. Se reutiliza
  `ReportUserAccess::canSeeSyncDiagnostics()`: no se amplían permisos de
  auditoría ni se expone el diagnóstico a roles funcionales.
- `App\Support\ReportServerTiming` es efímero por request y solo mide nombres
  técnicos fijos y milisegundos con `hrtime(true)`. No usa consultas extra,
  listeners, query log, logs, sesión adicional ni persistencia. El callback de
  `Cache::remember()` marca el miss sin una lectura extra de caché; un hit solo
  informa del hit y del total, nunca de bloques internos no ejecutados.
- Métricas: Leads separa current, previous, groups, finalize, filters e
  insights. Calls summary separa current, previous, agents/teams, portals,
  daily, ranking, reconciliation, metadata y filters; agents y delegations
  separan query y finalize. La respuesta JSON y sus claves de caché no cambian.
- No hay migraciones ni cambios de SQL, índices, TTL, permisos de informe ni
  reglas funcionales. Para activarlo temporalmente en producción: establecer
  `REPORT_SERVER_TIMING=true`, ejecutar `php artisan config:clear` y
  `php artisan config:cache`; después repetir con `false` y los mismos
  comandos. No requiere `APP_DEBUG=true`.
- Prueba focalizada: `ReportServerTimingTest` cubre flag apagado, administrador,
  usuario no administrador, miss/hit de los cuatro endpoints, sintaxis de
  cabecera, equivalencia de JSON, aislamiento de instancia y excepción medida
  sin alterar su propagación.

## Lote 2: plan temporal de Leads y Llamadas (2026-08-12)

- Se restaura en Leads la lectura independiente de periodo actual y comparado.
  El plan productivo elegÃ­a el Ã­ndice booleano de baja cardinalidad para ambas
  variantes y la consulta conjunta con `OR` no mejorÃ³ latencia; no se aÃ±ade
  Ã­ndice de Leads sin un plan adicional que justifique el orden de columnas.
- Se aÃ±ade `sf_calls_dashboard_created_idx` sobre
  `salesforce_calls(included_in_dashboard, created_date)`. Atiende el predicado
  compartido por los agregados del dashboard; no cubre ni intenta optimizar
  expresiones de equipo, zona, delegaciÃ³n o portal.
- La migraciÃ³n es aditiva. Su `down()` elimina solo ese Ã­ndice. En producciÃ³n,
  programar la creaciÃ³n en una ventana de bajo trÃ¡fico y verificar espacio libre
  e impacto sobre sincronizaciones antes de ejecutarla.
- Las pruebas cubren frontera de periodos de Leads, consistencia cache miss/hit,
  conciliaciÃ³n existente de Llamadas y creaciÃ³n/eliminaciÃ³n aislada del Ã­ndice
  en SQLite. El plan SQLite no sustituye `EXPLAIN` de MySQL 8.0 de producciÃ³n.

## Lote 1: cache miss de Leads y Llamadas (2026-08-12)

- Leads reutiliza una sola lectura por lotes para los periodos actual y comparado
  del payload compartido. Conserva la decoraciÃ³n con la fecha de referencia de
  cada periodo y la misma construcciÃ³n de KPIs, filtros, agrupaciones e
  insights.
- Llamadas consolida las cuatro consultas de conciliaciÃ³n del resumen en un
  agregado equivalente. TambiÃ©n reutiliza la agregaciÃ³n de agentes para los
  equipos y obtiene zonas/delegaciones desde un Ãºnico agrupado por pareja.
- No se modifican TTL, scopes, rutas, contratos HTTP, Ã­ndices, migraciones ni
  reglas de clasificaciÃ³n. No se aÃ±ade instrumentaciÃ³n persistente.
- Se aÃ±aden pruebas de equivalencia cache miss/cache hit para Leads y para los
  endpoints summary, agents y delegations de Llamadas. Las pruebas existentes
  cubren filtros, Ã¡mbitos, comparativas y reconciliaciÃ³n.
- Riesgo pendiente: validar en producciÃ³n el impacto real con las mismas
  combinaciones de periodo; el baseline local no representa cardinalidad ni
  planes de MySQL 8.0 de producciÃ³n.

## CI: aislamiento de Google Ads en CampaignDashboardTest (2026-08-12)

- `test_google_ads_inventario_auditable_consulta_anuncio_y_ad_group` ya declara
  el `customer_ids` sintÃ©tico que exige `GoogleAdsClient::configured()`, junto
  con sus otros valores sintÃ©ticos y `Http::fake`.
- El test no realiza red ni usa credenciales reales. `GoogleAdsClient` conserva
  el fallo seguro `Google Ads no configurado.` fuera de ese contexto de prueba.
- Focalizado: 41 tests, 406 aserciones. Suite completa: 436 tests, 2.951
  aserciones. Build, Pint del test y `git diff --check`: correctos.
- Sin migraciones, configuraciÃ³n productiva ni cambios funcionales de CampaÃ±as.

## Hardening transversal final

### Resumen

- Se añadió CI real en `.github/workflows/ci.yml`, sin secretos ni permisos de
  escritura: PHP 8.4, Composer, migraciones SQLite, tests, Pint, Node 22/build y
  whitespace check.
- Login: throttling configurable, mensaje uniforme, coste de hash también para
  usuario inexistente, regeneración de sesión y cookie remember segura según
  configuración. Producción activa Secure y cifrado de sesión por defecto.
- API Comisiones: Basic compatible con credenciales múltiples/versionadas en
  entorno, revocación, comparación sobre hashes de longitud fija, rate limits de
  auth y tráfico por integración, `429` y auditoría diaria con request ID.
- Logs: daily por defecto, 90 días y procesador central de redacción.
- Retención: comando chunked/dry-run para ocho payloads crudos sin consumidores,
  sync runs, colas y alertas resueltas. Cinco payloads con lecturas funcionales
  quedan bloqueados hasta materializar dependencias; no se fuerzan borrados.
- Alertas: tabla/modelo/servicio deduplicado, panel paginado solo admin y
  callbacks de scheduler. Stock conserva su criterio, pero deja de enviar email
  y de escribir Tasks Salesforce.
- Autorización sensible de usuarios, permisos, fórmulas y penalizaciones devuelve
  `403` en acceso directo no autorizado.
- `DatabaseSeeder` ya no crea una identidad corporativa ni datos demo fuera de
  `local/testing`; se retiró el email fallback legacy de alertas de Stock.
- Despliegue documentado sin Node y sin rollback genérico destructivo.

### Archivos principales modificados

- `bootstrap/app.php`, `routes/api.php`, `routes/web.php`, `routes/console.php`.
- Middlewares de API, login/sesión y controladores administrativos.
- `config/auth.php`, `logging.php`, `services.php`, `session.php`, `.env.example`.
- `OperationalAlert`, `OperationalAlertService`, panel administrativo y servicio
  de alertas de Stock.
- `PruneTransversalDataCommand` y migración
  `2026_08_11_130000_create_operational_alerts_and_retention_indexes.php`.
- Tests focalizados de API, auth, permisos, logs, alertas y retención.
- README, runbook de producción, contexto y decisiones AI.

### Decisiones y base de datos

- Secrets en environment, no en BD; legacy se retira solo tras identificar al
  consumidor y completar rotación.
- La migración es aditiva: crea `operational_alerts` y 11 índices de retención
  sobre tablas existentes. No contiene data migration ni ejecuta pruning.
- El `down()` de la tabla de alertas es destructivo una vez utilizada; preferir
  rollback de código/forward fix. Los índices sobre tablas grandes pueden
  consumir tiempo y bloquear DDL en MariaDB 10.6: medir sobre copia.

### Seguridad y rendimiento

- Auditoría API no registra headers, body, IP ni query completa.
- Alertas y errores persistidos se sanitizan y truncan.
- Panel con filtros servidor y 25 filas; alertas deduplicadas por unique
  fingerprint. Pruning usa índices, lotes y transacción por lote.
- Cachés revisadas: TTL 10 minutos e inclusión de ámbitos/filtros donde aplica.
  La evaluación de Stock pasó de consultar alertas abiertas por delegación a
  una carga única; no se añadieron cambios funcionales ni N+1.

### Pruebas ejecutadas

- Baseline previo: la suite completa agotó 300 segundos sin resumen; no llegó a
  comunicar fallos de aserción. El historial anterior registraba 423 tests.
- Sintaxis de PHP modificado: correcta.
- `migrate:fresh --env=testing --force`: correcto, incluida la nueva migración.
- Rutas API y `schedule:list`: correctos.
- Focalizadas iniciales: 29 tests, 166 aserciones, correctas tras actualizar una
  expectativa histórica de redirect a `403`.
- Focalizadas ampliadas: 40 tests, 213 aserciones, correctas.
- Suite completa final: 436 tests, 2.951 aserciones, correcta en 390,3 s con
  `max_execution_time=900`. El intento inmediatamente anterior con el límite
  local de 120 s terminó por timeout del runner en Symfony Finder, sin fallo de
  aserción; no es un error funcional del lote.
- `npm run build`: correcto; no cambió artefactos versionados. Conserva avisos
  no bloqueantes sobre `login-bg.jpg` resuelto en runtime y una API Node obsoleta.
- Composer `validate --strict --no-check-publish`: correcto.
- Workflow `.github/workflows/ci.yml`: sintaxis correcta con `yaml-lint`.
- Pint global: no correcto por deuda histórica ajena al lote. Pint sobre todos
  los PHP modificados/nuevos: correcto.
- `git diff --check`: correcto en la revisión final.

### Acciones manuales y riesgos

- Seguir `docs/operaciones-produccion.md`; no ejecutar npm en producción.
- Verificar backup restaurable, cuota de logs, locking/tiempo de índices y dueño
  de cada consumidor API.
- Configurar en cPanel límites de proceso/monitorización de cron; los locks de
  Laravel no terminan procesos y solo deben limpiarse tras confirmar que no hay
  una ejecución activa.
- Configurar/rotar credenciales fuera del repo; Codex no lo ha hecho.
- No se ejecutaron deploy, push, migración/pruning/job real ni llamadas externas.

## Cierres independientes de Comisiones Comerciales

- Los cierres pasan a ser independientes por `month + closure_scope` para
  Comerciales, Delegaciones y Área Manager. Cada scope conserva snapshots y
  eventos propios; Contact Center, Call Center y Financieros no se congelan.
- La migración mantiene los cierres existentes como `legacy` y no presupone que
  representen aprobación funcional de los nuevos bloques.
- No se verificaron en el repositorio los Salesforce User IDs de las excepciones
  Oscar, Nuria e Irene. No se mantienen reglas económicas por nombre.
- La lectura definitiva de Área Manager reutiliza `area_manager` o
  `area_manager_by_zone` del snapshot según el rol. Está cubierta para Dirección
  y para Área Manager restringido; los cambios posteriores de fuente no alteran
  el bloque congelado.

## Correctivo Meta Direct Form sin `campaign_acquired`

- `CampaignAttributionBuilderService` conserva como candidatos los Leads Meta Direct Form identificados por portal/origen aunque `campaign_acquired` sea nulo, vacío o inválido. No incrementan `discarded_invalid_values`.
- Los IDs originales mantienen su precedencia: un match publicitario inequívoco gana antes del fallback Meta. Un Lead no Meta sin campaña válida sigue descartándose.
- No hay cambios de esquema, migraciones ni escrituras de reproceso en este correctivo.

## Resumen de la tarea

Correctivo focalizado de las exportaciones de auditoría de Llamadas y
Reservas/Ventas. Se corrigió la cardinalidad y serialización del CSV de
Llamadas, la conciliación visible de atendidas por equipo, la unicidad de la
cohorte de Reservas/Ventas y la minimización de datos personales.

## Archivos modificados

- `app/Support/CsvValueSerializer.php`.
- Controladores y datasets de Llamadas y Reservas/Ventas.
- `app/Console/Commands/DebugReservasVentasReportCommand.php`.
- Pruebas feature de ambos informes y de ámbitos de exportación.
- Documentación específica y handoff del proyecto.

## Decisiones adoptadas

- El CSV de Llamadas usa columnas fijas, cursor y serialización explícita de
  valores estructurados.
- El KPI y la auditoría de Reservas/Ventas consumen una única función de
  resolución de cohorte.
- `Opportunity.Name` y los datos de contacto de Account no forman parte de la
  exportación estándar de auditoría.
- Se conserva la matriz vigente de acceso; los ámbitos se aplican en servidor.

## Cambios de base de datos

Ninguno. No hay migraciones ni backfill.

## Seguridad

Se retiraron del flujo estándar de auditoría el nombre potencialmente personal
de Opportunity, nombre de Account, teléfonos y correos del cliente. El comando
de conciliación solo muestra IDs técnicos y cantidades.

## Rendimiento

Llamadas se exporta mediante cursor y sin consultas por Task. Reservas/Ventas
selecciona únicamente las columnas necesarias y resuelve cada Opportunity una
vez por construcción del dataset, en lotes de 1.000 y sin consultas por fila.

## Pruebas ejecutadas

- Lint PHP: correcto.
- Pruebas nuevas/focalizadas: 11 tests, 83 aserciones, correctas.
- `--filter=CallDashboard`: 5 tests, 40 aserciones, correcto.
- `--filter=ReservationsSales`: 3 tests, 38 aserciones, correcto.
- `--filter=OpportunityDashboard`: 3 tests, 35 aserciones, correcto.
- `--filter=ReportAccess`: 8 tests, 55 aserciones, correcto.
- Regresión focalizada final: 23 tests, 166 aserciones, correcta.
- Suite completa, primer intento: recorrió 405 tests; 403 pasaron y detectó dos
  regresiones de compatibilidad en agentes, corregidas y verificadas después.
- Suite completa, reintentos finales: bloqueados por timeout de 120 segundos en
  un handler HTTP de Guzzle antes de emitir resumen; no fue un fallo de
  aserción del lote.
- Laravel Pint: correcto sobre todos los PHP modificados.
- `git diff --check`: correcto.
- `npm run build`: correcto; Vite finalizó en 12,06 segundos con advertencias no
  bloqueantes indicadas por el propio build.

## Acciones manuales necesarias

- Desplegar código y limpiar cachés de Laravel.
- Ejecutar en el entorno con la fotografía observada el diagnóstico de cohorte
  documentado, si se necesitan conocer los IDs de producción.

## Riesgos o pendientes

- Los cuatro Opportunity IDs observados no están disponibles en los datos
  locales; no se han inventado ni documentado.
- No se ha implementado ningún cambio de reglas de negocio ni reproceso.

## P1 Leads y Reservas/Ventas (2026-08-07)

- `LeadRecordTypeNormalizer` normaliza Lead y Ayvens como Venta. El comando
  `reports:reprocess-lead-record-types` permite alinear el histórico
  materializado con `--dry-run`, por lotes e idempotencia.
- Campañas usa una fotografía propia de tipos normalizados; no se reconstruye
  automáticamente desde este lote.
- El campo funcional Salesforce “Delegación” no tiene API Name verificable en
  el repositorio. No se utiliza ni se inventa; este es un bloqueo documentado.
- Reservas/Ventas deja de depender de `ReservationsSalesAiInsightsService`.
  El servicio se conserva sin cambios para evitar afectar consumidores ajenos.
- Verificación P1: `--filter=Lead` correcto (121 tests, 617 aserciones),
  pruebas nuevas focalizadas correctas (17 tests, 124 aserciones), suite completa
  correcta (409 tests, 2.777 aserciones), Pint y build frontend correctos.

## Corrección de fallback Exposición (2026-08-07)

- El fallback de delegación por owner/persona trabajadora usa exclusivamente el
  tipo funcional normalizado `exposicion`; el portal no participa en esa decisión.
- Se conservan las prioridades de campos y el fallback histórico persistido.
- Verificación: delegación 4 tests/16 aserciones, Leads 121/622, suite completa
  409/2.782, build y Pint correctos.

## P1 Llamadas (2026-08-07)

- Se reutilizan `included_in_dashboard` y `dashboard_exclusion_reason` para
  excluir el perfil Salesforce exacto de pruebas sin retirar Tasks de auditoría.
- `CallClassificationRules` centraliza ajuste 5/10, exclusión de perfil y el
  valor canónico `unassigned`. No hay cambios de esquema.
- Sync y reproceso resuelven el perfil desde `SalesforceUser` por el ID operativo
  cuando está disponible; `missing_call_object` prevalece.
## P1 Campañas: cierre de inversión (2026-08-07)

- Se añadieron cierres, snapshots y eventos de Campañas. Solo Administrador/IT
  puede cerrar/reabrir; snapshots no se borran en cascada.
- El dashboard usa inversión congelada para meses cerrados y deja abiertos los
  resultados comerciales. Ambigüedades y exclusiones permanecen auditables.
## Correctivo Salesforce-only de Campañas (2026-08-07)

- El dataset representa como `null` las métricas comerciales/económicas de
  Salesforce-only y evita que entren en los totales.
- La auditoría de exclusiones incorpora motivo, mecanismo `exact_name` y valor.
- No hay migración adicional ni reproceso ejecutado.
## Simulación histórica de Campañas (2026-08-07)

- `salesforce:sync-campaign-leads --dry-run` lee Salesforce sin borrar,
  upsertear ni invalidar caché.
- `campaigns:build-attribution --dry-run` ejecuta el mismo builder en memoria y
  compara la simulación con `campaign_attributions`, sin escritura.
- La reconstrucción histórica en escritura mediante `--from` requiere
  `--reason`. No se ejecutó ningún reproceso.
## Correctivo de dry-run de tipos nulos (2026-08-07)

- La simulación de atribución usa la etiqueta técnica `null` para estadísticas
  cuando el normalizador no devuelve tipo; el Lead sigue en el universo.
- El comando de reproceso desglosa cambios no Lead/Ayvens por raw, valor
  materializado y valor calculado, con muestras de IDs no personales.
## Diagnóstico de cambios de atribución (2026-08-07)

- El dry-run separa identidad de campaña (`platform + campaign_id`, o nombre
  normalizado sin ID) de cambio de método y muestra transiciones agregadas.
- Valores inválidos y campañas excluidas se contabilizan por separado; las
  exclusiones exactas informan motivo y muestra de IDs.

## Regla anterior de Financieros, sustituida (2026-08-11)

- Esta sección conserva la decisión histórica para explicar el cambio. La
  auditoría de 2026-08-24 demostró que `owner_id` pertenece al comercial y
  sustituyó la selección por las claves `zona_irene` y `zona_nuria`.
- El resultado especial continúa sustituyendo los tres bloques normales y no
  usa nombre ni email.
- La regla histórica del 40 % atribuida a Oscar no está en la especificación
  vigente y sigue desactivada; no se agregó ninguna identidad ni fila sintética.
- No hay migraciones, llamadas Salesforce ni cambios de universos. Financieros
  continúa siendo operativo y no se congela mediante cierres de comisiones.
- Verificación: `CommercialCommissionDashboardTest` (44/291), `CommercialCommission`
  (56/345), `financieros` (6/38), ámbito Área Manager (1/4), cierres (9/72) y
  suite completa (423/2.883) correctos. Build correcto; Pint correcto para los
  PHP modificados. Pint global conserva deuda preexistente fuera de este lote.

## Auditoría y correctivos de Stock (2026-08-11)

- Se validó el universo Product2 y el scheduler: Disponible, Reservado y
  Bloqueado ocupan capacidad; solo Disponible entra en recomendaciones. El
  plan usa capacidad virtual y no escribe movimientos.
- Se añadió `missing_signed_date` a la validez de ventas y se mantiene la
  resolución existente de duplicados por última firma sin desempatar con
  `LastModifiedDate`.
- Se incorporó la fecha de matriculación verificada por describe de Salesforce:
  `PRO_DAT_Fecha_de_matriculacion__c` → `salesforce_vehicles.registration_date`.
  No se modificaron pesos de ranking, al no existir fórmula aprobada.
- Los aliases de catálogo requieren permiso independiente
  `stock.catalog_aliases.approve`, target Product2 activo y auditoría de
  aprobador/fecha/motivo. Los aliases históricos quedan sin efecto como
  `legacy_unverified` hasta revisión; no constituyen catálogo alternativo.
- `StockDailySnapshotService` ahora reemplaza transaccionalmente la fotografía
  de la fecha para evitar filas obsoletas en reintentos.
- Archivos principales: modelos `ReportUser`, `StockCatalogAlias`,
  `SalesforceVehicle`; servicios de Stock; controlador/route de aprobación;
  migraciones `2026_08_11_120000` a `122000`; pruebas de Stock y documentación.
- No hubo llamadas Salesforce de escritura ni operaciones de stock. Bloqueo:
  falta una definición verificable de los estados que identifican logística
  activa; no se añadió una inferencia que pueda excluir o puntuar vehículos.

## Cierre de revisión del Application Shell (2026-08-13)

- El drawer móvil aplica `inert` únicamente al workspace mientras está abierto,
  ofrece cierre dentro de la navegación y restaura el foco al control de apertura
  al cerrar mediante Escape, overlay o botón. El cambio de breakpoint siempre
  retira `inert`; la persistencia desktop en `localStorage` se conserva.
- La topbar continúa siendo sticky. Los selectores sticky de Comerciales, Call
  Center y Contact Center usan un offset basado en `--app-topbar-height`.
- El fondo neutral prevalece en páginas `body.campaigns-report`. El enlace activo
  usa el rojo accesible `#a50f23` y el foco visible el anillo `#8f1020`; no se ha
  añadido `!important`. Penalizaciones dispone de icono propio.
- Se verificó expresamente que una fila histórica `summary=viewer` no concede el
  Resumen ni altera el landing operativo de viewer. La protección fija de
  SEO/Analytics permanece cubierta.
- No hay migraciones, dependencias, requests ni cambios funcionales en informes.
  Verificación: `StrategicReportNavigationTest` 6 pruebas/83 aserciones, suite
  completa 453/3.151, Pint sobre PHP modificado, build Vite y
  `git diff --check` correctos.

## Reducción de amplificación de escrituras del sync mensual (2026-08-25)

- Se auditó `salesforce:sync-monthly-commercial --days=2`. La causa era el
  `upsert` incondicional de Leads y Activities, el `synced_at` nuevo en cada
  Lead, el `updated_at = now()` de summaries y la persistencia individual de
  Users con `raw_payload`. Una repetición idéntica generaba `UPDATE` aunque el
  estado funcional no cambiara.
- Se añadió `ChangedRowUpsert`, que por chunk carga en una consulta las filas
  locales, normaliza casts, fechas UTC, booleanos y JSON (incluyendo orden de
  claves y equivalencia `null`/cadena vacía), y separa `inserted`, `updated` y
  `unchanged` antes de escribir. La comparación usa todos los atributos de la
  proyección recibida; no depende únicamente de `LastModifiedDate`.
- Leads excluye `synced_at` de la decisión de cambio, pero lo actualiza junto
  con `updated_at` cuando cambia un atributo persistible. La reconciliación de
  ausentes ya no usa `synced_at` como marca de presencia: compara por chunks
  contra los Salesforce IDs activos observados en el run. Deleted/merged
  repetidos se clasifican sin volver a escribir.
- Tasks, Events y Users usan la misma clasificación por chunks. Summaries se
  siguen recalculando para todo el período, conservando las reglas matemáticas,
  pero solo se persisten si cambia el resultado; el recálculo incremental queda
  como optimización posterior para no introducir riesgo funcional en este lote.
- `saved` conserva compatibilidad y en Leads significa registros activos válidos
  procesados, no escrituras físicas. `active_inserted`/`active_updated`/
  `active_unchanged` desglosan ese universo; `persisted_inserted`/
  `persisted_updated`/`persisted_unchanged` incluyen también deleted/merged. Las
  claves compatibles `inserted`/`updated`/`unchanged` son aliases del total
  `persisted_*`. Leads añade `deleted_merged_changed`/
  `deleted_merged_unchanged`, y summaries añade `summaries_changed`/
  `summaries_unchanged`. `ReportSyncRun` conserva `summaries` como entero y
  publica el desglose adicional sin payloads ni datos personales.
- La metadata separa el último run completado del último run que cubre todo el
  período del dashboard. `salesforce_leads_synced_at`, `activities_synced_at`,
  `sync_run_id` y `sync_run_status` proceden del último `ReportSyncRun`
  completado aunque el scheduler solo haya sincronizado dos días;
  `dataset_cutoff_at` conserva el run con cobertura completa o el mínimo cutoff
  local como fallback. Los `synced_at` por fila quedan como fecha del último
  cambio real.
  El uso de `MAX(salesforce_leads.synced_at)` en alertas de atribución de
  Campañas se mantiene como señal de cambio de datos, evitando reconstrucciones
  tras consultas idénticas. La invalidación de caché por run se conserva para
  publicar el nuevo cutoff.
- Archivos modificados: comando mensual; servicios de Leads, Activities, Users
  y summaries; nuevo comparador `ChangedRowUpsert`; metadata del dashboard de
  Leads; pruebas unitarias de los cuatro syncs/summaries y prueba funcional del
  comando.
- Base de datos/configuración: sin migraciones, backfills, cambios de `.env` ni
  cambios MySQL. No se modificaron `binlog_format`, `binlog_row_image` ni
  compresión. No hay acciones manuales previas al despliegue.
- Seguridad: no se registran payloads, IDs, emails ni datos personales en las
  nuevas estadísticas. Se conserva el alcance SOQL y la autorización existente.
- Rendimiento: una lectura local por chunk (200 Leads; 500 Activities/Users/
  summaries) sustituye escrituras redundantes. El conjunto de IDs observados es
  proporcional a la ventana consultada; con la ventana operativa de dos días es
  acotado. `withoutOverlapping(30)` permanece activo.
- Pruebas: regresión específica final 21 tests/179 aserciones, incluyendo
  dashboard de 30 días con run incremental de dos días sin cambios locales;
  grupos Monthly Commercial, Leads, Campañas, Comisiones y auditorías
  190/1.370; suite completa 646/4.818. Pint correcto.
  `composer audit --locked --no-dev`: sin advisories.
  `git diff --check`: correcto. No hubo requests reales a Salesforce ni otros
  servicios externos.
- Medición recomendada tras despliegue autorizado: capturar posición de binlog
  y contadores Performance Schema inmediatamente antes y después de dos runs
  consecutivos con la misma ventana; usar el segundo run como AFTER estable.
  Correlacionar del `ReportSyncRun` los contadores `inserted`/`updated` con los
  deltas de `salesforce_leads`, `salesforce_activities`, `salesforce_users` y
  summaries. Persistirán las escrituras pequeñas del propio run/caché y cualquier
  cambio real ocurrido en Salesforce.
- Riesgo residual: el cálculo completo de summaries conserva su coste de CPU y
  lectura aunque ya no amplifique escrituras. La clasificación es previa al
  `upsert`; el lock programado evita solapamiento normal, pero ejecuciones
  manuales concurrentes siguen dependiendo de los índices únicos existentes.
# Evolución de cierres y responsables de comisiones (2026-08-28)

- Se unificó desde 2026-07 la meta editable de entregas: Delegaciones consume `area_manager.assignments.*.objectives.deliveries`; junio y meses anteriores conservan `delegations.goals`. Los contadores reales de ambos informes no se modificaron ni reconciliaron entre sí.
- Los cierres económicos admiten seis ámbitos independientes: comerciales, delegaciones, Area Manager, financieros, Call Center y Contact Center. Administrador prepara; Administrador o Dirección aprueban/reabren; Auditor no escribe.
- Call Center y Contact Center detallados quedan restringidos a Administrador tanto por pestaña como por resolución server-side y export detallado. Dirección recibe una superficie mínima de aprobación.
- El Auditor recibe una proyección final-only por entidad, estado, aprobador, fecha y alertas de jefe de tienda. No puede gestionar penalizaciones ni exportar datasets detallados.
- Salesforce Describe confirmó `Delegacion__c.DEL_BUS_Jefe_Tienda__c` como lookup a `User`. `Delegacion__History` existe, pero las consultas de solo lectura no devolvieron eventos de ese campo ni desde 2026-07-01 ni históricamente; por ello julio no puede afirmarse como reconstruido y se representa como histórico no verificable.
- Se añadió persistencia temporal local y el comando `salesforce:sync-delegation-managers --from=2026-07-01`. Requiere ejecutar migración y después el comando en cada entorno; el scheduler lo refresca diariamente a las 04:15. No se ejecutó sincronización ni migración en esta tarea.
- La comisión no se prorratea: el 100 % corresponde al último responsable verificable del periodo; varias identidades generan alerta no bloqueante que queda dentro de la fila canónica y, por tanto, del snapshot de Delegaciones.
- La verificabilidad exige cobertura temporal continua del mes. Los eventos de Field History generan intervalos; las observaciones diarias solo cubren cada día observado. Un evento antiguo o una lectura actual aislada no validan julio retroactivamente.
- Backfill controlado de julio: IT/Dirección debe confirmar cada delegación y ejecutar `commissions:record-delegation-manager-evidence` indicando Salesforce Delegation ID, Salesforce User ID, mes, fuente, referencia documental y quién registra. Las delegaciones no confirmadas permanecen como histórico no verificable. No se ejecutó ningún backfill.
- Los scopes `financials`, `call_center` y `contact_center` solo pueden cerrarse desde 2026-07; junio y meses anteriores mantienen los tres scopes históricos.
- El Auditor usa snapshot para scopes definitivos y dashboard canónico vivo con `includeDetails=false` para scopes abiertos, proyectando inmediatamente solo entidad y comisión final.
- Si Call Center se visualiza con fechas contractuales personalizadas, el panel de cierre informa el rango mensual y total canónico que se congelará; el snapshot nunca consume esos query parameters.
- Seguridad: no se sincronizan permisos `ReportUser`, no se consulta Salesforce durante el render y las identidades económicas usan Salesforce User ID.
- Corrección sénior final: los tres scopes nuevos se rechazan en backend antes de 2026-07; el Auditor usa datos vivos final-only en provisional/pending/reopened y snapshot en definitivo; tanto la vista como el endpoint JSON reducen el estado a situación, aprobador y fecha. Call Center informa el total mensual canónico cuando existen filtros contractuales personalizados y sus snapshots nunca consumen esos filtros.
- Cobertura histórica: un jefe solo es verificable si intervalos con Salesforce User ID cubren el mes completo sin huecos. Se cubren cero cambios con evidencia mensual, seguimiento diario completo, rotaciones de dos o tres responsables, huecos posteriores y observaciones puntuales insuficientes. Una cobertura sin responsable no se considera verificable.
- Backfill de julio: no se ejecutó. Tras confirmación real de IT/Dirección se registra por delegación con `commissions:record-delegation-manager-evidence`, Salesforce Delegation ID y User ID, mes, fuente permitida, referencia documental y registrador. La ausencia de confirmación conserva el warning explícito.
- Validación ejecutada: `CommissionGovernanceEvolutionTest` 9/28; `CommercialCommissionAuditProjectionServiceTest` 2/17; `CommissionVisibilitySecurityTest` 7/47; `CommissionMonthClosureTest` 16/120; `CommercialCommissionDashboardTest` 50/398; `ReportAccessManagementTest` 8/53; configuración/penalizaciones/Call Center/Contact Center 22/135; suite completa 725 pruebas/5.401 aserciones. Lint PHP de 26 archivos, compilación Blade y `git diff --check` correctos. Por restricción expresa no se ejecutó Laravel Pint.

## Correctivos de despliegue y UX de cierres de Comisiones (2026-08-28)

- Causa del `SQLSTATE 42S22`: la primera versión ya ejecutada de `2026_08_28_090000_create_salesforce_delegation_manager_history_table` no contenía metadata de cobertura, mientras el código posterior consultaba `coverage_from`. Se añadió la migración incremental `2026_08_28_100000_add_coverage_metadata_to_salesforce_delegation_manager_history_table`, segura tanto sobre el esquema legacy como sobre instalaciones nuevas.
- La migración añade solo cuando faltan `coverage_from`, `coverage_to`, `evidence_reference` y `recorded_by`, además del índice `sf_deleg_mgr_coverage_idx`. En filas legacy, `coverage_from` se deriva de `effective_at`; `coverage_to` permanece nulo y `history_verified` no se modifica. No se borran ni promocionan observaciones.
- Mientras la migración esté pendiente, `DelegationManagerHistoryResolver` inspecciona el esquema una vez por build, no consulta columnas ausentes y devuelve responsables no verificables con warning administrativo saneado. Delegaciones y la proyección del Auditor continúan cargando sin inventar responsables.
- La causa adicional del 500 al emitir warnings era la firma de `SanitizeLogRecords`: Laravel 13 entrega `Illuminate\Log\Logger`, no directamente `Monolog\Logger`. El tap admite ambos tipos y conserva el mismo procesador de redacción de secretos.
- Contact Center no tenía una regresión de fórmula. La traza llegaba al histórico de Delegaciones durante la construcción de superficies de Comisiones y fallaba antes del render. Tras el guard de esquema y el logger compatible, el tab de Administrador responde correctamente tanto vivo como desde snapshot definitivo.
- El subtab Operaciones usaba el trigger `deliveries` mientras su panel mensual se llama `operations`; la inicialización JavaScript ocultaba todos los paneles. Trigger y panel vuelven a compartir clave. Validación manual: Operaciones visible por defecto, cambio a Tasaciones y vuelta correctos, y cambio entre 59 comerciales sin panel vacío.
- Dirección dispone de una superficie consolidada con los scopes disponibles del mes. Los no preparados no ofrecen aprobación; los pendientes muestran una acción explícita por scope; los definitivos muestran aprobador, fecha, importe congelado y reapertura con motivo. Los primeros cuatro scopes reutilizan el dashboard activo para evitar builds duplicados; Call/Contact se calculan sin detalle y nunca se exponen operativamente.
- Seguridad: no se relajaron permisos. Solo Administrador abre detalle Call/Contact; Auditor conserva final-only y no puede preparar, aprobar, reabrir, exportar detalle ni gestionar penalizaciones. No hubo escrituras ni consultas a Salesforce.
- Rendimiento: el chequeo de esquema es por resolución batch. La superficie de Dirección no recalcula los cuatro dashboards navegables fuera del bloque activo; para revisarlos enlaza a su pestaña antes de aprobar. Los snapshots definitivos se reutilizan.
- Pruebas focalizadas correctas: histórico/migración 13/47, visibilidad y aprobaciones 11 pruebas, cierres 16/120, proyección Auditor 2/17, dashboard 50/404, Contact Center 2/27 y logging 3/11. La suite global ejecutó 734 pruebas/5.455 aserciones: 733 pasaron; el único fallo fue el benchmark ajeno `StockRecommendationCandidatePaginationTest` por 34,62 s frente a su umbral de 20 s, repetido aisladamente en 34,21 s. No se modificó Stock.
- Acciones manuales tras despliegue autorizado: ejecutar `php artisan migrate`, limpiar caché de aplicación/vistas según el procedimiento de despliegue y verificar Delegaciones/Auditor. No se ejecutó la migración sobre la base local o producción en esta tarea. Tampoco se ejecutó backfill de julio.
- Restricciones respetadas: no se ejecutó Laravel Pint ni formatters globales; no hubo commit, push, PR ni deploy.

## Preparación automática, Auditor por scope y evidencia de cierre (2026-08-28)

- Se separaron dos hechos independientes de Jefes de tienda. El responsable al cierre se obtiene de evidencia que cubre el último instante del mes y recibe inicialmente el 100 % de la comisión. La cobertura de rotaciones solo se declara verificada cuando intervalos confiables cubren todo el mes. Un jefe de cierre confirmado puede mostrarse con alerta de rotaciones no verificables; no se prorratea ni se afirma que fuera el único responsable.
- El backfill no copia observaciones actuales hacia julio. `commissions:record-delegation-manager-evidence` admite `--evidence-type=month_end|full_month` y `--dry-run`. Para lotes se añadió `commissions:import-delegation-manager-evidence <csv> --dry-run`; valida IDs Salesforce, catálogo local, fuente, referencia y registrador antes de una transacción única. No se ejecutó ningún backfill.
- Ejemplo de validación sin escritura: `php artisan commissions:import-delegation-manager-evidence storage/app/private/jefes-julio.csv --dry-run`. Cabeceras: `delegation_id,delegation_name,manager_id,manager_name,month,source,reference,recorded_by,evidence_type`. Solo una confirmación documental que cubra todo julio puede usar `full_month`; para confirmar exclusivamente quién estaba al cierre se usa `month_end`.
- La causa del 500 del Auditor era agotamiento de 128 MB al construir seis dashboards vivos en una petición. La proyección ahora obtiene metadata de seis estados pero construye únicamente `audit_scope`. Definitivo consume snapshot; provisional, pendiente o reabierto calcula solo ese scope con `includeDetails=false` y proyecta inmediatamente entidad/comisión final. Un fallo queda aislado como bloque no disponible, se registra sin datos sensibles y no se convierte en cero.
- Preparar ya no acepta checkboxes del navegador. `CommercialCommissionSourceReadinessService` comprueba metadata `report_sync_runs`, cobertura temporal, estado y freshness; un run completado con cero filas es válido. Los comandos de Opportunities, `Resena__c` comerciales y Tasaciones registran sus ejecuciones. Fuentes locales se validan por esquema, no por recuento.
- Las reseñas de Delegaciones se verifican mediante el estado técnico y `fetched_at` de `CommercialCommissionDelegationReviewsService`, que consume el endpoint interno y su caché. No se usa `salesforce_reviews` como indicador. Fallo, respuesta incompleta o caché desactualizada bloquean Preparar sin exponer URL ni credenciales.
- Al preparar se guarda el snapshot candidato y su `source_state`. Aprobar transforma exactamente esa versión en definitiva sin reconstruir el dashboard. Una reapertura conserva snapshots anteriores y una preparación posterior crea una versión nueva. Dirección lee el importe candidato; no recalcula los seis dashboards.
- La UI de Administrador es una tabla compacta de fuentes/estado/acción y deja approve/reopen únicamente bajo `Acciones excepcionales`. Dirección dispone de una tabla compacta con seis scopes, importe preparado, aprobador, fecha y acciones bajo demanda. Un rango contractual personalizado de Call Center no ofrece Preparar hasta volver al mes canónico.
- Archivos nuevos de esta iteración: servicios de readiness y evidencia, importador CSV y prueba de readiness. No hay migraciones adicionales a las ya descritas para el histórico.
- Validación actual: sintaxis correcta en los 33 PHP modificados y compilación Blade correcta. Focalizados: gobierno 16/60; proyección Auditor 3/22; readiness 3/9; visibilidad/seguridad 11/78; cierres 16/120; Call Center 6/45; permisos 8/53; regresión específica de Oscar/snapshot 1/10. Suite completa: 741 pruebas y 5.483 aserciones; 740 pasaron. El único fallo fue el benchmark preexistente `StockRecommendationCandidatePaginationTest`: 43,47 s frente a su umbral de 20 s. Stock no se modificó. `git diff --check` correcto. No se ejecutó Pint, migración, sincronización ni servicio externo.

## Selector mensual del Auditor y Jefes fuera del catálogo comercial (2026-08-31)

- El Auditor puede seleccionar cualquier mes entre julio de 2026 y el mes actual. El selector conserva `audit_scope`, y los enlaces de scope conservan `month`; el backend limita meses anteriores a julio y meses futuros sin construir dashboards adicionales. Las etiquetas se generan con Carbon en español, sin hardcodear nombres de meses.
- Se mantiene la restricción final-only y un único dashboard económico por request: el selector se construye localmente y no consulta Salesforce ni activa los otros cinco scopes.
- La validez de un Jefe de tienda ya no depende de `salesforce_users`. La identidad canónica sigue siendo el Salesforce User ID del lookup `Delegacion__c.DEL_BUS_Jefe_Tienda__c`; el histórico persiste ID y nombre sin foreign key ni creación de `ReportUser`/`SalesforceUser`.
- El import CSV conserva validación estricta, dry-run y transacción atómica. `manager_id` debe ser un Salesforce User ID de 15/18 caracteres con prefijo `005`, pero su ausencia en `salesforce_users` ya no bloquea el backfill. El catálogo local de delegaciones, fuente, referencia, registrador, mes y tipo de evidencia siguen siendo obligatorios.
- La sincronización obtiene el nombre actual mediante `DEL_BUS_Jefe_Tienda__r.Name`. Solo los IDs históricos o relaciones sin nombre se resuelven con una única consulta batch a `User`; no existe consulta por delegación ni se amplía el universo de la sincronización comercial.
- No hay migraciones, cambios de esquema, variables de entorno ni acciones manuales nuevas. No se ejecutó el CSV de julio, ninguna sincronización real ni escritura en Salesforce.
- Pruebas nuevas: import dry-run con manager externo, persistencia sin crear usuarios/permisos, manager ya presente, rollback atómico; sincronización de un Area Manager como Jefe, lookup nulo y resolución histórica batch; selección julio/agosto, locale español, límites temporales, conservación mutua de mes/scope y un único scope vivo.
- Validación focalizada final de esta iteración: `23/152` en import, sync de Jefes, proyección Auditor y seguridad/selector; además cierres `16/120`, permisos `8/53` y sync de usuarios existente `4/19`. Suite completa: 750 pruebas/5.497 aserciones, 743 correctas. Permanecen siete fallos del working tree previo: cuatro cálculos de Delegaciones, una penalización financiera, la meta histórica junio/julio y una auditoría de calidad de Leads; no se modificaron porque esta tarea no autoriza cambios económicos ni de Leads. Compilación Blade y lint PHP correctos. No se ejecutó Laravel Pint.

## Alertas de Jefes y presentación final-only del Auditor (2026-08-31)

- La alerta funcional de Jefes de tienda ya no depende de cobertura histórica completa. Cero, uno o dos Salesforce User ID distintos demostrados no generan aviso; únicamente tres o más generan una advertencia no bloqueante con la cantidad real y el mes localizado en español. Se mantienen internamente los estados de responsable al cierre y cobertura de rotaciones, sin borrar evidencia ni prorratear la comisión.
- Las superficies de Administrador, Dirección y Auditor filtran las alertas mediante `store_manager_distinct_count > 2`, no mediante búsquedas en mensajes humanos. Esto también evita presentar como incidencias las advertencias antiguas congeladas en snapshots legacy que no contienen un contador superior al umbral.
- La proyección reducida del Auditor para Delegaciones incorpora solo `manager_name`, además de delegación y comisión final. No expone Salesforce User ID, referencias, evidencias ni histórico. Los demás scopes mantienen su contrato anterior.
- Los estados visibles del Auditor se proyectan como `Provisional`, `Pendiente de aprobación`, `Definitivo` y `Reabierto`. `Definitivo` reutiliza la variante existente `type-pill group` (verde); pendiente y reabierto usan `type-pill pending`.
- Inspección de solo lectura del snapshot definitivo local de Delegaciones de julio: versión 2, 34 filas; las 34 contienen `store_manager_name` y el ID interno del responsable. Ninguna contiene un contador de responsables utilizable y las 34 conservan el antiguo texto de cobertura incompleta. No se modificó el snapshot: el Auditor puede mostrar directamente el nombre congelado y la proyección ignora los avisos legacy sin contador. Un snapshot aún más antiguo sin `manager_name` muestra `No verificable` sin recalcular ni inventar el responsable.
- No hubo cambios de fórmulas, sincronizaciones, readiness, preparación/aprobación, CSV/backfill, base de datos ni configuración. No se ejecutaron sincronizaciones, backfills, migraciones ni reaperturas.
- Validación focalizada: proyección Auditor, visibilidad, snapshots, cierres y permisos `36/277`; resolver e histórico `14/51`. Suite completa: 754 pruebas/5.535 aserciones, 747 correctas. Persisten exactamente los siete fallos previos ya documentados: cuatro cálculos de Delegaciones, import de penalización financiera, meta histórica junio/julio y calidad de Leads. Lint PHP de los ocho archivos PHP afectados correcto. Compilación Blade y `git diff --check` correctos. No se ejecutó Laravel Pint.

## Cierre final de Comisiones y HTTPS tras proxy (2026-08-31)

- Se localizó la última superficie que mostraba avisos legacy de cobertura: `CommercialCommissionSourceReadinessService` copiaba sin filtrar `dashboard.warnings` hacia la preparación de Administrador. Ahora elimina únicamente alertas asociadas estructuralmente a filas de Jefes con contador `<=2` y conserva/reincorpora las de `store_manager_distinct_count > 2`. Los estados reales del endpoint de reseñas, oportunidades y demás fuentes permanecen intactos y pueden seguir bloqueando preparación.
- La causa del Mixed Content era que Laravel recibía HTTP desde el reverse proxy y, al no existir proxies confiables, ignoraba `X-Forwarded-Proto: https`. `request()->getScheme()` y las URLs derivadas de `fullUrlWithQuery()`/`route()` quedaban en `http`; no era un fallo específico de los tabs.
- `bootstrap/app.php` sustituye el middleware oficial por `TrustConfiguredProxies`, una extensión mínima del `TrustProxies` de Laravel que consume la lista cacheable de `config/app.php`. Se confían `X-Forwarded-For`, host, puerto, protocolo y prefijo mediante las constantes estándar. No se acepta `*`, no se hardcodea dominio, no hay parser propio ni `URL::forceScheme`; local HTTP permanece operativo y un header HTTPS desde origen no confiable se ignora.
- Producción debe configurar `APP_URL=https://informes.app.hrmotor.com`, `TRUSTED_PROXIES` con la IP/CIDR real del proxy y asegurar `X-Forwarded-Proto: https`. Después debe limpiar/recachear configuración. No se modificó `.env` ni el proxy desde esta tarea.
- Los seis fallos económicos previos de Comisiones tenían una causa común no económica: `CarbonImmutable::createFromFormat('Y-m', ...)` heredaba el día actual. Ejecutado un día 31, junio desbordaba a julio y activaba la meta compartida, además de desplazar operaciones, reseñas y una fila de penalización. El formato `!Y-m` reinicia fecha/hora antes de `startOfMonth`; el import usa también formatos parciales reiniciados. No se cambiaron fórmulas, tramos ni universos.
- Fallos corregidos: cuatro métodos de `CommercialCommissionDashboardTest` sobre meta/bonus, agrupación de rentabilidad, alias/meta y comisión de reseñas; `CommercialFinancingPenaltyImportTest::test_importa_por_email_mes_y_sustituye_el_mes_previamente_cargado`; y `CommissionGovernanceEvolutionTest::test_july_delegation_goal_is_derived_from_area_manager_while_june_keeps_legacy_goal`. Los seis focalizados pasan con 61 aserciones.
- El séptimo fallo, `LeadVentaAndQualityAuditTest::test_incidencias_de_calidad_auditan_exactamente_el_kpi_y_no_fusionan_nombres`, permanece aislado. Test y `SalesforceLeadDashboardDatasetService` no difieren de `HEAD`. La implementación vigente excluye de totales (`INCLUDE_UNCLASSIFIED_IN_TOTALS`) el lead sin comercial cuya delegación también queda sin clasificar; por ello KPI y auditoría devuelven cero mientras el fixture espera su ID. No se alteró Leads ni su expected sin una decisión funcional de ese dominio.
- Pruebas nuevas de proxy: una request desde proxy confiable genera HTTPS para los seis tabs y URLs de formularios/exports; un origen no confiable no puede falsificar protocolo; local sin forwarded headers conserva HTTP. Readiness prueba que desaparece el warning legacy, se conserva un warning legítimo de caché y una rotación de tres Jefes sigue siendo no bloqueante.
- Validación: nuevos focalizados de proxy/readiness `9/33`; seis regresiones de Comisiones `6/61`; suite completa final `760` pruebas y `5.589` aserciones, con `759` correctas y únicamente el fallo independiente de Leads descrito. No se ejecutó Laravel Pint, Salesforce, backfill, migración, reapertura, commit, push, PR ni deploy.

## Readiness conservador de reseñas de Delegaciones (2026-09-01)

- `CommercialCommissionSourceReadinessService` deja fuera de la validación del endpoint exclusivamente filas con `reviews_technical_status=not_applicable` que ya demuestran ausencia total de materialidad: objetivo y entregas no positivos, objetivo no alcanzado y rentabilidad, prima previa a reseñas, comisión de reseñas y comisión total exactamente a cero.
- La excepción no cambia `delegation_rows`, estados técnicos, contadores, fechas, fórmulas ni mapping de ubicaciones. Una fila residual permanece visible como `not_applicable`; únicamente deja de exigir una consulta que no puede alterar su resultado económico.
- Cualquier campo requerido ausente/no numérico, cualquier materialidad o cualquier estado distinto de `available`/`not_applicable` conserva el bloqueo. `not_configured`, `transport_error`, `remote_error`, `unavailable` y estados desconocidos siguen siendo errores. Las filas `available` continúan sujetas al TTL de `reviews_fetched_at`.
- Si todas las filas son `not_applicable` e inertes, reseñas queda `ready` sin falsear `fetched_at`; en una mezcla, freshness se calcula solo sobre filas realmente aplicables. No se añadieron consultas SQL/HTTP, migraciones, variables de entorno, frontend ni assets.
- Validación: readiness `22/67`, dashboard de Comisiones `50/404`, suite completa `777/5.654`, Pint focalizado correcto y `git diff --check` correcto. No se consultó Salesforce ni el endpoint real y no hubo commit, push, merge ni deploy.

# Auditoría preparatoria de campos Salesforce (2026-09-01)

## Resumen

- Se auditó el recorrido actual de procedencia, canal, medio, portal,
  delegación y adquisición desde SOQL hasta tablas, resolvers, datasets,
  informes y exports.
- Se creó `docs/auditoria-migracion-campos-salesforce.md` porque la documentación
  existente está separada por informe y no había una matriz transversal capaz
  de registrar las colisiones entre Leads, Campañas, Calls, Opportunities y
  SEO sin duplicar o mezclar sus reglas.
- Se añadieron pruebas de caracterización para `LeadPortalResolver`, el universo
  legacy exacto de `CampaignLeadSyncService`, `dryRun`, fallback SOQL, doble
  upsert y prioridades auxiliares de Calls y Opportunities.
- No se modificó PHP productivo, SOQL productivo, frontend, rutas, configuración,
  esquema, datos ni reglas de negocio.

## Línea base Git

- Rama: `main`.
- Commit: `4a4037a1036f0ce32800e003abdb571289cd10a1`.
- Estado inicial: limpio; `origin/main` coincidía con HEAD.
- El commit de referencia solicitado
  `a6b7ef768d0c261e18508e902b846abfffc12707` no existe en los objetos Git
  locales. No fue posible calcular ahead/behind o merge-base y no se hizo fetch,
  reset ni checkout para alterar la línea base.

## Archivos modificados

- Nuevo `docs/auditoria-migracion-campos-salesforce.md`: matriz, flujos,
  comportamiento real, colisiones, doble escritura, riesgos y bloqueos.
- Modificado `docs/decisiones-negocio-pendientes.md`: decisiones que bloquean la
  migración futura, sin resolverlas.
- Nuevo `tests/Unit/LeadPortalResolverCharacterizationTest.php`: canal,
  prioridades, normalización, vacíos, fallback y source actuales.
- Nuevo `tests/Feature/CampaignLeadSyncCharacterizationTest.php`: filtro y SELECT
  legacy, cinco candidatos, exclusión, dry-run, fallback y doble upsert.
- Modificado `tests/Unit/OpportunityPortalResolutionTest.php`: prioridad del
  portal en el Lead relacionado.
- Modificado `tests/Feature/SalesforceCallSyncServiceTest.php`: consulta auxiliar
  y prioridad del Lead cuando `Task.Portales__c` no clasifica.
- Modificado este handoff. No se actualizó `PROJECT_CONTEXT.md` ni
  `DECISIONS.md`: no cambió arquitectura ni se adoptó una decisión difícil de
  revertir.

## Decisiones adoptadas

- Mantener exactamente las prioridades y universos existentes.
- Tratar `salesforce_leads.fuente_origen` y `.medio_origen` como columnas legacy
  alimentadas por `LEA_SEL_*`; no reutilizarlas para API Names nuevos.
- Documentar `Medio_origen__c` de SEO como integración existente aislada, no
  como precedente para Leads/Campañas.
- Congelar mediante test la doble escritura peligrosa de Campañas sin corregirla
  en esta fase.

## Base de datos y configuración

- Sin migraciones, nuevas columnas, índices, backfill ni cambios de `.env`.
- Sin configuración manual necesaria para esta fase.

## Seguridad

- No se usaron credenciales reales ni se llamó a Salesforce.
- Los clientes Salesforce de tests son mocks/stubs y usan datos sintéticos.
- No se escribieron tokens, secretos, datos personales ni payloads productivos
  en tests o documentación.
- Los endpoints y controles de autorización no cambiaron.

## Rendimiento

- No se añadieron queries de producción ni se cambiaron ventanas, chunks,
  reintentos, upserts, índices o cachés.
- La fase futura debe evaluar crecimiento del SELECT y del OR Salesforce,
  volumen adicional, doble escritura, backfill y reatribución masiva.

## Pruebas y verificaciones

- Línea base relacionada antes de cambios: `php artisan test` sobre 8 archivos
  relacionados: 115 pruebas, 795 aserciones, todo correcto.
- Caracterización inmediata: 25 pruebas, 106 aserciones, todo correcto. De
  ellas, 18 casos son nuevos (incluidos datasets del data provider).
- Suite relacionada final de Leads, Campañas, Calls, Opportunities,
  sincronizadores y SEO: 160 pruebas, 993 aserciones, todo correcto.
- Suite completa `php artisan test`: 778 pruebas, 5.679 aserciones, todo
  correcto.
- `php vendor/bin/pint --test` sobre los cuatro PHP modificados: correcto.
- `composer validate --no-check-publish --strict`: correcto.
- `composer audit --locked --no-dev`: sin vulnerabilidades conocidas.
- `npm run build`: correcto. Vite avisó de `/images/login-bg.jpg` resuelta en
  runtime y de una deprecación Node; no son fallos de este cambio. Los hashes
  generados por el build se restauraron porque no hubo cambios frontend.
- `git diff --check`: correcto.
- Fallos preexistentes observados: ninguno en las suites ejecutadas.
- Fallos introducidos: cero.

## Acciones manuales necesarias

- Ninguna para desplegar esta fase documental/de pruebas.
- Antes de implementar la migración, Dirección debe resolver las diez decisiones
  registradas en la auditoría y debe verificarse la metadata/FLS real de los API
  Names candidatos en un proceso separado y de solo lectura.

## Riesgos y pendientes

- Crítico: colisión semántica de columnas locales legacy y API Names nuevos.
- Crítico: ampliar el filtro Campañas modificaría universo y volumen.
- Crítico: el upsert parcial de Campañas puede sobrescribir columnas generales
  con `null`; además no hay transacción entre las dos tablas.
- Alto: prioridades diferentes entre dashboard, canalización legacy, Calls y
  Opportunities.
- Alto: Exposición tiene fallbacks exclusivos de owner/comercial.
- Pendientes funcionales completos en
  `docs/auditoria-migracion-campos-salesforce.md` y
  `docs/decisiones-negocio-pendientes.md`.

## Confirmación de no regresión

- Universo: NO modificado.
- Conteos: NO modificados.
- Reglas de negocio: NO modificadas.
- Prioridades: NO modificadas.
- Campos Salesforce nuevos: NO integrados.
- SOQL productivo: NO modificado.
- Backfill: NO realizado.
- Producción: NO modificada.

# Integración segura de campos Salesforce (Tarea 2, 2026-09-01)

## Resumen

- Metadata real de Lead validada con `SalesforceClient::describe('Lead')` y un
  SELECT de solo lectura: 14/14 campos existen y son consultables. No se
  imprimieron datos de Lead, URLs, tokens ni credenciales.
- Migración aditiva para conservar raw nuevo y legacy simultáneamente en
  `salesforce_leads` y `campaign_salesforce_leads`: clasificación 255,
  UTM 70, adquiridos legacy 255 y traza JSON. Sin índices nuevos.
- Resolver puro central para valor efectivo, campo ganador, fallback, conflicto
  y raw por fuente, canal, medio, delegación y cinco UTM.
- El sync mensual obtiene/persiste los nuevos campos como opcionales. Su query
  reducida omite esas columnas para no borrar valores previos.
- Campañas mantiene exactamente el WHERE legacy. Enriquece únicamente los Leads
  que ya pertenecían al universo y un Lead UTM-only sigue excluido.
- Se corrigió la doble escritura: Campañas conserva columnas generales y
  `raw_payload`; solo completa/actualiza adquisición y UTM no vacíos. Carga
  existentes por chunk, escribe en batch y usa una transacción corta por chunk.
- No se migraron los consumidores funcionales de Leads, Llamadas,
  Reservas/Ventas ni el attribution builder; los conteos visibles no cambian.

## Archivos

- Nuevos: migración `2026_09_01_090000_add_salesforce_lead_origin_and_utm_fields`,
  `SalesforceLeadFieldResolver` y tests del resolver/migración.
- Modificados: modelos `SalesforceLead` y `CampaignSalesforceLead`, sync mensual,
  sync de Campañas, tests de ambos sync, auditoría transversal, decisiones de
  negocio y este handoff.
- Eliminados: ninguno. No se actualizan `PROJECT_CONTEXT.md` ni `DECISIONS.md`:
  no cambia el límite de módulos ni se adopta una arquitectura difícil de
  revertir; se implementan reglas funcionales ya aprobadas.

## Base de datos y configuración

- Requiere ejecutar la nueva migración antes de activar el código.
- No hay variables de entorno, dependencias, índices ni configuración nueva.
- No se ejecutó migración sobre la base local, backfill ni resincronización.

## Seguridad y rendimiento

- Salesforce se usó solo mediante describe/SELECT. No hubo DML, secretos en
  fixtures o datos productivos en documentación.
- No hay request por Lead, describe en runtime ni N+1. Se conservan chunks y
  retries; la consulta SQL adicional de Campañas es una por chunk de 100.
- Las transacciones empiezan después de la llamada Salesforce y solo abarcan
  las dos escrituras locales. El `raw_payload` general completo nunca se
  reemplaza por el payload parcial de Campañas.

## Pruebas y verificaciones

- Baseline `php artisan test`: 795/795, 5.733 aserciones. Una primera pasada en
  competencia con metadata excedió el benchmark Stock; aislado pasó 2/2 (13) y
  la repetición completa secuencial quedó verde.
- Resolver final: 17/17, 80 aserciones.
- Focal sync + migración: 24/24, 221 aserciones.
- Regresión Leads/Campañas/Llamadas/Opportunities/Reservas/Comisiones: 143/143,
  1.069 aserciones.
- Suite completa final `php artisan test`: 816/816, 5.880 aserciones, correcta.
- Pint focal sobre los 10 PHP de esta tarea: correcto. El Pint global detecta
  deuda de formato preexistente en numerosos archivos ajenos; no se reformateó
  código fuera del alcance.
- `composer validate --no-check-publish --strict`: correcto.
- `composer audit --locked --no-dev`: sin vulnerabilidades conocidas.
- `npm run build`: correcto; avisos no bloqueantes ya conocidos de
  `login-bg.jpg` en runtime y deprecación Node. Se restauraron exclusivamente
  los artefactos generados porque no existe cambio frontend.
- `git diff --check`: correcto. Fallos introducidos: cero.

# Correctivo PR #27 — hidratación legacy de Campañas (2026-09-03)

- Se restauró exactamente la política histórica de
  `fillCampaignFieldsFromRawPayload()` para los doce campos ya consumidos en
  `main`: un valor local no válido según `CampaignValueNormalizer` puede
  recuperarse desde un raw legacy informado.
- Los campos incorporados por la migración permanecen en un bloque separado con
  política blank-only. Un placeholder nuevo no vacío sigue siendo autoritativo
  y no se sustituye desde `raw_payload`.
- El gate, WHERE, Meta Direct Form, first touch, claiming, Opportunities y la
  resolución efectiva de Fase 6 no cambian. No hay consultas, migraciones,
  dependencias, PII ni accesos externos nuevos.
- Regresión focal específica: 13 tests y 28 aserciones. Focal completo de
  Campañas: 97 tests y 748 aserciones. Suite completa: 856 tests y 6.155
  aserciones. Pint write + `--test` sobre los dos PHP del PR: correcto.
- No se ejecutaron backfills, sincronizadores reales ni escrituras en
  Salesforce, Meta o Google. No requiere acciones manuales adicionales al
  despliegue ordinario una vez aprobado el PR.

# Fase 6 — Migración de atribución de Campañas (2026-09-03)

## Resumen y decisiones

- Base utilizada: `origin/main` en
  `95d2254c2b8a9f0c31a71325e17bbea9732dddc5`. Rama:
  `feature/salesforce-campaign-attribution-migration`.
- El WHERE del sync y el gate del builder siguen siendo legacy. Los Leads UTM-only
  continúan excluidos y Meta Direct Form conserva su admisión por portal Meta más
  fuente legacy Facebook.
- Tras admitir el Lead, `SalesforceLeadFieldResolver` resuelve de forma
  independiente campaña, ID, fuente adquirida, medio adquirido y contenido.
  Cualquier nuevo no vacío gana, incluidos placeholders; solo null/vacío/
  whitespace usa fallback.
- Matching, first touch, claiming, deduplicación y ambigüedad no cambian de
  algoritmo. `matched_source_field` identifica el API Name ganador. La versión
  de regla pasa a `2026-09-03.1`.
- La clasificación efectiva para Meta usa `Fuente_origen__c` →
  `LEA_SEL_Fuente_Origen__c` después del gate. `source_acquired` y
  `medium_acquired` usan las parejas UTM adquiridas, no `LEA_SEL_*`.

## Archivos, base de datos y operación

- Producción: `CampaignAttributionBuilderService`.
- Pruebas: nueva regresión `CampaignAttributionFieldMigrationTest`.
- Documentación: auditoría Salesforce, informe de Campañas, documentación
  general, decisiones pendientes y este handoff.
- Sin migraciones, esquema, configuración, frontend ni dependencias. La lectura
  mantiene chunks y consultas existentes; la resolución es O(1) en memoria por
  Lead y no añade N+1 ni llamadas externas.
- `raw_payload` solo hidrata columnas vacías; no sustituye valores locales
  informados y no se copia a trazas. Los diagnósticos agregan campos ganadores
  por dimensión sin nombres, emails ni teléfonos.

## Validación y pendientes

- Baseline focal previo: 84 tests, 720 aserciones, correcto.
- Focal tras implementación: 94 tests, 742 aserciones, correcto.
- Suite completa: 853 tests, 6.149 aserciones, correcta. Pint se aplicó en modo
  write y `--test` quedó verde sobre los dos PHP modificados.
- Composer validate: correcto. Composer audit PHP: sin vulnerabilidades
  conocidas. Build Vite: correcto; los artefactos regenerados se restauraron al
  no existir cambio frontend. `git diff --check`: correcto.
- `npm ci` informó 5 advisories de desarrollo del lock actual (3 high, 2
  critical); `npm audit --omit=dev` informó 0 vulnerabilidades de producción.
  No se modificaron dependencias dentro de esta migración funcional.
- No se ejecutaron sincronizaciones reales, backfill ni escrituras en
  Salesforce/Google/Meta. Continúa pendiente validar con datos autorizados la
  semántica de `utm_id__c` por plataforma y medir el volumen UTM-only.

# Fase 5 — Procedencia nuevo → legacy en Reservas/Ventas (2026-09-03)

## Resumen y archivos

- `SalesforceOpportunitySyncService` prioriza `Lead.Fuente_origen__c` cuando
  una Opportunity no tiene `Portal__c` concluyente. El fallback específico se
  mantiene como `Portal_Text__c` → `LEA_SEL_Fuente_Origen__c` →
  `Fuente_Nuevo__c`.
- Se ampliaron las pruebas de resolución, sync, reproceso y fallback
  `leads_raw`, además de la documentación de auditoría, Reservas/Ventas,
  contraste general y decisiones pendientes.
- No se modificaron `OpportunityPortalNormalizer`, el comando de reproceso, el
  dataset, modelos, migraciones, esquema, frontend ni otros informes.

## Decisiones, seguridad y rendimiento

- `SalesforceLeadFieldResolver` es la autoridad para null/vacío/whitespace. Un
  valor nuevo no vacío, incluso placeholder o no normalizable, selecciona el
  Lead y bloquea legacy, fuente de Opportunity y fallbacks posteriores.
- `Opportunity.Portal__c` concluyente conserva prioridad absoluta. El matching
  por email/teléfono, `CreatedDate DESC`, chunks y todos los WHERE permanecen
  intactos; sync y reproceso comparten `resolvePortalForRecord()`.
- La traza añade exclusivamente fuente nueva, legacy, campos ganadores,
  fallback y conflicto. No añade teléfono, email, nombres ni payloads completos.
- `leads_raw` lee `Fuente_origen__c` desde `raw_payload`; no requiere columna ni
  consulta adicional. No hay N+1 ni consultas remotas por Opportunity.

## Base de datos, validación y operación

- Base: `origin/main` en `29210aae97fc329dc7bf41fc855a1c7e791e90ae`.
- Migraciones/configuración: ninguna. No requiere variables de entorno nuevas.
- PHP, Composer y Pint no estaban accesibles localmente al iniciar la tarea;
  la validación ejecutable queda registrada en la entrega final y deberá
  completarse en CI antes del merge.
- Baseline, pruebas focales, suite, Pint y Composer no se ejecutaron por esa
  limitación. La revisión estática de imports/constructores y
  `git diff --check` fueron correctas.
- No se ejecutaron sync Salesforce, reproceso histórico, backfill ni escrituras
  remotas. Acción posterior: abrir PR y validar CI; no ejecutar reproceso de
  datos como parte de esta fase.

## Riesgos pendientes

- La clasificación histórica no cambia hasta un reproceso posterior aprobado.
- `CampaignAttributionBuilderService` y las decisiones pendientes de matching
  temporal/ConvertedOpportunityId continúan expresamente fuera de alcance.

# Fase 3 — Clasificación nuevo → legacy de Leads (2026-09-02)

## Resumen

- Se resolvió el residuo de merge de este documento conservando completas las
  secciones de Tasador y coherencia UTM.
- `LeadClassificationResolver` compone el resolver central de campos nuevos
  con `LeadPortalResolver` como fallback legacy inalterado. Fuente, canal,
  medio y delegación priorizan sus nuevos raw persistidos únicamente cuando no
  son null, vacíos o whitespace.
- Sync, dashboard y el backfill local emplean la misma composición. El
  dashboard recalcula desde raw locales y no confía en `resolved_*` heredados.
  Los audit outputs incorporan raws, resolución, conflicto y fallback por
  dimensión. No se ejecutó el backfill.

## Alcance y seguridad

- Sin cambios de WHERE, universo de Leads, KPIs no clasificatorios,
  delegación comercial, Calls, Reservas/Ventas ni funcionalidad de Campañas.
- No se hicieron DML Salesforce, backfills históricos, migraciones, cambios de
  configuración ni consultas remotas durante la lectura del dashboard.

## Validación pendiente de entorno

- La sesión no expone un ejecutable PHP (ni `PATH` ni las rutas Herd locales
  habituales), por lo que las pruebas, Pint y verificaciones Composer quedan
  pendientes de ejecutarse en un entorno con PHP disponible antes de integrar.

## Corrección de revisión: autorización y trazabilidad

- La clasificación visible de delegación sigue usando nuevo → legacy, pero el
  scope de autorización usa una delegación interna calculada exclusivamente
  con la cadena legacy previa y el fallback contextual de Exposición. Así, un
  valor de `Delegacion_procedencia__c` no amplía ni retira permisos.
- La auditoría ahora muestra la delegación normalizada final y su origen
  efectivo. Cuando Exposición resuelve fuera de `field_resolution`, la traza
  identifica `persona_que_trabajo_delegation`, `owner_delegation` o
  `salesforce_users.user_delegation`, sin falsear un API Name Salesforce.
- Se añadieron regresiones de scope, fallback contextual, materialización del
  sync y backfill local. No se ejecutaron en esta sesión por la ausencia del
  runtime PHP/Composer; deben validarse en CI antes de integrar.

## Corrección CI PR #24: normalización y CSV

- El CI detectó expectativas no canónicas: `Madrid` y `HR MOTOR MADRID`
  normalizan a `Madrid General`; se corrigieron exclusivamente las assertions
  de Fase 3, sin cambiar el normalizador ni la autorización.
- El CSV de conciliación serializa las trazas de resolución estructuradas como
  JSON UTF-8 al emitir cada celda. Las respuestas JSON conservan los arrays y
  los booleanos CSV siguen siendo `Si`/`No`. No se afirma CI verde hasta que
  GitHub complete la nueva ejecución.

# Fase 4 — Procedencia nuevo → legacy de Llamadas (2026-09-02)

- Se añadió una política pura específica de Calls; no usa el resolver del
  dashboard de Leads porque su prioridad legacy es distinta. `Fuente_origen__c`
  gana únicamente en la clasificación visible cuando el fallback relacionado
  ya aplica; null/vacío/whitespace conservan `Portal_Text__c` →
  `LEA_SEL_Fuente_Origen__c` → `Fuente_Nuevo__c`.
- Sync y reproceso local comparten la política. El reproceso obtiene Leads por
  lote desde persistencia local y conserva la clasificación previa si falta un
  Lead necesario; no consulta Salesforce ni se ha ejecutado sobre datos reales.
- La clasificación operacional legacy permanece separada para origen, duración
  y overflow. Se incrementó `CallClassificationRules::VERSION` por el cambio
  de política visible. No cambiaron Task WHERE, equipos, delegaciones, zonas,
  estados, universos ni otros informes.
- Correctivo de revisión: si el reproceso necesita un Lead pero este no existe
  localmente, conserva `portal_resolved`, fuente de resolución y los cuatro
  valores operativos persistidos (`call_origin`, duración ajustada, overflow y
  motivo), dejando `lead_unavailable_locally` en la traza. Nunca usa el portal
  visible nuevo como sustituto del portal operativo legacy.

## Acciones manuales y pendientes

- En despliegue: aprobar/ejecutar migración y después sincronizar ventanas
  ordinarias según el runbook; esta tarea no ejecuta backfill histórico.
- Pendiente técnico: semántica de `utm_id__c` por plataforma, casos reales
  Google/Meta, medición UTM-only fuera del universo legacy y diseño del backfill.
- Pendiente de implementación: migrar conscientemente Calls,
  Reservations/Sales y `CampaignAttributionBuilderService` en tareas separadas.

## Confirmación

- Universos de Leads, Campañas, Opportunities y Tasks: NO modificados.
- Conteos y clasificación visible: NO modificados.
- `CampaignAttributionBuilderService`: NO modificado.
- Backfill, escritura Salesforce, producción y frontend: NO modificados.
- Campos legacy eliminados o reutilizados: NO.

# Desglose de compras Tasador (2026-09-01)

## Resumen y decisiones

- Desde junio de 2026, `buildAppraiserMonthlySummaryRow()` mantiene un único
  tramo calculado sobre el total conjunto de oportunidades `Tasacion` y
  `Cambio`, pero ahora publica también sus importes desglosados.
- `appraisals_amount` y `changes_amount` se calculan con el mismo rate y
  `purchases_amount` se deriva de su suma. La comisión final continúa usando
  exclusivamente `purchases_amount`, por lo que el correctivo no duplica ni
  modifica el importe pagado.
- No se modificaron tramos, universos, filtros, detalle de compras, lógica
  histórica anterior a junio, frontend ni contratos públicos.

## Archivos y operación

- Modificados: servicio del dashboard comercial, su prueba feature, cálculo
  funcional documentado y este handoff.
- Base de datos, migraciones, configuración, variables de entorno y assets: sin
  cambios. No requiere acciones manuales distintas del despliegue ordinario.

## Seguridad y rendimiento

- El cálculo reutiliza las operaciones ya cargadas, sin SQL, HTTP ni Salesforce
  adicionales. Las colecciones se separan una vez y mantienen complejidad O(n).
- No se incorporan IDs, nombres reales, credenciales ni datos de producción.

## Pruebas

- Regresiones focalizadas iniciales del Tasador: 5 pruebas y 52 aserciones,
  correctas. Cubren 8 Tasaciones + 2 Cambios, tipos aislados, tramo 0-7 y el
  escenario vigente con ventas, financiación y rapidez.
- Test exacto preexistente del Tasador: 1/1 y 15 aserciones. Dashboard completo:
  54/54 y 446 aserciones. API de Comisiones: 22/22 y 138 aserciones.
- Suite completa: 820/820 pruebas y 5.922 aserciones, correcta. Pint focal sobre
  los dos PHP modificados, lint PHP y `git diff --check`: correctos.

# Corrección de coherencia UTM en doble escritura (2026-09-01)

## Resumen

- Causa: el upsert secundario de Campañas mezclaba correctamente los diez raw
  de adquisición/UTM, pero no leía ni actualizaba `field_resolution`; una fila
  general podía conservar una resolución UTM calculada sobre valores antiguos.
- Solución: la lectura masiva existente incorpora `field_resolution`. Después
  de aplicar la preservación incoming no vacío → incoming / vacío → existente,
  recalcula los cinco nodos UTM con `SalesforceLeadFieldResolver` y los mezcla
  sobre el JSON general existente.
- Autoridad: Campañas solo puede sustituir `utm_campaign`, `utm_id`,
  `utm_source`, `utm_medium` y `utm_content`. Conserva exactamente `source`,
  `channel`, `medium`, `delegation`, cualquier otro nodo y `raw_payload`.
- Robustez: JSON nulo, parcial o inválido produce cinco nodos UTM válidos sin
  inventar dimensiones generales ni bloquear el chunk.
- Rendimiento/atomicidad: una única lectura por chunk de 100, upsert masivo,
  misma transacción corta y mismos retries; sin N+1 ni llamadas externas.

## Archivos y alcance

- Modificados: `CampaignLeadSyncService`, su test de caracterización, auditoría
  transversal y este handoff.
- Sin migraciones, configuración, frontend, rutas, Salesforce, backfill ni
  cambios en sync mensual, resolver central, attribution builder, Calls,
  Opportunities o Reservations/Sales.

## Validación

- Baseline antes del cambio: `php artisan test`, 816/816 y 5.880 aserciones.
- Focal Campañas + resolver: 24/24 y 205 aserciones.
- Suite completa final: 817/817 y 5.934 aserciones.
- Pint focal sobre los dos PHP modificados: correcto. Pint global conserva
  exclusivamente deuda preexistente en archivos ajenos; no se reformateó fuera
  de alcance.
- Composer validate: correcto. Composer audit: sin vulnerabilidades conocidas.
- Build Vite: correcto, con avisos preexistentes de imagen runtime y deprecación
  Node; artefactos regenerados restaurados al no existir cambio frontend.
- `git diff --check`: correcto. Fallos introducidos: cero.

# Fase 7A — Backfill histórico controlado de atribución Lead (2026-09-03)

## Resumen y archivos

- Se añadió el comando `salesforce:backfill-lead-attribution-fields`, su servicio
  por lotes, el modelo/migración de histórico y una suite feature dedicada.
- Se actualizaron la auditoría Salesforce, la guía general, el estado de
  decisiones pendientes, la decisión arquitectónica de backfill y este
  handoff. `PROJECT_CONTEXT.md` no cambia porque no se altera la estructura
  general de módulos ni una convención transversal de la aplicación.

## Decisiones y base de datos

- El universo se obtiene mediante la unión ordenada de IDs ya existentes y
  dentro del rango local en `salesforce_leads` y
  `campaign_salesforce_leads`. Salesforce solo recibe consultas `Lead WHERE Id
  IN (...)` sobre IDs 00Q validados.
- Se creó `salesforce_lead_attribution_backfill_history` porque los mecanismos
  existentes no guardaban before/after por fila para ambas tablas. Conserva
  run UUID, tabla, Salesforce ID, motivo, campos cambiados, valores anteriores/
  nuevos y fecha. No guarda PII ni payloads completos.
- Las escrituras son UPDATE masivos y transaccionales por chunk junto con el
  histórico. No existe ruta de insert de Lead. Los resolvers centrales calculan
  `field_resolution` y las materializaciones del dashboard.

## Seguridad y rendimiento

- `--from`/`--to` y un modo exclusivo son obligatorios; `--apply` requiere un
  motivo de al menos 10 caracteres. Dry-run no escribe tablas, histórico ni
  cachés.
- Se consultan solo Id y once campos de atribución, sin nombre, email o teléfono.
  El proceso usa lotes de 100, una consulta Salesforce por lote, lecturas SQL
  agrupadas, UPDATE masivo y transacción corta. No hay N+1 ni red desde HTTP.
- `raw_payload` conserva todas sus claves y solo fusiona las once consultadas;
  el histórico registra únicamente ese subconjunto. Las cachés concretas se
  versionan solo después de cambios aplicados.

## Pruebas y operación

- La suite nueva cubre validación de modo/rango/motivo, dry-run, apply,
  idempotencia, tablas general/especializada, IDs extra/ausentes/inválidos,
  UTM-only, cursor/limit, fallo Salesforce entre lotes y rollback conjunto ante
  error DB.
- Test específico: 9 pruebas y 74 aserciones, correcto. Bloque focal con
  resolvers, sync mensual y Campañas: 56 pruebas y 394 aserciones, correcto.
  Suite completa: 865 pruebas y 6.229 aserciones, correcta. Pint WRITE y
  `--test`, Composer validate/audit, build Vite y `git diff --check`: correctos.
  El build conserva los avisos preexistentes de imagen runtime y deprecación de
  Node; sus artefactos hash se restauraron porque no hay cambio frontend.
- La herramienta está preparada, pero el histórico todavía **NO ha sido
  modificado**. No se ejecutaron `--apply`, backfill real, sincronizadores,
  Calls, Opportunities, reconstrucción de Campañas ni escrituras Salesforce.
- Acción manual posterior: desplegar la migración, revisar primero una ventana
  con `--dry-run`, aprobar motivo/rango y ejecutar `--apply` únicamente mediante
  el runbook operativo correspondiente.

## Correctivo de consistencia previo al merge del PR #28

- La identidad usada para conciliar Salesforce IDs es ahora los primeros 15
  caracteres, conservando exactamente mayúsculas y minúsculas. Las variantes
  local 15 / respuesta 18 se reconocen como el mismo Lead; un cambio de casing
  en esos 15 caracteres continúa representando una identidad distinta.
- El cursor sigue ordenando el `salesforce_id` local literal. Dentro de cada
  lote, representaciones 15/18 equivalentes comparten una consulta lógica y
  cada fila local existente conserva su clave original.
- La consulta Salesforce permanece fuera de la transacción. En `--apply`, las
  filas objetivo se releen con `lockForUpdate()` y `ORDER BY salesforce_id`; solo
  después se fusiona el `raw_payload`, se recalcula la resolución y se construye
  el before/after. Así se preservan cambios concurrentes confirmados por el sync
  periódico y el histórico describe el estado realmente bloqueado.
- Un lock atómico de Laravel sobre el store de caché configurado protege apply
  frente a apply durante seis horas y se libera en `finally`. Dry-run no toma
  este mutex. El lock no sustituye el bloqueo transaccional frente a otros
  escritores.
- Las regresiones cubren equivalencia 15/18, sensibilidad a casing, coexistencia
  de representaciones entre tablas, cursor literal mixto, snapshot concurrente,
  before real y exclusión mutua. La herramienta sigue sin haberse ejecutado
  sobre datos reales y las escrituras Salesforce continúan siendo cero.
- Validación local: backfill 16/16 y 114 aserciones; bloque focal completo 63/63
  y 434 aserciones; suite completa 872/872 y 6.269 aserciones. Pint WRITE y
  `--test`, Composer validate/audit, build Vite y `git diff --check` correctos.
  El build solo emitió los avisos preexistentes y sus artefactos se restauraron
  porque este correctivo no incluye frontend. No hay migraciones nuevas.

# Fase 7B — Reproceso histórico seguro de portales de Opportunities (2026-09-03)

## Resumen y archivos

- Se endureció `reports:reprocess-opportunity-portals` y se extrajo la operación
  a `OpportunityPortalReprocessService`; no se creó un comando paralelo.
- Se añadieron el modelo y la migración de
  `salesforce_opportunity_portal_reprocess_history` y se amplió la suite feature
  del comando. También se actualizaron las guías de Reservas/Ventas, auditoría,
  decisiones y contexto general. `PROJECT_CONTEXT.md` no cambia porque el módulo
  y sus convenciones generales permanecen iguales.

## Decisiones, seguridad y base de datos

- El universo nace únicamente de `salesforce_opportunities` local y del rango
  `[from, to)`. Dry-run/apply son exclusivos; apply exige motivo, toma un mutex
  de seis horas y solo actualiza seis campos de atribución más `updated_at`
  cuando existe un cambio real.
- Salesforce se usa en lectura exclusivamente para el matching Lead agrupado ya
  existente. No se consulta Opportunity ni se invocan create/update remotos.
  No se registra PII en métricas, errores o histórico.
- La tabla nueva guarda run UUID, IDs técnicos, motivo, campos modificados,
  before/after y fecha. El debug se filtra por whitelist y no se guarda
  `raw_payload`. UPDATE e histórico comparten transacción por chunk.

## Concurrencia y rendimiento

- Los chunks son de 100 y avanzan por PK local. La consulta Lead ocurre antes de
  abrir la transacción. Las filas se releen ordenadas con `lockForUpdate()` y se
  valida una huella de todos los inputs de resolución; cualquier cambio fuerza
  reconsulta y reintento, con máximo de tres.
- No hay N+1, HTTP bajo locks, insert/upsert/delete de Opportunity ni
  `Cache::clear()`. La versión de caché se incrementa una vez si hubo cambios
  confirmados, incluso cuando falla un chunk posterior.

## Pruebas y operación

- Baseline previo: 34 pruebas y 166 aserciones, correcto. Suite focal ampliada:
  91 pruebas y 735 aserciones, correcta. Suite completa: 882 pruebas y 6.368
  aserciones, correcta. Pint WRITE y `--test`, Composer validate/audit, build
  Vite y `git diff --check`: correctos. El build solo emitió los avisos
  preexistentes y sus artefactos se restauraron al no existir cambio frontend.
  `npm ci` informó 5 advisories del lock actual (3 high, 2 critical); no se
  alteraron dependencias porque su remediación queda fuera de esta fase.
- La herramienta está preparada, pero el reproceso histórico **NO se ha
  ejecutado** y tampoco se ha realizado un dry-run productivo. Escrituras
  Salesforce: cero. Tras desplegar la migración, cualquier operación real
  requiere conciliación, aprobación y runbook separados.

# Hotfix — Scheduler de Leads Salesforce de Campañas (2026-09-03)

## Resumen y decisiones

- Se añadió al scheduler monitorizado
  `salesforce:sync-campaign-leads --days=120` a las 01:15 `Europe/Madrid`, antes
  de Meta 01:30, Google 01:45, atribución 02:15 y snapshot 03:15.
- Usa `withoutOverlapping(180)`, identificador estable
  `salesforce-sync-campaign-leads` y la infraestructura `$monitor`; un fallo
  abre la alerta operacional existente y un éxito posterior la resuelve.
- El schedule no usa `--fresh`. No se modificaron comando, servicio, SOQL,
  batching, reglas de atribución, universos ni horarios de otras tareas.

## Seguridad, rendimiento y operación

- Se conserva el upsert incremental por lotes y no se añaden queries por Lead.
  El hotfix no contiene credenciales, PII, dependencias, migraciones ni cambios
  de caché adicionales.
- No se ejecutaron sincronización productiva, backfill, reproceso ni escrituras
  Salesforce. Baseline de Campañas: 18 pruebas y 81 aserciones; focal final: 19
  pruebas y 92 aserciones; suite completa: 883 pruebas y 6.379 aserciones.
  `schedule:list`, Pint WRITE/`--test`, Composer validate/audit, build Vite y
  `git diff --check` fueron correctos. Los artefactos del build se restauraron.
  `npm ci` informó 5 advisories del lock actual (3 high, 2 critical), sin cambios
  de dependencias por quedar fuera del alcance de este hotfix.

# Hotfix — Conciliación dry-run de atribución de Campañas (2026-09-04)

## Resumen y decisiones

- `simulationSummary()` solo clasifica `became_unattributed` cuando la fila
  actual tenía `campaign_id` o `campaign_name` y el Lead permanece simulado sin
  identidad. Un Lead sin atribuir que continúa sin atribuir ya no es un falso
  positivo.
- Tras recorrer las filas simuladas se comparan sus Lead IDs con las claves de
  las atribuciones actuales. Las filas actuales ausentes se contabilizan en
  `removed_attribution`, separadas de los Leads que permanecen y pierden campaña.
- Se reutiliza un helper único para reconocer identidad de campaña. No cambian
  `resolveCampaign`, matching, UTM, first touch, exclusiones, persistencia,
  versión de reglas, queries ni universo.

## Seguridad, rendimiento y pruebas

- La conciliación continúa O(n), usando únicamente arrays ya cargados y sin
  queries dentro de los loops. No se añade PII a salida o logs.
- Se añadió una caracterización matricial para atribución igual, pérdida,
  continuidad sin campaña, fila eliminada, alta, cambio de campaña, cambio de
  método y ambigüedad nueva/resuelta. Baseline focal: 32 pruebas y 120
  aserciones; focal tras el cambio: 33 pruebas y 131 aserciones. Suite completa:
  884 pruebas y 6.390 aserciones. Pint WRITE/`--test`, Composer validate/audit,
  build Vite y `git diff --check` fueron correctos; los artefactos del build se
  restauraron al no existir cambio frontend.

# Hotfix — Invariancia del matching Opportunity → Lead (2026-09-04)

## Causa y decisión

- `relatedLeadMatches()` reunía teléfonos brutos de todo el lote y
  `resolvePortal()` comparaba después teléfonos normalizados. Un Lead recuperado
  gracias a otra Opportunity podía convertirse en candidato más reciente de la
  Opportunity objetivo. Además, cualquier resultado Salesforce del grupo
  suprimía globalmente el fallback `leads_raw`.
- Los teléfonos de consulta parten de la clave canónica existente y generan
  siete variantes exactas y finitas para `IN`: compacto, espacio, guion, punto,
  `34` compacto y `+34` compacto/con espacios. No existe `LIKE` con wildcard.
  La validación final sigue usando `normalizePhone()`.
- El fallback local se calcula para cada email sin respuesta remota. El fallback
  telefónico de `leads_raw` se elimina porque requería
  `whereNotNull(raw_payload)->get()` sin índice telefónico.
  Los candidatos se deduplican y ordenan por `CreatedDate` descendente más
  `Lead.Id` ascendente como desempate total.

## Alcance, seguridad y rendimiento

- La política compartida cubre sync normal, `syncBySalesforceIds()` y
  `reports:reprocess-opportunity-portals`. Se agrupan 80 emails o 20 identidades
  telefónicas. Cada consulta de teléfono contiene como máximo 140 valores
  exactos repetidos en dos condiciones `IN`, tres condiciones lógicas contando
  `IsDeleted`, y menos de 5.000 caracteres SOQL en el test máximo. Un chunk de
  100 Opportunities requiere como máximo cinco consultas telefónicas, nunca
  una por Opportunity.
- No cambian precedencia, universo, reservas, ventas, contratos, caídas,
  conteos ni campos raw. No se añadieron migraciones o dependencias y no se
  ejecutaron reproceso histórico, comandos productivos ni escrituras Salesforce.
- La regresión cubre los dos patrones observados, email, formatos `+34` y
  separadores, empate temporal y posiciones a ambos lados de lotes mayores de
  100 Opportunities.
- El primer correctivo partió de 31 pruebas/237 aserciones y sus regresiones
  reprodujeron el defecto antes del cambio. Tras endurecer rendimiento, el focal
  final suma 39 pruebas/287 aserciones; Reservas/Ventas, 93/790; y la suite
  completa, 903/6.537, todas correctas. Pint WRITE y `--test`, Composer
  validate/audit, build Vite y `git diff --check` fueron correctos; los
  artefactos del build se restauraron.
- No se ejecutaron reconstrucción real, backfill, reproceso, sincronización
  productiva ni escritura Salesforce.

# Hotfix — Scheduler de Llamadas Salesforce (2026-09-04)

## Resumen y decisiones

- Se añadió al scheduler monitorizado `salesforce:sync-calls --days=7`, una vez
  al día a las 04:45 `Europe/Madrid`, entre responsables de delegación (04:15) y
  el comienzo del bloque SEO (05:15).
- La tarea usa `withoutOverlapping(60)`, el identificador estable
  `salesforce-sync-calls` y la infraestructura `$monitor`; un fallo abre la
  alerta operacional existente y un éxito posterior la resuelve.
- La ventana móvil de siete días aporta solape operativo y conserva el
  procesamiento idempotente existente. El schedule no usa `--fresh` ni
  `--debug-soql`.

## Alcance, seguridad y rendimiento

- No se modificaron `SalesforceSyncCallsCommand`, `SalesforceCallSyncService`,
  SOQL, universo, clasificación, duración, overflow, batching ni horarios de
  otras tareas. No se añadieron consultas, dependencias o migraciones.
- No se ejecutaron sincronización productiva, reproceso, backfill ni escrituras
  Salesforce. Baseline focal: 21 pruebas y 114 aserciones; focal final: 18
  pruebas y 113 aserciones; suite completa: 885 pruebas y 6.402 aserciones.
  `schedule:list`, Pint WRITE/`--test` sobre los PHP del hotfix, Composer
  validate/audit, build Vite y `git diff --check` fueron correctos; los
  artefactos del build se restauraron. El barrido Pint global sigue señalando
  infracciones preexistentes en PHP ajenos al diff, que no se reformatearon.

# Hotfix — Integridad temporal de Opportunities creadas por Stock (2026-09-04)

## Causa y solución

- `SalesforceSignedSaleSyncService` seleccionaba `LastModifiedDate`, omitía
  `CreatedDate` y no materializaba ninguno. Las Opportunities creadas primero
  por `stock:sync-daily` podían quedar con `created_date` y
  `salesforce_last_modified_at` nulos, fuera de reprocesos por rango temporal.
- El sync parcial de Stock ahora solicita ambos campos y los persiste con el
  mismo parsing Carbon del sincronizador principal. No cambian su WHERE,
  universo, snapshots, importes ni reglas de Stock/Reservas/Ventas.
- Se añadió `salesforce:repair-opportunity-lifecycle-dates`, exclusivamente
  manual. Selecciona filas locales con `created_date IS NULL`, valida IDs `006`,
  consulta Salesforce solo mediante `SELECT Id, CreatedDate, LastModifiedDate`
  en lotes de hasta 100 y no usa `syncBySalesforceIds()`.

## Integridad, seguridad y rendimiento

- Dry-run no escribe. Apply exige motivo de 10–500 caracteres, usa un mutex de
  seis horas, consulta Salesforce antes de la transacción y relee las filas con
  `lockForUpdate()`. Un UPDATE bulk condicionado por `created_date IS NULL`
  puede modificar únicamente `created_date` y `salesforce_last_modified_at`.
- No existen inserts/deletes de Opportunity, invalidación de caché, DML
  Salesforce, PII, reemplazo de `raw_payload` ni cambios en portal/fuente. Las
  muestras de métricas contienen exclusivamente Salesforce IDs.
- La migración nueva crea `salesforce_opportunity_date_repair_runs`, auditoría
  mínima por ejecución apply con UUID, motivo, estado, inicio/fin y contadores;
  se separa del historial de portales por no compartir semántica funcional.
- La herramienta queda preparada pero no se ejecutó ninguna reparación real,
  sincronización productiva ni escritura Salesforce. Baseline focal: 18 pruebas
  y 135 aserciones; focal final: 40 pruebas y 327 aserciones. La segunda suite
  completa quedó verde con 895 pruebas y 6.487 aserciones. La primera corrida
  solo excedió el umbral temporal del benchmark preexistente de recomendaciones
  de Stock (27,95 s); aislado pasó en 9,38 s sin cambios en ese código.
- Pint WRITE/`--test` sobre los PHP del hotfix, Composer validate/audit, build
  Vite y `git diff --check` fueron correctos; los artefactos del build se
  restauraron al no existir cambio frontend.

# Índice telefónico normalizado para Opportunity → Lead (2026-09-07)

## Resumen y archivos

- Se añaden `salesforce_leads.phone_normalized` y
  `mobile_phone_normalized`, `VARCHAR(255)` nullable con índices individuales.
  La longitud conserva cualquier salida posible de los campos raw
  `VARCHAR(255)` después de eliminar caracteres no numéricos. La migración es
  exclusivamente estructural y no incorpora backfill de datos.
- `SalesforcePhoneNormalizer` centraliza sin cambios la semántica que ya usaba
  Reservas/Ventas: elimina caracteres no numéricos y retira `34` solo si quedan
  exactamente nueve dígitos. El sync mensual y el camino que inserta Leads
  generales desde Campañas materializan las claves con ese componente.
- Inventario de escritores revisado: `SalesforceMonthlyLeadsSyncService` es el
  escritor general de teléfono/móvil y de los estados `is_deleted`; su query
  reducida omite ahora también ambas claves para conservarlas. La conciliación
  de ausentes y `syncDeleted()` solo cambian el estado de borrado y no limpian
  claves. `CampaignLeadSyncService` solo puede aportar teléfono a
  `salesforce_leads` cuando crea la fila general ausente, por lo que normaliza
  ese insert; no sobrescribe teléfonos de filas generales existentes. Los
  backfills de atribución y auditoría revisados no escriben teléfono ni estado
  de borrado.
- `SalesforceOpportunitySyncService` consulta localmente por igualdad indexada
  e `is_deleted = false`, recoge únicamente Salesforce Lead IDs y reconsulta
  esos candidatos vivos mediante `Id IN (...)`. Fecha, contacto y procedencia
  final proceden siempre de Salesforce vivo. El fallback remoto exacto de siete
  variantes queda limitado a teléfonos sin candidatos locales; no existe
  `LIKE`, búsqueda regex ni fallback telefónico en `leads_raw`.
- Se crea el comando local
  `salesforce:backfill-lead-phone-normalization`, con modos mutuamente
  excluyentes `--dry-run`/`--apply`, `--limit`, `--after-id`, mutex apply de seis
  horas, lectura y UPDATE bulk por chunks. No consulta Salesforce, no cambia
  teléfonos raw ni actualiza timestamps del Lead.

## Seguridad, rendimiento y despliegue

- La fotografía local solo descubre IDs. Un candidato ausente de Salesforce,
  borrado, no elegible o cuyo contacto vivo ya no coincide se descarta en la
  validación final. No se añaden PII a métricas o logs y no existen escrituras
  Salesforce.
- Por 100 Opportunities se realiza como máximo una consulta local por cada 100
  claves telefónicas. Las reconsultas por ID se agrupan en 100 IDs; el fallback
  remoto agrupa 20 identidades y conserva las consultas de email de 80 valores.
  El número por ID es `ceil(candidatos_locales / 100)` y no existe consulta por
  Opportunity o Lead.
- En MySQL la migración ejecuta dos adiciones de columna y dos índices sobre una
  tabla grande. Debe programarse en ventana controlada y comprobarse el soporte
  de DDL online de la versión concreta; rollback elimina índices y columnas,
  con el mismo riesgo operativo de ALTER. Primero migrar, después dry-run del
  backfill, luego apply explícito y finalmente validar cobertura antes de un
  reproceso histórico de Opportunities.
- No se ejecutaron migración, backfill, reproceso, sincronización productiva ni
  escrituras Salesforce. Baseline focal: 45 pruebas y 356 aserciones. Focal
  final: 74 pruebas y 556 aserciones; suite completa: 925 pruebas y 6.612
  aserciones. Pint WRITE/`--test`, Composer validate/audit, build Vite y
  `git diff --check` fueron correctos. Los artefactos generados por Vite se
  restauraron. El diff permanece sin commit por instrucción expresa.

# Lifecycle de Opportunities eliminadas/ausentes (2026-09-07)

## Resumen y archivos

- Se añaden de forma aditiva `salesforce_opportunities.is_deleted` (boolean,
  default false, sin índice), `salesforce_deleted_at` y
  `deletion_detection_source`, además de una tabla mínima de auditoría de
  ejecuciones de reconciliación. La migración no modifica datos históricos.
- `SalesforceOpportunity` aplica un scope activo global exclusivamente a
  borrados confirmados (`is_deleted=true` + `query_all_deleted`). Una ausencia
  `presence_reconciliation_missing` conserva semántica diagnóstica y permanece
  reportable. Se revisaron los dos escritores reales: solo el mapper completo
  del sync canónico limpia lifecycle y reactiva; Stock conserva la metadata de
  una fila retirada aunque reciba su fotografía parcial. `--fresh` conserva su
  semántica explícita incluyendo filas retiradas.
- El sync canónico consulta `queryAll` por `IsDeleted=true` y
  `SystemModstamp` en chunks temporales de siete días, antes del sync activo.
  Marca únicamente filas locales existentes mediante UPDATE agrupado. Una fila
  activa recibida por el mapper completo limpia toda la metadata de borrado.
- Se crea `salesforce:reconcile-opportunity-presence`, con modos mutuamente
  excluyentes, motivo de 10–500 caracteres en apply, `--limit`, `--after-id`,
  chunks de 100, mutex de seis horas, lock local y métricas JSON. Consulta solo
  `Id`, `IsDeleted` y `SystemModstamp` mediante `queryAll`; no inserta, borra ni
  escribe Salesforce. Un activo previamente confirmado queda contado como
  pendiente de refresh canónico y no se publica con campos locales obsoletos.
- El scope cubre Reservas/Ventas, reservas vivas, Rendimiento, Comisiones y
  auditorías. Las transiciones de una Opportunity confirmada como eliminada se
  excluyen de Rendimiento/auditoría. Campañas conserva Lead, campaña y
  procedencia, y anula solo oportunidad, reserva, venta, compra e importes de la
  Opportunity retirada. Stock carga el lifecycle en batch sin scope e invalida
  snapshots por borrado confirmado. Una ausencia local queda `unchecked` y no
  altera la validez previa del snapshot.

## Seguridad, rendimiento y operación

- Las muestras contienen solo Salesforce IDs. Los fallos remotos se publican
  con código técnico genérico; no hay payloads, nombres, email o teléfono. No se
  modifica matching Opportunity → Lead ni portal/source.
- No existe consulta Salesforce por fila: sync usa ventanas de siete días y la
  reconciliación agrupa hasta 100 IDs. Apply consulta Salesforce fuera de la
  transacción, relee filas con `lockForUpdate`, compara `updated_at` y el estado
  lifecycle observado y ejecuta un único UPDATE CASE por chunk. Dry-run no crea
  auditoría ni escribe.
- No se añade el índice booleano propuesto: no existe `EXPLAIN` que justifique
  una estructura de baja selectividad para unas 40.557 filas. El ALTER se limita
  a columnas; debe planificarse igualmente en ventana controlada. Rollback
  elimina columnas y la tabla técnica, sin hard-delete de Opportunities.
- Procedimiento posterior definido entonces: migrar estructura, ejecutar dry-run
  paginado y revisar `OPPORTUNITY_PRESENCE_METRICS`; cualquier apply requiere
  aprobación y motivo. En esa fase de implementación no se ejecutaron migración,
  reconciliación, sync productivo ni escrituras Salesforce; la ejecución
  productiva posterior queda registrada en la actualización de cierre.
- Archivos productivos revisados/modificados: modelo Opportunity, sync canónico,
  sync parcial de Stock, comando de sync, datasets/auditoría de Rendimiento y
  consumidores SQL directos de Campañas. Nuevos: dos migraciones, modelo de run,
  servicio/comando de presencia y su test feature. Se ampliaron las pruebas de
  sync, Stock, cohortes por fecha, reservas vivas, Rendimiento, Campañas y
  lifecycle temporal; la documentación funcional, auditoría, contexto y
  decisiones quedó alineada.
- Correctivo sénior: una ausencia no certifica borrado, una reaparición no
  reactiva hasta el refresh canónico, Campañas conserva su universo de Leads y
  Stock deja de mantener snapshots válidos para Opportunities confirmadas como
  eliminadas. `SystemModstamp` solo actualiza `salesforce_deleted_at`; las
  reapariciones pendientes incluyen una muestra acotada de IDs y apply orquesta
  la validez Stock inmediatamente, sin otros sincronizadores. El comando local
  `stock:reconcile-sale-validity` permite reintentar solo esa fase. Validación final
  del correctivo: focales 114 pruebas/961 aserciones y suite completa 943
  pruebas/6.715 aserciones, ambas verdes. Pint WRITE/`--test` sobre todos los PHP
  modificados, Composer validate/audit, build Vite y `git diff --check`
  correctos. El `pint --test` global continúa detectando infracciones
  preexistentes en archivos ajenos al diff, que no se reformatearon para
  mantener el alcance. No se ejecutaron migraciones, apply, sync real ni
  escrituras Salesforce.

## Correctivo de casing `SystemModstamp` (2026-09-08)

- Salesforce REST/queryAll devuelve la clave canónica `SystemModstamp`; las dos
  rutas de lifecycle de Opportunities leían `SystemModStamp`, por lo que un
  borrado confirmado podía conservar `salesforce_deleted_at` a null.
- La reconciliación histórica y la detección incremental usan ahora
  `SystemModstamp` tanto en SOQL como al leer el payload. No cambian estados,
  scopes, universos, Stock, Campañas, Reservas/Ventas, chunks, mutex ni número de
  consultas.
- Las fixtures reproducen el casing real y cubren timestamp válido, timestamp
  nulo, ausencia, fila activa, reactivación pendiente e idempotencia. Durante el
  desarrollo del correctivo no se ejecutaron migraciones, reconciliaciones,
  sincronizaciones productivas ni escrituras Salesforce; el despliegue y la
  reconciliación posteriores se detallan a continuación.
- Validación: tests obligatorios 33/208, bloque lifecycle/Stock/Campañas/
  Reservas-Ventas 93/855 y suite completa 945/6.772, todos correctos. Pint WRITE
  y `--test` sobre los cuatro PHP del correctivo, Composer validate/audit, Vite
  y `git diff --check` correctos. El Pint global conserva infracciones
  preexistentes en archivos ajenos al diff; no se reformatearon por alcance.

## Cierre productivo del refactor Salesforce (2026-09-08)

- PR #38 (`8231929cbda7427de40a163ef79e98f1e94c4be1`) desplegó el lifecycle y
  PR #40 (`fe758b0dd7623acff35eb051b17b2b5072ec70b2`) corrigió el API Name
  canónico `SystemModstamp`. Las afirmaciones anteriores de “no ejecutado” se
  referían al momento de implementación y quedan superadas solo para la
  reconciliación de presencia de Opportunities.
- La primera conciliación completa examinó 40.724 filas: 40.718 activas, tres
  borrados confirmados y tres ausencias diagnósticas. El primer apply cambió las
  seis filas y su dry-run posterior quedó en cero cambios.
- Después de PR #40, el apply de reparación actualizó el timestamp técnico de
  los tres borrados. El dry-run final `b68aa962-7c3c-4bda-87b8-b69410d13e44`
  devolvió 40.724 filas sin cambios, errores, concurrencias omitidas ni
  reactivaciones pendientes. Stock terminó con 13.625 válidos, 326 inválidos,
  66 duplicados y cero `unchecked`.
- La prueba sintética de sandbox no pudo ejecutarse. La evidencia productiva sí
  confirmó `queryAll`, `IsDeleted=true`, `SystemModstamp`, persistencia e
  idempotencia. El timestamp sigue siendo evidencia técnica, no fecha funcional
  contractual de borrado.
- Fase 7A y Fase 7B conservan infraestructura terminada, pero no existe evidencia
  de ejecución histórica; no se declaran completadas operacionalmente.

## Jerarquía de avisos de Rendimiento comercial (2026-09-21)

- Se redujo el ruido previo a los KPI de **Rendimiento comercial** sin eliminar
  información. Metodología, universo, fotografía local, cobertura de
  cancelaciones y calidad/atribución se agrupan en el `<details>` nativo
  **Información y calidad de datos**, cerrado por defecto y organizado en cinco
  subsecciones dentro de una única superficie secundaria.
- Permanecen fuera del desplegable el error de carga con `Reintentar`, el aviso
  compacto de mes en curso y un único aviso compacto de limitación. Este último
  se muestra exclusivamente cuando `data_quality.cancellations_available ===
  false`; `data_incident`, eventos históricos no certificados, incidencias de
  atribución y filas fuera del universo no lo activan por sí solos.
- El resumen presenta el formatter de cobertura existente y, si el dataset ya
  se cargó, `dataset_generated_at` como fotografía. Durante una recarga se
  limpian resumen, cobertura, universo, actualización y calidad anteriores sin
  modificar el estado abierto/cerrado elegido por el usuario.
- Correctivo previo a PR: la recarga oculta `performanceLimitationNotice` sin
  vaciar su `textContent`. El mensaje estático definido en Blade se conserva y
  vuelve a ser visible, con contenido, cuando las cancelaciones no son
  evaluables.
- No cambiaron backend, contrato JSON, cálculos, fórmulas, universos, ranking,
  objetivos, atribución, consultas, cachés ni sincronizaciones. No hay
  migraciones, dependencias, variables de entorno ni acciones manuales.
- Seguridad: todos los valores dinámicos continúan asignándose con
  `textContent`; no se añadió `innerHTML`, PII, payload bruto, endpoint, permiso
  ni listener. Rendimiento: no se añadieron peticiones, consultas, recálculos ni
  persistencia; el cambio opera únicamente sobre el dataset ya descargado.
- Archivos fuente modificados: vista Blade, JS y CSS específicos de
  Reservas/Ventas, prueba feature y documentación funcional. El build sustituye
  únicamente los bundles CSS/JS versionados del dashboard y actualiza sus dos
  entradas del manifest; el `app-*.css` regenerado por el entorno fue excluido.
- Validación final tras el correctivo: focal `76` pruebas/`897` aserciones y
  suite completa `1.000` pruebas/`7.474` aserciones, ambas verdes; Pint del
  archivo PHP afectado, `node --check`, build Vite, Composer validate estricto,
  Composer audit, `npm audit --omit=dev` y `git diff --check`, correctos.
  Composer y npm no informaron advisories. Vite mantuvo el aviso no bloqueante
  ya conocido de `/images/login-bg.jpg` resuelto en runtime y un aviso de
  deprecación de Node; no se actualizaron dependencias.

## Cambio compartido en Comisiones Comerciales (2026-09-24)

- Desde junio de 2026, la participación secundaria `shared` se detecta sobre
  entregas (`Venta` o `Cambio`) con `shared_delivery_id` informado y diferente
  del owner. Una `Tasacion` no genera participación aunque lleve ese campo.
- El owner de un `Cambio` conserva íntegramente los 85 EUR y el secundario cobra
  únicamente el importe configurado en `shared_secondary_delivery_amount`
  (30 EUR por defecto). La Opportunity no se reatribuye ni se duplica.
- El contrato público sigue siendo `shared_count`, `shared_amount` y
  `details.shared`. No cambian sincronización Salesforce, modelo, base de datos,
  frontend, tramos, penalizaciones, Tasadores ni meses anteriores a junio.
- Seguridad/rendimiento: se reutiliza la colección mensual ya cargada, con un
  único filtrado O(n), sin consultas, HTTP, Salesforce ni datos reales nuevos.
- Regresiones específicas: escenario Venta + Cambio para el mismo secundario
  `1/27`, autorreferencia y Tasador secundario `1/17`, API `1/22`, correctas.
  Dashboard completo `56/490`, API completa `23/160` y suite completa
  `1.020/7.884`, correctas. Pint `--test` focal, lint de los tres PHP y
  `git diff --check`: correctos.
- No se ejecutaron sincronizaciones ni llamadas Salesforce, migraciones,
  dependencias, build frontend, escrituras productivas, push, merge o deploy.

## OPS-1 — Control operacional auditable (2026-10-15)

### Base y alcance real

- Rama utilizada: feat/ops-1-operational-control, ya existente al iniciar.
- Antes de modificar: git status limpio; HEAD y origin/main, tras git fetch origin,
  ambos e7073d3affa43b7d6a5295292667993b7a164493. Ese es el SHA base real.
- No se ha creado commit: el SHA final de HEAD sigue siendo el de base; los
  cambios se entregan en el worktree. Sin push, merge, PR ni despliegue.
- ROT-5 está integrado mediante PR #75, merge
  137995384260c5e29986556fca221b45a60815f4, verificado en el historial.
- Se implementaron catálogo canónico, ledger, reserva persistente compartida,
  Job asíncrono, monitor de cadencias, panel Design System e historial paginado.
- No se implementaron cierre mensual automático, aprobación de cierres ni correo
  ejecutivo nuevo. No se migraron otros dashboards ni se alteraron fórmulas,
  universos, métricas, atribución, thresholds o compatibilidad legacy/shadow.

### Arquitectura, base de datos y seguridad

- Migración aditiva:
  database/migrations/2026_10_15_120000_create_operational_task_runs.php.
  Crea operational_task_states y operational_task_runs e índice adicional
  ops_alerts_task_state_idx sobre alertas. Solo aplicada por tests sintéticos;
  no se ejecutó contra producción ni la BD funcional local.
- Estado por tarea bloqueado con lockForUpdate dentro de transacciones:
  queued reserva desde el POST; scheduler y manual comparten exclusión.
  withoutOverlapping se conserva con los valores anteriores. Los locks internos
  de Stock, pipeline Interest/F5 y snapshot directo mantienen sus claves.
- 22 tareas; 18 permitidas manualmente con argumentos fijos. Catálogo exacto,
  políticas y allowlist completa en OPERATIONS.md. Solo scheduler: retención,
  Stock, correo SEO y monitor interno.
- POST con CSRF y confirmación, autorización admin en servidor, rechazo de
  campos adicionales, rate limit por actor de 10/min y cooldown persistente
  por tarea de 60 s. Dirección y los demás roles devuelven 403 con CSRF válido.
- Queue connection/queue operations usa database, un intento, timeout 14400 s y
  retry_after 14700 s. No usa la conexión default sync. Actor activo/admin se
  revalida al consumir; una solicitud manual >15 min no ejecuta.
- Un acuse ambiguo de Queue no libera un run ya iniciado. Callbacks de fallo,
  duplicados y liberación se coordinan con la misma reserva. Running/unknown no
  se liberan por TTL; CLI exige confirmación humana de proceso detenido.
- UUID por run, intento, tiempos UTC, exit code, duración, argumentos efectivos
  y actor numérico histórico; scheduler tiene actor null. No se creó Sistema.
- No se retienen stdout, excepciones externas, cuerpos HTTP ni credenciales
  en el nuevo ledger. Se reconocen omisiones SEO/Ads y errores parciales Ads sin
  publicar heartbeat de éxito. Warnings/logs Ads detectados se convierten en
  mensajes constantes sin cuentas ni excepciones crudas.
- Stock conserva firma y opciones, pero su omisión por lock ahora devuelve 2:
  el wrapper la audita como skipped. Revisar cualquier consumidor CLI que
  interpretara el antiguo 0 como ejecución real.
- Comprobación cada cinco minutos, basada en cron Madrid y margen explícito,
  sin ejecutar sincronizaciones. Un éxito antiguo que acaba tarde no encubre
  ocurrencias perdidas. La ausencia de evidencia nunca se convierte en Correcto.
- Retención transversal de terminales >90 días, preservando activos/unknown,
  evidencia apuntada e incidencias abiertas. No se borró información real.

### Reseñas y rendimiento

- Nueva ventana: 02:20 Europe/Madrid, salesforce:sync-commercial-reviews
  --months=2, withoutOverlapping(120). Entre Ads y Stock; sin fresh.
  Los 20 horarios, argumentos y mutex previos se contrastan con baseline
  independiente capturado del SHA base.
- El dataset commercial_reviews y su readiness no cambian: completed,
  completed_at, cobertura mensual y max_age 48 h por defecto.
- Panel sin consultas a Salesforce: estados mediante punteros por PK,
  máximo 22 tareas y 25 runs por página, alertas paginadas, sin N+1.
  Refresh manual explícito; no polling ni comandos largos dentro de HTTP.
- Fechas UTC en persistencia y Europe/Madrid en presentación/cadencia.

### Dependencias y documentación

- Audit inicial: un advisory de symfony/http-foundation y seis advisories npm
  de desarrollo. Corrección mínima del paquete PHP a 8.1.9; requisito nuevo
  PHP >=8.4.1 (CLI local 8.4.21). Lockfile npm actualizado dentro de rangos
  existentes; Vite 8.3.4 y bundles reconstruidos. Manifiestos de dependencias
  sin nuevas dependencias directas.
- Se reconciliaron ROADMAP, PROJECT_CONTEXT y DECISIONS. EXE-4 sustituirá SEO
  por correo ejecutivo global con alertas y medidas deterministas/auditables,
  sin causalidad inferida ni dos correos equivalentes a las 08:00.
  La decisión histórica contraria queda supersedida.
- COMM-CLOSE-SCHEDULE mantiene día 15, mes anterior, snapshots candidatos y
  aprobación humana. Continúa pendiente.
- Deuda UX explícita de Intereses, Llamadas, Campañas, Comisiones y Stock.
  Alertas se migra aquí; Reservas/Ventas ya migrado; Summary/SEO consumidores
  del Design System, pendientes solo de auditoría de residuos.
- Runbook actualizado con deploy, rollback, Queue/cron, diagnóstico, SQL
  sin payloads y recuperación de reservas.

### Verificaciones realmente ejecutadas

- php artisan test, suite final: 1356 pruebas, 12081 aserciones, 1356 correctas, 367042 ms. Resultado local; CI remota no ejecutada.
- Focal operacional anterior a la última prueba concurrente: 46 pruebas y 686 aserciones, correcta. Prueba HTTP concurrente aislada: 1 prueba y 6 aserciones, correcta. La suite final incluye ambas.
- Pint --test sobre todos los PHP modificados/nuevos; php -l sobre todos ellos. Resultados correctos.
- npm ci --ignore-scripts; npm run build: correcto con Vite 8.3.4. node --check sobre los 8 bundles JS: correcto.
- composer validate --strict: correcto. composer audit --locked --no-dev: cero advisories. npm audit y npm audit --omit=dev: cero vulnerabilidades.
- git diff --check: correcto. schedule:list --timezone=Europe/Madrid verificado por tests; no se ejecutó schedule:run contra datos reales.
- La prueba concurrente falló inicialmente por rutas absolutas Windows de caché del fixture; se corrigió usando rutas relativas temporales. Dos kernels HTTP independientes producen 302/429 y exactamente un run/Job queued.
- Build conserva avisos no bloqueantes de imagen login-bg resuelta en runtime y deprecación Node module.register. No se sustituyó esa imagen.

### Despliegue, rollback, límites y pendientes

- Requiere revisar/aplicar la migración aditiva, publicar bundles/configuración y provisionar worker dedicado: php artisan queue:work operations --queue=operations --timeout=14400 --tries=1 --sleep=3. No modificar .env automáticamente.
- Comprobar PHP >=8.4.1 y señales/timeouts del host. El estado ACTUAL de cron/Queue productivos no se infiere del repositorio.
- Checks: migrate:status, schedule:list Madrid, queue:failed, supervisor, cron cada minuto, SQL de estados/runs/jobs y dos intervalos de heartbeat operations-health. Certificar Queue con una acción ordinaria autorizada por admin en despliegue; Codex no la ejecutó.
- Rollback: detener operations y pausar cron, confirmar procesos terminados, volver a código compatible conservando tablas/evidencia. No ejecutar down ni rollback genérico; no consumir jobs nuevos con código antiguo. Mantener worker default.
- Pendientes: certificación en MySQL/MariaDB y bajo carga, cron/supervisor reales, validación visual móvil/desktop/teclado en QA y supervisión externa del heartbeat del propio monitor.
- El detector de omisiones depende de marcadores CLI existentes cubiertos por tests. Mantener ese contrato si cambia el vocabulario. El hardening no es una auditoría exhaustiva de todos los logs legacy; Stock conserva su manejo previo fuera del ledger.
- No se ejecutaron sincronizaciones reales, backfills, cierres, envíos de email, migraciones productivas ni cambios de .env. No se amplió acceso a otros módulos.
- Rama final: feat/ops-1-operational-control; HEAD final: e7073d3affa43b7d6a5295292667993b7a164493; cambios sin commit.
- Commit recomendado: feat(operations): add audited admin task control and scheduler health.

### Inventario exacto de archivos de la entrega

~~~text
A	app/Console/Commands/CheckOperationalTaskHealthCommand.php
M	app/Console/Commands/PruneTransversalDataCommand.php
A	app/Console/Commands/ReleaseOperationalTaskCommand.php
A	app/Console/Commands/RunOperationalTaskCommand.php
M	app/Console/Commands/SyncStockAnalysisCommand.php
M	app/Http/Controllers/Reports/Operations/OperationalAlertController.php
A	app/Jobs/Operations/ExecuteOperationalTask.php
A	app/Models/OperationalTaskRun.php
M	app/Services/Campaigns/GoogleCampaignSyncService.php
M	app/Services/Campaigns/MetaCampaignSyncService.php
M	app/Services/Operations/OperationalAlertService.php
A	app/Services/Operations/OperationalTaskCatalog.php
A	app/Services/Operations/OperationalTaskHealthService.php
A	app/Services/Operations/OperationalTaskOutput.php
A	app/Services/Operations/OperationalTaskService.php
M	composer.lock
M	config/queue.php
A	database/migrations/2026_10_15_120000_create_operational_task_runs.php
M	docs/ai/DECISIONS.md
M	docs/ai/HANDOFF.md
A	docs/ai/OPERATIONS.md
M	docs/ai/PROJECT_CONTEXT.md
M	docs/ai/ROADMAP.md
M	docs/ai/SEO_ANALYTICS.md
M	docs/informe-comisiones.md
M	docs/operaciones-produccion.md
M	package-lock.json
D	public/build/assets/app-34mOoJaZ.js
D	public/build/assets/app-BqB0BBS7.css
A	public/build/assets/app-BvRk9kiK.js
A	public/build/assets/app-DfvlhaOd.css
A	public/build/assets/app-shell-C60se5JH.js
D	public/build/assets/app-shell-DKbHEObD.js
A	public/build/assets/calls-dashboard-CNL44Zwq.js
D	public/build/assets/calls-dashboard-pf9BB5IL.js
A	public/build/assets/campaigns-dashboard-C0wdkSRf.js
D	public/build/assets/campaigns-dashboard-uwC_KUe1.js
A	public/build/assets/commercial-commissions-dashboard-DIO8X5Lc.js
D	public/build/assets/commercial-commissions-dashboard-DjAaqBZU.js
D	public/build/assets/leads-dashboard-B0vS8zzF.js
A	public/build/assets/leads-dashboard-D6fLg-lw.js
D	public/build/assets/reservations-sales-dashboard-C7IIG8FY.js
A	public/build/assets/reservations-sales-dashboard-CtEu6ItD.js
A	public/build/assets/stock-dashboard-a7G92PVg.js
D	public/build/assets/stock-dashboard-BrzfZPFN.js
M	public/build/manifest.json
M	resources/views/reports/operations/alerts.blade.php
M	routes/console.php
M	routes/web.php
A	tests/Concerns/AssertsOperationalSchedule.php
M	tests/Feature/CampaignCommandsTest.php
A	tests/Feature/OperationalTasksTest.php
M	tests/Feature/ReservationsSalesCommercialPerformanceTest.php
M	tests/Feature/SalesforceCallsScheduleTest.php
M	tests/Feature/SeoAnalyticalEvaluationsTest.php
M	tests/Feature/SeoAnalyticalSnapshotsTest.php
M	tests/Feature/SeoExecutiveDailyEmailTest.php
M	tests/Feature/SeoSyncCommandsTest.php
M	tests/Feature/SeoTechnicalHealthSyncTest.php
A	tests/Fixtures/operational_http_request.php
A	tests/Fixtures/operational_schedule_baseline.php
~~~

## 2026-10-15 — OPS-1, correcciones tras revisión 41c1e7a

### Estado y base verificada

Trabajo local revisable, sin commit ni push. Rama existente
feat/ops-1-operational-control; HEAD inicial y final:
41c1e7abf8b60d5e95f4af31287d5820a5b5f21a.
Se comprobó worktree limpio antes de modificar y se ejecutó git fetch origin;
origin/main: e7073d3affa43b7d6a5295292667993b7a164493.
No se crearon ramas, PR ni despliegues. No se ejecutaron integraciones reales,
backfills, correos, liberaciones reales ni migraciones productivas.

### Cambios y decisiones

- Matriz común de retorno: 0 éxito acreditado; 1 fallo técnico; 2 entrada
  inválida; 3 omisión iniciada; 4 bloqueo/estado incierto; 5 evaluación de salud
  con incidencias. check-health usa 0/1/5; release 0 significa liberación auditada,
  nunca éxito de sincronización. La salida nativa del comando se conserva en el run.
- El monitor usa unhealthy y last_completed_id para acreditar evaluación técnica
  sin atribuir éxito global ni generar fallos recursivos. Un monitor técnicamente
  recuperado puede resolver su fallo previo aunque aún encuentre tareas enfermas.
- Inicio de observación persistente: nuevas tareas esperan su primera ocurrencia
  futura más margen; estados previos conservan created_at. Sin runs fabricados,
  sin resolver alertas por el margen inicial ni ocultarlas con un reintento queued.
- Las recuperaciones reconcilian solo la tarea terminada, evitando multiplicar
  incidencias de las otras tareas. El chequeo completo conserva cadencia cinco min.
- Release exige confirmación externa, motivo cerrado y reserva candidata huérfana;
  la auditoría y transición failed son atómicas. Registra momento/correlación y UID
  efectivo cuando existe posix_geteuid; en Windows unverified_cli/null. No identifica
  una persona a partir del entorno. Referencia opcional OPS-NNN, sin texto libre.
- Catálogo único de 22 tareas y 18 manuales, firmas/argumentos ordinarios,
  horarios (reseñas 02:20 Europe/Madrid), locks y cola operations intactos.

### Archivos modificados y finalidad

- app/Console/Commands/CheckOperationalTaskHealthCommand.php: 0/1/5 sanitizados.
- app/Console/Commands/RunOperationalTaskCommand.php: retorno según evidencia real.
- app/Console/Commands/ReleaseOperationalTaskCommand.php: validación y liberación auditada.
- app/Console/Commands/PruneTransversalDataCommand.php: proteger último heartbeat y retener unhealthy.
- app/Models/OperationalTaskRun.php: cast entero de exit_code.
- app/Services/Operations/OperationalTaskCatalog.php: constante de clave del monitor, sin alterar contratos.
- app/Services/Operations/OperationalTaskExitCode.php (nuevo): semántica común de resultados.
- app/Services/Operations/OperationalTaskHealthService.php: bootstrap, heartbeat, incidencias y recuperación.
- app/Services/Operations/OperationalTaskService.php: transiciones y auditoría transaccional de liberaciones.
- database/migrations/2026_10_15_130000_extend_operational_observation_and_release_audit.php (nueva): esquema aditivo.
- resources/views/reports/operations/alerts.blade.php: estado textual/Design System unhealthy.
- tests/Feature/OperationalTaskReviewTest.php (nuevo): regresiones de revisión.
- tests/Feature/OperationalTasksTest.php: fixtures acordes a margen inicial y motivo obligatorio.
- tests/Fixtures/operational_http_request.php: transacción IMMEDIATE solo en fixture SQLite concurrente.
- docs/ai/OPERATIONS.md: matriz, arranque, alertas, auditoría y límites.
- docs/operaciones-produccion.md: despliegue, supervisión, runtime y rollback.
- docs/ai/PROJECT_CONTEXT.md: arquitectura realmente implementada.
- docs/ai/DECISIONS.md: decisiones operacionales.
- docs/ai/ROADMAP.md: estado local pendiente de aprobación/certificación.
- docs/ai/HANDOFF.md: evidencia de esta entrega.

### Base de datos, seguridad y rendimiento

Una migración aditiva: monitoring_started_at y last_completed_id en estados;
siembra del catálogo sin runs y migración de punteros existentes; tabla separada
operational_task_releases con índices run_id y task_key/released_at. No se borra
historial. Retención conserva evidencia apuntada, reservas e incidencias abiertas;
los eventos de liberación no se podan automáticamente.

Se mantiene admin activo + allowlist + CSRF + Queue; no hay endpoint de release ni
argumentos libres. Mensajes constantes, sin stdout, excepciones crudas o identidad
humana inventada. No se modifican .env, credenciales ni dependencias.
Snapshot usa dos consultas acotadas por catálogo/punteros; check añade consulta
por claves/tipos operacionales abiertos usando índice task/state. Sin escanear
report_sync_runs o historial completo ni llamar a Salesforce desde el panel.

### Verificaciones realmente ejecutadas

- php artisan test: 1387/1387 pruebas, 12484 aserciones, 312493 ms, exit 0.
- php artisan test --filter=Operational: 78/78, 1095 aserciones, exit 0.
- Prueba HTTP concurrente aislada: 1/1, 6 aserciones, exit 0.
- Una ejecución completa anterior falló únicamente en el fixture HTTP concurrente
  (302/500 frente a 302/429). Se ajustó SQLite a transacción IMMEDIATE para adquirir
  reserva de escritura antes de leer; no tiene locks por fila. Después pasó aislada,
  el conjunto operacional y la suite completa. No cambia la configuración productiva.
- Pint --test sobre todos los PHP modificados/nuevos: pasa tras aplicar Pint al fixture.
- php -l sobre los 14 archivos PHP/Blade modificados/nuevos: sin errores.
- npm run build: pasa, Vite 8.3.4; assets sin diferencias respecto a HEAD.
  Warnings existentes: login-bg.jpg resuelto en runtime y module.register de Node deprecado.
- composer validate --strict: pasa.
- composer check-platform-reqs --lock --no-dev: pasa con PHP local 8.4.21.
- composer audit --locked --no-dev: sin advisories; npm audit: 0 vulnerabilidades.
- git diff --check: pasa.
- schedule:list --timezone=Europe/Madrid --no-ansi: 22 tareas; reseñas 20 2 * * *.
  Regresión automatizada contrasta todos los horarios, argumentos y mutex previos.
- Sin diferencias en composer.json/lock, package.json/lock, routes/console.php,
  config/queue.php, ExecuteOperationalTask.php ni public/build.
- No se ha modificado JavaScript específico. No se afirma resultado de CI remota.

### Despliegue posterior autorizado, rollback y riesgos pendientes

Aplicar la migración aditiva antes de reactivar el código y worker nuevos, con
plan de mantenimiento y migrate:status previo. Conservar conexión/cola operations,
timeout y retry_after. Reiniciar de forma controlada los workers tras el cambio;
no lanzar sincronizaciones para comprobar instalación. Para rollback del código,
conservar columnas y tabla de auditoría; no ejecutar migration down ni borrar runs.

El operador confirma PHP 8.4.21 en web, CLI y worker, compatible con el mínimo
8.4.1 del composer.lock definitivo. El repositorio conserva ^8.3 en composer.json;
no basta esa restricción para acreditar compatibilidad del lock. Comprobar en
cada entorno real sus extensiones y composer check-platform-reqs --lock --no-dev.
No se han inspeccionado los procesos productivos ni certificado MariaDB/InnoDB,
cron, señales/timeouts, supervisor o retención a escala.

Verificar cron cada minuto, schedule:list en Madrid, servicio del worker dedicado
y evidencia real de queued/started/completed en el panel/BD. Supervisión externa
independiente debe ejecutar check-health y clasificar 0/1/5 para detectar incluso
cron totalmente detenido. Ninguna lista de horarios acredita ejecución real.
Laravel genera ScheduledTaskFailed/log genérico por cualquier retorno no cero,
pero continúa otras tareas; no hay listeners propios que creen alertas recursivas.
Los observadores externos deben clasificar 3/4 como diferimiento y 5 como incidencias,
sin presentarlos como éxito ni como fallo técnico del monitor.

Nunca liberar por timeout solamente: verificar terminación del proceso y sus hijos
en todos los hosts. UID OS no identifica a una persona; atribución humana requiere
auditoría externa autenticada/ticket. Sin confirmación fiable conservar la reserva.
Sin cambios incompatibles de sincronización; operations:release sí exige ahora
--reason además de --confirm-stopped. Adaptar procedimientos existentes.

## 2026-10-15 — PR #78, aislamiento del HTTP concurrente y diagnóstico separado de CI

Base verificada antes de editar: d5b37b8b27ff56d56f04961553cd0b768a58c4ea;
rama feat/ops-1-operational-control, worktree inicialmente limpio. Sin rama nueva.

### Cambios mínimos y causa

Archivos: tests/Feature/OperationalTasksTest.php y este HANDOFF.
Cada proceso recibe rutas exclusivas APP_PACKAGES_CACHE, APP_SERVICES_CACHE,
APP_CONFIG_CACHE y APP_ROUTES_CACHE con prefijo process-0/process-1 dentro del
mismo directorio UUID de prueba. Laravel reconstruye manifiestos mediante
Filesystem::replace/rename antes de llegar a la barrera: compartir el destino
expone la carrera de Windows Acceso denegado. El aislamiento evita esa escritura
compartida sin reintentar rename, añadir sleeps ni reconstruir cachés globales.
Las rutas relativas son resueltas por Laravel contra base_path en Windows/Linux.

Ambos procesos siguen arrancando mediante Symfony Process, comparten SQLite y
barrera, y envían POST real al controlador con un administrador activo sintético.
Se preservan respuestas 302/429, un run queued y un Job operations. El fixture
conserva transaction_mode IMMEDIATE y busy_timeout; no se toca la exclusión
productiva. El finally detiene los procesos y purga la conexión antes de eliminar
los archivos planos, incluidos los manifiestos privados y temporales de rename.
Tras las diez repeticiones no quedan directorios ops-concurrency temporales.

### CI: causa distinta, corrección separada en el test de rate limiting

Se consultaron el PR y los jobs/logs del HEAD d5b37b8:
https://github.com/Hispania-Real-Motor/informes-app-hrmotor/actions/runs/38726591742/job/116393856177
Run CI 172: falla PHP tests en admin_rate_limit_is_per_actor_and_never_replaces_non_admin_403,
esperaba 429 y recibió 302. No es el fallo rename de Windows. El test concurrente
no figura como fallo. Pint/build/whitespace quedaron skipped después del fallo PHP;
no se presentan como verdes. El resumen remoto muestra 1 failed, 1284 warnings,
102 passed y 12472 aserciones; esas warnings no equivalen a fallos de aserciones.

El test elegía first admin sin asegurar que fuera el actor de la sesión que crea
Tests/TestCase. Se reprodujo localmente con dos administradores sintéticos:
el contador de un actor y la petición de otro producen el mismo 302 inesperado.
Ahora el test crea y autentica explícitamente al administrador cuyo contador llena.
No cambia autorización ni rate limiting productivo. La reproducción controlada
falló como se esperaba (1 prueba/1 aserción); la corrección aislada pasa con 13
aserciones, incluidos los doce 403 de Dirección. Ambas correcciones son hunks
independientes del mismo archivo de tests.

### Evidencia local completada

- Concurrente aislado: 1/1, 6 aserciones, 38126 ms, exit 0.
- Diez ejecuciones consecutivas adicionales, sin cambiar código entre ellas:
  10/10, 60 aserciones, 124962 ms acumulados, todas exit 0.
- Clase OperationalTasksTest completa: 41/41, 623 aserciones, 28896 ms, exit 0.
- Pint --test del archivo y de todos los PHP cambiados por el PR frente a
  origin/main: pasa. php -l del archivo: sin errores. git diff --check: pasa.
- composer validate --no-check-publish --strict: pasa; composer audit --locked
  --no-dev: sin advisories. No cambian dependencias.
- npm run build: pasa, assets sin diff. Warnings existentes de login-bg.jpg
  resuelto en runtime y module.register de Node deprecado; no se modifica frontend.

### Seguridad, rendimiento y acciones pendientes

No cambian producción, scheduler, catálogo, permisos, argumentos, reservas,
Queue, fixture HTTP ni phpunit.xml. Sin migraciones, ajustes de configuración,
.env, secretos ni limpieza de caché global. No se ejecutan sincronizaciones,
workers, liberaciones reales, despliegues o integraciones externas.

Se mantiene concurrencia real y tiempos de espera existentes. No cambia arquitectura:
PROJECT_CONTEXT y DECISIONS no requieren actualización por este arreglo de tests.
El commit local correctivo está autorizado; no se hace push por la restricción
previa de requerir autorización expresa. Los checks remotos del nuevo commit
requieren publicación y una nueva ejecución de CI Linux antes de certificar el PR.
No se afirma certificación productiva ni CI verde a partir de resultados locales.

Verificación final de esta corrección: php artisan test completa pasa con
1387/1387 pruebas, 12484 aserciones, 342171 ms y exit 0. Se ejecutó después de las
diez repeticiones y la clase completa, sin cambios de código entre ellas. Solo
resta la ejecución remota sobre el commit publicado; el run 172 sigue acreditando
el fallo del HEAD anterior, no el resultado de esta corrección.

## 2026-10-19 — Cierre productivo OPS-1 y límite del monitor/scheduler

Base real verificada con status/rama/HEAD/fetch: origin/main
3154bd033671b4ad3bc5e5e06f93b39f51331c29 (merge PR #78). Worktree limpio;
checkout anterior feat/ops-1-operational-control en 18522e1. Rama nueva solicitada:
fix/ops-1-monitor-production-closure, creada desde ese origin/main.

### Causa, cambio y alcance revisado

Laravel ScheduleRunCommand convierte toda salida no cero de un comando programado
en ScheduledTaskFailed y reporta excepción. El ledger ya distinguía unhealthy/5,
pero operations:run propagaba 5 como fallo técnico al padre. Se elige flag CLI
--scheduler solo para operations-health en routes/console.php. Tras verificar run
unhealthy/5 con inicio/fin, last_completed_id y reserva liberada, devuelve 0 técnico.
Se mantienen estado y exit_code persistidos, checker y wrapper directos con 5,
alertas y heartbeat. Se rechaza el flag para otras claves; ningún 3/4/fallo se normaliza.
Se descarta modificar el checker o filtrar logs por pérdida de contrato/evidencia.

La finalización y reconciliación se sacan del catch de errores del comando hijo:
si fallan después de persistir unhealthy, el wrapper retorna fallo técnico, no
traduce una evaluación incompleta a éxito. Se añade una consulta por PK al monitor,
sin escanear historia ni multiplicar el chequeo de todas las tareas.

Archivos de código/tests:
- app/Console/Commands/RunOperationalTaskCommand.php: límite explícito del scheduler.
- app/Services/Operations/OperationalTaskService.php: propagación del fallo de finalización.
- routes/console.php: opción solo del monitor, mismos cron/mutex/22 tareas.
- tests/Concerns/AssertsOperationalSchedule.php: verifica la opción exclusiva y calendario.
- tests/Feature/OperationalMonitorSchedulerTest.php (nuevo): scheduler Laravel en callback
  aislado, cero/una/varias incidencias, contrato directo, fallos/código inesperado,
  pérdida de reserva, fallo de auditoría, no recursión y recuperación de tres alertas.

Documentos: docs/operaciones-produccion.md, docs/ai/OPERATIONS.md,
docs/ai/DECISIONS.md, docs/ai/PROJECT_CONTEXT.md, docs/ai/ROADMAP.md y este HANDOFF.
No migraciones, nuevas dependencias, cambios de cola, catálogo, fórmulas, permisos,
UX ni assets. Conexión operations y worker default intactos; argumentos ordinarios
y serialización F2/F5 no cambian. Sin .env ni secretos en el diff.

### Producción y diagnóstico: hechos aportados frente a límites

El operador acredita F2 4281 completed/cutoff 2026-10-15 14:45:15 UTC,
F5 1 completed/fuente 4281, pipeline run 28 success con F2 4283/F5 2 alineados
y dashboards recuperados. Se documentan recuentos agregados y las 15 referencias
no resueltas de F5; no se ejecuta ni recomienda repetir bootstrap/snapshots.
El 19/10 acredita infra-01, Compose OPS independiente informes-ops y run 1622
manual success/0 en operations. Runbook distingue evidencia comunicada de inspección
propia: Codex NO accedió al host. No se copia/inventa el YAML instalado ni se
reconstruye el Compose original ausente. Procedimientos de red/imagen/mount,
provisión/recuperación, logs acotados, jobs fallidos y reservas están documentados.

GA4, Search Console y Tasaciones: se inspeccionan comandos, clientes, config,
report_sync_runs y reconciliación de fingerprints. No hay evidencia actual de
causa OAuth ni defecto específico reproducible que explique los fallos históricos.
El runbook enumera posibles clases de fallo y consultas por índice/dataset/source/
status con límites. Falta estado actual, último fallo/éxito/cutoff y categoría/HTTP
de errores recientes sanitizados. Las alertas no se cierran por despliegue, skipped
o monitor unhealthy. Tasaciones conserva impresión legacy de getMessage(): stdout
no debe compartirse; el ledger lo descarta. Hardening general de CLI queda pendiente.

### Verificaciones completadas antes de cerrar la suite general

- php artisan test --filter=Operational: 94/94, 1249 aserciones, 12689 ms, exit 0.
  Incluye autorización, cola dedicada, doble proceso concurrente, timeout/unknown,
  heartbeat Madrid/DST y las 16 regresiones añadidas. Fixtures iniciales ajustados
  a CallbackEvent (retorno booleano) y a omisiones reales; no se relajan contratos.
- Pint --test en todos los PHP modificados/nuevos: pasa; php -l en los cinco: pasa.
- composer validate --strict y check-platform-reqs --lock --no-dev: pasan, PHP 8.4.21.
- composer audit --locked --no-dev: sin advisories; npm audit: 0 vulnerabilidades.
- npm run build: pasa; warnings existentes login-bg.jpg/runtime y module.register
  deprecado. Assets idénticos a main; no hay JavaScript específico modificado.
- schedule:list --timezone=Europe/Madrid: 22 tareas, reseñas 02:20; solo monitor con flag.
- git diff --check: pasa. Catálogo, enum, Queue, jobs, recursos y lockfiles sin diff.

### Acciones humanas y riesgos pendientes

Correctivo pendiente de revisión y despliegue humano. No hay migraciones ni cambio
de .env; no se interviene en producción. Tras despliegue comprobar ocurrencia
natural, unhealthy/5 persistido y ausencia de error técnico por ese 5; supervisión
externa conserva checker/5 y ausencia de heartbeat. Recuperar solo OPS conforme
al YAML real aprobado, sin reinicios globales que afecten a default.

Pendiente: reinicio real del host, señales/parada bajo carga y tarea de cuatro
horas, valores exactos de logging/grace del YAML, diagnóstico actual de integraciones.
No se ejecutaron sincronizaciones, cargas completas, snapshots, comandos productivos,
reinicios, cambios de alertas reales ni despliegues. Rollback del código conserva
ledgers/worker; reaparece ruido 5 sin destruir evidencia. No hacer merge automático.

Validación general final, realmente ejecutada: php artisan test pasa con
1403/1403 pruebas, 12814 aserciones, 317664 ms y exit 0. Incluye las suites de
integraciones aisladas (GA4/Search Console/Tasaciones). No certifica su estado
externo actual. Se prepara commit y PR hacia main para revisión humana, sin merge
ni despliegue. Resultados remotos posteriores se comunican con evidencia separada.

Revisión final adicional: prueba sintética local (sin red) del mensaje sanitizado
Salesforce SOQL HTTP 400/INVALID_FIELD contra invalidFieldFromMessage devolvió null.
El fallback de retirada de campos de Tasaciones depende de un nombre que el cliente
sanitizado no conserva. Se documenta esta limitación separadamente: no se acredita
como causa productiva, ni se cambia la sincronización ni restaura un payload bruto.
Debe contrastarse con el tipo de error reciente antes de abordar otro correctivo.

PR #79 creado hacia main, rama publicada. CI run 39228596171 del commit 19c08b7:
PHP tests, Pint, Composer/audit, build y whitespace completados con success.
La actualización documental posterior no cambia el código ya probado; no se
extrapola ese resultado a futuros commits sin consultar su ejecución remota.


## 2026-10-23 — Fase A publicitaria y propuesta de estado actual

Rama: fix/campaign-advertising-table-and-current-status.
Base: 01d3aa8ad428ad413f184741d9a4f2314696f1fe. Trabajo en checkout aislado;
no se sobrescriben los cambios ajenos del checkout principal.

### Resumen, decisiones y alcance

Causa raíz: detalle basado en cualquier actividad retenía procedencias sin
gasto publicitario; columnas funcionales variables confundían compras;
Campañas a revisar admitía Salesforce antes de calcular benchmarks. La fuente
histórica de estado no acredita vigencia.

Detalle: Meta/Google, fuente publicitaria y spend finito > 0. Excluye cero,
negativo/desconocido/inválido aunque haya resultados comerciales. Gasto positivo
sin resultados permanece. Conteos por motivo únicamente en DOM. Se retiran
result_count/cost_per_result solo de columnas; Coste por compra usa
cost_per_purchase. Columnas v5 migran a v6 sin tocar otras preferencias. Solo
importes del detalle usan — con tooltip; cero válido conserva formato EUR.

reviewCampaigns filtra elegibles antes de media por tipo/top 8; misma prioridad,
fórmulas y umbrales. Cambio intencional limitado al bloque; cache payload v5
invalida la representación v4. No se cambia universo económico general, API/CSV
legacy, filtros históricos ni rankings ajenos. Estado sigue histórico. Fase B
requiere autorización de nueva persistencia/operación: propuesta en documento
independiente; ninguna decisión arquitectónica implementada.

### Archivos de la tarea

- app/Services/Campaigns/CampaignDashboardDatasetService.php: filtro local del
  bloque revisión y versión de caché, sin cambios económicos.
- resources/js/reports/campaign-presentation.js y campaigns-dashboard.js:
  elegibilidad, formato del detalle, columnas/preferencias y renderizado.
- tests/Feature/CampaignDashboardTest.php y
  tests/js/campaign-presentation.test.mjs: regresiones focalizadas.
- public/build/manifest.json y nuevo bundle de campañas referenciado: build
  conjunto; se conserva el bundle anterior, sin borrados.
- docs/informe-campanas.md y docs/ai/CAMPAIGN_PRESENTATION_DIAGNOSTIC.md:
  reglas vigentes distinguidas de antecedentes.
- docs/ai/CAMPAIGN_CURRENT_STATUS_PROPOSAL.md: diseño propuesto, no implementado.
- docs/matriz-trazabilidad-kpi.md: registro focalizado pendiente de auditoría,
  sin certificar otros KPIs ni copiar estructura ajena no incluida en la base.
- docs/ai/CAMPAIGN_PHASE_A_REVIEW.md: contrato Docs-Impact para futura PR.
- docs/ai/HANDOFF.md: esta entrada. PROJECT_CONTEXT/DECISIONS no cambian porque
  no se incorpora arquitectura nueva ni decisión irreversible.

### Integridad, seguridad y rendimiento

Sin migraciones, escrituras de datos, sincronizaciones ni cambios de auth/CSP,
permisos, deduplicación, first touch o fórmulas. No se consulta base productiva
ni proveedores. Escape HTML conservado. Filtrado en memoria lineal, sin nuevas
consultas ni red. Los estados actuales no se resuelven desde inversión.

El agente principal ejecutó sonda temporal de paridad con servicio original
obtenido de git show de la base y servicio actual, misma fecha congelada y
fixtures SQLite :memory:. 1 test/27 aserciones correctos, 2,725 s. Mes abierto y
cerrado × Todas/active/inactive: KPIs, filas completas, exportRows y rankings
salvo review_campaigns idénticos. Hashes de seis tablas de métricas,
atribuciones, cierres, snapshots y eventos iguales antes/después. Conteos de
filas 4/4/0 en ambos servicios. La sonda/copia temporal se retiró, sin incluir
código auxiliar en el commit; JSON agregado en storage/app ignorado. Evidencia
sintética local, no auditoría de datos productivos ni prueba de MySQL real.

### Pruebas comunicadas por el agente principal

- PHP focalizado: 50/50, 519 aserciones correctas.
- node --test tests/js/campaign-presentation.test.mjs: 15/15 correctas.
- npm run build final: correcto; manifest y bundle actualizados juntos.
- php -l y Pint focalizado: correctos.
- Suite general: 1432/1432 tests, 13131 aserciones correctas, 375,622 s.
  PHP Herd 8.4 -d max_execution_time=0 vendor/bin/pest --compact; SQLite
  :memory: y APP_KEY sintética solo en proceso, sin modificar .env.
- git diff --check: correcto en revisión documental inicial; repetir final.

La revisión documental fue delegada a report_docs_maintainer, con diff completo,
base y alcance Campañas/Detalle/Campañas a revisar. Se contrastaron dataset,
clientes/sincronizadores, persistencia, formateadores y pruebas. Guía/matriz
esqueleto/validador del checkout principal se leyeron como referencia ajena;
no se incorporan esos cambios por copia. La validación externa requiere refs
finales y root explícito del checkout aislado, y no debe declararse exitosa si
falla por guía o estructura general ausente en esta base.

### Acciones manuales y riesgos

No desplegar ni fusionar automáticamente. Publicar fuentes, manifest y bundle
juntos mediante procedimiento autorizado; comprobar asset servido y QA visual
de columnas, preferencias, exclusiones, tooltips y filtros. Sin variables de
entorno nuevas, migraciones, syncs o invalidación de snapshots. Rollback:
release anterior con assets o revertir código y recompilar, sin operaciones de
base de datos. La caché usa namespace de código; no manipular cierres.

Pendientes: aprobación de Fase B, QA real de navegador, auditoría integral de
trazabilidad KPI y estados de campañas de producción. Desaparición visual no
implica pérdida de filas en API/CSV. No presentar como actuales los estados
históricos ni certificar integraciones remotas desde pruebas simuladas.


Revisión documental ejecutada: Python del runtime con -B -m unittest discover
-s C:/Users/Usuario/Herd/informes-app-hrmotor/tests/documentation -p test_*.py:
27/27 correctas, 4,379 s. Es la suite externa de infraestructura documental,
no certificación integral de la matriz. Comprobación de enlaces Markdown
locales de los seis documentos: cero destinos inexistentes; git diff --check
correcto. La guía y validador no se copiaron desde el checkout principal.


La nueva matriz incorpora el esquema contractual de 23 campos y el índice de
los seis informes/pestañas de Comisiones como pendientes, para permitir control
estructural posterior. No son fichas auditadas ni traslado de reglas de otros
informes. Solo Campañas incluye evidencia focalizada de esta tarea.


Validación documental integral realmente ejecutada mediante módulo externo
scripts/check_documentation_integrity.py del checkout principal (solo lectura),
Python runtime -B: changes_between(base=01d3aa8ad428ad413f184741d9a4f2314696f1fe,
head=HEAD local de Fase A, root=checkout aislado), seguida
de validate(changes, cuerpo CAMPAIGN_PHASE_A_REVIEW.md, root=checkout aislado).
Resultado: FAIL sobre 13 rutas, único error: Falta referencia documental
obligatoria: docs/guia-mantenimiento-documental.md. La guía existe únicamente
como cambio ajeno del checkout principal y no se copia ni se incorpora aquí.
validate_matrix(root=checkout aislado) devuelve cero errores. No se declara
superado el validador integral ni se confunde con los 27 tests externos que sí
pasaron. El agente principal repitió la validación tras incorporar esta
evidencia: mismo único bloqueo por guía ausente; el código funcional no cambia.

## 2026-10-23 — Reconciliación documental de PR #85 con main

Revisión documental delegada a `report_docs_maintainer` en el checkout aislado
de PR #85. Referencias contrastadas: Fase A
`6fe686ad5dda65664af1defb20164dcbc41d2345` y main
`e314c8d48e8deb091206bd8a3aadb3dff910929e`. Este trabajo resuelve la colisión
add/add de la matriz; no incorpora la implementación posterior de Fase B.

Se conserva el contrato general de 23 campos, las secciones de los seis informes,
las seis pestañas de Comisiones y todos los estados pendientes de auditoría de
main. Dentro de Campañas se incorpora el registro focal de Fase A, subordinado
al encabezado del informe; no se transforma en una ficha KPI verificada.
Se conservan referencias funcionales y la propuesta de estado actual como
propuesta no implementada en esta rama. La evidencia sintética no acredita
datos productivos ni estado remoto vigente.

Contraste semántico: el diff funcional de Fase A limita la modificación PHP a
elegibilidad de `reviewCampaigns()` antes del benchmark y a namespace de caché.
La fórmula `cost_per_purchase`, `divide()` con divisor nulo/cero y redondeo de
cuatro decimales permanecen intactos. La selección visual de filas y columnas
no elimina datos de API/CSV; el histórico de estados conserva su limitación de
vigencia. Se contrastaron helpers JavaScript y regresiones de campañas/CSV,
snapshots y atribuciones. No se consultaron bases de datos ni proveedores.

Archivos de esta revisión: `docs/matriz-trazabilidad-kpi.md` y este HANDOFF.
Sin migraciones, configuración funcional ni cambios de seguridad o rendimiento.
La matriz íntegra de main y el registro focal son complementarios: el primero
define el contrato pendiente y el segundo documenta solo el alcance contrastado
de Fase A. El fallo histórico del validador por guía ausente documentado arriba
corresponde a la base antigua; el resultado de esta reconciliación y sus pruebas
debe registrarse por separado tras la validación local final.

Pendientes de cierre por el agente principal: resultados de tests documentales,
validador integral con descripción de PR y pruebas funcionales afectadas;
revisión final de diff y publicación mediante push normal. No se declara una
suite general ejecutada en esta resolución. No fusionar ni desplegar el PR.

Verificación estructural ejecutada durante la revisión: al retirar únicamente
el registro focal añadido, el texto restante coincide literalmente con la
matriz de `origin/main`; 23 campos, seis encabezados de informes y seis filas de
pestañas de Comisiones. Los 21 destinos Markdown locales de la matriz existen,
incluida la propuesta. Sin marcadores de conflicto en la matriz;
`git diff --check` correcto. No sustituye al validador integral ni a los tests.

Cierre local del principal: tests PHP de CampaignDashboardTest50/50,519
aserciones,2m57,697s; JS FaseA15/15; tests documentales36ejecutados,35correctos
y1skip por privilegios Windows de symlink. El primer intento documental dio
5fallos por el destino propuesta ausente únicamente en la fixture; se añadió
su archivo sintético y una regresión que exige error al retirarlo, sin relajar
el script. Guía y tests se revisan juntos conforme al contrato de controles.
Archivos propios de resolución: matriz, HANDOFF, guía y fixture/test documental;
el resto de infraestructura entra intacta desde main mediante merge. No cambia
PHP/JS de aplicación, configuración funcional, seguridad, DB ni rendimiento.

Enlaces locales de matriz/informe/propuesta comprobados; código y assets de A
idénticos a6fe686a; manifest apunta campaigns-dashboard-C4UL5FZw.js y existen
todos sus destinos. Ninguna prueba eliminada ni marcador o conflicto pendiente.
FaseB conserva refs/heads/feat/campaign-current-status-and-number-format en
59e822b8d05f64fab03816c35885d6f52dad7963; su checkout queda intacto. La suite
general no se ejecutó en esta resolución. No se ejecutan migraciones,
sincronizaciones, despliegues ni fusión del PR; solo merge de main hacia su rama.
Descripción de PR preparada con Docs-Impact:updated y Docs-Matrix-Impact:updated.
Validación integral del SHA de merge y push normal quedan como pasos finales;
si aparece concurrencia remota, detenerse sin force. CI remota pendiente.

Validación posterior al merge e913f08bfd8cc1df083c2adbf05fa7dfe3ac0941:
PASS integral sobre15rutas contra main e314c8d con descripción realista de PR.
Padres del merge:6fe686a y e314c8d, sin reescritura de historia. Revisados diff
final, enlaces, ausencia de conflictos y conservación de FaseB. Publicación
autorizada mediante push normal a la rama remota de PR85, sin fusionar la PR;
los resultados de GitHub Actions deberán comprobarse tras la publicación.

## 2026-10-23 — Fase B: estado actual independiente y agrupamiento numérico

### Resumen, base y decisiones

Rama feat/campaign-current-status-and-number-format sobre main e314c8d48e8deb091206bd8a3aadb3dff910929e. Fase A no fusionada: dependencia 6fe686ad incorporada en 2f3791e, sin modificar main. El nuevo encargo autoriza implementar persistencia/operación deshabilitada. La propuesta original queda como antecedente, resuelta con una tabla y auditoría reutilizada.

Estado actual deja de depender de métricas diarias: inventario Meta/Google por lotes, identidad plataforma/cuenta/ID textual, último válido separado de observación, frescura <24h sin intentos posteriores. Metadata current_status aditiva después de caché económica; CSV/filtros históricos intactos. Un filtro histórico activo puede devolver una campaña con estado actual Pausada. Formato es-ES agrupado explícitamente en todo Campañas, sin mutar números ni IDs; ejes sin k/M. Preferencias v7 migradas selectivamente.

### Archivos y cambios de base de datos

- CampaignCurrentStatusService, comando SyncCampaignCurrentStatus, config campaign_current_status y migración aditiva campaign_current_statuses: implementación nueva aislada.
- MetaAdsClient/GoogleAdsClient: métodos paginados independientes; CampaignDashboardDatasetService: decoración posterior a caché solo en filas JSON.
- OperationalTaskCatalog/Service/HealthService y routes/console: tarea habilitable, reserva persistente, comprobación al ejecutar y supervisión que omite deshabilitadas.
- campaign-presentation.js/campaigns-dashboard.js: Estado actual, tooltips, frescura defensiva, agrupamiento y preferencias.
- CampaignCurrentStatusTest, CampaignDashboardTest, AssertsOperationalSchedule y tests JS: regresiones nuevas/mantenidas; assets Vite/manifest generados por el agente principal.
- Validador documental y prueba: mapping explícito del nuevo config. Guía, informe, matriz, decisiones pendientes, operaciones, proposal, PROJECT_CONTEXT, DECISIONS y este HANDOFF: trazabilidad focal. CAMPAIGN_PHASE_B_VALIDATION contiene contrato PR y evidencia.

Una sola tabla nueva con índice único (platform,account_id,campaign_id), índice sync_source y FK nullable al run; down elimina solo esa tabla. Se reutiliza report_sync_runs por cuenta y operational_task_runs para supervisión. No se ejecutó migración real ni se modifican tablas económicas. No se crea una segunda tabla de auditoría.

### Seguridad y rendimiento

Tarea campaigns-sync-current-status deshabilitada por defecto mediante CAMPAIGN_CURRENT_STATUS_ENABLED=false; scheduler cada seis horas minuto37 Europe/Madrid solo tras activación explícita. Ejecución manual conserva admin activo y confirmación existentes. Reserva persistente más lock global14400s, sin endpoint público. Identificadores estrictos, errors sanitizados, sin tokens/payloads completos en logs, sin auth/CSP modificados. No se sincronizan proveedores reales.

Paginación por cuenta, cien páginas/50.000 campañas, upsert500, máximo10cuentas por plataforma. Timeout30s por intento, dos intentos; presupuesto comprobado antes de página a540s más la última página y OAuth Google previo hasta60s. No es un deadline global duro. Fallo de cuenta no publica inventario parcial; otras cuentas completan. Unión de lectura por lote local fuera caché; sin consultas por fila ni red HTTP de dashboard. La cadencia se separa de horarios principales, sin garantizar ausencia absoluta de carga concurrente.

### Evidencia y pruebas

Resultados focales comunicados por el agente principal: CampaignCurrentStatusTest24/24 (154 aserciones), existentes campañas/comandos/sync legacy/operaciones167/167 (2279), integración nueva1/1 (20), JS18/18. Los comandos y resultados finales de suite/build/Pint se registrarán al cierre principal; no se anticipa su éxito. La prueba económica compara KPIs, CSV exacto, filas legacy y seis tablas antes/después de sync simulado con cierre sintético. No se inspecciona producción ni se reconstruye atribución real.

Revisión documental delegada al agente documental: contraste del diff completo contra main, archivos nuevos, clientes, esquema, servicio, proyección, operaciones y pruebas. Matriz focal sin certificar auditoría integral de KPIs. No hay fallback ni copia de código en documentos. Verificación estructural requiere commit final y contrato PR en CAMPAIGN_PHASE_B_VALIDATION; se repetirá tras cierre.

### Acciones humanas y pendientes

No fusionar/desplegar/activar. Migración nueva antes de servir nuevo código web, tarea deshabilitada; código+bundle+manifest del mismo release, sin Node en producción. Activación y primera lectura futuras requieren autorización separada, revisión de cuentas/permisos/carga/retención y supervisión. Rollback deshabilitando tarea, gestionando ejecuciones activas y restaurando release completo, conservando tabla nueva/auditoría y todo histórico. QA visual real, cobertura de proveedores y MariaDB no quedan certificados por mocks/SQLite. Runbook detallado: operaciones-produccion.md.

Ampliación final del contrato: `current_status` incluye `observed_at` y `last_valid_raw_status`, con identidad canónica o null si no es verificable, sin modificar campos legacy. La consulta filtra IDs solicitados y divide en lotes de hasta500 para evitar límites SQL; no lee todo el inventario de las cuentas. Stats por cuenta incorporan operational_run_id,pages,campaigns,recognized,unverifiable; los conteos leídos no confirman códigos desconocidos. Pint focal aplicado y sintaxis PHP correctos; JS18/18 tras ajustes. Suite documental:36 ejecutadas,35 correctas y1 omitida por falta de privilegio Windows para symlink. Build inicial correcto; se repetirá tras el ajuste final del tooltip. Suite general aún en curso al registrar esta ampliación.

Verificación documental del agente: primera repetición encontró cinco fallos de fixture por enlace de matriz a documento nuevo aún no tracked; se sustituyó por HANDOFF existente (sin alterar pruebas). Segunda repetición: resultado comunicado al agente principal al cierre. Validador CLI ejecutado con SHA completo de HEAD previo: no valida todavía la Fase B sin commit (rechaza OutsidePaths no presentes en diff comprometido); repetir tras commit final. Un intento con literal HEAD fue rechazado por exigir SHA de40 caracteres. git diff --check correcto. Estas limitaciones no son fallos de código económico.

Actualización de presentación final: temporizador único para próxima caducidad y revalidación al volver visible la pestaña; actualiza solo texto/title de celdas, sin peticiones ni métricas nuevas. Test de página abierta incluido, JS19/19 correctas según ejecución del agente principal. Bundle final se recompila después de este ajuste; su resultado y la suite general se registrarán al cerrar.

Tercera repetición documental: se retira el enlace Markdown adicional de la matriz a HANDOFF, manteniendo su ruta textual, porque la fixture de tests copia únicamente su inventario explícito de documentos. Los cinco fallos previos fueron de esos destinos ausentes dentro de la fixture, no del repositorio real; la referencia funcional existente permanece enlazada. No se cambió código ni tests para resolverlo.

Resultado documental definitivo del agente: Python -B -m unittest discover -s tests/documentation -p test_*.py,36 ejecutadas,35 correctas y1 skip por privilegio de symlink Windows,37,064s. git diff --check correcto. Validador integral queda a cargo del agente principal tras commit con SHA completo, usando CAMPAIGN_PHASE_B_VALIDATION como cuerpo PR. La comparación de semántica/refs documentales fue focal al informe Campañas y motor operacional afectado; no certifica fichas de otros informes.


Cierre focal del agente principal: PHP estados+dashboard 75/75 y693 aserciones; JS19/19; Pint --test pasado; sintaxis PHP y node --check correctos. Build final correcto con campaigns-dashboard-DlRi4wRD.js y manifest comprobados; se restauran los bundles anteriores eliminados por la limpieza de Vite. Sin cambios en sincronizadores históricos, CampaignInvestmentClosureService ni constructor económico. Ninguna migración, llamada real, despliegue o activación realizados. Revisión documental delegada terminada y diff revisado por el principal. Suite completa y validador contra commit final pendientes todavía; resultados se añaden a continuación al terminar.

### Revisión incremental posterior a 29ab39f — evidencia de auditoría obligatoria

Diff revisado completo: CampaignCurrentStatusService::decorate añade join del último run y exige status completed +referencias no nulas/coincidentes. Se evita que dos null tras retención, o un mismo ID fallido, acrediten frescura de un estado reciente. Regresión nueva cubre ambos casos. Informe/matriz/validación actualizados; no cambia metadata económica, CSV ni número de consultas por lote.

Resultados comunicados por el agente principal: PHP final76/76,696 aserciones (25 estados+51 dashboard); JS19/19; build final correcto DlRi4wRD.js60,68kB y manifest con destinos existentes. Validador pasó sobre29ab39f,34rutas; repetir al final. Primer intento de suite general interrumpido por max_execution_time120 local; reiniciada con subscriber PHPUnitPrepared aislado que restablece límite0 antes de cada test, sin cambios app/ini. Suite general en curso, sin éxito anticipado. Pint se repetirá tras este ajuste. No se ejecutaron sincronizaciones/migraciones reales.

Última revisión B2: diff cellHtml+test real confirma title numérico con mismo texto agrupado visible, conservando razones de costes/estado, escape y datos originales. JS20/20 correctas; Pint --test/PHP-l finales correctos comunicados por el principal. Rebuild posterior en curso: DlRi4wRD es hash de iteración previa, el principal registrará el asset final y suite general al cierre. No se anticipa éxito de esta suite.


Asset definitivo: campaigns-dashboard-DisEWXqJ.js (60,73kB), build completo24,86s y manifest verificados, bundles previos conservados. PHP final76/696 y JS20/20; Pint --test y PHP -l del último endurecimiento correctos. La primera suite general abortó al alcanzar120s reactivados por servicios existentes; el runner final restablece max_execution_time=0 al preparar cada test, solo en CLI, sin cambiar código/configuración productiva. Se detuvo el intento intermedio para ejecutar la versión PHP final. Suite completa final en curso; no se anticipa resultado. Lista completa de archivos y comandos en CAMPAIGN_PHASE_B_VALIDATION.md.

### Ajuste final del contrato de proveedor

Diff incremental revisado: Meta sustituye filtering por parámetro efectivo `effective_status` lista JSON6estados sin rango temporal, conforme a AdAccount.get_campaigns del SDK oficial. El test HTTP exige esa forma y la inclusión de ARCHIVED/DELETED. Servicio y decoder Google rechazan atributos requeridos ausentes; null explícito sigue siendo código no verificable y no renueva último válido. Ausencia invalida cuenta completa y preserva filas anteriores. Sin cambios de economía, identidades o filtros.

Build definitivo comunicado: campaigns-dashboard-DisEWXqJ.js60,73kB junto a manifest; JS20/20. Fuente oficial contrastada por el agente principal: https://raw.githubusercontent.com/facebook/facebook-python-business-sdk/main/facebook_business/adobjects/adaccount.py (AdAccount.get_campaigns). No se realiza consulta a cuentas reales.

### Cierre final Fase B — resultado y limitación general

PHP focal final:76 pruebas/699 aserciones correctas; batería existente campañas/operaciones167/2279 correcta (con solapamiento, no sumar como únicos); JS20/20; documentación35pass+1skipWindows; build, sintaxis, Pint final y diff--check correctos. Bundle vigente DisEWXqJ con manifest y archivos comprobados. Revisión documental delegada finalizada y revisada por el principal.

Suite PHP general no completada: fatal120s en primer intento; repetición CLI con subscriber terminó código1 sin salida concluyente; repetición paralela4workers registra WorkerCrashedException en DashboardMetricPercentStyleTest por Maximumexecutiontime120seconds en Container.php1541. No se modifica código de otros informes ni se declara éxito global. Repetir suite completa en CI con límites/recursos apropiados antes de integrar. Evidencia, comandos y lista completa de archivos en CAMPAIGN_PHASE_B_VALIDATION.md; su cierre prevalece sobre cifras intermedias anteriores.

Sin migración productiva, sincronización real, activación, push, merge ni despliegue. Una tabla operativa aditiva; auditoría reutiliza report_sync_runs. Tarea cada6h a minuto37 Madrid, deshabilitada por defecto; activación explícita posterior separada. Rollback restaura release completo conservando tabla y auditoría; jamás toca históricos. Integridad de KPIs/CSV/cierres/atribuciones demostrada con fixtures, no con producción. QA de cuentas reales, cobertura/permisos, capacidad/MariaDB y suite completa pendientes.

Verificación posterior al commit ff9e005: validador documental PASS35rutas contra e314c8d usando cuerpo PR estructurado; repetición JS20/20; manifest apunta DisEWXqJ y todos sus archivos existen; diff--check correcto y árbol limpio. Commits:2f3791e dependenciaA,29ab39f implementaciónB,ff9e005 endurecimiento/evidencia. No se declara completada la validación general.


## Integración limpia de Fase B tras PR #85 — revisión documental

Worktree aislado y rama feat/campaign-current-status-ready desde origin/main 89282a32b79060fca671adee4bc49741c954308f. Se trasladan con cherry-pick -x solo29ab39f→b8f0a20, ff9e005→5ff5a43,59e822b→2fdc3a7; no se repite2f3791e ni Fase A. El principal contrasta grafo y conserva ramas originales. El agente report_docs_maintainer revisa diff completo, incluida prueba opt-in nueva y corrección DATETIME UTC. Matriz general de main/PR85 preservada, 23 campos/seis informes/fichas pendientes, con impacto focal B sin certificar auditoría integral.

Documentos actualizados: informe-campanas, matriz-trazabilidad-kpi, operaciones-produccion, propuesta, validaciónB, DECISIONS y HANDOFF. Único ajuste de persistencia adicional: cuatro fechas DATETIME civil UTC (observación, verificación, creación y actualización) para evitar conversión de sesión MariaDB; tabla independiente, unicidad textual y auditoría existente, sin migraciones/tablas históricas modificadas. No hay consultas productivas ni sincronizaciones reales. Permisos/escape/error genérico conservados. Lectura local por lotes fuera de caché económica, sin N+1 ni red HTTP. Tarea cada6h Madrid deshabilitada; activación futura expresa.

Resultados comunicados al comenzar cierre documental: DashboardMetricPercentStyleTest pasa aislado1/6 y paralelo2workers1/6; fallo previo fue límite120s de worker, no aserción. Suite general serial aún en curso, sin declarar éxito. MariaDB11.4.13 aislada: migraciones completas correctas e integración inicial4/20; repetición con EXPLAIN y focales MariaDB pendientes. JS20/20, build20,38s correcto con bundleDisEWXqJ idéntico; conserva CSScompartido/manifest y bundles anteriores. Pint aplicado. Principal completará evidencia final, validador documental con SHA final y diffcheck. Historial anterior conserva limitaciones previas; prevalecerá cierre de integración actual.

Despliegue/rollback documentados en operaciones-produccion: migración nueva antes del código web bajo autorización futura, tarea off, publicación atómica código/assets/manifest; rollback de release conserva tabla/auditoría. Pendientes: suite completa final, pruebas documentales, repetición MariaDB y QA/cobertura/capacidad con cuentas reales autorizadas. No merge, despliegue ni activación.

Actualización de experimento MariaDB: 117 pruebas focales; estados 25/160 y operaciones 41/664 correctos, Dashboard con 20 errores SQL (sin fallos de aserción): ISO8601+offset en DATETIME legacy y longitud de IDs sintéticos >18. Fixture B acortada a sf-current-status; restantes pendientes de comparación con main 89282a3 en base aislada distinta. No afirmar suite MariaDB completa correcta ni calificar errores como previos hasta verificar baseline. Suite general SQLite sigue en curso.

Cierre del agente documental: revisión delegada real, sin fallback. Ejecutado python -B -m unittest discover -s tests/documentation -p test_*.py: 37 pruebas en 57,455 s, OK con una omitida por privilegio symlink Windows. Comprobación de enlaces locales de los siete docs modificados correcta; matriz de origin/main conservada literalmente completa como prefijo, sin perder fichas, contrato ni evidencia A. git diff --check correcto. No se realiza commit/push por el agente; principal completa resultados en curso y validador integral con SHA final.

### Cierre incremental de persistencia y pruebas B sobre MariaDB

Las cuatro fechas de la tabla nueva (observación, verificación, creación, actualización) son DATETIME UTC; created_at/updated_at mediante datetimes() de Laravel comprobado. Final MariaDB Integration 4 pruebas/22 aserciones correcto (índice/EXPLAIN, strings, unicidad, UTC entre sesiones, dos upserts concurrentes y reversibilidad sin cambios de esquemas históricos). Focales B MariaDB 67/844 correctos: estados 25/160, operaciones 41/664 y regresión económica B 1/20. Integration no forma parte de phpunit.xml: requiere archivo explícito, flag opt-in y guardas de base local nueva. No son pruebas de datos o proveedores productivos.

Diff contra B original 59e822b en app/resources/config/routes vacío, contrastado por el agente documental. Ajustes adicionales limitados a tipos temporales de migración nueva, fixture B acortada y nuevo test Integration. PHP -l 15 archivos correcto; Pint final pendiente de repetición tras última aserción. Diagnóstico del timeout porcentual contrastado con manual PHP set_time_limit: 0 ilimitado, contador reiniciado y Windows mide tiempo real; no hubo fallo de aserción del test aislado/paralelo. Suite general y baseline MariaDB aún en curso: no se certifica éxito global ni se extrapola el diagnóstico a otros errores.

### Comparación MariaDB con main confirmada

El principal ejecutó Dashboard en main 89282a3 mediante worktree de control y base MariaDB nueva independiente: 50 pruebas/326 aserciones, 31 correctas y 19 errores, sin fallos de aserción. Comparación programática normalizando solo esquema confirma los mismos 19 nombres, SQLSTATE y columnas del experimento B: 8 errores 22007 por fechas ISO8601+offset en interest_sync_cutoff_at y 11 errores 22001 por IDs sintéticos interest_id/salesforce_id >18 caracteres. La fixture adicional B se corrigió y sus focales 67/844 pasan. Las cuatro pruebas Integration pasan con 22 aserciones.

La evidencia externa phaseb-mariadb-baseline-comparison.json está sanitizada, sin SQL, datos ni secretos. No se presenta Dashboard completo MariaDB como correcto: los 19 casos de main necesitan revisión separada de compatibilidad/fixtures; no se cambian para silenciar resultados ni se extrapola a producción. Suite general SQLite sigue en curso; resultado final a cargo del principal.

### Primer intento general completo de integración

El runner serial terminó 1458 pruebas/13447 aserciones en 1269,583 s: 0 errores y 2 fallos de rendimiento. StockRecommendationCandidatePaginationTest::test_calcula_un_volumen_equivalente_a_produccion_sin_agotar_el_tiempo_de_peticion midió 33,468168 s (límite <20); CallsEndpointDoesNotTimeoutTest::test_summary_responde_con_volumen_razonable, 5,683645 s (límite <5). DashboardMetricPercentStyleTest pasó. Tests y servicios afectados Stock/Calls son idénticos a main. Se registró concurrencia con otras validaciones; no se declara causa demostrada. Principal repite clases aisladas y suite sin carga pesada; no se alteran umbrales, pruebas ni lógica de otros informes. No afirmar suite general verde mientras no termine la repetición. Instancia MariaDB temporal detenida ordenadamente tras completar pruebas; no producción.

Repetición aislada de las dos clases de rendimiento tras detener MariaDB: StockRecommendationCandidatePaginationTest y CallsEndpointDoesNotTimeoutTest correctas, 3 pruebas/16 aserciones en 16,258 s, sin cambiar umbrales. Segunda suite general serial completa en curso, sin otras validaciones pesadas concurrentes; éxito global todavía no acreditado.

## Cierre definitivo de suite general de integración Fase B

Segunda suite completa serial SQLite (Unit y Feature) finalizada correctamente: **1458 pruebas/13447 aserciones, 0 errores, 0 fallos y 0 omitidas**, exit 0, 494,710877 s (8 min 14,71 s). Evidencia externa JUnit phaseb-final-full-suite.xml. Se ejecutó sin MariaDB, builds ni tests concurrentes, sin modificar umbrales ni eliminar pruebas. Primer intento completo con dos fallos de rendimiento queda registrado como historia, no como resultado final. Duración total JUnit de casos finales: Stock 14,812110 s/3 aserciones, Calls 2,699829 s/3 y porcentual 1,521623 s/6; no confundir con medición interna usada por el umbral.

Persisten como límite separado los 19 errores Dashboard/MariaDB reproducidos también en main; no se declara toda la suite MariaDB verde. Focales B MariaDB 67/844 e Integration 4/22 correctos; Integration no incluida en phpunit.xml. JS 20/20 y build correcto, bundle/manifest preservados. Principal completa Pint/sintaxis/validador documental tras commit y revisa diff final. Tarea off, sin activación ni despliegue, sin histórico alterado.


### Cierre estático de integración Fase B

Pint --test y PHP -l: 15 archivos correctos. Pruebas documentales finales: 37, con 36 correctas y una omitida por symlink Windows. git diff --check correcto. Configuración sin variable de activación: enabled=false, manual_allowed=false y scheduler_filters_pass=false; cron 37 */6 * * *, Europe/Madrid. Suite general final: 1458 pruebas/13447 aserciones, cero errores, fallos u omisiones, 494,710877 s. Validador integral se ejecuta sobre el SHA del commit de integración. No se ha activado la tarea ni publicado o desplegado código.

Validador integral ejecutado contra e26dcb2 (base 89282a3), con descripción realista incluida en CAMPAIGN_PHASE_B_VALIDATION.md: PASS, 33 rutas cambiadas. Se conserva la descripción con Docs-Impact, Docs-Matrix-Impact y excepciones operacionales justificadas. Rama local preparada para revisión; sin push ni PR publicados.

## 2026-10-23 — Protección de identidad del estado actual (base 46f283f)

- Alcance: Campañas / Detalle. Durante mergeRows se registran cuentas canónicas de las contribuciones publicitarias por la clave económica existente. Múltiples cuentas, incluida desconocida junto con conocida, marcan identidad ambigua. La atribución Salesforce sin cuenta no crea una cuenta publicitaria adicional. No se cambia rowKey ni la conciliación.
- Contrato: decorate omite lookup de la fila ambigua; current_status conserva formato aditivo y añade identity_ambiguous:true/reason:ambiguous_account_identity, sin cuenta, códigos ni fechas operativas; tooltip Estado no disponible explica la ambigüedad. Una cuenta inequívoca conserva estado y frescura. ExportRows retira metadata y CSV permanece igual. Payload v6 evita reutilización de caché sin marca.
- Archivos funcionales revisados: CampaignDashboardDatasetService.php, CampaignCurrentStatusService.php, campaign-presentation.js; tests CampaignDashboardTest.php, CampaignCurrentStatusTest.php y campaign-presentation.test.mjs; bundle/manifest. Documentación actualizada: informe-campanas.md, matriz-trazabilidad-kpi.md, CAMPAIGN_CURRENT_STATUS_PROPOSAL.md, CAMPAIGN_PHASE_B_VALIDATION.md y este HANDOFF.
- Base de datos: sin nuevas tablas, migraciones ni escrituras históricas. Seguridad: no se exponen cuentas adicionales ni credenciales; tooltip constante y escape existente. Rendimiento: registro lineal durante agregación y omisión de lookup ambiguo, sin consultas N+1/red. Sin cambios de arquitectura global ni decisión irreversible que requieran PROJECT_CONTEXT o DECISIONS.
- Evidencia comunicada: PHP focal79/735 y JS21/21 correctos; build repetido10,12s correcto, bundle campaigns-dashboard-Bo45id63.js; primer intento UTF8 corregido. Regresión dos cuentas con mismo ID/nombre normalizado comprueba inversión350, KPIs/CSV/métricas estables y estado neutral; filtro de cuenta mantiene230/Pausada. Suite general nueva en curso; no sustituirla por el resultado anterior. Principal añadirá cierre/commit/validador.
- Revisión documental delegada: contraste de diff funcional/tests y guía; solo docs modificadas por el agente documental. No se certifica auditoría integral de KPIs ni datos productivos. Se conserva historia de la limitación anterior, señalando que esta proyección ya se neutraliza.
- Manual/pending: publicar release con bundle/manifest del mismo build y caché v6; no requiere nueva migración ni activación. No merge/deploy/sync real. Limitaciones MariaDB previas siguen registradas, no resueltas por este ajuste. Validar documentación sobre SHA final tras commit.

Verificacion documental del ajuste: 37 tests del validador en 46,565 s, 36 correctos y uno omitido por symlink Windows; 33 enlaces locales de los cinco documentos revisados existen, git diff --check correcto. Principal confirma Pint y PHP -l de cuatro PHP, node --check de dos modulos y manifest/bundle correctos. El validador integral debe repetirse tras commit final con SHA completo; no valida los cambios aun sin commit.


### Validación general de la protección de identidad — intentos registrados

Primer intento completo: 1461 pruebas/13483 aserciones, 0 errores, 1 fallo, 0 omitidas, 637,456082 s. Único fallo: StockRecommendationCandidatePaginationTest::test_calcula_un_volumen_equivalente_a_produccion_sin_agotar_el_tiempo_de_peticion, cálculo 23,0175765 s frente al umbral <20. Repetición aislada de la clase: 2 pruebas/13 aserciones, 0 errores y 1 fallo, 33,478901 s; mismo caso, cálculo 25,3288557 s. No se modifica Stock ni el test, no se eliminan pruebas ni se relajan umbrales. La segunda ejecución completa está en curso y sus resultados se registrarán al terminar. Estos fallos no acreditan una regresión económica ni se presentan como éxito global.

Comandos: PHP CLI con extensiones existentes y runner serial de pruebas, --compact --filter='CampaignCurrentStatusTest|CampaignDashboardTest' (79/735); suite general sin --filter, --log-junit para cada ejecución; Stock aislado con --filter=StockRecommendationCandidatePaginationTest; node --test tests/js/campaign-presentation.test.mjs (21/21); npm run build (repetición correcta), Pint --test y PHP -l en los cuatro PHP modificados, node --check de ambos módulos, git diff --check. Solo bases sintéticas de pruebas, sin proveedores reales. El runner CLI evita límites de tiempo heredados en Windows; no cambia archivos ni configuración de aplicación.


### Resultado definitivo de esta corrección

Segunda suite general completa serial: **1461 pruebas, 13483 aserciones, 0 errores, 0 fallos, 0 omitidas**, exit 0, 380,208754 s. JUnit externo identity-final-full-suite.xml. Incluye campañas, atribuciones, cierres y el caso Stock antes fallido, sin modificar umbrales ni eliminar pruebas. Los intentos anteriores quedan registrados como variabilidad local observada; no se afirma una causa demostrada. Código PHP y pruebas congelados durante ambas ejecuciones. Focales 79/735 y JS21/21 correctos; Pint, PHP -l, node --check y diffcheck correctos. Revisión documental delegada finalizada y revisada: 36 correctas/1 omitida, 33 enlaces existentes. No se ejecutaron nuevas pruebas MariaDB ni operaciones productivas; ninguna migración nueva.

Diff de esta tarea contra 46f283f: dos servicios PHP, helper de presentación, tres archivos de pruebas, cinco documentos, bundle Bo45id63 y manifest (13 archivos). Solo cambia metadato/tooltip; rowKey, sumas, fórmulas, filtros y CSV económico se conservan. Despliegue futuro: publicar código y assets/manifest juntos; payload v6 omite cachés v5 sin marca automáticamente. Sin migraciones adicionales ni activación. Rollback: restaurar release 46f283f con su bundle/manifest; conserva todos los datos, pero vuelve a la limitación de identidad anterior y requiere revisión antes de activar sincronización. No hubo push, merge, despliegue ni sincronización real.

Validador integral ejecutado correctamente contra el commit de la corrección: PASS para las 13 rutas de esta tarea (base 46f283f) y para las 34 rutas del alcance completo B (base 89282a3), con sus contratos Docs-Impact/Docs-Matrix-Impact. Diff final revisado y sin cambios fuera del alcance; árbol limpio al entregar. Mensaje de commit: fix(campaigns): neutralize current status for ambiguous account identity.

## Iteración visual y diagnóstico operacional de Campañas (2026-10-26)

- Base: `e015b6b43fac0a881de62cb7440929fa3ed4ee34`, rama nueva `fix/campaign-dashboard-visual-sync-diagnostic` sobre Fase B avanzada; no se toca `main`, el checkout productivo ni los otros worktrees. Informe afectado: Campañas, filtros, comparativa, tarjetas KPI y panel administrativo de diagnóstico.
- Causa: las ayudas hacían crecer el bloque de filtros; la comparativa quedaba bajo los KPIs y fabricaba una tarjeta cero para un proveedor ausente; «Conciliación por origen» ocupaba espacio pese a que se pidió retirarla solo de pantalla; el botón de auditoría crecía verticalmente en cada tarjeta. El rótulo «Última sync Google Ads» empleaba `MAX(campaign_platform_daily_metrics.synced_at)`, fecha de fila de métricas que no acredita la última ejecución correcta. Los formateadores agrupados ya existían en la base, pero faltaban regresiones para los ejemplos observados en varios renderizadores.
- Solución: filtros compactos sin textos auxiliares visibles, comparativa justo bajo filtros con acentos Meta/Google y sin tarjetas inventadas, eliminación del bloque visual de conciliación, «Auditar KPI» en la cabecera superior derecha, pruebas ampliadas de formato `es-ES`. El panel muestra ejecución correcta y último intento desde una sola lectura de `operational_task_states`/`operational_task_runs`, separando el último `synced_at` de métricas; marca la ejecución antigua tras 36 h y muestra ausencia veraz. Fecha UTC convertida a Europe/Madrid. Cada apertura solicita evidencia nueva sin caché HTTP; solo se deduplican peticiones simultáneas. `source_reconciliation`, importes, KPIs, atribuciones, filtros, CSV y `current_status` conservan contrato y semántica.
- Archivos de código y pruebas de esta tarea: `app/Http/Controllers/Reports/Campaigns/CampaignDashboardController.php` (retira prop de vista ya sin uso), `app/Services/Campaigns/CampaignDashboardDatasetService.php`, `resources/views/reports/campaigns/index.blade.php`, `resources/js/reports/campaigns-dashboard.js`, `resources/css/reports/leads-dashboard.css`, `tests/Feature/CampaignDashboardTest.php`, `tests/Feature/ReportAccessManagementTest.php`, `tests/js/campaign-presentation.test.mjs`; `public/build/manifest.json` y bundles generados. Documentos: `docs/informe-campanas.md`, `docs/operaciones-produccion.md` y este HANDOFF. La matriz de 23 campos queda sin edición: no cambia fuente, universo, fecha pivote, filtro, fórmula, deduplicación, redondeo ni auditoría de ningún KPI; el campo nuevo es diagnóstico operacional, no indicador económico. La auditoría integral de la matriz sigue pendiente.
- Base de datos: sin migraciones, escrituras ni cambios de tablas. Seguridad: diagnóstico condicionado al permiso administrativo ya existente; escape HTML mantenido; no se exponen credenciales ni cuentas adicionales, no hay acceso remoto durante HTTP ni sincronizaciones ejecutadas. Rendimiento: una consulta local por resumen administrativo, fuera de la caché económica, sin N+1. Se conserva el cálculo `source_reconciliation` del JSON por compatibilidad, por lo que retirarlo de pantalla no reduce esa carga backend.
- Pruebas: PHP focal `CampaignDashboardTest`, `CampaignCurrentStatusTest` y `ReportAccessManagementTest`: 89/89, 819 aserciones; JavaScript 25/25; `npm run build` correcto, manifest de 27 entradas y sin archivos referenciados ausentes; Pint focal correcto. Suite completa inicial: 1462 pruebas, dos fallos: una aserción de acceso obsoleta corregida y verificada en focal; `OperationalTasksTest::test_cadences_never_executed_stale_and_madrid_dst` reproducido también aislado sobre la base sin cambios. Reejecución de la suite excluyendo únicamente ese caso preexistente: 1461/1461, sin fallos ni omisiones. La suite sin exclusiones no se declara superada. Pruebas del validador documental: 37 ejecutadas, 36 correctas y una omitida; diff documental sin errores de espacios. No se hicieron pruebas contra proveedores ni datos productivos.
- Acciones manuales futuras: revisión visual en escritorio y móvil con permisos reales; verificar en el monitor operativo el último éxito/último intento y el último dato de métricas de Google antes de diagnosticar un desfase productivo. Publicar código y assets Vite/manifest del mismo release solo tras autorización; no requiere migración nueva ni activar tareas. Rollback de código con bundle/manifest previos; no tocar históricos ni cierres. Riesgo pendiente: comandos ejecutados fuera de `operations` pueden no tener run acreditado; la ausencia de ejecución en el panel no prueba ausencia de llamada al proveedor. No se ha verificado la situación real de Google en producción.
- Revisión documental delegada al agente `report_docs_maintainer` sobre diff completo; actualización focal de Campañas, operación y HANDOFF, sin cambios cosméticos de matriz ni otros informes. El validador documental integral requiere SHA final y descripción de PR tras commit; no declarar su resultado antes de ejecutarlo.

## PR #86: fixture de cadencia DST y contrato documental (2026-10-26)

- El job CI `121507012800` (PHP 8.4.27, Ubuntu) falló en `OperationalTasksTest.php:240`: `stale` era `false` en vez de `true`. La migración de `RefreshDatabase` fijaba `monitoring_started_at` al reloj real (26/10/2026); después el test viajaba al 25/10/2026, antes del inicio de supervisión, de modo que ninguna ejecución era exigible. El mismo caso falla aislado en `main` 89282a3 y en el head anterior del PR; no se identificó defecto en `OperationalTaskHealthService` ni en las cadencias.
- La corrección solo modifica `tests/Feature/OperationalTasksTest.php`: fija en SQLite de pruebas una activación sintética anterior al día simulado y añade regresiones para las dos ocurrencias de las 02:20 en `Europe/Madrid`, tarea nunca ejecutada pendiente y después vencida, y tarea de estado actual deshabilitada. El catálogo, scheduler, reservas y bloqueos permanecen intactos.
- El job documental `121507012366` falló porque la descripción de PR estaba vacía. El diff acumulado desde `main` incluye Fase B, matriz/documentación y la iteración visual. La descripción debe declarar `Docs-Impact: updated`, `Docs-Matrix-Impact: updated` y las cuatro rutas operacionales ajenas al mapa en listas JSON de `Docs-Outside-Paths`/`Docs-Outside-Evidence`. No se altera la matriz en este commit correctivo.
- Base de datos: sin migraciones ni escrituras fuera de SQLite de pruebas. Seguridad: no cambia autorización, credenciales ni ejecución de tareas; no se ejecutan proveedores reales. Rendimiento: sin cambio de producción ni consultas añadidas. No cambia ningún informe, KPI, atribución, CSV, cierre o asset; por tanto, esta corrección no exige actualizar documentos funcionales de informes ni `PROJECT_CONTEXT.md`.
- Pruebas locales: reproducción aislada del fallo en `main`; test DST corregido 1/1; suite operacional 43/43, 678 aserciones; suite PHP completa sin exclusiones 1464/1464, sin fallos ni omisiones; pruebas documentales 36 correctas y una omitida por entorno. Pint focal, sintaxis PHP y `git diff --check` correctos. El validador integral pasó para las 41 rutas del head previo con el cuerpo exacto propuesto; debe repetirse con el SHA del commit correctivo antes de actualizar el PR.
- Acción manual: publicar un push normal del commit correctivo y actualizar la descripción de PR #86; observar ambas comprobaciones GitHub Actions. No hacer merge, despliegue ni activar la sincronización de estados. Riesgo conocido: la ejecución local usa PHP 8.4.21 en Windows frente a PHP 8.4.27 en Ubuntu CI; el lockfile de Composer es el mismo y la verificación definitiva en esa versión corresponde al rerun de CI.

## Fase C Campañas — catálogo publicitario y diagnóstico pendiente (2026-10-26)

- Rama `feat/campaign-phase-c-final`, base `f714dad79f653869b8e06e3b4b7ab45403cdffaa`. Informe y secciones: Campañas / Detalle, comparativa por plataforma, rankings, filtros, CSV de campañas, snapshots nuevos, columna Estado actual y tarjetas KPI. El diff funcional se contrastó antes de documentar. Archivos documentales modificados: `docs/informe-campanas.md`, `docs/matriz-trazabilidad-kpi.md`, `docs/operaciones-produccion.md`, `docs/ai/CAMPAIGN_SALESFORCE_CLEANUP_PROPOSAL.md` y este HANDOFF.
- Archivos de aplicación, pruebas y assets modificados: `app/Services/Campaigns/CampaignDashboardDatasetService.php`, `app/Http/Controllers/Reports/Campaigns/CampaignDashboardController.php`, `app/Console/Commands/RefreshCampaignsReportCommand.php`, `resources/views/reports/campaigns/index.blade.php`, `resources/js/reports/campaigns-dashboard.js`, `resources/css/reports/leads-dashboard.css`, `tests/Feature/CampaignDashboardTest.php`, `tests/Feature/CampaignCommandsTest.php`, `tests/js/campaign-presentation.test.mjs`, `public/build/manifest.json` y los bundles Vite de campañas y estilos de leads referenciados por él.
- Decisión: `CampaignDashboardDatasetService::campaignEntityRows()` restringe entidades expuestas a Meta/Google y los snapshots nuevos aplican esa misma elegibilidad. `campaign_universes.salesforce_only` permanece como lista vacía por compatibilidad; rankings y CSV de entidades cambian deliberadamente su universo. Los KPI agregados, atribuciones de Interest, auditorías y `source_reconciliation` conservan Salesforce-only. Opciones de campaña proceden de métricas de Meta/Google. Se versiona la caché de payload/opciones (`v7`/`v3`). El endpoint de clasificación solo acepta plataformas publicitarias. El filtro visible se llama Estado, con valores y semántica históricos intactos; se quita el subtítulo interno de comparativa y se reduce el botón de auditoría con línea de 22 px.
- Persistencia: no se crea ni modifica esquema. No existe tabla física de catálogo. `CampaignAttributionBuilderService::salesforceOnlyCampaign()` sigue guardando identidad comercial Salesforce en `campaign_attributions` y `campaign_lead_attributions`; impedirlo alteraría resultados económicos. Los snapshots previos y posibles clasificaciones Salesforce anteriores no se tocan. La propuesta de limpieza es solo inventario/dry-run de lectura; no hay borrado seguro identificado ni comando apply autorizado.
- Estado operativo: `campaign_current_statuses` sigue siendo la única fuente local; `CAMPAIGN_CURRENT_STATUS_ENABLED=false` por defecto. No se consultaron tabla, runs, cuentas ni credenciales productivas ni se ejecutaron APIs. «Estado no disponible» no prueba un fallo de proveedor: el runbook exige confirmar tabla, configuración efectiva, runs, IDs, frescura de 24 h, códigos, errores parciales y ambigüedad antes de atribuir causa. Primera sincronización y activación periódica requieren autorizaciones separadas.
- Seguridad: clasificación restringida sin ampliar permisos, sin secretos ni datos personales en documentación, sin eliminación de relaciones comerciales. Rendimiento: filtro de filas en memoria, opciones mediante consulta distinta agregada de métricas, sin N+1 ni llamadas remotas HTTP; versionado dirigido de caché, sin vaciar el sistema. Riesgos: rankings y CSV de entidades cambian por el universo solicitado, y snapshots antiguos podrían contener identidades Salesforce; no afirmar limpieza física ni estado remoto verificado. La revisión visual de áreas clicables en escritorio/móvil y la verificación productiva de estado quedan pendientes.
- Pruebas funcionales comunicadas por el agente principal al estabilizar código: focal 102/102, suite PHP completa 1465/1465, JavaScript 25/25 y build Vite correcto. Pruebas documentales: 37 ejecutadas, 36 correctas y una omitida por entorno; `git diff --check` correcto. La validación integral del PR requiere el SHA del commit final y el cuerpo `Docs-Impact: updated` / `Docs-Matrix-Impact: updated`, por lo que el agente principal debe ejecutarla después de integrar estos documentos. No hay migración ni variable de entorno nueva. Acción manual futura: desplegar código/manifest/assets del mismo build bajo procedimiento aprobado; rollback por release anterior completo, sin tocar datos históricos. Mensaje de commit sugerido: `docs(campaigns): clarify advertising entities and Salesforce attribution in phase C`.

## 2026-10-28 — Disponibilidad controlada de Interests

- Base `2e326b5f8df6cfc4fec7073f709a523c85f98668`. El servicio del dashboard convierte la ausencia o cambio del contexto F2/F5 exigido en `InterestDatasetUnavailable`, con JSON 503 sanitizado y sin caché. El frontend muestra indisponibilidad. Se añaden pruebas de F2 fallido para summary, tablas y auditoría JSON y de F5 no alineado para summary. Véase [contrato del informe](../reglas-negocio-leads.md#disponibilidad-del-dashboard).
- Archivos funcionales: `app/Services/Reports/Leads/SalesforceInterestDashboardDatasetService.php`, `app/Services/Reports/Leads/InterestDatasetUnavailable.php`, `resources/js/reports/leads-dashboard.js`, `tests/Feature/SalesforceInterestDashboardDatasetTest.php`, `tests/js/leads-unavailable.test.mjs`. Documentación: `docs/reglas-negocio-leads.md`, `docs/operaciones-produccion.md`, `docs/ai/HANDOFF.md`. El [procedimiento de investigación](../operaciones-produccion.md#investigación-pendiente-del-incidente-interests-f2-5729) no presupone base certificada ni capacidad de reconstrucción implementada.
- Decisión: rechazar la lectura sin contexto válido; no se selecciona un run anterior porque la tabla viva puede contener escrituras parciales. No cambia fórmula, universo, fuente ni trazabilidad de KPI; matriz sin cambios. No hay migraciones, configuración ni cambios de datos. Se mantienen permisos y se evita incluir identificadores en el error; no se modifican consultas ni sincronización.
- Pruebas focales PHP: 18 casos y 112 aserciones, con advertencias por ausencia de .env y caché Pest en vendor de solo lectura; prueba frontend `tests/js/leads-unavailable.test.mjs` superada, según ejecución del agente principal. Verificación documental integral pendiente del commit y descripción de PR. La garantía ante fallo durante streaming CSV, la arquitectura de generaciones, F2/F5 atómicos, recuperación #5729 y medición de carga siguen pendientes. El backup citado por el usuario no es restaurable; no se ha verificado otro. No ejecutar sincronizaciones, restauraciones ni alterar estados históricos como parte de este cambio.
- Verificaciones adicionales: Pint pasó en los tres PHP modificados; 38 pruebas documentales, con una omisión; build Vite correcto en directorio externo de pruebas, sin actualizar los assets versionados. Si este componente se despliega, debe construirse y publicarse el conjunto coherente de manifest y assets. No se ejecutó prueba representativa MySQL ni suite PHP completa. El mecanismo de generaciones no está implementado y este cambio no está listo para satisfacer el encargo completo.

## 2026-10-28 — F2: atomicidad por bloque, continuación de PR #92

- Diff adicional sobre `5385dec3555fa806d354ba2f2a697b9679b5a572`: `SalesforceInterestChunkPersister` encapsula cada bloque en una transacción; `SalesforceInterestSyncService` elimina la repetición diagnóstica de filas tras un fallo general y conserva el error sanitizado de bloque. La prueba focal verifica rollback dentro del bloque y ausencia de escrituras diagnósticas. La documentación funcional y este handoff recogen el alcance; la nota de respaldo en operaciones se conserva del trabajo concurrente.
- No existen generaciones, cuarentena individual, publicación atómica F2/F5 ni aislamiento de consumidores. Los bloques anteriores pueden seguir persistidos tras el fallo; el 503 existente no hace disponible una versión certificada previa. No se certifica el estado de la tabla actual. La matriz KPI no cambia: no se modifica fórmula, campo API, universo, filtros, identidad, cálculo ni exportación; cambia la persistencia ante fallos.
- El operador comunicó una copia posterior a #5729 de 105 tablas y 437 MB comprimidos, con gzip y checksum correctos; la restauración no se ha probado. No acredita el estado anterior ni permite certificar la tabla. El backup anterior mencionado era irrecuperable. Scheduler comunicado detenido en la última comprobación: verificar su estado real en despliegue.
- Según ejecución del agente principal, pruebas F2 SQLite en Docker: 16 casos, 88 aserciones, sin fallos, con advertencias por `.env` y caché. No se ejecutaron sincronizaciones reales ni se consultaron datos productivos. No se añaden migraciones ni configuración. Seguridad: no se amplían permisos y se mantiene sanitización del error de bloque; desaparece la auditoría diagnóstica individual para fallos generales.
- Tras sustituir el trigger de la fixture, el caso de rollback pasó en SQLite y MariaDB 11.8 aislados (una prueba y tres aserciones en cada motor, con advertencias de entorno). La primera versión de la fixture falló en MariaDB porque crear el trigger dentro de la transacción de prueba provocó un commit implícito de DDL; se sustituyó por una excepción sintética tras la actualización. No equivale a una prueba exhaustiva de fallos, concurrencia ni carga de la aplicación.
- Medición preliminar sintética aislada comunicada por el agente principal en MariaDB 11.8: tabla reducida y payload aproximado de 512 bytes; 270.000 inserciones en 7,74 s, copia en 7,24 s y cambios por lotes en 15,47 s; dos generaciones ocuparon 370.081.792 bytes de datos y 63.733.760 de índices, memoria observada 403 MiB y lectura `count` de 337 ms. Los materiales reproducibles están en `tests/performance/`; no hubo prueba formal de simultaneidad. No representa esquema, volumen ni carga productivos y no demuestra viabilidad horaria.
- Pendientes para producción: arquitectura de generaciones y bootstrap con fuente verificable, aislamiento de todos los consumidores, conflictos auditables, F2/F5 alineados, pruebas MySQL de integración completas y concurrencia, exportaciones, carga representativa y plan verificable de despliegue/rollback. No desplegar ni reactivar scheduler por este cambio. El agente principal debe revisar el diff y ejecutar el validador con HEAD y descripción definitivos.

- Revisión de consumidores compartidos: docs/informe-reservas-ventas.md, docs/informe-llamadas.md y docs/informe-campanas.md documentan la dependencia de la tabla viva F2 y el límite de integridad tras fallo; el 503 específico de Interests no se aplica automáticamente a esos informes. No se alteran sus fórmulas, filtros, atribuciones ni exportaciones. La protección de estos consumidores mediante generaciones sigue pendiente.

## 2026-10-28 — PR #92: núcleo F2/F5 por generaciones, revisión documental

- Base contrastada `edf2d97b6e5624936ed5cfd12fa790889fea3df2` y diff de trabajo, incluidos nuevos Store, Reader, CLI, migración y pruebas. Se delegó la revisión documental; no se modificó código desde el agente documental. Las entradas anteriores que dicen «no existen generaciones» describen la fase previa.
- Implementación: versiones inmutables, pertenencias copiadas por bloques, cuarentena individual cifrada, base certificada, F5 ligado exactamente al F2 candidato, puntero/watermark transaccionales y lectores fijados. Los detalles están en [arquitectura y operación](../salesforce-interest-generations.md). Cinco tablas nuevas; no se modifica ni certifica el estado legacy automáticamente.
- Documentos modificados en esta revisión: `docs/salesforce-interest-generations.md`, `docs/reglas-negocio-leads.md`, `docs/informe-reservas-ventas.md`, `docs/informe-llamadas.md`, `docs/informe-campanas.md`, `docs/informe-comisiones.md`, `docs/informe-stock.md`, `docs/ai/SEO_ANALYTICS.md`, `docs/Documentacion_general_informes_y_contraste_salesforce.md`, `docs/matriz-trazabilidad-kpi.md`, `docs/decisiones-negocio-pendientes.md`, `docs/operaciones-produccion.md`, `docs/ai/PROJECT_CONTEXT.md`, `docs/ai/DECISIONS.md` y este handoff. La matriz registra cambio de fuente/versionado; no inventa fichas KPI completas.
- Seguridad: evidencia cifrada, errores sanitizados, CLI sin endpoint público, permisos existentes conservados. No se consultaron Salesforce ni bases de datos desde la revisión documental. El backup posterior al incidente conserva la limitación de restauración no probada; no constituye fuente histórica. No hay resolución automática de conflictos ni borrado de evidencia.
- Pruebas comunicadas por el agente principal durante la revisión: cuatro suites focales SQLite 71/71 y 361 aserciones; núcleo de 22 pruebas superado en MariaDB, revalidación MariaDB ampliada en curso; JS 2/2; carrera MariaDB de dos procesos con un ganador. No se declara suite global verde: fixtures y regresiones heredadas requieren cierre. Los resultados finales deben incorporarse por el agente principal antes del commit.
- Rendimiento: ensayo sintético de 270.000 deltas con payload de 2 KB, versiones y pertenencias; lectura concurrente p95 superior a 11 s. No acredita frecuencia horaria ni SLO; faltan dimensiones/distribución reales e impacto completo de F5. Métricas y comandos reproducibles en `tests/performance/README.md`, mantenido por el agente principal.
- Pendientes: regresión integral de consumidores, contratos de cargas compuestas fuera de Interests, cobertura inicial verificable de borrados/relaciones, rendimiento representativo y autorización operacional. La evidencia inicial consiste en comprobaciones humanas más digest, no certificación automática de origen. La cuarentena bloquea toda fila de conflicto, sin flujo implantado de resolución. No apto para producción ni encargo completo acreditado.
- Acciones futuras: revisión de PR, ensayo de migración/rollback, validación independiente de primera candidata, despliegue aprobado y verificación de scheduler. No desplegar, ejecutar extracción real, restaurar backup o reactivar tareas desde esta revisión. Validador documental definitivo requiere HEAD que incluya estos cambios y cuerpo final de PR con `Docs-Impact: updated` y `Docs-Matrix-Impact: updated`.
- Comprobación documental de esta revisión: `git diff --check -- docs` sin errores; `validate_matrix` sobre árbol real devuelve cero errores. La suite documental inicial ejecutó 38 pruebas (seis fallos, una omitida): los seis fallos corresponden a la fixture que todavía no incorpora el destino nuevo `docs/salesforce-interest-generations.md`. Se comunicó al agente principal para actualizar fixture y repetir; no se modificaron tests desde el agente documental. Validador de PR final pendiente de HEAD/cuerpo definitivos.
- Actualización del agente principal: MariaDB final focal 38 pruebas correctas/148 aserciones; SQLite focal 71 correctas/361 aserciones. El padre amplió el mapeo explícito `InterestGeneration` y su test e incorporó el runbook a la fixture documental. Se actualiza la guía para ese contrato de control; el agente documental no modificó scripts ni tests. La suite global y el validador final quedan a cargo del agente principal.
- Revalidación documental tras corregir la fixture por el agente principal: 39 pruebas ejecutadas, correctas con una omisión; `git diff --check -- docs` sin errores. El validador por SHA no se ejecutó para el diff todavía sin commit: pendiente del HEAD y cuerpo de PR definitivos, sin sustituirlo por el chequeo de una revisión anterior.

## 2026-10-28 — PR #92: revisión posterior del núcleo y regresiones

- Referencias revisadas: `edcb357` (núcleo), `f84e97e` y `9c4dc2c` (adaptación de fixtures), más diff pendiente. `CampaignPublicationReadiness` mantiene `blocked` ante ausencia de base/evidencia; `InterestGenerationReader` traduce ausencia de runs F2/F5 a `InterestDatasetUnavailable`, sin adoptar legacy. Se conserva la fijación frente a intentos nuevos fallidos o en curso.
- Las pruebas de consumidores y dependencias ahora materializan explícitamente generaciones sintéticas, renuevan el scope al representar un nuevo job y separan una publicación de un mero run. Estos helpers son exclusivos de tests. No autorizan copiar ni certificar datos vivos y no prueban por sí solos integridad global de materializaciones dependientes.
- Infraestructura: mapa explícito de Store/Reader para los cuatro consumidores Interest; proveedor/cliente Salesforce/retención para los seis informes; precheck mensual para Interests/Reservas y SEO para Interests/Campañas. La CI crea `.env` vacío en su checkout efímero con configuración sintética del job para evitar avisos; no importa secretos ni configuración del usuario.
- Documentación de esta revisión: `docs/ai/HANDOFF.md`, `docs/guia-mantenimiento-documental.md`, `docs/reglas-negocio-leads.md`, `docs/informe-campanas.md`, `docs/salesforce-interest-generations.md`. Matriz sin nueva fórmula o fuente: ya registra el cambio de versionado; estos ajustes precisan disponibilidad y fixtures. No hay migración adicional ni configuración productiva en este ajuste.
- Evidencia comunicada por el agente principal: build Vite correcto, 40 pruebas documentales con una omitida, validador de 69 rutas correcto y CI documental verde. La suite funcional pasó por ejecuciones con 289, 100 y 31 fallos; la ejecución completa actual en Linux efímero sigue pendiente de resultado. No se declara verde ni se extrapola el éxito documental al funcional. El padre añadirá el resultado exacto final y SHA.
- Permanecen los bloqueos: p95 concurrente superior a 11 segundos sin SLO representativo acreditado, tokens de carga multipetición fuera de Interests sin garantía completa y materializaciones dependientes no certificadas conjuntamente. No apto para producción; no despliegue, sincronización real, restauración ni reactivación de scheduler en esta tarea.
- Comprobación propia posterior: validador documental con base `2e326b5f8df6cfc4fec7073f709a523c85f98668`, SHA completo resuelto de `9c4dc2c` y cuerpo local de PR: PASS, 79 rutas. `git diff --check -- docs` correcto. El diff posterior todavía sin commit requiere repetir el validador con el nuevo SHA definitivo.

## 2026-10-28 — PR #92: protección de apropiación concurrente

- Revisión documental sobre `f3c3a473ffc0c897e7c2a9311d71ec55bfb403c2`, comparada con el alcance acumulado desde `edf2d97`. La asociación F2/candidata entra en el `try`; solo tras éxito de `bindRun` un error puede marcar esa candidata fallida. Un segundo extractor rechazado falla su propio run sin cambiar propietario ni estado del candidato existente y sin consulta remota. Prueba nueva en `InterestGenerationTest`.
- Archivos documentales de este ajuste: `docs/salesforce-interest-generations.md` y este handoff. No cambian KPIs, fuente, filtros, esquema, configuración ni permisos por esta corrección de apropiación. La matriz ya registra el contrato de generaciones del diff acumulado; no se añaden fichas o fórmulas nuevas.
- Resultado local comunicado por el agente principal: 1.523 pruebas correctas y nueve fallidas en la suite completa; seis por ZIP no disponible, una por `vite.config` ausente en la copia efímera y dos fixtures corregidas posteriormente. Es el resultado observado, no una suite verde ni una revalidación de las correcciones. Nueva CI pendiente y ejecución MariaDB de 39 pruebas en curso; el padre registrará resultados definitivos.
- Continúan los límites de carga representativa, p95 concurrente superior a 11 s, consumidores multipetición fuera de Interests y certificación conjunta de materializaciones. No apto para producción; sin despliegue, acceso productivo, cambios de scheduler o recuperación de datos ejecutada.

## 2026-10-28 — PR #92: verificación de la implementación por generaciones

- Núcleo implementado: versiones inmutables, membresías por candidata, conflictos cifrados, alineación F2/F5 y publicación breve mediante puntero bloqueado con comparación de base. Una migración agrega cinco tablas; no importa ni certifica legacy. No hay nuevas dependencias runtime.
- MariaDB 11.8 local aislada: `pest tests/Feature/InterestGenerationTest.php tests/Feature/SalesforceInterestSyncServiceTest.php --compact`, **39 passed, 152 assertions**. La advertencia final corresponde únicamente a la caché de Pest en vendor montado de solo lectura.
- SQLite local: repetición de núcleo, Llamadas, reconciliación inversa y diseño, **50 passed, 269 assertions**. Suite completa previa: 1.523 passed y nueve fallos; seis por extensión ZIP ausente, uno por archivo no copiado y dos regresiones de fixtures posteriormente corregidas. CI comprueba el entorno completo; no se confunden estos resultados.
- Frontend: `node --test tests/js/leads-unavailable.test.mjs`, **2 passed**; build Vite local correcto (12,21 s). Documentación: `python -m unittest discover -s tests/documentation`, 40 pruebas, **39 correctas y una omitida** por capacidad de symlinks de Windows. Validador documental sobre 239aed3: PASS, 87 rutas. Pint y `git diff --check` correctos en cambios revisados.
- Rendimiento: ensayo sintético MariaDB de 270.000 modificaciones y carrera de publicación con dos procesos. Un ganador y un rechazo. Métricas, límites y comandos reproducibles en `tests/performance/README.md`; p95 concurrente >11 s, frecuencia horaria no acreditada.
- Bloqueos esenciales: carga representativa con tamaño/distribución reales y F5, EXPLAIN/SLO/binlog/retención; coherencia entre múltiples peticiones fuera de Interests y linaje conjunto de materializaciones dependientes. La suite funcional no sustituye esas garantías. La implementación sigue en borrador y no se declara apta para producción ni íntegramente finalizada.
- Operación pendiente: revisión de PR, ensayo de migración y restauración en entorno autorizado separado, confirmar scheduler, inicialización vacía y reconciliación independiente antes de primera certificación. El backup posterior a #5729 no prueba estado histórico; no se ha accedido a él. Despliegue y rollback detallados en `docs/salesforce-interest-generations.md`. Ningún comando productivo ejecutado.
- Seguridad: sin endpoints de publicación; evidencia cifrada y mensajes sanitizados, permisos existentes conservados, sin resolución automática de asociaciones ni limpieza de generaciones. El rollback de esquema rechaza generaciones existentes.
- Revisión documental delegada a `report_docs_maintainer` y contrastada por el agente principal. Mensaje de commit del núcleo: `feat: isolate Salesforce Interests F2/F5 generations`.

### Archivos de esta iteración (desde edf2d97)
- `.github/workflows/ci.yml`
- `app/Console/Commands/DebugCampaignAttributionCommand.php`
- `app/Console/Commands/ManageInterestGenerationCommand.php`
- `app/Console/Commands/PruneTransversalDataCommand.php`
- `app/Console/Commands/RefreshMonthlyCommercialReportCommand.php`
- `app/Console/Commands/ReprocessCallsClassificationCommand.php`
- `app/Console/Commands/SalesforceSyncInterestActivitiesCommand.php`
- `app/Console/Commands/SalesforceSyncInterestsCommand.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/Campaigns/CampaignAttributionBuilderService.php`
- `app/Services/Campaigns/CampaignDashboardDatasetService.php`
- `app/Services/Campaigns/CampaignPublicationReadiness.php`
- `app/Services/Reports/Calls/SalesforceCallSyncService.php`
- `app/Services/Reports/Leads/SalesforceInterestDashboardDatasetService.php`
- `app/Services/Reports/ReservationsSales/CommercialPerformanceAuditService.php`
- `app/Services/Reports/ReservationsSales/CommercialPerformanceDatasetService.php`
- `app/Services/Reports/ReservationsSales/OpportunityInterestAttributionService.php`
- `app/Services/Salesforce/InterestGenerationReader.php`
- `app/Services/Salesforce/InterestGenerationStore.php`
- `app/Services/Salesforce/SalesforceClient.php`
- `app/Services/Salesforce/SalesforceInterestActivitySyncService.php`
- `app/Services/Salesforce/SalesforceInterestChunkPersister.php`
- `app/Services/Salesforce/SalesforceInterestLeadDependencySyncService.php`
- `app/Services/Salesforce/SalesforceInterestOpportunityDependencySyncService.php`
- `app/Services/Salesforce/SalesforceInterestOpportunityReconciliationService.php`
- `app/Services/Salesforce/SalesforceInterestReconciliationService.php`
- `app/Services/Salesforce/SalesforceInterestReportingPipelineService.php`
- `app/Services/Salesforce/SalesforceInterestSyncService.php`
- `app/Services/Salesforce/SalesforceOpportunityInterestReconciliationService.php`
- `app/Services/SeoAnalytics/SalesforceOrganicInterestProjectionService.php`
- `app/Services/SeoAnalytics/SeoIntegrationReadinessService.php`
- `app/Services/SeoAnalytics/SeoSourceStatusDatasetService.php`
- `database/migrations/2026_10_28_120000_create_salesforce_interest_generations.php`
- `docs/Documentacion_general_informes_y_contraste_salesforce.md`
- `docs/ai/DECISIONS.md`
- `docs/ai/HANDOFF.md`
- `docs/ai/PROJECT_CONTEXT.md`
- `docs/ai/SEO_ANALYTICS.md`
- `docs/decisiones-negocio-pendientes.md`
- `docs/guia-mantenimiento-documental.md`
- `docs/informe-campanas.md`
- `docs/informe-comisiones.md`
- `docs/informe-llamadas.md`
- `docs/informe-reservas-ventas.md`
- `docs/informe-stock.md`
- `docs/matriz-trazabilidad-kpi.md`
- `docs/operaciones-produccion.md`
- `docs/reglas-negocio-leads.md`
- `docs/salesforce-interest-generations.md`
- `resources/js/reports/leads-dashboard.js`
- `scripts/check_documentation_integrity.py`
- `tests/Concerns/ProvidesRot4CampaignContext.php`
- `tests/Feature/CallsReprocessClassificationCommandTest.php`
- `tests/Feature/CampaignAttributionFieldMigrationTest.php`
- `tests/Feature/CampaignCommandsTest.php`
- `tests/Feature/CampaignDashboardTest.php`
- `tests/Feature/CampaignPublicationReadinessTest.php`
- `tests/Feature/Concerns/MirrorsLeadFixturesToInterestReporting.php`
- `tests/Feature/ExecutiveDailyDatasetTest.php`
- `tests/Feature/ExecutiveSummaryPageTest.php`
- `tests/Feature/InterestGenerationTest.php`
- `tests/Feature/MonthlyCommercialInterestTimezoneTest.php`
- `tests/Feature/MonthlyCommercialReportBuilderDataTest.php`
- `tests/Feature/ReservationsSalesCohortAndDuplicateQualityTest.php`
- `tests/Feature/ReservationsSalesCommercialPerformanceTest.php`
- `tests/Feature/ReservationsSalesInterestAttributionTest.php`
- `tests/Feature/SalesforceCallSyncServiceTest.php`
- `tests/Feature/SalesforceInterestActivitySyncTest.php`
- `tests/Feature/SalesforceInterestDashboardDatasetTest.php`
- `tests/Feature/SalesforceInterestLeadDependencySyncTest.php`
- `tests/Feature/SalesforceInterestOpportunityDependencySyncTest.php`
- `tests/Feature/SalesforceInterestOpportunityReconciliationTest.php`
- `tests/Feature/SalesforceInterestReconciliationTest.php`
- `tests/Feature/SalesforceInterestSyncServiceTest.php`
- `tests/Feature/SalesforceOpportunityInterestReconciliationTest.php`
- `tests/Feature/SeoSalesforceOrganicSyncTest.php`
- `tests/Feature/SeoSyncCommandsTest.php`
- `tests/Feature/TransversalRetentionCommandTest.php`
- `tests/Support/InterestGenerationFixture.php`
- `tests/documentation/test_check_documentation_integrity.py`
- `tests/js/leads-unavailable.test.mjs`
- `tests/performance/README.md`
- `tests/performance/interest-generation-publication-race.php`
- `tests/performance/interest-generations.php`

### CI confirmada

- SHA de código 239aed3e343538e8edac8db97aad74de1ab75858: CI #210 (40687478965) y Documentation integrity #26 (40687479070) completadas con success. Incluye 1.533 pruebas PHP correctas (13.989 aserciones), Composer validate/audit, Pint sobre 63 archivos, build frontend y whitespace. El commit documental posterior registra esta evidencia sin cambiar código.
## 2026-10-28 — endurecimiento de certificación inicial

- `InterestGenerationStore::certify` compara la evidencia inicial con el manifiesto calculado de la candidata (filas, borrados y SHA-256) y exige el `run_id` y corte F5 exactos. Los indicadores booleanos ya no bastan.
- Se actualizaron el comando operativo, fixtures de rendimiento y pruebas de sincronización. La prueba de regresión rechaza un JSON con checks favorables pero sin manifiesto/F5 verificables.
- Commit: `3e4e2e7ddf0ed527fa6b8f538952c47f8b0ac9a1`. CI #213 y documentación #31 están en curso; documentación #30 ya pasó.
- Siguen pendientes para producción: EXPLAIN y ensayo de rendimiento con distribución real, SLO, F5 completo, y contrato de lineage para materializaciones fuera de Interests. No se ejecutó producción.
## 2026-10-28 — evidencia independiente de primera generación

- `InterestGenerationStore::manifest` ahora expone `identifiers_sha256`, separado del hash interno de la candidata.
- La certificación inicial exige evidencia externa identificable con huella de identidades, filas, borrados y huellas de relaciones/cobertura. Rechaza `candidate_manifest` y `legacy_table`; los checks booleanos no son suficientes.
- Se actualizaron fixtures sintéticas, benchmark y procedimiento operativo. Commit de código: `1b37f266845c6ff8de771e4755c6c119074d108c1`.
- El lineage de materializaciones dependientes fuera de Interests sigue siendo una barrera explícita para producción; no se certifica por inferencia.
- Se añadió `tests/performance/interest-generation-explain.sql` con planes MariaDB reproducibles para lectura paginada, ID y origen. La captura sobre volumen/distribución real sigue pendiente y es requisito antes de producción.
- Se añadió lineage explícito `interest_generation_id` a `seo_salesforce_organic_interest_daily_metrics`; la proyección SEO lo fija junto con run y cutoff. Filas históricas NULL requieren reconstrucción y no certifican una generación.
- EXPLAIN MariaDB aislado ejecutado: lectura paginada usa PRIMARY de versiones y `salesforce_interest_members_version_id_foreign` con `Using index`; muestras por ID/origen resultaron `Impossible WHERE` por no existir esos valores. No se añade índice especulativo; se requiere repetir con distribución real.
- Corrección de CI de esta iteración: la migración SEO usa los namespaces Laravel completos (`Illuminate\\Database\\Migrations\\Migration`, `Blueprint`, `Schema`). El validador también exigió `Docs-Outside-*` para el único modelo funcional sin mapa automático; el cuerpo de la PR ya lo declara con JSON válido.
- Corrección puntual posterior: `manifest()` captura `$identityHash` en el callback `chunkById()`, manteniendo el hash incremental determinista de ID, contenido y borrado. No cambia el contrato de certificación ni el esquema.
- Optimización puntual: `InterestGenerationStore::rows()` parte ahora de memberships y usa `sf_im_version_idx` (`generation_id, version_id`), conservando el join a versiones inmutables. El plan aislado resultante es `Using where; Using index` + `eq_ref`; la base no tenía filas para medir latencias comparables.
- Corrección de rendimiento: MySQL usa `STRAIGHT_JOIN` desde memberships hacia versiones para impedir que el optimizador recorra todas las versiones; drivers no-MySQL mantienen el builder portable. CI #223 fallaba solo porque la prueba de Llamadas buscaba el texto del join antiguo; ahora cuenta la tabla de memberships sin depender de la sintaxis.
- Hotfix limpio sobre `main` para paginar `manifest()` por `member.version_id`; la regresión crea dos versiones huérfanas para verificar gaps reales entre memberships y cruza dos chunks sin cambiar hashes ni contrato.
* Dependencias: actualizado `symfony/mime` a v8.1.10 para corregir CVE-2026-45070; Composer requirió únicamente los polyfills intl-idn, intl-normalizer y mbstring indicados en el lock. `composer audit --locked --no-dev` pasa.
* Evidencia inicial: añadida CLI de solo lectura `external-evidence` para extraer por páginas desde Salesforce hashes de Interests y relaciones Task/Event al corte de la generación, sin certificar ni publicar.
Preparación de recuperación inicial Interests: se exponen los mapeos existentes F2/F5 y el hash de versiones sin cambiar sus algoritmos. La implementación posterior consume esas primitivas; no hay migraciones ni cambios de configuración. No se han consultado datos productivos.
Recuperación inicial: `beginInitialRecovery` valida la fuente y copia memberships por bloques sin duplicar versiones. `recover-initial` añade reconciliación F2 remota, cobertura de borrados, F5 nuevo y certificación específica sin publicación automática. Sigue prohibido utilizarlo operativamente hasta completar las pruebas locales y la revisión de la evidencia.
La consulta F2 de recuperación comparte la selección de campos de la sincronización y elimina el filtro histórico. La acción de recuperación y su certificación están implementadas, pero no se han ejecutado contra Salesforce ni producción.
# Recuperación inicial actual de Interests (pendiente de validación remota)

- Se añadió `recover-initial`, una operación CLI sin publicación que exige una
  fuente inicial explícita, autorización de lectura y motivo operativo.
- La recuperación copia memberships de la fuente sin tocarla, reconcilia F2
  actual por páginas con el mapping y hash productivos, y persiste solo
  diferencias. La cobertura de hard-deletes se valida contra `getDeleted`.
- F5 se reconstruye en un run nuevo contra la candidata. La certificación usa
  el contrato restringido `initial_current_recovery`; el puntero de publicación
  sigue sin cambiar hasta una llamada explícita a `publish`.
- No se ejecutó contra Salesforce ni producción. Antes de uso operativo se
  requiere revisión de la evidencia y ejecutar la suite completa en un entorno
  con dependencias instaladas.

## Publicación de recuperación inicial — delta sobre c014296

- `recover-initial` emite la evidencia completa en JSON. `publish-initial`
  comprueba que la evidencia revisada coincide con la certificada para esa
  candidata, vuelve a verificar manifiesto y alineación y conserva la aprobación
  explícita y comprobación del puntero. La evidencia operativa debe protegerse.
- Se añadieron pruebas de evidencia coincidente, alterada y ajena, aprobación y
  puntero cambiado en `tests/Feature/InterestGenerationTest.php`. Resultado de
  PHPUnit pendiente: este worktree no tiene `vendor/` completo y la instalación
  local quedó bloqueada extrayendo una dependencia. Sintaxis PHP, Pint, `git
  diff --check` y las 40 pruebas documentales (una omitida) sí pasaron. No hay
  migraciones, configuración nueva ni cambios de datos productivos en la
  revisión documental.
- Archivos del delta: `app/Console/Commands/ManageInterestGenerationCommand.php`,
  `app/Services/Salesforce/InterestGenerationStore.php`,
  `tests/Feature/InterestGenerationTest.php`,
  `docs/salesforce-interest-generations.md` y `docs/ai/HANDOFF.md`.
  Mantener pendiente la validación con datos representativos y Salesforce; no se
  garantiza fotografía histórica. El despliegue y la publicación son acciones
  operativas separadas.

## Watermark garantizado de recuperación inicial — hotfix sobre c57433d

- `recover-initial` hace un preflight read-only de `getDeleted` antes de crear
  la candidata. El watermark efectivo es la menor frontera entre el corte
  solicitado (`now - 2 min`) y `latestDateCovered`, normalizada al minuto; no
  se exige que Salesforce cubra la hora local.
- La cobertura debe empezar como máximo en el cutoff fuente y avanzar más allá
  de él. La aplicación vuelve a comprobar borrados hasta el watermark efectivo;
  una cobertura que retrocede falla la candidata sin publicar ni modificar la
  fuente. La evidencia incluye corte solicitado y efectivo; este último queda
  limitado por la cobertura de borrados y no certifica por sí solo toda la
  replicación ni una fotografía histórica de F2/F5.
- Se añadieron regresiones de frontera retrasada, cobertura histórica ausente y
  regresión entre preflight y aplicación. Pendiente PHPUnit completo en CI por
  ausencia de `vendor/` completo en este worktree; sintaxis, Pint, diff y
  documentación deben repetirse antes de publicar el hotfix.

## 2026-10-30 — Comisiones: readiness, Tasaciones y Responsable Contact Center

- Alcance: se corrige la readiness de fuentes para el mes provisional, la SOQL de
  `Tasacion__c` y se incorpora desde `2026-09` el bloque independiente Responsable
  Contact Center. No se ejecutaron sincronizaciones ni se consultó Salesforce o producción.
- Reglas vigentes: el mes actual combina únicamente runs `completed` contiguos o
  solapados desde el día 1, conserva su último `period_end_at` cubierto y mide
  la cola hasta el instante actual con la frescura configurada; no exige un
  `period_end_at` futuro ni igual a `now()`. Un hueco real sigue bloqueando y
  meses cerrados mantienen cobertura completa verificable. Tasaciones usa
  `Oportunidad__c`/`Oportunidad__r` y los campos
  `Negociaci_n_*` confirmados; el fallback no reintroduce los campos retirados.
- Responsable Contact Center: no forma parte de `summary_rows`, no depende de
  citas, llamadas, captador ni Tasaciones, y usa las entregas compartidas de
  empresa (CV firmado, fecha de firma mensual, no Cerrada Perdida y Venta/Cambio
  o Facilitea). Compara el mismo mes del año anterior, bloquea con referencia
  incompleta o cero y conserva cohortes, fórmula e importe en snapshot. El XLSX
  definitivo lee el snapshot y genera una hoja separada.
- Documentación modificada: `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/operaciones-produccion.md` y este handoff. `PROJECT_CONTEXT.md` y
  `DECISIONS.md` no cambian: no hay nueva arquitectura, tabla, dependencia ni
  decisión transversal irreversible.
- Base revisada: `db2d9f2948887d18dc604afaa9543799826938da`. Validación
  documental pendiente de repetir sobre el SHA final y con el cuerpo de PR que
  declare `Docs-Impact: updated` y `Docs-Matrix-Impact: updated`. El resultado
  de las pruebas funcionales y de Pint lo debe registrar el agente principal.
- Verificaciones de esta sesión: `git diff --check` correcto y diff revisado.
  No se pudo ejecutar Pest/Pint ni el lint PHP: no hay un ejecutable `php` ni
  `vendor/` utilizable en el entorno local. Tampoco se ejecutó el validador ni
  sus tests porque `python`/`py` resuelven a aliases no ejecutables de Windows.
  Deben repetirse antes de publicar con un runtime PHP/Python del proyecto; no
  se declara CI verde ni validación funcional completa.

### Correctivo CI posterior

- La exportación XLSX consulta el snapshot de Contact Center solo si
  `availableScopes($month)` incluye dicho scope. Los meses históricos anteriores
  a julio de 2026 conservan el dashboard vivo y no intentan crear ni leer un
  cierre inexistente. Se añadió una regresión de XLSX para septiembre definitivo
  que comprueba agentes y Responsable en hojas separadas y que el importe 505
  procede del snapshot. La aserción de snapshot económico compara valor y no la
  representación JSON `int`/`float`.

## 2026-10-30 — Configuración fundacional de objetivo global de entregas

- `settings.company_delivery_target` queda disponible por mes en Configuración
  de Comisiones para Administrador. Acepta únicamente un entero positivo o
  `null`; no tiene valor por defecto ni derivación automática.
- No participa todavía en fórmulas, KPIs, readiness, cierres, snapshots,
  exportación XLSX ni en el bloque Responsable Contact Center. No se documenta
  como objetivo económico vigente ni se actualiza la matriz de trazabilidad.
- Sin cambios de esquema, migraciones, dependencias, permisos de informe ni
  configuración de entorno. Las pruebas del cambio validan persistencia,
  limpieza a nulo y rechazo de enteros no positivos/decimales. `git diff
  --check` pasó. No se pudieron ejecutar Pint ni PHPUnit porque el entorno no
  dispone de un ejecutable `php`; CI debe ejecutar la suite objetivo.

## 2026-10-30 — Materialización de `User.CreatedDate`

- La sincronización mensual de Users selecciona `CreatedDate` y lo persiste como
  `salesforce_users.created_date` nullable mediante una migración aditiva. El
  modelo lo expone como fecha/hora; la prueba cubre SOQL y normalización UTC.
- No hay cambio de KPI, fórmula, universo, UI, cierres, snapshots, XLSX ni
  incorporación de CALL COMUNIDAD. El campo es base de trazabilidad futura y no
  debe interpretarse como criterio de elegibilidad hasta que exista una regla
  aprobada y documentada.
- Documentación focal actualizada: las dos SOQL publicadas de `User` incluyen el
  campo. La matriz de trazabilidad no cambia por no existir todavía un KPI o
  contrato económico nuevo. `git diff --check` pasó; Pint, PHPUnit y
  Documentation Integrity no se pudieron ejecutar localmente porque el entorno
  no dispone de ejecutables `php` ni `python` utilizables.

## 2026-10-30 — Roster persistente de Contact Center

- Administración de Comisiones puede mantener el roster por Salesforce User ID,
  nombre visible y rango inclusivo de vigencia. El bootstrap inserta siete IDs
  con vigencia desde `2026-09-01`; un ID no puede tener tramos solapados.
- La tabla no tiene FK física a `salesforce_users` deliberadamente: permite
  preparar el roster antes del primer sync. El sync mensual refresca esos IDs en
  un batch aparte, sin ampliar la query principal de perfiles de Users.
- No es una regla económica ni incluye CALL COMUNIDAD como perfil: no cambia
  fórmulas, KPI, universos, UI del informe, cierres, snapshots, XLSX o la
  comisión Responsable Contact Center. La matriz no cambia. El agente principal
  no pudo ejecutar localmente PHPUnit ni Pint por ausencia de `php`; `git diff
  --check` pasó y CI debe ejecutar las validaciones restantes.

## 2026-10-30 — Materialización de captador de cita en Opportunities

- La migración
  `2026_10_30_140000_add_appointment_setter_fields_to_salesforce_opportunity_table.php`
  añade a `salesforce_opportunities` los campos nullable
  `appointment_setter_id` (Salesforce User ID) y `appointment_setter_name`.
  La sincronización existente de Opportunities los proyecta desde
  `Opportunity.Captador_de_cita__c` y `Captador_de_cita__r.Name`; no introduce
  un sincronizador ni una consulta Salesforce nuevos y no modifica
  `raw_payload`.
- Los índices locales `(appointment_setter_id, reservation_date)` y
  `(appointment_setter_id, cv_signed_date)` acompañan esa materialización. No
  crean por sí mismos un criterio de informe ni un contrato económico.
- No cambian fórmulas, KPIs, filtros, universos, roster, presentación, cierres,
  snapshots ni XLSX. Por ello se mantienen sin cambios las fichas de la matriz
  de trazabilidad; las notas de no impacto se incorporaron en Reservas/Ventas,
  Campañas, Comisiones y Stock.
- Pendiente de registrar por el agente principal: ejecución de PHPUnit/Pint y
  del validador documental sobre el SHA y cuerpo final de la PR. Esta nota no
  declara esas validaciones como satisfactorias.

## 2026-11-03 — Cierre productivo del plan Contact Center desde septiembre de 2026

- Alcance: se completa la certificación económica, protección de cierre,
  congelación, exportación XLSX y regresiones del plan `roster_evidence` de
  Contact Center para septiembre de 2026 y meses posteriores. No se cambia la
  matemática de agentes ni de Responsable, el roster, Product2, permisos,
  sincronizadores o esquema; no se ejecutaron sincronizaciones, cierres o
  aprobaciones reales.
- Certificación: una fila de agente no certificable convierte el dashboard en no
  listo; cero citas con cobertura completa continúa siendo un cero certificable.
  Vanesa requiere únicamente Opportunities completas y objetivo mensual
  positivo: ante cobertura incompleta o target ausente, importes dependientes y
  total son `null`, nunca cero parcial. El total del scope también queda no
  presentable si existe un operando económico no certificable.
- Cierre: desde septiembre los componentes son `appointments` y `sales`.
  Preparar captura `contact_center` completo y los settings utilizados por el
  cálculo; aprobar valida exclusivamente el candidato persistido (estructura,
  certificación, nulos y coincidencia del objetivo), sin consultar Salesforce
  ni recalcular. Reabrir no altera V1 y permite V2 con su propio corte/settings.
- Exportación: el XLSX definitivo de septiembre consume solo el snapshot y usa
  hojas detalladas de agentes y Responsable sin referencia anual. Sin definitivo
  requiere cálculo live certificable; de lo contrario responde HTTP 409. Julio
  y agosto conservan dashboard, cierre y XLSX legacy. Commission Auditor sigue
  sin descarga autorizada.
- Operación posterior autorizada: cubrir `[2026-09-01, 2026-10-01)` con los
  comandos existentes de Opportunities, citas y Product2/conciliación; verificar
  los runs `completed` en `report_sync_runs`, configurar target, revisar
  incidencias/agentes/Responsable y preparar/aprobar con rol autorizado. No
  concluye conciliación externa de nómina o pago.
- Documentación focal: `docs/informe-comisiones.md`,
  `docs/Documentacion_general_informes_y_contraste_salesforce.md`,
  `docs/matriz-trazabilidad-kpi.md` y este handoff. `PROJECT_CONTEXT.md` y
  `DECISIONS.md` no cambian: no hay módulo, convención o decisión arquitectónica
  nueva.
- Validación: CI del commit de implementación ejecutó PHPUnit con **1.587
  pruebas correctas y 14.251 aserciones**, Pint sobre 49 archivos, `npm run
  build` y `git diff --check`, todos correctos. `docs-integrity` también fue
  correcto. La verificación local de Pint sobre los PHP modificados y el diff de
  espacios pasó; no se ejecutó PHPUnit localmente porque este worktree aislado
  no contiene `vendor` propio.

## 2026-10-30 — Evidencia manual de citas y entregas de Contact Center

- Corrección de integridad: los modelos de evidencia de cita y Product2 declaran
  explícitamente sus tablas plurales reales. Una regresión persiste ambas vía
  Eloquent; no cambia la sincronización, la limpieza por token, la
  reconciliación ni el contrato económico.

- Corrección posterior: cada ejecución usa un token y solo limpia filas no
  vistas tras una lectura Salesforce completa; errores parciales no eliminan
  evidencia. La reconciliación muestra `DUPLICATE_PRODUCT2_LINK` para todas
  las Opportunities que comparten Product2, antes de fecha/estado.

- La migración
  `2026_10_30_150000_create_commercial_commission_delivery_evidence_tables.php`
  crea tres tablas locales: evidencia de cita desde `Interes__c` por
  `IN_Fecha_Captador_de_Cita__c`, evidencia de entrega desde `Product2` y la
  conciliación de ambas fuentes con Opportunities CV firmadas. Conservan IDs,
  fechas, estado/nombre cuando aplica, payload, última modificación y corte de
  sincronización; la conciliación guarda `MATCH`, `OPPORTUNITY_ONLY`,
  `PRODUCT2_ONLY`, `DATE_MISMATCH` o `STATE_MISMATCH`.
- Los comandos manuales requieren un intervalo explícito `[from, to)` y
  registran el intento en `report_sync_runs`. Product2 se consulta por fecha de
  entrega y por IDs referidos desde Opportunities CV firmadas del período. No
  hay scheduler, escrituras en Salesforce, cambios en `salesforce_vehicles` ni
  generación, recuperación o publicación de Interests.
- La migración `2026_10_30_151000_add_sync_token_to_commercial_commission_evidence_tables.php`
  añade un UUID por ejecución en ambas tablas de evidencia. La purga de filas
  no vistas se realiza sólo después de leer y persistir por completo el
  intervalo; un fallo parcial no limpia. En Product2 se conservan también IDs
  exigidos por Opportunities CV firmadas del período aunque la fecha de entrega
  no esté dentro del intervalo. La conciliación añade
  `DUPLICATE_PRODUCT2_LINK`, con precedencia sobre discrepancias de fecha o
  estado cuando varias Opportunities del período comparten Product2.
- Es evidencia de auditoría de Comisiones: no cambia fórmulas, KPIs, filtros,
  universos, cierres, snapshots, XLSX ni presentación. Se documentó en
  Comisiones; la matriz de trazabilidad no cambia porque no se modifica ningún
  contrato KPI.
- Pendiente de registrar por el agente principal: resultados de PHPUnit, Pint y
  del validador documental sobre el SHA y cuerpo de PR finales. Esta nota no
  declara pruebas locales ni CI satisfactorias.

## PR #98 - Estados visuales del informe de Intereses

- Objetivo: sustituir los errores técnicos por estados accesibles de carga,
  indisponibilidad y reintento.
- Archivos: frontend de Intereses, prueba JavaScript, manifiesto y assets Vite.
- Decisión: conservar HTTP 503 y la certificación obligatoria del backend.
- Base de datos: sin cambios ni migraciones.
- Seguridad: no mostrar datos anteriores, parciales o no certificados.
- Rendimiento: sin polling ni consultas adicionales.
- Pruebas: 11/11 pruebas JavaScript correctas; build Vite y diff check correctos.
- Despliegue: actualizar frontend sin reiniciar la recuperación F2/F5.
- Pendiente: validar visualmente la pantalla en producción.
- Revisión documental realizada directamente, sin subagente documental.

## 2026-11-03 — recuperación progresiva septiembre/octubre: bloqueo de cobertura

- No se implementó ni habilitó una publicación parcial. La revisión de
  `SalesforceInterestFoundationResolver::functionalCreatedAt()` confirma que el
  período funcional deriva de `IN_Fecha_Creacion_Origen__c` o `CreatedDate`;
  `SalesforceClient` solo aporta estado actual de SOQL y `getDeleted`.
- Sin Field Audit Trail/historial de esos campos, CDC retenido desde el cutoff
  o un snapshot independiente verificable, no es posible detectar de forma
  completa los Interests que abandonaron o entraron en septiembre/octubre. La
  observación de que todo el universo tiene `SystemModstamp` reciente impide
  usarlo para acotar un delta y no reconstruye valores anteriores.
- Se documentó el fallo cerrado: `getDeleted` puede justificar hard-deletes,
  pero no transiciones de fecha funcional ni relaciones F5. Mantener informes,
  comparativas y exportaciones de períodos sin esa evidencia indisponibles. No
  hubo acceso a producción ni a Salesforce, migraciones, publicación, scheduler
  o workers.

## 2026-11-03 — diario recuperable por período y vista provisional aislada

- `InterestPeriodRecoveryService` prepara y reanuda una comparación remota
  delimitada por período funcional contra una semilla inicial. Conserva
  checkpoint por `Id`, IDs observados y diferencias por hash; no escribe
  versiones/memberships, no toca la tabla legacy y nunca publica. Al terminar
  declara `reconciled_unverified` y deja explícita la falta de cobertura
  histórica de entradas/salidas y F5.
- La CLI incorpora `period-prepare`, `period-run` y `period-status`. Las dos
  acciones que pueden leer Salesforce exigen `--allow-salesforce-read`; no se
  ejecutaron contra Salesforce ni producción durante el desarrollo.
- Se añadió una pantalla separada y apagada por defecto para administradores:
  `/informes/leads/provisional/september-october-2026`. Solo muestra agregados
  de la semilla configurada para septiembre/octubre, responde sin caché y no
  comparte el lector ni endpoints/exportaciones oficiales. Habilitarla exige
  aprobación operativa y `SALESFORCE_INTEREST_PROVISIONAL_PREVIEW_ENABLED=true`.
- Base de datos: migración `2026_11_03_120000_create_salesforce_interest_recovery_periods.php`; preservar diarios y diferencias durante rollback. Sigue pendiente una fuente histórica verificable para certificación y F5 por período. No se modificaron comisiones, scheduler ni workers.
- Revisión documental: `docs/reglas-negocio-leads.md` y `docs/salesforce-interest-generations.md` distinguen el total provisional, que incluye eliminados, de la comparación del diario, limitada a activos. Un diario `running` solo se reanuda mediante `--resume` cuando su heartbeat tiene al menos quince minutos; no se reanuda automáticamente. El validador mapea `routes/web.php` y `config/salesforce.php` a los seis informes, por lo que debe resolverse y verificarse su alcance conservador en la PR completa.
- Corrección posterior: el diario toma `getDeleted` desde el cutoff de la semilla, cuantifica `deleted_verified`, detecta reactivaciones al volver a observar el ID y conserva las fronteras de cobertura. Un token de lease se rota al reanudar; los workers anteriores rechazan cualquier escritura posterior. Retención insuficiente del log y ausencias no justificadas siguen bloqueando certificación.
- Corrección de CI: `InterestProvisionalPreviewTest` renombra su helper privado
  para no sobrescribir `TestCase::seed()`. Los seis informes documentan que el
  diario y la vista provisional son diagnósticos y no pueden alimentar cálculos
  oficiales sin una fuente Interest certificada. Sin cambios de esquema,
  permisos, datos, scheduler, workers ni accesos a Salesforce/producción.

## 2026-11-03 — hotfix de identificador MySQL de recuperación Interest

- La FK de `source_generation_id` usa ahora el nombre explícito
  `sf_irp_source_fk`, evitando el identificador derivado que excedía el límite
  de 64 caracteres de MySQL. No cambia columnas, relaciones, índices ni
  comportamiento de la recuperación.
- La migración se verificó en una base MariaDB aislada: las tres tablas y sus
  constraints quedaron creados con los nombres esperados. Un estado parcial de
  prueba falla cerrado y se conserva sin limpieza automática. Sigue pendiente
  repetir esta comprobación específica en MySQL 8 aislado antes de despliegue;
  no se accedió a producción ni se tocaron datos o evidencias.

## 2026-11-04 — hotfix de agregación de vista provisional Interest

- La vista administrativa provisional reemplaza la selección heredada
  `version.*` por `COUNT(*)` y conteo de eliminados con aliases internos
  seguros. Mantiene los campos visibles `rows` y `deleted`, los límites
  Europe/Madrid y el comportamiento de cero para períodos vacíos.
- No cambia generación, certificación, publicación, autorización, cabeceras de
  caché ni informes oficiales. El SQL se comprobó bajo `ONLY_FULL_GROUP_BY` en
  MariaDB aislado; la CI debe confirmar la regresión PHP completa antes de
  despliegue. No hubo acceso a producción ni Salesforce.

## 2026-11-04 — disponibilidad parcial de Campañas

- Cuando falta generación certificada de Interests, summary, detalle y rankings
  de Campañas pueden mostrar métricas nativas si el último run por ID que cubre
  el período está completado y finalizado. Un run posterior fallido con esa
  cobertura bloquea la plataforma. Los resultados atribuidos y las dependencias de Interests
  y Opportunities quedan bloqueados; los leads y conversiones nativos de
  plataforma son otra medida. Véanse `docs/informe-campanas.md`,
  `docs/reglas-negocio-leads.md` y `docs/matriz-trazabilidad-kpi.md`.
- Cambios funcionales: `app/Services/Campaigns/CampaignDashboardDatasetService.php`,
  `resources/js/reports/campaigns-dashboard.js` y
  `tests/Feature/CampaignDashboardTest.php` y `tests/js/campaign-presentation.test.mjs`. Sin migraciones ni variables nuevas;
  no se ejecutaron sincronizaciones ni se consultó producción en esta revisión.
- La cobertura de plataforma no certifica Salesforce ni atribución; se mantienen
  permisos y las auditorías dependientes rechazan la ausencia de publicación.
  Según el agente principal: `CampaignDashboardTest` pasó con 66 pruebas y 712
  aserciones; JavaScript `campaign-presentation` pasó 26/26; pruebas documentales
  Python: 41, con una omitida; `check_documentation_integrity` pasó para nueve
  rutas. La suite PHP global sigue en ejecución y su resultado está pendiente.
  Verificar el bundle antes de un despliegue. No se han medido costes de
  consultas ni concurrencia en producción.
- Fases C/D de Interests: la vista provisional sigue limitada a conteos y
  borrados mensuales; las dimensiones adicionales carecen de definición final y
  cobertura acreditadas. Según el estado operativo comunicado, no comprobado
  en esta revisión, el puntero publicado es nulo, la generación 1 está en
  `validating` y no existen diarios por período; falta evidencia histórica
  F2/F5, de borrados y relaciones. Ver
  `docs/salesforce-interest-generations.md` para el alcance y los límites.

## 2026-11-04 — cobertura histórica económica de Campañas

- Alcance: se corrige la recuperación nativa de Meta Ads y Google Ads cuando
  Interests no está certificado. Los meses económicos cerrados completos usan
  exclusivamente el snapshot vigente; los tramos abiertos usan runs de
  plataforma con cobertura completa de días civiles `Europe/Madrid` y límite
  final exclusivo. No se leen ni modifican datos productivos, snapshots,
  cierres, scheduler, workers, Salesforce o la publicación de Interests.
- Implementación: `CampaignDashboardDatasetService` separa evidencia
  `closure_snapshot`, `sync_run` y `mixed` en `availability.platforms.*`.
  Valida snapshots no vacíos y estructurados, mantiene Meta y Google
  independientes, rechaza snapshots inválidos y días parciales de meses
  cerrados, y agrega rangos mixtos sin solapar días ni sustituir importes
  cerrados por métricas vivas. Para legado sin días de proveedor en `stats`,
  solo admite límites de inicio de día coherentes con Madrid o UTC convertido.
- Presentación: la ausencia de certificación de Interests sigue bloqueando sus
  KPI, filtros, auditorías y exportaciones dependientes, pero ya no muestra un
  aviso rojo permanente si hay economía acreditada. El contrato JSON,
  warnings y diagnóstico con permiso se conservan; una plataforma bloqueada
  aparece con aviso visual discreto y los errores de carga mantienen el estilo
  crítico.
- Base de datos/configuración: sin migraciones, cambios de esquema, variables
  de entorno ni tareas manuales. Los assets compilados actualizan solo las
  entradas de Campañas y del CSS compartido de su dashboard.
- Documentación: revisión terminada por `report_docs_maintainer`; se actualizaron
  `docs/informe-campanas.md` y `docs/matriz-trazabilidad-kpi.md`. No cambia
  `PROJECT_CONTEXT.md` ni `DECISIONS.md`: no se introduce arquitectura,
  módulo ni decisión transversal irreversible.
- Pruebas verificadas: `CampaignDashboardTest` 69/69 (741 aserciones),
  `CampaignClosedPeriodSyncTest` 9/9 (46 aserciones),
  `campaign-presentation.test.mjs` 27/27, lint PHP de servicio y test,
  Pint sobre cambios PHP, build Vite y `git diff --check`, todos correctos.
  La suite PHP completa se inició con clave efímera y SQLite en memoria, pero
  excedió la ventana del ejecutor y dejó procesos de Pest que se identificaron
  por línea de comando y se detuvieron; no se registra como superada. El
  validador documental y su suite están pendientes porque `python`/`python3`
  resuelven a alias de Windows sin intérprete utilizable.
- Riesgos pendientes: CI debe ejecutar la suite PHP global y el validador
  documental con Python real antes de desplegar. En producción, confirmar que
  los runs de octubre almacenan `stats.range_start` y
  `stats.range_end_exclusive` o límites de inicio de día válidos; no crear runs
  ficticios para ello. Cuerpo de PR: `Docs-Impact: updated` y
  `Docs-Matrix-Impact: updated`.

## 2026-11-04 — recuperación inicial Salesforce Interests por checkpoints

- Alcance: `recover-initial` deja de recorrer F2 como una única operación. La
  nueva recuperación usa cursor Salesforce ID, lotes configurables de 50 a
  1.000 (500 por defecto), pasadas de reconciliación acotadas, checkpoints y
  lease persistente. Se añaden consulta, reanudación y cancelación operator-only
  (`recover-status`, `recover-resume`, `recover-cancel`). F5 interrumpido se
  reinicia en un run aislado nuevo; no se adjunta ni acredita un run parcial.
- Archivos funcionales: migración
  `2026_11_04_120000_create_salesforce_interest_initial_recoveries.php`,
  `InterestInitialCurrentRecoveryService`, `SalesforceInterestSyncService`,
  `SalesforceInterestActivitySyncService`, comando de generaciones y pruebas
  de `InterestGenerationTest`. La migración añade evidencia local; no toca
  tablas legacy, Salesforce remoto, scheduler, workers, puntero ni publicación.
- Seguridad e integridad: los checkpoints contienen hashes y contadores, no
  payloads, tokens ni IDs Salesforce; un lease vivo impide dos escritores y
  cada checkpoint verifica propietario. Un lote no confirmado se repite de
  forma idempotente; cursor/orden inválidos, cobertura de borrados insuficiente,
  conflictos o verificación no limpia fallan cerrados. La publicación conserva
  su aprobación y evidencia revisada independientes.
- Rendimiento: la extracción F2 evita OFFSET y limita memoria/trasacción por
  lote; F2 local reusa versiones con contenido idéntico. No se ejecutó ningún
  benchmark de volumen representativo ni se modificó InnoDB/MariaDB. La
  recomendación de capacidad, lecturas concurrentes y ajuste de buffer pool
  queda pendiente de una medición aislada autorizada.
- Documentación: `docs/salesforce-interest-generations.md` describe el journal,
  límites, comandos y recuperación; `docs/matriz-trazabilidad-kpi.md` registra
  su linaje como operación sin alterar KPI. `PROJECT_CONTEXT.md` y
  `DECISIONS.md` no cambian: no se modifica el contrato de lectores publicados
  ni se adopta una decisión transversal irreversible.
- Verificación documental ejecutada: revisión de diff y `git diff --check`.
  El validador `scripts/check_documentation_integrity.py` queda pendiente de un
  intérprete Python disponible y de un cuerpo de PR con `Docs-Impact: updated`
  y `Docs-Matrix-Impact: updated`. La suite funcional y migración aislada deben
  completar su resultado antes de despliegue; no se declara apto para producción.

## 2026-11-05 — fencing y progreso persistente de recuperación inicial Interests

- Corrección sobre `f94782c`: el lease se renueva y comprueba antes/después de
  las lecturas F2, mientras se aplican borrados `getDeleted`, durante el merge
  F2 local/remoto y en cada tramo material de F5. Si otro propietario toma una
  recuperación caducada, el worker anterior queda fenced y no puede escribir un
  checkpoint ni registrar un fallo sobre la ejecución nueva.
- Verificación F2: ahora conserva cursor y contadores de merge por `Id` y
  retoma el último rango totalmente comparado; la cola local se recorre por
  clave y con heartbeat. Una discrepancia abre otra pasada de reconciliación
  hasta el máximo; después falla cerrado. No cambia la evidencia exigida, la
  semilla, versiones inmutables, publicación ni el puntero.
- F5: el estado persistido distingue pendiente, materialización, asociación sin
  verificar, fallo, verificación y certificación. La creación de actividades,
  manifiesto y cotejo renuevan el lease; la certificación y el checkpoint final
  se encierran en la transacción fenced. Un F5 interrumpido antes de asociarse
  se reinicia en un run aislado y no acredita sus filas parciales.
- Operación: `recover-status` añade pasada actual/máxima, estado F5, progreso de
  verificación y caducidad calculada del lease. La salida mantiene datos
  operativos agregados y no expone payloads, tokens ni IDs Salesforce. No se
  añade endpoint web ni se habilita scheduler o worker.
- Documentación actualizada: `docs/salesforce-interest-generations.md` y
  `docs/matriz-trazabilidad-kpi.md`; no se modifica `PROJECT_CONTEXT.md` ni
  `DECISIONS.md`, pues no cambia el contrato de lectura publicada ni hay una
  decisión irreversible adicional.
- Pruebas añadidas: `InterestGenerationTest` cubre worker F2 fenced,
  verificación F2 que retoma cursor y F5 fallido que conserva F2 y reinicia un
  run aislado. Verificación ejecutada: revisión del diff y `git diff --check`
  correctos. No se ejecutaron PHP, Python, migraciones aisladas, benchmark,
  Salesforce ni producción. Estas pruebas deben ejecutarse por CI/entorno PHP
  antes de despliegue. Mantener en la PR `Docs-Impact:
  updated` y `Docs-Matrix-Impact: updated`.

## 2026-11-05 — finalización F5 atómica y estado asociado sin certificar

- Corrección sobre `8ff088a`: el estado `completed` del run F5 y su asociación
  `finishF5` con la candidata se confirman en una sola transacción, después de
  comprobar la guardia fenced del lease. Un worker que perdió el lease no puede
  completar el run ni adjuntarlo; la prueba añadida cubre ese rechazo antes de
  la asociación.
- Recuperación: si el proceso cae tras esa asociación pero antes de manifiesto,
  verificación o certificación, el journal conserva/deriva
  `associated_unverified`. La reanudación reutiliza solo el run F5 ya completo
  para verificarlo y certificarlo; no lo publica ni lo trata como evidencia
  suficiente. Una interrupción previa a la asociación conserva F2 y obliga a
  un F5 nuevo, sin reutilizar filas parciales.
- Operación: `recover-status` deriva `associated_unverified` cuando detecta F5
  asociado en una candidata `validating`, incluso si cayó antes de persistir ese
  checkpoint; si la candidata ya es `certified`, devuelve ese estado. Esta
  derivación no acredita verificación, evidencia revisada ni publicación.
- Pruebas añadidas: una guardia sintética rechaza la finalización fenced antes
  de asociar F5; otra simula la caída después de asociarlo y antes del
  checkpoint, comprueba `associated_unverified` en estado y que la reanudación
  termina la certificación sin crear una publicación.
- Documentación: se actualizaron `docs/salesforce-interest-generations.md`,
  `docs/matriz-trazabilidad-kpi.md` y este handoff. Sin migración, cambios de
  KPI, fórmulas, fuente, universo, exportación, endpoint web, scheduler o
  workers. `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian.
- Verificación pendiente: no se ejecutaron PHP, MariaDB, Python, benchmark,
  migraciones aisladas, Salesforce ni producción. Antes de despliegue, CI debe
  ejecutar la prueba de guardia y la suite aplicable. PR: `Docs-Impact: updated`
  y `Docs-Matrix-Impact: updated`.

## PR #107 — alcance documental de recuperación inicial Interest

- Se contrastó el diff desde `origin/main` `54814e22cf8c0375e4f6c812efa02c6ab7cafc7c`:
  la recuperación inicial crea y reanuda una candidata F2/F5 aislada con
  checkpoints y lease, sin publicación automática ni modificación del puntero.
- Se actualizaron `docs/reglas-negocio-leads.md`, `docs/informe-llamadas.md`,
  `docs/informe-campanas.md` y `docs/informe-reservas-ventas.md`, además de la
  matriz y el runbook de generaciones. Los cuatro contratos declaran que una
  candidata no publicada, incluso certificada o con F5 asociado sin verificar,
  no es fuente oficial ni alternativa para sus lectores.
- No cambian fuentes oficiales publicadas, fórmulas, fecha funcional, filtros,
  universos, deduplicación, cierres, auditorías ni exportaciones de Interests,
  Llamadas, Campañas o Reservas/Ventas. La disponibilidad actual conserva sus
  rechazos controlados y no adopta tabla legacy ni datos del candidato.
- Verificación documental: revisión del diff y `git diff --check`; no se
  ejecutaron PHP, Python, MariaDB, benchmark, migraciones aisladas, Salesforce
  ni producción. El validador requiere runtime Python y cuerpo de PR con
  `Docs-Impact: updated` y `Docs-Matrix-Impact: updated`.

## 2026-11-05 — no degradar watermark en recuperación inicial Interest

- Hotfix temporal: antes de crear una candidata, `recover-initial` exige que
  `getDeleted.latestDateCovered` alcance el cutoff solicitado para F2/F5
  (`UTC now - 2 min`, redondeado al minuto). Ya no reduce el watermark al valor
  disponible; si la cobertura no llega, falla cerrada sin extraer F2/F5 ni crear
  candidata. La regresión sintética cubre el caso solicitado 11:00 frente a
  cobertura 19:54 del día anterior.
- Compatibilidad/evidencia: un journal heredado cuyo watermark sea anterior a
  su cutoff solicitado no se reanuda ni certifica. Debe conservarse como
  evidencia y cancelarse/recrearse únicamente bajo procedimiento autorizado;
  no se modifican candidatos históricos, puntero de publicación, scheduler,
  workers ni Salesforce remoto.
- Impacto de informes: no cambian la generación publicada, lectores, fuentes,
  KPI, fecha funcional, filtros, fórmulas, universos, auditorías ni
  exportaciones de los seis informes. La matriz solo registra el endurecimiento
  de cobertura de la operación F2/F5; no certifica una fotografía histórica.
- Documentación: actualizado el runbook y la matriz. No se actualizan los seis
  documentos de informe porque todos ya condicionan su fuente oficial a la
  generación publicada y esta corrección no puede publicar una candidata.
- Verificación pendiente: no se ejecutaron PHP, Python, MariaDB, benchmark,
  migraciones aisladas, Salesforce ni producción. PR: `Docs-Impact: updated` y
  `Docs-Matrix-Impact: updated`.
- Seguimiento de CI: `composer.lock` sube los componentes Symfony afectados a
  `http-foundation` y `http-kernel` `v8.1.11`, `routing` `v8.1.11` y el
  `var-dumper` necesario para la compatibilidad de `http-kernel` a `v8.1.10`.
  El lock se contrastó con Packagist y etiquetas oficiales; no se pudieron
  ejecutar Composer ni PHP localmente por ausencia de runtime. La CI debe
  validar instalación y `composer audit --locked --no-dev`.
- La regresión de cobertura de borrados valida el estado fallido del journal
  reanudable y que la candidata sigue aislada/sin publicar. No se marca la
  candidata como fallida porque ese estado impediría el reintento controlado;
  tampoco se habilita el puntero de publicación.

## 2026-11-05 — corrección de calidad CI de PR #107

- Se aplicó Laravel Pint `v1.29.1` a los dos servicios señalados por la CI:
  `InterestInitialCurrentRecoveryService` y
  `SalesforceInterestActivitySyncService`. El cambio es exclusivamente de
  estilo; no altera los límites del lease, los checkpoints, las transacciones
  fenced, las transiciones F2/F5 ni la publicación de la generación.
- Verificaciones locales: Pint en modo `--test`, `php -l` de ambos servicios y
  `git diff --check`, todos correctos. El intérprete PHP oficial se usó de forma
  temporal solo para ejecutar Pint y no se incorporó al repositorio.
- No hay migraciones, configuración, variables de entorno ni acciones de
  producción asociadas. La suite completa y `composer audit` quedan a cargo de
  la CI, que ya debe reevaluar la revisión con el `composer.lock` corregido.

## 2026-11-05 — hotfix de columnas y scroll del detalle de Campañas

- Base verificada después de `git fetch origin --prune`: `origin/main` en
  `888a52b003c640a20e781b49790f4175806177a3`. El trabajo se realiza aislado en
  la rama `codex/hotfix-campaign-columns-scroll-20261105` y su worktree
  `C:\Users\Usuario\Herd\informes-app-hrmotor-hotfix-campaign-columns-scroll`;
  el working tree original no se modifica.
- Causa: `bindColumns()` persistía `visibleColumns` y aplicaba clases a nodos
  existentes, pero no regeneraba `renderCampaignTables()`. Una columna ausente
  del DOM no podía aparecer y el proxy medía una tabla obsoleta.
- Solución: al cambiar una columna se rerenderiza localmente desde
  `campaignRows`, se conserva abierto el popover, se restauran los `scrollLeft`
  del proxy y de la tabla, y se mantiene el almacenamiento
  `hrmotor_campaign_columns_v7`. El selector deshabilita y etiqueta las
  columnas no aplicables al contexto actual, incluyendo `platformOnlyMode`, sin
  eliminar la preferencia global.
- Presentación: el detalle usa `width: max-content` con `min-width: 100%` dentro
  de la infraestructura existente de scroll; no se crea un segundo sistema de
  desplazamiento.
- Seguridad y alcance: se conserva `escapeHtml()`, no se añaden datos a
  `localStorage`, endpoints, permisos, consultas, fórmulas, atribución,
  Salesforce, Meta Ads, Google Ads ni lógica económica.
- Archivos modificados: `resources/js/reports/campaigns-dashboard.js`,
  `resources/css/reports/leads-dashboard.css`,
  `tests/js/campaign-presentation.test.mjs`, `docs/informe-campanas.md` y este
  handoff. No cambia `PROJECT_CONTEXT.md` ni `DECISIONS.md`: no hay cambio de
  arquitectura ni decisión transversal difícil de revertir.
- Base de datos: no hay migraciones ni operaciones de datos.
- Pruebas focalizadas: `node --check resources/js/reports/campaigns-dashboard.js`
  y `node --test tests/js/campaign-presentation.test.mjs` correctos; la suite
  JS termina con 29/29 pruebas. La regresión comprueba HTML real con `th` y
  celdas tras activar una columna inicialmente ausente, además de la coherencia
  del selector por contexto.
- Documentación: se actualizó únicamente el contrato de presentación en
  `docs/informe-campanas.md`. `Docs-Impact: updated`; la matriz de KPIs queda
  sin cambios porque no varían fuentes, universo, filtros, fórmulas,
  resultados ni trazabilidad. El agente personalizado
  `report_docs_maintainer` fue invocado para una revisión de solo documentación;
  no detectó discrepancias adicionales ni cambios necesarios en la matriz. El
  validador documental quedó `NO VERIFICADO` por ausencia de un intérprete
  Python utilizable y la revisión se registra como fallback.
- Pendiente antes de producción: ejecutar `CampaignDashboardTest`, `npm run
  build`, validación documental, CI completa, revisión final del diff, commit,
  push y PR. La rama ya está publicada. La creación de PR mediante la integración
  GitHub devolvió HTTP 403 (`Resource not accessible by integration`); queda
  pendiente de apertura manual. No se ha desplegado producción ni realizado
  smoke test.

## 2026-11-05 — ajustes finales solicitados del hotfix de Campañas

- Se conservaron los assets históricos previamente eliminados por el build
  limpio. El manifest sigue apuntando a los nuevos bundles del hotfix y los
  ficheros históricos permanecen disponibles para sesiones con caché anterior.
- `bindColumns()` conserva el selector abierto, regenera el HTML desde
  `campaignRows` y restaura el `scrollLeft` del contenedor de tabla como fuente
  autoritativa en proxy y tabla. Si no existe el contenedor, usa el proxy como
  fallback; no hay sobrescritura por claves duplicadas.
- Se añadió una regresión que dispara el handler delegado `change` sobre un
  checkbox real simulado, comprueba activación y desactivación del `th` y de
  sus celdas, y verifica la sincronización de ambos scrolls.
- Verificación ejecutada: `node --check`, `node --test
  tests/js/campaign-presentation.test.mjs` (30/30), `npm run build` (correcto),
  `git diff --check` (correcto). El manifest referencia el bundle JS nuevo y
  todos sus assets existen; los assets históricos restaurados también existen.
- No se ejecutaron `CampaignDashboardTest`, CI completa, validador documental,
  migraciones, sincronizaciones ni despliegue. PHP y Python no están
  disponibles en este entorno.

## 2026-11-07 — F5 mensual aislada de Interests

- Se añadió un diario F5 mensual administrativo, preparado exclusivamente
  desde una F2 mensual terminada. Consulta Task/Event relacionados por
  `What.Type = Interes__c`, retiene únicamente relaciones cuyo Interest está
  en la F2 de origen y guarda filas, hashes, manifiestos, checkpoints y leases
  en tablas mensuales propias. No hay endpoint HTTP.
- La terminación de F5 es operativa, no una certificación: compara el snapshot
  F2 fijado al inicio y el estado remoto actual, pero una F2 con
  `verification.verified = false` sigue siendo provisional. No se usa
  `getDeleted`, historial as-of ni fuente independiente; la certificación
  histórica continúa `unavailable`.
- Impacto: no se crean generaciones, versiones ni memberships, no se modifica
  `salesforce_interest_activities`, lectores o puntero publicado y los seis
  informes oficiales, KPI, filtros, cálculos, auditorías y exportaciones no
  cambian. Se actualizaron el runbook y la matriz para registrar la operación
  no-KPI; `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian.
- Seguridad/operación: CLI requiere razón y confirmación explícita de lectura
  remota para ejecutar. El estado/fallo expone metadatos permitidos, no
  payloads, SOQL, tokens ni IDs remotos. La reanudación es fenced y conserva el
  checkpoint; cancelar no borra evidencia.
- Verificación documental: pendiente del validador sobre un HEAD comprometido;
  no se ejecutaron PHP, MariaDB, migraciones, Salesforce, benchmark ni
  producción desde esta revisión. PR: `Docs-Impact: updated`,
  `Docs-Matrix-Impact: updated`; añadir la excepción de rutas operativas sin
  mapa si el validador la exige.

## 2026-11-09 — F5 mensual selectiva y reconciliación de evidencia

- La F5 mensual nueva usa `selective_whatid_v1`: parte exclusivamente de la
  F2 mensual, consulta Task/Event por bloques acotados de `WhatId` y conserva
  dos checkpoints (Interest y Activity) bajo el mismo lease fenced. Los
  journals `legacy_global_v1` se preservan sin reinterpretarse ni reanudarse
  con la estrategia selectiva.
- `interests:monthly-reconcile` es una CLI de solo lectura que exige que F2,
  materialización y F5 pertenezcan al mismo diario. Por defecto entrega sólo
  agregados, hashes y límites de observabilidad; la lista de hasta 500 IDs
  ausentes requiere confirmación explícita. No puede reconstruir IDs F5 que
  sólo se conservaron como contador ni atribuir cambios hash F2 a campos cuyo
  valor anterior no se retuvo.
- Límites e impacto: F5 terminada y reconciliación no certifican F2 ni historia;
  `getDeleted`, fuente as-of y evidencia independiente siguen ausentes. No se
  escriben generaciones, versiones, memberships, punteros, lectores ni fuentes
  oficiales; los seis informes, KPI, filtros, fórmulas, auditorías y CSV no
  cambian. `PROJECT_CONTEXT.md` no cambia. `DECISIONS.md` contiene la decisión
  técnica del aislamiento/selectividad ya aportada por la implementación.
- Documentación actualizada: runbook de generaciones, matriz y los contratos
  de Interests, Reservas/Ventas, Llamadas y Campañas para dejar explícito que
  los bloques/reconciliación no habilitan consumidores. No se ejecutaron PHP,
  MariaDB, migraciones, Salesforce, benchmark ni producción desde esta revisión
  documental. Pendiente ejecutar el validador con HEAD comprometido y la
  descripción PR. Contrato: `Docs-Impact: updated` y
  `Docs-Matrix-Impact: updated`, más las excepciones de rutas operativas sin
  mapa exigidas por el validador.

## 2026-11-07 — corrección de arranque de la CLI F5 mensual

- La primera ejecución de CI de la PR #114 detectó antes de las pruebas que el
  método privado `run()` del nuevo comando reducía la visibilidad del método
  público heredado de `Illuminate\\Console\\Command`. Se renombró a
  `runRecovery()`; no cambia el contrato CLI ni la lógica de F5.
- La documentación de integridad pasó en esa ejecución. PHP, Composer y la
  suite siguen sin estar disponibles localmente. Una segunda ejecución alcanzó
  la suite y localizó un error de sintaxis en el contador de soft deletes de
  Interest; se corrigió sin cambiar la semántica del contador. La misma
  ejecución acreditó 1.621 pruebas y 14.521 aserciones; solo quedó Pint, cuya
  separación de atributos, espaciado unario y espaciado antes de coma se
  ajustaron para una nueva validación de CI.
- Se localizó PHP 8.4 de Herd y el `vendor` existente del worktree principal
  para validar sin alterar dependencias: `php -l` pasó para servicio, comando
  y test; Pint pasó sobre esos tres PHP. La última CI de la rama sigue siendo
  la autoridad para la suite completa y los checks de integración.

## 2026-11-06 — integridad de contadores en segunda verificación F5 mensual

- Se separó presencia remota de igualdad de contenido: al terminar la
  extracción se inicializa `local_missing_remote` con el inventario local F5;
  cada correspondencia remota/local lo reduce una vez, incluso si su hash es
  distinto. `verified_at` continúa reservado a hashes iguales, y un cambio de
  contenido incrementa únicamente `content_changed`.
- Se añadieron regresiones para contenido modificado, ausencia local real,
  actividad remota sin fila local y reanudación tras 500 verificaciones. No
  cambian F2, F5 global, pertenencia mensual, SOQL, lectores, scheduler,
  publicación, tablas ni migraciones.
- Seguridad y rendimiento: no se añaden payloads o datos personales a la
  evidencia ni diagnósticos; se sustituye el conteo final basado en
  `verified_at` por un único conteo local antes de F5, sin consultas remotas ni
  consultas SQL adicionales por actividad.
- Verificación local: Pint, sintaxis PHP y `git diff --check` correctos. La
  suite local no pudo inicializar su SQLite al reutilizar `vendor` externo y
  falló antes de ejecutar por tablas de pruebas ausentes; no se ejecutaron
  migraciones por restricción. CI queda como validación de integración. No hay
  impacto sobre los seis informes ni cambios documentales funcionales fuera de
  este handoff; `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian.

## 2026-11-05 — cobertura temporal de `getDeleted` en recuperación inicial Interests

- Causa corregida: `recover-initial` admitía una respuesta de `getDeleted` con
  `latestDateCovered` anterior al corte pedido y rebajaba el watermark de la
  candidata. F2 y F5 continuaban después con lecturas `queryAll` de estado
  actual, mientras la evidencia atribuía a ambas el watermark atrasado.
- Corrección mínima: antes de crear candidata, la cobertura de borrados debe
  alcanzar el corte solicitado (`UTC ahora - 2 minutos`, minuto). Si no llega,
  falla cerrado antes de toda lectura F2/F5, sin candidata, run ni publicación.
  Ya no se degrada el watermark. Un journal heredado cuyo watermark quedó por
  debajo de su propio corte solicitado tampoco se reanuda ni certifica; se
  preserva íntegro para cancelación/recreación autorizada.
- Alcance y seguridad: no hay migración, cambios de esquema, escrituras de
  datos productivos, acceso a Salesforce, scheduler ni publicación. Se
  conservan checkpoints, lease/fencing y la reanudación de journals preparados
  con cobertura válida. `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian: no
  se altera arquitectura, fuente publicada ni contrato de lectores.
- Pruebas: se añadió una regresión con corte semilla `2026-10-28 15:57 UTC`,
  petición `2026-11-05 11:00 UTC` y `latestDateCovered`
  `2026-11-04 19:54 UTC`; exige excepción, cero lecturas F2/F5 y ausencia de
  candidate/journal. `php -l` de servicio y test, y `git diff --check`, fueron
  correctos. Pint no pudo iniciarse porque su PHAR no pudo crear el temporal en
  el entorno; la suite PHP/CI queda pendiente de un worktree con `vendor`.
- Documentación: se actualizó el contrato operativo de
  `docs/salesforce-interest-generations.md`; revisión del agente documental y
  validador pendientes de cierre. Para PR: `Docs-Impact: updated` y
  `Docs-Matrix-Impact: none` si la revisión confirma que no cambian KPIs,
  fuentes, filtros ni trazabilidad de los seis informes.
## 2026-11-06 — reconciliación mensual y F5 selectiva (pendiente de CI)

- Tarea: se añadió reconciliación administrativa de solo lectura para los
  journals mensuales F2, materialización y F5, y una estrategia F5 nueva por
  bloques `WhatId` de 250 Interests. Archivos: servicio/comando de
  reconciliación, migración `2026_11_09_120000`, servicio F5, sus pruebas y
  documentación de generations/decisions.
- Decisión: los runs nuevos usan `selective_whatid_v1`, con checkpoint doble
  (Interest confirmado y actividad dentro del bloque); los journals existentes
  permanecen `legacy_global_v1` y no se reinterpretan. La consulta no filtra
  por fecha de actividad y conserva `queryAll` para soft deletes observables.
- Base de datos: migración aditiva de estrategia y checkpoint de Interest; no
  altera filas, manifiestos ni publicaciones existentes. El índice único ya
  existente `(monthly_recovery_id, salesforce_id)` soporta la lectura keyset del
  bloque fuente, por lo que no se añadió un índice redundante. Su rollback no
  elimina columnas: conserva el checkpoint de journals selectivos reanudables.
- Seguridad y límites: el comando no realiza lecturas remotas; identificadores
  sólo se emiten con confirmación explícita. Los 30 IDs F5 adicionales y los
  valores históricos de hashes F2 se declaran no identificables si el journal
  no los retuvo. Ausencia de `queryAll` no se presenta como hard delete.
- Rendimiento: 250 IDs por SOQL, actividades paginadas con máximo configurable
  (50--1000), sin transacción SQL durante la lectura remota. Falta validar la
  selectividad real con una ejecución supervisada y autorizada en producción.
- Verificación: sintaxis PHP, Pint y `git diff --check` correctos. La ejecución
  local de PHPUnit con `vendor` enlazado falló antes de pruebas por tablas de
  migración ausentes en ese harness; CI debe validar integración completa.

## 2026-11-06 — lector administrativo provisional de Interests, octubre de 2026

- Se añadió `/informes/leads/provisional/october-2026`: pantalla exclusiva de
  administrador, sin caché compartida y deshabilitada por defecto mediante
  `SALESFORCE_OCTOBER_2026_PROVISIONAL_ENABLED`. Responde 404 deshabilitada y
  503 ante evidencia incompleta, sin fallback a Salesforce, legacy, generación
  ni lector publicado.
- El contrato usa internamente sólo F2, F2M y F5 con ID fijo `1`; exige misma
  F2, estado `completed`, período de octubre de 2026 en `Europe/Madrid` y
  manifiestos coincidentes. No acepta parámetros ni configuración que redirijan
  la fuente. Muestra cobertura y delegación de filas activas coincidentes, no
  IDs Salesforce ni payloads.
- F2/F2M/F5 terminados o verificados no certifican historia. No se habilitan
  Dirección, KPI/comparativas, Reservas/Ventas/Rendimiento, Campañas, Llamadas,
  SEO, Comisiones ni Stock; tampoco CSV, auditoría, publicación o lectores
  oficiales. Se actualizaron runbook, matriz, seis informes y DECISIONS. No se
  ejecutaron PHP, MariaDB, migraciones, Salesforce, benchmark ni producción;
  queda pendiente el validador sobre HEAD y cuerpo de PR.

## 2026-11-09 — corrección de huellas fuente F2M/F5 de octubre provisional

- Causa: el lector provisional contrastaba F2M y F5 contra una sola huella F2,
  pese a que sus contratos persistidos no son iguales. F2M incluye identidad,
  `content_hash` y estado de borrado; F5 conserva sólo identidad y borrado.
- Corrección: una única lectura ordenada de F2 calcula
  `Id|content_hash|is_deleted` para F2M y `Id:is_deleted` para F5, y cada
  `source_evidence` se valida sólo contra su propia huella. Una evidencia F5
  ajena falla cerrado; no se exponen IDs, payloads ni valores de hash.
- Alcance: no cambia fuente publicada, generación, permisos, KPI, filtros,
  fórmulas, CSV, auditorías ni consumidores oficiales. La pantalla continúa
  administrativa, `no-store, private` y no certificada. `DECISIONS.md` no
  cambia: se corrige la implementación del contrato de evidencia existente, no
  una decisión arquitectónica nueva.
- Verificación documental: pendiente de validador sobre HEAD comprometido y
  cuerpo de PR. No se ejecutaron PHP, MariaDB, migraciones, Salesforce,
  benchmark ni producción desde esta revisión. PR: `Docs-Impact: updated`,
  `Docs-Matrix-Impact: updated`.

## 2026-11-09 — evidencia validada para lector provisional de octubre

- Se añadió `reports:validate-october-2026-provisional --confirm`. Ejecuta
  validación local explícita de F2/F2M/F5 fijos, sin llamar a Salesforce, y
  persiste sólo el agregado de cobertura, huellas, revisión y métricas de fase.
  Las métricas no son benchmark ni certificación.
- La migración aditiva crea snapshot de validación y revisión monótona. No hay
  triggers `FOR EACH ROW`: las rutas Laravel autorizadas invalidan por lote el
  snapshot e incrementan la revisión en la misma transacción al escribir F2,
  F2M o F5. HTTP lee exclusivamente la evidencia validada y exige la misma
  revisión antes y después: sin evidencia, con revisión pendiente/obsoleta o
  carrera, responde 503. Tras un cambio hay que ejecutar de nuevo el comando
  aprobado. SQL directo está fuera de esta garantía y requiere revocación
  operativa explícita y nueva validación.
- Seguridad/alcance: no se exponen payloads ni IDs, no hay lectura remota ni
  fallback a generación/legacy. No cambian fuente publicada, lectores oficiales,
  permisos, KPI, filtros, fórmulas, CSV, auditorías ni consumidores de los seis
  informes. `DECISIONS.md` registra la persistencia de esta frontera fail-closed.
- Se añadió a esta PR el job `october-provisional-mariadb`: prepara MariaDB 11 y
  ejecuta `October2026ProvisionalInterestReaderTest`, incluida reaplicación de
  migración, aserción de ausencia de triggers por fila y volumen sintético
  representativo. Es validación prevista de CI, no un resultado ya obtenido.
  Las métricas del comando son mediciones de fase/total locales, no benchmark.
- Verificación documental: pendiente de validador sobre HEAD comprometido y
  cuerpo de PR. No se ejecutaron PHP, MariaDB, migraciones, Salesforce, CI,
  benchmark ni producción desde esta revisión. PR: `Docs-Impact: updated`,
  `Docs-Matrix-Impact: updated`.
- La fixture MariaDB usa las claves primarias F2 realmente persistidas al crear
  F2M; no presupone que un rollback de prueba reinicie `AUTO_INCREMENT`.
  Esto conserva la cobertura de claves foráneas tanto en SQLite como en
  MariaDB sin alterar journals ni lógica productiva.

## 2026-11-09 — Fase A: clasificación de procedencia en octubre provisional

- Durante `reports:validate-october-2026-provisional --confirm`, la evidencia
  local añade agregados de `origin_delegation` sólo para F2M activo con contenido
  coincidente. Reutiliza `LeadDelegationNormalizer` para delegación, grupo y
  zona; contabiliza clasificado/sin clasificar y distingue vacío de no
  reconocido. La suma debe igualar `eligible_active_matching`.
- Seguridad y límites: no se infiere owner, comercial, cuenta ni Lead. Para
  valores no reconocidos se guardan frecuencia y huella SHA-256 estable, no el
  valor bruto, IDs ni payloads; la huella no equivale a anonimización. HTTP lee
  sólo snapshot y revisión: no recorre journals ni clasifica en vivo. Continúan
  sin cambiar fuentes publicadas, certificación, KPI, CSV, auditoría,
  comparativas ni consumidores oficiales de los seis informes.
- Verificación: no se ejecutaron PHP, Blade, tests, CI, MariaDB, migraciones,
  Salesforce, benchmark ni producción en esta revisión documental. El job CI y
  las métricas locales siguen siendo evidencia pendiente, no resultados.
- Evidencia externa comunicada: SOQL de estado actual observó 34.212 Interests,
  con 21.238 procedencias vacías, 12.974 informadas y 1.394 literal `General`.
  Es un diagnóstico actual separado: no reemplaza F2M válido de octubre (33.811)
  ni es snapshot histórico. `General` sigue no reconocido y sólo suma el
  subcontador `raw_literal_general`; no se añadió alias. No se expusieron IDs.

## 2026-11-09 — Fase B: agregados funcionales de octubre provisional

- La validación administrativa incorpora estado, tipo, fuente, medio y canal
  sólo de F2M activo/coincidente. Cada distribución reconcilia con
  `eligible_active_matching`; vacío es `Sin clasificar` y tipo reutiliza
  `LeadRecordTypeNormalizer`. HTTP sigue leyendo sólo snapshot y revisión.
- Límite funcional: son agregados provisionales, no KPI oficial. Comercial y
  delegación comercial quedan `unavailable` sin instantánea histórica de
  `SalesforceUser`; actividad queda `unavailable` sin estado de relación F5 ni
  certificación histórica. No se modifican generación publicada, fórmulas,
  Dirección, comparativas, Reservas/Ventas, Rendimiento, Campañas, Llamadas,
  SEO, CSV, auditorías ni consumidores oficiales.
- Verificación: esta revisión documental no ejecutó PHP, Blade, tests, CI,
  MariaDB, migraciones, Salesforce, benchmark ni producción.

## 2026-11-09 — acceso visible al snapshot provisional de octubre

- `/informes/leads?period=october_2026` entrega la vista administrativa del
  snapshot validado, sin cargar el dataset oficial. El flag apagado devuelve
  404; administrador es obligatorio (403 en otro caso), y evidencia no vigente
  devuelve 503. La respuesta conserva `no-store, private`.
- Los controles de exploración no son filtros del informe: el usuario elige una
  sola distribución precalculada y la búsqueda se limita a sus etiquetas. Sólo
  presentan agregados del snapshot: no escanean journals, no recalculan, no
  combinan dimensiones ni activan Summary, AJAX, CSV o auditoría. Los agregados
  disponibles siguen siendo provisionales; no cambian F2/F2M/F5, generación
  publicada, KPI ni disponibilidad de Dirección, Reservas/Ventas, Rendimiento,
  Campañas, Llamadas, SEO, Comisiones o Stock.
- Correctivo PR #124: se renombró el contrato visible a controles de
  exploración y se limita la búsqueda a la distribución elegida; no cambia la
  evidencia, el universo ni una decisión arquitectónica, por lo que
  `DECISIONS.md` no requiere entrada adicional. `git diff --check` es correcto.
  El validador/pruebas documentales no se ejecutó: el lanzador `python.exe` del
  entorno no es accesible y no existe `py` disponible.
- Verificación: revisión documental y `git diff --check` correctos. No se
  ejecutaron PHP, JS, Blade, tests, CI, MariaDB, migraciones, Salesforce,
  benchmark ni producción desde esta documentación.
- Cobertura volumétrica: la fixture representativa de 34.239 F2, 34.229 F2M
  y 47.572 F5 exige que `functional_kpis_ns` se mida durante validación y que
  estado, tipo, fuente, medio y canal sumen exactamente las 34.229 filas F2M
  activas/coincidentes. HTTP sigue comprobándose sin consultas a los tres
  journals; esta aserción no mide ni acredita un SLA productivo.
- Cierre de validación: GitHub Actions sobre el SHA de cierre completó PHPUnit
  (1 omitido, 1.651 correctos y 14.710 aserciones), Pint, build y whitespace;
  el job MariaDB 11 completó 19 pruebas y 124 aserciones. La fixture
  representativa tardó 1,84 s dentro de la suite SQLite y 4,10 s dentro de la
  suite MariaDB, incluyendo su siembra, validación y lectura de snapshot. No
  son medidas de producción ni autorizan activar la vista.

## 2026-11-06 — correctivo de persistencia selectiva F5 (PR #118)

- Causa corregida: el mapeador conserva la clave
  `monthly_activity_recovery_id` con valor `null` hasta que conoce el run. La
  unión de arrays con `+` no la reemplazaba y SQLite rechazaba la inserción. La
  persistencia selectiva ahora asigna explícitamente el ID fenced del run antes
  del `upsert` de Task/Event.
- Integridad de verificación: una correspondencia remota reduce
  `local_missing_remote` aunque cambie su hash, pero `verified_at` sólo se
  escribe para contenido idéntico. El hash local no se sobrescribe durante la
  verificación.
- Pruebas añadidas: se exige la relación F5 no nula para Task y Event, se cubre
  paginación/reanudación dentro de un bloque con más actividades que la página,
  y se comprueba que un journal anterior sigue ejecutando el SOQL
  `legacy_global_v1`, sin checkpoint selectivo. No se han tocado journals,
  manifiestos ni ejecuciones productivas.
- Riesgo pendiente: el comportamiento SOQL se valida con el cliente simulado;
  una lectura real sigue requiriendo autorización y revisión supervisada. La
  validación completa queda encomendada al CI de la PR porque este worktree no
  dispone de runtime PHP aislado.

## 2026-11-06 — ajuste de regresiones F5 selectiva (PR #118)

- La prueba de SOQL ya no interpreta el campo proyectado `CreatedDate` como un
  filtro: exige `WhatId IN (...)` y rechaza únicamente predicados temporales
  sobre `CreatedDate` en `WHERE`/`AND`. La estrategia mantiene ese campo
  funcional en `SELECT`.
- La interrupción sintética de la verificación se desplaza a la octava consulta:
  con tres bloques Task, la séptima verifica el primer bloque y la octava falla
  dentro de `verify_task`. Por tanto la aserción de fase, checkpoint y
  contadores prueba el punto real de reanudación, no un resultado accidental de
  `verify_event`.
- No cambia código productivo, esquema, evidencia ni documentación funcional de
  informes. Sin PHP/Composer/gh disponibles en el worktree, el CI de GitHub
  Actions es el ejecutor de PHPUnit y Pint.

## 2026-11-12 — F2 mensual: verificación y estabilización acotada

- Tarea: revisión de la diferencia temporal entre cutoff de pertenencia,
  extracción, verificación y `SystemModstamp`, más reconciliación selectiva de
  divergencias en una revisión aún no completada. Los contadores históricos no
  acreditan la causa ni identifican los registros individuales; no se
  atribuyen a los valores posteriores al cutoff comunicados por producción.
- Archivos de código/migración bajo revisión: `InterestMonthlyRecoveryService`,
  `SyncCurrentMonthInterestsCommand`, tests de ambos y migración aditiva
  `2026_11_15_120000_add_bounded_verification_to_monthly_interest_rows`.
  Documentos revisados: generaciones, runbook de operaciones, reglas de
  Interests, Reservas/Ventas, Llamadas, Campañas, matriz, decisiones y este
  handoff. `PROJECT_CONTEXT.md` no cambia: el módulo y la frontera entre
  fuente oficial y provisional son los mismos.
- Decisión: una primera pasada completa con 1–100 diferencias de contenido y
  cobertura intacta permite relectura selectiva por ID; se conserva hash y
  `SystemModstamp` iniciales y se exige una segunda pasada completa limpia.
  `verified_at` es presencia y `hash_matched_at` es igualdad. Hasta tres
  relecturas selectivas por fallo reanudable y tres revisiones automáticas
  consecutivas no verificadas limitan coste. Las consultas de verificación
  se acotan a `4 × (floor(persisted / batch_size) + 1)` intentos persistidos
  por revisión (76 para 9.141 filas y batch 500). Una revisión `completed` no se
  reescribe; F2M conserva su contraste remoto independiente.
- Seguridad: identidades divergentes solo en journal restringido; estado,
  diagnóstico y logs contienen categorías y contadores seguros. No se copian
  payloads, mensajes, SQL ni datos personales. No se toca la publicación ni
  se declara historia certificada; la pertenencia no se filtra por
  `SystemModstamp`. La validación productiva, extracción Salesforce y
  despliegue requieren autorización separada.
- Rendimiento en el camino sin fallos: una extracción mensual, dos verificaciones paginadas y
  hasta 100 IDs selectivos (tres intentos de esa consulta en reanudación).
  Sin consultas SQL por registro ni transacción abierta durante SOQL. La
  migración añade columnas e índices; no backfill ni alteración de journals
  anteriores. Desplegar migración antes de ejecutar el nuevo código.
- Comprobaciones de esta revisión documental: diff y `git diff --check -- docs`
  correctos; PHP, Pint, MariaDB, CI y validador de PR deben ser
  ejecutados/comprobados por el agente principal tras commit y descripción
  final. No se consultaron Salesforce, producción ni datos reales.
- Primera ejecución de GitHub Actions en PR #144 (`c72e4be`): Documentation
  integrity correcta; PHPUnit general 1702 aprobadas, una omitida y una
  aserción obsoleta de coste SQL fallida. MariaDB 11 reprodujo la misma
  aserción: la marca de presencia y la de igualdad requieren dos UPDATE
  acotados por lote, seis para tres lotes. Se corrigió la expectativa a seis
  sin relajar el límite por lote. Revalidar CI en el SHA posterior.
- Segunda ejecución sobre `2c958cc`: CI y Documentation integrity en verde.
  PHPUnit general: 1703 pruebas aprobadas, 1 omitida y 15330 aserciones;
  Pint, build y whitespace correctos. MariaDB 11.8.9 completó los cinco
  bloques focales (25/210, 16/152, 11/35, 9/109 y 6/26 pruebas/aserciones).
  El ajuste de expectativa no cambió la lógica. La validación definitiva
  corresponde siempre al SHA remoto final de la PR.
- Pendiente: validar semántica SOQL contra Salesforce real solo bajo operación
  autorizada; medir duración/API/locks antes de activar el comando y observar
  F2M/F5 y la proyección en un despliegue posterior. Una revisión histórica
  agregada no puede recuperar retrospectivamente los IDs divergentes.

## 2026-11-13 — KPI operativos de Interests y fuente UTM compartida para octubre/noviembre

- Tarea: se preparó una PR Draft aislada desde `main` observado
  `19100ea300a2e8e4eae2f570d9770ac3112b3579`. El cambio añade una
  proyección administrativa de KPI para una pareja activa de run Interest y
  Task/Event, extiende solo runs **futuros** con `original_source` y seis UTM
  cifrados, ofrece un lector local versionado para consumidores posteriores y
  permite a octubre usar el mismo dashboard operativo únicamente si existe
  un run suyo completado/activado. Octubre legacy conserva su lector previo.
- Archivos funcionales: `OperationalInterestMonthlySync`,
  `OperationalInterestMonthlyReader`, `OperationalInterestSourceReader`,
  `OperationalInterestKpiProjector`, comando
  `ProjectOperationalInterestKpisCommand`, `MonthlyInterestProvisionalPeriod`,
  `October2026ProvisionalInterestDashboardDatasetService`,
  `LeadDashboardController`, dashboard JS/Blade y pruebas operativas/JS.
  Documentos: reglas de Interests, generaciones, matriz KPI, operaciones,
  Campañas, Reservas/Ventas, `PROJECT_CONTEXT`, `DECISIONS` y este handoff.
- Base de datos: dos migraciones aditivas
  `2026_11_18_120000_add_operational_interest_utm_evidence` y
  `2026_11_18_130000_add_operational_interest_kpi_projection`. Run v1 mantiene
  UTM desconocido; los `prepared`/`failed` v1 se reanudan sin empezar a
  materializar UTM; solo un nuevo `prepare` crea v2 y cifra esos siete valores
  en `MEDIUMTEXT` nullable. La
  proyección KPI no altera filas ni hashes de runs anteriores y guarda solo
  claves HMAC/booleanos/nulos. Ambos `down()` preservan evidencia.
- Decisión: reutilizar `decorateLead()` para estado, propietario técnico,
  actividad de tres días, elegibilidad de perfiles comerciales y delegación.
  Referencia: fin del mes cerrado o terminación del run Task/Event abierto.
  Cobertura parcial no convierte ausencia de actividad en cero:
  `new_during_verify` aísla el Interest afectado por `WhatId`, otras
  cuarentenas dejan globalmente indeterminados los potenciales sin actividad
  reciente. Un agregado con potencial indeterminado queda `null`. Los
  usuarios comerciales son una
  observación **local actual al build**, no estado histórico certificado.
  Campañas y Reservas/Ventas siguen en sus lectores oficiales y fuentes
  económicas; Llamadas, scheduler y publicación no cambian.
- Seguridad/rendimiento: comando `reports:project-operational-interest-kpis
  2026-11 --confirm` exige pareja activa compatible, procesa 500 filas por
  lote, limita un constructor mediante lease y vuelve a comprobar punteros y
  huella local antes de completar. HTTP agrega proyecciones indexadas y no
  escanea journals ni hace SOQL. El lector compartido entrega 500 filas
  activas como máximo por llamada, descifra UTM solo en memoria y revalida
  versiones antes/después. No hay PII/IDs en diagnósticos HTTP nuevos.
- Acciones manuales futuras: tras revisión y despliegue autorizados, aplicar
  migraciones, comprobar punteros/actividad, ejecutar CLI local para noviembre
  y verificar KPI/filtros con cobertura, nulos y fecha de referencia. Preparar
  octubre exige primero un run operativo y actividad **reales** bajo autorización
  separada. El orden y rollback están en `docs/operaciones-produccion.md`.
- Pruebas/resultados de PR #148 en `e7f8b08c465564adcd1a8e9e8cef4ee0ed417680`:
  CI y Documentation integrity en verde para ese SHA. PHPUnit completo:
  1.752 aprobadas, 1 omitida y 15.645 aserciones; suite MariaDB 11 completa
  aprobada; Pint correcto en 14 PHP modificados; build frontend, 62 pruebas
  JavaScript y whitespace correctos. `git diff --check -- docs` pasó en esta
  revisión documental. Prueba volumétrica representativa en MariaDB:
  `validation_ms=3229.32`, `overview_ms=1.44`, `http_ms=99.25`,
  `http_queries=17`, `peak_memory_mb=114.5`. Son mediciones sintéticas de CI,
  no latencia ni cobertura productiva. El correctivo final del lector fija
  las claves del snapshot antes de validar punteros; Blade conserva la etiqueta
  temporal legacy; el test comercial comprueba el rechazo oficial de
  `Madrid General` y el presupuesto HTTP admite la consulta acotada de
  selección de octubre. No cambia el contrato funcional documentado. Esta
  revisión documental fue delegada al agente `report_docs_maintainer` y se
  contrastó con el diff funcional. Riesgos: catálogo local de usuarios desactualizado,
  cobertura parcial de Task/Event, UTM desconocidos en run v1, latencia/DDL
  productivas no medidas, relaciones Opportunity y readiness de consumidores
  aún sin integrar. No se consultó Salesforce ni producción.

## 2026-11-16 — endurecimiento final de identidades de delegación de Stock

- Rama de integración `codex/fix-stock-delegation-identities-final`, creada
  desde `origin/main` `460b5e5aff74d089cc46b196e3c56789d09fd3f5`. El commit
  funcional original `9c417acc554ede1d07ff6f51dbeb9abf11952d2f` se integró
  como `211921f`; la rama anterior y la modificación local preexistente de
  `docs/ai/HANDOFF.md` en su worktree no se reescribieron.
- Resultado: Rivas conserva una única raíz operativa; Villarreal se presenta
  como `Villarreal/Almassora` y acepta `Villareal`; Málaga Santa Bárbara sigue
  independiente. La fila histórica no se borra. No cambian recuentos de
  vehículos, fórmulas, ventas, recomendaciones ni criterios comerciales.
- Concurrencia: nuevo `StockDelegationMutex` compartido por sincronización de
  vehículos, captura de snapshots de venta que resuelve tienda, consolidación,
  importación y edición manual de capacidades. Se adquiere antes de la
  transacción; el sync diario conserva el orden lock exterior → mutex Stock.
  Producción admite `database`, Redis, Memcached o DynamoDB y rechaza stores
  locales. Clave `stock:delegation-writes`, espera 5 s (máximo 30), TTL 14.400 s
  (mínimo productivo 10.800), liberación owner-safe en `finally` y recuperación
  por expiración. Contención devuelve error seguro para reintento; no espera de
  forma indefinida.
- Integridad: `merged_into_id` sale de `$fillable`. La consolidación bloquea
  candidatas, exige destino raíz, valida el grafo y rechaza autoenlace, ciclos
  de dos/tres o más filas, destino inexistente/fusionado y reparentado
  incompatible. La FK y los triggers MySQL/MariaDB/SQLite o el `CHECK` de
  PostgreSQL cubren existencia/autoenlace; ningún documento atribuye al SQL la
  prevención de ciclos multirregistro. Escrituras SQL privilegiadas podrían
  eludir esta garantía y deben estar restringidas.
- Base de datos/configuración: la migración aditiva
  `2026_11_16_090000_add_merge_tracking_to_stock_delegations.php` incorpora la
  protección de autoenlace. `.env.example` fija store de lock `database`, TTL y
  espera; las tablas `cache`/`cache_locks` ya existen. `phpunit.xml` fija
  `APP_KEY` de pruebas y ambos flags opt-in en `(false)`; sus tests habilitados
  continúan activándolos expresamente. `tests/TestCase.php` restablece el límite
  de ejecución entre tests para evitar contaminación de procesos PHPUnit.
- Archivos funcionales principales: modelo `StockDelegation`; servicios
  `StockDelegationMutex`, `StockDelegationConsolidationService`,
  `StockDelegationService`, `SalesforceVehicleSyncService`,
  `SalesforceSaleSnapshotService` y `StockCapacityImportService`; controlador
  de capacidades, `config/stock.php`, `.env.example`, migración y pruebas de
  identidad/mutex/foundation. Documentos: informe Stock, documentación general,
  matriz KPI, `PROJECT_CONTEXT`, `DECISIONS` y este handoff.
- Pruebas finales comunicadas por el agente principal: suite PHP completa
  **1.784 pruebas**, **1.783 correctas**, **1 omitida**, **15.805 aserciones**;
  batería Stock **58/58** con 377 aserciones; flags **33/33** con 192.
  `Pint --test --dirty` pasó y `git diff --check` estaba correcto. El Pint
  integral todavía señala formato previo en archivos ajenos al diff; no se
  reescribieron dentro de esta corrección. Las migraciones SQLite y el rechazo de
  autoenlace se ejercitaron mediante `RefreshDatabase`. No se ejecutó MariaDB
  real ni una prueba multiproceso/distribuida: la contención usa propietarios
  independientes del backend de locks `array`.
- La primera ejecución de CI quedó bloqueada por el advisory **low**
  CVE-2026-128083 / GHSA-63hm-g96r-2m2q de Laravel sobre output de tareas
  `Concurrency` en versiones `<13.40.0`. Aunque no se encontró uso de esa API,
  se actualizó de forma mínima `laravel/framework` de 13.34.0 a 13.42.0 y
  `laravel/prompts` de 0.3.17 a 0.3.27; no cambió `composer.json` ni se
  actualizaron otras dependencias bloqueadas.
- Despliegue manual: backup restaurable de delegaciones, las cuatro tablas de
  referencias y `operational_alerts`; confirmar un store compartido en todas
  las réplicas; aplicar
  migración; limpiar caché de configuración; ejecutar reparación sin `--apply`;
  revisar candidatos, capacidades y recuentos; ejecutar `--apply` solo en
  ventana aprobada y repetir dry-run/idempotencia. No se realizó ninguna de
  estas acciones ni se consultó Salesforce/producción.
- Rollback: antes de `--apply`, revertir código/migración es suficiente. Después
  de mover referencias no existe split automático: restaurar backup coherente
  o usar un plan conjunto revisado que revierta todas las referencias. No borrar
  filas históricas ni revertir solo la columna. Riesgos residuales: validar DDL
  y lock compartido en MariaDB 10.6/infraestructura real; medir duración para
  elevar TTL antes de cualquier ventana superior a cuatro horas; impedir SQL
  directo; validar CI del SHA final.
- Revisión documental delegada a `report_docs_maintainer`, contrastada con el
  diff funcional. `scripts/check_documentation_integrity.py` no pudo ejecutarse
  en esta sesión porque el ejecutable `python.exe` de WindowsApps no era
  accesible; el agente principal debe ejecutar el validador y sus tests tras el
  commit/PR body definitivo.
- Corrección documental posterior de CI en PR #150: Documentation integrity
  ejecutó primero sus **46 tests correctamente** y después falló únicamente por
  alcance, al requerir `docs/reglas-negocio-leads.md` para el cambio compartido
  de `LeadDelegationNormalizer`. Se añadió la correspondencia Rivas/Villarreal,
  incluida `Villareal`, y se acotó su efecto a la procedencia normalizada sin
  cambiar universos, fórmulas ni fuentes habilitadas. Reejecutar el check sobre
  el commit documental definitivo.
- Corrección de compatibilidad detectada por la matriz MariaDB 11.8 de CI: el
  motor rechaza un `CHECK` que referencia la clave `AUTO_INCREMENT`, por lo que
  la migración usa triggers `BEFORE INSERT/UPDATE` en MySQL/MariaDB, mantiene
  triggers en SQLite y reserva el `CHECK` para PostgreSQL. La garantía funcional
  de rechazo del autoenlace no cambia. La primera preparación de MariaDB falló
  antes de ejecutar tests; revalidar migración y suite en CI con el SHA final.
- Validación local posterior a las correcciones de CI: test específico de
  identidad **11/11**, 44 aserciones; suite PHP completa **1.784 pruebas**,
  **1.783 correctas**, **1 omitida**, **15.805 aserciones**; `composer validate
  --no-check-publish --strict`, `composer audit --locked`, sintaxis de la
  migración, `Pint --test --dirty` y `git diff --check` correctos. La auditoría
  no informa advisories con el lock actualizado. La validación MariaDB y el
  validador documental quedan a cargo de los checks remotos del SHA publicado.
- La credencial de publicación no generó eventos `synchronize` ni `reopened`
  en GitHub Actions para el SHA publicado. Los dos workflows incorporan
  `workflow_dispatch` para poder validar explícitamente el mismo SHA sin
  alterar su comportamiento automático en `pull_request` o `push`. El flujo
  documental exige `pr_number`, lee el contrato con token de solo lectura y
  valida `GITHUB_SHA` frente a `origin/main`; no persiste credenciales ni
  modifica la PR.
- CI remoto detectó dos aserciones dependientes del mes actual en
  `StockSaleValidityServiceTest`: los snapshots de julio no entraban en el
  filtro implícito de noviembre. La prueba fija explícitamente julio de 2026
  en las tres lecturas del dashboard; no cambia consultas ni cálculo de Stock.

Contrato previsto de PR:

```text
Docs-Impact: updated
Docs-Matrix-Impact: updated
```
## 2026-11-17 — Corrección de comparativa operativa de Campañas

- Alcance: `CampaignDashboardDatasetService` agrega `platform_comparison` de
  Google Ads y Meta a partir de las mismas filas operativas ya filtradas que
  alimentan los KPI. Esto evita que la representación económica independiente
  o un cruce adicional por nombre oculte los Interests atribuidos.
- Rendimiento: reutiliza las filas filtradas ya cargadas en memoria, sin SQL
  adicional ni consultas Salesforce durante HTTP.
- Integridad: la cobertura incompleta de Opportunity conserva sus métricas y
  ratios como `null`; no se fabrican ceros. ChatGPT permanece fuera de la
  agregación. No cambian snapshots, atribuciones, matching, permisos, tablas
  ni sincronizaciones.
- Pruebas: `CampaignOperationalAttributionTest` cubre el caso con Opportunity
  bloqueada (Interests presentes, resultados nulos) y el caso completo (la
  comparativa reconcilia Interests, Opportunity, venta, importe y resultado).
## 2026-11-17 — auditoría del scheduler integral y de Interests

- Se auditó el HEAD local `9c417acc554ede1d07ff6f51dbeb9abf11952d2f` en la rama
  `codex/fix-stock-delegation-identities`. El árbol ya contenía cambios del
  usuario en este documento; se conservaron sin reescribirlos.
- El scheduler vigente sigue centralizado en `routes/console.php`, usa
  `operations:run` y las reservas persistentes de `OperationalTaskService`.
  El catálogo cubre Stock, Opportunities, llamadas, campañas, SEO, reseñas,
  tasaciones, publicación/reconciliación de campañas y el monitor operacional.
  `campaigns:sync-current-status` continúa correctamente opt-in mediante
  `CAMPAIGN_CURRENT_STATUS_ENABLED` y mantiene su aislamiento de métricas y
  atribuciones históricas.
- La especificación recibida referencia
  `salesforce:sync-interest-monthly-current`,
  `SyncCurrentMonthInterestsCommand`, `ManageInterestMonthlyMaterializationCommand`
  y `MonthlyInterestProvisionalReader`, pero ninguno de esos componentes existe
  en este HEAD. No se inventó ni programó un pipeline inexistente. El código
  vigente sí contiene el pipeline F2/F5
  `salesforce:sync-interest-reporting`, con candidata aislada, asociación F5,
  certificación y publicación transaccional; la vista provisional existente es
  otro componente y permanece fuera de los lectores oficiales.
- Los comandos
  `salesforce:sync-commercial-commission-appointments` y
  `salesforce:sync-commercial-commission-product-deliveries` exigen
  `--from` y `--to` explícitos. No se añadieron al scheduler porque hacerlo
  requeriría definir una nueva ventana temporal y podría alterar la protección
  de cierres económicos; deben programarse solo con contrato aprobado y pruebas
  de periodo.
- No se realizaron migraciones, sincronizaciones externas, publicaciones,
  cargas históricas ni cambios de variables de entorno. No se modifica ninguna
  fórmula, regla de atribución, clasificación de llamadas, semántica de Stock o
  cierre de Comisiones.
- Verificación realizada: inspección de catálogo, rutas, firmas de comandos,
  servicios de Interests, configuración de campañas y pruebas existentes.
  `php artisan test` no pudo ejecutarse porque el entorno no dispone de PHP ni
  del binario Herd esperado; la suite, Pint, `composer audit`, el validador
  documental y `git diff --check` deben ejecutarse en CI o en un entorno con
  runtime instalado.
- Riesgo/pendiente: antes de activar una actualización mensual de Interests se
  debe proporcionar o integrar el pipeline real descrito por la especificación,
  definir su contrato de checkpoints y demostrar que la proyección provisional
  no se convierte en fuente oficial. La activación de campañas requiere revisión
  operativa explícita y `CAMPAIGN_CURRENT_STATUS_ENABLED=true`; no se activó
  desde Codex.

## 2026-11-17 — corrección de base Git y auditoría sobre `origin/main`

- La conclusión anterior sobre la inexistencia del pipeline mensual queda
  expresamente corregida: se había inspeccionado una rama local desactualizada.
  Tras `git fetch origin`, `origin/main` quedó en
  `fd7f6f9c8df9b8b14bf55bf0ab26de83e5d3034e` y la revisión continúa en la rama
  `codex/audit-scheduler-main`, basada directamente en ese commit.
- La modificación local de este `HANDOFF` se preservó mediante un stash
  reversible y se reaplicó resolviendo el conflicto documental sin eliminar el
  historial previo.
- En la base correcta existen `SyncCurrentMonthInterestsCommand`,
  `MonthlyInterestProvisionalReader`, `InterestMonthlyRecoveryService`, F2M y
  F5 mensual, además de sus migraciones y pruebas. El catálogo contiene
  `salesforce-sync-interest-monthly-current` a las 03:10 Europe/Madrid, con
  `--allow-salesforce-read`, lock persistente, ventana de 240 minutos y
  desactivación por defecto mediante
  `SALESFORCE_INTEREST_MONTHLY_CURRENT_SYNC_ENABLED`.
- El comando mensual reanuda una revisión incompleta, limita a tres revisiones
  consecutivas no verificadas, exige `verification.verified=true` en F2, F2M y
  F5, conserva la última proyección válida, y devuelve fallo técnico sin
  exponer payloads Salesforce. La proyección provisional se valida y se publica
  sólo como lector administrativo; no crea generaciones, no mueve el puntero
  oficial y no alimenta los seis informes oficiales.
- `routes/console.php` registra todos los comandos a través de
  `operations:run`; su `when()` llama a `OperationalTaskCatalog::isScheduled`,
  por lo que respeta tanto el flag de tarea como `OPERATIONS_SCHEDULED_TASK_KEYS`.
  No se ha encontrado un bypass del catálogo ni una ejecución paralela fuera del
  scheduler central.
- El estado actual de campañas permanece correctamente opt-in mediante
  `CAMPAIGN_CURRENT_STATUS_ENABLED`; sus pruebas cubren configuración,
  reservas, concurrencia y degradación conservadora. No se activó desde Codex.
- Las tareas de evidencias de citas y entregas de Comisiones siguen siendo CLI
  acotadas con `--from/--to`; no se añaden al scheduler sin aprobar una ventana
  funcional que no pueda reescribir cierres económicos. La cadena catalogada de
  Comisiones mantiene reseñas, tasaciones, Opportunities, usuarios/delegaciones,
  captadores, snapshots y readiness existentes.
- No se realizaron sincronizaciones Salesforce, migraciones, publicaciones,
  backfills, cambios de `.env` ni operaciones productivas. PHP no está
  disponible localmente; las pruebas PHP, Pint, Composer audit y el validador
  documental requieren CI. `git diff --check` se ejecutó correctamente.
- Resultado: no se identifica todavía un defecto funcional demostrado que
  justifique modificar el código de scheduler o las reglas de publicación en
  esta revisión. El pendiente operativo es una activación autorizada y
  observada del pipeline mensual, no una implementación faltante.

## 2026-11-17 — preflight operacional del scheduler

- Se añadió `docs/ai/SCHEDULER_PREFLIGHT.md` como matriz y procedimiento de
  activación de solo lectura sobre `origin/main` en
  `codex/audit-scheduler-main`.
- El documento consolida horarios, dependencias, fuentes oficiales/provisionales,
  evidencias de frescura, recuperación, riesgos y orden de primera ejecución
  para Interests, Campañas, Stock, Comisiones, Reservas/Ventas, Llamadas, SEO y
  Resumen ejecutivo.
- Incluye comandos de diagnóstico sin secretos para versión, migraciones,
  scheduler, allowlist, flags, workers, locks, `operational_task_runs`,
  `report_sync_runs`, generaciones y revisiones mensuales. No ejecuta comandos
  de sincronización, migraciones, publicaciones ni lecturas masivas externas.
- Se documenta activación gradual, suspensión y rollback conservador. No se
  añaden tareas al catálogo, no se activan flags y no se convierte ninguna
  proyección mensual en fuente oficial.
- `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian: es un entregable operativo
  documental sin modificación de arquitectura o reglas de negocio.
- Verificación local: `git diff --check` pendiente de ejecutar tras el cierre
  del diff; PHP, Pint, Composer audit y validador documental requieren CI por
  ausencia de runtimes locales. No existe evidencia productiva en esta revisión.

## 2026-11-17 — corrección final del preflight operacional

- Se corrigió `docs/ai/SCHEDULER_PREFLIGHT.md` contra las migraciones y servicios
  reales de observabilidad.
- `operations:check-health` dejó de clasificarse como lectura estricta: su
  servicio puede abrir y resolver `operational_alerts`. El preflight ahora usa
  únicamente consultas y comandos sin efectos secundarios, y reserva health
  check para una comprobación operacional autorizada.
- La consulta de `operational_task_states` usa `last_completed_id` y
  `monitoring_started_at`; se eliminó la columna inexistente
  `last_completed_at`.
- La detección de `OPERATIONS_SCHEDULED_TASK_KEYS` distingue variable ausente
  (`catalog-default`), vacía (`none`) y lista restringida (`restricted`).
- Se incorporó `reports-prune-transversal-data` a la matriz como tarea
  destructiva de alto riesgo. Solo `--dry-run` puede usarse para estimar alcance;
  el modo real queda fuera de la activación inicial y exige aprobación separada.
- No se ejecutaron operaciones operativas, migraciones, sincronizaciones,
  retenciones, publicaciones ni lecturas de proveedores. `git diff --check`
  debe validarse al cerrar el diff; runtimes y validador documental siguen
  pendientes de CI.

## 2026-11-17 — automatización segura de Interests operacionales

- Se añadió la tarea catalogada `salesforce-sync-interest-operational-current`,
  desactivada por defecto mediante
  `OPERATIONS_INTEREST_OPERATIONAL_CURRENT_SYNC_ENABLED`, con horario
  `20 2 * * *` Europe/Madrid, reserva persistente y ventana de 240 minutos.
- La nueva orquestación reutiliza `OperationalInterestMonthlySync`,
  `OperationalInterestQualitySnapshot`, `OperationalInterestActivitySync` y
  `OperationalInterestKpiProjector`. Conserva el `run_id` de Interests y el
  `activity_run_id` ligado a la versión activa; no llama al pipeline oficial ni
  modifica generaciones o punteros oficiales.
- Reanuda runs preparados, fallidos o en ejecución según sus leases existentes;
  si no hay run recuperable prepara uno para el mes actual de Europe/Madrid.
  Calidad, Task/Event y KPI se ejecutan en secuencia y cualquier incoherencia
  falla cerrado.
- La automatización rechaza meses posteriores que aún no tienen contrato KPI
  explícito; actualmente solo permite octubre/noviembre de 2026. No se amplió
  el proyector ni se habilitaron períodos sin contrato de datos.
- Se añadieron las aserciones de catálogo/scheduler y pruebas de autorización
  explícita y flag por defecto. No se ejecutaron sincronizaciones, migraciones,
  publicaciones ni cambios de allowlist; PHP/Pint, PHPUnit, MariaDB, Composer
  audit y validador documental quedan pendientes de CI.

## 2026-11-17 — revisión documental del diff contra origin/main

- Alcance contrastado: comando y automatización PHP, catálogo/configuración,
  aserciones y prueba de autorización, `SCHEDULER_PREFLIGHT`, operaciones de
  producción, reglas de Interests, matriz de trazabilidad y contratos de
  generaciones/lectores. El diff funcional está staged sobre
  `origin/main` (`fd7f6f9c8df9b8b14bf55bf0ab26de83e5d3034e`); no se modificó
  código.
- Evidencia vigente: tarea `salesforce-sync-interest-operational-current`,
  `20 2 * * *`, `Europe/Madrid`, reserva exclusiva persistente, 240 minutos,
  flag `OPERATIONS_INTEREST_OPERATIONAL_CURRENT_SYNC_ENABLED=false` por
  defecto y autorización `--allow-salesforce-read`. La secuencia conserva los
  runs de Interests/actividad y la proyección local; no llama al pipeline
  oficial ni mueve generaciones o punteros oficiales. Solo hay contrato KPI
  explícito para octubre/noviembre de 2026.
- Documentación actualizada: `docs/ai/SCHEDULER_PREFLIGHT.md`,
  `docs/operaciones-produccion.md`, `docs/reglas-negocio-leads.md` y
  `docs/matriz-trazabilidad-kpi.md`. `PROJECT_CONTEXT.md`, `DECISIONS.md` y
  `docs/decisiones-negocio-pendientes.md` no cambian: no se adopta una nueva
  arquitectura ni se resuelve una decisión de negocio.
- Docs-Impact: updated. Docs-Matrix-Impact: updated. La matriz cambia para
  registrar la orquestación y sus límites, aunque no cambian los KPI oficiales.
- Validación: se revisó el diff completo y la consistencia de rutas/referencias;
  `git diff --check` se ejecuta al cierre. El validador documental no pudo
  ejecutarse porque `python.exe` no está disponible en este entorno.
- No se ejecutaron sincronizaciones, migraciones, producción, Salesforce ni
  bases de datos. PHPUnit, Pint, MariaDB y la semántica/latencia de Salesforce
  requieren CI o una ejecución autorizada; las pruebas sintéticas no acreditan
  cobertura productiva ni contrato histórico `as-of`.
# Corrección CI PR 153 — integridad documental

- Se añadieron las referencias funcionales del refresco operacional provisional
  a `docs/informe-llamadas.md`, `docs/informe-campanas.md` y
  `docs/informe-reservas-ventas.md`, sin modificar fórmulas, fuentes oficiales,
  cierres ni generaciones publicadas.
- El cuerpo de la PR debe declarar `Docs-Outside-Paths` como lista JSON exacta
  para las rutas operativas sin mapa automático: `app/Services/Operations/OperationalTaskCatalog.php`,
  `app/Services/Salesforce/OperationalInterestCurrentAutomation.php` y
  `config/operations.php`, con razón y evidencia técnica.
- `git diff --check` correcto. El validador documental local queda pendiente
  porque este entorno no dispone de un intérprete Python ejecutable; debe
  verificarse en CI con el cuerpo actualizado de la PR.
- PR #153 corrective iteration: the operational Interest orchestrator now rejects
  a failed run whose cutoff is older than the active completed pointer, allowing
  the next daily execution to prepare a fresh run. Added a MariaDB-backed
  regression test for the stale-run decision; the existing authorization and
  safe-failure tests remain unchanged.
- No Salesforce, production, migration, publication, scheduler or flag action
  was executed locally. CI must rerun the focused and global PHP suites.
- Primera entrega de recuperación del scheduler: añadido `operations:preflight`
  para verificar de forma no destructiva el usuario efectivo, rutas Laravel,
  round-trip temporal de caché y conexión MariaDB. No ejecuta tareas ni accede a
  Salesforce, Meta o Google.
- La prevención persistente es operativa: cron y Artisan administrativo deben
  ejecutarse como `www-data`; no se cambia el cron a root ni se aplican permisos
  globales. La salida del preflight no contiene secretos, payloads ni mensajes de
  excepciones.
- Tests añadidos: `OperationsPreflightTest`. Runtime PHP local y CI todavía
  pendientes de ejecutar para este cambio.
- Revisión sénior de `bf1fcde`: el preflight ahora inspecciona de forma acotada
  hasta 1.000 entradas de `storage/framework/cache/data`, detecta archivos o
  directorios no legibles/escribibles y declara explícitamente truncamiento.
  La clave temporal se limpia en `finally`; una limpieza no verificable hace
  fallar el preflight.
- La identidad exige `www-data` únicamente en producción POSIX; en Windows y
  entornos de pruebas no bloquea innecesariamente. Se añadieron regresiones de
  permisos sintéticos, limpieza y ausencia de payload en la salida.
- Tras el primer CI se endureció la detección de permisos para considerar tanto
  `is_writable()` como los bits Unix de escritura, evitando falsos positivos
  cuando el runner tiene privilegios superiores. La aserción de base de datos
  conserva la validación mediante el código exitoso del comando, sin depender
  del formato exacto de serialización JSON.
- En el commit `b6fdce4`, el CI de `test` aún debe repetirse para confirmar esta
  corrección; MariaDB y documentación habían pasado en la ejecución anterior.
- El test de permisos usa `PendingCommand::assertFailed()` y captura únicamente
  su aserción de código cero para justificar el skip en runners privilegiados;
  no depende de métodos inexistentes de `PendingCommand`.
- La prueba de entrada de caché se aisló configurando un directorio temporal como
  raíz del store file y ahora exige fallo, `cache_entries.ok=false`, contador
  `unwritable` positivo y ausencia del payload sintético. Se eliminó repetición
  menor en `SCHEDULER_PREFLIGHT.md`.
- La aserción del contador evita asumir que el entorno solo contiene una entrada:
  verifica que `unwritable` está presente y no es cero. También trata un modo de
  archivo no consultable como limitación segura del sistema de pruebas.
- La coincidencia del campo `unwritable` se hace sin fijar el espaciado o la
  serialización exacta de JSON emitida por el renderer de CI.
- El matcher de `PendingCommand` tampoco expone consistentemente campos anidados
  de esta línea JSON en CI; la prueba conserva el fallo, `cache_entries.ok=false`,
  la fixture no escribible verificada por modo Unix y la ausencia del payload.
- Nueva rama independiente `codex/campaigns-daily-automation` desde `origin/main`
  (`d3b9b3b`) para la automatización operacional diaria de Campañas. Se añadió
  una cadena desactivada por defecto que reutiliza reservas y comandos
  operacionales, prepara atribución provisional y no publica la fuente oficial.
  Se eliminó de la recuperación de publicación la dependencia peligrosa del
  pipeline masivo `salesforce-sync-interest-reporting`.
- Variable nueva: `CAMPAIGN_OPERATIONAL_DAILY_AUTOMATION_ENABLED`, que permanece
  false. La cadena no tiene activación automática: el builder solo prepara y el
  contrato de meses sigue limitado; diciembre no se habilita implícitamente.
  Tests focales añadidos, pendientes de ejecutar por falta de PHP/Composer local.
- Revisión documental completada sobre la cadena diaria: se contrastaron código,
  configuración y test focal con el informe de Campañas, operaciones de
  producción, matriz KPI y guía de mantenimiento. La matriz incorpora el
  contrato de orquestación, sin declararlo KPI. No se ejecutaron proveedores ni
  sincronizaciones. El agente documental revisó y actualizó únicamente la matriz.
- El validador documental y sus pruebas no pudieron ejecutarse porque
  `python.exe` no está disponible en el entorno. `git diff --check` sí terminó
  sin incidencias; queda pendiente repetir el validador con Python y una
  descripción de PR que incluya el contrato `Docs-Impact`.

# Mantenimiento documental — guía de periodo de Campañas (2026-11-18)

- Revisión fallback del diff de `CampaignDashboardDatasetService`,
  `campaigns-dashboard.js` y la vista de Campañas. El cambio bloquea rangos que
  cruzan parcialmente un mes económico cerrado y añade
  `availability.period_advice` (`partial_closed_month` + meses afectados).
- La UI muestra una guía para el mes cerrado completo o el mes actual y solo
  recupera automáticamente el preset `current_month` una vez cuando la carga
  inicial implícita `last_30_days` no tiene parámetros de periodo. La selección
  explícita conserva el bloqueo. No cambian fuentes, universo, filtros, KPI,
  fórmulas, nulos, redondeos, exportación ni auditoría.
- Documentación actualizada: `docs/informe-campanas.md`,
  `docs/matriz-trazabilidad-kpi.md` y este handoff. No cambia
  `docs/decisiones-negocio-pendientes.md`, `PROJECT_CONTEXT.md` ni
  `DECISIONS.md`: no hay decisión de negocio o arquitectura nueva.
- Evidencia contrastada: `economicEvidence()` y `blockedEconomicEvidence()` del
  servicio, `renderPeriodGuidance()`/`shouldRecoverDefaultPeriod()` y la
  plantilla `#periodGuidance`. No hay pruebas modificadas en el diff; la
  cobertura específica del nuevo payload y de la recuperación UI queda
  pendiente.
- No se ejecutaron sincronizaciones, Salesforce, bases de datos ni comandos de
  aplicación. El validador documental no se pudo ejecutar porque no hay
  `python.exe` disponible; queda pendiente ejecutarlo con base, HEAD y cuerpo
  de PR. `git diff --check` y la revisión del diff documental quedan por cerrar.
- Docs-Impact: updated. Docs-Matrix-Impact: updated.

# Comisiones de jefes de tienda — octubre 2026 (2026-11-18)

- Rama creada: `codex/store-manager-commissions-october-2026`. SHA base
  revalidado antes de crearla: `45ebdc45512e2140b97e72253eba8929d14d184e`.
- Implementado únicamente el núcleo puro y versionado del plan nuevo en
  `StoreManagerCommissionPlanCalculator`: vigencia desde `2026-10`, objetivos
  por periodo con estados distinto para ausente/cero, tramos exactos de
  entregas/compras, entregas individuales, incentivos por mínimos monetarios,
  subtotal individual y `max(0)` aplicado solo al total final.
- Test añadido: `tests/Unit/StoreManagerCommissionPlanCalculatorTest.php`, con
  los límites 26/27/30/32 sobre objetivo 30, objetivo cero/ausente, límites de
  entregas individuales, acumulados negativos, datos monetarios ausentes y
  total bruto negativo.
- No se modificó el dashboard histórico, Area Manager, comerciales, cierres ni
  snapshots. No se importaron objetivos ni se ejecutaron sincronizaciones o
  escrituras en Salesforce.
- Bloqueos verificados antes de integrar el cálculo: el modelo/sincronizador de
  usuarios solo expone `CreatedDate`, no una fecha real verificable de alta o
  reingreso; la réplica de oportunidades no contiene un campo verificado de
  tienda física de compra ni una clave estable de deduplicación Tasación/Cambio;
  y el servicio actual de reseñas necesita una ruta explícita de fuente válida,
  cero confirmado, payload incompleto y error antes de poder liberar cierres.
  No se usaron heurísticas ni `owner_delegation` como sustitutos.
- Comando ejecutado: `php artisan test --filter=StoreManagerCommissionPlanCalculatorTest`.
  El proceso no produjo salida y fue interrumpido; no hay resultado de pruebas
  que pueda declararse exitoso. Falta ejecutar Pint, suite completa, build
  frontend y validador documental en un entorno con runtime operativo.
- No hay migraciones, variables de entorno ni acciones manuales de producción.
  Octubre no queda importado, aprobado ni publicado; el componente de jefes de
  tienda permanece provisional y bloqueado hasta verificar las tres fuentes.
- Docs-Impact: updated (este handoff). No se actualizan `PROJECT_CONTEXT.md` ni
  `DECISIONS.md`: el cambio no altera todavía la arquitectura integrada ni
  adopta una decisión irreversible sobre fuentes externas.

## Revisión documental — comisiones de jefes de tienda (2026-11-18)

- Fallback aplicado: no se pudo invocar un agente personalizado desde esta
  sesión; la revisión se realizó directamente siguiendo
  `docs/guia-mantenimiento-documental.md`.
- Se contrastaron el calculador y el test nuevos con la guía, el documento
  funcional y la matriz. El impacto queda documentado como provisional: no hay
  pestaña integrada, sincronizador, persistencia, exportación ni KPI oficial.
- Documentación modificada: `docs/informe-comisiones.md`,
  `docs/matriz-trazabilidad-kpi.md`, `docs/decisiones-negocio-pendientes.md` y
  este archivo.
- Evidencia: `app/Services/Reports/CommercialCommissions/StoreManagerCommissionPlanCalculator.php`
  y `tests/Unit/StoreManagerCommissionPlanCalculatorTest.php`. Se registran
  las fórmulas demostradas y no se rellenan por conjetura fuente API, campo
  local, universo, identidad o deduplicación.
- Discrepancias/bloqueos: fecha verificable de alta o reingreso, tienda física
  de compra, clave estable Tasación/Cambio y contrato de estados de reseñas.
  El test focalizado fue interrumpido sin resultado exitoso; no se consultaron
  Salesforce ni bases de datos ni se ejecutaron sincronizaciones.
- Validador documental: pendiente de ejecutar con base, HEAD y descripción de
  PR disponibles. `PROJECT_CONTEXT.md` y `DECISIONS.md` no cambian porque no
  hay cambio arquitectónico ni decisión irreversible.

## Corrección posterior del test en PR #158

- El CI identificó que PHPUnit no reconocía el comentario `@dataProvider` y
  ejecutaba el test parametrizado sin argumentos. Se sustituyó por el atributo
  nativo `#[DataProvider('storeKpiBrackets')]` y se importó
  `PHPUnit\\Framework\\Attributes\\DataProvider`.
- Verificación local: `php -l tests/Unit/StoreManagerCommissionPlanCalculatorTest.php`
  correcto; `git diff --check` correcto. La suite CI debe reejecutarse en el
  PR para confirmar todos los tests.

## Endurecimiento del contrato del calculador (2026-11-19)

- El cálculo KPI ya no normaliza silenciosamente un `actual` o `target` negativo:
  devuelve `data_invalid`, sin incentivo ni tramo. Esto evita convertir datos
  corruptos en comisiones pagables.
- `finalTotal()` devuelve `null` si algún subtotal individual está ausente o no
  es numérico; no se suma parcialmente una persona con componentes pendientes.
- Se añadieron pruebas para ambos casos y para el subtotal incompleto.
- No se añadieron migraciones, objetivos, sincronizaciones, campos Salesforce,
  endpoints ni cierres. La integración funcional sigue bloqueada por la falta
  de una fuente verificable para objetivos de octubre, tienda física de compra,
  fecha real de alta/reingreso, deduplicación Tasación/Cambio y contrato de
  reseñas.
- Verificación ejecutada: `git diff --check` correcto. El runtime PHP no está
  disponible en este entorno, por lo que la prueba focalizada no pudo ejecutarse
  localmente; debe validarse en CI antes de cerrar la PR.

## Integración persistente de objetivos de jefes de tienda (2026-11-19)

- Añadidos `store_manager_commission_targets` y el modelo
  `StoreManagerCommissionTarget`, con mes, zona, clave canónica, objetivos,
  SHA256 de fuente, etiqueta de fuente, actor y timestamps. La migración no
  inserta datos automáticamente.
- Añadida la transcripción versionada
  `database/seeders/StoreManagerCommissionTargetsOctober2026.csv` con 34 filas;
  el importador comprueba 34 filas y sumas 907/499, y ofrece dry-run por
  defecto: `php artisan commissions:import-store-manager-targets`.
  La escritura explícita de staging es `--write`; es idempotente por mes y
  clave canónica y no se ejecutó en este entorno.
- `CommercialCommissionDashboardService` incorpora las filas objetivo del plan
  octubre+ al bloque existente de Delegaciones cuando están persistidas. Las
  filas sin atribución económica verificable quedan `pending_source`, con
  `total_bruto` y `total_final` nulos; no se presentan como cero ni como
  definitivas. Septiembre y meses anteriores conservan el camino histórico.
- `CommercialCommissionSourceReadinessService` bloquea el ámbito delegations
  desde octubre si falta la tabla, no hay objetivos o no hay exactamente 34.
- Pendiente: conectar las operaciones, equipos, reseñas, exportación/API y
  resolución manual a este payload; esta entrega no inventa campos Salesforce
  para tienda física de compra ni fecha real de contratación/reincorporación.
- Verificación: `git diff --check` pendiente de ejecutar tras este cambio; PHP y
  PHPUnit dependen de CI porque no hay runtime PHP local disponible.

## Corrección de CI posterior (2026-11-19)

- Pint reportó `unary_operator_spaces` en el importador de objetivos; se
  restauró la convención existente del repositorio (`! is_file` y
  `! ctype_digit`).
- El validador documental remoto requiere que la descripción de la PR declare
  explícitamente `Docs-Outside-Paths` como JSON válido para las rutas nuevas
  que no tienen mapa automático, junto con razón y evidencias. La descripción
  de PR debe actualizarse antes de declarar el check documental verde; no se
  modifica el validador para ocultar esa obligación.
## 2026-11-19 — PR #159: revisión sénior de filtros, rankings y métricas

- Rama: `feature/campanas-ux-rankings-filtros-20261119`; se continuó sobre la PR existente, sin crear rama, PR, merge ni despliegue.
- Correcciones: el control de rankings se etiqueta `Filtro`; los seis rankings obligatorios se reinyectan al leer preferencias persistidas y no pueden desmarcarse; los rankings porcentuales descartan valores `null`; `formatDate(null|undefined|'')` devuelve `-`; el aviso `periodGuidance` queda inmediatamente encima de la comparativa por plataforma; se retira `bindDrawer()` de la inicialización activa; las preferencias antiguas fuerzan `cost_per_lead` y `cost_per_opportunity`, y Venta muestra ambas tarjetas de coste.
- Diagnóstico: cuando la respuesta no aporta datos útiles, `renderDiagnostics` oculta `diagnosticsOpen`; no se fabrican fechas. La fecha fin de campaña sigue procediendo del campo `campaign_end_date` de las métricas de plataforma y la última fecha con inversión se calcula como el máximo `metric_date` con gasto positivo en el backend existente.
- Intereses: se conserva la separación de disponibilidad; cuando la respuesta acredita atribución/Interests, el frontend mantiene la KPI y los costes; en modo solo plataforma siguen bloqueados para no presentar una inferencia como dato.
- Base de datos, atribuciones persistidas, sincronizadores, reglas económicas, permisos y configuración: sin cambios.
- Pruebas: `node --test tests/js/campaign-presentation.test.mjs` (47/47), `node --check resources/js/reports/campaigns-dashboard.js` y `git diff --check` correctos. PHP/Composer/npm no están disponibles en el entorno local; el build y PHPUnit quedan pendientes de CI.
- Riesgo pendiente: no fue posible ejecutar localmente Laravel/PHP ni confirmar el check remoto hasta publicar el commit; la validación de datos reales de producción sigue fuera de alcance.
## 2026-11-19 — PR #159: validación final de diagnóstico, Interests, rankings y fechas

- Rama/PR: se continuó exclusivamente en `feature/campanas-ux-rankings-filtros-20261119` / PR #159. No se creó rama, no hubo merge, despliegue, backfill ni sincronización masiva.
- Cambios: fondo `#ffffff` opaco para el panel de diagnóstico; nueva detección de evidencia útil (fechas reales, contadores positivos o estado/fecha de ejecución), ocultando el botón cuando solo hay propiedades nulas/cero; fechas `null`, `undefined`, vacías, `0` y `'0'` muestran `-`; pruebas para fecha válida; pruebas de los seis rankings con valores completos y descarte de porcentajes nulos.
- Interests: se verificaron los tres contratos del payload. `platform_independent_only` mantiene `platformOnlyMode` y guiones; `period_mode=interest_pivot` habilita la KPI acreditada; `operational_provisional` requiere simultáneamente `interest_dependent.available` y `attribution.available`. No se alteran atribuciones, conversiones Ads, persistencia ni reglas económicas.
- Procedencia: `last_spend_date` continúa siendo `MAX(metric_date)` con gasto positivo; `campaign_end_date` continúa procediendo del campo homónimo de `campaign_platform_daily_metrics`. No se añadió fallback temporal ni fecha inventada.
- Pruebas: `node --test tests/js/campaign-presentation.test.mjs` (50/50), `node --check resources/js/reports/campaigns-dashboard.js` y `git diff --check` correctos.
- Validación no ejecutable: `npm ci` falló porque `npm` no existe; el build no puede ejecutarse sin Vite; PHP/Composer no están disponibles para PHPUnit/Pint. La URL local `https://informes-app-hrmotor.test/informes/campanas` rechazó la conexión, por lo que no se declara verificación visual real de apertura/cierre, responsive ni permisos.
- Riesgos pendientes: CI debe ejecutar build, PHPUnit y Pint; la inspección con datos reales de producción sigue pendiente y no se sustituyó por datos sintéticos.
## 2026-11-20 — PR #159: ajustes visuales finales de Campañas

- Se trabajó en un worktree aislado desde `origin/feature/campanas-ux-rankings-filtros-20261119`; no se tocaron los artefactos Vite ni el worktree de Comisiones.
- Cambios: se eliminó la presentación de `investmentClosureStatus` y su listener/render innecesario; el cierre económico, bloqueos y advertencias no se modifican. El contexto `all` ya no genera subtítulo redundante. `campaign_end_date` se retiró de `platformColumns` y `columnDefinitions`, por lo que preferencias antiguas la descartan sin alterar el dato de backend. Se sustituyó `public/brand/google-ads-logo.png` por el PNG adjunto del usuario.
- Pruebas: `node --test tests/js/campaign-presentation.test.mjs` (52/52), `node --check resources/js/reports/campaigns-dashboard.js` y `git diff --check` correctos.
- Build: `npm run build` no ejecutable porque Vite no está instalado en el entorno. No se ejecutaron migraciones, sincronizaciones, backfills ni procesos de producción.
- Riesgos pendientes: falta validar visualmente con Herd compilado en un entorno con dependencias frontend instaladas; el fallback textual del logo conserva accesibilidad si la imagen falla.

## 2026-11-23 — PR #159: certificación parcial y filtros de Campañas

- Se mantuvo el trabajo exclusivamente en la PR #159 y en su rama remota; no se
  crearon ramas nuevas, no hubo merge, despliegue, migración, backfill ni
  sincronización.
- La cobertura operativa incompleta ya no elimina globalmente las evidencias de
  Opportunity confirmadas. Las filas acreditadas conservan oportunidades,
  reservas, ventas, importes y costes calculados por los resolvers existentes;
  las filas sin relación válida siguen sin inventar resultados. La disponibilidad
  comercial distingue `available`, `partial` y `unavailable`.
- Se retiró el selector visible de `Origen comercial`; se conserva únicamente el
  estado interno compatible para enlaces operativos autorizados y no se alteran
  las reglas de autorización ni la selección backend. El filtro `Estado` parte
  de `Todas` y su valor vacío no aplica el criterio `active`.
- No se cambiaron atribuciones persistidas, fórmulas económicas, permisos,
  sincronizadores ni cierres.
- Pruebas ejecutadas: `node tests/js/campaign-presentation.test.mjs` (52/52),
  `node --check resources/js/reports/campaigns-dashboard.js` y
  `git diff --check` correctos. PHP/PHPUnit/Pint y el build no pudieron
  ejecutarse en este entorno porque no hay runtime PHP/npm disponible.
- Pendiente: ejecutar en CI la suite Laravel/Pint/build y validar con el dataset
  operativo autorizado que la cobertura parcial y los costes confirmados llegan
  a las tarjetas y comparativas. No se declara esa verificación como realizada.

## 2026-11-23 — PR #159: delimitación del universo comercial operativo

- Se volvió a verificar el HEAD antes del cambio: `a1f4567`.
- `CampaignOperationalAttributionBuilder` conserva el lote completo para las
  filas de auditoría, pero ahora construye primero el subconjunto que tiene
  evidencia de adquisición, matching inequívoco y campaña de plataforma elegible
  (`google_ads` o `meta`). Solo ese subconjunto se envía a
  `opportunitiesForBatch`; por tanto, históricos, no atribuibles y campañas
  excluidas no contaminan `unresolvedRelationships` ni la cobertura comercial.
- No se alteran sincronizadores, matching oficial, atribuciones persistidas,
  permisos, cierres ni runs activos. El caso de las 1.965/46/seis relaciones
  comunicado externamente no se ha asumido como dato local ni como regla.
- La cobertura continúa siendo completa únicamente cuando la evidencia de
  Opportunity está disponible y no quedan relaciones sin resolver dentro del
  universo elegible. Fuera de ese universo no se convierten ausencias normales
  en incidencias Salesforce.
- Verificaciones: revisión de HEAD y diff; tests JS 52/52, `node --check` y
  `git diff --check` deberán mantenerse en CI junto con PHPUnit/Pint/build.
  PHPUnit, Pint y build no se ejecutaron localmente por ausencia de PHP/npm.
- Pendiente explícito: ejecutar la suite Feature de atribución con fixtures de
  históricos fuera de período, UTM sin campaña acreditada, relación contradictoria
  y duplicidad. No se declara esa cobertura de pruebas como verificada localmente.

## 2026-11-23 — PR #159: revisión del contrato de agregación

- Revisión del HEAD `5280a210`: `mergeRows()` no conserva `opportunity_key`,
  porque su contrato es una fila agregada por campaña. La detección anterior
  basada en ese campo podía clasificar una respuesta parcial válida como no
  disponible.
- Corrección mínima: la disponibilidad parcial se determina solo mediante
  contadores comerciales materializados por relaciones verificadas
  (`opportunities`, `reservations`, `sales`, `purchases` o
  `appraisals_generated` positivos). No se usan UTM ni la mera existencia de
  una fila.
- El aviso público distingue ahora resultados confirmados con cobertura
  incompleta de ausencia total de relaciones confirmadas; no se combinan los
  mensajes de “disponible” y “todo bloqueado”.
- Tests JS ejecutados: 52/52. No hay `vendor`, `node_modules`, PHP, Composer ni
  npm disponibles en este worktree; PHPUnit, Pint y build quedan sin ejecutar y
  se mantienen como pendientes verificables de CI.

## 2026-11-24 — PR #159: regresiones PHP de CampaignDashboardTest

- Se verificó el HEAD `0034b5e898a84ee81c3a2c90be9aa1723cfbfd1b` antes de editar.
- La expectativa del drawer avanzado y la selección `active` eran contratos
  visuales obsoletos. La prueba ahora verifica que el drawer no se restaura,
  que `Todas` es la opción seleccionada y que el origen permanece como input
  interno no visible.
- La causa de los dos `operations:run` con exit code 1 era la allowlist
  `operations.scheduled_task_keys`: `OperationalTaskService` reclama con origen
  `scheduler`, pero los tests solo activaban `campaign_current_status.enabled`.
  El fixture declara explícitamente la tarea `campaigns-sync-current-status`;
  no se relajan controles ni se cambia la configuración productiva. Los
  `Http::fake` siguen interceptando Meta y no se añade Google al escenario.
- Pendiente de ejecución en Herd/Codex con dependencias: los tres tests, toda
  `CampaignDashboardTest`, `CampaignOperationalAttributionTest`, PHPUnit,
  Pint y build. Este worktree no contiene PHP, Composer, `vendor`, npm ni
  `node_modules`, por lo que no se declaran esos resultados como ejecutados.

## 2026-11-24 — PR #159: alineación final del contrato visual

- Se verificó el HEAD `fd8d43e4b875eda72b8afd6b70d02a4a82e4552d` antes del cambio.
- `campaignNameChecklist`, `campaignNamesSelectAll`, `campaignNamesClear` y
  `advancedFiltersApply` no existen en la vista vigente. Las expectativas PHP
  ahora comprueban explícitamente su ausencia y mantienen las comprobaciones de
  búsqueda, filtros visibles, rankings y comparativa.
- Se retiró de la inicialización activa la carga y serialización de selecciones
  antiguas de nombres de campaña. Así, una preferencia persistida de una UI
  eliminada no introduce un filtro invisible; no se modifican los filtros
  visibles ni el contrato backend de datos.
- JavaScript ejecutado: 52/52; `node --check` y `git diff --check` correctos.
- PHPUnit, Pint y build siguen pendientes por falta de PHP/npm accesibles en
  este entorno; no se declaran como ejecutados.

## 2026-11-24 — PR #159: aserciones visuales finales

- Se verificó el HEAD `68e526f3f4235bb0565cb2d71b1137b50931963c` antes de editar.
- `campaign-detail-toggle` no existe en el JavaScript vigente y no representa
  una funcionalidad perdida. La prueba deja de exigirlo y comprueba el contrato
  actual `data-table-type`, manteniendo las aserciones reales de gráficos,
  etiquetas de línea, icono de puntos, filtros y rankings.
- No se restauraron controles antiguos ni se modificaron sincronizadores,
  cierres, atribuciones ni disponibilidad comercial.
- Validación local disponible: `node --check`, tests JavaScript y
  `git diff --check`. PHPUnit, Pint y build deben repetirse en Herd/Codex con
  las dependencias accesibles; no se declaran aquí como ejecutados.

## Fuentes confirmadas de compra física (2026-11-19)

- La sincronización de oportunidades solicita y persiste la fuente confirmada
  por Dirección: `OPP_BUS_Tasacion__c`,
  `OPP_BUS_Tasacion__r.TAS_BUS_Delegacion_de_compra__c` y
  `Delegacion_de_la_tasacion__c`.
- Se añadió una migración aditiva con índices para el identificador de
  tasación, el ID de delegación física y su nombre. El modelo y las columnas
  de selección del dashboard quedan alineados.
- La identidad de compra debe deduplicarse por `purchase_appraisal_id`; no se
  debe sustituir por matrícula, propietario, tienda de entrega ni Product2.
- Pendiente de cerrar: conectar esta atribución al productor de filas del plan
  nuevo, incorporar el importador de fechas RR. HH. y aplicar la exención de
  penalizaciones ordinarias en las rutas individuales de comercial/tasador con
  historial de jefe verificado.

## Deduplicación, RR. HH. y exención individual (2026-11-19)

- Desde octubre, `resolvePurchaseCommissionDetails()` no vuelve a contabilizar
  una compra cuyo `purchase_appraisal_id` ya fue usada en el periodo. La regla
  no altera los meses anteriores y utiliza la tasación, no matrícula ni vehículo.
- Añadidos `hr_employment_dates`, `HrEmploymentDate` y el comando
  `commissions:import-hr-employment-dates`. El importador valida identidad,
  fecha, duplicados, referencia y funciona en dry-run; nunca lee
  `User.CreatedDate`.
- Añadido `StoreManagerIndividualExemptionService`, conectado al resumen de
  comerciales desde octubre para IDs de jefe verificados por historial. Pone a
  cero únicamente penalizaciones ordinarias, conserva incentivos positivos y
  mantiene el importe de cancelaciones financieras exactamente una vez.

## Integración del plan de octubre (2026-11-19)

- El dashboard calcula ahora los KPI de entregas y compras por tienda con los
  objetivos persistidos; las compras se agrupan por `purchase_appraisal_id`.
  Las colisiones entre tiendas quedan como incidencia pendiente y no producen
  un importe económico inventado.
- La exención de jefe se resuelve con todos los historiales verificados que
  cubren el mes, incluso cuando el jefe no tiene operaciones propias en ese
  periodo; ya no depende de que aparezca como propietario de una oportunidad.
- Se corrigió el formato Pint del importador de objetivos. La validación local
  incluye `git diff --check`, Pint y `artisan test --filter=StoreManagerCommission`
  con 11 pruebas, 30 aserciones y resultado correcto. GitHub Actions confirma
  además `CI / test`, `CI / october-provisional-mariadb` y `Documentation
  integrity / docs-integrity` en verde.

## Corrección final de defectos económicos de la PR 158 (2026-11-19)

- El KPI de compras físicas del plan octubre+ usa exclusivamente oportunidades
  Tasación/Cambio firmadas en el mes, con `purchase_appraisal_id` y
  `purchase_delegation_name`; no utiliza la tienda de entrega como fallback.
  La deduplicación conserva una sola compra por tasación y deja los conflictos
  como `pending_source`.
- Se normalizan las claves de tienda eliminando el prefijo HR Motor y se
  preservan las variantes auditadas de A Coruña, Málaga y Lliçà de Vall.
- La exención de jefe restaura el descuento ordinario previamente aplicado,
  elimina las penalizaciones ordinarias sin perder incentivos positivos,
  conserva los incentivos de tasador y suma la cancelación financiera una sola
  vez.
- Dos o más jefes demostrados generan alerta de revisión. El promedio de
  reseñas conserva su precisión de origen para evaluar el umbral sin redondeo
  previo.
- El cierre definitivo de Delegaciones desde octubre bloquea filas económicas
  no calculadas o con fuente pendiente. El importador de RR. HH. valida la
  identidad contra `salesforce_users`, fecha calendario, referencia, duplicados
  y periodos definitivos; no usa `User.CreatedDate`.
- Seguridad: no se importan datos sin identidad Salesforce inequívoca ni se
  escriben filas durante el dry-run. No se han incluido credenciales ni datos
  reales.
- Base de datos: no se añade migración en esta corrección; requiere tener
  aplicadas las migraciones existentes de objetivos, historial, campos de
  compra y `hr_employment_dates` antes de usar el flujo.
- Verificación local: Pint completado; `artisan test
  --filter=StoreManagerCommission` pasó (11 pruebas, 30 aserciones); `git
  diff --check` pasó. Las suites de dashboard/cierre deben confirmarse en CI
  si el entorno local no devuelve salida completa.
- Documentación: no fue posible invocar el agente personalizado
  `report_docs_maintainer` en esta sesión; se aplicó el procedimiento de
  revisión documental como fallback del agente principal. La descripción de
  la PR debe conservar un único bloque `Docs-Impact` y `Docs-Matrix-Impact`.
- Pendiente externo: verificar con Salesforce la cobertura real de
  `OPP_BUS_Tasacion__c` y con RR. HH. el fichero autorizado; sin esas
  evidencias el importe permanece pendiente y no se certifica en esta revisión.
  El flujo de aprobación sigue disponible para un snapshot íntegro cuando las
  evidencias pasen sus validaciones.

## Regresión CI y trazabilidad histórica (2026-11-19)

- Se corrigió la exención para restaurar el descuento ordinario únicamente
  cuando la fila contiene evidencia de `prima_total`; una fila sintética que
  ya representa la base positiva no se sobrecompensa. Se conservaron los
  incentivos positivos y la cancelación financiera única.
- La alerta de dos responsables se aplica únicamente desde octubre de 2026.
  Julio-septiembre mantienen el umbral histórico de más de dos responsables.
  La misma vigencia se refleja en readiness, cierre, proyección de auditoría y
  vista Blade.
- Las oportunidades Tasación/Cambio incompletas ya no desaparecen: se
  registran como incidencias de fuente y dejan la fila pendiente. También se
  registra una incidencia si la delegación física no corresponde a una tienda
  objetivo del periodo.
- Se completaron las claves ausentes que la plantilla histórica consultaba en
  las filas nuevas con valores nulos explícitos; no se convierten estados
  pendientes en importes cero.
- Verificación: los dos fallos auditados pasan (19 pruebas, 69 aserciones),
  Pint sobre los archivos de la corrección y `git diff --check` correctos.

## Regresión SourceReadiness histórica (2026-11-19)

- `CommercialCommissionSourceReadinessService` conserva ahora las alertas
  históricas legítimas de julio-septiembre cuando hay más de dos responsables.
  Esas advertencias siguen siendo informativas; desde octubre las alertas de
  dos o más responsables permanecen bloqueantes para el plan nuevo.
- Verificación focalizada: 47 pruebas pasadas y 149 aserciones incluyendo
  SourceReadiness, evolución de gobierno y exención individual.
- La liquidación completa de equipo, antigüedad y reseñas del plan nuevo sigue
  requiriendo la integración de sus fuentes verificables; no se presenta un
  total parcial como definitivo.

## Liquidación económica integral de jefes (2026-11-19)

- `buildStoreManagerProvisionalRows()` conecta ahora entregas y compras con
  reseñas de tienda, responsables históricos, equipo operativo, incentivos
  individuales, financiación, garantías y penalización única de antigüedad.
  El total usa `StoreManagerCommissionPlanCalculator::finalTotal()` y queda
  nulo si cualquier componente obligatorio carece de evidencia.
- Las filas nuevas incluyen estados, subtotales, responsables, referencias de
  fuente e incidencias; las compras incompletas, las compras de tienda no
  objetivo y las tiendas de entrega sin valor bloquean la liquidación. Una
  `delivery_store` no vacía pero no objetivo aún queda como discrepancia de
  atribución sin incidencia específica. La vista de octubre usa una tabla
  específica y no presenta columnas históricas de rentabilidad.
- El cálculo consulta `hr_employment_dates` para la última fecha aplicable y
  nunca `User.CreatedDate`. El importador exige correspondencia inequívoca,
  permite registrar `--imported-by`, mantiene dry-run y protege todos los
  cierres definitivos afectados desde la fecha laboral.
- Verificación local: Pint y 58 pruebas focalizadas, 179 aserciones, correctas;
  `git diff --check` correcto. El plan permanece provisional hasta disponer de
  evidencias Salesforce/RR. HH. y resolver responsables o fuentes pendientes.

## Auditoría económica correctiva (2026-11-19)

- El mínimo de financiación individual usa `financial_commission`, que es la
  persistencia de `Comisi_n_Financiera__c`; el capital `importe_financiado` ya
  no participa en ese umbral. Los importes financieros o de garantías nulos
  mantienen el componente pendiente.
- Los empleados verificados como jefes quedan exentos de la penalización de
  antigüedad incluso sin fecha laboral; los comerciales ordinarios requieren
  la última fecha RR. HH. y la consulta se ejecuta por lote para evitar N+1.
- Se validan zonas desconocidas como incidencia, la coherencia del payload de
  reseñas y los campos de estado/fecha que consume readiness.
- La integridad de aprobación verifica 34 filas, todos los componentes,
  subtotales numéricos y la conciliación matemática del total; un snapshot con
  estado `calculated` pero desglose parcial o contradictorio se rechaza.
- Se añadió `tests/Feature/StoreManagerSettlementIntegrationTest.php` con
  liquidación sintética de 630 EUR, validación del campo financiero,
  exención de jefe sin RR. HH. y rechazo de snapshot inconsistente.
- Verificación local de esta iteración: 45 pruebas y 132 aserciones correctas,
  Pint correcto y `git diff --check` correcto. No se importaron datos reales ni
  se modificaron Salesforce o cierres definitivos.

## Corrección final de atribución y roster (2026-11-19)

- Las compras nuevas se deduplican por `purchase_appraisal_id` y ahora se
  rechazan como pendientes cuando cambian el ID de delegación física, el
  nombre asociado, el ID y nombre normalizados, o cuando la misma tasación
  aparece firmada en meses diferentes. Las entregas sin tienda verificable
  siguen generando incidencia y no se cuentan silenciosamente.
- Se añadió el roster histórico `store_manager_commission_roster_members`,
  con periodo, identidad Salesforce, procedencia, referencia y verificación.
  `StoreManagerTeamRosterService` lo resuelve por lote; si falta la evidencia,
  el dashboard conserva el desglose provisional pero no certifica el total.
  Los miembros acreditados sin entregas sí aparecen con sus componentes cero
  verificables.
- El importador de RR. HH. mantiene el modo dry-run y exige `--imported-by`
  cuando se solicita escritura, evitando filas sin actor auditado.
- La interfaz de octubre y el XLSX de delegaciones exponen el desglose de
  equipo, estado del roster, reseñas, incidencias y `Pendiente` para importes
  nulos; no reutilizan los agregados económicos históricos del plan nuevo.
- Verificación focalizada posterior: 122 pruebas, 833 aserciones correctas en
  dashboard, readiness, cierres, evidencia e integración; Pint correcto.
  Pendiente externo: cargar evidencia real de adscripción histórica y revisar
  los conflictos de `OPP_BUS_Tasacion__c`; no se importaron datos reales ni se
  aprobaron comisiones.

## Readiness y validación final (2026-11-19)

- `CommercialCommissionSourceReadinessService` acepta `calculated` únicamente
  para filas `october_2026`; el cierre continúa exigiendo el contrato completo
  y no trata `calculated` como certificación.
- Se añadieron pruebas de importación RR. HH. para dry-run, actor obligatorio,
  identidad única y protección de un periodo definitivo. La prueba local de
  readiness queda en 29 pruebas y 81 aserciones; el conjunto focalizado previo
  a las pruebas adicionales quedó en 126 pruebas y 841 aserciones.
- La suite completa local no produjo un resumen: el runner agotó su límite de
  ejecución de 120 segundos dentro de una consulta de un test de monitorización
  operativo, después de ejecutar otros tests; no se observó un fallo funcional
  de esta intervención. CI sigue siendo la validación completa, especialmente
  MariaDB. El validador documental local no pudo ejecutarse porque el entorno
  no tiene un intérprete Python utilizable; se revisó el contrato documental y
  la descripción de PR debe usar un único bloque `Docs-Impact`.

## Correcciones de auditoría y validación final (2026-11-19)

- El modelo `CommercialCommissionRosterMember` declara explícitamente la tabla
  `store_manager_commission_roster_members`; se corrigió la discrepancia entre
  la convención Eloquent y el nombre de la migración.
- El validador documental asigna explícitamente `ImportHrEmploymentDates.php` a
  `commissions`, con cobertura en la guía y prueba de infraestructura. No se
  utiliza una excepción `Docs-Outside-*` para una ruta que alimenta evidencia
  de liquidaciones.
- Verificación local final antes de publicar: 137 pruebas y 875 aserciones
  correctas en la batería focalizada; los 11 tests de integración nuevos del
  dashboard y del importador de RR. HH. pasan con 47 aserciones.
- La sintaxis PHP, Pint y `git diff --check` deben repetirse tras el último
  ajuste antes de publicar.

## Operaciones compartidas y validación de fuentes (2026-11-19)

- Las entregas compartidas se cuentan una sola vez en el volumen físico de la
  tienda y se incorporan al desglose del propietario primario y del miembro
  secundario acreditado. No aportan incentivos económicos individuales:
  financiación y garantías solo usan operaciones individuales dentro de la
  vigencia acreditada; una penalización puede derivarse del componente
  individual no alcanzado, pero no atribuye economía a la operación compartida.
- El importador de RR. HH. valida la identidad local, exige `--imported-by` para
  escritura y protege los cierres definitivos afectados. No se cargaron datos
  reales.
- Se añadieron pruebas de reseñas para cero confirmado, payload contradictorio
  y precisión 3,995; también se cubren miembro solo compartido, zona
  desconocida, correo inválido y duplicado de identidad/fecha.
- En la revisión intermedia anterior a `7179017` no estaba identificado un
  cargador de roster. El HEAD actual sí incorpora
  `commissions:import-store-manager-roster` y
  `StoreManagerTeamRosterEvidenceService`: valida el CSV sin escribir por
  defecto; `--apply` exige `--imported-by`, es idempotente para la misma
  evidencia, rechaza conflictos de cobertura y protege periodos definitivos.
  La fuente externa autorizada y una ejecución productiva siguen sin estar
  acreditadas.

## Revisión documental PR 158 — comisiones de jefes de tienda (2026-11-19)

- Alcance comprobado: `main...HEAD` con base
  `2b62ee2f471ebf92ab8210c6d6e67370c264ad2f` y HEAD funcional actual
  `7179017320da2a1fde4d5b9111643274bbf9b6ee`, además del diff documental de
  trabajo. El commit actual ya incluye el modelo, migración, servicio,
  comando y tests de roster que antes estaban sin rastrear. Solo se modificó
  documentación durante esta revisión; no se ejecutaron sincronizaciones ni
  consultas Salesforce o de base de datos.
- Documentación actualizada por esta revisión: `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/decisiones-negocio-pendientes.md`, `docs/ai/PROJECT_CONTEXT.md` y este
  `HANDOFF.md`. La matriz conserva el plan como evidencia focal con estado
  `discrepancia/pendiente`, no como ficha KPI verificada.
- Evidencia contrastada: `SalesforceOpportunitySyncService::saveRecord()` para
  el mapeo API→réplica; `EligibleDeliveryOpportunityQuery` y
  `CommercialCommissionDashboardService` para fechas, universo, filtros,
  deduplicación y fórmulas; `StoreManagerTeamRosterService`,
  `StoreManagerTeamRosterEvidenceService`,
  `ImportStoreManagerCommissionRoster` y la migración/modelo de roster;
  `ImportHrEmploymentDates` y `hr_employment_dates`; el endpoint interno de
  reseñas y su servicio; `CommercialCommissionClosureService` y
  `storeManagerCommissionSheet()` para snapshot, aprobación y exportación; y
  los tests focalizados nuevos, incluido
  `StoreManagerTeamRosterEvidenceImportTest`.
- Discrepancias no resueltas: aunque el HEAD ya incorpora el importador
  auditable de `store_manager_commission_roster_members`, no se acreditó la
  fuente externa autorizada ni una ejecución productiva; una `delivery_store`
  no vacía y no objetivo queda fuera del agrupado sin incidencia específica; y
  el código sí permite aprobar un snapshot íntegro, por lo que la documentación
  ya no lo describe como una prohibición permanente.
- Contrato Docs-Impact: el cambio funcional exige `Docs-Impact: updated` y
  `Docs-Matrix-Impact: updated`, con `Docs-Scope: commissions` y evidencia de
  las rutas funcionales de Comisiones, importación RR. HH., modelo/migración y
  vista/exportación. El cuerpo real de la PR no está disponible en esta sesión;
  por ello el contrato no pudo validarse contra la descripción publicada. Debe
  existir un único bloque estructurado y el HEAD final debe incluir también los
  archivos no rastreados relevantes.
- Fallback: el agente personalizado `report_docs_maintainer` no pudo invocarse
  desde esta sesión; esta revisión se realizó directamente siguiendo
  `docs/guia-mantenimiento-documental.md`. No debe afirmarse delegación.
- Validación documental: `python` no pudo iniciarse en Windows y `py` no está
  instalado; no se pudo ejecutar `scripts/check_documentation_integrity.py` ni
  la suite de `tests/documentation`. No se ejecutaron pruebas PHP durante esta
  revisión. Sí se ejecutaron `git diff --check` y una comprobación local de
  enlaces Markdown relativos, ambos sin incidencias. Queda ejecutar el
  validador con el SHA final y el cuerpo real de la PR.

## Revisión documental del diff completo de PR 158 y trabajo pendiente (2026-11-20)

- Alcance contrastado: diff completo `d12a592f66e63b3b5776aed0fd949c48acda9512..7179017320da2a1fde4d5b9111643274bbf9b6ee` y diff adicional `7179017320da2a1fde4d5b9111643274bbf9b6ee..working tree`. El árbol de trabajo ya contenía cambios funcionales ajenos; se preservaron y no se modificaron PHP, Blade, JavaScript, tests, migraciones ni datos. El agente personalizado `report_docs_maintainer` no pudo invocarse: fallback ejecutado por el agente principal.
- Informes y superficies afectadas: el informe de **Comisiones**, pestaña **Delegaciones**, plan `october_2026`; rutas funcionales contrastadas `GET /informes/comisiones-comerciales/` y `GET /informes/comisiones-comerciales/export/comisiones.xlsx`, además de las acciones existentes de cierre `data/closure`, `closure/prepare`, `closure/approve` y `closure/reopen`. El archivo de rutas no cambia en el diff; cambian el payload, la tabla Blade, la hoja XLSX y la validación del snapshot que consumen esas acciones.
- Evidencia revisada: `SalesforceOpportunitySyncService::saveRecord()` y su SOQL para el mapeo API→réplica; `EligibleDeliveryOpportunityQuery` y `CommercialCommissionDashboardService` para fecha, universo, filtros, tasaciones elegibles, deduplicación, operaciones compartidas y vigencia por operación; `StoreManagerTeamRosterService`/`StoreManagerTeamRosterEvidenceService` para roster, conflictos e importación; `CommercialCommissionDelegationReviewsService` para payload y caché; `CommercialCommissionClosureService` para snapshots, objetivos congelados, subtotales por usuario y aprobación; `CommercialCommissionDashboardController::storeManagerCommissionSheet()` y la vista de Comisiones para presentación/exportación.
- Reglas documentadas: una operación compartida cuenta una vez como volumen físico de tienda y aparece en el desglose de participantes, pero no crea incentivo, financiación ni garantías individuales; la penalización puede derivarse del mínimo individual no alcanzado, sin atribuir economía adicional a la operación compartida. La cobertura del roster se aplica a la fecha de cada operación mediante `[coverage_from, coverage_to)` y los solapamientos contradictorios del mismo usuario/mes bloquean; las compras solo cuentan si la tasación es elegible y tiene identidad física completa; el snapshot conserva objetivos/fuente, 34 claves de tienda en octubre, contadores, componentes y `team_subtotals` por Salesforce User ID; la aprobación recalcula/contrasta coherencia matemática sin sustituir el snapshot.
- Importación y reseñas: `commissions:import-store-manager-roster` valida sin escribir por defecto; `--dry-run` explicita ese modo y `--apply` requiere `--imported-by`, que queda guardado como actor de importación. Se documentaron validación de identidad, procedencia, cobertura, duplicados, conflictos, atomicidad e inmutabilidad de periodos definitivos. El endpoint de reseñas distingue cero confirmado (`0` + media nula), payload contradictorio, media fuera de `0..5`, errores y caducidad; conserva precisión como `3.995` hasta aplicar el umbral.
- Presentación y auditoría: la UI de Delegaciones y la hoja XLSX exponen `Entregas físicas`, `Entregas individuales`, `Compartidas`, miembros, desglose individual/compartido, subtotales, estado e incidencias; los importes no numéricos se muestran como `Pendiente`. La aprobación rechaza filas sin objetivos/fuente congelados, subtotales por usuario conciliados o contadores físicos incoherentes.
- Documentación modificada focalmente: `docs/informe-comisiones.md`, `docs/Calculo_comisiones_comerciales.txt`, `docs/matriz-trazabilidad-kpi.md`, `docs/decisiones-negocio-pendientes.md`, `docs/ai/HANDOFF.md`, `docs/ai/PROJECT_CONTEXT.md` y `docs/ai/DECISIONS.md`. Se conservaron las modificaciones documentales previas y la historia del handoff; no se editaron `docs/guia-mantenimiento-documental.md` ni documentos de otros informes.
- Discrepancias no resueltas: no se acreditó la fuente externa autorizada del roster, una ejecución productiva del importador ni datos de Salesforce/producción; una `delivery_store` no vacía que no coincide con objetivo queda fuera del agrupado sin incidencia localizada; la fuente/procedencia del CSV de objetivos permanece administrativa y su importador usa `--write` sin actor `imported_by`; la identidad física final de Tasación/Cambio y las evidencias RR. HH. siguen pendientes. El cuerpo publicado de la PR 158 no está disponible en esta sesión, por lo que no se pudo validar su bloque `Docs-Impact` contra la descripción real.
- Validación: no se ejecutaron sincronizaciones, consultas Salesforce/base de datos ni pruebas PHP. `git diff --check` y la comprobación local de enlaces Markdown relativos terminaron correctamente (`markdown-relative-links: OK`). El runtime no dispone de un intérprete Python utilizable (`python.exe` de WindowsApps no inicia; `py` y `python3` no están disponibles), por lo que `scripts/check_documentation_integrity.py` y `tests/documentation` no pudieron ejecutarse; además no se dispone del archivo con el cuerpo real de la PR para completar su contrato.

## Implementación y verificación local de PR 158 en worktree de Comisiones (2026-11-20)

- Alcance de esta ejecución: se mantuvo la rama `work/comisiones-20261120` en
  `C:\Users\Usuario\Herd\informes-app-hrmotor-comisiones`; no se tocó el
  worktree padre, Campañas, otra rama ni ningún worktree adicional. Los siete
  documentos que ya estaban modificados sin commit se conservaron y se revisó
  su relación con Comisiones antes de trabajar.
- Implementación: el dashboard separa volumen físico, entregas individuales y
  compartidas; las operaciones compartidas aparecen en el desglose físico de
  ambos participantes, pero solo las individuales alimentan la economía
  individual. La vigencia del roster se aplica a cada `cv_signed_date`, los
  solapamientos entre tiendas bloquean la atribución y las tasaciones solo
  detectan repeticiones intermensuales dentro de `Tasación`/`Cambio`. Las
  reseñas incoherentes o fuera de rango quedan pendientes; una operación sin
  propietario Salesforce verificable queda identificada como incidencia. El snapshot de
  Delegaciones valida objetivos congelados, claves, contadores, componentes,
  subtotales por usuario y total conciliado antes de aprobar.
- Archivos funcionales modificados: `app/Console/Commands/ImportStoreManagerCommissionRoster.php`,
  `app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php`,
  `app/Models/CommercialCommissionRosterMember.php`,
  `app/Services/Reports/CommercialCommissions/CommercialCommissionClosureService.php`,
  `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`,
  `app/Services/Reports/CommercialCommissions/StoreManagerTeamRosterEvidenceService.php`,
  `app/Services/Reports/CommercialCommissions/StoreManagerTeamRosterService.php`,
  `resources/views/reports/commercial-commissions/index.blade.php`,
  `tests/Feature/StoreManagerSettlementIntegrationTest.php` y
  `tests/Feature/StoreManagerTeamRosterEvidenceImportTest.php`.
- CI: `.github/workflows/ci.yml` añade los dos filtros de Comisiones al job
  `october-provisional-mariadb`; no se modificaron los pasos existentes de
  Interests ni Campañas.
- Base de datos: se añadió
  `database/migrations/2026_11_20_090000_add_imported_by_to_store_manager_commission_roster_members_table.php`
  para auditar el actor/servicio del importador. No se ejecutó la migración ni
  se cargaron datos reales.
- Seguridad y fiabilidad: el importador valida sin escribir por defecto;
  `--apply` exige `--imported-by`, persiste de forma atómica, rechaza identidad
  ambigua, duplicados y solapamientos, no sobrescribe evidencia distinta y
  protege periodos definitivos. El cierre vuelve a conciliar el snapshot
  congelado y no expone secretos ni datos productivos.
- Rendimiento: el roster se resuelve con una consulta mensual y agrupación
  controlada; no se añadieron sincronizaciones, migraciones ejecutadas ni
  llamadas externas. La validación del snapshot trabaja sobre el payload ya
  congelado.
- Verificaciones: `git diff --check` terminó correctamente. Los comandos
  `php artisan test --filter=StoreManagerSettlementIntegrationTest` y
  `php artisan test --filter=StoreManagerTeamRosterEvidenceImportTest` no
  pudieron iniciar porque falta `vendor/autoload.php` y no hay un intérprete
  PHP/lint estable en el entorno; los intentos posteriores de `php -l` tampoco
  encontraron el ejecutable. Tampoco pudieron ejecutarse el validador
  documental ni `tests/documentation`, porque `python`, `python3` y `py` no
  están disponibles. No se deben interpretar estas verificaciones bloqueadas
  como una suite verde.
- Primer CI del SHA `8e4dca1c` ejecutó 1.817 pruebas y 16.206 aserciones; la
  documentación pasó y fallaron únicamente dos expectativas nuevas que
  confundían el campo positivo `penalty` con el subtotal negativo resultante.
  Se corrigieron esas aserciones para exigir `penalty = 100.0` y
  `subtotal = -100.0`; el mismo ajuste queda cubierto para SQLite y MariaDB.
- Revalidación del SHA `97745cbd`: `CI / test`,
  `CI / october-provisional-mariadb` y `Documentation integrity / docs-integrity`
  terminaron correctamente. La PR permanece abierta y en draft; no se hizo
  merge, despliegue, aprobación económica ni importación real.
- Documentación: `Docs-Impact: updated`, `Docs-Matrix-Impact: updated` y
  `Docs-Scope: commissions`. El agente `report_docs_maintainer` sí fue
  invocado con el diff funcional, pero no devolvió un resultado utilizable tras
  varias esperas y fue cerrado; el agente principal aplicó y revisó el
  procedimiento documental como fallback, sin atribuirle cambios ni revisión.
- Acciones pendientes: instalar/restaurar dependencias de desarrollo, ejecutar
  migraciones solo con autorización, repetir lint/Pint, pruebas focalizadas y
  suite completa, ejecutar el validador documental, revisar el diff final y
  solo después decidir sobre commit/PR. En esta sesión no se hizo commit, push,
  merge, sincronización, despliegue ni importación real.

## Correcciones residuales de integridad económica PR 158 (2026-11-23)

- Alcance: se mantuvo exclusivamente el worktree
  `C:\Users\Usuario\Herd\informes-app-hrmotor-comisiones`, en la rama local
  `work/comisiones-20261120`. El commit funcional `1abb3aa` se publicó por
  fast-forward en el head `codex/store-manager-commissions-october-2026` del
  PR 158; el PR continúa abierto, en draft y sin conflictos. No se tocó el
  worktree padre, Campañas, otra rama, migraciones ejecutadas, sincronizaciones,
  despliegues ni datos reales.
- Cambios funcionales: `CommercialCommissionDashboardService` ahora conserva
  incidencias con ID Salesforce y valor original para tiendas de entrega
  desconocidas o ambiguas, sin atribuirlas por propietario ni incluirlas en
  incentivos. La cobertura del roster exige que el intervalo semiabierto
  contenga el día completo representado por un `cv_signed_date` DATE-only;
  una entrada intradía no cubre su propio día sin hora de firma exacta.
- Identidad y auditoría: la evidencia de roster exige exactamente una
  identidad local `SalesforceUser` con nombre verificable y coincidente. La
  resolución del dashboard vuelve a marcar como pendiente cualquier evidencia
  histórica que carezca de esa identidad. `--imported-by` ya no acepta texto
  libre: para `--apply` debe ser `report-user:<id>` de un `ReportUser` activo
  con rol admin, director o auditor de comisiones; `recorded_by` sigue siendo
  el actor consignado en la evidencia original.
- Objetivos y snapshot: el dashboard congela objetivos, claves, nombres,
  zonas, valores y procedencia. La aprobación contrasta el contenido con la
  tabla autorizada del mes y, para octubre, con el CSV versionado y su SHA-256,
  exigiendo 34 tiendas y totales 907/499. Los meses futuros usan el conjunto
  persistido específico del periodo sin imponer 34 tiendas; la readiness de
  octubre conserva el contrato 34.
- Archivos modificados: `app/Console/Commands/ImportStoreManagerCommissionRoster.php`,
  `app/Services/Reports/CommercialCommissions/CommercialCommissionClosureService.php`,
  `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`,
  `app/Services/Reports/CommercialCommissions/CommercialCommissionSourceReadinessService.php`,
  `app/Services/Reports/CommercialCommissions/StoreManagerCommissionTargetService.php`,
  `app/Services/Reports/CommercialCommissions/StoreManagerTeamRosterEvidenceService.php`,
  `app/Services/Reports/CommercialCommissions/StoreManagerTeamRosterService.php`,
  `tests/Feature/StoreManagerSettlementIntegrationTest.php` y
  `tests/Feature/StoreManagerTeamRosterEvidenceImportTest.php`. Este bloque
  documental añade únicamente esta entrada; los siete documentos modificados
  previamente se conservaron.
- Base de datos/configuración: no se añadieron tablas, columnas, migraciones ni
  variables de entorno. No se ejecutaron comandos de migración ni importación.
- Seguridad: se evita atribución silenciosa de una tienda no autorizada, se
  bloquean identidades Salesforce ausentes/ambiguas y actores de importación no
  verificables, y la aprobación no confía en claves o importes auto-declarados
  por el snapshot.
- Rendimiento: la resolución de identidades Salesforce se hace en una consulta
  por lote para el roster mensual; la validación de objetivos trabaja sobre 34
  filas de referencia y el snapshot ya congelado, sin consultas Salesforce en
  HTTP ni recalcular la liquidación en aprobación.
- Verificaciones locales: `git diff --check` correcto. El entorno local no
  tiene PHP, Composer, `vendor/autoload.php` ni un runtime Python utilizable;
  por ello no se ejecutaron localmente PHPUnit, Pint, lint PHP ni el validador
  documental.
- Verificaciones CI del SHA `1abb3aa`: `CI / test`,
  `CI / october-provisional-mariadb` y `Documentation integrity / docs-integrity`
  terminaron correctamente. Incluyen la suite focalizada, regresiones y la
  comprobación documental. Se añadieron pruebas para tienda desconocida,
  tienda ambigua, identidad Salesforce ausente, actor inválido, límite
  intradía, candidato correcto y snapshots manipulados.
- Riesgos/pendientes: la evidencia externa autorizada del roster y la eventual
  importación productiva siguen pendientes de aportación humana. Antes de usar
  datos reales debe revisarse el diff de la PR y ejecutar los comandos de
  importación solo en modo `--dry-run` en un entorno controlado. No se aprobó
  ninguna liquidación económica.
- Mantenimiento documental: se invocó `report_docs_maintainer` con el diff
  funcional y las referencias exigidas, pero no devolvió un resultado utilizable
  tras dos esperas y se cerró. El agente principal revisó y mantuvo estos
  documentos como fallback, sin atribuir al agente cambios que no realizó.

## Cierre de tres defectos de certificación económica PR 158 (2026-11-23)

- Alcance: se mantuvo exclusivamente el worktree
  `C:\Users\Usuario\Herd\informes-app-hrmotor-comisiones`, en la rama
  `work/comisiones-20261120`. El estado funcional de partida fue
  `908a9729b2078fb911546524a2d41e3e736b5285`; el código quedó en
  `2791d1f797dada633c71652bb446e43509cc7f76` antes de la documentación. No
  se tocó el worktree padre, Campañas, otra rama ni otro worktree.
- Problemas corregidos: octubre falla cerrado si falta o es inválida la
  referencia aprobada de objetivos y no usa la tabla mutable como sustituto;
  la aprobación recalcula las reseñas desde `reviews_count` y
  `reviews_average_rating`, sin redondear antes del umbral, exige el plan
  `october_2026` y rechaza payloads ausentes, contradictorios o manipulados;
  y el historial de responsables exige identidad/cierre verificados y
  cobertura verificada de rotaciones para todo el mes antes de permitir una
  liquidación certificable.
- Archivos funcionales modificados: `app/Services/Reports/CommercialCommissions/CommercialCommissionClosureService.php`,
  `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`,
  `app/Services/Reports/CommercialCommissions/DelegationManagerHistoryResolver.php` y
  `app/Services/Reports/CommercialCommissions/StoreManagerCommissionPlanCalculator.php`.
  Archivos de pruebas: `tests/Feature/StoreManagerSettlementIntegrationTest.php` y
  `tests/Feature/CommissionGovernanceEvolutionTest.php`.
- Documentación modificada: `docs/informe-comisiones.md`,
  `docs/Calculo_comisiones_comerciales.txt`, `docs/matriz-trazabilidad-kpi.md`,
  este `docs/ai/HANDOFF.md` y `docs/ai/DECISIONS.md`. No se actualizó
  `docs/ai/PROJECT_CONTEXT.md` porque no cambió la arquitectura, los módulos
  ni las convenciones generales.
- Decisiones: la referencia de octubre es una fuente controlada independiente
  de los objetivos mutables; el snapshot es una entrada no confiable que debe
  contener y demostrar sus métricas congeladas; y la identidad de cierre y la
  cobertura mensual son ejes verificables separados. Las rotaciones siguen
  generando advertencias según las reglas históricas, pero no habilitan un
  importe cuando la cobertura exigida no está acreditada.
- Base de datos/configuración: no se añadieron tablas, columnas, migraciones,
  variables de entorno ni dependencias. No se ejecutaron migraciones,
  sincronizaciones, imports reales ni despliegues.
- Seguridad y fiabilidad: se eliminaron fallbacks silenciosos para objetivos,
  se evita aceptar ajustes de reseñas auto-declarados y se bloquea la
  atribución económica cuando falta evidencia histórica verificable. La
  aprobación no hace llamadas remotas ni modifica cierres definitivos.
- Rendimiento: la referencia se lee una vez por validación, la fórmula de
  reseñas se comparte con el dashboard y la aprobación trabaja en memoria
  sobre el snapshot; no se añadieron consultas Salesforce ni consultas N+1.
- Reproducción: en `941de10` se reprodujeron los tres defectos con cuatro
  fallos esperados y 1.830 pruebas pasadas. La corrección funcional en
  `2791d1f` pasó `CI / test`, `CI / october-provisional-mariadb` y
  `Documentation integrity / docs-integrity` en el run `45145172467`. La
  documentación quedó publicada en `38ad1eb`; sus checks finales pasaron en
  `CI` run `45148009607` y `Documentation integrity` run `45148009604`.
  Localmente `git diff --check` es correcto; no hay PHP, Composer,
  `vendor/autoload.php` ni un runtime Python utilizable, por lo que PHPUnit,
  Pint, lint PHP y el validador documental no se ejecutaron localmente.
- Mantenimiento documental: se invocó `report_docs_maintainer` con el rango
  base/HEAD y el alcance de Comisiones. El agente dejó actualizados los tres
  documentos funcionales, pero se detuvo antes de completar HANDOFF y el
  validador; el agente principal revisó el diff y completó este registro como
  fallback, sin atribuirle la validación final.
- Contrato de PR: `Docs-Impact: updated`, `Docs-Matrix-Impact: updated`,
  `Docs-Scope: commissions`. El commit documental `38ad1eb8d4dc5c3b33165686807b9e38a1493b6e`
  está publicado en las dos ramas remotas de Comisiones y sus tres checks
  finales están verdes.
- Acciones manuales: revisar el diff completo antes de fusionar, mantener la
  PR en draft y aportar la procedencia empresarial del CSV, la evidencia
  autorizada del roster, la conciliación Salesforce/RR. HH. y cualquier
  validación productiva autorizada. No se aprobó octubre ni ninguna liquidación.
- Riesgos pendientes: sin esas fuentes externas el plan continúa provisional;
  una referencia, reseña, responsable o cobertura incompleta debe permanecer
  pendiente y no convertirse en cero o en importe económico.

## 2026-11-25 — PR #159: validación de automatización operativa

- Se confirmó el HEAD `1422ef5f35828c8e1c799d837fa0481bd06c1a40` antes de la
  validación.
- Corrección aplicada: el lector operativo del dashboard recibe el año derivado
  del período solicitado, no `2026` fijo.
- `CampaignDailyOperationalAutomationTest`: 4/4 pasados.
- `CampaignOperationalAttributionTest`: 13/13 pasados (110 assertions).
- JavaScript: 52/52; `node --check` y `git diff --check` correctos.
- Pint ejecutado sobre `CampaignOperationalAttributionBuilder.php` y aplicado
  sin errores.
- Build pendiente: `npm run build` falló porque Vite no está disponible en
  `node_modules` después de que `npm ci` quedara bloqueado. No se declara el
  build como válido.
- No se ejecutaron sincronizaciones externas, migraciones, runs ni flags de
  producción. La automatización no debe considerarse lista para despliegue
  hasta completar el build y la suite PHP completa en Herd.

## 2026-11-25 — PR #159: cierre adicional de bloqueos P0

- Se verificó el HEAD remoto `a129f0bdebb31b14da995538e9122593080086ec`.
- La selección económica del builder y del dashboard usa el estado real del
  cierre: los meses cerrados requieren snapshot válido y los abiertos requieren
  al menos una plataforma con cobertura disponible. Noviembre cerrado ya no se
  rechaza por una regla especial.
- El frontend genera presets hasta el mes visible actual y admite años
  posteriores; la allowlist operativa sigue siendo la única autorización para
  deep-links operativos. Se eliminó la restricción de año fijo en la lectura de
  fechas.
- El rollback de la migración de versionado es deliberadamente no destructivo:
  no elimina la columna de identidad de runs ni su evidencia histórica.
- JavaScript: 52/52, `node --check` y `git diff --check` correctos. PHPUnit,
  Pint y build siguen pendientes por falta de runtime/dependencias accesibles.

## 2026-11-25 — PR #159: generalización inicial del ciclo operativo mensual

- Se verificó el HEAD remoto `03724cb51fe4826f2b0d11a825d79f16de38c957` antes
  de modificar la automatización.
- Se añadió `CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` como allowlist explícita de
  meses operativos, conservando las banderas históricas de octubre/noviembre y
  el valor por defecto deshabilitado.
- El constructor, la automatización diaria, el proyector de Interests y el
  dashboard aceptan meses configurados; el límite de fecha se calcula por
  calendario y se conserva la regla de no usar el día actual incompleto.
- La publicación automática con cobertura parcial queda protegida por
  `CAMPAIGN_OPERATIONAL_DAILY_ALLOW_PARTIAL_PUBLICATION_ENABLED=false` por
  defecto. No se activa ninguna bandera ni run.
- Frontend: los presets y deep-links operativos aceptan períodos configurados
  sin eliminar la compatibilidad con octubre/noviembre.
- JavaScript: 52/52, `node --check` y `git diff --check` correctos. PHPUnit,
  Pint y build no se ejecutaron por falta de runtime/dependencias accesibles;
  esta entrega no declara producción lista.

## 2026-11-25 — PR #159: calendario económico y versionado de runs

- Se revisó de nuevo el HEAD remoto `5ff0de9421b7d0bc6bc3d7ab4740ec5c3c705686`.
- La selección de plataformas económicas del builder y del dashboard ya no usa
  el número de mes; utiliza el estado real `closed` para leer snapshots y la
  ruta abierta para cobertura diaria acreditada.
- Se añadió la migración aditiva
  `2026_11_25_120000_add_attribution_algorithm_version_to_campaign_operational_runs.php`.
  Los runs nuevos guardan `operational-2026-11.1` y los runs preparados/activos
  solo se reutilizan si coinciden con esa versión. No se ejecutó la migración.
- El calendario frontend acepta años posteriores y períodos autorizados sin
  ampliar la allowlist operativa.
- Verificaciones ejecutadas: `node --check`, JavaScript 52/52 y
  `git diff --check`. PHPUnit, Pint y build siguen pendientes por falta de
  runtime/dependencias accesibles. No se activaron flags ni runs.
# Corrección Contact Center — certificación octubre de 2026

## Resumen de la tarea

- Rama aislada: `codex/fix-contact-center-october-2026-prod`, basada en
  `origin/main` / `d12a592f66e63b3b5776aed0fd949c48acda9512`.
- Causa raíz: desde septiembre el plan roster de Contact Center consultaba la
  réplica `commercial_commission_appointment_evidences` y su readiness exigía
  `commercial_commission_appointment_evidence`, mientras que la sincronización
  verificada de octubre del dataset `leads_dashboard` persiste la evidencia de
  citas en `salesforce_leads`. Por eso las filas existentes no llegaban al
  cálculo y aparecían como evidencia pendiente/sin citas.
- Solución: el plan roster usa el pipeline existente de Leads, con fecha de
  captación en intervalo semiabierto, captador por Salesforce User ID, marca
  telefónica o de tienda, exclusión de eliminados/fusionados y deduplicación por
  Lead Salesforce. La readiness valida que la sincronización no haya degradado
  los campos de cita. Las fórmulas económicas, ventanas, objetivos, cierres y
  snapshots no se han modificado.

## Archivos modificados

- `app/Services/Reports/ContactCenterCommissions/ContactCenterCommissionRosterDashboardService.php`
- `app/Services/Reports/CommercialCommissions/CommercialCommissionSourceReadinessService.php`
- `app/Services/Reports/CommercialCommissions/CommercialCommissionClosureService.php`
- `app/Services/Reports/MonthlyCommercial/Sync/SalesforceMonthlyLeadsSyncService.php`
- `resources/views/reports/commercial-commissions/partials/contact-center-tab.blade.php`
- `tests/Feature/ContactCenterCommissionDashboardTest.php`
- `tests/Unit/SalesforceMonthlyLeadsSyncServiceTest.php`
- `database/migrations/2026_11_24_120000_add_contact_center_appointment_certification_index_to_salesforce_leads.php`
- `scripts/check_documentation_integrity.py`
- `tests/documentation/test_check_documentation_integrity.py`
- `docs/guia-mantenimiento-documental.md`
- `tests/Feature/SalesforceLeadContactCenterAppointmentIndexMigrationTest.php`
- `docs/informe-comisiones.md`
- `docs/matriz-trazabilidad-kpi.md`
- Este handoff.

## Decisiones y base de datos

- Se reutiliza `salesforce:sync-monthly-commercial`; no se crea una
  sincronización paralela ni se cambia el periodo económico.
- Se añade la migración
  `2026_11_24_120000_add_contact_center_appointment_certification_index_to_salesforce_leads.php`,
  que crea un índice compuesto por captador, eliminación, fusión y fecha de cita
  para evitar planes de consulta amplios sobre el volumen de Leads. No es
  redundante con los índices individuales existentes. La migración reutiliza un
  índice equivalente, tolera que su índice nombrado exista tras una ejecución
  parcial y omite de forma segura una creación duplicada; un índice con el mismo
  nombre pero columnas incompatibles produce error. El índice de fecha existente
  sigue cubriendo la consulta de incidencias sin roster. No se ejecuta la
  migración en producción desde esta tarea; tampoco se modifican datos
  productivos, comisiones históricas cerradas ni estados de certificación. Las
  consultas usan filtros SQL, selección de columnas acotada y no hidratan la
  tabla completa.
- El workflow documental exigía Campañas, Intereses y Reservas/Ventas porque el
  prefijo del sincronizador compartido y el token `lead` de la migración
  sobreestimaban sus consumidores. Se añaden entradas exactas en `EXACT` para
  este diff: la metadata de citas y el índice son de Comisiones/Contact Center;
  el modelo general `SalesforceLead` conserva sus dominios de Intereses y
  Campañas. No se modifican documentos ajenos sin impacto funcional.
- Corrección posterior del PR #160: la sentencia MariaDB separa `ADD INDEX`
  de `ALGORITHM=INPLACE, LOCK=NONE` mediante la coma requerida por `ALTER TABLE`.
- La réplica manual de evidencias de citas se conserva para auditoría histórica,
  pero deja de ser la fuente de readiness/cálculo del plan roster desde
  septiembre.
- No cambia la arquitectura general ni se adopta una decisión arquitectónica
  nueva; no se modifican `PROJECT_CONTEXT.md` ni `DECISIONS.md`.

## Seguridad, rendimiento y fiabilidad

- No se alteran autorizaciones, políticas, controles de cierre, aprobación,
  reapertura ni validación de objetivos.
- Se filtran `is_deleted = false` y `salesforce_master_record_id IS NULL`; se
  mantienen las identidades por Salesforce User ID/Lead ID y no se añaden logs
  con PII o payloads.
- La pantalla, snapshot y XLSX siguen usando el mismo payload económico; el XLSX
  resume filas certificables y no se permite si la readiness o los controles
  económicos fallan. Un Lead sin marca es ausencia verificada y produce cero,
  no un importe ficticio; una sincronización degradada bloquea.
- La consulta de citas es única por construcción del dataset, acotada por
  captadores y fechas, y la consulta de incidencias selecciona solo columnas
  necesarias. No se usan `get()` sin filtros sobre `salesforce_leads`.

## Pruebas y verificaciones

- Pest `ContactCenterCommissionDashboardTest`: 16 pruebas, 135 aserciones,
  incluyendo octubre, eliminados/fusionados, cero verificado, sincronización
  incompleta, regresión de meses anteriores y exportación XLSX de octubre.
- Pest `CommercialCommissionSourceReadinessTest|CommercialCommissionDashboardTest`:
  88 pruebas, 589 aserciones.
- Pest `SalesforceMonthlyLeadsSyncServiceTest`: 7 pruebas, 73 aserciones.
- Pest conjunto relevante de Comisiones/Contact Center: 143 pruebas, 1.030
  aserciones.
- Pest `SalesforceLeadContactCenterAppointmentIndexMigrationTest`: 4 pruebas,
  7 aserciones.
- `php artisan migrate:fresh --force --no-interaction` con SQLite en memoria:
  correcto, incluida la migración del índice.
- PHP lint de los cuatro servicios, la migración y los tres tests PHP modificados:
  sin errores de sintaxis.
- Laravel Pint en modo `--test` sobre los PHP modificados: correcto.
- `git diff --check`: correcto en el diff final.
- El validador y las pruebas documentales no se pudieron ejecutar localmente:
  Windows solo expone el alias de Microsoft Store y no hay intérprete Python
  disponible; el cambio de mapeo y su prueba quedan para CI.
- MariaDB 11 no se pudo ejecutar localmente porque Docker Desktop no tenía el
  daemon disponible; la comprobación equivalente queda en el workflow
  `october-provisional-mariadb`.

## Acciones manuales necesarias

- Tras aprobar la PR, desplegar el código y ejecutar, con autorización y fuera
  de esta sesión, `salesforce:sync-monthly-commercial
  --from=2026-10-01 --to=2026-11-01`.
- Antes de migrar, confirmar en solo lectura `SELECT VERSION()`, que
  `salesforce_leads` usa InnoDB, el tamaño de la tabla y los índices en
  `information_schema.statistics`; si ya existe un índice equivalente, la
  migración debe quedar como no-op. Si existe el nombre esperado con columnas
  distintas, detenerse y corregir mediante revisión, sin borrarlo.
- En MariaDB 11, aplicar la migración únicamente con backup restaurable,
  ventana aprobada y monitorización de metadata locks, espacio, I/O, réplicas y
  latencia. La adición de un índice InnoDB admite `ALGORITHM=INPLACE,
  LOCK=NONE`, pero conserva breves locks de metadata al inicio/final; validar
  previamente ese plan en staging o una réplica equivalente y no continuar si
  requiere `COPY` o `SHARED`. Ejecutar `php artisan migrate --force
  --no-interaction`, comprobar `migrate:status` y el índice, y revertir solo el
  release de código si la validación falla; no usar rollback destructivo.
- No se incluye ninguna ejecución productiva en esta tarea.
- Verificar el run `leads_dashboard` y el run de Opportunities como
  `completed`, cobertura exacta del intervalo y campos de cita completos.
- Revisar el recuento por captador, eliminados/fusionados, incidencias,
  objetivo mensual y Responsable. Solo después preparar/aprobar/exportar con
  el rol autorizado. No se debe forzar ningún estado ni consultar/escribir
  producción desde esta tarea.

## Riesgos y pendientes

- La diferencia entre la consulta directa a Salesforce y el espejo local debe
  conciliarse mediante el run sincronizado; este cambio no fabrica ni corrige
  filas productivas.
- Un run histórico sin `leads.appointment_fields_available = true` queda
  bloqueado de forma deliberada y exige una nueva sincronización; no se acepta
  por compatibilidad implícita.
- El exportador XLSX expone el resumen económico; el detalle por Lead queda en
  pantalla y snapshot. La documentación se ha corregido para reflejarlo.
- Fallback documental aplicado por el agente principal: se invocó
  `report_docs_maintainer`, que revisó el alcance pero fue detenido antes de
  editar; los cambios documentales se realizaron manualmente y se validarán
  con el procedimiento de `docs/guia-mantenimiento-documental.md`.
- Docs-Impact: updated. Docs-Matrix-Impact: updated.

## Integración de `main` para PR #158 (2026-11-25)

- Alcance: se trabajó exclusivamente en
  `C:\Users\Usuario\Herd\informes-app-hrmotor-comisiones`, rama
  `work/comisiones-20261120`. El árbol estaba limpio, la rama de la PR no
  estaba asociada a otro worktree y el worktree principal no fue modificado.
- Referencias: la rama local se actualizó por fast-forward desde `3151259` a
  `4dda436`, y se integró `origin/main` (`c1dbda9`) mediante merge normal, sin
  rebase ni reescritura. El merge commit publicado es `f48deb3` en
  `codex/store-manager-commissions-october-2026`.
- Conflictos resueltos: `docs/ai/HANDOFF.md` conserva las secciones históricas
  de Comisiones y Contact Center; `docs/guia-mantenimiento-documental.md`
  conserva el mapeo de empleo y las reglas `EXACT` de Contact Center; y
  `tests/documentation/test_check_documentation_integrity.py` conserva ambas
  pruebas de dominio. No quedan rutas sin fusionar ni marcadores de conflicto.
- Integración funcional: los cambios PHP/Blade y la migración que ya estaban en
  `origin/main` se conservaron por auto-merge; no se editó lógica de Campañas
  ni de Comisiones durante la resolución y no se modificó ningún JavaScript.
  La migración de Contact Center solo se integró en el árbol; no se ejecutó.
- Verificaciones: `git diff --cached --check` y la búsqueda global de
  marcadores terminaron correctamente. El test documental local no pudo
  iniciarse porque el entorno no dispone de `python.exe`; debe validarse en
  CI. No se ejecutaron migraciones, sincronizaciones, imports ni despliegues.
- Documentación: se conservaron las reglas de ambas ramas y este registro se
  añade para cumplir el protocolo de entrega. No cambia la arquitectura ni
  `PROJECT_CONTEXT.md`. La PR permanece abierta y no se fusiona con `main`.
- Contrato PR: `Docs-Impact: updated`, `Docs-Matrix-Impact: updated`,
  `Docs-Scope: commissions`.

## Corrección final de checks de PR #158 (2026-11-26)

- Se ajustó únicamente `tests/Feature/CampaignDashboardTest.php`: el test de
  contrato de UI habilita la autenticación y octubre como período operacional
  para un administrador, que son las condiciones reales para mostrar el
  selector; el test de acceso verifica que el selector aparece para Admin y
  permanece oculto para Director. No se modificó la vista ni el control de
  acceso del dashboard.
- La descripción de la PR actualizó `Docs-Outside-Paths` y
  `Docs-Outside-Evidence` para enumerar exactamente las cinco rutas
  funcionales sin mapeo documental detectadas contra `main`, incluida
  `app/Services/Salesforce/OperationalInterestCurrentAutomation.php`.
- No hay cambios de aplicación, consultas, sincronizadores, migraciones,
  flags ni configuración productiva. No cambian la arquitectura ni las
  convenciones generales; no se actualizan `PROJECT_CONTEXT.md` ni
  `DECISIONS.md`.
- Verificaciones: `git diff --check` correcto. El test PHP afectado no pudo
  ejecutarse localmente porque el entorno no dispone de PHP. En CI,
  `docs-integrity` y `october-provisional-mariadb` pasan; el job `test` se
  detiene antes de los tests PHP en `Audit runtime dependencies` por avisos de
  seguridad de `symfony/routing`, por lo que el test PHP sigue sin ejecutarse.
- No se requiere mantenimiento documental de informes: el cambio modifica
  exclusivamente tests y metadatos de la PR, sin cambiar el comportamiento,
  origen, cálculo, presentación o auditoría de ningún informe.

## Corrección de vulnerabilidades Symfony de PR #158 (2026-11-26)

- Se actualizó exclusivamente `composer.lock`; `composer.json` permanece sin
  cambios y no se modificaron código de negocio, workflows, consultas,
  sincronizadores, migraciones ni configuración productiva.
- Versiones corregidas: `symfony/http-foundation` `8.1.11` a `8.1.12`,
  `symfony/http-kernel` `8.1.11` a `8.1.12`, `symfony/mailer` `8.0.15` a
  `8.1.12` y `symfony/routing` `8.1.11` a `8.1.12`. La resolución se generó
  con Composer partiendo del lock original y sin actualizar Laravel ni Pest.
- Las versiones `8.1.12` son las releases parcheadas de la rama compatible
  con PHP 8.4 y corrigen los cinco avisos de auditoría; no se introdujeron
  excepciones ni exclusiones de CVE.
- Verificaciones locales: `composer validate --no-check-publish --strict`,
  `composer validate --check-lock --no-check-publish --strict`,
  `composer audit --locked --no-dev` y `git diff --check`, todas correctas.
  PHPUnit completo, MariaDB y `docs-integrity` quedan para GitHub Actions;
  no se ejecutaron migraciones ni procesos de datos.
- No cambia la arquitectura ni el comportamiento de los informes, por lo que
  no se actualizan `PROJECT_CONTEXT.md` ni `DECISIONS.md` y no se requiere
  mantenimiento adicional de documentación de informes.

## Revisión documental del importador de objetivos de Delegaciones (2026-11-26)

- Alcance contrastado: diff completo de
  `8ae9cf6998343a73d077f5f2ace02a4b18e955a2` hasta el árbol de trabajo,
  incluyendo la adición no rastreada
  `tests/Feature/StoreManagerCommissionTargetImportTest.php`. El cambio
  funcional queda limitado a
  `app/Console/Commands/ImportStoreManagerCommissionTargets.php` y su suite
  feature; no se editaron configuración, migraciones ni datos.
- Informe y superficie afectada: **Comisiones**, pestaña **Delegaciones**, plan
  `october_2026`. La modificación afecta al gobierno de escritura de objetivos,
  no a las seis pestañas restantes, fórmulas, universos, filtros, fechas
  pivote, deduplicación, presentación o exportación.
- Evidencia revisada: el importador valida 34 filas y totales 907/499, calcula
  SHA-256 y etiqueta de fuente, y persiste por `upsert` idempotente. En
  `--write` bloquea el cierre de Delegaciones en la transacción: un cierre
  `definitive` rechaza; un `pending_approval` exige snapshot de la versión del
  cierre y coincidencia exacta de los objetivos congelados, incluida clave
  normalizada, zona, nombre, cantidades y procedencia; otros estados no
  definitivos permiten escribir. El dry-run solo valida y sigue permitido con
  cierre definitivo. El cierre financiero no participa en la guarda.
- Documentación modificada focalmente: `docs/informe-comisiones.md`,
  `docs/matriz-trazabilidad-kpi.md` y este `docs/ai/HANDOFF.md`. No cambian
  `docs/decisiones-negocio-pendientes.md`, `docs/ai/PROJECT_CONTEXT.md` ni
  `docs/ai/DECISIONS.md`: no se adopta una decisión de negocio nueva ni cambia
  la arquitectura, los módulos o las convenciones generales; la regla de
  aprobación pendiente ya estaba vigente y ahora se documenta su enforcement
  en este importador.
- Decisión documental: conservar como pendiente la procedencia empresarial del
  CSV y cualquier ejecución productiva. El test nuevo acredita límites de
  cierre, snapshot y auditoría en fixtures; no acredita datos reales.
- Base de datos/configuración: no hay migraciones, columnas, variables de
  entorno, dependencias ni cambios de datos. No se ejecutaron migraciones sobre
  una base persistente, sincronizaciones, importaciones productivas ni
  consultas Salesforce; las pruebas usaron únicamente una SQLite efímera de
  testing.
- Seguridad, fiabilidad y rendimiento: la escritura queda serializada con el
  cierre bloqueado y se evita invalidar silenciosamente un candidato pendiente;
  el `upsert` mantiene idempotencia y los campos de hash/etiqueta. El control
  trabaja sobre la fila de cierre y el snapshot local dentro de una única
  transacción, sin llamadas remotas ni lecturas adicionales en HTTP.
- Validaciones: `php -l` de los dos PHP modificados, la suite focalizada del
  importador (5 tests, 20 assertions), `CommissionMonthClosureTest` (23/23,
  197 assertions), `StoreManagerSettlementIntegrationTest` (30/30, 123
  assertions), `CommercialCommissionSourceReadinessTest` (29/29, 81
  assertions), Pint de los PHP modificados y `git diff --check` correctos. La
  primera ejecución de la suite completa falló por falta de `APP_KEY` en el
  worktree; la repetición con la clave sintética de CI superó el límite
  práctico de ejecución en Windows y fue detenida sin resultado final. No se
  ejecutó `scripts/check_documentation_integrity.py`: no se dispone de
  descripción real de PR y el contrato de la guía exige base, HEAD y cuerpo de
  PR; inventar ese cuerpo no sería válido. `report_docs_maintainer` fue
  invocado, terminó la revisión y sus cambios documentales fueron revisados
  por el agente principal.
- Riesgos y pendientes: sigue sin acreditarse la fuente empresarial autorizada
  del CSV, una carga productiva o la conciliación real de octubre. Un cambio de
  objetivos con un candidato `pending_approval` requiere preparar de nuevo el
  snapshot; no debe forzarse mediante escritura directa. El importador de
  objetivos continúa sin actor `imported_by`, a diferencia del roster.
- Contrato de PR: `Docs-Impact: updated`, `Docs-Matrix-Impact: updated`,
  `Docs-Scope: commissions`.

## Ajustes finales de Comisiones y Campañas (2026-11-26)

- Alcance contrastado: `origin/main` y `HEAD` son el mismo commit
  (`dd3cd4c675a3226c40c9d5a0bf5f6c736e7b1c80`); el diff funcional de esta
  tarea está en el árbol de trabajo e incluye archivos no rastreados. Se leyó
  el diff completo, incluidas eliminaciones/adiciones de `public/build`; esos
  artefactos no se modificaron desde esta revisión. Los informes afectados son
  Comisiones / Delegaciones y Campañas / lectura operativa, rankings y detalle.
- Comisiones: los incentivos de entregas y compras se exponen cuando su KPI
  individual está calculado aunque la liquidación global esté pendiente; se
  añaden estados técnicos al payload, sin cambiar el total ni el cierre. El
  roster pendiente oculta subtotales y miembros no verificados en la tabla. Las
  incidencias pasan a contador compacto y diálogo nativo accesible; el cero no
  abre diálogo. El XLSX conserva el importe y el estado global, pero no exporta
  estados individuales ni la marca visual `Provisional`.
- Reseñas: `CommercialCommissionDelegationReviewsService` distingue
  `not_mapped` de cero confirmado y no llama al endpoint sin mapeo. El refresco
  explícito ignora el valor cacheado, vuelve a consultar y repuebla la caché.
  `commissions:refresh-internal-reviews` está en el catálogo operacional con
  reserva persistente, ventana/gracia de 30 minutos y dos meses móviles; el
  timeout HTTP sigue limitado por la configuración del servicio. No usa el
  sincronizador Salesforce legacy como sustituto ni expone endpoint,
  credenciales o cuerpos remotos.
- Campañas: Administración y Dirección pueden leer el dataset operacional
  habilitado con los mismos KPI confirmados; Dirección conserva la capacidad
  de clasificar campañas y recibe evidencia provisional resumida. El origen es
  un control interno/URL, no un selector visible. Sin parámetros se prioriza el
  mes actual válido y después el último mes activo; si falla una selección
  implícita, la UI vuelve a oficial con aviso. Con `source=operational`
  explícito, el servicio conserva la petición y entrega el fallback de
  plataforma con aviso. La tabla de detalle añade un filtro visual persistido
  (`campaigns.detailFilter.v1`) entre resultados comerciales y todas las
  campañas, sin cambiar dataset, CSV ni auditoría. Rankings y columnas son
  preferencias de presentación;
  los rankings sin filas válidas se ocultan y el detalle prioriza campañas con
  métrica comercial positiva confirmada sin eliminar campañas de inversión.
- Alcance de artefactos: el diff también contiene bundles generados y cambios
  de manifest para Llamadas, Intereses/Leads y Reservas/Ventas, pero no cambia
  sus fuentes JavaScript ni contratos KPI. El CSS compartido añadido está
  acotado a selectores de Campañas y Comisiones. Estos assets y el código de
  otros informes se leyeron como parte del diff y no se modificaron durante
  esta revisión.
- Documentación modificada exclusivamente: `docs/informe-comisiones.md`,
  `docs/informe-campanas.md`, `docs/matriz-trazabilidad-kpi.md`,
  `docs/operaciones-produccion.md` y este `HANDOFF.md`. La guía
  `docs/guia-mantenimiento-documental.md` fue
  contrastada y ya contiene el mapa de estas rutas, por lo que no se editó.
  No cambian `PROJECT_CONTEXT.md`, `DECISIONS.md` ni decisiones de negocio.
- Evidencia revisada: controladores y dataset de Campañas, servicio/comando de
  reseñas, catálogo y rutas del scheduler, servicio/vista/exportación de
  Comisiones, JS/Blade/CSS y las pruebas focalizadas de permisos, presentación,
  reseñas, liquidación y catálogo. No se consultaron Salesforce ni bases de
  datos y no se ejecutaron sincronizaciones, imports, cierres ni despliegues.
- Seguridad y rendimiento: se preservan permisos de cierre, snapshots y
  aprobación; la clasificación de Campañas sigue limitada a Administración y
  Dirección; la vista no consulta Salesforce ni sincroniza; el refresco usa el
  pool existente y la lectura de Campañas reutiliza filas materializadas. No
  hay migraciones, variables de entorno nuevas ni secretos documentados.
- Revisión documental: se invocó `report_docs_maintainer` con el diff completo
  y las referencias de base/HEAD. El agente modificó únicamente documentación;
  el agente principal revisó sus cambios, corrigió el estado documentado del
  permiso de Dirección y dejó código y assets fuera de alcance documental.
- Verificaciones documentales: `git diff --check`, enlaces Markdown relativos y
  referencias funcionales documentadas terminaron correctamente
  (`git-diff-check: OK`, `markdown-relative-links: OK`,
  `functional-reference-paths: OK`). La suite
  `python -B -m unittest discover -s tests/documentation -p "test_*.py"` y el
  validador `scripts/check_documentation_integrity.py` no pudieron ejecutarse:
  el único `python.exe` expuesto es el stub de WindowsApps y no puede iniciarse,
  y tampoco se dispone del cuerpo real de la PR #162 para completar el contrato
  del validador. No se inventó una descripción de PR.
- Verificaciones de código y assets: `node --test tests/js/campaign-presentation.test.mjs`
  pasó con 54/54. Las suites PHP focalizadas con clave sintética válida pasaron
  con 156/156 tests y 1.639 assertions; `CampaignDashboardTest` pasó con 72/72
  tests y 767 assertions. Pint pasó sobre los PHP modificados, `git diff --check`
  pasó, `npm ci` terminó sin vulnerabilidades y `npm run build` generó el
  manifest y los assets Vite. La validación negativa de
  `commissions:refresh-internal-reviews` rechazó correctamente
  `--month=2026-13`; no se ejecutaron llamadas remotas ni importaciones reales.
- Discrepancias pendientes: no hay evidencia productiva del endpoint, roster,
  objetivos, cifras ni cobertura operativa; el XLSX no distingue estados de
  incentivo parcial; y el fallback implícito/explícito necesita verificación UI
  end-to-end. Recomendación para el cuerpo de PR:
  `Docs-Impact: updated`, `Docs-Matrix-Impact: updated`,
  `Docs-Scope: commissions,campaigns`, con rutas funcionales modificadas como
  `Docs-Evidence` y sin declarar cobertura productiva.

## Revisión final de ajustes visuales de Campañas para Dirección (2026-11-27)

- Base verificada: `origin/main` y la rama de trabajo parten de
  `99f066021819743b07096956dc5e78033135fa35`. La rama conserva el acceso
  operacional de Administración y Dirección mediante `isAdmin() || isDirector()`
  en el controlador y el dataset; no se modificaron permisos ni cálculos.
- Alcance: la vista expone una bandera de Dirección solo para presentación. Con
  un summary operacional válido se ocultan únicamente los mensajes genéricos de
  provisionalidad para Dirección; errores reales, bloqueos, fallback y avisos de
  cobertura permanecen visibles. La evolución mensual se oculta para Dirección
  solo cuando no contiene valores numéricos utilizables; ceros reales cuentan.
  Administración conserva el comportamiento anterior.
- Archivos funcionales modificados: `app/Http/Controllers/Reports/Campaigns/CampaignDashboardController.php`,
  `resources/js/reports/campaigns-dashboard.js`,
  `resources/views/reports/campaigns/index.blade.php`,
  `tests/Feature/CampaignDashboardTest.php` y
  `tests/js/campaign-presentation.test.mjs`. También se actualizó
  `docs/informe-campanas.md`; no cambia `docs/matriz-trazabilidad-kpi.md` porque
  no varían KPI, fuente, universo, filtro, fórmula ni contrato económico.
- Base de datos y configuración: sin migraciones, sincronizaciones, ejecuciones
  operativas, reconstrucción de runs, cambios de Comisiones o nuevas variables de
  entorno. El build solo generó artefactos Vite.
- Seguridad y rendimiento: la autorización sigue siendo server-side; la bandera
  de UI no concede acceso. El filtro de avisos se aplica solo a mensajes
  identificados como genéricos y el detector de evolución recorre las filas ya
  recibidas sin nuevas consultas ni cargas de datos.
- Verificaciones: `node --test tests/js/campaign-presentation.test.mjs` pasó
  (59/59); el test de permisos focalizado pasó (1/1, 36 aserciones); el test de
  Dirección sobre atribución operacional pasó (1/1, 6 aserciones); el build Vite,
  `git diff --check` y el lint PHP de los archivos modificados pasaron. El worktree
  no tenía `.env`; los tests PHP se ejecutaron con una `APP_KEY` efímera de proceso.
- Revisión documental fallback: se invocó `report_docs_maintainer`, pero no
  devolvió resultado tras varios intervalos y fue detenido; el agente principal
  aplicó y revisó este procedimiento directamente. El validador documental queda
  pendiente de ejecutarse con el SHA publicado y el cuerpo real de la PR, sin
  inventar datos ni resultados de CI.
- Contrato de PR: `Docs-Impact: updated`, `Docs-Matrix-Impact: unchanged`,
  `Docs-Matrix-Reason: El ajuste cambia únicamente la presentación condicional de avisos y series sin modificar KPI, fuente, universo, filtros, fórmulas ni trazabilidad.`
  `Docs-Matrix-Evidence: ["resources/js/reports/campaigns-dashboard.js"]`.

## Corrección de ventana temporal en test de Stock para CI (2026-11-27)

- Resumen: el test de visibilidad de Stock consultaba el período por defecto,
  mientras sus fotografías históricas pertenecen al 28–30 de julio de 2026.
  La petición del test se fijó explícitamente a `date_from=2026-07-28` y
  `date_to=2026-07-30`, sin relajar ni eliminar aserciones.
- Archivo modificado: `tests/Feature/StockDashboardTest.php`.
- Decisión: corregir únicamente el contrato temporal del test; no se modificó
  `StockDashboardDatasetService`, la vista, rutas, permisos, consultas
  productivas, workflows ni datos reales.
- Base de datos y configuración: sin migraciones, variables de entorno ni
  cambios de configuración.
- Seguridad y rendimiento: sin impacto productivo; se mantiene el alcance
  original de autorización y la prueba continúa exigiendo la renderización de
  `stock-line-chart`.
- Verificaciones: el test focalizado pasó (1 test, 51 aserciones); la suite
  `tests/Feature/StockDashboardTest.php` pasó (16 tests, 166 aserciones);
  Pint pasó sobre el archivo modificado y `git diff --check` pasó.
- Documentación de informes: no aplica el mantenimiento de documentación de
  KPI porque el cambio solo corrige datos de entrada de un test y no modifica
  el comportamiento del informe.
- Acciones manuales pendientes: publicar el commit en la rama de la PR #164 y
  esperar los checks `test`, `october-provisional-mariadb` y `docs-integrity`.

## Integración de main en la PR #163 (2026-11-27)

- Se actualizó `origin/main` hasta `b563137a9cdb634164f1ade9e09e59208e7814ed`
  y se incorporó mediante merge normal en
  `codex/store-manager-targets-monthly-inheritance`, sin rebase ni force-push.
- El merge no produjo conflictos. Se conserva la corrección de Stock de main,
  incluidos los ajustes de fecha de `tests/Feature/StockDashboardTest.php`, y
  se mantienen intactos los cambios de herencia mensual, auditoría y edición
  protegida de objetivos de Comisiones.
- No se modificaron fórmulas, cierres, snapshots, permisos, datos productivos,
  importaciones reales ni lógica de Stock; los assets, documentación y tests de
  Campañas procedentes de main permanecen en la rama.
- Verificaciones locales sobre la combinación: `StockDashboardTest.php` pasó
  (16/16, 166 assertions); `StoreManagerCommissionTargetInheritanceTest.php`
  pasó (9/9, 44 assertions); el bloque focalizado de importación, dashboard,
  cierres y permisos de Comisiones pasó (212/212, 1.467 assertions); Pint y
  `git diff --check` pasaron.
- Acciones pendientes: publicar el merge commit y esperar los checks de la PR
  `test`, `october-provisional-mariadb` y `docs-integrity`.
## 2026-11-30 — Seguimiento PR #165: proyecciones existentes y cobertura ejecutiva

### Resumen

Se añadió el hotfix solicitado sobre la misma rama y el mismo PR, sin migraciones, reconstrucción de históricos, sincronizaciones ni cambios en producción. La exclusión de propietarios técnicos se reevalúa en lectura usando el nombre descifrado del catálogo de propietarios, por lo que también cubre proyecciones mensuales anteriores con `owner_is_technical` obsoleto. Los Intereses de esos propietarios siguen incluidos en los totales globales.

La consulta Comercial falla de forma controlada cuando la proyección no permite identificar propietarios y conserva el cero cuando el ámbito sí es identificable y no existen registros del comercial. El resumen ejecutivo distingue incidencias de atribución de incidencias que invalidan el total global de Reservas/Ventas y representa con `null` las fuentes no disponibles, incluido `raw_value`. Se cubrió además el fallback operativo mensual de Intereses sin generación oficial.

### Archivos modificados

- `app/Services/Reports/Leads/October2026ProvisionalInterestDashboardDatasetService.php`
- `app/Services/Analytics/Executive/ExecutiveDailyDatasetService.php`
- `tests/Feature/ExecutiveDailyDatasetTest.php`
- `tests/Feature/MonthlyInterestProvisionalReaderTest.php`
- `tests/Feature/October2026ProvisionalInterestReaderTest.php`
- `docs/reglas-negocio-leads.md`
- `docs/ai/HANDOFF.md`

### Decisiones, seguridad y rendimiento

- No se modifican snapshots ni se reconstruyen históricos; el filtrado técnico se aplica antes de las agregaciones específicas de Comerciales y sus selectores.
- Se conserva el aislamiento HMAC por Salesforce User ID y se deniega de forma fail-closed el acceso Comercial sin propietarios identificables; no se devuelven recuentos globales como sustitución.
- No se realizan consultas directas a Salesforce ni se registran secretos. El catálogo de propietarios se reutiliza mediante consultas locales y no se introducen consultas N+1.
- No hay cambios de base de datos ni variables de entorno.

### Validación

- `php -l` correcto en los dos servicios y las tres pruebas modificadas.
- `git diff --check` correcto.
- Las pruebas PHPUnit focalizadas no pudieron ejecutarse en este worktree porque falta `vendor/autoload.php`; quedan delegadas a GitHub Actions. No se instaló ninguna dependencia.
- Se aplicó la revisión documental local como fallback porque el agente documental personalizado no está disponible en esta sesión.

### Acciones pendientes

- Esperar y revisar las comprobaciones habituales del PR #165 antes de fusionar.

### Corrección tras la primera ejecución de CI

El primer `october-provisional-mariadb` detectó una ambigüedad SQL en la consulta de etiquetas de delegación/zona al unir el catálogo de propietarios. Se cualificaron las columnas de la tabla de proyección y se mantuvo el mismo filtrado de ámbito, identidad Comercial y propietarios técnicos. La corrección no cambia snapshots, fórmulas ni el universo de los KPIs globales.

La prueba del fallback operativo se ajustó para sembrar un run mensual local válido y usar el lector `final` real; no se alteró el contrato de producción para hacer mockeable la dependencia.

## 2026-11-30 — Simplificación mensual del Resumen Ejecutivo e Intereses

### Resumen

El Resumen Ejecutivo presenta únicamente los tres KPI mensuales de Intereses,
Reservas y Ventas y una tabla independiente de inversión mensual de Google Ads y
Meta Ads. La disponibilidad económica de cada plataforma se conserva de forma
independiente; una fuente no acreditada se presenta como no disponible y no como
cero. La inversión reutiliza el universo económico y la deduplicación existentes,
incluidos estados pausados o finalizados.

En Intereses se integró el período actual en el panel de Resumen ejecutivo y se
aplica en lectura la asignación operativa observada de Call Center/Contact Center
con los resolutores existentes. La reasignación no modifica snapshots ni cambia
la delegación histórica. La exclusión de propietarios técnicos sigue siendo solo
visual para las tablas y selectores de Comerciales, manteniendo sus Intereses en
los totales globales.

### Archivos modificados

- `app/Services/Analytics/Executive/ExecutiveSummaryService.php`
- `app/Services/Campaigns/CampaignDashboardDatasetService.php`
- `app/Services/Reports/Calls/CallClassificationRules.php`
- `app/Services/Reports/Leads/ObservedInterestDelegationResolver.php`
- `app/Services/Reports/Leads/October2026ProvisionalInterestDashboardDatasetService.php`
- `app/Services/Reports/Leads/SalesforceInterestDashboardDatasetService.php`
- `resources/views/reports/summary/index.blade.php`
- `resources/views/reports/leads/index.blade.php`
- `resources/css/reports/leads-dashboard.css`
- `tests/Feature/ExecutiveSummaryPageTest.php`
- `tests/Feature/CampaignDashboardTest.php`
- `tests/Feature/CallAgentResolverTest.php`
- `docs/Documentacion_general_informes_y_contraste_salesforce.md`
- `docs/informe-campanas.md`
- `docs/informe-comisiones.md`
- `docs/informe-reservas-ventas.md`
- `docs/informe-llamadas.md`
- `docs/informe-stock.md`
- `docs/reglas-negocio-leads.md`
- `docs/matriz-trazabilidad-kpi.md`
- `docs/ai/HANDOFF.md`

### Decisiones, seguridad y rendimiento

- La identidad operativa se resuelve con los nombres ya presentes en la
  proyección y `CallClassificationRules`; no se consulta Salesforce durante la
  carga HTTP ni se expone la clave HMAC.
- Las expresiones de asignación observada se aplican en SQL antes de filtrar o
  agrupar y no se añaden consultas por propietario ni N+1.
- No hay migraciones, cambios de configuración, reconstrucción de históricos,
  sincronizaciones ni cambios de fórmulas económicas.

### Validación

- `php -l` correcto en todos los PHP modificados y `git diff --check` correcto.
- La prueba PHPUnit focalizada no pudo arrancar porque este worktree no contiene
  `vendor/autoload.php`; no se instalaron dependencias. La validación queda para
  GitHub Actions.
- `npm run build` no pudo ejecutarse porque `vite` y `node_modules` no están
  disponibles en el entorno local.
- Fallback documental aplicado por el agente principal: el agente
  `report_docs_maintainer` fue invocado pero no devolvió resultado y se cerró.

### Contrato de PR

`Docs-Impact: updated`
`Docs-Matrix-Impact: updated`
`Docs-Matrix-Evidence: ["app/Services/Analytics/Executive/ExecutiveSummaryService.php", "app/Services/Campaigns/CampaignDashboardDatasetService.php", "app/Services/Reports/Leads/October2026ProvisionalInterestDashboardDatasetService.php"]`

## 2026-11-30 — Cierre de validación del PR #166

Se alinearon las regresiones de contrato con la simplificación aprobada: el
Resumen ya no requiere un estado técnico visible y el período de Intereses se
valida dentro del panel ejecutivo mediante `currentPeriodLabel`, sin recuperar
la tarjeta independiente eliminada.

Archivos de regresión ajustados:

- `tests/Feature/ExecutiveSummaryPageTest.php`
- `tests/Feature/ReportAnalyticalPatternsTest.php`
- `tests/Feature/ReportDesignSystemTest.php`
- `tests/js/leads-unavailable.test.mjs`

El commit `cd3c295` fue validado por los tres checks de GitHub Actions:
`test`, `october-provisional-mariadb` y `docs-integrity`, todos en verde. No se
realizaron migraciones, cambios de configuración, sincronizaciones ni despliegues.

## 2026-11-30 — Corrección de formato final del PR #166

Se corrigió exclusivamente el formato Pint preexistente que quedó incluido al
modificar `CallCenterCommissionDashboardService`: orden de imports, indentación
de arrays y posición de la llave en una firma multilínea. No cambia fórmulas,
cierres, snapshots ni comportamiento económico.

Validación local adicional: `php -l` del servicio y `git diff --check` correctos.
La ejecución funcional focalizada y el build permanecen delegados a GitHub
Actions por ausencia de `vendor/autoload.php` y `node_modules` en el worktree.

## 2026-11-30 — Hotfix SQL 3065 y dependencia del Resumen

Sobre `origin/main` `629626b7ed48c8b611f00b2e96893233aa5f9afa` se corrigió el
HTTP 500 de Intereses en `projectionLabels`: el selector observado mantiene
su expresión, filtros, exclusiones técnicas, bindings y aislamiento HMAC, pero
ordena el alias seleccionado `effective_label` en lugar de ordenar por una
expresión no incluida en un `SELECT DISTINCT`. La revisión focalizada no
encontró otra combinación equivalente con `orderByRaw` en ese servicio.

`ExecutiveSummaryService` recibe ahora `CampaignDashboardDatasetService` como
dependencia obligatoria. La inversión mensual sigue delegada íntegramente al
servicio económico existente; los fallos inesperados conservan el fallback no
disponible y registran únicamente integración y tipo de excepción, sin payloads,
identificadores ni secretos.

Regresión añadida: carga HTTP real de `/informes` mediante resolución normal del
contenedor, con métricas sintéticas positivas y runs válidos para Google Ads y
Meta Ads. Se añadió además un job focalizado de MySQL 8.4 con configuración
estricta para ejercer el endpoint de Intereses que reproducía SQLSTATE 3065.

Archivos modificados:

- `.github/workflows/ci.yml`
- `app/Services/Analytics/Executive/ExecutiveSummaryService.php`
- `app/Services/Reports/Leads/October2026ProvisionalInterestDashboardDatasetService.php`
- `tests/Feature/ExecutiveSummaryPageTest.php`

Validación local: `php -l` de los PHP afectados y `git diff --check` correctos.
No se ejecutó PHPUnit local por ausencia de `vendor/autoload.php`; no se hicieron
migraciones, sincronizaciones, reconstrucciones ni cambios de fórmulas. El agente
`report_docs_maintainer` fue invocado, pero el entorno volvió a rechazar la
creación de procesos (`CreateProcessWithLogonW failed: 32`); este registro es el
fallback documental del agente principal.

La descripción vigente del PR declara `Docs-Impact`, la excepción transversal
del Resumen y la evidencia de matriz necesarias para el validador; el job MySQL
estricto queda documentado como control de compatibilidad, no como cambio de
datos ni de lógica económica.

## 2026-11-30 — Correcciones HMAC y normalización del PR #166

`ObservedInterestDelegationResolver::resolveOwnerLabels` indexa por lotes los
usuarios Salesforce locales con `ObservedInterestOwnerProjection::ownerKey()`.
Cuando la clave HMAC identifica a un usuario conocido, la resolución conserva
el `salesforce_id` y no puede reactivar Contact Center por nombre fuera de la
vigencia del roster o ante una contradicción. El fallback por nombre queda
reservado a claves sin identidad local verificable.

`CallCenterCommissionDashboardService::isAccreditedOwnerName` vuelve a
compactar espacios consecutivos antes de comparar nombres, preservando el
comportamiento previo de comisiones.

Archivos de código y regresión:

- `app/Services/Reports/Leads/ObservedInterestDelegationResolver.php`
- `app/Services/Reports/CallCenterCommissions/CallCenterCommissionDashboardService.php`
- `tests/Feature/ObservedInterestDelegationResolverTest.php`
- `tests/Feature/CallCenterCommissionDashboardTest.php`

No hay migraciones, cambios de configuración, sincronizaciones, reconstrucción
de históricos ni cambios de fórmulas. `php -l` y `git diff --check` pasan. No se
ejecutó PHPUnit local porque falta `vendor/autoload.php`; CI queda como
validación funcional. El agente `report_docs_maintainer` fue reintentado y
volvió a quedar bloqueado por `CreateProcessWithLogonW failed: 32`, sin cambios;
se aplicó este registro como fallback del agente principal. La matriz y las
reglas de negocio no requieren cambios porque ya documentan el aislamiento HMAC
y la vigencia temporal del roster.

## 2026-11-30 — Revisión documental del PR #150 tras integrar `origin/main`

### Resumen y alcance

- Se revisó el diff completo desde `origin/main` `8f43e9e` hasta el merge local
  `bce1c53`, además de los cambios sin confirmar del worktree. La rama auxiliar
  es `codex/audit-pr150-stock`; la rama remota de la PR no se ha sobrescrito,
  no se ha fusionado y no se ha desplegado.
  El alcance funcional es Stock: identidad de delegaciones, consolidación,
  mutex compartido, sincronizadores, normalizadores, migración, configuración,
  pruebas y el nuevo job aislado MariaDB 10.6. Los assets generados de Vite no
  forman parte del diff final.
- La estabilización sin confirmar de
  `StockDelegationConsolidationService` hace que el dry-run informe destino,
  orígenes, conflictos de capacidad/identidad, referencias y alertas
  operativas; no escribe. La consolidación sigue siendo transaccional,
  idempotente y conservadora con la fila histórica, y reconcilia alertas al
  aplicar. No cambia fórmulas, universos, fechas pivote, filtros, rankings ni
  exportaciones de Stock.
- El informe real afectado es Stock y sus pestañas `Resumen`, `Delegaciones`,
  `Recomendaciones`, `Vehículos` y `Capacidades`, además del XLSX de calidad y
  las alertas de disponibilidad. El contrato modificado es la identidad
  operativa/deduplicación de delegación y su evidencia administrativa; no se
  modifica ningún KPI económico ni su fórmula, umbral, redondeo o fecha pivote.
- Se invocó `report_docs_maintainer`, pero no devolvió resultado tras varios
  intervalos y se cerró. Se aplicó el procedimiento documental como fallback
  del agente principal; no se afirma que el agente delegado haya completado la
  revisión. La revisión contrastó código y tests reales con la guía y la matriz.

### Archivos documentales modificados

- `docs/informe-stock.md`
- `docs/matriz-trazabilidad-kpi.md`
- `docs/guia-mantenimiento-documental.md`
- `docs/ai/HANDOFF.md`

### Archivos de código, CI y pruebas modificados

- `.github/workflows/ci.yml`
- `.github/workflows/docs-integrity.yml`
- `app/Services/Reports/Stock/StockDelegationConsolidationService.php`
- `database/migrations/2026_08_11_130000_create_operational_alerts_and_retention_indexes.php`
- `database/migrations/2026_08_28_090000_create_salesforce_delegation_manager_history_table.php`
- `database/migrations/2026_08_28_100000_add_coverage_metadata_to_salesforce_delegation_manager_history_table.php`
- `database/migrations/2026_11_19_120000_create_campaign_operational_attributions.php`
- `tests/Feature/StockDelegationIdentityRepairTest.php`
- `tests/Integration/StockDelegationMariaDbTest.php`

Además de los documentos de informe y guía, se modificaron workflows, PHP y
tests. Se añaden entradas específicas en `docs/ai/DECISIONS.md` y
`docs/ai/PROJECT_CONTEXT.md` para la comparación CI fail-closed y el job
MariaDB 10.6; `docs/decisiones-negocio-pendientes.md` no cambia porque no se
ha cerrado ninguna decisión de negocio.

### Evidencias contrastadas

- `Product2.PRO_BUS_Delegacion__c` sigue siendo el identificador externo cuando
  existe; el nombre relacionado se normaliza mediante
  `StockDelegationNormalizer` y `LeadDelegationNormalizer`. Rivas y
  Villarreal/Almassora convergen según la configuración; Málaga Santa Bárbara
  conserva identidad independiente y no recibe metadatos inferidos.
- `stock_delegations.merged_into_id` permanece fuera de `$fillable`. La
  migración `2026_11_16_090000_add_merge_tracking_to_stock_delegations.php`
  añade FK nullable, índice operativo y protección de autoenlace mediante
  triggers en SQLite/MySQL/MariaDB y `CHECK` en PostgreSQL. Los ciclos
  multirregistro se validan en aplicación, no se atribuyen al SQL.
- La consolidación reasigna referencias en `salesforce_vehicles`,
  `stock_daily_snapshots`, `salesforce_sale_snapshots` y
  `stock_availability_alerts`, conserva la fila origen y actualiza la alerta
  operativa relacionada. El servicio rechaza capacidades o IDs Salesforce
  incompatibles, destinos inválidos, grafos cíclicos y reparentados. El dry-run
  informa `writes_performed=false`; `--apply` informa las escrituras.
- `StockDelegationMutex` protege sincronización Product2, captura de snapshots
  con tienda, consolidación, importación de capacidades y edición manual. El
  store productivo debe ser compartido; la configuración por defecto es clave
  `stock:delegation-writes`, espera de 5 segundos y TTL de 14.400 segundos.
- La cobertura de pruebas sintéticas incluye aliases, idempotencia,
  preservación histórica, abortos atómicos, autoenlace, ciclos, identidad no
  asignable masivamente, mutex y rechazo de stores locales. La integración
  MariaDB 10.6 queda separada y opt-in.

### Base de datos, seguridad y rendimiento

- La PR contiene la migración aditiva existente
  `2026_11_16_090000_add_merge_tracking_to_stock_delegations.php`; además se
  ajusta la migración existente de `operational_alerts` para usar `DATETIME`
  explícito y evitar el default cero inválido de MariaDB 10.6. No se ejecutó en
  producción ninguna migración, reparación, importación, sincronización ni
  consulta a Salesforce. La suite local usa SQLite sintético y no toca datos
  productivos.
- No se añadieron secretos, PII ni datos productivos. El comando de reparación
  es administrativo y su salida local no sustituye autorización, backup ni
  revisión de recuentos. El rollback posterior a `--apply` requiere restaurar
  un backup coherente o un plan conjunto; el `down` no separa referencias.
- El mutex reduce la carrera entre escritores de identidad/capacidad, pero
  requiere el mismo store compartido en todas las réplicas. El dry-run añade
  recuentos acotados sobre tablas locales y no introduce consultas Salesforce
  durante HTTP.

### Pruebas y verificaciones

- Suite PHP completa: **1.897 pruebas**, **1.896 correctas**, **1 omitida** y
  **16.698 aserciones**. Batería Stock seleccionada: **49/49** y **324
  aserciones**. Tests JavaScript: **92/92**. `npm ci --ignore-scripts`, `npm run
  build`, `composer validate --no-check-publish --strict`, `composer audit
  --locked`, PHP lint y Pint sobre el PHP modificado: correctos.
- `php artisan test tests/Integration/StockDelegationMariaDbTest.php` se ejecutó
  sin opt-in y omitió sus 4 pruebas. No fue posible ejecutar el escenario real:
  Docker no expone su engine local y no hay MariaDB/MySQL instalado; el job
  `stock-mariadb-10-6` queda pendiente para CI.
- Los primeros checks remotos detectaron y se corrigieron dos incompatibilidades
  reales: MariaDB 10.6 rechazaba el default implícito de `last_detected_at` y
  MySQL 8.4 exigía `SUPER` para crear los triggers con binlog activo. La
  corrección usa `DATETIME` explícito y prepara el esquema con root solo dentro
  de los contenedores efímeros de CI; las pruebas usan el usuario `informes` y
  producción requiere una cuenta de despliegue aprobada por DBA. El mismo
  patrón se detectó en la migración histórica de responsables y en las fechas
  no nullable de `campaign_operational_runs`; ambos esquemas nuevos quedan con
  `DATETIME` explícito para que MariaDB 10.6 pueda aplicar todo el conjunto.
- El validador documental y sus tests no se pudieron ejecutar localmente porque
  Windows solo expone el alias de Microsoft Store y no hay intérprete Python
  disponible. `git diff --check` y la validación remota del cuerpo real de la PR
  quedan pendientes tras publicar el SHA final.

### Pendientes y contrato de PR

- En CI, ejecutar la suite PHP completa, foco Stock, JS, build, Composer audit,
  Pint y el job MariaDB 10.6 sobre el diff final; revisar especialmente DDL,
  triggers, lock distribuido y la prueba multiproceso.
- Ejecutar `scripts/check_documentation_integrity.py` y
  `python -m unittest discover -s tests/documentation -p "test_*.py"` con la
  descripción final de PR. El cambio de workflows exige que estas pruebas
  cubran checkout, permisos, dispatch manual y comparación de commits.
- Mantener pendientes la auditoría integral de los 23 campos de la matriz,
  los recuentos productivos y cualquier validación real de Salesforce. No se
  promovieron fichas KPI a `verificado`.
- Contrato de PR: `Docs-Impact: updated`, `Docs-Matrix-Impact: updated`,
  `Docs-Scope: stock` y `Docs-Matrix-Evidence` con
  `app/Services/Reports/Stock/StockDelegationConsolidationService.php`,
  `config/stock.php`, la migración y `tests/Integration/StockDelegationMariaDbTest.php`.

### Corrección posterior de CI — 2026-11-30

- El job remoto `stock-mariadb-10-6` reveló después otra incompatibilidad real:
  `commercial_commission_delivery_evidence_tables` declaraba tres instantes
  `TIMESTAMP` obligatorios sin default explícito. Se sustituyeron por
  `DATETIME` para que MariaDB 10.6 estricto pueda crear las tablas sin fechas
  cero; no cambia ninguna fórmula ni dato del informe.
- El validador documental detectó que la migración
  `2026_11_19_120000_create_campaign_operational_attributions.php` está mapeada
  al dominio Campañas y que las migraciones transversales de alertas e historial
  siguen siendo excepciones `Docs-Outside`. Se actualizan `docs/informe-campanas.md`
  y `docs/informe-comisiones.md`, y el cuerpo de la PR debe declarar el alcance
  `stock,campaigns,outside-reports` con exactamente las tres rutas transversales
  ajenas al mapa.
- La corrección se validará en el siguiente ciclo remoto. La PR permanece
  abierta, sin merge, despliegue, migración productiva ni force-push.

### Segundo ciclo de corrección CI — 2026-11-30

- El esquema MariaDB 10.6 ya finaliza todas las migraciones; su fallo siguiente
  era de portabilidad del test, porque `SUM()` devuelve texto en MariaDB. La
  aserción de capacidad convierte explícitamente el agregado a entero.
- MySQL 8.4 ejecuta `RefreshDatabase` con el usuario `informes` y vuelve a crear
  los triggers con binlog activo. El job activa
  `log_bin_trust_function_creators` con root solo en el contenedor efímero,
  antes de migrar; las pruebas posteriores siguen usando el usuario de
  aplicación y no se concede `SUPER`.
- La regresión documental cubre ahora la presencia del job MariaDB, la bandera
  opt-in de integración y la configuración temporal de MySQL. La PR continúa
  abierta y no se ha fusionado ni desplegado; falta observar el ciclo remoto
  del commit de esta corrección.

### Tercer ciclo de corrección CI — 2026-11-30

- MariaDB 10.6 confirmó la migración y los tests de identidad/mutex; el fallo
  estaba en la reversión de `2026_11_16_090000...`, que intentaba eliminar el
  índice todavía requerido por la FK. `down()` elimina ahora FK, índice y
  columna en ese orden.
- La prueba multiproceso retenía el lock 0,8 segundos, insuficiente frente al
  arranque de un segundo proceso PHP en CI. Se amplía a 3 segundos para probar
  contención real y conservar el mismo contrato de liberación/reintento.
- El ciclo confirmó después que la reversión ya pasaba, pero el worker hijo no
  fijaba de forma explícita la misma clave/store del mutex. El test los inyecta
  ahora en cada proceso para que la comprobación sea determinista y no dependa
  de la herencia de variables de entorno.
- El último fallo fue un falso negativo del test: `tempnam()` dejaba creado el
  archivo de reintento antes de comenzar, haciendo fallar la comprobación de
  ausencia pese a que el segundo worker era rechazado. El test elimina los
  temporales iniciales antes de lanzar los procesos.

### Cierre remoto verificado — 2026-11-30

- El commit `e4a57e2` obtuvo los cinco checks verdes: `test`,
  `stock-mariadb-10-6`, `october-provisional-mysql`,
  `october-provisional-mariadb` y `docs-integrity`. El job Stock confirmó DDL,
  rollback/reaplicación y contención multiproceso en MariaDB 10.6.
- El SHA documental resultante `0d7b5b6` volvió a obtener los cinco checks
  verdes, por lo que el cierre técnico queda verificado. La PR #150 permanece
  abierta y sin merge, despliegue, migración productiva ni force-push.

## Hotfix de recuperación de migración parcial de Stock — 2026-11-30

### Resumen

Se corrigió la migración histórica
`2026_11_16_090000_add_merge_tracking_to_stock_delegations.php` para recuperar
de forma idempotente un esquema que pudo quedar entre la creación de la
columna, la FK, el índice y los guards. Antes de cualquier DDL inspecciona el
estado y valida tipos, nulabilidad, destino/acciones de la FK, columnas del
índice y definición de las protecciones. Solo crea componentes ausentes y
rechaza componentes incompatibles sin reemplazarlos. No se inserta ninguna
fila manualmente en `migrations`.

La reversión exige la definición completa y compatible de todos los
componentes, elimina guards, FK, índice y columna en orden seguro, y se niega
ante un esquema parcial o de propiedad no demostrada. La lógica no modifica
filas de `stock_delegations` ni crea fusiones.

### Archivos modificados

- `database/migrations/2026_11_16_090000_add_merge_tracking_to_stock_delegations.php`;
- `tests/Feature/StockDelegationMigrationRecoveryTest.php`;
- `tests/Integration/StockDelegationMariaDbTest.php`;
- `.github/workflows/ci.yml`;
- `docs/informe-stock.md`;
- `docs/matriz-trazabilidad-kpi.md`;
- `docs/guia-mantenimiento-documental.md`;
- `tests/documentation/test_check_documentation_integrity.py`;
- este `docs/ai/HANDOFF.md`;
- `docs/ai/DECISIONS.md`;
- `docs/ai/PROJECT_CONTEXT.md`.

### Base de datos, seguridad y rendimiento

- No hay una migración nueva ni cambios de tablas adicionales; se hace
  recuperación segura dentro de la migración pendiente existente.
- El job MySQL 8.0.46 activa `log_bin_trust_function_creators` solo dentro del
  contenedor efímero y con root para preparar triggers; las pruebas posteriores
  usan el usuario de aplicación. Producción requiere una cuenta de despliegue
  y privilegios aprobados por DBA. No se desactiva el binlog ni se concede
  `SUPER` a la aplicación.
- La inspección usa metadatos del motor y nombres/definiciones exactos, evita
  DDL destructivo ante incompatibilidad y mantiene intactos los datos y sus
  referencias. El coste adicional está limitado a introspección de esquema en
  la ejecución de migración; no afecta las consultas del informe.

### Pruebas y verificaciones

- `php artisan test tests/Feature/StockDelegationMigrationRecoveryTest.php` —
  7/7, 25 assertions.
- `php artisan test --filter=StockDelegation` — 26/26, 102 assertions.
- `php artisan test` — 1903 passed, 1 skipped, 16723 assertions.
- `vendor/bin/pint` sobre los tres PHP modificados — correcto.
- `vendor/bin/pint --test` global — no limpio por deuda de formato preexistente
  en archivos ajenos; los archivos PHP de este hotfix quedan formateados.
- `git diff --check` y `php -l` de los tres PHP modificados — correctos.
- El validador documental no pudo ejecutarse localmente porque el entorno no
  tiene Python; permanece cubierto por `docs-integrity` en CI.
- No hay Docker/MySQL/MariaDB local disponible; la cobertura de MySQL 8.0.46
  y MariaDB 10.6 queda definida en CI y debe observarse en la PR.

### Acciones manuales y riesgos pendientes

1. Obtener evidencia de solo lectura en producción antes y después: versión,
   `SHOW CREATE TABLE`, columna, índices, FK, triggers, conteo de delegaciones,
   capacidades y referencias.
2. Desplegar el código y ejecutar el flujo Laravel normal con una cuenta
   aprobada: `php artisan migrate --force --no-interaction`. No insertar filas
   en `migrations` manualmente.
3. Si reaparece el error 1419, detener la ejecución y resolver el privilegio
   con DBA según la política de replicación; no ocultarlo desactivando binlog.
4. No ejecutar rollback productivo después de que existan fusiones. Si la
   migración falla antes de completarse, conservar la evidencia y reanudar tras
   corregir privilegios; la propia migración es el mecanismo de reparación.

La sesión no accedió a producción, no ejecutó migraciones productivas, no
fusionó ni desplegó la PR y no hizo force-push. Al afectar al informe Stock, la
actualización documental se hizo como fallback por el agente principal; no se
afirma una delegación documental completada.

### Estado remoto posterior al commit — 2026-11-30

La API de GitHub confirmó que la PR #150 ya estaba cerrada y fusionada antes de
este hotfix, con `head` en `9dbf40b`; no se reabrió ni se modificó su estado.
El commit `58b409b` se publicó con un push normal en la rama histórica
`codex/fix-stock-delegation-identities-final`, sin force-push, pero no pertenece
a una nueva PR. El workflow no se ejecutó para ese push porque sus disparadores
son `pull_request` hacia `main` y `push` a `main`; no se creó una nueva PR ni se
forzó una ejecución contra otro commit.

Por ello, la validación MySQL 8.0.46/MariaDB 10.6 del nuevo hotfix queda
pendiente de una nueva revisión/ejecución aislada autorizada. La integración
opt-in local se ejecutó sin flag y quedó correctamente omitida al no existir
una base dedicada; la suite SQLite y PHP completa sí queda validada arriba.

## PR #168 — hotfix desde main y validación remota completa — 2026-11-30

- Se creó `codex/hotfix-stock-migration-recovery` desde `origin/main`
  `715ed9d` y se integraron los cambios solicitados. La cabeza final es
  `4eb2a28`; no se hizo force-push.
- La primera ejecución de `docs-integrity` exigió reflejar el impacto en
  `docs/matriz-trazabilidad-kpi.md`; se añadió únicamente la fila de
  recuperación DDL parcial y se actualizó la evidencia de la PR.
- MariaDB 10.6 reveló que Laravel expone un default nullable como cadena
  `"NULL"`; la comprobación lo normaliza como ausencia semántica de default,
  manteniendo tipo `BIGINT UNSIGNED`, nulabilidad y ausencia de autoincremento.
  La prueba de 43 filas compara valores normalizados, no identidad de objetos
  `stdClass`. La instrumentación temporal usada para diagnosticarlo no queda
  en el árbol final.
- PR creada: `https://github.com/Hispania-Real-Motor/informes-app-hrmotor/pull/168`.
  Permanece abierta y sin merge.
- Checks verdes en `4eb2a28`: `test`, `stock-mysql-8-0`,
  `stock-mariadb-10-6`, `docs-integrity`, `october-provisional-mysql` y
  `october-provisional-mariadb`.
- La validación confirma migración limpia, recuperación parcial, reintento,
  rollback/reaplicación, guards de autoenlace, conservación de 43 filas y
  contención Stock en MySQL 8.0.46/MariaDB 10.6. No se ha ejecutado la
  migración productiva ni se ha confirmado aún la autorización DBA en el
  servidor real; la recuperación productiva sigue pendiente.

## Ajuste visual de filtros y contexto de Campañas — 2026-12-01

### Resumen y archivos modificados

- Se corrigió la presentación del informe de Campañas en la rama
  `codex/campaign-filter-ux`, creada desde `origin/main` en
  `cc1b5fe60279dc4471480a90669fa62b8a461d86`.
- `resources/views/reports/campaigns/index.blade.php`: se retiraron únicamente
  los botones visuales duplicados de contexto situados sobre los KPI; se
  conservaron el selector `campaignType`, `saleSubcategory`, `resetFilters` y
  `diagnosticsOpen`.
- `resources/js/reports/campaigns-dashboard.js`: se eliminó el binding y la
  sincronización exclusivos de esos tabs. El modelo `currentContext`, su
  persistencia, subcontextos de Venta, rankings y filtros permanecen vigentes.
- `resources/css/reports/leads-dashboard.css`: el reset usa ancho natural y
  alineación derecha responsive; el diagnóstico queda alineado a la derecha;
  `.campaigns-report .panel` conserva `border-radius` pero deja de recibir
  `margin-bottom: 24px`; las rejillas conservan el espaciado mediante `gap`.
- `tests/Feature/CampaignDashboardTest.php` y
  `tests/js/campaign-presentation.test.mjs`: se actualizaron las aserciones del
  contrato visual y se añadió cobertura de persistencia y subcontextos.
- `public/build/manifest.json` y los assets generados
  `campaigns-dashboard-69HXLhd1.js` y `leads-dashboard-DQt04DgR.css` reflejan
  los entrypoints nuevos. Los hashes históricos conservados por el repositorio
  no se eliminaron.
- `docs/informe-campanas.md`: se documentó la simplificación visible y su
  ausencia de impacto en payload, dataset, KPI, exportaciones, endpoints o
  auditoría.

### Decisiones, base de datos, seguridad y rendimiento

- Es una modificación exclusivamente de presentación. No cambia PHP de
  backend, endpoints, permisos, Salesforce, atribución, configuración de
  entorno ni datos de octubre/noviembre.
- No hay migraciones, cambios de esquema, comandos operativos ni configuración
  manual necesaria. No se ejecutó producción, sincronización, activación,
  despliegue ni merge.
- Se mantuvo la autorización existente para el diagnóstico y el modelo interno
  de contexto. No se exponen datos adicionales ni se amplían permisos.
- El cambio reduce controles duplicados y evita el margen extra del panel sin
  introducir consultas, listeners productivos adicionales ni cambios de carga.

### Pruebas y verificaciones

- `node --test tests/js/campaign-presentation.test.mjs`: **61/61**.
- `php .../pest --configuration phpunit.xml --filter=CampaignDashboardTest`
  con el PHP local: **74/74**, **782 assertions**.
- `php .../pest --configuration phpunit.xml --filter=CampaignOperationalAttributionTest`:
  **13/13**, **115 assertions**.
- `npm run build`: correcto; se conservaron los hashes históricos y solo se
  mantuvieron los entrypoints afectados.
- Pint focalizado sobre `tests/Feature/CampaignDashboardTest.php`: correcto.
- `vendor/bin/pint --test` global: no limpio por deuda de formato preexistente
  en archivos ajenos; ningún archivo PHP modificado por esta tarea fue listado
  como fallo.
- `git diff --check`: correcto tras el cierre de documentación y antes del
  commit.
- La inspección visual mediante `@oai/sky` no pudo iniciarse porque el helper
  terminó con `CreateProcessWithLogonW failed: 32`; queda como acción manual
  revisar desktop/tablet/mobile en el PR o entorno local.

### Mantenimiento documental y acciones pendientes

- Se invocó `report_docs_maintainer`, pero el ejecutor rechazó la creación de
  procesos en el worktree (`CreateProcessWithLogonW failed: 32`); no modificó
  archivos ni ejecutó el validador. Se aplicó el procedimiento **fallback** por
  el agente principal, sin afirmar una delegación completada.
- El validador documental y sus pruebas no pudieron ejecutarse localmente:
  Windows solo expone el alias de Microsoft Store y no hay intérprete Python
  disponible. Debe quedar cubierto por `docs-integrity` en CI.
- La revisión publicada como commit `ecba47dd43b2a68216cebb29088be23cf1223738`
  abrió el PR #170 contra `main`; sus seis checks (`test`, los dos jobs
  provisionales, los dos jobs Stock y `docs-integrity`) terminaron en verde.
  La actualización de este handoff se publica como commit documental posterior
  y debe conservar el PR abierto, sin merge ni despliegue.
- Contrato previsto de PR:
  `Docs-Impact: updated`, `Docs-Matrix-Impact: unchanged`, con razón y
  evidencia en `resources/js/reports/campaigns-dashboard.js`.

## Revisión documental — selector mensual y Rendimiento parcial de Reservas/Ventas (2026-12-04)

### Resumen y archivos modificados

- Se revisó el diff funcional desde la base
  `363d3624b6f1f1bdbf1176d19765bb18b3b767fa` hasta el primer commit funcional
  `261848c49ec200f4e22a86655816b245e2f0c54b`, y el árbol documental posterior.
- Se actualizó únicamente `docs/informe-reservas-ventas.md` con el selector
  mensual dinámico (`2026-01` → mes actual de `Europe/Madrid`), el alias
  histórico `october_2026`, límites `[start,end)`, y el modo
  `complete/partial` de Rendimiento comercial.
- Se actualizó `docs/matriz-trazabilidad-kpi.md` con la cadena de fuentes,
  disponibilidad, auditoría parcial, caché y pruebas. La matriz sigue sin
  fichas KPI completas verificadas de 23 campos; el registro es focal y marca
  esa auditoría como pendiente.
- Este archivo, `docs/ai/HANDOFF.md`, se actualiza como cierre documental.
  No se modificaron PHP, Blade, JavaScript, assets, tests funcionales,
  migraciones, configuración ni datos en esta revisión.

### Decisiones, base de datos y seguridad

- Se conserva el modo completo cuando `InterestGenerationReader` encuentra
  una generación publicada. Sin ella, Rendimiento agrega sólo las fuentes
  locales independientes disponibles; no consume la fuente operativa
  provisional ni publica una generación.
- En parcial, Interests, interés→reserva, ranking, comparativas de
  equipo/delegación y cumplimiento global quedan `null`/N/D; oportunidades,
  reservas/ventas, margen y cancelaciones continúan sólo cuando su cobertura
  local lo permite. No se convierte indisponibilidad en cero.
- La caché `reservas-ventas-commercial-performance-base-v6` separa estado de
  fuente, generación y cutoff. La auditoría parcial omite eventos de Interest
  sin certificar cero eventos. Un token de generación explícito inválido
  conserva el fallo cerrado `503 interest_dataset_unavailable`.
- No hay cambios de base de datos, migraciones, configuración ni sincronización.
  No se consultaron Salesforce ni bases de datos productivas. La evidencia
  operativa aportada por el usuario indica ausencia de generación publicada,
  una generación `validating` sin fecha de publicación y otras `failed`; no
  se registran IDs, PII ni payloads y no se verificó remotamente en esta sesión.

### Rendimiento, pruebas y verificación

- El selector usa resolución local de meses y el dataset mantiene consultas a
  las tablas locales existentes; no añade consultas remotas ni cambia la
  deduplicación. La caché parcial/completa evita mezclar contratos de fuente.
- Se ejecutó `git diff --check -- docs`: correcto.
- El validador documental y sus pruebas no pudieron ejecutarse localmente: el
  entorno Windows sólo expone los alias de Microsoft Store y no tiene un
  intérprete Python utilizable. `docs-integrity` debe ejecutarse en GitHub
  contra el SHA final de la PR; no se confunde el error local de runtime con un
  fallo documental.
- La suite focal PHP pasó con **96/96 tests y 1.541 aserciones**; la suite PHP
  completa pasó con **1.932/1.933 tests, 16.806 aserciones y 1 omitido**. La
  suite JavaScript completa pasó con **117/117 tests**. La prueba focal y el
  build se repitieron después del formateo PHP.
- `composer validate --strict` pasó; `composer audit --locked --no-dev` no
  encontró advisories.
- Pint sobre los PHP modificados pasó; Pint global conserva deuda de formato
  preexistente en archivos ajenos.
- `npm run build` y `npm run verify:assets` pasaron después de los commits; el
  árbol quedó limpio.

### Acciones manuales y riesgos pendientes

1. Ejecutar `scripts/check_documentation_integrity.py` y
   `python -m unittest discover -s tests/documentation -p "test_*.py"` contra
   el SHA final de la PR, con su contrato `Docs-Impact: updated`,
   `Docs-Scope: reservations`, `Docs-Matrix-Impact: updated` y evidencias.
2. Revisar el diff documental junto con el diff funcional antes de fusionar;
   los resultados productivos de disponibilidad no quedan certificados por
   fixtures ni por esta revisión.
3. Mientras no exista una generación publicada, interpretar Rendimiento como
   parcial y no usar el panel para afirmar cobertura completa de Interests,
   ranking o cumplimiento global.

Se invocó `report_docs_maintainer` con el diff, la base y el alcance de
Reservas/Ventas; produjo los cambios de informe y matriz que fueron revisados
por el agente principal. El hilo documental se cerró después de aplicar esos
cambios y de continuar la validación final desde el agente principal.

## Cierre documental — corrección final de PR #177 (2026-12-04)

### Resumen y archivos modificados

- Se corrigió exclusivamente la disponibilidad parcial de Rendimiento
  comercial, el alcance de `data_incident` en modo completo y la protección
  de errores de peticiones obsoletas del navegador.
- Se añadió la cobertura focalizada para un comercial con actividad basada
  únicamente en Interests, la regresión de incidencias con filtros de Zona y
  Delegación y la prueba JavaScript del `requestId`.
- Se actualizaron `docs/informe-reservas-ventas.md`,
  `docs/matriz-trazabilidad-kpi.md` y este `docs/ai/HANDOFF.md` para reflejar
  el contrato corregido (`null`/N/D, universo parcial y alcance de
  incidencias). No cambian `PROJECT_CONTEXT.md` ni `DECISIONS.md`.

### Decisiones, base de datos, seguridad y rendimiento

- En modo parcial, `excluded_no_activity_commercials` permanece `null`:
  sin una generación Interest publicada no se puede demostrar que un
  comercial observado sin Opportunities carezca de actividad real. Los
  recuentos observables se conservan y la vista presenta `N/D`.
- `dataIncidentSummary()` vuelve a recibir el universo de acceso original
  (`currentRows`), de modo que Zona y Delegación no reducen el alcance de
  incidencias en modo completo; las restricciones server-side de acceso se
  conservan.
- El `catch` de `reloadCommercialPerformance()` solo actualiza el error si
  su `requestId` sigue siendo el vigente; `AbortController` permanece activo.
- No hay migraciones, cambios de esquema, variables de entorno,
  sincronizaciones, publicación de generaciones, acceso a producción ni
  despliegue. No se modifican fórmulas, permisos, fuentes, deduplicación ni
  `InterestGenerationReader`. No se exponen secretos, PII ni detalles de
  errores.
- El cambio no añade consultas ni dependencias. El build sustituyó únicamente
  el asset JavaScript del informe: se elimina
  `public/build/assets/reservations-sales-dashboard-B4lA-5b3.js`, se genera
  `public/build/assets/reservations-sales-dashboard-CmhBPxfn.js` y se actualiza
  `manifest.json`; los manifests y el resto de assets se conservan.

### Pruebas y verificaciones

- Pruebas PHP focalizadas: 3 pruebas/26 aserciones para el modo parcial y 2
  pruebas/14 aserciones para la regresión de modo completo; todas pasaron.
- Suite PHP completa: **1.935 pruebas, 1.934 correctas, 1 omitida y 16.834
  aserciones**.
- Suite JavaScript completa: **119/119**; incluye las 2 pruebas nuevas del
  dashboard de Reservas/Ventas.
- `composer validate --strict`, `composer audit --locked --no-dev`, `php -l`
  de los dos PHP modificados y `git diff --check` pasaron.
- `npm run build` pasó. `npm run verify:assets` se ejecutó antes de versionar
  el único commit y rechazó correctamente el estado transitorio porque el
  manifest y el hash nuevo aún no estaban en Git; debe repetirse después del
  commit, cuando el árbol de `public/build` quede limpio.
- Se invocó `report_docs_maintainer` con el diff, la base y el alcance de
  Reservas/Ventas. Produjo los cambios de `docs/informe-reservas-ventas.md` y
  `docs/matriz-trazabilidad-kpi.md`, pero no devolvió un resultado final tras
  esperas acotadas; el agente principal revisó esos cambios y completó este
  HANDOFF mediante el procedimiento **fallback**, sin afirmar una delegación
  finalizada.
- El validador documental local no está disponible porque Windows solo expone
  el alias de Microsoft Store y no hay un intérprete Python utilizable. Debe
  ejecutarse mediante `docs-integrity` en GitHub sobre el SHA final.

### Acciones manuales, riesgos y contrato de PR

1. Repetir `npm run verify:assets` después del commit y comprobar los seis
   checks de GitHub Actions sobre el SHA final.
2. Mantener el informe en modo parcial mientras no exista una generación
   Interest publicada; no publicar generaciones ni tratar `N/D` como cero.
3. La única validación pendiente local es el validador documental; CI debe
   confirmar `Docs-Impact: updated` para el PR acumulado y el alcance
   `reservations`.

La documentación funcional y la matriz quedan incluidas en esta corrección;
el contrato acumulado de la PR conserva `Docs-Impact: updated`,
`Docs-Scope: reservations` y `Docs-Matrix-Impact: updated`.

## Fase 04.3 — integración con main y cierre técnico de PR #174 (2026-12-04)

### Integración controlada

- El worktree `codex/testing-infrastructure-worktrees` partió limpio en
  `a1bd9aef35b2b95aa1419e741c9e4cfa393af734`. Se actualizó únicamente la
  referencia `origin/main`, que quedó en `4a80aa04fa74ba5ff7c5c9da2f71f7441d1f3b23`
  (PR #177), y se integró mediante un merge normal en este worktree. El
  repositorio principal se mantuvo en `main`, sin cambios, y no se hizo
  rebase, force-push ni merge de la PR hacia `main`.
- El merge quedó registrado como `57a1072ea23cff5434a90f7e4f4df47db4ff27b6`.
  Tras reproducir el único fallo de CI, se versionó la salida exacta de
  Node `22.12.0`/`package-lock.json` en `b749886fbf72a8f69f963cd59ee3789afa700051`;
  no se hizo force-push.
- Los cambios de Laravel `v13.45.0`, lockfiles, Actions, assets versionados y
  funcionalidad reciente de `main` se conservaron. Los únicos conflictos fueron
  documentales (`AGENTS.md`, este handoff, `PROJECT_CONTEXT.md` y la guía); se
  combinaron las políticas de assets de `main` con el protocolo de testing de
  Fase 04.2. No se revirtió lógica de negocio ni se modificaron otros worktrees.

### Correcciones B1–B3

- B1: `testing-*.php`, incluido `bootstrap/cache/testing-config.php`, se trata
  como configuración ejecutable no verificable y bloquea antes del bootstrap.
  Composer/Laravel puede regenerar las cuatro cachés sintéticas conocidas; los
  launchers, preflight y setup las retiran únicamente al finalizar su propio
  proceso, sin seguir ni borrar destinos externos.
- B2: el estado de setup separa evidencia PHP y frontend. Composer solo se
  reutiliza con su lockfile, versión, autoload y `installed.php` vigentes;
  `package-lock.json` ya no fuerza su reinstalación. La evidencia frontend
  exige su hash, Node, `frontendPrepared`, `npm ci` y
  `node_modules/.package-lock.json`; un cambio exclusivo del lockfile frontend
  invalida esa evidencia y `-RequireFrontend` lo bloquea. Los estados parciales
  no se acreditan.
- B3: `run-testing-tests.ps1` sustituyó la lista negativa por una allowlist
  positiva específica para Artisan/Pest/PHPUnit. Admite focalización, filtros,
  suites, diagnóstico, perfilado, salida compacta, parada temprana y paralelo
  únicamente donde el runner lo soporta. Rechaza opciones PHP/bootstrap,
  destinos de cobertura o logs externos, extensiones, rutas posicionales y
  archivos fuera de `tests/`. Las rutas se validan atravesando cadenas de
  reparse points con límite y detección de ciclos; se conserva el código de
  salida del proceso hijo.

### Archivos propios de la fase

`scripts/testing-env.ps1`, `scripts/setup-worktree.ps1`,
`scripts/test-preflight.ps1`, `scripts/run-testing-command.ps1`,
`scripts/run-testing-tests.ps1`, `scripts/test-phase04-infrastructure.ps1`,
`docs/ai/TESTING_PROTOCOL.md`, `docs/ai/DECISIONS.md`,
`docs/ai/PROJECT_CONTEXT.md`, `docs/guia-mantenimiento-documental.md` y
`AGENTS.md`. Como corrección de consistencia producida por el build se
actualizaron únicamente `public/build/manifest.json`,
`public/build/assets/app-BF55ePsE.css` y la sustitución de
`public/build/assets/app-_yTmnPyL.css`. No se modifican `composer.json`,
`package.json`, lockfiles, workflows, `phpunit.xml`, lógica de informes, Stock,
producción ni variables de entorno.

### Validación disponible

- `composer audit --locked --no-dev`: correcto, sin avisos.
- `scripts/setup-worktree.ps1 -IncludeFrontend`: `SETUP_OK`; Composer y npm
  se reutilizaron desde sus lockfiles, PHP 8.4.28, Node 22.12.0 y 9,522 s
  en la ejecución incremental final (la primera preparación frontend tardó
  48,632 s instalando exactamente `npm ci --ignore-scripts`).
- `scripts/test-phase04-infrastructure.ps1`: `READY`, **42 PASS y 0 SKIP**;
  incluye las regresiones de caché, estado independiente, allowlist, paralelo
  incompatible, destinos externos y cadenas de reparse points.
- `scripts/test-preflight.ps1 -NoDependencyInstall -RequireFrontend -Json`:
  `READY`, 3,554 s; todas las comprobaciones obligatorias pasan y queda solo
  la advertencia informativa de caches Laravel por defecto, que los launchers
  mantienen aislados.
- `npm run build` reprodujo el cambio de `app-_yTmnPyL.css` a
  `app-BF55ePsE.css`; `npm run verify:assets` pasó con el árbol limpio.
  Los tres runners seguros sobre `tests/Unit/MonthlyOperationalPeriodTest.php`
  pasaron (Artisan, Pest y PHPUnit: 2 tests y 9 aserciones cada uno).
- También pasaron `php -l scripts/testing-config-probe.php`, Pint focalizado,
  `git diff --check` y `composer audit --locked --no-dev`. No se ejecutaron
  migraciones, sincronizaciones ni despliegues; el validador documental local
  permanece condicionado a la disponibilidad de Python.
- En GitHub, `Documentation integrity` run `47341561885` y CI run
  `47341561838` terminaron en `success`; los cinco jobs de CI (`test`, los dos
  provisionales y los dos Stock) quedaron verdes. El fallo anterior del run
  `47339313857` estaba limitado a la consistencia del asset CSS y quedó
  resuelto mediante `b749886`.

### Seguridad, rendimiento y pendientes

El setup conserva el fail-fast de credenciales, `.env*`, bases SQLite externas,
reparse points y configuración cacheada. La recursión de enlaces está acotada a
16 niveles y falla cerrado ante ciclos o destinos no verificables. La limpieza
de cachés solo afecta archivos sintéticos propios del worktree. La separación
PHP/frontend evita reinstalaciones innecesarias sin aceptar evidencia stale.

El cierre técnico de Fase 04.3 queda completado en el worktree de la PR: merge
normal de `origin/main`, controles B1–B3 validados, assets versionados de forma
reproducible, checks remotos verdes y sin cambios en el repositorio principal.
La PR #174 debe permanecer draft y sin merge automático; no hay acciones de
producción ni migraciones pendientes.

Docs-Impact: updated
Docs-Matrix-Impact: unchanged
Docs-Matrix-Reason: Fase 04.3 corrige únicamente controles de testing, cachés y runners; la integración de main conserva los contratos funcionales y la matriz KPI.
Docs-Matrix-Evidence: ["scripts/testing-env.ps1", "scripts/run-testing-tests.ps1"]

## 2026-12-11 — visibilidad server-side de avisos de Comisiones para Dirección

### Resumen y alcance

La rama `codex/commission-director-technical-notices` parte de
`449b339ea6fa9e5242511df2bd0c7d30b3c130b7` (`origin/main`). La vista de
Comisiones Comerciales reutiliza `isDirectorApprovalView` para no renderizar
para Dirección únicamente el aviso de `dashboard.ready=false` y el cuadro
`Incidencias globales de Delegaciones`. Administración y los demás roles
autorizados mantienen ambos avisos. El payload, readiness, incidencias,
totales, tabla de aprobación y permisos no cambian.

### Archivos modificados

- `resources/views/reports/commercial-commissions/index.blade.php`: condiciones
  Blade server-side para los dos bloques.
- `tests/Feature/CommercialCommissionDashboardTest.php`: regresiones HTTP para
  Dirección, Administración y Area Manager, incluyendo aprobación y pestañas.
- `docs/informe-comisiones.md`: contrato de presentación por rol.
- Este `docs/ai/HANDOFF.md`.

### Decisiones, seguridad y rendimiento

- No se añadieron roles, permisos, consultas, llamadas remotas, migraciones,
  dependencias ni cambios de caché.
- Ocultar avisos no cambia `dashboard.ready`, el contrato interno ni las
  validaciones backend; Dirección no obtiene capacidad adicional de aprobación.
- El cambio es una condición de renderizado en servidor: los dos bloques no
  llegan al HTML de Dirección y no se usan CSS ni JavaScript para ocultarlos.
- No se modificaron fórmulas, totales, exportaciones, conciliación, readiness,
  cierres, Salesforce, bases de datos productivas, despliegues ni sincronizaciones.

### Validación

- Regresión focalizada: 2 tests, 19 assertions, correcta.
- `tests/Feature/CommercialCommissionDashboardTest.php`: 63 tests, 536
  assertions, correcta.
- `tests/Feature/CommissionScopeApproverTest.php`: 26 tests, 253 assertions,
  correcta.
- `tests/Feature/CommissionVisibilitySecurityTest.php`: 13 tests, 99
  assertions, correcta.
- Pint sobre `tests/Feature/CommercialCommissionDashboardTest.php`, lint PHP y
  `git diff --check`: correctos.
- El preflight confirmó límites del repositorio, ausencia de `.env` y
  aislamiento; su comprobación de herramientas no encontró `php`/`composer` en
  `PATH`, por lo que las pruebas se ejecutaron con el PHP 8.4 canónico de Herd.
- El agente `report_docs_maintainer` fue invocado pero no devolvió resultado y se
  cerró tras dos esperas; revisión documental aplicada como fallback manual.
  El validador documental local queda pendiente de un intérprete Python real;
  debe confirmarse mediante Documentation Integrity remoto.

### Entrega y pendientes

No hay migraciones ni configuración manual. La PR debe permanecer en draft, sin
merge, despliegue ni sincronización productiva. La descripción de PR debe usar:

```text
Docs-Impact: updated
Docs-Matrix-Impact: unchanged
Docs-Matrix-Reason: El cambio modifica únicamente la presentación HTML por rol; no cambia KPI, fuentes, universo, filtros, fórmulas ni trazabilidad.
Docs-Matrix-Evidence: ["resources/views/reports/commercial-commissions/index.blade.php"]
```

Riesgo residual: el HTML de Dirección deja de mostrar contexto técnico global,
por decisión explícita de producto; las incidencias siguen disponibles en el
diagnóstico y para Administración. No hay acciones manuales de producción.
