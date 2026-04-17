<?php
// =============================================
// AGRILINK - USER PROFILE PAGE (FIXED)
// File: /UserPage/UserProfile.php
// All "user_page" → "User_platform"
// =============================================

session_start();
require_once '../Config/database.php';
require_once '../Config/helpers.php';

// Check if user is logged in as buyer
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'buyer') {
    header('Location: ../Auth/index.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// =============================================
// HELPER FUNCTIONS - Unique names
// =============================================

// Get user info
if (!function_exists('profile_get_user')) {
    function profile_get_user($user_id) {
        return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
    }
}

// Get cart count
if (!function_exists('profile_get_cart_count')) {
    function profile_get_cart_count($user_id) {
        $tables = [
            ['table' => 'cart_items', 'col' => 'user_id'],
            ['table' => 'cart', 'col' => 'buyer_id'],
            ['table' => 'user_cart', 'col' => 'user_id'],
        ];
        foreach ($tables as $t) {
            try {
                $result = db_select_one("SELECT COALESCE(SUM(quantity), 0) as total FROM {$t['table']} WHERE {$t['col']} = ?", [$user_id]);
                if ($result !== null) return intval($result['total'] ?? 0);
            } catch (Exception $e) { continue; }
        }
        return 0;
    }
}

// Get order stats
if (!function_exists('profile_get_order_stats')) {
    function profile_get_order_stats($user_id) {
        $stats = [
            'total_orders' => 0,
            'total_spent' => 0,
            'pending' => 0,
            'delivered' => 0,
        ];

        $tables = [
            ['table' => 'orders', 'col' => 'user_id'],
            ['table' => 'orders', 'col' => 'buyer_id'],
        ];

        foreach ($tables as $t) {
            try {
                $sql = "SELECT 
                            COUNT(*) as total_orders,
                            COALESCE(SUM(total_amount), 0) as total_spent,
                            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                            SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered
                        FROM {$t['table']} WHERE {$t['col']} = ?";
                $result = db_select_one($sql, [$user_id]);
                if ($result && intval($result['total_orders']) > 0) {
                    $stats = [
                        'total_orders' => intval($result['total_orders']),
                        'total_spent' => floatval($result['total_spent']),
                        'pending' => intval($result['pending']),
                        'delivered' => intval($result['delivered']),
                    ];
                    return $stats;
                }
            } catch (Exception $e) { continue; }
        }

        return $stats;
    }
}

// Get user addresses
if (!function_exists('profile_get_addresses')) {
    function profile_get_addresses($user_id) {
        $tables = ['user_addresses', 'addresses', 'shipping_addresses'];
        foreach ($tables as $t) {
            try {
                $result = db_select("SELECT * FROM $t WHERE user_id = ? ORDER BY is_default DESC, id DESC", [$user_id]);
                if ($result !== null) return $result ?: [];
            } catch (Exception $e) { continue; }
        }
        return [];
    }
}

// Update user profile
if (!function_exists('profile_update_user')) {
    function profile_update_user($user_id, $data) {
        $allowed = ['full_name', 'phone', 'address', 'email'];
        $sets = [];
        $params = [];

        foreach ($data as $key => $value) {
            if (in_array($key, $allowed) && !empty(trim($value))) {
                $sets[] = "$key = ?";
                $params[] = trim($value);
            }
        }

        if (empty($sets)) {
            return ['success' => false, 'message' => 'No changes to save.'];
        }

        // Check email uniqueness if email changed
        if (isset($data['email']) && !empty($data['email'])) {
            try {
                $existing = db_select_one("SELECT id FROM users WHERE email = ? AND id != ?", [trim($data['email']), $user_id]);
                if ($existing) {
                    return ['success' => false, 'message' => 'Email already in use by another account.'];
                }
            } catch (Exception $e) {}
        }

        $sets[] = "updated_at = NOW()";
        $params[] = $user_id;

        try {
            $sql = "UPDATE users SET " . implode(', ', $sets) . " WHERE id = ?";
            db_execute($sql, $params);

            // Update session if name changed
            if (isset($data['full_name'])) {
                $_SESSION['user_name'] = trim($data['full_name']);
            }

            return ['success' => true, 'message' => 'Profile updated successfully!'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Failed to update profile: ' . $e->getMessage()];
        }
    }
}

// Change password
if (!function_exists('profile_change_password')) {
    function profile_change_password($user_id, $current, $new, $confirm) {
        if (empty($current) || empty($new) || empty($confirm)) {
            return ['success' => false, 'message' => 'All password fields are required.'];
        }

        if ($new !== $confirm) {
            return ['success' => false, 'message' => 'New passwords do not match.'];
        }

        if (strlen($new) < 6) {
            return ['success' => false, 'message' => 'New password must be at least 6 characters.'];
        }

        try {
            $user = db_select_one("SELECT password FROM users WHERE id = ?", [$user_id]);
            if (!$user) {
                return ['success' => false, 'message' => 'User not found.'];
            }

            // Verify current password
            if (!password_verify($current, $user['password'])) {
                return ['success' => false, 'message' => 'Current password is incorrect.'];
            }

            // Update password
            $hashed = password_hash($new, PASSWORD_DEFAULT);
            db_execute("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?", [$hashed, $user_id]);

            return ['success' => true, 'message' => 'Password changed successfully!'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Failed to change password.'];
        }
    }
}

// Save address
if (!function_exists('profile_save_address')) {
    function profile_save_address($user_id, $data) {
        $tables = ['user_addresses', 'addresses', 'shipping_addresses'];

        foreach ($tables as $t) {
            try {
                $sql = "INSERT INTO $t (user_id, label, full_name, phone, address, barangay, city, province, zip_code, country, is_default, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                db_execute($sql, [
                    $user_id,
                    $data['label'] ?? 'Home',
                    $data['full_name'] ?? '',
                    $data['phone'] ?? '',
                    $data['address'] ?? '',
                    $data['barangay'] ?? '',
                    $data['city'] ?? '',
                    $data['province'] ?? '',
                    $data['zip_code'] ?? '',
                    $data['country'] ?? 'Philippines',
                    $data['is_default'] ?? 0,
                ]);
                return ['success' => true, 'message' => 'Address saved!'];
            } catch (Exception $e) { continue; }
        }

        return ['success' => false, 'message' => 'Could not save address.'];
    }
}

// Delete address
if (!function_exists('profile_delete_address')) {
    function profile_delete_address($user_id, $address_id) {
        $tables = ['user_addresses', 'addresses', 'shipping_addresses'];
        foreach ($tables as $t) {
            try {
                db_execute("DELETE FROM $t WHERE id = ? AND user_id = ?", [$address_id, $user_id]);
                return ['success' => true, 'message' => 'Address deleted.'];
            } catch (Exception $e) { continue; }
        }
        return ['success' => false, 'message' => 'Could not delete address.'];
    }
}

// Logout
if (!function_exists('profile_logout')) {
    function profile_logout() {
        session_unset();
        session_destroy();
        return ['success' => true, 'message' => 'Logged out successfully.'];
    }
}

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => ''];

    switch ($_POST['action']) {
        case 'update_profile':
            $data = [
                'full_name' => trim($_POST['full_name'] ?? ''),
                'email' => trim($_POST['email'] ?? ''),
                'phone' => trim($_POST['phone'] ?? ''),
                'address' => trim($_POST['address'] ?? ''),
            ];
            $response = profile_update_user($user_id, $data);
            if ($response['success']) {
                $response['user'] = profile_get_user($user_id);
            }
            break;

        case 'change_password':
            $response = profile_change_password(
                $user_id,
                $_POST['current_password'] ?? '',
                $_POST['new_password'] ?? '',
                $_POST['confirm_password'] ?? ''
            );
            break;

        case 'save_address':
            $data = [
                'label' => trim($_POST['label'] ?? 'Home'),
                'full_name' => trim($_POST['addr_full_name'] ?? ''),
                'phone' => trim($_POST['addr_phone'] ?? ''),
                'address' => trim($_POST['addr_address'] ?? ''),
                'barangay' => trim($_POST['addr_barangay'] ?? ''),
                'city' => trim($_POST['addr_city'] ?? ''),
                'province' => trim($_POST['addr_province'] ?? ''),
                'zip_code' => trim($_POST['addr_zip'] ?? ''),
                'country' => 'Philippines',
                'is_default' => intval($_POST['is_default'] ?? 0),
            ];
            $response = profile_save_address($user_id, $data);
            break;

        case 'delete_address':
            $address_id = intval($_POST['address_id'] ?? 0);
            $response = profile_delete_address($user_id, $address_id);
            break;

        case 'logout':
            $response = profile_logout();
            break;

        default:
            $response['message'] = 'Invalid action.';
            break;
    }

    echo json_encode($response);
    exit();
}

