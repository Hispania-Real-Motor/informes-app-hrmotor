# Informe de Llamadas

## Aislamiento del registro central de rutas — 2026-12-16

El registro compartido `routes/web.php` mantiene las rutas de cada informe
aisladas por su prefijo y middleware de acceso. La ampliación de esta entrega
solo añade endpoints de revisión de cierres bajo `/informes/campanas`; no
habilita acceso a Llamadas ni cambia su clasificación, permisos o
exportaciones.

## Metadatos de sincronización compartidos — 2026-12-10

`ReportSyncRunService` conserva la compatibilidad de las ejecuciones de
Llamadas: las llamadas existentes siguen registrando `completed` y sin error.
El nuevo estado parcial se usa únicamente para dejar constancia de una fase
independiente del comando mensual comercial; Llamadas no consume el roster de
Store Manager ni sus snapshots. No cambian su fuente Salesforce, clasificación,
filtros, KPI, auditoría, exportación ni permisos.

## Alcance del contrato mensual — 2026-12-01

Esta entrega añade un resolutor y una allowlist para Leads/Intereses y
Campañas. El informe de Llamadas no consume `MonthlyOperationalPeriod`, las
allowlists mensuales ni `config/monthly_operational.php`; no cambian su fuente
Salesforce, clasificación, filtros, KPI, auditoría, exportación, permisos ni
consultas. La entrada compartida añadida a `config/salesforce.php` queda fuera
de su contrato funcional.

## Dependencia de la nueva fuente operativa mensual de Interests

`salesforce_interest_operational_rows` almacena una referencia Interest y
fuente observadas para el dashboard provisional de noviembre, pero no extrae
`Task`/`Event`, no certifica `WhatId` ni sustituye la generación publicada.
`SalesforceCallSyncService::relatedInterestMatches()` y el resolver de portal
siguen con su contrato local/oficial; el puntero operativo nuevo no alimenta
clasificación, gestión, duración, filtros, KPI, auditoría ni CSV de Llamadas.
La eventual integración exige evidencia de relación y cobertura F5 compatible,
sin convertir una actividad desconocida en cero.

## Nota técnica — materialización F2 mensual provisional

La materialización F2 mensual guarda de forma aislada la identidad y contexto
funcional de Interests ya pertenecientes al inventario mensual, incluido su
estado de borrado observable. No cambia la resolución de Interests relacionados
por Llamadas, ni consulta estas tablas desde lectores, clasificaciones, filtros,
exportaciones o KPI. Al no acreditar hard deletes ni fotografía histórica, el
journal permanece provisional, no publicado y sin certificación F5.

Las revisiones del inventario limitan `CreatedDate` por cutoff UTC, pero siguen
leyendo contenido actual sin límite `SystemModstamp`. No acreditan una fuente
histórica `as-of`, no cambian el journal fijo de octubre ni sustituyen la
generación publicada usada por Llamadas.
La pantalla administrativa de octubre que usa F2/F2M/F5 mensuales tampoco
alimenta clasificación, reproceso, detalle, auditoría ni exportación de
Llamadas; su disponibilidad no sustituye la generación publicada.
Su snapshot validado es exclusivo de la pantalla provisional: no modifica
`relatedInterestMatches()` ni las fuentes o disponibilidad de Llamadas.
La proyección versionada y los filtros de octubre siguen limitados al dashboard
de Interests: no aportan estado histórico de relación F5 ni certifican, habilitan
o recalculan KPI, clasificación, reproceso o exportación de Llamadas.

El lector administrativo mensual de noviembre de Interests tampoco alimenta
Llamadas: aun validado localmente, sólo proyecta agregados F2M y no sustituye
`salesforce_calls`, `Task`, `CallObject`, `relatedInterestMatches()` ni la
generación Interest publicada requerida donde corresponda. No acredita
cobertura, KPI, exportación ni auditoría de Llamadas.
El refresco opcional F2/F2M/F5 del mes abierto no altera esa frontera: permanece
deshabilitado por defecto y no toca `salesforce_calls`, clasificación, KPI, CSV
ni auditoría de Llamadas.

