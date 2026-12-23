# راهنمای نصب و استقرار نگین خودرو روی هاست اشتراکی لینوکس

این نسخه برای **هاست اشتراکی Apache + PHP 8.4 + MySQL 8** بازنویسی شده است:

- فرانت‌اند خروجی استاتیک (HTML/CSS/JS) است و به Node.js یا رندر دائمی نیاز ندارد.
- بک‌اند PHP خالص است: بدون Composer، بدون فریم‌ورک و بدون نیاز به SSH.
- دیتابیس از Supabase به **MySQL داخلی هاست** منتقل شده است.
- احراز هویت، نشست‌ها، نقش‌های مدیران، APIها، آپلود فایل‌ها، بکاپ‌گیری و Sitemap همگی با PHP/MySQL خود هاست کار می‌کنند.
- هیچ وابستگی عملیاتی به Supabase یا Render وجود ندارد. Supabase فقط یک ابزار **انتقال یک‌باره داده** در نصب‌کننده است.

---

## ۱) پیش‌نیازهای هاست

| مورد | مقدار |
|---|---|
| وب‌سرور | Apache (یا LiteSpeed سازگار) با `.htaccess` و `mod_rewrite` |
| PHP | نسخه ۸.۴ (حداقل ۸.۱) با افزونه‌های `pdo_mysql`، `mbstring`، `json`، `fileinfo`، `curl`، `zip`، `session`، `openssl` |
| دیتابیس | MySQL 8 (سازگار با MariaDB 10.6+) با `utf8mb4` |
| SSL | گواهی HTTPS فعال روی دامنه |
| کرون | حداقل یک کرون‌جاب برای بکاپ خودکار (اختیاری ولی توصیه‌شده) |
| SSH / Composer / Node | **لازم نیست** |

محدودیت‌های پیشنهادی PHP: `upload_max_filesize = 8M` و `post_max_size = 10M` (سقف آپلود تصویر در برنامه ۵ مگابایت است).
اگر `ZipArchive` فعال نباشد، بکاپ‌گیری از پنل مدیریت کار نمی‌کند؛ آن را از بخش PHP Selector کنترل‌پنل فعال کنید.

---

## ۲) محتوای بسته تحویلی

فایل `negin-khodro-hosting.zip` شامل این موارد است:

```
negin-khodro-hosting/
├── public_html/            ← تمام محتوای این پوشه را در public_html هاست آپلود کنید
│   ├── index.html
│   ├── about/  contact/  guide/  privacy/  terms/  vehicles/  vehicle/  modiriyat/
│   ├── _astro/             ← فایل‌های CSS و JavaScript ساخته‌شده
│   ├── images/             ← تصاویر پیش‌فرض سایت
│   ├── uploads/            ← محل ذخیره تصاویر آپلودی پنل مدیریت (با .htaccess محافظت‌شده)
│   ├── api/index.php       ← نقطه ورود همه APIهای عمومی، مدیریتی و کرون
│   ├── vehicle.php         ← رندر سمت سرور صفحات خودرو + متادیتای SEO
│   ├── sitemap.php         ← Sitemap زنده از MySQL
│   ├── install.php         ← نصب‌کننده تحت وب (بعد از نصب حتماً حذف شود)
│   ├── .htaccess           ← مسیرها، بازنویسی‌ها، هدرهای امنیتی و کش
│   └── _private/           ← فایل‌های خصوصی (از HTTP مسدود است): کتابخانه‌ها، database.sql، config.sample.php، backups/، logs/
├── database.sql            ← نسخه جداگانه فایل SQL (همین فایل داخل _private/database.sql هم هست)
├── INSTALL.md              ← همین راهنما
└── README.md
```

> فایل `negin-khodro-public_html.zip` نسخه سبک‌تر است که فقط محتوای `public_html` را دارد و مستقیماً در `public_html` استخراج می‌شود. فایل SQL و راهنما را از بسته کامل بردارید.

---

## ۳) نصب گام‌به‌گام (بدون SSH)

