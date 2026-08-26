<?php
/**
 * Country dial codes, localized names and phone helpers.
 *
 * The COUNTRIES constant is generated data (ISO 3166-1 alpha-2, ITU E.164
 * dial codes from libphonenumber metadata, localized names from Unicode
 * CLDR via Babel, mobile-first national examples without the trunk zero).
 * Country names are data, not UI strings: both locales are bundled so the
 * register form can render names in the current language without inflating
 * the gettext catalogue with 245 duplicate msgids.
 *
 * @package Secure_Downloads
 */

defined( 'ABSPATH' ) || exit;

/**
 * Country code catalogue and phone-normalization helpers.
 */
class SD_Country_Codes {

	/**
	 * ISO 3166-1 alpha-2 => dial code + localized names + example digits.
	 *
	 * @var array<string, array{dial: string, name_en: string, name_fa: string, example: string}>
	 */
	private const COUNTRIES = array(
		'AS' => array(
			'dial'    => '1',
			'name_en' => 'American Samoa',
			'name_fa' => 'ساموآی امریکا',
			'example' => '6847331234',
		),
		'AI' => array(
			'dial'    => '1',
			'name_en' => 'Anguilla',
			'name_fa' => 'آنگویلا',
			'example' => '2642351234',
		),
		'AG' => array(
			'dial'    => '1',
			'name_en' => 'Antigua & Barbuda',
			'name_fa' => 'آنتیگوا و باربودا',
			'example' => '2684641234',
		),
		'BS' => array(
			'dial'    => '1',
			'name_en' => 'Bahamas',
			'name_fa' => 'باهاما',
			'example' => '2423591234',
		),
		'BB' => array(
			'dial'    => '1',
			'name_en' => 'Barbados',
			'name_fa' => 'باربادوس',
			'example' => '2462501234',
		),
		'BM' => array(
			'dial'    => '1',
			'name_en' => 'Bermuda',
			'name_fa' => 'برمودا',
			'example' => '4413701234',
		),
		'VG' => array(
			'dial'    => '1',
			'name_en' => 'British Virgin Islands',
			'name_fa' => 'جزایر ویرجین بریتانیا',
			'example' => '2843001234',
		),
		'CA' => array(
			'dial'    => '1',
			'name_en' => 'Canada',
			'name_fa' => 'کانادا',
			'example' => '5062345678',
		),
		'KY' => array(
			'dial'    => '1',
			'name_en' => 'Cayman Islands',
			'name_fa' => 'جزایر کِیمن',
			'example' => '3453231234',
		),
		'DM' => array(
			'dial'    => '1',
			'name_en' => 'Dominica',
			'name_fa' => 'دومینیکا',
			'example' => '7672251234',
		),
		'DO' => array(
			'dial'    => '1',
			'name_en' => 'Dominican Republic',
			'name_fa' => 'جمهوری دومینیکن',
			'example' => '8092345678',
		),
		'GD' => array(
			'dial'    => '1',
			'name_en' => 'Grenada',
			'name_fa' => 'گرنادا',
			'example' => '4734031234',
		),
		'GU' => array(
			'dial'    => '1',
			'name_en' => 'Guam',
			'name_fa' => 'گوام',
			'example' => '6713001234',
		),
		'JM' => array(
			'dial'    => '1',
			'name_en' => 'Jamaica',
			'name_fa' => 'جامائیکا',
			'example' => '8762101234',
		),
		'MS' => array(
			'dial'    => '1',
			'name_en' => 'Montserrat',
			'name_fa' => 'مونت‌سرات',
			'example' => '6644923456',
		),
		'MP' => array(
			'dial'    => '1',
			'name_en' => 'Northern Mariana Islands',
			'name_fa' => 'جزایر ماریانای شمالی',
			'example' => '6702345678',
		),
		'PR' => array(
			'dial'    => '1',
			'name_en' => 'Puerto Rico',
			'name_fa' => 'پورتوریکو',
			'example' => '7872345678',
		),
		'SX' => array(
			'dial'    => '1',
			'name_en' => 'Sint Maarten',
			'name_fa' => 'سنت مارتن',
			'example' => '7215205678',
		),
		'KN' => array(
			'dial'    => '1',
			'name_en' => 'St. Kitts & Nevis',
			'name_fa' => 'سنت کیتس و نویس',
			'example' => '8697652917',
		),
		'LC' => array(
			'dial'    => '1',
			'name_en' => 'St. Lucia',
			'name_fa' => 'سنت لوسیا',
			'example' => '7582845678',
		),
		'VC' => array(
			'dial'    => '1',
			'name_en' => 'St. Vincent & Grenadines',
			'name_fa' => 'سنت وینسنت و گرنادین',
			'example' => '7844301234',
		),
		'TT' => array(
			'dial'    => '1',
			'name_en' => 'Trinidad & Tobago',
			'name_fa' => 'ترینیداد و توباگو',
			'example' => '8682911234',
		),
		'TC' => array(
			'dial'    => '1',
			'name_en' => 'Turks & Caicos Islands',
			'name_fa' => 'جزایر تورکس و کایکوس',
			'example' => '6492311234',
		),
		'VI' => array(
			'dial'    => '1',
			'name_en' => 'U.S. Virgin Islands',
			'name_fa' => 'جزایر ویرجین ایالات متحده',
			'example' => '3406421234',
		),
		'US' => array(
			'dial'    => '1',
			'name_en' => 'United States',
			'name_fa' => 'ایالات متحده',
			'example' => '2015550123',
		),
		'KZ' => array(
			'dial'    => '7',
			'name_en' => 'Kazakhstan',
			'name_fa' => 'قزاقستان',
			'example' => '87710009998',
		),
		'RU' => array(
			'dial'    => '7',
			'name_en' => 'Russia',
			'name_fa' => 'روسیه',
			'example' => '89123456789',
		),
		'EG' => array(
			'dial'    => '20',
			'name_en' => 'Egypt',
			'name_fa' => 'مصر',
			'example' => '1001234567',
		),
		'ZA' => array(
			'dial'    => '27',
			'name_en' => 'South Africa',
			'name_fa' => 'افریقای جنوبی',
			'example' => '711234567',
		),
		'GR' => array(
			'dial'    => '30',
			'name_en' => 'Greece',
			'name_fa' => 'یونان',
			'example' => '6912345678',
		),
		'NL' => array(
			'dial'    => '31',
			'name_en' => 'Netherlands',
			'name_fa' => 'هلند',
			'example' => '612345678',
		),
		'BE' => array(
			'dial'    => '32',
			'name_en' => 'Belgium',
			'name_fa' => 'بلژیک',
			'example' => '450001234',
		),
		'FR' => array(
			'dial'    => '33',
			'name_en' => 'France',
			'name_fa' => 'فرانسه',
			'example' => '612345678',
		),
		'ES' => array(
			'dial'    => '34',
			'name_en' => 'Spain',
			'name_fa' => 'اسپانیا',
			'example' => '612345678',
		),
		'HU' => array(
			'dial'    => '36',
			'name_en' => 'Hungary',
			'name_fa' => 'مجارستان',
			'example' => '6201234567',
		),
		'IT' => array(
			'dial'    => '39',
			'name_en' => 'Italy',
			'name_fa' => 'ایتالیا',
			'example' => '3123456789',
		),
		'VA' => array(
			'dial'    => '39',
			'name_en' => 'Vatican City',
			'name_fa' => 'واتیکان',
			'example' => '3123456789',
		),
		'RO' => array(
			'dial'    => '40',
			'name_en' => 'Romania',
			'name_fa' => 'رومانی',
			'example' => '712034567',
		),
		'CH' => array(
			'dial'    => '41',
			'name_en' => 'Switzerland',
			'name_fa' => 'سوئیس',
			'example' => '781234567',
		),
		'AT' => array(
			'dial'    => '43',
			'name_en' => 'Austria',
			'name_fa' => 'اتریش',
			'example' => '664123456',
		),
		'GG' => array(
			'dial'    => '44',
			'name_en' => 'Guernsey',
			'name_fa' => 'گرنزی',
			'example' => '7781123456',
		),
		'IM' => array(
			'dial'    => '44',
			'name_en' => 'Isle of Man',
			'name_fa' => 'جزیرهٔ من',
			'example' => '7924123456',
		),
		'JE' => array(
			'dial'    => '44',
			'name_en' => 'Jersey',
			'name_fa' => 'جرزی',
			'example' => '7797712345',
		),
		'GB' => array(
			'dial'    => '44',
			'name_en' => 'United Kingdom',
			'name_fa' => 'بریتانیا',
			'example' => '7400123456',
		),
		'DK' => array(
			'dial'    => '45',
			'name_en' => 'Denmark',
			'name_fa' => 'دانمارک',
			'example' => '34412345',
		),
		'SE' => array(
			'dial'    => '46',
			'name_en' => 'Sweden',
			'name_fa' => 'سوئد',
			'example' => '701234567',
		),
		'NO' => array(
			'dial'    => '47',
			'name_en' => 'Norway',
			'name_fa' => 'نروژ',
			'example' => '40612345',
		),
		'SJ' => array(
			'dial'    => '47',
			'name_en' => 'Svalbard & Jan Mayen',
			'name_fa' => 'سوالبارد و یان ماین',
			'example' => '41234567',
		),
		'PL' => array(
			'dial'    => '48',
			'name_en' => 'Poland',
			'name_fa' => 'لهستان',
			'example' => '512345678',
		),
		'DE' => array(
			'dial'    => '49',
			'name_en' => 'Germany',
			'name_fa' => 'آلمان',
			'example' => '15123456789',
		),
		'PE' => array(
			'dial'    => '51',
			'name_en' => 'Peru',
			'name_fa' => 'پرو',
			'example' => '912345678',
		),
		'MX' => array(
			'dial'    => '52',
			'name_en' => 'Mexico',
			'name_fa' => 'مکزیک',
			'example' => '2221234567',
		),
		'CU' => array(
			'dial'    => '53',
			'name_en' => 'Cuba',
			'name_fa' => 'کوبا',
			'example' => '51234567',
		),
		'AR' => array(
			'dial'    => '54',
			'name_en' => 'Argentina',
			'name_fa' => 'آرژانتین',
			'example' => '111523456789',
		),
		'BR' => array(
			'dial'    => '55',
			'name_en' => 'Brazil',
			'name_fa' => 'برزیل',
			'example' => '11961234567',
		),
		'CL' => array(
			'dial'    => '56',
			'name_en' => 'Chile',
			'name_fa' => 'شیلی',
			'example' => '221234567',
		),
		'CO' => array(
			'dial'    => '57',
			'name_en' => 'Colombia',
			'name_fa' => 'کلمبیا',
			'example' => '3211234567',
		),
		'VE' => array(
			'dial'    => '58',
			'name_en' => 'Venezuela',
			'name_fa' => 'ونزوئلا',
			'example' => '4121234567',
		),
		'MY' => array(
			'dial'    => '60',
			'name_en' => 'Malaysia',
			'name_fa' => 'مالزی',
			'example' => '123456789',
		),
		'AU' => array(
			'dial'    => '61',
			'name_en' => 'Australia',
			'name_fa' => 'استرالیا',
			'example' => '412345678',
		),
		'CX' => array(
			'dial'    => '61',
			'name_en' => 'Christmas Island',
			'name_fa' => 'جزیرهٔ کریسمس',
			'example' => '412345678',
		),
		'CC' => array(
			'dial'    => '61',
			'name_en' => 'Cocos (Keeling) Islands',
			'name_fa' => 'جزایر کوکوس',
			'example' => '412345678',
		),
		'ID' => array(
			'dial'    => '62',
			'name_en' => 'Indonesia',
			'name_fa' => 'اندونزی',
			'example' => '812345678',
		),
		'PH' => array(
			'dial'    => '63',
			'name_en' => 'Philippines',
			'name_fa' => 'فیلیپین',
			'example' => '9051234567',
		),
		'NZ' => array(
			'dial'    => '64',
			'name_en' => 'New Zealand',
			'name_fa' => 'نیوزیلند',
			'example' => '211234567',
		),
		'SG' => array(
			'dial'    => '65',
			'name_en' => 'Singapore',
			'name_fa' => 'سنگاپور',
			'example' => '81234567',
		),
		'TH' => array(
			'dial'    => '66',
			'name_en' => 'Thailand',
			'name_fa' => 'تایلند',
			'example' => '812345678',
		),
		'JP' => array(
			'dial'    => '81',
			'name_en' => 'Japan',
			'name_fa' => 'ژاپن',
			'example' => '9012345678',
		),
		'KR' => array(
			'dial'    => '82',
			'name_en' => 'South Korea',
			'name_fa' => 'کرهٔ جنوبی',
			'example' => '1020000000',
		),
		'VN' => array(
			'dial'    => '84',
			'name_en' => 'Vietnam',
			'name_fa' => 'ویتنام',
			'example' => '912345678',
		),
		'CN' => array(
			'dial'    => '86',
			'name_en' => 'China',
			'name_fa' => 'چین',
			'example' => '13123456789',
		),
		'TR' => array(
			'dial'    => '90',
			'name_en' => 'Türkiye',
			'name_fa' => 'ترکیه',
			'example' => '5012345678',
		),
		'IN' => array(
			'dial'    => '91',
			'name_en' => 'India',
			'name_fa' => 'هند',
			'example' => '8123456789',
		),
		'PK' => array(
			'dial'    => '92',
			'name_en' => 'Pakistan',
			'name_fa' => 'پاکستان',
			'example' => '3012345678',
		),
		'AF' => array(
			'dial'    => '93',
			'name_en' => 'Afghanistan',
			'name_fa' => 'افغانستان',
			'example' => '701234567',
		),
		'LK' => array(
			'dial'    => '94',
			'name_en' => 'Sri Lanka',
			'name_fa' => 'سری‌لانکا',
			'example' => '712345678',
		),
		'MM' => array(
			'dial'    => '95',
			'name_en' => 'Myanmar (Burma)',
			'name_fa' => 'میانمار (برمه)',
			'example' => '92123456',
		),
		'IR' => array(
			'dial'    => '98',
			'name_en' => 'Iran',
			'name_fa' => 'ایران',
			'example' => '9123456789',
		),
		'SS' => array(
			'dial'    => '211',
			'name_en' => 'South Sudan',
			'name_fa' => 'سودان جنوبی',
			'example' => '977123456',
		),
		'MA' => array(
			'dial'    => '212',
			'name_en' => 'Morocco',
			'name_fa' => 'مراکش',
			'example' => '650123456',
		),
		'EH' => array(
			'dial'    => '212',
			'name_en' => 'Western Sahara',
			'name_fa' => 'صحرای غربی',
			'example' => '650123456',
		),
		'DZ' => array(
			'dial'    => '213',
			'name_en' => 'Algeria',
			'name_fa' => 'الجزایر',
			'example' => '551234567',
		),
		'TN' => array(
			'dial'    => '216',
			'name_en' => 'Tunisia',
			'name_fa' => 'تونس',
			'example' => '20123456',
		),
		'LY' => array(
			'dial'    => '218',
			'name_en' => 'Libya',
			'name_fa' => 'لیبی',
			'example' => '912345678',
		),
		'GM' => array(
			'dial'    => '220',
			'name_en' => 'Gambia',
			'name_fa' => 'گامبیا',
			'example' => '3012345',
		),
		'SN' => array(
			'dial'    => '221',
			'name_en' => 'Senegal',
			'name_fa' => 'سنگال',
			'example' => '701234567',
		),
		'MR' => array(
			'dial'    => '222',
			'name_en' => 'Mauritania',
			'name_fa' => 'موریتانی',
			'example' => '22123456',
		),
		'ML' => array(
			'dial'    => '223',
			'name_en' => 'Mali',
			'name_fa' => 'مالی',
			'example' => '65012345',
		),
		'GN' => array(
			'dial'    => '224',
			'name_en' => 'Guinea',
			'name_fa' => 'گینه',
			'example' => '601123456',
		),
		'CI' => array(
			'dial'    => '225',
			'name_en' => 'Côte d’Ivoire',
			'name_fa' => 'ساحل عاج',
			'example' => '123456789',
		),
		'BF' => array(
			'dial'    => '226',
			'name_en' => 'Burkina Faso',
			'name_fa' => 'بورکینافاسو',
			'example' => '70123456',
		),
		'NE' => array(
			'dial'    => '227',
			'name_en' => 'Niger',
			'name_fa' => 'نیجر',
			'example' => '93123456',
		),
		'TG' => array(
			'dial'    => '228',
			'name_en' => 'Togo',
			'name_fa' => 'توگو',
			'example' => '90112345',
		),
		'BJ' => array(
			'dial'    => '229',
			'name_en' => 'Benin',
			'name_fa' => 'بنین',
			'example' => '195123456',
		),
		'MU' => array(
			'dial'    => '230',
			'name_en' => 'Mauritius',
			'name_fa' => 'موریس',
			'example' => '52512345',
		),
		'LR' => array(
			'dial'    => '231',
			'name_en' => 'Liberia',
			'name_fa' => 'لیبریا',
			'example' => '770123456',
		),
		'SL' => array(
			'dial'    => '232',
			'name_en' => 'Sierra Leone',
			'name_fa' => 'سیرالئون',
			'example' => '25123456',
		),
		'GH' => array(
			'dial'    => '233',
			'name_en' => 'Ghana',
			'name_fa' => 'غنا',
			'example' => '231234567',
		),
		'NG' => array(
			'dial'    => '234',
			'name_en' => 'Nigeria',
			'name_fa' => 'نیجریه',
			'example' => '8021234567',
		),
		'TD' => array(
			'dial'    => '235',
			'name_en' => 'Chad',
			'name_fa' => 'چاد',
			'example' => '63012345',
		),
		'CF' => array(
			'dial'    => '236',
			'name_en' => 'Central African Republic',
			'name_fa' => 'جمهوری افریقای مرکزی',
			'example' => '70012345',
		),
		'CM' => array(
			'dial'    => '237',
			'name_en' => 'Cameroon',
			'name_fa' => 'کامرون',
			'example' => '671234567',
		),
		'CV' => array(
			'dial'    => '238',
			'name_en' => 'Cape Verde',
			'name_fa' => 'کیپ‌ورد',
			'example' => '9911234',
		),
		'ST' => array(
			'dial'    => '239',
			'name_en' => 'São Tomé & Príncipe',
			'name_fa' => 'سائوتومه و پرینسیپ',
			'example' => '9812345',
		),
		'GQ' => array(
			'dial'    => '240',
			'name_en' => 'Equatorial Guinea',
			'name_fa' => 'گینهٔ استوایی',
			'example' => '222123456',
		),
		'GA' => array(
			'dial'    => '241',
			'name_en' => 'Gabon',
			'name_fa' => 'گابن',
			'example' => '6031234',
		),
		'CG' => array(
			'dial'    => '242',
			'name_en' => 'Congo - Brazzaville',
			'name_fa' => 'کنگو - برازویل',
			'example' => '61234567',
		),
		'CD' => array(
			'dial'    => '243',
			'name_en' => 'Congo - Kinshasa',
			'name_fa' => 'کنگو - کینشاسا',
			'example' => '991234567',
		),
		'AO' => array(
			'dial'    => '244',
			'name_en' => 'Angola',
			'name_fa' => 'آنگولا',
			'example' => '923123456',
		),
		'GW' => array(
			'dial'    => '245',
			'name_en' => 'Guinea-Bissau',
			'name_fa' => 'گینهٔ بیسائو',
			'example' => '955012345',
		),
		'IO' => array(
			'dial'    => '246',
			'name_en' => 'British Indian Ocean Territory',
			'name_fa' => 'قلمرو بریتانیا در اقیانوس هند',
			'example' => '3801234',
		),
		'AC' => array(
			'dial'    => '247',
			'name_en' => 'Ascension Island',
			'name_fa' => 'جزایر آسنسیون',
			'example' => '40123',
		),
		'SC' => array(
			'dial'    => '248',
			'name_en' => 'Seychelles',
			'name_fa' => 'سیشل',
			'example' => '2510123',
		),
		'SD' => array(
			'dial'    => '249',
			'name_en' => 'Sudan',
			'name_fa' => 'سودان',
			'example' => '911231234',
		),
		'RW' => array(
			'dial'    => '250',
			'name_en' => 'Rwanda',
			'name_fa' => 'رواندا',
			'example' => '720123456',
		),
		'ET' => array(
			'dial'    => '251',
			'name_en' => 'Ethiopia',
			'name_fa' => 'اتیوپی',
			'example' => '911234567',
		),
		'SO' => array(
			'dial'    => '252',
			'name_en' => 'Somalia',
			'name_fa' => 'سومالی',
			'example' => '71123456',
		),
		'DJ' => array(
			'dial'    => '253',
			'name_en' => 'Djibouti',
			'name_fa' => 'جیبوتی',
			'example' => '77831001',
		),
		'KE' => array(
			'dial'    => '254',
			'name_en' => 'Kenya',
			'name_fa' => 'کنیا',
			'example' => '712123456',
		),
		'TZ' => array(
			'dial'    => '255',
			'name_en' => 'Tanzania',
			'name_fa' => 'تانزانیا',
			'example' => '621234567',
		),
		'UG' => array(
			'dial'    => '256',
			'name_en' => 'Uganda',
			'name_fa' => 'اوگاندا',
			'example' => '712345678',
		),
		'BI' => array(
			'dial'    => '257',
			'name_en' => 'Burundi',
			'name_fa' => 'بوروندی',
			'example' => '79561234',
		),
		'MZ' => array(
			'dial'    => '258',
			'name_en' => 'Mozambique',
			'name_fa' => 'موزامبیک',
			'example' => '821234567',
		),
		'ZM' => array(
			'dial'    => '260',
			'name_en' => 'Zambia',
			'name_fa' => 'زامبیا',
			'example' => '955123456',
		),
		'MG' => array(
			'dial'    => '261',
			'name_en' => 'Madagascar',
			'name_fa' => 'ماداگاسکار',
			'example' => '321234567',
		),
		'YT' => array(
			'dial'    => '262',
			'name_en' => 'Mayotte',
			'name_fa' => 'مایوت',
			'example' => '639012345',
		),
		'RE' => array(
			'dial'    => '262',
			'name_en' => 'Réunion',
			'name_fa' => 'رئونیون',
			'example' => '692123456',
		),
		'ZW' => array(
			'dial'    => '263',
			'name_en' => 'Zimbabwe',
			'name_fa' => 'زیمبابوه',
			'example' => '712345678',
		),
		'NA' => array(
			'dial'    => '264',
			'name_en' => 'Namibia',
			'name_fa' => 'نامیبیا',
			'example' => '811234567',
		),
		'MW' => array(
			'dial'    => '265',
			'name_en' => 'Malawi',
			'name_fa' => 'مالاوی',
			'example' => '991234567',
		),
		'LS' => array(
			'dial'    => '266',
			'name_en' => 'Lesotho',
			'name_fa' => 'لسوتو',
			'example' => '50123456',
		),
		'BW' => array(
			'dial'    => '267',
			'name_en' => 'Botswana',
			'name_fa' => 'بوتسوانا',
			'example' => '71123456',
		),
		'SZ' => array(
			'dial'    => '268',
			'name_en' => 'Eswatini',
			'name_fa' => 'اسواتینی',
			'example' => '76123456',
		),
		'KM' => array(
			'dial'    => '269',
			'name_en' => 'Comoros',
			'name_fa' => 'کومور',
			'example' => '3212345',
		),
		'SH' => array(
			'dial'    => '290',
			'name_en' => 'St. Helena',
			'name_fa' => 'سنت هلن',
			'example' => '51234',
		),
		'TA' => array(
			'dial'    => '290',
			'name_en' => 'Tristan da Cunha',
			'name_fa' => 'تریستان دا کونا',
			'example' => '8999',
		),
		'ER' => array(
			'dial'    => '291',
			'name_en' => 'Eritrea',
			'name_fa' => 'اریتره',
			'example' => '7123456',
		),
		'AW' => array(
			'dial'    => '297',
			'name_en' => 'Aruba',
			'name_fa' => 'آروبا',
			'example' => '5601234',
		),
		'FO' => array(
			'dial'    => '298',
			'name_en' => 'Faroe Islands',
			'name_fa' => 'جزایر فارو',
			'example' => '211234',
		),
		'GL' => array(
			'dial'    => '299',
			'name_en' => 'Greenland',
			'name_fa' => 'گرینلند',
			'example' => '221234',
		),
		'GI' => array(
			'dial'    => '350',
			'name_en' => 'Gibraltar',
			'name_fa' => 'جبل‌الطارق',
			'example' => '57123456',
		),
		'PT' => array(
			'dial'    => '351',
			'name_en' => 'Portugal',
			'name_fa' => 'پرتغال',
			'example' => '912345678',
		),
		'LU' => array(
			'dial'    => '352',
			'name_en' => 'Luxembourg',
			'name_fa' => 'لوکزامبورگ',
			'example' => '628123456',
		),
		'IE' => array(
			'dial'    => '353',
			'name_en' => 'Ireland',
			'name_fa' => 'ایرلند',
			'example' => '850123456',
		),
		'IS' => array(
			'dial'    => '354',
			'name_en' => 'Iceland',
			'name_fa' => 'ایسلند',
			'example' => '6111234',
		),
		'AL' => array(
			'dial'    => '355',
			'name_en' => 'Albania',
			'name_fa' => 'آلبانی',
			'example' => '672123456',
		),
		'MT' => array(
			'dial'    => '356',
			'name_en' => 'Malta',
			'name_fa' => 'مالت',
			'example' => '96961234',
		),
		'CY' => array(
			'dial'    => '357',
			'name_en' => 'Cyprus',
			'name_fa' => 'قبرس',
			'example' => '96123456',
		),
		'FI' => array(
			'dial'    => '358',
			'name_en' => 'Finland',
			'name_fa' => 'فنلاند',
			'example' => '412345678',
		),
		'AX' => array(
			'dial'    => '358',
			'name_en' => 'Åland Islands',
			'name_fa' => 'جزایر آلاند',
			'example' => '412345678',
		),
		'BG' => array(
			'dial'    => '359',
			'name_en' => 'Bulgaria',
			'name_fa' => 'بلغارستان',
			'example' => '43012345',
		),
		'LT' => array(
			'dial'    => '370',
			'name_en' => 'Lithuania',
			'name_fa' => 'لیتوانی',
			'example' => '61234567',
		),
		'LV' => array(
			'dial'    => '371',
			'name_en' => 'Latvia',
			'name_fa' => 'لتونی',
			'example' => '21234567',
		),
		'EE' => array(
			'dial'    => '372',
			'name_en' => 'Estonia',
			'name_fa' => 'استونی',
			'example' => '51234567',
		),
		'MD' => array(
			'dial'    => '373',
			'name_en' => 'Moldova',
			'name_fa' => 'مولداوی',
			'example' => '62112345',
		),
		'AM' => array(
			'dial'    => '374',
			'name_en' => 'Armenia',
			'name_fa' => 'ارمنستان',
			'example' => '77123456',
		),
		'BY' => array(
			'dial'    => '375',
			'name_en' => 'Belarus',
			'name_fa' => 'بلاروس',
			'example' => '80294911911',
		),
		'AD' => array(
			'dial'    => '376',
			'name_en' => 'Andorra',
			'name_fa' => 'آندورا',
			'example' => '312345',
		),
		'MC' => array(
			'dial'    => '377',
			'name_en' => 'Monaco',
			'name_fa' => 'موناکو',
			'example' => '612345678',
		),
		'SM' => array(
			'dial'    => '378',
			'name_en' => 'San Marino',
			'name_fa' => 'سان‌مارینو',
			'example' => '66661212',
		),
		'UA' => array(
			'dial'    => '380',
			'name_en' => 'Ukraine',
			'name_fa' => 'اوکراین',
			'example' => '501234567',
		),
		'RS' => array(
			'dial'    => '381',
			'name_en' => 'Serbia',
			'name_fa' => 'صربستان',
			'example' => '601234567',
		),
		'ME' => array(
			'dial'    => '382',
			'name_en' => 'Montenegro',
			'name_fa' => 'مونته‌نگرو',
			'example' => '60123456',
		),
		'XK' => array(
			'dial'    => '383',
			'name_en' => 'Kosovo',
			'name_fa' => 'کوزوو',
			'example' => '43201234',
		),
		'HR' => array(
			'dial'    => '385',
			'name_en' => 'Croatia',
			'name_fa' => 'کرواسی',
			'example' => '921234567',
		),
		'SI' => array(
			'dial'    => '386',
			'name_en' => 'Slovenia',
			'name_fa' => 'اسلوونی',
			'example' => '31234567',
		),
		'BA' => array(
			'dial'    => '387',
			'name_en' => 'Bosnia & Herzegovina',
			'name_fa' => 'بوسنی و هرزگوین',
			'example' => '61123456',
		),
		'MK' => array(
			'dial'    => '389',
			'name_en' => 'North Macedonia',
			'name_fa' => 'مقدونیهٔ شمالی',
			'example' => '72345678',
		),
		'CZ' => array(
			'dial'    => '420',
			'name_en' => 'Czechia',
			'name_fa' => 'چک',
			'example' => '601123456',
		),
		'SK' => array(
			'dial'    => '421',
			'name_en' => 'Slovakia',
			'name_fa' => 'اسلواکی',
			'example' => '912123456',
		),
		'LI' => array(
			'dial'    => '423',
			'name_en' => 'Liechtenstein',
			'name_fa' => 'لیختن‌اشتاین',
			'example' => '660234567',
		),
		'FK' => array(
			'dial'    => '500',
			'name_en' => 'Falkland Islands',
			'name_fa' => 'جزایر فالکلند',
			'example' => '51234',
		),
		'BZ' => array(
			'dial'    => '501',
			'name_en' => 'Belize',
			'name_fa' => 'بلیز',
			'example' => '6221234',
		),
		'GT' => array(
			'dial'    => '502',
			'name_en' => 'Guatemala',
			'name_fa' => 'گواتمالا',
			'example' => '51234567',
		),
		'SV' => array(
			'dial'    => '503',
			'name_en' => 'El Salvador',
			'name_fa' => 'السالوادور',
			'example' => '70123456',
		),
		'HN' => array(
			'dial'    => '504',
			'name_en' => 'Honduras',
			'name_fa' => 'هندوراس',
			'example' => '91234567',
		),
		'NI' => array(
			'dial'    => '505',
			'name_en' => 'Nicaragua',
			'name_fa' => 'نیکاراگوئه',
			'example' => '81234567',
		),
		'CR' => array(
			'dial'    => '506',
			'name_en' => 'Costa Rica',
			'name_fa' => 'کاستاریکا',
			'example' => '83123456',
		),
		'PA' => array(
			'dial'    => '507',
			'name_en' => 'Panama',
			'name_fa' => 'پاناما',
			'example' => '61234567',
		),
		'PM' => array(
			'dial'    => '508',
			'name_en' => 'St. Pierre & Miquelon',
			'name_fa' => 'سن پیر و میکلن',
			'example' => '551234',
		),
		'HT' => array(
			'dial'    => '509',
			'name_en' => 'Haiti',
			'name_fa' => 'هائیتی',
			'example' => '34101234',
		),
		'GP' => array(
			'dial'    => '590',
			'name_en' => 'Guadeloupe',
			'name_fa' => 'گوادلوپ',
			'example' => '690001234',
		),
		'BL' => array(
			'dial'    => '590',
			'name_en' => 'St. Barthélemy',
			'name_fa' => 'سن بارتلمی',
			'example' => '690001234',
		),
		'MF' => array(
			'dial'    => '590',
			'name_en' => 'St. Martin',
			'name_fa' => 'سنت مارتین',
			'example' => '690001234',
		),
		'BO' => array(
			'dial'    => '591',
			'name_en' => 'Bolivia',
			'name_fa' => 'بولیوی',
			'example' => '71234567',
		),
		'GY' => array(
			'dial'    => '592',
			'name_en' => 'Guyana',
			'name_fa' => 'گویان',
			'example' => '6091234',
		),
		'EC' => array(
			'dial'    => '593',
			'name_en' => 'Ecuador',
			'name_fa' => 'اکوادور',
			'example' => '991234567',
		),
		'GF' => array(
			'dial'    => '594',
			'name_en' => 'French Guiana',
			'name_fa' => 'گویان فرانسه',
			'example' => '694201234',
		),
		'PY' => array(
			'dial'    => '595',
			'name_en' => 'Paraguay',
			'name_fa' => 'پاراگوئه',
			'example' => '961456789',
		),
		'MQ' => array(
			'dial'    => '596',
			'name_en' => 'Martinique',
			'name_fa' => 'مارتینیک',
			'example' => '696201234',
		),
		'SR' => array(
			'dial'    => '597',
			'name_en' => 'Suriname',
			'name_fa' => 'سورینام',
			'example' => '7412345',
		),
		'UY' => array(
			'dial'    => '598',
			'name_en' => 'Uruguay',
			'name_fa' => 'اروگوئه',
			'example' => '94231234',
		),
		'BQ' => array(
			'dial'    => '599',
			'name_en' => 'Caribbean Netherlands',
			'name_fa' => 'جزایر کارائیب هلند',
			'example' => '3181234',
		),
		'CW' => array(
			'dial'    => '599',
			'name_en' => 'Curaçao',
			'name_fa' => 'کوراسائو',
			'example' => '95181234',
		),
		'TL' => array(
			'dial'    => '670',
			'name_en' => 'Timor-Leste',
			'name_fa' => 'تیمور-لسته',
			'example' => '77212345',
		),
		'NF' => array(
			'dial'    => '672',
			'name_en' => 'Norfolk Island',
			'name_fa' => 'جزیرهٔ نورفولک',
			'example' => '381234',
		),
		'BN' => array(
			'dial'    => '673',
			'name_en' => 'Brunei',
			'name_fa' => 'برونئی',
			'example' => '7123456',
		),
		'NR' => array(
			'dial'    => '674',
			'name_en' => 'Nauru',
			'name_fa' => 'نائورو',
			'example' => '5551234',
		),
		'PG' => array(
			'dial'    => '675',
			'name_en' => 'Papua New Guinea',
			'name_fa' => 'پاپوا گینهٔ نو',
			'example' => '70123456',
		),
		'TO' => array(
			'dial'    => '676',
			'name_en' => 'Tonga',
			'name_fa' => 'تونگا',
			'example' => '7715123',
		),
		'SB' => array(
			'dial'    => '677',
			'name_en' => 'Solomon Islands',
			'name_fa' => 'جزایر سلیمان',
			'example' => '7421234',
		),
		'VU' => array(
			'dial'    => '678',
			'name_en' => 'Vanuatu',
			'name_fa' => 'وانواتو',
			'example' => '5912345',
		),
		'FJ' => array(
			'dial'    => '679',
			'name_en' => 'Fiji',
			'name_fa' => 'فیجی',
			'example' => '7012345',
		),
		'PW' => array(
			'dial'    => '680',
			'name_en' => 'Palau',
			'name_fa' => 'پالائو',
			'example' => '6201234',
		),
		'WF' => array(
			'dial'    => '681',
			'name_en' => 'Wallis & Futuna',
			'name_fa' => 'والیس و فوتونا',
			'example' => '821234',
		),
		'CK' => array(
			'dial'    => '682',
			'name_en' => 'Cook Islands',
			'name_fa' => 'جزایر کوک',
			'example' => '71234',
		),
		'NU' => array(
			'dial'    => '683',
			'name_en' => 'Niue',
			'name_fa' => 'نیوئه',
			'example' => '8884012',
		),
		'WS' => array(
			'dial'    => '685',
			'name_en' => 'Samoa',
			'name_fa' => 'ساموآ',
			'example' => '7212345',
		),
		'KI' => array(
			'dial'    => '686',
			'name_en' => 'Kiribati',
			'name_fa' => 'کیریباتی',
			'example' => '72001234',
		),
		'NC' => array(
			'dial'    => '687',
			'name_en' => 'New Caledonia',
			'name_fa' => 'کالدونیای جدید',
			'example' => '751234',
		),
		'TV' => array(
			'dial'    => '688',
			'name_en' => 'Tuvalu',
			'name_fa' => 'تووالو',
			'example' => '901234',
		),
		'PF' => array(
			'dial'    => '689',
			'name_en' => 'French Polynesia',
			'name_fa' => 'پلی‌نزی فرانسه',
			'example' => '87123456',
		),
		'TK' => array(
			'dial'    => '690',
			'name_en' => 'Tokelau',
			'name_fa' => 'توکلائو',
			'example' => '7290',
		),
		'FM' => array(
			'dial'    => '691',
			'name_en' => 'Micronesia',
			'name_fa' => 'میکرونزی',
			'example' => '3501234',
		),
		'MH' => array(
			'dial'    => '692',
			'name_en' => 'Marshall Islands',
			'name_fa' => 'جزایر مارشال',
			'example' => '2351234',
		),
		'KP' => array(
			'dial'    => '850',
			'name_en' => 'North Korea',
			'name_fa' => 'کرهٔ شمالی',
			'example' => '1921234567',
		),
		'HK' => array(
			'dial'    => '852',
			'name_en' => 'Hong Kong SAR China',
			'name_fa' => 'هنگ‌کنگ، منطقهٔ ویژهٔ اداری چین',
			'example' => '51234567',
		),
		'MO' => array(
			'dial'    => '853',
			'name_en' => 'Macao SAR China',
			'name_fa' => 'ماکائو، منطقهٔ ویژهٔ اداری چین',
			'example' => '66123456',
		),
		'KH' => array(
			'dial'    => '855',
			'name_en' => 'Cambodia',
			'name_fa' => 'کامبوج',
			'example' => '91234567',
		),
		'LA' => array(
			'dial'    => '856',
			'name_en' => 'Laos',
			'name_fa' => 'لائوس',
			'example' => '2023123456',
		),
		'BD' => array(
			'dial'    => '880',
			'name_en' => 'Bangladesh',
			'name_fa' => 'بنگلادش',
			'example' => '1812345678',
		),
		'TW' => array(
			'dial'    => '886',
			'name_en' => 'Taiwan',
			'name_fa' => 'تایوان',
			'example' => '912345678',
		),
		'MV' => array(
			'dial'    => '960',
			'name_en' => 'Maldives',
			'name_fa' => 'مالدیو',
			'example' => '7712345',
		),
		'LB' => array(
			'dial'    => '961',
			'name_en' => 'Lebanon',
			'name_fa' => 'لبنان',
			'example' => '71123456',
		),
		'JO' => array(
			'dial'    => '962',
			'name_en' => 'Jordan',
			'name_fa' => 'اردن',
			'example' => '790123456',
		),
		'SY' => array(
			'dial'    => '963',
			'name_en' => 'Syria',
			'name_fa' => 'سوریه',
			'example' => '944567890',
		),
		'IQ' => array(
			'dial'    => '964',
			'name_en' => 'Iraq',
			'name_fa' => 'عراق',
			'example' => '7912345678',
		),
		'KW' => array(
			'dial'    => '965',
			'name_en' => 'Kuwait',
			'name_fa' => 'کویت',
			'example' => '50012345',
		),
		'SA' => array(
			'dial'    => '966',
			'name_en' => 'Saudi Arabia',
			'name_fa' => 'عربستان سعودی',
			'example' => '512345678',
		),
		'YE' => array(
			'dial'    => '967',
			'name_en' => 'Yemen',
			'name_fa' => 'یمن',
			'example' => '712345678',
		),
		'OM' => array(
			'dial'    => '968',
			'name_en' => 'Oman',
			'name_fa' => 'عمان',
			'example' => '92123456',
		),
		'PS' => array(
			'dial'    => '970',
			'name_en' => 'Palestinian Territories',
			'name_fa' => 'سرزمین‌های فلسطینی',
			'example' => '599123456',
		),
		'AE' => array(
			'dial'    => '971',
			'name_en' => 'United Arab Emirates',
			'name_fa' => 'امارات متحدهٔ عربی',
			'example' => '501234567',
		),
		'IL' => array(
			'dial'    => '972',
			'name_en' => 'Israel',
			'name_fa' => 'اسرائیل',
			'example' => '502345678',
		),
		'BH' => array(
			'dial'    => '973',
			'name_en' => 'Bahrain',
			'name_fa' => 'بحرین',
			'example' => '36001234',
		),
		'QA' => array(
			'dial'    => '974',
			'name_en' => 'Qatar',
			'name_fa' => 'قطر',
			'example' => '33123456',
		),
		'BT' => array(
			'dial'    => '975',
			'name_en' => 'Bhutan',
			'name_fa' => 'بوتان',
			'example' => '17123456',
		),
		'MN' => array(
			'dial'    => '976',
			'name_en' => 'Mongolia',
			'name_fa' => 'مغولستان',
			'example' => '88123456',
		),
		'NP' => array(
			'dial'    => '977',
			'name_en' => 'Nepal',
			'name_fa' => 'نپال',
			'example' => '9841234567',
		),
		'TJ' => array(
			'dial'    => '992',
			'name_en' => 'Tajikistan',
			'name_fa' => 'تاجیکستان',
			'example' => '917123456',
		),
		'TM' => array(
			'dial'    => '993',
			'name_en' => 'Turkmenistan',
			'name_fa' => 'ترکمنستان',
			'example' => '866123456',
		),
		'AZ' => array(
			'dial'    => '994',
			'name_en' => 'Azerbaijan',
			'name_fa' => 'جمهوری آذربایجان',
			'example' => '401234567',
		),
		'GE' => array(
			'dial'    => '995',
			'name_en' => 'Georgia',
			'name_fa' => 'گرجستان',
			'example' => '555123456',
		),
		'KG' => array(
			'dial'    => '996',
			'name_en' => 'Kyrgyzstan',
			'name_fa' => 'قرقیزستان',
			'example' => '700123456',
		),
		'UZ' => array(
			'dial'    => '998',
			'name_en' => 'Uzbekistan',
			'name_fa' => 'ازبکستان',
			'example' => '912345678',
		),
	);

