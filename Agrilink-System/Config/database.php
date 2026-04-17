<?php
// =============================================
// AGRILINK - DATABASE CONNECTION & FUNCTIONS
// File: /Config/database.php
// =============================================

class Database {
    private static $connection = null;
    private static $host = 'localhost';
    private static $dbname = 'agrilink_db';
    private static $username = 'root';
    private static $password = '';

    // =============================================
    // GET DATABASE CONNECTION
    // =============================================
    public static function getConnection() {
        if (self::$connection === null) {
            try {
                self::$connection = new PDO(
                    "mysql:host=" . self::$host . ";dbname=" . self::$dbname . ";charset=utf8mb4",
                    self::$username,
                    self::$password,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false
                    ]
                );
            } catch (PDOException $e) {
                error_log("Database Connection Error: " . $e->getMessage());
                die("Database connection failed. Please try again later.");
            }
        }
        return self::$connection;
    }
}

// =============================================
// CORE DATABASE HELPER FUNCTIONS
// =============================================

/**
 * Select multiple rows
 */
function db_select($query, $params = []) {
    try {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("DB Select Error: " . $e->getMessage());
        return [];
    }
}

/**
 * Select single row
 */
function db_select_one($query, $params = []) {
    try {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("DB Select One Error: " . $e->getMessage());
        return null;
    }
}

/**
 * Insert, Update, Delete - Returns affected rows
 */