### گام ۱: ساخت دیتابیس MySQL
در کنترل‌پنل هاست (cPanel / DirectAdmin / Plesk) یک دیتابیس MySQL و یک کاربر بسازید و کاربر را با دسترسی کامل به دیتابیس متصل کنید. این سه مقدار را یادداشت کنید:
`نام دیتابیس`، `نام کاربری`، `رمز عبور`. میزبان معمولاً `localhost` و پورت `3306` است.

### گام ۲: آپلود فایل‌ها
- از فایل‌های فعلی `public_html` نسخه پشتیبان بگیرید.
- محتوای پوشه `public_html` بسته را در `public_html` هاست آپلود کنید (خود پوشه `public_html` را به‌عنوان زیرپوشه آپلود نکنید).
- مطمئن شوید فایل‌های مخفی `.htaccess` (در ریشه، در `_private` و در `uploads`) نیز آپلود شده‌اند.
- پوشه‌های `_private/backups`، `_private/logs` و `uploads` باید قابل نوشتن باشند (معمولاً `755`).

### گام ۳: اجرای نصب‌کننده
در مرورگر آدرس زیر را باز کنید:

```
https://YOUR-DOMAIN.COM/install.php
```

فرم را پر کنید:
1. **آدرس کامل سایت** (مثل `https://negin-khodro.com`)
2. **اطلاعات دیتابیس** (گام ۱)
3. **حساب مدیر ارشد**: ایمیل، نام و رمز عبور حداقل ۸ نویسه
4. **انتقال از Supabase (اختیاری)**: اگر سایت قبلی داده واقعی در Supabase دارد، آدرس پروژه و کلید را وارد کنید (بخش ۵ را ببینید).

با زدن «شروع نصب» برنامه این کارها را انجام می‌دهد:
- اجرای `database.sql` و ساخت جدول‌ها و داده‌های اولیه
- ساخت `_private/config.php` با کلید کرون تصادفی
- ساخت حساب مدیر ارشد با رمز هش‌شده (`password_hash`)
- انتقال داده‌ها/تصاویر Supabase در صورت وارد کردن اطلاعات
- ساخت `_private/installed.lock`

### گام ۴: حذف نصب‌کننده (الزامی)
فایل `install.php` را از هاست **حذف کنید**. تا وقتی این فایل باشد، خودش به‌خاطر وجود `installed.lock` پاسخ ۴۰۳ می‌دهد، ولی حذف آن امن‌تر است.

### گام ۵: بررسی نهایی
- صفحه اصلی: `https://YOUR-DOMAIN.COM/`
- فهرست خودروها: `/vehicles/`
- یک صفحه خودرو: `/vehicle/mercedes-benz-e-class-2023/`
- نقشه سایت: `/sitemap.xml`
- پنل مدیریت: `/modiriyat/` (ورود با ایمیل و رمز مدیر ارشد)
- تست فرم «درخواست مشاوره» در صفحه اصلی و مشاهده آن در پنل
- تست آپلود تصویر، ویرایش خودرو و ساخت بکاپ در پنل

### گام ۶: HTTPS
بعد از فعال شدن SSL، برای اجبار به HTTPS این سه خط را در `.htaccess` ریشه از حالت کامنت خارج کنید:

```apache
RewriteCond %{HTTPS} !=on
RewriteCond %{HTTP:X-Forwarded-Proto} !https
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]
```

> اگر سایت پشت پراکسی معکوس هاست است، معمولاً خط `X-Forwarded-Proto` کافی است.

---

## ۴) نصب دستی (جایگزین نصب‌کننده)

اگر نمی‌خواهید از `install.php` استفاده کنید:
1. `_private/config.sample.php` را به `_private/config.php` کپی و مقادیر `site_url`، دیتابیس و `cron_token` را پر کنید (`cron_token` یک رشته تصادفی طولانی مثل ۶۴ کاراکتر هگز باشد).
2. `_private/database.sql` را از phpMyAdmin در دیتابیس اجرا کنید.
3. حساب مدیر را بسازید؛ ساده‌ترین راه: یک فایل موقت PHP با این محتوا در ریشه بسازید و بعد از اجرا حذف کنید:
   ```php
   <?php
   require __DIR__ . '/_private/lib/bootstrap.php';
   $hash = password_hash('YOUR_STRONG_PASSWORD', PASSWORD_DEFAULT);
   nk_db()->prepare("INSERT INTO admins (email, password_hash, name, role) VALUES (?, ?, ?, 'super_admin')")
         ->execute(['admin@example.com', $hash, 'مدیر ارشد']);
   echo 'admin created';
   ```
