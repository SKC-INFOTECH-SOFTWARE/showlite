<?php
/**
 * Whole rupees in Indian words, lowercase (callers apply ucwords() and add "Only"):
 *   3008778  => "thirty lakh eight thousand seven hundred seventy eight"
 *   25000000 => "two crore fifty lakh"
 * Indian grouping: hundreds (3 digits), then thousand, lakh (2 digits each), then crore.
 * Crore above 99 is spelled with hundreds ("one hundred twenty crore").
 */
function numberToWords($number) {
    $n = (int)round((float)$number);
    if ($n === 0) return 'zero';
    if ($n < 0) return 'minus ' . numberToWords(-$n);

    $ones = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
             'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen',
             'eighteen', 'nineteen'];
    $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    $two = function ($x) use ($ones, $tens) {
        return $x < 20 ? $ones[$x] : trim($tens[intdiv($x, 10)] . ' ' . $ones[$x % 10]);
    };
    $three = function ($x) use ($ones, $two) {
        $out = '';
        if ($x >= 100) { $out = $ones[intdiv($x, 100)] . ' hundred'; $x %= 100; }
        return trim($out . ' ' . ($x ? $two($x) : ''));
    };

    $words = [];
    $crore = intdiv($n, 10000000); $n %= 10000000;
    $lakh = intdiv($n, 100000);    $n %= 100000;
    $thousand = intdiv($n, 1000);  $n %= 1000;
    if ($crore)    $words[] = ($crore > 999 ? numberToWords($crore) : $three($crore)) . ' crore';
    if ($lakh)     $words[] = $two($lakh) . ' lakh';
    if ($thousand) $words[] = $two($thousand) . ' thousand';
    if ($n)        $words[] = $three($n);
    return implode(' ', $words);
}
?>
