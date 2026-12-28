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

// What the bill line is called and measured in comes from the SCRAP challan type, not typed here.
$scrap_type = ['description' => 'SCRAP', 'unit' => 'KG.'];
$res = mysqli_query($conn, "SELECT challan_for, top_display_note, default_unit FROM challan_for_master WHERE challan_related_to = 'OTHERS' AND short_form = 'SC' LIMIT 1");
if ($res && ($r = mysqli_fetch_assoc($res))) {
    $scrap_type['description'] = trim((string)($r['top_display_note'] ?: $r['challan_for']));
    $scrap_type['unit'] = trim((string)($r['default_unit'] ?: 'KG'));
}

$client_state_codes = direct_bill_client_state_codes($conn);
$inter_by_client = [];
foreach ($client_state_codes as $cid => $code) $inter_by_client[$cid] = ($code !== '19');
$rates_intra = direct_bill_gst_rates($conn, false);
$rates_inter = direct_bill_gst_rates($conn, true);

// ---------------- Save ----------------
$posted = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit'])) {
    $posted = $_POST;
    try {
        extract(scrap_bill_read_form($conn, $_POST, $scrap_type['unit']));

        $conn->begin_transaction();
        try {
            // Challans are checked against the database (and locked) inside the transaction.
            $rows = scrap_bill_validate_challans($conn, $client_id, $challan_ids, 0);
            $amt = scrap_bill_amounts($conn, $quantity, $unit_rate, scrap_bill_is_inter_state($conn, $client_id));
            $bill_no = scrap_bill_next_no($conn, $bill_date);

            $stmt = $conn->prepare("INSERT INTO scrap_bills (bill_no, bill_date, client_id, site_id, description, hsn_code, quantity, unit_rate, taxable_value, cgst_value, sgst_value, igst_value, way_bill_no, vehicle_text, bank_master_id, rcm_applicable) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssiissddddddssii", $bill_no, $bill_date, $client_id, $site_db, $description, $hsn_code, $quantity, $unit_rate, $amt['taxable'], $amt['cgst'], $amt['sgst'], $amt['igst'], $way_db, $veh_db, $bank_db, $rcm_applicable);
            $stmt->execute();
            $scrap_bill_id = $stmt->insert_id;
            $stmt->close();

            scrap_bill_save_challan_links($conn, $scrap_bill_id, $rows);
            $conn->commit();
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            if ((int)$e->getCode() === 1062) {
                throw new Exception("Another bill or user took one of these challans or this bill number at the same moment. Please try again.");
            }
            throw $e;
        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }

        $_SESSION['alert_message'] = "Scrap bill " . $bill_no . " saved.";
        $_SESSION['alert_type'] = "success";
        header("Location: scrap_bill_details.php?id=" . (int)$scrap_bill_id);
        exit;
    } catch (mysqli_sql_exception $e) {
        app_log_exception($e);
        $alert_message = "The bill could not be saved. Please try again.";
        $alert_type = "danger";
    } catch (Exception $e) {
        $alert_message = htmlspecialchars($e->getMessage());
        $alert_type = "danger";
    }
}

$clients = mysqli_fetch_all(mysqli_query($conn, "SELECT client_id, name FROM client_master ORDER BY name"), MYSQLI_ASSOC);
$banks = mysqli_fetch_all(mysqli_query($conn, "SELECT bank_master_id, bank_name, branch_name, account_no FROM bank_master ORDER BY bank_name"), MYSQLI_ASSOC);
$tax_labels = scrap_bill_tax_labels($conn);

// The screen itself is shared with the details / edit page: config/scrap_bill_page.php
$mode = 'new';
$page_title = 'Scrap Billing Entry';
$form = array_merge(
    ['bill_date' => date('Y-m-d'), 'description' => $scrap_type['description'], 'hsn_code' => '7602', 'rcm_applicable' => '0'],
    $posted ?? []
);
$form['bill_no'] = scrap_bill_next_no($conn, $form['bill_date']);
include "./config/scrap_bill_page.php";
