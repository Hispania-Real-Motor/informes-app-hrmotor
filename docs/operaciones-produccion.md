# Operaciones de producción

## PR #201 — despliegue controlado de integridad de Comisiones (preparación)

Esta sección describe requisitos, no autoriza el despliegue ni operaciones
productivas desde Codex. La entrega añade la migración aditiva
`2026_12_22_090000_add_adjustment_workflow_tracking.php` y depende de la
migración existente de `idempotency_key`; ambas deben aplicarse con una cuenta
DBA autorizada después de verificar backup, privilegios, FKs, índice único y
compatibilidad MySQL/MariaDB. No ejecutar sincronizaciones Salesforce,
regularizaciones reales, pagos, reaperturas ni modificaciones de snapshots como
parte del release.

### Actualización de penalizaciones comerciales — 2026-12-24

Esta corrección no añade migraciones ni cambia fórmulas, snapshots, permisos o
cierres. Sí modifica la vista, el JavaScript y la hoja `Comerciales` del XLSX:
el descuento se presenta como importe nominal y como impacto ajustado por
`delivery_bracket_percent`; `total_penalties` sigue siendo el bloque posterior
de garantías, reseñas y financiación. Código, `manifest.json`,
`fonts-manifest.json` y todos los assets referenciados de `public/build/` deben
publicarse juntos. El build se genera en desarrollo/CI con Node 22.12.0; no se
ejecuta npm, Vite ni sincronización en producción.

Antes de una ventana autorizada, comprobar que el SHA publicado coincide con
la rama aprobada, que `public/build/` está limpio y que
`npm run verify:assets`/el control equivalente no detecta referencias faltantes
o archivos sin referencia. Hacer smoke tests read-only de pantalla, selector,
ordenación, exportación XLSX y permisos; no registrar ajustes reales ni
modificar snapshots. Si falta un importe o el tramo de entregas, `Pendiente`
es el estado esperado; no corregirlo con ceros manuales.

### Requisitos adicionales de esta corrección

Esta fase no añade migraciones. Antes de registrar una
regularización individual, Administración debe comprobar en lectura el
snapshot definitivo de Comerciales y localizar un detalle único por
beneficiario, compra, salida, matrícula y mes. Para el caso de Jesús Herrera,
la evidencia de 05/10/2026 a 28/10/2026 son 23 días y 20 EUR; sin importe
anterior acreditado, el formulario correcto es `original_amount=0`,
`correct_amount=20` y `amount=20`. Los 50 EUR de otras operaciones permanecen
fuera de esa identidad. Si el snapshot solo contiene un agregado, no se debe
introducir una cifra manual: se conserva el bloqueo y se aporta evidencia
externa autorizada por el procedimiento empresarial antes de reintentar.

Para un cierre mixto de Delegaciones, verificar primero readiness real, que las
filas calculadas sigan calculadas, que las incidencias históricas solo afecten
las filas autorizables y que el mapa aceptado tenga una entrada por tienda sin
duplicidades. La aprobación y el XLSX deben consumir el snapshot congelado; no
se debe reconstruir un definitivo ni corregir sus `NULL`.

La comprobación operativa de Financieros mantiene
`SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false` hasta disponer del
contrato Salesforce VN/VO real. El flag desactivado no recupera la lógica
anterior ni habilita heurísticas o sincronizaciones; los snapshots definitivos
anteriores y sus exportaciones históricas sí deben seguir leyendo su payload.

Antes de publicar, comprobar que el commit, `composer.lock`, PHP 8.3+ para
Pint/dependencias de desarrollo, manifests y `public/build/` corresponden al
release. El JavaScript y la vista de este informe cambian; el build debe
generarse en desarrollo/CI con Node 22.12.0 y sus assets deben viajar con el
código. No ejecutar `npm install`, `npm ci` ni `npm run build` en producción.
Sí requiere regenerar caché de rutas y vistas si el entorno las utiliza,
además de la caché de configuración por el nuevo flag.

Secuencia autorizada mínima:

1. Verificar `git rev-parse HEAD`, estado limpio, backups y migraciones
   pendientes; hacer `php artisan migrate --force` en la ventana aprobada y
   confirmar las nuevas columnas/índice sin ejecutar datos de negocio.
2. Ejecutar el procedimiento Composer habitual con el lockfile publicado;
   después `php artisan optimize:clear` o la secuencia equivalente de cachés de
   la plataforma, y regenerar las cachés de rutas/vistas/configuración.
3. Confirmar que `SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED` sigue
   desactivado salvo certificación documental del contrato real. Desactivado
   significa Financieros pendiente; no restaura lógica anterior ni activa
   heurísticas.
4. Hacer smoke tests read-only: acceso por rol, gestión unificada,
   exportación general con Financieros no certificable, exportación financiera
   específica en conflicto, detalle de cierres y lectura de ajustes. No
   registrar ni autorizar un ajuste real.
5. Registrar el SHA, resultado de migración, manifests, cachés y checks de CI.

Rollback: restaurar código y configuración del release anterior como unidad,
sin ejecutar `git reset --hard`, `git clean -fdx` ni `migrate:rollback` como
procedimiento habitual. Conservar las columnas, el índice, auditoría,
regularizaciones y snapshots; la aplicación anterior ignora de forma segura
las columnas nuevas. Si el problema es de caché, invalidar/regenerar solo las
cachés del release y detener el tráfico según el procedimiento normal. Una
reversión de esquema requiere un plan DBA separado y no debe borrar evidencia.

## Roster Store Manager: sincronización desde Salesforce local (preparación)

Esta integración queda preparada para revisión y **no autoriza una ejecución
productiva desde esta entrega**. No ejecutar Salesforce, no aprobar noviembre,
no modificar cierres y no usar el propietario actual para reconstruir historia.

En una ventana aprobada, comprobar primero el commit, backups, permisos y
esquema. Aplicar las migraciones aditivas
`2026_12_10_090000_add_source_value_to_commercial_delegation_snapshots.php`,
`2026_12_10_100000_allow_multiple_roster_sources.php` y
`2026_12_10_110000_add_last_observed_at_to_commercial_delegation_snapshots.php`
mediante el procedimiento normal de despliegue; no hacer rollback para
desactivar la funcionalidad ni eliminar evidencia. La ejecución prevista es la
existente:

```text
php artisan salesforce:sync-monthly-commercial
```

### Antigüedad de Comisiones y excepción `User.CreatedDate` (preparación)

Desde `2026-11-01`, la liquidación de **Comisiones → Delegaciones** requiere
evidencia laboral Salesforce local aprobada. La configuración literal
`SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD=CreatedDate` es una excepción
empresarial controlada, no una selección automática: la metadata de
`describe('User')` debe confirmar el campo exacto, accesible y de tipo
`date`/`datetime`. La detección semántica ordinaria sigue excluyendo
`CreatedDate`, login, actividad, Opportunity, delegación y tienda.

En una ventana autorizada, antes del sync mensual:

1. Comprobar el release, permisos y migración aditiva de evidencia laboral
   `2026_12_09_120000_add_employment_evidence_to_salesforce_users_table.php`.
   Verificar la configuración efectiva sin imprimir el `.env`, secretos ni el
   contenido completo de configuración. Si no se ha aprobado literalmente
   `CreatedDate`, detener esta ruta y usar el campo semántico empresarial
   previamente validado.
2. Ejecutar únicamente en esa ventana el diagnóstico read-only
   `php artisan commissions:discover-salesforce-user-employment-field` y
   comprobar que devuelve `status=approved`, `approval.business_approved=true`
   y la evaluación accesible `date`/`datetime` de `CreatedDate`. Un estado
   `approved_field_unavailable`, `unavailable` o cualquier valor no válido no
   autoriza la liquidación ni un fallback a `hr_employment_dates`.
3. Ejecutar el sync mensual ya existente solo después de la autorización:
   `php artisan salesforce:sync-monthly-commercial`. Revisar sus contadores,
   la procedencia `salesforce.User.CreatedDate`, los estados de evidencia y la
   idempotencia del refresco. La fecha se interpreta como fecha civil
   `Europe/Madrid`; nulos o valores no interpretables dejan la componente
   pendiente (`approved_missing_value`/`approved_invalid_value`).
4. Antes de preparar o cerrar noviembre, comprobar mediante la superficie de
   auditoría autorizada que la fila usa `employment_date_field=CreatedDate`,
   `employment_date_source=salesforce.User.CreatedDate` y estado `approved`.
   No registrar nombres, emails, User IDs, payloads Salesforce ni cifras
   productivas en partes o documentación. Un valor conservado físicamente tras
   una ejecución inválida es solo evidencia histórica de auditoría y no se
   reutiliza para calcular.

Esta excepción no reconstruye responsables ni intervalos de delegación. El
histórico de `salesforce_delegation_manager_history`, los snapshots y el roster
se validan con sus propias evidencias; `User.CreatedDate` no sustituye una
observación, un intervalo `history_verified` ni un responsable de cierre. No se
aplica a las otras cinco pestañas.

Para rollback o desactivación, no borrar columnas, snapshots ni filas y no
revertir migraciones. Cambiar la configuración solo mediante el procedimiento
aprobado a un campo laboral semántico validado o dejar la ruta sin aprobación,
reconstruir la caché de configuración según el despliegue y mantener la
liquidación pendiente hasta una nueva evidencia `approved`. Esta revisión no
ejecuta ninguno de estos comandos ni consulta Salesforce o producción.

El comando sincroniza usuarios, captura snapshots y después reconstruye el
roster desde la réplica local. Para una reconstrucción histórica explícita se
debe revisar y autorizar el rango `--from/--to` antes de ejecutarlo. La salida
debe conservar los contadores insertado/actualizado/sin cambios,
verificado/provisional y motivos pendientes; una alerta pendiente no se debe
convertir manualmente en verificada sin evidencia de cobertura. Si el roster
falla por esquema, escritura o validación técnica, el run general queda
  `status=completed` para conservar la disponibilidad de Leads, Tasks, Events y
  summaries, pero `stats.overall_status=partial`, el estado del roster queda
  `technical_failure` y el comando devuelve fallo para reintentar tras corregir
  la causa. Las sincronizaciones generales continúan de forma independiente.

Antes de certificar noviembre, conciliar los intervalos y las identidades
físicas. `Malga`, Málaga sin valor bruto distinguible, historias abiertas o con
huecos, usuarios ausentes en la réplica y transferencias mantienen el estado
provisional. La evidencia manual y automática se conserva por separado; una
ausencia en una ejecución incremental no autoriza borrado. Validar también que
Santa Bárbara tenga objetivo autorizado e identidad física independiente y que
la conciliación de Palma y compras/entregas de PR 179/180 siga sin incidencias.

El dashboard puede mostrar un total local provisional para diagnóstico, pero
solo el total definitivo y los intervalos `history_verified` son aptos para
liquidación. No hay sincronización Salesforce durante la lectura HTTP.

Un snapshot abierto solo es acreditable para noviembre si su
`last_observed_at` real alcanza el fin del mes. Si no alcanza ese límite, se
mantiene provisional con la causa visible; no se genera una baja retrospectiva
ni se usa la delegación actual. `User.CreatedDate` solo puede servir para la
antigüedad económica de Comisiones bajo la excepción controlada anterior; nunca
acredita por sí solo la historia del roster. Si la migración de esa columna
falta, detener la ejecución de roster como fallo técnico y no aplicar parches
SQL manuales en producción.

La migración `2026_12_10_100000_allow_multiple_roster_sources.php` sustituye la
unicidad histórica por una identidad con `source`. Antes de revertirla, comprobar
que no existen varias filas automáticas/manuales que colisionarían con el índice
antiguo; exportar el inventario técnico, resolver la procedencia mediante el
procedimiento aprobado y solo entonces revertir en una ventana autorizada. Nunca
eliminar filas para satisfacer el índice ni usar rollback como desactivación.

## Campañas: atribución operativa provisional por mes habilitado

Este procedimiento **no está autorizado para ejecución por el despliegue de
código**. Preparar el cambio en revisión; no ejecutar Salesforce desde HTTP ni
modificar cierres o atribuciones oficiales. Los meses nuevos usan el contrato
canónico `YYYY-MM` desde `2026-10`; la allowlist puede contener además el token
explícito `current`, que resuelve al mes natural vigente de `Europe/Madrid` al
leer la configuración. Los aliases y flags de octubre/noviembre son
compatibilidad histórica y no se reconoce una variable mensual específica de
diciembre. Ninguna de estas formas de allowlist demuestra disponibilidad.

1. En una ventana aprobada, verificar el despliegue (HEAD), backups,
   migraciones, esquema, permisos y configuración. Si falta la migración aditiva
   `2026_11_19_120000_create_campaign_operational_attributions.php`, aplicarla
   con `php artisan migrate --force` y comprobar
   `campaign_operational_months`, `campaign_operational_runs` y
   `campaign_operational_attributions`, incluidos índices y FKs. Si una DDL quedó
   parcialmente aplicada, inspeccionar el esquema antes del reintento; no borrar
   tablas ni registros. No usar rollback de migración como desactivación.
2. Añadir explícitamente el mes canónico a las allowlists autorizadas que
   correspondan: `CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` para Campañas y
   `SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS` si también se habilita la
   vista provisional de Leads/Intereses. Una allowlist solo permite solicitar o
   seleccionar el mes: no activa, publica ni certifica una atribución comercial,
   y no demuestra que exista evidencia.
3. Ejecutar `php artisan config:cache` en la ventana aprobada. No modificar el
   `.env` productivo desde el código ni introducir flags específicos de diciembre.
4. Verificar que Laravel reconoce el mes como habilitado, para cada dominio que
   se vaya a usar, mediante el resolutor central. Por ejemplo, sustituir
   `<YYYY-MM>` y comprobar que el resultado es `true`:

   ```text
   php artisan tinker --execute="var_export(App\Services\Reports\MonthlyOperationalPeriod::isEnabled(App\Services\Reports\MonthlyOperationalPeriod::CAMPAIGNS, '<YYYY-MM>'));"
   ```

   Si se habilita Leads/Intereses, repetir la comprobación con el dominio
   `MonthlyOperationalPeriod::LEADS`. Un resultado distinto de `true` detiene
   el procedimiento.
5. Validar las fuentes locales de Intereses y Campañas mediante lectura
   administrativa: run Interest activo, contrato UTM, proyección vigente,
   evidencia económica, runs de Opportunity y relación directa posteriores,
   fingerprints coincidentes y cutoffs compatibles. Un mes cerrado exige
   snapshot económico válido y no vacío; un mes abierto requiere cobertura
   válida por plataforma. Si falta concordancia directa/inversa, aceptar solo
   KPI de Opportunity indisponibles; no corregir relaciones manualmente.
6. Tras la autorización específica, preparar la atribución con:

   ```text
   php artisan campaigns:build-operational-attribution <YYYY-MM> --confirm
   ```

   La CLI es local y no consulta Salesforce. El build no mueve el puntero ni
   activa el resultado; un fallo conserva la versión activa anterior.
7. Inspeccionar el run preparado y sus incidencias: `interests_processed`,
   `attributions_count`, `opportunity_coverage_complete`, evidencia económica,
   versión, cobertura y cualquier advertencia. No continuar si el run está
   obsoleto o las fuentes ya no coinciden.
8. Solo después de la aprobación explícita, activar el run con:

   ```text
   php artisan campaigns:activate-operational-attribution <YYYY-MM> <run_id> --confirm
   ```

   La activación revalida las fuentes bajo bloqueo y transacción; un fallo
   conserva el puntero anterior. Habilitar el mes por allowlist no activa nada
   por sí solo. La automatización diaria puede activar únicamente si se habilita
   además su flag específico y la política de calidad lo permite; ese flag está
   desactivado por defecto.
9. Validar con un rol admitido por `ReportUserAccess::canViewCampaigns` la
   interfaz de Campañas y sus endpoints JSON existentes de resumen, detalle,
   rankings/comparativa y exportación:
   periodo, run/cutoff, plataformas, disponibilidad parcial, `no-store, private`
   y ausencia de ceros comerciales inventados. Validar la auditoría de
   atribución operativa y su CSV únicamente con Administración/Dirección; un
   lector funcional debe recibir `403`. Si se habilitó Leads/Intereses, validar
   también su vista y endpoints JSON con el control de acceso vigente.
10. Documentar la reversión retirando el mes de las allowlists, ejecutar de nuevo
    `php artisan config:cache` y seleccionar la fuente oficial cuando proceda.
    Conservar runs, filas, punteros y snapshots para auditoría; no borrar datos,
    ejecutar `migrate:rollback` ni tocar atribuciones oficiales. Si cambian
    Interest, Opportunity, relaciones o snapshots, la atribución activa queda
    obsoleta hasta reconstruirla y revalidarla.

**Reversión de lectura:** retirar el mes de las allowlists y limpiar/refrescar la
configuración mediante el procedimiento normal. Retirar la allowlist no elimina
los controles de integridad ni modifica el puntero; solo impide nuevas
selecciones/solicitudes. El intervalo operativo abierto no equivale a una
fotografía histórica al cutoff.
Para un mes cerrado, sincronizaciones posteriores de Meta/Google no cambian
la huella del cierre vigente; una modificación del contenido de su snapshot
económico sí la cambia, incluso sin alterar el número de filas.

### Fallback automático, acceso funcional y cadena diaria — 2026-12-23

La lectura ordinaria de `summary`, detalle y rankings intenta primero la fuente
oficial. Si el lector oficial no puede abrir la generación certificada de
Interests (`InterestDatasetUnavailable`), el backend solo cambia
automáticamente a la atribución mensual activa cuando la petición empieza en el
primer día de un mes `YYYY-MM` habilitado y su fecha final está vacía o dentro
del mismo mes. El servicio fija `source=operational` internamente; un rango
arbitrario no puede ensanchar el universo ni seleccionar otro mes.

Esta ruta abre la proyección mensual local mediante
`OperationalInterestSourceReader` y exige su run/proyección activa, contrato UTM
v2, evidencia económica y relaciones vigentes. No depende de la generación
oficial F2/F5 ni la certifica: F2/F5 siguen siendo el pipeline oficial y la
atribución mensual continúa marcada como provisional. Si el run activo o sus
huellas no pueden acreditarse, la lectura devuelve el payload seguro de
métricas de plataforma y un aviso; no convierte la ausencia de Interests en
cero.

El CSV ordinario de campañas conserva esa misma precedencia de fuente para
`exportRows()`: cuando la lectura automática queda en
`operational_provisional`, detalle, rankings y exportación parten del mismo run
y sus mismas filas. Si la proyección no puede acreditarse, la exportación no
degrada silenciosamente a una cobertura parcial de plataforma ni fabrica
Interests; mantiene el error de fuente no disponible. Esto es independiente del
CSV de auditoría de atribución operativa, cuyo acceso sigue restringido.

El gate de lectura es `ReportUserAccess::canViewCampaigns`. Administración y
Dirección conservan acceso y Marketing es el rol funcional demostrado por la
regresión para leer KPI provisionales. La lectura no concede acciones de
clasificación ni preparación de cierres. La auditoría de atribución operativa y
su exportación CSV tienen un gate adicional en servidor: con
`source=operational` solo Administración o Dirección; un lector funcional
recibe `403`. La auditoría KPI individual permanece separada y cerrada para la
fuente provisional.

La cadena de scheduler usa la tarea
`campaigns-sync-daily-operational` a las `20 9 * * *` de `Europe/Madrid`, con
ventana de 300 minutos y gracia de 120. Cuando
`CAMPAIGN_OPERATIONAL_DAILY_AUTOMATION_ENABLED` está habilitada, reclama y
ejecuta en este orden: `campaigns-sync-meta`, `campaigns-sync-google`,
`salesforce-sync-interest-operational-current`,
`salesforce-sync-opportunities`, `salesforce-sync-opportunity-interest-direct`
y `campaigns-sync-current-status`; después construye la atribución provisional.
Una dependencia fallida detiene la cadena antes de construirla. La tarea no
incluye `salesforce-sync-interest-reporting`, no tiene ejecución manual y no
publica por sí sola. La autoactivación requiere
`CAMPAIGN_OPERATIONAL_DAILY_AUTO_ACTIVATE_ENABLED=true`, permanece desactivada
por defecto y solo activa un run preparado cuando la cobertura de Opportunities
es completa y la política de calidad lo permite. Si una dependencia falla, el
puntero del último run activo permanece sin cambios; una preparación nueva no
puede sustituir una versión activa por una ejecución incompleta.

### Diagnóstico local, periodo implícito y presentación — 2026-12-23

La interfaz inicia Campañas en **Consolidado** y conserva un `business_scope`
explícito de la URL. El servicio backend mantiene el fallback fail-closed a
`hr_motor` cuando una petición no contiene ese parámetro; no se debe deducir un
negocio por el nombre de una campaña. La tabla de detalle muestra la columna
**Negocio** con la etiqueta ya resuelta por el payload o su traducción local.

El rango implícito, **Mes actual** y **Limpiar filtros** terminan en el último
día civil completo de `Europe/Madrid`. El día uno no debe generar una petición
de resumen: la interfaz muestra que aún no hay un día completo. La evidencia
de esta entrega cubre el fallback de fechas omitidas y el preset automático;
no se debe asumir que una fecha final explícita se recorta sin verificar la
validación correspondiente.

El diagnóstico que se abre con el permiso existente sigue siendo read-only y
sin llamadas a proveedores. Además de Meta y Google, presenta el último éxito
y el último intento de `salesforce-sync-interest-operational-current`. Si está
disponible la tabla local `campaign_operational_runs`, muestra el último run de
atribución completado, mes, cutoff, cobertura de Opportunities e incidencias.
Estos campos son evidencia técnica para investigar un desfase; no certifican
la fuente externa ni autorizan una sincronización, una reconstrucción o una
activación.

