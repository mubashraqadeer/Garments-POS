<?php
require_once '../config.php';
if (!isLoggedIn() || (!isAdmin() && !isCashier())) {
    header('Location: ../index.php');
    exit();
}
$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['username'];

// Initialize variables
$cart = $_SESSION['cart'] ?? [];
$subtotal = 0;
$discount = 0;
$discount_type = 'percentage';

// Get tax rate and currency from settings
$tax_rate = 5; // Default tax rate
$currency_symbol = 'PKR'; // Default currency

try {
    // Get settings from database
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $settings_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($settings_data as $row) {
        if ($row['setting_key'] == 'tax_rate') {
            $tax_rate = floatval($row['setting_value']);
        }
        if ($row['setting_key'] == 'currency_symbol') {
            $currency_symbol = $row['setting_value'];
        }
    }
} catch(Exception $e) {
    // Use defaults if error occurs
    error_log("Settings error: " . $e->getMessage());
}

// Fetch categories for sidebar
$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();

// Fetch products for product grid
$category_id = $_GET['category_id'] ?? 'all';
$search_query = $_GET['search'] ?? '';

$sql = "SELECT p.*, c.name as category_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        WHERE 1=1";

$params = [];

if (!empty($search_query)) {
    $sql .= " AND (p.product_name LIKE ? OR p.barcode LIKE ? OR p.brand LIKE ?)";
    $search_term = "%$search_query%";
    $params = array_fill(0, 3, $search_term);
}

if ($category_id != 'all' && is_numeric($category_id)) {
    $sql .= " AND p.category_id = ?";
    $params[] = $category_id;
}

$sql .= " ORDER BY p.product_name LIMIT 50";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// **IMPORTANT: Handle barcode scan - Auto add to cart WITHOUT SIZE & COLOR**
if (isset($_GET['scan_barcode'])) {
    $scanned_barcode = trim($_GET['scan_barcode']);
    
    if (!empty($scanned_barcode)) {
        try {
            // Find product by barcode
            $stmt = $pdo->prepare("SELECT * FROM products WHERE barcode = ?");
            $stmt->execute([$scanned_barcode]);
            $product = $stmt->fetch();
            
            if ($product) {
                // Check stock availability
                if ($product['quantity'] > 0) {
                    $found = false;
                    foreach ($cart as &$item) {
                        // Check if same product
                        if ($item['id'] == $product['id']) {
                            $item['quantity'] += 1;
                            $item['total'] = $item['quantity'] * $item['sale_price'];
                            $found = true;
                            break;
                        }
                    }
                    
                    if (!$found) {
                        $cart[] = [
                            'id' => $product['id'],
                            'name' => $product['product_name'],
                            'barcode' => $product['barcode'],
                            'brand' => $product['brand'],
                            'sale_price' => $product['sale_price'],
                            'quantity' => 1,
                            'total' => $product['sale_price'] * 1,
                            'image_path' => $product['image_path']
                        ];
                    }
                    
                    $_SESSION['cart'] = $cart;
                    $_SESSION['message'] = "Product scanned: " . $product['product_name'];
                    
                    header('Location: pos.php?success=1');
                    exit();
                    
                } else {
                    $_SESSION['error'] = "Out of stock: " . $product['product_name'];
                    header('Location: pos.php?error=1');
                    exit();
                }
            } else {
                $_SESSION['error'] = "Product not found with barcode: " . $scanned_barcode;
                header('Location: pos.php?error=1');
                exit();
            }
        } catch(PDOException $e) {
            $_SESSION['error'] = "Database error: " . $e->getMessage();
            header('Location: pos.php?error=1');
            exit();
        }
    }
}

// Add product to cart (from product click)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    if (isset($_POST['product_id'])) {
        $product_id = intval($_POST['product_id']);
        $quantity = intval($_POST['quantity'] ?? 1);
        
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch();
        
        if ($product) {
            // Check if enough stock is available
            if ($product['quantity'] < $quantity) {
                $_SESSION['error'] = "Only {$product['quantity']} units available.";
            } else {
                $found = false;
                foreach ($cart as &$item) {
                    // Check if same product
                    if ($item['id'] == $product['id']) {
                        $item['quantity'] += $quantity;
                        $item['total'] = $item['quantity'] * $item['sale_price'];
                        $found = true;
                        break;
                    }
                }
                
                if (!$found) {
                    $cart[] = [
                        'id' => $product['id'],
                        'name' => $product['product_name'],
                        'barcode' => $product['barcode'],
                        'brand' => $product['brand'],
                        'sale_price' => $product['sale_price'],
                        'quantity' => $quantity,
                        'total' => $product['sale_price'] * $quantity,
                        'image_path' => $product['image_path']
                    ];
                }
                
                $_SESSION['cart'] = $cart;
                $_SESSION['message'] = "Product added to cart!";
            }
        } else {
            $_SESSION['error'] = "Product not found!";
        }
        
        header('Location: pos.php');
        exit();
    }
}

// Remove item from cart
if (isset($_GET['remove'])) {
    $remove_id = $_GET['remove'];
    $new_cart = [];
    foreach ($cart as $item) {
        if ($item['id'] != $remove_id) {
            $new_cart[] = $item;
        }
    }
    $_SESSION['cart'] = $new_cart;
    header('Location: pos.php');
    exit();
}

