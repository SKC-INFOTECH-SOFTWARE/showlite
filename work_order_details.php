<?php
include "./config/db.php";
include "./config/session.php";
include "./config/format_helpers.php";

// Used below for the directly-coded top nav (page title lookup), since we no longer
// include ./includes/navbar.php on this page.
$current_page = basename(__FILE__);

$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

$work_order_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$edit_mode = isset($_GET['edit']) && $_GET['edit'] === 'true';
$back_param = isset($_GET['back']) ? $_GET['back'] : '';
// "Back to Report" is only shown when the page was reached via ?report=true
// (e.g. linked from work_order_report.php), regardless of view/edit mode.
$show_back = isset($_GET['report']) && $_GET['report'] === 'true';

// Lightweight AJAX check: does this work order number already exist on ANOTHER record? (non-blocking warning only)
if (isset($_POST['action']) && $_POST['action'] === 'check_wo_no') {
    header('Content-Type: application/json');
    $wo_no = trim($_POST['work_order_no'] ?? '');
    $exists = false;
    if ($wo_no !== '') {
        $stmt = $conn->prepare("SELECT work_order_id FROM work_orders WHERE work_order_no = ? AND work_order_id != ?");
        $stmt->bind_param("si", $wo_no, $work_order_id);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
    }
    echo json_encode(['exists' => $exists]);
    exit();
}

if ($work_order_id === 0) {
    header("Location: work_order_report.php");
    exit;
}

$wo_stmt = $conn->prepare("SELECT wo.*, cm.name AS client_name, sm.site_name, bh.bill_header, bh.description AS bill_description
    FROM work_orders wo
    JOIN client_master cm ON wo.client_id = cm.client_id
    JOIN site_master sm ON wo.site_id = sm.site_id
    LEFT JOIN bill_header_master bh ON wo.bill_header_id = bh.bill_header_id
    WHERE wo.work_order_id = ?");
$wo_stmt->bind_param("i", $work_order_id);
$wo_stmt->execute();
$work_order = $wo_stmt->get_result()->fetch_assoc();
$wo_stmt->close();
if ($work_order) {
    $work_order = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $work_order);
}

// Only the currently active version of each item is shown/edited. Superseded
// versions (is_active = 0) stay in the table untouched so past challans keep
// pointing at a valid, unmutated snapshot.
$details_stmt = $conn->prepare("SELECT * FROM work_order_details WHERE work_order_id = ? AND is_active = 1 ORDER BY display_order, work_order_detail_id");
$details_stmt->bind_param("i", $work_order_id);
$details_stmt->execute();
$details_result = $details_stmt->get_result();
$details_rows = [];
while ($r = $details_result->fetch_assoc()) {
    $details_rows[] = array_map(fn($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES | ENT_HTML5) : $v, $r);
}
$cnt_stmt = $conn->prepare("SELECT COUNT(*) FROM work_order_details WHERE work_order_id = ? AND is_active = 1 AND row_type = 'ITEM'");
$cnt_stmt->bind_param("i", $work_order_id);
$cnt_stmt->execute();
$cnt_stmt->bind_result($details_row_count);
$cnt_stmt->fetch();
$cnt_stmt->close();

