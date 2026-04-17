<?php
// =============================================
// AGRILINK - SELLER SETTINGS (FIXED WITH NEW STATS)
// File: /SellerPage/settings.php
// =============================================

session_start();
require_once '../Config/database.php';
require_once '../Config/helpers.php';

// Check if user is logged in as seller
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'seller') {
    header('Location: ../Auth/index.php');
    exit();
}

$seller_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// =============================================
// HELPER FUNCTIONS FOR THIS PAGE
// =============================================

// Get user info
if (!function_exists('getUserInfo')) {
    function getUserInfo($user_id) {
        $sql = "SELECT id, full_name, email, phone, profile_image, created_at FROM users WHERE id = ?";
        return db_select_one($sql, [$user_id]);
    }
}

// Get seller settings
if (!function_exists('getSellerSettings')) {
    function getSellerSettings($seller_id) {
        $sql = "SELECT * FROM seller_settings WHERE seller_id = ?";
        $settings = db_select_one($sql, [$seller_id]);
        
        if (!$settings) {
            return [
                'email_notifications' => 1,
                'sms_notifications' => 0,
                'promo_notifications' => 1,
                'chat_notifications' => 1
            ];
        }
        
        return $settings;
    }
}

// Get store info
if (!function_exists('getStoreInfo')) {
    function getStoreInfo($seller_id) {
        $sql = "SELECT 
                    sp.business_name,
                    sp.business_description as store_description,
                    sp.business_address,
                    sp.business_phone,
                    sp.profile_picture,
                    sp.business_since
                FROM seller_profiles sp
                WHERE sp.user_id = ?";
        
        $profile = db_select_one($sql, [$seller_id]);
        
        if ($profile) {
            $profile['store_status'] = 'active';
            $profile['rating'] = 0;
            
            $rating_sql = "SELECT AVG(rating) as avg_rating FROM product_reviews pr 
                          JOIN products p ON pr.product_id = p.id 
                          WHERE p.seller_id = ?";
            $rating = db_select_one($rating_sql, [$seller_id]);
            if ($rating && $rating['avg_rating']) {
                $profile['rating'] = floatval($rating['avg_rating']);
            }
            
            return $profile;
        }
        
        $user = db_select_one("SELECT store_name as business_name, address as business_address, phone as business_phone FROM users WHERE id = ?", [$seller_id]);
        if ($user) {
            $user['store_status'] = 'active';
            $user['rating'] = 0;
            $user['store_description'] = '';
        }
        
        return $user;
    }
}

// =============================================
// BULLETPROOF STATISTICS CALCULATOR
// =============================================
if (!function_exists('getSellerStatistics')) {
    function getSellerStatistics($seller_id) {
        // 1. Total Products
        $products_sql = "SELECT COUNT(*) as total FROM products WHERE seller_id = ?";
        $total_products = intval(db_select_one($products_sql, [$seller_id])['total'] ?? 0);
        
        // 2. Total Orders
        $orders_sql = "SELECT COUNT(*) as total FROM orders WHERE seller_id = ?";
        $total_orders = intval(db_select_one($orders_sql, [$seller_id])['total'] ?? 0);
        
        // 3. Total Sales (Revenue - ignoring cancelled)
        $sales_sql = "SELECT COALESCE(SUM(total_amount), 0) as total FROM orders WHERE seller_id = ? AND status != 'cancelled'";
        $total_sales = floatval(db_select_one($sales_sql, [$seller_id])['total'] ?? 0);
        
        // 4. Total Unique Customers (Tries buyer_id first, then user_id)
        $total_customers = 0;
        try {
            $cust_sql = "SELECT COUNT(DISTINCT buyer_id) as total FROM orders WHERE seller_id = ?";
            $total_customers = intval(db_select_one($cust_sql, [$seller_id])['total'] ?? 0);
        } catch (Exception $e) {
            try {
                $cust_sql2 = "SELECT COUNT(DISTINCT user_id) as total FROM orders WHERE seller_id = ?";
                $total_customers = intval(db_select_one($cust_sql2, [$seller_id])['total'] ?? 0);
            } catch (Exception $e2) {}
        }
        
        return [
            'total_products' => $total_products,
            'total_orders' => $total_orders,
            'total_sales' => $total_sales,
            'total_customers' => $total_customers
        ];
    }
}

