import fs from 'node:fs';
import path from 'node:path';

// Validates the optional PUBLIC_SITE_URL used for canonical URLs, sitemap and robots.txt.
// The static build no longer needs any database credentials or Supabase keys.
const root = process.cwd();
const envPath = path.join(root, '.env');
const values = {};
const envText = fs.existsSync(envPath) ? fs.readFileSync(envPath, 'utf8') : '';
for (const line of envText.split(/\r?\n/)) {
  const trimmed = line.trim();
  if (!trimmed || trimmed.startsWith('#')) continue;
  const match = trimmed.match(/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/);
  if (!match) continue;
  let value = match[2].trim();
  if ((value.startsWith('"') && value.endsWith('"')) || (value.startsWith("'") && value.endsWith("'"))) value = value.slice(1, -1);
  values[match[1]] = value;
}

const siteUrl = (process.env.PUBLIC_SITE_URL || values.PUBLIC_SITE_URL || 'https://neghinkhodro.com').trim().replace(/\/$/, '');

try {
  const url = new URL(siteUrl);
  if (!['https:', 'http:'].includes(url.protocol) || url.pathname !== '/' || url.username || url.password || url.search || url.hash) {
    throw new Error('invalid');
  }
} catch {
  throw new Error('PUBLIC_SITE_URL must be a valid origin such as https://example.com. Check .env.');
}

console.log(`Static build configuration validated for ${siteUrl}.`);
