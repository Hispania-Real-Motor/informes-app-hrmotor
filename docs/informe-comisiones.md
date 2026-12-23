# Informe de Comisiones

## PR #200 — alimentación controlada de VN/VO desde Salesforce

El sincronizador de Opportunities reutiliza la relación existente
`OPP_BUS_Vehiculo_de_interes__r` y selecciona
`OPP_BUS_Vehiculo_de_interes__r.Family` en la misma SOQL por lotes. El resolver
central aplica igualdad exacta tras `trim` y normalización de mayúsculas:
`Nuevo` se materializa como `financial_vehicle_segment=vn`, y `Ocasión` o
`Seminuevo` como `vo`. Family `null` o vacía solo se materializa como `vo` si
la relación Product2 fue recuperada; una relación ausente, incompleta, `Moto`,
`Renting`, `Depósito` o un valor desconocido queda pendiente. El Family original
se conserva en `raw_payload`. Nunca se clasifica por Venta/Cambio, matrícula,
nombre, precio o zona.

`Importe_financiado__c` se conserva en `importe_financiado` y genera
`financial_financing_status` (`financed` para positivo, `not_financed` para
cero explícito y pendiente para nulo/negativo/inválido). No se consulta
`Financiaci_n_pagada__c` para decidir la financiación. La atribución Denisse y
la sustitución VO de Cristina reutilizan el motor y las vigencias ya existentes;
no cambian fórmulas, tramos, permisos, cierres ni snapshots.

La conciliación local de un período autorizado se ejecuta, cuando sea aprobada,
con `salesforce:sync-opportunities --from=... --to=...` y se audita mediante
`ReportSyncRun`; es reejecutable por `salesforce_id` y no debe usarse para
reescribir cierres definitivos. El modo por periodo vuelve a leer las
Opportunities cuyo alta, reserva o firma cae en el rango y es el procedimiento
acotado para detectar cambios de Product2.Family aunque no cambie
`Opportunity.LastModifiedDate`; `--modified` no lo sustituye. El diagnóstico read-only
`reports:diagnose-financial-vehicle-classification --month=YYYY-MM --json`
reutiliza el mismo universo y atribución del dashboard y resume Family, razón
VN/VO/pendiente, financiación, importes, cartera, beneficiario e IDs sin
consultar Salesforce ni escribir datos.

`SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false` permanece activo.
No restaura la lógica anterior, no habilita heurísticas y no autoriza una
sincronización productiva; la activación requiere primero la conciliación real
del picklist VO y la evidencia económica.

## Hotfix de compatibilidad con snapshots históricos — 2026-12-23

Los snapshots históricos de **Rapidez de salida** pueden no contener la clave
`exit_operation_type` o conservarla con valor `null`. La vista trata ese campo
como opcional y presenta `—` cuando no existe evidencia explícita; no convierte
la ausencia en `Venta` ni `Cambio`. Los valores explícitos de ambas operaciones
se conservan sin reinterpretación. La fila vacía de la tabla mantiene nueve
columnas, igual que su cabecera.

La corrección es únicamente de lectura y presentación. El dashboard live sigue
produciendo `exit_operation_type` cuando Salesforce lo aporta, mientras los
snapshots candidatos, definitivos y extraordinarios continúan siendo la fuente
autorizada del período correspondiente. No se consulta Salesforce para
completar un snapshot legado, no se reconstruyen snapshots, no se modifican
importes o penalizaciones y el XLSX conserva la estructura histórica y sus
importes. Las regresiones comprueban HTTP 200 para noviembre congelado,
Venta/Cambio explícitos, clave ausente o nula, tabla vacía, XLSX real y
diciembre live.

No requiere migraciones, Composer, variables de entorno ni build de frontend:
solo cambia una plantilla Blade y sus pruebas. El despliegue debe publicar el
código de la rama como unidad, sin sincronización Salesforce, reapertura de
cierres, edición de snapshots ni regularizaciones productivas.

## PR #201 — integridad económica, cierres autorizados y regularizaciones

### Corrección final de cierre mixto y regularización por operación

En un cierre mixto de Delegaciones, las filas calculadas conservan el contrato
ordinario (`calculated`, identidad, objetivos, componentes e importe numérico)
y solo las filas con incidencia histórica local entran en
`historical_store_keys`. El mapa `accepted_totals` contiene una única entrada
por tienda física y suma ambos grupos exactamente una vez. La aprobación vuelve
a validar cada fila según su grupo; una incidencia económica, global o de
identidad no se transforma en histórica autorizable.

Para una regularización individual de rapidez, el importe original debe
coincidir con el detalle único de la operación en el snapshot definitivo de
Comerciales o con un ajuste previo que ya tenga esa reconciliación. Para el
caso de Jesús Herrera (compra 05/10/2026, salida 28/10/2026, 23 días), el
incentivo correcto es 20 EUR y, si no existe incentivo anterior ni ajuste o
pago equivalente, la diferencia válida es `20 - 0 = 20 EUR`. Los 50 EUR de
otras operaciones no se reutilizan para esa identidad. Un snapshot que solo
conserve agregados se rechaza y requiere evidencia externa autorizada; la
aplicación no inventa el importe ni ejecuta pagos.

La tarjeta unificada conserva una fila efectiva por ámbito y distingue lectura
de snapshot, preparación, aprobación y regularización. La autorización
histórica de Delegaciones es un contrato separado de la certificación
ordinaria: conserva los `NULL`, estados e incidencias técnicos originales,
registra por separado el importe operativo completo aceptado y exige identidad,
conciliación, objetivos y ausencia de incidencias económicas reales. No marca
indiscriminadamente las fuentes como verificadas ni convierte un importe
operativo en certificado. El snapshot queda congelado con huella, usuario,
motivo y referencia; Dirección aprueba la versión almacenada sin reconstruirla
desde datos live.

La exportación general de Dirección/Administración continúa con los ámbitos
certificables cuando Financieros está pendiente. Su hoja financiera muestra
inequívocamente `No disponible · pendiente de certificación` y `Sin importe
económico`; no presenta ceros inventados ni bloquea los demás ámbitos. Cuando
Financieros sí es exportable, la hoja histórica reutiliza el payload central de
snapshot/candidato y `Financieros VN VO` añade el desglose de Opportunity. La
clasificación VN/VO requiere un valor explícito de Salesforce; no se infiere
por tipo Venta/Cambio, matrícula o nombre.

### Visibilidad de penalizaciones comerciales

La pantalla de Comerciales y su exportación XLSX exponen el mismo desglose:
`Pen. descuentos` (importe nominal anterior al tramo), `Pen. garantías`, `Pen.
reseñas`, `Pen. financiación`, `Pen. cancelación fin.`, `Pen. posteriores` y
`Impacto pen. total`. `Pen. posteriores` es exactamente el campo
`total_penalties`; no incluye otra vez `discount_penalty_amount`.

El impacto informativo se concilia como `discount_penalty_amount *
delivery_bracket_percent / 100 + total_penalties`. Para el caso de noviembre
de 2026 de José Luis Mejías se muestran 201,75 EUR de descuento nominal,
46,83 EUR de garantías, 46,83 EUR de financiación, 93,66 EUR posteriores,
295,41 EUR de impacto acumulado al 100 % y 836,42 EUR de comisión final. Un
tramo inferior reduce el impacto del descuento, no el importe nominal ni la
comisión calculada. Si falta un valor necesario, la interfaz/XLSX muestra
`Pendiente`, sin presentar una ausencia como cero. No se recalculan snapshots ni
se consulta Salesforce; las columnas nuevas son visibles por defecto, con
selector y ordenación numérica conservados.

La rapidez de Tasadores identifica un Cambio por el vehículo entrante
(`appraised_vehicle_id`/`appraised_vehicle_plate`) cuando es compra y por el
vehículo saliente (`vehicle_interest_id`/`vehicle_plate`) cuando es salida.
Identidades ausentes o contradictorias no se sustituyen silenciosamente. La
deduplicación impide que una fila duplicada consuma dos veces la misma salida
física sin un nuevo ciclo acreditado.

Las regularizaciones `appraiser_speed` se registran como evidencia pendiente,
con beneficiario, oportunidades, vehículo, fechas, importe y clave de
idempotencia canónica verificados server-side. Un mes de aplicación congelado
no se desplaza automáticamente. Administración/Dirección autoriza y
Administración confirma la aplicación externa con referencia; la aplicación
no ejecuta pagos, no modifica snapshots y debe conciliarse manualmente con
nómina antes de evitar un doble pago. Los ajustes históricos sin idempotency
key o evidencia suficiente bloquean la creación de un duplicado y requieren
revisión expresa.

En diciembre, mientras
`SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false`, Financieros
permanece pendiente de certificación: el flag no restaura la lógica anterior,
no activa heurísticas y no autoriza sincronización Salesforce.

## Aislamiento del registro central de rutas — 2026-12-16

El registro compartido `routes/web.php` mantiene las rutas de cada informe
aisladas por su prefijo y middleware de acceso. La ampliación de esta entrega
solo añade endpoints de revisión de cierres bajo `/informes/campanas`; no
habilita acceso a Comisiones ni modifica sus permisos, fórmulas, cierres o
exportaciones.
## 2026-12-18 — readiness live y compatibilidad por ámbito de candidatos

La tarjeta **Gestión de comisiones** conserva los importes del snapshot
candidato o definitivo que está mostrando. Cuando Administración puede
preparar, el readiness utilizado para ofrecer «Preparar de nuevo» se obtiene
del dashboard live actual del único ámbito activo; no se sustituyen con él los
importes congelados ni se construyen los seis dashboards. Los cierres
definitivos no se recalculan para pintar la tarjeta.

La compatibilidad de fórmula de la proyección reutiliza el mismo contrato que
`assertCandidateEconomicIntegrity()`: se exige para Comerciales, Delegaciones
y Área Manager; Financieros, Call Center y Contact Center no reciben una
restricción de versión que su aprobación server-side no aplique. La existencia
del snapshot, los componentes, la integridad económica y los permisos siguen
siendo guardas independientes y fail-closed.

En Call Center, un rango contractual personalizado bloquea tanto la
preparación normal como la re-preparación de un candidato inválido. La vista
mantiene el mensaje para restablecer el mes natural y el POST conserva sus
validaciones.

## 2026-12-21 — exportación general y disponibilidad financiera parcial

La exportación general de `/informes/comisiones-comerciales/export/comisiones.xlsx`
para Dirección y Administración resuelve también Financieros mediante el
payload central usado por la pantalla y la auditoría. Prioriza el snapshot
definitivo y, en su ausencia, un candidato válido; no reconstruye en vivo un
periodo financiero definitivo. Cuando está listo, conserva la hoja histórica
`Financieros` y sus hojas de detalle existentes, incluido el desglose VN/VO.

Si Financieros no es certificable, el libro general sigue exportando los demás
ámbitos que sí cumplen sus propios contratos y añade una hoja `Financieros`
textual marcada como **Pendiente de certificación**. No proyecta importes
parciales, ceros económicos ni desglose financiero; tampoco muestra las
incidencias internas. La exportación dedicada de Financiero y del Auditor
asignado conserva su bloqueo fail-closed, y ningún perfil obtiene acceso
financiero nuevo.

En diciembre, mientras
`SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false`, este fallback no
reactiva la lógica financiera anterior ni clasifica VN/VO por heurísticas. Solo
los ámbitos con evidencia y certificación propia se incluyen con importes; la
certificación financiera queda pendiente hasta verificar el contrato Salesforce.

## 2026-12-18 — coherencia económica de Delegaciones y candidatos de cierre

La presentación ejecutiva de **Comisiones → Delegaciones** separa ahora la
categoría económica visible de la certificación. Cada fila pertenece a una sola
categoría visible: `calculated`, `definitive`, `operational_provisional`,
`partial_estimate` o `no_visible_amount`. El contador independiente
`pending_certification_count` suma las filas que aún no son certificables; por
eso puede ser mayor que `no_visible_amount_count` cuando existen importes
operativos provisionales o estimaciones parciales visibles.

La pantalla y la hoja XLSX ejecutiva reutilizan la misma presentación y
exponen, con etiquetas explícitas, el ajuste total de reseñas, los subtotales
calculado/operativo provisional/parcial, el subtotal aritmético parcial de
auditoría sobre **todas** las filas con `store_manager_partial_total` numérico,
la suma visible no certificable, el total operativo completo, el total
calculado certificable, el total definitivo, y los contadores de delegaciones
definitivas, sin importe visible y pendientes de certificación. Una fila que
solo tiene subtotal aritmético se muestra una vez como estimación parcial con
suelo cero; el valor negativo original sigue disponible para auditoría y no se
convierte en una comisión aprobable.

El total visible de una vista live es informativo y no equivale a aprobación ni
a certificación. Solo un snapshot efectivamente aprobado puede producir el
total definitivo. La tarjeta **Gestión de comisiones** lee el snapshot candidato
real asociado a `snapshot_version`, comprueba sus componentes requeridos, la
versión compatible con el mes y la integridad económica específica del ámbito.
Un candidato inexistente, incompatible o inválido se muestra como no aprobable
y no ofrece el botón Aprobar; la validación server-side de `approve()` se
mantiene como segunda guarda. El ámbito activo sigue siendo el único que puede
consultar readiness live para preparar de nuevo, sin construir los seis
dashboards para pintar la tarjeta.

Este ajuste es de presentación, trazabilidad y protección de la acción de
aprobación. No cambia fórmulas, universos, objetivos, fuentes, permisos,
snapshots aprobados ni cierres, y no requiere migraciones, dependencias nuevas
ni build de frontend.
## 2026-12-15 — Financieros: staging VN/VO y sustitución temporal de Cristina

La pestaña **Financieros** conserva su universo mensual y sus fórmulas
históricas, pero desde `2026-12-01` calcula por separado los segmentos VN y VO
cuando existen datos locales válidos. La cartera VN financiada y la cartera VO
original de Zona Cristina se atribuyen inicialmente a Denisse mediante
vigencias locales; la cartera original se conserva para auditoría y no se
reasignan otras pestañas de Comisiones.

El contrato canónico Salesforce/API de esos dos campos de clasificación sigue
pendiente. `financial_vehicle_segment` y `financial_financing_status` son
columnas de staging local: el sincronizador vigente no las selecciona ni las
persiste desde Salesforce y no se documenta ningún API name por conjetura. El
flag de verificación está cerrado por defecto, por lo que diciembre y meses
posteriores permanecen no listos para cierre/exportación hasta verificar la
fuente externa. La discrepancia y la cadena completa están en la [guía de
Financieros](informe-comisiones-financieras.md) y en la [matriz de
trazabilidad](matriz-trazabilidad-kpi.md).

La atribución temporal se resuelve por la fecha de firma de cada Opportunity
con intervalos semiabiertos; un candidato financiero de diciembre que no
contenga la evidencia VN/VO exigida se bloquea también en pantalla,
aprobación y XLSX. Los snapshots definitivos históricos se conservan sin
reinterpretarse. No se ha añadido una política de cancelaciones o
regularizaciones.

## 2026-12-15 — rol Contact Center de solo lectura

Se incorpora el rol reutilizable `contact_center_viewer`, etiquetado como
«Contact Center - Solo lectura». Su autorización es explícita e independiente
de la jerarquía: solo puede abrir Comisiones Comerciales y siempre recibe la
vista especializada de la pestaña Contact Center. La entrada `/informes` y la
navegación operativa lo llevan a ese informe; Intereses, Reservas/Ventas,
Llamadas, Campañas y Stock no se habilitan.

La vista especializada conserva el selector mensual, la tabla de agentes, el
bloque de Responsable Contact Center y la evidencia económica disponible. Para
meses con snapshot candidato o definitivo reutiliza el payload de Contact
Center del snapshot; si no existe, construye únicamente ese dashboard. No
construye Comerciales, Delegaciones, Call Center, Área Manager ni Financieros.
Si se recibe `tab`, el único valor admitido es `contact-center`; cualquier otro
valor responde `403`.

El rol no puede exportar XLSX/CSV, consultar estados de cierre, preparar,
aprobar, reabrir o ajustar cierres, acceder a auditorías, fórmulas,
penalizaciones, roster administrativo, permisos ni gestión de usuarios. Estos
controles se aplican en servidor, además de no mostrar enlaces administrativos
en la vista. El rol queda fuera de las opciones de rol mínimo configurable y
puede asignarse sin zona, delegación ni Salesforce User ID. No requiere
migración, no modifica usuarios productivos, fuentes Salesforce, snapshots,
fórmulas, KPI ni cierres.

## 2026-12-14 — identidad canónica de delegaciones y equivalencias económicas confirmadas

La identidad física de Store Manager se resuelve mediante el catálogo estable
de `CommercialCommissionFormulaConfigService` y se reutiliza en objetivos,
responsables, roster, adscripción actual, entregas, compras y conciliación. Las
identidades acreditadas son `rivas` (`a007R000010UF74QAG`), `malaga-ortega`
(`a00Qx00000L8Pv7IAN`), `malaga-almacha` (`a00Qx00000L8GpIIAR`) y
`malaga-santa-barbara` (`a00Qx00000O8EqQIAM`). La lectura histórica consulta
IDs y alias autorizados en lote, agrupa en memoria y no reescribe evidencias;
`Malga` sigue siendo ambiguo. La responsabilidad de una tienda no cambia por sí
sola la adscripción económica del responsable.

Para noviembre de 2026 quedan vigentes estas decisiones por Salesforce ID:

- `005Qx00000IwzFHIAZ` (Jimmy Alvarado) tiene atribución económica íntegra a
  Villarreal (`villarreal`, resuelta internamente a `villareal`) solo en
  noviembre. Sus operaciones físicas conservan su tienda real; las compartidas
  siguen fuera del contador físico no compartido, pero desde noviembre las
  compartidas propias también entran en el contador económico computable del
  propietario; sus bases financieras/garantías solo pertenecen al propietario.
- `005Qx00000L0XPhIAN` y `005Qx00000IjVTaIAN` son una única identidad económica
  acreditada de Ernesto Sánchez solo para noviembre. La cuenta activa es la
  representante; se consolidan operaciones, KPI e IDs de ambas cuentas y se
  deduplican por `Opportunity.Id`. El jefe de tienda queda exento sin inventar
  una fecha laboral ni crear una penalización para la cuenta secundaria.
- `005Qx00000CWerRIAT` y `005Qx00000Ia0K5IAJ` quedan excluidos del universo
  económico desde noviembre, manteniendo sus operaciones físicas e histórico.
  Las dos cuentas de Marian (`005Qx00000HnPLGIA3` y
  `005Qx00000IRQQfIAP`) quedan excluidas desde octubre, también sin borrar
  evidencia física.

Las equivalencias personales son explícitas, tienen motivo, referencia y
vigencia, y nunca se infieren por nombre, perfil o delegación. Los IDs de origen
se conservan en componentes, conciliación y diagnóstico. No se modifican
cierres definitivos ni se extienden automáticamente los efectos a otros meses.

El universo mensual de Comerciales conserva el filtro histórico de
`owner_is_active=true`. La única entrada adicional de una cuenta inactiva es
un `owner_id` incluido en una equivalencia económica explícita y vigente, cuya
identidad representante debe seguir siendo elegible. El universo histórico de
Store Manager mantiene su consulta propia de propietarios y no se modifica.
Las consultas por Salesforce ID resuelven la fila representativa usando la
identidad económica almacenada en el resultado; el ID solicitado se conserva
en la respuesta y los IDs contribuyentes permanecen auditables. Un snapshot
aprobado se consulta con sus propios metadatos de identidad y no se reinterpreta
por una equivalencia posterior.

El diagnóstico read-only conserva su salida por defecto y admite filtros
repetibles `--delegation`, `--manager`, `--identity` y `--team-member`, además
de `--pending-economic`, `--identity-conflicts` y `--global-incidents`. La
conciliación expone `operation_id` y `opportunity_id` por fila; las incidencias
globales se pueden emitir una sola vez. No se muestran datos de clientes.

## 2026-12-14 — excepciones económicas autorizadas por adscripción y elegibilidad

La configuración central `CommercialCommissionFormulaConfigService::commercialEconomicExceptionFor()` contiene dos decisiones identificadas por Salesforce ID y limitadas por periodo. No se resuelven por nombre, delegación viva ni coincidencia aproximada.

