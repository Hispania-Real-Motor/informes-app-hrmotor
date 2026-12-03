[CmdletBinding()]
param(
    [Parameter(Mandatory)][string] $Command,
    [string[]] $Arguments = @(),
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

    $commandLeaf = [IO.Path]::GetFileName($Command).ToLowerInvariant()
    if ($commandLeaf -notin @('php', 'php.exe')) {
        throw 'El launcher solo permite ejecutar PHP mediante php artisan; no acepta ejecutables arbitrarios.'
    }

    if ($Arguments.Count -eq 0 -or [IO.Path]::GetFileName(([string] $Arguments[0]).Trim('"')) -ne 'artisan') {
        throw 'El launcher requiere que el primer argumento sea artisan.'
    }

    $forbiddenPhpOrBootstrapOptions = @(
        '-d', '-r', '-R', '-f', '-S', '--ini', '--no-php-ini', '--define',
        '--configuration', '-c', '--prepend', '--bootstrap', '--php-ini'
    )
    $unsafeArguments = @(
        $Arguments | Where-Object {
            $argument = [string] $_
            $isForbiddenPhpOrBootstrapOption = $forbiddenPhpOrBootstrapOptions -contains $argument -or
                @($forbiddenPhpOrBootstrapOptions | Where-Object { $argument.StartsWith($_ + '=', [StringComparison]::OrdinalIgnoreCase) }).Count -gt 0
            $isForbiddenPhpOrBootstrapOption -or
                $argument -match '^--env(?:=|$)' -and $argument -ne '--env=testing'
        }
    )
    if ($unsafeArguments.Count -gt 0) {
        throw ('Argumentos no permitidos para el launcher aislado: ' + ($unsafeArguments -join ', ') + '.')
    }

    if ($null -eq (Get-Phase04Tool $Command)) {
        throw "Herramienta no disponible: $Command."
    }

    & $Command @Arguments
    exit $LASTEXITCODE
} catch {
    [Console]::Error.WriteLine([string] $_.Exception.Message)
    exit 2
}
