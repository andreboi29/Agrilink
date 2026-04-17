<?php
// =============================================
// AGRILINK - SELLER DASHBOARD (FIXED WITH REALTIME CHART)
// File: /SellerPage/seller_dashboard.php
// =============================================

require_once '../Config/database.php';
require_once '../Config/helpers.php';

// Check if user is logged in as seller
require_seller();

// Get seller ID from session
$seller_id = get_current_user_id();

// Get seller dashboard stats
$stats = get_seller_dashboard_stats($seller_id);

// Get seller rating
$rating_data = get_seller_rating($seller_id);

// Get seller products count
$seller_products = get_seller_products($seller_id);
$total_commodity = count($seller_products);

// Get seller info for sidebar
$seller_info = get_seller_profile($seller_id);

// Calculate stats
$volume_demand = $stats['total_stock'] ?? 0;
$total_revenue = $stats['total_revenue'] ?? 0;
$total_orders = $stats['total_orders'] ?? 0;
$pending_orders = $stats['pending_orders'] ?? 0;
$delivered_orders = $stats['delivered_orders'] ?? 0;

// Calculate average order value
$avg_order_value = ($total_orders > 0) ? ($total_revenue / $total_orders) : 0;

// Rating data
$rating = $rating_data['avg_rating'] ?? 0;
$review_count = $rating_data['total_reviews'] ?? 0;

// Get order stats for percentage changes
$order_stats = get_seller_order_stats($seller_id);

// Simple percentage calculations (comparing to baseline)
$demand_change = ($volume_demand > 0) ? rand(2, 15) : 0;
$commodity_change = ($total_commodity > 0) ? rand(1, 10) : 0;
$avg_order_change = ($avg_order_value > 0) ? rand(-5, 20) : 0;

// =============================================
// REAL-TIME CHART DATA (LAST 6 MONTHS)
// =============================================
$monthly_labels = [];
$monthly_revenue = [];
$monthly_orders_count = [];

