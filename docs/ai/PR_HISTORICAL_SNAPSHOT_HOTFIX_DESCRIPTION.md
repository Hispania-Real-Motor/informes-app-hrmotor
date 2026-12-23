# Hotfix — compatibilidad con snapshots históricos de Comisiones

## Objetivo

Evitar el HTTP 500 al consultar snapshots históricos de Comisiones cuyo detalle
de rapidez no contiene `exit_operation_type`, conservando exactamente la
evidencia, los importes y la estructura histórica de pantalla y XLSX.

## Cambio localizado

- `resources/views/reports/commercial-commissions/index.blade.php` usa
  coalescencia nula para presentar `—` cuando `exit_operation_type` falta o es
  `null`; no infiere `Venta` ni `Cambio`.
- La fila vacía de Rapidez de Tasadores usa `colspan=9`, coherente con su
  cabecera.
- Se auditaron los campos nuevos de la PR #201 en vistas, controlador y
  servicios. No se modificaron otros accesos porque no existe evidencia de
  incompatibilidad concreta.

## Compatibilidad y límites

Los valores explícitos live y de snapshots (`Venta`/`Cambio`) permanecen
intactos. Los snapshots candidatos, definitivos y extraordinarios mantienen su
prioridad y no se reconstruyen. No se consulta Salesforce para completar claves
históricas, no se modifica ningún snapshot y no se cambia ninguna fórmula,
penalización, comisión, permiso o cierre.

## Validación

- Snapshot histórico sin la clave y con la clave nula: HTTP 200 y `—`.
- Snapshot histórico con `Venta` y `Cambio`: ambos valores explícitos se
  conservan.
- Tabla de rapidez sin operaciones: `colspan=9`.
- XLSX real de noviembre: comisión, penalizaciones, impacto y estructura
  histórica conservados, sin duplicidades económicas.
- Diciembre live: HTTP 200.
- Dashboard completo: 92 tests / 893 assertions.
- Cierres: 32 tests / 259 assertions.
- Regularizaciones: 12 tests / 73 assertions.
- Seguridad de visibilidad: 13 tests / 103 assertions.

## Despliegue

No se han ejecutado despliegues ni migraciones. No se requiere Composer ni
build frontend porque el cambio es Blade/PHP de pruebas. Publicar el SHA final
de esta rama mediante el procedimiento habitual, verificar los seis checks
remotos y mantener la PR en draft. No sincronizar Salesforce, reabrir cierres,
reconstruir snapshots ni ejecutar regularizaciones productivas.

Docs-Impact: updated
Docs-Matrix-Impact: updated
Docs-Scope: commissions
Docs-Financial-Impact: unchanged
Docs-Financial-Impact-Reason: la corrección no modifica Financieros ni su fuente, clasificación o certificación; solo evita un error de renderizado histórico en Comerciales
Docs-Financial-Impact-Evidence: resources/views/reports/commercial-commissions/index.blade.php
Docs-Commercial-Formula-Impact: unchanged
Docs-Commercial-Formula-Impact-Reason: el acceso tolerante y el colspan no cambian fórmulas, importes, snapshots ni resultados económicos
Docs-Commercial-Formula-Impact-Evidence: tests/Feature/CommercialCommissionDashboardTest.php
Docs-Outside-Paths: []
Docs-Outside-Reason: el diff funcional está limitado al informe de Comisiones y sus pruebas
Docs-Outside-Evidence: resources/views/reports/commercial-commissions/index.blade.php
