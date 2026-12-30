<?php
// Database connection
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
    die("Database connection failed: " . $e->getMessage());
}

$invoice_id = $_GET['invoice_id'] ?? null;

if (!$invoice_id) {
    die("No invoice ID provided.");
}

// Fetch Invoice & Customer Details
$invoiceStmt = $pdo->prepare("
    SELECT i.*, c.customer_name, c.phone_number, c.email, c.address 
    FROM invoice i 
    LEFT JOIN customers c ON i.customer_id = c.customer_id 
    WHERE i.invoice_id = ?
");
$invoiceStmt->execute([$invoice_id]);
$invoice = $invoiceStmt->fetch();

if (!$invoice) {
    die("Invoice not found.");
}

// Fetch Line Items
$itemsStmt = $pdo->prepare("
    SELECT ii.*, inv.product_name 
    FROM invoice_items ii 
    JOIN inventory inv ON ii.product_id = inv.product_id 
    WHERE ii.invoice_id = ?
");
$itemsStmt->execute([$invoice_id]);
$items = $itemsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice #<?= htmlspecialchars($invoice['invoice_id']); ?></title>
    <style>
        /* A4 Dimensions & Reset */
        * { box-sizing: border-box; }
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #333; margin: 0; padding: 0; background: #e9ecef; font-size: 14px; }

        .invoice-box {
            background: #fff;
            width: 210mm;
            min-height: 297mm;
            margin: 10mm auto;
            padding: 20mm 18mm;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.2);
            position: relative;
        }

        /* Header */
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #333; padding-bottom: 12px; margin-bottom: 25px; }
        .company-info h2 { margin: 0; font-size: 26px; color: #111; }
        .company-info p { margin: 4px 0; color: #666; font-size: 13px; }
        .invoice-meta { text-align: right; }
        .invoice-meta h3 { margin: 0 0 6px 0; font-size: 24px; color: #333; letter-spacing: 2px; }
        .invoice-meta p { margin: 4px 0; font-size: 13px; color: #666; }

        /* Customer Block */
        .customer-block { background: #f9f9f9; border: 1px solid #ddd; padding: 14px; border-radius: 4px; margin-bottom: 25px; }
        .customer-block h4 { margin: 0 0 8px 0; font-size: 14px; color: #222; }
        .customer-block p { margin: 3px 0; font-size: 13px; color: #555; }

        /* Table */
        table { width: 100%; border-collapse: collapse; margin-bottom: 25px; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; font-size: 13px; }
        th { background: #f1f1f1; font-weight: bold; color: #333; }
        td.text-right, th.text-right { text-align: right; }
        tr { page-break-inside: avoid; }

        /* Totals */
        .totals-section { text-align: right; margin-top: 10px; }
        .totals-section h3 { font-size: 20px; margin: 0; color: #111; }

        /* Footer */
        .footer { text-align: center; margin-top: 60px; font-size: 12px; color: #777; border-top: 1px solid #eee; padding-top: 12px; }

        /* Action Buttons (screen only) */
        .no-print { text-align: center; margin: 20px 0 0 0; }
        .btn { border: none; padding: 12px 26px; font-size: 15px; border-radius: 4px; cursor: pointer; font-weight: bold; text-decoration: none; display: inline-block; color: #fff; }
        .print-btn { background: #007bff; }
        .print-btn:hover { background: #0056b3; }
        .new-btn { background: #28a745; margin-left: 10px; }
        .new-btn:hover { background: #218838; }

        /* Print Media Query */
        @media print {
            body { background: none; }
            .invoice-box { box-shadow: none; margin: 0; width: 210mm; min-height: 297mm; padding: 20mm 18mm; }
            .no-print { display: none !important; }
            @page { size: A4 portrait; margin: 0; }
        }
    </style>
</head>
<body>

<div class="no-print">
    <button class="btn print-btn" onclick="window.print()">Print Invoice</button>
    <a href="index.php" class="btn new-btn">Create New Invoice</a>
</div>

<div class="invoice-box">
    <!-- Header -->
    <div class="header">
        <div class="company-info">
            <h2>WHOLESALE DISTRIBUTION</h2>
            <p>Accra, Ghana</p>
            <p>Tel: +233 XX XXX XXXX</p>
        </div>
        <div class="invoice-meta">
            <h3>INVOICE</h3>
            <p><strong>Invoice #:</strong> INV-<?= str_pad($invoice['invoice_id'], 5, '0', STR_PAD_LEFT); ?></p>
            <p><strong>Date:</strong> <?= htmlspecialchars($invoice['transaction_timestamp'] ?? $invoice['created_at'] ?? $invoice['invoice_date'] ?? date('Y-m-d H:i:s')); ?></p>
        </div>
    </div>

    <!-- Customer Details -->
    <div class="customer-block">
        <h4>Billed To:</h4>
        <?php if (!empty($invoice['customer_name'])): ?>
            <p><strong>Name:</strong> <?= htmlspecialchars($invoice['customer_name']); ?></p>
            <p><strong>Phone:</strong> <?= htmlspecialchars($invoice['phone_number'] ?? 'N/A'); ?></p>
            <p><strong>Address:</strong> <?= htmlspecialchars($invoice['address'] ?? 'N/A'); ?></p>
        <?php else: ?>
            <p><em>Walk-in / Casual Customer</em></p>
        <?php endif; ?>
    </div>

    <!-- Items Table -->
    <table>
        <thead>
            <tr>
                <th>Item Description</th>
                <th class="text-right">Price</th>
                <th class="text-right">Qty</th>
                <th class="text-right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item):
                $subtotal = $item['price'] * $item['quantity'];
            ?>
                <tr>
                    <td><?= htmlspecialchars($item['product_name']); ?></td>
                    <td class="text-right">USD <?= number_format($item['price'], 2); ?></td>
                    <td class="text-right"><?= $item['quantity']; ?></td>
                    <td class="text-right">USD <?= number_format($subtotal, 2); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- Totals -->
    <div class="totals-section">
        <h3>Grand Total: USD <?= number_format($invoice['total_amount'], 2); ?></h3>
    </div>

    <!-- Footer -->
    <div class="footer">
        <p>Thank you for your business! Goods sold are non-refundable.</p>
    </div>
</div>

<div class="no-print" style="margin-bottom: 30px;">
    <button class="btn print-btn" onclick="window.print()">Print Invoice</button>
    <a href="index.php" class="btn new-btn">Create New Invoice</a>
</div>

</body>
</html>
