<?php
// dashboard.php
require_once 'config.php';

if (!isLoggedIn()) {
    header('Location: index.php');
    exit();
}

// ... (Baki saari PHP Logic wahi purani rehne dein jo aapne pehle likhi thi) ...
$currency_symbol = 'PKR';
try {
    $stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'currency_symbol'");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result && !empty($result['setting_value'])) { $currency_symbol = $result['setting_value']; }
} catch (Exception $e) { $currency_symbol = 'PKR'; }

$today = date('Y-m-d');
$user_id = $_SESSION['user_id'];
$today_sales = 0; $total_products = 0; $low_stock_items = 0; $total_profit = 0; $my_sales = 0;

if (isAdmin()) {
    $stmt = $pdo->prepare("SELECT SUM(grand_total) as today_sales FROM sales WHERE DATE(sale_date) = ?");
    $stmt->execute([$today]); $today_sales = $stmt->fetchColumn() ?: 0;
    $stmt = $pdo->query("SELECT COUNT(*) FROM products");
    $total_products = $stmt->fetchColumn();
    $stmt = $pdo->query("SELECT COUNT(*) FROM products WHERE quantity > 0 AND quantity <= 5");
    $low_stock_items = $stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT SUM((si.price - p.purchase_price) * si.quantity) FROM sale_items si JOIN products p ON si.product_id = p.id JOIN sales s ON si.sale_id = s.id WHERE DATE(s.sale_date) = ?");
    $stmt->execute([$today]); $total_profit = $stmt->fetchColumn() ?: 0;
} elseif (isCashier()) {
    $stmt = $pdo->prepare("SELECT SUM(grand_total) as today_sales FROM sales WHERE DATE(sale_date) = ?");
    $stmt->execute([$today]); $today_sales = $stmt->fetchColumn() ?: 0;
    $stmt = $pdo->prepare("SELECT SUM(grand_total) as my_sales FROM sales WHERE DATE(sale_date) = ? AND user_id = ?");
    $stmt->execute([$today, $user_id]); $my_sales = $stmt->fetchColumn() ?: 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap');
        
        body { 
            background-color: #f8fafc; 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            margin: 0; 
            overflow-x: hidden; 
        }

        /* FLEX CONTAINER TO ELIMINATE GAPS */
        .app-container {
            display: flex;
            width: 100%;
        }

        /* FIXED SIDEBAR WIDTH */
        .sidebar-column {
            width: 260px; /* Fixed width matching sidebar design */
            flex-shrink: 0;
            height: 100vh;
        }

        /* MAIN WRAPPER WITHOUT BOOTSTRAP COLS */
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
            border-bottom: 1px solid rgba(255,255,255,0.05);
        }
        .top-nav h5 { color: #fff; font-weight: 700; margin: 0; }
        .top-nav p { color: #94a3b8 !important; margin: 0; font-size: 0.85rem; }

        /* Statistics Cards */
        .stat-card {
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px;
            padding: 24px; height: 100%; display: flex;
            justify-content: space-between; align-items: center;
            transition: transform 0.2s;
        }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 10px 20px rgba(0,0,0,0.05); }
        .stat-label { color: #64748b; font-size: 0.8rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-value { font-size: 1.6rem; font-weight: 800; color: #0f172a; margin-top: 5px; }
        .icon-box { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; }
        
        .ib-blue { background: #f0f9ff; color: #0ea5e9; }
        .ib-rose { background: #fff1f2; color: #f43f5e; }
        .ib-amber { background: #fffbeb; color: #f59e0b; }
        .ib-emerald { background: #ecfdf5; color: #10b981; }

       .action-card { background: white; border: 1px solid #e2e8f0; border-radius: 12px; padding: 25px; }
        .btn-pro { padding: 12px 24px; border-radius: 12px; font-weight: 100; display: inline-flex; align-items: center; gap: 10px; border: 1px solid #e2e8f0; background: white; color: #475569; text-decoration: none; transition: 0.2s; }
        .btn-pro:hover { background: #f1f5f9; color: #1e293b; border-color: #cbd5e1; }
        .btn-dark-pro { background: #0f172a; color: white; border: none; }
        .btn-dark-pro:hover { background: #1e293b; color: white; }
    </style>
</head>
<body>

    <div class="app-container">
        <div class="sidebar-column">
            <?php include_once 'includes/sidebar.php'; ?>
        </div>

        <div class="main-wrapper">
            <header class="top-nav">
                <div>
                    <h5>Dashboard Overview</h5>
                    <p><?php echo date('l, F j, Y'); ?></p>
                </div>
                <div>
                    <span class="badge bg-primary px-3 py-2" style="background: linear-gradient(135deg, #6366f1, #8b5cf6) !important;">
                        <i class="fas fa-user-shield me-1"></i> <?php echo strtoupper($_SESSION['role']); ?>
                    </span>
                </div>
            </header>

            <div class="p-4">
                <div class="row g-4 mb-4">
                    <div class="col-xl-3 col-md-6">
                        <div class="stat-card">
                            <div>
                                <div class="stat-label">Today's Sales</div>
                                <div class="stat-value"><?php echo $currency_symbol . " " . number_format($today_sales, 2); ?></div>
                                <div class="text-muted small mt-1"><i class="fas fa-arrow-up text-success"></i> Updated Live</div>
                            </div>
                            <div class="icon-box ib-blue"><i class="fas fa-wallet"></i></div>
                        </div>
                    </div>

                    <?php if (isAdmin()): ?>
                    <div class="col-xl-3 col-md-6">
                        <div class="stat-card">
                            <div>
                                <div class="stat-label">Total Products</div>
                                <div class="stat-value"><?php echo $total_products; ?></div>
                                <div class="text-muted small mt-1"><i class="fas fa-box text-blue"></i> In Stock</div>
                            </div>
                            <div class="icon-box ib-emerald"><i class="fas fa-tag"></i></div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6">
                        <div class="stat-card">
                            <div>
                                <div class="stat-label">Low Stock</div>
                                <div class="stat-value <?php echo $low_stock_items > 0 ? 'text-danger' : ''; ?>"><?php echo $low_stock_items; ?></div>
                                <div class="text-muted small mt-1"><i class="fas fa-exclamation-triangle text-warning"></i> Action Required</div>
                            </div>
                            <div class="icon-box ib-amber"><i class="fas fa-boxes"></i></div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6">
                        <div class="stat-card">
                            <div>
                                <div class="stat-label">Net Profit</div>
                                <div class="stat-value text-success"><?php echo $currency_symbol . " " . number_format($total_profit, 2); ?></div>
                                <div class="text-muted small mt-1"><i class="fas fa-chart-line text-success"></i> Today's Gain</div>
                            </div>
                            <div class="icon-box ib-rose"><i class="fas fa-hand-holding-usd"></i></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="action-card">
                    <h6 class="fw-bold mb-4 text-muted" style="font-size: 0.75rem; text-transform: uppercase; letter-spacing: 1px;">Quick Management</h6>
                    <div class="d-flex flex-wrap gap-3">
                        <a href="modules/pos.php" class="btn-pro btn-dark-pro">
                            <i class="fas fa-plus"></i> New Sale
                        </a>
                        <?php if (isAdmin()): ?>
                        <a href="modules/products.php?action=add" class="btn-pro">
                            <i class="fas fa-plus-circle"></i> Add Product
                        </a>
                        <a href="modules/inventory.php" class="btn-pro">
                            <i class="fas fa-clipboard-list"></i> Inventory
                        </a>
                        <a href="modules/reports.php" class="btn-pro">
                            <i class="fas fa-file-chart-column"></i> Daily Report
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div> 
        </div> 
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>