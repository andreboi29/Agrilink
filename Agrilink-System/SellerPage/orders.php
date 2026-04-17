<?php
// =============================================
// AGRILINK - ORDER MANAGEMENT (FIXED)
// File: /SellerPage/orders.php
// =============================================

session_start();
require_once '../Config/database.php';
require_once '../Config/helpers.php';

// Check if user is logged in as seller - FIXED session key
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

// Format currency
if (!function_exists('format_currency')) {
    function format_currency($amount) {
        return '₱' . number_format(floatval($amount), 2);
    }
}

// Get status badge class
if (!function_exists('get_status_badge_class')) {
    function get_status_badge_class($status) {
        $classes = [
            'pending' => 'status-pending',
            'processing' => 'status-processing',
            'shipped' => 'status-shipped',
            'delivered' => 'status-delivered',
            'completed' => 'status-completed',
            'cancelled' => 'status-cancelled'
        ];
        return $classes[strtolower($status)] ?? 'status-pending';
    }
}

// Get seller orders statistics
if (!function_exists('get_seller_orders_statistics')) {
    function get_seller_orders_statistics($seller_id) {
        try {
            // Total orders
            $total = db_select_one("SELECT COUNT(*) as count FROM orders WHERE seller_id = ?", [$seller_id]);
            // Pending orders
            $pending = db_select_one("SELECT COUNT(*) as count FROM orders WHERE seller_id = ? AND status = 'pending'", [$seller_id]);
            // Total earnings (confirmed/delivered orders)
            $earnings = db_select_one("SELECT COALESCE(SUM(total_amount), 0) as total FROM orders WHERE seller_id = ? AND status IN ('confirmed', 'delivered')", [$seller_id]);
            // Pending earnings
            $pending_earnings = db_select_one("SELECT COALESCE(SUM(total_amount), 0) as total FROM orders WHERE seller_id = ? AND status IN ('pending', 'processing', 'shipped')", [$seller_id]);

            return [
                'total_orders' => $total['count'] ?? 0,
                'pending_orders' => $pending['count'] ?? 0,
                'total_earnings' => $earnings['total'] ?? 0,
                'pending_earnings' => $pending_earnings['total'] ?? 0
            ];
        } catch (Exception $e) {
            return ['total_orders' => 0, 'pending_orders' => 0, 'total_earnings' => 0, 'pending_earnings' => 0];
        }
    }
}

// FIX: Renamed to 'page_get_seller_orders' to avoid conflict with database.php!
if (!function_exists('page_get_seller_orders')) {
    function page_get_seller_orders($seller_id, $search = '', $status_filter = '') {
        try {
            $sql = "SELECT o.*, 
                    COALESCE(u.full_name, 'Unknown Customer') as customer_name,
                    u.address as customer_location,
                    o.total_amount as seller_earnings,
                    COALESCE(o.total_amount * 0.10, 0) as platform_fee,
                    o.status as display_status
                    FROM orders o
                    LEFT JOIN users u ON o.buyer_id = u.id
                    WHERE o.seller_id = ?";
            
            $params = [$seller_id];
            
            if (!empty($status_filter) && $status_filter !== 'all') {
                $sql .= " AND o.status = ?";
                $params[] = $status_filter;
            }
            
            if (!empty($search)) {
                $sql .= " AND (u.full_name LIKE ? OR o.id LIKE ? OR o.order_number LIKE ?)";
                $search_term = '%' . $search . '%';
                $params[] = $search_term;
                $params[] = $search_term;
                $params[] = $search_term;
            }
            
            $sql .= " ORDER BY o.created_at DESC";
            
            $results = db_select($sql, $params) ?: [];
            foreach ($results as &$row) {
                $row['status'] = $row['display_status'] ?? $row['status'] ?? 'pending';
            }
            return $results;
        } catch (Exception $e) {
            return [];
        }
    }
}

// Get order items summary text
if (!function_exists('get_order_items_summary')) {
    function get_order_items_summary($order_id) {
        try {
            $items = db_select(
                "SELECT oi.product_name as oi_name, p.name as p_name, oi.quantity 
                 FROM order_items oi 
                 LEFT JOIN products p ON oi.product_id = p.id 
                 WHERE oi.order_id = ?",
                [$order_id]
            );

            if (empty($items)) return 'No items';

            $summary = [];
            foreach ($items as $item) {
                $name = $item['p_name'] ?? $item['oi_name'] ?? 'Unknown';
                $summary[] = $name . ' x' . $item['quantity'];
            }
            return implode(', ', $summary);
        } catch (Exception $e) {
            return 'Error loading items';
        }
    }
}

