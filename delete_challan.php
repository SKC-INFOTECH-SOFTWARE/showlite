<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

$challan_id       = (int)($_POST['challan_id'] ?? 0);
$confirm_challan_no = trim($_POST['confirm_challan_no'] ?? '');

if (!$challan_id) {
    $response['message'] = 'Invalid challan.';
    echo json_encode($response);
    exit;
}

// Fetch challan with its type info for RBAC module derivation
$stmt = $conn->prepare("
    SELECT c.challan_no, c.work_order_id, c.challan_for_id,
           cfm.challan_related_to, cfm.challan_for
    FROM challans c
    JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
    WHERE c.challan_id = ?
");
$stmt->bind_param("i", $challan_id);
$stmt->execute();
$challan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$challan) {
    $response['message'] = 'Challan not found.';
    echo json_encode($response);
    exit;
}

// Derive RBAC module from challan type
$rbac_module = match($challan['challan_related_to']) {
    'MATERIALS'  => 'challan_materials',
    'GLASS'      => 'challan_glass',
    'SITE WORK'  => 'challan_site_work',
    'OTHERS'     => ($challan['challan_for'] === 'SCRAP' ? 'challan_scrap' : 'challan_others'),
    default      => 'challan_others',
};

rbac_require($rbac_module, 'delete');

// A challan already pulled into a bill can't be deleted -- its quantities are part of that bill's
// order summary (same rule the challan edit pages apply). Cancel or adjust the bill first.
$stmt = $conn->prepare("
    SELECT be.bill_no
    FROM bill_summary_challan bsc
    JOIN bill_summary bs ON bs.bill_summary_id = bsc.bill_summary_id
    JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
    WHERE bsc.challan_id = ?
    LIMIT 1
");
$stmt->bind_param("i", $challan_id);
$stmt->execute();
$billed_on = $stmt->get_result()->fetch_assoc();
$stmt->close();
if ($billed_on) {
    $response['message'] = 'This challan cannot be deleted because it is included in bill ' . $billed_on['bill_no'] . '. Delete or adjust that bill first.';
    echo json_encode($response);
    exit;
}

// A scrap challan merged into a scrap bill is locked the same way.
require_once "./config/scrap_bill_helpers.php";
$scrap_billed_on = scrap_bill_for_challan($conn, $challan_id);
if ($scrap_billed_on) {
    $response['message'] = 'This challan cannot be deleted because it is included in scrap bill ' . $scrap_billed_on['bill_no'] . '. Delete or adjust that bill first.';
    echo json_encode($response);
    exit;
}

// Only the LATEST challan of its own Challan For (Frame, Shutter, Glass ...) on the work order can be
// deleted - the same rule as editing on the challan detail pages (challan_newer_same_type() in
// config/challan_functions.php). A challan with no work order is always the latest.
$newer_same_type = challan_newer_same_type($conn, $challan_id, $challan['work_order_id'], $challan['challan_for_id']);
if ($newer_same_type) {
    $response['message'] = 'This challan cannot be deleted. ' . challan_newer_same_type_message($newer_same_type, 'deleted');
    echo json_encode($response);
    exit;
}

// Confirmation match
if ($confirm_challan_no === '' || $confirm_challan_no !== $challan['challan_no']) {
    $response['message'] = 'Challan No. entered does not match. Deletion cancelled.';
    echo json_encode($response);
    exit;
}

$conn->begin_transaction();
try {
    // Reverse dispatch tracking on work_order_details for each detail row
    $stmt = $conn->prepare("
        SELECT challan_detail_id, work_order_detail_id, this_challan, c.challan_for_id
        FROM challan_details cd
        JOIN challans c ON cd.challan_id = c.challan_id
        WHERE cd.challan_id = ? AND cd.work_order_detail_id IS NOT NULL
    ");
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $detail_rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Later-stage guard: deleting e.g. a Frame challan must not leave more frames erected than delivered.
    $stage_ids = array_map('intval', array_column($detail_rows, 'work_order_detail_id'));
    $stage_before = challan_stage_excess($conn, $stage_ids);

    foreach ($detail_rows as $row) {
        // Reverse: pass negative qty as new_qty, 0 as old_qty
        $neg = -(float)$row['this_challan'];
        update_dispatch_tracking($conn, (int)$row['work_order_detail_id'], (int)$row['challan_for_id'], $neg, 0);
    }

    // Throws if a later stage would now be ahead; the catch below rolls the delete back.
    challan_assert_no_new_stage_excess($conn, $stage_before, $stage_ids);

    // Remove packing notes
    $stmt = $conn->prepare("DELETE FROM challan_packing_note WHERE challan_id = ?");
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $stmt->close();

    // Remove challan detail rows
    $stmt = $conn->prepare("DELETE FROM challan_details WHERE challan_id = ?");
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $stmt->close();

    // (A challan on a bill was already refused above, so no bill summary rows reference it here.)
    $stmt = $conn->prepare("DELETE FROM bill_entry_direct_challan WHERE challan_id = ?");
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $stmt->close();

    // Delete the challan itself
    $stmt = $conn->prepare("DELETE FROM challans WHERE challan_id = ?");
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
    $response['success'] = true;
    $response['message'] = "Challan \"{$challan['challan_no']}\" permanently deleted.";
} catch (Exception $e) {
    app_log_exception($e);
    $conn->rollback();
    $response['message'] = 'Delete failed: ' . $e->getMessage();
}

echo json_encode($response);
