# Informe de Stock

Actualizado: 2026-11-30.

## Aislamiento del registro central de rutas — 2026-12-16

El registro compartido `routes/web.php` mantiene las rutas de cada informe
aisladas por su prefijo y middleware de acceso. La ampliación de esta entrega
solo añade endpoints de revisión de cierres bajo `/informes/campanas`; no
habilita acceso a Stock ni cambia sus permisos, filtros o exportaciones.

## Metadatos de sincronización compartidos — 2026-12-10

`ReportSyncRunService` mantiene el comportamiento previo por defecto y solo
permite que un comando con fases aisladas deje un estado técnico parcial en sus
estadísticas. Stock no consume el comando mensual comercial, el roster Store
Manager ni `commercial_delegation_snapshots`; no cambian sus fuentes, filtros,
KPI, snapshots económicos, permisos ni exportaciones.

## Alcance del contrato mensual — 2026-12-01

Esta entrega no modifica Stock. `MonthlyOperationalPeriod`, las allowlists de
Leads/Intereses y Campañas y la entrada adicional de configuración Salesforce
no son consumidos por Stock; no cambian sus fuentes, fechas, filtros, KPI,
recomendaciones, permisos, migraciones ni snapshots económicos.

## Recuperación segura de la migración de identidad

La migración `2026_11_16_090000_add_merge_tracking_to_stock_delegations` es
idempotente y reconoce una ejecución parcial: valida la columna
`merged_into_id`, el índice operativo, la FK y los dos guards de autoenlace
antes de modificar nada. Solo crea componentes ausentes y aborta ante una
definición incompatible. Laravel registra la migración únicamente cuando
`up()` termina correctamente; no debe insertarse ninguna fila manualmente en
`migrations`.

El procedimiento productivo requiere una ventana aprobada y una cuenta de
despliegue con permisos para `ALTER TABLE`, `CREATE TRIGGER` y lectura de
metadatos. Antes de continuar deben conservarse evidencias de solo lectura:
versión del motor, `SHOW CREATE TABLE stock_delegations`, índices, FK, triggers,
`COUNT(*)`, `COUNT(merged_into_id)` y las capacidades/referencias relevantes.
Después se ejecuta el `migrate` normal de Laravel y se repiten las mismas
comprobaciones, verificando además los dos triggers y que no se hayan creado
fusiones inesperadas.

Un error 1419 no se solventa ocultando la migración ni desactivando el binary
logging. El DBA debe autorizar la capacidad de crear triggers en ese servidor
—o una configuración temporal de confianza fuera de la aplicación— y
restaurarla conforme a la política de replicación. Si la definición de algún
componente no coincide, la migración falla sin reemplazarlo. No se recomienda
ejecutar `migrate:rollback` en producción después de haber aplicado fusiones:
el rollback de la columna eliminaría la relación histórica; el plan seguro es
mantener el esquema y revertir únicamente el código mediante el procedimiento
de release aprobado.

## Fuentes y fotografía local

- Inventario: Salesforce `Product2`.
- Ventas: Salesforce `Opportunity`, congeladas en
  `salesforce_sale_snapshots`.
- Logística: `Logistica__c`.
- Capacidades: importación CSV/XLSX y `stock_delegations`.
- Histórico: `stock_daily_snapshots`.

## Identidad operativa de delegaciones

`Product2.PRO_BUS_Delegacion__c` es la identidad externa estable cuando está
informada y `PRO_BUS_Delegacion__r.Name` conserva el nombre recibido. El
normalizador común resuelve nombre canónico, clave, grupo y zona. En la regla
vigente, `HR Motor Rivas-Vaciamadrid` converge en `Rivas`; `HR Motor
Villarreal`, `Villarreal` y la grafía histórica `Villareal` convergen en
`Villarreal/Almassora`. `HR Motor Málaga Santa Bárbara` permanece como identidad
independiente, sin capacidad, grupo o zona inferidos.

Solo una fila con `stock_delegations.merged_into_id IS NULL` es operativa. Una
consolidación controlada conserva la fila histórica, mueve a la raíz las
referencias de vehículos, snapshots de stock, snapshots de venta y alertas de
disponibilidad, y deja la fila origen inactiva; no borra historia ni escribe en
Salesforce. Dashboard, capacidades, calidad y alertas consultan únicamente
raíces operativas, por lo que stock y capacidad se agregan una sola vez. Las
fórmulas de inventario, ratios, recomendaciones y ventas no cambian.

