# Guia de revision de comisiones financieras

## 2026-12-24 — contrato real Product2.Family, diagnóstico común y refresco acotado

La SOQL existente de `SalesforceOpportunitySyncService` ya obtiene, en la misma
consulta por lotes y sin N+1, `OPP_BUS_Vehiculo_de_interes__c`,
`OPP_BUS_Vehiculo_de_interes__r.Name` y
`OPP_BUS_Vehiculo_de_interes__r.Family`. El registro original completo se
conserva en `raw_payload`; no se consulta Product2 por separado.

El resolver central aplica únicamente igualdad exacta después de `trim` y
normalización de mayúsculas/minúsculas, sin aproximaciones:

La consulta Salesforce de validación aportada para este cierre devolvió los
conteos `Family` siguientes: vacío/null `404.830`, `Ocasión` `28`, `Moto` `1`,
`Seminuevo` `879`, `Renting` `3`, `Depósito` `1` y `Nuevo` `299`. Son evidencia
de contrato y cobertura para esta revisión, no una carga local ni una
sincronización ejecutada por la PR.

| Product2.Family | `financial_vehicle_segment` | Motivo diagnóstico |
|---|---|---|
| `Nuevo` | `vn` | `vn_nuevo` |
| `Ocasión` | `vo` | `vo_ocasion` |
| `Seminuevo` | `vo` | `vo_seminuevo` |
| `null` o cadena vacía con relación Product2 recuperada | `vo` | `vo_empty_family_normalized` |
| `Moto`, `Renting`, `Depósito`, cualquier valor desconocido o relación incompleta | `NULL` | `pending_family` |
| Sin relación Product2 | `NULL` | `no_vehicle` |

La familia vacía está controlada por `empty_family_maps_to_vo` y exige una
relación recuperada mediante `empty_family_requires_retrieved_relation`; ambas
son opciones centralizadas para poder desactivarla sin introducir otra
heurística. Un `Family` omitido no equivale a `null`. El indicador de financiación
usa exclusivamente `Importe_financiado__c`: positivo → `financed`, cero
explícito → `not_financed`, nulo/negativo/no numérico → pendiente. Nunca usa
`Financiaci_n_pagada__c`.

El diagnóstico administrativo de solo lectura es:

```bash
php artisan reports:diagnose-financial-vehicle-classification --month=2026-12 --json
```

`FinancialVehicleClassificationDiagnosticService` reutiliza
`FinancialCommissionDashboardService::diagnosticRows()`: mismo periodo por
`cv_signed_date`, etapa/tipo Venta-Cambio, atribución temporal y exclusiones.
Solo añade la explicación de `Family` desde `raw_payload`, y distingue VN Nuevo,
VO Ocasión, VO Seminuevo, VO de familia vacía normalizada, pendiente y sin
vehículo. No consulta Salesforce, no escribe datos, no reconstruye snapshots y
no ejecuta cierres.

### Procedimiento controlado para diciembre

La ejecución productiva autorizada, todavía no realizada por esta PR, es
acotada, auditable e idempotente:

1. Verificar que el período está abierto y que no existe un snapshot financiero
   definitivo que deba permanecer inmutable.
2. Ejecutar el mecanismo existente para el rango civil exacto:
   `php artisan salesforce:sync-opportunities --from=2026-12-01 --to=2027-01-01 --debug-soql`.
   `updateOrCreate` por `salesforce_id` hace la escritura reejecutable y
   `ReportSyncRun` deja la ejecución auditable. No usar `--fresh`,
   `--all-history` ni una sincronización global.
3. Para detectar cambios de Product2.Family aunque no cambie
   `Opportunity.LastModifiedDate`, repetir el rango completo abierto sin
   `--modified`: el modo por periodo vuelve a leer las Opportunities cuyo
   `CreatedDate`, reserva o firma cae en el rango. `--modified` solo cubre el
   descubrimiento estrecho por `LastModifiedDate` y no sustituye este refresco
   de Family.
4. Ejecutar el diagnóstico y conciliar por Opportunity ID, razón de
   clasificación, estado de financiación y beneficiario antes de cambiar el
   estado de certificación.
5. Solo tras confirmar los valores VO, nulos, importes y cobertura con una
   fuente Salesforce autorizada puede aprobarse la activación del flag y el
   despliegue. Esta PR no activa el flag ni ejecuta pasos contra producción.

Mientras `SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false`, diciembre
y posteriores permanecen fail-closed; el flag no restaura la lógica anterior,
no habilita heurísticas y no autoriza la sincronización. Los snapshots
definitivos e históricos siguen siendo la evidencia prioritaria y no se
modifican.

## 2026-12-22 — integridad fail-closed, VN/VO y exportación centralizada

El payload financiero no convierte un campo económico desconocido en `0,00`.
`opo_for_importe_total`, `importe_financiado`, `financial_commission`,
`financial_discount` y `garantia_total` deben llegar como valores numéricos;
si una Opportunity elegible tiene alguno ausente o no interpretable, el
dashboard queda `ready=false`, conserva el diagnóstico de incompletitud y no
presenta resumen, detalle económico ni una exportación con importes ficticios.
Un cero explícitamente materializado por Salesforce sigue siendo un cero
válido; no equivale a `NULL`.

