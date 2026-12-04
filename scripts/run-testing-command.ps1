[CmdletBinding()]
param(
    [Parameter(Mandatory)][string] $Command,
    [string[]] $Arguments = @(),
    [string] $ArgumentsJson = '',
    [string] $Database = ':memory:'
)

$ErrorActionPreference = 'Stop'
$scriptRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
. (Join-Path $scriptRoot 'testing-env.ps1')

try {
    $root = Resolve-Phase04Root
    Set-Location -LiteralPath $root

    if (Test-Path -LiteralPath (Join-Path $root '.env') -PathType Leaf) {
        throw 'Se encontró .env. El launcher no ejecuta comandos sobre configuración no verificada.'
    }

    $environment = Set-Phase04TestingEnvironment -Root $root -Database $Database
    if ($environment.InheritedDangerousNames.Count -gt 0) {
        throw ('El proceso heredó variables sensibles: ' + ($environment.InheritedDangerousNames -join ', ') + '.')
    }

    if (-not [string]::IsNullOrWhiteSpace($ArgumentsJson)) {
        if ($Arguments.Count -gt 0) {
            throw 'Use Arguments o ArgumentsJson, no ambos.'
        }
        try { $parsedArguments = ConvertFrom-Json -InputObject $ArgumentsJson } catch { throw 'ArgumentsJson no contiene JSON válido.' }
        $Arguments = @($parsedArguments | ForEach-Object { if ($_ -isnot [string]) { throw 'ArgumentsJson debe contener únicamente cadenas.' }; [string] $_ })
    }

    $phpPath = Resolve-Phase04PhpExecutable -RequestedCommand $Command
    $subcommand = Assert-Phase04ArtisanArguments -Root $root -Arguments $Arguments
    $artisanPath = Resolve-Phase04ArtisanPath -Root $root -ProvidedPath ([string] $Arguments[0])
    $safeArguments = @($Arguments)
    $safeArguments[0] = $artisanPath

    $commandExitCode = 1
    try {
        & $phpPath @safeArguments
        $commandExitCode = $LASTEXITCODE
    } finally {
        Remove-Phase04SyntheticTestingCaches -Root $root
    }
    exit $commandExitCode
} catch {
    [Console]::Error.WriteLine([string] $_.Exception.Message)
    exit 2
}
