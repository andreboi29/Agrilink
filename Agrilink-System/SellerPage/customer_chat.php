<?php
// =============================================
// AGRILINK - CUSTOMER CHAT (FIXED)
// File: /SellerPage/customer_chat.php
// =============================================

session_start();
require_once '../Config/database.php';
require_once '../Config/helpers.php';

// Check if user is logged in as seller - FIXED session key
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'seller') {
    header('Location: ../Auth/index.php');
    exit();
}

$seller_id = $_SESSION['user_id'];
$current_customer_id = null;
$current_room_id = null;
$message = '';
$message_type = '';

// =============================================
// HELPER FUNCTIONS FOR THIS PAGE
// =============================================

// Get total unread count
if (!function_exists('getTotalUnreadCount')) {
    function getTotalUnreadCount($seller_id) {
        $result = db_select_one(
            "SELECT COALESCE(SUM(seller_unread), 0) as total_unread FROM conversations WHERE seller_id = ?",
            [$seller_id]
        );
        return intval($result['total_unread'] ?? 0);
    }
}

// Time elapsed string
if (!function_exists('time_elapsed_string')) {
    function time_elapsed_string($datetime, $full = false) {
        if (empty($datetime)) return 'unknown';
        
        try {
            $now = new DateTime;
            $ago = new DateTime($datetime);
            $diff = $now->diff($ago);

            $string = [
                'y' => 'year',
                'm' => 'month',
                'd' => 'day',
                'h' => 'hour',
                'i' => 'minute',
                's' => 'second',
            ];
            
            foreach ($string as $k => &$v) {
                if ($diff->$k) {
                    $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
                } else {
                    unset($string[$k]);
                }
            }

            if (!$full) $string = array_slice($string, 0, 1);
            return $string ? implode(', ', $string) . ' ago' : 'just now';
        } catch (Exception $e) {
            return 'unknown';
        }
    }
}

// Get all conversations for seller
if (!function_exists('getConversations')) {
    function getConversations($seller_id) {
        $sql = "SELECT 
                    c.id as room_id,
                    c.buyer_id as user_id,
                    u.full_name as user_name,
                    c.last_message,
                    c.last_message_at as last_message_time,
                    c.seller_unread as unread_count,
                    u.email as user_email,
                    u.profile_image,
                    u.full_name,
                    c.seller_unread as new_messages
                FROM conversations c
                LEFT JOIN users u ON c.buyer_id = u.id
                WHERE c.seller_id = ?
                ORDER BY c.last_message_at DESC";
        
        $conversations = db_select($sql, [$seller_id]) ?: [];

        // Debug: force show that we pulled data, even if empty (remove in production)
        if (empty($conversations)) {
            error_log('SellerChat: getConversations returned empty for seller_id=' . $seller_id);
        }

        return $conversations;
    }
}

// Get messages in a room
if (!function_exists('getMessages')) {
    function getMessages($conversation_id, $seller_id, $limit = 100) {
        $sql = "SELECT 
                    m.*, 
                    DATE_FORMAT(m.created_at, '%h:%i %p') as display_time,
                    DATE_FORMAT(m.created_at, '%b %d') as display_date
                FROM messages m
                WHERE m.conversation_id = ?
                ORDER BY m.created_at DESC
                LIMIT ?";
        
        $messages = db_select($sql, [$conversation_id, $limit]) ?: [];

        // Normalize sender_type for compatibility
        $messages = array_reverse($messages);
        foreach ($messages as &$msg) {
            $msg['sender_type'] = isset($msg['sender_id']) && $msg['sender_id'] == $seller_id ? 'seller' : 'customer';
            $msg['is_read'] = !empty($msg['is_read']);
        }

        return $messages;
    }
}

// Send message directly
if (!function_exists('sendMessageDirect')) {
    function sendMessageDirect($conversation_id, $sender_id, $sender_type, $message_text, $attachment = null) {
        if (empty(trim($message_text))) return false;
        
        // Verify conversation exists
        $conv = db_select_one("SELECT id, buyer_id, seller_id FROM conversations WHERE id = ?", [$conversation_id]);
        if (!$conv) return false;

        $receiver_id = ($sender_type === 'seller') ? $conv['buyer_id'] : $conv['seller_id'];

        // Insert message
        $sql = "INSERT INTO messages (conversation_id, sender_id, receiver_id, message, message_type, file_url, is_read, created_at) 
                VALUES (?, ?, ?, ?, 'text', ?, 0, NOW())";

        $insert_id = db_insert($sql, [$conversation_id, $sender_id, $receiver_id, trim($message_text), $attachment]);

        if ($insert_id) {
            // Update conversation's last message and unread counters
            if ($sender_type === 'seller') {
                $update_sql = "UPDATE conversations 
                               SET last_message = ?, last_message_at = NOW(), buyer_unread = buyer_unread + 1
                               WHERE id = ?";
            } else {
                $update_sql = "UPDATE conversations 
                               SET last_message = ?, last_message_at = NOW(), seller_unread = seller_unread + 1
                               WHERE id = ?";
            }

            db_execute($update_sql, [substr(trim($message_text), 0, 255), $conversation_id]);

            // Create notification for recipient
            if ($receiver_id) {
                create_notification(
                    $receiver_id,
                    'New Message',
                    'You have a new message.',
                    'chat'
                );
            }

            return $insert_id;
        }

        return false;
    }
}

// Send message via AJAX
if (!function_exists('sendMessageAjax')) {
    function sendMessageAjax($data, $seller_id) {
        $conversation_id = intval($data['room_id'] ?? 0);
        $message_text = trim($data['message'] ?? '');
        
        if (!$conversation_id || !$message_text) {
            return ['success' => false, 'error' => 'Missing parameters'];
        }
        
        // Verify seller owns this conversation
        $conv = db_select_one(
            "SELECT id FROM conversations WHERE id = ? AND seller_id = ?",
            [$conversation_id, $seller_id]
        );
        
        if (!$conv) {
            return ['success' => false, 'error' => 'Unauthorized'];
        }
        
        $message_id = sendMessageDirect($conversation_id, $seller_id, 'seller', $message_text);
        
        if ($message_id) {
            return [
                'success' => true,
                'message_id' => $message_id,
                'message' => [
                    'id' => $message_id,
                    'message_text' => htmlspecialchars($message_text),
                    'sender_type' => 'seller',
                    'display_time' => date('h:i A'),
                    'display_date' => date('M d')
                ]
            ];
        }
        
        return ['success' => false, 'error' => 'Failed to send message'];
    }
}

