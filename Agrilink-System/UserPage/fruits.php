<?php
// =============================================
// AGRILINK - FRUITS BROWSING PAGE (FIXED)
// File: /UserPage/fruits.php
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
// FRUITS-SPECIFIC FUNCTIONS (UNIQUE NAMES)
// These won't conflict with database.php
// =============================================

// Get fruits products
function fruits_get_products() {
    try {
        $sql = "SELECT 
                    p.id,
                    p.id as product_id,
                    p.name,
                    p.description,
                    p.price,
                    p.original_price,
                    p.stock,
                    p.unit,
                    p.image,
                    p.seller_id,
                    p.status,
                    p.is_organic,
                    p.min_order,
                    p.category_id,
                    p.created_at,
                    c.name as category_name,
                    u.full_name as seller_name,
                    u.profile_image as seller_image,
                    sp.business_name
                FROM products p
                JOIN users u ON p.seller_id = u.id
                LEFT JOIN categories c ON p.category_id = c.id
                LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
                WHERE p.status = 'active' 
                AND p.stock > 0
                AND (
                    c.name LIKE '%fruit%' 
                    OR c.name LIKE '%Fruit%' 
                    OR c.name = 'Fruits'
                )
                ORDER BY p.created_at DESC";

        $result = db_select($sql, []);
        return $result ?: [];
    } catch (Exception $e) {
        error_log("fruits_get_products error: " . $e->getMessage());
        return [];
    }
}

// Add to cart - USES YOUR ACTUAL DATABASE FUNCTIONS FROM database.php
function fruits_add_to_cart($user_id, $product_id, $quantity = 1) {
    $product_id = intval($product_id);
    $quantity = max(1, intval($quantity));

    // Step 1: Verify product exists and is active
    $product = db_select_one(
        "SELECT * FROM products WHERE id = ? AND status = 'active'",
        [$product_id]
    );

    if (!$product) {
        return ['success' => false, 'message' => 'Product not found or unavailable.'];
    }

    // Step 2: Check stock
    $stock = intval($product['stock'] ?? 0);
    if ($stock <= 0) {
        return ['success' => false, 'message' => 'Product is out of stock.'];
    }

    // Step 3: Check min_order
    $min_order = intval($product['min_order'] ?? 1);
    if ($quantity < $min_order) {
        return ['success' => false, 'message' => "Minimum order is $min_order " . ($product['unit'] ?? 'kg') . "."];
    }

    if ($quantity > $stock) {
        return ['success' => false, 'message' => "Only $stock " . ($product['unit'] ?? 'kg') . " available."];
    }

    // Step 4: Detect which cart table exists in YOUR database
    $pdo = Database::getConnection();
    $cart_table = null;
    $user_column = 'user_id';

    // Check cart table (from your database.php - it uses 'cart' with 'user_id')
    try {
        $tables = $pdo->query("SHOW TABLES LIKE 'cart'")->fetchAll();
        if (!empty($tables)) {
            // Get actual column names
            $columns = [];
            $cols_result = $pdo->query("DESCRIBE cart")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cols_result as $col) {
                $columns[] = $col['Field'];
            }
            
            $cart_table = 'cart';
            // Your database.php uses 'user_id' for cart table
            if (in_array('buyer_id', $columns)) {
                $user_column = 'buyer_id';
            } else {
                $user_column = 'user_id';
            }
        }
    } catch (Exception $e) {
        error_log("Cart table check (cart): " . $e->getMessage());
    }

    // Check cart_items table
    if (!$cart_table) {
        try {
            $tables = $pdo->query("SHOW TABLES LIKE 'cart_items'")->fetchAll();
            if (!empty($tables)) {
                $cart_table = 'cart_items';
                $user_column = 'user_id';
            }
        } catch (Exception $e) {
            error_log("Cart table check (cart_items): " . $e->getMessage());
        }
    }

    // If no cart table exists, create one
    if (!$cart_table) {
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS cart (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    product_id INT NOT NULL,
                    quantity INT NOT NULL DEFAULT 1,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY unique_cart_item (user_id, product_id),
                    INDEX idx_user (user_id),
                    INDEX idx_product (product_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $cart_table = 'cart';
            $user_column = 'user_id';
            error_log("Created cart table successfully");
        } catch (Exception $e) {
            error_log("Create cart table error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Cart system not available. Please contact support.'];
        }
    }

    error_log("Using cart table: $cart_table, user column: $user_column");

    // Step 5: Check if product already in cart
    try {
        $existing = db_select_one(
            "SELECT * FROM $cart_table WHERE $user_column = ? AND product_id = ?",
            [$user_id, $product_id]
        );

        if ($existing) {
            // Update quantity
            $current_qty = intval($existing['quantity']);
            $new_qty = $current_qty + $quantity;

            if ($new_qty > $stock) {
                return [
                    'success' => false, 
                    'message' => "Cannot add more. You already have $current_qty in cart. Only $stock available."
                ];
            }

            $stmt = $pdo->prepare("UPDATE $cart_table SET quantity = ? WHERE id = ?");
            $stmt->execute([$new_qty, $existing['id']]);

            error_log("Cart updated: item {$existing['id']}, new qty: $new_qty");
            return ['success' => true, 'message' => "Cart updated! Total: $new_qty " . ($product['unit'] ?? 'kg')];
        } else {
            // Insert new item
            $stmt = $pdo->prepare(
                "INSERT INTO $cart_table ($user_column, product_id, quantity, created_at) VALUES (?, ?, ?, NOW())"
            );
            $stmt->execute([$user_id, $product_id, $quantity]);

            error_log("Cart insert: user $user_id, product $product_id, qty $quantity");
            return ['success' => true, 'message' => $product['name'] . ' added to cart!'];
        }
    } catch (PDOException $e) {
        error_log("Cart operation error: " . $e->getMessage());
        error_log("SQL State: " . $e->getCode());
        
        // Handle duplicate key error (race condition)
        if ($e->getCode() == '23000') {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE $cart_table SET quantity = quantity + ? WHERE $user_column = ? AND product_id = ?"
                );
                $stmt->execute([$quantity, $user_id, $product_id]);
                return ['success' => true, 'message' => 'Cart updated!'];
            } catch (Exception $e2) {
                error_log("Cart duplicate fix error: " . $e2->getMessage());
            }
        }
        
        return ['success' => false, 'message' => 'Failed to update cart. Error: ' . $e->getMessage()];
    }
}

