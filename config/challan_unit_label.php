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