// Update quantity
if (isset($_POST['update_quantity'])) {
    $item_id = $_POST['item_id'];
    $new_qty = intval($_POST['quantity']);
    
    if ($new_qty > 0) {
        foreach ($cart as &$item) {
            if ($item['id'] == $item_id) {
                $item['quantity'] = $new_qty;
                $item['total'] = $item['quantity'] * $item['sale_price'];
                break;
            }
        }
        $_SESSION['cart'] = $cart;
    }
    header('Location: pos.php');
    exit();
}
// Apply discount
if (isset($_POST['apply_discount'])) {
    $discount_value = floatval($_POST['discount_value']);
    $discount_type = $_POST['discount_type'];
    $_SESSION['discount'] = ['value' => $discount_value, 'type' => $discount_type];
    header('Location: pos.php');
    exit();
}

// Clear discount
if (isset($_GET['clear_discount'])) {
    unset($_SESSION['discount']);
    header('Location: pos.php');
    exit();
}

// Clear cart
if (isset($_GET['clear_cart'])) {
    $_SESSION['cart'] = [];
    unset($_SESSION['discount']);
    header('Location: pos.php');
    exit();
}

// Process payment
if (isset($_POST['process_payment'])) {
    // Calculate totals
    $subtotal = 0;
    foreach ($cart as $item) {
        $subtotal += $item['total'];
    }
    
    // Apply discount
    $discount = 0;
    if (isset($_SESSION['discount'])) {
        $discount_data = $_SESSION['discount'];
        if ($discount_data['type'] == 'flat') {
            $discount = $discount_data['value'];
        } else {
            $discount = ($subtotal * $discount_data['value']) / 100;
        }
    }
    
    $tax = (($subtotal - $discount) * $tax_rate) / 100;
    $grand_total = $subtotal - $discount + $tax;
    
    $payment_method = $_POST['payment_method'];
    $amount_paid = floatval($_POST['amount_paid']);
    $change_amount = $amount_paid - $grand_total;
    
    // Validate payment
    if ($payment_method != 'cash' && $amount_paid < $grand_total) {
        $_SESSION['error'] = "Insufficient payment amount!";
        header('Location: pos.php');
        exit();
    }
    
    // Check if cart is empty
    if (empty($cart)) {
        $_SESSION['error'] = "Cart is empty!";
        header('Location: pos.php');
        exit();
    }
    
    // Check stock availability
    $stock_error = false;
    $stock_error_message = '';
    foreach ($cart as $item) {
        $stmt = $pdo->prepare("SELECT quantity, product_name FROM products WHERE id = ?");
        $stmt->execute([$item['id']]);
        $product = $stmt->fetch();
        
        if ($product && $product['quantity'] < $item['quantity']) {
            $stock_error = true;
            $stock_error_message = "Insufficient stock for {$product['product_name']}!";
            break;
        }
    }
    
    if ($stock_error) {
        $_SESSION['error'] = $stock_error_message;
        header('Location: pos.php');
        exit();
    }
    
    // Process sale
    try {
        $pdo->beginTransaction();
        
        // Insert sale record
        $invoice_number = generateInvoiceNumber($pdo);
        $stmt = $pdo->prepare("INSERT INTO sales (invoice_no, user_id, subtotal, discount, tax, grand_total, payment_method) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $invoice_number,
            $user_id,
            $subtotal,
            $discount,
            $tax,
            $grand_total,
            $payment_method
        ]);
        
        $sale_id = $pdo->lastInsertId();
        
        // Insert sale items
        foreach ($cart as $item) {
            $stmt = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, quantity, price, total) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([
                $sale_id,
                $item['id'],
                $item['quantity'],
                $item['sale_price'],
                $item['total']
            ]);
            
            // Update product stock
            $stmt = $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['id']]);
        }
        
        $pdo->commit();
        
        // Store invoice data for receipt
        $_SESSION['invoice_data'] = [
            'invoice_no' => $invoice_number,
            'date' => date('Y-m-d H:i:s'),
            'items' => $cart,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'grand_total' => $grand_total,
            'payment_method' => $payment_method,
            'amount_paid' => $amount_paid,
            'change_amount' => $change_amount,
            'cashier' => $user_name
        ];
        
        // Clear cart
        $_SESSION['cart'] = [];
        unset($_SESSION['discount']);
        
        // Redirect to receipt page
        header('Location: receipt.php?invoice=' . $invoice_number);
        exit();
        
    } catch(PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "Error processing sale: " . $e->getMessage();
        header('Location: pos.php');
        exit();
    }
}

// Calculate cart totals
foreach ($cart as $item) {
    $subtotal += $item['total'];
}

// Apply discount if set
if (isset($_SESSION['discount'])) {
    $discount_data = $_SESSION['discount'];
    if ($discount_data['type'] == 'flat') {
        $discount = $discount_data['value'];
    } else {
        $discount = ($subtotal * $discount_data['value']) / 100;
    }
}

$tax = (($subtotal - $discount) * $tax_rate) / 100;
$grand_total = $subtotal - $discount + $tax;

// Generate invoice number function
function generateInvoiceNumber($pdo) {
    $year = date('Y');
    $month = date('m');
    
    // Get last invoice number
    $stmt = $pdo->prepare("SELECT MAX(invoice_no) as last_invoice FROM sales WHERE invoice_no LIKE 'INV-$year$month-%'");
    $stmt->execute();
    $result = $stmt->fetch();
    
    if ($result && $result['last_invoice']) {
        $last_num = intval(substr($result['last_invoice'], -5));
        $new_num = str_pad($last_num + 1, 5, '0', STR_PAD_LEFT);
    } else {
        $new_num = '00001';
    }
    
    return "INV-$year$month-$new_num";
}

