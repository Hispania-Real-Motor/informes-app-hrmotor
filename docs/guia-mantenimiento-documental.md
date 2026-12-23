# Mantenimiento documental de informes

## Mapa de la fuente mensual operativa de Interests

`scripts/check_documentation_integrity.py` asigna explícitamente
`MonthlyOperationalPeriod.php` y `config/monthly_operational.php` a los dominios
`interests` y `campaigns`. El contrato compartido usa `YYYY-MM` y sus aliases
históricos, pero cada allowlist conserva su dominio funcional. También asigna
`OperationalInterestCurrentAutomation.php` a ambos dominios porque participa en
la cadena compartida que alimenta la fuente operativa de Campañas y sus KPI de
Intereses.
`OperationalInterestMonthlySync.php`,
`InterestMonthlyDifferenceClassifier.php`,
`SyncOperationalInterestsCommand.php` y
`2026_11_16_120000_create_operational_interest_months.php` al dominio
`interests`. También asigna exactamente
`ProjectOperationalInterestKpisCommand.php`,
`2026_11_18_120000_add_operational_interest_utm_evidence.php` y
`2026_11_18_130000_add_operational_interest_kpi_projection.php`: preparan
evidencia de KPI/UTM para el informe de Interests y todavía no cambian
los lectores de Campañas o Reservas/Ventas. La PR que adopta el contrato
compartido debe actualizar este mapa y sus pruebas en el mismo diff, además de
documentar el alcance de los cuatro informes que no sean consumidores cuando
una configuración transversal los marque como afectados.
`OperationalInterestMonthlyReader.php` queda cubierto por el prefijo del
lector de Leads/Interests. La fuente administrativa no modifica
por sí sola los contratos de Campañas, Llamadas o Reservas/Ventas. Revisar
siempre el diff real y declarar `Docs-Impact: updated` y
`Docs-Matrix-Impact: updated` cuando cambie universo, fuente o cobertura del
dashboard provisional. La documentación de dependencias de otros informes
puede describir su aislamiento sin tratarlos como consumidores de la fuente.

El comando `ImportHrEmploymentDates.php` está mapeado explícitamente al dominio
`commissions`: sus fechas históricas de empleo son una evidencia de atribución
para las liquidaciones de jefes de tienda, aunque el importador no dependa de
un listado productivo de RR. HH. durante las pruebas.

El comando `ReconcileStoreManagerDeliveries.php` también está mapeado
explícitamente a `commissions`: es un diagnóstico read-only del universo de
entregas físicas de Store Manager y sus incidencias de atribución; no alimenta
los contratos de los otros cinco informes.

Cuando un archivo compartido contenga un cambio acotado a un informe, el mapa
puede usar una entrada exacta en `EXACT`, acompañada de una prueba documental.
La entrada debe reflejar el comportamiento del diff, no solo el directorio del
archivo. En particular, la metadata `appointment_fields_available` del
sincronizador mensual y el índice de citas añadido el 24/11/2026 son evidencia
técnica de certificación de Comisiones/Contact Center; no cambian los contratos
de Intereses, Campañas ni Reservas/Ventas. El modelo general `SalesforceLead`
mantiene sus dominios existentes. Los modelos persistidos
`StoreManagerCommissionTarget` y `StoreManagerCommissionTargetEvent` pertenecen
al dominio de Comisiones aunque vivan bajo `app/Models/`; el validador los
mapea explícitamente para no clasificarlos como rutas ajenas a informes.

Las migraciones aditivas que auditan runs de Campañas también se clasifican de
forma explícita en `EXACT` cuando su nombre no permite inferir con seguridad el
dominio desde un prefijo de aplicación. Por ejemplo,
`2026_12_25_120000_add_relationship_fingerprint_migration_audit.php` pertenece
solo a Campañas y debe conservar una prueba en
`tests/documentation/test_check_documentation_integrity.py`. No se debe usar
`Docs-Outside-*` para una migración que cambia el esquema de un informe.

## Instalación y reconocimiento

El agente de proyecto está en `.codex/agents/report_docs_maintainer.toml`,
ubicación admitida para agentes personalizados de Codex. El archivo contiene
`name`, `description` y `developer_instructions`; hereda modelo y permisos de la
sesión principal. No se requiere `.codex/config.toml`: los subagentes están
habilitados por defecto en versiones actuales. `.gitignore` solo permite
versionar este TOML y mantiene ignorados los demás datos de `.codex`.

