# Decisiones técnicas

## 2026-12-24 — contrato Family exacto y diagnóstico sobre el universo común

Se centraliza en `FinancialVehicleClassificationResolver` la resolución de
`Product2.Family` y `Importe_financiado__c`. `Nuevo` → `vn`, `Ocasión` y
`Seminuevo` → `vo`, y Family `null`/vacía → `vo` solo si la relación Product2
fue recuperada. La familia original permanece en `raw_payload`; valores
`Moto`, `Renting`, `Depósito`, desconocidos, omitidos o relaciones incompletas
quedan pendientes. La comparación solo hace `trim` y normalización de
mayúsculas/minúsculas, sin heurísticas.

`FinancialVehicleClassificationDiagnosticService` ya no mantiene una consulta
o atribución paralela: consume `FinancialCommissionDashboardService::diagnosticRows()`
para compartir fecha de firma, etapa/tipo, universo, exclusiones y resolución
temporal de beneficiario. El resolver añade razones explicativas sin publicar
un cálculo ni consultar Salesforce. Esto permite auditar una discrepancia entre
el Family actual en `raw_payload` y la columna local materializada sin duplicar
la economía del dashboard.

La resincronización de un periodo abierto usa el modo por rango existente, que
relee Opportunities cuyo alta, reserva o firma cae en el rango y por tanto puede
detectar un cambio de Product2 aunque no cambie `Opportunity.LastModifiedDate`.
`--modified` solo cubre cambios descubiertos por `LastModifiedDate` y no es el
procedimiento único para Family. No se añade N+1 ni un scheduler global.

La exclusión de VN no financiada se aplica únicamente con `status=not_financed`
y `importe_financiado` numérico igual a cero; un estado contradictorio con
importe nulo/negativo sigue bloqueado y no se presenta como cero. El flag
`SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED` continúa en `false` y
mantiene el comportamiento fail-closed; no restaura la lógica anterior, no
habilita heurísticas y no autoriza una sincronización productiva.
## 2026-12-23 — fallback mensual acotado y separación lectura/auditoría en Campañas

La lectura de Campañas conserva la fuente oficial como primera opción. Solo
cuando esa fuente no puede abrirse y la petición coincide exactamente con el
primer día de un mes habilitado, el backend puede probar la proyección mensual
activa de atribución; una fecha final vacía o del mismo mes no permite ampliar
el universo. Esta precedencia evita que un rango arbitrario seleccione una
fuente provisional distinta. La proyección mensual es independiente de F2/F5 y
no los certifica: exige sus propios puntero, contrato UTM v2, evidencia
económica y fingerprint de relaciones.

El permiso para leer el dashboard se centraliza en
`ReportUserAccess::canViewCampaigns()`, por lo que un rol funcional admitido
como Marketing puede leer KPI provisionales sin recibir permisos de escritura.
La auditoría de atribución operativa se mantiene deliberadamente más
restrictiva: sus endpoints JSON y CSV con `source=operational` requieren
Administración o Dirección. Así se separa el consumo funcional del dataset de
la exposición de evidencia agregada para auditoría; no se abren la auditoría
KPI individual ni su CSV.

La tarea diaria reclama seis dependencias en orden y solo prepara la atribución;
la activación sigue siendo una decisión separada, con autoactivación apagada por
defecto. La alineación de **Limpiar filtros** (`grid-column: 5 / -1`) es
presentacional y no comparte efectos con el contrato de datos.

## 2026-12-23 — default visual y allowlist móvil de Campañas

La interfaz de Campañas inicia en `consolidated` y **Limpiar filtros** vuelve a
ese ámbito; un `business_scope` explícito de la URL conserva prioridad. Esta
decisión visual no cambia el contrato fail-closed del backend: una petición que
omite el parámetro sigue normalizándose a `hr_motor`.

El periodo implícito termina en el último día completo de `Europe/Madrid` y el
primer día del mes no solicita un resumen sin observación completa. Para evitar
flags mensuales nuevos, `MonthlyOperationalPeriod` acepta el token explícito
`current`, que resuelve el mes natural de Madrid al leer la allowlist. El token
solo habilita selección; no certifica un run, cobertura, atribución ni KPI.

Los diagnósticos de sync y atribución añadidos al dashboard son lecturas locales
agregadas y sujetas al permiso existente. No autorizan sincronizaciones, no
exponen PII y no cambian fórmulas, snapshots, cierres ni permisos.

## 2026-12-23 — campos opcionales en la presentación de snapshots históricos

Los campos añadidos al dashboard no pueden asumirse presentes en snapshots
anteriores. Para `appraiser_speed.exit_operation_type`, la vista usa
coalescencia nula y muestra `—` si la clave falta o vale `null`; solo un valor
explícito puede aparecer como `Venta` o `Cambio`. Esta decisión evita tanto el
error HTTP 500 como una clasificación histórica inventada.

La frontera de evidencia no se mueve: el dashboard live conserva su resolución
actual, los snapshots candidatos/definitivos/extraordinarios siguen siendo la
fuente autorizada de su período y el exportador conserva sus columnas e
importes. No se añade una consulta Salesforce, no se reconstruye un snapshot y
no se relajan permisos o comprobaciones de integridad. La prueba de regresión
lee el HTML y el OOXML generado, incluyendo la fila vacía de nueve columnas,
para demostrar que la corrección no cambia la economía publicada.

## 2026-12-24 — desglose de penalizaciones comerciales solo de presentación

La visibilidad económica se resuelve en la capa de presentación a partir de
los campos ya existentes del dashboard o snapshot. `discount_penalty_amount`
es el importe nominal anterior al tramo de entregas; su impacto visible se
deriva como `discount_penalty_amount * delivery_bracket_percent / 100`.
`total_penalties` mantiene su contrato vigente —garantías, reseñas y
financiación posteriores al tramo— y no vuelve a incluir el descuento. El
`Impacto pen. total` mostrado es la suma informativa de ambos conceptos y
nunca alimenta `final_commission`.

La misma semántica se usa en pantalla, detalle y XLSX. Las columnas de
descuentos y garantías son visibles por defecto; reseñas, financiación y
cancelación financiera siguen visibles y el selector/ordenación numérica
continúan activos. Si falta un importe o el porcentaje del tramo, se muestra
`Pendiente` en vez de convertir una ausencia histórica en cero. No se
recalcula ni modifica un snapshot y no se consulta Salesforce durante la
lectura.

## 2026-12-23 — cierre mixto y regularización reconciliada por operación

La autorización histórica de Delegaciones se resuelve por fila física. El
payload guarda `historical_store_keys` solo para las incidencias locales
afectadas y `accepted_totals` con una única entrada por cada tienda: las filas
históricas usan `store_manager_operational_total` y las calculadas usan
`total_commission`. La validación de aprobación aplica el contrato operativo
solo al primer grupo y el contrato económico ordinario al segundo; una
incidencia económica o una identidad duplicada mantiene el bloqueo.

El importe original de `appraiser_speed` no se confía al formulario. La fuente
primaria es el detalle único de la operación en el snapshot definitivo de
Comerciales; una regularización previa solo se reutiliza si ya conserva esa
reconciliación confiable. Un snapshot agregado sin detalle por operación es
insuficiente y se rechaza hasta que exista evidencia externa autorizada. Esta
decisión evita convertir un agregado de varias operaciones en el importe de
una sola y conserva la idempotencia sin ejecutar pagos.

## 2026-12-22 — contratos fail-closed de Comisiones y regularización separada

La rapidez de Tasadores usa la identidad del vehículo entrante cuando un
`Cambio` es la compra de origen (`appraised_vehicle_id`/
`appraised_vehicle_plate`) y la identidad saliente cuando la operación es la
salida (`vehicle_interest_id`/`vehicle_plate`). ID y matrícula se tratan como
evidencia conjunta: una contradicción bloquea la coincidencia. Las filas
duplicadas no abren un nuevo ciclo físico sin una adquisición posterior a la
salida anterior.

La autorización histórica de Delegaciones no es una certificación técnica. El
payload técnico queda inmutable, incluidos `NULL`, estados e incidencias; la
autorización guarda por separado el total operativo completo, su desglose,
huella, actor, motivo y referencia. Solo cubre incidencias históricas locales
explícitas, mantiene bloqueos económicos/globales y no marca componentes
bloqueados como verificados. El caso extraordinario de Castellón continúa
limitado a noviembre de 2026.

La exportación financiera reutiliza un único resolvedor: snapshot definitivo,
candidato íntegro o live provisional sin cierre congelado. Un definitivo nunca
se reconstruye. Si Financieros no es certificable, la exportación general
mantiene los demás ámbitos y presenta una hoja sin importe económico. Los
valores económicos nulos bloquean el payload; no se convierten en cero. VN/VO
requiere clasificación explícita de Salesforce, por lo que
`SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false` conserva el
bloqueo desde diciembre y no activa heurísticas.

Las regularizaciones son una segunda capa auditada, no una mutación del
snapshot: el servicio verifica evidencia local read-only, exige mes de
aplicación abierto y explícito, usa una clave canónica y bloquea equivalentes
históricos con evidencia incompleta. `authorize` y `apply` son estados
separados; `apply` solo registra la confirmación externa y nunca ejecuta pagos.

## 2026-12-16 — revisión aditiva de cierres y cobertura operacional por cuenta

Los meses económicos cerrados no se reabren para corregir una cuenta o una
campaña. La corrección se prepara en
`campaign_investment_closure_reviews` y sus filas, con versión, base de
versión/snapshot, motivo, cutoff, tipo de fuente, evidencia y aprobación
administrativa. La lectura aplica todas las versiones aprobadas en orden sobre
una copia derivada del snapshot; el snapshot
certificado, su versión y sus eventos originales permanecen inmutables. La
invalidación de caché ocurre al aprobar, no al preparar, para conservar el
resultado anterior hasta que la nueva evidencia esté lista.

Las métricas de proveedor solo se admiten cuando una ejecución completada
declara la plataforma, cuenta y rango mensual, y sus importes coinciden con el
histórico local. Una corrección manual requiere referencia de autorización y
se conserva como `manual_adjustment`, sin atribuirla a Meta o Google. La
aprobación vuelve a comprobar la base versionada para rechazar carreras y
correcciones preparadas contra un snapshot obsoleto.

La atribución operativa mensual usa el ámbito Consolidado para preparar una
versión común y vuelve a aplicar el ámbito seleccionado al leer. Así se evita
construir un run por negocio con duplicados y se conserva la identidad real por
plataforma/cuenta. La disponibilidad abierta y cerrada se calcula por mes,
plataforma y cuenta; un run de otra cuenta no acredita cobertura y una cuenta
faltante se expone como parcial/bloqueada, nunca como cero, sin descartar la
cobertura válida de otro mes. Esta decisión no altera el
builder oficial protegido para reconstrucciones directas en meses cerrados:
las actualizaciones históricas deben pasar por staging versionado y aprobación.
## 2026-12-18 — readiness live y contratos de fórmula por ámbito

La preparación de un candidato inválido se decide con readiness live del
ámbito activo, pero la pantalla continúa leyendo los importes del snapshot
candidato o definitivo. Solo se construye el dashboard live necesario para el
ámbito activo; un definitivo no se recalcula y un usuario sin permiso de
preparación no provoca una lectura live adicional cuando ya existe snapshot.

La compatibilidad de versión se centraliza en una única regla reutilizable:
solo Comerciales, Delegaciones y Área Manager tienen validación de fórmula por
periodo. Financieros, Call Center y Contact Center conservan sus contratos de
aprobación actuales. La existencia del snapshot, componentes, integridad y
permisos no se relaja. Un rango contractual personalizado de Call Center
bloquea la preparación y la re-preparación en la interfaz, además del control
server-side existente.

## 2026-12-18 — estados económicos de Delegaciones y candidato único de aprobación

La presentación ejecutiva de Delegaciones mantiene categorías visibles
mutuamente excluyentes (`calculated`, `definitive`, `operational_provisional`,
`partial_estimate` y `no_visible_amount`) y separa de ellas el contador
`pending_certification_count`. Así, un importe operativo provisional o una
estimación parcial puede ser visible sin ser certificable, mientras que la
ausencia de importe se contabiliza aparte. El subtotal aritmético parcial se
calcula sobre todas las filas numéricas del campo fuente y solo sirve para
auditoría; el parcial visible se limita a cero y aparece una sola vez.

Pantalla y XLSX reutilizan la misma proyección para evitar divergencias de
contadores y subtotales. `visible_amount_sum` es informativo en un cálculo live;
`certifiable_calculated_total` exige filas calculadas certificables y readiness;
`definitive_total` exige un snapshot aprobado completo. Ninguno de estos campos
autoriza por sí solo un cierre.

La tarjeta unificada de gestión valida el snapshot candidato real asociado a la
versión de la clausura, sus componentes requeridos, la compatibilidad de
fórmula por mes/ámbito y `assertCandidateEconomicIntegrity()` con el contrato
específico del ámbito. Si falta o falla el candidato, `can_approve=false` y la
interfaz no ofrece Aprobar. La autorización server-side de `approve()` permanece
intacta; readiness live solo se inspecciona para el ámbito activo y no se
construyen los seis dashboards para mostrar la tarjeta. No hay migraciones,
fórmulas, dependencias, fuentes ni snapshots definitivos modificados.
## 2026-12-16 — estabilización P1–P6 de Financieros VN/VO en integración

- `activeIndex()` debe descomponer la clave de índice en cartera y segmento y
  llamar a `resolve()` con su contrato completo. Una clave malformada o una
  vigencia solapada no puede elegir beneficiario arbitrariamente.
- El consolidado conserva una rentabilidad únicamente informativa: su
  denominador es `profitability_eligible_amount_financed`, es decir, el importe
  financiado de las operaciones elegibles para el bloque 2. El consolidado no
  selecciona ni recalcula coeficientes de incentivo; los segmentos siguen siendo
  la fuente económica.
- La integridad de un candidato financiero no definitivo se comprueba contra
  la configuración vigente de `contract_verified`, además de los marcadores
  guardados en el snapshot. Si el flag se desactiva después de preparar el
  candidato, aprobación, exportación, auditoría y pestaña financiera fallan
  cerrado. Un snapshot definitivo histórico queda fuera de esta revalidación.
- Cada nivel de agregación conserva `portfolio_key`, etiqueta de cartera,
  responsable original, beneficiario efectivo, zona y delegación. Los valores
  mixtos se muestran como `Varias carteras`/`Varias zonas`; nunca se toma la
  primera fila como representante. VN financiada mantiene la etiqueta
  transversal y no se presenta como cartera VO antigua.
- La hoja histórica `Financieros` conserva sus dos columnas. El desglose nuevo
  identifica tipo de fila, responsable efectivo/original, cartera, regla,
  denominador elegible B2 y observación de no suma. Los incentivos se rotulan
  como coeficientes decimales; los ratios y porcentajes se rotulan como tales.
- `transition()` exige una fila ancla existente, mantiene la transacción,
  `lockForUpdate()` y la unicidad de cartera/segmento/fecha. Una cartera no
  configurada falla cerrado en vez de permitir que dos transiciones concurrentes
  creen la primera vigencia sin ancla.

## 2026-12-15 — identidad de campaña acotada por cuenta en matching y operación

La identidad de una campaña no se considera global dentro de una plataforma.
Cuando existe `campaign_id`, la clave canónica es
`(platform, account_id, campaign_id)`; sin `campaign_id`, se usa
`(platform, account_id, campaign_name normalizado)`. Esta regla se aplica tanto
a `candidateCampaignIdentity()`/`campaignIdentity()` como a la allowlist
económica de `operationalMetricLookup()`, cuya clave conserva también el
nombre normalizado de la fila y usa el nombre cuando falta el ID.

La decisión es fail-closed: dos filas con el mismo `campaign_id` pero cuentas
distintas no son la misma campaña. Si los identificadores del Interest resuelven
esas cuentas distintas, `resolveCampaign()` conserva la ambigüedad y no deja que
el nombre elija una cuenta. En la lectura operativa, una cuenta económica solo
admite la fila con su misma plataforma, cuenta, ID y nombre normalizado; si no
hay ID, la identidad depende del nombre. La cuenta homónima queda fuera. No se
crea una identidad sintética ni se mezclan
atribuciones entre negocios.

No se cambia la fuente externa, la fecha pivote, el universo, la fórmula de
ningún KPI, sus umbrales, nulos o redondeos, ni los contratos de exportación o
cierre. Tampoco se añade esquema, consulta, sincronización o backfill: la
corrección reutiliza la lookup local y hace explícita su clave de comparación.

## 2026-12-15 — evidencia cerrada por mes/cuenta y Salesforce sin identidad publicitaria

Las atribuciones Salesforce sin `account_id` no se asignan a HR Motor por
defecto. La identidad de negocio exige la cuenta Meta/Google registrada; UTM,
nombre de campaña y procedencia Salesforce no sustituyen esa identidad. Así,
los históricos Salesforce-only de New Cars/Renting y los ambiguos permanecen
fuera del ámbito comercial hasta disponer de evidencia verificable, sin
duplicar ni reescribir atribuciones.

La disponibilidad de un cierre se calcula por `month + platform + account_id`,
no con una unión global de cuentas entre meses. Los runs económicos declaran
además sus `account_ids` en `report_sync_runs.stats`; un run que solo acredita
otra cuenta no puede certificar las filas históricas de la cuenta solicitada.
El cambio es aditivo en JSON y fail-closed para runs antiguos sin esa relación.
Los snapshots certificados no se modifican.

Los ámbitos no comerciales mantienen únicamente gráficos de adquisición. Esta
decisión se aplica en los consumidores visuales sin alterar las capacidades
económicas de HR Motor, el matching Salesforce, las fórmulas o Comisiones.

## 2026-12-14 — identidad exacta y capacidades por ámbito de Campañas

La selección multinegocio de Campañas se resuelve por la pareja exacta
(platform, account_id) registrada en CampaignBusinessScope; los nombres de
campaña no son una señal de negocio. La ausencia de business_scope se
normaliza en backend a HR Motor y solo consolidated explícito combina los tres
negocios. La identidad agregada incluye esa cuenta, evitando que un Campaign
ID coincidente mezcle inversión y atribución entre HR Motor, HR New Cars o HR
Renting, incluso en filas y CSV consolidados.

Las capacidades comerciales no se infieren de la existencia de una fila:
New Cars y Renting quedan limitados a adquisición e Interests certificados, y
Consolidado recalcula ratios desde numeradores/denominadores agregados. Las
métricas no certificadas se representan como null y no aparecen en gráficos,
funnels, rankings o CSV. La disponibilidad se comprueba por cuenta y por
segmento; el fallback canónico de atribuciones antiguas es de lectura,
uno-a-uno y acotado por plataforma, con índice específico. Un snapshot cerrado
que no contiene una cuenta nueva queda bloqueado y se explica al usuario; no se
reabre ni se reescribe el histórico certificado. Esa revisión documentaba la
limitación entonces vigente de la operación publicada a HR Motor; la corrección
del 2026-12-16 la sustituye por una preparación versionada para los tres
ámbitos y un filtro de lectura por cuenta. El control de acceso de Dirección
permanece sin cambios. No se modifica Comisiones.

La compatibilidad con exclusiones históricas no se resuelve por nombre:
`hrrenting` y `ren2click` solo dejan de estar excluidas cuando el matching
acredita la cuenta publicitaria exacta de HR Renting. Las cuentas de HR Motor,
desconocidas o ausentes permanecen excluidas. Esta excepción depende de la
precedencia de identificadores publicitarios y no permite que el nombre asigne
negocio.
## 2026-12-15 — segmentación financiera VN/VO y atribución temporal cerrada

- Desde `2026-12-01`, Financieros mantiene el cálculo histórico anterior al
  corte y, para los meses nuevos, exige dos valores canónicos locales:
  `financial_vehicle_segment` (`vn`/`vo`) y
  `financial_financing_status` (`financed`/`not_financed`). La ausencia de un
  contrato Salesforce/API verificado mantiene
  `SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false` y bloquea la
  publicación definitiva. No se infiere el segmento por nombre, matrícula,
  delegación, tipo de oportunidad, owner o importe positivo.
- VN financiada y VO de Zona Cristina se representan como carteras distintas
  en `commercial_commission_financial_attributions`; ambas apuntan inicialmente
  a la identidad local `denisse_aguirre` y conservan la cartera/responsable
  original de VO. La fila efectiva incluye un contacto configurado localmente,
  sin crear ni activar un `ReportUser` real.
  Las vigencias son `[effective_from, effective_until)`, sin retornos
  automáticos ni solapamientos, y las transiciones futuras deben ser
  transaccionales y auditadas por actor/motivo.
- VN y VO ejecutan independientemente los tramos, ratios, bloques y redondeos
  existentes. La consolidación de Denisse suma resultados segmentados y no
  vuelve a seleccionar un tramo sobre un ratio combinado. La atribución de VN
  es transversal a delegación; las demás zonas VO y las reglas especiales de
  Irene/Nuria permanecen vigentes.
- La vigencia se resuelve por la fecha de firma de cada Opportunity usando una
  carga única por mes; no se aproxima una transición futura al primer día del
  mes. La aprobación y publicación de un candidato de diciembre o posterior
  exigen evidencia VN/VO, contrato verificado, desglose segmentado y cero
  revisiones. Un snapshot definitivo histórico se conserva aunque use el
  payload anterior.
- La pantalla y el XLSX exponen consolidado, segmentos, delegaciones y
  Opportunities desde la misma proyección de snapshot/live. Un aprobador
  activo con scope `financials` puede descargar únicamente el XLSX financiero;
  no se amplían scopes, CSV ni acciones administrativas. Snapshots definitivos
  e identidades históricas se conservan; la política de cancelaciones y
  regularizaciones queda pendiente de decisión de negocio y no se cambia.
- El cierre financiero conserva las componentes `sales` e `incentives`; no se
  incorporan `cancellations` ni `adjustments` a las atribuciones VN/VO. Las
  migraciones son aditivas y el rollback local probado retira únicamente la
  tabla, columnas e índices nuevos, preservando la tabla de oportunidades y
  los cierres/snapshots compartidos.

## 2026-12-15 — contrato externo de responsables de noviembre

- El CSV mensual de responsables se trata como evidencia externa de negocio:
  se valida fuera del repositorio y no se incorporan sus asignaciones
  productivas ni sus IDs a servicios, configuración o fixtures de producción.
  El contrato estructural opcional `store-manager-2026-11` exige 34 filas de
  noviembre, 30 `month_end`, 4 `provisional_month_end`, 26 responsables
  distintos, fuente `it_confirmation` y delegaciones únicas. Badajoz queda
  explícitamente fuera del lote.
- `month_end` y `provisional_month_end` pueden sustituir el responsable
  operativo de cierre del mes, pero no convierten una confirmación de cierre en
  cobertura histórica completa. Ambos mantienen `history_verified=false`;
  `provisional_month_end` solo es válido para `2026-11`. El resolver selecciona
  una única confirmación de cierre, y ante IDs contradictorios falla cerrado.
- El marcador `REEMPLAZAR_POR_RESPONSABLE` se rechaza. El dry-run muestra la
  asignación anterior, la nueva, el tipo y el resultado del cambio sin escribir;
  la persistencia por lote es transaccional e idempotente y se bloquea ante
  cualquier cierre definitivo del periodo. El diagnóstico posterior permanece
  read-only y no ejecuta Salesforce.

## 2026-12-14 — universo comercial acotado y resolución por identidad almacenada

- El resumen y el diagnóstico mensual de Comerciales conservan el filtro
  histórico `owner_is_active=true`. La única excepción es una cuenta incluida
  en una equivalencia económica explícita y vigente, cuya identidad
  representante debe seguir siendo elegible. El universo histórico de Store
  Manager permanece separado.
- Las consultas por Salesforce ID buscan la fila representativa usando los
  metadatos de identidad que acompañan al resultado. El ID solicitado, el
  representante y los IDs contribuyentes quedan diferenciados sin duplicar
  importes. Para un snapshot aprobado no se aplica una equivalencia nueva que
  no esté contenida en el snapshot.
- La aprobación de un candidato de Comerciales falla cerrada si una identidad
  consolidada aparece como representante y cuenta secundaria a la vez, si hay
  dos filas para el mismo representante o si una cuenta se atribuye a más de
  un representante. No se modifican snapshots definitivos.

## 2026-12-14 — catálogo canónico de delegaciones y equivalencias económicas por ID

- Store Manager utiliza un único catálogo de identidades físicas acreditadas
  por Salesforce Delegacion ID para objetivos, responsables, roster, entregas,
  compras y conciliación. La resolución histórica consulta alias/IDs en lote,
  agrupa en memoria y nunca reescribe evidencia; `Malga` permanece ambiguo.
- Las equivalencias personales son una relación explícita por Salesforce User
  ID, con motivo, referencia y periodo. Para noviembre de 2026, Ernesto
  Sánchez (`005Qx00000L0XPhIAN` + `005Qx00000IjVTaIAN`) tiene una única
  identidad económica representada por la cuenta activa; no se agrupan nombres
  parecidos ni se inventan fechas laborales.
