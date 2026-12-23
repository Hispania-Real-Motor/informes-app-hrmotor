# Informe de Interests — contrato ROT-1

## Aislamiento del registro central de rutas — 2026-12-16

El registro compartido `routes/web.php` mantiene las rutas de cada informe
aisladas por su prefijo y middleware de acceso. La ampliación de esta entrega
solo añade endpoints de revisión de cierres bajo `/informes/campanas`; no
habilita acceso a Interests ni cambia sus permisos, filtros o exportaciones.

## Revisión transversal — 2026-12-10 — fuente de antigüedad de Comisiones

La excepción que permite resolver la antigüedad de Comisiones → Delegaciones
desde `Salesforce.User.CreatedDate` pertenece al sincronizador de
`MonthlyCommercial` y solo se activa con su configuración literal y metadata
autorizada. No es una fuente de Interests: no cambia sus universos, filtros,
fuentes Salesforce, fórmulas, disponibilidad, publicación, auditoría ni
permisos. Esta separación se mantiene aunque el validador documental agrupe el
sincronizador mensual compartido bajo los dominios de Interests y Reservas.

## Metadatos de sincronización compartidos — 2026-12-10

`ReportSyncRunService` admite ahora que un comando con fases independientes
conserve `status=completed` para la fuente general y registre en `stats` un
`overall_status=partial` junto con un error técnico de una fase secundaria. El
comando mensual de Salesforce usa este contrato cuando falla la preparación o
el roster de Store Manager: Leads, Tasks, Events y summaries siguen siendo
actualizados, y el comando devuelve fallo para reintento. Interests no consume
la evidencia del roster ni cambia por ello sus fuentes, KPI, publicación o
estado económico; las llamadas existentes a `ReportSyncRunService` mantienen
su comportamiento anterior.

## Estado vigente tras el hotfix del 2026-11-27

La etiqueta visible del informe es **Intereses**; `leads` permanece únicamente
como clave técnica de compatibilidad y no describe el objeto externo. La fuente
oficial publicada conserva prioridad. Cuando no existe una generación oficial,
el Resumen Ejecutivo puede usar el fallback operativo mensual local descrito en
la matriz, con estado provisional/parcial y sin sustituir una indisponibilidad
por cero.

Los aliases históricos `period=october_2026` y `period=november_2026` siguen
siendo administrativos y conservan sus flags de compatibilidad; los meses
canónicos nuevos se habilitan mediante la allowlist descrita abajo. Todas las
vistas provisionales responden `no-store, private`. El acceso vigente es:
Administrador y Dirección pueden
consultar el inventario; Comercial solo puede hacerlo si su `ReportUser` tiene
`salesforce_user_id`. Viewer y usuarios Comerciales sin ese identificador
reciben 403. La autorización se aplica también en los endpoints JSON antes de
leer filas, filtros o agregados; auditoría y exportación del dataset oficial
mantienen sus permisos independientes.

Desde diciembre de 2026 la habilitación de Intereses es reutilizable por mes y
usa la allowlist canónica `SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS`, con
valores separados por comas en formato `YYYY-MM`. La resolución común acepta
meses desde `2026-10`, pero la allowlist solo determina qué identificadores puede
seleccionar o solicitar la interfaz. No demuestra que exista evidencia local ni
que el mes esté disponible: la lectura exige un puntero/proyección validado y
actual. Por tanto, `2026-12` puede aparecer como opción sin que este documento
afirme disponibilidad de diciembre; si falta evidencia o cambia durante la
lectura, la solicitud explícita falla cerrada con 503.

La allowlist también admite el token literal `current` para el circuito
operativo compartido de Campañas e Intereses. En ese caso
`MonthlyOperationalPeriod` resuelve dinámicamente el mes natural vigente en
`Europe/Madrid`; no habilita meses futuros, no sustituye la allowlist de
Intereses ni acredita que exista un run o una proyección válida. La resolución
se realiza en el proceso que prepara o consulta el período, por lo que un cambio
de mes requiere volver a evaluar la configuración y no reutilizar una clave
mensual calculada previamente.

`monthly_operational.aliases` conserva únicamente los identificadores históricos
`october_2026` → `2026-10` y `november_2026` → `2026-11`. Los flags
`SALESFORCE_OCTOBER_2026_PROVISIONAL_ENABLED` y
`SALESFORCE_NOVEMBER_2026_PROVISIONAL_ENABLED` siguen siendo compatibilidad de
esos aliases; no se reconoce ninguna variable mensual específica de diciembre.
Los meses nuevos se expresan con el formato canónico y no se habilitan por el
mero hecho de existir un alias o una entrada de configuración.

La separación entre admisión y evidencia también se conserva en el pipeline
operativo: una versión o run `prepared` no sustituye al puntero `active` ni se
lee por HTTP. Antes de servir el dataset, los lectores revalidan el puntero, la
revisión o `projection_key`, la pareja de runs de actividad y los cutoffs;
cuando el fingerprint o cualquiera de esas referencias deja de coincidir, el
resultado se invalida en vez de degradarse a cero o a una versión no acreditada.
Las rutas `/informes/leads?period=<alias|YYYY-MM>` y los JSON de resumen, KPI,
portales, delegaciones, comerciales, comparativa y calidad de dato comparten
este control. Las auditorías y exportaciones oficiales de KPI/reconciliación
rechazan las vistas provisionales; no existe exportación provisional nueva.

La pantalla HTTP de Leads/Intereses consulta la allowlist de
`SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS`. En cambio,
`ProjectOperationalInterestKpisCommand` y `OperationalInterestCurrentAutomation`
resuelven actualmente el mes a través del dominio de Campañas y, por tanto,
requieren `CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` (o sus flags históricos) para
el pipeline operativo compartido. Es una diferencia comprobada en la
implementación, no una regla de negocio inferida, y queda pendiente de
aclaración antes de unificar ambos contratos.

Para Comercial, el alcance se fija en servidor con `owner_key`, un HMAC-SHA256
del Salesforce User ID usando `app.key`, y se aplica antes de filtros, opciones,
tarjetas y agrupaciones. El ID Salesforce y el sufijo de la clave HMAC no se
usan como nombre ni se muestran en los controles visuales; las claves técnicas
internas se conservan únicamente donde el contrato del endpoint las necesita.
Las distribuciones de comerciales de Administración/Dirección excluyen
propietarios técnicos y propietarios ausentes; las agrupaciones por delegación
también excluyen delegaciones comerciales no acreditadas. El total global de
Intereses no se reduce por esa exclusión. La
clasificación técnica vigente incorpora `Desbloqueos HR` además de las
identidades/nombres técnicos ya existentes. El usuario técnico no es un
comercial elegible ni aparece en los rankings comerciales.