	/**
	 * Return the full, dial-code-ordered catalogue.
	 *
	 * @return array<string, array{dial: string, name_en: string, name_fa: string, example: string}>
	 */
	public static function all(): array {
		return self::COUNTRIES;
	}

	/**
	 * Whether the ISO code exists in the catalogue.
	 *
	 * @param string $iso ISO 3166-1 alpha-2 (case-insensitive).
	 * @return bool
	 */
	public static function is_valid_iso( string $iso ): bool {
		return isset( self::COUNTRIES[ strtoupper( $iso ) ] );
	}

	/**
	 * Dial code for an ISO code (without the leading +), or empty string.
	 *
	 * @param string $iso ISO code.
	 * @return string
	 */
	public static function dial_code( string $iso ): string {
		$iso = strtoupper( $iso );

		return isset( self::COUNTRIES[ $iso ] )
			? self::COUNTRIES[ $iso ]['dial']
			: '';
	}

	/**
	 * Localized country display name for the current locale.
	 *
	 * @param string $iso ISO code.
	 * @return string
	 */
	public static function display_name( string $iso ): string {
		$iso = strtoupper( $iso );

		if ( ! isset( self::COUNTRIES[ $iso ] ) ) {
			return $iso;
		}

		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : '';

		if ( 0 === strpos( $locale, 'fa' ) ) {
			return self::COUNTRIES[ $iso ]['name_fa'];
		}

		return self::COUNTRIES[ $iso ]['name_en'];
	}