- `005Qx00000FZT3JIAX` (Juan Pablo Vasquez) conserva la observación histórica de noviembre en Málaga Almacha, sin modificarla ni marcarla como verificada. Para `2026-11`, sus operaciones económicas elegibles —entregas individuales y entregas compartidas de las que es propietario, financiación, garantías, incentivos y penalización ordinaria— se evalúan conjuntamente en Málaga Santa Bárbara. La entrega física continúa resolviéndose únicamente desde `delivery_store`; puede seguir contabilizada en Norte, Málaga Almacha u otra tienda sin moverla. La componente económica aparece en Santa Bárbara con `economic_attribution_exception`, `economic_attribution_pending=false` y la excepción identificada en el desglose, exportación y diagnóstico. No se crea una segunda componente en Almacha. Octubre permanece bajo las reglas normales y diciembre no hereda esta excepción.
- `005Qx00000CXrufIAD` (Antonio Luis Domínguez) queda excluido por función de negocio (`Formador`) desde `2026-11`. No aparece en el informe individual, en equipos económicos ni genera incentivos o penalización ordinaria. Sus Opportunities siguen en el universo físico y la conciliación las clasifica como `owner_not_eligible` con motivo de negocio, no como propietario técnico o identidad desconocida. Octubre conserva las reglas ordinarias y la exclusión se aplica a los meses posteriores sin alterar el usuario Salesforce ni su histórico.

La excepción de Juan no convierte una decisión comercial en evidencia histórica de roster: el equipo puede seguir siendo no certificable si falta la cobertura estricta del periodo. La de Antonio tampoco borra evidencia observada o verificada. Readiness y cierre consumen los estados y metadatos de la conciliación; no se crean objetivos, no se reasignan compras, no se cambia Sevilla ni se modifican snapshots definitivos. La cuenta física de Sevilla y sus miembros permanecen en el universo físico, aunque el universo económico pueda contener operaciones de propietarios con atribución separada.

## 2026-12-11 — separación físico/económica, penalización ordinaria y alta transitoria de Santa Bárbara

Esta adenda supersede las reglas económicas de entregas compartidas y de
penalización ordinaria del plan de jefes de tienda desde `2026-10-01`. También
fija la excepción administrativa de Málaga Santa Bárbara desde `2026-11`. No
modifica las otras cinco pestañas, las identidades físicas de las delegaciones
ni los snapshots aprobados.

### Universo físico y universo económico

La cadena física usa `EligibleDeliveryOpportunityQuery::forPeriod()` sobre la
réplica local de Opportunity: fecha de firma `cv_signed_date` dentro de
`[inicio del mes, inicio del siguiente)`, contrato firmado, etapa distinta de
`Cerrada Perdida` y tipo `Venta`/`Cambio` o nombre que contenga `Facilitea`.
No filtra por propietario activo, delegación, zona ni gestión de venta; la
tienda se resuelve exclusivamente desde `delivery_store` y los objetivos
autorizados del mes.

La cadena económica de Store Manager parte de `monthlyOpportunities()` con el
mismo periodo y contrato firmado, tipos `Venta`/`Cambio`/`Tasacion` y el filtro
de `gestion_de_venta` cuando está configurado. Para este cálculo se conserva
el universo de propietarios históricos aunque `owner_is_active` ya no esté
activo: ese indicador se reconcilia después y no hace desaparecer una
operación del diagnóstico. Las operaciones `Venta`/`Cambio` con `owner_id` se
agrupan por propietario, no por la tienda donde se hizo la entrega. La
identidad económica resuelta de un propietario puede recibir la financiación y
la garantía de una operación aunque su tienda física sea otra. Si la identidad
o la pertenencia económica no se pueden demostrar, la operación queda
pendiente y no se inventa una adscripción.

Una oportunidad compartida cuenta una sola vez para el volumen físico de la
tienda de entrega y nunca incrementa el contador individual ni el mínimo de
diez entregas. Para la financiación y las garantías, la operación se incluye
una sola vez en el conjunto económico del propietario identificado por
`OwnerId`; `financial_commission` (`Comisi_n_Financiera__c`) y `garantia_total`
(`Garant_a_Total__c`) se atribuyen al propietario al 100 %, incluso cuando la
tienda física es otra. El participante secundario recibe 0 EUR de esos
conceptos y no entra en el equipo económico de la tienda física por participar
en ella.

La atribución económica del propietario válido permanece en su equipo
económico aunque la entrega se materialice en otra tienda. La distribución
económica interdelegación ya no se deja pendiente para este caso conocido;
solo la pertenencia no verificable, una identidad ambigua o un traslado real
con intervalos verificados, consecutivos y no solapados conservan estado
`transfer_manual_review`, aunque todas las entregas físicas estén en una sola
tienda. Se conserva el contador mensual completo y el incentivo teórico
conocido, pero no se calculan dos subtotales independientes ni se presenta un
importe completo: Administración debe revisar la distribución. Los intervalos
solapados o contradictorios se clasifican como `double_attribution_risk`, no
como traslado válido. Las delegaciones nulas, desconocidas o ambiguas no se
clasifican como externas. La garantía Salesforce explícitamente nula conserva
el significado de cero válido; la financiación desconocida permanece
pendiente.

La deduplicación de ambas cadenas usa `salesforce_id` de Opportunity. El
diagnóstico por propietario compara los dos conjuntos sin escribir y conserva
solo identificadores técnicos de Opportunity y la evidencia de tienda; no
expone datos de cliente, vehículo ni contacto.

### Penalización ordinaria desde octubre

Desde `2026-10-01`, para una persona con más de tres meses naturales al cierre,
los tres estados de `penalty_kpi_status` son: entregas individuales (mínimo
10), financiación (mínimo zonal) y garantía (mínimo zonal). Si cualquiera de
los tres está cumplido, la penalización ordinaria es `0,00 EUR`. Solo cuando
los tres constan incumplidos y no existe una exención se aplica una única
penalización de `100,00 EUR`. Si no hay ningún KPI cumplido pero alguno es
`unknown`, la penalización permanece pendiente; un traslado temporal que pueda
alterar su distribución también la deja pendiente y nunca duplica dos cargos
para la misma persona y mes.

El jefe de tienda seleccionado/verificado, el tasador (`commission_appraiser`)
y una persona que aún no supera tres meses naturales quedan exentos (`0,00
EUR`). Una fecha futura mantiene la protección `pending_future`. La ausencia o
evidencia laboral no aprobada deja la penalización pendiente cuando no hay un
KPI cumplido; si existe un KPI individual cumplido, la penalización es
`0,00 EUR` aunque la antigüedad siga desconocida. Las contradicciones de
identidad y las fechas posteriores al cierre continúan protegidas.

### Alta transitoria de Málaga Santa Bárbara

Desde `2026-11`, una alta administrativa autorizada de
`malaga-santa-barbara` con objetivos `0/0` se persiste como
`source_type=admin_not_applicable` y `target_status=not_applicable`. Permite
representar la tienda y contar sus compras físicas resueltas, pero sus dos
incentivos de tienda son cero y no se interpreta como una meta ordinaria. La
fila expone `objective_status=not_applicable`,
`objective_status_label=Objetivo no aplicable` y
`objective_reached=false`; no se presenta como objetivo alcanzado. Los estados
`reached`, `not_reached`, `not_applicable` y `pending` se conservan en el
dashboard, el XLSX y el diagnóstico.
Ese objetivo transitorio no se hereda automáticamente a `2026-12`: diciembre
requiere una nueva confirmación/alta administrativa explícita. Sin ella, la
fila no se materializa y no se fabrica una fila cero.

### Reseñas y Badajoz

Los alias confirmados de reseñas son exclusivamente mapeos del endpoint:
Málaga Almacha → `HR Motor || Málaga Centro`, Málaga Ortega →
`HR Motor || Málaga` y Málaga Santa Bárbara → `HR Motor || Málaga Santa
Barbara`. Se mantienen los alias históricos Málaga y Málaga Centro sin fusionar
identidades físicas ni económicas. El mapeo no crea objetivos ni reasigna
compras; la única incorporación transitoria de Santa Bárbara es la alta
administrativa 0/0 descrita arriba.

Manresa usa la localización confirmada `HR Motor Manresa`. En noviembre de
2026 la respuesta válida acreditada devuelve 9 reseñas y valoración media
4,11; la fórmula existente produce el ajuste positivo de `+150 EUR`. Este
alias solo corrige la localización del endpoint: no crea una excepción
económica ni modifica objetivos, identidades, cierres o snapshots.

Desde `2026-11`, si Badajoz (`HR Motor || Badajoz`) devuelve un error remoto o
de transporte, se aplica la excepción centralizada de delegación cerrada:
ajuste económico `0,00 EUR`, etiqueta «No aplicable — delegación cerrada» y
sin penalización de `-150 EUR`. El estado técnico original, localización,
HTTP y motivo permanecen disponibles para auditoría. Una respuesta válida de
Badajoz sigue aplicando la fórmula normal; otras delegaciones con error siguen
bloqueando el componente. La excepción no elimina objetivos, históricos ni
identidades de Badajoz y no altera cierres aprobados.

### Parciales y cierre

`store_manager_partial_total` conserva el subtotal aritmético original,
incluidos valores negativos, para auditoría. La vista, el XLSX y el diagnóstico
exponen además `store_manager_partial_estimate_total`, limitado a cero como
presentación parcial y marcado como «no aprobable»; nunca sobrescribe
`total_commission`, `total_bruto` o `total_final`. Un cálculo live completo se
identifica como `calculated`; `definitive` se reserva al snapshot de Delegaciones
efectivamente aprobado.

El desglose principal del equipo presenta solo número efectivo de entregas,
entregas, financiación, garantías, penalización ordinaria, subtotal, fecha
laboral y antigüedad. Las entregas observadas, compartidas y compartidas
propias permanecen en los campos de diagnóstico/auditoría; el número visible
usa siempre `individual_deliveries`, no el contador observado provisional.
`diagnostics.store_manager_economic_reconciliation` y el JSON de
`commissions:diagnose-store-manager` conservan por operación los estados
`economic_team_attributed`, `owner_not_eligible`, `identity_unknown`,
`economic_membership_unknown`, `transfer_manual_review`,
`excluded_by_eligibility_rule` o `double_attribution_risk`, según corresponda.

## 2026-12-10 — resultado operativo, cierre de responsable y entregas compartidas

> Histórico: las reglas económicas de financiación y garantías de las entregas
> compartidas de este bloque quedan supersedidas por la adenda del 2026-12-11.

Este addendum es la regla vigente para **Comisiones → Delegaciones** del plan de
jefes de tienda desde `2026-10-01`. La revisión no modifica las otras cinco
pestañas reales del informe (`Comerciales`, `Call Center`, `Contact Center`,
`Área Manager` y `Financieros`), sus universos, sus fórmulas ni sus
exportaciones. El cambio del sincronizador mensual solo amplía la precarga
local de identidades que necesita esta pestaña.

### Corrección de bloqueos operativos restantes — 2026-12-10

Esta revisión mantiene las fórmulas, los objetivos, las reglas de financiación
y garantías, los cierres y los controles de aprobación. Corrige únicamente la
resolución operativa y la trazabilidad de sus pendientes:

| Causa observada | Corrección vigente |
| --- | --- |
| Usuario actual creado después del cierre | Desde noviembre de 2026, un `CreatedDate` aprobado posterior al último día del mes excluye al candidato de la adscripción operativa. La exclusión conserva `salesforce.User.CreatedDate`, fecha, periodo y motivo en `store_manager_created_date_exclusions`; no elimina roster ni historial. Si existe evidencia histórica anterior a la creación, se conserva una incidencia de revisión; si solo hay una operación individual sin esa evidencia, el propietario queda fuera del roster bajo `economic_attribution_contract`. En ambos casos no se calcula antigüedad ni se aplica penalización. |
| Evidencia histórica parcial compatible | Si las observaciones válidas del periodo pertenecen a la misma delegación que la adscripción actual, `resolveOperational()` usa una hipótesis provisional para los huecos no cubiertos. La procedencia es `current_salesforce_assignment_compatible_historical_gap`; no cambia `history_verified` ni el roster certificable. Transferencias, conflictos e identidades ambiguas no usan ese fallback. |
| Participante compartido externo o desconocido | La evidencia histórica del periodo prevalece sobre la adscripción actual. Solo una delegación válida distinta produce `external_participant`; no entra en `team_components` ni penaliza la tienda física. Una adscripción nula, desconocida o ambigua queda `membership_unknown`. Si solo aparece en compartidas, la incertidumbre se diagnostica sin convertirla automáticamente en una obligación económica; la certificación sigue bloqueada hasta resolverla. |
| Propietario individual fuera del equipo físico | Se separan tienda física, identidad, delegación económica y operación individual. Si `OwnerId` y la pertenencia económica del propietario están resueltos, la operación y sus importes permanecen en su equipo económico aunque la entrega sea en otra tienda. Si el contrato vigente no permite resolver esa identidad o pertenencia, se registra `economic_attribution_contract` como decisión pendiente, sin inventar adscripción, subtotal ni penalización. |
| Garantía o reseña pendiente | En Store Manager, un `NULL` explícitamente devuelto por Salesforce en `Garant_a_Total__c` es un cero económico válido: no crea incidencia ni bloquea incentivo, penalización, subtotal o total operativo. `field_not_retrieved` y `sync_mapping_error` siguen siendo incidencias; `salesforce_null`, `available_zero` y `available` quedan diferenciados. La excepción no se extiende a `financial_commission`, Financieros ni reseñas. |

Una transferencia temporal acreditada es una pertenencia económica válida: un usuario
puede aparecer en dos equipos si sus intervalos verificados son consecutivos, no
se solapan y cubren el periodo. La resolución une esos intervalos para validar el
periodo, pero conserva las fechas de cada delegación y atribuye cada operación por
`cv_signed_date`; la revisión manual se decide por esta evidencia y por la
necesidad de resolver económicamente el traslado, no por el número de tiendas
físicas de entrega. No se duplican operaciones ni economía y los conflictos de
intervalos no se tratan como transferencias válidas. Si la transferencia puede
cambiar el importe de la penalización mensual, el cálculo deja esa penalización
pendiente de la decisión de distribución económica de Dirección Comercial y nunca
aplica dos penalizaciones independientes de 100 EUR al mismo comercial y mes.

El comando read-only `commissions:diagnose-store-manager YYYY-MM [--owner=<UserId>]` expone ahora
`issues_by_category` (`economic`, `membership`, `operational_uncertainty`,
`certification` y `global`), causas agregadas que sí bloquean el resultado
operativo, causas concretas de subtotales pendientes, exclusiones por
`CreatedDate` y el diagnóstico de campos económicos. Con `--owner` añade la
conciliación read-only entre los universos económico y físico del propietario,
con deduplicación por Opportunity ID e incidencias solo técnicas. Las incidencias globales
siguen separadas del importe operativo; un resultado live completo se presenta
como `calculated`/provisional y solo un snapshot aprobado puede ser
`definitive`.

La cobertura sintética de noviembre incluye A Coruña con dos participantes
externos y total operativo `0,00 €`, un hueco compatible y otro contradictorio
de roster, usuarios creados en diciembre, propietario individual de otra
delegación, garantía nula, reseña remota fallida, importe limitado a cero y
protección de cierre. No se declaran resueltas las delegaciones parciales
productivas sin evidencia suficiente.

### Responsable operativo y responsable de cierre

`DelegationManagerHistoryResolver::resolveOperational()` conserva primero la
resolución estricta de `salesforce_delegation_manager_history`. Cuando existe
una fila `history_verified` que cubre el último instante del mes, el resultado
operativo usa esa identidad con estado `verified_closing` y procedencia
`historical_closing_evidence`; no es provisional. Si no existe esa fila, puede
seleccionar un único candidato histórico del mes (excluyendo
`daily_observation` y `current_observation`) como
`provisional_candidate`/`partial_historical_evidence`, o la última observación
actual inequívoca como `provisional_current`/`latest_current_observation`.
Ambas alternativas son provisionales y conservan `history_status=unverified`;
no convierten una observación actual en historia acreditada. Con varios
candidatos, el estado es `ambiguous`; sin evidencia suficiente es
`unresolved`.

El responsable de cierre seleccionado es la identidad económica mensual de la
tienda. Si participa en el desglose del equipo, queda exento de la penalización
ordinaria de ese componente incluso cuando la procedencia operativa sea
provisional; esa exención no vuelve certificable ni definitivo el resultado.
Una rotación demostrada con huecos conserva `store_manager_rotation_history_status=partial`
y la alerta de auditoría. Desde el plan de octubre, una alerta por varios
responsables históricos no bloquea por sí sola la preparación: la falta de una
identidad de cierre inequívoca o el resto de incidencias económicas sí puede
mantener la fila pendiente.

### Roster económico operativo y roster certificable

`StoreManagerTeamRosterService::resolveOperational()` parte de la resolución
estricta y no altera `history_verified` ni las filas de evidencia. Admite como
miembros operativos:

- miembros del roster histórico verificado, con procedencia
  `verified_roster` y sin provisionalidad;
- observaciones históricas con identidad local verificada y sin conflicto, con
  procedencia `salesforce_observation` y estado provisional;
- usuarios locales activos de `salesforce_users` cuya delegación normalizada
  coincide con la tienda y cuyo perfil es `Comerciales Partner Community` o
  `Compra/Venta`, o que tienen `commission_appraiser=true`, con procedencia
  `current_salesforce_assignment` y estado provisional.

Una cobertura histórica verificada evalúa cada operación por el día completo de
`cv_signed_date` dentro de `[coverage_from, coverage_to)`. Una transferencia
acreditada puede cubrir el periodo mediante la unión consecutiva de intervalos de
dos delegaciones; cada equipo conserva únicamente su intervalo y sus operaciones.
Una fila verificada no acredita por sí sola otra fila provisional distinta. La
observación provisional sigue disponible para el roster operativo y sus importes,
pero no certifica el mes. Conflictos de cobertura, solapamientos e identidades
inválidas no se incorporan al roster operativo. La certificación requiere además
subtotales conocidos, ausencia de incertidumbre e incidencias de certificación.

### Regla vigente de entregas compartidas — sustitución de la formulación histórica

La oportunidad elegible sigue entrando una sola vez en el volumen físico de la
tienda (`deliveries_count`), con `individual_deliveries_count` y
`shared_deliveries_count` separados. Para el desglose físico la operación puede
relacionarse con el propietario y con el participante compartido; esto no
duplica la entrega ni convierte la tienda física en el equipo económico del
propietario.

Cuando el participante compartido tiene una adscripción válida a otra
delegación —por roster operativo de otra tienda o por
`salesforce_users.user_delegation`— se clasifica como `external_participant`.
No entra en `team_components` del equipo económico de la tienda física, no
genera allí incentivo, penalización ni bloqueo, y se conserva en
`team_external_participants`/el detalle informativo. Una delegación nula, vacía,
desconocida o ambigua no demuestra pertenencia externa: se conserva como
`membership_unknown`, se registra incertidumbre sin aplicar penalización y no
se inventa una adscripción.

La regla vigente de financiación y garantías de una compartida es única por
`OwnerId`: `financial_commission` (`Comisi_n_Financiera__c`) y `garantia_total`
(`Garant_a_Total__c`) se suman una sola vez y al 100 % en el componente
económico del propietario, incluso si la tienda física es otra. El participante
secundario conserva 0 EUR de esos conceptos y solo puede aparecer como detalle
físico/informativo. La conversión de un `NULL` Salesforce de
`Garant_a_Total__c` a cero es exclusiva de este cálculo de Store Manager y no
modifica la regla de Financieros.

### Estados, importes parciales y certificación

El payload separa el cálculo económico conocido de la certificación:

- `store_manager_partial_total` suma los incentivos de entregas y compras, el
  ajuste de reseñas disponible y los subtotales numéricos de los miembros; se
  redondea a dos decimales y puede existir aunque el resultado no sea operativo
  completo.
- `store_manager_operational_total` solo aparece cuando el equipo operativo,
  los dos KPI de tienda y las reseñas están calculados; aplica `max(0)` al
  parcial conocido. Su estado visible es `estimated_provisional` («Operativa
  provisional»).
- Un parcial conocido sin las condiciones anteriores usa `partial` («Parcial»);
  sin componentes conocidos usa `pending_economic` («Pendiente económico»).
- El gate interno `certifiable_complete`, la ausencia explícita de incidencias de
  certificación y las fuentes locales, junto con la ausencia de incidencias
  globales, produce `store_manager_status=calculated`.
  Un cálculo live completo expone `total_commission` y el estado visible
  `calculated` («Calculada»), pero no está aprobado. `definitive` («Definitiva»)
  solo se muestra al servir el snapshot de Delegaciones cuyo cierre está
  efectivamente aprobado. No se crea un KPI oficial nuevo llamado
  «certifiable»; es un estado de certificación del contrato de la fila.

