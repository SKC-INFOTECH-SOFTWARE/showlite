<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$bill_summary_id = isset($input['bill_summary_id']) ? (int)$input['bill_summary_id'] : 0;
$narration = trim((string)($input['narration'] ?? ''));
$details = $input['details'] ?? [];

$response = ['success' => false, 'message' => ''];

if (!$bill_summary_id || empty($details)) {
    $response['message'] = 'Missing bill summary or details.';
    echo json_encode($response);
    exit;
}

try {
    $conn->begin_transaction();

    // Lock the summary and pull what must never be trusted from the client: its Bill For, work
    // order and the challans merged into it.
    $stmt = $conn->prepare("
        SELECT bs.bill_summary_id, bs.bill_entry_id, bs.billing_terms_id, bs.wo_value_percentage, be.work_order_id
        FROM bill_summary bs
        JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
        WHERE bs.bill_summary_id = ?
        FOR UPDATE
    ");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $summary_row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$summary_row) {
        throw new Exception("Bill summary not found.");
    }
    $work_order_id = (int)$summary_row['work_order_id'];
    $bill_entry_id = (int)$summary_row['bill_entry_id'];
    $later_bill_no = bill_latest_blocker($conn, $bill_entry_id);
    if ($later_bill_no !== null) {
        throw new Exception('This bill cannot be edited: bill ' . $later_bill_no . ' is later for the same client, site and work order. Only the latest bill can be edited.');
    }
    $billing_terms_id = (int)$summary_row['billing_terms_id'];

    $stmt = $conn->prepare("SELECT challan_id FROM bill_summary_challan WHERE bill_summary_id = ? ORDER BY bill_summary_challan_id");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $challan_ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_id'));
    $stmt->close();

    // Detail ids are re-verified against this summary rather than trusted from the client.
    $stmt = $conn->prepare("SELECT bill_summary_details_id, work_order_detail_id FROM bill_summary_details WHERE bill_summary_id = ?");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $wod_by_detail = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $wod_by_detail[(int)$row['bill_summary_details_id']] = (int)$row['work_order_detail_id'];
    }
    $stmt->close();

    $requested_by_wod = [];
    foreach ($details as $detail) {
        $detail_id = (int)($detail['bill_summary_details_id'] ?? 0);
        if (!isset($wod_by_detail[$detail_id])) {
            throw new Exception("Detail row does not belong to this bill summary.");
        }
        $qty = (float)($detail['this_challan'] ?? 0);
        if ($qty < 0) {
            throw new Exception("This Bill quantity cannot be negative.");
        }
        $requested_by_wod[$wod_by_detail[$detail_id]] = $qty;
    }

    // Queue behind any other bill being saved on these challans (see bill_lock_challans()).
    bill_lock_challans($conn, $challan_ids);

    // Same merge/validation as when the summary was first staged; this summary's own current
    // quantities are excluded from "already billed" so a re-save doesn't count itself.
    $prev_ctx = bill_previous_context($conn, $bill_entry_id);
    $built = bill_build_merged_summary($conn, $work_order_id, $billing_terms_id, $challan_ids, $requested_by_wod, $narration, null, $bill_summary_id, $prev_ctx);
    if (!$built['ok']) {
        throw new Exception($built['message']);
    }
    $s = $built['summary'];

    // Replace the window rows (the per-challan split goes with them via ON DELETE CASCADE).
    bill_replace_summary_rows($conn, $bill_summary_id, $narration, $s);

    // A Frame & Shutter challan is billed on a Frames sheet and a Shutters sheet with equal sets:
    // the other sheet follows this edit, so neither one gets stuck behind the other.
    $synced = bill_sync_partner_sheets($conn, $work_order_id, $bill_entry_id, $s, $prev_ctx);

    // Frame & Shutter challans must still bill the same sets on the Frames and Shutters sheets.
    bill_validate_combined_challans($conn, $work_order_id, [], $bill_entry_id);

    $conn->commit();
    $response['success'] = true;
    $response['message'] = 'Summary updated successfully';
    $response['synced'] = $synced;
    $response['total_qty_all'] = $s['total_qty_all'];
    $response['total_this_bill'] = $s['total_this_bill'];
    $response['total_amount_all'] = $s['total_amount_all'];
    $response['bill_for_parcentage_value'] = $s['bill_for_parcentage_value'];
} catch (Exception $e) {
    app_log_exception($e);
    $conn->rollback();
    $response['message'] = 'Error: ' . $e->getMessage();
    error_log($e->getMessage());
}

echo json_encode($response);
