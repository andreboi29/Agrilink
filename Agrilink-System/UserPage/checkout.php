<?php
// =============================================
// AGRILINK - CHECKOUT PAGE
// File: /UserPage/checkout.php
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
// CHECKOUT FUNCTIONS
// =============================================

// Get user info
function checkout_get_user($user_id) {
    try {
        return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
    } catch (Exception $e) {
        return null;
    }
}

// Detect cart table
function checkout_detect_cart() {
    $pdo = Database::getConnection();
    
    // List of possible cart tables to check
    $possible_tables = ['cart', 'cart_items', 'user_cart', 'shopping_cart'];
    
    foreach ($possible_tables as $table_name) {
        try {
            $tables = $pdo->query("SHOW TABLES LIKE '$table_name'")->fetchAll();
            if (!empty($tables)) {
                // Get actual column names
                $columns = [];
                $cols = $pdo->query("DESCRIBE $table_name")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($cols as $col) $columns[] = $col['Field'];
                
                // Find user column
                $user_col = 'user_id';
                if (in_array('buyer_id', $columns)) $user_col = 'buyer_id';
                if (in_array('member_id', $columns)) $user_col = 'member_id';
                
                return ['table' => $table_name, 'user_col' => $user_col];
            }
        } catch (Exception $e) {
            continue;
        }
    }
    
    // Fallback
    return ['table' => 'cart', 'user_col' => 'user_id'];
}

// Get cart items for checkout
function checkout_get_cart_items($user_id) {
    $cart = checkout_detect_cart();
    $ct = $cart['table'];
    $uc = $cart['user_col'];
    
    // Try with all joins
    try {
        $sql = "SELECT 
                    c.id as cart_id,
                    c.quantity,
                    p.id as product_id,
                    p.name,
                    p.price,
                    p.stock,
                    p.unit,
                    p.image,
                    p.seller_id,
                    p.status,
                    p.category_id,
                    cat.name as category_name,
                    u.full_name as seller_name,
                    sp.business_name,
                    sp.business_address as seller_address,
                    sp.business_phone as seller_phone
                FROM $ct c
                JOIN products p ON c.product_id = p.id
                JOIN users u ON p.seller_id = u.id
                LEFT JOIN categories cat ON p.category_id = cat.id
                LEFT JOIN seller_profiles sp ON p.seller_id = sp.user_id
                WHERE c.$uc = ? AND p.status = 'active' AND p.stock > 0
                ORDER BY p.seller_id, c.id DESC";
        
        $result = db_select($sql, [$user_id]);
        if ($result !== null && $result !== false) return $result ?: [];
    } catch (Exception $e) {
        echo "<div style='background:red;color:white;padding:10px;'>SQL Error: " . $e->getMessage() . "</div>";
    }
    
    // Fallback without seller_profiles
    try {
        $sql = "SELECT 
                    c.id as cart_id,
                    c.quantity,
                    p.id as product_id,
                    p.name,
                    p.price,
                    p.stock,
                    p.unit,
                    p.image,
                    p.seller_id,
                    p.status,
                    u.full_name as seller_name
                FROM $ct c
                JOIN products p ON c.product_id = p.id
                JOIN users u ON p.seller_id = u.id
                WHERE c.$uc = ? AND p.status = 'active' AND p.stock > 0
                ORDER BY p.seller_id, c.id DESC";
        
        $result = db_select($sql, [$user_id]);
        if ($result !== null && $result !== false) return $result ?: [];
    } catch (Exception $e) {
        error_log("Checkout cart query 2: " . $e->getMessage());
    }
    
    return [];
}

// Get cart count
function checkout_get_cart_count($user_id) {
    $cart = checkout_detect_cart();
    try {
        $result = db_select_one(
            "SELECT COALESCE(SUM(quantity), 0) as total FROM {$cart['table']} WHERE {$cart['user_col']} = ?",
            [$user_id]
        );
        return intval($result['total'] ?? 0);
    } catch (Exception $e) {
        return 0;
    }
}

// Get product image
function checkout_get_image($product) {
    $image = $product['image'] ?? null;
    if (!empty($image)) {
        if (strpos($image, 'http') === 0) return $image;
        if (file_exists('../uploads/products/' . $image)) return '../uploads/products/' . $image;
        if (file_exists('../pictures/' . $image)) return '../pictures/' . $image;
        if (file_exists($image)) return $image;
    }
    return '../pictures/default-product.jpg';
}

// Create orders table if not exists
function checkout_ensure_tables() {
    $pdo = Database::getConnection();
    
    // Orders table
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_number VARCHAR(50) NOT NULL UNIQUE,
                user_id INT NOT NULL,
                seller_id INT NOT NULL,
                subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
                shipping_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
                total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
                payment_method ENUM('cod', 'pickup') NOT NULL DEFAULT 'cod',
                payment_status ENUM('pending', 'paid', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
                order_status ENUM('pending', 'confirmed', 'processing', 'ready', 'shipped', 'delivered', 'cancelled', 'returned') NOT NULL DEFAULT 'pending',
                shipping_name VARCHAR(255) DEFAULT NULL,
                shipping_phone VARCHAR(20) DEFAULT NULL,
                shipping_address TEXT DEFAULT NULL,
                shipping_barangay VARCHAR(255) DEFAULT NULL,
                shipping_city VARCHAR(255) DEFAULT 'Buenavista',
                shipping_province VARCHAR(255) DEFAULT 'Agusan del Norte',
                shipping_notes TEXT DEFAULT NULL,
                pickup_date DATE DEFAULT NULL,
                pickup_time VARCHAR(50) DEFAULT NULL,
                cancelled_reason TEXT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_user (user_id),
                INDEX idx_seller (seller_id),
                INDEX idx_status (order_status),
                INDEX idx_order_number (order_number)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Exception $e) {
        error_log("Create orders table: " . $e->getMessage());
    }
    
    // Order items table
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS order_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                product_id INT NOT NULL,
                product_name VARCHAR(255) NOT NULL,
                product_price DECIMAL(10,2) NOT NULL,
                quantity INT NOT NULL DEFAULT 1,
                unit VARCHAR(50) DEFAULT 'kg',
                subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_order (order_id),
                INDEX idx_product (product_id),
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Exception $e) {
        error_log("Create order_items table: " . $e->getMessage());
    }
}

// Generate unique order number
function checkout_generate_order_number() {
    $prefix = 'AGR';
    $date = date('Ymd');
    $random = strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 6));
    return $prefix . '-' . $date . '-' . $random;
}

