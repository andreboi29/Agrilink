<?php
// =============================================
// AGRILINK - ADMIN SETTINGS
// File: /AdminPages/admin_settings.php
// Full settings with database storage
// =============================================

session_start();
require_once '../Config/database.php';

// Check admin authentication
if (!isset($_SESSION['admin_loggedin']) || $_SESSION['admin_loggedin'] !== true) {
    header('Location: admin_login.php');
    exit();
}

$admin_id = $_SESSION['admin_id'];
$admin_username = $_SESSION['admin_username'] ?? 'Admin';
$admin_role = $_SESSION['admin_role'] ?? 'admin';

// =============================================
// HELPER FUNCTIONS
// =============================================
if (!function_exists('admin_db_query')) {
    function admin_db_query($sql, $params = []) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("DB Query Error: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('admin_db_single')) {
    function admin_db_single($sql, $params = []) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return null;
        }
    }
}

if (!function_exists('admin_db_execute')) {
    function admin_db_execute($sql, $params = []) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (Exception $e) {
            error_log("DB Execute Error: " . $e->getMessage());
            return false;
        }
    }
}

// =============================================
// ENSURE SETTINGS TABLE EXISTS
// =============================================
try {
    $pdo = Database::getConnection();
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS site_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) NOT NULL UNIQUE,
            setting_value TEXT DEFAULT NULL,
            setting_group VARCHAR(50) DEFAULT 'general',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Seed default settings if empty
    $count = admin_db_single("SELECT COUNT(*) as c FROM site_settings");
    if (intval($count['c'] ?? 0) === 0) {
        $defaults = [
            // General
            ['store_name', 'AgriLink', 'general'],
            ['store_tagline', 'Fresh Farm Products Marketplace', 'general'],
            ['contact_email', 'admin@agrilink.com', 'general'],
            ['contact_phone', '+63 912 345 6789', 'general'],
            ['store_address', 'Buenavista, Agusan del Norte, Philippines', 'general'],
            ['currency', 'PHP', 'general'],
            ['currency_symbol', '₱', 'general'],

            // Shipping
            ['enable_shipping', '1', 'shipping'],
            ['free_shipping_threshold', '500', 'shipping'],
            ['standard_shipping_rate', '50', 'shipping'],
            ['enable_free_shipping', '1', 'shipping'],

            // Tax
            ['enable_tax', '0', 'tax'],
            ['tax_rate', '12', 'tax'],
            ['tax_label', 'VAT', 'tax'],

            // Orders
            ['min_order_amount', '100', 'orders'],
            ['max_order_items', '50', 'orders'],
            ['order_prefix', 'ORD', 'orders'],
            ['auto_confirm_orders', '0', 'orders'],

            // Notifications
            ['email_notifications', '1', 'notifications'],
            ['new_order_notify', '1', 'notifications'],
            ['low_stock_notify', '1', 'notifications'],
            ['low_stock_threshold', '10', 'notifications'],
            ['new_user_notify', '1', 'notifications'],

            // Appearance
            ['primary_color', '#305f2a', 'appearance'],
            ['maintenance_mode', '0', 'system'],
            ['maintenance_message', 'We are currently performing maintenance. Please check back soon.', 'system'],
            ['allow_registration', '1', 'system'],
            ['require_email_verify', '0', 'system'],
        ];

        foreach ($defaults as $setting) {
            admin_db_execute(
                "INSERT IGNORE INTO site_settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)",
                $setting
            );
        }
    }
} catch (Exception $e) {
    error_log("Settings table setup: " . $e->getMessage());
}

// =============================================
// GET/SET SETTINGS HELPERS
// =============================================
function get_setting($key, $default = '') {
    $row = admin_db_single("SELECT setting_value FROM site_settings WHERE setting_key = ?", [$key]);
    return $row ? ($row['setting_value'] ?? $default) : $default;
}

function set_setting($key, $value, $group = 'general') {
    $exists = admin_db_single("SELECT id FROM site_settings WHERE setting_key = ?", [$key]);
    if ($exists) {
        return admin_db_execute("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?", [$value, $key]);
    } else {
        return admin_db_execute(
            "INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)",
            [$key, $value, $group]
        );
    }
}