// Get cart count - direct PDO to avoid conflicts
function fruits_get_cart_count($user_id) {
    try {
        $pdo = Database::getConnection();

        // Try 'cart' table first (matches your database.php)
        try {
            $tables = $pdo->query("SHOW TABLES LIKE 'cart'")->fetchAll();
            if (!empty($tables)) {
                // Check which user column exists
                $columns = [];
                $cols_result = $pdo->query("DESCRIBE cart")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($cols_result as $col) {
                    $columns[] = $col['Field'];
                }
                
                $user_col = in_array('buyer_id', $columns) ? 'buyer_id' : 'user_id';
                
                $stmt = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) as total FROM cart WHERE $user_col = ?");
                $stmt->execute([$user_id]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                return intval($result['total'] ?? 0);
            }
        } catch (Exception $e) {
            error_log("Cart count (cart table): " . $e->getMessage());
        }

        // Try 'cart_items' table
        try {
            $tables = $pdo->query("SHOW TABLES LIKE 'cart_items'")->fetchAll();
            if (!empty($tables)) {
                $stmt = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) as total FROM cart_items WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                return intval($result['total'] ?? 0);
            }
        } catch (Exception $e) {
            error_log("Cart count (cart_items table): " . $e->getMessage());
        }

    } catch (Exception $e) {
        error_log("Cart count error: " . $e->getMessage());
    }

    return 0;
}

// Get product image URL
function fruits_get_image($product) {
    $image = $product['image'] ?? null;

    if (!empty($image)) {
        if (strpos($image, 'http') === 0) return $image;
        if (file_exists('../uploads/products/' . $image)) return '../uploads/products/' . $image;
        if (file_exists('../pictures/' . $image)) return '../pictures/' . $image;
        if (file_exists($image)) return $image;
    }

    return '../pictures/default-product.jpg';
}

// Get user info
function fruits_get_user($user_id) {
    return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
}

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    // Clean any previous output
    if (ob_get_level()) ob_clean();
    
    header('Content-Type: application/json');
    header('Cache-Control: no-cache, must-revalidate');
    
    $response = ['success' => false, 'message' => '', 'debug' => []];

    try {
        $action = $_POST['action'] ?? '';
        $product_id = intval($_POST['product_id'] ?? 0);
        $quantity = max(1, intval($_POST['quantity'] ?? 1));

       
       
        switch ($action) {
            case 'add_to_cart':
            case 'buy_now':
                if ($product_id <= 0) {
                    $response['message'] = 'Invalid product ID.';
                    break;
                }

                // Use our fruits-specific function (bypasses database.php conflicts)
                $result = fruits_add_to_cart($user_id, $product_id, $quantity);
                
                $response['success'] = $result['success'] ?? false;
                $response['message'] = $result['message'] ?? 'Unknown error';
                $response['cart_count'] = fruits_get_cart_count($user_id);
                
                if ($action === 'buy_now' && $result['success']) {
                    $response['redirect'] = 'checkout.php';
                }
                
                // Debug
                $response['debug']['cart_result'] = $result;
                break;

            default:
                $response['message'] = 'Invalid action: ' . $action;
                break;
        }
    } catch (Exception $e) {
        error_log("Fruits AJAX Error: " . $e->getMessage());
        $response['message'] = 'Server error: ' . $e->getMessage();
        $response['debug']['exception'] = $e->getMessage();
    }

    echo json_encode($response);
    exit();
}

// =============================================
// GET DATA FOR PAGE
// =============================================
$fruits = fruits_get_products();
$cart_count = fruits_get_cart_count($user_id);
$user_info = fruits_get_user($user_id);

