// Functional and security smoke test for the PHP/MySQL backend.
// Usage: start the built site with PHP (or a dev server) and run: node tests/api-smoke.mjs
// Requires a freshly installed database with admin@test.local / TestPass12345 (see INSTALL.md).

const BASE = process.env.BASE_URL || 'http://127.0.0.1:8099';
let pass = 0, fail = 0;
function check(name, cond, extra = '') {
  if (cond) { pass++; console.log('PASS', name); }
  else { fail++; console.log('FAIL', name, extra); }
}

function makeClient() {
  let cookie = '';
  return async function req(method, path, { body, csrf, form } = {}) {
    const headers = { Accept: 'application/json' };
    if (cookie) headers.Cookie = cookie;
    if (csrf) headers['X-CSRF-Token'] = csrf;
    let payload;
    if (form) payload = form;
    else if (body !== undefined) { headers['Content-Type'] = 'application/json'; payload = JSON.stringify(body); }
    const res = await fetch(BASE + path, { method, headers, body: payload });
    const setCookies = res.headers.getSetCookie ? res.headers.getSetCookie() : [];
    for (const c of setCookies) {
      const pair = c.split(';')[0];
      cookie = pair.endsWith('=') ? '' : pair;
    }
    const text = await res.text();
    let json = null;
    try { json = JSON.parse(text); } catch {}
    return { status: res.status, json, text, headers: res.headers };
  };
}

const pub = makeClient();
const admin = makeClient();
const editor = makeClient();

let r = await pub('GET', '/api/public/vehicles');
check('public vehicles 200', r.status === 200 && r.json.vehicles.length === 5, `${r.status} ${r.json?.vehicles?.length}`);

r = await pub('GET', '/api/public/csrf');
const pubCsrf = r.json.token;
check('public csrf issued', typeof pubCsrf === 'string' && pubCsrf.length === 64);

r = await pub('POST', '/api/public/inquiries', { body: { name: 'Ali', phone: '09121234567', vehicle_name: 'تست', message: 'سلام' } });
check('public inquiry without csrf blocked', r.status === 419, String(r.status));

r = await pub('POST', '/api/public/inquiries', { csrf: pubCsrf, body: { name: 'A', phone: '12', vehicle_name: '', message: 'x' } });
check('public inquiry validation', r.status === 422, String(r.status));

r = await pub('POST', '/api/public/inquiries', { csrf: pubCsrf, body: { name: 'تماس تست', phone: '۰۹۱۲۱۲۳۴۵۶۷', vehicle_name: 'مشاوره خرید خودرو', message: 'پیام تست <script>alert(1)</script>', website: '' } });
check('public inquiry created', r.status === 201 && r.json.ok, `${r.status} ${r.text}`);

r = await pub('POST', '/api/public/inquiries', { csrf: pubCsrf, body: { name: 'ربات', phone: '09120000000', vehicle_name: 'x', message: 'spam', website: 'http://spam' } });
check('honeypot accepted silently', r.status === 201, String(r.status));

r = await pub('GET', "/api/public/vehicles/'%20OR%201=1--");
check('slug injection returns 404', r.status === 404, String(r.status));

r = await admin('GET', '/api/public/csrf');
let adminCsrf = r.json.token;

r = await admin('POST', '/api/admin/auth/login', { csrf: adminCsrf, body: { email: "admin@test.local' OR '1'='1", password: 'wrong' } });
check('login injection rejected', r.status === 401 || r.status === 422, String(r.status));

r = await admin('POST', '/api/admin/auth/login', { csrf: adminCsrf, body: { email: 'admin@test.local', password: 'WrongPass123' } });
check('login wrong password 401', r.status === 401, String(r.status));

r = await admin('POST', '/api/admin/auth/login', { csrf: adminCsrf, body: { email: 'admin@test.local', password: 'TestPass12345' } });
check('login success', r.status === 200 && r.json.admin.role === 'super_admin', `${r.status} ${r.text}`);
adminCsrf = r.json.admin.csrf_token;

r = await admin('GET', '/api/admin/auth/session');
check('session authenticated', r.json.authenticated === true && r.json.admin.email === 'admin@test.local');

r = await admin('GET', '/api/admin/bootstrap');
check('bootstrap', r.status === 200 && r.json.vehicles.length === 6 && r.json.brands.length === 6 && r.json.categories.length === 3 && Object.keys(r.json.settings).length === 8 && r.json.inquiries.length >= 1, `${r.status}`);
check('bootstrap inquiry stored', r.json.inquiries.some(i => i.name === 'تماس تست' && i.phone === '09121234567' && i.status === 'pending'));
const firstBrand = r.json.brands[0];
const firstCategory = r.json.categories[0];

r = await admin('POST', '/api/admin/vehicles', { csrf: adminCsrf, body: { name: '<script>alert(1)</script> خودرو تست', model: 'X1', price: 123456789, price_visible: false, year: 2024, status: 'available', condition: 'new', brand_id: firstBrand.id, category_id: firstCategory.id, featured: true, show_on_home: true, gallery_json: ['/images/showroom-banner.jpg', 'javascript:alert(1)'], technical_specs: [{ key: 'رنگ', value: '<b>سفید</b>' }], description: 'توضیح <img src=x onerror=alert(1)>' } });
check('vehicle create', r.status === 201 && r.json.vehicle?.id, `${r.status} ${r.text}`);
const newVehicle = r.json.vehicle;
const newSlug = newVehicle.slug;