El resolver prioriza Salesforce ID y recorre `merged_into_id` hasta la raíz. Si
una regla de alias ya conoce una fila canónica pero la reparación todavía no se
ha aplicado, usa esa fila sin transferir silenciosamente el Salesforce ID del
duplicado. Así el sync ordinario no recrea la duplicidad ni ejecuta por sí mismo
la reparación histórica.

`merged_into_id` no es asignable de forma masiva por Eloquent. La reparación
bloquea las filas candidatas, exige una raíz operativa, rechaza capacidades o
Salesforce IDs incompatibles, destinos inexistentes, destinos ya fusionados y
ciclos de dos o más filas. La FK acredita existencia del destino. MySQL/MariaDB
y SQLite usan triggers `BEFORE INSERT/UPDATE` para impedir el autoenlace;
PostgreSQL usa `CHECK`. Se eligieron triggers en MariaDB porque el motor rechaza
el `CHECK` que referencia su clave `AUTO_INCREMENT`. La base de datos no puede
garantizar por sí sola la ausencia de ciclos multirregistro: esa garantía
pertenece al servicio transaccional. SQL privilegiado que eluda el servicio
podría crear uno y debe quedar restringido operativamente.

La reparación administrativa emite una línea JSON con prefijo
`STOCK_DELEGATION_IDENTITY_REPAIR`. En modo predeterminado `dry-run`, cada regla
devuelve el destino y los orígenes candidatos, capacidades e identidades
Salesforce observadas, recuentos de referencias en vehículos, snapshots,
alertas de disponibilidad y alertas operativas, además de `status` (`not_found`,
`conflict`, `pending` o `already_consolidated`) y las operaciones pendientes.
Este informe no escribe datos. `--apply` solo consolida tras pasar las mismas
comprobaciones dentro de la transacción y marca `writes_performed=true`; una
alerta operativa abierta de la identidad origen impide considerar la regla ya
consolidada y se reconcilia al aplicar. El JSON es evidencia de auditoría local,
no una certificación de datos productivos ni una consulta a Salesforce.

La réplica compartida de Opportunity materializa `Captador_de_cita__c` y su
nombre relacionado como `appointment_setter_id` y `appointment_setter_name` para
atribuciones futuras. No intervienen en fuentes, cálculos, KPIs ni presentación
de Stock.

La ruta administrativa del roster de Contact Center está restringida a
administradores y solo mantiene identidad/vigencia para el refresco local de
Users; no altera las fuentes, cálculos ni KPIs de Stock.

El lector administrativo provisional de Interests de octubre de 2026 no
participa en Stock. La evidencia F2/F2M/F5 aislada no modifica inventario,
ventas, snapshots, cálculos, filtros, auditoría ni exportaciones.

El lector mensual administrativo de noviembre mantiene la misma separación: su
validación, flag y revisión locales no cambian fuentes de inventario o ventas,
snapshots, cálculos, filtros, auditoría ni exportaciones de Stock, ni acreditan
cobertura histórica.
El refresco opcional F2/F2M/F5 del mes abierto permanece aislado y deshabilitado
por defecto: no modifica fuentes de Stock, snapshots, cálculos, KPI, filtros,
auditoría ni exportaciones.

El stock actual considera `Disponible`, `Reservado` y `Bloqueado`. Las ventas no
se reconstruyen con el Product2 actual: el snapshot conserva los valores
económicos del momento de la venta y posteriormente solo se reconcilia su
validez contra Opportunity.

La cabecera muestra período de ventas, fuente y corte de la fotografía local. La
versión de reglas no ocupa una pill visual independiente.

## Ventas válidas y duplicados

Una venta válida requiere:

- RecordType Venta o Cambio;
- contrato CV firmado;
- fecha de firma informada y dentro del período analizado;
- etapa distinta de `Cerrada Perdida`;
- vehículo de interés informado.

`Cerrada Perdida` queda fuera de ventas, rotación, rankings y recomendaciones.

Si un vehículo tiene varias ventas base-válidas:

1. se conserva la firma más reciente;
2. las anteriores quedan como `duplicate_not_selected` y guardan la Opportunity
   seleccionada;
