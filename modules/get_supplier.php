<?php
// ajax/get_supplier.php
// require_once '../config.php';

// if (!isLoggedIn() || (!isAdmin() && !isManager())) {
//     echo json_encode(['success' => false, 'message' => 'Unauthorized']);
//     exit();
// }

// $id = $_GET['id'] ?? 0;

// try {
//     $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
//     $stmt->execute([$id]);
//     $supplier = $stmt->fetch();
    
//     if ($supplier) {
//         echo json_encode(['success' => true, 'data' => $supplier]);
//     } else {
//         echo json_encode(['success' => false, 'message' => 'Supplier not found']);
//     }
// } catch(PDOException $e) {
//     echo json_encode(['success' => false, 'message' => 'Database error']);
// }
?>