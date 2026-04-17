<?php
// =============================================
// AGRILINK - ADMIN USER MANAGEMENT
// File: /AdminPages/admin_users.php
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

        // --- ADD USER ---
        case 'add_user':
            $full_name = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $password = trim($_POST['password'] ?? '');
            $role = trim($_POST['role'] ?? 'buyer');
            $status = trim($_POST['status'] ?? 'active');

            if (empty($full_name) || empty($email) || empty($password)) {
                $response['message'] = 'Name, email, and password are required.';
                break;
            }

            // Check duplicate email
            $exists = admin_db_single("SELECT id FROM users WHERE email = ?", [$email]);
            if ($exists) {
                $response['message'] = 'Email already exists.';
                break;
            }

            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $result = admin_db_insert(
                "INSERT INTO users (full_name, email, phone, password, role, status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())",
                [$full_name, $email, $phone, $hashed, $role, $status]
            );

            if ($result) {
                $response['success'] = true;
                $response['message'] = 'User created successfully!';
                $response['user_id'] = $result;
            } else {
                $response['message'] = 'Failed to create user.';
            }
            break;

        // --- UPDATE USER ---
        case 'update_user':
            $user_id = intval($_POST['user_id'] ?? 0);
            $full_name = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $role = trim($_POST['role'] ?? 'buyer');
            $status = trim($_POST['status'] ?? 'active');
            $password = trim($_POST['password'] ?? '');

            if ($user_id <= 0 || empty($full_name) || empty($email)) {
                $response['message'] = 'Invalid user data.';
                break;
            }

            // Check duplicate email (exclude current user)
            $exists = admin_db_single("SELECT id FROM users WHERE email = ? AND id != ?", [$email, $user_id]);
            if ($exists) {
                $response['message'] = 'Email already used by another user.';
                break;
            }

            if (!empty($password)) {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                admin_db_execute(
                    "UPDATE users SET full_name = ?, email = ?, phone = ?, password = ?, role = ?, status = ? WHERE id = ?",
                    [$full_name, $email, $phone, $hashed, $role, $status, $user_id]
                );
            } else {
                admin_db_execute(
                    "UPDATE users SET full_name = ?, email = ?, phone = ?, role = ?, status = ? WHERE id = ?",
                    [$full_name, $email, $phone, $role, $status, $user_id]
                );
            }

            $response['success'] = true;
            $response['message'] = 'User updated successfully!';
            break;

        // --- GET USER ---
        case 'get_user':
            $user_id = intval($_POST['user_id'] ?? 0);
            $user = admin_db_single("SELECT id, full_name, email, phone, role, status, created_at FROM users WHERE id = ?", [$user_id]);

            if ($user) {
                // Get user stats
                $order_count = admin_db_single("SELECT COUNT(*) as c FROM orders WHERE user_id = ? OR buyer_id = ?", [$user_id, $user_id]);
                $total_spent = admin_db_single("SELECT COALESCE(SUM(total_amount), 0) as t FROM orders WHERE (user_id = ? OR buyer_id = ?) AND status != 'cancelled'", [$user_id, $user_id]);
                $product_count = admin_db_single("SELECT COUNT(*) as c FROM products WHERE seller_id = ?", [$user_id]);

                $user['order_count'] = intval($order_count['c'] ?? 0);
                $user['total_spent'] = floatval($total_spent['t'] ?? 0);
                $user['product_count'] = intval($product_count['c'] ?? 0);

                $response['success'] = true;
                $response['user'] = $user;
            } else {
                $response['message'] = 'User not found.';
            }
            break;

        // --- DELETE USER ---
        case 'delete_user':
            $user_id = intval($_POST['user_id'] ?? 0);
            if ($user_id <= 0) {
                $response['message'] = 'Invalid user ID.';
                break;
            }

            // Check if user has orders
            $has_orders = admin_db_single("SELECT COUNT(*) as c FROM orders WHERE user_id = ? OR buyer_id = ?", [$user_id, $user_id]);
            $has_products = admin_db_single("SELECT COUNT(*) as c FROM products WHERE seller_id = ?", [$user_id]);

            if ((intval($has_orders['c'] ?? 0) > 0) || (intval($has_products['c'] ?? 0) > 0)) {
                admin_db_execute("UPDATE users SET status = 'banned' WHERE id = ?", [$user_id]);
                $response['success'] = true;
                $response['message'] = 'User banned (has orders/products).';
            } else {
                admin_db_execute("DELETE FROM cart_items WHERE user_id = ?", [$user_id]);
                admin_db_execute("DELETE FROM users WHERE id = ?", [$user_id]);
                $response['success'] = true;
                $response['message'] = 'User deleted successfully!';
            }
            break;

        // --- TOGGLE STATUS ---
        case 'toggle_status':
            $user_id = intval($_POST['user_id'] ?? 0);
            $new_status = trim($_POST['new_status'] ?? 'active');

            if ($user_id > 0) {
                admin_db_execute("UPDATE users SET status = ? WHERE id = ?", [$new_status, $user_id]);
                $response['success'] = true;
                $response['message'] = 'User status updated to ' . ucfirst($new_status);
            }
            break;

        // --- BULK ACTION ---
        case 'bulk_action':
            $ids = $_POST['user_ids'] ?? '';
            $bulk_type = trim($_POST['bulk_type'] ?? '');
            $id_array = array_filter(array_map('intval', explode(',', $ids)));

            if (empty($id_array)) {
                $response['message'] = 'No users selected.';
                break;
            }

            $placeholders = implode(',', array_fill(0, count($id_array), '?'));

            switch ($bulk_type) {
                case 'activate':
                    admin_db_execute("UPDATE users SET status = 'active' WHERE id IN ($placeholders)", $id_array);
                    $response['message'] = count($id_array) . ' users activated.';
                    break;
                case 'ban':
                    admin_db_execute("UPDATE users SET status = 'banned' WHERE id IN ($placeholders)", $id_array);
                    $response['message'] = count($id_array) . ' users banned.';
                    break;
                case 'delete':
                    admin_db_execute("UPDATE users SET status = 'banned' WHERE id IN ($placeholders)", $id_array);
                    $response['message'] = count($id_array) . ' users deactivated.';
                    break;
                default:
                    $response['message'] = 'Invalid bulk action.';
                    break;
            }
            $response['success'] = true;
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
$filter_role = trim($_GET['role'] ?? '');
$filter_status = trim($_GET['status'] ?? '');
$sort_by = trim($_GET['sort'] ?? 'newest');
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 15;
$offset = ($page - 1) * $per_page;

