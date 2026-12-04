# Entorno local de testing y protocolo incremental

Actualizado: 2026-12-04.

## Alcance

La preparación se ejecuta dentro de un worktree de
`informes-app-hrmotor` y no copia `.env`, secretos ni configuraciones de
producción. El repositorio principal permanece en `main`; la tarea de Codex
se desarrolla en un worktree independiente.

El setup configura únicamente el proceso hijo con:

- `APP_ENV=testing` y una `APP_KEY` sintética fija de 32 bytes.
- SQLite en memoria por defecto.
- correo `array`, cache `array`, sesiones `array`, colas `sync` y flags
  externos desactivados.
- URLs de Salesforce sustituidas por un endpoint local no enrutable para
  impedir llamadas accidentales.
- rutas de caché Laravel bajo `bootstrap/cache/testing-*`; cualquier archivo
  `testing-*.php` preexistente se considera configuración ejecutable no
  verificable y bloquea el arranque hasta que el setup controlado lo regenere.

No se crea ni se sobrescribe `.env`. Si existe `.env`, el setup y el launcher
se detienen.

## Comandos

Desde la raíz del worktree:

```powershell
pwsh -NoProfile -File scripts/setup-worktree.ps1
pwsh -NoProfile -File scripts/test-preflight.ps1
pwsh -NoProfile -File scripts/test-preflight.ps1 -RequireFrontend
pwsh -NoProfile -File scripts/run-testing-tests.ps1 -Runner artisan -Suite Unit -NoAnsi
```

El setup es idempotente. Guarda únicamente metadatos locales ignorados en
`.codex/testing/setup-state.json`, incluyendo hashes SHA-256 de los lockfiles,
versiones de herramientas y resultado de la instalación. No ejecuta
`composer update`, `npm update`, migraciones ni builds automáticamente.

Composer se instala con `composer install --prefer-dist` cuando faltan el
autoload/metadatos o la evidencia PHP vigente de `composer.lock`. La instalación
ejecuta los scripts legítimos del proyecto dentro del entorno sintético. Frontend
se prepara solo con `-IncludeFrontend`, usando `npm ci --ignore-scripts` y
requiriendo Node 22, la versión comparable con CI. Las evidencias PHP y frontend
son independientes: un cambio exclusivo de `package-lock.json` no reinstala
Composer, pero invalida la evidencia frontend hasta ejecutar un `npm ci` vigente.
Node 26 local se registra como advertencia para PHP y no bloquea las pruebas
exclusivamente PHP.

Para comandos Artisan de sólo lectura/testing, que no heredan la configuración
de `phpunit.xml`, usar el launcher validado:

```powershell
pwsh -NoProfile -File scripts/run-testing-command.ps1 `
  -Command php `
  -ArgumentsJson '["artisan", "about", "--no-ansi"]'
```

Cuando se invoca directamente desde la misma sesión PowerShell también se
puede pasar un array real; al envolver con `pwsh -File` se recomienda
`ArgumentsJson` para evitar que el parser de PowerShell mezcle los elementos
con parámetros posteriores:

```powershell
& .\scripts\run-testing-command.ps1 -Command php `
  -Arguments @('artisan', 'about', '--no-ansi')
```

El launcher vuelve a establecer las variables en cada ejecución y solo permite
`php artisan about` o `php artisan test`. Valida la ruta real de PHP, el
`artisan` exacto del worktree y rechaza ejecutables arbitrarios, comandos
operativos, opciones del intérprete PHP, selección de un `--env` distinto de
`testing` y opciones que sustituyan el bootstrap o la configuración de
PHPUnit. Si un comando necesita una base SQLite aislada persistente, pasar una
ruta bajo `storage/framework/testing` mediante `-Database`; se normaliza y se
comprueba su contención antes de establecer `DB_DATABASE`. No se ejecutan
migraciones automáticamente.

## Runner seguro de tests

`run-testing-tests.ps1` establece el entorno sintético y ejecuta el runner en
el mismo proceso hijo, sin llamar al setup completo antes de cada test. Admite
`artisan` (Pest vía `php artisan test`), `pest` y `phpunit`, además de `-Suite
Unit|Feature`, `-TestFile`, `-Filter`, `-Parallel` y `-Processes`.

Ejemplos reproducibles desde PowerShell:

```powershell
pwsh -NoProfile -File scripts/run-testing-tests.ps1 `
  -Runner pest `
  -TestFile tests/Unit/MonthlyOperationalPeriodTest.php `
  -Filter test_calcula_algo `
  -NoAnsi

pwsh -NoProfile -File scripts/run-testing-tests.ps1 `
  -Runner phpunit -Suite Feature -NoAnsi

pwsh -NoProfile -File scripts/run-testing-tests.ps1 `
  -Runner artisan -Parallel -Processes 4 -NoAnsi