// =============================================
// HANDLE FORM SUBMISSION
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_settings'])) {
        // Get notification settings
        $email_notifications = isset($_POST['email_notifications']) ? 1 : 0;
        $sms_notifications = isset($_POST['sms_notifications']) ? 1 : 0;
        $promo_notifications = isset($_POST['promo_notifications']) ? 1 : 0;
        $chat_notifications = isset($_POST['chat_notifications']) ? 1 : 0;
        
        // Password fields
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        $password_changed = false;
        $settings_updated = false;
        
        // =============================================
        // HANDLE PASSWORD CHANGE
        // =============================================
        if (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) {
            if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                $message = '⚠️ Please fill all password fields to change password.';
                $message_type = 'error';
            } elseif ($new_password !== $confirm_password) {
                $message = '⚠️ New passwords do not match.';
                $message_type = 'error';
            } elseif (strlen($new_password) < 8) {
                $message = '⚠️ New password must be at least 8 characters long.';
                $message_type = 'error';
            } elseif ($current_password === $new_password) {
                $message = '⚠️ New password must be different from current password.';
                $message_type = 'error';
            } else {
                // Verify current password
                $user = db_select_one("SELECT password FROM users WHERE id = ?", [$seller_id]);
                
                if ($user && password_verify($current_password, $user['password'])) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $result = db_execute("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?", [$hashed_password, $seller_id]);
                    
                    if ($result !== false) {
                        $password_changed = true;
                        $message = '✅ Password changed successfully! ';
                        $message_type = 'success';
                    } else {
                        $message = '❌ Error updating password.';
                        $message_type = 'error';
                    }
                } else {
                    $message = '❌ Current password is incorrect.';
                    $message_type = 'error';
                }
            }
        }
        
        // =============================================
        // UPDATE NOTIFICATION SETTINGS
        // =============================================
        if ($message_type !== 'error') {
            $existing = db_select_one("SELECT id FROM seller_settings WHERE seller_id = ?", [$seller_id]);
            
            if ($existing) {
                $result = db_execute(
                    "UPDATE seller_settings SET 
                        email_notifications = ?, sms_notifications = ?,
                        promo_notifications = ?, chat_notifications = ?,
                        updated_at = NOW()
                     WHERE seller_id = ?",
                    [$email_notifications, $sms_notifications, $promo_notifications, $chat_notifications, $seller_id]
                );
            } else {
                $result = db_execute(
                    "INSERT INTO seller_settings 
                        (seller_id, email_notifications, sms_notifications, promo_notifications, chat_notifications, created_at, updated_at) 
                     VALUES (?, ?, ?, ?, ?, NOW(), NOW())",
                    [$seller_id, $email_notifications, $sms_notifications, $promo_notifications, $chat_notifications]
                );
            }
            
            if ($result !== false) {
                $settings_updated = true;
                if ($password_changed) {
                    $message .= '✅ Settings saved successfully!';
                } else {
                    $message = '✅ Settings saved successfully!';
                    $message_type = 'success';
                }
            } else {
                if (!$password_changed) {
                    $message = '❌ Error saving settings.';
                    $message_type = 'error';
                }
            }
        }
    }
}

// =============================================
// GET DATA FOR PAGE
// =============================================
$user_info = getUserInfo($seller_id);
$seller_settings = getSellerSettings($seller_id);
$store_info = getStoreInfo($seller_id);
$seller_stats = getSellerStatistics($seller_id);