- Jimmy Alvarado (`005Qx00000IwzFHIAZ`) tiene atribución económica autorizada a
  Villarreal únicamente en noviembre. Omar tiene dos exclusiones activas desde
  noviembre y las dos cuentas de Marian desde octubre. Las operaciones físicas,
  evidencias y cierres aprobados permanecen intactos.
- La identidad física de una entrega y la pertenencia económica del propietario
  son dimensiones separadas. La conciliación conserva el `Opportunity.Id`, el
  `source_owner_id` y los IDs de la identidad económica representativa.
- El diagnóstico es read-only. Su contrato por defecto se conserva y los
  filtros opcionales permiten reducir por delegación, responsable, identidad,
  miembro económico, pendientes, conflictos o incidencias globales sin emitir
  datos de clientes.

## 2026-12-14 — excepciones económicas identificadas por Salesforce ID

- Las excepciones de adscripción económica y elegibilidad comercial se
  centralizan en `CommercialCommissionFormulaConfigService` con `effective_from`,
  `effective_until`, código, destino y referencia de decisión. No se usa el
  nombre de la persona ni la delegación actual como identificador.
- Juan Pablo Vasquez (`005Qx00000FZT3JIAX`) se atribuye económicamente a Málaga
  Santa Bárbara solo en noviembre de 2026. La evidencia de roster observada en
  Málaga Almacha permanece intacta y no verificada; la atribución física sigue
  usando `delivery_store`, y solo se crea un componente económico en el destino
  autorizado. El estado especial no es una prueba histórica de roster ni
  permite aprobar un cierre sin el resto de controles.
- Antonio Luis Domínguez (`005Qx00000CXrufIAD`) se excluye por función de negocio
  `Formador` desde noviembre de 2026. La exclusión se aplica a resumen, roster
  operativo, incentivos y penalización; la conciliación conserva las operaciones
  con `owner_not_eligible` y las entregas físicas no se eliminan.
- La configuración no incrementa la versión de fórmula: cambiarla invalidaría
  snapshots existentes. No hay migraciones, escrituras Salesforce,
  sincronizaciones ni cambios de objetivos. El agente `report_docs_maintainer`
  no está disponible en esta sesión; la revisión documental se realiza como
  fallback manual y se valida con el procedimiento del repositorio.

## 2026-12-11 — adenda histórica: economía compartida, penalización y Santa Bárbara

- Una entrega compartida se atribuye físicamente una sola vez a la tienda de
  entrega y queda fuera del contador individual de entregas. La financiación y
  la garantía se atribuyen al 100 % del propietario `OwnerId`, usando
  `financial_commission`/`Comisi_n_Financiera__c` y
  `garantia_total`/`Garant_a_Total__c`; el participante secundario recibe 0 %.
  Cada comercial conserva su delegación económica y no se incorpora al equipo
  físico por participar en una entrega. Cuando OwnerId, elegibilidad y
  pertenencia económica están resueltos, los componentes del propietario
  permanecen en su equipo aunque la entrega física sea otra delegación; no hay
  bloqueo interdelegación. Solo identidad/pertenencia no demostrable o un
  traslado real se reconoce por intervalos de adscripción verificados,
  consecutivos, completos y no solapados, con independencia del número de
  tiendas físicas de entrega. Mantiene estado `transfer_manual_review`, preserva
  el contador mensual y el incentivo teórico, pero no calcula dos subtotales
  independientes ni bloquea tiendas no afectadas. Intervalos solapados o
  contradictorios quedan como `double_attribution_risk`.
- Desde `2026-10-01`, si al menos uno de los KPI individuales (10 entregas,
  financiación zonal o garantías zonales) está cumplido, la penalización
  ordinaria es 0. Solo tres incumplimientos acreditados con más de tres meses
  aplican una única penalización de 100 EUR. KPI desconocido sin ningún KPI
  cumplido deja el componente pendiente; un KPI cumplido neutraliza la
  penalización aunque la antigüedad sea desconocida. El jefe seleccionado/verificado,
  antiguo jefe en transición, tasador y comercial con hasta tres meses quedan
  exentos y conservan sus incentivos positivos.
- La regla se aplica desde octubre de 2026 a cálculos no definitivos; los
  snapshots aprobados permanecen intactos y no se reabren automáticamente.
- Desde noviembre, Málaga Santa Bárbara es una identidad física/económica
  independiente. Administración puede autorizar 0/0 como alta transitoria,
  persistida como `admin_not_applicable`/`not_applicable`, neutra y no heredable
  a diciembre. Expone `objective_status=not_applicable` y
  `objective_reached=false`; los objetivos reales posteriores requieren una
  nueva alta.
- Los alias `malaga almacha`, `malaga ortega` y `malaga santa barbara` solo
  resuelven localizaciones de la API de reseñas a Málaga Centro, Málaga y
  Málaga Santa Barbara respectivamente. Se conservan Málaga y Málaga Centro
  históricos y no se fusionan identidades físicas, económicas u objetivos.
- Desde `2026-11`, los errores `remote_error` o `transport_error` de reseñas de
  Badajoz se tratan como la excepción autorizada `closed_delegation`: ajuste
  económico neutro 0, etiqueta «No aplicable — delegación cerrada» y estado
  técnico auditable. Una respuesta válida conserva la fórmula normal y un error
  de cualquier otra delegación continúa bloqueando. La regla está centralizada
  por delegación y periodo en la configuración de fórmula; no elimina objetivos,
  históricos ni snapshots aprobados.
- Un parcial conserva el subtotal aritmético sin suelo para auditoría y expone
  una estimación visible limitada a cero, siempre no aprobable. `calculated`
  identifica el cálculo live completo y `definitive` solo un snapshot aprobado.
- La conciliación económica mensual es read-only y por Opportunity. Conserva
  `economic_team_attributed`, `owner_not_eligible`, `identity_unknown`,
  `economic_membership_unknown`, `transfer_manual_review`,
  `excluded_by_eligibility_rule` y `double_attribution_risk`, evitando que una
  operación elegible desaparezca sin diagnóstico. La vista usa el contador
  efectivo `individual_deliveries`; los contadores observados y las compartidas
  quedan fuera del desglose principal y siguen disponibles para auditoría.

## 2026-12-10 — decisión histórica: entregas compartidas entre delegaciones

La parte económica de financiación y garantías de este bloque queda supersedida
por la decisión confirmada del 2026-12-11; la separación física/económica y la
regla de no adscripción del participante siguen vigentes.

- La entrega física se atribuye una sola vez a la delegación de la tienda donde
  se realiza. El propietario y el participante compartido mantienen su propia
  delegación económica; participar en la operación no transfiere al segundo al
  equipo económico de la tienda física.
- Un participante de otra delegación queda fuera de los componentes económicos
  de la tienda física y no genera allí incentivo, penalización ni bloqueo. Ambos
  participantes pueden conservarse en el desglose informativo. La ausencia del
  segundo en el roster de la tienda física no se trata como incidencia de
  adscripción bloqueante.
- Esta decisión no modifica las reglas económicas individuales de financiación
  ni garantías de las entregas compartidas. Cualquier cambio posterior requiere
  confirmación explícita de Dirección Comercial.
- La regresión se cubre para compartidas dentro de la misma delegación y entre
  delegaciones en `StoreManagerSettlementIntegrationTest`; la identidad de
  owner/participante se recupera en lote en
  `SalesforceUsersDelegationSyncTest`.

## 2026-12-10 — garantía Salesforce nula válida y transferencias temporales

- Para el cálculo exclusivo de Store Manager, `Garant_a_Total__c = NULL` presente
  explícitamente en la respuesta Salesforce representa `0,00 €` válido. No crea
  incidencia económica y permite evaluar incentivo, mínimos/penalización, subtotal
  y total operativo. Campo no recuperado o error de mapeo siguen siendo incidencias;
  `financial_commission`, Financieros y reseñas conservan sus contratos anteriores.
- Una transferencia dentro del mes es pertenencia temporal válida cuando sus
  intervalos verificados son consecutivos y no se solapan. El comercial aparece en
  cada equipo con su intervalo, las operaciones se atribuyen por fecha de firma y
  la cobertura no exige mes completo por tienda. Un solapamiento o contradicción
  sigue bloqueando; no se duplica operación ni economía.
- La distribución mensual de umbrales, incentivos y penalización para un comercial
  transferido queda pendiente de Dirección Comercial. Si el reparto puede alterar
  el importe, la penalización queda pendiente y no se aplican dos cargos de 100 EUR
  al mismo comercial/mes. Esta decisión no inventa prorrateos ni cambia cierres.

## 2026-12-10 — hipótesis operativa compatible y exclusión temporal del roster

- Desde noviembre de 2026, `User.CreatedDate` solo puede excluir un candidato
  de la adscripción actual cuando la evidencia local está aprobada como
  `salesforce.User.CreatedDate` y la fecha es posterior al cierre del mes. La
  exclusión es diagnóstica y no borra el usuario ni ninguna fila histórica.
  Si existe evidencia histórica anterior a esa fecha, la fila conserva una
  incidencia de revisión. Si solo existe una operación individual sin esa
  evidencia, el propietario queda fuera del roster bajo
  `economic_attribution_contract`; no se calcula antigüedad ni penalización
  sobre una pertenencia temporalmente imposible.
- Una observación histórica parcial y válida puede combinarse con una
  adscripción actual de la misma única delegación para cubrir provisionalmente
  los intervalos no observados. La procedencia queda explícita como
  `current_salesforce_assignment_compatible_historical_gap`; no se cambia
  `history_verified` ni el roster certificable. Transferencias, conflictos e
  identidades ambiguas excluyen esta hipótesis.
- La evidencia histórica del periodo tiene precedencia sobre una adscripción
  actual contradictoria al clasificar participantes compartidos. Una
  delegación válida distinta es externa y no forma parte del equipo económico
  de la tienda física. Un participante desconocido que solo aparece en
  compartidas se conserva como incertidumbre no penalizable y no bloquea por
  sí solo el resultado operativo, aunque sí impide la certificación; si además
  tiene operaciones individuales, la incertidumbre es bloqueante.
- La atribución individual fuera de la tienda física no se inventa. Cuando el
  contrato económico vigente no permite resolverla, se conserva una decisión
  pendiente y no se duplica ni se calcula un subtotal o penalización para un
  equipo ajeno.
- `commissions:diagnose-store-manager` sigue siendo la única herramienta
  read-only y separa incidencias económicas, pertenencia, incertidumbre
  operativa, certificación y globales. También expone causas concretas de
  subtotal, exclusiones por CreatedDate y el estado de procedencia de campos
  económicos. Un cálculo live `calculated` no equivale a `definitive`; los
  cierres aprobados permanecen gobernados por el snapshot congelado.

## 2026-12-10 — auditoría de runtime con verificación de versiones seguras

- `composer.lock` se actualiza a `laravel/framework` `v13.46.0` y
  `guzzlehttp/guzzle` `7.17.5`, junto con las versiones transitivas resueltas,
  para incorporar las correcciones de seguridad disponibles.
- Composer sigue ejecutando la auditoría completa en CI. Como su salida actual
  interpreta dos rangos históricos de Laravel contra la rama 13, el job conserva
  el JSON y acepta esos dos identificadores solo si el lock verifica Laravel
  `13.46.0` o posterior. Cualquier otro advisory, paquete abandonado, salida
  inválida o error del comando continúa bloqueando la integración.
- No se añade una exclusión persistente a `composer.json`, no se desactiva el
  bloqueo general de Composer y no se cambia ninguna dependencia en producción
  durante esta PR.

## 2026-12-10 — excepción explícita de `User.CreatedDate` para antigüedad de Comisiones

- La regla general de descubrimiento sigue siendo semántica: `CreatedDate`,
  login, actividad, Opportunity, delegación y tienda no son candidatos
  automáticos de alta/reingreso. Como excepción empresarial separada, desde
  `2026-11-01` se admite `User.CreatedDate` únicamente para la antigüedad de la
  liquidación de **Comisiones → Delegaciones** cuando
  `SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD` coincide literalmente y
  `describe('User')` confirma el campo exacto, accesible y de tipo `date` o
  `datetime`.
- La aprobación deja la evidencia con procedencia
  `salesforce.User.CreatedDate` en las columnas laborales existentes de
  `salesforce_users`; el SOQL evita proyectar el campo dos veces y la fecha se
  normaliza a `Europe/Madrid`. Valores nulos o no interpretables no calculan y
  conservan el estado pendiente correspondiente. La fórmula, el umbral, las
  exenciones, los nulos, el redondeo, el cierre y la exportación no cambian.
- La excepción no es una fuente de historial de delegaciones o responsables:
  no rellena `salesforce_delegation_manager_history`, snapshots ni roster, no
  sustituye intervalos verificados y no se aplica a los otros cinco informes.
  `salesforce_users.created_date` mantiene además su finalidad general de
  trazabilidad y no se convierte globalmente en fecha laboral.
- La implementación está contrastada con tests sintéticos de metadata
  inaccesible/no compatible, aprobación explícita, ausencia/invalidación,
  SOQL sin duplicado, idempotencia y zona horaria. La autorización y la
  ejecución productiva del campo siguen pendientes de verificación operativa.

## 2026-12-10 — cierre de auditoría: observación posterior y aislamiento técnico

- `last_observed_at` es una extensión explícita y auditable de los snapshots.
  Una observación real posterior al fin de noviembre puede demostrar continuidad
  de una adscripción abierta; no se escribe `observed_until` ficticio ni se
  utiliza la delegación actual o `User.CreatedDate` para certificar historia de
  roster/responsables. Sin esa observación, el roster conserva estado provisional
  y la causa concreta.
- El roster exige sus columnas de evidencia y devuelve un fallo técnico de
  esquema cuando faltan. El comando general captura solo el proceso de roster,
  registra `technical_failure`, conserva el `report_sync_run` como `completed`
  para no bloquear los datasets generales, marca `stats.overall_status=partial`
  y devuelve fallo para reintento, mientras continúa las sincronizaciones
  comerciales independientes.
- La carga mensual precarga objetivos, usuarios/identidades y filas de roster,
  bloquea las filas existentes una sola vez y reutiliza esas colecciones para
  validación, escritura y detección de contradicciones. La unicidad y la
  validación de procedencia permanecen intactas.

La migración adicional de esta decisión es
`2026_12_10_110000_add_last_observed_at_to_commercial_delegation_snapshots.php`.

## 2026-12-10 — roster automático source-scoped y certificación fail-closed

- La sincronización automática del roster se acopla después de usuarios y
  snapshots dentro de `salesforce:sync-monthly-commercial`; el servicio nuevo
  solo lee las réplicas locales y los objetivos ya autorizados. No se añade
  una llamada Salesforce al dashboard ni una tarea cron duplicada.
- El snapshot conserva `delegation_source_value` además de la delegación
  normalizada. La evidencia automática usa la procedencia del snapshot y una
  identidad source-scoped en `store_manager_commission_roster_members`, de
  modo que una fila automática no sobrescribe una confirmación manual. Una
  fila automática provisional puede promoverse al cerrar su intervalo; una
  fila automática verificada no se reemplaza silenciosamente ante una
  discrepancia.
- La ausencia incremental es no destructiva. Los usuarios inactivos se
  conservan si el snapshot cubre el mes, pero ningún User ID actual sustituye
  una historia cerrada ausente. Un snapshot legacy sin valor bruto no obtiene
  esa evidencia desde el valor actual; una observación posterior debe estar
  persistida para poder certificar el mes.
- La certificación exige cobertura civil completa, sin huecos ni
  solapamientos, una única tienda objetivo y periodo cerrado. `Malga` y los
  snapshots históricos de Málaga sin valor bruto permanecen ambiguos; las
  una transferencia consecutiva y no solapada puede cubrir el periodo por la
  unión de sus intervalos verificados, mientras que los solapamientos y
  contradicciones manual/automática quedan observados y pendientes. Solo
  intervalos `history_verified` pueden atribuir operaciones remunerables. El
  estado local puede mostrar un total provisional; el total definitivo sigue
  bloqueado por incidencias de certificación o globales.
- Las migraciones de esta decisión son aditivas y no alteran fórmulas,
  objetivos, entregas físicas ni cierres definitivos:
  `2026_12_10_090000_add_source_value_to_commercial_delegation_snapshots.php`,
  `2026_12_10_100000_allow_multiple_roster_sources.php` y
  `2026_12_10_110000_add_last_observed_at_to_commercial_delegation_snapshots.php`.

## 2026-12-10 — consistencia única de compras e identidad física contradictoria de PR 180

- `resolvePurchaseAttributions()` recibe todas las oportunidades del periodo que
  comparten `purchase_appraisal_id`, incluidas las que tienen evidencia física
  incompleta. Una sola fila `missing`, `unknown`, `ambiguous` o `contradiction`
  deja pendiente toda la tasación; el dashboard y
  `commissions:reconcile-store-manager-purchases` no pueden certificarla ni
  contarla como única. La evidencia de todas las oportunidades se conserva en
  `unresolved_evidence`.
- La resolución de un ID físico confirmado mantiene preferencia sobre un nombre
  desconocido o ambiguo (`Malga`), pero no ignora un nombre que identifica
  inequívocamente otra tienda confirmada. Ese caso devuelve `contradiction`,
  conserva ID/nombre originales y no atribuye la compra. La llamada directa al
  resolutor sin objetivos autorizados mantiene `unknown` para un ID Salesforce
  no catalogado. En la resolución mensual de compras, el dashboard y el
  diagnóstico pasan el conjunto de claves de objetivos ya cargado: un ID
  Salesforce no catalogado solo puede usar un nombre histórico normalizado que
  no corresponda a uno de los cuatro alias confirmados y que coincida con una
  clave autorizada del mes. El ID original no se incorpora al catálogo; los
  alias confirmados siguen protegidos, los identificadores legacy conservan su
  fallback histórico y dos IDs físicos distintos para una misma tasación siguen
  siendo conflicto.
- El dashboard expone el resumen generado con la misma resolución en
  `diagnostics.store_manager_purchase_reconciliation`, incluida la distribución
  `eligible_unique_by_store`. Es evidencia de conciliación local y no una
  aprobación productiva ni una llamada a Salesforce.

## 2026-12-09 — identidad física contextual y objetivos variables de Store Manager

- La resolución de identidad física está acotada al plan de jefes de tienda y
  compara sin distinguir mayúsculas los cuatro IDs Salesforce confirmados para
  Rivas, Málaga Ortega, Málaga Almacha y Málaga Santa Bárbara. El nombre
  normalizado es fallback contextual; `Malga` es `ambiguous` y no se atribuye
  por similitud. Esta allowlist no se reutiliza en los otros informes.
- Las entregas solo se atribuyen desde `delivery_store`. El diagnóstico
  `commissions:reconcile-store-manager-deliveries` conserva owner y
  report-owner como evidencia, pero nunca los usa para sustituir la tienda
  física. Una entrega `missing`, `ambiguous` o `unknown`, o conocida sin
  objetivo autorizado, queda pendiente y bloquea la certificación del bloque.
- Octubre mantiene la referencia inmutable de 34/907/499 y Palma no cambia de
  contrato. Desde noviembre, los conjuntos de objetivos pueden variar: la
  herencia inserta solo claves ausentes y una alta explícita exige objetivos
  completos, permiso, cierre no protegido y evento con actor, hash y operación.

## 2026-12-09 — resolución única de conflictos de compras físicas de PR 179

- `CommercialCommissionDashboardService` resuelve una sola atribución por
  `purchase_appraisal_id` sobre el conjunto mensual completo y comparte esa
  resolución entre el dashboard y el diagnóstico read-only. La identidad
  física compara `purchase_delegation_id` y la clave canónica derivada de
  `purchase_delegation_name`; Palma/Mallorca siguen convergiendo en `palma`.
- Si una tasación contiene identidades físicas de tiendas distintas, no se
  elige una fuente por orden de llegada: se excluye del volumen/`eligible_unique`,
  se agrega a `delegation_global_issues` y se marcan las tiendas implicadas.
  `purchase_conflict_evidence` en la fila del dashboard y `conflict_evidence`
  en el diagnóstico conservan todas las oportunidades fuente y sus
  `salesforce_id` para auditoría técnica.
- Esta decisión es una garantía de consistencia del contrato de lectura, no una
  aprobación de datos productivos. La conciliación con Salesforce y la decisión
  operativa para resolver un conflicto real siguen pendientes.

## 2026-12-09 — descubrimiento seguro de la fecha laboral de Salesforce

- La antigüedad del equipo de Delegaciones desde noviembre de 2026 debe
  provenir de un campo real del objeto Salesforce `User`, no de una convención
  de nombre, login, actividad ni de un campo de Opportunity. La exclusión de
  `CreatedDate` en esta decisión se refiere a la detección semántica ordinaria;
  la excepción literal y acotada para la antigüedad de Comisiones queda
  documentada en la decisión de 2026-12-10. `SalesforceUserEmploymentDateFieldResolver` consulta `describe('User')` y
  solo considera candidatos los campos accesibles de tipo fecha cuya metadata
  indique empleo/inicio; un candidato único no es aprobación empresarial.
  `SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD` debe ser confirmado por el
  negocio y coincidir con el candidato para producir `approved`.
- El sincronizador persiste la fecha, el API name, la procedencia, el instante
  y `employment_date_evidence_status` en `salesforce_users`. Si el siguiente
  descubrimiento o valor es inválido, conserva la última fecha válida para
  auditoría pero la marca no aprobada y no la reutiliza en el cálculo. La
  migración es aditiva y el modelo oculta la evidencia para evitar exposiciones
  accidentales. Los roles de auditoría son la única superficie autorizada para
  fecha/API name/estado de evidencia bruta en la vista y el XLSX; el estado de
  presentación puede mostrarse sin exponer la fecha.
- Se fija un corte explícito en `2026-11-01`: antes se conserva la evidencia
  histórica de RR. HH. por compatibilidad; desde noviembre no hay fallback de
  RR. HH. Esta separación evita mezclar una fuente administrativa histórica con
  la procedencia Salesforce exigida para la liquidación nueva.
- Los User ID del roster de Delegaciones se rastrean directamente y se
  refrescan por lotes; una identidad ausente de la réplica local queda
  pendiente, no se sustituye por owner ni por nombre. Las compras usan la
  identidad física de tasación + ID de delegación + clave canónica; Palma y
  Mallorca convergen en `palma`, y el diagnóstico distingue otras tiendas
  configuradas de desconocidas.
- Esta decisión no habilita una sincronización productiva ni certifica el
  campo: la descripción real, su accesibilidad y la conciliación de Palma
  requieren autorización y verificación operativa posterior.

## 2026-12-03 — versionado canónico de assets y coherencia de despliegue

- `public/build/` se considera un artefacto de producción versionado. La
  compilación, los manifiestos y la limpieza de hashes obsoletos deben viajar en
  la misma PR que la fuente que los genera; no se reconstruye ni se corrige a
  mano el build en producción.
- Se fija Node `22.12.0` mediante `.nvmrc` y CI. La paridad se obtiene con
  `npm ci`, `npm run build` y `npm run verify:assets`; producción solo consume
  los ficheros versionados y no necesita Node/npm/Vite.
- El control CI valida manifiestos, referencias, ausencia de assets huérfanos o
  ignorados y un árbol Git limpio. No publica ni modifica automáticamente
  artefactos. El rollback conserva el commit de aplicación y el conjunto de
  assets/manifiestos como una unidad.
- La recuperación TAR es únicamente una contingencia del mismo commit: se
  valida primero en una carpeta aislada, se compara el inventario completo, se
  conserva el build activo y se intercambian directorios solo tras validar el
  candidato. La reversión Git sigue siendo la vía normal.
- La vista de fuentes resuelve `fonts-manifest.json` de forma determinista y
  solo emite rutas `assets/fonts-<hash>.css` existentes; un manifiesto inválido
  o ausente falla cerrado sin construir una URL arbitraria.
- Esta decisión no cambia migraciones, tablas, datos productivos, fuentes de
  KPI ni contratos de los seis informes.

## 2026-12-01 — contrato mensual canónico compartido para Intereses y Campañas

- Se adopta `MonthlyOperationalPeriod` como resolutor común de meses operativos.
  Las entradas nuevas usan `YYYY-MM` desde `2026-10`; el mapa de aliases queda
  limitado a `october_2026` y `november_2026` para conservar URLs históricas.
  No se añade ni se reconoce una variable mensual específica de diciembre.
- Las allowlists siguen separadas por dominio:
  `SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS` controla la selección HTTP
  de Intereses y `CAMPAIGN_OPERATIONAL_ENABLED_MONTHS` la de Campañas. Los flags
  específicos de octubre/noviembre son compatibilidad histórica. Una allowlist
  solo admite un identificador; no certifica disponibilidad, evidencia ni
  datos de diciembre.
