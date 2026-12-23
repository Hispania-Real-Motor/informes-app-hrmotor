# PR #201 — integridad económica y preparación autorizada

## Resumen

Esta PR mantiene la rama y PR existentes y corrige los bloqueos de revisión
independiente sin modificar snapshots históricos ni introducir sincronizaciones
externas.

- La rapidez de Tasadores usa la identidad entrante de un Cambio como compra y
  la identidad saliente de Venta/Cambio como salida. Identidades ausentes o
  contradictorias no reciben fallback silencioso ni incentivo.
- La preparación histórica autorizada de Delegaciones conserva `NULL`, estados
  e incidencias técnicos y congela por separado los importes operativos
  completos aceptados. En un cierre mixto, `historical_store_keys` solo contiene
  las filas afectadas y `accepted_totals` suma una vez las filas históricas y
  las calculadas. La autorización no verifica fuentes bloqueadas ni sustituye
  la certificación ordinaria.
- La exportación financiera general reutiliza el payload central de cierres:
  snapshot definitivo, candidato válido o live provisional sin cierre
  congelado. Un definitivo nunca se recalcula.
- La rama general conserva los otros ámbitos cuando Financieros no es
  certificable y genera una hoja `Financieros` marcada `No disponible ·
  pendiente de certificación` sin importes económicos ficticios. Cuando es
  válida, añade `Financieros VN VO` con clasificación explícita de Salesforce.
- La pantalla, el detalle y el XLSX de `Comerciales` muestran `Pen. descuentos`
  nominal, `Pen. garantías`, `Pen. reseñas`, `Pen. financiación`, `Pen.
  cancelación fin.`, `Pen. posteriores` y `Impacto pen. total`. Este último es
  solo informativo: descuento × tramo + `total_penalties`; no modifica
  `final_commission` ni suma dos veces el descuento. Importes o tramos
  incompletos aparecen como `Pendiente`.
- Un importe económico desconocido permanece pendiente; no se convierte en
  cero. `Venta`, `Cambio`, matrícula o nombre no clasifican VN/VO.
- Las regularizaciones `appraiser_speed` verifican evidencia server-side,
  mantienen idempotencia, rechazan equivalentes históricos incompletos y
  separan `pending`, `authorized` y la confirmación externa `applied`. El
  importe original procede del detalle único del snapshot definitivo o de un
  ajuste previo reconciliado; si no existe importe anterior, el caso verificado
  es `20 - 0 = 20 EUR`, no `70 - 50`. La aplicación no ejecuta pagos.

Con `SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false` desde
diciembre de 2026, Financieros queda fail-closed. El flag no restaura la lógica
anterior, no activa heurísticas y no autoriza una sincronización Salesforce.

## Evidencia y pruebas

Pruebas focalizadas locales ejecutadas con los wrappers del repositorio:

- `CommercialCommissionDashboardTest.php`: 89 tests, 870 assertions.
- `ExceptionalDelegationsClosureTest.php`: 26 tests, 215 assertions.
- `CommissionMonthClosureTest.php`: 32 tests, 259 assertions.
- `CommercialCommissionAdjustmentTest.php`: 12 tests, 73 assertions.
- `CommercialCommissionSourceReadinessTest.php`: 33 tests, 100 assertions.
- `CommissionVisibilitySecurityTest.php`: 13 tests, 103 assertions.
- `CommissionScopeApproverTest.php`: 27 tests, 261 assertions.
- `StoreManagerSettlementIntegrationTest.php`: 107 tests, 694 assertions.
- `CommissionGovernanceEvolutionTest.php`: 26 tests, 191 assertions.
- `CommercialCommissionFormulaSettingsTest.php`: 24 tests, 97 assertions.
- `CommercialCommissionApiTest.php`: 14 tests, 98 assertions.
- `CommercialCommissionOrganizationTest.php`: 20 tests, 80 assertions.
- `SimpleXlsxWorkbookWriterTest.php`: 3 tests, 29 assertions.
- `php -l` sobre todos los PHP afectados, Laravel Pint sobre los PHP
  afectados y `git diff --check`: correctos.
- Los seis checks remotos del SHA final publicado terminaron correctamente:
  `test`, `october-provisional-mariadb`, `october-provisional-mysql`,
  `stock-mariadb-10-6`, `stock-mysql-8-0` y `docs-integrity`.