El selector de plataformas usa los logos locales de `/brand/` y conserva un
fallback textual accesible. Al desplegar frontend se deben publicar de forma
conjunta el código, `public/build/manifest.json` y los artefactos que el
manifest referencia (`app-nsHzapZ0.css`, `leads-dashboard-vjO-6WId.css` y
`campaigns-dashboard-6WHmzUcm.js` en este diff), comprobando que cada archivo
exista. No ejecutar sincronizaciones ni consultas productivas como parte de
esta comprobación.

## Campañas: revisión económica aditiva de un mes cerrado

Esta vía tampoco se ejecuta por el despliegue. Sirve para incorporar evidencia
corregida sin reabrir el cierre. En una ventana autorizada, comprobar primero
el commit, backups, permisos, esquema y migración
`2026_12_16_120000_create_campaign_investment_closure_reviews.php` y
`2026_12_16_130000_harden_campaign_investment_closure_reviews.php`. Aplicarlas
solo mediante el procedimiento normal de migraciones; no usar `down()`, borrar
revisiones ni modificar el snapshot certificado.

La Administración prepara una revisión mediante la ruta administrativa
`POST /informes/campanas/investment-closure/review`, indicando mes cerrado,
motivo, `source_cutoff_at`, `base_version`, `source_type` y filas económicas.
Para `provider` se deben indicar `source_run_ids`; para
`manual_adjustment`, `authorization_reference`. Cada fila debe conservar
`platform`, `account_id`, `campaign_id` y `campaign_name`, además de métricas
numéricas no negativas. El backend valida la identidad canónica, las cuentas
configuradas, la cobertura de runs y la igualdad de las métricas locales para
proveedor; guarda la versión como `prepared` y conserva `previous_row`.
Dirección y cualquier otro rol reciben 403. La preparación no cambia lo que ve
el dashboard.

Después de contrastar cobertura por cuenta, cutoff, duplicados y diferencias
contra el snapshot, la Administración aprueba exactamente la versión revisada
con `POST /informes/campanas/investment-closure/review/approve`. La aprobación
vuelve a validar la evidencia y rechaza una `base_version` obsoleta. Solo
entonces la lectura aplica, en orden, todas las revisiones aprobadas sobre el
snapshot y se invalida la caché del dashboard. El cierre sigue `closed`, su `snapshot_version` y su JSON
certificado permanecen iguales y los eventos de preparación/aprobación quedan
auditados. Si una cuenta nueva no tiene evidencia suficiente, debe permanecer
parcial o bloqueada con aviso explícito; no se añade una fila cero para aparentar
cobertura.

La revisión económica no sincroniza Meta, Google o Salesforce, no reconstruye
runs, no modifica atribuciones oficiales ni Comisiones y no sustituye el
staging versionado de la atribución operativa mensual. Antes de activar un run
operativo cuya huella económica haya cambiado, se debe preparar y validar una
nueva versión operativa; la versión activa anterior se conserva hasta esa
activación autorizada.

El workflow CI añade `CampaignOperationalAttributionTest` al job MariaDB 11.
Esta ampliación no sustituye PHPUnit completo ni el control de documentación.
Como `.github/workflows/ci.yml` es un control crítico, la PR debe declarar
`Docs-Impact: updated`; la descripción debe enumerar las rutas funcionales
sin mapa documental exacto en `Docs-Outside-Paths`, con razón y evidencia.

## Fuente operativa mensual de Interests: preparación de un mes habilitado (sin ejecución autorizada)

Esta sección describe la **nueva** CLI aislada
`salesforce:sync-interests-operational`; no es
`salesforce:sync-interest-monthly-current` ni modifica sus tres revisiones F2
completadas sin verificación. Se requiere despliegue y autorización
operativa separados antes de ejecutar cualquier paso productivo. El desarrollo
no consultó Salesforce ni modificó journals productivos.

**Preflight de despliegue:** confirmar HEAD, PHP 8.4, MariaDB 11, `APP_KEY`
vigente, espacio para dos lecturas y una versión adicional, permisos de
migración y allowlists revisadas. Los nuevos meses se expresan como `YYYY-MM`;
los aliases y flags de octubre/noviembre son compatibilidad histórica y no
existe una variable mensual específica de diciembre. Revisar backups y el estado de
`salesforce_interest_monthly_recoveries` sin reescribir IDs 2–4. Aplicar solo
en ventana autorizada la migración aditiva
`2026_11_16_120000_create_operational_interest_months.php` con
`php artisan migrate --force`; comprobar tablas e índices antes de ejecutar
Salesforce. No se necesita activar scheduler ni modificar el puntero de
`salesforce_interest_publication`. La migración tolera una reejecución de su
`up()` si ya existen sus cuatro tablas, pero no repara una tabla parcialmente
creada; inspeccionarla antes de reintentar. `down()` no borra evidencia.

**Primera ejecución supervisada**, después de autorizar lectura Salesforce y
presupuestar hasta 250 lotes keyset confirmados de 500 filas para extracción
y segunda lectura juntas, más preparación local por lotes. Cada lote aborta en
la décima página de continuación REST, y un 401 puede repetir una llamada. En
una ejecución sin reintentos el límite conservador es 2.500 páginas recibidas;
el límite acumulado del run es 300 consultas iniciadas, hasta 3.000 páginas
recibidas y 6.000 peticiones contando un posible reintento 401 de cada una. Los intentos fallidos reanudados en el mismo
cursor no incrementan el contador de lotes confirmados. Medir llamadas reales
y detener manualmente ante el presupuesto operacional aprobado.
`query_attempts` se incrementa antes de cada SOQL bajo fencing y limita a 300
los intentos acumulados de un run, aun tras reanudación. Un run agotado no debe
activarse ni repetirse sin revisar causa, presupuesto y una nueva versión.
Los comandos propuestos, solo tras autorización, son:

```text
php artisan salesforce:sync-interests-operational prepare --month=<YYYY-MM>
php artisan salesforce:sync-interests-operational status --run-id=<id>
php artisan salesforce:sync-interests-operational run --run-id=<id> --allow-salesforce-read
php artisan salesforce:sync-interests-operational status --run-id=<id>
```

`prepare` no llama a Salesforce. El puntero activo solo puede avanzar según
`(effective_cutoff_at UTC, run_id)`: gana el cutoff posterior y, a igualdad de
cutoff, el ID mayor. `prepare` rechaza un cutoff inferior al activo; `run`
rechaza una ejecución ya superada **antes** de consultar Salesforce, conserva
sus filas y checkpoints y registra `status=failed, error_stage=superseded`.
La activación repite la comparación dentro de la transacción que bloquea el
mes y cambia el puntero; una carrera tampoco puede volver a una versión
anterior. Un run fallido solo se reanuda si aún no está superado. No se debe
forzar el puntero manualmente ni borrar incidentes para reintentarlo.

`run` reanuda la fase y los cursores del mismo ID si falló y sigue vigente,
requiere el flag de autorización explícito y deja la última versión activa si
falla o es rechazado. El límite `MAX_REMOTE_PAGES_PER_BATCH=10` permite
**nueve páginas completas** por SOQL y rechaza la décima antes de persistir
ese lote; no significa diez páginas completas. Verificar `completed`,
`extracted = checked`, el
recuento `observed = admitted + quarantined`, las categorías de cambio y la
proyección activa antes de solicitar habilitar
`SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS`. Revisar incidencias individuales
solo en almacenamiento restringido, sin exportar IDs, huellas, nombres,
payloads o SQL a tickets/logs. La cuarentena por mapeo conserva identidad para
reproceso; cambios de hash admitidos reflejan última observación válida y su
categoría agregada, no certificación `as-of`. Confirmar que el puntero oficial,
F2M y F5 permanecen intactos. Un error de paginación, identidad, pertenencia,
SQL, presupuesto o lease exige **detener** y analizar; no activar una versión
incompleta ni restablecer el límite F2 estricto. Para una actualización posterior
del mismo mes se puede preparar otro run; el anterior queda como evidencia.

Tras aprobación independiente de visibilidad, añadir solo el mes canónico a
`SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS` y verificar
`/informes/leads?period=<YYYY-MM>`: fecha,
observados, admitidos, cuarentena, cambios, denominador activo, filtros,
`no-store, private`, 403 para no administradores y 503 para evidencia ausente o
incoherente. Sin el run adicional Task/Event, los recuentos de actividad y
gestión continúan no disponibles. La
actualización diaria puede usar `sync-current --allow-salesforce-read` **solo
tras autorización y activación operacional futura**; no hay entrada nueva de
scheduler en este cambio. Un mes anterior puede prepararse con `--month=YYYY-MM`,
pero observarlo ahora no reconstruye sus valores históricos de cierre.

**Extensión administrativa de calidad y actividad, tras aprobar su despliegue:**
aplicar las migraciones aditivas
`2026_11_17_120000_add_operational_interest_quality_snapshots.php` y
`2026_11_17_130000_add_operational_interest_activities.php` y
`2026_11_17_140000_add_operational_activity_quarantine.php` antes de servir
el código nuevo. Comprobar su estado e índices en MariaDB 11; `up()` tolera
repetición sobre esquema completo, pero una tabla parcialmente creada requiere
inspección manual, no reparación destructiva. Ninguna migración altera runs
completados. La versión operativa ya activa de #146 no tiene `interest_key` ni
identificador de clave: no preparar actividad sobre ella. Tras autorización
separada, crear una **nueva** versión de Intereses del mismo mes; mantener
visible la anterior hasta activar la nueva. El diagnóstico de calidad es solo
local y no consulta Salesforce:

```text
php artisan salesforce:sync-interests-operational audit-quality --month=<YYYY-MM>
```

Reconciliar su `total` con `eligible_active_matching`; registrar solo los
conteos de vacíos, `General`, desconocidos y reconocidos. El reparto de la
prueba sintética no describe los 4.431 registros productivos. `General` sigue
sin alias; no derivar procedencia del comercial. Revisar también en el estado
del run `soft_deleted_observed`, cuarentena y activos para explicar la
diferencia comunicada de siete filas. Para el cutoff visible, contrastar el
reloj UTC del host, zona PHP/Laravel, almacenamiento MariaDB y conversión a
Madrid con datos de operación; no desplazar timestamps históricos a mano.

**Actividad Task/Event**, solamente después de autorizar la lectura remota y
presupuestar hasta 3.000 consultas SOQL iniciadas y 3.000 páginas/lotes
confirmados por run, con un máximo de nueve páginas de continuación por
consulta y bloques de 250 `WhatId`:

```text
php artisan salesforce:sync-interest-activities-operational prepare --month=<YYYY-MM>
php artisan salesforce:sync-interest-activities-operational status --run-id=<id>
php artisan salesforce:sync-interest-activities-operational run --run-id=<id> --allow-salesforce-read
php artisan salesforce:sync-interest-activities-operational status --run-id=<id>
```

`prepare` fija exactamente el run activo de Intereses y no consulta Salesforce.
`run` permite reanudar un fallo con checkpoint y lease, pero rechaza una fuente
que haya sido sustituida. Inspeccionar `extracted`, `verified`, `quarantined`,
`coverage_complete`, `status`, `active`, `pointer_recorded`, `changed`, páginas
y presupuesto antes de interpretar agregados. `active=true` exige que el puntero
de actividad y la versión de Intereses sigan siendo compatibles; un puntero
histórico almacenado puede dar `pointer_recorded=true` y `active=false`.
La segunda lectura conserva cambios de contenido en filas admitidas; identidades
nuevas, ausentes y relaciones `WhatId` cambiadas incluso entre bloques de
extracción se registran individualmente
en cuarentena, sin publicarlas como verificadas. Las filas verificadas y las
incidencias se confirman con el checkpoint bajo el lease. No hay una fotografía
histórica ni garantía sobre cambios posteriores a la segunda lectura. Si la
cobertura es parcial, el dashboard identifica como **mínimos observados** los
recuentos del subconjunto admitido y comunica el número en cuarentena; un cero
no prueba ausencia total. Una ejecución parcial no sustituye la última versión
completa compatible, pero puede dar visibilidad acotada si no existe otra
compatible. La lectura HTTP solo usa el agregado de la versión compatible.
El fallo de actividad no modifica el puntero de Intereses. Las actividades se
relacionan con la cohorte de Intereses del mes seleccionado aunque ocurran en otra
fecha. No hay scheduler para esta CLI y su ejecución no habilita
gestión, comercial ejecutor, llamadas atendidas ni informes dependientes.
Medir llamadas/páginas/tiempo y carga SQL en la primera ejecución supervisada;
no hay benchmark productivo de este nuevo flujo. Para desactivar la vista,
retirar el mes de la allowlist y refrescar configuración sin borrar evidencia.

**Desactivación y rollback:** retirar el mes de
`SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS` (o devolver a `false` el flag
histórico del alias) y limpiar
caché de configuración según procedimiento de release; detener nuevas
invocaciones de la CLI. Conservar puntero, runs, filas, incidentes y proyecciones
para auditoría; no ejecutar `migrate:rollback`, `DROP`, limpieza de journals ni
repuntar manualmente. Volver al código anterior deja la vista mensual sin esta
fuente operativa y puede devolver 503, pero mantiene la evidencia previa. SQL
directo fuera de los escritores del circuito no está cubierto por invalidación
automática: restringir permisos de escritura y, ante intervención, desactivar
la vista y preparar/revalidar una versión nueva antes de volver a confiar en
ella. El primer despliegue debe medir tiempo, API y latencia HTTP con datos
reales antes de afirmar que noviembre funciona en producción.

## Alcance e inventario

Runbook para PHP 8.4 y MariaDB. Las secciones originales describen el entorno histórico de cPanel; la evidencia Docker vigente del 19/10/2026 se detalla en OPS-1 en producción. No se necesita Node/npm para servir los assets compilados.
Este hardening no modifica KPIs, fórmulas, cierres ni reglas funcionales.

- Web humana: `/login`, sesión Laravel y rutas bajo `reports.auth` más
  `report.access:<informe>`.
- API interna entrante verificada: `GET /api/comisiones_comercial`. El consumidor
  concreto no es identificable en el repositorio; debe confirmarse antes de
  retirar la credencial legacy.
- Integración saliente interna: reseñas con Basic Auth; no es una ruta expuesta.
- Otras salidas: Salesforce, Google Ads y Meta Ads mediante secretos de entorno.
- Ejecuciones: `report_sync_runs`, `failed_jobs` y `job_batches`.
- Payloads crudos con pruning seguro: `raw_payload` en `salesforce_users`,
  `salesforce_activities`, `salesforce_calls`,
  `campaign_platform_daily_metrics`, `salesforce_reviews`,
  `salesforce_vehicles`, `salesforce_logistics` y
  `campaign_platform_identifiers`.
- Payloads verificados pero no podables sin cambiar comportamiento:
  `leads_raw`, `salesforce_leads`, `salesforce_opportunities`,
  `salesforce_tasaciones` y `campaign_salesforce_leads`. Los consumen informes,
  reconstrucciones, backfills o snapshots; requieren materialización previa.
- Alertas: `operational_alerts` y el estado legacy
  `stock_availability_alerts`.
- Health `/up`: liveness de Laravel; no valida integraciones, colas ni frescura
  y no revela detalles internos.

## Lifecycle de Opportunities: runbook y cierre de 2026-09-08

### Operación reutilizable

La conciliación parte exclusivamente de Opportunities locales y consulta
Salesforce mediante `queryAll` por lotes. Ejecutar siempre dry-run antes de un
apply aprobado:

```bash
php artisan salesforce:reconcile-opportunity-presence --dry-run --limit=1000
php artisan salesforce:reconcile-opportunity-presence --apply --reason="Motivo operativo aprobado" --limit=1000
```

Continuar con `--after-id=<último-id-local>` cuando corresponda. Un apply que
confirma borrados reconcilia inmediatamente la validez local de Stock. Si esa
segunda fase falla después de persistir lifecycle, reintentar únicamente:

```bash
php artisan stock:reconcile-sale-validity
```

`query_all_deleted` significa borrado confirmado. Una
`presence_reconciliation_missing` es solo ausencia diagnóstica y permanece
reportable. `SystemModstamp` alimenta `salesforce_deleted_at` como evidencia
técnica; no es fecha contractual de borrado y nunca sustituye a
`salesforce_last_modified_at` (`Opportunity.LastModifiedDate`).

### Evidencia del cierre productivo

Tras desplegar PR #38 (`8231929cbda7427de40a163ef79e98f1e94c4be1`):

- dry-run inicial `e35e835d-0945-4aa3-9e5a-d3aa08edae29`: 40.724 filas,
  40.721 IDs encontrados, tres ausentes, 40.718 activos, tres borrados y seis
  cambios previstos; cero errores, conflictos concurrentes o refresh pendientes;
- apply `8fb4089e-20be-4353-b052-9d529a55ec26`: seis filas cambiadas, tres
  marcadas borradas y tres marcadas ausentes;
- dry-run post-apply `2ff8a397-0502-472b-969a-037122d83e09`: cero cambios y
  40.724 filas sin diferencias;
- Stock: 13.625 válidos, 326 inválidos, 66 duplicados y cero `unchecked`.

La inspección posterior confirmó que Salesforce devuelve `SystemModstamp` y
que el spelling anterior `SystemModStamp` dejaba nulo el timestamp, aunque el
estado de tres borrados ya era correcto. Tras desplegar PR #40
(`fe758b0dd7623acff35eb051b17b2b5072ec70b2`):

- dry-run de reparación `ba49a054-50c6-481b-8f26-146182152811`: tres cambios
  previstos, todos borrados confirmados, y ningún missing nuevo;
- apply `8b370540-60ad-4c53-bc86-981210cc91da`: tres filas actualizadas, sin
  concurrencias omitidas ni refresh pendientes;
- dry-run final `b68aa962-7c3c-4bda-87b8-b69410d13e44`: 40.724 filas, 40.721
  encontradas, tres ausentes, 40.718 activas, tres borradas y cero cambios,
  errores, concurrencias omitidas o reactivaciones pendientes;
- Stock final: 13.625 válidos, 326 inválidos, 66 duplicados y cero `unchecked`.

La prueba sintética prevista en sandbox no pudo ejecutarse. No debe registrarse
como superada. La evidencia productiva sí confirmó `queryAll`, los tres
borrados, sus valores reales de `SystemModstamp`, la persistencia posterior y
la idempotencia final.

Fase 7A y Fase 7B son operaciones históricas distintas: sus herramientas están
terminadas, pero no consta su ejecución. Este cierre de lifecycle no las ejecutó
ni las autoriza implícitamente.

## API interna de Comisiones

| Ruta | Método | Consumidor | Auth/autorización | Rate limit | Auditoría | Sensibilidad |
|---|---|---|---|---|---|---|
| `/api/comisiones_comercial` | GET | No verificable en repo | Basic por credencial activa | por integración | log diario estructurado | Salesforce User ID e importes |

Contrato: `salesforce_id` es obligatorio y escalar; `month=YYYY-MM` es opcional.
Con mes explícito solo se construye ese mes. Sin mes se usa
`CommissionMonthResolver` y se mantienen temporalmente los bloques legacy
`current_month` y `previous_closed_month`, además de la fila mensual canónica.
La fila procede exactamente de `commercials.summary_rows`: del snapshot si el
scope está definitivo y del dataset vivo para estados provisional, pendiente o
reabierto. La fila definitiva precede a cualquier validación del perfil, estado
o existencia actual del usuario. `200` con `row=null` queda reservado a un
Salesforce User ID exacto, activo y elegible sin fila; un ID inexistente,
técnico, inactivo o no elegible responde `404` cuando no hay fila congelada; mes
inválido o futuro responde `422`. Un dataset vivo con `ready=false` responde
`503` genérico sin incidencias internas y nunca fabrica importes cero, también
en la respuesta legacy sin `month`.

La ruta conserva, en este orden, `internal.api.audit`, `commissions.api.auth` e
`internal.api.throttle`. La auditoría conserva `X-Request-ID` y no registra query
completa, respuesta, `details`, Salesforce IDs, `Authorization` ni secretos.

La compatibilidad `COMMISSIONS_API_USER` + `COMMISSIONS_API_PASSWORD` se mantiene
durante la transición. La configuración recomendada es un JSON gestionado fuera
del repositorio en `COMMISSIONS_API_CREDENTIALS`:

```json
[
  {
    "integration": "identificador-no-personal",
    "credential_id": "2026-08-a",
    "username": "usuario-basic-acordado",
    "password": "valor-del-gestor-de-secretos"
  }
]
```

Rotación sin downtime: añadir otra entrada con nuevo `credential_id`, desplegar
configuración, limpiar caché, migrar el consumidor, verificar auditoría y retirar
la anterior. Varias entradas pueden compartir integración/usuario. Revocar
eliminando la entrada o con `revoked: true`. Nunca mostrar valores reales en
Tinker, documentación, logs o tickets.

Límites configurables: 120 peticiones autenticadas/minuto y 10 fallos de
autenticación/minuto por defecto. La auditoría registra integración, versión,
endpoint, método, fecha, resultado, status, duración y UUID; nunca IP, query
completa, body, `Authorization`, password ni cookies.

## Logging, cachés y retención

- Producción: `LOG_CHANNEL=stack`, `LOG_STACK=daily`, `LOG_DAILY_DAYS=90` y
  `LOG_LEVEL=info`.
- `laravel-YYYY-MM-DD.log` e `internal-api-audit-YYYY-MM-DD.log` rotan solo en
  `storage/logs`. Confirmar permisos y cuota de cPanel para 90 días.
- Un procesador redacta Authorization, Basic/Bearer, passwords, tokens, secrets,
  cookies, IDs de sesión y CSRF.
