<?php
require_once '../config.php';

if (!isLoggedIn() || (!isAdmin() && !isManager())) {
    header('Location: ../index.php');
    exit();
}

$currency_symbol = $settings['currency_symbol'] ?? 'PKR';
$currency_position = $settings['currency_position'] ?? 'before';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$report_type = $_GET['report_type'] ?? 'daily_sales';
$category_id = $_GET['category_id'] ?? 'all';

$report_data = [];
$summary_data = [];

$categories = [];
$cat_stmt = $pdo->prepare("SELECT id, name FROM categories ORDER BY name");
$cat_stmt->execute();
$categories = $cat_stmt->fetchAll();

$sale_items_exists = $pdo->query("SHOW TABLES LIKE 'sale_items'")->rowCount() > 0;

if ($sale_items_exists) {
    if ($report_type == 'daily_sales') {
        $stmt = $pdo->prepare("SELECT DATE(sale_date) as report_date, COUNT(*) as total_orders, SUM(grand_total) as revenue FROM sales WHERE DATE(sale_date) BETWEEN ? AND ? GROUP BY DATE(sale_date) ORDER BY report_date DESC");
        $stmt->execute([$start_date, $end_date]);
        $report_data = $stmt->fetchAll();
        
        $sum_stmt = $pdo->prepare("SELECT COUNT(*) as total_sales, SUM(grand_total) as total_revenue FROM sales WHERE DATE(sale_date) BETWEEN ? AND ?");
        $sum_stmt->execute([$start_date, $end_date]);
        $summary_data = $sum_stmt->fetch();
    } 
    elseif ($report_type == 'monthly_sales') {
        $stmt = $pdo->prepare("SELECT DATE_FORMAT(sale_date, '%Y-%m') as report_date, COUNT(*) as total_orders, SUM(grand_total) as revenue FROM sales GROUP BY DATE_FORMAT(sale_date, '%Y-%m') ORDER BY report_date DESC");
        $stmt->execute();
        $report_data = $stmt->fetchAll();
    } 
    elseif ($report_type == 'category_sales') {
        $sql = "SELECT c.name as category_name, SUM(si.quantity) as qty_sold, SUM(si.price * si.quantity) as total_amount FROM sale_items si JOIN products p ON si.product_id = p.id JOIN categories c ON p.category_id = c.id JOIN sales s ON si.sale_id = s.id WHERE DATE(s.sale_date) BETWEEN ? AND ?";
        if ($category_id != 'all') { $sql .= " AND c.id = ?"; }
        $sql .= " GROUP BY c.id ORDER BY total_amount DESC";
        $stmt = $pdo->prepare($sql);
        $params = [$start_date, $end_date];
        if ($category_id != 'all') { $params[] = $category_id; }
        $stmt->execute($params);
        $report_data = $stmt->fetchAll();
    } 
    elseif ($report_type == 'profit_loss') {
        $stmt = $pdo->prepare("SELECT s.invoice_no, s.sale_date, s.grand_total, (SELECT SUM(si.quantity * p.purchase_price) FROM sale_items si JOIN products p ON si.product_id = p.id WHERE si.sale_id = s.id) as total_cost FROM sales s WHERE DATE(s.sale_date) BETWEEN ? AND ? ORDER BY s.sale_date DESC");
        $stmt->execute([$start_date, $end_date]);
        $report_data = $stmt->fetchAll();
    }
}