La exportación XLSX autorizada resuelve Financieros mediante
`CommercialCommissionClosureService::financialExportPayload()` en este orden:

1. snapshot definitivo íntegro, sin reconstruir datos live;
2. snapshot candidato pendiente que conserve componentes, readiness e
   integridad económica válidos;
3. cálculo live únicamente cuando no existe un candidato/cierre congelado y el
   periodo sigue provisional o reabierto.

La rama general de Dirección y Administración mantiene las hojas históricas de
los demás ámbitos aunque Financieros no sea certificable. En ese caso la hoja
`Financieros` identifica `No disponible · pendiente de certificación` y
`Sin importe económico`; nunca escribe cero, definitivo o aprobado. La
exportación específica de Financiero continúa respondiendo `409` hasta que
exista un payload certificable. El detalle adicional `Financieros VN VO` solo
usa una clasificación explícita materializada por Salesforce. `Venta`,
`Cambio`, nombre, matrícula o cualquier otra señal local no clasifican VN/VO.

Desde diciembre de 2026,
`SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false` mantiene el
contrato fail-closed: Financieros queda pendiente de certificación, la lógica
anterior no se restaura y no se aplican heurísticas. Este flag no autoriza una
sincronización Salesforce ni sustituye el contrato real de clasificación.

La paridad se verifica sobre el contenido del ZIP XLSX generado, además de la
respuesta HTTP: la hoja histórica debe usar el importe del snapshot y, cuando
hay detalle, la hoja VN/VO debe conservar Opportunity, tipo Salesforce,
clasificación explícita y bases económicas. Los roles Comerciales,
Delegaciones, Area Manager, Financiero y Auditor conservan sus gates; la hoja
financiera no aparece para perfiles que no tenían acceso.

## 2026-12-18 — readiness live sin sustituir el candidato financiero

Para Financieros, la tarjeta de gestión conserva el importe del snapshot
candidato que se está revisando. Si Administración puede preparar de nuevo, el
readiness se consulta sobre el dashboard live actual del ámbito activo; una
fuente live bloqueada no reinterpreta ni reemplaza el importe congelado de un
candidato válido. La compatibilidad histórica de fórmula de Financieros sigue
el contrato server-side vigente y no hereda la restricción específica de
Comerciales, Delegaciones o Área Manager.

## 2026-12-18 — candidato real en Gestión de comisiones

La fila de Financieros dentro de **Gestión de comisiones** conserva el contrato
específico de su ámbito: la vista comprueba el snapshot candidato real, sus
componentes obligatorios, la versión compatible con el mes y las validaciones
económicas que correspondan a Financieros. No se le aplican las restricciones
del plan de Delegaciones ni se construyen dashboards live adicionales para
mostrar la tarjeta.

La existencia de una fila o un importe en la presentación no concede permiso de
aprobación. Si falta el snapshot candidato, sus componentes no están
confirmados, la versión no es compatible o la integridad del candidato falla,
la interfaz no muestra Aprobar y ofrece preparar de nuevo solo cuando el
readiness live del ámbito activo lo permite. `approve()` mantiene la validación
server-side y el cierre fail-closed. No se modifican fórmulas financieras,
permisos, snapshots definitivos ni cierres.

## 2026-12-21 — exportación general P7: paridad y disponibilidad parcial

La exportación general de Comisiones para Dirección y Administración reutiliza
`financialExportPayload()` y el mismo resolver central que la pantalla, la
auditoría y la exportación financiera asignada. La prioridad es un snapshot
definitivo; después, un candidato válido con su integridad comprobada. Un
periodo financiero definitivo no se recalcula en vivo.

Cuando el payload financiero está listo, el libro general conserva la hoja
histórica `Financieros` y añade `Financieros detalle` y `Detalle financieros`
cuando existen filas, incluyendo el desglose VN/VO y sus Opportunity IDs. Las
hojas de resumen, segmentos/delegaciones y detalle se generan desde ese único
payload; no se suma de nuevo una operación entre niveles.

Si Financieros no es certificable, la exportación general no bloquea los demás
ámbitos autorizados. Conserva sus hojas y añade una hoja `Financieros` textual
con estado **Pendiente de certificación**, periodo y la indicación de que no
hay importes ni desglose disponibles. Esa hoja no contiene celdas numéricas ni
expone importes parciales, ceros engañosos o el detalle técnico de las
incidencias. La exportación dedicada de Financiero y del Auditor asignado
mantiene su respuesta de conflicto cuando el payload no está listo.

Con
`SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false`, el comportamiento
de diciembre sigue siendo conservador: no se restaura automáticamente la
lógica financiera anterior ni se inventa una clasificación VN/VO. Los demás
ámbitos pueden exportarse si sus propios contratos son certificables; Financieros
queda identificado como pendiente hasta disponer del contrato Salesforce real.

## Vigencia funcional 2026-12 — VN/VO y sustitucion temporal de Cristina

