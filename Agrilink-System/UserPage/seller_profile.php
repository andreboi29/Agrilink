<?php
// =============================================
// AGRILINK - SELLER STOREFRONT PROFILE (FIXED)
// File: /UserPage/seller_profile.php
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
$seller_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// =============================================
// CUSTOM FUNCTIONS TO BYPASS DATABASE.PHP
// =============================================
if (!function_exists('page_get_seller_info')) {
    function page_get_seller_info($id) {
        // Grab directly from users table to prevent crashes
        return db_select_one("SELECT * FROM users WHERE id = ?", [$id]);
    }
}

if (!function_exists('page_get_seller_inventory')) {
    function page_get_seller_inventory($id) {
        // Simple query that won't crash
        $sql = "SELECT p.*, COALESCE(c.name, 'Uncategorized') as category_name, u.full_name as seller_name 
                FROM products p 
                LEFT JOIN categories c ON p.category_id = c.id 
                LEFT JOIN users u ON p.seller_id = u.id 
                WHERE p.seller_id = ? AND p.status = 'active'
                ORDER BY p.created_at DESC";
        return db_select($sql, [$id]) ?: [];
    }
}

// Fetch the seller profile data using our custom function
$profile = page_get_seller_info($seller_id);

// If seller doesn't exist, send them back to the home page
if (!$profile) {
    header('Location: User_platform.php');
    exit();
}

// Fetch seller ratings and their active products
$products = page_get_seller_inventory($seller_id);

// Safe Rating Fetch
try {
    $rating_data = db_select_one("SELECT AVG(rating) as avg_rating, COUNT(*) as total_reviews FROM reviews WHERE seller_id = ?", [$seller_id]);
    $avg_rating = round(floatval($rating_data['avg_rating'] ?? 0), 1);
    $total_reviews = intval($rating_data['total_reviews'] ?? 0);
} catch (Exception $e) {
    $avg_rating = 0;
    $total_reviews = 0;
}

// Format display variables
$store_name = $profile['full_name'] ?? 'Unknown Store';
$profile_image = get_profile_image_url($profile['profile_image'] ?? null);
$member_since = date('F Y', strtotime($profile['created_at'] ?? 'now'));
$total_products = count($products);

// Render Head
echo render_buyer_head($store_name . ' - AgriLink');
?>