- Las cachés de Leads, Reservas/Ventas, Llamadas y Campañas tienen TTL de 10
  minutos; sus claves incorporan filtros/ámbitos o flags de diagnóstico. Los
  tokens Salesforce tienen clave técnica y TTL OAuth, sin exposición web.

`reports:prune-transversal-data` aplica:

| Política | Entidad real | Acción |
|---|---|---|
| payloads crudos, 2 meses | 8 columnas sin lecturas funcionales | `raw_payload=NULL`; conservar fila normalizada |
| ejecuciones correctas, 1 mes | sync runs completados y batches correctos | borrado por chunks |
| ejecuciones fallidas, 2 semanas | sync runs fallidos, failed jobs/batches | borrado por chunks |
| alertas resueltas, 1 mes | alertas operativas y Stock | borrar solo `resolved` |
| logs técnicos, 3 meses | canales daily y api_audit | rotación 90 días |

No elimina alertas abiertas, jobs pendientes, snapshots, cierres, eventos
económicos, atribuciones, históricos de Stock ni filas normalizadas. El comando
es idempotente, transaccional por chunk y ofrece `--dry-run`.

Se programa a las 00:30 `Europe/Madrid`, antes de la ventana pesada de las
01:00, con `withoutOverlapping(30)`. Los horarios funcionales existentes no
cambian. Cada tarea programada abre una alerta deduplicada al fallar y la
resuelve tras una ejecución correcta.

`withoutOverlapping(N)` limita la vida del lock, pero no termina un proceso
bloqueado. El límite real de proceso debe configurarse y monitorizarse en el
runner de cPanel tras medir cada comando; esa capacidad no es verificable en el
repositorio. Ante un lock aparentemente abandonado, confirmar primero que no
existe ningún proceso activo y solo entonces ejecutar
`php artisan schedule:clear-cache`. Nunca limpiar locks con una sincronización
en curso.

## Alertas administrativas

`/informes/alertas-operativas` exige administrador activo en backend, pagina 25
filas y filtra en servidor. Guarda mensaje sanitizado e identificador técnico,
sin bodies ni secretos. Stock deja de enviar email y de crear/actualizar Tasks
Salesforce; el criterio funcional de apertura/cierre no cambia.

## Configuración de producción

```dotenv
APP_ENV=production
APP_DEBUG=false
LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=info
LOG_DAILY_DAYS=90
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_ENCRYPT=true
REPORT_LOGIN_MAX_ATTEMPTS=5
REPORT_LOGIN_DECAY_SECONDS=60
COMMISSIONS_API_RATE_LIMIT_PER_MINUTE=120
COMMISSIONS_API_AUTH_FAILURES_PER_MINUTE=10
```

## Pre-migrate

Verificar un backup restaurable de base de datos, configuración/secretos y
`storage/app` necesario. El mecanismo cPanel no está verificado en el repo: no
iniciar hasta probar la restauración. Consultas MariaDB de solo lectura:

```sql
SELECT VERSION();
SELECT TABLE_NAME, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'salesforce_users','salesforce_activities','salesforce_calls',
    'campaign_platform_daily_metrics','salesforce_reviews',
    'salesforce_vehicles','salesforce_logistics','campaign_platform_identifiers',
    'report_sync_runs','stock_availability_alerts','failed_jobs','job_batches'
  )
ORDER BY DATA_LENGTH + INDEX_LENGTH DESC;

SELECT status, COUNT(*) total, MIN(completed_at), MAX(completed_at)
FROM report_sync_runs GROUP BY status;
SELECT state, COUNT(*) total, MIN(resolved_at), MAX(resolved_at)
FROM stock_availability_alerts GROUP BY state;
SELECT COUNT(*) old_raw_payloads FROM salesforce_users
WHERE raw_payload IS NOT NULL
  AND updated_at < DATE_SUB(NOW(), INTERVAL 2 MONTH);
```

Repetir la última consulta para las ocho tablas podables, sin seleccionar ni
exportar el JSON. Para las cinco tablas bloqueadas, medir volumen pero no
modificar datos hasta materializar y probar sus consumidores.

## Despliegue sin Node

1. Confirmar CI verde y artefacto con `public/build/manifest.json` y assets.
2. Verificar backup y consultas pre-migrate.
3. Pausar temporalmente el cron `schedule:run` desde cPanel; no lanzar jobs.
4. Desplegar código aprobado. Esta migración crea tabla e índices en tablas
   voluminosas: usar ventana controlada y mantenimiento mientras se mide el
   locking real. Cambios futuros puramente aditivos, verificados online, no
   requieren downtime por defecto.
5. Ejecutar, sin npm:

```bash
php artisan down --retry=60
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer audit --locked --no-dev
php artisan migrate --force --no-interaction
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan up
```

El audit debe finalizar sin advisories antes de continuar. Producción instala el
`composer.lock` aprobado; no se ejecuta `composer update` en el servidor.

6. Reanudar `schedule:run` y ejecutar solo checks/dry-run. No ejecutar sync,
   reprocesados, backfills, pruning real ni rotación real como parte implícita.

## Post-migrate

```bash
php artisan migrate:status
php artisan route:list --path=api
php artisan route:list --path=informes/alertas-operativas
php artisan schedule:list
php artisan reports:prune-transversal-data --dry-run --chunk=500
```

Tinker, sin secretos:

```php
config('app.debug') === false;
config('logging.channels.daily.days') === 90;
config('session.secure') === true;
config('session.http_only') === true;
collect(config('services.commissions_api.credentials', []))
    ->map(fn ($item) => collect($item)->only(['integration', 'credential_id', 'username', 'revoked']))
    ->values();
DB::table('operational_alerts')->select('state', DB::raw('COUNT(*) total'))->groupBy('state')->get();
```

```sql
SHOW INDEX FROM report_sync_runs WHERE Key_name = 'report_sync_runs_retention_idx';
SHOW INDEX FROM stock_availability_alerts WHERE Key_name = 'stock_alerts_retention_idx';
SHOW INDEX FROM failed_jobs WHERE Key_name = 'failed_jobs_retention_idx';
SELECT state, severity, COUNT(*) total
FROM operational_alerts GROUP BY state, severity;
SELECT COUNT(*) open_with_resolution FROM operational_alerts
WHERE state = 'open' AND resolved_at IS NOT NULL;
```

Verificar `/up` solo como liveness y una petición sintética autorizada por cada
integración, comprobando status, rate headers y audit log sanitizado.

## SEO/Analytics Lotes 2 y 3

Después de desplegar código y assets, sin ejecutar Node en producción:

```bash
php artisan migrate --force --no-interaction
php artisan config:clear
php artisan config:cache
php artisan seo:diagnose-integrations
php artisan seo:diagnose-integrations --live
```

Solo cuando el diagnóstico live confirme la fuente correspondiente:

```bash
php artisan seo:sync-search-console --days=120
php artisan seo:sync-salesforce-organic --days=120
php artisan seo:sync-ga4-organic --days=120
```

Desde ROT-5, `seo:sync-salesforce-organic` es una proyección local y no depende
del diagnóstico live ni de credenciales Salesforce. Antes de ejecutarla debe
existir un último `report_sync_runs` canónico de
`salesforce_interests/salesforce` en estado `completed` y con
`source_cutoff_at`; el comando falla de forma segura si F2 no cumple el
contrato o cambia durante la proyección. Search Console y GA4 sí conservan sus
diagnósticos remotos.

Verificar después `php artisan schedule:list`, los últimos `report_sync_runs` de
`seo_search_console`/`seo_salesforce_organic_interests`/
`seo_ga4_organic_conversions` y los
cutoffs mostrados en el panel. Para GA4, confirmar previamente property,
timezone, web streams y Key Events con el diagnóstico live; después verificar
`php artisan schedule:list` y el horario 05:45.
No copiar secretos a comandos, logs o documentación. Las migraciones son
aditivas; un rollback de esquema elimina datos SEO ya sincronizados y requiere
backup/análisis explícito, por lo que se prefiere rollback de código compatible
o forward fix.

## SEO/Analytics Lote 4 - Salud técnica

Antes del despliegue, definir sin inventar valores:

```dotenv
SEO_TECHNICAL_SITE_URL=
SEO_TECHNICAL_ALLOWED_HOSTS=
SEO_TECHNICAL_STRATEGIC_URLS=
SEO_TECHNICAL_SITEMAP_URLS=
```

`SITE_URL` es el origen público SEO, no `APP_URL`. Las otras variables son
listas separadas por comas; los hosts son exactos y sin wildcards. Validar con
el propietario SEO todas las URLs estratégicas y sitemaps antes de ejecutar.

Desplegar las migraciones aditivas y refrescar configuración, sin Node:

```bash
php artisan migrate --force --no-interaction
php artisan config:clear
php artisan config:cache
```

La primera comprobación es una acción manual explícita y realiza HTTP contra el
sitio configurado:

```bash
php artisan seo:sync-technical-health
php artisan schedule:list
```

Comprobar después el último `report_sync_runs.dataset=seo_technical_health`, los
contadores no sensibles, las tablas `seo_technical_urls` y
`seo_technical_url_checks`, y el panel Salud técnica. No ejecutar el comando si
el host, allowed hosts o sitemaps no han sido validados. El rollback de esquema
eliminaría el histórico técnico y requiere backup/análisis explícito; se prefiere
rollback de código compatible o forward fix.

## SEO/Analytics Lote 5 - Snapshots comparativos

La migración es aditiva y crea `analytical_metric_snapshots`. Desplegarla sin
ejecutar sincronizaciones implícitas:

```bash
php artisan migrate --force --no-interaction
php artisan config:clear
php artisan config:cache
```

Para disponer de D-364 desde el inicio, el backfill manual recomendado es:

```bash
php artisan seo:sync-search-console --days=400
php artisan seo:sync-salesforce-organic --days=400
php artisan seo:sync-ga4-organic --days=400
php artisan seo:build-analytical-snapshots --days=30
```

Los tres comandos de 400 días son una operación inicial explícita; el scheduler
de fuentes continúa en 120 días. Si no se ejecuta ese backfill, la comparación
semanal funciona con el histórico disponible y D-364 muestra `—`. Verificar sin
exponer identities ni secretos:

Los comandos de ingesta aceptan `--days=1..480`. El builder es distinto: acepta
`--days=1..90`, usa 30 cuando se omite la opción y su scheduler invoca ese
default para reconstruir 30 días. No ampliar el builder a 400 durante el backfill.

En despliegues posteriores a ROT-5, aplicar primero las migraciones que crean
`seo_salesforce_organic_interest_daily_metrics` y la versión de reglas vN+1.
Verificar después un F2 completo/estable, ejecutar la proyección Interest y solo
entonces construir snapshots/evaluaciones. No copiar ni reinterpretar filas de
`seo_salesforce_organic_daily_metrics`: esa tabla y sus identidades Lead son
histórico inmutable.

```bash
php artisan schedule:list
php artisan tinker
```

```php
DB::table('analytical_metric_snapshots')
    ->select('module_key', 'metric_key', DB::raw('COUNT(*) AS snapshots'))
    ->groupBy('module_key', 'metric_key')
    ->orderBy('metric_key')
    ->get();

DB::table('report_sync_runs')
    ->where('dataset', 'seo_analytical_snapshots')
    ->latest('started_at')
    ->first(['status', 'source_cutoff_at', 'stats']);
```

El `source_cutoff_at` del run del builder es un marcador local del máximo
procesado, no el closed-through de una fuente externa. Los snapshots no se
eliminan mediante pruning. El rollback de esquema destruiría histórico
comparativo; se prefiere rollback de código compatible o forward fix.

## SEO/Analytics Lote 6 - Evaluaciones versionadas

La migración es aditiva: crea `analytical_rule_sets`,
`analytical_metric_rules` y `analytical_metric_evaluations`, e inicializa
`seo_rules_v1` con seis reglas. No modifica snapshots ni ingestas. Las
evaluaciones capturan los inputs de clasificación y su fingerprint; los
snapshots siguen siendo proyecciones rolling actualizables.

```bash
php artisan migrate --force --no-interaction
php artisan config:clear
php artisan config:cache
php artisan schedule:list
```

Verificar el bootstrap sin mostrar identities de fuentes:

```php
DB::table('analytical_rule_sets')
    ->where('module_key', 'seo')
    ->get(['version_number', 'version_key', 'status', 'activated_at']);

DB::table('analytical_metric_rules')
    ->where('rule_set_id', DB::table('analytical_rule_sets')
        ->where('module_key', 'seo')->where('version_key', 'seo_rules_v1')
        ->value('id'))
    ->count(); // debe ser 6
```

Solo mientras `seo_rules_v1` sea la única versión activa puede ejecutarse el
backfill inicial:

```bash
php artisan seo:evaluate-analytical-snapshots --days=30
```

Después de crear v2 o superior no ejecutar backfills históricos: el contrato no
reinterpreta retroactivamente hechos antiguos. El scheduler ordinario evalúa
solo la situación actual a las 06:30 Europe/Madrid con lock de 120 minutos.
Comprobar la pantalla SEO, «Señales recientes» y el último
`report_sync_runs.dataset=seo_analytical_evaluations`. Un rollback de esquema
elimina configuración y auditoría; se prefiere rollback de código compatible o
forward fix.

Si una revisión de fuente actualiza un snapshot después de las 06:15, el panel
puede mostrar temporalmente «Evaluación pendiente de actualizar» en lugar del
estado anterior. El evaluador ordinario de las 06:30 actualiza el mismo registro
snapshot/rule set y su fingerprint sin crear duplicados. No intervenir ni copiar
manualmente clasificaciones durante esa ventana.

## SEO/Analytics Lote 7 - Correo ejecutivo diario

La migración aditiva crea settings, fotografías diarias y ledger de entregas.
No ejecutar ningún envío hasta validar el transporte real y configurar
destinatarios desde la aplicación:

```bash
php artisan migrate --force --no-interaction
php artisan config:clear
php artisan config:cache
php artisan schedule:list
```

Verificar en el entorno, sin imprimir `MAIL_PASSWORD`, las variables
`MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`,
`MAIL_FROM_ADDRESS` y `MAIL_FROM_NAME`. `log`, `array` y
`MAIL_FROM_ADDRESS=hello@example.com` no son operativos. Los destinatarios se
configuran como Administrador/Director en
`/informes/seo-analytics/configuracion`; no se almacenan en `.env`.

`schedule:list` debe mostrar `seo:send-executive-daily-email` a las 08:00
Europe/Madrid. Una validación manual opcional:

```bash
php artisan seo:send-executive-daily-email
```

Ese comando cuenta como el envío real del día. El scheduler posterior no lo
duplica. Verificar `seo_executive_daily_reports`,
`seo_executive_email_deliveries` y
`report_sync_runs.dataset=seo_executive_daily_email` sin copiar emails ni
secretos a logs o tickets. Un delivery `sending` residual no se reintenta
automáticamente: confirmar primero con el proveedor si aceptó el mensaje y
resolverlo mediante procedimiento manual controlado. Si el proveedor confirma
la aceptación, registrar la entrega como `sent` y conservar la fecha; solo si
confirma que no fue aceptada puede devolverse a `failed` para reintento. No
resetear `sending` a ciegas. Un `confirmation_pending_count` positivo indica que
SMTP retornó correctamente pero no pudo verificarse la transición local a
`sent`; el comando falla y ese delivery permanece no reintentable hasta esta
reconciliación. Se prefiere rollback de código compatible o forward
fix; revertir la migración elimina trazabilidad.

## HTTPS detrás del reverse proxy

Producción debe declarar el origen público y únicamente las IP/CIDR reales desde
las que el contenedor recibe tráfico del reverse proxy:

```dotenv
APP_URL=https://informes.app.hrmotor.com
TRUSTED_PROXIES=<ip-o-cidr-real-del-proxy>
```

`TRUSTED_PROXIES` admite varios valores separados por coma. No usar `*`. El
reverse proxy debe enviar como mínimo `X-Forwarded-Proto: https` y conservar el
host público mediante `X-Forwarded-Host`; Laravel ignora estas cabeceras cuando
el origen no pertenece a la lista confiable. Tras cambiar configuración:

```bash
php artisan optimize:clear
php artisan config:cache
```

Verificar las seis pestañas de Comisiones, cambio de mes, exportaciones y los
formularios de preparación/aprobación/reapertura. Ninguna URL renderizada debe
comenzar por `http://informes.app.hrmotor.com`. Si Laravel sigue detectando
HTTP, comprobar en el proxy la presencia de `X-Forwarded-Proto: https`; no
compensarlo con `forceScheme` ni reemplazos de texto.

## Rollback y pendientes

- Preferir rollback de código si el esquema aditivo es compatible.
- Ante migración parcial, conservar evidencia y aplicar forward fix explícito.
- Rollback de esquema solo tras analizar la migración concreta y el backup;
  nunca `migrate:rollback --step=N`.
- `2026_08_11_130000` deja de ser reversible cuando `operational_alerts`
  contiene datos; su `down()` elimina la tabla. Los índices solo se retiran por
  nombre tras analizar carga.
- Confirmar propietario/tráfico de consumidores antes de retirar legacy o bajar
  límites; medir los 11 índices añadidos a tablas existentes en una copia
  MariaDB 10.6; confirmar cuota de logs.
- Definir en cPanel límites de proceso y alerta de cron colgado. Los callbacks
  detectan el código de salida, pero no sustituyen un heartbeat externo.
- No existe readiness profunda; diseñarla solo con dependencias y permisos
  acordados, sin exponer detalles.

## OPS-1 — Verificación y recuperación operacional (2026-10-15)

Antes de habilitar el panel, comprobar el worker ACTUAL; una validación histórica
del worker default no certifica la cola nueva. Catálogo completo y exclusiones:
[OPERATIONS.md](ai/OPERATIONS.md). Solo admin activo puede ejecutar desde el panel;
Dirección no obtiene esta capacidad. Se mantienen los comandos/horarios anteriores.

### Despliegue previsto (no ejecutado por Codex)

1. Publicar código y public/build construido y revisado. Instalar Composer desde
   lockfile; no actualizar dependencias en producción.
2. Aplicar únicamente migraciones pendientes, revisando antes migrate:status.
   OPS-1 añade 2026_10_15_120000_create_operational_task_runs; no transforma datos
   funcionales. Mantener pausa controlada de cron/workers durante la publicación.
3. Regenerar caché de configuración según el procedimiento del entorno.
4. Provisionar y supervisar un worker dedicado, sin sustituir el default:

~~~bash
php artisan queue:work operations --queue=operations --timeout=14400 --tries=1 --sleep=3
~~~

   operations es conexión database con retry_after 14700 s. El timeout del Job es
   14400 s y un solo intento. El supervisor debe permitir terminación ordenada
   superior a 14400 s; comprobar soporte real de timeouts/señales en el host.
   Cron y Queue deben compartir BD de aplicación; validar DB_QUEUE_CONNECTION y
   DB_QUEUE_TABLE existentes sin imprimir sus credenciales. No usar sync/deferred.
5. Reiniciar los workers con el mecanismo de despliegue existente y reactivar
   cron una vez aplicadas las tablas. No ejecutar sincronizaciones de prueba.

### Checks concretos sin sincronizar ni enviar correos

~~~bash
php artisan migrate:status
php artisan schedule:list --timezone=Europe/Madrid
php artisan queue:failed
~~~

Comprobar en el supervisor que el proceso dedicado está activo con los argumentos
anteriores y que el default sigue funcionando. Comprobar que cron invoca
schedule:run cada minuto con el PHP, usuario, ruta y entorno correctos. schedule:list
demuestra definición, no que cron haya ejecutado. Revisar el ledger tras dos
intervalos del monitor; no ejecutar schedule:run manualmente como un “check”,
porque podría ejecutar integraciones y correo reales.

Consultas de solo lectura (sin payloads ni contenido de failed_jobs):

~~~sql
SELECT task_key, active_run_id, last_run_id, last_success_id, last_failure_id
FROM operational_task_states ORDER BY task_key;

SELECT id, task_key, origin, status, queued_at, started_at, finished_at, exit_code
FROM operational_task_runs ORDER BY id DESC LIMIT 50;

SELECT queue, COUNT(*) AS pending, MIN(created_at) AS oldest
FROM jobs GROUP BY queue;

SELECT task_key, status, MAX(finished_at) AS last_finish
FROM operational_task_runs
WHERE task_key = 'operations-health' GROUP BY task_key, status;
~~~

Certificar cron observando nuevos éxitos de operations-health cada cinco minutos
y tareas diarias en sus ventanas reales. Certificar Queue mediante una operación
ordinaria autorizada por admin: el POST vuelve con En cola antes del inicio y el
mismo run pasa a running y terminal con actor humano. Esta prueba productiva la
realiza el operador autorizado; Codex no la ejecuta. No usar queue:retry sobre
runs expirados o terminales; crear una nueva solicitud desde el panel.

### Uso y estados

Abrir /informes/alertas-operativas con admin. Leer tarea, cron Madrid, margen,
último inicio/éxito/fallo, duración, origen y próxima ocurrencia. Marcar la
confirmación específica antes de Ejecutar. Actualizar estado manualmente; no hay
polling agresivo. El navegador no espera al comando. El historial está paginado.

Nunca ejecutado no significa Correcto. Una solicitud en cola >15 min requiere
revisar el worker; el Job caducado no ejecuta cuando vuelve el worker.
Running fuera de ventana o unknown conserva la reserva. Fallos y retrasos usan
alertas deduplicadas; un éxito vigente resuelve la condición stale. Una omisión
por configuración o lock no publica éxito. Consultar el ledger del dataset para
readiness: el ledger operacional solo certifica ejecución del contrato.

Si el propio cron se detiene no habrá nuevas evaluaciones: integrar supervisión
externa del último éxito operations-health. /up solo acredita liveness HTTP.

### Locks y tareas stale

