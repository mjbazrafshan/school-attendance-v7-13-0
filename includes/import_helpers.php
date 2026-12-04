<?php
/**
 * راهنمای فایل: includes/import_helpers.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

/** فایل CSV یا XLSX را به آرایه‌ای از ردیف‌ها تبدیل می‌کند. */
/**
 * تابع spreadsheet_column_index: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $cellReference (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/import_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function spreadsheet_column_index(string $cellReference): int
{
    preg_match('/^[A-Z]+/i', $cellReference, $matches);
    $letters = strtoupper($matches[0] ?? 'A');
    $index = 0;
    for ($i = 0, $len = strlen($letters); $i < $len; $i++) $index = $index * 26 + (ord($letters[$i]) - 64);
    return max(0, $index - 1);
}

/**
 * تابع read_xlsx_rows: خواندن یا بازیابی داده‌های مرتبط؛ شرایط و فیلترهای دقیق در بدنهٔ تابع کنترل می‌شوند.
 * ورودی‌ها: $path (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/import_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function read_xlsx_rows(string $path): array
{
    if (!class_exists('ZipArchive') || !function_exists('simplexml_load_string')) {
        throw new RuntimeException('برای خواندن مستقیم XLSX باید افزونه‌های PHP با نام‌های zip و simplexml فعال باشند. در غیر این صورت فایل را از Excel با فرمت CSV UTF-8 ذخیره و بارگذاری کنید.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('فایل XLSX باز نشد یا معتبر نیست.');
    try {
        // Prevent ZIP bombs; uploaded files are compressed but parsed entirely in PHP memory.
        $expanded=0;
        if ($zip->numFiles>2000) throw new RuntimeException('فایل XLSX بیش از حد پیچیده است.');
        for($i=0;$i<$zip->numFiles;$i++) {
            $stat=$zip->statIndex($i);
            $size=(int)($stat['size']??0);
            if($size>25*1024*1024) throw new RuntimeException('یکی از بخش‌های XLSX بیش از حد بزرگ است.');
            $expanded+=$size;
            if($expanded>60*1024*1024) throw new RuntimeException('حجم بازشده XLSX بیش از حد مجاز است.');
        }
        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sx = simplexml_load_string($sharedXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
            if ($sx !== false) {
                $items = $sx->xpath('//*[local-name()="si"]') ?: [];
                foreach ($items as $item) {
                    $textNodes = $item->xpath('.//*[local-name()="t"]') ?: [];
                    $text = '';
                    foreach ($textNodes as $node) $text .= (string)$node;
                    $shared[] = $text;
                }
            }
        }
        // مسیر برگه اول را از workbook و روابط داخلی فایل XLSX پیدا می‌کنیم.
        $sheetPath = 'xl/worksheets/sheet1.xml';
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($workbookXml !== false && $relsXml !== false) {
            $workbook = simplexml_load_string($workbookXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
            $rels = simplexml_load_string($relsXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
            $sheetNodes = $workbook ? ($workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]') ?: []) : [];
            $relNodes = $rels ? ($rels->xpath('//*[local-name()="Relationship"]') ?: []) : [];
            if (isset($sheetNodes[0])) {
                $sheetAttrs = $sheetNodes[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $firstRelId = (string)($sheetAttrs['id'] ?? '');
                foreach ($relNodes as $rel) {
                    if ((string)$rel['Id'] === $firstRelId) {
                        $target = ltrim((string)$rel['Target'], '/');
                        $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                        break;
                    }
                }
            }
        }
        $sheetXml = $zip->getFromName($sheetPath);
        if ($sheetXml === false) throw new RuntimeException('برگه اول فایل XLSX پیدا نشد.');
        $sheet = simplexml_load_string($sheetXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        if ($sheet === false) throw new RuntimeException('ساختار XML فایل XLSX معتبر نیست.');
        $xmlRows = $sheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [];
        $rows = [];
        if(count($xmlRows)>10001) throw new RuntimeException('ورود گروهی بیش از ۱۰ هزار ردیف در یک نوبت مجاز نیست.');
        foreach ($xmlRows as $xmlRow) {
            $cells = $xmlRow->xpath('./*[local-name()="c"]') ?: [];
            $row = [];
            foreach ($cells as $cell) {
                $ref = (string)$cell['r'];
                $index = spreadsheet_column_index($ref);
                $type = (string)$cell['t'];
                $valueNodes = $cell->xpath('./*[local-name()="v"]') ?: [];
                $value = isset($valueNodes[0]) ? (string)$valueNodes[0] : '';
                if ($type === 's' && $value !== '') $value = (string)($shared[(int)$value] ?? '');
                elseif ($type === 'inlineStr') {
                    $textNodes = $cell->xpath('.//*[local-name()="t"]') ?: [];
                    $value = '';
                    foreach ($textNodes as $textNode) $value .= (string)$textNode;
                }
                if($index>=80) throw new RuntimeException('تعداد ستون‌های فایل از سقف ۸۰ ستون بیشتر است.');
                $row[$index] = $value;
            }
            if ($row) {
                $max = max(array_keys($row));
                $filled = [];
                for ($i=0; $i <= $max; $i++) $filled[$i] = (string)($row[$i] ?? '');
                if (count($rows)===0 || array_filter($filled,static fn($v)=>trim((string)$v)!=='')) $rows[] = $filled;
            } else if (count($rows)===0) $rows[] = [];
        }
        // OOXML can represent a forbidden NUL as _x0000_. Decode only the password
        // escape needed for validation and its escaped-underscore literal, once.
        // Other fields retain their existing reader/normalization behavior.
        $passwordIndex=isset($rows[0])?(import_column_map($rows[0])['password']??null):null;
        if($passwordIndex!==null)foreach($rows as $i=>$row)if($i>0 && isset($row[$passwordIndex])) {
            $rows[$i][$passwordIndex]=preg_replace_callback('/_x(0000|005f)_/i',
                static fn(array $match):string=>strtolower($match[1])==='0000'?"\0":'_', $row[$passwordIndex]);
        }
        return $rows;
    } finally { $zip->close(); }
}

/**
 * تابع read_spreadsheet_rows: خواندن یا بازیابی داده‌های مرتبط؛ شرایط و فیلترهای دقیق در بدنهٔ تابع کنترل می‌شوند.
 * ورودی‌ها: $file (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/import_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function read_spreadsheet_rows(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('بارگذاری فایل کامل نشد. فایل را دوباره انتخاب کنید.');
    if (!is_uploaded_file($file['tmp_name'] ?? '')) throw new RuntimeException('فایل بارگذاری‌شده معتبر نیست.');
    if ((int)($file['size'] ?? 0) > 10 * 1024 * 1024) throw new RuntimeException('حجم فایل نباید بیشتر از ۱۰ مگابایت باشد.');
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext === 'xlsx') return read_xlsx_rows($file['tmp_name']);
    if ($ext !== 'csv') throw new RuntimeException('فقط فایل CSV یا XLSX پذیرفته می‌شود.');
    $handle = fopen($file['tmp_name'], 'rb');
    if (!$handle) throw new RuntimeException('فایل CSV خوانده نشد.');
    $firstLine = fgets($handle);
    if ($firstLine === false) { fclose($handle); throw new RuntimeException('فایل خالی است.'); }
    $commaCount = substr_count($firstLine, ',');
    $semiCount = substr_count($firstLine, ';');
    $delimiter = $semiCount > $commaCount ? ';' : ',';
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
        if (isset($row[0])) $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$row[0]);
        if(count($row)>80 || count($rows)>=10001) { fclose($handle); throw new RuntimeException('فایل نباید بیش از ۱۰ هزار ردیف داده یا ۸۰ ستون داشته باشد.'); }
        // Keep password bytes until field-specific validation. import_cell still
        // applies the established trim to every non-password field.
        $rows[] = array_map(static fn($v) => (string)$v, $row);
    }
    fclose($handle);
    return $rows;
}

/**
 * تابع normalize_import_header: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $header (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/import_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function normalize_import_header(string $header): string
{
    $value = strtolower(trim($header));
    $value = preg_replace('/[\s_\-\.\x{200c}\x{200f}\x{200e}]+/u', '', $value) ?? $value;
    $aliases = [
        'student_code' => ['studentcode','studentid','code','کددانشآموز','کددانشآموزی','شمارهدانشآموزی','کدهنرجو','کدهنرجویی'],
        'first_name' => ['firstname','first','name','نام','نامکوچک'],
        'last_name' => ['lastname','family','surname','نامخانوادگی','نامفامیل'],
        'national_code' => ['nationalcode','کدملی','شمارهملی'],
        'class_code' => ['classcode','codeclass','کدکلاس','شناسهکلاس'],
        'username' => ['username','user','نامکاربری','شناسهکاربری'],
        'password' => ['password','pass','رمز','رمزعبور','گذرواژه'],
        'phone' => ['phone','mobile','telephone','تلفن','شمارهتماس','موبایل'],
        'position_title'=>['positiontitle','position','سمت','عنوانسمت','پستسازمانی'],
        'manager_username'=>['managerusername','manager','مسئولمستقیم','نامکاربریمسیولمستقیم','نامکاربریمسیول'],
        'personnel_code'=>['personnelcode','staffcode','کدپرسنلی','کدکارمندی'],
        'notes'=>['notes','note','یادداشت','توضیحات'],
        'attendance_shift'=>['attendanceshift','shift','شیفت','شیفتکاری'],
        'workdays'=>['workdays','days','روزهایکاری','ایامکاری'],
        'active'=>['active','status','فعال','وضعیت'],
    ];
    foreach ($aliases as $key => $list) if (in_array($value, $list, true)) return $key;
    return $value;
}

/**
 * تابع import_column_map: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $header (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/import_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function import_column_map(array $header): array
{
    $map = [];
    foreach ($header as $i => $value) {
        $normalized = normalize_import_header((string)$value);
        if ($normalized !== '' && !isset($map[$normalized])) $map[$normalized] = (int)$i;
    }
    return $map;
}

/**
 * تابع import_cell: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $row, $map, $key (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/import_helpers.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function import_cell(array $row, array $map, string $key): string
{
    if (!isset($map[$key])) return '';
    return trim((string)($row[$map[$key]] ?? ''));
}

/** Reject forbidden raw bytes before preserving the legacy ASCII-whitespace trim.
 * Blank/whitespace-only passwords remain blank; internal spaces are unchanged.
 */
function import_password_cell(array $row, array $map): string
{
    $raw=isset($map['password'])?(string)($row[$map['password']]??''):'';
    if(str_contains($raw,"\0")) throw new RuntimeException('رمز عبور شامل نویسه نامعتبر است.');
    return trim($raw," \t\n\r\x0B");
}