La integración de diciembre utiliza el readiness real y verifica el contenido
del ZIP XLSX (`xl/workbook.xml` y hojas XML), incluidos el `NULL` técnico, el
importe operativo congelado, la etiqueta de autorización y la ausencia de
duplicidades. La regresión financiera inspecciona el valor del snapshot en la
hoja y comprueba que un campo nulo produce `No disponible`/`Sin importe
económico`, no un cero.

La prueba mixta contiene 35 delegaciones reales del fixture (16 calculadas y
19 históricas), prepara por HTTP, conserva el snapshot raw, aprueba y vuelve a
leer pantalla/XLSX. El total aceptado es la suma única de las 35 filas y una
incidencia económica nueva produce rechazo sin snapshot.

La reconciliación de regularizaciones exige un detalle único por operación en
el snapshot definitivo de Comerciales. Un snapshot agregado sin detalle no se
convierte en una cifra inventada: el backend rechaza el registro y el
procedimiento exige evidencia externa autorizada. El fixture de regularización
mantiene las otras tres operaciones separadas y ya no usa 50/70 como evidencia
de una sola operación.

El mantenedor `report_docs_maintainer` fue invocado según la guía, pero el host
no pudo crear procesos (`CreateProcessWithLogonW failed: 32`). No modificó
archivos; la actualización documental y su revisión se realizaron mediante el
fallback del agente principal. El diff documental se revisó manualmente; el
validador Python local no pudo ejecutarse porque Python no está instalado y
queda pendiente de `docs-integrity` remoto sobre el SHA publicado.

## Caso Jesús Herrera: verificación read-only

Las consultas siguientes son plantillas exactas de solo lectura. Sustituir los
marcadores por valores autorizados en la sesión operativa; no pegar resultados
con nombres, matrículas o IDs Salesforce en documentación pública.

### Snapshot de octubre

```bash
php artisan tinker --execute='
$scopes = [App\Models\CommercialCommissionClosure::SCOPE_COMMERCIALS, App\Models\CommercialCommissionClosure::SCOPE_DELEGATIONS];
$rows = App\Models\CommercialCommissionSnapshot::query()
    ->where("month", "2026-10")
    ->whereHas("closure", fn ($query) => $query->whereIn("closure_scope", $scopes))
    ->with("closure:id,month,closure_scope,status,snapshot_version,data_cutoff_at")
    ->get(["id", "closure_id", "month", "version", "formula_version", "data_cutoff_at", "payload"])
    ->map(fn ($snapshot) => ["id" => $snapshot->id, "closure" => $snapshot->closure?->only(["month", "closure_scope", "status", "snapshot_version", "data_cutoff_at"]), "version" => $snapshot->version, "formula_version" => $snapshot->formula_version, "data_cutoff_at" => $snapshot->data_cutoff_at, "payload_keys" => array_keys((array) $snapshot->payload)])
    ->all();
dump($rows);
'
```

### Candidato o definitivo de noviembre

```bash
php artisan tinker --execute='
$rows = App\Models\CommercialCommissionClosure::query()
    ->where("month", "2026-11")
    ->with(["snapshots" => fn ($query) => $query->orderBy("version")])
    ->get()
    ->map(fn ($closure) => ["closure_scope" => $closure->closure_scope, "status" => $closure->status, "snapshot_version" => $closure->snapshot_version, "data_cutoff_at" => $closure->data_cutoff_at, "snapshots" => $closure->snapshots->map(fn ($snapshot) => ["id" => $snapshot->id, "version" => $snapshot->version, "formula_version" => $snapshot->formula_version, "payload_keys" => array_keys((array) $snapshot->payload)])->all()])
    ->all();
dump($rows);
'
```

### Las cinco matrículas y oportunidades relacionadas

```bash
php artisan tinker --execute='
$plates = ["3374KRF", "7999LTT", "0916JZY", "6064NJF", "1872MPJ"];
$normalize = fn ($value) => strtoupper(preg_replace("/[^A-Za-z0-9]+/", "", (string) $value) ?? "");
$rows = App\Models\SalesforceOpportunity::query()
    ->whereNotNull("vehicle_plate")
    ->get(["salesforce_id", "name", "record_type_name", "stage_name", "cv_signed", "cv_signed_date", "vehicle_interest_id", "vehicle_plate", "appraised_vehicle_id", "appraised_vehicle_plate", "owner_id", "owner_name"])
    ->filter(fn ($row) => in_array($normalize($row->vehicle_plate), $plates, true) || in_array($normalize($row->appraised_vehicle_plate), $plates, true))
    ->map(fn ($row) => ["salesforce_id" => $row->salesforce_id, "record_type_name" => $row->record_type_name, "stage_name" => $row->stage_name, "cv_signed" => $row->cv_signed, "cv_signed_date" => $row->cv_signed_date, "vehicle_interest_id" => $row->vehicle_interest_id, "vehicle_plate" => $normalize($row->vehicle_plate), "appraised_vehicle_id" => $row->appraised_vehicle_id, "appraised_vehicle_plate" => $normalize($row->appraised_vehicle_plate), "owner_id" => $row->owner_id])
    ->values()
    ->all();
dump($rows);
'
```

