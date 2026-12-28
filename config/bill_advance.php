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
 * The Advance description box: a plain text box (any text, fully editable) with a suggestion list (<datalist>).
 * The list starts with the master wordings; includes/bill_advance_select.js puts the wordings already used on
 * earlier bills of the same client + site + work order in front of them (get_previous_bill_advances.php).
 * $readonly gives the same box without suggestions (view mode).
 */
function bill_advance_input_html(array $options, $current, $readonly = false) {
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
    $html = '<input type="text" id="advance_description" name="advance_description" maxlength="255" placeholder="Advance description" autocomplete="off"'
        . ' value="' . $e(trim((string)$current)) . '"' . ($readonly ? ' readonly' : ' list="advance_description_list"') . '>';
    if ($readonly) return $html;
    $html .= '<datalist id="advance_description_list" data-master="' . $e(json_encode(array_values($options))) . '">';
    foreach ($options as $text) {
        $html .= '<option value="' . $e($text) . '"></option>';
    }
    return $html . '</datalist>';
}