3. si varias comparten exactamente la fecha más reciente, todas quedan como
   `duplicate_ambiguous`, no suman y requieren revisión en Salesforce;
4. `LastModifiedDate` no se usa como desempate.

Los snapshots invalidados se conservan para auditoría y no reescriben sus
importes congelados.

## Universo y antigüedad

Para contexto y capacidad se usa todo el stock Disponible, Reservado y
Bloqueado. Para proponer traslados se usan únicamente vehículos Disponibles y
operativos.

Todos los Disponibles operativos se evalúan. Los 60 y 90 días son niveles de
urgencia, no filtros de entrada:

| Prioridad | Regla principal |
|---|---|
| Normal | menos de 60 días y sin otra señal prioritaria |
| 60 días | desde 60 días |
| 90 días | desde 90 días o señales fuertes configuradas |

Los tramos del resumen son excluyentes: 0–59, 60–89, 90–119, 120–180, más de
180 y Sin fecha. Su suma debe coincidir con el stock total filtrado.

## Catálogo canónico

Salesforce es el catálogo de referencia. `stock:sync-salesforce-catalog` lee los
picklists activos de `Product2` y los guarda en `stock_catalog_values`. Los
aliases locales solo relacionan variantes históricas con un valor oficial
activo; no constituyen un segundo catálogo.

Para cada dimensión se conserva:

- valor bruto;
- valor normalizado;
- valor canónico;
- regla aplicada.

`salesforce_vehicles.catalog_normalization` mantiene esa traza. Valores no
operativos como pruebas, formación o fuera de stock se excluyen de rankings y
recomendaciones, pero siguen ocupando capacidad cuando forman parte del stock
real.

## Ranking y plan de traslados

Cada vehículo muestra:

1. destino ideal teórico;
2. segunda alternativa;
3. tercera alternativa;
4. destino ejecutable asignado por el plan conjunto, si existe.

El ranking compara primero marca, modelo y combustible; después usa
kilometraje/similitud y el score de ventas, rotación, segmento, precio y stock
existente. La matriculación todavía no participa porque no se ha confirmado su
API Name exacto en Salesforce.

Un destino teórico puede estar completo. En ese caso se muestra como no
ejecutable, con exceso previsto y plazas que habría que liberar. El plan conjunto
consume capacidad virtualmente y nunca asigna más vehículos que plazas libres.
No crea reservas persistentes, órdenes logísticas ni cadenas automáticas entre
tiendas.

La conciliación visual separa:

- contexto: total, disponibles, reservados y bloqueados;
- evaluación: disponibles evaluados, catálogo no operativo y sin alternativas;
- plan: asignados y sin asignar por capacidad;
- urgencia: normal, 60 días y 90 días.

## Planificador de traslado dirigido

La pestaña Recomendaciones incluye una simulación read-only en la que el usuario
elige delegación de origen, delegación de destino y número de vehículos. No crea
órdenes, reservas, movimientos, cambios de delegación ni escrituras en
Salesforce; tampoco persiste la propuesta ni modifica capacidades.

El universo dirigido se obtiene de la fotografía local completa, sin aplicar los
filtros generales de la pantalla. Solo incluye vehículos `is_in_stock=true`, en
estado `Disponible`, pertenecientes al origen seleccionado y operativos según
`StockCatalogNormalizer`. Reservados, Bloqueados, otras delegaciones y valores
de catálogo no operativos quedan excluidos.

Cada candidato se evalúa directamente contra el único destino seleccionado. La
evaluación reutiliza la misma implementación vehículo→delegación, estadísticas
de 120 días, normalización, pesos y penalización por falta de histórico que el
motor general; no recorre el resto de destinos ni replica la fórmula. La
ordenación es determinista:

1. score comercial descendente;
2. prioridad de Stock descendente (`priority`, `review`, `normal`);
3. días en stock descendentes;
4. matrícula o, si falta, ID estable ascendente.

La capacidad del destino es informativa. Se muestran stock actual, capacidad,
plazas libres, unidades solicitadas y propuestas, stock y ocupación previstos y
exceso actual/proyectado. Un destino lleno, sobreocupado o sin capacidad
configurada sigue siendo evaluable y nunca recorta la lista; el stock previsto
usa exclusivamente los vehículos realmente propuestos. Cada simulación queda
limitada a 150 vehículos, el mismo máximo de renderizado soportado por la página,
para acotar respuestas manipuladas.