// Get full order details with items
if (!function_exists('get_order_details')) {
    function get_order_details($order_id, $seller_id) {
        try {
            $order = db_select_one(
                "SELECT o.*, 
                        COALESCE(u.full_name, 'Unknown Customer') as customer_name,
                        u.address as customer_location,
                        u.email as customer_email,
                        o.total_amount as seller_earnings,
                        o.id as order_number,
                        COALESCE(o.total_amount * 0.10, 0) as platform_fee,
                        o.shipping_address,
                        o.total_amount as total_price,
                        o.status as display_status
                 FROM orders o
                 LEFT JOIN users u ON o.buyer_id = u.id
                 WHERE o.id = ? AND o.seller_id = ?",
                [$order_id, $seller_id]
            );

            if (!$order) return null;
            
            $order['status'] = $order['display_status'] ?? $order['status'] ?? 'pending';

            // Get order items
            $items = db_select(
                "SELECT oi.*, 
                        COALESCE(p.name, oi.product_name) as product_name,
                        p.unit,
                        oi.unit_price as price,
                        oi.total_price as subtotal
                 FROM order_items oi
                 LEFT JOIN products p ON oi.product_id = p.id
                 WHERE oi.order_id = ?",
                [$order_id]
            );

            $order['items'] = $items ?: [];

            // Fix shipping address if null
            if (empty($order['shipping_address'])) {
                $order['shipping_address'] = $order['customer_location'] ?? 'No address provided';
            }

            // Fix order number display
            if (empty($order['order_number']) || is_numeric($order['order_number'])) {
                $order['order_number'] = str_pad($order['id'], 6, '0', STR_PAD_LEFT);
            }

            return $order;
        } catch (Exception $e) {
            return null;
        }
    }
}

// FIX: Renamed to 'page_update_order_status' to avoid conflict with database.php!
if (!function_exists('page_update_order_status')) {
    function page_update_order_status($order_id, $new_status, $seller_id) {
        $db_status = ($new_status === 'completed') ? 'confirmed' : $new_status;
        $valid_statuses = ['pending', 'processing', 'shipped', 'delivered', 'confirmed', 'cancelled', 'ready'];
        
        if (!in_array($db_status, $valid_statuses)) {
            return false;
        }

        $result = db_execute(
            "UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ? AND seller_id = ?",
            [$db_status, $order_id, $seller_id]
        );

        if ($result !== false) {
            $order = db_select_one("SELECT buyer_id FROM orders WHERE id = ?", [$order_id]);
            if ($order && !empty($order['buyer_id'])) {
                $status_messages = [
                    'processing' => 'Your order #' . str_pad($order_id, 6, '0', STR_PAD_LEFT) . ' is being processed.',
                    'shipped' => 'Your order #' . str_pad($order_id, 6, '0', STR_PAD_LEFT) . ' has been shipped!',
                    'delivered' => 'Your order #' . str_pad($order_id, 6, '0', STR_PAD_LEFT) . ' has been delivered.',
                    'confirmed' => 'Your order #' . str_pad($order_id, 6, '0', STR_PAD_LEFT) . ' is completed. Thank you!',
                    'cancelled' => 'Your order #' . str_pad($order_id, 6, '0', STR_PAD_LEFT) . ' has been cancelled.'
                ];

                if (isset($status_messages[$db_status])) {
                    try {
                        create_notification($order['buyer_id'], 'Order Status Update', $status_messages[$db_status], 'order');
                    } catch (Exception $e) {}
                }
            }
        }

        return $result !== false;
    }
}

/// =============================================
// HANDLE FORM SUBMISSIONS
// =============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // FIX: We check for 'order_id' instead of the button name. 
    if (isset($_POST['order_id']) && isset($_POST['status'])) {
        $order_id = intval($_POST['order_id']);
        $new_status = $_POST['status'];

        if ($order_id > 0 && $new_status) {
            $result = page_update_order_status($order_id, $new_status, $seller_id);
            if ($result !== false) {
                // Redirect back to the view modal so you can instantly see the updated status
                header('Location: orders.php?view=' . $order_id . '&success=1');
                exit();
            } else {
                echo "<div style='background:red;color:white;padding:15px;margin:10px;border-radius:8px;position:relative;z-index:999;'>Failed to update order status.</div>";
            }
        }
    }
}
// =============================================
// GET DATA FOR PAGE
// =============================================

$search = trim($_GET['search'] ?? '');
$status_filter = $_GET['status'] ?? '';

$seller_info = get_seller_profile($seller_id);
$stats = get_seller_orders_statistics($seller_id);
$orders = page_get_seller_orders($seller_id, $search, $status_filter);