- Se conserva la separación entre `prepared` y `active`. Una preparación no
  mueve el puntero ni se sirve por HTTP; la activación solo puede publicar un
  run después de revalidar fuente Interest, proyección, contrato UTM, cutoffs y
  fingerprints económicos/relacionales dentro de la operación protegida. Los
  lectores vuelven a comprobar esas referencias y fallan cerrado ante cambios
  concurrentes.
- El pipeline operativo compartido tiene una asimetría explícita: el comando de
  proyección KPI de Intereses y la automatización actual validan el mes usando
  el dominio de Campañas, mientras la selección HTTP de Intereses usa su propia
  allowlist. Se registra como discrepancia pendiente de aclaración, no se
  corrige por documentación ni se interpreta como una decisión de negocio.
- Esta decisión no modifica fórmulas, universos, KPI oficiales, Comisiones,
  Stock, atribución oficial, esquema, migraciones ni datos productivos.

## 2026-11-27 — materialización auditable de objetivos mensuales de jefes de tienda

- Se mantiene `store_manager_commission_targets` como fuente mensual efectiva
  del plan `october_2026`. La herencia no se resuelve como fallback en memoria:
  se materializa desde la primera referencia persistida disponible, mes a mes,
  para que el objetivo usado por el dashboard y por un snapshot tenga una fila
  propia, una clave única y una procedencia verificable.
- La materialización inserta solo claves ausentes dentro de una transacción,
  bloquea las filas de objetivos y respeta el cierre de Delegaciones. No se
  completan meses `pending_approval` o `definitive`; un `reopened` sí puede
  recibir la herencia. El límite de 120 meses evita recorridos ilimitados.
- Se eligió una migración aditiva con `source_type`, `source_month` y
  `modified_by`, más `store_manager_commission_target_events`, en lugar de
  reutilizar `commercial_commission_month_settings` o mezclar los objetivos de
  Area Manager. Los eventos guardan operación, actor y valores anteriores y
  nuevos; la referencia de octubre conserva su contrato SHA-256/34/907/499.
- La edición vive en una sección y formulario separados dentro de Coeficientes,
  con un marcador explícito que reutiliza el endpoint existente sin ampliar el
  contrato de rutas. Solo acepta objetivos por `store_key`; el servidor
  conserva tienda, zona y procedencia y solo actualiza filas con cambios. Admin
  es el único rol autorizado. Así se evita que un formulario alterado
  modifique identidades, cierres, snapshots o fórmulas económicas.

## 2026-11-27 — fallback ejecutivo acotado a la fuente operativa mensual

- El Resumen conserva la generación oficial como fuente preferente. Solo cuando
  esa generación no existe, puede leer el run operativo mensual ya activado y
  contar filas por sus fechas funcionales reales para el día/MTD solicitado;
  nunca reparte totales mensuales ni convierte una fuente no disponible en
  cero.
- La salida conserva el estado `provisional` y se presenta como parcial. El
  lector vuelve a comprobar los punteros de mes y actividad después del conteo,
  de modo que un cambio concurrente invalida el resultado. No se crean tablas,
  migraciones, backfills ni sincronizaciones nuevas.

## 2026-11-13 — atribución provisional de Campañas con puntero propio

- Campañas no reutiliza `campaign_attributions` ni el puntero de generación
  certificada para octubre/noviembre operativos. Una CLI administrativa crea
  runs y filas separados. `build()` concluye en `prepared` sin mover
  `campaign_operational_months.active_run_id`; una CLI administrativa distinta
  activa un run revisado y vuelve a comprobar Interest UTM v2, proyección,
  economía y relaciones bajo bloqueo y transacción. El lease de preparación y
  el control de activación impiden publicar una mezcla de revisiones. Una
  fuente obsoleta deja el run anterior almacenado, pero no válido para lectura
  provisional. Fallos de preparación o activación conservan el puntero anterior.
- Octubre exige el cierre económico vigente; su huella fija la versión y el
  contenido del snapshot, independiente de sincronizaciones publicitarias
  posteriores. Una edición del contenido del cierre invalida la atribución
  aunque no cambie el recuento. Noviembre abierto usa evidencia por plataforma
  y limita su fin al cutoff Interest. La relación Opportunity requiere el
  snapshot directo completado después del último run Opportunity completado,
  con huella de referencias válida y cutoff directo ≥ cutoff Opportunity ≥
  observación Interest; además exige concordancia directa e inversa. Una
  cobertura incompleta vuelve nulos todos los KPI Opportunity del
  run, sin degradar las métricas publicitarias independientes ni inventar un
  cero. No se usa fallback aproximado de Account para certificar atribución.
- Los UTM se descifran en memoria de la preparación; se persisten HMAC de
  Interest/Opportunity y atributos mínimos, no payload Salesforce ni UTM
  crudos. El HTTP administrativo fija `source=operational`, requiere flag del
  mes y usa solo tablas locales. Esta decisión preserva la fuente oficial y
  su readiness; no acredita una fotografía histórica ni modifica cierres.
  Los flags propios de Campañas son independientes de los flags de Interests y
  parten desactivados. La reversión de código conserva la evidencia de la
  migración: su `down()` es inocuo.

## 2026-11-13 — cuarentena individual y cobertura parcial de actividad operativa

- La segunda lectura Task/Event no representa una transacción con Salesforce.
  Si observa una identidad nueva, una ausencia o un `WhatId` cambiado, incluso
  entre bloques de extracción, conserva
  la identidad en el journal con motivo acotado, pero la excluye del resumen de
  filas admitidas. El checkpoint, el motivo y los contadores se confirman bajo
  el mismo lease y la misma transacción; un fallo conserva la fase reanudable.
- Un run completado distingue `coverage_complete=true` de cobertura parcial.
  El subconjunto admitido de una ejecución parcial puede mostrarse solo como
  mínimo observado con el número en cuarentena, nunca como total ni como cero
  concluyente. Si ya existe un run de actividad completado y compatible, una
  ejecución parcial no desplaza su puntero. Ante un cambio de versión de
  Intereses, el puntero histórico no se considera activo.
- Esta política permite observar actividad válida sin esconder incidencias,
  conserva la última versión compatible y evita un ciclo remoto de relecturas
  por identidad. No certifica contenido histórico ni actividad posterior a
  la segunda lectura. La fuente oficial y F2/F5 estrictas no cambian.

## 2026-11-12 — fuente operativa mensual separada del journal F2 estricto

- La consulta SOQL sobre estado actual no ofrece una fotografía histórica
  inmutable durante un mes abierto. Mantener la verificación F2 estricta y su
  límite de tres revisiones para su propio contrato; crear tablas y puntero
  operativos independientes para admitir registros válidos aunque cambien
  entre dos lecturas, sin marcar F2 `verified` ni promover una generación.
- Dos lecturas por lotes de hasta 500 con corte de `CreatedDate` comprueban
  pertenencia, identidad y cobertura global. La última observación válida
  sustituye a la primera dentro del run; el cambio queda en una incidencia
  con categorías HMAC. Un mapeo individual con pertenencia conocida va a
  cuarentena contada. Ausencias, duplicados, fecha funcional cambiante,
  paginación incompleta o error global bloquean activación. El límite
  conjunto es de 250 lotes keyset confirmados por run; cada uno aborta al
  recibir diez páginas REST. El contador fenced `query_attempts` limita a 300
  consultas iniciadas, incluso tras reanudaciones; reintentos de 401 requieren
  presupuesto de API supervisado aparte. No hay conciliación
  indefinida.
- El almacenamiento minimizado evita payloads crudos y cifra nombres de
  propietario. Una proyección categórica se construye administrativamente y
  el puntero por mes se cambia transaccionalmente bajo lease. Así una lectura
  HTTP fija versión y no escanea journals; un fallo deja la previa. No se
  deriva actividad F5 ni gestión de un campo de estado, y no se habilitan
  consumidores económicos/operativos ajenos al dashboard de Interests.
- Se reutiliza solo el clasificador de diferencias de la PR Draft #145. Su
  migración y flujo de conciliación de F2 estricta son redundantes para la
  fuente operativa y no se integran aquí. La PR #145 debe permanecer intacta
  hasta decisión de revisión; puede cerrarse como sustituida si esta fuente
  cumple la necesidad operativa, sin inferir certificación histórica.

## 2026-11-10 — consolidación mensual por referencias antes de una generación global

- Las revisiones mensuales F2M y F5 verificadas se reúnen primero en tres
  tablas de staging con procedencia, checkpoints y manifiesto. Cada pertenencia
  apunta a una fila F2M existente; no se copian payloads ni se crea una versión
  en `salesforce_interest_versions` durante esta etapa. Lotes de 500 y
  checkpoint comparten transacción; el lease bloquea workers concurrentes.
- Se bloquean colisiones por Salesforce ID y origen de migración entre meses,
  cambios de manifiesto, revisión de integridad obsoleta y filas cuya fecha
  funcional ya no pertenece al origen. No se resuelven conflictos eligiendo
  automáticamente el mes más reciente.
- La etapa no usa `InterestGenerationStore::begin()` para evitar que un conjunto
  parcial de meses parezca una candidata global completa. El manifiesto marca
  cobertura y certificación históricas como falsas. Convertir referencias a
  versiones y una generación publicable exige una operación futura separada
  con cobertura independiente de hard deletes, deduplicación temporal y F5
  alineada. Los lectores oficiales y el puntero de publicación no cambian.

## 2026-11-10 — la proyección validada, no la F2 más reciente, determina la revisión visible

- El lector mensual elige la revisión `completed` más reciente que ya tenga
  validación administrativa publicada para su `recovery_id`. La llegada de una
  F2 nueva no sustituye el dashboard mientras F2M, F5 y proyección sigan en
  preparación. El corte mostrado procede de la revisión realmente visible.
- El comando operativo sólo informa finalización tras verificar F2/F2M/F5 y
  construir o revalidar la proyección. Publicar la validación con su clave y
  revisión cambia el origen visible; una validación anterior permanece
  disponible únicamente mientras sus propios controles de integridad sigan
  vigentes. Una proyección anterior revocada falla cerrada, sin buscar otra más
  antigua ni interpretar F2 `completed` como fuente HTTP.
- Se reutilizan las tablas de validaciones y proyecciones por recuperación. No
  se añade un puntero oficial ni se toca `InterestGenerationReader`; la
  promoción sólo afecta a la lectura administrativa provisional. No se
  certifica estado histórico ni se activa scheduler.

## 2026-10-27 — Reconciliación de Campañas mediante reservas operacionales existentes

- La recuperación horaria se incorpora a `OperationalTaskCatalog` y ejecuta
  como máximo una dependencia pendiente por pasada. Cada tarea hija conserva
  su propia reserva persistente, auditoría y política de exclusión; se evita
  un cron paralelo o una segunda ruta de escritura económica.
- El límite es de tres intentos no omitidos por tarea y día civil de Madrid
  con origen `scheduler`, contando la ejecución ordinaria. La cadencia
  09:20–23:20 y el límite acotan reintentos automáticos, pero no garantizan
  publicar todas las dependencias el mismo día; la intervención manual sigue
  su autorización operacional independiente.
- La marca «Datos actualizados» se vincula al contexto normalizado de filtros
  por huella SHA-256 sin fechas; el período se acredita por cobertura del
  snapshot y la atribución. Se conserva una marca neutral para filtros o
  fechas no cubiertos, sin crear snapshots nuevos por cada consulta HTTP ni
  alterar los KPI o el contrato económico del informe.

## 2026-10-27 — Cierre mensual como límite de escritura económica de Campañas

- `campaign_investment_closures` es la fuente local de verdad para determinar
  el primer día escribible de Meta, Google y atribuciones. Una ventana que
  atraviesa el cierre se acota al día posterior al último mes `closed` antes
  del fin solicitado; una ventana completamente cerrada no se escribe. Las
  lecturas históricas y `--dry-run` continúan disponibles.
- Cierre/reapertura y escritores comparten un bloqueo asesor en la conexión
  MariaDB/MySQL; cada reemplazo por cuenta revalida el límite dentro de su
  transacción. La espera de bloqueo es limitada y falla sin omitir la guarda.
  Se prefiere esta serialización frente a confiar solo en `--days` del
  scheduler, que también puede ser usado en invocaciones manuales.
- La protección no crea una tabla o scheduler nuevos, no modifica el método
  económico ni los snapshots aprobados. El inventario de cierres debe
  cotejarse operacionalmente antes de reactivar tareas: una ausencia de fila
  `closed` no puede inferirse de la fecha calendario.
- Con cierres no consecutivos, una solicitud ordinaria avanza hasta después
  del último mes cerrado; un mes anterior reabierto exige rango aislado que
  termine antes del cierre siguiente y aprobación económica expresa.

## 2026-10-27 — Campañas publica solo snapshots con linaje persistente

- Se reutilizan `report_sync_runs` de Meta, Google, F2 y Opportunities,
  junto al run del snapshot directo Opportunity–Interest. El build guarda IDs
  de fuentes y rango; la publicación guarda ID de snapshot, ID de atribución
  y fuentes. No se añade esquema ni se interpreta la hora de una fila como
  evidencia suficiente de completitud.
- La ejecución automática de atribución exige fuentes completas. Runs F2 y
  Opportunity posteriores sin cambios materiales no fuerzan reconstrucción;
  el snapshot directo usa una huella de referencias para distinguir cambios
  de contenido de cambios solo de hora. Evidencia ausente o fallida degrada
  el build/publicación, sin fallback a un éxito anterior como estado vigente.
- «Datos actualizados» solo se acredita mediante el último snapshot
  persistido y su run de publicación del mismo linaje que la atribución y
  las fuentes actuales. La fecha publicada es el mínimo de cutoffs fuente.
  Una ejecución fallida deja el dato no verificado en vez de adelantar la
  fecha. Esta regla no certifica por sí sola calidad de datos productivos.

## 2026-10-09 — ROT-5 desacopla SEO de Lead y de Salesforce remoto

- La métrica Salesforce vigente de SEO se deriva únicamente del snapshot local
  FOUNDATION-2: `salesforce_interests.is_deleted = false` y
  `medium = 'Orgánico'`, con fecha `functional_created_at`. No usa UTM,
  source/channel ni fallback Lead y no consulta Salesforce.
- El calendario funcional es `Europe/Madrid`, pero la persistencia de Interest
  está en UTC. Las ventanas se convierten a límites UTC semiabiertos y el último
  día publicable queda acotado por el cutoff F2 menos un día local.
- La proyección está versionada por el ID/cutoff del último F2 por ID, que debe
  estar `completed`; se revalida durante la construcción y antes de publicar.
  Un run F2 posterior, cualquiera que sea su estado, hace fallar el build sin
  sustituir la última proyección válida.
- La identidad analítica nueva es `salesforce_organic_interests` con source
  identifier `salesforce-organic-interests`. La tabla, snapshots,
  evaluaciones y reglas Lead anteriores se conservan como histórico aislado.
  Una migración crea una versión de reglas posterior copiando exactamente los
  umbrales y cambiando solo la identidad Salesforce.
- El comando y horario existentes se conservan por compatibilidad operativa.
  Diagnóstico y readiness pasan a verificar F2/proyección locales; no dependen
  de describe, credenciales o acceso remoto para esta fuente.

## 2026-10-09 — ROT-4 mantiene Campañas sobre evidencia Interest explícita

- El hecho de adquisición funcional pasa a ser el Interest activo del último
  F2 estable. Las tablas y claves con nombres Lead sobreviven únicamente como
  compatibilidad; las filas nuevas persisten identidad/dimensiones Interest en
  columnas propias y dejan la identidad Lead a `NULL`.
- Una asociación Opportunity exacta solo existe con evidencia bidireccional
  `both_match`. El first touch histórico por Account se conserva como método
  distinto, de menor confianza, usando exclusivamente IDs Account y nunca PII;
  no se presenta como relación CRM demostrada.
- El universo funcional exige evidencia explícita de campaña en `utm_campaign`,
  `utm_id` o `utm_content`. `source`, `original_source`, `medium` y `channel`
  permanecen como contexto, pero nunca fabrican una campaña ni una identidad
  `salesforce_origin`. Tampoco se recrea la inferencia Meta histórica basada en
  campos Lead.
- Las filas Lead históricas se conservan para rollback y pueden coexistir con
  una fila Interest para la misma Opportunity. La unicidad Opportunity del
  universo ROT-4 se aplica en el algoritmo de claiming sobre `interest_id`, no
  mediante el UNIQUE legacy que cruzaba ambos universos.
- El estado CRM (`both_match`, unilateral, conflicto o ausencia) se conserva
  separado del método Campañas (`both_match` o first touch Account). Los estados
  `contradiction` e `inverse_shared` bloquean cualquier ganador heurístico.
- F2 y el contexto Opportunity↔Interest se capturan y revalidan antes de
  publicar. La caché versiona estados y cutoffs además de IDs para impedir que
  una transición `running → completed` reutilice una respuesta degradada.
- El sync Lead específico de Campañas deja de estar programado. Su comando,
  servicio y tabla se mantienen aislados para rollback/consumidores legacy;
  ROT-4 no consulta Salesforce durante HTTP ni introduce fallback Lead.

## 2026-10-09 — ROT-3 exige evidencia Opportunity↔Interest bidireccional

- Opportunity continúa siendo el hecho completo de Reservas/Ventas. Interest
  solo aporta `source`; nunca sustituye owner, delegación, fechas, lifecycle ni
  hitos Opportunity.
- Solo `both_match` exacto entre el snapshot directo 4B y el inverso F2 vivo
  autoriza Interest. `direct_only`, `inverse_only`, `contradiction`,
  `inverse_shared`, `unresolved` y `no_reference` no eligen ganador ni activan
  heurísticas.
- La atribución se calcula localmente por chunks y se fija/revalida con IDs y
  cutoffs. No depende del snapshot reconciliado manual 4B ni modifica
  `portal_resolved`, preservando compatibilidad con Campañas hasta ROT-4.
- Rendimiento comercial rota su denominador a Interests activos de Venta. Usa
  `functional_created_at` y el owner actual del último F2; no se presenta como
  owner histórico. Las claves técnicas Lead se mantienen temporalmente como
  aliases para evitar una ruptura del dashboard existente.

## 2026-10-08 — ROT-2 atribuye llamadas solo por Task.WhatId exacto

- Salesforce Task continúa siendo el hecho del informe. La única dimensión CRM
  es la coincidencia exacta local `Task.WhatId = SalesforceInterest.salesforce_id`;
  WhoId queda auditable pero no participa en atribución ni fallback.
- `Portales__c` Task mantiene prioridad: null es llamada directa y un portal
  reconocido es autoritativo. `Interest.source` solo interviene cuando el valor
  Task informado no se clasifica. No se usan Lead, PII, owner, procedencia ni
  otros campos Interest como heurística.
- La relación con un Interest eliminado sigue siendo evidencia histórica. La
  ausencia local no dispara consultas Salesforce ni degrada silenciosamente una
  clasificación previa: puede preservarse con procedencia
  `historical_preserved`, separada de una coincidencia Interest demostrada.
- Sync y reproceso resuelven Interests localmente por lotes. El dashboard no
  depende de FOUNDATION-5, no cambia sus scopes operativos y no consulta Lead.
  El histórico compara campos funcionales para registrar cambios de fuente
  Interest aunque `Task.LastModifiedDate` permanezca estable, sin ruido en
  reejecuciones idénticas.
- La procedencia del histórico se demuestra con la huella Interest anterior y
  nueva ya persistida. Solo una huella modificada que participe en la
  clasificación usa `interest_dependency_changed`; el resto de cambios locales
  usa `local_classification_changed`. `exact_interest` exige igualdad limpia de
  WhatId e Interest ID; un mismatch nunca habilita fallback.
- `historical_preserved` no demuestra causalidad Interest. Solo la combinación
  `exact_interest` + `interest_source_used=true` habilita provenance Interest;
  la preservación permanece en la huella exclusivamente como auditoría.
- La causalidad exige además una diferencia en los outputs directos
  `portal_resolved` o `call_origin`. `is_overflow`, `overflow_reason` y
  `adjusted_duration_seconds` son efectos derivados con causas adicionales y
  no bastan como prueba causal. Cambios locales de equipo, geografía, estado o
  inclusión tampoco se atribuyen a Interest aunque su metadata cambie
  simultáneamente.

## 2026-10-08 — ROT-1 separa Interest del dataset Lead legacy

- Dashboard, Monthly Commercial y la métrica ejecutiva `leads` consumen un
  dataset Interest dedicado; el nombre técnico se conserva por compatibilidad.
  El dataset Lead no cambia porque Campañas lo necesita hasta ROT-4.
- Solo cuenta actividad F5 directa `resolved`, activa y ligada al F2 exacto. La
  desalineación falla de forma segura y nunca recupera actividad por `WhoId`.
- F2 incremental y F5 se orquestan cada hora bajo un lock de pipeline. Los locks
  internos y el pipeline comercial legacy permanecen.
- `source` es Fuente. `portal` solo se conserva como alias técnico compatible,
  sin afirmar equivalencia semántica Salesforce.
- `functional_created_at` es UTC en persistencia, mientras que los períodos
  visibles son `Europe/Madrid`; toda consulta ROT-1 convierte los límites a UTC
  y toda metadata temporal conserva offset. Executive depende únicamente de
  F2 porque su conteo no usa actividad; F5 sigue siendo obligatorio para el
  dashboard operativo.
- Los CSV de auditoría se generan por cursor/chunks. KPI audit no hereda el
  payload Lead: publica un contrato Interest explícito sin PII, y conciliación
  separa scope autorizado de motivos de exclusión funcional.
- Task se modela como fecha de negocio, no como instante: `ActivityDate` fija el
  día Madrid y `CreatedDate` solo desempata dentro de ese día. Event mantiene
  `StartDateTime` como instante. Monthly Commercial comparte el calendario
  Madrid de ROT-1 y convierte sus límites a UTC al consultar persistencia.

## 2026-10-07 — Fuente directa Task/Event–Interest separada del pipeline legacy

- FOUNDATION-5 usa el calificador polimórfico Salesforce
  `What.Type = 'Interes__c'` en dos streams queryAll paginados, uno para Task y
  otro para Event. Se descarta el fan-out por todos los IDs Interest: el coste
  remoto depende de Activities/paginación y no del tamaño de F2.
- Cada página resuelve sus `WhatId` contra `salesforce_interests` mediante
  consultas bulk locales. Esto permite distinguir de forma real
  `interest_not_in_source` sin cargar todo F2, consultar una fila por Activity
  ni inferir una asociación alternativa.
- La evidencia vive en runs/detalle propios y no amplía ni cambia la autoridad
  de `salesforce_activities` o `salesforce_calls`. FOUNDATION-5 no tiene
  consumidor funcional ni scheduler; ROT-1 decidirá posteriormente cómo rota
  los informes.
- Task conserva `ActivityDate` y `CreatedDate`; Event conserva `StartDateTime` y
  `CreatedDate`. No se crea fecha funcional artificial. WhoId es evidencia
  técnica nullable, nunca identidad Interest ni condición de inclusión.
- El snapshot queda versionado por el ID/cutoff F2 exacto y se revalida antes de
  publicar. Salesforce ID es la única identidad; no se almacenan Subject,
  Description, payload, nombres ni PII y no existe escritura Salesforce.

## 2026-10-06 — Evidencias bidireccionales Opportunity–Interest independientes

- El lookup productivo confirmado `Opportunity.HRM_Interes_Origen__c` se captura
  en una fuente FOUNDATION-4B propia, mínima y read-only. No se añade a
  `salesforce_opportunities`, no reescribe
  `salesforce_interests.inverse_opportunity_salesforce_id` y no convierte la
  réplica legacy en autoridad.
- La evidencia directa y la inversa 4A conservan snapshots, lifecycle y cutoffs
  independientes. La reconciliación guarda qué runs y qué instantes compara;
  no afirma simultaneidad cuando los cutoffs difieren y falla si cualquiera de
  los snapshots cambia durante la construcción.
- `salesforce_interests` solo puede aportar lifecycle/presencia de Interest si
  el último `ReportSyncRun` canónico sigue siendo exactamente el F2 registrado
  por 4A. Se valida por ID, cutoff y estado completed antes del materializado y
  antes de publicar; no se infiere estabilidad mediante `updated_at` ni locks
  globales.
- El lifecycle Opportunity directo e inverso se persiste en campos separados,
  junto con el presence status inverso. Una divergencia temporal puede activar
  revisión diagnóstica, pero no cambia los estados de relación ni elige una
  evidencia como autoridad silenciosa.
- La unidad reconciliada es Opportunity sobre la unión de ambos lados. Los
  estados `both_match`, `direct_only`, `inverse_only`, `contradiction`,
  `inverse_shared` y `unresolved` preservan asimetrías sin elegir un ganador.
  Contradicciones, referencias inválidas/no locales y evidencia unilateral son
  diagnósticas y requieren revisión, no atribución automática.
