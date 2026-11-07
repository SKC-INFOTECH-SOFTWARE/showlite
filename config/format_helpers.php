<?php
// Indian numbering (lakh/crore) comma grouping, e.g. 1245980.5 -> "12,45,980.50".
if (!function_exists('inr_format')) {
    function inr_format($number, $decimals = 2) {
        $number = (float)$number;
        $sign = $number < 0 ? '-' : '';
        $number = abs($number);
        $parts = explode('.', number_format($number, $decimals, '.', ''));
        $int_part = $parts[0];
        $dec_part = $decimals > 0 ? '.' . $parts[1] : '';

        if (strlen($int_part) > 3) {
            $last_three = substr($int_part, -3);
            $rest = substr($int_part, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $int_part = $rest . ',' . $last_three;
        }

        return $sign . $int_part . $dec_part;
    }
}
