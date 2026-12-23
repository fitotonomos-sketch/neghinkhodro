import fs from 'node:fs';
import path from 'node:path';

// Copies the plain PHP backend (API, private libs, installer, SQL, .htaccess files)
// into dist/ so the built folder is a complete upload package for public_html.

const root = process.cwd();
const dist = path.join(root, 'dist');
const backend = path.join(root, 'backend');

function copyRecursive(source, target, filter = () => true) {
  const stat = fs.statSync(source);
  if (stat.isDirectory()) {
    fs.mkdirSync(target, { recursive: true });
    for (const entry of fs.readdirSync(source)) {
      const from = path.join(source, entry);
      const to = path.join(target, entry);
      if (!filter(from, entry)) continue;
      copyRecursive(from, to, filter);
    }
    return;
  }
  fs.mkdirSync(path.dirname(target), { recursive: true });
  fs.copyFileSync(source, target);
}

if (!fs.existsSync(dist)) {
  throw new Error('Astro output directory was not found. Run astro build first.');
}
if (!fs.existsSync(backend)) {
  throw new Error('Backend source directory was not found: backend/');
}

// Never ship local secrets, lock files, logs or backups from the development machine.
const excluded = new Set(['config.php', 'installed.lock']);
const skipPath = (fullPath) => {
  const base = path.basename(fullPath);
  if (excluded.has(base)) return true;
  if (/\.(zip|log|sql\.bak)$/i.test(base)) return true;
  return false;
};

copyRecursive(backend, dist, (fullPath) => !skipPath(fullPath));

// Ensure runtime directories exist even when empty.
for (const dir of ['uploads', '_private/backups', '_private/logs']) {
  fs.mkdirSync(path.join(dist, dir), { recursive: true });
}

// Keep-empty markers so ZIP tools and FTP clients keep the directories.
for (const dir of ['uploads', '_private/backups', '_private/logs']) {
  const keep = path.join(dist, dir, '.gitkeep');
  if (!fs.existsSync(keep)) fs.writeFileSync(keep, '');
}

// Ensure dotfiles from public/ are present (Astro may omit them on some tools).
fs.copyFileSync(path.join(root, 'public', '.htaccess'), path.join(dist, '.htaccess'));

// Remove stale local config if an older build produced one.
for (const stale of ['_private/config.php', '_private/installed.lock', '_private/sitemap-config.php']) {
  const target = path.join(dist, stale);
  if (fs.existsSync(target)) fs.rmSync(target);
}

const required = [
  'index.html',
  'vehicles/index.html',
  'vehicle/index.html',
  'about/index.html',
  'contact/index.html',
  'guide/index.html',
  'privacy/index.html',
  'terms/index.html',
  'modiriyat/index.html',
  'sitemap.xml',
  'robots.txt',
  'healthz.json',
  '.htaccess',
  'vehicle.php',
  'sitemap.php',
  'install.php',
  'api/index.php',
  '_private/.htaccess',
  '_private/database.sql',
  '_private/config.sample.php',
  '_private/lib/bootstrap.php',
  '_private/lib/auth.php',
  '_private/lib/backup.php',
  'uploads/.htaccess',
];

for (const file of required) {
  if (!fs.existsSync(path.join(dist, file))) {
    throw new Error(`Deployment file is missing: dist/${file}`);
  }
}

console.log('Static + PHP hosting package prepared successfully.');
console.log('Output: dist/ (upload its CONTENTS to public_html)');
console.log('Hosting runtime: Apache + mod_rewrite + PHP 8.4 + MySQL 8. No Node.js, Composer or SSH needed.');