1. Identificar active_run_id, origen, estado y tiempos sin inspeccionar payloads.
2. Comprobar procesos del scheduler y worker y su terminación real. No asumir
   que una ventana vencida equivale a un proceso muerto.
3. Si sigue vivo, esperar o aplicar el procedimiento de parada controlada del host.
4. Solo tras verificar que terminó y registrar intervención en el sistema de
   operaciones, liberar por CLI (no disponible por HTTP):

~~~bash
php artisan operations:release ID_DEL_RUN --confirm-stopped --reason=process_terminated --reference=OPS-123
~~~

La liberación deja fin fallido auditable y no resuelve stale como si hubiera
éxito. La intervención se identifica como CLI en el resumen; la identidad del
operador se registra externamente, no se inventa actor Sistema. No borrar filas,
no ejecutar cache:clear o schedule:clear-cache para saltarse una reserva.
Los locks internos son distintos; no borrarlos mientras pueda existir proceso.
Las ejecuciones ordinarias por CLI deben usar operations:run CLAVE para respetar
la misma exclusión y auditoría; un comando directo queda fuera de ese contrato.

### Rollback

Parar el consumo de operations y pausar cron según el procedimiento operativo;
comprobar que no quede un proceso largo antes de volver a código anterior.
Conservar ambas tablas aditivas y su evidencia. No ejecutar down ni rollback
genérico: eliminarían la auditoría. No reactivar jobs operations con código antiguo;
volver primero a una versión compatible y decidir su cancelación de forma
auditada. El worker default no se retira. No se requiere cambio de .env en este
lote; sí provisión explícita del worker y publicación de configuración/código.

Pendiente de certificación externa: procesos reales, BD productiva/InnoDB,
timeout/señales, cron, servicio supervisor y retención a escala. No se ha
desplegado, hecho push, ejecutado sincronización, backfill o enviado email.

## Dependencias verificadas en OPS-1

El audit inicial detectó un advisory de symfony/http-foundation y seis advisories
en herramientas npm de desarrollo. El lockfile fija http-foundation 8.1.9,
compatible con Laravel y con requisito PHP >=8.4.1; comprobar esa versión antes
de instalar en producción (el CLI local verificado usa PHP 8.4.21). El lockfile
npm corrige las versiones compatibles y los assets se han reconstruido con Vite
8.3.4. No se modificaron las fuentes de los demás dashboards. No ejecutar
composer update o npm audit fix en producción; desplegar los lockfiles revisados.

## Correcciones OPS-1 tras revisión 41c1e7a

Aplicar en despliegue la migración aditiva 2026_10_15_130000_extend_operational_observation_and_release_audit
antes de reactivar código/worker nuevos. No se ha aplicado en producción desde
Codex. Conservar sus columnas y auditoría durante un rollback; no ejecutar down.
No cambian horarios, opciones de sincronización ni cola operations.

La activación nueva empieza a exigir la primera ocurrencia cron futura más su
margen. Nunca ejecutado durante ese arranque no equivale a Correcto. Los estados
preexistentes conservan created_at como primera observación; no reciben un margen
nuevo. No reiniciar el historial ni rellenarlo con éxitos ficticios.

Para supervisión externa usar operations:check-health y capturar su código de
salida: 0 sin incidencias exigibles, 5 incidencias detectadas, 1 fallo técnico de
la evaluación. Para supervisar además la evidencia del propio monitor, consultar
last_completed_id de operations-health, cuyo run puede ser success o unhealthy:
ambos demuestran evaluación terminada; solo success demuestra evaluación sin
incidencias. operations:run retorna 3 para omisión iniciada, 4 para bloqueo o
terminación incierta y 2 para clave inválida. Nunca tratar esos retornos como
sincronización correcta. Clasificar 3/4 como diferimiento y 5 como señal de salud;
no crear alertas técnicas recursivas por esos resultados esperados. Si todo cron
se detiene, el checker debe invocarse desde un supervisor independiente; un
schedule:list correcto o un schedule:run con salida global 0 no acredita éxito.

La liberación ahora requiere motivo cerrado y rechaza running aún dentro de
ventana. La confirmación debe estar respaldada por comprobación externa de muerte
del proceso y sus hijos en todos los hosts; el reloj por sí solo no basta. El
principal registrado es el UID efectivo, si posix_geteuid está disponible; no es
identidad humana. En Windows se registra unverified_cli/null. Usar auditoría OS
autenticada y referencia OPS-NNN para atribuir una intervención humana. No pasar
nombres, emails, secretos o --actor. No hay endpoint web de liberación.

Consulta de auditoría, sin cuerpos ni datos personales:

~~~sql
SELECT run_id, task_key, actor_type, actor_identifier, reason, reference, released_at
FROM operational_task_releases ORDER BY id DESC LIMIT 25;
~~~

El composer.lock definitivo no cambia en esta corrección. Requiere PHP >=8.4.1;
composer check-platform-reqs --lock --no-dev pasa con el CLI local 8.4.21. El
composer.json conserva su restricción general histórica ^8.3, que por sí sola no
acredita compatibilidad con ese lock. Antes de desplegar verificar PHP y extensiones
por separado en web, CLI y worker, usando sus binarios/entornos reales y el mismo
check-platform-reqs. Un PHP 8.3 o 8.4.0 no es compatible con el lock. El operador
ha confirmado PHP 8.4.21 para web, CLI y worker (2026-10-15), compatible con el
mínimo del lock. No se han inspeccionado esos procesos ni sus extensiones desde
este entorno; esa comprobación sigue siendo obligatoria.

## OPS-1 en producción — evidencia comunicada el 19/10/2026

Esta sección actualiza las notas históricas anteriores sobre cPanel, provisión
pendiente y ausencia de pruebas del worker. La evidencia procede del operador;
Codex no accedió al host ni ejecutó comandos productivos. Los ejemplos siguientes
son procedimientos para operación autorizada, no acciones realizadas en este lote.

### Verificado por el operador

Host infra-01, proyecto aplicación app-informes, imagen local app-informes-app,
base Laravel app_informes en laravel-informes-db, red externa existente
app-informes_informes-network. Código compartido por bind mount de
/srv/production/laravel/app-informes a /var/www. Contenedores:
laravel-informes-app, laravel-informes-queue-worker, laravel-informes-db y
laravel-informes-ops-worker.

El worker default se conserva sin cambios:
php artisan queue:work --queue=default --sleep=1 --tries=3 --timeout=90
(incluye restablecimiento de contraseñas). OPS utiliza un proyecto Compose
independiente informes-ops, archivo /srv/production/laravel/ops-worker/compose.yaml,
contenedor laravel-informes-ops-worker, con:

~~~text
php artisan queue:work operations --queue=operations --timeout=14400 --tries=1 --sleep=3
~~~

Conexión Laravel operations, driver database, tabla jobs, cola operations,
retry_after=14700. Reinicio unless-stopped. Se verificó proceso PHP activo,
Running=true, Restarting=false, ExitCode=0, RestartCount=0. No publica HTTP;
usa la imagen y red existentes, el bind mount indicado, parada ordenada y
rotación de logs. No constan aquí valores exactos de stop_grace_period o de
rotación: contrastarlos con el archivo instalado antes de intervenir.

Prueba funcional comunicada: run 1622, salesforce-sync-delegation-managers,
manual, success/0; queued 2026-10-19 08:27:03, started 08:27:05, finished 08:27:06.
Demuestra consumo real de operations y auditoría; no demuestra reinicio del host
ni ejecución durante cuatro horas. Fechas del ledger en UTC según contrato de
la aplicación; conservar el timestamp original al contrastar evidencias.

### Cierre del incidente F2/F5 del 15/10/2026

La ausencia de bootstrap local hizo no evaluables Intereses y su métrica del
Resumen. El operador ejecutó la carga completa F2 y bootstrap F5. Son hechos
históricos, NO instrucciones de repetición para este correctivo:

| Evidencia | Resultado comunicado |
|---|---|
| F2 run 4281 | completed; 283932 intereses, 196640 activos, 87292 eliminados; cutoff 2026-10-15 14:45:15 UTC; sin errores declarados |
| F5 run 1 | completed; fuente F2 4281; 15129 actividades, 15114 relaciones resueltas, 15 no resueltas; errores 0 |
| Pipeline run operacional 28 | salesforce-sync-interest-reporting, success/0, 2026-10-15 15:05:02–15:05:15 |
| Fuentes posteriores | F2 4283 completed, F5 2 completed, IDs/cutoffs alineados |

El usuario confirmó que ambos dashboards cargaban resultados. No se reejecutan
cargas completas ni snapshots en este lote. Se mantiene el pipeline serial F2/F5.

### Investigación pendiente del incidente Interests F2 #5729

El operador comunicó que #5729 falló tras registrar 268.627 inserciones y
753 actualizaciones, con cuatro conflictos de origen de migración contra
propietarios locales. Esos contadores no identifican todas las filas afectadas
ni sus valores anteriores. El backup localizado del 27/10/2026 contiene cero
bytes descomprimidos y no es restaurable; no consta otra copia anterior
verificada. El operador comunicó después una copia completa del estado actual,
con gzip y checksum correctos y 105 tablas; no se ha probado su restauración y
la copia es posterior al fallo #5729. No acredita el estado anterior ni sirve
por sí sola para inicializar una generación certificada. El run completado
#5722 no demuestra que la tabla viva conserve su estado. No hay base
certificada para esta recuperación hasta verificar una.

La investigación debe realizarla personal autorizado, con evidencias
restringidas y resultados compartibles agregados sin identificadores sensibles:

1. Comprobar el estado efectivo del scheduler en el momento del despliegue;
   se comunicó que fue detenido manualmente, pero ese estado puede cambiar.
2. Preservar los runs, errores y una copia verificable del estado actual para
   investigación, sin modificar #5729 ni sus asociaciones.
3. Inventariar mediante lecturas los registros y versiones afectados en la
   medida que permitan las evidencias disponibles. Si aparece otra copia,
   comprobar su integridad, cobertura y restauración en aislamiento antes de
   usarla como referencia; cotejar también F5 y las dependencias del informe.
4. Contrastar individualmente los cuatro conflictos y sus propietarios con
   evidencia de origen en un canal restringido. Registrar la decisión y su
   autorización; no liberar ni reasignar orígenes por inferencia.
5. Evaluar distribución temporal de modificaciones y evidencia disponible para
   explicar el volumen consultado; el contador por sí solo no prueba una
   actualización masiva legítima.

La recuperación inicial aislada desde el estado actual dispone del procedimiento
descrito en [generaciones F2/F5](salesforce-interest-generations.md). Su uso
operativo requiere pruebas y revisión de cobertura, borrados, unicidad,
relaciones y alineación F5 antes de publicar. Una extracción actual no
garantiza reproducir una fotografía histórica. La investigación no
autoriza sincronizaciones reales, restauraciones ni reactivación del scheduler.

### Provisión y recuperación exclusiva de OPS

Las etiquetas Docker referían /srv/production/laravel/app-informes/docker-compose.production.yml,
pero ese archivo no estaba presente. No recrearlo, sustituirlo ni ejecutar un
Compose supuesto para app-informes. No utilizar comandos down globales.

1. Recuperar el YAML OPS exacto desde el host o un respaldo autorizado; no se
   incluye un supuesto YAML instalado en este repositorio. Revisarlo privadamente,
   sin copiar secretos a tickets, terminales compartidos o Git.
2. Comprobar imagen local, red externa y bind mount. Si falta la red, imagen,
   archivo o configuración de conexión, detenerse: no crear sustitutos por intuición.
3. Para reconstruir SOLO el worker a partir de un archivo nuevo aprobado, conservar
   proyecto informes-ops, nombre de contenedor, imagen, working directory /var/www,
   bind mount, red externa y comando indicados. No añadir puertos o dependencias
   que levanten/recreen DB, app o worker default. Heredar configuración por el
   mecanismo seguro revisado en el host, sin incrustar secretos en el YAML.
4. Aprobar parada ordenada acorde con una tarea de hasta 14400 s y revisar la
   rotación de logs y política unless-stopped. No se conoce aquí su valor instalado.
   No lanzar una segunda instancia mientras un proceso anterior pueda seguir vivo.
5. Arrancar exclusivamente el proyecto OPS con su archivo validado. El servicio
   exacto dentro del YAML debe comprobarse, no inferirse del nombre del contenedor.

Checks sin mostrar variables de entorno ni payloads (ejecutar solo con autorización):

~~~sh
docker image inspect app-informes-app --format '{{.Id}}'
docker network inspect app-informes_informes-network --format '{{.Name}}'
docker compose -p informes-ops -f /srv/production/laravel/ops-worker/compose.yaml config --services
docker compose -p informes-ops -f /srv/production/laravel/ops-worker/compose.yaml ps
docker inspect laravel-informes-ops-worker --format '{{.State.Running}} {{.State.Restarting}} {{.State.ExitCode}} {{.RestartCount}}'
docker top laravel-informes-ops-worker -eo pid,etime,args
~~~

Usar config --services, no volcar docker inspect/config completos: pueden incluir
secretos. Los argumentos del worker conocidos no contienen credenciales; no
compartir procesos ajenos. Para arrancar o parar SOLO OPS, después de comprobar
que el archivo define exclusivamente ese worker:

~~~sh
docker compose -p informes-ops -f /srv/production/laravel/ops-worker/compose.yaml up -d --no-deps --no-build
docker compose -p informes-ops -f /srv/production/laravel/ops-worker/compose.yaml stop
~~~

No ejecutar stop mientras exista trabajo vivo sin ventana y plan aprobados.
Tras caída, unless-stopped permite recuperar el contenedor cuando Docker vuelve,
pero no acredita terminación de hijos ni reanuda de forma segura un run unknown.
Primero comprobar procesos, reserva y jobs. No usar queue:retry en masa. Un job
operations tiene un intento; un worker muerto puede dejar reserva persistente.
El timeout 14400 es inferior a retry_after 14700; esta separación no demuestra
que un proceso o sus hijos hayan muerto. Mantener reservas inciertas hasta
verificación externa; operations:release exige --confirm-stopped y motivo cerrado.
No borrar jobs, reservas o locks para obtener estado verde.

Revisar logs acotados localmente (por ejemplo docker logs --since 30m --tail 100
laravel-informes-ops-worker), sin publicarlos sin sanitizar. Logs legacy de
integraciones pueden contener detalles externos; nunca subir el stdout completo,
.env, docker inspect completo o failed_jobs.exception/payload a tickets.

Consultas acotadas con acceso administrativo a la BD, sin secretos:

~~~sql
SELECT queue, COUNT(*) AS pending FROM jobs WHERE queue IN ('operations','default') GROUP BY queue;
SELECT id, queue, attempts, reserved_at, available_at, created_at FROM jobs
 WHERE queue='operations' ORDER BY id DESC LIMIT 20;
SELECT id, connection, queue, failed_at FROM failed_jobs
 WHERE queue='operations' ORDER BY id DESC LIMIT 20;
SELECT s.task_key, s.active_run_id, r.status, r.queued_at, r.started_at, r.finished_at
 FROM operational_task_states s LEFT JOIN operational_task_runs r ON r.id=s.active_run_id
 WHERE s.active_run_id IS NOT NULL LIMIT 22;
~~~

### Implementado por el correctivo del monitor (pendiente de desplegar)

La programación del monitor añade únicamente --scheduler al wrapper operations:run.
El comando de salud y el wrapper directo siguen devolviendo 5 ante incidencias.
En modo scheduler solo unhealthy/5 con inicio, fin, last_completed_id coincidente
y reserva liberada se traduce a salida de proceso 0. El ledger conserva unhealthy/5,
no actualiza last_success_id ni elimina alertas. Laravel deja de reportar un fallo
por esa evaluación técnicamente completada. Las otras 21 tareas no usan la opción;
se rechaza para cualquier clave distinta de operations-health.

Errores, códigos inesperados, catálogo/BD no disponibles, persistencia fallida,
reconciliación incompleta, ejecuciones no iniciadas y reservas perdidas conservan
salida no cero. 3/4 no se normalizan. Los fallos al finalizar ya no quedan atrapados
como si el run persistido fuera suficiente para acreditar toda la evaluación.
La comprobación extra por PK solo afecta al monitor programado; no escanea historia.

Alertas: scheduled_task_failure/scheduler es el contrato histórico; los fallos
actuales usan operational_task_failure/operations. Un éxito posterior de esa misma
tarea resuelve ambos tipos por fingerprint, conservando filas y resolución.
La ausencia de evidencia fresca abre operational_task_stale; para el monitor,
operational_monitor_stale. Un heartbeat unhealthy válido recupera técnicamente al
monitor, nunca a las integraciones. Fallo, omisión, queued o despliegue no resuelven
fallos de integración. No multiplicar chequeos completos por cada tarea recuperada.

### Validación posterior al despliegue y pendientes

No hay migraciones ni cambios de configuración de colas. Desplegar el código por
el procedimiento humano aprobado y recargar procesos que mantengan código antiguo
solo en ventana controlada. No usar queue:restart global indiscriminado: puede
afectar al worker default. No se autoriza aquí ninguna actuación en el host.

- Comprobar schedule:list --timezone=Europe/Madrid: 22 tareas, mismos cron/mutex;
  solo operations-health incorpora --scheduler. Comprobar cron externo cada minuto.
- Esperar una ocurrencia natural: comprobar ledger unhealthy/5 cuando existan
  incidencias, fin y reserva liberada. En logs/eventos del scheduler no debe aparecer
  fallo de ese monitor por código 5; sí deben seguir visibles los fallos técnicos.
- Supervisión externa mantiene operations:check-health: 5 incidencias, 1 fallo
  técnico, 0 sin incidencias exigibles. La ausencia total de cron requiere supervisor
  independiente y alerta por heartbeat; un schedule:run global 0 no prueba salud.
- Consultar alertas y últimos runs con los checks de diagnóstico siguientes; no
  resolver manualmente, reintentar jobs antiguos o ejecutar sincronizaciones para
  forzar verde. La prueba manual 1622 ya aporta evidencia de consumo de cola.
- Pendiente certificar reinicio real del host, tarea de cuatro horas, señales y
  parada ordenada bajo carga, valores efectivos de logging/grace del YAML y recuperación
  de huérfanos multihost. Nada de ello queda acreditado por Running=true.
- Rollback: volver al código previo conservando ledgers y configuración OPS;
  volverá el ruido de código 5, pero no borrar auditoría ni modificar default.

### Diagnóstico de las tres integraciones — evidencia histórica, no estado actual

| Tarea / hora Madrid | Comando y dataset | Evidencia comunicada (timestamp original) |
|---|---|---|
| seo-sync-ga4-organic / 05:45 | seo:sync-ga4-organic --days=120; seo_ga4_organic_conversions | scheduled_task_failure high, 2026-10-15 03:45:13 |
| seo-sync-search-console / 05:15 | seo:sync-search-console --days=120; seo_search_console | scheduled_task_failure high, 2026-10-15 03:15:17 |
| salesforce-sync-tasaciones / 01:00 | salesforce:sync-tasaciones --days=120; salesforce_tasaciones | scheduled_task_failure high, 2026-10-14 23:00:19 |

No hay acceso productivo en este encargo: no se ha consultado su estado actual.
El horario coincide con cron en Madrid y timestamps UTC en octubre, pero el
operador debe contrastar zona/origen del registro. No se infiere fallo vigente,
recuperación ni causa OAuth de esos timestamps. Ninguna alerta real se modifica.

Rutas reales inspeccionadas:

- SyncSeoGa4OrganicCommand -> Ga4OrganicConversionSyncService -> GoogleAnalyticsClient
  -> GoogleOAuthTokenProvider. Config services.google_analytics y seo_analytics.
  configured exige valores presentes y property_id numérico, no demuestra acceso.
  Si falta configuración emite SKIPPED/0: el wrapper lo registra skipped, sin
  cerrar fallos ni acreditar éxito. Además de OAuth, puede fallar acceso a Admin/Data
  API, property no verificable, timezone inválido, falta de web stream o Key Events,
  red, cuotas, formato de respuesta o persistencia. No se atribuye un error actual
  a ninguna de estas hipótesis sin el último run y clase/código sanitizados.
- SyncSeoSearchConsoleCommand -> SearchConsoleSyncService -> SearchConsoleClient
  -> GoogleOAuthTokenProvider. Config services.google_search_console y seo_analytics;
  falta de configuración también omite. Puede fallar acceso exacto a la property,
  HTTP/red/cuotas, datos rows inválidos o confirmación de un cutoff finalizado,
  además de OAuth. Su calendario fuente usa search_console_timezone; no cambiarlo
  para acomodar el horario Madrid del scheduler.
- SalesforceSyncTasacionesCommand -> CallCenterCommissions/Sync/SalesforceTasacionSyncService
  -> SalesforceClient/SalesforceAuthService. Config salesforce. Consulta por bloques
  de 31 días y perfiles de relaciones/campos con fallback; el cliente pagina y
  reautentica una vez tras 401. Posibles fallos de OAuth, permisos/campos, consulta,
  paginación, timeout o escritura local; una respuesta con cero filas es completed,
  no se interpreta por sí sola como fallo. No cambiar campos, periodos o fórmulas
  sin evidencia. El error de consultas ya se reduce a HTTP/tipo en SalesforceClient;
  el comando legacy imprime getMessage() sin sanitización adicional. No recoger ni
  publicar su stdout bruto, que el ledger operacional descarta; hardening general
  de CLI legacy queda fuera de este correctivo y sigue siendo riesgo residual.