- No se convierte la cardinalidad observada en restricción: varias Opportunities
  pueden referenciar el mismo Interest y varias Interests pueden apuntar
  inversamente a la misma Opportunity. Salesforce ID de 18 caracteres es la
  única identidad; quedan prohibidas heurísticas con Lead, Account, PII,
  vehículo o afinidad temporal.
- Ambos procesos son manuales, con locks, publicación completed, retención
  chunked y errores sanitizados. No se añade scheduler ni consumidor de
  informes en FOUNDATION-4B.

## 2026-10-02 — Resumen Ejecutivo global sobre EXE-1/EXE-2

- `/informes` es el Resumen Ejecutivo global V1. No se crea una ruta paralela ni
  un endpoint JSON adicional: la página server-rendered consume un payload de
  composición preparado por `ExecutiveSummaryService`.
- `ExecutiveSummaryService` es el único compositor EXE-3. Ejecuta EXE-2 una vez
  por request, evalúa cada métrica con EXE-1 y prepara un payload estable con
  `cutoff`, `mtd_period`, `metrics`, `alerts`, `data_health_summary` y `meta`.
  El controller queda limitado a autorización existente y render.
- EXE-3 no recalcula baseline, variación, estado, dirección, thresholds ni
  salud. Esos valores proceden de `ExecutiveMetricRulesEngine` y
  `ExecutiveDailyDatasetService`.
- La presentación separa situación de negocio, dirección y salud del dato. Una
  incidencia de datos no se convierte en alerta de negocio, y una métrica no
  evaluable se muestra como tal sin convertir `null` en cero.
- Las alertas salen exclusivamente de resultados `business_alert=true`. Se
  ordenan por severidad, dirección desfavorable antes que favorable,
  `absolute_difference` y `metric_key`; no existe impacto económico fiable común
  en V1 y no se inventa.
- EXE-3 no inventa causas ni acciones. Si no hay causa confirmada en el contrato
  del motor, la vista solo indica revisión requerida.
- El acceso sigue delegado en `ReportUserAccess::canViewReport(..., 'summary')`
  y por tanto V1 es exclusivo de Administrador/Dirección. No se introduce
  configuración por `report_access_settings` para Summary.

## 2026-10-01 — Dataset ejecutivo diario local y reconciliable

- EXE-2 se implementa como capa local de preparación de datos en
  `App\Services\Analytics\Executive\ExecutiveDailyDatasetService`. Su salida
  alimenta EXE-1, pero no reimplementa reglas de estado, dirección, baseline ni
  thresholds.
- El cutoff ejecutivo V1 se resuelve en servidor con `CarbonImmutable` y
  timezone fijo `Europe/Madrid`: siempre evalúa el último día natural cerrado.
  Las muestras usan rangos semiabiertos `[start, endExclusive)`, excepto el
  adaptador de Leads cuando invoca la API canónica existente que opera con fin
  inclusivo.
- El MTD es exclusivamente contexto y se define como `[primer día del mes del
  cutoff, D+1)` en `Europe/Madrid`. No sustituye `current` ni ninguna referencia
  semanal.
- Tras ROT-1, la métrica técnica `leads` reutiliza
  `SalesforceInterestDashboardDatasetService`: cuenta Interests activos por
  `functional_created_at`, anclados exclusivamente al F2 estable y sin depender
  de F5. Reservas y Ventas reutilizan
  `ReservationsSalesDashboardDatasetService`: reservas desde `reservas_totales`
  por `reservation_date` y ventas desde `production_sales` por `cv_signed_date`.
  No se crean fórmulas paralelas ni consultas simplificadas para EXE-2.
- El valor `0` solo se publica cuando existe evidencia de cobertura completa y
  el universo canónico contiene cero hechos. La ausencia de cobertura,
  desactualización o incidencia se representa con `null`.
- La salud del dato se deriva de evidencia local verificable: `actualizado` si
  el cutoff de fuente cubre `endExclusive`; `desactualizado` si existe cutoff
  pero queda antes del fin requerido; `parcial` si no existe cutoff demostrable;
  `incidencia` cuando el servicio canónico aporta una incidencia real de calidad
  o la sync metadata indica un run no completado. No se aprueba ningún umbral
  temporal por horas.
- Para Reservas/Ventas la autoridad de cobertura base histórica es
  `ReportSyncRun` del dataset `salesforce_opportunities`, cubriendo el rango
  requerido, con estado `completed` y `stats.mode` `period` o `all_history`. Un
  run `modified` nunca prueba cobertura histórica de `reservation_date` o
  `cv_signed_date`; solo puede servir como frescura incremental. Los runs
  `period`/`all_history` también pueden servir como frescura, pero solo para los
  rangos que cubren. `SalesforceOpportunity::updated_at` puede publicarse como
  diagnóstico, pero nunca prueba cobertura suficiente.
- La resolución de esa metadata debe permanecer acotada: EXE-2 no precarga el
  histórico completo de `ReportSyncRun`; selecciona cobertura base y frescura
  con consultas ordenadas y `LIMIT 1`, cacheadas por el conjunto fijo de rangos
  del dataset ejecutivo.
- La salud agregada y `day_complete` de EXE-2 consideran únicamente `current` y
  las referencias obligatorias D-7, D-14, D-21 y D-28. D-364 y MTD mantienen su
  cobertura individual, pero no degradan ni mejoran la evaluación diaria.
- Una deduplicación canónica común en Reservas/Ventas no convierte por sí sola
  una métrica en incidencia ejecutiva. Solo los grupos con
  `breakdown_status=data_quality_incident` bloquean la evaluabilidad del sample.
- EXE-2 no devuelve PII ni Salesforce IDs, no consulta Salesforce ni HTTP
  externo, no usa IA, no envía correo y no crea persistencia diaria. Scopes
  futuros deberán entrar como contexto preparado por consumidores posteriores,
  sin modificar el motor de reglas.

## 2026-09-30 — Motor ejecutivo V1 puro y dirección sin tolerancia

- EXE-1 se implementa como un core puro en
  `App\Services\Analytics\Executive\ExecutiveMetricRulesEngine`. No consulta BD,
  no usa Eloquent, HTTP, Salesforce, Cache, filesystem, Mail, IA ni fecha actual.
  Recibe valores y configuración ya preparados; EXE-2 será quien adapte fuentes
  canónicas locales cuando se apruebe.
- La versión de reglas queda fijada como `executive_metric_rules_v1` y viaja en
  cada resultado para que calibraciones futuras no reinterpreten históricos.
- La dirección queda definitivamente definida sin tolerancia: `actual >
  baseline` es `favorable`, `actual == baseline` es `estable` y `actual <
  baseline` es `desfavorable`. No existe dirección `revisar` en V1.
- El baseline exige las cuatro referencias D-7, D-14, D-21 y D-28. D-364 es
  complementaria y no participa en estado, dirección ni alerta.
- Los estados se calculan combinando magnitud porcentual y puertas absolutas.
  Un nivel solo se alcanza cuando se cumplen ambas condiciones; si no se cumple
  su puerta absoluta, se degrada al mayor nivel inferior válido y, si ninguno
  aplica, a `correcto`. La regla especial `actual = 0` con baseline evaluable
  prevalece y devuelve `critico/desfavorable`.
- `no_evaluable` conserva salud del dato y reason codes estables, pero nunca
  genera alerta de negocio. Las incidencias de datos tampoco se transforman en
  alertas de negocio.
- EXE-1 no infiere causalidad ni recomendaciones de negocio. El contrato separa
  `confirmed_cause`, `possible_cause_to_review` y `recommended_action_key`, que
  permanecen `null` hasta que exista evidencia/catálogo aprobado.

## 2026-09-30 — Reset dedicado para `ReportUser`

- No se usa el broker estándar `users` ni `password_reset_tokens` para Informes,
  porque el login productivo opera sobre `report_users` mediante sesión manual y
  `App\Models\User` pertenece a otro dominio. Convertir `ReportUser` al flujo
  nativo habría ampliado la superficie de regresión del login.
- Se crea una tabla dedicada `report_user_password_reset_tokens` con FK a
  `report_users`, hash SHA-256 del token, hash del email normalizado, expiración
  y marca de consumo. Una nueva solicitud consume tokens previos del mismo
  usuario para evitar enlaces antiguos válidos.
- El token plano solo existe en memoria y en el enlace enviado por Laravel Mail.
  No se registra en logs ni se persiste. El formulario de solicitud siempre
  devuelve el mismo mensaje público para usuarios activos, inexistentes o
  inactivos.
- El envío de email no se realiza en el request HTTP. La solicitud encola un Job
  Laravel dedicado para cualquier email válido no limitado, y el Job es quien
  comprueba existencia/actividad, genera token y envía. El Job implementa
  `ShouldBeEncrypted` para que el email del solicitante no quede en claro en el
  payload persistido de la cola.
- La creación de tokens bloquea la fila del `ReportUser` con `lockForUpdate()`
  antes de consumir tokens previos y crear el nuevo, evitando dos tokens activos
  ante solicitudes concurrentes del mismo usuario sin bloquear usuarios
  distintos.
- Se añade `password_changed_at` a `report_users` para invalidar sesiones de
  Informes anteriores al cambio sin rediseñar el sistema de autenticación. Las
  cookies remember previas ya quedan inválidas al cambiar el hash de password,
  porque el HMAC existente lo incluye.

## 2026-09-30 — Fuente separada de dependencias Opportunity para FOUNDATION-4A

- Las Opportunities requeridas por
  `salesforce_interests.inverse_opportunity_salesforce_id` se consultan mediante
  queryAll read-only y se materializan en una fuente mínima separada ligada al
  ID/cutoff F2 exacto. Salesforce ID REST canónico de 18 caracteres es la única
  identidad; no se usan Lead, Account, vehículo, PII ni heurísticas.
- `salesforce_opportunities` no se amplía ni se rellena con
  `syncBySalesforceIds()`. La auditoría shadow demostró 20 referencias activas
  en SandboxRefreshed ausentes de la réplica legacy y una fila legacy de control
  ausente del mismo org; no se presume la causa, pero legacy deja de ser
  autoridad de presence/lifecycle para 4A.
- Cada reconciliación nueva conserva `opportunity_dependency_run_id` y cada
  detalle `opportunity_evidence_source`. El dependency snapshot prevalece sobre
  cualquier fila legacy coincidente o contradictoria. Los runs 4A históricos
  permanecen intactos mediante columnas legacy nullable.
- `missing` Salesforce se proyecta como `salesforce_missing` e ID inválido como
  `invalid_reference`; ambos requieren revisión. `active` no requiere revisión
  por su mera ausencia legacy. FOUNDATION-4B permanece como evidencia separada
  y fue implementada y certificada posteriormente sin alterar esta autoridad.

## 2026-09-29 — Fuente separada para dependencias Lead de Interest

- Los Leads históricos requeridos por `migration_origin_lead_id` no se añaden a
  `salesforce_leads`, porque ampliar esa réplica alteraría silenciosamente
  universos legacy. Se materializan en tablas 3A separadas, sin PII, mediante
  queryAll read-only y Salesforce ID como única identidad.
- FOUNDATION-3A acepta únicamente Salesforce IDs REST canónicos de 18
  caracteres alfanuméricos. Los IDs de 15 caracteres se materializan como
  `invalid`, no se envían a Salesforce y no se convierten localmente, porque la
  fuente FOUNDATION-2 procede de respuestas REST de 18 caracteres.
- El snapshot 3A queda anclado por ID y cutoff al run exacto de FOUNDATION-2. Se
  exige que el run F2 y el run 3A más recientes estén completed y coincidan; la
  cobertura incompleta o un cambio concurrente bloquean la publicación o la
  reconciliación.
- Para una migration origin, lifecycle y cadena master de 3A prevalecen sobre
  `salesforce_leads`; para un Lead sin Interest continúa la autoridad legacy. La
  procedencia queda materializada en `lead_evidence_source` y
  `lead_dependency_run_id`. El lifecycle conserva `null` para missing/invalid;
  la presencia de una fila legacy activa no convierte esa ausencia de evidencia
  autoritativa en `false`.
- Los runs 3A conservan metadata aunque `report_sync_runs` se pode; por eso
  `source_interest_sync_run_id` no usa FK. La FK desde reconciliation run al run
  3A sí es estable porque la política elimina detalles superseded, no metadata
  de runs 3A.

## 2026-09-28 — Snapshot local de reconciliación Lead–Interest

- La identidad histórica fuerte es únicamente el Salesforce ID de
  `migration_origin_lead_id`; su evidencia procede de FOUNDATION-3A sin ampliar
  `salesforce_leads`. Se prohíben heurísticas de PII, Account o afinidad temporal
  y no se infiere `DuplicateReviewed__c`.
- Se usan runs dedicados porque `report_sync_runs` expresa ventanas/cutoffs que
  no existen en este cálculo local. Las resoluciones se ligan al run: solo
  `completed` publica snapshot y `failed` mantiene parciales diagnósticos.
- Estados de relación: `exact`, `lead_without_interest`,
  `interest_origin_missing_lead`, `interest_without_migration_origin`. Estados
  master: `none`, `direct`, `chain`, `missing`, `self_reference`, `cycle`,
  `depth_exceeded`, `not_applicable`. Persona: `coherent_account`,
  `coherent_lead`, `coherent_none`, `inconsistent`, `not_applicable`.
- El origen histórico nunca se sustituye por el master. `immediate_master` y
  `resolved_master` son evidencia separada; cadenas se recorren con límite y
  ciclos protegidos. La expansión distingue nodos cargados de nodos ya
  expandidos: un master presente en el chunk todavía se inspecciona para
  descubrir por lote el siguiente salto externo. `converted_account_id` no es
  una regla contractual.
- La idempotencia es lógica: un run completado reemplaza las filas del snapshot
  completado anterior, mantiene métricas históricas y nunca confunde parciales
  fallidos con el estado válido.
- La regla única de conflicto marca: persona `inconsistent`; master `missing`,
  `self_reference`, `cycle` o `depth_exceeded`; origen de migración sin Lead
  local; alignment `other`; y `matches_origin` cuando existe master válido
  `direct/chain`. No marca por sí sola `lead_without_interest`,
  `interest_without_migration_origin` ni `no_current_lead`.
- El detalle materializado está acotado: durante un fallo pueden coexistir como
  máximo el último snapshot `completed` y el parcial del último `failed`; tras
  éxito queda solo el completed actual. Runs anteriores conservan métricas. La
  limpieza protege por ID el run actual y, si éste falla, el último `completed`;
  elimina detalles del resto de runs finalizados, con cursor por PK, lotes de
  1.000 y transacciones pequeñas. Así la ruta `failed` también reintenta restos
  de completed superseded dejados por un garbage collection anterior.
- Publicación y garbage collection son fases separadas. Una vez marcado el run
  `completed`, un fallo posterior de cleanup incrementa `cleanup_errors` pero
  no degrada el run ni invalida su snapshot íntegro; una ejecución posterior
  —termine completed o failed— reintenta los detalles superseded restantes. Si
  ese segundo cleanup también falla, la cota física puede excederse de forma
  temporal sin poner en riesgo el último snapshot válido.

## 2026-09-28 — Persistencia inequívoca del sync de Interest

- `salesforce_interests` no usa `upsert()`: MySQL/MariaDB ignora `uniqueBy` y
  puede resolver `ON DUPLICATE KEY UPDATE` mediante cualquiera de sus índices
  UNIQUE. Con `salesforce_id` y `migration_origin_lead_id` independientes, eso
  podría actualizar un Interest distinto al entrante.
- El persister específico precarga ambos identificadores por chunk, rechaza
  colisiones antes de escribir, inserta altas mediante `insert()` bulk y dirige
  cada modificación real por PK local. `migration_origin_lead_id UNIQUE` se
  conserva como defensa final ante carreras; una violación siempre falla el run.
- Un fallo de la operación inicial del chunk es fatal. El replay individual es
  exclusivamente diagnóstico: puede conservar escrituras parciales y auditar
  IDs, pero nunca convierte el run original en completado.

## 2026-09-25 — Watermark y lifecycle del sync de Interest

- `report_sync_runs` es la autoridad del watermark: solo un run
  `salesforce_interests/salesforce` completado puede aportar
  `source_cutoff_at`. Cada ejecución fija su cutoff UTC al comenzar; el
  incremental vuelve a consultar desde watermark menos un solape configurable.
- La lectura activa y de eliminados es paginada. Eliminados usa queryAll y
  materializa `query_all_deleted`; una observación activa posterior limpia el
  lifecycle. `SystemModstamp` gobierna la ventana y documenta la detección de
  borrado, pero no sustituye `LastModifiedDate`.
- Cada fila se materializa antes de persistirla. El timestamp local de sync no
  participa en detección de cambios y las páginas se dividen en chunks locales
  de 200 antes de la escritura.
- Los errores por registro viven en una tabla aditiva vinculada lógicamente al
  run mediante FK local con cascade. Persistencia usa mensaje genérico y código
  técnico acotado; remoto usa el sanitizador común. No se conservan SQL,
  bindings, respuestas completas, SOQL, tokens, payloads ni datos de contacto.

## 2026-09-25 — Interest como capa local aditiva y materializada

- Se crea `salesforce_interests` en lugar de reinterpretar
  `salesforce_leads`. Mantiene PK local + Salesforce ID externo y no usa FK a
  tablas Salesforce locales, porque futuras cargas podrán llegar fuera de orden
  o contener referencias eliminadas, fusionadas o aún no sincronizadas.
- No se crea tabla Persona. Cada Interest materializa
  `canonical_person_type` y `canonical_person_salesforce_id`: Account prevalece
  sobre Lead; si ambos faltan, ambos quedan `NULL`. Esto evita matching inseguro
  por contacto y permite agrupar varios Interests sin fusionarlos.
- `functional_created_at` materializa
  `COALESCE(IN_Fecha_Creacion_Origen__c, CreatedDate)`. Así no se recalcula en
  cada request ni se usa la fecha técnica local como fecha funcional. Null,
  vacío y whitespace se consideran ausencia de fecha de origen.
- `SalesforceInterestFoundationResolver::materialize()` es la única API
  canónica para derivar persona y fecha. El evento `saving` del modelo es solo
  un safety net para `create`/`save`/`update`. Los futuros procesos bulk deben
  materializar cada array antes de `insert`/`upsert`, porque Eloquent no emite
  eventos de modelo para esas operaciones; no se sustituirá el procesamiento
  bulk por escrituras registro a registro.
- Estado, tipo, fuente, medio y canal se almacenan sin enum/check ni
  normalización implícita. Valores nuevos se conservan y su control de calidad
  pertenece a fases posteriores.
- El Lead de migración es único y nullable conforme al contrato Salesforce.
  Opportunity inversa no es única, para no ocultar incoherencias futuras.
- Se aplazan columnas de descarte hasta confirmar sus tipos y los índices de
  dimensiones hasta disponer de datasets y planes de consulta reales.

## 2026-09-23 - Contrato temporal y dual de Resumen Dirección

Resumen Dirección distingue de forma estable **Producción del período** de la
**Cohorte de oportunidades creadas en el período**. Producción imputa Reservas
por `reservation_date` y Ventas de RecordType Venta/Cambio por
`cv_signed_date`; la cohorte pertenece siempre a `created_date` y sus reservas,
caídas y firmas describen el estado o resultado actual de esas oportunidades,
aunque el hito sea posterior. Tasación, otros tipos y tipo ausente no son venta
producida, sin redefinir por ello el KPI legacy `kpis.cv_firmados`. Reservas vivas
actuales de todas las fechas permanece como contexto separado y no se suma a
ninguno de los dos bloques.

Todos los rangos internos son semiabiertos `[start, end)` en la zona horaria de
la aplicación. Las fechas visibles `inicio`/`fin` conservan compatibilidad y
cada período añade metadata técnica con inicio incluido, fin excluido,
semántica y timezone. El criterio de fecha legacy se oculta solo en Resumen y
continúa operativo en las otras pestañas; no puede redefinir Producción ni la
cohorte de creación.

El contrato JSON es aditivo: `produccion_periodo` y `cohorte_creacion` no
cambian la semántica de `kpis`, `comparativa`, `universe_date_criterion`,
`universe_date_label` ni `periods`. La auditoría existente admite la métrica
explícita `cv_firmados_periodo` y comparte con el KPI la selección temporal y la
deduplicación. Un grupo de venta con clasificación incompatible no se resuelve
por precedencia técnica: se excluye del total y se identifica como incidencia
de calidad. No se incorporan nuevos datos personales.

El catálogo de filtros se forma con la unión relevante de Producción y Cohorte
bajo el scope ya resuelto en servidor. El dataset de Resumen avanza a la caché
`reservas-ventas-dashboard-v7`; su identidad usa límites visibles/canónicos
estables y el payload conserva la metadata técnica exacta del cálculo cacheado.
V6 expira por TTL y la caché V4 de Rendimiento comercial no cambia.

## 2026-09-23 - Contrato funcional del Resumen Ejecutivo V1

El primer Resumen Ejecutivo tendrá visión global y acceso exclusivo para
Administrador y Dirección. La autorización y los datasets deberán admitir en el
futuro scopes de Area Manager y Manager sin rehacer la lógica, pero V1 no concede
esos accesos. El informe evaluará el último día cerrado y mostrará el mes en curso
hasta ese mismo corte solo como contexto informativo. Sus métricas iniciales son
Leads, Reservas y Ventas.

La referencia principal será la media de D-7, D-14, D-21 y D-28, con las cuatro
referencias obligatorias. D-364 será complementaria y no podrá cambiar por sí
sola el estado. Los estados funcionales son Correcto, Atención, Desviación,
Crítico y No evaluable; la dirección es Favorable, Desfavorable o Estable; la
salud del dato es Actualizado, Parcial, Desactualizado o Incidencia. Si falta una
de las cuatro referencias, el día está incompleto o existe una incidencia de
sincronización, el resultado será No evaluable y no generará alerta de negocio.
Las incidencias de datos tampoco se convierten en alertas de negocio.

El contrato conceptual calcula:

```text
variacion_pct = ((actual - baseline) / baseline) * 100
magnitud_variacion_pct = abs(variacion_pct)
diferencia_absoluta = abs(actual - baseline)
```

Las bandas de estado se aplican sobre `magnitud_variacion_pct`: Correcto es menor
del 15 %; Atención, desde 15 % incluido hasta 25 % excluido; Desviación, desde
25 % incluido hasta 40 % incluido; y Crítico, superior al 40 %. Los mínimos de
Leads, Reservas y Ventas se evalúan con `diferencia_absoluta`. Para alcanzar
Atención, Desviación o Crítico debe cumplirse simultáneamente el mínimo del nivel:
Leads exige respectivamente 30, 50 y 100, con baseline mínimo evaluable 100;
Reservas y Ventas exigen 3, 5 y 8, con baseline mínimo evaluable 5.

El estado y la dirección son dimensiones separadas. Una subida grande puede ser
Crítico/Favorable y una caída grande, Crítico/Desfavorable. No se fija todavía
una tolerancia para Estable: su contrato exacto debe definirse mediante
especificación y pruebas antes de implementar EXE-1. Si `actual = 0` y el
baseline alcanza su mínimo evaluable, el estado es Crítico y la dirección
Desfavorable. La especificación ejecutable deberá cubrir todos los límites antes
de implementar el motor.

Se publicarán como máximo cinco alertas: primero por severidad, después las
desfavorables antes que las favorables y, a continuación, por impacto económico
solo cuando exista un dato fiable; si no existe, por volumen absoluto. Nunca se
inventará impacto económico. Las acciones recomendadas serán fijas, versionadas,
con clave única y auditables. Una causa solo se afirmará como confirmada cuando
los datos la demuestren; en otro caso se mostrará «Posible causa a revisar».

V1 no utilizará IA. SISTRIX y GEO/IA quedan fuera y ocultos. El correo ejecutivo
general se enviará durante el piloto únicamente a `carlos.torres@hrmotor.es` a
las 08:00 `Europe/Madrid`. El correo SEO existente se mantiene independiente
mientras SEO no se incorpore expresamente al correo ejecutivo general.

## 2026-09-22 - Permisos y cierre productivo de Rendimiento comercial

Administrador mantiene lectura global, auditoría y edición del objetivo
mensual. Director mantiene lectura global y auditoría, pero el objetivo es de
solo lectura. Area Manager dispone de lectura y objetivo de solo lectura
exclusivamente para su zona, con scope forzado en servidor, sin auditoría y con
respuesta 403 si no tiene zona configurada. Los parámetros HTTP no amplían el
ámbito y no se concede acceso a otros roles.

El objetivo sigue siendo único por mes y se aplica individualmente a todos los
comerciales evaluables, sin convertirse en objetivo por zona, delegación o
comercial. La validación productiva de solo lectura, registrada sin PII,
confirmó la retroactividad de las caídas: la Opportunity permanece única, la
fecha original de reserva no cambia, el mes original se reclasifica y deja de
aportar al cumplimiento, mientras la cancelación histórica permanece imputada
al mes de `transitioned_at`. Esta evidencia valida la mecánica, no certifica
todo el histórico ni modifica los estados de cobertura.

