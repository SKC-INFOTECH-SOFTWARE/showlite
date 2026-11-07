<?php
function numberToWords($number) {
    $ones = [
        0 => '', 1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 
        5 => 'five', 6 => 'six', 7 => 'seven', 8 => 'eight', 9 => 'nine',
        10 => 'ten', 11 => 'eleven', 12 => 'twelve', 13 => 'thirteen', 
        14 => 'fourteen', 15 => 'fifteen', 16 => 'sixteen', 
        17 => 'seventeen', 18 => 'eighteen', 19 => 'nineteen'
    ];
    
    $tens = [
        2 => 'twenty', 3 => 'thirty', 4 => 'forty', 5 => 'fifty', 
        6 => 'sixty', 7 => 'seventy', 8 => 'eighty', 9 => 'ninety'
    ];
    
    $thousands = [
        0 => '', 1 => 'thousand', 2 => 'lakh', 3 => 'crore'
    ];
    
    if ($number == 0) return 'zero';
    
    $words = '';
    $groupIndex = 0;
    
    while ($number > 0) {
        $group = $number % 1000;
        if ($group > 0) {
            $groupWords = '';
            if ($group >= 100) {
                $groupWords .= $ones[floor($group / 100)] . ' hundred ';
                $group %= 100;
            }
            if ($group >= 20) {
                $groupWords .= $tens[floor($group / 10)] . ' ';
                $group %= 10;
            }
            if ($group > 0) {
                $groupWords .= $ones[$group] . ' ';
            }
            $words = trim($groupWords) . ' ' . $thousands[$groupIndex] . ' ' . $words;
        }
        $number = floor($number / 1000);
        $groupIndex++;
    }
    
    return trim($words);
}
?>