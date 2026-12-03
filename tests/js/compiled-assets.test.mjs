import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import {
    appendFileSync,
    mkdirSync,
    mkdtempSync,
    readFileSync,
    rmSync,
    writeFileSync,
} from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { tmpdir } from 'node:os';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { build as viteBuild } from 'vite';

const repositoryRoot = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const checker = join(repositoryRoot, 'scripts', 'verify-built-assets.mjs');

function git(root, ...args) {
    execFileSync('git', args, {
        cwd: root,
        stdio: 'ignore',
    });
}

function createRepository({ includeStaleAsset = false } = {}) {
    const root = mkdtempSync(join(tmpdir(), 'hrmotor-asset-check-'));
    const build = join(root, 'public', 'build');
    const assets = join(build, 'assets');

    mkdirSync(assets, { recursive: true });
    writeFileSync(join(assets, 'app.js'), 'console.log("canonical");\n');
    writeFileSync(join(assets, 'fonts.css'), '@font-face{src:url("/build/assets/instrument.woff2")}\n');
    writeFileSync(join(assets, 'instrument.woff2'), 'font-bytes');
    writeFileSync(join(build, 'manifest.json'), JSON.stringify({
        'resources/js/app.js': { file: 'assets/app.js', isEntry: true },
        '_fonts.css': { file: 'assets/fonts.css' },
    }, null, 2));
    writeFileSync(join(build, 'fonts-manifest.json'), JSON.stringify({
        version: 1,
        style: { file: 'assets/fonts.css' },
        preloads: [{ file: 'assets/instrument.woff2' }],
    }, null, 2));

    if (includeStaleAsset) {
        writeFileSync(join(assets, 'obsolete.js'), 'old build');
    }

    git(root, 'init', '-q');
    git(root, 'config', 'user.email', 'asset-check@example.invalid');
    git(root, 'config', 'user.name', 'Asset Check');
    git(root, 'add', '.');
    git(root, 'commit', '-qm', 'canonical build');

    return root;
}

function runChecker(root) {
    return spawnSync(process.execPath, [checker], {
        cwd: root,
        encoding: 'utf8',
    });
}

async function runViteCssBuild(root, input) {
    await viteBuild({
        configFile: false,
        logLevel: 'silent',
        root,
        build: {
            emptyOutDir: true,
            manifest: 'manifest.json',
            outDir: join(root, 'public', 'build'),
            rollupOptions: {
                input,
            },
        },
    });
}

function cleanup(root) {
    rmSync(root, { recursive: true, force: true });
}

test('compiled asset check passes for a clean, referenced build', () => {
    const root = createRepository();

    try {
        const result = runChecker(root);

        assert.equal(result.status, 0, result.stderr);
        assert.match(result.stdout, /passed/);
    } finally {
        cleanup(root);
    }
});

test('compiled asset check fails when a CSS artifact changes without its committed build', () => {
    const root = createRepository();

    try {
        const css = join(root, 'public', 'build', 'assets', 'fonts.css');
        writeFileSync(css, `${readFileSync(css, 'utf8')}/* source changed without rebuild */\n`);

        const result = runChecker(root);

        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /Versioned build differs from HEAD/);
    } finally {
        cleanup(root);
    }
});

test('compiled asset check fails when a JavaScript artifact changes without its committed build', () => {
    const root = createRepository();

    try {
        const javascript = join(root, 'public', 'build', 'assets', 'app.js');
        writeFileSync(javascript, `${readFileSync(javascript, 'utf8')}console.log("source changed");\n`);

        const result = runChecker(root);

        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /Versioned build differs from HEAD/);
    } finally {
        cleanup(root);
    }
});

test('compiled asset check fails when Vite removes an obsolete tracked asset', () => {
    const root = createRepository({ includeStaleAsset: true });

    try {
        rmSync(join(root, 'public', 'build', 'assets', 'obsolete.js'));

        const result = runChecker(root);

        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /public\/build is not clean in Git/);
    } finally {
        cleanup(root);
    }
});

test('compiled asset check fails when a required asset is missing', () => {
    const root = createRepository();

    try {
        rmSync(join(root, 'public', 'build', 'assets', 'app.js'));

        const result = runChecker(root);

        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /Manifest references missing assets/);
    } finally {
        cleanup(root);
    }
});

test('compiled asset check fails when a manifest is stale', () => {
    const root = createRepository();

    try {
        writeFileSync(join(root, 'public', 'build', 'manifest.json'), JSON.stringify({
            'resources/js/app.js': { file: 'assets/missing.js', isEntry: true },
        }));

        const result = runChecker(root);

        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /Manifest references missing assets/);
    } finally {
        cleanup(root);
    }
});

test('compiled asset check rejects manifest paths outside the build directory', () => {
    const root = createRepository();

    try {
        writeFileSync(join(root, 'public', 'build', 'manifest.json'), JSON.stringify({
            'resources/js/app.js': { file: '../assets/app.js', isEntry: true },
        }));

        const result = runChecker(root);

        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /outside public\/build\/assets/);
    } finally {
        cleanup(root);
    }
});

test('compiled asset check fails when a new generated asset is not versioned', () => {
    const root = createRepository();

    try {
        writeFileSync(join(root, 'public', 'build', 'assets', 'new-output.js'), 'new output');

        const result = runChecker(root);

        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /public\/build is not clean in Git/);
    } finally {
        cleanup(root);
    }
});

test('compiled asset check detects a stale build after rebuilding a real project CSS input with Vite', async () => {
    const root = mkdtempSync(join(tmpdir(), 'hrmotor-vite-asset-check-'));
    const input = join(root, 'resources', 'css', 'reports', 'leads-dashboard.css');

    try {
        mkdirSync(dirname(input), { recursive: true });
        writeFileSync(
            input,
            readFileSync(join(repositoryRoot, 'resources', 'css', 'reports', 'leads-dashboard.css')),
        );
        await runViteCssBuild(root, input);

        const build = join(root, 'public', 'build');
        const manifestPath = join(build, 'manifest.json');
        const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
        const cssAsset = Object.values(manifest).find((entry) => entry.file?.endsWith('.css'))?.file;

        assert.ok(cssAsset, 'Vite should publish a CSS asset in its manifest');
        writeFileSync(join(build, 'fonts-manifest.json'), JSON.stringify({
            version: 1,
            style: { file: cssAsset },
            preloads: [],
        }, null, 2));

        git(root, 'init', '-q');
        git(root, 'config', 'user.email', 'asset-check@example.invalid');
        git(root, 'config', 'user.name', 'Asset Check');
        git(root, 'add', '.');
        git(root, 'commit', '-qm', 'canonical Vite build');

        const clean = runChecker(root);
        assert.equal(clean.status, 0, clean.stderr);

        appendFileSync(input, '\n.asset-check-regression { color: rgb(1 2 3); }\n');
        await runViteCssBuild(root, input);

        const stale = runChecker(root);

        assert.notEqual(stale.status, 0);
        assert.match(stale.stderr, /Versioned build differs from HEAD/);
        assert.match(stale.stderr, /public\/build is not clean in Git/);
    } finally {
        cleanup(root);
    }
});