## 2026-09-14 - Último mes cerrado por defecto en Rendimiento comercial

La pestaña usa el mes natural anterior de `Europe/Madrid` como valor inicial y
de reset, calculado una sola vez en Blade. El mes actual se expone al JavaScript
como metadata descriptiva del servidor, para no depender de la zona horaria del
navegador. Cuando el payload corresponde a ese mes se muestra el aviso de
resultado provisional; loading/error lo limpian.

No se modifica ninguna fórmula: objetivos individuales/globales siguen siendo
mensuales completos y los umbrales del semáforo, cumplimiento, ranking y equipo
usan actividad acumulada sin prorrateo ni proyección.

## 2026-09-14 - Caché V4 serializable y calidad mensual de Rendimiento comercial

La base cacheada de Rendimiento comercial guarda exclusivamente arrays y
escalares bajo `reservas-ventas-commercial-performance-base-v4`; las
`Collection` quedan fuera de la frontera de caché y se reconstruyen solo para
presentar. Se mantiene `cache.serializable_classes=false`, por lo que un store
persistente no puede convertir clases de Laravel en `__PHP_Incomplete_Class`.
No se limpian entradas V3: expiran con su TTL normal.

Los contadores de calidad se acumulan por mes de hito/grupo y el payload expone
solo el bloque del mes seleccionado. Esta separación evita mezclar cuatro meses
en la UI sin cambiar funnel, deduplicación, incidencia de datos, universo,
objetivo o ranking. La auditoría aplica filtros organizativos sobre atribución
resuelta antes de la paginación.

## 2026-09-11 - Universo evaluable posterior a la agregación en Rendimiento comercial

La certificación histórica de delegación sigue resolviéndose en el roster, pero
la evaluabilidad se decide únicamente tras agregar los hechos mensuales. Esto
evita que un registro de roster sin actividad consuma objetivo o altere ranking
y medias. La actividad real se limita a Leads, Opportunities, reservas totales,
ventas válidas y ventas caídas; una cancelación aislada no basta.

Los agregados de equipo se preagrupan en memoria por delegación y solo contienen
filas evaluables. El payload expone un bloque `universe` separado de `summary`
para que el cumplimiento global no mezcle actividad visible, incidencias ni el
filtro Comercial. Las incidencias de datos se mantienen reconciliables en un
bloque independiente, sin renderizarlas como comerciales.

## 2026-09-10 - Semántica de funnel en Rendimiento comercial

- Las caídas de Reserva/Venta se derivan del estado actual local de la
  Opportunity (`Cerrada Perdida`), no de OpportunityHistory. Reserva caída se
  ancla a `reservation_date`; Venta caída se ancla a esa fecha o, si no existe,
  a `cv_signed_date`.
- El cumplimiento usa solo reservas del mes cuya Opportunity no está perdida.
  Se conserva el cálculo a nivel de reserva original para no mezclar ventas
  firmadas de otros meses. Las cancelaciones históricas siguen separadas para
  cobertura y auditoría.
- Ante duplicados con clasificación contradictoria no existe precedencia por
  estado ni por orden de llegada: el grupo se atribuye a Incidencia de datos y
  solo conserva el hecho demostrable. El conflicto de firma usa vehículo +
  `cv_signed_date`; no altera la imputación de Venta caída por
  `reservation_date`. Las métricas derivadas no duplican incidencias.

## 2026-09-08 - Base cacheada para Rendimiento comercial

La construcción de cuatro meses de Rendimiento comercial se separa de los
filtros interactivos y se identifica solo por mes y versiones O(1) de sus
fuentes. Los filtros organizativos se resuelven sobre filas agregadas ya
cacheadas, preservando la población de ranking. Los Leads con tipo materializado
se agregan en SQL por mes y responsable efectivo; los legacy nulos siguen el
fallback PHP para preservar semántica.

## 2026-09-07 - Referencia única de equipo en Rendimiento comercial

Las comparativas de Rendimiento comercial reutilizan de forma estricta la
población `ranking_eligible=true` del universo ya acotado por Zona y Delegación.
Sin filtros organizativos no se agrupa por delegación: la referencia es todo el
conjunto evaluable. El filtro Comercial se aplica después y solo reduce las
filas mostradas, por lo que no puede alterar ranking, media ni ratios de
referencia. Esta única definición evita denominadores inconsistentes y mantiene
la comparación en O(n) sobre datos locales, sin consultas adicionales.

## 2026-08-26 - Dirección Comercial como derivación canónica de Area Manager

La comisión de Oscar Ortega se identifica por el Salesforce User ID estable
`0057R00000B2SGg`; el nombre no participa en la decisión económica. No se modela
como Area Manager porque no tiene delegaciones, objetivos ni KPI propios.

`AreaManagerCommissionDashboardService` calcula una sola vez el 40 % de la suma
global de `final_total` y lo publica como `commercial_director`. Blade, XLSX y el
snapshot consumen ese bloque sin fórmulas paralelas. Los builds por zona lo dejan
en nulo para impedir exposición o cálculos parciales. Esta decisión evita que un
cambio de nombre o un refactor del export eliminen silenciosamente la comisión.

## 2026-08-25 - Actividad mensual y hechos históricos verificables

La pestaña Rendimiento comercial se separa del dataset de cohorte existente. Un
hito pertenece al mes de su propia fecha y los ratios pueden superar el 100 %;
no se intenta vincular reservas/ventas al Lead del mismo mes ni crear scoring.

La separación de datasets no implica duplicar filtros: el bloque superior es la
única fuente DOM para zona, delegación y comercial. El modo de la pestaña decide
qué controles adicionales son visibles y si un cambio ejecuta el dataset legacy
o el mensual. Una selección ajena al nuevo universo se elimina antes de renderizar
y provoca una sola recarga correctiva.

La fecha de cancelación procede únicamente de una transición demostrable en
`OpportunityHistory`. `OpportunityFieldHistory` no aportó filas. Se conserva el
ID del historial, etapa previa, etapa nueva y timestamp; candidatos sin etapa
previa quedan no evaluables. `CloseDate` y `LastModifiedDate` se rechazan como
aproximaciones funcionales, aunque el segundo se usa para descubrir registros
antiguos modificados en la ingesta incremental.

`Delegacion_del_propietario__c` es una fórmula de la delegación actual del owner
y no acredita historia. Como tampoco existe `UserFieldHistory`, se adoptan
intervalos append-only observados desde la implantación. Como excepción de
negocio aprobada el 27/08/2026, la primera asignación fiable, normalizada y sin
evidencias contradictorias puede materializar un intervalo cerrado desde
`2026-04-01 00:00 Europe/Madrid` hasta la primera observación real. Su source es
`business_bootstrap_2026_04`: es evaluable para filtros, objetivo y ranking,
pero nunca se denomina observación o certificación Salesforce. El dato observado
no se mueve ni sobrescribe; sin dimensiones o con contradicción, el período
permanece no certificable. Una contradicción abre además una alerta operacional
durable `commercial_bootstrap_conflict` basada únicamente en IDs técnicos.

El bootstrap es una operación inicial controlada, no una consecuencia de la
captura periódica. `captureCurrentUsers()` solo persiste observaciones reales.
`salesforce:sync-monthly-commercial` lo ejecuta exclusivamente con la opción
manual `--bootstrap-performance-history`; el scheduler de quince minutos no
incluye esa opción. Una reejecución manual sigue siendo idempotente para los
usuarios ya materializados, mientras que un alta posterior nunca recibe meses
anteriores por una captura normal.

La cohorte bootstrap queda fijada por el mínimo `observed_from` de todos los
snapshots `salesforce_user_observation`. Solo son bootstrapables los usuarios
cuyo primer snapshot observado coincide exactamente con ese instante de la
fotografía inicial. Una primera observación posterior se clasifica para siempre
como `not_initial_cohort`, incluso ante una reejecución manual. Si el primer
snapshot del lote inicial carece de dimensiones, una observación posterior no
se usa para rellenarlo retrospectivamente.

La unidad mensual se fija en Salesforce User ID. La delegación no forma parte de
la clave: cobertura incompleta o más de una delegación en el mes deshabilita
media/ranking, pero conserva una única fila y objetivo. Un intervalo abierto
certifica el corte transcurrido del mes actual; meses cerrados exigen cobertura
continua completa. El roster cero solo nace de esa cobertura demostrable.

El objetivo efectivo se materializa al primer acceso con `is_explicit=false`.
Esto congela el default vigente sin impedir una edición posterior auditada.
El cumplimiento agregado divide las reservas operativas incluidas por la suma
de objetivos de las filas comerciales incluidas. Las incidencias no son personas
comerciales y por ello tienen objetivo, cumplimiento, semáforo y ranking nulos.

Los identificadores de esquema largos no se dejan a la convención de Laravel:
la FK del actualizador se denomina `commercial_perf_target_updated_user_fk` y el
UNIQUE del historial `sf_opp_stage_history_uq`. Así se conserva la semántica y se
cumple el máximo de 64 caracteres de MySQL sin renombrar tablas o columnas.

Una consulta de `OpportunityHistory` solo acredita cobertura después de que
consultas y persistencia local terminan correctamente. Intervalos solapados se
unen al leer; cualquier hueco produce N/A, no cero. Las transiciones con reserva
posterior se conservan como `reservation_after_transition` para auditoría y no
cuentan. La captura de delegaciones pertenece únicamente al sync mensual y una
clave única `(salesforce_user_id, open_marker)` impide dos intervalos abiertos.
Para el mes actual el horizonte funcional termina en el último cutoff del sync,
no en `now()`. El sync captura el cutoff al iniciar, limita consultas e intervalos
a ese instante y la UI publica el corte persistido; el reloj no lo amplía.
Un intervalo con `opportunity_not_local` persiste la incidencia y se marca no
apto para KPI hasta que un backfill solucione la dependencia y el rango se repita.
Una candidata Cerrada Perdida sin etapa previa demostrable se persiste como
`previous_stage_not_demonstrated` y bloquea igualmente; permanecer en Cerrada
Perdida desde una fila anterior no es una transición y no bloquea.

Las dependencias visibles se derivan del estado actual de las transiciones, no
de sumar intervalos históricos solapados. Una reejecución que actualiza la
calidad y aporta cobertura certificada elimina la deuda ya resuelta sin ocultar
incidencias que continúen pendientes.

Cuando `OpportunityHistory` referencia una Opportunity local ausente, el mismo
sync solicita únicamente esos IDs, en lotes de 100, mediante el SELECT y el
`updateOrCreate` canónicos de `SalesforceOpportunitySyncService`. La transición
se reclasifica en la misma ejecución. Un ID no devuelto conserva
`opportunity_not_local` y bloquea la certificación.

Un cambio observado de delegación o zona cierra/abre intervalos y crea una
alerta operacional `low` deduplicada por usuario, instante y dimensiones. Si el
cambio divide un mes, la actividad individual se conserva, pero el mes completo
no recibe una delegación arbitraria ni participa en ranking de equipo.

El filtro principal de usuarios sigue limitado al universo existente. Para
detectar una salida de perfil sin falsear `IsActive`, se refrescan por Salesforce
ID únicamente usuarios locales relevantes o con snapshot abierto. El servicio
de snapshots cierra el intervalo si el usuario está inactivo o ya no pertenece a
los perfiles comerciales; las reglas de Leads, Comisiones, Llamadas y Area
Manager no cambian.
Para reconstruir meses históricos, la identidad también se carga si existe un
snapshot solapado aunque el perfil actual sea no comercial. El snapshot acredita
el pasado; el perfil actual limita únicamente pertenencia presente y futura.
Leads, Opportunities, reservas, ventas y cancelaciones comparten esa misma
elegibilidad: un responsable no presente en el universo verificable se agrega a
incidencia y queda auditado como `non_commercial_responsible`, sin contaminar
objetivos ni comparaciones de equipo.

El sync diario de Opportunities se sitúa a las 07:10: queda después de Campañas,
refresco, Stock —que también escribe Opportunities— y el bloque SEO, evitando
una fotografía concurrente conocida sin alterar reglas de otros módulos.

## 2026-08-24 - Responsable financiero por dimension de zona

El responsable financiero no se deriva de `Opportunity.OwnerId`, porque ese ID
pertenece al comercial de la operacion. Se adopta una clave tecnica estable por
zona financiera y la delegacion normalizada como segundo nivel auditable. Esto
permite agregar distintos owners comerciales sin nombres humanos como clave y
mantiene una sola coleccion para resumen, delegaciones y trazabilidad.

Las reglas de Irene y Nuria se asocian a `zona_irene` y `zona_nuria` desde
2026-06 y sustituyen por completo los bloques estandar con comision neta por
`0.005`. El redondeo se reconcilia a centimos en el ultimo agregado de
delegacion para que su suma coincida con el total del responsable; las bases
economicas y la comision financiera nunca se ajustan. El ajuste distinto de cero
se expone en la fila y en el diagnostico administrativo.

Una zona financiera explicita desconocida nunca cae al mapping de delegacion. Si
contiene comision o descuento, el payload queda `ready=false` y las exportaciones
se bloquean; si no tiene impacto economico permanece excluida y auditable. Esta
politica evita asignaciones silenciosas sin ampliar el catalogo por aproximacion.

La sincronizacion puede reintentar una sola vez sin un campo opcional de Account
si la primera SOQL es rechazada. Un segundo fallo se propaga. Se prefiere este
fallback acotado frente a impedir la actualizacion de todos los campos
financieros por una dependencia no funcional del modulo.

## 2026-08-21 — Correo ejecutivo SEO congelado e idempotente

El resumen ejecutivo SEO se envía siempre a las 08:00 Europe/Madrid y consume
las evaluaciones versionadas existentes; no tiene scoring, thresholds ni motor
analítico propio. Los destinatarios se configuran en BD exclusivamente por
Administrador/Director, mientras transporte y secretos SMTP permanecen en el
entorno.

El contenido se congela por fecha antes del primer envío y cada destinatario
recibe un mensaje individual. Un ledger con unique fecha+destinatario y claim
atómico evita duplicados y permite reintentar solo fallos. Las entregas que
quedan `sending` no se reintentan automáticamente porque el SMTP pudo aceptar el
mensaje antes de que el proceso cayera. El fallo SMTP y la confirmación local se
tratan como fases separadas: después de un retorno correcto del transporte, una
confirmación local fallida o de cero filas permanece `sending` salvo que la BD
demuestre que ya está `sent`; nunca vuelve automáticamente a `failed`.

## 2026-08-11 — Hardening transversal y recuperabilidad

Se conserva Basic Auth de Comisiones por compatibilidad, pero las credenciales
se modelan en configuración de entorno como entradas con `integration`,
`credential_id`, `username`, `password` y revocación. Esto permite coexistencia
durante rotación, identificación auditable y rate limit por integración sin
almacenar secretos en base de datos.

Las alertas técnicas se representan mediante `operational_alerts`, deduplicadas
por fingerprint y accesibles solo a Administrador. El estado de Stock existente
se conserva como entidad de dominio, pero deja de generar email y escrituras en
Salesforce. Los fallos del scheduler abren alertas y los éxitos posteriores las
resuelven.

La retención pone a `NULL` únicamente los ocho `raw_payload` sin lectores
funcionales, en vez de borrar la fila normalizada. Cinco payloads aún leídos por
informes/reconstrucciones quedan bloqueados hasta materializar esas dependencias.
Las ejecuciones y alertas resueltas sí se borran por chunks. Snapshots, cierres,
atribuciones e historiales quedan fuera. La migración añade índices exactamente
para estas consultas; por su coste DDL se despliega en ventana controlada y no
se considera reversible cuando `operational_alerts` ya contenga datos.

El rollback operativo preferido es código compatible o forward fix. Se prohíbe
documentar `migrate:rollback --step=N` como mecanismo genérico.

## 2026-08-06 — Cohorte única y auditoría minimizada

Se adopta una única resolución de cohorte por informe para alimentar KPI y
auditoría de Reservas/Ventas. Los decoradores de auditoría pueden enriquecer la
misma fila, pero no aplicar filtros funcionales adicionales.

La exportación estándar se considera un artefacto de conciliación, no una
extracción CRM: se retiran `Opportunity.Name`, `Account.Name` y datos de
contacto porque no son necesarios para reconstruir KPI o duplicados. Cualquier
consumidor futuro de PII requerirá un flujo distinto y aprobación explícita.

Para Llamadas, los valores estructurados se representan mediante JSON explícito
y la cardinalidad se define por `Task.Id`, incluidas las Tasks excluidas de KPI.

## 2026-08-07 — Tipo Venta y contenido descriptivo

La clave funcional Venta agrupa Venta, Venta con cambio, Lead y Ayvens. Como el
tipo normalizado está materializado en `salesforce_leads`, la modificación se
acompaña de un comando de reproceso idempotente y con modo simulación; no se
reconstruyen automáticamente los snapshots de Campañas.

Reservas/Ventas no utiliza IA ni un contrato de recomendaciones. Sus
comparativas y porcentajes se limitan a información descriptiva de cohortes.

## 2026-08-07 — Clasificación operativa de Llamadas

La exclusión de `Pruebas comunidad comercial` se materializa con el perfil
Salesforce verificable de la identidad operativa y el motivo estable
`excluded_test_profile`; `missing_call_object` conserva prioridad. La regla de
duración 5/10 se centraliza en `CallClassificationRules` y la ausencia de equipo
se representa como `unassigned`, sin convertir equipos en geografía.
## 2026-08-07 — Cierre mensual de inversión de Campañas

El cierre congela exclusivamente inversión agregada por campaña y conserva un
snapshot versionado. Reabrir exige motivo sin borrar snapshots. Las atribuciones
ambiguas no se degradan a Salesforce-only: se auditan y no entran en KPI.
## 2026-08-07 — Métricas Salesforce-only de Campañas

Salesforce-only puede contribuir Leads, Oportunidades y su ratio derivado. Las
métricas de resultados comerciales, importes y economía se consideran no
aplicables y no se agregan en KPIs de Campañas.
## 2026-08-07 — Simulación no persistente de atribución de Campañas

El dry-run usa `CampaignAttributionBuilderService`, no un motor paralelo. No
borra, inserta, actualiza ni invalida caché; exige conciliación de particiones
y unicidad de atribución KPI antes de permitir aprobar una reconstrucción.

## 2026-08-13 - Shell comun y modulos estrategicos fijos

Resumen y SEO y Analytics se modelan separadamente de los seis informes con
minimo configurable. Su autorizacion es fija en servidor para Administrador y
Director; las filas historicas de `report_access_settings` no participan en
esa decision y la pantalla de permisos no los edita. `/informes` renderiza el
Resumen para esos dos roles y conserva la redireccion al primer informe
operativo autorizado para el resto.

La estructura exterior se implementa como componente Blade anonimo, CSS y
JavaScript propios, sin introducir un framework frontend. La preferencia de
sidebar es local al navegador y no forma parte del modelo de usuario. Esta
separacion permite incorporar paginas futuras aportando solo metadatos, assets
y contenido, sin duplicar autenticacion, branding o navegacion.

## 2026-08-14 - Design System namespaced y migracion progresiva

Los nuevos contratos visuales usan tokens `--report-ui-*`, clases
`report-ui-*` y componentes Blade presentacionales. No se modifican selectores
legacy de forma transversal: cada dashboard se migrara en un lote separado con
validacion funcional y visual. Resumen y SEO/Analytics validan la capa comun sin
datos ficticios. Los estados analiticos tienen cinco claves cerradas y cualquier
valor desconocido se representa como `not-evaluable`. Superficies y controles
usan radios discretos; los pills se reservan a badges, estados y chips con esa
semantica. Esta politica no se aplica globalmente al CSS de dashboards legacy,
que se migraran progresivamente. Los KPI analiticos se agrupan preferentemente
en strips continuos, las tabs usan texto y linea activa, y las tablas densas son
el patron principal para datos detallados. Referencias externas solo orientan
estructura y densidad; colores, marca e identidad permanecen HR Motor.

## 2026-08-17 - Readiness e ingesta SEO desacoplados del render

> Histórico: ROT-5 sustituye únicamente la fuente Salesforce Lead descrita en
> esta decisión por la proyección Interest local definida el 2026-10-09. Los
> contratos Search Console/GA4 y la conservación del histórico siguen vigentes.

La pantalla SEO solo interpreta configuración local y no llama proveedores. La
verificación real y la ingesta son procesos CLI/scheduler read-only y
sanitizados. Search
Console y GA4 comparten únicamente el flujo técnico OAuth; sus credenciales,
scopes y properties son independientes y no reutilizan Google Ads. Salesforce
Lead orgánico y GA4 Key Events conservan cardinalidades separadas.

Los agregados diarios exactos de Search Console se almacenan separados de sus
rankings top, porque estos últimos no son exhaustivos y no pueden alimentar KPI
ni ceros. SEO preserva la semántica legacy
`LEA_SEL_Medio_Origen__c -> salesforce_leads.medio_origen`: su métrica orgánica
vive en una proyección propia basada en `Medio_origen__c = 'Orgánico'`. Cada
fuente conserva cutoff y timezone. El dataset publica únicamente cutoffs de
ejecuciones completadas y solo habilita KPI con cobertura diaria local completa;
el resumen conjunto usa el menor cutoff y los rankings conservan el periodo
propio de Search Console.

GA4 define Conversiones web orgánicas exclusivamente como `keyEvents` con
`defaultChannelGroup = Organic Search` y `platform = web`; España usa
`countryId = ES`. Conserva crédito decimal y permanece separado de Lead orgánico
Salesforce, sin suma ni deduplicación. Su cutoff es operativo, basado en timezone
de property y lag configurable, y se refresca mediante ventana móvil: no se
declara final como Search Console.

## 2026-08-18 - Salud técnica SEO acotada y factual

Salud técnica no es un crawler: monitoriza únicamente Home, URLs estratégicas
configuradas y páginas del ranking local Search Console. Sitemap se utiliza para
infraestructura y membership de esos candidatos, nunca para rastrear todo el
sitio. No se infieren URLs de Stock mientras no exista un mapping público
verificable.

Las comprobaciones HTTP persisten hechos técnicos (respuesta, redirects,
noindex, canonical y sitemap). La clasificación de severidad y las alertas
analíticas pertenecen a un motor posterior. Todo fetch pasa por allowlist exacta
de hosts, validación DNS pública y redirects manuales; el dashboard nunca accede
a la red.

## 2026-08-19 - Comparación factual transversal mediante snapshots

Se adopta un motor transversal sin Eloquent ni conocimiento de SEO. La versión
`same_weekday_v1` compara el día cerrado con D-7/D-14/D-21/D-28 exactos, exige
3/4 referencias y conserva D-364 como dato opcional. Cada métrica usa el cutoff
cerrado de su propia fuente; una ausencia nunca se convierte en cero y una
referencia cero nunca produce una variación infinita.

Los resultados se materializan en snapshots idempotentes separados de scoring,
thresholds y severidad. SEO es el primer adaptador y aísla properties mediante
identidades técnicas no secretas y SHA-256. El rolling rebuild no borra
históricos. No se aplica pruning a snapshots hasta aprobar una retención
específica, ni se extiende esta decisión a CSS o lógica de dashboards legacy.

## 2026-08-21 - Evaluaciones analíticas separadas y versionadas

Los snapshots factuales no incorporan estado ni severidad. La interpretación se
persiste aparte, vinculada a una versión inmutable de reglas. SEO inicia este
contrato con 10/20/35 % más puertas de materialidad para volúmenes; CTR y
Posición se evalúan por unidades absolutas. Las mejoras materiales se señalan
como oportunidad favorable, nunca automáticamente como Crítico.

Administrador y Director pueden crear una nueva versión desde la pantalla SEO,
con motivo, actor y protección frente a edición concurrente. No se actualiza ni
reactiva una versión histórica y un cambio no reinterpreta automáticamente el
histórico: solo reevalúa los snapshots actuales. El ID del actor queda como
referencia histórica sin FK para respetar la eliminación física de usuarios.

Los snapshots son proyecciones rolling y pueden revisarse mediante upsert. Por
ello cada evaluación captura los inputs factuales usados y su SHA-256 canónico.
La UI solo considera vigente una evaluación cuyo fingerprint coincide con la
proyección actual; mientras no coincida muestra un estado pendiente neutral. El
histórico presenta los valores capturados por la evaluación, evitando mezclar
hechos revisados con una clasificación anterior. D-364 y timestamps se excluyen
del hash porque no alteran la regla v1.
# 2026-08-28 - Responsables temporales y cierres por ámbito

