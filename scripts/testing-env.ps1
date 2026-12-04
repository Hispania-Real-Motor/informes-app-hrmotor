Set-StrictMode -Version Latest

$script:Phase04SyntheticAppKey = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='
$script:Phase04ExpectedProjectName = 'informes-app-hrmotor'
$script:Phase04ExpectedRemoteSuffix = 'Hispania-Real-Motor/informes-app-hrmotor'
$script:Phase04ExpectedCiNodeMajor = 22
$script:Phase04DangerousEnvironmentNames = @(
    'SALESFORCE_CLIENT_ID', 'SALESFORCE_CLIENT_SECRET', 'SALESFORCE_REFRESH_TOKEN',
    'SALESFORCE_REDIRECT_URI', 'SALESFORCE_SCOPE', 'SALESFORCE_TOKEN_URL',
    'SALESFORCE_AUTHORIZE_URL',
    'META_ACCESS_TOKEN', 'META_AD_ACCOUNT_IDS', 'META_APP_ID', 'META_APP_SECRET',
    'GOOGLE_ADS_DEVELOPER_TOKEN', 'GOOGLE_ADS_CLIENT_ID',
    'GOOGLE_ADS_CLIENT_SECRET', 'GOOGLE_ADS_REFRESH_TOKEN', 'GOOGLE_ADS_CUSTOMER_IDS',
    'GOOGLE_ADS_LOGIN_CUSTOMER_ID', 'GOOGLE_SEARCH_CONSOLE_CLIENT_ID',
    'GOOGLE_SEARCH_CONSOLE_CLIENT_SECRET', 'GOOGLE_SEARCH_CONSOLE_REFRESH_TOKEN',
    'GOOGLE_SEARCH_CONSOLE_PROPERTY', 'GOOGLE_ANALYTICS_CLIENT_ID',
    'GOOGLE_ANALYTICS_CLIENT_SECRET', 'GOOGLE_ANALYTICS_REFRESH_TOKEN',
    'GOOGLE_ANALYTICS_PROPERTY_ID', 'OPENAI_API_KEY', 'SISTRIX_API_KEY',
    'POSTMARK_API_KEY', 'RESEND_API_KEY', 'AWS_ACCESS_KEY_ID',
    'AWS_SECRET_ACCESS_KEY', 'SLACK_BOT_USER_OAUTH_TOKEN',
    'INTERNAL_REVIEWS_ENDPOINT', 'INTERNAL_REVIEWS_USER', 'INTERNAL_REVIEWS_PASSWORD',
    'COMMISSIONS_API_USER', 'COMMISSIONS_API_PASSWORD', 'COMMISSIONS_API_CREDENTIALS',
    'REPORT_ADMIN_EMAIL', 'REPORT_ADMIN_PASSWORD', 'LOG_SLACK_WEBHOOK_URL',
    'SEO_TECHNICAL_SITE_URL',
    'SEO_TECHNICAL_ALLOWED_HOSTS', 'SEO_TECHNICAL_STRATEGIC_URLS',
    'SEO_TECHNICAL_SITEMAP_URLS', 'DB_URL', 'DB_HOST',
    'DB_USERNAME', 'DB_PASSWORD', 'DB_SOCKET', 'MAIL_URL', 'MAIL_HOST',
    'MAIL_USERNAME', 'MAIL_PASSWORD', 'AWS_BUCKET', 'AWS_URL', 'AWS_ENDPOINT',
    'REDIS_URL', 'REDIS_HOST', 'REDIS_USERNAME', 'REDIS_PASSWORD',
    'REDIS_CACHE_CONNECTION', 'REDIS_QUEUE_CONNECTION', 'REDIS_CLIENT',
    'PAPERTRAIL_URL', 'DYNAMODB_ENDPOINT', 'MEMCACHED_HOST',
    'DB_CACHE_CONNECTION', 'DB_QUEUE_CONNECTION', 'DB_SESSION_CONNECTION',
    'STOCK_DELEGATION_LOCK_STORE', 'MAIL_SCHEME', 'MAIL_SENDMAIL_PATH',
    'COMPOSER_VENDOR_DIR', 'COMPOSER_HOME', 'PHPRC', 'PHP_INI_SCAN_DIR'
)