function db_execute($query, $params = []) {
    try {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->rowCount();
    } catch (PDOException $e) {
        error_log("DB Execute Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Insert and return last insert ID
 */
function db_insert($query, $params = []) {
    try {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $pdo->lastInsertId();
    } catch (PDOException $e) {
        error_log("DB Insert Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Count rows
 */
function db_count($query, $params = []) {
    try {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log("DB Count Error: " . $e->getMessage());
        return 0;
    }
}

// =============================================
// USER FUNCTIONS
// =============================================

/**
 * Get user by ID
 */
function get_user_by_id($user_id) {
    return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
}

/**
 * Get user by email
 */
function get_user_by_email($email) {
    return db_select_one("SELECT * FROM users WHERE email = ?", [$email]);
}

/**
 * Get user by full name
 */
function get_user_by_name($full_name) {
    return db_select_one("SELECT * FROM users WHERE full_name = ?", [$full_name]);
}

/**
 * Update last login
 */
function update_last_login($user_id) {
    return db_execute("UPDATE users SET last_login = NOW() WHERE id = ?", [$user_id]);
}

/**
 * Create new user - Returns user ID
 */
function create_user($first_name, $last_name, $email, $password, $role = 'buyer', $birthday = null, $address = null) {
    $full_name = trim($first_name . ' ' . $last_name);
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    return db_insert(
        "INSERT INTO users (first_name, last_name, full_name, email, password, role, birthday, address) 
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        [$first_name, $last_name, $full_name, $email, $hashed_password, $role, $birthday, $address]
    );
}

/**
 * Update user profile
 */
function update_user_profile($user_id, $data) {
    $fields = [];
    $params = [];
    
    $allowed = ['first_name', 'last_name', 'full_name', 'email', 'phone', 'birthday', 'address', 'profile_image'];
    
    foreach ($allowed as $field) {
        if (isset($data[$field])) {
            $fields[] = "$field = ?";
            $params[] = $data[$field];
        }
    }
    
    if (empty($fields)) return false;
    
    $params[] = $user_id;
    $query = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?";
    return db_execute($query, $params);
}

/**
 * Verify password
 */
function verify_password($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Check if email exists
 */
function email_exists($email) {
    return db_count("SELECT COUNT(*) FROM users WHERE email = ?", [$email]) > 0;
}

// =============================================
// SELLER PROFILE FUNCTIONS
// =============================================

/**
 * Get seller profile by user ID
 */
function get_seller_profile($user_id) {
    return db_select_one(
        "SELECT sp.*, u.first_name, u.last_name, u.full_name, u.email, u.phone, u.profile_image, u.created_at as member_since
         FROM seller_profiles sp 
         JOIN users u ON sp.user_id = u.id 
         WHERE sp.user_id = ?",
        [$user_id]
    );
}

/**
 * Create seller profile
 */
function create_seller_profile($user_id, $business_name = null) {
    $user = get_user_by_id($user_id);
    if (!$user) return false;
    
    return db_insert(
        "INSERT INTO seller_profiles (user_id, business_name, owner_name, business_email) 
         VALUES (?, ?, ?, ?)",
        [$user_id, $business_name, $user['full_name'], $user['email']]
    );
}

/**
 * Update seller profile
 */
function update_seller_profile($user_id, $data) {
    $fields = [];
    $params = [];
    
    $allowed = ['business_name', 'owner_name', 'business_email', 'business_phone', 
                'business_address', 'business_description', 'store_logo', 'store_banner',
                'barangay', 'municipality', 'province'];
    
    foreach ($allowed as $field) {
        if (isset($data[$field])) {
            $fields[] = "$field = ?";
            $params[] = $data[$field];
        }
    }
    
    if (empty($fields)) return false;
    
    $params[] = $user_id;
    $query = "UPDATE seller_profiles SET " . implode(', ', $fields) . " WHERE user_id = ?";
    return db_execute($query, $params);
}

// =============================================
// PRODUCT FUNCTIONS
// =============================================

/**
 * Get all products for a seller
 */
function get_seller_products($seller_id, $status = null) {
    if ($status) {
        return db_select(
            "SELECT p.*, c.name as category_name 
             FROM products p 
             LEFT JOIN categories c ON p.category_id = c.id 
             WHERE p.seller_id = ? AND p.status = ? 
             ORDER BY p.created_at DESC",
            [$seller_id, $status]
        );
    }
    return db_select(
        "SELECT p.*, c.name as category_name 
         FROM products p 
         LEFT JOIN categories c ON p.category_id = c.id 
         WHERE p.seller_id = ? 
         ORDER BY p.created_at DESC",
        [$seller_id]
    );
}

/**
 * Get single product
 */
function get_product($product_id) {
    return db_select_one(
        "SELECT p.*, c.name as category_name, u.full_name as seller_name 
         FROM products p 
         LEFT JOIN categories c ON p.category_id = c.id 
         LEFT JOIN users u ON p.seller_id = u.id 
         WHERE p.id = ?",
        [$product_id]
    );
}

/**
 * Get products by category
 */
function get_products_by_category($category_slug, $limit = 50) {
    return db_select(
        "SELECT p.*, c.name as category_name, u.full_name as seller_name,
                sp.business_name as store_name
         FROM products p 
         LEFT JOIN categories c ON p.category_id = c.id 
         LEFT JOIN users u ON p.seller_id = u.id 
         LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
         WHERE c.slug = ? AND p.status = 'active' 
         ORDER BY p.created_at DESC 
         LIMIT ?",
        [$category_slug, $limit]
    );
}

/**
 * Search products
 */
function search_products($keyword, $limit = 50) {
    $search = "%$keyword%";
    return db_select(
        "SELECT p.*, c.name as category_name, u.full_name as seller_name 
         FROM products p 
         LEFT JOIN categories c ON p.category_id = c.id 
         LEFT JOIN users u ON p.seller_id = u.id 
         WHERE p.status = 'active' AND (p.name LIKE ? OR p.description LIKE ?) 
         ORDER BY p.created_at DESC 
         LIMIT ?",
        [$search, $search, $limit]
    );
}

/**
 * Get all active products
 */
function get_all_active_products($limit = 50) {
    return db_select(
        "SELECT p.*, c.name as category_name, u.full_name as seller_name,
                sp.business_name as store_name
         FROM products p 
         LEFT JOIN categories c ON p.category_id = c.id 
         LEFT JOIN users u ON p.seller_id = u.id 
         LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
         WHERE p.status = 'active' 
         ORDER BY p.created_at DESC 
         LIMIT ?",
        [$limit]
    );
}

/**
 * Get featured products
 */
function get_featured_products($limit = 8) {
    return db_select(
        "SELECT p.*, c.name as category_name, u.full_name as seller_name 
         FROM products p 
         LEFT JOIN categories c ON p.category_id = c.id 
         LEFT JOIN users u ON p.seller_id = u.id 
         WHERE p.status = 'active' AND p.is_featured = 1 
         ORDER BY p.created_at DESC 
         LIMIT ?",
        [$limit]
    );
}

/**
 * Create product - Returns product ID
 */
function create_product($data) {
    return db_insert(
        "INSERT INTO products (seller_id, category_id, name, slug, description, price, original_price, unit, stock, min_order, image, status, is_organic) 
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [
            $data['seller_id'],
            $data['category_id'] ?? null,
            $data['name'],
            $data['slug'] ?? strtolower(str_replace(' ', '-', $data['name'])),
            $data['description'] ?? null,
            $data['price'],
            $data['original_price'] ?? null,
            $data['unit'] ?? 'kg',
            $data['stock'] ?? 0,
            $data['min_order'] ?? 1,
            $data['image'] ?? null,
            $data['status'] ?? 'active',
            $data['is_organic'] ?? 0
        ]
    );
}

/**
 * Update product
 */
function update_product($product_id, $data) {
    $fields = [];
    $params = [];
    
    $allowed = ['name', 'slug', 'description', 'price', 'original_price', 'unit', 
                'stock', 'min_order', 'max_order', 'image', 'image_2', 'image_3',
                'category_id', 'status', 'is_featured', 'is_organic', 'harvest_date', 'expiry_date'];
    
    foreach ($allowed as $field) {
        if (isset($data[$field])) {
            $fields[] = "$field = ?";
            $params[] = $data[$field];
        }
    }
    
    if (empty($fields)) return false;
    
    $params[] = $product_id;
    $query = "UPDATE products SET " . implode(', ', $fields) . " WHERE id = ?";
    return db_execute($query, $params);
}

/**
 * Delete product
 */
function delete_product($product_id, $seller_id) {
    return db_execute("DELETE FROM products WHERE id = ? AND seller_id = ?", [$product_id, $seller_id]);
}

/**
 * Get seller product stats
 */
function get_seller_product_stats($seller_id) {
    return db_select_one(
        "SELECT 
            COUNT(*) as total_products,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_products,
            SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_products,
            SUM(CASE WHEN status = 'out_of_stock' OR stock = 0 THEN 1 ELSE 0 END) as out_of_stock,
            SUM(stock) as total_stock,
            AVG(price) as avg_price
         FROM products 
         WHERE seller_id = ?",
        [$seller_id]
    );
}

// =============================================
// ORDER FUNCTIONS
// =============================================

/**
 * Generate order number
 */
/**
 * Generate order number
 */
function generate_order_number() {
    $year = date('Y');
    $count = db_count("SELECT COUNT(*) FROM orders WHERE YEAR(created_at) = ?", [$year]);
    return 'ORD-' . $year . '-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT);
}

/**
 * Get seller orders
 */
function get_seller_orders($seller_id, $status = null, $limit = 50) {
    if ($status && $status !== 'all') {
        return db_select(
            "SELECT o.*, u.full_name as buyer_name, u.email as buyer_email, u.phone as buyer_phone,
                    (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as item_count
             FROM orders o 
             JOIN users u ON o.buyer_id = u.id 
             WHERE o.seller_id = ? AND o.status = ? 
             ORDER BY o.created_at DESC 
             LIMIT ?",
            [$seller_id, $status, $limit]
        );
    }
    return db_select(
        "SELECT o.*, u.full_name as buyer_name, u.email as buyer_email, u.phone as buyer_phone,
                (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as item_count
         FROM orders o 
         JOIN users u ON o.buyer_id = u.id 
         WHERE o.seller_id = ? 
         ORDER BY o.created_at DESC 
         LIMIT ?",
        [$seller_id, $limit]
    );
}

/**
 * Get buyer orders
 */
function get_buyer_orders($buyer_id, $status = null, $limit = 50) {
    if ($status && $status !== 'all') {
        return db_select(
            "SELECT o.*, sp.business_name as store_name, u.full_name as seller_name,
                    (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as item_count
             FROM orders o 
             JOIN users u ON o.seller_id = u.id 
             LEFT JOIN seller_profiles sp ON o.seller_id = sp.user_id
             WHERE o.buyer_id = ? AND o.status = ? 
             ORDER BY o.created_at DESC 
             LIMIT ?",
            [$buyer_id, $status, $limit]
        );
    }
    return db_select(
        "SELECT o.*, sp.business_name as store_name, u.full_name as seller_name,
                (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as item_count
         FROM orders o 
         JOIN users u ON o.seller_id = u.id 
         LEFT JOIN seller_profiles sp ON o.seller_id = sp.user_id
         WHERE o.buyer_id = ? 
         ORDER BY o.created_at DESC 
         LIMIT ?",
        [$buyer_id, $limit]
    );
}

/**
 * Get single order with details
 */
function get_order($order_id) {
    return db_select_one(
        "SELECT o.*, 
                buyer.full_name as buyer_name, buyer.email as buyer_email, buyer.phone as buyer_phone,
                seller.full_name as seller_name, seller.email as seller_email,
                sp.business_name as store_name
         FROM orders o 
         JOIN users buyer ON o.buyer_id = buyer.id 
         JOIN users seller ON o.seller_id = seller.id 
         LEFT JOIN seller_profiles sp ON o.seller_id = sp.user_id
         WHERE o.id = ?",
        [$order_id]
    );
}

/**
 * Get order by order number
 */
function get_order_by_number($order_number) {
    return db_select_one(
        "SELECT o.*, 
                buyer.full_name as buyer_name, buyer.email as buyer_email, buyer.phone as buyer_phone,
                seller.full_name as seller_name,
                sp.business_name as store_name
         FROM orders o 
         JOIN users buyer ON o.buyer_id = buyer.id 
         JOIN users seller ON o.seller_id = seller.id 
         LEFT JOIN seller_profiles sp ON o.seller_id = sp.user_id
         WHERE o.order_number = ?",
        [$order_number]
    );
}

/**
 * Get order items
 */
function get_order_items($order_id) {
    return db_select(
        "SELECT oi.*, p.image, p.unit, p.slug
         FROM order_items oi 
         LEFT JOIN products p ON oi.product_id = p.id 
         WHERE oi.order_id = ?",
        [$order_id]
    );
}

/**
 * Create order - Returns order ID
 */
function create_order($data) {
    $order_number = generate_order_number();
    
    return db_insert(
        "INSERT INTO orders (order_number, buyer_id, seller_id, subtotal, shipping_fee, discount, total_amount, status, payment_method, shipping_address, notes) 
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [
            $order_number,
            $data['buyer_id'],
            $data['seller_id'],
            $data['subtotal'],
            $data['shipping_fee'] ?? 0,
            $data['discount'] ?? 0,
            $data['total_amount'],
            'pending',
            $data['payment_method'] ?? 'cod',
            $data['shipping_address'] ?? null,
            $data['notes'] ?? null
        ]
    );
}

/**
 * Add order item
 */
function add_order_item($order_id, $product_id, $product_name, $quantity, $unit_price, $product_image = null) {
    $total_price = $quantity * $unit_price;
    return db_insert(
        "INSERT INTO order_items (order_id, product_id, product_name, product_image, quantity, unit_price, total_price) 
         VALUES (?, ?, ?, ?, ?, ?, ?)",
        [$order_id, $product_id, $product_name, $product_image, $quantity, $unit_price, $total_price]
    );
}

/**
 * Update order status
 */
function update_order_status($order_id, $status, $seller_id = null) {
    $timestamp_field = '';
    switch ($status) {
        case 'confirmed': $timestamp_field = ', confirmed_at = NOW()'; break;
        case 'shipped': $timestamp_field = ', shipped_at = NOW()'; break;
        case 'delivered': $timestamp_field = ', delivered_at = NOW()'; break;
        case 'cancelled': $timestamp_field = ', cancelled_at = NOW()'; break;
    }
    
    if ($seller_id) {
        return db_execute(
            "UPDATE orders SET status = ? $timestamp_field WHERE id = ? AND seller_id = ?",
            [$status, $order_id, $seller_id]
        );
    }
    return db_execute(
        "UPDATE orders SET status = ? $timestamp_field WHERE id = ?",
        [$status, $order_id]
    );
}

/**
 * Get seller order stats
 */
function get_seller_order_stats($seller_id) {
    return db_select_one(
        "SELECT 
            COUNT(*) as total_orders,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
            SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed_orders,
            SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing_orders,
            SUM(CASE WHEN status = 'shipped' THEN 1 ELSE 0 END) as shipped_orders,
            SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders,
            SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as total_revenue,
            SUM(CASE WHEN status NOT IN ('cancelled', 'refunded') THEN total_amount ELSE 0 END) as gross_revenue
         FROM orders 
         WHERE seller_id = ?",
        [$seller_id]
    );
}

// =============================================
// CART FUNCTIONS
// =============================================

/**
 * Get cart items for user
 */
function get_cart_items($user_id) {
    return db_select(
        "SELECT c.*, p.name, p.price, p.image, p.unit, p.stock, p.status, p.seller_id,
                u.full_name as seller_name, sp.business_name as store_name
         FROM cart c 
         JOIN products p ON c.product_id = p.id 
         JOIN users u ON p.seller_id = u.id
         LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
         WHERE c.user_id = ? AND p.status = 'active'
         ORDER BY c.created_at DESC",
        [$user_id]
    );
}

/**
 * Add to cart
 */
function add_to_cart($user_id, $product_id, $quantity = 1) {
    // Check if already in cart
    $existing = db_select_one(
        "SELECT * FROM cart WHERE user_id = ? AND product_id = ?",
        [$user_id, $product_id]
    );
    
    if ($existing) {
        // Update quantity
        return db_execute(
            "UPDATE cart SET quantity = quantity + ? WHERE user_id = ? AND product_id = ?",
            [$quantity, $user_id, $product_id]
        );
    }
    
    return db_insert(
        "INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)",
        [$user_id, $product_id, $quantity]
    );
}

/**
 * Update cart quantity
 */
function update_cart_quantity($user_id, $product_id, $quantity) {
    if ($quantity <= 0) {
        return remove_from_cart($user_id, $product_id);
    }
    return db_execute(
        "UPDATE cart SET quantity = ? WHERE user_id = ? AND product_id = ?",
        [$quantity, $user_id, $product_id]
    );
}

/**
 * Remove from cart
 */
function remove_from_cart($user_id, $product_id) {
    return db_execute(
        "DELETE FROM cart WHERE user_id = ? AND product_id = ?",
        [$user_id, $product_id]
    );
}

/**
 * Clear cart
 */
function clear_cart($user_id) {
    return db_execute("DELETE FROM cart WHERE user_id = ?", [$user_id]);
}

/**
 * Get cart count
 */
function get_cart_count($user_id) {
    return db_count("SELECT COUNT(*) FROM cart WHERE user_id = ?", [$user_id]);
}

/**
 * Get cart total
 */
function get_cart_total($user_id) {
    $result = db_select_one(
        "SELECT SUM(c.quantity * p.price) as total 
         FROM cart c 
         JOIN products p ON c.product_id = p.id 
         WHERE c.user_id = ? AND p.status = 'active'",
        [$user_id]
    );
    return $result['total'] ?? 0;
}

// =============================================
// CATEGORY FUNCTIONS
// =============================================

/**
 * Get all categories
 */
function get_all_categories() {
    return db_select("SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC");
}

/**
 * Get category by slug
 */
function get_category_by_slug($slug) {
    return db_select_one("SELECT * FROM categories WHERE slug = ?", [$slug]);
}

/**
 * Get category by ID
 */
function get_category_by_id($id) {
    return db_select_one("SELECT * FROM categories WHERE id = ?", [$id]);
}

// =============================================
// CONVERSATION & MESSAGE FUNCTIONS
// =============================================

/**
 * Get seller conversations
 */
function get_seller_conversations($seller_id) {
    return db_select(
        "SELECT c.*, u.full_name as buyer_name, u.profile_image as buyer_image
         FROM conversations c 
         JOIN users u ON c.buyer_id = u.id 
         WHERE c.seller_id = ? AND c.is_active = 1
         ORDER BY c.last_message_at DESC",
        [$seller_id]
    );
}

/**
 * Get buyer conversations
 */
function get_buyer_conversations($buyer_id) {
    return db_select(
        "SELECT c.*, u.full_name as seller_name, u.profile_image as seller_image,
                sp.business_name as store_name
         FROM conversations c 
         JOIN users u ON c.seller_id = u.id 
         LEFT JOIN seller_profiles sp ON c.seller_id = sp.user_id
         WHERE c.buyer_id = ? AND c.is_active = 1
         ORDER BY c.last_message_at DESC",
        [$buyer_id]
    );
}

/**
 * Get conversation messages
 */
function get_conversation_messages($conversation_id, $limit = 50) {
    return db_select(
        "SELECT m.*, u.full_name as sender_name, u.profile_image as sender_image
         FROM messages m 
         JOIN users u ON m.sender_id = u.id 
         WHERE m.conversation_id = ? 
         ORDER BY m.created_at ASC 
         LIMIT ?",
        [$conversation_id, $limit]
    );
}

/**
 * Send message
 */
function send_message($conversation_id, $sender_id, $receiver_id, $message, $type = 'text') {
    // Insert message
    $msg_id = db_insert(
        "INSERT INTO messages (conversation_id, sender_id, receiver_id, message, message_type) 
         VALUES (?, ?, ?, ?, ?)",
        [$conversation_id, $sender_id, $receiver_id, $message, $type]
    );
    
    if ($msg_id) {
        // Update conversation
        $conversation = db_select_one("SELECT * FROM conversations WHERE id = ?", [$conversation_id]);
        
        if ($conversation) {
            $unread_field = ($sender_id == $conversation['seller_id']) ? 'buyer_unread' : 'seller_unread';
            db_execute(
                "UPDATE conversations SET last_message = ?, last_message_at = NOW(), $unread_field = $unread_field + 1 WHERE id = ?",
                [$message, $conversation_id]
            );
        }
    }
    
    return $msg_id;
}

/**
 * Get or create conversation
 */
/**
 * Get or create conversation
 */
function get_or_create_conversation($buyer_id, $seller_id) {
    $conversation = db_select_one(
        "SELECT * FROM conversations WHERE buyer_id = ? AND seller_id = ?",
        [$buyer_id, $seller_id]
    );
    
    if (!$conversation) {
        $conv_id = db_insert(
            "INSERT INTO conversations (buyer_id, seller_id) VALUES (?, ?)",
            [$buyer_id, $seller_id]
        );
        $conversation = db_select_one("SELECT * FROM conversations WHERE id = ?", [$conv_id]);
    }
    
    return $conversation;
}

/**
 * Mark messages as read
 */
function mark_messages_read($conversation_id, $user_id) {
    db_execute(
        "UPDATE messages SET is_read = 1, read_at = NOW() WHERE conversation_id = ? AND receiver_id = ? AND is_read = 0",
        [$conversation_id, $user_id]
    );
    
    $conversation = db_select_one("SELECT * FROM conversations WHERE id = ?", [$conversation_id]);
    if ($conversation) {
        if ($user_id == $conversation['buyer_id']) {
            db_execute("UPDATE conversations SET buyer_unread = 0 WHERE id = ?", [$conversation_id]);
        } else {
            db_execute("UPDATE conversations SET seller_unread = 0 WHERE id = ?", [$conversation_id]);
        }
    }
}

/**
 * Get unread message count
 */
function get_unread_message_count($user_id, $role = 'seller') {
    if ($role == 'seller') {
        return db_count(
            "SELECT SUM(seller_unread) FROM conversations WHERE seller_id = ?",
            [$user_id]
        );
    }
    return db_count(
        "SELECT SUM(buyer_unread) FROM conversations WHERE buyer_id = ?",
        [$user_id]
    );
}

/**
 * Get quick replies for seller
 */
function get_quick_replies($seller_id) {
    return db_select(
        "SELECT * FROM quick_replies WHERE seller_id = ? AND is_active = 1 ORDER BY sort_order ASC",
        [$seller_id]
    );
}

// =============================================
// REVIEW FUNCTIONS
// =============================================

/**
 * Get product reviews
 */
function get_product_reviews($product_id, $limit = 20) {
    return db_select(
        "SELECT r.*, u.full_name as buyer_name, u.profile_image as buyer_image
         FROM reviews r 
         JOIN users u ON r.buyer_id = u.id 
         WHERE r.product_id = ? AND r.is_visible = 1
         ORDER BY r.created_at DESC 
         LIMIT ?",
        [$product_id, $limit]
    );
}

/**
 * Get seller reviews
 */
function get_seller_reviews($seller_id, $limit = 20) {
    return db_select(
        "SELECT r.*, u.full_name as buyer_name, u.profile_image as buyer_image, p.name as product_name
         FROM reviews r 
         JOIN users u ON r.buyer_id = u.id 
         JOIN products p ON r.product_id = p.id
         WHERE r.seller_id = ? AND r.is_visible = 1
         ORDER BY r.created_at DESC 
         LIMIT ?",
        [$seller_id, $limit]
    );
}

/**
 * Create review
 */
function create_review($product_id, $buyer_id, $seller_id, $order_id, $rating, $comment = null) {
    return db_insert(
        "INSERT INTO reviews (product_id, buyer_id, seller_id, order_id, rating, comment) 
         VALUES (?, ?, ?, ?, ?, ?)",
        [$product_id, $buyer_id, $seller_id, $order_id, $rating, $comment]
    );
}

/**
 * Reply to review
 */
function reply_to_review($review_id, $seller_id, $reply) {
    return db_execute(
        "UPDATE reviews SET reply = ?, reply_at = NOW() WHERE id = ? AND seller_id = ?",
        [$reply, $review_id, $seller_id]
    );
}

/**
 * Get average rating for product
 */
function get_product_rating($product_id) {
    $result = db_select_one(
        "SELECT AVG(rating) as avg_rating, COUNT(*) as total_reviews 
         FROM reviews 
         WHERE product_id = ? AND is_visible = 1",
        [$product_id]
    );
    return [
        'avg_rating' => round($result['avg_rating'] ?? 0, 1),
        'total_reviews' => $result['total_reviews'] ?? 0
    ];
}

/**
 * Get average rating for seller
 */
function get_seller_rating($seller_id) {
    $result = db_select_one(
        "SELECT AVG(rating) as avg_rating, COUNT(*) as total_reviews 
         FROM reviews 
         WHERE seller_id = ? AND is_visible = 1",
        [$seller_id]
    );
    return [
        'avg_rating' => round($result['avg_rating'] ?? 0, 1),
        'total_reviews' => $result['total_reviews'] ?? 0
    ];
}

// =============================================
// NOTIFICATION FUNCTIONS
// =============================================

/**
 * Get user notifications
 */
function get_notifications($user_id, $limit = 20) {
    return db_select(
        "SELECT * FROM notifications 
         WHERE user_id = ? 
         ORDER BY created_at DESC 
         LIMIT ?",
        [$user_id, $limit]
    );
}

/**
 * Get unread notification count
 */
function get_unread_notification_count($user_id) {
    return db_count(
        "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0",
        [$user_id]
    );
}

/**
 * Create notification
 */
function create_notification($user_id, $title, $message, $type = 'system', $reference_id = null, $reference_type = null) {
    return db_insert(
        "INSERT INTO notifications (user_id, title, message, type, reference_id, reference_type) 
         VALUES (?, ?, ?, ?, ?, ?)",
        [$user_id, $title, $message, $type, $reference_id, $reference_type]
    );
}

/**
 * Mark notification as read
 */
function mark_notification_read($notification_id, $user_id) {
    return db_execute(
        "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?",
        [$notification_id, $user_id]
    );
}

/**
 * Mark all notifications as read
 */
function mark_all_notifications_read($user_id) {
    return db_execute(
        "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0",
        [$user_id]
    );
}

// =============================================
// SELLER SETTINGS FUNCTIONS
// =============================================

/**
 * Get seller settings
 */
function get_seller_settings($seller_id) {
    $settings = db_select_one(
        "SELECT * FROM seller_settings WHERE seller_id = ?",
        [$seller_id]
    );
    
    if (!$settings) {
        $profile = get_seller_profile($seller_id);
        db_insert(
            "INSERT INTO seller_settings (seller_id, store_name) VALUES (?, ?)",
            [$seller_id, $profile['business_name'] ?? 'My Store']
        );
        $settings = db_select_one("SELECT * FROM seller_settings WHERE seller_id = ?", [$seller_id]);
    }
    
    return $settings;
}

/**
 * Update seller settings
 */
function update_seller_settings($seller_id, $data) {
    $fields = [];
    $params = [];
    
    $allowed = ['store_name', 'store_description', 'notification_orders', 'notification_messages',
                'notification_reviews', 'notification_stock', 'auto_confirm_orders', 'low_stock_threshold',
                'shipping_fee', 'free_shipping_minimum', 'payment_gcash', 'payment_cod',
                'payment_bank_transfer', 'payment_maya', 'gcash_number', 'bank_name',
                'bank_account_number', 'bank_account_name', 'maya_number',
                'operating_hours_start', 'operating_hours_end', 'operating_days',
                'vacation_mode', 'vacation_message'];
    
    foreach ($allowed as $field) {
        if (isset($data[$field])) {
            $fields[] = "$field = ?";
            $params[] = $data[$field];
        }
    }
    
    if (empty($fields)) return false;
    
    // Check if settings exist
    $existing = db_select_one("SELECT id FROM seller_settings WHERE seller_id = ?", [$seller_id]);
    
    if ($existing) {
        $params[] = $seller_id;
        $query = "UPDATE seller_settings SET " . implode(', ', $fields) . " WHERE seller_id = ?";
        return db_execute($query, $params);
    } else {
        $data['seller_id'] = $seller_id;
        $columns = ['seller_id'];
        $values = [$seller_id];
        $placeholders = ['?'];
        
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                $columns[] = $field;
                $values[] = $data[$field];
                $placeholders[] = '?';
            }
        }
        
        $query = "INSERT INTO seller_settings (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        return db_insert($query, $values);
    }
}

// =============================================
// SELLER STATS FUNCTIONS
// =============================================

/**
 * Get seller dashboard stats
 */
function get_seller_dashboard_stats($seller_id) {
    $order_stats = get_seller_order_stats($seller_id);
    $product_stats = get_seller_product_stats($seller_id);
    $rating = get_seller_rating($seller_id);
    $unread_messages = get_unread_message_count($seller_id, 'seller');
    
    return [
        'total_orders' => $order_stats['total_orders'] ?? 0,
        'pending_orders' => $order_stats['pending_orders'] ?? 0,
        'confirmed_orders' => $order_stats['confirmed_orders'] ?? 0,
        'processing_orders' => $order_stats['processing_orders'] ?? 0,
        'shipped_orders' => $order_stats['shipped_orders'] ?? 0,
        'delivered_orders' => $order_stats['delivered_orders'] ?? 0,
        'cancelled_orders' => $order_stats['cancelled_orders'] ?? 0,
        'total_revenue' => $order_stats['total_revenue'] ?? 0,
        'gross_revenue' => $order_stats['gross_revenue'] ?? 0,
        'total_products' => $product_stats['total_products'] ?? 0,
        'active_products' => $product_stats['active_products'] ?? 0,
        'out_of_stock' => $product_stats['out_of_stock'] ?? 0,
        'total_stock' => $product_stats['total_stock'] ?? 0,
        'avg_rating' => $rating['avg_rating'] ?? 0,
        'total_reviews' => $rating['total_reviews'] ?? 0,
        'unread_messages' => $unread_messages ?? 0
    ];
}

/**
 * Get seller stats by date range
 */
function get_seller_stats_by_range($seller_id, $start_date, $end_date) {
    return db_select(
        "SELECT * FROM seller_stats 
         WHERE seller_id = ? AND date BETWEEN ? AND ? 
         ORDER BY date ASC",
        [$seller_id, $start_date, $end_date]
    );
}

/**
 * Get seller revenue by date range
 */
function get_seller_revenue_by_range($seller_id, $start_date, $end_date) {
    return db_select(
        "SELECT DATE(created_at) as date, 
                COUNT(*) as orders, 
                SUM(total_amount) as revenue
         FROM orders 
         WHERE seller_id = ? AND status = 'delivered' 
         AND DATE(created_at) BETWEEN ? AND ?
         GROUP BY DATE(created_at) 
         ORDER BY date ASC",
        [$seller_id, $start_date, $end_date]
    );
}

/**
 * Get top selling products for seller
 */
function get_top_selling_products($seller_id, $limit = 5) {
    return db_select(
        "SELECT p.*, SUM(oi.quantity) as total_sold_qty, SUM(oi.total_price) as total_revenue
         FROM order_items oi 
         JOIN products p ON oi.product_id = p.id 
         JOIN orders o ON oi.order_id = o.id
         WHERE p.seller_id = ? AND o.status = 'delivered'
         GROUP BY p.id 
         ORDER BY total_sold_qty DESC 
         LIMIT ?",
        [$seller_id, $limit]
    );
}

// =============================================
// CROP DEMAND FUNCTIONS
// =============================================

/**
 * Get crop demand data
 */
function get_crop_demand_data($limit = 20) {
    return db_select(
        "SELECT cd.*, c.name as category_name 
         FROM crop_demand_data cd 
         LEFT JOIN categories c ON cd.category_id = c.id 
         ORDER BY cd.demand_score DESC 
         LIMIT ?",
        [$limit]
    );
}

/**
 * Get high demand crops
 */
function get_high_demand_crops($limit = 10) {
    return db_select(
        "SELECT cd.*, c.name as category_name 
         FROM crop_demand_data cd 
         LEFT JOIN categories c ON cd.category_id = c.id 
         WHERE cd.demand_level IN ('high', 'very_high')
         ORDER BY cd.demand_score DESC 
         LIMIT ?",
        [$limit]
    );
}

// =============================================
// ADDRESS FUNCTIONS
// =============================================

/**
 * Get user addresses
 */
function get_user_addresses($user_id) {
    return db_select(
        "SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC",
        [$user_id]
    );
}

/**
 * Get default address
 */
function get_default_address($user_id) {
    return db_select_one(
        "SELECT * FROM addresses WHERE user_id = ? AND is_default = 1",
        [$user_id]
    );
}

/**
 * Add address
 */
/**
 * Add address
 */
function add_address($user_id, $data) {
    if (isset($data['is_default']) && $data['is_default']) {
        db_execute("UPDATE addresses SET is_default = 0 WHERE user_id = ?", [$user_id]);
    }
    
    return db_insert(
        "INSERT INTO addresses (user_id, label, full_name, phone, address_line1, address_line2, barangay, municipality, province, zip_code, is_default) 
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [
            $user_id,
            $data['label'] ?? 'Home',
            $data['full_name'],
            $data['phone'] ?? null,
            $data['address_line1'],
            $data['address_line2'] ?? null,
            $data['barangay'] ?? null,
            $data['municipality'] ?? 'Buenavista',
            $data['province'] ?? 'Agusan del Norte',
            $data['zip_code'] ?? null,
            $data['is_default'] ?? 0
        ]
    );
}

/**
 * Update address
 */
function update_address($address_id, $user_id, $data) {
    $fields = [];
    $params = [];
    
    $allowed = ['label', 'full_name', 'phone', 'address_line1', 'address_line2', 
                'barangay', 'municipality', 'province', 'zip_code', 'is_default'];
    
    foreach ($allowed as $field) {
        if (isset($data[$field])) {
            $fields[] = "$field = ?";
            $params[] = $data[$field];
        }
    }
    
    if (empty($fields)) return false;
    
    if (isset($data['is_default']) && $data['is_default']) {
        db_execute("UPDATE addresses SET is_default = 0 WHERE user_id = ?", [$user_id]);
    }
    
    $params[] = $address_id;
    $params[] = $user_id;
    $query = "UPDATE addresses SET " . implode(', ', $fields) . " WHERE id = ? AND user_id = ?";
    return db_execute($query, $params);
}

/**
 * Delete address
 */
function delete_address($address_id, $user_id) {
    return db_execute("DELETE FROM addresses WHERE id = ? AND user_id = ?", [$address_id, $user_id]);
}

// =============================================
// WISHLIST FUNCTIONS
// =============================================

/**
 * Get wishlist items
 */
function get_wishlist($user_id) {
    return db_select(
        "SELECT w.*, p.name, p.price, p.image, p.unit, p.stock, p.status, p.seller_id,
                u.full_name as seller_name, sp.business_name as store_name
         FROM wishlist w 
         JOIN products p ON w.product_id = p.id 
         JOIN users u ON p.seller_id = u.id
         LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
         WHERE w.user_id = ?
         ORDER BY w.created_at DESC",
        [$user_id]
    );
}

/**
 * Add to wishlist
 */
function add_to_wishlist($user_id, $product_id) {
    $existing = db_select_one(
        "SELECT * FROM wishlist WHERE user_id = ? AND product_id = ?",
        [$user_id, $product_id]
    );
    
    if ($existing) return true;
    
    return db_insert(
        "INSERT INTO wishlist (user_id, product_id) VALUES (?, ?)",
        [$user_id, $product_id]
    );
}

/**
 * Remove from wishlist
 */
function remove_from_wishlist($user_id, $product_id) {
    return db_execute(
        "DELETE FROM wishlist WHERE user_id = ? AND product_id = ?",
        [$user_id, $product_id]
    );
}

/**
 * Check if product is in wishlist
 */
function is_in_wishlist($user_id, $product_id) {
    return db_count(
        "SELECT COUNT(*) FROM wishlist WHERE user_id = ? AND product_id = ?",
        [$user_id, $product_id]
    ) > 0;
}

/**
 * Get wishlist count
 */
function get_wishlist_count($user_id) {
    return db_count("SELECT COUNT(*) FROM wishlist WHERE user_id = ?", [$user_id]);
}

// =============================================
// ADMIN FUNCTIONS
// =============================================

/**
 * Get admin by username
 */
function get_admin_by_username($username) {
    return db_select_one("SELECT * FROM admin_users WHERE username = ?", [$username]);
}

/**
 * Get admin by ID
 */
function get_admin_by_id($admin_id) {
    return db_select_one("SELECT * FROM admin_users WHERE id = ?", [$admin_id]);
}

/**
 * Update admin last login
 */
function update_admin_last_login($admin_id) {
    return db_execute("UPDATE admin_users SET last_login = NOW() WHERE id = ?", [$admin_id]);
}

/**
 * Get all users for admin
 */
function get_all_users($role = null, $limit = 50) {
    if ($role) {
        return db_select(
            "SELECT u.*, sp.business_name 
             FROM users u 
             LEFT JOIN seller_profiles sp ON u.id = sp.user_id 
             WHERE u.role = ? 
             ORDER BY u.created_at DESC 
             LIMIT ?",
            [$role, $limit]
        );
    }
    return db_select(
        "SELECT u.*, sp.business_name 
         FROM users u 
         LEFT JOIN seller_profiles sp ON u.id = sp.user_id 
         ORDER BY u.created_at DESC 
         LIMIT ?",
        [$limit]
    );
}

/**
 * Get all orders for admin
 */
function get_all_orders($status = null, $limit = 50) {
    if ($status && $status !== 'all') {
        return db_select(
            "SELECT o.*, 
                    buyer.full_name as buyer_name, 
                    seller.full_name as seller_name,
                    sp.business_name as store_name,
                    (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as item_count
             FROM orders o 
             JOIN users buyer ON o.buyer_id = buyer.id 
             JOIN users seller ON o.seller_id = seller.id 
             LEFT JOIN seller_profiles sp ON o.seller_id = sp.user_id
             WHERE o.status = ?
             ORDER BY o.created_at DESC 
             LIMIT ?",
            [$status, $limit]
        );
    }
    return db_select(
        "SELECT o.*, 
                buyer.full_name as buyer_name, 
                seller.full_name as seller_name,
                sp.business_name as store_name,
                (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as item_count
         FROM orders o 
         JOIN users buyer ON o.buyer_id = buyer.id 
         JOIN users seller ON o.seller_id = seller.id 
         LEFT JOIN seller_profiles sp ON o.seller_id = sp.user_id
         ORDER BY o.created_at DESC 
         LIMIT ?",
        [$limit]
    );
}

/**
 * Get all products for admin
 */
function get_all_products($status = null, $limit = 50) {
    if ($status && $status !== 'all') {
        return db_select(
            "SELECT p.*, c.name as category_name, u.full_name as seller_name, sp.business_name as store_name
             FROM products p 
             LEFT JOIN categories c ON p.category_id = c.id 
             JOIN users u ON p.seller_id = u.id 
             LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
             WHERE p.status = ?
             ORDER BY p.created_at DESC 
             LIMIT ?",
            [$status, $limit]
        );
    }
    return db_select(
        "SELECT p.*, c.name as category_name, u.full_name as seller_name, sp.business_name as store_name
         FROM products p 
         LEFT JOIN categories c ON p.category_id = c.id 
         JOIN users u ON p.seller_id = u.id 
         LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
         ORDER BY p.created_at DESC 
         LIMIT ?",
        [$limit]
    );
}

/**
 * Get admin dashboard stats
 */
function get_admin_dashboard_stats() {
    $total_users = db_count("SELECT COUNT(*) FROM users");
    $total_buyers = db_count("SELECT COUNT(*) FROM users WHERE role = 'buyer'");
    $total_sellers = db_count("SELECT COUNT(*) FROM users WHERE role = 'seller'");
    $total_products = db_count("SELECT COUNT(*) FROM products");
    $active_products = db_count("SELECT COUNT(*) FROM products WHERE status = 'active'");
    $total_orders = db_count("SELECT COUNT(*) FROM orders");
    $pending_orders = db_count("SELECT COUNT(*) FROM orders WHERE status = 'pending'");
    $delivered_orders = db_count("SELECT COUNT(*) FROM orders WHERE status = 'delivered'");
    $cancelled_orders = db_count("SELECT COUNT(*) FROM orders WHERE status = 'cancelled'");
    
    $revenue = db_select_one("SELECT SUM(total_amount) as total FROM orders WHERE status = 'delivered'");
    $total_revenue = $revenue['total'] ?? 0;
    
    $today_orders = db_count("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE()");
    $today_revenue_result = db_select_one("SELECT SUM(total_amount) as total FROM orders WHERE status = 'delivered' AND DATE(created_at) = CURDATE()");
    $today_revenue = $today_revenue_result['total'] ?? 0;
    
    $new_users_today = db_count("SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE()");
    
    return [
        'total_users' => $total_users,
        'total_buyers' => $total_buyers,
        'total_sellers' => $total_sellers,
        'total_products' => $total_products,
        'active_products' => $active_products,
        'total_orders' => $total_orders,
        'pending_orders' => $pending_orders,
        'delivered_orders' => $delivered_orders,
        'cancelled_orders' => $cancelled_orders,
        'total_revenue' => $total_revenue,
        'today_orders' => $today_orders,
        'today_revenue' => $today_revenue,
        'new_users_today' => $new_users_today
    ];
}

/**
 * Get admin settings
 */
function get_admin_settings() {
    $settings = db_select("SELECT * FROM admin_settings");
    $result = [];
    foreach ($settings as $setting) {
        $result[$setting['setting_key']] = $setting['setting_value'];
    }
    return $result;
}

/**
 * Update admin setting
 */
function update_admin_setting($key, $value) {
    $existing = db_select_one("SELECT * FROM admin_settings WHERE setting_key = ?", [$key]);
    if ($existing) {
        return db_execute(
            "UPDATE admin_settings SET setting_value = ? WHERE setting_key = ?",
            [$value, $key]
        );
    }
    return db_insert(
        "INSERT INTO admin_settings (setting_key, setting_value) VALUES (?, ?)",
        [$key, $value]
    );
}

/**
 * Toggle user active status
 */
function toggle_user_status($user_id) {
    return db_execute(
        "UPDATE users SET is_active = NOT is_active WHERE id = ?",
        [$user_id]
    );
}

/**
 * Delete user (admin)
 */
function admin_delete_user($user_id) {
    return db_execute("DELETE FROM users WHERE id = ?", [$user_id]);
}

// =============================================
// ACTIVITY LOG FUNCTIONS
// =============================================

/**
 * Log activity
 */
function log_activity($user_id, $action, $description = null, $reference_type = null, $reference_id = null) {
    return db_insert(
        "INSERT INTO activity_log (user_id, action, description, ip_address, user_agent, reference_type, reference_id) 
         VALUES (?, ?, ?, ?, ?, ?, ?)",
        [
            $user_id,
            $action,
            $description,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null,
            $reference_type,
            $reference_id
        ]
    );
}

/**
 * Get activity log
 */
function get_activity_log($limit = 50) {
    return db_select(
        "SELECT al.*, u.full_name as user_name 
         FROM activity_log al 
         LEFT JOIN users u ON al.user_id = u.id 
         ORDER BY al.created_at DESC 
         LIMIT ?",
        [$limit]
    );
}

// =============================================
// UTILITY / HELPER FUNCTIONS
// =============================================

/**
 * Format price with peso sign
 */
function format_price($price) {
    return '₱' . number_format((float)$price, 2);
}

/**
 * Format date
 */
function format_date($date, $format = 'M d, Y') {
    if (!$date) return 'N/A';
    return date($format, strtotime($date));
}

/**
 * Format datetime
 */
function format_datetime($datetime, $format = 'M d, Y h:i A') {
    if (!$datetime) return 'N/A';
    return date($format, strtotime($datetime));
}

/**
 * Time ago format
 */
function time_ago($datetime) {
    if (!$datetime) return 'N/A';
    
    $now = new DateTime();
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);
    
    if ($diff->y > 0) return $diff->y . ' year' . ($diff->y > 1 ? 's' : '') . ' ago';
    if ($diff->m > 0) return $diff->m . ' month' . ($diff->m > 1 ? 's' : '') . ' ago';
    if ($diff->d > 0) return $diff->d . ' day' . ($diff->d > 1 ? 's' : '') . ' ago';
    if ($diff->h > 0) return $diff->h . ' hour' . ($diff->h > 1 ? 's' : '') . ' ago';
    if ($diff->i > 0) return $diff->i . ' minute' . ($diff->i > 1 ? 's' : '') . ' ago';
    return 'Just now';
}

/**
 * Get stock status label
 */
/**
 * Get stock status label
 */
function get_stock_status($stock) {
    if ($stock <= 0) return ['label' => 'Out of Stock', 'class' => 'danger'];
    if ($stock <= 10) return ['label' => 'Low Stock', 'class' => 'warning'];
    if ($stock <= 50) return ['label' => 'In Stock', 'class' => 'info'];
    return ['label' => 'In Stock', 'class' => 'success'];
}

/**
 * Get order status label
 */
function get_order_status($status) {
    $statuses = [
        'pending' => ['label' => 'Pending', 'class' => 'warning', 'icon' => 'fa-clock'],
        'confirmed' => ['label' => 'Confirmed', 'class' => 'info', 'icon' => 'fa-check'],
        'processing' => ['label' => 'Processing', 'class' => 'primary', 'icon' => 'fa-cog'],
        'shipped' => ['label' => 'Shipped', 'class' => 'info', 'icon' => 'fa-truck'],
        'delivered' => ['label' => 'Delivered', 'class' => 'success', 'icon' => 'fa-check-circle'],
        'cancelled' => ['label' => 'Cancelled', 'class' => 'danger', 'icon' => 'fa-times-circle'],
        'refunded' => ['label' => 'Refunded', 'class' => 'secondary', 'icon' => 'fa-undo']
    ];
    return $statuses[$status] ?? ['label' => ucfirst($status), 'class' => 'secondary', 'icon' => 'fa-question'];
}

/**
 * Get payment status label
 */
function get_payment_status($status) {
    $statuses = [
        'unpaid' => ['label' => 'Unpaid', 'class' => 'warning'],
        'paid' => ['label' => 'Paid', 'class' => 'success'],
        'refunded' => ['label' => 'Refunded', 'class' => 'info']
    ];
    return $statuses[$status] ?? ['label' => ucfirst($status), 'class' => 'secondary'];
}

/**
 * Get payment method label
 */
function get_payment_method($method) {
    $methods = [
        'cod' => 'Cash on Delivery',
        'gcash' => 'GCash',
        'bank_transfer' => 'Bank Transfer',
        'maya' => 'Maya'
    ];
    return $methods[$method] ?? ucfirst($method);
}

/**
 * Get product image URL
 */
function get_product_image_url($image) {
    if (!$image) return '../assets/images/default-product.png';
    if (strpos($image, 'http') === 0) return $image;
    return '../uploads/products/' . $image;
}

/**
 * Get profile image URL
 */
function get_profile_image_url($image) {
    if (!$image) return '../assets/images/default-avatar.png';
    if (strpos($image, 'http') === 0) return $image;
    return '../uploads/profiles/' . $image;
}

/**
 * Sanitize input
 */
function sanitize($input) {
    if (is_array($input)) {
        return array_map('sanitize', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate slug
 */
function generate_slug($text) {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9-]/', '-', $text);
    $text = preg_replace('/-+/', '-', $text);
    return trim($text, '-');
}

/**
 * Upload file
 */
function upload_file($file, $directory = 'uploads/', $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp']) {
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
        return ['success' => false, 'error' => 'No file uploaded'];
    }
    
    $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if (!in_array($file_ext, $allowed_types)) {
        return ['success' => false, 'error' => 'File type not allowed. Allowed: ' . implode(', ', $allowed_types)];
    }
    
    $max_size = 5 * 1024 * 1024; // 5MB
    if ($file['size'] > $max_size) {
        return ['success' => false, 'error' => 'File too large. Maximum size: 5MB'];
    }
    
    $base_dir = $_SERVER['DOCUMENT_ROOT'] . '/Agrilink-System/' . $directory;
    if (!is_dir($base_dir)) {
        mkdir($base_dir, 0777, true);
    }
    
    $new_filename = uniqid() . '_' . time() . '.' . $file_ext;
    $upload_path = $base_dir . $new_filename;
    
    if (move_uploaded_file($file['tmp_name'], $upload_path)) {
        return ['success' => true, 'filename' => $new_filename, 'path' => $directory . $new_filename];
    }
    
    return ['success' => false, 'error' => 'Failed to upload file'];
}

/**
 * Upload product image
 */
function upload_product_image($file) {
    return upload_file($file, 'uploads/products/');
}

/**
 * Upload profile image
 */
function upload_profile_image($file) {
    return upload_file($file, 'uploads/profiles/');
}

/**
 * Delete uploaded file
 */
function delete_uploaded_file($filepath) {
    $full_path = $_SERVER['DOCUMENT_ROOT'] . '/Agrilink-System/' . $filepath;
    if (file_exists($full_path)) {
        return unlink($full_path);
    }
    return false;
}

// =============================================
// SESSION HELPER FUNCTIONS
// =============================================

/**
 * Start session if not started
 */
function start_session() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * Check if user is logged in
 */
function is_logged_in() {
    start_session();
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Check if admin is logged in
 */
function is_admin_logged_in() {
    start_session();
    return isset($_SESSION['admin_id']) && !empty($_SESSION['admin_id']);
}

/**
 * Get current user ID
 */
function get_current_user_id() {
    start_session();
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current user role
 */
function get_current_user_role() {
    start_session();
    return $_SESSION['user_role'] ?? null;
}

/**
 * Get current user data
 */
// FIXED - Renamed to avoid conflict with PHP built-in function
function get_current_user_data() {
    $user_id = get_current_user_id();
    if (!$user_id) return null;
    return get_user_by_id($user_id);
}

/**
 * Require login - redirect if not logged in
 */
function require_login($redirect = '../Auth/index.php') {
    if (!is_logged_in()) {
        header("Location: $redirect");
        exit;
    }
}

/**
 * Require seller role
 */
function require_seller($redirect = '../Auth/index.php') {
    require_login($redirect);
    if (get_current_user_role() !== 'seller') {
        header("Location: $redirect");
        exit;
    }
}

/**
 * Require buyer role
 */
function require_buyer($redirect = '../Auth/index.php') {
    require_login($redirect);
    if (get_current_user_role() !== 'buyer') {
        header("Location: $redirect");
        exit;
    }
}

/**
 * Require admin login
 */
function require_admin($redirect = '../AdminPage/admin_login.php') {
    if (!is_admin_logged_in()) {
        header("Location: $redirect");
        exit;
    }
}

/**
 * Set session data after login
 */
function set_login_session($user) {
    start_session();
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['user_role'] = $user['role'];  // Use 'user_role'
    $_SESSION['user_image'] = $user['profile_image'] ?? null;
    $_SESSION['logged_in'] = true;
    
    update_last_login($user['id']);
    log_activity($user['id'], 'login', 'User logged in');
}

/**
 * Set admin session data after login
 */
function set_admin_login_session($admin) {
    start_session();
    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['admin_name'] = $admin['full_name'];
    $_SESSION['admin_role'] = $admin['role'];
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_login_time'] = time();
    
    update_admin_last_login($admin['id']);
}

/**
 * Logout user
 */
function logout_user() {
    start_session();
    $user_id = $_SESSION['user_id'] ?? null;
    if ($user_id) {
        log_activity($user_id, 'logout', 'User logged out');
    }
    session_unset();
    session_destroy();
}

/**
 * Logout admin
 */
function logout_admin() {
    start_session();
    session_unset();
    session_destroy();
}

// =============================================
// FLASH MESSAGE FUNCTIONS
// =============================================

/**
 * Set flash message
 */
function set_flash_message($type, $message) {
    start_session();
    $_SESSION['flash_message'] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Get flash message
 */
function get_flash_message() {
    start_session();
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        return $message;
    }
    return null;
}

/**
 * Display flash message HTML
 */
function display_flash_message() {
    $flash = get_flash_message();
    if ($flash) {
        $type = $flash['type'];
        $message = htmlspecialchars($flash['message']);
        $bg_colors = [
            'success' => '#d4edda',
            'error' => '#f8d7da',
            'warning' => '#fff3cd',
            'info' => '#d1ecf1'
        ];
        $text_colors = [
            'success' => '#155724',
            'error' => '#721c24',
            'warning' => '#856404',
            'info' => '#0c5460'
        ];
        $bg = $bg_colors[$type] ?? '#d1ecf1';
        $color = $text_colors[$type] ?? '#0c5460';
        
        echo "<div style='padding: 12px 20px; margin: 10px 0; border-radius: 8px; background: $bg; color: $color; font-size: 14px;'>
                $message
                <span onclick='this.parentElement.remove()' style='float:right; cursor:pointer; font-weight:bold;'>&times;</span>
              </div>";
    }
}

// =============================================
// PAGINATION HELPER
// =============================================

/**
 * Get pagination data
 */
function get_pagination($total_items, $current_page = 1, $per_page = 10) {
    $total_pages = ceil($total_items / $per_page);
    $current_page = max(1, min($current_page, $total_pages));
    $offset = ($current_page - 1) * $per_page;
    
    return [
        'total_items' => $total_items,
        'total_pages' => $total_pages,
        'current_page' => $current_page,
        'per_page' => $per_page,
        'offset' => $offset,
        'has_prev' => $current_page > 1,
        'has_next' => $current_page < $total_pages,
        'prev_page' => $current_page - 1,
        'next_page' => $current_page + 1
    ];
}

/**
 * Render pagination HTML
 */
function render_pagination($pagination, $base_url = '?') {
    if ($pagination['total_pages'] <= 1) return '';
    
    $html = '<div style="display:flex; justify-content:center; gap:5px; margin:20px 0;">';
    
    if ($pagination['has_prev']) {
        $html .= '<a href="' . $base_url . 'page=' . $pagination['prev_page'] . '" style="padding:8px 12px; border:1px solid #ddd; border-radius:5px; text-decoration:none; color:#333;">← Prev</a>';
    }
    
    for ($i = 1; $i <= $pagination['total_pages']; $i++) {
        $active = ($i == $pagination['current_page']) ? 'background:#2e7d32; color:white;' : 'color:#333;';
        $html .= '<a href="' . $base_url . 'page=' . $i . '" style="padding:8px 12px; border:1px solid #ddd; border-radius:5px; text-decoration:none; ' . $active . '">' . $i . '</a>';
    }
    
    if ($pagination['has_next']) {
        $html .= '<a href="' . $base_url . 'page=' . $pagination['next_page'] . '" style="padding:8px 12px; border:1px solid #ddd; border-radius:5px; text-decoration:none; color:#333;">Next →</a>';
    }
    
    $html .= '</div>';
    return $html;
}

// =============================================
// CSRF PROTECTION
// =============================================

/**
 * Generate CSRF token
 */
function generate_csrf_token() {
    start_session();
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Get CSRF hidden input field
 */
function csrf_field() {
    $token = generate_csrf_token();
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

/**
 * Verify CSRF token
 */
function verify_csrf_token($token) {
    start_session();
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Validate CSRF from POST request
 */
/**
 * Validate CSRF from POST request
 */
function validate_csrf() {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        set_flash_message('error', 'Invalid security token. Please try again.');
        return false;
    }
    return true;
}

// =============================================
// CHECKOUT / ORDER PROCESSING FUNCTIONS
// =============================================

/**
 * Process checkout from cart
 */
function process_checkout($buyer_id, $payment_method, $shipping_address, $notes = null) {
    $cart_items = get_cart_items($buyer_id);
    
    if (empty($cart_items)) {
        return ['success' => false, 'error' => 'Cart is empty'];
    }
    
    // Group cart items by seller
    $seller_groups = [];
    foreach ($cart_items as $item) {
        $seller_id = $item['seller_id'];
        if (!isset($seller_groups[$seller_id])) {
            $seller_groups[$seller_id] = [];
        }
        $seller_groups[$seller_id][] = $item;
    }
    
    $order_ids = [];
    $pdo = Database::getConnection();
    
    try {
        $pdo->beginTransaction();
        
        foreach ($seller_groups as $seller_id => $items) {
            // Calculate totals
            $subtotal = 0;
            foreach ($items as $item) {
                $subtotal += $item['price'] * $item['quantity'];
            }
            
            // Get seller shipping fee
            $seller_settings = get_seller_settings($seller_id);
            $shipping_fee = $seller_settings['shipping_fee'] ?? 50.00;
            
            // Check free shipping
            if ($seller_settings['free_shipping_minimum'] > 0 && $subtotal >= $seller_settings['free_shipping_minimum']) {
                $shipping_fee = 0;
            }
            
            $total_amount = $subtotal + $shipping_fee;
            
            // Create order
            $order_number = generate_order_number();
            $stmt = $pdo->prepare(
                "INSERT INTO orders (order_number, buyer_id, seller_id, subtotal, shipping_fee, total_amount, status, payment_method, shipping_address, notes) 
                 VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?)"
            );
            $stmt->execute([$order_number, $buyer_id, $seller_id, $subtotal, $shipping_fee, $total_amount, $payment_method, $shipping_address, $notes]);
            $order_id = $pdo->lastInsertId();
            $order_ids[] = $order_id;
            
            // Add order items
            foreach ($items as $item) {
                $item_total = $item['price'] * $item['quantity'];
                $stmt = $pdo->prepare(
                    "INSERT INTO order_items (order_id, product_id, product_name, product_image, quantity, unit_price, total_price) 
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([$order_id, $item['product_id'], $item['name'], $item['image'], $item['quantity'], $item['price'], $item_total]);
                
                // Update product stock
                $stmt = $pdo->prepare("UPDATE products SET stock = stock - ?, total_sold = total_sold + ? WHERE id = ? AND stock >= ?");
                $stmt->execute([$item['quantity'], $item['quantity'], $item['product_id'], $item['quantity']]);
            }
            
            // Notify seller
            create_notification(
                $seller_id,
                'New Order Received!',
                "You have a new order $order_number.",
                'order',
                $order_id,
                'order'
            );
        }
        
        // Clear cart
        $stmt = $pdo->prepare("DELETE FROM cart WHERE user_id = ?");
        $stmt->execute([$buyer_id]);
        
        $pdo->commit();
        
        return ['success' => true, 'order_ids' => $order_ids];
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Checkout Error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Failed to process order. Please try again.'];
    }
}

/**
 * Cancel order
 */
function cancel_order($order_id, $user_id, $reason = null) {
    $order = get_order($order_id);
    
    if (!$order) {
        return ['success' => false, 'error' => 'Order not found'];
    }
    
    if ($order['buyer_id'] != $user_id && $order['seller_id'] != $user_id) {
        return ['success' => false, 'error' => 'Unauthorized'];
    }
    
    if (in_array($order['status'], ['delivered', 'cancelled', 'refunded'])) {
        return ['success' => false, 'error' => 'Order cannot be cancelled'];
    }
    
    $pdo = Database::getConnection();
    
    try {
        $pdo->beginTransaction();
        
        // Update order status
        $stmt = $pdo->prepare(
            "UPDATE orders SET status = 'cancelled', cancelled_at = NOW(), cancelled_reason = ? WHERE id = ?"
        );
        $stmt->execute([$reason, $order_id]);
        
        // Restore product stock
        $items = get_order_items($order_id);
        foreach ($items as $item) {
            $stmt = $pdo->prepare("UPDATE products SET stock = stock + ?, total_sold = total_sold - ? WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['quantity'], $item['product_id']]);
        }
        
        // Notify
        $notify_user = ($user_id == $order['buyer_id']) ? $order['seller_id'] : $order['buyer_id'];
        create_notification(
            $notify_user,
            'Order Cancelled',
            "Order {$order['order_number']} has been cancelled.",
            'order',
            $order_id,
            'order'
        );
        
        $pdo->commit();
        
        return ['success' => true];
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Cancel Order Error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Failed to cancel order'];
    }
}

// =============================================
// SEARCH & FILTER FUNCTIONS
// =============================================

/**
 * Advanced product search
 */
function search_products_advanced($filters = []) {
    $where = ["p.status = 'active'"];
    $params = [];
    
    if (!empty($filters['keyword'])) {
        $where[] = "(p.name LIKE ? OR p.description LIKE ?)";
        $search = "%" . $filters['keyword'] . "%";
        $params[] = $search;
        $params[] = $search;
    }
    
    if (!empty($filters['category_id'])) {
        $where[] = "p.category_id = ?";
        $params[] = $filters['category_id'];
    }
    
    if (!empty($filters['category_slug'])) {
        $where[] = "c.slug = ?";
        $params[] = $filters['category_slug'];
    }
    
    if (!empty($filters['min_price'])) {
        $where[] = "p.price >= ?";
        $params[] = $filters['min_price'];
    }
    
    if (!empty($filters['max_price'])) {
        $where[] = "p.price <= ?";
        $params[] = $filters['max_price'];
    }
    
    if (!empty($filters['is_organic'])) {
        $where[] = "p.is_organic = 1";
    }
    
    if (!empty($filters['seller_id'])) {
        $where[] = "p.seller_id = ?";
        $params[] = $filters['seller_id'];
    }
    
    $order_by = "p.created_at DESC";
    if (!empty($filters['sort'])) {
        switch ($filters['sort']) {
            case 'price_low': $order_by = "p.price ASC"; break;
            case 'price_high': $order_by = "p.price DESC"; break;
            case 'newest': $order_by = "p.created_at DESC"; break;
            case 'popular': $order_by = "p.total_sold DESC"; break;
            case 'name_asc': $order_by = "p.name ASC"; break;
            case 'name_desc': $order_by = "p.name DESC"; break;
        }
    }
    
    $limit = $filters['limit'] ?? 50;
    $offset = $filters['offset'] ?? 0;
    
    $where_clause = implode(' AND ', $where);
    
    $query = "SELECT p.*, c.name as category_name, u.full_name as seller_name, sp.business_name as store_name
              FROM products p 
              LEFT JOIN categories c ON p.category_id = c.id 
              JOIN users u ON p.seller_id = u.id 
              LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
              WHERE $where_clause 
              ORDER BY $order_by 
              LIMIT $limit OFFSET $offset";
    
    return db_select($query, $params);
}

/**
 * Count search results
 */
function count_search_results($filters = []) {
    $where = ["p.status = 'active'"];
    $params = [];
    
    if (!empty($filters['keyword'])) {
        $where[] = "(p.name LIKE ? OR p.description LIKE ?)";
        $search = "%" . $filters['keyword'] . "%";
        $params[] = $search;
        $params[] = $search;
    }
    
    if (!empty($filters['category_id'])) {
        $where[] = "p.category_id = ?";
        $params[] = $filters['category_id'];
    }
    
    if (!empty($filters['category_slug'])) {
        $where[] = "c.slug = ?";
        $params[] = $filters['category_slug'];
    }
    
    if (!empty($filters['min_price'])) {
        $where[] = "p.price >= ?";
        $params[] = $filters['min_price'];
    }
    
    if (!empty($filters['max_price'])) {
        $where[] = "p.price <= ?";
        $params[] = $filters['max_price'];
    }
    
    $where_clause = implode(' AND ', $where);
    
    return db_count(
        "SELECT COUNT(*) FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE $where_clause",
        $params
    );
}

// =============================================
// REPORT FUNCTIONS (ADMIN)
// =============================================

/**
 * Get sales report by date range
 */
function get_sales_report($start_date, $end_date) {
    return db_select(
        "SELECT DATE(created_at) as date, 
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as revenue
         FROM orders 
         WHERE DATE(created_at) BETWEEN ? AND ?
         GROUP BY DATE(created_at) 
         ORDER BY date ASC",
        [$start_date, $end_date]
    );
}

/**
 * Get top sellers
 */
function get_top_sellers($limit = 10) {
    return db_select(
        "SELECT u.id, u.full_name, sp.business_name,
                COUNT(o.id) as total_orders,
                SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END) as total_revenue,
                (SELECT COUNT(*) FROM products WHERE seller_id = u.id AND status = 'active') as total_products
         FROM users u 
         JOIN seller_profiles sp ON u.id = sp.user_id
         LEFT JOIN orders o ON u.id = o.seller_id
         WHERE u.role = 'seller'
         GROUP BY u.id 
         ORDER BY total_revenue DESC 
         LIMIT ?",
        [$limit]
    );
}

/**
 * Get top products
 */
function get_top_products_report($limit = 10) {
    return db_select(
        "SELECT p.id, p.name, p.price, p.image, c.name as category_name,
                u.full_name as seller_name, sp.business_name as store_name,
                SUM(oi.quantity) as total_sold,
                SUM(oi.total_price) as total_revenue
         FROM order_items oi 
         JOIN products p ON oi.product_id = p.id 
         JOIN orders o ON oi.order_id = o.id
         LEFT JOIN categories c ON p.category_id = c.id
         JOIN users u ON p.seller_id = u.id
         LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
         WHERE o.status = 'delivered'
         GROUP BY p.id 
         ORDER BY total_sold DESC 
         LIMIT ?",
        [$limit]
    );
}

/**
 * Get monthly revenue
 */
function get_monthly_revenue($year = null) {
    $year = $year ?? date('Y');
    return db_select(
        "SELECT MONTH(created_at) as month, 
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as revenue
         FROM orders 
         WHERE YEAR(created_at) = ?
         GROUP BY MONTH(created_at) 
         ORDER BY month ASC",
        [$year]
    );
}

// =============================================
// VALIDATION HELPER FUNCTIONS
// =============================================

/**
 * Validate email
 */
function validate_email($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate phone number (Philippine format)
 */
function validate_phone($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    return preg_match('/^(09|\+639)\d{9}$/', $phone);
}

/**
 * Validate password strength
 */
function validate_password($password) {
    if (strlen($password) < 8) {
        return ['valid' => false, 'error' => 'Password must be at least 8 characters'];
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return ['valid' => false, 'error' => 'Password must contain at least one uppercase letter'];
    }
    if (!preg_match('/[a-z]/', $password)) {
        return ['valid' => false, 'error' => 'Password must contain at least one lowercase letter'];
    }
    if (!preg_match('/[0-9]/', $password)) {
        return ['valid' => false, 'error' => 'Password must contain at least one number'];
    }
    return ['valid' => true, 'error' => null];
}

/**
 * Validate required fields
 */
/**
 * Validate required fields
 */
function validate_required($data, $fields) {
    $errors = [];
    foreach ($fields as $field => $label) {
        if (!isset($data[$field]) || trim($data[$field]) === '') {
            $errors[] = "$label is required";
        }
    }
    return $errors;
}

/**
 * Validate file upload
 */
function validate_file($file, $max_size = 5242880, $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp']) {
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
        return ['valid' => false, 'error' => 'No file selected'];
    }
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['valid' => false, 'error' => 'File upload error'];
    }
    
    if ($file['size'] > $max_size) {
        $max_mb = $max_size / 1048576;
        return ['valid' => false, 'error' => "File too large. Maximum: {$max_mb}MB"];
    }
    
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_types)) {
        return ['valid' => false, 'error' => 'File type not allowed. Allowed: ' . implode(', ', $allowed_types)];
    }
    
    return ['valid' => true, 'error' => null];
}

// =============================================
// JSON RESPONSE HELPER (FOR AJAX REQUESTS)
// =============================================

/**
 * Send JSON response
 */
function json_response($data, $status_code = 200) {
    http_response_code($status_code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/**
 * Send success JSON response
 */
function json_success($message = 'Success', $data = []) {
    json_response([
        'success' => true,
        'message' => $message,
        'data' => $data
    ]);
}

/**
 * Send error JSON response
 */
function json_error($message = 'Error', $status_code = 400) {
    json_response([
        'success' => false,
        'message' => $message
    ], $status_code);
}

// =============================================
// API HANDLER FOR AJAX REQUESTS
// =============================================

/**
 * Handle AJAX cart operations
 */
function handle_cart_ajax() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    
    $action = $_POST['cart_action'] ?? null;
    if (!$action) return;
    
    if (!is_logged_in()) {
        json_error('Please login first', 401);
    }
    
    $user_id = get_current_user_id();
    
    switch ($action) {
        case 'add':
            $product_id = (int)($_POST['product_id'] ?? 0);
            $quantity = (int)($_POST['quantity'] ?? 1);
            
            if ($product_id <= 0) json_error('Invalid product');
            
            $product = get_product($product_id);
            if (!$product) json_error('Product not found');
            if ($product['status'] !== 'active') json_error('Product not available');
            if ($product['stock'] < $quantity) json_error('Not enough stock');
            
            $result = add_to_cart($user_id, $product_id, $quantity);
            if ($result) {
                $cart_count = get_cart_count($user_id);
                json_success('Added to cart', ['cart_count' => $cart_count]);
            }
            json_error('Failed to add to cart');
            break;
            
        case 'update':
            $product_id = (int)($_POST['product_id'] ?? 0);
            $quantity = (int)($_POST['quantity'] ?? 1);
            
            if ($product_id <= 0) json_error('Invalid product');
            
            $result = update_cart_quantity($user_id, $product_id, $quantity);
            $cart_count = get_cart_count($user_id);
            $cart_total = get_cart_total($user_id);
            json_success('Cart updated', ['cart_count' => $cart_count, 'cart_total' => $cart_total]);
            break;
            
        case 'remove':
            $product_id = (int)($_POST['product_id'] ?? 0);
            
            if ($product_id <= 0) json_error('Invalid product');
            
            remove_from_cart($user_id, $product_id);
            $cart_count = get_cart_count($user_id);
            $cart_total = get_cart_total($user_id);
            json_success('Removed from cart', ['cart_count' => $cart_count, 'cart_total' => $cart_total]);
            break;
            
        case 'clear':
            clear_cart($user_id);
            json_success('Cart cleared', ['cart_count' => 0, 'cart_total' => 0]);
            break;
            
        case 'count':
            $cart_count = get_cart_count($user_id);
            json_success('Cart count', ['cart_count' => $cart_count]);
            break;
    }
}

/**
 * Handle AJAX wishlist operations
 */
function handle_wishlist_ajax() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    
    $action = $_POST['wishlist_action'] ?? null;
    if (!$action) return;
    
    if (!is_logged_in()) {
        json_error('Please login first', 401);
    }
    
    $user_id = get_current_user_id();
    
    switch ($action) {
        case 'add':
            $product_id = (int)($_POST['product_id'] ?? 0);
            if ($product_id <= 0) json_error('Invalid product');
            
            add_to_wishlist($user_id, $product_id);
            $count = get_wishlist_count($user_id);
            json_success('Added to wishlist', ['wishlist_count' => $count]);
            break;
            
        case 'remove':
            $product_id = (int)($_POST['product_id'] ?? 0);
            if ($product_id <= 0) json_error('Invalid product');
            
            remove_from_wishlist($user_id, $product_id);
            $count = get_wishlist_count($user_id);
            json_success('Removed from wishlist', ['wishlist_count' => $count]);
            break;
            
        case 'toggle':
            $product_id = (int)($_POST['product_id'] ?? 0);
            if ($product_id <= 0) json_error('Invalid product');
            
            if (is_in_wishlist($user_id, $product_id)) {
                remove_from_wishlist($user_id, $product_id);
                $in_wishlist = false;
            } else {
                add_to_wishlist($user_id, $product_id);
                $in_wishlist = true;
            }
            $count = get_wishlist_count($user_id);
            json_success($in_wishlist ? 'Added to wishlist' : 'Removed from wishlist', [
                'in_wishlist' => $in_wishlist,
                'wishlist_count' => $count
            ]);
            break;
    }
}

/**
 * Handle AJAX notification operations
 */
function handle_notification_ajax() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    
    $action = $_POST['notification_action'] ?? null;
    if (!$action) return;
    
    if (!is_logged_in()) {
        json_error('Please login first', 401);
    }
    
    $user_id = get_current_user_id();
    
    switch ($action) {
        case 'mark_read':
            $notification_id = (int)($_POST['notification_id'] ?? 0);
            if ($notification_id <= 0) json_error('Invalid notification');
            
            mark_notification_read($notification_id, $user_id);
            $unread = get_unread_notification_count($user_id);
            json_success('Marked as read', ['unread_count' => $unread]);
            break;
            
        case 'mark_all_read':
            mark_all_notifications_read($user_id);
            json_success('All marked as read', ['unread_count' => 0]);
            break;
            
        case 'get_count':
            $unread = get_unread_notification_count($user_id);
            json_success('Unread count', ['unread_count' => $unread]);
            break;
    }
}

// =============================================
// HANDLE AJAX REQUESTS AUTOMATICALLY
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['cart_action'])) {
        handle_cart_ajax();
    }
    if (isset($_POST['wishlist_action'])) {
        handle_wishlist_ajax();
    }
    if (isset($_POST['notification_action'])) {
        handle_notification_ajax();
    }
}

// =============================================
// CREATE UPLOAD DIRECTORIES
// =============================================
$upload_dirs = [
    $_SERVER['DOCUMENT_ROOT'] . '/Agrilink-System/uploads/',
    $_SERVER['DOCUMENT_ROOT'] . '/Agrilink-System/uploads/products/',
    $_SERVER['DOCUMENT_ROOT'] . '/Agrilink-System/uploads/profiles/',
    $_SERVER['DOCUMENT_ROOT'] . '/Agrilink-System/uploads/chat/'
];

foreach ($upload_dirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
}

?>