<div dir="rtl">

# راهنمای کامل ساخت بسته و انتشار دستی (Manual Packaging Guide)

[English version](../../EN/05-release/packaging-guide.md)

این راهنما نحوه ساخت دستی بسته توزیع افزونه **SD - Link Creator** (فرمت ZIP قابل نصب در وردپرس) و مانیفست بروزرسانی (`update.json`) را بدون وابستگی به ورک‌فلوهای خودکار (CI/CD) شرح می‌دهد.

---

## ۱. ساختار بسته توزیع

بسته ZIP توزیع استاندارد وردپرس باید دارای مشخصات زیر باشد:

- **پوشه ریشه داخل آرشیو:** نام پوشه اصلی داخل فایل فشرده باید `sd-lc` باشد تا پس از نصب در وردپرس در مسیر `wp-content/plugins/sd-lc/` قرار گیرد.
- **محتویات مجاز:**
  - تمام فایل‌ها و پوشه‌های داخل مسیر `src/` (کدهای اجرایی افزونه، استایل‌ها، اسکریپت‌ها و فایل‌های ترجمه)
  - فایل `readme.txt` (اطلاعات استاندارد مخزن افزونه وردپرس) در ریشه بسته
  - فایل `LICENSE` (مجوز GPLv2+) در ریشه بسته
- **فایل‌های توسعه که نباید در بسته قرار گیرند:**
  - پوشه مستندات (`docs/`)
  - پوشه تست‌ها (`tests/`)
  - پوشه ابزارهای توسعه (`tools/`)
  - فایل تنظیمات کامپوزر (`composer.json`)
  - فایل‌ها و پوشه‌های گیت (`.git/`, `.gitignore`, `.gitattributes`)
  - فایل‌های موقت، لاگ‌ها و بک‌آپ‌ها

---

## ۲. مشخصات سازگاری

- **نسخه افزونه:** `1.0.0`
- **حداقل نسخه وردپرس مورد نیاز:** `6.0`
- **تست‌شده و سازگار با وردپرس:** `7.1` (آخرین نسخه استیبل)
- **حداقل نسخه PHP:** `8.2`
- **دامنه ترجمه (Text Domain):** `secure-downloads`

---

## ۳. روش‌های ساخت بسته (روش‌های دستی)

می‌توانید از هر یک از روش‌های زیر برای ساخت بسته استفاده کنید:

### روش اول: با اسکریپت PHP

این اسکریپت در مسیر `tools/build/release-zip.php` قرار دارد و فایل ZIP و در صورت تعیین برچسب نسخه، فایل `update.json` را می‌سازد:

```bash
# ساخت بسته در مسیر پیش‌فرض dist/sd-lc.zip
php tools/build/release-zip.php .

# ساخت بسته به همراه مانیفست بروزرسانی برای نسخه 1.0.0
php tools/build/release-zip.php . dist/sd-lc.zip v1.0.0
```

### روش دوم: با اسکریپت پایتون

این اسکریپت در مسیر `tools/build/release-zip.py` قرار دارد و بدون نیاز به ماژول جانبی با Python 3 کار می‌کند:

```bash
# ساخت بسته در مسیر پیش‌فرض dist/sd-lc.zip
python3 tools/build/release-zip.py .

# ساخت بسته به همراه مانیفست بروزرسانی برای نسخه 1.0.0
python3 tools/build/release-zip.py . dist/sd-lc.zip v1.0.0
```

### روش سوم: دستورات ترمینال (Shell / Bash / Zip)

بدون نیاز به اسکریپت اختصاصی، می‌توانید مستقیماً با دستورات پایه شل بسته را بسازید:

```bash
# ۱. ایجاد دایرکتوری موقت استیجینگ
mkdir -p /tmp/sd-build/sd-lc

# ۲. کپی محتوای ران‌تایم src
cp -r src/* /tmp/sd-build/sd-lc/

# ۳. کپی فایل‌های توزیع ریشه
cp readme.txt LICENSE /tmp/sd-build/sd-lc/

# ۴. فشرده‌سازی در قالب فایل ZIP
mkdir -p dist
cd /tmp/sd-build
zip -r /path/to/repo/dist/sd-lc.zip sd-lc

# ۵. پاک‌سازی دایرکتوری موقت
cd /path/to/repo
rm -rf /tmp/sd-build
```

