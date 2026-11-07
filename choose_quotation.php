<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

// Session messages
$alert_message = '';
$alert_type = '';

if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Choose Quotation Type</title>
    <?php include "./plugins/header_links.php"; ?>
    <!-- Google Fonts: Poppins -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        body {
            margin: 0;
        }

        /* Scoped to the centered card only - do not apply to .app-sidebar, which must
           keep the app's default sidebar font (applying Poppins to body previously broke
           the sidebar's text size/weight on this page only). */
        .quotation-wrapper {
            font-family: "Poppins", sans-serif;
        }

        /* Full height and centering container for vertical and horizontal alignment */
        .app-content {
            padding: 0 !important;
            height: calc(100vh - 56px);
        }

        .centered-container {
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Compact & Centered Box */
        .quotation-wrapper {
            background-color: #ffffff;
            border: 1px solid #d60032;
            border-radius: 6px;
            width: 85%;
            max-width: 900px;
            padding: 20px 20px;
            position: relative;
            animation: fadeIn 0.5s ease;
            margin: auto;
        }

        .brand-container {
            display: flex;
            align-items: center;
            gap: 15px;
            justify-content: flex-start;
        }

        .company-logo {
            width: 105px;
            height: auto;
            object-fit: contain;
        }

        .company-name {
            font-size: 30px;
            font-weight: 700;
            color: #000000;
            letter-spacing: 0.5px;
        }

        .main-heading {
            font-size: 32px;
            font-weight: 700;
            color: #d60032;
            line-height: 1.2;
        }

        .sub-heading {
            font-size: 14px;
            font-weight: 500;
            color: #d13d5ffb;
            margin-bottom: 20px;
        }

        /* Compact Base Card Style */
        .quotation-card {
            background-color: #ffffff;
            border-radius: 6px;
            padding: 18px 15px;
            width: 260px;
            height: 250px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            margin: 0 auto;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            animation: fadeUp 0.6s ease;
        }

        /* Short Quotation Theme (Blue Palette) */
        .quotation-card.short-card {
            border: 1px solid #0d6efd;
        }
        .quotation-card.short-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 16px rgba(13, 110, 253, 0.15);
        }
        .quotation-card.short-card .icon-circle {
            background-color: #e7f1ff;
        }
        .quotation-card.short-card .icon-circle i {
            color: #0d6efd;
        }
        .quotation-card.short-card .card-title-custom {
            color: #0d6efd;
        }
        .quotation-card.short-card .btn-custom-theme {
            background-color: #0d6efd;
        }
        .quotation-card.short-card .btn-custom-theme:hover {
            background-color: #0b5ed7;
        }

        /* Long Quotation Theme (Deep Green Palette) */
        .quotation-card.long-card {
            border: 1px solid #006400;
        }
        .quotation-card.long-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 16px rgba(0, 100, 0, 0.15);
        }
        .quotation-card.long-card .icon-circle {
            background-color: #e6f4e6;
        }
        .quotation-card.long-card .icon-circle i {
            color: #006400;
        }
        .quotation-card.long-card .card-title-custom {
            color: #006400;
        }
        .quotation-card.long-card .btn-custom-theme {
            background-color: #006400;
        }
        .quotation-card.long-card .btn-custom-theme:hover {
            background-color: #004d00;
        }

        .icon-circle {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 8px;
        }

        .icon-circle i {
            font-size: 20px;
        }

        .card-title-custom {
            font-size: 17px;
            font-weight: 600;
            margin-bottom: 4px;
        }

        .card-desc-custom {
            font-size: 12px;
            font-weight: 400;
            color: #666666;
            margin-bottom: 12px;
            line-height: 1.3;
        }

        .btn-custom-theme {
            color: #ffffff;
            font-size: 13px;
            font-weight: 600;
            border-radius: 5px;
            width: 100%;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: background-color 0.2s ease;
            border: none;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Focus / full-screen mode toggle */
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
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>

        <main class="app-main">
            <div class="app-content">
                <div class="container-fluid centered-container">

                    <?php if ($alert_message): ?>
                        <div class="alert alert-<?php echo $alert_type; ?> alert-dismissible fade show position-absolute top-0 start-50 translate-middle-x mt-3" role="alert" style="z-index: 1050;">
                            <?php echo $alert_message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Outer Container -->
                    <div class="quotation-wrapper">
                        <!-- Top-Left Logo & Company Name Side by Side Relative to Box -->
                        <div class="brand-container mb-3">
                            <img src="dist/assets/img/logo.jpg" alt="Logo" class="company-logo">
                            <span class="company-name">SHOWLITE</span>
                        </div>

                        <!-- Page Headings -->
                        <div class="text-center mb-3">
                            <h1 class="main-heading">Create Quotation</h1>
                            <p class="sub-heading">Choose the type of quotation to create</p>
                        </div>

                        <!-- Quotation Cards Grid -->
                        <div class="row justify-content-center align-items-center g-3 mb-1">
                            <!-- First Card: Short Quotation (Blue theme) -->
                            <div class="col-12 col-md-6 col-lg-auto d-flex justify-content-center">
                                <div class="quotation-card short-card">
                                    <div class="icon-circle">
                                        <i class="bi bi-file-earmark-text"></i>
                                    </div>
                                    <h3 class="card-title-custom">Short Quotation</h3>
                                    <p class="card-desc-custom">Upto 3 pages</p>
                                    <a href="create_quotation.php" class="btn-custom-theme">+ Short Quotation</a>
                                </div>
                            </div>

                            <!-- Second Card: Long Quotation (Red theme) -->
                            <div class="col-12 col-md-6 col-lg-auto d-flex justify-content-center">
                                <div class="quotation-card long-card">
                                    <div class="icon-circle">
                                        <i class="bi bi-file-earmark-text"></i>
                                    </div>
                                    <h3 class="card-title-custom">Long Quotation</h3>
                                    <p class="card-desc-custom">Multiple pages</p>
                                    <a href="choose_quotation_description.php" class="btn-custom-theme">+ Long Quotation</a>
                                </div>
                            </div>
                        </div>

                    </div>

                </div>
            </div>
        </main>
    </div>
    <?php include "./plugins/footer_links.php"; ?>
    <script>
        $(document).ready(function() {
            // Focus / full-screen mode toggle script (hides sidebar)
        });
    </script>
</body>
</html>
