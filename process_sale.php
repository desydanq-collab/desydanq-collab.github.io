<?php
header('Content-Type: application/json');

$host = '127.0.0.1';
$db   = 'wholesale_distrb388';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // Read incoming JSON payload
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || empty($input['items'])) {
        echo json_encode(['success' => false, 'error' => 'Invalid order data received.']);
        exit;
    }

    // Start Database Transaction for atomic security
    $pdo->beginTransaction();

    $customer_id = $input['customer_id'] ?? null;
    $customer_name = trim($input['customer_name'] ?? '');
    $phone_number = trim($input['phone_number'] ?? '');
    $email = trim($input['email'] ?? '');
    $address = trim($input['address'] ?? '');

    // If customer ID is not set, but a name/phone is provided, check if they exist or save them as a new record
    if (empty($customer_id) && (!empty($customer_name) || !empty($phone_number))) {
        // Check if phone or email already exists to prevent duplicate profiles
        $checkStmt = $pdo->prepare("SELECT customer_id FROM customers WHERE (phone_number = ? AND phone_number != '') OR (email = ? AND email != '') LIMIT 1");
        $checkStmt->execute([$phone_number, $email]);
        $existingCustomer = $checkStmt->fetch();

        if ($existingCustomer) {
            $customer_id = $existingCustomer['customer_id'];
        } else {
            // Insert new loyal/regular customer record
            $insertCust = $pdo->prepare("INSERT INTO customers (customer_name, email, phone_number, address) VALUES (?, ?, ?, ?)");
            $insertCust->execute([$customer_name, $email ?: null, $phone_number ?: null, $address ?: null]);
            $customer_id = $pdo->lastInsertId();
        }
    }

    // Calculate total invoice amount and validate stock
    $total_amount = 0;
    foreach ($input['items'] as $item) {
        $total_amount += ($item['price'] * $item['quantity']);
    }

    // 1. Insert Master Invoice Record
    $insertInvoice = $pdo->prepare("INSERT INTO invoice (customer_id, total_amount) VALUES (?, ?)");
    $insertInvoice->execute([$customer_id ?: null, $total_amount]);
    $invoice_id = $pdo->lastInsertId();

    // 2. Insert Line Items and Decrement Inventory Stock Levels
    $insertItem = $pdo->prepare("INSERT INTO invoice_items (invoice_id, product_id, product_name, quantity, price) VALUES (?, ?, ?, ?, ?)");
    $getName = $pdo->prepare("SELECT product_name FROM inventory WHERE product_id = ?");
    $updateStock = $pdo->prepare("UPDATE inventory SET stk_lvl = stk_lvl - ? WHERE product_id = ? AND stk_lvl >= ?");

    foreach ($input['items'] as $item) {
        $prod_id = $item['product_id'];
        $qty = $item['quantity'];
        $price = $item['price'];

        // Look up the product name from inventory (invoice_items requires it)
        $getName->execute([$prod_id]);
        $prod_name = $getName->fetchColumn();
        if ($prod_name === false) {
            throw new Exception("Product not found for ID: {$prod_id}");
        }

        // Insert into invoice_items
        $insertItem->execute([$invoice_id, $prod_id, $prod_name, $qty, $price]);

        // Decrement stock level with stock safety check
        $updateStock->execute([$qty, $prod_id, $qty]);
        if ($updateStock->rowCount() === 0) {
            throw new Exception("Insufficient stock for product ID: {$prod_id}");
        }
    }

    // Commit Transaction
    $pdo->commit();

    echo json_encode(['success' => true, 'invoice_id' => $invoice_id, 'invoice_url' => 'print_invoice.php?invoice_id=' . $invoice_id]);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}