- Las metas de entregas se editan desde julio exclusivamente en las asignaciones de Area Manager; Delegaciones deriva su target al leer configuración, sin compartir el universo real.
- El jefe de tienda se persiste como historial efectivo local basado exclusivamente en `Delegacion__c.DEL_BUS_Jefe_Tienda__c` y su historial Salesforce. Una observación actual sin evidencia histórica se marca como no verificable.
- Los seis dominios económicos reutilizan `CommercialCommissionClosure` y snapshots por `closure_scope`; no se introduce un segundo sistema de aprobación.
- El Auditor consume una proyección final-only dedicada. Ocultar columnas en Blade no se considera control de acceso suficiente.
- La evidencia histórica de responsables se modela como intervalos de cobertura. Un periodo solo es verificable si la unión de intervalos confiables cubre el mes completo sin huecos.
- Las confirmaciones históricas manuales requieren fuente y referencia trazables mediante un comando CLI específico; nunca se infieren desde el responsable actual.
- Los tres scopes de cierre nuevos tienen fecha efectiva 2026-07 y no se habilitan retroactivamente.

## 2026-08-28 - Candidato preparado y evidencia temporal separada

- La preparación crea una versión candidata inmutable del snapshot. La aprobación no recalcula fuentes: convierte en definitiva exactamente la versión preparada. Tras reapertura, una nueva preparación crea una versión superior y conserva la anterior para auditoría.
- El responsable al cierre y la cobertura de rotaciones son evidencias distintas sobre la misma tabla temporal. `month_end` cubre solo el instante final y nunca verifica el histórico mensual; `full_month` exige confirmación documental de todo el periodo. Esta separación evita ocultar un jefe conocido y evita afirmar ausencia de rotaciones sin evidencia.
- Readiness es server-side y se basa en metadata de ejecuciones o estado técnico de la fuente real. El recuento cero no prueba fallo. Las reseñas de Delegaciones se validan contra el endpoint interno/caché, no contra `Resena__c`.
- El Auditor usa navegación por scope: seis estados baratos y un único cálculo final-only por petición. Los fallos se aíslan por scope y nunca se proyectan como importes cero.

## 2026-08-31 - HTTPS público detrás de proxy explícitamente confiable

- Una extensión mínima del middleware oficial `TrustProxies` carga desde configuración cacheable la lista `TRUSTED_PROXIES`. Laravel interpreta `X-Forwarded-*` únicamente cuando `REMOTE_ADDR` pertenece a esa lista explícita. Producción debe configurar las IP/CIDR reales de la red del reverse proxy; no se admite `*` en una aplicación expuesta a Internet.
- Se confían las cabeceras estándar de Symfony para origen, host, puerto, protocolo y prefijo. No se implementa parser propio, no se hardcodea el host público y no se aplica `URL::forceScheme`, por lo que local puede seguir funcionando por HTTP.
- El proxy debe enviar `X-Forwarded-Proto: https` y producción debe mantener `APP_URL=https://informes.app.hrmotor.com`. `APP_URL` no sustituye la frontera de confianza del proxy para URLs derivadas de la request.

## 2026-09-03 - Backfill de atribución limitado por universo local

- Los backfills históricos de atribución de Lead parten de IDs ya existentes en
  las tablas locales; nunca descubren ni insertan Leads a partir de un rango
  Salesforce. El rango funcional se evalúa sobre `created_date` local.
- La persistencia usa UPDATE masivo de filas bloqueadas y existentes. Cada lote
  confirma conjuntamente el before/after técnico y las actualizaciones, de modo
  que un fallo revierte ambos y permite reanudar por Salesforce ID.
- El histórico específico contiene solo campos de atribución aprobados. Cuando
  cambia `raw_payload`, guarda únicamente las claves consultadas y no el payload
  completo. Dry-run no crea ejecuciones ni histórico y no invalida cachés.
- La identidad de conciliación Salesforce se define por los primeros 15
  caracteres case-sensitive; no se normaliza físicamente la clave local. El
  cursor conserva el orden literal para que la reanudación no omita ninguna de
  las representaciones coexistentes.
- Las respuestas remotas se obtienen antes de abrir la transacción. En apply,
  candidato, merge, diff e histórico se calculan exclusivamente después de
  releer las filas bajo `lockForUpdate()`. Un mutex atómico de caché con TTL de
  seis horas evita dos apply simultáneos, mientras el lock de filas mantiene la
  coherencia con sincronizadores que no participan en ese mutex.

## 2026-09-03 - Reproceso de portales de Opportunity acotado y auditable

- El reproceso conserva el comando existente y limita su universo a Opportunities
  locales en un rango de `created_date`; la PK local numérica es el cursor
  estable. No descubre, inserta ni elimina Opportunities.
- Dry-run y apply son modos mutuamente excluyentes. Apply exige motivo, usa un
  mutex de caché de seis horas y confirma por chunk el UPDATE junto al histórico
  before/after. La caché se versiona una sola vez si existe algún commit efectivo.
- El matching Lead remoto se completa antes de abrir la transacción. Después se
  releen filas bajo `lockForUpdate()` y se valida una huella de los inputs; si
  cambian, se libera el lock, se repite la consulta Lead y se limita a tres
  intentos. No se mantiene HTTP bajo locks DB.
- La auditoría específica conserva solo los seis campos de atribución y filtra
  el debug mediante whitelist. Se omiten PII y `raw_payload` completo, y no se
  añade FK para que la evidencia técnica sobreviva a la eventual retirada de la
  réplica local.

## 2026-09-04 - Reparación separada de metadatos temporales de Opportunity

- Las filas locales sin `created_date` no se recuperan mediante el sincronizador
  completo: una herramienta dedicada consulta únicamente `Id`, `CreatedDate` y
  `LastModifiedDate` por IDs locales `006` validados y solo puede escribir las
  dos columnas temporales correspondientes.
- La reparación usa cursor por PK local, lotes de 100, mutex apply y bloqueo de
  filas antes del UPDATE bulk. `created_date IS NULL` permanece como guarda en
  la escritura para no sobrescribir una reparación concurrente.
- Dry-run no persiste. Apply exige motivo y crea una auditoría mínima por
  ejecución, separada del historial de atribución porque no cambia portal,
  fuente ni reglas funcionales. No se copian payloads ni PII a esa auditoría.

## 2026-09-04 - Identidad de contacto determinista para Opportunity → Lead

- El conjunto de candidatos se define por email normalizado y por la clave
  telefónica canónica que ya usa Reservas/Ventas, no por la representación bruta
  aportada accidentalmente por otros elementos del batch.
- La clave telefónica se materializa e indexa en `salesforce_leads`. Esa tabla
  es únicamente un índice de descubrimiento de IDs activos: los registros
  candidatos se reconsultan por `Lead.Id` en Salesforce vivo y la comprobación
  final vuelve a exigir igualdad con el mismo normalizador compartido.
- Para un Lead reciente aún ausente localmente se mantiene un fallback Salesforce
  agrupado con las siete variantes exactas ya existentes. No usa `LIKE`, no
  escanea `leads_raw` y no sustituye al índice como camino principal.
- El fallback `leads_raw` se decide por email no resuelto. No existe fallback
  telefónico en esa tabla. El orden total de candidatos es
  `CreatedDate DESC, Lead.Id ASC`. Este desempate no cambia la prioridad temporal
  y elimina dependencia del orden de respuesta.

## 2026-09-07 - Lifecycle de Opportunity preservado y exclusión activa central

- Las Opportunities retiradas no se eliminan físicamente: se conservan con
  `is_deleted`, fecha Salesforce cuando está demostrada y una fuente de
  detección. `query_all_deleted` y `presence_reconciliation_missing` son estados
  distintos; una ausencia por ID no inventa causa ni timestamp.
- `SalesforceOpportunity` incorpora un scope global activo para que nuevos
  consumidores Eloquent no reintroduzcan borrados confirmados por omisión. El
  scope no excluye `presence_reconciliation_missing`: una ausencia no demuestra
  lifecycle. Solo `SalesforceOpportunitySyncService`, mediante su SELECT y
  mapper completos, puede limpiar el borrado y reactivar la misma fila; el sync
  parcial de Stock preserva esa metadata.
- La reconciliación histórica es un comando separado, read-only en Salesforce,
  con lotes de 100, cursor por PK, mutex apply y auditoría por ejecución. El sync
  diario solo consulta borrados modificados en su ventana; no infiere ausencias
  desde el universo funcional parcial de una consulta por fechas.
- El delta de borrados usa el API Name canónico `SystemModstamp`: Salesforce lo
  mantiene para cambios de usuario y sistema y lo indexa para replicación. El
  valor se conserva como
  timestamp técnico del evento detectado únicamente en `salesforce_deleted_at`;
  nunca sobrescribe `salesforce_last_modified_at`, cuya semántica continúa siendo
  `Opportunity.LastModifiedDate`. La prueba sintética prevista en sandbox no
  pudo ejecutarse; la reconciliación productiva sí confirmó que `queryAll`
  devuelve borrados reales con `SystemModstamp`, que el timestamp se persiste y
  que la repetición converge a cero cambios. No se presenta como una fecha de
  negocio ni como el instante contractual exacto de borrado.
- Campañas no filtra la fila de atribución tras el `LEFT JOIN`: mantiene Lead,
  campaña y procedencia, y hace cero únicamente las métricas dependientes de una
  Opportunity confirmada como eliminada. Stock invalida snapshots conservados
  solo por borrado confirmado; una ausencia local se contabiliza como
  `unchecked` y no altera la validez previa. Tras un apply que confirma borrados,
  el comando de presencia orquesta inmediatamente el reconciliador local de
  validez, sin acoplar Stock al servicio lifecycle ni ejecutar sincronizadores.
  `stock:reconcile-sale-validity` expone la misma operación local para recuperar
  de forma segura un fallo posterior a la persistencia de lifecycle.
- No se crea índice sobre el booleano `salesforce_opportunities.is_deleted`: con
  aproximadamente 40.557 filas y baja selectividad no existe un `EXPLAIN` que
  justifique el coste adicional de escritura/DDL. No se añade un índice
  alternativo sin evidencia.

## 2026-10-15 — Operación, distribución ejecutiva y preparación mensual

1. El correo diario SEO será sustituido por el Resumen Ejecutivo global en EXE-4. Queda supersedido el contrato histórico “el correo SEO no se sustituye”. La sustitución debe evitar dos envíos diarios equivalentes a las 08:00; OPS-1 mantiene el envío actual sin implementar el nuevo.
2. Las medidas recomendadas del futuro correo serán deterministas y auditables; no implican inferencia causal.
3. El día 15 se prepararán snapshots candidatos del mes anterior, por scope y con readiness vigente. La aprobación definitiva continúa siendo humana. Esa automatización sigue pendiente.
4. Solo admin activo puede solicitar ejecución operacional desde el front; Dirección y todos los demás roles quedan excluidos.
5. Las tareas web usan allowlist cerrada, argumentos fijos de servidor, Queue database dedicada, reserva compartida y auditoría. Se preservan los horarios anteriores. Stock, pruning, correo y monitor interno quedan solo scheduler.
6. Ausencia de heartbeat significa nunca ejecutado/desconocido/retrasado, nunca éxito. Un exit 0 con omisión conocida tampoco acredita éxito. La salud del comando no sustituye readiness de datasets.
7. Reserva persistente en BD sin caducidad automática para running/unknown: liberar por TTL podría solapar un proceso vivo. El operador verifica su terminación antes de operations:release con --confirm-stopped. El scheduler conserva withoutOverlapping; los locks internos mantienen claves distintas y no se readquieren externamente.
8. Cola separada de default, timeout 14400 s y retry_after 14700 s, un intento y revalidación de autorización. No se reejecutan jobs antiguos para recuperar procesos: se solicita un nuevo run.
9. Actor como ID numérico sin FK destructiva: borrar una cuenta no borra su atribución histórica; scheduler tiene actor null. No se guardan excepciones ni stdout en el ledger operacional.

## 2026-10-15 — Correcciones operacionales tras revisión 41c1e7a

- Los códigos 0/1/2/3/4/5 distinguen éxito acreditado, fallo técnico, entrada
inválida, omisión iniciada, bloqueo/estado incierto e incidencias de salud.
Solo el monitor puede terminar unhealthy; su evaluación terminada es heartbeat,
no éxito global. Se conserva mediante last_completed_id y no last_success_id.
- La primera observación se persiste y no se reinicia con cron/workers. Las
claves nuevas esperan la primera ocurrencia futura más margen, sin fabricar
runs. Estados existentes conservan su created_at como inicio de observación.
- Las liberaciones se auditan aparte y en la misma transacción. Motivos cerrados,
referencias OPS numéricas, UID efectivo verificable o actor explícitamente no
verificado. Sin identidad humana inventada ni confianza en variables del shell.
Exigen confirmación externa; no basta timeout. No hay superficie HTTP nueva.

## 2026-10-19 — Límite entre monitor y scheduler

Se conserva OperationalTaskExitCode y la salida directa 5. Solo la invocación
programada de operations-health usa operations:run --scheduler: una evaluación
unhealthy/5 auditada, completa y con reserva liberada devuelve 0 al proceso padre.
El estado de negocio continúa unhealthy y no acredita éxito de integraciones.
No se normalizan omisiones, bloqueos o fallos técnicos. Se rechaza esa opción
para tareas ordinarias. Se descarta modificar el checker o filtrar logs: romperían
la supervisión externa o esconderían el fallo en lugar de adaptar el contrato.
Los errores de persistencia/reconciliación final se propagan fuera del servicio.

## 2026-10-19 — Aprobador único explícito por scope de comisiones

- Persistencia separada de report_access_settings y permissions: commercial_commission_approvers con unicidad por closure_scope y FK nullable a report_users.
- Se crean las seis filas sin configured_at para preservar legacy y disponer de una fila estable sobre la que serializar edición y aprobación mediante lockForUpdate.
- configured_at distingue nunca asignado de usuario eliminado: la desaparición o inactividad del aprobador bloquea sin fallback. Una asignación explícita se sustituye, no se borra desde la aplicación.
- Auditoría append-only por la aplicación siguiendo el patrón de eventos con actor, contexto y fecha. El contexto conserva IDs anterior, nuevo y actor, sin nombres/emails; las FKs nullable permiten eliminar usuarios sin perder esas identidades históricas.
- La autorización por scope se centraliza en ReportUserAccess y es independiente de gestión económica. Solo el POST de aprobación y su UI utilizan el nuevo permiso; preparación, reapertura y ajustes conservan su política.
- El resumen compartido de aprobación usa snapshots y filtra los scopes antes de consultarlos. No se amplían detalles ni pestañas por recibir una asignación.

### Hardening del contrato de aprobación (2026-10-19)

- Denegación por defecto para filas de scope ausentes o incoherentes: legacy exige explícitamente una fila inicial con usuario/configured_at nulos. El permiso exige asimismo autenticación activa y acceso vigente al informe.
- Se conserva la misma frontera transaccional HTTP: configuración -> usuarios ordenados por ID -> cierre económico. Edición agrupa las lecturas bloqueadas de usuarios y revalida al administrador dentro de la transacción. Tres intentos completos ante deadlocks; sin efectos externos dentro del bloque reintentable. El servicio conserva su bloqueo del cierre y sus validaciones sin cambios.
- El administrador utiliza el resumen de snapshots para aprobar y la tabla administrativa para preparar/reabrir. Se evita duplicar formularios económicos. No cambian los permisos de reapertura.

## 2026-10-23 — Estado operativo independiente, una tabla y auditoría reutilizada

El nuevo encargo Fase B autoriza implementar el estado actual, separándolo del histórico económico. Se adopta `campaign_current_statuses` con identidad única textual plataforma/cuenta/ID. Se descarta la segunda tabla de intentos de la propuesta inicial: `report_sync_runs` ya registra dataset/source, estado, timestamps y errores sanitizados por cuenta. El último intento de la cuenta condiciona la frescura de cada campaña; una ausencia no acredita eliminación.

La lectura se une fuera de la caché de economía y solo amplía JSON, manteniendo CSV y filtros históricos. Así una actualización operativa no reconstruye métricas ni snapshots y una caché antigua no prolonga la vigencia. No se utiliza el estado histórico como fallback. La programación centralizada permanece deshabilitada por defecto y exige reserva persistente más lock, conservando permisos operacionales existentes. El coste asumido es una consulta local por lote en endpoints de filas y una tabla operativa adicional; no hay llamadas remotas durante peticiones humanas. Véase [contrato y límites](CAMPAIGN_PHASE_B_VALIDATION.md).


### Integración limpia y evidencia temporal MariaDB

La base de revisión pasa a main 89282a32b79060fca671adee4bc49741c954308f tras PR #85. Se trasladan exclusivamente los tres commits B con cherry-pick -x, conservando la rama original; la dependencia A ya está fusionada. Los campos last_observed_at/last_verified_at y created_at/updated_at de la migración nueva usan DATETIME civil UTC (estos últimos mediante datetimes() de Laravel), escrito por el servicio explícitamente en UTC, frente a TIMESTAMP sujeto a conversión por zona de sesión MariaDB. Esta decisión preserva el instante usado para frescura sin modificar la configuración global ni tablas históricas. Una prueba opt-in verifica el mismo valor con sesiones +00:00/+02:00 y los límites de 24 h/fecha futura, además de created_at sin desplazamiento.

## 2026-10-28 — versiones inmutables y pertenencias F2/F5 (PR #92)

Decisión implementada en revisión: compartir versiones de filas y copiar solo
el índice de pertenencia por candidata. Copiar payloads completos cada hora
multiplica I/O, almacenamiento y binlog; mantener solo deltas enlazados exigiría
resolver cadenas y unicidad efectiva en cada consulta. Las pertenencias permiten
unicidad física por generación/origen y lecturas por join indexado, a costa de
copiar O(N) claves por ejecución y conservar índices adicionales. No se considera
validada su viabilidad horaria: el benchmark sintético detecta contención y
latencia concurrente elevada; producción está bloqueada hasta medir y resolverla.

Se separan «F2 completed», «F5 completed», certificación y publicación. Solo el
puntero transaccional cambia el watermark; una comparación de base impide
publicaciones incompatibles incluso si caduca un lock de caché. Candidatas con
conflictos no se publican. Se preservan versiones, F5 y evidencia sin retención
automática; el rollback del esquema con generaciones existentes se rechaza.
La primera generación requiere reconstrucción aislada y revisión del manifiesto;
no se usa como base la tabla actual ni un backup posterior a la incidencia.
[Alternativas, costes y operación](../salesforce-interest-generations.md).

## 2026-11-06 — F5 mensual selectiva por bloques de Interest

Las nuevas ejecuciones F5 mensuales usan `selective_whatid_v1`: bloques de 250
identificadores del journal F2 y consultas `Task`/`Event` por `WhatId IN (...)`.
El checkpoint persiste tanto el bloque de Interest confirmado como el cursor de
actividad dentro de ese bloque; ambos se actualizan en la misma transacción que
las filas. Así se evita la exploración histórica global sin filtrar por fecha de
actividad. Los runs existentes conservan `legacy_global_v1` y no cambian de
semántica al reanudarse. La compatibilidad SOQL se valida sintéticamente; una
ejecución supervisada y autorizada debe confirmar la selectividad real antes de
atribuir métricas de rendimiento a producción.

La migración de estrategia y checkpoint es estrictamente aditiva y su `down()`
no elimina columnas: hacerlo podría destruir el cursor de un run selectivo
preparado o fallido y convertirlo silenciosamente en un journal no reanudable.

## 2026-11-10 — revisiones mensuales inmutables con cutoff observado

Los inventarios mensuales aislados se versionan por período funcional y cutoff
UTC, conservando cada revisión finalizada en vez de sobrescribirla. El cutoff
aceptado limita `CreatedDate` y avanza estrictamente en una nueva revisión, pero
no se usa como límite `SystemModstamp`: la lectura conserva contenido actual y
no puede declararse `as-of`. Se prefiere esta evidencia explícitamente limitada
frente a simular una fotografía histórica que Salesforce no ha proporcionado.

La decisión no modifica `InterestGenerationReader`, publicación global ni los
journals fijos del lector administrativo de octubre. El rollback de la
migración no borra evidencia mensual existente.

## 2026-11-06 — lector provisional de octubre separado del lector publicado

La pantalla administrativa de octubre de 2026 se ancla a tres journals
mensuales concretos (F2, F2M y F5) y nunca delega, decora ni hace fallback a
`InterestGenerationReader`. Antes de emitir agregados exige identidad de F2
compartida, estado final, límites de período y manifiestos coincidentes; una
sola discrepancia produce indisponibilidad controlada. Esta separación evita
convertir evidencia de estado actual en una generación o una fuente oficial por
un cambio de configuración o por ausencia de publicación.

La pantalla sólo muestra cobertura y agregados de contenido activo coincidente,
queda limitada a administración y sin caché compartida. No habilita KPI,
comparativas, CSV, auditorías ni consumidores de otros informes. Los IDs de
journals son internamente fijos y no se aceptan por parámetro ni configuración,
para impedir que un despliegue redirija la fuente. El único control configurable
es el flag de exposición, que se mantiene apagado hasta una habilitación
administrativa autorizada.

## 2026-11-09 — evidencia validada explícita antes de HTTP provisional

La pantalla provisional no recalcula manifiestos durante una petición HTTP. Un
comando local con `--confirm` valida los tres journals fijos y persiste el
agregado, huellas y revisión exacta; HTTP acepta sólo ese snapshot si su
revisión coincide antes y después de leerlo. Se prohíben triggers `FOR EACH
ROW`: toda ruta Laravel autorizada que muta F2, F2M o F5 invalida por lote la
evidencia e incrementa la revisión dentro de la misma transacción. Se prefiere
indisponibilidad controlada a servir evidencia pendiente o antigua.

La tabla de evidencia se conserva en rollback para no reabrir silenciosamente
la lectura de snapshots obsoletos. SQL directo no participa en esta frontera y
requiere revocación operativa explícita antes de una nueva validación. Las
métricas de duración son observabilidad local de validación, no un SLO,
benchmark ni certificación histórica. El diseño sigue separado de
`InterestGenerationReader` y no cambia publicación ni consumidores oficiales.

La PR incorpora un job focal de GitHub Actions para MariaDB 11. Su propósito es
ejecutar `October2026ProvisionalInterestReaderTest`, incluida la reaplicación de
la migración, ausencia de triggers por fila y volumen sintético representativo;
no sustituye las garantías del contrato ni acredita rendimiento hasta que la CI
termine. Las métricas que guarda el comando son medidas de ejecución local.

## 2026-11-09 — clasificación provisional sólo desde la procedencia F2M

La Fase A reutiliza `LeadDelegationNormalizer` durante la validación explícita
para clasificar exclusivamente `origin_delegation` del universo F2M activo y
coincidente. No se permite completar procedencia desde owner, comercial, cuenta
o Lead porque alteraría el origen y el universo del lector aislado. La evidencia
persiste agregados y, para valores no reconocidos, únicamente frecuencia y
huella SHA-256 estable; no persiste el valor bruto. La huella sirve para
agrupar revisión de calidad, no para afirmar anonimización ni certificación.
HTTP conserva la frontera de sólo lectura de evidencia/revisión y la decisión
no publica ni redirige consumidores oficiales.

La observación SOQL actual comunicada (34.212 Interests; 21.238 vacíos, 12.974
informados y 1.394 literales `General`) se mantiene separada del universo F2M
válido de octubre (33.811): no se usa como snapshot histórico ni como fuente
del lector. `General` no recibe alias; cuando aparece en F2M se registra sólo
en `raw_literal_general`, incluido entre los valores informados no reconocidos.

## 2026-11-09 — Fase B no sustituye KPI comercial ni de actividad

La validación provisional puede agregar campos ya presentes en F2M activo y
coincidente: estado, tipo normalizado, fuente, medio y canal. No completa esos
datos desde otras entidades y HTTP sólo sirve el snapshot resultante. Se
mantienen fuera comercial y delegación comercial por falta de instantánea
histórica de `SalesforceUser`; actividad queda fuera por falta de estado de
relación F5 y certificación histórica. Esta frontera evita convertir un
inventario aislado en fuente de KPI o en sustituto de la generación publicada.

## 2026-11-10 — owner observado de octubre: seudónimo estable y etiqueta cifrada

La proyección administrativa aislada de octubre separa identidad de
presentación: agrupa owner por una clave HMAC estable y conserva la etiqueta
cifrada en una tabla de propietarios ligada a la revisión/proyección. De este
modo no fusiona homónimos ni expone el identificador Salesforce en las filas
proyectadas o filtros, mientras que la etiqueta sólo se descifra en la respuesta
administrativa autorizada. Esta frontera de persistencia y privacidad es
deliberada y no debe sustituirse por ID o nombre en claro para simplificar
consultas.

La delegación/zona se añade únicamente como observación de un intervalo de
`commercial_delegation_snapshots` que cubra el corte de octubre. No representa
jerarquía ni atribución histórica certificada. Una mutación autorizada revoca
transaccionalmente la evidencia sólo si altera ese intervalo; no publica la
fuente ni habilita los consumidores oficiales.

## 2026-11-09 — período visible conserva una ruta provisional aislada

