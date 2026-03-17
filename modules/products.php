<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

if (!isAdmin()) {
    die("Access Denied! Admin access required.");
}

$action = $_GET['action'] ?? '';
$id = (int)($_GET['id'] ?? 0);
$message = '';
$error = '';

// Get barcode settings
$barcode_settings = getBarcodeSettings();
$barcode_type = $barcode_settings['type'];
$barcode_prefix = $barcode_settings['prefix'];
$barcode_width = $barcode_settings['width'];
$barcode_height = $barcode_settings['height'];
$show_barcode_text = $barcode_settings['show_text'];

// Image upload configuration
$upload_dir = '../uploads/products/';
$allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$max_size = 5 * 1024 * 1024; // 5MB

// Create upload directory if it doesn't exist
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_product'])) {
        // Add new product
        $product_name = trim($_POST['product_name']);
        $category = $_POST['category'];
        $brand = trim($_POST['brand'] ?? '');
        $supplier_id = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
        $purchase_price = (float)$_POST['purchase_price'];
        $sale_price = (float)$_POST['sale_price'];
        $quantity = (int)$_POST['quantity'];
        $min_stock_alert = (int)$_POST['min_stock_alert'];
        
        // Barcode is now OPTIONAL
        $barcode = trim($_POST['barcode'] ?? '');
        
        // Validate barcode if provided
        if (!empty($barcode) && !validateBarcodeFormat($barcode, $barcode_type)) {
            $error = "Invalid barcode format. Expected format: $barcode_type (Scanned: " . strlen($barcode) . " characters)";
        }
        
        // Validate required fields
        if (empty($product_name) || empty($category) || empty($purchase_price) || 
            empty($sale_price) || $quantity < 0 || $min_stock_alert < 0) {
            $error = "Please fill in all required fields.";
        }
        
        if (empty($error) && $sale_price < $purchase_price) {
            $error = "Sale price should be greater than or equal to purchase price.";
        }
        
        // Handle image upload
        $image_path = null;
        if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
            $file_name = $_FILES['product_image']['name'];
            $file_tmp = $_FILES['product_image']['tmp_name'];
            $file_size = $_FILES['product_image']['size'];
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            
            if (!in_array($file_ext, $allowed_types)) {
                $error = "Invalid file type. Allowed types: " . implode(', ', $allowed_types);
            } elseif ($file_size > $max_size) {
                $error = "File is too large. Maximum size: 5MB";
            }
            
            if (empty($error)) {
                $unique_name = uniqid('product_', true) . '.' . $file_ext;
                $target_path = $upload_dir . $unique_name;
                
                if (move_uploaded_file($file_tmp, $target_path)) {
                    $image_path = 'uploads/products/' . $unique_name;
                } else {
                    $error = "Failed to upload image.";
                }
            }
        } elseif (isset($_FILES['product_image']) && $_FILES['product_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $error = "Image upload error: " . $_FILES['product_image']['error'];
        }
        
        if (empty($error)) {
            try {
                // Generate barcode if empty
                if (empty($barcode)) {
                    $barcode = generateUniqueBarcode();
                }
                
                // Check if barcode already exists
                $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE barcode = ?");
                $check_stmt->execute([$barcode]);
                if ($check_stmt->fetchColumn() > 0) {
                    if (empty($_POST['barcode'])) {
                        $barcode = generateUniqueBarcode();
                    } else {
                        $error = "Barcode already exists in the database. This product may already be added.";
                    }
                }
                
                if (empty($error)) {
                    // Get category_id from categories table
                    $category_id = null;
                    $stmt = $pdo->prepare("SELECT id FROM categories WHERE name = ?");
                    $stmt->execute([$category]);
                    $cat_data = $stmt->fetch();
                    if ($cat_data) {
                        $category_id = $cat_data['id'];
                    }
                    
                    // Insert product
                    $sql = "INSERT INTO products (product_name, category, brand, supplier_id, purchase_price, 
                            sale_price, quantity, min_stock_alert, barcode, category_id, image_path) 
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        $product_name, $category, $brand, $supplier_id, $purchase_price, $sale_price,
                        $quantity, $min_stock_alert, $barcode, $category_id, $image_path
                    ]);
                    
                    $product_id = $pdo->lastInsertId();
                    
                    $message = "Product added successfully! Product ID: $product_id, Barcode: $barcode";
                    
                    // Check stock alert
                    if ($quantity <= $min_stock_alert) {
                        $_SESSION['warning'] = "Low stock alert: Product '$product_name' has only $quantity units left (minimum: $min_stock_alert).";
                    }
                    
                    header('Location: products.php?message=' . urlencode($message));
                    exit();
                }
                
            } catch(PDOException $e) {
                if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                    $error = "Barcode already exists in the database.";
                } else {
                    $error = "Error adding product: " . $e->getMessage();
                }
            }
        }
    } 
    elseif (isset($_POST['update_product'])) {
        // Update existing product
        $product_name = trim($_POST['product_name']);
        $category = $_POST['category'];
        $brand = trim($_POST['brand'] ?? '');
        $supplier_id = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
        $purchase_price = (float)$_POST['purchase_price'];
        $sale_price = (float)$_POST['sale_price'];
        $quantity = (int)$_POST['quantity'];
        $min_stock_alert = (int)$_POST['min_stock_alert'];
        $barcode = trim($_POST['barcode'] ?? '');
        
        // If barcode is empty, generate one
        if (empty($barcode)) {
            $barcode = generateUniqueBarcode();
        }
        
        // Validate barcode format if provided
        if (!empty($barcode) && !validateBarcodeFormat($barcode, $barcode_type)) {
            $error = "Invalid barcode format. Expected format: $barcode_type";
        }
        
        // Check if barcode is being changed and already exists for another product
        if (empty($error)) {
            $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE barcode = ? AND id != ?");
            $check_stmt->execute([$barcode, $id]);
            if ($check_stmt->fetchColumn() > 0) {
                $error = "Barcode already exists for another product.";
            }
        }
        
        if (empty($error) && $sale_price < $purchase_price) {
            $error = "Sale price should be greater than or equal to purchase price.";
        }
        
        // Handle image upload for update
        $image_path = null;
        $delete_image = isset($_POST['delete_image']) && $_POST['delete_image'] == '1';
        
        // Get current image path
        $current_image = null;
        if ($id > 0) {
            $stmt = $pdo->prepare("SELECT image_path FROM products WHERE id = ?");
            $stmt->execute([$id]);
            $current_image = $stmt->fetchColumn();
        }
        
        if ($delete_image && $current_image) {
            $old_file_path = '../' . $current_image;
            if (file_exists($old_file_path)) {
                unlink($old_file_path);
            }
            $image_path = null;
        } elseif (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
            // Upload new image
            $file_name = $_FILES['product_image']['name'];
            $file_tmp = $_FILES['product_image']['tmp_name'];
            $file_size = $_FILES['product_image']['size'];
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            
            if (!in_array($file_ext, $allowed_types)) {
                $error = "Invalid file type. Allowed types: " . implode(', ', $allowed_types);
            } elseif ($file_size > $max_size) {
                $error = "File is too large. Maximum size: 5MB";
            }
            
            if (empty($error)) {
                // Delete old image if exists
                if ($current_image) {
                    $old_file_path = '../' . $current_image;
                    if (file_exists($old_file_path)) {
                        unlink($old_file_path);
                    }
                }
                
                $unique_name = uniqid('product_', true) . '.' . $file_ext;
                $target_path = $upload_dir . $unique_name;
                
                if (move_uploaded_file($file_tmp, $target_path)) {
                    $image_path = 'uploads/products/' . $unique_name;
                } else {
                    $error = "Failed to upload image.";
                }
            }
        } elseif (isset($_FILES['product_image']) && $_FILES['product_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $error = "Image upload error: " . $_FILES['product_image']['error'];
        } else {
            // Keep existing image
            $image_path = $current_image;
        }
        
        if (empty($error)) {
            try {
                // Get category_id
                $category_id = null;
                $stmt = $pdo->prepare("SELECT id FROM categories WHERE name = ?");
                $stmt->execute([$category]);
                $cat_data = $stmt->fetch();
                if ($cat_data) {
                    $category_id = $cat_data['id'];
                }
                
                // Update product
                $sql = "UPDATE products SET 
                        product_name = ?, category = ?, brand = ?, supplier_id = ?, 
                        purchase_price = ?, sale_price = ?, quantity = ?, min_stock_alert = ?, 
                        barcode = ?, category_id = ?, image_path = ?
                        WHERE id = ?";
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    $product_name, $category, $brand, $supplier_id, $purchase_price, $sale_price,
                    $quantity, $min_stock_alert, $barcode, $category_id, $image_path, $id
                ]);
                
                // Check stock alert
                if ($quantity <= $min_stock_alert) {
                    $_SESSION['warning'] = "Low stock alert: Product '$product_name' has only $quantity units left (minimum: $min_stock_alert).";
                }
                
                $message = "Product updated successfully!";
                header('Location: products.php?message=' . urlencode($message));
                exit();
            } catch(PDOException $e) {
                $error = "Error updating product: " . $e->getMessage();
            }
        }
    } 
    elseif (isset($_POST['delete_product'])) {
        // Delete product
        $delete_id = (int)($_POST['id'] ?? 0);
        try {
            // Get product details
            $stmt = $pdo->prepare("SELECT product_name, image_path FROM products WHERE id = ?");
            $stmt->execute([$delete_id]);
            $product_data = $stmt->fetch();
            $product_name = $product_data['product_name'];
            $image_path = $product_data['image_path'];
            
            // Check if product is used in sales
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM sale_items WHERE product_id = ?");
            $stmt->execute([$delete_id]);
            $sale_count = $stmt->fetchColumn();
            
            if ($sale_count > 0) {
                $error = "Cannot delete product. It has been used in $sale_count sales. Delete sales first or set product quantity to 0 instead.";
            } else {
                // Delete image file if exists
                if ($image_path) {
                    $image_file = '../' . $image_path;
                    if (file_exists($image_file)) {
                        unlink($image_file);
                    }
                }
                
                // Delete from database
                $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
                $stmt->execute([$delete_id]);
                
                $message = "Product '$product_name' deleted successfully!";
                header('Location: products.php?message=' . urlencode($message));
                exit();
            }
        } catch(PDOException $e) {
            $error = "Error deleting product: " . $e->getMessage();
        }
    }
}

