Set-StrictMode -Version Latest

$script:Phase04SyntheticAppKey = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='
$script:Phase04ExpectedProjectName = 'informes-app-hrmotor'
$script:Phase04ExpectedCiNodeMajor = 22
$script:Phase04DangerousEnvironmentNames = @(
    'SALESFORCE_CLIENT_ID', 'SALESFORCE_CLIENT_SECRET', 'SALESFORCE_REFRESH_TOKEN',
    'SALESFORCE_REDIRECT_URI', 'SALESFORCE_SCOPE',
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
    'REDIS_URL'
)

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

    return $root
}

function Get-Phase04InheritedDangerousEnvironment {
    return @(
        $script:Phase04DangerousEnvironmentNames |
            Where-Object { -not [string]::IsNullOrWhiteSpace([Environment]::GetEnvironmentVariable($_, 'Process')) }
    )
}

function Set-Phase04TestingEnvironment {
    param(
        [Parameter(Mandatory)]
        [string] $Root,
        [string] $Database = ':memory:'
    )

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
        DB_DATABASE = $Database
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
    }

    foreach ($entry in $values.GetEnumerator()) {
        [Environment]::SetEnvironmentVariable($entry.Key, [string] $entry.Value, 'Process')
    }

    return [pscustomobject] @{
        InheritedDangerousNames = $inheritedDangerous
        Database = $Database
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
