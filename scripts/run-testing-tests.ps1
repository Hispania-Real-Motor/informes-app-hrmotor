[CmdletBinding()]
param(
    [ValidateSet('artisan', 'pest', 'phpunit')]
    [string] $Runner = 'artisan',
    [ValidateSet('All', 'Unit', 'Feature')]
    [string] $Suite = 'All',
    [string] $TestFile = '',
    [string] $Filter = '',
    [string] $ArgumentsJson = '[]',
    [switch] $Parallel,
    [ValidateRange(0, 64)]
    [int] $Processes = 0,
    [switch] $NoAnsi,
    [string] $Database = ':memory:'
)

$ErrorActionPreference = 'Stop'
$scriptRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
. (Join-Path $scriptRoot 'testing-env.ps1')

function ConvertTo-Phase04ArgumentArray {
    param([Parameter(Mandatory)][string] $Json)

    try { $parsed = ConvertFrom-Json -InputObject $Json -NoEnumerate } catch { throw 'ArgumentsJson no contiene JSON válido.' }
    if ($null -eq $parsed) { return @() }
    if ($parsed -isnot [System.Array]) {
        throw 'ArgumentsJson debe contener un array JSON.'
    }

    $values = @($parsed)
    if (@($values | Where-Object { $_ -isnot [string] }).Count -gt 0) {
        throw 'ArgumentsJson debe contener únicamente cadenas.'
    }

    return @($values | ForEach-Object { [string] $_ })
}

function Assert-Phase04TestArguments {
    param(
        [Parameter(Mandatory)][ValidateSet('artisan', 'pest', 'phpunit')][string] $Runner,
        [string[]] $Arguments = @()
    )

    # Keep this list deliberately positive. Any option not listed here is
    # rejected, including PHP interpreter switches and output paths that could
    # write outside the worktree. Values are inline (name=value) so a separate
    # positional token can never be mistaken for a safe destination.
    $allowedPatterns = @(
        '^--(?:no-)?ansi$', '^--colors=(?:never|always|auto)$', '^-v{1,3}$',
        '^--filter=[^\r\n]+$', '^--testsuite=[^\r\n]+$',
        '^--(?:exclude-)?group=[^\r\n]+$', '^--testdox-group=[^\r\n]+$',
        '^--(?:list-tests|list-groups)$', '^--(?:debug|profile|compact)$',
        '^--testdox$', '^--bail$', '^--stop-on-(?:failure|error|defect)$',
        '^--fail-on-(?:risk|risky|warning|deprecation)$',
        '^--(?:dont|do-not)-report-useless-tests$', '^--(?:no-)?coverage$',
        '^--coverage-text$', '^--min=[0-9]+(?:\.[0-9]+)?$',
        '^--no-interaction$'
    )
    if ($Runner -eq 'artisan') {
        $allowedPatterns += @('^--without-tty$', '^--env=testing$', '^--recreate-databases$', '^--drop-databases$')
    }
    if ($Runner -in @('artisan', 'pest')) {
        $allowedPatterns += @('^--parallel$', '^--processes=[1-9][0-9]*$')
    }

    $hasParallel = $false
    $processArgument = $null
    foreach ($argument in $Arguments) {
        $text = [string] $argument
        if (-not $text.StartsWith('-')) {
            throw 'Los archivos de test deben indicarse con -TestFile o -Suite; no se aceptan rutas posicionales.'
        }
        if ($text.Contains("`r") -or $text.Contains("`n")) {
            throw 'Los argumentos del runner no pueden contener saltos de línea.'
        }
        if (@($allowedPatterns | Where-Object { $text -match $_ }).Count -eq 0) {
            throw ("Opción no permitida para el runner {0}: {1}" -f $Runner, $text)
        }
        if ($text -eq '--parallel') { $hasParallel = $true }
        if ($text -match '^--processes=') { $processArgument = $text }
    }

    if ($Runner -eq 'phpunit' -and ($hasParallel -or $null -ne $processArgument)) {
        throw 'PHPUnit no admite la ejecución paralela mediante este runner; use artisan o pest.'
    }
    if ($null -ne $processArgument -and -not $hasParallel) {
        throw '--processes requiere --parallel.'
    }

    return [pscustomobject] @{ HasParallel = $hasParallel; ProcessArgument = $processArgument }
}

