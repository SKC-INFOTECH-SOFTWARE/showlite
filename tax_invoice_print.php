<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "number_to_words_inr.php";
require_once "./config/format_helpers.php";

// ===================================================================== 
// SELECT `bill_footer_id`, `line_no`, `bill_footer_content` FROM `bill_footer_master` WHERE 1
$sql3 = "SELECT `bill_footer_id`, `line_no`, `bill_footer_content` FROM `bill_footer_master` WHERE 1";
    $stmt00 = $conn->prepare($sql3);
    $stmt00->execute();
    $result00 = $stmt00->get_result();
    $bill_footer = $result00->fetch_all(MYSQLI_ASSOC);
    // print_r($bill_footer);
    $stmt00->close();

// ===================================================================== 
// SELECT `company_details_id`, `company_name`, `state`, `state_code`, `regd_office`, `addin_office`, `place_of_despatch`, `gstin`, `cin`, `pan_no`, `email`, `phone_no`, `phone_no2` FROM `company_details_master` WHERE 1
$sql0 = "SELECT * FROM company_details_master WHERE 1";
$stmt0 = $conn->prepare($sql0);
$stmt0->execute();
$result0 = $stmt0->get_result();
$company_details = $result0->fetch_assoc();
$stmt0->close();
// ===================================================================== 
// ===================================================================== 
$sql_tax = "SELECT `bill_header_tax_id`, `tax_head`, `cgst`, `cgst_desc`, `sgst`, `sgst_desc`, `igst`, `igst_desc`, `utgst`, `utgst_desc`, `is_active` 
            FROM `bill_header_tax_master` 
            WHERE is_active = 1 
            LIMIT 1";

$stmt_tax = $conn->prepare($sql_tax);
$stmt_tax->execute();
$result_tax = $stmt_tax->get_result();
$tax_details = $result_tax->fetch_assoc();
$stmt_tax->close();
// ===================================================================== 
// ===================================================================== 
if ($_GET['bill_entry_id']) {
    $bill_entry_id = $_GET['bill_entry_id'];

    $sql1 = "SELECT
                cm.name AS client_name,
                cm.address AS client_address,
                cm.pan_no AS client_pan_no,
                cm.gstin AS client_gstin,
                sm.site_name AS site_name,
                sm.site_address AS site_address,
                sm.state AS site_state,
                sm.state_code AS site_state_code,
                wo.work_order_no AS work_order_no,
                wo.work_order_date AS work_order_date,
                be.bill_no AS bill_no,
                be.bill_date AS bill_date,
                bhm.bill_header AS bill_header,
                bhm.description AS bill_header_description,
                be.taxable_value_for_gst AS taxable_value_for_gst,
                be.cgst_value AS cgst_value,
                be.sgst_value AS sgst_value,
                (be.taxable_value_for_gst + be.cgst_value + be.sgst_value) AS total_taxable_value,
                be.note_line_1,
                be.note_line_2,
                be.note_line_3,
                be.advance_description,
                be.advance_amount
            FROM bill_entries be
            LEFT JOIN client_master cm ON be.client_id = cm.client_id
            LEFT JOIN site_master sm ON be.site_id = sm.site_id
            LEFT JOIN work_orders wo ON be.work_order_id = wo.work_order_id
            LEFT JOIN bill_header_master bhm ON wo.bill_header_id = bhm.bill_header_id
            WHERE be.bill_entry_id = ? AND be.bill_through = 'WORK ORDER'
            ";
    $stmt1 = $conn->prepare($sql1);
    $stmt1->bind_param("i", $bill_entry_id);
    $stmt1->execute();
    $result1 = $stmt1->get_result();
    $bill_entry = $result1->fetch_assoc();
    $stmt1->close();
    // This Bill Value is the sum of the lines as they are printed (each rounded to the rupee), so the bill adds
    // up on paper and matches the Bill Register. Receivable and the amount in words use it too.
    if ($bill_entry) {
        $bill_entry['total_taxable_value'] = round((float)$bill_entry['taxable_value_for_gst'])
            + round((float)$bill_entry['sgst_value']) + round((float)$bill_entry['cgst_value']);
    }
    // =====================================================================
    // =====================================================================
    $sql2 = "SELECT
                bed.description,
                bed.quantity,
                bed.value,
                bed.row_type
            FROM
                bill_entry_details bed
            WHERE
                bed.bill_entry_id =?";
    $stmt2 = $conn->prepare($sql2);
    $stmt2->bind_param("i", $bill_entry_id);
    $stmt2->execute();
    $result2 = $stmt2->get_result();
    $bill_entry_details = $result2->fetch_all(MYSQLI_ASSOC);
    $stmt2->close();

    // =====================================================================
    // =====================================================================
    // SELECT `bill_summary_id`, `bill_entry_id`, `challan_id`, `billing_terms_id`, `narration`, `total_ordered`, `total_previous`, `total_this_bill`, `total_qty_all`, `total_amount_all`, `wo_value_percentage`, `bill_for_parcentage_value` FROM `bill_summary_of_work_order_challan` WHERE 1

    // SELECT `challan_id`, `challan_no`, `challan_date`, `client_id`, `site_id`, `work_order_id`, `challan_for_id`, `vehicle_id`, `total_this_challan`, `grand_total_area_sqft`, `total_frame`, `total_shutter`, `grand_total_frame_shutter`, `grand_total_frame_shutter_qty`, `grand_total_glass_qty`, `created_at`, `updated_at` FROM `challans` WHERE 1
    $sql3 = "SELECT DISTINCT
                c.challan_no,
                c.challan_date
            FROM bill_summary bs
            JOIN bill_summary_challan bsc ON bsc.bill_summary_id = bs.bill_summary_id
            LEFT JOIN challans c ON bsc.challan_id = c.challan_id
            WHERE bs.bill_entry_id = ?
              AND c.challan_no LIKE 'WC/%'   -- only the WC challans are listed on the invoice (Site Work 'SW/' ones are not)
            ORDER BY c.challan_date, c.challan_no";
    $stmt3 = $conn->prepare($sql3);
    $stmt3->bind_param("i", $bill_entry_id);
    $stmt3->execute();
    $result3 = $stmt3->get_result();
    $challan_details = $result3->fetch_all(MYSQLI_ASSOC);
    $stmt3->close();
}

