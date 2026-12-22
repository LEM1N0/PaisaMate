<?php
// lang.php - English / Nepali (Bikram Sambat) months and dates
// included at the end of db.php, so every page can use these functions

date_default_timezone_set('Asia/Kathmandu');

// ---- the user's calendar choice: 'en' or 'np' ----
if (isset($_SESSION['user_id']) && !isset($_SESSION['calendar'])) {
    $_SESSION['calendar'] = 'en';
    try {
        $uid = (int)$_SESSION['user_id'];
        $res = mysqli_query($conn, "SELECT calendar FROM users WHERE id = $uid");
        $row = mysqli_fetch_assoc($res);
        if ($row && in_array($row['calendar'], ['en', 'np'])) {
            $_SESSION['calendar'] = $row['calendar'];
        }
    } catch (Throwable $e) {
        
    }
}

function is_np() {
    return ($_SESSION['calendar'] ?? 'en') == 'np';
}

// ---- Bikram Sambat month lengths (2070 to 2095 BS = Apr 2013 to Apr 2039) ----
const AD_ANCHOR = '2013-04-14';   // = 1 Baisakh 2070 BS
const BS_DATA = [
    2070 => [31,31,31,32,31,31,29,30,30,29,30,30],
    2071 => [31,31,32,31,31,31,30,29,30,29,30,30],
    2072 => [31,32,31,32,31,30,30,29,30,29,30,30],
    2073 => [31,32,31,32,31,30,30,30,29,29,30,31],
    2074 => [31,31,31,32,31,31,30,29,30,29,30,30],
    2075 => [31,31,32,31,31,31,30,29,30,29,30,30],
    2076 => [31,32,31,32,31,30,30,30,29,29,30,30],
    2077 => [31,32,31,32,31,30,30,30,29,30,29,31],
    2078 => [31,31,31,32,31,31,30,29,30,29,30,30],
    2079 => [31,31,32,31,31,31,30,29,30,29,30,30],
    2080 => [31,32,31,32,31,30,30,30,29,29,30,30],
    2081 => [31,32,31,32,31,30,30,30,29,30,29,31],
    2082 => [31,31,32,31,31,31,30,29,30,29,30,30],
    2083 => [31,31,32,31,31,31,30,29,30,29,30,30],
    2084 => [31,31,32,31,31,30,30,30,29,30,30,30],
    2085 => [31,32,31,32,30,31,30,30,29,30,30,30],
    2086 => [30,32,31,32,31,30,30,30,29,30,30,30],
    2087 => [31,31,32,31,31,31,30,29,30,30,30,30],
    2088 => [30,31,32,32,30,31,30,30,29,30,30,30],
    2089 => [30,32,31,32,31,30,30,30,29,30,30,30],
    2090 => [30,32,31,32,31,30,30,30,29,30,30,30],
    2091 => [31,31,32,31,31,31,30,30,29,30,30,30],
    2092 => [30,31,32,32,31,30,30,30,29,30,30,30],
    2093 => [30,32,31,32,31,30,30,30,29,30,30,30],
    2094 => [31,31,32,31,31,30,30,30,29,30,30,30],
    2095 => [31,31,32,31,31,31,30,29,30,30,30,30],
];

// English date (Y-m-d) -> [year, month, day] in BS, or null if out of range
function ad_to_bs($ymd) {
    $t = strtotime($ymd . ' 00:00:00 UTC');
    if ($t === false) { return null; }
    $days = (int)round(($t - strtotime(AD_ANCHOR . ' 00:00:00 UTC')) / 86400);
    if ($days < 0) { return null; }
    foreach (BS_DATA as $year => $months) {
        $total = array_sum($months);
        if ($days < $total) {
            foreach ($months as $i => $len) {
                if ($days < $len) { return [$year, $i + 1, $days + 1]; }
                $days -= $len;
            }
        }
        $days -= $total;
    }
    return null;
}

