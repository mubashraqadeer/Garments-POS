<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

if (!isAdmin()) {
    die("Access Denied! Admin access required.");
}

// Get shop settings
$shop_name = defined('COMPANY_NAME') ? COMPANY_NAME : (defined('SITE_NAME_FINAL') ? SITE_NAME_FINAL : 'Grocery POS');
$currency_symbol = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'Rs.';

// Fix for currency symbol issue on hosting
if (empty($currency_symbol) || $currency_symbol === 'Rs.' || is_numeric($currency_symbol)) {
    $currency_symbol = 'Rs.';
}

// Default label settings
$label_width_mm = 50;
$label_height_mm = 30;
$font_size = 8;

// Initialize session if not set
if (!isset($_SESSION['label_products'])) {
    $_SESSION['label_products'] = [];
}

// Get current settings from session or use defaults
$current_settings = $_SESSION['label_settings'] ?? [
    'label_width' => $label_width_mm,
    'label_height' => $label_height_mm,
    'font_size' => $font_size,
    'barcode_type' => 'CODE128',
    'barcode_width' => 2,
    'barcode_height' => 40,
    'display_product_name' => 1,
    'display_prices' => 1,
    'display_shop_name' => 1,
    'display_barcode_number' => 1,
    'display_border' => 0
];

// Ensure minimum values to prevent division by zero
if ($current_settings['label_width'] <= 0) {
    $current_settings['label_width'] = $label_width_mm;
}
if ($current_settings['label_height'] <= 0) {
    $current_settings['label_height'] = $label_height_mm;
}
if ($current_settings['barcode_height'] <= 0) {
    $current_settings['barcode_height'] = 40;
}
if ($current_settings['font_size'] <= 0) {
    $current_settings['font_size'] = $font_size;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_product'])) {
        $product_id = intval($_POST['product_id']);

        if ($product_id > 0) {
            if (!in_array($product_id, $_SESSION['label_products'])) {
                $_SESSION['label_products'][] = $product_id;
            }
            $message = "Product added to labels.";
        }
    } elseif (isset($_POST['remove_product'])) {
        $product_id = intval($_POST['product_id']);
        $key = array_search($product_id, $_SESSION['label_products']);
        if ($key !== false) {
            unset($_SESSION['label_products'][$key]);
            $_SESSION['label_products'] = array_values($_SESSION['label_products']);
            $message = "Product removed from labels.";
        }
    } elseif (isset($_POST['clear_all'])) {
        $_SESSION['label_products'] = [];
        $message = "All products cleared.";
    }

    // Update settings
    if (isset($_POST['label_width']) || isset($_POST['label_height']) || isset($_POST['font_size']) || isset($_POST['barcode_height'])) {
        $new_label_width = floatval($_POST['label_width'] ?? $current_settings['label_width']);
        $new_label_height = floatval($_POST['label_height'] ?? $current_settings['label_height']);
        $new_font_size = intval($_POST['font_size'] ?? $current_settings['font_size']);
        $new_barcode_height = intval($_POST['barcode_height'] ?? $current_settings['barcode_height']);

        // Ensure minimum values
        if ($new_label_width <= 0)
            $new_label_width = $label_width_mm;
        if ($new_label_height <= 0)
            $new_label_height = $label_height_mm;
        if ($new_font_size <= 0)
            $new_font_size = $font_size;
        if ($new_barcode_height <= 0)
            $new_barcode_height = 40;

        $current_settings = [
            'label_width' => $new_label_width,
            'label_height' => $new_label_height,
            'font_size' => $new_font_size,
            'barcode_type' => $_POST['barcode_type'] ?? $current_settings['barcode_type'],
            'barcode_width' => intval($_POST['barcode_width'] ?? $current_settings['barcode_width']),
            'barcode_height' => $new_barcode_height,
            'display_product_name' => isset($_POST['display_product_name']) ? 1 : 0,
            'display_prices' => isset($_POST['display_prices']) ? 1 : 0,
            'display_shop_name' => isset($_POST['display_shop_name']) ? 1 : 0,
            'display_barcode_number' => isset($_POST['display_barcode_number']) ? 1 : 0,
            'display_border' => isset($_POST['display_border']) ? 1 : 0
        ];

        $_SESSION['label_settings'] = $current_settings;
    }
}

