<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}
// Company block in the header: same record the challan prints use
$company_details = $conn->query("SELECT * FROM company_details_master LIMIT 1")->fetch_assoc() ?: [];

// Fetch company details
$company = null;
$query = "SELECT * FROM quotation_company_master LIMIT 1";
$result = mysqli_query($conn, $query);
if ($result && mysqli_num_rows($result) > 0) {
    $company = mysqli_fetch_assoc($result);
}


$proforma_invoice_id = (int)$_GET['id'];
$stmt = $conn->prepare("
    SELECT pi.*, qcm.client_name, qcm.contact_person_name, qcm.contact_no, qcm.address, 
           sm.site_name, sm.site_address_line1, sm.site_address_line2, 
           bm.bank_name, bm.company_name AS bank_company_name,  bm.bank_name,  bm.account_no, bm.ifsc_code, bm.branch_name,  bm.address AS bank_address
    FROM proforma_invoice pi
    LEFT JOIN quotation_client_master qcm ON pi.client_id = qcm.client_id
    LEFT JOIN quotation_site_master sm ON pi.site_id = sm.site_id
    LEFT JOIN bank_master bm ON pi.bank_master_id = bm.bank_master_id
    WHERE pi.proforma_invoice_id = ?
");
$stmt->bind_param("i", $proforma_invoice_id);
$stmt->execute();
$result = $stmt->get_result();
$invoice = $result->fetch_assoc();
$stmt->close();

if (!$invoice) {
    $_SESSION['alert_message'] = "Proforma invoice not found.";
    $_SESSION['alert_type'] = "danger";
    header("Location: report_proforma_invoice.php");
    exit;
}

$stmt = $conn->prepare("
    SELECT sl_no, hsn_code, description_of_service, amount 
    FROM proforma_invoice_details 
    WHERE proforma_invoice_id = ?
    ORDER BY sl_no
");
$stmt->bind_param("i", $proforma_invoice_id);
$stmt->execute();
$result = $stmt->get_result();
$details = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proforma Invoice For Advance</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
             -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
         
        p {
            margin: 0;
            padding: 0;
            font-size: 10px;
        }
        .print_page {
            width: 21cm;
            height: 29.7cm;
            /* border: 2px solid rgb(0, 0, 0);  */
            position: absolute;
            left: 50%;
            transform: translate(-50%, 0);
            box-sizing: border-box;
            padding: 1.27cm; /* 0.5 inch margin */
        }
        #page_margin {
            position: relative;
            /* border: 1px solid rgb(0, 0, 0); */
            height: 100%;
            
        }
        @media print {
            body {
                font-family: Arial, Helvetica, sans-serif;
                font-size: 10px;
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
                padding: 1.27cm;
                border: none; 
                height: calc(29.7cm - 2.54cm);
                box-sizing: border-box;
            }
            #print_btn
            {
                display: none;
            }
        }
    </style>
</head>
<body>
    <section class="print_page">
        <div id="page_margin">
            
 
            <div style="display:flex;   margin-top: 10px;">
                <div style="width: 15%;">
                    <img src="./dist/assets/img/logo.jpg" width="50px" alt="logo">
                </div>
                <div style="width: 70%;">
                    <p style="font-size: 16px; font-weight: 700; text-align: center; font-family: 'Times New Roman', Times, serif;">
                       PROFORMA INVOICE FOR ADVANCE
                </div>

                
            </div>



            <!-- Company block: same layout as challan_print_materials.php (company_details_master) -->
            <?php $cd = fn($k) => htmlspecialchars((string)($company_details[$k] ?? '')); ?>
            <div style="display: flex; margin-top: 10px; align-items: baseline;">
                <div style="width: 70%;">
                    <p style="font-size: 17.5px; font-weight: 700; text-align: left; font-family: 'Times New Roman', Times, serif;"><?= $cd('company_name') ?></p>
                </div>
                <div style="width: 30%;">
                    <p style="font-size: 12px; font-weight: 700; text-align: right;">Proforma Serial No.: <?php echo htmlspecialchars($invoice['proforma_sl_no'] ?? ''); ?></p>
                </div>
            </div>
            <!-- regd_office | date -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 120px; flex-shrink: 0;"><span style="font-size: 11px; font-weight: 700!important;">Regd.Office</span></div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px; font-weight: 700!important;">:</div>
                    <div><?= $cd('regd_office') ?></div>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;">Date : <?php echo !empty($invoice['proforma_invoice_date']) ? date('d/m/Y', strtotime($invoice['proforma_invoice_date'])) : ''; ?></div>
                </div>
            </div>
            <!-- place_of_despatch | email -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 120px; flex-shrink: 0;"><span style="font-size: 11px; font-weight: 700!important;">Place of Despatch</span></div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px; font-weight: 700!important;">:</div>
                    <div><?= $cd('place_of_despatch') ?></div>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;">Email : <?= $cd('email') ?></div>
                </div>
            </div>
            <!-- state, state_code | phones -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 120px; flex-shrink: 0;"><span style="font-size: 11px; font-weight: 700!important;">State</span></div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px; font-weight: 700!important;">:</div>
                    <div><?= $cd('state') ?>, State Code : <?= $cd('state_code') ?></div>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;">Phones : <?= $cd('phone_no') ?></div>
                </div>
            </div>
            <!-- gstin - cin | pan -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 120px; flex-shrink: 0;"><span style="font-size: 11px; font-weight: 700!important;">GSTIN</span></div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px; font-weight: 700!important;">:</div>
                    <div style="display: flex; width: 100%;">
                        <div style="width: 35%; white-space: nowrap;"><b><?= $cd('gstin') ?></b></div>
                        <div style="width: 65%; text-align: center; white-space: nowrap;">CIN : <?= $cd('cin') ?></div>
                    </div>
                </div>
                <div style="width: 30%;">
                    <div style="text-align:right;">PAN : <?= $cd('pan_no') ?></div>
                </div>
            </div>
            <!-- msme (under CIN) -->
            <div style="display: flex; margin-top: 2px;">
                <div style="width: 70%; display: flex;">
                    <div style="width: 120px; flex-shrink: 0;"></div>
                    <div style="width: 10px; flex-shrink: 0; padding-right: 5px;"></div>
                    <div style="display: flex; width: 100%;">
                        <div style="width: 35%; white-space: nowrap;"></div>
                        <div style="width: 65%; text-align: center; white-space: nowrap;">MSME : <?= $cd('msme') ?></div>
                    </div>
                </div>
                <div style="width: 30%;"></div>
            </div>

             <div style="width:100%; margin-bottom: 10px;  margin-top: 10px; border-top: 1px solid black; ">
                <p style="font-size: 11px; font-weight: 700; text-align: center; font-family: 'Times New Roman', Times, serif;"></p>
            </div>

            <div style="display:flex;   margin-top: 10px;">
                <div style="width: 60%;">
                    <p style="font-size: 16px; font-weight: 700; text-align: left; font-family: 'Times New Roman', Times, serif;">
                      Customer's Name: 
                </div>                
            </div>



             <div style="display:flex;   margin-top: 10px;">
                <div style="width: 60%;">
                    <p style="font-size: 16px; font-weight: 700; text-align: left; font-family: 'Times New Roman', Times, serif;">
                         <span style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;"></span>Name : </span> <span>'<?php echo htmlspecialchars($invoice['client_name'] ?? ''); ?>',</span>
                    </p>
                </div>

                <div style="width: 40%;">
                  <p style="font-size: 16px; font-weight: 700; text-align: right; font-family: 'Times New Roman', Times, serif;">
                         <span style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;"></span>Project : </span> <span>'<?php echo htmlspecialchars($invoice['site_name'] ?? ''); ?>',</span>
                    </p>
                </div>
            </div>



 
             <div style="display:flex;   margin-top: 10px;">
               
                <div style="width: 60%;">
                    <p style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;">
                        <?php echo htmlspecialchars($invoice['address'] ?? ''); ?>
                    </p>
                </div>

                <div style="width: 40%;">
                    <p style="font-size: 11px;  text-align: right; font-family: 'Times New Roman', Times, serif;">
                        <?php echo htmlspecialchars($invoice['site_address_line1'] ?? ''); ?>
                    </p>
                </div>
            </div>
            

        <!-- site_address_line2 -->
           <div style="display:flex;   margin-top: 5px;">
                <div style="width: 60%;">
                    <p style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;">
                        <b>State: <?php echo htmlspecialchars($invoice['client_state_name'] ?? ''); ?>, </b> State Code: <?php echo htmlspecialchars($invoice['client_state_code'] ?? ''); ?>
                    </p>
                </div>
            </div>
            


              <div style="display:flex;   margin-top: 5px;">
               
                <div style="width: 60%;">
                   <p style="font-size: 16px; font-weight: 700; text-align: left; font-family: 'Times New Roman', Times, serif;">
                         GSTIN : 19ААВСТ0495N1ZT
                    </p>
                </div>

                <div style="width: 40%;">
                    <p style="font-size: 11px;  text-align: right; font-family: 'Times New Roman', Times, serif;">
                       Our Quotation Dated:  <?php echo (!empty($invoice['our_quotation_dated']) && $invoice['our_quotation_dated'] !== '0000-00-00') ? date('d/m/Y', strtotime($invoice['our_quotation_dated'])) : ''; ?> <br>
                       Your Work Order No.: <?php echo htmlspecialchars($invoice['work_order_no'] ?? ''); ?> <br>
                       Your Work Order Date: <?php echo (!empty($invoice['work_order_date']) && $invoice['work_order_date'] !== '0000-00-00') ? date('d/m/Y', strtotime($invoice['work_order_date'])) : ''; ?>
                    </p>
                </div>
            </div>


 


<!-- =========================================================================================================================================================== -->


                <div style="margin-top: 10px; width: 100%; height: 570px;  ">


                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>


                <div style="display: flex;">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #000; border-bottom: 1px solid #000;">SL. No.</div>
                            <div style="width: 15%; text-align:center; border-right: 1px solid #000; border-bottom: 1px solid #000;">HSN CODE</div>
                            <div style="width: 60%; text-align:center; border-right: 1px solid #000; border-bottom: 1px solid #000;">Description of Services / Goods</div>
                            <div style="width: 20%; text-align:center; border-right: 1px solid #000; border-bottom: 1px solid #000;">Total Amount of Advance Taken (Rs.)</div>
                        </div>
                    </div>
                </div>




                <!-- ================================================================================================================================= -->
               <?php 
                $sub_total = 0;
                foreach ($details as $detail): 
                    $sub_total += $detail['amount'];
                ?>
                
                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #000; padding-top: 10px;"><?php echo htmlspecialchars($detail['sl_no']); ?></div>
                            <div style="width: 15%; text-align:center; border-right: 1px solid #000;  padding-top: 10px; "><?php echo htmlspecialchars($detail['hsn_code']); ?></div>
                            <div style="width: 60%; text-align:center; border-right: 1px solid #000;  padding-top: 10px; "><?php echo htmlspecialchars($detail['description_of_service']); ?></div>
                            <div style="width: 20%; text-align:right; border-right: 1px solid #000;  padding-top: 10px; "><?php echo number_format($detail['amount'], 2, '.', ''); ?> &nbsp;</div>
                        </div>
                    </div>
                </div>
                 <?php endforeach; ?>
                <!-- ================================================================================================================================= -->





                 <?php
                for($window_no = 3; $window_no <= 15; $window_no++) 
                {
                ?>

                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #000; padding-top: 10px; "> &nbsp;</div>
                            <div style="width: 15%; text-align:center; border-right: 1px solid #000;  padding-top: 10px; "> &nbsp;</div>
                            <div style="width: 60%; text-align:center; border-right: 1px solid #000;  padding-top: 10px; "> &nbsp;</div>
                            <div style="width: 20%; text-align:center; border-right: 1px solid #000;  padding-top: 10px; "> &nbsp;</div>
                        </div>
                    </div>
                </div>

                <?php
                }
                ?>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>

                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #00000000;"> &nbsp;</div>   
                            <div style="width: 15%; text-align:center; border-right: 1px solid #00000000; "> &nbsp;</div>
                            <div style="width: 60%;  text-align:right; border-right: 1px solid #000; "> Sub Total  &nbsp; </div>
                            <div style="width: 20%;  text-align:right; border-right: 1px solid #000; "><?php echo number_format(array_sum(array_column($details, 'amount')), 2, '.', ''); ?> &nbsp;</div>
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>

                <?php if($invoice['sgst_persentage']!=0){ ?>
                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #00000000;  "> &nbsp;</div>   
                            <div style="width: 15%; text-align:center; border-right: 1px solid #00000000; "> &nbsp;</div>
                            <div style="width: 60%;  text-align:right; border-right: 1px solid #000; "> SGST (<?php echo number_format($invoice['sgst_persentage'], 2, '.', ''); ?>%) &nbsp; </div>
                            <div style="width: 20%;  text-align:right; border-right: 1px solid #000; "><?php echo number_format($invoice['sgst_amount'], 2, '.', ''); ?> &nbsp;</div>
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>
                <?php
                }           
                if($invoice['cgst_persentage']!=0){ ?>
                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #00000000;  "> &nbsp;</div>   
                            <div style="width: 15%; text-align:center; border-right: 1px solid #00000000; "> &nbsp;</div>
                            <div style="width: 60%;  text-align:right; border-right: 1px solid #000; "> CGST (<?php echo number_format($invoice['cgst_persentage'], 2, '.', ''); ?>%) &nbsp; </div>
                            <div style="width: 20%;  text-align:right; border-right: 1px solid #000; "><?php echo number_format($invoice['cgst_amount'], 2, '.', ''); ?> &nbsp;</div>
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>
                <?php 
                } 
                
                if($invoice['igst_persentage']!=0){ ?>
                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #00000000;  "> &nbsp;</div>   
                            <div style="width: 15%; text-align:center; border-right: 1px solid #00000000; "> &nbsp;</div>
                            <div style="width: 60%;  text-align:right; border-right: 1px solid #000; "> IGST (<?php echo number_format($invoice['igst_persentage'], 2, '.', ''); ?>%) &nbsp; </div>
                            <div style="width: 20%;  text-align:right; border-right: 1px solid #000; "><?php echo number_format($invoice['igst_amount'], 2, '.', ''); ?> &nbsp;</div>
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>
                <?php 
                } 
                ?>


            

                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #00000000;  "> &nbsp;</div>   
                            <div style="width: 15%; text-align:center; border-right: 1px solid #00000000; "> &nbsp;</div>
                            <div style="width: 60%;  text-align:right; border-right: 1px solid #000; "> TOTAL  &nbsp; </div>
                            <div style="width: 20%;  text-align:right; border-right: 1px solid #000; "> <?php echo number_format($invoice['grand_total_amount'], 2, '.', ''); ?> &nbsp;</div>
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>

                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #00000000;  "> &nbsp;</div>   
                            <div style="width: 15%; text-align:center; border-right: 1px solid #00000000; "> &nbsp;</div>
                            <div style="width: 60%;  text-align:right; border-right: 1px solid #000; "> &nbsp; </div>
                            <div style="width: 20%;  text-align:right; border-right: 1px solid #000; "> E & O.E.&nbsp;</div>
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>





                <?php
                $itds_persentage = $invoice['itds_persentage'];
                $itds_amount = $sub_total;
                $itds_applicable = $sub_total * $itds_persentage / 100;


                $grand_total_amount = $invoice['grand_total_amount'];

                $request_advance_rs = $grand_total_amount - $itds_applicable;
                $request_advance_itds = $itds_applicable;
                ?>
                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #00000000;  "> &nbsp;</div>   
                            <div style="width: 15%; text-align:center; border-right: 1px solid #00000000; "> &nbsp;</div>
                            <div style="width: 80%; padding: 5px;  text-align:right; border-right: 1px solid #000; "> <?php echo htmlspecialchars($invoice['grand_total_amount_word'] ?? ''); ?>   &nbsp; </div>
                           
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>

                
                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 100%; padding: 5px; text-align:left; border-left: 1px solid #000; border-right: 1px solid #000;">&nbsp; ITDS APPLICABLE IS Rs.<?php echo number_format($itds_applicable, 2, '.', ''); ?>/-i.e. @<?php echo (float)$itds_persentage; ?>% ON Rs.<?php echo number_format($itds_amount, 2, '.', ''); ?>/-</div>   
                          
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>


                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 100%; padding: 5px; text-align:left; border-left: 1px solid #000; border-right: 1px solid #000;">&nbsp; Request for Advance vide RTGS / Cheque for Rs. <?= number_format($request_advance_rs, 2,'.','')?>/-after ITDS Rs.<?= number_format($request_advance_itds, 2,'.','')?>/- </div>   
                          
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>







   


                <div style="width:100% ;  display: flex; margin-top: 5px; margin-bottom: 5px;">
                    <p style="font-size: 11px; ">
                        <u><b> NOTES :  </b></u> 
                    </p>
                    <p style="padding-left: 5px;"> <?php echo $invoice['note']; ?></p>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%; margin-top: 10px;   border-top: 1px dotted #000000;"> <div></div> </div>
                </div>


 

                <div style="width:100% ; display: flex; margin-top: 5px; margin-bottom: 5px;">
                    <div style="width: 50%;">
                        <p style="font-size: 11px; ">
                            <u><b> OUR BANK DETAILS </b></u> 
                        </p>
                    </div>
                    <div style="width: 50%;">
                        <p style="font-size: 11px;  text-align: right;">
                           For, Showlite Aluminium Industries Pvt. Ltd.
                        </p>
                    </div>
                </div>

                <div>
                    <p style="margin-top: 5px;"><?php echo $invoice['bank_company_name']; ?></p>
                    <p><?php echo $invoice['bank_name']; ?></p>
                    <p><?php echo $invoice['account_no']; ?></p>
                    <p><?php echo $invoice['ifsc_code']; ?></p>
                    <p><?php echo $invoice['branch_name']; ?></p>
                    <p><?php echo $invoice['bank_address']; ?></p>
                </div>

        



            <div style="text-align: center; margin-top: 20px;" id="print_btn">
                <button onclick="window.print();" style="padding: 6px 18px; font-size: 12px; cursor: pointer;">Print</button>
            </div>



            </div>
          



           



<!-- =========================================================================================================================================================== -->



 


            </div> 
















        </div>
    </section>
</body>
</html>