function formatCurrency($amount) {
    global $currency_symbol, $currency_position;
    $fmt = number_format($amount, 2);
    return ($currency_position == 'before') ? $currency_symbol . ' ' . $fmt : $fmt . ' ' . $currency_symbol;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Professional POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap');
        body { background-color: #f8fafc; font-family: 'Plus Jakarta Sans', sans-serif; margin: 0; }
        .app-container { display: flex; min-height: 100vh; }
        .sidebar-column { width: 260px; flex-shrink: 0; }
        .main-wrapper { flex-grow: 1; background: #f8fafc; display: flex; flex-direction: column; }
        .top-nav { background: #083072; padding: 18px 30px; display: flex; justify-content: space-between; align-items: center; }
        .top-nav h5 { color: #fff; font-weight: 700; margin: 0; }
        .content-padding { padding: 30px; }
        .card-custom { background: white; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); margin-bottom: 25px; overflow: hidden; }
        .filter-section { background: white; padding: 25px; border-radius: 12px; border: 1px solid #e2e8f0; margin-bottom: 25px; }
        
        /* ADJUSTED COMPACT STAT CARDS */
        .stat-card { padding: 12px 20px; border-radius: 10px; border-left: 4px solid #083072; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.05); height: 100%; }
        .stat-label { font-size: 0.7rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 2px; }
        .stat-value { font-size: 1.1rem; font-weight: 700; color: #0f172a; }

        .table thead { background: #f1f5f9; }
        .table th { font-size: 0.75rem; text-transform: uppercase; color: #64748b; padding: 15px 20px; border: none; }
        .table td { padding: 15px 20px; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; }
        .btn-primary-dark { background: #083072; color: white; border-radius: 8px; font-weight: 600; border: none; padding: 10px 20px; }
        .btn-primary-dark:hover { background: #062456; color: white; }
        
        .no-print-btns .btn { font-size: 0.85rem; font-weight: 600; padding: 8px 16px; border-radius: 8px; }

        @media print { .sidebar-column, .top-nav, .filter-section, .no-print-btns { display: none !important; } .main-wrapper { width: 100%; } .content-padding { padding: 0; } }
    </style>
</head>
<body>

<div class="app-container">
    <div class="sidebar-column"> <?php include_once '../includes/sidebar.php'; ?> </div>
    <div class="main-wrapper">
        <header class="top-nav">
            <h5>Sales Reports</h5>
            <span class="badge bg-white text-dark py-2 px-3"><?php echo date('d M, Y'); ?></span>
        </header>

        <div class="content-padding">
            <div class="filter-section shadow-sm">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Report Type</label>
                        <select name="report_type" class="form-select">
                            <option value="daily_sales" <?php echo $report_type == 'daily_sales' ? 'selected' : ''; ?>>Daily Sales</option>
                            <option value="monthly_sales" <?php echo $report_type == 'monthly_sales' ? 'selected' : ''; ?>>Monthly Sales</option>
                            <option value="category_sales" <?php echo $report_type == 'category_sales' ? 'selected' : ''; ?>>Category Wise</option>
                            <option value="profit_loss" <?php echo $report_type == 'profit_loss' ? 'selected' : ''; ?>>Profit & Loss</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">From</label>
                        <input type="date" name="start_date" class="form-control" value="<?php echo $start_date; ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">To</label>
                        <input type="date" name="end_date" class="form-control" value="<?php echo $end_date; ?>">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary-dark w-100"><i class="fas fa-sync-alt me-2"></i>Generate</button>
                    </div>
                </form>
            </div>

          

            <?php if (($report_type == 'daily_sales' || $report_type == 'monthly_sales') && !empty($summary_data)): ?>
            <div class="row g-3 mb-4 justify-content-start">
                <div class="col-md-3 col-sm-6">
                    <div class="stat-card">
                        <div class="stat-label">Total Revenue</div>
                        <div class="stat-value text-success"><?php echo formatCurrency($summary_data['total_revenue'] ?? 0); ?></div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="stat-card" style="border-left-color: #3b82f6;">
                        <div class="stat-label">Total Orders</div>
                        <div class="stat-value"><?php echo $summary_data['total_sales'] ?? 0; ?></div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="card-custom shadow-sm">
                <div class="table-responsive">
                    <table class="table mb-0" id="reportTable">
                        <thead>
                            <?php if($report_type == 'daily_sales' || $report_type == 'monthly_sales'): ?>
                                <tr><th><?php echo ($report_type == 'monthly_sales') ? 'Month' : 'Date'; ?></th><th class="text-center">Orders</th><th class="text-end">Revenue</th></tr>
                            <?php elseif($report_type == 'category_sales'): ?>
                                <tr><th>Category</th><th class="text-center">Qty Sold</th><th class="text-end">Amount</th></tr>
                            <?php elseif($report_type == 'profit_loss'): ?>
                                <tr><th>Invoice</th><th>Date</th><th class="text-end">Revenue</th><th class="text-end">Cost</th><th class="text-end">Profit</th></tr>
                            <?php endif; ?>
                        </thead>
                        <tbody>
                            <?php if(empty($report_data)): ?>
                                <tr><td colspan="5" class="text-center py-5 text-muted">No records found for this selection.</td></tr>
                            <?php else: ?>
                                <?php foreach($report_data as $row): ?>
                                    <?php if($report_type == 'daily_sales' || $report_type == 'monthly_sales'): ?>
                                        <tr>
                                            <td><span class="fw-bold"><?php echo ($report_type == 'monthly_sales') ? date('F Y', strtotime($row['report_date'].'-01')) : date('d M, Y', strtotime($row['report_date'])); ?></span></td>
                                            <td class="text-center"><?php echo $row['total_orders']; ?></td>
                                            <td class="text-end fw-bold text-success"><?php echo formatCurrency($row['revenue']); ?></td>
                                        </tr>
                                    <?php elseif($report_type == 'category_sales'): ?>
                                        <tr><td class="fw-bold"><?php echo $row['category_name']; ?></td><td class="text-center"><?php echo $row['qty_sold']; ?></td><td class="text-end fw-bold text-primary"><?php echo formatCurrency($row['total_amount']); ?></td></tr>
                                    <?php elseif($report_type == 'profit_loss'): ?>
                                        <?php $profit = $row['grand_total'] - $row['total_cost']; ?>
                                        <tr><td class="fw-bold"><?php echo $row['invoice_no']; ?></td><td><?php echo date('d M, Y', strtotime($row['sale_date'])); ?></td><td class="text-end"><?php echo formatCurrency($row['grand_total']); ?></td><td class="text-end"><?php echo formatCurrency($row['total_cost']); ?></td><td class="text-end fw-bold <?php echo $profit >= 0 ? 'text-success' : 'text-danger'; ?>"><?php echo formatCurrency($profit); ?></td></tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.17.0/xlsx.full.min.js"></script>
<script>
    function exportToExcel() {
        var table = document.getElementById("reportTable");
        var ws = XLSX.utils.table_to_sheet(table);
        var wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, "Report");
        XLSX.writeFile(wb, "Report_<?php echo date('Y-m-d'); ?>.xlsx");
    }
</script>
</body>
</html>