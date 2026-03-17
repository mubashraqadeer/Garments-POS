<?php
require_once '../config.php';

if (!isLoggedIn() || (!isAdmin() && !isManager())) {
    header('Location: ../index.php');
    exit();
}

// Get currency from settings
$currency_symbol = 'PKR'; // Default value
try {
    $stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'currency_symbol'");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result && !empty($result['setting_value'])) {
        $currency_symbol = $result['setting_value'];
    }
} catch (Exception $e) {
    // Use default if error occurs
    $currency_symbol = 'PKR';
}

// Function to format currency
function formatCurrency($amount) {
    global $currency_symbol;
    return $currency_symbol . ' ' . number_format($amount, 2);
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Handle form submissions (Logics preserved as per your request)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['search_invoice'])) {
        $search_type = $_POST['search_type'];
        $search_value = trim($_POST['search_value']);
        
        if (empty($search_value)) {
            $_SESSION['error'] = "Please enter search value";
            header('Location: returns.php');
            exit();
        }
        
        header('Location: returns.php?search_type=' . $search_type . '&search=' . urlencode($search_value));
        exit();
    }
    
    elseif (isset($_POST['process_return'])) {
        $invoice_id = intval($_POST['invoice_id']);
        $return_type = $_POST['return_type']; 
        $refund_method = $_POST['refund_method'];
        $return_date = $_POST['return_date'];
        $return_reason = trim($_POST['return_reason'] ?? '');
        
        $check_table = $pdo->query("SHOW TABLES LIKE 'returns'")->fetch();
        if (!$check_table) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS returns (
                id INT PRIMARY KEY AUTO_INCREMENT,
                invoice_no VARCHAR(50) NOT NULL,
                product_id INT NOT NULL,
                returned_quantity INT NOT NULL DEFAULT 0,
                reason TEXT,
                action VARCHAR(100) DEFAULT 'refund',
                processed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )");
        }
        
        $stmt = $pdo->prepare("SELECT s.*, u.username as created_by_name FROM sales s JOIN users u ON s.user_id = u.id WHERE s.id = ?");
        $stmt->execute([$invoice_id]);
        $invoice = $stmt->fetch();
        
        if (!$invoice) {
            $_SESSION['error'] = "Invoice not found";
            header('Location: returns.php');
            exit();
        }
        
        $stmt = $pdo->prepare("
            SELECT si.*, p.product_name, p.barcode, p.brand, p.category, p.sale_price,
                   (SELECT COALESCE(SUM(r.returned_quantity), 0) FROM returns r WHERE r.invoice_no = s.invoice_no AND r.product_id = p.id) as already_returned
            FROM sale_items si JOIN products p ON si.product_id = p.id JOIN sales s ON si.sale_id = s.id WHERE si.sale_id = ? GROUP BY si.id, p.id
        ");
        $stmt->execute([$invoice_id]);
        $invoice_items = $stmt->fetchAll();
        
        if (empty($invoice_items)) {
            $_SESSION['error'] = "No items found in invoice";
            header('Location: returns.php');
            exit();
        }
        
        $total_return_amount = 0;
        $return_items = [];
        
        if ($return_type == 'full') {
            foreach ($invoice_items as $item) {
                $available_qty = $item['quantity'] - $item['already_returned'];
                if ($available_qty > 0) {
                    $return_amount = $item['price'] * $available_qty;
                    $total_return_amount += $return_amount;
                    $return_items[] = ['item_id' => $item['id'], 'product_id' => $item['product_id'], 'quantity' => $available_qty, 'unit_price' => $item['price'], 'product_name' => $item['product_name']];
                }
            }
        } else {
            $partial_items = $_POST['return_items'] ?? [];
            foreach ($partial_items as $item_id => $item_data) {
                $return_qty = intval($item_data['quantity']);
                if ($return_qty > 0) {
                    $original_item = null;
                    foreach ($invoice_items as $item) { if ($item['id'] == $item_id) { $original_item = $item; break; } }
                    if ($original_item) {
                        $available_qty = $original_item['quantity'] - $original_item['already_returned'];
                        if ($return_qty <= $available_qty) {
                            $total_return_amount += ($original_item['price'] * $return_qty);
                            $return_items[] = ['item_id' => $original_item['id'], 'product_id' => $original_item['product_id'], 'quantity' => $return_qty, 'unit_price' => $original_item['price']];
                        }
                    }
                }
            }
        }
        
        if ($total_return_amount <= 0) {
            $_SESSION['error'] = "No items selected for return";
            header('Location: returns.php?search=' . $invoice_id);
            exit();
        }
        
        $all_success = true;
        foreach ($return_items as $item) {
            $action = substr($refund_method, 0, 10);
            try {
                $return_stmt = $pdo->prepare("INSERT INTO returns (invoice_no, product_id, returned_quantity, reason, action, processed_at) VALUES (?, ?, ?, ?, ?, NOW())");
                $success = $return_stmt->execute([$invoice['invoice_no'], $item['product_id'], $item['quantity'], $return_reason, $action]);
                if ($success) {
                    $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?")->execute([$item['quantity'], $item['product_id']]);
                } else { $all_success = false; }
            } catch (PDOException $e) { $all_success = false; }
        }
        
        if ($all_success) {
            $_SESSION['message'] = "Return processed successfully for invoice: " . $invoice['invoice_no'];
            header('Location: returns.php?invoice=' . $invoice['invoice_no']);
            exit();
        } else {
            $_SESSION['error'] = "Some items could not be processed";
            header('Location: returns.php?search=' . $invoice_id);
            exit();
        }
    }
    
    elseif (isset($_POST['delete_return'])) {
        $return_id = intval($_POST['return_id']);
        try {
            if ($user_role != 'admin' && $user_role != 'superadmin') { throw new Exception("Only administrators can delete returns"); }
            $stmt = $pdo->prepare("SELECT * FROM returns WHERE id = ?");
            $stmt->execute([$return_id]);
            $return = $stmt->fetch();
            if ($return) {
                $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?")->execute([$return['returned_quantity'], $return['product_id']]);
                $pdo->prepare("DELETE FROM returns WHERE id = ?")->execute([$return_id]);
                $_SESSION['message'] = "Return deleted successfully!";
            }
        } catch(Exception $e) { $_SESSION['error'] = $e->getMessage(); }
        header('Location: returns.php');
        exit();
    }
}