r = await admin('POST', '/api/admin/vehicles', { csrf: adminCsrf, body: { name: '' } });
check('vehicle create requires name', r.status === 422, String(r.status));
r = await admin('POST', '/api/admin/vehicles', { body: { name: 'no csrf' } });
check('admin write without csrf blocked', r.status === 419, String(r.status));

r = await pub('GET', `/api/public/vehicles/${encodeURIComponent(newSlug)}`);
check('new vehicle public with hidden price', r.status === 200 && r.json.vehicle.price === null && r.json.vehicle.price_visible === false && r.json.vehicle.gallery.length === 1, `${r.status} ${JSON.stringify(r.json?.vehicle?.price)}`);
check('xss field preserved as data', r.json.vehicle.name.includes('<script>'));

let res = await fetch(`${BASE}/vehicle/${encodeURIComponent(newSlug)}/`);
let html = await res.text();
check('vehicle.php renders 200', res.status === 200 && html.includes('id="vehicle-title"'));
check('vehicle.php escapes xss', !html.includes('<script>alert(1)</script>') && html.includes('&lt;script&gt;alert(1)&lt;/script&gt;'));
check('vehicle.php escapes onerror', !html.includes('<img src=x onerror='));

res = await fetch(`${BASE}/sitemap.xml`);
let sm = await res.text();
check('sitemap contains new slug', sm.includes(`/vehicle/${encodeURIComponent(newSlug)}/`));

r = await admin('PATCH', `/api/admin/vehicles/${newVehicle.id}`, { csrf: adminCsrf, body: { status: 'unavailable', seo_title: 'عنوان جدید' } });
check('vehicle patch', r.status === 200 && r.json.vehicle.status === 'unavailable', `${r.status} ${r.text}`);
r = await pub('GET', `/api/public/vehicles/${encodeURIComponent(newSlug)}`);
check('unavailable hidden from public', r.status === 404);
res = await fetch(`${BASE}/vehicle/${encodeURIComponent(newSlug)}/`);
check('vehicle.php 404 for unavailable', res.status === 404);
r = await admin('PATCH', `/api/admin/vehicles/${newVehicle.id}`, { csrf: adminCsrf, body: { status: 'available', price: 100 } });
check('vehicle patch price', r.status === 200 && Number(r.json.vehicle.price) === 100);
r = await admin('PATCH', '/api/admin/vehicles/not-a-uuid', { csrf: adminCsrf, body: { status: 'available' } });
check('invalid vehicle id handled', r.status === 404, String(r.status));

r = await admin('POST', '/api/admin/brands', { csrf: adminCsrf, body: { name: 'برند تست' } });
check('brand create', r.status === 201 && r.json.item?.id);
const testBrand = r.json.item;
r = await admin('DELETE', `/api/admin/brands/${firstBrand.id}`, { csrf: adminCsrf });
check('brand in use cannot delete', r.status === 409, String(r.status));
r = await admin('DELETE', `/api/admin/brands/${testBrand.id}`, { csrf: adminCsrf });
check('brand delete', r.status === 200);
r = await admin('POST', '/api/admin/categories', { csrf: adminCsrf, body: { name: 'دسته تست' } });
check('category create', r.status === 201);
const testCategory = r.json.item;
r = await admin('DELETE', `/api/admin/categories/${testCategory.id}`, { csrf: adminCsrf });
check('category delete', r.status === 200);

r = await admin('PUT', '/api/admin/settings/contact', { csrf: adminCsrf, body: { value: { phone: '02100000000', email: 'x@y.z', address: 'نشانی تست', hours: '9-18', whatsapp: '989120000000' } } });
check('settings update', r.status === 200);
r = await pub('GET', '/api/public/settings');
check('settings reflected publicly', r.json.settings.contact.phone === '02100000000');
r = await admin('PUT', '/api/admin/settings/evil', { csrf: adminCsrf, body: { value: { a: 1 } } });
check('invalid setting key rejected', r.status === 422, String(r.status));

let inq = (await admin('GET', '/api/admin/bootstrap')).json.inquiries.find(i => i.name === 'تماس تست');
r = await admin('PATCH', `/api/admin/inquiries/${inq.id}`, { csrf: adminCsrf, body: { status: 'resolved', admin_note: 'پیگیری شد' } });
check('inquiry update', r.status === 200);
inq = (await admin('GET', '/api/admin/bootstrap')).json.inquiries.find(i => i.id === inq.id);
check('inquiry fields updated', inq.status === 'resolved' && inq.admin_note === 'پیگیری شد');
r = await admin('DELETE', `/api/admin/inquiries/${inq.id}`, { csrf: adminCsrf });
check('inquiry delete', r.status === 200);

