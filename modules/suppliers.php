<?php
require_once '../config.php';

if (!isLoggedIn() || (!isAdmin() && !isManager())) {
    header('Location: ../index.php');
    exit();
}

// --- LOGICS (Preserved Exactly) ---
$action = $_GET['action'] ?? '';
$id = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_supplier'])) {
        $name = trim($_POST['name']);
        $company = trim($_POST['company'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $city = trim($_POST['city'] ?? '');
        try {
            $stmt = $pdo->prepare("INSERT INTO suppliers (name, company, email, phone, address, city) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $company, $email, $phone, $address, $city]);
            $_SESSION['message'] = "Supplier added successfully!";
            header('Location: suppliers.php'); exit();
        } catch(PDOException $e) { $_SESSION['error'] = "Error adding supplier: " . $e->getMessage(); }
    } 
    elseif (isset($_POST['update_supplier'])) {
        $s_id = (int)$_POST['id'];
        $name = trim($_POST['name']);
        $company = trim($_POST['company'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $city = trim($_POST['city'] ?? '');
        try {
            $stmt = $pdo->prepare("UPDATE suppliers SET name=?, company=?, email=?, phone=?, address=?, city=? WHERE id=?");
            $stmt->execute([$name, $company, $email, $phone, $address, $city, $s_id]);
            $_SESSION['message'] = "Supplier updated successfully!";
            header('Location: suppliers.php'); exit();
        } catch(PDOException $e) { $_SESSION['error'] = "Error updating supplier: " . $e->getMessage(); }
    }
    elseif (isset($_POST['delete_supplier'])) {
        $s_id = (int)$_POST['id'];
        try {
            $pdo->prepare("DELETE FROM suppliers WHERE id = ?")->execute([$s_id]);
            $_SESSION['message'] = "Supplier deleted successfully!";
            header('Location: suppliers.php'); exit();
        } catch(PDOException $e) { $_SESSION['error'] = "Error deleting supplier: " . $e->getMessage(); }
    }
}

$suppliers = $pdo->query("SELECT * FROM suppliers ORDER BY id DESC")->fetchAll();
$edit_supplier = null;
if ($action == 'edit' && $id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
    $stmt->execute([$id]);
    $edit_supplier = $stmt->fetch();
}

$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Suppliers - Professional POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&display=swap');
        body { background-color: #f8fafc; font-family: 'Plus Jakarta Sans', sans-serif; margin: 0; }
        .app-container { display: flex; width: 100%; min-height: 100vh; }
        .sidebar-column { width: 260px; flex-shrink: 0; }
        .main-wrapper { flex-grow: 1; display: flex; flex-direction: column; }
        .top-nav { background: #083072; padding: 18px 30px; color: white; }
        .top-nav h5 { margin: 0; font-weight: 700; }
        .content-padding { padding: 30px; }
        .card-custom { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; }
        .card-header-flex { padding: 20px 25px; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; }
        
        /* Table & Action Buttons */
        .table thead { background: #f8fafc; }
        .table thead th { border: none; padding: 15px; font-size: 0.75rem; color: #64748b; text-transform: uppercase; }
        .table tbody td { padding: 12px 15px; vertical-align: middle; border-bottom: 1px solid #f1f5f9; }
        
        .btn-action { width: 32px; height: 32px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; border: none; transition: 0.2s; text-decoration: none; }
        .btn-edit { background: #e0f2fe; color: #0369a1; }
        .btn-view { background: #fef9c3; color: #854d0e; } /* Yellow for View Orders */
        .btn-delete { background: #fee2e2; color: #dc2626; }
        
        .btn-add-pro { background: #083072; color: white; border-radius: 8px; font-weight: 600; padding: 8px 20px; border: none; }
        
        /* DataTables Custom Search Positioning */
        .dataTables_wrapper .dataTables_filter { margin-bottom: 15px; }
        .dataTables_filter input { border-radius: 8px; border: 1px solid #e2e8f0; padding: 5px 10px; }
    </style>
</head>
<body>

<div class="app-container">
    <div class="sidebar-column"><?php include_once '../includes/sidebar.php'; ?></div>
    <div class="main-wrapper">
        <header class="top-nav"><h5>Suppliers Database</h5></header>

        <div class="content-padding">
            <?php if($message): ?><div class="alert alert-success border-0 shadow-sm mb-4"><?php echo $message; ?></div><?php endif; ?>

            <div class="card-custom">
                <div class="card-header-flex">
                    <h6 class="m-0 fw-bold">Suppliers List</h6>
                    <button class="btn-add-pro" data-bs-toggle="modal" data-bs-target="#addSupplierModal"><i class="fas fa-plus-circle me-2"></i>Add Supplier</button>
                </div>

                <div class="p-4">
                    <table id="supplierTable" class="table mb-0">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Company</th>
                                <th>Phone</th>
                                <th>Email</th>
                                <th>City</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($suppliers as $s): ?>
                            <tr>
                                <td><span class="fw-bold"><?php echo htmlspecialchars($s['name']); ?></span></td>
                                <td><?php echo htmlspecialchars($s['company']); ?></td>
                                <td><?php echo htmlspecialchars($s['phone']); ?></td>
                                <td><?php echo htmlspecialchars($s['email']); ?></td>
                                <td><?php echo htmlspecialchars($s['city']); ?></td>
                                <td class="text-end">
                                    <a href="purchase_orders.php?id=<?php echo $s['id']; ?>" class="btn-action btn-view" title="View Orders">
                                        <i class="fas fa-shopping-cart"></i>
                                    </a>
                                    <button class="btn-action btn-edit ms-1" onclick="editSupplier(<?php echo $s['id']; ?>)" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn-action btn-delete ms-1" onclick="confirmDelete(<?php echo $s['id']; ?>, '<?php echo addslashes($s['name']); ?>')" title="Delete">
                                        <i class="fas fa-trash"></i>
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

<div class="modal fade" id="addSupplierModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header border-0 p-4 pb-0">
                <h5 class="fw-bold"><?php echo $edit_supplier ? 'Edit' : 'Add New'; ?> Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="window.location.href='suppliers.php'"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-4">
                    <input type="hidden" name="id" value="<?php echo $edit_supplier['id'] ?? ''; ?>">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="small fw-bold">Name *</label><input type="text" name="name" class="form-control" value="<?php echo $edit_supplier['name'] ?? ''; ?>" required></div>
                        <div class="col-md-6"><label class="small fw-bold">Company</label><input type="text" name="company" class="form-control" value="<?php echo $edit_supplier['company'] ?? ''; ?>"></div>
                        <div class="col-md-6"><label class="small fw-bold">Phone *</label><input type="text" name="phone" class="form-control" value="<?php echo $edit_supplier['phone'] ?? ''; ?>" required></div>
                        <div class="col-md-6"><label class="small fw-bold">Email</label><input type="email" name="email" class="form-control" value="<?php echo $edit_supplier['email'] ?? ''; ?>"></div>
                        <div class="col-md-8"><label class="small fw-bold">Address</label><input type="text" name="address" class="form-control" value="<?php echo $edit_supplier['address'] ?? ''; ?>"></div>
                        <div class="col-md-4"><label class="small fw-bold">City</label><input type="text" name="city" class="form-control" value="<?php echo $edit_supplier['city'] ?? ''; ?>"></div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="submit" name="<?php echo $edit_supplier ? 'update_supplier' : 'add_supplier'; ?>" class="btn-add-pro w-100"><?php echo $edit_supplier ? 'Update Supplier' : 'Save Supplier'; ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<form id="deleteForm" method="POST">
    <input type="hidden" name="delete_supplier" value="1">
    <input type="hidden" name="id" id="deleteId">
</form>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>

<script>
    $(document).ready(function() {
        // DataTables for SEARCH BAR (Exactly as your original file)
        $('#supplierTable').DataTable({
            "language": { "search": "Search Supplier:" },
            "pageLength": 10
        });

        <?php if ($edit_supplier): ?>
            new bootstrap.Modal(document.getElementById('addSupplierModal')).show();
        <?php endif; ?>
    });

    function editSupplier(id) { window.location.href = 'suppliers.php?action=edit&id=' + id; }
    function confirmDelete(id, name) {
        if(confirm('Delete ' + name + '?')) {
            document.getElementById('deleteId').value = id;
            document.getElementById('deleteForm').submit();
        }
    }
</script>
</body>
</html>