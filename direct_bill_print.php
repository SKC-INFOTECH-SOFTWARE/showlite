<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "number_to_words_inr.php";

// =========================================================================
// SELECT `challan_id`, `challan_no`, `challan_date`, `client_id`, `site_id`, `work_order_id`, `challan_for_id`, `vehicle_id`, `total_this_challan`, `grand_total_area_sqft`, `total_frame`, `total_shutter`, `grand_total_frame_shutter`, `grand_total_frame_shutter_qty`, `grand_total_glass_qty`, `created_at`, `updated_at` FROM `challans` WHERE 1
if (isset($_GET['challan_id']) && !empty($_GET['challan_id'])) {
    $challan_id = $_GET['challan_id'];

    $sql000 = "SELECT challan_no,challan_date FROM challans WHERE challan_id = ?";
    $stmt000 = $conn->prepare($sql000);
    $stmt000->bind_param("i", $challan_id);
    $stmt000->execute();
    $result000 = $stmt000->get_result();
    $challan_data = $result000->fetch_assoc();
    $stmt000->close();
}

// =========================================================================
// SELECT `bill_footer_id`, `line_no`, `bill_footer_content` FROM `bill_footer_master` WHERE 1
$sql00 = "SELECT `bill_footer_id`, `line_no`, `bill_footer_content` FROM `bill_footer_master` WHERE 1";
$stmt00 = $conn->prepare($sql00);
$stmt00->execute();
$result00 = $stmt00->get_result();
$bill_footer = $result00->fetch_all(MYSQLI_ASSOC);
$stmt00->close();

// Header lines for the DESCRIPTION column heading of the item table, in line order.
$sql_header = "SELECT `line_no`, `bill_footer_content` FROM `bill_footer_master` WHERE `position` = 'header' ORDER BY `line_no`";
$stmt_header = $conn->prepare($sql_header);
$stmt_header->execute();
$bill_header_lines = $stmt_header->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_header->close();


// =========================================================================
// Fetch company details
$sql0 = "SELECT * FROM company_details_master WHERE 1";
$stmt0 = $conn->prepare($sql0);
$stmt0->execute();
$result0 = $stmt0->get_result();
$company_details = $result0->fetch_assoc();
$stmt0->close();
// =========================================================================
// Fetch tax details
$sql_tax = "SELECT `bill_header_tax_id`, `tax_head`, `cgst`, `cgst_desc`, `sgst`, `sgst_desc`, `igst`, `igst_desc`, `utgst`, `utgst_desc`, `is_active`
            FROM `bill_header_tax_master`
            WHERE is_active = 1
            LIMIT 1";
$stmt_tax = $conn->prepare($sql_tax);
$stmt_tax->execute();
$result_tax = $stmt_tax->get_result();
$tax_details = $result_tax->fetch_assoc();
$stmt_tax->close();