// Get display name
$display_name = 'Customer';
if (!empty($user_info['full_name'])) {
    $name_parts = explode(' ', $user_info['full_name']);
    $display_name = $name_parts[0];
} elseif (!empty($_SESSION['full_name'])) {
    $name_parts = explode(' ', $_SESSION['full_name']);
    $display_name = $name_parts[0];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Fresh Fruits</title>
    <style>
        * {
            margin: 0; padding: 0; box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            min-height: 100vh; background: #f9fff7;
            color: #333; padding-top: 70px;
        }

        .logo-bar {
            display: flex; align-items: center; justify-content: space-between;
            padding: 12px 30px; background: #8AA24A;
            position: fixed; top: 0; left: 0; right: 0;
            z-index: 1000; box-shadow: 0 2px 15px rgba(0,0,0,0.1);
            height: 70px;
        }
        .logo-left { display: flex; align-items: center; gap: 20px; flex: 0 0 auto; }
        .logo-left .logo-img { height: 50px; width: auto; object-fit: contain; }
        .logo-right { display: flex; align-items: center; gap: 20px; flex: 0 0 auto; }
        .site-title { margin: 0; font-size: 24px; font-weight: 700; color: white; }

        .nav-menu { display: flex; gap: 25px; margin-left: 15px; align-items: center; }
        .nav-menu a { color: white; text-decoration: none; font-weight: 500; font-size: 16px; transition: all 0.3s ease; }
        .nav-menu a:hover { opacity: 0.8; text-decoration: underline; }
        
        .top-nav {
            display: none;
        }

        .back-button {
            padding: 10px 20px; background: rgba(255,255,255,0.2); color: white;
            border: 2px solid white; border-radius: 8px; cursor: pointer;
            font-size: 16px; font-weight: 600; transition: all 0.3s;
            text-decoration: none; display: inline-flex; align-items: center; gap: 5px;
        }
        .back-button:hover { background: white; color: #8AA24A; transform: translateY(-2px); }

        .search-container { flex: 1; display: flex; justify-content: center; margin: 0 30px; }
        .search-box {
            display: flex; align-items: center; width: 100%; max-width: 350px; 
            background: white; border-radius: 25px; padding: 0 15px; 
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .search-box input {
            flex: 1; border: none; outline: none; font-size: 14px;
            color: #333; background: transparent; padding: 10px;
        }
        .search-btn {
            background: none; border: none; color: #8AA24A;
            font-size: 18px; cursor: pointer; padding: 0;
        }

        .action-icon {
            position: relative; cursor: pointer; font-size: 24px;
            color: white; padding: 8px; border-radius: 50%;
            transition: all 0.3s; text-decoration: none; display: inline-flex; align-items: center;
        }
        .action-icon:hover { opacity: 0.8; transform: translateY(-2px); }
        .logout-btn {
            background: transparent; color: white; border: 1px solid white;
            padding: 6px 12px; border-radius: 20px; font-size: 13px;
            font-weight: 600; cursor: pointer; transition: all 0.3s ease;
            display: flex; align-items: center; gap: 6px;
        }
        .logout-btn:hover { background: white; color: #8AA24A; border-color: white; }
        .user-actions { display: flex; align-items: center; gap: 15px; }
        
        .featured-section { padding: 40px 30px; max-width: 1200px; margin: 0 auto; }
        .featured-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 40px;
        }
        .featured-title { color: #2d501f; font-size: 36px; font-weight: 700; }
        .product-count { color: #666; font-size: 16px; margin-top: 5px; }

        .filter-bar {
            display: flex; gap: 15px; margin-bottom: 30px; flex-wrap: wrap;
            align-items: center;
        }
        .filter-select {
            padding: 10px 15px; border: 2px solid #99ad7f; border-radius: 8px;
            font-size: 14px; background: white; cursor: pointer; font-family: inherit;
        }
        .filter-select:focus { border-color: #305f2a; outline: none; }

        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 30px; margin-bottom: 50px;
        }

        .product-card {
            background: white; border-radius: 15px; overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1); transition: all 0.3s ease;
            border: 2px solid transparent;
        }
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15); border-color: #99ad7f;
        }
        .product-card.hidden { display: none; }

        .product-image-container {
            width: 100%; height: 200px; overflow: hidden; background: #f5f5f5;
            position: relative;
        }
        .product-image {
            width: 100%; height: 100%; object-fit: cover; transition: transform 0.3s;
        }
        .product-card:hover .product-image { transform: scale(1.05); }
        .no-product-image {
            width: 100%; height: 100%; display: flex;
            align-items: center; justify-content: center;
            color: #999; font-size: 48px; background: #f0f0f0;
        }

        .organic-badge {
            position: absolute; top: 10px; left: 10px;
            background: #2e7d32; color: white; padding: 4px 10px;
            border-radius: 12px; font-size: 12px; font-weight: 600;
        }
        .discount-badge {
            position: absolute; top: 10px; right: 10px;
            background: #c62828; color: white; padding: 4px 10px;
            border-radius: 12px; font-size: 12px; font-weight: 600;
        }

        .product-info { padding: 20px; }
        .product-category {
            display: inline-block; background: rgba(48,95,42,0.1);
            color: #305f2a; padding: 5px 12px; border-radius: 20px;
            font-size: 14px; font-weight: 600; margin-bottom: 10px;
        }
        .product-name {
            color: #2d501f; font-size: 20px; font-weight: 700;
            margin-bottom: 5px; overflow: hidden; text-overflow: ellipsis;
            white-space: nowrap;
        }
        .product-seller { color: #666; font-size: 14px; margin-bottom: 12px; }
        .product-price {
            color: #305f2a; font-size: 24px; font-weight: 700; margin-bottom: 5px;
        }
        .product-price .unit { font-size: 14px; color: #888; font-weight: 400; }
        .original-price {
            font-size: 14px; color: #999; text-decoration: line-through; margin-left: 8px;
        }
        .product-stock { color: #666; font-size: 14px; margin-bottom: 15px; }
        .stock-available { color: #4CAF50; font-weight: 600; }
        .stock-low { color: #ff9800; font-weight: 600; }
        .stock-out { color: #f44336; font-weight: 600; }

        .qty-selector {
            display: flex; align-items: center; gap: 8px; margin-bottom: 15px;
        }
        .qty-btn {
            width: 32px; height: 32px; border-radius: 50%;
            border: 2px solid #305f2a; background: white; color: #305f2a;
            font-size: 18px; cursor: pointer; display: flex;
            align-items: center; justify-content: center; transition: all 0.3s;
        }
        .qty-btn:hover { background: #305f2a; color: white; }
        .qty-input {
            width: 50px; text-align: center; border: 2px solid #99ad7f;
            border-radius: 5px; padding: 5px; font-size: 16px; font-weight: 600;
        }
        .qty-input:focus { border-color: #305f2a; outline: none; }

        .product-actions { display: flex; gap: 10px; }
        .product-btn {
            flex: 1; padding: 12px; border-radius: 8px; border: none;
            cursor: pointer; font-weight: 600; transition: all 0.3s ease;
            display: flex; align-items: center; justify-content: center;
            gap: 8px; font-family: inherit; font-size: 14px;
        }
        .btn-cart {
            background: rgba(48,95,42,0.1); color: #305f2a; border: 1px solid #305f2a;
        }
        .btn-cart:hover { background: #305f2a; color: white; }
        .btn-cart:disabled { background: #f0f0f0; color: #999; border-color: #ddd; cursor: not-allowed; }
        .btn-buy { background: #305f2a; color: white; }
        .btn-buy:hover { background: #2d501f; }
        .btn-buy:disabled { background: #999; cursor: not-allowed; }

        .no-results {
            grid-column: 1 / -1; text-align: center; padding: 60px 20px;
        }
        .no-results .icon { font-size: 64px; margin-bottom: 20px; }
        .no-results h3 { color: #2d501f; font-size: 24px; margin-bottom: 10px; }
        .no-results p { color: #666; font-size: 16px; margin-bottom: 20px; }

        .toast {
            position: fixed; bottom: 30px; right: 30px;
            background: #305f2a; color: white; padding: 15px 25px;
            border-radius: 10px; box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            z-index: 10000; display: none; font-weight: 600;
            max-width: 350px; animation: slideUp 0.3s ease;
        }
        .toast.error { background: #c62828; }
        .toast.warning { background: #ff9800; }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Debug panel - REMOVE IN PRODUCTION */
        .debug-panel {
            position: fixed; bottom: 10px; left: 10px;
            background: rgba(0,0,0,0.85); color: #0f0; padding: 10px 15px;
            border-radius: 8px; font-size: 12px; font-family: monospace;
            z-index: 99999; max-width: 400px; max-height: 200px;
            overflow-y: auto; display: none;
        }
        .debug-panel.show { display: block; }

        .footer {
            background: #305f2a; color: white; padding: 60px 30px 30px; margin-top: 50px;
        }
        .footer-content {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 40px; max-width: 1200px; margin: 0 auto;
        }
        .footer-section { padding: 0 15px; }
        .footer-logo h3 { font-size: 28px; margin-bottom: 15px; color: white; }
        .footer-logo p { color: rgba(255,255,255,0.8); line-height: 1.6; }
        .footer-links h4 { font-size: 18px; margin-bottom: 20px; color: white; }
        .footer-links ul { list-style: none; padding: 0; }
        .footer-links li { margin-bottom: 12px; }
        .footer-links a {
            color: rgba(255,255,255,0.8); text-decoration: none;
            transition: color 0.3s; display: flex; align-items: center; gap: 8px;
        }
        .footer-links a:hover { color: white; }
        .footer-contact h4 { font-size: 18px; margin-bottom: 20px; color: white; }
        .contact-item {
            display: flex; align-items: flex-start; gap: 12px; margin-bottom: 15px;
            color: rgba(255,255,255,0.8);
        }
        .contact-item .icon { font-size: 18px; min-width: 24px; }
        .footer-bottom {
            text-align: center; margin-top: 40px; padding-top: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
            color: rgba(255,255,255,0.7); font-size: 14px;
        }

        /* ========================================= */
        /* RESPONSIVE MOBILE CSS FIXES START HERE    */
        /* ========================================= */
        @media (max-width: 1024px) {
            .featured-section { padding: 30px 20px; }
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
            .featured-section { padding: 20px 15px; }
            .featured-header { flex-direction: column; gap: 15px; text-align: center; align-items: center; }
            .featured-title { font-size: 28px; }
            
            .filter-bar { justify-content: center; }
            .products-grid { grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 20px; }
        }

        @media (max-width: 480px) {
            body { padding-top: 210px; }
            .logo-left { flex-direction: column; gap: 10px; align-items: center; }
            .nav-menu { margin-left: 0; }
            .logo-right { justify-content: center; }
            
            .products-grid { grid-template-columns: 1fr; }
            .product-card { max-width: 350px; margin: 0 auto; width: 100%; }
            .product-actions { flex-direction: column; }
            .user-actions { gap: 8px; }
            .action-icon { font-size: 20px; }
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
            <form method="GET" action="fruits.php" class="search-box">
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

    <div class="featured-section">
        <div class="featured-header">
            <div>
                <h1 class="featured-title">🍎 Fresh Fruits</h1>
                <p class="product-count" id="productCount">
                    <?php echo count($fruits); ?> product<?php echo count($fruits) !== 1 ? 's' : ''; ?> available
                </p>
            </div>
            <span class="welcome-user">
                Welcome, <?php echo htmlspecialchars($display_name); ?>!
            </span>
        </div>

        <div class="filter-bar">
            <select class="filter-select" id="sortSelect" onchange="sortProducts()">
                <option value="newest">🕐 Newest First</option>
                <option value="price-low">💰 Price: Low to High</option>
                <option value="price-high">💰 Price: High to Low</option>
                <option value="name-az">🔤 Name: A to Z</option>
                <option value="name-za">🔤 Name: Z to A</option>
            </select>
            <select class="filter-select" id="stockFilter" onchange="filterByStock()">
                <option value="all">📦 All Stock</option>
                <option value="in-stock">✅ In Stock Only</option>
                <option value="low-stock">⚠️ Low Stock</option>
            </select>
        </div>

        <div class="products-grid" id="productsGrid">
            <?php if (empty($fruits)): ?>
                <div class="no-results">
                    <div class="icon">🍎</div>
                    <h3>No fruits available at the moment</h3>
                    <p>Check back later for fresh fruits from our sellers!</p>
                    <a href="User_platform.php" class="back-button" style="display:inline-flex;margin-top:15px;text-decoration:none;">
                        ← Back to Home
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($fruits as $fruit):
                    $product_id = intval($fruit['product_id'] ?? $fruit['id'] ?? 0);
                    $product_name = htmlspecialchars($fruit['name'] ?? 'Unknown Fruit');
                    $product_price = floatval($fruit['price'] ?? 0);
                    $original_price = floatval($fruit['original_price'] ?? 0);
                    $stock = intval($fruit['stock'] ?? 0);
                    $unit = htmlspecialchars($fruit['unit'] ?? 'kg');
                    $category_name = htmlspecialchars($fruit['category_name'] ?? 'Fruits');
                    $seller_name = htmlspecialchars($fruit['seller_name'] ?? 'Unknown Seller');
                    $business_name = htmlspecialchars($fruit['business_name'] ?? '');
                    $image_url = fruits_get_image($fruit);
                    $description = htmlspecialchars($fruit['description'] ?? '');
                    $is_organic = intval($fruit['is_organic'] ?? 0);
                    $min_order = intval($fruit['min_order'] ?? 1);

                    // Stock status
                    $stock_class = 'stock-available';
                    $stock_text = '✅ In Stock';
                    if ($stock <= 0) {
                        $stock_class = 'stock-out';
                        $stock_text = '❌ Out of Stock';
                    } elseif ($stock <= 5) {
                        $stock_class = 'stock-low';
                        $stock_text = '⚠️ Low Stock';
                    }

                    // Discount
                    $has_discount = ($original_price > 0 && $original_price > $product_price);
                    $discount_percent = 0;
                    if ($has_discount) {
                        $discount_percent = round((($original_price - $product_price) / $original_price) * 100);
                    }

                    // Safe name for JS (encode to avoid quote issues)
                    $safe_name = htmlspecialchars($product_name, ENT_QUOTES, 'UTF-8');
                ?>
                <div class="product-card"
                     data-name="<?php echo strtolower($product_name); ?>"
                     data-price="<?php echo $product_price; ?>"
                     data-stock="<?php echo $stock; ?>"
                     data-date="<?php echo $fruit['created_at'] ?? ''; ?>">
                     
                    <a href="product_detail.php?id=<?php echo $product_id; ?>" style="display: block;">
                        <div class="product-image-container">
                            <?php if (!empty($fruit['image'])): ?>
                                <img src="<?php echo htmlspecialchars($image_url); ?>"
                                     alt="<?php echo $safe_name; ?>"
                                     class="product-image"
                                     loading="lazy"
                                     onerror="this.parentNode.innerHTML='<div class=\'no-product-image\'>🍎</div>'">
                            <?php else: ?>
                                <div class="no-product-image">🍎</div>
                            <?php endif; ?>

                            <?php if ($is_organic): ?>
                                <span class="organic-badge">🌿 Organic</span>
                            <?php endif; ?>

                            <?php if ($has_discount): ?>
                                <span class="discount-badge">-<?php echo $discount_percent; ?>%</span>
                            <?php endif; ?>
                        </div>
                    </a>

                    <div class="product-info">
                        <span class="product-category">🍎 <?php echo $category_name; ?></span>
                        
                        <a href="product_detail.php?id=<?php echo $product_id; ?>" style="text-decoration: none; color: inherit;">
                            <h3 class="product-name" title="<?php echo $safe_name; ?>" onmouseover="this.style.color='#2e7d32'" onmouseout="this.style.color=''">
                                <?php echo $product_name; ?>
                            </h3>
                        </a>
                        
                        <p class="product-seller">
                            <a href="seller_profile.php?id=<?php echo $fruit['seller_id'] ?? 0; ?>" style="text-decoration: none; color: inherit;" onmouseover="this.style.color='#2e7d32'" onmouseout="this.style.color=''">
                                👨‍🌾 <?php echo !empty($business_name) ? $business_name : $seller_name; ?>
                            </a>
                        </p>
                        
                        <div class="product-price">
                            ₱<?php echo number_format($product_price, 2); ?>
                            <span class="unit">/ <?php echo $unit; ?></span>
                            <?php if ($has_discount): ?>
                                <span class="original-price">₱<?php echo number_format($original_price, 2); ?></span>
                            <?php endif; ?>
                        </div>
                        <p class="product-stock">
                            <span class="<?php echo $stock_class; ?>"><?php echo $stock_text; ?></span>
                            <?php if ($stock > 0): ?>
                                <span> — <?php echo $stock; ?> <?php echo $unit; ?> available</span>
                            <?php endif; ?>
                        </p>

                        <?php if ($stock > 0): ?>
                        <div class="qty-selector">
                            <button class="qty-btn" onclick="changeQty(<?php echo $product_id; ?>, -1)">−</button>
                            <input type="number" class="qty-input" id="qty-<?php echo $product_id; ?>"
                                   value="<?php echo $min_order; ?>" min="<?php echo $min_order; ?>" max="<?php echo $stock; ?>"
                                   onchange="validateQty(<?php echo $product_id; ?>, <?php echo $stock; ?>, <?php echo $min_order; ?>)">
                            <button class="qty-btn" onclick="changeQty(<?php echo $product_id; ?>, 1)">+</button>
                            <span style="font-size:13px;color:#888;"><?php echo $unit; ?></span>
                        </div>
                        <?php endif; ?>

                        <div class="product-actions">
                            <?php if ($stock > 0): ?>
                                <button class="product-btn btn-cart"
                                        id="cart-btn-<?php echo $product_id; ?>"
                                        data-product-id="<?php echo $product_id; ?>"
                                        data-product-name="<?php echo $safe_name; ?>"
                                        onclick="addToCart(this)">
                                    🛒 Add to Cart
                                </button>
                                <button class="product-btn btn-buy"
                                        id="buy-btn-<?php echo $product_id; ?>"
                                        data-product-id="<?php echo $product_id; ?>"
                                        data-product-name="<?php echo $safe_name; ?>"
                                        onclick="buyNow(this)">
                                    ✓ Buy Now
                                </button>
                            <?php else: ?>
                                <button class="product-btn btn-cart" disabled>🛒 Out of Stock</button>
                                <button class="product-btn btn-buy" disabled>✓ Unavailable</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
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
                    <li><a href="cart.php">🛒 My Cart</a></li>
                </ul>
            </div>
            <div class="footer-section footer-contact">
                <h4>Contact Us</h4>
                <div class="contact-info">
                    <div class="contact-item">
                        <span class="icon">📍</span>
                        <span>Buenavista, Agusan del Norte</span>
                    </div>
                    <div class="contact-item">
                        <span class="icon">📞</span>
                        <span>+63 (XXX) XXX-XXXX</span>
                    </div>
                    <div class="contact-item">
                        <span class="icon">📧</span>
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
        // DEBUG MODE - Set to false in production
        // =============================================
        const DEBUG_MODE = false;

        function debugLog(label, data) {
            if (!DEBUG_MODE) return;
            console.log(`[FRUITS DEBUG] ${label}:`, data);
            
            const panel = document.getElementById('debugPanel');
            if (panel) {
                panel.classList.add('show');
                const time = new Date().toLocaleTimeString();
                panel.innerHTML += `<div>[${time}] ${label}: ${JSON.stringify(data).substring(0, 200)}</div>`;
                panel.scrollTop = panel.scrollHeight;
                
                // Auto-hide after 10 seconds
                setTimeout(() => {
                    panel.classList.remove('show');
                }, 10000);
            }
        }

        // =============================================
        // TOAST NOTIFICATION
        // =============================================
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
        // QUANTITY CONTROLS
        // =============================================
        function changeQty(productId, delta) {
            const input = document.getElementById('qty-' + productId);
            if (!input) return;

            let val = parseInt(input.value) || 1;
            val += delta;

            const min = parseInt(input.min) || 1;
            const max = parseInt(input.max) || 999;

            if (val < min) val = min;
            if (val > max) {
                val = max;
                showToast('⚠️ Maximum available: ' + max, 'warning');
                        }

            input.value = val;
        }

        function validateQty(productId, maxStock, minOrder) {
            const input = document.getElementById('qty-' + productId);
            if (!input) return;

            let val = parseInt(input.value) || minOrder;
            if (val < minOrder) {
                val = minOrder;
                showToast('⚠️ Minimum order: ' + minOrder, 'warning');
            }
            if (val > maxStock) {
                val = maxStock;
                showToast('⚠️ Maximum available: ' + maxStock, 'warning');
            }
            input.value = val;
        }

        // =============================================
        // ADD TO CART (FIXED - uses data attributes)
        // =============================================
        async function addToCart(btnElement) {
            // Get data from button's data attributes
            const productId = btnElement.dataset.productId;
            const productName = btnElement.dataset.productName;

            debugLog('addToCart called', { productId, productName });

            if (!productId || productId === '0') {
                showToast('❌ Invalid product.', 'error');
                debugLog('Invalid product ID', productId);
                return;
            }

            // Get quantity from input
            const qtyInput = document.getElementById('qty-' + productId);
            const quantity = qtyInput ? parseInt(qtyInput.value) || 1 : 1;

            debugLog('Quantity', { quantity, min: qtyInput?.min, max: qtyInput?.max });

            // Disable button and show loading
            btnElement.disabled = true;
            const originalHTML = btnElement.innerHTML;
            btnElement.innerHTML = '⏳ Adding...';

            try {
                // Build form data
                const formData = new FormData();
                formData.append('action', 'add_to_cart');
                formData.append('product_id', productId);
                formData.append('quantity', quantity);

                debugLog('Sending request', {
                    url: 'fruits.php',
                    action: 'add_to_cart',
                    product_id: productId,
                    quantity: quantity
                });

                const response = await fetch('fruits.php', {
                    method: 'POST',
                    body: formData
                });

                debugLog('Response status', response.status);

                // Check HTTP status
                if (!response.ok) {
                    throw new Error('Server error: HTTP ' + response.status);
                }

                // Get raw text first (for debugging)
                const rawText = await response.text();
                debugLog('Raw response', rawText.substring(0, 500));

                // Check if response is empty
                if (!rawText || rawText.trim() === '') {
                    throw new Error('Empty response from server');
                }

                // Try to parse JSON
                let data;
                try {
                    data = JSON.parse(rawText);
                } catch (parseError) {
                    debugLog('JSON Parse Error', {
                        error: parseError.message,
                        rawText: rawText.substring(0, 300)
                    });

                    // Check if there's PHP error output before JSON
                    const jsonStart = rawText.indexOf('{');
                    if (jsonStart > 0) {
                        debugLog('Found JSON at position', jsonStart);
                        debugLog('PHP output before JSON', rawText.substring(0, jsonStart));
                        try {
                            data = JSON.parse(rawText.substring(jsonStart));
                            debugLog('Recovered JSON', data);
                        } catch (e2) {
                            throw new Error('Invalid server response. PHP may have errors. Check console.');
                        }
                    } else {
                        throw new Error('Server returned invalid response: ' + rawText.substring(0, 100));
                    }
                }

                debugLog('Parsed response', data);

                if (data.success) {
                    // Update cart count badge
                    updateCartBadge(data.cart_count);

                    showToast('✅ ' + (data.message || productName + ' added to cart!'));

                    // Reset quantity to minimum
                    if (qtyInput) {
                        qtyInput.value = parseInt(qtyInput.min) || 1;
                    }

                    // Brief green flash on button
                    btnElement.style.background = '#4CAF50';
                    btnElement.style.color = 'white';
                    btnElement.innerHTML = '✅ Added!';

                    setTimeout(() => {
                        btnElement.style.background = '';
                        btnElement.style.color = '';
                        btnElement.innerHTML = originalHTML;
                        btnElement.disabled = false;
                    }, 1500);

                } else {
                    showToast('❌ ' + (data.message || 'Failed to add to cart'), 'error');
                    debugLog('Server returned failure', data);
                    btnElement.disabled = false;
                    btnElement.innerHTML = originalHTML;
                }

                // Show debug info if available
                if (data.debug) {
                    debugLog('Server debug info', data.debug);
                }

            } catch (error) {
                console.error('Add to cart error:', error);
                debugLog('CATCH error', error.message);
                showToast('❌ ' + error.message, 'error');
                btnElement.disabled = false;
                btnElement.innerHTML = originalHTML;
            }
        }

        // =============================================
        // BUY NOW (FIXED - uses data attributes, no implicit event)
        // =============================================
        async function buyNow(btnElement) {
            // Get data from button's data attributes
            const productId = btnElement.dataset.productId;
            const productName = btnElement.dataset.productName;

            debugLog('buyNow called', { productId, productName });

            if (!productId || productId === '0') {
                showToast('❌ Invalid product.', 'error');
                return;
            }

            // Get quantity
            const qtyInput = document.getElementById('qty-' + productId);
            const quantity = qtyInput ? parseInt(qtyInput.value) || 1 : 1;

            // Disable button and show loading
            btnElement.disabled = true;
            const originalHTML = btnElement.innerHTML;
            btnElement.innerHTML = '⏳ Processing...';

            try {
                const formData = new FormData();
                formData.append('action', 'buy_now');
                formData.append('product_id', productId);
                formData.append('quantity', quantity);

                debugLog('Buy now request', {
                    product_id: productId,
                    quantity: quantity
                });

                const response = await fetch('fruits.php', {
                    method: 'POST',
                    body: formData
                });

                debugLog('Response status', response.status);

                if (!response.ok) {
                    throw new Error('Server error: HTTP ' + response.status);
                }

                const rawText = await response.text();
                debugLog('Raw response', rawText.substring(0, 500));

                if (!rawText || rawText.trim() === '') {
                    throw new Error('Empty response from server');
                }

                // Parse JSON (with recovery for PHP warnings)
                let data;
                try {
                    data = JSON.parse(rawText);
                } catch (parseError) {
                    const jsonStart = rawText.indexOf('{');
                    if (jsonStart > 0) {
                        try {
                            data = JSON.parse(rawText.substring(jsonStart));
                        } catch (e2) {
                            throw new Error('Invalid server response');
                        }
                    } else {
                        throw new Error('Server returned: ' + rawText.substring(0, 100));
                    }
                }

                debugLog('Buy now response', data);

                if (data.success) {
                    // Update cart count
                    updateCartBadge(data.cart_count);

                    // Show success message
                    showToast('✅ ' + productName + ' added! Redirecting to checkout...');

                    // Change button to show success
                    btnElement.style.background = '#4CAF50';
                    btnElement.innerHTML = '✅ Redirecting...';

                    // Redirect to checkout after short delay
                    const redirectUrl = data.redirect || 'checkout.php';
                    debugLog('Redirecting to', redirectUrl);

                    setTimeout(() => {
                        window.location.href = redirectUrl;
                    }, 1200);

                } else {
                    showToast('❌ ' + (data.message || 'Failed to process'), 'error');
                    btnElement.disabled = false;
                    btnElement.innerHTML = originalHTML;
                }

            } catch (error) {
                console.error('Buy now error:', error);
                debugLog('Buy now CATCH error', error.message);
                showToast('❌ ' + error.message, 'error');
                btnElement.disabled = false;
                btnElement.innerHTML = originalHTML;
            }
        }

        // =============================================
        // UPDATE CART BADGE
        // =============================================
        function updateCartBadge(count) {
            const cartCountEl = document.getElementById('cartCount');
            if (cartCountEl) {
                const num = parseInt(count) || 0;
                cartCountEl.textContent = num;
                cartCountEl.style.display = num > 0 ? 'flex' : 'none';
                
                // Bounce animation
                cartCountEl.style.transform = 'scale(1.5)';
                setTimeout(() => {
                    cartCountEl.style.transform = 'scale(1)';
                    cartCountEl.style.transition = 'transform 0.3s ease';
                }, 100);
            }
            debugLog('Cart badge updated', count);
        }

        // =============================================
        // SEARCH FRUITS (CLIENT-SIDE)
        // =============================================
        function searchFruits() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase().trim();
            const productCards = document.querySelectorAll('.product-card');
            let visibleCount = 0;

            productCards.forEach(card => {
                const name = card.dataset.name || '';
                const seller = card.querySelector('.product-seller')?.textContent.toLowerCase() || '';

                if (name.includes(searchTerm) || seller.includes(searchTerm) || searchTerm === '') {
                    card.classList.remove('hidden');
                    card.style.display = '';
                    visibleCount++;
                } else {
                    card.classList.add('hidden');
                    card.style.display = 'none';
                }
            });

            // Update count
            const countEl = document.getElementById('productCount');
            if (countEl) {
                countEl.textContent = visibleCount + ' product' + (visibleCount !== 1 ? 's' : '') +
                    (searchTerm ? ' found for "' + searchTerm + '"' : ' available');
            }

            // Show/hide no results message
            const grid = document.getElementById('productsGrid');
            let noResultsEl = document.getElementById('noSearchResults');

            if (visibleCount === 0 && searchTerm) {
                if (!noResultsEl) {
                    noResultsEl = document.createElement('div');
                    noResultsEl.id = 'noSearchResults';
                    noResultsEl.className = 'no-results';
                    noResultsEl.innerHTML = `
                        <div class="icon">🔍</div>
                        <h3>No fruits found for "${searchTerm}"</h3>
                        <p>Try a different search term</p>
                        <button class="back-button" onclick="clearSearch()" style="margin-top:15px;">
                            ✖ Clear Search
                        </button>
                    `;
                    grid.appendChild(noResultsEl);
                }
            } else if (noResultsEl) {
                noResultsEl.remove();
            }
        }

        function clearSearch() {
            document.getElementById('searchInput').value = '';
            searchFruits();
        }

        // =============================================
        // SORT PRODUCTS
        // =============================================
        function sortProducts() {
            const sortBy = document.getElementById('sortSelect').value;
            const grid = document.getElementById('productsGrid');
            const cards = Array.from(grid.querySelectorAll('.product-card'));

            cards.sort((a, b) => {
                switch (sortBy) {
                    case 'price-low':
                        return parseFloat(a.dataset.price) - parseFloat(b.dataset.price);
                    case 'price-high':
                        return parseFloat(b.dataset.price) - parseFloat(a.dataset.price);
                    case 'name-az':
                        return (a.dataset.name || '').localeCompare(b.dataset.name || '');
                    case 'name-za':
                        return (b.dataset.name || '').localeCompare(a.dataset.name || '');
                    case 'newest':
                    default:
                        return (b.dataset.date || '').localeCompare(a.dataset.date || '');
                }
            });

            cards.forEach(card => grid.appendChild(card));
        }

        // =============================================
        // FILTER BY STOCK
        // =============================================
        function filterByStock() {
            const filter = document.getElementById('stockFilter').value;
            const cards = document.querySelectorAll('.product-card');
            let visibleCount = 0;

            cards.forEach(card => {
                const stock = parseInt(card.dataset.stock) || 0;
                let show = true;

                switch (filter) {
                    case 'in-stock':
                        show = stock > 0;
                        break;
                    case 'low-stock':
                        show = stock > 0 && stock <= 5;
                        break;
                    case 'all':
                    default:
                        show = true;
                        break;
                }

                if (show) {
                    card.classList.remove('hidden');
                    card.style.display = '';
                    visibleCount++;
                } else {
                    card.classList.add('hidden');
                    card.style.display = 'none';
                }
            });

            const countEl = document.getElementById('productCount');
            if (countEl) {
                const filterText = filter === 'all' ? 'available' :
                                   filter === 'in-stock' ? 'in stock' : 'low stock';
                countEl.textContent = visibleCount + ' product' + (visibleCount !== 1 ? 's' : '') + ' ' + filterText;
            }
        }

        // =============================================
        // PAGE INITIALIZATION
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            debugLog('Page loaded', {
                fruits_count: document.querySelectorAll('.product-card').length,
                cart_count: document.getElementById('cartCount')?.textContent
            });

            // Search input events
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                // Search on Enter
                searchInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        searchFruits();
                    }
                });

                // Live search as you type (with debounce)
                let searchTimeout;
                searchInput.addEventListener('input', function() {
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(searchFruits, 300);
                });

                // Clear on Escape
                searchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape') {
                        this.value = '';
                        searchFruits();
                        this.blur();
                    }
                });
            }

            // Quantity input - prevent non-numeric input
            document.querySelectorAll('.qty-input').forEach(input => {
                input.addEventListener('keypress', function(e) {
                    if (!/[0-9]/.test(e.key) && e                    .key !== 'Enter' && e.key !== 'Backspace' && e.key !== 'Delete' && e.key !== 'Tab') {
                        e.preventDefault();
                    }
                });

                input.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        this.blur();
                    }
                });
            });

            // Animate cards on load
            const cards = document.querySelectorAll('.product-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                card.style.transition = `all 0.4s ease ${index * 0.05}s`;

                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 100);
            });

            // Test AJAX connectivity on page load
            testAjaxConnection();
        });

        // =============================================
        // TEST AJAX CONNECTION (Debug helper)
        // =============================================
        async function testAjaxConnection() {
            if (!DEBUG_MODE) return;

            try {
                const formData = new FormData();
                formData.append('action', 'test_connection');

                const response = await fetch('fruits.php', {
                    method: 'POST',
                    body: formData
                });

                const rawText = await response.text();
                debugLog('AJAX Test', {
                    status: response.status,
                    contentType: response.headers.get('content-type'),
                    responseLength: rawText.length,
                    startsWithBrace: rawText.trim().startsWith('{'),
                    first100chars: rawText.substring(0, 100)
                });

                // Check if response starts with HTML (PHP error)
                if (rawText.trim().startsWith('<')) {
                    debugLog('⚠️ WARNING', 'Server returning HTML instead of JSON. Possible PHP error.');
                    console.warn('Server is returning HTML. Check PHP error log. Response:', rawText.substring(0, 300));
                }

            } catch (error) {
                debugLog('AJAX Test FAILED', error.message);
                console.error('AJAX connectivity test failed:', error);
            }
        }

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Ctrl+K = Focus search
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                document.getElementById('searchInput')?.focus();
            }

            // Ctrl+Shift+C = Go to cart
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'C') {
                e.preventDefault();
                window.location.href = 'cart.php';
            }

            // Ctrl+Shift+H = Go home
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'H') {
                e.preventDefault();
                window.location.href = 'User_platform.php';
            }

            // Ctrl+D = Toggle debug panel
            if ((e.ctrlKey || e.metaKey) && e.key === 'd') {
                e.preventDefault();
                const panel = document.getElementById('debugPanel');
                if (panel) {
                    panel.classList.toggle('show');
                }
            }
        });

        // =============================================
        // BACK TO TOP BUTTON
        // =============================================
        const backToTopBtn = document.createElement('button');
        backToTopBtn.innerHTML = '⬆️';
        backToTopBtn.title = 'Back to top';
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

        // =============================================
        // SCROLL ANIMATION FOR CARDS
        // =============================================
        if ('IntersectionObserver' in window) {
            const cardObserver = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.opacity = '1';
                        entry.target.style.transform = 'translateY(0)';
                        cardObserver.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.1 });

            document.querySelectorAll('.product-card').forEach(card => {
                cardObserver.observe(card);
            });
        }
    </script>
</body>
</html>