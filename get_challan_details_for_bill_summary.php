<?php
include "./config/db.php";
include "./config/session.php";

// billing_terms_ids accepts a comma-separated list so a merged column (e.g. FRAMES,
// which absorbs ALUMINIUM's quantity) can drill down into bills from both terms at
// once; billing_terms_id (singular) is still accepted for a single term.
$billing_terms_ids = [];
if (isset($_POST['billing_terms_ids'])) {
    foreach (explode(',', $_POST['billing_terms_ids']) as $id) {
        $id = intval($id);
        if ($id > 0) {
            $billing_terms_ids[] = $id;
        }
    }
} elseif (isset($_POST['billing_terms_id'])) {
    $id = intval($_POST['billing_terms_id']);
    if ($id > 0) {
        $billing_terms_ids[] = $id;
    }
}
$window_no = isset($_POST['window_no']) ? $_POST['window_no'] : '';
$work_order_id = isset($_POST['work_order_id']) ? intval($_POST['work_order_id']) : 0;

$data = [];
if (!empty($billing_terms_ids)) {
    $placeholders = implode(',', array_fill(0, count($billing_terms_ids), '?'));
    $query = "
        SELECT
            be.bill_no,
            be.bill_date,
            bsd.this_bill_qty AS quantity
        FROM bill_summary bs
        JOIN bill_summary_details bsd ON bs.bill_summary_id = bsd.bill_summary_id
        JOIN bill_entries be ON bs.bill_entry_id = be.bill_entry_id
        WHERE bs.billing_terms_id IN ($placeholders)
        AND bsd.window_no = ?
        AND be.work_order_id = ?
        ORDER BY be.bill_date
    ";
    $stmt = $conn->prepare($query);
    $types = str_repeat('i', count($billing_terms_ids)) . 'si';
    $params = array_merge($billing_terms_ids, [$window_no, $work_order_id]);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

echo json_encode($data);

$conn->close();
?>