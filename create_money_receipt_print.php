<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

    $print_data = null;
    if (isset($_GET['id'])) {
        $id = (int)$_GET['id'];
        $stmt = $conn->prepare("SELECT * FROM money_receipt WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $print_data = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
?>
                                        
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Money Receipt</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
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
            height: 14.85cm;
              border-bottom: 1px solid black !important;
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

        /* Screen preview (same as the report print pages): dark workspace, the receipt as a
           white sheet, and the Print button in a bar above it - outside the printed area. */
        @media screen {
            body { background-color: #212529; }
            .workspace-container { display: flex; flex-direction: column; align-items: center; padding: 40px 0; }
            .print-btn-container { width: 21cm; display: flex; justify-content: flex-end; gap: 10px; margin-bottom: 20px; }
            .print-btn-container button {
                color: #fff; background-color: #0056b3; border: none; padding: 10px 20px; font-size: 13px; font-weight: 600;
                border-radius: 6px; cursor: pointer; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3); display: inline-flex; align-items: center; gap: 6px;
            }
            .print-btn-container button:hover { background-color: #004085; }
            .print_page {
                position: relative; left: auto; transform: none; margin: 0 auto;
                height: auto; min-height: 14.85cm; background-color: #fff; box-shadow: 0 0 20px rgba(0, 0, 0, 0.6);
            }
        }
        @media print {
            .print-btn-container { display: none; }
            body {
                font-family: Arial, Helvetica, sans-serif;
                font-size: 10px;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .print_page {
                width: 21cm;
                height: 14.85cm;
                border-bottom: 1px solid black !important;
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
  <div class="workspace-container">
    <div class="print-btn-container">
        <button type="button" onclick="window.print();"><i class="fa-solid fa-print"></i> PRINT</button>
    </div>
    <section class="print_page">
        <div id="page_margin">
            
 
            <div style="display:flex;   margin-top: 10px;">
                <div style="width: 15%;">
                    <img src="./dist/assets/img/logo.jpg" width="50px" alt="logo">
                </div>
                <div style="width: 70%;">
                    <p style="font-size: 16px; font-weight: 700; text-align: center; font-family: 'Times New Roman', Times, serif;">SHOWLITE ALUMINIUM INDUSTRIES (P) LTD.</p>
                </div>
                <div style="width: 15%;">
                    <div>
                        <div style="display:flex;">
 
                            <div style="width:30%; text-align: right; ">(M) : </div>
                            <div style="width:40%; text-align: left; padding-left: 2px;"> 9433088136 </div>
                        </div>
                        <div style="display:flex;">
                          
                            <div style="width:30%; text-align: right; ">(M) : </div>
                            <div style="width:40%; text-align: left; padding-left: 2px;"> 9231627463</div>
                        </div>
                    </div>
                </div>
            </div>
            <div style="width:100%">
                <p style="font-size: 11px; font-weight: 700; text-align: center; font-family: 'Times New Roman', Times, serif;">
                   CIN: U27209WB1988PTC045854
                </p>
            </div>

            <div style="display: flex; margin-top: 10px; margin-bottom: 10px;">
                <div style="width: 20%;">
                    <div style="text-align:right;"></div>
                </div>
                <div style="width: 70%;">
                    <div style="width: 100%; text-align: center;">
                        <span style="font-size: 11px;">ALUMINIUM FENESTRATION SOLUTIONS</span>
                    </div>
                </div>
                <div style="width: 20%;">
                    <div style="text-align:right;">Email : info@showlite.in</div>
                </div>
            </div>

             <div style="width:100%; margin-bottom: 10px;  margin-top: 10px; border-top: 1px solid black; border-bottom: 1px solid black;">
                <p style="font-size: 11px; font-weight: 700; text-align: center; font-family: 'Times New Roman', Times, serif;">
                   16, INDIA EXCHANGE PLACE, 1 FLOOR, ROOM No. 5, KOLKATA-700 001
                </p>
            </div>


 
            <div style="width:100%; margin-top: 15px; margin-bottom: 5px;">
                <p style="font-size: 16px; FONT-WEIGHT: 700; text-align: center;  ">
                   MONEY RECEIPT
                </p>
            </div>

         
            <div style="width:100%; margin-top: 2px; margin-bottom: 5px;">
                <p style="font-size: 11px;  text-align: center;  ">
                   (Subject to Realization of Cheque / Draft)
                </p>
            </div>

            <div style="width:100%; margin-top: 10px; margin-bottom: 5px;">
                <p style="font-size: 11px; FONT-WEIGHT: 700; text-align: center;  ">
                   THIS RECEIP NOT VALID FOR CASH / BEARER CHEQUE
                </p>
            </div>

            
          

<!-- =========================================================================================================================================================== -->

            <!-- <div style="width:100%; margin-top: 25px; margin-bottom: 5px;">
                
                    <p style="font-size: 11px; font-weight: 700; text-align: right; ">
                            Receipt No. : 
                        </p>
                
            </div> -->

            <div style="width:100%; margin-top: 25px; margin-bottom: 5px;">
                <div style="display: flex; justify-content: space-between;">
                    <div style="width: 20%;">
                        <p style="font-size: 11px;  text-align: left; margin-top:5px">
                            Received with thanks from 
                        </p>
                    </div>
                    <div style="width: 80%;">
                        <div style="font-size: 14px;  margin-top:3px"><?php echo htmlspecialchars($print_data['received_from']); ?></div>
                        <div style=" border-bottom: 1px dotted black;  border-bottom-style: dotted; border-bottom-width: 1px; border-bottom-color: black; border-bottom-spacing: 4px;"></div>
                    </div>
                </div>
            </div>

            

            <div style="width:100%; margin-top: 10px;">
                <div style="display: flex; justify-content: space-between;">
                    <div style="width: 14%;">
                        <p style="font-size: 11px;  text-align: left; margin-top:5px">
                            The sum of Rupees 
                        </p>
                    </div>
                    <div style="width: 85%;">
                        <div style="font-size: 14px;  margin-top:3px"><?php echo htmlspecialchars($print_data['sum_of_rupees']); ?></div>
                        <div style=" border-bottom: 1px dotted black;  border-bottom-style: dotted; border-bottom-width: 1px; border-bottom-color: black; border-bottom-spacing: 4px;"></div>
                    </div>
                </div>
            </div>


            <div style="width:100%; margin-top: 10px;">
                <div style="display: flex; justify-content: space-between;">
                    <div style="width: 16%; ">
                        <p style="font-size: 11px;  text-align: left; margin-top:9px">
                            By Draft / Cheque No 
                        </p>
                    </div>
                    <div style="width: 12%; ">
                        <div style="font-size: 14px;  margin-top:3px; text-align:center;"><?php echo htmlspecialchars($print_data['draft_cheque_no']); ?></div>
                        <div style="border-bottom: 1px dotted black;  border-bottom-style: dotted; border-bottom-width: 1px; border-bottom-color: black; border-bottom-spacing: 4px;"></div>
                    </div>
                    <div style="width: 4.5%; ">
                        <p style="font-size: 11px;  text-align: left; margin-top:9px">
                           Dated
                        </p>
                    </div>
                     <div style="width: 14%; ">
                        <div style="font-size: 14px;  margin-top:3px;  text-align:center;"><?php echo htmlspecialchars($print_data['receipt_date']); ?></div>
                        <div style=" border-bottom: 1px dotted black;  border-bottom-style: dotted; border-bottom-width: 1px; border-bottom-color: black; border-bottom-spacing: 4px;"></div>
                    </div>

                    <div style="width: 11%; ">
                        <p style="font-size: 11px;  text-align: left; margin-top:9px">
                            Drawn on Bank
                        </p>
                    </div>

                    <div style="width: 20%; ">
                        <div style="font-size: 14px;  margin-top:3px; text-align:center;"><?php echo htmlspecialchars($print_data['drawn_on_bank']); ?></div>
                        <div style=" border-bottom: 1px dotted black;  border-bottom-style: dotted; border-bottom-width: 1px; border-bottom-color: black; border-bottom-spacing: 4px;"></div>
                    </div>

                    <div style="width: 5%; ">
                        <p style="font-size: 11px;  text-align: left; margin-top:9px">
                            Branch
                        </p>
                    </div>

                    <div style="width: 16%; ">
                        <div style="font-size: 14px;  margin-top:3px; text-align:center;"><?php echo htmlspecialchars($print_data['branch']); ?></div>
                        <div style=" border-bottom: 1px dotted black;  border-bottom-style: dotted; border-bottom-width: 1px; border-bottom-color: black; border-bottom-spacing: 4px;"></div>
                    </div>

                </div>
 

                <div style="width:100%; margin-top: 10px;">
                    <div style="display: flex; justify-content: space-between;">
                        <div style="width: 11%;">
                            <p style="font-size: 11px;  text-align: left; margin-top:5px">
                                On Account of
                            </p>
                        </div>
                        <div style="width: 89%;">
                            <div style="font-size: 14px;  margin-top:3px"><?php echo htmlspecialchars($print_data['on_account_of']); ?></div>
                            <div style=" border-bottom: 1px dotted black;  border-bottom-style: dotted; border-bottom-width: 1px; border-bottom-color: black; border-bottom-spacing: 4px;"></div>
                        </div>
                    </div>
                </div>
 
                <div style="width:100%; margin-top: 10px;">
                    <div style="display: flex; justify-content: space-between;">
                        <div style="width: 82%;"></div>
                        <div style="width: 3%;">
                            <p style="font-size: 11px;  text-align: left; margin-top:5px">
                                Rs.
                            </p>
                        </div>
                        <div style="width: 15%;">
                            <div style="font-size: 14px;  margin-top:3px; text-align:center"><?php echo htmlspecialchars($print_data['rupees']); ?></div>
                            <div style=" border-bottom: 1px dotted black;  border-bottom-style: dotted; border-bottom-width: 1px; border-bottom-color: black; border-bottom-spacing: 4px;"></div>
                        </div>
                    </div>
                </div>

                
                <div style="width:100%; margin-top: 60px;">
                    <div style="display: flex; justify-content: space-between;">
                        <div style="width: 70%;"></div>
                        <div style="width: 50%;">
                             <div style=" border-bottom: 1px dotted black;  border-bottom-style: dotted; border-bottom-width: 1px; border-bottom-color: black; border-bottom-spacing: 4px;"></div>
                            <p style="font-size: 14px; font-weight:700;  text-align: center; margin-top:5px">
                                For Showlite Aluminium Industries (P) Ltd.
                            </p>
                        </div>
                    </div>
                </div>

    
<!-- =========================================================================================================================================================== -->

            </div>

        </div>
    </section>
  </div>
</body>
</html>

