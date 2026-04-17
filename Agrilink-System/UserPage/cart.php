<?php
// =============================================
// AGRILINK - SHOPPING CART PAGE (FULLY FIXED)
// File: /UserPage/cart.php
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
// HELPER FUNCTIONS - MATCHED TO YOUR ACTUAL DATABASE
// =============================================

// Get user info
function cart_page_get_user($user_id) {
    try {
        return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
    } catch (Exception $e) {
        return null;
    }
}

// Detect cart table - checks actual columns
function cart_page_detect_table() {
    $pdo = Database::getConnection();
    
    // Try 'cart' table first (your database.php uses this)
    try {
        $tables = $pdo->query("SHOW TABLES LIKE 'cart'")->fetchAll();
        if (!empty($tables)) {
            // Get actual column names
            $columns = [];
            $cols_result = $pdo->query("DESCRIBE cart")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cols_result as $col) {
                $columns[] = $col['Field'];
            }
            
            $user_col = in_array('buyer_id', $columns) ? 'buyer_id' : 'user_id';
            return ['table' => 'cart', 'user_col' => $user_col, 'columns' => $columns];
        }
    } catch (Exception $e) {}
    
    // Try 'cart_items' table
    try {
        $tables = $pdo->query("SHOW TABLES LIKE 'cart_items'")->fetchAll();
        if (!empty($tables)) {
            $columns = [];
            $cols_result = $pdo->query("DESCRIBE cart_items")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cols_result as $col) {
                $columns[] = $col['Field'];
            }
            
            $user_col = in_array('buyer_id', $columns) ? 'buyer_id' : 'user_id';
            return ['table' => 'cart_items', 'user_col' => $user_col, 'columns' => $columns];
        }
    } catch (Exception $e) {}
    
    // Try 'user_cart' table
    try {
        $tables = $pdo->query("SHOW TABLES LIKE 'user_cart'")->fetchAll();
        if (!empty($tables)) {
            return ['table' => 'user_cart', 'user_col' => 'user_id', 'columns' => []];
        }
    } catch (Exception $e) {}
    
    return ['table' => 'cart', 'user_col' => 'user_id', 'columns' => []];
}

// Get cart items - FIXED column names
function cart_page_get_items($user_id) {
    $cart = cart_page_detect_table();
    $ct = $cart['table'];
    $uc = $cart['user_col'];
    
    // Try with all joins (categories + seller_profiles)
    try {
        $sql = "SELECT 
                    c.id as cart_id,
                    c.quantity,
                    p.id as product_id,
                    p.name,
                    p.price,
                    p.stock,
                    p.unit,
                    p.category_id,
                    p.image,
                    p.seller_id,
                    p.status,
                    cat.name as category_name,
                    u.full_name as seller_name,
                    sp.business_name
                FROM $ct c
                JOIN products p ON c.product_id = p.id
                JOIN users u ON p.seller_id = u.id
                LEFT JOIN categories cat ON p.category_id = cat.id
                LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
                WHERE c.$uc = ?
                ORDER BY c.id DESC";
        
        $result = db_select($sql, [$user_id]);
        if ($result !== null && $result !== false) return $result ?: [];
    } catch (Exception $e) {
        error_log("Cart items query 1 failed: " . $e->getMessage());
    }
    
    // Fallback without categories and seller_profiles
    try {
        $sql = "SELECT 
                    c.id as cart_id,
                    c.quantity,
                    p.id as product_id,
                    p.name,
                    p.price,
                    p.stock,
                    p.unit,
                    p.category_id,
                    p.image,
                    p.seller_id,
                    p.status,
                    u.full_name as seller_name
                FROM $ct c
                JOIN products p ON c.product_id = p.id
                JOIN users u ON p.seller_id = u.id
                WHERE c.$uc = ?
                ORDER BY c.id DESC";
        
        $result = db_select($sql, [$user_id]);
        if ($result !== null && $result !== false) return $result ?: [];
    } catch (Exception $e) {
        error_log("Cart items query 2 failed: " . $e->getMessage());
    }
    
    // Minimal fallback
    try {
        $sql = "SELECT 
                    c.id as cart_id,
                    c.quantity,
                    c.product_id,
                    p.name,
                    p.price,
                    p.stock,
                    p.image,
                    p.seller_id
                FROM $ct c
                JOIN products p ON c.product_id = p.id
                WHERE c.$uc = ?
                ORDER BY c.id DESC";
        
        $result = db_select($sql, [$user_id]);
        if ($result !== null && $result !== false) return $result ?: [];
    } catch (Exception $e) {
        error_log("Cart items query 3 failed: " . $e->getMessage());
    }
    
    return [];
}

// Get cart count
function cart_page_get_count($user_id) {
    $cart = cart_page_detect_table();
    try {
        $sql = "SELECT COALESCE(SUM(quantity), 0) as total FROM {$cart['table']} WHERE {$cart['user_col']} = ?";
        $result = db_select_one($sql, [$user_id]);
        return intval($result['total'] ?? 0);
    } catch (Exception $e) {
        return 0;
    }
}

// Get product image URL
function cart_page_get_image($product) {
    $image = $product['image'] ?? null;
    if (!empty($image)) {
        if (strpos($image, 'http') === 0) return $image;
        if (file_exists('../uploads/products/' . $image)) return '../uploads/products/' . $image;
        if (file_exists('../pictures/' . $image)) return '../pictures/' . $image;
        if (file_exists($image)) return $image;
    }
    return '../pictures/default-product.jpg';
}

// Update cart item quantity - FIXED stock column
function cart_page_update_item($user_id, $cart_id, $quantity) {
    $cart = cart_page_detect_table();
    $cart_id = intval($cart_id);
    $quantity = intval($quantity);
    
    if ($quantity <= 0) {
        return cart_page_remove_item($user_id, $cart_id);
    }
    
    // Validate stock - FIXED: uses 'stock' not 'stock_quantity'
    try {
        $sql = "SELECT p.stock, p.name FROM {$cart['table']} c 
                JOIN products p ON c.product_id = p.id 
                WHERE c.id = ? AND c.{$cart['user_col']} = ?";
        $item = db_select_one($sql, [$cart_id, $user_id]);
        
        if (!$item) {
            return ['success' => false, 'message' => 'Item not found in cart.'];
        }
        
        $stock = intval($item['stock'] ?? 0);
        if ($quantity > $stock) {
            return ['success' => false, 'message' => 'Only ' . $stock . ' available for ' . ($item['name'] ?? 'this product') . '.'];
        }
    } catch (Exception $e) {
        error_log("Stock check error: " . $e->getMessage());
    }
    
    try {
        $sql = "UPDATE {$cart['table']} SET quantity = ? WHERE id = ? AND {$cart['user_col']} = ?";
        db_execute($sql, [$quantity, $cart_id, $user_id]);
        return ['success' => true, 'message' => 'Cart updated'];
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Failed to update cart: ' . $e->getMessage()];
    }
}