4. فایل `_private/installed.lock` را با محتوای دلخواه بسازید تا `install.php` غیرفعال شود (یا `install.php` را حذف کنید).

---

## ۵) انتقال داده از Supabase به MySQL

سه روش وجود دارد؛ همه از یک موتور مشترک (`_private/lib/supabase-import.php`) استفاده می‌کنند:

1. **در نصب‌کننده** (`install.php`): بخش «انتقال داده از Supabase» را پر کنید.
2. **از API مدیریت** (فقط نقش `super_admin`، بعد از نصب):
   ```http
   POST /api/admin/tools/supabase-import
   X-CSRF-Token: <token>
   Content-Type: application/json

   {"url":"https://PROJECT.supabase.co","key":"KEY","download_media":true,"include_private":false}
   ```
   توکن CSRF را از پاسخ `/api/admin/auth/session` بگیرید.
3. **خط فرمان روی کامپیوتر توسعه** (نه هاست):
   `php _private/tools/supabase-import.php --url=https://PROJECT.supabase.co --key=KEY --media`

رفتار انتقال:
- جدول‌های `brands`، `categories`، `vehicles`، `settings` منتقل می‌شوند. رکوردهای هم‌نام بر اساس `slug` به‌روزرسانی می‌شوند (بدون حذف خودروهای فعلی).
- کلید فقط در همان درخواست در حافظه استفاده می‌شود و **ذخیره نمی‌شود**.
- با کلید عمومی `anon` داده‌های عمومی (موجودی منتشرشده، برندها، دسته‌ها، تنظیمات) قابل خواندن است. برای انتقال جدول `inquiries` به کلید `service_role` نیاز است (`include_private: true`).
- با فعال بودن `download_media`، تصاویری که در Supabase Storage هستند (از جمله لوگو، بنر، تصویر اصلی و گالری) دانلود و در `uploads/` هاست ذخیره می‌شوند و آدرس‌ها به `/uploads/...` تغییر می‌کنند.
- رمزهای کاربران Supabase Auth منتقل نمی‌شوند (هش‌های Supabase قابل استفاده در PHP نیستند)؛ حساب‌های مدیر را در پنل مدیریت بسازید و رمز بدهید.

---

## ۶) پنل مدیریت و سطوح دسترسی

نشانی: `/modiriyat/`

| نقش | دسترسی‌ها |
|---|---|
| `super_admin` (مدیر ارشد) | همه امکانات + مدیریت حساب مدیران + ابزار انتقال Supabase |
| `admin` (مدیر) | خودروها، برندها/دسته‌ها، درخواست‌ها، تنظیمات سایت و محتوا، آپلود، بکاپ‌گیری، تغییر رمز خودش |
| `editor` (ویرایشگر) | خودروها، برندها/دسته‌ها، آپلود تصاویر، پیگیری/ویرایش درخواست‌ها (بدون حذف درخواست، بدون تنظیمات و بکاپ) |

نکات امنیتی پیاده‌سازی‌شده:
- رمزها با `password_hash` (bcrypt) ذخیره و با `password_verify` بررسی می‌شوند.
- نشست با کوکی `HttpOnly` + `SameSite=Lax` + `Secure` (روی HTTPS)، `session_regenerate_id` بعد از ورود، انقضای ۱۲ ساعته بی‌فعالیتی و ابطال فوری با حذف/غیرفعال‌شدن مدیر.
- محدودیت تلاش ناموفق ورود: حداکثر ۸ تلاش در ۱۵ دقیقه به‌ازای IP یا ایمیل.
- همه درخواست‌های نوشتاری (ورود، خروج، ذخیره‌ها، آپلود، فرم عمومی) توکن CSRF و بررسی Origin دارند.
- همه کوئری‌ها با PDO و Prepared Statement اجرا می‌شوند؛ ورودی‌ها اعتبارسنجی و محدود می‌شوند.
- خروجی‌های HTML در `vehicle.php` و JS سایت با escape تولید می‌شوند؛ React پنل نیز به‌صورت پیش‌فرض escape می‌کند.
- آپلود فقط برای تصاویر واقعی (بررسی MIME با `finfo` و `getimagesize`) با نام تصادفی مجاز است؛ اجرای PHP در `uploads/` با `.htaccess` غیرفعال است.
- فرم عمومی: هانی‌پات + محدودیت ۵ درخواست در ۱۰ دقیقه برای هر IP.
- `_private`، فایل‌های SQL/LOG/ZIP و فایل‌های مخفی از HTTP مسدودند.

