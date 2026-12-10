<?php

declare(strict_types=1);

/**
 * Validate Composer's runtime audit without hiding unexpected advisories.
 *
 * Composer currently serializes two Laravel advisory ranges in a form that
 * makes its own audit report them against Laravel 13.46.0 even though the
 * official affected ranges end before that version. Those two findings are
 * accepted only after checking the exact locked package version. Every other
 * finding, abandoned package, malformed report or Composer failure remains
 * blocking.
 */
$auditPath = $argv[1] ?? null;
$composerStatus = isset($argv[2]) ? filter_var($argv[2], FILTER_VALIDATE_INT) : null;

if (! is_string($auditPath) || $auditPath === '' || $composerStatus === false || $composerStatus === null) {
    fwrite(STDERR, "Usage: php scripts/validate-composer-runtime-audit.php <audit-json> <composer-exit-code>\n");
    exit(2);
}

$auditContents = $auditPath === '-'
    ? stream_get_contents(STDIN)
    : (is_file($auditPath) ? file_get_contents($auditPath) : false);
$audit = is_string($auditContents) ? json_decode($auditContents, true) : null;
$lockPath = dirname(__DIR__).DIRECTORY_SEPARATOR.'composer.lock';
$lock = is_file($lockPath) ? json_decode((string) file_get_contents($lockPath), true) : null;

if (! is_array($audit) || ! is_array($lock) || ! isset($audit['advisories']) || ! is_array($audit['advisories'])) {
    fwrite(STDERR, "FAIL: Composer audit output or composer.lock is invalid\n");
    exit(1);
}

$versions = [];
foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
    if (is_array($package) && isset($package['name'], $package['version'])) {
        $versions[(string) $package['name']] = (string) $package['version'];
    }
}

$knownFalsePositives = [
    'PKSA-4hy6-m98j-dz9f' => [
        'package' => 'laravel/framework',
        'minimum_safe_version' => '13.46.0',
        'cve' => 'CVE-2026-114508',
    ],
    'PKSA-8qx3-n5y5-vvnd' => [
        'package' => 'laravel/framework',
        'minimum_safe_version' => '13.46.0',
        'cve' => 'CVE-2025-27515',
    ],
];

$unexpected = [];
$accepted = [];

foreach ($audit['advisories'] as $packageName => $advisories) {
    if (! is_array($advisories)) {
        $unexpected[] = sprintf('%s: malformed advisory list', $packageName);

        continue;
    }

    foreach ($advisories as $advisory) {
        if (! is_array($advisory) || ! isset($advisory['advisoryId'])) {
            $unexpected[] = sprintf('%s: malformed advisory entry', $packageName);

            continue;
        }

        $advisoryId = (string) $advisory['advisoryId'];
        $rule = $knownFalsePositives[$advisoryId] ?? null;
        $lockedVersion = isset($versions[$packageName])
            ? ltrim($versions[$packageName], 'v')
            : null;

        if ($rule !== null
            && $packageName === $rule['package']
            && $lockedVersion !== null
            && version_compare($lockedVersion, $rule['minimum_safe_version'], '>=')) {
            $accepted[] = sprintf('%s %s (%s)', $packageName, $advisoryId, $lockedVersion);

            continue;
        }

        $unexpected[] = sprintf(
            '%s %s (locked=%s, cve=%s)',
            $packageName,
            $advisoryId,
            $lockedVersion ?? 'missing',
            (string) ($advisory['cve'] ?? 'none'),
        );
    }
}

$abandoned = $audit['abandoned'] ?? [];
if (is_array($abandoned) && $abandoned !== []) {
    $unexpected[] = 'abandoned packages reported by Composer';
}

if ($unexpected !== []) {
    fwrite(STDERR, "FAIL: runtime dependency audit\n");
    foreach ($unexpected as $finding) {
        fwrite(STDERR, "- {$finding}\n");
    }
    exit(1);
}

if ($composerStatus !== 0 && $accepted === []) {
    fwrite(STDERR, sprintf("FAIL: Composer audit exited with status %d\n", $composerStatus));
    exit(1);
}

if ($accepted !== []) {
    fwrite(STDOUT, "PASS: runtime dependency audit; verified out-of-range advisories:\n");
    foreach ($accepted as $finding) {
        fwrite(STDOUT, "- {$finding}\n");
    }
} else {
    fwrite(STDOUT, "PASS: runtime dependency audit; no advisories or abandoned packages\n");
}
