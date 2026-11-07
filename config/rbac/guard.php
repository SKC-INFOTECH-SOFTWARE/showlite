<?php
/**
 * RBAC central enforcement point - included at the end of config/session.php, so it runs
 * on every page, print/Excel page and protected endpoint after the login check.
 * See guard_functions.php for the resolve -> infer -> decide -> deny steps.
 */
require_once __DIR__ . '/guard_functions.php';

rbac_guard();