Las incidencias globales de entregas, compras o esquema mantienen el total
canónico nulo y el estado global pendiente, aunque una suma operativa pueda
seguir visible para diagnóstico. La clave heredada
`total_commission_local_provisional` se conserva en el payload por
compatibilidad; la vista y el XLSX usan los campos operativos y parciales
explícitos.

### Sincronización, presentación y diagnóstico

`SalesforceMonthlyUsersSyncService::trackedUserIds()` añade a la precarga por
lotes los `owner_id` y `shared_delivery_id` distintos existentes en la réplica
local de `salesforce_opportunities`. El refresco `WHERE Id IN (...)` conserva
`Name`, `Profile.Name`, `USR_SEL_Delegacion__c`, `IsActive`,
`Comision_Tasador__c` y la evidencia laboral ya contratada en
`salesforce_users`; el dashboard no consulta Salesforce durante el render.
La prueba `SalesforceUsersDelegationSyncTest::test_oportunidades_compartidas_recuperan_owner_y_participante_en_un_batch`
comprueba una sola consulta de refresco para ambos User ID.

La pestaña muestra ahora procedencia/estado del responsable, miembros
económicos verificados/provisionales, participantes externos o sin adscripción,
desglose compartido, subtotal parcial, total operativo y estado visible. La
hoja XLSX `Delegaciones` refleja los mismos grupos de columnas y separa
incidencias de certificación, económicas, incertidumbre y pertenencia; también
exporta exclusiones `CreatedDate`, causas de subtotales pendientes y el
diagnóstico económico. No se alteran las demás hojas del libro.

El comando `commissions:diagnose-store-manager YYYY-MM [--owner=<UserId>]` es read-only: construye
el dashboard con `materializeStoreManagerTargets=false`, consulta el estado de
cierre local y emite JSON con filas, procedencia del responsable, miembros,
totales, participantes externos e incidencias por categorías, además de causas
agregadas, subtotales pendientes y exclusiones temporales. Los estados de
procedencia de campos económicos se conservan en el payload de Delegaciones y
en la hoja XLSX; el comando no los proyecta como una columna adicional. Con
`--owner` añade la conciliación read-only entre los universos económico y físico
del propietario, con deduplicación por Opportunity ID e incidencias técnicas.
No materializa objetivos ni escribe datos. `DiagnoseStoreManagerCommissionsCommandTest`
cubre el contrato read-only, las categorías del diagnóstico, la conciliación por
propietario y el rechazo de meses que no cumplen `YYYY-MM`.

## 2026-12-10 — roster automático de Store Manager desde snapshots locales

Esta revisión afecta a **Comisiones → Delegaciones**, con el plan base de jefes
de tienda `october_2026` y las materializaciones mensuales autorizadas desde
noviembre de 2026. No modifica objetivos, fórmulas, cierres, entregas físicas ni
otras pestañas de Comisiones. Las rutas compartidas de snapshots y metadatos de
sincronización se describen también en Reservas/Ventas; no alteran sus KPI.

La cadena vigente es local y queda encadenada al comando existente
`salesforce:sync-monthly-commercial`: `SalesforceMonthlyUsersSyncService`
actualiza la réplica `salesforce_users` a partir de `User.Id`, `Name`,
`Profile.Name`, `USR_SEL_Delegacion__c` e `IsActive`; después
`CommercialDelegationSnapshotService::captureCurrentUsers()` conserva intervalos
de delegación/zona en `commercial_delegation_snapshots`, y
`SalesforceStoreManagerRosterSyncService::sync()` reconstruye los meses que
intersectan la ventana solicitada. El servicio del roster no consulta Salesforce
ni el dashboard durante la lectura: consume únicamente las réplicas y objetivos
locales ya persistidos. El comando guarda las estadísticas del roster en su
`report_sync_run` y avisa por cada motivo que quede sin resolver.

Cada snapshot conserva ahora también `delegation_source_value`, el valor bruto
de la delegación observado antes de normalizarlo a `delegation`/`zone`, y
`last_observed_at`, el instante UTC de la última observación real del mismo
intervalo. Las
fuentes automáticas admitidas son `salesforce_user_observation` y
`business_bootstrap_2026_04`; la evidencia manual continúa con sus procedencias
propias. El roster distingue la procedencia en la identidad de la fila
`(month, delegation_key, salesforce_user_id, coverage_from, source)`, por lo que
una observación automática no sobrescribe una confirmación manual. Una fila
automática provisional se puede actualizar cuando el intervalo subyacente se
cierra; una fila automática ya verificada no se sobrescribe silenciosamente.
La ausencia de un usuario o snapshot en una ventana incremental no elimina
evidencia histórica existente.

La verificación usa intervalos semiabiertos `[coverage_from, coverage_to)` y
los límites civiles de `Europe/Madrid`, persistidos en UTC. Para un mes cerrado
exige cobertura continua desde el primer día hasta el siguiente, sin huecos,
solapamientos ni dos tiendas distintas, una tienda objetivo autorizada y una
identidad local única con nombre. Un snapshot abierto solo puede acreditar el
mes si `last_observed_at` es una observación real igual o posterior al fin de
noviembre; en ese caso se conserva como `coverage_to` el instante observado, no
una baja ficticia. Si falta esa observación, queda explícitamente provisional
(`open_snapshot_without_followup` o
`open_snapshot_observed_before_month_end`). Una transferencia dentro del mes es
válida cuando sus intervalos verificados son consecutivos y no se solapan: el
periodo se cubre por la unión temporal, cada tienda conserva solo sus fechas y
las operaciones se atribuyen por firma. Una historia incompleta fuera de esa
regla, una fuente no soportada, una identidad local ausente o la discrepancia
entre evidencia física manual y automática deja el resultado provisional o
pendiente. `Malga`/Málaga no se asigna por aproximación:
si la evidencia bruta no permite distinguir una tienda, se conserva la
incidencia. Los snapshots históricos sin valor bruto no se reinterpretan como
una nueva evidencia inequívoca cuando solo contienen la normalización antigua de
Málaga.

Los usuarios inactivos se conservan cuando existe un snapshot que cubre el
periodo; el estado actual del usuario no sustituye un intervalo histórico. Un
snapshot anterior a la conservación del valor bruto no obtiene esa evidencia
desde `user_delegation` actual. Por tanto, el propietario vigente en diciembre no
acredita por sí solo noviembre. Los meses con cierre de Delegaciones definitivo
quedan protegidos y el sincronizador no los reescribe.

La resolución estricta sigue exponiendo por tienda miembros observados, miembros
admitidos con intervalos verificables y estados `verified`, `provisional`,
`conflict` o `invalid_identity`; esa es la base del resultado certificable. La
lectura vigente añade la resolución operativa descrita en el addendum anterior:
observaciones y asignaciones actuales inequívocas pueden construir un resultado
operativo provisional, sin modificar la evidencia histórica ni habilitar por sí
solas el total definitivo. El payload separa el subtotal parcial, el total
operativo, el estado de certificación y las incidencias globales.

La vista y la hoja XLSX `Delegaciones` distinguen ahora miembros económicos
verificados/provisionales, participantes compartidos externos, procedencia del
responsable, estado visible, subtotal parcial, total operativo y total
definitivo, además de conservar las incidencias. La exportación no cambia las
demás hojas.
Las migraciones de evidencia son
`2026_12_10_090000_add_source_value_to_commercial_delegation_snapshots.php` y
`2026_12_10_100000_allow_multiple_roster_sources.php`, junto con
`2026_12_10_110000_add_last_observed_at_to_commercial_delegation_snapshots.php`.
Si falta alguna, el sync devuelve fallo técnico de esquema y el comando general
continúa Leads/Tasks/Events/summaries; el run conserva su estado técnico de
fuente para esos informes, pero registra `stats.overall_status=partial`, deja el
roster no satisfactorio y devuelve fallo para reintento.

La prueba `SalesforceStoreManagerRosterSyncTest` cubre reconstrucción cerrada e
idempotente, observación posterior real de un intervalo abierto, ausencia de
seguimiento, transferencia posterior al cierre, protección contra fallback
retrospectivo, hueco histórico, `Malga` ambiguo, aislamiento de error de esquema
y ausencia de consultas N+1. Son fixtures sintéticas: no acreditan una
ejecución productiva ni cifras de noviembre.

## 2026-12-10 — compatibilidad histórica de compras con IDs Salesforce no catalogados

La protección de identidad física no usa el formato `a00` por sí solo para
rechazar una compra histórica. En la resolución mensual de compras, un ID
Salesforce de 15 o 18 caracteres que no esté en el catálogo confirmado puede
resolverse mediante el nombre físico normalizado únicamente cuando ese nombre
no pertenece a uno de los cuatro alias confirmados y coincide exactamente con
una clave de tienda autorizada para el mes. La atribución conserva el ID
original como evidencia y no incorpora el ID al catálogo confirmado. Este
fallback contextual restaura nombres históricos como Palma o Pamplona sin
convertir una denominación ambigua en una certificación.

Los cuatro alias confirmados siguen protegidos: un ID desconocido acompañado
de Rivas, Málaga/Málaga Ortega, Málaga Centro/Málaga Almacha o Málaga Santa
Bárbara permanece `unknown`; `Malga` permanece `ambiguous`. Un ID confirmado
que contradiga el alias inequívoco de otra tienda sigue siendo
`contradiction`. La resolución de entregas y las llamadas directas sin el
conjunto autorizado del mes no activan este fallback.

## 2026-12-09 — identidad física contextual y objetivos variables de Store Manager

El alcance de este cambio es **Comisiones → Delegaciones**, plan de jefes de
tienda `october_2026`. No cambia las otras cinco pestañas ni introduce una
normalización común para otros informes.

La identidad física de tienda se resuelve en
`StoreManagerCommissionTargetService::resolvePhysicalStore()` con contexto del
plan. En compras, los IDs físicos confirmados se comparan sin distinguir
mayúsculas y son la evidencia autoritativa cuando están presentes:

| ID físico Salesforce | Clave Store Manager |
| --- | --- |
| `a007R000010UF74QAG` | `rivas` |
| `a00Qx00000L8PV7IAN` | `malaga-ortega` |
| `a00Qx00000L8gpIIAR` | `malaga-almacha` |
| `a00Qx00000o8EQqIAM` | `malaga-santa-barbara` |

Si una compra no trae uno de esos IDs, el nombre se compara tras quitar el
prefijo `HR Motor`, pasar a ASCII/minúsculas y aplicar los alias del plan: Rivas
o Rivas-Vaciamadrid, Málaga/Málaga Ortega, Málaga Centro/Málaga Almacha y
Málaga Santa Bárbara. La grafía `Malga` es deliberadamente `ambiguous`; no se
asigna por aproximación. Un ID confirmado prevalece cuando el nombre es
desconocido o ambiguo, pero si el nombre identifica inequívocamente otra tienda
confirmada la resolución pasa a `contradiction`, conserva ambos valores y no
atribuye la compra. Un ID Salesforce no confirmado no se sustituye por un alias
físico confirmado: si tiene formato Salesforce, solo puede usar un nombre
histórico normalizado que no sea uno de esos alias confirmados y que coincida
con una clave de tienda autorizada para el mes. Los identificadores legacy de
delegaciones que no pertenecen a esa allowlist conservan el fallback contextual
existente. La ruta de entregas no persiste un ID físico equivalente: llama al
mismo resolutor con ID nulo y usa únicamente `delivery_store` como evidencia de
tienda.

Las entregas del plan usan exclusivamente `delivery_store`. El comando
read-only `commissions:reconcile-store-manager-deliveries YYYY-MM` aplica el
mismo universo de entregas elegibles y devuelve `matched`, `missing`,
`ambiguous` o `unknown`, con recuentos, filas completas y `pending_rows` por
Opportunity. `owner_delegation` y `report_owner_delegation` se conservan como
evidencia disponible y posibles inconsistencias, pero nunca sustituyen una
tienda física vacía o inválida. En cualquier mes activo del plan, el dashboard
agrega estas incidencias a `delegation_global_issues` y no cuenta la entrega;
una tienda conocida sin objetivo autorizado (por ejemplo Málaga Santa Bárbara
en un mes que aún no la autoriza) queda también pendiente y no crea una fila
con cero.

Las compras mantienen la resolución global por tasación ya documentada. Los
tres campos `purchase_appraisal_id`, `purchase_delegation_id` y
`purchase_delegation_name` son obligatorios para certificar una oportunidad;
la resolución se ejecuta sobre todas las oportunidades del periodo que
comparten `purchase_appraisal_id`, antes de filtrar las filas incompletas. Si
una oportunidad de la tasación tiene evidencia física incompleta, ambigua,
desconocida o contradictoria, toda la tasación entra en
`unresolved_appraisals` con `unresolved_evidence`, no cuenta como compra única
en el dashboard ni en `eligible_unique` y mantiene el bloqueo global. La
evidencia de todas las oportunidades del grupo se conserva. Una identidad
completa que normaliza a una clave que no está autorizada para el mes se
clasifica como delegación desconocida/pendiente y tampoco se atribuye a una
fila. No se convierte la evidencia del propietario en atribución física. Los
conflictos entre identidades físicas siguen usando `conflict_evidence` y
bloqueando el total conforme al contrato anterior.

Los objetivos son inmutables en octubre: la importación de ese mes exige la
referencia de 34 tiendas y totales 907/499, y la edición o alta administrativa
se rechaza. Desde noviembre, la importación exige `YYYY-MM`, mes igual o
posterior a octubre y un conjunto no vacío; no impone 34 tiendas. Esa ruta CSV
valida zona, cantidades y claves normalizadas, pero no llama a
`resolvePhysicalStore()`, por lo que la aplicación de la ambigüedad física a
una importación CSV sigue pendiente de decisión/corrección. La materialización
mensual hereda solo claves ausentes, conserva los valores propios y registra
`source_type`/`source_month`. La alta administrativa posterior desde
Coeficientes sí requiere zona y ambos objetivos enteros no negativos, rechaza
una identidad ambigua o duplicada, comprueba el cierre dentro de la transacción
y guarda `admin_override`, actor, hash, operación y evento en
`store_manager_commission_target_events`. Los estados `pending_approval` y
`definitive` permanecen protegidos; no se completan ni modifican
automáticamente. Un objetivo añadido a noviembre puede heredarse a diciembre
y siguientes, por lo que el conjunto posterior a octubre es variable.

La pestaña de configuración solo expone el alta a usuarios con permiso de
gestión y al mes editable. El dashboard y el snapshot consumen las filas
materializadas, incluidos `target_source`; no se fabrican objetivos ni ceros
para tiendas no autorizadas. Octubre y la identidad canónica de Palma quedan
fuera de este cambio.

La implementación actual acepta hasta diez altas en la validación del endpoint,
pero la vista renderiza un único bloque `new_targets[0]`; no se debe describir
la interfaz como un alta múltiple hasta que ambas superficies coincidan.

El comando de diagnóstico calcula `ready` a partir de `pending_rows`, pero su
envoltorio `ReconcileStoreManagerDeliveries` decide el código de salida mirando
la clave `issues`, que no se rellena cuando existen pendientes. Un resultado
con incidencias puede terminar por tanto con código 0; la salida JSON y
`ready=false` son la evidencia fiable mientras esta discrepancia no se corrija.

## 2026-12-10 — excepción explícita de `User.CreatedDate` para antigüedad de Comisiones

Esta precisión afecta únicamente a **Comisiones → Delegaciones** y a la
antigüedad usada por la liquidación de jefes de tienda desde `2026-11-01`. La
regla semántica general no cambia: `CreatedDate` no es candidato automático de
empleo y no se selecciona por aparecer en la metadata. Existe, sin embargo, una
excepción empresarial explícita: si
`SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD` contiene literalmente
`CreatedDate`, `SalesforceClient::describe('User')` confirma que el campo es
accesible y de tipo `date`/`datetime`, y la evidencia queda en estado `approved`,
el campo se autoriza como fuente de antigüedad de Comisiones.

En ese caso `SalesforceMonthlyUsersSyncService` reutiliza la persistencia de
evidencia existente: `salesforce.User.CreatedDate` se guarda como procedencia en
`salesforce_users.employment_date_source`, junto con `employment_date_field`,
`employment_date`, `employment_date_synced_at` y
`employment_date_evidence_status`. El campo se proyecta una sola vez en cada
SOQL, incluso en el refresco por `WHERE Id IN (...)`. El valor `datetime` se
convierte a fecha civil `Europe/Madrid` antes de persistirse; un valor nulo o no
interpretable conserva la identidad local pero deja la evidencia
`approved_missing_value` o `approved_invalid_value`, sin habilitar la
liquidación.

La excepción solo cambia la procedencia admisible de la antigüedad. No cambia la
fórmula de tres meses naturales, el umbral de 100 EUR, los mínimos, las
exenciones, los nulos, los redondeos, la deduplicación, los cierres ni la
exportación. Tampoco reconstruye historial de delegaciones o responsables:
`salesforce_delegation_manager_history`, los snapshots y el roster siguen siendo
las fuentes de sus intervalos y no aceptan `User.CreatedDate` como sustituto.
La excepción no se extiende a las otras cinco pestañas ni convierte el
`salesforce_users.created_date` general en una fecha laboral para otros informes.

Las pruebas sintéticas cubren describe inaccesible/no compatible, aprobación
explícita, SOQL sin duplicar, conversión `Europe/Madrid`, idempotencia y valores
nulos/no válidos. No acreditan una ejecución Salesforce o productiva.

## 2026-12-09 — liquidación de noviembre y evidencia laboral Salesforce

Esta sección describe el comportamiento vigente para noviembre de 2026 y los
meses posteriores. Las reglas históricas de octubre y anteriores que aparecen
más abajo se conservan para compatibilidad, pero no autorizan un fallback de
RR. HH. en noviembre.

La fecha laboral de un usuario de Salesforce se descubre mediante
`SalesforceClient::describe('User')` antes de construir el SOQL mensual. El
resolver solo considera candidatos ordinarios los campos accesibles de tipo
`date`/`datetime` cuyo nombre, etiqueta o descripción evidencie empleo e
inicio/alta; `CreatedDate`, fechas de actividad/login, campos de Opportunity,
delegación o tienda quedan fuera de esa detección semántica y no se adivina
ningún API name. La excepción empresarial explícita de `CreatedDate` está
documentada arriba y exige configuración literal y metadata compatible. Un
único candidato ordinario es solo evidencia técnica: no es aprobación
empresarial ni se usa para calcular. El diagnóstico administrativo de solo
lectura es `commissions:discover-salesforce-user-employment-field`.

Los estados de descubrimiento (`unavailable`, `not_found`, `ambiguous`,
`candidate`, `approved_field_unavailable` y `approved`) se distinguen del
estado de aprobación. Por usuario, la réplica conserva estados como
`approved`, `approved_missing_value`, `approved_invalid_value`,
`candidate_unapproved`, `discovery_ambiguous`, `discovery_not_found`,
`discovery_unavailable` y `employment_pending`; solo `approved`, con el API
name, procedencia y fecha coherentes, es evidencia utilizable.

Solo con aprobación configurada `SalesforceMonthlyUsersSyncService` incluye
literalmente el campo en la consulta `User` y persiste el valor normalizado y
su evidencia en `salesforce_users.employment_date`, `employment_date_field`,
`employment_date_source`, `employment_date_synced_at` y
`employment_date_evidence_status`. El sincronizador toma directamente los
User ID del roster de Delegaciones y del histórico de responsables, los
refresca por lotes `WHERE Id IN (...)` y no interpreta la ausencia de una fila
local como ausencia del roster; si Salesforce no devuelve el usuario, la
identidad local queda pendiente. No convierte un listado productivo completo
de usuarios en una fuente implícita. La migración aditiva es
`2026_12_09_120000_add_employment_evidence_to_salesforce_users_table`.

