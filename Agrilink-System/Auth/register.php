<?php
require_once '../Config/database.php';
require_once '../Config/helpers.php';

start_session();

if (is_logged_in()) {
    // Redirect logged-in user
    if (get_current_user_role() === 'seller') {
        header('Location: ../SellerPage/seller_dashboard.php');
        exit;
    } else {
        header('Location: ../UserPage/User_platform.php');
        exit;
    }
}

$error = '';
$success = '';

// Handle flash messages
$flash = get_flash_message();
if ($flash) {
    if ($flash['type'] === 'success') $success = $flash['message'];
    else if ($flash['type'] === 'error') $error = $flash['message'];
}

$form_data = [
    'first_name' => '',
    'last_name' => '',
    'email' => '',
    'birthday' => '',
    'address' => '',
    'role' => 'buyer',
    'store_name' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_data = [
        'first_name' => trim($_POST['first_name'] ?? ''),
        'last_name' => trim($_POST['last_name'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'birthday' => $_POST['birthday'] ?? '',
        'address' => trim($_POST['address'] ?? ''),
        'role' => $_POST['role'] ?? 'buyer',
        'store_name' => trim($_POST['store_name'] ?? '')
    ];

    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Validation
    if (empty($form_data['first_name']) || empty($form_data['last_name'])) {
        $error = 'First and last name are required.';
    } elseif (empty($form_data['email'])) {
        $error = 'Email is required.';
    } elseif (!validate_email($form_data['email'])) {
        $error = 'Please enter a valid email.';
    } elseif (email_exists($form_data['email'])) {
        $error = 'Email is already registered.';
    } elseif (empty($password)) {
        $error = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } elseif ($form_data['role'] === 'seller' && empty($form_data['store_name'])) {
        $error = 'Store name is required for sellers.';
    } else {
        $user_id = create_user(
            $form_data['first_name'],
            $form_data['last_name'],
            $form_data['email'],
            $password,
            $form_data['role'],
            $form_data['birthday'] ?: null,
            $form_data['address'] ?: null
        );

        if ($user_id) {
            if ($form_data['role'] === 'seller') {
                create_seller_profile($user_id, $form_data['store_name']);
                update_seller_settings($user_id, ['store_name' => $form_data['store_name'], 'payment_cod' => 1]);
            }

            create_notification($user_id, 'Welcome to AgriLink!', $form_data['role'] === 'seller' ? 'Your seller account is ready. Start adding your products!' : 'Thank you for joining AgriLink. Start browsing fresh products!', 'system');
            log_activity($user_id, 'register', 'New ' . $form_data['role'] . ' account created');

            set_flash_message('success', 'Account created! Please login.');
            header('Location: index.php');
            exit;
        } else {
            $error = 'Failed to create account. Please try again.';
        }
    }
}
?>
<!-- Your HTML form and page markup goes here, similar in style to the previous code -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - AgriLink</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background-image: url('../pictures/Background.jpg');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            position: relative;
            padding: 20px;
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

        .container {
            display: flex;
            width: 950px;
            max-width: 100%;
            background: rgba(255, 255, 255, 0.95);
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.3);
            position: relative;
            z-index: 1;
        }

        /* ===== LEFT PANEL ===== */
        .left-panel {
            width: 40%;
            background: linear-gradient(180deg, #2d5a27 0%, #94A949 100%);
            padding: 40px 30px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: white;
            position: relative;
            overflow: hidden;
        }

        .left-panel::before {
            content: '';
            position: absolute;
            top: -30%;
            right: -30%;
            width: 60%;
            height: 60%;
            background: rgba(255,255,255,0.05);
            border-radius: 50%;
        }

        .left-panel::after {
            content: '';
            position: absolute;
            bottom: -20%;
            left: -20%;
            width: 50%;
            height: 50%;
            background: rgba(255,255,255,0.03);
            border-radius: 50%;
        }

        .logo-section {
            text-align: center;
            position: relative;
            z-index: 1;
        }

        .logo-container {
            background: rgba(255,255,255,0.15);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            padding: 15px 25px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.2);
            gap: 15px;
            width: fit-content;
        }

        .logo-container img {
            height: 50px;
            width: auto;
            object-fit: contain;
        }

        .logo-section h1 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 5px;
            letter-spacing: 1px;
        }

        .logo-section .tagline {
            font-size: 12px;
            opacity: 0.8;
            font-weight: 300;
            margin-bottom: 30px;
        }

        .features {
            position: relative;
            z-index: 1;
            width: 100%;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 15px;
            margin-bottom: 8px;
            background: rgba(255,255,255,0.08);
            border-radius: 12px;
            font-size: 12px;
            backdrop-filter: blur(5px);
        }

        .feature-item .feature-icon {
            width: 32px;
            height: 32px;
            background: rgba(255,255,255,0.15);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            flex-shrink: 0;
        }

        .feature-item span {
            font-weight: 400;
            line-height: 1.3;
        }

        /* ===== RIGHT PANEL ===== */
        .right-panel {
            width: 60%;
            padding: 35px 40px;
            overflow-y: auto;
            max-height: 90vh;
        }

        .right-panel h2 {
            font-size: 24px;
            color: #1a3a15;
            margin-bottom: 3px;
            font-weight: 700;
        }

        .right-panel .subtitle {
            color: #888;
            font-size: 13px;
            margin-bottom: 20px;
        }

        /* Alert Messages */
        .alert {
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 15px;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 8px;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert-error {
            background: #ffebee;
            color: #c62828;
            border-left: 4px solid #c62828;
        }

        .alert-success {
            background: #e8f5e9;
            color: #2e7d32;
            border-left: 4px solid #2e7d32;
        }

        /* Role Selection */
        .role-selector {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 18px;
        }

        .role-option {
            border: 2px solid #e0e0e0;
            border-radius: 14px;
            padding: 14px 10px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            position: relative;
        }

        .role-option:hover {
            border-color: #2d5a27;
            background: #f1f8e9;
        }

        .role-option.active {
            border-color: #2d5a27;
            background: #e8f5e9;
        }

        .role-option.active::after {
            content: '✓';
            position: absolute;
            top: 8px;
            right: 10px;
            background: #2d5a27;
            color: white;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            font-size: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .role-option input[type="radio"] { display: none; }

        .role-option .role-icon {
            font-size: 28px;
            margin-bottom: 6px;
        }

        .role-option .role-title {
            font-weight: 600;
            font-size: 14px;
            color: #333;
        }

        .role-option .role-desc {
            font-size: 11px;
            color: #888;
            margin-top: 2px;
        }

        /* Form Styles */
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .form-group {
            margin-bottom: 14px;
        }

        .form-group label {
            display: block;
            margin-bottom: 4px;
            font-weight: 500;
            font-size: 12px;
            color: #555;
        }

        .form-group label .required {
            color: #c62828;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper .input-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #aaa;
            font-size: 14px;
        }

        .input-wrapper input,
        .input-wrapper select {
            width: 100%;
            padding: 10px 12px 10px 38px;
            border: 2px solid #e8e8e8;
            border-radius: 10px;
            font-size: 13px;
            transition: all 0.3s;
            font-family: 'Poppins', sans-serif;
            background: #fafafa;
        }

        .input-wrapper input:focus,
        .input-wrapper select:focus {
            outline: none;
            border-color: #2d5a27;
            box-shadow: 0 0 0 3px rgba(45,90,39,0.1);
            background: white;
        }

        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #aaa;
            font-size: 14px;
        }

        .password-toggle:hover { color: #555; }

        /* Seller field */
        .seller-field {
            display: none;
            animation: slideDown 0.3s ease;
        }

        .seller-field.show { display: block; }

        /* Password Strength */
        .password-strength { margin-top: 5px; }

        .strength-bar {
            height: 4px;
            border-radius: 2px;
            background: #e0e0e0;
            margin-top: 4px;
            overflow: hidden;
        }

        .strength-fill {
            height: 100%;
            border-radius: 2px;
            transition: all 0.3s;
            width: 0%;
        }

        .strength-text {
            font-size: 11px;
            margin-top: 2px;
        }

        /* Terms */
                /* Terms */
        .terms-check {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-bottom: 15px;
            font-size: 12px;
            color: #666;
            cursor: pointer;
        }

        .terms-check input[type="checkbox"] {
            margin-top: 2px;
            accent-color: #2d5a27;
        }

        .terms-check a {
            color: #2d5a27;
            font-weight: 600;
            text-decoration: none;
        }

        .terms-check a:hover { text-decoration: underline; }

        /* Register Button */
        .btn-register {
            width: 100%;
            padding: 13px;
            background: linear-gradient(135deg, #2d5a27, #3a7a33);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            font-family: 'Poppins', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-register:hover {
            background: linear-gradient(135deg, #1a3a15, #2d5a27);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(45,90,39,0.3);
        }

        .btn-register:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        .btn-register:active {
            transform: translateY(0);
        }

        /* Login Link */
        .login-link {
            text-align: center;
            margin-top: 15px;
            font-size: 13px;
            color: #888;
        }

        .login-link a {
            color: #2d5a27;
            font-weight: 600;
            text-decoration: none;
        }

        .login-link a:hover { text-decoration: underline; }

        /* Divider */
        .divider {
            display: flex;
            align-items: center;
            margin: 15px 0;
            color: #ccc;
            font-size: 12px;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e0e0e0;
        }

        .divider span { padding: 0 10px; }

        /* Responsive */
        @media (max-width: 768px) {
            .container {
                flex-direction: column;
                width: 100%;
            }
            .left-panel {
                width: 100%;
                padding: 25px 20px;
            }
            .features { display: none; }
            .right-panel {
                width: 100%;
                padding: 25px 20px;
                max-height: none;
            }
            .form-row { grid-template-columns: 1fr; }
            .role-selector { grid-template-columns: 1fr 1fr; }
        }

        @media (max-width: 480px) {
            body { padding: 10px; }
            .role-selector { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- ===== LEFT PANEL ===== -->
        <div class="left-panel">
            <div class="logo-section">
                <div class="logo-container">
                    <img src="../pictures/agrilink.png" alt="AgriLink Logo">
                </div>
                <p class="tagline">Farm Fresh, Direct to You</p>
            </div>

            <div class="features">
                <div class="feature-item">
                    <div class="feature-icon">🌾</div>
                    <span>Connect directly with local farmers in Buenavista</span>
                </div>
                <div class="feature-item">
                    <div class="feature-icon">🛒</div>
                    <span>Buy and sell fresh agricultural products</span>
                </div>
                <div class="feature-item">
                    <div class="feature-icon">📱</div>
                    <span>Easy ordering and delivery tracking</span>
                </div>
                <div class="feature-item">
                    <div class="feature-icon">💰</div>
                    <span>Fair prices, no middlemen</span>
                </div>
                <div class="feature-item">
                    <div class="feature-icon">🔒</div>
                    <span>Secure and trusted platform</span>
                </div>
            </div>
        </div>

        <!-- ===== RIGHT PANEL ===== -->
        <div class="right-panel">
            <h2>Create Account</h2>
            <p class="subtitle">Join AgriLink and start your journey</p>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    ⚠️ <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    ✅ <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" id="registerForm">
                <!-- Role Selection -->
                <label style="font-weight:500; font-size:12px; color:#555; margin-bottom:6px; display:block;">
                    Join as <span class="required">*</span>
                </label>
                <div class="role-selector">
                    <label class="role-option <?php echo $form_data['role'] === 'buyer' ? 'active' : ''; ?>" id="buyerOption">
                        <input type="radio" name="role" value="buyer" <?php echo $form_data['role'] === 'buyer' ? 'checked' : ''; ?>>
                        <div class="role-icon">🛒</div>
                        <div class="role-title">Buyer</div>
                        <div class="role-desc">Browse & buy fresh products</div>
                    </label>
                    <label class="role-option <?php echo $form_data['role'] === 'seller' ? 'active' : ''; ?>" id="sellerOption">
                        <input type="radio" name="role" value="seller" <?php echo $form_data['role'] === 'seller' ? 'checked' : ''; ?>>
                        <div class="role-icon">🌾</div>
                        <div class="role-title">Seller</div>
                        <div class="role-desc">Sell your farm products</div>
                    </label>
                </div>

                <!-- Name Fields -->
                <div class="form-row">
                    <div class="form-group">
                        <label>First Name <span class="required">*</span></label>
                        <div class="input-wrapper">
                            <span class="input-icon">👤</span>
                            <input type="text" name="first_name" placeholder="First name"
                                   value="<?php echo htmlspecialchars($form_data['first_name']); ?>" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Last Name <span class="required">*</span></label>
                        <div class="input-wrapper">
                            <span class="input-icon">👤</span>
                            <input type="text" name="last_name" placeholder="Last name"
                                   value="<?php echo htmlspecialchars($form_data['last_name']); ?>" required>
                        </div>
                    </div>
                </div>

                <!-- Email -->
                <div class="form-group">
                    <label>Email Address <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <span class="input-icon">📧</span>
                        <input type="email" name="email" placeholder="your@email.com"
                               value="<?php echo htmlspecialchars($form_data['email']); ?>" required>
                    </div>
                </div>

                <!-- Store Name (Seller Only) -->
                <div class="form-group seller-field <?php echo $form_data['role'] === 'seller' ? 'show' : ''; ?>" id="storeNameField">
                    <label>Store Name <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <span class="input-icon">🏪</span>
                        <input type="text" name="store_name" placeholder="Your store name"
                               value="<?php echo htmlspecialchars($form_data['store_name']); ?>">
                    </div>
                </div>

                <!-- Birthday & Address -->
                <div class="form-row">
                    <div class="form-group">
                        <label>Birthday</label>
                        <div class="input-wrapper">
                            <span class="input-icon">📅</span>
                            <input type="date" name="birthday"
                                   value="<?php echo htmlspecialchars($form_data['birthday']); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Address</label>
                        <div class="input-wrapper">
                            <span class="input-icon">📍</span>
                            <input type="text" name="address" placeholder="Barangay, Municipality"
                                   value="<?php echo htmlspecialchars($form_data['address']); ?>">
                        </div>
                    </div>
                </div>

                <!-- Password -->
                <div class="form-group">
                    <label>Password <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <span class="input-icon">🔒</span>
                        <input type="password" name="password" id="password" placeholder="Minimum 8 characters" required minlength="8">
                        <span class="password-toggle" onclick="togglePassword('password', 'toggleIcon1')">
                            👁️
                        </span>
                    </div>
                    <div class="password-strength">
                        <div class="strength-bar">
                            <div class="strength-fill" id="strengthFill"></div>
                        </div>
                        <span class="strength-text" id="strengthText"></span>
                    </div>
                </div>

                <!-- Confirm Password -->
                <div class="form-group">
                    <label>Confirm Password <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <span class="input-icon">🔒</span>
                        <input type="password" name="confirm_password" id="confirm_password" placeholder="Re-enter password" required>
                        <span class="password-toggle" onclick="togglePassword('confirm_password', 'toggleIcon2')">
                            👁️
                        </span>
                    </div>
                    <div id="passwordMatch" style="font-size:11px; margin-top:3px;"></div>
                </div>

                <!-- Terms -->
                <label class="terms-check">
                    <input type="checkbox" name="terms" id="termsCheck" required>
                    <span>I agree to the <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a></span>
                </label>

                <button type="submit" class="btn-register" id="registerBtn">
                    ✨ Create Account
                </button>

                <div class="divider"><span>or</span></div>

                <div class="login-link">
                    Already have an account? <a href="index.php">Sign In</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        // ===== ROLE SELECTION =====
        const roleOptions = document.querySelectorAll('.role-option');
        const storeNameField = document.getElementById('storeNameField');

        roleOptions.forEach(option => {
            option.addEventListener('click', function() {
                roleOptions.forEach(opt => opt.classList.remove('active'));
                this.classList.add('active');

                const role = this.querySelector('input[type="radio"]').value;

                if (role === 'seller') {
                    storeNameField.classList.add('show');
                    storeNameField.querySelector('input').required = true;
                } else {
                    storeNameField.classList.remove('show');
                    storeNameField.querySelector('input').required = false;
                }
            });
        });

        // ===== TOGGLE PASSWORD =====
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            if (input.type === 'password') {
                input.type = 'text';
            } else {
                input.type = 'password';
            }
        }

        // ===== PASSWORD STRENGTH =====
        const passwordInput = document.getElementById('password');
        const strengthFill = document.getElementById('strengthFill');
        const strengthText = document.getElementById('strengthText');

        passwordInput.addEventListener('input', function() {
            const password = this.value;
            let strength = 0;
            let label = '';
            let color = '';

            if (password.length >= 8) strength++;
            if (password.length >= 12) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;

            if (password.length === 0) {
                label = ''; color = '#e0e0e0'; strength = 0;
            } else if (strength <= 2) {
                label = '🔴 Weak'; color = '#c62828';
            } else if (strength <= 4) {
                label = '🟡 Medium'; color = '#e65100';
            } else {
                label = '🟢 Strong'; color = '#2e7d32';
            }

            const percentage = password.length === 0 ? 0 : (strength / 6) * 100;
            strengthFill.style.width = percentage + '%';
            strengthFill.style.background = color;
            strengthText.textContent = label;
            strengthText.style.color = color;
        });

        // ===== PASSWORD MATCH =====
        const confirmInput = document.getElementById('confirm_password');
        const matchText = document.getElementById('passwordMatch');

        confirmInput.addEventListener('input', function() {
            const password = passwordInput.value;
            const confirm = this.value;

            if (confirm.length === 0) {
                matchText.textContent = '';
            } else if (password === confirm) {
                matchText.textContent = '✅ Passwords match';
                matchText.style.color = '#2e7d32';
            } else {
                matchText.textContent = '❌ Passwords do not match';
                matchText.style.color = '#c62828';
            }
        });

        // ===== FORM SUBMISSION =====
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const password = passwordInput.value;
            const confirm = confirmInput.value;
            const terms = document.getElementById('termsCheck').checked;
            const firstName = document.querySelector('input[name="first_name"]').value.trim();
            const lastName = document.querySelector('input[name="last_name"]').value.trim();
                        const email = document.querySelector('input[name="email"]').value.trim();
            const role = document.querySelector('input[name="role"]:checked').value;
            const storeName = document.querySelector('input[name="store_name"]').value.trim();

            // Validation
            if (!firstName || !lastName) {
                e.preventDefault();
                showAlert('Please enter your first and last name');
                return;
            }

            if (!email) {
                e.preventDefault();
                showAlert('Please enter your email address');
                return;
            }

            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                e.preventDefault();
                showAlert('Please enter a valid email address');
                return;
            }

            if (password.length < 8) {
                e.preventDefault();
                showAlert('Password must be at least 8 characters');
                return;
            }

            if (password !== confirm) {
                e.preventDefault();
                showAlert('Passwords do not match');
                return;
            }

            if (role === 'seller' && !storeName) {
                e.preventDefault();
                showAlert('Store name is required for seller accounts');
                return;
            }

            if (!terms) {
                e.preventDefault();
                showAlert('Please agree to the Terms of Service');
                return;
            }

            // Show loading
            const btn = document.getElementById('registerBtn');
            btn.disabled = true;
            btn.innerHTML = '⏳ Creating Account...';
        });

        // ===== SHOW ALERT =====
        function showAlert(message) {
            // Remove existing alerts
            const existing = document.querySelector('.js-alert');
            if (existing) existing.remove();

            const alert = document.createElement('div');
            alert.className = 'alert alert-error js-alert';
            alert.innerHTML = '⚠️ ' + message;

            const form = document.getElementById('registerForm');
            form.insertBefore(alert, form.firstChild);

            // Scroll to alert
            alert.scrollIntoView({ behavior: 'smooth', block: 'center' });

            // Auto remove after 5 seconds
            setTimeout(() => {
                alert.style.opacity = '0';
                alert.style.transition = 'opacity 0.3s';
                setTimeout(() => alert.remove(), 300);
            }, 5000);
        }

        // ===== AUTO REMOVE SERVER ALERTS =====
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert:not(.js-alert)');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.opacity = '0';
                    alert.style.transition = 'opacity 0.5s';
                    setTimeout(() => alert.remove(), 500);
                }, 5000);
            });
        });
    </script>
</body>
</html>