Esta adenda describe el comportamiento implementado para los periodos desde
`2026-12-01`. Los meses anteriores conservan el calculo historico por zona.
La pestaña sigue leyendo exclusivamente la replica local de
`salesforce_opportunities`; no hace llamadas a Salesforce durante el render ni
se ha ejecutado una sincronizacion en esta revision.

El contrato confirmado para clasificación es la relación estándar
`OPP_BUS_Vehiculo_de_interes__r` → `Product2.Family` (`Family`, picklist):
`Nuevo` es VN y `Ocasión`/`Seminuevo` son VO. Family `null` o vacía se normaliza
a VO únicamente cuando la relación Product2 fue recuperada; una relación
ausente o incompleta queda pendiente. Esta regla sustituye la redacción
provisional anterior que dejaba vacía la lista VO. El indicador usa
exclusivamente `Importe_financiado__c` con la semántica descrita arriba. La
configuración `SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED` queda
cerrada por defecto (`false`) hasta completar la certificación operativa.

### Clasificacion y atribucion efectiva

Desde diciembre, una fila solo entra en los agregados si la regla siguiente la
resuelve sin incidencias:

- `vn` con estado `financed` y `importe_financiado > 0` usa la cartera
  `vn_financiado`. La atribucion local inicial vigente desde `2026-12-01`
  asigna esa cartera a `denisse_aguirre` (Denisse Aguirre), sin responsable
  original de zona.
- `vn` con estado `not_financed` y `importe_financiado <= 0` queda excluida
  con motivo `VN no financiada`.
- `vn` con estado ausente/contradictorio o importe financiado no positivo queda
  en revision. No se convierte automaticamente en `vo`.
- `vo` de una zona conocida distinta de Zona Cristina conserva el responsable
  resuelto por zona. `vo` de Zona Cristina usa la cartera `zona_cristina` y la
  atribucion local inicial la asigna a Denisse desde `2026-12-01`; conserva
  Cristina como responsable original para auditoria.
- Una zona explicita desconocida sigue sin responsable automatico. Una
  atribucion ausente, una vigencia solapada o una clasificacion pendiente
  deja el payload `ready=false` y bloquea cierres/exportaciones.

Las vigencias de `commercial_commission_financial_attributions` son
semiabiertas: `effective_from` incluye el inicio, `effective_until` excluye el
fin y `NULL` significa abierta. `FinancialCommissionAttributionService` crea
las transiciones dentro de una transaccion, cierra la vigencia anterior en la
fecha nueva y rechaza fechas duplicadas o solapamientos futuros. La resolución
de una fila usa su `cv_signed_date`, no el primer día del mes: una transición
posterior se aplica desde su fecha inclusiva y deja fuera la fecha final
exclusiva. Así, un retorno futuro a mitad de mes puede atribuir las operaciones
anteriores y posteriores a beneficiarios distintos, mientras
`vn_financiado|vn` mantiene su propia vigencia. No hay fecha de retorno
codificada ni se ha inventado una fecha productiva; solo una transición
posterior validada puede cerrar la sustitución.

Los intervalos inválidos se rechazan al persistir el modelo y los solapamientos
o configuraciones inválidas hacen fallar cerrado el informe. La carga de
vigencias se realiza una vez por periodo y se resuelve en memoria por
Opportunity, sin consultas N+1. La transición bloquea las filas de la cartera
en una transacción, registra actor/motivo si existe un usuario administrativo y
mantiene la unicidad de
`(portfolio_key, segment, effective_from)`.

La migracion inicial registra dos atribuciones locales, ambas desde
`2026-12-01`: `vn_financiado|vn` → Denisse y `zona_cristina|vo` → Denisse.
El registro efectivo conserva el contacto configurado localmente; esto
documenta la atribucion vigente en staging, no una confirmacion del contrato
externo ni evidencia productiva.

## Alcance

La pestana `Financieros` calcula comisiones mensuales desde la replica local de
`Opportunity`. Salesforce es la fuente de verdad y la pantalla no realiza
llamadas remotas durante el render.

```text
/informes/comisiones-comerciales?tab=financials&month=YYYY-MM
```

El acceso sigue protegido en servidor por los permisos de Comisiones. El
diagnostico interno solo se muestra a Administrador/IT.

Un usuario con rol `commission_auditor` que sea el aprobador activo asignado al
scope `financials` puede revisar en la superficie de Auditoria el detalle
financiero completo y de solo lectura cuando selecciona ese scope: indicadores,
resumen por responsable, detalle por delegacion y trazabilidad por Opportunity.
La asignacion se comprueba en servidor y falla cerrada si pertenece a otro
usuario, esta inactiva, eliminada o es incoherente. No concede otros scopes,
configuracion, reapertura ni acciones administrativas. Ademas, esa asignacion
activa permite exportar unicamente el XLSX financiero; no concede otros scopes
ni los CSV de auditoria. La vista compartida fuerza la ocultacion del
diagnostico y conciliacion internos.

