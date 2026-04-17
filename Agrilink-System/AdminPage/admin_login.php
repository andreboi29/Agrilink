<?php
session_start();
require_once '../Config/database.php';

$error = '';


if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    
    if (empty($username) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        try {
            // Get admin by username - DIRECT QUERY APPROACH
            $admin = get_admin_by_username_direct($username);
            
            if ($admin && password_verify($password, $admin['password'])) {
                // Update last login
                update_admin_last_login_direct($admin['id']);
                
                // Set admin session variables
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_username'] = $admin['username'];
                $_SESSION['admin_role'] = $admin['role'];
                $_SESSION['admin_loggedin'] = true;
                
                // Redirect to admin dashboard
                header('Location: admin_dashboard.php');
                exit();
            } else {
                $error = 'Invalid admin credentials';
            }
        } catch (Exception $e) {
            $error = 'An error occurred. Please try again.';
        }
    }
}

// Direct function that doesn't rely on helper functions
function get_admin_by_username_direct($username) {
    try {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ? AND status = 'active'");
        $stmt->execute([$username]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Database error in get_admin_by_username: " . $e->getMessage());
        return false;
    }
}

// Direct function for updating last login
function update_admin_last_login_direct($admin_id) {
    try {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("UPDATE admins SET last_login = NOW() WHERE id = ?");
        return $stmt->execute([$admin_id]);
    } catch (PDOException $e) {
        error_log("Database error in update_admin_last_login: " . $e->getMessage());
        return false;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AgriLink Admin Login</title>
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
        background-color: rgba(51, 102, 0, 0.4);
        pointer-events: none;
        z-index: 0;
    }
    
    .logo {
        position: absolute;
        top: 15px;
        left: 15px;
        width: 80px;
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
        max-width: 320px;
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
        background-color: #305f2a;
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
    
    .back-btn {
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
    
    .back-btn:hover {
        background-color: #5a6268;
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    }
    
    .back-btn i {
        font-size: 16px;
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
    
    .security-note {
        margin-top: 15px;
        padding: 10px;
        background: #f8f9fa;
        border-radius: 8px;
        font-size: 12px;
        color: #666;
        text-align: center;
        border-left: 3px solid #305f2a;
    }
    
    .security-note strong {
        color: #305f2a;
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
            width: 70px;
        }
        
        .top-center-logo img {
            max-width: 280px;
        }
        
        .login-container {
            padding: 25px 20px;
            max-width: 95vw;
        }
    }
    
    @media (max-width: 480px) {
        .logo {
            width: 60px;
        }
        
        .top-center-logo img {
            max-width: 250px;
        }
        
        .login-container {
            padding: 22px 18px;
        }
        
        .back-btn {
            font-size: 14px;
            padding: 10px 0;
        }
    }
</style>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="top-center-logo">
        <img src="../pictures/agrilink.png" alt="AgriLink Logo" />
    </div>
    
    <div class="login-container">
        <div class="tabs">
            <a href="#" class="active">Admin Login</a>
           
        </div>
        
        <?php if ($error): ?>
            <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <!-- Database connection status -->
        <?php if (isset($pdo) && $pdo): ?>
            <div style="background: #d4edda; color: #155724; padding: 8px; border-radius: 5px; margin-bottom: 15px; font-size: 14px;">
                ✅ Database connection successful
            </div>
        <?php elseif (!empty($error) && strpos($error, 'Database connection failed') !== false): ?>
            <div style="background: #f8d7da; color: #721c24; padding: 8px; border-radius: 5px; margin-bottom: 15px; font-size: 14px;">
                ❌ Database connection failed. Check your config/database.php file.
            </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="input-group">
                <label for="username">Admin Username</label>
                <input type="text" id="username" name="username" placeholder="Enter admin username" required 
                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" />
            </div>
            
            <div class="input-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Enter password" required />
            </div>
            
            <button type="submit" class="login-btn">Login to Admin Panel</button>
            
            <button type="button" class="back-btn" onclick="window.location.href='../Auth/index.php'">
                <i class="fas fa-arrow-left"></i> Back to User Login
            </button>
        </form>
        
        <div class="security-note">
            <strong><i class="fas fa-lock"></i> Restricted Access:</strong>
            This area is for authorized administrators only.
        </div>
        
        <!-- Test credentials reminder -->
        <div style="margin-top: 15px; padding: 10px; background: #f8f9fa; border-radius: 8px; font-size: 13px; color: #666;">
            <strong>Default Admin Account:</strong><br>
            Username: <em>admin</em><br>
            Password: <em>admin123</em>
        
        </div>
    </div>
    
    <div class="footer">
        @All Rights Reserved 2025
    </div>
    
    <script>
        // Handle Enter key press
        document.getElementById('password').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                document.querySelector('form').submit();
            }
        });
        
        // Focus on first input field
        document.getElementById('username').focus();
    </script>
</body>
</html>