// Mark messages as read
if (!function_exists('markMessagesAsRead')) {
    function markMessagesAsRead($conversation_id, $seller_id) {
        // Verify seller owns this conversation
        $conv = db_select_one(
            "SELECT id FROM conversations WHERE id = ? AND seller_id = ?",
            [$conversation_id, $seller_id]
        );
        
        if (!$conv) return false;
        
        // Mark customer messages as read for seller
        db_execute(
            "UPDATE messages SET is_read = 1, read_at = NOW() 
             WHERE conversation_id = ? AND receiver_id = ? AND is_read = 0",
            [$conversation_id, $seller_id]
        );
        
        // Reset seller unread count
        db_execute(
            "UPDATE conversations SET seller_unread = 0 WHERE id = ? AND seller_id = ?",
            [$conversation_id, $seller_id]
        );
        
        return true;
    }
}

// Get customer info
if (!function_exists('getCustomerInfo')) {
    function getCustomerInfo($user_id) {
        return db_select_one(
            "SELECT id, full_name, email, profile_image, address, created_at 
             FROM users WHERE id = ?",
            [$user_id]
        );
    }
}

// Get quick replies
if (!function_exists('getQuickReplies')) {
    function getQuickReplies($seller_id) {
        return db_select(
            "SELECT id, seller_id, title, message, sort_order, is_active, created_at FROM quick_replies WHERE seller_id = ? AND is_active = TRUE ORDER BY sort_order ASC, created_at DESC",
            [$seller_id]
        ) ?: [];
    }
}

// Add quick reply
if (!function_exists('addQuickReply')) {
    function addQuickReply($seller_id, $reply_text, $shortcut = '') {
        $message = trim($reply_text);
        if (empty($message)) return false;
        $title = trim($shortcut ?: (strlen($message) > 30 ? substr($message, 0, 30) . '...' : $message));

        return db_execute(
            "INSERT INTO quick_replies (seller_id, title, message, sort_order, is_active, created_at) VALUES (?, ?, ?, 0, TRUE, NOW())",
            [$seller_id, $title, $message]
        );
    }
}

// Get customer ID from conversation
if (!function_exists('getCustomerIdFromRoom')) {
    function getCustomerIdFromRoom($conversation_id, $seller_id) {
        $result = db_select_one(
            "SELECT buyer_id FROM conversations WHERE id = ? AND seller_id = ?",
            [$conversation_id, $seller_id]
        );
        return $result['buyer_id'] ?? null;
    }
}

// Check if customer is online
if (!function_exists('isCustomerOnline')) {
    function isCustomerOnline($user_id) {
        $user = db_select_one("SELECT last_activity FROM users WHERE id = ?", [$user_id]);
        if ($user && !empty($user['last_activity'])) {
            return strtotime($user['last_activity']) > (time() - 300);
        }
        return false;
    }
}

// Get customer initials
if (!function_exists('getInitials')) {
    function getInitials($name, $email = '') {
        if (!empty($name)) {
            $names = explode(' ', trim($name));
            $initials = substr($names[0], 0, 1);
            if (isset($names[1])) {
                $initials .= substr($names[1], 0, 1);
            }
            return strtoupper($initials);
        }
        return strtoupper(substr($email ?: '?', 0, 1));
    }
}

// =============================================
// HANDLE AJAX REQUESTS
// =============================================
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    switch ($_GET['action']) {
        case 'get_conversations':
            echo json_encode(['success' => true, 'data' => getConversations($seller_id)]);
            exit;
            
        case 'get_messages':
            $conversation_id = intval($_GET['room_id'] ?? 0);
            if ($conversation_id) {
                // Verify seller owns conversation
                $conv = db_select_one("SELECT id FROM conversations WHERE id = ? AND seller_id = ?", [$conversation_id, $seller_id]);
                if ($conv) {
                    echo json_encode(['success' => true, 'data' => getMessages($conversation_id, $seller_id)]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'Missing room_id']);
            }
            exit;
            
        case 'send_message':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(sendMessageAjax($data ?: [], $seller_id));
            exit;
            
        case 'mark_as_read':
            $conversation_id = intval($_GET['room_id'] ?? 0);
            if ($conversation_id) {
                markMessagesAsRead($conversation_id, $seller_id);
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Missing room_id']);
            }
            exit;
            
        case 'get_quick_replies':
            echo json_encode(['success' => true, 'data' => getQuickReplies($seller_id)]);
            exit;
            
        case 'check_new_messages':
            $conversation_id = intval($_GET['room_id'] ?? 0);
            $last_id = intval($_GET['last_id'] ?? 0);
            if ($conversation_id && $last_id >= 0) {
                $new_messages = db_select(
                    "SELECT m.*, DATE_FORMAT(m.created_at, '%h:%i %p') as display_time,
                     DATE_FORMAT(m.created_at, '%b %d') as display_date
                     FROM messages m WHERE m.conversation_id = ? AND m.id > ? ORDER BY m.created_at ASC",
                    [$conversation_id, $last_id]
                ) ?: [];

                // Normalize sender_type and message_text
                foreach ($new_messages as &$nm) {
                    $nm['sender_type'] = ($nm['sender_id'] == $seller_id) ? 'seller' : 'customer';
                    $nm['message_text'] = $nm['message'];
                }

                echo json_encode(['success' => true, 'messages' => $new_messages]);
            } else {
                echo json_encode(['success' => false]);
            }
            exit;
    }
}

// =============================================
// HANDLE FORM SUBMISSIONS
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['send_message'])) {
        $room_id = intval($_POST['room_id'] ?? 0);
        $msg_text = trim($_POST['message'] ?? '');
        
        if ($room_id && $msg_text) {
            // Verify seller owns conversation
            $room = db_select_one("SELECT id FROM conversations WHERE id = ? AND seller_id = ?", [$room_id, $seller_id]);
            if ($room) {
                $result = sendMessageDirect($room_id, $seller_id, 'seller', $msg_text);
                if ($result) {
                    header('Location: ?room_id=' . $room_id . '&success=1');
                    exit();
                } else {
                    $message = 'Failed to send message.';
                    $message_type = 'error';
                }
            } else {
                $message = 'Unauthorized access.';
                $message_type = 'error';
            }
        } else {
            $message = 'Please enter a message.';
            $message_type = 'error';
        }
    }
    
    if (isset($_POST['add_quick_reply'])) {
        $reply_text = trim($_POST['reply_text'] ?? '');
        $shortcut = trim($_POST['shortcut'] ?? '');
        
        if ($reply_text) {
            $result = addQuickReply($seller_id, $reply_text, $shortcut);
            if ($result) {
                header('Location: ?' . ($current_room_id ? 'room_id=' . $current_room_id . '&' : '') . 'success=2');
                exit();
            }
        }
    }
}

