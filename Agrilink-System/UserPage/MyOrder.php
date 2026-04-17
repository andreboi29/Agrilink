<?php
// =============================================
// AGRILINK - MY ORDERS PAGE (FIXED)
// File: /UserPage/MyOrder.php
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
if (!function_exists('myorder_get_user')) {
    function myorder_get_user($user_id) {
        return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
    }
}

// Detect orders table
if (!function_exists('myorder_detect_orders')) {
    function myorder_detect_orders() {
        $tables = [
            ['table' => 'orders', 'user_col' => 'user_id'],
            ['table' => 'orders', 'user_col' => 'buyer_id'],
            ['table' => 'user_orders', 'user_col' => 'user_id'],
            ['table' => 'buyer_orders', 'user_col' => 'buyer_id'],
        ];
        foreach ($tables as $t) {
            try {
                db_select("SELECT 1 FROM {$t['table']} LIMIT 1", []);
                // Check which user column exists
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
if (!function_exists('myorder_detect_items')) {
    function myorder_detect_items() {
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
if (!function_exists('myorder_get_cart_count')) {
    function myorder_get_cart_count($user_id) {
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

// Get all orders for user
// Detect orders table - HARDCODED to match DB
if (!function_exists('myorder_detect_orders')) {
    function myorder_detect_orders() {
        return ['table' => 'orders', 'user_col' => 'buyer_id'];
    }
}

// Detect order items table - HARDCODED to match DB
if (!function_exists('myorder_detect_items')) {
    function myorder_detect_items() {
        return 'order_items';
    }
}

// Get cart count - HARDCODED to match DB
if (!function_exists('myorder_get_cart_count')) {
    function myorder_get_cart_count($user_id) {
        try {
            $result = db_select_one("SELECT COALESCE(SUM(quantity), 0) as total FROM cart WHERE user_id = ?", [$user_id]);
            if ($result !== null) return intval($result['total'] ?? 0);
        } catch (Exception $e) {}
        return 0;
    }
}

// Get orders for user (FIXED to include Search)
if (!function_exists('myorder_get_orders')) {
    function myorder_get_orders($user_id, $status = 'all', $search = '') {
        try {
            $sql = "SELECT o.*, 
                       u.full_name as seller_name,
                       sp.business_name as shop_name
                FROM orders o
                LEFT JOIN users u ON o.seller_id = u.id
                LEFT JOIN seller_profiles sp ON o.seller_id = sp.user_id
                WHERE o.buyer_id = ?";
            
            $params = [$user_id];
            
            if ($status !== 'all') {
                if ($status === 'completed') {
                    $sql .= " AND o.status IN ('completed', 'confirmed')";
                } else {
                    $sql .= " AND o.status = ?";
                    $params[] = $status;
                }
            }

            // Added search functionality
            if (!empty($search)) {
                $sql .= " AND (o.id LIKE ? OR o.order_number LIKE ? OR u.full_name LIKE ? OR sp.business_name LIKE ?)";
                $search_term = "%$search%";
                $params[] = $search_term;
                $params[] = $search_term;
                $params[] = $search_term;
                $params[] = $search_term;
            }
            
            $sql .= " ORDER BY o.created_at DESC";
            
            $results = db_select($sql, $params) ?: [];
            
            foreach ($results as &$order) {
                $order['items'] = db_select(
                    "SELECT oi.*, p.name, p.image, p.unit 
                     FROM order_items oi 
                     LEFT JOIN products p ON oi.product_id = p.id 
                     WHERE oi.order_id = ?",
                    [$order['id']]
                ) ?: [];
            }
            
            return $results;
        } catch (Exception $e) {
            return [];
        }
    }
}

// NEW FUNCTION: Get accurate all-time statistics (UPDATED to match HTML keys)
if (!function_exists('myorder_get_order_stats')) {
    function myorder_get_order_stats($user_id) {
        // Initialize all the keys your HTML is looking for so it never throws an error
        $stats = [
            'total_orders' => 0, 
            'total_spent' => 0, 
            'pending' => 0,
            'processing' => 0,
            'shipped' => 0,
            'delivered' => 0,
            'completed' => 0,
            'cancelled' => 0
        ];
        
        try {
            // Total orders
            $res = db_select_one("SELECT COUNT(*) as cnt FROM orders WHERE buyer_id = ?", [$user_id]);
            $stats['total_orders'] = $res['cnt'] ?? 0;
            
            // Total spent (only confirmed/delivered/completed)
            $res = db_select_one("SELECT SUM(total_amount) as total FROM orders WHERE buyer_id = ? AND status IN ('completed', 'confirmed', 'delivered')", [$user_id]);
            $stats['total_spent'] = $res['total'] ?? 0;
            
            // Count orders by individual status to feed your filter tabs
            $status_counts = db_select("SELECT status, COUNT(*) as cnt FROM orders WHERE buyer_id = ? GROUP BY status", [$user_id]);
            if ($status_counts) {
                foreach ($status_counts as $row) {
                    $status_name = $row['status'];
                    // If the status exists in our array, update the count
                    if (isset($stats[$status_name])) {
                        $stats[$status_name] = $row['cnt'];
                    }
                    // If your database uses 'confirmed' instead of 'completed'
                    if ($status_name === 'confirmed') {
                        $stats['completed'] += $row['cnt'];
                    }
                }
            }
        } catch (Exception $e) {}
        
        return $stats;
    }
}

// Get order items (Restored!)
if (!function_exists('myorder_get_order_items')) {
    function myorder_get_order_items($order_id) {
        try {
            $sql = "SELECT oi.*, p.name, p.image, p.unit 
                    FROM order_items oi 
                    LEFT JOIN products p ON oi.product_id = p.id 
                    WHERE oi.order_id = ?";
            return db_select($sql, [$order_id]) ?: [];
        } catch (Exception $e) {
            return [];
        }
    }
}

// =============================================
// GET DATA FOR PAGE
// =============================================
$search = trim($_GET['search'] ?? '');
$status_filter = $_GET['status'] ?? 'all';

// Pass search variable into function
$orders = myorder_get_orders($user_id, $status_filter, $search);
$cart_count = myorder_get_cart_count($user_id);
$user_info = myorder_get_user($user_id);

// Fetch accurate stats from database
$order_stats = myorder_get_order_stats($user_id);

// Get product image
if (!function_exists('myorder_get_image')) {
    function myorder_get_image($item) {
        $image = $item['image'] ?? $item['product_image'] ?? $item['image_url'] ?? null;
        if (!empty($image)) {
            if (strpos($image, 'http') === 0) return $image;
            if (file_exists('../uploads/products/' . $image)) return '../uploads/products/' . $image;
            if (file_exists($image)) return $image;
        }
        return null;
    }
}

// Get category emoji
if (!function_exists('myorder_get_emoji')) {
    function myorder_get_emoji($item) {
        $category = strtolower($item['category'] ?? '');
        $name = strtolower($item['product_name'] ?? $item['name'] ?? '');
        
        if (strpos($category, 'fruit') !== false || strpos($name, 'apple') !== false || 
            strpos($name, 'banana') !== false || strpos($name, 'mango') !== false) return '🍎';
        if (strpos($category, 'vegetable') !== false || strpos($name, 'carrot') !== false || 
            strpos($name, 'onion') !== false || strpos($name, 'spinach') !== false) return '🥦';
        return '🌾';
    }
}

// Cancel order
if (!function_exists('myorder_cancel_order')) {
    function myorder_cancel_order($user_id, $order_id) {
        $orders_info = myorder_detect_orders();
        $ot = $orders_info['table'];
        $uc = $orders_info['user_col'];
        
        // Check order exists and belongs to user
        try {
            $order = db_select_one("SELECT * FROM $ot WHERE id = ? AND $uc = ?", [$order_id, $user_id]);
            if (!$order) return ['success' => false, 'message' => 'Order not found.'];
            
            $status = strtolower($order['status'] ?? '');
            if ($status === 'delivered' || $status === 'cancelled') {
                return ['success' => false, 'message' => 'This order cannot be cancelled.'];
            }
            if ($status === 'shipped') {
                return ['success' => false, 'message' => 'Order already shipped. Contact support to cancel.'];
            }
            
            // Cancel order
            db_execute("UPDATE $ot SET status = 'cancelled', updated_at = NOW() WHERE id = ? AND $uc = ?", [$order_id, $user_id]);
            
            // Restore stock
            $items_table = myorder_detect_items();
            try {
                $items = db_select("SELECT product_id, quantity FROM $items_table WHERE order_id = ?", [$order_id]);
                if ($items) {
                    foreach ($items as $item) {
                        try {
                            db_execute("UPDATE products SET stock = stock + ? WHERE id = ?",
                                      [intval($item['quantity']), intval($item['product_id'])]);
                        } catch (Exception $e) {}
                    }
                }
            } catch (Exception $e) {}
            
            return ['success' => true, 'message' => 'Order cancelled successfully.'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Failed to cancel order.'];
        }
    }
}

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => ''];
    
    switch ($_POST['action']) {
        case 'get_order_items':
            $order_id = intval($_POST['order_id'] ?? 0);
            if ($order_id > 0) {
                $items = myorder_get_order_items($order_id);
                $response['success'] = true;
                $response['items'] = $items;
            }
            break;
            
        case 'cancel_order':
            $order_id = intval($_POST['order_id'] ?? 0);
            if ($order_id > 0) {
                $response = myorder_cancel_order($user_id, $order_id);
            }
            break;
            
        case 'filter_orders':
            $status = trim($_POST['status'] ?? 'all');
            $orders = myorder_get_orders($user_id, $status);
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
$user_info = myorder_get_user($user_id);
$orders = myorder_get_orders($user_id);
$stats = myorder_get_order_stats($user_id);
$cart_count = myorder_get_cart_count($user_id);

// Display name
$display_name = 'Customer';
if (!empty($user_info['full_name'])) {
    $name_parts = explode(' ', $user_info['full_name']);
    $display_name = $name_parts[0];
} elseif (!empty($user_info['first_name'])) {
    $display_name = $user_info['first_name'];
}

// Get order items for each order
$orders_with_items = [];
foreach ($orders as $order) {
    $order_id = intval($order['id']);
    $order['items'] = myorder_get_order_items($order_id);
    $orders_with_items[] = $order;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - My Orders</title>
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
        
        /* Main Content */
        .main-content { padding: 30px; max-width: 1200px; margin: 0 auto; }

        /* Page Header */
        .page-header { text-align: center; margin-bottom: 30px; }
        .page-title { color: #2d501f; font-size: 32px; font-weight: 700; margin-bottom: 8px; }
        .page-subtitle { color: #666; font-size: 16px; }

        /* Stats Summary */
        .stats-summary {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px; margin-bottom: 30px;
        }
        .stat-card {
            background: white; border-radius: 12px; padding: 20px;
            text-align: center; box-shadow: 0 3px 15px rgba(0,0,0,0.08);
            transition: all 0.3s; border: 2px solid transparent;
        }
        .stat-card:hover { border-color: #99ad7f; transform: translateY(-3px); }
        .stat-icon { font-size: 28px; margin-bottom: 8px; }
        .stat-value { color: #2d501f; font-size: 24px; font-weight: 700; margin-bottom: 3px; }
        .stat-label { color: #888; font-size: 13px; text-transform: uppercase; letter-spacing: 1px; }

        /* Orders Filter */
        .orders-filter {
            display: flex; justify-content: center; gap: 10px;
            flex-wrap: wrap; margin-bottom: 30px;
            padding-bottom: 20px; border-bottom: 2px solid #e2e8f0;
        }
        .filter-btn {
            padding: 8px 20px; border-radius: 25px;
            border: 2px solid #305f2a; background: white;
            color: #305f2a; font-weight: 600; cursor: pointer;
            transition: all 0.3s; font-size: 14px;
        }
        .filter-btn:hover { background: rgba(48,95,42,0.1); }
        .filter-btn.active { background: #305f2a; color: white; }
        .filter-count {
            display: inline-flex; align-items: center; justify-content: center;
            background: rgba(255,255,255,0.3); border-radius: 10px;
            padding: 0 6px; font-size: 12px; margin-left: 5px;
        }
        .filter-btn.active .filter-count { background: rgba(255,255,255,0.3); }
        .filter-btn:not(.active) .filter-count { background: rgba(48,95,42,0.15); }

        /* Orders Container */
        .orders-container { display: flex; flex-direction: column; gap: 25px; }

        /* Order Card */
        .order-card {
            background: white; border-radius: 15px; overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            transition: all 0.3s; border: 2px solid transparent;
        }
        .order-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.12);
            border-color: #e8f0e6;
        }
        .order-card.hidden { display: none; }

        .order-header {
            display: flex; justify-content: space-between; align-items: center;
            padding: 18px 25px; background: #f8faf7;
            border-bottom: 1px solid #e8f0e6;
        }
        .order-id { font-weight: 700; color: #2d501f; font-size: 16px; }
        .order-date { color: #888; font-size: 13px; margin-top: 3px; }
        .order-status {
            padding: 5px 15px; border-radius: 20px;
            font-weight: 600; font-size: 13px; white-space: nowrap;
        }
        .status-pending { background: #fff3cd; color: #856404; border: 1px solid #ffeaa7; }
        .status-processing { background: #cce5ff; color: #004085; border: 1px solid #b8daff; }
        .status-shipped { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .status-delivered { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .status-cancelled { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        /* Order Items */
        .order-items { padding: 20px 25px; }
        .items-toggle {
            display: flex; align-items: center; gap: 8px;
            color: #2d501f; font-size: 15px; font-weight: 600;
            cursor: pointer; margin-bottom: 12px; transition: color 0.3s;
            background: none; border: none; padding: 0;
        }
        .items-toggle:hover { color: #44742e; }
        .items-toggle .arrow { transition: transform 0.3s; }
        .items-toggle.open .arrow { transform: rotate(90deg); }

        .items-list { display: none; }
        .items-list.show { display: flex; flex-direction: column; gap: 12px; }

        .item {
            display: flex; align-items: center; gap: 15px;
            padding: 12px 0; border-bottom: 1px solid #f0f0f0; width: 100%;
        }
        .item:last-child { border-bottom: none; }
        .item-image {
            width: 60px; height: 60px; border-radius: 10px;
            background: #f8faf7; display: flex;
            align-items: center; justify-content: center;
            font-size: 28px; overflow: hidden; flex-shrink: 0;
        }
        .item-image img { width: 100%; height: 100%; object-fit: cover; }
        .item-details { flex: 1; min-width: 0; }
        .item-name {
            font-weight: 600; color: #333; font-size: 15px;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .item-quantity { color: #888; font-size: 13px; margin-top: 2px; }
        .item-total { font-weight: 700; color: #305f2a; font-size: 16px; white-space: nowrap; }

        /* Order Footer */
        .order-footer {
            display: flex; justify-content: space-between; align-items: center;
            padding: 18px 25px; background: #f8faf7;
            border-top: 1px solid #e8f0e6;
        }
        .order-total-label { color: #888; font-size: 14px; }
        .order-total { font-weight: 700; color: #2d501f; font-size: 20px; }
        .order-actions { display: flex; gap: 10px; flex-wrap: wrap; }
        .order-btn {
            padding: 8px 18px; border-radius: 8px; border: none;
            font-weight: 600; cursor: pointer; transition: all 0.3s;
            font-size: 13px; text-decoration: none; display: inline-flex;
            align-items: center; gap: 5px;
        }
        .btn-view { background: #305f2a; color: white; }
        .btn-view:hover { background: #2d501f; transform: translateY(-2px); }
        .btn-track { background: white; color: #305f2a; border: 2px solid #305f2a; }
        .btn-track:hover { background: #f8faf7; transform: translateY(-2px); }
        .btn-cancel { background: white; color: #f44336; border: 2px solid #f44336; }
        .btn-cancel:hover { background: #fff5f5; transform: translateY(-2px); }
        .btn-reorder { background: white; color: #ff9800; border: 2px solid #ff9800; }
        .btn-reorder:hover { background: #fff8e1; transform: translateY(-2px); }

        /* Empty Orders */
        .empty-orders {
            text-align: center; padding: 60px 20px;
            background: white; border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
        }
        .empty-orders .icon { font-size: 64px; margin-bottom: 20px; }
        .empty-orders h2 { color: #2d501f; font-size: 24px; margin-bottom: 10px; }
        .empty-orders p { color: #666; font-size: 16px; margin-bottom: 25px; }
        .empty-orders .shop-btn {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 14px 35px; background: #305f2a; color: white;
            border: none; border-radius: 10px; font-size: 16px;
            font-weight: 600; cursor: pointer; transition: all 0.3s;
            text-decoration: none;
        }
        .empty-orders .shop-btn:hover { background: #2d501f; transform: translateY(-3px); }

        /* Order Detail Modal */
        .detail-modal {
            display: none; position: fixed; top: 0; left: 0;
            width: 100%; height: 100%; background: rgba(0,0,0,0.5);
            z-index: 2000; align-items: center; justify-content: center;
        }
        .detail-content {
            background: white; border-radius: 15px; width: 90%;
            max-width: 650px; max-height: 85vh; overflow-y: auto;
            padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            animation: modalSlide 0.3s ease;
        }
        @keyframes modalSlide {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .detail-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid #e8f0e6;
        }
        .detail-title { color: #2d501f; font-size: 22px; font-weight: 700; }
        .close-detail {
            background: none; border: none; font-size: 28px;
            color: #666; cursor: pointer; padding: 5px;
        }
        .close-detail:hover { color: #f44336; }
        .detail-section { margin-bottom: 20px; }
        .detail-section-title {
            color: #2d501f; font-size: 16px; font-weight: 600;
            margin-bottom: 10px; padding-bottom: 5px; border-bottom: 1px solid #f0f0f0;
        }
        .detail-row {
            display: flex; justify-content: space-between;
            padding: 8px 0; font-size: 14px;
        }
        .detail-label { color: #888; }
        .detail-value { color: #333; font-weight: 600; }
        .detail-items { margin-top: 10px; }
        .detail-item {
            display: flex; align-items: center; gap: 12px;
            padding: 10px 0; border-bottom: 1px solid #f5f5f5;
        }
        .detail-item:last-child { border-bottom: none; }
        .detail-item-img {
            width: 45px; height: 45px; border-radius: 8px;
            background: #f8faf7; display: flex;
            align-items: center; justify-content: center; font-size: 22px;
        }
        .detail-item-info { flex: 1; }
        .detail-item-name { font-weight: 600; font-size: 14px; }
        .detail-item-qty { color: #888; font-size: 12px; }
        .detail-item-price { font-weight: 700; color: #305f2a; }
        .detail-total {
            display: flex; justify-content: space-between;
            padding: 15px 0; border-top: 2px solid #305f2a;
            margin-top: 10px; font-weight: 700; font-size: 18px; color: #2d501f;
        }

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
            .search-container { width: 100%; margin: 0; order: 3; }
            .search-box { max-width: 100%; }
            .logo-right { width: 100%; justify-content: space-between; order: 2; flex-wrap: wrap; gap: 10px; }
            
            body { padding-top: 180px; }
            
            .top-nav { flex-direction: column; gap: 15px; padding: 15px; }
            .main-content { padding: 15px; }
            .page-title { font-size: 26px; }
            
            /* Order Layouts */
            .stats-summary { grid-template-columns: repeat(2, 1fr); }
            .order-header { flex-direction: column; align-items: flex-start; gap: 10px; }
            .order-footer { flex-direction: column; gap: 15px; align-items: stretch; }
            .order-actions { flex-direction: column; }
            .order-btn { width: 100%; justify-content: center; }
            
            .detail-content { padding: 20px; width: 95%; }
        }

        @media (max-width: 480px) {
            body { padding-top: 210px; }
            .logo-left { flex-direction: column; gap: 10px; align-items: center; }
            .nav-menu { margin-left: 0; }
            .logo-right { justify-content: center; }
            
            .stats-summary { grid-template-columns: 1fr 1fr; gap: 10px; }
            .stat-card { padding: 15px; }
            .stat-value { font-size: 20px; }
            
            /* Make Order filter buttons horizontally scrollable instead of stacked */
            .orders-filter { justify-content: flex-start; overflow-x: auto; flex-wrap: nowrap; padding-bottom: 15px; -webkit-overflow-scrolling: touch; }
            .filter-btn { white-space: nowrap; }
            
            /* Order Items specific */
            .item { flex-direction: column; align-items: flex-start; text-align: left; }
            .item-image { width: 100px; height: 100px; margin-bottom: 10px; }
            .item-details { width: 100%; }
            .item-name { white-space: normal; }
            .item-quantity { width: 100%; justify-content: flex-start; }
            .item-total { width: 100%; text-align: left; margin-top: 10px; }
            
            .user-actions { gap: 8px; }
            .action-icon { font-size: 20px; }
            
            /* Detail Modal text */
            .detail-row { flex-direction: column; gap: 5px; }
            .detail-value { text-align: left; }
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
            <form method="GET" action="MyOrder.php" class="search-box">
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

    <div class="top-nav" style="display: none;"></div>

    <div class="main-content">
        <div class="page-header">
            <h1 class="page-title">📋 My Orders</h1>
            <p class="page-subtitle">Track and manage all your orders in one place</p>
        </div>

        <div class="stats-summary">
            <div class="stat-card">
                <div class="stat-icon">📦</div>
                <div class="stat-value"><?php echo $stats['total_orders']; ?></div>
                <div class="stat-label">Total Orders</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">💰</div>
                <div class="stat-value">₱<?php echo number_format($stats['total_spent'], 2); ?></div>
                <div class="stat-label">Total Spent</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">⏳</div>
                <div class="stat-value"><?php echo $stats['pending'] + $stats['processing']; ?></div>
                <div class="stat-label">Active Orders</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">✅</div>
                <div class="stat-value"><?php echo $stats['delivered']; ?></div>
                <div class="stat-label">Delivered</div>
            </div>
        </div>

        <div class="orders-filter">
            <button class="filter-btn active" onclick="filterOrders('all', this)">
                All <span class="filter-count"><?php echo $stats['total_orders']; ?></span>
            </button>
            <button class="filter-btn" onclick="filterOrders('pending', this)">
                ⏳ Pending <span class="filter-count"><?php echo $stats['pending']; ?></span>
            </button>
            <button class="filter-btn" onclick="filterOrders('processing', this)">
                🔄 Processing <span class="filter-count"><?php echo $stats['processing']; ?></span>
            </button>
            <button class="filter-btn" onclick="filterOrders('shipped', this)">
                🚚 Shipped <span class="filter-count"><?php echo $stats['shipped']; ?></span>
            </button>
            <button class="filter-btn" onclick="filterOrders('delivered', this)">
                ✅ Delivered <span class="filter-count"><?php echo $stats['delivered']; ?></span>
            </button>
            <button class="filter-btn" onclick="filterOrders('cancelled', this)">
                ❌ Cancelled <span class="filter-count"><?php echo $stats['cancelled']; ?></span>
            </button>
        </div>

        <div class="orders-container" id="ordersContainer">
            <?php if (empty($orders_with_items)): ?>
                <div class="empty-orders">
                    <div class="icon">📋</div>
                    <h2>No Orders Yet</h2>
                    <p>You haven't placed any orders yet. Start shopping for fresh produce!</p>
                    <a href="User_platform.php" class="shop-btn">🛍️ Start Shopping</a>
                </div>
            <?php else: ?>
                <?php foreach ($orders_with_items as $order):
                    $order_id = intval($order['id']);
                    $order_number = htmlspecialchars($order['order_number'] ?? 'ORD-' . $order_id);
                    $status = strtolower($order['status'] ?? 'pending');
                    $total = floatval($order['total_amount'] ?? 0);
                    $created = $order['created_at'] ?? '';
                    $payment = htmlspecialchars($order['payment_method'] ?? 'Cash on Delivery');
                    $shipping = htmlspecialchars($order['shipping_address'] ?? 'N/A');
                    $items = $order['items'] ?? [];
                    
                    // Format date
                    $date_display = 'N/A';
                    if (!empty($created)) {
                        try {
                            $date_display = date('M d, Y - h:i A', strtotime($created));
                        } catch (Exception $e) {
                            $date_display = $created;
                        }
                    }
                    
                    // Status class
                    $status_class = 'status-' . $status;
                    $status_label = ucfirst($status);
                    
                    // Status emoji
                    $status_emoji = '⏳';
                    switch ($status) {
                        case 'processing': $status_emoji = '🔄'; break;
                        case 'shipped': $status_emoji = '🚚'; break;
                        case 'delivered': $status_emoji = '✅'; break;
                        case 'cancelled': $status_emoji = '❌'; break;
                    }
                ?>
                <div class="order-card" data-status="<?php echo $status; ?>" data-order-id="<?php echo $order_id; ?>">
                    <div class="order-header">
                        <div>
                            <div class="order-id"><?php echo $order_number; ?></div>
                            <div class="order-date">📅 <?php echo $date_display; ?></div>
                        </div>
                        <div class="order-status <?php echo $status_class; ?>">
                            <?php echo $status_emoji . ' ' . $status_label; ?>
                        </div>
                    </div>

                    <div class="order-items">
                        <button class="items-toggle" onclick="toggleItems(this)">
                            <span class="arrow">▶</span>
                            Order Items (<?php echo count($items); ?>)
                        </button>

                        <div class="items-list">
                            <?php if (!empty($items)): ?>
                                <?php foreach ($items as $item):
                                    $item_name = htmlspecialchars($item['product_name'] ?? $item['name'] ?? 'Unknown');
                                    $item_qty = intval($item['quantity'] ?? 1);
                                    $item_price = floatval($item['price'] ?? 0);
                                    $item_total = floatval($item['total'] ?? ($item_price * $item_qty));
                                    $item_unit = htmlspecialchars($item['unit'] ?? 'kg');
                                    $item_image = myorder_get_image($item);
                                    $item_emoji = myorder_get_emoji($item);
                                ?>
                                <div class="item">
                                    <div class="item-image">
                                        <?php if ($item_image): ?>
                                            <img src="<?php echo htmlspecialchars($item_image); ?>" 
                                                 alt="<?php echo $item_name; ?>"
                                                 onerror="this.parentNode.innerHTML='<?php echo $item_emoji; ?>'">
                                        <?php else: ?>
                                            <?php echo $item_emoji; ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="item-details">
                                        <div class="item-name"><?php echo $item_name; ?></div>
                                        <div class="item-quantity">
                                            <?php echo $item_qty; ?> × ₱<?php echo number_format($item_price, 2); ?> / <?php echo $item_unit; ?>
                                        </div>
                                    </div>
                                    <div class="item-total">₱<?php echo number_format($item_total, 2); ?></div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p style="color:#888;padding:10px 0;">No item details available.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="order-footer">
                        <div>
                            <div class="order-total-label">Order Total</div>
                            <div class="order-total">₱<?php echo number_format($total, 2); ?></div>
                        </div>
                        <div class="order-actions">
                            <button class="order-btn btn-view" onclick="viewOrderDetails(<?php echo $order_id; ?>, '<?php echo addslashes($order_number); ?>')">
                                📄 Details
                            </button>

                            <?php if ($status === 'shipped' || $status === 'processing'): ?>
                            <a href="TrackOrder.php?order=<?php echo urlencode($order_number); ?>" class="order-btn btn-track">
                                📦 Track
                            </a>
                            <?php endif; ?>

                            <?php if ($status === 'pending'): ?>
                            <button class="order-btn btn-cancel" onclick="cancelOrder(<?php echo $order_id; ?>, '<?php echo addslashes($order_number); ?>')">
                                ❌ Cancel
                            </button>
                            <?php endif; ?>

                            <?php if ($status === 'delivered' || $status === 'cancelled'): ?>
                            <button class="order-btn btn-reorder" onclick="reorder(<?php echo $order_id; ?>)">
                                🔄 Reorder
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if (!empty($orders_with_items)): ?>
        <div style="text-align:center;margin:40px 0;">
            <a href="User_platform.php" class="back-button" style="display:inline-flex;font-size:18px;padding:15px 40px;border-radius:30px;text-decoration:none;">
                🛍️ Continue Shopping
            </a>
        </div>
        <?php endif; ?>
    </div>

    <div class="detail-modal" id="detailModal">
        <div class="detail-content">
            <div class="detail-header">
                <h2 class="detail-title" id="detailTitle">Order Details</h2>
                <button class="close-detail" onclick="closeDetailModal()">✕</button>
            </div>

            <div class="detail-section">
                <div class="detail-section-title">📋 Order Information</div>
                <div class="detail-row">
                    <span class="detail-label">Order Number</span>
                    <span class="detail-value" id="detailOrderNumber">-</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Date Placed</span>
                    <span class="detail-value" id="detailDate">-</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Status</span>
                    <span class="detail-value" id="detailStatus">-</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Payment Method</span>
                    <span class="detail-value" id="detailPayment">-</span>
                </div>
            </div>

            <div class="detail-section">
                <div class="detail-section-title">📍 Shipping Address</div>
                <p id="detailAddress" style="color:#555;line-height:1.6;white-space:pre-line;">-</p>
            </div>

            <div class="detail-section">
                <div class="detail-section-title">📦 Order Items</div>
                <div class="detail-items" id="detailItems">
                    <p style="color:#888;">Loading items...</p>
                </div>
                <div class="detail-total">
                    <span>Total</span>
                    <span id="detailTotal">₱0.00</span>
                </div>
            </div>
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
        // TOGGLE ORDER ITEMS
        // =============================================
        function toggleItems(btn) {
            const itemsList = btn.nextElementSibling;
            if (!itemsList) return;

            btn.classList.toggle('open');
            itemsList.classList.toggle('show');
        }

        // =============================================
        // FILTER ORDERS
        // =============================================
        function filterOrders(status, btn) {
            // Update active button
            document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
            if (btn) btn.classList.add('active');

            const cards = document.querySelectorAll('.order-card');
            let visibleCount = 0;

            cards.forEach(card => {
                if (status === 'all' || card.dataset.status === status) {
                    card.classList.remove('hidden');
                    card.style.display = '';
                    visibleCount++;
                } else {
                    card.classList.add('hidden');
                    card.style.display = 'none';
                }
            });

            // Show empty message if no results
            let emptyMsg = document.getElementById('filterEmptyMsg');
            if (visibleCount === 0) {
                if (!emptyMsg) {
                    emptyMsg = document.createElement('div');
                    emptyMsg.id = 'filterEmptyMsg';
                    emptyMsg.className = 'empty-orders';
                    emptyMsg.innerHTML = `
                        <div class="icon">🔍</div>
                        <h2>No ${status} orders</h2>
                        <p>You don't have any ${status} orders at the moment.</p>
                        <button class="shop-btn" onclick="filterOrders('all', document.querySelector('.filter-btn'))">
                            📋 View All Orders
                        </button>
                    `;
                    document.getElementById('ordersContainer').appendChild(emptyMsg);
                }
            } else if (emptyMsg) {
                emptyMsg.remove();
            }
        }

        // =============================================
        // VIEW ORDER DETAILS
        // =============================================
        async function viewOrderDetails(orderId, orderNumber) {
            const modal = document.getElementById('detailModal');
            if (!modal) return;

            // Find order card to get basic info
            const card = document.querySelector(`.order-card[data-order-id="${orderId}"]`);

            // Set basic info from card
            document.getElementById('detailOrderNumber').textContent = orderNumber || 'N/A';
            document.getElementById('detailTitle').textContent = '📋 ' + (orderNumber || 'Order Details');

            if (card) {
                const dateEl = card.querySelector('.order-date');
                const statusEl = card.querySelector('.order-status');
                const totalEl = card.querySelector('.order-total');

                document.getElementById('detailDate').textContent = dateEl ? dateEl.textContent.replace('📅 ', '') : 'N/A';
                document.getElementById('detailStatus').innerHTML = statusEl ? statusEl.outerHTML : 'N/A';
                document.getElementById('detailTotal').textContent = totalEl ? totalEl.textContent : '₱0.00';
            }

            // Set loading state for items
            document.getElementById('detailItems').innerHTML = '<p style="color:#888;">Loading items...</p>';
            document.getElementById('detailPayment').textContent = 'Loading...';
            document.getElementById('detailAddress').textContent = 'Loading...';

            // Show modal
            modal.style.display = 'flex';

            // Fetch order items from server
            try {
                const response = await fetch('MyOrder.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=get_order_items&order_id=${orderId}`
                });

                const data = await response.json();

                if (data.success && data.items) {
                    let itemsHtml = '';

                    if (data.items.length === 0) {
                        itemsHtml = '<p style="color:#888;">No item details available.</p>';
                    } else {
                        data.items.forEach(item => {
                            const name = item.product_name || item.name || 'Unknown';
                            const qty = parseInt(item.quantity) || 1;
                            const price = parseFloat(item.price) || 0;
                            const total = parseFloat(item.total) || (price * qty);
                            const emoji = getItemEmoji(item);

                            itemsHtml += `
                                <div class="detail-item">
                                    <div class="detail-item-img">${emoji}</div>
                                    <div class="detail-item-info">
                                        <div class="detail-item-name">${escapeHtml(name)}</div>
                                        <div class="detail-item-qty">${qty} × ₱${price.toFixed(2)}</div>
                                    </div>
                                    <div class="detail-item-price">₱${total.toFixed(2)}</div>
                                </div>
                            `;
                        });
                    }

                    document.getElementById('detailItems').innerHTML = itemsHtml;
                }
            } catch (error) {
                console.error('Error:', error);
                document.getElementById('detailItems').innerHTML = '<p style="color:#f44336;">Failed to load items.</p>';
            }

            // Get order info from PHP data
            <?php if (!empty($orders_with_items)): ?>
            const ordersData = <?php echo json_encode($orders_with_items); ?>;
            const orderData = ordersData.find(o => o.id == orderId);
            if (orderData) {
                document.getElementById('detailPayment').textContent = orderData.payment_method || 'Cash on Delivery';
                document.getElementById('detailAddress').textContent = orderData.shipping_address || 'Not specified';
            }
            <?php endif; ?>
        }

        function closeDetailModal() {
            const modal = document.getElementById('detailModal');
            if (modal) modal.style.display = 'none';
        }

        // =============================================
        // CANCEL ORDER
        // =============================================
        async function cancelOrder(orderId, orderNumber) {
            if (!confirm(`Are you sure you want to cancel order ${orderNumber}?\n\nThis action cannot be undone.`)) return;

            try {
                const response = await fetch('MyOrder.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=cancel_order&order_id=${orderId}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ Order cancelled successfully');
                    // Reload page to refresh data
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast('❌ ' + (data.message || 'Failed to cancel order'), 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('❌ Error cancelling order', 'error');
            }
        }

        // =============================================
        // REORDER
        // =============================================
        async function reorder(orderId) {
            if (!confirm('Add all items from this order to your cart?')) return;

            showToast('⏳ Adding items to cart...', 'warning');

            // Get order items
            try {
                const response = await fetch('MyOrder.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=get_order_items&order_id=${orderId}`
                });

                const data = await response.json();

                if (data.success && data.items && data.items.length > 0) {
                    // Add each item to cart via fruits/vegetables page
                    let addedCount = 0;
                    for (const item of data.items) {
                        try {
                            const addResponse = await fetch('fruits.php', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                body: `action=add_to_cart&product_id=${item.product_id}&quantity=${item.quantity}`
                            });
                            const addData = await addResponse.json();
                            if (addData.success) addedCount++;
                        } catch (e) {
                            console.error('Error adding item:', e);
                        }
                    }

                    if (addedCount > 0) {
                        showToast(`✅ ${addedCount} item${addedCount !== 1 ? 's' : ''} added to cart!`);
                        setTimeout(() => {
                            if (confirm('Items added to cart! Go to cart now?')) {
                                window.location.href = 'cart.php';
                            }
                        }, 1500);
                    } else {
                        showToast('⚠️ Could not add items. They may be out of stock.', 'warning');
                    }
                } else {
                    showToast('❌ No items found for this order', 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('❌ Error processing reorder', 'error');
            }
        }

        // =============================================
        // HELPER FUNCTIONS
        // =============================================
        function getItemEmoji(item) {
            const category = (item.category || '').toLowerCase();
            const name = (item.product_name || item.name || '').toLowerCase();

            if (category.includes('fruit') || name.includes('apple') || name.includes('banana') ||
                name.includes('mango') || name.includes('orange')) return '🍎';
            if (category.includes('vegetable') || name.includes('carrot') || name.includes('onion') ||
                name.includes('spinach') || name.includes('cabbage')) return '🥦';
            return '🌾';
        }

                function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function formatPrice(num) {
            return '₱' + parseFloat(num || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        }

        // =============================================
        // INITIALIZE PAGE
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-expand first order items
            const firstToggle = document.querySelector('.items-toggle');
            if (firstToggle) {
                firstToggle.classList.add('open');
                const firstList = firstToggle.nextElementSibling;
                if (firstList) firstList.classList.add('show');
            }

            // Animate order cards on load
            const cards = document.querySelectorAll('.order-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                card.style.transition = `all 0.4s ease ${index * 0.1}s`;

                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 100);
            });

            // Animate stat cards
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(15px)';
                card.style.transition = `all 0.4s ease ${index * 0.08}s`;

                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 50);
            });

            // Check URL params for auto-filter
            const urlParams = new URLSearchParams(window.location.search);
            const statusParam = urlParams.get('status');
            if (statusParam && statusParam !== 'all') {
                const matchBtn = Array.from(document.querySelectorAll('.filter-btn')).find(btn => {
                    return btn.textContent.toLowerCase().includes(statusParam.toLowerCase());
                });
                if (matchBtn) {
                    filterOrders(statusParam, matchBtn);
                }
            }

            // Check URL params for auto-open order detail
            const orderParam = urlParams.get('order');
            if (orderParam) {
                const matchCard = document.querySelector(`.order-card .order-id`);
                // Find matching order card
                document.querySelectorAll('.order-card').forEach(card => {
                    const orderIdEl = card.querySelector('.order-id');
                    if (orderIdEl && orderIdEl.textContent.includes(orderParam)) {
                        const orderId = card.dataset.orderId;
                        if (orderId) {
                            setTimeout(() => {
                                viewOrderDetails(orderId, orderIdEl.textContent);
                            }, 500);
                        }
                    }
                });
            }
        });

        // =============================================
        // CLOSE MODAL ON OUTSIDE CLICK
        // =============================================
        document.getElementById('detailModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                closeDetailModal();
            }
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Escape = Close modal or go home
            if (e.key === 'Escape') {
                const modal = document.getElementById('detailModal');
                if (modal && modal.style.display === 'flex') {
                    closeDetailModal();
                } else {
                    window.location.href = 'User_platform.php';
                }
            }

            // Ctrl+Shift+H = Go home
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'H') {
                e.preventDefault();
                window.location.href = 'User_platform.php';
            }

            // Ctrl+Shift+C = Go to cart
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'C') {
                e.preventDefault();
                window.location.href = 'cart.php';
            }

            // Ctrl+Shift+T = Go to track order
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'T') {
                e.preventDefault();
                window.location.href = 'TrackOrder.php';
            }

            // Number keys 1-6 for quick filter
            if (!e.ctrlKey && !e.metaKey && !e.altKey) {
                const filterMap = {
                    '1': 'all',
                    '2': 'pending',
                    '3': 'processing',
                    '4': 'shipped',
                    '5': 'delivered',
                    '6': 'cancelled'
                };

                if (filterMap[e.key]) {
                    const btns = document.querySelectorAll('.filter-btn');
                    const index = parseInt(e.key) - 1;
                    if (btns[index]) {
                        // Only if not typing in an input
                        if (document.activeElement.tagName !== 'INPUT' && 
                            document.activeElement.tagName !== 'TEXTAREA') {
                            filterOrders(filterMap[e.key], btns[index]);
                        }
                    }
                }
            }
        });

        // =============================================
        // AUTO REFRESH ORDERS (every 60 seconds)
        // =============================================
        let autoRefreshInterval = null;

        function startAutoRefresh() {
            autoRefreshInterval = setInterval(() => {
                // Only refresh if no modal is open
                const modal = document.getElementById('detailModal');
                if (!modal || modal.style.display !== 'flex') {
                    checkForUpdates();
                }
            }, 60000); // 60 seconds
        }

        async function checkForUpdates() {
            try {
                const response = await fetch('MyOrder.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=filter_orders&status=all'
                });

                const data = await response.json();

                if (data.success && data.orders) {
                    const currentCount = document.querySelectorAll('.order-card').length;
                    if (data.orders.length !== currentCount) {
                        showToast('📋 Orders updated! Refreshing...', 'warning');
                        setTimeout(() => location.reload(), 2000);
                    }
                }
            } catch (error) {
                console.error('Auto-refresh error:', error);
            }
        }

        // Start auto refresh
        startAutoRefresh();

        // Stop auto refresh when page is hidden
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                clearInterval(autoRefreshInterval);
            } else {
                startAutoRefresh();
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