$billing_stmt = $conn->prepare("
    SELECT wobt.*, btm.billing_term
    FROM work_order_billing_terms wobt
    JOIN billing_terms_master btm ON wobt.billing_terms_id = btm.billing_terms_id
    WHERE wobt.work_order_id = ?
    ORDER BY wobt.display_order, wobt.wobt_id");
$billing_stmt->bind_param("i", $work_order_id);
$billing_stmt->execute();
$billing_result = $billing_stmt->get_result();

// Billing terms already used on a bill for this work order can't have their % changed
// or be removed (see the same guard enforced server-side on submit below) - used here
// only to lock those rows in the UI so the user finds out before filling out the whole
// form, not after a rejected submit.
$billed_billing_terms_ids = [];
$billed_terms_stmt = $conn->prepare("
    SELECT DISTINCT bs.billing_terms_id
    FROM bill_summary bs
    JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
    WHERE be.work_order_id = ?
");
$billed_terms_stmt->bind_param("i", $work_order_id);
$billed_terms_stmt->execute();
$billed_terms_result = $billed_terms_stmt->get_result();
while ($row = $billed_terms_result->fetch_assoc()) {
    $billed_billing_terms_ids[] = (int)$row['billing_terms_id'];
}
$billed_terms_stmt->close();


if (isset($_POST['submit']) && $edit_mode) {
    try {
        $conn->begin_transaction();

        // Validate billing percentage
        $total_percentage = array_sum(array_map('floatval', $_POST['billing_percentage']));
        if (abs($total_percentage - 100) > 0.01) {
            throw new Exception("Total billing percentage must be exactly 100%.");
        }

        // =====================================================================
        // Billing terms drive which challan stages (challan_for_id) are actually
        // in scope for this work order. A track with no matching billing term has
        // no contracted obligation, so it must not be seeded with pending qty and
        // must not be selectable on the challan entry pages (see get_track_column()
        // / get_active_challan_stages() in config/challan_functions.php).
        // =====================================================================
        $posted_billing_term_ids = array_map('intval', $_POST['billing_terms'] ?? []);
        $posted_billing_term_ids = array_values(array_unique(array_filter($posted_billing_term_ids)));

        if (empty($posted_billing_term_ids)) {
            throw new Exception("Add at least one billing term before saving work order line items.");
        }

        $placeholders = implode(',', array_fill(0, count($posted_billing_term_ids), '?'));
        $types = str_repeat('i', count($posted_billing_term_ids));
        $stmt_stages = $conn->prepare("SELECT DISTINCT challan_for_id FROM billing_terms_master WHERE billing_terms_id IN ($placeholders) AND challan_for_id IS NOT NULL");
        $stmt_stages->bind_param($types, ...$posted_billing_term_ids);
        $stmt_stages->execute();
        $active_stages = array_map('intval', array_column($stmt_stages->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_for_id'));
        $stmt_stages->close();

        // Mutual exclusivity: "Delivery of Aluminium Materials" (challan_for_id 3, FRAME+SHUTTER
        // combined) and the split "Outer-Frame" (1) / "Shutter" (2) terms are alternate billing
        // structures for the same physical materials -- picking both would double-book the value.
        $has_combined_fs = in_array(3, $active_stages, true);
        $has_split_fs = in_array(1, $active_stages, true) || in_array(2, $active_stages, true);
        if ($has_combined_fs && $has_split_fs) {
            throw new Exception("Cannot select both \"Delivery of Aluminium Materials\" (combined) and \"Delivery of Outer-Frame/Shutter Materials\" (split) -- choose either the combined term or the two split terms, not both.");
        }

        // Validate window numbers for duplicates (blank window numbers, e.g. additional
        // charge rows, are exempt since several of those can legitimately have none)
        $window_nos = array_filter(array_map('trim', $_POST['window_no']), function ($v) {
            return $v !== '';
        });
        if (count(array_unique($window_nos)) !== count($window_nos)) {
            throw new Exception("Duplicate window numbers detected.");
        }

        // Collect input data.
        // NOTE: htmlspecialchars() intentionally NOT used here. Parameterized queries
        // (bind_param) already protect against SQL injection; escaping belongs at
        // OUTPUT/render time only, not at input/storage time -- encoding here would
        // corrupt stored data (e.g. O'Brien -> O&#039;Brien).
        $work_order_no = trim($_POST['work_order_no']);
        $revised_work_order_no1 = trim($_POST['revised_work_order_no_1']);
        $revised_work_order_no2 = trim($_POST['revised_work_order_no_2']);
        $work_order_date = $_POST['work_order_date'];
        $revised_work_order_date = !empty($_POST['revised_work_order_date']) ? $_POST['revised_work_order_date'] : null;
        $revised_work_order_date2 = !empty($_POST['revised_work_order_date2']) ? $_POST['revised_work_order_date2'] : null;
        $client_id = (int)$_POST['client_id'];
        $site_id = (int)$_POST['site_id'];
        // Totals are recomputed server-side from saved detail rows after the row
        // loop (see below), so these POST values are only used as a fallback for
        // the UPDATE that runs before we know the final totals. They are overwritten
        // after the row loop by a fresh DB aggregate.
        $total_area_sft = (float)$_POST['total_area_sft'];
        $total_qty = (int)$_POST['total_qty'];
        $grand_total_amount = (float)$_POST['grand_total_amount'];
        $total_frame = (float)$_POST['total_frame'];
        $total_shutter = (float)$_POST['total_shutter'];
        $total_frame_shutter = (float)$_POST['total_frame_shutter'];
        $grand_total_frame_shutter_qty = (float)$_POST['grand_total_frame_shutter_qty'];
        $bill_header_id = !empty($_POST['bill_header']) ? (int)$_POST['bill_header'] : null;
        $work_order_notes = trim($_POST['wonotes']);
        $w_o_copy_file = $work_order['w_o_copy_file'];

        // Handle file upload
        if (!empty($_FILES['bill_file']['name'])) {
            $target_dir = "Uploads/bill_files/";
            if (!is_dir($target_dir)) {
                if (!mkdir($target_dir, 0755, true)) {
                    throw new Exception("Failed to create upload directory.");
                }
            }
            $allowed_types = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
            $max_file_size = 5 * 1024 * 1024;
            $file_extension = strtolower(pathinfo($_FILES['bill_file']['name'], PATHINFO_EXTENSION));
            $file_basename = preg_replace("/[^a-zA-Z0-9_-]/", "", pathinfo($_FILES['bill_file']['name'], PATHINFO_FILENAME));
            $file_name = time() . '_' . $file_basename . '.' . $file_extension;
            $target_file = $target_dir . $file_name;

            if (!in_array($file_extension, $allowed_types, true)) {
                throw new Exception("Invalid file type. Allowed types: " . implode(', ', $allowed_types));
            }
            if ($_FILES['bill_file']['size'] > $max_file_size) {
                throw new Exception("File size exceeds 5MB limit.");
            }
            if ($_FILES['bill_file']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("File upload error.");
            }
            if (!move_uploaded_file($_FILES['bill_file']['tmp_name'], $target_file)) {
                throw new Exception("Failed to upload file.");
            }
            $w_o_copy_file = $file_name;
        }

        // Update work_orders table
        $stmt = $conn->prepare("
            UPDATE work_orders SET
                work_order_no = ?, revised_work_order_no1 = ?, revised_work_order_no2 = ?,
                work_order_date = ?, revised_work_order_date = ?, revised_work_order_date2 = ?,
                client_id = ?, site_id = ?,
                total_area_sft = ?, total_qty = ?, grand_total_amount = ?, total_frame = ?,
                total_shutter = ?, total_frame_shutter = ?, grand_total_frame_shutter_qty = ?,
                w_o_copy_file = ?, bill_header_id = ?, work_order_notes = ?, updated_at = NOW()
            WHERE work_order_id = ?");
        $stmt->bind_param(
            "ssssssiidddddddsisi",
            $work_order_no,
            $revised_work_order_no1,
            $revised_work_order_no2,
            $work_order_date,
            $revised_work_order_date,
            $revised_work_order_date2,
            $client_id,
            $site_id,
            $total_area_sft,
            $total_qty,
            $grand_total_amount,
            $total_frame,
            $total_shutter,
            $total_frame_shutter,
            $grand_total_frame_shutter_qty,
            $w_o_copy_file,
            $bill_header_id,
            $work_order_notes,
            $work_order_id
        );
        $stmt->execute();
        $stmt->close();

        // =====================================================================
        // Non-destructive Work Order Details update.
        //
        // Past challans store a snapshot reference via challan_details.work_order_detail_id.
        // Blindly DELETE-ing and re-INSERT-ing every row (the old behavior) would silently
        // orphan/corrupt that link on every single edit. Instead:
        //   - Unchanged rows are left alone entirely (no write).
        //   - Changed rows with nothing dispatched against them yet are updated in place
        //     (nothing to protect -- no challan has ever pointed at this row).
        //   - Changed rows WITH dispatched quantity are forked: the old row is marked
        //     is_active = 0 (kept forever, still exactly what any past challan saw) and a
        //     new version row is inserted and marked is_active = 1.
        //   - Reducing quantity (or removing the row outright) below the already-dispatched
        //     total is blocked with an error.
        //   - Additional-charge rows are never challan-linked, so they keep the old simple
        //     update/insert/delete behavior -- no versioning needed for them.
        // =====================================================================

        $row_types_posted = $_POST['row_type'] ?? [];
        $posted_detail_ids = $_POST['work_order_detail_id'] ?? [];

        // Snapshot of this work order's currently-active rows, so we can tell which ones
        // were removed from the form entirely (present in DB, absent from this submission).
        $active_ids_stmt = $conn->prepare("SELECT work_order_detail_id FROM work_order_details WHERE work_order_id = ? AND is_active = 1");
        $active_ids_stmt->bind_param("i", $work_order_id);
        $active_ids_stmt->execute();
        $active_ids_result = $active_ids_stmt->get_result();
        $existing_active_ids = [];
        while ($r = $active_ids_result->fetch_assoc()) {
            $existing_active_ids[(int)$r['work_order_detail_id']] = true;
        }
        $active_ids_stmt->close();
        $seen_ids = [];

        $stmt_get_row = $conn->prepare("SELECT * FROM work_order_details WHERE work_order_detail_id = ? AND work_order_id = ?");

        $stmt_insert = $conn->prepare("
            INSERT INTO work_order_details (
                work_order_id, window_no, width, height, location, description, short_description,
                area_sft, quantity, unit_rate, total_amount, frame, shutter, frame_shutter,
                total_frame_shutter_qty, row_type, display_order, version, is_active, parent_detail_id
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $type_insert =
            'i' /*work_order_id*/ . 's' /*window_no*/ . 'i' /*width*/ . 'i' /*height*/ .
            's' /*location*/ . 's' /*description*/ . 's' /*short_description*/ . 'd' /*area_sft*/ .
            'i' /*quantity*/ . 'd' /*unit_rate*/ . 'd' /*total_amount*/ . 'd' /*frame*/ .
            'd' /*shutter*/ . 'd' /*frame_shutter*/ . 'd' /*total_frame_shutter_qty*/ .
            's' /*row_type*/ . 'i' /*display_order*/ . 'i' /*version*/ . 'i' /*is_active*/ . 'i' /*parent_detail_id*/;

        $stmt_update_inplace = $conn->prepare("
            UPDATE work_order_details SET
                window_no = ?, width = ?, height = ?, location = ?, description = ?, short_description = ?,
                area_sft = ?, quantity = ?, unit_rate = ?, total_amount = ?, frame = ?, shutter = ?,
                frame_shutter = ?, total_frame_shutter_qty = ?, row_type = ?, display_order = ?
            WHERE work_order_detail_id = ?");
        $type_update =
            's' /*window_no*/ . 'i' /*width*/ . 'i' /*height*/ . 's' /*location*/ . 's' /*description*/ .
            's' /*short_description*/ . 'd' /*area_sft*/ . 'i' /*quantity*/ . 'd' /*unit_rate*/ .
            'd' /*total_amount*/ . 'd' /*frame*/ . 'd' /*shutter*/ . 'd' /*frame_shutter*/ .
            'd' /*total_frame_shutter_qty*/ . 's' /*row_type*/ . 'i' /*display_order*/ . 'i' /*WHERE id*/;

        $stmt_deactivate = $conn->prepare("UPDATE work_order_details SET is_active = 0 WHERE work_order_detail_id = ?");
        $stmt_set_parent = $conn->prepare("UPDATE work_order_details SET parent_detail_id = ? WHERE work_order_detail_id = ?");
        $stmt_delete_row = $conn->prepare("DELETE FROM work_order_details WHERE work_order_detail_id = ?");

        // Sums dispatched quantity across an item's FULL version lineage (every row that
        // shares the same lineage root via parent_detail_id), not just the current row --
        // a challan may have been raised against an older version of this same item.
        $stmt_dispatched_sum = $conn->prepare("
            SELECT COALESCE(SUM(cd.this_challan), 0) AS total_dispatched
            FROM challan_details cd
            JOIN work_order_details wod ON cd.work_order_detail_id = wod.work_order_detail_id
            WHERE wod.parent_detail_id = ?");

        $dispatched_total = function ($lineage_root_id) use ($stmt_dispatched_sum) {
            $stmt_dispatched_sum->bind_param("i", $lineage_root_id);
            $stmt_dispatched_sum->execute();
            $row = $stmt_dispatched_sum->get_result()->fetch_assoc();
            return (float)$row['total_dispatched'];
        };


        $dispatched_total_by_track = function($lineage_root_id, $track_ids) use ($conn) {
            $placeholders = implode(',', array_fill(0, count($track_ids), '?'));
            $types = str_repeat('i', count($track_ids) + 1);
            $params = array_merge([$lineage_root_id], $track_ids);
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(cd.this_challan), 0) AS total
                FROM challan_details cd
                JOIN work_order_details wod ON cd.work_order_detail_id = wod.work_order_detail_id
                JOIN challans c ON cd.challan_id = c.challan_id
                WHERE wod.parent_detail_id = ?
                AND c.challan_for_id IN ($placeholders)
            ");
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return (float)$row['total'];
        };

        $non_item_row_types = ['ADDITIONAL_CHARGE', 'DISCOUNT'];

        foreach ($_POST['window_no'] as $index => $window_no) {
            $row_type = isset($row_types_posted[$index]) && in_array($row_types_posted[$index], $non_item_row_types, true)
                ? $row_types_posted[$index]
                : 'ITEM';

            $window_no = trim($window_no);
            $width = (int)$_POST['width'][$index];
            $height = (int)$_POST['height'][$index];
            $location = trim($_POST['location'][$index]);
            $description = trim($_POST['description'][$index]);
            $short_description = trim($_POST['short_description'][$index]);
            $area_sft = (float)$_POST['area_sft'][$index];
            $quantity = (int)$_POST['quantity'][$index];
            $unit_rate = (float)$_POST['unit_rate'][$index];
            $total_amount = round($quantity * $unit_rate, 2);
            $frame = (float)$_POST['frame'][$index];
            $shutter = (float)$_POST['shutter'][$index];
            $frame_shutter = (float)$_POST['frame_shutter'][$index];
            $total_frame_shutter_qty = (float)$_POST['total_frame_shutter_qty'][$index];
            $display_order = ($index + 1) * 10;

            // Additional-charge/discount rows only ever collect description + amount from the
            // user; enforce the rest server-side regardless of what the (hidden) client fields
            // say. Discount amounts are stored negative so every total/report that sums
            // total_amount keeps working unchanged.
            if (in_array($row_type, $non_item_row_types, true)) {
                if ($description === '') {
                    $label = $row_type === 'DISCOUNT' ? 'Discount' : 'Additional charge';
                    throw new Exception("{$label} row #" . ($index + 1) . " is missing a description.");
                }
                $window_no = '';
                $width = 0;
                $height = 0;
                $location = '';
                $short_description = '';
                $area_sft = 0;
                $quantity = 1;
                $frame = 0;
                $shutter = 0;
                $frame_shutter = 0;
                $total_frame_shutter_qty = 0;
                $amount = abs($unit_rate);
                $unit_rate = $row_type === 'DISCOUNT' ? -$amount : $amount;
                $total_amount = $unit_rate; // amount x qty(1)
            }

            $posted_id = isset($posted_detail_ids[$index]) ? (int)$posted_detail_ids[$index] : 0;

            if ($posted_id > 0 && isset($existing_active_ids[$posted_id])) {
                // Existing row -- figure out if anything actually changed before writing.
                $seen_ids[$posted_id] = true;

                $stmt_get_row->bind_param("ii", $posted_id, $work_order_id);
                $stmt_get_row->execute();
                $current = $stmt_get_row->get_result()->fetch_assoc();
                if (!$current) {
                    continue; // shouldn't happen, but don't act on a row we can't verify
                }

                $changed = (
                    $current['window_no'] !== $window_no ||
                    (int)$current['width'] !== $width ||
                    (int)$current['height'] !== $height ||
                    $current['location'] !== $location ||
                    $current['description'] !== $description ||
                    $current['short_description'] !== $short_description ||
                    (int)$current['quantity'] !== $quantity ||
                    round((float)$current['unit_rate'], 2) !== round($unit_rate, 2) ||
                    round((float)$current['frame'], 3) !== round($frame, 3) ||
                    round((float)$current['shutter'], 3) !== round($shutter, 3) ||
                    round((float)$current['frame_shutter'], 3) !== round($frame_shutter, 3) ||
                    (int)$current['display_order'] !== $display_order
                );

                if (!$changed) {
                    // The item itself didn't change, but the billing terms might have --
                    // resync this row's pending columns to the new $active_stages so a
                    // stage that's no longer billed drops to 0 pending (and one newly
                    // billed picks up its full remaining pending), without touching
                    // dispatched history or forking a new version. Only safe to do while
                    // no challan has ever dispatched against this specific track: once
                    // something's shipped, pending is derived from quantity - dispatched,
                    // not from scratch, and that's already handled correctly elsewhere.
                    if (!in_array($row_type, $non_item_row_types, true)) {
                        $lineage_root = (int)$current['parent_detail_id'];

                        $frame_d      = $dispatched_total_by_track($lineage_root, [1, 3]);
                        $shutter_d    = $dispatched_total_by_track($lineage_root, [2, 3]);
                        $glass_d      = $dispatched_total_by_track($lineage_root, [4, 6]);
                        $erection_d   = $dispatched_total_by_track($lineage_root, [31]);
                        $glasfix_d    = $dispatched_total_by_track($lineage_root, [32]);
                        $completion_d = $dispatched_total_by_track($lineage_root, [33]);

                        $frame_active      = in_array(1, $active_stages, true) || in_array(3, $active_stages, true);
                        $shutter_active    = in_array(2, $active_stages, true) || in_array(3, $active_stages, true);
                        $glass_active      = in_array(4, $active_stages, true) || in_array(6, $active_stages, true);
                        $erection_active   = in_array(31, $active_stages, true);
                        $glasfix_active    = in_array(32, $active_stages, true);
                        $completion_active = in_array(33, $active_stages, true);

                        $fp  = $frame_d == 0      ? ($frame_active      ? $quantity : 0) : (float)$current['frame_pending'];
                        $shp = $shutter_d == 0    ? ($shutter_active    ? $quantity : 0) : (float)$current['shutter_pending'];
                        $glp = $glass_d == 0      ? ($glass_active      ? $quantity : 0) : (float)$current['glass_pending'];
                        $erp = $erection_d == 0   ? ($erection_active   ? $quantity : 0) : (float)$current['erection_pending'];
                        $gfp = $glasfix_d == 0    ? ($glasfix_active    ? $quantity : 0) : (float)$current['glassfixing_pending'];
                        $cop = $completion_d == 0 ? ($completion_active ? $quantity : 0) : (float)$current['completion_pending'];

                        $stmt_resync_pending = $conn->prepare("
                            UPDATE work_order_details SET
                                frame_pending = ?, shutter_pending = ?, glass_pending = ?,
                                erection_pending = ?, glassfixing_pending = ?, completion_pending = ?
                            WHERE work_order_detail_id = ?
                        ");
                        $stmt_resync_pending->bind_param("ddddddi", $fp, $shp, $glp, $erp, $gfp, $cop, $posted_id);
                        $stmt_resync_pending->execute();
                        $stmt_resync_pending->close();
                    }
                    continue;
                }

                if (in_array($row_type, $non_item_row_types, true)) {
                    // Charges/discounts are never challan-linked: no floor check, no versioning.
                    // But once pulled into a bill (billed_bill_entry_id set -- see
                    // config/bill_draft.php's 'charges' array / wo_bill_entry.php /
                    // wo_bill_details.php), the amount/description are now baked into that bill's
                    // bill_entry_details row and totals, so editing here would silently desync
                    // them. Reject instead.
                    if (!empty($current['billed_bill_entry_id'])) {
                        $label = $current['description'] !== '' ? $current['description'] : ('row #' . ($index + 1));
                        $bill_no_stmt = $conn->prepare("SELECT bill_no FROM bill_entries WHERE bill_entry_id = ?");
                        $bill_no_stmt->bind_param("i", $current['billed_bill_entry_id']);
                        $bill_no_stmt->execute();
                        $bill_no_row = $bill_no_stmt->get_result()->fetch_assoc();
                        $bill_no_stmt->close();
                        $bill_no_label = $bill_no_row['bill_no'] ?? ('bill #' . $current['billed_bill_entry_id']);
                        throw new Exception("\"{$label}\" has already been billed on {$bill_no_label} and can no longer be edited.");
                    }
                    $stmt_update_inplace->bind_param(
                        $type_update,
                        $window_no, $width, $height, $location, $description, $short_description,
                        $area_sft, $quantity, $unit_rate, $total_amount, $frame, $shutter,
                        $frame_shutter, $total_frame_shutter_qty, $row_type, $display_order,
                        $posted_id
                    );
                    $stmt_update_inplace->execute();
                    continue;
                }

                $lineage_root = (int)$current['parent_detail_id'];

                $frame_d      = $dispatched_total_by_track($lineage_root, [1, 3]);
                $shutter_d    = $dispatched_total_by_track($lineage_root, [2, 3]);
                $glass_d      = $dispatched_total_by_track($lineage_root, [4, 6]);
                $erection_d   = $dispatched_total_by_track($lineage_root, [31]);
                $glasfix_d    = $dispatched_total_by_track($lineage_root, [32]);
                $completion_d = $dispatched_total_by_track($lineage_root, [33]);

                $max_dispatched = max($frame_d, $shutter_d, $glass_d, $erection_d, $glasfix_d, $completion_d);
                $total_dispatched = $dispatched_total($lineage_root);

                if ($quantity < $max_dispatched) {
                    $label = $current['window_no'] !== '' ? $current['window_no'] : ('#' . ($index + 1));
                    throw new Exception("Cannot reduce quantity for window \"{$label}\" below already dispatched amount ({$max_dispatched}).");
                }

                if ($total_dispatched == 0) {
                    // Nothing shipped against this item yet -- safe to edit in place.
                    $stmt_update_inplace->bind_param(
                        $type_update,
                        $window_no, $width, $height, $location, $description, $short_description,
                        $area_sft, $quantity, $unit_rate, $total_amount, $frame, $shutter,
                        $frame_shutter, $total_frame_shutter_qty, $row_type, $display_order,
                        $posted_id
                    );
                    $stmt_update_inplace->execute();
                } else {
                    // Already dispatched against -- fork a new version; the old row stays
                    // exactly as any past challan already saw it.
                    $stmt_deactivate->bind_param("i", $posted_id);
                    $stmt_deactivate->execute();

                    $new_version = (int)$current['version'] + 1;
                    $is_active = 1;
                    $stmt_insert->bind_param(
                        $type_insert,
                        $work_order_id, $window_no, $width, $height, $location, $description, $short_description,
                        $area_sft, $quantity, $unit_rate, $total_amount, $frame, $shutter, $frame_shutter,
                        $total_frame_shutter_qty, $row_type, $display_order, $new_version, $is_active, $lineage_root
                    );
                    $stmt_insert->execute();
                    $forked_id = $conn->insert_id;
                    // A track only carries a pending obligation if this work order actually
                    // has a billing term for it (see $active_stages, computed from the posted
                    // billing terms above). Dispatched history is preserved regardless.
                    $fp  = (in_array(1, $active_stages, true) || in_array(3, $active_stages, true)) ? $quantity - $frame_d      : 0;
                    $shp = (in_array(2, $active_stages, true) || in_array(3, $active_stages, true)) ? $quantity - $shutter_d    : 0;
                    $glp = (in_array(4, $active_stages, true) || in_array(6, $active_stages, true)) ? $quantity - $glass_d      : 0;
                    $erp = in_array(31, $active_stages, true) ? $quantity - $erection_d   : 0;
                    $gfp = in_array(32, $active_stages, true) ? $quantity - $glasfix_d    : 0;
                    $cop = in_array(33, $active_stages, true) ? $quantity - $completion_d : 0;

                    $stmt_init_fork = $conn->prepare("
                        UPDATE work_order_details SET
                            frame_pending       = ?,
                            shutter_pending     = ?,
                            glass_pending       = ?,
                            erection_pending    = ?,
                            glassfixing_pending = ?,
                            completion_pending  = ?,
                            frame_dispatched       = ?,
                            shutter_dispatched     = ?,
                            glass_dispatched       = ?,
                            erection_dispatched    = ?,
                            glassfixing_dispatched = ?,
                            completion_dispatched  = ?
                        WHERE work_order_detail_id = ?
                    ");
                    $stmt_init_fork->bind_param("ddddddddddddi",
                        $fp, $shp, $glp, $erp, $gfp, $cop,
                        $frame_d, $shutter_d, $glass_d, $erection_d, $glasfix_d, $completion_d,
                        $forked_id
                    );
                    $stmt_init_fork->execute();
                    $stmt_init_fork->close();
                }
            } elseif ($posted_id === 0) {
                // Brand new row (added via "Add Row" / "Additional Charges" in this edit).
                $version = 1;
                $is_active = 1;
                $parent_placeholder = 0; // corrected to self right after insert, below
                $stmt_insert->bind_param(
                    $type_insert,
                    $work_order_id, $window_no, $width, $height, $location, $description, $short_description,
                    $area_sft, $quantity, $unit_rate, $total_amount, $frame, $shutter, $frame_shutter,
                    $total_frame_shutter_qty, $row_type, $display_order, $version, $is_active, $parent_placeholder
                );
                $stmt_insert->execute();
                $new_id = $conn->insert_id;
                $stmt_set_parent->bind_param("ii", $new_id, $new_id);
                $stmt_set_parent->execute();

                if (!in_array($row_type, $non_item_row_types, true)) {
                    // A track only carries a pending obligation if this work order actually
                    // has a billing term for it (see $active_stages, computed above).
                    $fp  = (in_array(1, $active_stages, true) || in_array(3, $active_stages, true)) ? $quantity : 0;
                    $shp = (in_array(2, $active_stages, true) || in_array(3, $active_stages, true)) ? $quantity : 0;
                    $glp = (in_array(4, $active_stages, true) || in_array(6, $active_stages, true)) ? $quantity : 0;
                    $erp = in_array(31, $active_stages, true) ? $quantity : 0;
                    $gfp = in_array(32, $active_stages, true) ? $quantity : 0;
                    $cop = in_array(33, $active_stages, true) ? $quantity : 0;

                    $stmt_init_tracking = $conn->prepare("
                        UPDATE work_order_details SET
                            frame_pending = ?, shutter_pending = ?, glass_pending = ?,
                            erection_pending = ?, glassfixing_pending = ?, completion_pending = ?
                        WHERE work_order_detail_id = ?
                    ");
                    $stmt_init_tracking->bind_param("ddddddi",
                        $fp, $shp, $glp, $erp, $gfp, $cop,
                        $new_id
                    );
                    $stmt_init_tracking->execute();
                    $stmt_init_tracking->close();
                }
            }
        }

        // Rows that existed before this submission but are no longer present in the form
        // at all (removed via the trash icon and never re-added) -- same floor-check rule
        // applies: can't delete something that's already been (partially) dispatched.
        foreach ($existing_active_ids as $existing_id => $_unused) {
            if (isset($seen_ids[$existing_id])) {
                continue;
            }

            $stmt_get_row->bind_param("ii", $existing_id, $work_order_id);
            $stmt_get_row->execute();
            $current = $stmt_get_row->get_result()->fetch_assoc();
            if (!$current) {
                continue;
            }

            if (in_array($current['row_type'], $non_item_row_types, true)) {
                // Charges/discounts have no dispatch concept -- safe to remove outright, UNLESS
                // already pulled into a bill (billed_bill_entry_id set), where deleting it here
                // would leave that bill's bill_entry_details row pointing at nothing. Reject.
                if (!empty($current['billed_bill_entry_id'])) {
                    $label = $current['description'] !== '' ? $current['description'] : ('row for window "' . $current['window_no'] . '"');
                    $bill_no_stmt = $conn->prepare("SELECT bill_no FROM bill_entries WHERE bill_entry_id = ?");
                    $bill_no_stmt->bind_param("i", $current['billed_bill_entry_id']);
                    $bill_no_stmt->execute();
                    $bill_no_row = $bill_no_stmt->get_result()->fetch_assoc();
                    $bill_no_stmt->close();
                    $bill_no_label = $bill_no_row['bill_no'] ?? ('bill #' . $current['billed_bill_entry_id']);
                    throw new Exception("\"{$label}\" has already been billed on {$bill_no_label} and can no longer be removed.");
                }
                $stmt_delete_row->bind_param("i", $existing_id);
                $stmt_delete_row->execute();
                continue;
            }

            $lineage_root = (int)$current['parent_detail_id'];

            $max_dispatched = max(
                $dispatched_total_by_track($lineage_root, [1, 3]),
                $dispatched_total_by_track($lineage_root, [2, 3]),
                $dispatched_total_by_track($lineage_root, [4, 6]),
                $dispatched_total_by_track($lineage_root, [31]),
                $dispatched_total_by_track($lineage_root, [32]),
                $dispatched_total_by_track($lineage_root, [33])
            );

            if ($max_dispatched > 0) {
                $label = $current['window_no'] !== '' ? $current['window_no'] : ('#' . $existing_id);
                throw new Exception("Cannot remove window \"{$label}\" -- it already has dispatched quantity ({$max_dispatched}).");
            }

            $stmt_delete_row->bind_param("i", $existing_id);
            $stmt_delete_row->execute();
        }

        $stmt_get_row->close();
        $stmt_insert->close();
        $stmt_update_inplace->close();
        $stmt_deactivate->close();
        $stmt_set_parent->close();
        $stmt_delete_row->close();
        $stmt_dispatched_sum->close();
        // =====================================================================
        // End non-destructive Work Order Details update.
        // =====================================================================

        // =====================================================================
        // Recompute grand totals from the saved detail rows (server-side).
        // This replaces the JS-computed POST values which can suffer IEEE 754
        // floating-point drift (e.g. 6 * 15824.40 yielding 94946.39999… rounded
        // to 94946.40 in JS but stored as 94946.20 before this fix). Each
        // total_amount was already written with round($qty * $unit_rate, 2) by
        // the row loop above, so summing from the DB is exact.
        // =====================================================================
        $stmt_agg = $conn->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN row_type = 'ITEM' THEN quantity    ELSE 0 END), 0) AS s_qty,
                COALESCE(SUM(CASE WHEN row_type = 'ITEM' THEN area_sft    ELSE 0 END), 0) AS s_area,
                COALESCE(SUM(total_amount), 0)                                             AS s_amount,
                COALESCE(SUM(CASE WHEN row_type = 'ITEM' THEN frame       ELSE 0 END), 0) AS s_frame,
                COALESCE(SUM(CASE WHEN row_type = 'ITEM' THEN shutter     ELSE 0 END), 0) AS s_shutter,
                COALESCE(SUM(CASE WHEN row_type = 'ITEM' THEN frame_shutter ELSE 0 END), 0) AS s_frame_shutter,
                COALESCE(SUM(CASE WHEN row_type = 'ITEM' THEN total_frame_shutter_qty ELSE 0 END), 0) AS s_frsh_qty
            FROM work_order_details
            WHERE work_order_id = ? AND is_active = 1
        ");
        $stmt_agg->bind_param("i", $work_order_id);
        $stmt_agg->execute();
        $agg = $stmt_agg->get_result()->fetch_assoc();
        $stmt_agg->close();

        $total_qty                    = (int)round((float)$agg['s_qty']);
        $total_area_sft               = round((float)$agg['s_area'], 3);
        $grand_total_amount           = round((float)$agg['s_amount'], 2);
        $total_frame                  = round((float)$agg['s_frame'], 3);
        $total_shutter                = round((float)$agg['s_shutter'], 3);
        $total_frame_shutter          = round((float)$agg['s_frame_shutter'], 3);
        $grand_total_frame_shutter_qty = round((float)$agg['s_frsh_qty'], 3);

        $stmt_totals = $conn->prepare("
            UPDATE work_orders SET
                total_qty = ?, total_area_sft = ?, grand_total_amount = ?,
                total_frame = ?, total_shutter = ?, total_frame_shutter = ?,
                grand_total_frame_shutter_qty = ?
            WHERE work_order_id = ?
        ");
        $stmt_totals->bind_param("iddddddi",
            $total_qty, $total_area_sft, $grand_total_amount,
            $total_frame, $total_shutter, $total_frame_shutter,
            $grand_total_frame_shutter_qty, $work_order_id
        );
        $stmt_totals->execute();
        $stmt_totals->close();

        // =====================================================================
        // Already-billed lock: a billing term that has a bill raised against it
        // (see $billed_billing_terms_ids above) can't be removed or have its % changed --
        // doing so would silently invalidate bill_summary rows that
        // were computed against the old percentage/term. The UI already disables these
        // rows (see the billing-row-locked markup below), but that's client-side only, so
        // the same rule is enforced here against the raw POST.
        // =====================================================================
        if (!empty($billed_billing_terms_ids)) {
            $posted_billing_terms_ids_raw = array_map('intval', $_POST['billing_terms'] ?? []);
            $posted_percentage_by_term = [];
            foreach ($_POST['billing_terms'] as $index => $bt_id) {
                $posted_percentage_by_term[(int)$bt_id] = (float)($_POST['billing_percentage'][$index] ?? 0);
            }

            $billed_placeholders = implode(',', array_fill(0, count($billed_billing_terms_ids), '?'));
            $billed_types = str_repeat('i', count($billed_billing_terms_ids));
            $stmt_current_pct = $conn->prepare("
                SELECT billing_terms_id, wo_value_percentage
                FROM work_order_billing_terms
                WHERE work_order_id = ? AND billing_terms_id IN ($billed_placeholders)
            ");
            $stmt_current_pct->bind_param("i" . $billed_types, $work_order_id, ...$billed_billing_terms_ids);
            $stmt_current_pct->execute();
            $current_pct_by_term = [];
            foreach ($stmt_current_pct->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $current_pct_by_term[(int)$row['billing_terms_id']] = (float)$row['wo_value_percentage'];
            }
            $stmt_current_pct->close();

            foreach ($billed_billing_terms_ids as $billed_id) {
                if (!in_array($billed_id, $posted_billing_terms_ids_raw, true)) {
                    throw new Exception("A billing term that already has an active bill against it cannot be removed.");
                }
                $current_pct = $current_pct_by_term[$billed_id] ?? null;
                $posted_pct = $posted_percentage_by_term[$billed_id] ?? null;
                if ($current_pct !== null && $posted_pct !== null && abs($current_pct - $posted_pct) > 0.01) {
                    throw new Exception("A billing term that already has an active bill against it cannot have its % of W.O. Value changed.");
                }
            }
        }

        // Delete existing billing terms
        $delete_billing_stmt = $conn->prepare("DELETE FROM work_order_billing_terms WHERE work_order_id = ?");
        $delete_billing_stmt->bind_param("i", $work_order_id);
        $delete_billing_stmt->execute();
        $delete_billing_stmt->close();

        // Insert new billing terms
        $stmt_billing = $conn->prepare("
            INSERT INTO work_order_billing_terms (billing_terms_id, work_order_id, wo_value_percentage, display_order)
            VALUES (?, ?, ?, ?)");

        // Rows arrive in the order they stand on screen (they can be dragged by the # column);
        // display_order keeps that order. Moving a billed row is fine: its term and % don't change.
        $billing_display_order = 0;
        foreach ($_POST['billing_terms'] as $index => $billing_terms_id) {
            $billing_terms_id = (int)$billing_terms_id;
            $wo_value_percentage = (float)$_POST['billing_percentage'][$index];
            $billing_display_order++;
            $stmt_billing->bind_param("iidi", $billing_terms_id, $work_order_id, $wo_value_percentage, $billing_display_order);
            $stmt_billing->execute();
        }
        $stmt_billing->close();

        $conn->commit();
        $_SESSION['alert_message'] = "Work order updated successfully.";
        $_SESSION['alert_type'] = "success";
        header("Location: work_order_details.php?id=$work_order_id" . ($back_param !== '' ? '&back=' . urlencode($back_param) : '') . ($show_back ? '&report=true' : ''));
        exit;
    } catch (mysqli_sql_exception $e) {
        app_log_exception($e);
        $conn->rollback();
        if ($e->getCode() == 1062) {
            $alert_message = "This work order number already exists. Please use a different number.";
        } else {
            $alert_message = "Database error occurred while saving the work order.";
        }
        $alert_type = "danger";
    } catch (Exception $e) {
        app_log_exception($e);
        $conn->rollback();
        $alert_message = "Error: " . htmlspecialchars($e->getMessage());
        $alert_type = "danger";
    }
}
?>

<!doctype html>
<html lang="en">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Work Order Details</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        body { margin: 0;}
        table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #9da0a3;
        }
        td {
            border: 1px solid #9da0a3 !important;
            vertical-align: middle;
        }
        th {
            border: 1px solid #9da0a3 !important;
            background-color: #507596 !important;
            color: white !important;
            text-align: center !important;
        }
        #workDetailsTable {
            table-layout: fixed;
            width: 100%;
        }
        #workDetailsTable th {
            font-size: 14px !important;
            padding: 3px 2px !important;
        }
        #workDetailsTable td {
            font-size: 14px !important;
            padding: 3px 2px !important;
        }
        .text-right { text-align: right !important; }
        /* Column alignment for Work Order Details table body cells (header text is always centered) */
        #workDetailsTable tbody td:nth-child(1)  { text-align: center !important; }
        #workDetailsTable tbody td:nth-child(2)  { text-align: left   !important; }
        #workDetailsTable tbody td:nth-child(3)  { text-align: center !important; }
        #workDetailsTable tbody td:nth-child(4)  { text-align: center !important; }
        #workDetailsTable tbody td:nth-child(5)  { text-align: center !important; }
        #workDetailsTable tbody td:nth-child(6)  { text-align: left   !important; }
        #workDetailsTable tbody td:nth-child(7)  { text-align: left   !important; }
        #workDetailsTable tbody td:nth-child(8)  { text-align: left   !important; }
        #workDetailsTable tbody td:nth-child(9)  { text-align: center !important; }
        #workDetailsTable tbody td:nth-child(10) { text-align: right  !important; }
        #workDetailsTable tbody td:nth-child(11) { text-align: right  !important; }
        #workDetailsTable tbody td:nth-child(12) { text-align: right  !important; }
        #workDetailsTable tbody td:nth-child(13) { text-align: right  !important; }
        #workDetailsTable tbody td:nth-child(14) { text-align: right  !important; }
        #workDetailsTable tbody td:nth-child(15) { text-align: right  !important; }
        #workDetailsTable tbody td:nth-child(16) { text-align: right  !important; }
        #workDetailsTable tbody td:nth-child(17) { text-align: center !important; overflow: visible !important; }
        #workDetailsTable tbody tr.additional-charge-row td:last-child,
        #workDetailsTable tbody tr.discount-row td:last-child {
            text-align: center !important;
        }
        #workDetailsTable td input,
        #workDetailsTable td select,
        #workDetailsTable td textarea {
            text-align: inherit !important;
            width: 100% !important;
            box-sizing: border-box !important;
            font-size: 14px !important;
            font-family: inherit !important;
            padding: 0 !important;
            margin: 0 !important;
            background-color: #fff !important;
            border: 1px solid #ccd0d5 !important;
            border-radius: 2px !important;
            outline: none !important;
            box-shadow: none !important;
            vertical-align: middle !important;
        }
        #workDetailsTable td input,
        #workDetailsTable td select {
            height: 24px !important;
            line-height: 22px !important;
        }
        #workDetailsTable td textarea {
            min-height: 24px !important;
            line-height: 22px !important;
            resize: none !important;
            overflow: hidden !important;
            display: block !important;
        }
        #workDetailsTable td textarea:not(.description) {
            height: 24px !important;
        }
        /* Description column: wrap long text and let the textarea grow instead of hiding overflow */
        #workDetailsTable td textarea.description {
            white-space: pre-wrap !important;
            word-break: break-word !important;
            line-height: 1.3 !important;
            padding: 2px 4px !important;
        }
        #workDetailsTable td input:focus,
        #workDetailsTable td select:focus,
        #workDetailsTable td textarea:focus {
            border-color: #507596 !important;
            box-shadow: 0 0 0 2px rgba(80, 117, 150, 0.25) !important;
        }
        #workDetailsTable td input[readonly],
        #workDetailsTable td textarea[readonly],
        #workDetailsTable td input:disabled,
        #workDetailsTable td select:disabled {
            background-color: #eef1f4 !important;
            border-color: #dfe3e8 !important;
            color: #6c757d !important;
        }
        tbody tr:nth-child(even) { background-color: rgba(0, 0, 0, 0.05) !important; }
        tbody tr:hover { background-color: rgba(0, 0, 0, 0.1) !important; }
        .grand-total {
            font-weight: bold !important;
            background-color: #507596 !important;
            color: white !important;
        }
        /* Small in-row remove buttons (Work Order Details + Billing Terms rows) --
           trash-icon column stays plain white regardless of row striping; button
           itself is icon-only, no border/box. Matches work_order_entry.php. */
        #workDetailsTable tbody td:last-child,
        #billingTermsTable tbody td:last-child {
            background-color: #fff !important;
            border-left: 1px solid #9da0a3 !important;
        }
        .btn-remove {
            background: transparent !important;
            color: #c82333 !important;
            border: none !important;
            border-radius: 4px !important;
            box-shadow: none !important;
            font-size: 16px !important;
            line-height: 1 !important;
            cursor: pointer !important;
            padding: 4px !important;
            margin: 0 !important;
        }
        .btn-remove:hover {
            background-color: rgba(200, 35, 51, 0.1) !important;
            color: #8f1420 !important;
        }
        /* Main action buttons: Save/Update, Print, Edit, Back, Cancel, Add Row */
        .action-btn {
            font-size: 15px !important;
            padding: 9px 22px !important;
            border: none !important;
            border-radius: 5px !important;
            cursor: pointer !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
            text-decoration: none !important;
        }
        .btn-add.action-btn {
            padding: 8px 18px !important;
            font-size: 14px !important;
        }
        .btn-add.action-btn:disabled {
            background-color: #9ec9ab !important;
            color: #eee !important;
            cursor: not-allowed !important;
            box-shadow: none !important;
        }
        .btn-copy-paste.action-btn {
            padding: 8px 18px !important;
            font-size: 14px !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        /* ---------- Additional Charges row (matches work_order_entry.php) ---------- */
        .btn-charges.action-btn {
            background-color: #6f42c1 !important;
            color: white !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
            padding: 8px 18px !important;
            font-size: 14px !important;
        }
        .btn-charges.action-btn:hover {
            background-color: #5a349c !important;
            color: white !important;
        }
        #workDetailsTable tr.additional-charge-row td.ac-merged-cell,
        #workDetailsTable tr.discount-row td.ac-merged-cell {
            background-color: #eef1f4 !important;
            text-align: center !important;
            color: #8a8f96 !important;
            font-size: 12px !important;
            font-style: italic !important;
        }
        #workDetailsTable tr.additional-charge-row td.ac-label-cell,
        #workDetailsTable tr.discount-row td.ac-label-cell {
            text-align: center !important;
            font-weight: 700 !important;
            font-size: 13px !important;
        }
        #workDetailsTable tr.additional-charge-row td.ac-label-cell {
            background-color: #f1eafc !important;
            color: #6f42c1 !important;
        }
        #workDetailsTable tr.additional-charge-row .charge_description,
        #workDetailsTable tr.additional-charge-row .charge_amount,
        #workDetailsTable tr.discount-row .charge_description,
        #workDetailsTable tr.discount-row .charge_amount {
            background-color: #fff !important;
        }
        #workDetailsTable tr.additional-charge-row .charge_description,
        #workDetailsTable tr.discount-row .charge_description {
            text-align: left !important;
        }
        #workDetailsTable tr.additional-charge-row .charge_amount,
        #workDetailsTable tr.discount-row .charge_amount {
            text-align: right !important;
        }

        /* ---------- Discount row (matches work_order_entry.php) ---------- */
        .btn-discount.action-btn {
            background-color: #c82333 !important;
            color: white !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
            padding: 8px 18px !important;
            font-size: 14px !important;
        }
        .btn-discount.action-btn:hover {
            background-color: #a51c2a !important;
            color: white !important;
        }
        #workDetailsTable tr.discount-row td.ac-label-cell {
            background-color: #fceaec !important;
            color: #c82333 !important;
        }

        /* Row drag-to-reorder via the # column (matches work_order_entry.php) */
        #workDetailsTable tbody .row-number {
            cursor: grab;
        }
        #workDetailsTable tbody .row-number:active {
            cursor: grabbing;
        }
        #workDetailsTable tbody tr.dragging {
            opacity: 0.5;
        }
        #workDetailsTable tbody tr.drag-over-top {
            box-shadow: inset 0 2px 0 0 #507596 !important;
        }
        #workDetailsTable tbody tr.drag-over-bottom {
            box-shadow: inset 0 -2px 0 0 #507596 !important;
        }
        /* Billing Terms rows: drag up / down by the # column (edit mode only - the tbody
           carries .billing-sortable only then) */
        #billingRows.billing-sortable .billing-row-number {
            cursor: grab;
            user-select: none;
        }
        #billingTermsTable tbody tr.dragging td {
            background-color: #dbe6f0 !important;
        }
        #billingTermsTable tbody tr.dragging {
            box-shadow: 0 0 0 2px #507596 inset !important;
        }
        body.billing-row-dragging,
        body.billing-row-dragging * {
            cursor: grabbing !important;
            user-select: none !important;
        }
        /* Fixed footer bar: never has to be scrolled to. Left offset matches the
           AdminLTE sidebar width; adjust if your sidebar differs. */
        .form-footer-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            position: fixed;
            bottom: 0;
            left: 250px;
            right: 0;
            z-index: 1030;
            background-color: #fff !important;
            padding: 14px 18px !important;
            border-top: 2px solid #507596;
            box-shadow: 0 -3px 10px rgba(0, 0, 0, 0.18);
        }
        body.sidebar-collapse .form-footer-actions { left: 4.6rem; }
        body.wo-full-screen .form-footer-actions { left: 0 !important; }
        @media (max-width: 991.98px) {
            .form-footer-actions { left: 0 !important; }
        }
        /* Reserve space so the fixed footer never covers the last row of content */
        .app-content { padding-bottom: 90px !important; }
        .form-footer-buttons {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }
        .grand-total-summary {
            display: flex;
            align-items: center;
            gap: 22px;
            font-size: 14px !important;
            font-weight: 600;
            background-color: #f1f3f5;
            padding: 8px 14px;
            border-radius: 5px;
            border: 1px solid #dfe3e8;
            flex-wrap: wrap;
        }
        .grand-total-summary span.value {
            color: #507596;
            font-weight: 700;
        }
        input, textarea, select {
            width: 100% !important;
            box-sizing: border-box !important;
            border: none !important;
            font-size: 13px !important;
            padding: 2px 3px !important;
        }
        .form-control, .form-select {
            font-size: 15px !important;
            padding: 5px !important;
        }
        .card-body { padding: 5px !important; }
        .app-content { padding: 5px !important; padding-bottom: 90px !important; }
        .form-label { font-size: 13px !important; margin-bottom: 1px !important; font-weight: 600 !important; }
        .mb-2 { margin-bottom: 5px !important; }
        h5 { font-size: 16px !important; margin: 5px 0 !important; font-weight: 600 !important; }
        .btn-success.action-btn {
            background-color: rgb(0, 185, 62) !important;
            color: white !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-success.action-btn:hover {
            background-color: rgb(2, 126, 53) !important;
            color: white !important;
        }
        .btn-success.action-btn:disabled {
            background-color: #9ec9ab !important;
            color: #eee !important;
            cursor: not-allowed !important;
            box-shadow: none !important;
        }
        .btn-add.action-btn {
            background-color: rgb(0, 185, 62) !important;
            color: white !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-add.action-btn:hover {
            background-color: rgb(2, 126, 53) !important;
            color: white !important;
        }
        .btn-danger.action-btn {
            background-color: rgb(243, 3, 27) !important;
            color: white !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-danger.action-btn:hover {
            background-color: rgb(218, 1, 8) !important;
            color: white !important;
        }
        .btn-outline-primary.action-btn {
            background-color: #fff !important;
            color: #507596 !important;
            border: 1px solid #507596 !important;
            box-shadow: none !important;
        }
        .btn-outline-primary.action-btn:hover {
            background-color: #507596 !important;
            color: #fff !important;
        }
        .btn-secondary.action-btn {
            background-color: #6c757d !important;
            color: #fff !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        .btn-secondary.action-btn:hover {
            background-color: #565e64 !important;
        }
        input[readonly], textarea[readonly] {
            background-color: #e9ecef !important;
            color: #6c757d !important;
        }
        input[type="hidden"] {
            display: none !important;
        }
        .table-container {
            height: 380px !important;
            overflow-y: auto !important;
            overflow-x: hidden !important;
            scrollbar-width: thin !important;
            background-color: white !important;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.3) !important;
        }
        /* Two-row sticky header: weight-details banner row, then column-title row */
        #workDetailsTable thead tr:nth-child(1) > td {
            position: sticky;
            top: 0;
            z-index: 3;
            height: 24px;
            font-size: 12px !important;
            padding: 3px !important;
            background-color: #507596 !important;
            color: white !important;
        }
        #workDetailsTable thead tr:nth-child(2) > th {
            position: sticky;
            top: 26px;
            z-index: 2;
        }
        tfoot td {
            position: sticky;
            bottom: 0;
            z-index: 2;
            background-color: #507596 !important;
            color: white !important;
        }
        /* QTY / AREA / AMOUNT / (FR+SH)xQTY totals look like a normal data row, not the gray header/footer */
        tfoot td.footer-value-cell {
            background-color: #fff !important;
            color: #000 !important;
            font-weight: bold !important;
        }
        /* Number cells: same box size/font as the input row above -- only bold differs */
        #workDetailsTable tfoot tr.grand-total input {
            font-size: 14px !important;
            font-weight: 700 !important;
            height: 24px !important;
            line-height: 22px !important;
            padding: 0 !important;
        }
        .alert {
            position: relative;
            z-index: 1000;
        }

        /* Header info table (WO No / Dates / Upload / Client & Site) */
        .header-info-table {
            font-size: 16px;
        }
        .header-info-table td {
            padding: 4px 8px !important;
            vertical-align: middle !important;
        }
        .header-info-table .label-cell {
            /* 1% + nowrap: each label column shrinks to its own longest label (the inputs take the rest) */
            width: 1%;
            background-color: #f1f3f5 !important;
            font-weight: 600;
            font-size: 15px !important;
            white-space: nowrap;
        }
        .header-info-table .input-cell {
            width: 32%;
        }
        .header-info-table .input-cell.empty {
            background-color: #fafafa !important;
        }
        .header-info-table input.form-control,
        .header-info-table select.form-select {
            font-size: 16px !important;
            padding: 4px 8px !important;
        }
        .header-info-table input:disabled,
        .header-info-table input[readonly],
        .header-info-table select:disabled {
            background-color: #eef1f4 !important;
            color: #6c757d !important;
        }
        #woNoWarning {
            font-size: 12.5px;
            color: #c82333;
            display: none;
            padding: 1px 3px;
        }
        /* Upload widget + "View current file" link, stacked and left-aligned together */
        .file-upload-wrapper {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 6px;
        }
        .view-file-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 13px;
        }
        /* Modern icon-only file upload (matches work_order_entry.php) */
        .file-upload-modern {
            display: flex;
            align-items: center;
            gap: 10px;
            line-height: 1;
        }
        .file-upload-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background-color: #507596;
            color: #fff !important;
            cursor: pointer;
            font-size: 14px;
            flex-shrink: 0;
            transition: background-color .15s ease-in-out;
        }
        .file-upload-btn:hover {
            background-color: #3d5a75;
        }
        .file-upload-name {
            font-size: 13px !important;
            color: #555;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 30px;
        }
        /* Editing banner near the top of the form (change-status badge lives in the footer) */
        .editing-status-bar {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 8px;
        }
        .editing-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-weight: 700;
            font-size: 14px;
            padding: 5px 12px;
            border-radius: 20px;
            background-color: #fff3cd;
            color: #664d03;
        }
        .change-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }
        .change-status-badge.status-idle {
            background-color: #e9ecef;
            color: #6c757d;
        }
        .change-status-badge.status-changed {
            background-color: #cfe2ff;
            color: #084298;
        }
        /* Focus / full-screen mode: hides the sidebar so the work order table gets full width.
           Available in both view mode and edit mode. */
        body.wo-full-screen .app-sidebar {
            display: none !important;
        }
        body.wo-full-screen .app-main {
            margin-left: 0 !important;
        }
        body.wo-full-screen .app-header {
            margin-left: 0 !important;
        }
    </style>
    <script src="./includes/common.js"></script>