Desde `2026-11-01`, Delegaciones solo usa esa evidencia local proveniente de
Salesforce para la antigüedad; puede proceder de un campo semántico aprobado o
de la excepción literal `User.CreatedDate` descrita arriba. Nunca usa
`hr_employment_dates` como sustituto.
Para meses anteriores se conserva el contrato histórico de RR. HH. mientras
exista evidencia local válida. La ausencia de la migración, del valor, del
campo aprobado o de la fuente sincronizada mantiene la componente pendiente.
Si una ejecución posterior es ambigua, inaccesible o devuelve un valor
vacío/inválido, la sincronización conserva la última fecha/API name/procedencia
válida para auditoría, pero actualiza el estado a no aprobado y el cálculo no
reutiliza esa evidencia stale. Los campos de evidencia laboral bruta están
ocultos por defecto en el modelo; la fecha, el API name y la fuente solo se
muestran a roles con `ReportUserAccess::canAudit()` (Administrador/Dirección),
también en XLSX. El estado de evidencia se conserva localmente para el cálculo
y la auditoría; la interfaz puede mostrar aparte un estado de presentación
(`verified`, `pending`, `pending_future` o `exempt`) sin exponer la fecha.

La antigüedad se evalúa al último día natural del mes con tres meses sin
desbordamiento de calendario: solo si `fecha_laboral + 3 meses naturales` es
anterior al cierre se considera `>3 meses`; en caso contrario (`<=3 meses`) no
hay penalización ordinaria por mínimos. Una fecha posterior al cierre produce
`pending_future`, no genera penalización y deja la fila pendiente, salvo que
aplique una exención. Con más de tres meses y algún mínimo individual de
entregas, comisión financiera o garantía no alcanzado se aplica una única
penalización de 100 EUR por persona. En Store Manager, un `NULL` de
`Garant_a_Total__c` presente en el payload Salesforce se interpreta como cero
válido; la ausencia del campo o un error de mapeo deja el componente pendiente.
`financial_commission` mantiene su contrato de nulidad pendiente. Una transferencia
temporal que pueda alterar la penalización queda pendiente de distribución y no
recibe dos 100 EUR. Datos económicos no recuperados, zona no reconocida o
adscripción no verificable dejan el componente pendiente. Las zonas desconocidas,
`financial_commission` nula, una garantía cuyo campo no se recuperó o cuyo mapeo
falló, y la antigüedad laboral ordinaria no verificable son incidencias
bloqueantes. La excepción de `Garant_a_Total__c` explícitamente nulo en el
payload Salesforce se interpreta como garantía `0,00 EUR` válida solo para Store
Manager. Los responsables verificados por el histórico de cierre y
los usuarios marcados como `commission_appraiser` quedan exentos, incluso sin
fecha laboral válida. Los incentivos positivos y las penalizaciones/cancelaciones
existentes permanecen independientes de esta validación.

Las incidencias de fuente que afectan al conjunto de Delegaciones se exponen
como `delegation_global_issues`, bloquean readiness, preparación y cierre, y
dejan `total_commission` nulo y la fila en `pending_reconciliation`; no se
repiten como incidencias locales de cada tienda, salvo el marcador local del
conflicto físico para identificar las tiendas afectadas. La resolución de compras es
compartida: `resolvePurchaseAttributions()` agrupa todas las oportunidades
completas por tasación y compara la identidad física
`purchase_delegation_id` + clave canónica. Un conflicto entre tiendas se
resuelve globalmente como no atribuible: se retira del `purchases_count` y de
`eligible_unique`, bloquea el total mediante `delegation_global_issues` y marca
las filas de las tiendas implicadas. El dashboard conserva la evidencia en
`purchase_conflict_evidence` y el diagnóstico en `conflict_evidence`, ambos
indexados por tasación y con las referencias de todas las oportunidades
implicadas (`salesforce_id`, nombre, tasación, ID/nombre físico, clave
normalizada y fecha de firma). Así dashboard y diagnóstico no pueden aplicar
resoluciones distintas; el diagnóstico solo contabiliza el conflicto dentro
de la tienda solicitada, aunque la detección se haga sobre el conjunto mensual.
En la vista HTML, Dirección conserva la tabla de aprobación, los indicadores
económicos y las pestañas de Comerciales y Delegaciones, pero omite únicamente
los dos avisos técnicos globales superiores: el aviso derivado de
`dashboard.ready=false` y el cuadro `Incidencias globales de Delegaciones`.
Esta presentación se controla en servidor mediante `isDirectorApprovalView`;
no altera el payload, readiness, incidencias, totales, permisos ni condiciones
de aprobación. Administración y los demás roles autorizados siguen recibiendo
ambos avisos para resolver las incidencias.

Conflictos de una tasación se mantienen en las filas afectadas y en la
incidencia global, no se silencian como duplicados. La identidad física de una
compra es la tupla `purchase_appraisal_id` + `purchase_delegation_id` + clave
canónica; esa clave se obtiene solo de `purchase_delegation_name` mediante la
configuración de objetivos, sin usar
`delivery_store` como fallback. Palma, Mallorca y sus variantes convergen en la
clave `palma`. Las compras físicas se deduplican por tasación; el mismo ID
físico con la misma clave canónica es duplicado, mientras que IDs físicos
distintos para la misma tasación son conflicto, y las apariciones en varios
meses quedan fuera del conteo. El diagnóstico reproducible
`commissions:reconcile-store-manager-purchases 2026-11 --delegation=Palma`
solo lee la réplica local y muestra candidatos incompletos, delegaciones
desconocidas (`unknown_delegation`), otras tiendas configuradas
(`other_configured_delegation`), duplicados, conflictos y diferencia frente a
`--expected`; no mezcla otra tienda conocida con una delegación desconocida.
En esta entrega no se consultó ni certificó el recuento productivo real de
Palma.

La proyección de auditoría añade estado, etiqueta e incidencias de la fila y
las incidencias globales, pero no expone fechas laborales a consumidores no
autorizados. La tabla y la hoja XLSX conservan incentivos parciales verificables
y muestran el estado de conciliación; un cierre definitivo o su snapshot no se
reescribe por esta lógica. No se modifican Campaigns, Área Manager ni Contact
Center.

La evidencia de esta actualización es sintética: las pruebas cubren
descubrimiento/ambigüedad/inaccesibilidad del campo, la excepción explícita de
`CreatedDate`, sincronización de User, SOQL idempotente, normalización
`Europe/Madrid`, valores nulos/no válidos, regla de tres meses, exención de
tasadores, Palma/Mallorca, deduplicación y separación global/local. No acredita
un campo Salesforce real, una carga de roster productiva ni cifras de noviembre.

## Alcance del contrato mensual — 2026-12-01

Esta entrega no modifica Comisiones. El resolutor mensual y las nuevas
allowlists pertenecen a Leads/Intereses y Campañas; Comisiones no los consume
y no cambian sus fórmulas, objetivos, cierres, universos, permisos, auditoría,
API, exportaciones ni datos. La entrada añadida a la configuración común de
Salesforce no es una fuente de cálculo económico.

## Compatibilidad del esquema temporal

Las tablas de evidencia y reconciliación de entregas usan `DATETIME` para los
instantes obligatorios que no deben recibir un valor implícito del motor. Esto
permite ejecutar el esquema completo en MariaDB 10.6 con modo estricto sin
crear fechas cero; no modifica las reglas de cálculo ni la certificación
económica de Comisiones.

Actualizado: 2026-12-09.

La guía completa, orientada a presentar y auditar la pestaña **Financieros**, se
encuentra en `docs/informe-comisiones-financieras.md`. Incluye campos Salesforce,
SOQL de contraste, universo, tramos, fórmulas, lectura de cada columna, ejemplo y
checklist de aprobación.

La pantalla administrativa provisional de Interests para octubre de 2026 no es
una fuente de Comisiones: sus journals F2/F2M/F5 aislados no alteran universos,
fórmulas, cierres, auditorías, filtros, API ni exportaciones de ninguna pestaña.
El lector mensual administrativo de noviembre conserva esa separación: su
proyección validada, flag y revisión locales no habilitan ni certifican datos de
Comisiones, ni cambian universos, fórmulas, cierres, auditorías, filtros, API o
exportaciones.
El refresco opcional F2/F2M/F5 del mes abierto también queda aislado y apagado
por defecto: no afecta fuentes, fórmulas, cierres, KPI, auditorías ni
exportaciones de Comisiones.

## Mes compartido

`CommissionMonthResolver` fija un único mes para:

- Comerciales;
- Delegaciones;
- Call Center;
- Contact Center;
- Área Manager;
- Financieros;
- cabecera, textos, detalles y exportaciones.

El mes solicitado se conserva en URL y selector. El mes actual puede consultarse
y siempre se muestra como `Provisional`; ninguna pestaña cambia por su cuenta al
último mes cerrado.

### Acceso a octubre de 2026

El enlace «Octubre 2026» solicita el mes ya soportado `2026-10` y conserva la
pestaña activa (`tab`) de Comisiones. El selector se denomina «Mes del informe»:
elegir un mes sirve para consultar su misma vista, no declara que esté cerrado.
No cambia la disponibilidad ni la cobertura de las fuentes, los requisitos de
readiness, la fórmula económica, los cierres o reaperturas, ni las exportaciones.
En particular, el enlace no acredita cobertura de octubre ni aprueba ningún
cierre definitivo; el estado de cada scope se mantiene sujeto a sus controles
ordinarios.

La proyección local de Opportunity conserva `Captador_de_cita__c` y el nombre
relacionado como `appointment_setter_id` y `appointment_setter_name` para una
atribución futura. Esta materialización no activa ni altera planes, fórmulas,
cierres, filtros ni cálculos económicos de Comisiones.

## API mensual de Comerciales

`GET /api/comisiones_comercial` exige `salesforce_id` y acepta opcionalmente
`month=YYYY-MM`. La identidad se compara de forma exacta y exclusiva con el
Salesforce User ID, incluida su capitalización; no existe fallback por nombre,
email ni coincidencia parcial.

Con `month`, la respuesta contiene `commercial_id`, `month`, `month_label`,
`economic_status`, `has_data` y `row`. `row` es, sin mapeo ni redondeo adicional,
la fila completa de `summary_rows` de la pestaña Comerciales e incluye `details`.
`200`, `has_data=false` y `row=null` significa exclusivamente que el usuario
actual existe, está activo, es elegible y no tiene fila real en ese período. Un
ID inexistente, técnico, inactivo o no elegible recibe `404` genérico cuando no
hay una fila histórica canónica. Formatos, meses imposibles y meses futuros
reciben `422` y nunca se sustituyen por el mes actual.

Si el dataset vivo devuelve `ready=false`, la API responde `503` con un mensaje
genérico; no expone las incidencias internas ni convierte la indisponibilidad en
`has_data=false` o comisión cero. Sin `month`, la indisponibilidad del mes actual
o del bloque legacy del mes anterior invalida de forma segura toda la respuesta.

Sin `month`, `CommissionMonthResolver` selecciona el mismo mes que el informe. Se
añade la fila canónica mensual y se conservan temporalmente `current_month` y
`previous_closed_month` con su forma legacy para no romper un consumidor externo
que no puede identificarse en este repositorio.

La API consulta `CommercialCommissionClosureService::definitiveSnapshot()` para
el scope `commercials`. Si el bloque es definitivo, selecciona la fila del
snapshot congelado que usa la pantalla antes de consultar la elegibilidad viva.
Una fila definitiva sigue siendo válida aunque el usuario actual esté inactivo,
haya cambiado de perfil o ya no exista localmente. Los meses provisionales,
pendientes o reabiertos usan una única construcción viva
`CommercialCommissionDashboardService::build($month, true, false, true)`: no se
construyen Delegaciones ni otras pestañas y no existe una segunda fórmula.

## Readiness de fuentes y cierre económico por bloque

Para un mes natural cerrado, cada fuente exigida conserva una ejecución
`completed` verificable que cubra íntegramente `[inicio de mes, inicio del mes
siguiente)` y respete la frescura configurada. No se acepta una cobertura parcial
ni se marca como cubierta una fecha futura.

En el mes actual provisional la evidencia se evalúa de forma distinta: se unen
solo intervalos de ejecuciones `completed` desde el primer día y se conserva el
último extremo cubierto (`coveredUntil`). No se exige que `period_end_at` alcance
la hora del render: una ejecución fija ese fin antes de completar. La cola entre
`coveredUntil` y el instante actual se trata como frescura y debe ser menor que
`closure_source_max_age_hours` (48 horas por defecto). Varias ejecuciones
solapadas o contiguas pueden cubrir el mes; un hueco entre intervalos sigue
bloqueando con **Revisar** y no queda oculto por la tolerancia final. Que aún no
haya terminado el mes no es por sí mismo una incidencia.

Estados persistentes:

- `provisional`;
- `pending_approval`;
- `definitive`;
- `reopened`.

En la presentación, el estado persistido `provisional` se rotula «Cálculo en
curso». Es una etiqueta de usuario, no un nuevo estado ni una aprobación: el
bloque conserva sus requisitos de cobertura, frescura, preparación y cierre.
Los mensajes de readiness describen disponibilidad o necesidad de actualización
sin exponer huecos o cortes técnicos; no acreditan cobertura completa ni hacen
un cierre definitivo.

### Fuente económica visible según el estado

La vista normal autorizada y la proyección restringida de Auditoría resuelven la
misma fuente económica para cada uno de los seis scopes:

| Estado del bloque | Fuente mostrada |
| --- | --- |
| `provisional` | Cálculo live del mes. |
| `pending_approval` | Snapshot candidato persistido en la `snapshot_version` del cierre. |
| `definitive` | Snapshot definitivo persistido en la `snapshot_version` del cierre. |
| `reopened` | Cálculo live; el snapshot histórico se conserva para auditoría, pero no alimenta el dashboard. |

`CommercialCommissionClosureService::candidateOrDefinitiveSnapshot()` centraliza
la selección del candidato o definitivo. Por ello, durante
`pending_approval`, Administración/Dirección y Auditoría revisan exactamente el
mismo payload preparado aunque las fuentes vivas cambien después. Comerciales y
Delegaciones conservan en el payload el estado real `pending_approval`; el
candidato no se presenta como definitivo. Cuando el snapshot contiene
`formula_settings`, la vista normal usa esos settings congelados.

Si existe un cierre `pending_approval` pero no es accesible el snapshot de la
versión indicada, ambas superficies conservan el fallback seguro existente al
cálculo live. Este fallback no regenera ni persiste un candidato, no altera
snapshots anteriores y no inventa una comisión cero. La aprobación cambia el
estado del cierre y certifica exactamente el candidato persistido: no vuelve a
consultar fuentes vivas ni recalcula el mes.

Una preparación `pending_approval` también se puede reabrir antes de aprobarla,
con la misma autorización excepcional de Administrador/IT o Dirección y un
motivo de al menos diez caracteres. La transición queda registrada como evento
`reopened`, con actor, motivo, scope, versión y estados de origen/destino. No
borra ni reescribe el candidato: conserva su `snapshot_version`, pasa a cálculo
live y la siguiente preparación crea la versión `N+1`. `provisional` y
`reopened` no admiten otra reapertura.

Desde julio de 2026, los seis scopes (Comerciales, Delegaciones, Área Manager,
Financieros, Call Center y Contact Center) disponen de cierre independiente. Cada
cierre tiene estado, aprobación, reapertura, eventos y versión de snapshot propios
por combinación `month + closure_scope`.

Un bloque solo puede pasar a definitivo cuando ha terminado el mes natural, están confirmados sus componentes y aprueba Dirección o Administrador/IT.

El cierre conserva mes, usuario y fecha de aprobación, corte, versión de
fórmulas, incidencias, usuario/fecha/motivo de reapertura y eventos de auditoría.
El snapshot reproducible contiene únicamente el universo del bloque: Comerciales
incluye su auditoría de reseñas; Delegaciones sus filas; Área Manager incluye las
variantes necesarias por zona. Los registros legacy existentes se conservan con
scope `legacy`; no se convierten automáticamente en cierres de los tres bloques.

Una modificación posterior de Salesforce no sobrescribe un cierre definitivo.
Por defecto se registra en el libro de ajustes del siguiente mes abierto. Para
recalcular el mes original hay que reabrirlo manualmente con motivo obligatorio.
El ajuste conserva operación, mes original, mes de aplicación, importe, motivo,
usuario, fecha y estado.

## Universos por pestaña

Las pestañas pueden tener universos diferentes. La reconciliación sigue:

```text
base común - exclusiones de la pestaña + inclusiones especiales = total mostrado
```

Los IDs y motivos permanecen en detalles y exportaciones. El cuadro interno de
conciliación del universo solo se muestra a Administrador/IT.

Resumen funcional:

- Comerciales: operaciones elegibles por Salesforce User ID y reglas económicas
  mensuales.
- Delegaciones: entregas y rentabilidad según sus reglas de tienda.
- Call Center: ventas/compras/cambios, German y Facilitea según captador y
  configuración.
- Contact Center: hasta agosto de 2026 conserva el cálculo legado. Desde
  septiembre de 2026 usa roster por Salesforce User ID, evidencia local de
  citas y Opportunity por mes de evento; incluye además un bloque independiente
  de Responsable Contact Center basado en las entregas elegibles de compañía.
- Área Manager: ámbito de zona y delegaciones normalizadas.
- Financieros: ventas/cambios por fecha de firma y zona financiera. Desde
  `2026-12-01`, VN/VO se agrupan por segmento y responsable efectivo cuando la
  clasificación local es válida; VN no financiada se excluye y una clasificación
  ausente no se convierte en VO. Los bloques 1 y 3 usan todo el universo elegible;
  el bloque 2 usa solo operaciones con interés informado y no excluido.
  Carlos/Cristina conservan los tres bloques históricos; desde 2026-06 Irene/Nuria
  usan exclusivamente comisión neta por 0,005. La comisión final se recalcula
  sobre la réplica local y no se publica como definitiva si falta el contrato
  externo de clasificación.

La identidad principal de una persona es Salesforce User ID; el nombre es solo
una etiqueta y no debe usarse para unir registros.

### Roster administrativo de Contact Center

La configuración de Comisiones incorpora un roster persistente de Contact Center
para conservar qué Salesforce User IDs deben refrescarse aunque su perfil no esté
incluido en la consulta principal de Users. Administración gestiona ID, nombre
visible y tramos de vigencia inclusivos (`effective_from` y opcionalmente
`effective_until`); no se admiten tramos solapados para un mismo ID. El bootstrap
registra siete IDs a partir de `2026-09-01`.

El roster no tiene FK física a `salesforce_users`: puede configurarse antes del
primer sync de Users. El refresco mensual solicita sus IDs en un batch trazable
separado y no amplía el filtro de perfiles de la consulta principal. Desde
`2026-09` es también la única identidad de imputación del plan económico de
Contact Center: no hay fallback por nombre, alias, teléfono o Lead. La etiqueta
visible no cambia la atribución. Si el mismo User ID tiene varios tramos no
solapados que intersectan el mes, se agrupan antes de calcular: existe una sola
fila económica mensual y cada hecho cuenta solo si su fecha cae en alguno de
esos tramos. La etiqueta mostrada procede determinísticamente del tramo con
`effective_from` más reciente. Un evento con User ID ausente del roster, o con
fecha fuera de todos sus tramos, queda como incidencia global y no genera
comisión.

## Reseñas

La fórmula actual no se ha cambiado:

- numerador: reseñas creadas en el mes, atribuidas por `OwnerId`;
- denominador: operaciones elegibles del responsable en ese mes.

El ratio puede superar el 100 % porque los universos no son uno-a-uno y puede
haber varias reseñas por operación. La pantalla lo explica en `Cómo se calcula`
y `/informes/comisiones-comerciales/export/reviews-audit.csv` permite auditar
cada reseña y su procedencia.

Cambiar a una reseña máxima por Opportunity exigiría una nueva decisión
funcional; no se aplica implícitamente.

### Seguridad del endpoint interno de reseñas

`INTERNAL_REVIEWS_ENDPOINT`, `INTERNAL_REVIEWS_USER` e
`INTERNAL_REVIEWS_PASSWORD` se proporcionan exclusivamente mediante variables
de entorno y no tienen valores fallback. Si falta cualquiera de ellas, el
servicio queda `not_configured`, no construye una cabecera Basic Auth y mantiene
el cero previsto por la lógica funcional vigente. Los fallos de transporte o
remotos conservan un estado técnico separado sin incluir credenciales, cabeceras
ni cuerpos de respuesta en logs o excepciones.

Una incidencia `not_configured`, de transporte o remota deja reseñas en cero y
rating en nulo donde procede, sin romper el informe ni bloquear por sí sola el
cierre de un bloque. Debe revisarse mediante los avisos administrativos del
informe y los logs técnicos sanitizados.

## Regla financiera especial por responsable

