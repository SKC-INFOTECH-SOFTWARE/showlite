<?php
// The one header for every page: page title, Focus mode (hide the sidebar for full width),
// full screen, and the signed-in user's menu. Focus mode is handled here once for every page
// and remembered in this browser, so it stays on while moving between pages.
$json_file = './config/page_names.json';
$page_names = file_exists($json_file) ? json_decode(file_get_contents($json_file), true) : [];
$page_display_name = isset($page_names[$current_page]) ? $page_names[$current_page] : htmlspecialchars(basename($current_page, '.php'));
?>

<nav class="app-header navbar navbar-expand bg-danger bg-gradient" data-bs-theme="dark">
  <div class="container-fluid d-flex align-items-center">
    <ul class="navbar-nav align-items-center" style="height: 3em !important;">
      <li class="nav-item d-flex align-items-center">
        <a class="nav-link text-white text-bold d-flex align-items-center" id="toggle_icon" data-lte-toggle="sidebar" href="#" role="button">
          <i class="bi bi-list " style="font-size:1.5em !important;"></i>
        </a>
      </li>
      <li class="nav-item d-flex align-items-center">
        <span class="nav-link text-white d-flex align-items-center" style="font-size:20px !important;"><?php echo htmlspecialchars($page_display_name); ?></span>
      </li>
    </ul>

    <ul class="navbar-nav ms-auto align-items-center">
      <li class="nav-item">
        <a class="nav-link text-white" href="#" id="focusModeToggle" title="Toggle full width (hide sidebar)" aria-pressed="false">
          <i class="bi bi-arrows-angle-expand" id="focusModeIcon"></i>
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link text-white" href="#" data-lte-toggle="fullscreen">
          <i data-lte-icon="maximize" class="bi bi-arrows-fullscreen"></i>
          <i data-lte-icon="minimize" class="bi bi-fullscreen-exit" style="display: none"></i>
        </a>
      </li>
      <?php include __DIR__ . '/user_menu.php'; ?>
    </ul>
  </div>
</nav>
<style>
  /* Focus mode: sidebar hidden, page uses the full width */
  body.wo-full-screen .app-sidebar { display: none !important; }
  body.wo-full-screen .app-main,
  body.wo-full-screen .app-header,
  body.wo-full-screen .app-footer { margin-left: 0 !important; }
</style>
<script>
  (function () {
    var KEY = 'showlite_focus_mode';
    function apply(on) {
      document.body.classList.toggle('wo-full-screen', on);
      var btn = document.getElementById('focusModeToggle'), icon = document.getElementById('focusModeIcon');
      if (icon) icon.className = on ? 'bi bi-arrows-angle-contract' : 'bi bi-arrows-angle-expand';
      if (btn) {
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.title = on ? 'Show sidebar' : 'Toggle full width (hide sidebar)';
      }
    }
    var saved = false;
    try { saved = localStorage.getItem(KEY) === '1'; } catch (e) {}
    apply(saved);   // restore before the page is shown, so the sidebar doesn't flash
    if (window.__focusModeBound) return;
    window.__focusModeBound = true;
    document.addEventListener('click', function (e) {
      var btn = e.target.closest && e.target.closest('#focusModeToggle');
      if (!btn) return;
      e.preventDefault();
      var on = !document.body.classList.contains('wo-full-screen');
      apply(on);
      try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (err) {}
    });
  })();
</script>
