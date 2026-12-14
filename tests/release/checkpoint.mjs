import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { copyFileSync, existsSync, mkdirSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const destination = path.resolve(process.argv[2] ?? '');
if (!process.argv[2] || existsSync(destination) || path.relative(root, destination).split(path.sep)[0] !== '..') {
    throw new Error('Supply a new checkpoint directory outside the repository.');
}
const git = (args, cwd = root) => execFileSync('git', ['-c', 'core.autocrlf=false', '-c', 'core.eol=lf', ...args],
    { cwd, maxBuffer: 64 * 1024 * 1024 });
const names = (buffer) => buffer.toString().split('\0').filter(Boolean);
const digest = (bytes) => createHash('sha256').update(bytes).digest('hex');
const allowed = /^(?:app|database\/migrations|docker|deployment|docs|resources|tests)\//;
const forbidden = /(?:^|\/)\.(?:env|git)(?:[./]|$)|\.(?:sqlite\d*|pem|pfx|mp4|zip|sql)(?:[.-]|$)|(?:^|\/)(?:credentials|secrets|node_modules|vendor|storage)(?:\/|$)/i;
const base = git(['rev-parse', 'HEAD']).toString().trim();
const candidate = path.join(destination, 'source');
const additions = path.join(destination, 'additions');
const baseExcluded = path.join(destination, 'base-excluded');
const delta = git(['diff', '--binary', '--full-index', 'HEAD', '--']);
const modified = names(git(['diff', '--name-only', '-z', 'HEAD', '--']));
const added = names(git(['ls-files', '--others', '--exclude-standard', '-z']));
for (const file of [...modified, ...added]) {
    if (forbidden.test(file) || (added.includes(file) && !allowed.test(file))) {
        throw new Error(`Review this path before checkpointing: ${file}`);
    }
}
mkdirSync(candidate, { recursive: true });
mkdirSync(additions);
const archive = path.join(destination, 'base.tar');
git(['archive', '--format=tar', `--output=${archive}`, base]);
execFileSync('tar', ['-xf', archive, '-C', candidate]);
// Include tracked CI files even when the release tar excludes them via export-ignore.
const missing = names(git(['ls-tree', '-r', '-z', '--full-tree', base])).map((entry) => entry.split('\t'));
for (const [metadata, file] of missing) {
    const output = path.join(candidate, file);
    if (existsSync(output)) continue;
    const [mode, kind, object] = metadata.split(' ');
    if (kind !== 'blob' || forbidden.test(file)) throw new Error(`Review excluded base path: ${file}`);
    mkdirSync(path.dirname(output), { recursive: true });
    const bytes = git(['cat-file', 'blob', object]);
    writeFileSync(output, bytes, { mode: mode === '100755' ? 0o755 : 0o644 });
    const backup = path.join(baseExcluded, file);
    mkdirSync(path.dirname(backup), { recursive: true });
    writeFileSync(backup, bytes, { mode: mode === '100755' ? 0o755 : 0o644 });
}
const patch = path.join(destination, 'tracked.patch');
writeFileSync(patch, delta);
if (delta.length) git(['apply', '--whitespace=nowarn', patch], candidate);
for (const file of added) {
    for (const folder of [additions, candidate]) {
        mkdirSync(path.dirname(path.join(folder, file)), { recursive: true });
        copyFileSync(path.join(root, file), path.join(folder, file));
    }
}
for (const file of [...modified, ...added]) {
    const local = path.join(root, file);
    const rebuilt = path.join(candidate, file);
    if (existsSync(local) !== existsSync(rebuilt)) throw new Error(`Missing reconstruction: ${file}`);
    if (!existsSync(local)) continue;
    const canonical = (file) => readFileSync(file).toString('utf8').replaceAll('\r\n', '\n');
    const bytes = readFileSync(rebuilt);
    if (file.endsWith('.sh') && bytes.includes('\r\n')) throw new Error(`Bash script requires LF: ${file}`);
    if (!readFileSync(local).equals(bytes)
        && (!/\.(?:md|yml|json|php|js|mjs|css)$/i.test(file) || added.includes(file) || canonical(local) !== canonical(rebuilt))) {
        throw new Error(`Reconstruction differs: ${file}`);
    }
}
function manifest(directory) {
    return readdirSync(directory, { withFileTypes: true })
        .sort((a, b) => a.name.localeCompare(b.name, 'en'))
        .flatMap((entry) => {
            const absolute = path.join(directory, entry.name);
            return entry.isDirectory() ? manifest(absolute) : [
                `${digest(readFileSync(absolute))}  ${path.relative(candidate, absolute).split(path.sep).join('/')}`,
            ];
        });
}
const listing = manifest(candidate).join('\n') + '\n';
writeFileSync(path.join(destination, 'source.sha256'), listing);
const result = { base, hash: digest(listing), modified: modified.length, added: added.length, candidate };
writeFileSync(path.join(destination, 'checkpoint.json'), JSON.stringify(result, null, 2) + '\n');
console.log(JSON.stringify(result));