// Fetching Data
$search_type = $_GET['search_type'] ?? 'invoice_no';
$search_value = $_GET['search'] ?? '';
$invoice_details = null;
$invoice_items = [];
$invoice_no = $_GET['invoice'] ?? '';
$return_history = [];

if (!empty($search_value)) {
    if ($search_type == 'invoice_no') {
        $stmt = $pdo->prepare("SELECT s.*, u.username as created_by_name FROM sales s JOIN users u ON s.user_id = u.id WHERE s.invoice_no LIKE ? OR s.id = ? ORDER BY s.id DESC LIMIT 1");
        $stmt->execute(["%$search_value%", $search_value]);
        $invoice_details = $stmt->fetch();
    } elseif ($search_type == 'barcode') {
        $stmt = $pdo->prepare("SELECT s.*, u.username as created_by_name FROM sales s JOIN sale_items si ON s.id = si.sale_id JOIN products p ON si.product_id = p.id JOIN users u ON s.user_id = u.id WHERE p.barcode = ? ORDER BY s.id DESC LIMIT 1");
        $stmt->execute([$search_value]);
        $invoice_details = $stmt->fetch();
    }
    if ($invoice_details) {
        $stmt = $pdo->prepare("SELECT si.*, p.product_name, p.barcode, p.brand, p.category, p.sale_price as current_price, (SELECT COALESCE(SUM(r.returned_quantity), 0) FROM returns r WHERE r.invoice_no = s.invoice_no AND r.product_id = p.id) as already_returned FROM sale_items si JOIN products p ON si.product_id = p.id JOIN sales s ON si.sale_id = s.id WHERE si.sale_id = ? GROUP BY si.id, p.id");
        $stmt->execute([$invoice_details['id']]);
        $invoice_items = $stmt->fetchAll();
    }
}

