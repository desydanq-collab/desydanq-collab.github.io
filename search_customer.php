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
} catch (\PDOException $e) {
    echo json_encode([]);
    exit;
}

$q = $_GET['q'] ?? '';
if (strlen($q) < 2) {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("SELECT customer_id, customer_name, email, phone_number, address 
                       FROM customers 
                       WHERE customer_name LIKE ? OR phone_number LIKE ? 
                       LIMIT 5");
$searchTerm = "%{$q}%";
$stmt->execute([$searchTerm, $searchTerm]);
$customers = $stmt->fetchAll();

echo json_encode($customers);