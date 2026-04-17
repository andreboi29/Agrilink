<?php
// =============================================
// AGRILINK - SELLER PROFILE (NO PICTURES)
// File: /SellerPage/profile.php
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

// Check for update success
if (isset($_GET['updated']) && $_GET['updated'] === '1') {
    $message = '✅ Profile updated successfully!';
    $message_type = 'success';
}

// =============================================
// HELPER FUNCTIONS FOR THIS PAGE
// =============================================

// Get user by ID
if (!function_exists('get_user_by_id')) {
    function get_user_by_id($user_id) {
        return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
    }
}

// Get seller profile
if (!function_exists('get_seller_profile')) {
    function get_seller_profile($seller_id) {
        return db_select_one("SELECT * FROM seller_profiles WHERE user_id = ?", [$seller_id]);
    }
}

// Create seller profile
if (!function_exists('create_seller_profile')) {
    function create_seller_profile($seller_id, $data) {
        $columns = ['user_id'];
        $placeholders = ['?'];
        $values = [$seller_id];

        foreach ($data as $key => $value) {
            $columns[] = $key;
            $placeholders[] = '?';
            $values[] = $value;
        }

        $sql = "INSERT INTO seller_profiles (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        return db_execute($sql, $values);
    }
}

// Format date helper
if (!function_exists('format_date')) {
    function format_date($date_string) {
        if (empty($date_string)) return 'Not specified';
        return date('d/m/Y', strtotime($date_string));
    }
}

