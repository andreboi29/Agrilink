<?php
// =============================================
// AGRILINK - ADMIN PRODUCT MANAGEMENT
// File: /AdminPages/admin_products.php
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

if (!function_exists('admin_db_insert')) {
    function admin_db_insert($sql, $params = []) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $pdo->lastInsertId();
        } catch (Exception $e) {
            error_log("DB Insert Error: " . $e->getMessage());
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

        // --- ADD PRODUCT ---
        case 'add_product':
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $price = floatval($_POST['price'] ?? 0);
            $stock = intval($_POST['stock'] ?? 0);
            $unit = trim($_POST['unit'] ?? 'kg');
            $category = trim($_POST['category'] ?? '');
            $status = trim($_POST['status'] ?? 'active');
            $seller_id = intval($_POST['seller_id'] ?? 0);

            if (empty($name)) {
                $response['message'] = 'Product name is required.';
                break;
            }
            if ($price <= 0) {
                $response['message'] = 'Price must be greater than 0.';
                break;
            }

            // Handle image upload
            $image_path = '';
            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/products/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                if (in_array($ext, $allowed)) {
                    $filename = 'product_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
                    if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $filename)) {
                        $image_path = 'uploads/products/' . $filename;
                    }
                }
            }

            $result = admin_db_insert(
                "INSERT INTO products (name, description, price, stock, unit, category, image, seller_id, status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [$name, $description, $price, $stock, $unit, $category, $image_path, $seller_id ?: null, $status]
            );

            if ($result) {
                $response['success'] = true;
                $response['message'] = 'Product added successfully!';
                $response['product_id'] = $result;
            } else {
                $response['message'] = 'Failed to add product.';
            }
            break;

        // --- UPDATE PRODUCT ---
        case 'update_product':
            $product_id = intval($_POST['product_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $price = floatval($_POST['price'] ?? 0);
            $stock = intval($_POST['stock'] ?? 0);
            $unit = trim($_POST['unit'] ?? 'kg');
            // Changed from 'category' to 'category_id' to match your SQL structure
            $category_id = !empty($_POST['category']) ? intval($_POST['category']) : null;
            $status = trim($_POST['status'] ?? 'active');
            $seller_id = !empty($_POST['seller_id']) ? intval($_POST['seller_id']) : 0;

            if ($product_id <= 0 || empty($name)) {
                $response['message'] = 'Invalid product data.';
                break;
            }

            // SQL matching your table: products(id, seller_id, category_id, name, description, price, unit, stock, status, image)
            $sql = "UPDATE products SET name = ?, description = ?, price = ?, stock = ?, unit = ?, category_id = ?, status = ?, seller_id = ?";
            $params = [$name, $description, $price, $stock, $unit, $category_id, $status, $seller_id];

            // Image handling
            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/products/';
                if (!is_dir($upload_dir)) { @mkdir($upload_dir, 0777, true); }

                $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                    $filename = 'product_' . $seller_id . '_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $filename)) {
                        $sql .= ", image = ?";
                        $params[] = 'uploads/products/' . $filename;
                    }
                }
            }

            $sql .= " WHERE id = ?";
            $params[] = $product_id;

            if (admin_db_execute($sql, $params)) {
                $response['success'] = true;
                $response['message'] = 'Product updated successfully!';
            } else {
                $response['message'] = 'Database update failed.';
            }
            break;

        // --- DELETE PRODUCT ---
        case 'delete_product':
            $product_id = intval($_POST['product_id'] ?? 0);
            if ($product_id <= 0) {
                $response['message'] = 'Invalid product ID.';
                break;
            }

            // Check if product has orders
            $has_orders = admin_db_single(
                "SELECT COUNT(*) as count FROM order_items WHERE product_id = ?",
                [$product_id]
            );

            if ($has_orders && intval($has_orders['count']) > 0) {
                // Soft delete - just set status to inactive
                admin_db_execute("UPDATE products SET status = 'inactive' WHERE id = ?", [$product_id]);
                $response['success'] = true;
                $response['message'] = 'Product deactivated (has existing orders).';
            } else {
                // Hard delete
                admin_db_execute("DELETE FROM products WHERE id = ?", [$product_id]);
                $response['success'] = true;
                $response['message'] = 'Product deleted successfully!';
            }
            break;

        // --- GET PRODUCT DETAILS ---
        case 'get_product':
            $product_id = intval($_POST['product_id'] ?? 0);
            $product = admin_db_single("SELECT * FROM products WHERE id = ?", [$product_id]);
            if ($product) {
                $response['success'] = true;
                $response['product'] = $product;
            } else {
                $response['message'] = 'Product not found.';
            }
            break;

        // --- TOGGLE STATUS ---
        case 'toggle_status':
            $product_id = intval($_POST['product_id'] ?? 0);
            $new_status = trim($_POST['new_status'] ?? 'active');

            if ($product_id > 0) {
                admin_db_execute("UPDATE products SET status = ? WHERE id = ?", [$new_status, $product_id]);
                $response['success'] = true;
                $response['message'] = 'Status updated to ' . $new_status;
            }
            break;

        // --- BULK DELETE ---
        case 'bulk_delete':
            $ids = $_POST['product_ids'] ?? '';
            $id_array = array_filter(array_map('intval', explode(',', $ids)));

            if (!empty($id_array)) {
                $placeholders = implode(',', array_fill(0, count($id_array), '?'));
                admin_db_execute("UPDATE products SET status = 'inactive' WHERE id IN ($placeholders)", $id_array);
                $response['success'] = true;
                $response['message'] = count($id_array) . ' products deactivated.';
            }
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
$filter_category = trim($_GET['category'] ?? '');
$filter_status = trim($_GET['status'] ?? '');
$sort_by = trim($_GET['sort'] ?? 'newest');
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 15;
$offset = ($page - 1) * $per_page;