try {
    $root = Resolve-Phase04Root
    Set-Location -LiteralPath $root
    $securityFailures = @(Get-Phase04SecurityFailures -Root $root)
    if ($securityFailures.Count -gt 0) {
        throw ('Bloqueo de seguridad previo: ' + ($securityFailures -join ' | '))
    }

    $environment = Set-Phase04TestingEnvironment -Root $root -Database $Database
    if ($environment.InheritedDangerousNames.Count -gt 0) {
        throw 'El proceso heredó variables sensibles; se detiene antes del runner.'
    }

    $rawArguments = ConvertTo-Phase04ArgumentArray -Json $ArgumentsJson
    $argumentValidation = Assert-Phase04TestArguments -Runner $Runner -Arguments $rawArguments

    $testArguments = New-Object System.Collections.Generic.List[string]
    foreach ($argument in $rawArguments) { [void] $testArguments.Add($argument) }
    if ($Suite -ne 'All') {
        $suiteValidation = Test-Phase04SafePath -Root $root -Path ('tests/' + $Suite) -ExpectedType Directory
        if (-not $suiteValidation.Safe -or -not $suiteValidation.Exists) {
            throw 'El directorio de suite debe existir dentro del worktree y ser regular.'
        }
        [void] $testArguments.Add($suiteValidation.Path)
    }
    if (-not [string]::IsNullOrWhiteSpace($TestFile)) {
        $testFileValidation = Test-Phase04SafePath -Root $root -Path $TestFile -ExpectedType File
        $testsRoot = Test-Phase04SafePath -Root $root -Path 'tests' -ExpectedType Directory
        if (-not $testsRoot.Safe -or -not $testsRoot.Exists -or
            -not $testFileValidation.Safe -or -not $testFileValidation.Exists -or
            -not (Test-Phase04PathContained -Root $testsRoot.Path -Path $testFileValidation.Path)) {
            throw 'El archivo de test debe existir dentro del worktree y ser regular.'
        }
        [void] $testArguments.Add($testFileValidation.Path)
    }
    if (-not [string]::IsNullOrWhiteSpace($Filter)) {
        if ($Filter.Contains("`r") -or $Filter.Contains("`n")) { throw 'El filtro contiene saltos de línea no permitidos.' }
        [void] $testArguments.Add('--filter=' + $Filter)
    }
    if ($Parallel -and $Runner -eq 'phpunit') {
        throw 'PHPUnit no admite la ejecución paralela mediante este runner; use artisan o pest.'
    }
    if ($Parallel -and -not $argumentValidation.HasParallel) {
        [void] $testArguments.Add('--parallel')
    }
    if ($Processes -gt 0 -and $null -ne $argumentValidation.ProcessArgument) {
        throw 'Use -Processes o --processes, no ambos.'
    }
    if ($Processes -gt 0 -and -not ($Parallel -or $argumentValidation.HasParallel)) {
        throw 'Processes requiere -Parallel.'
    }
    if ($Processes -gt 0) {
        [void] $testArguments.Add('--processes=' + $Processes)
    }
    if ($NoAnsi -and @($rawArguments | Where-Object { $_ -in @('--no-ansi', '--colors=never') }).Count -eq 0) {
        [void] $testArguments.Add($(if ($Runner -eq 'artisan') { '--no-ansi' } else { '--colors=never' }))
    }

    $phpPath = Resolve-Phase04PhpExecutable -RequestedCommand 'php'
    if ($Runner -eq 'artisan') {
        $artisanPath = Resolve-Phase04ArtisanPath -Root $root -ProvidedPath 'artisan'
        $runnerArguments = @($artisanPath, 'test') + @($testArguments)
    } else {
        $runnerRelativePath = if ($Runner -eq 'pest') { 'vendor/bin/pest' } else { 'vendor/bin/phpunit' }
        $runnerValidation = Test-Phase04SafePath -Root $root -Path $runnerRelativePath -ExpectedType File
        if (-not $runnerValidation.Safe -or -not $runnerValidation.Exists) {
            throw "El runner $Runner no está instalado como archivo propio del worktree."
        }
        $runnerArguments = @($runnerValidation.Path) + @($testArguments)
    }

    $runnerExitCode = 1
    try {
        & $phpPath @runnerArguments
        $runnerExitCode = $LASTEXITCODE
    } finally {
        Remove-Phase04SyntheticTestingCaches -Root $root
    }
    exit $runnerExitCode
} catch {
    [Console]::Error.WriteLine([string] $_.Exception.Message)
    exit 2
}