La fuente visible coincide con la que se aprueba: snapshot candidato en
`pending_approval`, snapshot definitivo en `definitive` y calculo live en
`provisional` o `reopened`. Para diciembre o posterior, un candidato
pendiente también debe conservar la evidencia de clasificación, contrato
verificado, desglose `segment_summary_rows` y contadores de revisión a cero;
si no, la pantalla y el XLSX responden como no listos y la aprobación exige
preparar de nuevo. Un snapshot definitivo existente se sigue
leyendo/exportando sin reconstruirlo, incluso si su payload histórico no
contiene VN/VO. La proyección reutiliza ese dashboard y no ejecuta una segunda
fórmula ni mezcla importes vivos con el snapshot persistido.

## Universo mensual

Una Opportunity entra en el universo si cumple:

1. `Fecha_firma_contrato__c >= primer dia del mes`.
2. `Fecha_firma_contrato__c < primer dia del mes siguiente`.
3. `StageName != Cerrada perdida`, sin distinguir mayusculas.
4. `Tipo_de_registro_oportunidad__c` es `Venta` o `Cambio`.
5. Si la formula de tipo es nula o vacia, se usa `RecordType.Name` como fallback.

No se mezclan `CreatedDate`, `CloseDate` ni otras fechas con la fecha de firma.
`General`, `Sin Zona` y zonas no reconocidas permanecen en el diagnostico del
universo, pero no se asignan a un responsable.

Consulta de contraste para julio de 2026:

```sql
SELECT
    Id, Name, StageName, RecordType.Name, OwnerId, Owner.Name,
    Owner.USR_SEL_Delegacion__c, Delegacion_del_propietario__c,
    Fecha_firma_contrato__c, Tipo_de_registro_oportunidad__c,
    zona_financiera__c, OPO_FOR_Importe_total__c,
    Importe_financiado__c, Comisi_n_Financiera__c,
    OPO_DIV_Descuento_financiera__c, Garant_a_Total__c,
    Inter_s_elegido__c
FROM Opportunity
WHERE IsDeleted = FALSE
  AND Fecha_firma_contrato__c >= 2026-07-01
  AND Fecha_firma_contrato__c < 2026-08-01
ORDER BY Id
```

Los filtros de tipo y etapa se aplican como se describe arriba. La metadata y la
lista interna de IDs del informe Salesforce de referencia no estuvieron
accesibles. La SOQL de contraste devolvio 680 IDs y sus sumatorios coinciden
exactamente con los publicados por el report de julio. No se anadio ningun filtro
para forzar esa coincidencia ni se afirma que los IDs internos del report se
hayan exportado.

## Campos materializados

| Concepto | Salesforce | Columna local |
|---|---|---|
| ID auditable | `Id` | `salesforce_id` |
| Fecha del periodo | `Fecha_firma_contrato__c` | `cv_signed_date` |
| Tipo formula | `Tipo_de_registro_oportunidad__c` | `opportunity_record_type_formula` |
| Tipo fallback | `RecordType.Name` | `record_type_name` |
| Etapa | `StageName` | `stage_name` |
| Delegacion | `Owner.USR_SEL_Delegacion__c` | `owner_delegation` |
| Delegacion reportada | `Delegacion_del_propietario__c` | `report_owner_delegation` |
| Zona financiera | `zona_financiera__c` | `financial_zone` |
| Importe total | `OPO_FOR_Importe_total__c` | `opo_for_importe_total` |
| Importe financiado | `Importe_financiado__c` | `importe_financiado` |
| Comision financiera | `Comisi_n_Financiera__c` | `financial_commission` |
| Descuento financiero | `OPO_DIV_Descuento_financiera__c` | `financial_discount` |
| Garantia | `Garant_a_Total__c` | `garantia_total` |
| Tipo de interes | `Inter_s_elegido__c` | `interest_rate` |
| Familia del vehículo | `OPP_BUS_Vehiculo_de_interes__r.Family` | `raw_payload` + `financial_vehicle_segment` |
| Estado de financiacion | Derivado de `Importe_financiado__c` | `financial_financing_status` |

`financial_commission` se persiste sin sustituirla por beneficio comercial ni
por una formula derivada. Un nulo económico conserva el significado de dato no
disponible y bloquea la presentación económica hasta completar la evidencia;
solo un cero explícito es un importe cero válido.

## Sincronizacion

```bash
php artisan salesforce:sync-opportunities --from=2026-07-01 --to=2026-08-01 -vvv
```

No usar `--fresh`, `--all-history` ni una sincronizacion global para esta
conciliacion. El sincronizador materializa los datos en
`salesforce_opportunities`.

`Account.AC_C_EMA_email__c` es opcional para otros informes. Algunas
organizaciones Salesforce no lo exponen. Si Salesforce rechaza la primera SOQL,
el sincronizador reintenta una sola vez sin ese campo. Si el segundo intento
falla, propaga el error. Este fallback no elimina ningun campo financiero ni
modifica los filtros.

La SOQL actual ya incluye `OPP_BUS_Vehiculo_de_interes__r.Family` y
`saveRecord()` rellena ambas columnas locales sin consultas N+1. El comando de
sincronización existente permanece sin cambios de interfaz y mantiene sus
rangos, lotes e idempotencia. La implementación local no afirma valores VO que
no estén documentados: antes de activar `contract_verified` se necesita
confirmar los valores permitidos, semántica de nulos y cobertura con una fuente
externa autorizada mediante el diagnóstico read-only.

