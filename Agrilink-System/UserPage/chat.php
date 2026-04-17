<?php
// =============================================
// AGRILINK - CHAT SYSTEM
// File: /UserPage/chat.php
// Buyer ↔ Seller Real-Time Messaging
// =============================================

session_start();
require_once '../Config/database.php';
require_once '../Config/helpers.php';

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role'])) {
    header('Location: ../Auth/index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];

// =============================================
// AUTO-CREATE CHAT TABLES IF NOT EXIST
// =============================================
if (!function_exists('chat_create_tables')) {
    function chat_create_tables() {
        // Conversations table
        try {
            db_execute("CREATE TABLE IF NOT EXISTS conversations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                buyer_id INT NOT NULL,
                seller_id INT NOT NULL,
                last_message TEXT DEFAULT NULL,
                last_message_at DATETIME DEFAULT NULL,
                buyer_unread INT DEFAULT 0,
                seller_unread INT DEFAULT 0,
                status ENUM('active','archived','blocked') DEFAULT 'active',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_pair (buyer_id, seller_id),
                INDEX idx_buyer (buyer_id),
                INDEX idx_seller (seller_id),
                INDEX idx_last_msg (last_message_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", []);
        } catch (Exception $e) {}

        // Messages table
        try {
            db_execute("CREATE TABLE IF NOT EXISTS messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                conversation_id INT NOT NULL,
                sender_id INT NOT NULL,
                receiver_id INT NOT NULL,
                message TEXT NOT NULL,
                message_type ENUM('text','image','product','system') DEFAULT 'text',
                product_id INT DEFAULT NULL,
                is_read TINYINT(1) DEFAULT 0,
                read_at DATETIME DEFAULT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_conversation (conversation_id),
                INDEX idx_sender (sender_id),
                INDEX idx_receiver (receiver_id),
                INDEX idx_created (created_at),
                INDEX idx_unread (receiver_id, is_read)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4", []);
        } catch (Exception $e) {}
    }
}

// Create tables on first load
chat_create_tables();

// =============================================
// HELPER FUNCTIONS
// =============================================

// Get user info
if (!function_exists('chat_get_user')) {
    function chat_get_user($user_id) {
        return db_select_one("SELECT * FROM users WHERE id = ?", [$user_id]);
    }
}

// Get cart count
if (!function_exists('chat_get_cart_count')) {
    function chat_get_cart_count($user_id) {
        $tables = [
            ['table' => 'cart_items', 'col' => 'user_id'],
            ['table' => 'cart', 'col' => 'buyer_id'],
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

// Get or create conversation
if (!function_exists('chat_get_or_create_conversation')) {
    function chat_get_or_create_conversation($buyer_id, $seller_id) {
        // Check existing
        try {
            $conv = db_select_one(
                "SELECT * FROM conversations WHERE buyer_id = ? AND seller_id = ?",
                [$buyer_id, $seller_id]
            );
            if ($conv) return $conv;
        } catch (Exception $e) {}

        // Create new
        try {
            db_execute(
                "INSERT INTO conversations (buyer_id, seller_id, created_at) VALUES (?, ?, NOW())",
                [$buyer_id, $seller_id]
            );
            return db_select_one(
                "SELECT * FROM conversations WHERE buyer_id = ? AND seller_id = ?",
                [$buyer_id, $seller_id]
            );
        } catch (Exception $e) {
            return null;
        }
    }
}

// Get all conversations for user
if (!function_exists('chat_get_conversations')) {
    function chat_get_conversations($user_id, $role) {
        $col = ($role === 'buyer') ? 'buyer_id' : 'seller_id';
        $other_col = ($role === 'buyer') ? 'seller_id' : 'buyer_id';
        $unread_col = ($role === 'buyer') ? 'buyer_unread' : 'seller_unread';

        try {
            $sql = "SELECT c.*, 
                        u.full_name as other_name,
                        u.email as other_email,
                        u.phone as other_phone,
                        c.$unread_col as unread_count
                    FROM conversations c
                    JOIN users u ON u.id = c.$other_col
                    WHERE c.$col = ?
                    ORDER BY c.last_message_at DESC, c.created_at DESC";
            $result = db_select($sql, [$user_id]);
            return $result ?: [];
        } catch (Exception $e) {
            return [];
        }
    }
}

// Get messages for conversation
if (!function_exists('chat_get_messages')) {
    function chat_get_messages($conversation_id, $limit = 50, $before_id = null) {
        try {
            $where_before = '';
            $params = [$conversation_id];

            if ($before_id) {
                $where_before = " AND m.id < ?";
                $params[] = $before_id;
            }

            $params[] = $limit;

            $sql = "SELECT m.*, 
                        u.full_name as sender_name
                    FROM messages m
                    JOIN users u ON u.id = m.sender_id
                    WHERE m.conversation_id = ? $where_before
                    ORDER BY m.created_at DESC
                    LIMIT ?";
            $result = db_select($sql, $params);
            return $result ? array_reverse($result) : [];
        } catch (Exception $e) {
            return [];
        }
    }
}

// Send message
if (!function_exists('chat_send_message')) {
    function chat_send_message($conversation_id, $sender_id, $receiver_id, $message, $type = 'text') {
        if (empty(trim($message)) && $type === 'text') {
            return ['success' => false, 'message' => 'Message cannot be empty.'];
        }

        try {
            db_execute(
                "INSERT INTO messages (conversation_id, sender_id, receiver_id, message, message_type, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())",
                [$conversation_id, $sender_id, $receiver_id, trim($message), $type]
            );

            // Get the inserted message ID
            $msg = db_select_one(
                "SELECT id, created_at FROM messages WHERE conversation_id = ? AND sender_id = ? ORDER BY id DESC LIMIT 1",
                [$conversation_id, $sender_id]
            );

            // Determine which unread counter to increment
            $conv = db_select_one("SELECT buyer_id, seller_id FROM conversations WHERE id = ?", [$conversation_id]);
            if ($conv) {
                $unread_col = ($receiver_id == $conv['buyer_id']) ? 'buyer_unread' : 'seller_unread';

                // Update conversation
                db_execute(
                    "UPDATE conversations SET 
                        last_message = ?, 
                        last_message_at = NOW(),
                        $unread_col = $unread_col + 1,
                        updated_at = NOW()
                     WHERE id = ?",
                    [substr(trim($message), 0, 200), $conversation_id]
                );
            }

            return [
                'success' => true,
                'message_id' => $msg['id'] ?? 0,
                'created_at' => $msg['created_at'] ?? date('Y-m-d H:i:s')
            ];
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Failed to send message.'];
        }
    }
}

// Mark messages as read
if (!function_exists('chat_mark_read')) {
    function chat_mark_read($conversation_id, $user_id, $role) {
        try {
            // Mark all messages sent TO this user as read
            db_execute(
                "UPDATE messages SET is_read = 1, read_at = NOW() 
                 WHERE conversation_id = ? AND receiver_id = ? AND is_read = 0",
                [$conversation_id, $user_id]
            );

            // Reset unread counter
            $unread_col = ($role === 'buyer') ? 'buyer_unread' : 'seller_unread';
            db_execute(
                "UPDATE conversations SET $unread_col = 0 WHERE id = ?",
                [$conversation_id]
            );

            return ['success' => true];
        } catch (Exception $e) {
            return ['success' => false];
        }
    }
}

// Get total unread count
if (!function_exists('chat_get_total_unread')) {
    function chat_get_total_unread($user_id, $role) {
        $col = ($role === 'buyer') ? 'buyer_id' : 'seller_id';
        $unread_col = ($role === 'buyer') ? 'buyer_unread' : 'seller_unread';

        try {
            $result = db_select_one(
                "SELECT COALESCE(SUM($unread_col), 0) as total FROM conversations WHERE $col = ?",
                [$user_id]
            );
            return intval($result['total'] ?? 0);
        } catch (Exception $e) {
            return 0;
        }
    }
}

// Get sellers list (for buyer to start new chat)
if (!function_exists('chat_get_sellers')) {
    function chat_get_sellers($buyer_id) {
        try {
            $sql = "SELECT DISTINCT u.id, u.full_name, u.email, u.phone
                    FROM users u
                    WHERE u.role = 'seller' AND u.id != ?
                    ORDER BY u.full_name ASC";
            $result = db_select($sql, [$buyer_id]);
            return $result ?: [];
        } catch (Exception $e) {
            return [];
        }
    }
}

// Get buyers list (for seller)
if (!function_exists('chat_get_buyers')) {
    function chat_get_buyers($seller_id) {
        try {
            $sql = "SELECT DISTINCT u.id, u.full_name, u.email, u.phone
                    FROM users u
                    WHERE u.role = 'buyer' AND u.id != ?
                    ORDER BY u.full_name ASC";
            $result = db_select($sql, [$seller_id]);
            return $result ?: [];
        } catch (Exception $e) {
            return [];
        }
    }
}

// Check for new messages (polling)
if (!function_exists('chat_check_new')) {
    function chat_check_new($conversation_id, $last_message_id) {
        try {
            $sql = "SELECT m.*, u.full_name as sender_name
                    FROM messages m
                    JOIN users u ON u.id = m.sender_id
                    WHERE m.conversation_id = ? AND m.id > ?
                    ORDER BY m.created_at ASC";
            $result = db_select($sql, [$conversation_id, $last_message_id]);
            return $result ?: [];
        } catch (Exception $e) {
            return [];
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
        case 'get_conversations':
            $conversations = chat_get_conversations($user_id, $user_role);
            $response['success'] = true;
            $response['conversations'] = $conversations;
            $response['total_unread'] = chat_get_total_unread($user_id, $user_role);
            break;

        case 'get_messages':
            $conv_id = intval($_POST['conversation_id'] ?? 0);
            $before_id = !empty($_POST['before_id']) ? intval($_POST['before_id']) : null;
            if ($conv_id > 0) {
                $messages = chat_get_messages($conv_id, 50, $before_id);
                chat_mark_read($conv_id, $user_id, $user_role);
                $response['success'] = true;
                $response['messages'] = $messages;
            }
            break;

        case 'send_message':
            $conv_id = intval($_POST['conversation_id'] ?? 0);
            $receiver_id = intval($_POST['receiver_id'] ?? 0);
            $message = $_POST['message'] ?? '';
            $type = $_POST['message_type'] ?? 'text';
            $product_id = !empty($_POST['product_id']) ? intval($_POST['product_id']) : null;

            if ($conv_id > 0 && $receiver_id > 0) {
                $response = chat_send_message($conv_id, $user_id, $receiver_id, $message, $type);
            } else {
                $response['message'] = 'Invalid conversation.';
            }
            break;

        case 'start_conversation':
            $other_id = intval($_POST['other_user_id'] ?? 0);
            if ($other_id > 0) {
                $buyer_id = ($user_role === 'buyer') ? $user_id : $other_id;
                $seller_id = ($user_role === 'seller') ? $user_id : $other_id;

                $conv = chat_get_or_create_conversation($buyer_id, $seller_id);
                if ($conv) {
                    $response['success'] = true;
                    $response['conversation'] = $conv;
                } else {
                    $response['message'] = 'Failed to create conversation.';
                }
            }
            break;

        case 'check_new_messages':
            $conv_id = intval($_POST['conversation_id'] ?? 0);
            $last_id = intval($_POST['last_message_id'] ?? 0);
            if ($conv_id > 0) {
                $new_messages = chat_check_new($conv_id, $last_id);
                if (!empty($new_messages)) {
                    chat_mark_read($conv_id, $user_id, $user_role);
                }
                $response['success'] = true;
                $response['messages'] = $new_messages;
                $response['total_unread'] = chat_get_total_unread($user_id, $user_role);
            }
            break;

        case 'mark_read':
            $conv_id = intval($_POST['conversation_id'] ?? 0);
            if ($conv_id > 0) {
                $response = chat_mark_read($conv_id, $user_id, $user_role);
            }
            break;

        case 'get_sellers_list':
            if ($user_role === 'buyer') {
                $sellers = chat_get_sellers($user_id);
                $response['success'] = true;
                $response['users'] = $sellers;
            } else {
                $buyers = chat_get_buyers($user_id);
                $response['success'] = true;
                $response['users'] = $buyers;
            }
            break;

        case 'search_users':
            $query = trim($_POST['query'] ?? '');
            if (strlen($query) >= 2) {
                $target_role = ($user_role === 'buyer') ? 'seller' : 'buyer';
                try {
                    $sql = "SELECT id, full_name, email FROM users 
                            WHERE role = ? AND id != ? AND (full_name LIKE ? OR email LIKE ?)
                            ORDER BY full_name ASC LIMIT 20";
                    $search = '%' . $query . '%';
                    $result = db_select($sql, [$target_role, $user_id, $search, $search]);
                    $response['success'] = true;
                    $response['users'] = $result ?: [];
                } catch (Exception $e) {
                    $response['users'] = [];
                }
            }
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
$user_info = chat_get_user($user_id);
$conversations = chat_get_conversations($user_id, $user_role);
$total_unread = chat_get_total_unread($user_id, $user_role);
$cart_count = chat_get_cart_count($user_id);

// Display name
$display_name = 'Customer';
$full_name = '';
if ($user_info) {
    $full_name = $user_info['full_name'] ?? '';
    if (!empty($full_name)) {
        $name_parts = explode(' ', $full_name);
        $display_name = $name_parts[0];
    }
}

// Get initials
$initials = 'U';
if (!empty($full_name)) {
    $parts = explode(' ', $full_name);
    $initials = strtoupper(substr($parts[0], 0, 1));
    if (isset($parts[1])) $initials .= strtoupper(substr($parts[1], 0, 1));
}

// Check if opening specific conversation
$open_seller_id = intval($_GET['seller'] ?? 0);
$open_conv_id = intval($_GET['conversation'] ?? 0);

// Pre-load conversation if seller ID provided
$preloaded_conv = null;
$preloaded_messages = [];
if ($open_seller_id > 0 && $user_role === 'buyer') {
    $preloaded_conv = chat_get_or_create_conversation($user_id, $open_seller_id);
    if ($preloaded_conv) {
        $preloaded_messages = chat_get_messages(intval($preloaded_conv['id']));
        chat_mark_read(intval($preloaded_conv['id']), $user_id, $user_role);
    }
} elseif ($open_conv_id > 0) {
    $preloaded_conv = db_select_one("SELECT * FROM conversations WHERE id = ?", [$open_conv_id]);
    if ($preloaded_conv) {
        $preloaded_messages = chat_get_messages($open_conv_id);
        chat_mark_read($open_conv_id, $user_id, $user_role);
    }
}

// Back URL based on role
$back_url = ($user_role === 'buyer') ? 'User_platform.php' : '../SellerPages/seller_dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Messages</title>
    <style>
        * {
            margin: 0; padding: 0; box-sizing: border-box;
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }
        body {
            height: 100vh; background: #f0f2f5; color: #333;
            display: flex; flex-direction: column; overflow: hidden; padding-top: 70px;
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
        .search-box input { flex: 1; border: none; padding: 10px; font-size: 15px; outline: none; background: transparent; }
        .search-btn { background: none; border: none; cursor: pointer; font-size: 18px; color: #8AA24A; }
        
        /* Logo Right - Icons */
        .logo-right { display: flex; align-items: center; gap: 20px; flex: 0 0 auto; }
        .action-icon {
            position: relative; cursor: pointer; font-size: 24px;
            color: white; padding: 8px; border-radius: 50%;
            transition: all 0.3s; text-decoration: none; display: inline-flex; align-items: center;
        }
        .action-icon:hover { opacity: 0.8; transform: translateY(-2px); }
        .cart-count, .badge-count {
            position: absolute; top: -5px; right: -5px;
            background: #FF5722; color: white; font-size: 12px;
            font-weight: 600; width: 20px; height: 20px;
            border-radius: 50%; display: flex;
            align-items: center; justify-content: center;
        }
        .logout-btn {
            background: transparent; color: white; border: 1px solid white;
            padding: 6px 12px; border-radius: 20px; font-size: 14px;
            font-weight: 600; cursor: pointer; transition: all 0.3s ease;
            display: flex; align-items: center; gap: 6px;
        }
        .logout-btn:hover { background: white; color: #8AA24A; border-color: white; }

        /* Top Nav */
        .top-nav { display: none; }

        /* Chat Container */
        .chat-container {
            display: flex; flex: 1; overflow: hidden; position: relative;
        }

        /* Sidebar - Conversations List */
        .chat-sidebar {
            width: 340px; background: white; border-right: 2px solid #e2e8f0;
            display: flex; flex-direction: column; flex-shrink: 0; z-index: 10;
            transition: transform 0.3s ease;
        }
        .sidebar-header {
            padding: 15px; border-bottom: 1px solid #e8f0e6;
            display: flex; align-items: center; justify-content: space-between;
        }
        .sidebar-title { color: #2d501f; font-size: 18px; font-weight: 700; }
        .new-chat-btn {
            background: #305f2a; color: white; border: none;
            width: 44px; height: 44px; border-radius: 50%; /* Enlarged for touch */
            font-size: 22px; cursor: pointer; transition: all 0.3s;
            display: flex; align-items: center; justify-content: center;
        }
        .new-chat-btn:hover { background: #2d501f; transform: scale(1.1); }

        /* Search */
        .sidebar-search { padding: 10px 15px; border-bottom: 1px solid #f0f0f0; }
        .search-input {
            width: 100%; padding: 12px 15px; border: 2px solid #e0e0e0;
            border-radius: 20px; font-size: 15px; transition: border-color 0.3s;
            background: #f8faf7;
        }
        .search-input:focus { outline: none; border-color: #305f2a; background: white; }

        /* Conversation List */
        .conversation-list { flex: 1; overflow-y: auto; padding: 5px 0; }
        .conversation-item {
            display: flex; align-items: center; gap: 12px;
            padding: 15px; cursor: pointer; transition: all 0.2s;
            border-bottom: 1px solid #f5f5f5; position: relative;
        }
        .conversation-item:hover { background: #f8faf7; }
        .conversation-item.active { background: #e8f5e9; border-left: 4px solid #305f2a; }
        .conv-avatar {
            width: 50px; height: 50px; border-radius: 50%;
            background: #305f2a; color: white; display: flex;
            align-items: center; justify-content: center;
            font-size: 18px; font-weight: 700; flex-shrink: 0;
        }
        .conv-info { flex: 1; min-width: 0; }
        .conv-name {
            font-weight: 600; color: #333; font-size: 16px; /* Increased font */
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .conv-last-msg {
            color: #888; font-size: 14px; margin-top: 2px;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .conv-meta { text-align: right; flex-shrink: 0; }
        .conv-time { color: #aaa; font-size: 13px; }
        .conv-unread {
            background: #305f2a; color: white; font-size: 12px;
            font-weight: 700; min-width: 22px; height: 22px;
            border-radius: 11px; display: flex;
            align-items: center; justify-content: center;
            margin-top: 5px; margin-left: auto; padding: 0 5px;
        }
        .no-conversations { text-align: center; padding: 40px 20px; color: #888; }
        .no-conversations .icon { font-size: 48px; margin-bottom: 10px; }

        /* Chat Main Area */
        .chat-main { flex: 1; display: flex; flex-direction: column; background: #e8ede5; }

        /* Chat Header */
        .chat-header {
            padding: 12px 20px; background: white;
            border-bottom: 2px solid #e2e8f0;
            display: flex; align-items: center; gap: 12px;
            flex-shrink: 0;
        }
        .chat-header-avatar {
            width: 46px; height: 46px; border-radius: 50%;
            background: #305f2a; color: white; display: flex;
            align-items: center; justify-content: center;
            font-size: 18px; font-weight: 700;
        }
        .chat-header-info { flex: 1; }
        .chat-header-name { font-weight: 700; color: #2d501f; font-size: 18px; }
        .chat-header-status { color: #888; font-size: 14px; }
        .chat-header-substatus { color: #666; font-size: 13px; margin-top: 2px; }
        .chat-header-actions { display: flex; gap: 8px; }
        
        /* Messages Area */
        .messages-area {
            flex: 1; overflow-y: auto; padding: 20px;
            display: flex; flex-direction: column; gap: 12px;
        }

        /* Message Bubbles */
        .message-row {
            display: flex; flex-direction: column; max-width: 80%; animation: msgFade 0.3s ease;
        }
        @keyframes msgFade {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .message-row.sent { align-self: flex-end !important; align-items: flex-end !important; }
        .message-row.received { align-self: flex-start !important; align-items: flex-start !important; }
        
        .message-bubble {
            padding: 12px 16px; border-radius: 18px;
            font-size: 16px; /* Increased base font size */
            line-height: 1.5; word-wrap: break-word; position: relative;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1); max-width: 100%;
        }
        .message-row.sent .message-bubble, .message-row.seller .message-bubble {
            background: #305f2a !important; color: white !important;
            border-bottom-right-radius: 5px !important;
        }
        .message-row.received .message-bubble, .message-row.customer .message-bubble {
            background: #fff !important; color: #333 !important;
            border-bottom-left-radius: 5px !important;
        }
        
        .message-time { font-size: 12px; margin-top: 4px; padding: 0 4px; color: #666; }
        .message-read { font-size: 11px; margin-left: 4px; }

        /* Product Message */
        .product-message {
            background: white; border-radius: 12px; padding: 12px;
            border: 2px solid #e8f0e6; max-width: 280px;
        }
        .product-msg-img {
            width: 100%; height: 120px; border-radius: 8px;
            background: #f8faf7; display: flex; align-items: center; justify-content: center;
            font-size: 40px; overflow: hidden; margin-bottom: 8px;
        }
        .product-msg-img img { width: 100%; height: 100%; object-fit: cover; }
        .product-msg-name { font-weight: 700; color: #2d501f; font-size: 16px; }
        .product-msg-price { color: #305f2a; font-weight: 700; font-size: 18px; margin-top: 3px; }

        /* System Message & Date Separator */
        .system-message { text-align: center; padding: 8px 15px; color: #888; font-size: 14px; font-style: italic; }
        .date-separator { text-align: center; padding: 12px 0; position: relative; }
        .date-separator span {
            background: #e8ede5; padding: 5px 16px; border-radius: 14px;
            font-size: 13px; color: #666; font-weight: 600;
        }

        /* Chat Input */
        .chat-input-area {
            padding: 15px 20px; background: white;
            border-top: 2px solid #e2e8f0; flex-shrink: 0;
        }
        .chat-input-row { display: flex; align-items: flex-end; gap: 12px; }
        .chat-input-wrapper { flex: 1; position: relative; }
        .chat-input {
            width: 100%; padding: 14px 18px; border: 2px solid #e0e0e0;
            border-radius: 25px; font-size: 16px; /* Critical: 16px prevents iOS zoom */
            resize: none; max-height: 120px; min-height: 50px; line-height: 1.4;
            font-family: inherit; transition: border-color 0.3s; background: #f9f9f9;
        }
        .chat-input:focus { outline: none; border-color: #305f2a; background: white; }
        .chat-input::placeholder { color: #aaa; }
        .send-btn {
            width: 50px; height: 50px; border-radius: 50%;
            background: #305f2a; color: white; border: none;
            font-size: 22px; cursor: pointer; transition: all 0.3s;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .send-btn:hover { background: #2d501f; transform: scale(1.05); }
        .send-btn:disabled { background: #ccc; cursor: not-allowed; transform: none; }

        /* Empty Chat State */
        .empty-chat {
            flex: 1; display: flex; flex-direction: column;
            align-items: center; justify-content: center;
            color: #888; text-align: center; padding: 40px;
        }
        .empty-chat .icon { font-size: 64px; margin-bottom: 15px; }
        .empty-chat h2 { color: #2d501f; font-size: 24px; margin-bottom: 10px; }
        .empty-chat p { font-size: 16px; max-width: 400px; }

        /* New Chat Modal */
        .new-chat-modal {
            display: none; position: fixed; top: 0; left: 0;
            width: 100%; height: 100%; background: rgba(0,0,0,0.5);
            z-index: 2000; align-items: center; justify-content: center;
        }
        .new-chat-content {
            background: white; border-radius: 15px; width: 95%;
            max-width: 450px; max-height: 75vh; overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            animation: modalSlide 0.3s ease; display: flex; flex-direction: column;
        }
        @keyframes modalSlide {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .new-chat-header {
            display: flex; justify-content: space-between; align-items: center;
            padding: 18px 20px; border-bottom: 2px solid #e8f0e6;
        }
        .new-chat-title { color: #2d501f; font-size: 20px; font-weight: 700; }
        .new-chat-close { background: none; border: none; font-size: 26px; color: #666; cursor: pointer; }
        .new-chat-search { padding: 15px 20px; border-bottom: 1px solid #f0f0f0; }
        .new-chat-search input {
            width: 100%; padding: 12px 18px; border: 2px solid #e0e0e0;
            border-radius: 25px; font-size: 16px;
        }
        .new-chat-list { flex: 1; overflow-y: auto; padding: 5px 0; }
        .new-chat-user {
            display: flex; align-items: center; gap: 15px;
            padding: 15px 20px; cursor: pointer; transition: all 0.2s;
        }
        .new-chat-user:hover { background: #f8faf7; }
        .new-chat-avatar {
            width: 46px; height: 46px; border-radius: 50%; background: #305f2a;
            color: white; display: flex; align-items: center; justify-content: center;
            font-size: 18px; font-weight: 700; flex-shrink: 0;
        }
        .new-chat-user-name { font-weight: 600; color: #333; font-size: 16px; }
        .new-chat-user-email { color: #888; font-size: 14px; }
        .no-users-found { text-align: center; padding: 30px; color: #888; font-size: 15px;}

        /* Typing Indicator & Toast */
        .typing-indicator { display: none; padding: 8px 20px; color: #888; font-size: 14px; font-style: italic; }
        .toast {
            position: fixed; bottom: 30px; right: 30px; background: #305f2a;
            color: white; padding: 15px 25px; border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.2); z-index: 10000; display: none;
            font-weight: 600; font-size: 15px; max-width: 350px;
        }
        .toast.error { background: #c62828; } .toast.warning { background: #ff9800; }
        .mobile-back-btn { display: none; background: none; border: none; font-size: 26px; cursor: pointer; padding: 5px 10px 5px 0; color: #2d501f; }
/* Footer - Ultra Compact Version */
        .footer { 
            background: #687D1B; color: white; 
            padding: 20px 15px 10px; /* Squeezed top/bottom padding */
            margin-top: 20px; 
        }
        .footer-content { 
            display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); 
            gap: 15px; /* Tighter gap between columns */
            max-width: 1200px; margin: 0 auto; 
        }
        .footer-section { padding: 0 5px; }
        .footer-logo h3 { font-size: 18px; margin-bottom: 8px; color: white; }
        .footer-logo p { color: rgba(255,255,255,0.8); line-height: 1.3; font-size: 12px; }
        
        .footer-links h4 { font-size: 14px; margin-bottom: 8px; color: white; text-transform: uppercase; letter-spacing: 0.5px; }
        .footer-links ul { list-style: none; padding: 0; }
        .footer-links li { margin-bottom: 5px; /* Squeezed list items */ }
        .footer-links a { 
            color: rgba(255,255,255,0.8); text-decoration: none; 
            transition: all 0.3s; display: flex; align-items: center; gap: 5px; font-size: 12px; 
        }
        .footer-links a:hover { color: white; }
        
        .footer-contact h4 { font-size: 14px; margin-bottom: 8px; color: white; text-transform: uppercase; letter-spacing: 0.5px; }
        .contact-info { color: rgba(255,255,255,0.8); line-height: 1.3; font-size: 12px; }
        .contact-item { display: flex; align-items: flex-start; gap: 6px; margin-bottom: 6px; }
        
        .footer-bottom { 
            text-align: center; margin-top: 15px; padding-top: 10px; 
            border-top: 1px solid rgba(255,255,255,0.1); 
            color: rgba(255,255,255,0.6); font-size: 11px; /* Smallest readable font */
        }
        /* ========================================= */
        /* RESPONSIVE MOBILE CSS FIXES START HERE    */
        /* ========================================= */
        @media (max-width: 768px) {
            body { padding-top: 65px; }
            .logo-bar { height: 65px; padding: 0 15px; gap: 10px; }
            .logo-left { width: auto; }
            .logo-img { height: 40px !important; width: auto !important; }
            .site-title { font-size: 20px; margin-left: 5px; }
            .nav-menu, .search-container { display: none; } /* Hide non-essentials to save vertical space */
            .logo-right { gap: 10px; }
            .logout-btn { padding: 6px 10px; font-size: 13px; }
            
            /* Sidebar Sliding Logic */
            .chat-container { position: relative; overflow: hidden; }
            .chat-sidebar {
                width: 100%; position: absolute; top: 0; left: 0;
                height: 100%; z-index: 100;
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                border-right: none;
            }
            .chat-sidebar.hidden { transform: translateX(-100%); }
            
            /* Main Chat Area */
            .chat-main { 
                width: 100%; position: absolute; top: 0; left: 0; height: 100%; 
            }
            
            .mobile-back-btn { display: block; }
            .message-row { max-width: 90%; }
            .message-bubble { font-size: 15px; padding: 10px 14px; }
            .action-icon { font-size: 22px; padding: 6px; }
        }

        @media (max-width: 480px) {
            .logo-bar { padding: 0 10px; }
            .action-icon { font-size: 20px; padding: 4px; }
            .logout-btn span { display: none; } /* Hide 'Logout' text, keep icon if you add one */
            
            .chat-header { padding: 10px 15px; }
            .chat-header-avatar { width: 40px; height: 40px; font-size: 16px; }
            .chat-header-name { font-size: 16px; }
            
            .messages-area { padding: 15px; gap: 10px; }
            .message-row { max-width: 95%; }
            
            .chat-input-area { padding: 10px; }
            .chat-input { padding: 12px 16px; border-radius: 20px; }
            .send-btn { width: 46px; height: 46px; font-size: 20px; }
            
            .conv-avatar { width: 46px; height: 46px; font-size: 16px; }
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
            <form method="GET" action="chat.php" class="search-box">
                <input type="text" name="search" id="searchInput" 
                       placeholder="Search produce..." 
                       value="<?php echo htmlspecialchars($search_query ?? ''); ?>"
                       maxlength="100">
                <button type="submit" class="search-btn">🔍</button>
            </form>
        </div>

        <div class="logo-right">
            <?php if ($user_role === 'buyer'): ?>
            <a href="cart.php" class="action-icon" title="Shopping Cart">
                🛒
                <?php if ($cart_count > 0): ?>
                <span class="cart-count"><?php echo $cart_count; ?></span>
                <?php endif; ?>
            </a>
            <a href="MyOrder.php" class="action-icon" title="My Orders">📦</a>
            <?php endif; ?>
            <a href="TrackOrder.php" class="action-icon" title="Track Order">📋</a>
            <a href="chat.php" class="action-icon" title="Messages">💬</a>
            <a href="<?php echo ($user_role === 'buyer') ? 'UserProfile.php' : '../SellerPages/seller_dashboard.php'; ?>" class="action-icon" title="Profile">👤</a>
            <button class="logout-btn" id="logoutBtn">🚪 Logout</button>
        </div>
    </div>

    <div class="top-nav"></div>

    <div class="chat-container">
        <div class="chat-sidebar" id="chatSidebar">
            <div class="sidebar-header">
                <span class="sidebar-title">
                    💬 Chats
                    <?php if ($total_unread > 0): ?>
                    <span style="background:#FF5722;color:white;font-size:12px;padding:2px 8px;border-radius:10px;margin-left:5px;">
                        <?php echo $total_unread; ?>
                    </span>
                    <?php endif; ?>
                </span>
                <button class="new-chat-btn" onclick="openNewChatModal()" title="New Chat">+</button>
            </div>

            <div class="sidebar-search">
                <input type="text" class="search-input" id="conversationSearch"
                       placeholder="🔍 Search conversations..." oninput="filterConversations(this.value)">
            </div>

            <div class="conversation-list" id="conversationList">
                <?php if (empty($conversations)): ?>
                <div class="no-conversations">
                    <div class="icon">💬</div>
                    <p>No conversations yet</p>
                    <p style="font-size:14px;margin-top:5px;">
                        Start a chat with a <?php echo ($user_role === 'buyer') ? 'seller' : 'buyer'; ?>!
                    </p>
                </div>
                <?php else: ?>
                    <?php foreach ($conversations as $conv):
                        $conv_id = intval($conv['id']);
                        $other_name = htmlspecialchars($conv['other_name'] ?? 'User');
                        $last_msg = htmlspecialchars($conv['last_message'] ?? 'No messages yet');
                        $unread = intval($conv['unread_count'] ?? 0);
                        $last_time = '';
                        if (!empty($conv['last_message_at'])) {
                            $msg_time = strtotime($conv['last_message_at']);
                            $today = strtotime('today');
                            if ($msg_time >= $today) {
                                $last_time = date('h:i A', $msg_time);
                            } elseif ($msg_time >= $today - 86400) {
                                $last_time = 'Yesterday';
                            } else {
                                $last_time = date('M d', $msg_time);
                            }
                        }
                        // Get other user ID
                        $other_id = ($user_role === 'buyer') ? intval($conv['seller_id']) : intval($conv['buyer_id']);
                        // Initials
                        $name_parts = explode(' ', $other_name);
                        $conv_initials = strtoupper(substr($name_parts[0], 0, 1));
                        if (isset($name_parts[1])) $conv_initials .= strtoupper(substr($name_parts[1], 0, 1));
                        // Active check
                        $is_active = ($preloaded_conv && intval($preloaded_conv['id']) === $conv_id);
                    ?>
                    <div class="conversation-item <?php echo $is_active ? 'active' : ''; ?>"
                         data-conv-id="<?php echo $conv_id; ?>"
                         data-other-id="<?php echo $other_id; ?>"
                         data-other-name="<?php echo addslashes($other_name); ?>"
                         data-last-message-at="<?php echo htmlspecialchars($conv['last_message_at'] ?? ''); ?>"
                         onclick="openConversation(<?php echo $conv_id; ?>, <?php echo $other_id; ?>, '<?php echo addslashes($other_name); ?>', '<?php echo addslashes($conv['last_message_at'] ?? ''); ?>')">
                        <div class="conv-avatar"><?php echo $conv_initials; ?></div>
                        <div class="conv-info">
                            <div class="conv-name"><?php echo $other_name; ?></div>
                            <div class="conv-last-msg"><?php echo $last_msg; ?></div>
                        </div>
                        <div class="conv-meta">
                            <div class="conv-time"><?php echo $last_time; ?></div>
                            <?php if ($unread > 0): ?>
                            <div class="conv-unread"><?php echo $unread; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="chat-main" id="chatMain">
            <?php if ($preloaded_conv): ?>
            <?php
                $other_id = ($user_role === 'buyer') ? intval($preloaded_conv['seller_id']) : intval($preloaded_conv['buyer_id']);
                $other_user = chat_get_user($other_id);
                $other_name = htmlspecialchars($other_user['full_name'] ?? 'User');
                $other_parts = explode(' ', $other_name);
                $other_initials = strtoupper(substr($other_parts[0], 0, 1));
                if (isset($other_parts[1])) $other_initials .= strtoupper(substr($other_parts[1], 0, 1));
            ?>
            <div class="chat-header" id="chatHeader">
                <button class="mobile-back-btn" onclick="showSidebar()">←</button>
                <div class="chat-header-avatar"><?php echo $other_initials; ?></div>
                <div class="chat-header-info">
                    <div class="chat-header-name" id="chatHeaderName"><?php echo $other_name; ?></div>
                    <div class="chat-header-status" id="chatHeaderStatus">
                        <?php echo ($user_role === 'buyer') ? '🌾 Seller' : '🛒 Buyer'; ?>
                    </div>
                    <div class="chat-header-substatus" id="chatHeaderSubstatus">
                        <?php
                            if (!empty($preloaded_conv['last_message_at'])) {
                                echo 'Last message: ' . date('M d, Y h:i A', strtotime($preloaded_conv['last_message_at']));
                            } else {
                                echo 'No messages yet';
                            }
                        ?>
                    </div>
                </div>
            </div>

            <div class="messages-area" id="messagesArea">
                <?php
                $last_date = '';
                foreach ($preloaded_messages as $msg):
                    $is_sent = (intval($msg['sender_id']) === $user_id);
                    $msg_text = htmlspecialchars($msg['message'] ?? '');
                    $msg_time = !empty($msg['created_at']) ? date('h:i A', strtotime($msg['created_at'])) : '';
                    $msg_date = !empty($msg['created_at']) ? date('M d, Y', strtotime($msg['created_at'])) : '';
                    $msg_type = $msg['message_type'] ?? 'text';
                    $is_read = intval($msg['is_read'] ?? 0);

                    // Date separator
                    if ($msg_date !== $last_date):
                        $last_date = $msg_date;
                ?>
                <div class="date-separator"><span><?php echo $msg_date; ?></span></div>
                <?php endif; ?>

                <?php if ($msg_type === 'system'): ?>
                <div class="system-message"><?php echo $msg_text; ?></div>
                <?php elseif ($msg_type === 'product'): ?>
                <div class="message-row <?php echo $is_sent ? 'sent' : 'received'; ?>" data-msg-id="<?php echo intval($msg['id']); ?>" style="<?php echo $is_sent ? 'align-self: flex-end;' : 'align-self: flex-start;'; ?>">
                    <div class="product-message">
                        <div class="product-msg-img">🌾</div>
                        <div class="product-msg-name"><?php echo htmlspecialchars($msg['product_name'] ?? 'Product'); ?></div>
                        <div class="product-msg-price">₱<?php echo number_format(floatval($msg['product_price'] ?? 0), 2); ?></div>
                    </div>
                    <?php if (!empty($msg_text)): ?>
                    <div class="message-bubble" style="margin-top:5px;<?php echo $is_sent ? 'background:#305f2a;color:white;' : ''; ?>">
                        <?php echo nl2br($msg_text); ?>
                    </div>
                    <?php endif; ?>
                    <div class="message-time" style="<?php echo $is_sent ? 'color:rgba(0,0,0,0.4);' : ''; ?>">
                        <?php echo $msg_time; ?>
                        <?php if ($is_sent): ?>
                        <span class="message-read"><?php echo $is_read ? '✓✓' : '✓'; ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php else: ?>
                <div class="message-row <?php echo $is_sent ? 'sent' : 'received'; ?>" data-msg-id="<?php echo intval($msg['id']); ?>" style="<?php echo $is_sent ? 'align-self: flex-end;' : 'align-self: flex-start;'; ?>">
                    <div class="message-bubble"><?php echo nl2br($msg_text); ?></div>
                    <div class="message-time">
                        <?php echo $msg_time; ?>
                        <?php if ($is_sent): ?>
                        <span class="message-read"><?php echo $is_read ? '✓✓' : '✓'; ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <div class="typing-indicator" id="typingIndicator">
                <span id="typingName"><?php echo $other_name; ?></span> is typing...
            </div>

            <div class="chat-input-area" id="chatInputArea">
                <div class="chat-input-row">
                    <div class="chat-input-wrapper">
                        <textarea class="chat-input" id="messageInput"
                                  placeholder="Type a message..." rows="1"
                                  onkeydown="handleInputKeydown(event)"
                                  oninput="autoResizeInput(this)"></textarea>
                    </div>
                    <button class="send-btn" id="sendBtn" onclick="sendMessage()" title="Send">
                        ➤
                    </button>
                </div>
            </div>

            <?php else: ?>
            <div class="empty-chat" id="emptyChatState">
                <div class="icon">💬</div>
                <h2>Welcome to AgriLink Chat</h2>
                <p>Select a conversation or start a new chat with a <?php echo ($user_role === 'buyer') ? 'seller' : 'buyer'; ?> to begin messaging.</p>
                <button class="new-chat-btn" style="margin-top:20px; width: auto; padding: 0 25px; border-radius: 25px; font-size: 16px;" onclick="openNewChatModal()">
                    ➕ Start New Chat
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="new-chat-modal" id="newChatModal">
        <div class="new-chat-content">
            <div class="new-chat-header">
                <span class="new-chat-title">➕ New Conversation</span>
                <button class="new-chat-close" onclick="closeNewChatModal()">✕</button>
            </div>
            <div class="new-chat-search">
                <input type="text" id="userSearchInput"
                       placeholder="🔍 Search <?php echo ($user_role === 'buyer') ? 'sellers' : 'buyers'; ?>..."
                       oninput="searchUsers(this.value)">
            </div>
            <div class="new-chat-list" id="newChatUserList">
                <div class="no-users-found">
                    <p>Loading users...</p>
                </div>
            </div>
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
        // GLOBAL STATE
        // =============================================
        const currentUserId = <?php echo $user_id; ?>;
        const currentUserRole = '<?php echo $user_role; ?>';
        const currentUserName = '<?php echo addslashes($full_name); ?>';

        let activeConversationId = <?php echo $preloaded_conv ? intval($preloaded_conv['id']) : 0; ?>;
        let activeOtherId = <?php echo ($preloaded_conv) ? $other_id : 0; ?>;
        let activeOtherName = '<?php echo ($preloaded_conv) ? addslashes($other_name) : ''; ?>';
        let lastMessageId = 0;
        let pollInterval = null;
        let isPolling = false;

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
        // OPEN CONVERSATION
        // =============================================
        async function openConversation(convId, otherId, otherName, lastMessageAt = '') {
            activeConversationId = convId;
            activeOtherId = otherId;
            activeOtherName = otherName;
            lastMessageId = 0;

            // Update sidebar active state
            document.querySelectorAll('.conversation-item').forEach(item => {
                item.classList.remove('active');
                if (parseInt(item.dataset.convId) === convId) {
                    item.classList.add('active');
                    // Clear unread badge
                    const badge = item.querySelector('.conv-unread');
                    if (badge) badge.remove();
                }
            });

            // Get initials
            const parts = otherName.split(' ');
            let initials = parts[0].charAt(0).toUpperCase();
            if (parts[1]) initials += parts[1].charAt(0).toUpperCase();

            const roleLabel = (currentUserRole === 'buyer') ? '🌾 Seller' : '🛒 Buyer';

            // Build chat UI
            const chatMain = document.getElementById('chatMain');
            chatMain.innerHTML = `
                <div class="chat-header" id="chatHeader">
                    <button class="mobile-back-btn" onclick="showSidebar()">←</button>
                    <div class="chat-header-avatar">${initials}</div>
                    <div class="chat-header-info">
                        <div class="chat-header-name" id="chatHeaderName">${escapeHtml(otherName)}</div>
                        <div class="chat-header-status" id="chatHeaderStatus">${roleLabel}</div>
                        <div class="chat-header-substatus" id="chatHeaderSubstatus">Loading...</div>
                    </div>
                </div>
                <div class="messages-area" id="messagesArea">
                    <div style="text-align:center;padding:40px;color:#888;">
                        <div class="spinner" style="width:30px;height:30px;border:3px solid #e0e0e0;border-top:3px solid #305f2a;border-radius:50%;animation:spin 1s linear infinite;margin:0 auto 10px;"></div>
                        Loading messages...
                    </div>
                </div>
                <div class="typing-indicator" id="typingIndicator">
                    <span id="typingName">${escapeHtml(otherName)}</span> is typing...
                </div>
                <div class="chat-input-area" id="chatInputArea">
                    <div class="chat-input-row">
                        <div class="chat-input-wrapper">
                            <textarea class="chat-input" id="messageInput"
                                      placeholder="Type a message..." rows="1"
                                      onkeydown="handleInputKeydown(event)"
                                      oninput="autoResizeInput(this)"></textarea>
                        </div>
                        <button class="send-btn" id="sendBtn" onclick="sendMessage()" title="Send">➤</button>
                    </div>
                </div>
            `;

            // Hide sidebar on mobile
            hideSidebar();

            // Set header substatus with last activity
            const substatusEl = document.getElementById('chatHeaderSubstatus');
            if (substatusEl) {
                if (lastMessageAt) {
                    substatusEl.textContent = 'Last message: ' + formatDateTime(lastMessageAt);
                } else {
                    substatusEl.textContent = 'No messages yet';
                }
            }

            // Load messages
            await loadMessages(convId);

            // Start polling
            startPolling();

            // Focus input
            document.getElementById('messageInput')?.focus();
        }

        // =============================================
        // LOAD MESSAGES
        // =============================================
        async function loadMessages(convId) {
            try {
                const response = await fetch('chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=get_messages&conversation_id=${convId}`
                });

                const data = await response.json();

                if (data.success && data.messages) {
                    renderMessages(data.messages);
                    scrollToBottom();
                }
            } catch (error) {
                console.error('Error loading messages:', error);
            }
        }

        // =============================================
        // RENDER MESSAGES
        // =============================================
        function renderMessages(messages) {
            const area = document.getElementById('messagesArea');
            if (!area) return;

            if (!messages || messages.length === 0) {
                area.innerHTML = `
                    <div style="text-align:center;padding:40px;color:#888;">
                        <div style="font-size:48px;margin-bottom:10px;">👋</div>
                        <p>No messages yet. Say hello!</p>
                    </div>
                `;
                return;
            }

            let html = '';
            let lastDate = '';

            messages.forEach(msg => {
                const isSent = parseInt(msg.sender_id) === currentUserId;
                const msgText = msg.message || '';
                const msgTime = msg.created_at ? formatTime(msg.created_at) : '';
                const msgDate = msg.created_at ? formatDate(msg.created_at) : '';
                const msgType = msg.message_type || 'text';
                const isRead = parseInt(msg.is_read) === 1;
                const msgId = parseInt(msg.id);

                // Track last message ID
                if (msgId > lastMessageId) lastMessageId = msgId;

                // Date separator
                if (msgDate !== lastDate) {
                    lastDate = msgDate;
                    html += `<div class="date-separator"><span>${msgDate}</span></div>`;
                }

                if (msgType === 'system') {
                    html += `<div class="system-message">${escapeHtml(msgText)}</div>`;
                } else if (msgType === 'product') {
                    const productName = msg.product_name || 'Product';
                    const productPrice = parseFloat(msg.product_price || 0).toFixed(2);
                    html += `
                        <div class="message-row ${isSent ? 'sent' : 'received'}" data-msg-id="${msgId}" style="${isSent ? 'align-self: flex-end;' : 'align-self: flex-start;'}">
                            <div class="product-message">
                                <div class="product-msg-img">🌾</div>
                                <div class="product-msg-name">${escapeHtml(productName)}</div>
                                <div class="product-msg-price">₱${productPrice}</div>
                            </div>
                            ${msgText ? `<div class="message-bubble" style="margin-top:5px;${isSent ? 'background:#305f2a;color:white;' : ''}">${escapeHtml(msgText).replace(/\n/g, '<br>')}</div>` : ''}
                            <div class="message-time">${msgTime}${isSent ? `<span class="message-read">${isRead ? '✓✓' : '✓'}</span>` : ''}</div>
                        </div>
                    `;
                } else {
                    html += `
                        <div class="message-row ${isSent ? 'sent' : 'received'}" data-msg-id="${msgId}" style="${isSent ? 'align-self: flex-end;' : 'align-self: flex-start;'}">
                            <div class="message-bubble">${escapeHtml(msgText).replace(/\n/g, '<br>')}</div>
                            <div class="message-time">${msgTime}${isSent ? `<span class="message-read">${isRead ? '✓✓' : '✓'}</span>` : ''}</div>
                        </div>
                    `;
                }
            });

            area.innerHTML = html;
        }

        // =============================================
        // SEND MESSAGE
        // =============================================
        async function sendMessage() {
            const input = document.getElementById('messageInput');
            if (!input) return;

            const message = input.value.trim();
            if (!message || !activeConversationId || !activeOtherId) return;

            // Disable send button
            const sendBtn = document.getElementById('sendBtn');
            if (sendBtn) sendBtn.disabled = true;

            // Optimistic UI - add message immediately
            const tempId = 'temp-' + Date.now();
            const area = document.getElementById('messagesArea');
            const emptyState = area?.querySelector('div[style*="text-align:center"]');
            if (emptyState && emptyState.textContent.includes('Say hello')) {
                emptyState.remove();
            }

            const now = new Date();
            const timeStr = now.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });

            const tempBubble = document.createElement('div');
            tempBubble.className = 'message-row sent';
            tempBubble.id = tempId;
            tempBubble.style.alignSelf = 'flex-end';
            tempBubble.innerHTML = `
                <div class="message-bubble">${escapeHtml(message).replace(/\n/g, '<br>')}</div>
                <div class="message-time">${timeStr} <span class="message-read" style="opacity:0.5;">⏳</span></div>
            `;
            area?.appendChild(tempBubble);
            scrollToBottom();

            // Clear input
            input.value = '';
            autoResizeInput(input);
            input.focus();

            try {
                const response = await fetch('chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=send_message&conversation_id=${activeConversationId}&receiver_id=${activeOtherId}&message=${encodeURIComponent(message)}&message_type=text`
                });

                const data = await response.json();

                if (data.success) {
                    // Update temp bubble with real data
                    const temp = document.getElementById(tempId);
                    if (temp) {
                        temp.dataset.msgId = data.message_id;
                        const readSpan = temp.querySelector('.message-read');
                        if (readSpan) {
                            readSpan.textContent = '✓';
                            readSpan.style.opacity = '1';
                        }
                    }

                    // Update last message ID
                    if (data.message_id > lastMessageId) {
                        lastMessageId = data.message_id;
                    }

                    // Update sidebar last message
                    updateSidebarLastMessage(activeConversationId, message);
                } else {
                    // Remove temp bubble on error
                    document.getElementById(tempId)?.remove();
                    showToast('❌ ' + (data.message || 'Failed to send'), 'error');
                }
            } catch (error) {
                console.error('Send error:', error);
                document.getElementById(tempId)?.remove();
                showToast('❌ Error sending message', 'error');
            }

            // Re-enable send button
            if (sendBtn) sendBtn.disabled = false;
        }

        // =============================================
        // UPDATE SIDEBAR
        // =============================================
        function updateSidebarLastMessage(convId, message) {
            const item = document.querySelector(`.conversation-item[data-conv-id="${convId}"]`);
            if (item) {
                const lastMsg = item.querySelector('.conv-last-msg');
                if (lastMsg) lastMsg.textContent = message.substring(0, 50);

                const timeEl = item.querySelector('.conv-time');
                if (timeEl) timeEl.textContent = 'Now';

                // Move to top
                const list = document.getElementById('conversationList');
                if (list && list.firstChild !== item) {
                    list.insertBefore(item, list.firstChild);
                }
            }
        }

        // =============================================
        // POLLING FOR NEW MESSAGES
        // =============================================
        function startPolling() {
            stopPolling();
            pollInterval = setInterval(async () => {
                if (!activeConversationId || isPolling) return;
                isPolling = true;

                try {
                    const response = await fetch('chat.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: `action=check_new_messages&conversation_id=${activeConversationId}&last_message_id=${lastMessageId}`
                    });

                    const data = await response.json();

                    if (data.success && data.messages && data.messages.length > 0) {
                        appendNewMessages(data.messages);

                        // Play notification sound (optional)
                        playNotificationSound();
                    }

                    // Update total unread in sidebar
                    if (data.total_unread !== undefined) {
                        updateUnreadBadge(data.total_unread);
                    }
                } catch (error) {
                    console.error('Poll error:', error);
                }

                isPolling = false;
            }, 3000); // Poll every 3 seconds
        }

        function stopPolling() {
            if (pollInterval) {
                clearInterval(pollInterval);
                pollInterval = null;
            }
        }

        // =============================================
        // APPEND NEW MESSAGES
        // =============================================
        function appendNewMessages(messages) {
            const area = document.getElementById('messagesArea');
            if (!area) return;

            let shouldScroll = isNearBottom();

            messages.forEach(msg => {
                const msgId = parseInt(msg.id);
                if (msgId <= lastMessageId) return;

                // Check if already exists (from optimistic UI)
                if (area.querySelector(`[data-msg-id="${msgId}"]`)) return;

                const isSent = parseInt(msg.sender_id) === currentUserId;
                const msgText = msg.message || '';
                const msgTime = msg.created_at ? formatTime(msg.created_at) : '';
                const isRead = parseInt(msg.is_read) === 1;

                const row = document.createElement('div');
                row.className = `message-row ${isSent ? 'sent' : 'received'}`;
                row.dataset.msgId = msgId;
                row.style.alignSelf = isSent ? 'flex-end' : 'flex-start';
                row.innerHTML = `
                    <div class="message-bubble">${escapeHtml(msgText).replace(/\n/g, '<br>')}</div>
                    <div class="message-time">${msgTime}${isSent ? `<span class="message-read">${isRead ? '✓✓' : '✓'}</span>` : ''}</div>
                `;
                area.appendChild(row);

                lastMessageId = msgId;

                // Update sidebar
                if (!isSent) {
                    updateSidebarLastMessage(activeConversationId, msgText);
                }
            });

            if (shouldScroll) scrollToBottom();
        }

        // =============================================
        // NEW CHAT MODAL
        // =============================================
        function openNewChatModal() {
            const modal = document.getElementById('newChatModal');
            if (modal) modal.style.display = 'flex';
            loadUsersList();
            document.getElementById('userSearchInput')?.focus();
        }

        function closeNewChatModal() {
            const modal = document.getElementById('newChatModal');
            if (modal) modal.style.display = 'none';
        }

        async function loadUsersList() {
            const list = document.getElementById('newChatUserList');
            if (!list) return;

            list.innerHTML = '<div class="no-users-found"><p>Loading...</p></div>';

            try {
                const response = await fetch('chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=get_sellers_list'
                });

                const data = await response.json();

                if (data.success && data.users && data.users.length > 0) {
                    let html = '';
                    data.users.forEach(user => {
                        const name = user.full_name || 'User';
                        const email = user.email || '';
                        const parts = name.split(' ');
                        let initials = parts[0].charAt(0).toUpperCase();
                        if (parts[1]) initials += parts[1].charAt(0).toUpperCase();

                        html += `
                            <div class="new-chat-user" onclick="startNewConversation(${user.id}, '${escapeHtml(name).replace(/'/g, "\\'")}')">
                                <div class="new-chat-avatar">${initials}</div>
                                <div class="new-chat-user-info">
                                    <div class="new-chat-user-name">${escapeHtml(name)}</div>
                                    <div class="new-chat-user-email">${escapeHtml(email)}</div>
                                </div>
                            </div>
                        `;
                    });
                    list.innerHTML = html;
                } else {
                    list.innerHTML = `
                        <div class="no-users-found">
                            <p>No ${currentUserRole === 'buyer' ? 'sellers' : 'buyers'} found.</p>
                        </div>
                    `;
                }
            } catch (error) {
                list.innerHTML = '<div class="no-users-found"><p>Error loading users.</p></div>';
            }
        }

        async function searchUsers(query) {
            if (query.length < 2) {
                loadUsersList();
                return;
            }

            const list = document.getElementById('newChatUserList');
            if (!list) return;

            try {
                const response = await fetch('chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=search_users&query=${encodeURIComponent(query)}`
                });

                const data = await response.json();

                if (data.success && data.users && data.users.length > 0) {
                    let html = '';
                    data.users.forEach(user => {
                        const name = user.full_name || 'User';
                        const email = user.email || '';
                        const parts = name.split(' ');
                        let initials = parts[0].charAt(0).toUpperCase();
                        if (parts[1]) initials += parts[1].charAt(0).toUpperCase();

                        html += `
                            <div class="new-chat-user" onclick="startNewConversation(${user.id}, '${escapeHtml(name).replace(/'/g, "\\'")}')">
                                <div class="new-chat-avatar">${initials}</div>
                                <div class="new-chat-user-info">
                                    <div class="new-chat-user-name">${escapeHtml(name)}</div>
                                    <div class="new-chat-user-email">${escapeHtml(email)}</div>
                                </div>
                            </div>
                        `;
                    });
                    list.innerHTML = html;
                } else {
                    list.innerHTML = '<div class="no-users-found"><p>No users found.</p></div>';
                }
            } catch (error) {
                console.error('Search error:', error);
            }
        }

        async function startNewConversation(otherId, otherName) {
            closeNewChatModal();
            showToast('⏳ Starting conversation...', 'warning');

            try {
                const response = await fetch('chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=start_conversation&other_user_id=${otherId}`
                });

                const data = await response.json();

                if (data.success && data.conversation) {
                    const convId = parseInt(data.conversation.id);

                    // Add to sidebar if not exists
                    addConversationToSidebar(convId, otherId, otherName);

                    // Open conversation
                    openConversation(convId, otherId, otherName, '');
                    showToast('✅ Chat started with ' + otherName);
                } else {
                    showToast('❌ ' + (data.message || 'Failed to start chat'), 'error');
                }
            } catch (error) {
                showToast('❌ Error starting conversation', 'error');
            }
        }

        function addConversationToSidebar(convId, otherId, otherName) {
            // Check if already exists
            if (document.querySelector(`.conversation-item[data-conv-id="${convId}"]`)) return;

            const parts = otherName.split(' ');
            let initials = parts[0].charAt(0).toUpperCase();
            if (parts[1]) initials += parts[1].charAt(0).toUpperCase();

            const list = document.getElementById('conversationList');
            if (!list) return;

            // Remove empty state
            const empty = list.querySelector('.no-conversations');
            if (empty) empty.remove();

            const item = document.createElement('div');
            item.className = 'conversation-item';
            item.dataset.convId = convId;
            item.dataset.otherId = otherId;
            item.dataset.otherName = otherName;
            item.dataset.lastMessageAt = '';
            item.onclick = () => openConversation(convId, otherId, otherName, '');
            item.innerHTML = `
                <div class="conv-avatar">${initials}</div>
                <div class="conv-info">
                    <div class="conv-name">${escapeHtml(otherName)}</div>
                    <div class="conv-last-msg">No messages yet</div>
                </div>
                <div class="conv-meta">
                    <div class="conv-time">Now</div>
                </div>
            `;

            list.insertBefore(item, list.firstChild);
        }

        // =============================================
        // FILTER CONVERSATIONS
        // =============================================
        function filterConversations(query) {
            const items = document.querySelectorAll('.conversation-item');
            const q = query.toLowerCase();

            items.forEach(item => {
                const name = (item.dataset.otherName || '').toLowerCase();
                const lastMsg = item.querySelector('.conv-last-msg')?.textContent.toLowerCase() || '';
                item.style.display = (name.includes(q) || lastMsg.includes(q)) ? '' : 'none';
            });
        }

        // =============================================
        // MOBILE SIDEBAR
        // =============================================
        function showSidebar() {
            document.getElementById('chatSidebar')?.classList.remove('hidden');
        }

        function hideSidebar() {
            if (window.innerWidth <= 768) {
                document.getElementById('chatSidebar')?.classList.add('hidden');
            }
        }

        // =============================================
        // INPUT HANDLING
        // =============================================
        function handleInputKeydown(event) {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                sendMessage();
            }
        }

        function autoResizeInput(textarea) {
            textarea.style.height = 'auto';
            textarea.style.height = Math.min(textarea.scrollHeight, 120) + 'px';
        }

        // =============================================
        // HELPER FUNCTIONS
        // =============================================
        function scrollToBottom() {
            const area = document.getElementById('messagesArea');
            if (area) {
                setTimeout(() => {
                    area.scrollTop = area.scrollHeight;
                }, 50);
            }
        }

        function isNearBottom() {
            const area = document.getElementById('messagesArea');
            if (!area) return true;
            return (area.scrollHeight - area.scrollTop - area.clientHeight) < 100;
        }

        function formatTime(dateStr) {
            const date = new Date(dateStr);
            return date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
        }

        function formatDateTime(dateStr) {
            const date = new Date(dateStr);
            if (isNaN(date.getTime())) return 'Invalid date';
            return date.toLocaleString('en-US', {
                month: 'short',
                day: 'numeric',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
                hour12: true
            });
        }

        function formatDate(dateStr) {
            const date = new Date(dateStr);
            const today = new Date();
            const yesterday = new Date(today);
            yesterday.setDate(yesterday.getDate() - 1);

            if (date.toDateString() === today.toDateString()) return 'Today';
            if (date.toDateString() === yesterday.toDateString()) return 'Yesterday';

            const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
            return months[date.getMonth()] + ' ' + date.getDate() + ', ' + date.getFullYear();
        }

        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function updateUnreadBadge(total) {
            // Update page title
            if (total > 0) {
                document.title = `(${total}) AgriLink - Messages`;
            } else {
                document.title = 'AgriLink - Messages';
            }
        }

        function playNotificationSound() {
            try {
                const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                const oscillator = audioCtx.createOscillator();
                const gainNode = audioCtx.createGain();

                oscillator.connect(gainNode);
                gainNode.connect(audioCtx.destination);

                oscillator.frequency.value = 800;
                oscillator.type = 'sine';
                gainNode.gain.value = 0.1;

                oscillator.start();
                oscillator.stop(audioCtx.currentTime + 0.15);
            } catch (e) {
                // Audio not supported
            }
        }

        // =============================================
        // REFRESH CONVERSATIONS LIST
        // =============================================
        async function refreshConversationsList() {
            try {
                const response = await fetch('chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=get_conversations'
                });

                const data = await response.json();

                if (data.success && data.conversations) {
                    const list = document.getElementById('conversationList');
                    if (!list) return;

                    if (data.conversations.length === 0) {
                        list.innerHTML = `
                            <div class="no-conversations">
                                <div class="icon">💬</div>
                                <p>No conversations yet</p>
                            </div>
                        `;
                        return;
                    }

                    // Update each conversation item
                    data.conversations.forEach(conv => {
                        const convId = parseInt(conv.id);
                        const item = list.querySelector(`.conversation-item[data-conv-id="${convId}"]`);

                        if (item) {
                            // Update last message
                            const lastMsg = item.querySelector('.conv-last-msg');
                            if (lastMsg && conv.last_message) {
                                lastMsg.textContent = conv.last_message.substring(0, 50);
                            }

                            // Update time
                            const timeEl = item.querySelector('.conv-time');
                            if (timeEl && conv.last_message_at) {
                                timeEl.textContent = formatConvTime(conv.last_message_at);
                            }

                            // Update unread
                            const unread = parseInt(conv.unread_count || 0);
                            let badge = item.querySelector('.conv-unread');
                            if (unread > 0 && convId !== activeConversationId) {
                                if (!badge) {
                                    badge = document.createElement('div');
                                    badge.className = 'conv-unread';
                                    item.querySelector('.conv-meta')?.appendChild(badge);
                                }
                                badge.textContent = unread;
                            } else if (badge) {
                                badge.remove();
                            }
                        }
                    });

                    // Update total unread
                    if (data.total_unread !== undefined) {
                        updateUnreadBadge(data.total_unread);
                    }
                }
            } catch (error) {
                console.error('Refresh conversations error:', error);
            }
        }

        function formatConvTime(dateStr) {
            const date = new Date(dateStr);
            const today = new Date();

            if (date.toDateString() === today.toDateString()) {
                return date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
            }

            const yesterday = new Date(today);
            yesterday.setDate(yesterday.getDate() - 1);
            if (date.toDateString() === yesterday.toDateString()) return 'Yesterday';

            const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
            return months[date.getMonth()] + ' ' + date.getDate();
        }

        // =============================================
        // CONVERSATION LIST REFRESH (every 10 seconds)
        // =============================================
        let convRefreshInterval = null;

        function startConvRefresh() {
            convRefreshInterval = setInterval(() => {
                refreshConversationsList();
            }, 10000);
        }

        // =============================================
        // INITIALIZE
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            // Start conversation list refresh
            startConvRefresh();

            // Start message polling if conversation is open
            if (activeConversationId > 0) {
                // Get last message ID from rendered messages
                const allMsgs = document.querySelectorAll('.message-row[data-msg-id]');
                allMsgs.forEach(msg => {
                    const id = parseInt(msg.dataset.msgId);
                    if (id > lastMessageId) lastMessageId = id;
                });

                startPolling();
                scrollToBottom();

                // Focus input
                document.getElementById('messageInput')?.focus();

                // Hide sidebar on mobile
                hideSidebar();
            }

            // Close modal on outside click
            document.getElementById('newChatModal')?.addEventListener('click', function(e) {
                if (e.target === this) closeNewChatModal();
            });

            // Handle window resize
            window.addEventListener('resize', function() {
                if (window.innerWidth > 768) {
                    document.getElementById('chatSidebar')?.classList.remove('hidden');
                }
            });
        });

        // =============================================
        // VISIBILITY CHANGE - Pause/Resume polling
        // =============================================
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                stopPolling();
                if (convRefreshInterval) clearInterval(convRefreshInterval);
            } else {
                if (activeConversationId > 0) startPolling();
                startConvRefresh();
            }
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Escape = Close modal or show sidebar
            if (e.key === 'Escape') {
                const modal = document.getElementById('newChatModal');
                if (modal && modal.style.display === 'flex') {
                    closeNewChatModal();
                    return;
                }

                if (window.innerWidth <= 768) {
                    showSidebar();
                    return;
                }
            }

            // Ctrl+N = New chat
            if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
                e.preventDefault();
                openNewChatModal();
            }

            // Ctrl+/ = Focus search
            if ((e.ctrlKey || e.metaKey) && e.key === '/') {
                e.preventDefault();
                document.getElementById('conversationSearch')?.focus();
            }
        });

        // =============================================
        // BROWSER NOTIFICATIONS (Optional)
        // =============================================
        function requestNotificationPermission() {
            if ('Notification' in window && Notification.permission === 'default') {
                Notification.requestPermission();
            }
        }

        function showBrowserNotification(senderName, message) {
            if ('Notification' in window && Notification.permission === 'granted' && document.hidden) {
                const notification = new Notification('AgriLink - New Message', {
                    body: `${senderName}: ${message.substring(0, 100)}`,
                    icon: '../pictures/agrilink.png',
                    tag: 'agrilink-chat'
                });

                notification.onclick = function() {
                    window.focus();
                    notification.close();
                };

                setTimeout(() => notification.close(), 5000);
            }
        }

        // Request permission on load
        requestNotificationPermission();

        // Override appendNewMessages to show browser notifications
        const originalAppend = appendNewMessages;
        appendNewMessages = function(messages) {
            messages.forEach(msg => {
                if (parseInt(msg.sender_id) !== currentUserId && document.hidden) {
                    showBrowserNotification(msg.sender_name || 'Someone', msg.message || '');
                }
            });
            originalAppend(messages);
        };

        // =============================================
        // CLEANUP ON PAGE UNLOAD
        // =============================================
        window.addEventListener('beforeunload', function() {
            stopPolling();
            if (convRefreshInterval) clearInterval(convRefreshInterval);
        });
    </script>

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
</body>
</html>