	/**
	 * National example digits (without trunk zero) for placeholders/help.
	 *
	 * @param string $iso ISO code.
	 * @return string
	 */
	public static function national_example( string $iso ): string {
		$iso = strtoupper( $iso );

		return isset( self::COUNTRIES[ $iso ] )
			? self::COUNTRIES[ $iso ]['example']
			: '';
	}

	/**
	 * Normalize a national phone number to full E.164 (+CCNN...).
	 *
	 * Handles Persian/Arabic digits, separators (space, dash, parentheses),
	 * an optional leading +, and strips the trunk zero. The country is
	 * supplied separately (dropdown), so a leading + identical to the
	 * country dial code is also tolerated ("+98 912..." with ISO=IR).
	 *
	 * @param string $national Raw user input.
	 * @param string $iso      Selected ISO country code.
	 * @return string|false E.164 with leading +, or false when invalid.
	 */
	public static function normalize_phone( string $national, string $iso ) {
		$iso = strtoupper( $iso );

		if ( ! isset( self::COUNTRIES[ $iso ] ) ) {
			return false;
		}

		$digits = self::normalize_digits( $national );
		$digits = preg_replace( '/[\s\-\(\)\.]/', '', $digits );

		if ( ! is_string( $digits ) ) {
			return false;
		}

		$dial = self::COUNTRIES[ $iso ]['dial'];

		// Tolerate a leading "+<dial>" matching the chosen country.
		if ( 0 === strpos( $digits, '+' . $dial ) ) {
			$digits = substr( $digits, strlen( $dial ) + 1 );
		}

		// Strip the trunk prefix (leading zeros).
		$digits = ltrim( $digits, '0' );

		// E.164: max 15 digits including the country code.
		if ( ! preg_match( '/^\d{4,14}$/', $digits ) ) {
			return false;
		}

		if ( strlen( $dial ) + strlen( $digits ) > 15 ) {
			return false;
		}

		return '+' . $dial . $digits;
	}