Para la comisión de Responsable Contact Center vigente desde septiembre de 2026,
el cierre de M requiere cobertura completa de `salesforce_opportunities` para el
mismo mes del año anterior. Si falta evidencia, un operador autorizado debe
planificar fuera del request web un rango explícito, por ejemplo
`php artisan salesforce:sync-opportunities --from=2025-09-01 --to=2025-10-01`,
y verificar después el `report_sync_runs` `completed`; no se deben falsear fechas
futuras, crear datos históricos artificiales ni ejecutar este comando como parte
del despliegue. Referencia con cero entregas es una incidencia bloqueante, no un
objetivo cero.

Los comandos crean report_sync_runs con running, completan con cutoff/completed_at
o fallan con error_message sanitizado por ReportSyncRunService. Un fallo previo al
inicio del run de fuente puede tener solo evidencia operacional. El wrapper guarda
salida/estado y mensaje constante; no retiene stdout ni payload. El panel no consulta
Google/Salesforce. No se encontró un defecto reproducible específico que explique
las tres alertas con la evidencia aportada; las pruebas existentes simulan errores
HTTP/datos y se incluyen en la validación local, no certifican servicio externo.

Checks propuestos para el operador autorizado: obtener alerta actual y punteros
operacionales por claves, después fuente reciente por dataset/id. Existen índices
operacionales task/state y task/status/id, y de fuentes dataset/source/status/completed_at.
No seleccionar stats, payloads, SOQL ni errores crudos. Consultas de una fuente a
la vez usando su dataset y estado, con índice y límite:

~~~sql
SELECT id, type, source, state, first_detected_at, last_detected_at, resolved_at, occurrences
 FROM operational_alerts WHERE technical_identifier IN
 ('seo-sync-ga4-organic','seo-sync-search-console','salesforce-sync-tasaciones')
 ORDER BY id DESC LIMIT 20;
SELECT s.task_key, r.id, r.status, r.exit_code, r.started_at, r.finished_at,
 s.last_success_id, s.last_failure_id, s.active_run_id
 FROM operational_task_states s LEFT JOIN operational_task_runs r ON r.id=s.last_run_id
 WHERE s.task_key IN ('seo-sync-ga4-organic','seo-sync-search-console','salesforce-sync-tasaciones');
SELECT id, dataset, status, started_at, completed_at, source_cutoff_at
 FROM report_sync_runs WHERE dataset='seo_ga4_organic_conversions'
 AND source='google_analytics' AND status='failed'
 ORDER BY completed_at DESC LIMIT 5;
~~~

Repetir la última consulta para cada dataset y status completed, usando source google_search_console para Search Console y salesforce para Tasaciones. El operador debe
extraer localmente solo categoría/HTTP/tipo permitido del error de esos IDs y
correlacionar con el run operacional/horario, omitiendo tokens y datos personales.
Para cerrar diagnóstico faltan: estado actual, último fallo y éxito verificables,
cutoff/cobertura y código sanitizado reciente (o confirmación de ausencia de run).
Un report_sync_run completed aislado o un despliegue no resuelve automáticamente
la alerta histórica: la ejecución ordinaria auditada de la misma tarea debe acreditar
recuperación. Solo un nuevo éxito del wrapper resuelve los dos tipos de fallo;
un nuevo monitor unhealthy no los resuelve. Stale exige además evidencia fresca
según la cadencia. No forzar runs ni resolver por SQL para conseguir pantalla verde.

Observación reproducida en la revisión final de Tasaciones: invalidFieldFromMessage
intenta extraer un campo del mensaje de excepción. SalesforceClient reduce las
respuestas a HTTP/tipo mediante IntegrationErrorSanitizer::remoteFailure, perdiendo
ese nombre. Con respuesta sintética INVALID_FIELD, el mensaje seguro conserva
HTTP 400/tipo INVALID_FIELD y el parser devuelve null. Por tanto la retirada de
campos inválidos dentro de un perfil no dispone de ese detalle en este recorrido;
puede fallar aunque el adaptador sepa retirar campos cuando recibe un mensaje bruto.
No se restaura el payload ni se modifica el contrato de sincronización en este lote.
Pendiente específico: si el error reciente real es INVALID_FIELD, reproducir con
cliente HTTP fake y diseñar metadatos tipados/permitidos para el fallback, sin
exponer respuestas crudas. No se atribuye la alerta histórica a esta limitación
sin evidencia actual de tipo/campo permitido del servidor.

## Fase B Campañas — activación separada del despliegue (2026-10-23)

La nueva tarea `campaigns-sync-current-status` pertenece al catálogo central, con cron `37 */6 * * *` en Europe/Madrid (00:37, 06:37, 12:37 y 18:37). Se evita el minuto de las tareas económicas principales; esto no garantiza ausencia de carga concurrente. Ventana operacional y lock: 240 minutos. No hay cron paralelo ni llamadas de proveedor desde HTTP.

**Estado inicial obligatorio:** `CAMPAIGN_CURRENT_STATUS_ENABLED=false` (valor por defecto en `config/campaign_current_status.php`). Scheduler y ejecución manual no reservan ni ejecutan la tarea; el monitor omite tareas deshabilitadas. Una reserva en cola se vuelve a validar antes de iniciar. Los permisos manuales siguen limitados a Administración activa mediante el mecanismo existente. No se introduce endpoint público.

Despliegue humano futuro, sin ejecución realizada por esta entrega:

1. Revisar el diff/migración y plan operativo; mantener la variable deshabilitada. Aplicar únicamente la migración aditiva `2026_10_23_120000_create_campaign_current_statuses_table.php` bajo el procedimiento habitual autorizado **antes de servir el nuevo código web**, ya que las consultas de estado requieren la tabla. Revisar previamente el conjunto de migraciones pendientes: no ejecutar otras implícitamente por este runbook.
2. Publicar código, bundles Vite y `public/build/manifest.json` del mismo release juntos. Compilar con `npm run build` en desarrollo/CI; no instalar Node en PHP de producción. Actualizar caché de configuración y reiniciar workers según el proceso vigente; no reconstruir datasets ni cierres.
3. Con la tarea aún deshabilitada, verificar permisos, endpoints, CSV y asset referenciado; Estado no disponible es esperado hasta una consulta válida. Confirmar que no se ha iniciado ninguna nueva sincronización.
4. La activación es una operación separada y expresamente autorizada: revisar credenciales existentes, cuentas, límites, retención de `report_sync_runs`, conectividad y capacidad. El operador configura `CAMPAIGN_CURRENT_STATUS_ENABLED=true`, actualiza caché de configuración y procesos de larga duración. No añadir comandos de sincronización a hooks de despliegue.
5. Solo tras autorizar la primera prueba, el operador puede ejecutar `php artisan operations:run campaigns-sync-current-status` o utilizar la acción operacional existente con permisos/confirmación. No invocar directamente `campaigns:sync-current-status` ni fabricar `--operational-run`. Supervisar resultado agregado y runs por cuenta; un fallo parcial hace fallar la tarea aunque otras cuentas completen. La primera activación permite también el siguiente horario del scheduler: elegir su momento deliberadamente.

Las lecturas tienen paginación acotada, máximo diez cuentas por plataforma, cien páginas y 50.000 campañas por cuenta. Una página admite dos intentos de 30 s; se comprueba presupuesto antes de la siguiente página tras 540 s. OAuth Google tiene timeout adicional de hasta 60 s. No considerar este presupuesto un timeout duro global. Errores y estadísticas persistidas son genéricos, sin tokens ni payloads completos. Inventario incompleto no renueva filas de la cuenta y una ausencia no implica baja.

Rollback de código: deshabilitar primero la tarea, refrescar configuración y detener nuevas reservas; esperar o gestionar bajo protocolo las ejecuciones en curso antes de cambiar release. Restaurar código/manifest/assets previos juntos y reiniciar workers según el procedimiento habitual. **Conservar la tabla operativa y auditoría**: no ejecutar rollback de migraciones generales, borrar tablas históricas ni regenerar snapshots. La migración es técnicamente reversible, pero su `down()` solo elimina la tabla nueva y no forma parte del rollback de código recomendado. El release anterior ignora los campos nuevos.

Pendientes de validación humana: permisos y cobertura reales de Meta/Google, carga con inventario real, QA de tooltips/zonas horarias/números, y monitorización tras una primera lectura autorizada. Las pruebas de proveedores usan respuestas simuladas. La integración limpia añade MariaDB 11.4.13 portátil local aislado para migración, unicidad/índice, upserts concurrentes, UTC/frescura y reversibilidad; no constituye una validación de capacidad ni una prueba de cuentas reales.


### Guardas y alcance de la validación MariaDB de Fase B

`tests/Integration/CampaignCurrentStatusMariaDbTest.php` es opt-in mediante `CAMPAIGN_MARIADB_TEST=1` y exige entorno testing, driver mariadb, host 127.0.0.1 y nombre de base con prefijo `hrmotor_phase_b_test_`. El principal creó una instancia portátil temporal fuera del repositorio, con base vacía, sin leer ni cambiar .env, Docker o bases productivas. No ejecutar esta prueba sobre una base compartida: incluye reversión y recreación de la tabla operativa y limpieza de sus fixtures. La configuración phpunit.xml incluye solo Unit y Feature: Integration está fuera de la suite ordinaria y requiere invocar explícitamente su archivo, además del flag y las guardas. No ejecutar todas las migraciones por accidente en otra base.

El índice único cubre VARCHAR(16/30/30) plataforma/cuenta/campaña; los IDs solo admiten dígitos y las plataformas son códigos controlados, por lo que la colación heredada no introduce equivalencias de mayúsculas en la identidad admitida. El índice `sync_source` y la FK nullable mantienen auditoría y lectura por lotes. EXPLAIN de identidad y dos procesos de upsert se verifican en la base aislada; los bloqueos operacionales siguen siendo la barrera normal de sincronización. Los cuatro campos temporales nuevos (last_observed_at, last_verified_at, created_at y updated_at) usan DATETIME en UTC para que cambiar time_zone de sesión no desplace la evidencia temporal. No se cambia la zona de servidores productivos.

Límite de esta evidencia MariaDB: la batería amplia Dashboard reproduce 19 errores también en main 89282a3 (fechas con offset en DATETIME legacy y longitud de IDs de fixtures). Los focales B y la migración aislada pasan; esto no convierte toda la suite MariaDB en correcta ni permite extrapolar capacidad o compatibilidad de datos productivos. La revisión de esos casos corresponde a trabajo separado, sin cambios de históricos ni activación en esta entrega.

## Fase C — diagnóstico y saneamiento controlado de campañas

La publicación de Fase C cambia las **entidades campaña** expuestas por JSON,
CSV, rankings, filtros y snapshots nuevos a Meta/Google. No requiere migración,
reconstrucción, limpieza física ni sincronización para ese contrato. Desplegar
PHP y `public/build/manifest.json` junto con los assets Vite del mismo build;
comprobar con permisos normales que el catálogo excluye Salesforce y que los
KPI/CSV de atribuciones aún incluyen intereses legítimos. El filtro visible
«Estado» sigue siendo histórico. El rollback restaura código y assets del
release previo; no revierte ni reescribe tablas económicas.

### Diagnóstico de «Estado no disponible» — solo lectura

La tabla operativa esperada es `campaign_current_statuses`. Antes de atribuir
una causa a Meta/Google, un operador autorizado debe comprobar, sin publicar
IDs, respuestas ni secretos: existencia de la tabla y recuento por plataforma;
valor **efectivo** de `campaign_current_status.enabled` y su caché de
configuración; últimas ejecuciones de `operational_task_runs` para
`campaigns-sync-current-status`; registros `report_sync_runs` del dataset
`campaign_current_status` por plataforma/cuenta con `status` y fecha; y
coincidencia canónica de plataforma, cuenta y Campaign ID entre métricas
publicitarias y estados. Comparar además `last_verified_at` en UTC con el
instante de consulta (umbral 24 h), códigos reconocidos, timestamps futuros,
errores parciales por cuenta e identidades ambiguas en filas agregadas. Las
consultas deben ser agregadas o limitadas y de solo lectura; no mostrar
identificadores de cuenta ni texto bruto de errores en informes compartidos.
La ausencia de filas con la tarea deshabilitada es compatible con el diseño;
no demuestra un defecto del frontend. El estado histórico no sirve de respaldo.

La configuración predeterminada es `CAMPAIGN_CURRENT_STATUS_ENABLED=false`.
Una primera lectura requiere autorización **separada**: verificar credenciales
y cuentas en el gestor autorizado sin imprimirlas; confirmar migración, permisos,
cuotas y conectividad; aprobar un run manual por el catálogo operacional ya
existente; activar temporalmente la tarea y refrescar configuración/procesos;
ejecutar `php artisan operations:run campaigns-sync-current-status` bajo la
reserva y permisos existentes; revisar resultados y fallos parciales por
plataforma/cuenta, filas válidas y frescura; decidir posteriormente, con otra
autorización, si permanece activa la cadencia de seis horas. No añadir la orden
a hooks de despliegue ni llamar clientes durante HTTP. No se ha realizado esa
verificación en producción en esta entrega.

### Limpieza histórica propuesta, no autorizada

No existe una tabla física independiente de catálogo de campañas. Las filas
`platform=salesforce` de `campaign_attributions` y
`campaign_lead_attributions` sostienen intereses, oportunidades y KPIs: **no
borrarlas**. `campaign_report_snapshots.campaigns` antiguos pueden incluir
entidades Salesforce; son evidencia histórica y no se reescriben. Las
clasificaciones operativas previas en `campaign_operational_classifications`
requieren inventario y revisión individual. El [plan de saneamiento](ai/CAMPAIGN_SALESFORCE_CLEANUP_PROPOSAL.md)
define recuentos de solo lectura y la puerta de aprobación. No hay comando de
`--apply` autorizado ni se ha ejecutado borrado; una segunda ejecución del
despliegue solo genera snapshots nuevos conforme al contrato actual.

### Lectura del diagnóstico de sincronización histórica de Campañas (2026-10-26)

El panel administrativo distingue ahora la **última ejecución correcta registrada** de `campaigns-sync-meta` y `campaigns-sync-google` en `operational_task_states`/`operational_task_runs` de la **última fila de métricas escrita** (`MAX(synced_at)` en `campaign_platform_daily_metrics`). Una ejecución correcta sin filas nuevas puede conservar antiguo el segundo valor; no reemplazarlo por la hora del run. Se muestra además el estado del último intento, aunque haya fallado después de una ejecución correcta, y la fecha operacional se marca «Antigua» si supera 36 horas. Sin run de éxito acreditado se muestra «Sin ejecución verificada». Son campos de diagnóstico aditivos; no corresponden a la tarea separada `campaigns-sync-current-status` ni modifican su umbral de frescura de 24 horas.

La lectura del run ocurre localmente, con permiso administrativo y fuera de la caché económica. El panel vuelve a solicitarla en cada apertura, sin caché HTTP. Una ejecución directa ajena al catálogo podría no aparecer; la falta de run no acredita que nunca se ejecutó el comando. Para investigar un desfase de Google, cotejar en el monitor los últimos intentos y su resultado con la fecha de la última métrica y con los logs operacionales autorizados; no ejecutar una sincronización solo para conseguir una fecha reciente. Esta iteración no consultó cuentas productivas ni cambió horarios, activación, credenciales o tareas programadas.

## Correctivo de clientes Meta/Google para estado actual y Google económico (2026-10-27)

La evidencia productiva comunicada identifica dos fallos distintos: Meta rechaza con HTTP 400/código 100/subcódigo 1815001 el parámetro de consulta `effective_status` en el inventario, pero responde HTTP 200 al omitirlo y permite solicitar `effective_status` como campo. Google acepta OAuth, pero la URL configurada `v22` devuelve `UNSUPPORTED_VERSION`; una GAQL de atributos en `v25` respondió HTTP 200. El código elimina solo el parámetro Meta, mantiene `fields=id,account_id,name,status,effective_status` y cambia a `v25` el predeterminado de `config/services.php` y de ambos puntos de entrada de `GoogleAdsClient` (`googleAds:search` de estados y `googleAds:searchStream` de métricas/identificadores). No cambian las conversiones `costMicros`, fórmulas ni datos históricos ya persistidos. La compatibilidad de `searchStream` económico con datos de cuentas reales queda pendiente: solo se comprobó mediante respuestas simuladas. No interpretar una prueba aislada de GAQL de atributos como verificación de toda la sincronización económica.

**Despliegue sin activar estados:** publicar el release aprobado y mantener `CAMPAIGN_CURRENT_STATUS_ENABLED=false`; no añadir sincronizaciones a hooks. Antes de publicar, el operador debe comprobar de forma segura el valor efectivo de `services.google_ads.api_version` en la configuración Laravel del entorno, sin imprimir credenciales. Si producción define `GOOGLE_ADS_API_VERSION=v22`, esa configuración explícita prevalece sobre el nuevo predeterminado: cambiarla a `v25` requiere el procedimiento operacional autorizado de configuración. Después de ese cambio, reconstruir la caché de configuración (`php artisan config:cache` según el procedimiento habitual) y reiniciar los procesos persistentes que conserven la configuración antigua. Confirmar que el valor efectivo es `v25` antes de interpretar nuevos resultados. No modificar `.env` productivo desde Codex ni registrar su contenido.

La sincronización económica Google existente puede volver a ejecutarse por su programación vigente tras el despliegue; revisar ventana, rangos y responsables antes del release porque `GoogleCampaignSyncService::sync()` reemplaza las métricas del intervalo autorizado por cuenta dentro de una transacción. El correctivo no autoriza reprocesar meses cerrados, hacer backfill ni modificar cierres. Supervisar `campaigns-sync-google`: un comando puede salir con código 0 y comunicar «No se ha podido actualizar»; `OperationalTaskOutput` marca entonces el run como `failed` y conserva el código de salida para diagnóstico, sin guardar el texto ni tokens. Contrastar el estado operacional con la última métrica persistida antes de afirmar recuperación económica. `UNSUPPORTED_VERSION` en un test simulado produce advertencia sanitizada y ninguna escritura; no se ha ejecutado el proveedor real en esta tarea.

La primera sincronización de **estados actuales** sigue siendo una decisión separada: validar cuentas/credenciales y permisos mediante el procedimiento existente de Fase B, autorizar la operación, habilitar temporalmente la tarea solo bajo control operacional, ejecutar `php artisan operations:run campaigns-sync-current-status`, revisar `operational_task_runs` y `report_sync_runs` por cuenta y comprobar frescura <24 h antes de presentar estados. La ejecución previa ID 4728 falló en ambas cuentas según la evidencia comunicada y no dejó estados verificados; desplegar este código por sí solo no hará aparecer estados actuales. No activar el scheduler de forma permanente sin autorización posterior. No realizar llamadas Meta/Google desde el informe HTTP.

Rollback: restaurar el release anterior y su configuración efectiva coordinadamente; una reversión de código con `GOOGLE_ADS_API_VERSION=v25` explícito mantiene `v25`, mientras que volver a `v22` puede reproducir `UNSUPPORTED_VERSION`. Evaluar la reversión con el responsable operacional antes de cambiar la versión explícita. Refrescar caché de configuración y procesos tras el rollback; conservar tablas de estados, métricas, runs y cierres sin borrados ni reconstrucciones.

### Corrección posterior de GAQL económico Google Ads v25 (2026-10-27)

Tras el cambio de versión anterior, la evidencia productiva comunicada
distinguió un `searchStream` mínimo HTTP 200 de la consulta económica completa
HTTP 400 (`INVALID_ARGUMENT / UNRECOGNIZED_FIELD`). Los campos rechazados eran
`campaign.start_date` y `campaign.end_date`; el cliente solicita ahora
`campaign.start_date_time` y `campaign.end_date_time`. Las fechas civiles se
validan sin convertir zona horaria y se guardan en las columnas DATE existentes;
un fin no informado queda `NULL`. La respuesta HTTP 200 con estructura
incompleta se rechaza antes de reemplazar métricas; una fecha inválida aborta
la transacción de la cuenta. Los errores externos siguen comunicándose de
forma genérica, sin tokens ni payload completo.

Para un despliegue autorizado, publicar el código del release y comprobar que
el valor efectivo `services.google_ads.api_version` es `v25` sin mostrar
secretos. No hay migración, variable nueva, asset ni reconstrucción obligatoria.
No lanzar sincronización como parte del despliegue: la tarea económica vigente
podría ejecutarse después según su programación existente. Acordar previamente
la ventana y el intervalo abierto permitido; no incluir períodos cerrados ni
reconstruir cierres. Tras una ejecución **autorizada**, revisar el resultado
`campaigns-sync-google` y `report_sync_runs`, las advertencias sanitizadas y
una comparación por cuenta/día de inversión, impresiones, clics y conversiones
frente a la fuente y al estado anterior. Una prueba simulada no acredita éxito
productivo. Una respuesta válida sin filas conserva la semántica existente de
reemplazo vacío para el intervalo solicitado: comprobar el alcance antes de
autorizarla.

Rollback de código: restaurar el release anterior conservando métricas,
identificadores, runs, snapshots y cierres; no borrar datos ni ejecutar
backfill. Ese rollback recuperaría el GAQL con campos rechazados en v25, por
lo que la sincronización económica Google volvería a fallar hasta una solución
compatible. Cualquier dato escrito por una ejecución productiva posterior no
se revierte automáticamente al volver el código; requiere evaluación separada
del responsable económico.

## Campañas — protección de cierres y recuperación abierta (2026-10-27)

`CampaignOpenInvestmentWindow` usa los meses `closed` de
`campaign_investment_closures` como límite de escritura. La solicitud
programada de 120 días se acota al primer día posterior al último cierre
anterior al fin solicitado; no autoriza reescribir meses cerrados. Los
comandos manuales Meta/Google aplican el mismo límite, informan el intervalo
efectivo `[inicio, fin)` y registran estadísticas del intento en
`report_sync_runs`. Un intervalo totalmente cerrado se omite sin petición al
proveedor; `report_sync_runs` conserva `skipped` y motivo `closed_period`.
El builder de atribución solo lee históricos en `--dry-run`; su
modo de escritura rechaza un intervalo cerrado y acota uno mixto. Cierre,
reapertura y escrituras económicas comparten bloqueo asesor MariaDB/MySQL;
el comienzo se revalida dentro de la transacción antes de reemplazar filas.
El refresco puede leer snapshots aprobados, pero este cambio no los regenera.

