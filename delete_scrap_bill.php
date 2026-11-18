<?php
include "./config/db.php";
include "./config/session.php";
include "./config/scrap_bill_helpers.php";

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

$scrap_bill_id = (int)($_POST['scrap_bill_id'] ?? 0);
$confirm_bill_no = trim($_POST['confirm_bill_no'] ?? '');

if (!$scrap_bill_id) {
    $response['message'] = 'Invalid bill.';
    echo json_encode($response);
    exit;
}

rbac_require('scrap_bill', 'delete');

$stmt = $conn->prepare("SELECT bill_no FROM scrap_bills WHERE scrap_bill_id = ?");
$stmt->bind_param("i", $scrap_bill_id);
$stmt->execute();
$bill = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$bill) {
    $response['message'] = 'Bill not found.';
    echo json_encode($response);
    exit;
}

// Only the latest bill of its number series can be deleted, so the series never has a gap.
$later = scrap_bill_latest_blocker($conn, $scrap_bill_id);
if ($later !== null) {
    $response['message'] = 'This bill cannot be deleted: bill ' . $later . ' comes after it in the same series. Only the latest bill can be deleted.';
    echo json_encode($response);
    exit;
}

if ($confirm_bill_no === '' || $confirm_bill_no !== $bill['bill_no']) {
    $response['message'] = 'Bill No. entered does not match. Deletion cancelled.';
    echo json_encode($response);
    exit;
}

$conn->begin_transaction();
try {
    // Its challans become free to bill again when the link rows go.
    $stmt = $conn->prepare("DELETE FROM scrap_bill_challans WHERE scrap_bill_id = ?");
    $stmt->bind_param("i", $scrap_bill_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM scrap_bills WHERE scrap_bill_id = ?");
    $stmt->bind_param("i", $scrap_bill_id);
    $stmt->execute();
    $deleted = $stmt->affected_rows;
    $stmt->close();
    if ($deleted < 1) throw new Exception('Bill not found.');

    $conn->commit();
    $response['success'] = true;
    $response['message'] = "Bill \"{$bill['bill_no']}\" permanently deleted.";
} catch (Exception $e) {
    app_log_exception($e);
    $conn->rollback();
    $response['message'] = 'Delete failed: ' . $e->getMessage();
}

echo json_encode($response);
