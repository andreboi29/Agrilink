<?php
// =============================================
// AGRILINK - PRODUCT MANAGEMENT (COLUMN-MATCHED)
// File: /SellerPages/product.php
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

// =============================================
// UPLOAD CONFIGURATION
// =============================================
$upload_dir = '../uploads/products/';
$allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$max_file_size = 5 * 1024 * 1024; // 5MB

if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// =============================================
// HELPER FUNCTIONS (MATCHED TO YOUR TABLE)
// =============================================

function getProductStats($seller_id) {
    $stats = ['total' => 0, 'active' => 0, 'sold' => 0, 'categories' => 0];

    $r = db_select_one("SELECT COUNT(*) as c FROM products WHERE seller_id = ?", [$seller_id]);
    $stats['total'] = intval($r['c'] ?? 0);

    // YOUR TABLE USES 'active' NOT 'available'
    $r = db_select_one("SELECT COUNT(*) as c FROM products WHERE seller_id = ? AND status = 'active'", [$seller_id]);
    $stats['active'] = intval($r['c'] ?? 0);

    // Total sold from products table directly
    $r = db_select_one("SELECT COALESCE(SUM(total_sold), 0) as sold FROM products WHERE seller_id = ?", [$seller_id]);
    $stats['sold'] = intval($r['sold'] ?? 0);

    // YOUR TABLE USES category_id NOT category text
    $r = db_select_one(
        "SELECT COUNT(DISTINCT category_id) as c FROM products WHERE seller_id = ? AND category_id IS NOT NULL",
        [$seller_id]
    );
    $stats['categories'] = intval($r['c'] ?? 0);

    return $stats;
}

function getSellerProducts($seller_id, $search = '', $category_id = '', $status = '') {
    $sql = "SELECT p.*, c.name as category_name 
            FROM products p 
            LEFT JOIN categories c ON p.category_id = c.id 
            WHERE p.seller_id = ?";
    $params = [$seller_id];

    if (!empty($search)) {
        $sql .= " AND (p.name LIKE ? OR p.description LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    if (!empty($category_id)) {
        $sql .= " AND p.category_id = ?";
        $params[] = $category_id;
    }
    if (!empty($status)) {
        $sql .= " AND p.status = ?";
        $params[] = $status;
    }

    $sql .= " ORDER BY p.created_at DESC";
    return db_select($sql, $params);
}

function getSellerCategories($seller_id) {
    return db_select(
        "SELECT DISTINCT c.id, c.name 
         FROM products p 
         JOIN categories c ON p.category_id = c.id 
         WHERE p.seller_id = ? 
         ORDER BY c.name",
        [$seller_id]
    );
}

function getAllCategories() {
    return db_select("SELECT * FROM categories ORDER BY name ASC");
}

