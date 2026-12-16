# Decisiones de negocio pendientes

Actualizado: 2026-12-15.

Este documento contiene exclusivamente decisiones que el código no puede tomar
sin una definición funcional o una validación externa. Las decisiones ya
implantadas se resumen al final y no deben volver a tratarse como pendientes.

## 2026-12-15 — contrato confirmado de responsables de noviembre

El archivo externo de responsables de noviembre queda confirmado como contrato
de importación, pero sus asignaciones no se incorporan al repositorio ni se
hardcodean. El contrato contiene 34 delegaciones, 30 asignaciones confirmadas
de cierre, 4 provisionales, 26 responsables distintos, IDs Salesforce
resueltos y ninguna delegación duplicada. Badajoz permanece sin modificaciones
y la conciliación física de Málaga no forma parte de este alcance.

La herramienta exige sustituir el marcador `REEMPLAZAR_POR_RESPONSABLE` por la
identidad real del operador antes de importar. `month_end` sirve para la
atribución operativa del responsable al cierre sin fabricar cobertura histórica;
`provisional_month_end` solo se autoriza para noviembre de 2026 y no es
certificable. El dry-run obligatorio muestra sustituciones, altas,
conservaciones, provisionalidad y conflictos. La persistencia posterior es
transaccional, idempotente y está bloqueada para cierres definitivos; la
validación posterior se realiza con el diagnóstico read-only. No se ejecuta la
importación productiva en esta PR.

## 2026-12-14 — excepciones cerradas por Dirección Comercial

- `005Qx00000FZT3JIAX` tiene una excepción económica autorizada únicamente para
  `2026-11`, con destino Málaga Santa Bárbara. La observación de noviembre en
  Málaga Almacha sigue siendo histórica no verificada y no se modifica. La
  excepción cubre su atribución económica mensual, incluidas sus entregas
  individuales, sus entregas compartidas como propietario y sus bases de
  financiación/garantía, pero nunca mueve la tienda física ni crea una segunda
  componente en Almacha.
- `005Qx00000CXrufIAD` queda fuera de las comisiones comerciales desde
  `2026-11` por función `Formador`. La decisión se identifica por ID y se
  refleja como `owner_not_eligible`; no es una exclusión técnica, no borra
  operaciones físicas y no afecta a otros usuarios con nombres o funciones
  similares. El inicio histórico de esta decisión no está evidenciado antes
  de noviembre; octubre conserva la regla anterior.

Ambas decisiones están centralizadas en la configuración de fórmula y se
exponen en la conciliación, el diagnóstico, el desglose y la exportación. No
autorizan objetivos nuevos, reasignaciones físicas/económicas generales,
escrituras en Salesforce ni modificación de cierres o snapshots definitivos.

## 2026-12-14 — confirmaciones definitivas de identidades y adscripciones

- El catálogo de delegaciones canónicas se aplica a responsables, roster,
  objetivos y atribución física sin reescribir evidencia. Rivas, Málaga
  Ortega, Málaga Almacha y Málaga Santa Bárbara siguen siendo identidades
  independientes; `Malga` permanece ambiguo.
- Jimmy Alvarado (`005Qx00000IwzFHIAZ`) queda atribuido económicamente a
  Villarreal solo en `2026-11`. La excepción no desplaza entregas físicas ni
  crea reparto interdelegación.
- Las cuentas `005Qx00000L0XPhIAN` y `005Qx00000IjVTaIAN` son una única
  identidad económica de Ernesto Sánchez para noviembre, representada por la
  cuenta activa. Se conservan ambos IDs, se deduplica por Opportunity.Id y no
  se infiere antigüedad por el CreatedDate de una cuenta frente a evidencia
  contradictoria.
- Las dos cuentas de Omar (`005Qx00000CWerRIAT` y `005Qx00000Ia0K5IAJ`) se
  excluyen desde noviembre. Las dos cuentas de Marian
  (`005Qx00000HnPLGIA3` y `005Qx00000IRQQfIAP`) se excluyen desde octubre.
  Operaciones físicas, historial y cierres permanecen intactos.

Estas decisiones ya no son pendientes funcionales. Solo permanecen pendientes
las verificaciones operativas autorizadas, la revisión de traslados que pueda
cambiar importes y la aprobación de cierres nuevos.