Al abrir una sesión nueva desde la raíz del repositorio, pide a Codex que
delegue una **revisión de solo lectura** a `report_docs_maintainer` y que espere
su respuesta. Comprueba que el hilo del agente muestra ese nombre, recibe las
instrucciones del TOML y no modifica código de aplicación. Si la interfaz no
permite seleccionar o invocar el agente, registra `NO VERIFICADO` para el
reconocimiento y usa el procedimiento fallback. Las instrucciones limitan su
conducta, pero no establecen un sandbox de solo lectura: el agente principal
debe revisar el diff.

## Procedimiento tras feature, bugfix o hotfix

1. Estabiliza código y pruebas funcionales. Comprueba rama, árbol de trabajo y
   `git diff` completo contra la base de la tarea.
2. Identifica rutas, informes y pestañas reales; incluye sincronizadores,
   normalizadores, snapshots, atribución, configuración, vistas y tests.
3. Invoca `report_docs_maintainer` con base y HEAD, diff y alcance: «Actualiza
   solo documentación de los informes afectados; comprueba fuentes, cálculos,
   configuración, tests y exportación. Mantén documentos funcionales existentes
   y matriz. Devuelve discrepancias y archivos modificados». Espera el cierre.
4. Revisa los documentos funcionales, el general cuando haya regla transversal,
   la matriz, decisiones pendientes y el handoff. Conserva historia y separa
   reglas vigentes, históricas y aún pendientes. Cada KPI documentado debe
   apuntar a una pestaña real y cumplir los 23 campos del contrato de la matriz.
5. Ejecuta el validador y sus pruebas; revisa `git diff --check`, el diff
   documental y `git status`. Incluye código y documentación en la misma PR.

Para un refactor o una sincronización que conserve exactamente el resultado,
explica la evidencia del no impacto mediante el contrato de PR. No agregues
ediciones cosméticas. Un cambio de fórmula económica, coeficiente mensual,
fuente, universo, filtro o resultado exige revisar el documento del informe y
declarar el impacto en la matriz. Si la ficha todavía no está auditada, registra
el impacto pendiente con evidencia, sin inventar indicadores. El validador solo
comprueba el diff y la estructura; una persona contrasta la semántica.

## Auditoría inicial posterior

Encargarla separadamente. Recorrer las seis áreas y las seis pestañas de
Comisiones, contrastar código y tests con fuentes, poblar fichas sin inventar
datos, marcar discrepancias, revisar documentos funcionales anteriores y
validar en lotes pequeños. Esta instalación no realiza dicha auditoría.

## Fallback sin subagentes

El agente principal aplica los pasos anteriores directamente, registra
«fallback: agente personalizado no invocado» en HANDOFF y la PR y nunca afirma
que se ejecutó una delegación. Revisa igualmente el diff y las pruebas.

## Contrato de descripción de PR

Para cambios funcionales mapeados con documentación y matriz modificadas:

```text
Docs-Impact: updated
Docs-Matrix-Impact: updated
```

`updated` exige que `docs/matriz-trazabilidad-kpi.md` figure como archivo
modificado en el diff completo de la PR. Que la matriz exista en el repositorio
no basta. Si el cambio funcional actualiza el documento de un informe pero no
varía ningún KPI, fuente, universo, filtro, fórmula ni trazabilidad, declara:

```text
Docs-Impact: updated
Docs-Matrix-Impact: unchanged
Docs-Matrix-Reason: El ajuste cambia solo el texto de ayuda de la pestaña; el universo, los filtros y los cálculos permanecen iguales.
Docs-Matrix-Evidence: app/Services/Reports/Calls/CallDashboardDatasetService.php
```

La evidencia debe ser una ruta funcional modificada en la PR; la justificación
debe ser técnica y concreta. El revisor humano comprueba que `unchanged` sea
cierto, especialmente ante cambios de fuentes, universos, filtros o fórmulas.

Para cambios sin efecto en reglas, origen, fórmula, resultado, presentación ni
auditoría, incluidos PR solo de tests, se exige un bloque estructurado:

```text
Docs-Impact: none
Docs-Scope: campaigns
Docs-Reason: El cambio extrae una función sin variar filtros ni resultados; el test de regresión mantiene el mismo payload.
Docs-Evidence: app/Services/Campaigns/CampaignDashboardDatasetService.php
```