// =============================================
// GET DATA FOR PAGE
// =============================================

// Get current conversation
if (isset($_GET['room_id'])) {
    $current_room_id = intval($_GET['room_id']);
    $current_customer_id = getCustomerIdFromRoom($current_room_id, $seller_id);
    
    if ($current_customer_id) {
        markMessagesAsRead($current_room_id, $seller_id);
    } else {
        // Invalid room - reset
        $current_room_id = null;
    }
}

// Get conversations
$conversations = getConversations($seller_id);
$quick_replies = getQuickReplies($seller_id);
$total_unread = getTotalUnreadCount($seller_id);

// Get current conversation meta (to display time/date)
$current_conversation = null;
if ($current_room_id) {
    $current_conversation = db_select_one("SELECT * FROM conversations WHERE id = ? AND seller_id = ?", [$current_room_id, $seller_id]);
}

// If no room selected but conversations exist, select first
if (!$current_room_id && !empty($conversations)) {
    $current_room_id = $conversations[0]['room_id'];
    $current_customer_id = $conversations[0]['user_id'];
    markMessagesAsRead($current_room_id, $seller_id);
}

// Get messages for current room
$messages = [];
if ($current_room_id) {
    $messages = getMessages($current_room_id, $seller_id);
}

// Get current customer info
$current_customer = null;
if ($current_customer_id) {
    $current_customer = getCustomerInfo($current_customer_id);
}

// Get last message ID for polling
$last_message_id = 0;
if (!empty($messages)) {
    $last_msg = end($messages);
    $last_message_id = $last_msg['id'] ?? 0;
}