/**
 * Challan numbers for the invoice, grouped by date. Challans of one date are written together and the part they
 * share is not repeated:  WC/26-27/032, 033 Dated 2026-11-07, WC/26-27/035 Dated 2026-11-09
 */
function tax_invoice_challan_text(array $challans) {
    $by_date = [];
    foreach ($challans as $c) {
        $by_date[$c['challan_date']][] = $c['challan_no'];
    }
    $parts = [];
    foreach ($by_date as $date => $nos) {
        $out = [];
        $prefix = null;
        foreach ($nos as $no) {
            $cut = strrpos($no, '/');
            $p = $cut === false ? '' : substr($no, 0, $cut + 1);
            if ($prefix !== null && $p !== '' && $p === $prefix) {
                $out[] = substr($no, $cut + 1);      // same series as the one before: just the number
            } else {
                $out[] = $no;
                $prefix = $p;
            }
        }
        $parts[] = htmlspecialchars(implode(', ', $out)) . ' Dated ' . htmlspecialchars($date);
    }
    return implode(', ', $parts);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Invoice Print</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* Normalizes the box model across every element, same as
           challan_print_materials.php -- without this an element with
           width:X% plus a border renders wider than X%. */
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: Verdana, Tahoma, sans-serif;
            font-size: 11.5px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            background-color: #000000;
        }

        /* Verdana/Tahoma mix: Verdana for regular body text (better small-size
           readability), Tahoma for bold/emphasis text (more compact, keeps
           labels and totals from wrapping in the same space as before).
           Matches challan_print_materials.php / challan_print_glass.php /
           challan_print_others.php / challan_print_scrap.php. */
        b, strong, u {
            font-family: Tahoma, Verdana, sans-serif;
        }

        p {
            margin: 0;
            padding: 0;
            font-size: 10.5px;
        }

        @page {
            size: A4;
            margin: 0;
            background-color: white;
        }

        /* One A4 sheet (21cm x 29.7cm). A normal bill fills exactly one sheet; a longer one (many items, advance rows,
           long notes) flows on to a second A4 sheet instead of overflowing the first -- hence min-height, not height. */
        .print_page {
            width: 21cm;
            min-height: 29.7cm;
            position: relative;
            margin: 0 auto;
            box-sizing: border-box;
            padding: 0.6cm 0.8cm 1.27cm 1.27cm;
            background-color: white;
        }

        #page_margin {
            position: relative;
            min-height: calc(29.7cm - 1.87cm);
            display: flex;
            flex-direction: column;
        }

        /* rows and the footer are never cut in half by a page break; long unbroken text wraps inside its box */
        .row-keep { break-inside: avoid; page-break-inside: avoid; }
        .wrap-any { overflow-wrap: anywhere; }

        /* customer block + Phone / Mobile / Email: 6% indent, 64% customer, free space, label | colon | value */
        .top-grid {
            display: grid;
            grid-template-columns: 6% 64% 1fr max-content max-content max-content;
            row-gap: 2px;
            margin-top: 2px;
        }
        .top-grid .tg-left { grid-column: 2; display: flex; }
        .top-grid .tg-label { grid-column: 4; padding-right: 6px; }
        .top-grid .tg-value { text-align: right; padding-left: 6px; white-space: nowrap; }

        /* ---- Floating print button (screen only), same as challan_print_materials.php ---- */
        .print-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            padding: 10px 22px;
            background-color: #1f6feb;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            font-size: 13.5px;
            font-weight: 700;
            font-family: Tahoma, Verdana, sans-serif;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.4);
        }
        .print-btn:hover {
            background-color: #1a5fc9;
        }

        @media print {
            body {
                margin: 0;
                padding: 0;
                font-family: Verdana, Tahoma, sans-serif;
                font-size: 11.5px;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
                background-color: #ffffff;
            }

            .print_page {
                width: 21cm;
                min-height: 29.7cm;
                border: none;
                margin: 0;
                padding: 0;
            }

            #page_margin {
                padding: 0.6cm 0.8cm 1.27cm 1.27cm;
                border: none;
                min-height: 29.7cm;
                box-sizing: border-box;
            }

            .no-print {
                display: none !important;
            }
        }
    </style>