Una F2 mensual `completed` con `verification.verified=false` conserva su
journal, pero no permite preparar F2M ni F5; otra revisión exige cutoff
posterior. Ni la revisión nueva ni sus actividades mensuales sustituyen la
generación Interest publicada o cambian `relatedInterestMatches()`, los datos
de llamadas, sus KPI o sus exportaciones.
Una F2 todavía en curso puede estabilizar de forma acotada hasta 100 hashes
divergentes y sólo queda verificada después de otra lectura completa sin
discrepancias. `verified_at` indica presencia, no igualdad del hash. Esta
operación no certifica relaciones históricas `Task/Event.WhatId`, ni habilita
la clasificación o los indicadores de Llamadas.

La nueva etapa local de consolidación conserva únicamente referencias y
manifiestos de F2M/F5 mensuales verificados. Sus checkpoints y controles de
colisión no producen una generación Interest certificada ni prueban la
relación histórica de Task/Event; no modifican `relatedInterestMatches()`,
clasificación, reproceso, fuentes, KPI, auditoría o CSV de Llamadas.

La tarjeta «Llamadas» de octubre dentro de Interests no es un KPI de este
informe: cuenta únicamente el valor materializado `channel = 'Llamada'` de la
proyección F2M filtrada. No consulta `salesforce_calls`, `Task` ni `CallObject`,
no representa llamadas atendidas y no altera esta fuente, sus filtros, CSV,
auditoría o clasificación.

## Selector fijo de octubre de 2026

`/informes/llamadas?period=october_2026` es un preset del informe oficial de
Llamadas, no una vista ni una fuente provisional de Interests. Fija el período
actual en `[2026-10-01 00:00:00, 2026-11-01 00:00:00)` y el comparado en
`[2026-09-01 00:00:00, 2026-10-01 00:00:00)`, construidos en
`Europe/Madrid`. El servicio filtra `salesforce_calls.created_date` con inicio
inclusivo y fin exclusivo en resumen, agentes, delegaciones, portales y
auditoría. Por ese contrato, el valor `periodo_actual.fin = 2026-11-01` que
expone la API no incluye el 1 de noviembre.

Los límites se convierten a UTC antes de cada consulta de
`created_date`, respetando el cambio horario: octubre se consulta como
`[2026-09-30 22:00:00Z, 2026-10-31 23:00:00Z)` y el período comparado como
`[2026-08-31 22:00:00Z, 2026-09-30 22:00:00Z)`. La respuesta conserva
`inicio` y `fin` civiles de Madrid (`2026-10-01`/`2026-11-01` y
`2026-09-01`/`2026-10-01`); no expone los límites UTC como si fueran fechas
de presentación.

La URL directa fija el selector antes de la primera carga; elegir otro período
o restablecer filtros elimina sólo `period=october_2026` de la URL. Persisten
las reglas de universo, `CallObject`, clasificación, duración, filtros de
ámbito, KPI, comparativas, CSV y auditoría ya vigentes. El preset sólo consulta
la réplica local `salesforce_calls`: no crea cobertura histórica, no acredita
que la sincronización de octubre esté completa y no se ha verificado contra
Salesforce ni producción.

Los totales y las llamadas atendidas nativos pueden calcularse sin una
generación Interest publicada, pero el preset no vuelve a resolver ni certifica
un portal dependiente de `Task.WhatId`. La fuente Interest de fallback en
clasificación/sincronización continúa requiriendo la generación publicada y la
coincidencia local exacta ya documentadas; F2/F2M/F5 mensuales y la proyección
provisional de Interests no son una alternativa.

Actualizado: 2026-11-12.

## Universo

- Fuente: Salesforce `Task` con `Type = Call`.
- El dashboard incluye únicamente llamadas con `CallObject`, es decir, llamadas
  con información de centralita asociada.
- Las Tasks de llamada sin `CallObject` se conservan para conciliación con
  motivo `missing_call_object`, pero no suman en los KPIs operativos.
- Fecha pivote: `Task.CreatedDate`.
- Tablas: `salesforce_calls`, `salesforce_interests`, `salesforce_users`,
  `call_agent_mappings` y `salesforce_call_classification_history`.

La ruta administrativa del roster de Contact Center está restringida a
administradores y solo mantiene identidad/vigencia para el refresco local de
Users; no altera las fuentes, cálculos ni KPIs de Llamadas.

