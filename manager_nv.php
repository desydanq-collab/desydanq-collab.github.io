<?php
session_start();

// Database connection (same settings as the other pages)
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

// CSRF token
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

const LOW_STOCK_LEVEL = 25; // items at or below this are highlighted

function flash($type, $msg) {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

// ---------------------------------------------------------------
// Handle form submissions (Post/Redirect/Get)
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
            throw new Exception('Invalid session token. Please reload the page and try again.');
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'add') {
            $name  = trim($_POST['product_name'] ?? '');
            $price = $_POST['price'] ?? '';
            $stock = $_POST['stk_lvl'] ?? '';

            if ($name === '') throw new Exception('Product name is required.');
            if (!is_numeric($price) || $price < 0) throw new Exception('Enter a valid price.');
            if (filter_var($stock, FILTER_VALIDATE_INT) === false || $stock < 0) throw new Exception('Enter a valid starting stock.');

            $dup = $pdo->prepare("SELECT COUNT(*) FROM inventory WHERE LOWER(product_name) = LOWER(?)");
            $dup->execute([$name]);
            if ($dup->fetchColumn() > 0) throw new Exception("A product named \"$name\" already exists.");

            $pdo->prepare("INSERT INTO inventory (product_name, price, stk_lvl) VALUES (?, ?, ?)")
                ->execute([$name, round((float)$price, 2), (int)$stock]);
            flash('success', "Added \"$name\" to inventory.");

        } elseif ($action === 'update') {
            $id    = (int)($_POST['product_id'] ?? 0);
            $name  = trim($_POST['product_name'] ?? '');
            $price = $_POST['price'] ?? '';
            $stock = $_POST['stk_lvl'] ?? '';

            if ($id <= 0) throw new Exception('Invalid product.');
            if ($name === '') throw new Exception('Product name cannot be empty.');
            if (!is_numeric($price) || $price < 0) throw new Exception('Enter a valid price.');
            if (filter_var($stock, FILTER_VALIDATE_INT) === false || $stock < 0) throw new Exception('Enter a valid stock level.');

            $pdo->prepare("UPDATE inventory SET product_name = ?, price = ?, stk_lvl = ? WHERE product_id = ?")
                ->execute([$name, round((float)$price, 2), (int)$stock, $id]);
            flash('success', "Updated \"$name\".");

        } elseif ($action === 'adjust') {
            $id    = (int)($_POST['product_id'] ?? 0);
            $delta = $_POST['delta'] ?? '';

            if ($id <= 0) throw new Exception('Invalid product.');
            if (filter_var($delta, FILTER_VALIDATE_INT) === false || (int)$delta === 0) {
                throw new Exception('Enter a whole number to add (e.g. 20) or remove (e.g. -5).');
            }
            $delta = (int)$delta;

            // Prevent stock from going below zero
            $stmt = $pdo->prepare("UPDATE inventory SET stk_lvl = stk_lvl + ? WHERE product_id = ? AND stk_lvl + ? >= 0");
            $stmt->execute([$delta, $id, $delta]);
            if ($stmt->rowCount() === 0) {
                throw new Exception('Adjustment would take stock below zero.');
            }
            flash('success', ($delta > 0 ? "Added $delta unit(s) to stock." : "Removed " . abs($delta) . " unit(s) from stock."));

        } else {
            throw new Exception('Unknown action.');
        }
    } catch (Exception $e) {
        flash('error', $e->getMessage());
    }

    header('Location: manager_nv.php');
    exit;
}

// ---------------------------------------------------------------
// Load data
// ---------------------------------------------------------------
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$products = $pdo->query("SELECT * FROM inventory ORDER BY product_name ASC")->fetchAll();

