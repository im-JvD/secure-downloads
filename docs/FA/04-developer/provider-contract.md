<div dir="rtl">

# قرارداد ارائه‌دهنده

[English version](../../EN/04-developer/provider-contract.md)

ارائه‌دهنده‌ها از طریق `SD_Provider_Interface` با افزونه هماهنگ می‌شوند. این قرارداد مشخص می‌کند provider چه قابلیت‌هایی دارد و چگونه فایل را اعتبارسنجی، metadata را دریافت یا stream را آماده می‌کند.

## قابلیت‌ها

هر provider می‌تواند قابلیت‌هایی مانند stream، metadata، remote یا range را اعلام کند. handler دانلود بر اساس قابلیت‌های اعلام‌شده رفتار مناسب را انتخاب می‌کند.

## Local Provider

`SD_Local_Provider` برای فایل‌های محلی استفاده می‌شود و مسیر فایل را در محدوده مجاز بررسی می‌کند.

## Download Host Provider

`SD_DownloadHostProvider` برای اتصال به هاست دانلود ریموت استفاده می‌شود. این provider endpoint، object key، وضعیت پروفایل، امنیت اتصال و اندازه پاسخ را کنترل می‌کند.

## اصل fail-closed

اگر provider ناشناخته باشد، پروفایل معتبر نباشد یا داده لازم ناقص باشد، درخواست باید رد شود.

</div>
