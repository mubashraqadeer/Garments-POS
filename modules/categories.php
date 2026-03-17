<?php
// categories.php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

if (!isAdmin()) {
    die("Access Denied! Admin access required.");
}

$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? 0;
$message = '';
$error = '';

// --- LOGICS (Vahi Purani) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_category'])) {
        $name = trim($_POST['name']);
        $description = trim($_POST['description'] ?? '');
        if (empty($name)) { $error = "Category name is required!"; }
        if (empty($error)) {
            try {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE LOWER(name) = LOWER(?)");
                $stmt->execute([$name]);
                if ($stmt->fetchColumn() > 0) { $error = "Category already exists!"; }
                else {
                    $pdo->prepare("INSERT INTO categories (name, description) VALUES (?, ?)")->execute([$name, $description]);
                    $message = "Category added successfully!";
                }
            } catch (Exception $e) { $error = "Error: " . $e->getMessage(); }
        }
    }
    // Update Logic
    if (isset($_POST['update_category'])) {
        $id = $_POST['id']; $name = trim($_POST['name']); $description = trim($_POST['description']);
        if (!empty($name)) {
            $pdo->prepare("UPDATE categories SET name = ?, description = ? WHERE id = ?")->execute([$name, $description, $id]);
            $message = "Category updated successfully!";
            $action = '';
        }
    }
    // Delete Logic
    if (isset($_POST['delete_id'])) {
        $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([$_POST['delete_id']]);
        $message = "Category deleted successfully!";
    }
}

// Fetch categories
$search = $_GET['search'] ?? '';
$sql = "SELECT c.*, (SELECT COUNT(*) FROM products WHERE category_id = c.id) as product_count 
        FROM categories c WHERE name LIKE ? ORDER BY name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute(["%$search%"]);
$categories = $stmt->fetchAll();

// Edit data fetch
$edit_cat = null;
if ($action == 'edit' && $id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
    $stmt->execute([$id]);
    $edit_cat = $stmt->fetch();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Categories - Professional POS</title>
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

        /* GAP-LESS FLEX LAYOUT */
        .app-container {
            display: flex;
            width: 100%;
        }

        .sidebar-column {
            width: 260px; /* Matching sidebar width */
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

        /* CUSTOM NAVBAR COLOR */
        .top-nav { 
             background: #083072;
            padding: 18px 30px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            z-index: 100;
        }
        .top-nav h5 { color: #ffffff; font-weight: 700; margin: 0; }

        /* CONTENT STYLES */
        .card-table { background: white; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .table thead th { background: #f8fafc; color: #64748b; font-size: 0.75rem; text-transform: uppercase; padding: 15px 20px; border-bottom: 1px solid #e2e8f0; }
        .table tbody td { padding: 15px 20px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        
        .btn-pro { padding: 8px 16px; border-radius: 8px; font-weight: 500; transition: 0.2s; }
        .btn-dark-pro { background: #0f172a; color: white; border: none; }
        .btn-dark-pro:hover { background: #1e293b; color: white; }

        .search-input { border-radius: 10px; border: 1px solid #e2e8f0; padding: 10px 15px; }
    </style>
</head>
<body>

<div class="app-container">
    <div class="sidebar-column">
        <?php include_once '../includes/sidebar.php'; ?>
    </div>

    <div class="main-wrapper">
        <header class="top-nav">
            <h5 class="mb-0 fw-bold">Categories Management</h5>
            <span class="badge bg-white text-dark p-2 px-3"><?php echo date('d M, Y'); ?></span>
        </header>

        <div class="p-4">
            <?php if ($message): ?> 
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm">
                    <?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div> 
            <?php endif; ?>
            
            <?php if ($error): ?> 
                <div class="alert alert-danger border-0 shadow-sm"><?php echo $error; ?></div> 
            <?php endif; ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div class="flex-grow-1" style="max-width: 400px;">
                    <form method="GET" class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-muted"></i></span>
                        <input type="text" name="search" class="form-control border-start-0 search-input" placeholder="Search categories..." value="<?php echo htmlspecialchars($search); ?>">
                    </form>
                </div>
                <button class="btn btn-pro btn-dark-pro shadow-sm" data-bs-toggle="modal" data-bs-target="#addModal">
                    <i class="fas fa-plus me-2"></i> New Category
                </button>
            </div>

            <div class="card-table">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Category Name</th>
                            <th>Description</th>
                            <th>Product Count</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td><span class="fw-bold"><?php echo htmlspecialchars($cat['name']); ?></span></td>
                            <td class="text-muted small"><?php echo htmlspecialchars($cat['description'] ?: 'No description'); ?></td>
                            <td><span class="badge" style="background: #e0e7ff; color: #4338ca;"><?php echo $cat['product_count']; ?> Products</span></td>
                            <td class="text-end">
                                <a href="categories.php?action=edit&id=<?php echo $cat['id']; ?>" class="btn btn-sm btn-light border me-2">
                                    <i class="fas fa-edit text-primary"></i>
                                </a>
                                <button class="btn btn-sm btn-light border" onclick="confirmDelete(<?php echo $cat['id']; ?>, '<?php echo addslashes($cat['name']); ?>')">
                                    <i class="fas fa-trash text-danger"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(empty($categories)): ?>
                            <tr><td colspan="4" class="text-center py-4 text-muted">No categories found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="addModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow" style="border-radius: 12px;">
            <div class="modal-header">
                <h5 class="modal-title">Add New Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Name</label>
                        <input type="text" name="name" class="form-control" placeholder="Enter category name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Description</label>
                        <textarea name="description" class="form-control" rows="3" placeholder="Optional details..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_category" class="btn btn-dark-pro px-4">Save Category</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($action == 'edit' && $edit_cat): ?>
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title">Edit Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="window.location.href='categories.php'"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="id" value="<?php echo $edit_cat['id']; ?>">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Name</label>
                        <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($edit_cat['name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Description</label>
                        <textarea name="description" class="form-control" rows="3"><?php echo htmlspecialchars($edit_cat['description']); ?></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" onclick="window.location.href='categories.php'">Cancel</button>
                    <button type="submit" name="update_category" class="btn btn-primary px-4">Update Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-body text-center p-4">
                <i class="fas fa-exclamation-triangle text-danger fa-3x mb-3"></i>
                <h5>Are you sure?</h5>
                <p class="text-muted small">You want to delete <span id="delName" class="fw-bold"></span>?</p>
                <form method="POST">
                    <input type="hidden" name="delete_id" id="delId">
                    <div class="d-flex gap-2 justify-content-center mt-4">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">No</button>
                        <button type="submit" class="btn btn-danger">Yes, Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function confirmDelete(id, name) {
        document.getElementById('delId').value = id;
        document.getElementById('delName').innerText = name;
        new bootstrap.Modal(document.getElementById('deleteModal')).show();
    }

    <?php if ($action == 'edit' && $edit_cat): ?>
        new bootstrap.Modal(document.getElementById('editModal')).show();
    <?php endif; ?>
</script>

</body>
</html>