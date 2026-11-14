<?php
/**
 * Date/Period filter clean-up shared by every report page, print and Excel export, so they all treat a range the
 * same way:
 *   - a value that is not a real yyyy-mm-dd date is dropped (treated as "not given");
 *   - from later than to is swapped (instead of returning an empty report).
 * Either date may be left empty: the report is then open on that side.
 */
function report_date_range($from, $to) {
    $clean = function ($d) {
        $d = trim((string)$d);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) return '';
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $d : '';
    };
    $from = $clean($from);
    $to = $clean($to);
    if ($from !== '' && $to !== '' && $from > $to) {
        [$from, $to] = [$to, $from];
    }
    return [$from, $to];
}

/** "13-11-2026 to 14-11-2026" / "From 13-11-2026" / "Up to 14-11-2026" / '' for the heading of a report. */
function report_period_text($from, $to) {
    $f = $from !== '' ? date('d-m-Y', strtotime($from)) : '';
    $t = $to !== '' ? date('d-m-Y', strtotime($to)) : '';
    if ($f !== '' && $t !== '') return $f . ' to ' . $t;
    if ($f !== '') return 'From ' . $f;
    if ($t !== '') return 'Up to ' . $t;
    return '';
}

/** The same period for a file name: "13-11-2026_to_14-11-2026" / "from_13-11-2026" / "upto_14-11-2026" / ''. */
function report_period_file_part($from, $to) {
    $f = $from !== '' ? date('d-m-Y', strtotime($from)) : '';
    $t = $to !== '' ? date('d-m-Y', strtotime($to)) : '';
    if ($f !== '' && $t !== '') return $f . '_to_' . $t;
    if ($f !== '') return 'from_' . $f;
    if ($t !== '') return 'upto_' . $t;
    return '';
}