`Docs-Scope` usa claves del validador (`interests`, `reservations`, `calls`,
`campaigns`, `commissions`, `stock`, `tests-only` o `outside-reports`). Puede
listar varias separadas por comas. `Docs-Evidence` nombra al menos una ruta
modificada que justifica la afirmación. Para rutas que contienen comas, usa una
lista JSON en una sola línea, por ejemplo `Docs-Evidence: ["ruta, especial.php"]`.
`Docs-Reason` debe ser técnica y concreta.
En una PR solo documental, `Docs-Impact: updated` basta. La CI comprueba formato
y rutas; el revisor humano decide si el motivo es verdadero.

Todo PHP bajo `app/`, `config/`, `routes/` y `database/`, JavaScript/TypeScript
bajo `resources/js/` y Blade bajo `resources/views/` es candidato funcional.
El detector no usa palabras clave para decidir si una ruta desconocida puede
omitirse. Si pertenece a un informe, amplía el mapa de impacto del validador,
su prueba y esta guía. Para un módulo legítimo ajeno a los seis informes, cita
**exactamente** las rutas funcionales sin mapa y aporta una excepción revisable:

```text
Docs-Impact: none
Docs-Scope: outside-reports
Docs-Reason: El cambio ajusta solo los códigos de salida del monitor operativo y no alimenta fuentes, cálculos ni vistas de los seis informes.
Docs-Evidence: app/Services/Operations/OperationalTaskExitCode.php
Docs-Outside-Paths: ["app/Services/Operations/OperationalTaskExitCode.php"]
Docs-Outside-Reason: OperationalTaskExitCode define los estados del monitor y los comandos operativos; no participa en las reglas de los seis informes.
Docs-Outside-Evidence: app/Services/Operations/OperationalTaskExitCode.php
```

`Docs-Outside-Paths` es una lista JSON de rutas modificadas, sin duplicados.
La evidencia también debe citar una ruta modificada relevante. La excepción
queda sujeta a revisión humana; `outside-reports` nunca exime automáticamente
una ruta ejecutable desconocida. En una PR mixta, añade los mismos campos para
las rutas ajenas y documenta todos los informes mapeados.

Para código de Financieros (servicio, vista o configuración financiera), un
`Docs-Impact: updated` exige actualizar `docs/informe-comisiones.md` y
`docs/informe-comisiones-financieras.md`. Para las rutas de fórmula comercial
registradas en el validador exige además evaluar y, cuando corresponda,
modificar `docs/Calculo_comisiones_comerciales.txt`. Si uno de los documentos
especializados no cambia realmente, usa `Docs-Financial-Impact: unchanged` o
`Docs-Commercial-Formula-Impact: unchanged`, respectivamente, con los campos
`-Reason` y `-Evidence` del mismo prefijo. Cita la ruta de código modificada y
explica por qué ese documento no cambia. `Docs-Impact: none` cubre refactors
sin variación funcional con su razón y evidencia ordinarias.

Ejemplo local (el archivo de texto contiene la descripción de la PR):

```text
python scripts/check_documentation_integrity.py --base <SHA-base> --head <SHA-HEAD> --pr-body-file <ruta-descripcion>
python -m unittest discover -s tests/documentation -p "test_*.py"
```

El script calcula `git merge-base` y compara el árbol completo desde esa base
hasta HEAD, con nombres terminados en NUL. Rechaza eliminaciones (`D`),
renombrados (`R`), cambios de tipo (`T`) y estados no admitidos. Consulta con
`git ls-tree` el modo de cada ruta modificada en HEAD: solo admite archivos
regulares `100644` y `100755`; un symlink nuevo o modificado (`120000`) y un
gitlink (`160000`) fallan incluso si el estado del diff es `A` o `M`. La
consulta se limita a las rutas del diff y no sigue destinos de enlaces. Al
comprobar documentos y referencias locales también se rechazan componentes
symlink antes de leer archivos. No ejecuta PHP, no lee secretos ni accede a
servicios.

## GitHub Actions y protección de rama

