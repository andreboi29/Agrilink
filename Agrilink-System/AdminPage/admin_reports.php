<?php
// =============================================
// AGRILINK - ADMIN REPORTS & ANALYTICS (FIXED)
// File: /AdminPages/admin_reports.php
// Full analytics with real database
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

// =============================================
// GET ADMIN INFO
// =============================================
$admin_info = admin_db_single("SELECT * FROM admins WHERE id = ?", [$admin_id]);
$admin_name = $admin_info['full_name'] ?? $admin_username;
$admin_initials = strtoupper(substr($admin_name, 0, 1));

// =============================================
// DATE RANGE FILTER
// =============================================
$range = trim($_GET['range'] ?? '30');
$custom_from = trim($_GET['from'] ?? '');
$custom_to = trim($_GET['to'] ?? '');

switch ($range) {
    case '7': $date_from = date('Y-m-d', strtotime('-7 days')); $range_label = 'Last 7 Days'; break;
    case '14': $date_from = date('Y-m-d', strtotime('-14 days')); $range_label = 'Last 14 Days'; break;
    case '30': $date_from = date('Y-m-d', strtotime('-30 days')); $range_label = 'Last 30 Days'; break;
    case '90': $date_from = date('Y-m-d', strtotime('-90 days')); $range_label = 'Last 90 Days'; break;
    case '365': $date_from = date('Y-m-d', strtotime('-365 days')); $range_label = 'Last Year'; break;
    case 'all': $date_from = '2000-01-01'; $range_label = 'All Time'; break;
    case 'custom':
        $date_from = !empty($custom_from) ? $custom_from : date('Y-m-d', strtotime('-30 days'));
        $custom_to = !empty($custom_to) ? $custom_to : date('Y-m-d');
        $range_label = "Custom: $date_from to $custom_to";
        break;
    default: $date_from = date('Y-m-d', strtotime('-30 days')); $range_label = 'Last 30 Days';
}
$date_to = ($range === 'custom' && !empty($custom_to)) ? $custom_to : date('Y-m-d');

// =============================================
// HANDLE AJAX EXPORT
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => ''];

    switch ($_POST['action']) {
        case 'export_report':
            $report_type = trim($_POST['report_type'] ?? 'sales');
            $export_from = trim($_POST['date_from'] ?? $date_from);
            $export_to = trim($_POST['date_to'] ?? $date_to);

            switch ($report_type) {
                case 'sales':
                    // FIXED: Now safely uses only buyer_id
                    $data = admin_db_query(
                        "SELECT o.*, u.full_name as customer_name, u.email as customer_email
                         FROM orders o
                         LEFT JOIN users u ON o.buyer_id = u.id
                         WHERE DATE(o.created_at) BETWEEN ? AND ?
                         ORDER BY o.created_at DESC",
                        [$export_from, $export_to]
                    );
                    $response['success'] = true;
                    $response['data'] = $data;
                    $response['type'] = 'sales';
                    break;

                case 'products':
                    $data = admin_db_query(
                        "SELECT p.*, u.full_name as seller_name,
                                COALESCE((SELECT SUM(oi.quantity) FROM order_items oi JOIN orders o ON oi.order_id = o.id WHERE oi.product_id = p.id AND o.status != 'cancelled'), 0) as total_sold
                         FROM products p
                         LEFT JOIN users u ON p.seller_id = u.id
                         ORDER BY total_sold DESC",
                        []
                    );
                    $response['success'] = true;
                    $response['data'] = $data;
                    $response['type'] = 'products';
                    break;

                case 'users':
                    // FIXED: Now safely uses only buyer_id
                    $data = admin_db_query(
                        "SELECT u.*,
                                COALESCE((SELECT COUNT(*) FROM orders o WHERE o.buyer_id = u.id), 0) as order_count,
                                COALESCE((SELECT SUM(o.total_amount) FROM orders o WHERE o.buyer_id = u.id AND o.status != 'cancelled'), 0) as total_spent
                         FROM users u
                         WHERE DATE(u.created_at) BETWEEN ? AND ?
                         ORDER BY total_spent DESC",
                        [$export_from, $export_to]
                    );
                    $response['success'] = true;
                    $response['data'] = $data;
                    $response['type'] = 'users';
                    break;
            }
            break;

        case 'logout':
            session_unset();
            session_destroy();
            $response['success'] = true;
            break;
    }

    echo json_encode($response);
    exit();
}

// =============================================
// GATHER REPORT DATA
// =============================================

// --- OVERVIEW STATS ---
$overview = [
    'total_revenue' => floatval(admin_db_single(
        "SELECT COALESCE(SUM(total_amount), 0) as t FROM orders WHERE status != 'cancelled' AND DATE(created_at) BETWEEN ? AND ?",
        [$date_from, $date_to]
    )['t'] ?? 0),
    'total_orders' => intval(admin_db_single(
        "SELECT COUNT(*) as c FROM orders WHERE DATE(created_at) BETWEEN ? AND ?",
        [$date_from, $date_to]
    )['c'] ?? 0),
    'completed_orders' => intval(admin_db_single(
        "SELECT COUNT(*) as c FROM orders WHERE status = 'delivered' AND DATE(created_at) BETWEEN ? AND ?",
        [$date_from, $date_to]
    )['c'] ?? 0),
    'cancelled_orders' => intval(admin_db_single(
        "SELECT COUNT(*) as c FROM orders WHERE status = 'cancelled' AND DATE(created_at) BETWEEN ? AND ?",
        [$date_from, $date_to]
    )['c'] ?? 0),
    'new_users' => intval(admin_db_single(
        "SELECT COUNT(*) as c FROM users WHERE DATE(created_at) BETWEEN ? AND ?",
        [$date_from, $date_to]
    )['c'] ?? 0),
    
    // Total Production (Current Stock + Total All Time Sold)
    'total_production' => floatval(admin_db_single(
        "SELECT (SELECT COALESCE(SUM(stock), 0) FROM products) + (SELECT COALESCE(SUM(quantity), 0) FROM order_items oi JOIN orders o ON oi.order_id = o.id WHERE o.status != 'cancelled') as t"
    )['t'] ?? 0),
];

