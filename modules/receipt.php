<?php
require_once '../config.php';

if (date_default_timezone_get() != 'Asia/Karachi') {
    date_default_timezone_set('Asia/Karachi');
}

if (!isLoggedIn() || (!isAdmin() && !isCashier())) {
    header('Location: ../index.php');
    exit();
}

$invoice_no = $_GET['invoice'] ?? '';

// Check if invoice data exists in session
if (empty($_SESSION['invoice_data']) || $_SESSION['invoice_data']['invoice_no'] != $invoice_no) {
    // Try to fetch from database
    try {
        $stmt = $pdo->prepare("SELECT s.*, u.username as cashier_name FROM sales s 
                               JOIN users u ON s.user_id = u.id 
                               WHERE s.invoice_no = ?");
        $stmt->execute([$invoice_no]);
        $sale = $stmt->fetch();

        if (!$sale) {
            die("Invoice not found!");
        }

        // Fetch sale items WITHOUT size and color
        $stmt = $pdo->prepare("SELECT si.*, 
                              p.product_name, 
                              p.barcode, 
                              p.brand
                       FROM sale_items si 
                       JOIN products p ON si.product_id = p.id 
                       WHERE si.sale_id = ?");
        $stmt->execute([$sale['id']]);
        $items = $stmt->fetchAll();

        // Convert database time to Pakistan time
        $date_obj = new DateTime($sale['sale_date'] ?? $sale['created_at']);
        $date_obj->setTimezone(new DateTimeZone('Asia/Karachi'));
        $pakistan_date = $date_obj->format('Y-m-d H:i:s');

        // Calculate totals based on your sales table structure
        $subtotal = $sale['subtotal'] ?? 0;
        $discount = $sale['discount'] ?? 0;
        $tax = $sale['tax'] ?? 0;
        $grand_total = $sale['grand_total'] ?? 0;

        // If totals not in sale record, calculate from items
        if ($grand_total == 0) {
            $subtotal = 0;
            foreach ($items as $item) {
                $subtotal += $item['total'];
            }
            // Get tax rate from settings table
            $tax_rate_stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'tax_rate'");
            $tax_rate_row = $tax_rate_stmt->fetch();
            $tax_rate = $tax_rate_row ? floatval($tax_rate_row['setting_value']) : 16; // Default 16%

            $tax = ($subtotal - $discount) * ($tax_rate / 100);
            $grand_total = $subtotal - $discount + $tax;
        }

        $invoice_data = [
            'invoice_no' => $sale['invoice_no'],
            'date' => $pakistan_date,
            'db_date' => $sale['sale_date'] ?? $sale['created_at'],
            'items' => [],
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'grand_total' => $grand_total,
            'payment_method' => $sale['payment_method'] ?? 'cash',
            'amount_paid' => $sale['amount_paid'] ?? $grand_total,
            'change_amount' => $sale['change_amount'] ?? 0,
            'cashier' => $sale['cashier_name']
        ];

        foreach ($items as $item) {
            $invoice_data['items'][] = [
                'id' => $item['id'],
                'name' => $item['product_name'],
                'barcode' => $item['barcode'],
                'brand' => $item['brand'],
                'quantity' => $item['quantity'],
                'sale_price' => $item['price'],
                'total' => $item['total']
            ];
        }

    } catch (PDOException $e) {
        die("Error fetching invoice: " . $e->getMessage());
    }
} else {
    // Convert session date to Pakistan time
    $date_obj = new DateTime($_SESSION['invoice_data']['date']);
    $date_obj->setTimezone(new DateTimeZone('Asia/Karachi'));
    $_SESSION['invoice_data']['date'] = $date_obj->format('Y-m-d H:i:s');

    $invoice_data = $_SESSION['invoice_data'];
}

// Fetch store settings for garments business
$store_info = [
    'name' => COMPANY_NAME ?: SITE_NAME_FINAL ?: "",
    'address' => COMPANY_ADDRESS ?: "",
    'phone' => COMPANY_PHONE ?: "",
    'email' => COMPANY_EMAIL ?: "",

];

// Get tax rate from settings - FIXED to get from database
try {
    $tax_rate_stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'tax_rate'");
    $tax_rate_row = $tax_rate_stmt->fetch();
    $tax_rate = $tax_rate_row ? floatval($tax_rate_row['setting_value']) : 16;
} catch (Exception $e) {
    $tax_rate = 16; // Default 16% as per your receipt image
}

// Generate invoice message for WhatsApp - SHORTENED VERSION
$whatsapp_message = generateWhatsAppMessage($invoice_data, $store_info, $tax_rate);

function generateWhatsAppMessage($invoice_data, $store_info, $tax_rate)
{
    // Format date in Pakistan time
    $date_obj = new DateTime($invoice_data['date']);
    $date_obj->setTimezone(new DateTimeZone('Asia/Karachi'));
    $formatted_date = $date_obj->format('d/m/Y h:i A');

    $currency_symbol = !empty(CURRENCY_SYMBOL) ? CURRENCY_SYMBOL : 'PKR';

    // SHORTER MESSAGE FOR WHATSAPP COMPATIBILITY
    $message = "*GARMENTS SALE RECEIPT*\n";
    $message .= "====================\n";
    $message .= "Invoice: #" . $invoice_data['invoice_no'] . "\n";
    $message .= "Date: " . $formatted_date . "\n";
    $message .= "====================\n";

    // Items WITHOUT size and color details
    foreach ($invoice_data['items'] as $item) {
        $item_details = "• " . $item['name'];
        if (!empty($item['brand'])) {
            $item_details .= " (" . $item['brand'] . ")";
        }
        $item_details .= " - " . $item['quantity'] . "x " . $currency_symbol . number_format($item['sale_price'], 0);
        $message .= $item_details . "\n";
    }

    $message .= "====================\n";
    $message .= "Subtotal: " . $currency_symbol . number_format($invoice_data['subtotal'], 2) . "\n";

    if ($invoice_data['discount'] > 0) {
        $message .= "Discount: -" . $currency_symbol . number_format($invoice_data['discount'], 2) . "\n";
    }

    $message .= "Tax (" . $tax_rate . "%): " . $currency_symbol . number_format($invoice_data['tax'], 2) . "\n";
    $message .= "TOTAL: " . $currency_symbol . number_format($invoice_data['grand_total'], 2) . "\n";
    $message .= "Payment: " . strtoupper($invoice_data['payment_method']) . "\n";
    $message .= "====================\n";
    $message .= $store_info['name'] . "\n";
    $message .= $store_info['address'] . "\n";
    $message .= $store_info['phone'] . "\n";
    $message .= "====================\n";
    $message .= "Thank you for shopping!\n";
    $message .= "Exchange within 7 days";

    return urlencode($message);
}

// Function to format date in Pakistan time
function pakistanDate($date_string, $format = 'd/m/Y h:i A')
{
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
    <title>Invoice #<?php echo $invoice_data['invoice_no']; ?> - Garments Sale</title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

    <!-- Thermal printer styles for garments business -->
    <style>
        * {
            box-sizing: border-box;
        }

        @page {
            size: 80mm auto;
            margin: 0;
        }

        @media print {
            body {
                font-family: 'Courier New', monospace !important;
                font-size: 14px;
                padding: 0 !important;
                margin: 0 !important;
                background: white !important;
                width: 80mm !important;
                max-width: 80mm !important;
            }

            .no-print {
                display: none !important;
            }

            .receipt-container {
                width: 100% !important;
                margin: 0 !important;
                padding: 5mm !important;
                border: none !important;
                box-shadow: none !important;
                background: white !important;
            }

            .receipt-header,
            .receipt-footer {
                text-align: center;
                font-weight: 700;
            }

            table {
                width: 100% !important;
            }

            th,
            td {
                padding: 2px 3px !important;
                font-size: 12px !important;
            }

            h1,
            h2,
            h3,
            h4,
            h5,
            h6 {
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
        .receipt-container {
            width: 80mm;
            margin: 20px auto;
            padding: 15px;
            border: 1px solid #ddd;
            background: white;
            font-weight: 700;
            font-family: 'Courier New', monospace;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }

        .receipt-header {
            text-align: center;
            border-bottom: 2px dashed #333;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }

        .store-name {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 3px;
            text-transform: uppercase;
        }

        .store-tagline {
            font-size: 13px;
            font-style: italic;
            color: black;
            margin-bottom: 5px;
        }

        .store-info {
            font-size: 12px;
            line-height: 1.3;
            margin-bottom: 5px;
        }

        .invoice-title {
            font-size: 15px;
            font-weight: 700;
            margin: 8px 0;
            text-align: center;
            border-top: 1px solid #000;
            border-bottom: 1px solid #000;
            padding: 3px 0;
        }

        .receipt-table {
            width: 100%;
            border-collapse: collapse;
            margin: 8px 0;
            font-size: 12px;
        }

        .receipt-table th {
            text-align: left;
            border-bottom: 1px solid #333;
            padding: 3px;
            font-weight: 700;
        }

        .receipt-table td {
            padding: 2px 3px;
            border-bottom: 1px dotted #333;
            vertical-align: top;
        }

        .receipt-table .total-row td {
            border-top: 2px solid #333;
            font-weight: 700;
            padding-top: 4px;
        }

        .item-details {
            font-size: 11px;
            color: black;
        }

        .receipt-footer {
            margin-top: 15px;
            padding-top: 8px;
            border-top: 2px dashed #333;
            text-align: center;
            font-size: 12px;
            color: black;
        }

        .barcode-container {
            text-align: center;
            margin: 8px 0;
        }

        .action-buttons {
            margin-top: 20px;
            text-align: center;
            padding: 0 10px;
        }

        .action-buttons .btn {
            margin-bottom: 5px;
        }

        /* WhatsApp Modal Styles */
        .whatsapp-modal .form-control {
            margin-bottom: 10px;
            font-size: 14px;
        }

        .whatsapp-preview {
            background: #f0f0f0;
            padding: 12px;
            border-radius: 8px;
            margin: 12px 0;
            font-family: 'Segoe UI', sans-serif;
            max-height: 250px;
            overflow-y: auto;
            white-space: pre-wrap;
            word-wrap: break-word;
            font-size: 12px;
            line-height: 1.4;
        }

        .whatsapp-btn {
            background: #25D366;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            font-weight: 700;
        }

        .whatsapp-btn:hover {
            background: #128C7E;
            color: white;
        }

        /* Logo styles */
        .invoice-logo {
            max-width: 120px;
            max-height: 50px;
            margin-bottom: 8px;
        }

        /* Garments-specific styling */
        .garments-info {

            padding: 5px;
            border-radius: 3px;
            margin: 5px 0;
            font-size: 12px;
        }

        /* Responsive buttons */
        @media (max-width: 768px) {
            .action-buttons .btn {
                font-size: 12px;
                padding: 5px 10px;
                margin-right: 3px;
                margin-bottom: 5px;
            }
        }
    </style>
</head>

<body>
    <div class="container-fluid">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <!-- Action Buttons -->
                <div class="action-buttons no-print mb-3">
                    <button onclick="window.print()" class="btn btn-primary btn-sm me-2">
                        <i class="fas fa-print"></i> Print
                    </button>
                    <a href="pos.php" class="btn btn-success btn-sm me-2">
                        <i class="fas fa-cash-register"></i> New Sale
                    </a>
                    <button type="button" class="btn btn-success btn-sm me-2" data-bs-toggle="modal"
                        data-bs-target="#whatsappModal">
                        <i class="fab fa-whatsapp"></i> WhatsApp
                    </button>
                    <button onclick="goBackToPOS()" class="btn btn-secondary btn-sm">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>

                <!-- Receipt Container -->
                <div class="receipt-container">
                    <!-- Store Header -->
                    <div class="receipt-header">
                        <!-- Company Logo -->
                        <?php if (defined('INVOICE_LOGO') && INVOICE_LOGO): ?>
                            <div>
                                <img src="../<?php echo htmlspecialchars(INVOICE_LOGO); ?>"
                                    alt="<?php echo htmlspecialchars($store_info['name']); ?> Logo" class="invoice-logo">
                            </div>
                        <?php endif; ?>

                        <div class="store-name"><?php echo htmlspecialchars($store_info['name']); ?></div>
                            <?php if (!empty($store_info['tagline'])): ?>
                                <div class="store-tagline"><?php echo htmlspecialchars($store_info['tagline']); ?></div>
                            <?php endif; ?>
                            <div class="store-info">
                                <?php echo nl2br(htmlspecialchars($store_info['address'])); ?><br>
                                <?php if ($store_info['phone']): ?>
                                    Tel: <?php echo $store_info['phone']; ?><br>
                                <?php endif; ?>
                                <?php if ($store_info['email']): ?>
                                    Email: <?php echo $store_info['email']; ?>
                                <?php endif; ?>
                            </div>

                            <div class="garments-info">
                                Invoice #: <?php echo $invoice_data['invoice_no']; ?><br>
                                Date: <?php echo pakistanDate($invoice_data['date'], 'd/m/Y h:i A'); ?><br>
                                Cashier: <?php echo htmlspecialchars($invoice_data['cashier']); ?><br>
                                Tax Rate: <?php echo $tax_rate; ?>%
                            </div>
                        </div>

                        <!-- Barcode -->
                        <div class="barcode-container">
                            <div id="invoiceBarcode"></div>
                        </div>

                        <!-- Items Table -->
                        <table class="receipt-table">
                            <thead>
                                <tr>
                                    <th width="60%">Product</th>
                                    <th width="10%">Qty</th>
                                    <th width="15%">Price</th>
                                    <th width="15%">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $currency_symbol = 'PKR';
                                foreach ($invoice_data['items'] as $item):
                                    ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 700; font-size: 12px;">
                                                <?php echo htmlspecialchars($item['name']); ?>
                                            </div>
                                            <?php if (!empty($item['brand'])): ?>
                                                <div class="item-details">
                                                    <?php echo htmlspecialchars($item['brand']); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($item['barcode'])): ?>
                                                <div class="item-details">
                                                    Barcode: <?php echo $item['barcode']; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $item['quantity']; ?></td>
                                        <td>PKR <?php echo number_format($item['sale_price'], 2); ?></td>
                                        <td>PKR <?php echo number_format($item['total'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>

                                <!-- Totals -->
                                <tr>
                                    <td colspan="3" style="text-align: right;">Subtotal:</td>
                                    <td>PKR <?php echo number_format($invoice_data['subtotal'], 2); ?></td>
                                </tr>

                                <?php if ($invoice_data['discount'] > 0): ?>
                                    <tr>
                                        <td colspan="3" style="text-align: right;">Discount:</td>
                                        <td class="text-danger">
                                            -PKR <?php echo number_format($invoice_data['discount'], 2); ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>

                                <?php if ($invoice_data['tax'] > 0): ?>
                                    <tr>
                                        <td colspan="3" style="text-align: right;">Tax (<?php echo $tax_rate; ?>%):</td>
                                        <td>PKR <?php echo number_format($invoice_data['tax'], 2); ?></td>
                                    </tr>
                                <?php endif; ?>

                                <tr class="total-row">
                                    <td colspan="3" style="text-align: right;"><strong>GRAND TOTAL:</strong></td>
                                    <td><strong>PKR <?php echo number_format($invoice_data['grand_total'], 2); ?></strong>
                                    </td>
                                </tr>

                                <tr>
                                    <td colspan="3" style="text-align: right;">Payment Method:</td>
                                    <td><?php echo strtoupper($invoice_data['payment_method']); ?></td>
                                </tr>

                                <tr>
                                    <td colspan="3" style="text-align: right;">Amount Paid:</td>
                                    <td>PKR <?php echo number_format($invoice_data['amount_paid'], 2); ?>
                                    </td>
                                </tr>

                                <?php if ($invoice_data['change_amount'] > 0): ?>
                                    <tr>
                                        <td colspan="3" style="text-align: right;">Change:</td>
                                        <td>PKR <?php echo number_format($invoice_data['change_amount'], 2); ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <!-- Footer -->
                        <div class="receipt-footer">
                            <div style="margin-bottom: 5px; font-weight: 700;">
                                Thank you for shopping with us!
                            </div>
                            <div style="font-weight: 700;">
                                Software provided by NetZonix:03264374624
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- WhatsApp Modal -->
        <div class="modal fade" id="whatsappModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title">
                            <i class="fab fa-whatsapp me-2"></i> Send Invoice via WhatsApp
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Customer WhatsApp Number</label>
                            <div class="input-group">
                                <span class="input-group-text">+92</span>
                                <input type="text" class="form-control" id="whatsappNumber" placeholder="3001234567"
                                    pattern="[0-9]{10}" maxlength="10"
                                    oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                            </div>
                            <small class="text-muted">Enter 10-digit Pakistani number without +92</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Message Preview</label>
                            <div class="whatsapp-preview" id="whatsappPreview">
                                <?php echo urldecode($whatsapp_message); ?>
                            </div>
                            <small class="text-muted">
                                Character count: <span id="charCount">0</span> (WhatsApp limit: 4096)
                            </small>
                        </div>

                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Make sure number is correct. Message will open in WhatsApp app.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn whatsapp-btn" onclick="sendWhatsAppInvoice()">
                            <i class="fab fa-whatsapp me-2"></i> Open WhatsApp
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- JavaScript Libraries -->
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>

        <script>
            $(document).ready(function () {
                // Generate barcode for invoice
                JsBarcode("#invoiceBarcode", "<?php echo $invoice_data['invoice_no']; ?>", {
                    format: "CODE128",
                    lineColor: "#000",
                    width: 1.5,
                    height: 30,
                    displayValue: true,
                    fontSize: 10
                });

                // Auto print if needed
                <?php if (isset($_GET['auto_print'])): ?>
                    setTimeout(function () {
                        window.print();
                    }, 500);
                <?php endif; ?>

                // Calculate character count
                updateCharCount();

                // Keyboard shortcuts
                $(document).on('keydown', function (e) {
                    // Ctrl+P or Cmd+P for print
                    if ((e.ctrlKey || e.metaKey) && e.key === 'p') {
                        e.preventDefault();
                        window.print();
                    }
                    // Escape to close
                    if (e.key === 'Escape') {
                        goBackToPOS();
                    }
                });

                // Auto focus on WhatsApp number input when modal opens
                $('#whatsappModal').on('shown.bs.modal', function () {
                    $('#whatsappNumber').focus();
                });
            });

            // Update character count
            function updateCharCount() {
                var message = $('#whatsappPreview').text();
                $('#charCount').text(message.length);

                if (message.length > 3000) {
                    $('#charCount').addClass('text-danger');
                } else {
                    $('#charCount').removeClass('text-danger');
                }
            }

            // Go back to POS page
            function goBackToPOS() {
                // Try to go back, if not possible redirect to POS
                if (document.referrer && document.referrer.includes('pos.php')) {
                    window.location.href = document.referrer;
                } else {
                    window.location.href = 'pos.php';
                }
            }

            // Send WhatsApp Invoice - FIXED VERSION
            function sendWhatsAppInvoice() {
                var phone = $('#whatsappNumber').val().trim();

                // Validate phone number
                if (!phone || phone.length !== 10) {
                    alert('Please enter a valid 10-digit WhatsApp number (e.g., 3001234567)');
                    $('#whatsappNumber').focus();
                    return;
                }

                // Get message from preview (already decoded)
                var message = $('#whatsappPreview').text();

                // Check if message is too long
                if (message.length > 4000) {
                    if (!confirm('Message is very long (' + message.length + ' chars). Send simplified version?')) {
                        return;
                    }
                    // Create simpler message
                    message = "Invoice #<?php echo $invoice_data['invoice_no']; ?>\n";
                    message += "Date: <?php echo pakistanDate($invoice_data['date'], 'd/m/Y h:i A'); ?>\n";
                    message += "Total: <?php echo CURRENCY_SYMBOL ?? 'PKR'; ?> <?php echo number_format($invoice_data['grand_total'], 2); ?>\n";
                    message += "Thank you for shopping at <?php echo $store_info['name']; ?>!";
                }

                // Encode message for URL
                var encodedMessage = encodeURIComponent(message);

                // Create WhatsApp URL - using api.whatsapp.com (more reliable)
                var whatsappUrl = "https://api.whatsapp.com/send?phone=92" + phone + "&text=" + encodedMessage;

                // Try to open WhatsApp
                try {
                    // Open in new tab
                    var newWindow = window.open(whatsappUrl, '_blank', 'noopener,noreferrer');

                    if (!newWindow || newWindow.closed || typeof newWindow.closed == 'undefined') {
                        // If popup blocked, try to redirect current window
                        if (confirm('Popup blocked! Click OK to open WhatsApp in this window.')) {
                            window.location.href = whatsappUrl;
                        }
                    } else {
                        // Show success message
                        alert('WhatsApp is opening... Please send the message to customer.');

                        // Close modal after 1 second
                        setTimeout(function () {
                            $('#whatsappModal').modal('hide');
                            $('#whatsappNumber').val('');
                        }, 1000);
                    }
                } catch (error) {
                    // Fallback: Open in current window
                    alert('Opening WhatsApp...');
                    window.location.href = whatsappUrl;
                }
            }
        </script>
</body>

</html>