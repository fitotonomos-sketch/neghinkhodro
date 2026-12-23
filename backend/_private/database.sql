-- Negin Khodro - MySQL 8 schema and initial data
-- Charset: utf8mb4. All timestamps are stored in UTC.
-- Admin accounts are created by install.php (password is hashed with password_hash).

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  name VARCHAR(120) NOT NULL DEFAULT '',
  role ENUM('super_admin','admin','editor') NOT NULL DEFAULT 'admin',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY admins_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip VARCHAR(45) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY login_attempts_ip_time (ip, attempted_at),
  KEY login_attempts_email_time (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brands (
  id CHAR(36) NOT NULL,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(170) NOT NULL,
  logo_url VARCHAR(500) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY brands_slug_unique (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
  id CHAR(36) NOT NULL,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(170) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY categories_slug_unique (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicles (
  id CHAR(36) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  brand_id CHAR(36) NULL,
  category_id CHAR(36) NULL,
  name VARCHAR(200) NOT NULL,
  model VARCHAR(150) NULL,
  trim VARCHAR(200) NULL,
  year SMALLINT UNSIGNED NULL,
  price DECIMAL(18,0) NULL,
  price_visible TINYINT(1) NOT NULL DEFAULT 1,
  engine_cc INT UNSIGNED NULL,
  power_hp INT UNSIGNED NULL,
  fuel_type VARCHAR(60) NULL,
  transmission VARCHAR(60) NULL,
  drivetrain VARCHAR(60) NULL,
  mileage INT UNSIGNED NULL,
  exterior_color VARCHAR(80) NULL,
  interior_color VARCHAR(80) NULL,
  `condition` ENUM('new','used') NOT NULL DEFAULT 'used',
  status ENUM('available','reserved','sold','unavailable') NOT NULL DEFAULT 'available',
  description TEXT NULL,
  main_image VARCHAR(500) NULL,
  gallery_json JSON NOT NULL,
  technical_specs JSON NOT NULL,
  featured TINYINT(1) NOT NULL DEFAULT 0,
  show_on_home TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  seo_title VARCHAR(255) NULL,
  meta_description VARCHAR(500) NULL,
  image_alt VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY vehicles_slug_unique (slug),
  KEY vehicles_brand_id_idx (brand_id),
  KEY vehicles_category_id_idx (category_id),
  KEY vehicles_year_idx (year),
  KEY vehicles_price_idx (price),
  KEY vehicles_status_idx (status),
  KEY vehicles_featured_idx (featured),
  KEY vehicles_home_idx (show_on_home, sort_order),
  CONSTRAINT vehicles_brand_fk FOREIGN KEY (brand_id) REFERENCES brands (id) ON DELETE SET NULL,
  CONSTRAINT vehicles_category_fk FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL,
  CONSTRAINT vehicles_year_check CHECK (year IS NULL OR year BETWEEN 1900 AND 2200)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inquiries (
  id CHAR(36) NOT NULL,
  vehicle_id CHAR(36) NULL,
  vehicle_name VARCHAR(150) NULL,
  name VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  message TEXT NOT NULL,
  status ENUM('pending','resolved') NOT NULL DEFAULT 'pending',
  admin_note TEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY inquiries_status_created_idx (status, created_at),
  KEY inquiries_ip_created_idx (ip_address, created_at),
  CONSTRAINT inquiries_vehicle_fk FOREIGN KEY (vehicle_id) REFERENCES vehicles (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  `key` VARCHAR(64) NOT NULL,
  value JSON NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Initial data imported from the previous Supabase migrations
-- ---------------------------------------------------------------------------

INSERT INTO brands (id, name, slug) VALUES
  (UUID(), 'مرسدس بنز', 'mercedes-benz'),
  (UUID(), 'پورشه', 'porsche'),
  (UUID(), 'ب‌ام‌و', 'bmw'),
  (UUID(), 'لندروور', 'land-rover'),
  (UUID(), 'لکسوس', 'lexus'),
  (UUID(), 'آئودی', 'audi')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO categories (id, name, slug) VALUES
  (UUID(), 'سدان', 'sedan'),
  (UUID(), 'شاسی‌بلند', 'suv'),
  (UUID(), 'کوپه', 'coupe')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO settings (`key`, value) VALUES
('identity', '{"title":"نگین خودرو","tagline":"انتخابی فراتر از انتظار","description":"نمایشگاه تخصصی خودروهای لوکس و خاص"}'),
('homepage', '{"hero_title":"انتخابی فراتر از انتظار","hero_subtitle":"مقصدی برای یافتن خودروهای ممتاز","hero_button":"مشاهده خودروهای موجود","hero_link":"/vehicles/"}'),
('contact', '{"phone":"02188714070","email":"hello@neginkhodro.ir","address":"تهران، خیابان فرشته، پلاک ۲۴","hours":"شنبه تا پنجشنبه، ۹ تا ۲۰","whatsapp":"989121234567"}'),
('social', '{"instagram":"","telegram":"","youtube":"","x":""}'),
('footer', '{"description":"نگین خودرو؛ همراه شما در انتخاب، بررسی و خرید خودروهای ممتاز.","copyright":"© ۱۴۰۵ نگین خودرو. تمامی حقوق محفوظ است."}'),
('floating', '{"whatsapp_enabled":true,"whatsapp_message":"سلام، برای مشاوره خرید خودرو پیام می‌دهم.","guide_enabled":true,"guide_link":"/guide/"}'),
('assets', '{"logo":"","favicon":"","banner":"/images/showroom-banner.jpg","og_image":"/images/showroom-social.jpg"}'),
('content', '{"hero.eyebrow":"NEGIN KHODRO · SISTAN","hero.title":"انتخابی فراتر از انتظار","hero.subtitle":"مقصدی برای یافتن خودروهای ممتاز؛ با مشاوره‌ای صادقانه، کارشناسی دقیق و تجربه‌ای آرام از نخستین بازدید تا لحظه تحویل.","hero.button":"مشاهده خودروهای موجود","hero.experience":"۱۵+","hero.deliveries":"۱۲۰۰","hero.satisfaction":"۹۸٪","featured.title":"منتخب نگین خودرو","featured.intro":"مدل‌هایی که از نگاه کارشناسان ما ارزش مکث کردن دارند.","selected.title":"پیشنهادهای ویژه","selected.intro":"گزیده‌ای از خودروهای آماده بازدید در شوروم.","categories.title":"از کجا شروع کنیم؟","categories.intro":"دسته‌بندی دلخواهتان را انتخاب کنید و گزینه‌ها را ببینید.","intro.title":"خرید خودرو، با اطمینان خاطر.","intro.body":"در نگین خودرو، انتخاب یک خودروی ممتاز فقط به دیدن چند تصویر و مقایسه قیمت خلاصه نمی‌شود. هر خودرو پیش از عرضه، با دقت بررسی می‌شود و مشاوران ما با شناخت نیاز شما، گزینه‌های مناسب را شفاف و بی‌اغراق معرفی می‌کنند.\\nاز نخستین گفت‌وگو تا کارشناسی، هماهنگی بازدید و تحویل، در کنار شما هستیم؛ تا انتخاب نهایی دقیقاً همان چیزی باشد که می‌خواهید.","intro.experience":"۴ مرحله","intro.deliveries":"۳۶۰°","intro.satisfaction":"۱ همراه","contact.title":"برای انتخاب بعدی‌تان آماده‌اید؟","contact.body":"مشاوران نگین خودرو برای یک گفت‌وگوی کوتاه و بی‌تعهد در کنار شما هستند.","contact.inquiry_title":"درخواست مشاوره","contact.inquiry_intro":"اطلاعاتتان را ثبت کنید تا در اولین فرصت با شما تماس بگیریم.","guide.title":"راهنمای خرید خودرو","guide.intro":"یک انتخاب خوب با شناخت درست آغاز می‌شود. این راهنمای کوتاه کمک می‌کند با آمادگی بیشتر به سراغ خودروی بعدی‌تان بروید.","about.title":"درباره نگین خودرو","about.intro":"نگین خودرو برای کسانی ساخته شده که در انتخاب خودرو، به همان اندازه که به کیفیت اهمیت می‌دهند، به آرامش خاطر هم فکر می‌کنند.","about.experience":"۱۵ سال تجربه در انتخاب و کارشناسی خودروهای ممتاز.","about.deliveries":"همراهی دقیق از مشاوره اولیه تا تحویل خودرو.","about.satisfaction":"رضایت مشتری با شفافیت و پیگیری مسئولانه.","forms.name":"نام و نام خانوادگی","forms.phone":"شماره تماس","forms.message":"پیام شما","forms.submit":"ارسال درخواست","nav.home":"خانه","nav.vehicles":"خودروها","nav.about":"درباره ما","nav.guide":"راهنمای خرید","nav.contact":"تماس با ما","about.paragraph.0":"ما فعالیت خود را با یک باور ساده آغاز کردیم: خرید خودروی ممتاز باید تجربه‌ای روشن، محترمانه و بی‌دردسر باشد. هر خودرو پیش از عرضه با دقت بررسی می‌شود و اطلاعات مهم آن صادقانه با خریدار در میان گذاشته می‌شود.","about.paragraph.1":"تیم ما با سال‌ها تجربه در بازار خودروهای لوکس، به نیازهای متفاوت مشتریان گوش می‌دهد و راهنمایی متناسب با سبک زندگی و بودجه شما ارائه می‌کند.","about.paragraph.2":"در نگین خودرو، رابطه با مشتری به لحظه معامله ختم نمی‌شود. از کارشناسی و هماهنگی بازدید تا پیگیری‌های پس از تحویل، همراهتان خواهیم بود.","about.point.0":"کارشناسی و بررسی پیش از عرضه","about.point.1":"مشاوره متناسب با نیاز واقعی شما","about.point.2":"شفافیت در اطلاعات و فرآیند خرید","about.point.3":"هماهنگی بازدید و همراهی تا تحویل","guide.paragraph.0":"پیش از جست‌وجو، نیازهای روزمره خود را مشخص کنید: تعداد سرنشینان، مسیرهای معمول، میزان استفاده، فضای بار و اولویت‌های رفاهی یا عملکردی.","guide.paragraph.1":"بودجه را فقط بر اساس مبلغ خرید نسنجید. هزینه‌های نگهداری، بیمه، سرویس دوره‌ای و دسترسی به قطعات را هم در تصمیم نهایی در نظر بگیرید.","guide.paragraph.2":"در بازدید حضوری، خودرو را در روشنایی مناسب بررسی کنید و برای ارزیابی وضعیت بدنه و بخش‌های فنی از کارشناسی مستقل کمک بگیرید.","privacy.title":"حریم خصوصی","terms.title":"شرایط و قوانین","listing.title":"موجودی خودروها","listing.empty":"خودرویی با این مشخصات پیدا نشد","vehicle.price_call":"استعلام قیمت","vehicle.related":"خودروهای مشابه","form.name":"نام و نام خانوادگی","form.phone":"شماره تماس","form.message":"پیام شما","form.submit":"ارسال درخواست","form.error":"ارسال درخواست انجام نشد. لطفاً دوباره تلاش کنید.","privacy.intro":"اعتماد شما برای ما ارزشمند است. اطلاعاتی که هنگام تماس یا درخواست مشاوره در اختیار نگین خودرو قرار می‌دهید، فقط برای پاسخ‌گویی به همان درخواست استفاده می‌شود.","privacy.paragraph.0":"هنگامی که از طریق فرم مشاوره یا تماس مستقیم با ما در ارتباط قرار می‌گیرید، ممکن است نام، شماره تماس و جزئیاتی را که خودتان درباره درخواستتان بیان می‌کنید دریافت کنیم. این اطلاعات برای پیگیری درخواست، هماهنگی بازدید و ارائه راهنمایی مرتبط استفاده می‌شود.","privacy.paragraph.1":"اطلاعات تماس شما برای فروش یا بازاریابی به اشخاص دیگر واگذار نمی‌شود. دسترسی به آن صرفاً در اختیار افراد مرتبط با پاسخ‌گویی به درخواست شماست، مگر آنکه ارائه اطلاعات به موجب قانون لازم باشد.","privacy.paragraph.2":"برای پرسش درباره نحوه استفاده از اطلاعاتتان، با ما از طریق شماره تماس یا نشانی ایمیل درج‌شده در صفحه تماس ارتباط بگیرید.","terms.intro":"استفاده از وب‌سایت نگین خودرو تابع شرایط زیر است. این اطلاعات برای آشنایی اولیه تهیه شده و جایگزین توافق مکتوب معامله نیست.","terms.paragraph.0":"اطلاعات خودروها، تصاویر و قیمت‌های درج‌شده برای آشنایی اولیه ارائه می‌شوند و ممکن است با تغییر موجودی یا شرایط بازار به‌روزرسانی شوند. برای تأیید وضعیت و قیمت با مشاوران نگین خودرو تماس بگیرید.","terms.paragraph.1":"ثبت درخواست مشاوره یا تماس با نمایشگاه، تعهدی برای خرید یا فروش ایجاد نمی‌کند. هر معامله پس از بررسی خودرو و توافق طرفین در چارچوب اسناد معتبر انجام می‌شود.","terms.paragraph.2":"محتوای این وب‌سایت برای استفاده شخصی تهیه شده است. بازنشر تجاری مطالب یا تصاویر بدون اجازه کتبی مجاز نیست.","terms.paragraph.3":"نگین خودرو برای به‌روز نگه‌داشتن اطلاعات تلاش می‌کند؛ تصمیم نهایی خرید بر مبنای بازدید و بررسی اسناد و خودرو انجام می‌شود.","guide.point.0":"نیاز و سقف بودجه خود را از قبل تعیین کنید.","guide.point.1":"مشخصات، سوابق سرویس و مدارک خودرو را بررسی کنید.","guide.point.2":"بازدید و کارشناسی را با حوصله و در روشنایی مناسب انجام دهید.","guide.point.3":"پیش از تصمیم نهایی، شرایط معامله و هزینه‌های جانبی را شفاف کنید.","guide.point.4":"برای هماهنگی کارشناسی یا بازدید از مشاوران نگین خودرو کمک بگیرید.","contact.page_title":"با ما در ارتباط باشید","contact.page_intro":"برای مشاوره خرید، دریافت اطلاعات خودرو یا هماهنگی بازدید، خوشحال می‌شویم صدایتان را بشنویم.","contact.options_title":"راه‌های ارتباط با ما","contact.options_intro":"در ساعات کاری پاسخ‌گوی شما هستیم.","contact.phone_label":"تماس تلفنی","contact.email_label":"ایمیل"}')
ON DUPLICATE KEY UPDATE `key` = VALUES(`key`);

INSERT INTO vehicles
  (id, slug, brand_id, category_id, name, model, trim, year, price, price_visible, mileage, fuel_type, transmission, drivetrain, `condition`, status, description, main_image, featured, show_on_home, sort_order, image_alt, gallery_json, technical_specs)
VALUES
  (UUID(), 'mercedes-benz-e-class-2023', (SELECT id FROM brands WHERE slug = 'mercedes-benz'), (SELECT id FROM categories WHERE slug = 'sedan'), 'مرسدس بنز E-Class', 'E 200', 'فول آپشن · AMG Line', 2023, 16800000000, 1, 12000, 'بنزینی', 'اتوماتیک', 'دیفرانسیل عقب', 'used', 'available', 'مرسدس بنز E-Class با طراحی ماندگار، کابین آرام و فناوری‌های روز، انتخابی شایسته برای رانندگی روزمره و سفرهای طولانی است.', '/images/vehicle-placeholder.jpg', 1, 1, 1, 'مرسدس بنز E-Class مدل ۲۰۲۳', '[]', '[]'),
  (UUID(), 'porsche-macan-2022', (SELECT id FROM brands WHERE slug = 'porsche'), (SELECT id FROM categories WHERE slug = 'suv'), 'پورشه ماکان', 'Macan', '۲ لیتری توربو · Sport Chrono', 2022, 19400000000, 1, 18500, 'بنزینی', 'اتوماتیک', 'چهارچرخ محرک', 'used', 'available', 'پورشه ماکان ترکیبی از چابکی یک خودروی اسپرت و آسایش یک شاسی‌بلند لوکس است.', '/images/vehicle-placeholder.jpg', 1, 1, 2, 'پورشه ماکان مدل ۲۰۲۲', '[]', '[]'),
  (UUID(), 'bmw-5-series-2023', (SELECT id FROM brands WHERE slug = 'bmw'), (SELECT id FROM categories WHERE slug = 'sedan'), 'ب‌ام‌و سری ۵', '530i', 'M Sport · Comfort Access', 2023, 15700000000, 1, 9800, 'بنزینی', 'اتوماتیک', 'دیفرانسیل عقب', 'used', 'available', 'ب‌ام‌و 530i با پکیج M Sport، فرمان‌پذیری دقیق و فضای داخلی مدرن، تجربه‌ای متعادل ارائه می‌کند.', '/images/vehicle-placeholder.jpg', 1, 1, 3, 'ب‌ام‌و سری ۵ مدل ۲۰۲۳', '[]', '[]'),
  (UUID(), 'range-rover-velar-2022', (SELECT id FROM brands WHERE slug = 'land-rover'), (SELECT id FROM categories WHERE slug = 'suv'), 'رنج‌روور ولار', 'P250', 'R-Dynamic · Meridian', 2022, 22800000000, 1, 21000, 'بنزینی', 'اتوماتیک', 'چهارچرخ محرک', 'used', 'available', 'ولار با خطوط مینیمال، کابین آرام و سامانه چهارچرخ محرک، برای کسانی طراحی شده که آسایش و حضور متفاوت را هم‌زمان می‌خواهند.', '/images/vehicle-placeholder.jpg', 0, 1, 4, 'رنج‌روور ولار مدل ۲۰۲۲', '[]', '[]'),
  (UUID(), 'lexus-rx-350-2021', (SELECT id FROM brands WHERE slug = 'lexus'), (SELECT id FROM categories WHERE slug = 'suv'), 'لکسوس RX 350', 'RX 350', 'Luxury · Panoramic Roof', 2021, 13200000000, 1, 32000, 'بنزینی', 'اتوماتیک', 'چهارچرخ محرک', 'used', 'available', 'لکسوس RX 350 با کیفیت ساخت بالا، سواری نرم و امکانات رفاهی کامل، انتخابی قابل اعتماد است.', '/images/vehicle-placeholder.jpg', 0, 1, 5, 'لکسوس RX 350 مدل ۲۰۲۱', '[]', '[]'),
  (UUID(), 'audi-a5-sportback-2023', (SELECT id FROM brands WHERE slug = 'audi'), (SELECT id FROM categories WHERE slug = 'coupe'), 'آئودی A5 Sportback', '40 TFSI', 'S line · Virtual Cockpit', 2023, 14900000000, 1, 14500, 'بنزینی', 'اتوماتیک', 'چهارچرخ محرک', 'used', 'reserved', 'آئودی A5 اسپرت‌بک با فرم بدنه کشیده و کابین دیجیتال، طراحی کوپه را با کاربردپذیری یک سدان ترکیب می‌کند.', '/images/vehicle-placeholder.jpg', 0, 1, 6, 'آئودی A5 Sportback مدل ۲۰۲۳', '[]', '[]')
ON DUPLICATE KEY UPDATE slug = VALUES(slug);
