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

// Fetch inventory items for the POS grid
$stmt = $pdo->query("SELECT * FROM inventory WHERE stk_lvl > 0");
$products = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Wholesale POS Cashier Interface</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f7f6; margin: 0; padding: 20px; color: #333; }
        .pos-container { display: flex; gap: 20px; max-width: 1400px; margin: auto; }
        .panel { background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .products-panel { flex: 2; }
        .cart-panel { flex: 1.2; display: flex; flex-direction: column; }
        
        /* Product Grid */
        .product-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 15px; margin-top: 15px; }
        .product-card { background: #fafafa; border: 1px solid #ddd; padding: 15px; border-radius: 6px; cursor: pointer; transition: 0.2s; text-align: center; }
        .product-card:hover { background: #eef2f5; border-color: #007bff; }
        .product-card h4 { margin: 0 0 10px 0; font-size: 16px; }
        .product-card p { margin: 5px 0; font-size: 14px; color: #555; }
        
        /* Customer Section */
        .customer-section { background: #f9f9f9; padding: 12px; border-radius: 6px; margin-bottom: 15px; border: 1px solid #e0e0e0; position: relative; }
        .customer-section h3 { margin: 0 0 10px 0; font-size: 15px; }
        .form-group { margin-bottom: 8px; }
        .form-group label { display: block; font-size: 12px; font-weight: bold; margin-bottom: 3px; }
        .form-group input { width: 100%; padding: 7px; box-sizing: border-box; border: 1px solid #ccc; border-radius: 4px; }
        
        /* Autocomplete Results Dropdown */
        #customer-suggestions { position: absolute; background: #fff; border: 1px solid #ccc; width: calc(100% - 24px); max-height: 150px; overflow-y: auto; z-index: 10; display: none; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        .suggestion-item { padding: 8px; cursor: pointer; border-bottom: 1px solid #eee; font-size: 13px; }
        .suggestion-item:hover { background: #f1f1f1; }

        /* Cart Table */
        .cart-table { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
        .cart-table th, .cart-table td { border-bottom: 1px solid #eee; padding: 8px; text-align: left; font-size: 13px; }
        .cart-table th { background: #f8f9fa; }
        
        .totals { font-size: 18px; font-weight: bold; margin-top: auto; margin-bottom: 15px; display: flex; justify-content: space-between; }
        .checkout-btn { background: #28a745; color: white; border: none; padding: 12px; font-size: 16px; border-radius: 4px; cursor: pointer; width: 100%; font-weight: bold; }
        .checkout-btn:hover { background: #218838; }
        .btn-danger { background: #dc3545; color: white; border: none; padding: 4px 8px; border-radius: 3px; cursor: pointer; }
    </style>
</head>
<body>

<div class="pos-container">
    <!-- Left Panel: Product Selection Grid -->
    <div class="panel products-panel">
        <h2>Available Inventory</h2>
        <input type="text" id="product-search" placeholder="Search products..." style="width: 100%; padding: 10px; box-sizing: border-box; border: 1px solid #ccc; border-radius: 4px; margin-bottom: 10px;">
        <div class="product-grid" id="product-grid">
            <?php foreach ($products as $p): ?>
                <div class="product-card" onclick="addToCart(<?= $p['product_id']; ?>, '<?= addslashes($p['product_name']); ?>', <?= $p['price']; ?>, <?= $p['stk_lvl']; ?>)">
                    <h4><?= htmlspecialchars($p['product_name']); ?></h4>
                    <p><strong>USD <?= number_format($p['price'], 2); ?></strong></p>
                    <p style="font-size: 12px; color: #666;">Stock: <span id="stock-badge-<?= $p['product_id']; ?>"><?= $p['stk_lvl']; ?></span></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Right Panel: Customer Details & Cart Checkout -->
    <div class="panel cart-panel">
        <h2>Current Sale</h2>
        
        <!-- Customer Details Form (Optional for Walk-ins) -->
        <div class="customer-section">
            <h3>Customer Profile (Optional)</h3>
            <input type="hidden" id="customer_id" name="customer_id" value="">
            <div class="form-group" style="position: relative;">
                <label>Customer Name / Phone Search</label>
                <input type="text" id="customer_name" placeholder="Type name or phone to search..." autocomplete="off">
                <div id="customer-suggestions"></div>
            </div>
            <div class="form-group">
                <label>Phone Number</label>
                <input type="text" id="phone_number" placeholder="Optional for casuals">
            </div>
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" id="email" placeholder="Optional">
            </div>
            <div class="form-group">
                <label>Address</label>
                <input type="text" id="address" placeholder="Optional">
            </div>
        </div>

        <!-- Cart Table -->
        <div style="flex-grow: 1; overflow-y: auto; max-height: 250px;">
            <table class="cart-table">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Price</th>
                        <th>Qty</th>
                        <th>Subtotal</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="cart-items">
                    <!-- Dynamic Rows Will Appear Here -->
                </tbody>
            </table>
        </div>

        <div class="totals">
            <span>Total Due:</span>
            <span id="grand-total">USD 0.00</span>
        </div>

        <button class="checkout-btn" onclick="completeCheckout()">Complete Checkout</button>
    </div>
</div>

<script>
let cart = [];

function addToCart(id, name, price, stock) {
    let existing = cart.find(item => item.product_id === id);
    if (existing) {
        if (existing.quantity + 1 > stock) {
            alert('Cannot add more than available stock limit.');
            return;
        }
        existing.quantity++;
    } else {
        if (stock < 1) {
            alert('Item is out of stock.');
            return;
        }
        cart.push({ product_id: id, product_name: name, price: price, quantity: 1, stock: stock });
    }
    renderCart();
}

function updateQty(id, qty) {
    let item = cart.find(item => item.product_id === id);
    let newQty = parseInt(qty);
    if (newQty > item.stock) {
        alert('Exceeds current stock limit.');
        renderCart();
        return;
    }
    if (newQty <= 0) {
        removeFromCart(id);
    } else {
        item.quantity = newQty;
        renderCart();
    }
}

function removeFromCart(id) {
    cart = cart.filter(item => item.product_id !== id);
    renderCart();
}

function renderCart() {
    let tbody = document.getElementById('cart-items');
    tbody.innerHTML = '';
    let grandTotal = 0;

    cart.forEach(item => {
        let subtotal = item.price * item.quantity;
        grandTotal += subtotal;
        tbody.innerHTML += `
            <tr>
                <td>${item.product_name}</td>
                <td>USD ${item.price.toFixed(2)}</td>
                <td><input type="number" value="${item.quantity}" min="1" max="${item.stock}" style="width: 45px;" onchange="updateQty(${item.product_id}, this.value)"></td>
                <td>USD ${subtotal.toFixed(2)}</td>
                <td><button class="btn-danger" onclick="removeFromCart(${item.product_id})">X</button></td>
            </tr>
        `;
    });

    document.getElementById('grand-total').innerText = 'USD ' + grandTotal.toFixed(2);
}

// Customer Autocomplete Search Handler
const customerInput = document.getElementById('customer_name');
const suggestionsBox = document.getElementById('customer-suggestions');

customerInput.addEventListener('input', function() {
    let query = this.value.trim();
    if (query.length < 2) {
        suggestionsBox.style.display = 'none';
        return;
    }

    fetch('search_customer.php?q=' + encodeURIComponent(query))
        .then(response => response.json())
        .then(data => {
            suggestionsBox.innerHTML = '';
            if (data.length > 0) {
                suggestionsBox.style.display = 'block';
                data.forEach(cust => {
                    let div = document.createElement('div');
                    div.className = 'suggestion-item';
                    div.innerHTML = `<strong>${cust.customer_name}</strong> (${cust.phone_number || 'No Phone'})`;
                    div.onclick = function() {
                        document.getElementById('customer_id').value = cust.customer_id;
                        document.getElementById('customer_name').value = cust.customer_name;
                        document.getElementById('phone_number').value = cust.phone_number || '';
                        document.getElementById('email').value = cust.email || '';
                        document.getElementById('address').value = cust.address || '';
                        suggestionsBox.style.display = 'none';
                    };
                    suggestionsBox.appendChild(div);
                });
            } else {
                suggestionsBox.style.display = 'none';
            }
        });
});

// Hide suggestion box on outside click
document.addEventListener('click', function(e) {
    if (!customerInput.contains(e.target)) {
        suggestionsBox.style.display = 'none';
    }
});

// Checkout Submission Handler
function completeCheckout() {
    if (cart.length === 0) {
        alert('Cart is empty.');
        return;
    }

    let payload = {
        customer_id: document.getElementById('customer_id').value || null,
        customer_name: document.getElementById('customer_name').value,
        phone_number: document.getElementById('phone_number').value,
        email: document.getElementById('email').value,
        address: document.getElementById('address').value,
        items: cart
    };

    fetch('process_sale.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    })
    .then(res => res.json())
    .then(response => {
        if (response.success) {
            // Go straight to the A4 invoice page
            window.location.href = 'print_invoice.php?invoice_id=' + encodeURIComponent(response.invoice_id);
        } else {
            alert('Checkout Error: ' + response.error);
        }
    })
    .catch(err => {
        alert('Network or server error encountered.');
        console.error(err);
    });
}
</script>

</body>
</html>