// Remove cart item
function cart_page_remove_item($user_id, $cart_id) {
    $cart = cart_page_detect_table();
    $cart_id = intval($cart_id);
    
    try {
        $sql = "DELETE FROM {$cart['table']} WHERE id = ? AND {$cart['user_col']} = ?";
        db_execute($sql, [$cart_id, $user_id]);
        return ['success' => true, 'message' => 'Item removed from cart'];
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Failed to remove item'];
    }
}

// Clear entire cart
function cart_page_clear($user_id) {
    $cart = cart_page_detect_table();
    try {
        $sql = "DELETE FROM {$cart['table']} WHERE {$cart['user_col']} = ?";
        db_execute($sql, [$user_id]);
        return ['success' => true, 'message' => 'Cart cleared'];
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Failed to clear cart'];
    }
}

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');
    header('Cache-Control: no-cache');
    
    $response = ['success' => false, 'message' => ''];
    
    try {
        switch ($_POST['action']) {
            case 'update_quantity':
                $cart_id = intval($_POST['cart_id'] ?? 0);
                $quantity = intval($_POST['quantity'] ?? 1);
                
                if ($cart_id > 0) {
                    $result = cart_page_update_item($user_id, $cart_id, $quantity);
                    $response = $result;
                    $response['cart_count'] = cart_page_get_count($user_id);
                    $response['cart_items'] = cart_page_get_items($user_id);
                    $total = 0;
                    foreach ($response['cart_items'] as $item) {
                        $total += floatval($item['price']) * intval($item['quantity']);
                    }
                    $response['cart_total'] = $total;
                } else {
                    $response['message'] = 'Invalid cart item.';
                }
                break;
                
            case 'remove_item':
                $cart_id = intval($_POST['cart_id'] ?? 0);
                if ($cart_id > 0) {
                    $result = cart_page_remove_item($user_id, $cart_id);
                    $response = $result;
                    $response['cart_count'] = cart_page_get_count($user_id);
                    $response['cart_items'] = cart_page_get_items($user_id);
                    $total = 0;
                    foreach ($response['cart_items'] as $item) {
                        $total += floatval($item['price']) * intval($item['quantity']);
                    }
                    $response['cart_total'] = $total;
                } else {
                    $response['message'] = 'Invalid cart item.';
                }
                break;
                
            case 'clear_cart':
                $result = cart_page_clear($user_id);
                $response = $result;
                $response['cart_count'] = 0;
                $response['cart_items'] = [];
                $response['cart_total'] = 0;
                break;
                
            default:
                $response['message'] = 'Invalid action';
                break;
        }
    } catch (Exception $e) {
        $response['message'] = 'Server error: ' . $e->getMessage();
        error_log("Cart AJAX error: " . $e->getMessage());
    }
    
    echo json_encode($response);
    exit();
}

// =============================================
// GET PAGE DATA
// =============================================
$user_info = cart_page_get_user($user_id);
$cart_items = cart_page_get_items($user_id);
$cart_count = cart_page_get_count($user_id);

// Calculate totals
$subtotal = 0;
$total_items = 0;
foreach ($cart_items as $item) {
    $subtotal += floatval($item['price']) * intval($item['quantity']);
    $total_items += intval($item['quantity']);
}
$shipping = 0;
$tax = 0;
$grand_total = $subtotal + $shipping + $tax;

// Group items by seller
$grouped_items = [];
foreach ($cart_items as $item) {
    $seller_id = $item['seller_id'] ?? 0;
    $seller_name = $item['business_name'] ?? $item['seller_name'] ?? 'Unknown Seller';
        if (!isset($grouped_items[$seller_id])) {
        $grouped_items[$seller_id] = [
            'seller_name' => $seller_name,
            'items' => []
        ];
    }
    $grouped_items[$seller_id]['items'][] = $item;
}

