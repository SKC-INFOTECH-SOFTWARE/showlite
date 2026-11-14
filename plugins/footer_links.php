<script
    src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js"
    integrity="sha256-dghWARbRe2eLlIJ56wNB+b760ywulqK3DzZYEpsg2fQ="
    crossorigin="anonymous"></script>
<script
    src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"
    integrity="sha384-I7E8VVD/ismYTF4hNIPjVp/Zjvgyol6VFvRkX/vR+Vc4jQkC+hVqc2pM8ODewa9r"
    crossorigin="anonymous"></script>
<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js"
    integrity="sha384-0pUGZvbkm6XF6gxjEnlmuGrJXVbNuzT9qBBavbLwCsOGabYfZo0T0to5eqruptLy"
    crossorigin="anonymous"></script>
<script src="dist/js/adminlte.js"></script>
<script>
// Sidebar: when a group is opened, scroll the sidebar so its items are in view (the header stays visible).
document.addEventListener('DOMContentLoaded', function () {
  const wrapper = document.querySelector('.sidebar-wrapper');
  if (!wrapper) return;
  wrapper.addEventListener('click', function (e) {
    const link = e.target.closest('.nav-link[href="#"]');          // a group header
    if (!link) return;
    const li = link.closest('.nav-item');
    setTimeout(function () {                                        // wait for the 300 ms slide animation
      if (!li.classList.contains('menu-open')) return;
      const box = wrapper.getBoundingClientRect(), r = li.getBoundingClientRect();
      if (r.bottom > box.bottom)                                    // items run below the visible area
        wrapper.scrollTop += Math.min(r.bottom - box.bottom + 12, r.top - box.top - 8);
      else if (r.top < box.top)                                     // header is above the visible area
        wrapper.scrollTop -= box.top - r.top + 8;
    }, 320);
  });
});
</script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<!-- shows every date input as dd/mm/yyyy (calendar pick only); the value sent stays yyyy-mm-dd -->
<script src="includes/date_dmy.js"></script>