El valor de período `october_2026` en la ruta principal de Interests no entra
en el dashboard oficial: selecciona el lector administrativo validado, sujeto a
flag y administrador, y falla cerrado sin snapshot vigente. Los filtros de
distribución y texto se limitan a presentar filas ya incluidas en ese snapshot;
no producen nuevas consultas de journals, filtros de negocio, cruces ni KPI.
Así se permite descubrir la lectura acotada sin convertir F2/F2M/F5 en fuente
de los lectores publicados o de los demás informes.

## 2026-11-10 — proyección mensual provisional por recuperación y revisión

La identidad comercial observada de octubre y de los meses mensuales habilitados
comparte ahora un único constructor por lotes. El contrato HMAC/cifrado y la
clasificación técnica permanecen iguales; cada mes aporta su fin funcional UTC
para seleccionar un intervalo observado único. Una lista explícita de períodos
y flags controla la exposición HTTP: la capacidad del lector para consultar
otros meses no autoriza abrirlos automáticamente. Es una decisión de frontera
de acceso y privacidad, no una certificación de propietario histórico.

La exposición mensual administrativa se ancla a una única recuperación y a su
revisión de integridad, no a un fallback de mes ni a una generación publicada.
Antes de persistir el snapshot exige F2, F2M y F5 `completed` y verificadas,
además de sus manifiestos diferenciados; si la recuperación más reciente no
está validada, HTTP queda indisponible en vez de retroceder a otra anterior. La
proyección versionada evita escanear journals en HTTP y falla cerrada ante una
revisión concurrente. Esta frontera es deliberada: SQL directo debe revocarla y
revalidarla explícitamente, y no puede convertirse por configuración en fuente
oficial.

## 2026-11-12 — proyección versionada para dashboard provisional de octubre

El dashboard administrativo no consulta journals durante HTTP: la validación
CLI construye una proyección categórica sin IDs ni payloads y la publica sólo al
vincular su UUID a la revisión de integridad bajo guardia. Los endpoints vuelven
a verificar UUID/revisión antes de responder y fallan cerrados ante revocación.
La proyección permite filtros combinados sólo sobre F2M activo/coincidente, no
convierte los nulos de evidencia comercial/actividad en ceros ni se publica como
generación. La generación oficial mantiene precedencia automática; la activación
provisional requiere flag, administrador, migración y validación explícita.

## 2026-11-12 — reconciliación acotada de F2 mensual no completada

La F2 mensual no considera el cutoff un snapshot histórico: fija pertenencia
por `CreatedDate`, pero cada lectura recibe valores actuales. Para diferencias
de contenido sin diferencias de pertenencia, una revisión todavía abierta
puede actualizar como máximo 100 filas tras relectura selectiva fenced,
conservando hash y `SystemModstamp` iniciales, y debe superar otra verificación
completa antes de marcarse verificada. La presencia y la igualdad de hash
quedan separadas; un cambio persistente permanece no verificado. No se corrigen
revisiones completadas ni se incorpora su evidencia a fuentes oficiales.

La elección evita promover automáticamente valores de una única relectura y
acota consumo de API: tres intentos selectivos reanudables y tres revisiones
automáticas consecutivas no verificadas como límite operativo. F2M conserva
su contraste remoto independiente. Ningún resultado acredita un estado
histórico `as-of` ni resuelve hard deletes. La migración es aditiva para los
journals existentes y el rollback de esquema no elimina evidencia.

## 2026-11-12 — actividad observada como fuente dependiente y versionada

La actividad Task/Event operativa se vincula a una versión completa de
Intereses mediante `source_run_id`, `WhatId` comprobado y clave HMAC local.
Se eligió un run separado con checkpoints de bloque/Id/tipo y puntero de
activación en lugar de incorporar F5 en el sincronizador de Intereses:
una falla remota de actividades no puede retirar el inventario ya visible.
Una segunda lectura exige cobertura y relaciones completas; los cambios
legítimos de contenido quedan como observación más reciente y contador de
incidencias, sin `verified=true` histórico. La vista solo suma actividades
no borradas de un run completo que corresponda a la misma versión de
Intereses. No se interpreta el campo Canal como llamada real ni una actividad
sin actor acreditado como «gestionado». Comparativas, comerciales ejecutores
y otros informes esperan sus propios contratos de evidencia. El presupuesto
remoto y el lease son persistentes; no hay scheduler implícito.

La calidad de procedencia se agrega fuera de HTTP por run/clave, sin guardar
valores originales desconocidos. `General` permanece no reconocido. La
versión anterior a esta extensión carece de claves de enlace: se exige una
nueva versión operativa antes de actividad y no se reescribe un run histórico.
`APP_KEY` fija la identidad HMAC y su rotación requiere migración diseñada.

## 2026-11-12 — precedencia monótona de versiones operativas mensuales

El puntero operativo mensual solo puede avanzar por la tupla
`(effective_cutoff_at UTC, run_id)`: cutoff posterior primero y, para un
empate, ID mayor. El ID desempata determinísticamente sin sugerir que dos
lecturas con igual cutoff retratan el mismo instante. Preparar rechaza cutoffs
anteriores; reclamar conserva como `failed/superseded` una ejecución ya
superada y evita SOQL; activar vuelve a comparar bajo bloqueo del mes dentro
de la transacción que cambia el puntero. El orden protege la continuidad de
la última versión visible sin modificar contenido, incidentes o checkpoints
históricos. No cambia certificación F2 ni generación oficial.

Las huellas HMAC diagnósticas actuales pueden coincidir entre registros con
los mismos valores de categoría. Aislarlas por ID reduciría correlación, pero
obliga a versionar formato y lectura de runs iniciados; no se cambia aquí la
huella funcional ni la detección de cambios dentro de un mismo registro.

## 2026-11-13 — derivación administrativa por pareja de runs y UTM v2 cifrados

La clasificación operativa de gestión usa la regla oficial
`SalesforceInterestDashboardDatasetService::decorateLead()` sobre la pareja
activa Interest/Task/Event, preparada fuera de HTTP. Se eligió una cabecera
completa y filas HMAC de booleanos/nulos en vez de recalcular los joins en
cada petición o alterar runs completados. El lease y checkpoint por lote
protegen la construcción; la cabecera se completa bajo bloqueo del mes tras
recuento, versión y huella de usuarios locales. En cobertura parcial, una
actividad reciente confirmada permite afirmar gestión, pero su ausencia no
permite afirmar que un potencial esté sin trabajar: el valor queda nulo para
los `WhatId` aislados por `new_during_verify`. Otras cuarentenas dejan
incertidumbre global en los potenciales sin actividad reciente. La
elegibilidad comercial es observación de `salesforce_users` al preparar, no
prueba histórica de perfil/owner en Salesforce.

La sincronización futura conserva `original_source` y seis UTM cifrados en
filas operativas y marca el run con `utm_contract_version=2`; los runs v1
permanecen inmutables y no prueban UTM vacíos. Un lector compartido fija y
revalida punteros por lote; Campañas y Reservas/Ventas no lo adoptan hasta
resolver en PR separadas sus identidades, cutoffs, readiness y cierres. Se
prefiere este contrato local acotado a cambiar `InterestGenerationReader` o
desplazar fuentes económicas oficiales. Octubre exige activación operativa
real y conserva el fallback administrativo previo; ninguna migración activa
la vista o el scheduler.

## 2026-11-16 — mutex de dominio y raíz única para delegaciones de Stock

Se adopta un único mutex distribuido de dominio en lugar de locks distintos por
comando. Vehículos, snapshots de venta con resolución de tienda, consolidación,
importación y edición manual adquieren `stock:delegation-writes` antes de la
transacción protegida. El comando diario mantiene primero
`stock-analysis-daily-sync`; no existe adquisición inversa. Producción admite
solo stores compartidos (`database`, Redis, Memcached o DynamoDB), con espera
acotada, TTL predeterminado de cuatro horas y mínimo productivo de tres. La
contención rechaza la operación para reintento; el token de propietario evita
liberar un lock ajeno y la expiración recupera una terminación fatal. Esta
elección serializa solo el dominio Stock y evita transacciones largas mientras
se lee o parsea la fuente.

La relación `merged_into_id` queda fuera de asignación masiva y solo se escribe
en la consolidación. Bajo el mutex y `lockForUpdate()`, el destino debe ser raíz
operativa y el grafo existente no puede contener destino ausente o ciclo. La FK
impide la referencia inexistente. Triggers `BEFORE INSERT/UPDATE` impiden el
autoenlace en MySQL/MariaDB/SQLite; PostgreSQL conserva `CHECK`. Se usan triggers
en MariaDB porque el motor rechaza el `CHECK` que referencia la clave
`AUTO_INCREMENT`. No se atribuye al esquema una garantía imposible sobre ciclos
multirregistro. Esa garantía reside en aplicación y presupone que SQL
privilegiado está restringido. Se conservan filas históricas y referencias; no
se añade borrado ni split automático.

Se mantiene un scope operativo explícito en vez de un global scope: las lecturas
funcionales excluyen fusionadas, pero reparación y auditoría pueden inspeccionar
la historia. La consolidación histórica continúa separada del sync ordinario,
con dry-run predeterminado y reglas cerradas en `config/stock.php`; el coste de
un rollback mediante backup se acepta para evitar borrado físico o fusiones
silenciosas durante cada sincronización.
## 2026-11-19 — roster histórico separado de las operaciones de tienda

El plan provisional de jefes de tienda no infiere la composición mensual del
equipo a partir de propietarios de oportunidades. Se eligió una tabla de
evidencia independiente (`store_manager_commission_roster_members`) con
identidad Salesforce, cobertura temporal, procedencia, referencia y estado de
verificación. La carga se realiza mediante
`commissions:import-store-manager-roster`, que por defecto valida sin escribir;
`--apply` exige y persiste `--imported-by`, valida de forma atómica, es
idempotente para la misma evidencia y protege periodos definitivos. Las
coberturas se contrastan por operación y los solapamientos contradictorios del
mismo usuario y mes se rechazan para evitar una atribución simultánea. La
fuente externa autorizada y la ejecución productiva siguen pendientes de
acreditación. Si no existe evidencia, el dashboard conserva el desglose
observado como provisional y deja el total pendiente.

Las entregas compartidas se reflejan en el volumen físico de la tienda una sola
vez y en el desglose de los dos participantes acreditados. No aportan
incentivos económicos individuales: financiación y garantías solo usan
operaciones individuales; una penalización puede seguir derivándose del
componente individual no alcanzado, pero no atribuye economía a la operación
compartida. Esta separación evita duplicar importes económicos y mantiene la
atribución revisable sin inventar adscripciones.

## 2026-11-23 — integridad residual de objetivos, identidades y vigencias

Las tiendas de entrega se resuelven únicamente contra objetivos autorizados
del periodo mediante clave canónica y nombre normalizado. Se eligió bloquear y
conservar la incidencia con el Opportunity ID y el valor original ante valores
vacíos, desconocidos o ambiguos; no se usa el propietario como fallback porque
eso convertiría una identidad física no verificada en importe económico.

La fecha `cv_signed_date` es DATE-only, por lo que se decidió exigir la
contención del día completo en el intervalo semiabierto del roster. Esta
decisión evita atribuir un día que empieza antes de una cobertura intradía y
mantiene la semántica `[coverage_from, coverage_to)` sin inventar una hora de
firma.

La identidad del roster se verifica contra una única fila local nombrada de
`salesforce_users`; un ID con formato válido no es evidencia suficiente. El
actor de importación se limita al identificador canónico `report-user:<id>` de
un usuario activo con rol autorizado, separado de `recorded_by`, porque el
campo de auditoría no debe aceptar texto libre ni perder el responsable de la
evidencia.

La aprobación de octubre compara el snapshot congelado y la tabla persistida
con el CSV de referencia versionado, su SHA-256 y los totales 907/499. Para
meses posteriores se conserva la misma validación de contenido congelado, pero
se usa el conjunto autorizado específico del mes y no una cardinalidad 34.
Así se evita que un snapshot internamente coherente pueda autorizar una tienda,
objetivo o procedencia que no pertenecen al periodo.

## 2026-11-23 — certificación económica fail-closed de octubre

La referencia aprobada de objetivos de octubre se considera una fuente
inmutable controlada por el repositorio y separada de la tabla de objetivos
mutable. La preparación y la aprobación deben acreditar su existencia, formato,
huella SHA-256, etiqueta, 34 tiendas, totales 907/499 y coincidencia exacta
con los objetivos congelados y persistidos. Si la referencia falta o es inválida
se bloquea el flujo; no se usa la tabla persistida como fallback. Los meses
posteriores mantienen su política explícita de objetivos autorizados sin heredar
automáticamente el contrato de octubre.

El snapshot de Delegaciones es una entrada no confiable para la certificación:
`reviews_count` y `reviews_average_rating` son obligatorios, incluso como
`0`/`null`, y el ajuste se recalcula con el calculador compartido. La precisión
de la media se conserva hasta comparar el umbral; cero reseñas con media nula y
media inferior a 4 producen `-150`, mientras una media de al menos 4 produce
`+150`. Un snapshot ausente, contradictorio o con ajuste declarado distinto se
rechaza sin llamadas remotas.

La identidad del responsable al cierre y la cobertura de rotaciones son
evidencias separadas. Una fila sin `history_verified` no puede acreditar el
cierre; una cobertura con huecos no puede declarar el mes completo. El dashboard
y el cierre dejan la liquidación pendiente si falla cualquiera de los ejes,
conservando las alertas históricas de rotación sin convertirlas en exenciones o
importes no acreditados. Esta decisión mantiene las reglas previas de julio a
septiembre y la regla de dos responsables desde octubre.

## 2026-11-30 — comparación CI fail-closed y auditoría de consolidación de Stock

El formato de Pint se compara contra una base dependiente del evento: la base y
la cabeza de la PR, el `before` de un push, o la base y cabeza obtenidas para un
`workflow_dispatch` con número de PR obligatorio. Se validan formato, objeto Git
y correspondencia de la cabeza comprobada; si falta una referencia, el job falla
en vez de sustituirla por la raíz del repositorio. Esto evita que una ejecución
manual o un push incompleto certifique un conjunto de archivos equivocado.

La integración de Stock añade un job aislado de MariaDB 10.6 y una prueba
opt-in que verifica DDL, triggers, reversibilidad y contención entre procesos
con el store de locks de base de datos. La base de prueba usa un nombre y
credenciales efímeras de CI y nunca debe apuntar a datos reales. El mutex
distribuido sigue siendo obligatorio para los escritores del dominio; su TTL de
14.400 segundos no se renueva automáticamente, por lo que una operación que
pueda superarlo requiere ajustar la configuración y medir el riesgo antes de
ejecutarse.

Los triggers de autoenlace no se crean en CI concediendo `SUPER` al usuario de
la aplicación: la preparación usa root solo dentro del contenedor efímero y
MySQL 8.4 activa `log_bin_trust_function_creators` únicamente en ese contenedor;
las pruebas posteriores usan el usuario `informes`. En producción, la cuenta
de despliegue, el formato de replicación y los privilegios deben ser aprobados
por DBA antes de migrar. Las fechas de `operational_alerts` usan `DATETIME`
explícito para no depender del default implícito de una segunda columna
`TIMESTAMP` no nullable en MariaDB 10.6 bajo SQL estricto.

La misma regla se aplica a los esquemas nuevos de histórico de responsables,
`campaign_operational_runs` y a la evidencia/reconciliación de entregas de
Comisiones: varias fechas no nullable se declaran como `DATETIME` explícito,
manteniendo el instante civil persistido sin depender de la regla histórica de
primer/segundo `TIMESTAMP` de MariaDB.

El dry-run y el apply de reparación de identidades comparten el mismo análisis
de candidatos, conflictos de capacidad/identidad, referencias y alertas
operativas. El dry-run es de solo lectura y declara `writes_performed=false`; el
apply conserva la fila histórica, reasigna referencias dentro de una
transacción y reconcilia las alertas abiertas. No se modifican fórmulas,
universos ni fechas pivote de los informes.

## Decisión — recuperación idempotente de la migración parcial de Stock (2026-11-30)

La migración histórica `2026_11_16_090000_add_merge_tracking_to_stock_delegations`
se mantiene como único punto de recuperación. Inspecciona la definición real
del esquema antes de DDL, crea solo columna/FK/índice/guards ausentes, acepta
equivalentes compatibles donde el motor no conserva nombres y rechaza
definiciones incompatibles sin hacer cambios destructivos. La reversión exige
componentes completos y compatibles y elimina en el orden guards → FK → índice
→ columna. Se elige esta estrategia porque reanuda una ejecución parcialmente
aplicada sin falsear la tabla `migrations`, conservar datos y referencias y
evitar que un rollback borre componentes de otra procedencia.

La validación se ejecuta en jobs aislados MySQL 8.0.46 y MariaDB 10.6. El
privilegio temporal para crear triggers queda confinado al contenedor efímero
de CI; la aplicación de producción requiere autorización explícita del DBA y
no puede resolver el error 1419 desactivando binlog ni elevando la cuenta de
aplicación.

## 2026-12-02 — aislamiento de setup y preflight por proceso

Se decidió no generar ni copiar `.env` en nuevos worktrees. El setup y el
launcher establecen variables sintéticas únicamente en el proceso hijo,
fuerzan `APP_ENV=testing`, SQLite aislado, caches independientes, correo/cola
de pruebas y flags de integraciones externas desactivados. Un probe de Laravel
comprueba la configuración efectiva sin imprimir secretos. La decisión evita
que una sesión futura herede valores de producción y mantiene compatible el
`phpunit.xml` existente sin duplicar su estrategia.

Composer se valida contra `composer.lock` y el autoload; frontend se instala
solo bajo demanda con `npm ci --ignore-scripts`. La versión comparable de CI
es Node 22, por lo que Node 26 local produce advertencia para PHP y bloqueo
solo cuando se solicita validar frontend. El estado de hashes y versiones se
guarda bajo `.codex/testing`, ignorado y no portable; no se modifican
lockfiles, CI, configuración global ni dependencias compartidas por junction.

La configuración de Local Environments se deja al mecanismo soportado de la
interfaz de Codex. No se edita manualmente el TOML autogenerado; se documenta
la asociación del setup Windows y el nombre `HRMotor - Informes Testing`.

## 2026-12-03 — launcher restringido y telemetría de preflight

La interfaz `run-testing-command.ps1` se limita deliberadamente a `php artisan`.
Aceptar ejecutables arbitrarios u opciones de PHP/PHPUnit permitiría sustituir
el bootstrap o el entorno después de haber aplicado las variables sintéticas.
Se rechazan esos argumentos y cualquier `--env` distinto de `testing`, se
conserva el código `2` para bloqueos y se emite el diagnóstico por stderr sin
volver a lanzar una excepción.

El preflight registra tiempos por fase sin cambiar sus comprobaciones. Esta
telemetría permite distinguir setup completo, setup incremental, validación
ligera y ejecución de tests; no se eliminan validaciones para alcanzar los
objetivos orientativos de tiempo.

## 2026-12-04 — frontera de seguridad y runner de Fase 04.2

Se adopta una frontera previa y fail-closed para todo el testing local. La
identidad se comprueba por raíz, `composer.json` y remoto `origin`; las rutas
se normalizan y se validan por segmentos, no por substrings. Las bases SQLite
persistentes solo pueden vivir bajo `storage/framework/testing`; `:memory:` es
la opción por defecto. La misma regla se aplica al probe PHP para evitar que
una comprobación posterior contradiga al launcher.

La frontera inspecciona el entorno heredado, archivos `.env*`, cachés Laravel,
Composer/PHP y reparse points de las rutas de dependencias, almacenamiento y
estado. Se eligió bloquear enlaces externos/no verificables y conservar los
internos verificables: seguir o reparar un enlace podría modificar otro
worktree o una instalación compartida. El contrato no pretende aislar la red;
solo garantiza que el proceso controlado no recibe credenciales ni destinos
externos conocidos.

El launcher se mantiene como interfaz no genérica: PHP y `artisan` se resuelven
por identidad exacta y solo `about`/`test` con opciones de testing explícitas
son admisibles. Pest/PHPUnit disponen de `run-testing-tests.ps1`, que establece
el entorno en el mismo proceso que lanza el runner, permite focalización y
paralelo controlado y preserva códigos de salida. Un filtro vacío o sin
coincidencias no es evidencia de ejecución.

El estado de setup separa PHP de frontend y exige autoload y metadatos Composer
completos. El hash de cada lockfile, la versión/plataforma de la herramienta y
la evidencia de instalación deben coincidir antes de reutilizar dependencias;
una modificación del lockfile frontend invalida su estado aunque no se solicite
instalar npm. Esta decisión conserva el rendimiento incremental sin aceptar
instalaciones antiguas o parciales.

## 2026-12-04 — endurecimiento final de cachés, evidencia y runners (Fase 04.3)

Las cachés PHP bajo `bootstrap/cache` se tratan como configuración ejecutable:
un archivo `testing-*.php`, incluido `testing-config.php`, no se considera
seguro solo por estar dentro del worktree. El preflight lo bloquea antes del
bootstrap; la regeneración, si procede, debe limitarse a archivos sintéticos y
regenerables del propio entorno.

La evidencia de setup se divide en dos contratos independientes. Composer solo
se reutiliza cuando coinciden su lockfile, versión, instalación completa y
metadatos; npm solo se reutiliza cuando coinciden `package-lock.json`, Node,
`node_modules/.package-lock.json` y el indicador de instalación completa. Así,
un cambio frontend no fuerza Composer, pero tampoco permite acreditar un
frontend stale o una instalación interrumpida.

`run-testing-tests.ps1` usa una allowlist positiva por runner. Solo se aceptan
opciones de focalización, filtros, diagnóstico, perfilado, salida compacta,
parada temprana y paralelo compatible; se rechazan opciones PHP, sustitución
de bootstrap/configuración, destinos de cobertura o logs externos y rutas
posicionales. Los archivos/directorios de tests atraviesan la comprobación de
la cadena completa de reparse points, con límite y detección de ciclos, antes
de ejecutar el proceso hijo.

## 2026-12-15 — continuación PR #190: Ernesto, equipos económicos vacíos y diagnóstico compacto

La excepción económica de Ernesto se registra una sola vez sobre su identidad
representativa (`005Qx00000L0XPhIAN`) y se resuelve también para la cuenta
equivalente (`005Qx00000IjVTaIAN`) mediante la equivalencia ID-based vigente
exclusivamente en noviembre de 2026. El destino autorizado es Rivas. Los
Opportunity IDs siguen siendo la unidad de deduplicación y la tienda física no
se reescribe.

Un equipo económico vacío solo se considera justificado cuando todas las
operaciones físicas de la tienda están cubiertas por una excepción económica
autorizada hacia otra delegación. En ese caso el subtotal económico es cero y
el cálculo puede mostrarse como provisional operativo, pero nunca como
certificable. Sin evidencia suficiente, el equipo permanece pendiente con una
incidencia explícita. Esta decisión conserva el cierre fail-closed.

Los filtros del diagnóstico compacto proyectan también la conciliación
económica, no solo las filas de tiendas. `--global-incidents` devuelve las
incidencias sin repetir el universo económico; el modo sin filtros conserva el
contrato completo. La proyección es local y de solo lectura.

## 2026-12-14 — integridad de excepciones económicas e identidad transversal de PR #189

Las excepciones de Comisiones se mantienen en
`CommercialCommissionFormulaConfigService` y se aplican solo después de
contrastar el roster operativo efectivo. La atribución económica autorizada
requiere propietario resuelto, destino presente, incorporación efectiva y una
sola adscripción económica; una configuración no puede convertir por sí sola
una operación en conciliada. El cierre valida el componente, la delegación,
la vigencia y la presencia obligatoria; los usuarios con exclusión económica
no pueden aparecer en componentes.

Se incorpora la baja confirmada de Marian.comunidad Andrei Turdean
(`005Qx00000HnPLGIA3`) desde octubre de 2026. La exclusión afecta a
Comerciales y equipos económicos de Store Manager, no al universo físico ni a
la evidencia. La cuenta equivalente de Marian
(`005Qx00000IRQQfIAP`) también queda excluida desde octubre por la
confirmación posterior de identidad; no se agrupan nombres.
Las cuentas de Omar Pitarch se registraron inicialmente como candidatos
pendientes sin periodo activo. La confirmación posterior las activa como
exclusiones desde noviembre; no se inventa una fecha ni se consolidan nombres.

La identidad física de Málaga se conserva en las claves independientes
`malaga-ortega`, `malaga-almacha` y `malaga-santa-barbara`, con sus tres IDs
Salesforce autorizados. El catálogo de Comisiones y el resolver físico acotan
estos alias al plan; el normalizador de Leads reconoce los nombres nuevos sin
remapear `Malga`, que sigue ambiguo. Esto mantiene una identidad común de
referencia sin confundir finalidad física, económica, propietario, lead o
agrupación regional. La normalización amplia de los demás informes queda para
una migración por fases y no se ejecuta una sincronización paralela.