// Display name
$display_name = 'Customer';
if (!empty($user_info['full_name'])) {
    $name_parts = explode(' ', $user_info['full_name']);
    $display_name = $name_parts[0];
} elseif (!empty($user_info['first_name'])) {
    $display_name = $user_info['first_name'];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Shopping Cart</title>
    <style>
        * {
            margin: 0; padding: 0; box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            min-height: 100vh; background: #f9fff7;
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

        .cart-page {
            max-width: 1200px; margin: 30px auto; padding: 0 30px;
        }

        .cart-header-section {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 30px; flex-wrap: wrap; gap: 15px;
        }
        .cart-title { color: #2d501f; font-size: 32px; font-weight: 700; }
        .cart-subtitle { color: #666; font-size: 16px; margin-top: 5px; }
        .cart-actions-top { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn-clear-cart {
            padding: 10px 20px; background: #ff6b6b; color: white;
            border: none; border-radius: 8px; cursor: pointer;
            font-weight: 600; font-size: 14px; transition: all 0.3s;
            display: flex; align-items: center; gap: 5px;
        }
        .btn-clear-cart:hover { background: #ff5252; transform: translateY(-2px); }
        .btn-continue-shopping {
            padding: 10px 20px; background: rgba(48,95,42,0.1); color: #305f2a;
            border: 2px solid #305f2a; border-radius: 8px; cursor: pointer;
            font-weight: 600; font-size: 14px; transition: all 0.3s;
            text-decoration: none; display: flex; align-items: center; gap: 5px;
        }
        .btn-continue-shopping:hover { background: #305f2a; color: white; }

        .cart-layout {
            display: grid; grid-template-columns: 1fr 380px; gap: 30px;
            align-items: start;
        }

        .cart-items-section {
            background: white; border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            overflow: hidden;
        }

        .seller-group { border-bottom: 2px solid #f0f0f0; }
        .seller-group:last-child { border-bottom: none; }
        .seller-group-header {
            display: flex; align-items: center; gap: 10px;
            padding: 15px 25px; background: #f8faf7;
            border-bottom: 1px solid #e8f0e6;
            font-weight: 600; color: #2d501f; font-size: 16px;
        }

        .cart-item {
            display: flex; align-items: center; gap: 20px;
            padding: 20px 25px; border-bottom: 1px solid #f5f5f5;
            transition: background 0.3s;
        }
        .cart-item:hover { background: #fafffe; }
        .cart-item:last-child { border-bottom: none; }

        .item-image {
            width: 90px; height: 90px; border-radius: 10px;
            overflow: hidden; flex-shrink: 0; background: #f5f5f5;
        }
        .item-image img { width: 100%; height: 100%; object-fit: cover; }
        .item-image-placeholder {
            width: 100%; height: 100%; display: flex;
            align-items: center; justify-content: center;
            font-size: 36px; background: #f0f0f0;
        }

        .item-details { flex: 1; min-width: 0; }
        .item-name {
            font-size: 16px; font-weight: 600; color: #2d501f;
            margin-bottom: 5px; overflow: hidden;
            text-overflow: ellipsis; white-space: nowrap;
        }
        .item-category {
            display: inline-block; background: rgba(48,95,42,0.1);
            color: #305f2a; padding: 2px 10px; border-radius: 12px;
            font-size: 12px; font-weight: 600; margin-bottom: 5px;
        }
        .item-unit-price { font-size: 14px; color: #888; margin-bottom: 5px; }
        .item-stock { font-size: 13px; }
        .stock-ok { color: #4CAF50; }
        .stock-low { color: #ff9800; }
        .stock-out { color: #f44336; }

        .item-quantity {
            display: flex; align-items: center; gap: 0;
            border: 2px solid #e0e0e0; border-radius: 8px;
            overflow: hidden;
        }
        .qty-btn {
            width: 36px; height: 36px; border: none;
            background: #f8f8f8; color: #305f2a; font-size: 18px;
            cursor: pointer; display: flex; align-items: center;
            justify-content: center; transition: all 0.2s; font-weight: 700;
        }
        .qty-btn:hover { background: #305f2a; color: white; }
        .qty-btn:disabled { background: #f0f0f0; color: #ccc; cursor: not-allowed; }
        .qty-value {
            width: 50px; text-align: center; font-size: 16px;
            font-weight: 600; color: #333; border: none;
            border-left: 1px solid #e0e0e0; border-right: 1px solid #e0e0e0;
            padding: 6px 0; background: white;
        }
        .qty-value:focus { outline: none; }

        .item-total { text-align: right; min-width: 100px; }
        .item-total-price { font-size: 18px; font-weight: 700; color: #305f2a; }
        .item-remove {
            background: none; border: none; color: #ff6b6b;
            font-size: 14px; cursor: pointer; margin-top: 5px;
            font-weight: 600; transition: all 0.3s;
            display: flex; align-items: center; gap: 3px;
        }
        .item-remove:hover { color: #ff5252; transform: translateX(3px); }

        .order-summary {
            background: white; border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            padding: 25px; position: sticky; top: 160px;
        }
        .summary-title {
            font-size: 22px; font-weight: 700; color: #2d501f;
            margin-bottom: 20px; padding-bottom: 15px;
            border-bottom: 2px solid #e8f0e6;
        }
        .summary-row {
            display: flex; justify-content: space-between;
            margin-bottom: 12px; font-size: 15px; color: #555;
        }
        .summary-row.total {
            font-size: 20px; font-weight: 700; color: #2d501f;
            margin-top: 15px; padding-top: 15px;
            border-top: 2px solid #305f2a;
        }
        .summary-row .free { color: #4CAF50; font-weight: 600; }

        .promo-section {
            margin: 20px 0; padding: 15px;
            background: #f8faf7; border-radius: 10px;
        }
        .promo-input-group { display: flex; gap: 8px; }
        .promo-input {
            flex: 1; padding: 10px 15px; border: 2px solid #99ad7f;
            border-radius: 8px; font-size: 14px; outline: none;
        }
        .promo-input:focus { border-color: #305f2a; }
        .promo-btn {
            padding: 10px 15px; background: #305f2a; color: white;
            border: none; border-radius: 8px; font-weight: 600;
            cursor: pointer; transition: all 0.3s; font-size: 14px;
        }
        .promo-btn:hover { background: #2d501f; }

        .btn-checkout {
            width: 100%; padding: 16px; background: #305f2a;
            color: white; border: none; border-radius: 10px;
            font-size: 18px; font-weight: 700; cursor: pointer;
            transition: all 0.3s; margin-top: 20px;
            display: flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn-checkout:hover {
            background: #2d501f; transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(48,95,42,0.3);
        }
        .btn-checkout:disabled {
            background: #ccc; cursor: not-allowed; transform: none; box-shadow: none;
        }

        .secure-badge {
            display: flex; align-items: center; justify-content: center;
            gap: 5px; margin-top: 15px; color: #888; font-size: 13px;
        }
        .summary-note {
            background: #fff8e1; border: 1px solid #ffe082;
            border-radius: 8px; padding: 12px; margin-top: 15px;
            font-size: 13px; color: #f57f17;
            display: flex; align-items: flex-start; gap: 8px;
        }

        .empty-cart {
            text-align: center; padding: 80px 30px;
            background: white; border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
        }
        .empty-cart .icon { font-size: 80px; margin-bottom: 20px; }
        .empty-cart h2 { color: #2d501f; font-size: 28px; margin-bottom: 10px; }
        .empty-cart p {
            color: #666; font-size: 16px; margin-bottom: 30px;
            max-width: 400px; margin-left: auto; margin-right: auto;
        }
        .empty-cart .shop-btn {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 15px 40px; background: #305f2a; color: white;
            border: none; border-radius: 10px; font-size: 18px;
            font-weight: 600; cursor: pointer; transition: all 0.3s;
            text-decoration: none;
        }
        .empty-cart .shop-btn:hover {
            background: #2d501f; transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(48,95,42,0.3);
        }

        .toast {
            position: fixed; bottom: 30px; right: 30px;
            background: #305f2a; color: white; padding: 15px 25px;
            border-radius: 10px; box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            z-index: 10000; display: none; font-weight: 600; max-width: 350px;
        }
        .toast.error { background: #c62828; }
        .toast.warning { background: #ff9800; }

        .footer {
            background: #687D1B; color: white; padding: 60px 30px;
            margin-top: 50px;
        }
        .footer-content {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 40px; max-width: 1200px; margin: 0 auto;
        }
        .footer-section { padding: 0 15px; }
        .footer-logo h3 { font-size: 28px; margin-bottom: 15px; color: white; font-weight: 700; }
        .footer-logo p { color: rgba(255,255,255,0.8); line-height: 1.6; font-size: 15px; }
        .footer-links h4 { font-size: 18px; margin-bottom: 20px; color: white; font-weight: 600; }
        .footer-links ul { list-style: none; padding: 0; }
        .footer-links li { margin-bottom: 12px; }
        .footer-links a {
            color: rgba(255,255,255,0.8); text-decoration: none;
            transition: all 0.3s; display: flex; align-items: center; gap: 8px;
        }
        .footer-links a:hover { color: white; }
        .footer-contact h4 { font-size: 18px; margin-bottom: 20px; color: white; font-weight: 600; }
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
            .cart-layout { grid-template-columns: 1fr; }
            .order-summary { position: static; margin-top: 20px; }
        }

        @media (max-width: 768px) {
            .logo-bar {
                flex-wrap: wrap;
                height: auto;
                padding: 15px;
                gap: 15px;
            }
            .logo-left { width: 100%; justify-content: space-between; }
            /* Overriding your inline 200px style for mobile */
            .logo-img { height: 50px !important; width: auto !important; }
            .search-container { width: 100%; margin: 0; order: 3; }
            .search-box { max-width: 100%; }
            .logo-right { width: 100%; justify-content: space-between; order: 2; flex-wrap: wrap; gap: 10px; }
            
            body { padding-top: 180px; }
            
            .cart-page { padding: 0 15px; margin: 15px auto; }
            .cart-header-section { flex-direction: column; align-items: flex-start; gap: 15px; }
            .cart-actions-top { width: 100%; display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
            .btn-clear-cart, .btn-continue-shopping { width: 100%; justify-content: center; }

            .cart-item { padding: 15px; position: relative; }
            .item-total { flex-direction: row; justify-content: space-between; align-items: center; width: 100%; border-top: 1px solid #f0f0f0; margin-top: 15px; padding-top: 15px; }
            .item-remove { margin-top: 0; }
        }

        @media (max-width: 480px) {
            body { padding-top: 210px; }
            .logo-left { flex-direction: column; gap: 10px; align-items: center; }
            .nav-menu { margin-left: 0; }
            .logo-right { justify-content: center; }
            
            .cart-actions-top { grid-template-columns: 1fr; }
            
            .cart-item { flex-direction: column; align-items: center; text-align: center; }
            .item-image { width: 120px; height: 120px; }
            .item-details { min-width: 100%; padding-right: 0; }
            .item-category { margin: 5px auto; }
            
            .item-quantity { width: 100%; justify-content: center; }
            .qty-btn { width: 45px; height: 45px; } /* Larger touch targets */
            .qty-value { width: 60px; height: 45px; }
            
            .item-total { flex-direction: column; gap: 10px; text-align: center; align-items: center; }
            
            .promo-input-group { flex-direction: column; }
            .promo-btn { width: 100%; }
            
            .empty-cart .shop-btn { width: 100%; justify-content: center; }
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
            <form method="GET" action="cart.php" class="search-box">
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
                <span class="cart-count" id="cartCount"><?php echo $cart_count; ?></span>
                <?php else: ?>
                <span class="cart-count" id="cartCount" style="display:none;">0</span>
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

    <div class="cart-page">
        <?php if (empty($cart_items)): ?>
            <div class="empty-cart">
                <div class="icon">🛒</div>
                <h2>Your Cart is Empty</h2>
                <p>Looks like you haven't added any fresh produce yet. Browse our selection and add items to your cart!</p>
                <a href="User_platform.php" class="shop-btn">🛍️ Start Shopping</a>
                <div style="margin-top:20px;display:flex;gap:15px;justify-content:center;flex-wrap:wrap;">
                    <a href="fruits.php" class="btn-continue-shopping">🍎 Browse Fruits</a>
                    <a href="vegetables.php" class="btn-continue-shopping">🥦 Browse Vegetables</a>
                </div>
            </div>
        <?php else: ?>
            <div class="cart-header-section">
                <div>
                    <h1 class="cart-title">🛒 Shopping Cart</h1>
                    <p class="cart-subtitle" id="cartSubtitle">
                        <?php echo $total_items; ?> item<?php echo $total_items !== 1 ? 's' : ''; ?> in your cart
                    </p>
                </div>
                <div class="cart-actions-top">
                    <a href="User_platform.php" class="btn-continue-shopping">🛍️ Continue Shopping</a>
                    <button class="btn-clear-cart" onclick="clearCart()">🗑️ Clear Cart</button>
                </div>
            </div>

            <div class="cart-layout">
                <div class="cart-items-section" id="cartItemsSection">
                    <?php if (!empty($grouped_items)): ?>
                        <?php foreach ($grouped_items as $seller_id => $group): ?>
                        <div class="seller-group" id="seller-group-<?php echo intval($seller_id); ?>">
                            <div class="seller-group-header">
                                👨‍🌾 <?php echo htmlspecialchars($group['seller_name']); ?>
                                <span style="font-weight:400;color:#888;font-size:14px;">
                                    (<?php echo count($group['items']); ?> item<?php echo count($group['items']) !== 1 ? 's' : ''; ?>)
                                </span>
                            </div>
                            
                            <?php foreach ($group['items'] as $item):
                                $item_id = intval($item['cart_id']);
                                $product_id = intval($item['product_id'] ?? 0);
                                $name = htmlspecialchars($item['name'] ?? 'Unknown Product');
                                $price = floatval($item['price'] ?? 0);
                                $qty = intval($item['quantity'] ?? 1);
                                // FIXED: uses 'stock' not 'stock_quantity'
                                $stock = intval($item['stock'] ?? 999);
                                $unit = htmlspecialchars($item['unit'] ?? 'kg');
                                // FIXED: uses 'category_name' from JOIN, not 'category'
                                $category = htmlspecialchars($item['category_name'] ?? 'Produce');
                                $image_url = cart_page_get_image($item);
                                $item_total = $price * $qty;
                                
                                // Stock status
                                $stock_class = 'stock-ok';
                                $stock_text = '✅ In Stock';
                                if ($stock <= 0) {
                                    $stock_class = 'stock-out';
                                    $stock_text = '❌ Out of Stock';
                                } elseif ($stock <= 5) {
                                    $stock_class = 'stock-low';
                                    $stock_text = '⚠️ Only ' . $stock . ' left';
                                }

                                // Check if quantity exceeds stock
                                $qty_warning = '';
                                if ($qty > $stock && $stock > 0) {
                                    $qty_warning = '⚠️ Reduce to ' . $stock;
                                }
                            ?>
                            <div class="cart-item" id="cart-item-<?php echo $item_id; ?>"
                                 data-cart-id="<?php echo $item_id; ?>"
                                 data-price="<?php echo $price; ?>"
                                 data-stock="<?php echo $stock; ?>"
                                 data-name="<?php echo $name; ?>">
                                
                                <div class="item-image">
                                    <img src="<?php echo htmlspecialchars($image_url); ?>" 
                                         alt="<?php echo $name; ?>"
                                         loading="lazy"
                                         onerror="this.parentNode.innerHTML='<div class=\'item-image-placeholder\'>🌾</div>'">
                                </div>
                                
                                <div class="item-details">
                                    <span class="item-category"><?php echo $category; ?></span>
                                    <div class="item-name" title="<?php echo $name; ?>"><?php echo $name; ?></div>
                                    <div class="item-unit-price">₱<?php echo number_format($price, 2); ?> / <?php echo $unit; ?></div>
                                    <div class="item-stock">
                                        <span class="<?php echo $stock_class; ?>"><?php echo $stock_text; ?></span>
                                        <?php if ($qty_warning): ?>
                                            <span style="color:#f44336;font-size:12px;margin-left:8px;"><?php echo $qty_warning; ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="item-quantity">
                                    <button class="qty-btn" 
                                            onclick="updateQty(<?php echo $item_id; ?>, -1)" 
                                            <?php echo $qty <= 1 ? 'disabled' : ''; ?>>−</button>
                                    <input type="number" class="qty-value" id="qty-<?php echo $item_id; ?>"
                                           value="<?php echo $qty; ?>" min="1" max="<?php echo $stock; ?>"
                                           onchange="setQty(<?php echo $item_id; ?>, this.value, <?php echo $stock; ?>)">
                                    <button class="qty-btn" 
                                            onclick="updateQty(<?php echo $item_id; ?>, 1)"
                                            <?php echo $qty >= $stock ? 'disabled' : ''; ?>>+</button>
                                </div>
                                
                                <div class="item-total">
                                    <div class="item-total-price" id="total-<?php echo $item_id; ?>">
                                        ₱<?php echo number_format($item_total, 2); ?>
                                    </div>
                                    <button class="item-remove" 
                                            data-cart-id="<?php echo $item_id; ?>"
                                            data-name="<?php echo $name; ?>"
                                            onclick="removeItem(this)">
                                        🗑️ Remove
                                    </button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="order-summary" id="orderSummary">
                    <h2 class="summary-title">📋 Order Summary</h2>
                    
                    <div class="summary-row">
                        <span>Subtotal (<span id="summaryItemCount"><?php echo $total_items; ?></span> items)</span>
                        <span id="summarySubtotal">₱<?php echo number_format($subtotal, 2); ?></span>
                    </div>
                    <div class="summary-row">
                        <span>Shipping</span>
                        <span class="free" id="summaryShipping">Free</span>
                    </div>
                    <div class="summary-row">
                        <span>Tax</span>
                        <span id="summaryTax">₱0.00</span>
                    </div>
                    <div class="summary-row total">
                        <span>Total</span>
                        <span id="summaryTotal">₱<?php echo number_format($grand_total, 2); ?></span>
                    </div>

                    <div class="promo-section">
                        <label style="font-size:14px;font-weight:600;color:#2d501f;margin-bottom:8px;display:block;">
                            🏷️ Promo Code
                        </label>
                        <div class="promo-input-group">
                            <input type="text" class="promo-input" id="promoInput" 
                                   placeholder="Enter promo code" maxlength="20">
                            <button class="promo-btn" onclick="applyPromo()">Apply</button>
                        </div>
                    </div>
                                        <button class="btn-checkout" id="checkoutBtn" onclick="proceedToCheckout()">
                        ✓ Proceed to Checkout
                    </button>

                    <div class="secure-badge">
                        🔒 Secure Checkout · SSL Encrypted
                    </div>

                    <div class="summary-note">
                        <span>💡</span>
                        <span>Items in your cart are not reserved. Complete your purchase soon to ensure availability.</span>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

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

    <div class="toast" id="toast"></div>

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
            toast.style.opacity = '1';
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
        // FORMAT PRICE HELPER
        // =============================================
        function formatPrice(num) {
            return '₱' + parseFloat(num).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        }

        // =============================================
        // UPDATE QUANTITY (+/- buttons)
        // =============================================
        async function updateQty(cartId, change) {
            const qtyInput = document.getElementById('qty-' + cartId);
            if (!qtyInput) return;
            
            const cartItem = document.getElementById('cart-item-' + cartId);
            const maxStock = parseInt(cartItem?.dataset.stock) || 999;
            let currentQty = parseInt(qtyInput.value) || 1;
            let newQty = currentQty + change;
            
            if (newQty < 1) newQty = 1;
            if (newQty > maxStock) {
                showToast('⚠️ Maximum available: ' + maxStock, 'warning');
                return;
            }
            
            // Optimistic UI update
            qtyInput.value = newQty;
            updateItemTotal(cartId);
            updateQtyButtons(cartId, newQty, maxStock);
            
            try {
                const formData = new FormData();
                formData.append('action', 'update_quantity');
                formData.append('cart_id', cartId);
                formData.append('quantity', newQty);

                const response = await fetch('cart.php', {
                    method: 'POST',
                    body: formData
                });
                
                if (!response.ok) {
                    throw new Error('Server error: HTTP ' + response.status);
                }

                const rawText = await response.text();
                console.log('Update qty response:', rawText.substring(0, 200));

                let data;
                try {
                    data = JSON.parse(rawText);
                } catch (parseError) {
                    // Try to recover JSON from PHP warnings
                    const jsonStart = rawText.indexOf('{');
                    if (jsonStart > 0) {
                        data = JSON.parse(rawText.substring(jsonStart));
                    } else {
                        throw new Error('Invalid server response');
                    }
                }
                
                if (data.success) {
                    updateCartBadge(data.cart_count);
                    updateSummary(data.cart_items, data.cart_total);
                } else {
                    // Revert on failure
                    qtyInput.value = currentQty;
                    updateItemTotal(cartId);
                    updateQtyButtons(cartId, currentQty, maxStock);
                    showToast('❌ ' + (data.message || 'Failed to update'), 'error');
                }
            } catch (error) {
                console.error('Update qty error:', error);
                // Revert on error
                qtyInput.value = currentQty;
                updateItemTotal(cartId);
                updateQtyButtons(cartId, currentQty, maxStock);
                showToast('❌ Error updating cart', 'error');
            }
        }

        // =============================================
        // SET QUANTITY (direct input change)
        // =============================================
        async function setQty(cartId, value, maxStock) {
            let newQty = parseInt(value) || 1;
            
            if (newQty < 1) newQty = 1;
            if (newQty > maxStock) {
                newQty = maxStock;
                showToast('⚠️ Maximum available: ' + maxStock, 'warning');
            }
            
            const qtyInput = document.getElementById('qty-' + cartId);
            if (qtyInput) qtyInput.value = newQty;
            
            updateItemTotal(cartId);
            updateQtyButtons(cartId, newQty, maxStock);
            
            try {
                const formData = new FormData();
                formData.append('action', 'update_quantity');
                formData.append('cart_id', cartId);
                formData.append('quantity', newQty);

                const response = await fetch('cart.php', {
                    method: 'POST',
                    body: formData
                });
                
                if (!response.ok) {
                    throw new Error('Server error: HTTP ' + response.status);
                }

                const rawText = await response.text();
                let data;
                try {
                    data = JSON.parse(rawText);
                } catch (parseError) {
                    const jsonStart = rawText.indexOf('{');
                    if (jsonStart > 0) {
                        data = JSON.parse(rawText.substring(jsonStart));
                    } else {
                        throw new Error('Invalid server response');
                    }
                }
                
                if (data.success) {
                    updateCartBadge(data.cart_count);
                    updateSummary(data.cart_items, data.cart_total);
                } else {
                    showToast('❌ ' + (data.message || 'Failed to update'), 'error');
                }
            } catch (error) {
                console.error('Set qty error:', error);
                showToast('❌ Error updating cart', 'error');
            }
        }

        // =============================================
        // UPDATE +/- BUTTON STATES
        // =============================================
        function updateQtyButtons(cartId, qty, maxStock) {
            const cartItem = document.getElementById('cart-item-' + cartId);
            if (!cartItem) return;
            
            const buttons = cartItem.querySelectorAll('.qty-btn');
            if (buttons[0]) buttons[0].disabled = qty <= 1;
            if (buttons[1]) buttons[1].disabled = qty >= maxStock;
        }

        // =============================================
        // UPDATE SINGLE ITEM TOTAL
        // =============================================
        function updateItemTotal(cartId) {
            const cartItem = document.getElementById('cart-item-' + cartId);
            if (!cartItem) return;
            
            const price = parseFloat(cartItem.dataset.price) || 0;
            const qty = parseInt(document.getElementById('qty-' + cartId)?.value) || 1;
            const total = price * qty;
            
            const totalEl = document.getElementById('total-' + cartId);
            if (totalEl) {
                totalEl.textContent = formatPrice(total);
            }
        }

        // =============================================
        // REMOVE ITEM (FIXED - uses data attributes)
        // =============================================
        async function removeItem(btnElement) {
            const cartId = btnElement.dataset.cartId;
            const itemName = btnElement.dataset.name;
            
            if (!cartId) {
                showToast('❌ Invalid item', 'error');
                return;
            }

            if (!confirm('Remove "' + itemName + '" from your cart?')) return;
            
            const cartItem = document.getElementById('cart-item-' + cartId);
            if (cartItem) {
                cartItem.style.opacity = '0.5';
                cartItem.style.transition = 'opacity 0.3s';
            }
            
            try {
                const formData = new FormData();
                formData.append('action', 'remove_item');
                formData.append('cart_id', cartId);

                const response = await fetch('cart.php', {
                    method: 'POST',
                    body: formData
                });
                
                if (!response.ok) {
                    throw new Error('Server error: HTTP ' + response.status);
                }

                const rawText = await response.text();
                console.log('Remove response:', rawText.substring(0, 200));

                let data;
                try {
                    data = JSON.parse(rawText);
                } catch (parseError) {
                    const jsonStart = rawText.indexOf('{');
                    if (jsonStart > 0) {
                        data = JSON.parse(rawText.substring(jsonStart));
                    } else {
                        throw new Error('Invalid server response');
                    }
                }
                
                if (data.success) {
                    // Animate removal
                    if (cartItem) {
                        cartItem.style.maxHeight = cartItem.scrollHeight + 'px';
                        cartItem.style.transition = 'all 0.4s ease';
                        
                        setTimeout(() => {
                            cartItem.style.maxHeight = '0';
                            cartItem.style.padding = '0 25px';
                            cartItem.style.opacity = '0';
                            cartItem.style.overflow = 'hidden';
                            
                            setTimeout(() => {
                                cartItem.remove();
                                cleanupEmptyGroups();
                                
                                // If cart is now empty, reload page
                                if (!data.cart_items || data.cart_items.length === 0) {
                                    showToast('🗑️ Cart is now empty');
                                    setTimeout(() => location.reload(), 1000);
                                    return;
                                }
                                
                                updateCartBadge(data.cart_count);
                                updateSummary(data.cart_items, data.cart_total);
                            }, 400);
                        }, 50);
                    }
                    
                    showToast('🗑️ "' + itemName + '" removed from cart');
                } else {
                    if (cartItem) cartItem.style.opacity = '1';
                    showToast('❌ ' + (data.message || 'Failed to remove'), 'error');
                }
            } catch (error) {
                console.error('Remove error:', error);
                if (cartItem) cartItem.style.opacity = '1';
                showToast('❌ Error removing item', 'error');
            }
        }

        // =============================================
        // CLEANUP EMPTY SELLER GROUPS
        // =============================================
        function cleanupEmptyGroups() {
            document.querySelectorAll('.seller-group').forEach(group => {
                const items = group.querySelectorAll('.cart-item');
                if (items.length === 0) {
                    group.style.transition = 'all 0.3s ease';
                    group.style.opacity = '0';
                    group.style.maxHeight = '0';
                    setTimeout(() => group.remove(), 300);
                }
            });
        }

        // =============================================
        // CLEAR CART
        // =============================================
        async function clearCart() {
            const itemCount = document.querySelectorAll('.cart-item').length;
            if (itemCount === 0) {
                showToast('⚠️ Cart is already empty', 'warning');
                return;
            }

            if (!confirm('Are you sure you want to remove all ' + itemCount + ' item' + (itemCount !== 1 ? 's' : '') + ' from your cart?')) return;
            
            // Disable button
            const clearBtn = document.querySelector('.btn-clear-cart');
            if (clearBtn) {
                clearBtn.disabled = true;
                clearBtn.innerHTML = '⏳ Clearing...';
            }

            try {
                const formData = new FormData();
                formData.append('action', 'clear_cart');

                const response = await fetch('cart.php', {
                    method: 'POST',
                    body: formData
                });
                
                if (!response.ok) {
                    throw new Error('Server error: HTTP ' + response.status);
                }

                const rawText = await response.text();
                let data;
                try {
                    data = JSON.parse(rawText);
                } catch (parseError) {
                    const jsonStart = rawText.indexOf('{');
                    if (jsonStart > 0) {
                        data = JSON.parse(rawText.substring(jsonStart));
                    } else {
                        throw new Error('Invalid server response');
                    }
                }
                
                if (data.success) {
                    showToast('🗑️ Cart cleared successfully!');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast('❌ ' + (data.message || 'Failed to clear cart'), 'error');
                    if (clearBtn) {
                        clearBtn.disabled = false;
                        clearBtn.innerHTML = '🗑️ Clear Cart';
                    }
                }
            } catch (error) {
                console.error('Clear cart error:', error);
                showToast('❌ Error clearing cart', 'error');
                if (clearBtn)
                                    {
                    clearBtn.disabled = false;
                    clearBtn.innerHTML = '🗑️ Clear Cart';
                }
            }
        }

        // =============================================
        // UPDATE CART COUNT BADGE
        // =============================================
        function updateCartBadge(count) {
            const cartCountEl = document.getElementById('cartCount');
            if (cartCountEl) {
                const num = parseInt(count) || 0;
                cartCountEl.textContent = num;
                cartCountEl.style.display = num > 0 ? 'flex' : 'none';
                
                // Bounce animation
                cartCountEl.style.transform = 'scale(1.5)';
                cartCountEl.style.transition = 'transform 0.3s ease';
                setTimeout(() => {
                    cartCountEl.style.transform = 'scale(1)';
                }, 200);
            }
        }

        // =============================================
        // UPDATE ORDER SUMMARY (FIXED)
        // =============================================
        function updateSummary(cartItems, cartTotal) {
            if (!cartItems || !Array.isArray(cartItems)) return;
            
            let subtotal = 0;
            let totalItems = 0;
            
            cartItems.forEach(item => {
                const price = parseFloat(item.price) || 0;
                const qty = parseInt(item.quantity) || 0;
                subtotal += price * qty;
                totalItems += qty;
            });
            
            // Use server total if provided and valid
            if (cartTotal !== undefined && cartTotal !== null && !isNaN(parseFloat(cartTotal))) {
                subtotal = parseFloat(cartTotal);
            }
            
            // Update summary item count
            const itemCountEl = document.getElementById('summaryItemCount');
            if (itemCountEl) itemCountEl.textContent = totalItems;
            
            // Update subtotal
            const subtotalEl = document.getElementById('summarySubtotal');
            if (subtotalEl) subtotalEl.textContent = formatPrice(subtotal);
            
            // Update total (subtotal + shipping + tax)
            const totalEl = document.getElementById('summaryTotal');
            if (totalEl) totalEl.textContent = formatPrice(subtotal);
            
            // Update cart subtitle
            const subtitleEl = document.getElementById('cartSubtitle');
            if (subtitleEl) {
                subtitleEl.textContent = totalItems + ' item' + (totalItems !== 1 ? 's' : '') + ' in your cart';
            }
            
            // Update checkout button state
            const checkoutBtn = document.getElementById('checkoutBtn');
            if (checkoutBtn) {
                checkoutBtn.disabled = totalItems === 0;
                if (totalItems === 0) {
                    checkoutBtn.innerHTML = '🛒 Cart is Empty';
                } else {
                    checkoutBtn.innerHTML = '✓ Proceed to Checkout (' + formatPrice(subtotal) + ')';
                }
            }
        }

        // =============================================
        // PROMO CODE
        // =============================================
        function applyPromo() {
            const promoInput = document.getElementById('promoInput');
            const code = promoInput?.value.trim().toUpperCase();
            
            if (!code) {
                showToast('⚠️ Please enter a promo code', 'warning');
                promoInput?.focus();
                return;
            }
            
            // Hardcoded promos for now (can connect to backend later)
            const promos = {
                'WELCOME10': { type: 'percent', value: 10, label: '10% off' },
                'FRESH50': { type: 'fixed', value: 50, label: '₱50 off' },
                'AGRILINK20': { type: 'percent', value: 20, label: '20% off' },
                'FREESHIP': { type: 'shipping', value: 0, label: 'Free shipping' }
            };
            
            if (promos[code]) {
                const promo = promos[code];
                const subtotalEl = document.getElementById('summarySubtotal');
                const subtotalText = subtotalEl?.textContent || '₱0.00';
                const subtotal = parseFloat(subtotalText.replace(/[₱,]/g, '')) || 0;
                
                let discount = 0;
                if (promo.type === 'percent') {
                    discount = subtotal * (promo.value / 100);
                } else if (promo.type === 'fixed') {
                    discount = promo.value;
                }
                
                if (discount > subtotal) discount = subtotal;
                const newTotal = subtotal - discount;
                
                // Update total display
                const totalEl = document.getElementById('summaryTotal');
                if (totalEl) totalEl.textContent = formatPrice(newTotal);
                
                // Show discount row
                let discountRow = document.getElementById('discountRow');
                if (!discountRow) {
                    const summaryTotal = document.querySelector('.summary-row.total');
                    if (summaryTotal) {
                        discountRow = document.createElement('div');
                        discountRow.id = 'discountRow';
                        discountRow.className = 'summary-row';
                        discountRow.style.color = '#4CAF50';
                        discountRow.style.fontWeight = '600';
                        summaryTotal.parentNode.insertBefore(discountRow, summaryTotal);
                    }
                }
                if (discountRow) {
                    discountRow.innerHTML = '<span>🏷️ Discount (' + promo.label + ')</span><span>-' + formatPrice(discount) + '</span>';
                }
                
                // Disable promo input
                promoInput.disabled = true;
                promoInput.style.background = '#e8f5e9';
                
                // Change button to remove
                const promoBtn = promoInput.nextElementSibling;
                if (promoBtn) {
                    promoBtn.textContent = '✖ Remove';
                    promoBtn.style.background = '#ff6b6b';
                    promoBtn.onclick = function() {
                        removePromo();
                    };
                }
                
                showToast('✅ Promo code applied! ' + promo.label);
            } else {
                showToast('❌ Invalid promo code: ' + code, 'error');
                promoInput.style.borderColor = '#f44336';
                setTimeout(() => {
                    promoInput.style.borderColor = '#99ad7f';
                }, 2000);
            }
        }

        // Remove promo code
        function removePromo() {
            const promoInput = document.getElementById('promoInput');
            if (promoInput) {
                promoInput.value = '';
                promoInput.disabled = false;
                promoInput.style.background = '';
            }
            
            // Remove discount row
            const discountRow = document.getElementById('discountRow');
            if (discountRow) discountRow.remove();
            
            // Reset button
            const promoBtn = promoInput?.nextElementSibling;
            if (promoBtn) {
                promoBtn.textContent = 'Apply';
                promoBtn.style.background = '#305f2a';
                promoBtn.onclick = function() {
                    applyPromo();
                };
            }
            
            // Recalculate total from items
            const items = document.querySelectorAll('.cart-item');
            let subtotal = 0;
            items.forEach(item => {
                const price = parseFloat(item.dataset.price) || 0;
                const qtyInput = item.querySelector('.qty-value');
                const qty = parseInt(qtyInput?.value) || 1;
                subtotal += price * qty;
            });
            
            const totalEl = document.getElementById('summaryTotal');
            if (totalEl) totalEl.textContent = formatPrice(subtotal);
            
            showToast('🏷️ Promo code removed');
        }

        // =============================================
        // PROCEED TO CHECKOUT
        // =============================================
        function proceedToCheckout() {
            const items = document.querySelectorAll('.cart-item');
            
            if (items.length === 0) {
                showToast('⚠️ Your cart is empty', 'warning');
                return;
            }
            
            // Check for out of stock items
            let hasIssues = false;
            let issueMessages = [];
            
            items.forEach(item => {
                const stock = parseInt(item.dataset.stock) || 0;
                const name = item.dataset.name || 'Unknown';
                const qtyInput = item.querySelector('.qty-value');
                const qty = parseInt(qtyInput?.value) || 1;
                
                if (stock <= 0) {
                    hasIssues = true;
                    issueMessages.push(name + ' is out of stock');
                } else if (qty > stock) {
                    hasIssues = true;
                    issueMessages.push(name + ': only ' + stock + ' available (you have ' + qty + ')');
                }
            });
            
            if (hasIssues) {
                const message = 'Please fix these issues before checkout:\n\n• ' + issueMessages.join('\n• ');
                alert(message);
                showToast('⚠️ Please fix cart issues before checkout', 'warning');
                return;
            }
            
            // Disable button and show loading
            const checkoutBtn = document.getElementById('checkoutBtn');
            if (checkoutBtn) {
                checkoutBtn.disabled = true;
                checkoutBtn.innerHTML = '⏳ Redirecting to checkout...';
            }
            
            // Redirect to checkout
            showToast('✅ Redirecting to checkout...');
            setTimeout(() => {
                window.location.href = 'checkout.php';
            }, 800);
        }

        // =============================================
        // PAGE INITIALIZATION
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            console.log('[Cart] Page loaded');
            console.log('[Cart] Items:', document.querySelectorAll('.cart-item').length);
            console.log('[Cart] Cart count:', document.getElementById('cartCount')?.textContent);

            // Animate cart items on load
            const items = document.querySelectorAll('.cart-item');
            items.forEach((item, index) => {
                item.style.opacity = '0';
                item.style.transform = 'translateX(-20px)';
                item.style.transition = 'all 0.4s ease ' + (index * 0.08) + 's';
                
                setTimeout(() => {
                    item.style.opacity = '1';
                    item.style.transform = 'translateX(0)';
                }, 100);
            });
            
            // Quantity input - prevent non-numeric and handle Enter
            document.querySelectorAll('.qty-value').forEach(input => {
                input.addEventListener('keypress', function(e) {
                    if (!/[0-9]/.test(e.key) && e.key !== 'Enter' && e.key !== 'Backspace' && e.key !== 'Delete' && e.key !== 'Tab') {
                        e.preventDefault();
                    }
                });
                
                input.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        this.blur();
                    }
                });
            });
            
            // Promo input - Enter key
            const promoInput = document.getElementById('promoInput');
            if (promoInput) {
                promoInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        applyPromo();
                    }
                });
                
                // Auto uppercase
                promoInput.addEventListener('input', function() {
                    this.value = this.value.toUpperCase();
                });
            }

            // Update checkout button with total
            const checkoutBtn = document.getElementById('checkoutBtn');
            const totalEl = document.getElementById('summaryTotal');
            if (checkoutBtn && totalEl && items.length > 0) {
                checkoutBtn.innerHTML = '✓ Proceed to Checkout (' + totalEl.textContent + ')';
            }

            // Check for stock issues on load
            let stockIssues = 0;
            items.forEach(item => {
                const stock = parseInt(item.dataset.stock) || 0;
                const qtyInput = item.querySelector('.qty-value');
                const qty = parseInt(qtyInput?.value) || 1;
                
                if (stock <= 0 || qty > stock) {
                    stockIssues++;
                    item.style.borderLeft = '4px solid #f44336';
                }
            });
            
            if (stockIssues > 0) {
                showToast('⚠️ ' + stockIssues + ' item(s) have stock issues. Please review.', 'warning');
            }
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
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
            
            // Ctrl+Enter = Proceed to checkout
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                proceedToCheckout();
            }

            // Delete key = Clear cart (with confirmation)
            if (e.key === 'Delete' && e.shiftKey) {
                e.preventDefault();
                clearCart();
            }
        });

        // =============================================
        // BACK TO TOP BUTTON
        // =============================================
        const backToTopBtn = document.createElement('button');
        backToTopBtn.innerHTML = '⬆️';
        backToTopBtn.title = 'Back to top';
        backToTopBtn.style.cssText = 'position:fixed;bottom:30px;left:30px;width:50px;height:50px;border-radius:50%;background:#305f2a;color:white;border:none;font-size:20px;cursor:pointer;display:none;box-shadow:0 4px 15px rgba(0,0,0,0.2);transition:all 0.3s ease;z-index:9999;align-items:center;justify-content:center;';
        backToTopBtn.addEventListener('click', function() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
        backToTopBtn.addEventListener('mouseenter', function() {
            this.style.transform = 'scale(1.1)';
        });
        backToTopBtn.addEventListener('mouseleave', function() {
            this.style.transform = 'scale(1)';
        });
        document.body.appendChild(backToTopBtn);

        window.addEventListener('scroll', function() {
            backToTopBtn.style.display = window.scrollY > 500 ? 'flex' : 'none';
        });
    </script>
</body>
</html>