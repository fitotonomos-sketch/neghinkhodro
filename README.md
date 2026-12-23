# نگین خودرو | Negin Khodro

وب‌سایت نمایشگاه نگین خودرو با **فرانت‌اند استاتیک (Astro + React + Tailwind)** و **بک‌اند PHP خالص + MySQL 8**، آماده میزبانی روی هاست اشتراکی لینوکس (Apache) بدون Node.js، Composer، SSH یا Supabase.

## معماری

- **فرانت‌اند استاتیک:** صفحه اصلی، فهرست خودروها، صفحات محتوایی و پوسته پنل مدیریت در زمان Build به HTML/CSS/JS تبدیل می‌شوند. موجودی خودروها و تنظیمات از APIهای PHP خوانده می‌شوند.
- **بک‌اند PHP خالص:** نقطه ورود واحد `api/index.php` برای همه APIها؛ کتابخانه‌های خصوصی در `_private/lib/`؛ بدون هیچ وابستگی Composer.
- **صفحات خودرو:** مسیر `/vehicle/<slug>/` با Apache Rewrite به `vehicle.php` می‌رسد؛ محتوای کامل، عنوان، توضیحات، Canonical، Open Graph و JSON-LD از MySQL تولید می‌شود و افزودن/ویرایش خودرو نیازی به Build مجدد ندارد.
- **Sitemap:** `sitemap.php` نقشه سایت زنده را از MySQL می‌سازد.
- **احراز هویت:** نشست PHP با کوکی امن، CSRF، محدودیت تلاش ورود و سه نقش `super_admin` / `admin` / `editor`.
- **فایل‌ها:** تصاویر آپلودی در `public_html/uploads/` ذخیره می‌شوند (اجرای PHP در آن مسدود است).
- **بکاپ:** ZIP شامل دامپ کامل دیتابیس + فایل‌های `uploads` با PHP خالص؛ قابل اجرا از پنل مدیریت یا Cron Job.
- **انتقال Supabase:** ابزار یک‌باره در نصب‌کننده/API/CLI برای انتقال داده‌ها و دانلود تصاویر از Supabase Storage.

## ساختار پروژه (توسعه)

```
src/                    کد فرانت‌اند Astro/React
public/                 فایل‌های استاتیک و .htaccess ریشه
backend/                بک‌اند PHP، SQL، نصب‌کننده، لایه‌ها (در Build داخل dist کپی می‌شود)
scripts/                اعتبارسنجی Build، آماده‌سازی dist و ساخت ZIP
tests/                  تست دود API و سرور شبیه‌سازی Supabase
INSTALL.md              راهنمای کامل نصب، امنیت، بکاپ و انتقال داده
```

## ساخت (فقط روی کامپیوتر توسعه)

```bash
cp .env.example .env     # PUBLIC_SITE_URL=https://your-domain.com
npm ci
npm run build            # dist/ آماده آپلود + بک‌اند PHP
npm run package          # release/*.zip
```

## استقرار

راهنمای کامل در [INSTALL.md](INSTALL.md) است. خلاصه: محتوای `public_html` بسته را در `public_html` هاست آپلود کنید، یک بار `/install.php` را در مرورگر اجرا کنید، سپس `install.php` را حذف کنید و کرون بکاپ را تنظیم کنید.

## تست‌ها (محیط توسعه)

```bash
node tests/api-smoke.mjs   # نیازمند سرور PHP در حال اجرا و نصب تازه با admin@test.local
```