// Place order
function checkout_place_order($user_id, $order_data) {
    $pdo = Database::getConnection();
    $cart = checkout_detect_cart();
    
    // Ensure tables exist
    checkout_ensure_tables();
    
    $payment_method = $order_data['payment_method'] ?? 'cod';
    $shipping_name = trim($order_data['shipping_name'] ?? '');
    $shipping_phone = trim($order_data['shipping_phone'] ?? '');
    $shipping_address = trim($order_data['shipping_address'] ?? '');
    $shipping_barangay = trim($order_data['shipping_barangay'] ?? '');
    $shipping_notes = trim($order_data['shipping_notes'] ?? '');
    $pickup_date = $order_data['pickup_date'] ?? null;
    $pickup_time = $order_data['pickup_time'] ?? null;
    
    // Validate required fields
    if (empty($shipping_name)) {
        return ['success' => false, 'message' => 'Please enter your full name.'];
    }
    if (empty($shipping_phone)) {
        return ['success' => false, 'message' => 'Please enter your phone number.'];
    }
    
    // Validate phone format
    $phone_clean = preg_replace('/[^0-9+]/', '', $shipping_phone);
    if (strlen($phone_clean) < 10) {
        return ['success' => false, 'message' => 'Please enter a valid phone number.'];
    }
    
    // COD requires address
    if ($payment_method === 'cod') {
        if (empty($shipping_address)) {
            return ['success' => false, 'message' => 'Please enter your delivery address.'];
        }
        if (empty($shipping_barangay)) {
            return ['success' => false, 'message' => 'Please select your barangay.'];
        }
    }
    
    // Pickup requires date and time
    if ($payment_method === 'pickup') {
        if (empty($pickup_date)) {
            return ['success' => false, 'message' => 'Please select a pickup date.'];
        }
        if (empty($pickup_time)) {
            return ['success' => false, 'message' => 'Please select a pickup time.'];
        }
        // Validate pickup date is in the future
        if (strtotime($pickup_date) < strtotime('today')) {
            return ['success' => false, 'message' => 'Pickup date must be today or later.'];
        }
    }
    
    // Get cart items
    $cart_items = checkout_get_cart_items($user_id);
    if (empty($cart_items)) {
        return ['success' => false, 'message' => 'Your cart is empty.'];
    }
    
    // Group items by seller
    $seller_groups = [];
    foreach ($cart_items as $item) {
        $sid = intval($item['seller_id']);
        if (!isset($seller_groups[$sid])) {
            $seller_groups[$sid] = [
                'seller_name' => $item['business_name'] ?? $item['seller_name'] ?? 'Unknown',
                'items' => []
            ];
        }
        $seller_groups[$sid]['items'][] = $item;
    }
    
    // Start transaction
    $pdo->beginTransaction();
    
    try {
        $order_numbers = [];
        $total_amount = 0;
        
        // Create one order per seller
        foreach ($seller_groups as $seller_id => $group) {
            $order_number = checkout_generate_order_number();
            
            // Calculate subtotal for this seller
            $subtotal = 0;
            foreach ($group['items'] as $item) {
                $price = floatval($item['price']);
                $qty = intval($item['quantity']);
                $stock = intval($item['stock']);
                
                // Validate stock
                if ($qty > $stock) {
                    $pdo->rollBack();
                    return [
                        'success' => false,
                        'message' => "Not enough stock for {$item['name']}. Only $stock available."
                    ];
                }
                
                $subtotal += $price * $qty;
            }
            
            // Shipping fee (free for now)
            $shipping_fee = 0;
            $order_total = $subtotal + $shipping_fee;
            $total_amount += $order_total;
            
            // --- FIX: Map the form data to match the actual database columns ---
            $db_payment_method = 'cod'; // DB Enum only allows cod, gcash, bank_transfer, maya
            
            // Combine all address/pickup details into the text columns that exist in the DB
            if ($payment_method === 'pickup') {
                $full_address = "PICKUP - Name: $shipping_name | Phone: $phone_clean";
                $full_notes = "Pickup Date: $pickup_date | Time: $pickup_time | Notes: $shipping_notes";
            } else {
                $full_address = "$shipping_name | $phone_clean | $shipping_address, $shipping_barangay, Buenavista, Agusan del Norte";
                $full_notes = $shipping_notes;
            }
            
            // Insert order (Using buyer_id and status to match your DB)
            $stmt = $pdo->prepare("
                INSERT INTO orders (
                    order_number, buyer_id, seller_id, subtotal, shipping_fee, total_amount,
                    status, payment_method, payment_status, shipping_address, notes, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, 'unpaid', ?, ?, NOW())
            ");
            
            $stmt->execute([
                $order_number,
                $user_id,
                $seller_id,
                $subtotal,
                $shipping_fee,
                $order_total,
                $db_payment_method,
                $full_address,
                $full_notes
            ]);
            
            $order_id = $pdo->lastInsertId();
            
            // Insert order items and reduce stock
            foreach ($group['items'] as $item) {
                $price = floatval($item['price']);
                $qty = intval($item['quantity']);
                $item_subtotal = $price * $qty;
                
                // Insert order item (Using unit_price and total_price to match your DB)
                $stmt = $pdo->prepare("
                    INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price, total_price)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $order_id,
                    intval($item['product_id']),
                    $item['name'],
                    $qty,
                    $price,
                    $item_subtotal
                ]);
                
                // Reduce product stock
                $stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?");
                $result = $stmt->execute([$qty, intval($item['product_id']), $qty]);
                
                if ($stmt->rowCount() === 0) {
                    $pdo->rollBack();
                    return [
                        'success' => false,
                        'message' => "Stock changed for {$item['name']}. Please go back and try again."
                    ];
                }
            }
            
            $order_numbers[] = $order_number;
        }
        
        // Clear cart after successful order
        $ct = $cart['table'];
        $uc = $cart['user_col'];
        $stmt = $pdo->prepare("DELETE FROM $ct WHERE $uc = ?");
        $stmt->execute([$user_id]);
        
        // Commit transaction
        $pdo->commit();
        
        return [
            'success' => true,
            'message' => 'Order placed successfully!',
            'order_numbers' => $order_numbers,
            'total_amount' => $total_amount,
            'order_count' => count($order_numbers)
        ];
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Checkout order error: " . $e->getMessage());
        // Temporarily exposing the actual SQL error message to the frontend just in case!
        return ['success' => false, 'message' => 'SQL Error: ' . $e->getMessage()];
    }
}

// =============================================
// HANDLE AJAX - PLACE ORDER
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');
    header('Cache-Control: no-cache');
    
    $response = ['success' => false, 'message' => ''];
    
    try {
        switch ($_POST['action']) {
            case 'place_order':
                $order_data = [
                    'payment_method' => $_POST['payment_method'] ?? 'cod',
                    'shipping_name' => $_POST['shipping_name'] ?? '',
                    'shipping_phone' => $_POST['shipping_phone'] ?? '',
                    'shipping_address' => $_POST['shipping_address'] ?? '',
                    'shipping_barangay' => $_POST['shipping_barangay'] ?? '',
                    'shipping_notes' => $_POST['shipping_notes'] ?? '',
                    'pickup_date' => $_POST['pickup_date'] ?? null,
                    'pickup_time' => $_POST['pickup_time'] ?? null,
                ];
                
                $result = checkout_place_order($user_id, $order_data);
                $response = $result;
                break;
                
            case 'validate_cart':
                $items = checkout_get_cart_items($user_id);
                $response['success'] = !empty($items);
                $response['message'] = empty($items) ? 'Cart is empty' : 'Cart valid';
                $response['item_count'] = count($items);
                break;
                
            default:
                $response['message'] = 'Invalid action';
                break;
        }
    } catch (Exception $e) {
        error_log("Checkout AJAX error: " . $e->getMessage());
        $response['message'] = 'Server error: ' . $e->getMessage();
    }
    
    echo json_encode($response);
    exit();
}