## Clasificación vigente

Versión de reglas: `2026-10-08.1`.

- Atendida: resultado normalizado `ANSWERED` o valor válido extraído de
  `Respondido por`, salvo una regla más fuerte de no atención.
- `ABANDONED`: siempre perdida, nunca atendida y nunca desbordada, aunque la
  descripción contenga otros valores.
- No atendida: resto de clasificaciones no atendidas.
- Origen directo: llamada de centralita/directa sin portal operativo.
- Origen portal: llamada asociada a un portal.
- Desbordada: llamada de portal atendida por Contact Center o Atención al
  Cliente, respetando portal y opción de teclado. `ABANDONED` queda excluida de
  esta regla.
- Las llamadas operativas sin equipo aparecen como `Sin equipo`; la suma de
  equipos debe reconciliar con el total correspondiente.
- El perfil Salesforce exacto `Pruebas comunidad comercial` queda fuera de todos
  los KPI y desgloses operativos con motivo `excluded_test_profile`, pero sus
  Tasks permanecen auditables. `missing_call_object` es el motivo estructural
  primario cuando concurren ambas condiciones.
- Equipo, zona y delegación son dimensiones independientes: Atención al
  Cliente, Contact Center y Tasadores no se generan como geografías ficticias.

El parser extrae de `Description` resultado, `Respondido por`, agente, cola,
opción de teclado, duración y demás valores brutos. Esos valores se conservan
en la auditoría junto con la interpretación final.

## Atribución CRM ROT-2

- `Task` continúa siendo el hecho contado. La única relación CRM autorizada es
  la coincidencia exacta local `Task.WhatId = salesforce_interests.salesforce_id`.
  `WhoId` se conserva como evidencia bruta, pero no atribuye Interest ni fuente.
- `Portales__c = null` continúa siendo `commercial_direct`. Un valor Task
  reconocido continúa siendo autoritativo aunque el Interest indique otra
  fuente. Solo cuando Task está informado pero queda `Sin clasificar` se usa
  `salesforce_interests.source` como fallback, con el mismo normalizador de
  portales. No existe cascada por Lead, `original_source`, medium, channel ni
  procedencia.
- Un Interest eliminado conserva la relación histórica y puede aportar su
  fuente; no excluye la llamada. Si `WhatId` no resuelve localmente, no se
  infiere otra relación ni se consulta Salesforce. Una clasificación histórica
  visible de una llamada existente puede conservarse de forma explícita como
  `historical_preserved`, sin presentarse como evidencia Interest actual.
- Owner y `origin_delegation` del Interest no cambian agente, equipo,
  delegación o zona operativos de la llamada.
- El runtime no depende de FOUNDATION-5: la relación procede del `WhatId` ya
  persistido en `salesforce_calls` y el enrichment se realiza por lotes contra
  la réplica local de Interests.

## Duración

Regla definitiva vigente:

- llamada directa: `max(duración base - 5, 0)`;
- portal: `max(duración base - 10, 0)`.

La duración base usa `CallDurationInSeconds` y la descripción como fallback. No
debe modificarse esta regla sin contrastar una muestra de Salesforce y
centralita; sigue siendo una decisión funcional pendiente.

## Equipos y perfil de pruebas

La clasificación usa usuario operativo, aliases explícitos y perfiles. Las
identidades de sistema no se mezclan con los equipos operativos.

`Pruebas comunidad comercial` no se excluye automáticamente. Debe auditarse:

```bash
php artisan reports:audit-calls-profile --profile="Pruebas comunidad comercial" --from=2026-07-01 --to=2026-07-31
```

El resultado debe revisarse por User ID, nombre, volumen, origen, equipo y
ejemplos antes de aprobar una exclusión o reasignación.

## Versionado e histórico

Cada llamada conserva clasificación, versión, fecha, valores brutos y motivo de
inclusión/exclusión. La sincronización guarda la clasificación anterior cuando
cambia un campo funcional, tanto si Salesforce modifica la Task como si cambia
la evidencia local exacta de Interest. Una reejecución idéntica no genera
histórico.

Un cambio de parser no reprocesa históricos automáticamente. El reproceso es
manual, exige período explícito y `--dry-run` o motivo:

