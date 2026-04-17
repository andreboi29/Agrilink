<?php
// =============================================
// AGRILINK - PRODUCT DETAIL PAGE
// File: /UserPage/product_detail.php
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
$product_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch the product
$product = get_product($product_id);

// If product doesn't exist or isn't active, send them back
if (!$product || $product['status'] !== 'active') {
    header('Location: User_platform.php');
    exit();
}

// Fetch reviews for this product
$reviews = get_product_reviews($product_id);
$rating_data = get_product_rating($product_id);

// Format variables
$image = get_product_image_url($product['image'] ?? null);
$price = format_price($product['price']);
$stock_status = get_stock_status($product['stock']);
$is_wishlisted = is_in_wishlist($user_id, $product_id);

// Render Head
echo render_buyer_head($product['name']);
?>

<style>
    body {
        background: #f9fff7; /* Matched to cart/checkout/fruits */
        color: #333;
    }

    .product-detail-container {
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
        color: #305f2a; /* Matched to theme */
        text-decoration: none;
        font-weight: 500;
    }
    .breadcrumb a:hover { text-decoration: underline; color: #2d501f; }

    .product-main {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 40px;
        background: white;
        padding: 30px;
        border-radius: 15px; /* Softer border radius to match others */
        box-shadow: 0 5px 20px rgba(0,0,0,0.08); /* Matched shadow */
        margin-bottom: 30px;
    }

    .product-gallery img {
        width: 100%;
        border-radius: 12px;
        object-fit: cover;
        max-height: 500px;
        border: 1px solid #f0f0f0;
    }

    .product-info h1 {
        font-size: 28px;
        color: #2d501f; /* Matched dark green title */
        margin-bottom: 10px;
        font-weight: 700;
    }

    .product-meta {
        display: flex;
        gap: 15px;
        align-items: center;
        margin-bottom: 20px;
        padding-bottom: 20px;
        border-bottom: 1px solid #e8f0e6; /* Matched subtle border */
    }

    .price-block {
        margin-bottom: 25px;
    }
    .price-block .price {
        font-size: 32px;
        font-weight: 700;
        color: #305f2a; /* Matched theme green */
    }
    .price-block .unit {
        color: #888;
        font-size: 16px;
    }

    .description {
        line-height: 1.6;
        color: #555;
        margin-bottom: 30px;
    }

    .action-box {
        background: #f8faf7; /* Matched soft background box */
        padding: 20px;
        border-radius: 10px;
        border: 1px solid #e8f0e6;
        margin-bottom: 30px;
    }

    .qty-selector {
        display: flex;
        align-items: center;
        gap: 15px;
        margin-bottom: 20px;
    }
    .qty-selector input {
        width: 80px;
        padding: 10px;
        border: 2px solid #e0e0e0;
        border-radius: 6px;
        text-align: center;
        font-size: 16px;
        font-weight: 600;
        color: #333;
        transition: border-color 0.3s;
    }
    .qty-selector input:focus {
        border-color: #305f2a;
        outline: none;
    }

    .button-group {
        display: flex;
        gap: 10px;
    }
    .btn-large {
        padding: 15px 30px;
        font-size: 16px;
        font-weight: 600;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.3s ease;
        flex: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }
    
    .btn-primary {
        background: #305f2a;
        color: white;
        border: none;
    }
    .btn-primary:hover {
        background: #2d501f;
        transform: translateY(-2px);
    }
    .btn-primary:disabled {
        background: #ccc;
        cursor: not-allowed;
        transform: none;
    }

    .btn-outline {
        background: white;
        color: #305f2a;
        border: 2px solid #305f2a;
    }
    .btn-outline:hover {
        background: #f8faf7;
        transform: translateY(-2px);
    }

    .seller-card {
        display: flex;
        align-items: center;
        gap: 15px;
        padding: 15px;
        border: 1px solid #e0e0e0;
        border-radius: 10px;
        transition: all 0.2s;
        text-decoration: none;
        color: inherit;
        background: white;
    }
    .seller-card:hover {
        border-color: #305f2a;
        background: #fafffe;
        box-shadow: 0 2px 8px rgba(48,95,42,0.1);
    }
    .seller-avatar {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background: #305f2a; /* Matched theme green */
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
    }

    /* Reviews Section */
    .reviews-section {
        background: white;
        padding: 30px;
        border-radius: 15px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.08);
    }
    .review-item {
        border-bottom: 1px solid #f5f5f5;
        padding: 20px 0;
    }
    .review-item:last-child { border-bottom: none; }
    .review-header {
        display: flex;
        justify-content: space-between;
        margin-bottom: 10px;
    }
    .reviewer-name { font-weight: 600; color: #333; }
    .review-date { color: #888; font-size: 13px; }
    .review-stars { color: #f9a825; margin-bottom: 10px; }

    /* ========================================= */
    /* RESPONSIVE MOBILE CSS FIXES START HERE    */
    /* ========================================= */
    @media (max-width: 1024px) {
        .product-detail-container { margin: 20px auto; }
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
        }
        .custom-nav a {
            font-size: 14px !important;
            margin: 0 5px;
        }
        
        .product-main { 
            grid-template-columns: 1fr; 
            padding: 20px;
            gap: 20px;
        }
        .button-group { flex-direction: column; }
        .product-info h1 { font-size: 24px; }
        .price-block .price { font-size: 26px; }
        .product-meta { flex-wrap: wrap; gap: 10px; padding-bottom: 15px; }
    }

    @media (max-width: 480px) {
        .custom-nav { flex-direction: column !important; align-items: center !important; }
        .custom-nav .logo-img { margin-bottom: 10px; }
        
        .product-detail-container { padding: 0 15px; }
        .product-main { padding: 15px; border-radius: 8px; }
        .action-box { padding: 15px; }
        .qty-selector { flex-direction: column; align-items: flex-start; gap: 10px; }
        .qty-selector input { width: 100%; }
        
        .reviews-section { padding: 15px; }
        .review-header { flex-direction: column; gap: 5px; align-items: flex-start; }
    }
    /* ========================================= */
    /* RESPONSIVE MOBILE CSS FIXES END HERE      */
    /* ========================================= */
</style>

<div class="custom-nav" style="background: #8AA24A; padding: 12px 30px; box-shadow: 0 2px 15px rgba(0,0,0,0.1); display: flex; gap: 20px; align-items: center;">
    <img src="../pictures/agrilink.png" alt="AgriLink Logo" class="logo-img" style="height: 50px; width: auto; object-fit: contain;">
    <a href="User_platform.php" style="text-decoration: none; color: white; font-weight: 500;">Home</a>
    <a href="vegetables.php" style="text-decoration: none; color: white; font-weight: 500;">Vegetables</a>
    <a href="fruits.php" style="text-decoration: none; color: white; font-weight: 500;">Fruits</a>
    <a href="MyOrder.php" style="text-decoration: none; color: white; font-weight: 500;">My Orders</a>
    <a href="cart.php" style="text-decoration: none; color: white; font-size: 20px; margin-left: auto;"><i class="fas fa-shopping-cart"></i></a>
</div>

<div class="product-detail-container">
    
    <div class="breadcrumb">
        <a href="User_platform.php">Home</a> > 
        <a href="<?= htmlspecialchars($product['category_name']) == 'Fruits' ? 'fruits.php' : 'vegetables.php' ?>">
            <?= htmlspecialchars($product['category_name'] ?? 'Category') ?>
        </a> > 
        <span><?= htmlspecialchars($product['name']) ?></span>
    </div>

    <div class="product-main">
        <div class="product-gallery">
            <img src="<?= htmlspecialchars($image) ?>" alt="<?= htmlspecialchars($product['name']) ?>" onerror="this.src='../assets/images/default-product.png'">
        </div>

        <div class="product-info">
            <h1><?= htmlspecialchars($product['name']) ?></h1>
            
            <div class="product-meta">
                <span class="stars" style="color:#f9a825;">
                    <?= str_repeat('⭐', round($rating_data['avg_rating'])) ?><?= str_repeat('☆', 5 - round($rating_data['avg_rating'])) ?>
                </span>
                <span style="color:#888;"><?= $rating_data['total_reviews'] ?> Reviews</span>
                <span style="color:#ddd;">|</span>
                <span class="stock-badge badge-<?= $stock_status['class'] ?>" style="background: rgba(48,95,42,0.1); color: #305f2a; padding: 4px 12px; border-radius: 12px; font-weight: 600; font-size: 13px;">
                    <?= $product['stock'] ?> <?= htmlspecialchars($product['unit']) ?> Available
                </span>
                <?php if($product['is_organic']): ?>
                    <span class="organic-badge" style="position:static; background: #305f2a; color: white; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 600;">🌿 Organic</span>
                <?php endif; ?>
            </div>

            <div class="price-block">
                <span class="price"><?= $price ?></span>
                <span class="unit">per <?= htmlspecialchars($product['unit']) ?></span>
            </div>

            <div class="description">
                <strong style="color: #2d501f;">Description:</strong><br>
                <?= nl2br(htmlspecialchars($product['description'] ?? 'No description provided.')) ?>
            </div>

            <div class="action-box">
                <div class="qty-selector">
                    <label style="font-weight:600; color: #2d501f;">Quantity:</label>
                    <input type="number" id="buyQty" value="<?= $product['min_order'] ?>" min="<?= $product['min_order'] ?>" max="<?= $product['stock'] ?>">
                </div>
                
                <div class="button-group">
                    <button class="btn btn-primary btn-large" onclick="addCustomQtyToCart(<?= $product['id'] ?>)" <?= $product['stock'] <= 0 ? 'disabled' : '' ?>>
                        <i class="fas fa-cart-plus"></i> Add to Cart
                    </button>
                    <button class="btn btn-outline btn-large" onclick="toggleWishlist(<?= $product['id'] ?>)" data-wishlist="<?= $product['id'] ?>">
                        <i class="fas fa-heart" style="<?= $is_wishlisted ? 'color:#ff5252;' : '' ?>"></i> 
                        <?= $is_wishlisted ? 'Saved' : 'Save' ?>
                    </button>
                </div>
            </div>

            <h4 style="margin-bottom:10px; color:#2d501f;">Sold By:</h4>
            <a href="seller_profile.php?id=<?= $product['seller_id'] ?>" class="seller-card">
                <div class="seller-avatar">
                    <i class="fas fa-store"></i>
                </div>
                <div>
                    <div style="font-weight:600; font-size:16px; color: #2d501f;"><?= htmlspecialchars($product['seller_name']) ?></div>
                    <div style="font-size:12px; color:#888;">Click to view store and all products &rarr;</div>
                </div>
            </a>
        </div>
    </div>

    <div class="reviews-section">
        <h2 style="margin-bottom:20px; border-bottom:2px solid #305f2a; padding-bottom:10px; display:inline-block; color: #2d501f;">Product Reviews</h2>
        
        <?php if(empty($reviews)): ?>
            <p style="color:#888;">No reviews yet for this product.</p>
        <?php else: ?>
            <?php foreach($reviews as $review): ?>
                <div class="review-item">
                    <div class="review-header">
                        <span class="reviewer-name"><i class="fas fa-user-circle"></i> <?= htmlspecialchars($review['buyer_name']) ?></span>
                        <span class="review-date"><?= format_date($review['created_at']) ?></span>
                    </div>
                    <div class="review-stars">
                        <?= str_repeat('⭐', $review['rating']) ?><?= str_repeat('☆', 5 - $review['rating']) ?>
                    </div>
                    <p style="color:#555; margin:0;"><?= nl2br(htmlspecialchars($review['comment'])) ?></p>
                    
                    <?php if(!empty($review['reply'])): ?>
                        <div style="margin-top:10px; padding:10px; background:#f8faf7; border-left:3px solid #305f2a; border-radius:4px;">
                            <strong style="font-size:12px; color:#305f2a;">Seller Reply:</strong>
                            <p style="font-size:13px; margin:5px 0 0 0; color: #555;"><?= nl2br(htmlspecialchars($review['reply'])) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
// Custom Add to Cart function that reads the quantity input
function addCustomQtyToCart(productId) {
    const qtyInput = document.getElementById('buyQty');
    const quantity = parseInt(qtyInput.value) || 1;
    
    // Check stock limit
    const maxStock = parseInt(qtyInput.getAttribute('max'));
    if (quantity > maxStock) {
        alert('Cannot add more than available stock (' + maxStock + ')');
        return;
    }
    
    // Call the original addToCart function from helpers.php
    addToCart(productId, quantity);
}
</script>

<?php echo render_buyer_footer(); ?>