// Average order value
$overview['avg_order'] = $overview['total_orders'] > 0
    ? $overview['total_revenue'] / $overview['total_orders']
    : 0;

// Completion rate
$overview['completion_rate'] = $overview['total_orders'] > 0
    ? round(($overview['completed_orders'] / $overview['total_orders']) * 100, 1)
    : 0;

// --- PREVIOUS PERIOD COMPARISON ---
$days_diff = max(1, (strtotime($date_to) - strtotime($date_from)) / 86400);
$prev_from = date('Y-m-d', strtotime($date_from . " -$days_diff days"));
$prev_to = date('Y-m-d', strtotime($date_from . ' -1 day'));

$prev_revenue = floatval(admin_db_single(
    "SELECT COALESCE(SUM(total_amount), 0) as t FROM orders WHERE status != 'cancelled' AND DATE(created_at) BETWEEN ? AND ?",
    [$prev_from, $prev_to]
)['t'] ?? 0);

$prev_orders = intval(admin_db_single(
    "SELECT COUNT(*) as c FROM orders WHERE DATE(created_at) BETWEEN ? AND ?",
    [$prev_from, $prev_to]
)['c'] ?? 0);

$revenue_change = $prev_revenue > 0 ? round((($overview['total_revenue'] - $prev_revenue) / $prev_revenue) * 100, 1) : 0;
$orders_change = $prev_orders > 0 ? round((($overview['total_orders'] - $prev_orders) / $prev_orders) * 100, 1) : 0;

// --- DAILY REVENUE (for chart) ---
$daily_revenue = admin_db_query(
    "SELECT DATE(created_at) as date, COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as revenue
     FROM orders WHERE status != 'cancelled' AND DATE(created_at) BETWEEN ? AND ?
     GROUP BY DATE(created_at) ORDER BY date ASC",
    [$date_from, $date_to]
);

// --- ORDER STATUS BREAKDOWN ---
$status_breakdown = admin_db_query(
    "SELECT status, COUNT(*) as count, COALESCE(SUM(total_amount), 0) as revenue
     FROM orders WHERE DATE(created_at) BETWEEN ? AND ?
     GROUP BY status ORDER BY count DESC",
    [$date_from, $date_to]
);

// --- TOP SELLING PRODUCTS ---
$top_products = admin_db_query(
    "SELECT p.name, p.category, p.price, p.image, p.stock,
            COALESCE(SUM(oi.quantity), 0) as total_sold,
            COALESCE(SUM(oi.quantity * oi.price), 0) as total_revenue
     FROM order_items oi
     JOIN products p ON oi.product_id = p.id
     JOIN orders o ON oi.order_id = o.id
     WHERE o.status != 'cancelled' AND DATE(o.created_at) BETWEEN ? AND ?
     GROUP BY p.id ORDER BY total_sold DESC LIMIT 10",
    [$date_from, $date_to]
);

// --- TOP CATEGORIES ---
$top_categories = admin_db_query(
    "SELECT p.category, COUNT(DISTINCT oi.order_id) as order_count,
            COALESCE(SUM(oi.quantity), 0) as total_sold,
            COALESCE(SUM(oi.quantity * oi.price), 0) as total_revenue
     FROM order_items oi
     JOIN products p ON oi.product_id = p.id
     JOIN orders o ON oi.order_id = o.id
     WHERE o.status != 'cancelled' AND DATE(o.created_at) BETWEEN ? AND ?
     GROUP BY p.category ORDER BY total_revenue DESC LIMIT 8",
    [$date_from, $date_to]
);

// --- TOP CUSTOMERS ---
// FIXED: Now safely uses only buyer_id
$top_customers = admin_db_query(
    "SELECT u.full_name, u.email, u.role,
            COUNT(o.id) as order_count,
            COALESCE(SUM(o.total_amount), 0) as total_spent
     FROM orders o
     LEFT JOIN users u ON o.buyer_id = u.id
     WHERE o.status != 'cancelled' AND DATE(o.created_at) BETWEEN ? AND ?
     GROUP BY u.id ORDER BY total_spent DESC LIMIT 10",
    [$date_from, $date_to]
);

// --- RECENT ORDERS ---
// FIXED: Now safely uses only buyer_id
$recent_orders = admin_db_query(
    "SELECT o.*, u.full_name as customer_name
     FROM orders o
     LEFT JOIN users u ON o.buyer_id = u.id
     WHERE DATE(o.created_at) BETWEEN ? AND ?
     ORDER BY o.created_at DESC LIMIT 10",
    [$date_from, $date_to]
);