`.github/workflows/docs-integrity.yml` ejecuta el job estable `docs-integrity`
en PR hacia `main` cuando se abre, sincroniza, reabre, edita su descripción o
pasa a lista para revisión (`opened`, `synchronize`, `reopened`, `edited`,
`ready_for_review`). Usa Python 3.12 para `tomllib`, `contents: read`, checkout
completo y sin credenciales persistidas. Lee el cuerpo de la PR desde el evento
JSON; los SHA se pasan por variables de entorno. Ejecuta los tests de
infraestructura y el validador, sin editar archivos ni hacer push. Antes de
ejecutar Python, comprueba desde Git que `scripts/`, `tests/` y
`tests/documentation/` siguen siendo árboles y que el script y las pruebas
documentales rastreadas son archivos regulares; así no ejecuta un entry point
convertido en symlink. La comprobación se limita a esas rutas de control.

También admite `workflow_dispatch` con el input obligatorio `pr_number`. Este
modo consulta únicamente la PR indicada con el token de solo lectura, usa su
cuerpo como contrato y valida el SHA del dispatch contra `origin/main`. Sirve
para recuperar una ejecución cuando un evento automático no se programe; no
edita la PR, no hace push y conserva los disparadores ordinarios.

La auditoría de dependencias de CI conserva el resultado completo de
`composer audit --locked --no-dev --format=json` y lo pasa por
`scripts/validate-composer-runtime-audit.php`. El wrapper solo acepta
`PKSA-4hy6-m98j-dz9f` y `PKSA-8qx3-n5y5-vvnd` cuando `composer.lock` contiene
`laravel/framework` `13.46.0` o posterior, fuera de los rangos oficiales de
`CVE-2026-114508` y `CVE-2025-27515`; cualquier otro aviso, paquete abandonado,
salida inválida o fallo de Composer mantiene el job en rojo. No se silencian
avisos mediante una exclusión global de `composer.json`.

Cuando la base de una PR apilada se integra en `main`, la PR dependiente debe
volver a dirigirse a `main`. Si la pila requirió una base temporal en los
workflows, retírala de CI y Documentation integrity y actualiza la prueba de
control antes de considerar válidos los checks del nuevo SHA.

Un administrador debe configurar manualmente `docs-integrity` como required
status check en la protección de `main` después de que aparezca en una PR. La
Action por sí sola no impide una fusión si esa protección no está configurada.
La CI previa sigue separada.

`.gitignore` y `.github/workflows/ci.yml` se tratan como controles críticos:
el primero determina qué archivos de infraestructura pueden entrar al diff y
el segundo puede alterar las comprobaciones generales de la PR. Sus cambios,
como los de `docs-integrity.yml`, `AGENTS.md`, el TOML, el script, la guía o
`tests/documentation/`, requieren `Docs-Impact: updated`, la guía y pruebas
documentales en el diff. No se aplica esta regla al resto de archivos de
`.github/` sin relación con estos controles.
La ampliación del job MariaDB 11 para ejecutar `InterestMonthlyRecoveryTest` y
`SyncCurrentMonthInterestsCommandTest` y `InterestMonthlyConsolidationTest`
mantiene el job de octubre y comprueba la recuperación mensual, su comando
operativo aislado y el staging local de referencias F2M/F5. La garantía se verifica
en `tests/documentation/test_check_documentation_integrity.py`; cualquier cambio
posterior de esos filtros requiere revisar esta garantía junto con la CI principal.
El mismo job ejecuta `OperationalInterestActivitySyncTest` con MariaDB 11 para
comprobar el esquema aditivo y la asociación Task/Event por versión. Añadir o
retirar ese filtro exige actualizar la prueba de infraestructura documental;
no sustituye PHPUnit completo ni una verificación productiva autorizada.
La ampliación para `CampaignOperationalAttributionTest` comprueba en MariaDB 11
el staging provisional de Campañas, sus índices y relaciones locales. Al tocar
`.github/workflows/ci.yml` hay que revisar el filtro en
`tests/documentation/test_check_documentation_integrity.py`, además de
mantener PHPUnit completo, Pint, build y la validación documental. Ni esta
suite ni SQLite acreditan la cobertura real de UTM, cierres económicos o
relaciones Opportunity en producción.

La cobertura de exclusiones económicas de Comisiones mantiene la suite completa
en SQLite y añade `CommercialCommissionDashboardTest --filter=exclusion` a los
jobs existentes `october-provisional-mariadb` y `october-provisional-mysql`.
Estas ejecuciones usan los motores reales efímeros de cada job y acreditan la
comparación exacta de IDs, la auditoría aplicada/no presente y los recortes de
Área Manager; no sustituyen la suite SQLite ni crean un workflow adicional.