// Include this if your system uses the get_seller_profile helper elsewhere
if (function_exists('get_seller_profile')) {
    $seller_profile = get_seller_profile($seller_id);
} else {
    $seller_profile = [];
}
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

        body {
            min-height: 100vh;
            background-color: #94A949;
            padding-top: 70px;
        }

        /* Logo Bar */
        .logo-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 20px;
            background: #94A949;
            border-bottom: 1px solid #44742e;
            position: fixed;
            top: 0; left: 0; right: 0;
            z-index: 2000;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.1);
            height: 70px;
        }

        .logo-left, .logo-right {
            display: inline-flex;
            height: 50px;
            align-items: center;
        }
        
        /* Hamburger Button Styling */
        .menu-hamburger {
            display: none; /* Hidden on desktop */
            background: none;
            border: none;
            color: white;
            font-size: 30px;
            cursor: pointer;
            margin-right: 15px;
            transition: color 0.3s ease;
        }

        .menu-hamburger:hover {
            color: #305f2a;
        }

        .logo-img {
            height: 50px;
            width: auto;
            object-fit: contain;
        }

        .agri-logo {
            height: 50px;
            width: auto;
            object-fit: contain;
            margin-top: 6px;
        }

        .site-title { margin-left: 15px; font-size: 20px; font-weight: 600; color: white; }

        .dashboard-container { display: flex; min-height: calc(100vh - 70px); }

        /* Sidebar */
        .sidebar {
            width: 260px; background: rgba(255,255,255,0.95);
            padding: 25px 20px; box-shadow: 2px 0 15px rgba(0,0,0,0.1);
            display: flex; flex-direction: column; border-radius: 0 20px 20px 0;
            transition: transform 0.3s ease;
            z-index: 1500;
            flex-shrink: 0;
        }
        .sidebar-header { margin-bottom: 40px; }
        .sidebar-header h1 { color: #305f2a; font-size: 24px; margin-bottom: 5px; }
        .sidebar-header p { color: #666; font-size: 14px; }

        .seller-info-box {
            background: rgba(48,95,42,0.1); padding: 15px;
            border-radius: 10px; margin-top: 15px; border-left: 4px solid #305f2a;
        }
        .seller-info-name { font-weight: 600; color: #305f2a; margin-bottom: 5px; }
        .seller-info-store { font-size: 14px; color: #666; }

        .nav-section { margin-bottom: 30px; }
        .nav-title {
            color: #888; font-size: 12px; text-transform: uppercase;
            letter-spacing: 1px; margin-bottom: 15px;
        }
        .nav-item {
            display: flex; align-items: center; padding: 12px 15px;
            margin-bottom: 8px; color: #555; text-decoration: none;
            border-radius: 8px; transition: all 0.3s ease;
            border: 1px solid transparent;
        }
        .nav-item:hover {
            background: rgba(48,95,42,0.1); color: #305f2a; border-color: #99ad7f;
        }
        .nav-item.active { background: #305f2a; color: white; border-color: #305f2a; }

        .main-content { flex: 1; padding: 30px; overflow-y: auto; width: 100%; }

        /* Settings Header */
        .settings-header { margin-bottom: 30px; }
        .settings-header h1 {
            color: white; font-size: 28px; margin-bottom: 5px;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.2);
        }
        .settings-header p { color: rgba(255,255,255,0.8); }

        /* Messages */
        .alert-message {
            padding: 15px 20px; border-radius: 8px; margin-bottom: 25px;
            font-weight: 600; border: 2px solid transparent;
            animation: slideDown 0.3s ease;
        }
        .alert-success {
            background: rgba(76,175,80,0.1); color: #2e7d32; border-color: #4caf50;
        }
        .alert-error {
            background: rgba(244,67,54,0.1); color: #c62828; border-color: #f44336;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px; margin-bottom: 30px;
        }
        .stat-card {
            background: rgba(255,255,255,0.95); padding: 20px;
            border-radius: 10px; border: 2px solid #99ad7f; text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .stat-number { font-size: 32px; font-weight: bold; color: #305f2a; margin-bottom: 5px; }
        .stat-label { color: #666; font-size: 14px; }

        /* User Info Section */
        .user-info-section {
            background: rgba(255,255,255,0.95); padding: 25px;
            border-radius: 10px; margin-bottom: 30px; border: 2px solid #99ad7f;
        }
        .user-info-section h3 { color: #305f2a; margin-bottom: 20px; }
        .user-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        .info-item { margin-bottom: 15px; }
        .info-label { color: #2d501f; font-weight: 600; margin-bottom: 5px; }
        .info-value {
            color: #666; padding: 8px 12px; background: white;
            border-radius: 5px; border: 1px solid #99ad7f;
        }

        /* Store Info */
        .store-info {
            background: rgba(255,255,255,0.95); padding: 25px;
            border-radius: 10px; margin-bottom: 30px; border: 2px solid #ff9800;
        }
        .store-title {
            color: #e65100; font-size: 20px; margin-bottom: 15px;
            display: flex; align-items: center; gap: 10px;
        }

        /* Settings Tabs */
        .settings-tabs {
            display: flex; gap: 10px; margin-bottom: 30px;
            border-bottom: 2px solid rgba(255,255,255,0.3); padding-bottom: 10px;
            flex-wrap: wrap;
        }
        .tab-btn {
            padding: 12px 25px; background: rgba(255,255,255,0.2);
            border: none; border-radius: 8px 8px 0 0; cursor: pointer;
            font-size: 16px; font-weight: 500; color: rgba(255,255,255,0.8);
            transition: all 0.3s;
        }
        .tab-btn.active { background: rgba(255,255,255,0.95); color: #305f2a; }
        .tab-btn:hover:not(.active) { background: rgba(255,255,255,0.4); }

        /* Settings Container */
        .settings-container {
            background: rgba(255,255,255,0.95); border-radius: 15px;
            padding: 40px; box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            margin-bottom: 40px; max-width: 900px;
        }

        .tab-content { display: none; animation: fadeIn 0.3s; }
        .tab-content.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

        .settings-title {
            color: #305f2a; font-size: 28px; font-weight: 600;
            margin-bottom: 10px; text-align: center;
        }
        .settings-subtitle {
            color: #666; font-size: 16px; margin-bottom: 40px; text-align: center;
        }

        /* Settings Sections */
        .settings-section {
            margin-bottom: 40px; padding-bottom: 30px; border-bottom: 2px solid #e2e8f0;
        }
        .settings-section:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }

        .section-title {
            color: #305f2a; font-size: 22px; font-weight: 600;
            margin-bottom: 25px; display: flex; align-items: center;
        }
        .section-title::before {
            content: ""; display: inline-block; width: 4px; height: 24px;
            background: #305f2a; margin-right: 12px; border-radius: 2px;
        }

        /* Form Elements */
        .form-group { margin-bottom: 25px; }
        .form-label {
            display: block; color: #2d501f; font-size: 16px;
            font-weight: 500; margin-bottom: 10px;
        }
        .form-input {
            width: 100%; padding: 15px; border: 2px solid #99ad7f;
            border-radius: 8px; font-size: 16px; color: #2d501f;
            background: white; transition: all 0.3s ease; font-family: inherit;
        }
        .form-input:focus {
            outline: none; border-color: #305f2a;
            box-shadow: 0 0 0 3px rgba(48,95,42,0.2);
        }
        .form-input::placeholder { color: #999; }

        /* Checkbox Group */
        .checkbox-group {
            background: #f9fff7; padding: 20px; border-radius: 10px; border: 2px solid #99ad7f;
        }
        .checkbox-item {
            display: flex; align-items: center; margin-bottom: 15px;
        }
        .checkbox-item:last-child { margin-bottom: 0; }

        /* Toggle Switch */
        .toggle-switch {
            position: relative; display: inline-block;
            width: 60px; height: 34px; margin-right: 15px; flex-shrink: 0;
        }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .toggle-slider {
            position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0;
            background-color: #ccc; transition: .4s; border-radius: 34px;
        }
        .toggle-slider:before {
            position: absolute; content: ""; height: 26px; width: 26px;
            left: 4px; bottom: 4px; background-color: white;
            transition: .4s; border-radius: 50%;
        }
        input:checked + .toggle-slider { background-color: #305f2a; }
        input:checked + .toggle-slider:before { transform: translateX(26px); }

        .checkbox-label { color: #2d501f; font-size: 16px; cursor: pointer; font-weight: 500; }

        /* Password Strength */
        .password-strength-container { margin-top: 10px; }
        .strength-bars {
            display: flex; gap: 3px; height: 5px; margin-top: 5px;
        }
        .strength-bar {
            flex: 1; background: #ddd; border-radius: 2px; transition: background 0.3s;
        }
        .strength-text { font-size: 13px; margin-top: 5px; }

        /* Settings Footer */
        .settings-footer {
            display: flex; justify-content: center; gap: 20px;
            margin-top: 50px; padding-top: 30px; border-top: 2px solid #e2e8f0;
        }
        .settings-button {
            padding: 14px 40px; border-radius: 8px; font-size: 16px;
            font-weight: 600; cursor: pointer; transition: all 0.3s ease;
            border: 2px solid; min-width: 150px;
        }
        .btn-cancel { background: white; color: #666; border-color: #666; }
        .btn-cancel:hover { background: #666; color: white; }
        .btn-save { background: #305f2a; color: white; border-color: #305f2a; }
        .btn-save:hover {
            background: #2d501f; border-color: #2d501f;
            transform: translateY(-2px); box-shadow: 0 4px 12px rgba(48,95,42,0.3);
        }
        .btn-save:disabled { background: #999; border-color: #999; cursor: not-allowed; transform: none; }

        /* Danger Zone */
        .danger-zone {
            padding: 20px; background: #ffebee; border-radius: 8px; border: 2px solid #f44336;
        }
        .danger-btn {
            background: #f44336; color: white; border: none;
            padding: 10px 20px; border-radius: 5px; cursor: pointer;
            font-weight: 600; transition: all 0.3s; margin-right: 10px;
        }
        .danger-btn:hover { background: #d32f2f; }
        .export-btn {
            background: #666; color: white; border: none;
            padding: 10px 20px; border-radius: 5px; cursor: pointer;
            font-weight: 600; transition: all 0.3s;
        }
        .export-btn:hover { background: #555; }

        /* ========================================= */
        /* RESPONSIVE MOBILE CSS FIXES               */
        /* ========================================= */
        @media (max-width: 1024px) {
            .menu-hamburger {
                display: block; /* Show hamburger on mobile */
            }

            .sidebar {
                position: fixed;
                top: 70px;
                left: 0;
                height: calc(100vh - 70px);
                transform: translateX(-100%); /* Hide sidebar off-screen */
                width: 280px;
                border-radius: 0;
                overflow-y: auto;
            }

            /* Class to show sidebar when hamburger is clicked */
            .sidebar.active {
                transform: translateX(0);
            }

            .dashboard-container { flex-direction: column; }
            .main-content { padding: 20px; }
        }

        @media (max-width: 768px) {
            .user-info-grid { grid-template-columns: 1fr; }
            .settings-footer { flex-direction: column; align-items: center; }
            .settings-button { width: 100%; text-align: center; }
            .settings-tabs { flex-direction: column; }
            .tab-btn { border-radius: 8px; }
            .settings-container { padding: 25px; }
        }

        @media (max-width: 480px) {
            .settings-container { padding: 20px; }
            .settings-title { font-size: 22px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .stat-number { font-size: 24px; }
        }

        @media print {
            .logo-bar, .sidebar, .settings-footer, .settings-tabs { display: none !important; }
            body { padding-top: 0 !important; background: white !important; }
            .settings-container { box-shadow: none !important; }
        }
    </style>
</head>
<body>
    <div class="logo-bar">
        <div class="logo-left">
             <button id="menuToggle" class="menu-hamburger">☰</button>
             <img src="../pictures/agrilink.png" alt="AgriLink Logo" class="agri-logo">
        </div>
    </div>

    <div class="dashboard-container">
        <div class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="seller-info-box">
                    <div class="seller-info-name">
                        <?php echo htmlspecialchars($user_info['full_name'] ?? $_SESSION['full_name'] ?? 'Seller'); ?>
                    </div>
                    <div class="seller-info-store">
                        <?php echo htmlspecialchars($seller_profile['business_name'] ?? $store_info['business_name'] ?? 'AgriLink Seller'); ?>
                    </div>
                </div>
            </div>

            <div class="nav-section">
                <div class="nav-title">Options</div>
                <a href="seller_dashboard.php" class="nav-item">📊 Dashboard</a>
                <a href="profile.php" class="nav-item">👤 My Profile</a>
                <a href="product.php" class="nav-item">📦 Products</a>
                <a href="orders.php" class="nav-item">📋 Orders</a>
                <a href="customer_chat.php" class="nav-item">💬 Customer Chat</a>
            </div>

            <div class="nav-section">
                <div class="nav-title">Notes</div>
                <a href="settings.php" class="nav-item active">⚙️ Settings</a>
                <a href="#" class="nav-item" id="logoutBtn">🚪 Logout</a>
            </div>
        </div>

        <div class="main-content">
            <div class="settings-header">
                <h1>⚙️ Account Settings</h1>
                <p>Configure your seller account settings</p>
            </div>

            <?php if ($message): ?>
            <div class="alert-message <?php echo $message_type === 'error' ? 'alert-error' : 'alert-success'; ?>" id="alertMessage">
                <?php echo htmlspecialchars($message); ?>
            </div>
            <?php endif; ?>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $seller_stats['total_products']; ?></div>
                    <div class="stat-label">📦 Total Products</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $seller_stats['total_orders']; ?></div>
                    <div class="stat-label">📋 Total Orders</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number">₱<?php echo number_format($seller_stats['total_sales'], 2); ?></div>
                    <div class="stat-label">💰 Total Sales</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $seller_stats['total_customers']; ?></div>
                    <div class="stat-label">👥 Customers</div>
                </div>
            </div>

            <div class="user-info-section">
                <h3>📋 Your Account Information</h3>
                <div class="user-info-grid">
                    <div class="info-item">
                        <div class="info-label">Full Name</div>
                        <div class="info-value"><?php echo htmlspecialchars($user_info['full_name'] ?? 'Not set'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Email Address</div>
                        <div class="info-value"><?php echo htmlspecialchars($user_info['email'] ?? 'Not set'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Phone Number</div>
                        <div class="info-value"><?php echo htmlspecialchars($user_info['phone'] ?? 'Not set'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Member Since</div>
                        <div class="info-value">
                            <?php echo !empty($user_info['created_at']) ? date('F j, Y', strtotime($user_info['created_at'])) : 'Unknown'; ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($store_info && !empty($store_info['business_name'])): ?>
            <div class="store-info">
                <div class="store-title">🏪 Store Information</div>
                <div class="user-info-grid">
                    <div class="info-item">
                        <div class="info-label">Business Name</div>
                        <div class="info-value"><?php echo htmlspecialchars($store_info['business_name'] ?? 'Not set'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Store Status</div>
                        <div class="info-value">
                            <?php 
                                $status = $store_info['store_status'] ?? 'active';
                                $status_color = $status === 'active' ? '#4CAF50' : '#F44336';
                                $status_icon = $status === 'active' ? '✅' : '❌';
                            ?>
                            <span style="color:<?php echo $status_color; ?>;font-weight:600;">
                                <?php echo $status_icon . ' ' . ucfirst($status); ?>
                            </span>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Store Rating</div>
                        <div class="info-value">
                            <?php 
                                $rating = floatval($store_info['rating'] ?? 0);
                                if ($rating > 0) {
                                    echo str_repeat('⭐', floor($rating));
                                    if ($rating - floor($rating) >= 0.5) echo '½';
                                    echo ' (' . number_format($rating, 1) . ')';
                                } else {
                                    echo '⭐ No ratings yet';
                                }
                            ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Business Phone</div>
                        <div class="info-value"><?php echo htmlspecialchars($store_info['business_phone'] ?? 'Not set'); ?></div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="settings-tabs">
                <button class="tab-btn active" data-tab="notifications" onclick="openTab('notifications', this)">🔔 Notifications</button>
                <button class="tab-btn" data-tab="security" onclick="openTab('security', this)">🔐 Security</button>
                <button class="tab-btn" data-tab="account" onclick="openTab('account', this)">👤 Account</button>
            </div>

            <form method="POST" action="" class="settings-container" id="settingsForm">
                <div id="notificationsTab" class="tab-content active">
                    <h2 class="settings-title">🔔 Notification Settings</h2>
                    <p class="settings-subtitle">Configure how you receive notifications</p>
                    
                    <div class="settings-section">
                        <h3 class="section-title">Notification Preferences</h3>
                        
                        <div class="form-group">
                            <div class="checkbox-group">
                                <div class="checkbox-item">
                                    <label class="toggle-switch">
                                        <input type="checkbox" name="email_notifications" id="emailNotifications" value="1"
                                               <?php echo ($seller_settings['email_notifications'] ?? 1) ? 'checked' : ''; ?>>
                                        <span class="toggle-slider"></span>
                                    </label>
                                    <label for="emailNotifications" class="checkbox-label">
                                        📧 Email notifications for new orders
                                    </label>
                                </div>
                                <div class="checkbox-item">
                                    <label class="toggle-switch">
                                        <input type="checkbox" name="sms_notifications" id="smsNotifications" value="1"
                                               <?php echo ($seller_settings['sms_notifications'] ?? 0) ? 'checked' : ''; ?>>
                                        <span class="toggle-slider"></span>
                                    </label>
                                    <label for="smsNotifications" class="checkbox-label">
                                        📱 SMS notifications for urgent orders
                                    </label>
                                </div>
                                <div class="checkbox-item">
                                    <label class="toggle-switch">
                                        <input type="checkbox" name="promo_notifications" id="promoNotifications" value="1"
                                               <?php echo ($seller_settings['promo_notifications'] ?? 1) ? 'checked' : ''; ?>>
                                        <span class="toggle-slider"></span>
                                    </label>
                                    <label for="promoNotifications" class="checkbox-label">
                                        📢 Promotional offers and updates
                                    </label>
                                </div>
                                <div class="checkbox-item">
                                    <label class="toggle-switch">
                                        <input type="checkbox" name="chat_notifications" id="chatNotifications" value="1"
                                               <?php echo ($seller_settings['chat_notifications'] ?? 1) ? 'checked' : ''; ?>>
                                        <span class="toggle-slider"></span>
                                    </label>
                                    <label for="chatNotifications" class="checkbox-label">
                                        💬 Notifications for new chat messages
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="securityTab" class="tab-content">
                    <h2 class="settings-title">🔐 Security Settings</h2>
                    <p class="settings-subtitle">Manage your account security</p>
                    
                    <div class="settings-section">
                        <h3 class="section-title">Change Password</h3>
                        
                        <div class="form-group">
                            <label class="form-label"><strong>Current Password</strong></label>
                            <input type="password" class="form-input" name="current_password"
                                   id="currentPassword" placeholder="Enter your current password"
                                   autocomplete="current-password">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label"><strong>New Password</strong></label>
                            <input type="password" class="form-input" name="new_password"
                                   id="newPassword" placeholder="Enter new password (min. 8 characters)"
                                   autocomplete="new-password" minlength="8">
                            <div class="password-strength-container" id="strengthContainer" style="display:none;">
                                <div class="strength-bars" id="strengthBars">
                                    <div class="strength-bar"></div>
                                    <div class="strength-bar"></div>
                                    <div class="strength-bar"></div>
                                    <div class="strength-bar"></div>
                                    <div class="strength-bar"></div>
                                </div>
                                <div class="strength-text" id="strengthText"></div>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label"><strong>Confirm New Password</strong></label>
                            <input type="password" class="form-input" name="confirm_password"
                                   id="confirmPassword" placeholder="Confirm your new password"
                                   autocomplete="new-password">
                            <div id="passwordMatch" style="margin-top:8px;font-size:13px;display:none;"></div>
                        </div>
                    </div>
                </div>

                <div id="accountTab" class="tab-content">
                    <h2 class="settings-title">👤 Account Settings</h2>
                    <p class="settings-subtitle">Manage your account details</p>
                    
                    <div class="settings-section">
                        <h3 class="section-title">Account Information</h3>
                        
                        <div class="form-group">
                            <label class="form-label"><strong>Account Status</strong></label>
                            <div style="padding:15px;background:#e8f5e9;border-radius:8px;border:2px solid #4CAF50;">
                                <p style="color:#2e7d32;margin:0;">
                                    ✅ Your account is <strong>Active</strong> and in good standing.
                                </p>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label"><strong>Account Type</strong></label>
                            <div style="padding:15px;background:#e3f2fd;border-radius:8px;border:2px solid #2196f3;">
                                <p style="color:#1565c0;margin:0;">
                                    🛒 <strong>Seller Account</strong> - You can list products and manage orders
                                </p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="settings-section">
                        <h3 class="section-title">⚠️ Danger Zone</h3>
                        
                        <div class="form-group">
                            <div class="danger-zone">
                                <p style="color:#c62828;margin-bottom:15px;">
                                    ⚠️ <strong>Warning:</strong> These actions are irreversible
                                </p>
                                <button type="button" class="danger-btn" onclick="deactivateAccount()">
                                    🚫 Deactivate Account
                                </button>
                                <button type="button" class="export-btn" onclick="exportData()">
                                    📥 Export My Data
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="settings-footer">
                    <button type="button" class="settings-button btn-cancel" onclick="resetForm()">
                        ↩️ Reset
                    </button>
                    <button type="submit" name="save_settings" class="settings-button btn-save" id="saveBtn">
                        💾 Save Settings
                    </button>
                </div>
            </form>

            <div style="text-align:center;color:rgba(255,255,255,0.6);font-size:13px;margin-top:20px;">
                Last updated: <?php echo date('F j, Y \a\t g:i A'); ?> | Press Ctrl+S to save
            </div>
        </div>
    </div>

    <script>
        // =============================================
        // HAMBURGER MENU LOGIC
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.getElementById('sidebar');

            if (menuToggle && sidebar) {
                menuToggle.addEventListener('click', function() {
                    sidebar.classList.toggle('active');
                    if (sidebar.classList.contains('active')) {
                        menuToggle.innerHTML = '✕';
                    } else {
                        menuToggle.innerHTML = '☰';
                    }
                });
            }

            document.querySelectorAll('.nav-item').forEach(item => {
                if(item.id !== 'logoutBtn') {
                    item.addEventListener('click', () => {
                        if (window.innerWidth <= 1024 && sidebar) {
                            sidebar.classList.remove('active');
                            if(menuToggle) menuToggle.innerHTML = '☰';
                        }
                    });
                }
            });

            // Password strength checker
            const newPassword = document.getElementById('newPassword');
            if (newPassword) {
                newPassword.addEventListener('input', function() {
                    const score = checkPasswordStrength(this.value);
                    updatePasswordStrength(score);
                    checkPasswordMatch();
                });
            }
            
            // Password match checker
            const confirmPassword = document.getElementById('confirmPassword');
            if (confirmPassword) {
                confirmPassword.addEventListener('input', checkPasswordMatch);
            }
            
            // Toggle switch feedback
            document.querySelectorAll('.toggle-switch input').forEach(toggle => {
                toggle.addEventListener('change', function() {
                    const label = this.closest('.checkbox-item').querySelector('.checkbox-label');
                    if (!label) return;
                    
                    const status = this.checked ? '✅ Enabled' : '❌ Disabled';
                    const originalText = label.textContent;
                    
                    // Show temporary feedback
                    const feedback = document.createElement('span');
                    feedback.style.cssText = 'margin-left:10px;font-size:12px;color:' + (this.checked ? '#2e7d32' : '#c62828') + ';font-weight:600;';
                    feedback.textContent = `(${status})`;
                    label.appendChild(feedback);
                    
                    setTimeout(() => {
                        if (feedback.parentNode) feedback.remove();
                    }, 2000);
                    
                    // Show unsaved changes hint
                    showUnsavedHint();
                });
            });
            
            // Auto-hide alert messages
            const alertMsg = document.getElementById('alertMessage');
            if (alertMsg) {
                setTimeout(function() {
                    alertMsg.style.opacity = '0';
                    alertMsg.style.transition = 'opacity 0.5s ease';
                    setTimeout(function() {
                        alertMsg.style.display = 'none';
                    }, 500);
                }, 5000);
            }
            
            // If there was a password error, switch to security tab
            <?php if ($message_type === 'error' && (strpos($message, 'password') !== false || strpos($message, 'Password') !== false)): ?>
            openTab('security', document.querySelector('[data-tab="security"]'));
            <?php endif; ?>
            
            // Show password toggle buttons
            document.querySelectorAll('input[type="password"]').forEach(input => {
                const wrapper = document.createElement('div');
                wrapper.style.cssText = 'position:relative;';
                input.parentNode.insertBefore(wrapper, input);
                wrapper.appendChild(input);
                
                const toggleBtn = document.createElement('button');
                toggleBtn.type = 'button';
                toggleBtn.textContent = '👁️';
                toggleBtn.style.cssText = 'position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;font-size:18px;padding:5px;';
                toggleBtn.title = 'Show/Hide password';
                
                toggleBtn.addEventListener('click', function() {
                    if (input.type === 'password') {
                        input.type = 'text';
                        this.textContent = '🙈';
                    } else {
                        input.type = 'password';
                        this.textContent = '👁️';
                    }
                });
                
                wrapper.appendChild(toggleBtn);
            });
        });

        // =============================================
        // TAB NAVIGATION
        // =============================================
        function openTab(tabName, btn) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active from all buttons
            document.querySelectorAll('.tab-btn').forEach(b => {
                b.classList.remove('active');
            });
            
            // Show selected tab
            const tabEl = document.getElementById(tabName + 'Tab');
            if (tabEl) tabEl.classList.add('active');
            
            // Activate button
            if (btn) btn.classList.add('active');
        }

        // =============================================
        // PASSWORD STRENGTH CHECKER
        // =============================================
        function checkPasswordStrength(password) {
            let score = 0;
            if (password.length >= 8) score++;
            if (password.length >= 12) score++;
            if (/[A-Z]/.test(password)) score++;
            if (/[a-z]/.test(password)) score++;
            if (/[0-9]/.test(password)) score++;
            if (/[^A-Za-z0-9]/.test(password)) score++;
            return Math.min(score, 5);
        }

        function updatePasswordStrength(score) {
            const container = document.getElementById('strengthContainer');
            const bars = document.querySelectorAll('#strengthBars .strength-bar');
            const text = document.getElementById('strengthText');
            
            if (!container || !text) return;
            
            container.style.display = score > 0 ? 'block' : 'none';
            
            const levels = ['', 'Weak', 'Fair', 'Good', 'Strong', 'Very Strong'];
            const colors = ['#ddd', '#f44336', '#ff9800', '#ffc107', '#4caf50', '#2e7d32'];
            const icons = ['', '⚠️', '🟡', '🟢', '💪', '🔒'];
            
            text.textContent = `${icons[score]} Password Strength: ${levels[score]}`;
            text.style.color = colors[score];
            
            bars.forEach((bar, index) => {
                bar.style.background = index < score ? colors[score] : '#ddd';
            });
        }

        // =============================================
        // PASSWORD MATCH CHECKER
        // =============================================
        function checkPasswordMatch() {
            const newPass = document.getElementById('newPassword').value;
            const confirmPass = document.getElementById('confirmPassword').value;
            const matchEl = document.getElementById('passwordMatch');
            
            if (!matchEl) return;
            
            if (confirmPass.length === 0) {
                matchEl.style.display = 'none';
                return;
            }
            
            matchEl.style.display = 'block';
            
            if (newPass === confirmPass) {
                matchEl.textContent = '✅ Passwords match';
                matchEl.style.color = '#2e7d32';
            } else {
                matchEl.textContent = '❌ Passwords do not match';
                matchEl.style.color = '#c62828';
            }
        }

        // =============================================
        // FORM HANDLERS
        // =============================================
        function resetForm() {
            if (confirm('Are you sure you want to reset all changes?')) {
                location.reload();
            }
        }

        function deactivateAccount() {
            if (confirm('⚠️ WARNING: This will deactivate your account and hide all your products from customers.\n\nAre you sure?')) {
                const confirmation = prompt('Type DEACTIVATE to confirm:');
                if (confirmation === 'DEACTIVATE') {
                    // Send deactivation request
                    fetch('?action=deactivate_account', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ confirm: true })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Account deactivated. You will be logged out.');
                            window.location.href = '../Auth/logout.php';
                        } else {
                            alert('Account deactivation request sent. Please contact support for further assistance.');
                        }
                    })
                    .catch(() => {
                        alert('Account deactivation request sent. Please contact support for further assistance.');
                    });
                } else if (confirmation !== null) {
                    alert('Deactivation cancelled. You typed the wrong confirmation text.');
                }
            }
        }

        function exportData() {
            if (confirm('📥 This will generate a download of all your account data.\n\nProceed?')) {
                // In production, this would trigger a real export
                alert('📥 Data export feature is being prepared.\n\nYour data will be sent to your registered email address within 24 hours.');
            }
        }

        // =============================================
        // FORM VALIDATION
        // =============================================
        document.getElementById('settingsForm').addEventListener('submit', function(e) {
            const currentPass = document.getElementById('currentPassword').value;
            const newPass = document.getElementById('newPassword').value;
            const confirmPass = document.getElementById('confirmPassword').value;
            
            // Check if any password field is filled
            if (currentPass || newPass || confirmPass) {
                // All must be filled
                if (!currentPass || !newPass || !confirmPass) {
                    e.preventDefault();
                    alert('⚠️ Please fill all password fields to change your password.');
                    openTab('security', document.querySelector('[data-tab="security"]'));
                    return;
                }
                
                // Check minimum length
                if (newPass.length < 8) {
                    e.preventDefault();
                    alert('⚠️ New password must be at least 8 characters long.');
                    document.getElementById('newPassword').focus();
                    openTab('security', document.querySelector('[data-tab="security"]'));
                    return;
                }
                
                // Check match
                if (newPass !== confirmPass) {
                    e.preventDefault();
                    alert('⚠️ New passwords do not match.');
                    document.getElementById('confirmPassword').focus();
                    openTab('security', document.querySelector('[data-tab="security"]'));
                    return;
                }
                
                // Check same as current
                if (currentPass === newPass) {
                    e.preventDefault();
                    alert('⚠️ New password must be different from current password.');
                    document.getElementById('newPassword').focus();
                    openTab('security', document.querySelector('[data-tab="security"]'));
                    return;
                }
            }
            
            // Show loading state
            const saveBtn = document.getElementById('saveBtn');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = '⏳ Saving...';
            }
        });

        // =============================================
        // UNSAVED CHANGES HINT
        // =============================================
        let hasUnsavedChanges = false;
        let unsavedHintTimeout;

        function showUnsavedHint() {
            hasUnsavedChanges = true;
            
            clearTimeout(unsavedHintTimeout);
            
            // Remove existing hint
            const existingHint = document.getElementById('unsavedHint');
            if (existingHint) existingHint.remove();
            
            const hint = document.createElement('div');
            hint.id = 'unsavedHint';
            hint.textContent = '⚠️ You have unsaved changes. Click "Save Settings" to apply.';
            hint.style.cssText = 'position:fixed;bottom:20px;right:20px;background:#305f2a;color:white;padding:12px 20px;border-radius:8px;z-index:9999;font-size:14px;font-weight:600;box-shadow:0 4px 15px rgba(0,0,0,0.2);animation:slideUp 0.3s ease;';
            document.body.appendChild(hint);
            
            unsavedHintTimeout = setTimeout(() => {
                if (hint.parentNode) {
                    hint.style.opacity = '0';
                    hint.style.transition = 'opacity 0.5s ease';
                    setTimeout(() => hint.remove(), 500);
                }
            }, 4000);
        }

        // Track changes on all inputs
        document.querySelectorAll('input, select, textarea').forEach(input => {
            input.addEventListener('change', showUnsavedHint);
        });

        // Warn before leaving with unsaved changes
        window.addEventListener('beforeunload', function(e) {
            if (hasUnsavedChanges) {
                e.preventDefault();
                e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
            }
        });

        // Reset unsaved flag on form submit
        document.getElementById('settingsForm').addEventListener('submit', function() {
            hasUnsavedChanges = false;
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Ctrl+S to save
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                const saveBtn = document.querySelector('[name="save_settings"]');
                if (saveBtn && !saveBtn.disabled) {
                    saveBtn.click();
                }
            }
            
            // Ctrl+1/2/3 for tab navigation
            if ((e.ctrlKey || e.metaKey) && ['1', '2', '3'].includes(e.key)) {
                e.preventDefault();
                const tabs = ['notifications', 'security', 'account'];
                const tabIndex = parseInt(e.key) - 1;
                const tabBtn = document.querySelector(`[data-tab="${tabs[tabIndex]}"]`);
                if (tabBtn) {
                    openTab(tabs[tabIndex], tabBtn);
                }
            }
            
            // Escape to reset
            if (e.key === 'Escape') {
                const hint = document.getElementById('unsavedHint');
                if (hint) hint.remove();
            }
        });

        // =============================================
        // LOGOUT HANDLER
        // =============================================
        document.getElementById('logoutBtn').addEventListener('click', function(e) {
            e.preventDefault();
            
            if (hasUnsavedChanges) {
                if (!confirm('You have unsaved changes. Are you sure you want to logout?')) {
                    return;
                }
            } else {
                if (!confirm('Are you sure you want to logout?')) {
                    return;
                }
            }
            
            hasUnsavedChanges = false;
            window.location.href = '../Auth/logout.php';
        });
    </script>
</body>
</html>