El responsable financiero se resuelve mediante una clave técnica estable de
`zona_financiera__c`, con fallback por delegación cuando la zona está vacía.
`Opportunity.OwnerId` identifica al comercial propietario y no selecciona esta
regla. Desde `2026-06`, `zona_nuria` y `zona_irene` reciben el 0,50 % de la
comisión neta, sustituyendo completamente los bloques 1, 2 y 3. El nombre sigue
siendo únicamente una etiqueta visual.

## Dirección Comercial derivada de Área Manager

El payload global de Área Manager incluye un bloque separado
`commercial_director` para Oscar Ortega, identificado exclusivamente por el
Salesforce User ID `0057R00000B2SGg`. Su nombre es solo una etiqueta visible.
La base es la suma de `final_total` de todos los Area Managers globales y su
comisión es esa base por el 40 %, redondeada a dos decimales.

No se añade como un quinto Area Manager ni recibe delegaciones, objetivos o KPI.
Los builds restringidos por zona devuelven este bloque en nulo para evitar tanto
la exposición global como un cálculo parcial. El snapshot global del scope
`area_manager` lo congela junto con el resto del payload; front y XLSX consumen
ese mismo dato. Los snapshots definitivos anteriores no se modifican.

Financieros es un bloque operativo, por lo que no participa en los snapshots de
cierre de Comerciales, Delegaciones o Área Manager.

## Roles y datos sensibles

- Dirección y Administrador/IT: acceso completo al informe; ambos gestionan
  cierres.
- Área Manager: únicamente su zona.
- Responsable de delegación: únicamente su delegación; la delegación es
  obligatoria al asignar el rol.
- Financiero: pestaña Financieros y datos permitidos.
- Comercial: únicamente su Salesforce User ID.
- Contact Center - Solo lectura: únicamente la pestaña Contact Center de
  Comisiones, con agentes, Responsable Contact Center, selector mensual y
  snapshots disponibles; sin otras pestañas, exportaciones, auditorías,
  fórmulas, penalizaciones, cierres ni administración.
- Auditor de comisiones: proyección de solo lectura con entidad, comisión final,
  estado, aprobador, fecha y alertas permitidas de jefe de tienda. Si además es
  el aprobador activo asignado a `financials`, al seleccionar exclusivamente
  ese scope recibe el mismo detalle financiero de solo lectura que sustenta la
  aprobación: KPIs, responsables, delegaciones y trazabilidad por Opportunity.

El Auditor de comisiones no recibe administración de usuarios, configuración de
fórmulas ni cierres. Márgenes, penalizaciones y comisiones globales se filtran en
servidor; ocultar una pestaña en Blade no sustituye la autorización de endpoint,
exportación, fila y columna. El detalle financiero asignado no incluye la
conciliación/diagnóstico interno ni se propaga a otros scopes. Como excepción
acotada, un aprobador activo de `financials` puede descargar el XLSX financiero
que sustenta esa aprobación; no puede descargar otros scopes ni CSV de
auditoría. Una asignación inactiva, eliminada, incoherente o perteneciente a
otro usuario falla cerrada.

## Penalizaciones financieras

Ruta: `/informes/penalizaciones-financiacion`.

Las cargas XLSX se conservan como historial. Una carga nueva sustituye las filas
activas de los meses incluidos sin volver a sumar las versiones anteriores. Los
registros sin match con Salesforce se muestran para revisión y no se aplican de
forma silenciosa.

## Operación y auditoría

El sincronizador compartido del snapshot directo Opportunity→Interest añade
`reference_fingerprint` a las estadísticas de su ejecución completada para
detectar cambios relevantes en la publicación de Campañas. No cambia las
relaciones persistidas, el universo, los filtros, las fórmulas, los cierres ni
las exportaciones de las pestañas de Comisiones; la huella no sustituye la
evidencia propia de sus cierres económicos.

- Dashboard: `/informes/comisiones-comerciales`.
- XLSX: `/informes/comisiones-comerciales/export/comisiones.xlsx`.
- CSV entregas: `/informes/comisiones-comerciales/export/delegation-deliveries.csv`.
- CSV sin captador: `/informes/comisiones-comerciales/export/call-center-missing-captador.csv`.
- CSV reseñas: `/informes/comisiones-comerciales/export/reviews-audit.csv`.
- Configuración: `/informes/configuracion-comisiones`.
- Penalizaciones: `/informes/penalizaciones-financiacion`.

```bash
php artisan salesforce:sync-opportunities --all-history
php artisan salesforce:sync-commercial-reviews --all
php artisan salesforce:sync-tasaciones --all
```

Los reprocesados de datos operativos no modifican snapshots definitivos salvo
reapertura autorizada.

### Plan de Contact Center desde septiembre de 2026

Desde `2026-09`, la evidencia de citas es fuente económica del plan de Contact
Center. El mes anterior conserva su cálculo legado.
Cada sync terminado reemplaza únicamente la evidencia de su intervalo tras
completar toda la lectura Salesforce; un fallo parcial conserva la evidencia
anterior. Un Product2 enlazado por más de una Opportunity se marca como
`DUPLICATE_PRODUCT2_LINK`, con prioridad sobre fecha y estado.

Para un miembro vigente del roster, las citas proceden de `salesforce_leads`,
alimentado por la ejecución `report_sync_runs.dataset = leads_dashboard`, y
se filtran por `appointment_setter_id`, `appointment_capture_date` dentro de
`[from, to)`, y al menos una de las marcas `appointment_call` o
`appointment_store`. Solo cuentan Leads con `is_deleted = false` y sin
`salesforce_master_record_id`; se deduplican por `salesforce_id`, por lo que un
Lead marcado simultáneamente como cita telefónica y de tienda no duplica el
hecho. La sincronización debe conservar todos los campos de cita y registrar
explícitamente `appointment_fields_available = true`; los runs históricos sin
ese indicador y las queries degradadas quedan bloqueados hasta ejecutar una
nueva sincronización, aunque existan filas locales. Un Lead sin marca de cita es una
ausencia verificada y produce cero, no un importe ficticio. Reservas y entregas
proceden de `salesforce_opportunities` por el mismo User ID y,
respectivamente, `reservation_date` y `cv_signed_date`. Cada hecho usa el mes
natural de su propia fecha de evento y debe caer en alguno de los tramos
vigentes del roster. El detalle de pantalla y snapshot conserva IDs, fechas y
la colección de vigencias reales; no reduce un mes a un único tramo ficticio.
Los eventos se auditan como `USER_NOT_IN_ROSTER` o
`EVENT_OUTSIDE_ROSTER_EFFECTIVE_RANGE`, con tipo, User ID, referencia y fecha.
`Product2` y sus
reconciliaciones son sólo contraste informativo: no recalculan ni excluyen una
entrega económica de Opportunity.

La conversión es `reservas * 100 >= citas * umbral`, con comparaciones enteras
y al menos una cita. El umbral es 5 % si el primer día del mes es anterior al
tercer aniversario mensual de `SalesforceUser.created_date`, o 7 % en caso
contrario. Si falta el User local o su `CreatedDate`, la fila es no certificable.
Al superar la conversión, las entregas pagan progresivamente 10 EUR (1--9),
15 EUR (10--20) y 20 EUR (21+); si no la superan, el incentivo es 0 EUR.

El objetivo entero positivo `company_delivery_target` se configura para cada
mes y no tiene default. Las entregas de compañía son las de
`EligibleDeliveryOpportunityQuery`, deduplicadas por `salesforce_id`. Con el
objetivo ausente, el bonus, el total final y la certificación quedan en nulo/no
certificable, nunca en cero calculado. Con conversión superada, el bonus es
0 EUR por debajo del objetivo, 50 EUR desde 100 % hasta menos de 105 %, 80 EUR
desde 105 % hasta 110 % inclusive y 150 EUR por encima de 110 %.

El bloque Responsable Contact Center muestra a Vanesa German Bielsa sobre el
mismo objetivo y universo de compañía, sin referencia al año anterior: menos de
90 % paga 0 EUR; de 90 % a menos de 100 %, 350 EUR; desde 100 %, 500 EUR más
5 EUR por cada entrega que exceda el objetivo. Los porcentajes se redondean
sólo para presentar. Su certificación requiere exclusivamente la cobertura de
`salesforce_opportunities` y el objetivo mensual; no depende de evidencia de
citas, reservas, conversión, `SalesforceUser` ni roster. Por ello el dashboard
puede seguir no certificable para agentes mientras el bloque de Vanesa sí lo es.
Si falta esa cobertura de Opportunities, o falta el objetivo, los importes de
Vanesa dependientes de entregas (`base_amount`, adicional y total) quedan en
`null`; no se presenta un cálculo parcial como cero válido.

Desde septiembre, el cierre Contact Center exige los componentes `appointments`
y `sales`. Al preparar se captura un candidato con `contact_center` completo
(plan, mes, incidencias, advertencias, diagnóstico, filas, Responsable e
incidencias globales) y `formula_settings`. El objetivo congelado se toma del
mismo payload que calculó las filas, no de una segunda lectura. La aprobación
no consulta fuentes vivas: rechaza un candidato si hay una fila exigible no
certificable o con total `null`, si el Responsable no es certificable o si el
objetivo congelado no es entero positivo y no coincide con el utilizado por las
filas. Un cero económico certificado sigue siendo un cero válido.

Un definitivo reutiliza exclusivamente su snapshot tanto en el dashboard como
en el XLSX. La reapertura conserva la versión definitiva anterior y permite
preparar/aprobar una versión posterior con sus propios datos y settings; no
reescribe snapshots históricos. Desde septiembre, el XLSX incorpora una hoja
resumen de Contact Center (identidad Salesforce, CreatedDate, citas, reservas, entregas, umbral, hechos,
tramos, objetivo, importes, certificación e incidencias) y una hoja de
Responsable basada en el objetivo mensual, sin columnas de referencia anual.
El detalle por Lead queda en la pantalla y en el snapshot, no en una hoja XLSX
separada.
Sin definitivo, la exportación exige cálculo live certificable y devuelve HTTP
409 con un mensaje controlado si no lo hay. Un snapshot definitivo malformado
o económicamente no certificable también devuelve ese 409; nunca se sustituye
silenciosamente por datos vivos. Julio y agosto mantienen el dashboard,
componentes, snapshots y formato XLSX legacy.
El plan roster desde septiembre no consume la réplica manual de citas creada
por `2026_10_30_150000_create_commercial_commission_delivery_evidence_tables.php`;
consume `salesforce_leads` y el run `leads_dashboard` descritos arriba. La
réplica manual sigue disponible para auditoría histórica y para los comandos
acotados de evidencia, pero no demuestra por sí sola la readiness económica del
plan roster. La migración crea tres réplicas locales separadas de hechos de
auditoría:

- `commercial_commission_appointment_evidences` conserva, por `Interes__c.Id`,
  el captador de cita, su nombre, `IN_Fecha_Captador_de_Cita__c`, la última
  modificación Salesforce, payload y corte de sincronización. Su consulta se
  acota por la fecha de captación con intervalo `[from, to)` y no sustituye la
  fuente `salesforce_leads` del plan roster.
- `commercial_commission_product_delivery_evidences` conserva, por `Product2.Id`,
  estado, `Fecha_entregado__c`, matrícula, última modificación, payload y corte.
  La carga incluye tanto Product2 con fecha de entrega en `[from, to)` como los
  IDs referidos por Opportunities locales con CV firmada en ese intervalo; no
  modifica `salesforce_vehicles`.
- `commercial_commission_delivery_reconciliations` guarda por período la
  comparación de esas evidencias contra Opportunities CV firmadas, con IDs,
  fechas, estado y clasificación `MATCH`, `OPPORTUNITY_ONLY`, `PRODUCT2_ONLY`,
  `DATE_MISMATCH`, `STATE_MISMATCH` o `DUPLICATE_PRODUCT2_LINK`. Esta última
  prevalece cuando más de una Opportunity CV firmada del período referencia el
  mismo Product2, antes de evaluar fecha o estado.

La migración
`2026_10_30_151000_add_sync_token_to_commercial_commission_evidence_tables.php`
añade un UUID `sync_token` por ejecución a las dos tablas de evidencia. Tras
leer y persistir íntegramente el intervalo, cada sincronización elimina sólo las
filas de ese intervalo no vistas por su token; si una lectura o persistencia
falla parcialmente, no se ejecuta esa limpieza. En Product2, la limpieza
conserva además los IDs aún requeridos por Opportunities CV firmadas del
período, aunque su fecha de entrega quede fuera del intervalo.

Las ejecuciones son manuales y requieren `--from=YYYY-MM-DD` y
`--to=YYYY-MM-DD` (fin exclusivo):

```bash
php artisan salesforce:sync-commercial-commission-appointments --from=YYYY-MM-DD --to=YYYY-MM-DD
php artisan salesforce:sync-commercial-commission-product-deliveries --from=YYYY-MM-DD --to=YYYY-MM-DD
```

Ambas registran su ejecución en `report_sync_runs`; no hay scheduler, escritura
en Salesforce, publicación/recuperación de generaciones de Interests ni cambio
en snapshots o XLSX. Desde `2026-09`, el dashboard requiere una ejecución
completada de `leads_dashboard` que cubra el mes seleccionado y conserve los
campos de cita, además de una ejecución completada de
`salesforce_opportunities`. La falta de cobertura o una query de Leads
degradada bloquea la certificación; un resultado de cero con cobertura válida
se conserva como cero. Las conciliaciones son evidencia de revisión y no
certifican ni recalculan una comisión por sí solas.

Procedimiento posterior al despliegue para octubre: tras autorización, ejecutar
`salesforce:sync-monthly-commercial --from=2026-10-01 --to=2026-11-01` y
comprobar en `report_sync_runs` que
`leads_dashboard` y `salesforce_opportunities` tienen runs `completed` que
cubren el intervalo. Confirmar en los stats de Leads que los campos de cita no
se degradaron, revisar filas, exclusiones de eliminados/fusionados, incidencias
y Responsable, configurar el objetivo mensual positivo, y solo entonces
preparar y aprobar con un rol autorizado. La réplica manual de
`commercial_commission_appointment_evidence` no sustituye esta comprobación.
Ninguno de estos pasos acredita por sí mismo nóminas ni comisiones pagadas:
requieren conciliación externa.

Archivos principales:

- `app/Services/Reports/CommercialCommissions/CommissionMonthResolver.php`;
- `app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php`;
- `app/Services/Reports/CommercialCommissions/CommercialCommissionClosureService.php`;
- `app/Services/Reports/CommercialCommissions/AreaRestrictedCommissionScope.php`;
- servicios de Call Center, Contact Center, Área Manager y Financieros.
# Cambios efectivos desde julio de 2026

- La meta de entregas de Delegaciones es la misma configurada para la delegación en Area Manager. Solo se comparte el objetivo; las entregas reales mantienen sus reglas independientes.
- Los seis bloques tienen cierres y snapshots independientes.
- Históricamente, Call Center y Contact Center detallados eran exclusivos de Administrador y Dirección solo recibía un resumen sin detalle. Desde el hotfix del 2026-11-27, Dirección puede abrir las pestañas/detalles de ambos bloques; no recibe por ello acciones administrativas adicionales.
- En los contratos históricos, el jefe de tienda procede de `Delegacion__c.DEL_BUS_Jefe_Tienda__c` (lookup a `User`). La comisión mensual completa se atribuye al último responsable verificable del mes, sin prorrateo; las rotaciones generan alertas no bloqueantes. El plan `october_2026` de Delegaciones añade la exigencia de cobertura continua verificada descrita abajo.
- Si Salesforce no aporta evidencia histórica suficiente, el informe muestra el histórico como no verificable y no inventa una asignación pasada.
- Un mes es verificable únicamente cuando existe cobertura continua. Para julio, una confirmación real puede registrarse con `php artisan commissions:record-delegation-manager-evidence <delegation-id> "<delegación>" <manager-id> "<jefe>" 2026-07 --source=<fuente> --reference=<ticket-o-documento> --recorded-by=<responsable>`.
- Financieros, Call Center y Contact Center disponen de cierre únicamente desde julio de 2026. Los filtros contractuales de Call Center son visuales y nunca alteran el snapshot mensual canónico.
- La tabla `salesforce_delegation_manager_history` se evoluciona mediante la migración incremental `2026_08_28_100000_add_coverage_metadata_to_salesforce_delegation_manager_history_table`. Hasta ejecutarla, el informe degrada el responsable a histórico no verificable sin impedir la carga.
- Dirección aprueba desde una superficie consolidada de scopes. Los importes definitivos proceden del snapshot; para scopes navegables pendientes se abre primero su pestaña canónica y Call/Contact se proyectan sin detalle.

### Acceso vigente de Dirección a Call Center y Contact Center

`ReportUserAccess::canViewCallContactCommissionDetails()` permite a
Administrador y Dirección abrir las pestañas `call-center` y `contact-center`
del informe. El cambio afecta al contrato de presentación y acceso a detalle,
no a la fórmula económica, el universo, el readiness, los cierres, las
exportaciones, la auditoría ni las acciones de preparación/aprobación/reapertura.
Dirección sigue sin recibir diagnóstico o sincronización administrativa desde
esta apertura. Los tests de regresión comprueban ambas pestañas, que la pestaña
solicitada queda activa y que no aparece el estado visual de bloqueado.

## Preparación y evidencia de responsables

- Administración prepara cada bloque después de validaciones automáticas en servidor. No existen confirmaciones manuales de fuentes en el formulario. Dirección aprueba exactamente el snapshot candidato preparado; la aprobación no recalcula el mes.
- `Resena__c` es la fuente de reseñas comerciales del contrato histórico. El
  plan de jefes de tienda desde octubre usa el endpoint interno de Google
  Reviews y su caché; disponibilidad y freshness se comprueban de forma
  independiente.
- El responsable al cierre solo se publica como verificado cuando existe una evidencia con `history_verified` que cubre el último instante del mes. Para el resultado operativo, `DelegationManagerHistoryResolver` puede exponer además un candidato histórico único o la última observación actual inequívoca, siempre marcada provisional y sin promover `history_verified`. En el plan `october_2026`, una fila de cierre verificada mantiene la identidad económica aunque la cobertura de rotaciones sea `partial`; la alerta de rotación queda para auditoría y no bloquea por sí sola la preparación. El roster estricto, las fuentes económicas y la ausencia de incidencias globales siguen siendo necesarios para un resultado certificable/definitivo.
- Backfill unitario en validación: `php artisan commissions:record-delegation-manager-evidence <delegation-id> "<delegación>" <manager-id> "<jefe>" 2026-07 --source=it_confirmation --reference=<referencia> --recorded-by=<usuario> --evidence-type=month_end --dry-run`.
- Backfill por lote: `php artisan commissions:import-delegation-manager-evidence <csv> --dry-run`. El CSV requiere `delegation_id,delegation_name,manager_id,manager_name,month,source,reference,recorded_by,evidence_type`. No usar `full_month` salvo evidencia real de cobertura completa.

#### Contrato de responsables de noviembre de 2026

El listado mensual autorizado se conserva fuera del repositorio y no se
hardcodea en servicios ni en documentación. El contrato estructural
`store-manager-2026-11` valida 34 filas de `2026-11`, 30 evidencias
`month_end`, 4 `provisional_month_end`, 26 responsables Salesforce distintos,
IDs de delegación no duplicados y `source=it_confirmation`. El contrato no
incluye Badajoz: su identidad, responsable, operaciones y evidencias se
mantienen sin cambios. `provisional_month_end` solo está autorizado para
noviembre de 2026.

`month_end` selecciona el responsable confirmado al cierre para la atribución
operativa, pero conserva `history_verified=false` cuando no acredita todo el
mes. `provisional_month_end` se selecciona como asignación operativa
provisional. Ninguno de los dos tipos fabrica cobertura histórica, habilita una
exención ficticia ni permite certificar un cierre; `full_month` sigue siendo el
único tipo de este importador que acredita cobertura mensual completa.

El procedimiento autorizado, siempre sobre una réplica/local de trabajo y con
el CSV recibido fuera de Git, es:

1. Sustituir `REEMPLAZAR_POR_RESPONSABLE` en una copia controlada por la
   identidad real del operador. No persistir esa copia ni sus datos productivos
   en el repositorio.
2. Ejecutar el dry-run, que no escribe y muestra por fila la asignación
   anterior, la nueva, el tipo de evidencia y si se trata de alta, sustitución,
   conservación o conflicto:

   ```text
   php artisan commissions:import-delegation-manager-evidence <csv> --contract=store-manager-2026-11 --dry-run
   ```

   Deben revisarse las 34 filas, el reparto 30/4, los 26 IDs distintos, la
   ausencia de duplicados, la ausencia de Badajoz y cualquier periodo protegido
   por cierre definitivo. Un error cancela el lote completo.
