<?php

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;

/*
 * Read-only Laravel configuration probe used by test-preflight.ps1.
 * It deliberately emits classifications and booleans only; no credentials,
 * tokens, passwords or external URLs are printed.
 */

$root = dirname(__DIR__);
$expectedKey = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=';
$payload = [
    'safe' => false,
    'checks' => [],
    'errors' => [],
];

try {
    $autoload = $root.'/vendor/autoload.php';

    if (! is_file($autoload)) {
        throw new RuntimeException('autoload_missing');
    }

    require $autoload;

    $app = require $root.'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $config = $app->make('config');

    $defaultConnection = (string) $config->get('database.default', '');
    $connection = (array) $config->get('database.connections.'.$defaultConnection, []);
    $database = (string) ($connection['database'] ?? '');

    $normalizePath = static function (string $path): ?string {
        $real = realpath($path);
        if ($real === false) {
            return null;
        }

        return rtrim(str_replace('\\', '/', $real), '/');
    };
    $pathContained = static function (string $base, string $candidate): bool {
        $base = rtrim(str_replace('\\', '/', $base), '/');
        $candidate = rtrim(str_replace('\\', '/', $candidate), '/');
        if (DIRECTORY_SEPARATOR === '\\') {
            $base = strtolower($base);
            $candidate = strtolower($candidate);
        }

        return $candidate === $base || str_starts_with($candidate, $base.'/');
    };
    $testingDirectory = $normalizePath($root.'/storage/framework/testing');
    $databasePath = $database === ':memory:' ? ':memory:' : str_replace('\\', '/', $database);
    $databaseIsSafe = $database === ':memory:';
    $driveRelativeDatabase = strlen($databasePath) >= 2
        && ctype_alpha($databasePath[0])
        && $databasePath[1] === ':'
        && (strlen($databasePath) === 2 || ! in_array($databasePath[2], ['/', '\\'], true));
    if (! $databaseIsSafe && ! $driveRelativeDatabase && $testingDirectory !== null) {
        $databaseCandidate = str_starts_with($databasePath, '/') || preg_match('/^[A-Za-z]:[\\\/]/', $databasePath) === 1
            ? $databasePath
            : $root.'/'.$databasePath;
        $databaseParent = $normalizePath(dirname($databaseCandidate));
        $databaseExisting = $normalizePath($databaseCandidate);
        $databaseIsSafe = $databaseParent !== null
            && $pathContained($testingDirectory, $databaseParent)
            && ! is_dir($databaseCandidate)
            && ! is_link($databaseCandidate)
            && ($databaseExisting === null || $pathContained($testingDirectory, $databaseExisting));
    }

    $localHosts = ['', 'localhost', '127.0.0.1', '::1'];
    $classifyUrl = static function (mixed $url) use ($localHosts): bool {
        $host = parse_url((string) $url, PHP_URL_HOST);

        return $host === null || in_array(strtolower((string) $host), $localHosts, true);
    };

    $externalCredentialNames = [
        'SALESFORCE_CLIENT_ID',
        'SALESFORCE_CLIENT_SECRET',
        'SALESFORCE_REFRESH_TOKEN',
        'META_ACCESS_TOKEN',
        'META_AD_ACCOUNT_IDS',
        'META_APP_ID',
        'META_APP_SECRET',
        'GOOGLE_ADS_DEVELOPER_TOKEN',
        'GOOGLE_ADS_CLIENT_ID',
        'GOOGLE_ADS_CLIENT_SECRET',
        'GOOGLE_ADS_REFRESH_TOKEN',
        'GOOGLE_ADS_CUSTOMER_IDS',
        'GOOGLE_ADS_LOGIN_CUSTOMER_ID',
        'GOOGLE_SEARCH_CONSOLE_CLIENT_ID',
        'GOOGLE_SEARCH_CONSOLE_CLIENT_SECRET',
        'GOOGLE_SEARCH_CONSOLE_REFRESH_TOKEN',
        'GOOGLE_SEARCH_CONSOLE_PROPERTY',
        'GOOGLE_ANALYTICS_CLIENT_ID',
        'GOOGLE_ANALYTICS_CLIENT_SECRET',
        'GOOGLE_ANALYTICS_REFRESH_TOKEN',
        'GOOGLE_ANALYTICS_PROPERTY_ID',
        'OPENAI_API_KEY',
        'SISTRIX_API_KEY',
        'POSTMARK_API_KEY',
        'RESEND_API_KEY',
        'AWS_ACCESS_KEY_ID',
        'AWS_SECRET_ACCESS_KEY',
        'SLACK_BOT_USER_OAUTH_TOKEN',
        'INTERNAL_REVIEWS_ENDPOINT',
        'INTERNAL_REVIEWS_USER',
        'INTERNAL_REVIEWS_PASSWORD',
        'COMMISSIONS_API_USER',
        'COMMISSIONS_API_PASSWORD',
        'COMMISSIONS_API_CREDENTIALS',
        'REPORT_ADMIN_EMAIL',
        'REPORT_ADMIN_PASSWORD',
    ];

    $credentialsEmpty = true;
    foreach ($externalCredentialNames as $name) {
        if ((string) getenv($name) !== '') {
            $credentialsEmpty = false;
            break;
        }
    }

    $appKey = (string) $config->get('app.key', '');
    $configCache = str_replace('\\', '/', (string) getenv('APP_CONFIG_CACHE'));
    $testingCache = str_contains($configCache, 'bootstrap/cache/testing-');
    $databaseIsSafe = $defaultConnection === 'sqlite' && $databaseIsSafe;
    $externalFlagsDisabled = ! (bool) $config->get('salesforce.interest_provisional_preview_enabled', false)
        && ! (bool) $config->get('salesforce.october_2026_provisional_enabled', false)
        && ! (bool) $config->get('salesforce.november_2026_provisional_enabled', false)
        && ! (bool) $config->get('salesforce.interest_monthly_current_sync_enabled', false)
        && ! (bool) $config->get('campaign_operational.daily_automation_enabled', false)
        && ! (bool) $config->get('campaign_operational.daily_automation_auto_activate_enabled', false)
        && ! (bool) $config->get('campaign_operational.daily_automation_allow_partial_publication_enabled', false)
        && ! (bool) $config->get('campaign_operational.october_2026_enabled', false)
        && ! (bool) $config->get('campaign_operational.november_2026_enabled', false)
        && ! (bool) $config->get('campaign_current_status.enabled', false)
        && ! (bool) $config->get('operations.operational_interest_current_sync_enabled', false);

    $isEmpty = static fn (mixed $value): bool => $value === null || $value === '' || $value === [];
    $seoTechnical = (array) $config->get('seo_analytics.technical', []);
    $seoConfigurationEmpty = $isEmpty($seoTechnical['site_url'] ?? null)
        && $isEmpty($seoTechnical['allowed_hosts'] ?? null)
        && $isEmpty($seoTechnical['strategic_urls'] ?? null)
        && $isEmpty($seoTechnical['sitemap_urls'] ?? null);

    $services = (array) $config->get('services', []);
    $metaConfigEmpty = $isEmpty($services['meta_ads']['access_token'] ?? null)
        && $isEmpty($services['meta_ads']['ad_account_ids'] ?? null)
        && $isEmpty($services['meta_ads']['app_id'] ?? null)
        && $isEmpty($services['meta_ads']['app_secret'] ?? null);
    $googleAdsConfigEmpty = $isEmpty($services['google_ads']['developer_token'] ?? null)
        && $isEmpty($services['google_ads']['client_id'] ?? null)
        && $isEmpty($services['google_ads']['client_secret'] ?? null)
        && $isEmpty($services['google_ads']['refresh_token'] ?? null)
        && $isEmpty($services['google_ads']['customer_ids'] ?? null)
        && $isEmpty($services['google_ads']['login_customer_id'] ?? null);
    $googleSearchConsoleConfigEmpty = $isEmpty($services['google_search_console']['client_id'] ?? null)
        && $isEmpty($services['google_search_console']['client_secret'] ?? null)
        && $isEmpty($services['google_search_console']['refresh_token'] ?? null)
        && $isEmpty($services['google_search_console']['property'] ?? null);
    $googleAnalyticsConfigEmpty = $isEmpty($services['google_analytics']['client_id'] ?? null)
        && $isEmpty($services['google_analytics']['client_secret'] ?? null)
        && $isEmpty($services['google_analytics']['refresh_token'] ?? null)
        && $isEmpty($services['google_analytics']['property_id'] ?? null);
    $internalReviewsSafe = $isEmpty($services['internal_reviews']['endpoint'] ?? null)
        && $isEmpty($services['internal_reviews']['user'] ?? null)
        && $isEmpty($services['internal_reviews']['password'] ?? null);
    $commissionsApiSafe = $isEmpty($services['commissions_api']['user'] ?? null)
        && $isEmpty($services['commissions_api']['password'] ?? null)
        && $isEmpty($services['commissions_api']['credentials'] ?? null);

    $checks = [
        'app_env_testing' => $config->get('app.env') === 'testing',
        'app_debug_disabled' => $config->get('app.debug') === false,
        'app_key_synthetic' => hash_equals($expectedKey, $appKey),
        'database_isolated' => $databaseIsSafe,
        'database_host_local_or_empty' => in_array(strtolower((string) ($connection['host'] ?? '')), $localHosts, true),
        'mail_array' => $config->get('mail.default') === 'array',
        'cache_array' => $config->get('cache.default') === 'array',
        'session_array' => $config->get('session.driver') === 'array',
        'queue_sync' => $config->get('queue.default') === 'sync',
        'testing_cache_paths' => $testingCache,
        'salesforce_urls_local_or_disabled' => $classifyUrl($config->get('salesforce.token_url'))
            && $classifyUrl($config->get('salesforce.authorize_url')),
        'external_credentials_empty' => $credentialsEmpty,
        'meta_credentials_empty' => $metaConfigEmpty,
        'google_ads_credentials_empty' => $googleAdsConfigEmpty,
        'google_search_console_credentials_empty' => $googleSearchConsoleConfigEmpty,
        'google_analytics_credentials_empty' => $googleAnalyticsConfigEmpty,
        'internal_reviews_unconfigured' => $internalReviewsSafe,
        'commissions_api_unconfigured' => $commissionsApiSafe,
        'openai_disabled' => $config->get('openai.enabled') === false,
        'seo_technical_urls_empty' => $seoConfigurationEmpty,
        'external_flags_disabled' => $externalFlagsDisabled,
    ];

    $payload['checks'] = $checks;
    $payload['safe'] = ! in_array(false, $checks, true);
    $payload['database'] = [
        'connection' => $defaultConnection,
        'is_memory_or_testing_path' => $databaseIsSafe,
    ];
} catch (Throwable $exception) {
    $payload['errors'][] = $exception instanceof RuntimeException
        ? $exception->getMessage()
        : 'laravel_bootstrap_failed';
}

fwrite(STDOUT, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL);
exit($payload['safe'] ? 0 : 2);