### تغییر رمز و مدیران
- هر مدیر از تب «حساب مدیر» رمز خود را عوض می‌کند.
- مدیر ارشد در تب «مدیران» حساب جدید می‌سازد، نقش/فعال‌بودن را تغییر می‌دهد، رمز بازنشانی می‌کند یا حساب را حذف می‌کند. حذف یا غیرفعال‌کردن آخرین مدیر ارشد فعال و حذف حساب خودِ کاربر مجاز نیست.

---

## ۷) APIها

همه زیر `/api/` و با پاسخ JSON:

عمومی:
- `GET /api/public/vehicles` — فهرست خودروهای موجود (قیمت مخفی هرگز برگردانده نمی‌شود)
- `GET /api/public/vehicles/{slug}` — جزئیات یک خودروی موجود
- `GET /api/public/settings` — تنظیمات عمومی سایت
- `GET /api/public/csrf` — توکن CSRF
- `POST /api/public/inquiries` — ثبت درخواست مشاوره

مدیریتی (نیازمند نشست؛ نوشتن‌ها نیازمند `X-CSRF-Token`):
- `POST /api/admin/auth/login`، `POST /api/admin/auth/logout`، `GET /api/admin/auth/session`
- `GET /api/admin/bootstrap`
- `POST /api/admin/vehicles`، `PATCH /api/admin/vehicles/{id}`، `DELETE /api/admin/vehicles/{id}`، `POST /api/admin/vehicles/bulk-delete`
- `POST /api/admin/brands`، `DELETE /api/admin/brands/{id}` و همین‌ها برای `categories`
- `PATCH /api/admin/inquiries/{id}`، `DELETE /api/admin/inquiries/{id}`
- `PUT /api/admin/settings/{key}`
- `POST /api/admin/account/password`
- `POST /api/admin/uploads` (فیلد `file`)
- `GET|POST /api/admin/backups`، `GET /api/admin/backups/{name}/download`، `DELETE /api/admin/backups/{name}`
- `GET|POST /api/admin/admins`، `PATCH|DELETE /api/admin/admins/{id}`
- `POST /api/admin/tools/supabase-import`

کرون:
- `GET|POST /api/cron/backup?token=CRON_TOKEN`

---

## ۸) بکاپ و بازیابی

هر بکاپ یک فایل ZIP در `_private/backups/` است شامل:
- `database.sql` — دامپ کامل ساختار و داده‌های همه جدول‌ها (با PHP خالص، بدون نیاز به `mysqldump`)
- `uploads/...` — همه فایل‌های آپلودشده
- `manifest.json`

روش‌ها:
- **پنل مدیریت:** تب «پشتیبان‌گیری» → «ساخت بکاپ جدید» / دانلود / حذف. تعداد بکاپ‌های نگه‌داشته‌شده در `_private/config.php` (`backup.keep`، پیش‌فرض ۱۰) تنظیم می‌شود و قدیمی‌ترها خودکار حذف می‌شوند.
- **کرون‌جاب (دستور):**
  ```
  /usr/local/bin/php /home/USER/public_html/_private/cron/backup.php
  ```
  مسیر PHP و مسیر هاست را طبق کنترل‌پنل خود تنظیم کنید. زمان‌بندی پیشنهادی: روزانه ساعت ۳ بامداد.
- **کرون‌جاب (URL)** اگر هاست فقط کرون از نوع URL دارد:
  ```
  https://YOUR-DOMAIN.COM/api/cron/backup?token=CRON_TOKEN
  ```
  مقدار `CRON_TOKEN` در `_private/config.php` (`security.cron_token`) است. آن را محرمانه نگه دارید.