	/**
	 * Regional-indicator flag emoji for an ISO code ("IR" => the IR flag).
	 *
	 * Note: Windows browsers render these as the ISO letters instead of a
	 * flag glyph — a known platform limitation, not a plugin bug.
	 *
	 * @param string $iso ISO code.
	 * @return string Flag emoji or empty string for invalid codes.
	 */
	public static function flag( string $iso ): string {
		$iso = strtoupper( $iso );

		if ( ! (bool) preg_match( '/^[A-Z]{2}$/', $iso ) ) {
			return '';
		}

		// Regional Indicator Symbol Letter A = U+1F1E6 (a 4-byte code point).
		$base = 0x1F1E6;

		return self::codepoint_to_utf8( $base + ord( $iso[0] ) - 65 )
			. self::codepoint_to_utf8( $base + ord( $iso[1] ) - 65 );
	}

	/**
	 * Encode a Unicode code point as UTF-8 bytes without mbstring/Intl.
	 *
	 * @param int $code Code point.
	 * @return string
	 */
	private static function codepoint_to_utf8( int $code ): string {
		if ( $code <= 0x7F ) {
			return chr( $code );
		}

		if ( $code <= 0x7FF ) {
			return chr( 0xC0 | ( $code >> 6 ) )
				. chr( 0x80 | ( $code & 0x3F ) );
		}

		if ( $code <= 0xFFFF ) {
			return chr( 0xE0 | ( $code >> 12 ) )
				. chr( 0x80 | ( ( $code >> 6 ) & 0x3F ) )
				. chr( 0x80 | ( $code & 0x3F ) );
		}

		return chr( 0xF0 | ( $code >> 18 ) )
			. chr( 0x80 | ( ( $code >> 12 ) & 0x3F ) )
			. chr( 0x80 | ( ( $code >> 6 ) & 0x3F ) )
			. chr( 0x80 | ( $code & 0x3F ) );
	}