// Build query
$where = [];
$params = [];

if (!empty($search)) {
    $where[] = "(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($filter_role)) {
    $where[] = "u.role = ?";
    $params[] = $filter_role;
}

if (!empty($filter_status)) {
    $where[] = "u.status = ?";
    $params[] = $filter_status;
}

$where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Sort
$order_sql = 'ORDER BY u.created_at DESC';
switch ($sort_by) {
    case 'name_asc': $order_sql = 'ORDER BY u.full_name ASC'; break;
    case 'name_desc': $order_sql = 'ORDER BY u.full_name DESC'; break;
    case 'oldest': $order_sql = 'ORDER BY u.created_at ASC'; break;
    case 'role': $order_sql = 'ORDER BY u.role ASC, u.full_name ASC'; break;
    default: $order_sql = 'ORDER BY u.created_at DESC';
}

// Count total
$count_result = admin_db_single("SELECT COUNT(*) as total FROM users u $where_sql", $params);
$total_users_count = intval($count_result['total'] ?? 0);
$total_pages = max(1, ceil($total_users_count / $per_page));

// Get users
$query_params = array_merge($params, [$per_page, $offset]);
$users = admin_db_query(
    "SELECT u.* FROM users u $where_sql $order_sql LIMIT ? OFFSET ?",
    $query_params
);

// User stats
$user_stats = [
    'total' => intval(admin_db_single("SELECT COUNT(*) as c FROM users")['c'] ?? 0),
    'buyers' => intval(admin_db_single("SELECT COUNT(*) as c FROM users WHERE role = 'buyer'")['c'] ?? 0),
    'sellers' => intval(admin_db_single("SELECT COUNT(*) as c FROM users WHERE role = 'seller'")['c'] ?? 0),
    'active' => intval(admin_db_single("SELECT COUNT(*) as c FROM users WHERE status = 'active'")['c'] ?? 0),
    'banned' => intval(admin_db_single("SELECT COUNT(*) as c FROM users WHERE status = 'banned'")['c'] ?? 0),
    'new_month' => intval(admin_db_single("SELECT COUNT(*) as c FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")['c'] ?? 0),
];