Este flujo no sustituye al plan general “Vehículos propuestos para traslado”. El
plan general sigue buscando alternativas para cada vehículo y consumiendo
capacidad virtual conjunta; el simulador dirigido fija un único destino y no usa
la capacidad como criterio de ejecución. Ambos comparten exclusivamente el
scoring y la clasificación de prioridad. Durante una petición de simulación no
se calcula ni renderiza el plan general; un enlace permite volver a él. Así el
cálculo dirigido escala con candidatos del origen × un destino, sin pagar el
recorrido por todas las delegaciones.

## Capacidad, ratios y calidad

- Capacidad libre = plazas totales − stock total.
- Ocupación = stock total / plazas totales.
- Si una delegación tiene stock cero, el ratio ventas/stock es no disponible; no
  se sustituye por el número de ventas.
- Las alertas visuales usan todo el stock, no la muestra filtrada.
- El nombre de delegación aplica un filtro común a stock, ventas y rankings.

### Período octubre de 2026 y ratio ventas/stock histórico

El enlace «Octubre 2026» conserva la pestaña activa y fija
`date_from=2026-10-01` y `date_to=2026-10-31`. Las ventas válidas se leen de
`salesforce_sale_snapshots` por `signed_date` dentro de ambos extremos; el
histórico del denominador se lee de `stock_daily_snapshots` por las mismas
fechas y filtros de stock. No consulta Salesforce ni el lector provisional de
Interests.

Para conservar esa inclusión en campos locales con cast de fecha, ambas
consultas aplican el intervalo semiabierto `[date_from, date_to + 1 día)`: el
31 de octubre permanece incluido y el 1 de noviembre queda fuera. Esta es la
representación de consulta del rango civil elegido, no un cambio de fuente ni
de fecha pivote.

El ratio `ventas/stock` usa `ventas válidas / promedio diario de Disponibles`
únicamente cuando las instantáneas diarias cubren al menos el 80 % de los días
esperados del período (extremos incluidos). Si `date_to` es anterior a hoy y
esa cobertura es insuficiente, el denominador y el ratio son `null` y la
interfaz informa «sin datos suficientes del período». No se sustituye por el
stock actual ni se presenta una aproximación histórica. Con período actual o
futuro, el fallback existente al stock Disponible actual continúa marcado como
aproximación cuando falte histórico; un denominador cero también deja el ratio
no disponible.

La media incorpora cada fecha que sí tiene snapshot dentro del rango: si esa
fecha no contiene ninguna fila en estado `Disponible`, aporta cero al
denominador. Una fecha sin snapshot no se interpreta como cero; reduce la
cobertura y puede hacer que el ratio histórico quede no disponible.

Las tarjetas de inventario actual siguen describiendo la fotografía vigente de
`salesforce_vehicles`, incluso al consultar ventas o snapshots de octubre. La
selección de fechas no acredita que existan snapshots completos ni ventas
históricas correctas: esa cobertura se comunica mediante el ratio disponible o
su estado de indisponibilidad y requiere contraste operativo separado.

Calidad del dato incluye, entre otros, entradas/delegaciones/catálogos ausentes,
entregados que continúan en stock, firmas inconsistentes, `Cerrada Perdida`,
duplicados de venta, entradas futuras, tiendas sin capacidad, variantes de
catálogo y valores no operativos.

Exportación: `/informes/stock/exportar/calidad-dato.xlsx`.

## Rendimiento

- El universo se calcula antes de paginar.
- Recomendaciones materializa perfiles compactos globales y desarrolla motivos
  completos solo para la página visible.
- La pestaña Capacidades no construye el dataset analítico.
- Calidad se calcula únicamente cuando la sección lo necesita.
- Las consultas de ventas seleccionan columnas concretas y evitan hidratación
  innecesaria.

## Operación

El sincronizador compartido del snapshot directo Opportunity→Interest registra
ahora `reference_fingerprint` en las estadísticas de su ejecución completada.
Esta evidencia se utiliza para la publicación de Campañas y no modifica las
filas de Opportunity o venta usadas por Stock, sus snapshots, universo,
deduplicación, fechas, fórmulas ni exportaciones.