// --- PAYMENT METHOD BREAKDOWN ---
$payment_methods = admin_db_query(
    "SELECT COALESCE(payment_method, 'Unknown') as method, COUNT(*) as count,
            COALESCE(SUM(total_amount), 0) as revenue
     FROM orders WHERE DATE(created_at) BETWEEN ? AND ?
     GROUP BY payment_method ORDER BY count DESC",
    [$date_from, $date_to]
);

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
    <title>AgriLink - Reports & Analytics</title>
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
            margin-bottom: 20px; flex-wrap: wrap; gap: 15px;
        }
        .page-title { color: #2d501f; font-size: 26px; font-weight: 700; }
        .page-subtitle { color: #888; font-size: 14px; margin-top: 3px; }
        .header-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }

        /* Date Range Picker */
        .date-range-bar {
            display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap; align-items: center;
            background: white; padding: 12px 18px; border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .range-pill {
            padding: 7px 16px; border: 2px solid #e0e0e0; border-radius: 20px;
            background: white; cursor: pointer; font-size: 13px;
            font-weight: 600; color: #666; transition: all 0.3s;
            text-decoration: none;
        }
        .range-pill:hover { border-color: #305f2a; color: #305f2a; }
        .range-pill.active { background: #305f2a; color: white; border-color: #305f2a; }
        .date-input {
            padding: 7px 12px; border: 2px solid #e0e0e0; border-radius: 8px;
            font-size: 13px; transition: border-color 0.3s;
        }
        .date-input:focus { outline: none; border-color: #305f2a; }
        .range-label { color: #888; font-size: 13px; margin-left: auto; font-style: italic; }

        /* Overview Stats */
        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px; margin-bottom: 25px;
        }
        .stat-card {
            background: white; padding: 20px; border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-left: 4px solid #305f2a; transition: all 0.3s;
        }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        .stat-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
        .stat-icon { font-size: 28px; }
        .stat-change {
            font-size: 12px; font-weight: 700; padding: 3px 8px;
            border-radius: 10px;
        }
        .stat-change.up { background: #e8f5e9; color: #2e7d32; }
        .stat-change.down { background: #ffebee; color: #c62828; }
        .stat-change.neutral { background: #f5f5f5; color: #888; }
        .stat-value { font-size: 24px; font-weight: 700; color: #2d501f; margin-bottom: 4px; }
        .stat-label { color: #888; font-size: 13px; }
        .stat-card.revenue { border-left-color: #4CAF50; }
        .stat-card.orders { border-left-color: #2196F3; }
        .stat-card.avg { border-left-color: #FF9800; }
        .stat-card.users { border-left-color: #9C27B0; }
        .stat-card.products { border-left-color: #00BCD4; }
        .stat-card.rate { border-left-color: #FF5722; }

        /* Report Sections */
        .report-grid {
            display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px;
        }
        .report-card {
            background: white; border-radius: 15px; overflow: hidden;
            box-shadow: 0 3px 15px rgba(0,0,0,0.06);
        }
        .report-card.full { grid-column: 1 / -1; }
        .report-header {
            display: flex; justify-content: space-between; align-items: center;
            padding: 18px 20px; border-bottom: 1px solid #f0f0f0;
        }
        .report-title { color: #2d501f; font-size: 16px; font-weight: 700; }
        .report-subtitle { color: #888; font-size: 12px; }
        .report-body { padding: 20px; }

        /* Chart Container */
        .chart-container { position: relative; width: 100%; min-height: 250px; }
        .chart-bar-container {
            display: flex; align-items: flex-end; gap: 4px;
            height: 200px; padding: 0 5px;
        }
        .chart-bar-wrapper { flex: 1; display: flex; flex-direction: column; align-items: center; }
        .chart-bar {
            width: 100%; min-width: 8px; max-width: 40px;
            background: linear-gradient(to top, #305f2a, #4CAF50);
            border-radius: 4px 4px 0 0; transition: all 0.3s;
            cursor: pointer; position: relative;
        }
        .chart-bar:hover { background: linear-gradient(to top, #2d501f, #66BB6A); }
        .chart-bar-label {
            font-size: 9px; color: #888; margin-top: 5px;
            text-align: center; white-space: nowrap;
            overflow: hidden; text-overflow: ellipsis; max-width: 50px;
        }
        .chart-tooltip {
            display: none; position: absolute; bottom: 100%; left: 50%;
            transform: translateX(-50%); background: #333; color: white;
            padding: 6px 10px; border-radius: 6px; font-size: 11px;
            white-space: nowrap; z-index: 10; margin-bottom: 5px;
        }
        .chart-bar:hover .chart-tooltip { display: block; }
        .chart-legend {
            display: flex; gap: 15px; justify-content: center;
            margin-top: 15px; flex-wrap: wrap;
        }
        .chart-legend-item { display: flex; align-items: center; gap: 5px; font-size: 12px; color: #666; }
        .legend-dot { width: 10px; height: 10px; border-radius: 50%; }

        /* Donut Chart */
        .donut-container { display: flex; align-items: center; gap: 25px; flex-wrap: wrap; }
        .donut-chart {
            width: 160px; height: 160px; border-radius: 50%;
            position: relative; flex-shrink: 0;
        }
        .donut-center {
            position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%);
            text-align: center;
        }
        .donut-center-value { font-size: 22px; font-weight: 700; color: #2d501f; }
        .donut-center-label { font-size: 11px; color: #888; }
        .donut-legend { flex: 1; min-width: 150px; }
        .donut-legend-item {
            display: flex; align-items: center; gap: 8px;
            padding: 6px 0; border-bottom: 1px solid #f5f5f5;
        }
        .donut-legend-color { width: 12px; height: 12px; border-radius: 3px; flex-shrink: 0; }
        .donut-legend-label { flex: 1; font-size: 13px; color: #555; }
        .donut-legend-value { font-weight: 700; color: #2d501f; font-size: 13px; }

        /* Tables in Reports */
        .report-table { width: 100%; border-collapse: collapse; }
        .report-table th {
            padding: 10px 12px; text-align: left; color: #305f2a;
            font-weight: 600; font-size: 12px; border-bottom: 2px solid #e8f0e6;
            text-transform: uppercase; background: rgba(48,95,42,0.04);
        }
        .report-table td {
            padding: 10px 12px; border-bottom: 1px solid #f0f0f0; font-size: 13px;
        }
        .report-table tr:hover { background: rgba(48,95,42,0.02); }

        /* Rank Badge */
        .rank-badge {
            width: 24px; height: 24px; border-radius: 50%;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 11px; font-weight: 700; color: white;
        }
        .rank-1 { background: #FFD700; }
        .rank-2 { background: #C0C0C0; }
        .rank-3 { background: #CD7F32; }
        .rank-default { background: #e0e0e0; color: #666; }

        /* Progress Bar */
        .progress-bar {
            height: 8px; background: #f0f0f0; border-radius: 4px;
            overflow: hidden; margin-top: 4px;
        }
        .progress-fill {
            height: 100%; border-radius: 4px; transition: width 0.5s ease;
        }

        /* Status Badge */
        .status-badge {
            padding: 3px 10px; border-radius: 10px; font-size: 11px;
            font-weight: 600; display: inline-block;
        }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-processing { background: #cce5ff; color: #004085; }
        .badge-shipped { background: #ffecd2; color: #e65100; }
        .badge-delivered { background: #d4edda; color: #155724; }
        .badge-cancelled { background: #f8d7da; color: #721c24; }

        /* Export Buttons */
        .export-btn {
            padding: 8px 16px; background: white; color: #305f2a;
            border: 2px solid #305f2a; border-radius: 8px; cursor: pointer;
            font-size: 13px; font-weight: 600; transition: all 0.3s;
            display: flex; align-items: center; gap: 6px;
        }
        .export-btn:hover { background: #305f2a; color: white; }
        .export-btn.small { padding: 5px 12px; font-size: 12px; border-width: 1px; }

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

        /* No Data */
        .no-data {
            text-align: center; padding: 30px; color: #aaa; font-size: 14px;
        }
        .no-data .icon { font-size: 40px; margin-bottom: 8px; }

        /* Mobile */
        .mobile-menu-btn {
            display: none; background: none; border: none;
            color: white; font-size: 24px; cursor: pointer; padding: 5px;
        }
        @media (max-width: 1024px) {
            .report-grid { grid-template-columns: 1fr; }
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
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .date-range-bar { flex-direction: column; align-items: stretch; }
            .donut-container { flex-direction: column; align-items: center; }
        }
        @media (max-width: 480px) {
            .logo-bar { padding: 10px 15px; }
            .logo-img { height: 35px; }
            body { padding-top: 60px; }
            .sidebar { top: 60px; }
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="logo-bar">
        <div class="logo-left">
            <button class="mobile-menu-btn" onclick="toggleSidebar()">☰</button>
             <img src="../pictures/agrilink.png" alt="AgriLink Logo" class="agri-logo">
        </div>
        <div class="logo-right">
        </div>
    </div>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <div class="dashboard-layout">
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
            <a href="admin_reports.php" class="nav-item active">
                <span class="icon">📈</span> Reports
            </a>
            <a href="admin_settings.php" class="nav-item">
                <span class="icon">⚙️</span> Settings
            </a>

            <div class="sidebar-footer">
                <button class="logout-btn" onclick="adminLogout()">🚪 Logout</button>
            </div>
        </div>

        <div class="main-content">
            <div class="page-header">
                <div>
                    <div class="page-title">📈 Reports & Analytics</div>
                    <div class="page-subtitle">Insights and performance metrics for your marketplace</div>
                </div>
                <div class="header-actions">
                    <button class="export-btn" onclick="exportReport('sales')">📥 Sales Report</button>
                    <button class="export-btn" onclick="exportReport('products')">📥 Products</button>
                    <button class="export-btn" onclick="exportReport('users')">📥 Users</button>
                </div>
            </div>

            <div class="date-range-bar">
                <a href="admin_reports.php?range=7" class="range-pill <?php echo ($range === '7') ? 'active' : ''; ?>">7 Days</a>
                <a href="admin_reports.php?range=14" class="range-pill <?php echo ($range === '14') ? 'active' : ''; ?>">14 Days</a>
                <a href="admin_reports.php?range=30" class="range-pill <?php echo ($range === '30') ? 'active' : ''; ?>">30 Days</a>
                <a href="admin_reports.php?range=90" class="range-pill <?php echo ($range === '90') ? 'active' : ''; ?>">90 Days</a>
                <a href="admin_reports.php?range=365" class="range-pill <?php echo ($range === '365') ? 'active' : ''; ?>">1 Year</a>
                <a href="admin_reports.php?range=all" class="range-pill <?php echo ($range === 'all') ? 'active' : ''; ?>">All Time</a>
                <span style="color:#ccc;">|</span>
                <input type="date" class="date-input" id="dateFrom" value="<?php echo $date_from; ?>">
                <span style="color:#888;">to</span>
                <input type="date" class="date-input" id="dateTo" value="<?php echo $date_to; ?>">
                <button class="range-pill" onclick="applyCustomRange()" style="background:#305f2a;color:white;border-color:#305f2a;">Apply</button>
                <span class="range-label">📅 <?php echo $range_label; ?></span>
            </div>

            <div class="stats-grid">
                <div class="stat-card revenue">
                    <div class="stat-top">
                        <span class="stat-icon">💰</span>
                        <?php if ($revenue_change != 0): ?>
                        <span class="stat-change <?php echo $revenue_change > 0 ? 'up' : 'down'; ?>">
                            <?php echo $revenue_change > 0 ? '↑' : '↓'; ?> <?php echo abs($revenue_change); ?>%
                        </span>
                        <?php else: ?>
                        <span class="stat-change neutral">—</span>
                        <?php endif; ?>
                    </div>
                    <div class="stat-value">₱<?php echo number_format($overview['total_revenue'], 2); ?></div>
                    <div class="stat-label">Total Revenue</div>
                </div>
                <div class="stat-card orders">
                    <div class="stat-top">
                        <span class="stat-icon">📋</span>
                        <?php if ($orders_change != 0): ?>
                        <span class="stat-change <?php echo $orders_change > 0 ? 'up' : 'down'; ?>">
                            <?php echo $orders_change > 0 ? '↑' : '↓'; ?> <?php echo abs($orders_change); ?>%
                        </span>
                        <?php else: ?>
                        <span class="stat-change neutral">—</span>
                        <?php endif; ?>
                    </div>
                    <div class="stat-value"><?php echo $overview['total_orders']; ?></div>
                    <div class="stat-label">Total Orders</div>
                </div>
                <div class="stat-card avg">
                    <div class="stat-top">
                        <span class="stat-icon">📊</span>
                    </div>
                    <div class="stat-value">₱<?php echo number_format($overview['avg_order'], 2); ?></div>
                    <div class="stat-label">Avg Order Value</div>
                </div>
                <div class="stat-card rate">
                    <div class="stat-top">
                        <span class="stat-icon">✅</span>
                    </div>
                    <div class="stat-value"><?php echo $overview['completion_rate']; ?>%</div>
                    <div class="stat-label">Completion Rate</div>
                </div>
                <div class="stat-card users">
                    <div class="stat-top">
                        <span class="stat-icon">👥</span>
                    </div>
                    <div class="stat-value"><?php echo $overview['new_users']; ?></div>
                    <div class="stat-label">New Users</div>
                </div>
                
                <div class="stat-card products">
                    <div class="stat-top">
                        <span class="stat-icon">🌾</span>
                    </div>
                    <div class="stat-value"><?php echo number_format($overview['total_production']); ?> kg</div>
                    <div class="stat-label">Total Volume Produced</div>
                </div>
            </div>

            <div class="report-grid">
                <div class="report-card full">
                    <div class="report-header">
                        <div>
                            <div class="report-title">💰 Revenue Over Time</div>
                            <div class="report-subtitle"><?php echo $range_label; ?></div>
                        </div>
                    </div>
                    <div class="report-body">
                        <?php if (!empty($daily_revenue)): ?>
                        <div class="chart-container">
                            <?php
                            $max_rev = max(array_column($daily_revenue, 'revenue'));
                            $max_rev = max($max_rev, 1);
                            ?>
                            <div class="chart-bar-container">
                                <?php foreach ($daily_revenue as $day):
                                    $height = ($day['revenue'] / $max_rev) * 180;
                                    $height = max($height, 4);
                                    $label = date('M d', strtotime($day['date']));
                                    $short = date('d', strtotime($day['date']));
                                ?>
                                <div class="chart-bar-wrapper">
                                    <div class="chart-bar" style="height:<?php echo $height; ?>px;">
                                        <div class="chart-tooltip">
                                            <?php echo $label; ?><br>
                                            ₱<?php echo number_format($day['revenue'], 2); ?><br>
                                            <?php echo $day['orders']; ?> order(s)
                                        </div>
                                    </div>
                                    <div class="chart-bar-label"><?php echo $short; ?></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="chart-legend">
                                <div class="chart-legend-item">
                                    <div class="legend-dot" style="background:#4CAF50;"></div>
                                    Revenue
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="no-data">
                            <div class="icon">📊</div>
                            <p>No revenue data for this period</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="report-card">
                    <div class="report-header">
                        <div>
                            <div class="report-title">📋 Order Status</div>
                            <div class="report-subtitle">Breakdown by status</div>
                        </div>
                    </div>
                    <div class="report-body">
                        <?php if (!empty($status_breakdown)):
                            $total_status_orders = array_sum(array_column($status_breakdown, 'count'));
                            $status_colors = [
                                'pending' => '#FFC107', 'processing' => '#2196F3',
                                'shipped' => '#FF9800', 'delivered' => '#4CAF50', 'cancelled' => '#F44336'
                            ];
                            $status_icons = [
                                'pending' => '⏳', 'processing' => '🔄',
                                'shipped' => '🚚', 'delivered' => '✅', 'cancelled' => '❌'
                            ];

                                                        // Build conic gradient for donut
                            $gradient_parts = [];
                            $current_deg = 0;
                            foreach ($status_breakdown as $sb) {
                                $pct = $total_status_orders > 0 ? ($sb['count'] / $total_status_orders) * 360 : 0;
                                $color = $status_colors[strtolower($sb['status'])] ?? '#ccc';
                                $gradient_parts[] = "$color {$current_deg}deg " . ($current_deg + $pct) . "deg";
                                $current_deg += $pct;
                            }
                            $gradient = implode(', ', $gradient_parts);
                        ?>
                        <div class="donut-container">
                            <div class="donut-chart" style="background: conic-gradient(<?php echo $gradient; ?>);">
                                <div class="donut-center" style="width:80px;height:80px;background:white;border-radius:50%;
                                     position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);">
                                    <div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);text-align:center;">
                                        <div class="donut-center-value"><?php echo $total_status_orders; ?></div>
                                        <div class="donut-center-label">Orders</div>
                                    </div>
                                </div>
                            </div>
                            <div class="donut-legend">
                                <?php foreach ($status_breakdown as $sb):
                                    $s = strtolower($sb['status']);
                                    $color = $status_colors[$s] ?? '#ccc';
                                    $icon = $status_icons[$s] ?? '📋';
                                    $pct = $total_status_orders > 0 ? round(($sb['count'] / $total_status_orders) * 100, 1) : 0;
                                ?>
                                <div class="donut-legend-item">
                                    <div class="donut-legend-color" style="background:<?php echo $color; ?>;"></div>
                                    <span class="donut-legend-label"><?php echo $icon . ' ' . ucfirst($s); ?></span>
                                    <span class="donut-legend-value"><?php echo $sb['count']; ?> (<?php echo $pct; ?>%)</span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="no-data">
                            <div class="icon">📋</div>
                            <p>No orders in this period</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="report-card">
                    <div class="report-header">
                        <div>
                            <div class="report-title">💳 Payment Methods</div>
                            <div class="report-subtitle">How customers pay</div>
                        </div>
                    </div>
                    <div class="report-body">
                        <?php if (!empty($payment_methods)):
                            $max_payment = max(array_column($payment_methods, 'count'));
                            $payment_colors = ['#4CAF50', '#2196F3', '#FF9800', '#9C27B0', '#F44336', '#00BCD4'];
                        ?>
                        <?php foreach ($payment_methods as $pi => $pm):
                            $pcolor = $payment_colors[$pi % count($payment_colors)];
                            $pwidth = $max_payment > 0 ? ($pm['count'] / $max_payment) * 100 : 0;
                        ?>
                        <div style="margin-bottom:12px;">
                            <div style="display:flex;justify-content:space-between;margin-bottom:4px;">
                                <span style="font-weight:600;font-size:13px;color:#333;">
                                    <?php echo htmlspecialchars($pm['method']); ?>
                                </span>
                                <span style="font-size:12px;color:#888;">
                                    <?php echo $pm['count']; ?> orders · ₱<?php echo number_format($pm['revenue'], 2); ?>
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width:<?php echo $pwidth; ?>%;background:<?php echo $pcolor; ?>;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php else: ?>
                        <div class="no-data">
                            <div class="icon">💳</div>
                            <p>No payment data</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="report-grid">
                <div class="report-card">
                    <div class="report-header">
                        <div>
                            <div class="report-title">🏆 Top Selling Products</div>
                            <div class="report-subtitle">By quantity sold</div>
                        </div>
                    </div>
                    <div class="report-body" style="padding:0;">
                        <?php if (!empty($top_products)): ?>
                        <div style="overflow-x:auto;">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Product</th>
                                        <th style="text-align:center;">Total Prod (kg)</th>
                                        <th style="text-align:center;">Sold</th>
                                        <th style="text-align:right;">Revenue</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($top_products as $ri => $tp):
                                        $rank = $ri + 1;
                                        $rank_class = $rank <= 3 ? "rank-$rank" : 'rank-default';
                                        
                                        // Calculate total production for UI table display
                                        $stock = floatval($tp['stock'] ?? 0);
                                        $sold = floatval($tp['total_sold'] ?? 0);
                                        $total_prod = $stock + $sold;
                                    ?>
                                    <tr>
                                        <td><span class="rank-badge <?php echo $rank_class; ?>"><?php echo $rank; ?></span></td>
                                        <td>
                                            <div style="font-weight:600;color:#333;"><?php echo htmlspecialchars($tp['name']); ?></div>
                                            <div style="font-size:11px;color:#888;"><?php echo htmlspecialchars($tp['category'] ?? ''); ?> · ₱<?php echo number_format($tp['price'], 2); ?></div>
                                        </td>
                                        <td style="text-align:center;font-weight:700;color:#FF9800;"><?php echo number_format($total_prod, 1); ?></td>
                                        <td style="text-align:center;font-weight:700;color:#2d501f;"><?php echo $tp['total_sold']; ?></td>
                                        <td style="text-align:right;font-weight:600;color:#305f2a;">₱<?php echo number_format($tp['total_revenue'], 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="no-data">
                            <div class="icon">📦</div>
                            <p>No product sales in this period</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="report-card">
                    <div class="report-header">
                        <div>
                            <div class="report-title">🏷️ Top Categories</div>
                            <div class="report-subtitle">By revenue</div>
                        </div>
                    </div>
                    <div class="report-body">
                        <?php if (!empty($top_categories)):
                            $max_cat_rev = max(array_column($top_categories, 'total_revenue'));
                            $cat_colors = ['#4CAF50','#2196F3','#FF9800','#9C27B0','#F44336','#00BCD4','#FF5722','#607D8B'];
                        ?>
                        <?php foreach ($top_categories as $ci => $tc):
                            $ccolor = $cat_colors[$ci % count($cat_colors)];
                            $cwidth = $max_cat_rev > 0 ? ($tc['total_revenue'] / $max_cat_rev) * 100 : 0;
                        ?>
                        <div style="margin-bottom:14px;">
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                                <div>
                                    <span style="font-weight:700;font-size:14px;color:#2d501f;">
                                        <?php echo htmlspecialchars(ucfirst($tc['category'] ?? 'Uncategorized')); ?>
                                    </span>
                                    <span style="font-size:11px;color:#888;margin-left:6px;">
                                        <?php echo $tc['total_sold']; ?> sold · <?php echo $tc['order_count']; ?> orders
                                    </span>
                                </div>
                                <span style="font-weight:700;color:#305f2a;font-size:13px;">
                                    ₱<?php echo number_format($tc['total_revenue'], 2); ?>
                                </span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width:<?php echo $cwidth; ?>%;background:<?php echo $ccolor; ?>;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php else: ?>
                        <div class="no-data">
                            <div class="icon">🏷️</div>
                            <p>No category data</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="report-grid">
                <div class="report-card">
                    <div class="report-header">
                        <div>
                            <div class="report-title">👑 Top Customers</div>
                            <div class="report-subtitle">By total spending</div>
                        </div>
                    </div>
                    <div class="report-body" style="padding:0;">
                        <?php if (!empty($top_customers)): ?>
                        <div style="overflow-x:auto;">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Customer</th>
                                        <th style="text-align:center;">Orders</th>
                                        <th style="text-align:right;">Spent</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($top_customers as $ci => $tc):
                                        $rank = $ci + 1;
                                        $rank_class = $rank <= 3 ? "rank-$rank" : 'rank-default';
                                        $cname = htmlspecialchars($tc['full_name'] ?? 'Customer');
                                        $cemail = htmlspecialchars($tc['email'] ?? '');
                                        $crole = strtolower($tc['role'] ?? 'buyer');
                                    ?>
                                    <tr>
                                        <td><span class="rank-badge <?php echo $rank_class; ?>"><?php echo $rank; ?></span></td>
                                        <td>
                                            <div style="font-weight:600;color:#333;"><?php echo $cname; ?></div>
                                            <div style="font-size:11px;color:#888;"><?php echo $cemail; ?></div>
                                        </td>
                                        <td style="text-align:center;font-weight:600;"><?php echo $tc['order_count']; ?></td>
                                        <td style="text-align:right;font-weight:700;color:#305f2a;">₱<?php echo number_format($tc['total_spent'], 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="no-data">
                            <div class="icon">👥</div>
                            <p>No customer data</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="report-card">
                    <div class="report-header">
                        <div>
                            <div class="report-title">🕐 Recent Orders</div>
                            <div class="report-subtitle">Latest 10 orders</div>
                        </div>
                        <a href="admin_orders.php" class="export-btn small">View All →</a>
                    </div>
                    <div class="report-body" style="padding:0;">
                        <?php if (!empty($recent_orders)): ?>
                        <div style="overflow-x:auto;">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th>Order</th>
                                        <th>Customer</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_orders as $ro):
                                        $order_num = $ro['order_number'] ?? 'ORD-' . str_pad($ro['id'], 5, '0', STR_PAD_LEFT);
                                        $status = strtolower($ro['status'] ?? 'pending');
                                        $badge_class = 'badge-' . $status;
                                        $status_icons = ['pending'=>'⏳','processing'=>'🔄','shipped'=>'🚚','delivered'=>'✅','cancelled'=>'❌'];
                                    ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight:600;color:#2d501f;font-size:12px;"><?php echo htmlspecialchars($order_num); ?></div>
                                            <div style="font-size:10px;color:#aaa;"><?php echo date('M d, h:i A', strtotime($ro['created_at'])); ?></div>
                                        </td>
                                        <td style="font-size:12px;"><?php echo htmlspecialchars($ro['customer_name'] ?? 'Customer'); ?></td>
                                        <td style="font-weight:600;color:#305f2a;font-size:12px;">₱<?php echo number_format($ro['total_amount'] ?? 0, 2); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo $badge_class; ?>">
                                                <?php echo ($status_icons[$status] ?? '📋') . ' ' . ucfirst($status); ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="no-data">
                            <div class="icon">📋</div>
                            <p>No recent orders</p>
                        </div>
                                                <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="admin-footer">
                AgriLink Admin Panel © <?php echo date('Y'); ?> | Buenavista, Agusan del Norte
            </div>
        </div>
    </div>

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
        // DATE RANGE
        // =============================================
        function applyCustomRange() {
            const from = document.getElementById('dateFrom')?.value;
            const to = document.getElementById('dateTo')?.value;

            if (!from || !to) {
                showToast('❌ Please select both dates', 'error');
                return;
            }

            if (from > to) {
                showToast('❌ Start date must be before end date', 'error');
                return;
            }

            window.location.href = `admin_reports.php?range=custom&from=${from}&to=${to}`;
        }

        // =============================================
        // EXPORT REPORTS
        // =============================================
        async function exportReport(type) {
            showToast('⏳ Preparing export...', 'warning');

            const dateFrom = '<?php echo $date_from; ?>';
            const dateTo = '<?php echo $date_to; ?>';

            try {
                const response = await fetch('admin_reports.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=export_report&report_type=${type}&date_from=${dateFrom}&date_to=${dateTo}`
                });

                const data = await response.json();

                if (data.success && data.data) {
                    let csv = '';
                    const items = data.data;

                    if (items.length === 0) {
                        showToast('❌ No data to export', 'error');
                        return;
                    }

                    switch (data.type) {
                        case 'sales':
                            csv = 'Order #,Customer,Email,Date,Total,Status,Payment\n';
                            items.forEach(item => {
                                const orderNum = item.order_number || 'ORD-' + String(item.id).padStart(5, '0');
                                const name = (item.customer_name || 'Customer').replace(/"/g, '""');
                                const email = (item.customer_email || '').replace(/"/g, '""');
                                const date = item.created_at || '';
                                const total = parseFloat(item.total_amount || 0).toFixed(2);
                                const status = item.status || 'pending';
                                const payment = (item.payment_method || 'N/A').replace(/"/g, '""');
                                csv += `"${orderNum}","${name}","${email}","${date}","${total}","${status}","${payment}"\n`;
                            });
                            break;

                        case 'products':
                            // FIXED: Automatically sums current stock + historical sold to produce Total Production column
                            csv = 'Product,Category,Price,Current Stock,Total Sold,Total Production Volume (kg),Revenue,Seller\n';
                            items.forEach(item => {
                                const name = (item.name || '').replace(/"/g, '""');
                                const cat = (item.category || '').replace(/"/g, '""');
                                const price = parseFloat(item.price || 0).toFixed(2);
                                const stock = parseFloat(item.stock || 0);
                                const sold = parseFloat(item.total_sold || 0);
                                const production = stock + sold;
                                const rev = (sold * parseFloat(item.price || 0)).toFixed(2);
                                const seller = (item.seller_name || '').replace(/"/g, '""');
                                csv += `"${name}","${cat}","${price}","${stock}","${sold}","${production}","${rev}","${seller}"\n`;
                            });
                            break;

                        case 'users':
                            csv = 'Name,Email,Role,Status,Joined,Orders,Total Spent\n';
                            items.forEach(item => {
                                const name = (item.full_name || '').replace(/"/g, '""');
                                const email = (item.email || '').replace(/"/g, '""');
                                const role = item.role || 'buyer';
                                const status = item.status || 'active';
                                const joined = item.created_at || '';
                                const orders = item.order_count || 0;
                                const spent = parseFloat(item.total_spent || 0).toFixed(2);
                                csv += `"${name}","${email}","${role}","${status}","${joined}","${orders}","${spent}"\n`;
                            });
                            break;
                    }

                    // Download CSV
                    const blob = new Blob([csv], { type: 'text/csv' });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = `agrilink_${type}_report_${dateFrom}_to_${dateTo}.csv`;
                    a.click();
                    URL.revokeObjectURL(url);

                    showToast(`✅ ${ucFirst(type)} report exported!`);
                } else {
                    showToast('❌ No data to export', 'error');
                }
            } catch (error) {
                showToast('❌ Error exporting report', 'error');
                console.error(error);
            }
        }

        // =============================================
        // PRINT REPORT
        // =============================================
        function printReport() {
            window.print();
        }

        // =============================================
        // LOGOUT
        // =============================================
        async function adminLogout() {
            if (!confirm('Are you sure you want to logout?')) return;

            try {
                const response = await fetch('admin_reports.php', {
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
        // HELPERS
        // =============================================
        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function ucFirst(str) {
            if (!str) return '';
            return str.charAt(0).toUpperCase() + str.slice(1);
        }

        // =============================================
        // ANIMATIONS ON LOAD
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            // Animate stat cards
            document.querySelectorAll('.stat-card').forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(10px)';
                card.style.transition = `all 0.4s ease ${index * 0.08}s`;
                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 100);
            });

            // Animate report cards
            document.querySelectorAll('.report-card').forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(15px)';
                card.style.transition = `all 0.5s ease ${index * 0.1}s`;
                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 200);
            });

            // Animate chart bars
            document.querySelectorAll('.chart-bar').forEach((bar, index) => {
                const targetHeight = bar.style.height;
                bar.style.height = '0px';
                bar.style.transition = `height 0.5s ease ${index * 0.03}s`;
                setTimeout(() => {
                    bar.style.height = targetHeight;
                }, 300);
            });

            // Animate progress bars
            document.querySelectorAll('.progress-fill').forEach((fill, index) => {
                const targetWidth = fill.style.width;
                fill.style.width = '0%';
                fill.style.transition = `width 0.8s ease ${index * 0.1}s`;
                setTimeout(() => {
                    fill.style.width = targetWidth;
                }, 400);
            });
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Ctrl+Shift+P = Print
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'P') {
                e.preventDefault();
                printReport();
            }
            // Ctrl+Shift+E = Export sales
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'E') {
                e.preventDefault();
                exportReport('sales');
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
</html>>