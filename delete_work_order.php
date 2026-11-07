<?php
include "./config/db.php";
include "./config/session.php";

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

$work_order_id  = (int)($_POST['work_order_id'] ?? 0);
$confirm_wo_no  = trim($_POST['confirm_wo_no'] ?? '');

if (!$work_order_id) {
    $response['message'] = 'Invalid work order.';
    echo json_encode($response);
    exit;
}

rbac_require('work_order', 'delete');

$stmt = $conn->prepare("SELECT work_order_no FROM work_orders WHERE work_order_id = ?");
$stmt->bind_param("i", $work_order_id);
$stmt->execute();
$wo = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$wo) {
    $response['message'] = 'Work order not found.';
    echo json_encode($response);
    exit;
}

// Confirmation match
if ($confirm_wo_no === '' || $confirm_wo_no !== $wo['work_order_no']) {
    $response['message'] = 'Work Order No. entered does not match. Deletion cancelled.';
    echo json_encode($response);
    exit;
}

// Payment guard: block if any bill for this WO has received payment
$stmt = $conn->prepare("
    SELECT COUNT(*) AS cnt
    FROM bill_payment_details bpd
    JOIN bill_entries be ON bpd.bill_entry_id = be.bill_entry_id
    WHERE be.work_order_id = ? AND bpd.payment_received > 0
");
$stmt->bind_param("i", $work_order_id);
$stmt->execute();
$pay_check = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ((int)$pay_check['cnt'] > 0) {
    $response['message'] = 'This work order has recorded payments against its bills and cannot be deleted.';
    echo json_encode($response);
    exit;
}

$conn->begin_transaction();
try {
    // Collect all bill_entry_ids for this work order
    $stmt = $conn->prepare("SELECT bill_entry_id FROM bill_entries WHERE work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $bill_ids = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'bill_entry_id');
    $stmt->close();

    if (!empty($bill_ids)) {
        $placeholders = implode(',', array_fill(0, count($bill_ids), '?'));
        $types        = str_repeat('i', count($bill_ids));

        // bill_summary's challans, merged window rows and per-challan split cascade from it
        $stmt = $conn->prepare("DELETE FROM bill_summary WHERE bill_entry_id IN ($placeholders)");
        $stmt->bind_param($types, ...$bill_ids);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("DELETE FROM bill_entry_details WHERE bill_entry_id IN ($placeholders)");
        $stmt->bind_param($types, ...$bill_ids);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("DELETE FROM bill_entry_direct_challan WHERE bill_entry_id IN ($placeholders)");
        $stmt->bind_param($types, ...$bill_ids);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("DELETE FROM bill_payment_details WHERE bill_entry_id IN ($placeholders)");
        $stmt->bind_param($types, ...$bill_ids);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("DELETE FROM bill_entries WHERE work_order_id = ?");
        $stmt->bind_param("i", $work_order_id);
        $stmt->execute();
        $stmt->close();
    }

    // Collect all challan_ids for this work order
    $stmt = $conn->prepare("SELECT challan_id FROM challans WHERE work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $challan_ids = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_id');
    $stmt->close();

    if (!empty($challan_ids)) {
        $c_placeholders = implode(',', array_fill(0, count($challan_ids), '?'));
        $c_types        = str_repeat('i', count($challan_ids));

        $stmt = $conn->prepare("DELETE FROM challan_packing_note WHERE challan_id IN ($c_placeholders)");
        $stmt->bind_param($c_types, ...$challan_ids);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("DELETE FROM challan_details WHERE challan_id IN ($c_placeholders)");
        $stmt->bind_param($c_types, ...$challan_ids);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("DELETE FROM challans WHERE work_order_id = ?");
        $stmt->bind_param("i", $work_order_id);
        $stmt->execute();
        $stmt->close();
    }

    // Work order child tables
    $stmt = $conn->prepare("DELETE FROM work_order_advance_details WHERE work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM work_order_billing_terms WHERE work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $stmt->close();

    // work_order_details: all versions (is_active 0 and 1)
    $stmt = $conn->prepare("DELETE FROM work_order_details WHERE work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM work_orders WHERE work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
    $response['success'] = true;
    $response['message'] = "Work Order \"{$wo['work_order_no']}\" and all its challans and bills permanently deleted.";
} catch (Exception $e) {
    app_log_exception($e);
    $conn->rollback();
    $response['message'] = 'Delete failed: ' . $e->getMessage();
}

echo json_encode($response);