```bash
php artisan stock:sync-salesforce-catalog
php artisan stock:sync-daily --sales-days=180 --logistics-days=365
```

Scheduler vigente: 03:30 `Europe/Madrid`, con
`stock:sync-daily --sales-days=14 --logistics-days=30` y bloqueo de solapamiento
durante 120 minutos.

El sincronizador parcial de ventas de Stock selecciona y materializa también
`Opportunity.CreatedDate` y `Opportunity.LastModifiedDate` como `created_date` y
`salesforce_last_modified_at`. Estos metadatos temporales son necesarios para
que las filas creadas inicialmente por Stock puedan participar posteriormente
en herramientas acotadas por fecha, sin alterar las reglas ni el universo de
ventas.

### Exclusión mutua de identidades y capacidades

Los escritores que pueden crear una delegación o cambiar asociaciones/capacidad
comparten `StockDelegationMutex`: sincronización de vehículos, captura de nuevos
snapshots de venta, consolidación, importación de capacidades y edición manual.
El lock `stock:delegation-writes` se adquiere antes de cada transacción protegida.
El comando diario mantiene el orden único `stock-analysis-daily-sync` → mutex de
delegaciones; ninguna ruta adquiere esos locks en orden inverso.

Producción debe usar el mismo store compartido para todos los procesos y
réplicas. Se admiten `database`, Redis, Memcached o DynamoDB; `file` y stores en
memoria fallan cerrado. `.env.example` recomienda `database`, que requiere las
tablas compartidas `cache` y `cache_locks`. La configuración predeterminada es
espera de 5 segundos, limitada por código a 30, y TTL de 14.400 segundos; en
producción se rechaza un TTL inferior a 10.800 segundos. La ventana supera el
lock exterior de dos horas del sync diario. Ante contención se rechaza la
operación completa y el operador reintenta después; no hay espera indefinida.
La liberación comprueba el token de propietario y `finally`; una terminación
fatal depende del TTL, por lo que antes de elevar una ventana operacional por
encima de cuatro horas debe elevarse también el TTL y medirse la duración real.

### Despliegue, respaldo y reversión controlados

No se ejecuta la reparación durante el despliegue automático. El procedimiento
recomendado es: crear un backup restaurable de `stock_delegations`, las cuatro
tablas referenciantes y `operational_alerts`, aplicar la migración, verificar que
todas las réplicas
comparten el store de locks, limpiar la caché de configuración y ejecutar
primero `stock:repair-delegation-identities` sin `--apply`. Tras contrastar IDs,
capacidades y recuentos de Rivas/Villarreal, una ventana aprobada puede ejecutar
una sola vez `--apply` y repetir después el dry-run para comprobar idempotencia.
La consolidación también reconcilia alertas abiertas duplicadas y cierra las
alertas falsas cuando la raíz ya tiene stock Disponible.

```bash
php artisan migrate --force
php artisan optimize:clear
php artisan stock:repair-delegation-identities
php artisan stock:repair-delegation-identities --apply
php artisan stock:repair-delegation-identities
```

Si `--apply` no se ejecutó, se puede revertir código y migración. Si ya movió
referencias, no existe split automático: restaurar el backup coherente o aplicar
un plan SQL revisado que revierta conjuntamente delegaciones y referencias; no
borrar filas históricas ni intentar reconstruirlas desde nombres. Un rollback
solo de código o columna después de consolidar perdería trazabilidad y no es un
procedimiento válido.

## Controles de catálogo y venta (2026-08-11)

- La fecha de matriculación verificada en el describe de `Product2` es
  `PRO_DAT_Fecha_de_matriculacion__c` (tipo `date`, nillable). Se sincroniza
  localmente como `salesforce_vehicles.registration_date`; no altera pesos ni
  fórmulas del ranking hasta contar con una regla funcional explícita.
- Una venta solo es válida si dispone de firma y fecha de firma. La ausencia de
  fecha queda auditable como `missing_signed_date` y no entra en ventas,
  rotación ni recomendaciones.
- Los aliases solo se aplican cuando tienen estado `approved`, apuntan a un
  valor `Product2` activo y han quedado auditados con usuario, fecha y motivo.
  Los aliases heredados quedan `legacy_unverified` hasta su aprobación manual.
  La aprobación exige el permiso independiente
  `stock.catalog_aliases.approve`; Administrador/IT lo tiene por defecto.