	/**
	 * Localize plain digit strings for display without grouping separators.
	 *
	 * Unlike number_format_i18n(), this never adds thousands separators;
	 * it only maps Latin digits to Persian ones for fa_* locales. Suitable
	 * for phone-number examples where grouping would be wrong.
	 *
	 * @param string $digits Plain digit string.
	 * @return string
	 */
	public static function localize_digits( string $digits ): string {
		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : '';

		if ( 0 !== strpos( $locale, 'fa' ) ) {
			return $digits;
		}

		return strtr(
			$digits,
			array(
				'0' => '۰',
				'1' => '۱',
				'2' => '۲',
				'3' => '۳',
				'4' => '۴',
				'5' => '۵',
				'6' => '۶',
				'7' => '۷',
				'8' => '۸',
				'9' => '۹',
			)
		);
	}

	/**
	 * Convert Persian/Arabic digits to Latin digits.
	 *
	 * @param string $value Raw input.
	 * @return string
	 */
	public static function normalize_digits( string $value ): string {
		return strtr(
			$value,
			array(
				'۰' => '0',
				'۱' => '1',
				'۲' => '2',
				'۳' => '3',
				'۴' => '4',
				'۵' => '5',
				'۶' => '6',
				'۷' => '7',
				'۸' => '8',
				'۹' => '9',
				'٠' => '0',
				'١' => '1',
				'٢' => '2',
				'٣' => '3',
				'٤' => '4',
				'٥' => '5',
				'٦' => '6',
				'٧' => '7',
				'٨' => '8',
				'٩' => '9',
			)
		);
	}