function getProduct($product_id, $seller_id) {
    return db_select_one(
        "SELECT p.*, c.name as category_name 
         FROM products p 
         LEFT JOIN categories c ON p.category_id = c.id 
         WHERE p.id = ? AND p.seller_id = ?",
        [$product_id, $seller_id]
    );
}

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if (isset($_GET['action'])) {
    header('Content-Type: application/json');

    switch ($_GET['action']) {
        case 'get_product':
            $product_id = intval($_GET['id'] ?? 0);
            if ($product_id) {
                $product = getProduct($product_id, $seller_id);
                echo json_encode(['success' => (bool)$product, 'data' => $product]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Invalid product ID']);
            }
            exit;

        case 'delete_product':
            $product_id = intval($_GET['id'] ?? 0);
            if ($product_id) {
                $product = getProduct($product_id, $seller_id);
                if ($product) {
                    // Delete images
                    foreach (['image', 'image_2', 'image_3'] as $img_col) {
                        if (!empty($product[$img_col]) && file_exists($upload_dir . $product[$img_col])) {
                            unlink($upload_dir . $product[$img_col]);
                        }
                    }
                    $result = db_execute("DELETE FROM products WHERE id = ? AND seller_id = ?", [$product_id, $seller_id]);
                    echo json_encode(['success' => $result]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Product not found']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'Invalid product ID']);
            }
            exit;

        case 'toggle_status':
            $product_id = intval($_GET['id'] ?? 0);
            if ($product_id) {
                $product = getProduct($product_id, $seller_id);
                if ($product) {
                    // YOUR TABLE: 'active' ↔ 'inactive'
                    $new_status = ($product['status'] === 'active') ? 'inactive' : 'active';
                    $result = db_execute(
                        "UPDATE products SET status = ? WHERE id = ? AND seller_id = ?",
                        [$new_status, $product_id, $seller_id]
                    );
                    echo json_encode(['success' => $result, 'new_status' => $new_status]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Product not found']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'Invalid product ID']);
            }
            exit;
    }
}

// =============================================
// HANDLE FORM SUBMISSIONS
// =============================================
// --- ADD PRODUCT ---
if (isset($_POST['add_product'])) {
    $name = trim($_POST['product_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = floatval($_POST['price'] ?? 0);
    $original_price = floatval($_POST['original_price'] ?? 0);
    $category_id = intval($_POST['category_id'] ?? 0);
    $stock = intval($_POST['stock'] ?? 0);
    $unit = trim($_POST['unit'] ?? 'kg');
    $min_order = intval($_POST['min_order'] ?? 1);
    $is_organic = isset($_POST['is_organic']) ? 1 : 0;

    // Validation
    if (empty($name)) {
        $message = '⚠️ Product name is required.';
        $message_type = 'error';
    } elseif ($price <= 0) {
        $message = '⚠️ Price must be greater than 0.';
        $message_type = 'error';
    } elseif ($stock < 0) {
        $message = '⚠️ Stock cannot be negative.';
        $message_type = 'error';
    } elseif ($category_id <= 0) {
        $message = '⚠️ Please select a category.';
        $message_type = 'error';
    } else {
        // Handle image upload
        $image_name = null;
        if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['product_image'];
            $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($file_ext, $allowed_types)) {
                $message = '⚠️ Invalid image type. Allowed: ' . implode(', ', $allowed_types);
                $message_type = 'error';
            } elseif ($file['size'] > $max_file_size) {
                $message = '⚠️ Image too large. Maximum: 5MB';
                $message_type = 'error';
            } else {
                $image_name = 'product_' . $seller_id . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $file_ext;
                if (!move_uploaded_file($file['tmp_name'], $upload_dir . $image_name)) {
                    $image_name = null;
                    $message = '⚠️ Failed to upload image.';
                    $message_type = 'error';
                }
            }
        }

        if ($message_type !== 'error') {
            $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name)) . '-' . time();

            try {
                $sql = "INSERT INTO products (
                            seller_id, category_id, name, slug, description, 
                            price, original_price, unit, stock, min_order,
                            image, status, is_organic, created_at, updated_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, NOW(), NOW())";

                $params = [
                    $seller_id, $category_id, $name, $slug, $description,
                    $price, $original_price > 0 ? $original_price : null, $unit, $stock, $min_order,
                    $image_name, $is_organic
                ];

                $pdo = Database::getConnection();
                $stmt = $pdo->prepare($sql);
                $result = $stmt->execute($params);

                if ($result) {
                    $message = '✅ Product "' . htmlspecialchars($name) . '" added successfully!';
                    $message_type = 'success';
                } else {
                    $message = '❌ Failed to add product.';
                    $message_type = 'error';
                    if ($image_name && file_exists($upload_dir . $image_name)) {
                        unlink($upload_dir . $image_name);
                    }
                }
            } catch (Exception $e) {
                $message = '❌ Database error: ' . $e->getMessage();
                $message_type = 'error';
                if ($image_name && file_exists($upload_dir . $image_name)) {
                    unlink($upload_dir . $image_name);
                }
            }
        }
    }
}

// --- EDIT PRODUCT ---
if (isset($_POST['edit_product'])) {
    $product_id = intval($_POST['product_id'] ?? 0);
    $name = trim($_POST['product_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = floatval($_POST['price'] ?? 0);
    $original_price = floatval($_POST['original_price'] ?? 0);
    $category_id = intval($_POST['category_id'] ?? 0);
    $stock = intval($_POST['stock'] ?? 0);
    $unit = trim($_POST['unit'] ?? 'kg');
    $min_order = intval($_POST['min_order'] ?? 1);
    $status = trim($_POST['status'] ?? 'active');
    $is_organic = isset($_POST['is_organic']) ? 1 : 0;

    $existing = getProduct($product_id, $seller_id);

    if (!$existing) {
        $message = '❌ Product not found.';
        $message_type = 'error';
    } elseif (empty($name)) {
        $message = '⚠️ Product name is required.';
        $message_type = 'error';
    } elseif ($price <= 0) {
        $message = '⚠️ Price must be greater than 0.';
        $message_type = 'error';
    } else {
        $image_name = $existing['image'];

        if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['product_image'];
            $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($file_ext, $allowed_types)) {
                $message = '⚠️ Invalid image type.';
                $message_type = 'error';
            } elseif ($file['size'] > $max_file_size) {
                $message = '⚠️ Image too large. Maximum: 5MB';
                $message_type = 'error';
            } else {
                $new_image = 'product_' . $seller_id . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $file_ext;
                if (move_uploaded_file($file['tmp_name'], $upload_dir . $new_image)) {
                    if ($image_name && file_exists($upload_dir . $image_name)) {
                        unlink($upload_dir . $image_name);
                    }
                    $image_name = $new_image;
                }
            }
        }

        if ($message_type !== 'error') {
            // Auto set out_of_stock if stock is 0
            if ($stock <= 0 && $status === 'active') {
                $status = 'out_of_stock';
            }

            $sql = "UPDATE products SET 
                        name = ?, description = ?, price = ?, original_price = ?,
                        category_id = ?, stock = ?, unit = ?, min_order = ?,
                        image = ?, status = ?, is_organic = ?
                    WHERE id = ? AND seller_id = ?";

            $result = db_execute($sql, [
                $name, $description, $price, $original_price > 0 ? $original_price : null,
                $category_id, $stock, $unit, $min_order,
                $image_name, $status, $is_organic,
                $product_id, $seller_id
            ]);

            if ($result) {
                $message = '✅ Product updated successfully!';
                $message_type = 'success';
            } else {
                $message = '❌ Failed to update product.';
                $message_type = 'error';
            }
        }
    }
}

// --- DELETE PRODUCT (form submission) ---
if (isset($_POST['delete_product'])) {
    $product_id = intval($_POST['product_id'] ?? 0);
    $product = getProduct($product_id, $seller_id);

    if ($product) {
        foreach (['image', 'image_2', 'image_3'] as $img_col) {
            if (!empty($product[$img_col]) && file_exists($upload_dir . $product[$img_col])) {
                unlink($upload_dir . $product[$img_col]);
            }
        }
        $result = db_execute("DELETE FROM products WHERE id = ? AND seller_id = ?", [$product_id, $seller_id]);

        if ($result) {
            $message = '✅ Product deleted successfully!';
            $message_type = 'success';
        } else {
            $message = '❌ Failed to delete product.';
            $message_type = 'error';
        }
    } else {
        $message = '❌ Product not found.';
        $message_type = 'error';
    }
}


// =============================================
// GET DATA FOR PAGE
// =============================================
$search = trim($_GET['search'] ?? '');
$filter_category = trim($_GET['category'] ?? '');
$filter_status = trim($_GET['status'] ?? '');

$products = getSellerProducts($seller_id, $search, $filter_category, $filter_status);
$product_stats = getProductStats($seller_id);
$seller_categories = getSellerCategories($seller_id);
$all_categories = getAllCategories();
$user_info = db_select_one("SELECT * FROM users WHERE id = ?", [$seller_id]);

// Add fallback empty array to prevent warnings
$seller_profile = get_seller_profile($seller_id) ?: [];

// Available units matching your table
$available_units = ['kg', 'g', 'lb', 'piece', 'pack', 'bundle', 'sack', 'crate', 'dozen', 'liter', 'gallon'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Product Management</title>
    <style>
        * {
            margin: 0; padding: 0; box-sizing: border-box;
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
            flex-shrink: 0;
        }
        
        .sidebar-header { margin-bottom: 40px; }

        .seller-info-box {
            background: rgba(48,95,42,0.1); padding: 15px;
            border-radius: 10px; margin-top: 15px; border-left: 4px solid #305f2a;
        }
        .seller-info-name { font-weight: 600; color: #305f2a; margin-bottom: 5px; }
        .seller-info-store { font-size: 14px; color: #666; }

        .nav-section { margin-bottom: 30px; }
        .nav-title {
            color: #888; font-size: 12px; text-transform: uppercase;
            letter-spacing: 1px; margin-bottom: 15px; font-weight: 600;
        }
        .nav-item {
            display: flex; align-items: center; padding: 11px 15px;
            margin-bottom: 6px; color: #555; text-decoration: none;
            border-radius: 8px; transition: all 0.3s;
            border: 1px solid transparent; font-size: 14px;
        }
        .nav-item:hover {
            background: rgba(48,95,42,0.1); color: #305f2a; border-color: #99ad7f;
        }
        .nav-item.active { background: #305f2a; color: white; border-color: #305f2a; }

        .main-content { flex: 1; padding: 25px; overflow-y: auto; width: 100%; }

        /* Page Header */
        .page-header { margin-bottom: 25px; }
        .page-header h1 {
            color: white; font-size: 26px; margin-bottom: 5px;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.2);
        }
        .page-header p { color: rgba(255,255,255,0.8); font-size: 14px; }

        /* Messages */
        .alert-message {
            padding: 14px 20px; border-radius: 10px; margin-bottom: 20px;
            font-weight: 600; animation: slideDown 0.3s ease; font-size: 14px;
        }
        .alert-success { background: rgba(76,175,80,0.15); color: #2e7d32; border: 1px solid #4caf50; }
        .alert-error { background: rgba(244,67,54,0.15); color: #c62828; border: 1px solid #f44336; }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Stats Grid */
        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px; margin-bottom: 25px;
        }
        .stat-card {
            background: rgba(255,255,255,0.95); padding: 18px;
            border-radius: 12px; text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border: 2px solid #99ad7f; transition: transform 0.3s;
        }
        .stat-card:hover { transform: translateY(-3px); }
        .stat-icon { font-size: 26px; margin-bottom: 6px; }
        .stat-number { font-size: 28px; font-weight: bold; color: #305f2a; margin-bottom: 4px; }
        .stat-label { color: #666; font-size: 13px; }

        /* Toolbar */
        .toolbar {
            background: rgba(255,255,255,0.95); padding: 18px;
            border-radius: 12px; margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex; justify-content: space-between;
            align-items: center; flex-wrap: wrap; gap: 12px;
        }
        .toolbar-left { display: flex; gap: 10px; flex-wrap: wrap; flex: 1; }
        .toolbar-right { display: flex; gap: 10px; }

        .search-input, .filter-select {
            padding: 9px 14px; border: 2px solid #99ad7f;
            border-radius: 8px; font-size: 13px; font-family: inherit;
            transition: border-color 0.3s;
        }
        .search-input { min-width: 180px; }
        .search-input:focus, .filter-select:focus { border-color: #305f2a; outline: none; }
        .filter-select { background: white; cursor: pointer; }

        .btn {
            padding: 9px 18px; border: none; border-radius: 8px;
            font-size: 13px; font-weight: 600; cursor: pointer;
            transition: all 0.3s; font-family: inherit;
            display: inline-flex; align-items: center; gap: 5px;
        }
        .btn-primary { background: #305f2a; color: white; }
        .btn-primary:hover { background: #44742e; transform: translateY(-2px); }
        .btn-secondary { background: #666; color: white; }
        .btn-secondary:hover { background: #555; }
        .btn-danger { background: #f44336; color: white; }
        .btn-danger:hover { background: #d32f2f; }
        .btn-warning { background: #ff9800; color: white; }
        .btn-warning:hover { background: #f57c00; }
        .btn-sm { padding: 6px 12px; font-size: 12px; }

        /* Products Grid */
        .products-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(270px, 1fr));
            gap: 20px; margin-bottom: 25px;
        }

        .product-card {
            background: rgba(255,255,255,0.95); border-radius: 12px;
            overflow: hidden; box-shadow: 0 2px 15px rgba(0,0,0,0.08);
            transition: all 0.3s ease; border: 2px solid transparent;
        }
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            border-color: #99ad7f;
        }

        .product-image-container {
            width: 100%; height: 190px; overflow: hidden;
            background: #f5f5f5; position: relative;
        }
        .product-image {
            width: 100%; height: 100%; object-fit: cover; transition: transform 0.3s;
        }
        .product-card:hover .product-image { transform: scale(1.05); }
        .no-image {
            width: 100%; height: 100%; display: flex;
            align-items: center; justify-content: center;
            color: #999; font-size: 48px; background: #f0f0f0;
        }

        .product-status-badge {
            position: absolute; top: 10px; right: 10px;
            padding: 4px 10px; border-radius: 20px;
            font-size: 11px; font-weight: 600; text-transform: uppercase;
        }
        .badge-active { background: #e8f5e9; color: #2e7d32; }
        .badge-inactive { background: #ffebee; color: #c62828; }
        .badge-out_of_stock { background: #fff3e0; color: #e65100; }
        .badge-pending { background: #e3f2fd; color: #1565c0; }

        .organic-badge {
            position: absolute; top: 10px; left: 10px;
            background: #2e7d32; color: white; padding: 3px 8px;
            border-radius: 12px; font-size: 11px; font-weight: 600;
        }

        .product-details { padding: 18px; }
        .product-name {
            font-size: 16px; font-weight: 600; color: #2d501f;
            margin-bottom: 6px; white-space: nowrap;
            overflow: hidden; text-overflow: ellipsis;
        }
        .product-category {
            font-size: 12px; color: #888; margin-bottom: 8px;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .product-price { font-size: 20px; font-weight: 700; color: #305f2a; margin-bottom: 4px; }
        .product-original-price {
            font-size: 13px; color: #999; text-decoration: line-through; margin-left: 8px;
        }
        .product-stock { font-size: 13px; color: #666; margin-bottom: 12px; }
        .stock-low { color: #f44336; font-weight: 600; }
        .stock-ok { color: #4caf50; }
        .stock-out { color: #e65100; font-weight: 600; }

        .product-actions {
            display: flex; gap: 6px; flex-wrap: wrap;
            padding-top: 12px; border-top: 1px solid #eee;
        }

        /* Empty State */
        .empty-state {
            text-align: center; padding: 50px 20px;
            background: rgba(255,255,255,0.95); border-radius: 12px;
        }
        .empty-state .icon { font-size: 60px; margin-bottom: 15px; }
        .empty-state h3 { color: #305f2a; margin-bottom: 8px; font-size: 20px; }
        .empty-state p { color: #666; margin-bottom: 18px; font-size: 14px; }

        /* Modal */
        .modal-overlay {
            display: none; position: fixed; top: 0; left: 0;
            width: 100%; height: 100%; background: rgba(0,0,0,0.5);
            z-index: 3000; /* Adjusted to be higher than logo bar */
            align-items: center; justify-content: center;
        }
        .modal-content {
            background: white; padding: 28px; border-radius: 15px;
            width: 90%; max-width: 600px; max-height: 90vh;
            overflow-y: auto; box-shadow: 0 5px 30px rgba(0,0,0,0.3);
            animation: slideUp 0.3s ease;
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .modal-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 20px; padding-bottom: 12px; border-bottom: 2px solid #305f2a;
        }
        .modal-header h2 { color: #305f2a; margin: 0; font-size: 20px; }
        .close-modal {
            background: none; border: none; font-size: 28px;
            cursor: pointer; color: #666; transition: color 0.3s;
        }
        .close-modal:hover { color: #c62828; }

        .form-group { margin-bottom: 16px; }
        .form-group label {
            display: block; margin-bottom: 6px; color: #305f2a;
            font-weight: 600; font-size: 13px;
        }
        .form-group label .required { color: #c62828; }
        .form-control {
            width: 100%; padding: 10px 12px; border: 2px solid #ddd;
            border-radius: 8px; font-size: 14px; font-family: inherit;
            transition: border-color 0.3s;
        }
        .form-control:focus {
            border-color: #305f2a; outline: none;
            box-shadow: 0 0 0 3px rgba(48,95,42,0.1);
        }
        textarea.form-control { min-height: 80px; resize: vertical; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .form-hint { font-size: 11px; color: #888; margin-top: 3px; }

        .form-actions {
            display: flex; gap: 10px; justify-content: flex-end;
            margin-top: 20px; padding-top: 15px; border-top: 1px solid #eee;
        }

        /* Checkbox */
        .checkbox-group {
            display: flex; align-items: center; gap: 8px; margin-bottom: 12px;
        }
        .checkbox-group input[type="checkbox"] {
            width: 18px; height: 18px; accent-color: #305f2a; cursor: pointer;
        }
        .checkbox-group label { cursor: pointer; font-size: 14px; color: #333; }

        /* Image Preview */
        .image-preview {
            max-width: 180px; max-height: 130px; border-radius: 8px;
            border: 2px solid #99ad7f; display: none; object-fit: cover; margin-top: 8px;
        }
        .file-info { font-size: 11px; color: #888; margin-top: 4px; }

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
            .toolbar { flex-direction: column; }
            .toolbar-left { width: 100%; }
            .search-input { width: 100%; min-width: unset; }
            .products-grid { grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); }
            .form-row { grid-template-columns: 1fr; }
            .modal-content { width: 95%; padding: 20px; }
        }

        @media (max-width: 480px) {
            .products-grid { grid-template-columns: 1fr; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .stat-number { font-size: 22px; }
            .product-actions { flex-direction: column; }
            .product-actions .btn { width: 100%; justify-content: center; }
            .form-actions { flex-direction: column; }
            .form-actions .btn { width: 100%; justify-content: center; }
        }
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
                <div class="seller-info-box">
                    <div class="seller-info-name">
                        <?php echo htmlspecialchars($user_info['full_name'] ?? $_SESSION['full_name'] ?? 'Seller'); ?>
                    </div>
                    <div class="seller-info-store">
                        <?php echo htmlspecialchars($seller_profile['business_name'] ?? $user_info['store_name'] ?? 'AgriLink Seller'); ?>
                    </div>
                </div>
            </div>

            <div class="nav-section">
                <div class="nav-title">Menu</div>
                <a href="seller_dashboard.php" class="nav-item">📊 Dashboard</a>
                <a href="profile.php" class="nav-item">👤 My Profile</a>
                <a href="product.php" class="nav-item active">📦 Products</a>
                <a href="orders.php" class="nav-item">📋 Orders</a>
                <a href="customer_chat.php" class="nav-item">💬 Customer Chat</a>
            </div>

            <div class="nav-section">
                <div class="nav-title">System</div>
                <a href="settings.php" class="nav-item">⚙️ Settings</a>
                <a href="#" class="nav-item" id="logoutBtn">🚪 Logout</a>
            </div>
        </div>

        <div class="main-content">
            <div class="page-header">
                <h1>📦 Product Management</h1>
                <p>Add, edit, and manage your farm products</p>
            </div>

            <?php if ($message): ?>
            <div class="alert-message <?php echo $message_type === 'error' ? 'alert-error' : 'alert-success'; ?>" id="alertMessage">
                <?php echo htmlspecialchars($message); ?>
            </div>
            <?php endif; ?>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">📦</div>
                    <div class="stat-number"><?php echo $product_stats['total']; ?></div>
                    <div class="stat-label">Total Products</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">✅</div>
                    <div class="stat-number"><?php echo $product_stats['active']; ?></div>
                    <div class="stat-label">Active</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">💰</div>
                    <div class="stat-number"><?php echo $product_stats['sold']; ?></div>
                    <div class="stat-label">Total Sold</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">🏷️</div>
                    <div class="stat-number"><?php echo $product_stats['categories']; ?></div>
                    <div class="stat-label">Categories</div>
                </div>
            </div>

            <div class="toolbar">
                <div class="toolbar-left">
                    <form method="GET" action="" style="display:flex;gap:8px;flex-wrap:wrap;flex:1;">
                        <input type="text" name="search" class="search-input"
                               placeholder="🔍 Search products..."
                               value="<?php echo htmlspecialchars($search); ?>">
                        <select name="category" class="filter-select">
                            <option value="">All Categories</option>
                            <?php foreach ($seller_categories as $cat): ?>
                                <option value="<?php echo intval($cat['id']); ?>"
                                        <?php echo $filter_category == $cat['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <select name="status" class="filter-select">
                            <option value="">All Status</option>
                            <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $filter_status === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            <option value="out_of_stock" <?php echo $filter_status === 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                        </select>
                        <button type="submit" class="btn btn-secondary">🔍 Filter</button>
                        <?php if ($search || $filter_category || $filter_status): ?>
                            <a href="product.php" class="btn btn-secondary" style="text-decoration:none;">✖ Clear</a>
                        <?php endif; ?>
                    </form>
                </div>
                <div class="toolbar-right">
                    <button class="btn btn-primary" onclick="openAddModal()">➕ Add Product</button>
                </div>
            </div>

            <?php if (empty($products)): ?>
                <div class="empty-state">
                    <div class="icon">📦</div>
                    <h3>No Products Found</h3>
                    <?php if ($search || $filter_category || $filter_status): ?>
                        <p>No products match your filters. Try different search criteria.</p>
                        <a href="product.php" class="btn btn-secondary" style="text-decoration:none;">Clear Filters</a>
                    <?php else: ?>
                        <p>You haven't added any products yet. Start selling!</p>
                        <button class="btn btn-primary" onclick="openAddModal()">➕ Add Your First Product</button>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="products-grid">
                    <?php foreach ($products as $product):
                        $stock = intval($product['stock'] ?? 0);
                        $status = $product['status'] ?? 'active';
                        $badge_class = 'badge-' . $status;
                        $badge_text = ucfirst(str_replace('_', ' ', $status));
                        if ($stock <= 0 && $status === 'active') {
                            $badge_class = 'badge-out_of_stock';
                            $badge_text = 'Out of Stock';
                        }
                    ?>
                        <div class="product-card" id="product-<?php echo $product['id']; ?>">
                            <div class="product-image-container">
                                <?php if (!empty($product['image']) && file_exists($upload_dir . $product['image'])): ?>
                                    <img src="<?php echo $upload_dir . htmlspecialchars($product['image']); ?>"
                                         alt="<?php echo htmlspecialchars($product['name']); ?>"
                                         class="product-image"
                                         onerror="this.parentNode.innerHTML='<div class=\'no-image\'>🌾</div>'">
                                <?php else: ?>
                                    <div class="no-image">🌾</div>
                                <?php endif; ?>
                                <span class="product-status-badge <?php echo $badge_class; ?>">
                                    <?php echo $badge_text; ?>
                                </span>
                                <?php if (!empty($product['is_organic'])): ?>
                                    <span class="organic-badge">🌿 Organic</span>
                                <?php endif; ?>
                            </div>
                            <div class="product-details">
                                <div class="product-name" title="<?php echo htmlspecialchars($product['name']); ?>">
                                    <?php echo htmlspecialchars($product['name']); ?>
                                </div>
                                <div class="product-category">
                                    🏷️ <?php echo htmlspecialchars($product['category_name'] ?? 'Uncategorized'); ?>
                                </div>
                                <div class="product-price">
                                    ₱<?php echo number_format(floatval($product['price']), 2); ?>
                                    <span style="font-size:13px;color:#888;font-weight:400;">
                                        /<?php echo htmlspecialchars($product['unit'] ?? 'kg'); ?>
                                    </span>
                                    <?php if (!empty($product['original_price']) && $product['original_price'] > $product['price']): ?>
                                        <span class="product-original-price">
                                            ₱<?php echo number_format(floatval($product['original_price']), 2); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="product-stock <?php echo $stock <= 0 ? 'stock-out' : ($stock <= 10 ? 'stock-low' : 'stock-ok'); ?>">
                                                                        <?php if ($stock <= 0): ?>
                                        ❌ Out of stock
                                    <?php elseif ($stock <= 10): ?>
                                        ⚠️ Low stock: <?php echo $stock; ?> <?php echo htmlspecialchars($product['unit'] ?? 'kg'); ?> left
                                    <?php else: ?>
                                        ✅ In stock: <?php echo $stock; ?> <?php echo htmlspecialchars($product['unit'] ?? 'kg'); ?>
                                    <?php endif; ?>
                                </div>
                                <div class="product-actions">
                                    <button class="btn btn-primary btn-sm" onclick="openEditModal(<?php echo $product['id']; ?>)">
                                        ✏️ Edit
                                    </button>
                                    <button class="btn btn-warning btn-sm" onclick="toggleStatus(<?php echo $product['id']; ?>)">
                                        <?php echo $status === 'active' ? '⏸️ Hide' : '▶️ Show'; ?>
                                    </button>
                                    <button class="btn btn-danger btn-sm" onclick="deleteProduct(<?php echo $product['id']; ?>, '<?php echo htmlspecialchars(addslashes($product['name'])); ?>')">
                                        🗑️ Delete
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div style="text-align:center;color:rgba(255,255,255,0.6);font-size:13px;margin-top:10px;">
                    Showing <?php echo count($products); ?> product<?php echo count($products) !== 1 ? 's' : ''; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div id="addModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2>➕ Add New Product</h2>
                <button class="close-modal" onclick="closeAddModal()">&times;</button>
            </div>
            <form method="POST" action="" enctype="multipart/form-data" id="addForm">
                <div class="form-group">
                    <label>Product Name <span class="required">*</span></label>
                    <input type="text" name="product_name" class="form-control" required
                           placeholder="e.g. Fresh Tomatoes" maxlength="255">
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" class="form-control" rows="3"
                              placeholder="Describe your product - freshness, origin, quality..." maxlength="2000"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Price (₱) <span class="required">*</span></label>
                        <input type="number" name="price" class="form-control" required
                               min="0.01" step="0.01" placeholder="0.00">
                    </div>
                    <div class="form-group">
                        <label>Original Price (₱) <span class="form-hint">optional - for discount</span></label>
                        <input type="number" name="original_price" class="form-control"
                               min="0" step="0.01" placeholder="0.00">
                        <div class="form-hint">Set higher than price to show discount</div>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Category <span class="required">*</span></label>
                        <select name="category_id" class="form-control" required>
                            <option value="">Select Category</option>
                            <?php foreach ($all_categories as $cat): ?>
                                <option value="<?php echo intval($cat['id']); ?>">
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                </option>
                            <?php endforeach; ?>
                            <?php if (empty($all_categories)): ?>
                                <option value="" disabled>No categories found - ask admin to add</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Unit <span class="required">*</span></label>
                        <select name="unit" class="form-control" required>
                            <?php foreach ($available_units as $u): ?>
                                <option value="<?php echo htmlspecialchars($u); ?>"
                                        <?php echo $u === 'kg' ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($u); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Stock Quantity <span class="required">*</span></label>
                        <input type="number" name="stock" class="form-control" required
                               min="0" step="1" placeholder="0">
                    </div>
                    <div class="form-group">
                        <label>Minimum Order</label>
                        <input type="number" name="min_order" class="form-control"
                               min="1" step="1" value="1" placeholder="1">
                        <div class="form-hint">Minimum quantity per order</div>
                    </div>
                </div>

                <div class="form-group">
                    <label>Product Image</label>
                    <input type="file" name="product_image" class="form-control"
                           accept=".jpg,.jpeg,.png,.gif,.webp"
                           onchange="previewAddImage(this)">
                    <div class="file-info">Allowed: JPG, PNG, GIF, WebP (Max: 5MB)</div>
                    <img id="addImagePreview" class="image-preview" alt="Preview">
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeAddModal()">Cancel</button>
                    <button type="submit" name="add_product" class="btn btn-primary" id="addBtn">➕ Add Product</button>
                </div>
            </form>
        </div>
    </div>

    <div id="editModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2>✏️ Edit Product</h2>
                <button class="close-modal" onclick="closeEditModal()">&times;</button>
            </div>
            <form method="POST" action="" enctype="multipart/form-data" id="editForm">
                <input type="hidden" name="product_id" id="edit_product_id">

                <div class="form-group">
                    <label>Product Name <span class="required">*</span></label>
                    <input type="text" name="product_name" id="edit_name" class="form-control" required
                           placeholder="Product name" maxlength="255">
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" id="edit_description" class="form-control" rows="3"
                              placeholder="Product description..." maxlength="2000"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Price (₱) <span class="required">*</span></label>
                        <input type="number" name="price" id="edit_price" class="form-control" required
                               min="0.01" step="0.01">
                    </div>
                    <div class="form-group">
                        <label>Original Price (₱)</label>
                        <input type="number" name="original_price" id="edit_original_price" class="form-control"
                               min="0" step="0.01">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Category <span class="required">*</span></label>
                        <select name="category_id" id="edit_category_id" class="form-control" required>
                            <option value="">Select Category</option>
                            <?php foreach ($all_categories as $cat): ?>
                                <option value="<?php echo intval($cat['id']); ?>">
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Unit <span class="required">*</span></label>
                        <select name="unit" id="edit_unit" class="form-control" required>
                            <?php foreach ($available_units as $u): ?>
                                <option value="<?php echo htmlspecialchars($u); ?>">
                                    <?php echo htmlspecialchars($u); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Stock Quantity <span class="required">*</span></label>
                        <input type="number" name="stock" id="edit_stock" class="form-control" required
                               min="0" step="1">
                    </div>
                    <div class="form-group">
                        <label>Minimum Order</label>
                        <input type="number" name="min_order" id="edit_min_order" class="form-control"
                               min="1" step="1" value="1">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" id="edit_status" class="form-control">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="out_of_stock">Out of Stock</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Current Image</label>
                        <div id="currentImageContainer">
                            <img id="currentImage" class="image-preview" style="display:block;" alt="Current">
                            <span id="noCurrentImage" style="color:#888;font-size:12px;">No image uploaded</span>
                        </div>
                    </div>
                </div>

                <div class="checkbox-group">
                    <input type="checkbox" name="is_organic" id="edit_is_organic" value="1">
                    <label for="edit_is_organic">🌿 This is an organic product</label>
                </div>

                <div class="form-group">
                    <label>New Image (Optional)</label>
                    <input type="file" name="product_image" class="form-control"
                           accept=".jpg,.jpeg,.png,.gif,.webp"
                           onchange="previewEditImage(this)">
                    <div class="file-info">Leave empty to keep current image</div>
                    <img id="editImagePreview" class="image-preview" alt="New Preview">
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Cancel</button>
                    <button type="submit" name="edit_product" class="btn btn-primary" id="editBtn">💾 Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <div id="deleteModal" class="modal-overlay">
        <div class="modal-content" style="max-width:420px;text-align:center;">
            <div style="font-size:60px;margin-bottom:15px;">⚠️</div>
            <h2 style="color:#c62828;margin-bottom:12px;font-size:20px;">Delete Product?</h2>
            <p style="color:#666;margin-bottom:20px;font-size:14px;">
                Are you sure you want to delete <strong id="deleteProductName"></strong>?
                <br>This action cannot be undone.
            </p>
            <form method="POST" action="" id="deleteForm">
                <input type="hidden" name="product_id" id="delete_product_id">
                <div style="display:flex;gap:10px;justify-content:center;">
                    <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">Cancel</button>
                    <button type="submit" name="delete_product" class="btn btn-danger">🗑️ Delete</button>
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

            if (menuToggle) {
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
                        if (window.innerWidth <= 1024) {
                            sidebar.classList.remove('active');
                            menuToggle.innerHTML = '☰';
                        }
                    });
                }
            });
        });

        // =============================================
        // ADD MODAL
        // =============================================
        function openAddModal() {
            document.getElementById('addModal').style.display = 'flex';
            document.body.style.overflow = 'hidden';
            document.getElementById('addForm').reset();
            document.getElementById('addImagePreview').style.display = 'none';
        }

        function closeAddModal() {
            document.getElementById('addModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        // =============================================
        // EDIT MODAL
        // =============================================
        function openEditModal(productId) {
            fetch('?action=get_product&id=' + productId)
                .then(response => {
                    if (!response.ok) throw new Error('Network error');
                    return response.json();
                })
                .then(data => {
                    if (data.success && data.data) {
                        const p = data.data;

                        // Fill form fields
                        document.getElementById('edit_product_id').value = p.id;
                        document.getElementById('edit_name').value = p.name || '';
                        document.getElementById('edit_description').value = p.description || '';
                        document.getElementById('edit_price').value = p.price || '';
                        document.getElementById('edit_original_price').value = p.original_price || '';
                        document.getElementById('edit_stock').value = p.stock || 0;
                        document.getElementById('edit_min_order').value = p.min_order || 1;
                        document.getElementById('edit_status').value = p.status || 'active';
                        document.getElementById('edit_is_organic').checked = (p.is_organic == 1);

                        // Set category_id
                        const catSelect = document.getElementById('edit_category_id');
                        catSelect.value = p.category_id || '';

                        // Set unit
                        const unitSelect = document.getElementById('edit_unit');
                        unitSelect.value = p.unit || 'kg';

                        // Show current image
                        const currentImg = document.getElementById('currentImage');
                        const noImg = document.getElementById('noCurrentImage');
                        if (p.image) {
                            currentImg.src = '../uploads/products/' + p.image;
                            currentImg.style.display = 'block';
                            noImg.style.display = 'none';
                            currentImg.onerror = function() {
                                this.style.display = 'none';
                                noImg.style.display = 'block';
                            };
                        } else {
                            currentImg.style.display = 'none';
                            noImg.style.display = 'block';
                        }

                        // Reset new image preview
                        document.getElementById('editImagePreview').style.display = 'none';

                        // Show modal
                        document.getElementById('editModal').style.display = 'flex';
                        document.body.style.overflow = 'hidden';
                    } else {
                        alert('❌ Failed to load product data: ' + (data.error || 'Unknown error'));
                    }
                })
                .catch(err => {
                    console.error('Error:', err);
                    alert('❌ Error loading product. Please try again.');
                });
        }

        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        // =============================================
        // DELETE MODAL
        // =============================================
        function deleteProduct(productId, productName) {
            document.getElementById('delete_product_id').value = productId;
            document.getElementById('deleteProductName').textContent = productName;
            document.getElementById('deleteModal').style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }

        function closeDeleteModal() {
            document.getElementById('deleteModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        // =============================================
        // TOGGLE STATUS (active ↔ inactive) - MULTIPLY BUG FIXED
        // =============================================
        function toggleStatus(productId) {
            if (!confirm('Change this product\'s visibility?')) return;

            fetch('?action=toggle_status&id=' + productId)
                .then(response => {
                    if (!response.ok) throw new Error('Network error');
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        // FIX: By using window.location.href instead of location.reload(), 
                        // we force the browser to make a fresh GET request. This stops it from 
                        // resubmitting the Add Product POST form, which was duplicating the items!
                        window.location.href = window.location.pathname + window.location.search;
                    } else {
                        alert('❌ Failed to update status: ' + (data.error || 'Unknown error'));
                    }
                })
                .catch(err => {
                    console.error('Error:', err);
                    alert('❌ Error updating status. Please try again.');
                });
        }

        // =============================================
        // IMAGE PREVIEWS
        // =============================================
        function previewAddImage(input) {
            previewImage(input, 'addImagePreview');
        }

        function previewEditImage(input) {
            previewImage(input, 'editImagePreview');
        }

        function previewImage(input, previewId) {
            const preview = document.getElementById(previewId);
            if (!preview) return;

            if (input.files && input.files[0]) {
                const file = input.files[0];

                // Validate size (5MB)
                if (file.size > 5 * 1024 * 1024) {
                    alert('⚠️ File too large. Maximum: 5MB');
                    input.value = '';
                    preview.style.display = 'none';
                    return;
                }

                // Validate type
                const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
                if (!validTypes.includes(file.type)) {
                    alert('⚠️ Invalid file type. Allowed: JPG, PNG, GIF, WebP');
                    input.value = '';
                    preview.style.display = 'none';
                    return;
                }

                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                };
                reader.readAsDataURL(file);
            } else {
                preview.style.display = 'none';
            }
        }

        // =============================================
        // FORM SUBMISSION HANDLERS
        // =============================================
        document.getElementById('addForm').addEventListener('submit', function(e) {
            const name = this.querySelector('[name="product_name"]').value.trim();
            const price = parseFloat(this.querySelector('[name="price"]').value);
            const stock = parseInt(this.querySelector('[name="stock"]').value);
            const category = this.querySelector('[name="category_id"]').value;

            // Client-side validation
            if (!name) {
                e.preventDefault();
                alert('⚠️ Product name is required');
                return;
            }
            if (!price || price <= 0) {
                e.preventDefault();
                alert('⚠️ Price must be greater than 0');
                return;
            }
            if (isNaN(stock) || stock < 0) {
                e.preventDefault();
                alert('⚠️ Stock cannot be negative');
                return;
            }
            if (!category) {
                e.preventDefault();
                alert('⚠️ Please select a category');
                return;
            }

            // Check original price logic
            const origPrice = parseFloat(this.querySelector('[name="original_price"]').value);
            if (origPrice > 0 && origPrice <= price) {
                if (!confirm('⚠️ Original price should be higher than selling price for discount display. Continue anyway?')) {
                    e.preventDefault();
                    return;
                }
            }

            // Disable button to prevent double submit
            const btn = document.getElementById('addBtn');
            btn.disabled = false;
            btn.innerHTML = '⏳ Adding...';
        });


        document.getElementById('editForm').addEventListener('submit', function(e) {
            const name = this.querySelector('[name="product_name"]').value.trim();
            const price = parseFloat(this.querySelector('[name="price"]').value);

            if (!name) {
                e.preventDefault();
                alert('⚠️ Product name is required');
                return;
            }
            if (!price || price <= 0) {
                e.preventDefault();
                alert('⚠️ Price must be greater than 0');
                return;
            }

            const btn = document.getElementById('editBtn');
            btn.disabled = true;
            btn.innerHTML = '⏳ Saving...';
        });

        // =============================================
        // MODAL CLOSE HANDLERS
        // =============================================
        window.addEventListener('click', function(event) {
            if (event.target.classList.contains('modal-overlay')) {
                closeAddModal();
                closeEditModal();
                closeDeleteModal();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeAddModal();
                closeEditModal();
                closeDeleteModal();
            }
        });

        // =============================================
        // AUTO-HIDE ALERT MESSAGES
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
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

            // Animate product cards on load
            document.querySelectorAll('.product-card').forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(15px)';
                card.style.transition = `all 0.4s ease ${index * 0.05}s`;
                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 100);
            });

            // Animate stat cards
            document.querySelectorAll('.stat-card').forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(10px)';
                card.style.transition = `all 0.3s ease ${index * 0.1}s`;
                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 50);
            });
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
    </script>
</body>
</html>