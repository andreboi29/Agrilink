# AgriLink System - Debugging Tasks

## Issues to Fix:

### 1. Auth/register.php
- [ ] Fix form field mismatch: `fullname` → `full_name`

### 2. UserPage/fruits.php
- [ ] Add missing `require_once '../Config/helpers.php';`
- [ ] Add POST handling for cart functionality
- [ ] Fix user info access for first_name

### 3. UserPage/vegetables.php
- [ ] Fix user info access for first_name

### 4. UserPage/User_platform.php
- [ ] Fix syntax error in logout function: `{ {` → `{`

### 5. SellerPage/seller_dashboard.php
- [ ] Fix table name from `products` to `seller_products`

## Database Considerations:
- The system uses triggers to auto-populate `fruits_products` and `vegetables_products` from `seller_products`
- Cart table might be named `cart` or `user_cart` inconsistently
- Products table might be named `products` or `seller_products` inconsistently
