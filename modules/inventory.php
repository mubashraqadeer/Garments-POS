<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

if (!isAdmin() && !isManager()) {
    $_SESSION['error'] = "Access denied. You don't have permission to access inventory management.";
    header('Location: dashboard.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// --- ORIGINAL LOGICS (Wahi hain jo aapki file mein thin) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_stock'])) {
        $product_id = intval($_POST['product_id']);
        $quantity = intval($_POST['quantity']);
        try {
            $stmt = $pdo->prepare("UPDATE products SET quantity = ? WHERE id = ?");
            $stmt->execute([$quantity, $product_id]);
            $_SESSION['message'] = "Stock updated successfully!";
        } catch(Exception $e) {
            $_SESSION['error'] = "Error updating stock: " . $e->getMessage();
        }
        header('Location: inventory.php');
        exit();
    }
}

$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);

// Filter & Fetch Logic
$search = $_GET['search'] ?? '';
$cat_filter = $_GET['category'] ?? '';
$stock_status = $_GET['status'] ?? '';

$sql = "SELECT p.*, c.name as category_name FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id WHERE 1=1";
$params = [];

if ($search) { $sql .= " AND (p.product_name LIKE ? OR p.barcode LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($cat_filter) { $sql .= " AND p.category_id = ?"; $params[] = $cat_filter; }
if ($stock_status == 'low') { $sql .= " AND p.quantity <= 5"; }

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Management - Professional POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap');
        
        body { background-color: #f8fafc; font-family: 'Plus Jakarta Sans', sans-serif; margin: 0; overflow-x: hidden; }

        /* GAP-LESS FLEX LAYOUT */
        .app-container { display: flex; width: 100%; }
        .sidebar-column { width: 260px; flex-shrink: 0; height: 100vh; }
        .main-wrapper { flex-grow: 1; min-height: 100vh; display: flex; flex-direction: column; background: #f8fafc; }

        /* NAV AS CATEGORY PAGE (#083072) */
        .top-nav {
            background: #083072;
            padding: 18px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 100;
        }
        .top-nav h5 { color: #fff; font-weight: 700; margin: 0; }

        /* CONTENT STYLES */
        .content-padding { padding: 30px; }
        .card-custom { 
            background: white; border: 1px solid #e2e8f0; border-radius: 12px; 
            overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
        }

        .filter-section {
            background: #fff; padding: 20px; border-radius: 12px; border: 1px solid #e2e8f0; margin-bottom: 25px;
        }

        .search-box { position: relative; }
        .search-box i { position: absolute; left: 15px; top: 12px; color: #94a3b8; }
        .search-box .form-control { padding-left: 40px; border-radius: 8px; border: 1px solid #e2e8f0; }

        /* TABLE */
        .table thead { background: #f1f5f9; }
        .table th { font-size: 0.75rem; text-transform: uppercase; color: #64748b; padding: 15px 20px; border: none; }
        .table td { padding: 15px 20px; vertical-align: middle; border-bottom: 1px solid #f1f5f9; }

        .badge-stock { padding: 6px 12px; border-radius: 8px; font-weight: 700; font-size: 0.75rem; }
        .badge-low { background: #fee2e2; color: #dc2626; }
        .badge-ok { background: #f0fdf4; color: #16a34a; }

        .btn-update { background: #0f172a; color: white; border-radius: 8px; font-weight: 600; padding: 8px 16px; border: none; }
        .btn-update:hover { background: #1e293b; color: white; }
    </style>
</head>
<body>

<div class="app-container">
    <div class="sidebar-column">
        <?php include_once '../includes/sidebar.php'; ?>
    </div>

    <div class="main-wrapper">
        <header class="top-nav">
            <h5>Inventory Control</h5>
            <span class="badge bg-white text-dark p-2 px-3"><?php echo date('d M, Y'); ?></span>
        </header>

        <div class="content-padding">
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                    <i class="fas fa-check-circle me-2"></i> <?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="this.parentElement.remove()" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="this.parentElement.remove()" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <div class="filter-section shadow-sm">
                <form method="GET" class="row g-3">
                    <div class="col-md-4">
                        <div class="search-box">
                            <i class="fas fa-search"></i>
                            <input type="text" name="search" class="form-control" placeholder="Search by name or barcode..." value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <select name="category" class="form-select border-light-gray" style="border-radius:8px;">
                            <option value="">All Categories</option>
                            <?php
                            $cats = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
                            foreach($cats as $c) {
                                $sel = ($cat_filter == $c['id']) ? 'selected' : '';
                                echo "<option value='{$c['id']}' $sel>{$c['name']}</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select" style="border-radius:8px;">
                            <option value="">All Stock Levels</option>
                            <option value="low" <?php echo ($stock_status == 'low') ? 'selected' : ''; ?>>Low Stock (<= 5)</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100" style="border-radius:8px;">Apply Filter</button>
                    </div>
                </form>
            </div>

            <div class="card-custom">
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>Product Details</th>
                                <th>Category</th>
                                <th>Barcode</th>
                                <th>Current Stock</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $p): ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($p['product_name']); ?></div>
                                    <div class="text-muted small">ID: #<?php echo $p['id']; ?></div>
                                </td>
                                <td><span class="text-secondary"><?php echo htmlspecialchars($p['category_name'] ?: 'N/A'); ?></span></td>
                                <td><code class="bg-light px-2 py-1 rounded"><?php echo htmlspecialchars($p['barcode']); ?></code></td>
                                <td>
                                    <?php if ($p['quantity'] <= 5): ?>
                                        <span class="badge-stock badge-low"><i class="fas fa-exclamation-triangle me-1"></i> <?php echo $p['quantity']; ?> (Low)</span>
                                    <?php else: ?>
                                        <span class="badge-stock badge-ok"><i class="fas fa-check-circle me-1"></i> <?php echo $p['quantity']; ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <button class="btn btn-update btn-sm shadow-sm" 
                                            onclick="setProductForUpdate(<?php echo $p['id']; ?>, '<?php echo addslashes($p['product_name']); ?>', <?php echo $p['quantity']; ?>)"
                                            data-bs-toggle="modal" data-bs-target="#updateStockModal">
                                        Update Stock
                                    </button>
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

<div class="modal fade" id="updateStockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius:15px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Update Stock Quantity</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-4">
                    <input type="hidden" name="product_id" id="productIdInput">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Product Name</label>
                        <input type="text" id="productNameDisplay" class="form-control bg-light" readonly>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Current Stock</label>
                            <input type="text" id="currentStockDisplay" class="form-control bg-light" readonly>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold text-primary">New Quantity</label>
                            <input type="number" name="quantity" id="newQuantityInput" class="form-control border-primary" required min="0">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 px-4 pb-4">
                    <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_stock" class="btn btn-primary px-4 shadow-sm">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function setProductForUpdate(productId, productName, currentStock) {
    document.getElementById('productIdInput').value = productId;
    document.getElementById('productNameDisplay').value = productName;
    document.getElementById('currentStockDisplay').value = currentStock;
    document.getElementById('newQuantityInput').value = currentStock;
    setTimeout(() => { document.getElementById('newQuantityInput').focus(); }, 500);
}
</script>

</body>
</html>