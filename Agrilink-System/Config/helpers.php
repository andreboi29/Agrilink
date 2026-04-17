<?php
// =============================================
// AGRILINK - UI HELPERS & EXTRA UTILITIES
// File: /Config/helpers.php
// =============================================

// Make sure database.php is loaded
require_once __DIR__ . '/database.php';

// =============================================
// DATABASE QUERY FUNCTIONS (ONLY IF NOT ALREADY DEFINED)
// =============================================

if (!function_exists('db_select')) {
    function db_select($sql, $params = []) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("db_select error: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('db_select_one')) {
    function db_select_one($sql, $params = []) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("db_select_one error: " . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('db_execute')) {
    function db_execute($sql, $params = []) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (Exception $e) {
            error_log("db_execute error: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('db_insert')) {
    function db_insert($sql, $params = []) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $pdo->lastInsertId();
        } catch (Exception $e) {
            error_log("db_insert error: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('db_count')) {
    function db_count($sql, $params = []) {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_NUM);
            return intval($row[0] ?? 0);
        } catch (Exception $e) {
            error_log("db_count error: " . $e->getMessage());
            return 0;
        }
    }
}

// =============================================
// USER & AUTH HELPERS (ONLY IF NOT ALREADY DEFINED)
// =============================================

if (!function_exists('get_current_user_id')) {
    function get_current_user_id() {
        return $_SESSION['user_id'] ?? 0;
    }
}

if (!function_exists('get_current_user')) {
    function get_current_user() {
        $user_id = get_current_user_id();
        if (!$user_id) return null;
        return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
    }
}

if (!function_exists('get_seller_profile')) {
    function get_seller_profile($seller_id) {
        try {
            $pdo = Database::getConnection();
            $tables = $pdo->query("SHOW TABLES LIKE 'seller_profiles'")->fetchAll();
            if (!empty($tables)) {
                $profile = db_select_one("SELECT * FROM seller_profiles WHERE user_id = ?", [$seller_id]);
                if ($profile) return $profile;
            }
        } catch (Exception $e) {}
        return db_select_one("SELECT * FROM users WHERE id = ?", [$seller_id]);
    }
}

if (!function_exists('get_admin_by_id')) {
    function get_admin_by_id($admin_id) {
        if (!$admin_id) return null;
        try {
            $pdo = Database::getConnection();
            $tables = $pdo->query("SHOW TABLES LIKE 'admins'")->fetchAll();
            if (!empty($tables)) {
                return db_select_one("SELECT * FROM admins WHERE id = ?", [$admin_id]);
            }
        } catch (Exception $e) {}
        return null;
    }
}

// =============================================
// PRODUCT HELPERS
// =============================================

if (!function_exists('get_product_image_url')) {
    function get_product_image_url($image) {
        if (empty($image)) return '../pictures/default-product.png';
        $paths = ['../uploads/products/' . $image, '../pictures/' . $image, $image];
        foreach ($paths as $path) {
            if (file_exists($path)) return $path;
        }
        return '../pictures/default-product.png';
    }
}

if (!function_exists('get_profile_image_url')) {
    function get_profile_image_url($image) {
        if (empty($image)) return '../pictures/default-avatar.png';
        $paths = ['../uploads/profiles/' . $image, '../pictures/' . $image, $image];
        foreach ($paths as $path) {
            if (file_exists($path)) return $path;
        }
        return '../pictures/default-avatar.png';
    }
}

if (!function_exists('get_stock_status')) {
    function get_stock_status($stock) {
        $stock = intval($stock);
        if ($stock <= 0) return ['label' => 'Out of Stock', 'class' => 'danger'];
        if ($stock <= 10) return ['label' => 'Low Stock', 'class' => 'warning'];
        return ['label' => 'In Stock', 'class' => 'success'];
    }
}

if (!function_exists('get_product_rating')) {
    function get_product_rating($product_id) {
        try {
            $pdo = Database::getConnection();
            $tables = $pdo->query("SHOW TABLES LIKE 'reviews'")->fetchAll();
            if (!empty($tables)) {
                $r = db_select_one("SELECT AVG(rating) as avg_rating, COUNT(*) as total_reviews FROM reviews WHERE product_id = ?", [$product_id]);
                return ['avg_rating' => round(floatval($r['avg_rating'] ?? 0), 1), 'total_reviews' => intval($r['total_reviews'] ?? 0)];
            }
        } catch (Exception $e) {}
        return ['avg_rating' => 0, 'total_reviews' => 0];
    }
}

if (!function_exists('get_all_categories')) {
    function get_all_categories() {
        try {
            $pdo = Database::getConnection();
            $tables = $pdo->query("SHOW TABLES LIKE 'categories'")->fetchAll();
            if (!empty($tables)) {
                return db_select("SELECT * FROM categories ORDER BY name ASC");
            }
        } catch (Exception $e) {}
        return [];
    }
}

// =============================================
// ORDER HELPERS
// =============================================

if (!function_exists('get_order_status')) {
    function get_order_status($status) {
        $statuses = [
            'pending'    => ['label' => 'Pending',    'class' => 'warning', 'icon' => 'fa-clock'],
            'confirmed'  => ['label' => 'Confirmed',  'class' => 'info',    'icon' => 'fa-check'],
            'processing' => ['label' => 'Processing', 'class' => 'info',    'icon' => 'fa-cog'],
            'shipped'    => ['label' => 'Shipped',    'class' => 'primary', 'icon' => 'fa-truck'],
            'delivered'  => ['label' => 'Delivered',  'class' => 'success', 'icon' => 'fa-check-circle'],
            'cancelled'  => ['label' => 'Cancelled',  'class' => 'danger',  'icon' => 'fa-times-circle'],
        ];
        return $statuses[strtolower($status)] ?? ['label' => ucfirst($status), 'class' => 'secondary', 'icon' => 'fa-question'];
    }
}

if (!function_exists('get_payment_status')) {
    function get_payment_status($status) {
        $statuses = [
            'pending'  => ['label' => 'Pending',  'class' => 'warning'],
            'paid'     => ['label' => 'Paid',     'class' => 'success'],
            'failed'   => ['label' => 'Failed',   'class' => 'danger'],
            'refunded' => ['label' => 'Refunded', 'class' => 'info'],
        ];
        return $statuses[strtolower($status)] ?? ['label' => ucfirst($status), 'class' => 'secondary'];
    }
}

if (!function_exists('get_payment_method')) {
    function get_payment_method($method) {
        $methods = ['cod' => 'Cash on Delivery', 'gcash' => 'GCash', 'bank_transfer' => 'Bank Transfer', 'maya' => 'Maya'];
        return $methods[strtolower($method)] ?? ucfirst($method);
    }
}

// =============================================
// FORMATTING HELPERS
// =============================================

if (!function_exists('format_price')) {
    function format_price($amount) {
        return '₱' . number_format(floatval($amount), 2);
    }
}

if (!function_exists('format_date')) {
    function format_date($date, $format = 'M d, Y') {
        if (empty($date)) return 'N/A';
        return date($format, strtotime($date));
    }
}

if (!function_exists('format_datetime')) {
    function format_datetime($date, $format = 'M d, Y h:i A') {
        if (empty($date)) return 'N/A';
        return date($format, strtotime($date));
    }
}

// =============================================
// MESSAGE HELPERS
// =============================================

if (!function_exists('get_unread_message_count')) {
    function get_unread_message_count($user_id, $role = 'seller') {
        try {
            $pdo = Database::getConnection();
            $tables = $pdo->query("SHOW TABLES LIKE 'messages'")->fetchAll();
            if (!empty($tables)) {
                return db_count("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0", [$user_id]);
            }
        } catch (Exception $e) {}
        return 0;
    }
}

// =============================================
// KEEP ALL YOUR EXISTING CODE BELOW
// (Navigation helpers, renderers, CSS, JS, etc.)
// =============================================

// ... rest of your existing helpers.php code ...
// get_seller_nav_items(), render_seller_sidebar(), etc.
function get_seller_nav_items() {
    return [
        [
            'label' => 'Dashboard',
            'url' => 'seller_dashboard.php',
            'icon' => 'fa-tachometer-alt',
            'id' => 'dashboard'
        ],
        [
            'label' => 'Products',
            'url' => 'product.php',
            'icon' => 'fa-box',
            'id' => 'products'
        ],
        [
            'label' => 'Orders',
            'url' => 'orders.php',
            'icon' => 'fa-shopping-bag',
            'id' => 'orders'
        ],
        [
            'label' => 'Messages',
            'url' => 'customer_chat.php',
            'icon' => 'fa-comments',
            'id' => 'messages'
        ],
        [
            'label' => 'Profile',
            'url' => 'profile.php',
            'icon' => 'fa-user',
            'id' => 'profile'
        ],
        [
            'label' => 'Settings',
            'url' => 'settings.php',
            'icon' => 'fa-cog',
            'id' => 'settings'
        ]
    ];
}

/**
 * Get buyer navigation items
 */
function get_buyer_nav_items() {
    return [
        [
            'label' => 'Home',
            'url' => 'User_platform.php',
            'icon' => 'fa-home',
            'id' => 'home'
        ],
        [
            'label' => 'Vegetables',
            'url' => 'vegetables.php',
            'icon' => 'fa-carrot',
            'id' => 'vegetables'
        ],
        [
            'label' => 'Fruits',
            'url' => 'fruits.php',
            'icon' => 'fa-apple-alt',
            'id' => 'fruits'
        ],
        [
            'label' => 'My Orders',
            'url' => 'MyOrder.php',
            'icon' => 'fa-shopping-bag',
            'id' => 'orders'
        ],
        [
            'label' => 'Profile',
            'url' => 'UserProfile.php',
            'icon' => 'fa-user',
            'id' => 'profile'
        ]
    ];
}

/**
 * Get admin navigation items
 */
function get_admin_nav_items() {
    return [
        [
            'label' => 'Dashboard',
            'url' => 'admin_dashboard.php',
            'icon' => 'fa-tachometer-alt',
            'id' => 'dashboard'
        ],
        [
            'label' => 'Users',
            'url' => 'admin_users.php',
            'icon' => 'fa-users',
            'id' => 'users'
        ],
        [
            'label' => 'Products',
            'url' => 'admin_product.php',
            'icon' => 'fa-box',
            'id' => 'products'
        ],
        [
            'label' => 'Orders',
            'url' => 'admin_order.php',
            'icon' => 'fa-shopping-cart',
            'id' => 'orders'
        ],
        [
            'label' => 'Settings',
            'url' => 'admin_settings.php',
            'icon' => 'fa-cog',
            'id' => 'settings'
        ]
    ];
}

// =============================================
// SELLER SIDEBAR RENDERER
// =============================================

/**
 * Render seller sidebar HTML
 */
function render_seller_sidebar($active_page = '') {
    $seller_id = get_current_user_id();
    $user = get_current_user();
    $profile = get_seller_profile($seller_id);
    $unread_messages = get_unread_message_count($seller_id, 'seller');
    $pending_orders = db_count("SELECT COUNT(*) FROM orders WHERE seller_id = ? AND status = 'pending'", [$seller_id]);
    
    $store_name = $profile['business_name'] ?? $user['full_name'] ?? 'My Store';
    $profile_image = get_profile_image_url($user['profile_image'] ?? null);
    
    $nav_items = get_seller_nav_items();
    
    $html = '
    <div class="seller-sidebar" id="sellerSidebar">
        <div class="sidebar-header">
            <div class="store-info">
                <img src="' . htmlspecialchars($profile_image) . '" alt="Store" class="store-avatar" onerror="this.src=\'../assets/images/default-avatar.png\'">
                <div class="store-details">
                    <h3>' . htmlspecialchars($store_name) . '</h3>
                    <span class="store-status online">● Online</span>
                </div>
            </div>
        </div>
        <nav class="sidebar-nav">';
    
    foreach ($nav_items as $item) {
        $is_active = ($active_page === $item['id']) ? 'active' : '';
        $badge = '';
        
        if ($item['id'] === 'messages' && $unread_messages > 0) {
            $badge = '<span class="nav-badge">' . $unread_messages . '</span>';
        }
        if ($item['id'] === 'orders' && $pending_orders > 0) {
            $badge = '<span class="nav-badge">' . $pending_orders . '</span>';
        }
        
        $html .= '
            <a href="' . $item['url'] . '" class="nav-item ' . $is_active . '">
                <i class="fas ' . $item['icon'] . '"></i>
                <span>' . $item['label'] . '</span>
                ' . $badge . '
            </a>';
    }
    
    $html .= '
            <a href="../Auth/logout.php" class="nav-item logout-btn">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </nav>
    </div>';
    
    return $html;
}

// =============================================
// ADMIN SIDEBAR RENDERER
// =============================================

/**
 * Render admin sidebar HTML
 */
function render_admin_sidebar($active_page = '') {
    $admin = get_admin_by_id($_SESSION['admin_id'] ?? 0);
    $admin_name = $admin['full_name'] ?? 'Admin';
    $pending_orders = db_count("SELECT COUNT(*) FROM orders WHERE status = 'pending'");
    
    $nav_items = get_admin_nav_items();
    
    $html = '
    <div class="admin-sidebar" id="adminSidebar">
        <div class="sidebar-header">
            <div class="admin-info">
                <div class="admin-avatar">
                    <i class="fas fa-user-shield"></i>
                </div>
                <div class="admin-details">
                    <h3>' . htmlspecialchars($admin_name) . '</h3>
                    <span class="admin-role">Administrator</span>
                </div>
            </div>
        </div>
        <nav class="sidebar-nav">';
    
    foreach ($nav_items as $item) {
        $is_active = ($active_page === $item['id']) ? 'active' : '';
        $badge = '';
        
        if ($item['id'] === 'orders' && $pending_orders > 0) {
            $badge = '<span class="nav-badge">' . $pending_orders . '</span>';
        }
        
        $html .= '
            <a href="' . $item['url'] . '" class="nav-item ' . $is_active . '">
                <i class="fas ' . $item['icon'] . '"></i>
                <span>' . $item['label'] . '</span>
                ' . $badge . '
            </a>';
    }
    
    $html .= '
            <a href="admin_logout.php" class="nav-item logout-btn">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </nav>
    </div>';
    
    return $html;
}

// =============================================
// PRODUCT CARD RENDERER
// =============================================

/**
 * Render product card HTML
 */
function render_product_card($product, $show_seller = true) {
    $image = get_product_image_url($product['image'] ?? null);
    $price = format_price($product['price']);
    $name = htmlspecialchars($product['name']);
    $seller_name = htmlspecialchars($product['seller_name'] ?? $product['store_name'] ?? 'Unknown');
    $seller_id = $product['seller_id'] ?? 0;
    $stock_status = get_stock_status($product['stock']);
    $rating = get_product_rating($product['id']);
    
    $original_price = '';
    if (!empty($product['original_price']) && $product['original_price'] > $product['price']) {
        $original_price = '<span class="original-price">' . format_price($product['original_price']) . '</span>';
    }
    
    $organic_badge = '';
    if (!empty($product['is_organic'])) {
        $organic_badge = '<span class="organic-badge">🌿 Organic</span>';
    }
    
    $stars = '';
    for ($i = 1; $i <= 5; $i++) {
        $stars .= ($i <= round($rating['avg_rating'])) ? '⭐' : '☆';
    }
    
    $seller_info = '';
    if ($show_seller) {
        // FIX: Wrapped the seller name in a clickable <a> tag
        $seller_info = '
        <p class="product-seller">
            <a href="seller_profile.php?id=' . $seller_id . '" style="text-decoration: none; color: inherit; transition: color 0.2s;" onmouseover="this.style.color=\'#2e7d32\'" onmouseout="this.style.color=\'inherit\'">
                <i class="fas fa-store"></i> ' . $seller_name . '
            </a>
        </p>';
    }
    
    return '
    <div class="product-card" data-product-id="' . $product['id'] . '">
        <a href="product_detail.php?id=' . $product['id'] . '" style="text-decoration: none; color: inherit; display: block;">
            <div class="product-image">
                <img src="' . htmlspecialchars($image) . '" alt="' . $name . '" loading="lazy" onerror="this.src=\'../assets/images/default-product.png\'">
                ' . $organic_badge . '
                <span class="stock-badge badge-' . $stock_status['class'] . '">' . $stock_status['label'] . '</span>
            </div>
        </a>
        <div class="product-info">
            <a href="product_detail.php?id=' . $product['id'] . '" style="text-decoration: none; color: inherit;">
                <h4 class="product-name" onmouseover="this.style.color=\'#2e7d32\'" onmouseout="this.style.color=\'#333\'" style="transition: color 0.2s;">' . $name . '</h4>
            </a>
            ' . $seller_info . '
            <div class="product-rating">
                <span class="stars">' . $stars . '</span>
                <span class="review-count">(' . $rating['total_reviews'] . ')</span>
            </div>
            <div class="product-price">
                <span class="current-price">' . $price . '</span>
                ' . $original_price . '
                <span class="unit">/' . htmlspecialchars($product['unit'] ?? 'kg') . '</span>
            </div>
            <div class="product-actions">
                <button class="btn-add-cart" onclick="addToCart(' . $product['id'] . ')">
                    <i class="fas fa-cart-plus"></i> Add to Cart
                </button>
                <button class="btn-wishlist" onclick="toggleWishlist(' . $product['id'] . ')">
                    <i class="fas fa-heart"></i>
                </button>
            </div>
        </div>
    </div>';
}

/**
 * Render product grid
 */
function render_product_grid($products, $show_seller = true) {
    if (empty($products)) {
        return '<div class="no-products">
                    <i class="fas fa-box-open" style="font-size:48px; color:#ccc;"></i>
                    <p>No products found</p>
                </div>';
    }
    
    $html = '<div class="product-grid">';
    foreach ($products as $product) {
        $html .= render_product_card($product, $show_seller);
    }
    $html .= '</div>';
    
    return $html;
}

// =============================================
// ORDER STATUS RENDERER
// =============================================

/**
 * Render order status badge
 */
function render_order_status_badge($status) {
    $status_info = get_order_status($status);
    return '<span class="status-badge status-' . $status_info['class'] . '">
                <i class="fas ' . $status_info['icon'] . '"></i> 
                ' . $status_info['label'] . '
            </span>';
}

/**
 * Render payment status badge
 */
function render_payment_status_badge($status) {
    $status_info = get_payment_status($status);
    return '<span class="payment-badge payment-' . $status_info['class'] . '">' . $status_info['label'] . '</span>';
}

/**
 * Render order tracking timeline
 */
function render_order_timeline($order) {
    $steps = [
        'pending' => ['label' => 'Order Placed', 'icon' => 'fa-clipboard-check', 'date' => $order['created_at']],
        'confirmed' => ['label' => 'Confirmed', 'icon' => 'fa-check-circle', 'date' => $order['confirmed_at']],
        'shipped' => ['label' => 'Shipped', 'icon' => 'fa-truck', 'date' => $order['shipped_at']],
        'delivered' => ['label' => 'Delivered', 'icon' => 'fa-box-open', 'date' => $order['delivered_at']]
    ];
    
    $status_order = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];
    $current_index = array_search($order['status'], $status_order);
    if ($current_index === false) $current_index = -1;
    
    $html = '<div class="order-timeline">';
    
    $step_index = 0;
    foreach ($steps as $key => $step) {
        $is_completed = ($step_index <= $current_index) ? 'completed' : '';
        $is_current = ($key === $order['status']) ? 'current' : '';
        $date_display = $step['date'] ? format_datetime($step['date'], 'M d, h:i A') : '';
        
        $html .= '
        <div class="timeline-step ' . $is_completed . ' ' . $is_current . '">
            <div class="step-icon">
                <i class="fas ' . $step['icon'] . '"></i>
            </div>
            <div class="step-info">
                <span class="step-label">' . $step['label'] . '</span>
                <span class="step-date">' . $date_display . '</span>
            </div>
        </div>';
        
        $step_index++;
    }
    
    $html .= '</div>';
    
        if ($order['status'] === 'cancelled') {
        $html .= '
        <div class="timeline-cancelled">
            <i class="fas fa-times-circle"></i>
            <span>Order Cancelled</span>
            <span class="cancel-date">' . format_datetime($order['cancelled_at']) . '</span>
            ' . (!empty($order['cancelled_reason']) ? '<p class="cancel-reason">Reason: ' . htmlspecialchars($order['cancelled_reason']) . '</p>' : '') . '
        </div>';
    }
    
    return $html;
}

// =============================================
// TABLE RENDERERS
// =============================================

/**
 * Render orders table for seller
 */
function render_seller_orders_table($orders) {
    if (empty($orders)) {
        return '<div class="no-data">
                    <i class="fas fa-shopping-bag" style="font-size:48px; color:#ccc;"></i>
                    <p>No orders found</p>
                </div>';
    }
    
    $html = '
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Order #</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th>Total</th>
                    <th>Payment</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>';
    
    foreach ($orders as $order) {
        $html .= '
                <tr>
                    <td><strong>' . htmlspecialchars($order['order_number']) . '</strong></td>
                    <td>' . htmlspecialchars($order['buyer_name']) . '</td>
                    <td>' . ($order['item_count'] ?? 0) . ' items</td>
                    <td>' . format_price($order['total_amount']) . '</td>
                    <td>' . get_payment_method($order['payment_method']) . '</td>
                    <td>' . render_order_status_badge($order['status']) . '</td>
                    <td>' . format_date($order['created_at']) . '</td>
                    <td>
                        <button class="btn-sm btn-view" onclick="viewOrder(' . $order['id'] . ')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </td>
                </tr>';
    }
    
    $html .= '
            </tbody>
        </table>
    </div>';
    
    return $html;
}

/**
 * Render products table for seller
 */
function render_seller_products_table($products) {
    if (empty($products)) {
        return '<div class="no-data">
                    <i class="fas fa-box-open" style="font-size:48px; color:#ccc;"></i>
                    <p>No products found. Add your first product!</p>
                </div>';
    }
    
    $html = '
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Image</th>
                    <th>Product Name</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Stock</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>';
    
    foreach ($products as $product) {
        $image = get_product_image_url($product['image']);
        $stock_status = get_stock_status($product['stock']);
        
        $html .= '
                <tr>
                    <td>
                        <img src="' . htmlspecialchars($image) . '" alt="' . htmlspecialchars($product['name']) . '" 
                             class="table-product-img" onerror="this.src=\'../assets/images/default-product.png\'">
                    </td>
                    <td><strong>' . htmlspecialchars($product['name']) . '</strong></td>
                    <td>' . htmlspecialchars($product['category_name'] ?? 'Uncategorized') . '</td>
                    <td>' . format_price($product['price']) . '</td>
                    <td>
                        <span class="stock-badge badge-' . $stock_status['class'] . '">
                            ' . $product['stock'] . ' (' . $stock_status['label'] . ')
                        </span>
                    </td>
                    <td>
                        <span class="status-badge status-' . ($product['status'] === 'active' ? 'success' : 'warning') . '">
                            ' . ucfirst($product['status']) . '
                        </span>
                    </td>
                    <td>
                        <button class="btn-sm btn-edit" onclick="editProduct(' . $product['id'] . ')">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn-sm btn-delete" onclick="deleteProduct(' . $product['id'] . ')">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>';
    }
    
    $html .= '
            </tbody>
        </table>
    </div>';
    
    return $html;
}

// =============================================
// STAT CARD RENDERERS
// =============================================

/**
 * Render stat card
 */
function render_stat_card($title, $value, $icon, $color = '#2e7d32', $subtitle = '') {
    return '
    <div class="stat-card" style="border-left: 4px solid ' . $color . ';">
        <div class="stat-icon" style="background: ' . $color . '20; color: ' . $color . ';">
            <i class="fas ' . $icon . '"></i>
        </div>
        <div class="stat-info">
            <h4 class="stat-value">' . $value . '</h4>
            <p class="stat-title">' . htmlspecialchars($title) . '</p>
            ' . ($subtitle ? '<span class="stat-subtitle">' . htmlspecialchars($subtitle) . '</span>' : '') . '
        </div>
    </div>';
}

/**
 * Render seller dashboard stat cards
 */
function render_seller_stat_cards($stats) {
    $html = '<div class="stat-cards-grid">';
    
    $html .= render_stat_card(
        'Total Revenue',
        format_price($stats['total_revenue']),
        'fa-peso-sign',
        '#2e7d32',
        $stats['delivered_orders'] . ' completed orders'
    );
    
    $html .= render_stat_card(
        'Total Orders',
        $stats['total_orders'],
        'fa-shopping-bag',
        '#1565c0',
        $stats['pending_orders'] . ' pending'
    );
    
    $html .= render_stat_card(
        'Products',
        $stats['total_products'],
        'fa-box',
        '#e65100',
        $stats['active_products'] . ' active'
    );
    
    $html .= render_stat_card(
        'Rating',
        $stats['avg_rating'] . '/5.0',
        'fa-star',
        '#f9a825',
        $stats['total_reviews'] . ' reviews'
    );
    
    $html .= '</div>';
    
    return $html;
}

/**
 * Render admin dashboard stat cards
 */
function render_admin_stat_cards($stats) {
    $html = '<div class="stat-cards-grid">';
    
    $html .= render_stat_card(
        'Total Revenue',
        format_price($stats['total_revenue']),
        'fa-peso-sign',
        '#2e7d32',
        'Today: ' . format_price($stats['today_revenue'])
    );
    
    $html .= render_stat_card(
        'Total Users',
        $stats['total_users'],
        'fa-users',
        '#1565c0',
        $stats['total_buyers'] . ' buyers, ' . $stats['total_sellers'] . ' sellers'
    );
    
    $html .= render_stat_card(
        'Total Orders',
        $stats['total_orders'],
        'fa-shopping-cart',
        '#e65100',
        $stats['pending_orders'] . ' pending, ' . $stats['today_orders'] . ' today'
    );
    
    $html .= render_stat_card(
        'Products',
        $stats['total_products'],
        'fa-box',
        '#6a1b9a',
        $stats['active_products'] . ' active'
    );
    
    $html .= '</div>';
    
    return $html;
}

// =============================================
// FORM HELPERS
// =============================================

/**
 * Render select dropdown for categories
 */
function render_category_select($selected_id = null, $name = 'category_id', $required = false) {
    $categories = get_all_categories();
    $req = $required ? 'required' : '';
    
    $html = '<select name="' . $name . '" id="' . $name . '" class="form-control" ' . $req . '>';
    $html .= '<option value="">Select Category</option>';
    
    foreach ($categories as $cat) {
        $selected = ($selected_id == $cat['id']) ? 'selected' : '';
        $html .= '<option value="' . $cat['id'] . '" ' . $selected . '>' . htmlspecialchars($cat['name']) . '</option>';
    }
    
    $html .= '</select>';
    
    return $html;
}

/**
 * Render select dropdown for product status
 */
function render_status_select($selected = 'active', $name = 'status') {
    $statuses = [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'out_of_stock' => 'Out of Stock',
        'pending' => 'Pending'
    ];
    
    $html = '<select name="' . $name . '" id="' . $name . '" class="form-control">';
    
    foreach ($statuses as $value => $label) {
        $sel = ($selected === $value) ? 'selected' : '';
        $html .= '<option value="' . $value . '" ' . $sel . '>' . $label . '</option>';
    }
    
    $html .= '</select>';
    
    return $html;
}

/**
 * Render select dropdown for units
 */
function render_unit_select($selected = 'kg', $name = 'unit') {
    $units = [
        'kg' => 'Kilogram (kg)',
        'g' => 'Gram (g)',
        'lb' => 'Pound (lb)',
        'piece' => 'Piece (pc)',
        'bundle' => 'Bundle',
        'pack' => 'Pack',
        'dozen' => 'Dozen',
        'sack' => 'Sack',
        'crate' => 'Crate',
        'tray' => 'Tray',
        'liter' => 'Liter (L)',
        'gallon' => 'Gallon'
    ];
    
    $html = '<select name="' . $name . '" id="' . $name . '" class="form-control">';
    
    foreach ($units as $value => $label) {
        $sel = ($selected === $value) ? 'selected' : '';
        $html .= '<option value="' . $value . '" ' . $sel . '>' . $label . '</option>';
    }
    
    $html .= '</select>';
    
    return $html;
}

/**
 * Render select dropdown for payment methods
 */
function render_payment_method_select($selected = 'cod', $name = 'payment_method') {
    $methods = [
        'cod' => 'Cash on Delivery (COD)',
        'gcash' => 'GCash',
        'bank_transfer' => 'Bank Transfer',
        'maya' => 'Maya'
    ];
    
    $html = '<select name="' . $name . '" id="' . $name . '" class="form-control">';
    
    foreach ($methods as $value => $label) {
        $sel = ($selected === $value) ? 'selected' : '';
        $html .= '<option value="' . $value . '" ' . $sel . '>' . $label . '</option>';
    }
    
    $html .= '</select>';
    
    return $html;
}

/**
 * Render Barangay select for Buenavista
 */
function render_barangay_select($selected = '', $name = 'barangay') {
    $barangays = [
        'Abilan', 'Agong-ong', 'Alubijid', 'Guinabsan',
        'Macasilao', 'Mahayahay', 'Mandamo', 'Manila de Bugabos',
        'Novele', 'Poblacion 1', 'Poblacion 2', 'Poblacion 3',
        'Poblacion 4', 'Poblacion 5', 'Poblacion 6', 'Poblacion 7',
        'Poblacion 8', 'Poblacion 9', 'Poblacion 10',
        'Rizal', 'Sacol', 'Sangay', 'Simbalan',
        'Talo-ao', 'Taod-oy', 'Tinucoran'
    ];
    
    $html = '<select name="' . $name . '" id="' . $name . '" class="form-control">';
    $html .= '<option value="">Select Barangay</option>';
    
    foreach ($barangays as $brgy) {
        $sel = ($selected === $brgy) ? 'selected' : '';
        $html .= '<option value="' . $brgy . '" ' . $sel . '>' . $brgy . '</option>';
    }
    
    $html .= '</select>';
    
    return $html;
}

// =============================================
// COMMON HTML COMPONENTS
// =============================================

/**
 * Render page header
 */
function render_page_header($title, $subtitle = '', $actions = '') {
    return '
    <div class="page-header">
        <div class="page-header-info">
            <h1 class="page-title">' . htmlspecialchars($title) . '</h1>
            ' . ($subtitle ? '<p class="page-subtitle">' . htmlspecialchars($subtitle) . '</p>' : '') . '
        </div>
        <div class="page-header-actions">
            ' . $actions . '
        </div>
    </div>';
}

/**
 * Render empty state
 */
/**
 * Render empty state
 */
function render_empty_state($icon, $title, $message, $action_url = '', $action_label = '') {
    $action_btn = '';
    if ($action_url && $action_label) {
        $action_btn = '<a href="' . $action_url . '" class="btn btn-primary">' . htmlspecialchars($action_label) . '</a>';
    }
    
    return '
    <div class="empty-state">
        <i class="fas ' . $icon . '" style="font-size:64px; color:#ccc; margin-bottom:20px;"></i>
        <h3>' . htmlspecialchars($title) . '</h3>
        <p>' . htmlspecialchars($message) . '</p>
        ' . $action_btn . '
    </div>';
}

/**
 * Render confirmation modal
 */
function render_confirm_modal($id = 'confirmModal') {
    return '
    <div class="modal-overlay" id="' . $id . '" style="display:none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="' . $id . '_title">Confirm Action</h3>
                <button class="modal-close" onclick="closeModal(\'' . $id . '\')">&times;</button>
            </div>
            <div class="modal-body">
                <p id="' . $id . '_message">Are you sure you want to proceed?</p>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal(\'' . $id . '\')">Cancel</button>
                <button class="btn btn-danger" id="' . $id . '_confirm">Confirm</button>
            </div>
        </div>
    </div>';
}

/**
 * Render loading spinner
 */
function render_loading($message = 'Loading...') {
    return '
    <div class="loading-spinner" id="loadingSpinner" style="display:none;">
        <div class="spinner"></div>
        <p>' . htmlspecialchars($message) . '</p>
    </div>';
}

/**
 * Render toast notification container
 */
function render_toast_container() {
    return '<div class="toast-container" id="toastContainer"></div>';
}

// =============================================
// COMMON CSS STYLES
// =============================================

/**
 * Get common CSS styles used across all pages
 */
function get_common_styles() {
    return '
    <style>
        /* ===== RESET & BASE ===== */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; background: #f5f5f5; color: #333; }
        a { text-decoration: none; color: inherit; }
        
        /* ===== STAT CARDS ===== */
        .stat-cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            transition: transform 0.2s;
        }
        .stat-card:hover { transform: translateY(-2px); }
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }
        .stat-value { font-size: 24px; font-weight: 700; color: #333; }
        .stat-title { font-size: 13px; color: #888; margin-top: 2px; }
        .stat-subtitle { font-size: 11px; color: #aaa; }
        
        /* ===== PRODUCT GRID ===== */
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        .product-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .product-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.12);
        }
        .product-image {
            position: relative;
            height: 180px;
            overflow: hidden;
        }
        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .organic-badge {
            position: absolute;
            top: 8px;
            left: 8px;
            background: #2e7d32;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
        }
        .stock-badge {
            position: absolute;
            top: 8px;
            right: 8px;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-success { background: #e8f5e9; color: #2e7d32; }
        .badge-warning { background: #fff3e0; color: #e65100; }
        .badge-danger { background: #ffebee; color: #c62828; }
        .badge-info { background: #e3f2fd; color: #1565c0; }
        .product-info { padding: 15px; }
        .product-name { font-size: 15px; font-weight: 600; margin-bottom: 5px; color: #333; }
        .product-seller { font-size: 12px; color: #888; margin-bottom: 5px; }
        .product-rating { margin-bottom: 5px; font-size: 12px; }
        .review-count { color: #888; }
        .product-price { margin-bottom: 10px; }
        .current-price { font-size: 18px; font-weight: 700; color: #2e7d32; }
        .original-price { font-size: 13px; color: #999; text-decoration: line-through; margin-left: 5px; }
        .unit { font-size: 12px; color: #888; }
        .product-actions { display: flex; gap: 8px; }
        .btn-add-cart {
            flex: 1;
            padding: 8px;
            background: #2e7d32;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            transition: background 0.2s;
        }
        .btn-add-cart:hover { background: #1b5e20; }
        .btn-wishlist {
            padding: 8px 12px;
            background: #fff;
            border: 1px solid #ddd;
            border-radius: 8px;
            cursor: pointer;
            color: #e91e63;
            transition: all 0.2s;
        }
        .btn-wishlist:hover { background: #fce4ec; }
        
        /* ===== DATA TABLE ===== */
        .table-responsive { overflow-x: auto; }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        .data-table th {
            background: #2e7d32;
            color: white;
            padding: 12px 15px;
            text-align: left;
            font-size: 13px;
            font-weight: 600;
        }
        .data-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #f0f0f0;
            font-size: 13px;
        }
        .data-table tr:hover { background: #f9f9f9; }
        .table-product-img {
            width: 45px;
            height: 45px;
            border-radius: 8px;
            object-fit: cover;
        }
        
        /* ===== STATUS BADGES ===== */
        .status-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .status-success { background: #e8f5e9; color: #2e7d32; }
        .status-warning { background: #fff3e0; color: #e65100; }
        .status-danger { background: #ffebee; color: #c62828; }
        .status-info { background: #e3f2fd; color: #1565c0; }
        .status-primary { background: #e8eaf6; color: #283593; }
        .status-secondary { background: #f5f5f5; color: #616161; }
        
        .payment-badge {
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        .payment-success { background: #e8f5e9; color: #2e7d32; }
        .payment-warning { background: #fff3e0; color: #e65100; }
        .payment-info { background: #e3f2fd; color: #1565c0; }
        
        /* ===== BUTTONS ===== */
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-primary { background: #2e7d32; color: white; }
        .btn-primary:hover { background: #1b5e20; }
        .btn-secondary { background: #757575; color: white; }
        .btn-secondary:hover { background: #616161; }
        .btn-danger { background: #c62828; color: white; }
        .btn-danger:hover { background: #b71c1c; }
        .btn-warning { background: #e65100; color: white; }
        .btn-warning:hover { background: #bf360c; }
        .btn-info { background: #1565c0; color: white; }
        .btn-info:hover { background: #0d47a1; }
        .btn-outline {
            background: transparent;
            border: 2px solid #2e7d32;
            color: #2e7d32;
        }
        .btn-outline:hover { background: #2e7d32; color: white; }
        .btn-sm { padding: 6px 12px; font-size: 12px; border-radius: 6px; border: none; cursor: pointer; }
        .btn-edit { background: #e3f2fd; color: #1565c0; }
        .btn-edit:hover { background: #1565c0; color: white; }
        .btn-delete { background: #ffebee; color: #c62828; }
        .btn-delete:hover { background: #c62828; color: white; }
        .btn-view { background: #e8f5e9; color: #2e7d32; }
        .btn-view:hover { background: #2e7d32; color: white; }
        
        /* ===== FORMS ===== */
        .form-group { margin-bottom: 15px; }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            font-size: 13px;
            color: #555;
        }
        .form-control {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.2s;
        }
        .form-control:focus {
            outline: none;
            border-color: #2e7d32;
            box-shadow: 0 0 0 3px rgba(46,125,50,0.1);
        }
        textarea.form-control { resize: vertical; min-height: 80px; }
        
        /* ===== SIDEBAR ===== */
        .seller-sidebar, .admin-sidebar {
            width: 260px;
            height: 100vh;
            background: white;
            position: fixed;
            left: 0;
            top: 0;
            box-shadow: 2px 0 10px rgba(0,0,0,0.08);
            z-index: 100;
            overflow-y: auto;
        }
        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid #f0f0f0;
        }
        .store-info, .admin-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .store-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            object-fit: cover;
        }
        .admin-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: #2e7d32;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }
        .store-details h3, .admin-details h3 {
            font-size: 15px;
            font-weight: 600;
        }
        .store-status { font-size: 12px; color: #2e7d32; }
        .admin-role { font-size: 12px; color: #888; }
        .sidebar-nav { padding: 10px 0; }
        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            color: #555;
            font-size: 14px;
            transition: all 0.2s;
            position: relative;
        }
        .nav-item:hover { background: #f5f5f5; color: #2e7d32; }
        .nav-item.active {
            background: #e8f5e9;
            color: #2e7d32;
            font-weight: 600;
            border-right: 3px solid #2e7d32;
        }
        .nav-item i { width: 20px; text-align: center; }
                .nav-badge {
            position: absolute;
            right: 15px;
            background: #c62828;
            color: white;
            font-size: 11px;
            padding: 2px 7px;
            border-radius: 10px;
            font-weight: 600;
        }
        .logout-btn { color: #c62828 !important; margin-top: 20px; border-top: 1px solid #f0f0f0; }
        .logout-btn:hover { background: #ffebee !important; }
        
        /* ===== MAIN CONTENT ===== */
        .main-content {
            margin-left: 260px;
            padding: 25px;
            min-height: 100vh;
        }
        
        /* ===== PAGE HEADER ===== */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 15px;
        }
        .page-title { font-size: 24px; font-weight: 700; color: #333; }
        .page-subtitle { font-size: 14px; color: #888; margin-top: 3px; }
        
        /* ===== CARDS ===== */
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }
        .card-header {
            padding: 15px 20px;
            border-bottom: 1px solid #f0f0f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .card-header h3 { font-size: 16px; font-weight: 600; }
        .card-body { padding: 20px; }
        .card-footer {
            padding: 15px 20px;
            border-top: 1px solid #f0f0f0;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        /* ===== MODAL ===== */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }
        .modal-content {
            background: white;
            border-radius: 12px;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
        .modal-header {
            padding: 15px 20px;
            border-bottom: 1px solid #f0f0f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .modal-header h3 { font-size: 18px; font-weight: 600; }
        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #888;
            padding: 0 5px;
        }
        .modal-close:hover { color: #333; }
        .modal-body { padding: 20px; }
        .modal-footer {
            padding: 15px 20px;
            border-top: 1px solid #f0f0f0;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        /* ===== ORDER TIMELINE ===== */
        .order-timeline {
            display: flex;
            justify-content: space-between;
            padding: 20px 0;
            position: relative;
        }
        .order-timeline::before {
            content: "";
            position: absolute;
            top: 35px;
            left: 10%;
            right: 10%;
            height: 3px;
            background: #e0e0e0;
        }
        .timeline-step {
            display: flex;
            flex-direction: column;
            align-items: center;
            position: relative;
            z-index: 1;
            flex: 1;
        }
        .step-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e0e0e0;
            color: #999;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            margin-bottom: 8px;
        }
        .timeline-step.completed .step-icon {
            background: #2e7d32;
            color: white;
        }
        .timeline-step.current .step-icon {
            background: #1565c0;
            color: white;
            box-shadow: 0 0 0 4px rgba(21,101,192,0.2);
        }
        .step-label { font-size: 12px; font-weight: 600; color: #555; }
        .step-date { font-size: 11px; color: #999; }
        .timeline-cancelled {
            text-align: center;
            padding: 15px;
            background: #ffebee;
            border-radius: 8px;
            margin-top: 10px;
            color: #c62828;
        }
        .cancel-reason { font-size: 13px; margin-top: 5px; color: #555; }
        
        /* ===== EMPTY STATE ===== */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
        }
        .empty-state h3 { font-size: 18px; color: #555; margin-bottom: 8px; }
        .empty-state p { font-size: 14px; color: #888; margin-bottom: 20px; }
        
        /* ===== NO DATA ===== */
        .no-data, .no-products {
            text-align: center;
            padding: 40px 20px;
            color: #888;
        }
        
        /* ===== LOADING SPINNER ===== */
        .loading-spinner {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255,255,255,0.8);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            z-index: 9999;
        }
        .spinner {
            width: 40px;
            height: 40px;
            border: 4px solid #e0e0e0;
            border-top: 4px solid #2e7d32;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            margin-bottom: 10px;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        
        /* ===== TOAST NOTIFICATIONS ===== */
        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 10000;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .toast {
            padding: 12px 20px;
            border-radius: 8px;
            color: white;
            font-size: 14px;
            min-width: 250px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            animation: slideIn 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .toast-success { background: #2e7d32; }
        .toast-error { background: #c62828; }
        .toast-warning { background: #e65100; }
        .toast-info { background: #1565c0; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        
        /* ===== SEARCH BAR ===== */
        .search-bar {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        .search-input {
            flex: 1;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
        }
        .search-input:focus { outline: none; border-color: #2e7d32; }
        .search-btn {
            padding: 10px 20px;
            background: #2e7d32;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
        }
        
        /* ===== FILTER TABS ===== */
        .filter-tabs {
            display: flex;
            gap: 5px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .filter-tab {
            padding: 8px 16px;
            border: 1px solid #ddd;
            border-radius: 20px;
            background: white;
            cursor: pointer;
            font-size: 13px;
            transition: all 0.2s;
        }
        .filter-tab:hover { border-color: #2e7d32; color: #2e7d32; }
        .filter-tab.active {
            background: #2e7d32;
            color: white;
            border-color: #2e7d32;
        }
        
        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .seller-sidebar, .admin-sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
            .stat-cards-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .product-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .order-timeline {
                flex-direction: column;
                gap: 15px;
            }
            .order-timeline::before { display: none; }
            .timeline-step { flex-direction: row; gap: 10px; }
            .data-table { font-size: 12px; }
            .data-table th, .data-table td { padding: 8px 10px; }
        }
        
        @media (max-width: 480px) {
            .stat-cards-grid {
                grid-template-columns: 1fr;
            }
            .product-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>';
}

// =============================================
// COMMON JAVASCRIPT
// =============================================

/**
 * Get common JavaScript used across all pages
 */
function get_common_scripts() {
    return '
    <script>
        // ===== TOAST NOTIFICATION =====
        function showToast(message, type = "success", duration = 3000) {
            const container = document.getElementById("toastContainer");
            if (!container) return;
            
            const toast = document.createElement("div");
            toast.className = "toast toast-" + type;
            
            const icons = {
                success: "fa-check-circle",
                error: "fa-times-circle",
                warning: "fa-exclamation-triangle",
                info: "fa-info-circle"
            };
            
            toast.innerHTML = \'<i class="fas \' + (icons[type] || icons.info) + \'"></i>\' + message;
            container.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = "slideIn 0.3s ease reverse";
                setTimeout(() => toast.remove(), 300);
            }, duration);
        }
        
        // ===== MODAL FUNCTIONS =====
        function openModal(modalId) {
            document.getElementById(modalId).style.display = "flex";
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = "none";
        }
        
        function confirmAction(title, message, callback) {
            const modal = document.getElementById("confirmModal");
            if (!modal) return callback();
            
            document.getElementById("confirmModal_title").textContent = title;
            document.getElementById("confirmModal_message").textContent = message;
            
            const confirmBtn = document.getElementById("confirmModal_confirm");
            const newBtn = confirmBtn.cloneNode(true);
            confirmBtn.parentNode.replaceChild(newBtn, confirmBtn);
            newBtn.id = "confirmModal_confirm";
            
            newBtn.addEventListener("click", function() {
                closeModal("confirmModal");
                callback();
            });
            
            openModal("confirmModal");
        }
        
        // ===== LOADING SPINNER =====
        function showLoading() {
            const spinner = document.getElementById("loadingSpinner");
            if (spinner) spinner.style.display = "flex";
        }
        
        function hideLoading() {
            const spinner = document.getElementById("loadingSpinner");
            if (spinner) spinner.style.display = "none";
        }
        
        // ===== CART FUNCTIONS =====
        function addToCart(productId, quantity = 1) {
            fetch("../Config/database.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: "cart_action=add&product_id=" + productId + "&quantity=" + quantity
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, "success");
                    updateCartBadge(data.data.cart_count);
                } else {
                    showToast(data.message, "error");
                }
            })
            .catch(err => {
                showToast("Failed to add to cart", "error");
                console.error(err);
            });
        }
        
        function updateCartQuantity(productId, quantity) {
            fetch("../Config/database.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: "cart_action=update&product_id=" + productId + "&quantity=" + quantity
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    updateCartBadge(data.data.cart_count);
                    if (typeof updateCartDisplay === "function") {
                        updateCartDisplay();
                    }
                }
            })
            .catch(err => console.error(err));
        }
        
        function removeFromCart(productId) {
            confirmAction("Remove Item", "Remove this item from your cart?", function() {
                fetch("../Config/database.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/x-www-form-urlencoded" },
                    body: "cart_action=remove&product_id=" + productId
                })
                .then(res => res.json())
                                .then(data => {
                    if (data.success) {
                        showToast("Item removed from cart", "success");
                        updateCartBadge(data.data.cart_count);
                        if (typeof updateCartDisplay === "function") {
                            updateCartDisplay();
                        }
                        // Remove the item row from DOM
                        const itemRow = document.querySelector("[data-cart-product=\"" + productId + "\"]");
                        if (itemRow) itemRow.remove();
                    }
                })
                .catch(err => console.error(err));
            });
        }
        
        function updateCartBadge(count) {
            const badges = document.querySelectorAll(".cart-badge, .cart-count");
            badges.forEach(badge => {
                badge.textContent = count;
                badge.style.display = count > 0 ? "inline-flex" : "none";
            });
        }
        
        // ===== WISHLIST FUNCTIONS =====
        function toggleWishlist(productId) {
            fetch("../Config/database.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: "wishlist_action=toggle&product_id=" + productId
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message, "success");
                    const btn = document.querySelector("[data-wishlist=\"" + productId + "\"]");
                    if (btn) {
                        btn.classList.toggle("active", data.data.in_wishlist);
                    }
                } else {
                    showToast(data.message, "error");
                }
            })
            .catch(err => {
                showToast("Please login first", "error");
                console.error(err);
            });
        }
        
        // ===== NOTIFICATION FUNCTIONS =====
        function markNotificationRead(notificationId) {
            fetch("../Config/database.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: "notification_action=mark_read&notification_id=" + notificationId
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const notifItem = document.querySelector("[data-notification=\"" + notificationId + "\"]");
                    if (notifItem) notifItem.classList.remove("unread");
                    updateNotificationBadge(data.data.unread_count);
                }
            })
            .catch(err => console.error(err));
        }
        
        function markAllNotificationsRead() {
            fetch("../Config/database.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: "notification_action=mark_all_read"
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    document.querySelectorAll(".notification-item.unread").forEach(item => {
                        item.classList.remove("unread");
                    });
                    updateNotificationBadge(0);
                    showToast("All notifications marked as read", "success");
                }
            })
            .catch(err => console.error(err));
        }
        
        function updateNotificationBadge(count) {
            const badges = document.querySelectorAll(".notification-badge, .notif-count");
            badges.forEach(badge => {
                badge.textContent = count;
                badge.style.display = count > 0 ? "inline-flex" : "none";
            });
        }
        
        // ===== ORDER FUNCTIONS =====
        function viewOrder(orderId) {
            window.location.href = "order_detail.php?id=" + orderId;
        }
        
        function updateOrderStatus(orderId, status) {
            const statusLabels = {
                confirmed: "confirm",
                processing: "process",
                shipped: "ship",
                delivered: "mark as delivered",
                cancelled: "cancel"
            };
            
            const label = statusLabels[status] || status;
            
            confirmAction(
                "Update Order Status",
                "Are you sure you want to " + label + " this order?",
                function() {
                    showLoading();
                    
                    fetch("order_action.php", {
                        method: "POST",
                        headers: { "Content-Type": "application/x-www-form-urlencoded" },
                        body: "action=update_status&order_id=" + orderId + "&status=" + status
                    })
                    .then(res => res.json())
                    .then(data => {
                        hideLoading();
                        if (data.success) {
                            showToast("Order status updated!", "success");
                            setTimeout(() => location.reload(), 1000);
                        } else {
                            showToast(data.message || "Failed to update", "error");
                        }
                    })
                    .catch(err => {
                        hideLoading();
                        showToast("Something went wrong", "error");
                        console.error(err);
                    });
                }
            );
        }
        
        // ===== PRODUCT FUNCTIONS =====
        function editProduct(productId) {
            window.location.href = "product.php?action=edit&id=" + productId;
        }
        
        function deleteProduct(productId) {
            confirmAction(
                "Delete Product",
                "Are you sure you want to delete this product? This action cannot be undone.",
                function() {
                    showLoading();
                    
                    fetch("product.php", {
                        method: "POST",
                        headers: { "Content-Type": "application/x-www-form-urlencoded" },
                        body: "action=delete&product_id=" + productId
                    })
                    .then(res => res.json())
                    .then(data => {
                        hideLoading();
                        if (data.success) {
                            showToast("Product deleted!", "success");
                            const row = document.querySelector("[data-product-id=\"" + productId + "\"]");
                            if (row) row.remove();
                            setTimeout(() => location.reload(), 1000);
                        } else {
                            showToast(data.message || "Failed to delete", "error");
                        }
                    })
                    .catch(err => {
                        hideLoading();
                        showToast("Something went wrong", "error");
                        console.error(err);
                    });
                }
            );
        }
        
        // ===== SEARCH FUNCTION =====
        function searchProducts(formId) {
            const form = document.getElementById(formId);
            if (!form) return;
            
            const keyword = form.querySelector("[name=keyword]").value;
            const category = form.querySelector("[name=category]") ? form.querySelector("[name=category]").value : "";
            const sort = form.querySelector("[name=sort]") ? form.querySelector("[name=sort]").value : "";
            
            let url = "?keyword=" + encodeURIComponent(keyword);
            if (category) url += "&category=" + encodeURIComponent(category);
            if (sort) url += "&sort=" + encodeURIComponent(sort);
            
            window.location.href = url;
        }
        
        // ===== FILTER TABS =====
        function filterByStatus(status) {
            const url = new URL(window.location.href);
            url.searchParams.set("status", status);
            url.searchParams.delete("page");
            window.location.href = url.toString();
        }
        
        // ===== IMAGE PREVIEW =====
        function previewImage(input, previewId) {
            const preview = document.getElementById(previewId);
            if (!preview) return;
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = "block";
                };
                reader.readAsDataURL(input.files[0]);
            }
        }
        
        // ===== FORMAT CURRENCY =====
        function formatPrice(amount) {
            return "₱" + parseFloat(amount).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, "$&,");
        }
        
        // ===== TIME AGO =====
        function timeAgo(dateString) {
            const now = new Date();
            const date = new Date(dateString);
            const seconds = Math.floor((now - date) / 1000);
            
            if (seconds < 60) return "Just now";
            if (seconds < 3600) return Math.floor(seconds / 60) + "m ago";
            if (seconds < 86400) return Math.floor(seconds / 3600) + "h ago";
            if (seconds < 604800) return Math.floor(seconds / 86400) + "d ago";
            return date.toLocaleDateString();
        }
        
        // ===== FORM VALIDATION =====
        function validateForm(formId, rules) {
            const form = document.getElementById(formId);
            if (!form) return false;
            
            let isValid = true;
            
            // Clear previous errors
            form.querySelectorAll(".form-error").forEach(el => el.remove());
            form.querySelectorAll(".input-error").forEach(el => el.classList.remove("input-error"));
            
            for (const [field, rule] of Object.entries(rules)) {
                const input = form.querySelector("[name=" + field + "]");
                if (!input) continue;
                
                const value = input.value.trim();
                let error = null;
                
                if (rule.required && !value) {
                    error = rule.label + " is required";
                } else if (rule.minLength && value.length < rule.minLength) {
                    error = rule.label + " must be at least " + rule.minLength + " characters";
                } else if (rule.maxLength && value.length > rule.maxLength) {
                    error = rule.label + " must be less than " + rule.maxLength + " characters";
                } else if (rule.email && value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
                    error = "Please enter a valid email";
                } else if (rule.number && value && isNaN(value)) {
                    error = rule.label + " must be a number";
                } else if (rule.min && parseFloat(value) < rule.min) {
                    error = rule.label + " must be at least " + rule.min;
                }
                
                if (error) {
                    isValid = false;
                    input.classList.add("input-error");
                    const errorEl = document.createElement("span");
                    errorEl.className = "form-error";
                    errorEl.style.cssText = "color:#c62828; font-size:12px; display:block; margin-top:3px;";
                    errorEl.textContent = error;
                    input.parentNode.appendChild(errorEl);
                }
            }
            
            return isValid;
        }
        
        // ===== DEBOUNCE FUNCTION =====
        function debounce(func, wait = 300) {
            let timeout;
            return function(...args) {
                clearTimeout(timeout);
                timeout = setTimeout(() => func.apply(this, args), wait);
            };
        }
        
        // ===== MOBILE SIDEBAR TOGGLE =====
        function toggleSidebar() {
            const sidebar = document.querySelector(".seller-sidebar, .admin-sidebar");
            if (sidebar) {
                sidebar.classList.toggle("sidebar-open");
            }
        }
        
        // ===== AUTO-CLOSE ALERTS =====
        document.addEventListener("DOMContentLoaded", function() {
            // Auto close flash messages after 5 seconds
            setTimeout(function() {
                document.querySelectorAll(".flash-message, .alert-auto-close").forEach(el => {
                    el.style.transition = "opacity 0.5s";
                    el.style.opacity = "0";
                    setTimeout(() => el.remove(), 500);
                });
            }, 5000);
            
            // Close modal on outside click
            document.querySelectorAll(".modal-overlay").forEach(modal => {
                modal.addEventListener("click", function(e) {
                    if (e.target === this) {
                        this.style.display = "none";
                    }
                });
            });
        });
    </script>';
}

// =============================================
// PAGE TEMPLATE FUNCTIONS
// =============================================

/**
 * Render complete seller page head
 */
function render_seller_head($title = 'AgriLink Seller') {
    return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . htmlspecialchars($title) . ' - AgriLink</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    ' . get_common_styles() . '
</head>
<body>';
}

/**
 * Render complete seller page footer
 */
function render_seller_footer() {
    return render_confirm_modal() . 
           render_loading() . 
           render_toast_container() . 
           get_common_scripts() . 
           '</body></html>';
}

/**
 * Render complete admin page head
 */
function render_admin_head($title = 'AgriLink Admin') {
    return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . htmlspecialchars($title) . ' - AgriLink Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    ' . get_common_styles() . '
</head>
<body>';
}

/**
 * Render complete admin page footer
 */
function render_admin_footer() {
    return render_confirm_modal() . 
           render_loading() . 
           render_toast_container() . 
           get_common_scripts() . 
           '</body></html>';
}

/**
 * Render complete buyer page head
 */
function render_buyer_head($title = 'AgriLink') {
    return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . htmlspecialchars($title) . ' - AgriLink</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    ' . get_common_styles() . '
</head>
<body>';
}

/**
 * Render complete buyer page footer
 */
function render_buyer_footer() {
    return render_confirm_modal() . 
           render_loading() . 
           render_toast_container() . 
           get_common_scripts() . 
           '</body></html>';
}

// =============================================
// 1. GET TOTAL SALES (REVENUE)
// =============================================
if (!function_exists('get_seller_total_sales')) {
    function get_seller_total_sales($seller_id) {
        try {
            // This sums the total_amount of all successful orders for the seller
            // It ignores any order with a 'cancelled' status
            $sql = "SELECT COALESCE(SUM(total_amount), 0) as total_sales 
                    FROM orders 
                    WHERE seller_id = ? AND status != 'cancelled'";
            
            $result = db_select_one($sql, [$seller_id]);
            return floatval($result['total_sales'] ?? 0);
        } catch (Exception $e) {
            return 0;
        }
    }
}

// =============================================
// 2. GET TOTAL UNIQUE CUSTOMERS
// =============================================
if (!function_exists('get_seller_total_customers')) {
    function get_seller_total_customers($seller_id) {
        try {
            // Try to count unique customers using 'buyer_id'
            $sql = "SELECT COUNT(DISTINCT buyer_id) as total_customers 
                    FROM orders 
                    WHERE seller_id = ?";
            $result = db_select_one($sql, [$seller_id]);
            return intval($result['total_customers'] ?? 0);
            
        } catch(Exception $e) {
            // Fallback: If your database uses 'user_id' instead of 'buyer_id'
            try {
                $sql = "SELECT COUNT(DISTINCT user_id) as total_customers 
                        FROM orders 
                        WHERE seller_id = ?";
                $result = db_select_one($sql, [$seller_id]);
                return intval($result['total_customers'] ?? 0);
            } catch (Exception $e2) {
                return 0; // Safe fallback if no orders table exists yet
            }
        }
    }
}

?>