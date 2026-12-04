[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$scriptRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
. (Join-Path $scriptRoot 'testing-env.ps1')

$checks = New-Object System.Collections.Generic.List[object]
$temporaryRoot = Join-Path ([IO.Path]::GetTempPath()) ('phase04 infrastructure ' + [guid]::NewGuid().ToString('N'))
$temporaryExternal = Join-Path ([IO.Path]::GetTempPath()) ('phase04 external ' + [guid]::NewGuid().ToString('N'))

function Pass-Phase04Check {
    param([Parameter(Mandatory)][string] $Name)
    $checks.Add([pscustomobject] @{ Name = $Name; Status = 'PASS' })
}

function Skip-Phase04Check {
    param([Parameter(Mandatory)][string] $Name)
    $checks.Add([pscustomobject] @{ Name = $Name; Status = 'SKIP' })
}

function Assert-Phase04Condition {
    param(
        [Parameter(Mandatory)][bool] $Condition,
        [Parameter(Mandatory)][string] $Name
    )

    if (-not $Condition) { throw ('Fallo de infraestructura: ' + $Name) }
    Pass-Phase04Check -Name $Name
}

function Invoke-Phase04Child {
    param(
        [Parameter(Mandatory)][string] $File,
        [string[]] $Arguments = @(),
        [hashtable] $Environment = @{}
    )

    $oldValues = @{}
    foreach ($entry in $Environment.GetEnumerator()) {
        $oldValues[$entry.Key] = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
        [Environment]::SetEnvironmentVariable($entry.Key, [string] $entry.Value, 'Process')
    }
    try {
        $output = @(& pwsh -NoProfile -File $File @Arguments 2>&1)
        return [pscustomobject] @{ ExitCode = $LASTEXITCODE; Output = ($output -join [Environment]::NewLine) }
    } finally {
        foreach ($entry in $oldValues.GetEnumerator()) {
            [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
        }
    }
}

try {
    New-Item -ItemType Directory -Path (Join-Path $temporaryRoot 'storage/framework/testing') -Force | Out-Null
    New-Item -ItemType Directory -Path (Join-Path $temporaryRoot 'storage/logs') -Force | Out-Null
    New-Item -ItemType Directory -Path (Join-Path $temporaryRoot 'bootstrap/cache') -Force | Out-Null
    New-Item -ItemType Directory -Path (Join-Path $temporaryRoot '.codex/testing') -Force | Out-Null
    New-Item -ItemType Directory -Path (Join-Path $temporaryRoot 'vendor') -Force | Out-Null
    New-Item -ItemType Directory -Path (Join-Path $temporaryRoot 'node_modules') -Force | Out-Null
    New-Item -ItemType Directory -Path (Join-Path $temporaryExternal 'outside') -Force | Out-Null

    $actualRoot = Resolve-Phase04Root
    Assert-Phase04Condition -Condition (@(Get-Phase04SecurityFailures -Root $actualRoot).Count -eq 0) -Name 'entorno actual limpio y seguro'
    Assert-Phase04Condition -Condition ((Resolve-Phase04DatabasePath -Root $actualRoot -Database ':memory:').Path -eq ':memory:') -Name 'SQLite en memoria'
    Assert-Phase04Condition -Condition ((Resolve-Phase04DatabasePath -Root $temporaryRoot -Database 'storage/framework/testing/with spaces.sqlite').Path -like '*with spaces.sqlite') -Name 'ruta SQLite con espacios contenida'

    foreach ($invalidDatabase in @(
        'storage/framework/testing/../..\outside.sqlite',
        'storage/framework/testing-evil/outside.sqlite',
        (Join-Path $temporaryExternal 'outside.sqlite'),
        '\\server\share\outside.sqlite',
        'C:outside.sqlite'
    )) {
        $rejected = $false
        try { [void] (Resolve-Phase04DatabasePath -Root $temporaryRoot -Database $invalidDatabase) } catch { $rejected = $true }
        Assert-Phase04Condition -Condition $rejected -Name ('rechazo SQLite: ' + $invalidDatabase)
    }
    New-Item -ItemType Directory -Path (Join-Path $temporaryRoot 'storage/framework/testing/existing.sqlite') -Force | Out-Null
    $directoryRejected = $false
    try { [void] (Resolve-Phase04DatabasePath -Root $temporaryRoot -Database 'storage/framework/testing/existing.sqlite') } catch { $directoryRejected = $true }
    Assert-Phase04Condition -Condition $directoryRejected -Name 'rechazo de directorio como archivo SQLite'

    Set-Content -LiteralPath (Join-Path $temporaryRoot '.env.testing') -Value 'APP_ENV=production' -Encoding UTF8
    Assert-Phase04Condition -Condition (@(Get-Phase04SecurityFailures -Root $temporaryRoot | Where-Object { $_ -match 'Archivo de entorno no autorizado' }).Count -gt 0) -Name 'rechazo de .env.testing'
    Remove-Item -LiteralPath (Join-Path $temporaryRoot '.env.testing') -Force
    Set-Content -LiteralPath (Join-Path $temporaryRoot '.env') -Value 'APP_KEY=base64:production' -Encoding UTF8
    Assert-Phase04Condition -Condition (@(Get-Phase04SecurityFailures -Root $temporaryRoot | Where-Object { $_ -match 'Archivo de entorno no autorizado' }).Count -gt 0) -Name 'rechazo de .env'
    Remove-Item -LiteralPath (Join-Path $temporaryRoot '.env') -Force

    Set-Content -LiteralPath (Join-Path $temporaryRoot 'bootstrap/cache/config.php') -Value '<?php return [];' -Encoding UTF8
    Assert-Phase04Condition -Condition (@(Get-Phase04SecurityFailures -Root $temporaryRoot | Where-Object { $_ -match 'configuración cacheada no verificable' }).Count -gt 0) -Name 'rechazo de caché Laravel no verificable'
    Remove-Item -LiteralPath (Join-Path $temporaryRoot 'bootstrap/cache/config.php') -Force
    Set-Content -LiteralPath (Join-Path $temporaryRoot 'bootstrap/cache/testing-config.php') -Value '<?php return [];' -Encoding UTF8
    Assert-Phase04Condition -Condition (@(Get-Phase04SecurityFailures -Root $temporaryRoot | Where-Object { $_ -match 'testing-config\.php: configuración cacheada no verificable' }).Count -gt 0) -Name 'rechazo de caché testing-config no verificable'
    Remove-Item -LiteralPath (Join-Path $temporaryRoot 'bootstrap/cache/testing-config.php') -Force

    $testRunner = Join-Path $actualRoot 'scripts/run-testing-tests.ps1'
    $junctionCreated = $false
    foreach ($junctionRelativePath in @(
        'vendor/external', 'node_modules/external', 'storage/external',
        'bootstrap/cache/external', '.codex/testing/external',
        'storage/framework/testing/external'
    )) {
        $junctionPath = Join-Path $temporaryRoot $junctionRelativePath
        try {
            New-Item -ItemType Junction -Path $junctionPath -Target (Join-Path $temporaryExternal 'outside') -Force | Out-Null
            $junctionCreated = $true
            Assert-Phase04Condition -Condition (@(Get-Phase04SecurityFailures -Root $temporaryRoot | Where-Object { $_ -match 'reparse_externo_o_no_verificable' }).Count -gt 0) -Name ('rechazo de junction externa: ' + $junctionRelativePath)
            Remove-Item -LiteralPath $junctionPath -Force
        } catch {
            if (-not $junctionCreated) { break }
            throw
        }
    }
    if (-not $junctionCreated) {
        Skip-Phase04Check -Name 'junction externa (privilegio no disponible)'
    } else {
        try {
            New-Item -ItemType Junction -Path (Join-Path $temporaryRoot 'vendor/internal') -Target (Join-Path $temporaryRoot 'storage') -Force | Out-Null
            Assert-Phase04Condition -Condition (@(Get-Phase04SecurityFailures -Root $temporaryRoot | Where-Object { $_ -match 'reparse_externo_o_no_verificable' }).Count -eq 0) -Name 'conservación de junction interna verificable'
        } finally {
            Remove-Item -LiteralPath (Join-Path $temporaryRoot 'vendor/internal') -Force -ErrorAction SilentlyContinue
        }

        $chainOne = Join-Path $actualRoot 'tests/.phase04-chain-one'
        $chainTwo = Join-Path $actualRoot 'tests/.phase04-chain-two'
        try {
            New-Item -ItemType Junction -Path $chainTwo -Target (Join-Path $temporaryExternal 'outside') -Force | Out-Null
            New-Item -ItemType Junction -Path $chainOne -Target $chainTwo -Force | Out-Null
            $chainedTest = Invoke-Phase04Child -File $testRunner -Arguments @('-Runner', 'pest', '-TestFile', 'tests/.phase04-chain-one/synthetic.php', '-NoAnsi')
            Assert-Phase04Condition -Condition ($chainedTest.ExitCode -eq 2) -Name 'runner rechaza cadena de reparse points externa'
        } finally {
            Remove-Item -LiteralPath $chainOne -Force -ErrorAction SilentlyContinue
            Remove-Item -LiteralPath $chainTwo -Force -ErrorAction SilentlyContinue
        }
    }

    try {
        New-Item -ItemType Junction -Path (Join-Path $temporaryRoot 'storage/framework/testing/external-db') -Target (Join-Path $temporaryExternal 'outside') -Force | Out-Null
        $junctionDatabaseRejected = $false
        try { [void] (Resolve-Phase04DatabasePath -Root $temporaryRoot -Database 'storage/framework/testing/external-db/database.sqlite') } catch { $junctionDatabaseRejected = $true }
        Assert-Phase04Condition -Condition $junctionDatabaseRejected -Name 'SQLite bajo junction externa rechazado'
    } catch {
        if ($junctionCreated) { throw }
        Skip-Phase04Check -Name 'SQLite bajo junction externa (privilegio no disponible)'
    } finally {
        Remove-Item -LiteralPath (Join-Path $temporaryRoot 'storage/framework/testing/external-db') -Force -ErrorAction SilentlyContinue
    }

    $preflight = Join-Path $actualRoot 'scripts/test-preflight.ps1'
    $sentinel = Invoke-Phase04Child -File $preflight -Arguments @('-NoDependencyInstall', '-Json') -Environment @{ OPENAI_API_KEY = 'phase04-synthetic-sentinel' }
    Assert-Phase04Condition -Condition ($sentinel.ExitCode -eq 2 -and $sentinel.Output -notmatch 'phase04-synthetic-sentinel') -Name 'credencial heredada fail-fast sin exposición'

    $launcher = Join-Path $actualRoot 'scripts/run-testing-command.ps1'
    $externalDb = Invoke-Phase04Child -File $launcher -Arguments @('-Command', 'php', '-ArgumentsJson', '["artisan","about"]', '-Database', (Join-Path $temporaryExternal 'outside.sqlite'))
    Assert-Phase04Condition -Condition ($externalDb.ExitCode -eq 2) -Name 'launcher rechaza SQLite externa'
    $wrongPhp = Invoke-Phase04Child -File $launcher -Arguments @('-Command', 'C:\Windows\System32\cmd.exe', '-ArgumentsJson', '["artisan","about"]')
    Assert-Phase04Condition -Condition ($wrongPhp.ExitCode -eq 2) -Name 'launcher rechaza ejecutable PHP incorrecto'
    $externalArtisan = Invoke-Phase04Child -File $launcher -Arguments @('-Command', 'php', '-ArgumentsJson', '["C:\Windows\System32\cmd.exe","about"]')
    Assert-Phase04Condition -Condition ($externalArtisan.ExitCode -eq 2) -Name 'launcher rechaza artisan externo'
    $operational = Invoke-Phase04Child -File $launcher -Arguments @('-Command', 'php', '-ArgumentsJson', '["artisan","migrate"]')
    Assert-Phase04Condition -Condition ($operational.ExitCode -eq 2) -Name 'launcher rechaza subcomando operativo'
    $externalArgument = Invoke-Phase04Child -File $launcher -Arguments @('-Command', 'php', '-ArgumentsJson', '["artisan","about","C:\\outside"]')
    Assert-Phase04Condition -Condition ($externalArgument.ExitCode -eq 2) -Name 'launcher rechaza argumentos posicionales externos'

    $focused = Invoke-Phase04Child -File $testRunner -Arguments @('-Runner', 'pest', '-TestFile', 'tests/Unit/MonthlyOperationalPeriodTest.php', '-NoAnsi')
    Assert-Phase04Condition -Condition ($focused.ExitCode -eq 0 -and $focused.Output -match '"tests":2') -Name 'test focalizado mediante Pest seguro'
    $compact = Invoke-Phase04Child -File $testRunner -Arguments @('-Runner', 'pest', '-TestFile', 'tests/Unit/MonthlyOperationalPeriodTest.php', '-ArgumentsJson', '["--compact"]', '-NoAnsi')
    Assert-Phase04Condition -Condition ($compact.ExitCode -eq 0 -and $compact.Output -match '"tests":2') -Name 'opción compacta admitida por Pest'
    $externalTestFile = Invoke-Phase04Child -File $testRunner -Arguments @('-Runner', 'pest', '-TestFile', (Join-Path $temporaryExternal 'outside.php'), '-NoAnsi')
    Assert-Phase04Condition -Condition ($externalTestFile.ExitCode -eq 2) -Name 'runner rechaza archivo de test externo'
    $externalCoverage = Invoke-Phase04Child -File $testRunner -Arguments @('-Runner', 'pest', '-TestFile', 'tests/Unit/MonthlyOperationalPeriodTest.php', '-ArgumentsJson', '["--coverage-html=C:\\outside"]', '-NoAnsi')
    Assert-Phase04Condition -Condition ($externalCoverage.ExitCode -eq 2) -Name 'runner rechaza destino de cobertura externo'
    $phpunitParallel = Invoke-Phase04Child -File $testRunner -Arguments @('-Runner', 'phpunit', '-TestFile', 'tests/Unit/MonthlyOperationalPeriodTest.php', '-Parallel', '-NoAnsi')
    Assert-Phase04Condition -Condition ($phpunitParallel.ExitCode -eq 2) -Name 'runner bloquea paralelo no compatible con PHPUnit'
    $noMatch = Invoke-Phase04Child -File $testRunner -Arguments @('-Runner', 'artisan', '-TestFile', 'tests/Unit/MonthlyOperationalPeriodTest.php', '-Filter', 'phase04_no_match_synthetic', '-NoAnsi')
    Assert-Phase04Condition -Condition ($noMatch.ExitCode -ne 0 -and $noMatch.Output -match '"tests":0') -Name 'filtro sin coincidencias no acredita ejecución'
    $statePath = Join-Path $actualRoot '.codex/testing/setup-state.json'
    $stateBackup = Get-Content -LiteralPath $statePath -Raw
    try {
        $staleFrontendState = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json
        $staleFrontendState.packageLockSha256 = 'phase04-stale-package-lock'
        $staleFrontendState.frontendInstallSucceeded = $false
        $staleFrontendState.frontendPrepared = $false
        $staleFrontendState | ConvertTo-Json -Depth 8 | Set-Content -LiteralPath $statePath -Encoding UTF8
        $phpOnlyPreflight = Invoke-Phase04Child -File $preflight -Arguments @('-NoDependencyInstall', '-Json')
        Assert-Phase04Condition -Condition ($phpOnlyPreflight.Output -match '"Name"\s*:\s*"setup-provenance"\s*,\s*"Status"\s*:\s*"PASS"' -and $phpOnlyPreflight.Output -match '"Name"\s*:\s*"frontend-provenance"\s*,\s*"Status"\s*:\s*"WARN"') -Name 'PHP independiente de lockfile frontend desactualizado'

        $staleFrontendPreflight = Invoke-Phase04Child -File $preflight -Arguments @('-NoDependencyInstall', '-RequireFrontend', '-Json')
        Assert-Phase04Condition -Condition ($staleFrontendPreflight.ExitCode -eq 2 -and $staleFrontendPreflight.Output -match '"Name"\s*:\s*"frontend-provenance"\s*,\s*"Status"\s*:\s*"FAIL"') -Name 'frontend desactualizado bloquea RequireFrontend'

        $staleFrontendState.composerInstallSucceeded = $false
        $staleFrontendState | ConvertTo-Json -Depth 8 | Set-Content -LiteralPath $statePath -Encoding UTF8
        $incompletePhpPreflight = Invoke-Phase04Child -File $preflight -Arguments @('-NoDependencyInstall', '-Json')
        Assert-Phase04Condition -Condition ($incompletePhpPreflight.ExitCode -eq 2 -and $incompletePhpPreflight.Output -match '"Name"\s*:\s*"setup-provenance"\s*,\s*"Status"\s*:\s*"FAIL"') -Name 'estado PHP incompleto no se acredita'
    } finally {
        Set-Content -LiteralPath $statePath -Value $stateBackup -NoNewline -Encoding UTF8
    }
    $stateHashBeforeBlock = Get-Phase04FileHash -Path $statePath
    $unauthorizedEnvPath = Join-Path $actualRoot '.env.testing'
    if (Test-Path -LiteralPath $unauthorizedEnvPath) {
        Skip-Phase04Check -Name 'bloqueo sin efectos secundarios (.env.testing ya existente)'
    } else {
        Set-Content -LiteralPath $unauthorizedEnvPath -Value 'APP_ENV=production' -Encoding UTF8
        try {
            $blockedSetup = Invoke-Phase04Child -File (Join-Path $actualRoot 'scripts/setup-worktree.ps1') -Arguments @('-SkipPreflight')
        } finally {
            Remove-Item -LiteralPath $unauthorizedEnvPath -Force -ErrorAction SilentlyContinue
        }
        $stateHashAfterBlock = Get-Phase04FileHash -Path $statePath
        Assert-Phase04Condition -Condition ($blockedSetup.ExitCode -eq 1 -and $blockedSetup.Output -notmatch 'SETUP_OK' -and $stateHashBeforeBlock -eq $stateHashAfterBlock) -Name 'bloqueo de seguridad sin efectos secundarios'
    }

    $repeatSetup = Invoke-Phase04Child -File (Join-Path $actualRoot 'scripts/setup-worktree.ps1') -Arguments @('-SkipPreflight')
    Assert-Phase04Condition -Condition ($repeatSetup.ExitCode -eq 0 -and $repeatSetup.Output -match 'SETUP_OK') -Name 'setup repetido idempotente (primera ejecución)'
    $repeatSetupSecond = Invoke-Phase04Child -File (Join-Path $actualRoot 'scripts/setup-worktree.ps1') -Arguments @('-SkipPreflight')
    Assert-Phase04Condition -Condition ($repeatSetupSecond.ExitCode -eq 0 -and $repeatSetupSecond.Output -match 'SETUP_OK') -Name 'setup repetido idempotente (segunda ejecución)'

    $directArrayOutput = @(& $launcher -Command php -Arguments @('artisan', 'about', '--no-ansi') 2>&1)
    $directArrayExit = $LASTEXITCODE
    Assert-Phase04Condition -Condition ($directArrayExit -eq 0 -and ($directArrayOutput -join [Environment]::NewLine) -match 'Environment') -Name 'array PowerShell directo preservado'

    Assert-Phase04Condition -Condition (
        [Environment]::GetEnvironmentVariable('APP_ENV', 'Process') -eq 'testing' -and
        [Environment]::GetEnvironmentVariable('APP_KEY', 'Process') -eq $script:Phase04SyntheticAppKey -and
        [Environment]::GetEnvironmentVariable('DB_CONNECTION', 'Process') -eq 'sqlite' -and
        [Environment]::GetEnvironmentVariable('DB_DATABASE', 'Process') -eq ':memory:') -Name 'APP_KEY y entorno sintéticos efectivos'

    $passCount = @($checks | Where-Object Status -eq 'PASS').Count
    $skipCount = @($checks | Where-Object Status -eq 'SKIP').Count
    [pscustomobject] @{ status = 'READY'; passed = $passCount; skipped = $skipCount; checks = $checks.ToArray() } | ConvertTo-Json -Depth 6
    exit 0
} catch {
    [Console]::Error.WriteLine([string] $_.Exception.Message)
    [pscustomobject] @{ status = 'BLOCKED'; checks = $checks.ToArray() } | ConvertTo-Json -Depth 6
    exit 2
} finally {
    if (Test-Path -LiteralPath $temporaryRoot) { Remove-Item -LiteralPath $temporaryRoot -Recurse -Force -ErrorAction SilentlyContinue }
    if (Test-Path -LiteralPath $temporaryExternal) { Remove-Item -LiteralPath $temporaryExternal -Recurse -Force -ErrorAction SilentlyContinue }
}
