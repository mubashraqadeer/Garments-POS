<?php
require_once '../config.php';

if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../index.php');
    exit();
}

// Initialize variables
$message = '';
$error = '';
$current_tab = $_GET['tab'] ?? 'general';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        switch ($current_tab) {
            case 'general':
                // Update general settings
                $tax_rate = floatval($_POST['tax_rate'] ?? 0);
                $currency_symbol = $_POST['currency_symbol'] ?? '$';
                $site_name = $_POST['site_name'] ?? 'POS System';
                
                // Validate
                if ($tax_rate < 0 || $tax_rate > 100) {
                    throw new Exception("Tax rate must be between 0 and 100");
                }
                
                // Update settings in database
                $stmt = $pdo->prepare("
                    INSERT INTO settings (setting_key, setting_value) 
                    VALUES 
                    ('tax_rate', :tax_rate),
                    ('currency_symbol', :currency_symbol),
                    ('site_name', :site_name)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
                $stmt->execute([
                    ':tax_rate' => $tax_rate,
                    ':currency_symbol' => $currency_symbol,
                    ':site_name' => $site_name
                ]);
                
                $message = "General settings updated successfully";
                break;
                
            case 'invoice':
                // Update invoice settings
                $invoice_prefix = $_POST['invoice_prefix'] ?? 'INV';
                $invoice_logo = $_FILES['invoice_logo'] ?? null;
                $company_name = $_POST['company_name'] ?? '';
                $company_address = $_POST['company_address'] ?? '';
                $company_phone = $_POST['company_phone'] ?? '';
                $company_email = $_POST['company_email'] ?? '';
                
                $invoice_logo_path = null;
                
                // Handle logo upload
                if ($invoice_logo && $invoice_logo['error'] == UPLOAD_ERR_OK) {
                    $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
                    $max_size = 2 * 1024 * 1024; // 2MB
                    
                    if (!in_array($invoice_logo['type'], $allowed_types)) {
                        throw new Exception("Invalid image type. Only JPG, PNG and GIF are allowed");
                    }
                    
                    if ($invoice_logo['size'] > $max_size) {
                        throw new Exception("Image size too large. Maximum 2MB allowed");
                    }
                    
                    $ext = pathinfo($invoice_logo['name'], PATHINFO_EXTENSION);
                    $filename = 'invoice_logo_' . time() . '.' . $ext;
                    $upload_path = '../uploads/' . $filename;
                    
                    if (move_uploaded_file($invoice_logo['tmp_name'], $upload_path)) {
                        $invoice_logo_path = 'uploads/' . $filename;
                    }
                }
                
                // Update settings
                $stmt = $pdo->prepare("
                    INSERT INTO settings (setting_key, setting_value) 
                    VALUES 
                    ('invoice_prefix', :invoice_prefix),
                    ('company_name', :company_name),
                    ('company_address', :company_address),
                    ('company_phone', :company_phone),
                    ('company_email', :company_email)
                    " . ($invoice_logo_path ? ", ('invoice_logo', :invoice_logo)" : "") . "
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
                
                $params = [
                    ':invoice_prefix' => $invoice_prefix,
                    ':company_name' => $company_name,
                    ':company_address' => $company_address,
                    ':company_phone' => $company_phone,
                    ':company_email' => $company_email
                ];
                
                if ($invoice_logo_path) {
                    $params[':invoice_logo'] = $invoice_logo_path;
                }
                
                $stmt->execute($params);
                $message = "Invoice settings updated successfully";
                break;
                
            case 'barcode':
                // Update barcode settings
                $barcode_type = $_POST['barcode_type'] ?? 'Code128';
                $barcode_width = intval($_POST['barcode_width'] ?? 2);
                $barcode_height = intval($_POST['barcode_height'] ?? 50);
                $show_barcode_text = isset($_POST['show_barcode_text']) ? 1 : 0;
                
                // Validate
                if (!in_array($barcode_type, ['Code128', 'EAN13'])) {
                    throw new Exception("Invalid barcode type");
                }
                
                if ($barcode_width < 1 || $barcode_width > 5) {
                    throw new Exception("Barcode width must be between 1 and 5");
                }
                
                if ($barcode_height < 20 || $barcode_height > 200) {
                    throw new Exception("Barcode height must be between 20 and 200");
                }
                
                // Update settings
                $stmt = $pdo->prepare("
                    INSERT INTO settings (setting_key, setting_value) 
                    VALUES 
                    ('barcode_type', :barcode_type),
                    ('barcode_width', :barcode_width),
                    ('barcode_height', :barcode_height),
                    ('show_barcode_text', :show_barcode_text)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
                $stmt->execute([
                    ':barcode_type' => $barcode_type,
                    ':barcode_width' => $barcode_width,
                    ':barcode_height' => $barcode_height,
                    ':show_barcode_text' => $show_barcode_text
                ]);
                
                $message = "Barcode settings updated successfully";
                break;
                
            case 'users':
                // Handle user management actions
                $action = $_POST['action'] ?? '';
                
                if ($action == 'add_user') {
                    // Add new user
                    $username = $_POST['username'] ?? '';
                    $password = $_POST['password'] ?? '';
                    $role = $_POST['role'] ?? 'cashier';
                   
                    // Validate
                    if (empty($username) || empty($password)) {
                        throw new Exception("Username and password are required");
                    }
                    
                    if (strlen($password) < 6) {
                        throw new Exception("Password must be at least 6 characters long");
                    }
                    
                    // Check if username exists
                    $check_stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                    $check_stmt->execute([$username]);
                    
                    if ($check_stmt->rowCount() > 0) {
                        throw new Exception("Username already exists");
                    }
                    
                    // Insert new user
                    $hash_password = password_hash($password, PASSWORD_DEFAULT);
                    $insert_stmt = $pdo->prepare("
                        INSERT INTO users (username, password, role) 
                        VALUES (?, ?, ?)
                    ");
                    $insert_stmt->execute([$username, $hash_password, $role]);
                    
                    $message = "User added successfully";
                }
                elseif ($action == 'update_user') {
                    // Update user
                    $user_id = intval($_POST['user_id'] ?? 0);
                    $role = $_POST['role'] ?? 'cashier';
                    
                    $update_stmt = $pdo->prepare("
                        UPDATE users 
                        SET role = ? 
                        WHERE id = ?
                    ");
                    $update_stmt->execute([$role, $user_id]);
                    
                    $message = "User updated successfully";
                }
                elseif ($action == 'reset_password') {
                    // Reset user password
                    $user_id = intval($_POST['user_id'] ?? 0);
                    $new_password = $_POST['new_password'] ?? '';
                    $confirm_password = $_POST['confirm_password'] ?? '';
                    
                    if (empty($new_password)) {
                        throw new Exception("New password is required");
                    }
                    
                    if ($new_password !== $confirm_password) {
                        throw new Exception("Passwords do not match");
                    }
                    
                    if (strlen($new_password) < 6) {
                        throw new Exception("Password must be at least 6 characters long");
                    }
                    
                    $hash_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $update_stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $update_stmt->execute([$hash_password, $user_id]);
                    
                    $message = "Password reset successfully";
                }
                elseif ($action == 'delete_user') {
                    // Delete user
                    $user_id = intval($_POST['user_id'] ?? 0);
                    
                    // Don't allow admin to delete themselves
                    if ($user_id == $_SESSION['user_id']) {
                        throw new Exception("You cannot delete your own account");
                    }
                    
                    // Don't allow to delete the last admin
                    $admin_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
                    $is_admin = $pdo->query("SELECT role FROM users WHERE id = $user_id")->fetchColumn();
                    
                    if ($is_admin == 'admin' && $admin_count <= 1) {
                        throw new Exception("Cannot delete the last administrator");
                    }
                    
                    $delete_stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                    $delete_stmt->execute([$user_id]);
                    
                    $message = "User deleted successfully";
                }
                break;
                
            case 'backup':
                // Handle backup/restore
                $backup_action = $_POST['backup_action'] ?? '';
                
                if ($backup_action == 'create_backup') {
                    // Create database backup
                    $backup_name = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
                    $backup_path = '../backups/' . $backup_name;
                    
                    // Get all tables
                    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                    
                    $backup_content = "-- Database Backup\n";
                    $backup_content .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
                    $backup_content .= "-- Database: " . DB_NAME . "\n\n";
                    
                    foreach ($tables as $table) {
                        // Drop table if exists
                        $backup_content .= "DROP TABLE IF EXISTS `$table`;\n";
                        
                        // Create table structure
                        $create_table = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
                        $backup_content .= $create_table['Create Table'] . ";\n\n";
                        
                        // Get table data
                        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
                        
                        if (count($rows) > 0) {
                            $columns = array_keys($rows[0]);
                            $column_names = '`' . implode('`, `', $columns) . '`';
                            
                            $backup_content .= "INSERT INTO `$table` ($column_names) VALUES\n";
                            
                            $row_values = [];
                            foreach ($rows as $row) {
                                $values = array_map(function($value) use ($pdo) {
                                    if ($value === null) return 'NULL';
                                    return $pdo->quote($value);
                                }, $row);
                                
                                $row_values[] = '(' . implode(', ', $values) . ')';
                            }
                            
                            $backup_content .= implode(",\n", $row_values) . ";\n\n";
                        }
                    }
                    
                    // Save to file
                    if (file_put_contents($backup_path, $backup_content)) {
                        $message = "Backup created successfully: $backup_name";
                    } else {
                        throw new Exception("Failed to create backup file");
                    }
                }
                elseif ($backup_action == 'restore_backup' && isset($_FILES['backup_file'])) {
                    // Restore from backup
                    $backup_file = $_FILES['backup_file'];
                    
                    if ($backup_file['error'] != UPLOAD_ERR_OK) {
                        throw new Exception("Error uploading backup file");
                    }
                    
                    if ($backup_file['type'] != 'application/sql' && 
                        pathinfo($backup_file['name'], PATHINFO_EXTENSION) != 'sql') {
                        throw new Exception("Invalid file type. Only SQL files are allowed");
                    }
                    
                    $backup_content = file_get_contents($backup_file['tmp_name']);
                    
                    // Disable foreign key checks temporarily
                    $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
                    
                    // Split SQL commands
                    $commands = explode(';', $backup_content);
                    
                    foreach ($commands as $command) {
                        $command = trim($command);
                        if (!empty($command)) {
                            $pdo->exec($command);
                        }
                    }
                    
                    // Re-enable foreign key checks
                    $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
                    
                    $message = "Database restored successfully";
                }
                elseif ($backup_action == 'delete_backup') {
                    // Delete backup file
                    $filename = $_POST['filename'] ?? '';
                    
                    if (empty($filename)) {
                        throw new Exception("No filename specified");
                    }
                    
                    // Security check - only allow .sql files
                    if (pathinfo($filename, PATHINFO_EXTENSION) != 'sql') {
                        throw new Exception("Invalid file type");
                    }
                    
                    $backup_path = '../backups/' . $filename;
                    
                    if (!file_exists($backup_path)) {
                        throw new Exception("Backup file not found");
                    }
                    
                    if (unlink($backup_path)) {
                        $message = "Backup deleted successfully: $filename";
                    } else {
                        throw new Exception("Failed to delete backup file");
                    }
                }
                break;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Fetch current settings
$settings = [];
$settings_stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
$settings_data = $settings_stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($settings_data as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Fetch users for user management
$users = [];
$users_stmt = $pdo->query("SELECT id, username, role FROM users ORDER BY id");
$users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch available backups
$backups = [];
$backup_dir = '../backups/';
if (is_dir($backup_dir)) {
    $backup_files = scandir($backup_dir);
    foreach ($backup_files as $file) {
        if (pathinfo($file, PATHINFO_EXTENSION) == 'sql') {
            $file_path = $backup_dir . $file;
            $backups[] = [
                'name' => $file,
                'size' => filesize($file_path),
                'modified' => filemtime($file_path)
            ];
        }
    }
    // Sort by modification time (newest first)
    usort($backups, function($a, $b) {
        return $b['modified'] - $a['modified'];
    });
}

// Clear messages from session
unset($_SESSION['message'], $_SESSION['error']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - <?php echo SITE_NAME; ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    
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
        }
        
        .sidebar-column {
            width: 260px;
            flex-shrink: 0;
            height: 100vh;
        }
        
        .main-wrapper {
            flex-grow: 1;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background: #f8fafc;
        }

        /* NAV AS CATEGORY PAGE (#083072) */
        .top-nav {
            background: #083072;
            padding: 18px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 100;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .top-nav h5 {
            color: #fff;
            font-weight: 700;
            margin: 0;
            font-size: 1.25rem;
        }
        
        .top-nav .date-badge {
            background: rgba(255,255,255,0.1);
            color: white;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9rem;
        }

        /* CONTENT STYLES */
        .content-padding {
            padding: 30px;
        }
        
        .settings-card {
            background: white;
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
            border: 1px solid #e2e8f0;
        }
        
        .nav-tabs {
            border-bottom: 1px solid #e2e8f0;
        }
        
        .nav-tabs .nav-link {
            font-weight: 600;
            color: #64748b;
            border: none;
            padding: 12px 24px;
            margin-right: 5px;
            border-radius: 8px 8px 0 0;
            font-size: 0.9rem;
            transition: all 0.3s;
        }
        
        .nav-tabs .nav-link:hover {
            color: #083072;
            background: #f1f5f9;
        }
        
        .nav-tabs .nav-link.active {
            font-weight: 700;
            color: #083072;
            border-bottom: 3px solid #083072;
            background-color: white;
        }
        
        .form-label {
            font-weight: 600;
            color: #1e293b;
            font-size: 0.9rem;
            margin-bottom: 8px;
        }
        
        .settings-section {
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 25px;
            margin-bottom: 25px;
        }
        
        .settings-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }
        
        .preview-box {
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 8px;
            padding: 25px;
            min-height: 150px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .backup-item {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
            transition: all 0.3s;
        }
        
        .backup-item:hover {
            background: #f1f5f9;
            border-color: #083072;
        }
        
        .role-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 700;
        }
        
        .role-admin {
            background-color: #dc3545;
            color: white;
        }
        
        .role-manager {
            background-color: #ffc107;
            color: #212529;
        }
        
        .role-cashier {
            background-color: #17a2b8;
            color: white;
        }
        
        .section-title {
            color: #083072;
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .btn-primary {
            background-color: #083072;
            border-color: #083072;
            padding: 10px 24px;
            font-weight: 600;
            border-radius: 8px;
        }
        
        .btn-primary:hover {
            background-color: #06275a;
            border-color: #06275a;
        }
        
        .btn-outline-primary {
            border-color: #083072;
            color: #083072;
        }
        
        .btn-outline-primary:hover {
            background-color: #083072;
            border-color: #083072;
        }
        
        .table th {
            background: #f1f5f9;
            color: #64748b;
            font-weight: 600;
            font-size: 0.8rem;
            text-transform: uppercase;
            border: none;
            padding: 15px;
        }
        
        .table td {
            padding: 15px;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
        }
        
        .table-hover tbody tr:hover {
            background-color: #f8fafc;
        }
        
        .alert {
            border-radius: 8px;
            border: none;
            padding: 15px 20px;
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Sidebar -->
        <div class="sidebar-column">
            <?php include '../includes/sidebar.php'; ?>
        </div>
        
        <!-- Main Content -->
        <div class="main-wrapper">
            <!-- Top Navigation Bar -->
             <header class="top-nav">
            <h5>System Settings</h5>
            <span class="badge bg-white text-dark py-2 px-3"><?php echo date('d M, Y'); ?></span>
        </header>
            
            <!-- Content Area -->
            <div class="content-padding">
                <!-- Messages -->
                <?php if ($message): ?>
                    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" onclick="this.parentElement.remove()"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" onclick="this.parentElement.remove()"></button>
                    </div>
                <?php endif; ?>
                
                <!-- Settings Card -->
                <div class="settings-card">
                    <!-- Settings Tabs -->
                    <ul class="nav nav-tabs mb-4" id="settingsTabs">
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_tab == 'general' ? 'active' : ''; ?>" 
                               href="?tab=general">
                                <i class="fas fa-sliders-h me-2"></i> General
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_tab == 'invoice' ? 'active' : ''; ?>" 
                               href="?tab=invoice">
                                <i class="fas fa-receipt me-2"></i> Invoice
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_tab == 'barcode' ? 'active' : ''; ?>" 
                               href="?tab=barcode">
                                <i class="fas fa-barcode me-2"></i> Barcode
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_tab == 'users' ? 'active' : ''; ?>" 
                               href="?tab=users">
                                <i class="fas fa-users me-2"></i> User Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_tab == 'backup' ? 'active' : ''; ?>" 
                               href="?tab=backup">
                                <i class="fas fa-database me-2"></i> Backup & Restore
                            </a>
                        </li>
                    </ul>
                    
                    <!-- Tab Content -->
                    <div class="tab-content mt-3">
                        <!-- General Settings Tab -->
                        <?php if ($current_tab == 'general'): ?>
                        <form method="POST" enctype="multipart/form-data">
                            <div class="settings-section">
                                <h5 class="section-title"><i class="fas fa-calculator"></i> Tax Settings</h5>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Tax Rate (%)</label>
                                            <input type="number" class="form-control" name="tax_rate" 
                                                   value="<?php echo htmlspecialchars($settings['tax_rate'] ?? '16'); ?>" 
                                                   min="0" max="100" step="0.01" required>
                                            <div class="form-text small text-muted">Sales tax percentage applied to all sales</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Currency Symbol</label>
                                            <input type="text" class="form-control" name="currency_symbol" 
                                                   value="<?php echo htmlspecialchars($settings['currency_symbol'] ?? 'PKR'); ?>" 
                                                   maxlength="5" required>
                                            <div class="form-text small text-muted">Currency symbol for prices (e.g., $, €, ₹, PKR)</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="settings-section">
                                <h5 class="section-title"><i class="fas fa-globe"></i> Site Settings</h5>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="mb-3">
                                            <label class="form-label">Site Name</label>
                                            <input type="text" class="form-control" name="site_name" 
                                                   value="<?php echo htmlspecialchars($settings['site_name'] ?? SITE_NAME); ?>" 
                                                   required>
                                            <div class="form-text small text-muted">Display name for your POS system</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="text-end pt-3">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i> Save General Settings
                                </button>
                            </div>
                        </form>
                        <?php endif; ?>
                        
                        <!-- Invoice Settings Tab -->
                        <?php if ($current_tab == 'invoice'): ?>
                        <form method="POST" enctype="multipart/form-data">
                            <div class="settings-section">
                                <h5 class="section-title"><i class="fas fa-receipt"></i> Invoice Format</h5>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Invoice Prefix</label>
                                            <input type="text" class="form-control" name="invoice_prefix" 
                                                   value="<?php echo htmlspecialchars($settings['invoice_prefix'] ?? 'INV'); ?>" 
                                                   required>
                                            <div class="form-text small text-muted">Prefix for invoice numbers (e.g., INV-001)</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Invoice Logo</label>
                                            <input type="file" class="form-control" name="invoice_logo" 
                                                   accept="image/*">
                                            <div class="form-text small text-muted">Logo to display on invoices (Max 2MB)</div>
                                            <?php if (isset($settings['invoice_logo'])): ?>
                                            <div class="mt-2">
                                                <small class="text-muted">Current Logo: </small>
                                                <a href="../<?php echo htmlspecialchars($settings['invoice_logo']); ?>" target="_blank" class="text-primary">
                                                    View Logo
                                                </a>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="settings-section">
                                <h5 class="section-title"><i class="fas fa-building"></i> Company Information</h5>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="mb-3">
                                            <label class="form-label">Company Name</label>
                                            <input type="text" class="form-control" name="company_name" 
                                                   value="<?php echo htmlspecialchars($settings['company_name'] ?? ''); ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="mb-3">
                                            <label class="form-label">Company Address</label>
                                            <textarea class="form-control" name="company_address" rows="3"><?php echo htmlspecialchars($settings['company_address'] ?? ''); ?></textarea>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Company Phone</label>
                                            <input type="text" class="form-control" name="company_phone" 
                                                   value="<?php echo htmlspecialchars($settings['company_phone'] ?? ''); ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Company Email</label>
                                            <input type="email" class="form-control" name="company_email" 
                                                   value="<?php echo htmlspecialchars($settings['company_email'] ?? ''); ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="text-end pt-3">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i> Save Invoice Settings
                                </button>
                            </div>
                        </form>
                        <?php endif; ?>
                        
                        <!-- Barcode Settings Tab -->
                        <?php if ($current_tab == 'barcode'): ?>
                        <form method="POST">
                            <div class="settings-section">
                                <h5 class="section-title"><i class="fas fa-barcode"></i> Barcode Configuration</h5>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Barcode Type</label>
                                            <select class="form-select" name="barcode_type" required>
                                                <option value="Code128" <?php echo ($settings['barcode_type'] ?? 'Code128') == 'Code128' ? 'selected' : ''; ?>>Code 128</option>
                                                <option value="EAN13" <?php echo ($settings['barcode_type'] ?? 'Code128') == 'EAN13' ? 'selected' : ''; ?>>EAN-13</option>
                                            </select>
                                            <div class="form-text small text-muted">Select the barcode symbology</div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-3">
                                            <label class="form-label">Width (mm)</label>
                                            <input type="number" class="form-control" name="barcode_width" 
                                                   value="<?php echo htmlspecialchars($settings['barcode_width'] ?? '2'); ?>" 
                                                   min="1" max="5" required>
                                            <div class="form-text small text-muted">Barcode bar width</div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-3">
                                            <label class="form-label">Height (px)</label>
                                            <input type="number" class="form-control" name="barcode_height" 
                                                   value="<?php echo htmlspecialchars($settings['barcode_height'] ?? '50'); ?>" 
                                                   min="20" max="200" required>
                                            <div class="form-text small text-muted">Barcode height in pixels</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" name="show_barcode_text" 
                                                   id="show_barcode_text" value="1" 
                                                   <?php echo isset($settings['show_barcode_text']) && $settings['show_barcode_text'] ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="show_barcode_text">
                                                Show barcode text (numbers below barcode)
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Barcode Preview -->
                            <div class="settings-section">
                                <h5 class="section-title"><i class="fas fa-eye"></i> Barcode Preview</h5>
                                <div class="preview-box">
                                    <div class="text-center">
                                        <div class="mb-3">
                                            <div class="bg-white p-3 d-inline-block border">
                                                <div style="height: <?php echo htmlspecialchars($settings['barcode_height'] ?? '50'); ?>px; 
                                                     width: 200px; background: repeating-linear-gradient(
                                                         90deg,
                                                         #000 0,
                                                         #000 <?php echo htmlspecialchars($settings['barcode_width'] ?? '2'); ?>px,
                                                         #fff <?php echo htmlspecialchars($settings['barcode_width'] ?? '2'); ?>px,
                                                         #fff <?php echo (htmlspecialchars($settings['barcode_width'] ?? '2') * 2); ?>px
                                                     );"></div>
                                                <?php if (isset($settings['show_barcode_text']) && $settings['show_barcode_text']): ?>
                                                <div class="mt-2 font-monospace">123456789012</div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <p class="text-muted mb-0 small">Sample barcode preview with current settings</p>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="text-end pt-3">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i> Save Barcode Settings
                                </button>
                            </div>
                        </form>
                        <?php endif; ?>
                        
                        <!-- User Management Tab -->
                        <?php if ($current_tab == 'users'): ?>
                        <div class="settings-section">
                            <h5 class="section-title"><i class="fas fa-user-plus"></i> Add New User</h5>
                            <form method="POST">
                                <input type="hidden" name="action" value="add_user">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Username *</label>
                                            <input type="text" class="form-control" name="username" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Password *</label>
                                            <input type="password" class="form-control" name="password" required>
                                            <div class="form-text small text-muted">Minimum 6 characters</div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Role *</label>
                                            <select class="form-select" name="role" required>
                                                <option value="cashier">Cashier</option>
                                                <option value="manager">Manager</option>
                                                <option value="admin">Administrator</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <button type="submit" class="btn btn-success">
                                            <i class="fas fa-user-plus me-2"></i> Add User
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                        
                        <div class="settings-section">
                            <h5 class="section-title"><i class="fas fa-users"></i> Manage Users</h5>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th>ID</th>
                                            <th>Username</th>
                                            <th>Role</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($users as $user): ?>
                                        <tr>
                                            <td class="text-muted"><?php echo $user['id']; ?></td>
                                            <td><strong><?php echo htmlspecialchars($user['username']); ?></strong></td>
                                            <td>
                                                <span class="role-badge role-<?php echo htmlspecialchars($user['role']); ?>">
                                                    <?php echo ucfirst(htmlspecialchars($user['role'])); ?>
                                                </span>
                                            </td>
                                            <td class="text-end">
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-outline-primary" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#editUserModal<?php echo $user['id']; ?>">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-outline-warning" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#resetPasswordModal<?php echo $user['id']; ?>">
                                                        <i class="fas fa-key"></i>
                                                    </button>
                                                    <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                    <button type="button" class="btn btn-outline-danger" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#deleteUserModal<?php echo $user['id']; ?>">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                </div>
                                                
                                                <!-- Edit User Modal -->
                                                <div class="modal fade" id="editUserModal<?php echo $user['id']; ?>" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <div class="modal-content">
                                                            <form method="POST">
                                                                <input type="hidden" name="action" value="update_user">
                                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                                <div class="modal-header">
                                                                    <h5 class="modal-title">Edit User: <?php echo htmlspecialchars($user['username']); ?></h5>
                                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                </div>
                                                                <div class="modal-body">
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Role</label>
                                                                        <select class="form-select" name="role">
                                                                            <option value="cashier" <?php echo $user['role'] == 'cashier' ? 'selected' : ''; ?>>Cashier</option>
                                                                            <option value="manager" <?php echo $user['role'] == 'manager' ? 'selected' : ''; ?>>Manager</option>
                                                                            <option value="admin" <?php echo $user['role'] == 'admin' ? 'selected' : ''; ?>>Administrator</option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button type="submit" class="btn btn-primary">Save Changes</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <!-- Reset Password Modal -->
                                                <div class="modal fade" id="resetPasswordModal<?php echo $user['id']; ?>" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <div class="modal-content">
                                                            <form method="POST">
                                                                <input type="hidden" name="action" value="reset_password">
                                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                                <div class="modal-header">
                                                                    <h5 class="modal-title">Reset Password: <?php echo htmlspecialchars($user['username']); ?></h5>
                                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                </div>
                                                                <div class="modal-body">
                                                                    <div class="alert alert-warning">
                                                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                                                        This will reset the user's password immediately. The user will need to use this new password to login.
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">New Password *</label>
                                                                        <input type="password" class="form-control" name="new_password" required>
                                                                        <div class="form-text">Minimum 6 characters</div>
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Confirm New Password *</label>
                                                                        <input type="password" class="form-control" name="confirm_password" required>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button type="submit" class="btn btn-warning">Reset Password</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <!-- Delete User Modal -->
                                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                <div class="modal fade" id="deleteUserModal<?php echo $user['id']; ?>" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <div class="modal-content">
                                                            <form method="POST">
                                                                <input type="hidden" name="action" value="delete_user">
                                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                                <div class="modal-header">
                                                                    <h5 class="modal-title">Delete User: <?php echo htmlspecialchars($user['username']); ?></h5>
                                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                </div>
                                                                <div class="modal-body">
                                                                    <div class="alert alert-danger">
                                                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                                                        <strong>Warning:</strong> This action cannot be undone. All data associated with this user will be permanently deleted.
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <p>Are you sure you want to delete user <strong><?php echo htmlspecialchars($user['username']); ?></strong>?</p>
                                                                        <p>Role: <span class="badge bg-secondary"><?php echo ucfirst(htmlspecialchars($user['role'])); ?></span></p>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button type="submit" class="btn btn-danger">Delete User</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Backup & Restore Tab -->
                        <?php if ($current_tab == 'backup'): ?>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="settings-section">
                                    <h5 class="section-title"><i class="fas fa-database"></i> Create Backup</h5>
                                    <form method="POST">
                                        <input type="hidden" name="backup_action" value="create_backup">
                                        <div class="alert alert-info">
                                            <i class="fas fa-info-circle me-2"></i>
                                            This will create a complete backup of your database including all tables and data.
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Backup Name</label>
                                            <input type="text" class="form-control" 
                                                   value="backup_<?php echo date('Y-m-d_H-i-s'); ?>" readonly>
                                            <div class="form-text small text-muted">Backup files are stored in /backups/ directory</div>
                                        </div>
                                        <button type="submit" class="btn btn-success w-100">
                                            <i class="fas fa-save me-2"></i> Create Database Backup
                                        </button>
                                    </form>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="settings-section">
                                    <h5 class="section-title"><i class="fas fa-upload"></i> Restore Backup</h5>
                                    <form method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="backup_action" value="restore_backup">
                                        <div class="alert alert-danger">
                                            <i class="fas fa-exclamation-triangle me-2"></i>
                                            <strong>Warning:</strong> This will overwrite all current data with the backup data.
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Select Backup File</label>
                                            <input type="file" class="form-control" name="backup_file" 
                                                   accept=".sql" required>
                                            <div class="form-text small text-muted">Only SQL files are accepted</div>
                                        </div>
                                        <button type="submit" class="btn btn-warning w-100" 
                                                onclick="return confirm('WARNING: This will replace ALL current data. Are you sure?')">
                                            <i class="fas fa-upload me-2"></i> Restore from Backup
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <div class="settings-section">
                            <h5 class="section-title"><i class="fas fa-history"></i> Available Backups</h5>
                            <?php if (empty($backups)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                No backup files found.
                            </div>
                            <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Backup File</th>
                                            <th>Size</th>
                                            <th>Modified</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($backups as $backup): ?>
                                        <tr>
                                            <td><code class="bg-light px-2 py-1 rounded"><?php echo htmlspecialchars($backup['name']); ?></code></td>
                                            <td class="text-muted"><?php echo formatBytes($backup['size']); ?></td>
                                            <td class="text-muted"><?php echo date('Y-m-d H:i:s', $backup['modified']); ?></td>
                                            <td class="text-end">
                                                <div class="btn-group btn-group-sm">
                                                    <a href="../backups/<?php echo htmlspecialchars($backup['name']); ?>" 
                                                       class="btn btn-outline-primary" download>
                                                        <i class="fas fa-download"></i>
                                                    </a>
                                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this backup?');">
                                                        <input type="hidden" name="backup_action" value="delete_backup">
                                                        <input type="hidden" name="filename" value="<?php echo htmlspecialchars($backup['name']); ?>">
                                                        <button type="submit" class="btn btn-outline-danger">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- JavaScript -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
    // Format bytes to human readable format
    function formatBytes(bytes, decimals = 2) {
        if (bytes === 0) return '0 Bytes';
        
        const k = 1024;
        const dm = decimals < 0 ? 0 : decimals;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        
        return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
    }
    
    // Auto dismiss alerts after 5 seconds
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
    </script>
</body>
</html>

<?php
// Helper function to format bytes
function formatBytes($bytes, $decimals = 2) {
    if ($bytes === 0) return '0 Bytes';
    
    $k = 1024;
    $dm = $decimals < 0 ? 0 : $decimals;
    $sizes = ['Bytes', 'KB', 'MB', 'GB'];
    
    $i = floor(log($bytes) / log($k));
    
    return number_format($bytes / pow($k, $i), $dm) . ' ' . $sizes[$i];
}
?>