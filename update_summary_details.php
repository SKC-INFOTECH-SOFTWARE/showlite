<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";
include "./config/bill_draft.php";
include "./config/bill_chain_sheet.php";

header('Content-Type: application/json');

// Saves a SAVED order summary sheet of any bill: its Bill For, its challans and its narration.
// THIS BILL is never taken from the browser: it is worked out here from what is still billable on the
// chosen challans (see bill_save_sheet_change()). Previous on every bill of the work order and this bill's
// value lines / totals are brought up to date in the same transaction.
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$bill_summary_id = (int)($input['bill_summary_id'] ?? 0);
$billing_terms_id = (int)($input['billing_terms_id'] ?? 0);
$challan_ids = is_array($input['challan_ids'] ?? null) ? $input['challan_ids'] : [];
$narration = trim((string)($input['narration'] ?? ''));

$response = ['success' => false, 'message' => ''];

if (!$bill_summary_id || !$billing_terms_id || empty($challan_ids)) {
    $response['message'] = 'Select a Bill For and at least one challan.';
    echo json_encode($response);
    exit;
}

try {
    $stmt = $conn->prepare("SELECT bill_entry_id FROM bill_summary WHERE bill_summary_id = ?");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $bill_entry_id = (int)($stmt->get_result()->fetch_assoc()['bill_entry_id'] ?? 0);
    $stmt->close();
    if (!$bill_entry_id) {
        throw new Exception("Bill summary not found.");
    }

    $conn->begin_transaction();
    $res = bill_save_sheet_change($conn, $bill_entry_id, $bill_summary_id, $billing_terms_id, $challan_ids, $narration);
    $conn->commit();

    $s = $res['summary'];
    $response['success'] = true;
    $response['message'] = 'Summary updated successfully';
    $response['synced'] = $res['synced'];
    $response['totals'] = $res['totals'];
    $response['billing_term_description'] = $s['billing_term_description'];
    $response['challan_no'] = implode(', ', array_column($s['challans'], 'challan_no'));
    $response['total_qty_all'] = $s['total_qty_all'];
    $response['total_this_bill'] = $s['total_this_bill'];
    $response['total_amount_all'] = $s['total_amount_all'];
    $response['bill_for_parcentage_value'] = $s['bill_for_parcentage_value'];
} catch (Exception $e) {
    app_log_exception($e);
    $conn->rollback();
    $response['message'] = $e->getMessage();
    error_log($e->getMessage());
}

echo json_encode($response);