// Build query
$where = [];
$params = [];

if (!empty($search)) {
    $where[] = "(p.name LIKE ? OR p.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($filter_category)) {
    $where[] = "p.category = ?";
    $params[] = $filter_category;
}

if (!empty($filter_status)) {
    $where[] = "p.status = ?";
    $params[] = $filter_status;
}

$where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Sort
$order_sql = 'ORDER BY p.created_at DESC';
switch ($sort_by) {
    case 'name_asc': $order_sql = 'ORDER BY p.name ASC'; break;
    case 'name_desc': $order_sql = 'ORDER BY p.name DESC'; break;
    case 'price_asc': $order_sql = 'ORDER BY p.price ASC'; break;
    case 'price_desc': $order_sql = 'ORDER BY p.price DESC'; break;
    case 'stock_asc': $order_sql = 'ORDER BY p.stock ASC'; break;
    case 'stock_desc': $order_sql = 'ORDER BY p.stock DESC'; break;
    case 'oldest': $order_sql = 'ORDER BY p.created_at ASC'; break;
    default: $order_sql = 'ORDER BY p.created_at DESC';
}

// Count total
$count_result = admin_db_single("SELECT COUNT(*) as total FROM products p $where_sql", $params);
$total_products = intval($count_result['total'] ?? 0);
$total_pages = max(1, ceil($total_products / $per_page));

// Get products
$query_params = array_merge($params, [$per_page, $offset]);
$products = admin_db_query(
    "SELECT p.*, u.full_name as seller_name 
     FROM products p 
     LEFT JOIN users u ON p.seller_id = u.id 
     $where_sql $order_sql 
     LIMIT ? OFFSET ?",
    $query_params
);

// Get categories for filter
$categories = admin_db_query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category");

// Get sellers for dropdown
$sellers = admin_db_query("SELECT id, full_name FROM users WHERE role = 'seller' ORDER BY full_name");

// Stats
$stats = [
    'total' => $total_products,
    'active' => intval(admin_db_single("SELECT COUNT(*) as c FROM products WHERE status = 'active'")['c'] ?? 0),
    'inactive' => intval(admin_db_single("SELECT COUNT(*) as c FROM products WHERE status = 'inactive'")['c'] ?? 0),
    'low_stock' => intval(admin_db_single("SELECT COUNT(*) as c FROM products WHERE stock <= 10 AND status = 'active'")['c'] ?? 0),
];