## 2026-12-11 — decisiones cerradas para el plan de jefes de tienda

La adenda final de Dirección Comercial cierra las decisiones económicas que
estaban pendientes en revisiones anteriores:

- La financiación y la garantía de una entrega compartida se atribuyen una sola
  vez y al 100 % a `OwnerId`; la entrega no incrementa el contador individual y
  el participante secundario recibe 0 %. Un propietario con identidad,
  elegibilidad y pertenencia económica resueltas conserva esos componentes en
  su propio equipo aunque la entrega física sea otra delegación. La diferencia
  física/económica no bloquea por sí sola ni requiere un reparto inventado.
- Desde octubre de 2026, cualquier KPI individual cumplido (10 entregas,
  financiación zonal o garantías zonales) neutraliza la penalización ordinaria.
  Solo tres incumplimientos acreditados con más de tres meses producen una
  penalización única de 100 EUR; datos insuficientes quedan pendientes. Jefe de
  tienda, antiguo jefe en transición, tasador y comerciales con hasta tres
  meses están exentos.
- Málaga Santa Bárbara se incorpora como identidad independiente desde
  noviembre. Administración puede autorizar 0/0 como alta transitoria
  `admin_not_applicable`/`not_applicable`; es neutra, permite sus operaciones
  físicas y no se hereda automáticamente a diciembre. Su estado de objetivo es
  `not_applicable`, no `objective_reached`; los objetivos reales posteriores
  requieren confirmación administrativa.

Estas reglas sustituyen las referencias históricas que describían la economía
de compartidas o el reparto interdelegación como una decisión pendiente. Siguen
siendo pendientes operativos la acreditación de fuentes productivas, la revisión
manual de traslados acreditados por intervalos consecutivos y no solapados cuando
pueda cambiar el importe, y la aprobación de cada cierre; los intervalos
solapados o contradictorios se mantienen como riesgo de doble atribución.
Ninguna de ellas autoriza alterar snapshots definitivos.

## Pendientes reales

### Leads

Dirección ha cerrado la prioridad nuevo → legacy, la validez basada únicamente
en null/vacío/whitespace, la resolución independiente, la prioridad de
delegación incluida Exposición, la política de conflictos y las cinco parejas
UTM. La clasificación de Leads (fuente, canal, medio y delegación) ya consume
estas reglas; no deben volver a tratarse como decisiones pendientes.

Permanecen como validaciones técnicas u operativas para fases posteriores:

- verificar con casos reales de Google y Meta la semántica de `utm_id__c` por
  plataforma; se conserva como identificador secundario y no decide el nombre;
- medir Leads que solo tienen UTM nuevos y quedan fuera del universo legacy de
  Campañas antes de proponer cualquier ampliación del filtro;
- Llamadas, Reservas/Ventas y el attribution builder ya consumen los campos
  nuevos en su clasificación efectiva, conservando sus prioridades legacy
  específicas y sin modificar sus universos.

Las siguientes reglas del alcance ya implantado permanecen cerradas y no se
reabren por esta auditoría:

- `Venta` incluye únicamente `Venta` y `Venta con cambio`;
- `Lead` y `Ayvens` quedan fuera;
- los leads válidos `Sin clasificar`, `Sin comercial elegible` y `Sin delegación
  comercial` permanecen dentro del total y se muestran como calidad del dato;
- los perfiles comerciales elegibles son `Compra/Venta` y
  `Comerciales Partner Community`.

### Reservas / Ventas

La prioridad de procedencia del Lead relacionado queda cerrada como
`Fuente_origen__c` → fallback legacy, considerando informado cualquier valor no
vacío. No se modifica el matching existente por email/teléfono ni su orden por
`CreatedDate DESC`.

- Definir, si Dirección quiere utilizarlo, qué benchmark debe alimentar las
  conclusiones automáticas: objetivo, media ponderada, media simple o período
  anterior. Hasta entonces no se emiten recomendaciones basadas en benchmark.

### Llamadas

- Clasificar operativamente los usuarios del perfil `Pruebas comunidad
  comercial`. El perfil no se excluye automáticamente; debe revisarse con
  `reports:audit-calls-profile` y aprobar una regla explícita si procede.
- Validar con una muestra de centralita si se mantienen definitivamente los 5
  segundos descontados en llamadas directas y los 10 segundos en portales. La
  regla actual continúa marcada como provisional.