La UI vigente ya no muestra el banner extenso de inventario reconstruido ni la
frase histórica «datos reconstruidos». El badge identifica el período como
provisional y, si existe, su corte; los mensajes de disponibilidad se mantienen
breves. La presentación de actividad, evidencia global y cobertura operativa
se omite o acota para Comercial a su ámbito autenticado. Estas reglas
reemplazan la presentación administrativa anterior; la descripción histórica
se conserva en las secciones posteriores para no confundirla con el contrato
vigente.

El Resumen Ejecutivo presenta los resultados de Intereses, Reservas y Ventas
como acumulados mensuales hasta el último día civil completo observado en
`Europe/Madrid`. El período implícito no incluye el día en curso: en el primer
día del mes, cuando todavía no existe un día completo del mes actual, la
interfaz no solicita una serie vacía ni la presenta como cero; muestra el estado
de ausencia de período completo. Una fecha solicitada explícitamente conserva
su contrato propio y no se modifica por esta regla de fallback. La inversión de Google
Ads y Meta Ads se muestra en un bloque independiente, usando la evidencia
económica por plataforma; una plataforma sin fuente válida conserva valor nulo
y se presenta como no disponible. El período actual del informe de Intereses
vive en el mismo encabezado del Resumen ejecutivo y mantiene los identificadores
que utiliza JavaScript para actualizarlo al cambiar de mes.

Para la distribución operativa de Intereses, los propietarios observados que
corresponden a Call Center o Contact Center se asignan en lectura mediante las
reglas y el roster locales existentes. Contact Center exige coincidencia del
Salesforce User ID con un tramo de roster vigente para la fecha de referencia;
Call Center solo acepta las identidades acreditadas existentes. La clave HMAC
de las proyecciones se resuelve con el mismo algoritmo de `app.key` y las
asignaciones de equipo no inventan una zona geográfica. Esta asignación no
cambia snapshots ni se presenta como certificación histórica.

### Histórico — noviembre de 2026: fuente operativa provisional por mes (en revisión)

La tarea catalogada `salesforce-sync-interest-operational-current` solo
orquesta esta fuente provisional cuando `OPERATIONS_INTEREST_OPERATIONAL_CURRENT_SYNC_ENABLED`
está habilitado y el scheduler le entrega `--allow-salesforce-read`. Ejecuta en
orden el run operacional del mes, el snapshot de calidad, el run Task/Event y
la proyección KPI local; reanuda los identificadores compatibles y falla cerrado
si falta el contrato KPI del mes. No invoca la generación oficial, no mueve su
puntero y no convierte esta fuente en origen de Campañas, Reservas/Ventas,
Llamadas, SEO, Comisiones o Stock.

Para los roles autorizados por el contrato vigente, `november_2026` puede leer
el puntero de la nueva sincronización operativa si está activo; de lo contrario
conserva la ruta mensual estricta descrita más abajo. El puntero activo manda y
una incoherencia falla cerrada, sin retroceder a otra revisión. La fuente
oficial publicada sigue teniendo prioridad sin selección explícita. Flag,
alcance por rol, `no-store, private` y restricción de auditoría/exportación
permanecen.

Una revisión operativa antigua, aunque conserve su checkpoint, no puede
sustituir un run activo con cutoff posterior; si comparten cutoff, manda el ID
mayor. El lector conserva la última proyección activada cuando un run posterior
falla o cuando se rechaza una reanudación superada. Esto no modifica el
denominador ni las fórmulas del dashboard.

El badge identifica el período como provisional y puede mostrar el corte
observado, separado de la fecha de preparación del run visible. No certifica
valores históricos ni sustituye el informe oficial. El resumen AJAX conserva
los límites y la disponibilidad del dataset; la fecha de preparación no es una
fotografía `as-of`.

El universo de KPI disponibles es la proyección de Intereses **admitidos y no
borrados** del run operativo activo. `observed` incluye también IDs
individuales en cuarentena; `admitted` incluye observaciones válidas, incluso
soft deletes; `eligible_active_matching` es el denominador de los agregados
visibles. Cambios entre lecturas son incidencias trazadas, no exclusiones
automáticas: se proyecta la última observación válida. La fuente, medio, canal,
tipo, estado, delegación de procedencia, grupo y zona siguen las mismas reglas
de normalización que la proyección provisional existente. Los filtros se
combinan sobre filas de esa única versión, sin inferir cruces de distribuciones
marginales. El nombre del propietario está cifrado en almacenamiento y la
delegación comercial solo procede del intervalo observado disponible; no es
asignación histórica acreditada.

El corte de `CreatedDate` fija pertenencia, no los valores al cierre: la
extracción y la segunda lectura consultan estado actual. El comando local
`salesforce:sync-interests-operational audit-quality --month=2026-11` puede
agrupar la versión activa por procedencia original sin consultar Salesforce.
El snapshot versionado separa vacíos, `General`, otros valores no reconocidos
y reconocidos por `LeadDelegationNormalizer`; no conserva los valores originales
en el diagnóstico. Las categorías «reconocible sin alias» y «relación
insuficiente» siguen sin evidencia y se muestran como desconocidas, nunca
se infieren de la delegación comercial. La prueba con 9.678 registros y 4.431
sin clasificación es sintética: sus subcategorías no acreditan la distribución
real de producción. La diferencia entre 9.678 observados y 9.671 activos se
contrasta en el run: no se atribuye automáticamente a soft deletes sin leer
su contador de cobertura.

Una ejecución Task/Event operativa **separada y explícita** puede fijar el run
de Intereses activo y consultar por bloques de hasta 250 `WhatId`, con páginas
de 500, para extraer y verificar actividades observables, incluidos soft
deletes. Conserva checkpoints por bloque, tipo e `Id` y solo activa sus
agregados tras revisar todos los bloques; las identidades nuevas en la segunda
lectura, ausentes o con `WhatId` cambiado entre bloques de extracción o
verificación quedan en cuarentena individual.
`activities` cuenta Task/Event no borrados, presentes en la segunda lectura y
admitidos, con relación directa comprobada; `interests_with_activity` cuenta
Intereses del universo filtrado con al menos uno. Las fechas Task
(`ActivityDate`, día Madrid) y Event (`StartDateTime`) no filtran actividades
por mes: el vínculo es con la cohorte de Intereses de noviembre, aunque la
actividad sea de otra fecha.
El resumen y las tablas usan la misma versión de Intereses y la misma versión
de actividad; el HTTP no hace SOQL ni recorre el journal. Si no hay versión
de actividad compatible, ambos KPI son nulos, no cero. Si la cobertura es
parcial, ambos recuentos son mínimos observados del subconjunto admitido;
`activity_coverage` indica verificados, cuarentena y completitud. Una versión
parcial no sustituye un run de actividad completo aún compatible. La actividad
no acredita por sí misma quién gestionó el Interest, llamada efectivamente
atendida ni primer contacto. Los KPI de gestión sólo pueden mostrarse tras la
proyección administrativa compatible descrita a continuación. Tampoco habilita
comparativas o KPI de otros informes.