</head>

<body>
    <button type="button" class="print-btn no-print" onclick="window.print()">🖨 Print</button>

    <section class="print_page">
        <div id="page_margin">

            <div style="display:flex;   margin-top: 10px; justify-content: flex-end;">
                <div style="flex: 0 1 auto; white-space: nowrap; font-size: 9.5px;">
                    <p style="text-align: left;"><i class="fa-regular fa-square"></i> Original for Recipient </p>
                    <p style="text-align: left;"><i class="fa-regular fa-square"></i> Duplicate for Transporter </p>
                </div>
                <div style="flex: 0 1 auto; white-space: nowrap; font-size: 9.5px; margin-left: 15px;">
                    <p style="text-align: left;"><i class="fa-regular fa-square"></i> Triplicate for Supplier </p>
                    <p style="text-align: left;"><i class="fa-regular fa-square"></i> Extra Copy </p>
                </div>
            </div>


            <div style="display:flex;   margin-top: 10px;">
                <div style="width: 33.33%;">
                    <!-- <img src="image/logo.jpg" width="50px" alt="logo"> -->
                </div>
                <div style="width: 33.33%;">
                    <p style="font-size: 16px; font-weight: 700; text-align: center; text-decoration: underline; font-family: 'Times New Roman', Times, serif;">TAX INVOICE</p>
                </div>
                <div style="width: 33.33%;">
                    <div>
                        <div style="display:flex;">
                            <div style="width: 30%;"></div>
                            <div style="width:30%; text-align: left; "> </div>
                            <div style="width:40%; text-align: left; padding-left: 2px;"> <span style="font-size: 12px; font-weight: bold;"> </span></div>
                        </div>
                        <div style="display:flex;">
                            <div style="width: 30%;"></div>
                            <div style="width:30%; text-align: left; "> </div>
                            <div style="width:40%; text-align: left; padding-left: 2px;"> </div>
                        </div>
                    </div>
                </div>
            </div>


            <!-- Customer on the left; Phone / Mobile / Email on the right. One grid for the three rows, so the labels, the
                 colons and the values each keep their own column (values right aligned), whatever their length. -->
            <div class="top-grid">
                <div class="tg-left">
                    <div style="flex: 0 0 auto;">
                        <span style="font-size: 11px;">CUSTOMER</span>
                    </div>
                    <div style="padding-left: 5px; padding-right: 5px;">:</div>
                </div>
                <div class="tg-label">Phone</div><div>:</div><div class="tg-value"><?php echo $company_details['phone_no']; ?></div>

                <div class="tg-left">
                    <span style="font-size: 11px;"><b><?php echo $bill_entry['client_name'] . " - PAN: " . $bill_entry['client_pan_no']; ?></b></span>
                </div>
                <div class="tg-label">Mobile</div><div>:</div><div class="tg-value"><?php echo $company_details['phone_no2']; ?></div>

                <div class="tg-left">
                    <span style="font-size: 11px; flex: 1 1 auto; border-bottom: 1px solid #333333;">OFFICE : <?php echo $bill_entry['client_address']; ?></span>
                    <span style="font-size: 11px; flex: 0 0 auto; padding-left: 8px; text-align: right;">Dr.</span>
                </div>
                <div class="tg-label">Email</div><div>:</div><div class="tg-value"><?php echo $company_details['email']; ?></div>
            </div>

            <div style="display: flex; ">
                <div style="width: 6%;">
                    <div>&nbsp;</div>
                </div>
                <div style="width: 79%; display: flex;">
                    <span style="font-size: 11px;">&nbsp;</span>
                </div>
                <div style="width: 20%;">
                    <div style="font-size: 12px; text-align:left;">&nbsp;</div>
                </div>
            </div>

            <div style="display: flex; margin-top: 2px;">
                <div style="width: 6%;">
                    <div></div>
                </div>
                <div style="width: 74%; display: flex;">
                    <span style="font-size: 11px;">SITE : <?php echo $bill_entry['site_name']; ?></span>
                </div>
                <div style="width: 20%; font-size: 12px;">
                    <div style="display: flex;">
                        <div style="width: 30%;">No.</div>
                        <div style="width: 70%; text-align:center; border-bottom: 1px solid #000;"><b><?php echo $bill_entry['bill_no']; ?></b></div>
                    </div>
                </div>
            </div>
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 6%;">
                    <div></div>
                </div>
                <div style="width: 74%; display: flex;">
                    <span style="font-size: 11px;"><?php echo $bill_entry['site_address']; ?></span>
                </div>
                <div style="width: 20%; font-size: 12px;">
                    <div style="display: flex;">
                        <div style="width: 30%;">Date</div>
                        <div style="width: 70%; text-align:center; border-bottom: 1px solid #000;"><?php echo $bill_entry['bill_date']; ?></div>
                    </div>
                </div>
            </div>


            <div style="display: flex; margin-top: 2px;">
                <div style="width: 6%;">
                    <div></div>
                </div>
                <div style="flex: 0 0 auto; display: flex; padding-right: 30px; border-bottom: 1px solid #333333;">
                    <span style="font-size: 11px;"><b>BUYER'S GSTIN : <?php echo $bill_entry['client_gstin']; ?></b></span>
                </div>
                <div style="flex: 0 0 auto;">
                    <!-- one continuous line under BUYER'S GSTIN, the gap, and STATE ... State Code -->
                    <div style="font-size: 12px; text-align:left; border-bottom: 1px solid #333333;">STATE : <?php echo $bill_entry['site_state']; ?><?php if (trim((string)($bill_entry['site_state_code'] ?? '')) !== '') echo ', State Code : ' . $bill_entry['site_state_code']; ?></div>
                </div>
            </div>

            <div style="display: flex; justify-content: center; margin-top: 8px;">
                <div style="display: inline-block; text-align: left;">
                    <p style="font-size: 11px; margin: 0;"><b>To</b></p>
                    <p style="font-size: 21px; font-weight: 700; margin: 2px 0 0 0; font-family: 'Times New Roman', Times, serif;">
                        <?php echo $company_details['company_name']; ?>
                    </p>
                    <p style="font-size: 11px; margin: 2px 0 0 0; text-align: center;">CIN : <?php echo $company_details['cin']; ?></p>
                    <p style="font-size: 11px; margin: 2px 0 0 0; text-align: center;">Regd. Office: <?php echo $company_details['regd_office']; ?></p>
                    <p style="font-size: 11px; margin: 2px 0 0 0; text-align: center;">Addin. Office: <?php echo $company_details['addin_office']; ?></p>
                </div>
            </div>

            <div style="display: flex; margin-top: 8px;">
                <div style="width: 70%; display: flex;">
                    <span style="font-size: 10.5px;">Your Order No.&nbsp;&nbsp;&nbsp;&nbsp;<b style="font-size:11px;"><?php echo $bill_entry['work_order_no']; ?>&nbsp;&nbsp;&nbsp;DATE&nbsp;:&nbsp;<?php echo $bill_entry['work_order_date']; ?></b></span>
                </div>
            </div>
            <div style="margin-top: 10px; width: 100%; flex: 1 1 auto; min-height: 570px; border: 1px solid #333; display: flex; flex-direction: column; box-sizing: border-box;">
                <div style="display: flex; align-items: stretch; border-bottom: 1px solid #333333;">
                    <div style="width: 5%; display: flex; align-items: center; justify-content: center; text-align: center; ">
                        <p>Item No.</p>
                    </div>
                    <div style="width: 14%; display: flex; align-items: center; justify-content: center; text-align: center; border-left: 1px solid #333333; ">
                        <p style="font-size: 10.5px;">WIDTH X HEIGHT</p>
                    </div>
                    <div style="width: 43%; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; border-left: 1px solid #333333; padding: 5px 0;">
                        <p style="font-size: 10.5px;"><?php echo $bill_footer[0]['bill_footer_content'];?></p>
                        <p style="font-size: 10.5px; margin-top: 5px;"><b><?php echo $bill_footer[2]['bill_footer_content'];?></b></p>
                    </div>
                    <div style="width: 12%; display: flex; align-items: center; justify-content: center; text-align: center; border-left: 1px solid #333333;">
                        <p style="font-size: 10.5px;">RATE<br>(Rs.)</p>
                    </div>
                    <div style="width: 12%; display: flex; align-items: center; justify-content: center; text-align: center; border-left: 1px solid #333333;border-right: 1px solid #333333;">
                        <p style="font-size: 10.5px;">QTY. </p>
                    </div>
                    <div style="width: 14%; display: flex; align-items: center; justify-content: center; text-align: center; ">
                        <p style="font-size: 10.5px;">VALUE<br>(Rs.)</p>
                    </div>
                </div>

                <div style="display: flex; ">
                    <div style="width: 5%;  text-align: center; ">
                        <p><b></b></p>
                    </div>
                    <div style="width: 14%; text-align: center; border-left: 1px solid #333333; ">
                        <p style="font-size: 10.5px; margin-top: 5px;"></p>
                    </div>
                    <div style="width: 43%; text-align: left; border-left: 1px solid #333333;">
                        <p style="font-size: 10.5px; padding-left: 5px; margin-top: 5px;">
                            <?php echo $bill_entry['bill_header_description']; ?>
                        </p>
                    </div>
                    <div style="width: 12%; text-align: center; border-left: 1px solid #333333;">
                        <p style="font-size: 10.5px;  margin-top: 5px;"></p>
                    </div>
                    <div style="width: 12%; text-align: center; border-left: 1px solid #333333;border-right: 1px solid #333333;">
                        <p style="font-size: 10.5px;  margin-top: 5px;"></p>
                    </div>
                    <div style="width: 14%; text-align: center;">
                        <p style="font-size: 10.5px;  margin-top: 5px;"></p>
                    </div>
                </div>

                <div style="display: flex; ">
                    <div style="width: 5%;  text-align: center; ">
                        <p><b></b></p>
                    </div>
                    <div style="width: 14%; text-align: center; border-left: 1px solid #333333; ">
                        <p style="font-size: 10.5px; margin-top: 5px;"></p>
                    </div>
                    <div style="width: 43%; text-align: center; border-left: 1px solid #333333;">
                        <p style="font-size: 12px; padding-left: 5px; margin-top: 15px;">
                            <b>(AS PER DETAILS ATTACHED)</b>
                        </p>
                    </div>
                    <div style="width: 12%; text-align: center; border-left: 1px solid #333333;">
                        <p style="font-size: 10.5px;  margin-top: 5px;">

                        </p>
                    </div>
                    <div style="width: 12%; text-align: center; border-left: 1px solid #333333;border-right: 1px solid #333333;">
                        <p style="font-size: 10.5px;  margin-top: 5px;">
                            QTY. <br> <b><u>Sets</u></b>
                        </p>
                    </div>
                    <div style="width: 14%; text-align: center;">
                        <p style="font-size: 10.5px;  margin-top: 5px;"></p>
                    </div>
                </div>
                <?php
                $i = 0;
                foreach ($bill_entry_details as $detail) {
                    $description = $detail['description'];
                    $is_item_row = $detail['row_type'] === 'ITEM';
                    $quantity = $is_item_row ? inr_format((float)$detail['quantity'], 2) : '';
                    $value = $detail['value'];
                    if ($is_item_row) {
                        $i++;
                    }
                ?>
                    <div class="row-keep" style="display: flex; ">
                        <div style="width: 5%;  margin-top: 15px; text-align: center; ">
                            <p style="font-size: 10.5px;"><?php echo $is_item_row ? $i : ''; ?></p>
                        </div>
                        <div style="width: 14%; text-align: center; border-left: 1px solid #333333; ">
                            <p style="font-size: 10.5px; margin-top: 15px;">

                            </p>
                        </div>
                        <div class="wrap-any" style="width: 43%; text-align: left; border-left: 1px solid #333333;">
                            <p style="font-size: 10.5px; padding-left: 5px; margin-top: 15px;">
                                <?php echo $description; ?>
                            </p>
                        </div>
                        <div style="width: 12%; text-align: center; border-left: 1px solid #333333;">
                            <p style="font-size: 10.5px;  margin-top: 15px;">

                            </p>
                        </div>
                        <div style="width: 12%; text-align: center; border-left: 1px solid #333333;border-right: 1px solid #333333;">
                            <p style="font-size: 10.5px;  margin-top: 15px;">
                                <?php echo $quantity; ?>
                            </p>
                        </div>
                        <div style="width: 14%; text-align: right;">
                            <p style="font-size: 10.5px;  margin-top: 15px; padding-right: 5px;">
                                <?php echo inr_format(round($value), 0); ?>
                            </p>
                        </div>
                    </div>
                <?php
                }
                ?>
                <?php
                // Tax summary rows and the empty space below them carry the same column lines as the item rows, so every
                // line runs from the header to the bottom of the grid without a break. The labels ("Taxable Value for GST"
                // etc.) start in the RATE column and run across the RATE | QTY line, which is drawn through them.
                $gl = 'border-left: 1px solid #333333;';
                $tax_rows = [
                    ['label' => 'Taxable Value for GST', 'value' => $bill_entry['taxable_value_for_gst'], 'lsize' => '12px', 'bold' => true,  'vsize' => '12px',   'under' => false],
                    // 'in_qty': the CGST / SGST amounts are shown in the QTY column (right aligned), not in VALUE
                    ['label' => 'Add : SGST @ ' . $tax_details['sgst'] . '%', 'in_qty' => true, 'value' => $bill_entry['sgst_value'], 'lsize' => '9.5px', 'bold' => false, 'vsize' => '9.5px', 'under' => false],
                    ['label' => 'Add : CGST @ ' . $tax_details['cgst'] . '%', 'in_qty' => true, 'value' => $bill_entry['cgst_value'], 'lsize' => '9.5px', 'bold' => false, 'vsize' => '9.5px', 'under' => false,
                     'vsum' => round($bill_entry['sgst_value']) + round($bill_entry['cgst_value'])],   // SGST + CGST, in VALUE on this row
                    ['label' => 'This Bill Value', 'value' => $bill_entry['total_taxable_value'], 'lsize' => '12px', 'bold' => true,  'vsize' => '12px', 'under' => false, 'top_qv' => true],
                ];
                // Advance on the bill: LESS <advance description> (amount in QTY), SGST / CGST on that advance (amounts in QTY,
                // their total with the advance in VALUE), then Receivable = This Bill Value - (advance + SGST + CGST).
                // Without an advance, the double line closes "This Bill Value" instead.
                $adv_amt = round((float)($bill_entry['advance_amount'] ?? 0));
                $has_advance = $adv_amt > 0;
                if ($has_advance) {
                    $adv_sgst = round((float)$bill_entry['advance_amount'] * (float)$tax_details['sgst'] / 100);
                    $adv_cgst = round((float)$bill_entry['advance_amount'] * (float)$tax_details['cgst'] / 100);
                    $adv_total = $adv_amt + $adv_sgst + $adv_cgst;
                    $adv_text = trim((string)($bill_entry['advance_description'] ?? ''));
                    $tax_rows[] = ['desc' => $adv_text, 'in_qty' => true, 'value' => $adv_amt, 'vsize' => '10.5px'];
                    $tax_rows[] = ['label' => 'SGST @ ' . $tax_details['sgst'] . '% thereon', 'in_qty' => true, 'value' => $adv_sgst, 'lsize' => '9.5px', 'bold' => false, 'vsize' => '9.5px'];
                    $tax_rows[] = ['label' => 'CGST @ ' . $tax_details['cgst'] . '% thereon', 'in_qty' => true, 'value' => $adv_cgst, 'lsize' => '9.5px', 'bold' => false, 'vsize' => '9.5px', 'vsum' => $adv_total];
                    $tax_rows[] = ['label' => 'Receivable', 'value' => round($bill_entry['total_taxable_value']) - $adv_total, 'lsize' => '12px', 'bold' => true, 'vsize' => '12px', 'top_qv' => true, 'double' => true];
                } else {
                    $tax_rows[count($tax_rows) - 1]['double'] = true;
                }
                foreach ($tax_rows as $ti => $tr) {
                    $vcell = 'width: 14%; text-align: right;';
                    if ($ti === 0) $vcell .= ' border-top: 1px solid #333333;';
                    $qcell = 'width: 12%; text-align: right; ' . $gl . ' border-right: 1px solid #333333;';
                    if (!empty($tr['top_qv'])) {   // the line above "This Bill Value" / "Receivable" runs across QTY and VALUE
                        $vcell .= ' border-top: 1px solid #333333;';
                        $qcell .= ' border-top: 1px solid #333333;';
                    }
                    if (!empty($tr['double'])) $vcell .= ' border-bottom: 3px double #333333;';   // closing double line under the final total
                ?>
                <div class="row-keep" style="display: flex;">
                    <div style="width: 5%;"></div>
                    <div style="width: 14%; <?php echo $gl; ?>"></div>
                    <?php if (isset($tr['desc'])): ?>
                    <!-- advance description: starts in the Description column and, never wraps, so it runs on over RATE (and QTY if very long) -->
                    <div style="width: 43%; <?php echo $gl; ?>">
                        <p style="font-size: 10.5px; margin-top: 5px; padding-left: 5px; padding-bottom: 5px; white-space: nowrap; position: relative;">
                            <?php if (stripos($tr['desc'], 'less') !== 0): ?>LESS :&nbsp;&nbsp;<?php endif; ?><?php echo htmlspecialchars($tr['desc']); ?>
                        </p>
                    </div>
                    <div style="width: 12%; <?php echo $gl; ?>"></div>
                    <?php else: ?>
                    <div style="width: 43%; <?php echo $gl; ?>"></div>
                    <div style="width: 12%; text-align: left; <?php echo $gl; ?>">
                        <p style="font-size: <?php echo $tr['lsize']; ?>; padding-left: 6px; padding-bottom: 5px; margin-top: 5px; white-space: nowrap;"><?php echo $tr['bold'] ? '<b>' . $tr['label'] . '</b>' : $tr['label']; ?></p>
                    </div>
                    <?php endif; ?>
                    <div style="<?php echo $qcell; ?>">
                        <?php if (!empty($tr['in_qty'])): ?><p style="font-size: <?php echo $tr['vsize']; ?>; padding-bottom: 5px; margin-top: 5px; padding-right: 5px;<?php echo !empty($tr['under']) ? ' border-bottom: 1px solid #333333;' : ''; ?>"><?php echo inr_format(round($tr['value']), 0); ?></p><?php endif; ?>
                    </div>
                    <div style="<?php echo $vcell; ?>">
                        <?php if (empty($tr['in_qty'])): ?><p style="font-size: <?php echo $tr['vsize']; ?>; padding-bottom: 5px; margin-top: 5px; padding-right: 5px;"><?php echo $tr['bold'] ? '<b>' . inr_format(round($tr['value']), 0) . '</b>' : inr_format(round($tr['value']), 0); ?></p>
                        <?php elseif (isset($tr['vsum'])): ?><p style="font-size: <?php echo $tr['vsize']; ?>; padding-bottom: 5px; margin-top: 5px; padding-right: 5px;"><?php echo inr_format($tr['vsum'], 0); ?></p><?php endif; ?>
                    </div>
                </div>
                <?php } ?>
                <!-- Empty space + NOTE: the column lines are drawn as a layer behind the NOTE, so they run through it down to
                     the bottom of the box. The NOTE text starts at the WIDTH X HEIGHT column; the lines pass through it. -->
                <div style="flex: 1 1 auto; position: relative; display: flex; flex-direction: column; justify-content: flex-end;">
                    <div style="position: absolute; top: 0; bottom: 0; left: 0; right: 0; display: flex;">
                        <div style="width: 5%;"></div>
                        <div style="width: 14%; <?php echo $gl; ?>"></div>
                        <div style="width: 43%; <?php echo $gl; ?>"></div>
                        <div style="width: 12%; <?php echo $gl; ?>"></div>
                        <div style="width: 12%; <?php echo $gl; ?> border-right: 1px solid #333333;"></div>
                        <div style="width: 14%;"></div>
                    </div>
                    <div class="wrap-any row-keep" style="position: relative; font-size: 10.5px; padding-left: calc(5% + 1px);">
                        <p><span style="padding: 0 4px 0 6px;"><b><u>NOTE:</u></b></span></p>
                        <p style="padding-top: 5px;"><span style="padding: 0 4px 0 6px;"><?php echo !empty($bill_entry['note_line_1']) ? $bill_entry['note_line_1'] : '&nbsp;'; ?></span></p>
                        <p><span style="padding: 0 4px 0 6px;"><?php echo !empty($bill_entry['note_line_2']) ? $bill_entry['note_line_2'] : '&nbsp;'; ?></span></p>
                        <p><span style="padding: 0 4px 0 6px;"><?php echo !empty($bill_entry['note_line_3']) ? $bill_entry['note_line_3'] : '&nbsp;'; ?></span></p>
                        <p style="font-size: 12px; padding-bottom: 5px; margin-top: 15px;">
                            <span style="padding: 0 4px 0 6px;"><b><?php echo $bill_footer[2]['bill_footer_content'];?></b></span>
                        </p>
                    </div>
                </div>
            </div>
            <!-- ==================================================================================== -->
            <div class="row-keep" style="display: flex; ">
                <div style="flex: 1 1 0; min-width: 0; margin-top: 5px; font-size: 10.5px;">
                    <p><?php echo $bill_footer[3]['bill_footer_content'];?></p>
                    <p><?php echo $bill_footer[4]['bill_footer_content'];?></p>

                    <div style="display: flex;  margin-top: 15px;">
                        <div style="width: 17%; text-align: left; white-space: nowrap;">Total Rupees</div>
                        <div style="width: 83%; text-align: left; padding-right: 5px; border-bottom: 1px solid #333333;">
                            <b><?php echo ucwords(numberToWords(round($bill_entry['total_taxable_value']))); ?>&nbsp;Only.</b>
                        </div>
                    </div>

                    <div style="display: flex;  margin-top: 5px;">
                        <div style="width: 17%; text-align: left; white-space: nowrap;">
                            <p>&nbsp;</p>
                            <p>Challan No.</p>

                        </div>
                        <div style="width: 83%; text-align: left; padding-right: 5px; border-bottom: 1px solid #333333;">
                            <p>
                                <?php
                                $challan_no_count = count($challan_details);
                                echo tax_invoice_challan_text($challan_details);
                                ?>
                            </p>
                            <b>
                                <?php
                                if ($challan_no_count > 1) {
                                    echo "( Total " . $challan_no_count . " Challan Nos )";
                                } else {
                                    echo "( Total " . $challan_no_count . " Challan No )";
                                }
                                ?>
                            </b>
                        </div>
                    </div>

                    <div style="display: flex;  margin-top: 10px;">
                        <div style="width: 17%; text-align: left; white-space: nowrap;">
                            <p>Our PAN. :</p>
                        </div>
                        <div style="width: 83%; text-align: left; padding-right: 5px;">
                            <p><?php echo $company_details['pan_no']; ?></p>
                        </div>
                    </div>

                    <div style="display: flex;">
                        <div style="width: 17%; text-align: left; white-space: nowrap;">
                            <p><b>Our GSTIN. : </b></p>
                        </div>
                        <div style="width: 83%; text-align: left; padding-right: 5px; display: flex; white-space: nowrap;">
                            <p><b><?php echo $company_details['gstin']; ?></b></p>
                            <?php if (!empty($company_details['msme'])): ?>
                            <!-- MSME (Udyam) No. on the same line as GSTIN, after a gap -->
                            <p style="margin-left: 30px;"><b>MSME :&nbsp;&nbsp;<?php echo htmlspecialchars($company_details['msme']); ?></b></p>
                            <?php endif; ?>
                        </div>
                    </div>


                </div>
                <div style="flex: 0 0 auto; text-align: center; margin-top: 5px; padding-left: 10px; padding-right: 18px; font-size: 10px;">
                    <p style="text-align: right; margin-right: -18px;"><b>E. & O.E.</b></p>
                    <p style="margin-top: 45px; white-space: nowrap;">For Showlite Aluminium Industries (P) Ltd.</p>
                </div>
            </div>
        </div>
    </section>
</body>

</html>