// Pending orders count for sidebar
$pending_orders = intval(admin_db_single("SELECT COUNT(*) as c FROM orders WHERE status = 'pending'")['c'] ?? 0);
$total_users = intval(admin_db_single("SELECT COUNT(*) as c FROM users")['c'] ?? 0);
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
        .add-btn {
            padding: 10px 22px; background: #305f2a; color: white;
            border: none; border-radius: 8px; cursor: pointer;
            font-size: 14px; font-weight: 600; transition: all 0.3s;
            display: flex; align-items: center; gap: 8px;
        }
        .add-btn:hover { background: #2d501f; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(48,95,42,0.3); }

        /* Stats Bar */
        .stats-bar {
            display: flex; gap: 15px; margin-bottom: 20px; flex-wrap: wrap;
        }
        .stat-mini {
            flex: 1; min-width: 150px; background: white; padding: 15px 18px;
            border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex; align-items: center; gap: 12px;
            border-left: 4px solid #305f2a;
        }
        .stat-mini-icon { font-size: 24px; }
        .stat-mini-label { color: #888; font-size: 12px; text-transform: uppercase; }
        .stat-mini-value { color: #2d501f; font-size: 20px; font-weight: 700; }

        /* Filters */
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
        .filter-btn {
            padding: 10px 18px; border: 2px solid #e0e0e0; border-radius: 10px;
            background: white; cursor: pointer; font-size: 14px;
            font-weight: 600; color: #666; transition: all 0.3s;
        }
        .filter-btn:hover { border-color: #305f2a; color: #305f2a; }
        .filter-btn.active { background: #305f2a; color: white; border-color: #305f2a; }

        /* Products Table */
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
            transition: all 0.2s;
        }
        .bulk-btn:hover { border-color: #305f2a; }
        .bulk-btn.danger { color: #c62828; }
        .bulk-btn.danger:hover { background: #ffebee; border-color: #c62828; }

        table { width: 100%; border-collapse: collapse; }
        thead { background: rgba(48,95,42,0.06); }
        th {
            padding: 12px 15px; text-align: left; color: #305f2a;
            font-weight: 600; font-size: 13px; border-bottom: 2px solid #e8f0e6;
            text-transform: uppercase; letter-spacing: 0.5px;
            cursor: pointer; user-select: none; white-space: nowrap;
        }
        th:hover { background: rgba(48,95,42,0.08); }
        th .sort-icon { font-size: 10px; margin-left: 4px; opacity: 0.5; }
        td { padding: 12px 15px; border-bottom: 1px solid #f0f0f0; font-size: 14px; vertical-align: middle; }
        tr:hover { background: rgba(48,95,42,0.02); }

        /* Checkbox */
        .row-checkbox {
            width: 18px; height: 18px; cursor: pointer;
            accent-color: #305f2a;
        }

        /* Product Cell */
        .product-cell {
            display: flex; align-items: center; gap: 12px;
        }
        .product-thumb {
            width: 45px; height: 45px; border-radius: 8px;
            background: #f8faf7; display: flex; align-items: center;
            justify-content: center; font-size: 22px; flex-shrink: 0;
            overflow: hidden; border: 1px solid #e8f0e6;
        }
        .product-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .product-name { font-weight: 600; color: #333; font-size: 14px; }
        .product-desc { color: #888; font-size: 12px; margin-top: 2px; max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        /* Category Badge */
        .cat-badge {
            padding: 4px 12px; border-radius: 12px; font-size: 12px;
            font-weight: 600; display: inline-block;
        }
        .cat-fruits { background: #fff3e0; color: #e65100; }
        .cat-vegetables { background: #e8f5e9; color: #2e7d32; }
        .cat-grains { background: #fff8e1; color: #f57f17; }
        .cat-herbs { background: #f3e5f5; color: #7b1fa2; }
        .cat-default { background: #f5f5f5; color: #666; }

        /* Price */
        .price { font-weight: 700; color: #2d501f; }

        /* Stock */
        .stock-badge { padding: 4px 10px; border-radius: 10px; font-size: 12px; font-weight: 600; }
        .stock-good { background: #e8f5e9; color: #2e7d32; }
        .stock-low { background: #fff3cd; color: #856404; }
        .stock-out { background: #f8d7da; color: #721c24; }

        /* Status */
        .status-badge { padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 600; cursor: pointer; }
        .status-active { background: #e8f5e9; color: #2e7d32; }
        .status-inactive { background: #f5f5f5; color: #888; }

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
        .empty-state p { font-size: 14px; }

        /* Modal */
        .modal-overlay {
            display: none; position: fixed; top: 0; left: 0;
            width: 100%; height: 100%; background: rgba(0,0,0,0.5);
            z-index: 2000; align-items: center; justify-content: center;
        }
        .modal {
            background: white; border-radius: 15px; width: 90%;
            max-width: 600px; max-height: 90vh; overflow-y: auto;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            animation: modalSlide 0.3s ease;
        }
        @keyframes modalSlide {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .modal-header {
            display: flex; justify-content: space-between; align-items: center;
            padding: 20px 25px; border-bottom: 2px solid #e8f0e6;
        }
        .modal-title { color: #2d501f; font-size: 20px; font-weight: 700; }
        .modal-close {
            background: none; border: none; font-size: 24px;
            color: #888; cursor: pointer; padding: 5px;
        }
        .modal-close:hover { color: #c62828; }
        .modal-body { padding: 25px; }
        .modal-footer {
            padding: 15px 25px; border-top: 1px solid #f0f0f0;
            display: flex; justify-content: flex-end; gap: 10px;
        }

        /* Form */
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px; }
        .form-group { margin-bottom: 15px; }
        .form-group.full { grid-column: 1 / -1; }
        .form-label {
            display: block; color: #2d501f; font-weight: 600;
            font-size: 14px; margin-bottom: 6px;
        }
        .form-label .required { color: #c62828; }
        .form-input, .form-select, .form-textarea {
            width: 100%; padding: 10px 14px; border: 2px solid #e0e0e0;
            border-radius: 8px; font-size: 14px; transition: border-color 0.3s;
            font-family: inherit;
        }
        .form-input:focus, .form-select:focus, .form-textarea:focus {
            outline: none; border-color: #305f2a;
        }
        .form-textarea { resize: vertical; min-height: 80px; }
        .form-hint { color: #888; font-size: 12px; margin-top: 4px; }

        /* Image Upload */
        .image-upload {
            border: 2px dashed #e0e0e0; border-radius: 10px;
            padding: 25px; text-align: center; cursor: pointer;
            transition: all 0.3s; position: relative;
        }
        .image-upload:hover { border-color: #305f2a; background: #f8faf7; }
        .image-upload .icon { font-size: 36px; margin-bottom: 8px; }
        .image-upload p { color: #888; font-size: 13px; }
        .image-upload input { position: absolute; top: 0; left: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
        .image-preview {
            width: 100px; height: 100px; border-radius: 10px;
            object-fit: cover; margin-top: 10px; border: 2px solid #e8f0e6;
        }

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
            .form-row { grid-template-columns: 1fr; }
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
            .stats-bar { flex-direction: column; }
            table { font-size: 13px; }
            th, td { padding: 10px 12px; }
            .product-desc { display: none; }
        }
        @media (max-width: 480px) {
            .logo-bar { padding: 10px 15px; }
            .logo-img { height: 35px; }
            body { padding-top: 60px; }
            .sidebar { top: 60px; }
            .modal { width: 95%; }
        }
    </style>
</head>
<body>
    <div class="logo-bar">
        <div class="logo-left">
            <button class="mobile-menu-btn" onclick="toggleSidebar()">☰</button>
             <img src="../pictures/agrilink.png" alt="AgriLink Logo" class="agri-logo">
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
            <a href="admin_products.php" class="nav-item active">
                <span class="icon">📦</span> Products
                <span class="badge" style="background:#FF9800;"><?php echo $stats['total']; ?></span>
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
                <button class="logout-btn" onclick="adminLogout()">🚪 Logout</button>
            </div>
        </div>

        <div class="main-content">
            <div class="page-header">
                <div>
                    <div class="page-title">📦 Product Management</div>
                    <div class="page-subtitle">Manage your product catalog</div>
                </div>
                <div class="header-actions">
                    <button class="add-btn" onclick="openAddModal()">
                        ➕ Add Product
                    </button>
                </div>
            </div>

            <div class="stats-bar">
                <div class="stat-mini" style="border-left-color:#305f2a;">
                    <span class="stat-mini-icon">📦</span>
                    <div>
                        <div class="stat-mini-label">Total Products</div>
                        <div class="stat-mini-value"><?php echo $stats['total']; ?></div>
                    </div>
                </div>
                <div class="stat-mini" style="border-left-color:#4CAF50;">
                    <span class="stat-mini-icon">✅</span>
                    <div>
                        <div class="stat-mini-label">Active</div>
                        <div class="stat-mini-value"><?php echo $stats['active']; ?></div>
                    </div>
                </div>
                <div class="stat-mini" style="border-left-color:#888;">
                    <span class="stat-mini-icon">⏸️</span>
                    <div>
                        <div class="stat-mini-label">Inactive</div>
                        <div class="stat-mini-value"><?php echo $stats['inactive']; ?></div>
                    </div>
                </div>
                <div class="stat-mini" style="border-left-color:#FF9800;">
                    <span class="stat-mini-icon">⚠️</span>
                    <div>
                        <div class="stat-mini-label">Low Stock</div>
                        <div class="stat-mini-value"><?php echo $stats['low_stock']; ?></div>
                    </div>
                </div>
            </div>

            <div class="filters-bar">
                <div class="search-box">
                    <span class="search-icon">🔍</span>
                    <input type="text" id="searchInput" placeholder="Search products..."
                           value="<?php echo htmlspecialchars($search); ?>"
                           onkeydown="if(event.key==='Enter') applyFilters()">
                </div>
                <select class="filter-select" id="filterCategory" onchange="applyFilters()">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo htmlspecialchars($cat['category']); ?>"
                            <?php echo ($filter_category === $cat['category']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars(ucfirst($cat['category'])); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <select class="filter-select" id="filterStatus" onchange="applyFilters()">
                    <option value="">All Status</option>
                    <option value="active" <?php echo ($filter_status === 'active') ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo ($filter_status === 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
                <select class="filter-select" id="sortBy" onchange="applyFilters()">
                    <option value="newest" <?php echo ($sort_by === 'newest') ? 'selected' : ''; ?>>Newest First</option>
                    <option value="oldest" <?php echo ($sort_by === 'oldest') ? 'selected' : ''; ?>>Oldest First</option>
                    <option value="name_asc" <?php echo ($sort_by === 'name_asc') ? 'selected' : ''; ?>>Name A-Z</option>
                    <option value="name_desc" <?php echo ($sort_by === 'name_desc') ? 'selected' : ''; ?>>Name Z-A</option>
                    <option value="price_asc" <?php echo ($sort_by === 'price_asc') ? 'selected' : ''; ?>>Price Low-High</option>
                                        <option value="price_desc" <?php echo ($sort_by === 'price_desc') ? 'selected' : ''; ?>>Price High-Low</option>
                    <option value="stock_asc" <?php echo ($sort_by === 'stock_asc') ? 'selected' : ''; ?>>Stock Low-High</option>
                    <option value="stock_desc" <?php echo ($sort_by === 'stock_desc') ? 'selected' : ''; ?>>Stock High-Low</option>
                </select>
                <?php if (!empty($search) || !empty($filter_category) || !empty($filter_status)): ?>
                <a href="admin_products.php" class="filter-btn" style="color:#c62828;border-color:#c62828;">✕ Clear</a>
                <?php endif; ?>
            </div>

            <div class="table-card">
                <div class="table-header">
                    <div>
                        <span class="table-title">📦 Products</span>
                        <span class="table-count">(<?php echo $total_products; ?> total)</span>
                    </div>
                    <div class="bulk-actions" id="bulkActions">
                        <span style="color:#888;font-size:13px;" id="selectedCount">0 selected</span>
                        <button class="bulk-btn danger" onclick="bulkDelete()">🗑️ Delete Selected</button>
                    </div>
                </div>

                <?php if (empty($products)): ?>
                <div class="empty-state">
                    <div class="icon">📦</div>
                    <h3>No Products Found</h3>
                    <p>
                        <?php if (!empty($search) || !empty($filter_category) || !empty($filter_status)): ?>
                            No products match your filters. <a href="admin_products.php">Clear filters</a>
                        <?php else: ?>
                            Start by adding your first product!
                        <?php endif; ?>
                    </p>
                    <button class="btn btn-primary" style="margin-top:15px;" onclick="openAddModal()">➕ Add Product</button>
                </div>
                <?php else: ?>
                <div style="overflow-x:auto;">
                    <table>
                        <thead>
                            <tr>
                                <th style="width:40px;">
                                    <input type="checkbox" class="row-checkbox" id="selectAll" onchange="toggleSelectAll(this)">
                                </th>
                                <th>Product</th>
                                <th>Category</th>
                                <th>Price</th>
                                <th>Stock</th>
                                <th>Seller</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th style="width:120px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $product):
                                $pid = intval($product['id']);
                                $pname = htmlspecialchars($product['name'] ?? 'Unnamed');
                                $pdesc = htmlspecialchars($product['description'] ?? '');
                                $pprice = floatval($product['price'] ?? 0);
                                $pstock = intval($product['stock'] ?? 0);
                                $punit = htmlspecialchars($product['unit'] ?? 'kg');
                                $pcategory = strtolower($product['category'] ?? '');
                                $pstatus = strtolower($product['status'] ?? 'active');
                                $pseller = htmlspecialchars($product['seller_name'] ?? 'N/A');
                                $pimage = $product['image'] ?? '';
                                $pdate = !empty($product['created_at']) ? date('M d, Y', strtotime($product['created_at'])) : 'N/A';

                                // Category badge class
                                $cat_class = 'cat-default';
                                $cat_icon = '📦';
                                if (strpos($pcategory, 'fruit') !== false) { $cat_class = 'cat-fruits'; $cat_icon = '🍎'; }
                                elseif (strpos($pcategory, 'vegetable') !== false) { $cat_class = 'cat-vegetables'; $cat_icon = '🥦'; }
                                elseif (strpos($pcategory, 'grain') !== false) { $cat_class = 'cat-grains'; $cat_icon = '🌾'; }
                                elseif (strpos($pcategory, 'herb') !== false) { $cat_class = 'cat-herbs'; $cat_icon = '🌿'; }

                                // Stock badge
                                $stock_class = 'stock-good';
                                if ($pstock <= 0) $stock_class = 'stock-out';
                                elseif ($pstock <= 10) $stock_class = 'stock-low';

                                // Product image
                                $thumb_content = $cat_icon;
                                if (!empty($pimage) && file_exists('../' . $pimage)) {
                                    $thumb_content = '<img src="../' . htmlspecialchars($pimage) . '" alt="' . $pname . '">';
                                }
                            ?>
                            <tr data-product-id="<?php echo $pid; ?>">
                                <td>
                                    <input type="checkbox" class="row-checkbox product-check"
                                           value="<?php echo $pid; ?>" onchange="updateBulkActions()">
                                </td>
                                <td>
                                    <div class="product-cell">
                                        <div class="product-thumb"><?php echo $thumb_content; ?></div>
                                        <div>
                                            <div class="product-name"><?php echo $pname; ?></div>
                                            <div class="product-desc"><?php echo $pdesc; ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="cat-badge <?php echo $cat_class; ?>">
                                        <?php echo $cat_icon . ' ' . ucfirst($pcategory ?: 'Other'); ?>
                                    </span>
                                </td>
                                <td class="price">₱<?php echo number_format($pprice, 2); ?></td>
                                <td>
                                    <span class="stock-badge <?php echo $stock_class; ?>">
                                        <?php echo $pstock; ?> <?php echo $punit; ?>
                                    </span>
                                </td>
                                <td><?php echo $pseller; ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $pstatus; ?>"
                                          onclick="toggleStatus(<?php echo $pid; ?>, '<?php echo $pstatus; ?>')"
                                          title="Click to toggle">
                                        <?php echo $pstatus === 'active' ? '✅ Active' : '⏸️ Inactive'; ?>
                                    </span>
                                </td>
                                <td style="font-size:12px;color:#888;"><?php echo $pdate; ?></td>
                                <td>
                                    <div class="actions">
                                        <button class="action-btn" onclick="editProduct(<?php echo $pid; ?>)" title="Edit">✏️</button>
                                        <button class="action-btn" onclick="viewProduct(<?php echo $pid; ?>)" title="View">👁️</button>
                                        <button class="action-btn delete" onclick="deleteProduct(<?php echo $pid; ?>, '<?php echo addslashes($pname); ?>')" title="Delete">🗑️</button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php
                    $query_string = http_build_query(array_filter([
                        'search' => $search,
                        'category' => $filter_category,
                        'status' => $filter_status,
                        'sort' => $sort_by,
                    ]));
                    $base_url = 'admin_products.php?' . ($query_string ? $query_string . '&' : '');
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

            <div class="admin-footer">
                AgriLink Admin Panel © <?php echo date('Y'); ?> | Buenavista, Agusan del Norte
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="productModal">
        <div class="modal">
            <div class="modal-header">
                <span class="modal-title" id="modalTitle">➕ Add Product</span>
                <button class="modal-close" onclick="closeModal()">✕</button>
            </div>
            <div class="modal-body">
                <form id="productForm" enctype="multipart/form-data">
                    <input type="hidden" id="formProductId" name="product_id" value="">

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Product Name <span class="required">*</span></label>
                            <input type="text" class="form-input" id="formName" name="name"
                                   placeholder="e.g. Fresh Carrots" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Category <span class="required">*</span></label>
                            <select class="form-select" id="formCategory" name="category" required>
                                <option value="">Select Category</option>
                                <option value="fruits">🍎 Fruits</option>
                                <option value="vegetables">🥦 Vegetables</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Description</label>
                        <textarea class="form-textarea" id="formDescription" name="description"
                                  placeholder="Describe the product..." rows="3"></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Price (₱) <span class="required">*</span></label>
                            <input type="number" class="form-input" id="formPrice" name="price"
                                   placeholder="0.00" step="0.01" min="0.01" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Stock Quantity <span class="required">*</span></label>
                            <input type="number" class="form-input" id="formStock" name="stock"
                                   placeholder="0" min="0" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Unit</label>
                            <select class="form-select" id="formUnit" name="unit">
                                <option value="kg">Kilogram (kg)</option>
                                <option value="g">Gram (g)</option>
                                <option value="pcs">Pieces (pcs)</option>
                                <option value="bundle">Bundle</option>
                                <option value="pack">Pack</option>
                                <option value="dozen">Dozen</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Status</label>
                            <select class="form-select" id="formStatus" name="status">
                                <option value="active">✅ Active</option>
                                <option value="inactive">⏸️ Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Seller</label>
                        <select class="form-select" id="formSeller" name="seller_id">
                            <option value="">No Seller (Admin Product)</option>
                            <?php foreach ($sellers as $seller): ?>
                            <option value="<?php echo $seller['id']; ?>">
                                <?php echo htmlspecialchars($seller['full_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Product Image</label>
                        <div class="image-upload" id="imageUpload">
                            <div class="icon">📷</div>
                            <p>Click or drag to upload image</p>
                            <p style="font-size:11px;color:#aaa;">JPG, PNG, GIF, WEBP (Max 5MB)</p>
                            <input type="file" name="image" id="formImage" accept="image/*" onchange="previewImage(this)">
                        </div>
                        <img id="imagePreview" class="image-preview" style="display:none;" alt="Preview">
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" onclick="closeModal()">Cancel</button>
                <button class="btn btn-primary" id="saveBtn" onclick="saveProduct()">💾 Save Product</button>
            </div>
        </div>
    </div>

       <div class="modal-overlay" id="viewModal">
        <div class="modal">
            <div class="modal-header">
                <span class="modal-title">👁️ Product Details</span>
                <button class="modal-close" onclick="closeViewModal()">✕</button>
            </div>
            <div class="modal-body" id="viewModalBody">
                <div style="text-align:center;padding:30px;color:#888;">Loading...</div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" onclick="closeViewModal()">Close</button>
                <button class="btn btn-primary" id="viewEditBtn" onclick="">✏️ Edit</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="deleteModal">
        <div class="modal" style="max-width:420px;">
            <div class="modal-header" style="border-bottom-color:#ffcdd2;">
                <span class="modal-title" style="color:#c62828;">🗑️ Delete Product</span>
                <button class="modal-close" onclick="closeDeleteModal()">✕</button>
            </div>
            <div class="modal-body" style="text-align:center;">
                <div style="font-size:48px;margin-bottom:15px;">⚠️</div>
                <h3 style="color:#333;margin-bottom:8px;">Are you sure?</h3>
                <p style="color:#888;" id="deleteMessage">This action cannot be undone.</p>
                <input type="hidden" id="deleteProductId" value="">
            </div>
            <div class="modal-footer" style="justify-content:center;">
                <button class="btn btn-outline" onclick="closeDeleteModal()">Cancel</button>
                <button class="btn btn-danger" onclick="confirmDelete()">🗑️ Yes, Delete</button>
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
        // FILTERS
        // =============================================
        function applyFilters() {
            const search = document.getElementById('searchInput')?.value || '';
            const category = document.getElementById('filterCategory')?.value || '';
            const status = document.getElementById('filterStatus')?.value || '';
            const sort = document.getElementById('sortBy')?.value || 'newest';

            let params = new URLSearchParams();
            if (search) params.set('search', search);
            if (category) params.set('category', category);
            if (status) params.set('status', status);
            if (sort && sort !== 'newest') params.set('sort', sort);

            window.location.href = 'admin_products.php' + (params.toString() ? '?' + params.toString() : '');
        }

        // =============================================
        // SELECT ALL / BULK ACTIONS
        // =============================================
        function toggleSelectAll(checkbox) {
            document.querySelectorAll('.product-check').forEach(cb => {
                cb.checked = checkbox.checked;
            });
            updateBulkActions();
        }

        function updateBulkActions() {
            const checked = document.querySelectorAll('.product-check:checked');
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
            const checked = document.querySelectorAll('.product-check:checked');
            return Array.from(checked).map(cb => cb.value);
        }

        async function bulkDelete() {
            const ids = getSelectedIds();
            if (ids.length === 0) return;

            if (!confirm(`Are you sure you want to deactivate ${ids.length} product(s)?`)) return;

            try {
                const response = await fetch('admin_products.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=bulk_delete&product_ids=${ids.join(',')}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ ' + data.message);
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast('❌ ' + data.message, 'error');
                }
            } catch (error) {
                showToast('❌ Error performing bulk action', 'error');
            }
        }

        // =============================================
        // ADD PRODUCT MODAL
        // =============================================
        function openAddModal() {
            document.getElementById('modalTitle').textContent = '➕ Add Product';
            document.getElementById('saveBtn').textContent = '💾 Save Product';
            document.getElementById('productForm').reset();
            document.getElementById('formProductId').value = '';
            document.getElementById('imagePreview').style.display = 'none';
            document.getElementById('productModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('productModal').style.display = 'none';
        }

        // =============================================
        // EDIT PRODUCT
        // =============================================
        async function editProduct(productId) {
            showToast('⏳ Loading product...', 'warning');

            try {
                const response = await fetch('admin_products.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=get_product&product_id=${productId}`
                });

                const data = await response.json();

                if (data.success && data.product) {
                    const p = data.product;

                    document.getElementById('modalTitle').textContent = '✏️ Edit Product';
                    document.getElementById('saveBtn').textContent = '💾 Update Product';
                    document.getElementById('formProductId').value = p.id;
                    document.getElementById('formName').value = p.name || '';
                    document.getElementById('formDescription').value = p.description || '';
                    document.getElementById('formPrice').value = p.price || '';
                    document.getElementById('formStock').value = p.stock || '';
                    document.getElementById('formUnit').value = p.unit || 'kg';
                    document.getElementById('formCategory').value = p.category || '';
                    document.getElementById('formStatus').value = p.status || 'active';
                    document.getElementById('formSeller').value = p.seller_id || '';

                    // Show existing image
                    const preview = document.getElementById('imagePreview');
                    if (p.image) {
                        preview.src = '../' + p.image;
                        preview.style.display = 'block';
                    } else {
                        preview.style.display = 'none';
                    }

                    document.getElementById('productModal').style.display = 'flex';
                } else {
                    showToast('❌ Product not found', 'error');
                }
            } catch (error) {
                showToast('❌ Error loading product', 'error');
            }
        }

        // =============================================
        // SAVE PRODUCT (Add or Update)
        // =============================================
       async function saveProduct() {
    const form = document.getElementById('productForm');
    const productId = document.getElementById('formProductId').value;
    const saveBtn = document.getElementById('saveBtn');

    saveBtn.disabled = true;
    saveBtn.innerHTML = '⏳ Saving...';

    try {
        const formData = new FormData(form);
        // Explicitly set the action based on ID presence
        formData.set('action', productId ? 'update_product' : 'add_product');

        const response = await fetch('admin_products.php', {
            method: 'POST',
            body: formData
        });

        const data = await response.json();
        console.log("Server Response:", data); // Helpful for debugging

        if (data.success) {
            showToast('✅ ' + data.message);
            closeModal();
            setTimeout(() => location.reload(), 1000);
        } else {
            showToast('❌ ' + data.message, 'error');
            saveBtn.disabled = false;
            saveBtn.innerHTML = productId ? '💾 Update Product' : '💾 Save Product';
        }
    } catch (error) {
        console.error("Fetch Error:", error);
        showToast('❌ System error occurred', 'error');
        saveBtn.disabled = false;
    }
}

        // =============================================
        // VIEW PRODUCT
        // =============================================
        async function viewProduct(productId) {
            document.getElementById('viewModal').style.display = 'flex';
            document.getElementById('viewModalBody').innerHTML = '<div style="text-align:center;padding:30px;color:#888;">⏳ Loading...</div>';

            try {
                const response = await fetch('admin_products.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=get_product&product_id=${productId}`
                });

                const data = await response.json();

                if (data.success && data.product) {
                    const p = data.product;
                    const status = (p.status || 'active').toLowerCase();
                    const statusClass = status === 'active' ? 'status-active' : 'status-inactive';
                    const statusText = status === 'active' ? '✅ Active' : '⏸️ Inactive';

                    let imageHtml = '<div style="width:100%;height:200px;background:#f8faf7;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:60px;margin-bottom:15px;">📦</div>';
                    if (p.image) {
                        imageHtml = `<img src="../${p.image}" style="width:100%;max-height:250px;object-fit:cover;border-radius:10px;margin-bottom:15px;" alt="${p.name || ''}">`;
                    }

                    document.getElementById('viewModalBody').innerHTML = `
                        ${imageHtml}
                        <h2 style="color:#2d501f;margin-bottom:5px;">${escapeHtml(p.name || 'Unnamed')}</h2>
                        <p style="color:#888;margin-bottom:15px;">${escapeHtml(p.description || 'No description')}</p>

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                            <div style="background:#f8faf7;padding:12px;border-radius:8px;">
                                <div style="color:#888;font-size:12px;">Price</div>
                                <div style="color:#2d501f;font-size:20px;font-weight:700;">₱${parseFloat(p.price || 0).toFixed(2)}</div>
                            </div>
                            <div style="background:#f8faf7;padding:12px;border-radius:8px;">
                                <div style="color:#888;font-size:12px;">Stock</div>
                                <div style="color:#2d501f;font-size:20px;font-weight:700;">${p.stock || 0} ${p.unit || 'kg'}</div>
                            </div>
                            <div style="background:#f8faf7;padding:12px;border-radius:8px;">
                                <div style="color:#888;font-size:12px;">Category</div>
                                <div style="font-weight:600;">${escapeHtml(ucFirst(p.category || 'N/A'))}</div>
                            </div>
                            <div style="background:#f8faf7;padding:12px;border-radius:8px;">
                                <div style="color:#888;font-size:12px;">Status</div>
                                <div><span class="status-badge ${statusClass}">${statusText}</span></div>
                            </div>
                        </div>

                        <div style="margin-top:15px;padding:12px;background:#f8faf7;border-radius:8px;">
                            <div style="color:#888;font-size:12px;">Created</div>
                            <div style="font-weight:600;">${p.created_at || 'N/A'}</div>
                        </div>
                    `;

                    // Set edit button
                    document.getElementById('viewEditBtn').onclick = function() {
                        closeViewModal();
                        editProduct(productId);
                    };
                } else {
                    document.getElementById('viewModalBody').innerHTML = '<div style="text-align:center;padding:30px;color:#c62828;">❌ Product not found</div>';
                }
            } catch (error) {
                document.getElementById('viewModalBody').innerHTML = '<div style="text-align:center;padding:30px;color:#c62828;">❌ Error loading product</div>';
            }
        }

        function closeViewModal() {
            document.getElementById('viewModal').style.display = 'none';
        }

        // =============================================
        // DELETE PRODUCT
        // =============================================
        function deleteProduct(productId, productName) {
            document.getElementById('deleteProductId').value = productId;
            document.getElementById('deleteMessage').innerHTML =
                `Are you sure you want to delete <strong>"${escapeHtml(productName)}"</strong>?<br><small style="color:#aaa;">Products with orders will be deactivated instead.</small>`;
            document.getElementById('deleteModal').style.display = 'flex';
        }

        function closeDeleteModal() {
            document.getElementById('deleteModal').style.display = 'none';
        }

        async function confirmDelete() {
            const productId = document.getElementById('deleteProductId').value;
            if (!productId) return;

            try {
                const response = await fetch('admin_products.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=delete_product&product_id=${productId}`
                });

                                const data = await response.json();

                if (data.success) {
                    showToast('✅ ' + data.message);
                    closeDeleteModal();

                    // Remove row with animation
                    const row = document.querySelector(`tr[data-product-id="${productId}"]`);
                    if (row) {
                        row.style.transition = 'all 0.3s ease';
                        row.style.opacity = '0';
                        row.style.transform = 'translateX(-20px)';
                        setTimeout(() => {
                            row.remove();
                            // Check if table is empty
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
                showToast('❌ Error deleting product', 'error');
            }
        }

        // =============================================
        // TOGGLE STATUS
        // =============================================
        async function toggleStatus(productId, currentStatus) {
            const newStatus = currentStatus === 'active' ? 'inactive' : 'active';

            try {
                const response = await fetch('admin_products.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=toggle_status&product_id=${productId}&new_status=${newStatus}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ ' + data.message);

                    // Update badge in table
                    const row = document.querySelector(`tr[data-product-id="${productId}"]`);
                    if (row) {
                        const badge = row.querySelector('.status-badge');
                        if (badge) {
                            badge.className = `status-badge status-${newStatus}`;
                            badge.textContent = newStatus === 'active' ? '✅ Active' : '⏸️ Inactive';
                            badge.setAttribute('onclick', `toggleStatus(${productId}, '${newStatus}')`);
                        }
                    }
                } else {
                    showToast('❌ ' + data.message, 'error');
                }
            } catch (error) {
                showToast('❌ Error updating status', 'error');
            }
        }

        // =============================================
        // IMAGE PREVIEW
        // =============================================
        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            if (input.files && input.files[0]) {
                // Validate file size (5MB max)
                if (input.files[0].size > 5 * 1024 * 1024) {
                    showToast('❌ Image must be less than 5MB', 'error');
                    input.value = '';
                    preview.style.display = 'none';
                    return;
                }

                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                };
                reader.readAsDataURL(input.files[0]);
            } else {
                preview.style.display = 'none';
            }
        }

        // =============================================
        // LOGOUT
        // =============================================
        async function adminLogout() {
            if (!confirm('Are you sure you want to logout?')) return;

            try {
                const response = await fetch('admin_products.php', {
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
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Escape = Close any modal
            if (e.key === 'Escape') {
                closeModal();
                closeViewModal();
                closeDeleteModal();
            }

            // Ctrl+Shift+N = New product
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'N') {
                e.preventDefault();
                openAddModal();
            }

            // Ctrl+Shift+F = Focus search
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'F') {
                e.preventDefault();
                document.getElementById('searchInput')?.focus();
            }
        });

        // =============================================
        // CLOSE MODALS ON OVERLAY CLICK
        // =============================================
        document.getElementById('productModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });

        document.getElementById('viewModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeViewModal();
        });

        document.getElementById('deleteModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeDeleteModal();
        });

        // =============================================
        // DRAG & DROP IMAGE UPLOAD
        // =============================================
        const imageUpload = document.getElementById('imageUpload');
        if (imageUpload) {
            imageUpload.addEventListener('dragover', function(e) {
                e.preventDefault();
                this.style.borderColor = '#305f2a';
                this.style.background = '#f8faf7';
            });

            imageUpload.addEventListener('dragleave', function(e) {
                e.preventDefault();
                this.style.borderColor = '#e0e0e0';
                this.style.background = '';
            });

            imageUpload.addEventListener('drop', function(e) {
                e.preventDefault();
                this.style.borderColor = '#e0e0e0';
                this.style.background = '';

                const fileInput = document.getElementById('formImage');
                if (e.dataTransfer.files.length > 0) {
                    fileInput.files = e.dataTransfer.files;
                    previewImage(fileInput);
                }
            });
        }

        // =============================================
        // TABLE ROW ANIMATIONS ON LOAD
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            // Animate table rows
            const rows = document.querySelectorAll('tbody tr');
            rows.forEach((row, index) => {
                row.style.opacity = '0';
                row.style.transform = 'translateY(10px)';
                row.style.transition = `all 0.3s ease ${index * 0.03}s`;

                setTimeout(() => {
                    row.style.opacity = '1';
                    row.style.transform = 'translateY(0)';
                }, 100);
            });

            // Animate stat cards
            const stats = document.querySelectorAll('.stat-mini');
            stats.forEach((stat, index) => {
                stat.style.opacity = '0';
                stat.style.transform = 'translateY(10px)';
                stat.style.transition = `all 0.4s ease ${index * 0.1}s`;

                setTimeout(() => {
                    stat.style.opacity = '1';
                    stat.style.transform = 'translateY(0)';
                }, 100);
            });
        });

        // =============================================
        // RESPONSIVE - Handle window resize
        // =============================================
        window.addEventListener('resize', function() {
            if (window.innerWidth > 768) {
                document.getElementById('sidebar')?.classList.remove('open');
                document.getElementById('sidebarOverlay')?.classList.remove('show');
            }
        });

        // =============================================
        // EXPORT PRODUCTS (CSV)
        // =============================================
        function exportProducts() {
            const rows = document.querySelectorAll('tbody tr');
            if (rows.length === 0) {
                showToast('❌ No products to export', 'error');
                return;
            }

            let csv = 'Product Name,Category,Price,Stock,Unit,Status\n';

            rows.forEach(row => {
                const cells = row.querySelectorAll('td');
                if (cells.length >= 7) {
                    const name = cells[1]?.querySelector('.product-name')?.textContent?.trim() || '';
                    const category = cells[2]?.querySelector('.cat-badge')?.textContent?.trim() || '';
                    const price = cells[3]?.textContent?.trim()?.replace('₱', '') || '';
                    const stock = cells[4]?.querySelector('.stock-badge')?.textContent?.trim() || '';
                    const status = cells[6]?.querySelector('.status-badge')?.textContent?.trim() || '';

                    csv += `"${name}","${category}","${price}","${stock}","","${status}"\n`;
                }
            });

            const blob = new Blob([csv], { type: 'text/csv' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `agrilink_products_${new Date().toISOString().split('T')[0]}.csv`;
            a.click();
            URL.revokeObjectURL(url);

            showToast('✅ Products exported!');
        }
    </script>
</body>
</html>