```bash
php artisan reports:reprocess-calls-classification --from=2026-07-01 --to=2026-07-31 --dry-run
php artisan reports:reprocess-calls-classification --from=2026-07-01 --to=2026-07-31 --reason="Motivo aprobado y documentado"
```

En este comando `--to` es inclusivo. Antes de un reproceso real se recomienda
exportar la auditoría y revisar el resumen del modo simulación.

## Auditoría y operación

- CSV: `/informes/llamadas/export/audit.csv`.
- Diagnóstico: `php artisan reports:debug-calls`.
- Sincronización operativa automática: diariamente a las 04:45
  `Europe/Madrid`, `php artisan salesforce:sync-calls --days=7`, monitorizada
  como `salesforce-sync-calls` y protegida con `withoutOverlapping(60)`.
- Sincronización manual histórica o de diagnóstico, cuando exista una ventana
  expresamente revisada: `php artisan salesforce:sync-calls --days=120`.

El CSV contiene exactamente una fila por cada `Task.Id` del universo bruto
conciliado en el período y ámbito solicitados. Incluye tanto las Tasks que
participan en KPI como las excluidas; las que carecen de `CallObject` permanecen
con motivo `missing_call_object`. La exportación se escribe mediante cursor, sin
materializar el conjunto completo en memoria y sin consultas por fila.

Contiene inclusión/exclusión, resultado bruto e interpretado, duraciones,
segundos descontados, portal, equipo, usuario, valores del parser, regla,
versión y corte. También expone `WhatId`, coincidencia exacta, ID y lifecycle
del Interest, source de fallback y procedencia efectiva Task/Interest/histórica/
sin clasificar, sin payload ni PII del Interest. Los valores estructurados de
`classification_raw_values` se
serializan como JSON UTF-8 estable, sin escapar Unicode ni barras y sustituyendo
secuencias UTF-8 inválidas. `null` se exporta vacío y un array vacío como `[]`.

El desglose visible de atendidas se construye desde las mismas filas por equipo
que el total. Si existen llamadas operativas atendidas sin equipo canónico, se
muestra la fila `Sin equipo` cuando su valor es mayor que cero; por tanto, la
suma de los equipos visibles reconcilia con el total de atendidas.

Archivos principales:

- `app/Services/Reports/Calls/SalesforceCallSyncService.php`;
- `app/Services/Reports/Calls/CallDescriptionParser.php`;
- `app/Services/Reports/Calls/CallClassificationRules.php`;
- `app/Services/Reports/Calls/CallInterestPortalResolver.php`;
- `app/Services/Reports/Calls/CallDashboardDatasetService.php`;
- `app/Console/Commands/ReprocessCallsClassificationCommand.php`.

### Límite de integridad de la fuente compartida F2