// Generate unique barcode
function generateUniqueBarcode() {
    global $pdo, $barcode_prefix;
    
    $prefix = $barcode_prefix ?: 'AUTO';
    
    do {
        $unique_id = $prefix . time() . rand(100, 999);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE barcode = ?");
        $stmt->execute([$unique_id]);
        $exists = $stmt->fetchColumn();
    } while ($exists > 0);
    
    return $unique_id;
}

// Validate barcode format
function validateBarcodeFormat($barcode, $type) {
    $barcode = trim($barcode);
    if (empty($barcode)) {
        return true;
    }
    
    switch($type) {
        case 'EAN13':
            return (strlen($barcode) == 13 && preg_match('/^[0-9]{13}$/', $barcode));
        case 'Code128':
        default:
            return (strlen($barcode) > 0 && preg_match('/^[A-Za-z0-9\-]+$/', $barcode));
    }
}

// Check for messages
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}
if (isset($_SESSION['warning'])) {
    $warning = $_SESSION['warning'];
    unset($_SESSION['warning']);
}

// Fetch product for edit
$product = null;
if ($action == 'edit' && $id > 0) {
    $stmt = $pdo->prepare("SELECT p.*, s.name as supplier_name FROM products p 
                          LEFT JOIN suppliers s ON p.supplier_id = s.id 
                          WHERE p.id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    
    if (!$product) {
        $error = "Product not found!";
        header('Location: products.php');
        exit();
    }
}

// Fetch all products with supplier info
$search = $_GET['search'] ?? '';
$category_filter = $_GET['category'] ?? '';
$stock_status_filter = $_GET['stock_status'] ?? '';

$query = "SELECT p.*, s.name as supplier_name FROM products p 
          LEFT JOIN suppliers s ON p.supplier_id = s.id 
          WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (p.product_name LIKE ? OR p.barcode LIKE ? OR p.brand LIKE ? OR s.name LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
}

if (!empty($category_filter) && $category_filter != 'all') {
    $query .= " AND p.category = ?";
    $params[] = $category_filter;
}

// Apply stock status filter
if (!empty($stock_status_filter)) {
    if ($stock_status_filter == 'low') {
        $query .= " AND p.quantity <= p.min_stock_alert AND p.quantity > 0";
    } elseif ($stock_status_filter == 'out') {
        $query .= " AND p.quantity <= 0";
    } elseif ($stock_status_filter == 'ok') {
        $query .= " AND p.quantity > p.min_stock_alert";
    }
}

$query .= " ORDER BY p.product_name";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Get categories, suppliers and statistics in single queries for better performance
try {
    // Categories from both tables
    $categories_result = $pdo->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category");
    $categories_table_result = $pdo->query("SELECT name FROM categories ORDER BY name");
    
    $all_categories = [];
    foreach ($categories_table_result as $cat) {
        $all_categories[] = $cat['name'];
    }
    foreach ($categories_result as $cat) {
        if (!empty($cat['category']) && !in_array($cat['category'], $all_categories)) {
            $all_categories[] = $cat['category'];
        }
    }
    sort($all_categories);
    
    // Suppliers
    $suppliers = $pdo->query("SELECT id, name FROM suppliers ORDER BY name")->fetchAll();
    
    // Statistics in single query
    $stats_stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_products,
            SUM(quantity * sale_price) as total_value,
            SUM((sale_price - purchase_price) * quantity) as total_profit,
            SUM(CASE WHEN quantity <= min_stock_alert AND quantity > 0 THEN 1 ELSE 0 END) as low_stock,
            SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock
        FROM products
    ");
    $stats = $stats_stmt->fetch();
    
    $total_products = $stats['total_products'] ?? 0;
    $total_value = $stats['total_value'] ?? 0;
    $total_profit = $stats['total_profit'] ?? 0;
    $low_stock = $stats['low_stock'] ?? 0;
    $out_of_stock = $stats['out_of_stock'] ?? 0;
    
} catch(PDOException $e) {
    $total_products = $total_value = $low_stock = $out_of_stock = $total_profit = 0;
    $all_categories = [];
    $suppliers = [];
}

// Helper function to format currency
function formatCurrency($amount) {
    global $settings;
    $currency_symbol = $settings['currency_symbol'] ?? 'PKR';
    return $currency_symbol . ' ' . number_format($amount, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Management - Professional POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Barcode Library -->
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap');
        
        body { 
            background-color: #f8fafc; 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            margin: 0; 
            overflow-x: hidden; 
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

        /* CUSTOM NAVBAR COLOR */
        .top-nav { 
            background: #083072;
            padding: 18px 30px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            z-index: 100;
        }
        .top-nav h5 { color: #ffffff; font-weight: 700; margin: 0; }

        /* CONTENT STYLES */
        .card-table { 
            background: white; 
            border: 1px solid #e2e8f0; 
            border-radius: 12px; 
            overflow: hidden; 
            box-shadow: 0 1px 3px rgba(0,0,0,0.1); 
        }
        .table thead th { 
            background: #f8fafc; 
            color: #64748b; 
            font-size: 0.75rem; 
            text-transform: uppercase; 
            padding: 15px 20px; 
            border-bottom: 1px solid #e2e8f0; 
        }
        .table tbody td { 
            padding: 15px 20px; 
            border-bottom: 1px solid #f1f5f9; 
            vertical-align: middle; 
        }
        
        .btn-pro { 
            padding: 8px 16px; 
            border-radius: 8px; 
            font-weight: 500; 
            transition: 0.2s; 
        }
        .btn-dark-pro { 
            background: #0f172a; 
            color: white; 
            border: none; 
        }
        .btn-dark-pro:hover { 
            background: #1e293b; 
            color: white; 
        }

        .search-input { 
            border-radius: 10px; 
            border: 1px solid #e2e8f0; 
            padding: 10px 15px; 
        }

        /* Product specific styles */
        .stock-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        .stock-in { background: #d1fae5; color: #065f46; }
        .stock-low { background: #fef3c7; color: #92400e; }
        .stock-out { background: #fee2e2; color: #991b1b; }
        
        .profit-badge {
            background: #dbeafe;
            color: #1e40af;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .product-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        
        .category-badge {
            background: #f0f9ff;
            color: #0369a1;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .barcode-badge {
            background: #f5f3ff;
            color: #5b21b6;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
            font-family: monospace;
            cursor: pointer;
        }
        
        .action-btn {
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            background: white;
            transition: all 0.2s;
        }
        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        /* Modal styles */
        .modal-header {
            border-bottom: 1px solid #e2e8f0;
        }
        
        .form-label {
            font-weight: 500;
            font-size: 0.875rem;
            color: #475569;
            margin-bottom: 6px;
        }
        
        .required:after {
            content: " *";
            color: #dc3545;
        }
        
        /* Stats cards */
        .stat-card {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            height: 100%;
            transition: transform 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 8px 0 4px 0;
        }
        
        .stat-label {
            font-size: 0.875rem;
            color: #64748b;
        }
        
        /* Barcode Scanner Styles */
        .barcode-input-group {
            position: relative;
        }
        
        .barcode-scan-btn {
            position: absolute;
            right: 5px;
            top: 50%;
            transform: translateY(-50%);
            z-index: 3;
            background: #4f46e5;
            color: white;
            border: none;
            border-radius: 6px;
            padding: 6px 12px;
            font-size: 0.875rem;
            cursor: pointer;
        }
        
        .barcode-scan-btn:hover {
            background: #4338ca;
        }
        
        .scanner-active {
            animation: pulse 1.5s infinite;
            border-color: #10b981 !important;
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.4); }
            70% { box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }
        
        .barcode-preview-container {
            margin-top: 15px;
            text-align: center;
        }
        
        .barcode-preview {
            width: 100%;
            height: 80px;
            background: #f8f9fa;
            border: 1px dashed #dee2e6;
            border-radius: 8px;
            margin-top: 10px;
            padding: 10px;
        }
        
        .scan-instruction {
            font-size: 0.85em;
            color: #6c757d;
            background: #f8f9fa;
            padding: 10px 15px;
            border-radius: 8px;
            border-left: 4px solid #10b981;
            margin-bottom: 20px;
        }
        
        .optional-badge {
            background: #6c757d;
            color: white;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.75em;
            margin-left: 5px;
        }
        
        .barcode-info-text {
            font-size: 0.8rem;
            color: #6c757d;
            margin-top: 5px;
        }
        
        .barcode-info-text i {
            color: #4f46e5;
        }
    </style>
</head>
<body>

<div class="app-container">
    <div class="sidebar-column">
        <?php include_once '../includes/sidebar.php'; ?>
    </div>

    <div class="main-wrapper">
        <header class="top-nav">
            <h5 class="mb-0 fw-bold">Product Management</h5>
            <span class="badge bg-white text-dark p-2 px-3"><?php echo date('d M, Y'); ?></span>
        </header>

        <div class="p-4">
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger border-0 shadow-sm mb-4">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($warning)): ?>
                <div class="alert alert-warning alert-dismissible fade show border-0 shadow-sm mb-4">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo htmlspecialchars($warning); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Statistics Cards -->
            <div class="row g-4 mb-4">
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="d-flex align-items-center">
                            <div class="stat-icon me-3" style="background: #f0f9ff; color: #0369a1;">
                                <i class="fas fa-box"></i>
                            </div>
                            <div>
                                <div class="stat-value"><?php echo $total_products; ?></div>
                                <div class="stat-label">Total Products</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="d-flex align-items-center">
                            <div class="stat-icon me-3" style="background: #f0fdf4; color: #16a34a;">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                            <div>
                                <div class="stat-value"><?php echo formatCurrency($total_value); ?></div>
                                <div class="stat-label">Stock Value</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="d-flex align-items-center">
                            <div class="stat-icon me-3" style="background: #fefce8; color: #ca8a04;">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <div>
                                <div class="stat-value"><?php echo formatCurrency($total_profit); ?></div>
                                <div class="stat-label">Profit Potential</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="d-flex align-items-center">
                            <div class="stat-icon me-3" style="background: #fef2f2; color: #dc2626;">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <div>
                                <div class="stat-value"><?php echo $low_stock + $out_of_stock; ?></div>
                                <div class="stat-label">Stock Alerts</div>
                                <small class="text-muted"><?php echo $low_stock; ?> low, <?php echo $out_of_stock; ?> out</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Search and Filter -->
            <div class="card-table mb-4">
                <div class="p-4 border-bottom">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Search Products</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0">
                                    <i class="fas fa-search text-muted"></i>
                                </span>
                                <input type="text" name="search" class="form-control border-start-0 search-input" 
                                       placeholder="Search by name, barcode, brand, or supplier" 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Category</label>
                            <select class="form-select" name="category">
                                <option value="all">All Categories</option>
                                <?php foreach ($all_categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" 
                                    <?php echo $category_filter == $cat ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Stock Status</label>
                            <select class="form-select" name="stock_status">
                                <option value="">All Status</option>
                                <option value="low" <?php echo $stock_status_filter == 'low' ? 'selected' : ''; ?>>Low Stock</option>
                                <option value="out" <?php echo $stock_status_filter == 'out' ? 'selected' : ''; ?>>Out of Stock</option>
                                <option value="ok" <?php echo $stock_status_filter == 'ok' ? 'selected' : ''; ?>>In Stock</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-pro btn-dark-pro shadow-sm w-100">
                                <i class="fas fa-filter me-2"></i> Filter
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Products Table -->
                <div class="p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="mb-0 fw-bold">Products List</h6>
                        <button class="btn btn-pro btn-dark-pro shadow-sm" data-bs-toggle="modal" data-bs-target="#addProductModal">
                            <i class="fas fa-plus me-2"></i> Add Product
                        </button>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Category</th>
                                    <th>Barcode</th>
                                    <th>Stock</th>
                                    <th>Prices</th>
                                    <th>Profit</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($products)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-4 text-muted">
                                            <i class="fas fa-box-open fa-2x mb-3"></i>
                                            <p>No products found</p>
                                            <button class="btn btn-pro btn-dark-pro shadow-sm" data-bs-toggle="modal" data-bs-target="#addProductModal">
                                                <i class="fas fa-plus me-2"></i> Add First Product
                                            </button>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($products as $p): 
                                        $profit = $p['sale_price'] - $p['purchase_price'];
                                        $profit_percent = $p['purchase_price'] > 0 ? ($profit / $p['purchase_price']) * 100 : 0;
                                        
                                        // Stock status
                                        $min_stock = $p['min_stock_alert'] ?? 10;
                                        
                                        if ($p['quantity'] <= 0) {
                                            $stock_status = 'Out of Stock';
                                            $stock_class = 'stock-out';
                                        } elseif ($p['quantity'] <= $min_stock) {
                                            $stock_status = 'Low Stock';
                                            $stock_class = 'stock-low';
                                        } else {
                                            $stock_status = 'In Stock';
                                            $stock_class = 'stock-in';
                                        }
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <?php if ($p['image_path'] && file_exists('../' . $p['image_path'])): ?>
                                                    <img src="<?php echo '../' . $p['image_path']; ?>" 
                                                         alt="<?php echo htmlspecialchars($p['product_name']); ?>"
                                                         class="product-image me-3"
                                                         onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2260%22 height=%2260%22 viewBox=%220 0 60 60%22%3E%3Crect width=%2260%22 height=%2260%22 fill=%22%23f8f9fa%22/%3E%3Ctext x=%2250%25%22 y=%2250%25%22 text-anchor=%22middle%22 dy=%22.3em%22 font-family=%22Arial, sans-serif%22 font-size=%2210%22 fill=%22%236c757d%22%3ENo Image%3C/text%3E%3C/svg%3E'">
                                                <?php else: ?>
                                                    <div class="product-image me-3 d-flex align-items-center justify-content-center" style="background: #f8f9fa;">
                                                        <i class="fas fa-box text-muted"></i>
                                                    </div>
                                                <?php endif; ?>
                                                <div>
                                                    <strong class="d-block"><?php echo htmlspecialchars($p['product_name']); ?></strong>
                                                    <small class="text-muted"><?php echo htmlspecialchars($p['brand'] ?: 'No brand'); ?></small>
                                                    <?php if ($p['supplier_name']): ?>
                                                        <br><small class="text-muted">Supp: <?php echo htmlspecialchars($p['supplier_name']); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="category-badge"><?php echo htmlspecialchars($p['category'] ?? 'Uncategorized'); ?></span>
                                        </td>
                                        <td>
                                            <span class="barcode-badge" onclick="copyToClipboard('<?php echo $p['barcode']; ?>')" 
                                                  title="Click to copy">
                                                <?php echo $p['barcode']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="stock-badge <?php echo $stock_class; ?>">
                                                <?php echo $stock_status; ?>
                                            </span>
                                            <div class="mt-1">
                                                <small>Qty: <strong><?php echo $p['quantity']; ?></strong></small>
                                                <?php if ($p['quantity'] <= $min_stock): ?>
                                                    <br><small class="text-danger fw-bold">
                                                        <i class="fas fa-exclamation-circle"></i> 
                                                        Alert: <?php echo $p['quantity']; ?>/<?php echo $min_stock; ?>
                                                    </small>
                                                <?php else: ?>
                                                    <br><small class="text-muted">Min: <?php echo $min_stock; ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-column">
                                                <small class="text-muted">Purchase:</small>
                                                <strong><?php echo formatCurrency($p['purchase_price']); ?></strong>
                                                <small class="text-muted mt-1">Sale:</small>
                                                <strong class="text-success"><?php echo formatCurrency($p['sale_price']); ?></strong>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="profit-badge">
                                                <?php echo formatCurrency($profit); ?>
                                                <br>
                                                <small>(<?php echo number_format($profit_percent, 1); ?>%)</small>
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <a href="products.php?action=edit&id=<?php echo $p['id']; ?>" 
                                               class="action-btn me-2" title="Edit">
                                                <i class="fas fa-edit text-primary"></i>
                                            </a>
                                            <button class="action-btn" title="Delete"
                                                    onclick="confirmDelete(<?php echo $p['id']; ?>, '<?php echo addslashes($p['product_name']); ?>')">
                                                <i class="fas fa-trash text-danger"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Product Modal -->
<div class="modal fade" id="addProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow" style="border-radius: 12px;">
            <form method="POST" action="" id="productForm" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-plus-circle me-2"></i>
                        <?php echo $action == 'edit' ? 'Edit Product' : 'Add New Product'; ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php if ($action == 'edit'): ?>
                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                    <?php endif; ?>
                    
                    
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Product Name</label>
                            <input type="text" class="form-control" name="product_name" 
                                   value="<?php echo htmlspecialchars($product['product_name'] ?? ''); ?>" 
                                   required placeholder="e.g., T-Shirt, Jeans, Hoodie, Shoes">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Category</label>
                            <select class="form-select" name="category" required>
                                <option value="">Select Category</option>
                                <?php foreach ($all_categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" 
                                    <?php echo ($product['category'] ?? '') == $cat ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Brand</label>
                            <input type="text" class="form-control" name="brand" 
                                   value="<?php echo htmlspecialchars($product['brand'] ?? ''); ?>" 
                                   placeholder="e.g., Nike, Adidas, Levis, Gucci">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Supplier</label>
                            <select class="form-select" name="supplier_id">
                                <option value="">Select Supplier</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?php echo $supplier['id']; ?>" 
                                    <?php echo ($product['supplier_id'] ?? '') == $supplier['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($supplier['name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Purchase Price</label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo $settings['currency_symbol'] ?? 'PKR'; ?></span>
                                <input type="number" class="form-control" name="purchase_price" 
                                       value="<?php echo $product['purchase_price'] ?? ''; ?>" 
                                       required step="0.01" min="0">
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Sale Price</label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo $settings['currency_symbol'] ?? 'PKR'; ?></span>
                                <input type="number" class="form-control" name="sale_price" 
                                       value="<?php echo $product['sale_price'] ?? ''; ?>" 
                                       required step="0.01" min="0">
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Stock Quantity</label>
                            <input type="number" class="form-control" name="quantity" 
                                   value="<?php echo $product['quantity'] ?? 0; ?>" 
                                   required min="0">
                            <small class="text-muted">Current available quantity</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Min Stock Alert Level</label>
                            <div class="input-group">
                                <input type="number" class="form-control" name="min_stock_alert" 
                                       value="<?php echo isset($product['min_stock_alert']) ? $product['min_stock_alert'] : 10; ?>" 
                                       required min="1" max="100">
                                <span class="input-group-text">units</span>
                            </div>
                            <small class="text-muted">Alert when stock reaches this level</small>
                        </div>
                        
                        <!-- Barcode Section with Scanner -->
                        <div class="col-md-12 mb-3">
                            <label class="form-label small fw-bold">
                                Barcode <span class="optional-badge">Optional</span>
                                <span class="badge bg-info ms-1"><?php echo $barcode_type; ?></span>
                            </label>
                            <div class="barcode-input-group">
                                <input type="text" class="form-control scanner-active" 
                                       name="barcode" 
                                       id="barcodeInput"
                                       value="<?php echo $product['barcode'] ?? ''; ?>"
                                       placeholder="Click Scan button or type manually. Leave empty for auto-generated barcode"
                                       autocomplete="off">
                                <button type="button" class="barcode-scan-btn" 
                                        onclick="activateScanner()" title="Click to activate barcode scanner mode">
                                    <i class="fas fa-barcode me-1"></i> Scan
                                </button>
                            </div>
                            
                            <!-- Barcode Preview -->
                            <div class="barcode-preview-container">
                                <small class="text-muted d-block mb-1">Barcode Preview:</small>
                                <svg id="barcodePreview" class="barcode-preview"></svg>
                                <div id="barcodeText" class="mt-1 font-monospace small">
                                    <?php 
                                        if ($action == 'edit' && $product) {
                                            echo $product['barcode'];
                                        } else {
                                            echo 'Will show barcode preview';
                                        }
                                    ?>
                                </div>
                            </div>
                            
                            <div class="barcode-info-text">
                                <i class="fas fa-info-circle"></i>
                                <?php 
                                    if ($barcode_type == 'EAN13') {
                                        echo 'Enter 13 digits if providing manually | Auto-generated if left empty';
                                    } else {
                                        echo 'Variable length alphanumeric | Auto-generated if left empty';
                                    }
                                ?>
                            </div>
                        </div>
                        
                        <div class="col-md-12 mb-3">
                            <label class="form-label small fw-bold">Product Image</label>
                            <input type="file" class="form-control" name="product_image" 
                                   accept=".jpg,.jpeg,.png,.gif,.webp">
                            <small class="text-muted">Supported formats: JPG, JPEG, PNG, GIF, WEBP (Max: 5MB)</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <?php if ($action == 'edit'): ?>
                        <button type="submit" name="update_product" class="btn btn-primary px-4">
                            Update Product
                        </button>
                    <?php else: ?>
                        <button type="submit" name="add_product" class="btn btn-dark-pro px-4">
                            Add Product
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($action == 'edit' && $product): ?>
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow" style="border-radius: 12px;">
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>
                        Edit Product
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="window.location.href='products.php'"></button>
                </div>
                <div class="modal-body">
                    <div class="scan-instruction">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Barcode Instructions:</strong> You can either manually type a barcode, scan using a barcode scanner, or leave it empty for auto-generation. The barcode field will automatically capture scanned data.
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Product Name</label>
                            <input type="text" class="form-control" name="product_name" 
                                   value="<?php echo htmlspecialchars($product['product_name'] ?? ''); ?>" 
                                   required placeholder="e.g., T-Shirt, Jeans, Hoodie, Shoes">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Category</label>
                            <select class="form-select" name="category" required>
                                <option value="">Select Category</option>
                                <?php foreach ($all_categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" 
                                    <?php echo ($product['category'] ?? '') == $cat ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Brand</label>
                            <input type="text" class="form-control" name="brand" 
                                   value="<?php echo htmlspecialchars($product['brand'] ?? ''); ?>" 
                                   placeholder="e.g., Nike, Adidas, Levis, Gucci">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Supplier</label>
                            <select class="form-select" name="supplier_id">
                                <option value="">Select Supplier</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?php echo $supplier['id']; ?>" 
                                    <?php echo ($product['supplier_id'] ?? '') == $supplier['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($supplier['name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Purchase Price</label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo $settings['currency_symbol'] ?? 'PKR'; ?></span>
                                <input type="number" class="form-control" name="purchase_price" 
                                       value="<?php echo $product['purchase_price'] ?? ''; ?>" 
                                       required step="0.01" min="0">
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Sale Price</label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo $settings['currency_symbol'] ?? 'PKR'; ?></span>
                                <input type="number" class="form-control" name="sale_price" 
                                       value="<?php echo $product['sale_price'] ?? ''; ?>" 
                                       required step="0.01" min="0">
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Stock Quantity</label>
                            <input type="number" class="form-control" name="quantity" 
                                   value="<?php echo $product['quantity'] ?? 0; ?>" 
                                   required min="0">
                            <small class="text-muted">Current available quantity</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold required">Min Stock Alert Level</label>
                            <div class="input-group">
                                <input type="number" class="form-control" name="min_stock_alert" 
                                       value="<?php echo isset($product['min_stock_alert']) ? $product['min_stock_alert'] : 10; ?>" 
                                       required min="1" max="100">
                                <span class="input-group-text">units</span>
                            </div>
                            <small class="text-muted">Alert when stock reaches this level</small>
                        </div>
                        
                        <!-- Barcode Section with Scanner for Edit -->
                        <div class="col-md-12 mb-3">
                            <label class="form-label small fw-bold">
                                Barcode <span class="optional-badge">Optional</span>
                                <span class="badge bg-info ms-1"><?php echo $barcode_type; ?></span>
                            </label>
                            <div class="barcode-input-group">
                                <input type="text" class="form-control scanner-active" 
                                       name="barcode" 
                                       id="editBarcodeInput"
                                       value="<?php echo $product['barcode'] ?? ''; ?>"
                                       placeholder="Click Scan button or type manually. Leave empty for auto-generated barcode"
                                       autocomplete="off">
                                <button type="button" class="barcode-scan-btn" 
                                        onclick="activateEditScanner()" title="Click to activate barcode scanner mode">
                                    <i class="fas fa-barcode me-1"></i> Scan
                                </button>
                            </div>
                            
                            <!-- Barcode Preview for Edit -->
                            <div class="barcode-preview-container">
                                <small class="text-muted d-block mb-1">Barcode Preview:</small>
                                <svg id="editBarcodePreview" class="barcode-preview"></svg>
                                <div id="editBarcodeText" class="mt-1 font-monospace small">
                                    <?php echo $product['barcode']; ?>
                                </div>
                            </div>
                            
                            <div class="barcode-info-text">
                                <i class="fas fa-info-circle"></i>
                                <?php 
                                    if ($barcode_type == 'EAN13') {
                                        echo 'Enter 13 digits if providing manually | Auto-generated if left empty';
                                    } else {
                                        echo 'Variable length alphanumeric | Auto-generated if left empty';
                                    }
                                ?>
                            </div>
                        </div>
                        
                        <div class="col-md-12 mb-3">
                            <label class="form-label small fw-bold">Product Image</label>
                            <?php if ($product['image_path'] && file_exists('../' . $product['image_path'])): ?>
                                <div class="mb-2">
                                    <img src="<?php echo '../' . $product['image_path']; ?>" 
                                         alt="Current Image" 
                                         style="max-width: 200px; max-height: 200px;"
                                         class="img-thumbnail">
                                    <div class="form-check mt-2">
                                        <input class="form-check-input" type="checkbox" name="delete_image" value="1" id="deleteImage">
                                        <label class="form-check-label text-danger" for="deleteImage">
                                            Delete current image
                                        </label>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <input type="file" class="form-control" name="product_image" 
                                   accept=".jpg,.jpeg,.png,.gif,.webp">
                            <small class="text-muted">Upload new image to replace current one (Optional)</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" onclick="window.location.href='products.php'">Cancel</button>
                    <button type="submit" name="update_product" class="btn btn-primary px-4">
                        Update Product
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-body text-center p-4">
                <i class="fas fa-exclamation-triangle text-danger fa-3x mb-3"></i>
                <h5>Are you sure?</h5>
                <p class="text-muted small">You want to delete <span id="delName" class="fw-bold"></span>?</p>
                <form method="POST">
                    <input type="hidden" name="delete_product" value="1">
                    <input type="hidden" name="id" id="delId">
                    <div class="d-flex gap-2 justify-content-center mt-4">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Yes, Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function confirmDelete(id, name) {
        document.getElementById('delId').value = id;
        document.getElementById('delName').innerText = name;
        new bootstrap.Modal(document.getElementById('deleteModal')).show();
    }
    
    function copyToClipboard(text) {
        navigator.clipboard.writeText(text).then(() => {
            alert('Barcode copied to clipboard: ' + text);
        }).catch(err => {
            console.error('Failed to copy: ', err);
        });
    }
    
    <?php if ($action == 'edit' && $product): ?>
        document.addEventListener('DOMContentLoaded', function() {
            new bootstrap.Modal(document.getElementById('editModal')).show();
            
            // Initialize edit barcode preview
            var editBarcode = '<?php echo $product["barcode"]; ?>';
            if (editBarcode) {
                updateBarcodePreview(editBarcode, 'editBarcodePreview', 'editBarcodeText');
            }
            
            // Update edit barcode on input
            document.getElementById('editBarcodeInput').addEventListener('input', function() {
                var barcode = this.value.trim();
                if (barcode) {
                    updateBarcodePreview(barcode, 'editBarcodePreview', 'editBarcodeText');
                } else {
                    document.getElementById('editBarcodeText').textContent = 'Auto-generated barcode will be created';
                    document.getElementById('editBarcodePreview').innerHTML = '';
                }
            });
        });
    <?php endif; ?>
    
    // Barcode scanner functionality
    function activateScanner() {
        const barcodeInput = document.getElementById('barcodeInput');
        barcodeInput.focus();
        barcodeInput.select();
        barcodeInput.classList.add('scanner-active');
        
        // Show instruction
        if (!document.querySelector('.scan-active-message')) {
            const message = document.createElement('div');
            message.className = 'scan-active-message alert alert-info alert-dismissible fade show mt-2';
            message.innerHTML = `
                <i class="fas fa-barcode me-2"></i>
                Scanner mode activated! Focus is on barcode field. Scan barcode now or type manually.
                <button type="button" class="btn-close" onclick="this.parentElement.remove()"></button>
            `;
            barcodeInput.parentNode.parentNode.appendChild(message);
        }
    }
    
    function activateEditScanner() {
        const barcodeInput = document.getElementById('editBarcodeInput');
        barcodeInput.focus();
        barcodeInput.select();
        barcodeInput.classList.add('scanner-active');
        
        // Show instruction
        if (!document.querySelector('.scan-active-message-edit')) {
            const message = document.createElement('div');
            message.className = 'scan-active-message-edit alert alert-info alert-dismissible fade show mt-2';
            message.innerHTML = `
                <i class="fas fa-barcode me-2"></i>
                Scanner mode activated! Focus is on barcode field. Scan barcode now or type manually.
                <button type="button" class="btn-close" onclick="this.parentElement.remove()"></button>
            `;
            barcodeInput.parentNode.parentNode.appendChild(message);
        }
    }
    
    // Auto-focus barcode input when modal opens
    document.addEventListener('DOMContentLoaded', function() {
        const addModal = document.getElementById('addProductModal');
        if (addModal) {
            addModal.addEventListener('shown.bs.modal', function() {
                const barcodeInput = document.getElementById('barcodeInput');
                if (barcodeInput) {
                    barcodeInput.focus();
                    const barcode = barcodeInput.value;
                    if (barcode && barcode.length > 0) {
                        updateBarcodePreview(barcode, 'barcodePreview', 'barcodeText');
                    }
                }
            });
        }
        
        // Initialize barcode preview on input
        const barcodeInput = document.getElementById('barcodeInput');
        if (barcodeInput) {
            barcodeInput.addEventListener('input', function() {
                const barcode = this.value.trim();
                if (barcode) {
                    updateBarcodePreview(barcode, 'barcodePreview', 'barcodeText');
                } else {
                    document.getElementById('barcodeText').textContent = 'Auto-generated barcode will be created';
                    document.getElementById('barcodePreview').innerHTML = '';
                }
            });
            
            // Auto-remove scanner animation after 5 seconds
            barcodeInput.addEventListener('blur', function() {
                setTimeout(() => {
                    this.classList.remove('scanner-active');
                }, 5000);
            });
            
            // Detect scanner input (fast typing)
            let lastKeyTime = 0;
            barcodeInput.addEventListener('keydown', function(e) {
                const currentTime = new Date().getTime();
                if (currentTime - lastKeyTime < 50) { // Less than 50ms between keys = likely scanner
                    this.classList.add('scanner-active');
                }
                lastKeyTime = currentTime;
            });
        }
    });
    
    // Update barcode preview
    function updateBarcodePreview(barcode, previewId = 'barcodePreview', textId = 'barcodeText') {
        const previewElement = document.getElementById(previewId);
        const textElement = document.getElementById(textId);
        
        if (!previewElement || !textElement) return;
        
        textElement.textContent = barcode;
        previewElement.innerHTML = '';
        
        try {
            const barcodeType = '<?php echo $barcode_type; ?>';
            const barcodeWidth = <?php echo $barcode_width; ?>;
            const barcodeHeight = <?php echo $barcode_height; ?>;
            const showText = <?php echo $show_barcode_text ? 'true' : 'false'; ?>;
            
            JsBarcode(`#${previewId}`, barcode, {
                format: barcodeType,
                lineColor: "#000",
                width: barcodeWidth,
                height: barcodeHeight,
                displayValue: showText,
                margin: 10
            });
        } catch(e) {
            // Fallback to CODE128 if specific format fails
            try {
                JsBarcode(`#${previewId}`, barcode, {
                    format: "CODE128",
                    lineColor: "#000",
                    width: 2,
                    height: 60,
                    displayValue: true,
                    margin: 10
                });
            } catch(e2) {
                previewElement.innerHTML = '<div class="text-danger p-2">Invalid barcode format</div>';
            }
        }
    }
    
    // Form validation
    document.getElementById('productForm')?.addEventListener('submit', function(e) {
        const barcodeInput = document.getElementById('barcodeInput');
        const barcode = barcodeInput ? barcodeInput.value.trim() : '';
        const purchase = parseFloat(document.querySelector('input[name="purchase_price"]')?.value) || 0;
        const sale = parseFloat(document.querySelector('input[name="sale_price"]')?.value) || 0;
        
        if (barcode && barcode !== '') {
            const barcodeType = '<?php echo $barcode_type; ?>';
            if (!validateBarcodeFormat(barcode, barcodeType)) {
                e.preventDefault();
                alert('Invalid barcode format for ' + barcodeType + '.\n\n' +
                      'Expected: ' + barcodeType + '\n' +
                      'Entered: ' + barcode + ' (' + barcode.length + ' characters)\n\n' +
                      (barcodeType === 'EAN13' ? 'EAN13 requires exactly 13 digits.' : 'Code128 requires alphanumeric characters.'));
                barcodeInput.focus();
                return false;
            }
        }
        
        if (sale < purchase) {
            e.preventDefault();
            alert('Sale price must be greater than or equal to purchase price.');
            document.querySelector('input[name="sale_price"]').focus();
            return false;
        }
        
        return true;
    });
    
    // Edit form validation
    const editForm = document.querySelector('#editModal form');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            const barcodeInput = document.getElementById('editBarcodeInput');
            const barcode = barcodeInput ? barcodeInput.value.trim() : '';
            const purchase = parseFloat(document.querySelector('#editModal input[name="purchase_price"]')?.value) || 0;
            const sale = parseFloat(document.querySelector('#editModal input[name="sale_price"]')?.value) || 0;
            
            if (barcode && barcode !== '') {
                const barcodeType = '<?php echo $barcode_type; ?>';
                if (!validateBarcodeFormat(barcode, barcodeType)) {
                    e.preventDefault();
                    alert('Invalid barcode format for ' + barcodeType + '.\n\n' +
                          'Expected: ' + barcodeType + '\n' +
                          'Entered: ' + barcode + ' (' + barcode.length + ' characters)\n\n' +
                          (barcodeType === 'EAN13' ? 'EAN13 requires exactly 13 digits.' : 'Code128 requires alphanumeric characters.'));
                    barcodeInput.focus();
                    return false;
                }
            }
            
            if (sale < purchase) {
                e.preventDefault();
                alert('Sale price must be greater than or equal to purchase price.');
                document.querySelector('#editModal input[name="sale_price"]').focus();
                return false;
            }
            
            return true;
        });
    }
    
    function validateBarcodeFormat(barcode, type) {
        barcode = barcode.trim();
        if (!barcode) return true;
        
        switch(type) {
            case 'EAN13':
                return /^[0-9]{13}$/.test(barcode);
            case 'Code128':
            default:
                return /^[A-Za-z0-9\-]+$/.test(barcode);
        }
    }
</script>
</body>
</html>