if (!empty($invoice_no)) {
    $stmt = $pdo->prepare("SELECT r.*, p.product_name, p.brand, p.category FROM returns r JOIN products p ON r.product_id = p.id WHERE r.invoice_no = ? ORDER BY r.processed_at DESC");
    $stmt->execute([$invoice_no]);
    $return_history = $stmt->fetchAll();
}

$stmt = $pdo->query("SELECT r.*, p.product_name, p.brand, s.grand_total FROM returns r JOIN products p ON r.product_id = p.id JOIN sales s ON r.invoice_no = s.invoice_no ORDER BY r.processed_at DESC LIMIT 10");
$recent_returns = $stmt->fetchAll();

$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Returns Management - Professional POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap');
        body { background-color: #f8fafc; font-family: 'Plus Jakarta Sans', sans-serif; margin: 0; overflow-x: hidden; }
        .app-container { display: flex; width: 100%; }
        .sidebar-column { width: 260px; flex-shrink: 0; height: 100vh; }
        .main-wrapper { flex-grow: 1; min-height: 100vh; display: flex; flex-direction: column; background: #f8fafc; }
        .top-nav { background: #083072; padding: 18px 30px; display: flex; justify-content: space-between; align-items: center; z-index: 100; }
        .top-nav h5 { color: #fff; font-weight: 700; margin: 0; }
        .content-padding { padding: 30px; }
        .card-custom { background: white; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .filter-section { background: #fff; padding: 25px; border-radius: 12px; border: 1px solid #e2e8f0; margin-bottom: 25px; }
        .table thead { background: #f1f5f9; }
        .table th { font-size: 0.75rem; text-transform: uppercase; color: #64748b; padding: 15px 20px; border: none; }
        .table td { padding: 15px 20px; vertical-align: middle; border-bottom: 1px solid #f1f5f9; }
        .btn-primary-dark { background: #0f172a; color: white; border-radius: 8px; font-weight: 600; border: none; }
        .btn-primary-dark:hover { background: #1e293b; color: white; }
        .badge-status { padding: 6px 12px; border-radius: 8px; font-weight: 700; font-size: 0.75rem; }
        .badge-refund { background: #fee2e2; color: #dc2626; }
        .badge-exchange { background: #e0f2fe; color: #0284c7; }
        .badge-credit { background: #fef3c7; color: #d97706; }
    </style>
</head>
<body>

<div class="app-container">
    <div class="sidebar-column">
        <?php include_once '../includes/sidebar.php'; ?>
    </div>

    <div class="main-wrapper">
        <header class="top-nav">
            <h5>Returns Management</h5>
            <span class="badge bg-white text-dark p-2 px-3"><?php echo date('d M, Y'); ?></span>
        </header>

        <div class="content-padding">
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                    <i class="fas fa-check-circle me-2"></i> <?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="filter-section shadow-sm">
                <form method="POST" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Search By</label>
                        <select name="search_type" class="form-select border-radius-8">
                            <option value="invoice_no" <?php echo $search_type == 'invoice_no' ? 'selected' : ''; ?>>Invoice Number</option>
                            <option value="barcode" <?php echo $search_type == 'barcode' ? 'selected' : ''; ?>>Product Barcode</option>
                        </select>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-bold">Value</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i class="fas fa-barcode"></i></span>
                            <input type="text" name="search_value" class="form-control border-start-0" placeholder="Enter details..." value="<?php echo htmlspecialchars($search_value); ?>" required>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="search_invoice" class="btn btn-primary-dark w-100 py-2">
                            <i class="fas fa-search me-2"></i>Find
                        </button>
                    </div>
                </form>
            </div>

            <?php if ($invoice_details): ?>
            <div class="card-custom shadow-sm p-4">
                <div class="row mb-4 border-bottom pb-3">
                    <div class="col-md-6">
                        <h6 class="text-muted small text-uppercase mb-1">Invoice Info</h6>
                        <h4 class="fw-bold text-dark"><?php echo $invoice_details['invoice_no']; ?></h4>
                        <span class="text-secondary small">Customer: <?php echo htmlspecialchars($invoice_details['customer_name'] ?? 'Walk-in'); ?></span>
                    </div>
                    <div class="col-md-6 text-md-end">
                        <h6 class="text-muted small text-uppercase mb-1">Total Amount</h6>
                        <h4 class="text-success fw-bold"><?php echo formatCurrency($invoice_details['grand_total']); ?></h4>
                    </div>
                </div>

                <form method="POST" id="returnForm">
                    <input type="hidden" name="invoice_id" value="<?php echo $invoice_details['id']; ?>">
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Return Type</label>
                            <div class="d-flex gap-3 mt-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="return_type" id="full" value="full" checked onchange="toggleReturnType()">
                                    <label class="form-check-label small" for="full">Full Return</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="return_type" id="partial" value="partial" onchange="toggleReturnType()">
                                    <label class="form-check-label small" for="partial">Partial</label>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Refund Method</label>
                            <select name="refund_method" class="form-select" required>
                                <option value="refund">Cash Refund</option>
                                <option value="exchange">Exchange</option>
                                <option value="credit">Store Credit</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Return Date</label>
                            <input type="date" name="return_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>

                    <div class="table-responsive mb-4">
                        <table class="table table-hover border">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th class="text-center">Sold</th>
                                    <th class="text-center">Available</th>
                                    <th class="text-end">Price</th>
                                    <th style="width: 150px;">Return Qty</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($invoice_items as $index => $item): 
                                    $available = $item['quantity'] - $item['already_returned'];
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold"><?php echo htmlspecialchars($item['product_name']); ?></div>
                                        <small class="text-muted"><?php echo $item['barcode']; ?></small>
                                    </td>
                                    <td class="text-center"><?php echo $item['quantity']; ?></td>
                                    <td class="text-center text-success fw-bold"><?php echo $available; ?></td>
                                    <td class="text-end"><?php echo formatCurrency($item['price']); ?></td>
                                    <td>
                                        <?php if ($available > 0): ?>
                                            <input type="number" name="return_items[<?php echo $item['id']; ?>][quantity]" class="form-control form-control-sm qty-input" value="<?php echo $available; ?>" max="<?php echo $available; ?>" min="0">
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted">Already Returned</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <button type="submit" name="process_return" class="btn btn-danger w-100 py-3 fw-bold shadow-sm">
                        <i class="fas fa-undo me-2"></i> PROCESS RETURN
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <div class="card-custom">
                <div class="p-3 border-bottom bg-light d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-history me-2"></i>Recent Activity</h6>
                </div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th>Product</th>
                                <th class="text-center">Qty</th>
                                <th>Action</th>
                                <th>Date</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_returns as $r): ?>
                            <tr>
                                <td><span class="fw-bold"><?php echo $r['invoice_no']; ?></span></td>
                                <td><?php echo htmlspecialchars($r['product_name']); ?></td>
                                <td class="text-center"><?php echo $r['returned_quantity']; ?></td>
                                <td>
                                    <?php 
                                        $cls = $r['action'] == 'refund' ? 'badge-refund' : ($r['action'] == 'exchange' ? 'badge-exchange' : 'badge-credit');
                                    ?>
                                    <span class="badge-status <?php echo $cls; ?>"><?php echo ucfirst($r['action']); ?></span>
                                </td>
                                <td><small><?php echo date('d M, Y', strtotime($r['processed_at'])); ?></small></td>
                                <td class="text-end">
                                    <form method="POST" onsubmit="return confirm('Delete this record?')">
                                        <input type="hidden" name="return_id" value="<?php echo $r['id']; ?>">
                                        <button type="submit" name="delete_return" class="btn btn-link text-danger p-0"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function toggleReturnType() {
        const isPartial = document.getElementById('partial').checked;
        const inputs = document.querySelectorAll('.qty-input');
        inputs.forEach(input => {
            if (!isPartial) {
                input.value = input.getAttribute('max');
                input.readOnly = true;
                input.classList.add('bg-light');
            } else {
                input.value = 0;
                input.readOnly = false;
                input.classList.remove('bg-light');
            }
        });
    }
    window.onload = toggleReturnType;
</script>
</body>
</html>