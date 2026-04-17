<?php
// =============================================
// AGRILINK - TRACK ORDER PAGE (FIXED)
// File: /UserPage/TrackOrder.php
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
if (!function_exists('track_get_user')) {
    function track_get_user($user_id) {
        return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
    }
}

// Detect orders table
if (!function_exists('track_detect_orders')) {
    function track_detect_orders() {
        $tables = [
            ['table' => 'orders', 'user_col' => 'user_id'],
            ['table' => 'orders', 'user_col' => 'buyer_id'],
            ['table' => 'user_orders', 'user_col' => 'user_id'],
        ];
        foreach ($tables as $t) {
            try {
                db_select("SELECT 1 FROM {$t['table']} LIMIT 1", []);
                try {
                    db_select("SELECT {$t['user_col']} FROM {$t['table']} LIMIT 1", []);
                    return $t;
                } catch (Exception $e) { continue; }
            } catch (Exception $e) { continue; }
        }
        return ['table' => 'orders', 'user_col' => 'user_id'];
    }
}

// Detect order items table
if (!function_exists('track_detect_items')) {
    function track_detect_items() {
        $tables = ['order_items', 'order_details', 'order_products'];
        foreach ($tables as $t) {
            try {
                db_select("SELECT 1 FROM $t LIMIT 1", []);
                return $t;
            } catch (Exception $e) { continue; }
        }
        return 'order_items';
    }
}