// =============================================
// GET ADMIN INFO
// =============================================
$admin_info = admin_db_single("SELECT * FROM admins WHERE id = ?", [$admin_id]);
$admin_name = $admin_info['full_name'] ?? $admin_username;
$admin_email = $admin_info['email'] ?? '';
$admin_initials = strtoupper(substr($admin_name, 0, 1));

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => ''];

    switch ($_POST['action']) {

        // --- SAVE GENERAL SETTINGS ---
        case 'save_general':
            $fields = [
                'store_name' => trim($_POST['store_name'] ?? ''),
                'store_tagline' => trim($_POST['store_tagline'] ?? ''),
                'contact_email' => trim($_POST['contact_email'] ?? ''),
                'contact_phone' => trim($_POST['contact_phone'] ?? ''),
                'store_address' => trim($_POST['store_address'] ?? ''),
                'currency' => trim($_POST['currency'] ?? 'PHP'),
                'currency_symbol' => trim($_POST['currency_symbol'] ?? '₱'),
            ];

            if (empty($fields['store_name'])) {
                $response['message'] = 'Store name is required.';
                break;
            }

            foreach ($fields as $key => $value) {
                set_setting($key, $value, 'general');
            }

            $response['success'] = true;
            $response['message'] = 'General settings saved!';
            break;

        // --- SAVE SHIPPING SETTINGS ---
        case 'save_shipping':
            set_setting('enable_shipping', isset($_POST['enable_shipping']) ? '1' : '0', 'shipping');
            set_setting('enable_free_shipping', isset($_POST['enable_free_shipping']) ? '1' : '0', 'shipping');
            set_setting('free_shipping_threshold', floatval($_POST['free_shipping_threshold'] ?? 500), 'shipping');
            set_setting('standard_shipping_rate', floatval($_POST['standard_shipping_rate'] ?? 50), 'shipping');

            $response['success'] = true;
            $response['message'] = 'Shipping settings saved!';
            break;

        // --- SAVE TAX SETTINGS ---
        case 'save_tax':
            set_setting('enable_tax', isset($_POST['enable_tax']) ? '1' : '0', 'tax');
            set_setting('tax_rate', floatval($_POST['tax_rate'] ?? 12), 'tax');
            set_setting('tax_label', trim($_POST['tax_label'] ?? 'VAT'), 'tax');

            $response['success'] = true;
            $response['message'] = 'Tax settings saved!';
            break;

        // --- SAVE ORDER SETTINGS ---
        case 'save_orders':
            set_setting('min_order_amount', floatval($_POST['min_order_amount'] ?? 0), 'orders');
            set_setting('max_order_items', intval($_POST['max_order_items'] ?? 50), 'orders');
            set_setting('order_prefix', trim($_POST['order_prefix'] ?? 'ORD'), 'orders');
            set_setting('auto_confirm_orders', isset($_POST['auto_confirm_orders']) ? '1' : '0', 'orders');

            $response['success'] = true;
            $response['message'] = 'Order settings saved!';
            break;

        // --- SAVE NOTIFICATION SETTINGS ---
        case 'save_notifications':
            set_setting('email_notifications', isset($_POST['email_notifications']) ? '1' : '0', 'notifications');
            set_setting('new_order_notify', isset($_POST['new_order_notify']) ? '1' : '0', 'notifications');
            set_setting('low_stock_notify', isset($_POST['low_stock_notify']) ? '1' : '0', 'notifications');
            set_setting('low_stock_threshold', intval($_POST['low_stock_threshold'] ?? 10), 'notifications');
            set_setting('new_user_notify', isset($_POST['new_user_notify']) ? '1' : '0', 'notifications');

            $response['success'] = true;
            $response['message'] = 'Notification settings saved!';
            break;

        // --- SAVE SYSTEM SETTINGS ---
        case 'save_system':
            set_setting('maintenance_mode', isset($_POST['maintenance_mode']) ? '1' : '0', 'system');
            set_setting('maintenance_message', trim($_POST['maintenance_message'] ?? ''), 'system');
            set_setting('allow_registration', isset($_POST['allow_registration']) ? '1' : '0', 'system');
            set_setting('require_email_verify', isset($_POST['require_email_verify']) ? '1' : '0', 'system');

            $response['success'] = true;
            $response['message'] = 'System settings saved!';
            break;

        // --- UPDATE ADMIN PROFILE ---
        case 'update_profile':
            $name = trim($_POST['admin_name'] ?? '');
            $email = trim($_POST['admin_email'] ?? '');

            if (empty($name) || empty($email)) {
                $response['message'] = 'Name and email are required.';
                break;
            }

            admin_db_execute(
                "UPDATE admins SET full_name = ?, email = ? WHERE id = ?",
                [$name, $email, $admin_id]
            );

            $_SESSION['admin_username'] = $name;
            $response['success'] = true;
            $response['message'] = 'Profile updated!';
            break;

        // --- CHANGE PASSWORD ---
        case 'change_password':
            $current = trim($_POST['current_password'] ?? '');
            $new_pass = trim($_POST['new_password'] ?? '');
            $confirm = trim($_POST['confirm_password'] ?? '');

            if (empty($current) || empty($new_pass) || empty($confirm)) {
                $response['message'] = 'All password fields are required.';
                break;
            }

            if ($new_pass !== $confirm) {
                $response['message'] = 'New passwords do not match.';
                break;
            }

            if (strlen($new_pass) < 6) {
                $response['message'] = 'Password must be at least 6 characters.';
                break;
            }

            // Verify current password
            $admin = admin_db_single("SELECT password FROM admins WHERE id = ?", [$admin_id]);
            if (!$admin || !password_verify($current, $admin['password'])) {
                $response['message'] = 'Current password is incorrect.';
                break;
            }

            $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
            admin_db_execute("UPDATE admins SET password = ? WHERE id = ?", [$hashed, $admin_id]);

            $response['success'] = true;
            $response['message'] = 'Password changed successfully!';
            break;

        // --- RESET SETTINGS ---
        case 'reset_settings':
            admin_db_execute("DELETE FROM site_settings");

            $response['success'] = true;
            $response['message'] = 'Settings reset! Page will reload.';
            break;

        // --- LOGOUT ---
        case 'logout':
            session_unset();
            session_destroy();
            $response['success'] = true;
            break;

        default:
            $response['message'] = 'Invalid action.';
    }

    echo json_encode($response);
    exit();
}

// =============================================
// LOAD ALL SETTINGS
// =============================================
$settings = [];
$all_settings = admin_db_query("SELECT setting_key, setting_value FROM site_settings");
foreach ($all_settings as $s) {
    $settings[$s['setting_key']] = $s['setting_value'];
}

// Helper to get setting with default
function s($key, $default = '') {
    global $settings;
    return $settings[$key] ?? $default;
}