// Fetch bill entry details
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
                wo.work_order_no AS work_order_no,
                wo.work_order_date AS work_order_date,
                bhm.bill_header AS bill_header,
                bhm.description AS bill_header_description,
                be.taxable_value_for_gst AS taxable_value_for_gst,
                be.cgst_value AS cgst_value,
                be.sgst_value AS sgst_value,
                be.igst_value AS igst_value,
                be.utgst_value AS utgst_value,
                (be.taxable_value_for_gst + be.cgst_value + be.sgst_value + be.igst_value + be.utgst_value) AS total_taxable_value,
                be.note_line_1,
                be.note_line_2,
                be.note_line_3,
                be.direct_order_no,
                be.bill_no,
                be.bill_date
            FROM bill_entries be
            LEFT JOIN client_master cm ON be.client_id = cm.client_id
            LEFT JOIN site_master sm ON be.site_id = sm.site_id
            LEFT JOIN work_orders wo ON be.work_order_id = wo.work_order_id
            LEFT JOIN bill_header_master bhm ON be.bill_header_id = bhm.bill_header_id
            WHERE be.bill_entry_id = ? AND be.bill_through = 'DIRECT'";
    $stmt1 = $conn->prepare($sql1);
    $stmt1->bind_param("i", $bill_entry_id);
    $stmt1->execute();
    $result1 = $stmt1->get_result();
    $bill_entry = $result1->fetch_assoc();
    $stmt1->close();

    // A bill with IGST prints one IGST line; any other prints CGST + SGST.
    // (A bill saved before the GST switch existed may hold CGST, SGST and IGST together: it keeps the
    // CGST + SGST layout and total it always printed.)
    $is_igst_bill = (float)($bill_entry['igst_value'] ?? 0) > 0
        && (float)($bill_entry['cgst_value'] ?? 0) == 0 && (float)($bill_entry['sgst_value'] ?? 0) == 0;
    $bill_entry['total_taxable_value'] = (float)$bill_entry['taxable_value_for_gst']
        + ($is_igst_bill ? (float)$bill_entry['igst_value'] : (float)$bill_entry['cgst_value'] + (float)$bill_entry['sgst_value'] + (float)$bill_entry['utgst_value']);
    $igst_rate_shown = ((float)($tax_details['igst'] ?? 0) > 0) ? $tax_details['igst'] : ((float)($tax_details['cgst'] ?? 0) + (float)($tax_details['sgst'] ?? 0));


    // ====================================================================================================
    // SELECT `bill_entry_details_id`, `bill_entry_id`, `width`, `height`, `description`, `unit_rate`, `quantity`, `value` FROM `bill_entry_details` WHERE 1
    // Fetch bill entry details
    $sql2 = "SELECT
                bed.width,
                bed.height,
                bed.description,
                bed.unit_rate,
                bed.quantity,
                bed.value,
                bed.row_type
            FROM
                bill_entry_details bed
            WHERE
                bed.bill_entry_id = ?";
    $stmt2 = $conn->prepare($sql2);
    $stmt2->bind_param("i", $bill_entry_id);
    $stmt2->execute();
    $result2 = $stmt2->get_result();
    $bill_entry_details = $result2->fetch_all(MYSQLI_ASSOC);
    $stmt2->close();


    // ====================================================================================================
    // Fetch challan details
    $sql3 = "SELECT DISTINCT
                c.challan_no,
                c.challan_date
            FROM bill_summary bs
            JOIN bill_summary_challan bsc ON bsc.bill_summary_id = bs.bill_summary_id
            LEFT JOIN challans c ON bsc.challan_id = c.challan_id
            WHERE bs.bill_entry_id = ?
            ORDER BY c.challan_date, c.challan_no";
    $stmt3 = $conn->prepare($sql3);
    $stmt3->bind_param("i", $bill_entry_id);
    $stmt3->execute();
    $result3 = $stmt3->get_result();
    $challan_details = $result3->fetch_all(MYSQLI_ASSOC);
    $stmt3->close();


    // ====================================================================================================

    // ====================================================================================================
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
           tax_invoice_print.php -- without this an element with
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

        /* Verdana/Tahoma mix: Verdana for regular body text, Tahoma for
           bold/emphasis text. Matches tax_invoice_print.php. */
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

        .print_page {
            width: 21cm;
            height: 29.7cm;
            position: absolute;
            left: 50%;
            transform: translate(-50%, 0);
            box-sizing: border-box;
            padding: 0.6cm 0.8cm 1.27cm 1.27cm;
            background-color: white;
        }

        #page_margin {
            position: relative;
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        /* ---- Floating print button (screen only), same as tax_invoice_print.php ---- */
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
            }

            .print_page {
                width: 21cm;
                height: 29.7cm;
                border: none;
                position: relative;
                left: 50%;
                transform: translate(-50%, 0);
                padding: 0;
            }

            #page_margin {
                padding: 0.6cm 0.8cm 1.27cm 1.27cm;
                border: none;
                height: calc(29.7cm - 1.87cm);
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

            <div style="display:flex; margin-top: 10px; justify-content: flex-end;">
                <div style="flex: 0 1 auto; white-space: nowrap; font-size: 9.5px;">
                    <p style="text-align: left;"><i class="fa-regular fa-square"></i> Original for Recipient </p>
                    <p style="text-align: left;"><i class="fa-regular fa-square"></i> Duplicate for Transporter </p>
                </div>
                <div style="flex: 0 1 auto; white-space: nowrap; font-size: 9.5px; margin-left: 15px;">
                    <p style="text-align: left;"><i class="fa-regular fa-square"></i> Triplicate for Supplier </p>
                    <p style="text-align: left;"><i class="fa-regular fa-square"></i> Extra Copy </p>
                </div>
            </div>

            <div style="display:flex; margin-top: 10px;">
                <div style="width: 33.33%;"></div>
                <div style="width: 33.33%;">
                    <p style="font-size: 16px; font-weight: 700; text-align: center; font-family: 'Times New Roman', Times, serif;">TAX INVOICE</p>
                </div>
                <div style="width: 33.33%;"></div>
            </div>

            <div style="display: flex; margin-top: 2px;">
                <div style="width: 6%;"></div>
                <div style="width: 64%; display: flex;">
                    <div style="flex: 0 0 auto;">
                        <span style="font-size: 11px;">CUSTOMER</span>
                    </div>
                    <div style="padding-left: 5px; padding-right: 5px;">:</div>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;">Phone : <?php echo $company_details['phone_no']; ?></div>
                </div>
            </div>

            <div style="display: flex; margin-top: 2px;">
                <div style="width: 6%;"></div>
                <div style="width: 64%; display: flex;">
                    <span style="font-size: 11px;"><b><?php echo $bill_entry['client_name'] . " - PAN: " . $bill_entry['client_pan_no']; ?></b></span>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;">Mobile : <?php echo $company_details['phone_no2']; ?></div>
                </div>
            </div>

            <div style="display: flex; margin-top: 2px;">
                <div style="width: 6%;"></div>
                <div style="width: 64%; display: flex;">
                    <span style="font-size: 11px;">OFFICE : <?php echo $bill_entry['client_address']; ?></span>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;">Email : <?php echo $company_details['email']; ?></div>
                </div>
            </div>

            <div style="display: flex;">
                <div style="width: 6%;">
                    <div>&nbsp;</div>
                </div>
                <div style="width: 74%; display: flex;">
                    <span style="font-size: 11px;">&nbsp;</span>
                </div>
                <div style="width: 20%;">
                    <div style="font-size: 12px; text-align:left;">&nbsp;</div>
                </div>
            </div>

            <div style="display: flex; margin-top: 2px;">
                <div style="width: 6%;"></div>
                <div style="width: 74%; display: flex;">
                    <span style="font-size: 11px;">SITE : <?php echo $bill_entry['site_name']; ?></span>
                </div>
                <div style="width: 20%; font-size: 12px;">
                    <div style="display: flex;">
                        <div style="width: 30%;">No.</div>
                        <div style="width: 70%; text-align:left;"><b><?php echo $bill_entry['bill_no']; ?></b></div>
                    </div>
                </div>
            </div>
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 6%;"></div>
                <div style="width: 74%; display: flex;">
                    <span style="font-size: 11px;"><?php echo $bill_entry['site_address']; ?></span>
                </div>
                <div style="width: 20%; font-size: 12px;">
                    <div style="display: flex;">
                        <div style="width: 30%;">Date</div>
                        <div style="width: 70%; text-align:left;"><?php echo $bill_entry['bill_date']; ?></div>
                    </div>
                </div>
            </div>

            <div style="display: flex; margin-top: 2px;">
                <div style="width: 6%;"></div>
                <div style="width: 44%; display: flex;">
                    <span style="font-size: 11px;"><b>BUYER'S GSTIN : <?php echo $bill_entry['client_gstin']; ?></b></span>
                </div>
                <div style="width: 50%;">
                    <div style="font-size: 12px; text-align:left;">STATE : <?php echo $bill_entry['site_state']; ?></div>
                </div>
            </div>

            <div style="display: flex; justify-content: center; margin-top: 8px;">
                <div style="display: inline-block; text-align: center;">
                    <!-- Shrink-wrapped to the company name's width, so "To" (left-aligned inside
                         it) sits exactly above the name's first letter while the name stays centred. -->
                    <div style="display: inline-block; text-align: left;">
                        <p style="font-size: 11px; margin: 0;"><b>To</b></p>
                        <p style="font-size: 21px; font-weight: 700; margin: 2px 0 0 0; font-family: 'Times New Roman', Times, serif;">
                            <?php echo $company_details['company_name']; ?>
                        </p>
                    </div>
                    <p style="font-size: 11px; margin: 2px 0 0 0;">CIN : <?php echo $company_details['cin']; ?></p>
                    <p style="font-size: 11px; margin: 2px 0 0 0;">Regd. Office: <?php echo $company_details['regd_office']; ?></p>
                    <p style="font-size: 11px; margin: 2px 0 0 0;">Addin. Office: <?php echo $company_details['addin_office']; ?></p>
                </div>
            </div>

            <div style="display: flex; margin-top: 8px;">
                <div style="width: 70%; display: flex;">
                    <span style="font-size: 10.5px;">Your Order No.&nbsp;&nbsp;&nbsp;&nbsp;<b style="font-size:11px;"><?php echo $bill_entry['bill_no']; ?>,&nbsp;&nbsp;&nbsp;DATE&nbsp;:&nbsp;<?php echo $bill_entry['bill_date']; ?></b></span>
                </div>
            </div>
            <div style="margin-top: 10px; width: 100%; flex: 1 1 auto; min-height: 570px; border: 1px solid #333; display: flex; flex-direction: column; box-sizing: border-box;">
                <div style="display: flex; align-items: stretch; border-bottom: 1px solid #333333;">
                    <div style="width: 7%; display: flex; align-items: center; justify-content: center; text-align: center;">
                        <p><b>Item No.</b></p>
                    </div>
                    <div style="width: 14%; display: flex; align-items: center; justify-content: center; text-align: center; border-left: 1px solid #333333;">
                        <p style="font-size: 10.5px;">WIDTH X HEIGHT</p>
                    </div>
                    <div style="width: 39%; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; border-left: 1px solid #333333; padding: 5px 0;">
                        <?php
                        $header_printed = 0;
                        foreach ($bill_header_lines as $header_line):
                            if ($header_line['bill_footer_content'] === null || trim($header_line['bill_footer_content']) === '') continue;
                        ?>
                            <p style="font-size: 10.5px;<?php echo $header_printed++ > 0 ? ' margin-top: 5px;' : ''; ?>"><?php echo $header_line['bill_footer_content']; ?></p>
                        <?php endforeach; ?>
                    </div>
                    <div style="width: 12%; display: flex; align-items: center; justify-content: center; text-align: center; border-left: 1px solid #333333;">
                        <p style="font-size: 10.5px;">RATE (Rs.)</p>
                    </div>
                    <div style="width: 12%; display: flex; align-items: center; justify-content: center; text-align: center; border-left: 1px solid #333333; border-right: 1px solid #333333;">
                        <p style="font-size: 10.5px;">QTY.</p>
                    </div>
                    <div style="width: 16%; display: flex; align-items: center; justify-content: center; text-align: center;">
                        <p style="font-size: 10.5px;">VALUE (Rs.)</p>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 7%; text-align: center;">
                        <p><b></b></p>
                    </div>
                    <div style="width: 14%; text-align: center; border-left: 1px solid #cdd1cd;">
                        <p style="font-size: 10.5px; margin-top: 5px;"></p>
                    </div>
                    <div style="width: 39%; text-align: left; border-left: 1px solid #cdd1cd;">
                        <p style="font-size: 10.5px; padding-left: 5px; margin-top: 5px;">
                            <?php echo $bill_entry['bill_header_description']; ?>
                        </p>
                    </div>
                    <div style="width: 12%; text-align: center; border-left: 1px solid #cdd1cd;">
                        <p style="font-size: 10.5px; margin-top: 5px;"></p>
                    </div>
                    <div style="width: 12%; text-align: center; border-left: 1px solid #cdd1cd; border-right: 1px solid #cdd1cd;">
                        <p style="font-size: 10.5px; margin-top: 5px;"></p>
                    </div>
                    <div style="width: 16%; text-align: center;">
                        <p style="font-size: 10.5px; margin-top: 5px;"></p>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 7%; text-align: center;">
                        <p><b></b></p>
                    </div>
                    <div style="width: 14%; text-align: center; border-left: 1px solid #cdd1cd;">
                        <p style="font-size: 10.5px; margin-top: 5px;"></p>
                    </div>
                    <div style="width: 39%; text-align: center; border-left: 1px solid #cdd1cd;">
                        <p style="font-size: 12px; padding-left: 5px; margin-top: 15px;">
                            <b>(AS PER DETAILS ATTACHED)</b>
                        </p>
                    </div>
                    <div style="width: 12%; text-align: center; border-left: 1px solid #cdd1cd;">
                        <p style="font-size: 10.5px; margin-top: 5px;">
                            RATE <br> <b><u>EACH</u></b>
                        </p>
                    </div>
                    <div style="width: 12%; text-align: center; border-left: 1px solid #cdd1cd; border-right: 1px solid #cdd1cd;">
                        <p style="font-size: 10.5px; margin-top: 5px;">
                            QTY. <br> <b><u>SETS</u></b>
                        </p>
                    </div>
                    <div style="width: 16%; text-align: center;">
                        <p style="font-size: 10.5px; margin-top: 5px;"></p>
                    </div>
                </div>
                <?php
                $i = 0;
                foreach ($bill_entry_details as $detail) {
                    // Width / height are free text and may be blank.
                    $width = htmlspecialchars(((string)$detail['width'] === '0') ? '' : (string)$detail['width']);
                    $height = htmlspecialchars(((string)$detail['height'] === '0') ? '' : (string)$detail['height']);
                    $description = $detail['description'];
                    // Additional-charge/discount rows carry only a description and amount
                    // (stored width/height/rate = 0, qty = 1), so they get no item number and
                    // blank dimension/rate/qty cells -- same as tax_invoice_print.php.
                    $is_item_row = ($detail['row_type'] ?? 'ITEM') === 'ITEM';
                    $unit_rate = $is_item_row ? number_format(round((float)$detail['unit_rate'])) : '';
                    $quantity = $is_item_row ? $detail['quantity'] : '';
                    $value = $detail['value'];
                    if ($is_item_row) {
                        $i++;
                    }
                ?>
                    <div style="display: flex;">
                        <div style="width: 7%; margin-top: 15px; text-align: center;">
                            <p><?php echo $is_item_row ? $i : ''; ?></p>
                        </div>
                        <div style="width: 14%; text-align: center; border-left: 1px solid #cdd1cd;">
                            <p style="font-size: 10.5px; margin-top: 15px;">
                                <?php if ($is_item_row && ($width !== '' || $height !== '')): ?><?php echo $width; ?>&nbsp;&nbsp;X&nbsp;&nbsp;<?php echo $height; ?><?php endif; ?>
                            </p>
                        </div>
                        <div style="width: 39%; text-align: left; border-left: 1px solid #cdd1cd;">
                            <p style="font-size: 10.5px; padding-left: 5px; margin-top: 15px;">
                                <?php echo $description; ?>
                            </p>
                        </div>
                        <div style="width: 12%; text-align: center; border-left: 1px solid #cdd1cd;">
                            <p style="font-size: 10.5px; margin-top: 15px;">
                                <?php echo $unit_rate; ?>
                            </p>
                        </div>
                        <div style="width: 12%; text-align: center; border-left: 1px solid #cdd1cd; border-right: 1px solid #cdd1cd;">
                            <p style="font-size: 10.5px; margin-top: 15px;">
                                <?php echo $quantity; ?>
                            </p>
                        </div>
                        <div style="width: 16%; text-align: right;">
                            <p style="font-size: 10.5px; margin-top: 15px; padding-right: 5px;">
                                <?php echo number_format(round($value)); ?>
                            </p>
                        </div>
                    </div>
                <?php
                }
                ?>
                <div style="display: flex;">
                    <div style="width: 87%; border-right: 1px solid white; border-left: 1px solid white; border-top: 1px solid white;"></div>
                    <div style="width: 13%; border-top: 1px solid #cdd1cd;"></div>
                </div>
                <div style="display: flex;">
                    <div style="width: 7%; margin-top: 5px; text-align: center;"></div>
                    <div style="width: 14%; text-align: center; border-left: 1px solid #00000000;"></div>
                    <div style="width: 39%; text-align: right; border-left: 1px solid #00000000;"></div>
                    <div style="width: 26%; text-align: left;">
                        <p style="font-size: 12px; padding-bottom: 5px; margin-top: 5px;">
                            <b>Taxable Value for GST</b>
                        </p>
                    </div>
                    <div style="width: 1%; text-align: center;"></div>
                    <div style="width: 13%; text-align: right;">
                        <p style="font-size: 11px; padding-bottom: 5px; margin-top: 5px; padding-right: 5px;">
                            <?php echo number_format(round($bill_entry['taxable_value_for_gst'])); ?>
                        </p>
                    </div>
                </div>
                <div style="display: flex;">
                    <div style="width: 7%; margin-top: 5px; text-align: center;"></div>
                    <div style="width: 14%; text-align: center; border-left: 1px solid #00000000;"></div>
                    <div style="width: 39%; text-align: right; border-left: 1px solid #00000000;"></div>
                    <div style="width: 26%; text-align: left;">
                        <p style="font-size: 10.5px; padding-bottom: 5px; margin-top: 5px;<?php echo $is_igst_bill ? ' border-bottom: 1px solid #333333;' : ''; ?>">
                            <?php if ($is_igst_bill): ?>IGST @ <?php echo $igst_rate_shown; ?>%<?php else: ?>CGST @ <?php echo $tax_details['cgst']; ?>%<?php endif; ?>
                        </p>
                    </div>
                    <div style="width: 1%; text-align: center;"><?php if ($is_igst_bill): ?><p style="font-size: 10.5px; padding-bottom: 5px; margin-top: 5px; border-bottom: 1px solid #333333;">&nbsp;</p><?php endif; ?></div>
                    <div style="width: 13%; text-align: right;">
                        <p style="font-size: 10.5px; padding-bottom: 5px; margin-top: 5px; padding-right: 5px;<?php echo $is_igst_bill ? ' border-bottom: 1px solid #333333;' : ''; ?>">
                            <?php echo number_format(round($is_igst_bill ? $bill_entry['igst_value'] : $bill_entry['cgst_value'])); ?>
                        </p>
                    </div>
                </div>
                <?php if (!$is_igst_bill): ?>
                <div style="display: flex;">
                    <div style="width: 7%; margin-top: 5px; text-align: center;"></div>
                    <div style="width: 14%; text-align: center; border-left: 1px solid #00000000;"></div>
                    <div style="width: 39%; text-align: right; border-left: 1px solid #00000000;"></div>
                    <div style="width: 26%; text-align: left;">
                        <p style="font-size: 10.5px; padding-bottom: 5px; margin-top: 5px; border-bottom: 1px solid #333333;">
                            SGST @ <?php echo $tax_details['sgst']; ?>%
                        </p>
                    </div>
                    <div style="width: 1%; text-align: center;">
                        <p style="font-size: 10.5px; padding-bottom: 5px; margin-top: 5px; border-bottom: 1px solid #333333;">&nbsp;</p>
                    </div>
                    <div style="width: 13%; text-align: right;">
                        <p style="font-size: 10.5px; padding-bottom: 5px; margin-top: 5px; border-bottom: 1px solid #333333; padding-right: 5px;">
                            <?php echo number_format(round($bill_entry['sgst_value'])); ?>
                        </p>
                    </div>
                </div>
                <?php endif; ?>
                <div style="display: flex;">
                    <div style="width: 7%; margin-top: 5px; text-align: center;"></div>
                    <div style="width: 14%; text-align: center; border-left: 1px solid #00000000;"></div>
                    <div style="width: 39%; text-align: right; border-left: 1px solid #00000000;"></div>
                    <div style="width: 26%; text-align: left;">
                        <p style="font-size: 12px; padding-bottom: 5px; margin-top: 5px;">
                            <b>This Bill Value</b>
                        </p>
                    </div>
                    <div style="width: 1%; text-align: center;"></div>
                    <div style="width: 13%; text-align: right;">
                        <p style="font-size: 10.5px; padding-bottom: 5px; margin-top: 5px; padding-right: 5px;">
                            <?php echo number_format(round($bill_entry['total_taxable_value'])); ?>
                        </p>
                    </div>
                </div>
                <div style="display: flex;">
                    <div style="width: 87%; border-right: 1px solid white; border-top: 1px solid white;"></div>
                    <div style="width: 13%; border-top: 1px solid #333333;"></div>
                </div>
                <div style="width:100%; margin-top: auto; font-size: 10.5px; padding-left: 10px;">
                    <p><b><u>NOTE:</u></b></p>
                    <p style="padding-top: 5px;"><?php echo !empty($bill_entry['note_line_1']) ? $bill_entry['note_line_1'] : '&nbsp;'; ?></p>
                    <p><?php echo !empty($bill_entry['note_line_2']) ? $bill_entry['note_line_2'] : '&nbsp;'; ?></p>
                    <p><?php echo !empty($bill_entry['note_line_3']) ? $bill_entry['note_line_3'] : '&nbsp;'; ?></p>
                    <p style="font-size: 12px; padding-bottom: 5px; margin-top: 15px;">
                        <b><?php echo $bill_footer[2]['bill_footer_content']; ?></b>
                    </p>
                </div>
            </div>
            <!-- ==================================================================================== -->
            <div style="display: flex;">
                <div style="width:70%; margin-top: 5px; font-size: 10.5px;">
                    <p><?php echo $bill_footer[3]['bill_footer_content']; ?></p>
                    <p><?php echo $bill_footer[4]['bill_footer_content']; ?></p>

                    <div style="display: flex; margin-top: 15px;">
                        <div style="width: 15%; text-align: left; padding-left: 5px;">Total Rupees</div>
                        <div style="width: 85%; text-align: left; padding-right: 5px; border-bottom: 1px solid #333333;">
                            <b><?php echo ucwords(numberToWords(round($bill_entry['total_taxable_value']))); ?>&nbsp;Only.</b>
                        </div>
                    </div>

                    <div style="display: flex; margin-top: 5px;">
                        <div style="width: 15%; text-align: left; padding-left: 5px;">
                            <p>&nbsp;</p>
                            <p>Challan No.</p>
                        </div>
                        <div style="width: 85%; text-align: left; padding-right: 5px; border-bottom: 1px solid #333333;">
                            <p>
                                <?php
                                $challan_no_count = 0;
                                foreach ($challan_details as $challan) {
                                    $no_challan = $challan['challan_no'];
                                    $date_challan = $challan['challan_date'];
                                    echo $no_challan . " Dated. " . $date_challan . ", ";
                                    $challan_no_count++;
                                }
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

                    <div style="display: flex; margin-top: 10px;">
                        <div style="width: 15%; text-align: left; padding-left: 5px;">
                            <p>Our PAN. :</p>
                        </div>
                        <div style="width: 85%; text-align: left; padding-right: 5px;">
                            <p><?php echo $company_details['pan_no']; ?></p>
                        </div>
                    </div>

                    <div style="display: flex;">
                        <div style="width: 15%; text-align: left; padding-left: 5px;">
                            <p><b>Our GSTIN. : </b></p>
                        </div>
                        <div style="width: 85%; text-align: left; padding-right: 5px;">
                            <p><b><?php echo $company_details['gstin']; ?></b></p>
                        </div>
                    </div>
                </div>
                <div style="width:30%; text-align: center; margin-top: 5px; font-size: 10.5px;">
                    <p><b>E. & O.E.</b></p>
                    <p style="margin-top: 45px;">For Showlite Aluminium Industries (P) Ltd.</p>
                </div>
            </div>
        </div>
    </section>
</body>

</html>
