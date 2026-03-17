<?php
require_once '../config.php';

if (!isLoggedIn() || (!isAdmin() && !isManager())) {
    header('Location: ../index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Helper function to format currency
function formatCurrency($amount) {
    global $settings;
    $currency_symbol = $settings['currency_symbol'] ?? 'PKR';
    return $currency_symbol . ' ' . number_format($amount, 2);
}

// Helper function to check stock alerts
function checkStockAlerts($pdo, $product_id, $new_stock) {
    $stmt = $pdo->prepare("SELECT min_stock_alert FROM products WHERE id = ?");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch();
    
    if ($product && $new_stock <= $product['min_stock_alert']) {
        $update_stmt = $pdo->prepare("
            UPDATE products 
            SET low_stock_warning = 1 
            WHERE id = ?
        ");
        $update_stmt->execute([$product_id]);
    }
}

// Helper function to generate PO number
function generatePONumber($pdo) {
    $year = date('Y');
    $month = date('m');
    
    $stmt = $pdo->prepare("SELECT MAX(po_number) as last_po FROM purchase_orders WHERE po_number LIKE 'PO-$year$month-%'");
    $stmt->execute();
    $result = $stmt->fetch();
    
    if ($result && $result['last_po']) {
        $last_num = intval(substr($result['last_po'], -5));
        $new_num = str_pad($last_num + 1, 5, '0', STR_PAD_LEFT);
    } else {
        $new_num = '00001';
    }
    
    return "PO-$year$month-$new_num";
}

// Helper function to generate Order Number
function generateOrderNumber($pdo) {
    $year = date('Y');
    $month = date('m');
    
    $stmt = $pdo->prepare("SELECT MAX(order_number) as last_order FROM purchase_orders WHERE order_number LIKE 'ORD-$year$month-%'");
    $stmt->execute();
    $result = $stmt->fetch();
    
    if ($result && $result['last_order']) {
        $last_num = intval(substr($result['last_order'], -5));
        $new_num = str_pad($last_num + 1, 5, '0', STR_PAD_LEFT);
    } else {
        $new_num = '00001';
    }
    
    return "ORD-$year$month-$new_num";
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_po'])) {
        $supplier_id = intval($_POST['supplier_id']);
        $order_date = $_POST['order_date'];
        $expected_delivery_date = $_POST['expected_delivery_date'] ?: null;
        $notes = trim($_POST['notes'] ?? '');
        
        $discount = isset($_POST['discount']) ? floatval($_POST['discount']) : 0;
        $tax = isset($_POST['tax']) ? floatval($_POST['tax']) : 0;
        $shipping_charges = isset($_POST['shipping_charges']) ? floatval($_POST['shipping_charges']) : 0;
        
        try {
            $pdo->beginTransaction();
            
            $po_number = generatePONumber($pdo);
            $order_number = generateOrderNumber($pdo);
            
            $product_names = $_POST['product_name'] ?? [];
            $categories = $_POST['category'] ?? [];
            $quantities = $_POST['quantity'] ?? [];
            $unit_prices = $_POST['unit_price'] ?? [];
            $sale_prices = $_POST['sale_price'] ?? [];
            
            $items = [];
            $total_amount = 0;
            $new_products = [];
            
            for ($i = 0; $i < count($product_names); $i++) {
                if (!empty($product_names[$i]) && !empty($quantities[$i]) && !empty($unit_prices[$i])) {
                    $product_name = trim($product_names[$i]);
                    $quantity = floatval($quantities[$i]);
                    $unit_price = floatval($unit_prices[$i]);
                    $total_price = $quantity * $unit_price;
                    $sale_price = !empty($sale_prices[$i]) ? floatval($sale_prices[$i]) : ($unit_price * 1.5);
                    
                    $category = !empty($categories[$i]) ? trim($categories[$i]) : '';
                    
                    $product_code = 'PROD' . date('ym') . str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);
                    
                    $check_stmt = $pdo->prepare("SELECT id FROM products WHERE product_name = ?");
                    $check_stmt->execute([$product_name]);
                    $existing_product = $check_stmt->fetch();
                    
                    $product_id = null;
                    
                    if ($existing_product) {
                        $product_id = $existing_product['id'];
                        
                        $update_stmt = $pdo->prepare("
                            UPDATE products SET 
                            purchase_price = ?, sale_price = ?, supplier_id = ?
                            WHERE id = ?
                        ");
                        $update_stmt->execute([$unit_price, $sale_price, $supplier_id, $product_id]);
                    } else {
                        // FIXED: Use $quantity instead of 0
                        $product_stmt = $pdo->prepare("
                            INSERT INTO products (product_name, category, purchase_price, 
                                                sale_price, quantity, barcode, min_stock_alert, supplier_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $product_stmt->execute([
                            $product_name, $category, $unit_price, $sale_price, 
                            $quantity, $product_code, 10, $supplier_id  // FIXED HERE
                        ]);
                        
                        $product_id = $pdo->lastInsertId();
                        $new_products[] = [
                            'id' => $product_id,
                            'name' => $product_name,
                            'quantity' => $quantity
                        ];
                    }
                    
                    $items[] = [
                        'product_id' => $product_id,
                        'product_name' => $product_name,
                        'category' => $category,
                        'quantity' => $quantity,
                        'unit_price' => $unit_price,
                        'sale_price' => $sale_price,
                        'total_price' => $total_price,
                        'product_code' => $product_code
                    ];
                    
                    $total_amount += $total_price;
                }
            }
            
            $discount_amount = $discount;
            $tax_amount = $tax;
            $final_amount = $total_amount - $discount_amount + $tax_amount + $shipping_charges;
            
            $items_json = json_encode($items);
            
            $stmt = $pdo->prepare("
                INSERT INTO purchase_orders (po_number, supplier_id, order_number, order_date, 
                                           expected_delivery_date, discount, tax, shipping_charges, 
                                           total_amount, final_amount, items, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $po_number, $supplier_id, $order_number, $order_date, $expected_delivery_date,
                $discount, $tax, $shipping_charges, $total_amount, $final_amount,
                $items_json, $notes, $user_id
            ]);
            
            $po_id = $pdo->lastInsertId();
            
            $supplier_stmt = $pdo->prepare("UPDATE suppliers SET balance = balance + ? WHERE id = ?");
            $supplier_stmt->execute([$final_amount, $supplier_id]);
            
            if (function_exists('logActivity')) {
                $new_products_info = count($new_products) > 0 ? 
                    " (" . count($new_products) . " new products added)" : "";
                logActivity("Purchase order created: $po_number (Total: " . formatCurrency($final_amount) . ")$new_products_info", $pdo);
            }
            
            $pdo->commit();
            
            $message = "Purchase order created successfully! PO Number: $po_number";
            if (count($new_products) > 0) {
                $message .= "<br>" . count($new_products) . " new products added to inventory.";
            }
            
            $_SESSION['message'] = $message;
            header('Location: purchase_orders.php?view=' . $po_id);
            exit();
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Error creating purchase order: " . $e->getMessage();
            header('Location: purchase_orders.php');
            exit();
        }
    }
    elseif (isset($_POST['update_po'])) {
        $po_id = intval($_POST['po_id']);
        
        try {
            $pdo->beginTransaction();
            
            $current_stmt = $pdo->prepare("SELECT supplier_id, final_amount FROM purchase_orders WHERE id = ?");
            $current_stmt->execute([$po_id]);
            $current_po = $current_stmt->fetch();
            
            if (!$current_po) {
                throw new Exception("Purchase order not found");
            }
            
            $supplier_id = intval($_POST['supplier_id']);
            $order_date = $_POST['order_date'];
            $expected_delivery_date = $_POST['expected_delivery_date'] ?: null;
            $notes = trim($_POST['notes'] ?? '');
            $discount = isset($_POST['discount']) ? floatval($_POST['discount']) : 0;
            $tax = isset($_POST['tax']) ? floatval($_POST['tax']) : 0;
            $shipping_charges = isset($_POST['shipping_charges']) ? floatval($_POST['shipping_charges']) : 0;
            
            $product_names = $_POST['product_name'] ?? [];
            $categories = $_POST['category'] ?? [];
            $quantities = $_POST['quantity'] ?? [];
            $unit_prices = $_POST['unit_price'] ?? [];
            $sale_prices = $_POST['sale_price'] ?? [];
            
            $items = [];
            $total_amount = 0;
            
            for ($i = 0; $i < count($product_names); $i++) {
                if (!empty($product_names[$i]) && !empty($quantities[$i]) && !empty($unit_prices[$i])) {
                    $product_name = trim($product_names[$i]);
                    $quantity = floatval($quantities[$i]);
                    $unit_price = floatval($unit_prices[$i]);
                    $total_price = $quantity * $unit_price;
                    $sale_price = !empty($sale_prices[$i]) ? floatval($sale_prices[$i]) : ($unit_price * 1.5);
                    
                    $category = !empty($categories[$i]) ? trim($categories[$i]) : '';
                    
                    $product_code = 'PROD' . date('ym') . str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);
                    
                    $check_stmt = $pdo->prepare("SELECT id FROM products WHERE product_name = ?");
                    $check_stmt->execute([$product_name]);
                    $existing_product = $check_stmt->fetch();
                    
                    $product_id = null;
                    
                    if ($existing_product) {
                        $product_id = $existing_product['id'];
                        
                        $update_stmt = $pdo->prepare("
                            UPDATE products SET 
                            category = ?, purchase_price = ?, sale_price = ?, supplier_id = ?
                            WHERE id = ?
                        ");
                        $update_stmt->execute([
                            $category, $unit_price, $sale_price, $supplier_id, $product_id
                        ]);
                    } else {
                        // FIXED: Use $quantity instead of 0
                        $product_stmt = $pdo->prepare("
                            INSERT INTO products (product_name, category, purchase_price, 
                                                sale_price, quantity, barcode, min_stock_alert, supplier_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $product_stmt->execute([
                            $product_name, $category, $unit_price, $sale_price, 
                            $quantity, $product_code, 10, $supplier_id  // FIXED HERE
                        ]);
                        $product_id = $pdo->lastInsertId();
                    }
                    
                    $items[] = [
                        'product_id' => $product_id,
                        'product_name' => $product_name,
                        'category' => $category,
                        'quantity' => $quantity,
                        'unit_price' => $unit_price,
                        'sale_price' => $sale_price,
                        'total_price' => $total_price,
                        'product_code' => $product_code
                    ];
                    
                    $total_amount += $total_price;
                }
            }
            
            $discount_amount = $discount;
            $tax_amount = $tax;
            $final_amount = $total_amount - $discount_amount + $tax_amount + $shipping_charges;
            
            $items_json = json_encode($items);
            
            $stmt = $pdo->prepare("
                UPDATE purchase_orders SET 
                supplier_id = ?, order_date = ?, expected_delivery_date = ?, 
                discount = ?, tax = ?, shipping_charges = ?, notes = ?,
                total_amount = ?, final_amount = ?, items = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([
                $supplier_id, $order_date, $expected_delivery_date, 
                $discount, $tax, $shipping_charges, $notes,
                $total_amount, $final_amount, $items_json, $po_id
            ]);
            
            $balance_diff = $final_amount - $current_po['final_amount'];
            if ($balance_diff != 0) {
                $supplier_stmt = $pdo->prepare("UPDATE suppliers SET balance = balance + ? WHERE id = ?");
                $supplier_stmt->execute([$balance_diff, $supplier_id]);
            }
            
            if (function_exists('logActivity')) {
                logActivity("Purchase order updated: PO ID $po_id (New Total: " . formatCurrency($final_amount) . ")", $pdo);
            }
            
            $pdo->commit();
            
            $_SESSION['message'] = "Purchase order updated successfully!";
            header('Location: purchase_orders.php?view=' . $po_id);
            exit();
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Error updating purchase order: " . $e->getMessage();
            header('Location: purchase_orders.php?edit=' . $po_id);
            exit();
        } catch(Exception $e) {
            $_SESSION['error'] = $e->getMessage();
            header('Location: purchase_orders.php');
            exit();
        }
    }
    elseif (isset($_POST['update_po_status'])) {
        $po_id = intval($_POST['po_id']);
        $status = $_POST['status'];
        
        try {
            $pdo->beginTransaction();
            
            $check_column_stmt = $pdo->prepare("SHOW COLUMNS FROM purchase_orders LIKE 'status'");
            $check_column_stmt->execute();
            $status_column_exists = $check_column_stmt->fetch();
            
            if (!$status_column_exists) {
                $add_column_stmt = $pdo->prepare("ALTER TABLE purchase_orders ADD COLUMN status VARCHAR(20) DEFAULT 'pending'");
                $add_column_stmt->execute();
            }
            
            $stmt = $pdo->prepare("UPDATE purchase_orders SET status = ? WHERE id = ?");
            $stmt->execute([$status, $po_id]);
            
            if ($status == 'received' || $status == 'partial') {
                $stmt = $pdo->prepare("SELECT items FROM purchase_orders WHERE id = ?");
                $stmt->execute([$po_id]);
                $po_data = $stmt->fetch();
                
                if ($po_data && $po_data['items']) {
                    $items = json_decode($po_data['items'], true);
                    
                    foreach ($items as $item) {
                        if (isset($item['product_id']) && isset($item['quantity'])) {
                            $stock_stmt = $pdo->prepare("SELECT quantity, min_stock_alert FROM products WHERE id = ?");
                            $stock_stmt->execute([$item['product_id']]);
                            $product = $stock_stmt->fetch();
                            
                            if ($product) {
                                $new_stock = $product['quantity'] + $item['quantity'];
                                $update_stmt = $pdo->prepare("
                                    UPDATE products 
                                    SET quantity = ? 
                                    WHERE id = ?
                                ");
                                $update_stmt->execute([$new_stock, $item['product_id']]);
                                
                                checkStockAlerts($pdo, $item['product_id'], $new_stock);
                            }
                        }
                    }
                }
            }
            
            $pdo->commit();
            
            $_SESSION['message'] = "PO status updated successfully!";
            if ($status == 'received') {
                $_SESSION['message'] .= " Inventory updated successfully.";
            }
            header('Location: purchase_orders.php?view=' . $po_id);
            exit();
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Error updating PO status: " . $e->getMessage();
            header('Location: purchase_orders.php');
            exit();
        }
    }
    elseif (isset($_POST['delete_po'])) {
        $po_id = intval($_POST['po_id']);
        
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("SELECT po_number, supplier_id, final_amount FROM purchase_orders WHERE id = ?");
            $stmt->execute([$po_id]);
            $po_details = $stmt->fetch();
            
            if (!$po_details) {
                throw new Exception("Purchase order not found");
            }
            
            $delete_po_stmt = $pdo->prepare("DELETE FROM purchase_orders WHERE id = ?");
            $delete_po_stmt->execute([$po_id]);
            
            $check_balance_stmt = $pdo->prepare("SHOW COLUMNS FROM suppliers LIKE 'balance'");
            $check_balance_stmt->execute();
            $balance_column_exists = $check_balance_stmt->fetch();
            
            if ($balance_column_exists) {
                $supplier_stmt = $pdo->prepare("UPDATE suppliers SET balance = balance - ? WHERE id = ?");
                $supplier_stmt->execute([$po_details['final_amount'], $po_details['supplier_id']]);
            }
            
            if (function_exists('logActivity')) {
                logActivity("Purchase order deleted: {$po_details['po_number']}", $pdo);
            }
            
            $pdo->commit();
            
            $_SESSION['message'] = "Purchase order deleted successfully!";
            header('Location: purchase_orders.php');
            exit();
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Error deleting purchase order: " . $e->getMessage();
            header('Location: purchase_orders.php');
            exit();
        } catch(Exception $e) {
            $_SESSION['error'] = $e->getMessage();
            header('Location: purchase_orders.php');
            exit();
        }
    }
}

// Get PO details if viewing or editing
$view_id = $_GET['view'] ?? 0;
$edit_id = $_GET['edit'] ?? 0;
$po_details = null;
$po_items = [];
$is_editing = false;

if ($view_id > 0 || $edit_id > 0) {
    $po_id = $view_id > 0 ? $view_id : $edit_id;
    $is_editing = ($edit_id > 0);
    
    $stmt = $pdo->prepare("
        SELECT po.*, s.name as supplier_name, s.company, s.phone, s.email,
               u.username as created_by_name
        FROM purchase_orders po
        LEFT JOIN suppliers s ON po.supplier_id = s.id
        LEFT JOIN users u ON po.created_by = u.id
        WHERE po.id = ?
    ");
    $stmt->execute([$po_id]);
    $po_details = $stmt->fetch();
    
    if ($po_details) {
        if (!isset($po_details['status'])) {
            $po_details['status'] = 'pending';
        }
        
        if (!empty($po_details['items'])) {
            $po_items = json_decode($po_details['items'], true);
        }
    }
}

// Get suppliers for dropdown
$suppliers = $pdo->query("SELECT id, name, company FROM suppliers ORDER BY name")->fetchAll();

// Get categories for dropdown from existing products
$categories_result = $pdo->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category")->fetchAll();
$categories = [];
foreach ($categories_result as $cat) {
    $categories[] = $cat['category'];
}

// Get all purchase orders
$search = $_GET['search'] ?? '';
$supplier_filter = $_GET['supplier'] ?? '';

$query = "SELECT po.*, s.name as supplier_name
          FROM purchase_orders po
          LEFT JOIN suppliers s ON po.supplier_id = s.id
          WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (po.po_number LIKE ? OR po.order_number LIKE ? OR s.name LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term]);
}

if (!empty($supplier_filter)) {
    $query .= " AND po.supplier_id = ?";
    $params[] = $supplier_filter;
}

$query .= " ORDER BY po.order_date DESC, po.id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$purchase_orders = $stmt->fetchAll();

// Calculate item count for each PO
foreach ($purchase_orders as &$po) {
    $po['item_count'] = 0;
    if (!empty($po['items'])) {
        $items = json_decode($po['items'], true);
        $po['item_count'] = is_array($items) ? count($items) : 0;
    }
    
    if (!isset($po['status'])) {
        $po['status'] = 'pending';
    }
}
unset($po);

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
    <title>Purchase Orders - Professional POS</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&display=swap');
        
        body { 
            background-color: #f8fafc; 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            margin: 0; 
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
        }
        
        .main-wrapper {
            flex-grow: 1;
            display: flex;
            flex-direction: column;
        }
        
        .top-nav { 
            background: #083072;
            padding: 18px 30px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
        }
        .top-nav h5 { 
            color: #ffffff; 
            font-weight: 700; 
            margin: 0; 
        }
        
        .content-padding { 
            padding: 30px; 
        }
        
        /* Card Styles like products.php */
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
        
        /* Button Styles */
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
        
        /* Status Badges */
        .badge-status {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .badge-pending { 
            background: #fef3c7; 
            color: #92400e; 
        }
        
        .badge-approved { 
            background: #dbeafe; 
            color: #1e40af; 
        }
        
        .badge-received { 
            background: #d1fae5; 
            color: #065f46; 
        }
        
        .badge-partial { 
            background: #fce7f3; 
            color: #9d174d; 
        }
        
        .badge-cancelled { 
            background: #f3f4f6; 
            color: #4b5563; 
        }
        
        /* Modal Styles */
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
        
        /* Stats Cards like products.php */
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
        
        /* Search Input */
        .search-input { 
            border-radius: 10px; 
            border: 1px solid #e2e8f0; 
            padding: 10px 15px; 
        }
        
        /* Items Table */
        .items-table td {
            padding: 12px 8px;
        }
        
        .quantity-input {
            width: 80px;
        }
        
        .price-input {
            width: 100px;
        }
        
        /* PO Header */
        .po-header {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
        }
        
        .po-totals {
            background: #f8fafc;
            padding: 20px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }
        
        .po-totals-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
        }
        
        .po-totals-final {
            border-top: 2px solid #e2e8f0;
            padding-top: 12px;
            margin-top: 8px;
            font-weight: 700;
        }
        
        /* SCROLLABLE TABLE CONTAINER */
        .table-container {
            max-height: 600px;
            overflow-y: auto;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
        }
        
        .table-container table {
            margin-bottom: 0;
        }
        
        .table-container thead th {
            position: sticky;
            top: 0;
            background: #f8fafc;
            z-index: 10;
            box-shadow: 0 1px 0 #e2e8f0;
        }
        
        /* Delete Confirmation Modal */
        .delete-modal .modal-content {
            border: 2px solid #fee2e2;
        }
        
        .delete-icon {
            width: 80px;
            height: 80px;
            background: #fee2e2;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
        }
        
        .delete-icon i {
            font-size: 2rem;
            color: #dc2626;
        }
    </style>
</head>
<body>
    <div class="app-container">
        <div class="sidebar-column"><?php include '../includes/sidebar.php'; ?></div>
        
        <div class="main-wrapper">
            <header class="top-nav">
                <h5>Purchase Orders Management</h5>
                <span class="badge bg-white text-dark p-2 px-3"><?php echo date('d M, Y'); ?></span>
            </header>

            <div class="content-padding">
                <!-- Messages -->
                <?php if ($message): ?>
                    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php echo $message; ?>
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
                
                <?php if (($view_id > 0 || $edit_id > 0) && $po_details): ?>
                <!-- PO Details View -->
                <div class="card-table mb-4">
                    <div class="p-4 border-bottom">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-0 fw-bold">
                                    <?php echo $is_editing ? 'Edit' : 'View'; ?> Purchase Order
                                    <span class="ms-2 text-primary"><?php echo $po_details['po_number']; ?></span>
                                </h6>
                                <small class="text-muted">Order: <?php echo $po_details['order_number']; ?></small>
                            </div>
                            <div>
                                <span class="badge-status badge-<?php echo $po_details['status']; ?>">
                                    <?php echo ucfirst($po_details['status']); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($is_editing): ?>
                    <!-- Edit PO Form -->
                    <form method="POST">
                        <input type="hidden" name="po_id" value="<?php echo $po_details['id']; ?>">
                        <div class="p-4">
                            <!-- Basic Information -->
                            <div class="row mb-4">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label small fw-bold required">Supplier</label>
                                    <select class="form-select" name="supplier_id" required>
                                        <option value="">Select Supplier</option>
                                        <?php foreach ($suppliers as $supplier): ?>
                                        <option value="<?php echo $supplier['id']; ?>" 
                                            <?php echo $supplier['id'] == $po_details['supplier_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($supplier['name']); ?> 
                                            <?php if ($supplier['company']): ?> - <?php echo htmlspecialchars($supplier['company']); ?><?php endif; ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label small fw-bold required">Order Date</label>
                                    <input type="date" class="form-control" name="order_date" 
                                           value="<?php echo $po_details['order_date']; ?>" required>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label small fw-bold">Expected Delivery Date</label>
                                    <input type="date" class="form-control" name="expected_delivery_date" 
                                           value="<?php echo $po_details['expected_delivery_date']; ?>">
                                </div>
                            </div>
                            
                            <!-- Financial Information -->
                            <div class="row mb-4">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label small fw-bold">Discount (<?php echo $settings['currency_symbol'] ?? 'PKR'; ?>)</label>
                                    <input type="number" class="form-control" name="discount" 
                                           value="<?php echo $po_details['discount'] ?? 0; ?>" min="0" step="0.01" onchange="calculateTotalsEdit()" onkeyup="calculateTotalsEdit()">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label small fw-bold">Tax (<?php echo $settings['currency_symbol'] ?? 'PKR'; ?>)</label>
                                    <input type="number" class="form-control" name="tax" 
                                           value="<?php echo $po_details['tax'] ?? 0; ?>" min="0" step="0.01" onchange="calculateTotalsEdit()" onkeyup="calculateTotalsEdit()">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label small fw-bold">Shipping Charges (<?php echo $settings['currency_symbol'] ?? 'PKR'; ?>)</label>
                                    <input type="number" class="form-control" name="shipping_charges" 
                                           value="<?php echo $po_details['shipping_charges'] ?? 0; ?>" min="0" step="0.01" onchange="calculateTotalsEdit()" onkeyup="calculateTotalsEdit()">
                                </div>
                            </div>
                            
                            <!-- Order Items -->
                            <div class="mb-4">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h6 class="mb-0 fw-bold">Order Items</h6>
                                    <button type="button" class="btn btn-sm btn-pro btn-dark-pro" onclick="addItemRowEdit()">
                                        <i class="fas fa-plus me-1"></i> Add Product
                                    </button>
                                </div>
                                
                                <div class="table-responsive">
                                    <table class="table table-bordered items-table" id="itemsTableEdit">
                                        <thead class="table-light">
                                            <tr>
                                                <th>#</th>
                                                <th>Product Name</th>
                                                <th>Category</th>
                                                <th>Quantity</th>
                                                <th>Unit Price</th>
                                                <th>Total</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="itemsBodyEdit">
                                            <?php if (!empty($po_items)): ?>
                                                <?php foreach ($po_items as $index => $item): ?>
                                                <tr id="itemRowEdit_<?php echo $index + 1; ?>">
                                                    <td><?php echo $index + 1; ?></td>
                                                    <td>
                                                        <input type="text" class="form-control" name="product_name[]" 
                                                               value="<?php echo htmlspecialchars($item['product_name']); ?>" required>
                                                    </td>
                                                    <td>
                                                        <input type="text" class="form-control" name="category[]" 
                                                               value="<?php echo htmlspecialchars($item['category']); ?>">
                                                    </td>
                                                    <td>
                                                        <input type="number" class="form-control quantity quantity-input" name="quantity[]" 
                                                               value="<?php echo $item['quantity']; ?>" min="0.01" step="0.01" required onchange="calculateTotalsEdit()" onkeyup="calculateTotalsEdit()">
                                                    </td>
                                                    <td>
                                                        <input type="number" class="form-control unit-price price-input" name="unit_price[]" 
                                                               value="<?php echo $item['unit_price']; ?>" min="0" step="0.01" required onchange="calculateTotalsEdit()" onkeyup="calculateTotalsEdit()">
                                                    </td>
                                                    <td>
                                                        <input type="text" class="form-control total-price" readonly 
                                                               value="<?php echo number_format($item['total_price'], 2); ?>">
                                                    </td>
                                                    <td>
                                                        <button type="button" class="action-btn" 
                                                                onclick="removeItemRowEdit('itemRowEdit_<?php echo $index + 1; ?>')">
                                                            <i class="fas fa-times text-danger"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                        <tfoot id="itemsFooterEdit" class="table-light">
                                            <tr>
                                                <td colspan="4" class="text-end fw-bold">Subtotal:</td>
                                                <td colspan="3" id="subtotalAmountEdit"><?php echo number_format($po_details['total_amount'] ?? 0, 2); ?></td>
                                            </tr>
                                            <tr>
                                                <td colspan="4" class="text-end fw-bold">Discount:</td>
                                                <td colspan="3" id="discountAmountEdit"><?php echo number_format($po_details['discount'] ?? 0, 2); ?></td>
                                            </tr>
                                            <tr>
                                                <td colspan="4" class="text-end fw-bold">Tax:</td>
                                                <td colspan="3" id="taxAmountEdit"><?php echo number_format($po_details['tax'] ?? 0, 2); ?></td>
                                            </tr>
                                            <tr>
                                                <td colspan="4" class="text-end fw-bold">Shipping:</td>
                                                <td colspan="3" id="shippingAmountEdit"><?php echo number_format($po_details['shipping_charges'] ?? 0, 2); ?></td>
                                            </tr>
                                            <tr class="table-primary">
                                                <td colspan="4" class="text-end fw-bold">Total Amount:</td>
                                                <td colspan="3" id="totalAmountEdit"><?php echo number_format($po_details['final_amount'] ?? 0, 2); ?></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label small fw-bold">Notes</label>
                                <textarea class="form-control" name="notes" rows="2"><?php echo htmlspecialchars($po_details['notes']); ?></textarea>
                            </div>
                        </div>
                        <div class="p-4 border-top">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <a href="purchase_orders.php?view=<?php echo $po_details['id']; ?>" class="btn btn-light">
                                        <i class="fas fa-times me-2"></i> Cancel
                                    </a>
                                </div>
                                <div>
                                    <button type="submit" name="update_po" class="btn btn-pro btn-dark-pro">
                                        <i class="fas fa-save me-2"></i> Update Purchase Order
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                    
                    <?php else: ?>
                    <!-- View PO Details -->
                    <div class="p-4">
                        <!-- PO Header -->
                        <div class="po-header">
                            <div class="row">
                                <div class="col-md-6">
                                    <h6 class="fw-bold mb-3">Supplier Information</h6>
                                    <p class="mb-2">
                                        <strong class="fs-5"><?php echo htmlspecialchars($po_details['supplier_name']); ?></strong>
                                    </p>
                                    <?php if ($po_details['company']): ?>
                                        <p class="mb-1 text-muted"><?php echo htmlspecialchars($po_details['company']); ?></p>
                                    <?php endif; ?>
                                    <?php if ($po_details['phone']): ?>
                                        <p class="mb-1"><i class="fas fa-phone me-2 text-primary"></i> <?php echo htmlspecialchars($po_details['phone']); ?></p>
                                    <?php endif; ?>
                                    <?php if ($po_details['email']): ?>
                                        <p class="mb-0"><i class="fas fa-envelope me-2 text-primary"></i> <?php echo htmlspecialchars($po_details['email']); ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6">
                                    <h6 class="fw-bold mb-3">Order Information</h6>
                                    <div class="row">
                                        <div class="col-6 mb-2">
                                            <small class="text-muted">Order Date</small>
                                            <p class="mb-0 fw-bold"><?php echo date('d M Y', strtotime($po_details['order_date'])); ?></p>
                                        </div>
                                        <?php if ($po_details['expected_delivery_date']): ?>
                                        <div class="col-6 mb-2">
                                            <small class="text-muted">Expected Date</small>
                                            <p class="mb-0 fw-bold"><?php echo date('d M Y', strtotime($po_details['expected_delivery_date'])); ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <div class="col-6 mb-2">
                                            <small class="text-muted">Created By</small>
                                            <p class="mb-0 fw-bold"><?php echo $po_details['created_by_name']; ?></p>
                                        </div>
                                        <div class="col-6 mb-2">
                                            <small class="text-muted">Total Amount</small>
                                            <p class="mb-0 fw-bold text-primary fs-5"><?php echo formatCurrency($po_details['final_amount']); ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- PO Items Table -->
                        <?php if (!empty($po_items)): ?>
                        <div class="table-responsive mb-4">
                            <table class="table table-bordered items-table">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Product</th>
                                        <th>Category</th>
                                        <th>Quantity</th>
                                        <th>Unit Price</th>
                                        <th>Total Price</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $total_amount = 0;
                                    foreach ($po_items as $index => $item): 
                                        $total_amount += $item['total_price'];
                                    ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($item['product_name']); ?></strong>
                                            <?php if (isset($item['product_code'])): ?>
                                                <br><small class="text-muted">Code: <?php echo $item['product_code']; ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($item['category']); ?></td>
                                        <td><span class="badge bg-light text-dark"><?php echo number_format($item['quantity'], 0); ?></span></td>
                                        <td><?php echo formatCurrency($item['unit_price']); ?></td>
                                        <td><strong><?php echo formatCurrency($item['total_price']); ?></strong></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Totals Summary -->
                        <div class="po-totals mb-4">
                            <div class="po-totals-row">
                                <span>Subtotal</span>
                                <span class="fw-bold"><?php echo formatCurrency($po_details['total_amount'] ?? 0); ?></span>
                            </div>
                            <div class="po-totals-row">
                                <span>Discount</span>
                                <span class="fw-bold text-danger">- <?php echo formatCurrency($po_details['discount'] ?? 0); ?></span>
                            </div>
                            <div class="po-totals-row">
                                <span>Tax</span>
                                <span class="fw-bold text-success">+ <?php echo formatCurrency($po_details['tax'] ?? 0); ?></span>
                            </div>
                            <div class="po-totals-row">
                                <span>Shipping Charges</span>
                                <span class="fw-bold text-success">+ <?php echo formatCurrency($po_details['shipping_charges'] ?? 0); ?></span>
                            </div>
                            <div class="po-totals-row po-totals-final">
                                <span>Total Amount</span>
                                <span class="fw-bold text-primary fs-5"><?php echo formatCurrency($po_details['final_amount'] ?? 0); ?></span>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($po_details['notes']): ?>
                        <div class="mb-4 p-3 border rounded">
                            <h6 class="fw-bold mb-2">Notes:</h6>
                            <p class="text-muted mb-0"><?php echo htmlspecialchars($po_details['notes']); ?></p>
                        </div>
                        <?php endif; ?>
                        
                        <!-- PO Actions -->
                        <div class="border-top pt-4 mt-4">
                            <div class="row">
                                <?php if ($po_details['status'] != 'received' && $po_details['status'] != 'cancelled'): ?>
                                <div class="col-md-8">
                                    <h6 class="fw-bold mb-3">Update Order Status:</h6>
                                    <form method="POST" class="row g-3">
                                        <input type="hidden" name="po_id" value="<?php echo $po_details['id']; ?>">
                                        <div class="col-md-5">
                                            <select name="status" class="form-select" required>
                                                <option value="pending" <?php echo $po_details['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                <option value="approved" <?php echo $po_details['status'] == 'approved' ? 'selected' : ''; ?>>Approved</option>
                                                <option value="received">Received (Complete)</option>
                                                <option value="partial">Partial Received</option>
                                                <option value="cancelled">Cancelled</option>
                                            </select>
                                        </div>
                                        <div class="col-md-7">
                                            <button type="submit" name="update_po_status" class="btn btn-pro btn-dark-pro">
                                                <i class="fas fa-sync-alt me-2"></i> Update Status
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                <?php endif; ?>
                                <div class="col-md-4 text-end">
                                    <div class="d-flex flex-column gap-2">
                                        <?php if ($po_details['status'] != 'received' && $po_details['status'] != 'cancelled'): ?>
                                        <a href="purchase_orders.php?edit=<?php echo $po_details['id']; ?>" class="btn btn-pro btn-warning text-white">
                                            <i class="fas fa-edit me-2"></i> Edit Order
                                        </a>
                                        <?php endif; ?>
                                        
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <?php else: ?>
                <!-- Purchase Orders List -->
                
                <!-- Statistics Cards -->
                <div class="row g-4 mb-4">
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-3" style="background: #f0f9ff; color: #0369a1;">
                                    <i class="fas fa-clock"></i>
                                </div>
                                <div>
                                    <?php 
                                    $pending_count = 0;
                                    foreach ($purchase_orders as $po) {
                                        if ($po['status'] == 'pending') $pending_count++;
                                    }
                                    ?>
                                    <div class="stat-value"><?php echo $pending_count; ?></div>
                                    <div class="stat-label">Pending Orders</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-3" style="background: #f0fdf4; color: #16a34a;">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div>
                                    <?php 
                                    $approved_count = 0;
                                    foreach ($purchase_orders as $po) {
                                        if ($po['status'] == 'approved') $approved_count++;
                                    }
                                    ?>
                                    <div class="stat-value"><?php echo $approved_count; ?></div>
                                    <div class="stat-label">Approved Orders</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-3" style="background: #fefce8; color: #ca8a04;">
                                    <i class="fas fa-truck"></i>
                                </div>
                                <div>
                                    <?php 
                                    $received_count = 0;
                                    foreach ($purchase_orders as $po) {
                                        if ($po['status'] == 'received') $received_count++;
                                    }
                                    ?>
                                    <div class="stat-value"><?php echo $received_count; ?></div>
                                    <div class="stat-label">Received Orders</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-3" style="background: #fef2f2; color: #dc2626;">
                                    <i class="fas fa-shopping-cart"></i>
                                </div>
                                <div>
                                    <div class="stat-value"><?php echo count($purchase_orders); ?></div>
                                    <div class="stat-label">Total Orders</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Search and Filter -->
                <div class="card-table mb-4">
                    <div class="p-4 border-bottom">
                        <form method="GET" class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label small fw-bold">Search Orders</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0">
                                        <i class="fas fa-search text-muted"></i>
                                    </span>
                                    <input type="text" name="search" class="form-control border-start-0 search-input" 
                                           placeholder="Search by PO number, Order number or supplier" 
                                           value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-bold">Supplier</label>
                                <select class="form-select" name="supplier">
                                    <option value="">All Suppliers</option>
                                    <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?php echo $supplier['id']; ?>" 
                                        <?php echo $supplier_filter == $supplier['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($supplier['name']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-pro btn-dark-pro shadow-sm w-100">
                                    <i class="fas fa-filter me-2"></i> Filter
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- PO List with Scrollable Container -->
                    <div class="p-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="mb-0 fw-bold">Purchase Orders List</h6>
                            <button class="btn btn-pro btn-dark-pro shadow-sm" data-bs-toggle="modal" data-bs-target="#createPOModal">
                                <i class="fas fa-plus me-2"></i> Create Purchase Order
                            </button>
                        </div>
                        
                        <div class="table-container">
                            <table class="table mb-0">
                                <thead>
                                    <tr>
                                        <th>PO Number</th>
                                        <th>Supplier</th>
                                        <th>Order Date</th>
                                        <th>Status</th>
                                        <th>Items</th>
                                        <th>Total Amount</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($purchase_orders)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-4 text-muted">
                                                <i class="fas fa-shopping-cart fa-2x mb-3"></i>
                                                <p>No purchase orders found</p>
                                                <button class="btn btn-pro btn-dark-pro shadow-sm" data-bs-toggle="modal" data-bs-target="#createPOModal">
                                                    <i class="fas fa-plus me-2"></i> Create First Order
                                                </button>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($purchase_orders as $po): ?>
                                        <tr>
                                            <td>
                                                <div class="fw-bold"><?php echo $po['po_number']; ?></div>
                                                <small class="text-muted"><?php echo $po['order_number']; ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($po['supplier_name']); ?></td>
                                            <td><?php echo date('d M Y', strtotime($po['order_date'])); ?></td>
                                            <td>
                                                <span class="badge-status badge-<?php echo $po['status']; ?>">
                                                    <?php echo ucfirst($po['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark"><?php echo $po['item_count']; ?> items</span>
                                            </td>
                                            <td>
                                                <strong class="text-primary"><?php echo formatCurrency($po['final_amount']); ?></strong>
                                            </td>
                                            <td class="text-end">
                                                <div class="d-flex justify-content-end gap-2">
                                                    <a href="purchase_orders.php?view=<?php echo $po['id']; ?>" 
                                                       class="action-btn" title="View">
                                                        <i class="fas fa-eye text-primary"></i>
                                                    </a>
                                                    <?php if ($po['status'] == 'pending' || $po['status'] == 'approved'): ?>
                                                    <a href="purchase_orders.php?edit=<?php echo $po['id']; ?>" 
                                                       class="action-btn" title="Edit">
                                                        <i class="fas fa-edit text-warning"></i>
                                                    </a>
                                                    <?php endif; ?>
                                                    <?php if ($po['status'] == 'received' || $po['status'] == 'partial'): ?>
                                                    <button class="action-btn" onclick="printPOSlipById(<?php echo $po['id']; ?>)" title="Print Slip">
                                                        <i class="fas fa-print text-success"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <?php if (isAdmin() || isManager()): ?>
                                                    <button class="action-btn" onclick="confirmDelete(<?php echo $po['id']; ?>, '<?php echo $po['po_number']; ?>')" title="Delete">
                                                        <i class="fas fa-trash text-danger"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Create PO Modal -->
    <div class="modal fade" id="createPOModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content border-0 shadow" style="border-radius: 12px;">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-plus-circle me-2"></i>
                        Create New Purchase Order
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="createPOForm">
                    <div class="modal-body">
                        <!-- Basic Information -->
                        <div class="row mb-4">
                            <div class="col-md-6 mb-3">
                                <label class="form-label small fw-bold required">Supplier</label>
                                <select class="form-select" name="supplier_id" id="supplierSelect" required>
                                    <option value="">Select Supplier</option>
                                    <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?php echo $supplier['id']; ?>">
                                        <?php echo htmlspecialchars($supplier['name']); ?> 
                                        <?php if ($supplier['company']): ?> - <?php echo htmlspecialchars($supplier['company']); ?><?php endif; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label small fw-bold required">Order Date</label>
                                <input type="date" class="form-control" name="order_date" 
                                       value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label small fw-bold">Expected Delivery Date</label>
                                <input type="date" class="form-control" name="expected_delivery_date">
                            </div>
                        </div>
                        
                        <!-- Financial Information -->
                        <div class="row mb-4">
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-bold">Discount (<?php echo $settings['currency_symbol'] ?? 'PKR'; ?>)</label>
                                <input type="number" class="form-control" name="discount" id="discountInput" value="0" min="0" step="0.01" onchange="calculateTotals()" onkeyup="calculateTotals()">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-bold">Tax (<?php echo $settings['currency_symbol'] ?? 'PKR'; ?>)</label>
                                <input type="number" class="form-control" name="tax" id="taxInput" value="0" min="0" step="0.01" onchange="calculateTotals()" onkeyup="calculateTotals()">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label small fw-bold">Shipping Charges (<?php echo $settings['currency_symbol'] ?? 'PKR'; ?>)</label>
                                <input type="number" class="form-control" name="shipping_charges" id="shippingInput" value="0" min="0" step="0.01" onchange="calculateTotals()" onkeyup="calculateTotals()">
                            </div>
                        </div>
                        
                        <!-- Order Items -->
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="mb-0 fw-bold">Order Items</h6>
                                <button type="button" class="btn btn-sm btn-pro btn-dark-pro" onclick="addItemRow()">
                                    <i class="fas fa-plus me-1"></i> Add Product
                                </button>
                            </div>
                            
                            <div class="table-responsive">
                                <table class="table table-bordered items-table" id="itemsTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Product Name</th>
                                            <th>Category</th>
                                            <th>Quantity</th>
                                            <th>Unit Price</th>
                                            <th>Total</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="itemsBody">
                                        <tr id="noItemsRow">
                                            <td colspan="7" class="text-center text-muted py-4">
                                                <i class="fas fa-box-open fa-2x mb-3"></i>
                                                <p class="mb-0">No products added. Click "Add Product" to start.</p>
                                            </td>
                                        </tr>
                                    </tbody>
                                    <tfoot id="itemsFooter" style="display: none;" class="table-light">
                                        <tr>
                                            <td colspan="4" class="text-end fw-bold">Subtotal:</td>
                                            <td colspan="3" id="subtotalAmount">0.00</td>
                                        </tr>
                                        <tr>
                                            <td colspan="4" class="text-end fw-bold">Discount:</td>
                                            <td colspan="3" id="discountAmount">0.00</td>
                                        </tr>
                                        <tr>
                                            <td colspan="4" class="text-end fw-bold">Tax:</td>
                                            <td colspan="3" id="taxAmount">0.00</td>
                                        </tr>
                                        <tr>
                                            <td colspan="4" class="text-end fw-bold">Shipping:</td>
                                            <td colspan="3" id="shippingAmount">0.00</td>
                                        </tr>
                                        <tr class="table-primary">
                                            <td colspan="4" class="text-end fw-bold">Total Amount:</td>
                                            <td colspan="3" id="totalAmount">0.00</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Notes</label>
                            <textarea class="form-control" name="notes" rows="2" 
                                      placeholder="Any special instructions or notes"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="create_po" class="btn btn-pro btn-dark-pro px-4">
                            <i class="fas fa-save me-2"></i> Create Purchase Order
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Delete Confirmation Modal -->
    <div class="modal fade delete-modal" id="deleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow" style="border-radius: 12px;">
                <div class="modal-body p-4 text-center">
                    <div class="delete-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <h5 class="fw-bold mb-3">Delete Purchase Order</h5>
                    <p class="text-muted mb-4" id="deleteMessage">Are you sure you want to delete this purchase order? This action cannot be undone.</p>
                    
                    <form method="POST" id="deleteForm">
                        <input type="hidden" name="po_id" id="deletePoId">
                        <input type="hidden" name="delete_po" value="1">
                        
                        <div class="d-flex justify-content-center gap-3">
                            <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">
                                <i class="fas fa-times me-2"></i> Cancel
                            </button>
                            <button type="submit" class="btn btn-danger px-4">
                                <i class="fas fa-trash me-2"></i> Delete
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- JavaScript -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    
    <script>
    let itemCounter = 0;
    let itemCounterEdit = <?php echo !empty($po_items) ? count($po_items) : 0; ?>;
    
    function calculateTotals() {
        let subtotal = 0;
        
        $('.quantity, .unit-price').each(function() {
            const row = $(this).closest('tr');
            const quantity = parseFloat(row.find('.quantity').val()) || 0;
            const unitPrice = parseFloat(row.find('.unit-price').val()) || 0;
            const total = quantity * unitPrice;
            
            row.find('.total-price').val(total.toFixed(2));
            subtotal += total;
        });
        
        const discount = parseFloat($('#discountInput').val()) || 0;
        const tax = parseFloat($('#taxInput').val()) || 0;
        const shipping = parseFloat($('#shippingInput').val()) || 0;
        
        const finalTotal = subtotal - discount + tax + shipping;
        
        $('#subtotalAmount').text(subtotal.toFixed(2));
        $('#discountAmount').text(discount.toFixed(2));
        $('#taxAmount').text(tax.toFixed(2));
        $('#shippingAmount').text(shipping.toFixed(2));
        $('#totalAmount').text(finalTotal.toFixed(2));
    }
    
    function calculateTotalsEdit() {
        let subtotal = 0;
        
        $('#itemsBodyEdit .quantity, #itemsBodyEdit .unit-price').each(function() {
            const row = $(this).closest('tr');
            const quantity = parseFloat(row.find('.quantity').val()) || 0;
            const unitPrice = parseFloat(row.find('.unit-price').val()) || 0;
            const total = quantity * unitPrice;
            
            row.find('.total-price').val(total.toFixed(2));
            subtotal += total;
        });
        
        const discount = parseFloat($('input[name="discount"]').val()) || 0;
        const tax = parseFloat($('input[name="tax"]').val()) || 0;
        const shipping = parseFloat($('input[name="shipping_charges"]').val()) || 0;
        
        const finalTotal = subtotal - discount + tax + shipping;
        
        $('#subtotalAmountEdit').text(subtotal.toFixed(2));
        $('#discountAmountEdit').text(discount.toFixed(2));
        $('#taxAmountEdit').text(tax.toFixed(2));
        $('#shippingAmountEdit').text(shipping.toFixed(2));
        $('#totalAmountEdit').text(finalTotal.toFixed(2));
    }
    
    function addItemRow() {
        $('#noItemsRow').remove();
        $('#itemsFooter').show();
        itemCounter++;
        const rowId = 'itemRow_' + itemCounter;
        const row = `
        <tr id="${rowId}">
            <td>${itemCounter}</td>
            <td>
                <input type="text" class="form-control" name="product_name[]" 
                       placeholder="Enter product name" required>
            </td>
            <td>
                <input type="text" class="form-control" name="category[]" 
                       placeholder="Enter category">
            </td>
            <td>
                <input type="number" class="form-control quantity quantity-input" name="quantity[]" 
                       value="1" min="1" step="1" required onchange="calculateTotals()" onkeyup="calculateTotals()">
            </td>
            <td>
                <input type="number" class="form-control unit-price price-input" name="unit_price[]" 
                       value="0" min="0" step="0.01" required onchange="calculateTotals()" onkeyup="calculateTotals()">
            </td>
            <td>
                <input type="text" class="form-control total-price" readonly value="0.00">
            </td>
            <td>
                <button type="button" class="action-btn" onclick="removeItemRow('${rowId}')">
                    <i class="fas fa-times text-danger"></i>
                </button>
            </td>
        </tr>`;
        $('#itemsBody').append(row);
        calculateTotals();
    }
    
    function addItemRowEdit() {
        itemCounterEdit++;
        const rowId = 'itemRowEdit_' + itemCounterEdit;
        const row = `
        <tr id="${rowId}">
            <td>${itemCounterEdit}</td>
            <td>
                <input type="text" class="form-control" name="product_name[]" 
                       placeholder="Enter product name" required>
            </td>
            <td>
                <input type="text" class="form-control" name="category[]" 
                       placeholder="Enter category">
            </td>
            <td>
                <input type="number" class="form-control quantity quantity-input" name="quantity[]" 
                       value="1" min="1" step="1" required onchange="calculateTotalsEdit()" onkeyup="calculateTotalsEdit()">
            </td>
            <td>
                <input type="number" class="form-control unit-price price-input" name="unit_price[]" 
                       value="0" min="0" step="0.01" required onchange="calculateTotalsEdit()" onkeyup="calculateTotalsEdit()">
            </td>
            <td>
                <input type="text" class="form-control total-price" readonly value="0.00">
            </td>
            <td>
                <button type="button" class="action-btn" onclick="removeItemRowEdit('${rowId}')">
                    <i class="fas fa-times text-danger"></i>
                </button>
            </td>
        </tr>`;
        $('#itemsBodyEdit').append(row);
        calculateTotalsEdit();
    }
    
    function removeItemRow(rowId) {
        $(`#${rowId}`).remove();
        itemCounter--;
        if (itemCounter === 0) {
            $('#itemsBody').html(`
                <tr id="noItemsRow">
                    <td colspan="7" class="text-center text-muted py-4">
                        <i class="fas fa-box-open fa-2x mb-3"></i>
                        <p class="mb-0">No products added. Click "Add Product" to start.</p>
                    </td>
                </tr>
            `);
            $('#itemsFooter').hide();
        }
        calculateTotals();
    }
    
    function removeItemRowEdit(rowId) {
        $(`#${rowId}`).remove();
        itemCounterEdit--;
        calculateTotalsEdit();
    }
    
    // Print PO Slip function
    function printPOSlip() {
        const poId = <?php echo $po_details['id'] ?? 0; ?>;
        if (poId > 0) {
            window.open('print_po_slip.php?id=' + poId, '_blank');
        }
    }
    
    // Print PO Slip by ID
    function printPOSlipById(poId) {
        if (poId > 0) {
            window.open('print_po_slip.php?id=' + poId, '_blank');
        }
    }
    
    // Delete confirmation function
    function confirmDelete(poId, poNumber) {
        $('#deletePoId').val(poId);
        $('#deleteMessage').html(`Are you sure you want to delete purchase order <strong>${poNumber}</strong>? This action cannot be undone.`);
        $('#deleteModal').modal('show');
    }
    
    $(document).ready(function() {
        $('#createPOModal').on('shown.bs.modal', function() {
            if (itemCounter === 0) {
                addItemRow();
            }
        });
        
        $('#createPOModal').on('hidden.bs.modal', function() {
            itemCounter = 0;
            $('#itemsBody').html(`
                <tr id="noItemsRow">
                    <td colspan="7" class="text-center text-muted py-4">
                        <i class="fas fa-box-open fa-2x mb-3"></i>
                        <p class="mb-0">No products added. Click "Add Product" to start.</p>
                    </td>
                </tr>
            `);
            $('#itemsFooter').hide();
            $('#discountInput').val(0);
            $('#taxInput').val(0);
            $('#shippingInput').val(0);
            calculateTotals();
        });
        
        $('#createPOForm').submit(function(e) {
            if (itemCounter === 0) {
                e.preventDefault();
                alert('Please add at least one product to the purchase order.');
                return false;
            }
            return true;
        });
        
        // Initialize edit mode calculations
        if (itemCounterEdit > 0) {
            calculateTotalsEdit();
        }
    });
    </script>
</body>
</html>