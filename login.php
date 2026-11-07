<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    if (!empty($username) && !empty($password)) {
        $stmt = $conn->prepare("SELECT id, username, password, email, role FROM admin WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            // Plain-text password check
            if ($password === $user['password']) {
                // Deactivated accounts can't sign in (column exists once the RBAC migration has run).
                $active = true;
                try {
                    $st = $conn->prepare("SELECT is_active FROM admin WHERE id = ?");
                    $st->bind_param("i", $user['id']);
                    $st->execute();
                    $active = (int)($st->get_result()->fetch_assoc()['is_active'] ?? 1) === 1;
                    $st->close();
                } catch (Throwable $e) {
                    $active = true;
                }
                if (!$active) {
                    $_SESSION['error'] = "This account has been deactivated. Contact your administrator.";
                    header("Location: index.php");
                    exit();
                }

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];

                // Load this user's permissions now, and record the sign-in.
                Rbac::refresh();
                try {
                    $st = $conn->prepare("UPDATE admin SET last_login_at = NOW() WHERE id = ?");
                    $st->bind_param("i", $user['id']);
                    $st->execute();
                    $st->close();
                    Rbac::audit('login', ['target_type' => 'user', 'target_id' => $user['id']]);
                } catch (Throwable $e) {
                    // not migrated yet
                }

                // Dashboard, or the first page this user may open (e.g. quotation-only users).
                header("Location: " . (function_exists('rbac_landing_page') ? rbac_landing_page() : 'home.php'));
                exit();
            } else {
                $_SESSION['error'] = "Incorrect password.";
                header("Location: index.php");
                exit();
            }
        } else {
            $_SESSION['error'] = "No account found for that username.";
            header("Location: index.php");
            exit();
        }

        $stmt->close();
    } else {
        $_SESSION['error'] = "Both fields are required.";
        header("Location: index.php");
        exit();
    }
}

$conn->close();