// Get cart count
if (!function_exists('track_get_cart_count')) {
    function track_get_cart_count($user_id) {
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

// Detect orders table - HARDCODED to match DB
if (!function_exists('track_detect_orders')) {
    function track_detect_orders() {
        return ['table' => 'orders', 'user_col' => 'buyer_id'];
    }
}

// Detect order items table - HARDCODED to match DB
if (!function_exists('track_detect_items')) {
    function track_detect_items() {
        return 'order_items';
    }
}

// Get cart count - HARDCODED to match DB
if (!function_exists('track_get_cart_count')) {
    function track_get_cart_count($user_id) {
        try {
            $result = db_select_one("SELECT COALESCE(SUM(quantity), 0) as total FROM cart WHERE user_id = ?", [$user_id]);
            if ($result !== null) return intval($result['total'] ?? 0);
        } catch (Exception $e) {}
        return 0;
    }
}

// Get order by order number
if (!function_exists('track_get_order')) {
    function track_get_order($user_id, $order_number) {
        try {
            // Exact match
            $sql = "SELECT * FROM orders WHERE buyer_id = ? AND order_number = ?";
            $result = db_select_one($sql, [$user_id, $order_number]);
            if ($result) return $result;

            // Fallback: LIKE search
            $sql2 = "SELECT * FROM orders WHERE buyer_id = ? AND order_number LIKE ?";
            $result2 = db_select_one($sql2, [$user_id, '%' . $order_number . '%']);
            if ($result2) return $result2;
        } catch (Exception $e) {}

        return null;
    }
}

// Get order items
if (!function_exists('track_get_order_items')) {
    function track_get_order_items($order_id) {
        try {
            // Removed broken seller_id join and aliased price/total to match JS
            $sql = "SELECT oi.*, 
                           oi.unit_price as price, 
                           oi.total_price as total,
                           p.image, 
                           p.unit
                    FROM order_items oi
                    LEFT JOIN products p ON oi.product_id = p.id
                    WHERE oi.order_id = ?
                    ORDER BY oi.id ASC";
            $result = db_select($sql, [$order_id]);
            if ($result !== null) return $result ?: [];
        } catch (Exception $e) {}

        return [];
    }
}

// Get all trackable orders (not delivered/cancelled)
if (!function_exists('track_get_active_orders')) {
    function track_get_active_orders($user_id) {
        try {
            // Using correct buyer_id column
            $sql = "SELECT * FROM orders WHERE buyer_id = ? AND status NOT IN ('cancelled', 'delivered') ORDER BY created_at DESC";
            $result = db_select($sql, [$user_id]);
            if ($result !== null) return $result ?: [];
        } catch (Exception $e) {}

        return [];
    }
}

// Get all trackable orders (not delivered/cancelled)
if (!function_exists('track_get_active_orders')) {
    function track_get_active_orders($user_id) {
        $orders_info = track_detect_orders();
        $ot = $orders_info['table'];
        $uc = $orders_info['user_col'];

        try {
            $sql = "SELECT * FROM $ot WHERE $uc = ? AND status NOT IN ('cancelled') ORDER BY created_at DESC";
            $result = db_select($sql, [$user_id]);
            if ($result !== null) return $result ?: [];
        } catch (Exception $e) {}

        try {
            $sql = "SELECT * FROM $ot WHERE $uc = ? ORDER BY id DESC LIMIT 20";
            $result = db_select($sql, [$user_id]);
            if ($result !== null) return $result ?: [];
        } catch (Exception $e) {}

        return [];
    }
}

// Get order tracking history
if (!function_exists('track_get_history')) {
    function track_get_history($order) {
        $history = [];
        $status = strtolower($order['status'] ?? 'pending');
        $created = $order['created_at'] ?? date('Y-m-d H:i:s');
        $updated = $order['updated_at'] ?? $created;

        // Build tracking history based on status
        $history[] = [
            'date' => date('M d, Y', strtotime($created)),
            'time' => date('h:i A', strtotime($created)),
            'status' => 'Order Placed',
            'description' => 'Your order has been placed successfully.',
            'location' => 'Online',
            'status_class' => 'status-confirmed',
            'icon' => '📋'
        ];

        if (in_array($status, ['processing', 'shipped', 'out_for_delivery', 'delivered'])) {
            $process_time = date('Y-m-d H:i:s', strtotime($created . ' +2 hours'));
            $history[] = [
                'date' => date('M d, Y', strtotime($process_time)),
                'time' => date('h:i A', strtotime($process_time)),
                'status' => 'Processing',
                'description' => 'Seller is preparing your order.',
                'location' => 'Seller\'s Farm',
                'status_class' => 'status-processing',
                'icon' => '🔄'
            ];
        }

        if (in_array($status, ['shipped', 'out_for_delivery', 'delivered'])) {
            $ship_time = date('Y-m-d H:i:s', strtotime($created . ' +1 day'));
            $history[] = [
                'date' => date('M d, Y', strtotime($ship_time)),
                'time' => date('h:i A', strtotime($ship_time)),
                'status' => 'Shipped',
                'description' => 'Your order has been shipped.',
                'location' => 'Buenavista Distribution Center',
                'status_class' => 'status-shipped',
                'icon' => '📦'
            ];
        }

        if (in_array($status, ['out_for_delivery', 'delivered'])) {
            $out_time = date('Y-m-d H:i:s', strtotime($created . ' +2 days'));
            $history[] = [
                'date' => date('M d, Y', strtotime($out_time)),
                'time' => date('h:i A', strtotime($out_time)),
                'status' => 'Out for Delivery',
                'description' => 'Your order is out for delivery.',
                'location' => 'Local Delivery',
                'status_class' => 'status-shipped',
                'icon' => '🚚'
            ];
        }

        if ($status === 'delivered') {
            $deliver_time = $updated;
            $history[] = [
                'date' => date('M d, Y', strtotime($deliver_time)),
                'time' => date('h:i A', strtotime($deliver_time)),
                'status' => 'Delivered',
                'description' => 'Your order has been delivered successfully!',
                'location' => 'Customer Address',
                'status_class' => 'status-confirmed',
                'icon' => '✅'
            ];
        }

        if ($status === 'cancelled') {
            $history[] = [
                'date' => date('M d, Y', strtotime($updated)),
                'time' => date('h:i A', strtotime($updated)),
                'status' => 'Cancelled',
                'description' => 'This order has been cancelled.',
                'location' => '-',
                'status_class' => 'status-cancelled',
                'icon' => '❌'
            ];
        }

        return $history;
    }
}

// Get progress percentage
if (!function_exists('track_get_progress')) {
    function track_get_progress($status) {
        $map = [
            'pending' => 0,
            'processing' => 25,
            'shipped' => 50,
            'out_for_delivery' => 75,
            'delivered' => 100,
            'cancelled' => 0,
        ];
        return $map[strtolower($status)] ?? 0;
    }
}

// Get estimated delivery
if (!function_exists('track_get_estimated_delivery')) {
    function track_get_estimated_delivery($order) {
        $created = $order['created_at'] ?? date('Y-m-d');
        $estimated = date('M d, Y', strtotime($created . ' +3 days'));
        return $estimated;
    }
}

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => ''];

    switch ($_POST['action']) {
        case 'track_order':
            $order_number = trim($_POST['order_number'] ?? '');

            if (empty($order_number)) {
                $response['message'] = 'Please enter an order number.';
                break;
            }

            $order = track_get_order($user_id, $order_number);

            if ($order) {
                $order_id = intval($order['id']);
                $items = track_get_order_items($order_id);
                $history = track_get_history($order);
                $progress = track_get_progress($order['status'] ?? 'pending');
                $estimated = track_get_estimated_delivery($order);

                $response['success'] = true;
                $response['order'] = [
                    'id' => $order_id,
                    'order_number' => $order['order_number'] ?? 'ORD-' . $order_id,
                    'status' => $order['status'] ?? 'pending',
                    'total_amount' => floatval($order['total_amount'] ?? 0),
                    'payment_method' => $order['payment_method'] ?? 'Cash on Delivery',
                    'shipping_address' => $order['shipping_address'] ?? 'N/A',
                    'created_at' => $order['created_at'] ?? '',
                    'updated_at' => $order['updated_at'] ?? '',
                    'estimated_delivery' => $estimated,
                    'progress' => $progress,
                ];
                $response['items'] = $items;
                $response['history'] = $history;
            } else {
                $response['message'] = 'Order not found. Please check your order number.';
            }
            break;

        case 'get_active_orders':
            $orders = track_get_active_orders($user_id);
            $response['success'] = true;
            $response['orders'] = $orders;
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
$user_info = track_get_user($user_id);
$active_orders = track_get_active_orders($user_id);
$cart_count = track_get_cart_count($user_id);

// Display name
$display_name = 'Customer';
if (!empty($user_info['full_name'])) {
    $name_parts = explode(' ', $user_info['full_name']);
    $display_name = $name_parts[0];
}

// Check if order number passed via URL
$url_order = $_GET['order'] ?? '';

// Pre-load order if passed via URL
$preloaded_order = null;
$preloaded_items = [];
$preloaded_history = [];
if (!empty($url_order)) {
    $preloaded_order = track_get_order($user_id, $url_order);
    if ($preloaded_order) {
        $preloaded_items = track_get_order_items(intval($preloaded_order['id']));
        $preloaded_history = track_get_history($preloaded_order);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Track My Order</title>
    <style>
        * {
            margin: 0; padding: 0; box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        body {
            min-height: 100vh; background: linear-gradient(135deg, #f9fff7 0%, #ffffff 100%);
            color: #333; padding-top: 70px;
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

        /* Main Container */
        .container { max-width: 1000px; margin: 30px auto; padding: 0 20px; }

        /* Page Header */
        .page-header { text-align: center; margin-bottom: 30px; }
        .page-title { color: #2d501f; font-size: 32px; font-weight: 700; margin-bottom: 8px; }
        .page-subtitle { color: #666; font-size: 16px; }

        /* Search Form */
        .search-form {
            background: white; padding: 30px; border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08); margin-bottom: 30px;
            border: 2px solid transparent; transition: all 0.3s;
        }
        .search-form:hover { border-color: #e8f0e6; }
        .search-title {
            color: #2d501f; font-size: 20px; font-weight: 600;
            margin-bottom: 20px; display: flex; align-items: center; gap: 10px;
        }
        .search-row {
            display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap;
        }
        .search-group { flex: 1; min-width: 200px; }
        .search-group label {
            display: block; margin-bottom: 6px; font-weight: 600;
            color: #2d501f; font-size: 14px;
        }
        .search-group input {
            width: 100%; padding: 12px 15px; border: 2px solid #ddd;
            border-radius: 8px; font-size: 15px; transition: border-color 0.3s;
        }
        .search-group input:focus { outline: none; border-color: #305f2a; }
        .track-search-btn {
            background: #305f2a; color: white; border: none;
            padding: 12px 30px; border-radius: 8px; font-size: 16px;
            font-weight: 600; cursor: pointer; transition: all 0.3s;
            white-space: nowrap; display: flex; align-items: center; gap: 8px;
        }
        .track-search-btn:hover { background: #2d501f; transform: translateY(-2px); }

        /* Quick Select Orders */
        .quick-orders {
            margin-top: 20px; padding-top: 20px; border-top: 1px solid #f0f0f0;
        }
        .quick-orders-title {
            font-size: 14px; color: #888; margin-bottom: 10px; font-weight: 600;
        }
        .quick-order-list { display: flex; gap: 10px; flex-wrap: wrap; }
        .quick-order-btn {
            padding: 8px 16px; border: 2px solid #e0e0e0; border-radius: 8px;
            background: white; cursor: pointer; transition: all 0.3s;
            font-size: 13px; display: flex; align-items: center; gap: 6px;
        }
        .quick-order-btn:hover { border-color: #305f2a; background: #f8faf7; }
        .quick-order-number { font-weight: 700; color: #2d501f; }
        .quick-order-status {
            padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 600;
        }
        .qs-pending { background: #fff3cd; color: #856404; }
        .qs-processing { background: #cce5ff; color: #004085; }
        .qs-shipped { background: #d4edda; color: #155724; }
        .qs-delivered { background: #d1ecf1; color: #0c5460; }
        .qs-cancelled { background: #f8d7da; color: #721c24; }

        /* Tracking Card */
        .tracking-card {
            background: white; border-radius: 15px; overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08); margin-bottom: 30px;
            animation: fadeIn 0.4s ease;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(15px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .tracking-header {
            background: #305f2a; color: white; padding: 25px 30px;
        }
        .tracking-header h2 { font-size: 22px; margin-bottom: 5px; }
        .tracking-header p { opacity: 0.9; font-size: 14px; }
        .order-info {
            display: flex; justify-content: space-between; flex-wrap: wrap;
            gap: 15px; margin-top: 20px; padding-top: 20px;
            border-top: 1px solid rgba(255,255,255,0.2);
        }
        .info-item { flex: 1; min-width: 150px; }
        .info-label { font-size: 13px; opacity: 0.8; margin-bottom: 3px; }
        .info-value { font-size: 16px; font-weight: 600; }

        /* Tracking Content */
        .tracking-content { padding: 30px; }

        /* Progress Steps */
        .progress-container { margin: 30px 0; }
        .progress-steps {
            display: flex; justify-content: space-between;
            position: relative; padding: 0 10px;
        }
        .progress-steps::before {
            content: ''; position: absolute; top: 22px;
            left: 50px; right: 50px; height: 4px;
            background: #e0e0e0; z-index: 1;
        }
        .progress-bar-fill {
            position: absolute; top: 22px; left: 50px;
            height: 4px; background: #305f2a; z-index: 2;
            transition: width 0.8s ease;
        }
        .step {
            display: flex; flex-direction: column; align-items: center;
            position: relative; z-index: 3; flex: 1;
        }
        .step-circle {
            width: 44px; height: 44px; border-radius: 50%;
            background: #e0e0e0; display: flex;
            align-items: center; justify-content: center;
            font-size: 18px; color: #888; margin-bottom: 10px;
            transition: all 0.5s ease; border: 3px solid white;
        }
        .step.active .step-circle {
            background: #305f2a; color: white;
            box-shadow: 0 0 0 4px rgba(48,95,42,0.2);
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { box-shadow: 0 0 0 4px rgba(48,95,42,0.2); }
            50% { box-shadow: 0 0 0 8px rgba(48,95,42,0.1); }
        }
        .step.completed .step-circle { background: #4CAF50; color: white; }
        .step-label {
            font-size: 13px; font-weight: 600; color: #888; text-align: center;
        }
        .step.active .step-label { color: #305f2a; }
        .step.completed .step-label { color: #4CAF50; }
        .step-time {
            font-size: 11px; color: #aaa; margin-top: 3px; text-align: center;
        }

        /* Order Items Section */
        .order-items-section { margin-top: 30px; }
        .section-title {
            color: #2d501f; font-size: 18px; font-weight: 600;
            margin-bottom: 15px; padding-bottom: 10px;
            border-bottom: 2px solid #e8f0e6;
            display: flex; align-items: center; gap: 8px;
        }
        .order-item {
            display: flex; align-items: center; gap: 12px;
            padding: 12px 0; border-bottom: 1px solid #f0f0f0;
        }
        .order-item:last-child { border-bottom: none; }
        .order-item-img {
            width: 50px; height: 50px; border-radius: 8px;
            background: #f8faf7; display: flex;
            align-items: center; justify-content: center;
            font-size: 24px; flex-shrink: 0;
        }
        .order-item-info { flex: 1; }
        .order-item-name { font-weight: 600; font-size: 14px; color: #333; }
        .order-item-qty { font-size: 13px; color: #888; }
        .order-item-price { font-weight: 700; color: #305f2a; font-size: 15px; }

        /* Updates Timeline */
        .updates-section { margin-top: 30px; }
        .timeline { position: relative; padding-left: 30px; }
        .timeline::before {
            content: ''; position: absolute; left: 12px; top: 0;
            bottom: 0; width: 3px; background: #e0e0e0;
        }
        .timeline-item {
            position: relative; padding: 15px 0 15px 25px;
            border-bottom: none;
        }
        .timeline-dot {
            position: absolute; left: -24px; top: 18px;
            width: 14px; height: 14px; border-radius: 50%;
            background: #e0e0e0; border: 3px solid white;
            z-index: 1;
        }
        .timeline-item.active .timeline-dot {
            background: #305f2a;
            box-shadow: 0 0 0 4px rgba(48,95,42,0.2);
        }
        .timeline-item.completed .timeline-dot { background: #4CAF50; }
        .timeline-header {
            display: flex; justify-content: space-between;
            align-items: center; margin-bottom: 5px;
        }
        .timeline-status { font-weight: 700; color: #333; font-size: 15px; }
        .timeline-date { color: #888; font-size: 13px; }
        .timeline-desc { color: #666; font-size: 14px; }
        .timeline-location { color: #888; font-size: 13px; margin-top: 3px; }

        /* Summary */
        .order-summary-section { margin-top: 25px; }
        .summary-card {
            background: #f8faf7; border-radius: 10px; padding: 20px;
        }
        .summary-row {
            display: flex; justify-content: space-between;
            padding: 8px 0; font-size: 14px; color: #555;
        }
        .summary-total {
            display: flex; justify-content: space-between;
            padding: 12px 0; border-top: 2px solid #305f2a;
            margin-top: 8px; font-weight: 700; font-size: 18px; color: #2d501f;
        }

        /* No Results */
        .no-results {
            text-align: center; padding: 50px 20px;
            background: white; border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
        }
        .no-results .icon { font-size: 60px; margin-bottom: 15px; }
        .no-results h2 { color: #2d501f; font-size: 22px; margin-bottom: 10px; }
        .no-results p { color: #666; font-size: 15px; margin-bottom: 20px; }
        .no-results .retry-btn {
            padding: 12px 30px; background: #305f2a; color: white;
            border: none; border-radius: 8px; font-size: 16px;
            font-weight: 600; cursor: pointer; transition: all 0.3s;
        }
        .no-results .retry-btn:hover { background: #2d501f; }

        /* Actions */
        .tracking-actions {
            display: flex; gap: 12px; margin-top: 25px;
            padding-top: 20px; border-top: 1px solid #e8f0e6;
            flex-wrap: wrap;
        }
                .action-btn {
            padding: 10px 20px; border-radius: 8px; font-size: 14px;
            font-weight: 600; cursor: pointer; transition: all 0.3s;
            text-decoration: none; display: inline-flex;
            align-items: center; gap: 6px; border: none;
        }
        .action-btn-primary { background: #305f2a; color: white; }
        .action-btn-primary:hover { background: #2d501f; transform: translateY(-2px); }
        .action-btn-secondary {
            background: white; color: #305f2a; border: 2px solid #305f2a;
        }
        .action-btn-secondary:hover { background: #f8faf7; transform: translateY(-2px); }

        /* Loading */
        .loading {
            text-align: center; padding: 40px;
            background: white; border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
        }
        .spinner {
            width: 40px; height: 40px; border: 4px solid #e0e0e0;
            border-top: 4px solid #305f2a; border-radius: 50%;
            animation: spin 1s linear infinite; margin: 0 auto 15px;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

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
        .footer-contact h4 { font-size: 18px; margin-bottom: 20px; color: white; }
        .contact-info { color: rgba(255,255,255,0.8); line-height: 1.6; }
        .contact-item { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 15px; }
        .contact-item .c-icon { font-size: 18px; min-width: 24px; }
        .footer-bottom {
            text-align: center; margin-top: 40px; padding-top: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
            color: rgba(255,255,255,0.7); font-size: 14px;
        }

        /* ========================================= */
        /* RESPONSIVE MOBILE CSS FIXES START HERE    */
        /* ========================================= */
        @media (max-width: 1024px) {
            .container { padding: 0 20px; }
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
            .container { padding: 0 15px; margin: 15px auto; }
            
            /* Search form */
            .search-row { flex-direction: column; }
            .search-group { width: 100%; }
            .track-search-btn { width: 100%; justify-content: center; }
            
            /* Progress steps vertical layout */
            .progress-steps { flex-direction: column; align-items: flex-start; gap: 25px; }
            .progress-steps::before { display: none; }
            .progress-bar-fill { display: none; }
            .step { flex-direction: row; width: 100%; gap: 12px; }
            .step-circle { margin-bottom: 0; flex-shrink: 0; }
            .step-label { text-align: left; }
            
            /* Order Info */
            .order-info { flex-direction: column; gap: 10px; }
            .info-item { width: 100%; }
            
            /* Actions */
            .tracking-actions { flex-direction: column; }
            .action-btn { width: 100%; justify-content: center; }
        }

        @media (max-width: 480px) {
            body { padding-top: 210px; }
            .logo-left { flex-direction: column; gap: 10px; align-items: center; }
            .nav-menu { margin-left: 0; }
            .logo-right { justify-content: center; }
            
            .tracking-header { padding: 20px; }
            .tracking-content { padding: 20px; }
            
            /* Quick orders */
            .quick-order-list { justify-content: center; }
            .quick-order-btn { width: 100%; justify-content: center; }
            
            /* Order item details */
            .order-item { flex-direction: column; align-items: flex-start; }
            .order-item-price { margin-top: 5px; }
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
            <form method="GET" action="TrackOrder.php" class="search-box">
                <input type="text" name="order_number" id="searchInput" 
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

    <div class="top-nav" style="display: none;"></div>

    <div class="container">
        <div class="page-header">
            <h1 class="page-title">📦 Track My Order</h1>
            <p class="page-subtitle">Enter your order number to track delivery status</p>
        </div>

        <div class="search-form" id="searchForm">
            <h2 class="search-title">🔍 Find Your Order</h2>
            <div class="search-row">
                <div class="search-group">
                    <label for="searchOrderNumber">Order Number</label>
                    <input type="text" id="searchOrderNumber"
                           placeholder="e.g. AG-20250101-ABC123"
                           value="<?php echo htmlspecialchars($url_order); ?>">
                </div>
                <button class="track-search-btn" id="searchBtn" onclick="searchOrder()">
                    🔍 Track Order
                </button>
            </div>

            <?php if (!empty($active_orders)): ?>
            <div class="quick-orders">
                <div class="quick-orders-title">📋 Your Recent Orders (click to track)</div>
                <div class="quick-order-list">
                    <?php foreach (array_slice($active_orders, 0, 6) as $ao):
                        $ao_number = htmlspecialchars($ao['order_number'] ?? 'ORD-' . $ao['id']);
                        $ao_status = strtolower($ao['status'] ?? 'pending');
                        $ao_status_label = ucfirst($ao_status);
                    ?>
                    <button class="quick-order-btn" onclick="quickTrack('<?php echo addslashes($ao_number); ?>')">
                        <span class="quick-order-number"><?php echo $ao_number; ?></span>
                        <span class="quick-order-status qs-<?php echo $ao_status; ?>"><?php echo $ao_status_label; ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="loading" id="loadingState" style="display:none;">
            <div class="spinner"></div>
            <p style="color:#666;">Tracking your order...</p>
        </div>

        <div id="trackingResults" style="display:none;">
            <div class="tracking-card">
                <div class="tracking-header">
                    <h2 id="trackOrderNumber">Order Tracking</h2>
                    <p id="trackOrderDate">-</p>
                    <div class="order-info">
                        <div class="info-item">
                            <div class="info-label">Status</div>
                            <div class="info-value" id="trackStatus">-</div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Payment Method</div>
                            <div class="info-value" id="trackPayment">-</div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Estimated Delivery</div>
                            <div class="info-value" id="trackEstimated">-</div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Total Amount</div>
                            <div class="info-value" id="trackTotal">-</div>
                        </div>
                    </div>
                </div>

                <div class="tracking-content">
                    <div class="progress-container">
                        <h3 class="section-title">📍 Delivery Progress</h3>
                        <div class="progress-steps" id="progressSteps">
                            <div class="progress-bar-fill" id="progressBarFill" style="width:0%;"></div>

                            <div class="step" id="step-pending">
                                <div class="step-circle">📋</div>
                                <div>
                                    <div class="step-label">Order Placed</div>
                                    <div class="step-time" id="step-pending-time"></div>
                                </div>
                            </div>
                            <div class="step" id="step-processing">
                                <div class="step-circle">🔄</div>
                                <div>
                                    <div class="step-label">Processing</div>
                                    <div class="step-time" id="step-processing-time"></div>
                                </div>
                            </div>
                            <div class="step" id="step-shipped">
                                <div class="step-circle">📦</div>
                                <div>
                                    <div class="step-label">Shipped</div>
                                    <div class="step-time" id="step-shipped-time"></div>
                                </div>
                            </div>
                            <div class="step" id="step-delivered">
                                <div class="step-circle">✅</div>
                                <div>
                                    <div class="step-label">Delivered</div>
                                    <div class="step-time" id="step-delivered-time"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="order-items-section">
                        <h3 class="section-title">📍 Shipping Address</h3>
                        <p id="trackAddress" style="color:#555;line-height:1.6;white-space:pre-line;">-</p>
                    </div>

                    <div class="order-items-section">
                        <h3 class="section-title">📦 Order Items</h3>
                        <div id="trackItems">
                            <p style="color:#888;">Loading items...</p>
                        </div>
                    </div>

                    <div class="updates-section">
                        <h3 class="section-title">📜 Tracking History</h3>
                        <div class="timeline" id="trackTimeline">
                            <p style="color:#888;">Loading history...</p>
                        </div>
                    </div>

                    <div class="order-summary-section">
                        <h3 class="section-title">💰 Order Summary</h3>
                        <div class="summary-card" id="trackSummary">
                            <p style="color:#888;">Loading...</p>
                        </div>
                    </div>

                    <div class="tracking-actions" id="trackActions">
                        <a href="MyOrder.php" class="action-btn action-btn-primary">📋 View All Orders</a>
                        <a href="User_platform.php" class="action-btn action-btn-secondary">🛍️ Continue Shopping</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="no-results" id="noResults" style="display:none;">
            <div class="icon">🔍</div>
            <h2>Order Not Found</h2>
            <p>We couldn't find an order with that number. Please check and try again.</p>
            <button class="retry-btn" onclick="resetSearch()">🔄 Try Again</button>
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
        // SEARCH ORDER
        // =============================================
        async function searchOrder() {
            const orderNumber = document.getElementById('searchOrderNumber').value.trim();

            if (!orderNumber) {
                showToast('⚠️ Please enter an order number', 'warning');
                document.getElementById('searchOrderNumber').focus();
                return;
            }

            // Show loading, hide results
            document.getElementById('loadingState').style.display = 'block';
            document.getElementById('trackingResults').style.display = 'none';
            document.getElementById('noResults').style.display = 'none';

            // Disable search button
            const btn = document.getElementById('searchBtn');
            btn.disabled = true;
            btn.innerHTML = '⏳ Tracking...';

            try {
                const response = await fetch('TrackOrder.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=track_order&order_number=${encodeURIComponent(orderNumber)}`
                });

                const data = await response.json();

                // Hide loading
                document.getElementById('loadingState').style.display = 'none';

                if (data.success && data.order) {
                    displayTracking(data.order, data.items || [], data.history || []);
                    document.getElementById('trackingResults').style.display = 'block';
                    document.getElementById('trackingResults').scrollIntoView({ behavior: 'smooth' });
                    showToast('✅ Order found!');
                } else {
                    document.getElementById('noResults').style.display = 'block';
                    document.getElementById('noResults').scrollIntoView({ behavior: 'smooth' });
                    showToast('❌ ' + (data.message || 'Order not found'), 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                document.getElementById('loadingState').style.display = 'none';
                document.getElementById('noResults').style.display = 'block';
                showToast('❌ Error tracking order. Please try again.', 'error');
            }

            // Re-enable search button
            btn.disabled = false;
            btn.innerHTML = '🔍 Track Order';
        }

        // =============================================
        // QUICK TRACK
        // =============================================
        function quickTrack(orderNumber) {
            document.getElementById('searchOrderNumber').value = orderNumber;
            searchOrder();
        }

        // =============================================
        // DISPLAY TRACKING
        // =============================================
        function displayTracking(order, items, history) {
            // Order header info
            document.getElementById('trackOrderNumber').textContent = '📦 ' + (order.order_number || 'N/A');

            const createdDate = order.created_at ? new Date(order.created_at) : new Date();
            document.getElementById('trackOrderDate').textContent = 'Placed on ' + formatDate(createdDate);

            // Order info
            const status = (order.status || 'pending').toLowerCase();
            const statusLabel = status.charAt(0).toUpperCase() + status.slice(1);
            document.getElementById('trackStatus').innerHTML = `<span style="color:${getStatusColor(status)};font-weight:700;">${getStatusEmoji(status)} ${statusLabel}</span>`;
            document.getElementById('trackPayment').textContent = order.payment_method || 'Cash on Delivery';
            document.getElementById('trackEstimated').textContent = order.estimated_delivery || 'N/A';
            document.getElementById('trackTotal').textContent = formatPrice(order.total_amount);

            // Shipping address
            document.getElementById('trackAddress').textContent = order.shipping_address || 'Not specified';

            // Progress steps
            updateProgressSteps(status, order.progress || 0);

            // Order items
            displayOrderItems(items, order.total_amount);

            // Timeline
            displayTimeline(history, status);

            // Order summary
            displaySummary(items, order.total_amount);

            // Update actions based on status
            updateActions(order);
        }

        // =============================================
        // UPDATE PROGRESS STEPS
        // =============================================
        function updateProgressSteps(status, progress) {
            const steps = ['pending', 'processing', 'shipped', 'delivered'];
            const currentIndex = steps.indexOf(status);

            // Reset all steps
            steps.forEach(s => {
                const stepEl = document.getElementById('step-' + s);
                if (stepEl) {
                    stepEl.classList.remove('active', 'completed');
                }
            });

            // Set completed and active
            steps.forEach((s, index) => {
                const stepEl = document.getElementById('step-' + s);
                if (!stepEl) return;

                if (index < currentIndex) {
                    stepEl.classList.add('completed');
                } else if (index === currentIndex) {
                    stepEl.classList.add('active');
                }
            });

            // Update progress bar
            const progressBar = document.getElementById('progressBarFill');
            if (progressBar) {
                const progressWidth = Math.min(progress, 100);
                setTimeout(() => {
                    progressBar.style.width = progressWidth + '%';
                }, 300);
            }
        }

        // =============================================
        // DISPLAY ORDER ITEMS
        // =============================================
        function displayOrderItems(items, totalAmount) {
            const container = document.getElementById('trackItems');
            if (!container) return;

            if (!items || items.length === 0) {
                container.innerHTML = '<p style="color:#888;padding:10px 0;">No item details available.</p>';
                return;
            }

            let html = '';
            items.forEach(item => {
                const name = item.product_name || item.name || 'Unknown';
                const qty = parseInt(item.quantity) || 1;
                const price = parseFloat(item.price) || 0;
                const total = parseFloat(item.total) || (price * qty);
                const emoji = getItemEmoji(item);

                html += `
                    <div class="order-item">
                        <div class="order-item-img">${emoji}</div>
                        <div class="order-item-info">
                            <div class="order-item-name">${escapeHtml(name)}</div>
                            <div class="order-item-qty">${qty} × ${formatPrice(price)}</div>
                        </div>
                        <div class="order-item-price">${formatPrice(total)}</div>
                    </div>
                `;
            });

            container.innerHTML = html;
        }

        // =============================================
        // DISPLAY TIMELINE
        // =============================================
        function displayTimeline(history, currentStatus) {
            const container = document.getElementById('trackTimeline');
            if (!container) return;

            if (!history || history.length === 0) {
                container.innerHTML = '<p style="color:#888;">No tracking updates available yet.</p>';
                return;
            }

            let html = '';
            history.forEach((entry, index) => {
                const isLatest = index === history.length - 1;
                const statusClass = isLatest ? 'active' : 'completed';

                html += `
                    <div class="timeline-item ${statusClass}">
                        <div class="timeline-dot"></div>
                        <div class="timeline-header">
                            <span class="timeline-status">${entry.icon || '📍'} ${escapeHtml(entry.status)}</span>
                            <span class="timeline-date">${escapeHtml(entry.date)} · ${escapeHtml(entry.time)}</span>
                        </div>
                        <div class="timeline-desc">${escapeHtml(entry.description || '')}</div>
                        <div class="timeline-location">📍 ${escapeHtml(entry.location || '')}</div>
                    </div>
                `;
            });

            container.innerHTML = html;
        }

        // =============================================
        // DISPLAY SUMMARY
        // =============================================
        function displaySummary(items, totalAmount) {
            const container = document.getElementById('trackSummary');
            if (!container) return;

            let subtotal = 0;
            if (items && items.length > 0) {
                items.forEach(item => {
                    const price = parseFloat(item.price) || 0;
                    const qty = parseInt(item.quantity) || 1;
                    subtotal += price * qty;
                });
            } else {
                subtotal = parseFloat(totalAmount) || 0;
            }

            const shipping = 0;
            const tax = 0;
            const total = subtotal + shipping + tax;

            container.innerHTML = `
                <div class="summary-row">
                    <span>Subtotal (${items ? items.length : 0} items)</span>
                    <span>${formatPrice(subtotal)}</span>
                </div>
                <div class="summary-row">
                    <span>Shipping</span>
                    <span style="color:#4CAF50;font-weight:600;">Free</span>
                </div>
                <div class="summary-row">
                    <span>Tax</span>
                    <span>₱0.00</span>
                </div>
                <div class="summary-total">
                    <span>Total</span>
                    <span>${formatPrice(total)}</span>
                </div>
            `;
        }

        // =============================================
        // UPDATE ACTIONS
        // =============================================
        function updateActions(order) {
            const container = document.getElementById('trackActions');
            if (!container) return;

            const status = (order.status || 'pending').toLowerCase();
            let html = '';

            html += `<a href="MyOrder.php" class="action-btn action-btn-primary">📋 View All Orders</a>`;

            if (status === 'pending') {
                html += `<button class="action-btn action-btn-secondary" onclick="cancelFromTrack(${order.id}, '${escapeHtml(order.order_number)}')">❌ Cancel Order</button>`;
            }

            html += `<a href="User_platform.php" class="action-btn action-btn-secondary">🛍️ Continue Shopping</a>`;

            if (status === 'delivered') {
                html += `<button class="action-btn action-btn-secondary" onclick="window.location.href='MyOrder.php?order=${encodeURIComponent(order.order_number)}'">⭐ Rate Order</button>`;
            }

            container.innerHTML = html;
        }

        // =============================================
        // CANCEL FROM TRACK PAGE
        // =============================================
        async function cancelFromTrack(orderId, orderNumber) {
            if (!confirm(`Cancel order ${orderNumber}?\n\nThis action cannot be undone.`)) return;

            try {
                const response = await fetch('MyOrder.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=cancel_order&order_id=${orderId}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ Order cancelled successfully');
                    setTimeout(() => searchOrder(), 1500);
                } else {
                    showToast('❌ ' + (data.message || 'Failed to cancel'), 'error');
                }
            } catch (error) {
                showToast('❌ Error cancelling order', 'error');
            }
        }

        // =============================================
        // RESET SEARCH
        // =============================================
        function resetSearch() {
            document.getElementById('searchOrderNumber').value = '';
            document.getElementById('trackingResults').style.display = 'none';
            document.getElementById('noResults').style.display = 'none';
            document.getElementById('loadingState').style.display = 'none';
            document.getElementById('searchOrderNumber').focus();
            document.getElementById('searchForm').scrollIntoView({ behavior: 'smooth' });
        }

        // =============================================
        // HELPER FUNCTIONS
        // =============================================
        function formatDate(date) {
            const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
            return months[date.getMonth()] + ' ' + date.getDate() + ', ' + date.getFullYear();
        }

        function formatPrice(num) {
            return '₱' + parseFloat(num || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        }

        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function getStatusColor(status) {
            const colors = {
                'pending': '#856404',
                'processing': '#004085',
                'shipped': '#155724',
                'out_for_delivery': '#0c5460',
                'delivered': '#2d501f',
                'cancelled': '#721c24'
            };
            return colors[status] || '#333';
        }

                function getStatusEmoji(status) {
            const emojis = {
                'pending': '⏳',
                'processing': '🔄',
                'shipped': '📦',
                'out_for_delivery': '🚚',
                'delivered': '✅',
                'cancelled': '❌'
            };
            return emojis[status] || '📋';
        }

        function getItemEmoji(item) {
            const category = (item.category || '').toLowerCase();
            const name = (item.product_name || item.name || '').toLowerCase();

            if (category.includes('fruit') || name.includes('apple') || name.includes('banana') ||
                name.includes('mango') || name.includes('orange') || name.includes('saging')) return '🍎';
            if (category.includes('vegetable') || name.includes('carrot') || name.includes('onion') ||
                name.includes('spinach') || name.includes('cabbage') || name.includes('sili')) return '🥦';
            return '🌾';
        }

        // =============================================
        // INITIALIZE PAGE
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            // Enter key to search
            const searchInput = document.getElementById('searchOrderNumber');
            if (searchInput) {
                searchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        searchOrder();
                    }
                });

                // Focus search input
                searchInput.focus();
            }

            // Auto-track if order number in URL
            const urlOrder = '<?php echo addslashes($url_order); ?>';
            if (urlOrder) {
                setTimeout(() => searchOrder(), 500);
            }

            // Check sessionStorage for order number (from MyOrder.php)
            const sessionOrder = sessionStorage.getItem('trackOrderNumber');
            if (sessionOrder && !urlOrder) {
                searchInput.value = sessionOrder;
                sessionStorage.removeItem('trackOrderNumber');
                setTimeout(() => searchOrder(), 500);
            }

            // Animate search form
            const searchForm = document.getElementById('searchForm');
            if (searchForm) {
                searchForm.style.opacity = '0';
                searchForm.style.transform = 'translateY(15px)';
                searchForm.style.transition = 'all 0.4s ease';
                setTimeout(() => {
                    searchForm.style.opacity = '1';
                    searchForm.style.transform = 'translateY(0)';
                }, 100);
            }

            <?php if ($preloaded_order): ?>
            // Pre-loaded order data from PHP
            const preloadedOrder = <?php echo json_encode([
                'id' => intval($preloaded_order['id']),
                'order_number' => $preloaded_order['order_number'] ?? 'ORD-' . $preloaded_order['id'],
                'status' => $preloaded_order['status'] ?? 'pending',
                'total_amount' => floatval($preloaded_order['total_amount'] ?? 0),
                'payment_method' => $preloaded_order['payment_method'] ?? 'Cash on Delivery',
                'shipping_address' => $preloaded_order['shipping_address'] ?? 'N/A',
                'created_at' => $preloaded_order['created_at'] ?? '',
                'updated_at' => $preloaded_order['updated_at'] ?? '',
                'estimated_delivery' => track_get_estimated_delivery($preloaded_order),
                'progress' => track_get_progress($preloaded_order['status'] ?? 'pending'),
            ]); ?>;
            const preloadedItems = <?php echo json_encode($preloaded_items); ?>;
            const preloadedHistory = <?php echo json_encode($preloaded_history); ?>;

            if (preloadedOrder) {
                displayTracking(preloadedOrder, preloadedItems, preloadedHistory);
                document.getElementById('trackingResults').style.display = 'block';
            }
            <?php endif; ?>
        });

        // =============================================
        // AUTO REFRESH TRACKING (every 30 seconds)
        // =============================================
        let trackRefreshInterval = null;
        let currentTrackingOrder = null;

        function startTrackRefresh(orderNumber) {
            // Clear existing interval
            if (trackRefreshInterval) clearInterval(trackRefreshInterval);

            currentTrackingOrder = orderNumber;

            trackRefreshInterval = setInterval(async () => {
                if (!currentTrackingOrder) return;

                try {
                    const response = await fetch('TrackOrder.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: `action=track_order&order_number=${encodeURIComponent(currentTrackingOrder)}`
                    });

                    const data = await response.json();

                    if (data.success && data.order) {
                        // Check if status changed
                        const currentStatus = document.getElementById('trackStatus')?.textContent || '';
                        const newStatus = (data.order.status || '').toLowerCase();

                        if (!currentStatus.toLowerCase().includes(newStatus)) {
                            showToast('📦 Order status updated!', 'warning');
                            displayTracking(data.order, data.items || [], data.history || []);
                        }
                    }
                } catch (error) {
                    console.error('Auto-refresh error:', error);
                }
            }, 30000); // 30 seconds
        }

        // Override displayTracking to start auto-refresh
        const originalDisplayTracking = displayTracking;
        displayTracking = function(order, items, history) {
            originalDisplayTracking(order, items, history);
            // Start auto-refresh for this order
            if (order.order_number && order.status !== 'delivered' && order.status !== 'cancelled') {
                startTrackRefresh(order.order_number);
            } else {
                if (trackRefreshInterval) clearInterval(trackRefreshInterval);
            }
        };

        // Stop refresh when page hidden
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                if (trackRefreshInterval) clearInterval(trackRefreshInterval);
            } else if (currentTrackingOrder) {
                startTrackRefresh(currentTrackingOrder);
            }
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Escape = Reset search
            if (e.key === 'Escape') {
                resetSearch();
            }

            // Ctrl+Enter = Search
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                searchOrder();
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