// =============================================
// GET PAGE DATA
// =============================================
$user_info = profile_get_user($user_id);
$cart_count = profile_get_cart_count($user_id);
$order_stats = profile_get_order_stats($user_id);
$addresses = profile_get_addresses($user_id);

// User display info
$display_name = 'Customer';
$full_name = '';
$first_name = '';
$last_name = '';
$email = '';
$phone = '';
$user_address = '';
$member_since = '';

if ($user_info) {
    $full_name = $user_info['full_name'] ?? '';
    $email = $user_info['email'] ?? '';
    $phone = $user_info['phone'] ?? $user_info['contact_number'] ?? '';
    $user_address = $user_info['address'] ?? '';
    $member_since = !empty($user_info['created_at']) ? date('F Y', strtotime($user_info['created_at'])) : 'N/A';

    if (!empty($full_name)) {
        $name_parts = explode(' ', $full_name, 2);
        $first_name = $name_parts[0] ?? '';
        $last_name = $name_parts[1] ?? '';
        $display_name = $first_name;
    }
}

// Get initials for avatar
$initials = 'U';
if (!empty($first_name)) {
    $initials = strtoupper(substr($first_name, 0, 1));
    if (!empty($last_name)) {
        $initials .= strtoupper(substr($last_name, 0, 1));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - My Profile</title>
    <style>
        * {
            margin: 0; padding: 0; box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        body {
            min-height: 100vh; background: linear-gradient(135deg, #f9fff7 0%, #ffffff 100%);
            color: #333; padding-top: 80px;
        }

        /* Logo Bar - Main Navbar */
        .logo-bar {
            display: flex; align-items: center; justify-content: space-between;
            padding: 12px 30px; background: #8AA24A;
            position: fixed; top: 0; left: 0; right: 0;
            z-index: 1000; box-shadow: 0 2px 15px rgba(0,0,0,0.1);
            height: 70px;
        }
        .logo-left { display: flex; align-items: center; gap: 20px; flex: 0 0 auto; }
        .logo-left .logo-img { height: 50px; width: auto; object-fit: contain; }
        .agrilink-center-logo { display: none; }
        .site-title { margin: 0; font-size: 24px; font-weight: 700; color: white; }
        .nav-menu { display: flex; gap: 25px; margin-left: 15px; align-items: center; }
        .nav-menu a { color: white; text-decoration: none; font-weight: 500; font-size: 16px; transition: all 0.3s ease; }
        .nav-menu a:hover { opacity: 0.8; text-decoration: underline; }
        
        /* Search Container - Center */
        .search-container { flex: 1; display: flex; justify-content: center; margin: 0 30px; }
        .search-box { display: flex; align-items: center; width: 100%; max-width: 350px; background: white; border-radius: 25px; padding: 0 15px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .search-box input { flex: 1; border: none; padding: 10px; font-size: 14px; outline: none; background: transparent; }
        .search-btn { background: none; border: none; cursor: pointer; font-size: 18px; color: #8AA24A; }
        
        /* Logo Right - Icons */
        .logo-right { display: flex; align-items: center; gap: 20px; flex: 0 0 auto; }
        .action-icon {
            position: relative; cursor: pointer; font-size: 24px;
            color: white; padding: 8px; border-radius: 50%;
            transition: all 0.3s; text-decoration: none; display: inline-flex; align-items: center;
        }
        .action-icon:hover { opacity: 0.8; transform: translateY(-2px); }
        .cart-count {
            position: absolute; top: -5px; right: -5px;
            background: #FF5722; color: white; font-size: 12px;
            font-weight: 600; width: 20px; height: 20px;
            border-radius: 50%; display: flex;
            align-items: center; justify-content: center;
        }
        .logout-btn {
            background: transparent; color: white; border: 1px solid white;
            padding: 6px 12px; border-radius: 20px; font-size: 13px;
            font-weight: 600; cursor: pointer; transition: all 0.3s ease;
            display: flex; align-items: center; gap: 6px;
        }
        .logout-btn:hover { background: white; color: #8AA24A; border-color: white; }

        /* Top Navigation */
        .top-nav {
            display: none;
        }

        /* Main Content */
        .main-content { padding: 30px; max-width: 1200px; margin: 0 auto; }

        /* Profile Hero */
        .profile-hero {
            background: white; border-radius: 15px; padding: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            display: flex; align-items: center; gap: 25px;
            margin-bottom: 30px; border: 2px solid transparent;
            transition: all 0.3s;
        }
        .profile-hero:hover { border-color: #e8f0e6; }
        .profile-avatar {
            width: 90px; height: 90px; border-radius: 50%;
            background: #305f2a; color: white; display: flex;
            align-items: center; justify-content: center;
            font-size: 32px; font-weight: 700; flex-shrink: 0;
        }
        .profile-info { flex: 1; }
        .profile-name { color: #2d501f; font-size: 26px; font-weight: 700; margin-bottom: 5px; }
        .profile-email { color: #888; font-size: 15px; margin-bottom: 3px; }
        .profile-member { color: #aaa; font-size: 13px; }
        .profile-stats {
            display: flex; gap: 20px; flex-wrap: wrap;
        }
        .profile-stat {
            text-align: center; padding: 10px 20px;
            background: #f8faf7; border-radius: 10px;
        }
        .profile-stat-value { color: #2d501f; font-size: 22px; font-weight: 700; }
        .profile-stat-label { color: #888; font-size: 12px; text-transform: uppercase; letter-spacing: 1px; }

        /* Profile Grid */
        .profile-grid {
            display: grid; grid-template-columns: 1fr 1fr;
            gap: 25px; margin-bottom: 30px;
        }

        /* Profile Section */
        .profile-section {
            background: white; border-radius: 15px; padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            border: 2px solid transparent; transition: all 0.3s;
        }
        .profile-section:hover { border-color: #e8f0e6; }
        .section-title {
            color: #2d501f; font-size: 20px; font-weight: 600;
            margin-bottom: 20px; padding-bottom: 12px;
            border-bottom: 2px solid #e8f0e6;
            display: flex; align-items: center; gap: 10px;
        }

        /* Form Groups */
        .form-group { margin-bottom: 18px; }
        .form-group label {
            display: block; color: #2d501f; font-weight: 600;
            margin-bottom: 6px; font-size: 14px;
        }
        .form-group label .required { color: #f44336; }
        .form-control {
            width: 100%; padding: 12px 15px; border: 2px solid #ddd;
            border-radius: 8px; font-size: 15px; transition: all 0.3s;
            background: #f8faf7; font-family: inherit;
        }
        .form-control:focus { outline: none; border-color: #305f2a; background: white; }
        .form-control[readonly] { background: #f0f0f0; cursor: default; color: #555; }
        .form-control.editable { background: white; border-color: #305f2a; }
        .form-hint { color: #888; font-size: 12px; margin-top: 4px; }
        .form-error { color: #f44336; font-size: 12px; margin-top: 4px; display: none; }

        /* Buttons */
        .btn {
            padding: 10px 25px; border-radius: 8px; font-size: 15px;
            font-weight: 600; cursor: pointer; transition: all 0.3s;
            border: none; display: inline-flex; align-items: center; gap: 6px;
        }
        .btn-primary { background: #305f2a; color: white; }
        .btn-primary:hover { background: #2d501f; transform: translateY(-2px); }
        .btn-success { background: #4CAF50; color: white; }
        .btn-success:hover { background: #43a047; transform: translateY(-2px); }
        .btn-danger { background: #f44336; color: white; }
        .btn-danger:hover { background: #e53935; transform: translateY(-2px); }
        .btn-outline {
            background: white; color: #305f2a; border: 2px solid #305f2a;
        }
        .btn-outline:hover { background: #f8faf7; transform: translateY(-2px); }
        .btn-logout {
            background: white; color: #f44336; border: 2px solid #f44336;
        }
        .btn-logout:hover { background: #fff5f5; transform: translateY(-2px); }
        .btn-block { width: 100%; justify-content: center; }
        .btn-group { display: flex; gap: 10px; margin-top: 15px; flex-wrap: wrap; }

        /* Address Cards */
        .address-list { display: flex; flex-direction: column; gap: 12px; }
        .address-card {
            padding: 15px; border: 2px solid #e2e8f0; border-radius: 10px;
            position: relative; transition: all 0.3s;
        }
        .address-card:hover { border-color: #99ad7f; }
        .address-card.default { border-color: #305f2a; background: rgba(48,95,42,0.03); }
        .address-label {
            display: inline-block; background: #305f2a; color: white;
            padding: 2px 10px; border-radius: 12px; font-size: 12px;
            font-weight: 600; margin-bottom: 8px;
        }
        .address-label.default-label { background: #4CAF50; }
        .address-name { font-weight: 700; color: #2d501f; font-size: 15px; margin-bottom: 3px; }
        .address-detail { color: #666; font-size: 13px; line-height: 1.5; }
        .address-actions {
            position: absolute; top: 12px; right: 12px;
            display: flex; gap: 5px;
        }
        .address-action-btn {
            background: none; border: none; cursor: pointer;
            font-size: 16px; padding: 4px; border-radius: 4px;
            transition: all 0.3s;
        }
        .address-action-btn:hover { background: rgba(0,0,0,0.05); }
        .no-addresses {
            text-align: center; padding: 20px; color: #888;
            background: #f8faf7; border-radius: 10px;
        }

        /* Quick Links */
        .quick-links {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap: 10px;
        }
        .quick-link {
            padding: 12px 15px; background: #f8faf7; border-radius: 10px;
            color: #2d501f; text-decoration: none; text-align: center;
            font-weight: 600; font-size: 14px; transition: all 0.3s;
            border: 1px solid #e8f0e6; display: flex;
            align-items: center; justify-content: center; gap: 6px;
        }
        .quick-link:hover { background: #305f2a; color: white; transform: translateY(-2px); }

        /* Password Section */
        .password-toggle {
            cursor: pointer; color: #305f2a; font-weight: 600;
            font-size: 14px; display: flex; align-items: center; gap: 5px;
            margin-bottom: 15px; transition: color 0.3s;
        }
        .password-toggle:hover { color: #2d501f; }
        .password-form { display: none; }
        .password-form.show { display: block; }

        /* Address Modal */
        .addr-modal {
            display: none; position: fixed; top: 0; left: 0;
            width: 100%; height: 100%; background: rgba(0,0,0,0.5);
            z-index: 2000; align-items: center; justify-content: center;
        }
        .addr-modal-content {
            background: white; border-radius: 15px; width: 90%;
            max-width: 550px; max-height: 85vh; overflow-y: auto;
            padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            animation: modalSlide 0.3s ease;
        }
        @keyframes modalSlide {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .addr-modal-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 20px; padding-bottom: 12px; border-bottom: 2px solid #e8f0e6;
        }
        .addr-modal-title { color: #2d501f; font-size: 20px; font-weight: 700; }
        .addr-modal-close {
            background: none; border: none; font-size: 24px;
            color: #666; cursor: pointer;
        }
        .addr-modal-close:hover { color: #f44336; }
        .addr-form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }

        /* Toast */
        .toast {
            position: fixed; bottom: 30px; right: 30px;
            background: #305f2a; color: white; padding: 15px 25px;
            border-radius: 10px; box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            z-index: 10000; display: none; font-weight: 600; max-width: 350px;
        }
        .toast.error { background: #c62828; }
        .toast.warning { background: #ff9800; }

        /* Footer */
        .footer {
            background: #687D1B; color: white; padding: 60px 30px 30px; margin-top: 50px;
        }
        .footer-content {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 40px; max-width: 1200px; margin: 0 auto;
        }
        .footer-section { padding: 0 15px; }
        .footer-logo h3 { font-size: 28px; margin-bottom: 15px; color: white; }
        .footer-logo p { color: rgba(255,255,255,0.8); line-height: 1.6; font-size: 15px; }
        .footer-links h4 { font-size: 18px; margin-bottom: 20px; color: white; }
        .footer-links ul { list-style: none; padding: 0; }
        .footer-links li { margin-bottom: 12px; }
        .footer-links a {
            color: rgba(255,255,255,0.8); text-decoration: none;
            transition: all 0.3s; display: flex; align-items: center; gap: 8px;
        }
        .footer-links a:hover { color: white; }
        .footer-bottom {
            text-align: center; margin-top: 40px; padding-top: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
            color: rgba(255,255,255,0.7); font-size: 14px;
        }

        /* ========================================= */
        /* RESPONSIVE MOBILE CSS FIXES START HERE    */
        /* ========================================= */
        @media (max-width: 1024px) {
            .main-content { padding: 20px; }
        }

        @media (max-width: 768px) {
            /* Logo Bar & Navbar */
            .logo-bar {
                flex-wrap: wrap;
                height: auto;
                padding: 15px;
                gap: 15px;
            }
            .logo-left { width: 100%; justify-content: space-between; }
            /* Overriding inline 200px style for mobile */
            .logo-img { height: 50px !important; width: auto !important; }
            .site-title { font-size: 18px; margin-left: 10px; }
            .nav-menu { gap: 15px; }
            .search-container { width: 100%; margin: 0; order: 3; }
            .search-box { max-width: 100%; }
            .logo-right { width: 100%; justify-content: space-between; order: 2; flex-wrap: wrap; gap: 10px; }
            
            body { padding-top: 180px; }
            
            .top-nav { flex-direction: column; gap: 15px; padding: 15px; }
            .main-content { padding: 15px; }

            /* Profile specific fixes */
            .profile-hero { flex-direction: column; text-align: center; gap: 15px; }
            .profile-stats { justify-content: center; }
            .profile-grid { grid-template-columns: 1fr; }
            .addr-form-row { grid-template-columns: 1fr; gap: 15px; }
            .addr-modal-content { padding: 20px; width: 95%; max-height: 90vh; }
            .btn-group { flex-direction: column; }
            .btn-group .btn { width: 100%; justify-content: center; }
        }

        @media (max-width: 480px) {
            body { padding-top: 210px; }
            .logo-left { flex-direction: column; gap: 10px; align-items: center; }
            .nav-menu { margin-left: 0; }
            .logo-right { justify-content: center; }
            
            .profile-avatar { width: 80px; height: 80px; font-size: 28px; }
            .profile-name { font-size: 22px; }
            .profile-stat { padding: 10px; }
            .profile-stat-value { font-size: 18px; }
            .address-actions { position: static; margin-top: 10px; justify-content: flex-end; }
        }
        /* ========================================= */
        /* RESPONSIVE MOBILE CSS FIXES END HERE      */
        /* ========================================= */
    </style>
</head>
<body>
    <div class="logo-bar">
        <div class="logo-left">
            <img src="../pictures/agrilink.png" alt="AgriLink Logo" class="logo-img" style="height: 200px; width: 100px;">
            <div class="nav-menu">
                <a href="User_platform.php">Home</a>
                <a href="fruits.php">Products</a>
            </div>
        </div>

        <div class="search-container">
            <form method="GET" action="UserProfile.php" class="search-box">
                <input type="text" name="search" id="searchInput" 
                       placeholder="Search produce..." 
                       value="<?php echo htmlspecialchars($search_query ?? ''); ?>"
                       maxlength="100">
                <button type="submit" class="search-btn">🔍</button>
            </form>
        </div>

        <div class="logo-right">
            <a href="cart.php" class="action-icon" title="Shopping Cart">
                🛒
                <?php if ($cart_count > 0): ?>
                <span class="cart-count"><?php echo $cart_count; ?></span>
                <?php endif; ?>
            </a>
            <a href="MyOrder.php" class="action-icon" title="My Orders">📦</a>
            <a href="TrackOrder.php" class="action-icon" title="Track Order">📋</a>
            <a href="chat.php" class="action-icon" title="Messages">💬</a>
            <a href="UserProfile.php" class="action-icon" title="My Profile">👤</a>
            <button class="logout-btn" id="logoutBtn">🚪 Logout</button>
        </div>
    </div>

    <div class="top-nav"></div>

    <div class="main-content">
        <div class="profile-hero">
            <div class="profile-avatar"><?php echo htmlspecialchars($initials); ?></div>
            <div class="profile-info">
                <div class="profile-name"><?php echo htmlspecialchars($full_name ?: 'Customer'); ?></div>
                <div class="profile-email">📧 <?php echo htmlspecialchars($email ?: 'No email set'); ?></div>
                <div class="profile-member">🗓️ Member since <?php echo htmlspecialchars($member_since); ?></div>
            </div>
            <div class="profile-stats">
                <div class="profile-stat">
                    <div class="profile-stat-value"><?php echo $order_stats['total_orders']; ?></div>
                    <div class="profile-stat-label">Orders</div>
                </div>
                <div class="profile-stat">
                    <div class="profile-stat-value">₱<?php echo number_format($order_stats['total_spent'], 0); ?></div>
                    <div class="profile-stat-label">Spent</div>
                </div>
                <div class="profile-stat">
                    <div class="profile-stat-value"><?php echo $order_stats['delivered']; ?></div>
                    <div class="profile-stat-label">Delivered</div>
                </div>
            </div>
        </div>

        <div class="profile-grid">
            <div>
                <div class="profile-section" style="margin-bottom:25px;">
                    <h2 class="section-title">👤 Personal Information</h2>

                    <form id="profileForm">
                        <div class="form-group">
                            <label for="fullName">Full Name <span class="required">*</span></label>
                            <input type="text" id="fullName" class="form-control" 
                                   value="<?php echo htmlspecialchars($full_name); ?>" 
                                   readonly maxlength="100">
                        </div>

                        <div class="form-group">
                            <label for="email">Email Address <span class="required">*</span></label>
                            <input type="email" id="email" class="form-control" 
                                   value="<?php echo htmlspecialchars($email); ?>" 
                                   readonly maxlength="100">
                            <span class="form-hint">Used for order notifications and account recovery</span>
                        </div>

                        <div class="form-group">
                            <label for="phone">Phone Number</label>
                            <input type="tel" id="phone" class="form-control" 
                                   value="<?php echo htmlspecialchars($phone); ?>" 
                                   readonly maxlength="20" placeholder="e.g. 09XX XXX XXXX">
                        </div>

                        <div class="form-group">
                            <label for="address">Address</label>
                            <input type="text" id="address" class="form-control" 
                                   value="<?php echo htmlspecialchars($user_address); ?>" 
                                   readonly maxlength="200" placeholder="Your address">
                        </div>

                        <div class="btn-group" id="profileBtnGroup">
                            <button type="button" class="btn btn-primary" id="editProfileBtn" onclick="toggleEditProfile()">
                                ✏️ Edit Profile
                            </button>
                        </div>
                    </form>
                </div>

                <div class="profile-section" style="margin-bottom:25px;">
                    <h2 class="section-title">🔒 Security</h2>

                    <div class="password-toggle" onclick="togglePasswordForm()">
                        🔑 Change Password <span id="pwArrow">▶</span>
                    </div>

                    <div class="password-form" id="passwordForm">
                        <div class="form-group">
                            <label for="currentPassword">Current Password <span class="required">*</span></label>
                            <input type="password" id="currentPassword" class="form-control" 
                                   placeholder="Enter current password">
                            <span class="form-error" id="currentPasswordError"></span>
                        </div>

                        <div class="form-group">
                            <label for="newPassword">New Password <span class="required">*</span></label>
                            <input type="password" id="newPassword" class="form-control" 
                                   placeholder="At least 6 characters">
                            <span class="form-error" id="newPasswordError"></span>
                        </div>

                        <div class="form-group">
                            <label for="confirmPassword">Confirm New Password <span class="required">*</span></label>
                            <input type="password" id="confirmPassword" class="form-control" 
                                   placeholder="Re-enter new password">
                            <span class="form-error" id="confirmPasswordError"></span>
                        </div>

                        <div class="btn-group">
                            <button type="button" class="btn btn-success" onclick="changePassword()">
                                🔒 Update Password
                            </button>
                            <button type="button" class="btn btn-outline" onclick="togglePasswordForm()">
                                Cancel
                            </button>
                        </div>
                    </div>
                </div>

                <div class="profile-section">
                    <h2 class="section-title">📍 Delivery Addresses</h2>

                    <div class="address-list" id="addressList">
                        <?php if (empty($addresses)): ?>
                            <div class="no-addresses" id="noAddresses">
                                <p>📍 No saved addresses yet.</p>
                                <p style="font-size:13px;margin-top:5px;">Add an address for faster checkout.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($addresses as $addr):
                                $is_default = !empty($addr['is_default']);
                            ?>
                            <div class="address-card <?php echo $is_default ? 'default' : ''; ?>" data-id="<?php echo intval($addr['id']); ?>">
                                <span class="address-label <?php echo $is_default ? 'default-label' : ''; ?>">
                                    <?php echo htmlspecialchars($addr['label'] ?? 'Home'); ?>
                                    <?php echo $is_default ? ' - Default' : ''; ?>
                                </span>
                                <div class="address-actions">
                                    <button class="address-action-btn" onclick="deleteAddress(<?php echo intval($addr['id']); ?>)" title="Delete">🗑️</button>
                                </div>
                                <div class="address-name"><?php echo htmlspecialchars($addr['full_name'] ?? $full_name); ?></div>
                                <div class="address-detail">
                                    <?php echo htmlspecialchars($addr['phone'] ?? ''); ?><br>
                                    <?php echo htmlspecialchars($addr['address'] ?? ''); ?><br>
                                    <?php echo htmlspecialchars(($addr['barangay'] ?? '') . ', ' . ($addr['city'] ?? '') . ', ' . ($addr['province'] ?? '')); ?><br>
                                    <?php echo htmlspecialchars(($addr['zip_code'] ?? '') . ' ' . ($addr['country'] ?? 'Philippines')); ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="btn-group">
                        <button type="button" class="btn btn-outline" onclick="openAddressModal()">
                            ➕ Add New Address
                        </button>
                    </div>
                </div>
            </div>

            <div>
                <div class="profile-section" style="margin-bottom:25px;">
                    <h2 class="section-title">🔗 Quick Links</h2>
                    <div class="quick-links">
                        <a href="User_platform.php" class="quick-link">🏠 Home</a>
                        <a href="fruits.php" class="quick-link">🍎 Fruits</a>
                        <a href="vegetables.php" class="quick-link">🥦 Vegetables</a>
                        <a href="MyOrder.php" class="quick-link">📋 My Orders</a>
                        <a href="TrackOrder.php" class="quick-link">📦 Track Order</a>
                        <a href="cart.php" class="quick-link">🛒 My Cart</a>
                    </div>
                </div>

                <div class="profile-section" style="margin-bottom:25px;">
                    <h2 class="section-title">⚙️ Account</h2>

                    <div style="display:flex;flex-direction:column;gap:10px;">
                        <a href="MyOrder.php" class="quick-link" style="text-align:left;justify-content:flex-start;">
                            📋 Order History (<?php echo $order_stats['total_orders']; ?> orders)
                        </a>
                        <a href="MyOrder.php?status=pending" class="quick-link" style="text-align:left;justify-content:flex-start;">
                            ⏳ Pending Orders (<?php echo $order_stats['pending']; ?>)
                        </a>
                        <a href="TrackOrder.php" class="quick-link" style="text-align:left;justify-content:flex-start;">
                            📦 Track Active Orders
                        </a>
                        <a href="cart.php" class="quick-link" style="text-align:left;justify-content:flex-start;">
                            🛒 Shopping Cart (<?php echo $cart_count; ?> items)
                        </a>
                    </div>
                </div>

                <div class="profile-section" style="margin-bottom:25px;">
                    <h2 class="section-title">📞 Contact Us</h2>
                    <div style="display:flex;flex-direction:column;gap:12px;">
                        <div style="display:flex;align-items:flex-start;gap:10px;">
                            <span>📍</span>
                            <span style="color:#555;">Buenavista, Agusan del Norte</span>
                        </div>
                        <div style="display:flex;align-items:flex-start;gap:10px;">
                            <span>📧</span>
                            <a href="mailto:departmentofagribuena@gmail.com" style="color:#305f2a;text-decoration:none;">
                                departmentofagribuena@gmail.com
                            </a>
                        </div>
                    </div>
                </div>

                <div class="profile-section">
                    <h2 class="section-title">🚪 Session</h2>
                    <p style="color:#666;font-size:14px;margin-bottom:15px;">
                        Logged in as <strong><?php echo htmlspecialchars($email); ?></strong>
                    </p>
                    <button class="btn btn-logout btn-block" onclick="logoutUser()">
                        🚪 Logout
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="addr-modal" id="addressModal">
        <div class="addr-modal-content">
            <div class="addr-modal-header">
                <h2 class="addr-modal-title">📍 Add New Address</h2>
                <button class="addr-modal-close" onclick="closeAddressModal()">✕</button>
            </div>

            <form id="addressForm">
                <div class="addr-form-row">
                    <div class="form-group">
                        <label>Label</label>
                        <select id="addrLabel" class="form-control">
                            <option value="Home">🏠 Home</option>
                            <option value="Work">🏢 Work</option>
                            <option value="Other">📍 Other</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Full Name <span class="required">*</span></label>
                        <input type="text" id="addrFullName" class="form-control" 
                               value="<?php echo htmlspecialchars($full_name); ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Phone <span class="required">*</span></label>
                    <input type="tel" id="addrPhone" class="form-control" 
                           value="<?php echo htmlspecialchars($phone); ?>" required placeholder="09XX XXX XXXX">
                </div>

                <div class="form-group">
                    <label>Street Address <span class="required">*</span></label>
                    <input type="text" id="addrAddress" class="form-control" required 
                           placeholder="House/Unit No., Street Name">
                </div>

                <div class="addr-form-row">
                    <div class="form-group">
                        <label>Barangay</label>
                        <input type="text" id="addrBarangay" class="form-control" placeholder="Barangay">
                    </div>
                    <div class="form-group">
                        <label>City <span class="required">*</span></label>
                        <input type="text" id="addrCity" class="form-control" required placeholder="City/Municipality">
                    </div>
                </div>

                <div class="addr-form-row">
                                        <div class="form-group">
                        <label>Province <span class="required">*</span></label>
                        <input type="text" id="addrProvince" class="form-control" required placeholder="Province">
                    </div>
                    <div class="form-group">
                        <label>ZIP Code <span class="required">*</span></label>
                        <input type="text" id="addrZip" class="form-control" required placeholder="e.g. 8601" maxlength="6">
                    </div>
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" id="addrDefault" value="1">
                        Set as default address
                    </label>
                </div>

                <div class="btn-group">
                    <button type="button" class="btn btn-primary" onclick="saveAddress()">
                        💾 Save Address
                    </button>
                    <button type="button" class="btn btn-outline" onclick="closeAddressModal()">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="toast" id="toast"></div>

    <div class="footer">
        <div class="footer-content">
            <div class="footer-section footer-logo">
                <h3>🌾 AgriLink</h3>
                <p>Connecting local farmers with consumers. Fresh produce delivered from farm to table.</p>
            </div>
            <div class="footer-section footer-links">
                <h4>Quick Links</h4>
                <ul>
                    <li><a href="User_platform.php">🏠 Home</a></li>
                    <li><a href="fruits.php">🍎 Fruits</a></li>
                    <li><a href="vegetables.php">🥦 Vegetables</a></li>
                    <li><a href="MyOrder.php">📋 My Orders</a></li>
                    <li><a href="TrackOrder.php">📦 Track Order</a></li>
                    <li><a href="cart.php">🛒 My Cart</a></li>
                </ul>
            </div>
            <div class="footer-section footer-contact">
                <h4>Contact Us</h4>
                <div class="contact-info">
                    <div class="contact-item">
                        <span class="c-icon">📍</span>
                        <span>Buenavista, Agusan del Norte</span>
                    </div>
                    <div class="contact-item">
                        <span class="c-icon">📧</span>
                        <span>
                            <a href="mailto:departmentofagribuena@gmail.com"
                               style="color:rgba(255,255,255,0.8);text-decoration:none;">
                                departmentofagribuena@gmail.com
                            </a>
                        </span>
                    </div>
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            © <?php echo date('Y'); ?> AgriLink - Buenavista. All rights reserved.
        </div>
    </div>

    <script>
        // =============================================
        // LOGOUT
        // =============================================
        document.getElementById('logoutBtn').addEventListener('click', function() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = '../Auth/logout.php';
            }
        });

        // =============================================
        // TOAST NOTIFICATION
        // =====================================================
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
        // EDIT PROFILE
        // =============================================
        let isEditing = false;

        function toggleEditProfile() {
            const fields = ['fullName', 'email', 'phone', 'address'];
            const btn = document.getElementById('editProfileBtn');
            const btnGroup = document.getElementById('profileBtnGroup');

            if (!isEditing) {
                // Enable editing
                isEditing = true;
                fields.forEach(id => {
                    const el = document.getElementById(id);
                    if (el) {
                        el.removeAttribute('readonly');
                        el.classList.add('editable');
                    }
                });

                btnGroup.innerHTML = `
                    <button type="button" class="btn btn-success" onclick="saveProfile()">
                        💾 Save Changes
                    </button>
                    <button type="button" class="btn btn-outline" onclick="cancelEditProfile()">
                        Cancel
                    </button>
                `;

                // Focus first field
                document.getElementById('fullName')?.focus();
                showToast('✏️ Edit mode enabled', 'warning');
            }
        }

        function cancelEditProfile() {
            // Reload page to reset values
            location.reload();
        }

        async function saveProfile() {
            const fullName = document.getElementById('fullName')?.value.trim();
            const email = document.getElementById('email')?.value.trim();
            const phone = document.getElementById('phone')?.value.trim();
            const address = document.getElementById('address')?.value.trim();

            // Validate
            if (!fullName) {
                showToast('⚠️ Full name is required', 'warning');
                document.getElementById('fullName')?.focus();
                return;
            }
            if (!email) {
                showToast('⚠️ Email is required', 'warning');
                document.getElementById('email')?.focus();
                return;
            }
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                showToast('⚠️ Please enter a valid email', 'warning');
                document.getElementById('email')?.focus();
                return;
            }

            try {
                const response = await fetch('UserProfile.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=update_profile&full_name=${encodeURIComponent(fullName)}&email=${encodeURIComponent(email)}&phone=${encodeURIComponent(phone)}&address=${encodeURIComponent(address)}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ Profile updated successfully!');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast('❌ ' + (data.message || 'Failed to update'), 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('❌ Error saving profile', 'error');
            }
        }

        // =============================================
        // CHANGE PASSWORD
        // =============================================
        function togglePasswordForm() {
            const form = document.getElementById('passwordForm');
            const arrow = document.getElementById('pwArrow');
            if (!form) return;

            if (form.classList.contains('show')) {
                form.classList.remove('show');
                if (arrow) arrow.textContent = '▶';
            } else {
                form.classList.add('show');
                if (arrow) arrow.textContent = '▼';
                document.getElementById('currentPassword')?.focus();
            }
        }

        async function changePassword() {
            const current = document.getElementById('currentPassword')?.value;
            const newPw = document.getElementById('newPassword')?.value;
            const confirm = document.getElementById('confirmPassword')?.value;

            // Clear errors
            document.querySelectorAll('.form-error').forEach(el => el.style.display = 'none');

            // Validate
            let hasError = false;

            if (!current) {
                showError('currentPasswordError', 'Current password is required');
                hasError = true;
            }
            if (!newPw) {
                showError('newPasswordError', 'New password is required');
                hasError = true;
            } else if (newPw.length < 6) {
                showError('newPasswordError', 'Password must be at least 6 characters');
                hasError = true;
            }
            if (!confirm) {
                showError('confirmPasswordError', 'Please confirm your password');
                hasError = true;
            } else if (newPw !== confirm) {
                showError('confirmPasswordError', 'Passwords do not match');
                hasError = true;
            }

            if (hasError) return;

            try {
                const response = await fetch('UserProfile.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=change_password&current_password=${encodeURIComponent(current)}&new_password=${encodeURIComponent(newPw)}&confirm_password=${encodeURIComponent(confirm)}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ Password changed successfully!');
                    // Clear fields
                    document.getElementById('currentPassword').value = '';
                    document.getElementById('newPassword').value = '';
                    document.getElementById('confirmPassword').value = '';
                    togglePasswordForm();
                } else {
                    showToast('❌ ' + (data.message || 'Failed to change password'), 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('❌ Error changing password', 'error');
            }
        }

        function showError(id, message) {
            const el = document.getElementById(id);
            if (el) {
                el.textContent = message;
                el.style.display = 'block';
            }
        }

        // =============================================
        // ADDRESS MANAGEMENT
        // =============================================
        function openAddressModal() {
            const modal = document.getElementById('addressModal');
            if (modal) modal.style.display = 'flex';
        }

        function closeAddressModal() {
            const modal = document.getElementById('addressModal');
            if (modal) modal.style.display = 'none';
        }

        async function saveAddress() {
            const label = document.getElementById('addrLabel')?.value || 'Home';
            const fullName = document.getElementById('addrFullName')?.value.trim();
            const phone = document.getElementById('addrPhone')?.value.trim();
            const address = document.getElementById('addrAddress')?.value.trim();
            const barangay = document.getElementById('addrBarangay')?.value.trim();
            const city = document.getElementById('addrCity')?.value.trim();
            const province = document.getElementById('addrProvince')?.value.trim();
            const zip = document.getElementById('addrZip')?.value.trim();
            const isDefault = document.getElementById('addrDefault')?.checked ? 1 : 0;

            // Validate
            if (!fullName || !phone || !address || !city || !province || !zip) {
                showToast('⚠️ Please fill in all required fields', 'warning');
                return;
            }

            try {
                const params = new URLSearchParams();
                params.append('action', 'save_address');
                params.append('label', label);
                params.append('addr_full_name', fullName);
                params.append('addr_phone', phone);
                params.append('addr_address', address);
                params.append('addr_barangay', barangay);
                params.append('addr_city', city);
                params.append('addr_province', province);
                params.append('addr_zip', zip);
                params.append('is_default', isDefault);

                const response = await fetch('UserProfile.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: params.toString()
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ Address saved!');
                    closeAddressModal();
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast('❌ ' + (data.message || 'Failed to save address'), 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('❌ Error saving address', 'error');
            }
        }

        async function deleteAddress(addressId) {
            if (!confirm('Delete this address?')) return;

            try {
                const response = await fetch('UserProfile.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=delete_address&address_id=${addressId}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ Address deleted');
                    // Remove card from DOM
                    const card = document.querySelector(`.address-card[data-id="${addressId}"]`);
                    if (card) {
                        card.style.transition = 'all 0.3s ease';
                        card.style.opacity = '0';
                        card.style.transform = 'translateX(-20px)';
                        setTimeout(() => card.remove(), 300);
                    }

                    // Show empty message if no more addresses
                    setTimeout(() => {
                        const remaining = document.querySelectorAll('.address-card');
                        if (remaining.length === 0) {
                            document.getElementById('addressList').innerHTML = `
                                <div class="no-addresses">
                                    <p>📍 No saved addresses yet.</p>
                                    <p style="font-size:13px;margin-top:5px;">Add an address for faster checkout.</p>
                                </div>
                            `;
                        }
                    }, 400);
                } else {
                    showToast('❌ ' + (data.message || 'Failed to delete'), 'error');
                }
            } catch (error) {
                showToast('❌ Error deleting address', 'error');
            }
        }

        // =============================================
        // LOGOUT
        // =============================================
        async function logoutUser() {
            if (!confirm('Are you sure you want to logout?')) return;

            try {
                const response = await fetch('UserProfile.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=logout'
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ Logged out successfully!');
                    setTimeout(() => {
                        window.location.href = '../Auth/index.php';
                    }, 1000);
                }
            } catch (error) {
                // Force redirect even on error
                window.location.href = '../Auth/index.php';
            }
        }

                // =============================================
        // INITIALIZE PAGE
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            // Animate sections on load
            const sections = document.querySelectorAll('.profile-section, .profile-hero');
            sections.forEach((section, index) => {
                section.style.opacity = '0';
                section.style.transform = 'translateY(15px)';
                section.style.transition = `all 0.4s ease ${index * 0.08}s`;

                setTimeout(() => {
                    section.style.opacity = '1';
                    section.style.transform = 'translateY(0)';
                }, 100);
            });

            // Phone input - numbers only
            const phoneInput = document.getElementById('phone');
            if (phoneInput) {
                phoneInput.addEventListener('input', function() {
                    this.value = this.value.replace(/[^0-9+\-\s\$\$]/g, '');
                });
            }

            const addrPhone = document.getElementById('addrPhone');
            if (addrPhone) {
                addrPhone.addEventListener('input', function() {
                    this.value = this.value.replace(/[^0-9+\-\s\$\$]/g, '');
                });
            }

            // ZIP code - numbers only
            const addrZip = document.getElementById('addrZip');
            if (addrZip) {
                addrZip.addEventListener('input', function() {
                    this.value = this.value.replace(/[^0-9]/g, '');
                });
            }

            // Real-time validation for editable fields
            document.querySelectorAll('.form-control').forEach(input => {
                input.addEventListener('input', function() {
                    if (this.classList.contains('editable')) {
                        if (this.value.trim()) {
                            this.style.borderColor = '#4CAF50';
                        } else if (this.hasAttribute('required')) {
                            this.style.borderColor = '#f44336';
                        }
                    }
                });
            });

            // Password strength indicator
            const newPwInput = document.getElementById('newPassword');
            if (newPwInput) {
                newPwInput.addEventListener('input', function() {
                    const val = this.value;
                    const errorEl = document.getElementById('newPasswordError');
                    if (!errorEl) return;

                    if (val.length === 0) {
                        errorEl.style.display = 'none';
                    } else if (val.length < 6) {
                        errorEl.textContent = '⚠️ Too short (min 6 characters)';
                        errorEl.style.display = 'block';
                        errorEl.style.color = '#f44336';
                    } else if (val.length < 8) {
                        errorEl.textContent = '⚡ Fair password';
                        errorEl.style.display = 'block';
                        errorEl.style.color = '#ff9800';
                    } else {
                        const hasUpper = /[A-Z]/.test(val);
                        const hasNumber = /[0-9]/.test(val);
                        const hasSpecial = /[^A-Za-z0-9]/.test(val);

                        if (hasUpper && hasNumber && hasSpecial) {
                            errorEl.textContent = '✅ Strong password';
                            errorEl.style.color = '#4CAF50';
                        } else if (hasUpper || hasNumber) {
                            errorEl.textContent = '👍 Good password';
                            errorEl.style.color = '#8BC34A';
                        } else {
                            errorEl.textContent = '⚡ Fair - add numbers or uppercase';
                            errorEl.style.color = '#ff9800';
                        }
                        errorEl.style.display = 'block';
                    }
                });
            }

            // Confirm password match check
            const confirmPwInput = document.getElementById('confirmPassword');
            if (confirmPwInput) {
                confirmPwInput.addEventListener('input', function() {
                    const newPw = document.getElementById('newPassword')?.value || '';
                    const errorEl = document.getElementById('confirmPasswordError');
                    if (!errorEl) return;

                    if (this.value.length === 0) {
                        errorEl.style.display = 'none';
                    } else if (this.value !== newPw) {
                        errorEl.textContent = '❌ Passwords do not match';
                        errorEl.style.display = 'block';
                        errorEl.style.color = '#f44336';
                    } else {
                        errorEl.textContent = '✅ Passwords match';
                        errorEl.style.display = 'block';
                        errorEl.style.color = '#4CAF50';
                    }
                });
            }
        });

        // =============================================
        // CLOSE MODAL ON OUTSIDE CLICK
        // =============================================
        document.getElementById('addressModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                closeAddressModal();
            }
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Escape = Close modal or go home
            if (e.key === 'Escape') {
                const modal = document.getElementById('addressModal');
                if (modal && modal.style.display === 'flex') {
                    closeAddressModal();
                    return;
                }

                // If editing, cancel
                if (isEditing) {
                    cancelEditProfile();
                    return;
                }

                window.location.href = 'User_platform.php';
            }

            // Ctrl+S = Save profile (when editing)
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                if (isEditing) {
                    e.preventDefault();
                    saveProfile();
                }
            }

            // Ctrl+Shift+H = Go home
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'H') {
                e.preventDefault();
                window.location.href = 'User_platform.php';
            }

            // Ctrl+Shift+O = Go to orders
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'O') {
                e.preventDefault();
                window.location.href = 'MyOrder.php';
            }

            // Ctrl+Shift+C = Go to cart
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'C') {
                e.preventDefault();
                window.location.href = 'cart.php';
            }
        });

        // =============================================
        // BACK TO TOP BUTTON
        // =============================================
        const backToTopBtn = document.createElement('button');
        backToTopBtn.innerHTML = '⬆️';
        backToTopBtn.style.cssText = `
            position: fixed; bottom: 30px; left: 30px;
            width: 50px; height: 50px; border-radius: 50%;
            background: #305f2a; color: white; border: none;
            font-size: 20px; cursor: pointer; display: none;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            transition: all 0.3s ease; z-index: 9999;
            align-items: center; justify-content: center;
        `;
        backToTopBtn.addEventListener('click', function() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
        document.body.appendChild(backToTopBtn);

        window.addEventListener('scroll', function() {
            backToTopBtn.style.display = window.scrollY > 500 ? 'flex' : 'none';
        });
    </script>
</body>
</html>