-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 09, 2026 at 10:22 AM
-- Server version: 11.8.3-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `showlite_aluminium_industries_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `id` int(11) NOT NULL,
  `username` varchar(50) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `role` enum('ADMIN','SUPER ADMIN') NOT NULL DEFAULT 'ADMIN',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin`
--

INSERT INTO `admin` (`id`, `username`, `password`, `email`, `role`, `is_active`, `last_login_at`, `created_at`, `updated_at`) VALUES
(2, 'suadmin', 'suadmin', 'abc@gmail.com', 'SUPER ADMIN', 1, '2026-12-09 10:22:30', '2025-06-27 08:22:16', '2026-12-09 10:22:30'),
(3, 'admin', 'admin', 'admin@gmail.com', 'ADMIN', 1, '2026-12-07 06:11:49', '2025-06-27 08:29:15', '2026-12-07 06:11:49');

-- --------------------------------------------------------

--
-- Table structure for table `app_errors`
--

CREATE TABLE `app_errors` (
  `error_id` int(10) UNSIGNED NOT NULL,
  `fingerprint` char(32) NOT NULL,
  `level` enum('fatal','exception','warning','notice','deprecated') NOT NULL,
  `message` text NOT NULL,
  `file` varchar(255) NOT NULL DEFAULT '',
  `line` int(11) NOT NULL DEFAULT 0,
  `first_page` varchar(150) DEFAULT NULL,
  `occurrences` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `first_seen` datetime NOT NULL,
  `last_seen` datetime NOT NULL,
  `status` enum('open','resolved','ignored') NOT NULL DEFAULT 'open',
  `regressed` tinyint(1) NOT NULL DEFAULT 0,
  `note` varchar(500) DEFAULT NULL,
  `resolved_by` int(11) DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `app_errors`
--

INSERT INTO `app_errors` (`error_id`, `fingerprint`, `level`, `message`, `file`, `line`, `first_page`, `occurrences`, `first_seen`, `last_seen`, `status`, `regressed`, `note`, `resolved_by`, `resolved_at`) VALUES
(1, '8971234ddbc3411c72d541bbabd970b8', 'deprecated', 'htmlspecialchars(): Passing null to parameter #1 ($string) of type string is deprecated', 'work_order_details.php', 1725, 'work_order_details.php', 10, '2026-11-11 22:01:42', '2026-11-13 10:53:29', 'resolved', 0, NULL, 2, '2026-11-16 13:19:10'),
(11, '855c111269bdca3d0fe4a313535ac145', 'exception', 'mysqli_sql_exception: Unknown column \'term_name\' in \'SELECT\'', 'C:/Users/user/AppData/Local/Temp/q.php', 2, 'q.php', 2, '2026-11-16 18:05:39', '2026-11-19 18:40:47', 'open', 1, 'Caused by a throw-away test script of mine (q.php), not by the application. Nothing to fix.', 2, '2026-11-16 18:40:16'),
(12, 'b41198065e36ab332a50c0d2fc9af02f', 'exception', 'mysqli_sql_exception: Unknown column \'bsd.total_qty\' in \'SELECT\'', 'summary_bill_by_value.php', 114, 'summary_bill_by_value.php', 5, '2026-11-16 18:06:08', '2026-11-16 18:06:22', 'resolved', 0, 'summary_bill_by_value.php selected bill_summary_details.total_qty, which does not exist (the column is this_bill_qty). Fixed 2026-11-16; Aluminium now has its own column.', 2, '2026-11-16 18:40:16'),
(17, '9c2facc0a628c50b8cbd28418e97a511', 'warning', 'Undefined variable $htmlspecialchars', 'report_proforma_invoice.php', 303, 'report_proforma_invoice.php', 2, '2026-11-16 18:37:03', '2026-11-16 18:37:18', 'resolved', 0, 'Typo $htmlspecialchars( instead of htmlspecialchars( on 10 receipt/proforma pages. Fixed 2026-11-16.', 2, '2026-11-16 18:40:16'),
(18, 'a963d8f5324ad19196733ac849d79284', 'exception', 'Error: Value of type null is not callable', 'report_proforma_invoice.php', 303, 'report_proforma_invoice.php', 2, '2026-11-16 18:37:03', '2026-11-16 18:37:18', 'resolved', 0, 'Same cause as error 17. Fixed 2026-11-16.', 2, '2026-11-16 18:40:16'),
(21, '6c84dfc902512894c13d42a863b63b49', 'warning', 'Undefined variable $htmlspecialchars', 'view_proforma_invoice.php', 144, 'view_proforma_invoice.php', 1, '2026-11-16 18:37:19', '2026-11-16 18:37:19', 'resolved', 0, 'Same cause as error 17 (view_proforma_invoice.php). Fixed 2026-11-16.', 2, '2026-11-16 18:40:16'),
(22, '1be70a4f4b5dc59183de383f074d5e51', 'exception', 'Error: Value of type null is not callable', 'view_proforma_invoice.php', 144, 'view_proforma_invoice.php', 1, '2026-11-16 18:37:19', '2026-11-16 18:37:19', 'resolved', 0, 'Same cause as error 17 (view_proforma_invoice.php). Fixed 2026-11-16.', 2, '2026-11-16 18:40:16'),
(23, '7ff4d6de08cb5c4f8eb6413b25b470ed', 'fatal', 'Uncaught mysqli_sql_exception: Table \'showlite_aluminium_industries_db.proforma_invoices\' doesn\'t exist in Command line code:1\nStack trace:\n#0 Command line code(1): mysqli->query(\'SELECT MIN(prof...\')\n#1 {main}\n  thrown', 'Command line code', 1, 'Standard input code', 1, '2026-11-16 18:39:52', '2026-11-16 18:39:52', 'resolved', 0, 'Caused by a throw-away test command of mine (wrong table name), not by the application. Nothing to fix.', 2, '2026-11-16 18:40:16'),
(25, '56aec3555b6e6ea073f05f7e2caa7032', 'warning', 'Undefined array key \"under\"', 'tax_invoice_print.php', 596, 'tax_invoice_print.php', 24, '2026-11-21 10:59:30', '2026-11-21 11:01:52', 'open', 0, NULL, NULL, NULL),
(33, '3255624a23a0d1f491d80bac9d5370f3', 'warning', 'Undefined array key \"under\"', 'tax_invoice_print.php', 600, 'tax_invoice_print.php', 156, '2026-11-21 11:02:47', '2026-11-21 11:20:46', 'open', 0, NULL, NULL, NULL),
(76, 'ccce9edf2834a2ec158920cf8c26202d', 'warning', 'Undefined array key \"under\"', 'tax_invoice_print.php', 602, 'tax_invoice_print.php', 165, '2026-11-21 11:08:36', '2026-12-09 14:41:55', 'open', 0, NULL, NULL, NULL),
(86, '186871f9085ba94ca9b34bcfed61900a', 'warning', 'Undefined array key \"under\"', 'tax_invoice_print.php', 601, 'tax_invoice_print.php', 30, '2026-11-21 11:21:06', '2026-11-21 11:21:23', 'open', 0, NULL, NULL, NULL),
(149, '30c4e292faf7a25b690ab390afc24edd', 'exception', 'mysqli_sql_exception: Table \'showlite_aluminium_industries_db.bill_summary_of_work_order_challan\' doesn\'t exist', 'add_order_summary_bill.php', 149, 'add_order_summary_bill.php', 3, '2026-12-07 17:46:56', '2026-12-07 17:47:07', 'open', 0, NULL, NULL, NULL),
(152, '6612554e54bea102a591476b8bdeaf85', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 332, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(153, '9d9bc449e6ce177e0e73938e2b6bfbea', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 332, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(154, 'bcb225cd46997b210b79cfcddff7a801', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 337, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(155, '1529f9fac1dbbc73eddfe18970c551d2', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 337, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(156, 'b9aa45151890d24172a9e49f201ad471', 'deprecated', 'strtotime(): Passing null to parameter #1 ($datetime) of type string is deprecated', 'challan_print_materials.php', 337, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(157, '321154091a3f8720430b4b0656077dd5', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 445, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(158, 'a1c6d15e635066e1ff580343a94d8f65', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 445, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(159, 'f1471d2ed78fd01417783f0302ebd1fa', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 446, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(160, 'cf3cea77c89d33b2cfafce8bd5b368f8', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 446, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(161, '22c83331a7d8debae43ace259a6543e6', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 463, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(162, '916d523f9a24e07e838a1b0c920392d5', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 463, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(163, '962ee9ae18382671a345eb23083b7dbf', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 470, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(164, 'b9ea1c8fd07b8a8081335d5c1ec65a12', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 470, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(165, '5992d1fb9c58d45e4077be1640b8f152', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 484, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(166, 'c1c70bead4d7014da8627a354a63cfa2', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 484, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(167, '71a5ee8fc45a36d3e3a03bcac511f0da', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 501, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(168, 'fe100b3a4dafea8205fb5b610b3710a4', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 501, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(169, 'ef314c94a15348ea4bf11e7415bff24e', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 508, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(170, '94901f8930d72e42d396df5b05b3fff7', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 508, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(171, 'd6322edd4beca7cc969493090c2a3f6d', 'deprecated', 'strtotime(): Passing null to parameter #1 ($datetime) of type string is deprecated', 'challan_print_materials.php', 508, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(172, '670de5a3c989bea0320bd4d019b892bc', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 522, 'challan_print_materials.php', 2, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(173, 'f3cdc57efea7195704ab0874a3ca7208', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 522, 'challan_print_materials.php', 2, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(174, 'e4e81d8341166b932734d5b999157fe0', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 539, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(175, 'd1d56541c7ecb4ddb7fa2bc504f83096', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 539, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(176, '77f7161cea3187d1ad86a7e117fdec4c', 'warning', 'Undefined variable $top_display_note', 'challan_print_materials.php', 583, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(177, '87571b20b03967e9a9655271b7785eb3', 'warning', 'Undefined variable $challan_for', 'challan_print_materials.php', 583, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(178, '3be51e79bbd6432985220915a5567a04', 'warning', 'Undefined variable $challan_details', 'challan_print_materials.php', 639, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(179, '2b57786989dcbb1208986c5413bce661', 'exception', 'TypeError: count(): Argument #1 ($value) must be of type Countable|array, null given', 'challan_print_materials.php', 639, 'challan_print_materials.php', 1, '2026-12-07 18:19:23', '2026-12-07 18:19:23', 'open', 0, NULL, NULL, NULL),
(180, '15e223df0f7f02aad8ece708cbfd7db2', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 344, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(181, 'c269ecd90e1162c55a4dab173721831c', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 344, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(182, 'ed8485eadc11c87f52a3a8c4ae1c9651', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 349, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(183, 'f202f72ad6577c7660f0ce8026781f29', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 349, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(184, 'a1f8da47adc3750bd39846691b26d772', 'deprecated', 'strtotime(): Passing null to parameter #1 ($datetime) of type string is deprecated', 'challan_print_materials.php', 349, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(185, '39b581b29b24a543744d3b7e8005b8e6', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 457, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(186, '8f6d11a7bab4ba1285a9fd5cb6cb1e4d', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 457, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(187, 'cb57ba7f995a4111f002273341419791', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 458, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(188, '47cd75a90bc5122d6bca24e05073e474', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 458, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(189, '6e902e9a07fb998f0cf5252b840dc5c4', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 475, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(190, '6d74970afcdadae57b34194696015d53', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 475, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(191, '56e533309c7944e5b78ec314f615ac38', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 482, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(192, '3d2e291893222b41d9744e17df880c4c', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 482, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(193, '693fc99476a6d09d20d4aeee97e4838b', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 496, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(194, '7742a17eeba96610c9059595a4f2644c', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 496, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(195, '121e7352e9533b5cd2ef2dfd203f592f', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 513, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(196, '11f37aeee314718fe43e340e82d0c962', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 513, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(197, '091c799d3a446a6ab008f29220d8e036', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 520, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(198, 'bc49ab6dc516bdabbe6d2d0b8d882602', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 520, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(199, '4b5f371cbdb364560966d2c828d39971', 'deprecated', 'strtotime(): Passing null to parameter #1 ($datetime) of type string is deprecated', 'challan_print_materials.php', 520, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(200, 'fc4e953243aa605927488c7ce5f8d195', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 534, 'challan_print_materials.php', 2, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(201, 'fcf7533be4d93dbb3d1773a6c82a8948', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 534, 'challan_print_materials.php', 2, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(202, 'a88fb9a82d4561e7673176ce71fe5080', 'warning', 'Undefined variable $row_1', 'challan_print_materials.php', 551, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(203, '76ca0e96afc24ca0b70f4885b1344b84', 'warning', 'Trying to access array offset on value of type null', 'challan_print_materials.php', 551, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(204, '4a70e080f25c66f40d43bd197c7abd44', 'warning', 'Undefined variable $top_display_note', 'challan_print_materials.php', 595, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(205, '2f9115bb1c6e95bd701446f926310dd7', 'warning', 'Undefined variable $challan_for', 'challan_print_materials.php', 595, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(206, 'd4087a98ce1ea5b552d4ac3a0103b8f8', 'warning', 'Undefined variable $challan_details', 'challan_print_materials.php', 651, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(207, '11d0a11bf39087b299e1dc5fc933b291', 'exception', 'TypeError: count(): Argument #1 ($value) must be of type Countable|array, null given', 'challan_print_materials.php', 651, 'challan_print_materials.php', 1, '2026-12-09 11:52:56', '2026-12-09 11:52:56', 'open', 0, NULL, NULL, NULL),
(209, 'da2fc6bda104541124d6a20739633ab5', 'warning', 'Undefined array key \"under\"', 'tax_invoice_print.php', 603, 'tax_invoice_print.php', 3, '2026-12-09 14:46:34', '2026-12-09 14:46:34', 'open', 0, NULL, NULL, NULL),
(210, '5ddf9a76cf40c013023222080fe9cd8b', 'warning', 'Trying to access array offset on value of type null', 'direct_bill_print.php', 106, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(211, '2038e9fa640b052a8ce3904ac659c1e7', 'warning', 'Trying to access array offset on value of type null', 'direct_bill_print.php', 107, 'direct_bill_print.php', 3, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(212, '685772b5bb8bf45019e673454a572c19', 'warning', 'Undefined array key \"client_name\"', 'direct_bill_print.php', 319, 'direct_bill_print.php', 2, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(213, 'a6e2dc77427104e8a91381466db1b8e5', 'warning', 'Undefined array key \"client_address\"', 'direct_bill_print.php', 329, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(214, '2da485fe353842622d67b1e6ebf0a8d0', 'warning', 'Undefined array key \"site_name\"', 'direct_bill_print.php', 352, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(215, '962abcbf68d5d6a5585e82b356ad5ef6', 'warning', 'Undefined array key \"bill_no\"', 'direct_bill_print.php', 357, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(216, 'd5a8c82b9317e94c40422d7ed4113114', 'warning', 'Undefined array key \"site_address\"', 'direct_bill_print.php', 364, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(217, '9a582faba2853a37ced015fdd41b2f1a', 'warning', 'Undefined array key \"bill_date\"', 'direct_bill_print.php', 369, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(218, '1f6fc24adca6fd7f14edb2a86dc184e8', 'warning', 'Undefined array key \"client_gstin\"', 'direct_bill_print.php', 377, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(219, 'd6b1a663611f62c979e1cf669e35f690', 'warning', 'Undefined array key \"site_state\"', 'direct_bill_print.php', 381, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(220, '92fbfa64ead091b5f1e3870af688a689', 'warning', 'Undefined array key \"bill_no\"', 'direct_bill_print.php', 403, 'direct_bill_print.php', 2, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(221, '5571e2ac6d100f124f5468731c798cd2', 'warning', 'Undefined array key \"bill_header_description\"', 'direct_bill_print.php', 445, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(222, '61dedebd1e5e6a42f050a562f4d7c9a4', 'warning', 'Undefined array key \"taxable_value_for_gst\"', 'direct_bill_print.php', 544, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(223, '760ba132a0d3cf46d1832167f5c0d9c4', 'warning', 'Undefined array key \"sgst_value\"', 'direct_bill_print.php', 550, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(224, '1b87bfa49dae70b00e6ea04e9d918ea4', 'warning', 'Undefined array key \"cgst_value\"', 'direct_bill_print.php', 551, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(225, '4b493a1de0b4a86f111e7f6a0667201d', 'warning', 'Undefined array key \"sgst_value\"', 'direct_bill_print.php', 552, 'direct_bill_print.php', 2, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(226, '7bc98e69c5a7d84e56b2d8ee91ebb296', 'deprecated', 'round(): Passing null to parameter #1 ($num) of type int|float is deprecated', 'direct_bill_print.php', 552, 'direct_bill_print.php', 2, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(227, 'b3c71ec79d8332cef8050d2d5eb5ac7d', 'deprecated', 'round(): Passing null to parameter #1 ($num) of type int|float is deprecated', 'direct_bill_print.php', 576, 'direct_bill_print.php', 1, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL),
(228, '733300f4f4de3ed30f7de7366da8b0d0', 'deprecated', 'round(): Passing null to parameter #1 ($num) of type int|float is deprecated', 'direct_bill_print.php', 573, 'direct_bill_print.php', 2, '2026-12-09 14:47:06', '2026-12-09 14:47:06', 'open', 0, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `app_error_events`
--

CREATE TABLE `app_error_events` (
  `event_id` int(10) UNSIGNED NOT NULL,
  `error_id` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL,
  `page` varchar(150) DEFAULT NULL,
  `method` varchar(10) DEFAULT NULL,
  `uri` varchar(500) DEFAULT NULL,
  `request_data` text DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `username` varchar(100) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `trace` text DEFAULT NULL,
  `count_in_request` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `handled` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `app_error_events`
--

INSERT INTO `app_error_events` (`event_id`, `error_id`, `created_at`, `page`, `method`, `uri`, `request_data`, `user_id`, `username`, `ip`, `user_agent`, `trace`, `count_in_request`, `handled`) VALUES
(1, 1, '2026-11-11 22:01:42', 'work_order_details.php', 'GET', '/showlite/work_order_details.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '122.168.95.126', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '#0 work_order_details.php:1725 htmlspecialchars()', 1, 0),
(2, 1, '2026-11-11 22:04:19', 'work_order_details.php', 'GET', '/showlite/work_order_details.php?id=11&back=client_id%3D%26site_id%3D%26from_date%3D%26to_date%3D%26work_order_no%3D&report=true', '{\"get\":{\"id\":\"11\",\"back\":\"client_id=&site_id=&from_date=&to_date=&work_order_no=\",\"report\":\"true\"}}', 2, 'suadmin', '122.168.95.126', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '#0 work_order_details.php:1725 htmlspecialchars()', 1, 0),
(3, 1, '2026-11-11 22:04:22', 'work_order_details.php', 'GET', '/showlite/work_order_details.php?id=11&edit=true&back=client_id%3D%26site_id%3D%26from_date%3D%26to_date%3D%26work_order_no%3D&report=true', '{\"get\":{\"id\":\"11\",\"edit\":\"true\",\"back\":\"client_id=&site_id=&from_date=&to_date=&work_order_no=\",\"report\":\"true\"}}', 2, 'suadmin', '122.168.95.126', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '#0 work_order_details.php:1725 htmlspecialchars()', 1, 0),
(4, 1, '2026-11-11 22:04:50', 'work_order_details.php', 'GET', '/showlite/work_order_details.php?id=11&back=client_id%3D%26site_id%3D%26from_date%3D%26to_date%3D%26work_order_no%3D&report=true', '{\"get\":{\"id\":\"11\",\"back\":\"client_id=&site_id=&from_date=&to_date=&work_order_no=\",\"report\":\"true\"}}', 2, 'suadmin', '122.168.95.126', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '#0 work_order_details.php:1725 htmlspecialchars()', 1, 0),
(5, 1, '2026-11-11 22:09:16', 'work_order_details.php', 'GET', '/showlite/work_order_details.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '122.168.95.126', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '#0 work_order_details.php:1725 htmlspecialchars()', 1, 0),
(6, 1, '2026-11-11 22:09:36', 'work_order_details.php', 'GET', '/showlite/work_order_details.php?id=11&edit=true', '{\"get\":{\"id\":\"11\",\"edit\":\"true\"}}', 2, 'suadmin', '122.168.95.126', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '#0 work_order_details.php:1725 htmlspecialchars()', 1, 0),
(7, 1, '2026-11-11 22:09:40', 'work_order_details.php', 'GET', '/showlite/work_order_details.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '122.168.95.126', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '#0 work_order_details.php:1725 htmlspecialchars()', 1, 0),
(8, 1, '2026-11-11 22:12:01', 'work_order_details.php', 'GET', '/showlite/work_order_details.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '122.168.95.126', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '#0 work_order_details.php:1725 htmlspecialchars()', 1, 0),
(9, 1, '2026-11-13 10:52:57', 'work_order_details.php', 'GET', '/showlite/work_order_details.php?id=11&back=client_id%3D%26site_id%3D%26from_date%3D%26to_date%3D%26work_order_no%3D&report=true', '{\"get\":{\"id\":\"11\",\"back\":\"client_id=&site_id=&from_date=&to_date=&work_order_no=\",\"report\":\"true\"}}', 2, 'suadmin', '103.182.107.153', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '#0 work_order_details.php:1725 htmlspecialchars()', 1, 0),
(10, 1, '2026-11-13 10:53:29', 'work_order_details.php', 'GET', '/showlite/work_order_details.php?id=11&edit=true&back=client_id%3D%26site_id%3D%26from_date%3D%26to_date%3D%26work_order_no%3D&report=true', '{\"get\":{\"id\":\"11\",\"edit\":\"true\",\"back\":\"client_id=&site_id=&from_date=&to_date=&work_order_no=\",\"report\":\"true\"}}', 2, 'suadmin', '103.182.107.153', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '#0 work_order_details.php:1725 htmlspecialchars()', 1, 0),
(11, 11, '2026-11-16 18:05:39', 'q.php', 'CLI', '', NULL, NULL, NULL, '', '', '#0 C:/Users/user/AppData/Local/Temp/q.php:2 mysqli->query()', 1, 0),
(12, 12, '2026-11-16 18:06:08', 'summary_bill_by_value.php', 'GET', '', '{\"get\":{\"work_order_id\":\"12\",\"client_id\":\"1\",\"site_id\":\"1\"}}', 2, NULL, '', '', '#0 summary_bill_by_value.php:114 mysqli->prepare()\n#1 C:/Users/user/AppData/Local/Temp/dmytest/render3.php:9 include()', 1, 0),
(13, 12, '2026-11-16 18:06:12', 'summary_bill_by_value.php', 'GET', '', '{\"get\":{\"work_order_no\":\"VERBAL-7\",\"from_date\":\"\",\"to_date\":\"\"}}', 2, NULL, '', '', '#0 summary_bill_by_value.php:114 mysqli->prepare()\n#1 C:/Users/user/AppData/Local/Temp/dmytest/render3.php:9 include()', 1, 0),
(14, 12, '2026-11-16 18:06:15', 'summary_bill_by_value.php', 'GET', '', '{\"get\":{\"client_id\":\"1\",\"site_id\":\"1\",\"work_order_no\":\"VERBAL-7\"}}', 2, NULL, '', '', '#0 summary_bill_by_value.php:114 mysqli->prepare()\n#1 C:/Users/user/AppData/Local/Temp/dmytest/render3.php:9 include()', 1, 0),
(15, 12, '2026-11-16 18:06:19', 'summary_bill_by_value.php', 'GET', '', '{\"get\":{\"client_id\":\"1\",\"site_id\":\"1\",\"work_order_no\":\"VERBAL-7\"}}', 2, NULL, '', '', '#0 summary_bill_by_value.php:114 mysqli->prepare()\n#1 C:/Users/user/AppData/Local/Temp/dmytest/render3.php:9 include()', 1, 0),
(16, 12, '2026-11-16 18:06:22', 'summary_bill_by_value.php', 'GET', '', '{\"get\":{\"client_id\":\"1\",\"site_id\":\"1\",\"work_order_no\":\"VERBAL-7\"}}', 2, NULL, '', '', '#0 summary_bill_by_value.php:114 mysqli->prepare()\n#1 C:/Users/user/AppData/Local/Temp/dmytest/render3.php:9 include()', 1, 0),
(17, 17, '2026-11-16 18:37:03', 'report_proforma_invoice.php', 'GET', '/software/showlite/report_proforma_invoice.php', NULL, 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 1, 0),
(18, 18, '2026-11-16 18:37:03', 'report_proforma_invoice.php', 'GET', '/software/showlite/report_proforma_invoice.php', NULL, 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 1, 0),
(19, 17, '2026-11-16 18:37:18', 'report_proforma_invoice.php', 'GET', '/software/showlite/report_proforma_invoice.php', NULL, 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 1, 0),
(20, 18, '2026-11-16 18:37:18', 'report_proforma_invoice.php', 'GET', '/software/showlite/report_proforma_invoice.php', NULL, 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 1, 0),
(21, 21, '2026-11-16 18:37:19', 'view_proforma_invoice.php', 'GET', '/software/showlite/view_proforma_invoice.php?id=7', '{\"get\":{\"id\":\"7\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 1, 0),
(22, 22, '2026-11-16 18:37:19', 'view_proforma_invoice.php', 'GET', '/software/showlite/view_proforma_invoice.php?id=7', '{\"get\":{\"id\":\"7\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 1, 0),
(23, 23, '2026-11-16 18:39:52', 'Standard input code', 'CLI', '', NULL, NULL, NULL, '', '', '', 1, 0),
(24, 11, '2026-11-19 18:40:47', 'q.php', 'CLI', '', NULL, NULL, NULL, '', '', '#0 C:/Users/user/AppData/Local/Temp/q.php:2 mysqli->query()', 1, 0),
(25, 25, '2026-11-21 10:59:30', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(26, 25, '2026-11-21 11:01:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(27, 25, '2026-11-21 11:01:38', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(28, 25, '2026-11-21 11:01:40', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(29, 25, '2026-11-21 11:01:50', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(30, 25, '2026-11-21 11:01:51', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(31, 25, '2026-11-21 11:01:52', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(32, 25, '2026-11-21 11:01:52', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(35, 33, '2026-11-21 11:02:48', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(36, 33, '2026-11-21 11:02:48', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(37, 33, '2026-11-21 11:02:49', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(38, 33, '2026-11-21 11:03:43', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(39, 33, '2026-11-21 11:03:45', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(40, 33, '2026-11-21 11:03:49', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(41, 33, '2026-11-21 11:04:55', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(42, 33, '2026-11-21 11:06:28', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(43, 33, '2026-11-21 11:06:29', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(44, 33, '2026-11-21 11:06:29', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(45, 33, '2026-11-21 11:06:29', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(46, 33, '2026-11-21 11:06:30', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(47, 33, '2026-11-21 11:06:30', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(48, 33, '2026-11-21 11:06:30', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(49, 33, '2026-11-21 11:06:31', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(50, 33, '2026-11-21 11:06:31', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(51, 33, '2026-11-21 11:06:31', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(52, 33, '2026-11-21 11:06:31', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(53, 33, '2026-11-21 11:06:32', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(54, 33, '2026-11-21 11:06:32', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(55, 33, '2026-11-21 11:06:32', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(56, 33, '2026-11-21 11:06:32', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(57, 33, '2026-11-21 11:06:32', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(58, 33, '2026-11-21 11:06:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(59, 33, '2026-11-21 11:06:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(60, 33, '2026-11-21 11:06:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(61, 33, '2026-11-21 11:06:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(62, 33, '2026-11-21 11:06:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(63, 33, '2026-11-21 11:06:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(64, 33, '2026-11-21 11:06:34', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(65, 33, '2026-11-21 11:06:34', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(66, 33, '2026-11-21 11:06:34', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(67, 33, '2026-11-21 11:06:34', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(68, 33, '2026-11-21 11:06:34', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(69, 33, '2026-11-21 11:06:35', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(70, 33, '2026-11-21 11:06:35', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(71, 33, '2026-11-21 11:06:35', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(72, 33, '2026-11-21 11:06:35', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(73, 33, '2026-11-21 11:06:35', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(74, 33, '2026-11-21 11:06:36', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(75, 33, '2026-11-21 11:06:38', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(77, 33, '2026-11-21 11:09:46', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(78, 33, '2026-11-21 11:11:50', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(79, 33, '2026-11-21 11:11:55', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(80, 33, '2026-11-21 11:16:18', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(81, 33, '2026-11-21 11:20:44', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(82, 33, '2026-11-21 11:20:45', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(83, 33, '2026-11-21 11:20:45', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(84, 33, '2026-11-21 11:20:46', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(85, 33, '2026-11-21 11:20:46', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(86, 86, '2026-11-21 11:21:06', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(87, 86, '2026-11-21 11:21:11', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(88, 86, '2026-11-21 11:21:12', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(89, 86, '2026-11-21 11:21:12', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(90, 86, '2026-11-21 11:21:12', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(91, 86, '2026-11-21 11:21:12', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(92, 86, '2026-11-21 11:21:13', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(93, 86, '2026-11-21 11:21:13', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(94, 86, '2026-11-21 11:21:23', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(95, 86, '2026-11-21 11:21:23', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(100, 76, '2026-11-21 11:22:29', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(101, 76, '2026-11-21 11:22:30', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(102, 76, '2026-11-21 11:22:30', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(103, 76, '2026-11-21 11:22:30', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(104, 76, '2026-11-21 11:22:30', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(105, 76, '2026-11-21 11:22:31', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(106, 76, '2026-11-21 11:22:31', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(107, 76, '2026-11-21 11:22:31', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(108, 76, '2026-11-21 11:22:31', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(109, 76, '2026-11-21 11:22:32', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(110, 76, '2026-11-21 11:22:32', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(111, 76, '2026-11-21 11:22:32', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(112, 76, '2026-11-21 11:22:32', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(113, 76, '2026-11-21 11:22:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(114, 76, '2026-11-21 11:22:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(115, 76, '2026-11-21 11:22:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(116, 76, '2026-11-21 11:22:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(117, 76, '2026-11-21 11:22:33', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(118, 76, '2026-11-21 11:22:35', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(119, 76, '2026-11-21 11:22:36', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(120, 76, '2026-11-21 11:22:36', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(121, 76, '2026-11-21 11:22:36', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(122, 76, '2026-11-21 11:22:36', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(123, 76, '2026-11-21 11:22:37', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(124, 76, '2026-11-21 11:22:44', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(125, 76, '2026-11-21 11:23:52', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(126, 76, '2026-11-21 11:25:08', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(127, 76, '2026-11-21 11:29:32', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(128, 76, '2026-11-21 11:35:02', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(129, 76, '2026-11-21 11:36:43', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(130, 76, '2026-11-21 11:37:31', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(131, 76, '2026-11-21 11:37:46', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(132, 76, '2026-11-21 11:38:52', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(133, 76, '2026-11-21 11:42:38', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(134, 76, '2026-11-21 11:51:17', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(135, 76, '2026-11-21 11:51:57', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(136, 76, '2026-11-21 11:51:58', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(137, 76, '2026-11-21 11:51:58', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(138, 76, '2026-11-21 11:52:29', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(139, 76, '2026-11-21 11:57:57', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(140, 76, '2026-11-21 12:05:34', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(141, 76, '2026-11-21 12:06:51', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '', 3, 0),
(142, 76, '2026-12-06 13:37:42', 'tax_invoice_print.php', 'GET', '/showlite/tax_invoice_print.php?bill_entry_id=45', '{\"get\":{\"bill_entry_id\":\"45\"}}', 2, 'suadmin', '223.185.32.53', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '', 3, 0),
(143, 76, '2026-12-06 15:05:42', 'tax_invoice_print.php', 'GET', '/showlite/tax_invoice_print.php?bill_entry_id=52', '{\"get\":{\"bill_entry_id\":\"52\"}}', 2, 'suadmin', '223.185.32.53', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '', 3, 0),
(144, 76, '2026-12-06 15:06:59', 'tax_invoice_print.php', 'GET', '/showlite/tax_invoice_print.php?bill_entry_id=52', '{\"get\":{\"bill_entry_id\":\"52\"}}', 2, 'suadmin', '223.185.32.53', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '', 3, 0),
(145, 76, '2026-12-06 15:07:47', 'tax_invoice_print.php', 'GET', '/showlite/tax_invoice_print.php?bill_entry_id=52', '{\"get\":{\"bill_entry_id\":\"52\"}}', 2, 'suadmin', '223.185.32.53', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '', 3, 0),
(146, 76, '2026-12-06 15:17:22', 'tax_invoice_print.php', 'GET', '/showlite/tax_invoice_print.php?bill_entry_id=54', '{\"get\":{\"bill_entry_id\":\"54\"}}', 2, 'suadmin', '223.185.32.53', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '', 3, 0),
(147, 76, '2026-12-06 15:20:32', 'tax_invoice_print.php', 'GET', '/showlite/tax_invoice_print.php?bill_entry_id=54', '{\"get\":{\"bill_entry_id\":\"54\"}}', 2, 'suadmin', '223.185.32.53', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '', 3, 0),
(148, 76, '2026-12-07 07:34:26', 'tax_invoice_print.php', 'GET', '/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '103.182.107.153', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '', 3, 0),
(149, 149, '2026-12-07 17:46:56', 'add_order_summary_bill.php', 'GET', '/software/showlite/add_order_summary_bill.php?bill_entry_id=20', '{\"get\":{\"bill_entry_id\":\"20\"}}', 2, 'suadmin', '', '', '#0 add_order_summary_bill.php:149 mysqli->prepare()\n#1 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(150, 149, '2026-12-07 17:47:03', 'add_order_summary_bill.php', 'GET', '/software/showlite/add_order_summary_bill.php?bill_entry_id=20', '{\"get\":{\"bill_entry_id\":\"20\"}}', 2, 'suadmin', '', '', '#0 add_order_summary_bill.php:149 mysqli->prepare()\n#1 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(151, 149, '2026-12-07 17:47:07', 'add_order_summary_bill.php', 'GET', '/software/showlite/add_order_summary_bill.php?bill_entry_id=20', '{\"get\":{\"bill_entry_id\":\"20\"}}', 2, 'suadmin', '', '', '#0 add_order_summary_bill.php:149 mysqli->prepare()\n#1 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(152, 152, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(153, 153, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(154, 154, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(155, 155, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(156, 156, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 challan_print_materials.php:337 strtotime()\n#1 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(157, 157, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(158, 158, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(159, 159, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(160, 160, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(161, 161, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(162, 162, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(163, 163, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(164, 164, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(165, 165, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(166, 166, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0);
INSERT INTO `app_error_events` (`event_id`, `error_id`, `created_at`, `page`, `method`, `uri`, `request_data`, `user_id`, `username`, `ip`, `user_agent`, `trace`, `count_in_request`, `handled`) VALUES
(167, 167, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(168, 168, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(169, 169, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(170, 170, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(171, 171, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 challan_print_materials.php:508 strtotime()\n#1 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(172, 172, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 2, 0),
(173, 173, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 2, 0),
(174, 174, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(175, 175, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(176, 176, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(177, 177, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(178, 178, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(179, 179, '2026-12-07 18:19:23', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=64', '{\"get\":{\"id\":\"64\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(180, 180, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(181, 181, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(182, 182, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(183, 183, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(184, 184, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 challan_print_materials.php:349 strtotime()\n#1 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(185, 185, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(186, 186, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(187, 187, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(188, 188, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(189, 189, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(190, 190, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(191, 191, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(192, 192, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(193, 193, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(194, 194, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(195, 195, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(196, 196, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(197, 197, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(198, 198, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(199, 199, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 challan_print_materials.php:520 strtotime()\n#1 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(200, 200, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 2, 0),
(201, 201, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 2, 0),
(202, 202, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(203, 203, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(204, 204, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(205, 205, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(206, 206, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(207, 207, '2026-12-09 11:52:56', 'challan_print_materials.php', 'GET', '/software/showlite/challan_print_materials.php?id=11', '{\"get\":{\"id\":\"11\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(208, 76, '2026-12-09 14:41:55', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '', 3, 0),
(209, 209, '2026-12-09 14:46:34', 'tax_invoice_print.php', 'GET', '/software/showlite/tax_invoice_print.php?bill_entry_id=46', '{\"get\":{\"bill_entry_id\":\"46\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 3, 0),
(210, 210, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(211, 211, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 3, 0),
(212, 212, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 2, 0),
(213, 213, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(214, 214, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(215, 215, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(216, 216, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(217, 217, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(218, 218, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(219, 219, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(220, 220, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 2, 0),
(221, 221, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(222, 222, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(223, 223, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(224, 224, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(225, 225, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 2, 0),
(226, 226, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 direct_bill_print.php:552 round()\n#1 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 2, 0),
(227, 227, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 direct_bill_print.php:576 round()\n#1 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 1, 0),
(228, 228, '2026-12-09 14:47:06', 'direct_bill_print.php', 'GET', '/software/showlite/direct_bill_print.php?bill_entry_id=37', '{\"get\":{\"bill_entry_id\":\"37\"}}', 2, 'suadmin', '', '', '#0 direct_bill_print.php:573 round()\n#1 C:/Users/user/AppData/Local/Temp/claude/s/166682506124/scratchpad/run_page.php:11 include()', 2, 0);

-- --------------------------------------------------------

--
-- Table structure for table `bank_master`
--

CREATE TABLE `bank_master` (
  `bank_master_id` int(11) NOT NULL,
  `company_name` varchar(200) DEFAULT NULL,
  `bank_name` varchar(200) DEFAULT NULL,
  `account_no` varchar(50) DEFAULT NULL,
  `ifsc_code` varchar(50) DEFAULT NULL,
  `branch_name` varchar(100) DEFAULT NULL,
  `address` varchar(200) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bank_master`
--

INSERT INTO `bank_master` (`bank_master_id`, `company_name`, `bank_name`, `account_no`, `ifsc_code`, `branch_name`, `address`) VALUES
(1, 'SHOWLITE ALUMINIUM INDUSTRIES PVT. LTD.', 'IDBI BANK', '263102000000790', 'IBKL0000263', 'Kakurgachi Branch', 'Kolkata-700054');

-- --------------------------------------------------------

--
-- Table structure for table `billing_terms_master`
--

CREATE TABLE `billing_terms_master` (
  `billing_terms_id` int(11) NOT NULL,
  `billing_term` varchar(255) DEFAULT NULL,
  `short_form` varchar(20) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `challan_for_id` int(11) DEFAULT NULL,
  `display_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `billing_terms_master`
--

INSERT INTO `billing_terms_master` (`billing_terms_id`, `billing_term`, `short_form`, `description`, `is_active`, `challan_for_id`, `display_order`, `created_at`, `updated_at`) VALUES
(1, 'DELIVERY OF ALUMINIUM MATERIALS', 'ALUMINIUM', 'INTERM VALUE UPON THE DELIVERY OF ALUMINIUM MATERIALS', 1, 3, 5, '2025-08-21 16:45:42', '2026-09-05 13:34:32'),
(2, 'DELEVERY OF OUTER-FRAME MATERIALS', 'FRAMES', 'INTERIM VALUE UPON THE DELIVERY OF OUTER-FRAMES MATERIALS', 1, 1, 10, '2025-08-21 16:48:18', '2026-09-05 13:34:32'),
(3, 'DELIVERY OF SHUTTER MATERIALS', 'SHUTTERS', 'INTERIM VALUE UPON THE DELIVERY OF SHUTTER MATERIALS', 1, 2, 20, '2025-08-21 16:49:01', '2026-09-05 13:34:32'),
(4, 'INSTALLATION OF FRAMES', 'INSTALLATION', 'INTERIM VALUE UPON THE INSTALLATION OF FRAMES', 1, 31, 40, '2025-08-21 16:49:42', '2026-09-05 13:34:32'),
(5, 'DELIVERY OF GLASS', 'GLASS', 'INTERIM VALUE UPON THE DELIVERY OF GLASS', 1, 6, 30, '2025-08-21 17:28:56', '2026-09-05 13:34:32'),
(6, 'FIXING OF GLASS', 'GLASS FIXING', 'INTERIM VALUE UPON THE FIXING OF GLASS', 1, 32, 50, '2025-08-21 17:29:36', '2026-09-05 13:34:32'),
(7, 'COMPLETION OF WINDOWS', 'COMPLETION', 'INTERIM VALUE UPON THE COMPLETION OF WINDOWS', 1, 33, 60, '2025-08-21 17:30:30', '2026-09-05 13:34:32');

-- --------------------------------------------------------

--
-- Table structure for table `bill_advance_master`
--

CREATE TABLE `bill_advance_master` (
  `bill_advance_id` int(11) NOT NULL,
  `advance_description` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bill_edit_log`
--

CREATE TABLE `bill_edit_log` (
  `log_id` int(11) NOT NULL,
  `bill_entry_id` int(11) NOT NULL,
  `work_order_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(60) NOT NULL,
  `detail` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_edit_log`
--

INSERT INTO `bill_edit_log` (`log_id`, `bill_entry_id`, `work_order_id`, `user_id`, `action`, `detail`, `created_at`) VALUES
(1, 50, 12, 0, 'previous_recalculated', '{\"reason\":\"window versions counted as one window\",\"detail_id\":207,\"previous\":[0,14]}', '2026-11-16 09:51:34'),
(2, 50, 12, 2, 'header_saved', '{\"bill_date\":[\"2026-11-12\",\"2026-11-12\"]}', '2026-11-17 11:04:16'),
(3, 50, 12, 2, 'header_saved', '{\"bill_date\":[\"2026-11-12\",\"2026-11-12\"]}', '2026-11-17 11:04:17'),
(4, 50, 12, 2, 'header_saved', '{\"bill_date\":[\"2026-11-12\",\"2026-11-12\"]}', '2026-11-17 11:04:17'),
(5, 45, 10, 2, 'header_saved', '{\"bill_date\":[\"2026-11-12\",\"2026-11-12\"]}', '2026-11-19 11:16:17'),
(6, 46, 10, 2, 'header_saved', '{\"bill_date\":[\"2026-11-12\",\"2026-11-12\"]}', '2026-11-21 05:19:08'),
(7, 45, 10, 2, 'header_saved', '{\"bill_date\":[\"2026-11-12\",\"2026-11-12\"]}', '2026-12-06 13:37:10'),
(8, 45, 10, 2, 'header_saved', '{\"bill_date\":[\"2026-11-12\",\"2026-11-12\"]}', '2026-12-06 13:44:09'),
(9, 52, 13, 2, 'header_saved', '{\"bill_date\":[\"2026-12-06\",\"2026-12-06\"]}', '2026-12-06 15:06:53'),
(10, 52, 13, 2, 'header_saved', '{\"bill_date\":[\"2026-12-06\",\"2026-12-06\"]}', '2026-12-06 15:07:43'),
(11, 52, 13, 2, 'sheet_removed', '{\"bill_summary_id\":40,\"bill_for\":2,\"challans\":[63]}', '2026-12-06 15:09:25'),
(12, 54, 13, 2, 'sheet_updated', '{\"bill_summary_id\":43,\"bill_for\":[2,2],\"challans\":[[63,65],[63]],\"total_this_bill\":209,\"bill_for_value\":1204587.3}', '2026-12-06 15:17:46'),
(13, 54, 13, 2, 'sheet_updated', '{\"bill_summary_id\":43,\"bill_for\":[2,2],\"challans\":[[63],[63,65]],\"total_this_bill\":356,\"bill_for_value\":1700223.42}', '2026-12-06 15:18:14'),
(14, 54, 13, 2, 'sheet_updated', '{\"bill_summary_id\":43,\"bill_for\":[2,2],\"challans\":[[63,65],[63]],\"total_this_bill\":209,\"bill_for_value\":1204587.3}', '2026-12-06 15:18:49'),
(15, 54, 13, 2, 'sheet_updated', '{\"bill_summary_id\":43,\"bill_for\":[2,2],\"challans\":[[63],[63,65]],\"total_this_bill\":356,\"bill_for_value\":1700223.42}', '2026-12-06 15:19:31'),
(16, 54, 13, 2, 'sheet_updated', '{\"bill_summary_id\":44,\"bill_for\":[3,3],\"challans\":[[64,65],[64]],\"total_this_bill\":237,\"bill_for_value\":3092563.3}', '2026-12-06 15:19:41'),
(17, 54, 13, 2, 'header_saved', '{\"bill_date\":[\"2026-12-06\",\"2026-12-06\"]}', '2026-12-06 15:20:03'),
(18, 54, 13, 2, 'header_saved', '{\"bill_date\":[\"2026-12-06\",\"2026-12-06\"]}', '2026-12-06 15:20:26');

-- --------------------------------------------------------

--
-- Table structure for table `bill_entries`
--

CREATE TABLE `bill_entries` (
  `bill_entry_id` int(11) NOT NULL,
  `bill_no` varchar(50) DEFAULT NULL,
  `bill_date` date DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `site_id` int(11) DEFAULT NULL,
  `bill_through` varchar(50) DEFAULT NULL,
  `work_order_id` int(11) DEFAULT NULL,
  `direct_order_no` varchar(50) DEFAULT NULL,
  `bill_header_id` int(11) DEFAULT NULL,
  `note_line_1` varchar(255) DEFAULT NULL,
  `note_line_2` varchar(255) DEFAULT NULL,
  `note_line_3` varchar(255) DEFAULT NULL,
  `taxable_value_for_gst` decimal(14,2) NOT NULL DEFAULT 0.00,
  `cgst_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `sgst_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `igst_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `utgst_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `advance_description` varchar(255) DEFAULT NULL,
  `advance_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `direct_challan_total_sets` float NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_entries`
--

INSERT INTO `bill_entries` (`bill_entry_id`, `bill_no`, `bill_date`, `client_id`, `site_id`, `bill_through`, `work_order_id`, `direct_order_no`, `bill_header_id`, `note_line_1`, `note_line_2`, `note_line_3`, `taxable_value_for_gst`, `cgst_value`, `sgst_value`, `igst_value`, `utgst_value`, `advance_description`, `advance_amount`, `direct_challan_total_sets`) VALUES
(3, 'WC/26-27/003', '2026-09-25', 1, 1, 'DIRECT', NULL, 'VERBAL TESTING', 1, 'adfasdf', 'fasdfs', 'fasdfasfasddfs', 5955.00, 535.95, 535.95, 0.00, 0.00, NULL, 0.00, 0),
(5, 'WC/26-27/005', '2026-11-04', 3, 3, 'DIRECT', NULL, 'VERBAL by Narayanji', 2, 'THERE IS NO ADVANCE TO BE ADJUSTEDIN THIS BILL.KKKKKKKKKKKKkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk', 'EEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEsssssssssssssssssssssssssssssssss', 'rrrrrrrrrrrrrrrrrrrrrrrrrrrRRRRRRRRRRRRRRRRRRRRRRddddddddddddddddddddddddddDFFFFFFFFFFFFFF', 53267.00, 4794.03, 4794.03, 9588.06, 0.00, NULL, 0.00, 17),
(20, 'WC/26-27/006', '2026-11-06', 3, 3, 'WORK ORDER', 8, NULL, 1, 'a', 'b', 'c', 210199.04, 18917.91, 18917.91, 0.00, 0.00, NULL, 0.00, 0),
(29, 'WC/26-27/007', '2026-11-06', 3, 3, 'WORK ORDER', 8, NULL, 1, 'a', 'b', 'c', 84689.34, 7622.04, 7622.04, 0.00, 0.00, NULL, 0.00, 0),
(36, 'WC/26-27/008', '2026-11-07', 1, 1, 'DIRECT', NULL, 'test', 8, '', '', '', 10000.00, 900.00, 900.00, 1800.00, 0.00, NULL, 0.00, 0),
(37, 'WC/26-27/009', '2026-11-07', 3, 3, 'WORK ORDER', 8, NULL, 1, 'a', 'b', 'c', 4867946.98, 438115.23, 438115.23, 0.00, 0.00, NULL, 0.00, 0),
(40, 'WC/26-27/010', '2026-11-07', 1, 1, 'WORK ORDER', 9, NULL, 2, 'test', 'test', 'test', 10000.00, 900.00, 900.00, 0.00, 0.00, NULL, 0.00, 0),
(41, 'WC/26-27/011', '2026-11-07', 1, 1, 'DIRECT', NULL, 'SKCTEST-001', 1, 'test', 'test', 'test', 13794.00, 1241.46, 1241.46, 0.00, 0.00, NULL, 0.00, 12),
(45, 'WC/26-27/012', '2026-11-12', 4, 4, 'WORK ORDER', 10, NULL, 1, 'THERE IS NO ADVANCE TO BE ADJUSTEDIN THIS BILL.KKKKKKKKKKKKkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk', 'EEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEsssssssssssssssssssssssssssssssss', 'RERERERWREF GGGRTTRT TYTYTYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYY', 3768137.97, 339132.42, 339132.42, 0.00, 0.00, 'LESS: Mobilisation Advance (90%) - Adjusted on which GST already paid :', 0.00, 0),
(46, 'WC/26-27/013', '2026-11-12', 4, 4, 'WORK ORDER', 10, NULL, 1, 'THERE IS NO ADVANCE TO BE ADJUSTEDIN THIS BILL.KKKKKKKKKKKKkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk', 'EEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEsssssssssssssssssssssssssssssssss', 'RERERERWREF GGGRTTRT TYTYTYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYY', 2549811.98, 229483.08, 229483.08, 0.00, 0.00, 'Mobilisation Advance (90%) - Adjusted on which GST already paid :', 200036.00, 0),
(48, 'WC/26-27/014', '2026-11-12', 4, 4, 'DIRECT', NULL, 'VERBAL', 5, 'THERE IS NO ADVANCE TO BE ADJUSTEDIN THIS BILL.KKKKKKKKKKKKkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk', 'EEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEEsssssssssssssssssssssssssssssssss', 'rrrrrrrrrrrrrrrrrrrrrrrrrrrRRRRRRRRRRRRRRRRRRRRRRddddddddddddddddddddddddddDFFFFFFFFFFFFFF', 5771.00, 519.39, 519.39, 0.00, 0.00, NULL, 0.00, 6),
(49, 'WC/26-27/015', '2026-11-12', 4, 4, 'WORK ORDER', 12, NULL, 1, '', '', '', 51626.40, 4646.38, 4646.38, 0.00, 0.00, NULL, 0.00, 0),
(50, 'WC/26-27/016', '2026-11-12', 4, 4, 'WORK ORDER', 12, NULL, 1, '', '', '', 17550.40, 1579.54, 1579.54, 0.00, 0.00, NULL, 0.00, 0);

-- --------------------------------------------------------

--
-- Table structure for table `bill_entry_details`
--

CREATE TABLE `bill_entry_details` (
  `bill_entry_details_id` int(11) NOT NULL,
  `bill_entry_id` int(11) DEFAULT NULL,
  `width` varchar(20) NOT NULL DEFAULT '',
  `height` varchar(20) NOT NULL DEFAULT '',
  `description` varchar(255) DEFAULT NULL,
  `unit_rate` float DEFAULT 0,
  `quantity` float NOT NULL DEFAULT 0,
  `value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `row_type` varchar(20) NOT NULL DEFAULT 'ITEM'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_entry_details`
--

INSERT INTO `bill_entry_details` (`bill_entry_details_id`, `bill_entry_id`, `width`, `height`, `description`, `unit_rate`, `quantity`, `value`, `row_type`) VALUES
(8, 3, '1500', '1800', 'AAAAA', 120, 51, 6120.00, 'ITEM'),
(9, 3, '', '', 'testing', 0, 1, 100.00, 'ADDITIONAL_CHARGE'),
(10, 3, '', '', 'testing', 0, 1, -124.00, 'DISCOUNT'),
(44, 5, '1', '1', 'fdfsfdsffgfgfggghAQgggggggggggggggggggggggggggggggggggggggggggg', 456, 5, 2280.00, 'ITEM'),
(45, 5, '1', '1', 'fdfdsfdfdfffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff', 4567, 11, 50237.00, 'ITEM'),
(46, 5, '', '', 'uyuyuyuyuy', 0, 1, 1250.00, 'ADDITIONAL_CHARGE'),
(47, 5, '', '', 'klklkl', 0, 1, -500.00, 'DISCOUNT'),
(69, 20, '', '', 'INTERIM VALUE UPON THE DELIVERY OF OUTER-FRAMES MATERIALS', 0, 20, 75262.14, 'ITEM'),
(70, 20, '', '', 'INTERIM VALUE UPON THE DELIVERY OF SHUTTER MATERIALS', 0, 20, 125436.90, 'ITEM'),
(71, 20, '', '', 'Delivery Charges', 0, 1, 10000.00, 'ADDITIONAL_CHARGE'),
(72, 20, '', '', 'Lifting Cgarges', 0, 1, 4500.00, 'ADDITIONAL_CHARGE'),
(73, 20, '', '', 'Special Discount', 0, 1, -5000.00, 'DISCOUNT'),
(74, 29, '', '', 'INTERIM VALUE UPON THE DELIVERY OF OUTER-FRAMES MATERIALS', 0, 24, 84689.34, 'ITEM'),
(79, 36, '1', '1', '21222222222222222 dfasdfa fasfasfasdfasd dfasdfasdfasdfasdfsdfdsd', 10, 1000, 10000.00, 'ITEM'),
(80, 37, '', '', 'INTERIM VALUE UPON THE DELIVERY OF OUTER-FRAMES MATERIALS', 0, 196, 1772549.28, 'ITEM'),
(81, 37, '', '', 'INTERIM VALUE UPON THE DELIVERY OF SHUTTER MATERIALS', 0, 220, 3095397.70, 'ITEM'),
(94, 40, '', '', 'INTERM VALUE UPON THE DELIVERY OF ALUMINIUM MATERIALS', 0, 10, 5000.00, 'ITEM'),
(95, 40, '', '', 'INTERIM VALUE UPON THE INSTALLATION OF FRAMES', 0, 10, 3000.00, 'ITEM'),
(96, 40, '', '', 'INTERIM VALUE UPON THE DELIVERY OF GLASS', 0, 10, 1000.00, 'ITEM'),
(97, 40, '', '', 'INTERIM VALUE UPON THE COMPLETION OF WINDOWS', 0, 10, 1000.00, 'ITEM'),
(98, 41, '', '', 'fdasdfsasf dfasdfasdfsda', 121, 114, 13794.00, 'ITEM'),
(168, 48, '1000', '1000', 'KLKLJLK;LK;K;KK;KLKLK;LKLK;LKKLK;LKK;LKLK;LK;L', 456.98, 6, 2741.88, 'ITEM'),
(169, 48, '', '', 'FGFGFGFGGGG', 0, 1, 2280.00, 'ADDITIONAL_CHARGE'),
(170, 48, '', '', 'GFGFGFGFG', 0, 1, 750.00, 'ADDITIONAL_CHARGE'),
(171, 48, '', '', 'GFGFGF', 0, 1, -0.88, 'DISCOUNT'),
(172, 49, '', '', 'INTERM VALUE UPON THE DELIVERY OF ALUMINIUM MATERIALS', 0, 14, 51626.40, 'ITEM'),
(179, 50, '', '', 'INTERM VALUE UPON THE DELIVERY OF ALUMINIUM MATERIALS', 0, 4, 17550.40, 'ITEM'),
(188, 46, '', '', 'INTERIM VALUE UPON THE DELIVERY OF SHUTTER MATERIALS', 0, 237, 2474050.64, 'ITEM'),
(189, 46, '', '', 'INTERIM VALUE UPON THE DELIVERY OF GLASS', 0, 67, 80761.34, 'ITEM'),
(190, 46, '', '', 'Special Discount', 0, 1, -5000.00, 'DISCOUNT'),
(199, 45, '', '', 'INTERIM VALUE UPON THE DELIVERY OF OUTER-FRAMES MATERIALS', 0, 356, 2550335.13, 'ITEM'),
(200, 45, '', '', 'INTERIM VALUE UPON THE DELIVERY OF SHUTTER MATERIALS', 0, 147, 991272.24, 'ITEM'),
(201, 45, '', '', 'INTERIM VALUE UPON THE DELIVERY OF GLASS', 0, 21, 25872.98, 'ITEM'),
(202, 45, '', '', 'INTERIM VALUE UPON THE INSTALLATION OF FRAMES', 0, 106, 61100.56, 'ITEM'),
(203, 45, '', '', 'INTERIM VALUE UPON THE FIXING OF GLASS', 0, 75, 45866.92, 'ITEM'),
(204, 45, '', '', 'INTERIM VALUE UPON THE COMPLETION OF WINDOWS', 0, 65, 79190.14, 'ITEM'),
(205, 45, '', '', 'Delivery Charges', 0, 1, 10000.00, 'ADDITIONAL_CHARGE'),
(206, 45, '', '', 'Lifting Charges', 0, 1, 4500.00, 'ADDITIONAL_CHARGE');

-- --------------------------------------------------------

--
-- Table structure for table `bill_entry_direct_challan`
--

CREATE TABLE `bill_entry_direct_challan` (
  `bill_entry_direct_challan_id` int(11) NOT NULL,
  `bill_entry_id` int(11) DEFAULT NULL,
  `challan_id` int(11) DEFAULT NULL,
  `challan_no` varchar(50) DEFAULT NULL,
  `challan_date` date DEFAULT NULL,
  `challan_sets` float NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_entry_direct_challan`
--

INSERT INTO `bill_entry_direct_challan` (`bill_entry_direct_challan_id`, `bill_entry_id`, `challan_id`, `challan_no`, `challan_date`, `challan_sets`) VALUES
(1, 5, 41, 'WC/26-27/030', '2026-11-04', 5),
(2, 5, 42, 'WC/26-27/031', '2026-11-04', 12),
(3, 41, 19, 'WC/26-27/014', '2026-10-24', 3),
(4, 41, 17, 'WC/26-27/013', '2026-10-23', 5),
(5, 41, 8, 'WC/26-27/006', '2026-09-17', 4),
(14, 48, 56, 'WC/26-27/039', '2026-11-11', 6);

-- --------------------------------------------------------

--
-- Table structure for table `bill_footer_master`
--

CREATE TABLE `bill_footer_master` (
  `bill_footer_id` int(11) NOT NULL,
  `line_no` varchar(2) DEFAULT NULL,
  `bill_footer_content` varchar(255) DEFAULT NULL,
  `position` enum('header','footer') DEFAULT 'header'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_footer_master`
--

INSERT INTO `bill_footer_master` (`bill_footer_id`, `line_no`, `bill_footer_content`, `position`) VALUES
(1, '1', 'DESCRIPTION OF GOODS & SERVICES', 'header'),
(2, '2', NULL, 'header'),
(3, '3', 'HSN CODE : 995478 ( For Works Contract )', 'header'),
(4, '1', 'Interest @ 18% P.A. will be charged if payment is not made on presentation of the bill.', 'footer'),
(5, '2', 'All Disputes subject to Kolkata Jurisdiction.', 'footer'),
(6, '3', 'Total Rupees', 'footer'),
(7, '4', 'Challan No.', 'footer'),
(8, '5', 'Our PAN : AADCS7369C', 'footer'),
(9, '6', 'Our GSTN : 19AADCS7369C1Z4', 'footer');

-- --------------------------------------------------------

--
-- Table structure for table `bill_header_master`
--

CREATE TABLE `bill_header_master` (
  `bill_header_id` int(11) NOT NULL,
  `bill_header` varchar(255) DEFAULT NULL,
  `description` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_header_master`
--

INSERT INTO `bill_header_master` (`bill_header_id`, `bill_header`, `description`, `created_at`, `updated_at`) VALUES
(1, 'WORK DESCRIPTION (SILENT FOR GLASS)', 'High-durability double-layer tempered glass ideal for large residential windows with UV protection.', '2025-06-19 11:54:25', '2025-07-23 15:38:58'),
(2, 'REPAIRS', 'A strong aluminum shutter designed for easy manual operation and long-lasting use in all climates.', '2025-06-19 11:54:25', '2025-07-23 15:38:09'),
(3, 'GLASS SUPPLY ONLY', 'This window frame kit includes insulated polyvinyl sections that help maintain room temperature efficiently.', '2025-06-19 11:54:25', '2025-07-23 15:37:55'),
(4, 'GLASS CANOPY', 'Phasellus vitae finibus quam. Aliquam viverra lacus at odio hendrerit luctus.', '2025-06-19 11:54:25', '2025-07-23 15:37:32'),
(5, '100% COMPLETE - WITHOUT GLASS', 'Interdum et malesuada fames ac ante ipsum primis in faucibus.', '2025-06-19 11:54:25', '2025-07-23 15:36:38'),
(6, '100% COMPLETE - FIXING OF GLASS ONLY', 'Fusce iaculis, justo feugiat pellentesque pulvinar, lacus ligula ullamcorper urna, vel sagittis dui nunc eget urna. Phasellus vitae finibus quam. Aliquam viverra lacus at odio hendrerit luctus. ', '2025-06-19 11:54:25', '2025-07-23 15:35:58'),
(7, '100% COMPLETE - WITH GLASS', 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed varius pulvinar urna, quis mattis ante pellentesque ac. Sed bibendum consequat lobortis. Sed ut odio mi.', '2025-06-19 11:54:25', '2025-07-23 15:35:38'),
(8, '100% COMPLETE - LABOUR WORK WITH SUPPLY', 'Sed ut odio mi. Fusce iaculis, justo feugiat pellentesque pulvinar, lacus ligula ullamcorper urna, vel sagittis dui nunc eget urna.', '2025-06-19 11:54:25', '2025-07-23 15:36:11');

-- --------------------------------------------------------

--
-- Table structure for table `bill_header_tax_master`
--

CREATE TABLE `bill_header_tax_master` (
  `bill_header_tax_id` int(11) NOT NULL,
  `tax_head` varchar(100) DEFAULT NULL,
  `cgst` int(11) DEFAULT NULL,
  `cgst_desc` varchar(50) DEFAULT NULL,
  `sgst` int(11) DEFAULT NULL,
  `sgst_desc` varchar(50) DEFAULT NULL,
  `igst` int(11) DEFAULT NULL,
  `igst_desc` varchar(50) DEFAULT NULL,
  `utgst` int(11) DEFAULT NULL,
  `utgst_desc` varchar(50) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_header_tax_master`
--

INSERT INTO `bill_header_tax_master` (`bill_header_tax_id`, `tax_head`, `cgst`, `cgst_desc`, `sgst`, `sgst_desc`, `igst`, `igst_desc`, `utgst`, `utgst_desc`, `is_active`) VALUES
(1, 'F.Y.   2017-18', 9, 'CGST @ 9%', 9, 'SGST @ 9%', 18, 'IGST @ 18%', 0, '', 1);

-- --------------------------------------------------------

--
-- Table structure for table `bill_payment_details`
--

CREATE TABLE `bill_payment_details` (
  `payment_detail_id` int(11) NOT NULL,
  `bill_entry_id` int(11) NOT NULL,
  `work_order_id` int(11) NOT NULL,
  `basic_advance_adjusted` decimal(12,2) NOT NULL DEFAULT 0.00,
  `gst_on_advance_adjusted` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_advance_adjusted` decimal(12,2) NOT NULL DEFAULT 0.00,
  `itds_2_percent` decimal(12,2) NOT NULL DEFAULT 0.00,
  `retention_5_percent` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_deductions` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_received` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_due` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bill_summary`
--

CREATE TABLE `bill_summary` (
  `bill_summary_id` int(11) NOT NULL,
  `bill_entry_id` int(11) NOT NULL,
  `billing_terms_id` int(11) NOT NULL,
  `narration` varchar(255) DEFAULT NULL,
  `wo_value_percentage` decimal(6,2) NOT NULL DEFAULT 0.00,
  `total_ordered` decimal(12,3) NOT NULL DEFAULT 0.000,
  `total_previous` decimal(12,3) NOT NULL DEFAULT 0.000,
  `total_this_bill` decimal(12,3) NOT NULL DEFAULT 0.000,
  `total_amount_all` decimal(14,2) NOT NULL DEFAULT 0.00,
  `bill_for_percentage_value` decimal(14,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_summary`
--

INSERT INTO `bill_summary` (`bill_summary_id`, `bill_entry_id`, `billing_terms_id`, `narration`, `wo_value_percentage`, `total_ordered`, `total_previous`, `total_this_bill`, `total_amount_all`, `bill_for_percentage_value`) VALUES
(15, 20, 2, '', 30.00, 100.000, 0.000, 20.000, 250873.80, 75262.14),
(16, 20, 3, '', 50.00, 100.000, 20.000, 20.000, 250873.80, 125436.90),
(17, 29, 2, '', 30.00, 108.000, 40.000, 24.000, 282297.80, 84689.34),
(22, 37, 2, '', 30.00, 418.000, 64.000, 196.000, 5908497.60, 1772549.28),
(23, 37, 3, '', 50.00, 418.000, 64.000, 220.000, 6190795.40, 3095397.70),
(24, 40, 1, '', 50.00, 10.000, 0.000, 10.000, 10000.00, 5000.00),
(25, 40, 4, '', 30.00, 10.000, 0.000, 10.000, 10000.00, 3000.00),
(26, 40, 5, '', 10.00, 10.000, 0.000, 10.000, 10000.00, 1000.00),
(27, 40, 7, '', 10.00, 10.000, 0.000, 10.000, 10000.00, 1000.00),
(29, 45, 2, '', 30.00, 418.000, 0.000, 356.000, 8501117.10, 2550335.13),
(30, 45, 3, '', 40.00, 418.000, 0.000, 147.000, 2478180.60, 991272.24),
(31, 45, 5, '', 10.00, 108.000, 0.000, 21.000, 258729.80, 25872.98),
(32, 45, 4, '', 5.00, 158.000, 0.000, 106.000, 1222011.20, 61100.56),
(33, 45, 6, '', 5.00, 108.000, 0.000, 75.000, 917338.30, 45866.92),
(34, 45, 7, '', 10.00, 108.000, 0.000, 65.000, 791901.40, 79190.14),
(35, 46, 3, '', 40.00, 418.000, 770.000, 237.000, 6185126.60, 2474050.64),
(36, 46, 5, '', 10.00, 108.000, 388.000, 67.000, 807613.40, 80761.34),
(37, 49, 1, '', 70.00, 20.000, 0.000, 14.000, 73752.00, 51626.40),
(38, 50, 1, '', 70.00, 20.000, 14.000, 4.000, 25072.00, 17550.40);

-- --------------------------------------------------------

--
-- Table structure for table `bill_summary_challan`
--

CREATE TABLE `bill_summary_challan` (
  `bill_summary_challan_id` int(11) NOT NULL,
  `bill_summary_id` int(11) NOT NULL,
  `challan_id` int(11) NOT NULL,
  `challan_no` varchar(50) NOT NULL,
  `challan_date` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_summary_challan`
--

INSERT INTO `bill_summary_challan` (`bill_summary_challan_id`, `bill_summary_id`, `challan_id`, `challan_no`, `challan_date`) VALUES
(22, 15, 36, 'WC/26-27/027', '2026-11-04'),
(23, 16, 36, 'WC/26-27/027', '2026-11-04'),
(24, 17, 33, 'WC/26-27/025', '2026-11-04'),
(29, 22, 32, 'WC/26-27/024', '2026-11-04'),
(30, 23, 34, 'WC/26-27/026', '2026-11-04'),
(31, 24, 44, 'WC/26-27/032', '2026-11-07'),
(32, 25, 46, 'SW/26-27/009', '2026-11-07'),
(33, 26, 45, 'WC/26-27/033', '2026-11-07'),
(34, 27, 47, 'SW/26-27/010', '2026-11-07'),
(36, 29, 50, 'WC/26-27/036', '2026-11-13'),
(37, 29, 48, 'WC/26-27/034', '2026-11-11'),
(38, 30, 50, 'WC/26-27/036', '2026-11-13'),
(39, 31, 52, 'WC/26-27/038', '2026-11-15'),
(40, 32, 53, 'SW/26-27/011', '2026-11-15'),
(41, 33, 54, 'SW/26-27/012', '2026-11-16'),
(42, 34, 55, 'SW/26-27/013', '2026-11-17'),
(43, 35, 49, 'WC/26-27/035', '2026-11-12'),
(44, 36, 51, 'WC/26-27/037', '2026-11-14'),
(45, 37, 59, 'WC/26-27/040', '2026-11-11'),
(46, 38, 60, 'WC/26-27/041', '2026-11-12');

-- --------------------------------------------------------

--
-- Table structure for table `bill_summary_details`
--

CREATE TABLE `bill_summary_details` (
  `bill_summary_details_id` int(11) NOT NULL,
  `bill_summary_id` int(11) NOT NULL,
  `work_order_detail_id` int(11) NOT NULL,
  `window_no` varchar(20) DEFAULT NULL,
  `width` decimal(10,2) NOT NULL DEFAULT 0.00,
  `height` decimal(10,2) NOT NULL DEFAULT 0.00,
  `location` varchar(100) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `order_qty` decimal(12,3) NOT NULL DEFAULT 0.000,
  `previous_qty` decimal(12,3) NOT NULL DEFAULT 0.000,
  `this_bill_qty` decimal(12,3) NOT NULL DEFAULT 0.000,
  `rate` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(14,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_summary_details`
--

INSERT INTO `bill_summary_details` (`bill_summary_details_id`, `bill_summary_id`, `work_order_detail_id`, `window_no`, `width`, `height`, `location`, `description`, `order_qty`, `previous_qty`, `this_bill_qty`, `rate`, `total_amount`) VALUES
(77, 15, 44, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 0.000, 20.000, 12543.69, 250873.80),
(78, 16, 44, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 20.000, 20.000, 12543.69, 250873.80),
(79, 17, 44, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 40.000, 20.000, 12543.69, 250873.80),
(80, 17, 48, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOW', 8.000, 0.000, 4.000, 7856.00, 31424.00),
(93, 22, 44, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 60.000, 40.000, 12543.69, 501747.60),
(94, 22, 45, 'W2', 2100.00, 4526.00, 'BEDROOM', 'CASEMENT WINDOW', 50.000, 0.000, 25.000, 8569.00, 214225.00),
(95, 22, 46, 'FRAME-1', 15000.00, 8956.00, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 6.000, 0.000, 4.000, 1000005.00, 4000020.00),
(96, 22, 47, 'FRAME-21', 8698.00, 14000.00, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 4.000, 0.000, 3.000, 45987.00, 137961.00),
(97, 22, 48, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOW', 8.000, 4.000, 4.000, 7856.00, 31424.00),
(98, 22, 49, 'W3', 600.00, 1050.00, 'TOILETS', 'ADJUSTABLE LOUVRES WITH EXHAUST FAN OPN.', 250.000, 0.000, 120.000, 8526.00, 1023120.00),
(99, 23, 44, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 60.000, 60.000, 12543.69, 752621.40),
(100, 23, 45, 'W2', 2100.00, 4526.00, 'BEDROOM', 'CASEMENT WINDOW', 50.000, 0.000, 25.000, 8569.00, 214225.00),
(101, 23, 46, 'FRAME-1', 15000.00, 8956.00, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 6.000, 0.000, 4.000, 1000005.00, 4000020.00),
(102, 23, 47, 'FRAME-21', 8698.00, 14000.00, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 4.000, 0.000, 3.000, 45987.00, 137961.00),
(103, 23, 48, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOW', 8.000, 4.000, 8.000, 7856.00, 62848.00),
(104, 23, 49, 'W3', 600.00, 1050.00, 'TOILETS', 'ADJUSTABLE LOUVRES WITH EXHAUST FAN OPN.', 250.000, 0.000, 120.000, 8526.00, 1023120.00),
(105, 24, 53, 't1', 1000.00, 2000.00, 'asdfasf', 'dfafas dfdasfasf dfsafsfs', 10.000, 0.000, 10.000, 1000.00, 10000.00),
(106, 25, 53, 't1', 1000.00, 2000.00, 'asdfasf', 'dfafas dfdasfasf dfsafsfs', 10.000, 0.000, 10.000, 1000.00, 10000.00),
(107, 26, 53, 't1', 1000.00, 2000.00, 'asdfasf', 'dfafas dfdasfasf dfsafsfs', 10.000, 0.000, 10.000, 1000.00, 10000.00),
(108, 27, 53, 't1', 1000.00, 2000.00, 'asdfasf', 'dfafas dfdasfasf dfsafsfs', 10.000, 0.000, 10.000, 1000.00, 10000.00),
(175, 29, 54, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 0.000, 90.000, 12543.69, 1128932.10),
(176, 29, 55, 'W2', 2100.00, 4526.00, 'BEDROOM', 'CASEMENT WINDOW', 50.000, 0.000, 40.000, 8569.00, 342760.00),
(177, 29, 56, 'FRAME-1', 15000.00, 8956.00, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 6.000, 0.000, 5.000, 1000005.00, 5000025.00),
(178, 29, 57, 'FRAME-21', 8698.00, 14000.00, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 4.000, 0.000, 4.000, 45987.00, 183948.00),
(179, 29, 58, 'W3', 600.00, 1050.00, 'TOILETS', 'ADJUSTABLE LOUVRES WITH EXHAUST FAN OPENING', 250.000, 0.000, 210.000, 8526.00, 1790460.00),
(180, 29, 59, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOWS', 8.000, 0.000, 7.000, 7856.00, 54992.00),
(181, 30, 54, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 0.000, 40.000, 12543.69, 501747.60),
(182, 30, 55, 'W2', 2100.00, 4526.00, 'BEDROOM', 'CASEMENT WINDOW', 50.000, 0.000, 10.000, 8569.00, 85690.00),
(183, 30, 56, 'FRAME-1', 15000.00, 8956.00, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 6.000, 0.000, 1.000, 1000005.00, 1000005.00),
(184, 30, 57, 'FRAME-21', 8698.00, 14000.00, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 4.000, 0.000, 2.000, 45987.00, 91974.00),
(185, 30, 58, 'W3', 600.00, 1050.00, 'TOILETS', 'ADJUSTABLE LOUVRES WITH EXHAUST FAN OPENING', 250.000, 0.000, 90.000, 8526.00, 767340.00),
(186, 30, 59, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOWS', 8.000, 0.000, 4.000, 7856.00, 31424.00),
(187, 31, 54, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 0.000, 20.000, 12543.69, 250873.80),
(188, 31, 59, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOWS', 8.000, 0.000, 1.000, 7856.00, 7856.00),
(189, 32, 54, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 0.000, 80.000, 12543.69, 1003495.20),
(190, 32, 55, 'W2', 2100.00, 4526.00, 'BEDROOM', 'CASEMENT WINDOW', 50.000, 0.000, 20.000, 8569.00, 171380.00),
(191, 32, 59, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOWS', 8.000, 0.000, 6.000, 7856.00, 47136.00),
(192, 33, 54, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 0.000, 70.000, 12543.69, 878058.30),
(193, 33, 59, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOWS', 8.000, 0.000, 5.000, 7856.00, 39280.00),
(194, 34, 54, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 0.000, 60.000, 12543.69, 752621.40),
(195, 34, 59, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOWS', 8.000, 0.000, 5.000, 7856.00, 39280.00),
(196, 35, 54, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 360.000, 40.000, 12543.69, 501747.60),
(197, 35, 55, 'W2', 2100.00, 4526.00, 'BEDROOM', 'CASEMENT WINDOW', 50.000, 70.000, 40.000, 8569.00, 342760.00),
(198, 35, 56, 'FRAME-1', 15000.00, 8956.00, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 6.000, 6.000, 4.000, 1000005.00, 4000020.00),
(199, 35, 57, 'FRAME-21', 8698.00, 14000.00, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 4.000, 6.000, 1.000, 45987.00, 45987.00),
(200, 35, 58, 'W3', 600.00, 1050.00, 'TOILETS', 'ADJUSTABLE LOUVRES WITH EXHAUST FAN OPENING', 250.000, 300.000, 150.000, 8526.00, 1278900.00),
(201, 35, 59, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOWS', 8.000, 28.000, 2.000, 7856.00, 15712.00),
(202, 36, 54, 'W1', 1500.00, 1250.00, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', 100.000, 360.000, 60.000, 12543.69, 752621.40),
(203, 36, 59, 'W4', 1200.00, 1250.00, 'LOBBY', 'FIXED WINDOWS', 8.000, 28.000, 7.000, 7856.00, 54992.00),
(204, 37, 65, 'F2', 2400.00, 2400.00, 'BALCONY', '3 TRACKS & 3 SHUTTERS SLIDING DOOR', 20.000, 0.000, 14.000, 5268.00, 73752.00),
(207, 38, 66, 'F2', 2400.00, 2400.00, 'BALCONY', '3 TRACKS & 3 SHUTTERS SLIDING DOOR', 20.000, 14.000, 4.000, 6268.00, 25072.00);

-- --------------------------------------------------------

--
-- Table structure for table `bill_summary_detail_challan`
--

CREATE TABLE `bill_summary_detail_challan` (
  `bill_summary_details_id` int(11) NOT NULL,
  `challan_id` int(11) NOT NULL,
  `qty` decimal(12,3) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bill_summary_detail_challan`
--

INSERT INTO `bill_summary_detail_challan` (`bill_summary_details_id`, `challan_id`, `qty`) VALUES
(77, 36, 20.000),
(78, 36, 20.000),
(79, 33, 20.000),
(80, 33, 4.000),
(93, 32, 40.000),
(94, 32, 25.000),
(95, 32, 4.000),
(96, 32, 3.000),
(97, 32, 4.000),
(98, 32, 120.000),
(99, 34, 60.000),
(100, 34, 25.000),
(101, 34, 4.000),
(102, 34, 3.000),
(103, 34, 8.000),
(104, 34, 120.000),
(105, 44, 10.000),
(106, 46, 10.000),
(107, 45, 10.000),
(108, 47, 10.000),
(175, 48, 50.000),
(175, 50, 40.000),
(176, 48, 30.000),
(176, 50, 10.000),
(177, 48, 4.000),
(177, 50, 1.000),
(178, 48, 2.000),
(178, 50, 2.000),
(179, 48, 120.000),
(179, 50, 90.000),
(180, 48, 3.000),
(180, 50, 4.000),
(181, 50, 40.000),
(182, 50, 10.000),
(183, 50, 1.000),
(184, 50, 2.000),
(185, 50, 90.000),
(186, 50, 4.000),
(187, 52, 20.000),
(188, 52, 1.000),
(189, 53, 80.000),
(190, 53, 20.000),
(191, 53, 6.000),
(192, 54, 70.000),
(193, 54, 5.000),
(194, 55, 60.000),
(195, 55, 5.000),
(196, 49, 40.000),
(197, 49, 40.000),
(198, 49, 4.000),
(199, 49, 1.000),
(200, 49, 150.000),
(201, 49, 2.000),
(202, 51, 60.000),
(203, 51, 7.000),
(204, 59, 14.000),
(207, 60, 4.000);

-- --------------------------------------------------------

--
-- Table structure for table `challans`
--

CREATE TABLE `challans` (
  `challan_id` int(11) NOT NULL,
  `challan_no` varchar(100) DEFAULT NULL,
  `challan_date` date DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `site_id` int(11) DEFAULT NULL,
  `work_order_id` int(11) DEFAULT NULL,
  `manual_wo_reference` varchar(100) DEFAULT NULL,
  `manual_wo_date` date DEFAULT NULL,
  `challan_for_id` int(11) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `total_this_challan` float DEFAULT 0,
  `grand_total_area_sqft` float NOT NULL DEFAULT 0,
  `total_frame` float NOT NULL DEFAULT 0,
  `total_shutter` float NOT NULL DEFAULT 0,
  `grand_total_frame_shutter` float NOT NULL DEFAULT 0,
  `grand_total_frame_shutter_qty` float NOT NULL DEFAULT 0,
  `grand_total_glass_qty` float NOT NULL DEFAULT 0,
  `eway_bill_value` float DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `challans`
--

INSERT INTO `challans` (`challan_id`, `challan_no`, `challan_date`, `client_id`, `site_id`, `work_order_id`, `manual_wo_reference`, `manual_wo_date`, `challan_for_id`, `vehicle_id`, `total_this_challan`, `grand_total_area_sqft`, `total_frame`, `total_shutter`, `grand_total_frame_shutter`, `grand_total_frame_shutter_qty`, `grand_total_glass_qty`, `eway_bill_value`, `created_at`, `updated_at`) VALUES
(1, 'WC/26-27/001', '2026-09-17', 1, 1, 2, NULL, NULL, 1, 1, 9, 2615.63, 21.285, 0, 0, 21.285, 0, 28517.4, '2026-09-17 10:06:48', '2026-09-17 10:08:36'),
(2, 'WC/26-27/002', '2026-09-17', 1, 1, 2, NULL, NULL, 2, 1, 14, 2760.94, 0, 22.246, 0, 22.246, 0, 59147.2, '2026-09-17 10:15:22', '2026-09-17 10:15:22'),
(3, 'WC/26-27/003', '2026-09-17', 1, 1, 2, NULL, NULL, 4, 1, 5, 145.313, 0, 0, 0, 0, 0, 5281, '2026-09-17 10:16:36', '2026-09-17 10:16:36'),
(4, 'WC/26-27/004', '2026-09-17', 1, 1, 2, NULL, NULL, 6, 1, 5, 145.313, 0, 0, 0, 0, 50, 5281, '2026-09-17 10:18:57', '2026-09-17 10:18:57'),
(5, 'SW/26-27/001', '2026-09-17', 1, 1, 2, NULL, NULL, 31, NULL, 9, 0, 0, 0, 0, 0, 0, NULL, '2026-09-17 10:22:42', '2026-09-17 10:22:42'),
(6, 'SW/26-27/002', '2026-09-17', 1, 1, 2, NULL, NULL, 33, NULL, 4, 0, 0, 0, 0, 0, 0, NULL, '2026-09-17 10:29:55', '2026-09-17 10:29:55'),
(7, 'WC/26-27/005', '2026-09-17', 1, 1, 3, NULL, NULL, 3, 1, 9, 2615.63, 21.285, 14.301, 35.586, 35.586, 0, 66540.6, '2026-09-17 10:33:41', '2026-09-25 18:23:09'),
(8, 'WC/26-27/006', '2026-09-17', 1, 1, NULL, NULL, NULL, 19, NULL, 4, 0, 0, 0, 0, 0, 0, NULL, '2026-09-17 10:47:27', '2026-09-17 10:47:27'),
(9, 'SCP/G/26-27/001', '2026-09-17', 1, 1, 1, 'fadfa', '2026-09-21', 26, 1, 2, 0, 0, 0, 0, 0, 0, NULL, '2026-09-17 10:51:20', '2026-09-21 11:16:58'),
(10, 'WC/26-27/007', '2026-09-18', 1, 1, 2, NULL, NULL, 3, 1, 1, 290.625, 2.365, 1.589, 3.954, 3.954, 0, 7393.4, '2026-09-18 13:12:49', '2026-09-18 13:12:49'),
(11, 'WC/26-27/008', '2026-10-23', 1, 1, 4, NULL, NULL, 1, 1, 17, 474.15, 201.405, 0, 0, 201.405, 0, 74317, '2026-10-23 18:28:05', '2026-10-23 18:28:05'),
(12, 'WC/26-27/009', '2026-10-23', 1, 1, 4, NULL, NULL, 2, 2, 8, 369.525, 0, 280.4, 0, 280.4, 0, 69609.8, '2026-10-23 19:04:59', '2026-10-23 19:04:59'),
(13, 'WC/26-27/010', '2026-10-23', 1, 1, 4, NULL, NULL, 3, 1, 16, 467.369, 196.04, 315.56, 511.6, 511.6, 0, 169906, '2026-10-23 19:18:30', '2026-10-23 19:18:30'),
(14, 'WC/26-27/011', '2026-10-23', 1, 1, 4, NULL, NULL, 4, 1, 27, 1504.58, 0, 0, 0, 0, 0, 31379.6, '2026-10-23 19:22:12', '2026-10-23 19:22:12'),
(15, 'WC/26-27/012', '2026-10-23', 1, 1, 4, NULL, NULL, 6, 1, 11, 567.149, 0, 0, 0, 0, 74, 18177.3, '2026-10-23 19:28:54', '2026-10-23 19:28:54'),
(16, 'SW/26-27/003', '2026-10-23', 1, 1, 4, NULL, NULL, 31, NULL, 33, 0, 0, 0, 0, 0, 0, NULL, '2026-10-23 20:09:09', '2026-10-26 10:42:56'),
(17, 'WC/26-27/013', '2026-10-23', 1, 1, NULL, NULL, NULL, 20, NULL, 5, 0, 0, 0, 0, 0, 0, NULL, '2026-10-23 20:22:46', '2026-10-26 10:36:38'),
(18, 'SCP/G/26-27/002', '2026-10-23', 1, 1, NULL, 'VERBAL', NULL, 26, NULL, 345.89, 0, 0, 0, 0, 0, 0, NULL, '2026-10-23 20:27:45', '2026-10-23 20:28:43'),
(19, 'WC/26-27/014', '2026-10-24', 1, 1, NULL, NULL, NULL, 19, NULL, 3, 0, 0, 0, 0, 0, 0, NULL, '2026-10-24 08:59:26', '2026-10-24 09:02:15'),
(20, 'SCP/G/26-27/003', '2026-10-24', 1, 1, NULL, 'VERBAL', NULL, 26, NULL, 325.69, 0, 0, 0, 0, 0, 0, NULL, '2026-10-24 09:03:56', '2026-10-24 09:03:56'),
(21, 'WC/26-27/015', '2026-10-27', 2, 2, 6, NULL, NULL, 1, 1, 128, 3114.29, 761.24, 0, 0, 1433.57, 0, 448769, '2026-10-27 16:25:01', '2026-10-27 16:25:34'),
(22, 'WC/26-27/016', '2026-10-27', 2, 2, 6, NULL, NULL, 2, 2, 122, 2959.61, 0, 0, 0, 2124.68, 0, 597605, '2026-10-27 17:27:58', '2026-10-27 17:27:58'),
(23, 'WC/26-27/017', '2026-10-27', 2, 2, 6, NULL, NULL, 3, 1, 156, 3145.64, 0, 0, 0, 2382.57, 0, 1023740, '2026-10-27 17:35:15', '2026-10-27 17:35:15'),
(24, 'WC/26-27/018', '2026-10-27', 2, 2, 6, NULL, NULL, 4, 2, 351, 16231.2, 0, 0, 0, 0, 0, 296333, '2026-10-27 17:44:38', '2026-10-27 17:44:58'),
(25, 'WC/26-27/019', '2026-10-27', 2, 2, 6, NULL, NULL, 6, 2, 15, 1752.04, 0, 0, 0, 0, 97, 30205.8, '2026-10-27 17:47:30', '2026-10-27 17:47:30'),
(26, 'SW/26-27/004', '2026-10-27', 2, 2, 6, NULL, NULL, 31, NULL, 163, 0, 0, 0, 0, 0, 0, NULL, '2026-10-27 17:49:57', '2026-10-27 17:49:57'),
(27, 'SW/26-27/005', '2026-10-27', 2, 2, 6, NULL, NULL, 33, NULL, 162, 0, 0, 0, 0, 0, 0, NULL, '2026-10-27 17:59:55', '2026-10-27 17:59:55'),
(28, 'SW/26-27/006', '2026-10-27', 2, 2, 6, NULL, NULL, 31, NULL, 65, 0, 0, 0, 0, 0, 0, NULL, '2026-10-27 18:25:53', '2026-10-27 18:25:53'),
(29, 'WC/26-27/020', '2026-10-27', 2, 2, NULL, NULL, NULL, 17, NULL, 3, 0, 0, 0, 0, 0, 0, NULL, '2026-10-27 18:30:28', '2026-10-27 18:31:01'),
(30, 'SCP/G/26-27/004', '2026-10-27', 2, 2, NULL, 'VERBAL BY NARAYAN', NULL, 26, 1, 524.65, 0, 0, 0, 0, 0, 0, NULL, '2026-10-27 18:32:47', '2026-10-27 18:33:37'),
(31, 'WC/26-27/023', '2026-10-28', 2, 2, 6, NULL, NULL, 3, 1, 40, 9041.68, 0, 0, 5, 200, 0, 28688.8, '2026-10-27 18:46:03', '2026-10-27 18:47:34'),
(32, 'WC/26-27/024', '2026-11-04', 3, 3, 8, NULL, NULL, 1, 2, 196, 13959.6, 1387.97, 0, 0, 5901.72, 0, 1772550, '2026-11-04 15:02:16', '2026-11-04 15:11:20'),
(33, 'WC/26-27/025', '2026-11-04', 3, 3, 8, NULL, NULL, 1, 1, 24, 468.229, 0, 0, 0, 135.544, 0, 84689.3, '2026-11-04 15:43:30', '2026-11-04 15:43:30'),
(34, 'WC/26-27/026', '2026-11-04', 3, 3, 8, NULL, NULL, 2, 1, 220, 14427.8, 0, 0, 0, 7849.01, 0, 3095400, '2026-11-04 15:46:37', '2026-11-04 15:46:37'),
(36, 'WC/26-27/027', '2026-11-04', 3, 3, 8, NULL, NULL, 3, 2, 20, 403.646, 0, 0, 0, 217.82, 0, 200699, '2026-11-04 16:07:23', '2026-11-04 16:07:23'),
(37, 'WC/26-27/028', '2026-11-04', 3, 3, 8, NULL, NULL, 4, 1, 84, 1679.17, 0, 0, 0, 0, 0, 103492, '2026-11-04 16:14:36', '2026-11-04 16:14:36'),
(38, 'WC/26-27/029', '2026-11-04', 3, 3, 8, NULL, NULL, 4, 2, 7, 133.204, 0, 0, 0, 0, 0, 7843.05, '2026-11-04 16:15:55', '2026-11-04 16:15:55'),
(39, 'SW/26-27/007', '2026-11-04', 3, 3, 8, NULL, NULL, 31, NULL, 170, 0, 0, 0, 0, 0, 0, NULL, '2026-11-04 16:20:48', '2026-11-04 16:20:48'),
(40, 'SW/26-27/008', '2026-11-04', 3, 3, 8, NULL, NULL, 33, NULL, 70, 0, 0, 0, 0, 0, 0, NULL, '2026-11-04 16:24:41', '2026-11-04 16:24:41'),
(41, 'WC/26-27/030', '2026-11-04', 3, 3, NULL, NULL, NULL, 12, 2, 5, 0, 0, 0, 0, 0, 0, NULL, '2026-11-04 17:57:19', '2026-11-04 17:58:18'),
(42, 'WC/26-27/031', '2026-11-04', 3, 3, 8, NULL, NULL, 17, NULL, 12, 0, 0, 0, 0, 0, 0, NULL, '2026-11-04 18:00:32', '2026-11-04 18:00:32'),
(43, 'SCP/G/26-27/005', '2026-11-04', 3, 3, NULL, 'VERBAL BY NARAYAN', '2026-11-02', 26, 2, 2563.63, 0, 0, 0, 0, 0, 0, NULL, '2026-11-04 18:02:29', '2026-11-04 18:02:29'),
(44, 'WC/26-27/032', '2026-11-07', 1, 1, 9, NULL, NULL, 3, 1, 10, 215.278, 0, 0, 0, 220, 0, 5000, '2026-11-07 11:26:19', '2026-11-07 11:26:19'),
(45, 'WC/26-27/033', '2026-11-07', 1, 1, 9, NULL, NULL, 6, 1, 10, 215.278, 0, 0, 0, 0, 120, 1000, '2026-11-07 11:26:47', '2026-11-07 11:26:47'),
(46, 'SW/26-27/009', '2026-11-07', 1, 1, 9, NULL, NULL, 31, NULL, 10, 0, 0, 0, 0, 0, 0, NULL, '2026-11-07 11:27:17', '2026-11-07 11:27:17'),
(47, 'SW/26-27/010', '2026-11-07', 1, 1, 9, NULL, NULL, 33, NULL, 10, 0, 0, 0, 0, 0, 0, NULL, '2026-11-07 11:27:43', '2026-11-07 11:27:43'),
(48, 'WC/26-27/034', '2026-11-11', 4, 4, 10, NULL, NULL, 1, 1, 209, 13346.1, 0, 0, 0, 5423.63, 0, 1806880, '2026-11-11 17:35:06', '2026-11-11 17:35:06'),
(49, 'WC/26-27/035', '2026-11-12', 4, 4, 10, NULL, NULL, 2, 2, 237, 13043.9, 0, 1907.49, 0, 6054.06, 0, 2474050, '2026-11-11 17:56:14', '2026-11-11 17:57:55'),
(50, 'WC/26-27/036', '2026-11-13', 4, 4, 10, NULL, NULL, 3, 2, 147, 6572.76, 0, 0, 0, 6461.88, 0, 1734730, '2026-11-11 18:13:33', '2026-11-11 18:13:33'),
(51, 'WC/26-27/037', '2026-11-14', 4, 4, 10, NULL, NULL, 4, 2, 67, 1323.96, 0, 0, 0, 0, 0, 80761.3, '2026-11-11 18:21:56', '2026-11-11 18:21:56'),
(52, 'WC/26-27/038', '2026-11-15', 4, 4, 10, NULL, NULL, 6, 2, 21, 419.792, 0, 0, 0, 0, 247, 25873, '2026-11-11 18:27:04', '2026-11-11 18:27:04'),
(53, 'SW/26-27/011', '2026-11-15', 4, 4, 10, NULL, NULL, 31, NULL, 106, 0, 0, 0, 0, 0, 0, NULL, '2026-11-11 18:31:04', '2026-11-11 18:31:04'),
(54, 'SW/26-27/012', '2026-11-16', 4, 4, 10, NULL, NULL, 32, NULL, 75, 0, 0, 0, 0, 0, 0, NULL, '2026-11-11 18:33:57', '2026-11-11 18:33:57'),
(55, 'SW/26-27/013', '2026-11-17', 4, 4, 10, NULL, NULL, 33, NULL, 65, 0, 0, 0, 0, 0, 0, NULL, '2026-11-11 18:36:41', '2026-11-11 18:36:41'),
(56, 'WC/26-27/039', '2026-11-11', 4, 4, NULL, NULL, NULL, 17, NULL, 6, 0, 0, 0, 0, 0, 0, NULL, '2026-11-11 18:47:49', '2026-11-11 18:48:24'),
(57, 'SCP/G/26-27/006', '2026-11-16', 4, 4, NULL, 'VERBAL BY NARAYAN', '2026-11-10', 26, 2, 456.95, 0, 0, 0, 0, 0, 0, NULL, '2026-11-11 18:49:39', '2026-11-11 18:50:09'),
(59, 'WC/26-27/040', '2026-11-11', 4, 4, 12, NULL, NULL, 3, 1, 14, 868.001, 0, 0, 0, 639.66, 0, 51626.4, '2026-11-11 22:19:11', '2026-11-11 22:19:11'),
(60, 'WC/26-27/041', '2026-11-12', 4, 4, 12, NULL, NULL, 3, 2, 4, 248, 0, 0, 0, 182.76, 0, 17550.4, '2026-11-11 22:31:41', '2026-11-11 22:31:41'),
(61, 'WC/26-27/042', '2026-11-12', 4, 4, 12, NULL, NULL, 3, 2, 1, 62, 0, 0, 0, 45.69, 0, 4387.6, '2026-11-11 22:36:22', '2026-11-11 22:36:22'),
(62, 'SCP/G/26-27/007', '2026-11-17', 1, 1, NULL, NULL, NULL, 26, 1, 11, 0, 0, 0, 0, 0, 0, NULL, '2026-11-17 16:14:30', '2026-11-17 16:14:30'),
(63, 'WC/26-27/043', '2026-12-03', 5, 5, 13, NULL, NULL, 1, 1, 209, 13346.1, 1390.3, 0, 0, 5702.87, 0, 1204590, '2026-12-06 11:06:37', '2026-12-06 11:10:29'),
(64, 'WC/26-27/044', '2026-12-06', 5, 5, 13, NULL, NULL, 2, 2, 237, 13043.9, 0, 0, 0, 5020.56, 0, 3092560, '2026-12-06 11:32:04', '2026-12-06 11:32:04'),
(65, 'WC/26-27/045', '2026-12-02', 5, 5, 13, NULL, NULL, 3, 1, 147, 6572.76, 0, 0, 0, 6051.21, 0, 1734730, '2026-12-06 11:41:45', '2026-12-06 11:41:45'),
(66, 'WC/26-27/046', '2026-12-05', 5, 5, 13, NULL, NULL, 4, 1, 67, 1323.96, 0, 0, 0, 0, 0, 80761.3, '2026-12-06 11:46:36', '2026-12-06 11:46:36'),
(67, 'WC/26-27/047', '2026-12-06', 5, 5, 13, NULL, NULL, 6, 1, 21, 419.792, 0, 0, 0, 0, 87, 25873, '2026-12-06 11:49:44', '2026-12-06 11:49:44'),
(68, 'SW/26-27/014', '2026-12-05', 5, 5, 13, NULL, NULL, 31, NULL, 106, 0, 0, 0, 0, 0, 0, NULL, '2026-12-06 11:54:45', '2026-12-06 11:54:45'),
(69, 'SW/26-27/015', '2026-12-06', 5, 5, 13, NULL, NULL, 32, NULL, 75, 0, 0, 0, 0, 0, 0, NULL, '2026-12-06 11:56:24', '2026-12-06 11:56:24'),
(70, 'SW/26-27/016', '2026-12-06', 5, 5, 13, NULL, NULL, 33, NULL, 65, 0, 0, 0, 0, 0, 0, NULL, '2026-12-06 11:58:00', '2026-12-06 11:58:00'),
(71, 'WC/26-27/048', '2026-12-06', 5, 5, NULL, NULL, NULL, 17, NULL, 4, 0, 0, 0, 0, 0, 0, NULL, '2026-12-06 12:07:35', '2026-12-06 12:07:35'),
(72, 'WC/26-27/049', '2026-12-06', 5, 5, 13, NULL, NULL, 7, 2, 23, 0, 0, 0, 0, 0, 0, NULL, '2026-12-06 12:08:51', '2026-12-06 12:08:51'),
(73, 'SCP/G/26-27/008', '2026-12-06', 5, 5, NULL, 'VERBAL BY ANANDJI', '2026-12-06', 26, 1, 3, 0, 0, 0, 0, 0, 0, NULL, '2026-12-06 12:10:42', '2026-12-06 12:18:21'),
(74, 'WC/26-27/050', '2026-12-06', 5, 5, 14, NULL, NULL, 3, 1, 14, 723.334, 0, 0, 152.25, 2131.5, 0, 55146, '2026-12-06 12:42:38', '2026-12-06 12:42:53'),
(75, 'WC/26-27/051', '2026-12-06', 5, 5, 14, NULL, NULL, 3, 1, 2, 103.333, 0, 0, 0, 304.5, 0, 7878, '2026-12-06 12:58:53', '2026-12-06 12:58:53'),
(76, 'WC/26-27/052', '2026-12-06', 5, 5, 14, NULL, NULL, 4, NULL, 10, 516.667, 0, 0, 0, 0, 0, 2626, '2026-12-06 13:03:03', '2026-12-06 13:03:03'),
(77, 'WC/26-27/053', '2026-12-06', 5, 5, 14, NULL, NULL, 6, NULL, 5, 258.334, 0, 0, 0, 0, 10, 1313, '2026-12-06 13:04:00', '2026-12-06 13:04:00'),
(78, 'SW/26-27/017', '2026-12-06', 5, 5, 14, NULL, NULL, 31, NULL, 5, 0, 0, 0, 0, 0, 0, NULL, '2026-12-06 13:05:58', '2026-12-06 13:05:58'),
(79, 'SW/26-27/018', '2026-12-06', 5, 5, 14, NULL, NULL, 32, NULL, 14, 0, 0, 0, 0, 0, 0, NULL, '2026-12-06 13:06:50', '2026-12-06 13:06:50'),
(80, 'SW/26-27/019', '2026-12-06', 5, 5, 14, NULL, NULL, 33, NULL, 5, 0, 0, 0, 0, 0, 0, NULL, '2026-12-06 13:07:28', '2026-12-06 13:07:28'),
(81, 'WC/26-27/054', '2026-12-02', 5, 5, 13, NULL, NULL, 1, 1, 1, 20.182, 0, 0, 0, 6.526, 0, 2508.74, '2026-12-07 06:52:50', '2026-12-07 06:52:50');

-- --------------------------------------------------------

--
-- Table structure for table `challan_details`
--

CREATE TABLE `challan_details` (
  `challan_detail_id` int(11) NOT NULL,
  `challan_id` int(11) DEFAULT NULL,
  `work_order_detail_id` int(11) DEFAULT NULL,
  `glass_type_id` int(11) DEFAULT NULL,
  `window_no` text DEFAULT NULL,
  `this_challan` float NOT NULL DEFAULT 0,
  `pending_qty` float NOT NULL DEFAULT 0,
  `pcs_for_window` float NOT NULL DEFAULT 0,
  `remarks` varchar(255) NOT NULL,
  `total_area_sqft` float NOT NULL DEFAULT 0,
  `total_glass_qty` float NOT NULL DEFAULT 0,
  `frame` float NOT NULL DEFAULT 0,
  `shutter` float NOT NULL DEFAULT 0,
  `frame_shutter` float NOT NULL DEFAULT 0,
  `total_frame_shutter_qty` float NOT NULL DEFAULT 0,
  `location` varchar(100) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `challan_details`
--

INSERT INTO `challan_details` (`challan_detail_id`, `challan_id`, `work_order_detail_id`, `glass_type_id`, `window_no`, `this_challan`, `pending_qty`, `pcs_for_window`, `remarks`, `total_area_sqft`, `total_glass_qty`, `frame`, `shutter`, `frame_shutter`, `total_frame_shutter_qty`, `location`, `description`) VALUES
(5, 1, 8, NULL, 'W1-LOBBYSD', 5, 10, 0, 'FRAMES', 1453.13, 0, 11.825, 0, 0, 11.825, NULL, NULL),
(6, 1, 9, NULL, 'W2', 4, 10, 0, 'FRAMES', 1162.5, 0, 9.46, 0, 0, 9.46, NULL, NULL),
(7, 2, 8, NULL, 'W1-LOBBYSD', 5, 10, 0, 'SHUTTERS', 1453.13, 0, 0, 7.945, 0, 7.945, NULL, NULL),
(8, 2, 9, NULL, 'W2', 4, 10, 0, 'SHUTTERS', 1162.5, 0, 0, 6.356, 0, 6.356, NULL, NULL),
(9, 2, 10, NULL, 'W3', 2, 10, 0, 'SHUTTERS', 58.125, 0, 0, 3.178, 0, 3.178, NULL, NULL),
(10, 2, 11, NULL, 'W4', 3, 10, 0, 'SHUTTERS', 87.188, 0, 0, 4.767, 0, 4.767, NULL, NULL),
(11, 3, 10, NULL, 'W3', 5, 10, 0, 'GLASS', 145.313, 0, 0, 0, 0, 0, NULL, NULL),
(12, 4, 10, 7, 'W3', 5, 5, 10, 'GLASS', 145.313, 50, 0, 0, 0, 0, NULL, NULL),
(13, 5, 8, NULL, 'W1-LOBBYSD', 5, 5, 0, ';l;l', 1453.13, 0, 0, 0, 0, 0, NULL, NULL),
(14, 5, 9, NULL, 'W2', 4, 4, 0, '', 1162.5, 0, 0, 0, 0, 0, NULL, NULL),
(15, 6, 8, NULL, 'W1-LOBBYSD', 4, 5, 0, '', 1162.5, 0, 0, 0, 0, 0, NULL, NULL),
(18, 8, NULL, NULL, NULL, 4, 0, 0, ';\';\';\';', 0, 0, 0, 0, 0, 0, 'BEDROOM', 'CURTAIN WALL IN BACKYARD'),
(22, 10, 8, NULL, 'W1-LOBBYSD', 1, 5, 0, '', 290.625, 0, 2.365, 1.589, 3.954, 3.954, NULL, NULL),
(23, 9, NULL, NULL, NULL, 2, 0, 0, 'hjhjhj', 0, 0, 0, 0, 0, 0, 'scrap', 'CURTAIN WALL IN BACKYARD'),
(24, 7, 15, NULL, 'W1-LOBBYSD', 5, 5, 0, 'fgfgfg', 1453.13, 0, 11.825, 7.945, 19.77, 19.77, NULL, NULL),
(25, 7, 16, NULL, 'W2', 4, 5, 0, '', 1162.5, 0, 9.46, 6.356, 15.816, 15.816, NULL, NULL),
(34, 11, 17, NULL, 'W1', 5, 10, 0, 'FRAMES', 161.459, 0, 16.325, 0, 0, 16.325, NULL, NULL),
(35, 11, 19, NULL, 'W3', 1, 2, 0, 'FRAMES', 210.972, 0, 125.36, 0, 0, 125.36, NULL, NULL),
(36, 11, 20, NULL, 'W4', 8, 15, 0, 'FRAMES', 54.25, 0, 42.92, 0, 0, 42.92, NULL, NULL),
(37, 11, 21, NULL, 'W5', 3, 6, 0, 'FRAMES', 47.469, 0, 16.8, 0, 0, 16.8, NULL, NULL),
(42, 12, 17, NULL, 'W1', 4, 10, 0, 'SHUTTERS', 129.167, 0, 0, 16, 0, 16, NULL, NULL),
(43, 12, 19, NULL, 'W3', 1, 2, 0, 'SHUTTERS', 210.972, 0, 0, 250, 0, 250, NULL, NULL),
(44, 12, 20, NULL, 'W4', 2, 15, 0, 'SHUTTERS', 13.563, 0, 0, 4.72, 0, 4.72, NULL, NULL),
(45, 12, 21, NULL, 'W5', 1, 6, 0, 'SHUTTERS', 15.823, 0, 0, 9.68, 0, 9.68, NULL, NULL),
(46, 13, 17, NULL, 'W1', 5, 5, 0, 'FR. &amp; SH.', 161.459, 0, 16.325, 20, 36.325, 36.325, NULL, NULL),
(47, 13, 19, NULL, 'W3', 1, 1, 0, 'FR. &amp; SH.', 210.972, 0, 125.36, 250, 375.36, 375.36, NULL, NULL),
(48, 13, 20, NULL, 'W4', 7, 7, 0, 'FR. &amp; SH.', 47.469, 0, 37.555, 16.52, 54.075, 54.075, NULL, NULL),
(49, 13, 21, NULL, 'W5', 3, 3, 0, 'FR. &amp; SH.', 47.469, 0, 16.8, 29.04, 45.84, 45.84, NULL, NULL),
(50, 14, 17, NULL, 'W1', 8, 10, 0, '8 MM CTG', 258.334, 0, 0, 0, 0, 0, NULL, NULL),
(51, 14, 18, NULL, 'W2', 4, 5, 0, '', 904.168, 0, 0, 0, 0, 0, NULL, NULL),
(52, 14, 19, NULL, 'W3', 1, 2, 0, '', 210.972, 0, 0, 0, 0, 0, NULL, NULL),
(53, 14, 20, NULL, 'W4', 10, 15, 0, '', 67.813, 0, 0, 0, 0, 0, NULL, NULL),
(54, 14, 21, NULL, 'W5', 4, 6, 0, '', 63.292, 0, 0, 0, 0, 0, NULL, NULL),
(55, 15, 17, 4, 'W1', 2, 2, 8, 'JJHHJHJH', 64.583, 16, 0, 0, 0, 0, NULL, NULL),
(56, 15, 18, 7, 'W2', 1, 1, 5, 'IUIUU', 226.042, 5, 0, 0, 0, 0, NULL, NULL),
(57, 15, 19, 6, 'W3', 1, 1, 9, 'LKKJK', 210.972, 9, 0, 0, 0, 0, NULL, NULL),
(58, 15, 20, 3, 'W4', 5, 5, 6, 'JHJHJH', 33.906, 30, 0, 0, 0, 0, NULL, NULL),
(59, 15, 21, 1, 'W5', 2, 2, 7, 'KJKJ', 31.646, 14, 0, 0, 0, 0, NULL, NULL),
(67, 18, NULL, NULL, NULL, 345.89, 0, 0, 'SCRAP- ALUMINIUM', 0, 0, 0, 0, 0, 0, 'BEDROOM', '2 TRACKS &amp; 2 SHUTTERS SLIDING WINDOW- 4 MM CTG'),
(69, 19, NULL, NULL, NULL, 3, 0, 0, 'tytyt', 0, 0, 0, 0, 0, 0, 'BEDROOM', '2 TRACKS &amp;amp; 2 SHUTTERS SLIDING WINDOW- 4 MM CTG'),
(70, 20, NULL, NULL, NULL, 325.69, 0, 0, 'popopo', 0, 0, 0, 0, 0, 0, 'BEDROOM', 'hhhhghgh'),
(73, 17, NULL, NULL, NULL, 5, 0, 0, 'JJHHJHJH', 0, 0, 0, 0, 0, 0, 'BEDROOM', '2 TRACKS &amp;amp;amp;amp;amp; 2 SHUTTERS SLIDING WINDOW- 4 MM CTG'),
(74, 16, 17, NULL, 'W1', 10, 10, 0, '', 0, 0, 0, 0, 0, 0, NULL, NULL),
(75, 16, 19, NULL, 'W3', 2, 2, 0, '', 0, 0, 0, 0, 0, 0, NULL, NULL),
(76, 16, 20, NULL, 'W4', 15, 15, 0, '', 0, 0, 0, 0, 0, 0, NULL, NULL),
(77, 16, 21, NULL, 'W5', 6, 6, 0, '', 0, 0, 0, 0, 0, 0, NULL, NULL),
(84, 21, 28, NULL, 'W1', 50, 100, 0, 'FRAMES', 1614.58, 0, 3.265, 0, 0, 163.25, NULL, NULL),
(85, 21, 30, NULL, 'W3', 2, 6, 0, 'FRAMES', 421.945, 0, 125.36, 0, 0, 250.72, NULL, NULL),
(86, 21, 31, NULL, 'W4', 70, 201, 0, 'FRAMES', 474.688, 0, 5.365, 0, 0, 375.55, NULL, NULL),
(87, 21, 32, NULL, 'W5', 4, 6, 0, 'FRAMES', 63.292, 0, 5.6, 0, 0, 22.4, NULL, NULL),
(88, 21, 33, NULL, 'FRAMES-32', 1, 2, 0, 'FRAMES', 188.368, 0, 52.65, 0, 0, 52.65, NULL, NULL),
(89, 21, 37, NULL, 'FRAMES-31', 1, 1, 0, 'FRAMES', 351.408, 0, 569, 0, 0, 569, NULL, NULL),
(90, 22, 28, NULL, 'W1', 45, 100, 0, 'SHUTTERS', 1453.13, 0, 0, 4, 0, 180, NULL, NULL),
(91, 22, 30, NULL, 'W3', 3, 6, 0, 'SHUTTERS', 632.917, 0, 0, 250.36, 0, 751.08, NULL, NULL),
(92, 22, 31, NULL, 'W4', 70, 201, 0, 'SHUTTERS', 474.688, 0, 0, 2.36, 0, 165.2, NULL, NULL),
(93, 22, 32, NULL, 'W5', 3, 6, 0, 'SHUTTERS', 47.469, 0, 0, 9.68, 0, 29.04, NULL, NULL),
(94, 22, 37, NULL, 'FRAMES-31', 1, 1, 0, 'SHUTTERS', 351.408, 0, 0, 999.36, 0, 999.36, NULL, NULL),
(95, 23, 28, NULL, 'W1', 50, 50, 0, 'FR &amp; SH', 1614.58, 0, 3.265, 4, 7.265, 363.25, NULL, NULL),
(96, 23, 30, NULL, 'W3', 3, 3, 0, 'FR &amp; SH', 632.917, 0, 125.36, 250.36, 375.72, 1127.16, NULL, NULL),
(97, 23, 31, NULL, 'W4', 100, 131, 0, 'FR &amp; SH', 678.126, 0, 5.365, 2.36, 7.725, 772.5, NULL, NULL),
(98, 23, 32, NULL, 'W5', 2, 2, 0, 'FR &amp; SH', 31.646, 0, 5.6, 9.68, 15.28, 30.56, NULL, NULL),
(99, 23, 33, NULL, 'FRAMES-32', 1, 1, 0, 'FR &amp; SH', 188.368, 0, 52.65, 36.45, 89.1, 89.1, NULL, NULL),
(107, 24, 28, NULL, 'W1', 95, 100, 0, '5 MM CTG', 3067.71, 0, 0, 0, 0, 0, NULL, NULL),
(108, 24, 29, NULL, 'W2', 45, 50, 0, '5 MM CTG', 10171.9, 0, 0, 0, 0, 0, NULL, NULL),
(109, 24, 30, NULL, 'W3', 4, 6, 0, '5 MM CTG', 843.89, 0, 0, 0, 0, 0, NULL, NULL),
(110, 24, 31, NULL, 'W4', 200, 201, 0, '5 MM CTG', 1356.25, 0, 0, 0, 0, 0, NULL, NULL),
(111, 24, 32, NULL, 'W5', 4, 6, 0, '5 MM CTG', 63.292, 0, 0, 0, 0, 0, NULL, NULL),
(112, 24, 37, NULL, 'FRAMES-31', 1, 1, 0, '5 MM CTG', 351.408, 0, 0, 0, 0, 0, NULL, NULL),
(113, 24, 33, NULL, 'FRAMES-32', 2, 2, 0, '5 MM CTG', 376.737, 0, 0, 0, 0, 0, NULL, NULL),
(114, 25, 28, 8, 'W1', 5, 5, 6, 'OK', 161.459, 30, 0, 0, 0, 0, NULL, NULL),
(115, 25, 29, 8, 'W2', 5, 5, 8, 'OK', 1130.21, 40, 0, 0, 0, 0, NULL, NULL),
(116, 25, 30, 8, 'W3', 2, 2, 5, 'OK', 421.945, 10, 0, 0, 0, 0, NULL, NULL),
(117, 25, 31, 8, 'W4', 1, 1, 3, 'OK', 6.781, 3, 0, 0, 0, 0, NULL, NULL),
(118, 25, 32, 8, 'W5', 2, 2, 7, 'OK', 31.646, 14, 0, 0, 0, 0, NULL, NULL),
(119, 26, 28, NULL, 'W1', 50, 100, 0, '', 1614.58, 0, 0, 0, 0, 0, NULL, NULL),
(120, 26, 30, NULL, 'W3', 5, 5, 0, '', 1054.86, 0, 0, 0, 0, 0, NULL, NULL),
(121, 26, 31, NULL, 'W4', 100, 170, 0, '', 678.126, 0, 0, 0, 0, 0, NULL, NULL),
(122, 26, 32, NULL, 'W5', 5, 6, 0, '', 79.1147, 0, 0, 0, 0, 0, NULL, NULL),
(123, 26, 37, NULL, 'FRAMES-31', 1, 1, 0, '', 351.408, 0, 0, 0, 0, 0, NULL, NULL),
(124, 26, 33, NULL, 'FRAMES-32', 2, 2, 0, '', 376.737, 0, 0, 0, 0, 0, NULL, NULL),
(125, 27, 28, NULL, 'W1', 50, 50, 0, '', 1614.58, 0, 0, 0, 0, 0, NULL, NULL),
(126, 27, 30, NULL, 'W3', 5, 5, 0, '', 1054.86, 0, 0, 0, 0, 0, NULL, NULL),
(127, 27, 31, NULL, 'W4', 100, 100, 0, '', 678.126, 0, 0, 0, 0, 0, NULL, NULL),
(128, 27, 32, NULL, 'W5', 5, 5, 0, '', 79.1147, 0, 0, 0, 0, 0, NULL, NULL),
(129, 27, 37, NULL, 'FRAMES-31', 1, 1, 0, '', 351.408, 0, 0, 0, 0, 0, NULL, NULL),
(130, 27, 33, NULL, 'FRAMES-32', 1, 1, 0, '', 188.368, 0, 0, 0, 0, 0, NULL, NULL),
(131, 28, 31, NULL, 'W4', 65, 70, 0, '', 440.782, 0, 0, 0, 0, 0, NULL, NULL),
(133, 29, NULL, NULL, NULL, 3, 0, 0, 'EXTRA', 0, 0, 0, 0, 0, 0, 'BEDROOM', '2 TRACKS &amp;amp; 2 SHUTTERS SLIDING WINDOW- 4 MM CTG'),
(135, 30, NULL, NULL, NULL, 524.65, 0, 0, 'SCRAP- ALUMINIUM', 0, 0, 0, 0, 0, 0, 'BEDROOM', 'ALUMINIUM SCRAP CUT PCS &amp; BORING'),
(137, 31, 29, NULL, 'W2', 40, 50, 0, 'ALUMINIUM', 9041.68, 0, 0, 0, 5, 200, NULL, NULL),
(156, 32, 44, NULL, 'W1', 40, 100, 0, 'FRAMES', 807.293, 0, 6.526, 0, 0, 261.04, NULL, NULL),
(157, 32, 45, NULL, 'W2', 25, 50, 0, 'FRAMES', 2557.66, 0, 7.98, 0, 0, 199.5, NULL, NULL),
(158, 32, 46, NULL, 'FRAME-1', 4, 6, 0, 'FRAMES', 5784.09, 0, 785.65, 0, 0, 3142.6, NULL, NULL),
(159, 32, 47, NULL, 'FRAME-21', 3, 4, 0, 'FRAMES', 3932.23, 0, 582, 0, 0, 1746, NULL, NULL),
(160, 32, 48, NULL, 'W4', 4, 8, 0, 'FRAMES', 64.583, 0, 1.256, 0, 0, 5.024, NULL, NULL),
(161, 32, 49, NULL, 'W3', 120, 250, 0, 'FRAMES', 813.751, 0, 4.563, 0, 0, 547.56, NULL, NULL),
(162, 33, 44, NULL, 'W1', 20, 60, 0, 'FRAMES', 403.646, 0, 6.526, 0, 0, 130.52, NULL, NULL),
(163, 33, 48, NULL, 'W4', 4, 4, 0, 'FRAMES', 64.583, 0, 1.256, 0, 0, 5.024, NULL, NULL),
(164, 34, 44, NULL, 'W1', 60, 100, 0, 'SHUTTERS', 1210.94, 0, 0, 4.365, 0, 261.9, NULL, NULL),
(165, 34, 45, NULL, 'W2', 25, 50, 0, '', 2557.66, 0, 0, 6.52, 0, 163, NULL, NULL),
(166, 34, 46, NULL, 'FRAME-1', 4, 6, 0, '', 5784.09, 0, 0, 896.36, 0, 3585.44, NULL, NULL),
(167, 34, 47, NULL, 'FRAME-21', 3, 4, 0, '', 3932.23, 0, 0, 987, 0, 2961, NULL, NULL),
(168, 34, 48, NULL, 'W4', 8, 8, 0, '', 129.167, 0, 0, 6.359, 0, 50.872, NULL, NULL),
(169, 34, 49, NULL, 'W3', 120, 250, 0, '', 813.751, 0, 0, 6.89, 0, 826.8, NULL, NULL),
(173, 36, 44, NULL, 'W1', 20, 40, 0, 'FR &amp; SH.', 403.646, 0, 6.526, 4.365, 10.891, 217.82, NULL, NULL),
(174, 37, 44, NULL, 'W1', 80, 100, 0, '5 MM CTG &amp; FTG', 1614.58, 0, 0, 0, 0, 0, NULL, NULL),
(175, 37, 48, NULL, 'W4', 4, 8, 0, '10 MM FTG', 64.583, 0, 0, 0, 0, 0, NULL, NULL),
(176, 38, 44, NULL, 'W1', 5, 20, 0, '', 100.912, 0, 0, 0, 0, 0, NULL, NULL),
(177, 38, 48, NULL, 'W4', 2, 4, 0, '', 32.292, 0, 0, 0, 0, 0, NULL, NULL),
(178, 39, 44, NULL, 'W1', 70, 80, 0, '', 1412.76, 0, 0, 0, 0, 0, NULL, NULL),
(179, 39, 49, NULL, 'W3', 100, 120, 0, '', 678.126, 0, 0, 0, 0, 0, NULL, NULL),
(180, 40, 44, NULL, 'W1', 70, 70, 0, '', 1412.76, 0, 0, 0, 0, 0, NULL, NULL),
(182, 41, NULL, NULL, NULL, 5, 0, 0, 'EXTRA WORK', 0, 0, 0, 0, 0, 0, 'STAIRS', '12 MM CLEAR FLOAT TOUGHENED GLASS- 456 X 859 (HT.)'),
(183, 42, NULL, NULL, NULL, 12, 0, 0, '', 0, 0, 0, 0, 0, 0, 'STAIRS', '12 &quot; SS Friction stay for casement windows'),
(184, 43, NULL, NULL, NULL, 2563.63, 0, 0, 'SCRAP- ALUMINIUM', 0, 0, 0, 0, 0, 0, 'BEDROOM', 'ALUMINIUM SCRAP CUT PCS'),
(185, 44, 53, NULL, 't1', 10, 10, 0, 'asdfasd', 215.278, 0, 11, 11, 22, 220, NULL, NULL),
(186, 45, 53, 7, 't1', 10, 10, 12, 'asdfasd', 215.278, 120, 0, 0, 0, 0, NULL, NULL),
(187, 46, 53, NULL, 't1', 10, 10, 0, 'fdaf fafsaf', 215.278, 0, 0, 0, 0, 0, NULL, NULL),
(188, 47, 53, NULL, 't1', 10, 10, 0, '', 215.278, 0, 0, 0, 0, 0, NULL, NULL),
(189, 48, 54, NULL, 'W1', 50, 100, 0, 'FRAMES', 1009.12, 0, 6.526, 0, 0, 326.3, NULL, NULL),
(190, 48, 55, NULL, 'W2', 30, 50, 0, 'FRAMES', 3069.2, 0, 7.98, 0, 0, 239.4, NULL, NULL),
(191, 48, 56, NULL, 'FRAME-1', 4, 6, 0, '', 5784.09, 0, 785.65, 0, 0, 3142.6, NULL, NULL),
(192, 48, 57, NULL, 'FRAME-21', 2, 4, 0, '', 2621.48, 0, 582, 0, 0, 1164, NULL, NULL),
(193, 48, 58, NULL, 'W3', 120, 250, 0, 'FRAMES', 813.751, 0, 4.563, 0, 0, 547.56, NULL, NULL),
(194, 48, 59, NULL, 'W4', 3, 8, 0, 'FRAMES', 48.438, 0, 1.256, 0, 0, 3.768, NULL, NULL),
(207, 49, 54, NULL, 'W1', 40, 100, 0, 'SHUTTERS', 807.293, 0, 0, 4.365, 0, 174.6, NULL, NULL),
(208, 49, 55, NULL, 'W2', 40, 50, 0, '', 4092.26, 0, 0, 6.52, 0, 260.8, NULL, NULL),
(209, 49, 56, NULL, 'FRAME-1', 4, 6, 0, '', 5784.09, 0, 0, 896.36, 0, 3585.44, NULL, NULL),
(210, 49, 57, NULL, 'FRAME-21', 1, 4, 0, '', 1310.74, 0, 0, 987, 0, 987, NULL, NULL),
(211, 49, 58, NULL, 'W3', 150, 250, 0, 'Shutters', 1017.19, 0, 0, 6.89, 0, 1033.5, NULL, NULL),
(212, 49, 59, NULL, 'W4', 2, 8, 0, '', 32.292, 0, 0, 6.359, 0, 12.718, NULL, NULL),
(213, 50, 54, NULL, 'W1', 40, 50, 0, 'FR. & SH.', 807.293, 0, 6.526, 4.365, 10.891, 435.64, NULL, NULL),
(214, 50, 55, NULL, 'W2', 10, 10, 0, '', 1023.07, 0, 7.98, 6.52, 14.5, 145, NULL, NULL),
(215, 50, 56, NULL, 'FRAME-1', 1, 2, 0, 'FR. & SH.', 1446.02, 0, 785.65, 896.36, 1682.01, 1682.01, NULL, NULL),
(216, 50, 57, NULL, 'FRAME-21', 2, 2, 0, '', 2621.48, 0, 582, 987, 1569, 3138, NULL, NULL),
(217, 50, 58, NULL, 'W3', 90, 100, 0, '', 610.313, 0, 4.563, 6.89, 11.453, 1030.77, NULL, NULL),
(218, 50, 59, NULL, 'W4', 4, 5, 0, 'FR. & SH.', 64.583, 0, 1.256, 6.359, 7.615, 30.46, NULL, NULL),
(219, 51, 54, NULL, 'W1', 60, 100, 0, '5 MM CTG', 1210.94, 0, 0, 0, 0, 0, NULL, NULL),
(220, 51, 59, NULL, 'W4', 7, 8, 0, '10 MM FTG', 113.021, 0, 0, 0, 0, 0, NULL, NULL),
(221, 52, 54, 9, 'W1', 20, 40, 9, '', 403.646, 180, 0, 0, 0, 0, NULL, NULL),
(222, 52, 59, 12, 'W4', 1, 1, 67, '', 16.146, 67, 0, 0, 0, 0, NULL, NULL),
(223, 53, 54, NULL, 'W1', 80, 90, 0, 'GHJHKJHKJH', 1614.58, 0, 0, 0, 0, 0, NULL, NULL),
(224, 53, 55, NULL, 'W2', 20, 40, 0, '', 2046.13, 0, 0, 0, 0, 0, NULL, NULL),
(225, 53, 59, NULL, 'W4', 6, 7, 0, '', 96.8751, 0, 0, 0, 0, 0, NULL, NULL),
(226, 54, 54, NULL, 'W1', 70, 80, 0, '', 1412.76, 0, 0, 0, 0, 0, NULL, NULL),
(227, 54, 59, NULL, 'W4', 5, 6, 0, '', 80.7292, 0, 0, 0, 0, 0, NULL, NULL),
(228, 55, 54, NULL, 'W1', 60, 70, 0, '', 1210.94, 0, 0, 0, 0, 0, NULL, NULL),
(229, 55, 59, NULL, 'W4', 5, 5, 0, '', 80.7292, 0, 0, 0, 0, 0, NULL, NULL),
(231, 56, NULL, NULL, NULL, 6, 0, 0, 'JJHHJHJH', 0, 0, 0, 0, 0, 0, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG'),
(233, 57, NULL, NULL, NULL, 456.95, 0, 0, 'SCRAP- ALUMINIUM', 0, 0, 0, 0, 0, 0, 'STAIRS', 'ALUMINIUM SCRAP CUT PCS'),
(235, 59, 65, NULL, 'F2', 14, 20, 0, 'FR. & SH.', 868.001, 0, 0, 0, 45.69, 639.66, NULL, NULL),
(236, 60, 66, NULL, 'F2', 4, 6, 0, '', 248, 0, 0, 0, 45.69, 182.76, NULL, NULL),
(237, 61, 67, NULL, 'F2A', 1, 2, 0, '', 62, 0, 0, 0, 45.69, 45.69, NULL, NULL),
(238, 62, NULL, NULL, NULL, 11, 0, 0, 'cdfafdasfas', 0, 0, 0, 0, 0, 0, 'na', '&&& &&&'),
(251, 63, 68, NULL, 'SW-1', 50, 100, 0, 'FRAMES', 1009.12, 0, 6.526, 0, 0, 326.3, NULL, NULL),
(252, 63, 69, NULL, 'SW-2', 30, 50, 0, 'FRAMES', 3069.2, 0, 7.98, 0, 0, 239.4, NULL, NULL),
(253, 63, 70, NULL, 'FRAME-1', 4, 6, 0, 'FRAMES', 5784.09, 0, 785.65, 0, 0, 3142.6, NULL, NULL),
(254, 63, 71, NULL, 'FRAME-2', 2, 4, 0, 'FRAMES', 2621.48, 0, 582, 0, 0, 1164, NULL, NULL),
(255, 63, 73, NULL, 'W4', 120, 250, 0, 'FRAMES', 813.751, 0, 6.89, 0, 0, 826.8, NULL, NULL),
(256, 63, 72, NULL, 'W3', 3, 8, 0, 'FRAMES', 48.438, 0, 1.256, 0, 0, 3.768, NULL, NULL),
(257, 64, 68, NULL, 'SW-1', 40, 100, 0, 'SHUTTERS', 807.293, 0, 0, 4.365, 0, 174.6, NULL, NULL),
(258, 64, 69, NULL, 'SW-2', 40, 50, 0, 'SHUTTERS', 4092.26, 0, 0, 6.52, 0, 260.8, NULL, NULL),
(259, 64, 70, NULL, 'FRAME-1', 4, 6, 0, 'SHUTTERS', 5784.09, 0, 0, 896.36, 0, 3585.44, NULL, NULL),
(260, 64, 71, NULL, 'FRAME-2', 1, 4, 0, 'SHUTTERS', 1310.74, 0, 0, 987, 0, 987, NULL, NULL),
(261, 64, 73, NULL, 'W4', 150, 250, 0, 'SHUTTERS', 1017.19, 0, 0, 0, 0, 0, NULL, NULL),
(262, 64, 72, NULL, 'W3', 2, 8, 0, 'SHUTTERS', 32.292, 0, 0, 6.359, 0, 12.718, NULL, NULL),
(263, 65, 68, NULL, 'SW-1', 40, 50, 0, 'FR. & SH.', 807.293, 0, 6.526, 4.365, 10.891, 435.64, NULL, NULL),
(264, 65, 69, NULL, 'SW-2', 10, 10, 0, 'FR. & SH.', 1023.07, 0, 7.98, 6.52, 14.5, 145, NULL, NULL),
(265, 65, 70, NULL, 'FRAME-1', 1, 2, 0, 'FR. & SH.', 1446.02, 0, 785.65, 896.36, 1682.01, 1682.01, NULL, NULL),
(266, 65, 71, NULL, 'FRAME-2', 2, 2, 0, 'FR. & SH.', 2621.48, 0, 582, 987, 1569, 3138, NULL, NULL),
(267, 65, 72, NULL, 'W3', 4, 5, 0, 'FR. & SH.', 64.583, 0, 1.256, 6.359, 7.615, 30.46, NULL, NULL),
(268, 65, 73, NULL, 'W4', 90, 100, 0, 'FR. & SH.', 610.313, 0, 6.89, 0, 6.89, 620.1, NULL, NULL),
(269, 66, 68, NULL, 'SW-1', 60, 100, 0, '5 MM CTG', 1210.94, 0, 0, 0, 0, 0, NULL, NULL),
(270, 66, 72, NULL, 'W3', 7, 8, 0, '6 MM', 113.021, 0, 0, 0, 0, 0, NULL, NULL),
(271, 67, 68, 5, 'SW-1', 20, 40, 4, 'KHKJHKHH', 403.646, 80, 0, 0, 0, 0, NULL, NULL),
(272, 67, 72, 7, 'W3', 1, 1, 7, 'JJHJHKJH', 16.146, 7, 0, 0, 0, 0, NULL, NULL),
(273, 68, 68, NULL, 'SW-1', 80, 90, 0, 'gjhgjhg', 1614.58, 0, 0, 0, 0, 0, NULL, NULL),
(274, 68, 69, NULL, 'SW-2', 20, 40, 0, '\'l\';l;\'', 2046.13, 0, 0, 0, 0, 0, NULL, NULL),
(275, 68, 72, NULL, 'W3', 6, 7, 0, 'jlkjkljjk', 96.8751, 0, 0, 0, 0, 0, NULL, NULL),
(276, 69, 68, NULL, 'SW-1', 70, 80, 0, 'ljlkj', 1412.76, 0, 0, 0, 0, 0, NULL, NULL),
(277, 69, 72, NULL, 'W3', 5, 6, 0, 'kjhkh', 80.7292, 0, 0, 0, 0, 0, NULL, NULL),
(278, 70, 68, NULL, 'SW-1', 60, 70, 0, 'hjkhkjh', 1210.94, 0, 0, 0, 0, 0, NULL, NULL),
(279, 70, 72, NULL, 'W3', 5, 5, 0, 'khh', 80.7292, 0, 0, 0, 0, 0, NULL, NULL),
(280, 71, NULL, NULL, NULL, 4, 0, 0, 'SHUTTERS', 0, 0, 0, 0, 0, 0, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW- WITH ACP'),
(281, 72, NULL, NULL, NULL, 23, 0, 0, 'FRAMES', 0, 0, 0, 0, 0, 0, 'TOILET', 'CURTAIN WALL IN BACKYARD'),
(283, 73, NULL, NULL, NULL, 3, 0, 0, 'SCRAP', 0, 0, 0, 0, 0, 0, 'BEDROOM', 'ALUMINIUM CUT PCS OF ALUMINIUM SECTIONS'),
(287, 74, 77, NULL, 'F1', 14, 20, 0, 'ALUMINIUM', 723.334, 0, 0, 0, 152.25, 2131.5, NULL, NULL),
(288, 75, 77, NULL, 'F1', 2, 6, 0, 'FR & SH', 103.333, 0, 0, 0, 152.25, 304.5, NULL, NULL),
(289, 76, 77, NULL, 'F1', 10, 20, 0, 'GLASS', 516.667, 0, 0, 0, 0, 0, NULL, NULL),
(290, 77, 77, 13, 'F1', 5, 10, 2, 'DSDSD', 258.334, 10, 0, 0, 0, 0, NULL, NULL),
(291, 78, 77, NULL, 'F1', 5, 16, 0, '', 258.334, 0, 0, 0, 0, 0, NULL, NULL),
(292, 79, 77, NULL, 'F1', 14, 15, 0, '', 723.334, 0, 0, 0, 0, 0, NULL, NULL),
(293, 80, 77, NULL, 'F1', 5, 5, 0, '', 258.334, 0, 0, 0, 0, 0, NULL, NULL),
(294, 81, 68, NULL, 'SW-1', 1, 10, 0, 'FRAMES', 20.182, 0, 6.526, 0, 0, 6.526, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `challan_for_master`
--

CREATE TABLE `challan_for_master` (
  `challan_for_id` int(11) NOT NULL,
  `challan_related_to` enum('MATERIALS','SITE WORK','GLASS','OTHERS') DEFAULT NULL,
  `challan_for` varchar(255) DEFAULT NULL,
  `short_form` varchar(20) DEFAULT NULL,
  `top_display_note` varchar(255) DEFAULT NULL,
  `default_unit` varchar(20) DEFAULT NULL,
  `is_active` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `challan_for_master`
--

INSERT INTO `challan_for_master` (`challan_for_id`, `challan_related_to`, `challan_for`, `short_form`, `top_display_note`, `default_unit`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'MATERIALS', 'FRAME MATERIALS- HSN - 7604', 'FR', 'ALUMINIUM SECTIONS FOR THE FOLLOWING WINDOWS :', 'SET', 1, '2026-07-03 13:35:07', '2026-07-11 13:21:50'),
(2, 'MATERIALS', 'SHUTTER MATERIALS- HSN - 7604', 'SH', 'ALUMINIUM SECTIONS FOR THE FOLLOWING WINDOWS :', 'SET', 1, '2026-07-03 13:35:07', '2026-07-11 13:21:58'),
(3, 'MATERIALS', 'FRAMES & SHUTTERS- HSN - 7604', 'FR/SH', 'ALUMINIUM SECTIONS FOR THE FOLLOWING WINDOWS :', 'SET', 1, '2026-07-03 13:35:07', '2026-09-26 10:34:53'),
(4, 'MATERIALS', 'GLASS', 'GL', 'FOR THE FOLLOWING WINDOWS:', 'SET', 1, '2026-07-03 13:35:07', '2026-09-17 09:30:19'),
(5, 'OTHERS', 'FLOOR SPRING', 'HW', NULL, 'NO', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(6, 'GLASS', 'GLASS DETAILS', 'GL-BP', 'GLASS', 'PC', 1, '2026-07-03 13:35:07', '2026-09-01 11:59:17'),
(7, 'OTHERS', 'DOOR CLOSER', 'HW', NULL, 'NO', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(8, 'OTHERS', '5MM PARSOL GREEN TOUGHENED GLASS', 'GL-GR', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(9, 'OTHERS', 'PRESSURE PLATES & COVER PLATES FOR CURTAIN WALLS', 'PP/CP', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(10, 'OTHERS', 'FRAME & SHUTTERS', 'FR/SH', NULL, 'SET', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(11, 'OTHERS', '6MM PARSOL GREEN TOUGHENED GLASS', 'GL/GR', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(12, 'OTHERS', '4MM. THICK PIN HEAD GLASS', 'GL/PH', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(13, 'OTHERS', '4MM. THICK CLEAR FLOAT GLASS', 'GL/CL', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(14, 'OTHERS', '5 MM. THICK FROSTED GLASS', 'GL/FR', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(15, 'OTHERS', 'FRAMES', 'FR.', NULL, 'SET', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(16, 'OTHERS', 'SHUTTERS', 'M/SH', NULL, 'SET', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(17, 'OTHERS', 'FRICTION STAY', 'FS', NULL, 'PAIR', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(18, 'OTHERS', 'COVER PLATES FOR CURTAIN WALL', 'CP-CW', '', 'PC', 1, '2026-07-03 13:35:07', '2026-11-19 13:15:33'),
(19, 'OTHERS', 'KEY LOCK', 'LK', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(20, 'OTHERS', 'PATCH-FITTINGS', 'HW1', '', 'NO', 1, '2026-07-03 13:35:07', '2026-11-19 13:16:29'),
(21, 'OTHERS', 'GLASS-REFLECTIVE', 'GL-R', '', 'PC', 1, '2026-07-03 13:35:07', '2026-11-19 13:15:47'),
(22, 'OTHERS', '12 MM. THICK CTG AND 5 MM', 'GL-12', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(23, 'OTHERS', '10 MM. THICK FTG AND 5 MM', 'GL-10', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(24, 'OTHERS', 'GLASS:', 'GLASS', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(25, 'OTHERS', '5 MM THICK CLEAR FLOAT TOUGHENED GLASS', 'GL-5', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(26, 'OTHERS', 'SCRAP', 'SC', 'ALUMINIUM SCRAP', 'KG', 1, '2026-07-03 13:35:07', '2026-09-11 12:48:48'),
(27, 'OTHERS', 'REPAIRS', 'RP', NULL, 'PC', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(28, 'OTHERS', 'AS PER DETAILS BELOW', 'ALFT', NULL, 'NO', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(29, 'OTHERS', '5 MM. THICK CLEAR FLOAT GLASS', 'GL-5A', NULL, 'PC.', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(30, 'OTHERS', 'AS PER DETAILS BELOW.', 'RSP', NULL, 'SET', 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(31, 'SITE WORK', 'ERECTION OF FRAMES', 'ER', NULL, NULL, 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(32, 'SITE WORK', 'GLASS FIXING', 'GF', NULL, NULL, 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07'),
(33, 'SITE WORK', 'COMPLETION', 'CP', NULL, NULL, 1, '2026-07-03 13:35:07', '2026-07-03 13:35:07');

-- --------------------------------------------------------

--
-- Table structure for table `challan_notes_master`
--

CREATE TABLE `challan_notes_master` (
  `challan_notes_id` int(11) NOT NULL,
  `line_no` int(11) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `bold` tinyint(1) NOT NULL DEFAULT 0,
  `italic` tinyint(1) NOT NULL DEFAULT 0,
  `underline` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `challan_notes_master`
--

INSERT INTO `challan_notes_master` (`challan_notes_id`, `line_no`, `note`, `bold`, `italic`, `underline`) VALUES
(1, 1, 'The above materials are NOT goods for sale are being transported for use in the execution of works contract at site. the value of these materials is Rs.', 1, 0, 0),
(2, 2, '.', 0, 0, 0),
(3, 3, '1. No claims for any shortage &amp; breakage of materials will be recognized after delivery at site.', 0, 0, 0),
(4, 4, '2. All disputes are subject to the jurisdiction of the Courts / Tribunals/ Forums at Kolkata only.', 0, 0, 0),
(5, 5, '..', 0, 0, 0),
(9, 6, 'Received the above mentioned materials in good order and condition.', 0, 0, 0);

-- --------------------------------------------------------

--
-- Table structure for table `challan_packing_note`
--

CREATE TABLE `challan_packing_note` (
  `packing_note_id` int(11) NOT NULL,
  `challan_id` int(11) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `hsn` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `challan_packing_note`
--

INSERT INTO `challan_packing_note` (`packing_note_id`, `challan_id`, `note`, `hsn`) VALUES
(3, 1, ';lf\';dlf\';dlf\';lf\'d;slf\'d;lf\'sd;kf', 'dffdfdf'),
(4, 2, 'ttyt', 'ytyt'),
(25, 11, 'GFGFGFGFG', 'HSN CODE- 76042100'),
(26, 11, 'FGDFGFHGHG', 'FFFDFDFFDFFDFFDFD'),
(27, 11, 'HGJHJJJ', 'DFDFDFDFDFDFDF'),
(28, 11, 'DF,DLFFLD;KFLKFKFKFMF,.DMV,.MVCM,.V,V C,MVC,MVKFMM', 'EERERERERRR'),
(29, 11, 'POEPOPWOOEPOPOEPWOEOEPOWPOEPOEWOOOOOOOOOOOOOOOOOOO', 'RERERERRER'),
(30, 11, 'WWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWW', 'RERERRERR'),
(31, 11, 'RRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRRR', 'REERERERER'),
(32, 11, 'JDJDKLSJDKLJDKLJDJDKLJDKLJDKDJLJDLJDKLSJDKLJDKJDSK', 'ERERERERER'),
(33, 11, 'OUEOWUEOIWUEWUEIOWUEOUEIUEIUEIUEIUEIOUEOIUEIUEOUEP', 'DFDFDFDFDFDFD'),
(34, 11, 'IEOIWEPWIEPOIEPOIEOWIEOWIEOIEOIEPOIEOWIEPOWIEOWIEO', 'WWWQWWQQWQWQ'),
(45, 21, '1. KJKJDKSJDKSJDKJSKJSKDJSKJDKJaaaaaaaaa', 'HSN Code-t'),
(46, 21, '2. kjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjJJJJ', 'HSN Code-m'),
(47, 21, '3. sssssssssssssssssssssssssssssssssSSSS', 'HSN Code-h'),
(48, 21, '4. llllllllllllllllllJJJJJJJJJJJJJJJJJJJ', ''),
(49, 21, '5. SSSSSSSSSSSSSSSSssssssssssssddddddddd', ''),
(50, 21, '6. kkkkkkkkkkkkKKKKKKKKKKKKKKKKKKKKKKKKK', ''),
(51, 21, '7. YYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYY', ''),
(52, 21, '8. etwfswtswyt762762yshjsdsnmbdsnmbdnmdb', ''),
(53, 21, '9. ;llskdskdlkddkkdkdjkljkj2kju873289372', ''),
(54, 21, '10. lskd;ldkslkdskdskdskjdkjdsdsjkjdskdj', 'HSN CODE-8'),
(56, 29, 'RRTRTRTTRTRTRT', ''),
(58, 30, 'SDSDSDSD', 'HSN Code-s'),
(74, 32, '1. Aluminium materials for Sliding windows frames= 40 nos. (of 4 pcs. each)', 'HSN Code-7604'),
(75, 32, '2. Aluminium materials for casement window frames= 25 sets with friction st', 'HSN Code- 85692100'),
(76, 32, '3. Aluminium sections for Curtain Wall Mullion &amp;amp;amp;amp; Transoms = 7 sets with ang', ''),
(77, 32, '4.', ''),
(78, 32, '10. Alumiunium sections for adjustable louvres with channels &amp;amp;amp;amp; blades with', 'HSN Code- 8541'),
(79, 41, '1. Aluminium materials for Sliding windows frames= 40 nos. (of 4 pcs. each)', 'HSN Code-7604'),
(80, 44, '111', '111'),
(81, 45, 'iii', 'iiii'),
(82, 48, '1. Aluminium materials for Sliding window frames= 40 nos. (of 4 pcs. each)', 'HSN Code-7604'),
(83, 48, 'with wool pile, screws, rubber gaskets, friction stays, handle cum loc', ''),
(84, 48, '2. Aluminium sections for adjustable louvres with blades & channels for toi', 'HSN CODE- 76042100'),
(85, 48, '3. Aluminium sections for casement windows with friction stays, handle doub', 'HSN Code- 7604'),
(86, 48, '7. hkjhjhkjsdhskhdshdskjdioudkl kljdklsdjskljd dsldjslkdj wjweiwoidixmskljd', ''),
(87, 48, '10. jkswkw;lkwlkwlekke;le wldkdlksldks dkslkds;lkds;lkd dkslkdslkdls sdksld', 'HSN Code-7608'),
(88, 49, '1. Aluminium materials for Sliding window frames= 40 nos. (of 4 pcs. each)s', 'HSN Code-7604'),
(89, 49, 'with wool pile, screws, rubber gaskets, friction stays, handle cum locdf', ''),
(90, 49, '2. Aluminium sections for adjustable louvres with blades & channels for toi', 'HSN CODE- 76042100'),
(91, 49, '3. Aluminium sections for casement windows with friction stays, handle doub', 'HSN Code- 7604'),
(92, 49, '7. hkjhjhkjsdhskhdshdskjdioudkl kljdklsdjskljd dsldjslkdj wjweiwoidixmskljd', ''),
(93, 49, '10. jkswkw;lkwlkwlekke;le wldkdlksldks dkslkds;lkds;lkd dkslkdslkdls sdksld', 'HSN Code-7608'),
(94, 50, '1. Aluminium materials for Sliding window frames= 40 nos. (of 4 pcs. each)', 'HSN Code-7604'),
(95, 50, 'with wool pile, screws, rubber gaskets, friction stays, handle cum loc', ''),
(96, 50, '2. Aluminium sections for adjustable louvres with blades & channels for toi', 'HSN CODE- 76042100'),
(97, 50, '3. Aluminium sections for casement windows with friction stays, handle doub', 'HSN Code- 7604'),
(98, 50, '7. hkjhjhkjsdhskhdshdskjdioudkl kljdklsdjskljd dsldjslkdj wjweiwoidixmskljd', ''),
(99, 50, '10. jkswkw;lkwlkwlekke;le wldkdlksldks dkslkds;lkds;lkd dkslkdslkdls sdksld', 'HSN Code-7608'),
(106, 56, '1. Aluminium materials for Sliding window frames= 40 nos. (of 4 pcs. each)', 'HSN Code-7604'),
(107, 56, 'with wool pile, screws, rubber gaskets, friction stays, handle cum loc', ''),
(108, 56, '2. Aluminium sections for adjustable louvres with blades & channels for toi', 'HSN CODE- 76042100'),
(109, 56, '3. Aluminium sections for casement windows with friction stays, handle doub', 'HSN Code- 7604'),
(110, 56, '7. hkjhjhkjsdhskhdshdskjdioudkl kljdklsdjskljd dsldjslkdj wjweiwoidixmskljd', ''),
(111, 56, '10. jkswkw;lkwlkwlekke;le wldkdlksldks dkslkds;lkds;lkd dkslkdslkdls sdksld', 'HSN Code-7608'),
(118, 57, '1. Aluminium materials for Sliding window frames= 40 nos. (of 4 pcs. each)', 'HSN Code-7604'),
(119, 57, 'with wool pile, screws, rubber gaskets, friction stays, handle cum loc', ''),
(120, 57, '2. Aluminium sections for adjustable louvres with blades & channels for toi', 'HSN CODE- 76042100'),
(121, 57, '3. Aluminium sections for casement windows with friction stays, handle doub', 'HSN Code- 7604'),
(122, 57, '7. hkjhjhkjsdhskhdshdskjdioudkl kljdklsdjskljd dsldjslkdj wjweiwoidixmskljd', ''),
(123, 57, '10. jkswkw;lkwlkwlekke;le wldkdlksldks dkslkds;lkds;lkd dkslkdslkdls sdksld', 'HSN Code-7608'),
(124, 62, 'dfsaaaaaaaaaaaaaaaaa', 'adfsfsafsdfasdf'),
(137, 63, '1. Aluminium materials for Sliding window frames= 40 nos. (of 4 pcs. each).', 'HSN Code- 76042100'),
(138, 63, 'with wool pile, screws, rubber gaskets, friction stays, handle cum lock', ''),
(139, 63, '2. Aluminium sections for adjustable louvres with blades & channels for toi', 'HSN Code- 7604'),
(140, 63, '3. Aluminium sections for casement windows with friction stays, handle doub', 'HSN Code- 7604'),
(141, 63, '4. hjkshhsjkhjhhs sajkshajkshajhsajksh shajkhsjahjahs nsbjkahsjkahsajhs saj', ''),
(142, 63, '5. l;klkslakslkl;ksa;lkss.,ms;ls.,xm.,jxzkmx,zmxz,xx   l;alsa;ls;alDDDDDjkj', 'HSN Code- 7604'),
(143, 71, 'IPIRIRPOIRPOIRPOIROIRPOIRPOIREOPRRRRRIIIIIIIIIIIIIIIIIIIIIIIIIIIIIIIIIIIIII', 'FRERRE'),
(147, 74, 'DSDDSDSDS', '');

-- --------------------------------------------------------

--
-- Table structure for table `client_master`
--

CREATE TABLE `client_master` (
  `client_id` int(11) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `state` varchar(30) DEFAULT NULL,
  `state_code` varchar(10) DEFAULT NULL,
  `gstin` varchar(30) DEFAULT NULL,
  `pan_no` varchar(20) DEFAULT NULL,
  `contact_no` varchar(15) DEFAULT NULL,
  `contact_person` varchar(100) DEFAULT NULL,
  `email_id` varchar(100) DEFAULT NULL,
  `is_active` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `client_master`
--

INSERT INTO `client_master` (`client_id`, `name`, `address`, `state`, `state_code`, `gstin`, `pan_no`, `contact_no`, `contact_person`, `email_id`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'SKC INFOTECH PVT. LTD.', '21/2 K. B. Basu Road, Chapadali, Barasat, North 24 Parganas', 'West Bengal', '19', '19AADCS7369C1Z4', 'AADCS7369C', '1234567890', 'PROGRAMMER1 SKCINFOTECH', 'programmer1@outlook.com', 1, '2026-09-01 15:06:59', '2026-11-13 10:40:19'),
(2, 'ORBIT TIRUPATI TOWERS PVT. LIMITED', '101, Garstin Place, 1st Floor, Kolkata', 'West Bengal', '19', '19AADCS7369C1Z5', 'AADCS7369C', '9433099356', 'PRATAP MUKHEREE', 'pratap.orbit@gmail.com', 1, '2026-10-27 15:08:37', '2026-11-17 14:42:59'),
(3, 'ORBIT GRIHANIRMAN PRIVATE LIMITED', '46, Shakesperare Sarani, Plot No. 2, Kolkata- 700017', 'West Bengal', '19', '19AADCS7369C1P5', 'AADCS7369D', '9231627463', 'Mr. Rahul Saraf', 'rahulsaraf.1974@outlook.com', 1, '2026-11-04 14:01:00', '2026-11-04 14:01:00'),
(4, 'IDEAL REAL ESTATES PRIVATE LIMITED', '50, Jawaharlal Nehru Road, 3rd Floor, Kolkata- 700050', 'West Bengal', '19', '19AADCS7369C1Z6', 'AADCS7369C', '+91 92316 27463', 'Mr. Neeraj Ganeriwala', 'neeraj.ganeriwala21@gmail.com', 1, '2026-11-11 15:30:01', '2026-11-11 15:30:01'),
(5, 'NEZONE ABASAN PROPERTIES PRIVATE LIMITED', '256/1, Jawaharlal Nehru Road, 1st Floor, Kolkata- 700025', 'West Bengal', '19', '19AADAS7369C1Z9', 'AADAS7369C', '92316 27463', 'Mr. Manoj Kumar Beswal', 'manojkr.1976@gmail.com', 1, '2026-12-06 10:15:45', '2026-12-06 14:41:45');

-- --------------------------------------------------------

--
-- Table structure for table `company_details_master`
--

CREATE TABLE `company_details_master` (
  `company_details_id` int(11) NOT NULL,
  `company_name` varchar(100) DEFAULT NULL,
  `state` varchar(20) DEFAULT NULL,
  `state_code` varchar(5) DEFAULT NULL,
  `regd_office` varchar(100) NOT NULL,
  `addin_office` varchar(100) DEFAULT NULL,
  `place_of_despatch` varchar(100) NOT NULL,
  `gstin` varchar(30) NOT NULL,
  `cin` varchar(30) NOT NULL,
  `pan_no` varchar(20) DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `phone_no` varchar(30) NOT NULL,
  `phone_no2` varchar(30) DEFAULT NULL,
  `msme` varchar(25) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `company_details_master`
--

INSERT INTO `company_details_master` (`company_details_id`, `company_name`, `state`, `state_code`, `regd_office`, `addin_office`, `place_of_despatch`, `gstin`, `cin`, `pan_no`, `email`, `phone_no`, `phone_no2`, `msme`) VALUES
(1, 'SHOWLITE ALUMINIUM INDUSTRIES (P) LTD.', 'West Bengal', '19', '16, India Exchange Place, 1st Floor, Room No. 5, Kolkata - 700001', 'P-204, 3rd Floor, Swami Swarupananda Sarani, Kolkata - 700054', '300, Bagmari Road, Kolkata - 700054', '19AADCS7369C1Z4', 'U27209WB1988PTC045854', 'AADCS7369C', 'info@showlite.in', '2230-9901', '92316 27463', 'UDYAM-XX-00-0000000');

-- --------------------------------------------------------

--
-- Table structure for table `glass_type_master`
--

CREATE TABLE `glass_type_master` (
  `glass_type_id` int(11) NOT NULL,
  `glass_type` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `glass_type_master`
--

INSERT INTO `glass_type_master` (`glass_type_id`, `glass_type`, `created_at`, `updated_at`) VALUES
(1, '4 MM. THICK CLEAR FLOAT GLASS', '2025-06-16 16:51:41', '2025-06-16 16:51:41'),
(2, '5 MM. THICK CLEAR FLOAT GLASS', '2025-06-16 16:51:53', '2025-06-16 16:51:53'),
(3, '6 MM. THICK CLEAR FLOAT GLASS', '2025-06-16 16:52:02', '2025-06-16 16:52:02'),
(4, '8 MM. THICK CLEAR FLOAT GLASS', '2025-06-16 16:52:16', '2025-06-16 16:52:16'),
(5, '10 MM. THICK CLEAR FLOAT GLASS', '2025-06-16 16:52:25', '2025-06-16 16:52:25'),
(6, '12 MM. THICK CLEAR FLOAT GLASS', '2025-06-16 16:52:34', '2025-06-16 16:52:34'),
(7, '4 MM. THICK CLEAR FLOAT TOUGHENED GLASS', '2025-06-16 16:53:29', '2025-06-16 16:53:29'),
(8, '5 MM. THICK CLEAR FLOAT TOUGHENED GLASS', '2025-06-16 16:53:40', '2025-06-16 16:53:40'),
(9, '6 MM. THICK CLEAR FLOAT TOUGHENED GLASS', '2025-06-16 16:53:48', '2025-06-16 16:53:48'),
(10, '8 MM. THICK CLEAR FLOAT TOUGHENED GLASS', '2025-06-16 16:53:59', '2025-06-16 16:53:59'),
(11, '10 MM. THICK CLEAR FLOAT TOUGHENED GLASS', '2025-06-16 16:54:08', '2025-06-16 16:54:08'),
(12, '12 MM. THICK CLEAR FLOAT TOUGHENED GLASS', '2025-06-16 16:54:20', '2025-06-16 16:54:20'),
(13, '19 MM. THICK CLEAR FLOAT TOUGHENED GLASS', '2025-06-16 16:54:28', '2025-06-16 16:54:28'),
(14, '5 MM. THICK PARSOL GREEN TOUGHENED GLASS', '2025-06-16 16:55:23', '2025-06-16 16:55:38');

-- --------------------------------------------------------

--
-- Table structure for table `gst_receipt_voucher`
--

CREATE TABLE `gst_receipt_voucher` (
  `gst_receipt_voucher_id` int(11) NOT NULL,
  `gst_receipt_sl_no` varchar(100) NOT NULL,
  `gst_receipt_date` date NOT NULL,
  `client_id` int(11) NOT NULL,
  `site_id` int(11) NOT NULL,
  `client_state_name` varchar(100) DEFAULT NULL,
  `client_state_code` varchar(50) DEFAULT NULL,
  `client_gstin` varchar(100) DEFAULT NULL,
  `work_order_no` varchar(200) DEFAULT NULL,
  `work_order_date` date DEFAULT NULL,
  `sgst_persentage` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sgst_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `cgst_persentage` decimal(10,2) NOT NULL DEFAULT 0.00,
  `cgst_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `igst_persentage` decimal(10,2) NOT NULL DEFAULT 0.00,
  `igst_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `itds_persentage` decimal(10,2) NOT NULL DEFAULT 0.00,
  `grand_total_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `grand_total_amount_word` varchar(500) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `received_date` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `gst_receipt_voucher`
--

INSERT INTO `gst_receipt_voucher` (`gst_receipt_voucher_id`, `gst_receipt_sl_no`, `gst_receipt_date`, `client_id`, `site_id`, `client_state_name`, `client_state_code`, `client_gstin`, `work_order_no`, `work_order_date`, `sgst_persentage`, `sgst_amount`, `cgst_persentage`, `cgst_amount`, `igst_persentage`, `igst_amount`, `itds_persentage`, `grand_total_amount`, `grand_total_amount_word`, `note`, `received_date`, `created_at`) VALUES
(1, 'RV 001 26-27', '2026-10-01', 1, 1, 'West Bengal', '19', '19ADIPC4852F1ZM', 'DFAFASF', '0000-00-00', 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 2.00, 121211.00, 'One Lakh Twenty One Thousand Two Hundred Eleven Rupees and Zero Paise Only', 'Whether the Amount Is Chargeable to RCM - <b>No</b>', '2026-10-01', '2026-10-01 07:33:14'),
(2, 'RV 002 26-27', '2026-10-01', 1, 1, 'West Bengal', '19', '19ADIPC4852F1ZM', '', '0000-00-00', 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 2.00, 1232.00, 'One Thousand Two Hundred Thirty Two Rupees and Zero Paise Only', 'Whether the Amount Is Chargeable to RCM - <b>No</b>', '2026-10-01', '2026-10-01 07:43:45');

-- --------------------------------------------------------

--
-- Table structure for table `gst_receipt_voucher_details`
--

CREATE TABLE `gst_receipt_voucher_details` (
  `gst_receipt_voucher_details_id` int(11) NOT NULL,
  `gst_receipt_voucher_id` int(11) NOT NULL,
  `sl_no` varchar(50) NOT NULL,
  `hsn_code` varchar(100) DEFAULT NULL,
  `description_of_service` text DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `gst_receipt_voucher_details`
--

INSERT INTO `gst_receipt_voucher_details` (`gst_receipt_voucher_details_id`, `gst_receipt_voucher_id`, `sl_no`, `hsn_code`, `description_of_service`, `amount`) VALUES
(1, 1, '1', 'SDFASFS', 'DAFASF', 121211.00),
(2, 2, '1', 'DAFA', 'FDAF', 111.00),
(3, 2, '2', 'QEFVFFGF', '21FDFA', 1121.00);

-- --------------------------------------------------------

--
-- Table structure for table `master_challan_table_header`
--

CREATE TABLE `master_challan_table_header` (
  `id` int(11) NOT NULL,
  `line_1` varchar(255) DEFAULT NULL,
  `line_2` varchar(255) DEFAULT NULL,
  `line_3` varchar(255) DEFAULT NULL,
  `header_for` enum('MATERIALS','SCRAP','GLASS','DIRECT') NOT NULL,
  `is_active` tinyint(4) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `master_challan_table_header`
--

INSERT INTO `master_challan_table_header` (`id`, `line_1`, `line_2`, `line_3`, `header_for`, `is_active`) VALUES
(1, 'DESCRIPTION OF MATERIALS', '( For use in The Execution of Works Contract only)', 'HSN CODE : 995478 (For Works Contract)', 'MATERIALS', 1),
(2, 'DESCRIPTION OF MATERIALS', '( For use in The Execution of Works Contract only)', 'HSN CODE : 995478 (For Works Contract)', 'GLASS', 1),
(3, 'DESCRIPTION OF MATERIALS', NULL, 'HSN CODE : 7602', 'SCRAP', 1),
(4, 'DESCRIPTION OF MATERIALS', '( For use in The Execution of Works Contract only)', 'HSN CODE : 995478 (For Works Contract)', 'DIRECT', 1);

-- --------------------------------------------------------

--
-- Table structure for table `money_receipt`
--

CREATE TABLE `money_receipt` (
  `id` int(11) NOT NULL,
  `received_from` varchar(255) NOT NULL,
  `sum_of_rupees` varchar(255) NOT NULL,
  `draft_cheque_no` varchar(100) NOT NULL,
  `receipt_date` date NOT NULL,
  `drawn_on_bank` varchar(255) NOT NULL,
  `branch` varchar(100) NOT NULL,
  `on_account_of` varchar(255) NOT NULL,
  `rupees` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `money_receipt`
--

INSERT INTO `money_receipt` (`id`, `received_from`, `sum_of_rupees`, `draft_cheque_no`, `receipt_date`, `drawn_on_bank`, `branch`, `on_account_of`, `rupees`, `created_at`) VALUES
(2, 'SKC INFOTECH', 'ONE LAKH TWENTY THOUSAND ONLY', '54545', '2025-07-12', 'GBCHCNBG', 'GHNGHNGDGD', '54455435343', '545454', '2025-07-12 05:36:34');

-- --------------------------------------------------------

--
-- Table structure for table `proforma_invoice`
--

CREATE TABLE `proforma_invoice` (
  `proforma_invoice_id` int(11) NOT NULL,
  `proforma_invoice_date` date NOT NULL,
  `proforma_sl_no` varchar(100) NOT NULL,
  `client_id` int(11) NOT NULL,
  `client_state_name` varchar(100) DEFAULT NULL,
  `client_state_code` varchar(50) DEFAULT NULL,
  `client_gstin` varchar(100) NOT NULL,
  `site_id` int(11) NOT NULL,
  `our_quotation_dated` date NOT NULL,
  `work_order_no` varchar(200) NOT NULL,
  `work_order_date` date NOT NULL,
  `sgst_persentage` decimal(10,2) NOT NULL,
  `sgst_amount` decimal(10,2) NOT NULL,
  `cgst_persentage` decimal(10,2) NOT NULL,
  `cgst_amount` decimal(10,2) NOT NULL,
  `igst_persentage` decimal(10,2) NOT NULL,
  `igst_amount` decimal(10,2) NOT NULL,
  `grand_total_amount` decimal(10,2) NOT NULL,
  `grand_total_amount_word` text DEFAULT NULL,
  `note` text NOT NULL,
  `itds_persentage` decimal(10,2) NOT NULL,
  `bank_master_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `proforma_invoice`
--

INSERT INTO `proforma_invoice` (`proforma_invoice_id`, `proforma_invoice_date`, `proforma_sl_no`, `client_id`, `client_state_name`, `client_state_code`, `client_gstin`, `site_id`, `our_quotation_dated`, `work_order_no`, `work_order_date`, `sgst_persentage`, `sgst_amount`, `cgst_persentage`, `cgst_amount`, `igst_persentage`, `igst_amount`, `grand_total_amount`, `grand_total_amount_word`, `note`, `itds_persentage`, `bank_master_id`) VALUES
(5, '2025-07-15', 'PI/25-26/002', 2, 'WEST BENGAL', '19', '19AADCS7369C1Z4', 3, '2025-07-17', 'VXV54545', '2025-07-17', 9.00, 1440.00, 9.00, 1440.00, 0.00, 0.00, 18880.00, NULL, '<p>noted</p>', 2.00, 1),
(6, '2026-10-01', 'PI/26-27/001', 1, 'West Bengal', '19', '19ADIPC4852F1ZM', 1, '2026-09-01', 'SSDFASDFSAFSD', '0000-00-00', 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 1111.00, 'One Thousand One Hundred Eleven Rupees and Zero Paise Only', '<p>sdasdfasdfasdfasd</p>', 2.00, 0),
(7, '2026-10-01', 'PI/26-27/002', 1, 'West Bengal', '19', '19ADIPC4852F1ZM', 1, '2026-10-01', 'DFAFA', '0000-00-00', 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 1111111.00, 'Eleven Lakh Eleven Thousand One Hundred Eleven Rupees and Zero Paise Only', '<p>fdafafasfasfdasfas</p>', 2.00, 0);

-- --------------------------------------------------------

--
-- Table structure for table `proforma_invoice_details`
--

CREATE TABLE `proforma_invoice_details` (
  `proforma_invoice_details_id` int(11) NOT NULL,
  `proforma_invoice_id` int(11) NOT NULL,
  `sl_no` varchar(50) NOT NULL,
  `hsn_code` varchar(100) NOT NULL,
  `description_of_service` text NOT NULL,
  `amount` decimal(14,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `proforma_invoice_details`
--

INSERT INTO `proforma_invoice_details` (`proforma_invoice_details_id`, `proforma_invoice_id`, `sl_no`, `hsn_code`, `description_of_service`, `amount`) VALUES
(35, 5, '1', '4414', 'GBFGFGHFH545 NGR 1', 2000.00),
(36, 5, '2', '2023', 'GBFGFGHFH545 NGR 2', 4000.00),
(37, 5, '3', '4415', 'GBFGFGHFH545 NGR 3', 10000.00),
(38, 6, '1', 'QQQ', 'QQQ', 1111.00),
(39, 7, '1', 'DFADF', 'DFASFA', 1111111.00);

-- --------------------------------------------------------

--
-- Table structure for table `quotation_client_master`
--

CREATE TABLE `quotation_client_master` (
  `client_id` int(11) NOT NULL,
  `client_name` varchar(100) DEFAULT NULL,
  `contact_person_name` varchar(100) DEFAULT NULL,
  `contact_no` varchar(30) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `client_state_name` varchar(100) DEFAULT NULL,
  `client_state_code` varchar(100) DEFAULT NULL,
  `client_gstin` varchar(100) DEFAULT NULL,
  `client_pan_no` varchar(10) NOT NULL,
  `client_email` varchar(150) NOT NULL,
  `client_status` enum('Active','Inactive') NOT NULL DEFAULT 'Active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_client_master`
--

INSERT INTO `quotation_client_master` (`client_id`, `client_name`, `contact_person_name`, `contact_no`, `address`, `client_state_name`, `client_state_code`, `client_gstin`, `client_pan_no`, `client_email`, `client_status`) VALUES
(1, 'SKC INFOTECH PVT. LTD.', '', '1234567890', 'Chapadali, Barasat, North 24 Parganas', 'West Bengal', '19', '19ADIPC4852F1ZM', 'ADIPC4852F', 'skcinfotech@gmail.com', 'Active');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_company_master`
--

CREATE TABLE `quotation_company_master` (
  `company_id` int(11) NOT NULL,
  `company_name` varchar(255) DEFAULT NULL,
  `cin_number` varchar(50) DEFAULT NULL,
  `quotation_tag` varchar(50) DEFAULT NULL,
  `mobile_no1` varchar(30) DEFAULT NULL,
  `mobile_no2` varchar(30) DEFAULT NULL,
  `email_id` varchar(50) DEFAULT NULL,
  `company_address` varchar(255) DEFAULT NULL,
  `pan` varchar(100) DEFAULT NULL,
  `gstin` varchar(100) DEFAULT NULL,
  `state_name` varchar(100) DEFAULT NULL,
  `state_code` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_company_master`
--

INSERT INTO `quotation_company_master` (`company_id`, `company_name`, `cin_number`, `quotation_tag`, `mobile_no1`, `mobile_no2`, `email_id`, `company_address`, `pan`, `gstin`, `state_name`, `state_code`) VALUES
(1, 'SHOWLITE ALUMINIUM INDUSTRIES (P) LTD.', 'U27209WB1988PTC045854', 'ALUMINIUM FENESTRATION SOLUTIONS', '9433088136', '9231627463', 'info@showlite.in', '16, INDIA EXCHANGE PLACE, 1 FLOOR, ROOM No. 5, KOLKATA-700 001', 'AADCS7369C', '19AADCS7369C1Z4', 'WEST BENGAL', '19');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_description`
--

CREATE TABLE `quotation_description` (
  `quotation_description_id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `sl_no` int(11) NOT NULL,
  `para_heading` text DEFAULT NULL,
  `para_details` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_description`
--

INSERT INTO `quotation_description` (`quotation_description_id`, `quotation_id`, `sl_no`, `para_heading`, `para_details`) VALUES
(76, 42, 1, 'WORKMANSHIP:', '<p><strong>The windows shall be fabricated &amp; installed as per Good &amp; Established Engineering Practice.</strong></p>'),
(77, 42, 2, 'RETENTION MONEY', '<p>All the items are covered for materials &amp; workmanship, as explained under the \'Defect Liability\' clause as above &amp; as such <strong>NO RETENTION</strong> or security money is to be deducted from the payment of any of our bills.</p>'),
(78, 42, 3, 'ADVANCE & PROGRESS PAYMENTS:', '<p>50% of the order Value, inclusive of GST shall be required as Mobilization advance with order.</p><p>Such advance shall be recovered by you by deducting at the rate of 50% from each of our running bills as detailed above.</p><p>All payments shall be inclusive of GST as in order value</p>'),
(79, 42, 4, 'OTHER TERMS & CONDITIONS', '<p>10) The rates as in our offer are based on the total quantity, type &amp; respective sizes of the types as given in the quotation &amp; relevant details. For any substantial change in quantity, type or sizes of the items, the rates as above shall be revised.</p><p><br></p><p>11) The prices mentioned in the enclosed schedule are ONLY for the particular sizes of windows as mentioned against each of the items.</p><p>The rates as given in the enclosed schedule are rates s of of each window or door. You shall be billed on the basis of the actual no. of windows / doors provided &amp; as such the average sft. rate of the window shall have no relevance at all.</p><p><br></p><p><strong>It may be noted that we procure all aluminium sections in optimum lengths to suit the sizes as in our quotation, so that there is minimum wastage. As such ho rebate in price shall be allowed for any decrease in the sizes of the windows / doors, where the actual fabrication measurement MAY be smaller than the size as shown in our quotation. It may be noted that the coast of any window / door does not increase or decrease in direct proportion to its area. Hence, for any change in the overall area of any window, the average sft. rate of the window / door shall have no relevance at all.</strong></p><p><br></p><p>12) This offer is based on the present prevailing prices of aluminium sections &amp; glass &amp; any increase in the  procurement price of these items shall be extra to your account, at actuals.</p><p><br></p><p>13) General cleaning &amp; removal of gum tapes/after installation is not in our scope of work.</p><p><br></p><p>14) Any cost incurred for the safe keeping of the materials at site &amp; replacement cost of shortage/damage/breakage of materials at site shall be borne by you.</p><p><br></p><p>15) All \'Goods/Materials\' delivered at your site by us, must be acknowledged &amp; received by you on our Challans.</p><p><br></p><p>16) Expenses towards any chanda, protection money &amp; or any local interference, whatsoever, shall be settled &amp;   borne by you.</p>'),
(80, 54, 1, '1) TYPE OF WINDOWS & DOORS:', '<p>The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.</p>'),
(81, 54, 2, '2) SECTIONS:', '<p>All aluminium sections shall be of \\\'CENTURY\\\' or \\\'ALUPURE make, depending upon the choice of materials.</p>'),
(82, 54, 3, '6) WORKMANSHIP:', '<p><strong>The windows shall be fabricated &amp; installed as per Good &amp; Established Engineering Practice.</strong></p>'),
(83, 54, 4, '7) DEFECT LIABILITY:', '<p>Our liability shall be limited to the repair or replacement, free of cost of any part (excluding glass) or component supplied or erected by us found to be defective, under normal usage within twelve months of completion or eighteen months of delivery, whichever is earlier.</p><p>The date of our bill for the completion of any of the windows/doors, shall be the date of handover of such units of</p><p>windows &amp; doors to you.</p><p><br></p><p>We shall not be liable for any incidental or consequential damage or loss in whatsoever form to any party.</p><p><br></p><p>All repairs or replacement of any materials damaged by any other agency shall be chargeable.</p>'),
(84, 54, 5, '11) BILLING', '<p>The rates for the items as given in the Price Schedule are composite rates for both materials &amp; labour. The work shall be \\\'complete\\\' only upon the successful installation of the windows &amp; doors. However, for the purposes of interim payments only, against the progress of work, the running bills shall be raised as under:</p><p><br></p><p>Upon the delivery of outer frame materials     : 35% of order value</p><p>Upon the delivery of shutter materials            : 35% of order value</p><p>Upon the delivery of glass                              : 15% of order value</p><p>Upon the installation of the frames:                :10% of order value</p><p>Upon the completion of the work                    :05% of order value</p>'),
(85, 55, 1, '1) TYPE OF WINDOWS & DOORS:', '<p>The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.</p>'),
(86, 55, 2, '2) SECTIONS:', '<p>All aluminium sections shall be of \\\'CENTURY\\\' or \\\'ALUPURE make, depending upon the choice of materials.</p>'),
(87, 55, 3, '4) GLASS:', '<ul><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All glass shall be CLEAR TOUGHENED GLASS of thickness specified against each item in the price schedule. A shall be of reputed make like St.Gobain, Asahi etc.</li></ul>'),
(88, 56, 1, '2) SECTIONS:', '<p>All aluminium sections shall be of \\\'CENTURY\\\' or \\\'ALUPURE make, depending upon the choice of materials.</p>'),
(89, 56, 2, '3) POWDER COATING:', '<ul><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All the visible portions of the sections shall be<strong> POWDER COATED to AKZONOBEL - 15 YEARS WARRANTY STANDARD APPROVED COLOUR.</strong></li><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All the sections shall be protected with special protection tape.</li></ul>'),
(90, 65, 1, '2) SECTIONS:', '<p>All aluminium sections shall be of \\\'CENTURY\\\' or \\\'ALUPURE make, depending upon the choice of materials.</p>'),
(91, 66, 1, '2) SECTIONS:', '<p>All aluminium sections shall be of \\\'CENTURY\\\' or \\\'ALUPURE make, depending upon the choice of materials.</p>'),
(92, 66, 2, '3) POWDER COATING:', '<ul><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All the visible portions of the sections shall be<strong> POWDER COATED to AKZONOBEL - 15 YEARS WARRANTY STANDARD APPROVED COLOUR.</strong></li><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All the sections shall be protected with special protection tape.</li></ul>'),
(95, 69, 1, '1) TYPE OF WINDOWS & DOORS:', '<p>General desc test 12324 second testing</p>'),
(96, 69, 2, '2) SECTIONS:', '<p>General sec 1234 second testing</p>'),
(97, 71, 1, '10) TAXES:', '<ul><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span><strong>GST Extra @ 18% as shown in the price schedule shall be charged in every bill raised by us.</strong></li></ul><p><em>              Any changes/additions in the Tax laws, as applicable, will be incorporated.</em></p>'),
(98, 73, 1, '13) RETENTION MONEY', '<p>All the items are covered for materials &amp; workmanship, as explained under the \\\'Defect Liability\\\' clause as above &amp; as such <strong>NO RETENTION</strong> or security money is to be deducted from the payment of any of our bills.</p>'),
(99, 76, 1, '1) TYPE OF WINDOWS & DOORS:', '<p>The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.</p>'),
(100, 76, 2, '2) SECTIONS:', '<p>All aluminium sections shall be of \\\'CENTURY\\\' or \\\'ALUPURE make, depending upon the choice of materials.The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.</p>'),
(101, 76, 3, '3) POWDER COATING:', '<ul><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All the visible portions of the sections shall be<strong> POWDER COATED to AKZONOBEL - 15 YEARS WARRANTY STANDARD APPROVED COLOUR.</strong></li><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All the sections shall be protected with special protection tape.</li></ul>'),
(159, 2, 1, '1) TYPE OF WINDOWS & DOORS:', '<p>The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.</p>'),
(160, 2, 2, '2) SECTIONS:', '<p>All aluminium sections shall be of \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'CENTURY\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\' or \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'ALUPURE make, depending upon the choice of materials.</p>'),
(161, 2, 3, '3) POWDER COATING:', '<ul><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span>All the visible portions of the sections shall be<strong> POWDER COATED to AKZONOBEL - 15 YEARS WARRANTY STANDARD APPROVED COLOUR.</strong></li><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span>All the sections shall be protected with special protection tape.</li></ul>'),
(162, 2, 4, '4) GLASS:', '<ul><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span>All glass shall be CLEAR TOUGHENED GLASS of thickness specified against each item in the price schedule. A shall be of reputed make like St.Gobain, Asahi etc.</li></ul>'),
(163, 2, 5, '5) HARDWARE:', '<ul><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span>All the windows &amp; doors shall be provided with standard hardware, depending upon the category of the item selected.</li><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span><strong>NO KEY LOCK</strong> shall be provided in any of the windows or doors.</li><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span>Special weather piles shall be provided in frame grooves of all the windows &amp; doors.</li><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span>EPDM rubber glazing gaskets shall only be used.</li><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span>All the window frames shall be protected with special surface protection tape.</li><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span>All fasteners shall be of M.S.</li><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span>All wall mounting screws shall be of M.S. wall-plug fasteners.</li></ul>'),
(164, 2, 6, '6) WORKMANSHIP:', '<p><strong>The windows shall be fabricated &amp; installed as per Good &amp; Established Engineering Practice.</strong></p>'),
(165, 2, 7, '7) DEFECT LIABILITY:', '<p>Our liability shall be limited to the repair or replacement, free of cost of any part (excluding glass) or component supplied or erected by us found to be defective, under normal usage within twelve months of completion or eighteen months of delivery, whichever is earlier.</p><p>The date of our bill for the completion of any of the windows/doors, shall be the date of handover of such units of</p><p>windows &amp; doors to you.</p><p><br></p><p>We shall not be liable for any incidental or consequential damage or loss in whatsoever form to any party.</p><p><br></p><p>All repairs or replacement of any materials damaged by any other agency shall be chargeable.</p>'),
(166, 2, 8, '8) MAINTENANCE:', '<p>It is advised to conduct a maintenance &amp; check-up program of the aluminium windows &amp; doors at least once in a year. This may be taken up by us at extra cost.</p>'),
(167, 2, 9, '9) PRICE:', '<p><strong>As detailed in the Price Schedule.</strong></p><p>The rates are based on the present prevailing prices of aluminium sections &amp; glass. Any change in the rates of aluminium sections &amp; glass shall be applicable till the receipt of the order and advance.</p>'),
(168, 2, 10, '10) TAXES:', '<ul><li><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span><strong>GST Extra @ 18% as shown in the price schedule shall be charged in every bill raised by us.</strong></li></ul><p><em>              Any changes/additions in the Tax laws, as applicable, will be incorporated.</em></p>'),
(169, 2, 11, '11) BILLING', '<p>The rates for the items as given in the Price Schedule are composite rates for both materials &amp; labour. The work shall be \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'complete\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\' only upon the successful installation of the windows &amp; doors. However, for the purposes of interim payments only, against the progress of work, the running bills shall be raised as under:</p><p><br></p><p>Upon the delivery of outer frame materials     : 35% of order value</p><p>Upon the delivery of shutter materials            : 35% of order value</p><p>Upon the delivery of glass                              : 15% of order value</p><p>Upon the installation of the frames:                :10% of order value</p><p>Upon the completion of the work                    :05% of order value</p>'),
(170, 2, 12, '12) ADVANCE & PROGRESS PAYMENTS:', '<p>50% of the order Value, inclusive of GST shall be required as Mobilization advance with order.</p><p>Such advance shall be recovered by you by deducting at the rate of 50% from each of our running bills as detailed above.</p><p>All payments shall be inclusive of GST as in order value.</p>'),
(171, 2, 13, '13) RETENTION MONEY', '<p>All the items are covered for materials &amp; workmanship, as explained under the \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'Defect Liability\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\' clause as above &amp; as such <strong>NO RETENTION</strong> or security money is to be deducted from the payment of any of our bills.</p>'),
(172, 2, 14, '14) DELIVERY:', '<p>A delivery schedule shall be worked out in consultation with your site-in-charge. However, earliest deliveries shall commence by twelve weeks or so.</p>'),
(173, 2, 15, '15) VALIDITY OF OFFER:', '<p>This offer is valid for acceptance within 10 days from date hereof &amp; is made subject to the procurement price of aluminium sections &amp; strikes &amp; other circumstances beyond our control.</p><p>The commercial aspects of this offer are based on the assumption that all deliveries, erection &amp; glazing of all windows &amp; doors shall be allowed to be completed within a maximum period of twelve months from the date of order.</p>'),
(174, 2, 16, '16) COMPLETION & HANDOVER:', '<p>The date of our bill for the completion of any of the windows / doors, shall be the date of handover of such units of windows &amp; doors to you.</p>'),
(175, 2, 17, '17) STATUTORY DEDUCTIONS FROM OUR BILLS:', '<p>You shall make statutory deductions i.e. TDS towards Income Tax from our bills.</p><p>If there be any other deduction/s which you propose to make for the compliance of any law or statute being in force as on date, please inform us at the time of placing the order.</p><p>In case any amount is to be deducted towards any \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'Contractor\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s Cess, liability the same shall be extra to your account.</p>'),
(176, 2, 18, 'IMPORTANT & SPECIAL SITE RELATED TERMS & CONDITIONS', '<p><strong>1) The actual fabrication measurement, i.e. only one size (both height &amp; width) for each type of window &amp; door shall be confirmed in consultation with your site-in-charge. All the windows / doors of each type shall be fabricated as per such \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'freezed\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\' sizes. Further, since the windows / doors shall be fully fabricated as per the \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'freezed\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\' sizes, alterations in the sizes of the windows doors are not possible. As such, any discrepancies in the masonry openings Adoors have to be corrected by you. It may be noted that our quotation is based on the above considerations.</strong></p><p><br></p><p>2) All masonry site preparation work sthall be done by you at your cost &amp; the openings shall be made available to us for easy insertion of the aluminium frame &amp; shall be true in line, horizontal in water-level &amp; vertical in plumb. Any gap filling between the aluminium frame &amp; masonry opening shall be filled up by mortar by you at your cost. In case of defects in site preparation, we we shall point out the same to you &amp; the same shall be rectified by you.</p><p><br></p><p><strong>3) We suggest that you make a 6 to 9 mm. thick Bead (Step-Sill) with plaster or any other on all the four sides of the window openings before the installation of the window frames. This will give a better finish &amp; prevent the ingress of water inside the rooms.</strong></p><p><br></p><p>4) If the outer masonry bead is made, sealant application is usually not required. As such our offer does not include the cost of providing &amp; application of any sealant between the frame &amp; masonry openings. However, if &amp; where required, the outer periphery of the outer-frame (upto a maximum gap 3 mm.) can be sealed with silicon sealant, at an extra cost, to be quoted separately.</p><p><br></p><p>5) The installation of the anodized or coated aluminium frames should be done after the plastering, POP, painting of the window openings to avoid splashing of incompatible building materials like lime, cement, paint, etc., on the finished windows.</p><p><br></p><p>6) The performance of the protection tape is limited to a maximum of about three months from application, &amp; even less in very adverse conditions of sun &amp; rain. As such, we shall remove the protection tape at the time of the erection of the windows/doors. You shall take necessary precautions to protect the windows / doors from damage due to the splashing of incompatible building materials like lime, cement, paint etc.</p><p><br></p><p>7) Free scaffolding as &amp; where required shall be provided to us at site.</p><p><br></p><p>8) Free electricity on each floor of the work area shall be provided to us at site.</p><p><br></p><p>9) You shall provide us a secure, bounded &amp; lockable space of about 1500 sft. (say one flat) for the setting up of our on-site assembly unit &amp; for the storage of our materials, tools &amp; tackles etc. Rermission for the staying of our workmen, overnight at site, shall also be granted. Free electricity for the operation of our machines &amp; tools &amp; fans &amp; lights shall also be provided.</p>'),
(177, 2, 19, 'OTHER TERMS & CONDITIONS', '<p>10) The rates as in our offer are based on the total quantity, type &amp; respective sizes of the types as given in the quotation &amp; relevant details. For any substantial change in quantity, type or sizes of the items, the rates as above shall be revised.</p><p><br></p><p>11) The prices mentioned in the enclosed schedule are ONLY for the particular sizes of windows as mentioned against each of the items.</p><p>The rates as given in the enclosed schedule are rates s of of each window or door. You shall be billed on the basis of the actual no. of windows / doors provided &amp; as such the average sft. rate of the window shall have no relevance at all.</p><p><br></p><p><strong>It may be noted that we procure all aluminium sections in optimum lengths to suit the sizes as in our quotation, so that there is minimum wastage. As such ho rebate in price shall be allowed for any decrease in the sizes of the windows / doors, where the actual fabrication measurement MAY be smaller than the size as shown in our quotation. It may be noted that the coast of any window / door does not increase or decrease in direct proportion to its area. Hence, for any change in the overall area of any window, the average sft. rate of the window / door shall have no relevance at all.</strong></p><p><br></p><p>12) This offer is based on the present prevailing prices of aluminium sections &amp; glass &amp; any increase in the  procurement price of these items shall be extra to your account, at actuals.</p><p><br></p><p>13) General cleaning &amp; removal of gum tapes/after installation is not in our scope of work.</p><p><br></p><p>14) Any cost incurred for the safe keeping of the materials at site &amp; replacement cost of shortage/damage/breakage of materials at site shall be borne by you.</p><p><br></p><p>15) All \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'Goods/Materials\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\' delivered at your site by us, must be acknowledged &amp; received by you on our Challans.</p><p><br></p><p>16) Expenses towards any chanda, protection money &amp; or any local interference, whatsoever, shall be settled &amp;   borne by you.</p>'),
(178, 4, 1, '1) TYPE OF WINDOWS & DOORS:', '<p>The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.</p>'),
(179, 4, 2, '2) SECTIONS:', '<p>All aluminium sections shall be of \\\'CENTURY\\\' or \\\'ALUPURE make, depending upon the choice of materials.</p>'),
(180, 4, 3, '3) POWDER COATING:', '<ul><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All the visible portions of the sections shall be<strong> POWDER COATED to AKZONOBEL - 15 YEARS WARRANTY STANDARD APPROVED COLOUR.</strong></li><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All the sections shall be protected with special protection tape.</li></ul>'),
(181, 4, 4, '4) GLASS:', '<ul><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All glass shall be CLEAR TOUGHENED GLASS of thickness specified against each item in the price schedule. A shall be of reputed make like St.Gobain, Asahi etc.</li></ul>'),
(182, 4, 5, '5) HARDWARE:', '<ul><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All the windows &amp; doors shall be provided with standard hardware, depending upon the category of the item selected.</li><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span><strong>NO KEY LOCK</strong> shall be provided in any of the windows or doors.</li><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>Special weather piles shall be provided in frame grooves of all the windows &amp; doors.</li><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>EPDM rubber glazing gaskets shall only be used.</li><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All the window frames shall be protected with special surface protection tape.</li><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All fasteners shall be of M.S.</li><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>All wall mounting screws shall be of M.S. wall-plug fasteners.</li></ul>'),
(183, 4, 6, '6) WORKMANSHIP:', '<p><strong>The windows shall be fabricated &amp; installed as per Good &amp; Established Engineering Practice.</strong></p>'),
(184, 4, 7, '7) DEFECT LIABILITY:', '<p>Our liability shall be limited to the repair or replacement, free of cost of any part (excluding glass) or component supplied or erected by us found to be defective, under normal usage within twelve months of completion or eighteen months of delivery, whichever is earlier.</p><p>The date of our bill for the completion of any of the windows/doors, shall be the date of handover of such units of</p><p>windows &amp; doors to you.</p><p><br></p><p>We shall not be liable for any incidental or consequential damage or loss in whatsoever form to any party.</p><p><br></p><p>All repairs or replacement of any materials damaged by any other agency shall be chargeable.</p>'),
(185, 4, 8, '8) MAINTENANCE:', '<p>It is advised to conduct a maintenance &amp; check-up program of the aluminium windows &amp; doors at least once in a year. This may be taken up by us at extra cost.</p>'),
(186, 4, 9, '9) PRICE:', '<p><strong>As detailed in the Price Schedule.</strong></p><p>The rates are based on the present prevailing prices of aluminium sections &amp; glass. Any change in the rates of aluminium sections &amp; glass shall be applicable till the receipt of the order and advance.</p>'),
(187, 4, 10, '10) TAXES:', '<ul><li><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span><strong>GST Extra @ 18% as shown in the price schedule shall be charged in every bill raised by us.</strong></li></ul><p><em>              Any changes/additions in the Tax laws, as applicable, will be incorporated.</em></p>'),
(188, 4, 11, '11) BILLING', '<p>The rates for the items as given in the Price Schedule are composite rates for both materials &amp; labour. The work shall be \\\'complete\\\' only upon the successful installation of the windows &amp; doors. However, for the purposes of interim payments only, against the progress of work, the running bills shall be raised as under:</p><p><br></p><p>Upon the delivery of outer frame materials     : 35% of order value</p><p>Upon the delivery of shutter materials            : 35% of order value</p><p>Upon the delivery of glass                              : 15% of order value</p><p>Upon the installation of the frames:                :10% of order value</p><p>Upon the completion of the work                    :05% of order value</p>'),
(189, 4, 12, '12) ADVANCE & PROGRESS PAYMENTS:', '<p>50% of the order Value, inclusive of GST shall be required as Mobilization advance with order.</p><p>Such advance shall be recovered by you by deducting at the rate of 50% from each of our running bills as detailed above.</p><p>All payments shall be inclusive of GST as in order value.</p>'),
(190, 4, 13, '13) RETENTION MONEY', '<p>All the items are covered for materials &amp; workmanship, as explained under the \\\'Defect Liability\\\' clause as above &amp; as such <strong>NO RETENTION</strong> or security money is to be deducted from the payment of any of our bills.</p>'),
(191, 4, 14, '14) DELIVERY:', '<p>A delivery schedule shall be worked out in consultation with your site-in-charge. However, earliest deliveries shall commence by twelve weeks or so.</p>'),
(192, 4, 15, '15) VALIDITY OF OFFER:', '<p>This offer is valid for acceptance within 10 days from date hereof &amp; is made subject to the procurement price of aluminium sections &amp; strikes &amp; other circumstances beyond our control.</p><p>The commercial aspects of this offer are based on the assumption that all deliveries, erection &amp; glazing of all windows &amp; doors shall be allowed to be completed within a maximum period of twelve months from the date of order.</p>'),
(193, 4, 16, '16) COMPLETION & HANDOVER:', '<p>The date of our bill for the completion of any of the windows / doors, shall be the date of handover of such units of windows &amp; doors to you.</p>'),
(194, 4, 17, '17) STATUTORY DEDUCTIONS FROM OUR BILLS:', '<p>You shall make statutory deductions i.e. TDS towards Income Tax from our bills.</p><p>If there be any other deduction/s which you propose to make for the compliance of any law or statute being in force as on date, please inform us at the time of placing the order.</p><p>In case any amount is to be deducted towards any \\\'Contractor\\\'s Cess, liability the same shall be extra to your account.</p>'),
(195, 4, 18, 'IMPORTANT & SPECIAL SITE RELATED TERMS & CONDITIONS', '<p><strong>1) The actual fabrication measurement, i.e. only one size (both height &amp; width) for each type of window &amp; door shall be confirmed in consultation with your site-in-charge. All the windows / doors of each type shall be fabricated as per such \\\'freezed\\\' sizes. Further, since the windows / doors shall be fully fabricated as per the \\\'freezed\\\' sizes, alterations in the sizes of the windows doors are not possible. As such, any discrepancies in the masonry openings Adoors have to be corrected by you. It may be noted that our quotation is based on the above considerations.</strong></p><p><br></p><p>2) All masonry site preparation work sthall be done by you at your cost &amp; the openings shall be made available to us for easy insertion of the aluminium frame &amp; shall be true in line, horizontal in water-level &amp; vertical in plumb. Any gap filling between the aluminium frame &amp; masonry opening shall be filled up by mortar by you at your cost. In case of defects in site preparation, we we shall point out the same to you &amp; the same shall be rectified by you.</p><p><br></p><p><strong>3) We suggest that you make a 6 to 9 mm. thick Bead (Step-Sill) with plaster or any other on all the four sides of the window openings before the installation of the window frames. This will give a better finish &amp; prevent the ingress of water inside the rooms.</strong></p><p><br></p><p>4) If the outer masonry bead is made, sealant application is usually not required. As such our offer does not include the cost of providing &amp; application of any sealant between the frame &amp; masonry openings. However, if &amp; where required, the outer periphery of the outer-frame (upto a maximum gap 3 mm.) can be sealed with silicon sealant, at an extra cost, to be quoted separately.</p><p><br></p><p>5) The installation of the anodized or coated aluminium frames should be done after the plastering, POP, painting of the window openings to avoid splashing of incompatible building materials like lime, cement, paint, etc., on the finished windows.</p><p><br></p><p>6) The performance of the protection tape is limited to a maximum of about three months from application, &amp; even less in very adverse conditions of sun &amp; rain. As such, we shall remove the protection tape at the time of the erection of the windows/doors. You shall take necessary precautions to protect the windows / doors from damage due to the splashing of incompatible building materials like lime, cement, paint etc.</p><p><br></p><p>7) Free scaffolding as &amp; where required shall be provided to us at site.</p><p><br></p><p>8) Free electricity on each floor of the work area shall be provided to us at site.</p><p><br></p><p>9) You shall provide us a secure, bounded &amp; lockable space of about 1500 sft. (say one flat) for the setting up of our on-site assembly unit &amp; for the storage of our materials, tools &amp; tackles etc. Rermission for the staying of our workmen, overnight at site, shall also be granted. Free electricity for the operation of our machines &amp; tools &amp; fans &amp; lights shall also be provided.</p>'),
(196, 4, 19, 'OTHER TERMS & CONDITIONS', '<p>10) The rates as in our offer are based on the total quantity, type &amp; respective sizes of the types as given in the quotation &amp; relevant details. For any substantial change in quantity, type or sizes of the items, the rates as above shall be revised.</p><p><br></p><p>11) The prices mentioned in the enclosed schedule are ONLY for the particular sizes of windows as mentioned against each of the items.</p><p>The rates as given in the enclosed schedule are rates s of of each window or door. You shall be billed on the basis of the actual no. of windows / doors provided &amp; as such the average sft. rate of the window shall have no relevance at all.</p><p><br></p><p><strong>It may be noted that we procure all aluminium sections in optimum lengths to suit the sizes as in our quotation, so that there is minimum wastage. As such ho rebate in price shall be allowed for any decrease in the sizes of the windows / doors, where the actual fabrication measurement MAY be smaller than the size as shown in our quotation. It may be noted that the coast of any window / door does not increase or decrease in direct proportion to its area. Hence, for any change in the overall area of any window, the average sft. rate of the window / door shall have no relevance at all.</strong></p><p><br></p><p>12) This offer is based on the present prevailing prices of aluminium sections &amp; glass &amp; any increase in the  procurement price of these items shall be extra to your account, at actuals.</p><p><br></p><p>13) General cleaning &amp; removal of gum tapes/after installation is not in our scope of work.</p><p><br></p><p>14) Any cost incurred for the safe keeping of the materials at site &amp; replacement cost of shortage/damage/breakage of materials at site shall be borne by you.</p><p><br></p><p>15) All \\\'Goods/Materials\\\' delivered at your site by us, must be acknowledged &amp; received by you on our Challans.</p><p><br></p><p>16) Expenses towards any chanda, protection money &amp; or any local interference, whatsoever, shall be settled &amp;   borne by you.</p>');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_details`
--

CREATE TABLE `quotation_details` (
  `quotation_details_id` int(11) NOT NULL,
  `quotation_id` int(11) DEFAULT 0,
  `sl_no` varchar(20) DEFAULT NULL,
  `width` varchar(20) DEFAULT NULL,
  `height` varchar(20) DEFAULT NULL,
  `type` int(11) DEFAULT NULL,
  `location` text DEFAULT NULL,
  `section` text DEFAULT NULL,
  `in_fill_material` text DEFAULT NULL,
  `qty` varchar(20) DEFAULT NULL,
  `rate` varchar(20) DEFAULT NULL,
  `value` varchar(20) DEFAULT NULL,
  `total` varchar(20) DEFAULT NULL,
  `avg_sft` varchar(20) DEFAULT NULL,
  `alum_each_kg` varchar(20) DEFAULT NULL,
  `alum_total_kg` varchar(20) DEFAULT NULL,
  `extra` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_details`
--

INSERT INTO `quotation_details` (`quotation_details_id`, `quotation_id`, `sl_no`, `width`, `height`, `type`, `location`, `section`, `in_fill_material`, `qty`, `rate`, `value`, `total`, `avg_sft`, `alum_each_kg`, `alum_total_kg`, `extra`) VALUES
(9, 2, '1', '2700', '2450', 1, 'Hall', '', 'Aluminium Composite Panel (ACP)', '55', '10', '550', '3916', '0.14', '1.5', '82.5', ''),
(10, 2, '2', '1500', '1550', 1, 'Stairs', '', '8 MM. Thick Clear Float Toughened Glass', '66', '10', '660', '1651', '0.4', '1.2', '79.2', ''),
(13, 1, '1', '1500', '1550', 1, 'Stairs', '', '8 MM. Thick Clear Float Toughened Glass', '66', '10', '660', '1651.72', '0.4', '1.5', '99', ''),
(14, 1, '2', '1500', '900', 1, 'Stairs', '', '8 MM. Thick Clear Float Toughened Glass', '2', '10', '20', '29.063', '0.69', '1.1', '2.2', ''),
(15, 3, '1', '15000', '1800', 1, 'Basement', 'Aluminium Partition with Clear Glass', '6 MM. Frosted Glass', '20', '2563', '51260', '5812.506', '8.82', '25.636', '512.72', ''),
(16, 4, '1', '15000', '1800', 1, 'Stairs', 'Aluminium Partition with Clear Glass', '6 MM. Frosted Glass', '20', '2563', '51260', '5812', '8.82', '52.369', '1047.38', ''),
(24, 5, '1', '1222', '1800', 1, 'Bedroom', '', '8 MM. Thick Clear Float Toughened Glass', '10', '523', '5230', '236.763', '22.09', '10', '100', '');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_extra_charges_field`
--

CREATE TABLE `quotation_extra_charges_field` (
  `quotation_extra_charges_field_id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `charges_fields_name` varchar(100) NOT NULL,
  `type_add_subtract` varchar(10) NOT NULL,
  `additional_amount` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_extra_charges_field`
--

INSERT INTO `quotation_extra_charges_field` (`quotation_extra_charges_field_id`, `quotation_id`, `charges_fields_name`, `type_add_subtract`, `additional_amount`) VALUES
(5, 2, 'Extra Delivery Charges', '+', 6000.00),
(7, 1, 'Extra Delivery Charges', '+', 6000.00),
(8, 3, 'Extra Delivery Charges', '+', 1000.00),
(9, 3, 'Discount', '-', 1000.00),
(10, 4, 'Extra Delivery Charges', '+', 1000.00);

-- --------------------------------------------------------

--
-- Table structure for table `quotation_long_footer`
--

CREATE TABLE `quotation_long_footer` (
  `id` int(11) NOT NULL,
  `quotation_long_footer` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_long_footer`
--

INSERT INTO `quotation_long_footer` (`id`, `quotation_long_footer`) VALUES
(1, '<p><strong>We sincerely hope that you shall find our offer comprehensive &amp; competitive &amp; eagerly look forward for an opportunity to serve you.</strong></p><p><strong>Thanking you,</strong></p><p><strong>Tours truly,</strong></p><p><strong>(Prakash Goenka)</strong></p>');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_long_heading_master`
--

CREATE TABLE `quotation_long_heading_master` (
  `heading_id` int(11) NOT NULL,
  `heading_details` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_long_heading_master`
--

INSERT INTO `quotation_long_heading_master` (`heading_id`, `heading_details`) VALUES
(1, 'THE GENERAL SPECIFICATIONS, TERMS & ASSUMPTIONS ARE AS BELLOW :');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_long_important_note_master`
--

CREATE TABLE `quotation_long_important_note_master` (
  `id` int(11) NOT NULL,
  `note_details` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_long_important_note_master`
--

INSERT INTO `quotation_long_important_note_master` (`id`, `note_details`) VALUES
(1, '<p><strong>ALL POWDER COATED TO STANDARD COLOUR &amp; FINISH OF CHOICE.</strong></p>'),
(2, '<p><strong>ALL GLASS CONSIDERED AS 5 MM THICK CTG &amp; 6 MM THICK CTG AS INDICATED ABOVE.</strong></p>'),
(3, '<p><strong>TOILET AREAS TO HAVE 5 MM THICK FROSTED TOUGHENED GLASS.</strong></p>'),
(4, '<p><strong>NO GLASS CONSIDERED IN EXHAUST FAN OPENING OF TOILET WINDOWS/KITCHEN UTILITY DOORS.</strong></p>'),
(5, '<p><strong>SCAFFOLDING IF REQUIRED FOR CERTAIN WINDOW FIXING. THE SAME SHALL BE PROVIDED BY YOU AS &amp; WHEN REQUIRED.</strong></p>'),
(6, '<p><strong>ALL CASEMENT WINDOWS TO HAVE SINGLE POINT OR DOUBLE POINT LOCKING AS INDICATED IN THE ABOVE SCHEDULE.</strong></p>'),
(7, '<p><strong>TEMPLATES &amp; HEIGHT GUAGES SHALL BE PROVIDED BY US TO HELP IN THE PREPARATION OF THE SITE OPENINGS. THESE MUST BE USED &amp; ADHERED TO, TO FACILITATE FABRICATION IN UNIFORM MEASUREMENT.</strong></p>'),
(8, '<p><strong>TEMPLATES/GUAGES SHALL BE PROVIDED AT AN EXTRA COST.</strong></p>'),
(9, '<p><strong>THERE IS NO KEY LOCK IN ANY WINDOW/DOOR EXCEPT WS, WB &amp; W10.</strong></p>'),
(10, '<p><strong> ALL PAYMENT &amp; OTHER TERMS ETC. NEGOTIABLE.</strong></p>');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_long_sections`
--

CREATE TABLE `quotation_long_sections` (
  `id` int(11) NOT NULL,
  `para_heading` varchar(255) DEFAULT NULL,
  `para_details` longtext DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_long_sections`
--

INSERT INTO `quotation_long_sections` (`id`, `para_heading`, `para_details`) VALUES
(2, '1) TYPE OF WINDOWS & DOORS:', '<p>The windows / doors shall be casement / sliding type, conforming to the general elevations as shown in the relevant drawings &amp;  or as discussed, &amp; also described in the price schedule herewith.</p>'),
(3, '2) SECTIONS:', '<p>All aluminium sections shall be of \'CENTURY\' or \'ALUPURE make, depending upon the choice of materials.</p>'),
(4, '3) POWDER COATING:', '<ul><li><span class=\"ql-ui\" contenteditable=\"false\"></span>All the visible portions of the sections shall be<strong> POWDER COATED to AKZONOBEL - 15 YEARS WARRANTY STANDARD APPROVED COLOUR.</strong></li><li><span class=\"ql-ui\" contenteditable=\"false\"></span>All the sections shall be protected with special protection tape.</li></ul>'),
(5, '4) GLASS:', '<ul><li><span class=\"ql-ui\" contenteditable=\"false\"></span>All glass shall be CLEAR TOUGHENED GLASS of thickness specified against each item in the price schedule. A shall be of reputed make like St.Gobain, Asahi etc.</li></ul>'),
(6, '5) HARDWARE:', '<ul><li><span class=\"ql-ui\" contenteditable=\"false\"></span>All the windows &amp; doors shall be provided with standard hardware, depending upon the category of the item selected.</li><li><span class=\"ql-ui\" contenteditable=\"false\"></span><strong>NO KEY LOCK</strong> shall be provided in any of the windows or doors.</li><li><span class=\"ql-ui\" contenteditable=\"false\"></span>Special weather piles shall be provided in frame grooves of all the windows &amp; doors.</li><li><span class=\"ql-ui\" contenteditable=\"false\"></span>EPDM rubber glazing gaskets shall only be used.</li><li><span class=\"ql-ui\" contenteditable=\"false\"></span>All the window frames shall be protected with special surface protection tape.</li><li><span class=\"ql-ui\" contenteditable=\"false\"></span>All fasteners shall be of M.S.</li><li><span class=\"ql-ui\" contenteditable=\"false\"></span>All wall mounting screws shall be of M.S. wall-plug fasteners.</li></ul>'),
(7, '6) WORKMANSHIP:', '<p><strong>The windows shall be fabricated &amp; installed as per Good &amp; Established Engineering Practice.</strong></p>'),
(8, '7) DEFECT LIABILITY:', '<p>Our liability shall be limited to the repair or replacement, free of cost of any part (excluding glass) or component supplied or erected by us found to be defective, under normal usage within twelve months of completion or eighteen months of delivery, whichever is earlier.</p><p>The date of our bill for the completion of any of the windows/doors, shall be the date of handover of such units of</p><p>windows &amp; doors to you.</p><p><br></p><p>We shall not be liable for any incidental or consequential damage or loss in whatsoever form to any party.</p><p><br></p><p>All repairs or replacement of any materials damaged by any other agency shall be chargeable.</p>'),
(9, '8) MAINTENANCE:', '<p>It is advised to conduct a maintenance &amp; check-up program of the aluminium windows &amp; doors at least once in a year. This may be taken up by us at extra cost.</p>'),
(10, '9) PRICE:', '<p><strong>As detailed in the Price Schedule.</strong></p><p>The rates are based on the present prevailing prices of aluminium sections &amp; glass. Any change in the rates of aluminium sections &amp; glass shall be applicable till the receipt of the order and advance.</p>'),
(11, '10) TAXES:', '<ul><li><span class=\"ql-ui\" contenteditable=\"false\"></span><strong>GST Extra @ 18% as shown in the price schedule shall be charged in every bill raised by us.</strong></li></ul><p><em>              Any changes/additions in the Tax laws, as applicable, will be incorporated.</em></p>'),
(12, '11) BILLING', '<p>The rates for the items as given in the Price Schedule are composite rates for both materials &amp; labour. The work shall be \'complete\' only upon the successful installation of the windows &amp; doors. However, for the purposes of interim payments only, against the progress of work, the running bills shall be raised as under:</p><p><br></p><p>Upon the delivery of outer frame materials     : 35% of order value</p><p>Upon the delivery of shutter materials            : 35% of order value</p><p>Upon the delivery of glass                              : 15% of order value</p><p>Upon the installation of the frames:                :10% of order value</p><p>Upon the completion of the work                    :05% of order value</p>'),
(13, '12) ADVANCE &amp; PROGRESS PAYMENTS:', '<p>50% of the order Value, inclusive of GST shall be required as Mobilization advance with order.</p><p>Such advance shall be recovered by you by deducting at the rate of 50% from each of our running bills as detailed above.</p><p>All payments shall be inclusive of GST as in order value.</p>'),
(14, '13) RETENTION MONEY', '<p>All the items are covered for materials &amp; workmanship, as explained under the \'Defect Liability\' clause as above &amp; as such <strong>NO RETENTION</strong> or security money is to be deducted from the payment of any of our bills.</p>'),
(15, '14) DELIVERY:', '<p>A delivery schedule shall be worked out in consultation with your site-in-charge. However, earliest deliveries shall commence by twelve weeks or so.</p>'),
(16, '15) VALIDITY OF OFFER:', '<p>This offer is valid for acceptance within 10 days from date hereof &amp; is made subject to the procurement price of aluminium sections &amp; strikes &amp; other circumstances beyond our control.</p><p>The commercial aspects of this offer are based on the assumption that all deliveries, erection &amp; glazing of all windows &amp; doors shall be allowed to be completed within a maximum period of twelve months from the date of order.</p>'),
(17, '16) COMPLETION &amp; HANDOVER:', '<p>The date of our bill for the completion of any of the windows / doors, shall be the date of handover of such units of windows &amp; doors to you.</p>'),
(18, '17) STATUTORY DEDUCTIONS FROM OUR BILLS:', '<p>You shall make statutory deductions i.e. TDS towards Income Tax from our bills.</p><p>If there be any other deduction/s which you propose to make for the compliance of any law or statute being in force as on date, please inform us at the time of placing the order.</p><p>In case any amount is to be deducted towards any \'Contractor\'s Cess, liability the same shall be extra to your account.</p>'),
(19, 'IMPORTANT &amp;amp; SPECIAL SITE RELATED TERMS &amp;amp; CONDITIONS', '<p><strong>1) The actual fabrication measurement, i.e. only one size (both height &amp; width) for each type of window &amp; door shall be confirmed in consultation with your site-in-charge. All the windows / doors of each type shall be fabricated as per such \'freezed\' sizes. Further, since the windows / doors shall be fully fabricated as per the \'freezed\' sizes, alterations in the sizes of the windows doors are not possible. As such, any discrepancies in the masonry openings Adoors have to be corrected by you. It may be noted that our quotation is based on the above considerations.</strong></p><p><br></p><p>2) All masonry site preparation work sthall be done by you at your cost &amp; the openings shall be made available to us for easy insertion of the aluminium frame &amp; shall be true in line, horizontal in water-level &amp; vertical in plumb. Any gap filling between the aluminium frame &amp; masonry opening shall be filled up by mortar by you at your cost. In case of defects in site preparation, we we shall point out the same to you &amp; the same shall be rectified by you.</p><p><br></p><p><strong>3) We suggest that you make a 6 to 9 mm. thick Bead (Step-Sill) with plaster or any other on all the four sides of the window openings before the installation of the window frames. This will give a better finish &amp; prevent the ingress of water inside the rooms.</strong></p><p><br></p><p>4) If the outer masonry bead is made, sealant application is usually not required. As such our offer does not include the cost of providing &amp; application of any sealant between the frame &amp; masonry openings. However, if &amp; where required, the outer periphery of the outer-frame (upto a maximum gap 3 mm.) can be sealed with silicon sealant, at an extra cost, to be quoted separately.</p><p><br></p><p>5) The installation of the anodized or coated aluminium frames should be done after the plastering, POP, painting of the window openings to avoid splashing of incompatible building materials like lime, cement, paint, etc., on the finished windows.</p><p><br></p><p>6) The performance of the protection tape is limited to a maximum of about three months from application, &amp; even less in very adverse conditions of sun &amp; rain. As such, we shall remove the protection tape at the time of the erection of the windows/doors. You shall take necessary precautions to protect the windows / doors from damage due to the splashing of incompatible building materials like lime, cement, paint etc.</p><p><br></p><p>7) Free scaffolding as &amp; where required shall be provided to us at site.</p><p><br></p><p>8) Free electricity on each floor of the work area shall be provided to us at site.</p><p><br></p><p>9) You shall provide us a secure, bounded &amp; lockable space of about 1500 sft. (say one flat) for the setting up of our on-site assembly unit &amp; for the storage of our materials, tools &amp; tackles etc. Rermission for the staying of our workmen, overnight at site, shall also be granted. Free electricity for the operation of our machines &amp; tools &amp; fans &amp; lights shall also be provided.</p>'),
(20, 'OTHER TERMS &amp; CONDITIONS', '<p>10) The rates as in our offer are based on the total quantity, type &amp; respective sizes of the types as given in the quotation &amp; relevant details. For any substantial change in quantity, type or sizes of the items, the rates as above shall be revised.</p><p><br></p><p>11) The prices mentioned in the enclosed schedule are ONLY for the particular sizes of windows as mentioned against each of the items.</p><p>The rates as given in the enclosed schedule are rates s of of each window or door. You shall be billed on the basis of the actual no. of windows / doors provided &amp; as such the average sft. rate of the window shall have no relevance at all.</p><p><br></p><p><strong>It may be noted that we procure all aluminium sections in optimum lengths to suit the sizes as in our quotation, so that there is minimum wastage. As such ho rebate in price shall be allowed for any decrease in the sizes of the windows / doors, where the actual fabrication measurement MAY be smaller than the size as shown in our quotation. It may be noted that the coast of any window / door does not increase or decrease in direct proportion to its area. Hence, for any change in the overall area of any window, the average sft. rate of the window / door shall have no relevance at all.</strong></p><p><br></p><p>12) This offer is based on the present prevailing prices of aluminium sections &amp; glass &amp; any increase in the  procurement price of these items shall be extra to your account, at actuals.</p><p><br></p><p>13) General cleaning &amp; removal of gum tapes/after installation is not in our scope of work.</p><p><br></p><p>14) Any cost incurred for the safe keeping of the materials at site &amp; replacement cost of shortage/damage/breakage of materials at site shall be borne by you.</p><p><br></p><p>15) All \'Goods/Materials\' delivered at your site by us, must be acknowledged &amp; received by you on our Challans.</p><p><br></p><p>16) Expenses towards any chanda, protection money &amp; or any local interference, whatsoever, shall be settled &amp;   borne by you.</p>');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_master`
--

CREATE TABLE `quotation_master` (
  `quotation_id` int(11) NOT NULL,
  `quotation_type` varchar(10) NOT NULL,
  `heading_details` text DEFAULT NULL,
  `quotation_date` date DEFAULT NULL,
  `quotation_no` varchar(50) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `site_id` int(11) DEFAULT NULL,
  `window_category` varchar(200) NOT NULL,
  `header_remarks` text DEFAULT NULL,
  `print_header_text` varchar(100) DEFAULT NULL,
  `total_value` decimal(14,2) DEFAULT NULL,
  `total_sft` decimal(14,2) NOT NULL,
  `total_alum_each` decimal(14,2) NOT NULL,
  `total_alum` decimal(14,2) NOT NULL,
  `gst_percent` decimal(10,0) NOT NULL,
  `grand_total_amount` decimal(14,2) NOT NULL,
  `remarks` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_master`
--

INSERT INTO `quotation_master` (`quotation_id`, `quotation_type`, `heading_details`, `quotation_date`, `quotation_no`, `client_id`, `site_id`, `window_category`, `header_remarks`, `print_header_text`, `total_value`, `total_sft`, `total_alum_each`, `total_alum`, `gst_percent`, `grand_total_amount`, `remarks`) VALUES
(1, 'SHORT', '<p>Execution of Works Contract for the providing &amp; fixing at site of SHOWLITE® ALUMINIUM WINDOWS etc. all made from extruded sections POWDER COATED to approved colour &amp; finish and complete with all accessories, as &amp; where necessary &amp; all GLASS, as indicated. </p>', '2026-09-08', 'QUO/26-27/001', 1, 1, 'FIXED WINDOWS', '', NULL, 680.00, 1680.78, 2.60, 101.20, 18, 7882.40, 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Odio officiis labore totam, nobis sint fugit accusamus commodi, soluta dignissimos sunt odit. Placeat minus voluptate libero ratione illo dicta repellat eaque.'),
(2, 'LONG', 'THE GENERAL SPECIFICATIONS, TERMS &amp; ASSUMPTIONS ARE AS BELLOW :', '2026-09-09', 'QUO/26-27/002', 1, 1, 'FIXED WINDOWS', '', NULL, 1210.00, 5567.00, 2.70, 161.70, 18, 8507.80, 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Odio officiis labore totam, nobis sint fugit accusamus commodi, soluta dignissimos sunt odit. Placeat minus voluptate libero ratione illo dicta repellat eaque.'),
(3, 'SHORT', '<p><span class=\\\"ql-font-monospace\\\">Execution of Works Contract for the providing &amp; fixing at site of SHOWLITE® ALUMINIUM WINDOWS etc. all made from extruded sections POWDER COATED to approved colour &amp; finish and complete with all </span><strong class=\\\"ql-font-monospace\\\">accessories</strong><span class=\\\"ql-font-monospace\\\">, as &amp; where necessary &amp; all GLASS, as </span>indicated<span class=\\\"ql-font-monospace\\\">. </span>25cm <a href=\\\"https://www.sbdschess.in/showlite/create_quotation.php\\\" target=\\\"_blank\\\">https://www.sbdschess.in/showlite/create_quotation.php</a></p>', '2026-09-17', 'QUO/26-27/003', 1, 1, 'FIXED WINDOWS', 'uuiui', NULL, 51260.00, 5812.51, 25.64, 512.72, 18, 60487.00, 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Odio officiis labore totam, nobis sint fugit accusamus commodi, soluta dignissimos sunt odit. Placeat minus voluptate libero ratione illo dicta repellat eaque.'),
(4, 'LONG', 'THE GENERAL SPECIFICATIONS, TERMS &amp; ASSUMPTIONS ARE AS BELLOW :', '2026-09-17', 'QUO/26-27/004', 1, 1, 'FIXED WINDOWS', 'kjkj', NULL, 51260.00, 5812.51, 52.37, 1047.38, 18, 61666.80, 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Odio officiis labore totam, nobis sint fugit accusamus commodi, soluta dignissimos sunt odit. Placeat minus voluptate libero ratione illo dicta repellat eaque.'),
(5, 'SHORT', '<p>Execution of Works Contract for the providing &amp; fixing at site of SHOWLITE® ALUMINIUM WINDOWS etc. all made from extruded sections POWDER COATED to approved colour &amp; finish and complete with all accessories, as &amp; where necessary &amp; all GLASS, as indicated. </p>', '2026-09-29', 'QUO/26-27/005', 1, 1, 'FIXED WINDOWS', '', '<h1><strong style=\"color: rgb(136, 136, 136);\">123456789012345678901234567890123456789012345678</str', 5230.00, 236.76, 10.00, 100.00, 0, 5230.00, 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Odio officiis labore totam, nobis sint fugit accusamus commodi, soluta dignissimos sunt odit. Placeat minus voluptate libero ratione illo dicta repellat eaque.');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_msg_master`
--

CREATE TABLE `quotation_msg_master` (
  `id` int(11) NOT NULL,
  `qtn_msg` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_msg_master`
--

INSERT INTO `quotation_msg_master` (`id`, `qtn_msg`) VALUES
(1, '<p>Execution of Works Contract for the providing &amp; fixing at site of SHOWLITE® ALUMINIUM WINDOWS etc. all made from extruded sections POWDER COATED to approved colour &amp; finish and complete with all accessories, as &amp; where necessary &amp; all GLASS, as indicated. </p>'),
(10, '<ul><li><span class=\"ql-ui\" contenteditable=\"false\"></span>Ensure the table shows \"<strong style=\"font-size: 16px;\">Execution</strong>\" in <strong style=\"font-size: 18px;\">16px</strong>, \"Contract\" in <strong style=\"font-size: 14px;\">bold</strong><span style=\"font-size: 14px;\"> </span>and 18px, and \"providing\" in <em>italic</em> and 20px.</li></ul>');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_notes_master`
--

CREATE TABLE `quotation_notes_master` (
  `id` int(11) NOT NULL,
  `note_msg` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_notes_master`
--

INSERT INTO `quotation_notes_master` (`id`, `note_msg`) VALUES
(1, '<ol><li data-list=\"ordered\"><span class=\"ql-ui\" contenteditable=\"false\"></span>As discussed with the site-in-charge, Mr. Aditya Modi, we shall freeze a single overall size for the 66 nos. of windows &amp; accordingly provide a template to you. All the site openings shall be prepared you by using such template. For good fitting it is very important that the openings are in smooth finish &amp; in water-level, plumb line &amp; corners at right angles.</li><li data-list=\"ordered\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\">Lorem Ipsum</strong><span style=\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\'s standard dummy text ever since 1966.</span></li><li data-list=\"ordered\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\">Lorem Ipsum</strong><span style=\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\'s standard dummy text ever since 1966.</span></li><li data-list=\"ordered\"><span class=\"ql-ui\" contenteditable=\"false\"></span><strong style=\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\">Lorem Ipsum</strong><span style=\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\'s standard dummy text ever since 1966.</span></li></ol>'),
(2, '<ul><li><span class=\"ql-ui\" contenteditable=\"false\"></span>Scaffolding, if required, shall be provided by you.</li></ul>'),
(3, '<ul><li><span class=\"ql-ui\" contenteditable=\"false\"></span>Gaps arising due to the non-alignment of the civil works in the periphery of the windows shall be filled by you at your cost</li></ul>'),
(4, '<ul><li><span class=\"ql-ui\" contenteditable=\"false\"></span>Sealant shall be applied as practical &amp; required. Max. Gap filling for sealant application shall be 3 mm., after masonry filling.</li></ul>'),
(5, '<ul><li><span class=\"ql-ui\" contenteditable=\"false\"></span>Free electricity, storage space, &amp; standard site facilities etc. shall be provided by you.</li></ul>'),
(6, '<ul><li><span class=\"ql-ui\" contenteditable=\"false\"></span>All materials delivered at site shall be received by you under our challans &amp; the safety &amp; security of such materials shall be your responsibility</li></ul>');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_note_details`
--

CREATE TABLE `quotation_note_details` (
  `quotation_note_details_id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `note_details` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_note_details`
--

INSERT INTO `quotation_note_details` (`quotation_note_details_id`, `quotation_id`, `note_details`) VALUES
(5, 2, '<ol><li data-list=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\"><span class=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"ql-ui\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" contenteditable=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"false\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\"></span>As discussed with the site-in-charge, Mr. Aditya Modi, we shall freeze a single overall size for the 66 nos. of windows & accordingly provide a template to you. All the site openings shall be prepared you by using such template. For good fitting it is very important that the openings are in smooth finish & in water-level, plumb line & corners at right angles.</li><li data-list=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\"><span class=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"ql-ui\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" contenteditable=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"false\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\"></span><strong style=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"background-color:\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255);=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" font-size:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 14px;=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" color:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\">Lorem Ipsum</strong><span style=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"background-color:\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255);=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" font-size:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 14px;=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" color:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</span></li><li data-list=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\"><span class=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"ql-ui\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" contenteditable=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"false\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\"></span><strong style=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"background-color:\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255);=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" font-size:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 14px;=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" color:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\">Lorem Ipsum</strong><span style=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"background-color:\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255);=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" font-size:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 14px;=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" color:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</span></li><li data-list=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\"><span class=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"ql-ui\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" contenteditable=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"false\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\"></span><strong style=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"background-color:\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255);=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" font-size:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 14px;=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" color:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\">Lorem Ipsum</strong><span style=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"background-color:\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 255);=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" font-size:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 14px;=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" color:=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" rgb(0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0,=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\\\\\\\\\"\\\\\\\"\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</span></li></ol>'),
(7, 1, '<ol><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;ordered\\\\\\\\&quot;\\\\&quot;\\\"><span class=\\\"\\\\&quot;\\\\\\\\&quot;ql-ui\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;false\\\\\\\\&quot;\\\\&quot;\\\"></span>As discussed with the site-in-charge, Mr. Aditya Modi, we shall freeze a single overall size for the 66 nos. of windows &amp; accordingly provide a template to you. All the site openings shall be prepared you by using such template. For good fitting it is very important that the openings are in smooth finish &amp; in water-level, plumb line &amp; corners at right angles.</li><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;ordered\\\\\\\\&quot;\\\\&quot;\\\"><span class=\\\"\\\\&quot;\\\\\\\\&quot;ql-ui\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;false\\\\\\\\&quot;\\\\&quot;\\\"></span><strong style=\\\"\\\\&quot;\\\\\\\\&quot;background-color:\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\&quot;\\\">Lorem Ipsum</strong><span style=\\\"\\\\&quot;\\\\\\\\&quot;background-color:\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\&quot;\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</span></li><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;ordered\\\\\\\\&quot;\\\\&quot;\\\"><span class=\\\"\\\\&quot;\\\\\\\\&quot;ql-ui\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;false\\\\\\\\&quot;\\\\&quot;\\\"></span><strong style=\\\"\\\\&quot;\\\\\\\\&quot;background-color:\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\&quot;\\\">Lorem Ipsum</strong><span style=\\\"\\\\&quot;\\\\\\\\&quot;background-color:\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\&quot;\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</span></li><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;ordered\\\\\\\\&quot;\\\\&quot;\\\"><span class=\\\"\\\\&quot;\\\\\\\\&quot;ql-ui\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;false\\\\\\\\&quot;\\\\&quot;\\\"></span><strong style=\\\"\\\\&quot;\\\\\\\\&quot;background-color:\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\&quot;\\\">Lorem Ipsum</strong><span style=\\\"\\\\&quot;\\\\\\\\&quot;background-color:\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\&quot;\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</span></li></ol>'),
(8, 3, '<ol><li data-list=\\\"ordered\\\"><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>As discussed with the site-in-charge, Mr. Aditya Modi, we shall freeze a single overall size for the 66 nos. of windows &amp; accordingly provide a template to you. All the site openings shall be prepared you by using such template. For good fitting it is very important that the openings are in smooth finish &amp; in water-level, plumb line &amp; corners at right angles.</li><li data-list=\\\"ordered\\\"><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span><strong style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">Lorem Ipsum</strong><span style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\'s standard dummy text ever since 1966.</span></li><li data-list=\\\"ordered\\\"><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span><strong style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">Lorem Ipsum</strong><span style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\'s standard dummy text ever since 1966.</span></li><li data-list=\\\"ordered\\\"><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span><strong style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">Lorem Ipsum</strong><span style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\'s standard dummy text ever since 1966.</span></li></ol>'),
(9, 4, '<ol><li data-list=\\\"ordered\\\"><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span>As discussed with the site-in-charge, Mr. Aditya Modi, we shall freeze a single overall size for the 66 nos. of windows & accordingly provide a template to you. All the site openings shall be prepared you by using such template. For good fitting it is very important that the openings are in smooth finish & in water-level, plumb line & corners at right angles.</li><li data-list=\\\"ordered\\\"><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span><strong style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">Lorem Ipsum</strong><span style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\'s standard dummy text ever since 1966.</span></li><li data-list=\\\"ordered\\\"><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span><strong style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">Lorem Ipsum</strong><span style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\'s standard dummy text ever since 1966.</span></li><li data-list=\\\"ordered\\\"><span class=\\\"ql-ui\\\" contenteditable=\\\"false\\\"></span><strong style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">Lorem Ipsum</strong><span style=\\\"background-color: rgb(255, 255, 255); font-size: 14px; color: rgb(0, 0, 0);\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\'s standard dummy text ever since 1966.</span></li></ol>');
INSERT INTO `quotation_note_details` (`quotation_note_details_id`, `quotation_id`, `note_details`) VALUES
(17, 5, '<ol><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span>As discussed with the site-in-charge, Mr. Aditya Modi, we shall freeze a single overall size for the 66 nos. of windows &amp; accordingly provide a template to you. All the site openings shall be prepared you by using such template. For good fitting it is very important that the openings are in smooth finish &amp; in water-level, plumb line &amp; corners at right angles.</li><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span><strong style=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;background-color:\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\">Lorem Ipsum</strong><span style=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;background-color:\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</span></li><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"><span class=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;ql-ui\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" contenteditable=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;false\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"></span><strong style=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;background-color:\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\">Lorem Ipsum</strong><span style=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;background-color:\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\">&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</span></li><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"><strong style=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;background-color:\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" rgb(255,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 255,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 255);=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" font-size:=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 14px;=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" color:=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" rgb(0,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 0,=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\" 0);\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\"=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\">Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\">As discussed with the site-in-charge, Mr. Aditya Modi, we shall freeze a single overall size for the 66 nos. of windows &amp; accordingly provide a template to you. All the site openings shall be prepared you by using such template. For good fitting it is very important that the openings are in smooth finish &amp; in water-level, plumb line &amp; corners at right angles.</li><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li data-list=\\\"\\\\&quot;\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;ordered\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\&quot;\\\\\\\\\\\\\\\\&quot;\\\\\\\\&quot;\\\\&quot;\\\"><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li>As discussed with the site-in-charge, Mr. Aditya Modi, we shall freeze a single overall size for the 66 nos. of windows &amp; accordingly provide a template to you. All the site openings shall be prepared you by using such template. For good fitting it is very important that the openings are in smooth finish &amp; in water-level, plumb line &amp; corners at right angles.</li><li><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li>As discussed with the site-in-charge, Mr. Aditya Modi, we shall freeze a single overall size for the 66 nos. of windows &amp; accordingly provide a template to you. All the site openings shall be prepared you by using such template. For good fitting it is very important that the openings are in smooth finish &amp; in water-level, plumb line &amp; corners at right angles.</li><li><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li>As discussed with the site-in-charge, Mr. Aditya Modi, we shall freeze a single overall size for the 66 nos. of windows &amp; accordingly provide a template to you. All the site openings shall be prepared you by using such template. For good fitting it is very important that the openings are in smooth finish &amp; in water-level, plumb line &amp; corners at right angles.</li><li><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li><strong>Lorem Ipsum</strong>&nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\'s standard dummy text ever since 1966.</li><li><br></li></ol>');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_remarks_master`
--

CREATE TABLE `quotation_remarks_master` (
  `id` int(11) NOT NULL,
  `remarks` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_remarks_master`
--

INSERT INTO `quotation_remarks_master` (`id`, `remarks`) VALUES
(1, 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Odio officiis labore totam, nobis sint fugit accusamus commodi, soluta dignissimos sunt odit. Placeat minus voluptate libero ratione illo dicta repellat eaque.');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_site_master`
--

CREATE TABLE `quotation_site_master` (
  `site_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `site_name` varchar(100) DEFAULT NULL,
  `site_address_line1` varchar(255) DEFAULT NULL,
  `site_address_line2` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_site_master`
--

INSERT INTO `quotation_site_master` (`site_id`, `client_id`, `site_name`, `site_address_line1`, `site_address_line2`) VALUES
(1, 1, 'BARASAT SKC OFFICE', '21/2 K.B. Bose Road, Chapadali, Barasat, North 24 Parganas, West Bengal, 700124', '');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_table_below_fields_master`
--

CREATE TABLE `quotation_table_below_fields_master` (
  `id` int(11) NOT NULL,
  `below_fields_name` varchar(50) DEFAULT NULL,
  `type_add_subtract` varchar(50) DEFAULT NULL,
  `database_column_name` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_table_below_fields_master`
--

INSERT INTO `quotation_table_below_fields_master` (`id`, `below_fields_name`, `type_add_subtract`, `database_column_name`) VALUES
(2, 'Extra Delivery Charges', '+', 'extra_delivery_charges'),
(3, 'Discount', '-', 'discount');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_table_fields_master`
--

CREATE TABLE `quotation_table_fields_master` (
  `id` int(11) NOT NULL,
  `field_no` int(11) NOT NULL DEFAULT 0,
  `field_name` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_table_fields_master`
--

INSERT INTO `quotation_table_fields_master` (`id`, `field_no`, `field_name`) VALUES
(15, 1, 'SL. No.'),
(16, 2, 'WIDTH (MM)'),
(17, 3, 'HEIGHT (MM)'),
(18, 4, 'TYPE'),
(19, 5, 'LOCATION'),
(20, 6, 'SECTION'),
(21, 7, 'IN FILL MATERIAL'),
(22, 8, 'QTY'),
(23, 9, 'RATE'),
(24, 10, 'VALUE'),
(25, 11, 'TOTAL (sqft)'),
(26, 12, 'AVG (sqft) Rate'),
(27, 13, 'ALUM EACH'),
(28, 14, 'ALUM TOTAL'),
(29, 15, 'EXTRA');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_table_in_fill_material_master`
--

CREATE TABLE `quotation_table_in_fill_material_master` (
  `id` int(11) NOT NULL,
  `in_fill_material_name` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_table_in_fill_material_master`
--

INSERT INTO `quotation_table_in_fill_material_master` (`id`, `in_fill_material_name`) VALUES
(1, '8 MM. Thick Clear Float Toughened Glass'),
(2, '6 MM. Frosted Glass'),
(3, '5 MM. Reflective Glass - Blue'),
(4, '8 MM. Saint-Gobain Bronze Toughened Glass'),
(5, '12 MM. Laminated Safety Glass'),
(6, '6 MM. Tinted Green Glass'),
(7, '10 MM. Tempered Glass'),
(8, 'PVC Board (White, 10 MM)'),
(9, 'Aluminium Composite Panel (ACP)'),
(10, 'Polycarbonate Sheet - Clear'),
(11, 'MDF Board with Laminate Finish');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_table_location_field_master`
--

CREATE TABLE `quotation_table_location_field_master` (
  `id` int(11) NOT NULL,
  `location_details` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_table_location_field_master`
--

INSERT INTO `quotation_table_location_field_master` (`id`, `location_details`) VALUES
(1, 'Bedroom'),
(2, 'Living / Dining'),
(3, 'Hall'),
(4, 'Kitchen'),
(5, 'Toilet'),
(6, 'Balcony'),
(7, 'Stairs'),
(8, 'Servant Room'),
(9, 'Servant Toilet'),
(10, 'Terrace / Roof'),
(11, 'Basement'),
(12, 'Lift Machine Room'),
(13, 'Gym'),
(14, 'Banquet Hall');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_table_section_field_master`
--

CREATE TABLE `quotation_table_section_field_master` (
  `id` int(11) NOT NULL,
  `section_details` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_table_section_field_master`
--

INSERT INTO `quotation_table_section_field_master` (`id`, `section_details`) VALUES
(11, '62 x 38 Glazing Tubes &amp; Special Taper Clips'),
(12, 'Aluminium Partition with Clear Glass'),
(13, 'Sliding Door with Soft Close'),
(14, 'Fixed Window with Horizontal Bar'),
(15, 'Casement Window with Mesh'),
(16, 'Double Shutter Window Frame'),
(17, 'Aluminium Louvers for Bathroom'),
(18, 'Skylight with Toughened Glass'),
(19, 'Full Height Glass Partition'),
(20, 'Top Hung Ventilation Panel');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_table_type_field_master`
--

CREATE TABLE `quotation_table_type_field_master` (
  `id` int(11) NOT NULL,
  `type_details` varchar(100) DEFAULT NULL,
  `image` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_table_type_field_master`
--

INSERT INTO `quotation_table_type_field_master` (`id`, `type_details`, `image`) VALUES
(1, '<p><span style=\"font-size: 14px;\">Fixed Window with Single Glass Pane</span></p>', 'img_6aab8b06f31b8.jpg'),
(2, '<p>Sliding Window with Double Glass Pane</p>', 'img_6aab8b1970e07.jpg'),
(3, '<p>Casement Window with Frosted Glass</p>', 'img_6aab8b27eb557.jpg'),
(4, '<p>Top Hung Window</p>', 'img_6aab8b4230e46.jpg'),
(5, '<p>Bottom Hung Window</p>', 'img_6aab8b51de173.jpg'),
(6, '<p>Tilt and Turn Window</p>', 'img_6aab8b6398fa7.jpg'),
(7, '<p>Bay Window</p>', 'img_6aab8b7647df2.jpg'),
(8, '<p>Corner Window</p>', 'img_6aab8b885c49b.jpg'),
(9, '<p>Sliding Door with Clear Glass</p>', 'img_6aab8bb4177fe.jpg'),
(10, '<p>Partition with Aluminium Frame and Glass</p>', 'img_6aab8bcc9d243.jpg');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_tail_details`
--

CREATE TABLE `quotation_tail_details` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `tail_details` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_tail_details`
--

INSERT INTO `quotation_tail_details` (`id`, `quotation_id`, `tail_details`, `created_at`) VALUES
(3, 1, '<p><strong>Taxes::</strong> GST Extra as shown</p><p><strong>Billing::</strong> 55% on the supply of fabricated aluminium materials\\\\\\\\r\\\\\\\\n25% on the supply of glass\\\\\\\\r\\\\\\\\n10% on the erection of frames\\\\\\\\r\\\\\\\\n10% on the completion of work</p><p><strong>Payment::</strong> NEGOTIABLE - Advance &amp;amp; Running Bills Payments</p><p><strong>Time For Delivery::</strong> NEGOTIABLE - Advance &amp; Running Bills Payments</p>', '2026-09-09 12:27:37'),
(4, 3, '<p><strong>Taxes::</strong> GST Extra as shown</p><p><strong>Billing::</strong> 55% on the supply of fabricated aluminium materials\\r\\n25% on the supply of glass\\r\\n10% on the erection of frames\\r\\n10% on the completion of work</p><p><strong>Payment::</strong> NEGOTIABLE - Advance &amp;amp; Running Bills Payments</p><p><strong>Time For Delivery::</strong> NEGOTIABLE - Advance &amp; Running Bills Payments</p>', '2026-09-17 12:48:20'),
(12, 5, '<p><strong>Taxes::</strong> GST Extra as shown</p><p><strong>Billing::</strong> 55% on the supply of fabricated aluminium materials\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\r\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\n25% on the supply of glass\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\r\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\n10% on the erection of frames\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\r\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\n10% on the completion of work</p><p><strong>Payment::</strong> NEGOTIABLE - Advance &amp;amp; Running Bills Payments</p><p><strong>Time For Delivery::</strong> NEGOTIABLE - Advance &amp; Running Bills Payments</p>', '2026-09-29 06:56:02');

-- --------------------------------------------------------

--
-- Table structure for table `quotation_tail_list_master`
--

CREATE TABLE `quotation_tail_list_master` (
  `id` int(11) NOT NULL,
  `serial_no` int(11) NOT NULL DEFAULT 0,
  `tail_heading` varchar(255) DEFAULT NULL,
  `tail_msg` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotation_tail_list_master`
--

INSERT INTO `quotation_tail_list_master` (`id`, `serial_no`, `tail_heading`, `tail_msg`) VALUES
(1, 1, 'Taxes:', 'GST Extra as shown'),
(2, 2, 'Billing:', '55% on the supply of fabricated aluminium materials\r\n25% on the supply of glass\r\n10% on the erection of frames\r\n10% on the completion of work'),
(3, 3, 'Payment:', 'NEGOTIABLE - Advance &amp;amp; Running Bills Payments'),
(4, 4, 'Time For Delivery:', 'NEGOTIABLE - Advance &amp; Running Bills Payments');

-- --------------------------------------------------------

--
-- Table structure for table `rbac_audit_log`
--

CREATE TABLE `rbac_audit_log` (
  `id` bigint(20) NOT NULL,
  `actor_user_id` int(11) DEFAULT NULL,
  `event` varchar(40) NOT NULL,
  `module_key` varchar(40) DEFAULT NULL,
  `action` varchar(20) DEFAULT NULL,
  `target_type` varchar(40) DEFAULT NULL,
  `target_id` varchar(64) DEFAULT NULL,
  `before_json` text DEFAULT NULL,
  `after_json` text DEFAULT NULL,
  `page` varchar(120) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rbac_audit_log`
--

INSERT INTO `rbac_audit_log` (`id`, `actor_user_id`, `event`, `module_key`, `action`, `target_type`, `target_id`, `before_json`, `after_json`, `page`, `ip`, `user_agent`, `created_at`) VALUES
(1, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '103.88.216.3', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36', '2026-11-07 10:27:21'),
(2, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '122.168.95.126', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-11 15:20:36'),
(3, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '103.182.107.153', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-12 06:49:53'),
(4, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '103.182.107.153', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-12 06:57:39'),
(5, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '103.182.107.153', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-13 09:16:59'),
(6, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '103.88.216.3', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36 Edg/157.0.0.0', '2026-11-13 10:28:56'),
(7, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-16 10:27:13'),
(8, 2, 'error_resolved', 'security_audit', 'edit', 'error', '1', '{\"status\":\"open\",\"note\":null,\"error\":\"htmlspecialchars(): Passing null to parameter #1 ($string) of type string is deprecated (work_order_details.php:1725)\"}', '{\"status\":\"resolved\",\"note\":null}', 'security_audit.php', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-16 13:19:10'),
(9, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-17 10:17:21'),
(10, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-18 10:21:38'),
(11, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-19 10:37:54'),
(12, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36', '2026-11-21 10:44:31'),
(13, 3, 'login', NULL, NULL, 'user', '3', NULL, NULL, 'login.php', '223.185.28.163', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-01 07:43:26'),
(14, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '223.185.32.53', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-06 09:48:42'),
(15, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '223.185.32.53', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-06 12:34:02'),
(16, 3, 'login', NULL, NULL, 'user', '3', NULL, NULL, 'login.php', '103.88.216.3', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-07 06:11:49'),
(17, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '103.88.216.3', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-07 06:12:38'),
(18, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '103.182.107.153', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-07 06:26:24'),
(19, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '103.182.107.153', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-07 06:27:09'),
(20, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-07 15:54:35'),
(21, 2, 'login', NULL, NULL, 'user', '2', NULL, NULL, 'login.php', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-09 10:22:30');

-- --------------------------------------------------------

--
-- Table structure for table `rbac_modules`
--

CREATE TABLE `rbac_modules` (
  `module_key` varchar(40) NOT NULL,
  `label` varchar(100) NOT NULL,
  `group_key` varchar(40) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `actions` varchar(60) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rbac_modules`
--

INSERT INTO `rbac_modules` (`module_key`, `label`, `group_key`, `sort_order`, `actions`, `is_active`) VALUES
('analytics', 'W.O. Analysis', 'analytics', 460, 'view,print', 1),
('bill_done_qty', 'Summary of Billing Done (Qty)', 'billing', 360, 'view,print', 1),
('bill_done_value', 'Summary of Billing Done (Value)', 'billing', 370, 'view,print', 1),
('bill_pending_value', 'Summary of Billing Pending (Value)', 'billing', 380, 'view,print', 1),
('bill_register', 'Bill Register', 'billing', 340, 'view,print', 1),
('challan_glass', 'Glass', 'challan', 240, 'view,add,edit,print', 1),
('challan_materials', 'Materials', 'challan', 230, 'view,add,edit,print', 1),
('challan_others', 'Other (Direct)', 'challan', 260, 'view,add,edit,print', 1),
('challan_register', 'Challan Register', 'billing', 350, 'view,print', 1),
('challan_report', 'Challan Report', 'challan', 280, 'view,print', 1),
('challan_scrap', 'Scrap', 'challan', 270, 'view,add,edit,print', 1),
('challan_site_work', 'Site Work', 'challan', 250, 'view,add,edit', 1),
('dashboard', 'Dashboard', 'dashboard', 10, 'view', 1),
('direct_bill', 'Direct Billing Entry', 'billing', 330, 'view,add,edit,delete,print', 1),
('gst_receipt_voucher', 'GST Receipt Voucher', 'receipt', 410, 'view,add,edit,delete,print', 1),
('gst_voucher_report', 'GST Voucher Report', 'receipt', 440, 'view', 1),
('master_billing_terms', 'Billing Terms W.O.', 'masters', 590, 'view,edit,delete', 1),
('master_bill_footer', 'Billing Top/Footer', 'masters', 610, 'view,add,edit', 1),
('master_bill_header', 'Billing Header', 'masters', 600, 'view,add,edit,delete', 1),
('master_bill_tax', 'Billing Tax', 'masters', 620, 'view,add,edit,delete', 1),
('master_challan_for', 'Challan For', 'masters', 560, 'view,add,edit,delete', 1),
('master_challan_header', 'Challan Table Header', 'masters', 580, 'view,edit', 1),
('master_challan_notes', 'Challan Footer Notes', 'masters', 570, 'view,edit', 1),
('master_client', 'Client', 'masters', 510, 'view,add,edit,delete', 1),
('master_company', 'Company Details', 'masters', 500, 'view,edit', 1),
('master_glass_type', 'Glass Type', 'masters', 550, 'view,add,edit,delete', 1),
('master_site', 'Site', 'masters', 520, 'view,add,edit,delete', 1),
('master_vehicle', 'Vehicle Model Reg.', 'masters', 540, 'view,add,edit,delete', 1),
('master_vehicle_type', 'Vehicle Type', 'masters', 530, 'view,add,edit,delete', 1),
('money_receipt', 'Create Money Receipt', 'receipt', 390, 'view,add,edit,delete,print', 1),
('money_receipt_report', 'Money Receipt Report', 'receipt', 420, 'view', 1),
('proforma_invoice', 'Proforma Invoice', 'receipt', 400, 'view,add,edit,delete,print', 1),
('proforma_report', 'Proforma Invoice Report', 'receipt', 430, 'view', 1),
('quotation', 'Create Quotation', 'quotation', 20, 'view,add,edit,print', 1),
('quotation_report', 'Quotation Report', 'quotation', 30, 'view,print', 1),
('q_below_fields', 'Below Table Field Master', 'quotation', 110, 'view,add,edit,delete', 1),
('q_client', 'Client Master', 'quotation', 50, 'view,add,edit,delete', 1),
('q_company', 'Company Master', 'quotation', 40, 'view,add,edit,delete', 1),
('q_fields', 'Fields Master', 'quotation', 160, 'view,add,edit,delete', 1),
('q_important_note', 'Important Note Master', 'quotation', 200, 'view,add,edit,delete', 1),
('q_in_fill_material', 'In Fill Material Master', 'quotation', 100, 'view,add,edit,delete', 1),
('q_location_field', 'Location Master', 'quotation', 80, 'view,add,edit,delete', 1),
('q_long_footer', 'Long Footer', 'quotation', 190, 'view,add,edit,delete', 1),
('q_long_heading', 'Long Heading Master', 'quotation', 170, 'view,add,edit,delete', 1),
('q_long_sections', 'Long Sections', 'quotation', 180, 'view,add,edit,delete', 1),
('q_msg', 'Message Master', 'quotation', 120, 'view,add,edit,delete', 1),
('q_notes', 'Notes Master', 'quotation', 130, 'view,edit', 1),
('q_remarks', 'Remarks Master', 'quotation', 150, 'view,add,edit,delete', 1),
('q_section_field', 'Section Field Master', 'quotation', 90, 'view,add,edit,delete', 1),
('q_site', 'Site Master', 'quotation', 60, 'view,add,edit,delete', 1),
('q_terms', 'Terms and Conditions Master', 'quotation', 140, 'view,add,edit,delete', 1),
('q_type_field', 'Type Field Master', 'quotation', 70, 'view,add,edit,delete', 1),
('security_audit', 'Audit Log', 'security', 490, 'view,edit', 1),
('security_roles', 'Roles & Permissions', 'security', 480, 'view,add,edit,delete', 1),
('security_users', 'Users', 'security', 470, 'view,add,edit,delete', 1),
('weight_consumption', 'Consumption Details (Weight)', 'challan', 310, 'view,print', 1),
('work_done', 'Summary of Work Done', 'challan', 290, 'view,print', 1),
('work_order', 'W.O. Entry', 'work_order', 210, 'view,add,edit,print', 1),
('work_pending', 'Summary of Work Pending', 'challan', 300, 'view,print', 1),
('wo_bill', 'W.O. Billing Entry', 'billing', 320, 'view,add,edit,delete,print', 1),
('wo_payment', 'W.O. Payment Details', 'wo_payment', 450, 'view,add,edit', 1),
('wo_report', 'W.O. Report', 'work_order', 220, 'view,print', 1);

-- --------------------------------------------------------

--
-- Table structure for table `rbac_permissions`
--

CREATE TABLE `rbac_permissions` (
  `permission_id` int(11) NOT NULL,
  `module_key` varchar(40) NOT NULL,
  `action` enum('view','add','edit','delete','print') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rbac_permissions`
--

INSERT INTO `rbac_permissions` (`permission_id`, `module_key`, `action`) VALUES
(2, 'analytics', 'view'),
(3, 'analytics', 'print'),
(222, 'bill_done_qty', 'view'),
(223, 'bill_done_qty', 'print'),
(224, 'bill_done_value', 'view'),
(225, 'bill_done_value', 'print'),
(226, 'bill_pending_value', 'view'),
(227, 'bill_pending_value', 'print'),
(218, 'bill_register', 'view'),
(219, 'bill_register', 'print'),
(23, 'challan_glass', 'view'),
(24, 'challan_glass', 'add'),
(25, 'challan_glass', 'edit'),
(26, 'challan_glass', 'print'),
(19, 'challan_materials', 'view'),
(20, 'challan_materials', 'add'),
(21, 'challan_materials', 'edit'),
(22, 'challan_materials', 'print'),
(30, 'challan_others', 'view'),
(31, 'challan_others', 'add'),
(32, 'challan_others', 'edit'),
(33, 'challan_others', 'print'),
(220, 'challan_register', 'view'),
(221, 'challan_register', 'print'),
(200, 'challan_report', 'view'),
(201, 'challan_report', 'print'),
(34, 'challan_scrap', 'view'),
(35, 'challan_scrap', 'add'),
(36, 'challan_scrap', 'edit'),
(37, 'challan_scrap', 'print'),
(27, 'challan_site_work', 'view'),
(28, 'challan_site_work', 'add'),
(29, 'challan_site_work', 'edit'),
(1, 'dashboard', 'view'),
(45, 'direct_bill', 'view'),
(46, 'direct_bill', 'add'),
(47, 'direct_bill', 'edit'),
(48, 'direct_bill', 'delete'),
(49, 'direct_bill', 'print'),
(62, 'gst_receipt_voucher', 'view'),
(63, 'gst_receipt_voucher', 'add'),
(64, 'gst_receipt_voucher', 'edit'),
(65, 'gst_receipt_voucher', 'delete'),
(66, 'gst_receipt_voucher', 'print'),
(245, 'gst_voucher_report', 'view'),
(290, 'master_billing_terms', 'view'),
(291, 'master_billing_terms', 'edit'),
(292, 'master_billing_terms', 'delete'),
(297, 'master_bill_footer', 'view'),
(298, 'master_bill_footer', 'add'),
(299, 'master_bill_footer', 'edit'),
(293, 'master_bill_header', 'view'),
(294, 'master_bill_header', 'add'),
(295, 'master_bill_header', 'edit'),
(296, 'master_bill_header', 'delete'),
(300, 'master_bill_tax', 'view'),
(301, 'master_bill_tax', 'add'),
(302, 'master_bill_tax', 'edit'),
(303, 'master_bill_tax', 'delete'),
(282, 'master_challan_for', 'view'),
(283, 'master_challan_for', 'add'),
(284, 'master_challan_for', 'edit'),
(285, 'master_challan_for', 'delete'),
(288, 'master_challan_header', 'view'),
(289, 'master_challan_header', 'edit'),
(286, 'master_challan_notes', 'view'),
(287, 'master_challan_notes', 'edit'),
(69, 'master_client', 'view'),
(70, 'master_client', 'add'),
(71, 'master_client', 'edit'),
(72, 'master_client', 'delete'),
(67, 'master_company', 'view'),
(68, 'master_company', 'edit'),
(81, 'master_glass_type', 'view'),
(82, 'master_glass_type', 'add'),
(83, 'master_glass_type', 'edit'),
(84, 'master_glass_type', 'delete'),
(73, 'master_site', 'view'),
(74, 'master_site', 'add'),
(75, 'master_site', 'edit'),
(76, 'master_site', 'delete'),
(77, 'master_vehicle', 'view'),
(78, 'master_vehicle', 'add'),
(79, 'master_vehicle', 'edit'),
(80, 'master_vehicle', 'delete'),
(270, 'master_vehicle_type', 'view'),
(271, 'master_vehicle_type', 'add'),
(272, 'master_vehicle_type', 'edit'),
(273, 'master_vehicle_type', 'delete'),
(52, 'money_receipt', 'view'),
(53, 'money_receipt', 'add'),
(54, 'money_receipt', 'edit'),
(55, 'money_receipt', 'delete'),
(56, 'money_receipt', 'print'),
(243, 'money_receipt_report', 'view'),
(57, 'proforma_invoice', 'view'),
(58, 'proforma_invoice', 'add'),
(59, 'proforma_invoice', 'edit'),
(60, 'proforma_invoice', 'delete'),
(61, 'proforma_invoice', 'print'),
(244, 'proforma_report', 'view'),
(4, 'quotation', 'view'),
(5, 'quotation', 'add'),
(6, 'quotation', 'edit'),
(7, 'quotation', 'print'),
(107, 'quotation_report', 'view'),
(108, 'quotation_report', 'print'),
(137, 'q_below_fields', 'view'),
(138, 'q_below_fields', 'add'),
(139, 'q_below_fields', 'edit'),
(140, 'q_below_fields', 'delete'),
(113, 'q_client', 'view'),
(114, 'q_client', 'add'),
(115, 'q_client', 'edit'),
(116, 'q_client', 'delete'),
(109, 'q_company', 'view'),
(110, 'q_company', 'add'),
(111, 'q_company', 'edit'),
(112, 'q_company', 'delete'),
(155, 'q_fields', 'view'),
(156, 'q_fields', 'add'),
(157, 'q_fields', 'edit'),
(158, 'q_fields', 'delete'),
(171, 'q_important_note', 'view'),
(172, 'q_important_note', 'add'),
(173, 'q_important_note', 'edit'),
(174, 'q_important_note', 'delete'),
(133, 'q_in_fill_material', 'view'),
(134, 'q_in_fill_material', 'add'),
(135, 'q_in_fill_material', 'edit'),
(136, 'q_in_fill_material', 'delete'),
(125, 'q_location_field', 'view'),
(126, 'q_location_field', 'add'),
(127, 'q_location_field', 'edit'),
(128, 'q_location_field', 'delete'),
(167, 'q_long_footer', 'view'),
(168, 'q_long_footer', 'add'),
(169, 'q_long_footer', 'edit'),
(170, 'q_long_footer', 'delete'),
(159, 'q_long_heading', 'view'),
(160, 'q_long_heading', 'add'),
(161, 'q_long_heading', 'edit'),
(162, 'q_long_heading', 'delete'),
(163, 'q_long_sections', 'view'),
(164, 'q_long_sections', 'add'),
(165, 'q_long_sections', 'edit'),
(166, 'q_long_sections', 'delete'),
(141, 'q_msg', 'view'),
(142, 'q_msg', 'add'),
(143, 'q_msg', 'edit'),
(144, 'q_msg', 'delete'),
(145, 'q_notes', 'view'),
(146, 'q_notes', 'edit'),
(151, 'q_remarks', 'view'),
(152, 'q_remarks', 'add'),
(153, 'q_remarks', 'edit'),
(154, 'q_remarks', 'delete'),
(129, 'q_section_field', 'view'),
(130, 'q_section_field', 'add'),
(131, 'q_section_field', 'edit'),
(132, 'q_section_field', 'delete'),
(117, 'q_site', 'view'),
(118, 'q_site', 'add'),
(119, 'q_site', 'edit'),
(120, 'q_site', 'delete'),
(147, 'q_terms', 'view'),
(148, 'q_terms', 'add'),
(149, 'q_terms', 'edit'),
(150, 'q_terms', 'delete'),
(121, 'q_type_field', 'view'),
(122, 'q_type_field', 'add'),
(123, 'q_type_field', 'edit'),
(124, 'q_type_field', 'delete'),
(101, 'security_audit', 'view'),
(462, 'security_audit', 'edit'),
(97, 'security_roles', 'view'),
(98, 'security_roles', 'add'),
(99, 'security_roles', 'edit'),
(100, 'security_roles', 'delete'),
(93, 'security_users', 'view'),
(94, 'security_users', 'add'),
(95, 'security_users', 'edit'),
(96, 'security_users', 'delete'),
(206, 'weight_consumption', 'view'),
(207, 'weight_consumption', 'print'),
(202, 'work_done', 'view'),
(203, 'work_done', 'print'),
(12, 'work_order', 'view'),
(13, 'work_order', 'add'),
(14, 'work_order', 'edit'),
(15, 'work_order', 'print'),
(204, 'work_pending', 'view'),
(205, 'work_pending', 'print'),
(40, 'wo_bill', 'view'),
(41, 'wo_bill', 'add'),
(42, 'wo_bill', 'edit'),
(43, 'wo_bill', 'delete'),
(44, 'wo_bill', 'print'),
(16, 'wo_payment', 'view'),
(17, 'wo_payment', 'add'),
(18, 'wo_payment', 'edit'),
(179, 'wo_report', 'view'),
(180, 'wo_report', 'print');

-- --------------------------------------------------------

--
-- Table structure for table `rbac_roles`
--

CREATE TABLE `rbac_roles` (
  `role_id` int(11) NOT NULL,
  `role_key` varchar(40) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_super` tinyint(1) NOT NULL DEFAULT 0,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rbac_roles`
--

INSERT INTO `rbac_roles` (`role_id`, `role_key`, `name`, `description`, `is_super`, `is_system`, `is_active`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'super_admin', 'Super Admin', 'Full access to everything, including security settings.', 1, 1, 1, NULL, '2026-09-29 17:21:48', '2026-09-29 17:21:48'),
(2, 'admin', 'Admin', 'Everything except users, roles and the audit log.', 0, 1, 1, NULL, '2026-09-29 17:21:48', '2026-09-29 17:21:48'),
(3, 'accounts', 'Accounts', 'Billing, receipts and payments; view work orders and challans.', 0, 1, 1, NULL, '2026-09-29 17:21:48', '2026-09-29 17:21:48'),
(4, 'dispatch', 'Dispatch', 'Challans of every type; view work orders.', 0, 1, 1, NULL, '2026-09-29 17:21:48', '2026-09-29 17:21:48'),
(5, 'sales', 'Sales', 'Quotations and their masters.', 0, 1, 1, NULL, '2026-09-29 17:21:48', '2026-09-30 14:33:27'),
(6, 'viewer', 'Viewer', 'Read-only access with print/export on business modules.', 0, 1, 1, NULL, '2026-09-29 17:21:48', '2026-09-29 17:21:48');

-- --------------------------------------------------------

--
-- Table structure for table `rbac_role_permissions`
--

CREATE TABLE `rbac_role_permissions` (
  `role_id` int(11) NOT NULL,
  `permission_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rbac_role_permissions`
--

INSERT INTO `rbac_role_permissions` (`role_id`, `permission_id`) VALUES
(2, 1),
(3, 1),
(4, 1),
(5, 1),
(6, 1),
(2, 2),
(3, 2),
(6, 2),
(2, 3),
(3, 3),
(6, 3),
(2, 4),
(5, 4),
(6, 4),
(2, 5),
(5, 5),
(2, 6),
(5, 6),
(2, 7),
(5, 7),
(6, 7),
(2, 12),
(3, 12),
(4, 12),
(6, 12),
(2, 13),
(2, 14),
(2, 15),
(3, 15),
(4, 15),
(6, 15),
(2, 16),
(3, 16),
(6, 16),
(2, 17),
(3, 17),
(2, 18),
(3, 18),
(2, 19),
(3, 19),
(4, 19),
(6, 19),
(2, 20),
(4, 20),
(2, 21),
(4, 21),
(2, 22),
(3, 22),
(4, 22),
(6, 22),
(2, 23),
(3, 23),
(4, 23),
(6, 23),
(2, 24),
(4, 24),
(2, 25),
(4, 25),
(2, 26),
(3, 26),
(4, 26),
(6, 26),
(2, 27),
(3, 27),
(4, 27),
(6, 27),
(2, 28),
(4, 28),
(2, 29),
(4, 29),
(2, 30),
(3, 30),
(4, 30),
(6, 30),
(2, 31),
(4, 31),
(2, 32),
(4, 32),
(2, 33),
(3, 33),
(4, 33),
(6, 33),
(2, 34),
(3, 34),
(4, 34),
(6, 34),
(2, 35),
(4, 35),
(2, 36),
(4, 36),
(2, 37),
(3, 37),
(4, 37),
(6, 37),
(2, 40),
(3, 40),
(6, 40),
(2, 41),
(3, 41),
(2, 42),
(3, 42),
(2, 43),
(3, 43),
(2, 44),
(3, 44),
(6, 44),
(2, 45),
(3, 45),
(6, 45),
(2, 46),
(3, 46),
(2, 47),
(3, 47),
(2, 48),
(3, 48),
(2, 49),
(3, 49),
(6, 49),
(2, 52),
(3, 52),
(6, 52),
(2, 53),
(3, 53),
(2, 54),
(3, 54),
(2, 55),
(3, 55),
(2, 56),
(3, 56),
(6, 56),
(2, 57),
(3, 57),
(6, 57),
(2, 58),
(3, 58),
(2, 59),
(3, 59),
(2, 60),
(3, 60),
(2, 61),
(3, 61),
(6, 61),
(2, 62),
(3, 62),
(6, 62),
(2, 63),
(3, 63),
(2, 64),
(3, 64),
(2, 65),
(3, 65),
(2, 66),
(3, 66),
(6, 66),
(2, 67),
(2, 68),
(2, 69),
(3, 69),
(4, 69),
(2, 70),
(2, 71),
(2, 72),
(2, 73),
(3, 73),
(4, 73),
(2, 74),
(2, 75),
(2, 76),
(2, 77),
(4, 77),
(2, 78),
(4, 78),
(2, 79),
(4, 79),
(2, 80),
(2, 81),
(4, 81),
(2, 82),
(2, 83),
(2, 84),
(2, 107),
(5, 107),
(6, 107),
(2, 108),
(5, 108),
(6, 108),
(2, 109),
(5, 109),
(6, 109),
(2, 110),
(5, 110),
(2, 111),
(5, 111),
(2, 112),
(5, 112),
(2, 113),
(5, 113),
(6, 113),
(2, 114),
(5, 114),
(2, 115),
(5, 115),
(2, 116),
(5, 116),
(2, 117),
(5, 117),
(6, 117),
(2, 118),
(5, 118),
(2, 119),
(5, 119),
(2, 120),
(5, 120),
(2, 121),
(5, 121),
(6, 121),
(2, 122),
(5, 122),
(2, 123),
(5, 123),
(2, 124),
(5, 124),
(2, 125),
(5, 125),
(6, 125),
(2, 126),
(5, 126),
(2, 127),
(5, 127),
(2, 128),
(5, 128),
(2, 129),
(5, 129),
(6, 129),
(2, 130),
(5, 130),
(2, 131),
(5, 131),
(2, 132),
(5, 132),
(2, 133),
(5, 133),
(6, 133),
(2, 134),
(5, 134),
(2, 135),
(5, 135),
(2, 136),
(5, 136),
(2, 137),
(5, 137),
(6, 137),
(2, 138),
(5, 138),
(2, 139),
(5, 139),
(2, 140),
(5, 140),
(2, 141),
(5, 141),
(6, 141),
(2, 142),
(5, 142),
(2, 143),
(5, 143),
(2, 144),
(5, 144),
(2, 145),
(5, 145),
(6, 145),
(2, 146),
(5, 146),
(2, 147),
(5, 147),
(6, 147),
(2, 148),
(5, 148),
(2, 149),
(5, 149),
(2, 150),
(5, 150),
(2, 151),
(5, 151),
(6, 151),
(2, 152),
(5, 152),
(2, 153),
(5, 153),
(2, 154),
(5, 154),
(2, 155),
(5, 155),
(6, 155),
(2, 156),
(5, 156),
(2, 157),
(5, 157),
(2, 158),
(5, 158),
(2, 159),
(5, 159),
(6, 159),
(2, 160),
(5, 160),
(2, 161),
(5, 161),
(2, 162),
(5, 162),
(2, 163),
(5, 163),
(6, 163),
(2, 164),
(5, 164),
(2, 165),
(5, 165),
(2, 166),
(5, 166),
(2, 167),
(5, 167),
(6, 167),
(2, 168),
(5, 168),
(2, 169),
(5, 169),
(2, 170),
(5, 170),
(2, 171),
(5, 171),
(6, 171),
(2, 172),
(5, 172),
(2, 173),
(5, 173),
(2, 174),
(5, 174),
(2, 179),
(3, 179),
(4, 179),
(6, 179),
(2, 180),
(3, 180),
(4, 180),
(6, 180),
(2, 200),
(3, 200),
(4, 200),
(6, 200),
(2, 201),
(3, 201),
(4, 201),
(6, 201),
(2, 202),
(3, 202),
(4, 202),
(6, 202),
(2, 203),
(3, 203),
(4, 203),
(6, 203),
(2, 204),
(3, 204),
(4, 204),
(6, 204),
(2, 205),
(3, 205),
(4, 205),
(6, 205),
(2, 206),
(3, 206),
(4, 206),
(6, 206),
(2, 207),
(3, 207),
(4, 207),
(6, 207),
(2, 218),
(3, 218),
(6, 218),
(2, 219),
(3, 219),
(6, 219),
(2, 220),
(3, 220),
(6, 220),
(2, 221),
(3, 221),
(6, 221),
(2, 222),
(3, 222),
(6, 222),
(2, 223),
(3, 223),
(6, 223),
(2, 224),
(3, 224),
(6, 224),
(2, 225),
(3, 225),
(6, 225),
(2, 226),
(3, 226),
(6, 226),
(2, 227),
(3, 227),
(6, 227),
(2, 243),
(3, 243),
(6, 243),
(2, 244),
(3, 244),
(6, 244),
(2, 245),
(3, 245),
(6, 245),
(2, 270),
(4, 270),
(2, 271),
(4, 271),
(2, 272),
(4, 272),
(2, 273),
(2, 282),
(2, 283),
(2, 284),
(2, 285),
(2, 286),
(2, 287),
(2, 288),
(2, 289),
(2, 290),
(3, 290),
(2, 291),
(2, 292),
(2, 293),
(3, 293),
(2, 294),
(2, 295),
(2, 296),
(2, 297),
(3, 297),
(2, 298),
(2, 299),
(2, 300),
(3, 300),
(2, 301),
(2, 302),
(2, 303);

-- --------------------------------------------------------

--
-- Table structure for table `rbac_settings`
--

CREATE TABLE `rbac_settings` (
  `setting_key` varchar(40) NOT NULL,
  `setting_value` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rbac_settings`
--

INSERT INTO `rbac_settings` (`setting_key`, `setting_value`) VALUES
('error_import_offset', '9238159'),
('policy_version', '388'),
('rbac_mode', 'enforce'),
('registry_renamed', 'fcb56cde9838b1b3a27938c6ca0b992f');

-- --------------------------------------------------------

--
-- Table structure for table `rbac_user_overrides`
--

CREATE TABLE `rbac_user_overrides` (
  `user_id` int(11) NOT NULL,
  `permission_id` int(11) NOT NULL,
  `effect` enum('ALLOW','DENY') NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `granted_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rbac_user_roles`
--

CREATE TABLE `rbac_user_roles` (
  `user_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rbac_user_roles`
--

INSERT INTO `rbac_user_roles` (`user_id`, `role_id`) VALUES
(2, 1),
(3, 2);

-- --------------------------------------------------------

--
-- Table structure for table `scrap_bills`
--

CREATE TABLE `scrap_bills` (
  `scrap_bill_id` int(11) NOT NULL,
  `bill_no` varchar(50) NOT NULL,
  `bill_date` date NOT NULL,
  `client_id` int(11) NOT NULL,
  `description` varchar(200) NOT NULL DEFAULT 'SCRAP',
  `site_id` int(11) DEFAULT NULL,
  `hsn_code` varchar(10) NOT NULL,
  `quantity` decimal(12,3) NOT NULL,
  `unit_rate` decimal(12,2) NOT NULL,
  `taxable_value` decimal(14,2) NOT NULL,
  `cgst_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `sgst_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `igst_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `way_bill_no` varchar(50) DEFAULT NULL,
  `vehicle_text` varchar(100) DEFAULT NULL,
  `bank_master_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `scrap_bills`
--

INSERT INTO `scrap_bills` (`scrap_bill_id`, `bill_no`, `bill_date`, `client_id`, `description`, `site_id`, `hsn_code`, `quantity`, `unit_rate`, `taxable_value`, `cgst_value`, `sgst_value`, `igst_value`, `way_bill_no`, `vehicle_text`, `bank_master_id`, `created_at`, `updated_at`) VALUES
(1, 'SCP/G/26-27/001', '2026-11-18', 1, 'ALUMINIUM SCRAP', 1, '7602', 336.690, 275.36, 92711.00, 8344.00, 8344.00, 0.00, '1800241235236212', 'WB02K5269', 1, '2026-11-18 10:43:09', '2026-12-06 13:29:44');

-- --------------------------------------------------------

--
-- Table structure for table `scrap_bill_challans`
--

CREATE TABLE `scrap_bill_challans` (
  `scrap_bill_challan_id` int(11) NOT NULL,
  `scrap_bill_id` int(11) NOT NULL,
  `challan_id` int(11) NOT NULL,
  `challan_no` varchar(50) NOT NULL,
  `challan_date` date DEFAULT NULL,
  `challan_kg` decimal(12,3) NOT NULL DEFAULT 0.000
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `scrap_bill_challans`
--

INSERT INTO `scrap_bill_challans` (`scrap_bill_challan_id`, `scrap_bill_id`, `challan_id`, `challan_no`, `challan_date`, `challan_kg`) VALUES
(13, 1, 62, 'SCP/G/26-27/007', '2026-11-17', 11.000),
(14, 1, 20, 'SCP/G/26-27/003', '2026-10-24', 325.690);

-- --------------------------------------------------------

--
-- Table structure for table `site_master`
--

CREATE TABLE `site_master` (
  `site_id` int(11) NOT NULL,
  `site_name` varchar(255) DEFAULT NULL,
  `site_address` text DEFAULT NULL,
  `site_contact` varchar(20) DEFAULT NULL,
  `contact_person` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `state_code` varchar(10) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `is_active` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `site_master`
--

INSERT INTO `site_master` (`site_id`, `site_name`, `site_address`, `site_contact`, `contact_person`, `email`, `state`, `state_code`, `client_id`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'DIGITAL THINKING', '46, Shakespeare Sarani,\r\nKolkata- 700017', '1234567890', 'Programmer SKCinfotech', 'programmer.skcinfotech@outlook.com', 'West Bengal', '19', 1, 1, '2026-09-01 15:08:06', '2026-10-23 16:55:30'),
(2, 'ORBIT TARANG HOMES', '234, Queens Park, 5th Floor, Kolkata- 700054', '93025 78569', 'Mr. Saugato Banerjee', 'banerjee1.orbit@gmail.com', 'West Bengal', '19', 2, 1, '2026-10-27 15:13:59', '2026-12-06 09:59:19'),
(3, 'ORBIT ASHWA TOWERS', '56, Hussian Shah Road, 2nd lane, Kolkata- 700095', '9433088136', 'Mr. Anirban Basu', 'anirban.basu1@gmail.com', 'West Bengal', '19', 3, 1, '2026-11-04 14:09:37', '2026-11-04 14:09:37'),
(4, 'IDEAL TOWERS BLOCK C', '50, Hussuian Ansari Road, Mominpur, Kolkata- 700023', '9231627463', 'Mr. Saugato Banerjee', 'saugatobanerjee.45@outlook.com', 'West Bengal', '19', 4, 1, '2026-11-11 15:33:54', '2026-11-11 15:33:54'),
(5, 'NEZONE ABASAN BUILDING', '265, Thakurpukur Road, Gali-23, Kolkata- 700001', '93025 62569', 'Mr. Somnath banerjee', 'somnath2@outlook.com', 'West Bengal', '19', 5, 1, '2026-12-06 10:18:46', '2026-12-06 10:18:46');

-- --------------------------------------------------------

--
-- Table structure for table `vehicle_master`
--

CREATE TABLE `vehicle_master` (
  `vehicle_id` int(11) NOT NULL,
  `model_name` varchar(100) DEFAULT NULL,
  `registration_no` varchar(100) DEFAULT NULL,
  `vehicle_type_id` int(11) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vehicle_master`
--

INSERT INTO `vehicle_master` (`vehicle_id`, `model_name`, `registration_no`, `vehicle_type_id`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'MINI TRUCK', 'WB07J3275', 1, 1, '2026-09-01 15:08:31', '2026-10-23 16:57:23'),
(2, 'TRUCK MINI', 'WB07J3276', 2, 1, '2026-10-23 16:58:13', '2026-10-23 16:58:13');

-- --------------------------------------------------------

--
-- Table structure for table `vehicle_type_master`
--

CREATE TABLE `vehicle_type_master` (
  `vehicle_type_id` int(11) NOT NULL,
  `vehicle_type` varchar(100) DEFAULT NULL,
  `is_active` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vehicle_type_master`
--

INSERT INTO `vehicle_type_master` (`vehicle_type_id`, `vehicle_type`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'TRUCK', 1, '2026-09-01 15:08:15', '2026-09-01 15:08:15'),
(2, 'SMALL TRUCK', 1, '2026-10-23 16:58:13', '2026-10-23 16:58:13');

-- --------------------------------------------------------

--
-- Table structure for table `work_orders`
--

CREATE TABLE `work_orders` (
  `work_order_id` int(11) NOT NULL,
  `work_order_no` varchar(100) DEFAULT NULL,
  `revised_work_order_no1` varchar(100) DEFAULT NULL,
  `revised_work_order_no2` varchar(100) DEFAULT NULL,
  `work_order_date` date DEFAULT NULL,
  `revised_work_order_date` date DEFAULT NULL,
  `revised_work_order_date2` date DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `site_id` int(11) DEFAULT NULL,
  `total_area_sft` decimal(10,3) NOT NULL DEFAULT 0.000,
  `total_qty` float NOT NULL DEFAULT 0,
  `grand_total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `advance_recovery_percentage` decimal(5,2) NOT NULL DEFAULT 50.00,
  `total_frame` decimal(10,3) NOT NULL DEFAULT 0.000,
  `total_shutter` decimal(10,3) NOT NULL DEFAULT 0.000,
  `total_frame_shutter` decimal(10,3) NOT NULL DEFAULT 0.000,
  `grand_total_frame_shutter_qty` decimal(10,3) NOT NULL DEFAULT 0.000,
  `w_o_copy_file` text DEFAULT NULL,
  `bill_header_id` int(11) DEFAULT NULL,
  `work_order_notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `work_orders`
--

INSERT INTO `work_orders` (`work_order_id`, `work_order_no`, `revised_work_order_no1`, `revised_work_order_no2`, `work_order_date`, `revised_work_order_date`, `revised_work_order_date2`, `client_id`, `site_id`, `total_area_sft`, `total_qty`, `grand_total_amount`, `advance_recovery_percentage`, `total_frame`, `total_shutter`, `total_frame_shutter`, `grand_total_frame_shutter_qty`, `w_o_copy_file`, `bill_header_id`, `work_order_notes`, `created_at`, `updated_at`) VALUES
(1, 'VERBAL-1', '', '', '2026-09-17', NULL, NULL, 1, 1, 2712.504, 120, 7740.00, 50.00, 56.000, 48.000, 104.000, 3120.000, NULL, 1, 'testing my data', '2026-09-17 06:41:28', '2026-10-27 11:32:11'),
(2, 'APWO/000001/25-26/NEW', '', '', '2026-09-17', NULL, NULL, 1, 1, 6393.750, 40, 417980.00, 50.00, 9.460, 6.356, 15.816, 158.160, NULL, 1, 'SANDIP IS A GOOD BOY', '2026-09-17 09:44:44', '2026-09-30 17:34:36'),
(3, 'VERBAL-3', '', '', '2026-09-17', NULL, NULL, 1, 1, 2906.260, 10, 105620.00, 50.00, 4.730, 3.178, 7.908, 39.540, NULL, 1, '', '2026-09-17 10:02:55', '2026-10-27 11:32:11'),
(4, 'VERBAL-4/SKC/LATEST/01', '', '', '2026-10-23', NULL, NULL, 1, 1, 2071.728, 38, 492569.16, 50.00, 139.590, 266.040, 410.630, 1055.925, '1792777241_12MMCTG-696X2398-2PCS.pdf', 1, '', '2026-10-23 17:40:41', '2026-10-27 11:46:07'),
(5, 'VERBAL-4', '', '', '2026-10-23', NULL, NULL, 1, 1, 17.438, 3, 76.92, 50.00, 2.654, 6.000, 8.654, 25.962, NULL, 3, '', '2026-10-23 18:10:29', '2026-10-23 18:13:48'),
(6, 'VERBAL-5/SKC/LATEST/02', '', '', '2026-10-27', NULL, NULL, 2, 2, 17983.216, 366, 3267735.84, 50.00, 761.240, 1302.210, 2068.450, 6621.785, '1793115467_JALIDETAIL_0B_071125.pdf', 1, 'HHHhhhhHJHJHSJSKJDSKLJDSKLJDASKLJ', '2026-10-27 15:37:47', '2026-10-28 10:42:50'),
(7, 'VERBAL-5/SKCINFOTECH/01', '', '', '2026-10-31', NULL, NULL, 1, 1, 7239.324, 450, 54783.50, 50.00, 50.000, 132.000, 182.000, 20490.000, '1793441485_image001.png', 8, '', '2026-10-31 10:11:25', '2026-10-31 10:11:25'),
(8, 'VERBAL-6/SKC/LATEST/03', '', '', '2026-11-04', NULL, NULL, 3, 3, 22877.141, 418, 10070645.00, 50.00, 1387.975, 1907.494, 3295.469, 21106.330, '1793802745_QP_125THKLOUVER.pdf', 1, 'Time is the essence of this order. Payment terms are very strict.', '2026-11-04 14:32:25', '2026-11-04 14:38:26'),
(9, 'VERBAL-5', '', '', '2026-11-07', NULL, NULL, 1, 1, 215.278, 10, 10000.00, 50.00, 11.000, 11.000, 22.000, 220.000, NULL, 2, '', '2026-11-07 11:25:22', '2026-11-07 11:25:22'),
(10, 'VERBAL-6/SKC/LATEST/04', '', '', '2026-11-12', NULL, NULL, 4, 4, 22877.141, 418, 10070645.00, 50.00, 1387.975, 1907.494, 3295.469, 21106.330, '1794412794_fixtaperclip.pdf', 1, 'Time is the essence of this order. Payment terms are very strict.', '2026-11-11 15:59:54', '2026-11-11 15:59:54'),
(11, 'VERBAL-6', '', '', '2026-11-12', NULL, NULL, 4, 4, 1033.334, 20, 105040.00, 50.00, 0.000, 0.000, 152.250, 3045.000, NULL, NULL, '', '2026-11-11 22:01:42', '2026-11-11 22:09:40'),
(12, 'VERBAL-7', '', '', '2026-11-11', NULL, NULL, 4, 4, 1240.001, 20, 125360.00, 50.00, 0.000, 0.000, 45.690, 913.800, NULL, 1, '', '2026-11-11 22:18:11', '2026-11-11 22:35:28'),
(13, 'VERBAL-8/NEZONE/LATEST/05', '', '', '2026-12-02', NULL, NULL, 5, 5, 22877.141, 418, 10070645.00, 50.00, 1390.302, 1900.604, 3290.906, 19965.580, '1796553345_KNIFEDWG31122021.pdf', 1, 'Time is the essence of this order. Payment terms are very strict.', '2026-12-06 10:35:45', '2026-12-06 11:52:17'),
(14, 'VERBAL-8', '', '', '2026-12-06', NULL, NULL, 5, 5, 1033.334, 20, 105040.00, 50.00, 0.000, 0.000, 152.250, 3045.000, NULL, 1, '', '2026-12-06 12:38:30', '2026-12-06 12:41:36');

-- --------------------------------------------------------

--
-- Table structure for table `work_order_advance_details`
--

CREATE TABLE `work_order_advance_details` (
  `advance_id` int(11) NOT NULL,
  `work_order_id` int(11) NOT NULL,
  `description` varchar(255) DEFAULT 'Advance Payment',
  `basic_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `gst_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `work_order_advance_details`
--

INSERT INTO `work_order_advance_details` (`advance_id`, `work_order_id`, `description`, `basic_amount`, `gst_amount`, `total_amount`, `created_at`, `updated_at`) VALUES
(1, 4, 'Advance Payment', 100000.00, 18000.00, 118000.00, '2026-10-23 20:51:52', '2026-10-23 20:51:52');

-- --------------------------------------------------------

--
-- Table structure for table `work_order_billing_terms`
--

CREATE TABLE `work_order_billing_terms` (
  `wobt_id` int(11) NOT NULL,
  `billing_terms_id` int(11) DEFAULT NULL,
  `work_order_id` int(11) DEFAULT NULL,
  `wo_value_percentage` float DEFAULT 0,
  `display_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `work_order_billing_terms`
--

INSERT INTO `work_order_billing_terms` (`wobt_id`, `billing_terms_id`, `work_order_id`, `wo_value_percentage`, `display_order`) VALUES
(6, 4, 1, 10, 1),
(7, 5, 1, 20, 2),
(8, 7, 1, 10, 3),
(9, 1, 1, 60, 4),
(20, 1, 3, 70, 1),
(21, 5, 3, 10, 2),
(22, 4, 3, 10, 3),
(23, 7, 3, 10, 4),
(24, 2, 2, 30, 1),
(25, 3, 2, 40, 2),
(26, 4, 2, 10, 3),
(27, 5, 2, 10, 4),
(28, 7, 2, 10, 5),
(71, 1, 5, 70, 1),
(72, 4, 5, 10, 2),
(73, 5, 5, 10, 3),
(74, 7, 5, 10, 4),
(85, 2, 4, 30, 1),
(86, 3, 4, 40, 2),
(87, 4, 4, 10, 3),
(88, 5, 4, 10, 4),
(89, 7, 4, 10, 5),
(120, 2, 6, 30, 1),
(121, 3, 6, 40, 2),
(122, 4, 6, 10, 3),
(123, 5, 6, 10, 4),
(124, 7, 6, 10, 5),
(125, 2, 7, 30, 1),
(126, 3, 7, 30, 2),
(127, 4, 7, 20, 3),
(128, 5, 7, 10, 4),
(129, 7, 7, 10, 5),
(145, 2, 8, 30, 1),
(146, 3, 8, 50, 2),
(147, 4, 8, 5.25, 3),
(148, 5, 8, 10, 4),
(149, 7, 8, 4.75, 5),
(150, 1, 9, 50, 1),
(151, 4, 9, 30, 2),
(152, 5, 9, 10, 3),
(153, 7, 9, 10, 4),
(154, 2, 10, 30, 1),
(155, 3, 10, 40, 2),
(156, 5, 10, 10, 3),
(157, 4, 10, 5, 4),
(158, 6, 10, 5, 5),
(159, 7, 10, 10, 6),
(168, 1, 11, 70, 1),
(169, 4, 11, 15, 2),
(170, 5, 11, 10, 3),
(171, 7, 11, 5, 4),
(180, 1, 12, 70, 1),
(181, 4, 12, 15, 2),
(182, 5, 12, 10, 3),
(183, 7, 12, 5, 4),
(194, 2, 13, 20, 1),
(195, 3, 13, 50, 2),
(196, 4, 13, 15, 3),
(197, 5, 13, 5, 4),
(198, 7, 13, 5, 5),
(199, 6, 13, 5, 6),
(205, 1, 14, 75, 1),
(206, 4, 14, 10, 2),
(207, 5, 14, 5, 3),
(208, 6, 14, 5, 4),
(209, 7, 14, 5, 5);

-- --------------------------------------------------------

--
-- Table structure for table `work_order_details`
--

CREATE TABLE `work_order_details` (
  `work_order_detail_id` int(11) NOT NULL,
  `work_order_id` int(11) NOT NULL,
  `window_no` varchar(20) DEFAULT NULL,
  `width` int(11) NOT NULL DEFAULT 0,
  `height` int(11) NOT NULL DEFAULT 0,
  `location` varchar(100) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `short_description` varchar(50) DEFAULT NULL,
  `area_sft` decimal(10,3) NOT NULL DEFAULT 0.000,
  `quantity` decimal(10,2) NOT NULL DEFAULT 0.00,
  `unit_rate` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `frame` decimal(10,3) NOT NULL DEFAULT 0.000,
  `shutter` decimal(10,3) NOT NULL DEFAULT 0.000,
  `frame_shutter` decimal(10,3) NOT NULL DEFAULT 0.000,
  `total_frame_shutter_qty` decimal(10,3) NOT NULL DEFAULT 0.000,
  `row_type` enum('ITEM','ADDITIONAL_CHARGE','DISCOUNT') NOT NULL DEFAULT 'ITEM',
  `billed_bill_entry_id` int(11) DEFAULT NULL,
  `display_order` int(11) NOT NULL DEFAULT 0,
  `version` int(11) NOT NULL DEFAULT 1,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `parent_detail_id` int(11) DEFAULT NULL,
  `frame_dispatched` float NOT NULL DEFAULT 0,
  `frame_pending` float NOT NULL DEFAULT 0,
  `shutter_dispatched` float NOT NULL DEFAULT 0,
  `shutter_pending` float NOT NULL DEFAULT 0,
  `glass_dispatched` float NOT NULL DEFAULT 0,
  `glass_pending` float NOT NULL DEFAULT 0,
  `erection_dispatched` float NOT NULL DEFAULT 0,
  `erection_pending` float NOT NULL DEFAULT 0,
  `glassfixing_dispatched` float NOT NULL DEFAULT 0,
  `glassfixing_pending` float NOT NULL DEFAULT 0,
  `completion_dispatched` float NOT NULL DEFAULT 0,
  `completion_pending` float NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `work_order_details`
--

INSERT INTO `work_order_details` (`work_order_detail_id`, `work_order_id`, `window_no`, `width`, `height`, `location`, `description`, `short_description`, `area_sft`, `quantity`, `unit_rate`, `total_amount`, `frame`, `shutter`, `frame_shutter`, `total_frame_shutter_qty`, `row_type`, `billed_bill_entry_id`, `display_order`, `version`, `is_active`, `parent_detail_id`, `frame_dispatched`, `frame_pending`, `shutter_dispatched`, `shutter_pending`, `glass_dispatched`, `glass_pending`, `erection_dispatched`, `erection_pending`, `glassfixing_dispatched`, `glassfixing_pending`, `completion_dispatched`, `completion_pending`) VALUES
(1, 1, 'w1 skctest', 1500, 1400, 'bedroom', 'testing my data is correct or not. if you have any issue look into it.', 'NA its testing.', 678.126, 30.00, 52.00, 1560.00, 14.000, 12.000, 26.000, 780.000, 'ITEM', NULL, 10, 1, 1, 1, 0, 30, 0, 30, 0, 30, 0, 30, 0, 0, 0, 30),
(2, 1, 'w2', 1500, 1400, 'bedroom', 'testing my data is correct or not. if you have any issue look into it.', 'NA its testing.', 678.126, 30.00, 52.00, 1560.00, 14.000, 12.000, 26.000, 780.000, 'ITEM', NULL, 20, 1, 1, 2, 0, 30, 0, 30, 0, 30, 0, 30, 0, 0, 0, 30),
(3, 1, 'w3', 1500, 1400, 'bedroom', 'testing my data is correct or not. if you have any issue look into it.', 'NA its testing.', 678.126, 30.00, 52.00, 1560.00, 14.000, 12.000, 26.000, 780.000, 'ITEM', NULL, 30, 1, 1, 3, 0, 30, 0, 30, 0, 30, 0, 30, 0, 0, 0, 30),
(4, 1, 'w4', 1500, 1400, 'bedroom', 'testing my data is correct or not. if you have any issue look into it.', 'NA its testing.', 678.126, 30.00, 52.00, 1560.00, 14.000, 12.000, 26.000, 780.000, 'ITEM', NULL, 40, 1, 1, 4, 0, 30, 0, 30, 0, 30, 0, 30, 0, 0, 0, 30),
(5, 1, '', 0, 0, '', 'ADDITIONAL CHARGE 1', '', 0.000, 1.00, 1000.00, 1000.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', NULL, 50, 1, 1, 5, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(6, 1, '', 0, 0, '', 'ADDITIONAL CHARGE 2', '', 0.000, 1.00, 1000.00, 1000.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', NULL, 60, 1, 1, 6, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(7, 1, '', 0, 0, '', 'DISCOUNT', '', 0.000, 1.00, -500.00, -500.00, 0.000, 0.000, 0.000, 0.000, 'DISCOUNT', NULL, 70, 1, 1, 7, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(8, 2, 'W1-LOBBYSD', 15000, 1800, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW', '2T/2S SW', 2906.250, 10.00, 10562.00, 105620.00, 2.365, 1.589, 3.954, 39.540, 'ITEM', NULL, 10, 1, 1, 8, 6, 4, 6, 4, 0, 10, 5, 5, 0, 0, 4, 6),
(9, 2, 'W2', 1500, 18000, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW- WITH EXHUAST FAN OPENING', '2/2S SW + EXH.', 2906.250, 10.00, 10562.00, 105620.00, 2.365, 1.589, 3.954, 39.540, 'ITEM', NULL, 20, 1, 1, 9, 4, 6, 4, 6, 0, 10, 4, 6, 0, 0, 0, 10),
(10, 2, 'W3', 1500, 1800, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW', '2T/2S SW', 290.625, 10.00, 10562.00, 105620.00, 2.365, 1.589, 3.954, 39.540, 'ITEM', NULL, 30, 1, 1, 10, 0, 10, 2, 8, 10, 0, 0, 10, 0, 0, 0, 10),
(11, 2, 'W4', 1500, 1800, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW', '2T/2S SW', 290.625, 10.00, 10562.00, 105620.00, 2.365, 1.589, 3.954, 39.540, 'ITEM', NULL, 40, 1, 1, 11, 0, 10, 3, 7, 0, 10, 0, 10, 0, 0, 0, 10),
(12, 2, '', 0, 0, '', 'ADD: DELIVERY CHARGES', '', 0.000, 1.00, 2000.00, 2000.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', NULL, 50, 1, 1, 12, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(13, 2, '', 0, 0, '', 'ADD: LIFTING CHARGES', '', 0.000, 1.00, 1000.00, 1000.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', NULL, 60, 1, 1, 13, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(14, 2, '', 0, 0, '', 'LESS: SPECIAL DISCOUNT', '', 0.000, 1.00, -7500.00, -7500.00, 0.000, 0.000, 0.000, 0.000, 'DISCOUNT', NULL, 70, 1, 1, 14, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(15, 3, 'W1-LOBBYSD', 15000, 1800, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW', '2T/2S SW', 1453.130, 5.00, 10562.00, 52810.00, 2.365, 1.589, 3.954, 19.770, 'ITEM', NULL, 10, 1, 1, 15, 5, 0, 5, 0, 0, 5, 0, 5, 0, 0, 0, 5),
(16, 3, 'W2', 1500, 18000, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW- WITH EXHUAST FAN OPENING', '2/2S SW + EXH.', 1453.130, 5.00, 10562.00, 52810.00, 2.365, 1.589, 3.954, 19.770, 'ITEM', NULL, 20, 1, 1, 16, 4, 1, 4, 1, 0, 5, 0, 5, 0, 0, 0, 5),
(17, 4, 'W1', 1500, 2000, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW- 4 MM CTG', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW- 4 MM CTG', 322.917, 10.00, 12050.00, 120500.00, 3.265, 4.000, 7.265, 72.650, 'ITEM', NULL, 10, 1, 1, 17, 10, 0, 9, 1, 10, 0, 10, 0, 0, 0, 0, 10),
(18, 4, 'W2', 15000, 1400, 'STAIRS', 'FIXED WINDOW', 'FIXED WINDOW', 1130.209, 5.00, 1024.60, 5123.00, 0.000, 0.000, 5.000, 25.000, 'ITEM', NULL, 20, 1, 1, 18, 0, 5, 0, 5, 5, 0, 0, 5, 0, 0, 0, 5),
(19, 4, 'W3', 1400, 14000, 'STAIRS', 'CURTAIN WALL', 'CURTAIN WALL', 421.945, 2.00, 100000.00, 200000.00, 125.360, 250.000, 375.360, 750.720, 'ITEM', NULL, 30, 1, 1, 19, 2, 0, 2, 0, 2, 0, 2, 0, 0, 0, 0, 2),
(20, 4, 'W4', 600, 1050, 'TOILET', 'ADJUSTABLE LOUVRES WITH FIXED BLADES', 'ADJUSTABLE LOUVRES WITH FIXED BLADES', 101.719, 15.00, 5000.00, 75000.00, 5.365, 2.360, 7.725, 115.875, 'ITEM', NULL, 40, 1, 1, 20, 15, 0, 9, 6, 15, 0, 15, 0, 0, 0, 0, 15),
(21, 4, 'W5', 700, 2100, 'LOBBY', 'CASEMENT WINDOW', 'CASEMENT WINDOW', 94.938, 6.00, 15824.36, 94946.16, 5.600, 9.680, 15.280, 91.680, 'ITEM', NULL, 50, 1, 0, 21, 6, 0, 4, 2, 6, 0, 6, 0, 0, 0, 0, 6),
(22, 4, '', 0, 0, '', 'DELIVERY CHARGES', '', 0.000, 1.00, 5000.00, 5000.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', NULL, 60, 1, 1, 22, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(23, 4, '', 0, 0, '', 'LIFTING CHARGES', '', 0.000, 1.00, 2000.00, 2000.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', NULL, 70, 1, 1, 23, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(24, 4, '', 0, 0, '', 'SPECIAL DISCOUNT', '', 0.000, 1.00, -10000.00, -10000.00, 0.000, 0.000, 0.000, 0.000, 'DISCOUNT', NULL, 80, 1, 1, 24, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(25, 5, 'F1', 450, 1200, 'LOUVRE', 'FIXED', 'FIXED', 17.438, 3.00, 25.64, 76.92, 2.654, 6.000, 8.654, 25.962, 'ITEM', NULL, 10, 1, 1, 25, 0, 3, 0, 3, 0, 3, 0, 3, 0, 0, 0, 3),
(26, 4, 'W5', 700, 2100, 'LOBBY', 'CASEMENT WINDOW', 'CASEMENT WINDOW', 94.938, 6.00, 15824.40, 94946.40, 5.600, 9.680, 15.280, 91.680, 'ITEM', NULL, 50, 2, 0, 21, 6, 0, 4, 2, 6, 0, 6, 0, 0, 0, 0, 6),
(27, 4, 'W5', 700, 2100, 'LOBBY', 'CASEMENT WINDOW', 'CASEMENT WINDOW', 94.938, 6.00, 15824.36, 94946.16, 5.600, 9.680, 15.280, 91.680, 'ITEM', NULL, 50, 3, 1, 21, 6, 0, 4, 2, 6, 0, 6, 0, 0, 0, 0, 6),
(28, 6, 'W1', 1500, 2000, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW- 4 MM CTG', '2T/2S SW', 3229.170, 100.00, 12050.00, 1205000.00, 3.265, 4.000, 7.265, 726.500, 'ITEM', NULL, 10, 1, 0, 28, 100, 0, 95, 5, 100, 0, 50, 50, 0, 0, 50, 50),
(29, 6, 'W2', 15000, 1400, 'STAIRS', 'FIXED WINDOW', 'FIXED WINDOW', 11302.095, 50.00, 1024.60, 51230.00, 0.000, 0.000, 5.000, 250.000, 'ITEM', NULL, 20, 1, 1, 29, 40, 10, 40, 10, 50, 0, 0, 50, 0, 0, 0, 50),
(30, 6, 'W3', 1400, 14000, 'STAIRS', 'CURTAIN WALL IN 2 DIVISIONS', 'C/WALL', 1265.835, 6.00, 100005.62, 600033.72, 125.360, 250.360, 375.720, 2254.320, 'ITEM', NULL, 30, 1, 1, 30, 5, 1, 6, 0, 6, 0, 5, 1, 0, 0, 5, 1),
(31, 6, 'W4', 600, 1050, 'TOILET', 'ADJUSTABLE LOUVRES WITH FIXED BLADES', 'ADJ. LOUVRES', 1363.033, 201.00, 5025.00, 1010025.00, 5.365, 2.360, 7.725, 1552.725, 'ITEM', NULL, 40, 1, 1, 31, 170, 31, 170, 31, 201, 0, 165, 36, 0, 0, 100, 101),
(32, 6, 'W5', 700, 2100, 'LOBBY', 'CASEMENT WINDOW', 'CASEMENT', 94.938, 6.00, 15824.40, 94946.40, 5.600, 9.680, 15.280, 91.680, 'ITEM', NULL, 50, 1, 1, 32, 6, 0, 5, 1, 6, 0, 5, 1, 0, 0, 5, 1),
(33, 6, 'FRAMES-32', 7000, 2500, 'FIXED', 'FIXED WINDOW IN LOBBY', 'FIXED WINDOW', 376.737, 2.00, 25814.36, 51628.72, 52.650, 36.450, 89.100, 178.200, 'ITEM', NULL, 60, 1, 1, 33, 2, 0, 1, 1, 2, 0, 2, 0, 0, 0, 1, 1),
(34, 6, '', 0, 0, '', 'DELIVERY CHARGES', '', 0.000, 1.00, 5350.00, 5350.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', NULL, 80, 1, 1, 34, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(35, 6, '', 0, 0, '', 'LIFTING CHARGES', '', 0.000, 1.00, 2000.00, 2000.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', NULL, 90, 1, 1, 35, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(36, 6, '', 0, 0, '', 'SPECIAL DISCOUNT', '', 0.000, 1.00, -10000.00, -10000.00, 0.000, 0.000, 0.000, 0.000, 'DISCOUNT', NULL, 100, 1, 1, 36, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(37, 6, 'FRAMES-31', 7150, 4566, 'FIXED', 'FIXED WINDOW IN LOBBY', 'FIXED WINDOW', 351.408, 1.00, 252522.00, 252522.00, 569.000, 999.360, 1568.360, 1568.360, 'ITEM', NULL, 70, 1, 1, 37, 1, 0, 1, 0, 1, 0, 1, 0, 0, 0, 1, 0),
(38, 6, 'W1', 1500, 2000, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW- 4 MM CTG', '2T/2S SW', 3229.170, 100.00, 12100.00, 1210000.00, 3.265, 4.000, 7.265, 726.500, 'ITEM', NULL, 10, 2, 0, 28, 100, 0, 95, 5, 100, 0, 50, 50, 0, 0, 50, 50),
(39, 6, 'W1A', 1500, 2000, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW- 4 MM CTG', '2T/2S SW', 3229.170, 100.00, 12100.00, 1210000.00, 3.265, 4.000, 7.265, 726.500, 'ITEM', NULL, 10, 3, 1, 28, 100, 0, 95, 5, 100, 0, 50, 50, 0, 0, 50, 50),
(40, 7, 'W1', 1234, 1211, 'AA', 'DADFAS DFASDFASDF & FADFAS', 'AAA AA', 1785.467, 111.00, 120.23, 13345.53, 11.000, 30.000, 41.000, 4551.000, 'ITEM', NULL, 10, 1, 1, 40, 0, 111, 0, 111, 0, 111, 0, 111, 0, 0, 0, 111),
(41, 7, 'W2', 1211, 1211, 'BB', 'DADFAS DFASDFASDF & FADFAS', 'BBB B', 1767.974, 112.00, 121.23, 13577.76, 12.000, 32.000, 44.000, 4928.000, 'ITEM', NULL, 20, 1, 1, 41, 0, 112, 0, 112, 0, 112, 0, 112, 0, 0, 0, 112),
(42, 7, 'W3', 1234, 1234, 'CC', 'DADFAS DFASDFASDF & FADFAS', 'CCC C', 1852.160, 113.00, 122.23, 13811.99, 13.000, 34.000, 47.000, 5311.000, 'ITEM', NULL, 30, 1, 1, 42, 0, 113, 0, 113, 0, 113, 0, 113, 0, 0, 0, 113),
(43, 7, 'W4', 1211, 1234, 'DD', 'DADFAS DFASDFASDF & FADFAS', 'DDD D', 1833.723, 114.00, 123.23, 14048.22, 14.000, 36.000, 50.000, 5700.000, 'ITEM', NULL, 40, 1, 1, 43, 0, 114, 0, 114, 0, 114, 0, 114, 0, 0, 0, 114),
(44, 8, 'W1', 1500, 1250, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', '2T/2S', 2018.231, 100.00, 12543.69, 1254369.00, 6.526, 4.365, 10.891, 1089.100, 'ITEM', NULL, 10, 1, 1, 44, 80, 20, 80, 20, 85, 15, 70, 30, 0, 0, 70, 30),
(45, 8, 'W2', 2100, 4526, 'BEDROOM', 'CASEMENT WINDOW', 'CASEMENT', 5115.328, 50.00, 8569.00, 428450.00, 7.980, 6.520, 14.500, 725.000, 'ITEM', NULL, 20, 1, 1, 45, 25, 25, 25, 25, 0, 50, 0, 50, 0, 0, 0, 50),
(46, 8, 'FRAME-1', 15000, 8956, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 'CURTAIN WALL', 8676.134, 6.00, 1000005.00, 6000030.00, 785.650, 896.360, 1682.010, 10092.060, 'ITEM', NULL, 30, 1, 1, 46, 4, 2, 4, 2, 0, 6, 0, 6, 0, 0, 0, 6),
(47, 8, 'FRAME-21', 8698, 14000, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 'CURTAIN WALL', 5242.967, 4.00, 45987.00, 183948.00, 582.000, 987.000, 1569.000, 6276.000, 'ITEM', NULL, 40, 1, 1, 47, 3, 1, 3, 1, 0, 4, 0, 4, 0, 0, 0, 4),
(48, 8, 'W4', 1200, 1250, 'LOBBY', 'FIXED WINDOW', 'FIXED WINDOW', 129.167, 8.00, 7856.00, 62848.00, 1.256, 6.359, 7.615, 60.920, 'ITEM', NULL, 50, 1, 1, 48, 8, 0, 8, 0, 6, 2, 0, 8, 0, 0, 0, 8),
(49, 8, 'W3', 600, 1050, 'TOILETS', 'ADJUSTABLE LOUVRES WITH EXHAUST FAN OPN.', 'ADJUSTABLE LOUVRES WITH EXHAUST FAN OPN.', 1695.314, 250.00, 8526.00, 2131500.00, 4.563, 6.890, 11.453, 2863.250, 'ITEM', NULL, 60, 1, 1, 49, 120, 130, 120, 130, 0, 250, 100, 150, 0, 0, 0, 250),
(50, 8, '', 0, 0, '', 'Delivery Charges', '', 0.000, 1.00, 10000.00, 10000.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', 20, 70, 1, 1, 50, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(51, 8, '', 0, 0, '', 'Lifting Cgarges', '', 0.000, 1.00, 4500.00, 4500.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', 20, 80, 1, 1, 51, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(52, 8, '', 0, 0, '', 'Special Discount', '', 0.000, 1.00, -5000.00, -5000.00, 0.000, 0.000, 0.000, 0.000, 'DISCOUNT', 20, 90, 1, 1, 52, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(53, 9, 't1', 1000, 2000, 'asdfasf', 'dfafas dfdasfasf dfsafsfs', 'dfafas dfdasfasf dfsafsfs', 215.278, 10.00, 1000.00, 10000.00, 11.000, 11.000, 22.000, 220.000, 'ITEM', NULL, 10, 1, 1, 53, 10, 0, 10, 0, 10, 0, 10, 0, 0, 0, 10, 0),
(54, 10, 'W1', 1500, 1250, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING- 5 MM CTG', '2T/2S SW', 2018.231, 100.00, 12543.69, 1254369.00, 6.526, 4.365, 10.891, 1089.100, 'ITEM', NULL, 10, 1, 1, 54, 90, 10, 80, 20, 80, 20, 80, 20, 70, 30, 60, 40),
(55, 10, 'W2', 2100, 4526, 'BEDROOM', 'CASEMENT WINDOW', 'CASEMENT WINDOW', 5115.328, 50.00, 8569.00, 428450.00, 7.980, 6.520, 14.500, 725.000, 'ITEM', NULL, 20, 1, 1, 55, 40, 10, 50, 0, 0, 50, 20, 30, 0, 50, 0, 50),
(56, 10, 'FRAME-1', 15000, 8956, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 'C/WALL', 8676.134, 6.00, 1000005.00, 6000030.00, 785.650, 896.360, 1682.010, 10092.060, 'ITEM', NULL, 30, 1, 1, 56, 5, 1, 5, 1, 0, 6, 0, 6, 0, 6, 0, 6),
(57, 10, 'FRAME-21', 8698, 14000, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 'CURTAIN WALL', 5242.967, 4.00, 45987.00, 183948.00, 582.000, 987.000, 1569.000, 6276.000, 'ITEM', NULL, 40, 1, 1, 57, 4, 0, 3, 1, 0, 4, 0, 4, 0, 4, 0, 4),
(58, 10, 'W3', 600, 1050, 'TOILETS', 'ADJUSTABLE LOUVRES WITH EXHAUST FAN OPENING', 'LOUVRES', 1695.314, 250.00, 8526.00, 2131500.00, 4.563, 6.890, 11.453, 2863.250, 'ITEM', NULL, 50, 1, 1, 58, 210, 40, 240, 10, 0, 250, 0, 250, 0, 250, 0, 250),
(59, 10, 'W4', 1200, 1250, 'LOBBY', 'FIXED WINDOWS', 'FIXED WINDOWS', 129.167, 8.00, 7856.00, 62848.00, 1.256, 6.359, 7.615, 60.920, 'ITEM', NULL, 60, 1, 1, 59, 7, 1, 6, 2, 8, 0, 6, 2, 5, 3, 5, 3),
(60, 10, '', 0, 0, '', 'Delivery Charges', '', 0.000, 1.00, 10000.00, 10000.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', 45, 70, 1, 1, 60, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(61, 10, '', 0, 0, '', 'Lifting Charges', '', 0.000, 1.00, 4500.00, 4500.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', 45, 80, 1, 1, 61, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(62, 10, '', 0, 0, '', 'Special Discount', '', 0.000, 1.00, -5000.00, -5000.00, 0.000, 0.000, 0.000, 0.000, 'DISCOUNT', 46, 90, 1, 1, 62, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(63, 11, 'F1', 2000, 2400, 'BALCONY', '3 TRACKS & 3 SHUTTERS SLIDING DOOR', '3T/3S SD', 1033.334, 20.00, 5252.00, 105040.00, 25.360, 14.256, 39.616, 792.320, 'ITEM', NULL, 10, 1, 0, 63, 0, 20, 0, 20, 0, 20, 0, 20, 0, 0, 0, 20),
(64, 11, 'F1', 2000, 2400, 'BALCONY', '3 TRACKS & 3 SHUTTERS SLIDING DOOR', '3T/3S SD', 1033.334, 20.00, 5252.00, 105040.00, 0.000, 0.000, 152.250, 3045.000, 'ITEM', NULL, 10, 2, 1, 63, 0, 20, 0, 20, 0, 20, 0, 20, 0, 0, 0, 20),
(65, 12, 'F2', 2400, 2400, 'BALCONY', '3 TRACKS & 3 SHUTTERS SLIDING DOOR', '3T/3S SD', 1240.001, 20.00, 5268.00, 105360.00, 0.000, 0.000, 45.690, 913.800, 'ITEM', NULL, 10, 1, 0, 65, 14, 6, 14, 6, 0, 20, 0, 20, 0, 0, 0, 20),
(66, 12, 'F2', 2400, 2400, 'BALCONY', '3 TRACKS & 3 SHUTTERS SLIDING DOOR', '3T/3S SD', 1240.001, 20.00, 6268.00, 125360.00, 0.000, 0.000, 45.690, 913.800, 'ITEM', NULL, 10, 2, 0, 65, 18, 2, 18, 2, 0, 20, 0, 20, 0, 0, 0, 20),
(67, 12, 'F2A', 2400, 2400, 'BALCONY', '3 TRACKS & 3 SHUTTERS SLIDING DOOR', '3T/3S SD', 1240.001, 20.00, 6268.00, 125360.00, 0.000, 0.000, 45.690, 913.800, 'ITEM', NULL, 10, 3, 1, 65, 19, 1, 19, 1, 0, 20, 0, 20, 0, 0, 0, 20),
(68, 13, 'SW-1', 1500, 1250, 'BEDROOM', '2 TRACKS & 2 SHUTTERS SLIDING WINDOW- WITH ACP', '2T/2S SW', 2018.231, 100.00, 12543.69, 1254369.00, 6.526, 4.365, 10.891, 1089.100, 'ITEM', NULL, 10, 1, 1, 68, 91, 9, 80, 20, 80, 20, 80, 20, 70, 30, 60, 40),
(69, 13, 'SW-2', 2100, 4526, 'BEDROOM', 'CASEMENT WINDOW', 'CASEMENT WINDOW', 5115.328, 50.00, 8569.00, 428450.00, 7.980, 6.520, 14.500, 725.000, 'ITEM', NULL, 20, 1, 1, 69, 40, 10, 50, 0, 0, 50, 20, 30, 0, 50, 0, 50),
(70, 13, 'FRAME-1', 15000, 8956, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS', 'C/WALL', 8676.134, 6.00, 1000005.00, 6000030.00, 785.650, 896.360, 1682.010, 10092.060, 'ITEM', NULL, 30, 1, 1, 70, 5, 1, 5, 1, 0, 6, 0, 6, 0, 6, 0, 6),
(71, 13, 'FRAME-2', 8698, 14000, 'STAIRCASE', 'CURTAIN WALL WITH TOP HUNG WINDOWS-OK', 'C/WALL-OK', 5242.967, 4.00, 45987.00, 183948.00, 582.000, 987.000, 1569.000, 6276.000, 'ITEM', NULL, 40, 1, 1, 71, 4, 0, 3, 1, 0, 4, 0, 4, 0, 4, 0, 4),
(72, 13, 'W3', 1200, 1250, 'LOBBY', 'FIXED WINDOWS', 'FIXED WINDOWS', 129.167, 8.00, 7856.00, 62848.00, 1.256, 6.359, 7.615, 60.920, 'ITEM', NULL, 50, 1, 1, 72, 7, 1, 6, 2, 8, 0, 6, 2, 5, 3, 5, 3),
(73, 13, 'W4', 600, 1050, 'TOILETS', 'ADJUSTABLE LOUVRES WITH EXHAUST FAN OPN.', 'ADJUSTABLE LOUVRES WITH EXHAUST FAN OPN.', 1695.314, 250.00, 8526.00, 2131500.00, 6.890, 0.000, 6.890, 1722.500, 'ITEM', NULL, 60, 1, 1, 73, 210, 40, 240, 10, 0, 250, 0, 250, 0, 250, 0, 250),
(74, 13, '', 0, 0, '', 'Delivery Charges', '', 0.000, 1.00, 10000.00, 10000.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', NULL, 70, 1, 1, 74, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(75, 13, '', 0, 0, '', 'Lifting Charges', '', 0.000, 1.00, 4500.00, 4500.00, 0.000, 0.000, 0.000, 0.000, 'ADDITIONAL_CHARGE', NULL, 80, 1, 1, 75, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(76, 13, '', 0, 0, '', 'Special Discount', '', 0.000, 1.00, -5000.00, -5000.00, 0.000, 0.000, 0.000, 0.000, 'DISCOUNT', NULL, 90, 1, 1, 76, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0),
(77, 14, 'F1', 2000, 2400, 'BALCONY', '3 TRACKS & 3 SHUTTERS SLIDING DOOR', '3T/3S SD', 1033.334, 20.00, 5252.00, 105040.00, 0.000, 0.000, 152.250, 3045.000, 'ITEM', NULL, 10, 1, 1, 77, 16, 4, 16, 4, 15, 5, 5, 15, 14, 6, 5, 15);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `app_errors`
--
ALTER TABLE `app_errors`
  ADD PRIMARY KEY (`error_id`),
  ADD UNIQUE KEY `uq_app_errors_fp` (`fingerprint`),
  ADD KEY `ix_app_errors_status` (`status`,`last_seen`),
  ADD KEY `ix_app_errors_last` (`last_seen`);

--
-- Indexes for table `app_error_events`
--
ALTER TABLE `app_error_events`
  ADD PRIMARY KEY (`event_id`),
  ADD KEY `ix_app_error_events_error` (`error_id`,`event_id`),
  ADD KEY `ix_app_error_events_created` (`created_at`);

--
-- Indexes for table `bank_master`
--
ALTER TABLE `bank_master`
  ADD PRIMARY KEY (`bank_master_id`);

--
-- Indexes for table `billing_terms_master`
--
ALTER TABLE `billing_terms_master`
  ADD PRIMARY KEY (`billing_terms_id`);

--
-- Indexes for table `bill_advance_master`
--
ALTER TABLE `bill_advance_master`
  ADD PRIMARY KEY (`bill_advance_id`),
  ADD UNIQUE KEY `uq_bill_advance_description` (`advance_description`);

--
-- Indexes for table `bill_edit_log`
--
ALTER TABLE `bill_edit_log`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `idx_bel_bill` (`bill_entry_id`),
  ADD KEY `idx_bel_wo` (`work_order_id`);

--
-- Indexes for table `bill_entries`
--
ALTER TABLE `bill_entries`
  ADD PRIMARY KEY (`bill_entry_id`),
  ADD UNIQUE KEY `bill_no` (`bill_no`),
  ADD KEY `idx_be_work_order` (`work_order_id`);

--
-- Indexes for table `bill_entry_details`
--
ALTER TABLE `bill_entry_details`
  ADD PRIMARY KEY (`bill_entry_details_id`);

--
-- Indexes for table `bill_entry_direct_challan`
--
ALTER TABLE `bill_entry_direct_challan`
  ADD PRIMARY KEY (`bill_entry_direct_challan_id`);

--
-- Indexes for table `bill_footer_master`
--
ALTER TABLE `bill_footer_master`
  ADD PRIMARY KEY (`bill_footer_id`);

--
-- Indexes for table `bill_header_master`
--
ALTER TABLE `bill_header_master`
  ADD PRIMARY KEY (`bill_header_id`);

--
-- Indexes for table `bill_header_tax_master`
--
ALTER TABLE `bill_header_tax_master`
  ADD PRIMARY KEY (`bill_header_tax_id`);

--
-- Indexes for table `bill_payment_details`
--
ALTER TABLE `bill_payment_details`
  ADD PRIMARY KEY (`payment_detail_id`),
  ADD UNIQUE KEY `uq_bpd_bill_wo` (`bill_entry_id`,`work_order_id`),
  ADD KEY `idx_bpd_work_order` (`work_order_id`);

--
-- Indexes for table `bill_summary`
--
ALTER TABLE `bill_summary`
  ADD PRIMARY KEY (`bill_summary_id`),
  ADD UNIQUE KEY `uq_bs_entry_term` (`bill_entry_id`,`billing_terms_id`),
  ADD KEY `idx_bs_terms` (`billing_terms_id`);

--
-- Indexes for table `bill_summary_challan`
--
ALTER TABLE `bill_summary_challan`
  ADD PRIMARY KEY (`bill_summary_challan_id`),
  ADD UNIQUE KEY `uq_bsc` (`bill_summary_id`,`challan_id`),
  ADD KEY `idx_bsc_challan` (`challan_id`);

--
-- Indexes for table `bill_summary_details`
--
ALTER TABLE `bill_summary_details`
  ADD PRIMARY KEY (`bill_summary_details_id`),
  ADD UNIQUE KEY `uq_bsd` (`bill_summary_id`,`work_order_detail_id`),
  ADD KEY `idx_bsd_wod` (`work_order_detail_id`);

--
-- Indexes for table `bill_summary_detail_challan`
--
ALTER TABLE `bill_summary_detail_challan`
  ADD PRIMARY KEY (`bill_summary_details_id`,`challan_id`),
  ADD KEY `idx_bsdc_challan` (`challan_id`);

--
-- Indexes for table `challans`
--
ALTER TABLE `challans`
  ADD PRIMARY KEY (`challan_id`),
  ADD UNIQUE KEY `challan_no` (`challan_no`),
  ADD KEY `idx_challans_wo` (`work_order_id`);

--
-- Indexes for table `challan_details`
--
ALTER TABLE `challan_details`
  ADD PRIMARY KEY (`challan_detail_id`),
  ADD KEY `idx_cd_challan` (`challan_id`),
  ADD KEY `idx_cd_wod` (`work_order_detail_id`);

--
-- Indexes for table `challan_for_master`
--
ALTER TABLE `challan_for_master`
  ADD PRIMARY KEY (`challan_for_id`);

--
-- Indexes for table `challan_notes_master`
--
ALTER TABLE `challan_notes_master`
  ADD PRIMARY KEY (`challan_notes_id`);

--
-- Indexes for table `challan_packing_note`
--
ALTER TABLE `challan_packing_note`
  ADD PRIMARY KEY (`packing_note_id`);

--
-- Indexes for table `client_master`
--
ALTER TABLE `client_master`
  ADD PRIMARY KEY (`client_id`);

--
-- Indexes for table `company_details_master`
--
ALTER TABLE `company_details_master`
  ADD PRIMARY KEY (`company_details_id`);

--
-- Indexes for table `glass_type_master`
--
ALTER TABLE `glass_type_master`
  ADD PRIMARY KEY (`glass_type_id`);

--
-- Indexes for table `gst_receipt_voucher`
--
ALTER TABLE `gst_receipt_voucher`
  ADD PRIMARY KEY (`gst_receipt_voucher_id`),
  ADD KEY `ix_gst_rv_sl_no` (`gst_receipt_sl_no`),
  ADD KEY `ix_gst_rv_date` (`gst_receipt_date`),
  ADD KEY `ix_gst_rv_client` (`client_id`,`site_id`);

--
-- Indexes for table `gst_receipt_voucher_details`
--
ALTER TABLE `gst_receipt_voucher_details`
  ADD PRIMARY KEY (`gst_receipt_voucher_details_id`),
  ADD KEY `ix_gst_rvd_voucher` (`gst_receipt_voucher_id`,`sl_no`);

--
-- Indexes for table `master_challan_table_header`
--
ALTER TABLE `master_challan_table_header`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `money_receipt`
--
ALTER TABLE `money_receipt`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `proforma_invoice`
--
ALTER TABLE `proforma_invoice`
  ADD PRIMARY KEY (`proforma_invoice_id`);

--
-- Indexes for table `proforma_invoice_details`
--
ALTER TABLE `proforma_invoice_details`
  ADD PRIMARY KEY (`proforma_invoice_details_id`);

--
-- Indexes for table `quotation_client_master`
--
ALTER TABLE `quotation_client_master`
  ADD PRIMARY KEY (`client_id`);

--
-- Indexes for table `quotation_company_master`
--
ALTER TABLE `quotation_company_master`
  ADD PRIMARY KEY (`company_id`);

--
-- Indexes for table `quotation_description`
--
ALTER TABLE `quotation_description`
  ADD PRIMARY KEY (`quotation_description_id`);

--
-- Indexes for table `quotation_details`
--
ALTER TABLE `quotation_details`
  ADD PRIMARY KEY (`quotation_details_id`);

--
-- Indexes for table `quotation_extra_charges_field`
--
ALTER TABLE `quotation_extra_charges_field`
  ADD PRIMARY KEY (`quotation_extra_charges_field_id`);

--
-- Indexes for table `quotation_long_footer`
--
ALTER TABLE `quotation_long_footer`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_long_heading_master`
--
ALTER TABLE `quotation_long_heading_master`
  ADD PRIMARY KEY (`heading_id`);

--
-- Indexes for table `quotation_long_important_note_master`
--
ALTER TABLE `quotation_long_important_note_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_long_sections`
--
ALTER TABLE `quotation_long_sections`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_master`
--
ALTER TABLE `quotation_master`
  ADD PRIMARY KEY (`quotation_id`);

--
-- Indexes for table `quotation_msg_master`
--
ALTER TABLE `quotation_msg_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_notes_master`
--
ALTER TABLE `quotation_notes_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_note_details`
--
ALTER TABLE `quotation_note_details`
  ADD PRIMARY KEY (`quotation_note_details_id`);

--
-- Indexes for table `quotation_remarks_master`
--
ALTER TABLE `quotation_remarks_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_site_master`
--
ALTER TABLE `quotation_site_master`
  ADD PRIMARY KEY (`site_id`);

--
-- Indexes for table `quotation_table_below_fields_master`
--
ALTER TABLE `quotation_table_below_fields_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_table_fields_master`
--
ALTER TABLE `quotation_table_fields_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_table_in_fill_material_master`
--
ALTER TABLE `quotation_table_in_fill_material_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_table_location_field_master`
--
ALTER TABLE `quotation_table_location_field_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_table_section_field_master`
--
ALTER TABLE `quotation_table_section_field_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_table_type_field_master`
--
ALTER TABLE `quotation_table_type_field_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_tail_details`
--
ALTER TABLE `quotation_tail_details`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `quotation_tail_list_master`
--
ALTER TABLE `quotation_tail_list_master`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `rbac_audit_log`
--
ALTER TABLE `rbac_audit_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_created` (`created_at`),
  ADD KEY `idx_actor` (`actor_user_id`),
  ADD KEY `idx_event` (`event`);

--
-- Indexes for table `rbac_modules`
--
ALTER TABLE `rbac_modules`
  ADD PRIMARY KEY (`module_key`);

--
-- Indexes for table `rbac_permissions`
--
ALTER TABLE `rbac_permissions`
  ADD PRIMARY KEY (`permission_id`),
  ADD UNIQUE KEY `uq_module_action` (`module_key`,`action`);

--
-- Indexes for table `rbac_roles`
--
ALTER TABLE `rbac_roles`
  ADD PRIMARY KEY (`role_id`),
  ADD UNIQUE KEY `uq_role_key` (`role_key`);

--
-- Indexes for table `rbac_role_permissions`
--
ALTER TABLE `rbac_role_permissions`
  ADD PRIMARY KEY (`role_id`,`permission_id`),
  ADD KEY `fk_rp_perm` (`permission_id`);

--
-- Indexes for table `rbac_settings`
--
ALTER TABLE `rbac_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `rbac_user_overrides`
--
ALTER TABLE `rbac_user_overrides`
  ADD PRIMARY KEY (`user_id`,`permission_id`),
  ADD KEY `fk_uo_perm` (`permission_id`);

--
-- Indexes for table `rbac_user_roles`
--
ALTER TABLE `rbac_user_roles`
  ADD PRIMARY KEY (`user_id`,`role_id`),
  ADD KEY `fk_ur_role` (`role_id`);

--
-- Indexes for table `scrap_bills`
--
ALTER TABLE `scrap_bills`
  ADD PRIMARY KEY (`scrap_bill_id`),
  ADD UNIQUE KEY `uq_scrap_bill_no` (`bill_no`),
  ADD KEY `idx_scrap_bill_client` (`client_id`),
  ADD KEY `idx_scrap_bill_date` (`bill_date`);

--
-- Indexes for table `scrap_bill_challans`
--
ALTER TABLE `scrap_bill_challans`
  ADD PRIMARY KEY (`scrap_bill_challan_id`),
  ADD UNIQUE KEY `uq_scrap_bill_challan` (`challan_id`),
  ADD KEY `idx_scrap_bill_challans_bill` (`scrap_bill_id`);

--
-- Indexes for table `site_master`
--
ALTER TABLE `site_master`
  ADD PRIMARY KEY (`site_id`),
  ADD KEY `idx_site_client` (`client_id`);

--
-- Indexes for table `vehicle_master`
--
ALTER TABLE `vehicle_master`
  ADD PRIMARY KEY (`vehicle_id`);

--
-- Indexes for table `vehicle_type_master`
--
ALTER TABLE `vehicle_type_master`
  ADD PRIMARY KEY (`vehicle_type_id`);

--
-- Indexes for table `work_orders`
--
ALTER TABLE `work_orders`
  ADD PRIMARY KEY (`work_order_id`),
  ADD UNIQUE KEY `work_order_no` (`work_order_no`),
  ADD KEY `idx_wo_site_client` (`site_id`,`client_id`),
  ADD KEY `idx_wo_bill_header` (`bill_header_id`);

--
-- Indexes for table `work_order_advance_details`
--
ALTER TABLE `work_order_advance_details`
  ADD PRIMARY KEY (`advance_id`),
  ADD KEY `idx_woad_work_order` (`work_order_id`);

--
-- Indexes for table `work_order_billing_terms`
--
ALTER TABLE `work_order_billing_terms`
  ADD PRIMARY KEY (`wobt_id`),
  ADD KEY `idx_wobt_wo_terms` (`work_order_id`,`billing_terms_id`);

--
-- Indexes for table `work_order_details`
--
ALTER TABLE `work_order_details`
  ADD PRIMARY KEY (`work_order_detail_id`),
  ADD KEY `idx_wo_active` (`work_order_id`,`is_active`),
  ADD KEY `idx_parent_detail` (`parent_detail_id`),
  ADD KEY `idx_wod_wo` (`work_order_id`),
  ADD KEY `idx_wod_window` (`window_no`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin`
--
ALTER TABLE `admin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=241;

--
-- AUTO_INCREMENT for table `app_errors`
--
ALTER TABLE `app_errors`
  MODIFY `error_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=229;

--
-- AUTO_INCREMENT for table `app_error_events`
--
ALTER TABLE `app_error_events`
  MODIFY `event_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=229;

--
-- AUTO_INCREMENT for table `bank_master`
--
ALTER TABLE `bank_master`
  MODIFY `bank_master_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `billing_terms_master`
--
ALTER TABLE `billing_terms_master`
  MODIFY `billing_terms_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `bill_advance_master`
--
ALTER TABLE `bill_advance_master`
  MODIFY `bill_advance_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `bill_edit_log`
--
ALTER TABLE `bill_edit_log`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `bill_entries`
--
ALTER TABLE `bill_entries`
  MODIFY `bill_entry_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=56;

--
-- AUTO_INCREMENT for table `bill_entry_details`
--
ALTER TABLE `bill_entry_details`
  MODIFY `bill_entry_details_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=264;

--
-- AUTO_INCREMENT for table `bill_entry_direct_challan`
--
ALTER TABLE `bill_entry_direct_challan`
  MODIFY `bill_entry_direct_challan_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `bill_footer_master`
--
ALTER TABLE `bill_footer_master`
  MODIFY `bill_footer_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `bill_header_master`
--
ALTER TABLE `bill_header_master`
  MODIFY `bill_header_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `bill_header_tax_master`
--
ALTER TABLE `bill_header_tax_master`
  MODIFY `bill_header_tax_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `bill_payment_details`
--
ALTER TABLE `bill_payment_details`
  MODIFY `payment_detail_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bill_summary`
--
ALTER TABLE `bill_summary`
  MODIFY `bill_summary_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=49;

--
-- AUTO_INCREMENT for table `bill_summary_challan`
--
ALTER TABLE `bill_summary_challan`
  MODIFY `bill_summary_challan_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=75;

--
-- AUTO_INCREMENT for table `bill_summary_details`
--
ALTER TABLE `bill_summary_details`
  MODIFY `bill_summary_details_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=303;

--
-- AUTO_INCREMENT for table `challans`
--
ALTER TABLE `challans`
  MODIFY `challan_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=82;

--
-- AUTO_INCREMENT for table `challan_details`
--
ALTER TABLE `challan_details`
  MODIFY `challan_detail_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=295;

--
-- AUTO_INCREMENT for table `challan_for_master`
--
ALTER TABLE `challan_for_master`
  MODIFY `challan_for_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- AUTO_INCREMENT for table `challan_notes_master`
--
ALTER TABLE `challan_notes_master`
  MODIFY `challan_notes_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `challan_packing_note`
--
ALTER TABLE `challan_packing_note`
  MODIFY `packing_note_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=148;

--
-- AUTO_INCREMENT for table `client_master`
--
ALTER TABLE `client_master`
  MODIFY `client_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `company_details_master`
--
ALTER TABLE `company_details_master`
  MODIFY `company_details_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `glass_type_master`
--
ALTER TABLE `glass_type_master`
  MODIFY `glass_type_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `gst_receipt_voucher`
--
ALTER TABLE `gst_receipt_voucher`
  MODIFY `gst_receipt_voucher_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `gst_receipt_voucher_details`
--
ALTER TABLE `gst_receipt_voucher_details`
  MODIFY `gst_receipt_voucher_details_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `master_challan_table_header`
--
ALTER TABLE `master_challan_table_header`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `money_receipt`
--
ALTER TABLE `money_receipt`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `proforma_invoice`
--
ALTER TABLE `proforma_invoice`
  MODIFY `proforma_invoice_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `proforma_invoice_details`
--
ALTER TABLE `proforma_invoice_details`
  MODIFY `proforma_invoice_details_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=40;

--
-- AUTO_INCREMENT for table `quotation_client_master`
--
ALTER TABLE `quotation_client_master`
  MODIFY `client_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `quotation_company_master`
--
ALTER TABLE `quotation_company_master`
  MODIFY `company_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `quotation_description`
--
ALTER TABLE `quotation_description`
  MODIFY `quotation_description_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=197;

--
-- AUTO_INCREMENT for table `quotation_details`
--
ALTER TABLE `quotation_details`
  MODIFY `quotation_details_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `quotation_extra_charges_field`
--
ALTER TABLE `quotation_extra_charges_field`
  MODIFY `quotation_extra_charges_field_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `quotation_long_footer`
--
ALTER TABLE `quotation_long_footer`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `quotation_long_heading_master`
--
ALTER TABLE `quotation_long_heading_master`
  MODIFY `heading_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `quotation_long_important_note_master`
--
ALTER TABLE `quotation_long_important_note_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `quotation_long_sections`
--
ALTER TABLE `quotation_long_sections`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `quotation_master`
--
ALTER TABLE `quotation_master`
  MODIFY `quotation_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `quotation_msg_master`
--
ALTER TABLE `quotation_msg_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `quotation_notes_master`
--
ALTER TABLE `quotation_notes_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `quotation_note_details`
--
ALTER TABLE `quotation_note_details`
  MODIFY `quotation_note_details_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `quotation_remarks_master`
--
ALTER TABLE `quotation_remarks_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `quotation_site_master`
--
ALTER TABLE `quotation_site_master`
  MODIFY `site_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `quotation_table_below_fields_master`
--
ALTER TABLE `quotation_table_below_fields_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `quotation_table_fields_master`
--
ALTER TABLE `quotation_table_fields_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `quotation_table_in_fill_material_master`
--
ALTER TABLE `quotation_table_in_fill_material_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `quotation_table_location_field_master`
--
ALTER TABLE `quotation_table_location_field_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `quotation_table_section_field_master`
--
ALTER TABLE `quotation_table_section_field_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `quotation_table_type_field_master`
--
ALTER TABLE `quotation_table_type_field_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `quotation_tail_details`
--
ALTER TABLE `quotation_tail_details`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `quotation_tail_list_master`
--
ALTER TABLE `quotation_tail_list_master`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `rbac_audit_log`
--
ALTER TABLE `rbac_audit_log`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `rbac_permissions`
--
ALTER TABLE `rbac_permissions`
  MODIFY `permission_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=507;

--
-- AUTO_INCREMENT for table `rbac_roles`
--
ALTER TABLE `rbac_roles`
  MODIFY `role_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=116;

--
-- AUTO_INCREMENT for table `scrap_bills`
--
ALTER TABLE `scrap_bills`
  MODIFY `scrap_bill_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `scrap_bill_challans`
--
ALTER TABLE `scrap_bill_challans`
  MODIFY `scrap_bill_challan_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `site_master`
--
ALTER TABLE `site_master`
  MODIFY `site_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `vehicle_master`
--
ALTER TABLE `vehicle_master`
  MODIFY `vehicle_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `vehicle_type_master`
--
ALTER TABLE `vehicle_type_master`
  MODIFY `vehicle_type_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `work_orders`
--
ALTER TABLE `work_orders`
  MODIFY `work_order_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `work_order_advance_details`
--
ALTER TABLE `work_order_advance_details`
  MODIFY `advance_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `work_order_billing_terms`
--
ALTER TABLE `work_order_billing_terms`
  MODIFY `wobt_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=210;

--
-- AUTO_INCREMENT for table `work_order_details`
--
ALTER TABLE `work_order_details`
  MODIFY `work_order_detail_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=78;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `app_error_events`
--
ALTER TABLE `app_error_events`
  ADD CONSTRAINT `fk_app_error_events_error` FOREIGN KEY (`error_id`) REFERENCES `app_errors` (`error_id`) ON DELETE CASCADE;

--
-- Constraints for table `bill_entries`
--
ALTER TABLE `bill_entries`
  ADD CONSTRAINT `fk_be_work_order` FOREIGN KEY (`work_order_id`) REFERENCES `work_orders` (`work_order_id`);

--
-- Constraints for table `bill_summary`
--
ALTER TABLE `bill_summary`
  ADD CONSTRAINT `fk_bsum_bill_entry` FOREIGN KEY (`bill_entry_id`) REFERENCES `bill_entries` (`bill_entry_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_bsum_terms` FOREIGN KEY (`billing_terms_id`) REFERENCES `billing_terms_master` (`billing_terms_id`);

--
-- Constraints for table `bill_summary_challan`
--
ALTER TABLE `bill_summary_challan`
  ADD CONSTRAINT `fk_bsc_challan` FOREIGN KEY (`challan_id`) REFERENCES `challans` (`challan_id`),
  ADD CONSTRAINT `fk_bsc_summary` FOREIGN KEY (`bill_summary_id`) REFERENCES `bill_summary` (`bill_summary_id`) ON DELETE CASCADE;

--
-- Constraints for table `bill_summary_details`
--
ALTER TABLE `bill_summary_details`
  ADD CONSTRAINT `fk_bsd2_summary` FOREIGN KEY (`bill_summary_id`) REFERENCES `bill_summary` (`bill_summary_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_bsd2_wod` FOREIGN KEY (`work_order_detail_id`) REFERENCES `work_order_details` (`work_order_detail_id`);

--
-- Constraints for table `bill_summary_detail_challan`
--
ALTER TABLE `bill_summary_detail_challan`
  ADD CONSTRAINT `fk_bsdc_challan` FOREIGN KEY (`challan_id`) REFERENCES `challans` (`challan_id`),
  ADD CONSTRAINT `fk_bsdc_detail` FOREIGN KEY (`bill_summary_details_id`) REFERENCES `bill_summary_details` (`bill_summary_details_id`) ON DELETE CASCADE;

--
-- Constraints for table `rbac_permissions`
--
ALTER TABLE `rbac_permissions`
  ADD CONSTRAINT `fk_perm_module` FOREIGN KEY (`module_key`) REFERENCES `rbac_modules` (`module_key`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `rbac_role_permissions`
--
ALTER TABLE `rbac_role_permissions`
  ADD CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `rbac_permissions` (`permission_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `rbac_roles` (`role_id`) ON DELETE CASCADE;

--
-- Constraints for table `rbac_user_overrides`
--
ALTER TABLE `rbac_user_overrides`
  ADD CONSTRAINT `fk_uo_perm` FOREIGN KEY (`permission_id`) REFERENCES `rbac_permissions` (`permission_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_uo_user` FOREIGN KEY (`user_id`) REFERENCES `admin` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `rbac_user_roles`
--
ALTER TABLE `rbac_user_roles`
  ADD CONSTRAINT `fk_ur_role` FOREIGN KEY (`role_id`) REFERENCES `rbac_roles` (`role_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ur_user` FOREIGN KEY (`user_id`) REFERENCES `admin` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
