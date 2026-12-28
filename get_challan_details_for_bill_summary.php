<?php
include "./config/db.php";
include "./config/session.php";
require_once "./config/wo_window_identity.php";
require_once "./config/summary_billing_report.php";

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
// The window is identified by any row id of it (window_detail_id): its bills are those of EVERY version of the
// window, whatever number each version carried (config/wo_window_identity.php). window_no (text) is the old
// way and only used when no window_detail_id is sent.
$window_detail_id = isset($_POST['window_detail_id']) ? intval($_POST['window_detail_id']) : 0;
$window_no = isset($_POST['window_no']) ? $_POST['window_no'] : '';
$work_order_id = isset($_POST['work_order_id']) ? intval($_POST['work_order_id']) : 0;
// The report's Date/Period: only bills in that range count in the report, so only those are listed here.
$from_date = (isset($_POST['from_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['from_date'])) ? $_POST['from_date'] : '';
$to_date = (isset($_POST['to_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['to_date'])) ? $_POST['to_date'] : '';
require_once "./config/date_range.php"; [$from_date, $to_date] = report_date_range($from_date, $to_date);  // reversed range swapped

$data = [];
if (!empty($billing_terms_ids)) {
    $placeholders = implode(',', array_fill(0, count($billing_terms_ids), '?'));
    if ($window_detail_id > 0) {
        $lineage = wo_window_lineage_ids($conn, $window_detail_id);
        $window_sql = 'bsd.work_order_detail_id IN (' . implode(',', array_fill(0, count($lineage), '?')) . ')';
        $window_types = str_repeat('i', count($lineage));
        $window_params = $lineage;
    } else {
        $window_sql = 'bsd.window_no = ?';
        $window_types = 's';
        $window_params = [$window_no];
    }
    // bill_value = quantity x rate x the work order's % for that Bill For: the same figure the Value reports
    // add up in their cells, so the popup's values sum to the cell that was clicked.
    $query = "
        SELECT
            be.bill_entry_id,
            be.bill_no,
            be.bill_date,
            be.bill_through,
            bsd.this_bill_qty AS quantity,
            bsd.rate,
            COALESCE(wobt.wo_value_percentage, 0) AS wo_value_percentage,
            ROUND(bsd.this_bill_qty * bsd.rate * COALESCE(wobt.wo_value_percentage, 0) / 100, 2) AS bill_value,
            bsd.bill_summary_details_id,
            bs.bill_summary_id
        FROM bill_summary bs
        JOIN bill_summary_details bsd ON bs.bill_summary_id = bsd.bill_summary_id
        JOIN bill_entries be ON bs.bill_entry_id = be.bill_entry_id
        LEFT JOIN work_order_billing_terms wobt ON wobt.work_order_id = be.work_order_id AND wobt.billing_terms_id = bs.billing_terms_id
        WHERE bs.billing_terms_id IN ($placeholders)
        AND {$window_sql}
        AND be.work_order_id = ?";
    $types = str_repeat('i', count($billing_terms_ids)) . $window_types . 'i';
    $params = array_merge($billing_terms_ids, $window_params, [$work_order_id]);
    if ($from_date !== '') { $query .= " AND be.bill_date >= ?"; $types .= 's'; $params[] = $from_date; }
    if ($to_date !== '')   { $query .= " AND be.bill_date <= ?"; $types .= 's'; $params[] = $to_date; }
    $query .= " ORDER BY be.bill_date, be.bill_entry_id";
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    // bill_value_rounded: the same line in whole rupees, as the bill shows it and as the Value reports add it up
    // (config/summary_billing_report.php), so the popup's values sum to the cell that was clicked.
    $rounded = sbr_rounded_line_values($conn, $work_order_id, array_column($data, 'bill_summary_id'));
    foreach ($data as &$d) {
        $d['bill_value_rounded'] = $rounded[(int)$d['bill_summary_details_id']] ?? (int)round((float)$d['bill_value']);
    }
    unset($d);
}

echo json_encode($data);

$conn->close();
?>