3. Solo tras la revisión independiente del dry-run y autorización explícita,
   ejecutar la misma orden sin `--dry-run`. La persistencia es transaccional,
   idempotente por delegación/mes/tipo, no llama a Salesforce y rechaza el lote
   si el periodo tiene un cierre definitivo.
4. Validar en lectura después de la persistencia:

   ```text
   php artisan commissions:diagnose-store-manager 2026-11 --global-incidents
   ```

   El JSON debe permitir contrastar cada responsable, `history_status`,
   `closing_status`, `closing_evidence_type`, procedencia operativa,
   provisionalidad, incidencias y estado del cierre. Deben conservarse las
   operaciones físicas y objetivos existentes, Badajoz sin cambios, Málaga
   Santa Bárbara como identidad independiente y cualquier cierre/snapshot
   definitivo intacto. Este diagnóstico es read-only; no sustituye la
   aprobación ni ejecuta sincronizaciones.

### Interacción compacta de preparación, aprobación y Contact Center

Las tablas de Comisiones se presentan sin reservar altura cuando el contenido es
corto y conservan desplazamiento en los listados extensos. Los controles de
preparación, aprobación y selección de detalle reducen espaciado visual, sin
alterar las acciones disponibles, el orden de aprobación ni los datos que se
preparan o se certifican. Esta presentación no sustituye las validaciones de
servidor ni habilita cierres, reaperturas o aprobaciones adicionales.

Desde el plan de roster de Contact Center de `2026-09`, la tabla resumen sigue
mostrando las mismas filas, importes, certificación e incidencias. El detalle
permite buscar por nombre visible o Salesforce User ID y mantiene visible un
único agente seleccionado; sus pestañas locales muestran Citas, Reservas y
Entregas. Una búsqueda sin coincidencias comunica el estado vacío y una lista
sin datos imputables conserva su mensaje de ausencia. El selector solo cambia
la presentación ya entregada por el dashboard: no realiza consultas, no cambia
la identidad Salesforce, el roster, filtros, cálculos, readiness ni el
snapshot, y no expone campos adicionales.

## Evidencia operacional de reseñas (2026-10-15)

OPS-1 programa salesforce:sync-commercial-reviews --months=2 a las 02:20
Europe/Madrid, sin fresh y con withoutOverlapping(120), auditoría y reserva común.
El dataset commercial_reviews conserva su contrato. La readiness sigue exigiendo
cobertura del mes, completed/completed_at y frescura de 48 h por defecto; una
ejecución operacional correcta no sustituye esas comprobaciones.

La preparación automática del mes anterior el día 15 continúa pendiente en
COMM-CLOSE-SCHEDULE. Preparará candidatos; no aprobará cierres automáticamente.
No cambian fórmulas, permisos de aprobación ni UX de Comisiones en OPS-1.

## Aprobadores económicos por scope (2026-10-19)

Administración → Permisos por informe permite elegir un ReportUser activo para cada uno de los seis scopes: Comerciales, Delegaciones, Area Manager, Financieros, Call Center y Contact Center. La selección usa el ID interno; no crea usuarios ni depende de nombres o correos. El mismo usuario puede aprobar varios scopes.

La migración aditiva 2026_10_19_120000_create_commercial_commission_approvers crea seis filas únicas en commercial_commission_approvers y un registro separado commercial_commission_approver_events. configured_at nulo significa que el scope nunca fue asignado: conserva inicialmente aprobación por Administrador/Dirección. Tras la primera asignación solo aprueba el usuario asignado y activo, incluso frente a Administrador/Dirección. Si se elimina el usuario, la FK queda a NULL y configured_at se conserva: el scope queda bloqueado. No se permite vaciar una asignación para recuperar legacy; Administración debe seleccionar otro usuario activo.

Cada cambio se guarda en una transacción con scope, IDs anterior/nuevo, actor y fecha. Los IDs de auditoría también se conservan en contexto JSON sin PII aunque posteriormente se elimine un usuario. La asignación actual usa FK con nullOnDelete. Las actualizaciones y aprobaciones bloquean la fila del scope; la aprobación verifica al actor activo dentro de la transacción.

La autorización central ReportUserAccess::canApproveCommissionClosure valida el scope en backend; la configuración se carga una vez por request. El resumen de aprobación consulta únicamente snapshots de scopes autorizados y no construye dashboards adicionales. El rol Financiero mantiene exclusivamente la pestaña Financieros. La asignación no concede acceso general al informe, preparación, reapertura, ajustes, fórmulas, penalizaciones ni administración: esos accesos conservan sus reglas anteriores. El auditor puede aprobar mediante el resumen solo los scopes que tenga asignados. Como excepción acotada para revisar lo que va a aprobar, un `commission_auditor` asignado activamente a `financials` recibe el detalle financiero completo únicamente cuando el scope seleccionado es `financials`; la autorización se revalida en servidor y no se deriva de la query.

Ese detalle reutiliza el dashboard ya resuelto por la proyección de auditoría: candidato en `pending_approval`, definitivo en `definitive` y cálculo live en `provisional`/`reopened`. Por tanto no construye una segunda fotografía ni mezcla el snapshot histórico con datos vivos. La vista financiera compartida fuerza `canSeeSyncDiagnostics=false`; siguen denegados conciliación interna, acciones administrativas, reapertura y exportaciones.

La aprobación sigue exigiendo pending_approval, mes natural terminado, scope disponible para ese mes y snapshot candidato existente. Conserva snapshot_version, approved_by real y evento approved; no recalcula importes. No se modifican fórmulas, universos ni cierres históricos.

Operación tras despliegue autorizado: ejecutar php artisan migrate en el entorno correspondiente antes de servir el código y seleccionar el usuario existente activo en Administración. No se requiere variable de entorno ni backfill. Esta tarea no ejecuta migraciones ni cambios de datos en producción.

### Hardening de aprobadores (2026-10-19)

Administración utiliza el mismo resumen de aprobación del snapshot preparado que los demás aprobadores. Solo aparece una acción de aprobación por scope pendiente autorizado. La tabla de preparación conserva preparación y reapertura, sin duplicar la acción de aprobación. La reapertura excepcional aparece tanto para un candidato pendiente como para un definitivo. Un administrador no puede aprobar scopes asignados a otro usuario; conserva su política original de reapertura, también para esos scopes. Dirección dispone de la misma reapertura en su superficie consolidada; un aprobador asignado sin esos roles no la recibe.

El formulario marca expresamente los scopes bloqueados por aprobador inactivo/eliminado o configuración inválida, muestra el error junto a su selector e identifica la pestaña que requiere intervención. Es necesario seleccionar un usuario activo para sustituir la asignación; no hay sustituciones automáticas. Guardar una asignación vigente sin cambios conserva su fecha y no crea auditoría adicional. Los seis scopes se validan y guardan como una unidad: cualquier error revierte todos los cambios y sus eventos de asignación.

La ausencia de una fila de configuración o una fila incoherente no habilita legacy: se deniega la aprobación. Solo una fila inicial válida, sin usuario y sin configured_at, permite la política original. Una configuración incompleta impide guardar el conjunto hasta corregir su integridad; el formulario no recrea silenciosamente filas faltantes. Asignar el mismo usuario activo a una fila incoherente con ID pero sin configured_at formaliza la asignación explícita y deja auditoría.

La asignación tampoco concede acceso al informe si el rol no lo permite. Financiero conserva su pestaña Financieros y los controles administrativos siguen separados. La autorización del POST se revalida dentro de la transacción.

Orden de bloqueos: fila(s) de configuración por ID, usuarios implicados por ID y, para aprobación, cierre económico. El bloqueo de configuración se mantiene hasta el commit del cierre. Los controladores pueden repetir hasta tres veces la transacción completa ante deadlocks detectados por Laravel; los intentos abortados no conservan eventos ni cambios parciales. No se modifican algoritmos de preparación ni cálculos.

## PR #92 — alcance compartido de reconciliación Interest

`SalesforceOpportunityInterestReconciliationService` lee presencia Interest y
F2 desde la generación publicada; deja de depender del último intento F2 y la
tabla viva. El cambio afecta la evidencia compartida de relaciones, sin cambiar
las fórmulas, coeficientes, fechas pivote, pestañas ni cierres de Comisiones.
No certifica retroactivamente snapshots económicos. El alcance conservador del
mapa documental incluye este informe por la fuente Opportunity compartida;
no se ha detectado en el diff una nueva fórmula KPI de Comisiones.
[Contrato y pendientes de regresión](salesforce-interest-generations.md).

### Recuperación diagnóstica progresiva de Interests (2026-11-03)

La recuperación diagnóstica por períodos de Interests no altera fórmulas,
cierres, filtros, universos ni resultados oficiales de Comisiones. Las
diferencias y la vista provisional permanecen aisladas; una fuente no
certificada no puede alimentar este informe ni sustituir la generación Interest
publicada.

## Plan de jefes de tienda desde octubre de 2026 — cálculo provisional

Desde `2026-10-01`, la pestaña **Delegaciones** usa una fila específica del
plan `october_2026`. Los objetivos deben existir en
`store_manager_commission_targets`; desde noviembre de 2026, un mes sin filas
propias materializa la cadena heredada antes de presentar sus filas o usarla
como evidencia de cierre.

`ImportStoreManagerCommissionTargets` valida en dry-run o escribe explícitamente
el CSV de octubre, con 34 tiendas y totales esperados de 907 entregas y 499
compras. Para preparar o aprobar octubre, `StoreManagerCommissionTargetService`
lee además la referencia aprobada controlada por el repositorio, independiente
de la tabla mutable: debe existir y ser válida, conservar un SHA-256 y una
etiqueta no vacíos, mantener exactamente 34 tiendas y los totales 907/499, y
cada fila debe repetir exactamente ese SHA-256 y etiqueta. Los objetivos
persistidos y los objetivos congelados en el snapshot deben coincidir con esa
referencia canónica; si falta o no coincide, el flujo falla cerrado y no usa la
tabla persistida como sustituto. La fuente del CSV no es Salesforce y su
procedencia empresarial sigue siendo evidencia administrativa; el comando
persiste hash, etiqueta y un evento de importación sin actor humano de sesión.
Esta revisión tampoco realizó una consulta productiva.

El dry-run continúa limitado a validar el fichero y no se bloquea por un cierre
de Delegaciones definitivo, porque no escribe objetivos ni modifica el cierre.
Con `--write`, el importador toma el cierre de Delegaciones del mes bajo bloqueo
dentro de la misma transacción: un estado `definitive` rechaza la operación;
`reopened`, `provisional`, la ausencia de fila y los demás estados no definitivos
permiten el `upsert` idempotente. Si el estado es `pending_approval`, debe existir
el snapshot de la versión indicada por el cierre y sus objetivos congelados deben
coincidir exactamente con la entrada entrante, incluida la clave normalizada,
zona, nombre, cantidades, SHA-256 y etiqueta de fuente; si falta el snapshot o
hay cualquier diferencia, se rechaza la escritura para no dejar obsoleto el
candidato. El cierre financiero es independiente de esta guarda de Delegaciones.
`StoreManagerCommissionTargetImportTest` cubre dry-run con cierre definitivo,
reapertura con financieros definitivos, rechazo definitivo, rechazo de candidato
incompatible e idempotencia conservando los campos de auditoría.

### Herencia mensual y edición administrativa (2026-11-27)

`StoreManagerCommissionTargetService::materializeForMonth()` resuelve los
objetivos desde la primera referencia persistida disponible a partir de octubre
y recorre como máximo 120 meses. Para cada mes solo inserta las claves de tienda
que faltan; conserva cualquier valor propio ya existente y permite que una
modificación administrativa de noviembre sea la fuente de diciembre y de los
meses siguientes. La operación se ejecuta en una transacción, bloquea las filas
de objetivos y utiliza la clave única `(month, store_key)` junto con
`insertOrIgnore()` para tolerar inicializaciones concurrentes sin sobrescribir
objetivos. La excepción `admin_not_applicable` de Málaga Santa Bárbara para
noviembre se excluye expresamente de la cadena: no se convierte en objetivo de
diciembre sin una nueva confirmación administrativa. Una segunda lectura no
vuelve a escribir un conjunto completo.

La materialización se activa desde la lectura normal de **Coeficientes** y desde
el cálculo de la pestaña **Delegaciones**; no requiere un comando mensual. Los
meses `pending_approval` y `definitive` no se completan automáticamente. Un mes
`reopened` puede recibir la herencia, pero la edición vuelve a comprobar el
cierre de Delegaciones dentro de la transacción antes de escribir. El cierre de
Financieros sigue siendo independiente. Si no existe una referencia válida, la
lectura permanece sin objetivos y la readiness bloquea la evidencia económica.

La sección separada **Objetivos de jefes de tienda** de Coeficientes solo está
disponible para administradores autorizados. El cliente envía exclusivamente
los dos enteros por `store_key`; zona, nombre, identidad y procedencia se toman
de la base de datos y se validan en backend. Octubre permanece de solo lectura.
Los cambios modifican únicamente las filas alteradas, se marcan como
`admin_override` y no tocan fórmulas, objetivos de Area Manager, el plan
histórico de Delegaciones, cierres ni snapshots.

La alta administrativa de Málaga Santa Bárbara desde noviembre puede usar
`0/0` como autorización transitoria. Se conserva como
`source_type=admin_not_applicable` y `target_status=not_applicable`, permite
resolver y contar compras físicas de la tienda, pero no se hereda a diciembre;
la ausencia de confirmación de diciembre deja la fila fuera, no crea una meta
cero por defecto.

La migración aditiva añade `source_type`, `source_month` y `modified_by` a
`store_manager_commission_targets`, además de
`store_manager_commission_target_events`. Cada importación, herencia o cambio
administrativo conserva una operación, valores anteriores/nuevos y, cuando
corresponde, usuario y mes de procedencia. Una herencia se identifica siempre
como tal y no se presenta como el CSV original de octubre.

Las regresiones focalizadas están en
`StoreManagerCommissionTargetInheritanceTest` y cubren octubre 34/907/499,
cadena octubre→noviembre→diciembre, exclusión de la alta transitoria de Santa
Bárbara, modificaciones hacia adelante sin alterar octubre, materialización
parcial e idempotente, protección de meses
definitivos/pending, edición administrativa, 403 para Dirección y auditoría.
La concurrencia se protege mediante bloqueo transaccional y la clave única;
debe confirmarse en CI/MariaDB. La suite PHP y Pint deben ejecutarse en el entorno que disponga de
PHP; esta revisión local solo pudo ejecutar `npm run build` y
`git diff --check` porque PHP no está disponible en el PATH.

### Trazabilidad de fuentes y universo

La réplica local de `Opportunity` se alimenta mediante
`SalesforceOpportunitySyncService::saveRecord()`: `Fecha_firma_contrato__c`
→ `cv_signed_date`, `OPO_CAS_Contrato_CV_firmado__c` → `cv_signed`,
`RecordType.Name` → `record_type_name`, `StageName` → `stage_name`,
`OwnerId` → `owner_id`,
`Tienda_de_entrega__c` → `delivery_store`,
`OPP_BUS_Tasacion__c` → `purchase_appraisal_id`,
`OPP_BUS_Tasacion__r.TAS_BUS_Delegacion_de_compra__c` →
`purchase_delegation_id`, `Delegacion_de_la_tasacion__c` →
`purchase_delegation_name`, `Entrega_Compartida__c` → `shared_delivery_id`,
`Garant_a_Total__c` → `garantia_total` y `Comisi_n_Financiera__c` →
`financial_commission`. El dashboard usa estas columnas locales y no consulta
Salesforce durante el render.

Las entregas usan `EligibleDeliveryOpportunityQuery::forPeriod()` en el
intervalo `[inicio del mes, inicio del mes siguiente)`, por
`cv_signed_date`, con contrato firmado, etapa distinta de `Cerrada Perdida` y
tipo `Venta`/`Cambio` o nombre que contenga `Facilitea`. Esta consulta física
compartida no filtra por propietario activo, delegación, zona ni gestión de
venta. La
atribución de la pestaña resuelve `delivery_store` con los alias contextuales
del plan; una tienda vacía, ambigua o una tienda no vacía que no coincida con
un objetivo genera una incidencia global de fuente en cualquier mes activo del
plan. Queda fuera del agrupado de las filas autorizadas, bloquea la
certificación del conjunto y no se duplica como incidencia local de cada fila.
El diagnóstico `commissions:reconcile-store-manager-deliveries YYYY-MM` expone
la evidencia disponible por Opportunity, incluidos `owner_delegation` y
`report_owner_delegation`, pero esos campos no son fallback.

El universo económico se obtiene separadamente mediante
`monthlyOpportunities()`: contrato firmado, fecha de firma del mes, etapa no
perdida, tipos `Venta`/`Cambio`/`Tasacion` y el filtro de gestión de venta
configurado. En el plan de jefes de tienda no se descarta de entrada al
propietario por su estado activo actual: las operaciones con `owner_id` se
deduplican por `salesforce_id`, se conservan para conciliación histórica y se
clasifican después como equipo atribuido, propietario no elegible, identidad
desconocida, pertenencia económica desconocida o revisión manual de traslado,
según la evidencia disponible. Por ello una operación cuyo `delivery_store`
resuelva otra tienda mantiene su financiación y garantía en el equipo económico
de `OwnerId`; la entrega física solo afecta al volumen de la tienda. Una
operación materialmente pendiente no puede completar ni certificar el resultado
afectado, pero un propietario confirmado como no elegible no se inventa como
miembro económico ni bloquea por sí solo la tienda física.

Las compras de Tasación/Cambio usan `cv_signed_date` en el mismo intervalo,
contrato firmado y etapa distinta de `Cerrada Perdida`. Requieren los tres
campos de atribución física. El resolutor usa primero un ID físico confirmado.
Sin ID confirmado, un ID Salesforce no catalogado solo permite el nombre
histórico normalizado cuando no corresponde a uno de los cuatro alias
confirmados y coincide con una clave autorizada del mes; un ID legacy conserva
el fallback contextual histórico. Así se detecta también la contradicción
explícita entre un ID confirmado y el alias de otra tienda confirmada. La misma
tasación se deduplica por `purchase_appraisal_id`. Identidades físicas distintas
para una tasación son conflicto; una identidad ambigua/no resoluble, una
tasación firmada en más de un mes o una tienda que no sea objetivo generan una
incidencia y retiran esa compra del conteo. El dashboard y el diagnóstico
read-only comparten `resolvePurchaseAttributions()` y el dashboard expone en
`diagnostics.store_manager_purchase_reconciliation` los mismos recuentos por
tienda y `unresolved_evidence`. No se usa `delivery_store` como fallback.

El equipo se separa de las operaciones. La adscripción histórica se lee de
`store_manager_commission_roster_members`, con identidad Salesforce, periodo,
cobertura, procedencia, referencia y verificación. La evidencia puede ser
manual o automática desde `commercial_delegation_snapshots`; ambas se
conservan por `source` para auditoría. La resolución operativa añade, sin
mutar la evidencia, observaciones con identidad válida y usuarios locales
activos con perfil comercial o `commission_appraiser` y delegación actual
coincidente. Estas adscripciones pueden alimentar un resultado operativo
provisional; solo la adscripción histórica estrictamente verificada permite el
resultado certificable. Un miembro acreditado sin entregas conserva su fila con
incentivos de volumen cero.

Una entrega compartida se cuenta una sola vez en el volumen físico de la
tienda. La fila separa `deliveries_count`, `individual_deliveries_count` y
`shared_deliveries_count`; la operación compartida puede aparecer en el
desglose informativo del propietario y del participante. Si el participante
procede de otra delegación, queda fuera del `team_components` económico de la
tienda física, no genera allí incentivo, penalización ni bloqueo, y conserva su
propia identidad/delegación económica para las reglas que no forman parte de
este cambio. Si la adscripción del participante no puede resolverse, se marca
incertidumbre y tampoco se aplica penalización. En la economía del propietario,
una compartida se suma una sola vez: el propietario recibe el 100 % de
`financial_commission` y `garantia_total`, el secundario recibe 0 EUR y no entra
en el equipo económico de la tienda física, incluso cuando la tienda física y
la delegación económica del propietario difieren.

