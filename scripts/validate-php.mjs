import fs from 'node:fs';
import path from 'node:path';
import Engine from 'php-parser';

const root = process.cwd();
const targets = ['app', 'bootstrap', 'config', 'database', 'routes', 'tests'];
const files = ['artisan', 'public/index.php'];

function collect(directory) {
    if (!fs.existsSync(directory)) return;
    for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
        const fullPath = path.join(directory, entry.name);
        if (entry.isDirectory()) collect(fullPath);
        else if (entry.name.endsWith('.php')) files.push(path.relative(root, fullPath));
    }
}

targets.forEach((target) => collect(path.join(root, target)));

const parser = new Engine({
    parser: { extractDoc: true, php7: true, suppressErrors: false },
    ast: { withPositions: true },
});

let failed = 0;
for (const file of files.sort()) {
    try {
        parser.parseCode(fs.readFileSync(path.join(root, file), 'utf8'), file);
    } catch (error) {
        failed += 1;
        console.error(`✗ ${file}: ${error.message}`);
    }
}

if (failed) {
    console.error(`\n${failed} PHP file(s) failed syntax validation.`);
    process.exit(1);
}

console.log(`✓ PHP syntax validated for ${files.length} files (static parser; runtime tests still require PHP).`);