### Campañas

- Revisar y clasificar por ID las campañas que permanezcan como
  `pending_review`. El nombre puede sugerir una campaña de prueba, pero no la
  excluye de los KPIs ejecutivos sin una clasificación explícita guardada.
- Aprobar o ajustar los umbrales de muestra y coste utilizados para alertas de
  rendimiento cuando Dirección disponga de benchmarks económicos definitivos.

### Comisiones

- Validar funcionalmente las fórmulas e importes antes de aprobar cada cierre
  mensual. La aplicación ya soporta estados, snapshot, aprobación, reapertura y
  ajustes, pero un mes no se vuelve definitivo sin aprobación de Dirección o
  Administrador/IT.
- La regla de reseñas vigente se mantiene: reseñas creadas en el mes por
  `OwnerId` divididas entre las operaciones elegibles. Si Dirección quiere
  convertirla en una métrica uno-a-uno por oportunidad deberá aprobar una nueva
  fórmula; no se cambia implícitamente.

### Stock

- Confirmar mediante metadata de Salesforce el API Name exacto de la fecha o
  año de matriculación de `Product2`. Hasta entonces la matriculación no puede
  participar en el ranking de comparables.

## Operaciones históricas pendientes

Estas operaciones no son decisiones funcionales ni código pendiente. Sus
herramientas están terminadas, pero requieren aprobación, dry-run y ejecución
controlada conforme a `operaciones-produccion.md`:

- Fase 7A: no existe evidencia de ejecución del backfill histórico de campos de
  atribución de Leads; no debe declararse el histórico modificado.
- Fase 7B: no existe evidencia de dry-run productivo ni de ejecución del
  reproceso histórico de portales de Opportunities.

El lifecycle/presencia de Opportunities no pertenece a esta lista: quedó
desplegado, reconciliado e idempotente en producción el 8 de septiembre de 2026.

## Plan de jefes de tienda desde octubre de 2026 — decisiones pendientes

La integración provisional ya conecta objetivos persistidos, entregas, compras,
reseñas, responsables, roster, RR. HH., snapshot y XLSX. No obstante, estas
decisiones/evidencias siguen abiertas antes de tratar el plan como liquidación
productiva:

- Identificar y aprobar la fuente externa y acreditar una ejecución controlada
  del procedimiento de carga de `store_manager_commission_roster_members`. Ya
  existe `commissions:import-store-manager-roster`: por defecto valida sin
  escribir, `--dry-run` lo explicita y `--apply` exige `--imported-by`, persiste
  el actor y protege la operación atómica. También rechaza coberturas
  solapadas/contradictorias del mismo usuario y mes. No existe evidencia en
  esta revisión de datos autorizados o de una ejecución productiva.
- Conciliar en Salesforce la identidad física de Tasación/Cambio y confirmar
  que los campos de tasación elegible son estables. La discrepancia anterior de
  `delivery_store` no vacío que no coincidía con un objetivo queda resuelta en
  el código: una tienda vacía, desconocida o ambigua se conserva como incidencia
  global; el diagnóstico de compras separa otra tienda configurada de una
  delegación desconocida. La implementación actual comparte la resolución por
  `purchase_appraisal_id` entre dashboard y diagnóstico: si la identidad física
  (`purchase_delegation_id` + clave canónica) entra en conflicto entre tiendas,
  la tasación no cuenta, bloquea el total mediante `delegation_global_issues` y
  conserva las referencias de todas las Opportunities en
  `purchase_conflict_evidence`/`conflict_evidence`. La regla de negocio de
  entregas compartidas queda cerrada en código: una operación se cuenta una
  sola vez en la delegación física; cada comercial conserva su delegación
  económica; un participante de otra delegación queda fuera del equipo
  económico de la tienda física y no genera allí incentivos, penalizaciones ni
  bloqueo, aunque ambos permanezcan en el detalle informativo. Dirección
  Comercial ha confirmado que la financiación y la garantía de una compartida
  pertenecen íntegramente al propietario identificado por `OwnerId`, sin
  incrementar el contador individual; el participante secundario recibe 0 %.
  La decisión de reparto interdelegación queda cerrada cuando OwnerId,
  elegibilidad y pertenencia económica están resueltos: los componentes siguen
  al equipo económico del propietario y la entrega física permanece en su
  tienda. Solo la conciliación productiva o una identidad no demostrable puede
  mantener el caso pendiente; la evidencia sintética no aprueba ningún dato
  productivo.
