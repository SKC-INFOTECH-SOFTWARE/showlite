<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Lightweight AJAX check: does this work order number already exist? (non-blocking warning only)
if (isset($_POST['action']) && $_POST['action'] === 'check_wo_no') {
    header('Content-Type: application/json');
    $wo_no = trim($_POST['work_order_no'] ?? '');
    $exists = false;
    if ($wo_no !== '') {
        $stmt = $conn->prepare("SELECT work_order_id FROM work_orders WHERE work_order_no = ?");
        $stmt->bind_param("s", $wo_no);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
    }
    echo json_encode(['exists' => $exists]);
    exit();
}

$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}
if (isset($_POST['submit'])) {
    try {
        $conn->begin_transaction();

        // NOTE: htmlspecialchars() intentionally removed from here.
        // Parameterized queries (bind_param) already protect against SQL injection.
        // Escaping belongs at OUTPUT/render time, not at input/storage time —
        // encoding here was corrupting stored data (e.g. O'Brien -> O&#039;Brien).
        $work_order_no = trim($_POST['work_order_no']);
        $revised_work_order_no1 = trim($_POST['revised_work_order_no_1']);
        $revised_work_order_no2 = trim($_POST['revised_work_order_no_2']);
        $work_order_date = $_POST['work_order_date'];
        $revised_work_order_date = !empty($_POST['revised_work_order_date']) ? $_POST['revised_work_order_date'] : null;
        $revised_work_order_date2 = !empty($_POST['revised_work_order_date2']) ? $_POST['revised_work_order_date2'] : null;
        $client_id = (int)$_POST['client_id'];
        $site_id = (int)$_POST['site_id'];
        $total_area_sft = (float)$_POST['total_area_sft'];
        $total_qty = (int)$_POST['total_qty'];
        $grand_total_amount = (float)$_POST['grand_total_amount'];
        $total_frame = (float)$_POST['total_frame'];
        $total_shutter = (float)$_POST['total_shutter'];
        $total_frame_shutter = (float)$_POST['total_frame_shutter'];
        $grand_total_frame_shutter_qty = (float)$_POST['grand_total_frame_shutter_qty'];
        $bill_header_id = !empty($_POST['bill_header']) ? (int)$_POST['bill_header'] : null;
        $work_order_notes = trim($_POST['wonotes']);
        $w_o_copy_file = null;

        if (!empty($_FILES['bill_file']['name'])) {
            $target_dir = "Uploads/bill_files/";

            if (!is_dir($target_dir)) {
                if (!mkdir($target_dir, 0755, true)) {
                    throw new Exception("Failed to create upload directory.");
                }
            }

            $original_filename = $_FILES['bill_file']['name'];
            $file_extension = strtolower(pathinfo($original_filename, PATHINFO_EXTENSION));
            $file_basename = pathinfo($original_filename, PATHINFO_FILENAME);

            // Server-side allow-list validation (client-side accept="" is trivially bypassed)
            $allowed_extensions = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
            if (!in_array($file_extension, $allowed_extensions, true)) {
                throw new Exception("Invalid file type. Allowed types: " . implode(', ', $allowed_extensions));
            }

            // Server-side max file size check (5 MB)
            $max_file_size = 5 * 1024 * 1024;
            if ($_FILES['bill_file']['size'] > $max_file_size) {
                throw new Exception("File is too large. Maximum allowed size is 5 MB.");
            }

            // Sanitize filename base
            $file_basename = preg_replace("/[^a-zA-Z0-9_-]/", "", $file_basename);

            // Final file name with timestamp to avoid overwrites
            $file_name = time() . '_' . $file_basename . '.' . $file_extension;
            $target_file = $target_dir . $file_name;

            if ($_FILES['bill_file']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("File upload error: " . $_FILES['bill_file']['error']);
            }

            if (!move_uploaded_file($_FILES['bill_file']['tmp_name'], $target_file)) {
                throw new Exception("Failed to upload file.");
            }

            // Store the file name in database
            $w_o_copy_file = $file_name;
        }

        // INSERT WORK ORDER
        $stmt = $conn->prepare("
            INSERT INTO work_orders (
                work_order_no, revised_work_order_no1, revised_work_order_no2, work_order_date,
                revised_work_order_date, revised_work_order_date2, client_id, site_id, total_area_sft, total_qty,
                grand_total_amount, total_frame, total_shutter, total_frame_shutter,
                grand_total_frame_shutter_qty, w_o_copy_file, bill_header_id, work_order_notes,
                created_at, updated_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()
            )");

        $params = [
            'work_order_no' => $work_order_no,
            'revised_work_order_no1' => $revised_work_order_no1,
            'revised_work_order_no2' => $revised_work_order_no2,
            'work_order_date' => $work_order_date,
            'revised_work_order_date' => $revised_work_order_date,
            'revised_work_order_date2' => $revised_work_order_date2,
            'client_id' => $client_id,
            'site_id' => $site_id,
            'total_area_sft' => $total_area_sft,
            'total_qty' => $total_qty,
            'grand_total_amount' => $grand_total_amount,
            'total_frame' => $total_frame,
            'total_shutter' => $total_shutter,
            'total_frame_shutter' => $total_frame_shutter,
            'grand_total_frame_shutter_qty' => $grand_total_frame_shutter_qty,
            'w_o_copy_file' => $w_o_copy_file,
            'bill_header_id' => $bill_header_id,
            'work_order_notes' => $work_order_notes
        ];

        // NOTE: revised_work_order_date2 was previously read from POST but never bound/inserted.
        // Fixed: type string now includes it ("ssssss...") and it is bound below.
        $stmt->bind_param(
            "ssssssiidddddddsis",
            $params['work_order_no'],
            $params['revised_work_order_no1'],
            $params['revised_work_order_no2'],
            $params['work_order_date'],
            $params['revised_work_order_date'],
            $params['revised_work_order_date2'],
            $params['client_id'],
            $params['site_id'],
            $params['total_area_sft'],
            $params['total_qty'],
            $params['grand_total_amount'],
            $params['total_frame'],
            $params['total_shutter'],
            $params['total_frame_shutter'],
            $params['grand_total_frame_shutter_qty'],
            $params['w_o_copy_file'],
            $params['bill_header_id'],
            $params['work_order_notes']
        );
        $stmt->execute();

        $work_order_id = $conn->insert_id;

        // =====================================================================
        // Billing terms drive which challan stages (challan_for_id) are actually
        // in scope for this work order. A track with no matching billing term has
        // no contracted obligation, so it must not be seeded with pending qty and
        // must not be selectable on the challan entry pages (see get_track_column()
        // / get_active_challan_stages() in config/challan_functions.php). Computed
        // here (from posted data, before billing_terms rows are inserted below) so
        // the work_order_details loop right after can use it to seed pending qty.
        // =====================================================================
        $posted_billing_term_ids = array_map('intval', $_POST['billing_terms'] ?? []);
        $posted_billing_term_ids = array_values(array_unique(array_filter($posted_billing_term_ids)));

        if (empty($posted_billing_term_ids)) {
            throw new Exception("Add at least one billing term before saving work order line items.");
        }

        $stage_placeholders = implode(',', array_fill(0, count($posted_billing_term_ids), '?'));
        $stage_types = str_repeat('i', count($posted_billing_term_ids));
        $stmt_stages = $conn->prepare("SELECT DISTINCT challan_for_id FROM billing_terms_master WHERE billing_terms_id IN ($stage_placeholders) AND challan_for_id IS NOT NULL");
        $stmt_stages->bind_param($stage_types, ...$posted_billing_term_ids);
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

        // INSERT WORK ORDER DETAILS
        $stmt_details = $conn->prepare("
            INSERT INTO work_order_details (
                work_order_id, window_no, width, height, location, description, short_description,
                area_sft, quantity, unit_rate, total_amount, frame, shutter, frame_shutter,
                total_frame_shutter_qty, row_type, display_order
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
            )");

        // Every newly created row is version 1 of its own lineage (matches the convention
        // used by work_order_details.php's edit/versioning logic, and the one-time backfill
        // that set parent_detail_id = work_order_detail_id for pre-existing rows). Without
        // this, parent_detail_id would default to NULL and the edit page's dispatched-quantity
        // floor check would never find this row's challan history.
        $stmt_set_parent = $conn->prepare("UPDATE work_order_details SET parent_detail_id = ? WHERE work_order_detail_id = ?");

        // row_type[] distinguishes normal window/item rows from "Additional Charges"/"Discount"
        // rows added via the [+ Additional Charges] / [- Discount] buttons. Defaults to 'ITEM'
        // if not posted (keeps this backward compatible with any old form submission that
        // predates the feature).
        $row_types = $_POST['row_type'] ?? [];
        $non_item_row_types = ['ADDITIONAL_CHARGE', 'DISCOUNT'];

        foreach ($_POST['window_no'] as $index => $window_no) {
            $row_type = isset($row_types[$index]) && in_array($row_types[$index], $non_item_row_types, true)
                ? $row_types[$index]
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
            $total_amount = (float)$_POST['total_amount'][$index];
            $frame = (float)$_POST['frame'][$index];
            $shutter = (float)$_POST['shutter'][$index];
            $frame_shutter = (float)$_POST['frame_shutter'][$index];
            $total_frame_shutter_qty = (float)$_POST['total_frame_shutter_qty'][$index];

            // Additional-charge/discount rows only ever collect description + amount from the
            // user; enforce the rest server-side regardless of what the (hidden/disabled)
            // client fields say. Discount amounts are stored negative so every total/report
            // that sums total_amount keeps working unchanged.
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

            $details_params = [
                'work_order_id' => $work_order_id,
                'window_no' => $window_no,
                'width' => $width,
                'height' => $height,
                'location' => $location,
                'description' => $description,
                'short_description' => $short_description,
                'area_sft' => $area_sft,
                'quantity' => $quantity,
                'unit_rate' => $unit_rate,
                'total_amount' => $total_amount,
                'frame' => $frame,
                'shutter' => $shutter,
                'frame_shutter' => $frame_shutter,
                'total_frame_shutter_qty' => $total_frame_shutter_qty,
                'row_type' => $row_type,
                'display_order' => ($index + 1) * 10
            ];

            $stmt_details->bind_param(
                "isiisssdiddddddsi",
                $details_params['work_order_id'],
                $details_params['window_no'],
                $details_params['width'],
                $details_params['height'],
                $details_params['location'],
                $details_params['description'],
                $details_params['short_description'],
                $details_params['area_sft'],
                $details_params['quantity'],
                $details_params['unit_rate'],
                $details_params['total_amount'],
                $details_params['frame'],
                $details_params['shutter'],
                $details_params['frame_shutter'],
                $details_params['total_frame_shutter_qty'],
                $details_params['row_type'],
                $details_params['display_order']
            );
            $stmt_details->execute();

            $new_detail_id = $conn->insert_id;
            $stmt_set_parent->bind_param("ii", $new_detail_id, $new_detail_id);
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
                    $new_detail_id
                );
                $stmt_init_tracking->execute();
                $stmt_init_tracking->close();
            }
        }

        // Server-side check that billing percentages sum to 100 before insert
        // (client already disables the submit button unless this is true, but that
        // can be bypassed by posting directly, so it must also be enforced here)
        $billing_percentage_total = 0.0;
        foreach ($_POST['billing_percentage'] as $pct) {
            $billing_percentage_total += (float)$pct;
        }
        if (abs($billing_percentage_total - 100) > 0.01) {
            throw new Exception("Billing terms percentages must total 100%. Current total: " . number_format($billing_percentage_total, 2) . "%.");
        }

        // INSERT BILLING TERMS
        $stmt_billing = $conn->prepare("
            INSERT INTO work_order_billing_terms (
                billing_terms_id, work_order_id, wo_value_percentage, display_order
            ) VALUES (
                ?, ?, ?, ?
            )");

        // Rows arrive in the order they stand on screen (they can be dragged by the # column),
        // and that order is what display_order keeps.
        $billing_display_order = 0;
        foreach ($_POST['billing_terms'] as $index => $billing_terms_id) {
            $billing_terms_id = (int)$_POST['billing_terms'][$index];
            $wo_value_percentage = (float)$_POST['billing_percentage'][$index];
            $billing_display_order++;

            $billing_params = [
                'billing_terms_id' => $billing_terms_id,
                'work_order_id' => $work_order_id,
                'wo_value_percentage' => $wo_value_percentage,
                'display_order' => $billing_display_order
            ];

            $stmt_billing->bind_param(
                "iidi",
                $billing_params['billing_terms_id'],
                $billing_params['work_order_id'],
                $billing_params['wo_value_percentage'],
                $billing_params['display_order']
            );
            $stmt_billing->execute();
        }

        $conn->commit();
        $_SESSION['alert_message'] = "Work order created successfully.";
        $_SESSION['alert_type'] = "success";
        header("Location: work_order_details.php?id=" . $work_order_id);
        exit;

    } catch (mysqli_sql_exception $e) {
        app_log_exception($e);
        $conn->rollback();
        // Friendly message for duplicate work_order_no (UNIQUE KEY constraint)
        if ($e->getCode() == 1062) {
            $_SESSION['alert_message'] = "This work order number already exists. Please use a different number.";
        } else {
            $_SESSION['alert_message'] = "Database error occurred while saving the work order.";
        }
        $_SESSION['alert_type'] = "danger";
        $_SESSION['old_input'] = $_POST;
        header("Location: work_order_entry.php");
        exit;
    } catch (Exception $e) {
        app_log_exception($e);
        $conn->rollback();
        $_SESSION['alert_message'] = "Error: " . htmlspecialchars($e->getMessage());
        $_SESSION['alert_type'] = "danger";
        $_SESSION['old_input'] = $_POST;
        header("Location: work_order_entry.php");
        exit;
    } finally {
        if (isset($stmt)) $stmt->close();
        if (isset($stmt_details)) $stmt_details->close();
        if (isset($stmt_set_parent)) $stmt_set_parent->close();
        if (isset($stmt_billing)) $stmt_billing->close();
    }
}

// Restore old input after a failed submission (used to repopulate the form below)
$old_input = null;
if (isset($_SESSION['old_input'])) {
    $old_input = $_SESSION['old_input'];
    unset($_SESSION['old_input']);
}

// Auto-generate the next placeholder work order number (VERBAL-x) when the form
// is shown fresh (not repopulating after a failed submission). VERBAL-x is used
// when the client hasn't provided an official work order number yet; once they
// do, the user overwrites this value (here or on work_order_details.php) with
// the real number. Next number = max existing VERBAL-x suffix + 1 (1 if none exist).
$auto_work_order_no = '';
if ($old_input === null) {
    $result = $conn->query("
        SELECT MAX(CAST(SUBSTRING(work_order_no, 8) AS UNSIGNED)) AS max_n
        FROM work_orders
        WHERE work_order_no REGEXP '^VERBAL-[0-9]+$'
    ");
    $max_n = 0;
    if ($result && ($row = $result->fetch_assoc()) && $row['max_n'] !== null) {
        $max_n = (int)$row['max_n'];
    }
    $auto_work_order_no = 'VERBAL-' . ($max_n + 1);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Work Order Entry</title>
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
        #workDetailsTable tbody td:nth-child(9)  { text-align: right  !important; }
        /* Description & Short Description headers left-aligned (overrides the generic centered th rule) */
        #workDetailsTable thead tr:nth-child(2) th:nth-child(7),
        #workDetailsTable thead tr:nth-child(2) th:nth-child(8) {
            text-align: left !important;
        }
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
        #workDetailsTable td input:focus,
        #workDetailsTable td select:focus,
        #workDetailsTable td textarea:focus {
            border-color: #507596 !important;
            box-shadow: 0 0 0 2px rgba(80, 117, 150, 0.25) !important;
        }
        #workDetailsTable td input[readonly],
        #workDetailsTable td textarea[readonly] {
            background-color: #eef1f4 !important;
            border-color: #dfe3e8 !important;
        }
        tbody tr:nth-child(even) { background-color: rgba(0, 0, 0, 0.05) !important; }
        tbody tr:hover { background-color: rgba(0, 0, 0, 0.1) !important; }

        /* Row drag-to-reorder via the # column */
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
        /* Billing Terms rows: drag up / down by the # column (hand cursor on the number) */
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
        .grand-total {
            font-weight: bold !important;
            background-color: #507596 !important;
            color: white !important;
        }
        /* Small in-row remove buttons (Work Order Details + Billing Terms rows) */
        /* FIX 1: trash-icon column stays plain white regardless of row striping;
           button itself is icon-only, no border/box. */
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
        /* Main action buttons: Save, Print, Add Row */
        .action-btn {
            font-size: 15px !important;
            padding: 9px 22px !important;
            border: none !important;
            border-radius: 5px !important;
            cursor: pointer !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
        }
        .btn-add.action-btn {
            padding: 8px 18px !important;
            font-size: 14px !important;
        }
        .btn-copy-paste.action-btn {
            padding: 8px 18px !important;
            font-size: 14px !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
        }
        /* FIX 3: footer bar is now position:fixed so it never has to be scrolled to.
           left offset matches the AdminLTE sidebar width; adjust if your sidebar differs. */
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
        }
        .form-footer-buttons .action-btn {
            font-size: 16px !important;
            padding: 11px 26px !important;
        }
        .grand-total-summary {
            display: flex;
            gap: 26px;
            font-size: 16px !important;
            font-weight: 700;
            background-color: #f1f3f5;
            padding: 10px 18px;
            border-radius: 5px;
            border: 1px solid #dfe3e8;
        }
        .grand-total-summary span.value {
            color: #507596;
            font-weight: 800;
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
        .form-label { font-size: 14px !important; margin-bottom: 1px !important; font-weight: 700 !important; }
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
        input[readonly], textarea[readonly] {
            background-color: #e9ecef !important;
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
        /* Work Order Details grand-total row */
        #workDetailsTable tfoot tr.grand-total td {
            /* padding: 9px 6px !important; */
        }
        /* "TOTAL" label only: bigger + bolder */
        #workDetailsTable tfoot tr.grand-total td[colspan="8"] {
            /* font-size: 16px !important;
            font-weight: 800 !important; */
        }
        /* Number cells: bold, sized to actually fill the fixed-width footer boxes
           (previously undersized/cramped compared to the input row above it). */
        #workDetailsTable tfoot tr.grand-total input {
            font-size: 15px !important;
            font-weight: 700 !important;
            height: 32px !important;
            /* padding: 2px 4px !important; */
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
            font-weight: 700;
            font-size: 16px !important;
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
        #woNoWarning {
            font-size: 12.5px;
            color: #c82333;
            display: none;
            padding: 1px 3px;
        }
        .btn-add.action-btn:disabled {
            background-color: #9ec9ab !important;
            color: #eee !important;
            cursor: not-allowed !important;
            box-shadow: none !important;
        }
        /* Focus / full-screen mode: hides the sidebar so the work order table gets full width */
        body.wo-full-screen .app-sidebar {
            display: none !important;
        }
        body.wo-full-screen .app-main {
            margin-left: 0 !important;
        }
        body.wo-full-screen .app-header {
            margin-left: 0 !important;
        }

        /* ---------- Additional Charges row ---------- */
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
        /* Merged filler cells on an additional-charge/discount row: read-only look, no borders between them */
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

        /* ---------- Discount row (reuses additional-charge-row styling, purple -> red) ---------- */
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

        /* Description column: wrap long text and let the textarea grow instead of hiding overflow */
        #workDetailsTable td textarea.description {
            white-space: pre-wrap !important;
            word-break: break-word !important;
            line-height: 1.3 !important;
            padding: 2px 4px !important;
        }

        /* FIX 2: modern icon-only file upload, replacing native "Choose File" input */
        .file-upload-modern {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .file-upload-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background-color: #507596;
            color: #fff !important;
            cursor: pointer;
            font-size: 15px;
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
                                    <form id="workOrderForm" method="POST" action="" class="bg-secondary-subtle p-1" enctype="multipart/form-data" autocomplete="off">

                                        <!-- Header info in tabular label:input layout -->
                                        <table class="header-info-table mb-2">
                                            <tbody>
                                                <tr>
                                                    <td class="label-cell">Work Order No <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <input type="text" autocomplete="off" class="form-control form-control-sm" id="work_order_no" name="work_order_no" value="<?php echo isset($old_input['work_order_no']) ? htmlspecialchars($old_input['work_order_no']) : htmlspecialchars($auto_work_order_no); ?>" required>
                                                        <div id="woNoWarning">This work order number already exists.</div>
                                                    </td>
                                                    <td class="label-cell">Revised W. O. No</td>
                                                    <td class="input-cell"><input type="text" autocomplete="off" class="form-control form-control-sm" id="revised_work_order_no_1" name="revised_work_order_no_1" value="<?php echo isset($old_input['revised_work_order_no_1']) ? htmlspecialchars($old_input['revised_work_order_no_1']) : ''; ?>"></td>
                                                    <td class="label-cell">Revised W. O. No</td>
                                                    <td class="input-cell"><input type="text" autocomplete="off" class="form-control form-control-sm" id="revised_work_order_no_2" name="revised_work_order_no_2" value="<?php echo isset($old_input['revised_work_order_no_2']) ? htmlspecialchars($old_input['revised_work_order_no_2']) : ''; ?>"></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Work Order Date <span class="text-danger">*</span></td>
                                                    <td class="input-cell"><input type="date" autocomplete="off" class="form-control form-control-sm text-start" id="work_order_date" name="work_order_date" value="<?php echo isset($old_input['work_order_date']) ? htmlspecialchars($old_input['work_order_date']) : date('Y-m-d'); ?>" required></td>
                                                    <td class="label-cell">Revised W. O. Date</td>
                                                    <td class="input-cell"><input type="date" autocomplete="off" class="form-control form-control-sm text-start" id="revised_work_order_date" name="revised_work_order_date" value="<?php echo isset($old_input['revised_work_order_date']) ? htmlspecialchars($old_input['revised_work_order_date']) : ''; ?>"></td>
                                                    <td class="label-cell">Revised W. O. Date</td>
                                                    <td class="input-cell"><input type="date" autocomplete="off" class="form-control form-control-sm text-start" id="revised_work_order_date2" name="revised_work_order_date2" value="<?php echo isset($old_input['revised_work_order_date2']) ? htmlspecialchars($old_input['revised_work_order_date2']) : ''; ?>"></td>
                                                </tr>
                                                <tr>
                                                    <td class="label-cell">Client <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="client_id" name="client_id" required style="width: 100%;">
                                                            <option value="">Select Client</option>
                                                            <?php
                                                            // FIX 4: only show active clients
                                                            $stmt = $conn->prepare("SELECT * FROM client_master WHERE is_active = 1");
                                                            $stmt->execute();
                                                            $result = $stmt->get_result();
                                                            $selected_client_id = isset($old_input['client_id']) ? (int)$old_input['client_id'] : null;
                                                            while ($row = $result->fetch_assoc()) {
                                                                $selected = ($selected_client_id !== null && $selected_client_id === (int)$row['client_id']) ? ' selected' : '';
                                                                echo "<option value='" . htmlspecialchars($row['client_id']) . "'" . $selected . ">" . htmlspecialchars($row['name']) . "</option>";
                                                            }
                                                            $stmt->close();
                                                            ?>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Site <span class="text-danger">*</span></td>
                                                    <td class="input-cell">
                                                        <select class="form-select form-select-sm" id="site_id" name="site_id" required style="width: 100%;">
                                                            <option value="">Select Site</option>
                                                        </select>
                                                    </td>
                                                    <td class="label-cell">Upload File :</td>
                                                    <td class="input-cell">
                                                        <div class="file-upload-modern">
                                                            <input type="file" id="bill_file" name="bill_file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" hidden>
                                                            <label for="bill_file" class="file-upload-btn" title="Upload File">
                                                                <i class="fa-solid fa-cloud-arrow-up"></i>
                                                            </label>
                                                            <span id="bill_file_name" class="file-upload-name">No file chosen</span>
                                                            <a id="bill_file_preview" href="#" target="_blank" rel="noopener" title="Preview selected file" style="display:none; font-size:16px; color:#1f6feb; text-decoration:none;"><i class="fa-solid fa-eye"></i></a>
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
                                                        <td colspan="4" class="text-center" style="font-weight: bold !important;">
                                                            WEIGHT DETAILS (KG.)
                                                        </td>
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
                                                    <tr class="dynamic-row" draggable="true">
                                                        <td class="row-number" title="Drag to reorder">1</td>
                                                        <td><input type="text" autocomplete="off" name="window_no[]" maxlength="10" required></td>
                                                        <td><input type="text" autocomplete="off" class="width" name="width[]" maxlength="10" oninput="check_integer(this);" required></td>
                                                        <td>X</td>
                                                        <td><input type="text" autocomplete="off" class="height" name="height[]" maxlength="10" oninput="check_integer(this);" required></td>
                                                        <td><input type="text" autocomplete="off" class="location" name="location[]" ></td>
                                                        <td><textarea class="description" name="description[]" rows="1"></textarea></td>
                                                        <td><input type="text" autocomplete="off" class="short_description" name="short_description[]" ></td>
                                                        <td><input type="text" autocomplete="off" class="quantity" name="quantity[]" maxlength="10" oninput="check_decimal(this);" required></td>
                                                        <td><input type="text" autocomplete="off" step="0.001" class="area_sft" name="area_sft[]" readonly></td>
                                                        <td><input type="text" autocomplete="off" step="0.01" class="unit_rate" name="unit_rate[]" oninput="check_decimal(this);" maxlength="10" required></td>
                                                        <td><input type="text" autocomplete="off" step="0.01" class="total_amount" name="total_amount[]" readonly></td>
                                                        <td><input type="text" autocomplete="off" class="frame" name="frame[]" maxlength="10" oninput="check_decimal(this);" ></td>
                                                        <td><input type="text" autocomplete="off" class="shutter" name="shutter[]" maxlength="10" oninput="check_decimal(this);" ></td>
                                                        <td><input type="text" autocomplete="off" class="frame_shutter" name="frame_shutter[]" oninput="check_decimal(this);"></td>
                                                        <td><input type="text" autocomplete="off" class="total_frame_shutter_qty" name="total_frame_shutter_qty[]" readonly></td>
                                                        <td class="text-center">
                                                            <input type="hidden" class="row_type" name="row_type[]" value="ITEM">
                                                            <button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                                <tfoot>
                                                    <tr class="grand-total">
                                                        <td colspan="8" style="text-align:right !important; font-size:16px!important;"> TOTAL </td>
                                                        <td class="footer-value-cell text-right" style="font-size:10px!important;"><input type="text" autocomplete="off" id="total_qty" name="total_qty" readonly></td>
                                                        <td class="footer-value-cell text-right" style="font-size:10px!important;"><input type="text" autocomplete="off" step="0.001" id="total_area_sft" name="total_area_sft" readonly></td>
                                                        <td></td>
                                                        <td class="footer-value-cel text-right"><input type="text" autocomplete="off" step="0.01" id="grand_total_amount" name="grand_total_amount" readonly></td>
                                                        <td><input type="hidden" id="total_frame" name="total_frame"></td>
                                                        <td><input type="hidden" id="total_shutter" name="total_shutter"></td>
                                                        <td><input type="hidden" id="total_frame_shutter" name="total_frame_shutter"></td>
                                                        <td class="footer-value-cell text-right" style="font-size:10px!important;"><input type="text" autocomplete="off" id="grand_total_frame_shutter_qty" name="grand_total_frame_shutter_qty" readonly></td>
                                                        <td></td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                        <div class="text-end mt-2 mb-2 mr-2">
                                            <button type="button" id="copyWorkDetails" class="btn btn-warning btn-copy-paste action-btn"><i class="fa-solid fa-copy"></i> Copy</button>
                                            <button type="button" id="pasteWorkDetails" class="btn btn-primary btn-copy-paste action-btn"><i class="fa-solid fa-paste"></i> Paste</button>
                                            <button type="button" id="addChargeRow" class="btn btn-charges action-btn"><i class="fa-solid fa-plus"></i> Additional Charges</button>
                                            <button type="button" id="addDiscountRow" class="btn btn-discount action-btn"><i class="fa-solid fa-minus"></i> Discount</button>
                                            <button type="button" id="addRow" class="btn btn-add action-btn"><i class="fa-solid fa-plus"></i> Add Row</button>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="card">
                                                    <div class="card-body">
                                                        <h5>Billing Terms</h5>
                                                        <table id="billingTermsTable">
                                                            <thead>
                                                                <tr>
                                                                    <th style="width: 5%;" >#</th>
                                                                    <th style="width: 70%; text-align: left !important;" >BILLING TERMS</th>
                                                                    <th style="width: 20%;" >% OF W.O. VALUE</th>
                                                                    <th style="width: 5%;" ></th>
                                                                </tr>
                                                            </thead>
                                                            <tbody id="billingRows" class="billing-sortable">
                                                                <tr class="billing-row">
                                                                    <td class="billing-row-number text-center" title="Drag to reorder">1</td>
                                                                    <td>
                                                                        <select name="billing_terms[]" required class="form-select form-select-sm billing-term-select" style="font-size: 14px !important;">
                                                                            <option value="">-- Select Billing Term --</option>
                                                                            <?php
                                                                            $stmt = $conn->prepare("SELECT billing_terms_id, billing_term, challan_for_id FROM billing_terms_master WHERE is_active = 1");
                                                                            $stmt->execute();
                                                                            $result = $stmt->get_result();
                                                                            while ($row = $result->fetch_assoc()) {
                                                                                $cfid = (int)$row['challan_for_id'];
                                                                                echo "<option value='" . htmlspecialchars($row['billing_terms_id']) . "' data-challan-for-id='{$cfid}'>" . htmlspecialchars($row['billing_term']) . "</option>";
                                                                            }
                                                                            $stmt->close();
                                                                            ?>
                                                                        </select>
                                                                    </td>
                                                                    <td><input type="text" autocomplete="off" class="billing_percentage" name="billing_percentage[]" maxlength="6" oninput="check_decimal(this);" required style="font-size: 14px !important; text-align: center !important;"></td>
                                                                    <td class="text-center"><button type="button" class="btn-remove" title="Remove row"><i class="fa-regular fa-trash-can"></i></button></td>
                                                                </tr>
                                                            </tbody>
                                                            <tfoot>
                                                                <tr class="grand-total">
                                                                    <td colspan="2" style="text-align:right !important; font-weight: bold !important;">TOTAL %</td>
                                                                    <td><input type="text" autocomplete="off" id="total_billing_percentage" name="total_billing_percentage" readonly style="font-size: 14px !important; text-align: center !important; font-weight: bold !important;"></td>
                                                                    <td></td>
                                                                </tr>
                                                            </tfoot>
                                                        </table>
                                                        <div class="text-end mt-2">
                                                            <button type="button" id="addBillingRow" class="btn btn-add action-btn"><i class="fa-solid fa-plus"></i> Add Row</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="card">
                                                    <div class="card-body">
                                                        <h5>Description on Bill</h5>
                                                        <div class="mb-3">
                                                            <select name="bill_header" id="bill_header" class="form-select form-select-sm" style="font-size: 13px !important;">
                                                                <option value="">Select Bill Header</option>
                                                                <?php
                                                                $stmt = $conn->prepare("SELECT bill_header_id, bill_header FROM bill_header_master");
                                                                $stmt->execute();
                                                                $result = $stmt->get_result();
                                                                while ($row = $result->fetch_assoc()) {
                                                                    echo "<option value='" . htmlspecialchars($row['bill_header_id']) . "'>" . htmlspecialchars($row['bill_header']) . "</option>";
                                                                }
                                                                $stmt->close();
                                                                ?>
                                                            </select>
                                                        </div>
                                                        <div>
                                                            <label for="bill_description" class="form-label">Bill Description</label>
                                                            <textarea name="bill_description" id="bill_description" rows="4" readonly style="font-size: 13px !important; width: 100% !important;"></textarea>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="con-md-12">
                                            <label for="wonotes">W. O. Notes :</label>
                                            <textarea class="form-control form-control-sm" id="wonotes" name="wonotes" rows="1" style="font-size: 13px !important;"><?php echo isset($old_input['wonotes']) ? htmlspecialchars($old_input['wonotes']) : ''; ?></textarea>
                                        </div>
                                        <div class="form-footer-actions mt-2 mb-2">
                                            <div class="grand-total-summary">
                                                <span>Total Amount : <span class="value">Rs. <span id="summaryTotalAmount">0.00</span></span></span>
                                                <span>Total Items: <span class="value" id="summaryTotalItems">0</span></span>
                                                <span>Total Area: <span class="value" id="summaryTotalArea">0.000</span>sqft.</span>
                                            </div>
                                            <div class="form-footer-buttons">
                                                <button type="button" id="submitWorkOrderBtn" class="btn btn-success action-btn" disabled>Create Work Order</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
        <?php include "./plugins/footer_links.php"; ?>
        <script>
            function check_integer(el) {
                el.value = el.value.replace(/[^0-9]/g, '');
            }

            $(document).ready(function() {
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 5000);

                // ---------- Focus / full-screen mode (hides sidebar) ----------

                // ---------- Modern file upload: show chosen file name + preview link ----------
                var _billFileObjectUrl = null;
                $('#bill_file').on('change', function() {
                    var file = this.files && this.files.length ? this.files[0] : null;
                    $('#bill_file_name').text(file ? file.name : 'No file chosen');
                    if (_billFileObjectUrl) { URL.revokeObjectURL(_billFileObjectUrl); _billFileObjectUrl = null; }
                    if (file) {
                        _billFileObjectUrl = URL.createObjectURL(file);
                        $('#bill_file_preview').attr('href', _billFileObjectUrl).show();
                    } else {
                        $('#bill_file_preview').hide().attr('href', '#');
                    }
                });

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

                // Non-blocking warning if work order no already exists (does not stop submission)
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
                        data: { client_id: client_id },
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

                // ---------- Drag-to-reorder rows via the # column ----------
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

                // ---------- Decimal display formatting ----------
                function formatFixed(el, decimals) {
                    var raw = $(el).val();
                    if (raw === '' || raw === null) return;
                    var val = parseFloat(raw);
                    if (!isNaN(val)) {
                        $(el).val(val.toFixed(decimals));
                    }
                }
                $(document).on('blur', '.quantity', function() { formatFixed(this, 2); });
                $(document).on('blur', '.unit_rate', function() { formatFixed(this, 2); });
                $(document).on('blur', '.frame', function() { formatFixed(this, 3); });
                $(document).on('blur', '.shutter', function() { formatFixed(this, 3); });
                $(document).on('blur', '.frame_shutter', function() { formatFixed(this, 3); });
                $(document).on('blur', '.billing_percentage', function() { formatFixed(this, 2); });
                $(document).on('blur', '.charge_amount', function() { formatFixed(this, 2); });

                // Captured once, up front, so a blank row template survives even if every
                // .dynamic-row on the page gets removed later (e.g. clearing empty rows on paste).
                var blankRowTemplateHtml = $('.dynamic-row').first().prop('outerHTML');

                function cloneBlankRow() {
                    var row = $(blankRowTemplateHtml);
                    row.find('input, textarea').val('');
                    row.find('.area_sft, .total_amount, .total_frame_shutter_qty').prop('readonly', true);
                    row.removeData('active_fs_field');
                    return row;
                }

                // A row counts as "empty" if none of its meaningful fields have been filled in.
                function isRowEmpty(row) {
                    var window_no = (row.find('input[name="window_no[]"]').val() || '').trim();
                    var width = (row.find('.width').val() || '').trim();
                    var height = (row.find('.height').val() || '').trim();
                    var location = (row.find('.location').val() || '').trim();
                    var description = (row.find('.description').val() || '').trim();
                    var quantity = (row.find('.quantity').val() || '').trim();
                    var unit_rate = (row.find('.unit_rate').val() || '').trim();
                    return window_no === '' && width === '' && height === '' && location === '' &&
                           description === '' && quantity === '' && unit_rate === '';
                }

                $('#addRow').click(function() {
                    var row = cloneBlankRow();
                    row.find('.row-number').text($('.dynamic-row').length + 1);
                    $('#dynamicRows').append(row);
                    updateRowNumbers();
                });

                // ---------- Additional Charges / Discount rows ----------
                // Reuses the same field classes (.quantity, .area_sft, .frame, .shutter,
                // .frame_shutter, .total_frame_shutter_qty, .unit_rate, .total_amount) as normal
                // rows -- just as hidden inputs with fixed values -- so the existing
                // updateTotals()/updateRowNumbers() logic works on these rows without any changes.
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

                // Typing an amount drives unit_rate + total_amount (quantity is fixed at 1),
                // then feeds into the same updateTotals() used by normal item rows.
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

                $(document).on('click', '#workDetailsTable .btn-remove', function() {
                    var currentRow = $(this).closest('.dynamic-row');
                    if ($('.dynamic-row').length > 1) {
                        currentRow.remove();
                    } else {
                        // Only row left: reset it to a blank row (including converting an
                        // additional-charge row back to a normal blank item row) instead of
                        // refusing to remove it, so the totals row goes back to empty/0.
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

                // ---------- FR / SH / FR+SH / (FR+SH)*QTY business logic ----------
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

                // Direct override: typing into FR+SH always zeroes FR and SH to avoid conflicts.
                // (Note: setting .val() programmatically from the breakdown handler above never
                // fires this 'input' event, so every time this handler runs it is a genuine,
                // direct user edit of FR+SH — no flag-checking needed here.)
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
                    autoGrowTextarea(this);
                });

                // Grows a description textarea to fit its content instead of hiding overflow
                function autoGrowTextarea(el) {
                    el.style.height = '24px';
                    el.style.height = el.scrollHeight + 'px';
                }
                $('.description').each(function() { autoGrowTextarea(this); });

                function updateTotals() {
                    var total_area_sft = 0, total_qty = 0, grand_total_amount = 0;
                    var total_frame = 0, total_shutter = 0, total_frame_shutter = 0, grand_total_frame_shutter_qty = 0;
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

                    // Grand total summary shown next to Print / Create Work Order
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
                    var row = $('.billing-row').first().clone();
                    row.find('select, input').val('');
                    row.find('input').prop('readonly', false);
                    $('#billingRows').append(row);
                    updateBillingRowNumbers();
                    refreshBillingTermOptions();
                    updateBillingTotal();
                });

                $(document).on('click', '#billingTermsTable .btn-remove', function() {
                    var currentRow = $(this).closest('.billing-row');
                    if ($('.billing-row').length > 1) {
                        currentRow.remove();
                    } else {
                        // Only row left: reset its fields to blank instead of refusing to
                        // remove it, so the TOTAL % row goes back to empty/0.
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

                // ---------- Save confirmation: click Create Work Order -> confirm -> submits immediately ----------
                // The button is type="button" (not type="submit") on purpose. Intercepting the
                // form's native 'submit' event and then calling formEl.submit() from inside a
                // confirm-dialog callback was fragile (it relies on the native submit() bypassing
                // our own event listener correctly) and in practice required a second click to
                // actually go through. Handling the click directly removes that indirection:
                // one click -> one confirm -> one submit, no re-entrant submit event involved.
                $('#submitWorkOrderBtn').on('click', function() {
                    var formEl = document.getElementById('workOrderForm');

                    // Run the browser's native required-field / validity checks first, same as a
                    // real submit button would, and bail out (showing the native tooltip) if invalid.
                    if (!formEl.reportValidity()) {
                        return;
                    }

                    Swal.fire({
                        title: 'Save this work order?',
                        text: 'Please confirm the details are correct before saving.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, save',
                        reverseButtons: true,
                        confirmButtonColor: "#357ddc",
                        cancelButtonText: 'Cancel'

                    }).then((result) => {
                        if (result.isConfirmed) {
                            // A native form.submit() does not include a button's name/value, so we
                            // add the "submit" flag PHP checks (isset($_POST['submit'])) ourselves.
                            if (!$(formEl).find('input[name="submit"]').length) {
                                $('<input>').attr({ type: 'hidden', name: 'submit', value: '1' }).appendTo(formEl);
                            }
                            HTMLFormElement.prototype.submit.call(formEl);
                        }
                    });
                });

                // ---------- Copy / Paste work order detail rows ----------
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
                        return false; // duplicate window no, skip
                    }
                    if (wn) existingWindowNos.push(wn);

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

                    // Recompute derived fields for the new row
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

                        // Remove any existing blank rows first so pasted data doesn't leave
                        // leftover empty rows mixed in with the newly added ones.
                        $('.dynamic-row').each(function() {
                            if (isRowEmpty($(this))) {
                                $(this).remove();
                            }
                        });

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
                            showConfirmButton: false,
                            reverseButtons: true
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

                $('#bill_header').change(function() {
                    var bill_header_id = $(this).val();
                    if (bill_header_id) {
                        $.ajax({
                            url: 'get_bill_description.php',
                            type: 'POST',
                            data: { bill_header_id: bill_header_id },
                            dataType: 'json',
                            success: function(data) {
                                $('#bill_description').val(data.description || '');
                            }
                        });
                    } else {
                        $('#bill_description').val('');
                    }
                });
            });
        </script>
    </div>
</body>
</html>