  <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css"
      integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q="
      crossorigin="anonymous" />
  <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css"
      integrity="sha256-tZHrRjVqNSRyWg2wbppGnT833E/Ys0DHWGwT04GiqQg="
      crossorigin="anonymous" />
  <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
      integrity="sha256-9kPW/n5nn53j4WMRYAxe9c1rCY96Oogo/MKSVdKzPmI="
      crossorigin="anonymous" />
  <link rel="stylesheet" href="dist/css/adminlte.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <!-- style for tr td th center  -->


<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" />


<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
/* Pages style every bare "input { width:100%; border:none; padding:2px 3px }" (for their tables), which breaks the
   text box of SweetAlert2 prompts (e.g. "type the number to confirm delete"). Restore a normal box. */
.swal2-popup input.swal2-input {
    width: calc(100% - 4em) !important;
    max-width: calc(100% - 4em) !important;
    box-sizing: border-box !important;
    height: 2.625em !important;
    margin: 1em 2em 3px !important;
    padding: 0 .75em !important;
    border: 1px solid #d9d9d9 !important;
    border-radius: .25em !important;
    font-size: 1.125em !important;
}
.swal2-popup input.swal2-input:focus {
    border-color: #b4dbed !important;
    box-shadow: 0 0 0 3px rgba(100, 150, 200, .5) !important;
}
</style>
<?php
// Role-based access control: hides buttons/links this user can't use (enforce mode) and
// exposes window.RBAC for scripts. See config/rbac/ui.php.
if (function_exists('rbac_ui_head')) {
    echo rbac_ui_head();
}
?>