Rivas no recibió un jefe por nombre confirmado solamente en el corte inicial:
la confirmación posterior acredita el ID de la delegación y a Ernesto como
responsable económico. Los controles de cobertura temporal siguen requiriendo
evidencia histórica/administrativa; los comandos de sincronización mensual y
de responsables no se ejecutan en esta PR ni sobrescriben históricos cerrados.

## 2026-12-16 — organización mensual de coeficientes

El catálogo actual de Area Manager se obtiene de `ReportUser` con rol efectivo
de Area Manager y cuenta activa. La clave nueva es `report-user-{id}` y no
depende del nombre visible. Las claves legacy y las claves históricas cuyo
usuario está inactivo o ya no existe se mantienen como solo lectura para que
la herencia y los informes antiguos sigan siendo auditables; no se fusionan por
similitud de nombre.

La asignación de zona pertenece al mes seleccionado y se guarda en la
configuración mensual. No modifica `ReportUser.area_zone`, roles, permisos ni
autorizaciones. Una zona con asignaciones mixtas se conserva hasta que el
operador selecciona explícitamente una nueva asignación y confirma el alcance.

Desde julio de 2026 el objetivo compartido de entregas/compras se proyecta en
los objetivos del Area Manager. Desde octubre, las filas materializadas de
Store Manager son la fuente editable común y el servicio actualiza ambas
proyecciones dentro de una transacción. La lectura distingue `missing`, cero,
`not_applicable`, coherente y divergente; no convierte una ausencia en cero ni
sobrescribe divergencias históricas fuera del mes editable. Beneficio y
garantía premium siguen siendo objetivos independientes del Area Manager.

La edición manual de responsables reutiliza el histórico existente y solo
acepta Salesforce IDs locales elegibles. La vuelta al modo automático crea un
marcador `automatic-recovery` en ese mismo histórico: conserva la decisión
manual y permite que la siguiente observación local de Salesforce vuelva a ser
la fuente operativa. Ningún marcador convierte una cobertura provisional en
historia verificada.

Los cierres que protegen esta configuración son únicamente `legacy`,
`commercials`, `delegations` y `area_manager`, en estado candidato pendiente o
definitivo. Financieros, Call Center y Contact Center mantienen su cierre
independiente y no bloquean la evidencia de responsables.

Las confirmaciones mensuales no verificadas o provisionales no cuentan como
rotaciones históricas demostradas. Las filas de evidencia originales no se
eliminan y las coberturas verificadas continúan determinando la certificación.

## 2026-12-16 — entregas propias compartidas computables desde noviembre

La decisión empresarial vigente para el plan de jefes de tienda cambia, desde
`2026-11`, el conjunto de entregas que alimenta el componente económico de un
miembro: toda entrega elegible cuyo `OwnerId` resuelva a esa identidad cuenta
una sola vez, sea individual o compartida. La participación secundaria sigue
siendo informativa y nunca crea una segunda entrega ni adscripción económica.

La implementación conserva `individual_deliveries` y `primary_deliveries` como
contadores no compartidos, y separa `own_non_shared_deliveries`,
`own_shared_deliveries`, `owner_total_deliveries` y
`computable_individual_deliveries`. Este último, deduplicado por
`Opportunity.Id`, es la única entrada del incentivo por entregas, del mínimo de
diez y de la penalización ordinaria desde noviembre. El incentivo teórico de
traslados reutiliza el mismo contador sin resolver automáticamente el reparto
interdelegación.

Octubre y periodos anteriores conservan la semántica anterior; snapshots
definitivos no se reinterpretan. No cambian los tramos del calculador,
financiación/garantías, entregas físicas, objetivos, el informe individual de
comerciales, permisos, cierres ni datos de Salesforce.

## 2026-12-17 — capa ejecutiva de Delegaciones separada del exportador técnico

La pestaña Delegaciones necesita una salida legible para Dirección y roles
operativos sin perder el contrato de auditoría existente. Se añade una ruta
específica, `export/delegaciones.xlsx`, que reutiliza el payload, el ámbito, la
autorización y el snapshot del dashboard, pero materializa solo las 13 columnas
ejecutivas confirmadas. El exportador histórico y sus campos técnicos no se
reescriben ni se exponen como sustituidos por una segunda fórmula.

La tabla Blade elimina únicamente `Compartidas` y `Estado`, renombra en
presentación `Entregas físicas` a `Entregas` y `Entregas individuales` a
`Ventas`, y mantiene el orden y los campos de origen. El equipo económico
presenta el desglose solicitado sin repetir desde noviembre el contador
computable histórico. Los avisos globales se compactan en un diálogo, pero las
incidencias siguen en el contrato interno y continúan gobernando readiness,
certificación y cierre.

Los valores incompletos no se convierten en totales aprobables: la pantalla
muestra `Pendiente`, la hoja conserva nulos y etiqueta `Subtotal conocido` si
solo puede sumar valores disponibles. La autorización se valida en servidor y
la exportación de área/delegación conserva sus restricciones. El cambio es de
presentación/exportación, no modifica fórmulas, fuentes, objetivos, permisos,
dependencias, cierres ni datos productivos.

## 2026-12-17 — corrección puntual del alias de reseñas de Manresa

La localización autorizada para Manresa es `HR Motor Manresa`, sustituyendo el
alias anterior que devolvía `404 Location not found`. El cambio se limita a
`GOOGLE_REVIEWS_LOCATION_BY_DELEGATION`; no crea una excepción económica ni
modifica la identidad física, objetivos, fórmulas, umbrales, cierres o
snapshots.

La regresión consulta la misma configuración y servicio de reseñas con el mes
`11-26`, verifica estado `available`, 9 reseñas y media 4,11, y delega el
importe a `StoreManagerCommissionPlanCalculator::storeReviewAdjustment()`.
Con la fórmula vigente el resultado esperado es `+150 EUR`; Badajoz mantiene
su excepción independiente.

## 2026-12-17 — estados económicos compactos en la salida ejecutiva

La tabla ejecutiva y su XLSX mantienen una única columna `Total`, por lo que
los importes que ya existen en el payload se presentan con esta prioridad
estricta: `total_commission` → `store_manager_operational_total` →
`store_manager_partial_estimate_total` → `store_manager_partial_total` →
`Pendiente`. El subtotal parcial conserva su valor aritmético sin suelo para
auditoría; el suelo cero solo se aplica a la celda de estimación/subtotal
parcial. Un live calculado, operativo o parcial no es una liquidación aprobable;
`Definitivo` queda reservado al snapshot de Delegaciones efectivamente
aprobado. `Calculada · pendiente de aprobación`, `Cálculo reabierto`, `Cálculo
provisional`, `Operativo provisional`, `Estimación parcial · no aprobable`,
`Subtotal parcial · no aprobable` y `Pendiente` permanecen explícitos como
estados no definitivos.

En XLSX se conserva el valor numérico y se aplica un formato por celda al
`Total`, con el estado como sufijo (`Definitivo`, `Pendiente de aprobación`,
`Cálculo reabierto`, `Cálculo provisional`, `Operativo provisional` o
`Estimación parcial · no aprobable`); así Excel puede ordenar y calcular sin
confundir un importe provisional con una liquidación aprobada. Las celdas
desconocidas permanecen sin valor numérico —`Pendiente` en la fila—, sin
convertirlas en cero; un cero acreditado sí conserva tipo numérico. Esta
decisión es presentacional, no modifica ninguna fórmula, fuente, cierre,
snapshot, permiso ni el contrato técnico histórico.

## 2026-12-17 — resolución única de filas y totales en Delegaciones

La exportación ejecutiva debe agregar cada columna a partir del mismo valor
resuelto que escribe en la fila. Esto es obligatorio para la compatibilidad
histórica: `deliveries_count`, `prima_final` y `reviews_commission_amount`
pueden completar únicamente celdas legacy ausentes, y sus equivalencias deben
participar también en el total de columna. `null` continúa significando dato
desconocido y no se sustituye por cero.

Cuando se exporta Delegaciones, el mes se normaliza con
`CommissionMonthResolver` y se consulta primero el snapshot candidato o
definitivo. El dashboard live solo se construye si no hay snapshot válido. El
recorte por zona o delegación se mantiene después de seleccionar el payload;
no se cambian permisos, fórmulas, cierres, snapshots ni fuentes remotas.

## 2026-12-17 — exclusión económica exacta y readiness de Delegaciones

La Opportunity Salesforce `006Qx00000cB9q6IAC`, con nombre de referencia
`0000abc Abarth 595 (pruebas)`, queda excluida del cálculo económico únicamente
para `2026-11` y solo en `commercials`, `delegations` y `area_manager`. La
activación se basa exclusivamente en el ID exacto, el periodo y el scope
versionados en `CommercialCommissionFormulaConfigService`; el nombre, el
prefijo, un ID similar o la ausencia de una tienda no son criterios de
exclusión. La entrada es una decisión comercial autorizada, separada de las
excepciones de usuarios y delegaciones.

La exclusión se aplica antes de atribución, conciliación y agregación de los
universos económicos autorizados. No cuenta en entregas, compras, contadores
individuales, objetivos o incentivos del registro excluido, pero el registro
local original y su evidencia técnica permanecen disponibles en auditoría
read-only. Los informes Stock, Campañas, Reservas/Ventas, Llamadas y Contact
Center no consumen esta configuración. No se crean objetivos, tiendas,
adscripciones ni importes y no se reinterpretan snapshots candidatos o
definitivos.

Readiness conserva `ready` como gate server-side y distingue «Fuentes
pendientes», «Fuentes verificadas con bloqueos globales», «Fuentes verificadas
con incidencias económicas locales» y «Fuentes verificadas y bloque listo para
preparar». La fila localmente calculable no se marca pendiente por el mero
hecho de existir un bloqueo global. La presentación solo etiqueta el estado y
ofrece diagnóstico; no hace certificable ni aprobable un cálculo live.

La alineación de las cabeceras numéricas de la tabla ejecutiva reutiliza las
clases existentes y deja Tienda, Jefe y Equipo económico como contenido textual
alineado a la izquierda. Es una decisión de presentación: no cambia fórmulas,
exportaciones, permisos, cierres ni datos productivos.
## 2026-12-18 — comparación exacta y evidencia acotada de exclusiones económicas

La exclusión económica de una Opportunity se resuelve por el ID Salesforce
completo, con comparación sensible a mayúsculas en todos los motores soportados;
no se cambia la colación ni se introduce una columna auxiliar. MySQL/MariaDB
usan comparación binaria explícita y SQLite conserva la comparación binaria
local. El nombre de la Opportunity es solo evidencia y nunca una clave de
negocio.

La auditoría separa IDs únicos de apariciones económicas por universo. Una
Opportunity que está presente tanto en entrega como en compra mantiene ambas
afectaciones técnicas visibles, mientras que `applied_count` y
`not_present_count` no duplican su ID. La evidencia de un Area Manager se
calcula sobre la zona solicitada; en las demás superficies restringidas se
retira el catálogo global del diagnóstico. Esta decisión evita tanto falsos
positivos por colación como exposición de IDs fuera del ámbito autorizado sin
alterar fórmulas ni universos.

La compatibilidad temporal de fórmulas es fail-closed: la versión anterior
`2026-12-14.1` solo se admite para un mes/ámbito donde la exclusión versionada
no puede afectar al candidato. Un candidato anterior de noviembre en un scope
autorizado debe prepararse otra vez; una versión desconocida se rechaza. Los
snapshots aprobados no se reconstruyen ni se reinterpretan, y los periodos no
afectados conservan su compatibilidad histórica.

## 2026-12-18 — gestión unificada y representación económica sin doble conteo

La pantalla de Comisiones usa una sola proyección de gestión por ámbito,
`CommercialCommissionClosureService::managementOverview()`, en lugar de
construir una vista de preparación y otra de aprobación con estados
potencialmente divergentes. La proyección lee el contrato de cierres y los
snapshots existentes; solo inspecciona readiness del ámbito activo y no
construye todos los dashboards live. Las acciones siguen autorizadas y
validadas en servidor, y un cálculo live completo continúa siendo `calculated`,
no `definitive`.

La presentación económica de Delegaciones se modela como categorías mutuamente
excluyentes por fila. El importe visible es una suma de una sola categoría por
delegación; el subtotal parcial aritmético se conserva aparte para auditoría y
la estimación parcial usa suelo cero sin alterar `total_commission`, snapshots
ni el cierre. La misma representación alimenta tabla y XLSX para evitar
descuadres y dobles conteos.

El escritor XLSX declara explícitamente la vista del libro, la dimensión de la
hoja y su fila de totales, manteniendo filtro y congelación. Los ceros y los
importes negativos/positivos se serializan como celdas numéricas cuando son
datos económicos; los valores desconocidos permanecen no numéricos. Es una
decisión de compatibilidad de presentación y OOXML, sin cambio de fórmula,
dependencia, migración, fuente remota o dato productivo.

## 2026-12-18 — preparación extraordinaria e inmutable de Delegaciones

La excepción solicitada para Delegaciones de noviembre de 2026 se modela como
un scope de cierre independiente, `delegations_exceptional`, en lugar de
relajar el cierre ordinario `delegations`. El nuevo scope queda fuera de
`CLOSABLE_SCOPES`, no se expone como un ámbito arbitrario en las rutas genéricas
y solo acepta exactamente `2026-11`. Esta separación protege los cierres de
Comerciales, Financieros, Call Center y los demás ámbitos, además de conservar
los snapshots ordinarios y definitivos existentes.

La preparación es exclusiva de Administración y congela una sola lectura del
dashboard local: filas físicas, objetivos, estados, valores originales,
incidencias y configuración de fórmula. El importe aceptado se registra en un
bloque separado, con deduplicación y comprobación de todas las delegaciones,
para no convertir un subtotal provisional o una excepción local en un nuevo
campo económico de origen. Se conserva el incidente original; solo se permite
la acreditación histórica autorizada y la causa explícita del equipo vacío de
Castellón. Cualquier otro bloqueo económico, de identidad, pertenencia,
incertidumbre, conciliación o fuente produce un rechazo fail-closed.

La aprobación corresponde únicamente al Director Comercial autorizado para
Delegaciones. Se ejecuta contra el snapshot almacenado, nunca reconstruye el
live ni consulta Salesforce, exige una nueva razón/referencia y ambas
confirmaciones explícitas, y deja el snapshot inmutable. Una corrección futura
debe ser una revisión/diferencia autorizada nueva. La pantalla y las
exportaciones etiquetan por separado `Preparado excepcionalmente` y `Aprobado
extraordinariamente`; no reinterpretan un cálculo live como definitivo.

No se introduce migración, dependencia, variable de entorno, asset ni escritura
productiva. La decisión requiere pruebas de autorización, inmutabilidad,
exportación snapshot-first, integridad de objetivos/filas y regresión del flujo
ordinario.

## 2026-12-19 — aceptación estricta de incidencias históricas y serialización extraordinaria

La vía extraordinaria de noviembre reconoce únicamente el catálogo semántico
de incidencias históricas de acreditación de responsables: evidencia no
verificada por intervalo, cobertura histórica continua de un usuario, falta de
acreditación retrospectiva de confirmación/asignación provisional, ausencia de
miembros históricos verificables y adscripción histórica no verificada. La
clasificación normaliza acentos y puntuación, pero no acepta coincidencias
genéricas de texto. Las incidencias económicas, globales, de identidad,
pertenencia e incertidumbre siguen bloqueando; el equipo económico vacío solo
se exceptúa para Castellón con su causa explícita y confirmación separada.

La confirmación de Administración queda vinculada a una huella SHA-256
determinista del mes, objetivos, filas, importes, componentes e incidencias
mostrados. Los números se normalizan solo para que la serialización JSON
preserve la igualdad entre enteros y decimales equivalentes; no se eliminan
campos económicos. Un cambio entre GET y POST rechaza la preparación y obliga a
revisar de nuevo el dataset.

El cierre ordinario `delegations` y el extraordinario
`delegations_exceptional` comparten la fila de control de asignación de
Delegaciones bloqueada dentro de la transacción. Así se serializan preparación,
aprobación y reapertura y se impide una carrera que produzca doble liquidación
en noviembre de 2026. La aprobación extraordinaria exige además que el
Director Comercial asignado siga siendo el actor autorizado. Diciembre y los
demás ámbitos no participan en esta guarda.

El snapshot extraordinario mantiene su importe aceptado congelado y se expone
como fotografía extraordinaria no certificable en pantalla y exportaciones;
`definitive` continúa reservado al cierre ordinario aprobado. No se
reconstruye live durante la aprobación, no se consulta Salesforce y no se
modifican snapshots históricos.

## 2026-12-19 — clasificación estructurada de readiness local

El readiness conserva el contrato ordinario `blocking` y expone además
`blocking_details` para distinguir fuentes, dashboard, conciliación global y
filas locales derivadas. La preparación extraordinaria no autoriza mensajes por
su texto: únicamente puede excluir un bloqueo `local_store_manager` cuando la
fila asociada contiene solo causas históricas acreditadas o la excepción
específica de equipo vacío de Castellón. Cualquier causa económica, identidad,
pertenencia, incertidumbre, conciliación o fuente conserva el rechazo
fail-closed.

## 2026-12-21 — incidencias agregadas respaldadas por campos estructurados

La salida productiva puede repetir en `store_manager_issues` las incidencias
que ya están clasificadas en campos estructurados. La vía extraordinaria no
puede rechazar esa duplicación legítima ni aceptar texto libre. Por ello,
`isAuthorizedExceptionalLocalReadinessRow()` normaliza cada mensaje agregado
y exige que coincida con una causa histórica presente en
`store_manager_certification_issues`, o, únicamente para Castellón, con la
causa económica explícita presente en `store_manager_economic_issues` y su
estado `empty_pending` autorizado. Mensajes agregados sin correspondencia y
cualquier campo estructurado bloqueante mantienen el comportamiento
fail-closed. `blocking_details.underlying` conserva los agregados para
auditoría; no se eliminan incidencias ni se cambia el importe.

## 2026-12-21 — duplicados operativos históricos en la preparación extraordinaria

`store_manager_operational_issues` puede repetir las dos incidencias de cierre
que el resolver operativo produce para una confirmación o una asignación
provisional. Esas dos incidencias se autorizan solo cuando la clasificación
histórica las reconoce y existe la misma evidencia, normalizada mediante
`sameExceptionalIssue()`, tanto en `store_manager_certification_issues` como
en `store_manager_issues`. El campo no se acepta por estar simplemente lleno:
cualquier mensaje operativo distinto, reconocido pero no respaldado, o mezcla
con otra incidencia mantiene el rechazo fail-closed. La excepción de Castellón
y el resto de gates de cierre no cambian.

## 2026-12-21 — disponibilidad parcial de la exportación general financiera

La rama general de exportación para Dirección y Administración debe reutilizar
el resolver financiero central y no construir un dashboard financiero paralelo.
Un snapshot definitivo o candidato válido alimenta las hojas históricas y el
desglose VN/VO desde el mismo payload que pantalla y auditoría; así se evita
recalcular un periodo definitivo o contabilizar una operación dos veces.

Cuando el ámbito Financieros no es certificable, el libro general conserva los
ámbitos que sí son exportables y representa Financieros con una hoja textual
pendiente, sin importes, ceros ni incidencias internas. La exportación dedicada
de Financiero/Auditor sigue bloqueando fail-closed. Esta decisión mantiene la
integridad financiera sin convertir un bloqueo de una pestaña en un bloqueo
silencioso de los demás ámbitos, y no modifica permisos, cierres, migraciones,
Salesforce ni la política de regularizaciones.
## 2026-12-21 — rapidez Venta/Cambio con versionado acotado

La salida válida del incentivo de rapidez es `Venta` o `Cambio`. En un Cambio
la identidad que debe continuar hasta la salida es la del vehículo saliente,
no la tasación entrante. La resolución ordena compras y salidas de forma
determinista, excluye autorrelaciones y evita que una salida física pague dos
veces por filas duplicadas.

Se eligió una versión independiente de la regla de rapidez para no invalidar
indiscriminadamente candidatos ni reinterpretar definitivos. Solo un candidato
de Comerciales que contiene una compra Cambio de tasador y no tiene esa versión
debe prepararse de nuevo. La corrección no recalcula ni sobrescribe snapshots
definitivos.

## 2026-12-21 — ajustes económicos pendientes e idempotentes

Las diferencias se registran como evidencia pendiente, no como pagos ni como
mutaciones del cálculo original. La identidad económica se fija con beneficiario,
concepto, vehículo, oportunidades de compra/salida y mes original; una clave
única y el contexto versionado hacen idempotentes los reintentos y rechazan una
colisión con evidencia o diferencia incompatible. El servidor valida por
separado `amount` y `pending_difference`, resuelve el primer mes abierto y
conserva responsable y autorización.

La aplicación no incorpora excepciones permanentes para una persona o matrícula
concreta. Administración debe conciliar snapshots y ajustes previos, distinguir
live/congelado/aplicado y autorizar antes de cualquier pago externo; Codex no
ejecuta esa regularización.

## 2026-12-21 — una proyección efectiva para la gestión de cierres

La gestión se proyecta en una única tarjeta y una fila por ámbito visible. La
preparación extraordinaria de Delegaciones se integra en su fila mediante una
proyección server-side de `effective_status`, importe, snapshot, autorización,
responsable e incidencias. El API comparte el estado efectivo sin exponer
detalles económicos innecesarios y los permisos de preparación/aprobación no se
derivan de la presentación.

La autorización histórica generalizada queda limitada a incidencias locales de
acreditación con importe completo, identidad verificable y huella coincidente.
Los bloqueos económicos, fuentes, duplicidades, desconocidos y conciliación
global continúan fail-closed. La excepción de Castellón de noviembre no se
generaliza; un equipo `populated` deja de ser un falso incidente y un estado
`empty_pending` o desconocido sigue bloqueando.

## 2027-01 — huella mensual para atribución operativa histórica

Se adopta una huella de relaciones de versión 2 calculada por el run mensual
de Interests y no por los identificadores de las últimas ejecuciones globales.
La evidencia incluye el estado de referencia directa, la unicidad de la
relación inversa y los campos locales que determinan Opportunity, reserva,
venta, compra e importe. Esto evita que una sincronización de otro mes invalide
un run histórico sin cambiar las comprobaciones fail-closed de cutoff, estado y
huella válida.

Los runs antiguos no se aceptan por el mero hecho de ignorar su huella previa:
se comparan sus filas materializadas con la evidencia mensual vigente y solo
entonces se promueven a versión 2. La migración es aditiva, conserva snapshots,
atribuciones y cierres, y añade el índice de consulta por run e identificador
inverso. La limpieza de detalles directos anteriores obliga a depender de la
última fotografía completa; si no existe, la lectura queda bloqueada.

La huella económica abierta se limita a ejecuciones de plataforma que se
solapan con el período consultado. Los meses cerrados siguen fijados al
snapshot económico y a sus revisiones aprobadas. El scheduler solo puede
autoactivar una preparación completa y cualquier error conserva el puntero
activo anterior.

## 2027-01 — huella económica estable y transición legacy auditable

La huella económica de un mes abierto debe representar el estado económico
efectivo, no la identidad de la última descarga del proveedor. Por eso se
excluyen IDs globales de runs, timestamps de sincronización, fechas de consulta
y mensajes diagnósticos; se conservan las filas económicas canónicas y la
cobertura efectiva por plataforma/cuenta/mes. Esta decisión permite que una
ventana móvil de 120 días de Meta o Google conviva con noviembre y diciembre
cuando sus valores no cambian, pero mantiene la invalidación ante un cambio
material del mes.

Los intervalos de cobertura usan fin exclusivo: una ventana `[inicio, fin)`
solo solapa otra si `inicio < otro_fin` y `fin > otro_inicio`. La frontera de
fecha de `range_end_exclusive` ya es la fecha siguiente al último día cubierto;
no se suma otro día al comprobar readiness.

Los runs de relaciones v1 no se promocionan durante una lectura HTTP. La
transición es una operación del builder administrativo, protegida con
`lockForUpdate` y transacción, que compara la materialización completa con la
evidencia mensual antes de guardar la huella v2. La marca
`relationship_fingerprint_migrated_at` aporta auditoría e idempotencia. Si la
comparación falla, se mantiene el run legacy y el puntero publicado; no se
reescribe evidencia histórica. La migración de auditoría es aditiva y su
rollback conserva el registro histórico de la transición.

La validación de rendimiento se fija en 25.547 Interests sintéticos y comprueba
que el payload HTTP no recorra el journal operacional en frío. La medición
local fue 27.555 ms de build, 451 ms de HTTP, 90 consultas HTTP y 72 MB de
memoria pico; estos valores orientan la revisión, pero no sustituyen la
validación del runner de CI ni certifican producción.

La caché de evidencia de relaciones se ancla al run mensual de Interests y a su
fecha de cobertura. El builder la invalida explícitamente antes de preparar o
activar, mientras que HTTP solo verifica la versión v2 ya persistida. Así una
ejecución global irrelevante no cambia la clave ni fuerza un recorrido masivo;
los cambios reales se detectan en la validación administrativa fresca.
