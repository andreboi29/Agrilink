<?php
session_start();
require_once '../Config/database.php';
require_once '../Config/helpers.php';

$error = '';
$success = '';

$flash = get_flash_message();
if ($flash) {
    if ($flash['type'] === 'success') $success = $flash['message'];
    if ($flash['type'] === 'error') $error = $flash['message'];
}

// Redirect logged-in users
if (isset($_SESSION['user_role'])) {
    if ($_SESSION['user_role'] === 'seller') {
        header('Location: ../SellerPage/seller_dashboard.php');
        exit();
    } else if ($_SESSION['user_role'] === 'buyer') {
        header('Location: ../UserPage/User_platform.php');
        exit();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address';
    } else {
        try {
            $user = db_select_one("SELECT * FROM users WHERE email = ? AND is_active = 1", [$email]);
            
            if ($user && password_verify($password, $user['password'])) {
                update_last_login($user['id']);
                
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['first_name'] = $user['first_name'] ?? explode(' ', $user['full_name'])[0];
                $_SESSION['email'] = $user['email'];
                $_SESSION['user_role'] = $user['role']; // consistent session key
                $_SESSION['loggedin'] = true;
                
                set_flash_message('success', 'Successfully logged in');
                
                // Redirect immediately by role
                if ($_SESSION['user_role'] === 'seller') {
                    header('Location: ../SellerPage/seller_dashboard.php');
                    exit();
                } else {
                    header('Location: ../UserPage/User_platform.php');
                    exit();
                }
                
            } else {
                $error = 'Invalid email or password';
            }
        } catch (Exception $e) {
            error_log("Login error: " . $e->getMessage());
            $error = 'An error occurred. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AgriLink Login</title>
<style>
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }
    
    body {
        min-height: 100vh;
        background-image: url('../pictures/Background.jpg');
        background-size: cover;
        background-position: center;
        background-attachment: fixed;
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 15px;
    }
    
    body::before {
        content: "";
        position: fixed;
        top: 0; left: 0;
        width: 100%; height: 100%;
        background-color: rgba(138, 162, 74, 0.6);
        pointer-events: none;
        z-index: 0;
    }
    
    .logo {
        position: absolute;
        top: 15px;
        left: 30px;
        width: 120px;
        height: auto;
        z-index: 1000;
    }
    
    .top-center-logo {
        text-align: center;
        margin-bottom: 15px;
        width: 100%;
        z-index: 1;
        padding: 0 10px;
    }
    
    .top-center-logo img {
        width: 100%;
        max-width: 420px;
        height: auto;
        margin-bottom: 0px;
    }
    
    .login-container {
        background: rgba(255,255,255,0.95);
        width: 100%;
        max-width: 400px;
        border-radius: 20px;
        padding: 30px 25px;
        box-shadow: 0 8px 32px rgba(0,0,0,0.1);
        text-align: center;
        z-index: 1;
        margin: 10px 0;
    }
    
    .tabs {
        display: flex;
        justify-content: center;
        margin-bottom: 20px;
        border-bottom: 1.5px solid #99ad7f;
        flex-wrap: wrap;
    }
    
    .tabs a {
        flex: 1;
        min-width: 100px;
        padding: 12px 5px 8px;
        color: #305f2a;
        font-weight: 600;
        font-size: 16px;
        text-decoration: none;
        cursor: pointer;
        text-align: center;
    }
    
    .tabs a.active {
        border-bottom: 3px solid #44742e;
        color: #44742e;
    }
    
    .input-group {
        margin: 18px 0;
        text-align: left;
    }
    
    .input-group label {
        font-size: 15px;
        color: #44742e;
        margin-bottom: 6px;
        display: block;
        font-weight: 500;
    }
    
    .input-group input {
        width: 100%;
        padding: 14px 16px;
        font-size: 16px;
        border-radius: 10px;
        border: 1px solid #99ad7f;
        margin-bottom: 5px;
        background-color: rgba(255,255,255,0.9);
    }
    
    .input-group input:focus {
        border-color: #44742e;
        outline: none;
        box-shadow: 0 0 0 3px rgba(68, 116, 46, 0.2);
    }
    
    .login-btn {
        width: 100%;
        background-color: #1C5D1E;
        color: #fff;
        font-size: 17px;
        border: none;
        border-radius: 10px;
        padding: 16px 0;
        cursor: pointer;
        margin-top: 20px;
        font-weight: 600;
        transition: all 0.3s ease;
    }
    
    .login-btn:hover {
        background-color: #1e3d19;
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    }
    
    .admin-login-btn {
        width: 100%;
        background-color: #6c757d;
        color: #fff;
        font-size: 15px;
        border: none;
        border-radius: 10px;
        padding: 12px 0;
        cursor: pointer;
        margin-top: 10px;
        font-weight: 600;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }
    
    .admin-login-btn:hover {
        background-color: #5a6268;
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    }
    
    .admin-login-btn i {
        font-size: 16px;
    }
    
    .register-link {
        margin-top: 20px;
        font-size: 15px;
        color: #555;
    }
    
    .register-link a {
        color: #4ea36e;
        font-weight: 600;
        text-decoration: none;
    }
    
    .register-link a:hover {
        text-decoration: underline;
    }
    
    .footer {
        position: fixed;
        bottom: 0;
        left: 0;
        width: 100%;
        background-color: #94A949;
        padding: 12px 0;
        font-size: 14px;
        color: #fff;
        text-align: center;
        z-index: 100;
        box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
    }
    
    .error-message {
        background-color: #ffebee;
        color: #c62828;
        padding: 10px 15px;
        border-radius: 8px;
        margin-bottom: 15px;
        border: 1px solid #ef9a9a;
        font-weight: 500;
    }
    
    /* Mobile Responsive Styles */
    @media (max-width: 768px) {
        body {
            padding: 10px;
            padding-top: 80px;
        }
        
        .logo {
            position: fixed;
            top: 10px;
            left: 10px;
            width: 105px;
        }
        
        .top-center-logo img {
            max-width: 350px;
        }
        
        .login-container {
            padding: 25px 20px;
            max-width: 95vw;
        }
    }
    
    @media (max-width: 480px) {
        .logo {
            width: 90px;
        }
        
        .top-center-logo img {
            max-width: 320px;
        }
        
        .login-container {
            padding: 22px 18px;
        }
        
        .admin-login-btn {
            font-size: 14px;
            padding: 10px 0;
        }
    }
</style>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
<div class="top-center-logo">
    <img src="../pictures/agrilink.png?v=<?php echo time(); ?>" alt="AgriLink Logo" />
</div>

<div class="login-container">
    <div class="tabs">
        <a href="#" class="active">Sign In</a>
        <a href="register.php">Register</a>
    </div>

    <?php if ($error): ?>
        <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="success-message" style="background:#e8f5e9; color:#2e7d32; padding:10px; border-radius:8px; margin-bottom:15px;">
            <?php echo htmlspecialchars($success); ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <div class="input-group">
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" placeholder="Enter your email" required 
                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" />
        </div>

        <div class="input-group">
            <label for="password">Enter Password</label>
            <input type="password" id="password" name="password" placeholder="Enter password" required />
        </div>

        <button type="submit" class="login-btn">Login</button>

        <button type="button" class="admin-login-btn" onclick="window.location.href='../AdminPage/admin_login.php'">
            <i class="fas fa-user-shield"></i> Admin Login
        </button>
    </form>

    <div class="register-link">
        Not yet a member? <a href="register.php">Register here</a>
    </div>

    <div style="margin-top:15px; font-size:13px; color:#666;">
        <strong>Test Accounts:</strong><br>
        Buyer: <em>john@buyer.com</em> / <em>buyer123</em><br>
        Seller: <em>maria@seller.com</em> / <em>seller123</em>
    </div>
</div>

<div class="footer">@All Rights Reserved 2025</div>

<script>
// Additional JS if needed e.g. focus, enter key handling
document.getElementById('email').focus();
</script>
</body>
</html>