// Helper function to get product image
function getProductImage($image_path) {
    if ($image_path && file_exists('../' . $image_path)) {
        return '../' . $image_path;
    }
    return 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0ibm9uZSIgc3Ryb2tlPSIjNmM3NTdkIiBzdHJva2Utd2lkdGg9IjEiIHN0cm9rZS1saW5lY2FwPSJyb3VuZCIgc3Ryb2tlLWxpbmVqb2luPSJyb3VuZCI+PHJlY3QgeD0iMyIgeT0iMyIgd2lkdGg9IjE4IiBoZWlnaHQ9IjE4IiByeD0iMiIgcnk9IjIiPjwvcmVjdD48Y2lyY2xlIGN4PSI4LjUiIGN5PSI4LjUiIHI9IjEuNSI+PC9jaXJjbGU+PHBvbHlsaW5lIHBvaW50cz0iMjEgMTUgMTYgMTAgNSAyMSI+PC9wb2x5bGluZT48L3N2Zz4=';
}

// Check for messages
$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS - <?php echo SITE_NAME; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

<style>
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&display=swap');

body { 
    background-color: #f8fafc; 
    font-family: 'Plus Jakarta Sans', sans-serif; 
    margin: 0; 
    overflow: hidden;
}

/* GAP-LESS FLEX LAYOUT */
.app-container {
    display: flex;
    width: 100%;
    min-height: 100vh;
}

.sidebar-column {
    width: 260px;
    flex-shrink: 0;
    background: #1e293b;
    color: white;
}

.main-wrapper {
    flex-grow: 1;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    background: #f8fafc;
}