Los cierres **no consecutivos** requieren atención especial: el rango
ordinario que abarque un cierre posterior comienza después del último mes
`closed`, aunque un mes anterior esté reabierto. Procesar un mes reabierto
anterior exige autorización económica para un **rango aislado** que termine
antes del cierre siguiente; no usar `--days=120` esperando que lo incluya.
La reapertura no dispara una reconstrucción por sí misma. La prueba aislada
MariaDB de dos procesos comprueba la serialización del escritor y el cierre;
no sustituye una validación de concurrencia/carga productiva.

### Linaje de atribución y publicación

El control `CampaignPublicationReadiness` lee el último `report_sync_runs`
de Meta (`campaign_platform_daily_metrics/meta`), Google
(`campaign_platform_daily_metrics/google_ads`), F2
(`salesforce_interests/salesforce`) y Opportunities
(`salesforce_opportunities/salesforce`). Cada uno debe estar `completed` y
tener cutoff; el snapshot directo Opportunity–Interest también debe estar
completo y ser posterior a la sync de Opportunities. Una ejecución manual
completa cuenta igual que una programada; un intento posterior fallido o
incompleto impide certificar la fuente. Los runs Meta/Google deben cubrir el
tramo abierto del rango solicitado; el día corriente puede ser parcial, pero
no se presume cobertura futura. Para las plataformas se cotejan
también intentos operacionales posteriores fallidos. No usar solo la fecha
de la última fila como prueba de éxito.

El builder automático del catálogo usa `--require-ready`. Antes de escribir
exige fuentes completas; registra en `report_sync_runs` un run
`campaign_attributions/campaigns` con IDs de fuentes y rango efectivo. Si
desde el último build solo hubo F2 u Opportunity sin cambios materiales y
el rango sigue cubierto, emite `SKIPPED:` y la operación queda omitida, no
fallida. Una nueva referencia del snapshot directo invalida la atribución
cuando cambia su `reference_fingerprint`, aunque cambie únicamente el
contenido de las relaciones. Estadísticas ausentes o un run intermedio
fallido se tratan conservadoramente como cambio. Los manuales sin
`--require-ready` conservan la opción de reconstruir, pero quedan
`unverified` si falta o cambia evidencia y **no** acreditan publicación.

`reports:refresh-campaigns --store` exige atribución vigente del mismo linaje
y cobertura del rango económico abierto. Vuelve a comprobar las fuentes
antes de guardar y persiste juntos `campaign_report_snapshots` y el run
`campaign_report_snapshots/campaigns`, con `snapshot_id`,
`attribution_run_id` y `source_ids`. Omite una nueva publicación si el contexto
predeterminado ya tiene snapshot vigente. `filters_hash` es SHA-256 de los
filtros normalizados por el dataset, sin fechas; la cobertura temporal se
verifica por separado. Una ejecución fallida o un snapshot sin
run de publicación coherente deja `dataset_cutoff_at=NULL`; el informe
muestra «Actualización del informe no verificada» y un motivo genérico en
`dataset_freshness_reason`. Cuando la publicación sigue válida, «Datos
actualizados» muestra el cutoff mínimo de las fuentes verificadas, no la
hora de renderizado. El snapshot publicado y la atribución deben cubrir el
período consultado y la huella debe coincidir con los filtros actuales; un
contexto filtrado distinto, un snapshot antiguo con otra huella o un rango
fuera de cobertura no reciben la marca de frescura.
En un período totalmente cerrado la marca operativa queda no verificable,
sin impedir la lectura del snapshot económico aprobado. La caché económica versiona los runs relevantes para
no reciclar esa etiqueta tras un cambio de estado. No se introducen llamadas
a Salesforce, Meta o Google durante HTTP.

### Reconciliación horaria de la publicación

`campaigns-reconcile-publication` se programa a las `09:20` y luego cada hora
hasta las `23:20` en `Europe/Madrid`. Evalúa las fuentes Meta, Google, F2,
Opportunities y el snapshot directo; después, la cobertura de la atribución y
la publicación del contexto predeterminado. En cada pasada reserva y ejecuta
**una sola** dependencia pendiente mediante `OperationalTaskService`, usando
la misma clave, exclusión persistente y auditoría de la tarea hija ordinaria.
Los horarios ordinarios de esas fuentes, atribución y refresco permanecen
iguales; el reconciliador solo añade oportunidades condicionadas de reintento.
El propio reconciliador también usa reserva persistente y no admite disparo
manual desde la interfaz operacional. No hay cron paralelo ni nuevas llamadas
de proveedor durante las peticiones HTTP.

Antes de reservar una tarea hija cuenta sus `operational_task_runs` de origen
`scheduler`, no omitidos, desde el inicio del día civil de Madrid: el máximo
son tres intentos diarios **por tarea**, incluyendo el run ordinario. Una
reserva ya activa, un límite agotado o ausencia de tramo económico abierto se
registran como omisión, sin forzar escrituras; un fallo de la hija se registra
en su propio run y el reconciliador devuelve fallo para supervisión. La pasada
siguiente reevalúa el linaje. No asumir que todas las dependencias se recuperan
en una hora ni que quedarán publicadas antes de las 23:20; si persiste la
incidencia, revisar los runs y autorizar la actuación manual por el proceso
existente. La reconciliación puede volver a llamar a proveedores dentro de
los límites del catálogo: revisar carga, cuotas y cierres antes de habilitar
el scheduler en producción. Tras las comprobaciones y la autorización para
reactivarlo, confirmar que el nuevo task figure habilitado en el catálogo y
que cada pasada genere a lo sumo una reserva hija.

La purga transversal vigente retiene runs `completed` aproximadamente un
mes y `failed`/`unverified` durante 14 días; no se amplía aquí. La pérdida
de un run exigido por el linaje debe degradar la frescura o forzar una
reconstrucción conservadora, nunca sustituirse por fechas inferidas. Si se
investiga una anomalía, preservar los registros de auditoría mediante el
proceso autorizado antes de su vencimiento; no bloquear ni alterar la purga
productiva desde el informe.

Antes de reactivar tareas, comprobar **en lectura** que septiembre de 2026 y
todos los meses anteriores que la organización considera cerrados tienen
fila `closed` en `campaign_investment_closures`. La guarda depende de ese
inventario persistido: una ausencia o reapertura autorizada cambia el límite.
Revisar también procesos ya reservados: el despliegue no detiene un worker
antiguo sin la guarda. Mantener el scheduler detenido hasta cerrar la revisión
económica y operativa.

Despliegue y recuperación, solo tras autorización humana:

1. Guardar recuentos y huellas de solo lectura de cierres, snapshots, métricas
   y atribuciones cerradas; retener los resultados sensibles en el canal
   autorizado, no en tickets compartidos.
2. Publicar PHP, JS, bundle Vite y manifest del mismo release y reiniciar
   procesos persistentes. No hay migración ni variable nueva. No incluir una
   sincronización en los hooks de despliegue.
3. Con el scheduler aún parado, comprobar lecturas, permisos, últimos runs
   Meta, Google, F2, Opportunities, snapshot directo, atribución y publicación.
   Contrastar sus IDs, cutoff, rango y resultado; `MAX(synced_at)` reciente no
   acredita un run completo.
4. Autorizar por separado la recuperación **solo del período abierto**.
   Confirmar límites civiles Europe/Madrid y fechas efectivas reportadas;
   ejecutar por el mecanismo operacional existente, comparar inversión,
   impresiones, clics y conversiones por cuenta/día con el estado anterior,
   reconstruir atribuciones abiertas solo si cambió evidencia material o
   falta cobertura, y publicar el snapshot. Una respuesta vacía válida
   necesita contraste de alcance antes de aceptarse como cero.
5. Repetir huellas y KPI históricos cerrados antes de mantener el scheduler
   activo; observar fallos parciales, advertencias y dependencias pendientes.

Rollback: detener nuevas reservas, gestionar jobs en curso y restaurar código
y assets previos como unidad. **Mantener inactivos los escritores económicos
con el release anterior**, que carece de la guarda. No revertir cierres,
snapshots ni datos históricos. Una escritura autorizada de octubre no se
deshace al restaurar código. Si el bloqueo asesor supera su timeout, la
operación falla antes que escribir sin protección. Las pruebas sintéticas
SQLite no equivalen a validar contención real MariaDB ni datos productivos.

### Diagnóstico de Google Ads Venta con inversión y cero resultados

La captura comunicada no fija con certeza período ni filtros y no demuestra
que el cero sea erróneo. Usar credenciales **solo lectura**, parámetros
vinculados y el mismo período/filtros de la API. No consultar Salesforce ni
ejecutar sincronizaciones para este diagnóstico; conservar IDs y datos
comerciales solo en un anexo de acceso restringido.

1. Guardar los parámetros de `/informes/campanas/data/summary` (intervalo,
   `google_ads`, Venta, subcontexto y demás filtros) y los agregados devueltos.
   La tarjeta Google no equivale necesariamente a todo octubre.
2. Agrupar `campaign_platform_daily_metrics` del intervalo por
   `(account_id,campaign_id)` con `platform='google_ads'`; contar filas,
   sumar `spend` y obtener mínimo/máximo `metric_date`. Comparar pares y
   nombres con `campaign_platform_identifiers`; revisar el último run Google
   y si los identificadores o fechas faltan.
3. Convertir el intervalo Europe/Madrid a límites UTC. Contar Interests
   activos en `salesforce_interests` por `functional_created_at` y presencia
   de `utm_id`, `utm_content` y `utm_campaign`, sin devolver valores ni PII.
   Una igualdad literal UTM/ID solo es pista: el builder aplica normalización,
   precedencia y rechazo de ambigüedad. Su `--dry-run`, bajo acceso autorizado,
   da recuentos de métodos y `excluded_by_reason` sin escribir; no copiar
   muestras de Interest ID a tickets compartidos.
4. Contar en `campaign_attributions` por plataforma/cuenta/Campaign ID los
   `interest_id`, `opportunity_id`, estados de matching y flags de venta;
   cotejar `campaign_lead_attributions` y la relación
   `opportunity_relationship_status`. Distinguir: sin Interest, Salesforce-only,
   exclusión, ambigüedad, Opportunity ausente o Opportunity sin Venta.
5. Repetir con la clasificación Venta y los filtros efectivos de la petición.
   Localizar si la pérdida ocurre en ingestión, matching, clasificación,
   agregado, caché o presentación. Solo corregir código cuando exista un
   registro válido perdido de forma reproducible; no ampliar matching ni
   alterar una fórmula para fabricar resultados.

Para investigar específicamente **1–27 de octubre de 2026** en Madrid, fijar
el rango semiabierto `[2026-09-30 22:00:00,
2026-10-27 23:00:00)` en UTC: comprende desde las 00:00 del día 1 hasta el
final civil del día 27, incluido el cambio de horario del 25. Vincular estos
límites como `:inicio_utc` y `:fin_utc`; no usar un desplazamiento UTC fijo
para ambos extremos. Registrar en un canal restringido los filtros exactos
de la petición (`context=venta`, estado histórico, cuenta, plataforma,
campaña y otros seleccionados) y las fechas de los últimos runs completos o
fallidos de Google, F2, Opportunities, atribución y publicación. Una etiqueta
de «Datos actualizados» neutral o una sync incompleta impide certificar el
cero como dato productivo vigente.

Las siguientes consultas devuelven **solo agregados por plataforma y tipo**,
sin IDs ni datos personales. La primera usa el hecho de presentación
`campaign_lead_attributions`, que sí guarda `campaign_type`; la segunda usa
`campaign_attributions` legacy y obtiene el tipo únicamente de una fila
correspondiente de la primera tabla (legacy no tiene columna `campaign_type`).
El emparejamiento de diagnóstico por `interest_id`, plataforma y Campaign ID
no sustituye la conciliación ni deduplicación del dataset:

```sql
SELECT platform, campaign_type,
       COUNT(*) AS filas,
       COUNT(DISTINCT interest_id) AS intereses,
       COUNT(DISTINCT CASE WHEN is_ambiguous = 0 AND interest_is_deleted = 0
            THEN interest_id END) AS intereses_no_ambiguos_activos,
       COUNT(DISTINCT CASE WHEN has_sale = 1 THEN opportunity_id END) AS oportunidades_marcadas_venta
FROM campaign_lead_attributions
WHERE platform IN ('google_ads', 'meta')
  AND interest_functional_created_at >= :inicio_utc
  AND interest_functional_created_at < :fin_utc
GROUP BY platform, campaign_type;

SELECT ca.platform, COALESCE(cla.campaign_type, 'sin_tipo_en_cla') AS tipo_diagnostico,
       COUNT(DISTINCT ca.id) AS atribuciones_legacy,
       COUNT(DISTINCT ca.interest_id) AS intereses_legacy,
       COUNT(DISTINCT CASE WHEN ca.has_sale = 1 THEN ca.opportunity_id END) AS oportunidades_marcadas_venta
FROM campaign_attributions AS ca
LEFT JOIN campaign_lead_attributions AS cla
  ON cla.interest_id = ca.interest_id
 AND cla.platform = ca.platform AND cla.campaign_id = ca.campaign_id
WHERE ca.platform IN ('google_ads', 'meta')
  AND ca.interest_functional_created_at >= :inicio_utc
  AND ca.interest_functional_created_at < :fin_utc
GROUP BY ca.platform, COALESCE(cla.campaign_type, 'sin_tipo_en_cla');

SELECT platform, COUNT(*) AS campanas_con_tipos_mixtos
FROM (
    SELECT platform, campaign_id, campaign_name
    FROM campaign_lead_attributions
    WHERE platform IN ('google_ads', 'meta')
      AND interest_functional_created_at >= :inicio_utc
      AND interest_functional_created_at < :fin_utc
      AND interest_is_deleted = 0 AND is_ambiguous = 0
    GROUP BY platform, campaign_id, campaign_name
    HAVING COUNT(DISTINCT campaign_type) > 1
) AS mixtas
GROUP BY platform;
```

Contrastar esos recuentos con la respuesta autorizada de summary, detalle y
CSV bajo **los mismos filtros**, primero `Todos` y después `Venta`, y con el
run de atribución que cubre el rango. Un cero Google con gasto puede ser
legítimo, deberse a ausencia de Interest/matching o a filtros; si aparece una
campaña mixta y las atribuciones Venta se pierden solo en comparativa/detalle,
el defecto sintético corregido es candidato. No extrapolar ese mecanismo al
caso productivo sin la conciliación de filas agregadas y el linaje de sync.

Ejemplos de consultas preparadas con `:cuenta` y `:campana` vinculados como
**cadenas**, límites diarios `:inicio_dia`/`:fin_dia` y UTC
`:inicio_utc`/`:fin_utc`:

```sql
SELECT COUNT(*) AS filas, SUM(spend) AS inversion,
       MIN(metric_date) AS primer_dia, MAX(metric_date) AS ultimo_dia
FROM campaign_platform_daily_metrics
WHERE platform = 'google_ads' AND account_id = :cuenta
  AND campaign_id = :campana
  AND metric_date >= :inicio_dia AND metric_date < :fin_dia;

SELECT COUNT(*) AS intereses_activos,
       SUM(CASE WHEN NULLIF(TRIM(utm_id), '') IS NOT NULL THEN 1 ELSE 0 END) AS con_utm_id,
       SUM(CASE WHEN NULLIF(TRIM(utm_content), '') IS NOT NULL THEN 1 ELSE 0 END) AS con_utm_content,
       SUM(CASE WHEN NULLIF(TRIM(utm_campaign), '') IS NOT NULL THEN 1 ELSE 0 END) AS con_utm_campaign
FROM salesforce_interests
WHERE functional_created_at >= :inicio_utc
  AND functional_created_at < :fin_utc AND is_deleted = 0;

SELECT COUNT(DISTINCT interest_id) AS intereses_atribuidos,
       COUNT(DISTINCT opportunity_id) AS oportunidades_enlazadas,
       SUM(CASE WHEN has_sale = 1 THEN 1 ELSE 0 END) AS filas_con_venta
FROM campaign_attributions
WHERE platform = 'google_ads' AND account_id = :cuenta
  AND campaign_id = :campana
  AND interest_functional_created_at >= :inicio_utc
  AND interest_functional_created_at < :fin_utc;
```

Estos recuentos no replican la deduplicación, los universos ni los filtros del
dataset: solo ubican un posible tramo de pérdida y se contrastan con builder
y API. No se declara correcto ni incorrecto el cero observado hasta completar
esa comparación; el hallazgo tampoco autoriza reabrir un período cerrado.

## PR #92 — continuación por generaciones (2026-10-28)

La fase anterior de 503 y transacciones por bloque queda complementada por
[generaciones F2/F5](salesforce-interest-generations.md). Ese documento define
el nuevo esquema, la CLI de inicialización con evidencia, el aislamiento,
publicación, recuperación de fallos, despliegue y rollback. Los pasos históricos
que suponen bootstrap sobre la tabla viva no deben utilizarse con esta versión.
No se ha realizado ninguna acción productiva. La copia posterior a #5729,
comunicada como íntegra en gzip/checksum, sigue sin restauración ensayada y no
representa una base anterior certificada. Inventario de filas afectadas y causa
del volumen extraordinario pendientes. Confirmar estado real del scheduler en
la intervención; no reactivarlo por la mera presencia de este cambio.

## Noviembre de 2026: preparación controlada del scheduler

Esta entrega añade `OPERATIONS_SCHEDULED_TASK_KEYS` como lista cerrada de claves
del catálogo, separadas por comas. Su ausencia conserva el comportamiento
previo; el valor vacío deshabilita todas las reservas del scheduler. Una lista
explícita permite solo esas claves. El guard se comprueba tanto al evaluar
`routes/console.php` como al reservar y al empezar un job ya encolado; no
interrumpe un proceso que haya comenzado. Las acciones manuales conservan su
autorización administrativa y no se amplían. Antes de cualquier activación,
configurar la lista explícita, ejecutar `php artisan config:cache` y reiniciar
los workers con el procedimiento vigente. Comprobar `php artisan schedule:list`
y los estados persistentes antes de restaurar cron. La lista vacía es también
el interruptor de nuevas reservas; no borra los mecanismos de integridad.

Para activar el refresco programado de reseñas internas de Comisiones, la
allowlist debe incluir explícitamente
`commercial-commissions-refresh-internal-reviews` (por ejemplo,
`OPERATIONS_SCHEDULED_TASK_KEYS=commercial-commissions-refresh-internal-reviews`).
La activación requiere autorización operativa y no modifica automáticamente el
`.env` de producción. La tarea reutiliza el endpoint interno y su caché; no
altera cierres económicos, snapshots ni atribuciones.

**Preflight de solo lectura, bajo supervisión del operador:** contrastar SHA
desplegado, `php artisan migrate:status`, `php artisan schedule:list`, proceso
cron externo, proceso real del worker `operations`, conexión y cola de este,
`operational_task_states.active_run_id`, últimos `operational_task_runs` y
alertas abiertas. Confirmar permisos de ejecución, espacio/carga, configuración
de integraciones sin imprimir valores secretos, cierre económico y generación
Interest publicada. La existencia de una reserva o una cola pendiente exige
resolverla con el protocolo operacional antes de cambiar la selección. La
conectividad Salesforce/Meta/Google y el consumo de API no se prueban aquí;
requieren intervención autorizada separada. El monitor existente sirve para
duración, último éxito y fallos; cron/worker necesitan además observación del
orquestador. Una lista que incluya `salesforce-sync-interest-reporting` permite
al pipeline certificar y publicar; no incluirla hasta aprobar expresamente esa
publicación. Tampoco incluir inicialmente retención, correo, Stock o cierre
económico sin su revisión específica.

Noviembre es un período **abierto**: inicio civil `2026-11-01 00:00`
Europe/Madrid = `2026-10-31 23:00:00Z`. El fin operativo es el corte real de
cada sincronización, no el 1 de diciembre ni un día futuro. Registrar por
fuente el máximo cubierto y no comparar cortes incompatibles. El selector
`current_month` de cada informe usa su contrato existente; no crea una fuente
mensual certificada. El inventario mensual aislado puede preparar el intervalo
civil completo de noviembre aun antes de su final, siempre con un
`--effective-cutoff` UTC no futuro y posterior al inicio; ese valor limita
`CreatedDate`, no el contenido actual ni `SystemModstamp`. Por ello la salida
no es una fotografía histórica `as-of`, no acredita el cierre y no puede entrar
en el pipeline ordinario F2/F5 ni en publicación.

Operación manual autorizada de un inventario mensual/revisión, sin endpoint ni
scheduler:

```text
php artisan salesforce:interest-generation monthly-prepare --functional-start=<primer-día-del-mes> --functional-end=<primer-día-del-mes-siguiente> --effective-cutoff=YYYY-MM-DDTHH:MM:SSZ --batch-size=500 --allow-salesforce-read --reason="motivo operativo revisado"
php artisan salesforce:interest-generation monthly-run --period-id=<id> --allow-salesforce-read --reason="mismo motivo operativo revisado"
php artisan salesforce:interest-generation monthly-status --period-id=<id>
```

### Refresco operativo aislado del mes abierto

