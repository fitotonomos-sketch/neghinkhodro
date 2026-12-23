import type { APIRoute } from 'astro';

// Static fallback sitemap. On Apache, the .htaccess rule serves sitemap.php,
// which lists the live inventory from MySQL including newly published vehicles.
export const prerender = true;

const xmlEscape = (value: string) => value
  .replace(/&/g, '&amp;')
  .replace(/</g, '&lt;')
  .replace(/>/g, '&gt;')
  .replace(/"/g, '&quot;')
  .replace(/'/g, '&apos;');

export const GET: APIRoute = ({ site }) => {
  const configuredOrigin = import.meta.env.PUBLIC_SITE_URL || site?.origin || 'https://neghinkhodro.com';
  const origin = new URL(configuredOrigin).origin;
  const staticPaths = ['/', '/vehicles/', '/about/', '/guide/', '/contact/', '/privacy/', '/terms/'];
  const body = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${staticPaths.map((path) => `<url><loc>${xmlEscape(`${origin}${path}`)}</loc></url>`).join('')}</urlset>`;

  return new Response(body, {
    headers: {
      'Content-Type': 'application/xml; charset=utf-8',
      'Cache-Control': 'public, max-age=300, stale-while-revalidate=600',
    },
  });
};
