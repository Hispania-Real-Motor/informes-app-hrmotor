[CmdletBinding()]
param(
    [switch] $NoDependencyInstall,
    [switch] $RequireFrontend,
    [switch] $Json
)

$ErrorActionPreference = 'Stop'
$scriptRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
. (Join-Path $scriptRoot 'testing-env.ps1')

$checks = New-Object System.Collections.Generic.List[object]
$failures = New-Object System.Collections.Generic.List[string]
$warnings = New-Object System.Collections.Generic.List[string]
$timer = [Diagnostics.Stopwatch]::StartNew()
$phaseMarks = [ordered] @{}

function Mark-Phase04Timing {
    param([Parameter(Mandatory)][string] $Name)

    $phaseMarks[$Name] = $timer.Elapsed.TotalSeconds
}

function Get-Phase04PhaseSeconds {
    param([Parameter(Mandatory)][double] $TotalSeconds)

    $phaseSeconds = [ordered] @{}
    $previous = 0.0
    foreach ($entry in $phaseMarks.GetEnumerator()) {
        $current = [double] $entry.Value
        $phaseSeconds[$entry.Key] = [Math]::Round([Math]::Max(0.0, $current - $previous), 3)
        $previous = $current
    }

    $phaseSeconds['other'] = [Math]::Round([Math]::Max(0.0, $TotalSeconds - $previous), 3)

    return $phaseSeconds
}

function Add-Phase04Check {
    param(
        [Parameter(Mandatory)][string] $Name,
        [Parameter(Mandatory)][ValidateSet('PASS','WARN','FAIL')][string] $Status,
        [Parameter(Mandatory)][string] $Detail
    )

    $checks.Add([pscustomobject] @{
        Name = $Name
        Status = $Status
        Detail = $Detail
    })

    if ($Status -eq 'FAIL') { $failures.Add($Name + ': ' + $Detail) }
    if ($Status -eq 'WARN') { $warnings.Add($Name + ': ' + $Detail) }

    if (-not $Json) {
        Write-Host ('[' + $Status + '] ' + $Name + ' — ' + $Detail)
    }
}

function Invoke-Phase04ReadOnlyCommand {
    param(
        [Parameter(Mandatory)][string] $FilePath,
        [string[]] $Arguments = @()
    )

    $previousErrorAction = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $output = @(& $FilePath @Arguments 2>&1)
        $exitCode = $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $previousErrorAction
    }

    return [pscustomobject] @{
        ExitCode = $exitCode
        Output = ($output -join [Environment]::NewLine).Trim()
    }
}

function Get-Phase04MajorVersion {
    param([Parameter(Mandatory)][string] $Version)

    $match = [regex]::Match($Version, '^v?([0-9]+)')
    if (-not $match.Success) { return $null }
    return [int] $match.Groups[1].Value
}