- La fotografía diaria se actualiza de forma transaccional e idempotente: al
  repetir la misma fecha conserva una única fila por vehículo y retira filas
  de vehículos que ya no pertenecen al stock de esa fotografía.

Pendiente funcional: la fuente local no define inequívocamente qué estados de
`Logistica__c` constituyen “logística activa”. No se ha inventado esa condición
ni se ha alterado el score/recomendación hasta validar el universo operativo.

Archivos principales:

- `app/Services/Reports/Stock/StockDashboardDatasetService.php`;
- `app/Services/Reports/Stock/StockRecommendationService.php`;
- `app/Services/Reports/Stock/StockSaleValidityService.php`;
- `app/Services/Reports/Stock/StockCatalogNormalizer.php`;
- `app/Services/Reports/Stock/SalesforceStockCatalogSyncService.php`.

## PR #92 — alcance compartido de reconciliación Interest

La presencia Interest usada por `SalesforceOpportunityInterestReconciliationService`
se fija a la generación publicada. El cambio pertenece a evidencia compartida de
relaciones Opportunity; no modifica en este diff cálculos, pestañas, filtros,
antigüedad ni exportaciones de Stock. El mapeo conservador incluye Stock por su
fuente Opportunity compartida. No se declara por ello una certificación nueva de
KPIs o snapshots de Stock.
[Contrato y pendientes de regresión](salesforce-interest-generations.md).

### Recuperación diagnóstica progresiva de Interests (2026-11-03)

La recuperación diagnóstica por períodos de Interests no modifica cálculos,
filtros, antigüedad, universo ni resultados oficiales de Stock. Sus diferencias
y vista provisional permanecen aisladas; una fuente no certificada continúa
bloqueada y no puede sustituir la generación Interest publicada.

### Revisión de autorización compartida — 2026-11-30

La habilitación del Resumen e Intereses y de las pestañas de Comisiones no
modifica la fuente, filtros, cálculos, snapshots ni exportaciones de Stock.

### Revisión de Resumen Ejecutivo mensual — 2026-11-30

El hotfix no modifica la fuente Opportunity, cálculos, filtros, snapshots,
cierres ni exportaciones de Stock. La inversión de campañas y las métricas
mensuales del resumen permanecen separadas del universo de este informe.

### Revisión transversal de organización de comisiones — 2026-12-16

El panel mensual de responsables y objetivos de Comisiones conserva separado
el universo de Stock. No modifica Opportunity, atribución física, cálculos,
filtros, snapshots, cierres ni exportaciones, y las confirmaciones
provisionales de responsables no se presentan como evidencia de Stock.
### Alcance de la PR 158

La PR 158 no cambia los cálculos, filtros, atribución, snapshots ni exportaciones de Stock. Las columnas de procedencia física añadidas a Oportunidades solo sirven para trazabilidad de comisiones y no modifican los resultados publicados de este informe.

### Aislamiento de la exportación ejecutiva de Delegaciones y preparación extraordinaria — 2026-12-18

La ruta añadida en `routes/web.php` solo sirve la exportación ejecutiva de
Comisiones → Delegaciones. No consume ni modifica Opportunity, atribución,
cálculos, permisos, cierres o exportaciones del informe de Stock.

Las rutas POST de preparación y aprobación extraordinarias pertenecen
exclusivamente a Comisiones → Delegaciones para noviembre de 2026. No añaden
acciones, fuentes, permisos, cierres ni datos al informe de Stock.

### Aislamiento de la clasificación financiera VN/VO — 2026-12-21

La integración de comisiones financieras añade campos de staging local a
`SalesforceOpportunity` para la atribución VN/VO. No cambia la fuente, el
universo, los filtros, cálculos, cierres, snapshots, permisos ni exportaciones
de Stock; el flag Salesforce permanece cerrado y no se ejecuta una
sincronización externa desde esta PR.
#### Impacto transversal de la gestión de comisiones — 2026-12-21

`routes/web.php` añade únicamente la ruta protegida de ajustes bajo el prefijo
de Comisiones. El informe de Stock no consume esa ruta ni cambia su universo,
cálculos, permisos, cierres o exportaciones.