## Responsable y delegacion

La resolucion funcional es:

1. Normalizar `zona_financiera__c`.
2. Si esta vacia, resolver zona desde la delegacion del propietario.
3. Traducir la zona a una clave tecnica estable de responsable.
4. Mantener la delegacion normalizada como segundo nivel de agregacion.

| Clave | Responsable | Zona |
|---|---|---|
| `zona_carlos` | Carlos | Zona Carlos |
| `zona_cristina` | Cristina | Zona Cristina |
| `zona_irene` | Irene Simon | Zona Irene |
| `zona_nuria` | Nuria Moracho | Zona Nuria |

`Opportunity.OwnerId` no identifica al responsable financiero: identifica al
comercial propietario. Por ello no participa en la seleccion de la regla de
comision. Distintos owners de Alicante y Paterna se agregan bajo `zona_irene`;
Sedavi y Castellon se agregan bajo `zona_nuria`.

Fallback de delegaciones vigente:

- Cristina: Bilbao, Fontellas, Gijon, Pamplona, San Sebastian, Zaragoza,
  A Coruna, Valladolid, Badalona, Manresa, Girona, Lleida, Sant Boi,
  Llica de Valls, Barcelona, Elche, Alcoy y Villareal.
- Nuria: Sedavi y Castellon.
- Carlos: Alcala de Guadaira, Badajoz, Malaga, Malaga Centro, Palma, Sevilla,
  Torrejon de Ardoz, Rivas, Call Rivas, Alcobendas, Collado Villalba, Valencia,
  Murcia y Dos Hermanas.
- Irene: Alicante y Paterna.

No se asigna una zona desconocida por aproximacion.

Para el detalle por delegacion se usa primero
`Owner.USR_SEL_Delegacion__c`. Solo si ese valor esta vacio se usa
`Delegacion_del_propietario__c`. Esta prioridad es la implementacion vigente y
no se cambio durante la auditoria. Como no se obtuvo una exportacion ni la
metadata interna del report, no se afirma que esta agrupacion sea identica a la
dimension de delegacion usada por el report; debe contrastarse con una
exportacion real si se necesita certificar esa equivalencia.

Una zona explicita distinta de las cuatro conocidas no usa el fallback de
delegacion y nunca se asigna automaticamente. Se muestra en el diagnostico
administrativo con sus IDs e importes. Si contiene comision o descuento
financiero, `ready=false` bloquea cierres/exportaciones hasta resolverla.
`General` y `Sin Zona` siguen excluidas por diseno y no se consideran zonas
desconocidas.

La tabla de responsables anterior es la resolucion original por zona. Desde
`2026-12-01`, la atribucion efectiva puede sobrescribirla solo para las
carteras segmentadas descritas en esta adenda: VN financiada es transversal y
VO de Zona Cristina conserva `zona_cristina` como cartera original pero tiene a
Denisse como responsable efectivo. `OwnerId` sigue identificando al comercial
propietario de la Opportunity, no al responsable financiero.

## Formulas

### Carlos y Cristina

Conservan los tres bloques configurables del periodo:

```text
porcentaje financiado = importe financiado / importe total
comision neta = comision financiera - descuento financiero
bloque 1 = comision neta * incentivo financiado
```

Para el bloque 2 solo entran operaciones con interes informado y distinto de
`3,99%`, `4,99%` y `5,99%`:

```text
beneficio valido = comision financiera valida - descuento financiero valido
importe financiado elegible = suma de `importe_financiado` de operaciones con
interes informado y no excluido
rentabilidad = beneficio valido / importe financiado elegible
bloque 2 = beneficio valido * incentivo de rentabilidad
```

El interes solo afecta al bloque 2. La operacion continua en los bloques 1 y 3.

```text
porcentaje garantia = garantia / importe financiado
bloque 3 = garantia * incentivo de garantia
total = bloque 1 + bloque 2 + bloque 3
```

Los tramos se leen de la configuracion efectiva del mes. No se modificaron en
esta auditoria.

### Irene y Nuria

Desde junio de 2026 su regla sustituye completamente los tres bloques:

```text
comision neta = comision financiera - descuento financiero
total = comision neta * 0.005
```

`0.005` equivale a `0,50%`, no a `50%`. Los bloques 1, 2 y 3 quedan en cero y no
se suman al total especial. La configuracion usa las claves tecnicas de zona,
no nombres visibles ni Salesforce User IDs.

### Aplicacion por segmento desde diciembre de 2026

La clasificacion no introduce tramos ni coeficientes nuevos por nombre de
segmento. El servicio agrupa primero por responsable efectivo y segmento,
calcula para cada grupo los mismos bloques configurables y despues consolida
los subtotales por responsable. Los ratios se recalculan sobre las sumas del
segmento; no se selecciona un coeficiente a partir de un ratio combinado de VN
y VO. El total consolidado es la suma de los totales de sus segmentos.

La ausencia de `Inter_s_elegido__c` o un interes excluido sigue afectando solo
al bloque 2. Los bloques 1 y 3 conservan la operacion cuando la fila ya fue
incluida por su segmento y atribucion.