// Sidebar counts
$total_products = intval(admin_db_single("SELECT COUNT(*) as c FROM products")['c'] ?? 0);
$pending_orders = intval(admin_db_single("SELECT COUNT(*) as c FROM orders WHERE status = 'pending'")['c'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
        <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - User Management</title>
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
            border-radius: 12px; font-size: 11px; font-weight: 700; margin-left: 10px;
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
        .export-btn {
            padding: 10px 18px; background: white; color: #305f2a;
            border: 2px solid #305f2a; border-radius: 8px; cursor: pointer;
            font-size: 14px; font-weight: 600; transition: all 0.3s;
            display: flex; align-items: center; gap: 6px;
        }
        .export-btn:hover { background: #305f2a; color: white; }

        /* Stats Grid */
        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 15px; margin-bottom: 20px;
        }
        .stat-card {
            background: white; padding: 18px; border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex; align-items: center; gap: 12px;
            border-left: 4px solid #305f2a; transition: all 0.3s;
            cursor: pointer; text-decoration: none; color: inherit;
        }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        .stat-card.active-filter { border-left-color: #FF5722; background: #fff8f5; }
        .stat-icon { font-size: 28px; }
        .stat-label { color: #888; font-size: 12px; text-transform: uppercase; }
        .stat-value { color: #2d501f; font-size: 22px; font-weight: 700; }
        .stat-card.buyers { border-left-color: #2196F3; }
        .stat-card.sellers { border-left-color: #FF9800; }
        .stat-card.active { border-left-color: #4CAF50; }
        .stat-card.banned { border-left-color: #F44336; }
        .stat-card.new-users { border-left-color: #9C27B0; }

        /* Filters */
        .filters-bar {
            display: flex; gap: 12px; margin-bottom: 20px; flex-wrap: wrap;
            align-items: center;
        }
        .search-box { flex: 1; min-width: 250px; position: relative; }
        .search-box input {
            width: 100%; padding: 10px 15px 10px 40px; border: 2px solid #e0e0e0;
            border-radius: 10px; font-size: 14px; transition: border-color 0.3s; background: white;
        }
        .search-box input:focus { outline: none; border-color: #305f2a; }
        .search-icon {
            position: absolute; left: 12px; top: 50%; transform: translateY(-50%);
            font-size: 16px; color: #888;
        }
        .filter-select {
            padding: 10px 15px; border: 2px solid #e0e0e0; border-radius: 10px;
            font-size: 14px; background: white; cursor: pointer; min-width: 140px;
        }
        .filter-select:focus { outline: none; border-color: #305f2a; }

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
        .bulk-actions { display: none; gap: 8px; align-items: center; }
        .bulk-actions.show { display: flex; }
        .bulk-btn {
            padding: 6px 14px; border: 1px solid #ddd; border-radius: 6px;
            background: white; cursor: pointer; font-size: 13px; font-weight: 600;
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
        }
        td { padding: 12px 15px; border-bottom: 1px solid #f0f0f0; font-size: 14px; vertical-align: middle; }
        tr:hover { background: rgba(48,95,42,0.02); }
        .row-checkbox { width: 18px; height: 18px; cursor: pointer; accent-color: #305f2a; }

        /* User Cell */
        .user-cell { display: flex; align-items: center; gap: 12px; }
        .user-avatar-sm {
            width: 40px; height: 40px; border-radius: 50%;
            background: #e8f5e9; color: #2e7d32; display: flex;
            align-items: center; justify-content: center;
            font-size: 15px; font-weight: 700; flex-shrink: 0;
        }
        .user-name { font-weight: 600; color: #333; }
        .user-email { color: #888; font-size: 12px; }
        .user-phone { color: #aaa; font-size: 11px; }

        /* Role Badge */
        .role-badge {
            padding: 4px 12px; border-radius: 12px; font-size: 12px;
            font-weight: 600; display: inline-block;
        }
        .role-buyer { background: #e3f2fd; color: #1565c0; }
        .role-seller { background: #fff3e0; color: #e65100; }
        .role-admin { background: #fce4ec; color: #c62828; }
        .role-default { background: #f5f5f5; color: #666; }

        /* Status Badge */
        .status-badge {
            padding: 4px 12px; border-radius: 12px; font-size: 12px;
            font-weight: 600; display: inline-block; cursor: pointer;
        }
        .status-active { background: #e8f5e9; color: #2e7d32; }
        .status-inactive { background: #f5f5f5; color: #888; }
        .status-banned { background: #ffebee; color: #c62828; }

        /* Actions */
        .actions { display: flex; gap: 6px; }
        .action-btn {
            padding: 6px 10px; border: 1px solid #e0e0e0; border-radius: 6px;
            background: white; cursor: pointer; font-size: 14px;
            transition: all 0.2s; display: flex; align-items: center; justify-content: center;
        }
        .action-btn:hover { border-color: #305f2a; background: #f8faf7; }
        .action-btn.delete:hover { border-color: #c62828; background: #ffebee; }
        .action-btn.ban:hover { border-color: #FF9800; background: #fff3e0; }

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
        .empty-state { text-align: center; padding: 50px 20px; color: #888; }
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

        /* Form */
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px; }
        .form-group { margin-bottom: 15px; }
        .form-group.full { grid-column: 1 / -1; }
        .form-label {
            display: block; color: #2d501f; font-weight: 600;
            font-size: 14px; margin-bottom: 6px;
        }
        .form-label .required { color: #c62828; }
        .form-input, .form-select {
            width: 100%; padding: 10px 14px; border: 2px solid #e0e0e0;
            border-radius: 8px; font-size: 14px; transition: border-color 0.3s;
        }
        .form-input:focus, .form-select:focus { outline: none; border-color: #305f2a; }
        .form-hint { color: #888; font-size: 12px; margin-top: 4px; }

        /* Detail Grid */
        .detail-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .detail-item { background: #f8faf7; padding: 12px; border-radius: 8px; }
        .detail-label { color: #888; font-size: 12px; margin-bottom: 4px; text-transform: uppercase; }
        .detail-value { color: #2d501f; font-size: 16px; font-weight: 600; }
        .detail-item.full { grid-column: 1 / -1; }

        /* Buttons */
        .btn {
            padding: 10px 22px; border: none; border-radius: 8px;
            font-size: 14px; font-weight: 600; cursor: pointer;
            transition: all 0.3s; display: inline-flex; align-items: center; gap: 6px;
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
            .detail-grid { grid-template-columns: 1fr; }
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
            <a href="admin_orders.php" class="nav-item">
                <span class="icon">📋</span> Orders
                <?php if ($pending_orders > 0): ?>
                <span class="badge"><?php echo $pending_orders; ?></span>
                <?php endif; ?>
            </a>
            <a href="admin_users.php" class="nav-item active">
                <span class="icon">👥</span> Users
                <span class="badge" style="background:#9C27B0;"><?php echo $user_stats['total']; ?></span>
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
                    <div class="page-title">👥 User Management</div>
                    <div class="page-subtitle">Manage user accounts and permissions</div>
                </div>
                <div class="header-actions">
                    <button class="export-btn" onclick="exportUsers()">📥 Export CSV</button>
                    <button class="add-btn" onclick="openAddModal()">➕ Add User</button>
                </div>
            </div>

            <!-- Stats Grid -->
            <div class="stats-grid">
                <a href="admin_users.php" class="stat-card <?php echo empty($filter_role) && empty($filter_status) ? 'active-filter' : ''; ?>" style="text-decoration:none;">
                    <span class="stat-icon">👥</span>
                    <div>
                        <div class="stat-label">Total Users</div>
                        <div class="stat-value"><?php echo $user_stats['total']; ?></div>
                    </div>
                </a>
                <a href="admin_users.php?role=buyer" class="stat-card buyers <?php echo ($filter_role === 'buyer') ? 'active-filter' : ''; ?>" style="text-decoration:none;">
                    <span class="stat-icon">🛒</span>
                    <div>
                        <div class="stat-label">Buyers</div>
                        <div class="stat-value"><?php echo $user_stats['buyers']; ?></div>
                    </div>
                </a>
                <a href="admin_users.php?role=seller" class="stat-card sellers <?php echo ($filter_role === 'seller') ? 'active-filter' : ''; ?>" style="text-decoration:none;">
                    <span class="stat-icon">🏪</span>
                    <div>
                        <div class="stat-label">Sellers</div>
                        <div class="stat-value"><?php echo $user_stats['sellers']; ?></div>
                    </div>
                </a>
                <a href="admin_users.php?status=active" class="stat-card active <?php echo ($filter_status === 'active') ? 'active-filter' : ''; ?>" style="text-decoration:none;">
                    <span class="stat-icon">✅</span>
                    <div>
                        <div class="stat-label">Active</div>
                        <div class="stat-value"><?php echo $user_stats['active']; ?></div>
                    </div>
                </a>
                <a href="admin_users.php?status=banned" class="stat-card banned <?php echo ($filter_status === 'banned') ? 'active-filter' : ''; ?>" style="text-decoration:none;">
                    <span class="stat-icon">🚫</span>
                    <div>
                        <div class="stat-label">Banned</div>
                        <div class="stat-value"><?php echo $user_stats['banned']; ?></div>
                    </div>
                </a>
                <div class="stat-card new-users">
                    <span class="stat-icon">🆕</span>
                    <div>
                        <div class="stat-label">New (30 days)</div>
                        <div class="stat-value"><?php echo $user_stats['new_month']; ?></div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="filters-bar">
                <div class="search-box">
                    <span class="search-icon">🔍</span>
                    <input type="text" id="searchInput" placeholder="Search by name, email, phone..."
                           value="<?php echo htmlspecialchars($search); ?>"
                           onkeydown="if(event.key==='Enter') applyFilters()">
                </div>
                <select class="filter-select" id="filterRole" onchange="applyFilters()">
                    <option value="">All Roles</option>
                    <option value="buyer" <?php echo ($filter_role === 'buyer') ? 'selected' : ''; ?>>🛒 Buyers</option>
                    <option value="seller" <?php echo ($filter_role === 'seller') ? 'selected' : ''; ?>>🏪 Sellers</option>
                </select>
                <select class="filter-select" id="filterStatus" onchange="applyFilters()">
                    <option value="">All Status</option>
                    <option value="active" <?php echo ($filter_status === 'active') ? 'selected' : ''; ?>>✅ Active</option>
                    <option value="inactive" <?php echo ($filter_status === 'inactive') ? 'selected' : ''; ?>>⏸️ Inactive</option>
                    <option value="banned" <?php echo ($filter_status === 'banned') ? 'selected' : ''; ?>>🚫 Banned</option>
                </select>
                <select class="filter-select" id="sortBy" onchange="applyFilters()">
                    <option value="newest" <?php echo ($sort_by === 'newest') ? 'selected' : ''; ?>>Newest First</option>
                                        <option value="oldest" <?php echo ($sort_by === 'oldest') ? 'selected' : ''; ?>>Oldest First</option>
                    <option value="name_asc" <?php echo ($sort_by === 'name_asc') ? 'selected' : ''; ?>>Name A-Z</option>
                    <option value="name_desc" <?php echo ($sort_by === 'name_desc') ? 'selected' : ''; ?>>Name Z-A</option>
                    <option value="role" <?php echo ($sort_by === 'role') ? 'selected' : ''; ?>>By Role</option>
                </select>
                <?php if (!empty($search) || !empty($filter_role) || !empty($filter_status)): ?>
                <a href="admin_users.php" class="btn btn-outline" style="padding:8px 14px;font-size:13px;color:#c62828;border-color:#c62828;">✕ Clear</a>
                <?php endif; ?>
            </div>

            <!-- Users Table -->
            <div class="table-card">
                <div class="table-header">
                    <div>
                        <span class="table-title">👥 Users</span>
                        <span class="table-count">(<?php echo $total_users_count; ?> total)</span>
                    </div>
                    <div class="bulk-actions" id="bulkActions">
                        <span style="color:#888;font-size:13px;" id="selectedCount">0 selected</span>
                        <button class="bulk-btn" onclick="bulkAction('activate')">✅ Activate</button>
                        <button class="bulk-btn danger" onclick="bulkAction('ban')">🚫 Ban</button>
                        <button class="bulk-btn danger" onclick="bulkAction('delete')">🗑️ Delete</button>
                    </div>
                </div>

                <?php if (empty($users)): ?>
                <div class="empty-state">
                    <div class="icon">👥</div>
                    <h3>No Users Found</h3>
                    <p>
                        <?php if (!empty($search) || !empty($filter_role) || !empty($filter_status)): ?>
                            No users match your filters. <a href="admin_users.php">Clear filters</a>
                        <?php else: ?>
                            No users registered yet.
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
                                <th>User</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th>Last Login</th>
                                <th style="width:150px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user):
                                $uid = intval($user['id']);
                                $uname = htmlspecialchars($user['full_name'] ?? 'Unknown');
                                $uemail = htmlspecialchars($user['email'] ?? '');
                                $uphone = htmlspecialchars($user['phone'] ?? '');
                                $urole = strtolower($user['role'] ?? 'buyer');
                                $ustatus = strtolower($user['status'] ?? 'active');
                                $ujoined = !empty($user['created_at']) ? date('M d, Y', strtotime($user['created_at'])) : 'N/A';
                                $ulast = !empty($user['last_login']) ? date('M d, Y h:i A', strtotime($user['last_login'])) : 'Never';

                                // Avatar initials
                                $name_parts = explode(' ', $uname);
                                $initials = strtoupper(substr($name_parts[0], 0, 1));
                                if (isset($name_parts[1])) $initials .= strtoupper(substr($name_parts[1], 0, 1));

                                // Avatar color
                                $avatar_colors = [
                                    'buyer' => 'background:#e3f2fd;color:#1565c0;',
                                    'seller' => 'background:#fff3e0;color:#e65100;',
                                    'admin' => 'background:#fce4ec;color:#c62828;',
                                ];
                                $avatar_style = $avatar_colors[$urole] ?? 'background:#e8f5e9;color:#2e7d32;';

                                // Role badge
                                $role_class = 'role-default';
                                $role_icon = '👤';
                                if ($urole === 'buyer') { $role_class = 'role-buyer'; $role_icon = '🛒'; }
                                elseif ($urole === 'seller') { $role_class = 'role-seller'; $role_icon = '🏪'; }
                                elseif ($urole === 'admin') { $role_class = 'role-admin'; $role_icon = '👑'; }

                                // Status badge
                                $status_class = 'status-active';
                                $status_icon = '✅';
                                if ($ustatus === 'inactive') { $status_class = 'status-inactive'; $status_icon = '⏸️'; }
                                elseif ($ustatus === 'banned') { $status_class = 'status-banned'; $status_icon = '🚫'; }
                            ?>
                            <tr data-user-id="<?php echo $uid; ?>">
                                <td>
                                    <input type="checkbox" class="row-checkbox user-check"
                                           value="<?php echo $uid; ?>" onchange="updateBulkActions()">
                                </td>
                                <td>
                                    <div class="user-cell">
                                        <div class="user-avatar-sm" style="<?php echo $avatar_style; ?>"><?php echo $initials; ?></div>
                                        <div>
                                            <div class="user-name"><?php echo $uname; ?></div>
                                            <div class="user-email"><?php echo $uemail; ?></div>
                                            <?php if (!empty($uphone)): ?>
                                            <div class="user-phone">📱 <?php echo $uphone; ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="role-badge <?php echo $role_class; ?>">
                                        <?php echo $role_icon . ' ' . ucfirst($urole); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="status-badge <?php echo $status_class; ?>"
                                          onclick="toggleStatus(<?php echo $uid; ?>, '<?php echo $ustatus; ?>')"
                                          title="Click to toggle">
                                        <?php echo $status_icon . ' ' . ucfirst($ustatus); ?>
                                    </span>
                                </td>
                                <td style="font-size:13px;"><?php echo $ujoined; ?></td>
                                <td style="font-size:12px;color:#888;"><?php echo $ulast; ?></td>
                                <td>
                                    <div class="actions">
                                        <button class="action-btn ban" onclick="banUser(<?php echo $uid; ?>, '<?php echo $ustatus; ?>')" title="<?php echo $ustatus === 'banned' ? 'Unban' : 'Ban'; ?>">
                                            <?php echo $ustatus === 'banned' ? '✅' : '🚫'; ?>
                                        </button>
                                        <button class="action-btn delete" onclick="deleteUser(<?php echo $uid; ?>, '<?php echo addslashes($uname); ?>')" title="Delete">🗑️</button>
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
                        'role' => $filter_role,
                        'status' => $filter_status,
                        'sort' => $sort_by,
                    ]));
                    $base_url = 'admin_users.php?' . ($query_string ? $query_string . '&' : '');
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
         ADD/EDIT USER MODAL
         ============================================= -->
    <div class="modal-overlay" id="userModal">
        <div class="modal">
            <div class="modal-header">
                <span class="modal-title" id="userModalTitle">➕ Add User</span>
                <button class="modal-close" onclick="closeUserModal()">✕</button>
            </div>
            <div class="modal-body">
                <form id="userForm">
                    <input type="hidden" id="formUserId" name="user_id" value="">

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Full Name <span class="required">*</span></label>
                            <input type="text" class="form-input" id="formName" name="full_name"
                                   placeholder="e.g. Juan Dela Cruz" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email <span class="required">*</span></label>
                            <input type="email" class="form-input" id="formEmail" name="email"
                                   placeholder="e.g. juan@email.com" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-input" id="formPhone" name="phone"
                                   placeholder="e.g. 09171234567">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Role <span class="required">*</span></label>
                            <select class="form-select" id="formRole" name="role" required>
                                <option value="buyer">🛒 Buyer</option>
                                <option value="seller">🏪 Seller</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Status</label>
                            <select class="form-select" id="formStatus" name="status">
                                <option value="active">✅ Active</option>
                                <option value="inactive">⏸️ Inactive</option>
                                <option value="banned">🚫 Banned</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" id="passwordLabel">Password <span class="required">*</span></label>
                            <input type="password" class="form-input" id="formPassword" name="password"
                                   placeholder="Enter password">
                            <div class="form-hint" id="passwordHint">Minimum 6 characters</div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" onclick="closeUserModal()">Cancel</button>
                <button class="btn btn-primary" id="saveUserBtn" onclick="saveUser()">💾 Save User</button>
            </div>
        </div>
    </div>

    <!-- =============================================
         DELETE CONFIRMATION MODAL
         ============================================= -->
    <div class="modal-overlay" id="deleteModal">
        <div class="modal" style="max-width:420px;">
                        <div class="modal-header" style="background:#c62828;">
                <span class="modal-title">🗑️ Delete User</span>
                <button class="modal-close" onclick="closeDeleteModal()">✕</button>
            </div>
            <div class="modal-body" style="text-align:center;">
                <div style="font-size:48px;margin-bottom:15px;">⚠️</div>
                <h3 style="color:#333;margin-bottom:8px;">Are you sure?</h3>
                <p style="color:#888;" id="deleteMessage">This action cannot be undone.</p>
                <input type="hidden" id="deleteUserId" value="">
            </div>
            <div class="modal-footer" style="justify-content:center;">
                <button class="btn btn-outline" onclick="closeDeleteModal()">Cancel</button>
                <button class="btn btn-danger" onclick="confirmDelete()">🗑️ Yes, Delete</button>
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
            const role = document.getElementById('filterRole')?.value || '';
            const status = document.getElementById('filterStatus')?.value || '';
            const sort = document.getElementById('sortBy')?.value || 'newest';

            let params = new URLSearchParams();
            if (search) params.set('search', search);
            if (role) params.set('role', role);
            if (status) params.set('status', status);
            if (sort && sort !== 'newest') params.set('sort', sort);

            window.location.href = 'admin_users.php' + (params.toString() ? '?' + params.toString() : '');
        }

        // =============================================
        // SELECT ALL / BULK ACTIONS
        // =============================================
        function toggleSelectAll(checkbox) {
            document.querySelectorAll('.user-check').forEach(cb => {
                cb.checked = checkbox.checked;
            });
            updateBulkActions();
        }

        function updateBulkActions() {
            const checked = document.querySelectorAll('.user-check:checked');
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
            return Array.from(document.querySelectorAll('.user-check:checked')).map(cb => cb.value);
        }

        async function bulkAction(type) {
            const ids = getSelectedIds();
            if (ids.length === 0) { showToast('❌ No users selected', 'error'); return; }

            const labels = { activate: 'activate', ban: 'ban', delete: 'deactivate' };
            if (!confirm(`Are you sure you want to ${labels[type]} ${ids.length} user(s)?`)) return;

            try {
                const response = await fetch('admin_users.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=bulk_action&user_ids=${ids.join(',')}&bulk_type=${type}`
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
        // ADD USER MODAL
        // =============================================
        function openAddModal() {
            document.getElementById('userModalTitle').textContent = '➕ Add New User';
            document.getElementById('saveUserBtn').textContent = '💾 Save User';
            document.getElementById('userForm').reset();
            document.getElementById('formUserId').value = '';
            document.getElementById('formPassword').required = true;
            document.getElementById('passwordLabel').innerHTML = 'Password <span class="required">*</span>';
            document.getElementById('passwordHint').textContent = 'Minimum 6 characters';
            document.getElementById('userModal').style.display = 'flex';
        }

        function closeUserModal() {
            document.getElementById('userModal').style.display = 'none';
        }

        // =============================================
        // EDIT USER
        // =============================================
        async function editUser(userId) {
            showToast('⏳ Loading user...', 'warning');

            try {
                const response = await fetch('admin_users.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=get_user&user_id=${userId}`
                });

                const data = await response.json();

                if (data.success && data.user) {
                    const u = data.user;

                    document.getElementById('userModalTitle').textContent = '✏️ Edit User';
                    document.getElementById('saveUserBtn').textContent = '💾 Update User';
                    document.getElementById('formUserId').value = u.id;
                    document.getElementById('formName').value = u.full_name || '';
                    document.getElementById('formEmail').value = u.email || '';
                    document.getElementById('formPhone').value = u.phone || '';
                    document.getElementById('formRole').value = u.role || 'buyer';
                    document.getElementById('formStatus').value = u.status || 'active';
                    document.getElementById('formPassword').value = '';
                    document.getElementById('formPassword').required = false;
                    document.getElementById('passwordLabel').innerHTML = 'Password <span style="color:#888;font-size:12px;">(leave blank to keep)</span>';
                    document.getElementById('passwordHint').textContent = 'Only fill if changing password';

                    document.getElementById('userModal').style.display = 'flex';
                } else {
                    showToast('❌ User not found', 'error');
                }
            } catch (error) {
                showToast('❌ Error loading user', 'error');
            }
        }

        // =============================================
        // SAVE USER (Add or Update)
        // =============================================
        async function saveUser() {
            const userId = document.getElementById('formUserId').value;
            const name = document.getElementById('formName').value.trim();
            const email = document.getElementById('formEmail').value.trim();
            const password = document.getElementById('formPassword').value;

            // Validate
            if (!name) { showToast('❌ Name is required', 'error'); return; }
            if (!email) { showToast('❌ Email is required', 'error'); return; }
            if (!userId && (!password || password.length < 6)) {
                showToast('❌ Password must be at least 6 characters', 'error');
                return;
            }

            const saveBtn = document.getElementById('saveUserBtn');
            saveBtn.disabled = true;
            saveBtn.textContent = '⏳ Saving...';

            try {
                const formData = new FormData(document.getElementById('userForm'));
                formData.set('action', userId ? 'update_user' : 'add_user');

                const response = await fetch('admin_users.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ ' + data.message);
                    closeUserModal();
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast('❌ ' + data.message, 'error');
                }
            } catch (error) {
                showToast('❌ Error saving user', 'error');
            }

            saveBtn.disabled = false;
            saveBtn.textContent = userId ? '💾 Update User' : '💾 Save User';
        }

        // =============================================
        // TOGGLE STATUS
        // =============================================
        async function toggleStatus(userId, currentStatus) {
            let newStatus;
            if (currentStatus === 'active') newStatus = 'inactive';
            else if (currentStatus === 'inactive') newStatus = 'active';
            else if (currentStatus === 'banned') newStatus = 'active';
            else newStatus = 'active';

            try {
                const response = await fetch('admin_users.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=toggle_status&user_id=${userId}&new_status=${newStatus}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ ' + data.message);

                    const row = document.querySelector(`tr[data-user-id="${userId}"]`);
                    if (row) {
                        const badge = row.querySelector('.status-badge');
                        const statusIcons = { active: '✅', inactive: '⏸️', banned: '🚫' };
                        const statusClasses = { active: 'status-active', inactive: 'status-inactive', banned: 'status-banned' };

                                                if (badge) {
                            badge.className = 'status-badge ' + (statusClasses[newStatus] || 'status-active');
                            badge.textContent = (statusIcons[newStatus] || '✅') + ' ' + ucFirst(newStatus);
                            badge.setAttribute('onclick', `toggleStatus(${userId}, '${newStatus}')`);
                        }

                        // Update ban button
                        const banBtn = row.querySelector('.action-btn.ban');
                        if (banBtn) {
                            banBtn.textContent = newStatus === 'banned' ? '✅' : '🚫';
                            banBtn.setAttribute('onclick', `banUser(${userId}, '${newStatus}')`);
                            banBtn.title = newStatus === 'banned' ? 'Unban' : 'Ban';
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
        // BAN / UNBAN USER
        // =============================================
        async function banUser(userId, currentStatus) {
            const newStatus = currentStatus === 'banned' ? 'active' : 'banned';
            const action = newStatus === 'banned' ? 'ban' : 'unban';

            if (!confirm(`Are you sure you want to ${action} this user?`)) return;

            try {
                const response = await fetch('admin_users.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=toggle_status&user_id=${userId}&new_status=${newStatus}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ User ' + (newStatus === 'banned' ? 'banned' : 'unbanned') + ' successfully');

                    const row = document.querySelector(`tr[data-user-id="${userId}"]`);
                    if (row) {
                        // Update status badge
                        const statusBadge = row.querySelector('.status-badge');
                        const statusIcons = { active: '✅', inactive: '⏸️', banned: '🚫' };
                        const statusClasses = { active: 'status-active', inactive: 'status-inactive', banned: 'status-banned' };

                        if (statusBadge) {
                            statusBadge.className = 'status-badge ' + (statusClasses[newStatus] || 'status-active');
                            statusBadge.textContent = (statusIcons[newStatus] || '✅') + ' ' + ucFirst(newStatus);
                            statusBadge.setAttribute('onclick', `toggleStatus(${userId}, '${newStatus}')`);
                        }

                        // Update ban button
                        const banBtn = row.querySelector('.action-btn.ban');
                        if (banBtn) {
                            banBtn.textContent = newStatus === 'banned' ? '✅' : '🚫';
                            banBtn.setAttribute('onclick', `banUser(${userId}, '${newStatus}')`);
                            banBtn.title = newStatus === 'banned' ? 'Unban' : 'Ban';
                        }
                    }
                } else {
                    showToast('❌ ' + data.message, 'error');
                }
            } catch (error) {
                showToast('❌ Error updating user', 'error');
            }
        }

        // =============================================
        // DELETE USER
        // =============================================
        function deleteUser(userId, userName) {
            document.getElementById('deleteUserId').value = userId;
            document.getElementById('deleteMessage').innerHTML =
                `Are you sure you want to delete <strong>"${escapeHtml(userName)}"</strong>?<br>
                <small style="color:#aaa;">Users with orders/products will be banned instead of deleted.</small>`;
            document.getElementById('deleteModal').style.display = 'flex';
        }

        function closeDeleteModal() {
            document.getElementById('deleteModal').style.display = 'none';
        }

        async function confirmDelete() {
            const userId = document.getElementById('deleteUserId').value;
            if (!userId) return;

            try {
                const response = await fetch('admin_users.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=delete_user&user_id=${userId}`
                });

                const data = await response.json();

                if (data.success) {
                    showToast('✅ ' + data.message);
                    closeDeleteModal();

                    // Remove row with animation
                    const row = document.querySelector(`tr[data-user-id="${userId}"]`);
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
                showToast('❌ Error deleting user', 'error');
            }
        }

        // =============================================
        // EXPORT USERS CSV
        // =============================================
        function exportUsers() {
            const rows = document.querySelectorAll('tbody tr');
            if (rows.length === 0) {
                showToast('❌ No users to export', 'error');
                return;
            }

            let csv = 'Name,Email,Phone,Role,Status,Joined\n';

            rows.forEach(row => {
                const cells = row.querySelectorAll('td');
                if (cells.length >= 6) {
                    const name = cells[1]?.querySelector('.user-name')?.textContent?.trim() || '';
                    const email = cells[1]?.querySelector('.user-email')?.textContent?.trim() || '';
                    const phone = cells[1]?.querySelector('.user-phone')?.textContent?.trim()?.replace('📱 ', '') || '';
                    const role = cells[2]?.querySelector('.role-badge')?.textContent?.trim() || '';
                    const status = cells[3]?.querySelector('.status-badge')?.textContent?.trim() || '';
                    const joined = cells[4]?.textContent?.trim() || '';

                    csv += `"${name}","${email}","${phone}","${role}","${status}","${joined}"\n`;
                }
            });

            const blob = new Blob([csv], { type: 'text/csv' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `agrilink_users_${new Date().toISOString().split('T')[0]}.csv`;
            a.click();
            URL.revokeObjectURL(url);

            showToast('✅ Users exported successfully!');
        }

        // =============================================
        // LOGOUT
        // =============================================
        async function adminLogout() {
            if (!confirm('Are you sure you want to logout?')) return;

            try {
                const response = await fetch('admin_users.php', {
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
        document.getElementById('userModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeUserModal();
        });
        document.getElementById('viewModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeViewModal();
        });
        document.getElementById('deleteModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeDeleteModal();
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Escape = Close any modal
            if (e.key === 'Escape') {
                closeUserModal();
                closeViewModal();
                closeDeleteModal();
            }
            // Ctrl+Shift+N = New user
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