try {
    $root = Resolve-Phase04Root
    Set-Location -LiteralPath $root

    Add-Phase04Check 'project-root' 'PASS' $root

    $initialSecurityFailures = @(Get-Phase04SecurityFailures -Root $root)
    if ($initialSecurityFailures.Count -gt 0) {
        Add-Phase04Check 'security-boundary' 'FAIL' ($initialSecurityFailures -join ' | ')
        $timer.Stop()
        $blockedSummary = [ordered] @{
            status = 'BLOCKED'
            root = $root
            head = (git rev-parse HEAD).Trim()
            branch = ('' + (git branch --show-current)).Trim()
            elapsedSeconds = [Math]::Round($timer.Elapsed.TotalSeconds, 3)
            phaseSeconds = [ordered] @{ securityBoundary = [Math]::Round($timer.Elapsed.TotalSeconds, 3) }
            checks = $checks.ToArray()
            failures = $failures.ToArray()
            warnings = @()
        }
        if ($Json) {
            $blockedSummary | ConvertTo-Json -Depth 8
        } else {
            Write-Host ('PREFLIGHT_STATUS=BLOCKED')
            Write-Host ('PREFLIGHT_SECONDS=' + $blockedSummary.elapsedSeconds)
        }
        exit 2
    }
    Add-Phase04Check 'security-boundary' 'PASS' 'Rutas, entorno heredado, cachés y reparse points validados antes del bootstrap.'

    if (Test-Path -LiteralPath (Join-Path $root '.env') -PathType Leaf) {
        Add-Phase04Check 'no-production-env' 'FAIL' '.env existe; no se puede certificar aislamiento.'
    } else {
        Add-Phase04Check 'no-production-env' 'PASS' '.env no existe en el worktree.'
    }

    $environment = Set-Phase04TestingEnvironment -Root $root
    if ($environment.InheritedDangerousNames.Count -gt 0) {
        Add-Phase04Check 'inherited-credentials' 'FAIL' ('Se detectaron variables sensibles heredadas: ' + ($environment.InheritedDangerousNames -join ', '))
    } else {
        Add-Phase04Check 'inherited-credentials' 'PASS' 'No se detectaron nombres de credenciales externas heredadas.'
    }
    Mark-Phase04Timing 'root-environment'

    foreach ($toolName in @('php', 'composer', 'git')) {
        if ($null -eq (Get-Phase04Tool $toolName)) {
            Add-Phase04Check ('tool-' + $toolName) 'FAIL' 'Herramienta ausente.'
        } else {
            Add-Phase04Check ('tool-' + $toolName) 'PASS' (Get-Phase04Version -Command $toolName)
        }
    }

    $phpVersion = Get-Phase04Version -Command 'php' -Arguments @('-r', 'echo PHP_VERSION;')
    $phpMajor = Get-Phase04MajorVersion $phpVersion
    if ($null -eq $phpMajor -or $phpMajor -lt 8) {
        Add-Phase04Check 'php-version' 'FAIL' $phpVersion
    } elseif ([version] $phpVersion -lt [version] '8.3.0') {
        Add-Phase04Check 'php-version' 'FAIL' "$phpVersion; se requiere >= 8.3."
    } else {
        Add-Phase04Check 'php-version' 'PASS' "$phpVersion; satisface composer.json (^8.3)."
    }

    $requiredExtensions = @('mbstring', 'openssl', 'pdo_sqlite', 'sqlite3', 'ctype', 'fileinfo', 'tokenizer', 'xml')
    $loadedExtensions = @(php -m 2>$null | ForEach-Object { $_.ToString().Trim() } | Where-Object { $_ -and $_ -notmatch '^[\[\]]' })
    $missingExtensions = @($requiredExtensions | Where-Object { $_ -notin $loadedExtensions })
    if ($missingExtensions.Count -gt 0) {
        Add-Phase04Check 'php-extensions' 'FAIL' ('Ausentes: ' + ($missingExtensions -join ', '))
    } else {
        Add-Phase04Check 'php-extensions' 'PASS' ($requiredExtensions -join ', ')
    }
    Mark-Phase04Timing 'tooling-and-php'

    $composerLock = Join-Path $root 'composer.lock'
    $packageLock = Join-Path $root 'package-lock.json'
    $composerHash = Get-Phase04FileHash $composerLock
    $packageHash = Get-Phase04FileHash $packageLock
    if ([string]::IsNullOrWhiteSpace($composerHash)) { Add-Phase04Check 'composer-lock' 'FAIL' 'composer.lock ausente.' } else { Add-Phase04Check 'composer-lock' 'PASS' $composerHash }
    if ([string]::IsNullOrWhiteSpace($packageHash)) { Add-Phase04Check 'package-lock' 'FAIL' 'package-lock.json ausente.' } else { Add-Phase04Check 'package-lock' 'PASS' $packageHash }

    $lockJson = Get-Content -LiteralPath $composerLock -Raw | ConvertFrom-Json
    $lockPlatform = @($lockJson.platform.PSObject.Properties | ForEach-Object { $_.Name + '=' + $_.Value })
    Add-Phase04Check 'composer-lock-platform' 'PASS' (($lockPlatform -join ', '))

    $packageJson = Get-Content -LiteralPath $packageLock -Raw | ConvertFrom-Json -AsHashtable
    $packageLockVersion = [int] $packageJson['lockfileVersion']
    if ($packageLockVersion -ne 3) {
        Add-Phase04Check 'npm-lock-version' 'WARN' ('lockfileVersion=' + $packageLockVersion + '; CI/npm actuales pueden requerir revisión.')
    } else {
        Add-Phase04Check 'npm-lock-version' 'PASS' 'lockfileVersion=3.'
    }
    Mark-Phase04Timing 'lockfiles'

    $statePath = Join-Path $root '.codex/testing/setup-state.json'
    $state = $null
    if (-not (Test-Path -LiteralPath $statePath -PathType Leaf)) {
        Add-Phase04Check 'setup-provenance' 'FAIL' 'No existe el estado PHP del setup; ejecute scripts/setup-worktree.ps1.'
        if ($RequireFrontend) {
            Add-Phase04Check 'frontend-provenance' 'FAIL' 'No existe evidencia frontend; ejecute el setup con -IncludeFrontend.'
        } else {
            Add-Phase04Check 'frontend-provenance' 'WARN' 'No existe evidencia frontend; no se exige para este preflight PHP.'
        }
    } else {
        try { $state = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json } catch { $state = $null }
        if ($null -eq $state) {
            Add-Phase04Check 'setup-provenance' 'FAIL' 'El estado del setup no es JSON válido.'
            if ($RequireFrontend) { Add-Phase04Check 'frontend-provenance' 'FAIL' 'No se puede verificar la instalación frontend.' }
            else { Add-Phase04Check 'frontend-provenance' 'WARN' 'No se puede verificar la instalación frontend; no se exige para este preflight PHP.' }
        } else {
            $phpStateValid = [string] $state.composerLockSha256 -eq $composerHash -and
                [bool] $state.composerInstallSucceeded -and
                (Test-Path -LiteralPath (Join-Path $root 'vendor/autoload.php') -PathType Leaf) -and
                (Test-Path -LiteralPath (Join-Path $root 'vendor/composer/installed.php') -PathType Leaf)
            if (-not $phpStateValid) {
                Add-Phase04Check 'setup-provenance' 'FAIL' 'La evidencia PHP del setup no coincide con composer.lock o está incompleta.'
            } else {
                Add-Phase04Check 'setup-provenance' 'PASS' 'La evidencia PHP coincide con composer.lock y la instalación está completa.'
            }

            $frontendStateValid = [string] $state.packageLockSha256 -eq $packageHash -and
                [bool] $state.frontendInstallSucceeded -and
                [bool] $state.frontendPrepared -and
                (Test-Path -LiteralPath (Join-Path $root 'node_modules/.package-lock.json') -PathType Leaf)
            if (-not $frontendStateValid) {
                $frontendMessage = 'La evidencia frontend está ausente, desactualizada o incompleta respecto a package-lock.json.'
                if ($RequireFrontend) { Add-Phase04Check 'frontend-provenance' 'FAIL' $frontendMessage }
                else { Add-Phase04Check 'frontend-provenance' 'WARN' ($frontendMessage + ' No se exige para este preflight PHP.') }
            } else {
                Add-Phase04Check 'frontend-provenance' 'PASS' 'La evidencia frontend coincide con package-lock.json y npm ci.'
            }
        }
    }
    $autoloadAvailable = Test-Path -LiteralPath (Join-Path $root 'vendor/autoload.php') -PathType Leaf
    $installedMetadataAvailable = Test-Path -LiteralPath (Join-Path $root 'vendor/composer/installed.php') -PathType Leaf
    if (-not $autoloadAvailable -or -not $installedMetadataAvailable) {
        Add-Phase04Check 'composer-autoload' 'FAIL' 'Faltan vendor/autoload.php o vendor/composer/installed.php.'
    } elseif ($NoDependencyInstall) {
        Add-Phase04Check 'composer-autoload' 'PASS' 'Autoload disponible; no se reinstala durante preflight.'
    } else {
        $validate = Invoke-Phase04ReadOnlyCommand -FilePath 'composer' -Arguments @('validate', '--no-check-publish', '--strict')
        if ($validate.ExitCode -ne 0) { Add-Phase04Check 'composer-validate' 'FAIL' $validate.Output } else { Add-Phase04Check 'composer-validate' 'PASS' 'Manifest válido.' }
        $platform = Invoke-Phase04ReadOnlyCommand -FilePath 'composer' -Arguments @('check-platform-reqs', '--no-interaction')
        if ($platform.ExitCode -ne 0) { Add-Phase04Check 'composer-platform' 'FAIL' 'Las dependencias instaladas no satisfacen la plataforma.' } else { Add-Phase04Check 'composer-platform' 'PASS' 'Dependencias instaladas compatibles.' }
    }
    Mark-Phase04Timing 'dependency-validation'

    $nodeCommand = Get-Phase04Tool 'node'
    $npmCommand = Get-Phase04Tool 'npm'
    if ($null -eq $nodeCommand -or $null -eq $npmCommand) {
        if ($RequireFrontend) { Add-Phase04Check 'frontend-tools' 'FAIL' 'Node.js/npm ausentes.' } else { Add-Phase04Check 'frontend-tools' 'WARN' 'Node.js/npm ausentes; las validaciones PHP siguen disponibles.' }
    } else {
        $nodeVersion = Get-Phase04Version -Command 'node'
        $nodeMajor = Get-Phase04MajorVersion $nodeVersion
        if ($nodeMajor -ne $script:Phase04ExpectedCiNodeMajor) {
            $message = "Node $nodeVersion local frente a Node $script:Phase04ExpectedCiNodeMajor de CI. No se bloquea PHP."
            if ($RequireFrontend) { Add-Phase04Check 'frontend-version' 'FAIL' $message } else { Add-Phase04Check 'frontend-version' 'WARN' $message }
        } else {
            Add-Phase04Check 'frontend-version' 'PASS' "$nodeVersion coincide con CI."
        }

        if ($RequireFrontend) {
            if (-not (Test-Path -LiteralPath (Join-Path $root 'node_modules/.package-lock.json') -PathType Leaf)) {
                Add-Phase04Check 'frontend-dependencies' 'FAIL' 'node_modules no está preparado por npm ci.'
            } else {
                $npmList = Invoke-Phase04ReadOnlyCommand -FilePath 'npm' -Arguments @('ls', '--depth=0', '--json')
                if ($npmList.ExitCode -ne 0) { Add-Phase04Check 'frontend-dependencies' 'FAIL' 'npm ls detectó una instalación incompleta.' } else { Add-Phase04Check 'frontend-dependencies' 'PASS' 'Dependencias frontend completas según npm ls.' }
            }
        } else {
            Add-Phase04Check 'frontend-dependencies' 'WARN' 'No se exige frontend en este preflight; use -RequireFrontend para validarlo.'
        }
    }
    Mark-Phase04Timing 'frontend'

    $phpunitPath = Join-Path $root 'phpunit.xml'
    $phpunit = [xml] (Get-Content -LiteralPath $phpunitPath -Raw)
    $phpunitEnv = @{}
    foreach ($node in @($phpunit.phpunit.php.env)) { $phpunitEnv[[string] $node.name] = [string] $node.value }
    $appKeyNode = @($phpunit.phpunit.php.env | Where-Object { $_.name -eq 'APP_KEY' } | Select-Object -First 1)
    $appKeyForced = $null -ne $appKeyNode -and [string] $appKeyNode.force -eq 'true'
    $phpunitSafe = $phpunitEnv['APP_ENV'] -eq 'testing' -and
        $phpunitEnv['DB_CONNECTION'] -eq 'sqlite' -and
        $phpunitEnv['DB_DATABASE'] -eq ':memory:' -and
        $phpunitEnv['APP_KEY'] -eq $script:Phase04SyntheticAppKey -and
        $phpunitEnv['APP_KEY'] -ne '' -and
        $appKeyForced
    if (-not $phpunitSafe) { Add-Phase04Check 'phpunit-isolation' 'FAIL' 'phpunit.xml no conserva APP_ENV/APP_KEY sintética force=true/SQLite aislados.' } else { Add-Phase04Check 'phpunit-isolation' 'PASS' 'APP_ENV=testing, APP_KEY sintética force=true y SQLite en memoria.' }

    $probe = Invoke-Phase04ReadOnlyCommand -FilePath 'php' -Arguments @(Join-Path $scriptRoot 'testing-config-probe.php')
    $probeJson = $null
    try { $probeJson = (($probe.Output -split "`r?`n" | Where-Object { $_ -match '^\{' } | Select-Object -Last 1) | ConvertFrom-Json) } catch { $probeJson = $null }
    if ($probe.ExitCode -ne 0 -or $null -eq $probeJson -or -not [bool] $probeJson.safe) {
        Add-Phase04Check 'effective-laravel-config' 'FAIL' 'La configuración efectiva no es segura o el probe no pudo arrancar.'
    } else {
        Add-Phase04Check 'effective-laravel-config' 'PASS' 'Laravel confirma configuración de testing aislada y flags externos desactivados.'
    }
    Mark-Phase04Timing 'laravel-bootstrap'

    foreach ($directory in @(
        (Join-Path $root 'storage/framework/testing'),
        (Join-Path $root 'bootstrap/cache')
    )) {
        if (-not (Test-Path -LiteralPath $directory -PathType Container)) {
            Add-Phase04Check ('directory-' + $directory) 'FAIL' 'Directorio ausente.'
            continue
        }

        $probeFile = Join-Path $directory ('.phase04-write-test-' + [guid]::NewGuid().ToString('N'))
        try {
            Set-Content -LiteralPath $probeFile -Value 'testing' -Encoding UTF8
            Remove-Item -LiteralPath $probeFile
            Add-Phase04Check ('writable-' + $directory) 'PASS' 'Escritura temporal aislada correcta.'
        } catch {
            Add-Phase04Check ('writable-' + $directory) 'FAIL' 'No se pudo escribir de forma segura.'
        }
    }

    foreach ($dependencyPath in @('vendor', 'node_modules')) {
        $path = Join-Path $root $dependencyPath
        if (-not (Test-Path -LiteralPath $path)) {
            if ($dependencyPath -eq 'vendor') { Add-Phase04Check ('dependency-' + $dependencyPath) 'FAIL' 'Dependencia PHP ausente.' }
            else { Add-Phase04Check ('dependency-' + $dependencyPath) 'WARN' 'Dependencia frontend no instalada; no requerida para PHP.' }
        } elseif (Test-Phase04ReparsePoint $path) {
            Add-Phase04Check ('dependency-' + $dependencyPath) 'FAIL' 'La instalación de dependencias está compartida mediante junction/reparse point.'
        } else {
            Add-Phase04Check ('dependency-' + $dependencyPath) 'PASS' 'Instalación propia del worktree.'
        }
    }

    $defaultCaches = @(Get-ChildItem -LiteralPath (Join-Path $root 'bootstrap/cache') -File -Force -ErrorAction SilentlyContinue | Where-Object { $_.Name -in @('config.php','packages.php','services.php','routes-v7.php') })
    if ($defaultCaches.Count -gt 0) {
        Add-Phase04Check 'default-cache-files' 'WARN' 'Existen caches Laravel por defecto; el launcher usa rutas testing-* aisladas.'
    } else {
        Add-Phase04Check 'default-cache-files' 'PASS' 'No hay caches Laravel por defecto que puedan contaminar el preflight.'
    }
    Mark-Phase04Timing 'filesystem'

    $ciPath = Join-Path $root '.github/workflows/ci.yml'
    $ciText = Get-Content -LiteralPath $ciPath -Raw
    $ciCompatible = $ciText -match 'php-version:\s*["'']?8\.4(?:["'']|\s|$)' -and
        $ciText -match 'node-version:\s*["'']?22(?:\.\d+)*(?:["'']|\s|$)' -and
        $ciText.Contains('pdo_sqlite')
    if (-not $ciCompatible) { Add-Phase04Check 'ci-compatibility' 'FAIL' 'No se pudo confirmar PHP 8.4, Node 22 y SQLite en CI.' } else { Add-Phase04Check 'ci-compatibility' 'PASS' 'CI mantiene PHP 8.4, Node 22 y SQLite/MariaDB/MySQL separados.' }

    $gitDir = (git rev-parse --git-dir).Trim()
    if (-not [IO.Path]::IsPathRooted($gitDir)) { $gitDir = Join-Path $root $gitDir }
    $activity = @(Get-ChildItem -LiteralPath $gitDir -Recurse -Force -ErrorAction SilentlyContinue | Where-Object { -not $_.PSIsContainer -and ($_.Name -like '*.lock' -or $_.Name -in @('MERGE_HEAD','CHERRY_PICK_HEAD','BISECT_LOG')) })
    $operationDirs = @(Get-ChildItem -LiteralPath $gitDir -Force -ErrorAction SilentlyContinue | Where-Object { $_.PSIsContainer -and $_.Name -in @('rebase-merge','rebase-apply','sequencer') })
    if ($activity.Count -gt 0 -or $operationDirs.Count -gt 0) { Add-Phase04Check 'git-state' 'FAIL' 'Hay locks u operaciones Git activas.' } else { Add-Phase04Check 'git-state' 'PASS' 'Sin locks ni operaciones Git activas.' }
    Mark-Phase04Timing 'ci-and-git'

    try {
        Remove-Phase04SyntheticTestingCaches -Root $root
    } catch {
        Add-Phase04Check 'testing-cache-cleanup' 'FAIL' ([string] $_.Exception.Message)
    }

    $timer.Stop()
    $totalSeconds = [Math]::Round($timer.Elapsed.TotalSeconds, 3)
    $phaseSeconds = Get-Phase04PhaseSeconds -TotalSeconds $totalSeconds
    $summary = [ordered] @{
        status = if ($failures.Count -eq 0) { 'READY' } else { 'BLOCKED' }
        root = $root
        head = (git rev-parse HEAD).Trim()
        branch = ('' + (git branch --show-current)).Trim()
        elapsedSeconds = $totalSeconds
        phaseSeconds = $phaseSeconds
        checks = $checks.ToArray()
        failures = $failures.ToArray()
        warnings = $warnings.ToArray()
    }

    if ($Json) {
        $summary | ConvertTo-Json -Depth 8
    } else {
        Write-Host ('PREFLIGHT_STATUS=' + $summary.status)
        Write-Host ('PREFLIGHT_SECONDS=' + $summary.elapsedSeconds)
        Write-Host ('PREFLIGHT_PHASES=' + ($phaseSeconds | ConvertTo-Json -Compress))
        if ($warnings.Count -gt 0) { Write-Host ('PREFLIGHT_WARNINGS=' + $warnings.Count) }
    }

    if ($failures.Count -gt 0) { exit 2 }
    exit 0
} catch {
    $timer.Stop()
    $failure = $PSItem
    $failureMessage = if ($null -ne $failure -and $null -ne $failure.Exception) { [string] $failure.Exception.Message } else { [string] $failure }
    if ($Json) {
        [ordered] @{ status = 'BLOCKED'; elapsedSeconds = [Math]::Round($timer.Elapsed.TotalSeconds, 3); failures = @($failureMessage) } | ConvertTo-Json -Depth 5
    } else {
        [Console]::Error.WriteLine($failureMessage)
    }
    exit 2
}
