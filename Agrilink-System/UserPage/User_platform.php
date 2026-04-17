<?php
// =============================================
// AGRILINK - USER/BUYER MAIN PAGE (FIXED)
// File: /UserPage/user_page.php
// =============================================

session_start();
require_once '../Config/database.php';
require_once '../Config/helpers.php';

// Check if user is logged in as buyer - FIXED session key
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'buyer') {
    header('Location: ../Auth/index.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// =============================================
// HELPER FUNCTIONS FOR THIS PAGE
// =============================================

// Get user information - FIXED
if (!function_exists('get_user_by_id')) {
    function get_user_by_id($user_id) {
        return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
    }
}

// Get cart items count - FIXED table name
if (!function_exists('getCartCount')) {
    function getCartCount($user_id) {
        // Try cart_items first, then user_cart
        try {
            $result = db_select_one("SELECT COUNT(*) as count FROM cart_items WHERE user_id = ?", [$user_id]);
            if ($result && isset($result['count'])) {
                return intval($result['count']);
            }
        } catch (Exception $e) {}
        
        try {
            $result = db_select_one("SELECT COUNT(*) as count FROM user_cart WHERE user_id = ?", [$user_id]);
            if ($result && isset($result['count'])) {
                return intval($result['count']);
            }
        } catch (Exception $e) {}
        
        return 0;
    }
}

// Get popular products - FIXED table name
if (!function_exists('getPopularProducts')) {
    function getPopularProducts($limit = 12) {
        // Try products table first (our standard table)
        try {
            $sql = "SELECT 
                        p.*,
                        p.name as product_name,
                        p.image as image_url,
                        u.full_name as seller_name,
                        sp.business_name
                    FROM products p
                    JOIN users u ON p.seller_id = u.id
                    LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
                    WHERE p.status = 'available' AND p.stock_quantity > 0
                    ORDER BY p.created_at DESC
                    LIMIT ?";
            
            $result = db_select($sql, [$limit]);
            if ($result) return $result;
        } catch (Exception $e) {}
        
        // Fallback: try seller_products table
        try {
            $sql = "SELECT 
                        sp.*,
                        sp.name as product_name,
                        sp.image as image_url,
                        u.full_name as seller_name,
                        sp.business_name
                    FROM seller_products sp
                    JOIN users u ON sp.seller_id = u.id
                    WHERE sp.is_active = 1 AND sp.stock_quantity > 0
                    ORDER BY sp.created_at DESC
                    LIMIT ?";
            
            $result = db_select($sql, [$limit]);
            if ($result) return $result;
        } catch (Exception $e) {}
        
        return [];
    }
}

// Search products - FIXED
if (!function_exists('searchProducts')) {
    function searchProducts($search_query) {
        $search_term = "%" . trim($search_query) . "%";
        
        // Try products table first
        try {
            $sql = "SELECT 
                        p.*,
                        p.name as product_name,
                        p.image as image_url,
                        u.full_name as seller_name,
                        sp.business_name
                    FROM products p
                    JOIN users u ON p.seller_id = u.id
                    LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
                    WHERE p.status = 'available' 
                    AND p.stock_quantity > 0
                    AND (p.name LIKE ? OR p.description LIKE ? OR p.category LIKE ?)
                    ORDER BY p.created_at DESC";
            
            $result = db_select($sql, [$search_term, $search_term, $search_term]);
            if ($result !== null) return $result ?: [];
        } catch (Exception $e) {}
        
        // Fallback: try seller_products
        try {
            $sql = "SELECT 
                        sp.*,
                        sp.name as product_name,
                        sp.image as image_url,
                        u.full_name as seller_name,
                        sp.business_name
                    FROM seller_products sp
                    JOIN users u ON sp.seller_id = u.id
                    WHERE sp.is_active = 1 
                    AND sp.stock_quantity > 0
                    AND (sp.name LIKE ? OR sp.description LIKE ? OR sp.category LIKE ?)
                    ORDER BY sp.created_at DESC";
            
            $result = db_select($sql, [$search_term, $search_term, $search_term]);
            if ($result !== null) return $result ?: [];
        } catch (Exception $e) {}
        
        return [];
    }
}

// Add to cart - FIXED
if (!function_exists('addToCart')) {
    function addToCart($user_id, $product_id, $quantity = 1) {
        // Get product details - try products table first
        $product = null;
        
        try {
            $product = db_select_one(
                "SELECT * FROM products WHERE id = ? AND status = 'available' AND stock_quantity > 0",
                [$product_id]
            );
        } catch (Exception $e) {}
        
        if (!$product) {
            try {
                $product = db_select_one(
                    "SELECT * FROM seller_products WHERE id = ? AND is_active = 1 AND stock_quantity > 0",
                    [$product_id]
                );
            } catch (Exception $e) {}
        }
        
        if (!$product) {
            return ['success' => false, 'message' => 'Product not found or unavailable.'];
        }
        
        // Check requested quantity vs stock
        if ($quantity > intval($product['stock_quantity'])) {
            return ['success' => false, 'message' => 'Not enough stock available.'];
        }
        
        // Try cart_items table first
        $cart_table = 'cart_items';
        $table_exists = true;
        
        try {
            $existing = db_select_one(
                "SELECT * FROM cart_items WHERE user_id = ? AND product_id = ?",
                [$user_id, $product_id]
            );
        } catch (Exception $e) {
            $cart_table = 'user_cart';
            $table_exists = false;
        }
        
        if ($cart_table === 'user_cart') {
            try {
                $existing = db_select_one(
                    "SELECT * FROM user_cart WHERE user_id = ? AND product_id = ?",
                    [$user_id, $product_id]
                );
            } catch (Exception $e) {
                return ['success' => false, 'message' => 'Cart system error.'];
            }
        }
        
        if ($existing) {
            // Update quantity
            $new_qty = intval($existing['quantity']) + $quantity;
            if ($new_qty > intval($product['stock_quantity'])) {
                return ['success' => false, 'message' => 'Cannot add more. Stock limit reached.'];
            }
            
            if ($cart_table === 'cart_items') {
                db_execute("UPDATE cart_items SET quantity = ?, updated_at = NOW() WHERE id = ?", [$new_qty, $existing['id']]);
            } else {
                db_execute("UPDATE user_cart SET quantity = ? WHERE id = ?", [$new_qty, $existing['id']]);
            }
        } else {
            // Insert new cart item
            if ($cart_table === 'cart_items') {
                db_execute(
                    "INSERT INTO cart_items (user_id, product_id, quantity, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())",
                    [$user_id, $product_id, $quantity]
                );
            } else {
                db_execute(
                    "INSERT INTO user_cart (user_id, product_id, product_name, product_price, quantity, seller_id) VALUES (?, ?, ?, ?, ?, ?)",
                    [$user_id, $product_id, $product['name'], $product['price'], $quantity, $product['seller_id']]
                );
            }
        }
        
        return ['success' => true, 'message' => 'Product added to cart successfully!'];
    }
}

// Get product image URL - FIXED
if (!function_exists('getProductImageUrl')) {
    function getProductImageUrl($product) {
        // Check multiple possible image fields
        $image = $product['image_url'] ?? $product['image'] ?? $product['product_image'] ?? null;
        
        if (!empty($image)) {
            // If it's already a full URL
            if (strpos($image, 'http') === 0) {
                return $image;
            }
            // If it's a relative path
            if (file_exists('../uploads/products/' . $image)) {
                return '../uploads/products/' . $image;
            }
            if (file_exists($image)) {
                return $image;
            }
        }
        
        return '../pictures/default-product.jpg';
    }
}

// =============================================
// HANDLE ADD TO CART
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    $product_id = intval($_POST['product_id'] ?? 0);
    $quantity = max(1, intval($_POST['quantity'] ?? 1));
    
    if ($product_id > 0) {
        $result = addToCart($user_id, $product_id, $quantity);
        
        if ($result['success']) {
            $_SESSION['success'] = $result['message'];
        } else {
            $_SESSION['error'] = $result['message'];
        }
    } else {
        $_SESSION['error'] = 'Invalid product.';
    }
    
    header("Location: user_page.php");
    exit();
}

// =============================================
// GET DATA FOR PAGE
// =============================================
$user_info = get_user_by_id($user_id);
$search_query = trim($_GET['search'] ?? '');

if (!empty($search_query)) {
    $popular_products = searchProducts($search_query);
} else {
    $popular_products = getPopularProducts(12);
}

$cart_count = getCartCount($user_id);

// Get user display name
$display_name = 'Customer';
if (!empty($user_info['full_name'])) {
    $name_parts = explode(' ', $user_info['full_name']);
    $display_name = $name_parts[0];
} elseif (!empty($user_info['first_name'])) {
    $display_name = $user_info['first_name'];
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
    <title>AgriLink - Shop Fresh Produce</title>
    <style>
        * {
            margin: 0; padding: 0; box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        html { margin: 0; padding: 0; overflow-x: hidden; }

        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #f9fff7 0%, #ffffff 100%);
            color: #333; padding-top: 70px; margin: 0;
            overflow-x: hidden;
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
        .logo-left .logo-img { height: 50px !important; width: auto !important; object-fit: contain; } /* Force override inline styles */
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
        
        /* Top Navigation */
        .top-nav {
            display: none;
        }

        .action-icon {
            position: relative; cursor: pointer; font-size: 24px;
            color: white; transition: all 0.3s ease;
            padding: 8px; border-radius: 50%; text-decoration: none; display: flex; align-items: center; justify-content: center;
        }
        .action-icon:hover {
            background: rgba(255,255,255,0.2); transform: translateY(-2px);
        }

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
            display: flex; align-items: center; gap: 6px; white-space: nowrap;
        }
        .logout-btn:hover {
            background: white; color: #8AA24A; border-color: white;
        }

        .welcome-user {
            color: #2d501f; font-weight: 600; font-size: 1.1rem; white-space: nowrap;
        }

        /* Hero Section */
        .hero-section {
            background: linear-gradient(rgba(138, 162, 74, 0.3), rgba(103, 139, 4, 0.6)),
                url('../pictures/veg-bg.jpg');
            background-size: cover; background-position: center;
            color: white; padding: 80px 30px; text-align: center;
            margin: 20px 30px; border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .hero-title {
            font-size: 48px; font-weight: 700; margin-bottom: 20px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }
        .hero-subtitle {
            font-size: 20px; margin-bottom: 40px; max-width: 700px;
            margin-left: auto; margin-right: auto; line-height: 1.6;
        }
        .hero-buttons { display: flex; justify-content: center; gap: 20px; flex-wrap: wrap; }
        .hero-btn {
            padding: 15px 40px; border-radius: 30px; font-size: 18px;
            font-weight: 600; cursor: pointer; transition: all 0.3s ease;
            border: none; min-width: 200px; text-decoration: none;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .btn-primary { background: white; color: #305f2a; }
        .btn-primary:hover {
            background: #f9fff7; transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        .btn-secondary-hero {
            background: transparent; color: white; border: 2px solid white;
        }
        .btn-secondary-hero:hover {
            background: white; color: #305f2a; transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }

        /* Options Section */
        .options-section { padding: 60px 30px; text-align: center; }
        .section-title {
            color: #2d501f; font-size: 36px; font-weight: 700; margin-bottom: 40px;
        }
        .options-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 30px; max-width: 1200px; margin: 0 auto;
        }
        .option-card {
            background: white; border-radius: 20px; overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: all 0.3s ease;
            cursor: pointer; border: 3px solid transparent; text-decoration: none;
        }
        .option-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 40px rgba(0,0,0,0.2); border-color: #305f2a;
        }
        .option-image {
            height: 250px; background-size: cover; background-position: center;
            display: flex; align-items: center; justify-content: center; font-size: 100px;
        }
        .fruits-bg {
            background: linear-gradient(rgba(255,87,34,0.8), rgba(255,152,0,0.8)),
                url('https://images.unsplash.com/photo-1610832958506-aa56368176cf?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80');
            background-size: cover; background-position: center;
        }
        .vegetables-bg {
            background: linear-gradient(rgba(76,175,80,0.8), rgba(139,195,74,0.8)),
                url('https://images.unsplash.com/photo-1597362925123-77861d3fbac7?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80');
            background-size: cover; background-position: center;
        }
        .option-info { padding: 30px; }
        .option-title { color: #2d501f; font-size: 32px; font-weight: 700; margin-bottom: 20px; }
        .option-btn {
            background: #305f2a; color: white; border: none;
            padding: 15px 40px; border-radius: 30px; font-size: 18px;
            font-weight: 600; cursor: pointer; transition: all 0.3s ease; width: 100%;
        }
        .option-btn:hover {
            background: #2d501f; transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }

        /* Products Section */
        .products-section { padding: 60px 30px; background: #f9fff7; }
        .products-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px; max-width: 1200px; margin: 0 auto;
        }
        .product-card {
            background: white; border-radius: 15px; overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1); transition: all 0.3s ease;
            border: 2px solid transparent;
            display: flex; flex-direction: column;
        }
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.15); border-color: #305f2a;
        }
        .product-image-container {
            width: 100%; height: 200px; overflow: hidden; background: #f5f5f5;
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
        .product-info { padding: 20px; display: flex; flex-direction: column; flex-grow: 1; }
        .product-name {
            font-size: 18px; font-weight: 600; color: #2d501f;
            margin-bottom: 10px; min-height: 45px;
            overflow: hidden; text-overflow: ellipsis;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
        }
        .product-seller { font-size: 14px; color: #666; margin-bottom: 10px; }
        .product-price { font-size: 22px; font-weight: 700; color: #305f2a; margin-bottom: 15px; }
        .product-stock {
            font-size: 14px; color: #666; margin-bottom: 15px;
            display: flex; align-items: center; gap: 5px; flex-wrap: wrap;
        }
        .in-stock { color: #4CAF50; font-weight: 600; }
        .out-of-stock { color: #F44336; font-weight: 600; }
        .low-stock { color: #ff9800; font-weight: 600; }

        .product-actions { display: flex; gap: 10px; margin-top: auto; }
        .btn-add-cart {
            flex: 1; background: #305f2a; color: white; border: none;
            padding: 12px; border-radius: 8px; font-weight: 600;
            cursor: pointer; transition: all 0.3s;
            display: flex; align-items: center; justify-content: center; gap: 5px;
        }
        .btn-add-cart:hover { background: #2d501f; }
        .btn-add-cart:disabled { background: #cccccc; cursor: not-allowed; }
        .btn-view {
            background: transparent; color: #305f2a; border: 2px solid #305f2a;
            padding: 10px 15px; border-radius: 8px; font-weight: 600;
            cursor: pointer; transition: all 0.3s; text-decoration: none;
            display: flex; align-items: center; justify-content: center;
        }
        .btn-view:hover { background: #305f2a; color: white; }

        /* Messages */
        .message {
            padding: 15px; margin: 20px 30px; border-radius: 8px;
            text-align: center; font-weight: 600; animation: slideDown 0.3s ease;
        }
        .success-message {
            background: #E8F5E9; color: #2E7D32; border: 1px solid #C8E6C9;
        }
        .error-message {
            background: #FFEBEE; color: #C62828; border: 1px solid #FFCDD2;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* No Results */
        .no-results { text-align: center; padding: 60px 20px; color: #666; }
        .no-results h3 { font-size: 24px; margin-bottom: 10px; color: #2d501f; }
        .no-results p { font-size: 16px; margin-bottom: 20px; }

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

        /* Toast Notification */
        .toast {
            position: fixed; bottom: 30px; right: 30px;
            background: #305f2a; color: white; padding: 15px 25px;
            border-radius: 10px; box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            z-index: 10000; display: none; animation: slideUp 0.3s ease;
            font-weight: 600; max-width: 350px;
        }
        .toast.error { background: #c62828; }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Responsive Breakpoints - UPDATED FOR MOBILE */
        @media (max-width: 1024px) {
            .hero-title { font-size: 40px; }
            .options-grid { grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); }
            .products-grid { grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); }
        }

        @media (max-width: 768px) {
            body { padding-top: 160px; } /* Increased to prevent overlap from wrapped header */
            
            .logo-bar { 
                height: auto; 
                flex-direction: column; 
                padding: 15px; 
                gap: 15px; 
            }
            .logo-left { 
                width: 100%; 
                justify-content: center; 
                flex-wrap: wrap; 
            }
            .nav-menu { 
                width: 100%; 
                justify-content: center; 
                margin-left: 0; 
                margin-top: 10px; 
            }
            .search-container { 
                width: 100%; 
                margin: 0; 
            }
            .search-box { 
                max-width: 100%; 
            }
            .logo-right { 
                width: 100%; 
                justify-content: center; 
                gap: 15px; 
                flex-wrap: wrap; 
            }
            
            .hero-section { margin: 10px; padding: 40px 20px; }
            .hero-title { font-size: 32px; }
            .hero-subtitle { font-size: 16px; }
            .hero-buttons { flex-direction: column; align-items: center; }
            .hero-btn { width: 100%; max-width: 350px; margin-bottom: 10px; }
            
            .section-title { font-size: 28px; }
            .options-section, .products-section { padding: 40px 15px; }
            .options-grid { grid-template-columns: 1fr; }
            .option-image { height: 200px; font-size: 80px; }
            
            /* Two columns for products on medium screens */
            .products-grid { grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 15px; }
            .product-image-container { height: 160px; }
            .product-name { font-size: 16px; min-height: 40px; }
            .product-price { font-size: 18px; }
            
            .product-actions { flex-direction: column; } /* Stack buttons to fit card */
            .btn-add-cart, .btn-view { padding: 10px; font-size: 14px; width: 100%; }
        }

        @media (max-width: 480px) {
            body { padding-top: 190px; } /* Extra space for smaller wrapped header */
            
            .logo-bar { padding: 10px; gap: 10px; }
            .logo-left .logo-img { height: 40px !important; }
            .nav-menu { gap: 10px; }
            .nav-menu a { font-size: 14px; }
            
            .action-icon { font-size: 20px; padding: 5px; }
            .logout-btn { padding: 6px 12px; font-size: 12px; }
            
            .hero-section { border-radius: 10px; }
            .hero-title { font-size: 28px; }
            
            /* Keep single column layout for ultra small devices for legibility */
            .products-grid { grid-template-columns: 1fr; } 
            .product-image-container { height: 200px; }
            .product-actions { flex-direction: row; }
            
            .footer { padding: 40px 20px 20px; text-align: center; }
            .footer-content { grid-template-columns: 1fr; gap: 30px; }
            .contact-item { justify-content: center; }
        }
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
            <form method="GET" action="User_platform.php" class="search-box">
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

    <?php if (isset($_SESSION['success'])): ?>
        <div class="message success-message" id="successMessage">
            ✅ <?php echo htmlspecialchars($_SESSION['success']); ?>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="message error-message" id="errorMessage">
            ❌ <?php echo htmlspecialchars($_SESSION['error']); ?>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="hero-section">
        <h1 class="hero-title">Farm Fresh Produce Delivered to Your Door</h1>
        <p class="hero-subtitle">
            Support local farmers and enjoy the freshest fruits and vegetables 
            harvested at peak ripeness.
        </p>
        <div class="hero-buttons">
            <button class="hero-btn btn-primary" onclick="scrollToOptions()">
                🛒 Shop Now
            </button>
            <a href="#products" class="hero-btn btn-secondary-hero">
                📦 View All Products
            </a>
        </div>
    </div>

    <div class="options-section" id="optionsSection">
        <h2 class="section-title">Shop by Category</h2>
        <div class="options-grid">
            <a href="fruits.php" class="option-card">
                <div class="option-image fruits-bg">
                    <span>🍎</span>
                </div>
                <div class="option-info">
                    <h3 class="option-title">Fruits</h3>
                    <button class="option-btn">Browse Fruits</button>
                </div>
            </a>

            <a href="vegetables.php" class="option-card">
                <div class="option-image vegetables-bg">
                    <span>🥦</span>
                </div>
                <div class="option-info">
                    <h3 class="option-title">Vegetables</h3>
                    <button class="option-btn">Browse Vegetables</button>
                </div>
            </a>
        </div>
    </div>

    <div class="products-section" id="products">
        <h2 class="section-title">
            <?php if (!empty($search_query)): ?>
                🔍 Search Results for "<?php echo htmlspecialchars($search_query); ?>"
                <div style="font-size:16px;color:#666;font-weight:400;margin-top:10px;">
                    <?php echo count($popular_products); ?> product<?php echo count($popular_products) !== 1 ? 's' : ''; ?> found
                </div>
            <?php else: ?>
                🌟 Popular Products
            <?php endif; ?>
        </h2>
        
        <?php if (empty($popular_products)): ?>
            <div class="no-results">
                <div style="font-size:64px;margin-bottom:20px;">🔍</div>
                <h3>No products found</h3>
                <p>Try searching for something else or browse our categories.</p>
                <?php if (!empty($search_query)): ?>
                    <a href="user_page.php" class="hero-btn btn-primary" style="margin-top:20px;display:inline-flex;text-decoration:none;">
                        ✖ Clear Search
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="products-grid">
                <?php foreach ($popular_products as $product): 
                    $stock = intval($product['stock_quantity'] ?? 0);
                    $price = floatval($product['price'] ?? 0);
                    $product_name = htmlspecialchars($product['name'] ?? $product['product_name'] ?? 'Unknown Product');
                    $seller_name = htmlspecialchars($product['seller_name'] ?? 'Unknown Seller');
                    $business_name = htmlspecialchars($product['business_name'] ?? '');
                    $unit = htmlspecialchars($product['unit'] ?? 'kg');
                    $image_url = getProductImageUrl($product);
                    $product_id = intval($product['id']);
                ?>
                <div class="product-card">
                    <div class="product-image-container">
                        <img src="<?php echo htmlspecialchars($image_url); ?>" 
                             alt="<?php echo $product_name; ?>" 
                             class="product-image"
                             loading="lazy"
                             onerror="this.parentNode.innerHTML='<div class=\'no-product-image\'>🌾</div>'">
                    </div>
                    <div class="product-info">
                        <div class="product-name" title="<?php echo $product_name; ?>">
                            <?php echo $product_name; ?>
                        </div>
                        <div class="product-seller">
                            👨‍🌾 <?php echo !empty($business_name) ? $business_name : $seller_name; ?>
                        </div>
                        <div class="product-price">
                            ₱<?php echo number_format($price, 2); ?>
                            <span style="font-size:14px;color:#888;font-weight:400;">/<?php echo $unit; ?></span>
                        </div>
                        <div class="product-stock">
                            <?php if ($stock <= 0): ?>
                                <span class="out-of-stock">● Out of Stock</span>
                            <?php elseif ($stock <= 5): ?>
                                <span class="low-stock">● Low Stock</span>
                                <span>(<?php echo $stock; ?> <?php echo $unit; ?> left)</span>
                            <?php else: ?>
                                <span class="in-stock">● In Stock</span>
                                <span>(<?php echo $stock; ?> <?php echo $unit; ?> available)</span>
                            <?php endif; ?>
                        </div>
                        <div class="product-actions">
                            <?php if ($stock > 0): ?>
                                <form method="POST" action="user_page.php" style="display:contents;" class="add-cart-form">
                                    <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                                    <input type="hidden" name="quantity" value="1">
                                    <button type="submit" name="add_to_cart" class="btn-add-cart">
                                        🛒 Add to Cart
                                    </button>
                                </form>
                            <?php else: ?>
                                <button class="btn-add-cart" disabled>🛒 Out of Stock</button>
                            <?php endif; ?>
                            <a href="product_detail.php?id=<?php echo $product_id; ?>" class="btn-view">
                                👁️ View
                            </a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div style="text-align:center;margin-top:30px;">
                <p style="color:#666;font-size:14px;">
                    Showing <?php echo count($popular_products); ?> product<?php echo count($popular_products) !== 1 ? 's' : ''; ?>
                </p>
                <?php if (empty($search_query) && count($popular_products) >= 12): ?>
                    <a href="shop.php" class="hero-btn btn-primary" 
                       style="margin-top:15px;display:inline-flex;text-decoration:none;padding:12px 30px;font-size:16px;">
                        View All Products →
                    </a>
                <?php endif; ?>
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
        // SCROLL TO OPTIONS
        // =============================================
        function scrollToOptions() {
            document.getElementById('optionsSection').scrollIntoView({ behavior: 'smooth' });
        }

        // =============================================
        // TOAST NOTIFICATION
        // =============================================
        function showToast(message, isError = false) {
            const toast = document.getElementById('toast');
            if (!toast) return;
            
            toast.textContent = message;
            toast.className = 'toast' + (isError ? ' error' : '');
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
        // AUTO-HIDE MESSAGES
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-hide success/error messages
            const messages = document.querySelectorAll('.message');
            messages.forEach(msg => {
                setTimeout(() => {
                    msg.style.opacity = '0';
                    msg.style.transition = 'opacity 0.5s ease';
                    setTimeout(() => msg.style.display = 'none', 500);
                }, 4000);
            });

            // Focus search on Ctrl+K
            document.addEventListener('keydown', function(e) {
                if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                    e.preventDefault();
                    document.getElementById('searchInput').focus();
                }
            });
        });

        // =============================================
        // ADD TO CART WITH AJAX (ENHANCEMENT)
        // =============================================
        document.querySelectorAll('.add-cart-form').forEach(form => {
            form.addEventListener('submit', function(e) {
                // Optional: Use AJAX instead of page reload
                // Uncomment below for AJAX cart
                /*
                e.preventDefault();
                const formData = new FormData(this);
                const btn = this.querySelector('.btn-add-cart');
                const originalText = btn.innerHTML;
                
                btn.disabled = true;
                btn.innerHTML = '⏳ Adding...';
                
                fetch('user_page.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.text())
                .then(data => {
                    showToast('✅ Product added to cart!');
                    // Update cart count
                    const cartCount = document.querySelector('.cart-count');
                    if (cartCount) {
                        cartCount.textContent = parseInt(cartCount.textContent || 0) + 1;
                    } else {
                        const cartIcon = document.querySelector('a[href="cart.php"]');
                        if (cartIcon) {
                            const badge = document.createElement('span');
                            badge.className = 'cart-count';
                            badge.textContent = '1';
                            cartIcon.appendChild(badge);
                        }
                    }
                })
                .catch(err => {
                    showToast('❌ Failed to add to cart', true);
                })
                .finally(() => {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                });
                */
                
                // Show loading state for normal form submit
                const btn = this.querySelector('.btn-add-cart');
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '⏳ Adding...';
                }
            });
        });

        // =============================================
        // SEARCH SUGGESTIONS (OPTIONAL ENHANCEMENT)
        // =============================================
        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            let searchTimeout;
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                // Could add live search suggestions here
            });
            
            // Clear search on Escape
            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    this.value = '';
                    this.blur();
                }
            });
        }

        // =============================================
        // LAZY LOAD IMAGES
        // =============================================
        if ('IntersectionObserver' in window) {
            const imageObserver = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        const img = entry.target;
                        if (img.dataset.src) {
                            img.src = img.dataset.src;
                            img.removeAttribute('data-src');
                        }
                        imageObserver.unobserve(img);
                    }
                });
            });

            document.querySelectorAll('.product-image[data-src]').forEach(img => {
                imageObserver.observe(img);
            });
        }

               // =============================================
        // SMOOTH SCROLL FOR ANCHOR LINKS
        // =============================================
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });

        // =============================================
        // BACK TO TOP BUTTON
        // =============================================
        const backToTopBtn = document.createElement('button');
        backToTopBtn.innerHTML = '⬆️';
        backToTopBtn.id = 'backToTop';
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
            if (window.scrollY > 500) {
                backToTopBtn.style.display = 'flex';
            } else {
                backToTopBtn.style.display = 'none';
            }
        });

        // =============================================
        // PRODUCT CARD ANIMATION ON SCROLL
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

            document.querySelectorAll('.product-card').forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                card.style.transition = `all 0.5s ease ${index * 0.05}s`;
                cardObserver.observe(card);
            });
        }

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Ctrl+K = Focus search
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                document.getElementById('searchInput').focus();
            }
            
            // Ctrl+Shift+C = Go to cart
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'C') {
                e.preventDefault();
                window.location.href = 'cart.php';
            }
            
            // Ctrl+Shift+O = Go to orders
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'O') {
                e.preventDefault();
                window.location.href = 'MyOrder.php';
            }
        });
    </script>
</body>
</html>