### روش چهارم: ساخت دستی در محیط گرافیکی (Windows / macOS / Linux GUI)

1. یک پوشه موقت با نام `sd-lc` در خارج از مخزن بسازید.
2. تمام محتویات داخل پوشه `src` مخزن را درون این پوشه `sd-lc` کپی کنید.
3. دو فایل `readme.txt` و `LICENSE` را از ریشه مخزن به داخل پوشه `sd-lc` کپی کنید.
4. پوشه `sd-lc` را به صورت فایل ZIP فشرده کنید و نام آن را `sd-lc.zip` بگذارید. (توجه: هنگام باز کردن فایل ZIP، اولین پوشه داخل آن باید `sd-lc` باشد).

---

## ۴. ساخت مانیفست بروزرسانی (`update.json`)

برای سیستم بروزرسانی خودکار پیشخوان افزونه، فایل `update.json` باید در بخش انتشار گیت‌هاب (GitHub Releases) در کنار `sd-lc.zip` قرار گیرد.

نمونه محتوای `update.json` برای نسخه `1.0.0`:

```json
{
  "version": "1.0.0",
  "download_url": "https://github.com/im-JvD/secure-downloads/releases/download/v1.0.0/sd-lc.zip",
  "changelog": "* Secure, token-based download links with a configurable expiry and HMAC signature.\n* Per-file access policies: login requirement, IP lock, user binding, maximum download count, and hourly rate limiting.\n* Local and remote (HTTPS) file delivery through storage provider profiles.\n* A shortcode to render a download link or button inside WordPress content.\n* An in-page login and registration popup for protected files.\n* Structured download event logs with filters, search, and export.\n* Bilingual Persian and English admin interface with Jalali and Gregorian calendars.\n* Safe, bounded data retention for expired tokens and stale logs.\n* Compatibility with WordPress 7.1 and caching layers."
}
```

---

## ۵. چک‌لیست قبل از بسته‌سازی و انتشار

قبل از ساخت بسته و ایجاد انتشار عمومی:

1. **بررسی شماره نسخه:**
   - `src/sd-lc.php` -> خط `* Version: 1.0.0` و `define( 'SD_VERSION', '1.0.0' );`
   - `readme.txt` -> خط `Stable tag: 1.0.0` و `Tested up to: 7.1`
   - `src/includes/core/class-update-checker.php` -> `$info->tested = '7.1';`
   - `CHANGELOG.md` -> بخش `## [1.0.0]`
2. **بررسی ترجمه‌ها:**
   - اجرای `php tools/i18n/build-translations.php` برای اطمینان از تازه‌سازی و هماهنگی کامل POT و PO/MO.
3. **اجرای تست‌های رگرسیون:**
   - اجرای تمام فایل‌های تست در پوشه `tests/` و اطمینان از پاس شدن کامل آن‌ها.
4. **تست نصب وردپرس:**
   - نصب بسته `sd-lc.zip` روی وردپرس (تست شده با نسخه 7.1 و PHP 8.2+).
   - فعال‌سازی افزونه و بررسی پیشخوان، مدیریت فایل‌ها، تنظیمات، شورت‌کد و لاگ‌ها.

---

## ۶. مراحل انتشار در گیت‌هاب (GitHub Release)

1. کامیت و پوش آخرین تغییرات به شاخه اصلی.
2. ایجاد تگ نسخه (مثلاً `v1.0.0`):
   ```bash
   git tag -a v1.0.0 -m "Release v1.0.0"
   git push origin v1.0.0
   ```
3. ایجاد یک Release جدید در صفحه GitHub Releases مخزن برای تگ `v1.0.0`.
4. آپلود دو فایل تولیدشده در قسمت Assets انتشار:
   - `sd-lc.zip` (بسته افزونه)
   - `update.json` (مانیفست بروزرسانی)
5. انتشار (Publish) نسخه.

</div>
