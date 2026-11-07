<?php
session_start();

// Check if the user confirmed the logout via the URL parameter
if (isset($_GET['action']) && $_GET['action'] == 'confirm') {
    if (isset($_SESSION['user_id'])) {
        session_unset();
        session_destroy();
    }
    // Set a flag to show the success message
    $logged_out = true;
} else {
    $logged_out = false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Logging Out...</title>
    <!-- Include SweetAlert2 CDN -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { background-color: #f4f7f6; font-family: Arial, sans-serif; }
    </style>
</head>
<body>

<script>
    // Check if we just destroyed the session
    const isLoggedOut = <?php echo $logged_out ? 'true' : 'false'; ?>;

    if (isLoggedOut) {
        // Show Success Message after confirmation
        Swal.fire({
            title: 'Logged Out!',
            text: 'You have been successfully logged out.',
            icon: 'success',
            confirmButtonText: 'OK',
            allowOutsideClick: false
        }).then(() => {
            window.location.href = "index.php";
        });
    } else {
        // Show Confirm / Cancel Prompt
        Swal.fire({
            title: 'Are you sure?',
            text: "You will be logged out of your session.",
            icon: 'warning',
            showCancelButton: true,
            reverseButtons: true, // <-- THIS PLACES CANCEL FIRST (LEFT) AND CONFIRM LAST (RIGHT)
            confirmButtonColor: '#d33',
            cancelButtonColor: 'gray',
            confirmButtonText: 'Yes, log me out!',
            cancelButtonText: 'Cancel',
            allowOutsideClick: false
        }).then((result) => {
            if (result.isConfirmed) {
                // Reload the page with ?action=confirm to let PHP destroy the session
                window.location.href = "logout.php?action=confirm"; 
            } else {
                // If they cancel, send them back to index.php
                window.location.href = "index.php";
            }
        });
    }
</script>

</body>
</html>