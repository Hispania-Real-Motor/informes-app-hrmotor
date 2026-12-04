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

    try { $parsed = ConvertFrom-Json -InputObject $Json } catch { throw 'ArgumentsJson no contiene JSON válido.' }
    if ($null -eq $parsed) { return @() }

    $values = @($parsed)
    if (@($values | Where-Object { $_ -isnot [string] }).Count -gt 0) {
        throw 'ArgumentsJson debe contener únicamente cadenas.'
    }

    return @($values | ForEach-Object { [string] $_ })
}

function Assert-Phase04TestArguments {
    param([string[]] $Arguments = @())

    $forbiddenPrefixes = @(
        '--configuration', '-c', '--prepend', '--bootstrap', '--php-ini', '--ini',
        '--no-php-ini', '--define', '-d', '-r', '-R', '-f', '-S',
        '--env', '--process-isolation', '--coverage', '--log-junit', '--testdox-html',
        '--testdox-text', '--teamcity'
    )
    foreach ($argument in $Arguments) {
        $text = [string] $argument
        if (-not $text.StartsWith('-')) {
            throw 'Los archivos de test deben indicarse con -TestFile o -Suite; no se aceptan rutas posicionales.'
        }
        if ($forbiddenPrefixes -contains $text -or
            @($forbiddenPrefixes | Where-Object { $text.StartsWith($_ + '=', [StringComparison]::OrdinalIgnoreCase) }).Count -gt 0 -or
            ($text -match '^--env=' -and $text -ine '--env=testing')) {
            throw 'Los argumentos del runner no pueden sustituir el entorno, bootstrap ni destinos de salida.'
        }
    }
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
    Assert-Phase04TestArguments -Arguments $rawArguments

    $testArguments = New-Object System.Collections.Generic.List[string]
    foreach ($argument in $rawArguments) { [void] $testArguments.Add($argument) }
    if ($Suite -ne 'All') { [void] $testArguments.Add((Join-Path $root ('tests/' + $Suite))) }
    if (-not [string]::IsNullOrWhiteSpace($TestFile)) {
        $testFileValidation = Test-Phase04SafePath -Root $root -Path $TestFile -ExpectedType File
        if (-not $testFileValidation.Safe -or -not $testFileValidation.Exists) {
            throw 'El archivo de test debe existir dentro del worktree y ser regular.'
        }
        [void] $testArguments.Add($testFileValidation.Path)
    }
    if (-not [string]::IsNullOrWhiteSpace($Filter)) {
        if ($Filter.Contains("`r") -or $Filter.Contains("`n")) { throw 'El filtro contiene saltos de línea no permitidos.' }
        [void] $testArguments.Add('--filter=' + $Filter)
    }
    if ($Parallel) {
        [void] $testArguments.Add('--parallel')
        if ($Processes -gt 0) { [void] $testArguments.Add('--processes=' + $Processes) }
    } elseif ($Processes -gt 0) {
        throw 'Processes requiere -Parallel.'
    }
    if ($NoAnsi) {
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

    & $phpPath @runnerArguments
    exit $LASTEXITCODE
} catch {
    [Console]::Error.WriteLine([string] $_.Exception.Message)
    exit 2
}