</head>

<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main pt-2">
            <div class="app-content">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-12">
                            <?php if ($alert_message): ?>
                                <div class="alert alert-<?php echo $alert_type; ?> alert-dismissible fade show" role="alert">
                                    <?php echo $alert_message; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            <?php endif; ?>
                            <div class="card">
                                <div class="card-body">
                                    <?php if ($edit_mode): ?>
                                        <div class="editing-status-bar">
                                            <div class="editing-badge"><i class="fa-regular fa-pen-to-square"></i> EDITING WORK ORDER</div>
                                        </div>
                                    <?php endif; ?>
                                    <form id="workOrderForm" method="POST" action="" class="bg-secondary-subtle p-1" enctype="multipart/form-data" autocomplete="off">

                                        <!-- Header info in tabular label:input layout -->
                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Work Order No <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <input type="text" autocomplete="off" class="form-control form-control-sm" id="work_order_no" name="work_order_no" value="<?php echo htmlspecialchars($work_order['work_order_no'] ?? ''); ?>" <?php echo $edit_mode ? '' : 'readonly'; ?> required>
                                                        <?php if ($edit_mode): ?><div id="woNoWarning">This work order number already exists.</div><?php endif; ?>
                                                    </td>
                                                    <td class="label-cell">Revised W. O. No</td>
                                                    <td class="input-cell"><input type="text" autocomplete="off" class="form-control form-control-sm" id="revised_work_order_no_1" name="revised_work_order_no_1" value="<?php echo htmlspecialchars($work_order['revised_work_order_no1'] ?? ''); ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                    <td class="label-cell">Revised W. O. No</td>
                                                    <td class="input-cell"><input type="text" autocomplete="off" class="form-control form-control-sm" id="revised_work_order_no_2" name="revised_work_order_no_2" value="<?php echo htmlspecialchars($work_order['revised_work_order_no2'] ?? ''); ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order Date <span class="text-danger">*</span></td>
                                                    <td class="input-cell"><input type="date" autocomplete="off" class="form-control form-control-sm text-start" id="work_order_date" name="work_order_date" value="<?php echo $work_order['work_order_date']; ?>" <?php echo $edit_mode ? '' : 'readonly'; ?> required></td>
                                                    <td class="label-cell">Revised W. O. Date</td>
                                                    <td class="input-cell"><input type="date" autocomplete="off" class="form-control form-control-sm text-start" id="revised_work_order_date" name="revised_work_order_date" value="<?php echo $work_order['revised_work_order_date']; ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                    <td class="label-cell">Revised W. O. Date</td>
                                                    <td class="input-cell"><input type="date" autocomplete="off" class="form-control form-control-sm text-start" id="revised_work_order_date2" name="revised_work_order_date2" value="<?php echo $work_order['revised_work_order_date2'] ?? ''; ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Client <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="client_id" name="client_id" <?php echo $edit_mode ? '' : 'disabled'; ?> required>
                                                            <option value="">Select Client</option>
                                                            <?php
                                                            $client_stmt = $conn->prepare("SELECT client_id, name FROM client_master WHERE is_active = 1");
                                                            $client_stmt->execute();
                                                            $client_result = $client_stmt->get_result();
                                                            while ($row = $client_result->fetch_assoc()) {
                                                                $selected = $work_order['client_id'] == $row['client_id'] ? 'selected' : '';
                                                                echo "<option value='{$row['client_id']}' $selected>" . htmlspecialchars($row['name']) . "</option>";
                                                            }
                                                            $client_stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="site_id" name="site_id" <?php echo $edit_mode ? '' : 'disabled'; ?> required>
                                                            <option value="">Select Site</option>
                                                            <?php
                                                            $site_stmt = $conn->prepare("SELECT site_id, site_name FROM site_master WHERE client_id = ? AND is_active = 1");
                                                            $site_stmt->bind_param("i", $work_order['client_id']);
                                                            $site_stmt->execute();
                                                            $site_result = $site_stmt->get_result();
                                                            while ($row = $site_result->fetch_assoc()) {
                                                                $selected = $work_order['site_id'] == $row['site_id'] ? 'selected' : '';
                                                                echo "<option value='{$row['site_id']}' $selected>" . htmlspecialchars($row['site_name']) . "</option>";
                                                            }
                                                            $site_stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Upload File :</td>
                                                    <td class="input-cell">
                                                        <div class="file-upload-wrapper">
                                                            <?php if ($edit_mode): ?>
                                                                <div class="file-upload-modern">
                                                                    <input type="file" id="bill_file" name="bill_file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" hidden>
                                                                    <label for="bill_file" class="file-upload-btn" title="Upload File">
                                                                        <i class="fa-solid fa-cloud-arrow-up"></i>
                                                                    </label>
                                                                    <span id="bill_file_name" class="file-upload-name"><?php echo $work_order['w_o_copy_file'] ? htmlspecialchars($work_order['w_o_copy_file']) : 'No file chosen'; ?></span>
                                                                    <?php if ($work_order['w_o_copy_file']): ?>
                                                                        <a id="bill_file_preview" href="Uploads/bill_files/<?php echo htmlspecialchars($work_order['w_o_copy_file']); ?>" target="_blank" rel="noopener" title="View uploaded file" style="font-size:16px; color:#1f6feb; text-decoration:none;"><i class="fa-solid fa-eye"></i></a>
                                                                    <?php else: ?>
                                                                        <a id="bill_file_preview" href="#" target="_blank" rel="noopener" title="Preview selected file" style="display:none; font-size:16px; color:#1f6feb; text-decoration:none;"><i class="fa-solid fa-eye"></i></a>
                                                                    <?php endif; ?>
                                                                </div>
                                                            <?php else: ?>
                                                                <?php if ($work_order['w_o_copy_file']): ?>
                                                                    <div class="file-upload-modern">
                                                                        <span class="file-upload-name"><?php echo htmlspecialchars($work_order['w_o_copy_file']); ?></span>
                                                                        <a href="Uploads/bill_files/<?php echo htmlspecialchars($work_order['w_o_copy_file']); ?>" target="_blank" rel="noopener" title="View uploaded file" style="font-size:16px; color:#1f6feb; text-decoration:none;"><i class="fa-solid fa-eye"></i></a>
                                                                    </div>
                                                                <?php endif; ?>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        <h5>Work Order Details</h5>
                                        <div class="table-container">
                                            <table id="workDetailsTable">
                                                <colgroup>
                                                    <col style="width:2.67%">
                                                    <col style="width:6.33%">
                                                    <col style="width:4.50%">
                                                    <col style="width:1.30%">
                                                    <col style="width:4.50%">
                                                    <col style="width:6.67%">
                                                    <col style="width:22.85%">
                                                    <col style="width:9.00%">
                                                    <col style="width:4.00%">
                                                    <col style="width:5.67%">
                                                    <col style="width:5.67%">
                                                    <col style="width:7.00%">
                                                    <col style="width:3.67%">
                                                    <col style="width:3.67%">
                                                    <col style="width:5.00%">
                                                    <col style="width:5.00%">
                                                    <col style="width:2.50%">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <td colspan="12" style="border: none !important;"></td>
                                                        <td colspan="4" class="text-center" style="font-weight: bold !important;">WEIGHT DETAILS (KG.)</td>
                                                        <td style="border: none !important;"></td>
                                                    </tr>
                                                    <tr>
                                                        <th>#</th>
                                                        <th style="text-align: left !important;">WINDOW NO</th>
                                                        <th>WIDTH (mm)</th>
                                                        <th>X</th>
                                                        <th>HEIGHT (mm)</th>
                                                        <th style="text-align: left !important;">LOCATION</th>
                                                        <th>DESCRIPTION</th>
                                                        <th>SHORT DESCRIPTION</th>
                                                        <th>QTY (No.)</th>
                                                        <th>AREA (sqft)</th>
                                                        <th>UNIT RATE (Rs.)</th>
                                                        <th>AMOUNT (Rs.)</th>
                                                        <th>FR <small>(EACH)</small></th>
                                                        <th>SH <small>(EACH)</small></th>
                                                        <th>FR+SH <small>(EACH)</small></th>
                                                        <th>(FR + SH) x QTY</th>
                                                        <th></th>
                                                    </tr>
                                                </thead>
                                                <tbody id="dynamicRows">
                                                    <?php
                                                    $row_number = 1;
                                                    foreach ($details_rows as $detail) {
                                                        $row_type = $detail['row_type'] ?? 'ITEM';
                                                        $is_charge = $row_type === 'ADDITIONAL_CHARGE';
                                                        $is_discount = $row_type === 'DISCOUNT';
                                                    ?>
                                                        <?php if ($is_charge || $is_discount):
                                                            $is_billed = !empty($detail['billed_bill_entry_id']);
                                                            $charge_locked = $edit_mode && !$is_billed; // billed rows stay readonly even in edit mode
                                                        ?>
                                                            <tr class="dynamic-row <?php echo $is_discount ? 'discount-row' : 'additional-charge-row'; ?>"<?php echo $charge_locked ? ' draggable="true"' : ''; ?>>
                                                                <td class="row-number"<?php echo $charge_locked ? ' title="Drag to reorder"' : ''; ?>><?php echo $row_number; ?></td>
                                                                <td colspan="5" class="ac-label-cell"><?php echo $is_discount ? 'DISCOUNT' : 'ADDITIONAL CHARGE'; ?><?php echo $is_billed ? ' <span class="badge bg-secondary" title="Already billed">BILLED</span>' : ''; ?>
                                                                    <input type="hidden" name="window_no[]" value="">
                                                                    <input type="hidden" class="width" name="width[]" value="0">
                                                                    <input type="hidden" class="height" name="height[]" value="0">
                                                                    <input type="hidden" name="location[]" value="">
                                                                </td>
                                                                <td><input type="text" autocomplete="off" class="description charge_description" name="description[]" value="<?php echo htmlspecialchars($detail['description']); ?>" placeholder="<?php echo $is_discount ? 'Enter discount description' : 'Enter charge description'; ?>" <?php echo $charge_locked ? 'required' : 'readonly'; ?>></td>
                                                                <td colspan="3" class="ac-merged-cell">n/a
                                                                    <input type="hidden" class="short_description" name="short_description[]" value="">
                                                                    <input type="hidden" class="quantity" name="quantity[]" value="1">
                                                                    <input type="hidden" class="area_sft" name="area_sft[]" value="0">
                                                                </td>
                                                                <td colspan="2">
                                                                    <input type="text" autocomplete="off" class="charge_amount" value="<?php echo number_format(abs($detail['total_amount']), 2, '.', ''); ?>" placeholder="Amount" maxlength="12" oninput="check_decimal(this);" <?php echo $charge_locked ? 'required' : 'readonly'; ?>>
                                                                    <input type="hidden" class="unit_rate" name="unit_rate[]" value="<?php echo number_format($detail['unit_rate'], 2, '.', ''); ?>">
                                                                    <input type="hidden" class="total_amount" name="total_amount[]" value="<?php echo number_format($detail['total_amount'], 2, '.', ''); ?>">
                                                                </td>
                                                                <td colspan="4" class="ac-merged-cell">n/a
                                                                    <input type="hidden" class="frame" name="frame[]" value="0">
                                                                    <input type="hidden" class="shutter" name="shutter[]" value="0">
                                                                    <input type="hidden" class="frame_shutter" name="frame_shutter[]" value="0">
                                                                    <input type="hidden" class="total_frame_shutter_qty" name="total_frame_shutter_qty[]" value="0">
                                                                </td>
                                                                <td class="text-center">
                                                                    <input type="hidden" class="row_type" name="row_type[]" value="<?php echo $row_type; ?>">
                                                                    <input type="hidden" class="work_order_detail_id" name="work_order_detail_id[]" value="<?php echo (int)$detail['work_order_detail_id']; ?>">
                                                                    <?php if ($charge_locked): ?><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button><?php elseif ($edit_mode && $is_billed): ?><span class="text-muted small" title="Already billed -- cannot be removed"><i class="fa-solid fa-lock"></i></span><?php endif; ?>
                                                                </td>
                                                            </tr>
                                                        <?php else: ?>
                                                            <tr class="dynamic-row"<?php echo $edit_mode ? ' draggable="true"' : ''; ?>>
                                                                <td class="row-number"<?php echo $edit_mode ? ' title="Drag to reorder"' : ''; ?>><?php echo $row_number; ?></td>
                                                                <td><input type="text" autocomplete="off" name="window_no[]" value="<?php echo htmlspecialchars($detail['window_no']); ?>" maxlength="10" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                <td><input type="text" autocomplete="off" class="width" name="width[]" oninput="check_integer(this);" value="<?php echo (int)$detail['width']; ?>" maxlength="10" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                <td>X</td>
                                                                <td><input type="text" autocomplete="off" class="height" name="height[]" oninput="check_integer(this);" value="<?php echo (int)$detail['height']; ?>" maxlength="10" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                <td><input type="text" autocomplete="off" class="location" name="location[]" value="<?php echo htmlspecialchars($detail['location']); ?>" maxlength="20" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                <td><textarea class="description" name="description[]" rows="1" <?php echo $edit_mode ? '' : 'readonly'; ?>><?php echo htmlspecialchars($detail['description']); ?></textarea></td>
                                                                <td><input type="text" autocomplete="off" class="short_description" name="short_description[]" value="<?php echo htmlspecialchars($detail['short_description']); ?>" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                <td><input type="text" autocomplete="off" class="quantity" name="quantity[]" oninput="check_decimal(this);" value="<?php echo number_format($detail['quantity'], 2, '.', ''); ?>" maxlength="10" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                <td><input type="text" autocomplete="off" step="0.001" class="area_sft" name="area_sft[]" value="<?php echo number_format($detail['area_sft'], 3, '.', ''); ?>" readonly></td>
                                                                <td><input type="text" autocomplete="off" step="0.01" class="unit_rate" name="unit_rate[]" oninput="check_decimal(this);" value="<?php echo number_format($detail['unit_rate'], 2, '.', ''); ?>" maxlength="10" <?php echo $edit_mode ? 'required' : 'readonly'; ?>></td>
                                                                <td><input type="text" autocomplete="off" step="0.01" class="total_amount" name="total_amount[]" value="<?php echo number_format($detail['total_amount'], 2, '.', ''); ?>" readonly></td>
                                                                <td><input type="text" autocomplete="off" class="frame" name="frame[]" oninput="check_decimal(this);" value="<?php echo number_format($detail['frame'], 3, '.', ''); ?>" maxlength="10" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                <td><input type="text" autocomplete="off" class="shutter" name="shutter[]" oninput="check_decimal(this);" value="<?php echo number_format($detail['shutter'], 3, '.', ''); ?>" maxlength="10" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                <td><input type="text" autocomplete="off" class="frame_shutter" name="frame_shutter[]" oninput="check_decimal(this);" value="<?php echo number_format($detail['frame_shutter'], 3, '.', ''); ?>" maxlength="10" <?php echo $edit_mode ? '' : 'readonly'; ?>></td>
                                                                <td><input type="text" autocomplete="off" class="total_frame_shutter_qty" name="total_frame_shutter_qty[]" value="<?php echo number_format($detail['total_frame_shutter_qty'], 3, '.', ''); ?>" readonly></td>
                                                                <td class="text-center">
                                                                    <input type="hidden" class="row_type" name="row_type[]" value="ITEM">
                                                                    <input type="hidden" class="work_order_detail_id" name="work_order_detail_id[]" value="<?php echo (int)$detail['work_order_detail_id']; ?>">
                                                                    <?php if ($edit_mode): ?><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button><?php endif; ?>
                                                                </td>
                                                            </tr>
                                                        <?php endif; ?>
                                                    <?php
                                                        $row_number++;
                                                    }
                                                    $details_stmt->close();
                                                    ?>
                                                </tbody>
                                                <tfoot>
                                                    <tr class="grand-total">
                                                        <td colspan="8" style="text-align:right !important; font-size:16px!important;"> TOTAL </td>
                                                        <td class="footer-value-cell text-end" style="font-size:10px!important;"><input type="text" autocomplete="off" id="total_qty" name="total_qty" value="<?php echo number_format($work_order['total_qty'], 2, '.', ''); ?>" readonly></td>
                                                        <td class="footer-value-cell text-end" style="font-size:10px!important;"><input type="text" autocomplete="off" step="0.001" id="total_area_sft" name="total_area_sft" value="<?php echo number_format($work_order['total_area_sft'], 3, '.', ''); ?>" readonly></td>
                                                        <td></td>
                                                        <td class="footer-value-cell text-end" style="font-size:10px!important;"><input type="text" autocomplete="off" step="0.01" id="grand_total_amount" name="grand_total_amount" value="<?php echo number_format($work_order['grand_total_amount'], 2, '.', ''); ?>" readonly></td>
                                                        <td><input type="hidden" id="total_frame" name="total_frame" value="<?php echo number_format($work_order['total_frame'], 3, '.', ''); ?>"></td>
                                                        <td><input type="hidden" id="total_shutter" name="total_shutter" value="<?php echo number_format($work_order['total_shutter'], 3, '.', ''); ?>"></td>
                                                        <td><input type="hidden" id="total_frame_shutter" name="total_frame_shutter" value="<?php echo number_format($work_order['total_frame_shutter'], 3, '.', ''); ?>"></td>
                                                        <td class="footer-value-cell text-end" style="font-size:10px!important;"><input type="text" autocomplete="off" id="grand_total_frame_shutter_qty" name="grand_total_frame_shutter_qty" value="<?php echo number_format($work_order['grand_total_frame_shutter_qty'], 3, '.', ''); ?>" readonly></td>
                                                        <td></td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                        <?php if ($edit_mode): ?>
                                            <div class="text-end mt-2 mb-2 mr-2">
                                                <button type="button" id="copyWorkDetails" class="btn btn-warning btn-copy-paste action-btn"><i class="fa-solid fa-copy"></i> Copy</button>
                                                <button type="button" id="pasteWorkDetails" class="btn btn-primary btn-copy-paste action-btn"><i class="fa-solid fa-paste"></i> Paste</button>
                                                <button type="button" id="addChargeRow" class="btn btn-charges action-btn"><i class="fa-solid fa-plus"></i> Additional Charges</button>
                                                <button type="button" id="addDiscountRow" class="btn btn-discount action-btn"><i class="fa-solid fa-minus"></i> Discount</button>
                                                <button type="button" id="addRow" class="btn btn-add action-btn"><i class="fa-solid fa-plus"></i> Add Row</button>
                                            </div>
                                        <?php endif; ?>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="card">
                                                    <div class="card-body">
                                                        <h5>Billing Terms</h5>
                                                        <table id="billingTermsTable">
                                                            <thead>
                                                                <tr>
                                                                    <th style="width: 5%;">#</th>
                                                                    <th style="width: 70%; text-align: left !important;">BILLING TERMS</th>
                                                                    <th style="width: 20%;">% OF W.O. VALUE</th>
                                                                    <th style="width: 5%;"></th>
                                                                </tr>
                                                            </thead>
                                                            <tbody id="billingRows"<?php echo $edit_mode ? ' class="billing-sortable"' : ''; ?>>
                                                                <?php
                                                                $billing_row_number = 1;
                                                                while ($billing = $billing_result->fetch_assoc()) {
                                                                    $is_billed_term = in_array((int)$billing['billing_terms_id'], $billed_billing_terms_ids, true);
                                                                    $billing_locked = $edit_mode && $is_billed_term;
                                                                ?>
                                                                    <tr class="billing-row<?php echo $is_billed_term ? ' billing-row-locked' : ''; ?>" data-billed="<?php echo $is_billed_term ? '1' : '0'; ?>">
                                                                        <td class="billing-row-number text-center"<?php echo $edit_mode ? ' title="Drag to reorder"' : ''; ?>><?php echo $billing_row_number; ?></td>
                                                                        <td>
                                                                            <select name="billing_terms[]" <?php echo $edit_mode ? 'required' : 'disabled'; ?> <?php echo $billing_locked ? 'disabled title="Already billed - cannot be changed"' : ''; ?> class="form-select form-select-sm billing-term-select" style="font-size: 14px !important;">
                                                                                <option value="">-- Select Billing Term --</option>
                                                                                <?php
                                                                                $bt_stmt = $conn->prepare("SELECT billing_terms_id, billing_term, challan_for_id FROM billing_terms_master WHERE is_active = 1");
                                                                                $bt_stmt->execute();
                                                                                $bt_result = $bt_stmt->get_result();
                                                                                while ($row = $bt_result->fetch_assoc()) {
                                                                                    $selected = $billing['billing_terms_id'] == $row['billing_terms_id'] ? 'selected' : '';
                                                                                    $cfid = (int)$row['challan_for_id'];
                                                                                    echo "<option value='{$row['billing_terms_id']}' data-challan-for-id='{$cfid}' $selected>" . htmlspecialchars($row['billing_term']) . "</option>";
                                                                                }
                                                                                $bt_stmt->close();
                                                                                ?>
                                                                            </select>
                                                                            <?php if ($billing_locked): ?>
                                                                                <input type="hidden" name="billing_terms[]" value="<?php echo (int)$billing['billing_terms_id']; ?>">
                                                                            <?php endif; ?>
                                                                        </td>
                                                                        <td><input type="text" autocomplete="off" class="billing_percentage" name="billing_percentage[]" maxlength="6" oninput="check_decimal(this);" value="<?php echo number_format($billing['wo_value_percentage'], 2, '.', ''); ?>" <?php echo $edit_mode ? 'required' : 'readonly'; ?> <?php echo $billing_locked ? 'readonly title="Already billed - % cannot be changed"' : ''; ?> style="font-size: 14px !important; text-align: center !important;"></td>
                                                                        <td class="text-center"><?php if ($edit_mode && !$billing_locked): ?><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button><?php elseif ($billing_locked): ?><i class="fa-solid fa-lock text-muted" title="Already billed - cannot be removed"></i><?php endif; ?></td>
                                                                    </tr>
                                                                <?php
                                                                    $billing_row_number++;
                                                                }
                                                                $billing_stmt->close();
                                                                ?>
                                                            </tbody>
                                                            <tfoot>
                                                                <tr class="grand-total">
                                                                    <td colspan="2" style="text-align:right !important; font-weight: bold !important;">TOTAL %</td>
                                                                    <td><input type="text" autocomplete="off" id="total_billing_percentage" name="total_billing_percentage" value="100.00" readonly style="font-size: 14px !important; text-align: center !important; font-weight: bold !important;"></td>
                                                                    <td></td>
                                                                </tr>
                                                            </tfoot>
                                                        </table>
                                                        <?php if ($edit_mode): ?>
                                                            <div class="text-end mt-2">
                                                                <button type="button" id="addBillingRow" class="btn btn-add action-btn"><i class="fa-solid fa-plus"></i> Add Row</button>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="card">
                                                    <div class="card-body">
                                                        <h5>Description on Bill</h5>
                                                        <div class="mb-3">
                                                            <select name="bill_header" id="bill_header" class="form-select form-select-sm" <?php echo $edit_mode ? '' : 'disabled'; ?>>
                                                                <option value="">Select Bill Header</option>
                                                                <?php
                                                                $bh_stmt = $conn->prepare("SELECT bill_header_id, bill_header FROM bill_header_master");
                                                                $bh_stmt->execute();
                                                                $bh_result = $bh_stmt->get_result();
                                                                while ($row = $bh_result->fetch_assoc()) {
                                                                    $selected = $work_order['bill_header_id'] == $row['bill_header_id'] ? 'selected' : '';
                                                                    echo "<option value='{$row['bill_header_id']}' $selected>" . htmlspecialchars($row['bill_header']) . "</option>";
                                                                }
                                                                $bh_stmt->close();
                                                                ?>
                                                            </select>
                                                        </div>
                                                        <div>
                                                            <label for="bill_description" class="form-label">Bill Description</label>
                                                            <textarea name="bill_description" id="bill_description" rows="4" readonly style="font-size: 13px !important; width: 100% !important;"><?php echo htmlspecialchars($work_order['bill_description'] ?? ''); ?></textarea>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="con-md-12">
                                            <label for="wonotes">W. O. Notes :</label>
                                            <textarea class="form-control form-control-sm" id="wonotes" name="wonotes" rows="1" style="font-size: 13px !important;" <?php echo $edit_mode ? '' : 'readonly'; ?>><?php echo htmlspecialchars($work_order['work_order_notes'] ?? ''); ?></textarea>
                                        </div>
                                        <div class="form-footer-actions mt-2 mb-2">
                                            <div class="grand-total-summary">
                                                <span>Total Amount (Rs.): <span class="value" id="summaryTotalAmount"><?php echo inr_format($work_order['grand_total_amount']); ?></span></span>
                                                <span>Total Items: <span class="value" id="summaryTotalItems"><?php echo $details_row_count; ?></span></span>
                                                <span>Total Area (sqft): <span class="value" id="summaryTotalArea"><?php echo number_format($work_order['total_area_sft'], 3); ?></span></span>
                                                <?php if ($edit_mode): ?>
                                                    <span id="changeStatusMsg" class="change-status-badge status-idle">No changes made</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="form-footer-buttons">
                                                <?php if ($show_back): ?>
                                                    <a href="work_order_report.php<?php echo $back_param !== '' ? '?' . htmlspecialchars($back_param) : ''; ?>" class="btn btn-secondary action-btn"><i class="fa-solid fa-arrow-left"></i> Back to Report</a>
                                                <?php endif; ?>
                                                <?php if (!$edit_mode): ?>
                                                    <button type="button" id="printWorkOrderBtn" class="btn btn-primary action-btn"><i class="fa-solid fa-print"></i> Print</button>
                                                <?php endif; ?>
                                                <?php if (!$edit_mode && can('work_order', 'delete')): ?>
                                                    <button type="button" class="btn btn-danger action-btn" id="delete_wo_btn" data-wo-no="<?php echo htmlspecialchars($work_order['work_order_no'] ?? ''); ?>"><i class="fa-regular fa-trash-can"></i> Delete</button>
                                                <?php endif; ?>
                                                <?php if (!$edit_mode): ?>
                                                    <a href="?id=<?php echo $work_order_id; ?>&edit=true<?php echo $back_param !== '' ? '&back=' . urlencode($back_param) : ''; ?><?php echo $show_back ? '&report=true' : ''; ?>" class="btn btn-warning action-btn"><i class="fa-regular fa-pen-to-square"></i> Edit</a>
                                                <?php else: ?>
                                                    <a href="?id=<?php echo $work_order_id; ?><?php echo $back_param !== '' ? '&back=' . urlencode($back_param) : ''; ?><?php echo $show_back ? '&report=true' : ''; ?>" id="cancelEditBtn" class="btn btn-secondary action-btn"><i class="fa-solid fa-xmark"></i> Cancel</a>
                                                    <button type="button" id="submitWorkOrderBtn" class="btn btn-success action-btn">Update Work Order</button>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
        </main>
        <?php include "./includes/footer.php"; ?>
        <?php include "./plugins/footer_links.php"; ?>
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script>
            function check_integer(el) {
                el.value = el.value.replace(/[^0-9]/g, '');
            }

            $(document).ready(function() {
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 5000);

                // Print - available in both view mode and edit mode
                $('#printWorkOrderBtn').on('click', function() {
                    window.open('work_order_print.php?id=<?php echo $work_order_id; ?>', '_blank');
                });

                // Delete work order
                $('#delete_wo_btn').on('click', function() {
                    var woNo = $(this).data('wo-no');
                    Swal.fire({
                        title: 'Delete this work order?',
                        html: 'This will permanently delete work order <strong>' + woNo + '</strong> and all its challans and bills. This cannot be undone.<br><br>Type the Work Order No. <strong>' + woNo + '</strong> below to confirm:',
                        icon: 'warning',
                        input: 'text',
                        inputPlaceholder: woNo,
                        showCancelButton: true,
                        reverseButtons: true,
                        confirmButtonText: 'Yes, delete permanently',
                        confirmButtonColor: '#dc3545',
                        cancelButtonText: 'Cancel',
                        preConfirm: function(value) {
                            if (value !== woNo) {
                                Swal.showValidationMessage('Work Order No. does not match. Type it exactly as shown to confirm.');
                                return false;
                            }
                            return value;
                        }
                    }).then((result) => {
                        if (!result.isConfirmed) return;
                        $.ajax({
                            url: 'delete_work_order.php',
                            type: 'POST',
                            data: {
                                work_order_id: <?php echo (int)$work_order_id; ?>,
                                confirm_wo_no: result.value
                            },
                            dataType: 'json',
                            success: function(response) {
                                if (response.success) {
                                    Swal.fire({
                                        icon: 'success',
                                        title: 'Deleted',
                                        text: response.message,
                                        timer: 1500,
                                        showConfirmButton: false
                                    }).then(() => {
                                        window.location.href = 'work_order_report.php';
                                    });
                                } else {
                                    Swal.fire({ icon: 'error', title: 'Delete failed', text: response.message });
                                }
                            },
                            error: function() {
                                Swal.fire({ icon: 'error', title: 'Delete failed', text: 'Please try again.' });
                            }
                        });
                    });
                });

                // ---------- Focus / full-screen mode (hide sidebar) ----------
                // Available in both view mode and edit mode.

                // ---------- Decimal display formatting (shared by view + edit) ----------
                function formatFixed(el, decimals) {
                    var raw = $(el).val();
                    if (raw === '' || raw === null) return;
                    var val = parseFloat(raw);
                    if (!isNaN(val)) {
                        $(el).val(val.toFixed(decimals));
                    }
                }

                <?php if ($edit_mode): ?>

                    // ---------- Modern file upload: show chosen file name ----------
                    var _billFileObjectUrl = null;
                    $('#bill_file').on('change', function() {
                        var file = this.files && this.files.length ? this.files[0] : null;
                        $('#bill_file_name').text(file ? file.name : 'No file chosen');
                        if (_billFileObjectUrl) {
                            URL.revokeObjectURL(_billFileObjectUrl);
                            _billFileObjectUrl = null;
                        }
                        if (file) {
                            _billFileObjectUrl = URL.createObjectURL(file);
                            $('#bill_file_preview').attr('href', _billFileObjectUrl).show();
                            $('#changeStatusMsg').html('<i class="fa-solid fa-circle-exclamation"></i> Unsaved changes')
                                .removeClass('status-idle').addClass('status-changed');
                        } else {
                            $('#bill_file_preview').hide().attr('href', '#');
                        }
                    });

                    $(document).on('blur', '.quantity', function() { formatFixed(this, 2); });
                    $(document).on('blur', '.unit_rate', function() { formatFixed(this, 2); });
                    $(document).on('blur', '.frame', function() { formatFixed(this, 3); });
                    $(document).on('blur', '.shutter', function() { formatFixed(this, 3); });
                    $(document).on('blur', '.frame_shutter', function() { formatFixed(this, 3); });
                    $(document).on('blur', '.billing_percentage', function() { formatFixed(this, 2); });
                    $(document).on('blur', '.charge_amount', function() { formatFixed(this, 2); });

                    $(document).on('input', 'input[name="window_no[]"]', function() {
                        var currentWindowNo = $(this).val().trim().toUpperCase();
                        var currentInput = $(this);
                        var isDuplicate = false;
                        $('input[name="window_no[]"]').each(function() {
                            if ($(this).is(currentInput)) return;
                            if ($(this).val().trim().toUpperCase() === currentWindowNo && currentWindowNo !== '') {
                                isDuplicate = true;
                                return false;
                            }
                        });
                        if (isDuplicate) {
                            alert('Window number "' + currentWindowNo + '" is already used. Please use a unique window number.');
                            currentInput.val('');
                        }
                    });

                    // Non-blocking warning if work order no already exists on another record
                    $('#work_order_no').on('blur', function() {
                        var wo_no = $(this).val().trim();
                        if (wo_no === '') {
                            $('#woNoWarning').hide();
                            return;
                        }
                        $.ajax({
                            url: '',
                            type: 'POST',
                            data: { action: 'check_wo_no', work_order_no: wo_no },
                            dataType: 'json',
                            success: function(response) {
                                $('#woNoWarning').toggle(!!response.exists);
                            }
                        });
                    });

                    $('#client_id').change(function() {
                        var client_id = $(this).val();
                        $.ajax({
                            url: 'get_sites.php',
                            type: 'POST',
                            data: {
                                client_id: client_id
                            },
                            dataType: 'json',
                            success: function(data) {
                                $('#site_id').html('<option value="">Select Site</option>');
                                $.each(data, function(index, site) {
                                    $('#site_id').append('<option value="' + site.site_id + '">' + site.site_name + '</option>');
                                });
                            }
                        });
                    });

                    function updateRowNumbers() {
                        $('.dynamic-row').each(function(index) {
                            $(this).find('.row-number').text(index + 1);
                        });
                    }

                    // ---------- Drag-to-reorder rows via the # column (matches work_order_entry.php) ----------
                    // Native HTML5 drag events; dragging only starts from .row-number (mousedown
                    // gating below) but the whole <tr> is the draggable/drop target so the row moves.
                    var draggedRow = null;

                    $('#dynamicRows').on('mousedown', '.row-number', function() {
                        $(this).closest('.dynamic-row').attr('draggable', 'true');
                    }).on('mousedown', 'td:not(.row-number)', function() {
                        // Prevent starting a drag when the user is just interacting with a field
                        $(this).closest('.dynamic-row').attr('draggable', 'false');
                    });

                    $(document).on('dragstart', '#dynamicRows .dynamic-row', function(e) {
                        draggedRow = this;
                        $(this).addClass('dragging');
                        e.originalEvent.dataTransfer.effectAllowed = 'move';
                        e.originalEvent.dataTransfer.setData('text/plain', '');
                    });

                    $(document).on('dragend', '#dynamicRows .dynamic-row', function() {
                        $(this).removeClass('dragging');
                        $('#dynamicRows .dynamic-row').removeClass('drag-over-top drag-over-bottom').attr('draggable', 'true');
                        draggedRow = null;
                    });

                    $(document).on('dragover', '#dynamicRows .dynamic-row', function(e) {
                        if (!draggedRow || this === draggedRow) return;
                        e.preventDefault();
                        e.originalEvent.dataTransfer.dropEffect = 'move';

                        var rect = this.getBoundingClientRect();
                        var isAfter = (e.originalEvent.clientY - rect.top) > (rect.height / 2);
                        $(this).removeClass('drag-over-top drag-over-bottom');
                        $(this).addClass(isAfter ? 'drag-over-bottom' : 'drag-over-top');
                    });

                    $(document).on('dragleave', '#dynamicRows .dynamic-row', function() {
                        $(this).removeClass('drag-over-top drag-over-bottom');
                    });

                    $(document).on('drop', '#dynamicRows .dynamic-row', function(e) {
                        if (!draggedRow || this === draggedRow) return;
                        e.preventDefault();

                        var rect = this.getBoundingClientRect();
                        var isAfter = (e.originalEvent.clientY - rect.top) > (rect.height / 2);
                        $(this).removeClass('drag-over-top drag-over-bottom');

                        if (isAfter) {
                            $(draggedRow).insertAfter(this);
                        } else {
                            $(draggedRow).insertBefore(this);
                        }

                        updateRowNumbers();
                        updateTotals();
                    });

                    // Captured once, up front, from the first *normal* (non-charge, non-discount)
                    // row, so a blank row template always resembles a standard item row.
                    var blankRowTemplateHtml = $('.dynamic-row').not('.additional-charge-row, .discount-row').first().prop('outerHTML');

                    function cloneBlankRow() {
                        var row = $(blankRowTemplateHtml);
                        // Clears every input/textarea in the cloned row, including the hidden
                        // work_order_detail_id field -- so a blank/pasted row always posts as
                        // "new" (empty id) rather than accidentally reusing a source row's id.
                        row.find('input, textarea').val('');
                        row.find('.area_sft, .total_amount, .total_frame_shutter_qty').prop('readonly', true);
                        row.find('.row_type').val('ITEM');
                        row.removeData('active_fs_field');
                        return row;
                    }

                    $('#addRow').click(function() {
                        var row = cloneBlankRow();
                        row.find('.row-number').text($('.dynamic-row').length + 1);
                        $('#dynamicRows').append(row);
                        updateRowNumbers();
                    });

                    // ---------- Additional Charges / Discount rows (matches work_order_entry.php) ----------
                    // isDiscount just changes the label/row class and stores total_amount as negative.
                    function buildChargeRowHtml(isDiscount) {
                        var rowType = isDiscount ? 'DISCOUNT' : 'ADDITIONAL_CHARGE';
                        var rowClass = isDiscount ? 'discount-row' : 'additional-charge-row';
                        var label = isDiscount ? 'DISCOUNT' : 'ADDITIONAL CHARGE';
                        var placeholder = isDiscount ? 'Enter discount description' : 'Enter charge description';
                        return '' +
                            '<tr class="dynamic-row ' + rowClass + '" draggable="true">' +
                                '<td class="row-number"></td>' +
                                '<td colspan="5" class="ac-label-cell">' + label +
                                    '<input type="hidden" name="window_no[]" value="">' +
                                    '<input type="hidden" class="width" name="width[]" value="0">' +
                                    '<input type="hidden" class="height" name="height[]" value="0">' +
                                    '<input type="hidden" name="location[]" value="">' +
                                '</td>' +
                                '<td><input type="text" autocomplete="off" class="description charge_description" name="description[]" placeholder="' + placeholder + '" required></td>' +
                                '<td colspan="3" class="ac-merged-cell">n/a' +
                                    '<input type="hidden" class="short_description" name="short_description[]" value="">' +
                                    '<input type="hidden" class="quantity" name="quantity[]" value="1">' +
                                    '<input type="hidden" class="area_sft" name="area_sft[]" value="0">' +
                                '</td>' +
                                '<td colspan="2">' +
                                    '<input type="text" autocomplete="off" class="charge_amount" placeholder="Amount" maxlength="12" oninput="check_decimal(this);" required>' +
                                    '<input type="hidden" class="unit_rate" name="unit_rate[]" value="0">' +
                                    '<input type="hidden" class="total_amount" name="total_amount[]" value="0">' +
                                '</td>' +
                                '<td colspan="4" class="ac-merged-cell">n/a' +
                                    '<input type="hidden" class="frame" name="frame[]" value="0">' +
                                    '<input type="hidden" class="shutter" name="shutter[]" value="0">' +
                                    '<input type="hidden" class="frame_shutter" name="frame_shutter[]" value="0">' +
                                    '<input type="hidden" class="total_frame_shutter_qty" name="total_frame_shutter_qty[]" value="0">' +
                                '</td>' +
                                '<td class="text-center">' +
                                    '<input type="hidden" class="row_type" name="row_type[]" value="' + rowType + '">' +
                                    '<input type="hidden" class="work_order_detail_id" name="work_order_detail_id[]" value="">' +
                                    '<button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>' +
                                '</td>' +
                            '</tr>';
                    }

                    $('#addChargeRow').click(function() {
                        var row = $(buildChargeRowHtml(false));
                        row.find('.row-number').text($('.dynamic-row').length + 1);
                        $('#dynamicRows').append(row);
                        updateRowNumbers();
                        updateTotals();
                    });

                    $('#addDiscountRow').click(function() {
                        var row = $(buildChargeRowHtml(true));
                        row.find('.row-number').text($('.dynamic-row').length + 1);
                        $('#dynamicRows').append(row);
                        updateRowNumbers();
                        updateTotals();
                    });

                    // Typing an amount drives unit_rate + total_amount (quantity is fixed at 1).
                    // Discount rows store the amount as negative so every total just sums normally.
                    $(document).on('input', '.charge_amount', function() {
                        var row = $(this).closest('.additional-charge-row, .discount-row');
                        var isDiscount = row.hasClass('discount-row');
                        var amount = Math.abs(parseFloat($(this).val()) || 0);
                        var signedAmount = isDiscount ? -amount : amount;
                        row.find('.unit_rate').val(signedAmount.toFixed(2));
                        row.find('.total_amount').val(signedAmount.toFixed(2));
                        updateTotals();
                    });

                    // When only one row remains, reset it to a blank row instead of blocking
                    // removal (works whether the sole row is a normal or additional-charge row).
                    $(document).on('click', '#workDetailsTable .btn-remove', function() {
                        var currentRow = $(this).closest('.dynamic-row');
                        if ($('.dynamic-row').length > 1) {
                            currentRow.remove();
                        } else {
                            currentRow.replaceWith(cloneBlankRow());
                        }
                        updateRowNumbers();
                        updateTotals();
                    });

                    $(document).on('input', '.width, .height, .quantity, .unit_rate', function() {
                        var row = $(this).closest('.dynamic-row');
                        var width_mm = parseFloat(row.find('.width').val()) || 0;
                        var height_mm = parseFloat(row.find('.height').val()) || 0;
                        var quantity = parseFloat(row.find('.quantity').val()) || 0;
                        var unit_rate = parseFloat(row.find('.unit_rate').val()) || 0;

                        var area_mm2 = width_mm * height_mm;
                        var area_sft = area_mm2 * 1.07639e-5 * quantity;
                        row.find('.area_sft').val(area_sft.toFixed(3));

                        var total_amount = quantity * unit_rate;
                        row.find('.total_amount').val(total_amount.toFixed(2));

                        updateTotals();
                    });

                    // ---------- FR / SH / FR+SH / (FR+SH)*QTY business logic (matches work order entry) ----------
                    function recalcTotalWeight(row) {
                        var quantity = parseFloat(row.find('.quantity').val()) || 0;
                        var frameShutter = parseFloat(row.find('.frame_shutter').val()) || 0;
                        row.find('.total_frame_shutter_qty').val((frameShutter * quantity).toFixed(3));
                    }

                    // Breakdown input: FR / SH typed separately -> auto-sum into FR+SH
                    $(document).on('input', '.frame, .shutter', function() {
                        var row = $(this).closest('.dynamic-row');
                        row.data('active_fs_field', 'breakdown');
                        var frame = parseFloat(row.find('.frame').val()) || 0;
                        var shutter = parseFloat(row.find('.shutter').val()) || 0;
                        row.find('.frame_shutter').val((frame + shutter).toFixed(3));
                        recalcTotalWeight(row);
                        updateTotals();
                    });

                    // Direct override: typing into FR+SH always zeroes FR and SH to avoid conflicts
                    $(document).on('input', '.frame_shutter', function() {
                        var row = $(this).closest('.dynamic-row');
                        row.data('active_fs_field', 'override');
                        row.find('.frame').val('0.000');
                        row.find('.shutter').val('0.000');
                        recalcTotalWeight(row);
                        updateTotals();
                    });

                    $(document).on('input', '.quantity', function() {
                        var row = $(this).closest('.dynamic-row');
                        recalcTotalWeight(row);
                        updateTotals();
                    });

                    $(document).on('input', '.description', function() {
                        var row = $(this).closest('.dynamic-row');
                        row.find('.short_description').val($(this).val());
                        if (this.tagName === 'TEXTAREA') {
                            autoGrowTextarea(this);
                        }
                    });

                    // Grows a description textarea to fit its content instead of hiding overflow
                    function autoGrowTextarea(el) {
                        el.style.height = '24px';
                        el.style.height = el.scrollHeight + 'px';
                    }
                    $('.description').each(function() {
                        if (this.tagName === 'TEXTAREA') autoGrowTextarea(this);
                    });

                    function updateTotals() {
                        var total_area_sft = 0,
                            total_qty = 0,
                            grand_total_amount = 0;
                        var total_frame = 0,
                            total_shutter = 0,
                            total_frame_shutter = 0,
                            grand_total_frame_shutter_qty = 0;
                        var total_items = 0;

                        $('.dynamic-row').each(function() {
                            var row_type = $(this).find('.row_type').val();
                            var is_item_row = row_type !== 'ADDITIONAL_CHARGE' && row_type !== 'DISCOUNT';

                            grand_total_amount += parseFloat($(this).find('.total_amount').val()) || 0;

                            if (is_item_row) {
                                total_items++;
                                total_area_sft += parseFloat($(this).find('.area_sft').val()) || 0;
                                total_qty += parseFloat($(this).find('.quantity').val()) || 0;
                                total_frame += parseFloat($(this).find('.frame').val()) || 0;
                                total_shutter += parseFloat($(this).find('.shutter').val()) || 0;
                                total_frame_shutter += parseFloat($(this).find('.frame_shutter').val()) || 0;
                                grand_total_frame_shutter_qty += parseFloat($(this).find('.total_frame_shutter_qty').val()) || 0;
                            }
                        });

                        $('#total_area_sft').val(total_area_sft.toFixed(3));
                        $('#total_qty').val(total_qty.toFixed(2));
                        $('#grand_total_amount').val(grand_total_amount.toFixed(2));
                        $('#total_frame').val(total_frame.toFixed(3));
                        $('#total_shutter').val(total_shutter.toFixed(3));
                        $('#total_frame_shutter').val(total_frame_shutter.toFixed(3));
                        $('#grand_total_frame_shutter_qty').val(grand_total_frame_shutter_qty.toFixed(3));

                        $('#summaryTotalAmount').text(grand_total_amount.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                        $('#summaryTotalItems').text(total_items);
                        $('#summaryTotalArea').text(total_area_sft.toFixed(3));
                    }

                    function updateBillingRowNumbers() {
                        $('.billing-row').each(function(index) {
                            $(this).find('.billing-row-number').text(index + 1);
                        });
                    }

                    // "Delivery of Aluminium Materials" (challan_for_id 3, FRAME+SHUTTER combined)
                    // and the split "Outer-Frame" (1) / "Shutter" (2) terms are alternate billing
                    // structures for the same physical materials -- picking both would double-book
                    // the value. Mirrors the server-side check in the PHP submit handler above.
                    var COMBINED_FRAME_SHUTTER_ID = 3;
                    var SPLIT_FRAME_SHUTTER_IDS = [1, 2];

                    // Prevent the same billing term being selected in more than one row,
                    // and prevent the combined/split frame-shutter terms being mixed.
                    function refreshBillingTermOptions() {
                        var selectedValues = [];
                        var selectedChallanForIds = [];
                        $('.billing-term-select').each(function() {
                            var val = $(this).val();
                            if (val) {
                                selectedValues.push(val);
                                var cfid = $(this).find('option:selected').data('challan-for-id');
                                if (cfid !== undefined) selectedChallanForIds.push(parseInt(cfid, 10));
                            }
                        });
                        var hasCombined = selectedChallanForIds.indexOf(COMBINED_FRAME_SHUTTER_ID) !== -1;
                        var hasSplit = selectedChallanForIds.some(function(id) { return SPLIT_FRAME_SHUTTER_IDS.indexOf(id) !== -1; });

                        $('.billing-term-select').each(function() {
                            var currentVal = $(this).val();
                            $(this).find('option').each(function() {
                                var optVal = $(this).val();
                                if (optVal === '') return;
                                var optCfid = parseInt($(this).data('challan-for-id'), 10);
                                var conflictsWithCombined = hasCombined && SPLIT_FRAME_SHUTTER_IDS.indexOf(optCfid) !== -1;
                                var conflictsWithSplit = hasSplit && optCfid === COMBINED_FRAME_SHUTTER_ID;
                                var isDuplicate = selectedValues.includes(optVal) && optVal !== currentVal;
                                $(this).prop('disabled', isDuplicate || conflictsWithCombined || conflictsWithSplit);
                            });
                        });
                    }

                    $('#addBillingRow').click(function() {
                        // The first row may be an already-billed (locked) row, especially once rows are
                        // dragged, so strip every lock from the copy: a new row is always a blank, open row.
                        var row = $('.billing-row').first().clone();
                        row.removeClass('billing-row-locked dragging drag-over-top drag-over-bottom')
                           .attr('data-billed', '0');
                        row.find('input[type="hidden"][name="billing_terms[]"]').remove();
                        row.find('select').prop('disabled', false).removeAttr('title');
                        row.find('select, input').val('');
                        row.find('input').prop('readonly', false).removeAttr('title');
                        row.find('td').last().html('<button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>');
                        $('#billingRows').append(row);
                        updateBillingRowNumbers();
                        refreshBillingTermOptions();
                        updateBillingTotal();
                    });

                    // When only one billing row remains, reset it to blank instead of blocking removal.
                    $(document).on('click', '#billingTermsTable .btn-remove', function() {
                        var currentRow = $(this).closest('.billing-row');
                        if ($('.billing-row').length > 1) {
                            currentRow.remove();
                        } else {
                            currentRow.find('select, input').val('');
                            currentRow.find('input').prop('readonly', false);
                        }
                        updateBillingRowNumbers();
                        refreshBillingTermOptions();
                        updateBillingTotal();
                    });

                    // ---------- Drag Billing Terms rows up / down by the # column ----------
                    // Press on a row's number and move the mouse: the row follows the pointer up or down
                    // and the numbers update as it moves; let go to drop it. Driven by plain mouse events
                    // (not the browser's drag-and-drop), so it behaves the same in every browser. The saved
                    // order is the order the rows stand in on submit.
                    var billingDragRow = null;

                    function billingDragStop() {
                        if (!billingDragRow) return;
                        billingDragRow.removeClass('dragging');
                        $('body').removeClass('billing-row-dragging');
                        billingDragRow = null;
                        updateBillingRowNumbers();
                    }

                    $('#billingRows').on('mousedown', '.billing-row-number', function(e) {
                        if (e.which !== 1) return;          // left button only
                        e.preventDefault();                 // no text selection while dragging
                        billingDragRow = $(this).closest('.billing-row');
                        billingDragRow.addClass('dragging');
                        $('body').addClass('billing-row-dragging');
                    });

                    $(document).on('mousemove', function(e) {
                        if (!billingDragRow) return;
                        if (e.buttons === 0) { billingDragStop(); return; }   // button released outside the window
                        e.preventDefault();
                        var moved = false, movedUp = false;
                        var prev = billingDragRow.prev('.billing-row');
                        while (prev.length) {               // pointer above the middle of the row above: move up
                            var rp = prev[0].getBoundingClientRect();
                            if (e.clientY >= rp.top + rp.height / 2) break;
                            billingDragRow.insertBefore(prev);
                            moved = movedUp = true;
                            prev = billingDragRow.prev('.billing-row');
                        }
                        var next = billingDragRow.next('.billing-row');
                        while (!movedUp && next.length) {   // pointer below the middle of the row below: move down
                            var rn = next[0].getBoundingClientRect();
                            if (e.clientY <= rn.top + rn.height / 2) break;
                            billingDragRow.insertAfter(next);
                            moved = true;
                            next = billingDragRow.next('.billing-row');
                        }
                        if (moved) updateBillingRowNumbers();
                    });

                    $(document).on('mouseup', billingDragStop);

                    $(document).on('change', '.billing-term-select', function() {
                        refreshBillingTermOptions();
                    });

                    // Cap billing % so the running total can never exceed 100.00%
                    $(document).on('input', '.billing_percentage', function() {
                        var currentField = $(this);
                        var total = 0;
                        $('.billing_percentage').each(function() {
                            total += parseFloat($(this).val()) || 0;
                        });
                        if (total > 100) {
                            var currentVal = parseFloat(currentField.val()) || 0;
                            var overBy = total - 100;
                            var corrected = currentVal - overBy;
                            if (corrected < 0) corrected = 0;
                            currentField.val(corrected.toFixed(2));
                        }
                        updateBillingTotal();
                    });

                    function updateBillingTotal() {
                        var total_percentage = 0;
                        $('.billing_percentage').each(function() {
                            total_percentage += parseFloat($(this).val()) || 0;
                        });
                        var rounded = Math.round(total_percentage * 100) / 100;
                        $('#total_billing_percentage').val(rounded.toFixed(2));
                        var isComplete = Math.abs(rounded - 100) < 0.001;
                        $('#submitWorkOrderBtn').prop('disabled', !isComplete);
                        $('#addBillingRow').prop('disabled', isComplete);
                    }

                    // ---------- Copy / Paste work order detail rows (matches work order entry) ----------
                    var WOD_CLIPBOARD_TYPE = 'work_order_details_rows';

                    function collectRowData(row) {
                        var isCharge = row.hasClass('additional-charge-row') || row.hasClass('discount-row');
                        if (isCharge) {
                            return {
                                row_type: row.hasClass('discount-row') ? 'DISCOUNT' : 'ADDITIONAL_CHARGE',
                                description: row.find('.charge_description').val() || '',
                                charge_amount: row.find('.charge_amount').val() || ''
                            };
                        }
                        return {
                            row_type: 'ITEM',
                            window_no: row.find('input[name="window_no[]"]').val() || '',
                            width: row.find('.width').val() || '',
                            height: row.find('.height').val() || '',
                            location: row.find('.location').val() || '',
                            description: row.find('.description').val() || '',
                            short_description: row.find('.short_description').val() || '',
                            quantity: row.find('.quantity').val() || '',
                            unit_rate: row.find('.unit_rate').val() || '',
                            frame: row.find('.frame').val() || '',
                            shutter: row.find('.shutter').val() || '',
                            frame_shutter: row.find('.frame_shutter').val() || '',
                            active_fs_field: row.data('active_fs_field') || null
                        };
                    }

                    function addRowFromData(data, existingWindowNos) {
                        if (data.row_type === 'ADDITIONAL_CHARGE' || data.row_type === 'DISCOUNT') {
                            var chargeRow = $(buildChargeRowHtml(data.row_type === 'DISCOUNT'));
                            chargeRow.find('.charge_description').val(data.description || '');
                            chargeRow.find('.charge_amount').val(data.charge_amount || '');
                            chargeRow.find('.unit_rate').val(data.charge_amount || '0');
                            chargeRow.find('.total_amount').val(data.charge_amount || '0');
                            chargeRow.find('.row-number').text($('.dynamic-row').length + 1);
                            $('#dynamicRows').append(chargeRow);
                            return true;
                        }

                        var wn = (data.window_no || '').trim().toUpperCase();
                        if (wn && existingWindowNos.indexOf(wn) !== -1) {
                            return false;
                        }
                        if (wn) existingWindowNos.push(wn);

                        // Pasted rows are always brand new rows (blank work_order_detail_id via
                        // cloneBlankRow()) -- never reused from wherever they were copied from.
                        var row = cloneBlankRow();
                        row.find('input[name="window_no[]"]').val(data.window_no || '');
                        row.find('.width').val(data.width || '');
                        row.find('.height').val(data.height || '');
                        row.find('.location').val(data.location || '');
                        row.find('.description').val(data.description || '');
                        autoGrowTextarea(row.find('.description').get(0));
                        row.find('.short_description').val(data.short_description || (data.description || ''));
                        row.find('.quantity').val(data.quantity || '');
                        row.find('.unit_rate').val(data.unit_rate || '');
                        row.find('.frame').val(data.frame || '');
                        row.find('.shutter').val(data.shutter || '');
                        row.find('.frame_shutter').val(data.frame_shutter || '');
                        row.find('.row-number').text($('.dynamic-row').length + 1);
                        $('#dynamicRows').append(row);

                        var width_mm = parseFloat(data.width) || 0;
                        var height_mm = parseFloat(data.height) || 0;
                        var quantity = parseFloat(data.quantity) || 0;
                        var unit_rate = parseFloat(data.unit_rate) || 0;
                        row.find('.area_sft').val((width_mm * height_mm * 1.07639e-5 * quantity).toFixed(3));
                        row.find('.total_amount').val((quantity * unit_rate).toFixed(2));

                        if (data.active_fs_field === 'breakdown') {
                            row.data('active_fs_field', 'breakdown');
                        } else if (data.frame_shutter) {
                            row.data('active_fs_field', 'override');
                        }
                        var frameShutterVal = parseFloat(data.frame_shutter) || 0;
                        row.find('.total_frame_shutter_qty').val((frameShutterVal * quantity).toFixed(3));

                        return true;
                    }

                    $('#copyWorkDetails').click(function() {
                        var rows = [];
                        $('.dynamic-row').each(function() {
                            rows.push(collectRowData($(this)));
                        });
                        var payload = JSON.stringify({ type: WOD_CLIPBOARD_TYPE, rows: rows });

                        if (!navigator.clipboard || !navigator.clipboard.writeText) {
                            alert('Clipboard access is not available in this browser.');
                            return;
                        }
                        navigator.clipboard.writeText(payload).then(function() {
                            Swal.fire({
                                icon: 'success',
                                title: 'Copied',
                                text: rows.length + ' row(s) copied to clipboard.',
                                timer: 1500,
                                showConfirmButton: false
                            });
                        }).catch(function() {
                            alert('Could not copy to clipboard. Please check browser permissions.');
                        });
                    });

                    $('#pasteWorkDetails').click(function() {
                        if (!navigator.clipboard || !navigator.clipboard.readText) {
                            alert('Clipboard access is not available in this browser.');
                            return;
                        }
                        navigator.clipboard.readText().then(function(text) {
                            var payload;
                            try {
                                payload = JSON.parse(text);
                            } catch (e) {
                                Swal.fire('Invalid Data', 'Clipboard does not contain valid work order row data.', 'error');
                                return;
                            }
                            if (!payload || payload.type !== WOD_CLIPBOARD_TYPE || !Array.isArray(payload.rows)) {
                                Swal.fire('Invalid Data', 'Clipboard does not contain valid work order row data.', 'error');
                                return;
                            }

                            var existingWindowNos = [];
                            $('input[name="window_no[]"]').each(function() {
                                var v = $(this).val().trim().toUpperCase();
                                if (v) existingWindowNos.push(v);
                            });

                            var added = 0, skipped = 0;
                            payload.rows.forEach(function(data) {
                                if (addRowFromData(data, existingWindowNos)) {
                                    added++;
                                } else {
                                    skipped++;
                                }
                            });

                            updateRowNumbers();
                            updateTotals();

                            Swal.fire({
                                icon: 'success',
                                title: 'Pasted',
                                text: added + ' row(s) added' + (skipped ? ', ' + skipped + ' skipped (duplicate window no).' : '.'),
                                timer: 2200,
                                showConfirmButton: false
                            });
                        }).catch(function() {
                            alert('Could not read from clipboard. Please check browser permissions.');
                        });
                    });

                    updateRowNumbers();
                    updateTotals();
                    updateBillingRowNumbers();
                    refreshBillingTermOptions();
                    updateBillingTotal();

                    // ---------- Change tracking: badge now lives in the fixed footer row ----------
                    var initialFormState = $('#workOrderForm').serialize();

                    function checkFormChanges() {
                        var currentState = $('#workOrderForm').serialize();
                        var $badge = $('#changeStatusMsg');
                        if (currentState !== initialFormState) {
                            $badge.html('<i class="fa-solid fa-circle-exclamation"></i> Unsaved changes')
                                  .removeClass('status-idle').addClass('status-changed');
                        } else {
                            $badge.html('No changes made')
                                  .removeClass('status-changed').addClass('status-idle');
                        }
                    }
                    $(document).on('input change', '#workOrderForm input, #workOrderForm select, #workOrderForm textarea', function() {
                        checkFormChanges();
                    });
                    checkFormChanges();

                    function hasUnsavedChanges() {
                        return $('#workOrderForm').serialize() !== initialFormState;
                    }

                    // ---------- Cancel: confirm discard only if something actually changed ----------
                    $('#cancelEditBtn').on('click', function(e) {
                        if (!hasUnsavedChanges()) {
                            return; // nothing changed, let the link navigate normally
                        }
                        e.preventDefault();
                        var href = $(this).attr('href');
                        Swal.fire({
                            title: 'Discard changes?',
                            text: 'You have unsaved changes on this work order. Are you sure you want to discard them?',
                            icon: 'warning',
                            showCancelButton: true,
                            reverseButtons: true,
                            confirmButtonText: 'Yes, discard',
                            cancelButtonText: 'Keep editing',
                            confirmButtonColor: '#dc3545'
                        }).then((result) => {
                            if (result.isConfirmed) {
                                window.location.href = href;
                            }
                        });
                    });

                    // ---------- Update confirmation: click Update Work Order -> confirm -> submits immediately ----------
                    $('#submitWorkOrderBtn').on('click', function() {
                        var formEl = document.getElementById('workOrderForm');

                        if (!formEl.reportValidity()) {
                            return;
                        }

                        Swal.fire({
                            title: 'Update this work order?',
                            text: 'Please confirm the details are correct before updating.',
                            icon: 'question',
                            showCancelButton: true,
                            reverseButtons: true,
                            confirmButtonColor: "#357ddc",
                            confirmButtonText: 'Yes, update',
                            cancelButtonText: 'Cancel'
                        }).then((result) => {
                            if (result.isConfirmed) {
                                if (!$(formEl).find('input[name="submit"]').length) {
                                    $('<input>').attr({ type: 'hidden', name: 'submit', value: '1' }).appendTo(formEl);
                                }
                                HTMLFormElement.prototype.submit.call(formEl);
                            }
                        });
                    });

                    $('#bill_header').change(function() {
                        var bill_header_id = $(this).val();
                        if (bill_header_id) {
                            $.ajax({
                                url: 'get_bill_description.php',
                                type: 'POST',
                                data: {
                                    bill_header_id: bill_header_id
                                },
                                dataType: 'json',
                                success: function(data) {
                                    $('#bill_description').val(data.description || '');
                                }
                            });
                        } else {
                            $('#bill_description').val('');
                        }
                    });
                <?php endif; ?>
            });
        </script>
    </div>
</body>

</html>