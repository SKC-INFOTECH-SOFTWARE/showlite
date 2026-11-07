<?php
// Empty on the login page (index.php), where no one is signed in yet.
$role = $_SESSION['role'] ?? '';
$username = $_SESSION['username'] ?? '';

if (!function_exists('challan_print_text')) {
    /*
     * Challan data is stored HTML-encoded in the database (legacy saves used
     * htmlspecialchars before INSERT, sometimes more than once). Decode any
     * existing entities first, then encode exactly once for safe output, so
     * text like "Frame & Shutter" no longer prints as "&amp;".
     */
    function challan_print_text($value) {
        $value = (string) $value;
        do {
            $previous = $value;
            $value = htmlspecialchars_decode($value, ENT_QUOTES | ENT_HTML5);
        } while ($value !== $previous);
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('form_edit_val')) {
    function form_edit_val($value) {
        $value = (string) $value;
        do {
            $previous = $value;
            $value = htmlspecialchars_decode($value, ENT_QUOTES | ENT_HTML5);
        } while ($value !== $previous);
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('challan_print_trim')) {
    /*
     * Same normalisation as challan_print_text(), but truncates the decoded
     * plain text to $length characters before encoding. Used so the print
     * shows at most the same 40/10 characters allowed on entry.
     */
    function challan_print_trim($value, $length) {
        $value = (string) $value;
        do {
            $previous = $value;
            $value = htmlspecialchars_decode($value, ENT_QUOTES | ENT_HTML5);
        } while ($value !== $previous);
        return htmlspecialchars(mb_substr($value, 0, $length), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