```

Los argumentos posicionales de archivos no se aceptan: usar `-TestFile` o
`-Suite`. `-ArgumentsJson` usa una allowlist positiva por runner: admite
focalización, filtros, suites, `--debug`, `--profile`, `--compact`, formatos de
salida, parada temprana y paralelo sólo en Artisan/Pest. Rechaza opciones PHP,
bootstrap/configuración, destinos de cobertura o logs externos, extensiones,
ejecución arbitraria y rutas que no pertenezcan al worktree. Las rutas de
tests se validan atravesando toda la cadena de reparse points, no solo el primer
enlace. PHPUnit no se ejecuta en paralelo mediante este wrapper. Un filtro sin
coincidencias conserva el código de salida no satisfactorio y no acredita
ejecución.

## Preflight

`test-preflight.ps1` distingue `PASS`, `WARN` y `FAIL`. Comprueba herramientas,
PHP/extensiones, Composer, hashes de lockfiles, autoload, plataforma efectiva,
APP_ENV/APP_KEY, base de datos, mail/cache/session/queue, flags y URLs externas,
permisos, caches, junctions/reparse points de todas las rutas de trabajo,
estado Git y compatibilidad documentada con CI. Nunca imprime valores de
credenciales.

Antes de Composer, npm, Artisan, PHPUnit o el bootstrap de Laravel se ejecuta
un límite fail-fast que rechaza `.env`, `.env.testing` y otros entornos
seleccionables, variables heredadas, cachés PHP no verificables (incluido
`bootstrap/cache/testing-config.php`), rutas externas, cadenas de junctions
inseguras y dependencias compartidas. Las
advertencias no críticas pueden continuar; los fallos de aislamiento detienen
el proceso con código `2`.

Un preflight sin `-RequireFrontend` puede quedar `READY` con una advertencia
por Node 26; un preflight que vaya a ejecutar frontend exige Node 22 y
`node_modules` preparado por `npm ci`. El preflight no ejecuta la suite,
migraciones ni builds.

## Testing incremental

1. Identificar rama/commit y ejecutar el preflight cuando proceda.
2. Ejecutar primero el archivo o filtro focalizado, confirmando que encontró
   tests reales.
3. Si falla, separar infraestructura, dependencias, configuración y código;
   corregir la causa raíz y repetir inicialmente el test fallido.
4. Después de dos fallos por la misma causa, detener cambios especulativos y
   revisar el diagnóstico.
5. Antes de entregar, ampliar a módulos dependientes y permisos/seguridad,
   ejecutar Pint sobre PHP afectado, frontend/build si corresponde,
   `git diff --check` y las obligaciones documentales.
6. La suite completa solo se ejecuta por impacto transversal, riesgo amplio,
   insuficiencia de la cobertura focalizada o solicitud expresa.

Un filtro sin coincidencias no acredita ejecución. Los resultados deben
registrar tests ejecutados, fallos, omisiones, assertions y duración cuando
la herramienta los proporcione.

## Ciclo de vida de worktrees

- El repositorio principal se mantiene normalmente en `main`.
- Cada tarea se inicia desde una base actualizada y un worktree aislado.
- La creación, asociación y eliminación de worktrees pertenece a los
  mecanismos nativos de Codex; estos scripts no crean ramas ni worktrees.
- Una tarea usa un worktree, salvo continuidad justificada.
- Al finalizar una PR se revisan estado, integración, respaldo y sesiones.
- La eliminación de worktrees o ramas requiere confirmación explícita y una
  comprobación independiente; no existe limpieza automática.

## Codex Local Environments

La documentación oficial indica que Local Environments se configura desde la
aplicación de escritorio de Codex, se almacena bajo `.codex` y permite scripts
específicos por plataforma:
<https://learn.chatgpt.com/docs/environments/local-environment>.

El archivo local autogenerado `.codex/environments/environment.toml` no se
edita manualmente. Para asociar este setup en la interfaz:

1. Abrir el proyecto `informes-app-hrmotor` en Codex Desktop y seleccionar
   **Settings → Local environments**.
2. Crear o editar el entorno y nombrarlo `HRMotor - Informes Testing`.
3. En el setup de Windows introducir `pwsh -NoProfile -File
   scripts/setup-worktree.ps1`.
4. Mantener el setup macOS/Linux vacío hasta disponer de scripts equivalentes.
5. Guardar desde la interfaz y verificar que Codex genera la configuración
   soportada; no inventar propiedades TOML.
6. Usar el worktree nuevo y revisar la salida `SETUP_OK` antes de ejecutar
   tests.

No se afirma que el entorno esté activo hasta comprobarlo desde la aplicación.

## Compatibilidad y límites

CI conserva PHP 8.4, Node 22, SQLite, MariaDB y MySQL en jobs separados. El
setup local no impone SQLite a CI ni toca `.github/workflows`. Las pruebas
MariaDB/MySQL requieren sus servicios efímeros de CI o una instancia local
explícitamente aislada; no se conectan a producción.

La optimización interna de migraciones, fixtures, `RefreshDatabase` y procesos
paralelos queda para una fase posterior. No se crea todavía `test_optimizer`.

El límite de seguridad evita credenciales, archivos `.env*`, cachés no
verificables, rutas externas y reparse points conocidos dentro del proceso
controlado; no constituye aislamiento de red absoluto. Los bloqueos de
seguridad devuelven código `2`, mientras que el runner conserva el código de
salida real de Pest/PHPUnit/Artisan. El setup limpia sus variables sintéticas
antes de iniciar el preflight hijo para que la comprobación de herencia siga
siendo efectiva.