// Sidebar counts
$total_products = intval(admin_db_single("SELECT COUNT(*) as c FROM products")['c'] ?? 0);
$total_users = intval(admin_db_single("SELECT COUNT(*) as c FROM users")['c'] ?? 0);
$pending_orders = intval(admin_db_single("SELECT COUNT(*) as c FROM orders WHERE status = 'pending'")['c'] ?? 0);
$total_categories = intval(admin_db_single("SELECT COUNT(*) as c FROM categories")['c'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Settings</title>
    <style>
        * {
            margin: 0; padding: 0; box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
               body { min-height: 100vh; background: #f0f2f5; color: #333; padding-top: 70px; }

        /* Logo Bar */
        .logo-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px 30px;
            background: #94A949;
            border-bottom: 1px solid #44742e;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.1);
        }
        .logo-left, .logo-right {
            display: flex;
            height: 50px;
            align-items: center;
        }
        .logo-img {
            height: 50px;
            width: auto;
            object-fit: contain;
        }
        .agri-logo {
            height: 50px;
            width: auto;
            margin-top: 6px;
            object-fit: contain;
        }
        .site-title { margin-left: 15px; font-size: 20px; font-weight: 600; color: white; }
        .admin-badge {
            background: #f39c12; color: white; padding: 3px 10px;
            border-radius: 12px; font-size: 11px; font-weight: 700; margin-left: 10px;
        }

        /* Layout */
        .dashboard-layout { display: flex; min-height: calc(100vh - 70px); }

        /* Sidebar */
        .sidebar {
            width: 250px; background: #94A949; padding: 20px 0;
            display: flex; flex-direction: column; flex-shrink: 0;
            position: fixed; top: 70px; bottom: 0; left: 0;
            overflow-y: auto; z-index: 900;
        }
        .sidebar-profile {
            padding: 20px; margin: 0 15px 20px;
            background: rgba(255,255,255,0.08); border-radius: 12px;
            display: flex; align-items: center; gap: 12px;
        }
        .sidebar-avatar {
            width: 45px; height: 45px; border-radius: 50%;
            background: white; color: #305f2a; display: flex;
            align-items: center; justify-content: center;
            font-size: 20px; font-weight: 700; flex-shrink: 0;
        }
        .sidebar-name { color: white; font-weight: 600; font-size: 15px; }
        .sidebar-role { color: rgba(255,255,255,0.6); font-size: 12px; }
        .nav-label {
            color: rgba(255,255,255,0.4); font-size: 11px;
            text-transform: uppercase; letter-spacing: 1.5px;
            padding: 15px 25px 8px; font-weight: 600;
        }
        .nav-item {
            display: flex; align-items: center; gap: 12px;
            padding: 11px 25px; color: rgba(255,255,255,0.75);
            text-decoration: none; transition: all 0.2s;
            font-size: 14px; font-weight: 500; border-left: 3px solid transparent;
        }
        .nav-item:hover {
            background: rgba(255,255,255,0.08); color: white;
            border-left-color: rgba(255,255,255,0.3);
        }
        .nav-item.active {
            background: rgba(255,255,255,0.12); color: white;
            border-left-color: #4CAF50;
        }
        .nav-item .icon { font-size: 18px; width: 24px; text-align: center; }
        .nav-item .badge {
            margin-left: auto; background: #FF5722; color: white;
            font-size: 11px; padding: 2px 8px; border-radius: 10px; font-weight: 700;
        }
        .sidebar-footer { margin-top: auto; padding: 15px; }
        .logout-btn {
            display: flex; align-items: center; gap: 10px;
            padding: 12px 20px; background: rgba(244,67,54,0.15);
            color: white; border: none; border-radius: 10px;
            cursor: pointer; font-size: 14px; font-weight: 600;
            width: 100%; transition: all 0.3s;
        }
        .logout-btn:hover { background: rgba(244,67,54,0.25); color: #ff4444; }

        /* Main Content */
        .main-content {
            flex: 1; margin-left: 250px; padding: 25px;
            min-height: calc(100vh - 70px);
        }

        /* Page Header */
        .page-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 25px; flex-wrap: wrap; gap: 15px;
        }
        .page-title { color: #2d501f; font-size: 26px; font-weight: 700; }
        .page-subtitle { color: #888; font-size: 14px; margin-top: 3px; }

        /* Settings Tabs */
        .settings-tabs {
            display: flex; gap: 5px; margin-bottom: 25px;
            background: white; padding: 6px; border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            overflow-x: auto; flex-wrap: wrap;
        }
        .tab-btn {
            padding: 10px 18px; border: none; border-radius: 8px;
            background: transparent; cursor: pointer; font-size: 13px;
            font-weight: 600; color: #666; transition: all 0.3s;
            display: flex; align-items: center; gap: 6px; white-space: nowrap;
        }
        .tab-btn:hover { background: #f5f5f5; color: #305f2a; }
        .tab-btn.active { background: #305f2a; color: white; }

        /* Settings Sections */
        .settings-section {
            display: none; animation: fadeIn 0.3s ease;
        }
        .settings-section.active { display: block; }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Settings Card */
        .settings-card {
            background: white; border-radius: 15px; overflow: hidden;
            box-shadow: 0 3px 15px rgba(0,0,0,0.06); margin-bottom: 20px;
        }
        .card-header {
            padding: 20px 25px; border-bottom: 1px solid #f0f0f0;
            display: flex; justify-content: space-between; align-items: center;
        }
        .card-title { color: #2d501f; font-size: 18px; font-weight: 700; }
        .card-subtitle { color: #888; font-size: 13px; margin-top: 3px; }
        .card-body { padding: 25px; }

        /* Form */
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
        .form-group { margin-bottom: 18px; }
        .form-label {
            display: block; color: #2d501f; font-weight: 600;
            font-size: 14px; margin-bottom: 6px;
        }
        .form-label .hint { color: #888; font-weight: 400; font-size: 12px; }
        .form-input, .form-select, .form-textarea {
            width: 100%; padding: 10px 14px; border: 2px solid #e0e0e0;
            border-radius: 8px; font-size: 14px; transition: border-color 0.3s;
            font-family: inherit;
        }
        .form-input:focus, .form-select:focus, .form-textarea:focus {
            outline: none; border-color: #305f2a;
        }
        .form-textarea { resize: vertical; min-height: 80px; }
        .form-hint { color: #888; font-size: 12px; margin-top: 4px; }

        /* Toggle Switch */
        .toggle-group {
            display: flex; align-items: center; justify-content: space-between;
            padding: 14px 0; border-bottom: 1px solid #f5f5f5;
        }
        .toggle-group:last-child { border-bottom: none; }
        .toggle-info { flex: 1; }
        .toggle-label { font-weight: 600; color: #333; font-size: 14px; }
        .toggle-desc { color: #888; font-size: 12px; margin-top: 2px; }
        .toggle-switch {
            position: relative; width: 50px; height: 26px; flex-shrink: 0;
        }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .toggle-slider {
            position: absolute; cursor: pointer; top: 0; left: 0;
            right: 0; bottom: 0; background: #ccc; border-radius: 26px;
            transition: 0.3s;
        }
        .toggle-slider:before {
            content: ""; position: absolute; height: 20px; width: 20px;
            left: 3px; bottom: 3px; background: white; border-radius: 50%;
            transition: 0.3s;
        }
        .toggle-switch input:checked + .toggle-slider { background: #305f2a; }
        .toggle-switch input:checked + .toggle-slider:before { transform: translateX(24px); }

        /* Danger Zone */
        .danger-zone {
            border: 2px solid #ffcdd2; border-radius: 12px;
            padding: 20px; margin-top: 20px;
        }
        .danger-title { color: #c62828; font-size: 16px; font-weight: 700; margin-bottom: 8px; }
        .danger-desc { color: #888; font-size: 13px; margin-bottom: 15px; }
        .danger-actions { display: flex; gap: 10px; flex-wrap: wrap; }

        /* Buttons */
        .btn {
            padding: 10px 22px; border: none; border-radius: 8px;
            font-size: 14px; font-weight: 600; cursor: pointer;
            transition: all 0.3s; display: inline-flex; align-items: center; gap: 6px;
        }
        .btn-primary { background: #305f2a; color: white; }
        .btn-primary:hover { background: #2d501f; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(48,95,42,0.3); }
        .btn-outline { background: white; color: #666; border: 2px solid #e0e0e0; }
        .btn-outline:hover { border-color: #305f2a; color: #305f2a; }
        .btn-danger { background: #c62828; color: white; }
        .btn-danger:hover { background: #b71c1c; }
        .btn-warning { background: #ff9800; color: white; }
        .btn-warning:hover { background: #f57c00; }

        /* Save Bar */
        .save-bar {
            display: flex; justify-content: flex-end; gap: 10px;
            padding: 15px 0; margin-top: 10px;
        }

        /* Profile Card */
        .profile-header {
            display: flex; align-items: center; gap: 20px;
            padding: 25px; background: linear-gradient(135deg, #305f2a, #4CAF50);
            border-radius: 15px 15px 0 0; color: white;
        }
        .profile-avatar {
            width: 80px; height: 80px; border-radius: 50%;
            background: white; color: #305f2a; display: flex;
            align-items: center; justify-content: center;
            font-size: 36px; font-weight: 700; flex-shrink: 0;
        }
        .profile-name { font-size: 22px; font-weight: 700; }
        .profile-email { opacity: 0.8; font-size: 14px; margin-top: 3px; }
        .profile-role {
            display: inline-block; background: rgba(255,255,255,0.2);
            padding: 3px 12px; border-radius: 10px; font-size: 12px;
            margin-top: 6px;
        }

        /* System Info */
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .info-item {
            background: #f8faf7; padding: 12px; border-radius: 8px;
            border-left: 3px solid #305f2a;
        }
        .info-label { color: #888; font-size: 11px; text-transform: uppercase; margin-bottom: 3px; }
        .info-value { color: #2d501f; font-size: 15px; font-weight: 600; }

        /* Maintenance Banner */
        .maintenance-banner {
            background: #fff3cd; border: 1px solid #ffc107; border-radius: 10px;
            padding: 12px 18px; margin-bottom: 20px; display: flex;
            align-items: center; gap: 10px; font-size: 14px; color: #856404;
        }

        /* Toast */
        .toast {
            position: fixed; bottom: 30px; right: 30px;
            background: #305f2a; color: white; padding: 15px 25px;
            border-radius: 10px; box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            z-index: 10000; display: none; font-weight: 600; max-width: 400px;
        }
        .toast.error { background: #c62828; }
        .toast.warning { background: #ff9800; }

        /* Footer */
        .admin-footer {
            text-align: center; padding: 20px; color: #888;
            font-size: 13px; border-top: 1px solid #e8f0e6; margin-top: 20px;
        }

        /* Mobile */
        .mobile-menu-btn {
            display: none; background: none; border: none;
            color: white; font-size: 24px; cursor: pointer; padding: 5px;
        }
        @media (max-width: 1024px) {
            .form-row { grid-template-columns: 1fr; }
            .info-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 768px) {
            .sidebar {
                position: fixed; left: -250px; transition: left 0.3s ease;
                top: 70px; bottom: 0; z-index: 950;
            }
            .sidebar.open { left: 0; }
            .sidebar-overlay {
                display: none; position: fixed; top: 70px; left: 0;
                               right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 940;
            }
            .sidebar-overlay.show { display: block; }
            .main-content { margin-left: 0; padding: 15px; }
            .mobile-menu-btn { display: block; }
            .page-header { flex-direction: column; align-items: flex-start; }
            .settings-tabs { flex-wrap: nowrap; overflow-x: auto; }
            .profile-header { flex-direction: column; text-align: center; }
        }
        @media (max-width: 480px) {
            .logo-bar { padding: 10px 15px; }
            .logo-img { height: 35px; }
            body { padding-top: 60px; }
            .sidebar { top: 60px; }
            .tab-btn { padding: 8px 12px; font-size: 12px; }
        }
    </style>
</head>
<body>
    <!-- Logo Bar -->
    <div class="logo-bar">
        <div class="logo-left">
            <button class="mobile-menu-btn" onclick="toggleSidebar()">☰</button>
             <img src="../pictures/agrilink.png" alt="AgriLink Logo" class="agri-logo">
        </div>
        <div class="logo-right">
        </div>
    </div>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <div class="dashboard-layout">
        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-profile">
                <div class="sidebar-avatar"><?php echo htmlspecialchars($admin_initials); ?></div>
                <div>
                    <div class="sidebar-name"><?php echo htmlspecialchars($admin_name); ?></div>
                    <div class="sidebar-role"><?php echo ucfirst($admin_role); ?></div>
                </div>
            </div>

            <div class="nav-label">Main Menu</div>
            <a href="admin_dashboard.php" class="nav-item">
                <span class="icon">📊</span> Dashboard
            </a>
            <a href="admin_products.php" class="nav-item">
                <span class="icon">📦</span> Products
                <span class="badge" style="background:#FF9800;"><?php echo $total_products; ?></span>
            </a>
            <a href="admin_orders.php" class="nav-item">
                <span class="icon">📋</span> Orders
                <?php if ($pending_orders > 0): ?>
                <span class="badge"><?php echo $pending_orders; ?></span>
                <?php endif; ?>
            </a>
            <a href="admin_users.php" class="nav-item">
                <span class="icon">👥</span> Users
                <span class="badge" style="background:#9C27B0;"><?php echo $total_users; ?></span>
            </a>

            <div class="nav-label">Management</div>
            <a href="admin_reports.php" class="nav-item">
                <span class="icon">📈</span> Reports
            </a>
            <a href="admin_settings.php" class="nav-item active">
                <span class="icon">⚙️</span> Settings
            </a>

            <div class="sidebar-footer">
                <button class="logout-btn" onclick="adminLogout()">🚪 Logout</button>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Maintenance Banner -->
            <?php if (s('maintenance_mode', '0') === '1'): ?>
            <div class="maintenance-banner">
                ⚠️ <strong>Maintenance Mode is ON</strong> — Your store is currently not accessible to users.
            </div>
            <?php endif; ?>

            <!-- Page Header -->
            <div class="page-header">
                <div>
                    <div class="page-title">⚙️ Settings</div>
                    <div class="page-subtitle">Configure your store, shipping, payments, and system preferences</div>
                </div>
            </div>

            <!-- Settings Tabs -->
            <div class="settings-tabs">
                <button class="tab-btn active" onclick="switchTab('general')">🏪 General</button>
                <button class="tab-btn" onclick="switchTab('shipping')">🚚 Shipping</button>
                <button class="tab-btn" onclick="switchTab('tax')">💰 Tax</button>
                <button class="tab-btn" onclick="switchTab('orders')">📋 Orders</button>
                <button class="tab-btn" onclick="switchTab('notifications')">🔔 Notifications</button>
                <button class="tab-btn" onclick="switchTab('profile')">👤 Profile</button>
                <button class="tab-btn" onclick="switchTab('system')">🔧 System</button>
            </div>

            <!-- =============================================
                 GENERAL SETTINGS TAB
                 ============================================= -->
            <div class="settings-section active" id="tab-general">
                <div class="settings-card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">🏪 General Settings</div>
                            <div class="card-subtitle">Basic store information</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Store Name <span style="color:#c62828;">*</span></label>
                                <input type="text" class="form-input" id="store_name"
                                       value="<?php echo htmlspecialchars(s('store_name', 'AgriLink')); ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Tagline</label>
                                <input type="text" class="form-input" id="store_tagline"
                                       value="<?php echo htmlspecialchars(s('store_tagline', '')); ?>"
                                       placeholder="Fresh Farm Products Marketplace">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Contact Email <span style="color:#c62828;">*</span></label>
                                <input type="email" class="form-input" id="contact_email"
                                       value="<?php echo htmlspecialchars(s('contact_email', '')); ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Contact Phone</label>
                                <input type="text" class="form-input" id="contact_phone"
                                       value="<?php echo htmlspecialchars(s('contact_phone', '')); ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Store Address</label>
                            <textarea class="form-textarea" id="store_address" rows="2"><?php echo htmlspecialchars(s('store_address', '')); ?></textarea>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Currency</label>
                                <select class="form-select" id="currency">
                                    <option value="PHP" <?php echo s('currency') === 'PHP' ? 'selected' : ''; ?>>PHP - Philippine Peso</option>
                                    <option value="USD" <?php echo s('currency') === 'USD' ? 'selected' : ''; ?>>USD - US Dollar</option>
                                    <option value="EUR" <?php echo s('currency') === 'EUR' ? 'selected' : ''; ?>>EUR - Euro</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Currency Symbol</label>
                                <input type="text" class="form-input" id="currency_symbol"
                                       value="<?php echo htmlspecialchars(s('currency_symbol', '₱')); ?>"
                                       maxlength="5" style="width:80px;">
                            </div>
                        </div>

                        <div class="save-bar">
                            <button class="btn btn-primary" onclick="saveGeneral()">💾 Save General Settings</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- =============================================
                 SHIPPING SETTINGS TAB
                 ============================================= -->
            <div class="settings-section" id="tab-shipping">
                <div class="settings-card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">🚚 Shipping Settings</div>
                            <div class="card-subtitle">Configure delivery and shipping options</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">Enable Shipping</div>
                                <div class="toggle-desc">Allow shipping for orders</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="enable_shipping"
                                       <?php echo s('enable_shipping', '1') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">Enable Free Shipping</div>
                                <div class="toggle-desc">Offer free shipping above a threshold</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="enable_free_shipping"
                                       <?php echo s('enable_free_shipping', '1') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="form-row" style="margin-top:20px;">
                            <div class="form-group">
                                <label class="form-label">Free Shipping Threshold (<?php echo htmlspecialchars(s('currency_symbol', '₱')); ?>)</label>
                                <input type="number" class="form-input" id="free_shipping_threshold"
                                       value="<?php echo htmlspecialchars(s('free_shipping_threshold', '500')); ?>"
                                       min="0" step="0.01">
                                <div class="form-hint">Orders above this amount get free shipping</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Standard Shipping Rate (<?php echo htmlspecialchars(s('currency_symbol', '₱')); ?>)</label>
                                <input type="number" class="form-input" id="standard_shipping_rate"
                                       value="<?php echo htmlspecialchars(s('standard_shipping_rate', '50')); ?>"
                                       min="0" step="0.01">
                                <div class="form-hint">Default shipping cost per order</div>
                            </div>
                        </div>

                        <div class="save-bar">
                            <button class="btn btn-primary" onclick="saveShipping()">💾 Save Shipping Settings</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- =============================================
                 TAX SETTINGS TAB
                 ============================================= -->
            <div class="settings-section" id="tab-tax">
                <div class="settings-card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">💰 Tax Settings</div>
                            <div class="card-subtitle">Configure tax calculation</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">Enable Tax Calculation</div>
                                <div class="toggle-desc">Apply tax to orders automatically</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="enable_tax"
                                       <?php echo s('enable_tax', '0') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="form-row" style="margin-top:20px;">
                            <div class="form-group">
                                <label class="form-label">Tax Rate (%)</label>
                                <input type="number" class="form-input" id="tax_rate"
                                       value="<?php echo htmlspecialchars(s('tax_rate', '12')); ?>"
                                       min="0" max="100" step="0.01">
                                <div class="form-hint">Philippine VAT is 12%</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Tax Label</label>
                                <input type="text" class="form-input" id="tax_label"
                                       value="<?php echo htmlspecialchars(s('tax_label', 'VAT')); ?>"
                                       placeholder="e.g. VAT, GST, Sales Tax">
                            </div>
                        </div>

                        <div class="save-bar">
                            <button class="btn btn-primary" onclick="saveTax()">💾 Save Tax Settings</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- =============================================
                 ORDER SETTINGS TAB
                 ============================================= -->
            <div class="settings-section" id="tab-orders">
                <div class="settings-card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">📋 Order Settings</div>
                            <div class="card-subtitle">Configure order processing rules</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Minimum Order Amount (<?php echo htmlspecialchars(s('currency_symbol', '₱')); ?>)</label>
                                <input type="number" class="form-input" id="min_order_amount"
                                       value="<?php echo htmlspecialchars(s('min_order_amount', '100')); ?>"
                                       min="0" step="0.01">
                            </div>
                                                        <div class="form-group">
                                <label class="form-label">Max Items Per Order</label>
                                <input type="number" class="form-input" id="max_order_items"
                                       value="<?php echo htmlspecialchars(s('max_order_items', '50')); ?>"
                                       min="1" max="999">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Order Number Prefix</label>
                                <input type="text" class="form-input" id="order_prefix"
                                       value="<?php echo htmlspecialchars(s('order_prefix', 'ORD')); ?>"
                                       maxlength="10" placeholder="e.g. ORD, AGR">
                                <div class="form-hint">Orders will be numbered like ORD-00001</div>
                            </div>
                        </div>

                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">Auto-Confirm Orders</div>
                                <div class="toggle-desc">Automatically confirm new orders without manual review</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="auto_confirm_orders"
                                       <?php echo s('auto_confirm_orders', '0') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="save-bar">
                            <button class="btn btn-primary" onclick="saveOrders()">💾 Save Order Settings</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- =============================================
                 NOTIFICATION SETTINGS TAB
                 ============================================= -->
            <div class="settings-section" id="tab-notifications">
                <div class="settings-card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">🔔 Notification Settings</div>
                            <div class="card-subtitle">Configure email and alert preferences</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">Email Notifications</div>
                                <div class="toggle-desc">Enable email notifications for admin events</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="email_notifications"
                                       <?php echo s('email_notifications', '1') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">New Order Alerts</div>
                                <div class="toggle-desc">Get notified when a new order is placed</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="new_order_notify"
                                       <?php echo s('new_order_notify', '1') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">Low Stock Alerts</div>
                                <div class="toggle-desc">Get notified when product stock is low</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="low_stock_notify"
                                       <?php echo s('low_stock_notify', '1') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="form-group" style="margin-top:15px;">
                            <label class="form-label">Low Stock Threshold</label>
                            <input type="number" class="form-input" id="low_stock_threshold"
                                   value="<?php echo htmlspecialchars(s('low_stock_threshold', '10')); ?>"
                                   min="1" max="999" style="max-width:200px;">
                            <div class="form-hint">Alert when product stock falls below this number</div>
                        </div>

                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">New User Registration Alerts</div>
                                <div class="toggle-desc">Get notified when a new user registers</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="new_user_notify"
                                       <?php echo s('new_user_notify', '1') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="save-bar">
                            <button class="btn btn-primary" onclick="saveNotifications()">💾 Save Notification Settings</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- =============================================
                 PROFILE TAB
                 ============================================= -->
            <div class="settings-section" id="tab-profile">
                <!-- Profile Header -->
                <div class="settings-card" style="overflow:hidden;">
                    <div class="profile-header">
                        <div class="profile-avatar"><?php echo htmlspecialchars($admin_initials); ?></div>
                        <div>
                            <div class="profile-name"><?php echo htmlspecialchars($admin_name); ?></div>
                            <div class="profile-email"><?php echo htmlspecialchars($admin_email); ?></div>
                            <div class="profile-role">👑 <?php echo ucfirst($admin_role); ?></div>
                        </div>
                    </div>
                    <div class="card-body">
                        <h3 style="color:#2d501f;margin-bottom:15px;font-size:16px;">✏️ Edit Profile</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Full Name</label>
                                <input type="text" class="form-input" id="admin_name"
                                       value="<?php echo htmlspecialchars($admin_name); ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-input" id="admin_email"
                                       value="<?php echo htmlspecialchars($admin_email); ?>">
                            </div>
                        </div>

                        <div class="save-bar">
                            <button class="btn btn-primary" onclick="saveProfile()">💾 Update Profile</button>
                        </div>
                    </div>
                </div>

                <!-- Change Password -->
                <div class="settings-card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">🔒 Change Password</div>
                            <div class="card-subtitle">Update your admin password</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label class="form-label">Current Password</label>
                            <input type="password" class="form-input" id="current_password"
                                   placeholder="Enter current password" style="max-width:400px;">
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">New Password</label>
                                <input type="password" class="form-input" id="new_password"
                                       placeholder="Minimum 6 characters">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Confirm New Password</label>
                                <input type="password" class="form-input" id="confirm_password"
                                       placeholder="Re-enter new password">
                            </div>
                        </div>

                        <div class="save-bar">
                            <button class="btn btn-warning" onclick="changePassword()">🔒 Change Password</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- =============================================
                 SYSTEM SETTINGS TAB
                 ============================================= -->
            <div class="settings-section" id="tab-system">
                <div class="settings-card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">🔧 System Settings</div>
                            <div class="card-subtitle">Advanced system configuration</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">🚧 Maintenance Mode</div>
                                <div class="toggle-desc">Take the store offline for maintenance</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="maintenance_mode"
                                       <?php echo s('maintenance_mode', '0') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="form-group" style="margin-top:15px;">
                            <label class="form-label">Maintenance Message</label>
                            <textarea class="form-textarea" id="maintenance_message" rows="3"
                                      placeholder="Message shown to visitors during maintenance..."><?php echo htmlspecialchars(s('maintenance_message', '')); ?></textarea>
                        </div>

                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">👤 Allow User Registration</div>
                                <div class="toggle-desc">Allow new users to create accounts</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="allow_registration"
                                       <?php echo s('allow_registration', '1') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="toggle-group">
                            <div class="toggle-info">
                                <div class="toggle-label">📧 Require Email Verification</div>
                                <div class="toggle-desc">Users must verify email before accessing the store</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="require_email_verify"
                                       <?php echo s('require_email_verify', '0') === '1' ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>

                        <div class="save-bar">
                            <button class="btn btn-primary" onclick="saveSystem()">💾 Save System Settings</button>
                        </div>
                    </div>
                </div>

                <!-- System Info -->
                <div class="settings-card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">ℹ️ System Information</div>
                            <div class="card-subtitle">Current system status</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label">PHP Version</div>
                                <div class="info-value"><?php echo phpversion(); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Server</div>
                                <div class="info-value"><?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'; ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Database</div>
                                <div class="info-value">MySQL <?php
                                    try { echo Database::getConnection()->getAttribute(PDO::ATTR_SERVER_VERSION); }
                                    catch(Exception $e) { echo 'N/A'; }
                                ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Total Products</div>
                                <div class="info-value"><?php echo $total_products; ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Total Users</div>
                                <div class="info-value"><?php echo $total_users; ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Total Categories</div>
                                <div class="info-value"><?php echo $total_categories; ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Danger Zone -->
                <div class="settings-card">
                    <div class="card-header">
                        <div>
                            <div class="card-title" style="color:#c62828;">⚠️ Danger Zone</div>
                            <div class="card-subtitle">Irreversible actions — proceed with caution</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="danger-zone">
                            <div class="danger-title">Reset All Settings</div>
                            <div class="danger-desc">This will reset all settings to their default values. This action cannot be undone.</div>
                            <div class="danger-actions">
                                <button class="btn btn-danger" onclick="resetSettings()">🔄 Reset All Settings</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="admin-footer">
                AgriLink Admin Panel © <?php echo date('Y'); ?> | Buenavista, Agusan del Norte
            </div>
        </div>
    </div>

    <!-- Toast -->
    <div class="toast" id="toast"></div>

    <script>
        // =============================================
        // TOAST
        // =============================================
        function showToast(message, type = 'success') {
            const toast = document.getElementById('toast');
            if (!toast) return;
            toast.textContent = message;
            toast.className = 'toast' + (type === 'error' ? ' error' : type === 'warning' ? ' warning' : '');
            toast.style.display = 'block';
            setTimeout(() => {
                toast.style.opacity = '0';
                toast.style.transition = 'opacity 0.5s ease';
                setTimeout(() => {
                    toast.style.display = 'none';
                    toast.style.opacity = '1';
                }, 500);
            }, 3000);
        }

        // =============================================
        // SIDEBAR TOGGLE
        // =============================================
                function toggleSidebar() {
            document.getElementById('sidebar')?.classList.toggle('open');
            document.getElementById('sidebarOverlay')?.classList.toggle('show');
        }

        // =============================================
        // TAB SWITCHING
        // =============================================
        function switchTab(tabName) {
            // Hide all sections
            document.querySelectorAll('.settings-section').forEach(s => s.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));

            // Show selected
            const section = document.getElementById('tab-' + tabName);
            if (section) section.classList.add('active');

            // Activate button
            event.target.classList.add('active');

            // Save active tab
            localStorage.setItem('agrilink_settings_tab', tabName);
        }

        // Restore last active tab
        document.addEventListener('DOMContentLoaded', function() {
            const savedTab = localStorage.getItem('agrilink_settings_tab');
            if (savedTab) {
                const section = document.getElementById('tab-' + savedTab);
                const btn = [...document.querySelectorAll('.tab-btn')].find(b =>
                    b.textContent.toLowerCase().includes(savedTab)
                );
                if (section && btn) {
                    document.querySelectorAll('.settings-section').forEach(s => s.classList.remove('active'));
                    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
                    section.classList.add('active');
                    btn.classList.add('active');
                }
            }
        });

        // =============================================
        // SAVE GENERAL SETTINGS
        // =============================================
        async function saveGeneral() {
            const data = {
                action: 'save_general',
                store_name: document.getElementById('store_name')?.value || '',
                store_tagline: document.getElementById('store_tagline')?.value || '',
                contact_email: document.getElementById('contact_email')?.value || '',
                contact_phone: document.getElementById('contact_phone')?.value || '',
                store_address: document.getElementById('store_address')?.value || '',
                currency: document.getElementById('currency')?.value || 'PHP',
                currency_symbol: document.getElementById('currency_symbol')?.value || '₱',
            };

            if (!data.store_name.trim()) {
                showToast('❌ Store name is required', 'error');
                return;
            }

            await saveSettings(data);
        }

        // =============================================
        // SAVE SHIPPING SETTINGS
        // =============================================
        async function saveShipping() {
            const data = {
                action: 'save_shipping',
                enable_shipping: document.getElementById('enable_shipping')?.checked ? '1' : '',
                enable_free_shipping: document.getElementById('enable_free_shipping')?.checked ? '1' : '',
                free_shipping_threshold: document.getElementById('free_shipping_threshold')?.value || '500',
                standard_shipping_rate: document.getElementById('standard_shipping_rate')?.value || '50',
            };

            await saveSettings(data);
        }

        // =============================================
        // SAVE TAX SETTINGS
        // =============================================
        async function saveTax() {
            const data = {
                action: 'save_tax',
                enable_tax: document.getElementById('enable_tax')?.checked ? '1' : '',
                tax_rate: document.getElementById('tax_rate')?.value || '12',
                tax_label: document.getElementById('tax_label')?.value || 'VAT',
            };

            await saveSettings(data);
        }

        // =============================================
        // SAVE ORDER SETTINGS
        // =============================================
        async function saveOrders() {
            const data = {
                action: 'save_orders',
                min_order_amount: document.getElementById('min_order_amount')?.value || '0',
                max_order_items: document.getElementById('max_order_items')?.value || '50',
                order_prefix: document.getElementById('order_prefix')?.value || 'ORD',
                auto_confirm_orders: document.getElementById('auto_confirm_orders')?.checked ? '1' : '',
            };

            await saveSettings(data);
        }

        // =============================================
        // SAVE NOTIFICATION SETTINGS
        // =============================================
        async function saveNotifications() {
            const data = {
                action: 'save_notifications',
                email_notifications: document.getElementById('email_notifications')?.checked ? '1' : '',
                new_order_notify: document.getElementById('new_order_notify')?.checked ? '1' : '',
                low_stock_notify: document.getElementById('low_stock_notify')?.checked ? '1' : '',
                low_stock_threshold: document.getElementById('low_stock_threshold')?.value || '10',
                new_user_notify: document.getElementById('new_user_notify')?.checked ? '1' : '',
            };

            await saveSettings(data);
        }

        // =============================================
        // SAVE SYSTEM SETTINGS
        // =============================================
        async function saveSystem() {
            const maintenanceMode = document.getElementById('maintenance_mode')?.checked;

            if (maintenanceMode) {
                if (!confirm('⚠️ Enabling maintenance mode will make your store inaccessible to users. Continue?')) {
                    return;
                }
            }

            const data = {
                action: 'save_system',
                maintenance_mode: maintenanceMode ? '1' : '',
                maintenance_message: document.getElementById('maintenance_message')?.value || '',
                allow_registration: document.getElementById('allow_registration')?.checked ? '1' : '',
                require_email_verify: document.getElementById('require_email_verify')?.checked ? '1' : '',
            };

            await saveSettings(data);

            // Reload to show/hide maintenance banner
            if (maintenanceMode !== (document.querySelector('.maintenance-banner') !== null)) {
                setTimeout(() => location.reload(), 1500);
            }
        }

        // =============================================
        // SAVE PROFILE
        // =============================================
        async function saveProfile() {
            const name = document.getElementById('admin_name')?.value?.trim();
            const email = document.getElementById('admin_email')?.value?.trim();

            if (!name || !email) {
                showToast('❌ Name and email are required', 'error');
                return;
            }

            const data = {
                action: 'update_profile',
                admin_name: name,
                admin_email: email,
            };

            const result = await saveSettings(data);

            if (result && result.success) {
                // Update sidebar name
                const sidebarName = document.querySelector('.sidebar-name');
                if (sidebarName) sidebarName.textContent = name;

                // Update avatar
                const avatar = document.querySelector('.sidebar-avatar');
                if (avatar) avatar.textContent = name.charAt(0).toUpperCase();

                // Update profile header
                const profileName = document.querySelector('.profile-name');
                if (profileName) profileName.textContent = name;

                const profileEmail = document.querySelector('.profile-email');
                if (profileEmail) profileEmail.textContent = email;

                const profileAvatar = document.querySelector('.profile-avatar');
                if (profileAvatar) profileAvatar.textContent = name.charAt(0).toUpperCase();
            }
        }

        // =============================================
        // CHANGE PASSWORD
        // =============================================
        async function changePassword() {
            const current = document.getElementById('current_password')?.value;
            const newPass = document.getElementById('new_password')?.value;
            const confirm = document.getElementById('confirm_password')?.value;

            if (!current || !newPass || !confirm) {
                showToast('❌ All password fields are required', 'error');
                return;
            }

            if (newPass !== confirm) {
                showToast('❌ New passwords do not match', 'error');
                return;
            }

            if (newPass.length < 6) {
                showToast('❌ Password must be at least 6 characters', 'error');
                return;
            }

            const data = {
                action: 'change_password',
                current_password: current,
                new_password: newPass,
                confirm_password: confirm,
            };

            const result = await saveSettings(data);

            if (result && result.success) {
                document.getElementById('current_password').value = '';
                document.getElementById('new_password').value = '';
                document.getElementById('confirm_password').value = '';
            }
        }

        // =============================================
        // RESET SETTINGS
        // =============================================
        async function resetSettings() {
            if (!confirm('⚠️ Are you sure you want to reset ALL settings to defaults?\n\nThis action cannot be undone!')) {
                return;
            }

            if (!confirm('🔴 FINAL WARNING: This will erase all custom settings. Continue?')) {
                return;
            }

            const data = { action: 'reset_settings' };
            const result = await saveSettings(data);

            if (result && result.success) {
                setTimeout(() => location.reload(), 1500);
            }
        }

        // =============================================
        // GENERIC SAVE FUNCTION
        // =============================================
        async function saveSettings(data) {
            try {
                const body = new URLSearchParams(data).toString();

                const response = await fetch('admin_settings.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body
                });

                const result = await response.json();

                if (result.success) {
                    showToast('✅ ' + result.message);
                } else {
                    showToast('❌ ' + result.message, 'error');
                }

                return result;
            } catch (error) {
                showToast('❌ Error saving settings', 'error');
                console.error(error);
                return null;
            }
        }

        // =============================================
        // LOGOUT
        // =============================================
        async function adminLogout() {
            if (!confirm('Are you sure you want to logout?')) return;

            try {
                const response = await fetch('admin_settings.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=logout'
                });

                const data = await response.json();
                if (data.success) {
                    showToast('✅ Logged out!');
                    setTimeout(() => window.location.href = 'admin_login.php', 1000);
                }
            } catch (error) {
                window.location.href = 'admin_login.php';
            }
        }

        // =============================================
        // ANIMATIONS ON LOAD
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            // Animate settings cards
            document.querySelectorAll('.settings-card').forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(15px)';
                card.style.transition = `all 0.4s ease ${index * 0.1}s`;
                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 100);
            });

            // Animate toggle switches
            document.querySelectorAll('.toggle-group').forEach((group, index) => {
                group.style.opacity = '0';
                group.style.transition = `opacity 0.3s ease ${index * 0.05}s`;
                setTimeout(() => {
                    group.style.opacity = '1';
                }, 200);
            });
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Ctrl+S = Save current tab
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                const activeSection = document.querySelector('.settings-section.active');
                if (activeSection) {
                    const saveBtn = activeSection.querySelector('.btn-primary');
                    if (saveBtn) saveBtn.click();
                }
            }

            // Ctrl+Shift+R = Reset settings
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'R') {
                e.preventDefault();
                resetSettings();
            }

            // Number keys 1-7 to switch tabs
            if (e.altKey && e.key >= '1' && e.key <= '7') {
                e.preventDefault();
                const tabs = ['general', 'shipping', 'tax', 'orders', 'notifications', 'profile', 'system'];
                const tabIndex = parseInt(e.key) - 1;
                if (tabs[tabIndex]) {
                    const btn = document.querySelectorAll('.tab-btn')[tabIndex];
                    if (btn) btn.click();
                }
            }
        });

        // Handle window resize
        window.addEventListener('resize', function() {
            if (window.innerWidth > 768) {
                document.getElementById('sidebar')?.classList.remove('open');
                document.getElementById('sidebarOverlay')?.classList.remove('show');
            }
        });
    </script>
</body>
</html>