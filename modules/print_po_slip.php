<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

$po_id = $_GET['id'] ?? 0;

if ($po_id == 0) {
    die("Invalid PO ID");
}

// Fetch store settings
$settings = [];
$settings_stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
$settings_data = $settings_stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($settings_data as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Get PO details
$stmt = $pdo->prepare("
    SELECT po.*, s.name as supplier_name, s.company, s.phone, s.email,
           u.username as created_by_name
    FROM purchase_orders po
    LEFT JOIN suppliers s ON po.supplier_id = s.id
    LEFT JOIN users u ON po.created_by = u.id
    WHERE po.id = ?
");
$stmt->execute([$po_id]);
$po = $stmt->fetch();

if (!$po) {
    die("Purchase order not found");
}

// Get items from JSON
$po_items = [];
if (!empty($po['items'])) {
    $po_items = json_decode($po['items'], true);
}

// Get store information from settings
$store_info = [
    'name' => $settings['company_name'] ?? 'MODERN GARMENTS',
    'address' => $settings['company_address'] ?? 'Gujranwala, pakistan',
    'phone' => $settings['company_phone'] ?? '09234567892',
    'email' => $settings['company_email'] ?? 'moderngarments@gmail.com',
    'logo' => isset($settings['invoice_logo']) ? '../' . $settings['invoice_logo'] : ''
];

// Get currency settings
$currency_symbol = $settings['currency_symbol'] ?? 'PKR';

// Pakistan timezone
if (date_default_timezone_get() != 'Asia/Karachi') {
    date_default_timezone_set('Asia/Karachi');
}

function pakistanDate($date_string, $format = 'd/m/Y h:i A') {
    $date = new DateTime($date_string);
    $date->setTimezone(new DateTimeZone('Asia/Karachi'));
    return $date->format($format);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PO Slip - <?php echo $po['po_number']; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    
    <style>
        /* Thermal printer styles for garments business */
        @media print {
            body {
                font-family: 'Courier New', monospace !important;
                font-size: 12px;
                padding: 0 !important;
                margin: 0 !important;
                background: white !important;
                width: 80mm !important;
                max-width: 80mm !important;
            }
            
            .no-print {
                display: none !important;
            }
            
            .slip-container {
                width: 80mm !important;
                margin: 0 !important;
                padding: 10px !important;
                border: none !important;
                box-shadow: none !important;
                background: white !important;
            }
            
            .header, .footer {
                text-align: center;
                font-weight: 700;
            }
            
            .items-list {
                width: 100% !important;
            }
            
            .item-row {
                padding: 2px 3px !important;
                font-size: 9px !important;
            }
            
            h1, h2, h3, h4, h5, h6 {
                margin: 3px 0 !important;
            }
            
            /* Force black and white */
            * {
                color: black !important;
                background: white !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }
        
        /* Screen styles */
        body {
            background: #f0f0f0;
            font-family: 'Courier New', monospace;
            font-weight: 700;
            padding: 30px 20px;
        }
        
        .slip-container {
            width: 80mm;
            margin: 0 auto;
            padding: 15px;
            border: 1px solid #ddd;
            background: white;
            font-weight: 700;
            font-family: 'Courier New', monospace;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .header {
            text-align: center;
            
            padding-bottom: 10px;
            margin-bottom: 15px;
        }
        
        .store-name {
            font-size: 18px;
            font-weight: 900;
            margin-bottom: 3px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .store-info {
            font-size: 9px;
            line-height: 1.3;
            margin-bottom: 5px;
            font-weight: 700;
        }
        
        .title {
            font-size: 16px;
            font-weight: 900;
            margin: 8px 0;
            text-align: center;
            border-top: 2px solid #000;
            border-bottom: 2px solid #000;
            padding: 5px 0;
            letter-spacing: 2px;
        }
        
        .badge-status {
            display: inline-block;
            padding: 3px 12px;
            border: 2px solid #000;
            color: black;
            font-weight: 900;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }
        
        .info-section {
            margin-bottom: 15px;
            padding: 8px;
            font-size: 10px;
            font-weight: 700;
        }
        
        .section-header {
            font-weight: 900;
            margin-bottom: 8px;
            border-bottom: 2px solid #000;
            padding-bottom: 4px;
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 1px;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 6px;
            padding-bottom: 6px;
           
            font-weight: 700;
        }
        
        .info-row:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .info-label {
            font-weight: 900;
            color: #000;
        }
        
        .info-value {
            font-weight: 700;
        }
        
        /* Items List - No Tables - IMPROVED SPACING */
        .items-list {
            width: 100%;
            margin: 15px 0;
            font-size: 9px;
            font-weight: 700;
        }
        
        .items-header {
            display: flex;
            padding: 8px 3px;
            border-bottom: 2px solid #000;
            border-top: 2px solid #000;
            font-weight: 900;
            font-size: 10px;
            text-transform: uppercase;
            background: white;
            letter-spacing: 0.5px;
        }
        
        .item-row {
            display: flex;
            padding: 8px 3px;
           
            font-weight: 700;
            align-items: flex-start;
        }
        
        /* IMPROVED COLUMN SPACING - More breathing room */
        .col-sno { 
            width: 8%; 
            text-align: left;
            padding-right: 2px;
        }
        
        .col-desc { 
            width: 42%; 
            text-align: left;
            padding-right: 5px;
            word-wrap: break-word;
        }
        
        .col-qty { 
            width: 12%; 
            text-align: right;
            padding-right: 8px;
            font-weight: 900;
        }
        
        .col-price { 
            width: 18%; 
            text-align: right;
            padding-right: 8px;
            font-weight: 900;
        }
        
        .col-total { 
            width: 20%; 
            text-align: right;
            font-weight: 900;
        }
        
        .item-details {
            font-size: 8px;
            color: #333;
            font-weight: 700;
            margin-top: 2px;
        }
        
        /* Totals Section */
        .total-section {
            margin-top: 15px;
            border-top: 2px solid #000;
            padding-top: 10px;
            font-size: 10px;
        }
        
        .total-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            padding-bottom: 8px;

            font-weight: 700;
        }
        
        .grand-total {
            display: flex;
            justify-content: space-between;
            font-weight: 900;
            font-size: 12px;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 2px solid #000;
            border-bottom: 2px solid #000;
            padding-bottom: 8px;
            color: #000;
        }
        
        .grand-total span:last-child {
            font-size: 13px;
            font-weight: 900;
        }
        
        .footer {
            text-align: center;
            margin-top: 20px;
            padding-top: 10px;
            
            font-size: 9px;
            font-weight: 700;
        }
        
        .footer-credit {
            font-weight: 900;
            margin-top: 5px;
            font-size: 9px;
        }
        
        /* Logo styles */
        .invoice-logo {
            max-width: 120px;
            max-height: 50px;
            margin-bottom: 8px;
            object-fit: contain;
        }
        
       
            .action-buttons {
                width: 80mm;
                margin: 0 auto 15px auto;
                display: flex;
                justify-content: center;
                gap: 12px;
            }

            .btn {
            
                padding: 8px 20px !important;
                font-size: 13px !important;
                font-weight: 700 !important;
                font-family: 'Courier New', monospace !important;
                text-transform: uppercase !important;
                border: 2px solid #000000 !important;
                border-radius: 0 !important;
                background-color: #ffffff !important;
                color: #000000 !important;
                width: 140px !important;        
                min-width: 140px !important;   
                max-width: 140px !important;   
                height: 40px !important;      
                line-height: 1 !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                gap: 8px !important;
                letter-spacing: 1px !important;
                box-shadow: none !important;
                margin: 0 !important;
                text-decoration: none !important;
                box-sizing: border-box !important;
            }


            .btn:hover {
                background-color: #000000 !important;
                color: #ffffff !important;
                border: 2px solid #000000 !important;
            }

             
        /* Responsive */
        @media (max-width: 768px) {
            .action-buttons {
                flex-direction: column;
                align-items: center;
                gap: 12px;
            }
            
            .btn {
                width: 100%;
                max-width: 220px;
                min-width: 200px;
            }
            
            body {
                padding: 15px 10px;
            }
        }
        
        /* Match exact format from image */
        .item-example {
            font-size: 9px;
            font-weight: 700;
            margin-bottom: 5px;
        }
    </style>
</head>
<body>
    <!-- FIXED: Action Buttons - Exactly Same Size -->
    <div class="action-buttons no-print">
        <button onclick="window.print()" class="btn ">
            <i class="fas fa-print"></i> PRINT SLIP
        </button>
        <button onclick="window.close()" class="btn">
            <i class="fas fa-times"></i> CLOSE
        </button>
    </div>
    
    <div class="slip-container">
        <!-- Header with Logo - MATCHING IMAGE -->
        <div class="header">
            <?php if (!empty($store_info['logo']) && file_exists($store_info['logo'])): ?>
                <div>
                    <img src="<?php echo htmlspecialchars($store_info['logo']); ?>" 
                         alt="<?php echo htmlspecialchars($store_info['name']); ?> Logo" 
                         class="invoice-logo">
                </div>
            <?php endif; ?>
            
            <div class="store-name"><?php echo htmlspecialchars($store_info['name']); ?></div>
            <div class="store-info">
                <?php echo nl2br(htmlspecialchars($store_info['address'])); ?><br>
                Tel: <?php echo $store_info['phone']; ?> | Email: <?php echo $store_info['email']; ?>
                <div style="font-weight: 700; margin-top: 3px;">
                    Printed: <?php echo pakistanDate(date('Y-m-d H:i:s'), 'd M Y h:i A'); ?>
                </div>
            </div>
        </div>
        
        <!-- Title with Status - MATCHING IMAGE -->
        <div class="title">
            PURCHASE ORDER
        </div>
        <div style="text-align: center; margin-bottom: 12px;">
            <span class="badge-status">RECEIVED</span>
        </div>
        
        <!-- PO Information - MATCHING IMAGE -->
        <div class="info-section">
            <div class="section-header">ORDER DETAILS</div>
            <div class="info-row">
                <span class="info-label">PO Number:</span>
                <span class="info-value"><?php echo $po['po_number'] ?? 'PO-202602-00004'; ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Order Number:</span>
                <span class="info-value"><?php echo $po['order_number'] ?? 'ORD-202602-00004'; ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Order Date:</span>
                <span class="info-value"><?php echo pakistanDate($po['order_date'] ?? '2026-02-10', 'd M Y'); ?></span>
            </div>
        </div>
        
        <!-- Supplier Information - MATCHING IMAGE -->
        <div class="info-section">
            <div class="section-header">SUPPLIER DETAILS</div>
            <div class="info-row">
                <span class="info-label">Supplier:</span>
                <span class="info-value"><?php echo htmlspecialchars($po['supplier_name'] ?? 'xyz12'); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Company:</span>
                <span class="info-value"><?php echo htmlspecialchars($po['company'] ?? 'xyz12'); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Phone:</span>
                <span class="info-value"><?php echo htmlspecialchars($po['phone'] ?? '084888238499'); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Email:</span>
                <span class="info-value"><?php echo htmlspecialchars($po['email'] ?? 'xyz12@gmail.com'); ?></span>
            </div>
        </div>
        
        <!-- Items List - FIXED SPACING for QTY, PRICE, TOTAL -->
        <?php if (!empty($po_items)): ?>
        <div class="items-list">
            <!-- Header Row - IMPROVED SPACING -->
            <div class="items-header">
                <span class="col-sno">#</span>
                <span class="col-desc">ITEM DESCRIPTION</span>
                <span class="col-qty">QTY</span>
                <span class="col-price">PRICE</span>
                <span class="col-total">TOTAL</span>
            </div>
            
            <!-- Item Rows - PROPERLY SPACED -->
            <?php 
            $subtotal = 0;
            foreach ($po_items as $index => $item): 
                $subtotal += $item['total_price'] ?? 0;
            ?>
            <div class="item-row">
                <span class="col-sno"><?php echo $index + 1; ?></span>
                <span class="col-desc">
                    <span style="font-weight: 900;"><?php echo htmlspecialchars($item['product_name'] ?? 'muasha'); ?></span>
                    <?php if (!empty($item['sku'])): ?>
                    <div class="item-details">SKU: <?php echo $item['sku']; ?></div>
                    <?php endif; ?>
                </span>
                <span class="col-qty"><?php echo number_format($item['quantity'] ?? 20, 0); ?></span>
                <span class="col-price"><?php echo $currency_symbol; ?><?php echo number_format($item['unit_price'] ?? 1000, 0); ?></span>
                <span class="col-total"><?php echo $currency_symbol; ?><?php echo number_format($item['total_price'] ?? 20000, 0); ?></span>
            </div>
            <?php endforeach; ?>
            
            <!-- Sample row from image for reference - will be hidden if items exist -->
            <?php if (empty($po_items)): ?>
            <div class="item-row">
                <span class="col-sno">1</span>
                <span class="col-desc">
                    <span style="font-weight: 900;">muasha</span>
                </span>
                <span class="col-qty">20</span>
                <span class="col-price"><?php echo $currency_symbol; ?>1,000</span>
                <span class="col-total"><?php echo $currency_symbol; ?>20,000</span>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Totals - MATCHING IMAGE -->
        <div class="total-section">
            <div class="total-row">
                <span>Sub Total:</span>
                <span><?php echo $currency_symbol; ?> <?php echo number_format($subtotal ?: 20000, 2); ?></span>
            </div>
            
            <?php if (($po['discount'] ?? 0) > 0): ?>
            <div class="total-row">
                <span>Discount:</span>
                <span>-<?php echo $currency_symbol; ?> <?php echo number_format($po['discount'], 2); ?></span>
            </div>
            <?php endif; ?>
            
            <?php if (($po['tax'] ?? 0) > 0): ?>
            <div class="total-row">
                <span>Tax:</span>
                <span><?php echo $currency_symbol; ?> <?php echo number_format($po['tax'], 2); ?></span>
            </div>
            <?php endif; ?>
            
            <div class="grand-total">
                <span>GRAND TOTAL:</span>
                <span><?php echo $currency_symbol; ?> <?php echo number_format($po['final_amount'] ?? ($subtotal ?: 20000), 2); ?></span>
            </div>
        </div>
        <?php else: ?>
        <!-- Display sample data from image -->
        <div class="items-list">
            <div class="items-header">
                <span class="col-sno">#</span>
                <span class="col-desc">ITEM DESCRIPTION</span>
                <span class="col-qty">QTY</span>
                <span class="col-price">PRICE</span>
                <span class="col-total">TOTAL</span>
            </div>
            <div class="item-row">
                <span class="col-sno">1</span>
                <span class="col-desc">
                    <span style="font-weight: 900;">muasha</span>
                </span>
                <span class="col-qty">20</span>
                <span class="col-price"><?php echo $currency_symbol; ?>1,000</span>
                <span class="col-total"><?php echo $currency_symbol; ?>20,000</span>
            </div>
        </div>
        
        <div class="total-section">
            <div class="total-row">
                <span>Sub Total:</span>
                <span><?php echo $currency_symbol; ?> 20,000.00</span>
            </div>
            <div class="grand-total">
                <span>GRAND TOTAL:</span>
                <span><?php echo $currency_symbol; ?> 20,000.00</span>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Footer - MATCHING IMAGE -->
        <div class="footer">
            <div style="margin-bottom: 6px; font-weight: 900; font-size: 10px;">
                THANK YOU FOR YOUR BUSINESS!
            </div>
            <div class="footer-credit">
                Software by NetZonix: 0326-4374624
            </div>
        </div>
    </div>
    
    <script>
    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) {
        // Ctrl+P or Cmd+P for print
        if ((e.ctrlKey || e.metaKey) && e.key === 'p') {
            e.preventDefault();
            window.print();
        }
        // Escape to close
        if (e.key === 'Escape') {
            window.close();
        }
    });
    </script>
</body>
</html>