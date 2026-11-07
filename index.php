<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>SHOWLITE | Sign In</title>
  <?php include "./plugins/header_links.php"; ?>
  
  <style>
    body {
      background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    .login-card {
      background: rgba(250, 243, 243, 0.7);
      backdrop-filter: blur(10px);
      transition: transform 0.3s ease, box-shadow 0.3s ease;
    }
    .login-card:hover {
      transform: translateY(-5px);
    }
    .form-control:focus {
      border-color: #dc3545;
      box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.15);
    }
    .btn-animate {
      transition: all 0.3s ease;
      position: relative;
      overflow: hidden;
    }
    .btn-animate:hover {
      background-color: #bb2d3b;
      letter-spacing: 0.5px;
    }
    .form-control::placeholder {
      font-size: 0.85rem;
    }
  </style>
</head>

<body class="d-flex align-items-center justify-content-center vh-100 p-3">

  <div class="card login-card shadow-2xl border-0 rounded-5 w-100 pb-4" style="max-width: 400px;">
    
    <!-- Header Brand Section -->
    <div class="card-header bg-transparent border-0 pt-5 pb-2">
      <div class="text-start px-1 mb-2">
        <img src="./dist/assets/img/logo.jpg" alt="Showlite Logo" style="height: 48px; width: auto;">
      </div>
      <h1 class="mb-1 fw-black display-5 text-dark text-center" style="font-weight: 500; letter-spacing: -1px;">
        SHOWLITE
      </h1>
      <p class="text-secondary mt-2 text-center">
        Please enter your login details.
      </p>
    </div>

    <div class="card-body p-4 pt-2">
      <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger border-0 rounded-3 text-center py-2.5 mb-4 d-flex align-items-center justify-content-center gap-2 shadow-sm animate__animated animate__fadeIn">
          <i class="bi bi-exclamation-triangle-fill"></i>
          <span class="small fw-medium"><?= $_SESSION['error']; unset($_SESSION['error']); ?></span>
        </div>
      <?php endif; ?>

      <form action="login.php" method="post" autocomplete="off">
        <div class="mb-3">
          <label for="username" class="form-label small fw-semibold text-secondary">Username</label>
          <div class="input-group shadow-sm rounded-3 overflow-hidden">
            <span class="input-group-text bg-white border-end-0 text-muted ps-3">
              <i class="bi bi-person text-secondary"></i>
            </span>
            <input id="username" name="username" type="text" class="form-control py-2.5" placeholder="Enter your username" required />
          </div>
        </div>
        <div class="mb-4">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <label for="password" class="form-label small fw-semibold text-secondary mb-0">Password</label>
          </div>
          <div class="input-group shadow-sm rounded-3 overflow-hidden">
            <span class="input-group-text bg-white border-end-0 text-muted ps-3">
              <i class="bi bi-lock text-secondary"></i>
            </span>
            <input id="password" name="password" type="password" class="form-control py-2.5 border-end-0" placeholder="Enter your password" required />
            <span class="input-group-text bg-white border-start-0 text-muted pe-3" role="button" id="togglePassword" style="cursor: pointer;">
              <i class="bi bi-eye-slash text-secondary" id="togglePasswordIcon"></i>
            </span>
          </div>
        </div>
        <!-- Submit Button -->
        <div class="d-grid pt-2">
          <button type="submit" class="btn btn-danger btn-animate py-2.5 fw-semibold rounded-3 shadow">
            Sign In
          </button>
        </div>
      </form>
    </div>
  </div>

  <?php include "./plugins/footer_links.php"; ?>

  <script>
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');
    const togglePasswordIcon = document.getElementById('togglePasswordIcon');

    togglePassword.addEventListener('click', function () {
      const isPassword = passwordInput.getAttribute('type') === 'password';
      passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
      togglePasswordIcon.classList.toggle('bi-eye');
      togglePasswordIcon.classList.toggle('bi-eye-slash');
    });
  </script>
</body>

</html>