- La resolución contextual de Store Manager ya está cerrada en código para los
  cuatro IDs físicos confirmados de Rivas y las tres tiendas de Málaga; Rivas,
  Málaga/Málaga Ortega, Málaga Centro/Málaga Almacha y Málaga Santa Bárbara son
  alias de nombre acotados al plan, mientras `Malga` sigue siendo ambiguo. Falta
  validar esos identificadores y nombres contra una fuente productiva
  autorizada. El diagnóstico de entregas es read-only: `delivery_store` es la
  única atribución, y owner/report-owner solo son evidencia de posible
  inconsistencia.
- El conjunto de objetivos posterior a octubre puede variar: la materialización
  hereda claves ausentes y las altas administrativas requieren zona, objetivos,
  permiso, comprobación del cierre y evento auditado. La referencia de octubre
  (34/907/499) y Palma quedan protegidas. Málaga Santa Bárbara tiene
  autorización específica desde noviembre para una fila administrativa
  transitoria 0/0 (`admin_not_applicable`), que no se hereda a diciembre; los
  objetivos reales siguen requiriendo confirmación administrativa. No se
  fabrican otras filas cero.
- Los alias de reseñas de Málaga Almacha, Málaga Ortega y Málaga Santa Bárbara
  están confirmados únicamente para las localizaciones del endpoint; no fusionan
  identidades ni crean objetivos. La autorización transitoria 0/0 de Málaga
  Santa Bárbara desde noviembre se registra por el mecanismo administrativo
  existente y no se hereda automáticamente a diciembre. Para Badajoz, Dirección ha confirmado el cierre de la
  delegación: desde noviembre los errores remotos de reseñas tienen ajuste
  neutro y no bloquean por sí solos, pero el error técnico se conserva y no se
  extiende la excepción a otras delegaciones.
- La decisión de fuente para la antigüedad de Comisiones queda cerrada en código
  con una excepción explícita: desde `2026-11-01`, la empresa puede configurar
  literalmente `SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD=CreatedDate`, pero
  solo `describe('User')` con metadata accesible `date`/`datetime` produce
  `approved`. La detección semántica ordinaria sigue excluyendo `CreatedDate` y
  no se adivinan API name. Debe acreditarse todavía una sincronización
  autorizada a `salesforce_users` y la verificación del campo real en la
  organización productiva.
- Desde noviembre de 2026 el plan no acepta `hr_employment_dates` como fallback;
  esa tabla solo conserva compatibilidad histórica para meses anteriores. Si el
  descubrimiento posterior es ambiguo, inaccesible o el valor es vacío/inválido,
  se conserva la última fecha válida para auditoría pero no se reutiliza
  evidencia stale. `ImportHrEmploymentDates` sigue exigiendo actor al escribir y
  bloqueando períodos definitivos, pero no aporta por sí mismo la fuente
  empresarial ni sustituye el campo Salesforce.
- La excepción de `CreatedDate` no resuelve ninguna decisión sobre histórico de
  responsables/delegaciones: no rellena `salesforce_delegation_manager_history`,
  snapshots ni roster, y no se aplica a los otros cinco informes.
- La atribución del responsable de cierre queda cerrada en código para el
  resultado operativo: se prioriza el cierre histórico verificado; si falta,
  se puede mostrar un candidato histórico único o la última observación actual
  inequívoca, siempre como provisional y sin promover `history_verified`. Desde
  octubre, una rotación parcial es alerta de auditoría y no bloquea por sí sola
  la atribución mensual. Sigue pendiente acreditar la fuente autorizada, la
  cobertura productiva y el cierre certificable en datos reales.
  - La atribución económica de un propietario individual fuera del roster físico
  no permanece pendiente cuando OwnerId, elegibilidad y pertenencia económica
  están resueltos: la operación y sus importes siguen al equipo económico del
  propietario y la tienda física no lo incorpora. `economic_attribution_contract`
  queda reservado para identidad/pertenencia no demostrable. En una transferencia
  temporal acreditada, los intervalos consecutivos y no solapados se atribuyen
  por fecha; si la distribución mensual puede cambiar el importe, Administración
  la revisa manualmente sin duplicar cargos. Cuando el propietario tiene
  operaciones económicas durante un traslado válido, el contador mensual y los
  componentes teóricos se conservan, pero los subtotales no se presentan como
  completos y el estado es `transfer_manual_review`, con independencia de que
  haya una o varias tiendas físicas; las tiendas no afectadas no se bloquean.
