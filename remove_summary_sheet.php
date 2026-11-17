<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";
include "./config/bill_draft.php";
include "./config/bill_chain_sheet.php";

header('Content-Type: application/json');

// Removes ONE SAVED order summary sheet from a saved bill. The sheet's lines and challan links go with it
// (ON DELETE CASCADE), Previous is recalculated on every bill of the work order, and this bill's value lines
// and totals are brought up to date -- all in one transaction. A bill always keeps at least one sheet.
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$bill_summary_id = (int)($input['bill_summary_id'] ?? 0);

$response = ['success' => false, 'message' => ''];

if (!$bill_summary_id) {
    $response['message'] = 'Bill summary not found.';
    echo json_encode($response);
    exit;
}

try {
    $stmt = $conn->prepare("
        SELECT bs.bill_entry_id, bs.billing_terms_id, be.work_order_id
        FROM bill_summary bs JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
        WHERE bs.bill_summary_id = ? AND be.bill_through = 'WORK ORDER'
    ");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        throw new Exception("Bill summary not found.");
    }
    $bill_entry_id = (int)$row['bill_entry_id'];
    $wo = (int)$row['work_order_id'];

    $conn->begin_transaction();
    bill_lock_work_order($conn, $wo);

    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM bill_summary WHERE bill_entry_id = ? FOR UPDATE");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $count = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    if ($count <= 1) {
        throw new Exception("A bill must keep at least one summary sheet. To remove the last sheet, delete the bill instead.");
    }

    $old_ids = bill_sheet_challan_ids($conn, $bill_summary_id);

    $stmt = $conn->prepare("DELETE FROM bill_summary WHERE bill_summary_id = ?");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $stmt->close();

    // A Frame & Shutter challan must stay on both sheets of the bill: refuses (and rolls back) otherwise.
    bill_validate_combined_challans($conn, $wo, [], $bill_entry_id);

    bill_recalc_previous_for_work_order($conn, $wo);
    $totals = bill_resync_totals($conn, $bill_entry_id);

    bill_log_edit($conn, $bill_entry_id, 'sheet_removed', json_encode([
        'bill_summary_id' => $bill_summary_id,
        'bill_for' => (int)$row['billing_terms_id'],
        'challans' => $old_ids,
    ]));
    $conn->commit();

    $response['success'] = true;
    $response['message'] = 'Summary sheet removed from the bill.';
    $response['totals'] = $totals;
} catch (Exception $e) {
    app_log_exception($e);
    $conn->rollback();
    $response['message'] = $e->getMessage();
    error_log($e->getMessage());
}

echo json_encode($response);