La vigencia estricta del roster se aplica a cada operación por `cv_signed_date`
dentro del intervalo semiabierto `[coverage_from, coverage_to)`, y requiere
`history_verified=true`. La evaluación operativa puede usar la misma cobertura
cuando la observación es provisional y trata una asignación actual explícita
como evidencia operativa para el mes; ninguna de las dos vías certifica el
histórico cerrado. Una operación fuera de la vigencia operativa deja el
componente económico pendiente. Las coberturas solapadas o contradictorias y
las identidades inválidas no se resuelven por el propietario de la Opportunity
ni por una adscripción no coincidente.

La evidencia manual se puede validar e importar mediante
`commissions:import-store-manager-roster <file>`, con las cabeceras
`month,delegation_name,salesforce_user_id,member_name,coverage_from,coverage_to,source,evidence_reference,recorded_by,history_verified`.
Por defecto el comando valida y no escribe; `--dry-run` hace explícito ese
modo y `--apply` habilita la persistencia atómica. `--imported-by` es obligatorio
con `--apply` y se conserva como actor de importación, separado de
`recorded_by`. La validación limita `source` a las procedencias admitidas,
exige identidad local no ambigua, cobertura que intersecte el mes, referencia y
actor, normaliza la delegación, rechaza duplicados y solapamientos de cobertura
del mismo usuario y no permite modificar un periodo con cierre definitivo. Una
fila ya existente solo se acepta si coincide exactamente; no se sobrescribe
silenciosamente.

La ruta automática se ejecuta después de usuarios y snapshots dentro de
`salesforce:sync-monthly-commercial`; reconstruye solo los meses que intersectan
`--from/--to` o la ventana incremental y escribe con el actor técnico
`service:salesforce-sync-monthly-commercial`. No borra filas por ausencia
incremental, deja abiertas/provisionales las historias incompletas y conserva la
evidencia manual. En esta revisión no hay ejecución productiva ni conciliación
externa autorizada acreditada; los datos reales del roster y las cifras de
noviembre siguen pendientes.

La atribución del responsable procede del histórico local
`salesforce_delegation_manager_history`, resuelto por
`DelegationManagerHistoryResolver`; su evidencia se registra por los comandos
de evidencia existentes y no equivale automáticamente a una historia completa
de Salesforce. Una identidad de responsable verificada queda exenta de la
penalización ordinaria. Para meses anteriores a noviembre, las fechas de
alta/reingreso pueden proceder del contrato histórico `ImportHrEmploymentDates`:
el CSV se valida contra un `SalesforceUser` local, se persiste en
`hr_employment_dates` y exige `--imported-by` en modo escritura. Desde noviembre
la fecha efectiva se descubre en `User` mediante `describe`, se sincroniza a
`salesforce_users` con su API name y procedencia, y no se sustituye por RR. HH.
La excepción literal `User.CreatedDate` solo puede servir para esta antigüedad
de Comisiones cuando está configurada y aprobada; no sustituye el histórico de
responsables, los snapshots ni el roster, ni se usa para reconstruir sus
intervalos.

Para el plan de octubre, el resultado certificable toma como responsable al
cierre una fila con `history_verified` que cubra el último instante del mes.
La cobertura del histórico de rotaciones se conserva como evidencia separada;
una brecha la marca `partial` y genera alerta, pero la identidad de cierre
verificada mantiene la atribución económica mensual. Si no existe cierre
verificado, la resolución operativa puede mostrar un candidato histórico único
o la última observación actual inequívoca, siempre como provisional; la falta de
identidad inequívoca mantiene la fila pendiente.

La financiación individual compara `financial_commission`, persistencia de
`Comisi_n_Financiera__c`, con el mínimo zonal; `importe_financiado` es solo el
capital y no se utiliza para superar ese mínimo. Las zonas desconocidas,
`financial_commission` nula, una garantía cuyo campo no se recuperó o cuyo
mapeo falló y la antigüedad laboral ordinaria no verificable son incidencias
bloqueantes. Un `Garant_a_Total__c` explícitamente nulo en el payload Salesforce
se interpreta como `0,00 EUR` válido únicamente para Store Manager. Desde
octubre, con más de tres meses naturales, cualquier KPI de penalización
cumplido deja la penalización en cero; solo los tres KPI conocidos e incumplidos
aplican una única penalización de 100 EUR. Si no hay KPI cumplido y algún mínimo
es `unknown`, el importe queda pendiente. El jefe seleccionado/verificado, el
tasador y una persona con antigüedad de hasta tres meses quedan exentos; una
fecha futura o evidencia laboral no aprobada no se convierte en exención.
Una transferencia manual válida que pueda cambiar el reparto deja la
penalización pendiente y no duplica el cargo mensual.

Para este plan las reseñas proceden del endpoint interno configurado en
`services.internal_reviews`, no del sincronizador local de `Resena__c` usado
por otros contratos de Comisiones. `CommercialCommissionDelegationReviewsService`
solicita mes `m-y` y ubicación, conserva `reviews_count`, `average_rating`,
`technical_status` y `fetched_at`, y cachea según la configuración vigente.
Una delegación sin ubicación configurada queda en `not_mapped`, diferenciada de
un cero confirmado (`available` con recuento cero y media nula); en el primer
caso no se envía petición al endpoint. El comando
`commissions:refresh-internal-reviews --month=YYYY-MM` fuerza una nueva lectura,
ignora el valor cacheado y vuelve a poblar la caché mediante el mismo servicio.
Sin `--month`, refresca los meses actual y anterior (entre 1 y 12 mediante
`--months`). El catálogo operacional lo registra como
`commercial-commissions-refresh-internal-reviews` a las 02:30
`Europe/Madrid`, con ventana y gracia de 30 minutos, reserva persistente y
permiso manual. `routes/console.php` lo somete a
`OperationalTaskCatalog::isScheduled()`, cuya allowlist procede de
`config/operations.php`/`OPERATIONS_SCHEDULED_TASK_KEYS`: si la variable está
ausente se conserva el calendario del catálogo; una lista explícita debe
incluir esta clave y una lista vacía bloquea nuevas reservas. La invocación
programada usa `operations:run` con los argumentos fijos del catálogo
(`--months=2`); el permiso manual separado no amplía la allowlist del
scheduler. El refresco no modifica cierres ni snapshots.
El payload es válido con cero reseñas y media nula; con reseñas positivas exige
media numérica, y la ruta económica exige además una media entre 0 y 5. Un
recuento cero con media informada, una media fuera de rango o un valor no
numérico dejan el ajuste pendiente. Se conserva la precisión recibida (por
ejemplo, 3,995) y no se redondea antes de comparar: media >= 4 suma 150 EUR,
media inferior a 4 resta 150 EUR y cero reseñas confirmado resta 150 EUR.
Endpoint no configurado, error remoto/transporte o caché caducada también dejan
el ajuste pendiente. En un snapshot candidato, `reviews_count` y
`reviews_average_rating` son campos obligatorios aunque su valor sea cero/nulo;
la aprobación vuelve a calcular el ajuste con el mismo calculador y rechaza el
 snapshot si falta una métrica o si `store_reviews_adjustment` difiere más de
 `0,009` del valor derivado. La media `3,995`, por
ejemplo, conserva su precisión y produce el tramo inferior, no el de `>= 4`.

La aprobación valida el snapshot congelado, no un cálculo vivo: en octubre
exige el plan `october_2026`, 34 filas únicas, objetivos y claves de tienda
congelados y coincidentes con la referencia aprobada, versión vigente, fuente
SHA-256 y etiqueta repetidas por objetivo; en meses posteriores exige el
conjunto autorizado completo del mes, sin imponer la cardinalidad 34. En ambos
casos exige equipo acreditado, responsable de cierre y rotaciones verificadas,
reseñas verificadas con sus métricas congeladas, componentes numéricos,
coherencia entre volumen físico/individual/compartido, subtotales por
Salesforce User ID conciliados y total igual a la suma de incentivos de
entregas, compras, reseñas y equipo. Un estado `calculated` por sí solo no
certifica el cierre. La interfaz muestra los contadores de entregas físicas,
individuales y compartidas, y el desglose de cada usuario con sus entregas
individuales/compartidas y subtotal. La hoja XLSX `Delegaciones` exporta las
mismas columnas, además de roster, miembros, estado e incidencias, y conserva
`Pendiente` cuando un importe no es numérico; no se encontró una exportación
CSV específica del plan nuevo.

La tabla nueva distingue evidencia observada, verificada y provisional: muestra
componentes individuales cuando existe cálculo local, pero marca como
«provisional / no remunerable» cualquier intervalo de adscripción que no sea
`history_verified`. `total_commission_local_provisional` solo se publica cuando
la evidencia local y las entregas del plan están completas; `total_commission`
requiere además que no haya incidencias globales. Ninguno de esos estados
modifica la fórmula, los objetivos o el cierre. La pantalla separa el estado
local del estado global y muestra contadores de miembros verificados,
observados y provisionales. Las incidencias se presentan como un contador
compacto; el botón abre un diálogo accesible con delegación, contador, cierre y
mensajes completos. Un cero no abre diálogo.

La hoja XLSX `Delegaciones` exporta `Roster`, miembros económicos/verificados/
provisionales, participantes externos o sin adscripción, `Desglose equipo`,
`Desglose compartidas`, `Estado visible`, `Estado local`, `Estado global`,
`Subtotal parcial`, `Total operativo`, `Total calculado` o `Total definitivo`
según exista un snapshot aprobado, e incidencias de certificación, económicas,
incertidumbre, pertenencia, exclusiones `CreatedDate`, causas de subtotales y
diagnóstico económico, además de los importes existentes. Los componentes JSON
incluyen la procedencia de cualquier fallback operativo, el estado de los
campos financieros/de garantía y si el intervalo es remunerable; no hay una
exportación CSV específica del plan.
El contador visible de «Miembros verificados» exige cobertura continua
verificada por usuario e intervalo; una evidencia provisional distinta conserva
el estado provisional y el importe operativo no certificable.

Las pruebas de integración cubren el escenario sintético de 630 EUR, el campo
financiero correcto, la exención del jefe, miembros sin entregas, entregas
compartidas, zona desconocida, conflictos de atribución física, tasaciones entre
meses, reseñas inválidas y el rechazo de snapshots inconsistentes. Las
regresiones de gobierno cubren que un cierre no verificado no se muestre como
verificado y que una brecha impida declarar cobertura mensual completa. Las
pruebas de cierre cubren la ausencia de la referencia aprobada de octubre,
métricas de reseñas ausentes, el umbral sin redondeo previo y snapshots válidos
de cero/positivos. El código sí permite preparar y aprobar un candidato cuando
toda la evidencia resulta verificable. Las regresiones de roster automático son
`SalesforceStoreManagerRosterSyncTest`: cierre e idempotencia, promoción de una
observación abierta, hueco sin fallback al propietario actual, transferencia
entre tiendas, ambigüedad `Malga` y coexistencia/conflicto de evidencia manual y
automática. Las demás regresiones de esta iteración cubren el desglose de
reseñas y el catálogo operativo; usan fixtures y `Http::fake`, no evidencia
productiva. En esta revisión no se ejecutó el sincronizador, no se importaron
datos productivos ni se aprobó octubre o noviembre; la evidencia real de roster,
la conciliación de las tasaciones y los datos RR. HH. autorizados siguen
pendientes.

### Revisión de Resumen Ejecutivo mensual — 2026-11-30

El resumen mensual no cambia fórmulas, importes, cierres, snapshots,
autorización ni exportaciones de Comisiones. La resolución operativa de
Call/Contact Center en Intereses se limita a lectura del informe de Intereses y
no altera la evidencia económica de estas pestañas.

### Adenda PR #189 — conciliación económica y normalización de delegaciones

Las excepciones económicas se validan contra el roster operativo efectivo: la
configuración por Salesforce User ID no basta. Una atribución autorizada exige
identidad resuelta, destino existente, incorporación efectiva al equipo y
ausencia de doble adscripción económica; si falla cualquiera de estas
condiciones, la operación queda pendiente con incidencia explícita. El cierre
rechaza payloads omitidos, destinos incorrectos, usuarios excluidos presentes
en componentes o excepciones fuera de vigencia.

Marian.comunidad Andrei Turdean (`005Qx00000HnPLGIA3`) y la cuenta equivalente
`005Qx00000IRQQfIAP` están excluidas del universo económico desde `2026-10`; sus
entregas físicas permanecen en el universo de tienda y su evidencia histórica
no se modifica. Las dos identidades de Omar Pitarch
(`005Qx00000CWerRIAT` y `005Qx00000Ia0K5IAJ`) están excluidas desde `2026-11`.
Estas reglas fueron confirmadas el 2026-12-14 y superseden la preparación
pendiente descrita en este bloque histórico; no se aplican retroactivamente a
octubre de Omar ni a septiembre de Marian.

El desglose económico muestra por propietario las entregas propias no
compartidas, las compartidas propias, el total como propietario y las entregas
propias computables. Se deriva del mismo universo de entregas económicas
elegibles, deduplica por `Opportunity.Id`, excluye tasaciones y participaciones
secundarias y conserva financiación, garantías, penalización, subtotal, fecha
laboral y antigüedad. Desde `2026-11`, las compartidas propias entran también
en el contador computable, el incentivo por entregas y el KPI mínimo de diez;
octubre y periodos anteriores conservan la exclusión histórica. Los campos
`individual_deliveries` y `primary_deliveries` mantienen su semántica de
entregas no compartidas, mientras `computable_individual_deliveries` y el
incentivo usan la regla vigente del periodo. El secundario nunca recibe una
segunda entrega económica.

La identidad física de Málaga se mantiene separada: `malaga-ortega`
(`a00Qx00000L8Pv7IAN`), `malaga-almacha` (`a00Qx00000L8GpIIAR`) y
`malaga-santa-barbara` (`a00Qx00000O8EqQIAM`). Los alias de reseñas son una
correspondencia de localización, no una fusión económica. `Malga` permanece
ambiguo y no se remapea automáticamente. Leads incorpora los nuevos nombres
explícitos, pero conserva su contrato de agrupación regional; cada consumidor
debe distinguir identidad física, adscripción económica, propietario y
procedencia del lead.

La ausencia de responsable de Rivas no se resuelve por nombre ni por Area
Manager: únicamente una identidad Salesforce y evidencia histórica o
administrativa verificable pueden cerrar el diagnóstico. La sincronización
posterior debe ejecutarse, previa autorización, con
`salesforce:sync-monthly-commercial` y
`salesforce:sync-delegation-managers`; esta PR no ejecuta ninguno de los dos.

### Continuación posterior a PR #190 — Ernesto y equipos económicos vacíos

La identidad económica de Ernesto se consolida por el representante
`005Qx00000L0XPhIAN` y la cuenta equivalente `005Qx00000IjVTaIAN`. La
atribución autorizada a Rivas solo está activa para noviembre de 2026 y se
resuelve para toda la identidad consolidada. Las operaciones se deduplican por
`Opportunity.Id`; las tiendas físicas y la exención del jefe acreditado no se
alteran.

Si una tienda queda sin miembros económicos porque todas sus operaciones
físicas están atribuidas por una excepción autorizada a otra delegación, el
estado es `empty_justified`, el subtotal económico es `0,00` y el resultado es
solo operativo provisional. El cierre no puede certificarlo. Un equipo vacío
sin evidencia equivalente permanece `empty_pending` con incidencia explícita.

El diagnóstico compacto filtra conjuntamente las filas y su conciliación
económica para los modos de delegación, responsable, identidad, miembro,
pendientes, conflictos y propietario. `--global-incidents` no devuelve el
universo económico completo y el modo sin filtros conserva el contrato íntegro.

### Organización mensual de coeficientes — 2026-12-16

La página de Coeficientes contiene un único panel de «Organización y objetivos
por delegación». El panel agrupa por zona canónica, selecciona el Area Manager
de cada zona, conserva el estado mixto cuando existe y permite confirmar el
responsable mensual de cada tienda mediante las identidades locales elegibles.
No modifica permisos, roles, `area_zone`, Salesforce, cierres ni fórmulas.

Los Area Manager nuevos se descubren desde `ReportUser` activo con la clave
estable `report-user-{id}` y solo son seleccionables cuando existe una
identidad Salesforce local activa y acreditada. Las claves legacy, los usuarios
inactivos, los cambios de rol y los responsables históricos desconocidos
permanecen visibles para los meses que los referencian, pero no se fusionan por
nombre ni se pueden introducir como una asignación nueva. Los objetivos de
beneficio y garantía premium siguen su fuente actual. Para objetivos
compartidos, julio–septiembre conserva la configuración Area Manager y desde
octubre el objetivo materializado de Store Manager se sincroniza con ella en
una transacción, manteniendo eventos y procedencias. La lectura diferencia
valor mostrado, valor persistido en cada fuente, ausencia, cero, no aplicable y
divergencia; no se usa un valor ausente como cero ni se cambia octubre o un
snapshot definitivo.

La edición es selectiva: un responsable de tienda, un Area Manager o un
objetivo solo persiste su sección efectiva; un POST sin cambios no reescribe la
configuración mensual ni genera eventos. Las divergencias no editadas se
conservan. Desde octubre una conciliación común exige confirmación expresa por
KPI y no se permite editar una fuente aislada si falta la fila materializada de
Store Manager. Una zona puede estar `assigned`, `partial`, `mixed` o
`unassigned`; elegir un responsable para extender una asignación parcial o
mixta exige confirmación explícita. Los cierres `legacy`, `commercials`,
`delegations` y `area_manager` protegen las operaciones afectadas; Financieros,
Call Center y Contact Center siguen siendo independientes.

La evidencia manual usa `DelegationManagerEvidenceService` y el histórico
existente. «Recuperar automático» deja un marcador auditable y vuelve a
priorizar la observación local posterior sin borrar la decisión manual. Una
confirmación mensual o provisional no prueba cobertura histórica completa.
Los cierres de Financieros, Call Center y Contact Center no bloquean esta
evidencia; sí lo hacen los alcances económicos afectados cuando están
pendientes o definitivos. Estas reglas solo cambian la administración y la
trazabilidad; las fórmulas e importes del informe permanecen intactos.

### Adenda vigente — entregas propias computables en Store Manager — 2026-12-16

Desde noviembre de 2026, una Opportunity de entrega elegible cuenta una sola
vez para el propietario económico, tanto si es individual como si es una
entrega compartida. La participación secundaria es informativa y no crea una
segunda entrega, financiación, garantía, incentivo ni penalización. La regla
solo cambia el conjunto de entregas propias computables del equipo de jefes de
tienda; no modifica el informe individual de comerciales, la atribución física,
los tramos del calculador, financiación/garantías ni objetivos de tienda.

El dashboard, la exportación XLSX y `commissions:diagnose-store-manager`
exponen por componente entregas propias no compartidas, compartidas propias,
total como propietario, contador computable y la semántica temporal aplicada.
La misma cuenta computable alimenta el incentivo por entregas y el KPI mínimo
de diez. El incentivo teórico de un traslado también incluye las compartidas
propias elegibles, pero la distribución interdelegación sigue pendiente cuando
la atribución mensual requiere revisión manual. Octubre y snapshots definitivos
anteriores no se reinterpretan.

### Simplificación ejecutiva de Comisiones → Delegaciones — 2026-12-17

La pestaña **Delegaciones** conserva los datos y contratos económicos existentes,
pero presenta una tabla ejecutiva más compacta. El orden visible es: **Tienda,
Jefe, Meta entregas, Entregas, Ventas, Meta compras, Compras, Incentivo
entregas, Incentivo compras, Reseñas, Equipo económico, Total e Incidencias**.
Solo se eliminan de esta tabla las columnas redundantes **Compartidas** y
**Estado**. «Entregas» y «Ventas» son etiquetas de presentación: no cambian
`deliveries_count`, `individual_deliveries_count`, los universos ni ninguna
fórmula.

El jefe se muestra como nombre en la celda ejecutiva; la procedencia,
rotaciones y evidencias siguen disponibles en el contrato interno y en los
controles de auditoría. Los incentivos muestran únicamente el importe. La
columna **Reseñas** mantiene el importe en la primera línea y el recuento,
valoración o estado técnico en la segunda, distinguiendo cero válido,
pendiente, localización no mapeada y error remoto. Una comisión incompleta se
presenta como **Pendiente** y nunca como importe aprobable; el subtotal
aritmético parcial permanece en el desglose técnico.

El desglose económico usa **Ventas como propietario**, **Ventas compartidas
propias**, **Total ventas**, **Incentivo ventas**, **Financiación**,
**Garantías**, **Penalización ordinaria**, **Fecha laboral**, **Antigüedad** y
**Subtotal**. Desde noviembre de 2026 no repite el contador histórico de ventas
computables; los periodos históricos conservan su semántica cuando es
necesario para auditoría.

