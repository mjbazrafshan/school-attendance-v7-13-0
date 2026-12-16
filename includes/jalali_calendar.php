<?php
declare(strict_types=1);

/** Gregorian date parts to Jalali date parts. */
/**
 * تابع gregorian_to_jalali: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $gy, $gm, $gd (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function gregorian_to_jalali(int $gy, int $gm, int $gd): array
{
    $gDays = [0,31,59,90,120,151,181,212,243,273,304,334];
    if ($gy > 1600) { $jy = 979; $gy -= 1600; }
    else { $jy = 0; $gy -= 621; }
    $gy2 = $gm > 2 ? $gy + 1 : $gy;
    $days = 365 * $gy
        + (int)floor(($gy2 + 3) / 4)
        - (int)floor(($gy2 + 99) / 100)
        + (int)floor(($gy2 + 399) / 400)
        - 80 + $gd + $gDays[$gm - 1];
    $jy += 33 * (int)floor($days / 12053);
    $days %= 12053;
    $jy += 4 * (int)floor($days / 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += (int)floor(($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        $jm = 1 + (int)floor($days / 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + (int)floor(($days - 186) / 30);
        $jd = 1 + (($days - 186) % 30);
    }
    return [$jy, $jm, $jd];
}

/** Jalali date parts to Gregorian date parts. */
/**
 * تابع jalali_to_gregorian: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $jy, $jm, $jd (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/app.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function jalali_to_gregorian(int $jy, int $jm, int $jd): ?array
{
    if ($jy < 1200 || $jy > 1600 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31) return null;
    $gy = $jy > 979 ? 1600 : 621;
    if ($jy > 979) $jy -= 979;
    $days = 365 * $jy + (int)floor($jy / 33) * 8 + (int)floor((($jy % 33) + 3) / 4) + 78 + $jd;
    if ($jm < 7) $days += ($jm - 1) * 31;
    else $days += (($jm - 7) * 30) + 186;
    $gy += 400 * (int)floor($days / 146097);
    $days %= 146097;
    if ($days > 36524) {
        $gy += 100 * (int)floor(--$days / 36524);
        $days %= 36524;
        if ($days >= 365) $days++;
    }
    $gy += 4 * (int)floor($days / 1461);
    $days %= 1461;
    if ($days > 365) {
        $gy += (int)floor(($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    $gd = $days + 1;
    $monthDays = [31, (($gy % 4 === 0 && ($gy % 100 !== 0 || $gy % 400 === 0)) ? 29 : 28), 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    for ($gm = 0; $gm < 12; $gm++) {
        if ($gd <= $monthDays[$gm]) break;
        $gd -= $monthDays[$gm];
    }
    $parts = [$gy, $gm + 1, $gd];
    return $parts;
}