## Payload y UI

El servicio construye una sola coleccion y deriva de ella:

- `segment_summary_rows`: total por responsable efectivo y segmento desde
  diciembre;
- `summary_rows`: total consolidado por responsable cuando hay segmentacion, o
  total historico por responsable antes de diciembre;
- `delegation_rows`: total por responsable efectivo, segmento y delegacion;
- `detail_rows`: Opportunities incluidas con su `Opportunity.Id`;
- `diagnostics`: universo, incluidos, excluidos, sumas economicas, recuentos
  VN/VO y Opportunity IDs en revision.

La UI muestra el desglose de segmentos y una tabla consolidada por responsable;
no se deben sumar ambas tablas. La tabla consolidada puede mostrar la
rentabilidad informativa y el importe financiado elegible B2, pero esos campos
no recalculan incentivos: los bloques se obtienen exclusivamente de los
segmentos. La tabla por delegacion y el detalle presentan segmento, cartera
original, responsable efectivo y delegación sin seleccionar arbitrariamente la
primera cartera cuando hay valores mixtos. El Blade solo presenta valores ya
calculados; las filas en revision no entran en `detail_rows`, pero sus IDs se
conservan en diagnostico.

El XLSX financiero dedicado usa la misma fuente que la pantalla: `Financieros` para
el consolidado histórico, `Financieros detalle` para segmentos/delegaciones y,
cuando hay filas incluidas, `Detalle financieros` con estado de clasificacion,
financiacion, responsable original/efectivo, cartera original y vigencia de atribucion. `Financieros detalle`
identifica el tipo de fila, el denominador elegible B2 y las observaciones de
no suma entre niveles. Los campos `Coeficiente incentivo bloque 1/2/3` conservan
el decimal de configuración; los campos `%` son porcentajes. El endpoint usa el
snapshot candidato/definitivo de `financials` si existe y, en su ausencia, el
calculo live. Si `ready=false`, responde conflicto y no exporta. Un candidato
obsoleto de diciembre no puede saltarse este control por ser una fila
persistida; los snapshots definitivos históricos se conservan.

La exportación general de Dirección y Administración aplica el mismo payload y
las mismas tres hojas cuando está listo. Si `ready=false`, no responde conflicto
por el ámbito financiero: conserva las hojas certificables de los demás ámbitos
y sustituye Financieros por una hoja textual pendiente, sin importes ni celdas
numéricas. La diferencia es únicamente de disponibilidad parcial del libro
general; no relaja la integridad financiera ni cambia el contrato de la
exportación dedicada.

Por redondeo a centimos, la ultima delegacion de un responsable puede recibir un
ajuste maximo de centimos para garantizar:

```text
total responsable = suma de sus delegaciones
```

La suma de comision financiera no requiere ajuste y se conserva exactamente.
Cuando existe, `rounding_adjustment` se muestra en la tabla por delegacion y se
cuenta en el diagnostico administrativo; no modifica las bases economicas.

## Cancelaciones, regularizaciones y alcance de cierre

Esta fase no introduce una política nueva de cancelaciones,
regularizaciones, anulaciones o compensaciones financieras. El scope
Financieros congela las componentes existentes de ventas e incentivos; las
componentes de cancelaciones y ajustes pertenecen al cierre de Comerciales y
no se aplican automáticamente a las atribuciones VN/VO. No se reabre
noviembre ni se invalidan candidatos o snapshots históricos por esta
limitación. Cualquier regularización futura requiere una decisión de negocio,
su propia evidencia y pruebas antes de incorporarse.

En el contrato de cierre, `financials` exige únicamente las componentes
`sales` e `incentives` de `CommercialCommissionClosureService`.
`cancellations` y `adjustments` no son componentes del scope financiero en
esta fase: siguen perteneciendo a Comerciales y no se convierten en una
regularización financiera por el hecho de segmentar VN/VO.

## Rendimiento e integridad operativa

El dashboard carga todas las vigencias que intersectan el mes con una única
consulta local y resuelve las fechas de operación en memoria; las pruebas
sintéticas comprueban que no aparece una consulta por Opportunity. La
exportación mantiene la autorización y los límites existentes y reutiliza un
único payload de snapshot/live. Las mediciones realizadas son locales y
orientativas, no un SLO productivo ni una carga representativa de Salesforce.

## Evidencia historica — conciliacion de julio de 2026

En una auditoria historica anterior a esta fase, tras una sincronizacion
acotada, la comparacion entre la SOQL de contraste y la replica local por
`Opportunity.Id` dio:

- SOQL de contraste Salesforce: 680 IDs.
- Replica local: los mismos 680 IDs.
- IDs ausentes localmente: 0.
- IDs extra localmente: 0.
- diferencias en `Comisi_n_Financiera__c`: 0.
- diferencias en `OPO_DIV_Descuento_financiera__c`: 0.

Los sumatorios coinciden exactamente con el report de referencia. No se pudo
verificar directamente su metadata ni exportar su lista interna de IDs.

