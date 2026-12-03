[CmdletBinding()]
param(
    [switch] $IncludeFrontend,
    [switch] $SkipPreflight
)

$ErrorActionPreference = 'Stop'
$scriptRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
. (Join-Path $scriptRoot 'testing-env.ps1')

$totalTimer = [Diagnostics.Stopwatch]::StartNew()
$phaseTimes = [ordered] @{}

function Invoke-Phase04Command {
    param(
        [Parameter(Mandatory)][string] $FilePath,
        [string[]] $Arguments = @(),
        [Parameter(Mandatory)][string] $Label
    )

    $timer = [Diagnostics.Stopwatch]::StartNew()
    $previousErrorAction = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'

    try {
        $output = @(& $FilePath @Arguments 2>&1)
        $exitCode = $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $previousErrorAction
    }

    $timer.Stop()
    $phaseTimes[$Label] = [Math]::Round($timer.Elapsed.TotalSeconds, 3)

    foreach ($line in $output) {
        Write-Host ([string] $line)
    }

    if ($exitCode -ne 0) {
        throw "$Label terminó con código $exitCode."
    }
}

try {
    $root = Resolve-Phase04Root
    Set-Location -LiteralPath $root

    if (Test-Path -LiteralPath (Join-Path $root '.env') -PathType Leaf) {
        throw 'Se encontró .env. El setup no continúa para evitar reutilizar configuración o secretos locales.'
    }

    $trackedChanges = @(git status --porcelain=v1 --untracked-files=no)
    $allowedPhase04TrackedPaths = @(
        'AGENTS.md',
        'docs/ai/DECISIONS.md',
        'docs/ai/HANDOFF.md',
        'docs/ai/PROJECT_CONTEXT.md'
    )
    $unexpectedTrackedChanges = @(
        $trackedChanges |
            ForEach-Object { $_.Substring([Math]::Min(3, $_.Length)).Trim().Trim('"') } |
            Where-Object { $_ -notin $allowedPhase04TrackedPaths }
    )
    if ($unexpectedTrackedChanges.Count -gt 0) {
        throw ('El worktree contiene cambios tracked fuera del alcance permitido; el setup no los sobrescribe: ' + ($unexpectedTrackedChanges -join ', '))
    }

    $environment = Set-Phase04TestingEnvironment -Root $root
    if ($environment.InheritedDangerousNames.Count -gt 0) {
        throw ('El proceso heredó variables sensibles: ' + ($environment.InheritedDangerousNames -join ', ') + '.')
    }

    $requiredTools = @('php', 'composer', 'git')
    foreach ($toolName in $requiredTools) {
        if ($null -eq (Get-Phase04Tool $toolName)) {
            throw "Herramienta requerida ausente: $toolName."
        }
    }

    $phpVersion = Get-Phase04Version -Command 'php' -Arguments @('-r', 'echo PHP_VERSION;')
    $phpMatch = [regex]::Match($phpVersion, '^([0-9]+)\.([0-9]+)')
    if (-not $phpMatch.Success -or [int] $phpMatch.Groups[1].Value -lt 8 -or ([int] $phpMatch.Groups[1].Value -eq 8 -and [int] $phpMatch.Groups[2].Value -lt 3)) {
        throw "PHP incompatible: $phpVersion. Se requiere PHP ^8.3."
    }

    $composerVersion = Get-Phase04Version -Command 'composer'
    $gitVersion = Get-Phase04Version -Command 'git'
    $nodeVersion = if ($null -ne (Get-Phase04Tool 'node')) { Get-Phase04Version -Command 'node' } else { '' }
    $npmVersion = if ($null -ne (Get-Phase04Tool 'npm')) { Get-Phase04Version -Command 'npm' } else { '' }

    $composerLock = Join-Path $root 'composer.lock'
    $packageLock = Join-Path $root 'package-lock.json'
    $composerHashBefore = Get-Phase04FileHash $composerLock
    $packageHashBefore = Get-Phase04FileHash $packageLock
    if ([string]::IsNullOrWhiteSpace($composerHashBefore) -or [string]::IsNullOrWhiteSpace($packageHashBefore)) {
        throw 'Falta composer.lock o package-lock.json; no se puede preparar con lockfiles.'
    }

    foreach ($directory in @(
        (Join-Path $root 'storage/framework/testing'),
        (Join-Path $root 'storage/logs'),
        (Join-Path $root 'bootstrap/cache'),
        (Join-Path $root '.codex/testing')
    )) {
        New-Item -ItemType Directory -Path $directory -Force | Out-Null
    }

    $statePath = Join-Path $root '.codex/testing/setup-state.json'
    $state = $null
    if (Test-Path -LiteralPath $statePath -PathType Leaf) {
        try { $state = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json } catch { $state = $null }
    }

    $stateMatches = $null -ne $state -and
        [string] $state.composerLockSha256 -eq $composerHashBefore -and
        [string] $state.packageLockSha256 -eq $packageHashBefore -and
        [string] $state.phpVersion -eq $phpVersion -and
        [string] $state.composerVersion -eq $composerVersion -and
        [bool] $state.composerInstallSucceeded -and
        (Test-Path -LiteralPath (Join-Path $root 'vendor/autoload.php') -PathType Leaf)

    if ($stateMatches) {
        Write-Host 'Composer: instalación vigente según lockfile, versión y estado guardado; no se reinstala.'
        Invoke-Phase04Command -FilePath 'composer' -Arguments @('check-platform-reqs', '--no-interaction') -Label 'composerPlatform'
        $phaseTimes['composer'] = 0
    } else {
        Invoke-Phase04Command -FilePath 'composer' -Arguments @('install', '--no-interaction', '--no-progress', '--prefer-dist') -Label 'composer'
        Invoke-Phase04Command -FilePath 'composer' -Arguments @('check-platform-reqs', '--no-interaction') -Label 'composerPlatform'
    }

    if ($IncludeFrontend) {
        if ($null -eq (Get-Phase04Tool 'node') -or $null -eq (Get-Phase04Tool 'npm')) {
            throw 'Se solicitó frontend, pero Node.js o npm no están disponibles.'
        }

        $nodeMajorMatch = [regex]::Match($nodeVersion, '^v?([0-9]+)')
        if (-not $nodeMajorMatch.Success -or [int] $nodeMajorMatch.Groups[1].Value -ne $script:Phase04ExpectedCiNodeMajor) {
            throw "Node.js local ($nodeVersion) no coincide con Node.js $script:Phase04ExpectedCiNodeMajor de CI. No se instala un gestor global; use Node 22 y repita con -IncludeFrontend."
        }

        $packageStateMatches = $null -ne $state -and
            [string] $state.packageLockSha256 -eq $packageHashBefore -and
            [string] $state.nodeVersion -eq $nodeVersion -and
            [bool] $state.frontendInstallSucceeded -and
            (Test-Path -LiteralPath (Join-Path $root 'node_modules/.package-lock.json') -PathType Leaf)

        if ($packageStateMatches) {
            Write-Host 'Frontend: instalación vigente según package-lock y versión de Node; no se reinstala.'
            $phaseTimes['npm'] = 0
        } else {
            Invoke-Phase04Command -FilePath 'npm' -Arguments @('ci', '--ignore-scripts') -Label 'npm'
        }
    } else {
        Write-Host 'Frontend: omitido. Use -IncludeFrontend con Node 22 para preparar dependencias comparables con CI.'
        $phaseTimes['npm'] = 0
    }

    $frontendInstallSucceededForState = [bool] $IncludeFrontend
    if (-not $IncludeFrontend -and $null -ne $state -and
        [bool] $state.frontendInstallSucceeded -and
        [string] $state.nodeVersion -eq $nodeVersion -and
        (Test-Path -LiteralPath (Join-Path $root 'node_modules/.package-lock.json') -PathType Leaf)) {
        $frontendInstallSucceededForState = $true
    }

    if ((Get-Phase04FileHash $composerLock) -ne $composerHashBefore) {
        throw 'composer.lock cambió durante setup; se detiene la preparación.'
    }
    if ((Get-Phase04FileHash $packageLock) -ne $packageHashBefore) {
        throw 'package-lock.json cambió durante setup; se detiene la preparación.'
    }

    if (-not (Test-Path -LiteralPath (Join-Path $root 'vendor/autoload.php') -PathType Leaf)) {
        throw 'vendor/autoload.php no está disponible tras Composer.'
    }

    if (-not $SkipPreflight) {
        $provisionalState = [ordered] @{
            schema = 1
            projectRoot = $root
            head = (git rev-parse HEAD).Trim()
            branch = ('' + (git branch --show-current)).Trim()
            phpVersion = $phpVersion
            composerVersion = $composerVersion
            nodeVersion = $nodeVersion
            npmVersion = $npmVersion
            composerLockSha256 = $composerHashBefore
            packageLockSha256 = $packageHashBefore
            composerInstallSucceeded = $true
            frontendInstallSucceeded = $frontendInstallSucceededForState
            frontendPrepared = $frontendInstallSucceededForState
            generatedAt = (Get-Date).ToString('o')
            phaseSeconds = $phaseTimes
        }
        $provisionalState | ConvertTo-Json -Depth 6 | Set-Content -LiteralPath $statePath -Encoding UTF8
        $preflight = Join-Path $scriptRoot 'test-preflight.ps1'
        Invoke-Phase04Command -FilePath 'pwsh' -Arguments @('-NoProfile', '-File', $preflight, '-NoDependencyInstall') -Label 'preflight'
    }

    $totalTimer.Stop()
    $phaseTimes['total'] = [Math]::Round($totalTimer.Elapsed.TotalSeconds, 3)

    $finalState = [ordered] @{
        schema = 1
        projectRoot = $root
        head = (git rev-parse HEAD).Trim()
        branch = ('' + (git branch --show-current)).Trim()
        phpVersion = $phpVersion
        composerVersion = $composerVersion
        nodeVersion = $nodeVersion
        npmVersion = $npmVersion
        composerLockSha256 = $composerHashBefore
        packageLockSha256 = $packageHashBefore
        composerInstallSucceeded = $true
        frontendInstallSucceeded = $frontendInstallSucceededForState
        frontendPrepared = $frontendInstallSucceededForState
        generatedAt = (Get-Date).ToString('o')
        phaseSeconds = $phaseTimes
    }
    $finalState | ConvertTo-Json -Depth 6 | Set-Content -LiteralPath $statePath -Encoding UTF8

    Write-Host ('SETUP_OK root=' + $root)
    Write-Host ('SETUP_HEAD=' + $finalState.head)
    Write-Host ('SETUP_SECONDS=' + ($phaseTimes | ConvertTo-Json -Compress))
    exit 0
} catch {
    $failure = $PSItem
    $failureText = [string] $failure
    $failureStack = if ($null -ne $failure) { [string] $failure.ScriptStackTrace } else { '' }
    Write-Host ('SETUP_EXCEPTION=' + $failureText)
    if (-not [string]::IsNullOrWhiteSpace($failureStack)) { Write-Host ('SETUP_EXCEPTION_STACK=' + $failureStack) }
    Write-Host 'SETUP_FAILED'
    exit 1
}
