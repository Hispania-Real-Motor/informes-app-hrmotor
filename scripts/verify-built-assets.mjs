import { execFileSync } from 'node:child_process';
import { existsSync, lstatSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { dirname, join, relative, resolve, sep } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const BUILD_DIRECTORY = 'public/build';
const MANIFEST_FILES = ['manifest.json', 'fonts-manifest.json'];
const ASSET_REFERENCE_PATTERN = /(?:^|[^A-Za-z0-9_.-])((?:\/build\/)?assets\/[A-Za-z0-9._-]+)/g;

function addAssetReference(references, value, context, failures) {
    if (value.includes('assets/') && (value.includes('..') || /file:\/\//i.test(value) || /[A-Za-z]:[\\/][^"'\s]*assets[\\/]/.test(value))) {
        failures.push(`${context} contains an asset path outside public/build/assets.`);
        return;
    }

    const matches = [...value.matchAll(ASSET_REFERENCE_PATTERN)];

    if (matches.length === 0 && (value.includes('assets/') || value.startsWith('/build/'))) {
        failures.push(`${context} contains an invalid asset path.`);
        return;
    }

    for (const match of matches) {
        const candidate = match[1].replace(/^\/build\//, '');

        if (!candidate.startsWith('assets/') || candidate.includes('..') || candidate.includes('\\')) {
            failures.push(`${context} contains an asset path outside public/build/assets.`);
            continue;
        }

        references.add(candidate);
    }
}

function collectAssetReferences(value, references, failures, context = 'manifest') {
    if (typeof value === 'string') {
        addAssetReference(references, value, context, failures);
        return;
    }

    if (Array.isArray(value)) {
        value.forEach((item, index) => collectAssetReferences(item, references, failures, `${context}[${index}]`));
        return;
    }

    if (value && typeof value === 'object') {
        Object.entries(value).forEach(([key, child]) => {
            collectAssetReferences(child, references, failures, `${context}.${key}`);
        });
    }
}

function walkFiles(directory) {
    if (!existsSync(directory)) {
        return [];
    }

    return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const path = join(directory, entry.name);

        if (entry.isDirectory()) {
            return walkFiles(path);
        }

        return [path];
    });
}

function readJson(path, label, failures) {
    try {
        return JSON.parse(readFileSync(path, 'utf8'));
    } catch (error) {
        failures.push(`${label} is not valid JSON (${error instanceof Error ? error.message : 'parse error'}).`);
        return null;
    }
}

function validateBuildFiles(root, failures) {
    const buildRoot = resolve(root, BUILD_DIRECTORY);
    const assetsRoot = resolve(buildRoot, 'assets');

    if (!existsSync(buildRoot) || !statSync(buildRoot).isDirectory()) {
        failures.push(`${BUILD_DIRECTORY} does not exist or is not a directory.`);
        return { referenced: new Set(), physical: new Set() };
    }

    const topLevelEntries = readdirSync(buildRoot).sort();
    const expectedTopLevelEntries = ['assets', ...MANIFEST_FILES].sort();
    const unexpectedTopLevelEntries = topLevelEntries.filter((entry) => !expectedTopLevelEntries.includes(entry));

    if (unexpectedTopLevelEntries.length > 0) {
        failures.push(`Unexpected files in ${BUILD_DIRECTORY}: ${unexpectedTopLevelEntries.join(', ')}.`);
    }

    if (!existsSync(assetsRoot) || !statSync(assetsRoot).isDirectory()) {
        failures.push(`${BUILD_DIRECTORY}/assets does not exist or is not a directory.`);
    }

    const referenced = new Set();

    for (const manifestFile of MANIFEST_FILES) {
        const manifestPath = join(buildRoot, manifestFile);

        if (!existsSync(manifestPath) || !statSync(manifestPath).isFile()) {
            failures.push(`${BUILD_DIRECTORY}/${manifestFile} is missing.`);
            continue;
        }

        const manifest = readJson(manifestPath, `${BUILD_DIRECTORY}/${manifestFile}`, failures);

        if (manifest !== null) {
            collectAssetReferences(manifest, referenced, failures, manifestFile);
        }
    }

    const physical = new Set();

    for (const path of walkFiles(assetsRoot)) {
        const relativePath = relative(buildRoot, path).split(sep).join('/');
        const fileStat = lstatSync(path);

        if (fileStat.isSymbolicLink()) {
            failures.push(`${relativePath} must be a regular file, not a symbolic link.`);
            continue;
        }

        if (!fileStat.isFile()) {
            failures.push(`${relativePath} is not a regular file.`);
            continue;
        }

        physical.add(relativePath);

        if (/\.(?:css|js)$/.test(relativePath)) {
            addAssetReference(
                referenced,
                readFileSync(path, 'utf8'),
                relativePath,
                failures,
            );
        }
    }

    const missing = [...referenced].filter((path) => !physical.has(path)).sort();
    const unreferenced = [...physical].filter((path) => !referenced.has(path)).sort();

    if (missing.length > 0) {
        failures.push(`Manifest references missing assets: ${missing.join(', ')}.`);
    }

    if (unreferenced.length > 0) {
        failures.push(`Unreferenced assets remain in the build: ${unreferenced.join(', ')}.`);
    }

    return { referenced, physical };
}

function runGit(root, args) {
    try {
        const stdout = execFileSync('git', args, {
            cwd: root,
            encoding: 'utf8',
            stdio: ['ignore', 'pipe', 'pipe'],
        });

        return { status: 0, stdout };
    } catch (error) {
        return {
            status: typeof error?.status === 'number' ? error.status : 1,
            stdout: typeof error?.stdout === 'string' ? error.stdout : '',
        };
    }
}

function validateGitState(root, failures) {
    const buildDiff = runGit(root, ['diff', '--exit-code', '--quiet', 'HEAD', '--', `${BUILD_DIRECTORY}/`]);

    if (buildDiff.status !== 0) {
        const summary = runGit(root, ['diff', '--name-status', 'HEAD', '--', `${BUILD_DIRECTORY}/`]);
        failures.push(`Versioned build differs from HEAD:\n${summary.stdout.trim() || '(unable to obtain diff summary)'}`);
    }

    const status = runGit(root, ['status', '--porcelain=v1', '--untracked-files=all', '--ignored', '--', `${BUILD_DIRECTORY}/`]);

    if (status.status !== 0) {
        failures.push('Unable to inspect Git status for public/build.');
        return;
    }

    const statusLines = status.stdout.split(/\r?\n/).filter(Boolean);

    if (statusLines.length > 0) {
        failures.push(`public/build is not clean in Git:\n${statusLines.join('\n')}`);
    }
}

export function runAssetConsistencyCheck(root = process.cwd()) {
    const failures = [];

    validateBuildFiles(root, failures);
    validateGitState(root, failures);

    return {
        ok: failures.length === 0,
        failures,
    };
}

const currentFile = pathToFileURL(resolve(process.argv[1] || '')).href;
const moduleFile = pathToFileURL(fileURLToPath(import.meta.url)).href;

if (currentFile === moduleFile) {
    const result = runAssetConsistencyCheck();

    if (!result.ok) {
        console.error('Compiled asset consistency check failed.');
        result.failures.forEach((failure) => console.error(`- ${failure}`));
        process.exitCode = 1;
    } else {
        console.log('Compiled asset consistency check passed.');
    }
}