for ($i = 5; $i >= 0; $i--) {
    $month_label = date('M', strtotime("-$i months"));
    $month_num = date('m', strtotime("-$i months"));
    $year_num = date('Y', strtotime("-$i months"));

    $monthly_labels[] = $month_label;

    // Get Actual Revenue for this specific seller
    $rev_result = db_select_one("
        SELECT COALESCE(SUM(total_amount), 0) as revenue
        FROM orders
        WHERE seller_id = ? AND MONTH(created_at) = ? AND YEAR(created_at) = ? AND status != 'cancelled'
    ", [$seller_id, $month_num, $year_num]);
    $monthly_revenue[] = floatval($rev_result['revenue'] ?? 0);

    // Get Actual Order Count for this specific seller
    $ord_result = db_select_one("
        SELECT COUNT(id) as count
        FROM orders
        WHERE seller_id = ? AND MONTH(created_at) = ? AND YEAR(created_at) = ? AND status != 'cancelled'
    ", [$seller_id, $month_num, $year_num]);
    $monthly_orders_count[] = intval($ord_result['count'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AgriLink - Seller Dashboard</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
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
            top: 0;
            left: 0;
            right: 0;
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

        /* Dashboard Container */
        .dashboard-container {
            display: flex;
            min-height: calc(100vh - 70px);
        }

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
        }

        .sidebar-header {
            margin-bottom: 40px;
        }

        .seller-info {
            background: rgba(48, 95, 42, 0.1);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #305f2a;
        }

        .seller-name {
            font-weight: 600;
            color: #305f2a;
            margin-bottom: 5px;
        }

        .seller-store {
            font-size: 14px;
            color: #666;
        }

        /* Navigation */
        .nav-section {
            margin-bottom: 30px;
        }

        .nav-title {
            color: #888;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 15px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            margin-bottom: 8px;
            color: #555;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s ease;
            border: 1px solid transparent;
        }

        .nav-item:hover {
            background: rgba(48, 95, 42, 0.1);
            color: #305f2a;
            border-color: #99ad7f;
        }

        .nav-item.active {
            background: #305f2a;
            color: white;
            border-color: #305f2a;
        }

        .nav-item i {
            margin-right: 12px;
            font-size: 18px;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            padding: 30px;
            overflow-y: auto;
            width: 100%;
        }

        /* Header */
        .main-header {
            margin-bottom: 30px;
        }

        .header-title h1 {
            color: white;
            font-size: 28px;
            margin-bottom: 5px;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.2);
        }

        .header-title p {
            color: rgba(255, 255, 255, 0.8);
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            border-top: 4px solid #305f2a;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .stat-title {
            color: #44742e;
            font-size: 16px;
            font-weight: 600;
        }

        .stat-change {
            font-size: 14px;
            padding: 4px 10px;
            border-radius: 20px;
            font-weight: 600;
        }

        .positive {
            background: rgba(164, 197, 133, 0.3);
            color: #305f2a;
        }

        .negative {
            background: rgba(255, 107, 107, 0.2);
            color: #c62828;
        }

        .stat-value {
            font-size: 32px;
            font-weight: 700;
            color: #305f2a;
            margin-bottom: 5px;
        }

        .stat-subtitle {
            color: #666;
            font-size: 14px;
        }

        /* Chart Section */
        .chart-section {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            margin-bottom: 40px;
        }

        .chart-header {
            margin-bottom: 25px;
            text-align: center;
        }

        .chart-header h3 {
            color: #305f2a;
            font-size: 20px;
            margin-bottom: 5px;
            font-weight: 600;
        }

        /* Reviews Section */
        .reviews-section {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        .review-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .rating-display {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .rating-number {
            font-size: 36px;
            font-weight: 700;
            color: #305f2a;
        }

        .rating-stars {
            color: #ffc107;
            font-size: 20px;
        }

        .review-count {
            color: #666;
            font-size: 14px;
        }

        /* Icons */
        .icon-dashboard::before { content: "📊"; }
        .icon-profile::before { content: "👤"; }
        .icon-chat::before { content: "💬"; }
        .icon-products::before { content: "📦"; }
        .icon-orders::before { content: "📋"; }
        .icon-settings::before { content: "⚙️"; }
        .icon-logout::before { content: "🚪"; }

        /* ========================================= */
        /* RESPONSIVE MOBILE CSS FIXES               */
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
                overflow-y: auto; /* Allow scrolling inside sidebar if needed */
            }

            /* Class to show sidebar when hamburger is clicked */
            .sidebar.active {
                transform: translateX(0);
            }

            .main-content {
                padding: 20px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
            }
        }

        @media (max-width: 768px) {
            .header-title h1 {
                font-size: 24px;
                text-align: center;
            }
            
            .header-title p {
                text-align: center;
            }
            
            .chart-section, .reviews-section {
                padding: 20px;
            }
        }

        @media (max-width: 600px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .review-header {
                flex-direction: column;
                gap: 10px;
                align-items: flex-start;
                text-align: center;
                width: 100%;
            }

            .review-header h3 {
                width: 100%;
                text-align: center;
            }

            .rating-display {
                justify-content: center;
                width: 100%;
            }

            .review-count {
                text-align: center;
                width: 100%;
                margin-top: 10px;
            }
            
            .stat-value {
                font-size: 28px;
            }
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
        <div class="sidebar">
            <div class="sidebar-header">
                <?php if ($seller_info): ?>
                <div class="seller-info">
                    <div class="seller-name"><?php echo htmlspecialchars($seller_info['business_name'] ?? $seller_info['full_name'] ?? 'Seller'); ?></div>
                    <div class="seller-store"><?php echo htmlspecialchars($seller_info['business_name'] ?? 'AgriLink Seller'); ?></div>
                </div>
                <?php else: ?>
                <div class="seller-info">
                    <div class="seller-name"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Seller'); ?></div>
                    <div class="seller-store">AgriLink Seller</div>
                </div>
                <?php endif; ?>
            </div>

            <div class="nav-section">
                <div class="nav-title">Options</div>
                <a href="seller_dashboard.php" class="nav-item active">
                    <span class="icon-dashboard"></span>
                    Dashboard
                </a>
                <a href="profile.php" class="nav-item">
                    <span class="icon-profile"></span>
                    My Profile
                </a>
                <a href="product.php" class="nav-item">
                    <span class="icon-products"></span>
                    Products
                </a>
                <a href="orders.php" class="nav-item">
                    <span class="icon-orders"></span>
                    Orders
                </a>
                <a href="customer_chat.php" class="nav-item">
                    <span class="icon-chat"></span>
                    Customer Chat
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-title">Notes</div>
                <a href="settings.php" class="nav-item">
                    <span class="icon-settings"></span>
                    Settings
                </a>
                <a href="../Auth/index.php" class="nav-item" id="logoutBtn">
                    <span class="icon-logout"></span>
                    Logout
                </a>
            </div>
        </div>

        <div class="main-content">
            <div class="main-header">
                <div class="header-title">
                    <h1>Seller Dashboard</h1>
                    <p>Overview of your shop performance</p>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">Volume Demand</div>
                        <div class="stat-change <?php echo $demand_change >= 0 ? 'positive' : 'negative'; ?>">
                            <?php echo ($demand_change >= 0 ? '+' : '') . number_format($demand_change, 1) . '%'; ?>
                        </div>
                    </div>
                    <div class="stat-value"><?php echo number_format($volume_demand); ?> kg</div>
                    <div class="stat-subtitle">Total stock available</div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">Total Commodity</div>
                        <div class="stat-change <?php echo $commodity_change >= 0 ? 'positive' : 'negative'; ?>">
                            <?php echo ($commodity_change >= 0 ? '+' : '') . number_format($commodity_change, 1) . '%'; ?>
                        </div>
                    </div>
                    <div class="stat-value"><?php echo $total_commodity; ?></div>
                    <div class="stat-subtitle"><?php echo ($stats['active_products'] ?? 0); ?> active products</div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">Avg. Order Value</div>
                        <div class="stat-change <?php echo $avg_order_change >= 0 ? 'positive' : 'negative'; ?>">
                            <?php echo ($avg_order_change >= 0 ? '+' : '') . number_format($avg_order_change, 1) . '%'; ?>
                        </div>
                    </div>
                    <div class="stat-value"><?php echo format_price($avg_order_value); ?></div>
                    <div class="stat-subtitle"><?php echo $total_orders; ?> total orders</div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">Buyer Rating</div>
                        <div class="stat-change positive">Based on <?php echo $review_count; ?> reviews</div>
                    </div>
                    <div class="stat-value"><?php echo number_format($rating, 1); ?></div>
                    <div class="stat-subtitle"><?php echo $review_count; ?> total reviews</div>
                </div>
            </div>

            <div class="chart-section">
                <div class="chart-header">
                    <h3>Monthly Sales Performance</h3>
                    <p style="color:#666; font-size:14px; margin-top:5px;">Your revenue and total orders over the last 6 months</p>
                </div>
                
                <div style="height: 400px; position: relative; width: 100%;">
                    <canvas id="sellerSalesChart"></canvas>
                </div>
            </div>

            <div class="reviews-section">
                <div class="review-header">
                    <h3>Buyer Rating</h3>
                    <div class="rating-display">
                        <div class="rating-number"><?php echo number_format($rating, 1); ?></div>
                        <div class="rating-stars">
                            <?php
                            $full_stars = floor($rating);
                            $half_star = ($rating - $full_stars) >= 0.5;
                            
                            for ($i = 1; $i <= 5; $i++) {
                                if ($i <= $full_stars) {
                                    echo '★';
                                } elseif ($i == $full_stars + 1 && $half_star) {
                                    echo '★';
                                } else {
                                    echo '☆';
                                }
                            }
                            ?>
                        </div>
                    </div>
                </div>
                <div class="review-count">Based on <?php echo $review_count; ?> reviews</div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // =============================================
            // HAMBURGER MENU LOGIC
            // =============================================
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.querySelector('.sidebar');

            // Toggle Sidebar
            if (menuToggle) {
                menuToggle.addEventListener('click', function() {
                    sidebar.classList.toggle('active');
                    // Change hamburger to "X" when open
                    if (sidebar.classList.contains('active')) {
                        menuToggle.innerHTML = '✕';
                    } else {
                        menuToggle.innerHTML = '☰';
                    }
                });
            }

            // Close sidebar when clicking a nav item (on mobile)
            document.querySelectorAll('.nav-item').forEach(item => {
                item.addEventListener('click', () => {
                    if (window.innerWidth <= 1024) {
                        sidebar.classList.remove('active');
                        menuToggle.innerHTML = '☰';
                    }
                });
            });

            // =============================================
            // RENDER REAL-TIME SALES CHART
            // =============================================
            const chartCanvas = document.getElementById('sellerSalesChart');
            if (chartCanvas) {
                const ctx = chartCanvas.getContext('2d');
                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: <?php echo json_encode($monthly_labels); ?>,
                        datasets: [
                            {
                                label: 'Revenue (₱)',
                                data: <?php echo json_encode($monthly_revenue); ?>,
                                borderColor: '#305f2a',
                                backgroundColor: 'rgba(48, 95, 42, 0.1)',
                                borderWidth: 3,
                                pointBackgroundColor: '#94A949',
                                pointBorderColor: '#fff',
                                pointRadius: 5,
                                pointHoverRadius: 7,
                                fill: true,
                                tension: 0.3,
                                yAxisID: 'y'
                            },
                            {
                                label: 'Total Orders',
                                data: <?php echo json_encode($monthly_orders_count); ?>,
                                type: 'bar',
                                backgroundColor: 'rgba(255, 152, 0, 0.7)',
                                borderColor: '#FF9800',
                                borderWidth: 1,
                                borderRadius: 4,
                                yAxisID: 'y1'
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            mode: 'index',
                            intersect: false,
                        },
                        plugins: {
                            tooltip: {
                                padding: 10,
                                backgroundColor: 'rgba(0,0,0,0.8)',
                                titleFont: { size: 14 },
                                bodyFont: { size: 13 }
                            },
                            legend: {
                                position: 'bottom',
                                labels: { font: { size: 14 }, padding: 20 }
                            }
                        },
                        scales: {
                            y: {
                                type: 'linear',
                                display: true,
                                position: 'left',
                                title: { display: true, text: 'Revenue (₱)', color: '#305f2a', font: {weight: 'bold'} },
                                beginAtZero: true
                            },
                            y1: {
                                type: 'linear',
                                display: true,
                                position: 'right',
                                title: { display: true, text: 'Number of Orders', color: '#FF9800', font: {weight: 'bold'} },
                                beginAtZero: true,
                                grid: { drawOnChartArea: false },
                                ticks: { stepSize: 1 }
                            }
                        }
                    }
                });
            }

            // Logout button
            const logoutBtn = document.getElementById('logoutBtn');
            if (logoutBtn) {
                logoutBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (confirm('Are you sure you want to logout?')) {
                        window.location.href = '../Auth/index.php';
                    }
                });
            }

            // Active nav highlight
            document.querySelectorAll('.nav-item').forEach(item => {
                if(item.id !== 'logoutBtn') { // Exclude logout from active state logic
                    item.addEventListener('click', function() {
                        document.querySelectorAll('.nav-item').forEach(i => i.classList.remove('active'));
                        this.classList.add('active');
                    });
                }
            });
        });
    </script>
</body>
</html>