- La penalización ordinaria respeta este orden: exención válida, KPI cumplido
  (incluido el caso de antigüedad desconocida), antigüedad de hasta tres meses,
  tres KPI acreditados fallidos con más de tres meses, o pendiente por falta de
  datos. Una fecha laboral posterior al cierre y las contradicciones de
  identidad mantienen su protección.
- La conciliación mensual read-only de operaciones económicas conserva por
  Opportunity los estados `economic_team_attributed`, `owner_not_eligible`,
  `identity_unknown`, `economic_membership_unknown`, `transfer_manual_review`,
  `excluded_by_eligibility_rule` y `double_attribution_risk`; una operación
  elegible no puede desaparecer de todos los equipos sin diagnóstico.
- El diagnóstico `commissions:diagnose-store-manager YYYY-MM` queda disponible
  como lectura técnica local para conciliar esos estados; no sustituye la
  aprobación ni certifica cifras productivas.
- Mantener el contrato del endpoint interno de reseñas: fuente válida, cero
  confirmado, payload incompleto, error, media fuera de 0--5 y caducidad son
  estados distintos; la precisión de la media debe conservarse hasta aplicar
  el umbral.

El plan sigue provisional y estas pendientes impiden certificar el cierre hasta
que las fuentes y conflictos se resuelvan. El código sí permite aprobar un
snapshot íntegro cuando todas las validaciones pasan; esta nota no afirma que
se haya aprobado octubre ni convierte fixtures en evidencia productiva.

## Decisiones cerradas e implementadas

| Informe | Decisión implantada |
|---|---|
| Leads / Campañas (capa técnica) | Cada campo nuevo informado gana; solo null/vacío/whitespace hace fallback legacy; los placeholders no vacíos son válidos; conflictos quedan trazados; UTM se resuelve campo a campo y `utm_id__c` no sustituye el nombre. |
| Leads | Normalización única de tipos, Venta sin Lead/Ayvens, calidad comercial visible, eliminados/fusionados fuera de KPIs activos y auditoría por Lead ID. |
| Reservas / Ventas | El selector de fecha define toda la cohorte; reserva/firma repetida para el mismo vehículo y fecha cuenta una vez y genera incidencia auditable. |
| Llamadas | Solo Tasks de llamada con `CallObject`; `ABANDONED` nunca es atendida ni desbordada; clasificación versionada y reproceso únicamente manual y trazable. |
| Campañas | Google/Meta, Salesforce-only, prueba, pendiente, ambiguo y sin atribuir están separados; first touch no duplica entidades; las pruebas se excluyen solo por clasificación persistida. |
| Campañas / Fase 6 | El gate de universo sigue siendo legacy; una vez admitido el Lead, las cinco parejas UTM se resuelven nuevo → legacy de forma independiente y Fuente/Medio adquiridos dejan de usar `LEA_SEL_*`. |
| Comisiones | Mes único en seis pestañas y exports; mes actual provisional; cierre económico persistente, auditable y reproducible; ajustes posteriores no sobrescriben silenciosamente un definitivo. |
| Stock | Catálogo canónico de Salesforce, todo Disponible evaluado, 60/90 como prioridad, Top 3 teórico, plan conjunto sin sobreasignar capacidad y sin reservas logísticas persistentes. |
| Stock | Entre ventas válidas del mismo vehículo gana la firma más reciente; un empate exacto queda como `duplicate_ambiguous` y no suma. |

No deben introducirse excepciones por IDs concretos ni ajustes manuales para
cuadrar cifras. Toda nueva decisión debe centralizarse, versionarse cuando
afecte históricos y acompañarse de pruebas y auditoría por ID.

## 2026-10-23 — Estado actual de campañas: decisión de implementación autorizada

