<?php
/**
 * Advance description of a W.O. bill: pick a wording from the Billing Advance Master (bill_advance_master.php)
 * or type any text. The bill keeps a COPY of the wording in bill_entries.advance_description -- never an id --
 * so editing or deleting a master row later never changes a saved bill.
 */

/** Active wordings of the master, A-Z. An empty list when the table is not there yet (the box then is plain free text). */
function bill_advance_options($conn) {
    try {
        $res = $conn->query("SELECT advance_description FROM bill_advance_master WHERE is_active = 1 ORDER BY advance_description");
        return $res ? array_column($res->fetch_all(MYSQLI_ASSOC), 'advance_description') : [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * The <select> behind the pick-or-type box (made searchable / typeable by includes/bill_advance_select.js).
 * $current is what the bill holds now: it is always offered and selected, even when the master no longer lists it.
 */
function bill_advance_select_html(array $options, $current) {
    $current = trim((string)$current);
    if ($current !== '' && !in_array($current, $options, true)) {
        array_unshift($options, $current);
    }
    $html = '<select id="advance_description" name="advance_description" class="advance-select" data-placeholder="Advance description">';
    $html .= '<option value=""></option>';
    foreach ($options as $text) {
        $e = htmlspecialchars($text, ENT_QUOTES);
        $html .= '<option value="' . $e . '"' . ($text === $current ? ' selected' : '') . '>' . $e . '</option>';
    }
    return $html . '</select>';
}