// Get seller info for sidebar
$seller_info = get_seller_profile($seller_id);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Customer Chat</title>
    <style>
        * {
            margin: 0; padding: 0; box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            min-height: 100vh;
            background-color: #94A949;
            padding-top: 70px; /* Adjusted for uniform logo bar */
        }

        /* Logo Bar */
        .logo-bar {
            display: flex; align-items: center; justify-content: space-between;
            padding: 10px 20px; background: #94A949;
            border-bottom: 1px solid #44742e;
            position: fixed; top: 0; left: 0; right: 0;
            z-index: 2000; box-shadow: 0 2px 15px rgba(0,0,0,0.1);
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
        .menu-hamburger:hover { color: #305f2a; }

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

        .dashboard-container { display: flex; min-height: calc(100vh - 70px); }

        /* Sidebar */
        .sidebar {
            width: 260px; background: rgba(255,255,255,0.95);
            padding: 25px 20px; box-shadow: 2px 0 15px rgba(0,0,0,0.1);
            display: flex; flex-direction: column; border-radius: 0 20px 20px 0;
            transition: transform 0.3s ease;
            z-index: 1500;
            flex-shrink: 0;
        }
        .sidebar-header { margin-bottom: 40px; }
        .sidebar-header h1 { color: #305f2a; font-size: 24px; margin-bottom: 5px; }
        .sidebar-header p { color: #666; font-size: 14px; }

        .seller-info-box {
            background: rgba(48,95,42,0.1); padding: 15px;
            border-radius: 10px; margin-top: 15px; border-left: 4px solid #305f2a;
        }
        .seller-info-name { font-weight: 600; color: #305f2a; margin-bottom: 5px; }
        .seller-info-store { font-size: 14px; color: #666; }

        .nav-section { margin-bottom: 30px; }
        .nav-title {
            color: #888; font-size: 12px; text-transform: uppercase;
            letter-spacing: 1px; margin-bottom: 15px;
        }
        .nav-item {
            display: flex; align-items: center; padding: 12px 15px;
            margin-bottom: 8px; color: #555; text-decoration: none;
            border-radius: 8px; transition: all 0.3s ease;
            border: 1px solid transparent; position: relative;
        }
        .nav-item:hover {
            background: rgba(48,95,42,0.1); color: #305f2a; border-color: #99ad7f;
        }
        .nav-item.active { background: #305f2a; color: white; border-color: #305f2a; }

        .main-content { flex: 1; padding: 30px; overflow-y: auto; width: 100%; }

        /* Chat Header */
        .chat-page-header { margin-bottom: 30px; }
        .chat-page-header h1 {
            color: white; font-size: 28px; margin-bottom: 5px;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.2);
        }
        .chat-page-header p { color: rgba(255,255,255,0.8); }

        /* Messages */
        .alert-message {
            padding: 15px; margin-bottom: 20px; border-radius: 8px;
            font-weight: 600; animation: slideDown 0.3s ease;
        }
        .alert-success {
            background: rgba(76,175,80,0.1); color: #2e7d32; border: 1px solid #4caf50;
        }
        .alert-error {
            background: rgba(244,67,54,0.1); color: #c62828; border: 1px solid #f44336;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Chat Container */
        .chat-container {
            background: rgba(255,255,255,0.95); border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1); overflow: hidden;
            margin-bottom: 40px;
        }

        .chat-flex-container { display: flex; height: 650px; }

        /* Chat Sidebar */
        .chat-sidebar {
            width: 300px; background: #f9fff7;
            border-right: 2px solid #99ad7f; padding: 20px;
            overflow-y: auto; flex-shrink: 0;
        }

        .customer-list { margin-bottom: 25px; }
        .customer-list h3 {
            color: #305f2a; font-size: 16px; font-weight: 600;
            margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid #99ad7f;
        }

        .customer-item {
            display: flex; align-items: center; padding: 12px;
            border-radius: 10px; margin-bottom: 8px; cursor: pointer;
            transition: all 0.3s ease; border: 1px solid transparent;
            text-decoration: none; color: inherit;
        }
        .customer-item:hover {
            background: rgba(48,95,42,0.1); border-color: #99ad7f;
        }
        .customer-item.active {
            background: rgba(48,95,42,0.15); border-color: #305f2a;
        }

        .customer-avatar {
            width: 40px; height: 40px; border-radius: 50%;
            background: #305f2a; color: white; display: flex;
            align-items: center; justify-content: center;
            font-weight: 600; margin-right: 12px; flex-shrink: 0;
            font-size: 14px;
        }

        .customer-info { flex: 1; min-width: 0; }
        .customer-name {
            font-weight: 600; color: #2d501f; font-size: 14px;
            margin-bottom: 2px; white-space: nowrap;
            overflow: hidden; text-overflow: ellipsis;
        }
        .customer-last-msg {
            font-size: 12px; color: #888; white-space: nowrap;
            overflow: hidden; text-overflow: ellipsis;
        }
        .customer-status { font-size: 12px; color: #666; }
        .customer-status.online { color: #4CAF50; }

        .customer-meta { text-align: right; flex-shrink: 0; margin-left: 10px; }
        .customer-time { font-size: 11px; color: #888; white-space: nowrap; }

        .unread-badge {
            background: #ff4444; color: white; border-radius: 50%;
            width: 20px; height: 20px; display: flex;
            align-items: center; justify-content: center;
            font-size: 11px; font-weight: bold; flex-shrink: 0;
            margin-top: 5px;
        }

        /* Quick Replies */
        .quick-replies { margin-bottom: 25px; }
        .quick-replies h3 {
            color: #305f2a; font-size: 16px; font-weight: 600;
            margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid #99ad7f;
        }
        .reply-option {
            background: white; border: 1px solid #99ad7f; padding: 10px 12px;
            border-radius: 8px; margin-bottom: 8px; cursor: pointer;
            transition: all 0.3s ease; font-size: 13px; color: #2d501f;
        }
        .reply-option:hover {
            background: rgba(48,95,42,0.1); transform: translateX(5px);
        }

        .add-reply-btn {
            background: #305f2a; color: white; border: none;
            padding: 10px 15px; border-radius: 5px; width: 100%;
            cursor: pointer; margin-top: 10px; font-size: 14px;
            display: flex; align-items: center; justify-content: center;
            gap: 5px; transition: background 0.3s;
        }
        .add-reply-btn:hover { background: #44742e; }

        /* Chat Area */
        .chat-area { flex: 1; display: flex; flex-direction: column; padding: 20px; min-width: 0; }

        .current-chat-header {
            background: white; padding: 20px; border-radius: 10px;
            margin-bottom: 15px; display: flex; align-items: center;
            justify-content: space-between; border: 2px solid #99ad7f;
            flex-wrap: wrap; gap: 15px;
        }
        .chat-user-info { display: flex; align-items: center; flex: 1; min-width: 0; }
        .chat-user-avatar {
            width: 50px; height: 50px; border-radius: 50%;
            background: #305f2a; color: white; display: flex;
            align-items: center; justify-content: center;
            font-weight: 600; font-size: 18px; margin-right: 15px; flex-shrink: 0;
        }
        .chat-user-details { min-width: 0; }
        .chat-user-details h3 {
            color: #2d501f; font-size: 18px; margin-bottom: 5px;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .chat-user-details p { font-size: 14px; font-weight: 500; }
        .chat-user-details p.online { color: #4CAF50; }
        .chat-user-details p.offline { color: #666; }
        .chat-date {
            color: #666; font-size: 14px; background: #f9fff7;
            padding: 5px 12px; border-radius: 20px; border: 1px solid #99ad7f;
            white-space: nowrap;
        }

        /* Messages Container */
        .messages-container {
            flex: 1; overflow-y: auto; padding: 20px; background: #f9fff7;
            border-radius: 10px; margin-bottom: 15px; border: 2px solid #99ad7f;
        }

        .message-row { display: flex; width: 100%; margin-bottom: 10px; }
        .message-row.seller, .message-row.sent { justify-content: flex-end !important; }
        .message-row.customer, .message-row.received { justify-content: flex-start !important; }

        .msg-bubble { margin-bottom: 0; max-width: 70%; }
        .msg-bubble.seller, .message-row.seller .msg-bubble { background: transparent; }
        .msg-bubble.customer, .message-row.customer .msg-bubble { background: transparent; }

        .msg-content {
            padding: 12px 16px; border-radius: 15px; position: relative;
            word-wrap: break-word; overflow-wrap: break-word;
        }
        .msg-bubble.seller .msg-content {
            background: #305f2a; color: white; border-bottom-right-radius: 5px;
        }
        .msg-bubble.customer .msg-content {
            background: #f0f0f0; color: #333; border: 1px solid #d5d5d5;
            border-bottom-left-radius: 5px;
        }

        .msg-text { font-size: 15px; line-height: 1.5; margin-bottom: 4px; }
        .msg-time { font-size: 11px; opacity: 0.8; text-align: right; }
        .msg-bubble.seller .msg-time { color: rgba(255,255,255,0.8); }
        .msg-bubble.customer .msg-time { color: #666; }

        .msg-status { font-size: 10px; margin-left: 5px; }
        .msg-status.read { color: #81C784; }
        .msg-status.sent { color: rgba(255,255,255,0.6); }

        .date-separator {
            text-align: center; margin: 20px 0; color: #666;
            font-size: 12px; position: relative;
        }
        .date-separator::before {
            content: ''; position: absolute; top: 50%; left: 0; right: 0;
            height: 1px; background: #ddd; z-index: 1;
        }
        .date-separator span {
            background: #f9fff7; padding: 0 15px; position: relative; z-index: 2;
        }

        /* Message Input */
        .message-input-container {
            background: white; padding: 15px; border-radius: 10px;
            border: 2px solid #99ad7f;
        }
        .message-input-wrapper { display: flex; gap: 10px; }
        .message-input {
            flex: 1; padding: 12px 15px; border: 1px solid #99ad7f;
            border-radius: 8px; font-size: 15px; resize: none;
            min-height: 50px; max-height: 120px; outline: none; font-family: inherit;
        }
        .message-input:focus {
            border-color: #305f2a; box-shadow: 0 0 0 2px rgba(48,95,42,0.2);
        }

        .send-button {
            background: #305f2a; color: white; border: none;
            border-radius: 8px; padding: 12px 25px; cursor: pointer;
            font-size: 15px; font-weight: 600; transition: all 0.3s ease;
            display: flex; align-items: center; gap: 8px; flex-shrink: 0;
        }
        .send-button:hover { background: #2d501f; transform: translateY(-2px); }
        .send-button:disabled { background: #999; cursor: not-allowed; transform: none; }

        .chat-actions {
            display: flex; justify-content: space-between; align-items: center;
            margin-top: 10px; padding-top: 10px; border-top: 1px solid #e2e8f0;
            flex-wrap: wrap; gap: 10px;
        }
        .action-buttons { display: flex; gap: 8px; }
        .action-btn {
            background: none; border: 1px solid #99ad7f; padding: 6px 12px;
            border-radius: 6px; cursor: pointer; font-size: 13px;
            color: #2d501f; transition: all 0.3s ease;
            display: flex; align-items: center; gap: 5px;
        }
        .action-btn:hover { background: rgba(48,95,42,0.1); }
        .message-count { color: #666; font-size: 13px; }

        /* Empty State */
        .empty-state {
            text-align: center; padding: 80px 20px; color: #666;
            display: flex; flex-direction: column; align-items: center;
            justify-content: center; height: 100%;
        }
        .empty-state .icon { font-size: 64px; margin-bottom: 20px; }
        .empty-state h3 { color: #305f2a; margin-bottom: 10px; font-size: 22px; }
        .empty-state p { font-size: 15px; max-width: 400px; line-height: 1.6; }

        /* Modal */
        .modal-overlay {
            display: none; position: fixed; top: 0; left: 0;
            width: 100%; height: 100%; background: rgba(0,0,0,0.5);
            z-index: 10000; align-items: center; justify-content: center;
        }
        .modal-content {
            background: white; padding: 30px; border-radius: 15px;
            width: 90%; max-width: 500px; max-height: 90vh;
            overflow-y: auto; box-shadow: 0 5px 30px rgba(0,0,0,0.3);
            animation: slideUp 0.3s ease;
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .modal-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid #305f2a;
        }
        .modal-header h3 { color: #305f2a; margin: 0; font-size: 20px; }
        .close-modal {
            background: none; border: none; font-size: 28px;
            cursor: pointer; color: #666; transition: color 0.3s;
        }
        .close-modal:hover { color: #c62828; }

        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block; margin-bottom: 8px; color: #305f2a; font-weight: 600;
        }
        .form-control {
            width: 100%; padding: 12px; border: 2px solid #ddd;
            border-radius: 8px; font-size: 14px; font-family: inherit;
            transition: border-color 0.3s;
        }
        .form-control:focus {
            border-color: #305f2a; outline: none;
            box-shadow: 0 0 0 3px rgba(48,95,42,0.1);
        }
        textarea.form-control { min-height: 100px; resize: vertical; }

        .form-actions {
            display: flex; gap: 10px; justify-content: flex-end; margin-top: 25px;
        }
        .btn {
            padding: 10px 20px; border: none; border-radius: 8px;
            cursor: pointer; font-size: 14px; font-weight: 600; transition: all 0.3s;
        }
        .btn-secondary { background: #666; color: white; }
        .btn-secondary:hover { background: #555; }
        .btn-primary { background: #305f2a; color: white; }
        .btn-primary:hover { background: #44742e; }

        /* Typing Indicator */
        .typing-indicator {
            display: none; padding: 10px 15px; color: #888;
            font-size: 13px; font-style: italic;
        }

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

            .main-content { padding: 20px; }
        }

        @media (max-width: 768px) {
            .logo-bar { padding: 10px 15px; height: auto; }
            .logo-left { justify-content: flex-start; width: 100%; height: auto; }
            .agri-logo { height: 45px; margin-top: 0; }
            .site-title { font-size: 18px; margin-left: 10px; }
            
            .chat-page-header h1 { font-size: 24px; text-align: center; }
            .chat-page-header p { text-align: center; }
            
            .chat-flex-container { flex-direction: column; height: auto; display: block; }
            .chat-sidebar {
                width: 100%; border-right: none; border-bottom: 2px solid #99ad7f;
                max-height: 300px; overflow-y: auto; padding: 15px;
            }
            .chat-area { padding: 15px 0 0 0; }
            .messages-container { min-height: 400px; max-height: 500px; }
            
            .msg-bubble { max-width: 85%; }
            .current-chat-header { padding: 15px; }
        }

        @media (max-width: 480px) {
            .logo-bar { gap: 10px; }
            .agri-logo { height: 35px; }
            
            .current-chat-header { flex-direction: column; text-align: center; gap: 10px; }
            .chat-user-info { flex-direction: column; text-align: center; }
            .chat-user-avatar { margin-right: 0; margin-bottom: 10px; }
            
            .message-input-wrapper { flex-direction: column; }
            .send-button { width: 100%; justify-content: center; }
            .chat-actions { flex-direction: column; align-items: stretch; text-align: center; gap: 15px; }
            .action-buttons { flex-wrap: wrap; justify-content: center; width: 100%; }
            .action-btn { flex: 1; min-width: 45%; justify-content: center; }
            
            .modal-content { width: 95%; padding: 20px; }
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
                        <?php echo htmlspecialchars($seller_info['business_name'] ?? $_SESSION['full_name'] ?? 'Seller'); ?>
                    </div>
                    <div class="seller-info-store">
                        <?php echo htmlspecialchars($seller_info['business_name'] ?? 'AgriLink Seller'); ?>
                    </div>
                </div>
            </div>

            <div class="nav-section">
                <div class="nav-title">Options</div>
                <a href="seller_dashboard.php" class="nav-item">📊 Dashboard</a>
                <a href="profile.php" class="nav-item">👤 My Profile</a>
                <a href="product.php" class="nav-item">📦 Products</a>
                <a href="orders.php" class="nav-item">📋 Orders</a>
                <a href="customer_chat.php" class="nav-item active">
                    💬 Customer Chat
                    <?php if ($total_unread > 0): ?>
                        <span class="unread-badge" style="margin-left:auto;"><?php echo $total_unread; ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-title">Notes</div>
                <a href="settings.php" class="nav-item">⚙️ Settings</a>
                <a href="#" class="nav-item" id="logoutBtn">🚪 Logout</a>
            </div>
        </div>

        <div class="main-content">
            <div class="chat-page-header">
                <h1>💬 Customer Chat</h1>
                <p>Chat with your customers about orders and products</p>
            </div>

            <?php if (isset($_GET['success'])): ?>
                <div class="alert-message alert-success" id="alertMessage">
                    <?php 
                        if ($_GET['success'] == '1') echo '✅ Message sent successfully!';
                        if ($_GET['success'] == '2') echo '✅ Quick reply added successfully!';
                    ?>
                </div>
            <?php endif; ?>

            <?php if ($message): ?>
                <div class="alert-message alert-<?php echo $message_type === 'error' ? 'error' : 'success'; ?>" id="alertMessage">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <div class="chat-container">
                <div class="chat-flex-container">
                    <div class="chat-sidebar">
                        <div class="customer-list">
                            <h3>Conversations (<?php echo count($conversations); ?>)</h3>
                            
                            <?php if (empty($conversations)): ?>
                                <div style="text-align:center;padding:20px;color:#666;">
                                    <p style="font-size:32px;margin-bottom:10px;">💬</p>
                                    <p>No conversations yet.</p>
                                    <p style="font-size:13px;margin-top:5px;">Customers will appear here when they message you.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($conversations as $conv): 
                                    $is_online = isCustomerOnline($conv['user_id']);
                                    $display_name = $conv['full_name'] ?? $conv['user_name'] ?? $conv['user_email'] ?? 'Customer';
                                    $initials = getInitials($display_name, $conv['user_email'] ?? '');
                                ?>
                                    <a href="?room_id=<?php echo $conv['room_id']; ?>" 
                                       class="customer-item <?php echo $current_room_id == $conv['room_id'] ? 'active' : ''; ?>">
                                        <div class="customer-avatar"><?php echo $initials; ?></div>
                                        <div class="customer-info">
                                            <div class="customer-name"><?php echo htmlspecialchars($display_name); ?></div>
                                            <div class="customer-last-msg">
                                                <?php echo htmlspecialchars(substr($conv['last_message'] ?? '', 0, 30)); ?>
                                                <?php echo strlen($conv['last_message'] ?? '') > 30 ? '...' : ''; ?>
                                            </div>
                                        </div>
                                        <div class="customer-meta">
                                            <div class="customer-time">
                                                <?php echo !empty($conv['last_message_time']) ? time_elapsed_string($conv['last_message_time']) : ''; ?>
                                            </div>
                                            <?php if (($conv['new_messages'] ?? 0) > 0): ?>
                                                <div class="unread-badge"><?php echo $conv['new_messages']; ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div class="quick-replies">
                            <h3>⚡ Quick Replies</h3>
                            <?php if (empty($quick_replies)): ?>
                                <p style="color:#666;font-size:13px;text-align:center;padding:10px;">
                                    No quick replies yet.
                                </p>
                            <?php else: ?>
                                <?php foreach ($quick_replies as $reply): ?>
                                    <div class="reply-option" onclick="useQuickReply(this)" 
                                         data-text="<?php echo htmlspecialchars($reply['message'] ?? ''); ?>">
                                        <?php if (!empty($reply['title'])): ?>
                                            <strong><?php echo htmlspecialchars($reply['title']); ?></strong> - 
                                        <?php endif; ?>
                                        <?php echo htmlspecialchars(substr($reply['message'] ?? '', 0, 60)); ?>
                                        <?php echo strlen($reply['message'] ?? '') > 60 ? '...' : ''; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <button class="add-reply-btn" onclick="openQuickReplyModal()">
                                ➕ Add Quick Reply
                            </button>
                        </div>
                    </div>

                    <div class="chat-area">
                        <?php if ($current_room_id && $current_customer): 
                            $is_customer_online = isCustomerOnline($current_customer_id);
                            $customer_name = $current_customer['full_name'] ?? $current_customer['email'] ?? 'Customer';
                            $customer_initials = getInitials($customer_name, $current_customer['email'] ?? '');
                        ?>
                            <div class="current-chat-header">
                                <div class="chat-user-info">
                                    <div class="chat-user-avatar"><?php echo $customer_initials; ?></div>
                                    <div class="chat-user-details">
                                        <h3><?php echo htmlspecialchars($customer_name); ?></h3>
                                        <p class="<?php echo $is_customer_online ? 'online' : 'offline'; ?>">
                                            <?php echo $is_customer_online ? '🟢 Online' : '⚫ Offline'; ?> | 
                                            Customer since <?php echo date('M Y', strtotime($current_customer['created_at'] ?? 'now')); ?>
                                        </p>
                                    </div>
                                </div>
                                <div class="chat-date">📅 <?php echo htmlspecialchars(date('m/d/Y', strtotime($current_conversation['last_message_at'] ?? 'now'))); ?>
                                <br><small><?php echo htmlspecialchars(date('h:i A', strtotime($current_conversation['last_message_at'] ?? 'now'))); ?></small>
                                </div>
                            </div>

                            <div class="messages-container" id="messagesContainer">
                                <?php if (empty($messages)): ?>
                                    <div class="empty-state">
                                        <div class="icon">💬</div>
                                        <h3>No messages yet</h3>
                                        <p>Start the conversation with <?php echo htmlspecialchars($customer_name); ?>!</p>
                                    </div>
                                <?php else: ?>
                                    <?php 
                                    $current_date = '';
                                    foreach ($messages as $msg): 
                                        $msg_date = date('M d, Y', strtotime($msg['created_at'] ?? $msg['sent_at'] ?? 'now'));
                                        if ($msg_date != $current_date) {
                                            $current_date = $msg_date;
                                            echo '<div class="date-separator"><span>' . $msg_date . '</span></div>';
                                        }
                                        $sender_class = ($msg['sender_type'] === 'seller') ? 'seller' : 'customer';
                                    ?>
                                        <div class="message-row <?php echo $sender_class; ?>" data-message-id="<?php echo $msg['id']; ?>">
                                            <div class="msg-bubble <?php echo $sender_class; ?>">
                                                <div class="msg-content">
                                                    <div class="msg-text"><?php echo nl2br(htmlspecialchars($msg['message_text'] ?? $msg['message'] ?? '')); ?></div>
                                                    <div class="msg-time">
                                                        <?php echo $msg['display_time'] ?? date('h:i A', strtotime($msg['created_at'] ?? $msg['sent_at'] ?? 'now')); ?>
                                                        <?php if ($msg['sender_type'] === 'seller'): ?>
                                                            <span class="msg-status <?php echo !empty($msg['is_read']) ? 'read' : 'sent'; ?>">
                                                                <?php echo !empty($msg['is_read']) ? '✓✓' : '✓'; ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>

                            <div class="typing-indicator" id="typingIndicator">
                                <?php echo htmlspecialchars($customer_name); ?> is typing...
                            </div>

                            <form method="POST" action="" class="message-input-container" id="messageForm">
                                <input type="hidden" name="room_id" value="<?php echo $current_room_id; ?>">
                                <div class="message-input-wrapper">
                                    <textarea 
                                        class="message-input" 
                                        name="message" 
                                        id="messageInput"
                                        placeholder="Type your message here... (Enter to send, Shift+Enter for new line)"
                                        rows="2"
                                        required
                                        maxlength="2000"
                                    ></textarea>
                                    <button type="submit" name="send_message" class="send-button" id="sendBtn">
                                        Send
                                    </button>
                                </div>
                                
                                <div class="chat-actions">
                                    <div class="action-buttons">
                                        <button type="button" class="action-btn" onclick="clearInput()">
                                            🗑️ Clear
                                        </button>
                                        <button type="button" class="action-btn" onclick="insertEmoji('😊')">😊</button>
                                        <button type="button" class="action-btn" onclick="insertEmoji('👍')">👍</button>
                                        <button type="button" class="action-btn" onclick="insertEmoji('🙏')">🙏</button>
                                        <button type="button" class="action-btn" onclick="insertEmoji('✅')">✅</button>
                                    </div>
                                    <div class="message-count">
                                        <span id="messageCount"><?php echo count($messages); ?> messages</span>
                                        <span id="charCount" style="margin-left:10px;color:#888;font-size:12px;"></span>
                                    </div>
                                </div>
                            </form>

                        <?php else: ?>
                            <div class="empty-state">
                                <div class="icon">💬</div>
                                <h3>No Conversation Selected</h3>
                                <p>Select a conversation from the list to start chatting.</p>
                                <p style="font-size:14px;margin-top:20px;color:#888;">
                                    Customers will appear here when they message you about your products.
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div style="text-align:center;color:rgba(255,255,255,0.6);font-size:13px;margin-top:15px;">
                🔒 All messages are stored securely. Auto-refreshes every 10 seconds.
            </div>
        </div>
    </div>

    <div id="quickReplyModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h3>⚡ Add Quick Reply</h3>
                <button class="close-modal" onclick="closeQuickReplyModal()">&times;</button>
            </div>
            <form method="POST" action="" id="quickReplyForm">
                <?php if ($current_room_id): ?>
                    <input type="hidden" name="room_id" value="<?php echo $current_room_id; ?>">
                <?php endif; ?>
                <div class="form-group">
                    <label>Quick Reply Text *</label>
                    <textarea name="reply_text" class="form-control" 
                              placeholder="e.g., Thank you for your order! We'll process it right away."
                              required maxlength="500"></textarea>
                </div>
                <div class="form-group">
                    <label>Shortcut (Optional)</label>
                    <input type="text" name="shortcut" class="form-control"
                           placeholder="e.g., thanks, shipping, price" maxlength="50">
                    <small style="color:#888;font-size:12px;">
                        Type /shortcut in chat to quickly insert this reply
                    </small>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeQuickReplyModal()">Cancel</button>
                    <button type="submit" name="add_quick_reply" class="btn btn-primary">💾 Save Quick Reply</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // =============================================
        // VARIABLES
        // =============================================
        let lastMessageId = <?php echo $last_message_id; ?>;
        let currentRoomId = <?php echo $current_room_id ? $current_room_id : 'null'; ?>;
        let pollInterval = null;
        let isTabActive = true;

        // =============================================
        // HAMBURGER MENU LOGIC
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.getElementById('sidebar');

            if (menuToggle && sidebar) {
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
                        if (window.innerWidth <= 1024 && sidebar) {
                            sidebar.classList.remove('active');
                            if(menuToggle) menuToggle.innerHTML = '☰';
                        }
                    });
                }
            });
            
            // Scroll to bottom on load
            scrollToBottom();

            // Message input handlers
            const messageInput = document.getElementById('messageInput');
            if (messageInput) {
                // Enter to send (Shift+Enter for new line)
                messageInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        const message = this.value.trim();
                        if (message) {
                            sendMessageAjax();
                        }
                    }
                });

                // Character count
                messageInput.addEventListener('input', function() {
                    updateCharCount();
                    checkShortcuts(this);
                    
                    // Auto-resize
                    this.style.height = 'auto';
                    this.style.height = Math.min(this.scrollHeight, 120) + 'px';
                });

                // Focus on load
                messageInput.focus();
            }

            // Prevent form default submit (use AJAX instead)
            const messageForm = document.getElementById('messageForm');
            if (messageForm) {
                messageForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const message = document.getElementById('messageInput').value.trim();
                    if (message) {
                        sendMessageAjax();
                    }
                });
            }

            // Auto-hide alert messages
            const alertMsg = document.getElementById('alertMessage');
            if (alertMsg) {
                setTimeout(function() {
                    alertMsg.style.opacity = '0';
                    alertMsg.style.transition = 'opacity 0.5s ease';
                    setTimeout(function() {
                        alertMsg.style.display = 'none';
                    }, 500);
                }, 4000);
            }

            // Start polling for new messages
            if (currentRoomId) {
                pollInterval = setInterval(pollNewMessages, 10000); // Every 10 seconds
            }

            // Track tab visibility
            document.addEventListener('visibilitychange', function() {
                isTabActive = !document.hidden;
                if (isTabActive && currentRoomId) {
                    pollNewMessages(); // Poll immediately when tab becomes active
                }
            });

            // Initialize character count
            updateCharCount();
        });

        // =============================================
        // SCROLL TO BOTTOM
        // =============================================
        function scrollToBottom() {
            const container = document.getElementById('messagesContainer');
            if (container) {
                container.scrollTop = container.scrollHeight;
            }
        }

        // =============================================
        // USE QUICK REPLY
        // =============================================
        function useQuickReply(element) {
            const text = element.getAttribute('data-text');
            const input = document.getElementById('messageInput');
            if (input && text) {
                input.value = text;
                input.focus();
                updateCharCount();
            }
        }

        // =============================================
        // INSERT EMOJI
        // =============================================
        function insertEmoji(emoji) {
            const input = document.getElementById('messageInput');
            if (input) {
                const start = input.selectionStart;
                const end = input.selectionEnd;
                input.value = input.value.substring(0, start) + emoji + input.value.substring(end);
                input.selectionStart = input.selectionEnd = start + emoji.length;
                input.focus();
                updateCharCount();
            }
        }

        // =============================================
        // CLEAR INPUT
        // =============================================
        function clearInput() {
            const input = document.getElementById('messageInput');
            if (input && input.value.trim()) {
                if (confirm('Clear your message?')) {
                    input.value = '';
                    input.focus();
                    updateCharCount();
                }
            }
        }

        // =============================================
        // CHARACTER COUNT
        // =============================================
        function updateCharCount() {
            const input = document.getElementById('messageInput');
            const counter = document.getElementById('charCount');
            if (input && counter) {
                const len = input.value.length;
                counter.textContent = len > 0 ? `${len}/2000` : '';
                counter.style.color = len > 1800 ? '#c62828' : '#888';
            }
        }

        // =============================================
        // QUICK REPLY MODAL
        // =============================================
        function openQuickReplyModal() {
            document.getElementById('quickReplyModal').style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }

        function closeQuickReplyModal() {
            document.getElementById('quickReplyModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        // =============================================
        // SHORTCUT DETECTION IN MESSAGE INPUT
        // =============================================
        function checkShortcuts(input) {
            const value = input.value;
            if (value.startsWith('/')) {
                const shortcut = value.substring(1).toLowerCase().trim();
                const quickReplies = document.querySelectorAll('.reply-option');
                
                quickReplies.forEach(reply => {
                    const text = reply.getAttribute('data-text');
                    const replyShortcut = reply.querySelector('strong');
                    
                    if (replyShortcut) {
                        const sc = replyShortcut.textContent.replace('/', '').toLowerCase().trim();
                        if (sc === shortcut && shortcut.length > 0) {
                            input.value = text;
                            updateCharCount();
                        }
                    }
                });
            }
        }

        // =============================================
        // POLL FOR NEW MESSAGES
        // =============================================
        function pollNewMessages() {
            if (!currentRoomId || !isTabActive) return;

            fetch(`?action=check_new_messages&room_id=${currentRoomId}&last_id=${lastMessageId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.messages && data.messages.length > 0) {
                        const container = document.getElementById('messagesContainer');
                        if (!container) return;

                        // Remove empty state if exists
                        const emptyState = container.querySelector('.empty-state');
                        if (emptyState) emptyState.remove();

                        data.messages.forEach(msg => {
                            const senderClass = msg.sender_type === 'seller' ? 'seller' : 'customer';
                            const statusHtml = msg.sender_type === 'seller' 
                                ? `<span class="msg-status ${msg.is_read ? 'read' : 'sent'}">${msg.is_read ? '✓✓' : '✓'}</span>` 
                                : '';

                            const msgHtml = `
                                <div class="message-row ${senderClass}" data-message-id="${msg.id}">
                                    <div class="msg-bubble ${senderClass}">
                                        <div class="msg-content">
                                            <div class="msg-text">${escapeHtml(msg.message_text).replace(/\n/g, '<br>')}</div>
                                            <div class="msg-time">
                                                ${msg.display_time || ''}
                                                ${statusHtml}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            `;

                            container.insertAdjacentHTML('beforeend', msgHtml);
                            lastMessageId = Math.max(lastMessageId, parseInt(msg.id));
                        });

                        scrollToBottom();

                        // Update message count
                        const countEl = document.getElementById('messageCount');
                        if (countEl) {
                            const currentCount = parseInt(countEl.textContent) || 0;
                            countEl.textContent = (currentCount + data.messages.length) + ' messages';
                        }

                        // Mark as read if customer messages
                        const hasCustomerMsg = data.messages.some(m => m.sender_type === 'customer');
                        if (hasCustomerMsg) {
                            fetch(`?action=mark_as_read&room_id=${currentRoomId}`);
                        }
                    }
                })
                .catch(err => console.log('Poll error:', err));
        }

        // Escape HTML
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // =============================================
        // SEND MESSAGE VIA AJAX (OPTIONAL ENHANCEMENT)
        // =============================================
        function sendMessageAjax() {
            const input = document.getElementById('messageInput');
            const sendBtn = document.getElementById('sendBtn');
            const message = input.value.trim();

            if (!message || !currentRoomId) return;

            sendBtn.disabled = true;
            sendBtn.innerHTML = '⏳ Sending...';

            fetch('?action=send_message', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ room_id: currentRoomId, message: message })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const container = document.getElementById('messagesContainer');
                    const emptyState = container.querySelector('.empty-state');
                    if (emptyState) emptyState.remove();

                                        const msgHtml = `
                        <div class="message-row seller" data-message-id="${data.message.id}">
                            <div class="msg-bubble seller">
                                <div class="msg-content">
                                    <div class="msg-text">${escapeHtml(data.message.message_text)}</div>
                                    <div class="msg-time">
                                        ${data.message.display_time}
                                        <span class="msg-status sent">✓</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;

                    container.insertAdjacentHTML('beforeend', msgHtml);
                    lastMessageId = Math.max(lastMessageId, parseInt(data.message.id));
                    
                    input.value = '';
                    updateCharCount();
                    scrollToBottom();

                    // Update message count
                    const countEl = document.getElementById('messageCount');
                    if (countEl) {
                        const currentCount = parseInt(countEl.textContent) || 0;
                        countEl.textContent = (currentCount + 1) + ' messages';
                    }
                } else {
                    alert('Failed to send message: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(err => {
                console.error('Send error:', err);
                alert('Failed to send message. Please try again.');
            })
            .finally(() => {
                sendBtn.disabled = false;
                sendBtn.innerHTML = '✉️ Send';
                input.focus();
            });
        }

        // =============================================
        // MODAL HANDLERS
        // =============================================
        window.addEventListener('click', function(event) {
            const modal = document.getElementById('quickReplyModal');
            if (event.target === modal) {
                closeQuickReplyModal();
            }
        });

        // =============================================
        // KEYBOARD SHORTCUTS
        // =============================================
        document.addEventListener('keydown', function(e) {
            // Escape to close modal
            if (e.key === 'Escape') {
                closeQuickReplyModal();
            }

            // Ctrl+/ to open quick reply modal
            if ((e.ctrlKey || e.metaKey) && e.key === '/') {
                e.preventDefault();
                openQuickReplyModal();
            }

            // Ctrl+Enter to send (alternative)
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                const message = document.getElementById('messageInput');
                if (message && message.value.trim()) {
                    sendMessageAjax();
                }
            }
        });

        // =============================================
        // LOGOUT HANDLER
        // =============================================
        document.getElementById('logoutBtn').addEventListener('click', function(e) {
            e.preventDefault();
            if (confirm('Are you sure you want to logout?')) {
                // Stop polling before logout
                if (pollInterval) clearInterval(pollInterval);
                window.location.href = '../Auth/logout.php';
            }
        });

        // =============================================
        // NOTIFICATION SOUND (OPTIONAL)
        // =============================================
        function playNotificationSound() {
            try {
                const audio = new Audio('data:audio/wav;base64,UklGRnoGAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQoGAACBhYqFbF1fdH2JkYuDe3N1fYOJi4eDfXl5fYGFh4WDgX99fX+BgYGBgYF/f39/gYGBgYGBf39/f4GBgYGBgX9/f3+BgQ==');
                audio.volume = 0.3;
                audio.play().catch(() => {});
            } catch(e) {}
        }

        // =============================================
        // CLEANUP ON PAGE UNLOAD
        // =============================================
        window.addEventListener('beforeunload', function() {
            if (pollInterval) {
                clearInterval(pollInterval);
            }
        });
    </script>
</body>
</html>