La atribución temporal de Financieros mantiene además
`tests/Integration/FinancialCommissionAttributionMariaDbTest.php` en esos mismos
jobs MariaDB 11 y MySQL 8.4. La prueba usa procesos PHP con conexiones
independientes y una base efímera, y comprueba FK, seed idempotente, rechazo sin
fila ancla, altas y transiciones concurrentes, intervalos sin solapamiento,
rollback, reintento y fechas duplicadas. El flag
`FINANCIAL_COMMISSION_CI_TEST=1` junto con `CI=true`, `GITHUB_ACTIONS=true` y la
base `informes_testing` impide dirigirla accidentalmente a producción. Esta
cobertura no sustituye la suite SQLite ni acredita Salesforce real.

Los jobs aislados `stock-mariadb-10-6` y `stock-mysql-8-0` ejercen la migración
de identidades de Stock, los tests de consolidación/mutex y
`tests/Integration/StockDelegationMariaDbTest.php` con `pdo_mysql`, bases de
pruebas dedicadas y `CACHE_STORE=database`. La prueba de integración exige un
flag opt-in, host local y nombre de base con prefijo de pruebas; no debe
apuntarse a datos reales. Comprueba FK, índice, triggers de autoenlace,
recuperación parcial, reversión/reaplicación y contención entre procesos PHP.
Estos jobs no sustituyen la suite PHP completa, Pint, build, tests JS ni una
verificación productiva; si Docker o el cliente de base de datos no están
disponibles localmente, el bloqueo debe registrarse como pendiente y dejar la
ejecución al check remoto.

El job principal calcula Pint según el evento: usa `pull_request.base.sha` y
`GITHUB_SHA` en PR, `github.event.before` y `GITHUB_SHA` en `push`, y exige un
número de PR explícito más la consulta de su base y cabeza mediante la API en
`workflow_dispatch`. Valida ambos commits y falla cerrado si no puede resolver
la comparación; no usa la raíz del repositorio como fallback. La misma
disciplina de checkout y validación se aplica al workflow de integridad
documental.

Los pasos de preparación de los servicios efímeros MySQL/MariaDB de CI usan el
usuario root del contenedor únicamente para crear los triggers de integridad;
en MySQL 8.4 activan `log_bin_trust_function_creators` solo durante la vida del
contenedor. Las pruebas posteriores mantienen el usuario de aplicación
`informes`; no se concede `SUPER` a ese usuario ni se cambia la configuración
productiva de replicación. En producción, la migración debe ejecutarse con una
cuenta de despliegue autorizada por DBA y con el modo de replicación y
privilegios revisados previamente.

`StageInterestMonthlyConsolidationCommand.php` y su migración contienen
`interest` en el nombre y se mapean a Intereses, Reservas/Ventas, Llamadas y
Campañas. `InterestMonthlyConsolidationService.php` no coincide todavía con un
prefijo de servicio del mapa: una PR que lo introduzca debe declarar su ruta
exacta en `Docs-Outside-Paths`, con motivo y evidencia revisables, además de
actualizar los documentos de los cuatro informes. Esta excepción no declara
el staging como fuente de KPI ni como generación publicada.

## Límites

Las fixtures de pruebas deben incluir los destinos locales enlazados desde la
matriz vigente. La reconciliación del PR #85 conserva la propuesta de estado
actual de Campañas como documento pendiente: su fixture existe para verificar
el enlace, sin implementar Fase B. Una regresión comprueba que retirar ese
destino sigue produciendo un error de referencia inexistente.

El mapa por rutas es deliberadamente conservador: cambios en rutas compartidas
pueden pedir documentos de varios informes. Una ruta ejecutable sin mapa debe
mapearse o justificarse expresamente como ajena. No se infiere la semántica del
diff ni se verifica que las fórmulas explicadas sean correctas. La validez de
las justificaciones `none` y `unchanged`, la pertenencia real de un KPI a una
pestaña y el contenido de las fichas requieren revisión humana. La auditoría
inicial de la matriz sigue pendiente. Una PR puede alterar su propio validador;
la protección de rama y la revisión deben cubrir esos cambios. El validador
exige que workflow, script, pruebas, guía, agente e instrucciones de
mantenimiento se revisen junto con la guía y las pruebas de control. También
protege `.gitignore` y la CI principal por las razones anteriores. Ninguna de
estas comprobaciones sustituye la revisión humana del diff de esos archivos.