$script:Phase04ConfigurationEnvironmentNames = @(
    'APP_ENV', 'APP_DEBUG', 'APP_KEY', 'APP_URL',
    'APP_CONFIG_CACHE', 'APP_PACKAGES_CACHE', 'APP_SERVICES_CACHE', 'APP_ROUTES_CACHE',
    'DB_CONNECTION', 'DB_DATABASE', 'DB_PORT', 'DB_CHARSET', 'DB_COLLATION',
    'MAIL_MAILER', 'CACHE_STORE', 'SESSION_DRIVER', 'QUEUE_CONNECTION',
    'COMPOSER_VENDOR_DIR', 'COMPOSER_HOME', 'PHPRC', 'PHP_INI_SCAN_DIR'
)

$script:Phase04SafetyDirectories = @(
    'storage', 'storage/framework', 'storage/framework/testing',
    'storage/logs', 'bootstrap/cache', '.codex', '.codex/testing',
    'vendor', 'node_modules'
)

$script:Phase04AllowedEnvironmentFiles = @('.env.example')

function Resolve-Phase04Root {
    $root = ('' + (& git rev-parse --show-toplevel 2>$null)).Trim()

    if ($LASTEXITCODE -ne 0 -or [string]::IsNullOrWhiteSpace($root)) {
        throw 'El directorio actual no está dentro de un repositorio Git.'
    }

    $root = [IO.Path]::GetFullPath($root)

    if ([IO.Path]::GetFileName($root.TrimEnd('\')) -ne $script:Phase04ExpectedProjectName) {
        throw "El repositorio detectado no es $script:Phase04ExpectedProjectName."
    }

    if (-not (Test-Path -LiteralPath (Join-Path $root 'composer.json') -PathType Leaf)) {
        throw 'La raíz detectada no contiene composer.json.'
    }

    $remoteUrl = ('' + (& git config --get remote.origin.url 2>$null)).Trim()
    if ($LASTEXITCODE -ne 0 -or [string]::IsNullOrWhiteSpace($remoteUrl) -or
        $remoteUrl -notmatch ('(?i)(^|[/:])' + [regex]::Escape($script:Phase04ExpectedRemoteSuffix) + '(?:\.git)?$')) {
        throw 'El remoto origin no corresponde al repositorio autorizado de informes-app-hrmotor.'
    }

    return $root
}

function Resolve-Phase04FullPath {
    param(
        [Parameter(Mandatory)][string] $Root,
        [Parameter(Mandatory)][string] $Path
    )

    if ([string]::IsNullOrWhiteSpace($Path)) {
        return $null
    }

    # Reject drive-relative paths such as C:foo. They are neither safely
    # rooted nor reliably interpreted relative to the worktree.
    if ($Path -match '^[A-Za-z]:($|[^\\/])') {
        return $null
    }

    try {
        $candidate = if ([IO.Path]::IsPathRooted($Path)) {
            $Path
        } else {
            Join-Path -Path $Root -ChildPath $Path
        }

        return [IO.Path]::GetFullPath($candidate)
    } catch {
        return $null
    }
}

function Test-Phase04PathContained {
    param(
        [Parameter(Mandatory)][string] $Root,
        [Parameter(Mandatory)][string] $Path
    )

    $rootFull = Resolve-Phase04FullPath -Root $Root -Path $Root
    $pathFull = Resolve-Phase04FullPath -Root $Root -Path $Path
    if ($null -eq $rootFull -or $null -eq $pathFull) {
        return $false
    }

    $rootNormalized = $rootFull.TrimEnd('\', '/')
    $pathNormalized = $pathFull.TrimEnd('\', '/')
    return $pathNormalized.Equals($rootNormalized, [StringComparison]::OrdinalIgnoreCase) -or
        $pathNormalized.StartsWith($rootNormalized + '\', [StringComparison]::OrdinalIgnoreCase)
}

function Get-Phase04ReparseTargetPaths {
    param([Parameter(Mandatory)][IO.FileSystemInfo] $Item)

    $targetProperty = $Item.PSObject.Properties['Target']
    if ($null -eq $targetProperty) {
        return @()
    }
    $targets = @($targetProperty.Value | Where-Object { -not [string]::IsNullOrWhiteSpace([string] $_) })
    if ($targets.Count -eq 0) {
        return @()
    }

    $parent = Split-Path -Parent $Item.FullName
    $resolved = @()
    foreach ($target in $targets) {
        try {
            $candidate = if ([IO.Path]::IsPathRooted([string] $target)) {
                [string] $target
            } else {
                Join-Path -Path $parent -ChildPath ([string] $target)
            }
            $resolved += [IO.Path]::GetFullPath($candidate)
        } catch {
            return @()
        }
    }

    return $resolved
}

function Test-Phase04ReparseChainContained {
    param(
        [Parameter(Mandatory)][string] $Root,
        [Parameter(Mandatory)][IO.FileSystemInfo] $Item
    )

    $pending = New-Object 'System.Collections.Generic.Queue[object]'
    $visited = New-Object 'System.Collections.Generic.HashSet[string]' ([StringComparer]::OrdinalIgnoreCase)
    foreach ($target in @(Get-Phase04ReparseTargetPaths -Item $Item)) {
        if (-not (Test-Phase04PathContained -Root $Root -Path $target)) {
            return $false
        }
        $pending.Enqueue([pscustomobject] @{ Path = $target; Depth = 1 })
    }

    while ($pending.Count -gt 0) {
        $entry = $pending.Dequeue()
        $targetPath = [string] $entry.Path
        $depth = [int] $entry.Depth
        $normalizedTarget = Resolve-Phase04FullPath -Root $Root -Path $targetPath
        if ($null -eq $normalizedTarget -or -not $visited.Add($normalizedTarget)) {
            return $false
        }
        if ($depth -gt 16) {
            return $false
        }

        $targetItem = Get-Item -LiteralPath $normalizedTarget -Force -ErrorAction SilentlyContinue
        if ($null -eq $targetItem) {
            return $false
        }
        if (($targetItem.Attributes -band [IO.FileAttributes]::ReparsePoint) -eq 0) {
            continue
        }

        $nestedTargets = @(Get-Phase04ReparseTargetPaths -Item $targetItem)
        if ($nestedTargets.Count -eq 0) {
            return $false
        }
        foreach ($nestedTarget in $nestedTargets) {
            if (-not (Test-Phase04PathContained -Root $Root -Path $nestedTarget)) {
                return $false
            }
            $pending.Enqueue([pscustomobject] @{ Path = $nestedTarget; Depth = $depth + 1 })
        }
    }

    return $true
}

function Test-Phase04SafePath {
    param(
        [Parameter(Mandatory)][string] $Root,
        [Parameter(Mandatory)][string] $Path,
        [ValidateSet('Any', 'Directory', 'File')]
        [string] $ExpectedType = 'Any'
    )

    $fullPath = Resolve-Phase04FullPath -Root $Root -Path $Path
    if ($null -eq $fullPath) {
        return [pscustomobject] @{ Safe = $false; Path = $Path; Reason = 'ruta_no_resoluble'; Exists = $false }
    }

    if (-not (Test-Phase04PathContained -Root $Root -Path $fullPath)) {
        return [pscustomobject] @{ Safe = $false; Path = $fullPath; Reason = 'fuera_del_worktree'; Exists = $false }
    }

    $rootFull = Resolve-Phase04FullPath -Root $Root -Path $Root
    $relative = $fullPath.Substring($rootFull.TrimEnd('\', '/').Length).TrimStart('\', '/')
    $segments = if ([string]::IsNullOrWhiteSpace($relative)) { @() } else { @($relative -split '[\\/]') }
    $current = $rootFull
    $existingFinal = $null

    foreach ($segment in $segments) {
        $current = Join-Path -Path $current -ChildPath $segment
        $item = Get-Item -LiteralPath $current -Force -ErrorAction SilentlyContinue
        if ($null -eq $item) {
            break
        }

        $isFinal = $current.TrimEnd('\', '/').Equals($fullPath.TrimEnd('\', '/'), [StringComparison]::OrdinalIgnoreCase)
        if (($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) {
            $targets = @(Get-Phase04ReparseTargetPaths -Item $item)
            if ($targets.Count -eq 0 -or
                @($targets | Where-Object { -not (Test-Phase04PathContained -Root $Root -Path $_) }).Count -gt 0 -or
                -not (Test-Phase04ReparseChainContained -Root $Root -Item $item)) {
                return [pscustomobject] @{ Safe = $false; Path = $fullPath; Reason = 'reparse_externo_o_no_verificable'; Exists = $true }
            }
        }

        if (-not $item.PSIsContainer -and -not $isFinal) {
            return [pscustomobject] @{ Safe = $false; Path = $fullPath; Reason = 'segmento_archivo_intermedio'; Exists = $true }
        }

        if ($isFinal) {
            $existingFinal = $item
        }
    }

    if ($ExpectedType -eq 'Directory' -and $null -ne $existingFinal -and -not $existingFinal.PSIsContainer) {
        return [pscustomobject] @{ Safe = $false; Path = $fullPath; Reason = 'se esperaba_directorio'; Exists = $true }
    }
    if ($ExpectedType -eq 'File' -and $null -ne $existingFinal -and $existingFinal.PSIsContainer) {
        return [pscustomobject] @{ Safe = $false; Path = $fullPath; Reason = 'se esperaba_archivo'; Exists = $true }
    }

    return [pscustomobject] @{ Safe = $true; Path = $fullPath; Reason = ''; Exists = $null -ne $existingFinal }
}

function Resolve-Phase04DatabasePath {
    param(
        [Parameter(Mandatory)][string] $Root,
        [Parameter(Mandatory)][string] $Database
    )

    if ($Database -eq ':memory:') {
        return [pscustomobject] @{ IsMemory = $true; Path = ':memory:' }
    }

    $databasePath = Resolve-Phase04FullPath -Root $Root -Path $Database
    $testingDirectory = Resolve-Phase04FullPath -Root $Root -Path 'storage/framework/testing'
    if ($null -eq $databasePath -or $null -eq $testingDirectory -or
        -not (Test-Phase04PathContained -Root $testingDirectory -Path $databasePath)) {
        throw 'La base SQLite debe estar dentro de storage/framework/testing del worktree.'
    }

    $validation = Test-Phase04SafePath -Root $Root -Path $databasePath -ExpectedType File
    if (-not $validation.Safe) {
        throw ('La ruta SQLite no es segura: ' + $validation.Reason + '.')
    }
    if ($validation.Exists) {
        $databaseItem = Get-Item -LiteralPath $databasePath -Force -ErrorAction SilentlyContinue
        if ($null -eq $databaseItem -or ($databaseItem.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) {
            throw 'La ruta SQLite existente no puede ser un enlace o reparse point.'
        }
    }

    return [pscustomobject] @{ IsMemory = $false; Path = $databasePath }
}

function Get-Phase04InheritedUnauthorizedEnvironment {
    $names = @($script:Phase04DangerousEnvironmentNames + $script:Phase04ConfigurationEnvironmentNames | Sort-Object -Unique)
    return @(
        $names | Where-Object {
            -not [string]::IsNullOrWhiteSpace([Environment]::GetEnvironmentVariable($_, 'Process'))
        }
    )
}

function Get-Phase04SecurityFailures {
    param(
        [Parameter(Mandatory)][string] $Root,
        [switch] $IgnoreProcessEnvironment
    )

    $failures = New-Object System.Collections.Generic.List[string]
    $rootItem = Get-Item -LiteralPath $Root -Force -ErrorAction SilentlyContinue
    if ($null -eq $rootItem -or -not $rootItem.PSIsContainer) {
        $failures.Add('La raíz del worktree no existe o no es un directorio.')
        return $failures.ToArray()
    }
    if (($rootItem.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) {
        $failures.Add('La raíz del worktree es un reparse point no autorizado.')
    }

    if (-not $IgnoreProcessEnvironment) {
        $unauthorizedEnvironment = @(Get-Phase04InheritedUnauthorizedEnvironment)
        if ($unauthorizedEnvironment.Count -gt 0) {
            $failures.Add('Variables de entorno no autorizadas heredadas: ' + ($unauthorizedEnvironment -join ', '))
        }
    }

    $environmentFiles = @(Get-ChildItem -LiteralPath $Root -Force -File -ErrorAction SilentlyContinue |
        Where-Object {
            $_.Name -eq '.env' -or ($_.Name.StartsWith('.env.', [StringComparison]::OrdinalIgnoreCase) -and $_.Name -notin $script:Phase04AllowedEnvironmentFiles)
        })
    foreach ($environmentFile in $environmentFiles) {
        $failures.Add('Archivo de entorno no autorizado: ' + $environmentFile.Name)
    }

    foreach ($relativePath in $script:Phase04SafetyDirectories) {
        $expectedType = if ($relativePath -in @('vendor', 'node_modules')) { 'Any' } else { 'Directory' }
        $validation = Test-Phase04SafePath -Root $Root -Path $relativePath -ExpectedType $expectedType
        if (-not $validation.Safe) {
            $failures.Add($relativePath + ': ' + $validation.Reason)
            continue
        }

        $safetyPath = $validation.Path
        if (Test-Path -LiteralPath $safetyPath -PathType Container) {
            # Get-ChildItem enumerates direct links without following a
            # junction on Windows. Check direct children as well as each
            # protected path itself; this keeps the fail-fast check bounded
            # even when vendor/node_modules contain thousands of files.
            $nestedReparsePoints = @(Get-ChildItem -LiteralPath $safetyPath -Force -Attributes ReparsePoint -ErrorAction SilentlyContinue)
            foreach ($reparsePoint in $nestedReparsePoints) {
                $targets = @(Get-Phase04ReparseTargetPaths -Item $reparsePoint)
                if ($targets.Count -eq 0 -or
                    @($targets | Where-Object { -not (Test-Phase04PathContained -Root $Root -Path $_) }).Count -gt 0 -or
                    -not (Test-Phase04ReparseChainContained -Root $Root -Item $reparsePoint)) {
                    $failures.Add($reparsePoint.FullName + ': reparse_externo_o_no_verificable')
                }
            }
        }
    }

    foreach ($cacheFile in @('config.php', 'packages.php', 'services.php', 'routes-v7.php')) {
        $validation = Test-Phase04SafePath -Root $Root -Path ('bootstrap/cache/' + $cacheFile) -ExpectedType File
        if (-not $validation.Safe) {
            $failures.Add('bootstrap/cache/' + $cacheFile + ': ' + $validation.Reason)
        }
        if ($cacheFile -eq 'config.php' -and $validation.Exists) {
            $failures.Add('bootstrap/cache/config.php: configuración cacheada no verificable')
        }
    }
    $cacheDirectoryValidation = Test-Phase04SafePath -Root $Root -Path 'bootstrap/cache' -ExpectedType Directory
    $testingCacheNames = @(
        'testing-config.php', 'testing-packages.php', 'testing-services.php',
        'testing-routes.php'
    )
    if ($cacheDirectoryValidation.Safe -and (Test-Path -LiteralPath $cacheDirectoryValidation.Path -PathType Container)) {
        $testingCacheNames += @(
            Get-ChildItem -LiteralPath $cacheDirectoryValidation.Path -Filter 'testing-*.php' -File -Force -ErrorAction SilentlyContinue |
                ForEach-Object { $_.Name }
        )
    }
    foreach ($cacheFile in @($testingCacheNames | Sort-Object -Unique)) {
        $relativeCachePath = 'bootstrap/cache/' + $cacheFile
        $validation = Test-Phase04SafePath -Root $Root -Path $relativeCachePath -ExpectedType File
        if (-not $validation.Safe) {
            $failures.Add($relativeCachePath + ': ' + $validation.Reason)
        } elseif ($validation.Exists) {
            # A PHP cache is executable configuration. Its location may be
            # contained while its contents still come from another checkout,
            # credentials or a previous environment. Do not bootstrap Laravel
            # until the cache is removed/regenerated by the controlled setup.
            $failures.Add($relativeCachePath + ': configuración cacheada no verificable')
        }
    }

    $stateValidation = Test-Phase04SafePath -Root $Root -Path '.codex/testing/setup-state.json' -ExpectedType File
    if (-not $stateValidation.Safe) {
        $failures.Add('.codex/testing/setup-state.json: ' + $stateValidation.Reason)
    }

    return $failures.ToArray()
}

function Assert-Phase04SecurityBoundary {
    param([Parameter(Mandatory)][string] $Root)

    $failures = @(Get-Phase04SecurityFailures -Root $Root)
    if ($failures.Count -gt 0) {
        throw ('Bloqueo de seguridad previo: ' + ($failures -join ' | '))
    }
}

function Remove-Phase04SyntheticTestingCaches {
    param([Parameter(Mandatory)][string] $Root)

    # Laravel package discovery may create these process-local cache files
    # after the fail-fast check. They are regenerable outputs of the controlled
    # runner; remove only the known names under this worktree before returning
    # so the next invocation never trusts executable cache state.
    foreach ($cacheName in @('testing-config.php', 'testing-packages.php', 'testing-services.php', 'testing-routes.php')) {
        $relativePath = 'bootstrap/cache/' + $cacheName
        $validation = Test-Phase04SafePath -Root $Root -Path $relativePath -ExpectedType File
        if (-not $validation.Safe) {
            throw ($relativePath + ': no se puede retirar la caché sintética: ' + $validation.Reason)
        }
        if (-not $validation.Exists) { continue }
        $item = Get-Item -LiteralPath $validation.Path -Force -ErrorAction SilentlyContinue
        if ($null -eq $item -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) {
            throw ($relativePath + ': la caché generada no es un archivo regular verificable.')
        }
        Remove-Item -LiteralPath $validation.Path -Force
    }
}

function Get-Phase04InheritedDangerousEnvironment {
    return @(Get-Phase04InheritedUnauthorizedEnvironment)
}

function Set-Phase04TestingEnvironment {
    param(
        [Parameter(Mandatory)]
        [string] $Root,
        [string] $Database = ':memory:'
    )

    Assert-Phase04SecurityBoundary -Root $Root
    $databaseResolution = Resolve-Phase04DatabasePath -Root $Root -Database $Database
    $inheritedDangerous = @(Get-Phase04InheritedDangerousEnvironment)

    $values = @{
        APP_ENV = 'testing'
        APP_DEBUG = 'false'
        APP_KEY = $script:Phase04SyntheticAppKey
        APP_URL = 'http://127.0.0.1'
        # Laravel normalizes these values relative to base_path(); absolute
        # paths would be prefixed a second time during package discovery.
        APP_CONFIG_CACHE = 'bootstrap/cache/testing-config.php'
        APP_PACKAGES_CACHE = 'bootstrap/cache/testing-packages.php'
        APP_SERVICES_CACHE = 'bootstrap/cache/testing-services.php'
        APP_ROUTES_CACHE = 'bootstrap/cache/testing-routes.php'
        APP_MAINTENANCE_DRIVER = 'file'
        APP_MAINTENANCE_STORE = 'file'
        BCRYPT_ROUNDS = '4'
        BROADCAST_CONNECTION = 'null'
        CACHE_STORE = 'array'
        CACHE_PREFIX = 'phase04_testing_'
        DB_CONNECTION = 'sqlite'
        DB_DATABASE = $databaseResolution.Path
        DB_URL = ''
        DB_HOST = ''
        DB_PORT = ''
        DB_USERNAME = ''
        DB_PASSWORD = ''
        MAIL_MAILER = 'array'
        MAIL_URL = ''
        MAIL_HOST = ''
        MAIL_USERNAME = ''
        MAIL_PASSWORD = ''
        MAIL_FROM_ADDRESS = 'testing@example.test'
        MAIL_FROM_NAME = 'HRMotor Testing'
        QUEUE_CONNECTION = 'sync'
        SESSION_DRIVER = 'array'
        FILESYSTEM_DISK = 'local'
        LOG_CHANNEL = 'stack'
        LOG_STACK = 'single'
        LOG_SLACK_WEBHOOK_URL = ''
        PULSE_ENABLED = 'false'
        TELESCOPE_ENABLED = 'false'
        NIGHTWATCH_ENABLED = 'false'
        SALESFORCE_AUTH_MODE = 'client_credentials'
        SALESFORCE_TOKEN_URL = 'http://127.0.0.1:9/disabled'
        SALESFORCE_AUTHORIZE_URL = 'http://127.0.0.1:9/disabled'
        SALESFORCE_REDIRECT_URI = ''
        SALESFORCE_SCOPE = ''
        SALESFORCE_INTEREST_PROVISIONAL_PREVIEW_ENABLED = 'false'
        SALESFORCE_OCTOBER_2026_PROVISIONAL_ENABLED = 'false'
        SALESFORCE_NOVEMBER_2026_PROVISIONAL_ENABLED = 'false'
        SALESFORCE_INTEREST_MONTHLY_CURRENT_SYNC_ENABLED = 'false'
        SALESFORCE_INTEREST_PROVISIONAL_ENABLED_MONTHS = ''
        CAMPAIGN_OPERATIONAL_DAILY_AUTOMATION_ENABLED = 'false'
        CAMPAIGN_OPERATIONAL_DAILY_AUTO_ACTIVATE_ENABLED = 'false'
        CAMPAIGN_OPERATIONAL_DAILY_ALLOW_PARTIAL_PUBLICATION_ENABLED = 'false'
        CAMPAIGN_OPERATIONAL_OCTOBER_2026_ENABLED = 'false'
        CAMPAIGN_OPERATIONAL_NOVEMBER_2026_ENABLED = 'false'
        CAMPAIGN_OPERATIONAL_ENABLED_MONTHS = ''
        CAMPAIGN_CURRENT_STATUS_ENABLED = 'false'
        OPERATIONS_SCHEDULED_TASK_KEYS = ''
        OPERATIONS_INTEREST_OPERATIONAL_CURRENT_SYNC_ENABLED = 'false'
        OPENAI_ENABLED = 'false'
        OPENAI_API_KEY = ''
        POSTMARK_API_KEY = ''
        RESEND_API_KEY = ''
        AWS_ACCESS_KEY_ID = ''
        AWS_SECRET_ACCESS_KEY = ''
        SLACK_BOT_USER_OAUTH_TOKEN = ''
        META_ACCESS_TOKEN = ''
        META_AD_ACCOUNT_IDS = ''
        META_APP_ID = ''
        META_APP_SECRET = ''
        GOOGLE_ADS_DEVELOPER_TOKEN = ''
        GOOGLE_ADS_CLIENT_ID = ''
        GOOGLE_ADS_CLIENT_SECRET = ''
        GOOGLE_ADS_REFRESH_TOKEN = ''
        GOOGLE_ADS_CUSTOMER_IDS = ''
        GOOGLE_ADS_LOGIN_CUSTOMER_ID = ''
        GOOGLE_SEARCH_CONSOLE_CLIENT_ID = ''
        GOOGLE_SEARCH_CONSOLE_CLIENT_SECRET = ''
        GOOGLE_SEARCH_CONSOLE_REFRESH_TOKEN = ''
        GOOGLE_SEARCH_CONSOLE_PROPERTY = ''
        GOOGLE_ANALYTICS_CLIENT_ID = ''
        GOOGLE_ANALYTICS_CLIENT_SECRET = ''
        GOOGLE_ANALYTICS_REFRESH_TOKEN = ''
        GOOGLE_ANALYTICS_PROPERTY_ID = ''
        SISTRIX_API_KEY = ''
        INTERNAL_REVIEWS_ENDPOINT = ''
        INTERNAL_REVIEWS_USER = ''
        INTERNAL_REVIEWS_PASSWORD = ''
        COMMISSIONS_API_USER = ''
        COMMISSIONS_API_PASSWORD = ''
        COMMISSIONS_API_CREDENTIALS = ''
        REPORT_ADMIN_EMAIL = ''
        REPORT_ADMIN_PASSWORD = ''
        SEO_TECHNICAL_SITE_URL = ''
        SEO_TECHNICAL_ALLOWED_HOSTS = ''
        SEO_TECHNICAL_STRATEGIC_URLS = ''
        SEO_TECHNICAL_SITEMAP_URLS = ''
        AWS_BUCKET = ''
        AWS_URL = ''
        AWS_ENDPOINT = ''
        REDIS_URL = ''
        REDIS_HOST = ''
        REDIS_USERNAME = ''
        REDIS_PASSWORD = ''
        REDIS_CACHE_CONNECTION = ''
        REDIS_QUEUE_CONNECTION = ''
        REDIS_CLIENT = 'null'
        PAPERTRAIL_URL = ''
        DYNAMODB_ENDPOINT = ''
        MEMCACHED_HOST = '127.0.0.1'
        DB_CACHE_CONNECTION = ''
        DB_QUEUE_CONNECTION = ''
        DB_SESSION_CONNECTION = ''
        STOCK_DELEGATION_LOCK_STORE = 'array'
        MAIL_SCHEME = ''
        MAIL_SENDMAIL_PATH = ''
    }

    foreach ($entry in $values.GetEnumerator()) {
        [Environment]::SetEnvironmentVariable($entry.Key, [string] $entry.Value, 'Process')
    }

    return [pscustomobject] @{
        InheritedDangerousNames = $inheritedDangerous
        Database = $databaseResolution.Path
        AppKeyIsSynthetic = $true
    }
}

function Get-Phase04Tool {
    param([Parameter(Mandatory)][string] $Name)

    $command = Get-Command $Name -ErrorAction SilentlyContinue

    if ($null -eq $command) {
        return $null
    }

    return $command
}

function Get-Phase04CommandPath {
    param([Parameter(Mandatory)][object] $Command)

    $pathProperty = $Command.PSObject.Properties['Path']
    $sourceProperty = $Command.PSObject.Properties['Source']
    $candidate = if ($null -ne $pathProperty -and -not [string]::IsNullOrWhiteSpace([string] $pathProperty.Value)) {
        [string] $pathProperty.Value
    } elseif ($null -ne $sourceProperty) {
        [string] $sourceProperty.Value
    } else {
        ''
    }

    if ([string]::IsNullOrWhiteSpace($candidate)) {
        return $null
    }

    try { return [IO.Path]::GetFullPath($candidate) } catch { return $null }
}

function Resolve-Phase04PhpExecutable {
    param([Parameter(Mandatory)][string] $RequestedCommand)

    $expectedCommand = Get-Phase04Tool 'php'
    $requested = Get-Phase04Tool $RequestedCommand
    if ($null -eq $expectedCommand -or $null -eq $requested) {
        throw 'PHP no está disponible en el PATH.'
    }

    $expectedPath = Get-Phase04CommandPath -Command $expectedCommand
    $requestedPath = Get-Phase04CommandPath -Command $requested
    if ($null -eq $expectedPath -or $null -eq $requestedPath -or
        -not $expectedPath.Equals($requestedPath, [StringComparison]::OrdinalIgnoreCase)) {
        throw 'El ejecutable PHP solicitado no coincide con el PHP validado del entorno.'
    }

    return $expectedPath
}

function Resolve-Phase04ArtisanPath {
    param(
        [Parameter(Mandatory)][string] $Root,
        [Parameter(Mandatory)][string] $ProvidedPath
    )

    $expected = Resolve-Phase04FullPath -Root $Root -Path 'artisan'
    $provided = Resolve-Phase04FullPath -Root $Root -Path $ProvidedPath
    if ($null -eq $expected -or $null -eq $provided -or
        -not $expected.Equals($provided, [StringComparison]::OrdinalIgnoreCase)) {
        throw 'El script artisan debe ser el del worktree actual.'
    }

    $validation = Test-Phase04SafePath -Root $Root -Path $expected -ExpectedType File
    if (-not $validation.Safe -or -not $validation.Exists) {
        throw 'El script artisan del worktree no es un archivo regular verificable.'
    }

    return $expected
}

function Assert-Phase04ArtisanArguments {
    param(
        [Parameter(Mandatory)][string] $Root,
        [Parameter(Mandatory)][string[]] $Arguments
    )

    if ($Arguments.Count -lt 2) {
        throw 'El launcher requiere artisan y un subcomando explícito.'
    }

    [void] (Resolve-Phase04ArtisanPath -Root $Root -ProvidedPath ([string] $Arguments[0]))
    $subcommand = ([string] $Arguments[1]).Trim()
    if ($subcommand -notin @('about', 'test')) {
        throw 'Subcomando Artisan no permitido; sólo se admiten about y test.'
    }

    $forbiddenOptions = @(
        '-d', '-r', '-R', '-f', '-S', '--ini', '--no-php-ini', '--define',
        '--configuration', '-c', '--prepend', '--bootstrap', '--php-ini',
        '--env'
    )
    $unsafeArguments = @(
        $Arguments | Where-Object {
            $argument = [string] $_
            $isForbidden = $forbiddenOptions -contains $argument -or
                @($forbiddenOptions | Where-Object { $argument.StartsWith($_ + '=', [StringComparison]::OrdinalIgnoreCase) }).Count -gt 0
            $isForbidden -or ($argument -match '^--env=' -and $argument -ine '--env=testing')
        }
    )
    if ($unsafeArguments.Count -gt 0) {
        throw 'Argumentos no permitidos para el launcher aislado.'
    }

    $safeOptionPatterns = @(
        '^--(?:no-)?ansi$', '^--env=testing$', '^--filter=[^\r\n]+$',
        '^--testsuite=[^\r\n]+$', '^--parallel$', '^--processes=[0-9]+$',
        '^--(?:no-)?coverage$', '^--colors=(?:never|always|auto)$', '^-v{1,3}$'
    )
    $tailArguments = @($Arguments | Select-Object -Skip 2)
    foreach ($argument in $tailArguments) {
        $argumentText = [string] $argument
        if ($argumentText -notmatch '^-' -or
            @($safeOptionPatterns | Where-Object { $argumentText -match $_ }).Count -eq 0) {
            throw 'El launcher sólo admite opciones de testing explícitas y sin rutas externas.'
        }
    }

    return $subcommand
}

function Get-Phase04FileHash {
    param([Parameter(Mandatory)][string] $Path)

    if (-not (Test-Path -LiteralPath $Path -PathType Leaf)) {
        return $null
    }

    return (Get-FileHash -LiteralPath $Path -Algorithm SHA256).Hash.ToLowerInvariant()
}

function Test-Phase04ReparsePoint {
    param([Parameter(Mandatory)][string] $Path)

    if (-not (Test-Path -LiteralPath $Path)) {
        return $false
    }

    $item = Get-Item -LiteralPath $Path -Force
    return (($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0)
}

function Get-Phase04Version {
    param([Parameter(Mandatory)][string] $Command, [string[]] $Arguments = @('--version'))

    $output = @(& $Command @Arguments 2>&1)

    if ($LASTEXITCODE -ne 0) {
        return ''
    }

    return ($output -join [Environment]::NewLine).Trim()
}
