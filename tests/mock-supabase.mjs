// Local mock PostgREST/Storage server used only to verify the Supabase importer.
// Usage: node tests/mock-supabase.mjs (HTTPS on 127.0.0.1:9443 with /tmp/sb-cert.pem + /tmp/sb-key.pem)
import https from 'node:https';
import fs from 'node:fs';

const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');
const base = 'https://127.0.0.1:9443';
const tables = {
  brands: [{ id: '11111111-1111-4111-8111-111111111111', name: 'برند ایمپورت', slug: 'import-brand', logo_url: `${base}/storage/logo.png`, sort_order: 2 }],
  categories: [{ id: '22222222-2222-4222-8222-222222222222', name: 'دسته ایمپورت', slug: 'import-cat', sort_order: 1 }],
  vehicles: [{
    id: '33333333-3333-4333-8333-333333333333', slug: 'imported-car-2024', name: 'خودرو ایمپورت', model: 'M1', trim: 'Full',
    brand_id: '11111111-1111-4111-8111-111111111111', category_id: '22222222-2222-4222-8222-222222222222',
    year: 2024, price: 5000000000, price_visible: true, engine_cc: 1500, power_hp: 200, fuel_type: 'هیبرید',
    transmission: 'اتوماتیک', drivetrain: 'دیفرانسیل جلو', mileage: 1000, exterior_color: 'سفید', interior_color: 'مشکی',
    condition: 'new', status: 'available', description: 'توضیح ایمپورت', main_image: `${base}/storage/car.png`,
    gallery_json: [`${base}/storage/car.png`], technical_specs: [{ key: 'گارانتی', value: 'دارد' }],
    featured: true, show_on_home: true, sort_order: 9, seo_title: 'عنوان ایمپورت', meta_description: 'متا ایمپورت',
    image_alt: 'ایمپورت', created_at: '2026-01-02T03:04:05Z', updated_at: '2026-01-02T03:04:05Z'
  }],
  settings: [
    { key: 'contact', value: { phone: '02199999999', email: 'imp@test.local', address: 'آدرس ایمپورت', hours: '۸-۱۶', whatsapp: '989110000000' } },
    { key: 'assets', value: { logo: `${base}/storage/logo.png`, favicon: '', banner: `${base}/storage/car.png`, og_image: '' } },
    { key: 'content', value: { 'hero.title': 'عنوان ایمپورت' } }
  ],
  inquiries: [{ name: 'درخواست ایمپورت', phone: '09123334444', vehicle_name: 'خودرو ایمپورت', message: 'پیام ایمپورت', status: 'resolved', admin_note: 'یادداشت', created_at: '2026-02-03T04:05:06Z' }]
};

const server = https.createServer({
  key: fs.readFileSync('/tmp/sb-key.pem'),
  cert: fs.readFileSync('/tmp/sb-cert.pem'),
}, (req, res) => {
  const url = new URL(req.url, base);
  if (url.pathname.startsWith('/storage/')) {
    res.writeHead(200, { 'Content-Type': 'image/png' });
    res.end(png);
    return;
  }
  const m = url.pathname.match(/^\/rest\/v1\/([a-z_]+)$/);
  if (m && tables[m[1]]) {
    const offset = Number(url.searchParams.get('offset') || 0);
    const limit = Number(url.searchParams.get('limit') || 1000);
    const rows = tables[m[1]].slice(offset, offset + limit);
    res.writeHead(200, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(rows));
    return;
  }
  res.writeHead(404, { 'Content-Type': 'application/json' });
  res.end('{"message":"not found"}');
});
server.listen(9443, '127.0.0.1', () => console.log('mock supabase on 9443'));