// =============================================
// ENSURE SELLER_PROFILES SCHEMA IS UP TO DATE
// =============================================
if (!function_exists('ensure_seller_profiles_schema')) {
    function ensure_seller_profiles_schema() {
        try {
            $pdo = Database::getConnection();
            $pdo->exec("CREATE TABLE IF NOT EXISTS seller_profiles (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL UNIQUE,
                business_name VARCHAR(255) NULL,
                business_description TEXT NULL,
                business_address TEXT NULL,
                business_phone VARCHAR(50) NULL,
                business_since DATE NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // Add potentially missing columns safely
            $cols = ['owner_name' => 'VARCHAR(255)', 'business_email' => 'VARCHAR(255)', 'business_hours' => 'TEXT'];
            foreach ($cols as $col => $def) {
                try { $pdo->exec("ALTER TABLE seller_profiles ADD COLUMN $col $def NULL"); } catch (Exception $e) {}
            }
        } catch (Exception $e) {}
    }
}
ensure_seller_profiles_schema();


// =============================================
// HANDLE PROFILE UPDATE
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $business_name = trim($_POST['business_name'] ?? '');
    $business_description = trim($_POST['business_description'] ?? '');
    $owner_name = trim($_POST['owner_name'] ?? '');
    $business_email = trim($_POST['business_email'] ?? '');
    $business_phone = trim($_POST['business_phone'] ?? '');
    $business_address = trim($_POST['business_address'] ?? '');
    $business_hours = $_POST['business_hours'] ?? '';

    // Validate required fields
    if (empty($business_name) || empty($owner_name) || empty($business_email)) {
        $message = 'Please fill in all required fields.';
        $message_type = 'error';
    } elseif (!filter_var($business_email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $message_type = 'error';
    } else {
        
        $existing_profile = get_seller_profile($seller_id);

        if ($existing_profile) {
            // Update existing profile
            $sql = "UPDATE seller_profiles SET 
                    business_name = ?, business_description = ?, owner_name = ?,
                    business_email = ?, business_phone = ?, business_address = ?,
                    business_hours = ?, updated_at = NOW()
                    WHERE user_id = ?";
            $params = [
                $business_name, $business_description, $owner_name,
                $business_email, $business_phone, $business_address,
                $business_hours, $seller_id
            ];

            $result = db_execute($sql, $params);
        } else {
            // Insert new profile
            $profile_data = [
                'business_name' => $business_name,
                'business_description' => $business_description,
                'owner_name' => $owner_name,
                'business_email' => $business_email,
                'business_phone' => $business_phone,
                'business_address' => $business_address,
                'business_hours' => $business_hours,
                'business_since' => date('Y-m-d')
            ];

            $result = create_seller_profile($seller_id, $profile_data);
        }

        if ($result !== false) {
            // Update users table store name
            if (!empty($business_name)) {
                db_execute("UPDATE users SET store_name = ? WHERE id = ?", [$business_name, $seller_id]);
            }
            
            // Redirect immediately after a successful POST
            header('Location: profile.php?updated=1');
            exit();
        } else {
            $message = 'Error updating profile. Please try again.';
            $message_type = 'error';
        }
    }
}

// =============================================
// GET DATA FOR PAGE
// =============================================
$user_info = get_user_by_id($seller_id);
$seller_profile = get_seller_profile($seller_id);

// Default business hours
$default_hours = [
    'Monday' => '08:00 - 17:00',
    'Tuesday' => '08:00 - 17:00',
    'Wednesday' => '08:00 - 17:00',
    'Thursday' => '08:00 - 17:00',
    'Friday' => '08:00 - 17:00',
    'Saturday' => '08:00 - 15:00',
    'Sunday' => 'Closed'
];

// Parse business hours
$business_hours_array = $default_hours;
if (!empty($seller_profile['business_hours'])) {
    $parsed_hours = json_decode($seller_profile['business_hours'], true);
    if ($parsed_hours) {
        $business_hours_array = array_merge($default_hours, $parsed_hours);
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
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            min-height: 100vh;
            background-color: #94A949;
            padding-top: 70px; /* Adjusted for new logo bar height */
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
            display: flex; 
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

        .agri-logo {
            height: 50px;
            width: auto;
            margin-top: 6px;
            object-fit: contain;
        }

        .dashboard-container { display: flex; min-height: calc(100vh - 70px); }

        /* Sidebar */
        .sidebar {
            width: 260px;
            background: rgba(255, 255, 255, 0.95);
            padding: 25px 20px;
            box-shadow: 2px 0 15px rgba(0, 0, 0, 0.1);
            display: flex;
            flex-direction: column;
            border-radius: 0 20px 20px 0;
            transition: transform 0.3s ease;
            z-index: 1500;
        }

        .sidebar-header { margin-bottom: 40px; }

        .seller-info {
            background: rgba(48, 95, 42, 0.1);
            padding: 15px;
            border-radius: 10px;
            margin-top: 15px;
            border-left: 4px solid #305f2a;
        }
        .seller-name { font-weight: 600; color: #305f2a; margin-bottom: 5px; }
        .seller-store { font-size: 14px; color: #666; }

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
            background: rgba(48, 95, 42, 0.1);
            color: #305f2a; border-color: #99ad7f;
        }
        .nav-item.active {
            background: #305f2a; color: white; border-color: #305f2a;
        }

        .main-content { flex: 1; padding: 30px; overflow-y: auto; width: 100%; }

        /* Messages */
        .message {
            padding: 15px; margin-bottom: 20px; border-radius: 8px;
            font-weight: 600; animation: slideDown 0.3s ease;
        }
        .message.success {
            background: rgba(76, 175, 80, 0.1);
            color: #2e7d32; border: 1px solid #4caf50;
        }
        .message.error {
            background: rgba(244, 67, 54, 0.1);
            color: #c62828; border: 1px solid #f44336;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Profile Container */
        .profile-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px; padding: 40px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            margin-bottom: 40px;
        }

        /* Farm Info */
        .farm-info {
            margin-bottom: 40px; padding-bottom: 30px;
            border-bottom: 1px solid #e0e0e0;
        }
        .farm-name { font-size: 28px; color: #305f2a; margin-bottom: 10px; font-weight: 700; }
        .seller-since { color: #666; font-size: 16px; margin-bottom: 20px; }
        .seller-since strong { color: #305f2a; }

        /* About Section */
        .about-section {
            margin-bottom: 40px; padding-bottom: 30px;
            border-bottom: 1px solid #e0e0e0;
        }
        .about-section h3 { color: #305f2a; font-size: 20px; margin-bottom: 15px; font-weight: 600; }
        .about-text { line-height: 1.8; color: #555; font-size: 16px; }

        /* Contact Information */
        .contact-info {
            margin-bottom: 40px; padding-bottom: 30px;
            border-bottom: 1px solid #e0e0e0;
        }
        .contact-info h3 { color: #305f2a; font-size: 20px; margin-bottom: 20px; font-weight: 600; }

        .contact-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
        }

        .contact-item { margin-bottom: 15px; }
        .contact-label {
            color: #305f2a; font-size: 14px; font-weight: 600;
            margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px;
        }
        .contact-value { color: #333; font-size: 16px; font-weight: 500; }
        .address-lines { line-height: 1.6; }

        /* Business Hours */
        .business-hours { margin-bottom: 30px; }
        .business-hours h3 { color: #305f2a; font-size: 20px; margin-bottom: 20px; font-weight: 600; }

        .hours-table {
            width: 100%; border-collapse: collapse;
            background: #f9f9f9; border-radius: 10px;
            overflow: hidden; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }
        .hours-table th {
            background: #305f2a; color: white; padding: 15px;
            text-align: left; font-weight: 600; font-size: 16px;
        }
        .hours-table td {
            padding: 15px; border-bottom: 1px solid #e0e0e0;
            color: #333; font-size: 16px;
        }
        .hours-table tr:last-child td { border-bottom: none; }
        .hours-table tr:nth-child(even) { background: #f0f0f0; }

        .hours-closed { color: #c62828; font-weight: 600; }
        .hours-open { color: #2e7d32; }

        /* Profile Actions */
        .profile-actions { display: flex; gap: 15px; margin-top: 30px; flex-wrap: wrap; }

        .edit-button {
            background: #305f2a; color: white; border: none;
            padding: 12px 30px; font-size: 16px; border-radius: 8px;
            cursor: pointer; transition: all 0.3s ease; font-weight: 600;
        }
        .edit-button:hover {
            background: #44742e; transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        /* Modal */
        .modal {
            display: none; position: fixed; z-index: 3000; /* Higher than logo bar */
            left: 0; top: 0; width: 100%; height: 100%;
            background-color: rgba(0,0,0,0.5);
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-content {
            background-color: white; margin: 3% auto; padding: 30px;
            border-radius: 15px; width: 90%; max-width: 700px;
            max-height: 90vh; overflow-y: auto;
            box-shadow: 0 5px 30px rgba(0,0,0,0.3);
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .modal-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 20px; padding-bottom: 15px;
            border-bottom: 2px solid #305f2a;
        }
        .modal-header h2 { color: #305f2a; margin: 0; font-size: 24px; }

        .close-modal {
            background: none; border: none; font-size: 28px;
            cursor: pointer; color: #666; transition: color 0.3s;
        }
        .close-modal:hover { color: #c62828; }

        /* Form Styles */
        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block; margin-bottom: 8px;
            color: #305f2a; font-weight: 600;
        }

        .form-control {
            width: 100%; padding: 12px; border: 2px solid #ddd;
            border-radius: 8px; font-size: 16px; font-family: inherit;
            transition: border-color 0.3s;
        }
        .form-control:focus {
            border-color: #305f2a; outline: none;
            box-shadow: 0 0 0 3px rgba(48,95,42,0.1);
        }
        textarea.form-control { min-height: 100px; resize: vertical; }

        .form-actions {
            display: flex; justify-content: flex-end;
            gap: 15px; margin-top: 30px;
        }

        .btn {
            padding: 12px 25px; border: none; border-radius: 8px;
            font-size: 16px; font-weight: 600; cursor: pointer;
            transition: all 0.3s;
        }
        .btn-primary { background: #305f2a; color: white; }
        .btn-primary:hover { background: #44742e; transform: translateY(-2px); }
        .btn-secondary { background: #666; color: white; }
        .btn-secondary:hover { background: #555; }

        /* Business Hours Input */
        .days-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 15px;
        }

        .hours-input-group { margin-bottom: 10px; }
        .hours-input-group label {
            display: block; margin-bottom: 5px;
            font-weight: 600; color: #555;
        }

        .hours-input {
            display: flex; align-items: center; gap: 8px;
        }
        .hours-input input {
            flex: 1; padding: 8px; border: 1px solid #ddd;
            border-radius: 4px; font-size: 14px;
        }
        .hours-input .separator { color: #666; font-weight: 600; }

        .hours-toggle-btn {
            padding: 8px 12px; border: none; border-radius: 4px;
            cursor: pointer; font-size: 12px; font-weight: 600;
            transition: all 0.3s; white-space: nowrap;
        }
        .hours-toggle-btn.open { background: #e8f5e9; color: #2e7d32; }
        .hours-toggle-btn.closed { background: #ffebee; color: #c62828; }

        /* ========================================= */
        /* RESPONSIVE MOBILE CSS                     */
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

            .main-content {
                padding: 20px;
            }
        }

        @media (max-width: 768px) {
            .profile-container { padding: 25px; }
            .contact-grid { grid-template-columns: 1fr; }
            .modal-content { width: 95%; margin: 5% auto; padding: 20px; }
        }

        @media (max-width: 480px) {
            .logo-bar { padding: 10px; }
            .agri-logo { height: 40px; }
            body { padding-top: 70px; }
            .profile-container { padding: 20px; }
            .farm-name { font-size: 24px; }
            .days-grid { grid-template-columns: 1fr; }
            .form-actions { flex-direction: column; }
            .btn { width: 100%; text-align: center; }
        }

        /* Icons */
        .icon-dashboard::before { content: "📊"; }
        .icon-profile::before { content: "👤"; }
        .icon-chat::before { content: "💬"; }
        .icon-products::before { content: "📦"; }
        .icon-orders::before { content: "📋"; }
        .icon-settings::before { content: "⚙️"; }
        .icon-logout::before { content: "🚪"; }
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
        <div class="sidebar">
            <div class="sidebar-header">
                <?php if ($user_info): ?>
                <div class="seller-info">
                    <div class="seller-name"><?php echo htmlspecialchars($user_info['full_name'] ?? 'Seller'); ?></div>
                    <div class="seller-store"><?php echo htmlspecialchars($seller_profile['business_name'] ?? $user_info['store_name'] ?? 'AgriLink Seller'); ?></div>
                </div>
                <?php else: ?>
                <div class="seller-info">
                    <div class="seller-name"><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Seller'); ?></div>
                    <div class="seller-store">AgriLink Seller</div>
                </div>
                <?php endif; ?>
            </div>

            <div class="nav-section">
                <div class="nav-title">Options</div>
                <a href="seller_dashboard.php" class="nav-item">
                    <span class="icon-dashboard"></span> Dashboard
                </a>
                <a href="profile.php" class="nav-item active">
                    <span class="icon-profile"></span> My Profile
                </a>
                <a href="product.php" class="nav-item">
                    <span class="icon-products"></span> Products
                </a>
                <a href="orders.php" class="nav-item">
                    <span class="icon-orders"></span> Orders
                </a>
                <a href="customer_chat.php" class="nav-item">
                    <span class="icon-chat"></span> Customer Chat
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-title">Notes</div>
                <a href="settings.php" class="nav-item">
                    <span class="icon-settings"></span> Settings
                </a>
                <a href="#" class="nav-item" id="logoutBtn">
                    <span class="icon-logout"></span> Logout
                </a>
            </div>
        </div>

        <div class="main-content">
           <div style="margin-bottom: 25px;">
               <h1 style="color: white; font-size: 28px; text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.2);">My Profile</h1>
           </div>

            <?php if ($message): ?>
            <div class="message <?php echo $message_type; ?>" id="alertMessage">
                <?php echo htmlspecialchars($message); ?>
            </div>
            <?php endif; ?>

            <div class="profile-container">
                <div class="farm-info">
                    <h2 class="farm-name">
                        <?php echo htmlspecialchars($seller_profile['business_name'] ?? $user_info['store_name'] ?? 'Your Farm'); ?>
                    </h2>
                    <div class="seller-since">
                        Seller since <strong><?php echo format_date($seller_profile['business_since'] ?? $user_info['created_at'] ?? ''); ?></strong>
                    </div>
                </div>

                <div class="about-section">
                    <h3>📝 About Us</h3>
                    <div class="about-text">
                        <?php if (!empty($seller_profile['business_description'])): ?>
                            <?php echo nl2br(htmlspecialchars($seller_profile['business_description'])); ?>
                        <?php else: ?>
                            <em style="color:#999;">No description provided. Click "Edit Profile" to add information about your farm.</em>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="contact-info">
                    <h3>📞 Contact Information</h3>
                    <div class="contact-grid">
                        <div>
                            <div class="contact-item">
                                <div class="contact-label">Owner</div>
                                <div class="contact-value">
                                    <?php echo htmlspecialchars($seller_profile['owner_name'] ?? $user_info['full_name'] ?? 'Not provided'); ?>
                                </div>
                            </div>
                            <div class="contact-item">
                                <div class="contact-label">Email</div>
                                <div class="contact-value">
                                    <?php echo htmlspecialchars($seller_profile['business_email'] ?? $user_info['email'] ?? 'Not provided'); ?>
                                </div>
                            </div>
                            <div class="contact-item">
                                <div class="contact-label">Phone</div>
                                <div class="contact-value">
                                    <?php echo htmlspecialchars($seller_profile['business_phone'] ?? $user_info['phone'] ?? 'Not provided'); ?>
                                </div>
                            </div>
                        </div>
                        <div>
                            <div class="contact-item">
                                <div class="contact-label">Address</div>
                                <div class="contact-value address-lines">
                                    <?php if (!empty($seller_profile['business_address'])): ?>
                                        <?php echo nl2br(htmlspecialchars($seller_profile['business_address'])); ?>
                                    <?php elseif (!empty($user_info['address'])): ?>
                                        <?php echo nl2br(htmlspecialchars($user_info['address'])); ?>
                                    <?php else: ?>
                                        <em style="color:#999;">Address not provided</em>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="business-hours">
                    <h3>🕐 Business Hours</h3>
                    <table class="hours-table">
                        <thead>
                            <tr>
                                <th>Day</th>
                                <th>Hours</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($business_hours_array as $day => $hours): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($day); ?></strong></td>
                                <td>
                                    <?php if (strtolower($hours) === 'closed'): ?>
                                        <span class="hours-closed">❌ Closed</span>
                                    <?php else: ?>
                                        <span class="hours-open">✅ <?php echo htmlspecialchars($hours); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="profile-actions">
                    <button class="edit-button" onclick="openEditModal()">✏️ Edit Profile</button>
                </div>
            </div>
        </div>
    </div>

    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>✏️ Edit Profile</h2>
                <button class="close-modal" onclick="closeEditModal()">&times;</button>
            </div>
            
            <form method="POST" action="" id="profileForm">
                
                <div class="form-group">
                    <label for="business_name">Farm/Business Name *</label>
                    <input type="text" id="business_name" name="business_name" class="form-control" required
                           value="<?php echo htmlspecialchars($seller_profile['business_name'] ?? $user_info['store_name'] ?? ''); ?>"
                           placeholder="Enter your farm or business name">
                </div>
                
                <div class="form-group">
                    <label for="owner_name">Owner Name *</label>
                    <input type="text" id="owner_name" name="owner_name" class="form-control" required
                           value="<?php echo htmlspecialchars($seller_profile['owner_name'] ?? $user_info['full_name'] ?? ''); ?>"
                           placeholder="Enter owner's full name">
                </div>
                
                <div class="form-group">
                    <label for="business_description">Business Description</label>
                    <textarea id="business_description" name="business_description" class="form-control" rows="4"
                              placeholder="Tell customers about your farm..."><?php echo htmlspecialchars($seller_profile['business_description'] ?? ''); ?></textarea>
                </div>
                
                <div class="contact-grid">
                    <div>
                        <div class="form-group">
                            <label for="business_email">Business Email *</label>
                            <input type="email" id="business_email" name="business_email" class="form-control" required
                                   value="<?php echo htmlspecialchars($seller_profile['business_email'] ?? $user_info['email'] ?? ''); ?>"
                                   placeholder="email@example.com">
                        </div>
                        
                        <div class="form-group">
                            <label for="business_phone">Business Phone</label>
                            <input type="tel" id="business_phone" name="business_phone" class="form-control" 
                                   value="<?php echo htmlspecialchars($seller_profile['business_phone'] ?? $user_info['phone'] ?? ''); ?>"
                                   placeholder="09XX XXX XXXX">
                        </div>
                    </div>
                    
                    <div>
                        <div class="form-group">
                            <label for="business_address">Business Address</label>
                            <textarea id="business_address" name="business_address" class="form-control" rows="4"
                                      placeholder="Enter your business address..."><?php echo htmlspecialchars($seller_profile['business_address'] ?? $user_info['address'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>🕐 Business Hours</label>
                    <div id="businessHoursContainer" class="days-grid">
                        <?php 
                        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                        foreach ($days as $day): 
                            $hours = $business_hours_array[$day] ?? '08:00 - 17:00';
                            $is_closed = (strtolower($hours) === 'closed');
                            $open = '';
                            $close = '';
                            if (!$is_closed && strpos($hours, ' - ') !== false) {
                                $parts = explode(' - ', $hours);
                                $open = trim($parts[0] ?? '');
                                $close = trim($parts[1] ?? '');
                            }
                        ?>
                        <div class="hours-input-group">
                            <label><?php echo $day; ?></label>
                            <div class="hours-input">
                                <input type="time" name="hours[<?php echo $day; ?>][open]" 
                                       value="<?php echo $open; ?>" <?php echo $is_closed ? 'disabled' : ''; ?>>
                                <span class="separator">-</span>
                                <input type="time" name="hours[<?php echo $day; ?>][close]" 
                                       value="<?php echo $close; ?>" <?php echo $is_closed ? 'disabled' : ''; ?>>
                                <button type="button" 
                                        class="hours-toggle-btn <?php echo $is_closed ? 'closed' : 'open'; ?>" 
                                        onclick="toggleClosed(this, '<?php echo $day; ?>')">
                                    <?php echo $is_closed ? '❌ Closed' : '✅ Open'; ?>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="saveBtn">💾 Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // =============================================
        // HAMBURGER MENU LOGIC
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.querySelector('.sidebar');

            // Toggle Sidebar
            if (menuToggle) {
                menuToggle.addEventListener('click', function() {
                    sidebar.classList.toggle('active');
                    // Change hamburger to "X" when open
                    if (sidebar.classList.contains('active')) {
                        menuToggle.innerHTML = '✕';
                    } else {
                        menuToggle.innerHTML = '☰';
                    }
                });
            }

            // Close sidebar when clicking a nav item (on mobile)
            document.querySelectorAll('.nav-item').forEach(item => {
                if(item.id !== 'logoutBtn') { // Exclude logout from active state logic
                    item.addEventListener('click', () => {
                        if (window.innerWidth <= 1024) {
                            sidebar.classList.remove('active');
                            menuToggle.innerHTML = '☰';
                        }
                    });
                }
            });

            // =============================================
            // AUTO-HIDE MESSAGES & INITIALIZE HOURS
            // =============================================
            const alertMsg = document.getElementById('alertMessage');
            if (alertMsg) {
                const isSuccess = alertMsg.classList.contains('success');
                
                if (isSuccess) {
                    setTimeout(function() {
                        closeEditModal();
                    }, 500);
                }
                
                setTimeout(function() {
                    alertMsg.style.opacity = '0';
                    alertMsg.style.transition = 'opacity 0.5s ease';
                    setTimeout(function() {
                        alertMsg.style.display = 'none';
                    }, 500);
                }, 5000);
            }
            
            // Initialize closed days on load
            const hoursGroups = document.querySelectorAll('.hours-input-group');
            hoursGroups.forEach(group => {
                const inputs = group.querySelectorAll('input[type="time"]');
                const button = group.querySelector('.hours-toggle-btn');
                
                if (button && inputs.length === 2) {
                    if (!inputs[0].value && !inputs[1].value) {
                        inputs[0].disabled = true;
                        inputs[1].disabled = true;
                        button.textContent = '❌ Closed';
                        button.classList.remove('open');
                        button.classList.add('closed');
                    }
                }
            });
        });

        // =============================================
        // MODAL FUNCTIONS
        // =============================================
        function openEditModal() {
            document.getElementById('editModal').style.display = 'block';
            document.body.style.overflow = 'hidden';
        }
        
        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }
        
        // Close modal on outside click
        window.addEventListener('click', function(event) {
            const modal = document.getElementById('editModal');
            if (event.target === modal) {
                closeEditModal();
            }
        });
        
        // Close modal on Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeEditModal();
            }
        });

        // =============================================
        // TOGGLE BUSINESS HOURS CLOSED/OPEN
        // =============================================
        function toggleClosed(button, day) {
            const container = button.closest('.hours-input');
            const inputs = container.querySelectorAll('input[type="time"]');
            const isClosed = button.classList.contains('closed');
            
            if (isClosed) {
                // Set to Open
                inputs[0].value = '08:00';
                inputs[1].value = '17:00';
                inputs[0].disabled = false;
                inputs[1].disabled = false;
                button.textContent = '✅ Open';
                button.classList.remove('closed');
                button.classList.add('open');
            } else {
                // Set to Closed
                inputs[0].value = '';
                inputs[1].value = '';
                inputs[0].disabled = true;
                inputs[1].disabled = true;
                button.textContent = '❌ Closed';
                button.classList.remove('open');
                button.classList.add('closed');
            }
        }

        // =============================================
        // FORM SUBMISSION HANDLER
        // =============================================
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            // Validate required fields
            const businessName = document.getElementById('business_name').value.trim();
            const ownerName = document.getElementById('owner_name').value.trim();
            const businessEmail = document.getElementById('business_email').value.trim();
            
            if (!businessName) {
                e.preventDefault();
                alert('Please enter your farm/business name.');
                document.getElementById('business_name').focus();
                return;
            }
            
            if (!ownerName) {
                e.preventDefault();
                alert('Please enter the owner name.');
                document.getElementById('owner_name').focus();
                return;
            }
            
            if (!businessEmail) {
                e.preventDefault();
                alert('Please enter your business email.');
                document.getElementById('business_email').focus();
                return;
            }
            
            // Validate email format
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(businessEmail)) {
                e.preventDefault();
                alert('Please enter a valid email address.');
                document.getElementById('business_email').focus();
                return;
            }
            
            // Convert business hours to JSON
            const hoursInputs = this.querySelectorAll('input[name^="hours["]');
            const hoursByDay = {};
            
            hoursInputs.forEach(input => {
                const match = input.name.match(/^hours\[([^\]]+)\]\[(open|close)\]$/);
                if (match) {
                    const day = match[1];
                    const type = match[2];
                    if (!hoursByDay[day]) hoursByDay[day] = {};
                    hoursByDay[day][type] = input.disabled ? '' : input.value;
                }
            });
            
            // Format hours
            const hoursData = {};
            for (const [day, times] of Object.entries(hoursByDay)) {
                if (times.open && times.close) {
                    hoursData[day] = `${times.open} - ${times.close}`;
                } else {
                    hoursData[day] = 'Closed';
                }
            }
            
            // Create/update hidden input for business hours JSON
            let hiddenInput = this.querySelector('input[name="business_hours"]');
            if (!hiddenInput) {
                hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'business_hours';
                this.appendChild(hiddenInput);
            }
            hiddenInput.value = JSON.stringify(hoursData);
            
            // Re-enable disabled inputs so they submit
            hoursInputs.forEach(input => {
                if (input.disabled) {
                    input.disabled = false;
                    input.value = '';
                }
            });
            
            setTimeout(() => {
                const saveBtn = document.getElementById('saveBtn');
                if (saveBtn) {
                    saveBtn.innerHTML = '⏳ Saving...';
                    saveBtn.style.pointerEvents = 'none';
                    saveBtn.style.opacity = '0.7';
                }
            }, 10);
        });

        // =============================================
        // LOGOUT HANDLER
        // =============================================
        document.getElementById('logoutBtn').addEventListener('click', function(e) {
            e.preventDefault();
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = '../Auth/logout.php';
            }
        });

        // =============================================
        // PHONE NUMBER FORMATTING
        // =============================================
        const phoneInput = document.getElementById('business_phone');
        if (phoneInput) {
            phoneInput.addEventListener('input', function() {
                let value = this.value.replace(/[^\d+]/g, '');
                
                if (value.startsWith('09') && value.length > 4) {
                    value = value.substring(0, 4) + ' ' + value.substring(4, 7) + ' ' + value.substring(7, 11);
                }
                
                this.value = value;
            });
        }

        // =============================================
        // CHARACTER COUNTER FOR DESCRIPTION
        // =============================================
        const descriptionField = document.getElementById('business_description');
        if (descriptionField) {
            const counter = document.createElement('div');
            counter.style.cssText = 'text-align:right;font-size:12px;color:#888;margin-top:5px;';
            descriptionField.parentNode.appendChild(counter);
            
            function updateCounter() {
                const length = descriptionField.value.length;
                const maxLength = 1000;
                counter.textContent = `${length}/${maxLength} characters`;
                counter.style.color = length > maxLength ? '#c62828' : '#888';
            }
            
            descriptionField.addEventListener('input', updateCounter);
            descriptionField.setAttribute('maxlength', '1000');
            updateCounter();
        }
    </script>
</body>
</html>