// Check if viewing single order
$view_order_id = intval($_GET['view'] ?? 0);
$view_order = null;
if ($view_order_id) {
    $view_order = get_order_details($view_order_id, $seller_id);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Orders</title>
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
            top: 0;
            left: 0;
            right: 0;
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

        .site-title {
            margin-left: 15px;
            font-size: 20px;
            font-weight: 600;
            color: white;
        }

        .dashboard-container {
            display: flex;
            min-height: calc(100vh - 70px);
        }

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
            flex-shrink: 0;
        }

        .sidebar-header { margin-bottom: 40px; }
        .sidebar-header h1 { color: #305f2a; font-size: 24px; margin-bottom: 5px; }
        .sidebar-header p { color: #666; font-size: 14px; }

        .seller-info {
            background: rgba(48, 95, 42, 0.1);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #305f2a;
        }

        .seller-name { font-weight: 600; color: #305f2a; margin-bottom: 5px; }
        .seller-store { font-size: 14px; color: #666; }

        .nav-section { margin-bottom: 30px; }

        .nav-title {
            color: #888;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 15px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            margin-bottom: 8px;
            color: #555;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s ease;
            border: 1px solid transparent;
        }

        .nav-item:hover {
            background: rgba(48, 95, 42, 0.1);
            color: #305f2a;
            border-color: #99ad7f;
        }

        .nav-item.active {
            background: #305f2a;
            color: white;
            border-color: #305f2a;
        }

        .main-content {
            flex: 1;
            padding: 30px;
            overflow-y: auto;
            width: 100%;
        }

        .orders-header { margin-bottom: 30px; }
        .orders-header h1 {
            color: white;
            font-size: 28px;
            margin-bottom: 5px;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.2);
        }
        .orders-header p { color: rgba(255, 255, 255, 0.8); }

        .success-message {
            background: rgba(76, 175, 80, 0.1);
            color: #2E7D32;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #4CAF50;
            animation: slideDown 0.3s ease;
        }

        .error-message {
            background: rgba(244, 67, 54, 0.1);
            color: #c62828;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #f44336;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .stats-bar {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .stat-card:hover { transform: translateY(-5px); }

        .stat-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 15px;
        }

        .stat-title { font-size: 18px; font-weight: 600; color: #305f2a; }

        .stat-icon {
            font-size: 24px;
            width: 50px;
            height: 50px;
            background: rgba(48, 95, 42, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #305f2a;
        }

        .stat-value { font-size: 32px; font-weight: 700; color: #2d501f; margin-bottom: 5px; }
        .stat-subtitle { color: #666; font-size: 14px; margin-bottom: 10px; }

        .stat-detail {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #888;
            font-size: 14px;
        }

        .badge {
            background: rgba(255, 152, 0, 0.1);
            color: #FF9800;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .action-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 20px;
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            flex-wrap: wrap;
            gap: 15px;
        }

        .search-box {
            display: flex;
            align-items: center;
            flex: 1;
            max-width: 400px;
            min-width: 200px;
        }

        .search-box input {
            flex: 1;
            padding: 12px 20px;
            border: 1px solid #99ad7f;
            border-radius: 8px 0 0 8px;
            font-size: 16px;
            outline: none;
            transition: border-color 0.3s;
        }

        .search-box input:focus { border-color: #305f2a; }

        .search-btn {
            background: #305f2a;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 0 8px 8px 0;
            cursor: pointer;
            font-size: 16px;
            transition: background 0.3s;
        }

        .search-btn:hover { background: #44742e; }

        .filter-sort { display: flex; gap: 10px; flex-wrap: wrap; }

        .filter-select {
            padding: 12px 20px;
            border: 1px solid #99ad7f;
            border-radius: 8px;
            background: white;
            color: #305f2a;
            font-size: 16px;
            cursor: pointer;
            outline: none;
            transition: border-color 0.3s;
        }

        .filter-select:focus { border-color: #305f2a; }

        .orders-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            margin-bottom: 40px;
        }

        .orders-title {
            font-size: 22px;
            font-weight: 600;
            color: #305f2a;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e2e8f0;
        }

        .table-responsive { overflow-x: auto; }

        .orders-table { width: 100%; border-collapse: collapse; }

        .orders-table thead {
            background: #f9fff7;
            border-bottom: 2px solid #99ad7f;
        }

        .orders-table th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #305f2a;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }

        .orders-table td {
            padding: 20px 15px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .orders-table tbody tr { transition: all 0.3s ease; }
        .orders-table tbody tr:hover { background: #f9fff7; }

        .order-id { font-weight: 600; color: #305f2a; font-size: 16px; }

        .customer-info { display: flex; flex-direction: column; gap: 5px; }
        .customer-name { font-weight: 600; color: #2d501f; }
        .customer-location { color: #666; font-size: 14px; }

        .order-date { color: #2d501f; font-weight: 500; }

        .items-list {
            color: #666;
            font-size: 14px;
            line-height: 1.5;
            max-width: 200px;
        }

        .earnings { font-size: 18px; font-weight: 700; color: #2d501f; }

        .status-container { display: flex; align-items: center; gap: 10px; }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-block;
        }

        .status-pending { background: rgba(255, 152, 0, 0.1); color: #FF9800; }
        .status-processing { background: rgba(33, 150, 243, 0.1); color: #2196F3; }
        .status-shipped { background: rgba(156, 39, 176, 0.1); color: #9C27B0; }
        .status-delivered { background: rgba(76, 175, 80, 0.1); color: #4CAF50; }
        .status-completed { background: rgba(76, 175, 80, 0.2); color: #2E7D32; }
        .status-cancelled { background: rgba(244, 67, 54, 0.1); color: #F44336; }

        .order-actions { display: flex; gap: 10px; }

        .action-btn {
            padding: 8px 16px;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 5px;
            text-decoration: none;
        }

        .btn-view {
            background: rgba(76, 175, 80, 0.1);
            color: #4CAF50;
            border: 1px solid #4CAF50;
        }
        .btn-view:hover { background: #4CAF50; color: white; }

        .btn-process {
            background: rgba(33, 150, 243, 0.1);
            color: #2196F3;
            border: 1px solid #2196F3;
        }
        .btn-process:hover { background: #2196F3; color: white; }

        /* View Order Modal */
        .view-modal-overlay {
            display: <?php echo $view_order ? 'flex' : 'none'; ?>;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 3000;
            justify-content: center;
            align-items: center;
            backdrop-filter: blur(5px);
            padding: 20px;
        }

        .view-modal {
            background: white;
            border-radius: 20px;
            width: 90%;
            max-width: 800px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            border: 2px solid #305f2a;
        }

        .view-modal-header {
            background: #305f2a;
            color: white;
            padding: 25px 30px;
            border-radius: 20px 20px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .view-modal-header h2 { font-size: 24px; font-weight: 600; }

        .close-modal-btn {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            padding: 5px 10px;
            border-radius: 4px;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        .close-modal-btn:hover { background: rgba(255, 255, 255, 0.2); }

        .view-modal-content { padding: 30px; }

        .order-overview { margin-bottom: 30px; }
        .order-overview h1 { color: #2d501f; font-size: 28px; margin-bottom: 10px; }
        .order-overview p { color: #666; font-size: 16px; margin-bottom: 25px; }

        .order-number {
            background: #f9fff7;
            padding: 15px 20px;
            border-radius: 12px;
            border: 2px solid #99ad7f;
            margin-bottom: 30px;
        }
        .order-number h2 { color: #305f2a; font-size: 20px; margin-bottom: 10px; }
        .order-number span { font-size: 24px; font-weight: 700; color: #2d501f; }

        .order-section {
            background: #f9fff7;
            padding: 25px;
            border-radius: 15px;
            border: 2px solid #99ad7f;
            margin-bottom: 25px;
        }

        .section-title {
            color: #305f2a;
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #99ad7f;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .info-item { margin-bottom: 15px; }

        .info-label {
            display: block;
            color: #666;
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-value { color: #2d501f; font-size: 16px; font-weight: 600; }

        .address-box {
            background: white;
            padding: 15px;
            border-radius: 10px;
            border: 1px solid #99ad7f;
            line-height: 1.6;
            color: #2d501f;
            font-size: 15px;
        }

        .items-table { width: 100%; border-collapse: collapse; margin-top: 20px; }

        .items-table th {
            background: rgba(48, 95, 42, 0.1);
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #305f2a;
            font-size: 14px;
            border-bottom: 2px solid #99ad7f;
        }

        .items-table td {
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            color: #2d501f;
        }

        .items-table tr:last-child td { border-bottom: none; }
        .product-name-cell { font-weight: 600; color: #305f2a; }
        .price, .total { font-weight: 600; }

        .order-summary {
            background: white;
            padding: 20px;
            border-radius: 12px;
            border: 2px solid #99ad7f;
            margin-top: 30px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .summary-row:last-child {
            border-bottom: none;
            font-weight: 700;
            font-size: 18px;
            color: #305f2a;
        }

        .summary-label { color: #666; }
        .summary-value { color: #2d501f; font-weight: 600; }

        .status-update {
            background: #fff9e6;
            padding: 25px;
            border-radius: 15px;
            border: 2px solid #FF9800;
            margin: 30px 0;
        }

        .status-title { color: #FF9800; font-size: 18px; font-weight: 600; margin-bottom: 15px; }

        .status-form {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }

        .status-select {
            padding: 10px 15px;
            border: 1px solid #FF9800;
            border-radius: 8px;
            background: white;
            color: #2d501f;
            font-size: 16px;
            min-width: 200px;
        }

        .update-btn {
            background: #FF9800;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .update-btn:hover { background: #F57C00; transform: translateY(-2px); }

        .action-required {
            background: #e8f5e9;
            padding: 20px;
            border-radius: 12px;
            border: 2px solid #4CAF50;
            margin-bottom: 30px;
        }

        .action-title { color: #2e7d32; font-size: 16px; font-weight: 600; margin-bottom: 10px; }
        .action-message { color: #2d501f; font-size: 15px; line-height: 1.5; }

        .modal-actions {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 30px;
            padding-top: 25px;
            border-top: 2px solid #e2e8f0;
        }

        .modal-btn {
            padding: 12px 24px;
            border-radius: 10px;
            border: 2px solid;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-print {
            background: rgba(121, 85, 72, 0.1);
            color: #795548;
            border-color: #795548;
        }
        .btn-print:hover { background: #795548; color: white; }

        .btn-back {
            background: rgba(158, 158, 158, 0.1);
            color: #666;
            border-color: #666;
        }
        .btn-back:hover { background: #666; color: white; }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }
        .empty-state-icon { font-size: 64px; margin-bottom: 20px; color: #99ad7f; }
        .empty-state h3 { color: #305f2a; margin-bottom: 10px; font-size: 24px; }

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

            .dashboard-container { flex-direction: column; }
            .sidebar-header { margin-bottom: 20px; width: 100%; text-align: left; }
            .seller-info { margin-top: 0; display: block; text-align: left; }
            .nav-section { margin-bottom: 20px; display: block; width: 100%; }
            .nav-item { margin-bottom: 8px; justify-content: flex-start; }
            .main-content { width: 100%; }
        }

        @media (max-width: 768px) {
            .site-title { font-size: 18px; margin-left: 10px; }

            .main-content { padding: 15px; }
            .orders-header h1 { font-size: 24px; text-align: center; }
            .orders-header p { text-align: center; }
            
            .stats-bar { grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; }
            .action-bar { flex-direction: column; gap: 15px; padding: 15px; }
            .search-box { max-width: 100%; width: 100%; }
            .filter-sort { width: 100%; justify-content: center; }
            .filter-select { width: 100%; }

            .orders-container { padding: 15px; }
            .orders-table { display: block; overflow-x: auto; white-space: nowrap; }

            .view-modal { width: 95%; margin: 10px; max-height: 85vh; }
            .view-modal-header { padding: 15px 20px; }
            .view-modal-content { padding: 15px; }
            .modal-actions { justify-content: center; }
            .modal-btn { flex: 1; min-width: 120px; justify-content: center; }
        }

        @media (max-width: 480px) {
            .logo-bar { padding: 10px; }
            
            .nav-item { min-width: 100%; }
            .stats-bar { grid-template-columns: 1fr; }
            
            .orders-table th, .orders-table td { padding: 10px 8px; font-size: 13px; }
            .order-actions { flex-direction: column; }
            .action-btn { width: 100%; justify-content: center; }
            
            .info-grid { grid-template-columns: 1fr; }
            .status-form { flex-direction: column; }
            .status-select { width: 100%; }
            .update-btn { width: 100%; }
            .modal-actions { flex-direction: column; }
            .modal-btn { width: 100%; }
        }

        /* Print Styles */
        @media print {
            .logo-bar, .sidebar, .action-bar, .orders-header,
            .stats-bar, .orders-container, .status-update,
            .modal-actions, .close-modal-btn { display: none !important; }
            .view-modal-overlay {
                position: static !important;
                background: none !important;
                backdrop-filter: none !important;
            }
            .view-modal {
                width: 100% !important;
                max-width: 100% !important;
                border: none !important;
                box-shadow: none !important;
            }
            .view-modal-header { background: #305f2a !important; -webkit-print-color-adjust: exact; }
            body { padding-top: 0 !important; background: white !important; }
        }

        /* Icons */
        .icon-dashboard::before { content: "📊"; }
        .icon-profile::before { content: "👤"; }
        .icon-chat::before { content: "💬"; }
        .icon-products::before { content: "📦"; }
        .icon-orders::before { content: "📋"; }
        .icon-settings::before { content: "⚙️"; }
        .icon-logout::before { content: "🚪"; }
        .icon-search::before { content: "🔍"; }
        .icon-view::before { content: "👁️"; }
        .icon-process::before { content: "⚡"; }
        .icon-total::before { content: "📦"; }
        .icon-earnings::before { content: "💰"; }
        .icon-pending::before { content: "⏳"; }
        .icon-close::before { content: "✕"; }
        .icon-print::before { content: "🖨️"; }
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
                <?php if ($seller_info): ?>
                <div class="seller-info">
                    <div class="seller-name"><?php echo htmlspecialchars($seller_info['business_name'] ?? $seller_info['full_name'] ?? 'Seller'); ?></div>
                    <div class="seller-store"><?php echo htmlspecialchars($seller_info['business_name'] ?? 'AgriLink Seller'); ?></div>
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
                <a href="profile.php" class="nav-item">
                    <span class="icon-profile"></span> My Profile
                </a>
                <a href="product.php" class="nav-item">
                    <span class="icon-products"></span> Products
                </a>
                <a href="orders.php" class="nav-item active">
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
            <div class="orders-header">
                <h1>Track Orders</h1>
                <p>View and process customer orders</p>
            </div>

            <?php if (isset($_GET['success'])): ?>
            <div class="success-message" id="alertMessage">
                ✅ Order status updated successfully!
            </div>
            <?php endif; ?>

            <?php if ($message): ?>
            <div class="<?php echo $message_type === 'error' ? 'error-message' : 'success-message'; ?>" id="alertMessage">
                <?php echo htmlspecialchars($message); ?>
            </div>
            <?php endif; ?>

            <div class="stats-bar">
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">Total Orders</div>
                        <div class="stat-icon"><span class="icon-total"></span></div>
                    </div>
                    <div class="stat-value"><?php echo $stats['total_orders']; ?></div>
                    <div class="stat-subtitle"><?php echo $stats['pending_orders']; ?> pending</div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">Total Earnings</div>
                        <div class="stat-icon"><span class="icon-earnings"></span></div>
                    </div>
                    <div class="stat-value"><?php echo format_currency($stats['total_earnings']); ?></div>
                    <div class="stat-subtitle">Lifetime earnings</div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">Pending Earnings</div>
                        <div class="stat-icon"><span class="icon-pending"></span></div>
                    </div>
                    <div class="stat-value"><?php echo format_currency($stats['pending_earnings']); ?></div>
                    <div class="stat-subtitle">To be paid out</div>
                    <div class="stat-detail">
                        <span class="badge"><?php echo $stats['pending_orders']; ?> orders pending</span>
                    </div>
                </div>
            </div>

            <div class="action-bar">
                <form method="GET" action="" class="search-box">
                    <?php if ($status_filter): ?>
                    <input type="hidden" name="status" value="<?php echo htmlspecialchars($status_filter); ?>">
                    <?php endif; ?>
                    <input type="text" name="search" id="orderSearch" 
                           placeholder="Search by order # or customer..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn">
                        <span class="icon-search"></span>
                    </button>
                </form>
                
                <div class="filter-sort">
                    <select class="filter-select" id="statusFilter" 
                            onchange="window.location.href='?status='+this.value+'&search=<?php echo urlencode($search); ?>'">
                        <option value="">All Status</option>
                        <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>⏳ Pending</option>
                        <option value="processing" <?php echo $status_filter == 'processing' ? 'selected' : ''; ?>>🔄 Processing</option>
                        <option value="shipped" <?php echo $status_filter == 'shipped' ? 'selected' : ''; ?>>📦 Shipped</option>
                        <option value="delivered" <?php echo $status_filter == 'delivered' ? 'selected' : ''; ?>>✅ Delivered</option>
                        <option value="completed" <?php echo $status_filter == 'completed' ? 'selected' : ''; ?>>🎉 Completed</option>
                        <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>❌ Cancelled</option>
                    </select>
                </div>
            </div>

            <div class="orders-container">
                <h2 class="orders-title">Order Management</h2>
                
                <div class="table-responsive">
                    <table class="orders-table" id="ordersTable">
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th>Items</th>
                                <th>Earnings</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($orders)): ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <div class="empty-state-icon">📋</div>
                                        <h3>No Orders Found</h3>
                                        <p>
                                            <?php if ($search || $status_filter): ?>
                                                No orders match your search criteria. 
                                                <a href="orders.php" style="color:#305f2a;font-weight:600;">Clear filters</a>
                                            <?php else: ?>
                                                When customers place orders, they will appear here.
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php foreach ($orders as $order): 
                                    $items_summary = get_order_items_summary($order['id']);
                                    $order_num = str_pad($order['id'], 6, '0', STR_PAD_LEFT);
                                ?>
                                <tr>
                                    <td><div class="order-id">#<?php echo $order_num; ?></div></td>
                                                                        <td>
                                        <div class="customer-info">
                                            <div class="customer-name"><?php echo htmlspecialchars($order['customer_name'] ?? 'Unknown'); ?></div>
                                            <div class="customer-location"><?php echo htmlspecialchars($order['customer_location'] ?? 'No location'); ?></div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="order-date"><?php echo date('m/d/Y', strtotime($order['created_at'])); ?></div>
                                    </td>
                                    <td>
                                        <div class="items-list"><?php echo htmlspecialchars($items_summary); ?></div>
                                    </td>
                                    <td>
                                        <div class="earnings"><?php echo format_currency($order['seller_earnings'] ?? $order['total_amount'] ?? 0); ?></div>
                                    </td>
                                    <td>
                                        <div class="status-container">
                                            <span class="status-badge <?php echo get_status_badge_class($order['status']); ?>">
                                                <?php echo ucfirst($order['status']); ?>
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="order-actions">
                                            <a href="?view=<?php echo $order['id']; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>" 
                                               class="action-btn btn-view">
                                                <span class="icon-view"></span> View
                                            </a>
                                            <?php if ($order['status'] == 'pending'): ?>
                                            <a href="?view=<?php echo $order['id']; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>" 
                                               class="action-btn btn-process">
                                                <span class="icon-process"></span> Process
                                            </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?php if ($view_order): ?>
    <div class="view-modal-overlay" id="viewModal">
        <div class="view-modal">
            <div class="view-modal-header">
                <h2>📋 Order Details</h2>
                <a href="?search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>" 
                   class="close-modal-btn" title="Close">✕</a>
            </div>
            <div class="view-modal-content">
                <div class="order-overview">
                    <h1>Track Orders</h1>
                    <p>View and process customer orders.</p>
                    
                    <div class="order-number">
                        <h2>Order # <span><?php echo htmlspecialchars($view_order['order_number']); ?></span></h2>
                    </div>
                </div>
                
                <div class="order-section">
                    <h3 class="section-title">📝 Order Information</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Customer</span>
                            <div class="info-value"><?php echo htmlspecialchars($view_order['customer_name'] ?? 'Unknown'); ?></div>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Email</span>
                            <div class="info-value"><?php echo htmlspecialchars($view_order['customer_email'] ?? 'N/A'); ?></div>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Date Ordered</span>
                            <div class="info-value"><?php echo date('F d, Y h:i A', strtotime($view_order['created_at'])); ?></div>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Order Status</span>
                            <div class="info-value">
                                <span class="status-badge <?php echo get_status_badge_class($view_order['status']); ?>">
                                    <?php echo ucfirst($view_order['status']); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="order-section">
                    <h3 class="section-title">📍 Shipping Address</h3>
                    <div class="address-box">
                        <?php echo nl2br(htmlspecialchars($view_order['shipping_address'] ?? 'No address provided')); ?>
                    </div>
                </div>
                
                <div class="order-section">
                    <h3 class="section-title">🛒 Order Items</h3>
                    <?php if (!empty($view_order['items'])): ?>
                    <div class="table-responsive">
                        <table class="items-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Quantity</th>
                                    <th>Price</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($view_order['items'] as $item): ?>
                                <tr>
                                    <td class="product-name-cell">
                                        <?php echo htmlspecialchars($item['product_name'] ?? 'Unknown Product'); ?>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars($item['quantity']); ?>
                                        <?php echo htmlspecialchars($item['unit'] ?? 'pcs'); ?>
                                    </td>
                                    <td class="price"><?php echo format_currency($item['price'] ?? 0); ?></td>
                                    <td class="total"><?php echo format_currency($item['subtotal'] ?? 0); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="order-summary">
                        <div class="summary-row">
                            <span class="summary-label">Order Subtotal</span>
                            <span class="summary-value"><?php echo format_currency($view_order['total_price'] ?? $view_order['total_amount'] ?? 0); ?></span>
                        </div>
                        <div class="summary-row">
                            <span class="summary-label">Platform Fee (10%)</span>
                            <span class="summary-value">-<?php echo format_currency($view_order['platform_fee'] ?? 0); ?></span>
                        </div>
                        <div class="summary-row">
                            <span class="summary-label">💰 Your Earnings</span>
                            <span class="summary-value" style="color:#305f2a;">
                                <?php 
                                $total = floatval($view_order['total_price'] ?? $view_order['total_amount'] ?? 0);
                                $fee = floatval($view_order['platform_fee'] ?? 0);
                                echo format_currency($total - $fee);
                                ?>
                            </span>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="empty-state" style="padding:30px;">
                        <div class="empty-state-icon">📦</div>
                        <h3>No Items Found</h3>
                        <p>No items found for this order.</p>
                    </div>
                    <?php endif; ?>
                </div>
                
                <?php if ($view_order['status'] != 'cancelled' && $view_order['status'] != 'confirmed'): ?>
                <div class="status-update">
                    <h4 class="status-title">🔄 Update Order Status</h4>
                    <form method="POST" action="" class="status-form" id="statusForm">
                        <input type="hidden" name="order_id" value="<?php echo $view_order['id']; ?>">
                        <select name="status" class="status-select" id="statusSelect">
                            <option value="pending" <?php echo $view_order['status'] == 'pending' ? 'selected' : ''; ?>>⏳ Pending</option>
                            <option value="processing" <?php echo $view_order['status'] == 'processing' ? 'selected' : ''; ?>>🔄 Processing</option>
                            <option value="shipped" <?php echo $view_order['status'] == 'shipped' ? 'selected' : ''; ?>>📦 Shipped</option>
                            <option value="delivered" <?php echo $view_order['status'] == 'delivered' ? 'selected' : ''; ?>>✅ Delivered</option>
                            <option value="confirmed" <?php echo $view_order['status'] == 'confirmed' ? 'selected' : ''; ?>>🎉 Confirmed</option>
                            <option value="cancelled" <?php echo $view_order['status'] == 'cancelled' ? 'selected' : ''; ?>>❌ Cancelled</option>
                        </select>
                        <button type="submit" name="update_status" class="update-btn" id="updateBtn">
                            Update Status
                        </button>
                    </form>
                </div>
                <?php endif; ?>
                
                <div class="action-required">
                    <div class="action-title">📌 Action Required</div>
                    <div class="action-message">
                        <?php 
                        switch($view_order['status']) {
                            case 'pending':
                                echo '⏳ This order is waiting to be processed. Please review the items and update the status when ready to ship.';
                                break;
                            case 'processing':
                                echo '🔄 This order is being processed. Please prepare the items for shipping and update status when shipped.';
                                break;
                            case 'shipped':
                                echo '📦 This order has been shipped. The customer will be notified of the delivery.';
                                break;
                            case 'delivered':
                                echo '✅ This order has been delivered. Waiting for customer confirmation to complete.';
                                break;
                            case 'completed':
                                echo '🎉 This order has been completed successfully. Thank you for your service!';
                                break;
                            case 'cancelled':
                                echo '❌ This order has been cancelled. No further action required.';
                                break;
                            default:
                                echo 'Please update the order status to proceed.';
                        }
                        ?>
                    </div>
                </div>
                
                <div class="modal-actions">
                    <button onclick="window.print()" class="modal-btn btn-print">
                        🖨️ Print Order
                    </button>
                    <a href="?search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>" 
                       class="modal-btn btn-back">
                        ← Back to Orders
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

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

            // =============================================
            // AUTO-HIDE MESSAGES
            // =============================================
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

            // =============================================
            // RESPONSIVE TABLE SCROLL INDICATOR
            // =============================================
            const tableContainer = document.querySelector('.table-responsive');
            if (tableContainer) {
                if (tableContainer.scrollWidth > tableContainer.clientWidth) {
                    tableContainer.style.position = 'relative';
                    const indicator = document.createElement('div');
                    indicator.style.cssText = 'position:absolute;right:0;top:0;bottom:0;width:30px;background:linear-gradient(to right,transparent,rgba(0,0,0,0.05));pointer-events:none;';
                    tableContainer.appendChild(indicator);
                    
                    tableContainer.addEventListener('scroll', function() {
                        if (this.scrollLeft + this.clientWidth >= this.scrollWidth - 5) {
                            indicator.style.display = 'none';
                        } else {
                            indicator.style.display = 'block';
                        }
                    });
                }
            }
        });

        // =============================================
        // LOGOUT HANDLER
        // =============================================
        document.getElementById('logoutBtn')?.addEventListener('click', function(e) {
            e.preventDefault();
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = '../Auth/logout.php';
            }
        });

        // =============================================
        // STATUS UPDATE CONFIRMATION
        // =============================================
        const statusForm = document.getElementById('statusForm');
        if (statusForm) {
            statusForm.addEventListener('submit', function(e) {
                const newStatus = document.getElementById('statusSelect').value;
                const currentStatus = '<?php echo $view_order['status'] ?? ''; ?>';
                
                if (newStatus === currentStatus) {
                    e.preventDefault();
                    alert('Please select a different status to update.');
                    return;
                }
                
                if (newStatus === 'cancelled') {
                    if (!confirm('⚠️ Are you sure you want to cancel this order? This action cannot be undone.')) {
                        e.preventDefault();
                        return;
                    }
                }
                
                if (newStatus === 'completed') {
                    if (!confirm('✅ Mark this order as completed? The customer will be notified.')) {
                        e.preventDefault();
                        return;
                    }
                }
                
                // Show loading
                const btn = document.getElementById('updateBtn');
                btn.disabled = true;
                btn.innerHTML = '⏳ Updating...';
            });
        }

        // =============================================
        // CLOSE MODAL WITH ESCAPE KEY
        // =============================================
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('viewModal');
                if (modal && modal.style.display !== 'none') {
                    window.location.href = '?search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>';
                }
            }
        });

        // =============================================
        // CLOSE MODAL ON OVERLAY CLICK
        // =============================================
        const modalOverlay = document.getElementById('viewModal');
        if (modalOverlay) {
            modalOverlay.addEventListener('click', function(e) {
                if (e.target === this) {
                    window.location.href = '?search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>';
                }
            });
        }

        // =============================================
        // SEARCH DEBOUNCE
        // =============================================
        const searchInput = document.getElementById('orderSearch');
        if (searchInput) {
            let searchTimeout;
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    this.closest('form').submit();
                }, 800);
            });
        }

        // =============================================
        // TABLE ROW CLICK TO VIEW
        // =============================================
        document.querySelectorAll('.orders-table tbody tr').forEach(row => {
            row.style.cursor = 'pointer';
            row.addEventListener('click', function(e) {
                // Don't trigger if clicking on action buttons
                if (e.target.closest('.order-actions') || e.target.closest('.action-btn')) return;
                                // Get view link from the row
                const viewBtn = this.querySelector('.btn-view');
                if (viewBtn) {
                    window.location.href = viewBtn.getAttribute('href');
                }
            });
        });

        // =============================================
        // HIGHLIGHT CURRENT STATUS IN TABLE
        // =============================================
        document.querySelectorAll('.status-badge').forEach(badge => {
            badge.addEventListener('mouseenter', function() {
                this.style.transform = 'scale(1.1)';
                this.style.transition = 'transform 0.2s ease';
            });
            badge.addEventListener('mouseleave', function() {
                this.style.transform = 'scale(1)';
            });
        });

        // =============================================
        // STATUS SELECT VISUAL FEEDBACK
        // =============================================
        const statusSelect = document.getElementById('statusSelect');
        if (statusSelect) {
            statusSelect.addEventListener('change', function() {
                const colors = {
                    'pending': '#FF9800',
                    'processing': '#2196F3',
                    'shipped': '#9C27B0',
                    'delivered': '#4CAF50',
                    'completed': '#2E7D32',
                    'cancelled': '#F44336'
                };
                this.style.borderColor = colors[this.value] || '#FF9800';
                this.style.color = colors[this.value] || '#2d501f';
            });
        }

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Ctrl+F to focus search
            if (e.ctrlKey && e.key === 'f') {
                e.preventDefault();
                const search = document.getElementById('orderSearch');
                if (search) search.focus();
            }
        });

        // =============================================
        // PRINT ORDER FUNCTION
        // =============================================
        function printOrder() {
            window.print();
        }
    </script>
</body>
</html>