`AGENTS.md` exige actualizar `docs/ai/HANDOFF.md` tras toda modificación del
proyecto. No se añade aquí un bloqueo automático para ese archivo: el validador
opera sobre PR completas y no puede distinguir con certeza una corrección
editorial de una tarea funcional ni verificar que el contenido del handoff
describe la tarea. El agente principal debe revisarlo en el protocolo de
entrega; la revisión humana de la PR comprueba su presencia y exactitud.

### Mapeo añadido para configuración de estado actual de Campañas

`config/campaign_current_status.php` se mapea explícitamente al informe `campaigns` en el validador y su prueba de regresión; pertenece al contrato de estado operativo del detalle, aunque no modifica KPIs económicos. Las modificaciones del motor central `OperationalTaskCatalog`, `OperationalTaskService`, `OperationalTaskHealthService` y `routes/console.php` requieren declarar las rutas exactas en `Docs-Outside-Paths` cuando su diff se limita a activación/reserva/supervisión de tareas, además de documentar Campañas por las rutas funcionales mapeadas. La excepción no elimina la revisión humana ni permite omitir cambios reales de informes.

La configuración `config/campaign_operational.php` también se mapea explícitamente a
`campaigns`, porque contiene únicamente el flag y los parámetros del orquestador
operacional; su asignación se protege mediante una prueba documental de regresión.

La configuración `config/campaigns.php` se mapea explícitamente a `campaigns` porque
es el registro canónico de cuentas publicitarias, ámbitos y capacidades del informe
de Campañas. Cualquier cambio en sus pares plataforma/cuenta debe revisar el
aislamiento backend, la cobertura por cuenta y los snapshots económicos cerrados; no
se debe justificar como ruta ajena mediante `Docs-Outside-*`.

### Servicios mensuales de Interests

`InterestMonthlyRecoveryService.php`,
`InterestMonthlyMaterializationService.php` y
`MonthlyInterestActivityRecoveryService.php` están mapeados explícitamente a
`interests`.
La fuente operativa de actividad `OperationalInterestActivitySync.php`, su
CLI, las migraciones de calidad/actividad y las clases de identidad/calidad
pertenecen también a `interests`. Su recuento provisional no modifica por sí
solo la fuente telefónica de Llamadas ni los lectores económicos o de
Campañas; no documentarlo como KPI oficial o llamada atendida.
Sus cambios en verificación, preparación, revisiones o F5 mensual obligan a
revisar `docs/reglas-negocio-leads.md` y la trazabilidad correspondiente de la
matriz; no deben quedar como rutas funcionales sin mapa. Un cambio en el
comando compartido `SyncCurrentMonthInterestsCommand` mantiene además la
revisión de Reservas/Ventas, Llamadas y Campañas, aunque sus lectores oficiales
no consuman estos journals provisionales.

### Comando compartido de sincronización de Opportunities

`app/Console/Commands/SalesforceSyncOpportunitiesCommand.php` se mapea
explícitamente a `reservations`, `campaigns`, `commissions` y `stock`. El nombre
plural del comando no coincidía con las reglas por prefijo del sincronizador y
su cambio quedaba como ruta funcional sin mapa. El comando registra la ejecución
de una fuente compartida: al cambiar sus estadísticas, cobertura o manejo de
fallos, se revisan los cuatro documentos funcionales, aunque el diff no cambie
las fórmulas o universos de todos ellos. La matriz solo se actualiza cuando la
evidencia permita revisar trazabilidad o contratos KPI; una nota de no impacto
debe explicar concretamente las reglas preservadas. La prueba del validador
debe mantener este alcance para evitar que el comando vuelva a quedar sin mapa.

### Comandos de evidencia acotada de Comisiones

`SalesforceSyncCommercialCommissionAppointmentEvidenceCommand.php` y
`SalesforceSyncCommercialCommissionProductDeliveriesCommand.php` se mapean a
`commissions`. Ejecutan réplicas manuales y acotadas para auditoría, no cambian
por sí solos fórmulas, KPIs ni cierres. La documentación de Comisiones debe
explicar la evidencia y sus límites; la matriz solo cambia si cambia un contrato
KPI.

### Generaciones de Interests (PR #92)