const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');
let fd = new FormData();
fd.append('file', new Blob([png], { type: 'image/png' }), 'pixel.png');
r = await admin('POST', '/api/admin/uploads', { csrf: adminCsrf, form: fd });
check('upload image', r.status === 201 && r.json.url?.startsWith('/uploads/'), `${r.status} ${r.text}`);
const uploadedUrl = r.json.url;

fd = new FormData();
fd.append('file', new Blob(['<?php echo 1; ?>'], { type: 'application/x-php' }), 'evil.php');
r = await admin('POST', '/api/admin/uploads', { csrf: adminCsrf, form: fd });
check('php upload rejected', r.status === 422, String(r.status));

fd = new FormData();
fd.append('file', new Blob([Buffer.from('not an image')], { type: 'image/png' }), 'fake.png');
r = await admin('POST', '/api/admin/uploads', { csrf: adminCsrf, form: fd });
check('fake image rejected', r.status === 422, String(r.status));

r = await admin('POST', '/api/admin/backups', { csrf: adminCsrf });
check('backup create', r.status === 201 && r.json.backup?.name, `${r.status} ${r.text}`);
const backupName = r.json.backup.name;
r = await admin('GET', '/api/admin/backups');
check('backup list', r.status === 200 && r.json.backups.some(b => b.name === backupName));
r = await admin('GET', `/api/admin/backups/${encodeURIComponent(backupName)}/download`);
check('backup download', r.status === 200 && r.text.startsWith('PK'), `${r.status} ${r.text.slice(0,5)}`);

r = await admin('POST', '/api/admin/admins', { csrf: adminCsrf, body: { name: 'ویرایشگر', email: 'editor@test.local', password: 'EditorPass123', role: 'editor' } });
check('admin create editor', r.status === 201 && r.json.id, `${r.status} ${r.text}`);
const editorId = r.json.id;

r = await editor('GET', '/api/public/csrf');
let edCsrf = r.json.token;
r = await editor('POST', '/api/admin/auth/login', { csrf: edCsrf, body: { email: 'editor@test.local', password: 'EditorPass123' } });
check('editor login', r.status === 200 && r.json.admin.role === 'editor');
edCsrf = r.json.admin.csrf_token;
r = await editor('PUT', '/api/admin/settings/contact', { csrf: edCsrf, body: { value: { phone: '1' } } });
check('editor cannot change settings', r.status === 403, String(r.status));
r = await editor('GET', '/api/admin/backups');
check('editor cannot manage backups', r.status === 403, String(r.status));
r = await editor('GET', '/api/admin/admins');
check('editor cannot manage admins', r.status === 403, String(r.status));
r = await editor('POST', '/api/admin/vehicles', { csrf: edCsrf, body: { name: 'خودرو دوم تست' } });
check('editor can create vehicle', r.status === 201, `${r.status} ${r.text}`);
const editorVehicleId = r.json.vehicle.id;

r = await admin('PATCH', `/api/admin/admins/${editorId}`, { csrf: adminCsrf, body: { role: 'admin' } });
check('admin role update', r.status === 200);
r = await admin('DELETE', '/api/admin/admins/1', { csrf: adminCsrf });
check('admin cannot delete self', r.status === 422, String(r.status));
r = await admin('DELETE', `/api/admin/admins/${editorId}`, { csrf: adminCsrf });
check('admin delete editor', r.status === 200);
r = await editor('GET', '/api/admin/bootstrap');
check('deleted admin session revoked', r.status === 401, String(r.status));

r = await admin('POST', '/api/admin/account/password', { csrf: adminCsrf, body: { current_password: 'wrong', new_password: 'NewPass12345' } });
check('password change wrong current rejected', r.status === 422);
r = await admin('POST', '/api/admin/account/password', { csrf: adminCsrf, body: { current_password: 'TestPass12345', new_password: 'NewPass12345' } });
check('password change ok', r.status === 200);
const admin2 = makeClient();
r = await admin2('GET', '/api/public/csrf');
r = await admin2('POST', '/api/admin/auth/login', { csrf: r.json.token, body: { email: 'admin@test.local', password: 'NewPass12345' } });
check('login with new password', r.status === 200);
const admin2Csrf = r.json.admin.csrf_token;
r = await admin2('POST', '/api/admin/account/password', { csrf: admin2Csrf, body: { current_password: 'NewPass12345', new_password: 'TestPass12345' } });
check('password restored', r.status === 200);

r = await admin('POST', '/api/admin/vehicles/bulk-delete', { csrf: adminCsrf, body: { ids: [newVehicle.id, editorVehicleId] } });
check('bulk delete', r.status === 200 && r.json.deleted === 2, `${r.status} ${r.text}`);

r = await admin('POST', '/api/admin/auth/logout', { csrf: adminCsrf });
check('logout', r.status === 200);
r = await admin('GET', '/api/admin/bootstrap');
check('bootstrap after logout 401', r.status === 401, String(r.status));

console.log(`\nSUMMARY pass=${pass} fail=${fail}`);
console.log('NOTE: uploaded file URL for manual check:', uploadedUrl);
process.exit(fail ? 1 : 0);
