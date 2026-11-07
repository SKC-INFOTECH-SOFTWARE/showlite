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
// Fetch company details
$company = null;
$query = "SELECT * FROM quotation_company_master LIMIT 1";
$result = mysqli_query($conn, $query);
if ($result && mysqli_num_rows($result) > 0) {
    $company = mysqli_fetch_assoc($result);
}


$gst_receipt_voucher_id = (int)$_GET['id'];
$stmt = $conn->prepare("
    SELECT pi.*, qcm.client_name, qcm.contact_person_name, qcm.contact_no, qcm.address, 
           sm.site_name, sm.site_address_line1, sm.site_address_line2
    FROM gst_receipt_voucher pi
    LEFT JOIN quotation_client_master qcm ON pi.client_id = qcm.client_id
    LEFT JOIN quotation_site_master sm ON pi.site_id = sm.site_id
    WHERE pi.gst_receipt_voucher_id = ?
");
$stmt->bind_param("i", $gst_receipt_voucher_id);
$stmt->execute();
$result = $stmt->get_result();
$invoice = $result->fetch_assoc();
$stmt->close();

if (!$invoice) {
    $_SESSION['alert_message'] = "GST Receipt Voucher not found.";
    $_SESSION['alert_type'] = "danger";
    header("Location: report_gst_receipt_voucher.php");
    exit;
}

$stmt = $conn->prepare("
    SELECT sl_no, hsn_code, description_of_service, amount 
    FROM gst_receipt_voucher_details 
    WHERE gst_receipt_voucher_id = ?
    ORDER BY sl_no
");
$stmt->bind_param("i", $gst_receipt_voucher_id);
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
    <title>GST Receipt Voucher</title>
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
                      GST RECEIPT VOUCHER
                </div>

                
            </div>



            <div style="display:flex;   margin-top: 10px;">
               
                <div style="width: 60%;">
                    <p style="font-size: 16px; font-weight: 700; text-align: left; font-family: 'Times New Roman', Times, serif;">
                       <?= $company['company_name']; ?></p>
                </div>

                <div style="width: 40%;">
                    <p style="font-size: 16px; font-weight: 700; text-align: right; font-family: 'Times New Roman', Times, serif;">
                       Proforma Serial No.: <?php echo htmlspecialchars($invoice['gst_receipt_sl_no']); ?>
                    </p>
                </div>
            </div>

            <div style="display:flex;   margin-top: 5px;">
                <div style="width: 60%;">
                   <p style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;">
                   <?= $company['company_address']; ?> 
                </p>
                </div>

                <div style="width: 40%;">
                    <p style="font-size: 11px;  text-align: right; font-family: 'Times New Roman', Times, serif;">
                        Date: <?php echo date('d/m/Y', strtotime($invoice['gst_receipt_date'])); ?>
                    </p>
                </div>
            </div>

            <div style="display:flex;   margin-top: 5px;">
                <div style="width: 60%;">
                   <p style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;">
                   CIN <?= $company['cin_number']; ?> 
                </p>
                </div>

                <div style="width: 40%;">
                    <p style="font-size: 11px;  text-align: right; font-family: 'Times New Roman', Times, serif;">
                      
                    </p>
                </div>
            </div>
 
            <div style="display:flex;   margin-top: 5px;">
                <div style="width: 60%;">
                   <p style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;">
                   PAN <?= $company['pan']; ?> 
                </p>
                </div>

                <div style="width: 40%;">
                    <p style="font-size: 11px;  text-align: right; font-family: 'Times New Roman', Times, serif;">
                      <div style="text-align:right;">Email : <?= $company['email_id']; ?></div>
                    </p>
                </div>
            </div>
            <div style="display:flex;   margin-top: 5px;">
                <div style="width: 60%;">
                   <p style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;">
                        GSTIN <?= $company['gstin']; ?> 
                    </p>
                </div>

                <div style="width: 40%;">
                    <p style="font-size: 11px;  text-align: right; font-family: 'Times New Roman', Times, serif;">
                      <div style="text-align:right;">Phone (M) : <?= $company['mobile_no1']; ?></div>
                    </p>
                </div>
            </div>

            <div style="display:flex;   margin-top: 5px;">
                <div style="width: 60%;">
                   <p style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;">
                        STATE <?= $company['state_name']; ?> : STATE CODE <?= $company['state_code']; ?>
                    </p>
                </div>

                <div style="width: 40%;">
                    <p style="font-size: 11px;  text-align: right; font-family: 'Times New Roman', Times, serif;">
                       <div style="text-align:right;"> (M) : <?= $company['mobile_no2']; ?></div>
                    </p>
                </div>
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
                         <span style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;"></span>Name : </span> <span>'<?php echo htmlspecialchars($invoice['client_name']); ?>',</span>
                    </p>
                </div>

                <div style="width: 40%;">
                  <p style="font-size: 16px; font-weight: 700; text-align: right; font-family: 'Times New Roman', Times, serif;">
                         <span style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;"></span>Project : </span> <span>'<?php echo htmlspecialchars($invoice['site_name']); ?>',</span>
                    </p>
                </div>
            </div>



 
             <div style="display:flex;   margin-top: 10px;">
               
                <div style="width: 60%;">
                    <p style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;">
                        <?php echo htmlspecialchars($invoice['address']); ?>
                    </p>
                </div>

                <div style="width: 40%;">
                    <p style="font-size: 11px;  text-align: right; font-family: 'Times New Roman', Times, serif;">
                        <?php echo htmlspecialchars($invoice['site_address_line1']); ?>
                    </p>
                </div>
            </div>
            

        <!-- site_address_line2 -->
           <div style="display:flex;   margin-top: 5px;">
                <div style="width: 60%;">
                    <p style="font-size: 11px;  text-align: left; font-family: 'Times New Roman', Times, serif;">
                        <b>State: <?php echo htmlspecialchars($invoice['client_state_name']); ?>, </b> State Code: <?php echo htmlspecialchars($invoice['client_state_code']); ?>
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
                      
                       Your Work Order No.: <?php echo htmlspecialchars($invoice['work_order_no']); ?> <br>
                       Your Work Order Date: <?php echo date('d/m/Y', strtotime($invoice['work_order_date'])); ?>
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

                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 5%; text-align:center; border-left: 1px solid #000; border-right: 1px solid #00000000;  "> &nbsp;</div>   
                            <div style="width: 15%; text-align:center; border-right: 1px solid #00000000; "> &nbsp;</div>
                            <div style="width: 80%; padding: 5px;  text-align:right; border-right: 1px solid #000; "> <?php echo htmlspecialchars($invoice['grand_total_amount_word']); ?>   &nbsp; </div>
                           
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
                            <div style="width: 100%; padding: 5px; text-align:left; border-left: 1px solid #000; border-right: 1px solid #000;">&nbsp; Received Payment vide NEFT / RTGS Dated

                            <?php echo date('d/m/Y', strtotime($invoice['received_date'])); ?>
                            into IDBI Bank A.c Rs.
                            <?= number_format($request_advance_rs, 2)?>/-
                        </div>   
                          
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>


                <div style="display: flex; ">
                   <div style="width: 100%;font-size: 10.5px;">
                        <div style="display: flex; ">
                            <div style="width: 100%; padding: 5px; text-align:left; border-left: 1px solid #000; border-right: 1px solid #000;">&nbsp; after ITDS Rs. <?php echo number_format($itds_applicable, 2); ?>/- 
                            ( @ <?php echo (float)$itds_persentage; ?>% on Basic Sum of Rs. <?php echo number_format($itds_amount, 2); ?>/- )
                        </div>   
                          
                        </div>
                    </div>
                </div>

                <div style="display: flex;">
                    <div style="width: 100%;   border-top: 1px solid #000000;"> <div></div> </div>
                </div>

 
                <div style="width:100% ; display: flex; margin-top: 15px; margin-bottom: 5px;">
                    <div style="width: 50%;">
                        <p style="font-size: 11px; ">
                            <?php echo $invoice['note']; ?>
                        </p>
                    </div>
                    <div style="width: 50%;">
                        <p style="font-size: 11px;  text-align: right;">
                           For, Showlite Aluminium Industries Pvt. Ltd.
                        </p>
                    </div>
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

