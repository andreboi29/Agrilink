<?php
// =============================================
// AGRILINK - ADMIN ORDER MANAGEMENT
// File: /AdminPages/admin_orders.php
// Full CRUD with real database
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
// GET ADMIN INFO
// =============================================
$admin_info = admin_db_single("SELECT * FROM admins WHERE id = ?", [$admin_id]);
$admin_name = $admin_info['full_name'] ?? $admin_username;
$admin_initials = strtoupper(substr($admin_name, 0, 1));

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => ''];

    switch ($_POST['action']) {

        // --- UPDATE ORDER STATUS ---
        case 'update_status':
            $order_id = intval($_POST['order_id'] ?? 0);
            $new_status = trim($_POST['new_status'] ?? '');
            $allowed = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

            if ($order_id <= 0 || !in_array($new_status, $allowed)) {
                $response['message'] = 'Invalid order or status.';
                break;
            }

            // Get current order
            $order = admin_db_single("SELECT * FROM orders WHERE id = ?", [$order_id]);
            if (!$order) {
                $response['message'] = 'Order not found.';
                break;
            }

            // Update status
            $result = admin_db_execute(
                "UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?",
                [$new_status, $order_id]
            );

            if ($result) {
                $response['success'] = true;
                $response['message'] = 'Order status updated to ' . ucfirst($new_status);
                $response['new_status'] = $new_status;
            } else {
                $response['message'] = 'Failed to update status.';
            }
            break;

        // --- GET ORDER DETAILS ---
        case 'get_order':
            $order_id = intval($_POST['order_id'] ?? 0);

            // Get order with customer info - try user_id first, then buyer_id
            $order = admin_db_single(
                "SELECT o.*, u.full_name as customer_name, u.email as customer_email, u.phone as customer_phone
                 FROM orders o
                 LEFT JOIN users u ON o.user_id = u.id
                 WHERE o.id = ?",
                [$order_id]
            );

            // Try buyer_id if user_id didn't work
            if (!$order || empty($order['customer_name'])) {
                $order = admin_db_single(
                    "SELECT o.*, u.full_name as customer_name, u.email as customer_email, u.phone as customer_phone
                     FROM orders o
                     LEFT JOIN users u ON o.buyer_id = u.id
                     WHERE o.id = ?",
                    [$order_id]
                );
            }

            if (!$order) {
                $response['message'] = 'Order not found.';
                break;
            }

            // Get order items
            $items = admin_db_query(
                "SELECT oi.*, p.name as product_name, p.image as product_image, p.category
                 FROM order_items oi
                 LEFT JOIN products p ON oi.product_id = p.id
                 WHERE oi.order_id = ?",
                [$order_id]
            );

            // Get shipping address
            $address = null;
            if (!empty($order['address_id'])) {
                $address = admin_db_single("SELECT * FROM user_addresses WHERE id = ?", [$order['address_id']]);
            }

            $response['success'] = true;
            $response['order'] = $order;
            $response['items'] = $items;
            $response['address'] = $address;
            break;

        // --- BULK UPDATE STATUS ---
        case 'bulk_update':
            $ids = $_POST['order_ids'] ?? '';
            $new_status = trim($_POST['new_status'] ?? '');
            $allowed = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
            $id_array = array_filter(array_map('intval', explode(',', $ids)));

            if (empty($id_array) || !in_array($new_status, $allowed)) {
                $response['message'] = 'Invalid data.';
                break;
            }

            $placeholders = implode(',', array_fill(0, count($id_array), '?'));
            $params = array_merge([$new_status], $id_array);
            admin_db_execute(
                "UPDATE orders SET status = ?, updated_at = NOW() WHERE id IN ($placeholders)",
                $params
            );

            $response['success'] = true;
            $response['message'] = count($id_array) . ' orders updated to ' . ucfirst($new_status);
            break;

        // --- DELETE ORDER ---
        case 'delete_order':
            $order_id = intval($_POST['order_id'] ?? 0);
            if ($order_id <= 0) {
                $response['message'] = 'Invalid order ID.';
                break;
            }

            // Delete order items first
            admin_db_execute("DELETE FROM order_items WHERE order_id = ?", [$order_id]);
            admin_db_execute("DELETE FROM orders WHERE id = ?", [$order_id]);

            $response['success'] = true;
            $response['message'] = 'Order deleted successfully.';
            break;

        // --- EXPORT ORDERS ---
        case 'export_csv':
            $filter_status = trim($_POST['filter_status'] ?? '');
            $where = '';
            $params = [];

            if (!empty($filter_status) && $filter_status !== 'all') {
                $where = "WHERE o.status = ?";
                $params = [$filter_status];
            }

            $orders = admin_db_query(
                "SELECT o.*, u.full_name as customer_name, u.email as customer_email
                 FROM orders o
                 LEFT JOIN users u ON o.user_id = u.id
                 $where ORDER BY o.created_at DESC",
                $params
            );

            $response['success'] = true;
            $response['orders'] = $orders;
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
// GET PAGE DATA
// =============================================

// Filters
$search = trim($_GET['search'] ?? '');
$filter_status = trim($_GET['status'] ?? '');
$sort_by = trim($_GET['sort'] ?? 'newest');
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 15;
$offset = ($page - 1) * $per_page;

// Build query
$where = [];
$params = [];

if (!empty($search)) {
    $where[] = "(o.order_number LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($filter_status) && $filter_status !== 'all') {
    $where[] = "o.status = ?";
    $params[] = $filter_status;
}

$where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Sort
$order_sql = 'ORDER BY o.created_at DESC';
switch ($sort_by) {
    case 'oldest': $order_sql = 'ORDER BY o.created_at ASC'; break;
    case 'amount_high': $order_sql = 'ORDER BY o.total_amount DESC'; break;
    case 'amount_low': $order_sql = 'ORDER BY o.total_amount ASC'; break;
    case 'status': $order_sql = 'ORDER BY o.status ASC, o.created_at DESC'; break;
    default: $order_sql = 'ORDER BY o.created_at DESC';
}

// Count total - try user_id first
$count_result = admin_db_single(
    "SELECT COUNT(*) as total FROM orders o LEFT JOIN users u ON o.user_id = u.id $where_sql",
    $params
);
$total_orders = intval($count_result['total'] ?? 0);

// If 0 results, try buyer_id
if ($total_orders === 0 && empty($search)) {
    $count_result = admin_db_single("SELECT COUNT(*) as total FROM orders");
    $total_orders = intval($count_result['total'] ?? 0);
}

$total_pages = max(1, ceil($total_orders / $per_page));

// Get orders with customer info
$query_params = array_merge($params, [$per_page, $offset]);
$orders = admin_db_query(
    "SELECT o.*, u.full_name as customer_name, u.email as customer_email
     FROM orders o
     LEFT JOIN users u ON o.user_id = u.id
     $where_sql $order_sql
     LIMIT ? OFFSET ?",
    $query_params
);

// Try buyer_id if no results
if (empty($orders) && empty($search) && empty($filter_status)) {
    $orders = admin_db_query(
        "SELECT o.*, u.full_name as customer_name, u.email as customer_email
         FROM orders o
         LEFT JOIN users u ON o.buyer_id = u.id
         ORDER BY o.created_at DESC LIMIT ? OFFSET ?",
        [$per_page, $offset]
    );
}

// Order status counts
$status_counts = [
    'all' => intval(admin_db_single("SELECT COUNT(*) as c FROM orders")['c'] ?? 0),
    'pending' => intval(admin_db_single("SELECT COUNT(*) as c FROM orders WHERE status = 'pending'")['c'] ?? 0),
    'processing' => intval(admin_db_single("SELECT COUNT(*) as c FROM orders WHERE status = 'processing'")['c'] ?? 0),
    'shipped' => intval(admin_db_single("SELECT COUNT(*) as c FROM orders WHERE status = 'shipped'")['c'] ?? 0),
    'delivered' => intval(admin_db_single("SELECT COUNT(*) as c FROM orders WHERE status = 'delivered'")['c'] ?? 0),
    'cancelled' => intval(admin_db_single("SELECT COUNT(*) as c FROM orders WHERE status = 'cancelled'")['c'] ?? 0),
];

// Revenue stats
$total_revenue = floatval(admin_db_single("SELECT COALESCE(SUM(total_amount), 0) as t FROM orders WHERE status != 'cancelled'")['t'] ?? 0);
$today_revenue = floatval(admin_db_single("SELECT COALESCE(SUM(total_amount), 0) as t FROM orders WHERE status != 'cancelled' AND DATE(created_at) = CURDATE()")['t'] ?? 0);

// Sidebar counts
$total_products = intval(admin_db_single("SELECT COUNT(*) as c FROM products")['c'] ?? 0);
$total_users = intval(admin_db_single("SELECT COUNT(*) as c FROM users")['c'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Order Management</title>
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
            border-radius: 12px; font-size: 11px; font-weight: 700;
            margin-left: 10px;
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
            margin-bottom: 20px; flex-wrap: wrap; gap: 15px;
        }
        .page-title { color: #2d501f; font-size: 26px; font-weight: 700; }
        .page-subtitle { color: #888; font-size: 14px; margin-top: 3px; }
        .header-actions { display: flex; gap: 10px; align-items: center; }
        .export-btn {
            padding: 10px 18px; background: white; color: #305f2a;
            border: 2px solid #305f2a; border-radius: 8px; cursor: pointer;
            font-size: 14px; font-weight: 600; transition: all 0.3s;
            display: flex; align-items: center; gap: 6px;
        }
        .export-btn:hover { background: #305f2a; color: white; }

        /* Stats Cards */
        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px; margin-bottom: 20px;
        }
        .stat-card {
            background: white; padding: 18px; border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex; align-items: center; gap: 12px;
            border-left: 4px solid #305f2a; transition: all 0.3s;
            cursor: pointer;
        }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        .stat-card.active-filter { border-left-color: #FF5722; background: #fff8f5; }
        .stat-icon { font-size: 28px; }
        .stat-label { color: #888; font-size: 12px; text-transform: uppercase; }
        .stat-value { color: #2d501f; font-size: 22px; font-weight: 700; }
        .stat-card.pending { border-left-color: #FFC107; }
        .stat-card.processing { border-left-color: #2196F3; }
        .stat-card.shipped { border-left-color: #FF9800; }
        .stat-card.delivered { border-left-color: #4CAF50; }
        .stat-card.cancelled { border-left-color: #F44336; }
        .stat-card.revenue { border-left-color: #9C27B0; }

        /* Filters Bar */
        .filters-bar {
            display: flex; gap: 12px; margin-bottom: 20px; flex-wrap: wrap;
            align-items: center;
        }
        .search-box {
            flex: 1; min-width: 250px; position: relative;
        }
        .search-box input {
            width: 100%; padding: 10px 15px 10px 40px; border: 2px solid #e0e0e0;
            border-radius: 10px; font-size: 14px; transition: border-color 0.3s;
            background: white;
        }
        .search-box input:focus { outline: none; border-color: #305f2a; }
        .search-icon {
            position: absolute; left: 12px; top: 50%; transform: translateY(-50%);
            font-size: 16px; color: #888;
        }
        .filter-select {
            padding: 10px 15px; border: 2px solid #e0e0e0; border-radius: 10px;
            font-size: 14px; background: white; cursor: pointer;
            min-width: 140px; transition: border-color 0.3s;
        }
        .filter-select:focus { outline: none; border-color: #305f2a; }
        .filter-pills {
            display: flex; gap: 6px; flex-wrap: wrap;
        }
        .filter-pill {
            padding: 8px 16px; border: 2px solid #e0e0e0; border-radius: 20px;
            background: white; cursor: pointer; font-size: 13px;
            font-weight: 600; color: #666; transition: all 0.3s;
            text-decoration: none;
        }
        .filter-pill:hover { border-color: #305f2a; color: #305f2a; }
        .filter-pill.active { background: #305f2a; color: white; border-color: #305f2a; }

        /* Table Card */
        .table-card {
            background: white; border-radius: 15px; overflow: hidden;
            box-shadow: 0 3px 15px rgba(0,0,0,0.06); margin-bottom: 20px;
        }
        .table-header {
            display: flex; justify-content: space-between; align-items: center;
            padding: 15px 20px; border-bottom: 1px solid #f0f0f0;
        }
        .table-title { color: #2d501f; font-size: 16px; font-weight: 700; }
        .table-count { color: #888; font-size: 13px; }
        .bulk-actions {
            display: none; gap: 8px; align-items: center;
        }
        .bulk-actions.show { display: flex; }
        .bulk-btn {
            padding: 6px 14px; border: 1px solid #ddd; border-radius: 6px;
            background: white; cursor: pointer; font-size: 13px;
            transition: all 0.2s; font-weight: 600;
        }
        .bulk-btn:hover { border-color: #305f2a; }
        .bulk-select {
            padding: 5px 10px; border: 1px solid #ddd; border-radius: 6px;
            font-size: 13px; background: white;
        }

        table { width: 100%; border-collapse: collapse; }
        thead { background: rgba(48,95,42,0.06); }
        th {
            padding: 12px 15px; text-align: left; color: #305f2a;
            font-weight: 600; font-size: 13px; border-bottom: 2px solid #e8f0e6;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        td { padding: 12px 15px; border-bottom: 1px solid #f0f0f0; font-size: 14px; vertical-align: middle; }
        tr:hover { background: rgba(48,95,42,0.02); }

        .row-checkbox { width: 18px; height: 18px; cursor: pointer; accent-color: #305f2a; }

        /* Order Number */
        .order-num { font-weight: 700; color: #2d501f; font-size: 14px; }

        /* Customer Cell */
        .customer-cell { display: flex; align-items: center; gap: 10px; }
        .customer-avatar {
            width: 36px; height: 36px; border-radius: 50%;
            background: #e8f5e9; color: #2e7d32; display: flex;
            align-items: center; justify-content: center;
            font-size: 14px; font-weight: 700; flex-shrink: 0;
        }
        .customer-name { font-weight: 600; color: #333; font-size: 14px; }
        .customer-email { color: #888; font-size: 12px; }

        /* Amount */
        .amount { font-weight: 700; color: #2d501f; }

        /* Status Badge */
        .status-badge {
            padding: 4px 12px; border-radius: 12px; font-size: 12px;
            font-weight: 600; display: inline-block;
        }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-processing { background: #cce5ff; color: #004085; }
        .badge-shipped { background: #ffecd2; color: #e65100; }
        .badge-delivered { background: #d4edda; color: #155724; }
        .badge-cancelled { background: #f8d7da; color: #721c24; }

        /* Payment Badge */
        .payment-badge {
            padding: 3px 10px; border-radius: 10px; font-size: 11px;
            font-weight: 600; background: #f5f5f5; color: #666;
        }

        /* Actions */
        .actions { display: flex; gap: 6px; }
        .action-btn {
            padding: 6px 10px; border: 1px solid #e0e0e0; border-radius: 6px;
            background: white; cursor: pointer; font-size: 14px;
            transition: all 0.2s; display: flex; align-items: center;
            justify-content: center;
        }
        .action-btn:hover { border-color: #305f2a; background: #f8faf7; }
        .action-btn.delete:hover { border-color: #c62828; background: #ffebee; }

        /* Pagination */
        .pagination {
            display: flex; justify-content: center; align-items: center;
            gap: 5px; padding: 20px;
        }
        .page-btn {
            padding: 8px 14px; border: 1px solid #e0e0e0; border-radius: 8px;
            background: white; cursor: pointer; font-size: 14px;
            transition: all 0.2s; text-decoration: none; color: #333;
        }
        .page-btn:hover { border-color: #305f2a; color: #305f2a; }
        .page-btn.active { background: #305f2a; color: white; border-color: #305f2a; }
        .page-btn.disabled { opacity: 0.5; cursor: not-allowed; pointer-events: none; }
        .page-info { color: #888; font-size: 13px; margin: 0 10px; }

        /* Empty State */
        .empty-state {
            text-align: center; padding: 50px 20px; color: #888;
        }
        .empty-state .icon { font-size: 64px; margin-bottom: 15px; }
        .empty-state h3 { color: #2d501f; font-size: 20px; margin-bottom: 8px; }

        /* Modal */
        .modal-overlay {
            display: none; position: fixed; top: 0; left: 0;
            width: 100%; height: 100%; background: rgba(0,0,0,0.6);
            z-index: 2000; align-items: center; justify-content: center;
        }
        .modal {
            background: white; border-radius: 15px; width: 90%;
            max-width: 750px; max-height: 90vh; overflow-y: auto;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            animation: modalSlide 0.3s ease;
        }
        @keyframes modalSlide {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .modal-header {
            display: flex; justify-content: space-between; align-items: center;
            padding: 20px 25px; background: #305f2a; color: white;
            border-radius: 15px 15px 0 0;
        }
        .modal-title { color: white; font-size: 20px; font-weight: 700; }
                .modal-close {
            background: none; border: none; font-size: 24px;
            color: white; cursor: pointer; padding: 5px;
            border-radius: 50%; transition: background 0.3s;
        }
        .modal-close:hover { background: rgba(255,255,255,0.2); }
        .modal-body { padding: 25px; }
        .modal-footer {
            padding: 15px 25px; border-top: 1px solid #f0f0f0;
            display: flex; justify-content: flex-end; gap: 10px;
        }

        /* Order Detail Sections */
        .detail-section { margin-bottom: 20px; }
        .detail-section-title {
            color: #2d501f; font-size: 16px; font-weight: 700;
            margin-bottom: 12px; padding-bottom: 8px;
            border-bottom: 2px solid #e8f0e6;
        }
        .detail-grid {
            display: grid; grid-template-columns: 1fr 1fr; gap: 12px;
        }
        .detail-item {
            background: #f8faf7; padding: 12px; border-radius: 8px;
        }
        .detail-label { color: #888; font-size: 12px; margin-bottom: 4px; text-transform: uppercase; }
        .detail-value { color: #2d501f; font-size: 16px; font-weight: 600; }
        .detail-item.full { grid-column: 1 / -1; }

        /* Order Items in Modal */
        .order-items-table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        .order-items-table th {
            padding: 10px 12px; background: rgba(48,95,42,0.06);
            color: #305f2a; font-size: 12px; text-transform: uppercase;
            border-bottom: 2px solid #e8f0e6; text-align: left;
        }
        .order-items-table td {
            padding: 10px 12px; border-bottom: 1px solid #f0f0f0; font-size: 14px;
        }
        .item-product { display: flex; align-items: center; gap: 10px; }
        .item-thumb {
            width: 40px; height: 40px; border-radius: 6px;
            background: #f8faf7; display: flex; align-items: center;
            justify-content: center; font-size: 18px; flex-shrink: 0;
            overflow: hidden; border: 1px solid #e8f0e6;
        }
        .item-thumb img { width: 100%; height: 100%; object-fit: cover; }

        /* Order Totals */
        .order-totals {
            background: #f8faf7; padding: 15px; border-radius: 10px;
            margin-top: 15px;
        }
        .total-row {
            display: flex; justify-content: space-between;
            padding: 8px 0; border-bottom: 1px solid #e8f0e6;
        }
        .total-row:last-child { border-bottom: none; }
        .total-row.final {
            font-size: 18px; font-weight: 700; color: #2d501f;
            padding-top: 12px; margin-top: 8px;
            border-top: 2px solid #305f2a; border-bottom: none;
        }
        .total-label { color: #666; }
        .total-value { font-weight: 600; color: #2d501f; }

        /* Status Update in Modal */
        .status-update-section {
            background: #f8faf7; padding: 15px; border-radius: 10px;
        }
        .status-options {
            display: flex; gap: 8px; flex-wrap: wrap; margin-top: 10px;
        }
        .status-option {
            padding: 8px 16px; border: 2px solid #e0e0e0; border-radius: 8px;
            cursor: pointer; font-weight: 600; font-size: 13px;
            transition: all 0.3s; background: white;
        }
        .status-option:hover { border-color: #305f2a; }
        .status-option.active { background: #305f2a; color: white; border-color: #305f2a; }
        .status-option.opt-pending { border-color: #FFC107; }
        .status-option.opt-pending.active { background: #FFC107; color: #333; }
        .status-option.opt-processing { border-color: #2196F3; }
        .status-option.opt-processing.active { background: #2196F3; color: white; }
        .status-option.opt-shipped { border-color: #FF9800; }
        .status-option.opt-shipped.active { background: #FF9800; color: white; }
        .status-option.opt-delivered { border-color: #4CAF50; }
        .status-option.opt-delivered.active { background: #4CAF50; color: white; }
        .status-option.opt-cancelled { border-color: #F44336; }
        .status-option.opt-cancelled.active { background: #F44336; color: white; }

        /* Buttons */
        .btn {
            padding: 10px 22px; border: none; border-radius: 8px;
            font-size: 14px; font-weight: 600; cursor: pointer;
            transition: all 0.3s; display: inline-flex;
            align-items: center; gap: 6px;
        }
        .btn-primary { background: #305f2a; color: white; }
        .btn-primary:hover { background: #2d501f; }
        .btn-outline { background: white; color: #666; border: 2px solid #e0e0e0; }
        .btn-outline:hover { border-color: #305f2a; color: #305f2a; }
        .btn-danger { background: #c62828; color: white; }
        .btn-danger:hover { background: #b71c1c; }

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
            .detail-grid { grid-template-columns: 1fr; }
            .stats-grid { grid-template-columns: repeat(3, 1fr); }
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
            .filters-bar { flex-direction: column; }
            .search-box { min-width: 100%; }
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .filter-pills { width: 100%; overflow-x: auto; flex-wrap: nowrap; }
            .modal { width: 95%; }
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
            <a href="admin_orders.php" class="nav-item active">
                <span class="icon">📋</span> Orders
                <?php if ($status_counts['pending'] > 0): ?>
                <span class="badge"><?php echo $status_counts['pending']; ?></span>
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
                <button class="logout-btn" onclick="adminLogout()">🚪 Logout</button>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Page Header -->
            <div class="page-header">
                <div>
                    <div class="page-title">📋 Order Management</div>
                    <div class="page-subtitle">View and manage customer orders</div>
                </div>
                <div class="header-actions">
                    <button class="export-btn" onclick="exportOrders()">📥 Export CSV</button>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <a href="admin_orders.php" class="stat-card <?php echo empty($filter_status) ? 'active-filter' : ''; ?>" style="text-decoration:none;">
                    <span class="stat-icon">📋</span>
                    <div>
                        <div class="stat-label">All Orders</div>
                        <div class="stat-value"><?php echo $status_counts['all']; ?></div>
                    </div>
                </a>
                <a href="admin_orders.php?status=pending" class="stat-card pending <?php echo ($filter_status === 'pending') ? 'active-filter' : ''; ?>" style="text-decoration:none;">
                    <span class="stat-icon">⏳</span>
                    <div>
                        <div class="stat-label">Pending</div>
                        <div class="stat-value"><?php echo $status_counts['pending']; ?></div>
                    </div>
                </a>
                <a href="admin_orders.php?status=processing" class="stat-card processing <?php echo ($filter_status === 'processing') ? 'active-filter' : ''; ?>" style="text-decoration:none;">
                    <span class="stat-icon">🔄</span>
                    <div>
                        <div class="stat-label">Processing</div>
                        <div class="stat-value"><?php echo $status_counts['processing']; ?></div>
                    </div>
                </a>
                <a href="admin_orders.php?status=shipped" class="stat-card shipped <?php echo ($filter_status === 'shipped') ? 'active-filter' : ''; ?>" style="text-decoration:none;">
                    <span class="stat-icon">🚚</span>
                    <div>
                        <div class="stat-label">Shipped</div>
                        <div class="stat-value"><?php echo $status_counts['shipped']; ?></div>
                    </div>
                </a>
                <a href="admin_orders.php?status=delivered" class="stat-card delivered <?php echo ($filter_status === 'delivered') ? 'active-filter' : ''; ?>" style="text-decoration:none;">
                    <span class="stat-icon">✅</span>
                    <div>
                        <div class="stat-label">Delivered</div>
                        <div class="stat-value"><?php echo $status_counts['delivered']; ?></div>
                    </div>
                </a>
                <div class="stat-card revenue">
                    <span class="stat-icon">💰</span>
                    <div>
                        <div class="stat-label">Total Revenue</div>
                        <div class="stat-value" style="font-size:16px;">₱<?php echo number_format($total_revenue, 2); ?></div>
                    </div>
                </div>
            </div>

                        <!-- Filters -->
            <div class="filters-bar">
                <div class="search-box">
                    <span class="search-icon">🔍</span>
                    <input type="text" id="searchInput" placeholder="Search by order #, customer name, email..."
                           value="<?php echo htmlspecialchars($search); ?>"
                           onkeydown="if(event.key==='Enter') applyFilters()">
                </div>
                <select class="filter-select" id="sortBy" onchange="applyFilters()">
                    <option value="newest" <?php echo ($sort_by === 'newest') ? 'selected' : ''; ?>>Newest First</option>
                    <option value="oldest" <?php echo ($sort_by === 'oldest') ? 'selected' : ''; ?>>Oldest First</option>
                    <option value="amount_high" <?php echo ($sort_by === 'amount_high') ? 'selected' : ''; ?>>Amount High-Low</option>
                    <option value="amount_low" <?php echo ($sort_by === 'amount_low') ? 'selected' : ''; ?>>Amount Low-High</option>
                    <option value="status" <?php echo ($sort_by === 'status') ? 'selected' : ''; ?>>By Status</option>
                </select>
                <?php if (!empty($search) || !empty($filter_status)): ?>
                <a href="admin_orders.php" class="btn btn-outline" style="padding:8px 14px;font-size:13px;color:#c62828;border-color:#c62828;">✕ Clear</a>
                <?php endif; ?>
            </div>

            <!-- Status Filter Pills -->
            <div class="filter-pills" style="margin-bottom:20px;">
                <?php
                $pill_statuses = [
                    '' => ['label' => 'All', 'icon' => '📋'],
                    'pending' => ['label' => 'Pending', 'icon' => '⏳'],
                    'processing' => ['label' => 'Processing', 'icon' => '🔄'],
                    'shipped' => ['label' => 'Shipped', 'icon' => '🚚'],
                    'delivered' => ['label' => 'Delivered', 'icon' => '✅'],
                    'cancelled' => ['label' => 'Cancelled', 'icon' => '❌'],
                ];
                foreach ($pill_statuses as $status_key => $status_info):
                    $is_active = ($filter_status === $status_key) || (empty($filter_status) && $status_key === '');
                    $count = $status_key ? $status_counts[$status_key] : $status_counts['all'];
                    $href = $status_key ? "admin_orders.php?status=$status_key" : "admin_orders.php";
                ?>
                <a href="<?php echo $href; ?>" class="filter-pill <?php echo $is_active ? 'active' : ''; ?>">
                    <?php echo $status_info['icon'] . ' ' . $status_info['label']; ?>
                    (<?php echo $count; ?>)
                </a>
                <?php endforeach; ?>
            </div>

            <!-- Orders Table -->
            <div class="table-card">
                <div class="table-header">
                    <div>
                        <span class="table-title">📋 Orders</span>
                        <span class="table-count">(<?php echo $total_orders; ?> total)</span>
                    </div>
                    <div class="bulk-actions" id="bulkActions">
                        <span style="color:#888;font-size:13px;" id="selectedCount">0 selected</span>
                        <select class="bulk-select" id="bulkStatus">
                            <option value="">Change status to...</option>
                            <option value="pending">⏳ Pending</option>
                            <option value="processing">🔄 Processing</option>
                            <option value="shipped">🚚 Shipped</option>
                            <option value="delivered">✅ Delivered</option>
                            <option value="cancelled">❌ Cancelled</option>
                        </select>
                        <button class="bulk-btn" onclick="bulkUpdateStatus()">Apply</button>
                    </div>
                </div>

                <?php if (empty($orders)): ?>
                <div class="empty-state">
                    <div class="icon">📋</div>
                    <h3>No Orders Found</h3>
                    <p>
                        <?php if (!empty($search) || !empty($filter_status)): ?>
                            No orders match your filters. <a href="admin_orders.php">Clear filters</a>
                        <?php else: ?>
                            No orders have been placed yet.
                        <?php endif; ?>
                    </p>
                </div>
                <?php else: ?>
                <div style="overflow-x:auto;">
                    <table>
                        <thead>
                            <tr>
                                <th style="width:40px;">
                                    <input type="checkbox" class="row-checkbox" id="selectAll" onchange="toggleSelectAll(this)">
                                </th>
                                <th>Order #</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th>Items</th>
                                <th>Total</th>
                                <th>Payment</th>
                                <th>Status</th>
                                <th style="width:130px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order):
                                $oid = intval($order['id']);
                                $order_num = $order['order_number'] ?? 'ORD-' . str_pad($oid, 5, '0', STR_PAD_LEFT);
                                $cname = htmlspecialchars($order['customer_name'] ?? 'Customer');
                                $cemail = htmlspecialchars($order['customer_email'] ?? '');
                                $amount = floatval($order['total_amount'] ?? 0);
                                $status = strtolower($order['status'] ?? 'pending');
                                $payment = htmlspecialchars($order['payment_method'] ?? 'N/A');
                                $date = !empty($order['created_at']) ? date('M d, Y', strtotime($order['created_at'])) : 'N/A';
                                $time = !empty($order['created_at']) ? date('h:i A', strtotime($order['created_at'])) : '';

                                // Customer initials
                                $name_parts = explode(' ', $cname);
                                $initials = strtoupper(substr($name_parts[0], 0, 1));
                                if (isset($name_parts[1])) $initials .= strtoupper(substr($name_parts[1], 0, 1));

                                // Count items
                                $item_count = admin_db_single("SELECT COUNT(*) as c FROM order_items WHERE order_id = ?", [$oid]);
                                $items_num = intval($item_count['c'] ?? 0);

                                // Badge class
                                $badge_class = 'badge-' . $status;
                                $status_icon = '⏳';
                                switch ($status) {
                                    case 'processing': $status_icon = '🔄'; break;
                                    case 'shipped': $status_icon = '🚚'; break;
                                    case 'delivered': $status_icon = '✅'; break;
                                    case 'cancelled': $status_icon = '❌'; break;
                                }
                            ?>
                            <tr data-order-id="<?php echo $oid; ?>">
                                <td>
                                    <input type="checkbox" class="row-checkbox order-check"
                                           value="<?php echo $oid; ?>" onchange="updateBulkActions()">
                                </td>
                                <td>
                                    <span class="order-num"><?php echo htmlspecialchars($order_num); ?></span>
                                </td>
                                <td>
                                    <div class="customer-cell">
                                        <div class="customer-avatar"><?php echo $initials; ?></div>
                                        <div>
                                            <div class="customer-name"><?php echo $cname; ?></div>
                                            <div class="customer-email"><?php echo $cemail; ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight:500;"><?php echo $date; ?></div>
                                    <div style="color:#888;font-size:12px;"><?php echo $time; ?></div>
                                </td>
                                <td style="text-align:center;">
                                    <span style="font-weight:600;"><?php echo $items_num; ?></span>
                                    <span style="color:#888;font-size:12px;">item<?php echo $items_num !== 1 ? 's' : ''; ?></span>
                                </td>
                                <td class="amount">₱<?php echo number_format($amount, 2); ?></td>
                                <td>
                                    <span class="payment-badge"><?php echo $payment; ?></span>
                                </td>
                                <td>
                                    <span class="status-badge <?php echo $badge_class; ?>">
                                        <?php echo $status_icon . ' ' . ucfirst($status); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="actions">
                                        <button class="action-btn" onclick="viewOrder(<?php echo $oid; ?>)" title="View Details">👁️</button>
                                        <button class="action-btn" onclick="quickStatus(<?php echo $oid; ?>, '<?php echo $status; ?>')" title="Update Status">📝</button>
                                        <button class="action-btn delete" onclick="deleteOrder(<?php echo $oid; ?>, '<?php echo addslashes($order_num); ?>')" title="Delete">🗑️</button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php
                    $query_string = http_build_query(array_filter([
                        'search' => $search,
                        'status' => $filter_status,
                        'sort' => $sort_by,
                    ]));
                    $base_url = 'admin_orders.php?' . ($query_string ? $query_string . '&' : '');
                    ?>
                    <a href="<?php echo $base_url; ?>page=1" class="page-btn <?php echo ($page <= 1) ? 'disabled' : ''; ?>">«</a>
                    <a href="<?php echo $base_url; ?>page=<?php echo max(1, $page - 1); ?>" class="page-btn <?php echo ($page <= 1) ? 'disabled' : ''; ?>">‹</a>

                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    for ($i = $start_page; $i <= $end_page; $i++):
                    ?>
                    <a href="<?php echo $base_url; ?>page=<?php echo $i; ?>"
                       class="page-btn <?php echo ($i === $page) ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                    <?php endfor; ?>

                    <a href="<?php echo $base_url; ?>page=<?php echo min($total_pages, $page + 1); ?>" class="page-btn <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">›</a>
                    <a href="<?php echo $base_url; ?>page=<?php echo $total_pages; ?>" class="page-btn <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">»</a>
                    <span class="page-info">Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Footer -->
            <div class="admin-footer">
                AgriLink Admin Panel © <?php echo date('Y'); ?> | Buenavista, Agusan del Norte
            </div>
        </div>
    </div>

    <!-- =============================================
         ORDER DETAILS MODAL
         ============================================= -->
    <div class="modal-overlay" id="orderModal">
        <div class="modal">
            <div class="modal-header">
                <span class="modal-title" id="orderModalTitle">📋 Order Details</span>
                <button class="modal-close" onclick="closeOrderModal()">✕</button>
            </div>
            <div class="modal-body" id="orderModalBody">
                <div style="text-align:center;padding:30px;color:#888;">⏳ Loading...</div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" onclick="closeOrderModal()">Close</button>
                <button class="btn btn-primary" id="modalUpdateBtn" style="display:none;" onclick="saveModalStatus()">
                    💾 Update Status
                </button>
            </div>
        </div>
    </div>

    <!-- DELETE CONFIRMATION MODAL -->
    <div class="modal-overlay" id="deleteModal">
        <div class="modal" style="max-width:420px;">
            <div class="modal-header" style="background:#c62828;">
                <span class="modal-title">🗑️ Delete Order</span>
                <button class="modal-close" onclick="closeDeleteModal()">✕</button>
            </div>
            <div class="modal-body" style="text-align:center;">
                <div style="font-size:48px;margin-bottom:15px;">⚠️</div>
                <h3 style="color:#333;margin-bottom:8px;">Are you sure?</h3>
                <p style="color:#888;" id="deleteMessage">This will permanently delete this order and all its items.</p>
                <input type="hidden" id="deleteOrderId" value="">
            </div>
            <div class="modal-footer" style="justify-content:center;">
                <button class="btn btn-outline" onclick="closeDeleteModal()">Cancel</button>
                <button class="btn btn-danger" onclick="confirmDelete()">🗑️ Yes, Delete</button>
            </div>
        </div>
    </div>

    <!-- QUICK STATUS MODAL -->
    <div class="modal-overlay" id="statusModal">
        <div class="modal" style="max-width:450px;">
            <div class="modal-header">
                <span class="modal-title">📝 Update Status</span>
                <button class="modal-close" onclick="closeStatusModal()">✕</button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="statusOrderId" value="">
                <p style="color:#888;margin-bottom:15px;">Select new status for this order:</p>
                <div class="status-options" id="quickStatusOptions">
                                        <div class="status-option opt-pending" data-status="pending" onclick="selectQuickStatus(this)">⏳ Pending</div>
                    <div class="status-option opt-processing" data-status="processing" onclick="selectQuickStatus(this)">🔄 Processing</div>
                    <div class="status-option opt-shipped" data-status="shipped" onclick="selectQuickStatus(this)">🚚 Shipped</div>
                    <div class="status-option opt-delivered" data-status="delivered" onclick="selectQuickStatus(this)">✅ Delivered</div>
                    <div class="status-option opt-cancelled" data-status="cancelled" onclick="selectQuickStatus(this)">❌ Cancelled</div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" onclick="closeStatusModal()">Cancel</button>
                <button class="btn btn-primary" id="quickUpdateBtn" onclick="confirmQuickStatus()">💾 Update</button>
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
        // FILTERS
        // =============================================
        function applyFilters() {
            const search = document.getElementById('searchInput')?.value || '';
            const sort = document.getElementById('sortBy')?.value || 'newest';
            const currentStatus = '<?php echo htmlspecialchars($filter_status); ?>';

            let params = new URLSearchParams();
            if (search) params.set('search', search);
            if (currentStatus) params.set('status', currentStatus);
            if (sort && sort !== 'newest') params.set('sort', sort);

            window.location.href = 'admin_orders.php' + (params.toString() ? '?' + params.toString() : '');
        }

        // =============================================
        // SELECT ALL / BULK ACTIONS
        // =============================================
        function toggleSelectAll(checkbox) {
            document.querySelectorAll('.order-check').forEach(cb => {
                cb.checked = checkbox.checked;
            });
            updateBulkActions();
        }

        function updateBulkActions() {
            const checked = document.querySelectorAll('.order-check:checked');
            const bulkActions = document.getElementById('bulkActions');
            const selectedCount = document.getElementById('selectedCount');

            if (checked.length > 0) {
                bulkActions.classList.add('show');
                selectedCount.textContent = checked.length + ' selected';
            } else {
                bulkActions.classList.remove('show');
            }
        }

        function getSelectedIds() {
            return Array.from(document.querySelectorAll('.order-check:checked')).map(cb => cb.value);
        }

        async function bulkUpdateStatus() {
            const ids = getSelectedIds();
            const newStatus = document.getElementById('bulkStatus')?.value;

            if (ids.length === 0) { showToast('❌ No orders selected', 'error'); return; }
            if (!newStatus) { showToast('❌ Select a status', 'error'); return; }

            if (!confirm(`Update ${ids.length} order(s) to "${newStatus}"?`)) return;

            try {
                const response = await fetch('admin_orders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=bulk_update&order_ids=${ids.join(',')}&new_status=${newStatus}`
                });

                const data = await response.json();
                if (data.success) {
                    showToast('✅ ' + data.message);
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast('❌ ' + data.message, 'error');
                }
            } catch (error) {
                showToast('❌ Error updating orders', 'error');
            }
        }

        // =============================================
        // VIEW ORDER DETAILS
        // =============================================
        let currentViewOrderId = null;
        let currentModalStatus = null;

        async function viewOrder(orderId) {
            currentViewOrderId = orderId;
            document.getElementById('orderModal').style.display = 'flex';
            document.getElementById('orderModalBody').innerHTML = '<div style="text-align:center;padding:40px;color:#888;">⏳ Loading order details...</div>';
            document.getElementById('modalUpdateBtn').style.display = 'none';

            try {
                const response = await fetch('admin_orders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=get_order&order_id=${orderId}`
                });

                const data = await response.json();

                if (data.success && data.order) {
                    const o = data.order;
                    const items = data.items || [];
                    const addr = data.address;
                    const status = (o.status || 'pending').toLowerCase();
                    currentModalStatus = status;

                    const orderNum = o.order_number || 'ORD-' + String(o.id).padStart(5, '0');
                    const customerName = escapeHtml(o.customer_name || 'Customer');
                    const customerEmail = escapeHtml(o.customer_email || 'N/A');
                    const customerPhone = escapeHtml(o.customer_phone || 'N/A');
                    const orderDate = o.created_at || 'N/A';
                    const paymentMethod = escapeHtml(o.payment_method || 'N/A');
                    const totalAmount = parseFloat(o.total_amount || 0);
                    const shippingFee = parseFloat(o.shipping_fee || 0);
                    const subtotal = totalAmount - shippingFee;

                    // Status badge
                    const statusIcons = { pending: '⏳', processing: '🔄', shipped: '🚚', delivered: '✅', cancelled: '❌' };
                    const statusIcon = statusIcons[status] || '📋';

                    // Build items HTML
                    let itemsHtml = '';
                    if (items.length > 0) {
                        itemsHtml = `
                            <table class="order-items-table">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th style="text-align:center;">Qty</th>
                                        <th style="text-align:right;">Price</th>
                                        <th style="text-align:right;">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${items.map(item => {
                                        const itemName = escapeHtml(item.product_name || 'Product');
                                        const qty = parseInt(item.quantity || 1);
                                        const price = parseFloat(item.price || 0);
                                        const itemTotal = qty * price;
                                        let thumbHtml = '<div class="item-thumb">📦</div>';
                                        if (item.product_image) {
                                            thumbHtml = `<div class="item-thumb"><img src="../${item.product_image}" alt="${itemName}"></div>`;
                                        }
                                        return `
                                            <tr>
                                                <td>
                                                    <div class="item-product">
                                                        ${thumbHtml}
                                                        <span style="font-weight:600;">${itemName}</span>
                                                    </div>
                                                </td>
                                                <td style="text-align:center;">${qty}</td>
                                                <td style="text-align:right;">₱${price.toFixed(2)}</td>
                                                <td style="text-align:right;font-weight:600;color:#2d501f;">₱${itemTotal.toFixed(2)}</td>
                                            </tr>
                                        `;
                                    }).join('')}
                                </tbody>
                            </table>
                        `;
                    } else {
                        itemsHtml = '<p style="color:#888;text-align:center;padding:15px;">No items found for this order.</p>';
                    }

                    // Address HTML
                    let addressHtml = '<p style="color:#888;">No address on file</p>';
                    if (addr) {
                        addressHtml = `
                            <div style="line-height:1.8;">
                                <strong>${escapeHtml(addr.full_name || customerName)}</strong><br>
                                ${escapeHtml(addr.phone || customerPhone)}<br>
                                ${escapeHtml(addr.address || '')}<br>
                                ${escapeHtml(addr.barangay || '')}, ${escapeHtml(addr.city || '')}<br>
                                ${escapeHtml(addr.province || '')} ${escapeHtml(addr.zip_code || '')}
                            </div>
                        `;
                    } else if (o.shipping_address) {
                        addressHtml = `<div style="line-height:1.8;">${escapeHtml(o.shipping_address)}</div>`;
                    }

                    // Build modal content
                    document.getElementById('orderModalTitle').innerHTML = `📋 Order ${escapeHtml(orderNum)} <span class="status-badge badge-${status}" style="margin-left:10px;">${statusIcon} ${ucFirst(status)}</span>`;

                    document.getElementById('orderModalBody').innerHTML = `
                        <!-- Customer Info -->
                        <div class="detail-section">
                            <div class="detail-section-title">👤 Customer Information</div>
                            <div class="detail-grid">
                                <div class="detail-item">
                                    <div class="detail-label">Name</div>
                                    <div class="detail-value">${customerName}</div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">Email</div>
                                    <div class="detail-value" style="font-size:14px;">${customerEmail}</div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">Phone</div>
                                    <div class="detail-value">${customerPhone}</div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">Order Date</div>
                                    <div class="detail-value" style="font-size:14px;">${orderDate}</div>
                                </div>
                            </div>
                        </div>

                        <!-- Shipping Address -->
                        <div class="detail-section">
                            <div class="detail-section-title">📍 Shipping Address</div>
                            <div class="detail-item full" style="background:#f8faf7;padding:15px;border-radius:8px;">
                                ${addressHtml}
                            </div>
                        </div>

                        <!-- Order Items -->
                        <div class="detail-section">
                            <div class="detail-section-title">📦 Order Items (${items.length})</div>
                            ${itemsHtml}
                        </div>

                        <!-- Order Totals -->
                        <div class="detail-section">
                            <div class="detail-section-title">💰 Order Summary</div>
                            <div class="order-totals">
                                <div class="total-row">
                                    <span class="total-label">Subtotal</span>
                                    <span class="total-value">₱${subtotal.toFixed(2)}</span>
                                </div>
                                <div class="total-row">
                                    <span class="total-label">Shipping Fee</span>
                                    <span class="total-value">₱${shippingFee.toFixed(2)}</span>
                                </div>
                                <div class="total-row final">
                                    <span class="total-label">Total Amount</span>
                                    <span class="total-value">₱${totalAmount.toFixed(2)}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Payment Info -->
                        <div class="detail-section">
                            <div class="detail-section-title">💳 Payment Information</div>
                            <div class="detail-grid">
                                <div class="detail-item">
                                    <div class="detail-label">Payment Method</div>
                                    <div class="detail-value">${paymentMethod}</div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">Payment Status</div>
                                    <div class="detail-value">${status === 'cancelled' ? '❌ Cancelled' : '✅ Paid'}</div>
                                </div>
                            </div>
                        </div>

                        <!-- Update Status -->
                        <div class="detail-section">
                            <div class="detail-section-title">📝 Update Order Status</div>
                            <div class="status-update-section">
                                <div class="status-options" id="modalStatusOptions">
                                    <div class="status-option opt-pending ${status === 'pending' ? 'active' : ''}" data-status="pending" onclick="selectModalStatus(this)">⏳ Pending</div>
                                    <div class="status-option opt-processing ${status === 'processing' ? 'active' : ''}" data-status="processing" onclick="selectModalStatus(this)">🔄 Processing</div>
                                    <div class="status-option opt-shipped ${status === 'shipped' ? 'active' : ''}" data-status="shipped" onclick="selectModalStatus(this)">🚚 Shipped</div>
                                    <div class="status-option opt-delivered ${status === 'delivered' ? 'active' : ''}" data-status="delivered" onclick="selectModalStatus(this)">✅ Delivered</div>
                                    <div class="status-option opt-cancelled ${status === 'cancelled' ? 'active' : ''}" data-status="cancelled" onclick="selectModalStatus(this)">❌ Cancelled</div>
                                </div>
                            </div>
                        </div>
                    `;

                    document.getElementById('modalUpdateBtn').style.display = 'inline-flex';
                } else {
                    document.getElementById('orderModalBody').innerHTML = '<div style="text-align:center;padding:30px;color:#c62828;">❌ Order not found</div>';
                }
            } catch (error) {
                                document.getElementById('orderModalBody').innerHTML = '<div style="text-align:center;padding:30px;color:#c62828;">❌ Error loading order details</div>';
            }
        }

        function closeOrderModal() {
            document.getElementById('orderModal').style.display = 'none';
            currentViewOrderId = null;
            currentModalStatus = null;
        }

        // Select status in modal
        function selectModalStatus(el) {
            document.querySelectorAll('#modalStatusOptions .status-option').forEach(opt => {
                opt.classList.remove('active');
            });
            el.classList.add('active');
            currentModalStatus = el.dataset.status;
        }

        // Save status from modal
        async function saveModalStatus() {
            if (!currentViewOrderId || !currentModalStatus) {
                showToast('❌ Select a status first', 'error');
                return;
            }

            const btn = document.getElementById('modalUpdateBtn');
            btn.disabled = true;
            btn.textContent = '⏳ Updating...';

            try {
                const response = await fetch('admin_orders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=update_status&order_id=${currentViewOrderId}&new_status=${currentModalStatus}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ ' + data.message);

                    // Update table row
                    const row = document.querySelector(`tr[data-order-id="${currentViewOrderId}"]`);
                    if (row) {
                        const badge = row.querySelector('.status-badge');
                        const statusIcons = { pending: '⏳', processing: '🔄', shipped: '🚚', delivered: '✅', cancelled: '❌' };
                        const badgeClasses = { pending: 'badge-pending', processing: 'badge-processing', shipped: 'badge-shipped', delivered: 'badge-delivered', cancelled: 'badge-cancelled' };

                        if (badge) {
                            badge.className = 'status-badge ' + (badgeClasses[currentModalStatus] || 'badge-pending');
                            badge.textContent = (statusIcons[currentModalStatus] || '📋') + ' ' + ucFirst(currentModalStatus);
                        }
                    }

                    // Update modal title badge
                    const titleBadge = document.querySelector('#orderModalTitle .status-badge');
                    if (titleBadge) {
                        const statusIcons = { pending: '⏳', processing: '🔄', shipped: '🚚', delivered: '✅', cancelled: '❌' };
                        titleBadge.className = 'status-badge badge-' + currentModalStatus;
                        titleBadge.textContent = (statusIcons[currentModalStatus] || '📋') + ' ' + ucFirst(currentModalStatus);
                    }
                } else {
                    showToast('❌ ' + data.message, 'error');
                }
            } catch (error) {
                showToast('❌ Error updating status', 'error');
            }

            btn.disabled = false;
            btn.textContent = '💾 Update Status';
        }

        // =============================================
        // QUICK STATUS UPDATE
        // =============================================
        let quickStatusOrderId = null;
        let quickStatusSelected = null;

        function quickStatus(orderId, currentStatus) {
            quickStatusOrderId = orderId;
            quickStatusSelected = currentStatus;

            // Highlight current status
            document.querySelectorAll('#quickStatusOptions .status-option').forEach(opt => {
                opt.classList.remove('active');
                if (opt.dataset.status === currentStatus) {
                    opt.classList.add('active');
                }
            });

            document.getElementById('statusOrderId').value = orderId;
            document.getElementById('statusModal').style.display = 'flex';
        }

        function selectQuickStatus(el) {
            document.querySelectorAll('#quickStatusOptions .status-option').forEach(opt => {
                opt.classList.remove('active');
            });
            el.classList.add('active');
            quickStatusSelected = el.dataset.status;
        }

        function closeStatusModal() {
            document.getElementById('statusModal').style.display = 'none';
            quickStatusOrderId = null;
            quickStatusSelected = null;
        }

        async function confirmQuickStatus() {
            if (!quickStatusOrderId || !quickStatusSelected) {
                showToast('❌ Select a status', 'error');
                return;
            }

            const btn = document.getElementById('quickUpdateBtn');
            btn.disabled = true;
            btn.textContent = '⏳ Updating...';

            try {
                const response = await fetch('admin_orders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=update_status&order_id=${quickStatusOrderId}&new_status=${quickStatusSelected}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ ' + data.message);

                    // Update table row
                    const row = document.querySelector(`tr[data-order-id="${quickStatusOrderId}"]`);
                    if (row) {
                        const badge = row.querySelector('.status-badge');
                        const statusIcons = { pending: '⏳', processing: '🔄', shipped: '🚚', delivered: '✅', cancelled: '❌' };
                        const badgeClasses = { pending: 'badge-pending', processing: 'badge-processing', shipped: 'badge-shipped', delivered: 'badge-delivered', cancelled: 'badge-cancelled' };

                        if (badge) {
                            badge.className = 'status-badge ' + (badgeClasses[quickStatusSelected] || 'badge-pending');
                            badge.textContent = (statusIcons[quickStatusSelected] || '📋') + ' ' + ucFirst(quickStatusSelected);
                        }

                        // Update the quick status button onclick
                        const statusBtn = row.querySelector('.action-btn[onclick*="quickStatus"]');
                        if (statusBtn) {
                            statusBtn.setAttribute('onclick', `quickStatus(${quickStatusOrderId}, '${quickStatusSelected}')`);
                        }
                    }

                    closeStatusModal();
                } else {
                    showToast('❌ ' + data.message, 'error');
                }
            } catch (error) {
                showToast('❌ Error updating status', 'error');
            }

            btn.disabled = false;
            btn.textContent = '💾 Update';
        }

        // =============================================
        // DELETE ORDER
        // =============================================
        function deleteOrder(orderId, orderNum) {
            document.getElementById('deleteOrderId').value = orderId;
            document.getElementById('deleteMessage').innerHTML =
                `Are you sure you want to delete order <strong>"${escapeHtml(orderNum)}"</strong>?<br>
                <small style="color:#aaa;">This will permanently remove the order and all its items.</small>`;
            document.getElementById('deleteModal').style.display = 'flex';
        }

        function closeDeleteModal() {
            document.getElementById('deleteModal').style.display = 'none';
        }

        async function confirmDelete() {
            const orderId = document.getElementById('deleteOrderId').value;
            if (!orderId) return;

            try {
                const response = await fetch('admin_orders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=delete_order&order_id=${orderId}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ ' + data.message);
                    closeDeleteModal();

                    // Remove row with animation
                    const row = document.querySelector(`tr[data-order-id="${orderId}"]`);
                    if (row) {
                        row.style.transition = 'all 0.3s ease';
                        row.style.opacity = '0';
                        row.style.transform = 'translateX(-20px)';
                        setTimeout(() => {
                            row.remove();
                            const tbody = document.querySelector('tbody');
                            if (tbody && tbody.children.length === 0) {
                                location.reload();
                            }
                        }, 300);
                    }
                } else {
                    showToast('❌ ' + data.message, 'error');
                }
            } catch (error) {
                showToast('❌ Error deleting order', 'error');
            }
        }

        // =============================================
        // EXPORT ORDERS CSV
        // =============================================
        async function exportOrders() {
            showToast('⏳ Preparing export...', 'warning');

            try {
                const currentStatus = '<?php echo htmlspecialchars($filter_status); ?>';
                const response = await fetch('admin_orders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=export_csv&filter_status=${currentStatus}`
                });

                const data = await response.json();

                if (data.success && data.orders) {
                    let csv = 'Order #,Customer,Email,Date,Total,Status,Payment Method\n';

                    data.orders.forEach(o => {
                        const orderNum = o.order_number || 'ORD-' + String(o.id).padStart(5, '0');
                        const name = (o.customer_name || 'Customer').replace(/"/g, '""');
                        const email = (o.customer_email || '').replace(/"/g, '""');
                        const date = o.created_at || '';
                        const total = parseFloat(o.total_amount || 0).toFixed(2);
                        const status = o.status || 'pending';
                        const payment = (o.payment_method || 'N/A').replace(/"/g, '""');

                        csv += `"${orderNum}","${name}","${email}","${date}","${total}","${status}","${payment}"\n`;
                    });

                    const blob = new Blob([csv], { type: 'text/csv' });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = `agrilink_orders_${new Date().toISOString().split('T')[0]}.csv`;
                    a.click();
                    URL.revokeObjectURL(url);

                    showToast('✅ Orders exported successfully!');
                } else {
                    showToast('❌ No orders to export', 'error');
                }
            } catch (error) {
                showToast('❌ Error exporting orders', 'error');
            }
        }

        // =============================================
        // LOGOUT
        // =============================================
        async function adminLogout() {
            if (!confirm('Are you sure you want to logout?')) return;

            try {
                const response = await fetch('admin_orders.php', {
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
        // HELPER FUNCTIONS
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
        // CLOSE MODALS ON OVERLAY CLICK
        // =============================================
        document.getElementById('orderModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeOrderModal();
        });
        document.getElementById('deleteModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeDeleteModal();
        });
        document.getElementById('statusModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeStatusModal();
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeOrderModal();
                closeDeleteModal();
                closeStatusModal();
            }
            // Ctrl+Shift+F = Focus search
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'F') {
                e.preventDefault();
                document.getElementById('searchInput')?.focus();
            }
            // Ctrl+Shift+E = Export
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'E') {
                e.preventDefault();
                exportOrders();
            }
        });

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

            // Animate table rows
            document.querySelectorAll('tbody tr').forEach((row, index) => {
                row.style.opacity = '0';
                row.style.transform = 'translateY(10px)';
                row.style.transition = `all 0.3s ease ${index * 0.03}s`;
                setTimeout(() => {
                    row.style.opacity = '1';
                    row.style.transform = 'translateY(0)';
                }, 200);
            });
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