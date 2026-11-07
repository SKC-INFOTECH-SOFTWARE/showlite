<?php
include "./config/db.php";
include "./config/session.php";
require_once "./config/wo_payment_functions.php";

// Saves the BILL DETAILS grid of work_order_payment_details.php. Only F (basic advance
// adjusted) and L (payment received) are taken from the browser; every other column is
// recomputed here with the same formulas the page uses (config/wo_payment_functions.php).

header('Content-Type: application/json');

function wop_bill_fail($message)
{
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['work_order_id'], $_POST['bill']) || !is_array($_POST['bill'])) {
    wop_bill_fail('Invalid request.');
}
$work_order_id = filter_var($_POST['work_order_id'], FILTER_VALIDATE_INT);
$sheet = $work_order_id ? wop_load($conn, $work_order_id) : null;
if (!$sheet) {
    wop_bill_fail('Please select a valid work order.');
}

// Walk the bills in running order with the submitted F / L, so "advance still unrecovered"
// is carried down exactly as on the page.
$remaining = $sheet['advance_basic'];
$rows = [];
foreach ($sheet['bills'] as $bill) {
    $id = $bill['bill_entry_id'];
    $F = $bill['F'];
    $L = $bill['L'];
    if (isset($_POST['bill'][$id])) {
        $in = $_POST['bill'][$id];
        $input = [];
        foreach (['basic_advance_adjusted' => 'F', 'payment_received' => 'L'] as $field => $col) {
            $raw = str_replace(',', '', trim((string)($in[$field] ?? '')));
            $raw = $raw === '' ? '0' : $raw;
            if (!is_numeric($raw) || (float)$raw < 0) {
                wop_bill_fail("Bill {$bill['bill_no']}: enter a valid amount (0 or more) in column $col.");
            }
            $input[$col] = wop_r2($raw);
        }
        ['F' => $F, 'L' => $L] = $input;
        if ($F > $bill['C'] + 0.005) {
            wop_bill_fail("Bill {$bill['bill_no']}: advance adjusted (F) can't be more than the bill's basic value (C).");
        }
        if ($F > max(0, $remaining) + 0.005) {
            wop_bill_fail("Bill {$bill['bill_no']}: advance adjusted (F) is more than the advance still unrecovered (" . number_format(max(0, $remaining), 2) . ").");
        }
        $rows[$id] = wop_calc_row($bill['C'], $bill['D'], $F, $L);
    }
    $remaining = wop_r2($remaining - $F);
}
if (!$rows) {
    wop_bill_fail('There are no bills of this work order to save.');
}

try {
    $conn->begin_transaction();
    $stmt = $conn->prepare("INSERT INTO bill_payment_details
            (bill_entry_id, work_order_id, basic_advance_adjusted, gst_on_advance_adjusted, total_advance_adjusted,
             itds_2_percent, retention_5_percent, total_deductions, payment_received, payment_due)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            basic_advance_adjusted = VALUES(basic_advance_adjusted), gst_on_advance_adjusted = VALUES(gst_on_advance_adjusted),
            total_advance_adjusted = VALUES(total_advance_adjusted), itds_2_percent = VALUES(itds_2_percent),
            retention_5_percent = VALUES(retention_5_percent), total_deductions = VALUES(total_deductions),
            payment_received = VALUES(payment_received), payment_due = VALUES(payment_due), updated_at = NOW()");
    foreach ($rows as $bill_entry_id => $r) {
        $stmt->bind_param("iidddddddd", $bill_entry_id, $work_order_id,
            $r['F'], $r['G'], $r['H'], $r['I'], $r['J'], $r['K'], $r['L'], $r['M']);
        $stmt->execute();
    }
    $stmt->close();
    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Bill payment details saved.']);
} catch (Throwable $e) {
    $conn->rollback();
    app_log_exception($e);
    echo json_encode(['status' => 'error', 'message' => 'Error saving bill payment details: ' . $e->getMessage()]);
}