El prefijo `app/Services/Salesforce/InterestGeneration` se mapea explícitamente
al conjunto Interests, Reservas/Ventas, Llamadas y Campañas. Store y Reader
modifican persistencia, publicación y fuente compartida; su nombre no debe hacer
que se omita el impacto documental. La prueba del mapa mantiene ese alcance.
La fixture documental incluye `docs/salesforce-interest-generations.md`, destino
enlazado por la matriz de trazabilidad. Las verificaciones estructurales no
certifican la consistencia del pipeline ni su rendimiento; requieren pruebas
funcionales y revisión de los límites de certificación del runbook.

El proveedor de servicios, cliente Salesforce y retención transversal se mapean
conservadoramente a los seis informes; el prechequeo mensual a Interests y
Reservas/Ventas, y las proyecciones SEO a Interests y Campañas. Sus cambios
compartidos requieren revisión documental aunque no modifiquen una fórmula.

La CI principal crea un `.env` vacío únicamente en el checkout efímero de pruebas,
antes de migrar la SQLite sintética; la configuración de test llega de las
variables del job. Este archivo evita avisos de ausencia de `.env`, no importa
configuración local ni secretos de producción. El cambio del workflow exige
revisión conjunta de guía y pruebas documentales por pertenecer a los controles
críticos; no exime de ejecutar la suite funcional completa. Los jobs de
compatibilidad de base de datos deben estar aislados, usar sólo datos sintéticos
y no conectarse a producción.
Antes de construir los assets, la CI limpia las vistas Blade compiladas del
checkout efímero. `resources/css/app.css` las declara como fuente auxiliar de
Tailwind, pero su contenido depende de los tests; limpiar ese estado evita que
el hash de `public/build` cambie entre ejecuciones sin cambios de código.
La proyección provisional mensual de Intereses se prueba también en el job
MariaDB 11 mediante `MonthlyInterestProvisionalReaderTest`; esta comprobación
cubre la compatibilidad del lector y su evidencia sin ejecutar Salesforce real.
El job focalizado `october-provisional-mysql` usa MySQL 8.4 con `pdo_mysql` y
ejecuta el endpoint de octubre bajo el modo SQL estricto para detectar
incompatibilidades entre `DISTINCT` y `ORDER BY`; no sustituye las pruebas
MariaDB ni se conecta a producción.

### Artefactos generados de frontend

Los ficheros versionados bajo `public/build/` son artefactos de despliegue,
no documentación ni código fuente funcional. Una compilación canónica puede
eliminar o renombrar sus hashes obsoletos; el validador permite esas operaciones
únicamente cuando el origen y el destino permanecen dentro de
`public/build/`. Mantiene bloqueadas las eliminaciones o renombrados de
documentación, código, controles y cualquier cambio de tipo Git, y la
verificación de assets comprueba después que los manifiestos y las referencias
queden completos.

El rollback de un build debe preferir un commit Git compatible. Si se usa un
TAR como contingencia, el runbook de producción exige metadatos de commit,
validación aislada del inventario y de ambos manifests, conservación del build
actual y restauración ante fallos parciales; nunca se extrae directamente sobre
`public/build` ni se usa npm/Vite en producción.

### Infraestructura local de testing y controles de documentación (Fase 04.3)

Los cambios en `AGENTS.md`, `docs/ai/TESTING_PROTOCOL.md` o los launchers de
testing se consideran cambios de control documental aunque no afecten a los
seis informes. La descripción de la PR debe conservar el contrato literal
`Docs-Impact: updated` y `Docs-Matrix-Impact: unchanged`, justificar que no
cambia la matriz KPI y enlazar la evidencia del handoff y del protocolo. La
validación se ejecuta en `tests/documentation/` y no se modifica el validador
para silenciar un fallo.

La guía funcional no debe afirmar que el setup local aísla la red: el límite
solo evita credenciales, configuraciones, cachés y rutas externas conocidas.
Las comprobaciones de `scripts/testing-env.ps1`, el preflight fail-fast y el
runner seguro se documentan en `docs/ai/TESTING_PROTOCOL.md`; la matriz de
trazabilidad solo se modifica si cambia el comportamiento o la procedencia de
un KPI de los seis informes.

La integración desde `main` debe conservar simultáneamente la política de
assets versionados y la evidencia de testing. Si un merge actualiza
`composer.lock`, `package-lock.json`, workflows o `public/build`, se revisan
sus referencias y checks sin reescribir la historia ni introducir una
excepción documental para ocultar conflictos.
