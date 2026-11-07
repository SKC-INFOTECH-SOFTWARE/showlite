<?php
include "./config/db.php";
include "./config/session.php";
require_once "./config/wo_payment_functions.php";

// Saves the advance rows and the "advance recovery %" of work_order_payment_details.php.
// GST and total are recomputed here (18% of basic). Permissions: the guard lets in users
// with W.O. Payment add OR edit; here adding rows needs `add`, and changing or deleting
// existing rows or the recovery % needs `edit`.

header('Content-Type: application/json');

function wop_adv_fail($message)
{
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

/** Posted amount -> float, or null when it isn't a number >= 0. */
function wop_adv_amount($raw)
{
    $raw = str_replace(',', '', trim((string)$raw));
    $raw = $raw === '' ? '0' : $raw;
    return is_numeric($raw) && (float)$raw >= 0 ? wop_r2($raw) : null;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    wop_adv_fail('Invalid request.');
}
$work_order_id = filter_var($_POST['work_order_id'] ?? '', FILTER_VALIDATE_INT);
$sheet = $work_order_id ? wop_load($conn, $work_order_id) : null;
if (!$sheet) {
    wop_adv_fail('Please select a valid work order.');
}

$existing = array_column($sheet['advances'], null, 'advance_id');
$posted = isset($_POST['advance']) && is_array($_POST['advance']) ? $_POST['advance'] : [];
$delete_ids = array_map('intval', isset($_POST['delete']) && is_array($_POST['delete']) ? $_POST['delete'] : []);

$pct = $sheet['recovery_pct'];
if (isset($_POST['advance_recovery_percentage'])) {
    $pct = wop_adv_amount($_POST['advance_recovery_percentage']);
    if ($pct === null || $pct > 100) {
        wop_adv_fail('Advance recovery % must be between 0 and 100.');
    }
}

// Work out what this request really does.
$inserts = [];
$updates = [];
foreach ($posted as $key => $data) {
    $description = trim((string)($data['description'] ?? ''));
    $basic = wop_adv_amount($data['basic_amount'] ?? '');
    if ($description === '' || mb_strlen($description) > 255) {
        wop_adv_fail('Every advance needs a description (up to 255 characters).');
    }
    if ($basic === null) {
        wop_adv_fail("Advance \"$description\": enter a valid basic amount (0 or more).");
    }
    $row = ['description' => $description, 'basic' => $basic];
    if (strpos((string)$key, 'new-') === 0) {
        $inserts[] = $row;
        continue;
    }
    $id = (int)$key;
    if (!isset($existing[$id])) {
        wop_adv_fail('One of the advances no longer exists. Please reload the page.');
    }
    if (in_array($id, $delete_ids, true)) {
        continue;
    }
    if ($description !== $existing[$id]['description'] || abs($basic - (float)$existing[$id]['basic_amount']) > 0.004) {
        $updates[$id] = $row;
    }
}
foreach ($delete_ids as $id) {
    if (!isset($existing[$id])) {
        wop_adv_fail('One of the advances to delete no longer exists. Please reload the page.');
    }
}
$pct_changed = abs($pct - $sheet['recovery_pct']) > 0.004;

if (!$inserts && !$updates && !$delete_ids && !$pct_changed) {
    wop_adv_fail('Nothing to save - no changes were made.');
}
if ($inserts && !Rbac::can('wo_payment', 'add')) {
    rbac_deny('wo_payment', 'add', 'save_advance_details.php');
}
if (($updates || $delete_ids || $pct_changed) && !Rbac::can('wo_payment', 'edit')) {
    rbac_deny('wo_payment', 'edit', 'save_advance_details.php');
}

// Totals after the change: no more than the order value, and not less than what saved
// bills have already adjusted (column F).
$new_total = 0.0;
foreach ($existing as $id => $a) {
    if (!in_array($id, $delete_ids, true)) {
        $new_total += isset($updates[$id]) ? $updates[$id]['basic'] : (float)$a['basic_amount'];
    }
}
$new_total = wop_r2($new_total + array_sum(array_column($inserts, 'basic')));
if ($new_total > $sheet['order']['basic'] + 0.005) {
    wop_adv_fail('Total advance (' . number_format($new_total, 2) . ') can\'t be more than the order value (' . number_format($sheet['order']['basic'], 2) . ').');
}
$adjusted = 0.0;
foreach ($sheet['bills'] as $bill) {
    $adjusted += $bill['saved'] ? $bill['F'] : 0;
}
if ($new_total + 0.005 < $adjusted) {
    wop_adv_fail('Total advance (' . number_format($new_total, 2) . ') can\'t be less than the advance already adjusted in saved bills (' . number_format($adjusted, 2) . ').');
}

try {
    $conn->begin_transaction();
    if ($inserts) {
        $stmt = $conn->prepare("INSERT INTO work_order_advance_details (work_order_id, description, basic_amount, gst_amount, total_amount) VALUES (?, ?, ?, ?, ?)");
        foreach ($inserts as $r) {
            $gst = wop_r2($r['basic'] * WOP_ORDER_GST_RATE);
            $total = wop_r2($r['basic'] + $gst);
            $stmt->bind_param("isddd", $work_order_id, $r['description'], $r['basic'], $gst, $total);
            $stmt->execute();
        }
        $stmt->close();
    }
    if ($updates) {
        $stmt = $conn->prepare("UPDATE work_order_advance_details SET description = ?, basic_amount = ?, gst_amount = ?, total_amount = ? WHERE advance_id = ? AND work_order_id = ?");
        foreach ($updates as $id => $r) {
            $gst = wop_r2($r['basic'] * WOP_ORDER_GST_RATE);
            $total = wop_r2($r['basic'] + $gst);
            $stmt->bind_param("sdddii", $r['description'], $r['basic'], $gst, $total, $id, $work_order_id);
            $stmt->execute();
        }
        $stmt->close();
    }
    if ($delete_ids) {
        $stmt = $conn->prepare("DELETE FROM work_order_advance_details WHERE advance_id = ? AND work_order_id = ?");
        foreach ($delete_ids as $id) {
            $stmt->bind_param("ii", $id, $work_order_id);
            $stmt->execute();
        }
        $stmt->close();
    }
    if ($pct_changed) {
        $stmt = $conn->prepare("UPDATE work_orders SET advance_recovery_percentage = ? WHERE work_order_id = ?");
        $stmt->bind_param("di", $pct, $work_order_id);
        $stmt->execute();
        $stmt->close();
    }
    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Advance details saved.']);
} catch (Throwable $e) {
    $conn->rollback();
    app_log_exception($e);
    echo json_encode(['status' => 'error', 'message' => 'Error saving advance details: ' . $e->getMessage()]);
}
