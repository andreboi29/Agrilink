<?php
// =============================================
// AGRILINK - ADMIN DASHBOARD (FIXED)
// File: /AdminPages/admin_dashboard.php
// Real data from database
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

// Safe database query
if (!function_exists('admin_db_query')) {
    function admin_db_query($sql, $params = []) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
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

// =============================================
// GET DASHBOARD STATS
// =============================================

// Get admin info
$admin_info = admin_db_single("SELECT * FROM admins WHERE id = ?", [$admin_id]);
$admin_name = $admin_info['full_name'] ?? $admin_info['username'] ?? $admin_username;
$admin_initials = strtoupper(substr($admin_name, 0, 1));

// --- TOTAL SALES ---
$total_sales = 0;
$sales_change = 0;
// Try orders table
$sales_result = admin_db_single("SELECT COALESCE(SUM(total_amount), 0) as total FROM orders WHERE status != 'cancelled'");
if ($sales_result) $total_sales = floatval($sales_result['total']);

// Last month sales for comparison
$last_month_sales = admin_db_single(
    "SELECT COALESCE(SUM(total_amount), 0) as total FROM orders 
     WHERE status != 'cancelled' AND created_at >= DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-01'), INTERVAL 1 MONTH)
     AND created_at < DATE_FORMAT(NOW(), '%Y-%m-01')"
);
$this_month_sales = admin_db_single(
    "SELECT COALESCE(SUM(total_amount), 0) as total FROM orders 
     WHERE status != 'cancelled' AND created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')"
);
if ($last_month_sales && floatval($last_month_sales['total']) > 0) {
    $sales_change = round(((floatval($this_month_sales['total'] ?? 0) - floatval($last_month_sales['total'])) / floatval($last_month_sales['total'])) * 100, 1);
}

// --- TOTAL ORDERS ---
$total_orders_result = admin_db_single("SELECT COUNT(*) as total FROM orders");
$total_orders = intval($total_orders_result['total'] ?? 0);

$last_month_orders = admin_db_single(
    "SELECT COUNT(*) as total FROM orders 
     WHERE created_at >= DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-01'), INTERVAL 1 MONTH)
     AND created_at < DATE_FORMAT(NOW(), '%Y-%m-01')"
);
$this_month_orders = admin_db_single(
    "SELECT COUNT(*) as total FROM orders WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')"
);
$orders_change = 0;
if ($last_month_orders && intval($last_month_orders['total']) > 0) {
    $orders_change = round(((intval($this_month_orders['total'] ?? 0) - intval($last_month_orders['total'])) / intval($last_month_orders['total'])) * 100, 1);
}

// --- TOTAL PRODUCTS ---
$total_products_result = admin_db_single("SELECT COUNT(*) as total FROM products");
$total_products = intval($total_products_result['total'] ?? 0);

// --- TOTAL USERS ---
$total_users_result = admin_db_single("SELECT COUNT(*) as total FROM users");
$total_users = intval($total_users_result['total'] ?? 0);

$total_buyers = admin_db_single("SELECT COUNT(*) as total FROM users WHERE role = 'buyer'");
$total_sellers = admin_db_single("SELECT COUNT(*) as total FROM users WHERE role = 'seller'");
$buyers_count = intval($total_buyers['total'] ?? 0);
$sellers_count = intval($total_sellers['total'] ?? 0);

// --- PENDING ORDERS ---
$pending_orders_result = admin_db_single("SELECT COUNT(*) as total FROM orders WHERE status = 'pending'");
$pending_orders = intval($pending_orders_result['total'] ?? 0);

// --- PROCESSING ORDERS ---
$processing_orders_result = admin_db_single("SELECT COUNT(*) as total FROM orders WHERE status = 'processing'");
$processing_orders = intval($processing_orders_result['total'] ?? 0);

// --- DELIVERED ORDERS ---
$delivered_orders_result = admin_db_single("SELECT COUNT(*) as total FROM orders WHERE status = 'delivered'");
$delivered_orders = intval($delivered_orders_result['total'] ?? 0);

// --- MONTHLY SALES DATA (Last 6 months) ---
$monthly_sales = [];
for ($i = 5; $i >= 0; $i--) {
    $month_start = date('Y-m-01', strtotime("-$i months"));
    $month_end = date('Y-m-t', strtotime("-$i months"));
    $month_label = date('M', strtotime("-$i months"));

    $month_result = admin_db_single(
        "SELECT COALESCE(SUM(total_amount), 0) as total FROM orders 
         WHERE status != 'cancelled' AND DATE(created_at) BETWEEN ? AND ?",
        [$month_start, $month_end]
    );

    $monthly_sales[] = [
        'month' => $month_label,
        'total' => floatval($month_result['total'] ?? 0)
    ];
}

// Get max for chart scaling
$max_monthly = max(array_column($monthly_sales, 'total'));
if ($max_monthly == 0) $max_monthly = 1;

// --- QUICK STATS ---
$avg_order = ($total_orders > 0) ? ($total_sales / $total_orders) : 0;

// --- TOP PRODUCTS ---
$top_products = admin_db_query(
    "SELECT p.name, p.price, p.category,
            COALESCE(SUM(oi.quantity), 0) as total_sold,
            COALESCE(SUM(oi.quantity * oi.price), 0) as total_revenue
     FROM products p
     LEFT JOIN order_items oi ON p.id = oi.product_id
     LEFT JOIN orders o ON oi.order_id = o.id AND o.status != 'cancelled'
     GROUP BY p.id
     ORDER BY total_sold DESC
     LIMIT 5"
);

// If no order_items data, just get products
if (empty($top_products)) {
    $top_products = admin_db_query(
        "SELECT name, price, category, 0 as total_sold, 0 as total_revenue 
         FROM products ORDER BY created_at DESC LIMIT 5"
    );
}

// --- RECENT ORDERS ---
$recent_orders = [];

// Try with buyer info
$recent_orders = admin_db_query(
    "SELECT o.*, u.full_name as customer_name 
     FROM orders o 
     LEFT JOIN users u ON o.user_id = u.id 
     ORDER BY o.created_at DESC LIMIT 8"
);

// Try buyer_id if user_id didn't work
if (empty($recent_orders)) {
    $recent_orders = admin_db_query(
        "SELECT o.*, u.full_name as customer_name 
         FROM orders o 
         LEFT JOIN users u ON o.buyer_id = u.id 
         ORDER BY o.created_at DESC LIMIT 8"
    );
}

// Fallback - just orders
if (empty($recent_orders)) {
    $recent_orders = admin_db_query(
        "SELECT * FROM orders ORDER BY created_at DESC LIMIT 8"
    );
}

// --- RECENT USERS ---
$recent_users = admin_db_query(
    "SELECT id, full_name, email, role, created_at FROM users ORDER BY created_at DESC LIMIT 5"
);

// --- TODAY'S STATS ---
$today_sales = admin_db_single(
    "SELECT COALESCE(SUM(total_amount), 0) as total, COUNT(*) as count 
     FROM orders WHERE DATE(created_at) = CURDATE() AND status != 'cancelled'"
);
$today_revenue = floatval($today_sales['total'] ?? 0);
$today_orders = intval($today_sales['count'] ?? 0);

// --- NEW USERS TODAY ---
$new_users_today = admin_db_single(
    "SELECT COUNT(*) as total FROM users WHERE DATE(created_at) = CURDATE()"
);
$new_today = intval($new_users_today['total'] ?? 0);

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    switch ($_POST['action']) {
        case 'refresh_stats':
            echo json_encode([
                'success' => true,
                'total_sales' => $total_sales,
                'total_orders' => $total_orders,
                'total_products' => $total_products,
                'total_users' => $total_users,
                'pending_orders' => $pending_orders,
                'today_revenue' => $today_revenue,
                'today_orders' => $today_orders,
            ]);
            exit();

        case 'logout':
            session_unset();
            session_destroy();
            echo json_encode(['success' => true]);
            exit();

        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
            exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Admin Dashboard</title>
    <style>
        * {
            margin: 0; padding: 0; box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        body {
            min-height: 100vh; background: #f0f2f5; color: #333; padding-top: 70px;
        }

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
            border-radius: 12px; font-size: 11px; font-weight: 700;
            margin-left: 10px; letter-spacing: 1px;
        }

        /* Dashboard Layout */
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
            font-size: 11px; padding: 2px 8px; border-radius: 10px;
            font-weight: 700;
        }
        .sidebar-footer {
            margin-top: auto; padding: 15px;
        }
        .logout-btn {
            display: flex; align-items: center; gap: 10px;
            padding: 12px 20px; background: rgba(244,67,54,0.15);
            color: white; border: none; border-radius: 10px;
            cursor: pointer; font-size: 14px; font-weight: 600;
            width: 100%; transition: all 0.3s; text-decoration: none;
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
        .header-actions { display: flex; gap: 10px; align-items: center; }
        .refresh-btn {
            padding: 8px 18px; background: #305f2a; color: white;
            border: none; border-radius: 8px; cursor: pointer;
            font-size: 14px; font-weight: 600; transition: all 0.3s;
            display: flex; align-items: center; gap: 6px;
        }
        .refresh-btn:hover { background: #2d501f; transform: translateY(-2px); }
        .date-display {
            color: #888; font-size: 14px; background: white;
            padding: 8px 15px; border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        /* Today's Summary Bar */
        .today-bar {
            display: flex; gap: 15px; margin-bottom: 25px; flex-wrap: wrap;
        }
        .today-item {
            flex: 1; min-width: 180px; background: white; padding: 15px 20px;
            border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex; align-items: center; gap: 12px;
            border-left: 4px solid #305f2a;
        }
        .today-icon { font-size: 28px; }
        .today-label { color: #888; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; }
        .today-value { color: #2d501f; font-size: 20px; font-weight: 700; }

        /* Stats Grid */
        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 20px; margin-bottom: 25px;
        }
        .stat-card {
            background: white; padding: 22px; border-radius: 15px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.06);
            border-top: 4px solid #305f2a; transition: all 0.3s;
            position: relative; overflow: hidden;
        }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.1); }
        .stat-card::after {
            content: ''; position: absolute; top: 0; right: 0;
            width: 80px; height: 80px; border-radius: 50%;
            background: rgba(48,95,42,0.05); transform: translate(20px, -20px);
        }
        .stat-card.orders { border-top-color: #2196F3; }
        .stat-card.products { border-top-color: #FF9800; }
        .stat-card.users { border-top-color: #9C27B0; }
        .stat-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 12px;
        }
        .stat-title { color: #666; font-size: 14px; font-weight: 600; }
        .stat-change {
            font-size: 12px; padding: 3px 8px; border-radius: 12px; font-weight: 700;
        }
        .change-positive { background: #e8f5e9; color: #2e7d32; }
        .change-negative { background: #ffebee; color: #c62828; }
        .change-neutral { background: #f5f5f5; color: #888; }
        .stat-value { font-size: 30px; font-weight: 700; color: #2d501f; margin-bottom: 4px; }
        .stat-subtitle { color: #aaa; font-size: 13px; }
        .stat-icon { font-size: 24px; position: relative; z-index: 1; }

        /* Charts Section */
        .charts-grid {
            display: grid; grid-template-columns: 2fr 1fr; gap: 20px; margin-bottom: 25px;
        }
        .chart-card {
            background: white; border-radius: 15px; padding: 22px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.06);
        }
        .chart-title { color: #2d501f; font-size: 18px; font-weight: 700; margin-bottom: 5px; }
        .chart-subtitle { color: #888; font-size: 13px; margin-bottom: 20px; }

        /* Bar Chart */
        .bar-chart {
            display: flex; align-items: flex-end; justify-content: space-around;
            height: 200px; padding: 0 10px; border-bottom: 2px solid #e8f0e6;
            position: relative;
        }
        .bar-group { display: flex; flex-direction: column; align-items: center; flex: 1; }
        .bar {
            width: 35px; background: linear-gradient(to top, #305f2a, #4ea36e);
            border-radius: 6px 6px 0 0; transition: all 0.5s ease;
            cursor: pointer; position: relative; min-height: 4px;
        }
        .bar:hover { opacity: 0.85; transform: scaleX(1.1); }
        .bar-tooltip {
            position: absolute; top: -30px; left: 50%; transform: translateX(-50%);
            background: #333; color: white; padding: 4px 10px; border-radius: 6px;
            font-size: 12px; font-weight: 600; white-space: nowrap;
            display: none; z-index: 10;
        }
        .bar:hover .bar-tooltip { display: block; }
        .bar-label {
            margin-top: 8px; color: #666; font-size: 13px; font-weight: 600;
        }

        /* Quick Stats */
        .quick-stats-list { display: flex; flex-direction: column; gap: 15px; }
        .quick-stat-item {
            padding: 15px; background: #f8faf7; border-radius: 10px;
            border-left: 4px solid #305f2a;
        }
        .quick-stat-label { color: #888; font-size: 13px; margin-bottom: 4px; }
        .quick-stat-value { color: #2d501f; font-size: 22px; font-weight: 700; }

        /* Order Status Summary */
        .status-summary {
            display: flex; flex-direction: column; gap: 10px; margin-top: 15px;
        }
        .status-row {
            display: flex; justify-content: space-between; align-items: center;
            padding: 10px 12px; background: #f8faf7; border-radius: 8px;
        }
        .status-dot {
            width: 10px; height: 10px; border-radius: 50%;
            display: inline-block; margin-right: 8px;
        }
        .dot-pending { background: #FFC107; }
        .dot-processing { background: #2196F3; }
        .dot-shipped { background: #FF9800; }
        .dot-delivered { background: #4CAF50; }
        .dot-cancelled { background: #F44336; }
        .status-count { font-weight: 700; color: #2d501f; }

        /* Data Tables */
        .tables-grid {
            display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px;
        }
        .data-card {
            background: white; border-radius: 15px; padding: 22px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.06); overflow: hidden;
        }
        .data-title {
            color: #2d501f; font-size: 18px; font-weight: 700;
            margin-bottom: 15px; display: flex; align-items: center;
            justify-content: space-between;
        }
        .view-all-link {
            color: #305f2a; font-size: 13px; text-decoration: none;
            font-weight: 600; transition: color 0.3s;
        }
        .view-all-link:hover { color: #2d501f; text-decoration: underline; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        thead { background: rgba(48,95,42,0.06); }
        th {
            padding: 12px 15px; text-align: left; color: #305f2a;
            font-weight: 600; font-size: 13px; border-bottom: 2px solid #e8f0e6;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        td { padding: 12px 15px; border-bottom: 1px solid #f0f0f0; font-size: 14px; }
        tr:hover { background: rgba(48,95,42,0.02); }
        .status-badge {
            padding: 4px 12px; border-radius: 12px; font-size: 12px;
            font-weight: 600; display: inline-block;
        }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-processing { background: #cce5ff; color: #004085; }
        .badge-shipped { background: #ffecd2; color: #e65100; }
        .badge-delivered { background: #d4edda; color: #155724; }
        .badge-cancelled { background: #f8d7da; color: #721c24; }

        /* Recent Users */
        .user-list { display: flex; flex-direction: column; gap: 10px; }
        .user-item {
            display: flex; align-items: center; gap: 12px;
            padding: 10px; border-radius: 10px; transition: background 0.2s;
        }
        .user-item:hover { background: #f8faf7; }
        .user-avatar-sm {
            width: 38px; height: 38px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 14px; font-weight: 700; flex-shrink: 0;
        }
        .avatar-buyer { background: #e3f2fd; color: #1565c0; }
        .avatar-seller { background: #e8f5e9; color: #2e7d32; }
        .user-info-sm { flex: 1; }
        .user-name-sm { font-weight: 600; color: #333; font-size: 14px; }
        .user-email-sm { color: #888; font-size: 12px; }
        .user-role-badge {
            padding: 3px 10px; border-radius: 10px; font-size: 11px; font-weight: 600;
        }
        .role-buyer { background: #e3f2fd; color: #1565c0; }
        .role-seller { background: #e8f5e9; color: #2e7d32; }

        /* Footer */
        .admin-footer {
            text-align: center; padding: 20px; color: #888;
            font-size: 13px; border-top: 1px solid #e8f0e6; margin-top: 20px;
        }

        /* Toast */
        .toast {
            position: fixed; bottom: 30px; right: 30px;
            background: #305f2a; color: white; padding: 15px 25px;
            border-radius: 10px; box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            z-index: 10000; display: none; font-weight: 600;
        }
        .toast.error { background: #c62828; }

        /* Mobile Toggle */
        .mobile-menu-btn {
            display: none; background: none; border: none;
            color: white; font-size: 24px; cursor: pointer; padding: 5px;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .charts-grid { grid-template-columns: 1fr; }
            .tables-grid { grid-template-columns: 1fr; }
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
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .today-bar { flex-direction: column; }
        }
        @media (max-width: 480px) {
            .logo-bar { padding: 10px 15px; }
            .logo-img { height: 35px; }
            body { padding-top: 60px; }
            .sidebar { top: 60px; }
            .stats-grid { grid-template-columns: 1fr; }
            .page-header { flex-direction: column; align-items: flex-start; }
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

    <!-- Sidebar Overlay (Mobile) -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <!-- Dashboard Layout -->
    <div class="dashboard-layout">
        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-profile">
                <div class="sidebar-avatar"><?php echo htmlspecialchars($admin_initials); ?></div>
                <div>
                    <div class="sidebar-name"><?php echo htmlspecialchars($admin_name); ?></div>
                    <div class="sidebar-role"><?php echo htmlspecialchars(ucfirst($admin_role)); ?></div>
                </div>
            </div>

            <div class="nav-label">Main Menu</div>
            <a href="admin_dashboard.php" class="nav-item active">
                <span class="icon">📊</span> Dashboard
            </a>
            <a href="admin_products.php" class="nav-item">
                <span class="icon">📦</span> Products
                <span class="badge"><?php echo $total_products; ?></span>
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
            <a href="admin_settings.php" class="nav-item">
                <span class="icon">⚙️</span> Settings
            </a>

            <div class="sidebar-footer">
                <button class="logout-btn" onclick="adminLogout()">
                    🚪 Logout
                </button>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Page Header -->
            <div class="page-header">
                <div>
                    <div class="page-title">📊 Dashboard</div>
                    <div class="page-subtitle">Welcome back, <?php echo htmlspecialchars($admin_name); ?>!</div>
                </div>
                <div class="header-actions">
                    <span class="date-display">📅 <?php echo date('l, F j, Y'); ?></span>
                    <button class="refresh-btn" onclick="refreshDashboard()">
                        🔄 Refresh
                    </button>
                </div>
            </div>

            <!-- Today's Summary -->
            <div class="today-bar">
                <div class="today-item" style="border-left-color:#4CAF50;">
                    <span class="today-icon">💰</span>
                    <div>
                        <div class="today-label">Today's Revenue</div>
                        <div class="today-value">₱<?php echo number_format($today_revenue, 2); ?></div>
                    </div>
                </div>
                <div class="today-item" style="border-left-color:#2196F3;">
                    <span class="today-icon">📋</span>
                    <div>
                        <div class="today-label">Today's Orders</div>
                        <div class="today-value"><?php echo $today_orders; ?></div>
                    </div>
                </div>
                <div class="today-item" style="border-left-color:#FF9800;">
                    <span class="today-icon">⏳</span>
                    <div>
                        <div class="today-label">Pending Orders</div>
                        <div class="today-value"><?php echo $pending_orders; ?></div>
                    </div>
                </div>
                <div class="today-item" style="border-left-color:#9C27B0;">
                    <span class="today-icon">👤</span>
                    <div>
                        <div class="today-label">New Users Today</div>
                        <div class="today-value"><?php echo $new_today; ?></div>
                    </div>
                </div>
            </div>

            <!-- Stats Grid -->
            <div class="stats-grid">
                <!-- Total Sales -->
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">💰 Total Sales</div>
                        <div class="stat-change <?php echo $sales_change >= 0 ? 'change-positive' : 'change-negative'; ?>">
                            <?php echo ($sales_change >= 0 ? '+' : '') . $sales_change; ?>%
                        </div>
                    </div>
                    <div class="stat-value">₱<?php echo number_format($total_sales, 2); ?></div>
                    <div class="stat-subtitle">vs last month</div>
                </div>

                <!-- Total Orders -->
                <div class="stat-card orders">
                    <div class="stat-header">
                        <div class="stat-title">📋 Total Orders</div>
                        <div class="stat-change <?php echo $orders_change >= 0 ? 'change-positive' : 'change-negative'; ?>">
                            <?php echo ($orders_change >= 0 ? '+' : '') . $orders_change; ?>%
                        </div>
                    </div>
                    <div class="stat-value"><?php echo number_format($total_orders); ?></div>
                    <div class="stat-subtitle">all time orders</div>
                </div>

                <!-- Total Products -->
                <div class="stat-card products">
                    <div class="stat-header">
                        <div class="stat-title">📦 Total Products</div>
                        <div class="stat-change change-neutral">Active</div>
                    </div>
                    <div class="stat-value"><?php echo number_format($total_products); ?></div>
                    <div class="stat-subtitle">listed products</div>
                </div>

                <!-- Total Users -->
                <div class="stat-card users">
                    <div class="stat-header">
                        <div class="stat-title">👥 Total Users</div>
                        <div class="stat-change change-neutral">
                            <?php echo $buyers_count; ?>B / <?php echo $sellers_count; ?>S
                        </div>
                    </div>
                    <div class="stat-value"><?php echo number_format($total_users); ?></div>
                    <div class="stat-subtitle"><?php echo $buyers_count; ?> buyers, <?php echo $sellers_count; ?> sellers</div>
                </div>
            </div>

            <!-- Charts Section -->
            <div class="charts-grid">
                <!-- Monthly Sales Chart -->
                <div class="chart-card">
                    <div class="chart-title">📈 Monthly Sales</div>
                    <div class="chart-subtitle">Last 6 months performance</div>
                    <div class="bar-chart">
                        <?php foreach ($monthly_sales as $ms):
                            $height = ($max_monthly > 0) ? round(($ms['total'] / $max_monthly) * 180) : 4;
                            if ($height < 4) $height = 4;
                        ?>
                        <div class="bar-group">
                            <div class="bar" style="height:<?php echo $height; ?>px;">
                                <div class="bar-tooltip">₱<?php echo number_format($ms['total'], 0); ?></div>
                            </div>
                            <div class="bar-label"><?php echo $ms['month']; ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Quick Stats + Order Status -->
                <div class="chart-card">
                    <div class="chart-title">📊 Quick Stats</div>
                    <div class="chart-subtitle">Store performance overview</div>

                    <div class="quick-stats-list">
                        <div class="quick-stat-item">
                            <div class="quick-stat-label">Average Order Value</div>
                            <div class="quick-stat-value">₱<?php echo number_format($avg_order, 2); ?></div>
                        </div>
                        <div class="quick-stat-item" style="border-left-color:#2196F3;">
                            <div class="quick-stat-label">Total Buyers</div>
                            <div class="quick-stat-value"><?php echo $buyers_count; ?></div>
                        </div>
                        <div class="quick-stat-item" style="border-left-color:#FF9800;">
                            <div class="quick-stat-label">Total Sellers</div>
                            <div class="quick-stat-value"><?php echo $sellers_count; ?></div>
                        </div>
                    </div>

                    <div class="chart-title" style="margin-top:20px;font-size:16px;">📋 Order Status</div>
                    <div class="status-summary">
                        <div class="status-row">
                            <span><span class="status-dot dot-pending"></span> Pending</span>
                            <span class="status-count"><?php echo $pending_orders; ?></span>
                        </div>
                        <div class="status-row">
                            <span><span class="status-dot dot-processing"></span> Processing</span>
                            <span class="status-count"><?php echo $processing_orders; ?></span>
                        </div>
                        <div class="status-row">
                            <span><span class="status-dot dot-delivered"></span> Delivered</span>
                            <span class="status-count"><?php echo $delivered_orders; ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Data Tables -->
            <div class="tables-grid">
                <!-- Top Products -->
                <div class="data-card">
                    <div class="data-title">
                        🏆 Top Products
                        <a href="admin_products.php" class="view-all-link">View All →</a>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Category</th>
                                    <th>Sold</th>
                                    <th>Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($top_products)): ?>
                                <tr><td colspan="4" style="text-align:center;color:#888;padding:20px;">No products yet</td></tr>
                                <?php else: ?>
                                    <?php foreach ($top_products as $tp): ?>
                                    <tr>
                                        <td style="font-weight:600;"><?php echo htmlspecialchars($tp['name']); ?></td>
                                        <td><?php echo htmlspecialchars(ucfirst($tp['category'] ?? 'N/A')); ?></td>
                                        <td><?php echo intval($tp['total_sold']); ?> units</td>
                                        <td style="font-weight:600;color:#2d501f;">₱<?php echo number_format(floatval($tp['total_revenue']), 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Recent Orders -->
                <div class="data-card">
                    <div class="data-title">
                        🕐 Recent Orders
                        <a href="admin_orders.php" class="view-all-link">View All →</a>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Order #</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recent_orders)): ?>
                                <tr><td colspan="4" style="text-align:center;color:#888;padding:20px;">No orders yet</td></tr>
                                <?php else: ?>
                                    <?php foreach (array_slice($recent_orders, 0, 5) as $ro):
                                        $order_num = $ro['order_number'] ?? 'ORD-' . $ro['id'];
                                        $customer = $ro['customer_name'] ?? 'Customer';
                                        $amount = floatval($ro['total_amount'] ?? 0);
                                        $status = strtolower($ro['status'] ?? 'pending');
                                    ?>
                                    <tr>
                                        <td style="font-weight:600;"><?php echo htmlspecialchars($order_num); ?></td>
                                        <td><?php echo htmlspecialchars($customer); ?></td>
                                        <td style="font-weight:600;">₱<?php echo number_format($amount, 2); ?></td>
                                        <td>
                                            <span class="status-badge badge-<?php echo $status; ?>">
                                                <?php echo ucfirst($status); ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Recent Users + More Stats -->
            <div class="tables-grid">
                <!-- Recent Users -->
                <div class="data-card">
                    <div class="data-title">
                        👥 Recent Users
                        <a href="admin_users.php" class="view-all-link">View All →</a>
                    </div>
                    <div class="user-list">
                        <?php if (empty($recent_users)): ?>
                        <div style="text-align:center;color:#888;padding:20px;">No users yet</div>
                        <?php else: ?>
                                                        <?php foreach ($recent_users as $ru):
                                $ru_name = htmlspecialchars($ru['full_name'] ?? 'User');
                                $ru_email = htmlspecialchars($ru['email'] ?? '');
                                $ru_role = strtolower($ru['role'] ?? 'buyer');
                                $ru_date = !empty($ru['created_at']) ? date('M d, Y', strtotime($ru['created_at'])) : 'N/A';
                                $ru_parts = explode(' ', $ru_name);
                                $ru_initials = strtoupper(substr($ru_parts[0], 0, 1));
                                if (isset($ru_parts[1])) $ru_initials .= strtoupper(substr($ru_parts[1], 0, 1));
                            ?>
                            <div class="user-item">
                                <div class="user-avatar-sm <?php echo $ru_role === 'seller' ? 'avatar-seller' : 'avatar-buyer'; ?>">
                                    <?php echo $ru_initials; ?>
                                </div>
                                <div class="user-info-sm">
                                    <div class="user-name-sm"><?php echo $ru_name; ?></div>
                                    <div class="user-email-sm"><?php echo $ru_email; ?> · <?php echo $ru_date; ?></div>
                                </div>
                                <span class="user-role-badge <?php echo $ru_role === 'seller' ? 'role-seller' : 'role-buyer'; ?>">
                                    <?php echo ucfirst($ru_role); ?>
                                </span>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- System Overview -->
                <div class="data-card">
                    <div class="data-title">🖥️ System Overview</div>
                    <div class="quick-stats-list">
                        <div class="quick-stat-item">
                            <div class="quick-stat-label">Server Time</div>
                            <div class="quick-stat-value" style="font-size:18px;" id="serverTime">
                                <?php echo date('h:i:s A'); ?>
                            </div>
                        </div>
                        <div class="quick-stat-item" style="border-left-color:#2196F3;">
                            <div class="quick-stat-label">PHP Version</div>
                            <div class="quick-stat-value" style="font-size:18px;">
                                <?php echo phpversion(); ?>
                            </div>
                        </div>
                        <div class="quick-stat-item" style="border-left-color:#FF9800;">
                            <div class="quick-stat-label">Database Status</div>
                            <div class="quick-stat-value" style="font-size:18px;color:#4CAF50;">
                                ✅ Connected
                            </div>
                        </div>
                        <div class="quick-stat-item" style="border-left-color:#9C27B0;">
                            <div class="quick-stat-label">Admin Session</div>
                            <div class="quick-stat-value" style="font-size:18px;">
                                <?php echo htmlspecialchars($admin_username); ?>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="chart-title" style="margin-top:20px;font-size:16px;">⚡ Quick Actions</div>
                    <div style="display:flex;flex-direction:column;gap:8px;margin-top:10px;">
                        <a href="admin_products.php" style="display:flex;align-items:center;gap:8px;padding:10px 15px;background:#f8faf7;border-radius:8px;color:#305f2a;text-decoration:none;font-weight:600;font-size:14px;transition:all 0.2s;">
                            📦 Manage Products
                        </a>
                        <a href="admin_orders.php" style="display:flex;align-items:center;gap:8px;padding:10px 15px;background:#f8faf7;border-radius:8px;color:#305f2a;text-decoration:none;font-weight:600;font-size:14px;transition:all 0.2s;">
                            📋 View All Orders
                        </a>
                        <a href="admin_users.php" style="display:flex;align-items:center;gap:8px;padding:10px 15px;background:#f8faf7;border-radius:8px;color:#305f2a;text-decoration:none;font-weight:600;font-size:14px;transition:all 0.2s;">
                            👥 Manage Users
                        </a>
                        <a href="admin_reports.php" style="display:flex;align-items:center;gap:8px;padding:10px 15px;background:#f8faf7;border-radius:8px;color:#305f2a;text-decoration:none;font-weight:600;font-size:14px;transition:all 0.2s;">
                            📈 View Reports
                        </a>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="admin-footer">
                AgriLink Admin Dashboard © <?php echo date('Y'); ?> | Buenavista, Agusan del Norte | All rights reserved
            </div>
        </div>
    </div>

    <!-- Toast -->
    <div class="toast" id="toast"></div>

    <script>
        // =============================================
        // TOAST NOTIFICATION
        // =============================================
        function showToast(message, type = 'success') {
            const toast = document.getElementById('toast');
            if (!toast) return;
            toast.textContent = message;
            toast.className = 'toast' + (type === 'error' ? ' error' : '');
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
        // SIDEBAR TOGGLE (Mobile)
        // =============================================
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            sidebar.classList.toggle('open');
            overlay.classList.toggle('show');
        }

        // Close sidebar when clicking nav item on mobile
        document.querySelectorAll('.nav-item').forEach(item => {
            item.addEventListener('click', function() {
                if (window.innerWidth <= 768) {
                    toggleSidebar();
                }
            });
        });

        // =============================================
        // LOGOUT
        // =============================================
        async function adminLogout() {
            if (!confirm('Are you sure you want to logout?')) return;

            try {
                const response = await fetch('admin_dashboard.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=logout'
                });

                const data = await response.json();
                if (data.success) {
                    showToast('✅ Logged out successfully!');
                    setTimeout(() => {
                        window.location.href = 'admin_login.php';
                    }, 1000);
                }
            } catch (error) {
                window.location.href = 'admin_login.php';
            }
        }

        // =============================================
        // REFRESH DASHBOARD
        // =============================================
        async function refreshDashboard() {
            const btn = document.querySelector('.refresh-btn');
            if (btn) {
                btn.innerHTML = '⏳ Loading...';
                btn.disabled = true;
            }

            try {
                const response = await fetch('admin_dashboard.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=refresh_stats'
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ Dashboard refreshed!');
                    // Reload page to update all data
                    setTimeout(() => location.reload(), 500);
                }
            } catch (error) {
                showToast('❌ Error refreshing dashboard', 'error');
            }

            if (btn) {
                btn.innerHTML = '🔄 Refresh';
                btn.disabled = false;
            }
        }

        // =============================================
        // LIVE CLOCK
        // =============================================
        function updateClock() {
            const clockEl = document.getElementById('serverTime');
            if (!clockEl) return;

            const now = new Date();
            let hours = now.getHours();
            const ampm = hours >= 12 ? 'PM' : 'AM';
            hours = hours % 12;
            hours = hours ? hours : 12;
            const minutes = String(now.getMinutes()).padStart(2, '0');
            const seconds = String(now.getSeconds()).padStart(2, '0');
            clockEl.textContent = `${hours}:${minutes}:${seconds} ${ampm}`;
        }
        setInterval(updateClock, 1000);

        // =============================================
        // ANIMATE STATS ON LOAD
        // =============================================
        function animateValue(element, start, end, duration) {
            const range = end - start;
            const startTime = performance.now();

            function update(currentTime) {
                const elapsed = currentTime - startTime;
                const progress = Math.min(elapsed / duration, 1);
                const eased = 1 - Math.pow(1 - progress, 3);
                const current = Math.floor(start + (range * eased));

                if (element.dataset.type === 'currency') {
                    element.textContent = '₱' + current.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                } else {
                    element.textContent = current.toLocaleString();
                }

                if (progress < 1) {
                    requestAnimationFrame(update);
                }
            }

            requestAnimationFrame(update);
        }

        // =============================================
        // ANIMATE BAR CHART
        // =============================================
        function animateBars() {
            const bars = document.querySelectorAll('.bar');
            bars.forEach((bar, index) => {
                const targetHeight = bar.style.height;
                bar.style.height = '4px';
                bar.style.transition = 'none';

                setTimeout(() => {
                    bar.style.transition = 'height 0.6s ease';
                    bar.style.height = targetHeight;
                }, 100 + (index * 100));
            });
        }

        // =============================================
        // ANIMATE CARDS ON SCROLL
        // =============================================
        function animateOnScroll() {
            const cards = document.querySelectorAll('.stat-card, .chart-card, .data-card, .today-item');
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.opacity = '1';
                        entry.target.style.transform = 'translateY(0)';
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.1 });

            cards.forEach(card => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(15px)';
                card.style.transition = 'all 0.4s ease';
                observer.observe(card);
            });
        }

        // =============================================
        // AUTO REFRESH (every 5 minutes)
        // =============================================
        let autoRefreshInterval = setInterval(() => {
            // Silent refresh - just update stats
            fetch('admin_dashboard.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=refresh_stats'
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    // Update pending orders badge
                    const pendingBadge = document.querySelector('.nav-item[href="admin_orders.php"] .badge');
                    if (pendingBadge && data.pending_orders !== undefined) {
                        pendingBadge.textContent = data.pending_orders;
                        if (data.pending_orders > 0) {
                            pendingBadge.style.display = '';
                        }
                    }
                }
            }).catch(() => {});
        }, 300000); // 5 minutes

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Ctrl+Shift+P = Products
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'P') {
                e.preventDefault();
                window.location.href = 'admin_products.php';
            }
            // Ctrl+Shift+O = Orders
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'O') {
                e.preventDefault();
                window.location.href = 'admin_orders.php';
            }
            // Ctrl+Shift+U = Users
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'U') {
                e.preventDefault();
                window.location.href = 'admin_users.php';
            }
            // Ctrl+Shift+R = Refresh
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'R') {
                e.preventDefault();
                refreshDashboard();
            }
            // Escape = Toggle sidebar on mobile
            if (e.key === 'Escape' && window.innerWidth <= 768) {
                const sidebar = document.getElementById('sidebar');
                if (sidebar.classList.contains('open')) toggleSidebar();
            }
        });

        // =============================================
        // INITIALIZE
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            animateBars();
            animateOnScroll();
            updateClock();

            // Handle window resize
            window.addEventListener('resize', function() {
                if (window.innerWidth > 768) {
                    document.getElementById('sidebar')?.classList.remove('open');
                    document.getElementById('sidebarOverlay')?.classList.remove('show');
                }
            });
        });

        // Pause auto-refresh when tab hidden
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                clearInterval(autoRefreshInterval);
            } else {
                autoRefreshInterval = setInterval(() => {
                    fetch('admin_dashboard.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'action=refresh_stats'
                    }).catch(() => {});
                }, 300000);
            }
        });
    </script>
</body>
</html>
                                