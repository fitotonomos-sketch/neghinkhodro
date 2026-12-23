import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';

// Builds the final deliverable ZIP files in release/.
// Run after: npm run build

const root = process.cwd();
const dist = path.join(root, 'dist');
const release = path.join(root, 'release');
const bundle = path.join(release, 'negin-khodro-hosting');

if (!fs.existsSync(dist)) {
  throw new Error('dist/ not found. Run npm run build first.');
}

fs.mkdirSync(release, { recursive: true });
fs.rmSync(bundle, { recursive: true, force: true });
fs.mkdirSync(path.join(bundle, 'public_html'), { recursive: true });

function copyRecursive(source, target) {
  const stat = fs.statSync(source);
  if (stat.isDirectory()) {
    fs.mkdirSync(target, { recursive: true });
    for (const entry of fs.readdirSync(source)) {
      copyRecursive(path.join(source, entry), path.join(target, entry));
    }
    return;
  }
  fs.copyFileSync(source, target);
}

copyRecursive(dist, path.join(bundle, 'public_html'));
fs.copyFileSync(path.join(root, 'backend', '_private', 'database.sql'), path.join(bundle, 'database.sql'));
if (fs.existsSync(path.join(root, 'INSTALL.md'))) {
  fs.copyFileSync(path.join(root, 'INSTALL.md'), path.join(bundle, 'INSTALL.md'));
}
if (fs.existsSync(path.join(root, 'README.md'))) {
  fs.copyFileSync(path.join(root, 'README.md'), path.join(bundle, 'README.md'));
}

const publicZip = path.join(release, 'negin-khodro-public_html.zip');
const fullZip = path.join(release, 'negin-khodro-hosting.zip');
for (const zip of [publicZip, fullZip]) {
  if (fs.existsSync(zip)) fs.rmSync(zip);
}

execFileSync('zip', ['-r', '-q', '-X', publicZip, '.'], { cwd: dist, stdio: 'inherit' });
execFileSync('zip', ['-r', '-q', '-X', fullZip, 'negin-khodro-hosting'], { cwd: release, stdio: 'inherit' });

const size = (file) => `${(fs.statSync(file).size / 1024 / 1024).toFixed(2)} MB`;
console.log('Release packages created:');
console.log(`- ${path.relative(root, publicZip)} (${size(publicZip)}) -> upload contents to public_html`);
console.log(`- ${path.relative(root, fullZip)} (${size(fullZip)}) -> complete bundle with database.sql and INSTALL.md`);