| Metrica | Resultado |
|---|---:|
| Operaciones | 680 |
| Importe total | 12.085.921,06 EUR |
| Importe financiado | 5.064.691,00 EUR |
| Comision financiera | 718.638,40 EUR |
| Descuento financiero | 27.086,00 EUR |
| Garantia | 243.080,00 EUR |

Hay 29 operaciones `Sin Zona/General`. Se conservan en diagnostico y quedan fuera
de responsables. Su comision y descuento financiero suman cero, por lo que los
totales economicos incluidos siguen siendo los del universo.

| Responsable | Ops | Comision financiera | Descuento | Total final |
|---|---:|---:|---:|---:|
| Carlos | 259 | 318.593,94 | 5.177,00 | 4.791,84 |
| Cristina | 313 | 290.201,96 | 12.409,00 | 1.350,77 |
| Irene Simon | 54 | 79.035,84 | 8.500,00 | 352,68 |
| Nuria Moracho | 25 | 30.806,66 | 1.000,00 | 149,03 |

Irene se compone de Alicante (32) y Paterna (22). Nuria se compone de Castellon
(4) y Sedavi (21). La suma global final es `6.644,32 EUR` y coincide entre
responsables y delegaciones.

Detalle conciliado por delegacion (`Ops / comision financiera / descuento /
comision final`):

| Responsable | Delegacion | Ops | Comision financiera | Descuento | Comision final |
|---|---|---:|---:|---:|---:|
| Carlos | Alcala de Guadaira | 21 | 40.261,39 | 131,00 | 604,11 |
| Carlos | Alcobendas | 27 | 25.511,23 | 0,00 | 389,97 |
| Carlos | Collado Villalba | 10 | 19.786,39 | 0,00 | 292,80 |
| Carlos | Dos Hermanas | 3 | 2.850,00 | 0,00 | 43,69 |
| Carlos | Malaga | 22 | 21.645,12 | 0,00 | 343,85 |
| Carlos | Malaga Centro | 7 | 6.590,61 | 0,00 | 106,18 |
| Carlos | Murcia | 21 | 26.108,58 | 560,00 | 388,16 |
| Carlos | Palma | 33 | 38.848,00 | 0,00 | 616,80 |
| Carlos | Rivas | 27 | 33.170,00 | 3.430,00 | 445,93 |
| Carlos | Sevilla | 35 | 48.306,58 | 0,00 | 738,81 |
| Carlos | Torrejon de Ardoz | 32 | 36.342,34 | 166,00 | 546,97 |
| Carlos | Valencia | 21 | 19.173,70 | 890,00 | 274,57 |
| Cristina | A Coruna | 25 | 12.243,98 | 1.800,00 | 43,95 |
| Cristina | Alcoy | 13 | 15.280,17 | 0,00 | 76,40 |
| Cristina | Badalona | 7 | 7.262,86 | 0,00 | 36,31 |
| Cristina | Bilbao | 31 | 19.936,18 | 3.190,00 | 74,90 |
| Cristina | Elche | 8 | 8.653,94 | 0,00 | 41,59 |
| Cristina | Fontellas | 25 | 18.293,61 | 1.301,00 | 76,97 |
| Cristina | Gijon | 18 | 17.167,25 | 0,00 | 85,84 |
| Cristina | Girona | 3 | 1.467,20 | 0,00 | 7,34 |
| Cristina | Lleida | 10 | 11.340,60 | 0,00 | 56,70 |
| Cristina | Llica de Valls | 11 | 9.506,77 | 900,00 | 43,04 |
| Cristina | Manresa | 15 | 10.283,17 | 0,00 | 51,41 |
| Cristina | Pamplona | 27 | 14.123,58 | 1.790,00 | 61,14 |
| Cristina | San Sebastian | 12 | 3.364,00 | 900,00 | 12,32 |
| Cristina | Sant Boi | 38 | 66.495,16 | 1.548,00 | 324,74 |
| Cristina | Valladolid | 22 | 24.091,96 | 0,00 | 118,81 |
| Cristina | Villareal | 33 | 43.345,73 | 980,00 | 202,59 |
| Cristina | Zaragoza | 15 | 7.345,80 | 0,00 | 36,72 |
| Irene Simon | Alicante | 32 | 53.084,96 | 8.500,00 | 222,92 |
| Irene Simon | Paterna | 22 | 25.950,88 | 0,00 | 129,76 |
| Nuria Moracho | Castellon | 4 | 688,80 | 0,00 | 3,44 |
| Nuria Moracho | Sedavi | 21 | 30.117,86 | 1.000,00 | 145,59 |

## Causa raiz del descuadre previo

El dashboard anterior se apoyaba en una replica incompleta. La SOQL de
sincronizacion incluia un campo opcional de `Account` no accesible y Salesforce
respondia HTTP 400. El error se sanitizaba antes de llegar al fallback, por lo
que el reintento condicionado al nombre del campo nunca ocurria y la replica no
se refrescaba. La diferencia aproximada observada era `105.128,40 EUR`
(`718.638,40 - ~613.510`), pero el corte anterior de produccion no se conservo y
no es posible atribuir honestamente esa cifra a una lista exacta de IDs.