### Ajustes anteriores, incluidos los de idempotencia nula

```bash
php artisan tinker --execute='
$rows = App\Models\CommercialCommissionAdjustment::query()
    ->where(fn ($query) => $query->where("original_month", "2026-10")->orWhere("application_month", "2026-11"))
    ->orderBy("id")
    ->get(["id", "operation_id", "idempotency_key", "original_month", "application_month", "amount", "status", "source_context", "created_at", "authorized_at", "applied_at"])
    ->map(fn ($row) => ["id" => $row->id, "operation_id" => $row->operation_id, "idempotency_key" => $row->idempotency_key, "original_month" => $row->original_month, "application_month" => $row->application_month, "amount" => $row->amount, "status" => $row->status, "context_schema" => data_get($row->source_context, "schema_version"), "context_identity" => ["beneficiary" => data_get($row->source_context, "beneficiary.salesforce_id"), "purchase" => data_get($row->source_context, "purchase_opportunity_id"), "exit" => data_get($row->source_context, "exit_opportunity_id"), "plate" => data_get($row->source_context, "vehicle_plate")], "pending_difference" => data_get($row->source_context, "pending_difference"), "authorized_at" => $row->authorized_at, "applied_at" => $row->applied_at])
    ->all();
dump($rows);
'
```

### Diferencia realmente pendiente

Comparar, para la identidad autorizada, `correct_amount - original_amount`,
`amount`, `pending_difference`, la evidencia `expected_amount`, el detalle
único del snapshot de devengo y la confirmación externa de nómina. Para la
operación de Jesús Herrera, la evidencia es compra 05/10/2026, salida
28/10/2026, 23 días e incentivo correcto de 20 EUR. Si no consta incentivo
anterior ni pago/ajuste equivalente, el importe original es 0 y la diferencia
válida es `20 - 0 = 20 EUR`. Los 50 EUR de las otras tres operaciones se
mantienen separados; no se acepta `50/70` como evidencia de esta operación.
Si el snapshot solo contiene agregados, el backend bloquea el registro hasta
que exista evidencia externa autorizada.

## Procedimiento de regularización

1. Administración ejecuta las consultas read-only anteriores y conserva la
   evidencia en el expediente restringido.
2. Se compara cada Opportunity firmada con la identidad entrante/saliente, la
   banda de días y el snapshot de octubre/noviembre; se comprueba nómina y
   ajustes previos, incluidos `idempotency_key=NULL`.
3. Si la diferencia sigue pendiente, Administración usa la interfaz existente
   para registrar `appraiser_speed` con beneficiario, matrículas, compra,
   salida, devengo, mes de aplicación abierto, importe original/correcto,
   referencia de autorización y motivo. El backend vuelve a verificar la
   evidencia Salesforce local, reconcilia el original contra el snapshot
   definitivo y no desplaza el mes. Un snapshot agregado sin detalle no se
   registra: requiere evidencia externa autorizada.
4. Dirección o Administración autorizan con motivo y referencia. El estado
   queda `authorized`; el snapshot no cambia.
5. Administración realiza el paso externo de nómina según el procedimiento
   empresarial y registra únicamente su referencia en `applied`. Esta acción no
   ejecuta pagos desde la aplicación; la conciliación final debe evitar el doble
   abono.

Codex no registra este ajuste real, no autoriza una regularización productiva y
no ejecuta pagos.

## Despliegue, configuración y rollback

No se ha desplegado ni se han ejecutado migraciones productivas. Un despliegue
autorizado debe:

1. Verificar SHA, estado limpio, backups, PHP 8.3+ para dependencias de
   desarrollo/Pint, Composer lockfile, permisos DB y compatibilidad MySQL/
   MariaDB.
2. Aplicar las migraciones aditivas de `idempotency_key` y
   `2026_12_22_090000_add_adjustment_workflow_tracking.php` con la cuenta DBA
   autorizada; comprobar índice único y FKs tanto en base vacía como existente.