La relación local `Task.WhatId` y el fallback de fuente consultan la tabla viva F2. Cada bloque de persistencia F2 se ejecuta en una transacción y un fallo general ya no repite filas con escrituras para diagnóstico. Un fallo posterior puede dejar persistidos bloques anteriores; no existe aislamiento por generaciones. El último run completado por sí solo no certifica el contenido actual de la tabla tras una ejecución fallida. La respuesta HTTP 503 específica del dashboard de Interests no se extiende por este cambio a este informe. No cambian las reglas de atribución, los filtros, fórmulas ni exportaciones de este informe. Véase [disponibilidad de Interests](reglas-negocio-leads.md#disponibilidad-del-dashboard).

## Fuente Interest por generación — PR #92 (2026-10-28)

`SalesforceCallSyncService::relatedInterestMatches()` y el reproceso de
clasificación obtienen `salesforce_id`, `source` e `is_deleted` a través de
`InterestGenerationReader`, fijado a una generación publicada. La procedencia de
la llamada vinculada ya no se consulta sobre la tabla viva parcialmente escrita.
No cambian prioridades del clasificador, fecha de llamada, filtros, fórmulas ni
exportaciones de Llamadas. Sin generación certificada, el lector rechaza usar
legacy; debe validarse la regresión de sincronización/reproceso con esas
condiciones. Las notas anteriores sobre tabla viva son históricas.

### Nota técnica PR #111 — inventario mensual provisional

Existe una reconstrucción mensual aislada de inventarios actuales de Interests.
En esa modalidad `functionalPeriodSoql()` puede solicitar soft deletes con un
parámetro opcional; la llamada ordinaria conserva el comportamiento anterior.
No altera el lector publicado ni habilita clasificación, reproceso o KPI de
Llamadas: F5 no está certificado y los hard deletes históricos no se acreditan.
Los fallos mensuales conservan checkpoint/reanudación y se diagnostican por
etapa sin mensajes ni datos sensibles; no publican inventario alguno.

### Nota técnica — F5 mensual aislada (2026-11-07)

La F5 mensual materializa Task/Event sólo para IDs presentes en su F2 mensual.
No modifica `SalesforceCallSyncService`, `relatedInterestMatches()` ni los
datos de Llamadas. Su finalización es operativa y provisional: no certifica F2
ni habilita KPI o evidencia histórica para este informe.
Los nuevos bloques selectivos por `WhatId` y la reconciliación local son sólo
evidencia administrativa de lectura; no cambian la generación que consume
`relatedInterestMatches()`.
[Contrato transversal y límites](salesforce-interest-generations.md).

La recuperación inicial F2/F5 reanudable mantiene su candidata aislada y no
publica automáticamente. Sus checkpoints, lease, run F5 asociado sin verificar
o certificación previa a publicación no cambian la generación que
`relatedInterestMatches()` consulta. Por tanto no cambian la clasificación de
llamadas, sus prioridades, fecha, filtros, fórmulas, auditoría ni exportaciones;
un candidato no publicado no es fuente alternativa para este informe.

### Recuperación diagnóstica progresiva de Interests (2026-11-03)

La recuperación diagnóstica por períodos de Interests no cambia los cálculos,
filtros, universo ni resultados oficiales de Llamadas. Sus diferencias y vista
provisional permanecen aisladas; mientras la fuente no esté certificada y
publicada, no pueden alimentar este informe ni sustituir su generación Interest
publicada.

### Refresco operacional de Interests y Contact Center

El scheduler puede refrescar el mes vigente mediante el flujo operacional de
Interests, calidad, actividades y proyección KPI. Esta proyección es provisional
y administrativa: no sustituye la generación Interest publicada ni modifica la
clasificación, cobertura, fórmulas, exportaciones o cierres de Llamadas. La
actividad de Task/Event solo se considera utilizable cuando el run está completo
y fijado al mismo origen Interest; ante cobertura insuficiente, el informe
conserva su comportamiento de fuente no disponible.

### Revisión de autorización compartida — 2026-11-30

La habilitación del Resumen e Intereses y de las pestañas de Comisiones no
modifica la fuente, filtros, cálculos, cierres ni exportaciones de Llamadas.

### Revisión de Resumen Ejecutivo mensual — 2026-11-30

El cambio de presentación del Resumen Ejecutivo no consume ni modifica datos,
filtros, cálculos, contratos o cierres del informe de Llamadas. Las reglas de
identidad operativa reutilizadas por Intereses no alteran este informe.

### Revisión transversal de organización de comisiones — 2026-12-16

La reorganización mensual de responsables y objetivos de Comisiones utiliza
una ruta compartida únicamente para exponer la configuración administrativa
del informe de Comisiones. No incorpora datos de Llamadas, no cambia su
fuente, filtros, cálculos, cierres ni exportaciones, y sus evidencias de
cierre permanecen fuera del bloqueo de la configuración de responsables.

### Aislamiento de la exportación ejecutiva de Delegaciones y preparación extraordinaria — 2026-12-18

La ruta añadida en `routes/web.php` solo sirve la exportación ejecutiva de
Comisiones → Delegaciones. No consume ni modifica datos, fórmulas, permisos,
cierres o exportaciones del informe de Llamadas.

Las rutas POST de preparación y aprobación extraordinarias pertenecen
exclusivamente a Comisiones → Delegaciones para noviembre de 2026. No añaden
acciones, fuentes, permisos, cierres ni datos al informe de Llamadas.

#### Impacto transversal de la gestión de comisiones — 2026-12-21

`routes/web.php` añade únicamente la ruta protegida de ajustes bajo el prefijo
de Comisiones. El informe de Llamadas no consume esa ruta ni cambia su
universo, cálculo, permisos, cierres o exportaciones.
