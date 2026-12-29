<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "./config/challan_unit_label.php";

if (!function_exists('challan_print_text')) {
    function challan_print_text($value) {
        $value = (string) $value;
        do {
            $previous = $value;
            $value = htmlspecialchars_decode($value, ENT_QUOTES | ENT_HTML5);
        } while ($value !== $previous);
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('challan_print_trim')) {
    function challan_print_trim($value, $length) {
        $value = (string) $value;
        do {
            $previous = $value;
            $value = htmlspecialchars_decode($value, ENT_QUOTES | ENT_HTML5);
        } while ($value !== $previous);
        return htmlspecialchars(mb_substr($value, 0, $length), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('format_eway_inr')) {
    function format_eway_inr($value) {
        $number = (string) (int) round($value);
        $lastThree = substr($number, -3);
        $rest = substr($number, 0, -3);
        if ($rest !== '') {
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $number = $rest . ',' . $lastThree;
        }
        return $number;
    }
}

// challan header lines ================================================
$challan_header_query = "SELECT * FROM master_challan_table_header WHERE header_for='MATERIALS' AND is_active=1 LIMIT 1";
$stmt_c_h = $conn->prepare($challan_header_query);
$stmt_c_h->execute();
$result_c_h = $stmt_c_h->get_result();
$challan_header = $result_c_h->fetch_assoc();


// company details ================================================
$query = "SELECT * FROM company_details_master";
$stmt = $conn->prepare($query);
$stmt->execute();
$result = $stmt->get_result();
$company_details = $result->fetch_assoc();

// challan notes ================================================
$query_note = "SELECT * FROM challan_notes_master WHERE 1";
$stmt_note = $conn->prepare($query_note);
$stmt_note->execute();
$result_note = $stmt_note->get_result();
$packing_notes = [];
while ($row = $result_note->fetch_assoc()) {
    $packing_notes[] = $row;
}

$show_eway_bill = isset($_GET['eway_bill']) && $_GET['eway_bill'] === 'true';
$eway_bill_value = 0;

if (isset($_GET['challan_id'])) {
    $challan_id = $_GET['challan_id'];

    if ($show_eway_bill) {
        $stmt_eway = $conn->prepare("SELECT eway_bill_value FROM challans WHERE challan_id = ?");
        $stmt_eway->bind_param("i", $challan_id);
        $stmt_eway->execute();
        $eway_row = $stmt_eway->get_result()->fetch_assoc();
        $eway_bill_value = $eway_row ? (float)$eway_row['eway_bill_value'] : 0;
        $stmt_eway->close();
    }

    // challan type ================================================
    $stmt1 = $conn->prepare(
        "SELECT 
            cfm.challan_related_to, cfm.challan_for, cfm.default_unit, cfm.top_display_note
        FROM challans c
        JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
        WHERE c.challan_id = ? "
    );
    $stmt1->bind_param("i", $challan_id);
    $stmt1->execute();
    $result1 = $stmt1->get_result();
    $challan_details1 = $result1->fetch_assoc();
    $challan_type = $challan_details1['challan_related_to'];
    $challan_for = $challan_details1['challan_for'];
    $default_unit = $challan_details1['default_unit'];
    $top_display_note = challan_print_text($challan_details1['top_display_note']);

    if($challan_type =='MATERIALS'){
        $select_query = "SELECT * FROM master_challan_table_header WHERE header_for='MATERIALS' AND is_active=1";
        $stmt_select = $conn->prepare($select_query);
        $stmt_select->execute();
        $result_select = $stmt_select->get_result();
        $challan_header = $result_select->fetch_assoc();
    }

    // challan main  ================================================
    $query_1 = "SELECT
                    c.challan_no,
                    c.challan_date,
                    cm.name as client_name,
                    cm.address as client_address,
                    cm.state as client_state,
                    cm.state_code as client_state_code,
                    cm.gstin as client_gstin,
                    cm.pan_no as client_pan_no,
                    sm.site_name,
                    sm.site_address,
                    wo.work_order_no,
                    wo.work_order_date,
                    vm.model_name as vehicle_model,
                    vm.registration_no

                FROM challans as c
                LEFT JOIN client_master as cm ON c.client_id = cm.client_id
                LEFT JOIN site_master as sm ON c.site_id = sm.site_id
                LEFT JOIN work_orders as wo ON c.work_order_id = wo.work_order_id
                LEFT JOIN vehicle_master as vm ON c.vehicle_id = vm.vehicle_id
                WHERE c.challan_id = ?";
    $stmt_1 = $conn->prepare($query_1);
    $stmt_1->bind_param("i", $challan_id);
    $stmt_1->execute();
    $result_1 = $stmt_1->get_result();
    $row_1 = $result_1->fetch_assoc();

    // challan details content ================================================
    $query_details = "SELECT 
                        cd.challan_detail_id,
                        cd.window_no,
                        cd.this_challan,
                        cd.pcs_for_window,
                        cd.remarks,
                        cd.total_area_sqft,
                        cd.total_glass_qty,
                        cd.frame,
                        cd.shutter,
                        cd.frame_shutter,
                        cd.total_frame_shutter_qty,
                        cd.location,
                        cd.description,
                        wod.work_order_detail_id,
                        wod.width,
                        wod.height,
                        wod.location as work_order_location,
                        wod.description as work_order_description,
                        wod.short_description as work_order_short_description,
                        wod.short_description,
                        wod.area_sft,
                        wod.quantity,
                        wod.unit_rate,
                        wod.total_amount,
                        gt.glass_type

                    FROM challan_details as cd
                    LEFT JOIN work_order_details as wod ON cd.work_order_detail_id = wod.work_order_detail_id
                    LEFT JOIN glass_type_master as gt ON cd.glass_type_id = gt.glass_type_id
                    WHERE cd.challan_id = ?";
    $stmt_details = $conn->prepare($query_details);
    $stmt_details->bind_param("i", $challan_id);
    $stmt_details->execute();
    $result_details = $stmt_details->get_result();
    $challan_details = [];
    while ($row_details = $result_details->fetch_assoc()) {
        $challan_details[] = $row_details;
    }

    // challan packing notes ================================================
    $query_note1 = "SELECT * FROM challan_packing_note WHERE challan_id=?";
    $stmt_note1 = $conn->prepare($query_note1);
    $stmt_note1->bind_param("i", $challan_id);
    $stmt_note1->execute();
    $result_note1 = $stmt_note1->get_result();
    $challan_packing_notes = [];
    while ($row1 = $result_note1->fetch_assoc()) {
        $challan_packing_notes[] = $row1;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delivery Challan</title>
    <style>
        /* Normalizes the box model across every element. Without
           this, an element with width:X% PLUS a border renders wider
           than X% (border is added on top of the width instead of
           being absorbed inside it). Only the very first header row
           (SL.No / header text / QUANTITY) had box-sizing:border-box
           set explicitly — every other bordered row in this file
           didn't, so different rows computed slightly different
           actual widths and the vertical grid lines didn't line up
           row-to-row. This single rule fixes that everywhere at once
           without touching any of the existing percentages/spacing. */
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
           labels and totals from wrapping in the same space as before). */
        b, strong, u {
            font-family: Tahoma, Verdana, sans-serif;
        }

        @page {
            size: A4;
            margin: 0.9cm 1.2cm 0.6cm;
            background-color: white;
        }

        p {
            margin: 0;
            padding: 0;
            font-size: 10.5px;
        }
        /* Item rows (SL.No, details, quantity): one smaller size so columns like REMARKS fit; a word too long
           for its column breaks inside the cell instead of running over the border. */
        .ch-data-row, .ch-data-row div, .ch-data-row p { font-size: 10.5px; }
        .ch-data-row div { overflow-wrap: anywhere; }
        /* Item box: rows are as high as their text (1px = never stretched); only the blank .ch-fill rows stretch. */
        .ch-head, .ch-foot, .ch-data-row, .ch-note-row { height: 1px; }
        .ch-items { height: 262px; }   /* room for 16 rows of 16px (MAX_DETAIL_ROWS on the entry / details pages) + 6px */
        .ch-fill td { padding: 0; }
        .ch-fill div { height: 1px; }
        /* Quantity: the unit's box is as wide as the longest unit on the challan (hidden ::after copy in the TOTAL's font,
           the widest), so digits end and units start at the same place in every row and in the TOTAL. HTML from
           challan_qty_html(). */
        .qty-unit { display: inline-grid; margin-left: 4px; text-align: left; }
        .qty-unit > span { width: 0; }
        .qty-unit::after { content: attr(data-unit); height: 0; overflow: hidden; visibility: hidden; font: bold 11.5px Tahoma, Verdana, sans-serif; }
        /* Consignee block: W.O. No / Date (right) takes 32%, or more when the W.O. No is long (it never breaks). The
           address (left) gets all the rest, so that it stays on one line with its pincode. */
        .hdr-left { flex: 1 1 0; min-width: 0; }
        .hdr-right { flex: 0 0 auto; width: auto !important; min-width: 32%; margin-left: 6px; }   /* grows when the W.O. No needs more room */
        .hdr-right .hdr-val { flex: 0 0 auto; }
        /* Regd.Office / Place of Despatch rows: Email / Phones take only the room they need, the address gets the rest */
        .co-aside { flex: 0 0 auto; width: auto !important; padding-left: 8px; white-space: nowrap; }
        .hdr-val { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
        .print_page {
            width: 21cm;
            height: 29.7cm;
            position: absolute;
            left: 50%;
            transform: translate(-50%, 0);
            box-sizing: border-box;
            padding: 0.9cm 1.2cm 0.6cm;
            background-color: white;
        }
        #page_margin {
            position: relative;
            height: 100%;
            
        }

        /* ---- Floating print button (screen only) ---- */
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
            /* Fluid layout: page margins come from @page (and the browser's own
               Margins / Scale print settings) instead of a hard-coded A4 box. */
            .print_page {
                position: static;
                width: auto;
                height: auto;
                border: none;
                transform: none;
                left: auto;
                padding: 0;
            }
            #page_margin {
                padding: 0;
                border: none;
                height: auto;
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
            <div style="font-size: 11px;">
            <!-- Consignee -->
            <div>
                <p style="text-align: right;">Original for Consignee / Transporter's Copy / Consigner's Copy</p>
            </div>
            <!-- DELIVERY CHALLAN challan_no challan_date -->
            <div style="display:flex;   margin-top: 10px;">
                <div style="width: 33.33%;">
                    <img src="./dist/assets/img/logo.jpg" width="55px" alt="logo">
                </div>
                <div style="width: 33.33%;">
                    <p style="font-size: 15.5px; font-weight: 700; text-align: center; font-family: Tahoma, Verdana, sans-serif;">DELIVERY CHALLAN</p>
                </div>
                <div style="width: 4%;"></div>
                <div style="width: 29.33%;">
                    <div>
                        <div style="display:flex;">
                            <div style="width: 80px; flex-shrink: 0; text-align: left; white-space: nowrap;">Challan No</div>
                            <div style="width: 10px; flex-shrink: 0; text-align: left;">:</div>
                            <div style="text-align: left; padding-left: 4px; white-space: nowrap;"><b><?php echo challan_print_text($row_1['challan_no']);?></b></div>
                        </div>
                        <div style="display:flex;">
                            <div style="width: 80px; flex-shrink: 0; text-align: left; white-space: nowrap;">Challan Date</div>
                            <div style="width: 10px; flex-shrink: 0; text-align: left;">:</div>
                            <div style="text-align: left; padding-left: 4px; white-space: nowrap;"><?php echo date('d/m/Y', strtotime($row_1['challan_date']));?></div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- company_name -->
            <div style="width:100%">
                <p style="font-size: 17.5px; font-weight: 700; text-align: left; font-family: 'Times New Roman', Times, serif;">
                    <?php echo challan_print_text($company_details['company_name']);?>
                </p>
            </div>
            <!-- regd_office  email =========================================-->
            <div style="display: flex; margin-top: 2px;">
                <div class="hdr-left" style="width: 70%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;">
                        <span style="font-size: 11px; font-weight: 700!important;">Regd.Office</span>
                    </div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px; font-weight: 700!important;">
                        :
                    </div>
                    <div class="hdr-val">
                        <?php echo challan_print_text($company_details['regd_office']);?>
                    </div>
                </div>
                <div class="co-aside" style="width: 30%;">
                    <div style="text-align:right;">Email : <?php echo challan_print_text($company_details['email']);?></div>
                </div>
            </div>
            <!-- place_of_despatch  phone_no -->
            <div style="display: flex; margin-top: 2px;">
                <div class="hdr-left" style="width: 70%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;">
                        <span style="font-size: 11px; font-weight: 700!important;">Place of Despatch</span>
                    </div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px; font-weight: 700!important;">
                        :
                    </div>
                    <div class="hdr-val">
                       <?php echo challan_print_text($company_details['place_of_despatch']);?>
                    </div>
                </div>
                <div class="co-aside" style="width: 30%;">
                    <div style="text-align:right;">Phones : <?php echo challan_print_text($company_details['phone_no']);?></div>
                </div>
            </div>
            <!-- state state_code -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;">
                        <span style="font-size: 11px; font-weight: 700!important;">State</span>
                    </div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px; font-weight: 700!important;">
                        :
                    </div>
                    <div>
                       <?php echo challan_print_text($company_details['state']);?>, State Code : <?php echo challan_print_text($company_details['state_code']);?>
                    </div>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;"></div>
                </div>
            </div>
            <!-- gst - cin - pan_no -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;">
                        <span style="font-size: 11px; font-weight: 700!important;">GSTIN</span>
                    </div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px; font-weight: 700!important;">
                        :
                    </div>
                    <div style="display: flex; width: 100%;">
                        <div style="width: 35%; white-space: nowrap;"><b><?php echo challan_print_text($company_details['gstin']);?></b></div>
                        <div style="width: 65%; text-align: left; white-space: nowrap;">CIN : <?php echo challan_print_text($company_details['cin']);?></div>
                    </div>
                </div>
                <div style="width: 30%; ">
                    <div style="text-align:right;">
                        PAN : <?php echo challan_print_text($company_details['pan_no']);?>
                    </div>
                </div>
            </div>
            <!-- msme (parallel to CIN, same row layout, empty GSTIN/PAN slots) -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;"></div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px;"></div>
                    <div style="display: flex; width: 100%;">
                        <div style="width: 35%; white-space: nowrap;"></div>
                        <div style="width: 65%; text-align: left; white-space: nowrap;">MSME : <?php echo challan_print_text($company_details['msme'] ?? '');?></div>
                    </div>
                </div>
                <div style="width: 30%; "></div>
            </div>
            <!-- Consignee Details ======================================= -->
            <div style="width:100% ; font-size: 11px;">
                <b><u> Consignee Details : </u></b>
            </div>
            <!-- client_name client_pan_no-->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;">
                        <span style="font-size: 11px;">Name</span>
                    </div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px;">
                        :
                    </div>
                    <div style="font-size: 11px;">
                        <b><?php echo challan_print_text($row_1['client_name']);?></b>
                        <!-- <?php echo" - PAN : ".challan_print_text($row_1['client_pan_no']);?> -->
                    </div>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;"></div>
                </div>
            </div>
            <!-- client_address ---------WORK ORDER NO -->
            <div style="display: flex; margin-top: 2px;">
                <div class="hdr-left" style="width: 68%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;">
                        <span style="font-size: 11px;">Office Address</span>
                    </div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px;">
                        :
                    </div>
                    <div class="hdr-val">
                        <?php echo challan_address_html($row_1['client_address']);?>
                    </div>
                </div>
                <div class="hdr-right" style="width: 32%; padding-left: 0;">
                    <div style="display:flex;">
                        <div style="width: 60px; padding-right: 2px; flex-shrink: 0; text-align: left; white-space: nowrap;"><span style="font-size: 9px; font-weight: bold;">W. O. NO.</span></div>
                        <div style="width: 7px; flex-shrink: 0; text-align: left; font-weight: bold;">:</div>
                        <div class="hdr-val" style="text-align: left; padding-left: 3px; white-space: nowrap; overflow-wrap: normal;"><span style="font-size: 10px;"><?php echo challan_print_text($row_1['work_order_no']);?></span></div>
                    </div>
                </div>
            </div>
            <!-- Delivery At (Site) -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;">
                        <span style="font-size: 11px;">Delivery At (Site)</span>
                    </div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px;">
                        :
                    </div>
                    <div>
                       <?php echo challan_print_text($row_1['site_name']);?>
                    </div>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;"></div>
                </div>
            </div>
            <!-- Site Address--------WORK ORDER DATE -->
            <div style="display: flex; margin-top: 2px;">
                <div class="hdr-left" style="width: 68%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;">
                        <span style="font-size: 11px;">Site Address</span>
                    </div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px;">
                        :
                    </div>
                    <div class="hdr-val">
                       <?php echo challan_address_html($row_1['site_address']);?>
                    </div>
                </div>
                <div class="hdr-right" style="width: 32%; padding-left: 0;">
                        <div style="display:flex;">
                             <div style="width: 60px; padding-right: 2px; flex-shrink: 0; text-align: left; white-space: nowrap;"><span style="font-size: 9px; font-weight: bold;">W. O. DATE</span></div>
                             <div style="width: 7px; flex-shrink: 0; text-align: left; font-weight: bold;">:</div>
                             <div class="hdr-val" style="text-align: left; padding-left: 3px; white-space: nowrap;"><span style="font-size: 10px;"><?php echo date('d/m/Y', strtotime($row_1['work_order_date']));?></span></div>
                        </div>
                </div>
            </div>
            <!-- State client_state  client_state_code -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;">
                        <span style="font-size: 11px;">State</span>
                    </div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px;">
                        :
                    </div>
                    <div>
                       <?php echo challan_print_text($row_1['client_state']);?>, State Code : <?php echo challan_print_text($row_1['client_state_code']);?>
                    </div>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;"></div>
                </div>
            </div>
            <!-- GSTIN client_gstin -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 112px; flex-shrink: 0; white-space: nowrap;">
                        <span style="font-size: 11px;"><b>GSTIN</b></span>
                    </div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px;">
                        :
                    </div>
                    <div style="font-size: 11px;">
                      <b><?php echo challan_print_text($row_1['client_gstin']);?></b>
                    </div>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;"></div>
                </div>
            </div>
</div>
            <!-- Converted to a real <table> so the SL.No / content / QUANTITY
                 columns share ONE column-width calculation for every row.
                 Stacked flex divs (the old approach) each compute widths
                 independently, so percentage-to-pixel rounding can drift by
                 a pixel from row to row over a tall page — that drift is
                 what showed up as misaligned/broken borders. A table with
                 border-collapse + a shared colgroup can't drift: every row
                 is guaranteed the same column widths by construction.
                 Width: 2px less than the page, because the right border of a
                 collapsed table is drawn just outside the table's width, and the
                 print cuts off everything outside the page area.
                 Height: header, room for 16 item rows, 10 packing notes, last
                 row. The items and the notes each end with a blank row (.ch-fill)
                 that takes the space left over, so a description that needs a
                 second line uses blank space before it makes the box taller. -->
            <table style="width: calc(100% - 2px); height: 585px; margin-top: 6px; border: 1px solid #000000; border-collapse: collapse; table-layout: fixed;">
                <colgroup>
                    <col style="width: 6%;">
                    <col style="width: 84%;">
                    <col style="width: 10%;">
                </colgroup>
                <tbody class="ch-head">
                <!-- Header row: SL.No / DESCRIPTION OF MATERIALS / QUANTITY -->
                <tr>
                    <td style="border-right: 1px solid #000000; border-bottom: 1px solid #000000; text-align: center; vertical-align: middle;">
                        <b>SL.No.</b>
                    </td>
                    <td style="border-right: 1px solid #000000; border-bottom: 1px solid #000000; text-align: center; vertical-align: middle; padding-top: 2px; padding-bottom: 2px;">
                        <p style="font-size: 11.5px; margin: 0;"><?php echo ($challan_header['line_1'] ?? '') !== '' ? challan_print_text($challan_header['line_1']) : '&nbsp;';?></p>
                        <p style="font-size: 11.5px; margin: 0;"><?php echo ($challan_header['line_2'] ?? '') !== '' ? challan_print_text($challan_header['line_2']) : '&nbsp;';?></p>
                        <p style="font-size: 11.5px; margin: 0;"><b><?php echo ($challan_header['line_3'] ?? '') !== '' ? challan_print_text($challan_header['line_3']) : '&nbsp;';?></b></p>
                    </td>
                    <td style="border-bottom: 1px solid #000000; text-align: center; vertical-align: middle; padding: 2px 1px;">
                        <b style="font-size: 10.5px; word-break: break-word;">QUANTITY</b>
                    </td>
                </tr>

                <!-- top_display_note / challan_type row -->
                <tr>
                    <td style="text-align: center; vertical-align: top;">
                        <p style="margin-top: 5px; margin-bottom: 5px;"> </p>
                    </td>
                    <td style="border-right: 1px solid #000000; border-left: 1px solid #000000; text-align: left; vertical-align: top;">
                        <p style="margin-top: 5px; margin-bottom: 5px;padding-left: 5px;"> 
                            <?php echo $top_display_note;?> <b><?php echo $challan_for;?></b>
                        </p>
                    </td>
                    <td style="text-align: center; vertical-align: top;">
                        <p style="margin-top: 5px; margin-bottom: 5px;"> </p>
                    </td>
                </tr>

                <!-- W.NO / WIDTH / X / HEIGHT / LOCATION / DESCRIPTION / REMARKS header -->
                <tr>
                    <td style="border-right: 1px solid #000000; text-align: center; vertical-align: top;">
                        <div style="margin-top: 20px;"> </div>
                    </td>
                    <td style="vertical-align: top;">
                        <div style="width: 100%;margin-top: 16px; font-size: 11.5px;">
                            <div style="display: flex; ">
                                <div style="width: 11.5%; text-align:center; padding-left: 5px;"><b><u>W.NO.</u></b></div>
                                <div style="width: 8.4%; text-align:center;"><b><u>WIDTH</u></b></div>
                                <div style="width: 2%; text-align:center;"><b><u>X</u></b></div>
                                <div style="width: 8.4%; text-align:center;"><b><u>HEIGHT</u></b></div>
                                <div style="width: 11.2%; text-align:center;"><b><u>LOCATION</u></b></div>
                                <div style="width: 46%; box-sizing: border-box; padding-left: 5px; text-align:left;"><b><u>DESCRIPTION</u></b></div>
                                <div style="width: 12.5%; text-align:center;"><b><u>REMARKS</u></b></div>
                            </div>
                        </div>
                    </td>
                    <td style="border-left: 1px solid #000000; text-align: center; vertical-align: top;">
                        <p style="margin-top: 5px;"> </p>
                    </td>
                </tr>

                <!-- (MM) / (MM) sub-labels -->
                <tr>
                    <td style="border-right: 1px solid #000000; text-align: center; vertical-align: top;">
                        <div style="margin-top: 3px;"></div>
                    </td>
                    <td style="vertical-align: top;">
                        <div style="width: 100%;margin-top: 3px; font-size: 11.5px;">
                            <div style="display: flex; ">
                                <div style="width: 11.5%; text-align:center; padding-left: 5px;"></div>
                                <div style="width: 8.4%; text-align:center;"><b>(MM)</b></div>
                                <div style="width: 2%; text-align:center;"></div>
                                <div style="width: 8.4%; text-align:center;"><b>(MM)</b></div>
                                <div style="width: 11.2%; text-align:center;"></div>
                                <div style="width: 46%; box-sizing: border-box; padding-left: 5px; text-align:left;"></div>
                                <div style="width: 12.5%; text-align:center;"></div>
                            </div>
                        </div>
                    </td>
                    <td style="border-left: 1px solid #000000; text-align: center; vertical-align: top;">
                        <p style="margin-top: 3px;"> </p>
                    </td>
                </tr>
                </tbody>

                <!-- item rows -->
                <tbody class="ch-items">
                <?php
                $total_this_challan = array_sum(array_column($challan_details, 'this_challan'));
                for ($i = 0; $i < count($challan_details); $i++) {
                ?>
                <tr class="ch-data-row">
                    <td style="border-right: 1px solid #000000; text-align: center; vertical-align: top;">
                        <div style="margin-top: 1px;">
                            <?php
                            if (isset($challan_details[$i]['challan_detail_id'])) {
                                echo ($i + 1) . ".";
                            } else {
                                echo "&nbsp;";
                            }
                            ?>
                        </div>
                    </td>
                    <td style="vertical-align: top;">
                        <div style="width: 100%;margin-top: 1px; ">
                            <div style="display: flex; align-items: baseline;">
                                <div style="width: 11.5%; text-align:center; padding-left: 5px;"><?php echo challan_print_text($challan_details[$i]['window_no']); ?></div>
                                <div style="width: 8.4%; text-align:center;"><?php echo challan_print_text($challan_details[$i]['width']); ?></div>
                                <div style="width: 2%; text-align:center;">X</div>
                                <div style="width: 8.4%; text-align:center;"><?php echo challan_print_text($challan_details[$i]['height']); ?></div>
                                <div style="width: 11.2%; text-align:center;"><?php echo challan_print_text($challan_details[$i]['work_order_location']); ?></div>
                                <div style="width: 46%; box-sizing: border-box; padding-left: 5px; text-align:left; line-height: 1;"><?php echo challan_print_text($challan_details[$i]['work_order_description']); ?></div>
                                <div style="width: 12.5%; text-align:center;"><?php echo challan_print_text($challan_details[$i]['remarks']); ?></div>
                            </div>
                        </div>
                    </td>
                    <td style="border-left: 1px solid #000000; text-align: right; padding-right: 5px; white-space: nowrap; vertical-align: top;">
                        <p style="margin-top: 1px;">
                            <?php echo challan_qty_html($challan_details[$i]['this_challan'], $default_unit, $total_this_challan); ?>
                        </p>
                    </td>
                </tr>
                <?php
                }
                ?>
                <tr class="ch-fill">
                    <td style="border-right: 1px solid #000000;"><div></div></td>
                    <td></td>
                    <td style="border-left: 1px solid #000000;"></td>
                </tr>
                </tbody>

                <!-- packing notes (at most 10 lines) -->
                <tbody>
                <tr class="ch-note-row">
                    <td style="border-right: 1px solid #000000; text-align: center; vertical-align: top;">
                        <div style="margin-top: 2px;"> </div>
                    </td>
                    <td style="vertical-align: top;">
                        <div style="width: 100%;margin-top: 2px; font-size: 11px;">
                            <div style="display: flex; ">
                                <div style="width: 20%; padding-left: 5px;" ><b style="text-decoration: underline; text-decoration-color: #999999; text-decoration-thickness: 1px;">Packing / Note :</b> </div>
                            </div>
                        </div>
                    </td>
                    <td style="border-left: 1px solid #000000; text-align: center; vertical-align: top;">
                        <p style="margin-top: 10px;"></p>
                    </td>
                </tr>
                <?php
                for ($i = 0; $i < min(10, count($challan_packing_notes)); $i++)
                {
                ?>
                <tr class="ch-note-row">
                    <td style="border-right: 1px solid #000000; text-align: center; vertical-align: top;">
                        <div style="margin-top: 1px;">

                        </div>
                    </td>
                    <td style="vertical-align: top;">
                        <div style="display: flex; font-size: 10px;"><!-- packing note lines: 10px (heading stays 11px) -->
                            <div style="width: 78%;margin-top: 1px;  padding-left: 5px;">
                                <?php echo ($challan_packing_notes[$i]['note'] ?? '') !== '' ? challan_print_trim($challan_packing_notes[$i]['note'], 80) : '&nbsp;'; ?>
                            </div>
                            <div style="width: 22%;margin-top: 1px;  padding-right: 5px; text-align: right; white-space: nowrap;"><!-- HSN right aligned -->
                                <?php echo ($challan_packing_notes[$i]['hsn'] ?? '') !== '' ? challan_print_trim($challan_packing_notes[$i]['hsn'], 20) : '&nbsp;'; ?>
                            </div>
                        </div>
                    </td>
                    <td style="border-left: 1px solid #000000; text-align: center; vertical-align: top;">
                        <p style="margin-top: 1px;"></p>
                    </td>
                </tr>
                <?php
                }
                ?>
                <tr class="ch-fill">
                    <td style="border-right: 1px solid #000000;"><div></div></td>
                    <td></td>
                    <td style="border-left: 1px solid #000000;"></td>
                </tr>
                </tbody>

                <!-- Mode of Despatch / Vehicle No / TOTAL -->
                <tbody class="ch-foot">
                <tr>
                    <td colspan="2" style="border-right: 1px solid #000000; border-top: 1px solid #000000; vertical-align: top;">
                        <div style="display: flex;">
                            <div style="width: 49.5%; margin-bottom: 5px; margin-top: 5px; padding-left: 5px;"><b> Mode of Despatch : </b><?php echo challan_print_text($row_1['vehicle_model']);?></div>
                            <div style="width: 49.5%; margin-bottom: 5px; margin-top: 5px;"><b> Vehicle No : </b> <?php echo challan_print_text($row_1['registration_no']);?> </div>
                            <div style="width: 11%; margin-bottom: 5px; margin-top: 5px; text-align: right; padding-right: 5px;"><b> TOTAL</b></div>
                        </div>
                    </td>
                    <td style="border-top: 1px solid #000000; text-align: right; padding-right: 5px; white-space: nowrap; vertical-align: middle;">
                        <b><?php echo challan_qty_html(round($total_this_challan, 3), $default_unit, $total_this_challan); ?></b>
                    </td>
                </tr>
                </tbody>
            </table>
            <!-- First Section using index 0 -->
            <div style="width:100%; margin-top: 12px; font-size: 11.5px; line-height: 1.1;">
                <b>
                    <?php echo challan_print_text($packing_notes[0]['note']); ?><?php if ($show_eway_bill): ?> <?php echo format_eway_inr($eway_bill_value); ?>/-<?php endif; ?>
                </b>
            </div>

            <!-- Middle Section using index 1 to n-2 -->
            <div style="width:100%; margin-top: 4px; font-size: 11.5px; line-height: 1.1;">
                <?php for ($i = 1; $i < count($packing_notes) - 1; $i++) : ?>
                    <p><?php echo challan_print_text($packing_notes[$i]['note']); ?></p>
                <?php endfor; ?>
            </div>

            <!-- Last Section using last index -->
            <div style="width:100%; margin-top: 4px; font-size: 11.5px; line-height: 1.1;">
                <b>
                    <?php echo challan_print_text(end($packing_notes)['note']); ?>
                </b>
            </div>
           
            <div style="width:100% ; display: flex; margin-top: 50px; font-size: 11.5px;">
                <div style="width: 50%; text-align: left;">
                    <b>Signature of Recipient & Stamp</b>
                </div>
                <div style="width: 50%; text-align: right;">
                    <b>For SHOWLITE ALUMINIUM INDUSTRIES (P) LTD.</b>
                </div>
            </div>
        </div>
    </section>
<script>
/* Both right-hand boxes (W.O. No row, W.O. Date row) take the width of the wider one, so the labels line up. */
(function () {
    function equalize() {
        var boxes = [].slice.call(document.querySelectorAll(".hdr-right"));
        boxes.forEach(function (b) { b.style.minWidth = ""; });
        var w = Math.max.apply(null, boxes.map(function (b) { return b.getBoundingClientRect().width; }));
        boxes.forEach(function (b) { b.style.minWidth = w + "px"; });
    }
    window.addEventListener("load", equalize);
    window.addEventListener("beforeprint", equalize);
    window.addEventListener("afterprint", equalize);
    if (window.matchMedia) { var mq = window.matchMedia("print"); if (mq.addListener) mq.addListener(equalize); }
})();
</script>
</body>
</html>