`salesforce:sync-interest-monthly-current` automatiza exclusivamente el mismo
journal mensual aislado para el mes civil abierto en `Europe/Madrid`: calcula un
cutoff UTC redondeado a minuto de dos minutos de seguridad, reanuda la F2 fallida
si existe o prepara una revisión nueva, y sólo informa finalización después de
completar y verificar F2, F2M y F5 de esa recuperación, construir y validar su
proyección administrativa mensual. Antes del primer cutoff seguro no
crea una revisión futura; si el cutoff de la revisión completada ya lo cubre, no
repite lecturas. El comando exige `--allow-salesforce-read`; sin él falla antes
de leer Salesforce. Sus mensajes no deben incluir payloads, SOQL ni errores
remotos.

Antes del cutoff seguro se emite `SKIPPED:`. Si una revisión ya cubre el cutoff,
se emite `SKIPPED:` sólo cuando F2M/F5 y la proyección siguen verificadas. Si
faltaba la proyección o estaba revocada, el comando la revalida y comunica
finalización sin repetir la lectura Salesforce. El catálogo no registra una
omisión como un falso `last-success`.

Durante una revisión nueva, el dashboard conserva la última proyección
`completed` validada con su cutoff real. Una F2 más reciente sin F2M/F5 o sin
proyección no la desplaza. La promoción se hace al publicar la validación de la
nueva proyección; si la evidencia anterior pierde integridad, HTTP falla 503.
No iniciar otra revisión ni habilitar el flag por interpretar una F2 completada
como dashboard listo.

Cada revisión vuelve a leer el inventario F2 actual acotado al mes y su F5
selectiva sobre esa F2; no es un motor incremental por `SystemModstamp`. El
cutoff limita `CreatedDate`, pero el contenido observado sigue siendo actual.
Por tanto no usar la tarea para declarar deltas históricos ni sustituir el
pipeline incremental publicado.

#### Recuperación supervisada de F2 completada sin verificación (noviembre)

Después de desplegar un correctivo aprobado, con ventana operativa y lectura
Salesforce expresamente autorizadas, comprobar primero la revisión existente:

```text
php artisan salesforce:interest-generation monthly-status --period-id=2
```

Confirmar mes, revisión, cutoff registrado, `status=completed`,
`phase=completed`, `verification.verified=false` y contadores, sin copiar IDs
ni payloads a incidencias. No cancelar, borrar, editar ni marcar como verificada
esa revisión. Comprobar que el reloj permite un cutoff seguro posterior al
anterior (el comando usa UTC actual menos dos minutos, truncado al minuto) y
que no hay otra ejecución activa. Bajo autorización operativa, ejecutar una
sola vez:

```text
php artisan salesforce:sync-interest-monthly-current --allow-salesforce-read
```

El comando prepara una revisión nueva con cutoff posterior, reextrae F2 y la
verifica; sólo con `verification.verified=true` continúa F2M, F5 y proyección.
Si la lectura remota falla, consultar el ID nuevo mediante `monthly-status` y
reanudar con el mismo comando tras resolver la causa y expirar/liberar de forma
segura el lease. Si la nueva revisión termina también no verificada, no repetir
con el mismo cutoff: inspeccionar contadores y autorizar explícitamente otra
ventana/cutoff posterior. El comando no encadena revisiones dentro de una sola
ejecución. Revisar el ID/revisión/cutoff de salida y los estados/verificaciones
F2, F2M y F5 antes de validar la visibilidad provisional. Nunca usar esta
operación como certificación histórica o publicación global.

El cambio de hash puede deberse a modificación concurrente en Salesforce,
pero el journal agregado no permite demostrar el campo ni la causa exacta. El
hash excluye tiempo técnico de sincronización, pero incluye
`SystemModstamp`, `LastModifiedDate`, `Owner.Name` y campos funcionales. Una
revisión ya `completed` no se estabiliza retrospectivamente: sus contadores
agregados no identifican los IDs divergentes. La consulta productiva de solo
lectura comunicada demuestra que algunas filas almacenadas tienen
`SystemModstamp` posterior al cutoff de pertenencia; no demuestra que sean las
filas con hash distinto. Tampoco prueba cuál campo cambió entre extracción y
verificación.

**Antes de usar el correctivo nuevo:** desplegar la migración aditiva
`2026_11_15_120000_add_bounded_verification_to_monthly_interest_rows` en
ventana autorizada y comprobar columnas/índices sin alterar journals previos.
La fase `reconcile` sólo actúa sobre una revisión **en curso** con 1–100
divergencias de contenido y cobertura íntegra; reconsulta esos IDs, conserva
huella y `SystemModstamp` iniciales en columnas restringidas y exige una
segunda verificación mensual completa. `verified_at` significa presencia;
comprobar `hash_matched_at` para igualdad. No copiar IDs, huellas o timestamps
individuales a logs/tickets. Una diferencia persistente deja F2 no verificada
y bloquea F2M/F5. Reanudar fallos con la misma revisión y motivo: como máximo
tres intentos de relectura selectiva, sin reescribir revisiones completadas.
El comando operativo deja de preparar revisiones nuevas tras tres revisiones
consecutivas completadas y no verificadas; requiere investigación antes de una
intervención manual independiente.

Presupuestar una extracción mensual más dos verificaciones completas y hasta
100 IDs selectivos por revisión (hasta tres intentos selectivos si falla y se
reanuda). Medir duración, páginas, llamadas API y uso de CPU/DB en la ventana;
detener la operación si excede el presupuesto aprobado. Si F2 se estabiliza,
F2M debe continuar contrastando sus propias huellas contra Salesforce: un
cambio posterior no se acepta por la verificación previa. No hay cambio de
configuración; el flag y scheduler siguen apagados. SQL directo ajeno a
invalidadores Laravel exige revocación y revalidación de la proyección.

La tarea de catálogo `salesforce-sync-interest-monthly-current` permanece
deshabilitada, incluso para ejecución manual desde Operaciones, salvo que
`SALESFORCE_INTEREST_MONTHLY_CURRENT_SYNC_ENABLED=true`. Su cron propuesto es
03:10 `Europe/Madrid`, con ventana de 240 minutos, gracia de 90 y exclusión
persistente; si `OPERATIONS_SCHEDULED_TASK_KEYS` está configurada, debe permitir esa clave.
El despliegue no autoriza cambiar ninguna de esas condiciones ni reactivar el
scheduler: primero realizar el preflight, la autorización de lectura Salesforce
y una aprobación operacional separada. Un fallo conserva checkpoints y puede
reanudarse con la razón compatible y el lease caducado; no iniciar una revisión paralela
ni eliminar evidencia para repetirla.

La tarea no toca `salesforce_interest_generations`, el puntero de publicación ni
los lectores oficiales. F2/F2M/F5 completadas son evidencia operativa de estado
actual, no certificación histórica, cobertura `as-of` ni autorización para
publicar. Registrar sólo ID/revisión/cutoff/estado y contadores agregados; no
tratar una reserva del scheduler ni un exitoso local como evidencia productiva.

Tras una revisión `completed`, sólo `monthly-revision-prepare` con las mismas
opciones y un cutoff estrictamente posterior puede crear la siguiente revisión;
el mismo cutoff devuelve la existente. Conservar el ID, revisión, cutoff y
evidencia de cada ejecución; no cancelar una ejecución activa ni eliminar filas
para repetirla. `month_closed_at_cutoff` sólo indica que el cutoff alcanzó el
fin funcional: `as_of_cutoff_certified=false`, F5 no se inicia automáticamente
y certificación histórica indisponible permanecen obligatorios. La migración de revisiones debe
estar aplicada antes de usar esta operación; no se ha verificado en este
documento una migración productiva, MariaDB ni CI.

### Staging local de meses verificados, sin publicación

Después de comprobar individualmente F2/F2M/F5 `completed`, sus verificaciones
y manifiestos, un operador autorizado puede preparar **solo referencias** a
las materializaciones elegidas. La migración
`2026_11_10_120000_create_interest_monthly_consolidation_staging.php` debe
haberse aplicado en el despliegue autorizado antes de usar el comando. Esta
guía no autoriza ejecutarlo en producción, ni hacer migraciones ahora.

```text
php artisan salesforce:stage-interest-months --materialization=<id_f2m_octubre> --materialization=<id_f2m_noviembre> --reason="motivo operativo revisado"
php artisan salesforce:stage-interest-months --run=<id> --status
php artisan salesforce:stage-interest-months --run=<id> --resume --reason="mismo motivo operativo revisado"
```

Anotar el ID de staging y conservar su manifiesto en el circuito de evidencia
restringido. El comando no consulta Salesforce, usa lotes de 500 con
checkpoint transaccional y lease; un fallo deja el último lote confirmado.
Si detecta una revisión obsoleta, manifiesto cambiado, fecha fuera de mes,
Salesforce ID u origen de migración duplicado, no elegir un ganador ni borrar
filas: investigar el conflicto y preparar otro staging después de resolver
la evidencia de origen bajo autorización. Las filas originales F2/F2M/F5
permanecen intactas.

El resultado declara `global_coverage_verified=false`. Aunque todos los meses
seleccionados terminen, no certifica el universo histórico, hard deletes, F5
global ni un cutoff común; no invocar por ello certificación o publicación de
`InterestGenerationStore`, ni cambiar el publication pointer. Para desactivar
la etapa basta no invocar la CLI; el rollback de esquema rechaza eliminar
evidencia existente. Una escritura SQL directa fuera de los escritores Laravel
requiere revocar y revalidar la evidencia mensual antes de preparar o confiar
en un staging; la revisión de integridad no la detecta automáticamente.

**Carga inicial, tras autorización independiente:** `salesforce:sync-monthly-commercial`
y `salesforce:sync-opportunities` admiten `--from=2026-11-01` y `--to=YYYY-MM-DD`
con fin exclusivo al inicio del día Madrid; elegir el día siguiente al último
día civil que se quiere cubrir y documentar el corte observado. La ventana
incremental `--days=2` de ambos no reconstruye los días anteriores por sí
sola. `salesforce:sync-calls` usa solo `--days`; calcular antes una ventana que
alcance el 1 de noviembre y verificar la fecha mínima/máxima realmente
persistida. Meta y Google usan `--days=120` en el catálogo, seguidos de
atribución y `reports:refresh-campaigns` únicamente cuando sus dependencias
estén listas. Stock genera fotografías diarias y no puede reconstruir una
fotografía del 1 de noviembre desde vehículos actuales. Comisiones y cierres
económicos siguen su contrato y autorización propios. Ninguna de estas
indicaciones ejecuta tareas ni acredita cobertura histórica; registrar los
resultados y reconciliar antes de permitir lecturas o publicaciones.

**Rollback:** volver a lista vacía, reconstruir caché de configuración y
comprobar que no se crean reservas nuevas. Dejar terminar o gestionar las ya
activas mediante su protocolo fenced; restaurar código y configuración del
release anterior únicamente después de esa comprobación. No eliminar runs,
snapshots ni journals. La lista ausente volvería al comportamiento previo,
por lo que no usar ausencia de variable como mecanismo de apagado.

## Intereses operativos octubre/noviembre: despliegue futuro de KPI y UTM

Este procedimiento **no autoriza** ejecución productiva desde la PR. Revisar
backup, espacio para ciphertext/índices, `APP_KEY` persistente, permisos CLI y
estado de los dos flags provisionales antes de un despliegue aprobado. Aplicar
en ventana autorizada `2026_11_18_120000_add_operational_interest_utm_evidence`
y `2026_11_18_130000_add_operational_interest_kpi_projection` mediante el
comando habitual `php artisan migrate --force`; comprobar que ambas figuran
como `Ran` y que no se tocaron runs completados. Los runs que ya estaban
`prepared`/`failed` se reanudan en contrato UTM v1, sin introducir columnas
nuevas a mitad de ejecución; solo un `prepare` posterior crea v2. MariaDB puede confirmar DDL
por partes: las columnas UTM se comprueban antes de añadirlas en un reintento.
No ejecutar `migrate:rollback` para borrar evidencia: ambos `down()` preservan
columnas y tablas. No hay variable nueva, scheduler ni consulta Salesforce en
la migración o en la CLI de proyección.

Verificar primero por el comando `salesforce:sync-interests-operational status
--run-id=<id>` que el run mensual pretendido está `completed` y activo;
comprobar con `salesforce:sync-interest-activities-operational status
--run-id=<id_actividad>` el `source_run_id`, estado, actividad compatible y
`coverage_complete`. Si falta actividad, la proyección KPI rechaza sin tocar
el puntero Interest. Tras revisar las fuentes locales y la eventual cuarentena,
un operador autorizado puede preparar **solo evidencia local**:

```text
php artisan reports:project-operational-interest-kpis 2026-11 --confirm
```

Para octubre, el mismo comando con `2026-10` exige previamente un run
operativo **real, completado y activado** de octubre y su actividad compatible;
esta PR no lo extrae ni lo activa. La vista antigua de octubre permanece
disponible bajo sus controles hasta ese momento. La CLI procesa hasta 500
Interests por lote, no llama a Salesforce y no reescribe runs fuente. Registra
cabecera por pareja de runs, fecha de referencia, instante de observación
local de usuarios y huella HMAC de sus campos relevantes. Si cambia un puntero
o los usuarios durante el build, no publica la proyección; el reintento limpia
únicamente filas derivadas de una cabecera **incompleta** bajo lease fenced.
Los runs fuente y la última versión KPI completada permanecen intactos.

Comprobar luego `/informes/leads?period=november_2026` como administrador:
universo, filtros combinados, versión, cobertura Task/Event, fecha de
referencia, elegibilidad y valores `null` cuando la cuarentena impide acreditar
ausencia de actividad. Si todas las incidencias son `new_during_verify`,
comprobar que el alcance desconocido se limita a los Interests con `WhatId`
conservado; cualquier otro motivo amplía la incertidumbre a todos los
potenciales sin actividad reciente. Repetir para octubre **solo tras su propia activación**.
La ruta oficial sin período debe seguir preferiendo generación publicada si
existe; usuarios no autorizados conservan 403/404 y las respuestas
provisionales `no-store, private`. Un cambio de run Interest/actividad retira
automáticamente la proyección KPI anterior de la lectura; hay que ejecutar
de nuevo la CLI tras la nueva pareja de runs. Cambios en `salesforce_users`
posteriores a la proyección no son sincronización ni snapshot histórico:
revisar su fecha observada y preparar una versión operativa nueva cuando se
necesite actualizar la clasificación.

Las futuras PR de Campañas y Reservas/Ventas podrán consumir
`OperationalInterestSourceReader` en procesos administrativos. Deben fijar
run/clave/actividad, exigir `utm_contract_version=2` para UTM, verificar
ambos punteros al terminar, y comprobar cobertura, cutoffs y relaciones
Opportunity directas/inversas antes de activar datasets dependientes. Sus
readiness, fórmulas, snapshots económicos, cierres y exportaciones siguen
leyendo sus fuentes actuales; ningún dataset dependiente se reconstruye en
esta operación. Los UTM v1 son **desconocidos**, no vacíos acreditados.

**Desactivación/rollback de aplicación:** apagar el flag provisional del mes
afectado, reconstruir caché de configuración según el procedimiento ordinario
y comprobar 404 para la vista; conservar tablas, runs y proyecciones. Restaurar
el release anterior solo tras comprobar compatibilidad de esquema y workers;
no repuntar manualmente versiones ni borrar registros. El coste MariaDB de
las dos DDL, la duración del build con volumen productivo, la actualidad del
catálogo local `salesforce_users` y la semántica Salesforce de UTM requieren
medición supervisada; las pruebas sintéticas y CI no certifican esos datos.
## Automatización operacional mensual de Interests (desactivada por defecto)

La tarea `salesforce-sync-interest-operational-current` orquesta únicamente la
fuente operacional provisional del mes actual en `Europe/Madrid`. Su horario
catalogado es `20 2 * * *`, antes de Stock, con ventana operacional de 240 minutos
y reserva persistente. El catálogo la mantiene deshabilitada mediante
`OPERATIONS_INTEREST_OPERATIONAL_CURRENT_SYNC_ENABLED=false`.

La secuencia es estricta: reutiliza/reanuda el run de Interests operacional del
mes, reconstruye su snapshot de calidad, reutiliza/reanuda el run de Task/Event
ligado al `run_id` activo y construye la proyección KPI local. La tarea conserva
los identificadores reales entre fases y no invoca el pipeline oficial
`salesforce:sync-interest-reporting`, el refresco F2/F2M/F5 mensual ni ningún
comando histórico. También falla cerrado si el mes actual no está incluido en
el contrato explícito del proyector KPI (actualmente octubre/noviembre de 2026).

Activación gradual, solo con intervención humana:

```env
OPERATIONS_INTEREST_OPERATIONAL_CURRENT_SYNC_ENABLED=true
OPERATIONS_SCHEDULED_TASK_KEYS=salesforce-sync-interest-operational-current
```

La reserva del catálogo invoca `operations:run` con el argumento explícito
`--allow-salesforce-read`; una ejecución manual sin ese argumento debe fallar
antes de construir la automatización. La allowlist no sustituye el flag: ambos
controles deben permitir la tarea.

Después de actualizar la configuración y reiniciar los workers según el
procedimiento de despliegue, verificar `schedule:list`, la reserva operacional,
los tres run IDs y la proyección completada. Ampliar la allowlist solo después
de observar una ejecución íntegra. Para rollback, apagar el flag o retirar la
clave de la allowlist, conservar todos los runs y evidencias, y no ejecutar
rollback de migraciones ni borrar punteros.
### Preflight seguro del scheduler tras un incidente de caché

El cron y los comandos administrativos deben ejecutarse con el mismo principal
`www-data`. Para comprobar el entorno sin iniciar integraciones:

```bash
docker exec -u www-data -w /var/www laravel-informes-app \
  /usr/local/bin/php artisan operations:preflight
```

El comando verifica exclusivamente usuario efectivo, directorios Laravel,
round-trip temporal del store de caché, hasta 1.000 entradas existentes de la
ruta de caché y conexión MariaDB. El valor temporal se elimina incluso si la
lectura falla; un resultado positivo no acredita ninguna
sincronización ni fecha de corte. Si falla, detener el diagnóstico de tareas y
corregir únicamente la ruta concreta mediante el procedimiento del despliegue.
No usar root permanente, `chmod -R 777`, `chown -R` indiscriminado ni limpiar la
caché para ocultar una reserva operacional.
### Cadena diaria operacional de Campañas

La nueva clave `campaigns-sync-daily-operational` y la variable
`CAMPAIGN_OPERATIONAL_DAILY_AUTOMATION_ENABLED` están desactivadas por defecto.
La cadena es provisional: actualiza fuentes operacionales y prepara atribución,
pero no publica generaciones oficiales ni modifica cierres económicos. Antes de
activar, debe autorizarse la clave y todas sus dependencias en la allowlist,
validar workers con configuración fresca y comprobar runs, cortes, cobertura e
incidencias. Una dependencia fallida impide preparar una nueva atribución.
La activación automática de la atribución operacional de Campañas se controla
separadamente de la sincronización diaria mediante
`CAMPAIGN_OPERATIONAL_DAILY_AUTO_ACTIVATE_ENABLED` y exige cobertura completa
y huellas vigentes. Las incidencias de clasificación `salesforce_only` no son
bloqueantes por sí mismas; una cobertura insuficiente sí lo es. Sin esa aprobación, el resultado
queda preparado y pendiente de revisión administrativa.
La cadena usa las reservas del catálogo directamente, por lo que no debe
añadirse un segundo cron para sus dependencias; las tareas individuales
mantienen sus ventanas ordinarias y se reutilizan únicamente si la evidencia
persistida sigue siendo compatible con el Interest actual.

## Assets compilados versionados: despliegue y recuperación (2026-12-03)

Esta sección es el procedimiento vigente para `public/build`. La causa raíz
del incidente corregido fue publicar el código fuente de Campañas con una
compilación anterior: el build histórico contenía `grid-column: span 2` y
comportamiento previo de Campañas mientras el código fuente ya estaba
actualizado. La compilación canónica se realiza fuera de producción, se
versiona junto al código y CI comprueba que el build limpio no modifica el
árbol versionado.

### Preparación en desarrollo y CI

1. Usar Node.js `22.12.0`, fijado en `.nvmrc` y en
   `.github/workflows/ci.yml`, con las dependencias de `package-lock.json`:

   ```bash
   npm ci --ignore-scripts
   npm run build
   npm run verify:assets
   ```

   `verify:assets` valida ambos manifests, las referencias `assets/...` que
   aparecen en manifests, CSS y JavaScript, archivos sobrantes, symlinks y el
   estado Git. No sustituye una comprobación semántica de imports relativos ni
   una validación visual. Un archivo generado nuevo, una eliminación de un
   archivo versionado o una modificación de un asset hace fallar el control.
   Los archivos vacíos legítimos no se rechazan por tamaño.
   El control presupone un checkout limpio que ya contiene el build esperado:
   si una compilación local modifica `public/build`, el fallo de estado Git es
   deliberado hasta incorporar esos artefactos al commit y repetir la
   comprobación en un checkout limpio o en CI.
2. No modificar a mano bundles minificados, hashes ni manifests. La fuente de
   `public/build` es siempre el resultado de Vite.
3. La PR debe contener en el mismo cambio los inputs, manifests y assets
   resultantes. Antes de aprobarla, comprobar `git diff --check`, la suite PHP,
   la suite JavaScript y los seis informes. No se publica ningún asset
   deliberadamente incorrecto para probar CI; las pruebas positivas y
   negativas del verificador usan repositorios temporales aislados.

### Despliegue autorizado en el servidor existente

Producción no instala dependencias frontend y no ejecuta Node, npm ni Vite.
Estos pasos son un runbook para una ventana aprobada; no se ejecutan desde la
PR ni sustituyen la autorización operativa.