3. Ejecutar el procedimiento Composer normal y regenerar cachés de
   configuración, rutas y vistas (`php artisan optimize:clear` o equivalente).
4. Mantener `SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED=false` hasta
   verificar el contrato Salesforce real. No sincronizar Salesforce ni activar
   heurísticas como parte del despliegue.
5. Ejecutar smoke tests read-only por rol y verificar la exportación general,
   el conflicto de exportación específica Financiero, la tarjeta de cierres y
   la lectura de ajustes.

El JavaScript del informe sí cambia en esta PR: `public/build/`,
`manifest.json` y `fonts-manifest.json` deben publicarse junto al código. El
build local con Node 22.12.0 ya se ejecutó; producción no debe ejecutar
`npm install`, `npm ci`, `npm run build` ni servidores Vite. Rollback restaura
código, manifests y assets como unidad, conserva migraciones, auditoría,
regularizaciones y snapshots, y no usa `git reset --hard`, `git clean -fdx` ni
borrado de datos como rutina.

## Interfaz y capturas

La interfaz fue verificada mediante respuestas HTTP y pruebas de contenido real
del XLSX. El host de automatización UI no pudo crear el proceso de navegador
(`CreateProcessWithLogonW failed: 1920`), por lo que no se adjunta una captura
fabricada. La revisión visual independiente debe capturar la tarjeta unificada,
la autorización histórica, la hoja de estado financiero pendiente y el detalle
VN/VO sobre el SHA final publicado.

## Estado de la PR

Se mantiene abierta y en draft. No se hace merge, despliegue, sincronización
Salesforce, modificación productiva, regularización real ni cambio de
aprobadores.

Docs-Impact: updated
Docs-Matrix-Impact: updated
Docs-Scope: commissions,delegations,financials,adjustments
Docs-Matrix-Reason: Se actualiza la trazabilidad de la presentación de penalizaciones, su impacto ajustado por tramo y la reconciliación histórica por operación.
Docs-Matrix-Evidence: ["docs/matriz-trazabilidad-kpi.md", "resources/views/reports/commercial-commissions/index.blade.php", "tests/Feature/CommercialCommissionDashboardTest.php", "tests/Feature/CommercialCommissionAdjustmentTest.php"]
Docs-Evidence: ["app/Services/Reports/CommercialCommissions/CommercialCommissionDashboardService.php", "app/Services/Reports/CommercialCommissions/CommercialCommissionClosureService.php", "app/Services/Reports/FinancialCommissions/FinancialCommissionDashboardService.php", "app/Services/Reports/CommercialCommissions/CommercialCommissionAdjustmentService.php", "app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php", "resources/views/reports/commercial-commissions/index.blade.php", "resources/js/reports/commercial-commissions-dashboard.js", "tests/Feature/CommercialCommissionDashboardTest.php", "tests/Feature/CommercialCommissionAdjustmentTest.php", "routes/web.php"]
Docs-Financial-Impact: updated
Docs-Financial-Reason: La parte financiera conserva el resolvedor central y los estados pendientes; esta mejora comercial no modifica VN/VO, importes ni snapshots financieros.
Docs-Financial-Evidence: ["app/Services/Reports/FinancialCommissions/FinancialCommissionDashboardService.php", "app/Services/Reports/CommercialCommissions/CommercialCommissionClosureService.php", "app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php"]
Docs-Commercial-Formula-Impact: unchanged
Docs-Commercial-Formula-Reason: El impacto de penalizaciones es una derivación de presentación; no cambia ninguna fórmula ni se suma a final_commission.
Docs-Commercial-Formula-Evidence: ["app/Http/Controllers/Reports/CommercialCommissions/CommercialCommissionDashboardController.php", "resources/views/reports/commercial-commissions/index.blade.php", "docs/Calculo_comisiones_comerciales.txt", "tests/Feature/CommercialCommissionDashboardTest.php"]
Docs-Outside-Paths: ["app/Support/SimpleXlsxWorkbookWriter.php", "database/migrations/2026_12_22_090000_add_adjustment_workflow_tracking.php"]
Docs-Outside-Reason: El escritor XLSX genérico solo serializa hojas ya calculadas y la migración añade columnas de trazabilidad; ninguna ruta define fuentes, cálculos, filtros ni vistas de los seis informes.
Docs-Outside-Evidence: ["app/Support/SimpleXlsxWorkbookWriter.php", "database/migrations/2026_12_22_090000_add_adjustment_workflow_tracking.php"]