.top-nav { 
    background: #083072;
    padding: 18px 30px; 
    display: flex; 
    justify-content: space-between; 
    align-items: center; 
    z-index: 100;
}
.top-nav h5 { color: #ffffff; font-weight: 700; margin: 0; }

.content-padding { 
    padding: 20px; 
    height: calc(100vh - 70px);
    overflow: hidden;
}

/* POS Layout */
.pos-layout {
    display: flex;
    height: 100%;
    gap: 20px;
}

/* Products Panel */
.products-panel {
    flex: 0 0 70%;
    display: flex;
    flex-direction: column;
    background: white;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

/* Cart Panel - EVEN MORE COMPACT */
.cart-panel {
    flex: 0 0 30%;
    display: flex;
    flex-direction: column;
    background: white;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

/* Panel Headers - IMPROVED */
.panel-header {
    padding: 10px 15px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.panel-header h3 {
    margin: 0;
    font-size: 0.9rem;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
}

/* Cart Header Actions */
.cart-header-actions {
    display: flex;
    align-items: center;
    gap: 8px;
}

.cart-count-badge {
    background: #083072;
    color: white;
    padding: 1px 6px;
    border-radius: 10px;
    font-size: 0.7rem;
    font-weight: 600;
}

.clear-cart-btn {
    background: #ef4444;
    color: white;
    border: none;
    padding: 3px 8px;
    border-radius: 5px;
    font-size: 0.7rem;
    font-weight: 500;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 3px;
    transition: all 0.2s;
}

.clear-cart-btn:hover {
    background: #dc2626;
}

/* Barcode Scanner */
.barcode-section {
    padding: 10px 15px;
    /* background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%); */
    border-bottom: 1px solid #e2e8f0;
}

.barcode-input {
    border-radius: 8px;
    border: 2px solid #083072;
    padding: 6px 10px;
    font-size: 13px;
    transition: all 0.3s;
    height: 38px;
}

.barcode-input:focus {
    border-color: #083072;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
}

.scan-btn {
    height: 38px;
    font-weight: 600;
    border-radius: 8px;
    padding: 0 12px;
    font-size: 13px;
}

/* Categories */
.categories-container {
    padding: 8px 15px;
    border-bottom: 1px solid #e2e8f0;
    background: white;
}

.categories-scroll {
    display: flex;
    gap: 5px;
    overflow-x: auto;
    padding-bottom: 5px;
}

.category-badge {
    padding: 5px 10px;
    border-radius: 5px;
    background: #f1f5f9;
    color: #475569;
    font-size: 0.75rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    white-space: nowrap;
    border: 1px solid transparent;
}

.category-badge:hover {
    background: #e2e8f0;
}

.category-badge.active {
    background: #083072;
    color: white;
    border-color: #083072;
}

/* Products Grid */
.products-grid {
    flex: 1;
    padding: 10px;
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
    gap: 10px;
    overflow-y: auto;
}

.product-card {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 10px;
    cursor: pointer;
    transition: all 0.3s;
    position: relative;
    display: flex;
    flex-direction: column;
    height: 180px;
}

.product-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 12px rgba(0,0,0,0.08);
    border-color: #083072;
}

.product-image-container {
    width: 100%;
    height: 70px;
    background: #f8fafc;
    border-radius: 6px;
    overflow: hidden;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #e2e8f0;
}

.product-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.product-name {
    font-size: 0.8rem;
    font-weight: 600;
    color: #1e293b;
    margin-bottom: 3px;
    line-height: 1.2;
    height: 30px;
    overflow: hidden;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
}

.product-price {
    font-size: 0.9rem;
    font-weight: 700;
    color: #059669;
    margin-bottom: 3px;
}

.product-stock {
    font-size: 0.7rem;
    color: #64748b;
    background: #f1f5f9;
    padding: 2px 5px;
    border-radius: 4px;
    display: inline-block;
}

.stock-badge {
    position: absolute;
    top: 6px;
    right: 6px;
    font-size: 0.6rem;
    padding: 1px 4px;
    border-radius: 3px;
    font-weight: 600;
    z-index: 1;
}

.stock-low {
    background: #fef3c7;
    color: #92400e;
}

.stock-out {
    background: #fee2e2;
    color: #991b1b;
}

.disabled-product {
    opacity: 0.6;
    cursor: not-allowed;
}

.disabled-product:hover {
    transform: none !important;
    box-shadow: none !important;
    border-color: #e2e8f0 !important;
}

/* Cart Items - ULTRA COMPACT */
.cart-items-container {
    flex: 1;
    overflow-y: auto;
    padding: 8px;
    max-height: 45vh;
}

.cart-item {
    display: flex;
    align-items: center;
    padding: 8px;
    border-bottom: 1px solid #f1f5f9;
    transition: background 0.2s;
    background: white;
    border-radius: 6px;
    margin-bottom: 5px;
    position: relative;
    border: 1px solid #f1f5f9;
    min-height: 55px;
}

.cart-item:hover {
    background: #f8fafc;
    border-color: #e2e8f0;
}

.cart-item-image {
    width: 35px;
    height: 35px;
    border-radius: 5px;
    object-fit: cover;
    margin-right: 8px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    flex-shrink: 0;
}

.cart-item-details {
    flex: 1;
    min-width: 0;
}

.cart-item-name {
    font-weight: 600;
    font-size: 0.75rem;
    margin-bottom: 2px;
    color: #1e293b;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.cart-item-price {
    font-size: 0.7rem;
    color: #64748b;
    margin-bottom: 5px;
    font-weight: 500;
}

/* Quantity Controls - COMPACT */
.cart-item-qty-container {
    display: flex;
    align-items: center;
    margin-top: 5px;
}

.cart-item-qty-display {
    min-width: 25px;
    text-align: center;
    font-weight: 600;
    color: #1e293b;
    font-size: 0.8rem;
    background: #f1f5f9;
    padding: 1px 4px;
    border-radius: 3px;
    border: 1px solid #e2e8f0;
}

.qty-btn {
    width: 22px;
    height: 22px;
    border: 1px solid #e2e8f0;
    background: white;
    border-radius: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-size: 0.7rem;
    color: #475569;
    transition: all 0.2s;
}

.qty-btn:hover {
    background: #f1f5f9;
    border-color: #cbd5e1;
}

/* Item Total - COMPACT */
.cart-item-total {
    font-weight: 700;
    color: #059669;
    text-align: right;
    font-size: 0.85rem;
    position: absolute;
    right: 35px;
    top: 8px;
    min-width: 60px;
}

.cart-item-remove {
    color: #ef4444;
    background: none;
    border: none;
    width: 20px;
    height: 20px;
    border-radius: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    position: absolute;
    top: 8px;
    right: 8px;
    transition: all 0.2s;
    font-size: 0.7rem;
}

.cart-item-remove:hover {
    background: #fee2e2;
}

/* Cart Summary - MORE COMPACT */
.cart-summary {
    padding: 10px 12px;
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 4px;
    font-size: 0.75rem;
    color: #475569;
}

.total-row {
    font-size: 0.9rem;
    font-weight: 700;
    color: #1e293b;
    margin-top: 5px;
    padding-top: 5px;
    border-top: 2px solid #e2e8f0;
}

/* Payment Section - ULTRA COMPACT */
.payment-section {
    padding: 10px 12px;
    border-top: 1px solid #e2e8f0;
    background: white;
}

/* Discount Form - COMPACT */
.discount-form {
    margin-bottom: 8px;
    background: #fff8e1;
    padding: 6px;
    border-radius: 5px;
}

.discount-form .form-control,
.discount-form .form-select {
    font-size: 0.75rem;
    padding: 4px 6px;
    height: 28px;
}

.discount-form .btn {
    padding: 4px;
    font-size: 0.75rem;
}

/* Payment Form - COMPACT */
.payment-form label {
    font-size: 0.75rem;
    font-weight: 600;
    color: #475569;
    margin-bottom: 3px;
}

.payment-form .form-select,
.payment-form .form-control {
    font-size: 0.75rem;
    padding: 5px 8px;
    height: 32px;
    border-radius: 5px;
}

.amount-buttons {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 4px;
    margin-top: 5px;
}

.amount-btn {
    padding: 4px;
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 4px;
    font-size: 0.7rem;
    font-weight: 500;
    transition: all 0.2s;
    cursor: pointer;
    color: #475569;
    text-align: center;
}

.amount-btn:hover {
    background: #f1f5f9;
    border-color: #cbd5e1;
}

/* Complete Sale Button - COMPACT */
.complete-sale-btn {
    width: 100%;
    padding: 10px;
    font-size: 0.85rem;
    font-weight: 600;
    background: linear-gradient(135deg, #059669, #047857);
    border: none;
    margin-top: 10px;
    border-radius: 6px;
    color: white;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
}

.complete-sale-btn:hover {
    background: linear-gradient(135deg, #047857, #065f46);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
}

.complete-sale-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    transform: none !important;
    box-shadow: none !important;
}

/* Empty States */
.empty-state {
    text-align: center;
    padding: 20px 12px;
    color: #64748b;
}

.empty-state i {
    font-size: 1.5rem;
    margin-bottom: 6px;
    opacity: 0.3;
}

.empty-state h5 {
    font-size: 0.85rem;
    margin-bottom: 4px;
    color: #475569;
}

.empty-state p {
    font-size: 0.75rem;
}

/* Messages - AUTO DISMISS */
.alert {
   border-radius: 6px;
    border: none;
     margin: 0 12px 8px 12px;
    padding: 8px 12px 8px 12px; 
    font-size: 0.8rem;
    animation: slideInDown 0.3s ease, slideOutUp 0.3s ease 2.7s forwards;
}

@keyframes slideInDown {
    from {
        transform: translateY(-20px);
        opacity: 0;
    }
    to {
        transform: translateY(0);
        opacity: 1;
    }
}

@keyframes slideOutUp {
    from {
        transform: translateY(0);
        opacity: 1;
    }
    to {
        transform: translateY(-20px);
        opacity: 0;
        display: none;
    }
}

/* Custom Scrollbar */
.products-grid::-webkit-scrollbar,
.cart-items-container::-webkit-scrollbar,
.categories-scroll::-webkit-scrollbar {
    width: 3px;
    height: 3px;
}

.products-grid::-webkit-scrollbar-track,
.cart-items-container::-webkit-scrollbar-track,
.categories-scroll::-webkit-scrollbar-track {
    background: #f1f5f9;
}

.products-grid::-webkit-scrollbar-thumb,
.cart-items-container::-webkit-scrollbar-thumb,
.categories-scroll::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 2px;
}

.products-grid::-webkit-scrollbar-thumb:hover,
.cart-items-container::-webkit-scrollbar-thumb:hover,
.categories-scroll::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}

/* Search Box */
.search-box {
    max-width: 200px;
}

.search-input {
    border-radius: 6px;
    border: 1px solid #e2e8f0;
    padding: 4px 6px;
    font-size: 0.8rem;
}

/* Fix for barcode scanner buffer issue */
.scanner-warning {
    font-size: 0.65rem;
    color: #6b7280;
    background: #f3f4f6;
    padding: 4px 6px;
    border-radius: 3px;
    border-left: 2px solid #083072;
    margin-top: 3px;
    display: none;
}

/* Improved spacing for smaller screens */
@media (max-width: 1200px) {
    .pos-layout {
        flex-direction: column;
    }
    
    .products-panel,
    .cart-panel {
        flex: 0 0 auto;
        height: 50vh;
    }
}
</style>
</head>
<body>
    <div class="app-container">
        <div class="sidebar-column">
            <?php include '../includes/sidebar.php'; ?>
        </div>
        
        <div class="main-wrapper">
            <!-- Top Navigation Bar -->
            <header class="top-nav">
                <h5 class="mb-0 fw-bold">POS/New Sale</h5>
                <span class="badge bg-white text-dark p-2 px-3"><?php echo date('d M, Y'); ?></span>
            </header>
                
            <!-- Main Content -->
            <div class="content-padding">
                <!-- Messages -->
                <?php if ($message): ?>
                    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        <?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <!-- POS Layout -->
                <div class="pos-layout">
                    <!-- Left Panel - Products -->
                    <div class="products-panel">
                        <!-- Panel Header -->
                        <div class="panel-header">
                            <div class="d-flex justify-content-between align-items-center gap-3">
                                <h3>
                                    <i class="fas fa-boxes me-2 text-primary"></i> Products
                                    <span class="badge bg-primary ms-2"><?php echo count($products); ?></span>
                                </h3>
                                <div class="search-box">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white border-end-0">
                                            <i class="fas fa-search text-muted"></i>
                                        </span>
                                        <input type="text" id="globalSearch" class="form-control border-start-0 search-input" 
                                               placeholder="Search products...">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Barcode Scanner - FIXED for buffer issue -->
                        <div class="barcode-section">
                            <div class="row g-2 align-items-center">
                                <div class="col-md-8">
                                    <div class="input-group">
                                        <span class="input-group-text bg-primary text-white border-primary">
                                            <i class="fas fa-barcode"></i>
                                        </span>
                                        <input type="text" class="form-control barcode-input" 
                                               id="barcodeInput" 
                                               placeholder="Scan or enter barcode..." 
                                               autocomplete="off" autofocus>
                                        <button class="btn btn-primary scan-btn px-3" onclick="manualScanBarcode()">
                                            <i class="fas fa-search me-1"></i> Scan
                                        </button>
                                    </div>
                                    <div class="scanner-warning mt-1" id="scannerWarning">
                                        <i class="fas fa-info-circle me-1"></i>
                                        Enter barcode and press Scan or Enter key
                                    </div>
                                </div>
                               
                            </div>
                        </div>
                        
                        <!-- Categories -->
                        <div class="categories-container">
                            <div class="categories-scroll">
                                <div class="category-badge <?php echo $category_id == 'all' ? 'active' : ''; ?>" 
                                     onclick="filterCategory('all')">
                                    <i class="fas fa-boxes me-1"></i> All
                                </div>
                                <?php foreach ($categories as $category): ?>
                                <div class="category-badge <?php echo $category_id == $category['id'] ? 'active' : ''; ?>" 
                                     onclick="filterCategory(<?php echo $category['id']; ?>)">
                                    <i class="fas fa-tag me-1"></i> <?php echo htmlspecialchars($category['name']); ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- Products Grid -->
                        <div class="products-grid" id="productsContainer">
                            <?php foreach ($products as $product): 
                                $is_low_stock = $product['quantity'] > 0 && $product['quantity'] <= $product['min_stock_alert'];
                                $is_out_of_stock = $product['quantity'] <= 0;
                                $product_image = getProductImage($product['image_path']);
                            ?>
                            <div class="product-card <?php echo $is_out_of_stock ? 'disabled-product' : ''; ?>" 
                                 id="product-<?php echo $product['id']; ?>"
                                 onclick="<?php echo !$is_out_of_stock ? 'addToCart(' . $product['id'] . ')' : ''; ?>"
                                 data-name="<?php echo htmlspecialchars($product['product_name']); ?>"
                                 data-price="<?php echo $product['sale_price']; ?>"
                                 data-stock="<?php echo $product['quantity']; ?>"
                                 data-barcode="<?php echo $product['barcode']; ?>">
                                
                                <?php if ($is_low_stock): ?>
                                <div class="stock-badge stock-low">
                                    <i class="fas fa-exclamation-triangle me-1"></i> Low
                                </div>
                                <?php elseif ($is_out_of_stock): ?>
                                <div class="stock-badge stock-out">
                                    <i class="fas fa-ban me-1"></i> Out
                                </div>
                                <?php endif; ?>
                                
                                <div class="product-image-container">
                                    <img src="<?php echo $product_image; ?>" 
                                         alt="<?php echo htmlspecialchars($product['product_name']); ?>"
                                         class="product-image"
                                         onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0ibm9uZSIgc3Ryb2tlPSIjNmM3NTdkIiBzdHJva2Utd2lkdGg9IjEiIHN0cm9rZS1saW5lY2FwPSJyb3VuZCIgc3Ryb2tlLWxpbmVqb2luPSJyb3VuZCI+PHJlY3QgeD0iMyIgeT0iMyIgd2lkdGg9IjE4IiBoZWlnaHQ9IjE4IiByeD0iMiIgcnk9IjIiPjwvcmVjdD48Y2lyY2xlIGN4PSI4LjUiIGN5PSI4LjUiIHI9IjEuNSI+PC9jaXJjbGU+PHBvbHlsaW5lIHBvaW50cz0iMjEgMTUgMTYgMTAgNSAyMSI+PC9wb2x5bGluZT48L3N2Zz4='">
                                </div>
                                
                                <div class="product-name">
                                    <?php echo htmlspecialchars($product['product_name']); ?>
                                </div>
                                
                                <div class="product-price">
                                    <?php echo $currency_symbol; ?> <?php echo number_format($product['sale_price'], 2); ?>
                                </div>
                                
                                <div class="d-flex justify-content-between align-items-center mt-auto">
                                    <div class="product-stock">
                                        <i class="fas fa-box me-1"></i> <?php echo $product['quantity']; ?>
                                    </div>
                                    <?php if ($product['brand']): ?>
                                    <div class="text-muted small" style="font-size: 0.7rem;">
                                        <?php echo $product['brand']; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <!-- Right Panel - Cart (COMPACT) -->
                    <div class="cart-panel">
                        <!-- Cart Header -->
                       
                            <div class="panel-header">
                                <h3>
                                    <i class="fas fa-shopping-cart me-2 text-primary"></i> Cart
                                    <span class="cart-count-badge"><?php echo count($cart); ?></span>
                                </h3>
                                
                                <?php if (!empty($cart)): ?>
                                <div class="cart-header-actions">
                                    <button class="clear-cart-btn" onclick="clearCart()">
                                        <i class="fas fa-trash-alt"></i> Clear
                                    </button>
                                </div>
                                <?php endif; ?>
                            </div>
                        
                                <!-- Cart Items -->
                                <div class="cart-items-container">
                                    <?php if (empty($cart)): ?>
                                    <div class="empty-state">
                                        <i class="fas fa-shopping-cart"></i>
                                        <h5>Your cart is empty</h5>
                                        <p class="text-muted">Add products by clicking or scanning</p>
                                    </div>
                                    <?php else: ?>
                                        <?php foreach ($cart as $item): 
                                            $item_image = getProductImage($item['image_path'] ?? '');
                                        ?>
                                        <div class="cart-item" id="cart-item-<?php echo $item['id']; ?>">
                                            <img src="<?php echo $item_image; ?>" 
                                                alt="<?php echo htmlspecialchars($item['name']); ?>"
                                                class="cart-item-image"
                                                onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzUiIGhlaWdodD0iMzUiIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0ibm9uZSIgc3Ryb2tlPSIjNmM3NTdkIiBzdHJva2Utd2lkdGg9IjEiIHN0cm9rZS1saW5lY2FwPSJyb3VuZCIgc3Ryb2tlLWxpbmVqb2luPSJyb3VuZCI+PHJlY3QgeD0iMyIgeT0iMyIgd2lkdGg9IjE4IiBoZWlnaHQ9IjE4IiByeD0iMiIgcnk9IjIiPjwvcmVjdD48Y2lyY2xlIGN4PSI4LjUiIGN5PSI4LjUiIHI9IjEuNSI+PC9jaXJjbGU+PHBvbHlsaW5lIHBvaW50cz0iMjEgMTUgMTYgMTAgNSAyMSI+PC9wb2x5bGluZT48L3N2Zz4='">
                                            
                                            <div class="cart-item-details">
                                                <div class="cart-item-name">
                                                    <?php echo htmlspecialchars($item['name']); ?>
                                                </div>
                                                
                                                <!-- Quantity Controls -->
                                                <div class="cart-item-qty-container">
                                                    <button class="qty-btn" onclick="updateQuantity(<?php echo $item['id']; ?>, -1)">
                                                        <i class="fas fa-minus"></i>
                                                    </button>
                                                    <span class="cart-item-qty-display mx-1" id="qty-<?php echo $item['id']; ?>">
                                                        <?php echo $item['quantity']; ?>
                                                    </span>
                                                    <button class="qty-btn" onclick="updateQuantity(<?php echo $item['id']; ?>, 1)">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            
                                            <!-- Item Total -->
                                            <div class="cart-item-total">
                                                <?php echo $currency_symbol; ?> <?php echo number_format($item['total'], 2); ?>
                                            </div>
                                            
                                            <button class="cart-item-remove" onclick="removeItem(<?php echo $item['id']; ?>)">
                                                <i class="fas fa-times"></i>
                                            </button>
                                            
                                            <!-- Hidden form for quantity update -->
                                            <form method="POST" class="quantity-form" id="qty-form-<?php echo $item['id']; ?>">
                                                <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                                <input type="hidden" name="quantity" id="hidden-qty-<?php echo $item['id']; ?>" value="<?php echo $item['quantity']; ?>">
                                                <input type="hidden" name="update_quantity" value="1">
                                            </form>
                                        </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                        <!-- Cart Summary -->
                        <div class="cart-summary">
                            <div class="summary-row">
                                <span>Subtotal:</span>
                                <span><?php echo $currency_symbol; ?> <?php echo number_format($subtotal, 2); ?></span>
                            </div>
                            
                            <?php if ($discount > 0): ?>
                            <div class="summary-row text-danger">
                                <span>Discount:</span>
                                <span>-<?php echo $currency_symbol; ?> <?php echo number_format($discount, 2); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <div class="summary-row">
                                <span>Tax (<?php echo $tax_rate; ?>%):</span>
                                <span><?php echo $currency_symbol; ?> <?php echo number_format($tax, 2); ?></span>
                            </div>
                            
                            <div class="summary-row total-row">
                                <span>Total:</span>
                                <span><?php echo $currency_symbol; ?> <?php echo number_format($grand_total, 2); ?></span>
                            </div>
                        </div>
                        
                        <!-- Payment Section -->
                        <div class="payment-section">
                            <!-- Discount Form -->
                            <form method="POST" class="discount-form">
                                <div class="row g-2 align-items-center">
                                    <div class="col-5">
                                        <select name="discount_type" class="form-select form-select-sm">
                                            <option value="percentage">%</option>
                                            <option value="flat">Fixed</option>
                                        </select>
                                    </div>
                                    <div class="col-5">
                                        <input type="number" name="discount_value" class="form-control form-control-sm" 
                                               placeholder="Value" step="0.01" min="0">
                                    </div>
                                    <div class="col-2">
                                        <button type="submit" name="apply_discount" class="btn btn-warning btn-sm w-100">
                                            <i class="fas fa-percentage"></i>
                                        </button>
                                    </div>
                                </div>
                            </form>
                            
                            <!-- Payment Form -->
                            <form id="paymentForm" method="POST" class="payment-form" onsubmit="return validatePayment()">
                                <!-- Payment Method -->
                                <div class="mb-3">
                                    <label class="form-label">Payment Method</label>
                                    <select name="payment_method" id="paymentMethod" class="form-select">
                                        <option value="cash" selected>Cash</option>
                                        <option value="card">Card</option>
                                        <option value="online">Online</option>
                                    </select>
                                </div>
                                
                                <!-- Amount Paid -->
                                <div class="mb-3">
                                    <label class="form-label">Amount Paid</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><?php echo $currency_symbol; ?></span>
                                        <input type="number" name="amount_paid" id="amountPaid" 
                                               class="form-control" 
                                               value="<?php echo number_format($grand_total, 2, '.', ''); ?>"
                                               step="0.01" min="0" required>
                                    </div>
                                    
                                    
                                </div>
                                
                                <!-- Quick Actions -->
                                <div class="quick-actions">
                                    <button type="submit" name="process_payment" 
                                            class="quick-action-btn btn-success complete-sale-btn" 
                                            <?php echo empty($cart) ? 'disabled' : ''; ?>>
                                        <i class="fas fa-check-circle me-1"></i> 
                                        Complete
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        $(document).ready(function() {
            // Focus barcode input
            $('#barcodeInput').focus();
            
            // Variables to prevent multiple scans
            let isScanning = false;
            let lastScannedBarcode = '';
            let lastScanTime = 0;
            
            // **FIXED: Remove problematic auto-scan on input**
            // Only show warning when user starts typing
            $('#barcodeInput').on('input', function() {
                const barcode = $(this).val().trim();
                if (barcode.length > 0) {
                    $('#scannerWarning').show();
                }
            });
            
            // Global search
            $('#globalSearch').on('input', function() {
                const searchTerm = $(this).val().toLowerCase();
                $('.product-card').each(function() {
                    const productName = $(this).data('name').toLowerCase();
                    const productBarcode = $(this).data('barcode').toLowerCase();
                    
                    const match = productName.includes(searchTerm) || 
                                 productBarcode.includes(searchTerm);
                    
                    $(this).toggle(match);
                });
            });
            
            // Add product from grid
            window.addToCart = function(productId) {
                if ($('#product-' + productId).hasClass('disabled-product')) {
                    showToast('This product is out of stock!', 'warning');
                    return;
                }
                
                // Create and submit form
                const form = $('<form>', {
                    method: 'POST',
                    action: ''
                }).css('display', 'none');
                
                $('<input>').attr({
                    type: 'hidden',
                    name: 'product_id',
                    value: productId
                }).appendTo(form);
                
                $('<input>').attr({
                    type: 'hidden',
                    name: 'add_to_cart',
                    value: '1'
                }).appendTo(form);
                
                $('body').append(form);
                form.submit();
            };
            
            // **FIXED: Manual barcode scan function - No auto-trigger**
            window.manualScanBarcode = function() {
                const barcode = $('#barcodeInput').val().trim();
                const currentTime = Date.now();
                
                if (!barcode) {
                    showToast('Please enter a barcode', 'warning');
                    $('#barcodeInput').focus();
                    return;
                }
                
                if (isScanning) {
                    showToast('Already scanning...', 'warning');
                    return;
                }
                
                // Check if same barcode was scanned within 2 seconds
                if (barcode === lastScannedBarcode && (currentTime - lastScanTime) < 2000) {
                    showToast('Same barcode scanned too quickly!', 'warning');
                    setTimeout(() => {
                        $('#barcodeInput').val('').focus();
                    }, 500);
                    return;
                }
                
                isScanning = true;
                lastScannedBarcode = barcode;
                lastScanTime = currentTime;
                
                // Add visual feedback
                $('#barcodeInput').addClass('border-success').removeClass('border-primary');
                
                // Show scanning message
                showToast('Scanning barcode...', 'info');
                
                // Redirect with barcode parameter
                setTimeout(() => {
                    window.location.href = 'pos.php?scan_barcode=' + encodeURIComponent(barcode);
                }, 300);
            };
            
            // Filter by category
            window.filterCategory = function(categoryId) {
                window.location.href = `pos.php?category_id=${categoryId}`;
            };
            
            // Update quantity
            window.updateQuantity = function(itemId, change) {
                const qtyElement = $('#qty-' + itemId);
                const hiddenInput = $('#hidden-qty-' + itemId);
                let currentQty = parseInt(qtyElement.text());
                
                if (change === -1 && currentQty <= 1) {
                    // If decreasing from 1, remove item
                    removeItem(itemId);
                    return;
                }
                
                const newQty = currentQty + change;
                if (newQty < 1) return;
                
                qtyElement.text(newQty);
                hiddenInput.val(newQty);
                
                // Submit the form
                $('#qty-form-' + itemId).submit();
            };
            
            // Remove item from cart
            window.removeItem = function(itemId) {
                if (confirm('Remove this product from cart?')) {
                    window.location.href = `pos.php?remove=${itemId}`;
                }
            };
            
            // Clear cart
            window.clearCart = function() {
                if (confirm('Clear all items from cart?')) {
                    window.location.href = 'pos.php?clear_cart=1';
                }
            };
            
            // Set amount paid
            window.setAmount = function(amount) {
                $('#amountPaid').val(amount.toFixed(2)).focus();
            };
            
            // Add amount to current value
            window.addAmount = function(amount) {
                const current = parseFloat($('#amountPaid').val()) || 0;
                $('#amountPaid').val((current + amount).toFixed(2)).focus();
            };
            
            // Payment validation
            window.validatePayment = function() {
                const amountPaid = parseFloat($('#amountPaid').val()) || 0;
                const grandTotal = <?php echo $grand_total; ?>;
                const paymentMethod = $('#paymentMethod').val();
                
                if (paymentMethod !== 'cash' && amountPaid < grandTotal) {
                    showToast('Insufficient payment amount for non-cash payment!', 'warning');
                    return false;
                }
                
                if (<?php echo empty($cart) ? 'true' : 'false'; ?>) {
                    showToast('Cart is empty! Add products to complete sale.', 'warning');
                    return false;
                }
                
                return true;
            };
            
            // Barcode scanner enter key handler
            $('#barcodeInput').on('keypress', function(e) {
                if (e.which === 13) {
                    e.preventDefault();
                    if ($(this).val().trim() && !isScanning) {
                        manualScanBarcode();
                    }
                }
            });
            
            // Show warning if out of stock product is clicked
            $('.disabled-product').on('click', function(e) {
                showToast('This product is out of stock!', 'warning');
                return false;
            });
            
            // Toast notification
            function showToast(message, type) {
                // Remove existing toasts
                $('.toast-container').remove();
                
                const bgColor = type === 'success' ? '#10b981' : 
                               type === 'warning' ? '#f59e0b' : 
                               type === 'danger' ? '#ef4444' : '#3b82f6';
                
                const toastHtml = `
                    <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 9999;">
                        <div class="toast align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true" style="background-color: ${bgColor}">
                            <div class="d-flex">
                                <div class="toast-body py-2 px-3" style="font-size: 0.9rem;">
                                    <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
                                    ${message}
                                </div>
                                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                            </div>
                        </div>
                    </div>
                `;
                
                $('body').append(toastHtml);
                $('.toast').toast({ delay: 3000 }).toast('show');
            }
            
            // Reset barcode input border on focus
            $('#barcodeInput').on('focus', function() {
                $(this).removeClass('border-success').addClass('border-primary');
                $('#scannerWarning').hide();
            });
            
            // Hide warning when input loses focus
            $('#barcodeInput').on('blur', function() {
                $('#scannerWarning').hide();
            });
        });
    </script>
</body>
</html>