// =============================================
// GET PAGE DATA
// =============================================
checkout_ensure_tables();

$user_info = checkout_get_user($user_id);
$cart_items = checkout_get_cart_items($user_id);
$cart_count = checkout_get_cart_count($user_id);

// Calculate totals
$subtotal = 0;
$total_items = 0;
foreach ($cart_items as $item) {
    $subtotal += floatval($item['price']) * intval($item['quantity']);
    $total_items += intval($item['quantity']);
}
$shipping_fee = 0;
$grand_total = $subtotal + $shipping_fee;

// Group by seller
$grouped_items = [];
foreach ($cart_items as $item) {
    $sid = $item['seller_id'] ?? 0;
    $sname = $item['business_name'] ?? $item['seller_name'] ?? 'Unknown Seller';
    $saddress = $item['seller_address'] ?? 'Buenavista, Agusan del Norte';
    $sphone = $item['seller_phone'] ?? '';
    
    if (!isset($grouped_items[$sid])) {
        $grouped_items[$sid] = [
            'seller_name' => $sname,
            'seller_address' => $saddress,
            'seller_phone' => $sphone,
            'items' => [],
            'subtotal' => 0
        ];
    }
    $grouped_items[$sid]['items'][] = $item;
    $grouped_items[$sid]['subtotal'] += floatval($item['price']) * intval($item['quantity']);
}

// Display name
$display_name = 'Customer';
$user_phone = '';
$user_address = '';
if (!empty($user_info)) {
    if (!empty($user_info['full_name'])) {
        $name_parts = explode(' ', $user_info['full_name']);
        $display_name = $name_parts[0];
    }
    $user_phone = $user_info['phone'] ?? $user_info['phone_number'] ?? '';
    $user_address = $user_info['address'] ?? '';
}

// Buenavista barangays
$barangays = [
    'Alubijid', 'Buenavista Poblacion', 'Caimpugan', 'Guinabsan',
    'Macalang', 'Magsaysay', 'Mahogany', 'Mandamo',
    'Marcos', 'Masao', 'Nato', 'Ong Yiu',
    'Pinamanculan', 'Rizal', 'San Mateo', 'San Vicente',
    'Sanghan', 'Sumilihon', 'Tagabaca', 'Taguibo',
    'Taligaman', 'Tiniwisan', 'Tungao'
];

