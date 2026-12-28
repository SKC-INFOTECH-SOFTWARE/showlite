<?php
include "./config/db.php";
include "./config/session.php";
include_once "./config/format_helpers.php";
include "./config/globals.php";
include "./config/scrap_bill_helpers.php";

$alert_message = '';
$alert_type = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

$scrap_bill_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$edit_mode = isset($_GET['edit']) && $_GET['edit'] === 'true';

$scrap_type = ['description' => 'SCRAP', 'unit' => 'KG'];
$res = mysqli_query($conn, "SELECT challan_for, top_display_note, default_unit FROM challan_for_master WHERE challan_related_to = 'OTHERS' AND short_form = 'SC' LIMIT 1");
if ($res && ($r = mysqli_fetch_assoc($res))) {
    $scrap_type['description'] = trim((string)($r['top_display_note'] ?: $r['challan_for']));
    $scrap_type['unit'] = trim((string)($r['default_unit'] ?: 'KG'));
}

function scrap_bill_load($conn, $id) {
    $stmt = $conn->prepare("
        SELECT sb.*, cm.name AS client_name, sm.site_name,
               bm.bank_name, bm.branch_name, bm.account_no
        FROM scrap_bills sb
        LEFT JOIN client_master cm ON cm.client_id = sb.client_id
        LEFT JOIN site_master sm ON sm.site_id = sb.site_id
        LEFT JOIN bank_master bm ON bm.bank_master_id = sb.bank_master_id
        WHERE sb.scrap_bill_id = ?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

$bill = $scrap_bill_id ? scrap_bill_load($conn, $scrap_bill_id) : null;

if (!$bill) {
    ?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Scrap Bill Details</title>
<?php include "./plugins/header_links.php"; ?></head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
<div class="app-wrapper">
<?php include "./includes/sidebar.php"; ?>
<?php include "./includes/navbar.php"; ?>
<main class="app-main pt-3"><div class="app-content"><div class="container-fluid">
    <div class="alert alert-danger">Scrap bill not found. It may have been deleted.</div>
    <a href="scrap_bill_entry.php" class="btn btn-secondary">Back to Scrap Billing Entry</a>
</div></div></main>
<?php include "./includes/footer.php"; ?>
</div>
<?php include "./plugins/footer_links.php"; ?>
</body></html>
<?php
    exit;
}

$bill_no = $bill['bill_no'];
$bill_parts = explode('/', $bill_no);
$bill_fy = $bill_parts[2] ?? '';   // "26-27": the financial year this bill number belongs to

$posted = null;
if ($edit_mode && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit'])) {
    $posted = $_POST;
    try {
        extract(scrap_bill_read_form($conn, $_POST, $scrap_type['unit']));
        // The number is fixed, so the date has to stay in the financial year the number belongs to.
        if (scrap_bill_fy_range($bill_date) !== $bill_fy) {
            throw new Exception("Bill date must stay in the financial year of the bill number ({$bill_fy}).");
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT scrap_bill_id FROM scrap_bills WHERE scrap_bill_id = ? FOR UPDATE");
            $stmt->bind_param("i", $scrap_bill_id);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$exists) throw new Exception("This bill no longer exists.");

            $rows = scrap_bill_validate_challans($conn, $client_id, $challan_ids, $scrap_bill_id);
            $amt = scrap_bill_amounts($conn, $quantity, $unit_rate, scrap_bill_is_inter_state($conn, $client_id));

            $stmt = $conn->prepare("UPDATE scrap_bills SET bill_date = ?, client_id = ?, site_id = ?, description = ?, hsn_code = ?, quantity = ?, unit_rate = ?, taxable_value = ?, cgst_value = ?, sgst_value = ?, igst_value = ?, way_bill_no = ?, vehicle_text = ?, bank_master_id = ?, rcm_applicable = ? WHERE scrap_bill_id = ?");
            $stmt->bind_param("siissddddddssiii", $bill_date, $client_id, $site_db, $description, $hsn_code, $quantity, $unit_rate, $amt['taxable'], $amt['cgst'], $amt['sgst'], $amt['igst'], $way_db, $veh_db, $bank_db, $rcm_applicable, $scrap_bill_id);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare("DELETE FROM scrap_bill_challans WHERE scrap_bill_id = ?");
            $stmt->bind_param("i", $scrap_bill_id);
            $stmt->execute();
            $stmt->close();
            scrap_bill_save_challan_links($conn, $scrap_bill_id, $rows);
            $conn->commit();
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            if ((int)$e->getCode() === 1062) {
                throw new Exception("Another bill or user took one of these challans at the same moment. Please try again.");
            }
            throw $e;
        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }

        $_SESSION['alert_message'] = "Scrap bill " . $bill_no . " updated.";
        $_SESSION['alert_type'] = "success";
        header("Location: scrap_bill_details.php?id=" . $scrap_bill_id);
        exit;
    } catch (mysqli_sql_exception $e) {
        app_log_exception($e);
        $alert_message = "The bill could not be updated. Please try again.";
        $alert_type = "danger";
    } catch (Exception $e) {
        $alert_message = htmlspecialchars($e->getMessage());
        $alert_type = "danger";
    }
}

// The bill's own challans (number, date and Kg as billed; site and reference read live).
$stmt = $conn->prepare("
    SELECT sbc.challan_id, sbc.challan_no, sbc.challan_date, sbc.challan_kg,
           sm.site_name, c.manual_wo_reference AS reference
    FROM scrap_bill_challans sbc
    LEFT JOIN challans c ON c.challan_id = sbc.challan_id
    LEFT JOIN site_master sm ON sm.site_id = c.site_id
    WHERE sbc.scrap_bill_id = ?
    ORDER BY sbc.challan_date, sbc.challan_id
");
$stmt->bind_param("i", $scrap_bill_id);
$stmt->execute();
$bill_challans = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
foreach ($bill_challans as &$bc) {
    // Legacy rows were saved HTML-encoded; the screen escapes once.
    $bc['site_name'] = html_entity_decode((string)$bc['site_name'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $bc['reference'] = html_entity_decode((string)$bc['reference'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
unset($bc);

$clients = mysqli_fetch_all(mysqli_query($conn, "SELECT client_id, name FROM client_master ORDER BY name"), MYSQLI_ASSOC);
$banks = mysqli_fetch_all(mysqli_query($conn, "SELECT bank_master_id, bank_name, branch_name, account_no FROM bank_master ORDER BY bank_name"), MYSQLI_ASSOC);
$client_state_codes = direct_bill_client_state_codes($conn);
$inter_by_client = [];
foreach ($client_state_codes as $cid => $code) $inter_by_client[$cid] = ($code !== '19');
$rates_intra = direct_bill_gst_rates($conn, false);
$rates_inter = direct_bill_gst_rates($conn, true);
$tax_labels = scrap_bill_tax_labels($conn);

$mode = $edit_mode ? 'edit' : 'view';
$page_title = 'Scrap Bill Details';
$decode = function ($v) { return html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'); };

$form = [
    'bill_no' => $bill_no,
    'bill_date' => $bill['bill_date'],
    'client_id' => $bill['client_id'],
    'site_id' => $bill['site_id'],
    'bank_master_id' => $bill['bank_master_id'],
    'way_bill_no' => $bill['way_bill_no'],
    'vehicle_text' => $bill['vehicle_text'],
    'rcm_applicable' => (string)(int)$bill['rcm_applicable'],
    'description' => $bill['description'],
    'hsn_code' => $bill['hsn_code'],
    'quantity' => rtrim(rtrim(number_format((float)$bill['quantity'], 3, '.', ''), '0'), '.'),
    'unit_rate' => rtrim(rtrim(number_format((float)$bill['unit_rate'], 2, '.', ''), '0'), '.'),
    'challan_ids' => array_map('intval', array_column($bill_challans, 'challan_id')),
];
if ($posted !== null) {
    // A failed update: show what was typed, not the saved values.
    $form = array_merge($form, array_intersect_key($posted, $form), ['bill_no' => $bill_no]);
}

$view_data = [
    'client_name' => $decode($bill['client_name']),
    'site_name' => $decode($bill['site_name']) ?: '—',
    'bank_text' => $bill['bank_name'] ? ($bill['bank_name'] . ' - ' . $bill['branch_name'] . ' - A/c ' . $bill['account_no']) : '—',
    'taxable' => (float)$bill['taxable_value'],
    'cgst' => (float)$bill['cgst_value'],
    'sgst' => (float)$bill['sgst_value'],
    'igst' => (float)$bill['igst_value'],
    'challans' => $bill_challans,
];
$can_print = file_exists(__DIR__ . '/scrap_bill_print.php');

if ($edit_mode) {
    // Date limits: the financial year of the bill number.
    $fy_range = $bill_fy;
    $start_year = 2000 + (int)substr($bill_fy, 0, 2);
    $fy_min = $start_year . '-04-01';
    $fy_max = ($start_year + 1) . '-03-31';
}

include "./config/scrap_bill_page.php";
