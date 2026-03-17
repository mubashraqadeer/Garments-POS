<?php
// includes/sidebar.php
$current_page = basename($_SERVER['PHP_SELF']);
$is_in_modules = strpos($_SERVER['PHP_SELF'], '/modules/') !== false;

$dashboard_link = $is_in_modules ? '../dashboard.php' : 'dashboard.php';
$logout_link = $is_in_modules ? '../logout.php' : 'logout.php';
$modules_prefix = $is_in_modules ? '' : 'modules/';
?>

<style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700&display=swap');

    .sidebar {
        background: #0f172a;
        height: 100vh; /* Puri screen ki height */
        color: #f8fafc;
        font-family: 'Plus Jakarta Sans', sans-serif;
        border-right: 1px solid rgba(255, 255, 255, 0.05);
        padding: 0 !important; /* Padding handle internally for scroll */
        display: flex;
        flex-direction: column;
        position: fixed; /* Sidebar ko fix kar diya */
        width: inherit; /* Bootstrap col width ko follow karega */
        z-index: 1000;
    }

    /* Logo area fix rahega */
    .sidebar-header {
        padding: 25px 20px 20px;
        flex-shrink: 0;
    }

    .sidebar h4 {
        font-weight: 700;
        letter-spacing: -0.5px;
        color: #fff;
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0;
    }

    .logo-glow {
        color: #fbbf24;
        filter: drop-shadow(0 0 8px rgba(251, 191, 36, 0.5));
    }

    /* Sirf links wala area scroll hoga */
    .sidebar-menu {
        flex-grow: 1;
        overflow-y: auto; /* Scroll enabled */
        padding: 10px 15px;
        scrollbar-width: thin; /* Firefox */
        scrollbar-color: rgba(255,255,255,0.1) transparent;
    }

    /* Custom Scrollbar for Chrome/Safari */
    .sidebar-menu::-webkit-scrollbar {
        width: 5px;
    }
    .sidebar-menu::-webkit-scrollbar-thumb {
        background: rgba(255,255,255,0.1);
        border-radius: 10px;
    }

    .sidebar a {
        color: #94a3b8;
        text-decoration: none;
        padding: 12px 18px;
        display: flex;
        align-items: center;
        border-radius: 12px;
        margin-bottom: 6px;
        transition: all 0.3s ease;
        font-size: 0.95rem;
        font-weight: 500;
    }

    .sidebar a i {
        width: 25px;
        font-size: 1.1rem;
        margin-right: 12px;
    }

    /* Colorful Icons */
    .fa-tachometer-alt { color: #38bdf8; }
    .fa-list           { color: #fb7185; }
    .fa-shopping-basket { color: #4ade80; }
    .fa-boxes          { color: #818cf8; }
    .fa-truck          { color: #fbbf24; }
    .fa-barcode        { color: #f472b6; }
    .fa-cash-register  { color: #2dd4bf; }
    .fa-exchange-alt   { color: #f87171; }
    .fa-chart-bar      { color: #a78bfa; }
    .fa-cog            { color: #94a3b8; }
    .fa-sign-out-alt   { color: #ef4444; }

    .sidebar a:hover {
        background: rgba(255, 255, 255, 0.05);
        color: #fff;
        transform: translateX(5px);
    }

    .sidebar a.active {
        background: rgba(255, 255, 255, 0.1);
        color: #fff;
        font-weight: 600;
        box-shadow: inset 4px 0 0 #fbbf24;
    }

    /* Bottom Section fix rahega */
    .sidebar-footer {
        padding: 20px;
        flex-shrink: 0;
        border-top: 1px solid rgba(255, 255, 255, 0.05);
    }

    .user-card {
        background: rgba(30, 41, 59, 0.5);
        border-radius: 16px;
        padding: 12px;
    }

    .badge-role {
        padding: 5px 10px;
        border-radius: 8px;
        font-weight: 600;
        background: linear-gradient(135deg, #6366f1, #8b5cf6) !important;
        font-size: 0.75rem;
    }
</style>

<div class="col-md-2 sidebar d-flex flex-column">
    <div class="sidebar-header">
        <h4><i class="fas fa-shirt logo-glow"></i> Garments POS</h4>
    </div>
    
    <div class="sidebar-menu">
        <a href="<?php echo $dashboard_link; ?>" class="<?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-tachometer-alt"></i> Dashboard
        </a>
        
        <?php if (isAdmin()): ?>
        <a href="<?php echo $modules_prefix; ?>categories.php" class="<?php echo $current_page == 'categories.php' ? 'active' : ''; ?>">
            <i class="fas fa-list"></i> Categories
        </a>
        <a href="<?php echo $modules_prefix; ?>products.php" class="<?php echo $current_page == 'products.php' ? 'active' : ''; ?>">
            <i class="fas fa-shopping-basket"></i> Products
        </a>
        <a href="<?php echo $modules_prefix; ?>inventory.php" class="<?php echo $current_page == 'inventory.php' ? 'active' : ''; ?>">
            <i class="fas fa-boxes"></i> Inventory
        </a>
        <a href="<?php echo $modules_prefix; ?>suppliers.php" class="<?php echo $current_page == 'suppliers.php' ? 'active' : ''; ?>">
            <i class="fas fa-truck"></i> Suppliers
        </a>
        <a href="<?php echo $modules_prefix; ?>label.php" class="<?php echo $current_page == 'label.php' ? 'active' : ''; ?>">
            <i class="fas fa-barcode"></i> Label Generation
        </a>
        <?php endif; ?>
        
        <?php if (isAdmin() || isCashier()): ?>
        <a href="<?php echo $modules_prefix; ?>pos.php" class="<?php echo $current_page == 'pos.php' ? 'active' : ''; ?>">
            <i class="fas fa-cash-register"></i> POS / New Sale
        </a>
        <?php endif; ?>
        
        <?php if (isAdmin()): ?>
        <a href="<?php echo $modules_prefix; ?>returns.php" class="<?php echo $current_page == 'returns.php' ? 'active' : ''; ?>">
            <i class="fas fa-exchange-alt"></i> Returns & Refunds
        </a>
        <a href="<?php echo $modules_prefix; ?>reports.php" class="<?php echo $current_page == 'reports.php' ? 'active' : ''; ?>">
            <i class="fas fa-chart-bar"></i> Reports
        </a>
        <a href="<?php echo $modules_prefix; ?>settings.php" class="<?php echo $current_page == 'settings.php' ? 'active' : ''; ?>">
            <i class="fas fa-cog"></i> Settings
        </a>
        <?php endif; ?>
        
        <a href="<?php echo $logout_link; ?>" class="text-danger mt-2">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>

    <div class="sidebar-footer">
        <div class="user-card text-center">
            <span class="badge bg-primary badge-role">
                <?php echo ucfirst($_SESSION['role']); ?>
            </span>
        </div>
    </div>
</div>