// Tomorrow's date for pickup minimum
$min_pickup_date = date('Y-m-d');
$max_pickup_date = date('Y-m-d', strtotime('+14 days'));

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Checkout</title>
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

        .search-container { flex: 1; display: flex; justify-content: center; margin: 0 30px; }
        .search-box { display: flex; align-items: center; width: 100%; max-width: 350px; background: white; border-radius: 25px; padding: 0 15px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .search-box input { flex: 1; border: none; padding: 10px; font-size: 14px; outline: none; background: transparent; }
        .search-btn { background: none; border: none; cursor: pointer; font-size: 18px; color: #8AA24A; }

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

        /* Checkout Layout */
        .checkout-page {
            max-width: 1200px; margin: 30px auto; padding: 0 30px;
        }
        .checkout-title {
            color: #2d501f; font-size: 32px; font-weight: 700;
            margin-bottom: 5px;
        }
        .checkout-subtitle {
            color: #666; font-size: 16px; margin-bottom: 30px;
        }

        .checkout-layout {
            display: grid; grid-template-columns: 1fr 400px;
            gap: 30px; align-items: start;
        }

        /* Steps Progress */
        .checkout-steps {
            display: flex; justify-content: center; gap: 0;
            margin-bottom: 30px; background: white;
            border-radius: 12px; padding: 20px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }
        .step {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 20px; position: relative;
        }
        .step::after {
            content: '→'; color: #ccc; font-size: 20px;
            margin-left: 10px;
        }
        .step:last-child::after { content: ''; }
        .step-number {
            width: 32px; height: 32px; border-radius: 50%;
            background: #e0e0e0; color: #999;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 14px; transition: all 0.3s;
        }
        .step.active .step-number {
            background: #305f2a; color: white;
        }
        .step.completed .step-number {
            background: #4CAF50; color: white;
        }
        .step-label {
            font-size: 14px; color: #999; font-weight: 600;
            transition: all 0.3s;
        }
        .step.active .step-label { color: #305f2a; }
        .step.completed .step-label { color: #4CAF50; }

        /* Form Sections */
        .checkout-form { display: flex; flex-direction: column; gap: 25px; }

        .form-section {
            background: white; border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            padding: 25px; transition: all 0.3s;
        }
        .form-section:hover {
            box-shadow: 0 8px 25px rgba(0,0,0,0.12);
        }
        .section-title {
            font-size: 20px; font-weight: 700; color: #2d501f;
            margin-bottom: 20px; padding-bottom: 12px;
            border-bottom: 2px solid #e8f0e6;
            display: flex; align-items: center; gap: 10px;
        }

        .form-row {
            display: grid; grid-template-columns: 1fr 1fr;
            gap: 15px; margin-bottom: 15px;
        }
        .form-row.full { grid-template-columns: 1fr; }

        .form-group { margin-bottom: 0; }
        .form-group label {
            display: block; font-size: 14px; font-weight: 600;
            color: #2d501f; margin-bottom: 6px;
        }
        .form-group label .required { color: #f44336; }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%; padding: 12px 15px;
            border: 2px solid #e0e0e0; border-radius: 8px;
            font-size: 15px; font-family: inherit;
            transition: all 0.3s; background: white;
        }
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: #305f2a; outline: none;
            box-shadow: 0 0 0 3px rgba(48,95,42,0.1);
        }
        .form-group input.error,
        .form-group select.error {
            border-color: #f44336;
            box-shadow: 0 0 0 3px rgba(244,67,54,0.1);
        }
        .form-group textarea { resize: vertical; min-height: 80px; }
        .form-group .hint {
            font-size: 12px; color: #888; margin-top: 4px;
        }

        /* Payment Method Cards */
        .payment-options {
            display: grid; grid-template-columns: 1fr 1fr; gap: 15px;
        }
        .payment-card {
            border: 2px solid #e0e0e0; border-radius: 12px;
            padding: 20px; cursor: pointer; transition: all 0.3s;
            text-align: center; position: relative;
        }
        .payment-card:hover {
            border-color: #99ad7f; background: #fafffe;
        }
        .payment-card.selected {
            border-color: #305f2a; background: #f0f8ee;
            box-shadow: 0 0 0 3px rgba(48,95,42,0.15);
        }
        .payment-card .payment-icon {
            font-size: 40px; margin-bottom: 10px;
        }
        .payment-card .payment-name {
            font-size: 16px; font-weight: 700; color: #2d501f;
            margin-bottom: 5px;
        }
        .payment-card .payment-desc {
            font-size: 13px; color: #888;
        }
        .payment-card .check-mark {
            position: absolute; top: 10px; right: 10px;
            width: 24px; height: 24px; border-radius: 50%;
            background: #305f2a; color: white;
            display: none; align-items: center; justify-content: center;
            font-size: 14px;
        }
        .payment-card.selected .check-mark { display: flex; }
        .payment-card input[type="radio"] { display: none; }

        /* COD / Pickup specific sections */
        .delivery-section, .pickup-section {
            display: none; margin-top: 20px;
            padding-top            : 20px;
            border-top: 2px solid #e8f0e6;
            animation: fadeIn 0.3s ease;
        }
        .delivery-section.show, .pickup-section.show { display: block; }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Pickup Info Card */
        .pickup-info-card {
            background: #f0f8ee; border: 2px solid #c8e6c9;
            border-radius: 12px; padding: 20px; margin-bottom: 15px;
        }
        .pickup-info-card h4 {
            color: #2d501f; font-size: 16px; margin-bottom: 10px;
            display: flex; align-items: center; gap: 8px;
        }
        .pickup-info-card p {
            color: #555; font-size: 14px; line-height: 1.6;
            margin-bottom: 5px;
        }
        .pickup-info-card .seller-location {
            display: flex; align-items: flex-start; gap: 8px;
            margin-top: 10px; padding: 10px;
            background: white; border-radius: 8px;
        }

        /* Order Summary Sidebar */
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

        /* Order Items in Summary */
        .summary-items {
            max-height: 350px; overflow-y: auto;
            margin-bottom: 20px; padding-right: 5px;
        }
        .summary-items::-webkit-scrollbar { width: 4px; }
        .summary-items::-webkit-scrollbar-thumb {
            background: #99ad7f; border-radius: 4px;
        }

        .summary-item {
            display: flex; gap: 12px; padding: 12px 0;
            border-bottom: 1px solid #f0f0f0;
        }
        .summary-item:last-child { border-bottom: none; }
        .summary-item-image {
            width: 55px; height: 55px; border-radius: 8px;
            overflow: hidden; flex-shrink: 0; background: #f5f5f5;
        }
        .summary-item-image img {
            width: 100%; height: 100%; object-fit: cover;
        }
        .summary-item-details { flex: 1; min-width: 0; }
        .summary-item-name {
            font-size: 14px; font-weight: 600; color: #333;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .summary-item-qty { font-size: 13px; color: #888; }
        .summary-item-price {
            font-size: 15px; font-weight: 700; color: #305f2a;
            text-align: right; white-space: nowrap;
        }

        .summary-seller-group {
            margin-bottom: 15px;
        }
        .summary-seller-name {
            font-size: 13px; font-weight: 600; color: #305f2a;
            padding: 8px 0; display: flex; align-items: center; gap: 5px;
        }

        .summary-row {
            display: flex; justify-content: space-between;
            margin-bottom: 10px; font-size: 15px; color: #555;
        }
        .summary-row.total {
            font-size: 22px; font-weight: 700; color: #2d501f;
            margin-top: 15px; padding-top: 15px;
            border-top: 2px solid #305f2a;
        }
        .summary-row .free { color: #4CAF50; font-weight: 600; }

        .payment-method-display {
            display: flex; align-items: center; gap: 8px;
            padding: 12px; background: #f8faf7; border-radius: 8px;
            margin: 15px 0; font-size: 14px; color: #2d501f; font-weight: 600;
        }

        .btn-place-order {
            width: 100%; padding: 18px; background: #305f2a;
            color: white; border: none; border-radius: 12px;
            font-size: 18px; font-weight: 700; cursor: pointer;
            transition: all 0.3s; margin-top: 15px;
            display: flex; align-items: center; justify-content: center; gap: 10px;
        }
        .btn-place-order:hover {
            background: #2d501f; transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(48,95,42,0.3);
        }
        .btn-place-order:disabled {
            background: #ccc; cursor: not-allowed;
            transform: none; box-shadow: none;
        }

        .secure-badge {
            display: flex; align-items: center; justify-content: center;
            gap: 5px; margin-top: 15px; color: #888; font-size: 13px;
        }

        .order-note {
            background: #fff8e1; border: 1px solid #ffe082;
            border-radius: 8px; padding: 12px; margin-top: 15px;
            font-size: 13px; color: #f57f17;
            display: flex; align-items: flex-start; gap: 8px;
        }

        /* Empty Cart */
        .empty-checkout {
            text-align: center; padding: 80px 30px;
            background: white; border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
        }
        .empty-checkout .icon { font-size: 80px; margin-bottom: 20px; }
        .empty-checkout h2 { color: #2d501f; font-size: 28px; margin-bottom: 10px; }
        .empty-checkout p { color: #666; font-size: 16px; margin-bottom: 30px; }
        .empty-checkout .shop-btn {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 15px 40px; background: #305f2a; color: white;
            border: none; border-radius: 10px; font-size: 18px;
            font-weight: 600; cursor: pointer; text-decoration: none;
            transition: all 0.3s;
        }
        .empty-checkout .shop-btn:hover {
            background: #2d501f; transform: translateY(-3px);
        }

        /* Success Modal */
        .modal-overlay {
            position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.6); z-index: 10000;
            display: none; align-items: center; justify-content: center;
            padding: 20px;
        }
        .modal-overlay.show { display: flex; }
        .modal-content {
            background: white; border-radius: 20px;
            padding: 40px; max-width: 500px; width: 100%;
            text-align: center; animation: modalIn 0.4s ease;
        }
        @keyframes modalIn {
            from { opacity: 0; transform: scale(0.8) translateY(20px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }
        .modal-icon { font-size: 80px; margin-bottom: 20px; }
        .modal-title {
            font-size: 28px; font-weight: 700; color: #2d501f;
            margin-bottom: 10px;
        }
        .modal-message {
            font-size: 16px; color: #666; margin-bottom: 10px;
            line-height: 1.6;
        }
        .modal-order-numbers {
            background: #f0f8ee; border-radius: 10px;
            padding: 15px; margin: 20px 0;
        }
        .modal-order-numbers .order-num {
            font-family: monospace; font-size: 16px;
            font-weight: 700; color: #305f2a;
            padding: 5px 0;
        }
        .modal-total {
            font-size: 24px; font-weight: 700; color: #305f2a;
            margin: 15px 0;
        }
        .modal-actions {
            display: flex; gap: 15px; justify-content: center;
            margin-top: 25px; flex-wrap: wrap;
        }
        .modal-btn {
            padding: 12px 30px; border-radius: 10px; border: none;
            font-size: 16px; font-weight: 600; cursor: pointer;
            transition: all 0.3s; text-decoration: none;
            display: inline-flex; align-items: center; gap: 8px;
        }
        .modal-btn-primary {
            background: #305f2a; color: white;
        }
        .modal-btn-primary:hover { background: #2d501f; }
        .modal-btn-secondary {
            background: rgba(48,95,42,0.1); color: #305f2a;
            border: 2px solid #305f2a;
        }
        .modal-btn-secondary:hover { background: #305f2a; color: white; }

        /* Toast */
        .toast {
            position: fixed; bottom: 30px; right: 30px;
            background: #305f2a; color: white; padding: 15px 25px;
            border-radius: 10px; box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            z-index: 10001; display: none; font-weight: 600; max-width: 350px;
        }
        .toast.error { background: #c62828; }
        .toast.warning { background: #ff9800; }

        /* Footer */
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
            .checkout-layout { grid-template-columns: 1fr; }
            .order-summary { position: static; order: -1; margin-bottom: 30px; }
        }
        
        @media (max-width: 768px) {
            /* Fix Logo Bar Wrapping */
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
            .logo-right { width: 100%; justify-content: space-between; order: 2; flex-wrap: wrap; gap: 8px; }
            
            body { padding-top: 180px; }
            
            .checkout-page { padding: 0 15px; margin: 15px auto; }
            .checkout-title { font-size: 26px; }
            .form-row { grid-template-columns: 1fr; gap: 15px; }
            .payment-options { grid-template-columns: 1fr; }
            .checkout-steps { flex-direction: row; flex-wrap: wrap; gap: 10px; padding: 15px; }
            .step { width: 100%; justify-content: center; }
            .step::after { display: none; }
            .modal-content { padding: 25px; }
            .modal-actions { flex-direction: column; gap: 10px; }
            .modal-btn { width: 100%; justify-content: center; }
        }
        
        @media (max-width: 480px) {
            body { padding-top: 210px; }
            .logo-left { flex-direction: column; gap: 10px; align-items: center; }
            .nav-menu { margin-left: 0; }
            .logo-right { justify-content: center; }
            
            .checkout-steps { padding: 10px; }
            .step { padding: 8px; }
            .step-label { font-size: 13px; }
            
            .summary-item { flex-direction: column; align-items: center; text-align: center; }
            .summary-item-image { width: 80px; height: 80px; margin-bottom: 10px; }
            .summary-item-details { width: 100%; }
            .summary-item-price { width: 100%; text-align: center; margin-top: 5px; }
            
            .form-section { padding: 15px; }
            .payment-card { padding: 15px; }
            .btn-place-order { font-size: 16px; padding: 15px; }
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
            <form method="GET" action="checkout.php" class="search-box">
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

        <div class="checkout-page">
        <?php if (empty($cart_items)): ?>
            <div class="empty-checkout">
                <div class="icon">🛒</div>
                <h2>Nothing to Checkout</h2>
                <p>Your cart is empty. Add some fresh produce before checking out!</p>
                <a href="User_platform.php" class="shop-btn">🛍️ Start Shopping</a>
            </div>
        <?php else: ?>
            <h1 class="checkout-title">📦 Checkout</h1>
            <p class="checkout-subtitle">
                <?php echo $total_items; ?> item<?php echo $total_items !== 1 ? 's' : ''; ?> from 
                <?php echo count($grouped_items); ?> seller<?php echo count($grouped_items) !== 1 ? 's' : ''; ?>
            </p>

            <div class="checkout-steps">
                <div class="step completed" id="step1">
                    <div class="step-number">✓</div>
                    <span class="step-label">Cart</span>
                </div>
                <div class="step active" id="step2">
                    <div class="step-number">2</div>
                    <span class="step-label">Details & Payment</span>
                </div>
                <div class="step" id="step3">
                    <div class="step-number">3</div>
                    <span class="step-label">Confirmation</span>
                </div>
            </div>

            <div class="checkout-layout">
                <div class="checkout-form">

                    <div class="form-section">
                        <h2 class="section-title">👤 Personal Information</h2>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Full Name <span class="required">*</span></label>
                                <input type="text" id="shippingName" 
                                       value="<?php echo htmlspecialchars($user_info['full_name'] ?? ''); ?>"
                                       placeholder="Enter your full name" maxlength="100" required>
                            </div>
                            <div class="form-group">
                                <label>Phone Number <span class="required">*</span></label>
                                <input type="tel" id="shippingPhone" 
                                       value="<?php echo htmlspecialchars($user_phone); ?>"
                                       placeholder="09XX XXX XXXX" maxlength="15" required>
                                <div class="hint">We'll contact you about your order</div>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h2 class="section-title">💳 Payment Method</h2>
                        <div class="payment-options">
                            <label class="payment-card selected" id="codCard" onclick="selectPayment('cod')">
                                <input type="radio" name="payment_method" value="cod" checked>
                                <div class="check-mark">✓</div>
                                <div class="payment-icon">🚚</div>
                                <div class="payment-name">Cash on Delivery</div>
                                <div class="payment-desc">Pay when your order arrives at your doorstep</div>
                            </label>

                            <label class="payment-card" id="pickupCard" onclick="selectPayment('pickup')">
                                <input type="radio" name="payment_method" value="pickup">
                                <div class="check-mark">✓</div>
                                <div class="payment-icon">🏪</div>
                                <div class="payment-name">Pick Up</div>
                                <div class="payment-desc">Pick up your order directly from the seller</div>
                            </label>
                        </div>

                        <div class="delivery-section show" id="deliverySection">
                            <h3 style="font-size:16px;color:#2d501f;margin-bottom:15px;display:flex;align-items:center;gap:8px;">
                                🏠 Delivery Address
                            </h3>
                            <div class="form-row">
                                <div class="form-group">
                                    <label>Barangay <span class="required">*</span></label>
                                    <select id="shippingBarangay" required>
                                        <option value="" disabled selected>Select your Barangay...</option>
                                        <option value="Abilan">Abilan</option>
                                        <option value="Agong-ong">Agong-ong</option>
                                        <option value="Alubijid">Alubijid</option>
                                        <option value="Guinabsan">Guinabsan</option>
                                        <option value="Lower Olave">Lower Olave</option>
                                        <option value="Macalang">Macalang</option>
                                        <option value="Malapong">Malapong</option>
                                        <option value="Malpoc">Malpoc</option>
                                        <option value="Manapa">Manapa</option>
                                        <option value="Matabao">Matabao</option>
                                        <option value="Poblacion 1">Poblacion 1 (District 1)</option>
                                        <option value="Poblacion 2">Poblacion 2 (District 2)</option>
                                        <option value="Poblacion 3">Poblacion 3 (District 3)</option>
                                        <option value="Poblacion 4">Poblacion 4 (District 4)</option>
                                        <option value="Poblacion 5">Poblacion 5 (District 5)</option>
                                        <option value="Poblacion 6">Poblacion 6 (District 6)</option>
                                        <option value="Poblacion 7">Poblacion 7 (District 7)</option>
                                        <option value="Poblacion 8">Poblacion 8 (District 8)</option>
                                        <option value="Poblacion 9">Poblacion 9 (District 9)</option>
                                        <option value="Poblacion 10">Poblacion 10 (District 10)</option>
                                        <option value="Rizal">Rizal</option>
                                        <option value="Sacol">Sacol</option>
                                        <option value="Sangay">Sangay</option>
                                        <option value="Simbalan">Simbalan</option>
                                        <option value="Talo-ao">Talo-ao</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>City/Municipality</label>
                                    <input type="text" value="Buenavista, Agusan del Norte" disabled 
                                           style="background:#f5f5f5;color:#888;">
                                </div>
                            </div>
                            <div class="form-row full">
                                <div class="form-group">
                                    <label>District / Purok & Complete Address <span class="required">*</span></label>
                                    <textarea id="shippingAddress" 
                                              placeholder="e.g. District 1, Purok 3, House/Lot No., Landmark"
                                              maxlength="500"><?php echo htmlspecialchars($user_address); ?></textarea>
                                    <div class="hint">Include your specific District/Purok and landmarks for easier delivery</div>
                                </div>
                            </div>
                            <div class="form-row full">
                                <div class="form-group">
                                    <label>Delivery Notes (Optional)</label>
                                    <textarea id="shippingNotes" 
                                              placeholder="Special instructions for delivery (e.g., Call before delivery, Leave at gate)"
                                              maxlength="300" style="min-height:60px;"></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="pickup-section" id="pickupSection">
                            <h3 style="font-size:16px;color:#2d501f;margin-bottom:15px;display:flex;align-items:center;gap:8px;">
                                📅 Pickup Schedule
                            </h3>

                            <?php foreach ($grouped_items as $sid => $group): ?>
                            <div class="pickup-info-card">
                                <h4>📍 <?php echo htmlspecialchars($group['seller_name']); ?></h4>
                                <div class="seller-location">
                                    <span>🏪</span>
                                    <div>
                                        <p style="font-weight:600;color:#2d501f;">Pickup Location:</p>
                                        <p><?php echo htmlspecialchars($group['seller_address'] ?: 'Buenavista, Agusan del Norte'); ?></p>
                                        <?php if (!empty($group['seller_phone'])): ?>
                                            <p>📞 <?php echo htmlspecialchars($group['seller_phone']); ?></p>
                                        <?php endif; ?>
                                        <p style="font-size:12px;color:#888;margin-top:5px;">
                                            <?php echo count($group['items']); ?> item<?php echo count($group['items']) !== 1 ? 's' : ''; ?> 
                                            · ₱<?php echo number_format($group['subtotal'], 2); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Pickup Date <span class="required">*</span></label>
                                    <input type="date" id="pickupDate" 
                                           min="<?php echo $min_pickup_date; ?>" 
                                           max="<?php echo $max_pickup_date; ?>"
                                           required>
                                    <div class="hint">Select a date within 14 days</div>
                                </div>
                                <div class="form-group">
                                    <label>Pickup Time <span class="required">*</span></label>
                                    <select id="pickupTime" required>
                                        <option value="">-- Select Time --</option>
                                        <option value="7:00 AM - 8:00 AM">7:00 AM - 8:00 AM</option>
                                        <option value="8:00 AM - 9:00 AM">8:00 AM - 9:00 AM</option>
                                        <option value="9:00 AM - 10:00 AM">9:00 AM - 10:00 AM</option>
                                        <option value="10:00 AM - 11:00 AM">10:00 AM - 11:00 AM</option>
                                        <option value="11:00 AM - 12:00 PM">11:00 AM - 12:00 PM</option>
                                        <option value="1:00 PM - 2:00 PM">1:00 PM - 2:00 PM</option>
                                        <option value="2:00 PM - 3:00 PM">2:00 PM - 3:00 PM</option>
                                        <option value="3:00 PM - 4:00 PM">3:00 PM - 4:00 PM</option>
                                        <option value="4:00 PM - 5:00 PM">4:00 PM - 5:00 PM</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-row full">
                                <div class="form-group">
                                    <label>Pickup Notes (Optional)</label>
                                    <textarea id="pickupNotes" 
                                              placeholder="Any special instructions for pickup"
                                              maxlength="300" style="min-height:60px;"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h2 class="section-title">📋 Order Review</h2>
                        <?php foreach ($grouped_items as $sid => $group): ?>
                        <div class="summary-seller-group" style="margin-bottom:20px;">
                            <div style="display:flex;align-items:center;gap:8px;padding:10px 0;border-bottom:1px solid #e8f0e6;">
                                <span>👨‍🌾</span>
                                <strong style="color:#2d501f;"><?php echo htmlspecialchars($group['seller_name']); ?></strong>
                                <span style="color:#888;font-size:13px;">
                                    (<?php echo count($group['items']); ?> item<?php echo count($group['items']) !== 1 ? 's' : ''; ?>)
                                </span>
                            </div>
                            <?php foreach ($group['items'] as $item):
                                $price = floatval($item['price']);
                                $qty = intval($item['quantity']);
                                $item_total = $price * $qty;
                                $image_url = checkout_get_image($item);
                            ?>
                            <div style="display:flex;gap:12px;padding:12px 0;border-bottom:1px solid #f5f5f5;align-items:center;">
                                <div style="width:50px;height:50px;border-radius:8px;overflow:hidden;flex-shrink:0;background:#f5f5f5;">
                                    <img src="<?php echo htmlspecialchars($image_url); ?>" 
                                         alt="<?php echo htmlspecialchars($item['name']); ?>"
                                         style="width:100%;height:100%;object-fit:cover;"
                                         onerror="this.parentNode.innerHTML='<div style=\'display:flex;align-items:center;justify-content:center;height:100%;font-size:24px;\'>🌾</div>'">
                                </div>
                                <div style="flex:1;min-width:0;">
                                    <div style="font-weight:600;color:#333;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                        <?php echo htmlspecialchars($item['name']); ?>
                                    </div>
                                    <div style="font-size:13px;color:#888;">
                                        ₱<?php echo number_format($price, 2); ?> × <?php echo $qty; ?> <?php echo htmlspecialchars($item['unit'] ?? 'kg'); ?>
                                    </div>
                                </div>
                                <div style="font-weight:700;color:#305f2a;white-space:nowrap;">
                                    ₱<?php echo number_format($item_total, 2); ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <div style="text-align:right;padding:10px 0;font-weight:600;color:#2d501f;">
                                Seller Subtotal: ₱<?php echo number_format($group['subtotal'], 2); ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="order-summary" id="orderSummary">
                    <h2 class="summary-title">📋 Order Summary</h2>

                    <div class="summary-items">
                        <?php foreach ($cart_items as $item):
                            $price = floatval($item['price']);
                            $qty = intval($item['quantity']);
                            $item_total = $price * $qty;
                            $image_url = checkout_get_image($item);
                        ?>
                        <div class="summary-item">
                            <div class="summary-item-image">
                                <img src="<?php echo htmlspecialchars($image_url); ?>" 
                                     alt="<?php echo htmlspecialchars($item['name']); ?>"
                                     onerror="this.parentNode.innerHTML='<div style=\'display:flex;align-items:center;justify-content:center;height:100%;font-size:20px;\'>🌾</div>'">
                            </div>
                            <div class="summary-item-details">
                                <div class="summary-item-name"><?php echo htmlspecialchars($item['name']); ?></div>
                                <div class="summary-item-qty">
                                    <?php echo $qty; ?> × ₱<?php echo number_format($price, 2); ?>
                                </div>
                            </div>
                            <div class="summary-item-price">₱<?php echo number_format($item_total, 2); ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                                        <div style="border-top:2px solid #e8f0e6;padding-top:15px;">
                        <div class="summary-row">
                            <span>Subtotal (<?php echo $total_items; ?> items)</span>
                            <span>₱<?php echo number_format($subtotal, 2); ?></span>
                        </div>
                        <div class="summary-row">
                            <span>Shipping Fee</span>
                            <span class="free" id="shippingFeeDisplay">Free</span>
                        </div>
                        <div class="summary-row total">
                            <span>Total</span>
                            <span id="grandTotalDisplay">₱<?php echo number_format($grand_total, 2); ?></span>
                        </div>
                    </div>

                    <div class="payment-method-display" id="paymentMethodDisplay">
                        🚚 Cash on Delivery
                    </div>

                    <button class="btn-place-order" id="placeOrderBtn" onclick="placeOrder()">
                        ✓ Place Order — ₱<?php echo number_format($grand_total, 2); ?>
                    </button>

                    <div class="secure-badge">
                        🔒 Secure Checkout · Your data is protected
                    </div>

                    <div class="order-note">
                        <span>💡</span>
                        <span>By placing your order, you agree to AgriLink's terms and conditions. 
                              Sellers will be notified immediately.</span>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="modal-overlay" id="successModal">
        <div class="modal-content">
            <div class="modal-icon">🎉</div>
            <h2 class="modal-title">Order Placed Successfully!</h2>
            <p class="modal-message" id="modalMessage">
                Your order has been placed and the seller has been notified.
            </p>
            <div class="modal-order-numbers" id="modalOrderNumbers"></div>
            <div class="modal-total" id="modalTotal"></div>
            <p class="modal-message" id="modalPaymentInfo"></p>
            <div class="modal-actions">
                <a href="MyOrder.php" class="modal-btn modal-btn-primary">📋 View My Orders</a>
                <a href="User_platform.php" class="modal-btn modal-btn-secondary">🛍️ Continue Shopping</a>
            </div>
        </div>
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
        // FORMAT PRICE
        // =============================================
        function formatPrice(num) {
            return '₱' + parseFloat(num).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        }

        // =============================================
        // CURRENT PAYMENT METHOD
        // =============================================
        let currentPayment = 'cod';

        // =============================================
        // SELECT PAYMENT METHOD
        // =============================================
        function selectPayment(method) {
            currentPayment = method;

            // Update card styles
            document.getElementById('codCard').classList.remove('selected');
            document.getElementById('pickupCard').classList.remove('selected');

            if (method === 'cod') {
                document.getElementById('codCard').classList.add('selected');
                document.getElementById('codCard').querySelector('input').checked = true;
            } else {
                document.getElementById('pickupCard').classList.add('selected');
                document.getElementById('pickupCard').querySelector('input').checked = true;
            }

            // Show/hide sections
            const deliverySection = document.getElementById('deliverySection');
            const pickupSection = document.getElementById('pickupSection');

            if (method === 'cod') {
                deliverySection.classList.add('show');
                pickupSection.classList.remove('show');
            } else {
                deliverySection.classList.remove('show');
                pickupSection.classList.add('show');
            }

            // Update payment display in summary
            const paymentDisplay = document.getElementById('paymentMethodDisplay');
            if (paymentDisplay) {
                if (method === 'cod') {
                    paymentDisplay.innerHTML = '🚚 Cash on Delivery';
                } else {
                    paymentDisplay.innerHTML = '🏪 Pick Up from Seller';
                }
            }

            // Update shipping fee display
            const shippingDisplay = document.getElementById('shippingFeeDisplay');
            if (shippingDisplay) {
                shippingDisplay.textContent = 'Free';
                shippingDisplay.className = 'free';
            }

            // Clear validation errors
            clearErrors();
        }

        // =============================================
        // CLEAR VALIDATION ERRORS
        // =============================================
        function clearErrors() {
            document.querySelectorAll('.error').forEach(el => {
                el.classList.remove('error');
            });
        }

        // =============================================
        // VALIDATE FORM
        // =============================================
        function validateForm() {
            clearErrors();
            let isValid = true;
            let firstError = null;

            // Required: Name
            const name = document.getElementById('shippingName');
            if (!name.value.trim()) {
                name.classList.add('error');
                isValid = false;
                if (!firstError) firstError = name;
            }

            // Required: Phone
            const phone = document.getElementById('shippingPhone');
            const phoneClean = phone.value.replace(/[^0-9+]/g, '');
            if (!phoneClean || phoneClean.length < 10) {
                phone.classList.add('error');
                isValid = false;
                if (!firstError) firstError = phone;
            }

            // COD specific validation
            if (currentPayment === 'cod') {
                const barangay = document.getElementById('shippingBarangay');
                if (!barangay.value) {
                    barangay.classList.add('error');
                    isValid = false;
                    if (!firstError) firstError = barangay;
                }

                const address = document.getElementById('shippingAddress');
                if (!address.value.trim()) {
                    address.classList.add('error');
                    isValid = false;
                    if (!firstError) firstError = address;
                }
            }

            // Pickup specific validation
            if (currentPayment === 'pickup') {
                const pickupDate = document.getElementById('pickupDate');
                if (!pickupDate.value) {
                    pickupDate.classList.add('error');
                    isValid = false;
                    if (!firstError) firstError = pickupDate;
                } else {
                    // Check if date is valid (today or future)
                    const selected = new Date(pickupDate.value);
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);
                    if (selected < today) {
                        pickupDate.classList.add('error');
                        isValid = false;
                        if (!firstError) firstError = pickupDate;
                        showToast('⚠️ Pickup date must be today or later', 'warning');
                    }
                }

                const pickupTime = document.getElementById('pickupTime');
                if (!pickupTime.value) {
                    pickupTime.classList.add('error');
                    isValid = false;
                    if (!firstError) firstError = pickupTime;
                }
            }

            // Scroll to first error
            if (firstError) {
                firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                firstError.focus();
            }

            return isValid;
        }

        // =============================================
        // PLACE ORDER
        // =============================================
        async function placeOrder() {
            // Validate form
            if (!validateForm()) {
                showToast('⚠️ Please fill in all required fields', 'warning');
                return;
            }

            // Confirm order
            const totalText = document.getElementById('grandTotalDisplay')?.textContent || '';
            const paymentText = currentPayment === 'cod' ? 'Cash on Delivery' : 'Pick Up';

            if (!confirm(
                'Confirm your order?\n\n' +
                'Payment: ' + paymentText + '\n' +
                'Total: ' + totalText + '\n\n' +
                'Click OK to place your order.'
            )) {
                return;
            }

            // Disable button
            const btn = document.getElementById('placeOrderBtn');
            btn.disabled = true;
            btn.innerHTML = '⏳ Placing Order...';

            try {
                // Build form data
                const formData = new FormData();
                formData.append('action', 'place_order');
                formData.append('payment_method', currentPayment);
                formData.append('shipping_name', document.getElementById('shippingName').value.trim());
                formData.append('shipping_phone', document.getElementById('shippingPhone').value.trim());

                if (currentPayment === 'cod') {
                    formData.append('shipping_barangay', document.getElementById('shippingBarangay').value);
                    formData.append('shipping_address', document.getElementById('shippingAddress').value.trim());
                    formData.append('shipping_notes', document.getElementById('shippingNotes').value.trim());
                } else {
                    formData.append('pickup_date', document.getElementById('pickupDate').value);
                    formData.append('pickup_time', document.getElementById('pickupTime').value);
                    formData.append('shipping_notes', document.getElementById('pickupNotes')?.value.trim() || '');
                }

                console.log('Placing order...', currentPayment);

                const response = await fetch('checkout.php', {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error('Server error: HTTP ' + response.status);
                }

                const rawText = await response.text();
                console.log('Order response:', rawText.substring(0, 500));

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

                console.log('Order result:', data);

                if (data.success) {
                    // Update step progress
                    document.getElementById('step2').classList.remove('active');
                    document.getElementById('step2').classList.add('completed');
                    document.getElementById('step2').querySelector('.step-number').textContent = '✓';
                    document.getElementById('step3').classList.add('active');

                    // Show success modal
                    showSuccessModal(data);

                    // Update cart badge
                    const cartCountEl = document.getElementById('cartCount');
                    if (cartCountEl) {
                        cartCountEl.textContent = '0';
                        cartCountEl.style.display = 'none';
                    }

                } else {
                    showToast('❌ ' + (data.message || 'Failed to place order'), 'error');
                    btn.disabled = false;
                    btn.innerHTML = '✓ Place Order — ' + totalText;
                }

            } catch (error) {
                console.error('Place order error:', error);
                showToast('❌ ' + error.message, 'error');
                btn.disabled = false;
                btn.innerHTML = '✓ Place Order — ' + totalText;
            }
        }

        // =============================================
        // SHOW SUCCESS MODAL
        // =============================================
        function showSuccessModal(data) {
            const modal = document.getElementById('successModal');
            const orderNumbers = data.order_numbers || [];
            const totalAmount = data.total_amount || 0;
            const orderCount = data.order_count || 1;

            // Set message
            const messageEl = document.getElementById('modalMessage');
            if (orderCount > 1) {
                messageEl.textContent = orderCount + ' orders have been placed with different sellers. Each seller has been notified.';
            } else {
                messageEl.textContent = 'Your order has been placed and the seller has been notified.';
            }

            // Set order numbers
            const numbersEl = document.getElementById('modalOrderNumbers');
            numbersEl.innerHTML = '<p style="font-size:13px;color:#888;margin-bottom:8px;">Order Number' + (orderCount > 1 ? 's' : '') + ':</p>';
            orderNumbers.forEach(num => {
                numbersEl.innerHTML += '<div class="order-num">' + num + '</div>';
            });

            // Set total
            const totalEl = document.getElementById('modalTotal');
            totalEl.textContent = 'Total: '            + formatPrice(totalAmount);

            // Set payment info
            const paymentInfoEl = document.getElementById('modalPaymentInfo');
            if (currentPayment === 'cod') {
                paymentInfoEl.innerHTML = '🚚 <strong>Cash on Delivery</strong> — Please prepare the exact amount. Our rider will collect payment upon delivery.';
            } else {
                const pickupDate = document.getElementById('pickupDate')?.value || '';
                const pickupTime = document.getElementById('pickupTime')?.value || '';
                let dateFormatted = pickupDate;
                try {
                    const d = new Date(pickupDate + 'T00:00:00');
                    dateFormatted = d.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
                } catch (e) {}
                paymentInfoEl.innerHTML = '🏪 <strong>Pick Up</strong> — Please pick up your order on <strong>' + dateFormatted + '</strong> at <strong>' + pickupTime + '</strong>. Bring your order number for verification.';
            }

            // Show modal
            modal.classList.add('show');

            // Prevent body scroll
            document.body.style.overflow = 'hidden';
        }

        // Close modal on overlay click
        document.getElementById('successModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                // Don't close on overlay click - force user to use buttons
                showToast('📋 Please use the buttons to continue', 'warning');
            }
        });

        // =============================================
        // PHONE NUMBER FORMATTING
        // =============================================
        function formatPhoneNumber(input) {
            let value = input.value.replace(/[^0-9+]/g, '');
            
            // Auto-add +63 prefix if starts with 09
            if (value.startsWith('09') && value.length <= 11) {
                // Keep as is - Philippine mobile format
            } else if (value.startsWith('+63')) {
                // International format - keep
            } else if (value.startsWith('63')) {
                value = '+' + value;
            }
            
            input.value = value;
        }

        // =============================================
        // PAGE INITIALIZATION
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            console.log('[Checkout] Page loaded');
            console.log('[Checkout] Items:', <?php echo $total_items; ?>);
            console.log('[Checkout] Total:', '₱<?php echo number_format($grand_total, 2); ?>');

            // Phone number formatting
            const phoneInput = document.getElementById('shippingPhone');
            if (phoneInput) {
                phoneInput.addEventListener('input', function() {
                    formatPhoneNumber(this);
                });

                phoneInput.addEventListener('keypress', function(e) {
                    if (!/[0-9+\-\s]/.test(e.key) && e.key !== 'Backspace' && e.key !== 'Delete' && e.key !== 'Tab') {
                        e.preventDefault();
                    }
                });
            }

            // Remove error class on input
            document.querySelectorAll('input, select, textarea').forEach(el => {
                el.addEventListener('input', function() {
                    this.classList.remove('error');
                });
                el.addEventListener('change', function() {
                    this.classList.remove('error');
                });
            });

            // Set default pickup date to tomorrow
            const pickupDateInput = document.getElementById('pickupDate');
            if (pickupDateInput && !pickupDateInput.value) {
                const tomorrow = new Date();
                tomorrow.setDate(tomorrow.getDate() + 1);
                const year = tomorrow.getFullYear();
                const month = String(tomorrow.getMonth() + 1).padStart(2, '0');
                const day = String(tomorrow.getDate()).padStart(2, '0');
                pickupDateInput.value = year + '-' + month + '-' + day;
            }

            // Animate form sections on load
            const sections = document.querySelectorAll('.form-section');
            sections.forEach((section, index) => {
                section.style.opacity = '0';
                section.style.transform = 'translateY(20px)';
                section.style.transition = 'all 0.4s ease ' + (index * 0.15) + 's';

                setTimeout(() => {
                    section.style.opacity = '1';
                    section.style.transform = 'translateY(0)';
                }, 100);
            });

            // Animate summary
            const summary = document.getElementById('orderSummary');
            if (summary) {
                summary.style.opacity = '0';
                summary.style.transform = 'translateY(20px)';
                summary.style.transition = 'all 0.4s ease 0.3s';
                setTimeout(() => {
                    summary.style.opacity = '1';
                    summary.style.transform = 'translateY(0)';
                }, 100);
            }

            // Auto-fill name if empty
            const nameInput = document.getElementById('shippingName');
            if (nameInput && !nameInput.value.trim()) {
                nameInput.focus();
            }

            // Warn before leaving page
            let orderPlaced = false;
            window.addEventListener('beforeunload', function(e) {
                if (!orderPlaced && <?php echo $total_items; ?> > 0) {
                    e.preventDefault();
                    e.returnValue = 'You have items ready for checkout. Are you sure you want to leave?';
                    return e.returnValue;
                }
            });

            // Set orderPlaced flag when order succeeds
            const originalPlaceOrder = window.placeOrder;
            // Flag will be set in success modal
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Ctrl+Enter = Place order
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                const btn = document.getElementById('placeOrderBtn');
                if (btn && !btn.disabled) {
                    placeOrder();
                }
            }

            // Escape = Go back to cart
            if (e.key === 'Escape') {
                const modal = document.getElementById('successModal');
                if (!modal.classList.contains('show')) {
                    if (confirm('Go back to cart?')) {
                        window.location.href = 'cart.php';
                    }
                }
            }

            // Ctrl+Shift+H = Go home
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'H') {
                e.preventDefault();
                window.location.href = 'User_platform.php';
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