1. Entrar en el contenedor o entorno que ya expone `/var/www` y comprobar el
   commit y el estado sin imprimir `.env` ni secretos:

   ```bash
   cd /var/www
   git rev-parse --show-toplevel
   git rev-parse HEAD
   git status --short --untracked-files=all --ignored -- public/build
   ```

   El estado debe estar limpio. Si hay cambios locales, archivos no
   versionados o ignorados en `public/build`, detenerse y conservarlos para
   revisión; no ejecutar `git clean`, `git reset --hard` ni borrados globales.
2. Confirmar que `/var/www/.asset-backups` está en un volumen o ruta persistente
   del despliegue Docker. Identificar el contenedor real y revisar únicamente
   sus montajes, sin copiar credenciales:

   ```bash
   docker ps --format '{{.ID}} {{.Names}}'
   docker inspect <contenedor-real> --format '{{range .Mounts}}{{println .Source " -> " .Destination}}{{end}}'
   ```

   Si el backup no es persistente, detener la operación hasta corregir la
   infraestructura aprobada.
3. Crear un backup fechado exclusivamente del build actual y registrar el
   commit y el inventario que hacen compatible ese backup con el código:

   ```bash
   set -euo pipefail
   stamp="$(date -u +%Y%m%d-%H%M%S)"
   backup_root=/var/www/.asset-backups
   release_sha="$(git rev-parse HEAD)"
   archive="$backup_root/build-$stamp.tar.gz"
   metadata="$backup_root/build-$stamp.meta"
   test -d "$backup_root"
   tar -czf "$archive" -C /var/www public/build
   tar -tzf "$archive" >/dev/null
   {
       printf 'commit=%s\n' "$release_sha"
       (
           cd /var/www/public/build
           sha256sum manifest.json fonts-manifest.json
       )
       printf 'inventory:\n'
       tar -tzf "$archive" | sort
   } > "$metadata"
   test -s "$metadata"
   ```

   Conservar los nombres del archivo y de sus metadatos en el parte de
   operación. El metadato es necesario para una recuperación TAR segura; no
   usar backups antiguos que no tengan su `commit=` verificable. No incluirlos
   en Git ni copiarlos a `public/`.
4. Debido a que `git pull` actualiza archivos sobre el mismo directorio y no
   se ha verificado un sistema de releases atómicos, usar la ventana de menor
   tráfico y el modo de mantenimiento ya aprobado para la aplicación. Antes
   del pull, si el procedimiento operativo lo exige, ejecutar la entrada y
   después verificarla:

   ```bash
   php artisan down --render='errors::503' --retry=60
   ```

   Si el entorno no permite mantenimiento, no afirmar atomicidad: coordinar
   drenaje/pausa de peticiones con el responsable de infraestructura. Las
   pestañas abiertas antes del cambio pueden conservar referencias a hashes
   anteriores y deberán recargarse tras validar el release.
5. Actualizar solo mediante fast-forward desde la rama aprobada. Registrar el
   commit objetivo después de la actualización:

   ```bash
   git fetch origin main
   git pull --ff-only origin main
   git rev-parse HEAD
   git status --short --untracked-files=all --ignored -- public/build
   ```

   Si no es posible el fast-forward, detenerse y preparar una nueva revisión;
   no forzar la rama ni resolverla con un reset destructivo.
6. Validar manifests, assets y referencias con PHP, sin Node ni npm. El
   siguiente control acepta assets vacíos, pero rechaza JSON inválido,
   referencias fuera de `public/build/assets`, archivos faltantes, symlinks y
   archivos físicos sin referencia:

   ```bash
   php <<'PHP'
   <?php
   $build = getcwd().'/public/build';
   $references = [];
   $add = function (mixed $value) use (&$add, &$references): void {
       if (is_string($value)) {
           preg_match_all('~(?:/build/)?(assets/[A-Za-z0-9._-]+)~', $value, $matches);
           foreach ($matches[1] as $path) {
               if (str_contains($path, '..')) {
                   throw new RuntimeException("Asset path outside build: {$path}");
               }
               $references[$path] = true;
           }
           return;
       }
       if (is_array($value)) {
           foreach ($value as $child) {
               $add($child);
           }
       }
   };
   foreach (['manifest.json', 'fonts-manifest.json'] as $name) {
       $path = $build.'/'.$name;
       if (!is_file($path)) {
           throw new RuntimeException("Missing {$name}");
       }
       $contents = file_get_contents($path);
       $add(json_decode($contents, true, 512, JSON_THROW_ON_ERROR));
   }
   $physical = [];
   $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($build.'/assets', FilesystemIterator::SKIP_DOTS));
   foreach ($iterator as $file) {
       if ($file->isLink() || !$file->isFile()) {
           throw new RuntimeException('Non-regular asset: '.$file->getPathname());
       }
       $relative = 'assets/'.str_replace('\\', '/', substr($file->getPathname(), strlen($build.'/assets/')));
       $physical[$relative] = true;
       if (preg_match('/\.(?:css|js)$/', $relative) === 1) {
           $add(file_get_contents($file->getPathname()));
       }
   }
   $missing = array_diff_key($references, $physical);
   $extra = array_diff_key($physical, $references);
   if ($missing || $extra) {
       throw new RuntimeException('Asset set differs from manifests');
   }
   echo 'Production asset manifests and files are coherent'.PHP_EOL;
   PHP
   git status --short --untracked-files=all --ignored -- public/build
   ```

   El último `git status` debe no mostrar líneas. Comprobar también que el
   commit desplegado es el aprobado y que `manifest.json` apunta al CSS y
   JavaScript vigentes. No ejecutar migraciones, sincronizaciones, backfills ni
   comandos de negocio por un cambio de assets.
7. Finalizar la ventana según el procedimiento normal. Para un cambio solo de
   assets no se requiere migración ni limpieza de caché Laravel; si el release
   incluye código PHP/configuración, aplicar únicamente las operaciones de
   caché y reinicio previstas para ese release. Después de validar los seis
   informes (Leads, Reservas/Ventas, Llamadas, Campañas, Comisiones y Stock),
   salir del mantenimiento:

   ```bash
   php artisan up
   ```

### Recuperación y rollback

El rollback debe restaurar una pareja compatible de código, manifests y
assets. La vía preferida es publicar mediante Git un commit aprobado que
revierta el release y volver a ejecutar el mismo control de coherencia. No se
usa `git reset --hard` ni `git clean -fdx` como operación habitual.

El TAR es solo una contingencia para corrupción del build mientras el código
desplegado sigue siendo exactamente el commit registrado en sus metadatos. Un
backup sin archivo `.meta`, sin `commit=` verificable o sin inventario completo
no es apto para esta vía: usar el rollback Git o preparar un forward fix.

### Recuperación TAR segura

El siguiente procedimiento nunca extrae directamente sobre `public/build`.
Primero valida el archivo y sus dos manifests en una carpeta temporal aislada,
conserva el build sustituido y solo después realiza un intercambio controlado.
Si cualquier paso de reemplazo o validación falla, se conserva el modo de
mantenimiento y se restaura el build anterior desde la carpeta temporal.

1. Entrar en la ventana aprobada y comprobar que el código desplegado coincide
   con el `commit=` del backup. No usar el TAR para cambiar código:

   ```bash
   set -euo pipefail
   cd /var/www
   backup_root=/var/www/.asset-backups
   stamp="$(date -u +%Y%m%d-%H%M%S)"
   archive="$backup_root/build-<timestamp>.tar.gz"
   metadata="$backup_root/build-<timestamp>.meta"
   live_build=/var/www/public/build
   current_sha="$(git rev-parse HEAD)"
   test -f "$archive"
   test -f "$metadata"
   backup_sha="$(sed -n 's/^commit=//p' "$metadata")"
   test -n "$backup_sha"
   test "$backup_sha" = "$current_sha"
   test -d "$live_build"
   ```

   Si el commit no coincide, detenerse. Publicar mediante Git el commit
   aprobado que contiene el código y sus assets compatibles; no extraer solo
   el build de otra versión.
2. Verificar el contenido del TAR antes de extraerlo. Solo se admiten el
   directorio `public/build`, `assets/` y los dos manifests; se rechazan rutas
   absolutas, traversal, entradas inesperadas y un archivo que no contenga
   ambos manifests:

   ```bash
   entries="$(tar -tzf "$archive")"
   test -n "$entries"
   if printf '%s\n' "$entries" | grep -Eq '(^/|(^|/)\.\.?(/|$))'; then
       echo 'Unsafe path in rollback archive' >&2
       exit 1
   fi
   if printf '%s\n' "$entries" | grep -Evq '^(public/build/?|public/build/assets(/.*)?|public/build/(manifest\.json|fonts-manifest\.json))$'; then
       echo 'Unexpected path in rollback archive' >&2
       exit 1
   fi
   printf '%s\n' "$entries" | grep -qx 'public/build/manifest.json'
   printf '%s\n' "$entries" | grep -qx 'public/build/fonts-manifest.json'
   ```
3. Extraer en una carpeta temporal del volumen persistente de backups y
   comparar el inventario del TAR con lo realmente extraído. No se modifica
   todavía el build activo:

   ```bash
   rollback_tmp="$(mktemp -d "$backup_root/rollback.XXXXXX")"
   rollback_state="$backup_root/rollback-$stamp.state"
   printf 'archive=%s\ncurrent_sha=%s\n' "$archive" "$current_sha" > "$rollback_state"
   tar -xzf "$archive" -C "$rollback_tmp" --no-same-owner
   candidate="$rollback_tmp/public/build"
   test -d "$candidate/assets"
   tar -tzf "$archive" | sed '/\/$/d' | sort > "$rollback_tmp/archive.files"
   find "$candidate" \( -type f -o -type l \) -printf 'public/build/%P\n' | sort > "$rollback_tmp/extracted.files"
   diff -u "$rollback_tmp/archive.files" "$rollback_tmp/extracted.files"
   grep -E '^[0-9a-fA-F]{64}  (manifest|fonts-manifest)\.json$' "$metadata" > "$rollback_tmp/manifest.sha256"
   test -s "$rollback_tmp/manifest.sha256"
   (
       cd "$candidate"
       sha256sum -c "$rollback_tmp/manifest.sha256"
   )
   ```

4. Validar ambos manifests, referencias CSS/JavaScript, symlinks, archivos
   físicos y el conjunto exacto del candidato. Este bloque acepta ficheros
   vacíos legítimos y no consulta ningún servicio externo:

   ```bash
   validator="$rollback_tmp/validate.php"
   cat > "$validator" <<'PHP'
   <?php
   $build = getenv('BUILD_ROOT');
   if (!is_string($build) || !is_dir($build.'/assets')) {
       throw new RuntimeException('Rollback build directory is unavailable');
   }

   $topLevel = array_values(array_diff(scandir($build), ['.', '..']));
   sort($topLevel);
   if ($topLevel !== ['assets', 'fonts-manifest.json', 'manifest.json']) {
       throw new RuntimeException('Unexpected rollback build top-level entries');
   }

   $references = [];
   $addReferences = function (mixed $value, string $context) use (&$addReferences, &$references): void {
       if (is_string($value)) {
           if (str_contains($value, 'assets/') && preg_match('~(?:^|[^A-Za-z0-9_.-])((?:/build/)?assets/[A-Za-z0-9._-]+)~', $value) !== 1) {
               throw new RuntimeException("Invalid asset reference in {$context}");
           }
           preg_match_all('~(?:^|[^A-Za-z0-9_.-])((?:/build/)?assets/[A-Za-z0-9._-]+)~', $value, $matches);
           foreach ($matches[1] as $path) {
               $path = ltrim($path, '/');
               if (str_contains($path, '..') || str_contains($path, '\\')) {
                   throw new RuntimeException("Unsafe asset reference in {$context}");
               }
               $references[$path] = true;
           }
           return;
       }
       if (is_array($value)) {
           foreach ($value as $key => $child) {
               $addReferences($child, $context.'.'.$key);
           }
       }
   };

   foreach (['manifest.json', 'fonts-manifest.json'] as $name) {
       $path = $build.'/'.$name;
       if (!is_file($path) || is_link($path)) {
           throw new RuntimeException("Missing or unsafe {$name}");
       }
       $contents = file_get_contents($path);
       $addReferences(json_decode($contents, true, 512, JSON_THROW_ON_ERROR), $name);
   }

   $physical = [];
   $iterator = new RecursiveIteratorIterator(
       new RecursiveDirectoryIterator($build.'/assets', FilesystemIterator::SKIP_DOTS)
   );
   foreach ($iterator as $file) {
       if ($file->isLink() || !$file->isFile()) {
           throw new RuntimeException('Rollback asset is not a regular file');
       }
       $relative = 'assets/'.str_replace('\\', '/', substr($file->getPathname(), strlen($build.'/assets/')));
       $physical[$relative] = true;
       if (preg_match('/\.(?:css|js)$/', $relative) === 1) {
           $addReferences(file_get_contents($file->getPathname()), $relative);
       }
   }

   $missing = array_diff_key($references, $physical);
   $extra = array_diff_key($physical, $references);
   if ($missing || $extra) {
       throw new RuntimeException('Rollback asset inventory differs from manifest references');
   }
   echo 'Rollback candidate is coherent'.PHP_EOL;
   PHP
   BUILD_ROOT="$candidate" php "$validator"
   ```

5. Enter maintenance mode, preserve the currently active build as a separate
   contingency archive, and exchange directories only after the candidate has
   passed validation. The active build is never deleted without a recoverable
   copy:

   ```bash
   php artisan down --render='errors::503' --retry=60
   previous_archive="$backup_root/pre-rollback-build-$stamp.tar.gz"
   tar -czf "$previous_archive" -C /var/www public/build
   tar -tzf "$previous_archive" >/dev/null
   mv "$live_build" "$rollback_tmp/current-build"
   if ! mv "$candidate" "$live_build"; then
       mv "$rollback_tmp/current-build" "$live_build" || {
           echo 'CRITICAL: active build was moved but could not be restored' >&2
           exit 1
       }
       echo 'Rollback candidate could not be installed' >&2
       exit 1
   fi
   ```

6. Re-run the validator created in step 4 with
   `BUILD_ROOT="$live_build"`. If it fails, restore the preserved directory
   before leaving maintenance mode:

   ```bash
   restore_previous() {
       if [ -d "$live_build" ]; then
           mv "$live_build" "$rollback_tmp/failed-build"
       fi
       mv "$rollback_tmp/current-build" "$live_build" || {
           echo 'CRITICAL: rollback failed and previous build could not be restored' >&2
           exit 1
       }
   }

   if ! BUILD_ROOT="$live_build" php "$validator"; then
       restore_previous
       echo 'Rollback aborted; previous build restored' >&2
       exit 1
   fi
   if ! git diff --exit-code HEAD -- public/build/; then
       restore_previous
       echo 'Rollback aborted; Git build differs from the deployed commit' >&2
       exit 1
   fi
   status_output="$(git status --porcelain --untracked-files=all --ignored -- public/build/)" || {
       restore_previous
       echo 'Rollback aborted; Git status could not be verified' >&2
       exit 1
   }
   if [ -n "$status_output" ]; then
       restore_previous
       echo 'Rollback aborted; public/build is not clean in Git' >&2
       exit 1
   fi
   ```

   The validator is the exact heredoc from step 4 in the isolated temporary
   rollback directory; do not invent or run a different validator. The two Git
   checks must produce no output. If either fails, keep maintenance mode, restore
   `rollback_tmp/current-build`, and investigate instead of deleting files.
7. Only after the candidate, the live directory, the manifests, the complete
   inventory and the Git state pass validation, remove the isolated temporary
   directory and leave maintenance mode:

   ```bash
   rm -rf -- "$rollback_tmp"
   rm -f -- "$rollback_state"
   php artisan up
   ```

   These removals target only the temporary rollback directory and its state
   file, never the repository or another public directory. Keep both
   `build-<timestamp>.tar.gz` and `pre-rollback-build-<timestamp>.tar.gz` as
   incident evidence until the release is accepted. If the shell, `mv` or
   validation process is interrupted, do not clean the temporary directory:
   use `rollback_state` and the `current-build`/`failed-build` directories to
   complete or reverse the exchange manually while maintenance remains active.

After any recovery, recargar las pestañas abiertas, repetir la validación de los
seis informes y comprobar que no quedan assets adicionales, faltantes,
ignorados o no versionados. No ejecutar migraciones, sincronizaciones,
backfills, npm ni Vite en producción.

## Campañas multinegocio — preparación y límites de activación (2026-12-14)

La aplicación prepara cuatro ámbitos de Campañas mediante
CampaignBusinessScope: HR Motor, HR New Cars, HR Renting y Consolidado. La
asignación es por (platform, account_id) y se mantiene centralizada en
config/campaigns.php; no debe sustituirse por heurísticas de nombres. El MCC
de Google (7316178854) es una referencia de organización y no autoriza por sí
solo a leer o activar cuentas.

Esta entrega no activa las cuentas nuevas en producción, no ejecuta
sincronizaciones ni reconstruye atribuciones. Antes de activar cualquier
cuenta nueva deben existir autorización operativa, credenciales gestionadas
fuera de Git, cobertura de runs de Meta/Google, evidencia certificada de
Interests y una revisión de recuentos por cada (platform, account_id,
campaign_id). La incorporación histórica debe ser aditiva y no puede reabrir
cierres mensuales económicos.

Tras una migración autorizada, comprobar en entorno de validación que el
selector filtra exactamente las seis identidades, que Consolidado recomputa
los ratios desde agregados, que New Cars/Renting dejan en null las métricas
comerciales no certificadas y que Dirección mantiene el acceso operativo de
HR Motor. Confirmar también que los CSV no contienen valores interpretables
como fórmulas. Estas comprobaciones son de lectura; no constituyen permiso de
despliegue ni de sincronización productiva.

### Integridad histórica y retención de snapshots directos — 2027-01

La lectura de un run operativo histórico no compara ya su huella con el ID de
la última sincronización global. La huella mensual de relaciones se calcula
contra el run de Interests del mes, las referencias directas de la última
fotografía completa y las Opportunities locales relevantes. Por ello, una
ejecución posterior de otro período puede convivir con noviembre; un cambio
real de esos datos obliga a preparar una nueva versión y la versión activa
anterior permanece hasta una activación válida.

La limpieza de detalle de `salesforce_opportunity_interest_directs` no es una
fuente de recuperación histórica independiente: conserva la ejecución completa
más reciente, que debe volver a contener la relación global consultable. Si la
última ejecución está incompleta, tiene cutoff insuficiente o carece de huella
válida, el informe bloquea la evidencia comercial en vez de aparentar cobertura.
No se deben borrar snapshots, reabrir cierres ni ejecutar backfills para
resolver ese bloqueo sin una autorización operativa separada.

El cambio de esquema es aditivo y añade
`relationship_fingerprint_version` a `campaign_operational_runs`, con valor 1
para datos existentes y valor 2 para nuevas preparaciones, además del índice
mensual de relaciones inversas. Los runs antiguos solo se promueven a versión 2
cuando la comparación de sus filas materializadas con la evidencia local
actual es exacta; no se reescriben sus atribuciones ni snapshots.

Para actualizar el mes vigente, usar únicamente la cadena de scheduler ya
documentada, comprobar sus seis dependencias y revisar que el resultado sea
`prepared`/`completed` con `opportunity_coverage_complete=true` antes de
activar. Una ejecución parcial o fallida deja el run activo anterior. La
recuperación de evidencia económica histórica ausente requiere una operación
adicional aprobada del proveedor o un snapshot certificado; una revisión
manual no convierte esos datos en métricas certificadas.

## Campañas — estabilidad de huellas abiertas y transición legacy (2027-01)

Las sincronizaciones Meta/Google pueden volver a descargar una ventana móvil de
120 días. La huella económica mensual abierta no usa el ID del run, `updated_at`,
la hora de consulta ni mensajes de diagnóstico: conserva solo las métricas
efectivas y la cobertura por cuenta del mes. Por ello, un run nuevo con los
mismos valores no invalida noviembre o diciembre; un cambio material de ese
mes sí exige una nueva preparación. Una variación exclusiva de otro mes no
reabre el mes consultado. Los meses cerrados permanecen fijados a su snapshot y
a sus revisiones aprobadas.

Las ventanas se interpretan como `[period_start_at, period_end_at)`. Antes de
considerar una ejecución válida, verificar que `period_end_at` sea estrictamente
posterior al inicio del segmento y que la relación de cuentas del run cubra
cada `(platform, account_id)` solicitado. Una cuenta ausente queda bloqueada o
parcial y no se representa como gasto cero.

El dashboard no muta runs legacy ni recorre el journal completo en una lectura
HTTP en caché fría: para una huella v2 solo comprueba la versión persistida. Un run con
`relationship_fingerprint_version` inferior a 2 permanece no publicable hasta
una transición explícita del builder administrativo. La transición bloquea la
fila, fuerza evidencia fresca, compara las atribuciones materializadas con la evidencia mensual y, solo
si coinciden, persiste la huella v2 y `relationship_fingerprint_migrated_at`
en una transacción idempotente. Si falla la comparación, se conserva el run y
el puntero activo anterior; no se reescriben atribuciones, snapshots ni cierres.
La migración de la columna es aditiva y no debe ejecutarse manualmente en
producción fuera del procedimiento normal de release.

La prueba local de rendimiento con 25.547 Interests sintéticos usó inserciones
por lotes. Registró 27.555 ms de preparación, 451 ms de lectura HTTP, 90
consultas HTTP y 72 MB de memoria pico, sin leer
`salesforce_interest_operational_rows` durante la petición. Estas cifras son
orientativas del entorno SQLite local; CI debe repetir la validación en su
entorno canónico. La recuperación de evidencia publicitaria histórica ausente
requiere una operación autorizada del proveedor o un snapshot certificado; una
revisión manual no certifica por sí sola el mes.
