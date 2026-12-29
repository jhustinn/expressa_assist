import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const pkgDir = path.resolve(__dirname, '..');
const pkgPath = path.join(pkgDir, 'package.json');
const backupPath = path.join(pkgDir, '.package.dev.json');

const mode = process.argv[2];

if (mode === '--prepare') {
    const raw = fs.readFileSync(pkgPath, 'utf8');
    fs.writeFileSync(backupPath, raw, 'utf8');

    const pkg = JSON.parse(raw);
    pkg.main = './dist/index.js';
    pkg.module = './dist/index.js';
    pkg.types = './dist/index.d.ts';
    pkg.exports = {
        '.': {
            types: './dist/index.d.ts',
            import: './dist/index.js',
        },
    };
    delete pkg.publishConfig;
    delete pkg.scripts.prepack;
    delete pkg.scripts.postpack;

    fs.writeFileSync(pkgPath, JSON.stringify(pkg, null, 4) + '\n', 'utf8');
    console.log('[ai-assist] Prepared package.json for dist publication.');
} else if (mode === '--restore') {
    if (fs.existsSync(backupPath)) {
        const raw = fs.readFileSync(backupPath, 'utf8');
        fs.writeFileSync(pkgPath, raw, 'utf8');
        fs.unlinkSync(backupPath);
        console.log('[ai-assist] Restored development package.json.');
    }
} else {
    console.error('Usage: node scripts/prepare-pack.mjs --prepare|--restore');
    process.exit(1);
}
