<?php
/**
 * Unit shown beside a challan quantity: singular for 1 (or less), plural for more than 1.
 *   SET -> SET / SETS    PC, PC. -> PC / PCS (PC. / PCS.)    NO, No. -> NO / NOS (No. / Nos.)    PAIR -> PAIR / PAIRS
 * Any other unit (KG, ...) is left exactly as it is. The text is returned raw: escape it when printing.
 */
if (!function_exists('challan_unit_label')) {
    function challan_unit_label($unit, $qty) {
        $unit = trim((string) $unit);
        $dot = (substr($unit, -1) === '.') ? '.' : '';
        $base = rtrim($unit, '.');
        $forms = [
            'SET' => ['SET', 'SETS'], 'SETS' => ['SET', 'SETS'],
            'PC' => ['PC', 'PCS'], 'PCS' => ['PC', 'PCS'],
            'NO' => ['NO', 'NOS'], 'NOS' => ['NO', 'NOS'],
            'PAIR' => ['PAIR', 'PAIRS'], 'PAIRS' => ['PAIR', 'PAIRS'],
        ];
        $key = strtoupper($base);
        if (!isset($forms[$key])) return $unit;
        $word = $forms[$key][((float) $qty > 1) ? 1 : 0];
        if ($base !== strtoupper($base)) $word = ucfirst(strtolower($word));   // keep "No." style
        return $word . $dot;
    }
}

/**
 * Quantity and unit on a challan print, e.g. "10 SETS" (HTML, already escaped). The unit stands in a box as wide as the
 * longest unit on the challan (CSS .qty-unit), so the digits end and the units start at the same place in every row and
 * in the TOTAL. $total = the challan's total quantity: it tells whether a plural unit is used anywhere on the challan.
 */
if (!function_exists('challan_qty_html')) {
    function challan_qty_html($qty, $unit, $total) {
        $label = challan_print_text(challan_unit_label($unit, $qty));
        $longest = challan_print_text(challan_unit_label($unit, $total));
        return challan_print_text($qty) . '<span class="qty-unit" data-unit="' . $longest . '"><span>' . $label . '</span></span>';
    }
}

/**
 * Address on a challan print (HTML, already escaped). The city and its pincode ("Kolkata- 700025") always stay together:
 * when the address needs a second line, both go there.
 */
if (!function_exists('challan_address_html')) {
    function challan_address_html($address) {
        $html = challan_print_text($address);
        return preg_replace('/[^\s,]+[\s,]*[-\x{2013}:]?\s*[1-9]\d{2}\s?\d{3}(?!\d)/u', '<span style="white-space: nowrap;">$0</span>', $html) ?? $html;
    }
}