Los valores desconocidos se presentan como «Sin clasificar» o no disponibles
según el indicador. Un cero concluyente de actividad solo es demostrable con
cobertura observable completa de la misma versión de Intereses; el cero de una
versión parcial significa únicamente que el subconjunto admitido no la tiene.
El diagnóstico individual queda fuera de HTTP; el resumen solo muestra
contadores y categorías agregados sin IDs ni valores sensibles. Esta fuente
no modifica F2/F2M/F5 estrictas ni `verification.verified`.

### KPI operativos de meses habilitados, sin certificación histórica

`reports:project-operational-interest-kpis <YYYY-MM> --confirm` prepara fuera
de HTTP una clasificación local para **un run activo de Interests y su run de
Task/Event compatible**. El identificador debe ser un mes canónico habilitado
(`YYYY-MM`, desde `2026-10`); exige ambas fuentes `completed`, conserva sus
filas y fija la fecha de referencia:
fin funcional del mes menos un segundo si el mes ya terminó, o terminación del
run de actividad si sigue abierto. La misma regla de
`SalesforceInterestDashboardDatasetService::decorateLead()` clasifica
`gestionados`: `Convertido` o `Descartado`, o `Potencial` con última actividad
funcional entre la referencia menos tres días y la referencia inclusive.
`potenciales_sin_trabajar` exige `Potencial`, propietario no técnico y ausencia
de actividad reciente; una Task sin fecha funcional no demuestra recencia.
`leads_unassigned` sigue siendo `Potencial` con propietario técnico según
`InterestTechnicalOwnerClassifier`. La delegación de **procedencia** mantiene
`LeadDelegationNormalizer` y nunca se infiere del comercial.

Con cobertura Task/Event parcial, un potencial con actividad reciente
verificada puede clasificarse como gestionado. Cuando **todas** las
cuarentenas son `new_during_verify` y conservan `WhatId` comprobable, solo
esos Intereses afectados mantienen indeterminada la ausencia de actividad;
los demás pueden aplicar la regla sobre su cobertura individual. Si existe
otro motivo de cuarentena, el ámbito afectado no puede acotarse con seguridad
y todos los potenciales sin actividad reciente verificada quedan
indeterminados. Para cada fila incierta, `managed` y, salvo propietario
técnico, `potential_unworked` son nulos. Si cualquier fila filtrada es
indeterminada, el
agregado y su porcentaje son `null` («No disponible»), no cero. Convertidos y
descartados conservan clasificación de gestión por estado, incluso con
actividad parcial. El denominador, los filtros combinados y el redondeo a dos
decimales son los mismos de las demás tarjetas; las tablas de fuente,
procedencia y comercial usan la misma proyección versionada.

La elegibilidad comercial usa el registro **local observado** de
`salesforce_users`: usuario activo con perfil `Compra/Venta` o
`Comerciales Partner Community`. `without_eligible_commercial` cuenta owner
sin usuario elegible; `without_commercial_delegation` cuenta usuario elegible
sin delegación clasificada, incluida la delegación general que la regla
oficial rechaza. El momento de consulta local de usuarios se conserva en la
proyección; **no acredita** elegibilidad ni asignación histórica en Salesforce
al cutoff. Los nombres de propietario permanecen cifrados; la proyección KPI
guarda solo claves HMAC y booleanos/indeterminados, sin payload ni IDs HTTP.

Octubre usa el mismo contrato **solo si** existe un run operativo real activo;
hasta entonces conserva su proyección histórica administrativa anterior y no
hereda esos KPI nuevos. Noviembre conserva su puntero y sus datos actuales
hasta una proyección compatible. El selector y el badge indican el mes y la
fuente; el flag por mes, el alcance por rol descrito arriba, `no-store, private`
y rechazo por versión incoherente siguen vigentes. No hay nueva auditoría o
exportación provisional, comparativa entre meses ni publicación de generación
oficial.

## Nota técnica — materialización mensual F2 provisional

La materialización F2 mensual aislada preserva, para una futura consulta
autorizada, campos normalizados de identidad, persona/Lead/Account, fecha
funcional, owner, estado/tipo, procedencia y UTM. No es un lector de este
informe ni modifica ROT-1, filtros, KPI, AJAX, CSV o el contrato de 503: el
dashboard continúa leyendo solo la generación F2/F5 publicada. Sus hashes,
ausencias, soft deletes y discrepancias son evidencia operativa; octubre no se
certifica ni publica por materializar sus campos.

> La ruta `/informes/leads`, el permiso `leads` y varias claves técnicas
> `leads_*` se conservan por compatibilidad. Desde ROT-1 el hecho funcional del
> informe es Salesforce `Interes__c`, no `Lead`.