بازیابی:
1. فایل ZIP بکاپ را دانلود و باز کنید.
2. از phpMyAdmin دیتابیس را انتخاب و `database.sql` را Import کنید (یا خالی کنید و سپس Import).
3. محتوای پوشه `uploads` را در `public_html/uploads` قرار دهید.
4. `_private/config.php` را از دست ندهید (در بکاپ نیست تا رمز دیتابیس داخل ZIP نیفتد).

---

## ۹) ساختار فنی و مسیرها

| مسیر | توضیح |
|---|---|
| `/`، `/vehicles/`، صفحات محتوایی | فایل‌های استاتیک ساخته‌شده با Astro؛ موجودی و تنظیمات را از API می‌خوانند |
| `/vehicle/<slug>/` | بازنویسی Apache به `vehicle.php`؛ خواندن از MySQL و تولید HTML کامل + متادیتا + JSON-LD |
| `/sitemap.xml` | بازنویسی به `sitemap.php` (نسخه استاتیک پشتیبان) |
| `/api/...` | بازنویسی به `api/index.php` |
| `/uploads/...` | فایل‌های تصویری آپلودی (بدون اجرای PHP) |
| `/modiriyat/` | پوسته استاتیک پنل مدیریت (React) که با API مدیریت کار می‌کند |
| `/_private/` | مسدود از HTTP؛ تنظیمات، کتابخانه‌ها، بکاپ‌ها، لاگ‌ها |

فرانت‌اند در زمان Build به دیتابیس نیاز ندارد. فقط `PUBLIC_SITE_URL` برای آدرس‌های Canonical و Sitemap استاتیک استفاده می‌شود.

---

## ۱۰) ساخت مجدد فرانت‌اند (فقط روی کامپیوتر توسعه)

Node.js فقط برای تغییر کد/طراحی روی کامپیوتر توسعه لازم است، نه روی هاست:

```bash
cp .env.example .env      # مقدار PUBLIC_SITE_URL را تنظیم کنید
npm ci
npm run build             # خروجی کامل در dist/
npm run package           # ساخت فایل‌های ZIP در release/
```

- `npm run build` خروجی استاتیک Astro را می‌سازد و سپس بک‌اند PHP، `.htaccess`ها، SQL و نصب‌کننده را داخل `dist/` کپی می‌کند.
- `npm run package` دو فایل `release/negin-khodro-public_html.zip` و `release/negin-khodro-hosting.zip` را می‌سازد.

---

## ۱۱) عیب‌یابی سریع

| مشکل | بررسی |
|---|---|
| خطای ۵۰۰ در کل سایت | نسخه PHP باید ۸.۱+ باشد؛ افزونه `pdo_mysql` فعال باشد؛ `_private/config.php` وجود داشته باشد؛ `_private/logs/php-error.log` را ببینید |
| خطای ۵۰۰ فقط در `.htaccess` | برخی هاست‌ها `Options` را محدود می‌کنند؛ با پشتیبانی هاست هماهنگ کنید یا `Options -Indexes -MultiViews` را به `Options -Indexes` تغییر دهید |
| خطای ۴۰۴ برای `/vehicle/<slug>/` | `mod_rewrite` فعال و `.htaccess` ریشه آپلود شده باشد |
| موجودی خالی است | `/api/public/vehicles` را مستقیم باز کنید؛ خروجی JSON و لاگ PHP را ببینید |
| پنل وارد نمی‌شود | کوکی‌ها و HTTPS را بررسی کنید؛ ایمیل/رمز درست باشد؛ حساب غیرفعال نباشد؛ `_private/logs/php-error.log` |
| آپلود تصویر ناموفق | `upload_max_filesize`، `post_max_size`، دسترسی نوشتن `uploads/` و حجم کمتر از ۵ مگابایت |
| بکاپ ساخته نمی‌شود | افزونه `zip` PHP فعال و `_private/backups` قابل نوشتن باشد |
| `/sitemap.xml` قدیمی است | `mod_rewrite` و `.htaccess` را بررسی کنید؛ در نبود Rewrite نسخه استاتیک سرو می‌شود |
| تصاویر قبلی Supabase باز نمی‌شوند | انتقال را با گزینه `download_media` دوباره اجرا کنید یا تصاویر را در `uploads/` قرار دهید |
| `install.php` خطای «نصب قبلاً انجام شده» می‌دهد | طبیعی است؛ فایل را حذف کنید. برای نصب مجدد `_private/installed.lock` و `_private/config.php` را حذف کنید (با احتیاط) |