	/**
	 * Detect the visitor's country ISO code from their IP address.
	 *
	 * Resolution chain (no external HTTP calls, privacy-preserving):
	 *  1. `sd_visitor_country_code` filter — wire MaxMind or a local DB.
	 *  2. Cloudflare's CF-IPCountry header, only behind a trusted proxy.
	 *  3. Country derived from the site locale (fa_IR → IR, en_US → US).
	 *
	 * Positive results are cached per-IP for 6 hours.
	 *
	 * @param string $ip Visitor IP (from SD_Security::get_client_ip()).
	 * @return string ISO code, always valid within the catalogue.
	 */
	public static function detect_country_for_ip( string $ip ): string {
		/**
		 * Filter the detected visitor country before any built-in detection.
		 *
		 * @param string $iso  Empty by default; return an ISO 3166-1 alpha-2 to override.
		 * @param string $ip   Visitor IP.
		 */
		$iso = (string) apply_filters( 'sd_visitor_country_code', '', $ip );

		if ( '' !== $iso && self::is_valid_iso( $iso ) ) {
			return strtoupper( $iso );
		}

		$cache_key = 'sd_ctry_' . md5( strtolower( trim( $ip ) ) );
		$cached    = get_transient( $cache_key );

		if ( is_string( $cached ) && self::is_valid_iso( $cached ) ) {
			return strtoupper( $cached );
		}

		$iso = self::detect_via_cloudflare();

		if ( '' === $iso ) {
			$iso = self::default_country();
		}

		set_transient( $cache_key, $iso, 6 * HOUR_IN_SECONDS );

		/**
		 * Filter the final detected country (after built-in resolution).
		 *
		 * @param string $iso Resolved ISO code.
		 * @param string $ip  Visitor IP.
		 */
		$iso = strtoupper( (string) apply_filters( 'sd_visitor_country_resolved', $iso, $ip ) );

		return self::is_valid_iso( $iso ) ? $iso : self::default_country();
	}