Actualizado: 2026-10-28 (PR #92, implementación en revisión).

## Fuentes y persistencia vigentes

El informe usa exclusivamente estas fuentes locales:

- `salesforce_interest_versions` y `salesforce_interest_members`: versiones de `Interes__c` fijadas por la generación publicada (FOUNDATION-2);
- `salesforce_interest_activity_runs` y `salesforce_interest_activities`:
  evidencia FOUNDATION-5 de Task/Event relacionados directamente mediante
  `WhatId → Interes__c`;
- `salesforce_users`: elegibilidad y dimensión comercial del owner. Su
  `created_date` materializa `User.CreatedDate` para trazabilidad futura; no
  participa actualmente en la elegibilidad, filtros, universos, KPI, cálculos
  ni presentación del informe;
- `report_sync_runs`: estado, run y cutoff F2 auditables.

### Nota técnica PR #111 — inventario mensual provisional

La reconstrucción mensual de Interests mantiene inventarios actuales aislados
por período funcional. `SalesforceInterestSyncService::functionalPeriodSoql()`
admite opcionalmente incluir soft deletes para ese flujo; su valor por defecto
conserva la consulta anterior. No modifica la generación publicada ni habilita
este informe o sus KPI: F5 no está certificado y los hard deletes históricos no
están acreditados.

Las revisiones mensuales nuevas limitan adicionalmente `CreatedDate` por un
cutoff UTC, pero conservan el contenido actual sin filtrar `SystemModstamp`.
No son fotografía `as-of`, no modifican la generación publicada ni el lector
administrativo fijo de octubre, y no cambian filtros, universos o KPI oficiales
de Intereses.
La instrumentación diagnóstica mensual clasifica los fallos por etapa sin
exponer mensajes, SQL ni payloads; conserva checkpoint y reanudación, sin
habilitar ningún lector oficial.
El refresco opcional del mes abierto sólo orquesta esa F2/F2M/F5 aislada tras
autorización explícita de lectura; permanece deshabilitado por defecto y no
modifica ROT-1, sus filtros, KPI, AJAX, CSV ni la generación publicada.

La etapa administrativa `salesforce:stage-interest-months` guarda referencias
por lote a F2M y F5 mensuales ya verificadas, con procedencia, checkpoint y
manifiesto. Rechaza identidades repetidas entre meses y contenido alterado;
no crea una generación F2/F5 global, no certifica cobertura histórica o hard
deletes y no modifica el puntero publicado. Este informe y sus filtros, KPI,
AJAX y CSV conservan exactamente las fuentes anteriores.

### Nota técnica — F5 mensual aislada (2026-11-07)

La F5 mensual relaciona `Task` y `Event` exclusivamente cuando `WhatId` existe
en la F2 mensual de origen. Sus filas, checkpoints y manifiesto son evidencia
administrativa aislada: no alimentan este dashboard ni sus KPI. F5 `completed`
no verifica ni certifica F2; una F2 provisional sigue sin ser publicable.
La estrategia selectiva posterior recorre bloques de `WhatId` de esa F2 con
checkpoints separados de Interest y Activity; su reconciliación es de solo
lectura y tampoco puede convertir la evidencia en fuente oficial.

El render HTTP no consulta Salesforce. No recupera atributos desde Lead,
Account o Contact y no utiliza PII como fallback.

El refresco mensual de Users puede incluir en un batch adicional los Salesforce
User IDs configurados en el roster de Contact Center. Ese roster no altera los
perfiles ni la elegibilidad de Interests y no tiene FK física a
`salesforce_users`, pues admite preparación previa al primer sync. Sus rangos de
vigencia y nombres visibles son metadatos del roster de Comisiones; no se usan
en filtros, universos, KPI, cálculos ni presentación de Interests.

### Nota técnica — dimensión compartida de Users y Comisiones

`salesforce_users` sigue siendo una dimensión compartida. Además de los usuarios
observados por perfiles comerciales, tasadores, snapshots activos y roster de
Contact Center, `SalesforceMonthlyUsersSyncService` puede incorporar en lotes
los IDs del roster histórico de Delegaciones y del histórico de responsables
de Comisiones. Esta ampliación mantiene completa la réplica local de Users para
los procesos que la necesitan y conserva el procesamiento por lotes; no crea
una fuente adicional para Interests. Un usuario que solo figure en un roster,
que tenga actividad histórica o que esté inactivo se refresca por su ID sin
convertirse por ello en comercial elegible para este informe.

La misma precarga puede incluir `owner_id` y `shared_delivery_id` de las
oportunidades locales para resolver el equipo económico de Store Manager. Esos
IDs se refrescan en el mismo lote y no alteran la fuente, el universo, la
identidad, los filtros ni los KPI de Interests; el render de este informe no
consulta Salesforce por usuario.

Los campos de fecha laboral y estado de evidencia (`employment_date`, su API
name/procedencia y `employment_date_evidence_status`) se usan exclusivamente
para la antigüedad del equipo en Comisiones. El resolver solo considera utilizable
un campo Salesforce de tipo fecha válido, accesible y coincidente con la
configuración explícita; un candidato descubierto no equivale a aprobación
empresarial. Si el campo no está configurado, no está aprobado, falta el valor
o la fecha queda pendiente, la evidencia no habilita ningún cálculo de
Interests. `salesforce_users.created_date` mantiene el significado de
`User.CreatedDate` y nunca se transforma en fecha laboral.

La ampliación de IDs y la evidencia laboral no modifican la elegibilidad de
comerciales, el universo, fuentes oficiales, filtros, agrupaciones, KPI,
permisos, API ni exportaciones de Intereses. El render sigue leyendo la réplica
local y no realiza consultas individuales a Salesforce.

## Disponibilidad del dashboard

La fuente es la generación publicada mediante puntero transaccional, con F2/F5
completos y alineados. Una candidata en curso, fallida o con conflictos no cambia
las filas publicadas ni el watermark. Summary devuelve `generation_id`; AJAX y
CSV lo fijan para evitar mezclas. La fecha visible es el corte certificado y se
marca desactualizado después de 7.200 segundos por defecto. Un token inválido,
una generación inexistente o ausencia de publicación produce HTTP 503,
`interest_dataset_unavailable` y `Cache-Control: no-store`, sin KPIs parciales.
Recargar permite iniciar una carga coherente; una generación antigua publicada
sigue siendo consultable mientras se conserve.

F2 persiste versiones y pertenencias candidatas por bloques, aísla colisiones
individuales con evidencia cifrada y procesa las filas válidas. Cualquier
conflicto bloquea certificación. F5 debe pertenecer al candidato exacto; solo la
publicación conjunta avanza el watermark. La tabla viva heredada no es una base
certificada. Pruebas: `InterestGenerationTest`,
`SalesforceInterestDashboardDatasetTest` y `leads-unavailable.test.mjs`.
Véase [arquitectura, recuperación y límites](salesforce-interest-generations.md).

La falta de una generación certificada mantiene indisponible el informe de
Interests. Campañas puede mostrar datos nativos de plataforma bajo condiciones
de cobertura propias; esa respuesta parcial no certifica Interests ni habilita
atribución o resultados comerciales. Véase [Campañas](informe-campanas.md#disponibilidad-con-interests-no-certificado).

Existe además una [vista provisional administrativa](salesforce-interest-generations.md#vista-provisional-administrativa),
desactivada por defecto y separada del informe oficial. Muestra recuentos de
la semilla no certificada para septiembre y octubre de 2026; el total incluye
eliminados, que se muestran también por separado. No representa el KPI activo
ni habilita los endpoints, comparativas o exportaciones oficiales.
Un mes sin filas devuelve cero en ambas columnas; los límites mensuales se
interpretan en `Europe/Madrid`.

La opción de período `october_2026` en `/informes/leads` entrega una vista
administrativa provisional distinta del dashboard oficial. Sólo puede resumir
la F2, F2M y F5 mensuales fijadas para octubre de 2026 después de validar su
misma procedencia, estado terminado y manifiestos. Con flag apagado devuelve
404; sin un rol del alcance vigente, 403; y con evidencia incompleta, 503. La
respuesta es `no-store, private`. HTML y endpoints JSON leen la misma
proyección; no cargan el dataset oficial ni habilitan auditorías o
exportaciones provisionales. F2/F2M/F5 son IDs
internos fijos sin parámetros ni configuración que pueda redirigir la fuente.
La pantalla sólo está disponible tras `reports:validate-october-2026-provisional
--confirm`: HTTP lee el snapshot local de la misma revisión de journals y falla
503 si está pendiente, obsoleto o cambia durante la lectura. Este comando no
consulta Salesforce ni habilita el dataset, AJAX, CSV, auditoría o KPI oficial.
El control fail-closed distingue la evidencia fuente de F2M
(`Id|content_hash|is_deleted`) de la de F5 (`Id:is_deleted`); una huella de un
journal no puede validar al otro ni alterar el informe oficial.

### Histórico — noviembre de 2026: lector mensual provisional validado

El contrato de este apartado corresponde al circuito **F2/F2M/F5 estricto**
preexistente. Se utiliza para la vista mensual solo cuando aún no hay puntero
operativo activo; la nueva fuente operativa se describe al principio del
documento y no marca F2/F2M/F5 como verificadas.

`/informes/leads?period=november_2026` es una vista administrativa aislada, no
una extensión del lector publicado. Exige el flag
`SALESFORCE_NOVEMBER_2026_PROVISIONAL_ENABLED` (apagado por defecto) y el
alcance de rol vigente: con el flag apagado responde 404, sin ese alcance 403
y sin una proyección vigente 503; la respuesta es `no-store, private`. Usa la revisión
`completed` más reciente que ya tenga proyección validada para noviembre de
2026 en `Europe/Madrid`, siempre con F2, F2M y F5 terminadas y verificadas para
la misma recuperación. Una F2 nueva todavía en preparación o completada sin
proyección no desplaza la anterior validada; la interfaz conserva el corte real
de esta última. Si esa evidencia anterior se invalida, falla 503 sin retroceder
a otra revisión. La validación local explícita
`reports:validate-monthly-interest-provisional --recovery-id=<id> --confirm`
comprueba los manifiestos F2M (`Id|content_hash|is_deleted`) y F5
(`Id:is_deleted`), y persiste una proyección con alcance
`monthly_recovery_<id>` y revisión; no consulta Salesforce ni convierte la
evidencia en generación publicada.

El comando operativo `salesforce:sync-interest-monthly-current`, cuando se
autorice expresamente, completa y verifica F2, F2M y F5 antes de construir la
nueva proyección administrativa. La activación de la revisión visible ocurre al
publicar su validación con clave y revisión de integridad; un fallo intermedio
deja visible la anterior sólo si conserva sus propios controles vigentes. Una
revisión completada y con cutoff aún actual se omite únicamente si su
proyección sigue válida; si falta o está revocada, se revalida antes de informar
finalización. No se construye la proyección durante HTTP.

Una F2 mensual `completed` con `verification.verified=false` no alimenta F2M,
F5 ni esta vista. El refresco conserva esa revisión como evidencia de
discrepancia y, sólo con un cutoff seguro estrictamente posterior, prepara una
nueva revisión aislada; ésta se muestra únicamente después de verificar F2,
F2M y F5 y validar la proyección. El hash mensual excluye tiempos técnicos,
pero el cutoff de creación no impide cambios concurrentes de campos
funcionales. La discrepancia no acredita por sí misma cuál fue su causa y no
modifica KPIs, lectores ni generación oficial.

En una revisión F2 aún no completada, una primera verificación sin diferencias
de pertenencia y con hasta 100 hashes divergentes permite una sola relectura
selectiva por ID, seguida obligatoriamente de otra verificación completa. La
presencia (`verified_at`) no equivale a coincidencia (`hash_matched_at`); la
identidad divergente permanece solo en filas del journal restringido, sin
aparecer en estado ni logs. Si vuelve a diferir, F2 termina no verificada y
F2M/F5 siguen bloqueadas. El cutoff limita pertenencia por `CreatedDate`, no
fija los valores de la extracción, reconciliación o verificación ni convierte
esta vista mensual en histórica certificada.

HTTP sólo lee la proyección y comprueba alcance, clave y revisión antes y
después de responder; nunca escanea F2/F2M/F5 ni hace SOQL. Una mutación por
rutas Laravel autorizadas invalida transaccionalmente la revisión de esa
recuperación y una carrera, evidencia ausente o discrepante queda en 503. El
mantenimiento directo por SQL está fuera de esa garantía: requiere primero
`reports:invalidate-monthly-interest-provisional --recovery-id=<id> --confirm`
y después una nueva validación. La proyección no incluye IDs ni payloads.

El universo proyectado son sólo filas F2M activas y coincidentes con F2. Puede
agregar estado, tipo mediante `LeadRecordTypeNormalizer`, fuente, medio, canal
y procedencia materializada. La proyección `observed_owners_v1` reutiliza el
contrato de octubre: agrupa por HMAC del Salesforce User ID observado en F2M,
cifra el nombre en el diccionario separado y distingue propietario ausente o
técnico. Delegación y zona comerciales sólo se muestran si un único intervalo
observado cubre el fin funcional del mes; si no, quedan como asignación no
acreditada. Los filtros de propietario, delegación y zona comerciales operan
sobre las mismas filas elegibles y conservan sus totales. No se infiere la
delegación de procedencia desde el propietario ni se acredita su asignación
histórica. F5 valida evidencia de fuente pero no acredita una relación de
actividad histórica: gestión, actividad directa, comparativas, elegibilidad
comercial, auditoría, CSV y los KPI oficiales siguen no disponibles, no cero. La
generación publicada conserva precedencia; sin período explícito, la vista de
noviembre sólo puede ser alternativa administrativa con flag, rol y evidencia
vigente cuando no exista una generación oficial disponible.

La presentación administrativa llama al período «Noviembre de 2026» y muestra
«Actualizado hasta» sólo si la recuperación guarda un corte efectivo real,
convertido a hora de Madrid. No lo presenta como mes cerrado. Ante 503 indica
que los datos están pendientes de actualización. Son textos de comunicación:
no relajan el flag, el permiso, la
revisión, `no-store, private` ni el fallo cerrado, y no declaran certificación
ni cobertura completa.

Para octubre provisional, los filtros de tipo, delegación, grupo, zona, fuente,
medio, canal y estado se aplican conjuntamente sobre la proyección categórica
validada, no sobre F2/F2M/F5. La página y sus endpoints AJAX sólo leen la misma
clave de proyección y revisión; una revocación, clave no coincidente o revisión
cambiante devuelve 503. Los valores disponibles proceden del snapshot y no
desencadenan SOQL, escaneo de journals ni mezcla con la generación publicada.

### Clasificación de procedencia en la vista provisional de octubre (Fase A)

Durante esa misma validación administrativa, y nunca desde HTTP, se normaliza
`origin_delegation` de la única población apta: filas F2M activas cuyo contenido
sigue coincidiendo con F2. El total clasificado más el no clasificado debe
igualar el recuento de cobertura `eligible_active_matching`. Se reutiliza
`LeadDelegationNormalizer`: expone recuentos por delegación, grupo y zona, pero
no infiere procedencia desde owner, comercial, cuenta ni Lead relacionado.

`Sin clasificar` separa valor vacío de valor no reconocido. Para este último el
snapshot conserva sólo frecuencia y huella SHA-256 estable, sin el valor bruto;
la huella es trazabilidad operativa, no anonimización ni dato de procedencia
utilizable por los informes oficiales. La vista sigue sin mostrar IDs ni
payloads, y esta calidad de clasificación no habilita Summary, AJAX, CSV,
auditoría, comparativas ni KPI oficiales.

Como diagnóstico separado, una consulta SOQL de estado actual comunicada para
esta revisión observó 34.212 Interests: 21.238 con
`IN_Delegacion_Procedencia__c` vacío y 12.974 informado, de los cuales 1.394
contenían literalmente `General`. No es el journal de octubre ni sustituye el
universo F2M válido de 33.811; no es una fotografía histórica ni altera los
agregados publicados. En el snapshot F2M, `General` permanece no reconocido y
se contabiliza sólo como subcontador `raw_literal_general` de los informados no
reconocidos: no se añade alias ni se convierte en delegación, grupo o zona.

### Agregados funcionales de octubre (Fase B)

La misma validación administrativa agrega únicamente las filas F2M activas y
con contenido coincidente por estado, tipo, fuente, medio y canal. Cada una de
las cinco distribuciones debe sumar el universo `eligible_active_matching`; los
valores vacíos se presentan como `Sin clasificar`. El tipo se obtiene con
`LeadRecordTypeNormalizer`; estado, fuente, medio y canal se conservan como
etiqueta materializada, sin completar valores desde otras entidades. HTTP sólo
devuelve este snapshot ya validado y no recalcula los agregados al abrir la
pantalla.

Son agregados provisionales de campos F2M, no los KPI comerciales oficiales.
Por sí mismos no acreditan comercial elegible ni delegación comercial: la
instantánea histórica de `SalesforceUser` sigue ausente. Los KPI de actividad
directa siguen indisponibles porque no hay estado de relación F5 ni certificación
histórica. La proyección posterior de propietarios observados no elimina esos
límites; sólo aporta la lectura acotada descrita más abajo. Nada de esta fase
habilita Dirección, comparativas, Reservas/Ventas, Rendimiento, Campañas, el
informe de Llamadas, SEO, CSV ni auditorías oficiales.

### Fase 3: Llamadas y Formularios por canal materializado

En el mismo universo F2M activo y con contenido coincidente, ya restringido por
la combinación de filtros de octubre, el resumen y los desgloses por procedencia
y fuente cuentan `channel = 'Llamada'` y `channel = 'Formulario'`. Cada
porcentaje es `conteo / total filtrado * 100`, redondeado a dos decimales; si el
total filtrado es cero, el porcentaje es `0`, no una estimación.

Estos dos indicadores describen el canal materializado del Interest. No leen
`salesforce_calls`, no consultan `Task`/`CallObject`, no miden llamadas
atendidas ni gestión, y no utilizan ni certifican F5. Por tanto, no convierten
la actividad directa, gestionados, potenciales sin trabajar, comerciales,
delegaciones comerciales, owner/no asignados ni comparativas en disponibles.

La proyección conserva una fila por Interest F2M apto sólo con las categorías
filtrables y normalizadas (sin ID de Interest, `raw_payload` ni datos de
Salesforce sin agregar). Permite total, Convertidos, Descartados, Potenciales,
porcentajes de conversión/descarte y Sin clasificar dentro del resultado
filtrado. Permanecen como `No disponible` comercial elegible, delegación
comercial, owner/no asignados, potenciales sin trabajar, gestionados, detalle de
actividad y comparativas: exigirían una instantánea histórica de usuarios o
evidencia F5/relación certificada que esta fuente no conserva. Llamadas y
Formularios son la excepción limitada al canal materializado descrita arriba.

En la interfaz de octubre esos límites se expresan como «Sin datos suficientes»
para evitar exponer etapas o siglas internas. La comparativa no se presenta como
una tabla vacía ni como cero: queda oculta mientras falte un período comparable.
El cambio de redacción no aporta la evidencia que falta ni modifica los nulos
internos de esos indicadores.

La generación publicada mantiene precedencia: sin período explícito sólo se
usa octubre provisional para administrador, flag activo y proyección vigente
cuando no existe generación oficial disponible. La selección explícita
`period=october_2026` sigue siendo administrativa y no publica ni redirige los
lectores de Reservas/Ventas, Rendimiento, Campañas, Llamadas, SEO, Comisiones o
Stock.

La presentación separa las tarjetas oficiales de las provisionales: estas
últimas identifican su período validado y mantienen como `No disponible` las
métricas sin evidencia histórica, sin reutilizar las descripciones de KPI
oficiales. Al abandonar octubre provisional mediante otro período o al
restablecer filtros, el navegador hace una carga completa del dashboard oficial
con ese período; no conserva filtros, estado ni respuesta AJAX provisional.

La etiqueta «datos reconstruidos» pertenece a la presentación histórica y ya no
es el texto vigente. La UI actual identifica explícitamente el estado
provisional y el corte disponible. Esta página sólo describe agregados de Interests; no debe afirmar que Reservas/Ventas, Campañas,
Llamadas u otros informes estén disponibles o no desde esta fuente: cada informe
conserva sus fuentes, controles y reglas propios.

### Propietarios observados y distribución comercial de octubre

La validación administrativa puede añadir a la misma proyección una agrupación
de **propietario observado en F2M**, nunca una asignación comercial histórica
certificada. Cada fila F2M activa y coincidente conserva una clave estable
`owner_key`, calculada como HMAC del identificador de owner, y la etiqueta se
guarda cifrada en una tabla separada de propietarios de la proyección. Así se
pueden distinguir propietarios con el mismo nombre y filtrar o agrupar la vista
sin exponer el identificador Salesforce ni conservarlo en la proyección HTTP.
El nombre se descifra sólo para la respuesta autorizada y queda limitado por el
alcance `owner_key` cuando el actor es Comercial; no se incluye en esta
documentación ni se considera prueba de pertenencia histórica.

La delegación y la zona comercial se toman exclusivamente de
`commercial_delegation_snapshots` cuando un único intervalo observado cubre el
corte final del período (`2026-10-31T23:00:00Z`): debe haber empezado antes del
corte y permanecer abierto o alcanzar dicho instante. Una ausencia, solape o
ambigüedad se presenta como «Asignación no acreditada»; owner vacío y owner
técnico se distinguen como tales. Estas categorías permiten los filtros de
propietario observado y delegación comercial observada, y los desgloses por
propietario, delegación y zona sobre las mismas filas F2M, pero no reconstruyen
el organigrama, la elegibilidad ni una asignación al cierre.

`Intereses sin asignar` queda disponible únicamente como conteo técnico de
filas `Potencial` cuyo owner satisface la clasificación técnica ya usada por el
dashboard. No cuenta owner vacío, no mide carga de trabajo y no equivale a
«potenciales sin trabajar». Continúan en `No disponible` comercial elegible,
sin comercial elegible, sin delegación comercial, potenciales sin trabajar,
gestionados y actividad: requerirían la evidencia histórica o F5 que este
snapshot no conserva.

Una mutación capturada por las rutas Laravel autorizadas en
`commercial_delegation_snapshots` revoca la revisión de octubre en la misma
transacción sólo si altera el intervalo que cubre ese corte final. La pantalla
falla cerrada hasta repetir la validación administrativa; si la transacción
revierte, la evidencia anterior sigue vigente. Un cambio observado después del
corte, que no altera ese intervalo, no revoca la proyección de octubre. Las
escrituras SQL directas permanecen fuera de esta garantía y requieren revocación
operativa y nueva validación. La revocación no publica la proyección ni modifica
los lectores oficiales.

La recuperación inicial excepcional puede certificar una candidata mediante
reconciliación del estado actual y F5 nuevo, antes de una publicación separada.
Sus lecturas no prueban una fotografía histórica al watermark; los límites y
las comprobaciones operativas figuran en el documento de generaciones.

La recuperación reanudable conserva candidata, checkpoints y evidencia F2/F5
aislados hasta completar su certificación y la publicación explícita posterior.
Aunque el journal indique F5 asociado o candidata certificada, no se convierte
en fuente del dashboard, métricas, comparativas, AJAX ni CSV mientras el
puntero de publicación no la seleccione. No cambian KPI, filtros, fecha
funcional, redondeo ni comportamiento de indisponibilidad de Interests.

Ajuste de disponibilidad posterior del núcleo: si falta el run F2 o F5 que una
generación publicada referencia, `InterestGenerationReader::f2()/f5()` devuelve
el error controlado `InterestDatasetUnavailable` (503), sin una excepción de
modelo inexistente ni lectura alternativa de la tabla legacy. Es una condición
de evidencia incompleta que requiere revisión, no una certificación automática.

## Período funcional

- La fecha del hecho es `salesforce_interest_versions.functional_created_at`.
- La persistencia es UTC.
- Los períodos visibles y calendarios de negocio se interpretan en
  `Europe/Madrid`; sus límites se convierten explícitamente a UTC antes de
  consultar la columna persistida.
- Los cutoffs se publican con instante y offset inequívocos.

## Estado y lifecycle

Los estados funcionales proceden de `salesforce_interest_versions.status`: Convertido,
Descartado y Potencial mantienen la semántica vigente de KPI. Un estado no
reconocido permanece auditable y no se fuerza a otro estado.

`salesforce_interest_versions.is_deleted = true` excluye el Interest del KPI activo. El
registro sigue disponible en conciliación con `salesforce_deleted_at` y
`deletion_detection_source`; nunca se presenta como incluido en el dataset
activo.

## Tipo

El tipo procede exclusivamente de `salesforce_interest_versions.type`.
`LeadRecordTypeNormalizer` mantiene la normalización compatible para filtros y
KPIs (`tasacion`, `venta`, `venta_con_cambio`), pero ROT-1 no recupera
RecordType ni otro atributo desde Lead.

## Fuente, medio y canal

Los campos vigentes son:

- Fuente: `source`;
- fuente original: `original_source`;
- medio: `medium`;
- canal: `channel`.

`portal` continúa únicamente como alias técnico compatible. El informe ROT-1
no aplica heurísticas basadas en `Portal_Text__c`, `Fuente_Nuevo__c`,
`LEA_SEL_Fuente_Origen__c` o campos Lead equivalentes.

## Comercial y procedencia

- El comercial candidato es el owner del Interest.
- Su elegibilidad se determina con `salesforce_users`: usuario activo y perfil
  `Compra/Venta` o `Comerciales Partner Community`.
- La delegación y zona comercial proceden de la dimensión del owner elegible.
- La procedencia del Interest es `origin_delegation` y se normaliza con
  `LeadDelegationNormalizer` por compatibilidad técnica.

La tabla compartida de aliases reconoce `HR Motor Rivas-Vaciamadrid` como
`Rivas` y `HR Motor Villarreal` o `HR Motor Villareal` como
`Villarreal/Almassora`; la grafía histórica `Villareal` converge en la misma
identidad. Esta corrección afecta la dimensión de procedencia normalizada en los
lectores y proyecciones que reutilizan `LeadDelegationNormalizer`. No amplía el
universo de Interests, no habilita una fuente ni completa procedencia desde
owner/Lead, y no cambia fórmulas, estados, actividad, elegibilidad comercial o
reglas de publicación.

La normalización compartida reconoce también las identidades físicas
independientes `Málaga Ortega`, `Málaga Almacha` y `Málaga Santa Bárbara`,
incluidos sus valores `HR MOTOR MALAGA ORTEGA`, `HR MOTOR MALAGA ALMACHA` y
`HR MOTOR MALAGA SANTA BARBARA`. Estas correspondencias proporcionan una clave
canónica estable para los consumidores de Leads y Stock, junto con el grupo
`Grupo Málaga` y la zona `Zona Sur y Centro`; no fusionan delegaciones físicas,
económicas o de procedencia. El alias histórico `Malga` continúa resolviendo a
`Málaga` y no se reasigna automáticamente a ninguna de las tres identidades.
Los nombres visibles y las reglas de atribución siguen siendo responsabilidad
del consumidor correspondiente.

No se usa persona que trabajó el Lead, propietario al descarte ni fallback de
delegación Lead.

## Actividad directa FOUNDATION-5

Solo cuenta actividad:

- del snapshot F5 `completed` ligado al mismo ID y cutoff F2;
- con `relationship_status = resolved`;
- no eliminada;
- relacionada directamente por `WhatId → Interes__c`.

Para Task, `ActivityDate` determina el día funcional en `Europe/Madrid` y
`CreatedDate` solo desempata Tasks del mismo `ActivityDate`; nunca mueve una
Task a otro día. Una Task sin `ActivityDate` cuenta como evidencia existente,
pero no demuestra recencia mediante una fecha inventada. Para Event,
`StartDateTime` es el instante funcional. Los timestamps técnicos de sync no
sustituyen esas fechas.

Potencial sin trabajar significa potencial no asignado técnicamente y sin
actividad directa reciente en los tres días anteriores al corte. Gestionado es
convertido, descartado o potencial con actividad directa reciente.

## Exposición

ROT-1 no ofrece filtro funcional de Exposición porque Interest no dispone de
una dimensión canónica equivalente. No se infiere desde Fuente ni desde Lead.

## Auditoría y permisos

- JSON KPI: `/informes/leads/data/kpi-audit`;
- CSV KPI: `/informes/leads/export/kpi-audit.csv`;
- CSV conciliación: `/informes/leads/export/reconciliation-audit.csv`;
- inspección puntual: `/informes/leads/data/lead-audit?ids[]=...`, máximo 200
  IDs por compatibilidad de ruta.

La auditoría es Interest-centric y no expone nombre de cliente, teléfono,
móvil ni email. Conserva F2/F5, lifecycle, tipo, fuente, medio, canal,
procedencia, owner/comercial, actividad directa y motivos de inclusión o
exclusión. El scope autorizado se aplica antes de devolver filas. Los CSV se
emiten mediante cursor y chunks.

## Operación

El pipeline ROT-1 es:

```bash
php artisan salesforce:sync-interest-reporting
```

Antes del cutover requiere la inicialización explícita revisada del runbook y un F5 alineado
con el mismo run/cutoff. Después, el comando ejecuta el flujo incremental F2 →
F5 con lock y está programado cada hora. El dashboard operativo exige F2/F5
alineados; la métrica ejecutiva técnica `leads`, que solo cuenta Interests
activos, lee F2 de una generación ya certificada junto con F5, sin consultar detalle de actividades para ese conteo.

## Referencia histórica — anterior a las rotaciones y generaciones

Descripción histórica de ROT-1, no aplicable al estado actual de PR #92: Campañas y otros consumidores expresamente fuera de aquella fase continuaban usando
`SalesforceLeadDashboardDatasetService`, `salesforce_leads`,
`salesforce_activities` y `salesforce_lead_activity_summaries` bajo sus reglas
Lead históricas. Esa semántica no aplica al informe `/informes/leads`, a Monthly
Commercial ni a la métrica ejecutiva rotada. ROT-1 no modifica Campañas,
Llamadas ni Reservas/Ventas.

## Presentación durante indisponibilidad de datos certificados

Cuando el backend responde HTTP 503 con el código
`interest_dataset_unavailable`, el frontend de Intereses presenta
un estado accesible de indisponibilidad temporal.

- No muestra indicadores ni tablas procedentes de cargas anteriores.
- Distingue entre carga, indisponibilidad de datos certificados y errores genéricos.
- Permite reintentar manualmente sin polling automático.
- Respeta las solicitudes canceladas y el pinning de generación.
- Mantiene disponible la navegación general de la aplicación.
- No utiliza la tabla legacy ni generaciones pendientes de publicación.

El cambio es exclusivamente visual: no altera las fuentes, filtros,
fórmulas, universos ni trazabilidad de los KPIs.
El contenedor de conclusiones del Resumen se oculta cuando no hay elementos
que presentar y el badge conserva la etiqueta del período devuelto por el
endpoint; no se mantiene una etiqueta de octubre al cambiar a noviembre.
La exclusión se reevalúa también en lectura a partir del nombre disponible en el catálogo cifrado de propietarios, de modo que las proyecciones mensuales anteriores con `owner_is_technical` obsoleto no muestran a Desbloqueos HR ni a otros propietarios técnicos en tablas o selectores. Estos registros siguen incluidos en los totales globales.

Si la proyección mensual no permite identificar propietarios, el ámbito Comercial se responde como información no disponible; no se presenta cero como sustitución. El cero se conserva únicamente cuando el ámbito es identificable y el comercial autenticado no tiene registros.

Los selectores de delegación y zona observadas se construyen sobre el alias
seleccionado de la expresión efectiva antes de aplicar `DISTINCT` y ordenar.
Esta forma mantiene los filtros y la exclusión de propietarios técnicos y es
compatible con los modos SQL estrictos de producción.

### Revisión transversal de organización de comisiones — 2026-12-16

La nueva configuración mensual de Comisiones no utiliza el universo de Leads,
no altera la identificación de propietarios ni los filtros de Intereses y no
convierte ausencia de datos en cero. Sus confirmaciones de responsables y
objetivos se almacenan en los mecanismos ya existentes de Comisiones, sin
modificar fuentes, cierres, exportaciones o fórmulas de este informe.

### Aislamiento de la exportación ejecutiva de Delegaciones y preparación extraordinaria — 2026-12-18

La ruta añadida en `routes/web.php` solo sirve la exportación ejecutiva de
Comisiones → Delegaciones. No consume ni modifica el universo de Leads,
Intereses, sus filtros, cálculos, permisos, cierres o exportaciones.

Las rutas POST de preparación y aprobación extraordinarias pertenecen
exclusivamente a Comisiones → Delegaciones para noviembre de 2026. No añaden
acciones, fuentes, permisos, cierres ni datos al universo de Leads o Intereses.

#### Impacto transversal de la gestión de comisiones — 2026-12-21

`routes/web.php` añade únicamente la ruta protegida de ajustes bajo el prefijo
de Comisiones. Leads e Intereses no consumen esa ruta ni cambian su universo,
filtros, cálculos, permisos, cierres o exportaciones.