El botón ejecutivo de Delegaciones genera una hoja XLSX nativa `Delegaciones`
con **Tienda, Jefe, Meta entregas, Entregas, Ventas, Meta compras, Compras,
Incentivo entregas, Incentivo compras, Reseñas — importe, Número de reseñas,
Valoración media y Total**. No exporta el equipo económico ni las incidencias
de la interfaz ejecutiva, ni IDs, campos técnicos o evidencia individual. Los
importes son numéricos con formato EUR, los contadores son enteros, la
valoración conserva decimales y los valores desconocidos permanecen nulos.
El resultado usa el mismo ámbito, permisos, mes, snapshot aprobado o cálculo
live que la pantalla; no existe una segunda fórmula. Las filas incompletas no
se convierten en liquidaciones y el total de una exportación incompleta se
identifica como subtotal conocido.

Los avisos globales extensos de la pestaña se concentran en un diálogo
**Incidencias globales (N)**; el backend conserva todas las incidencias y los
controles de certificación. Conciliación del universo y diagnóstico de datos
base siguen disponibles fuera de la vista ejecutiva de Delegaciones. No se
modifican fórmulas, fuentes, permisos, cierres definitivos, exportadores
históricos ni datos productivos.

### Revisión final de importes y compatibilidad histórica — 2026-12-17

La columna **Total** selecciona el primer valor numérico disponible, sin
recalcularlo, en este orden explícito:
`total_commission` → `store_manager_operational_total` →
`store_manager_partial_estimate_total` → `store_manager_partial_total` →
`Pendiente`. El último valor conserva el subtotal aritmético sin suelo para
auditoría; la pantalla aplica el suelo de presentación solo a la estimación o
subtotal parcial. Un cálculo live completo sigue siendo no aprobado: solo el
snapshot de Delegaciones efectivamente aprobado se etiqueta **Definitivo**.
Los estados **Calculada · pendiente de aprobación**, **Cálculo reabierto**,
**Cálculo provisional**, **Operativo provisional**, **Estimación parcial · no
aprobable**, **Subtotal parcial · no aprobable** y **Pendiente** no constituyen
una liquidación aprobable.

La exportación ejecutiva aplica la misma prioridad sin convertir importes
conocidos en texto. La celda **Total** conserva el número y recibe un formato
EUR cuyo sufijo identifica **Definitivo**, **Pendiente de aprobación**,
**Cálculo reabierto**, **Cálculo provisional**, **Operativo provisional** o
**Estimación parcial · no aprobable**; los contadores son enteros y la media de
reseñas conserva decimales. Un importe desconocido permanece nulo en el payload
y se entrega como celda no numérica/vacía, nunca como cero. La fila final se
rotula **Total** cuando todas las filas tienen `total_commission`;
**Subtotal conocido** cuando solo hay una parte de esos importes; **Total
operativo provisional**/**Subtotal operativo conocido** cuando no hay total
final pero sí importes operativos; **Estimación parcial · no aprobable**/**Estimación
parcial conocida · no aprobable** cuando solo hay parciales; **Pendiente** sin
importes y **Sin datos** sin filas. No mezcla niveles de prioridad ni crea un
cero ficticio; un cero acreditado continúa siendo numérico. Los campos del plan
histórico se leen con sus equivalencias de presentación y no se reutilizan como
campos del plan Store Manager vigente.

Para filas cuyo `store_manager_plan` no es `october_2026`, la compatibilidad
histórica solo completa celdas de presentación cuando falta el campo vigente:
`deliveries_count` puede alimentar **Ventas**, `prima_final` **Incentivo
entregas** y `reviews_commission_amount` **Reseñas — importe**. No cambia la
fórmula ni reinterpreta los snapshots históricos.

La selección de snapshot candidato/definitivo y el recorte de permisos no
cambian. Los snapshots definitivos siguen siendo la fuente de exportación y no
se reconstruyen ni recalculan.

### Comprobación técnica previa al merge — 2026-12-17

La agregación de columnas históricas del XLSX reutiliza los valores ya
resueltos para cada fila, incluidas las equivalencias legacy de
`deliveries_count`, `prima_final` y `reviews_commission_amount`. Los totales no
mezclan campos activos con valores de presentación históricos; los nulos siguen
siendo desconocidos y los ceros acreditados se suman como cero.

La exportación resuelve primero el mes con `CommissionMonthResolver` y consulta
el snapshot candidato o definitivo de Delegaciones antes de construir el
dashboard live. Si no hay snapshot válido, usa el cálculo live existente. El
recorte server-side por zona o delegación se aplica después de seleccionar la
fuente, sin cambiar permisos, cierres ni datos económicos.

### Exclusión económica autorizada y preparación de Delegaciones — 2026-12-17

Para noviembre de 2026, la Opportunity Salesforce exacta
`006Qx00000cB9q6IAC` (`0000abc Abarth 595 (pruebas)`) se excluye del cálculo
económico únicamente en los scopes `commercials`, `delegations` y
`area_manager`. La entrada vive en el catálogo versionado de
`CommercialCommissionFormulaConfigService` y exige simultáneamente ID exacto,
mes `2026-11`, scope autorizado y estado `authorized`. El nombre es evidencia
informativa, no una regla de coincidencia; el mismo nombre con otro ID y un ID
similar siguen el flujo normal de incidencias.

El filtro se aplica antes de atribución, conciliación y agregación. Por tanto,
la fila excluida no suma entregas, compras, contadores individuales,
objetivos, incentivos, financiación o garantías en esos universos. La
Opportunity local, su nombre y el motivo de configuración permanecen en la
trazabilidad read-only; no se modifica Salesforce, no se crea una tienda, no
se inventa un objetivo y no se cambia la atribución física de otras
operaciones. Stock, Campañas, Reservas/Ventas, Llamadas y Contact Center no
consumen esta exclusión.

El diagnóstico expone la configuración y las exclusiones aplicadas por
universo sin credenciales ni datos de cliente. La tabla de preparación separa
«Fuentes pendientes», «Fuentes verificadas con bloqueos globales», «Fuentes
verificadas con incidencias económicas locales» y «Fuentes verificadas y
bloque listo para preparar». El estado `ready` y el botón Preparar continúan
siendo decisiones server-side; un cálculo live, aunque esté completo, no es
un cierre definitivo. Los snapshots candidatos y definitivos conservan
prioridad y no se reescriben.

La tabla ejecutiva de Delegaciones mantiene el orden y las columnas económicas
vigentes, alinea numéricos a la derecha y conserva Tienda, Jefe y Equipo
económico como contenido textual. Es una modificación de presentación y no
altera fórmulas, permisos, exportación XLSX, cierres ni snapshots.

### Revisión técnica final de PR #196 — 2026-12-18

La exclusión económica autorizada se compara por el Salesforce ID completo y
con sensibilidad a mayúsculas. MySQL y MariaDB fuerzan comparación binaria en
la consulta; SQLite conserva su comparación binaria local. No se cambia la
colación ni el esquema, y las filas sin ID no se eliminan por el filtro.

El diagnóstico read-only distingue configuración, aplicación, configuración no
presente, universo, motivo y decisión, recuentos antes/después, IDs únicos y
afectaciones económicas. Una misma Opportunity puede aparecer en más de un
universo económico, pero los contadores globales de IDs aplicados y no
presentes la cuentan una sola vez; la afectación por universo permanece
visible para auditoría. Comerciales consulta solo los IDs configurados y las
vistas restringidas no reciben evidencia global fuera de su zona, delegación o
identidad autorizada.

La transición de `2026-12-14.1` a `2026-12-17.1` no invalida candidatos
anteriores de octubre/diciembre cuando la exclusión no puede afectarles. Un
candidato anterior de noviembre en un ámbito autorizado queda bloqueado para
evitar aprobarlo silenciosamente; las versiones desconocidas siguen
fail-closed. Esta guardia no reabre, reescribe ni reinterpreta snapshots
definitivos.

Las pruebas focalizadas cubren ID exacto, variantes de mayúsculas, IDs
similares y nombres iguales, ausencia en el universo, entrega y compra de la
misma Opportunity, evidencia por zona y compatibilidad de cierres. No se
añaden migraciones, llamadas Salesforce, fórmulas, dependencias, assets ni
consultas N+1.

### Gestión unificada de cierres y representación económica — 2026-12-18

La pantalla de Comisiones utiliza una única tarjeta **Gestión de comisiones ·
<mes>** para los ámbitos de cierre disponibles. Cada fila procede de
`CommercialCommissionClosureService::managementOverview()` y conserva el
ámbito, las fuentes, el estado, el importe, la metadata de aprobación y la
acción autorizada. Administración ve los ámbitos que el contrato de cierre
permite preparar; los demás roles solo reciben los ámbitos de aprobación que
les corresponden. Esta proyección no construye los seis dashboards live para
mostrar el estado: solo inspecciona el cierre/snapshot existente y la readiness
del ámbito activo.

Los estados de la tarjeta son informativos y no sustituyen los gates de
servidor: una fuente pendiente o con incidencias no ofrece Preparar; un bloque
listo permite preparar únicamente al rol autorizado; un candidato pendiente de
aprobación usa el snapshot congelado y solo puede aprobarse si la versión de
reglas es compatible; **Definitivo** queda reservado al snapshot efectivamente
aprobado; y una reapertura o incompatibilidad exige preparar de nuevo. La
metadata de aprobación se mantiene limitada por rol y ámbito. Las validaciones
de readiness, certificación y cierre siguen siendo fail-closed.

En Delegaciones, la representación económica comparte una sola proyección entre
la tabla y el XLSX. Las categorías son mutuamente excluyentes por fila:
`calculated`/definitive, operativo provisional adicional, estimación parcial no
aprobable y pendiente. `visible_amount_sum` se obtiene una sola vez por fila;
el subtotal aritmético parcial (`store_manager_partial_total`) se conserva por
separado para auditoría, incluidos valores negativos, mientras que la
estimación visible parcial aplica el suelo de cero sin convertirla en comisión
aprobada. El diagnóstico muestra el número de delegaciones pendientes, el total
certificable solo cuando procede y el definitivo solo para un snapshot aprobado.

Las incidencias de preparación de Delegaciones se presentan separando bloqueos
globales, incidencias locales por tienda y advertencias/fuentes. El backend
conserva las claves técnicas y todos los motivos; el cambio de etiqueta y
agrupación no elimina incidencias ni transforma un valor desconocido en cero.

La exportación ejecutiva sigue resolviendo primero el mes y el snapshot válido;
solo construye el dashboard live si no existe un snapshot exportable. El
escritor XLSX genera dimensión explícita —incluida la fila de totales—,
`bookViews`, congelación, filtro y celdas numéricas para ceros y valores
negativos/positivos. No se modifican fórmulas, universos, permisos, cierres,
snapshots, fuentes remotas ni datos productivos; no se requieren migraciones,
dependencias, build de frontend ni invalidación global de caché.

### Preparación extraordinaria de Delegaciones — noviembre de 2026

La preparación extraordinaria es un flujo acotado a `2026-11` y al ámbito
Delegaciones. No sustituye el cierre ordinario ni reabre sus cierres. Se
identifica mediante el scope independiente `delegations_exceptional`, que queda
fuera de los ámbitos ordinarios y no puede activarse desde sus formularios o
rutas genéricas.

Administración es el único rol que puede prepararla. La acción server-side
comprueba el conjunto completo de objetivos autorizados, los componentes de
fuente, las incidencias globales, la conciliación económica, las filas físicas
y el importe visible de cada delegación. La preparación exige razón,
referencia, aceptación explícita de los importes provisionales y confirmación
específica de Castellón. Los incidentes históricos de acreditación se
conservan; la excepción del equipo económico vacío de Castellón solo es válida
con la causa explícita autorizada. Cualquier otro incidente económico,
identitario, de pertenencia, incertidumbre o fuente bloquea.

El candidato congela un snapshot inmutable de las filas y componentes
originales, incluidos valores nulos, incidencias y estados. Los importes
aceptados se almacenan separadamente y se comprueban contra los componentes
congelados. La aprobación extraordinaria requiere Director Comercial con
autorización efectiva para Delegaciones, una nueva razón y referencia, y las
dos confirmaciones explícitas. Se valida el snapshot sin reconstruir datos live
ni consultar Salesforce y se registra una auditoría diferenciada. La etiqueta
`Aprobado extraordinariamente` no equivale a alterar un cierre ordinario; una
rectificación posterior requiere una nueva revisión autorizada.

Para usuarios autorizados, la pantalla y las exportaciones priorizan el
snapshot extraordinario válido. La exportación ejecutiva muestra el importe
aceptado congelado; la exportación técnica conserva el desglose original y los
incidentes. Los filtros de ámbito se aplican después de seleccionar la fuente.
Los demás roles continúan viendo el contrato ordinario sin recibir acceso por
el mero hecho de existir el snapshot extraordinario.

Procedimiento: (1) Administración selecciona noviembre, revisa todas las filas
e incidentes, aporta razón/referencia y marca ambas confirmaciones; (2) pulsa
**Preparar excepcionalmente** y verifica el candidato pendiente; (3) el Director
autorizado revisa el snapshot, aporta sus datos de aprobación, vuelve a marcar
ambas confirmaciones y pulsa **Aprobar extraordinariamente**; (4) se verifica la
auditoría, el XLSX, los totales y la inmutabilidad de cierres ordinarios. No se
ejecutan acciones productivas de forma automática, no se alteran snapshots
aprobados y no se requieren migraciones, dependencias, build ni limpieza global
de caché.

#### Integridad adicional de la preparación extraordinaria

Las seis causas históricas admitidas se comparan mediante una clasificación
semántica estricta y se conservan como incidencias originales. No se aceptan
incidencias económicas, globales, de identidad, pertenencia o incertidumbre por
parecido textual; la excepción del equipo económico vacío solo corresponde a
Castellón y requiere confirmación propia.

El botón de preparación transporta una huella SHA-256 del dataset que
Administración ha revisado. Incluye periodo, objetivos, identidades, importes,
componentes e incidencias relevantes. Si el dataset cambia entre la vista y el
POST, el servidor rechaza la operación. La aprobación usa exclusivamente el
snapshot persistido y vuelve a comprobar su huella, filas, importes y
componentes; no reconstruye datos live ni consulta Salesforce.

La fila de control de Delegaciones se bloquea en la transacción para que el
cierre ordinario y el extraordinario no puedan competir. La existencia de una
liquidación extraordinaria pendiente o aprobada bloquea preparar, aprobar o
reabrir el cierre ordinario de noviembre, y una liquidación ordinaria existente
bloquea crear la extraordinaria. Diciembre y los demás ámbitos permanecen
aislados.

#### Readiness real y mensajes agregados

`CommercialCommissionSourceReadinessService::inspect()` conserva los bloqueos
del flujo ordinario y expone además `blocking_details` para distinguir fuentes,
dashboard, conciliación global y filas locales derivadas. La preparación
extraordinaria solo puede excluir un mensaje local cuando la fila asociada
contiene causas históricas autorizadas o la excepción específica de Castellón.
Un texto genérico de componentes económicos pendientes nunca es suficiente;
las causas económicas, de identidad, pertenencia, incertidumbre, conciliación
y las fuentes bloqueadas continúan siendo fail-closed.

La compatibilidad con la salida real de producción exige que cada mensaje de
`store_manager_issues` esté respaldado por el campo estructurado que explica
su origen. Las incidencias históricas agregadas solo son tolerables cuando
coinciden con `store_manager_certification_issues`; el único mensaje
económico tolerable es la causa explícita de equipo vacío de Castellón,
presente también en `store_manager_economic_issues` y sujeta a confirmación
independiente. Los mensajes desconocidos y las incidencias operativas,
económicas adicionales, de pertenencia, incertidumbre, identidad o globales
siguen bloqueando. `blocking_details` expone el agregado y las causas
estructuradas sin modificar el snapshot ni ocultar la evidencia original.

#### Incidencias operativas históricas duplicadas

El diagnóstico productivo puede repetir en `store_manager_operational_issues`
las incidencias emitidas por los estados `confirmed_closing` y
`provisional_closing`. La preparación extraordinaria solo las tolera cuando
son exactamente la confirmación de cierre o la asignación provisional de
cierre, están reconocidas por `isHistoricalAccreditationIssue()` y aparecen
también, con equivalencia semántica, en `store_manager_certification_issues` y
`store_manager_issues`. Cualquier otra incidencia operativa o falta de
respaldo estructurado mantiene el bloqueo fail-closed; la evidencia original
permanece en el snapshot.

### Regla vigente de rapidez de tasadores — Venta y Cambio

El incentivo de rapidez se imputa al mes de la compra firmada y busca la
primera salida firmada posterior del mismo vehículo entre operaciones `Venta`
y `Cambio`. Se conservan la exclusión de oportunidades perdidas y eliminadas,
la relación por identificador/matrícula normalizada, la exclusión de la propia
oportunidad y la deduplicación de una misma salida. Los tramos vigentes son
`<30` días = 20 EUR, `30-60` días = 10 EUR y `>60` días = 0 EUR.

En `Cambio`, `vehicle_interest_id` y `vehicle_plate` representan el vehículo
que sale; `appraised_vehicle_id` y `appraised_vehicle_plate` representan el
vehículo que entra y no se usan para esta relación. El detalle del dashboard
conserva la identidad, la compra y el tipo de salida para auditoría.

La regla tiene la versión independiente
`CommercialCommissionFormulaConfigService::APPRAISER_SPEED_RULE_VERSION`.
Solo hace incompatible un candidato que contenga compras `Cambio` de tasador y
no incorpore esa versión; no invalida otros candidatos ni reinterpreta
snapshots definitivos. La corrección de un candidato exige una nueva
preparación autorizada; el motor no recalcula ni sobrescribe cierres
definitivos.

### Regularizaciones económicas auditables

Las diferencias económicas se registran mediante
`CommercialCommissionAdjustmentService` y la ruta protegida de ajustes. El
registro exige beneficiario, concepto, matrícula, oportunidades de compra y
salida, mes original, mes de aplicación, importe original, importe correcto,
diferencia, motivo, referencia de autorización y responsable. El servidor
comprueba que `amount` y `pending_difference` coincidan con
`importe correcto - importe original`, rechaza diferencias cero y calcula el
primer mes abierto de aplicación.

La clave SHA-256 combina la identidad económica, el concepto, el vehículo, las
dos oportunidades y el mes original. Una repetición devuelve el registro
existente si la evidencia coincide; una colisión incompatible se bloquea. El
registro queda `pending`, conserva su contexto y no modifica dashboards,
candidatos, snapshots ni pagos. Administración debe comprobar primero los
snapshots candidato/definitivo de ambos meses y los ajustes previos; el valor
live no se considera importe congelado ni pagado. Codex no ejecuta la
regularización productiva.

### Gestión unificada de cierres

`managementOverview()` proyecta una única tarjeta **Gestión de comisiones ·
[mes]**, con una fila por ámbito disponible y permitido. La fila separa el
estado de fuentes del estado económico efectivo, importe conocido, preparación,
aprobación, responsable, acción e incidencias. Las etiquetas ejecutivas son
`Sin preparar`, `Fuentes pendientes`, `Requiere revisión`, `Listo para
preparar`, `Preparado — pendiente de aprobación`, `Preparado con incidencias
autorizadas`, `Definitivo`, `Aprobado con incidencias autorizadas` y `Reabierto`.

La preparación extraordinaria de Delegaciones se integra en su misma fila y
mantiene la huella, la autorización, el snapshot y el desglose mediante detalle
desplegable. El API de estados expone también `effective_status`, su etiqueta y
el ámbito de cierre efectivo, sin entregar datos económicos internos al
auditor. La pantalla reutiliza snapshots y solo inspecciona readiness del
ámbito activo; no reconstruye los seis dashboards ni realiza escrituras en
peticiones GET.

La autorización histórica reutilizable solo acepta incidencias locales de
acreditación con importe operativo completo, identidad verificable y huella
coincidente. Fuentes ausentes, importes desconocidos, duplicidades,
descuadres, identidad, conciliación global, mensajes desconocidos y cualquier
bloqueo económico siguen siendo fail-closed. La excepción de Castellón de
noviembre permanece localizada en su flujo extraordinario y no se generaliza.
Un equipo económico `populated` es un estado normal; `empty_pending` y estados
desconocidos se muestran como incidencia bloqueante.