	/**
	 * Cloudflare geolocation header, trusted only behind trusted proxies.
	 *
	 * @return string ISO code or empty string.
	 */
	private static function detect_via_cloudflare(): string {
		if ( empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			return '';
		}

		$iso = strtoupper(
			sanitize_text_field(
				(string) wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] )
			)
		);

		// Cloudflare uses XX/T1 for unknown/Tor — never trust those.
		if ( ! self::is_valid_iso( $iso ) ) {
			return '';
		}

		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] )
			? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] )
			: '';

		if ( ! SD_Security::is_trusted_proxy( $remote_addr ) ) {
			return '';
		}

		return $iso;
	}

	/**
	 * Default country from the site locale (filterable).
	 *
	 * @return string ISO code, guaranteed valid.
	 */
	public static function default_country(): string {
		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : '';
		$iso    = '';

		if ( preg_match( '/_([A-Za-z]{2})\b/', $locale, $m ) ) {
			$candidate = strtoupper( $m[1] );

			if ( self::is_valid_iso( $candidate ) ) {
				$iso = $candidate;
			}
		}

		if ( '' === $iso ) {
			$iso = 0 === strpos( $locale, 'fa' ) ? 'IR' : 'US';
		}

		/**
		 * Filter the fallback country when detection yields nothing.
		 *
		 * @param string $iso ISO code.
		 */
		$iso = strtoupper( (string) apply_filters( 'sd_default_country_code', $iso ) );

		return self::is_valid_iso( $iso ) ? $iso : 'IR';
	}
}