---

## ۱۲) نکات امنیتی پس از نصب

- فایل `install.php` را حذف کنید.
- رمز مدیر ارشد را قوی انتخاب کنید و در صورت نیاز از تب «حساب مدیر» تغییر دهید.
- HTTPS را فعال و اجبار کنید.
- `cron_token` را محرمانه نگه دارید؛ برای تغییر آن مقدار `security.cron_token` در `_private/config.php` را عوض کنید.
- دسترسی مستقیم به `_private/config.php`، `_private/database.sql`، `_private/backups/*`، `_private/logs/*` را با باز کردن آدرس آن‌ها در مرورگر تست کنید؛ باید ۴۰۳ بگیرید.
- بکاپ‌ها را دوره‌ای در جای دیگری (کامپیوتر شخصی یا فضای ابری) هم نگه دارید؛ بکاپ‌های داخل هاست در صورت خرابی هاست از بین می‌روند.
- برای تغییر رمز دیتابیس، مقدار `db.pass` در `_private/config.php` را به‌روزرسانی کنید.

---

## ۱۳) تست‌های انجام‌شده در محیط توسعه

این بسته در محیط توسعه با **PHP 8.4.8** و **MariaDB 11.4** (سازگار با MySQL 8) تست شد:

- Build کامل Astro بدون هیچ متغیر Supabase و بدون خطا؛ بررسی خروجی `dist/`.
- بررسی نحوی همه فایل‌های PHP (`php -l`).
- نصب کامل از طریق `install.php` روی دیتابیس خالی: ساخت ۷ جدول، ۶ خودرو، ۸ تنظیم، حساب مدیر ارشد.
- ۶۱ تست عملکردی/امنیتی در `tests/api-smoke.mjs`: موجودی عمومی، قیمت مخفی، CSRF، اعتبارسنجی فرم، محدودیت ورود، ورود/خروج، همه CRUDهای مدیریت، نقش‌ها (۴۰۳ برای ویرایشگر)، آپلود واقعی تصویر و رد فایل PHP/تصویر جعلی، بکاپ/دانلود، تغییر رمز، XSS در `vehicle.php`، SQL Injection در slug و ورود.
- تست بکاپ: ساخت ZIP با کرون وب و CLI، بررسی محتوای ZIP و **بازیابی واقعی `database.sql`** در یک دیتابیس تازه.
- تست انتقال Supabase با یک سرور شبیه‌سازی‌شده PostgREST/Storage: انتقال برند/دسته/خودرو/تنظیمات/درخواست و دانلود ۵ تصویر به `uploads/`.
- تست رندر `vehicle.php` (عنوان، متادیتا، JSON-LD، محتوای کامل، ۴۰۴ برای خودرو ناموجود/غیرمنتشرشده) و `sitemap.php`.

**محدودیت‌ها:**
- در این محیط Apache واقعی نبود؛ مسیردهی `.htaccess` با یک روتر معادل PHP شبیه‌سازی شد. قواعد `.htaccess` باید یک بار روی هاست واقعی (Apache/LiteSpeed) تأیید شوند.
- MySQL 8 واقعی در دسترس نبود و تست روی MariaDB 11.4 انجام شد. SQL نوشته‌شده استاندارد MySQL 8 است؛ در صورت تفاوت جزئی، فایل `_private/logs/php-error.log` را بررسی کنید.
- انتقال از پروژه واقعی Supabase شما انجام نشد چون کلید/داده واقعی در اختیار نبود؛ ابزار انتقال با داده شبیه‌سازی‌شده تأیید شد. پس از نصب، انتقال واقعی را با کلید پروژه خودتان اجرا و نتیجه را در سایت بررسی کنید.
- ورود واقعی به پنل در مرورگر و بررسی بصری صفحات در این محیط انجام نشد؛ در گام ۵ روی هاست تست کنید.