En aquella auditoria historica, al inicio faltaban los 680 IDs de julio. Tras
el resync de esa auditoria, la comparacion por ID y campos economicos dio cero
diferencias. El
segundo defecto era independiente: Irene/Nuria se seleccionaban por el owner
comercial, por lo que la regla especial no cubria sus delegaciones completas.

## Esquema, verificacion y pendientes de activacion

El cambio añade las migraciones locales
`2026_12_15_090000_add_financial_vehicle_classification_to_salesforce_opportunities.php`
y
`2026_12_15_091000_create_commercial_commission_financial_attributions.php`.
La primera agrega las columnas de staging e indices; la segunda crea la tabla
de vigencias, claves unicas/indices y las dos atribuciones iniciales de Denisse.
Las pruebas locales ejercitan la aplicación y rollback de ambas migraciones;
no se ejecutaron migraciones productivas, despliegues ni sincronizaciones.
El rollback comprobado es acotado: el `down` de la primera migración retira
solo sus columnas e índices nuevos y el de la segunda elimina la tabla de
atribuciones. No se elimina la tabla base `salesforce_opportunities` ni las
tablas de cierre o snapshots; la prueba de migración verifica que esos
artefactos compartidos permanecen y que la funcionalidad local puede
reaplicarse.

La variable `SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED` solo puede
pasar a `true` despues de verificar el contrato externo y su mapeo. Esa
verificacion debe comprobar, como minimo, API name, valores VN/VO, estado de
financiacion, nulos, fecha/corte y cobertura por Opportunity; la implementacion
actual no permite completar esos datos por conjetura. Hasta entonces, el
dashboard de diciembre o posterior queda no listo y el XLSX/cierre se bloquea.

Validar despues que el diagnostico de julio muestre 680 operaciones y los
sumatorios anteriores. Si Salesforce cambia desde el corte auditado, comparar de
nuevo por `Opportunity.Id`; no hardcodear cifras historicas.

### Revisión de configuración organizativa de Comisiones — 2026-12-16

La reorganización mensual de responsables, zonas y objetivos añade procedencia
administrativa y reconciliación de fuentes, pero no cambia las fórmulas
financieras, sus coeficientes económicos ni la fuente de importes. Los
objetivos de beneficio y prima se conservan; una confirmación o evidencia
provisional no puede aprobar ni alterar cierres financieros previamente
certificados.

### Fila de Financieros en la gestión unificada — 2026-12-18

Financieros aparece como una fila del bloque común **Gestión de comisiones**
cuando el ámbito está disponible y el usuario dispone del permiso de
preparación o aprobación correspondiente. La fila reutiliza el estado del
cierre, la fuente/snapshot, el importe y la metadata de aprobación del servicio
de cierres; no construye un dashboard adicional ni cambia el cálculo financiero.

La presentación de `pendiente`, candidato pendiente de aprobación y definitivo
continúa separada de la autorización efectiva del cierre. Los permisos y gates
server-side permanecen intactos. Este ajuste no modifica fuentes, fórmulas,
objetivos, cierres, snapshots, tablas ni datos productivos y no requiere
migración ni configuración nueva.
La conciliacion historica de julio sigue siendo valida como evidencia del
contrato financiero anterior; no certifica la nueva clasificacion VN/VO ni la
sustitucion de Cristina. Una prueba sintetica con `contract_verified=true` solo
comprueba la logica local y no acredita datos Salesforce o productivos.

La operación futura de una sustitución o retorno debe pasar por una acción
administrativa autorizada que invoque el servicio transaccional con cartera,
segmento, fecha efectiva, beneficiario, motivo y actor. No existe en esta
fase un formulario público ni se crea un ReportUser real para Denisse; una
fecha de retorno no se ejecuta por defecto.

La unidad de `Financieros detalle` queda rotulada explícitamente: los campos
`Coeficiente incentivo bloque 1/2/3` conservan el decimal crudo de configuración
(por ejemplo, `0.0125`), mientras la vista muestra ese coeficiente multiplicado
por 100 como porcentaje. Los ratios se identifican con `%` y el bloque 2 usa
`Financiado elegible B2` como denominador. La hoja histórica `Financieros` no
se amplía ni se altera.

## Estabilización de candidatos y atribución temporal — fase 3

Un candidato financiero de diciembre de 2026 o posterior solo es válido si la
configuración vigente mantiene `contract_verified=true` y el snapshot conserva
los marcadores VN/VO, contadores de revisión y desglose exigidos. Si el flag se
desactiva después de preparar el candidato, la pestaña general vacía el
desglose económico, la auditoría no proyecta filas, la exportación dedicada
devuelve conflicto y la exportación general representa Financieros como
pendiente sin importes; la aprobación falla cerrado. Esta revalidación no se
aplica a un snapshot definitivo histórico.

Las vigencias se consultan una vez por informe y `activeIndex()` devuelve solo
una atribución cuando la cartera/segmento no tiene solapamientos. Una transición
debe partir de una fila ancla existente; se mantiene la transacción, el bloqueo
de filas y la unicidad de fecha. No se ejecutaron migraciones, transiciones ni
sincronizaciones productivas.