// Handle barcode scan/search
$scan_input = $_POST['scan_input'] ?? '';
if (!empty($scan_input)) {
    // Search by barcode OR product name
    $stmt = $pdo->prepare("SELECT p.*, c.name as category_name FROM products p 
                          LEFT JOIN categories c ON p.category_id = c.id 
                          WHERE p.barcode = ? OR p.product_name LIKE ? 
                          LIMIT 1");
    $stmt->execute([$scan_input, "%$scan_input%"]);
    $scanned_product = $stmt->fetch();

    if ($scanned_product) {
        $product_id = $scanned_product['id'];
        if (!in_array($product_id, $_SESSION['label_products'])) {
            $_SESSION['label_products'][] = $product_id;
        }
        $message = "Product added: " . htmlspecialchars($scanned_product['product_name']);
    } else {
        $error = "Product not found: " . htmlspecialchars($scan_input);
    }
}

// Get selected products
$selected_products = [];
if (!empty($_SESSION['label_products'])) {
    $placeholders = implode(',', array_fill(0, count($_SESSION['label_products']), '?'));
    $stmt = $pdo->prepare("SELECT p.*, c.name as category_name FROM products p 
                          LEFT JOIN categories c ON p.category_id = c.id 
                          WHERE p.id IN ($placeholders) 
                          ORDER BY p.product_name");
    $stmt->execute($_SESSION['label_products']);
    $selected_products = $stmt->fetchAll();
}

// Get search results
$search = $_POST['search'] ?? '';
$search_results = [];
if (!empty($search)) {
    $stmt = $pdo->prepare("SELECT p.*, c.name as category_name FROM products p 
                          LEFT JOIN categories c ON p.category_id = c.id 
                          WHERE p.product_name LIKE ? OR p.barcode LIKE ? OR p.brand LIKE ?
                          ORDER BY p.product_name LIMIT 10");
    $search_term = "%$search%";
    $stmt->execute([$search_term, $search_term, $search_term]);
    $search_results = $stmt->fetchAll();
}

// Helper function to format price
function formatPrice($amount)
{
    global $currency_symbol;
    return $currency_symbol . ' ' . number_format($amount, 2);
}

// Helper function to clean barcode for specific formats
function cleanBarcodeForPrinting($barcode, $format)
{
    if (empty($barcode)) {
        return '1234567890';
    }

    if ($format == 'EAN13') {
        // Remove non-numeric
        $barcode = preg_replace('/[^0-9]/', '', $barcode);
        // Pad or truncate to 13 digits
        if (strlen($barcode) < 13) {
            $barcode = str_pad($barcode, 13, '0', STR_PAD_RIGHT);
        } else {
            $barcode = substr($barcode, 0, 13);
        }
    }

    return $barcode;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Label Generation - <?php echo defined('SITE_NAME_FINAL') ? SITE_NAME_FINAL : 'Grocery POS'; ?></title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">

    <!-- Barcode Library -->
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap');

        body {
            background-color: #f8fafc;
            font-family: 'Plus Jakarta Sans', sans-serif;
            margin: 0;
            overflow-x: hidden;
        }

        .app-container {
            display: flex;
            width: 100%;
        }

        .sidebar-column {
            width: 260px;
            flex-shrink: 0;
            height: 100vh;
            background: #1e293b;
        }

        .main-wrapper {
            flex-grow: 1;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .top-nav {
            background: #083072;
            padding: 18px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 100;
            border-bottom: 1px solid #e2e8f0;
            /* box-shadow: 0 2px 10px rgba(0,0,0,0.05); */
        }

        .top-nav h5 {
            color: white;
            font-weight: 700;
            margin: 0;
            font-size: 1.25rem;
        }

        .content-padding {
            padding: 30px;
            flex-grow: 1;
        }

        .card-custom {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            /* box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); */
            margin-bottom: 20px;
        }

        .card-header-custom {
            background-color: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            padding: 15px 20px;
            font-weight: 600;
            color: #0f172a;
            font-size: 0.95rem;
        }

        .card-body-custom {
            padding: 20px;
        }

        .settings-table {
            width: 100%;
            margin-bottom: 15px;
        }

        .settings-table td {
            padding: 8px 0;
            vertical-align: middle;
        }

        .settings-table .label {
            font-weight: 500;
            color: #475569;
            font-size: 0.9rem;
        }

        .dimension-input {
            width: 70px;
            text-align: center;
            padding: 6px 8px;
            font-size: 0.85rem;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
        }

        .mm-label {
            color: #64748b;
            font-size: 0.8rem;
            margin-left: 5px;
        }

        .search-box,
        .scan-box {
            margin-bottom: 15px;
        }

        .scan-input {
            font-size: 0.9rem;
            padding: 10px 12px;
            padding-right: 50px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
        }

        .scan-btn {
            position: absolute;
            right: 2px;
            top: 50%;
            transform: translateY(-50%);
            background: #2563eb;
            border: none;
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 0.85rem;
            cursor: pointer;
        }

        /* Product Table */
        .product-table {
            width: 100%;
            font-size: 0.85rem;
            border-collapse: separate;
            border-spacing: 0;
        }

        .product-table th {
            font-weight: 600;
            color: #475569;
            background-color: #f1f5f9;
            padding: 12px 15px;
            text-align: left;
            border-bottom: 2px solid #e2e8f0;
            font-size: 0.85rem;
        }

        .product-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        /* Label Preview - IMPROVED DESIGN */
        .preview-wrapper {
            background: #e9ecef;
            border-radius: 16px;
            padding: 40px 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 450px;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }

        .label-preview {
            background: white;
            text-align: center;
            box-shadow: none !important;
            border:
                <?php echo $current_settings['display_border'] ? '2px solid #000' : '1px dashed #adb5bd'; ?>
            ;
            width:
                <?php echo $current_settings['label_width'] * 3; ?>
                px;
            height:
                <?php echo $current_settings['label_height'] * 3; ?>
                px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-around;
            padding: 5px;
            box-sizing: border-box;
            border-radius: 8px;
            transition: all 0.3s ease;
            margin: 0 auto;
            overflow: hidden;
        }

        .preview-shop-name {
            font-weight: 800;
            margin-bottom: 2px;
            text-transform: uppercase;
            line-height: 1.1;
            font-size:
                <?php echo max(7, $current_settings['font_size'] + 1); ?>
                pt;
            width: 100%;
            overflow: hidden;
            white-space: normal; /* Allow wrap to prevent cutting */
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            color: #000;
        }

        .preview-product-name {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            width: 100%;
            font-size:
                <?php echo $current_settings['font_size']; ?>
                pt;
            font-weight: 500;
            margin-bottom: 4px;
            color: #333;
        }

        .preview-price {
            font-weight: 800;
            margin-top: 5px;
            font-size:
                <?php echo max(10, $current_settings['font_size'] + 4); ?>
                pt;
            color: #000;
        }

        .preview-barcode-number {
            display: none; /* Hidden because JsBarcode now displays it */
            font-size:
                <?php echo max(5, $current_settings['font_size'] - 2); ?>
                pt;
            margin-top: 2px;
            color: #333;
            font-family: monospace;
            width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .preview-barcode {
            margin: 2px 0;
            width: 95%;
            height:
                <?php echo $current_settings['barcode_height']; ?>
                px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .preview-barcode svg {
            max-height: 100% !important;
            display: block !important;
            margin: 0 auto;
        }

        /* Print Button */
        .print-btn {
            padding: 12px 30px;
            font-size: 1rem;
            font-weight: 600;
            width: 100%;
            background: #0f172a;
            border: none;
            border-radius: 8px;
            color: white;
        }

        .print-btn:hover {
            background: #1e293b;
            color: white;
        }

        .print-btn:disabled {
            background: #94a3b8;
            cursor: not-allowed;
        }

        /* Status Indicator */
        .status-indicator {
            font-size: 0.7rem;
            padding: 2px 8px;
            border-radius: 12px;
            margin-left: 5px;
            font-weight: 500;
        }

        .status-active {
            background-color: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .status-inactive {
            background-color: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        /* Form Elements */
        .form-check-input:checked {
            background-color: #2563eb;
            border-color: #2563eb;
        }

        .form-check {
            padding-left: 2.5em;
            min-height: 1.8em;
            margin-bottom: 0.5rem;
        }

        .form-check-label {
            font-size: 0.9rem;
            color: #475569;
            font-weight: 500;
        }

        .no-products {
            text-align: center;
            padding: 40px 20px;
            color: #64748b;
        }

        .no-products i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: #cbd5e1;
        }

        .toggle-btn {
            display: none;
            position: fixed;
            top: 15px;
            left: 15px;
            z-index: 1001;
            background: #1e293b;
            color: white;
            border: none;
            padding: 10px 14px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.2rem;
        }

        /* Search Results */
        .search-result-item {
            border-bottom: 1px solid #e2e8f0;
            padding: 10px 0;
        }

        .search-result-item:last-child {
            border-bottom: none;
        }

        .product-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .product-details {
            flex: 1;
        }

        /* Print Styles - IMPROVED */
        @page {
            margin: 8mm;
        }

        /* Full-page border frame - hidden on screen, visible on print when border ON */
        #pageBorderFrame {
            display: none;
        }

        @media print {
            * {
                box-shadow: none !important;
                -webkit-box-shadow: none !important;
            }

            body,
            html {
                background: white !important;
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                height: 100% !important;
            }

            /* Full-page border frame: covers exactly one page using fixed positioning */
            #pageBorderFrame {
                display:
                    <?php echo $current_settings['display_border'] ? 'block' : 'none'; ?>
                    !important;
                position: fixed !important;
                top: 0 !important;
                left: 0 !important;
                right: 0 !important;
                bottom: 0 !important;
                border: 2px solid #000 !important;
                box-sizing: border-box !important;
                pointer-events: none !important;
                z-index: 9999 !important;
            }

            .no-print,
            .sidebar-column,
            .top-nav,
            .toggle-btn,
            .btn,
            footer {
                display: none !important;
            }

            .main-wrapper {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                height: 100% !important;
                background: white !important;
            }

            .content-padding {
                padding: 0 !important;
                margin: 0 !important;
                background: white !important;
            }

            .preview-wrapper {
                background: none !important;
                padding: 0 !important;
                margin: 0 !important;
                min-height: auto !important;
                display: flex !important;
                justify-content: center !important;
                align-items: center !important;
                page-break-after: avoid !important;
                width: 100% !important;
                border: none !important;
            }

            .label-preview {
                box-shadow: none !important;
                border-radius: 0 !important;
                border: none !important;
                margin: 0 auto !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                width:
                    <?php echo $current_settings['label_width']; ?>
                    mm !important;
                height:
                    <?php echo $current_settings['label_height']; ?>
                    mm !important;
                display: flex !important;
                flex-direction: column !important;
                align-items: center !important;
                justify-content: center !important;
                padding: 1mm !important;
                box-sizing: border-box !important;
                overflow: visible !important;
                gap: 0 !important;
            }

            /* Tighten all text inside label for print */
            .label-preview .preview-shop-name {
                font-weight: 800 !important;
                font-size: <?php echo max(6, $current_settings['font_size']); ?>pt !important;
                margin: 0 !important;
                line-height: 1.1 !important;
                text-transform: uppercase !important;
                white-space: normal !important;
                display: -webkit-box !important;
                -webkit-line-clamp: 2 !important;
                -webkit-box-orient: vertical !important;
            }

            .label-preview .preview-product-name {
                font-weight: 500 !important;
                font-size: <?php echo max(5, $current_settings['font_size'] - 1); ?>pt !important;
                margin: 1mm 0 !important;
                line-height: 1.1 !important;
            }

            .label-preview .preview-price {
                font-weight: 800 !important;
                font-size: <?php echo max(8, $current_settings['font_size'] + 2); ?>pt !important;
                margin: 1mm 0 0 0 !important;
                line-height: 1.1 !important;
            }

            .label-preview .preview-barcode-number {
                display: none !important;
            }

            /* Barcode container smaller for print */
            .label-preview .preview-barcode {
                margin: 0 !important;
                height:
                    <?php echo min($current_settings['barcode_height'], 20); ?>
                    px !important;
            }

            /* Remove border from card container in print */
            .card-custom {
                border: none !important;
                border-radius: 0 !important;
            }

            /* Make barcode SVG background fully transparent in print */
            .preview-barcode svg,
            #previewBarcode {
                background: transparent !important;
                max-width: 100% !important;
                height:
                    <?php echo min($current_settings['barcode_height'], 20); ?>
                    px !important;
            }

            /* Remove white fill from barcode SVG background rect */
            #previewBarcode rect:first-child {
                fill: transparent !important;
            }
        }

        @media (max-width: 768px) {
            .toggle-btn {
                display: block;
            }

            .sidebar-column {
                position: fixed;
                z-index: 1000;
                transform: translateX(-100%);
                transition: transform 0.3s;
            }

            .sidebar-column.active {
                transform: translateX(0);
            }

            .main-wrapper {
                margin-left: 0;
                width: 100%;
            }

            .top-nav {
                padding: 15px 20px;
            }

            .content-padding {
                padding: 20px 15px;
            }

            .preview-wrapper {
                padding: 20px 10px;
            }

            .label-preview {
                width:
                    <?php echo $current_settings['label_width'] * 2.5; ?>
                    px;
                height:
                    <?php echo $current_settings['label_height'] * 2.5; ?>
                    px;
            }
        }
    </style>
</head>

<body>

    <!-- Full-page border frame (visible only in print when border is ON) -->
    <div id="pageBorderFrame"></div>

    <!-- Toggle Button for Mobile -->
    <button class="toggle-btn no-print" id="sidebarToggle">
        <i class="fas fa-bars"></i>
    </button>
    
    <!-- Main Layout -->
    <div class="app-container">
        <div class="sidebar-column">
            <?php include '../includes/sidebar.php'; ?>
        </div>
        
        <div class="main-wrapper">
            <nav class="top-nav no-print">
                <h5><i class="fas fa-tag me-2"></i> Label Generation</h5>
                <div class="d-flex align-items-center">
                    <span class="badge bg-white text-primary p-2 px-3 rounded-pill">
                        <i class="far fa-calendar-alt me-1"></i> <?php echo date('d M, Y'); ?>
                    </span>
                </div>
            </nav>
            
            <!-- Main Content -->
            <div class="content-padding">
                <!-- Messages -->
                <?php if (isset($message)): ?>
                        <div class="alert alert-success alert-dismissible fade show mb-4 border-0 shadow-sm no-print" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo htmlspecialchars($message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                        <div class="alert alert-danger alert-dismissible fade show mb-4 border-0 shadow-sm no-print" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <?php echo htmlspecialchars($error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                <?php endif; ?>
                
                <form method="POST" id="mainForm">
                    <div class="row">
                        <!-- Left Column: Product Selection -->
                        <div class="col-md-4 no-print">
                            <div class="card-custom">
                                <div class="card-header-custom no-print">
                                    <strong><i class="fas fa-search me-2"></i>Find Products</strong>
                                </div>
                                <div class="card-body-custom">
                                    <!-- Scan Box -->
                                    <div class="scan-box">
                                        <div class="position-relative">
                                            <input type="text" name="scan_input" 
                                                   class="form-control scan-input" 
                                                   placeholder="Scan barcode or search..." 
                                                   autocomplete="off"
                                                   id="scanInput">
                                            <button type="submit" name="scan" class="scan-btn">
                                                <i class="fas fa-barcode"></i>
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <!-- Search Box -->
                                    <div class="mb-3">
                                        <input type="text" name="search" class="form-control" 
                                               placeholder="Type to search products..." 
                                               value="<?php echo htmlspecialchars($search); ?>"
                                               id="searchInput">
                                    </div>
                                    
                                    <!-- Search Results -->
                                    <?php if (!empty($search) && !empty($search_results)): ?>
                                        <div class="search-results mt-3">
                                            <h6 class="fw-bold mb-3">Search Results</h6>
                                            <?php foreach ($search_results as $product): ?>
                                                <div class="search-result-item">
                                                    <div class="product-info">
                                                        <div class="product-details">
                                                            <strong><?php echo htmlspecialchars($product['product_name']); ?></strong><br>
                                                            <small class="text-muted">
                                                                <i class="fas fa-barcode me-1"></i> <?php echo htmlspecialchars($product['barcode']); ?> | 
                                                                <i class="fas fa-tag me-1"></i> <?php echo formatPrice($product['sale_price']); ?>
                                                            </small>
                                                        </div>
                                                        <div class="product-actions">
                                                            <form method="POST" class="d-inline">
                                                                <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                                                <button type="submit" name="add_product" class="btn btn-primary btn-sm">
                                                                    <i class="fas fa-plus"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php elseif (!empty($search) && empty($search_results)): ?>
                                        <div class="alert alert-warning mt-3">
                                            <i class="fas fa-exclamation-triangle me-2"></i>
                                            No products found
                                        </div>
                                    <?php endif; ?>
                                    
                                    <!-- Selected Products -->
                                    <div class="mt-4">
                                        <h6 class="fw-bold mb-3">
                                            <i class="fas fa-check-circle me-2 text-success"></i>
                                            Selected Products (<?php echo count($selected_products); ?>)
                                        </h6>
                                        
                                        <?php if (empty($selected_products)): ?>
                                            <div class="no-products">
                                                <i class="fas fa-tags"></i>
                                                <h6>No items selected</h6>
                                                <p class="small">Scan or search to add products</p>
                                            </div>
                                        <?php else: ?>
                                            <div style="max-height: 400px; overflow-y: auto;">
                                                <table class="product-table">
                                                    <thead>
                                                        <tr>
                                                            <th>Product</th>
                                                            <th>Price</th>
                                                            <th></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($selected_products as $product): ?>
                                                            <tr>
                                                                <td>
                                                                    <strong><?php echo htmlspecialchars($product['product_name']); ?></strong><br>
                                                                    <small class="text-muted"><?php echo htmlspecialchars($product['barcode']); ?></small>
                                                                </td>
                                                                <td><?php echo formatPrice($product['sale_price']); ?></td>
                                                                <td>
                                                                    <form method="POST" class="d-inline">
                                                                        <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                                                        <button type="submit" name="remove_product" class="btn btn-danger btn-sm">
                                                                            <i class="fas fa-trash"></i>
                                                                        </button>
                                                                    </form>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        
                                            <form method="POST" class="mt-3">
                                                <button type="submit" name="clear_all" class="btn btn-outline-danger btn-sm">
                                                    <i class="fas fa-times-circle me-1"></i> Clear All
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Middle Column: Designer Settings -->
                        <div class="col-md-4 no-print">
                            <div class="card-custom">
                                <div class="card-header-custom no-print">
                                    <strong><i class="fas fa-sliders-h me-2"></i>Designer Settings</strong>
                                </div>
                                <div class="card-body-custom">
                                    <!-- Product Selection for Preview -->
                                    <div class="mb-4">
                                        <label class="form-label fw-bold small">Preview Product</label>
                                        <select id="previewProduct" class="form-select border-0 bg-light" onchange="updatePreview()">
                                            <option value="">-- Select for preview --</option>
                                            <?php foreach ($selected_products as $product): ?>
                                                <option value="<?php echo htmlspecialchars($product['barcode']); ?>" 
                                                        data-name="<?php echo htmlspecialchars($product['product_name']); ?>" 
                                                        data-price="<?php echo $product['sale_price']; ?>"
                                                        <?php echo ($product === reset($selected_products)) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($product['product_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <!-- Barcode Type -->
                                    <div class="mb-3">
                                        <label class="form-label fw-bold small">Barcode Symbology</label>
                                        <select name="barcode_type" id="barcodeType" class="form-select border-0 bg-light" onchange="updatePreview()">
                                            <option value="CODE128" <?php echo $current_settings['barcode_type'] == 'CODE128' ? 'selected' : ''; ?>>CODE 128</option>
                                            <option value="EAN13" <?php echo $current_settings['barcode_type'] == 'EAN13' ? 'selected' : ''; ?>>EAN-13</option>
                                            <option value="CODE39" <?php echo $current_settings['barcode_type'] == 'CODE39' ? 'selected' : ''; ?>>CODE 39</option>
                                        </select>
                                    </div>
                                    
                                    <!-- Dimensions -->
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="small fw-bold">Width (mm)</label>
                                            <input type="number" name="label_width" id="labelWidth" 
                                                   class="form-control" value="<?php echo $current_settings['label_width']; ?>" 
                                                   min="20" max="100" step="1" oninput="updatePreview()">
                                        </div>
                                        <div class="col-6">
                                            <label class="small fw-bold">Height (mm)</label>
                                            <input type="number" name="label_height" id="labelHeight" 
                                                   class="form-control" value="<?php echo $current_settings['label_height']; ?>" 
                                                   min="15" max="60" step="1" oninput="updatePreview()">
                                        </div>
                                    </div>
                                    
                                    <!-- Barcode Settings -->
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="small fw-bold">Barcode Width</label>
                                            <select name="barcode_width" id="barcodeWidth" class="form-select" onchange="updatePreview()">
                                                <option value="1" <?php echo $current_settings['barcode_width'] == 1 ? 'selected' : ''; ?>>Thin</option>
                                                <option value="2" <?php echo $current_settings['barcode_width'] == 2 ? 'selected' : ''; ?>>Normal</option>
                                                <option value="3" <?php echo $current_settings['barcode_width'] == 3 ? 'selected' : ''; ?>>Wide</option>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="small fw-bold">Barcode Height (px)</label>
                                            <input type="number" name="barcode_height" id="barcodeHeight" 
                                                   class="form-control" value="<?php echo $current_settings['barcode_height']; ?>" 
                                                   min="20" max="80" step="1" oninput="updatePreview()">
                                        </div>
                                    </div>
                                    
                                    <!-- Display Options -->
                                    <div class="mb-3">
                                        <label class="form-label fw-bold small mb-2">Show on Label</label>
                                        
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" 
                                                   name="display_shop_name" id="displayShopName"
                                                   <?php echo $current_settings['display_shop_name'] ? 'checked' : ''; ?>
                                                   onchange="updatePreview(); submitFormDelayed();">
                                            <label class="form-check-label" for="displayShopName">
                                                Shop Name
                                            </label>
                                            <span class="status-indicator <?php echo $current_settings['display_shop_name'] ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $current_settings['display_shop_name'] ? 'ON' : 'OFF'; ?>
                                            </span>
                                        </div>
                                        
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" 
                                                   name="display_product_name" id="displayProductName"
                                                   <?php echo $current_settings['display_product_name'] ? 'checked' : ''; ?>
                                                   onchange="updatePreview(); submitFormDelayed();">
                                            <label class="form-check-label" for="displayProductName">
                                                Product Name
                                            </label>
                                            <span class="status-indicator <?php echo $current_settings['display_product_name'] ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $current_settings['display_product_name'] ? 'ON' : 'OFF'; ?>
                                            </span>
                                        </div>
                                        
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" 
                                                   name="display_prices" id="displayPrices"
                                                   <?php echo $current_settings['display_prices'] ? 'checked' : ''; ?>
                                                   onchange="updatePreview(); submitFormDelayed();">
                                            <label class="form-check-label" for="displayPrices">
                                                Price
                                            </label>
                                            <span class="status-indicator <?php echo $current_settings['display_prices'] ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $current_settings['display_prices'] ? 'ON' : 'OFF'; ?>
                                            </span>
                                        </div>
                                        
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" 
                                                   name="display_barcode_number" id="displayBarcodeNum"
                                                   <?php echo $current_settings['display_barcode_number'] ? 'checked' : ''; ?>
                                                   onchange="updatePreview(); submitFormDelayed();">
                                            <label class="form-check-label" for="displayBarcodeNum">
                                                Barcode Number
                                            </label>
                                            <span class="status-indicator <?php echo $current_settings['display_barcode_number'] ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $current_settings['display_barcode_number'] ? 'ON' : 'OFF'; ?>
                                            </span>
                                        </div>
                                        
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" 
                                                   name="display_border" id="displayBorder"
                                                   <?php echo $current_settings['display_border'] ? 'checked' : ''; ?>
                                                   onchange="updatePreview(); submitFormDelayed();">
                                            <label class="form-check-label" for="displayBorder">
                                                Border
                                            </label>
                                            <span class="status-indicator <?php echo $current_settings['display_border'] ? 'status-active' : 'status-inactive'; ?>">
                                                <?php echo $current_settings['display_border'] ? 'ON' : 'OFF'; ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <!-- Hidden submit button for auto-save -->
                                    <button type="submit" id="autoSaveBtn" style="display:none;"></button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Right Column: Preview & Print -->
                        <div class="col-md-4">
                            <div class="card-custom">
                                <div class="card-header-custom no-print">
                                    <strong><i class="fas fa-eye me-2"></i>Live Preview</strong>
                                </div>
                                <div class="card-body-custom" style="padding: 0 !important;">
                                    <!-- Preview Wrapper -->
                                    <div class="preview-wrapper">
                                        <div class="label-preview" id="labelPreview">
                                            <div class="preview-shop-name" id="previewShopName">
                                                <?php echo htmlspecialchars($shop_name); ?>
                                            </div>
                                            <div class="preview-product-name" id="previewProductName">
                                                <?php echo !empty($selected_products) ? htmlspecialchars($selected_products[0]['product_name']) : 'Product Name'; ?>
                                            </div>
                                            <div class="preview-barcode" id="previewBarcodeContainer">
                                                <svg id="previewBarcode"></svg>
                                            </div>
                                            <div class="preview-barcode-number" id="previewBarcodeNumber">
                                                <?php echo !empty($selected_products) ? htmlspecialchars($selected_products[0]['barcode']) : '1234567890'; ?>
                                            </div>
                                            <div class="preview-price" id="previewPrice">
                                                <?php echo formatPrice(!empty($selected_products) ? $selected_products[0]['sale_price'] : 0); ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Print Button -->
                                    <button type="button" class="btn btn-success print-btn" id="printBtn" 
                                            <?php echo empty($selected_products) ? 'disabled' : ''; ?>>
                                        <i class="fas fa-print me-2"></i> PRINT NOW
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- JavaScript -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Store current settings
        var currentSettings = {
            barcodeType: '<?php echo $current_settings["barcode_type"]; ?>',
            barcodeWidth: <?php echo $current_settings["barcode_width"]; ?>,
            barcodeHeight: <?php echo $current_settings["barcode_height"]; ?>,
            displayShopName: <?php echo $current_settings["display_shop_name"] ? 'true' : 'false'; ?>,
            displayProductName: <?php echo $current_settings["display_product_name"] ? 'true' : 'false'; ?>,
            displayPrices: <?php echo $current_settings["display_prices"] ? 'true' : 'false'; ?>,
            displayBarcodeNumber: <?php echo $current_settings["display_barcode_number"] ? 'true' : 'false'; ?>,
            displayBorder: <?php echo $current_settings["display_border"] ? 'true' : 'false'; ?>
        };
        
        var currencySymbol = '<?php echo $currency_symbol; ?>';
        
        $(document).ready(function() {
            // Auto focus scan input
            $('#scanInput').focus();
            
            // Handle scanner input
            let barcodeBuffer = '';
            let lastKeyTime = Date.now();
            
            $('#scanInput').keydown(function(e) {
                const currentTime = Date.now();
                
                // Reset buffer if too much time passed
                if (currentTime - lastKeyTime > 100) {
                    barcodeBuffer = '';
                }
                
                lastKeyTime = currentTime;
                
                // Add character to buffer
                if (e.key.length === 1) {
                    barcodeBuffer += e.key;
                }
                
                // If Enter key is pressed, submit
                if (e.key === 'Enter') {
                    e.preventDefault();
                    if (barcodeBuffer.length > 0) {
                        $(this).closest('form').submit();
                    }
                    barcodeBuffer = '';
                }
            });
            
            // Search on typing (with debounce)
            let searchTimer;
            $('#searchInput').on('keyup', function() {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => {
                    if ($(this).val().length >= 2) {
                        $('#mainForm').submit();
                    }
                }, 500);
            });
            
            // Initialize preview
            updatePreview();
            
            // Mobile sidebar toggle
            $('#sidebarToggle').on('click', function() {
                $('.sidebar-column').toggleClass('active');
            });
            
            // Close sidebar when clicking outside
            $(document).on('click', function(e) {
                if ($(window).width() <= 768) {
                    if (!$(e.target).closest('.sidebar-column').length && 
                        !$(e.target).closest('#sidebarToggle').length && 
                        $('.sidebar-column').hasClass('active')) {
                        $('.sidebar-column').removeClass('active');
                    }
                }
            });
            
            // Print button click
            $('#printBtn').click(function() {
                if ($(this).prop('disabled')) return;
                
                // Update button state
                $(this).html('<i class="fas fa-spinner fa-spin me-2"></i> Preparing...');
                $(this).prop('disabled', true);
                
                // Generate final preview and print
                setTimeout(function() {
                    window.print();
                    
                    // Reset button after printing
                    setTimeout(function() {
                        $('#printBtn').html('<i class="fas fa-print me-2"></i> PRINT NOW');
                        $('#printBtn').prop('disabled', false);
                    }, 1000);
                }, 500);
            });
        });
        
        function updatePreview() {
            // Get values from form
            var width = $('#labelWidth').val() || 50;
            var height = $('#labelHeight').val() || 30;
            var barcodeType = $('#barcodeType').val();
            var barcodeWidth = parseInt($('#barcodeWidth').val()) || 2;
            var barcodeHeight = parseInt($('#barcodeHeight').val()) || 40;
            
            // Get selected product for preview
            var selectedOption = $('#previewProduct option:selected');
            var productName = selectedOption.data('name') || 
                             (selectedOption.val() ? 'Selected Product' : 'Product Name');
            var productBarcode = selectedOption.val() || '1234567890';
            var productPrice = selectedOption.data('price') || '0.00';
            
            // If no product selected but we have selected products, use first one
            if (!selectedOption.val() && productName === 'Product Name') {
                <?php if (!empty($selected_products)): ?>
                    productName = '<?php echo addslashes($selected_products[0]['product_name']); ?>';
                    productBarcode = '<?php echo addslashes($selected_products[0]['barcode']); ?>';
                    productPrice = '<?php echo $selected_products[0]['sale_price']; ?>';
                <?php endif; ?>
            }
            
            // Apply size to preview
            $('#labelPreview').css({
                'width': (width * 3) + 'px',
                'height': (height * 3) + 'px'
            });
            
            // Apply border
            var displayBorder = $('#displayBorder').is(':checked');
            // Label box: remove individual border when full-page border is ON
            $('#labelPreview').css('border', displayBorder ? 'none' : '1px dashed #adb5bd');
            // Preview wrapper: show full outer border (simulates full-page print border)
            // Border stays fixed around the preview area regardless of label size
            if (displayBorder) {
                $('.preview-wrapper').css({
                    'border': '3px solid #000',
                    'border-radius': '4px',
                    'padding': '40px 20px'
                });
            } else {
                $('.preview-wrapper').css({
                    'border': 'none',
                    'border-radius': '16px',
                    'padding': '40px 20px'
                });
            }
            
            // Update visibility
            $('#previewShopName').toggle($('#displayShopName').is(':checked'));
            $('#previewProductName').toggle($('#displayProductName').is(':checked'));
            $('#previewPrice').toggle($('#displayPrices').is(':checked'));
            $('#previewBarcodeNumber').toggle($('#displayBarcodeNum').is(':checked'));
            
            // Update content
            $('#previewProductName').text(productName);
            $('#previewBarcodeNumber').text(productBarcode);
            
            // Format price with currency symbol (no decimals as per image)
            var cleanCurrency = currencySymbol;
            if (cleanCurrency.match(/^\d+$/)) {
                cleanCurrency = 'Rs.';
            }
            $('#previewPrice').text(cleanCurrency + ' ' + Math.round(parseFloat(productPrice)));
            
            // Generate barcode
            try {
                $('#previewBarcode').empty();
                
                // Clean barcode for specific formats
                var barcodeValue = productBarcode;
                if (barcodeType === 'EAN13') {
                    barcodeValue = barcodeValue.replace(/\D/g, '');
                    if (barcodeValue.length < 13) {
                        barcodeValue = barcodeValue.padEnd(13, '0');
                    } else if (barcodeValue.length > 13) {
                        barcodeValue = barcodeValue.substring(0, 13);
                    }
                }
                
                JsBarcode("#previewBarcode", barcodeValue, {
                    format: barcodeType,
                    lineColor: "#000000",
                    width: barcodeWidth,
                    height: barcodeHeight,
                    displayValue: true, // Show numbers like in the image
                    fontSize: 14,
                    fontOptions: "bold",
                    margin: 2,
                    background: "transparent"
                });
                
                // Apply styles
                $("#previewBarcode").css({
                    'height': 'auto',
                    'display': 'block'
                });
                
            } catch(e) {
                console.error('Barcode error:', e);
                // Try with CODE128 as fallback
                try {
                    $('#previewBarcode').empty();
                    JsBarcode("#previewBarcode", productBarcode, {
                        format: "CODE128",
                        lineColor: "#000000",
                        width: barcodeWidth,
                        height: barcodeHeight,
                        displayValue: true,
                        fontSize: 14,
                        fontOptions: "bold",
                        margin: 2
                    });
                } catch(e2) {
                    console.error('Fallback barcode error:', e2);
                }
            }
        }
        
        function submitFormDelayed() {
            // Auto-save settings after 500ms
            clearTimeout(window.saveTimer);
            window.saveTimer = setTimeout(function() {
                $('#autoSaveBtn').click();
            }, 500);
        }
        
        // Refresh preview when product selection changes
        $('#previewProduct').on('change', function() {
            updatePreview();
        });
        
        // Update status indicators
        $('.form-check-input').on('change', function() {
            var isChecked = $(this).is(':checked');
            var indicator = $(this).closest('.form-check').find('.status-indicator');
            indicator
                .toggleClass('status-active', isChecked)
                .toggleClass('status-inactive', !isChecked)
                .text(isChecked ? 'ON' : 'OFF');
        });
        
        // Ensure barcodes are generated before printing
        window.onbeforeprint = function() {
            updatePreview();
        };
    </script>
</body>
</html>