El encargo Fase B autoriza persistencia independiente, contrato JSON aditivo y tarea cada seis horas **deshabilitada por defecto**. La propuesta de dos tablas se resuelve con una sola `campaign_current_statuses` y reutilización de `report_sync_runs`/catálogo operacional. No queda pendiente decidir esa arquitectura en esta rama; sí la revisión del diff, integración, migración productiva y activación por operador. No cambia ninguna decisión de atribución, fórmula o cierres. Evidencia y límites: [decisión](ai/DECISIONS.md), [contrato funcional](informe-campanas.md) y [runbook](operaciones-produccion.md). No consta ejecución remota ni verificación de campañas reales.

## Actualización PR #92 — reglas de origen y primera publicación

La cuarentena de orígenes por generación está implementada, pero permanece
pendiente la decisión documentada de negocio para cada colisión y cualquier
cambio de la regla de unicidad. No se presume que el entrante o el propietario
sea correcto. No existe resolución automática ni autorización para reasignar.
La primera publicación requiere conciliación independiente y aprobación
operativa explícita; el backup posterior al incidente no la sustituye.
Estas decisiones son distintas de las reglas históricas de clasificación Lead.
Véase [procedimiento y limitaciones](salesforce-interest-generations.md).

## Adenda PR #189 — nuevas evidencias y pendientes

- Marian.comunidad Andrei Turdean (`005Qx00000HnPLGIA3`) y la cuenta
  equivalente (`005Qx00000IRQQfIAP`) quedan excluidos del cálculo económico de
  Comerciales y Store Manager desde octubre de 2026; sus operaciones físicas y
  evidencias no se eliminan.
- Las dos identidades de Omar Pitarch (`005Qx00000CWerRIAT` y
  `005Qx00000Ia0K5IAJ`) quedan excluidas desde noviembre de 2026. Estos dos
  puntos sustituyen las notas anteriores de “candidatos pendientes”; no se
  agrupan por nombre ni se fabrican fechas.
- La conciliación de entregas mantiene separadas las entregas del propietario,
  las individuales computables y las compartidas propias. Las cifras de
  Salesforce de Alicante (29 contratos) no sustituyen la conciliación de
  entregas del universo económico y no se fuerzan a coincidir.
- Rivas conserva la identidad física acreditada por Salesforce
  (`a007R000010UF74QAG`) y la clave económica canónica `rivas`; su responsable
  económico confirmado es Ernesto (`005Qx00000L0XPhIAN`). La cobertura temporal
  del responsable y cualquier conflicto de evidencia siguen sujetos a los
  controles de cierre, sin sustituir la identidad por un Area Manager.
- La normalización de Málaga conserva tres identidades físicas independientes
  y mantiene `Malga` ambiguo. Los nuevos alias de Leads son explícitos, pero no
  alteran objetivos, cierres ni datos históricos de otros informes.

La validación futura de datos autorizados debe usar, sin ejecutar en esta PR,
`salesforce:sync-monthly-commercial` y
`salesforce:sync-delegation-managers`, seguida de diagnóstico read-only de
Rivas, Alicante y Málaga antes de cualquier aprobación.

## 2026-12-16 — reorganización mensual de coeficientes

La decisión implementada es de administración mensual, no de fórmula: las
delegaciones se agrupan por zona canónica, el Area Manager se selecciona con
identidad `ReportUser` estable y el responsable de tienda se puede confirmar
con evidencia local. Las zonas no cambian la autorización del usuario.

Los objetivos compartidos conservan las fuentes históricas. Julio–septiembre
usa la configuración de Area Manager; octubre en adelante usa las filas de
objetivos de Store Manager como fuente editable sincronizada. Las diferencias
anteriores quedan visibles y no se corrigen por hipótesis. Los objetivos
transitorios no aplicables siguen siendo administrativos y neutros; no se
convierten en objetivos alcanzados.

La recuperación automática de un responsable es una decisión explícita y
auditable en el histórico existente. No borra la confirmación manual anterior
ni crea cobertura histórica. Las confirmaciones provisionales y los cierres
de ámbitos independientes no cambian las reglas de certificación.

Siguen pendientes para una decisión operativa posterior cualquier nueva
identidad física no acreditada, objetivos de delegaciones no autorizados y la
ejecución de sincronizaciones o importaciones productivas. Esta PR no modifica
Salesforce, no repite la importación de noviembre y no altera cierres
definitivos.
