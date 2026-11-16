<?php
/**
 * Challan date rule shared by the challan entry and details pages (Materials, Glass, Site Work, Other, Scrap):
 *   the challan date cannot be before the date of the work order it is linked to, and cannot be after today.
 * The date inputs carry the same limits (min / max, see includes/challan_date_limit.js); this is the
 * authoritative check, because the input limits alone can be bypassed.
 *
 * Challans with no linked work order (Other - Direct) are only limited by "not after today". A Scrap challan
 * has no work order row, only a typed WO date: that date is used as the lower limit when it is filled in.
 */

/** Today's date (Y-m-d) in the business time zone, so the limit does not depend on the server's PHP time zone. */
function challan_today() {
    return (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
}

/**
 * Throws an Exception (shown to the user like the page's other save errors) when the date breaks the rule.
 * $work_order_id: linked work order (int) or null/0 for none. $manual_wo_date: Scrap's typed WO date, or null.
 */
function validate_challan_date($conn, $challan_date, $work_order_id = null, $manual_wo_date = null) {
    $dmy = function ($d) { return date('d/m/Y', strtotime($d)); };

    $d = trim((string)$challan_date);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        throw new Exception("Challan date is not a valid date.");
    }
    $today = challan_today();
    if ($d > $today) {
        throw new Exception("Challan date cannot be after today (" . $dmy($today) . ").");
    }

    $wo_date = null;
    if ($work_order_id) {
        $stmt = $conn->prepare("SELECT work_order_date FROM work_orders WHERE work_order_id = ?");
        $id = (int)$work_order_id;
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $wo_date = $row['work_order_date'] ?? null;
    } elseif ($manual_wo_date !== null && $manual_wo_date !== '') {
        $mw = trim((string)$manual_wo_date);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $mw)) $wo_date = $mw;
    }
    if ($wo_date && $d < $wo_date) {
        throw new Exception("Challan date cannot be before the work order date (" . $dmy($wo_date) . ").");
    }
}