<style>
    body {
        background: #f9fff7; /* Matched to theme */
        color: #333;
    }

    .store-container {
        max-width: 1200px;
        margin: 40px auto;
        padding: 0 20px;
    }
    
    .breadcrumb {
        margin-bottom: 20px;
        font-size: 14px;
        color: #888;
    }
    .breadcrumb a {
        color: #305f2a; /* Matched theme green */
        text-decoration: none;
        font-weight: 500;
    }
    .breadcrumb a:hover { text-decoration: underline; color: #2d501f; }

    /* Store Header/Banner */
    .store-header {
        background: white;
        border-radius: 15px; /* Matched radius */
        padding: 30px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.08); /* Matched shadow */
        display: flex;
        align-items: center;
        gap: 30px;
        margin-bottom: 30px;
        position: relative;
        overflow: hidden;
    }
    
    .store-header::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 60px;
        background: linear-gradient(to right, #305f2a, #8AA24A); /* Matched gradient */
        z-index: 0;
    }

    .store-avatar {
        width: 120px;
        height: 120px;
        border-radius: 50%;
        border: 5px solid white;
        background: #f0f0f0;
        object-fit: cover;
        box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        position: relative;
        z-index: 1;
    }

    .store-details {
        flex: 1;
        position: relative;
        z-index: 1;
        padding-top: 20px; 
    }

    .store-name {
        font-size: 28px;
        font-weight: 700;
        color: #2d501f; /* Matched dark green */
        margin-bottom: 5px;
    }

    .store-meta {
        display: flex;
        gap: 20px;
        color: #666;
        font-size: 14px;
        margin-bottom: 15px;
        flex-wrap: wrap;
    }

    .store-meta-item {
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .store-actions {
        position: relative;
        z-index: 1;
        padding-top: 20px;
    }
    
    .btn-message {
        background: #fff;
        color: #305f2a;
        border: 2px solid #305f2a;
        padding: 10px 20px;
        border-radius: 8px;
        font-weight: 600;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.3s ease;
    }
    
    .btn-message:hover {
        background: #305f2a;
        color: #fff;
        transform: translateY(-2px);
    }

    .section-title {
        font-size: 20px;
        color: #2d501f;
        margin-bottom: 20px;
        border-bottom: 2px solid #305f2a;
        padding-bottom: 10px;
        display: inline-block;
        font-weight: 700;
    }

    /* ========================================= */
    /* RESPONSIVE MOBILE CSS FIXES START HERE    */
    /* ========================================= */
    @media (max-width: 1024px) {
        .store-container { margin: 20px auto; }
    }

    @media (max-width: 768px) {
        /* Fix the custom inline nav for mobile */
        .custom-nav {
            flex-wrap: wrap !important;
            justify-content: center !important;
            padding: 15px !important;
            gap: 12px !important;
        }
        /* Overriding the inline 200px style for mobile */
        .custom-nav .logo-img {
            height: 50px !important;
            width: auto !important;
            margin-bottom: 5px;
            display: block;
            margin-right: 0 !important;
        }
        .custom-nav a {
            font-size: 14px !important;
            margin: 0 5px;
        }

        .store-header { flex-direction: column; text-align: center; gap: 15px; }
        .store-meta { justify-content: center; }
        .store-details, .store-actions { padding-top: 0; }
    }

    @media (max-width: 480px) {
        .custom-nav { flex-direction: column !important; align-items: center !important; }
        .custom-nav .logo-img { margin-bottom: 10px; }
        
        .store-container { padding: 0 15px; }
        .store-meta { flex-direction: column; gap: 8px; align-items: center; }
        .store-avatar { width: 100px; height: 100px; }
        .store-name { font-size: 24px; }
        .btn-message { width: 100%; justify-content: center; }
    }
    /* ========================================= */
    /* RESPONSIVE MOBILE CSS FIXES END HERE      */
    /* ========================================= */
</style>

<div class="custom-nav" style="background: #8AA24A; padding: 12px 30px; box-shadow: 0 2px 15px rgba(0,0,0,0.1); display: flex; gap: 20px; align-items: center;">
    <img src="../pictures/agrilink.png" alt="AgriLink Logo" class="logo-img" style="height: 50px; width: auto; object-fit: contain; margin-right: auto;">
    <a href="User_platform.php" style="text-decoration: none; color: white; font-weight: 500;">Home</a>
    <a href="vegetables.php" style="text-decoration: none; color: white; font-weight: 500;">Vegetables</a>
    <a href="fruits.php" style="text-decoration: none; color: white; font-weight: 500;">Fruits</a>
    <a href="MyOrder.php" style="text-decoration: none; color: white; font-weight: 500;">My Orders</a>
    <a href="cart.php" style="text-decoration: none; color: white; font-size: 20px;"><i class="fas fa-shopping-cart"></i></a>
</div>

<div class="store-container">
    <div class="breadcrumb">
        <a href="User_platform.php">Home</a> > 
        <span>Store Profile</span>
    </div>

    <div class="store-header">
        <img src="<?= htmlspecialchars($profile_image) ?>" alt="<?= htmlspecialchars($store_name) ?>" class="store-avatar">
        
        <div class="store-details">
            <h1 class="store-name"><?= htmlspecialchars($store_name) ?></h1>
            
            <div class="store-meta">
                <div class="store-meta-item">
                    <i class="fas fa-star" style="color: #f9a825;"></i>
                    <span><strong><?= number_format($avg_rating, 1) ?></strong>/5.0 (<?= $total_reviews ?> Reviews)</span>
                </div>
                <div class="store-meta-item">
                    <i class="fas fa-box" style="color: #305f2a;"></i>
                    <span><strong><?= $total_products ?></strong> Active Products</span>
                </div>
                <div class="store-meta-item">
                    <i class="fas fa-calendar-alt" style="color: #305f2a;"></i>
                    <span>Joined <?= $member_since ?></span>
                </div>
                <?php if(!empty($profile['address'])): ?>
                <div class="store-meta-item">
                    <i class="fas fa-map-marker-alt" style="color: #f44336;"></i>
                    <span><?= htmlspecialchars($profile['address']) ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="store-actions">
            <a href="chat.php" class="btn-message">
                <i class="fas fa-comment-dots"></i> Message Seller
            </a>
        </div>
    </div>

    <div class="store-products">
        <h2 class="section-title">All Products from <?= htmlspecialchars($store_name) ?></h2>
        
        <?php if(empty($products)): ?>
            <div class="empty-state" style="background: white; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.08); text-align:center; padding:60px 20px;">
                <div class="empty-state-icon" style="font-size: 64px; margin-bottom: 20px;">📦</div>
                <h3 style="color: #2d501f; font-size: 24px; margin-bottom: 10px;">No Products Available</h3>
                <p style="color:#666; font-size: 16px;">This seller doesn't have any active products at the moment.</p>
            </div>
        <?php else: ?>
            <div class="product-grid">
                <?php 
                foreach($products as $product) {
                    echo render_product_card($product, false); 
                }
                ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php echo render_buyer_footer(); ?>