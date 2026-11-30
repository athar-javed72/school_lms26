import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';

const manifestPath = path.resolve('public/build/manifest.json');

if (!fs.existsSync(manifestPath)) {
    console.error(`Missing Vite manifest at ${manifestPath}. Run "npm run build" first.`);
    process.exit(1);
}

const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));

const budgets = {
    'resources/js/portal.js': 60 * 1024,
    'resources/js/app.js': 120 * 1024,
    'resources/css/app.css': 50 * 1024,
    'resources/css/print.css': 50 * 1024,
    'resources/css/pdf.css': 50 * 1024,
};

function collectEntryFiles(entryKey, visitedEntries = new Set(), collectedFiles = new Set()) {
    if (visitedEntries.has(entryKey)) {
        return { missing: false, files: collectedFiles };
    }
    visitedEntries.add(entryKey);

    const entry = manifest[entryKey];
    if (!entry) {
        return { missing: true, files: collectedFiles };
    }

    if (entry.file) {
        collectedFiles.add(entry.file);
    }
    for (const cssFile of entry.css || []) {
        collectedFiles.add(cssFile);
    }
    for (const imp of entry.imports || []) {
        const res = collectEntryFiles(imp, visitedEntries, collectedFiles);
        if (res.missing) {
            return res;
        }
    }

    return { missing: false, files: collectedFiles };
}

let failed = false;

console.log('Bundle size budget check (gzip):');
for (const [entryKey, limitBytes] of Object.entries(budgets)) {
    const { missing, files } = collectEntryFiles(entryKey);

    if (missing) {
        console.error(`  FAIL  ${entryKey}: missing from manifest or build output`);
        failed = true;
        continue;
    }

    let raw = 0;
    let gzip = 0;

    for (const relFile of files) {
        const fullPath = path.resolve('public/build', relFile);
        if (!fs.existsSync(fullPath)) {
            console.error(`  FAIL  ${entryKey}: missing asset ${fullPath}`);
            failed = true;
            continue;
        }
        const buf = fs.readFileSync(fullPath);
        raw += buf.length;
        gzip += zlib.gzipSync(buf, { level: 9 }).length;
    }

    const gzipKb = (gzip / 1024).toFixed(2);
    const rawKb = (raw / 1024).toFixed(2);
    const limitKb = (limitBytes / 1024).toFixed(0);
    const status = gzip <= limitBytes ? 'PASS' : 'FAIL';

    if (gzip > limitBytes) {
        failed = true;
    }

    console.log(`  ${status}  ${entryKey}: ${gzipKb} KB gzip (${rawKb} KB raw) / ${limitKb} KB budget`);
}

if (failed) {
    process.exit(1);
}