// BS date -> English date (Y-m-d)
function bs_to_ad($y, $m, $d) {
    $days = 0;
    foreach (BS_DATA as $year => $months) {
        if ($year < $y) { $days += array_sum($months); }
    }
    for ($i = 1; $i < $m; $i++) { $days += BS_DATA[$y][$i - 1]; }
    $days += $d - 1;
    return gmdate('Y-m-d', strtotime(AD_ANCHOR . ' 00:00:00 UTC') + $days * 86400);
}

function np_month_name($m) {
    $names = ['Baisakh', 'Jestha', 'Asar', 'Shrawan', 'Bhadra', 'Ashwin', 'Kartik', 'Mangsir', 'Poush', 'Magh', 'Falgun', 'Chaitra'];
    return $names[$m - 1];
}

// a stored date for tables:  2026-12-02  or  Mangsir 16, 2083
function fmt_date($ymd) {
    if (!is_np()) { return $ymd; }
    $b = ad_to_bs($ymd);
    if (!$b) { return $ymd; }
    return np_month_name($b[1]) . ' ' . $b[2] . ', ' . $b[0];
}

// short label for the chart:  Mon 14  or  Poush 5
function fmt_short($ymd) {
    $en = date('D j', strtotime($ymd));
    if (!is_np()) { return $en; }
    $b = ad_to_bs($ymd);
    if (!$b) { return $en; }
    return np_month_name($b[1]) . ' ' . $b[2];
}

// today in words (pass 'en' or 'np' to preview one calendar)
function fmt_today($cal = null) {
    $np = ($cal === null) ? is_np() : ($cal == 'np');
    $en = date('l, j F Y');
    if (!$np) { return $en; }
    $b = ad_to_bs(date('Y-m-d'));
    if (!$b) { return $en; }
    return date('l') . ', ' . $b[2] . ' ' . np_month_name($b[1]) . ' ' . $b[0];
}

// one month in the chosen calendar: offset 0 = this month, -1 = last month
// returns start and end (English dates, for SQL) and a label (December 2026 / Poush 2083)
function period_info($offset = 0) {
    $first = date('Y-m-01', strtotime(date('Y-m-15') . sprintf(' %+d month', $offset)));
    $english = ['start' => $first, 'end' => date('Y-m-t', strtotime($first)), 'label' => date('F Y', strtotime($first))];

    if (!is_np()) { return $english; }

    $t = ad_to_bs(date('Y-m-d'));
    if (!$t) { return $english; }
    $y = $t[0];
    $m = $t[1] + $offset;
    while ($m < 1) { $m += 12; $y--; }
    while ($m > 12) { $m -= 12; $y++; }
    if (!array_key_exists($y, BS_DATA)) { return $english; }

    return [
        'start' => bs_to_ad($y, $m, 1),
        'end'   => bs_to_ad($y, $m, BS_DATA[$y][$m - 1]),
        'label' => np_month_name($m) . ' ' . $y
    ];
}

// a date field: a normal date box in English mode, three dropdowns in Nepali mode
// the form always receives an ENGLISH date (Y-m-d), so the PHP code that saves it stays the same
function date_input($name, $value = '', $max = '', $optional = false) {
    static $script_done = false;
    $n = htmlspecialchars($name);
    $v = htmlspecialchars($value);
    $m = htmlspecialchars($max);

    if (!is_np()) {
        echo '<input type="date" name="' . $n . '" value="' . $v . '"'
           . ($m != '' ? ' max="' . $m . '"' : '')
           . ($optional ? '' : ' required') . '>';
        return;
    }

    echo '<div class="np-date" data-value="' . $v . '" data-max="' . $m . '" data-optional="' . ($optional ? '1' : '0') . '">'
       . '<select class="np-y"></select><select class="np-m"></select><select class="np-d"></select>'
       . '<input type="hidden" name="' . $n . '" value="' . $v . '">'
       . '</div>';

    if (!$script_done) {
        $script_done = true;
        echo '<script>window.BS_DATA = ' . json_encode(BS_DATA) . ';</script>'
           . '<script src="nepali-date.js"></script>';
    }
}