$totalProducts = count($products);
$lowCount = 0;
$outCount = 0;
$stockValue = 0;
foreach ($products as $p) {
    if ($p['stk_lvl'] <= 0) $outCount++;
    elseif ($p['stk_lvl'] <= LOW_STOCK_LEVEL) $lowCount++;
    $stockValue += $p['price'] * $p['stk_lvl'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manager - Inventory Control</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #f4f7f6; margin: 0; padding: 20px; color: #333; }
        .container { max-width: 1200px; margin: auto; }
        .panel { background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); margin-bottom: 20px; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .top-bar h1 { margin: 0; font-size: 24px; }
        .link-btn { background: #6c757d; color: #fff; text-decoration: none; padding: 9px 16px; border-radius: 4px; font-size: 14px; font-weight: bold; }
        .link-btn:hover { background: #565e64; }

        /* Summary cards */
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .stat { background: #fff; padding: 15px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .stat span { display: block; font-size: 12px; color: #777; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat strong { font-size: 22px; }
        .stat.warn strong { color: #d39e00; }
        .stat.bad strong { color: #dc3545; }

        /* Alerts */
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        /* Add form */
        .add-form { display: grid; grid-template-columns: 2fr 1fr 1fr auto; gap: 12px; align-items: end; }
        .field label { display: block; font-size: 12px; font-weight: bold; margin-bottom: 4px; }
        input[type=text], input[type=number] { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }
        input:focus { outline: none; border-color: #007bff; }
        .btn { border: none; padding: 9px 16px; font-size: 14px; border-radius: 4px; cursor: pointer; font-weight: bold; color: #fff; }
        .btn-green { background: #28a745; } .btn-green:hover { background: #218838; }
        .btn-blue { background: #007bff; } .btn-blue:hover { background: #0056b3; }
        .btn-amber { background: #fd7e14; } .btn-amber:hover { background: #dc6a0a; }

        /* Table */
        h2 { margin-top: 0; font-size: 18px; }
        .search { margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 8px; text-align: left; border-bottom: 1px solid #eee; font-size: 14px; vertical-align: middle; }
        th { background: #f8f9fa; font-size: 13px; }
        td input[type=text], td input[type=number] { padding: 6px; }
        .w-price { width: 110px; } .w-stock { width: 90px; } .w-delta { width: 80px; }
        .adjust-cell { display: flex; gap: 6px; align-items: center; }
        .badge { padding: 3px 8px; border-radius: 10px; font-size: 11px; font-weight: bold; white-space: nowrap; }
        .badge.ok { background: #d4edda; color: #155724; }
        .badge.low { background: #fff3cd; color: #856404; }
        .badge.out { background: #f8d7da; color: #721c24; }
        tr.row-out { background: #fff8f8; }
        tr.row-low { background: #fffdf3; }
        .muted { color: #888; font-size: 12px; }

        @media (max-width: 900px) {
            .add-form { grid-template-columns: 1fr 1fr; }
            table { display: block; overflow-x: auto; }
        }
    </style>
</head>
<body>
<div class="container">

    <div class="panel top-bar">
        <h1>Inventory Control <span class="muted">(Store Manager)</span></h1>
        <a href="index.php" class="link-btn">&larr; Back to POS</a>
    </div>

    <?php if ($flash): ?>
        <div class="alert <?= $flash['type']; ?>"><?= htmlspecialchars($flash['msg']); ?></div>
    <?php endif; ?>

    <!-- Summary -->
    <div class="stats">
        <div class="stat"><span>Total Products</span><strong><?= $totalProducts; ?></strong></div>
        <div class="stat warn"><span>Low Stock (&le; <?= LOW_STOCK_LEVEL; ?>)</span><strong><?= $lowCount; ?></strong></div>
        <div class="stat bad"><span>Out of Stock</span><strong><?= $outCount; ?></strong></div>
        <div class="stat"><span>Stock Value</span><strong>USD <?= number_format($stockValue, 2); ?></strong></div>
    </div>

    <!-- Add new product -->
    <div class="panel">
        <h2>Add New Product</h2>
        <form method="post" class="add-form">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf']; ?>">
            <input type="hidden" name="action" value="add">
            <div class="field">
                <label>Product Name</label>
                <input type="text" name="product_name" required maxlength="150" placeholder="e.g. Rice 25kg bag">
            </div>
            <div class="field">
                <label>Price (USD)</label>
                <input type="number" name="price" step="0.01" min="0" required placeholder="0.00">
            </div>
            <div class="field">
                <label>Starting Stock</label>
                <input type="number" name="stk_lvl" step="1" min="0" value="0" required>
            </div>
            <button type="submit" class="btn btn-green">+ Add Product</button>
        </form>
    </div>

    <!-- Inventory table -->
    <div class="panel">
        <h2>Current Inventory</h2>
        <input type="text" id="search" class="search" placeholder="Search products...">

        <table id="inv-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Product Name</th>
                    <th>Price (USD)</th>
                    <th>Stock</th>
                    <th>Status</th>
                    <th>Save Edits</th>
                    <th>Quick Stock Adjust</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$products): ?>
                <tr><td colspan="7" class="muted">No products yet. Add your first product above.</td></tr>
            <?php endif; ?>

            <?php foreach ($products as $p):
                $id = (int)$p['product_id'];
                if ($p['stk_lvl'] <= 0)                     { $cls = 'out'; $label = 'Out of stock'; $rowCls = 'row-out'; }
                elseif ($p['stk_lvl'] <= LOW_STOCK_LEVEL)   { $cls = 'low'; $label = 'Low stock';    $rowCls = 'row-low'; }
                else                                        { $cls = 'ok';  $label = 'In stock';     $rowCls = ''; }
            ?>
                <tr class="<?= $rowCls; ?>" data-name="<?= htmlspecialchars(strtolower($p['product_name'])); ?>">
                    <!-- Edit form: fields in this row reference it via the form attribute -->
                    <td><?= $id; ?></td>
                    <td>
                        <input type="text" name="product_name" form="edit-<?= $id; ?>" value="<?= htmlspecialchars($p['product_name']); ?>" required maxlength="150">
                    </td>
                    <td>
                        <input type="number" class="w-price" name="price" form="edit-<?= $id; ?>" value="<?= number_format((float)$p['price'], 2, '.', ''); ?>" step="0.01" min="0" required>
                    </td>
                    <td>
                        <input type="number" class="w-stock" name="stk_lvl" form="edit-<?= $id; ?>" value="<?= (int)$p['stk_lvl']; ?>" step="1" min="0" required>
                    </td>
                    <td><span class="badge <?= $cls; ?>"><?= $label; ?></span></td>
                    <td>
                        <form id="edit-<?= $id; ?>" method="post">
                            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf']; ?>">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="product_id" value="<?= $id; ?>">
                            <button type="submit" class="btn btn-blue">Save</button>
                        </form>
                    </td>
                    <td>
                        <form method="post" class="adjust-cell">
                            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf']; ?>">
                            <input type="hidden" name="action" value="adjust">
                            <input type="hidden" name="product_id" value="<?= $id; ?>">
                            <input type="number" class="w-delta" name="delta" step="1" placeholder="+20 / -5" required>
                            <button type="submit" class="btn btn-amber">Adjust</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="muted">Save Edits changes the name, price and exact stock count. Quick Stock Adjust adds or removes units from the current stock (use a negative number to remove).</p>
    </div>
</div>

<script>
// Live search filter
document.getElementById('search').addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('#inv-table tbody tr[data-name]').forEach(row => {
        row.style.display = row.dataset.name.includes(q) ? '' : 'none';
    });
});

// Confirm before saving a price change
document.querySelectorAll('form[id^="edit-"]').forEach(form => {
    form.addEventListener('submit', function (e) {
        const row = form.closest('tr');
        const priceInput = row.querySelector('input[name="price"]');
        if (priceInput.defaultValue !== priceInput.value) {
            const ok = confirm('Change price from USD ' + priceInput.defaultValue + ' to USD ' + priceInput.value + '?');
            if (!ok) e.preventDefault();
        }
    });
});
</script>
</body>
</html>
