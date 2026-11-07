<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

$bill_entry_id = (int)($_POST['bill_entry_id'] ?? 0);
$confirm_bill_no = trim($_POST['confirm_bill_no'] ?? '');

if (!$bill_entry_id) {
    $response['message'] = 'Invalid bill.';
    echo json_encode($response);
    exit;
}

$stmt = $conn->prepare("SELECT bill_no, bill_through FROM bill_entries WHERE bill_entry_id = ?");
$stmt->bind_param("i", $bill_entry_id);
$stmt->execute();
$bill = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$bill) {
    $response['message'] = 'Bill not found.';
    echo json_encode($response);
    exit;
}

// This endpoint serves both bill types; require delete rights for THIS bill's type
// (the central guard only knows the user may delete some kind of bill).
rbac_require($bill['bill_through'] === 'DIRECT' ? 'direct_bill' : 'wo_bill', 'delete');

// Only the latest bill of a client + site + work order can be deleted (later bills were calculated
// on top of it).
$later_bill_no = bill_latest_blocker($conn, $bill_entry_id);
if ($later_bill_no !== null) {
    $response['message'] = 'This bill cannot be deleted: bill ' . $later_bill_no . ' is later for the same client, site and work order. Only the latest bill can be deleted.';
    echo json_encode($response);
    exit;
}

if ($confirm_bill_no === '' || $confirm_bill_no !== $bill['bill_no']) {
    $response['message'] = 'Bill No. entered does not match. Deletion cancelled.';
    echo json_encode($response);
    exit;
}

// Hard delete: bill_entries has no FK cascade of its own (confirmed via
// SHOW CREATE TABLE), so every child table is deleted explicitly, in one transaction,
// before the parent row itself.
$conn->begin_transaction();
try {
    // bill_summary's children (challans, merged window rows, per-challan split) go with it via
    // ON DELETE CASCADE.
    $stmt = $conn->prepare("DELETE FROM bill_summary WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $stmt->close();

    // Release any Additional Charge / Discount rows this bill had pulled in, so they can be
    // billed again on another bill.
    $stmt = $conn->prepare("UPDATE work_order_details SET billed_bill_entry_id = NULL WHERE billed_bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM bill_entry_details WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM bill_entry_direct_challan WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM bill_payment_details WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM bill_entries WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
    $response['success'] = true;
    $response['message'] = "Bill \"{$bill['bill_no']}\" permanently deleted.";
} catch (Exception $e) {
    app_log_exception($e);
    $conn->rollback();
    $response['message'] = 'Delete failed: ' . $e->getMessage();
}

echo json_encode($response);
