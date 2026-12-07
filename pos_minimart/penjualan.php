<?php
require_once 'config/config.php';
requireRole(['admin', 'kasir']);

require_once 'models/Barang.php';
require_once 'models/Penjualan.php';
require_once 'models/Customer.php';
require_once 'models/Pengaturan.php';

$database = new Database();
$db = $database->getConnection();

$barang = new Barang($db);
$penjualan = new Penjualan($db);
$customer = new Customer($db);
$pengaturan = new Pengaturan($db);

// Get PPN setting
$ppn_persen = floatval($pengaturan->get('ppn_persen') ?? 10);

$message = '';
$message_type = '';

// Handle AJAX requests
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    switch ($_GET['action']) {
        case 'search_barang':
            $keyword = sanitizeInput($_GET['keyword']);
            $stmt = $barang->search($keyword);
            $results = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $results[] = $row;
            }
            echo json_encode($results);
            exit;
            
        case 'get_barang':
            $barang_id = sanitizeInput($_GET['barang_id']);
            $barang->id = $barang_id;
            if ($barang->readOne()) {
                echo json_encode([
                    'id' => $barang->id,
                    'kode_barang' => $barang->kode_barang,
                    'nama_barang' => $barang->nama_barang,
                    'harga_jual' => $barang->harga_jual,
                    'diskon' => $barang->diskon ?? 0,
                    'stok' => $barang->stok
                ]);
            } else {
                echo json_encode(['error' => 'barang tidak ditemukan']);
            }
            exit;
    }
}

// Handle transaction submission
if ($_POST && isset($_POST['action']) && $_POST['action'] === 'process_transaction') {
    try {
        $penjualan->ensurePaymentMethodColumn();
        $db->beginTransaction();
        
        // Create penjualan record
        $penjualan->no_transaksi = $penjualan->generateNoTransaksi();
        $penjualan->user_id = $_SESSION['user_id'];
        $penjualan->customer_id = !empty($_POST['customer_id']) ? sanitizeInput($_POST['customer_id']) : null;
        $penjualan->metode_pembayaran = !empty($_POST['metode_pembayaran']) ? sanitizeInput($_POST['metode_pembayaran']) : 'cash';
        $penjualan->diskon = sanitizeInput($_POST['diskon']);
        $penjualan->ppn = sanitizeInput($_POST['ppn']);
        $penjualan->total_harga = sanitizeInput($_POST['total_harga']);
        $penjualan->total_bayar = sanitizeInput($_POST['total_bayar']);
        $penjualan->kembalian = sanitizeInput($_POST['kembalian']);
        $penjualan->note = !empty($_POST['note']) ? sanitizeInput($_POST['note']) : null;
        
        if (!$penjualan->create()) {
            throw new Exception('Gagal membuat transaksi');
        }
        
        $penjualan_id = $db->lastInsertId();
        
        // Process detail penjualan
        $items = json_decode($_POST['items'], true);
        foreach ($items as $item) {
            // Insert detail penjualan
            $detail_query = "INSERT INTO detail_penjualan (penjualan_id, barang_id, jumlah, harga_satuan, diskon, subtotal) 
                             VALUES (:penjualan_id, :barang_id, :jumlah, :harga_satuan, :diskon, :subtotal)";
            $detail_stmt = $db->prepare($detail_query);
            $detail_stmt->bindParam(':penjualan_id', $penjualan_id);
            $detail_stmt->bindParam(':barang_id', $item['id']);
            $detail_stmt->bindParam(':jumlah', $item['quantity']);
            $detail_stmt->bindParam(':harga_satuan', $item['price']);
            $item_diskon = isset($item['diskon']) ? $item['diskon'] : 0;
            $detail_stmt->bindParam(':diskon', $item_diskon);
            $detail_stmt->bindParam(':subtotal', $item['subtotal']);
            
            if (!$detail_stmt->execute()) {
                throw new Exception('Gagal menyimpan detail penjualan');
            }
            
            // Update stok barang
            $barang->updateStok($item['id'], -$item['quantity']);
        }
        
        $db->commit();
        
        // Redirect to receipt
        header('Location: struk.php?id=' . $penjualan_id);
        exit();
        
    } catch (Exception $e) {
        $db->rollBack();
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'error';
    }
}

// Get all customer for dropdown
$customer_stmt = $customer->readAll();
$customer_stmt->execute();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penjualan - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime(__DIR__ . '/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="assets/css/dynamic.php">
    <style>
        .pos-container {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 20px;
            height: calc(100vh - 120px);
        }
        
        .product-section {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 20px;
            overflow-y: auto;
        }
        
        .cart-section {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 20px;
            display: flex;
            flex-direction: column;
        }
        
        .search-box {
            margin-bottom: 20px;
        }
        
        .search-box input {
            width: 100%;
            padding: 12px;
            border: 2px solid #e1e1e1;
            border-radius: 5px;
            font-size: 16px;
        }
        
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .product-card {
            border: 1px solid #e1e1e1;
            border-radius: 8px;
            padding: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .product-card:hover {
            border-color: #3498db;
            box-shadow: 0 2px 8px rgba(52, 152, 219, 0.2);
        }
        
        .product-card.selected {
            border-color: #27ae60;
            background: #f8fff8;
        }
        
        .product-name {
            font-weight: 600;
            margin-bottom: 5px;
            color: #2c3e50;
        }
        
        .product-price {
            color: #27ae60;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .product-stock {
            font-size: 12px;
            color: #7f8c8d;
        }
        
        .cart-items {
            flex: 1;
            overflow-y: auto;
            margin-bottom: 20px;
            max-height: calc(100vh - 500px);
            padding-right: 5px;
        }
        
        .cart-items::-webkit-scrollbar {
            width: 6px;
        }
        
        .cart-items::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        
        .cart-items::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 10px;
        }
        
        .cart-items::-webkit-scrollbar-thumb:hover {
            background: #555;
        }
        
        .cart-item {
            background: #f8f9fa;
            border: 1px solid #e1e1e1;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 12px;
            transition: all 0.3s ease;
        }
        
        .cart-item:hover {
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border-color: #3498db;
        }
        
        .item-header-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 8px;
        }
        
        .item-info {
            flex: 1;
            min-width: 0;
        }
        
        .item-name {
            font-weight: 600;
            font-size: 14px;
            color: #2c3e50;
            margin-bottom: 3px;
            word-wrap: break-word;
        }
        
        .item-price {
            font-size: 12px;
            color: #7f8c8d;
        }
        
        .item-controls {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }
        
        .control-group {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }
        
        .control-label {
            font-size: 10px;
            color: #7f8c8d;
            font-weight: 500;
        }
        
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 5px;
            background: white;
            border: 0.5px solid #ddd;
            border-radius: 4px;
            padding: 2px 4px;
        }

        .quantity-buttons {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        
        .quantity-control button {
            width: 22px;
            height: 15px;
            border: none;
            background: #f8f9fa;
            cursor: pointer;
            border-radius: 3px;
            font-weight: bold;
            color: #2c3e50;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .quantity-control button:hover {
            background: #e9ecef;
        }
        
        .quantity-control button:active {
            background: #dee2e6;
        }
        
        .quantity-control input {
            width: 45px;
            text-align: center;
            border: none;
            padding: 4px;
            font-size: 13px;
            font-weight: 600;
            background: transparent;
        }
        
        .diskon-input-group {
            display: flex;
            align-items: center;
            gap: 5px;
            background: white;
            border: 0.5px solid #ddd;
            border-radius: 4px;
            padding: 3px 6px;
        }
        
        .diskon-input-group input {
            width: 70px;
            border: none;
            padding: 4px;
            font-size: 12px;
            text-align: right;
            background: transparent;
        }
        
        .btn-remove {
            display: block;
            width: auto;
            margin-left: auto;
            padding: 6px 12px;
            background: #e74c3c;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 11px;
            font-weight: 600;
            transition: all 0.2s ease;
        }
        
        .btn-remove:hover {
            background: #c0392b;
            transform: translateY(-1px);
        }
        
        .empty-cart {
            text-align: center;
            padding: 40px 20px;
            color: #7f8c8d;
        }
        
        .empty-cart-icon {
            font-size: 48px;
            margin-bottom: 10px;
            opacity: 0.5;
        }
        
        .cart-summary {
            border-top: 2px solid #e1e1e1;
            padding-top: 20px;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        
        .summary-row.total {
            font-weight: bold;
            font-size: 18px;
            color: #2c3e50;
            border-top: 1px solid #e1e1e1;
            padding-top: 10px;
            margin-top: 10px;
        }
        
        .payment-section {
            margin-top: 20px;
        }
        
        .payment-section input,
        .payment-section select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e1e1e1;
            border-radius: 5px;
            font-size: 16px;
            margin-bottom: 10px;
        }
        
        .payment-section .form-group {
            margin-bottom: 15px;
        }
        
        .payment-section .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #2c3e50;
        }

        .currency-input-group {
            display: flex;
            align-items: stretch;
            border: 2px solid #e1e1e1;
            border-radius: 5px;
            background: white;
            overflow: hidden;
            margin-bottom: 10px;
            transition: border-color 0.3s ease;
        }

        .currency-input-group:focus-within {
            border-color: #3498db;
        }

        .currency-prefix {
            display: flex;
            align-items: center;
            padding: 0 12px;
            background: #f8f9fa;
            border-right: 1px solid #e1e1e1;
            color: #2c3e50;
            font-weight: 600;
            font-size: 16px;
            user-select: none;
        }

        .currency-input-group input {
            flex: 1;
            border: none;
            margin-bottom: 0;
            outline: none;
            padding: 12px;
            font-size: 16px;
            min-width: 0;
        }

        .currency-input-group input[readonly] {
            background: #f8f9fa;
            color: #2c3e50;
        }

        .payment-methods {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
        }

        .payment-section .form-group .payment-method-option {
            position: relative;
            margin-bottom: 0;
            cursor: pointer;
        }

        .payment-method-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
            margin: 0;
        }

        .payment-method-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            width: 100%;
            padding: 10px 8px;
            border: 2px solid #e1e1e1;
            border-radius: 6px;
            background: white;
            color: #2c3e50;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .payment-method-btn:hover {
            border-color: #bdc3c7;
            background: #f8f9fa;
        }

        .payment-method-option input[type="radio"]:checked + .payment-method-btn {
            border-color: var(--color-primary, #667eea);
            background: #eef2ff;
            color: var(--color-primary, #667eea);
        }

        .payment-method-option input[type="radio"]:focus-visible + .payment-method-btn {
            outline: 2px solid var(--color-primary, #667eea);
            outline-offset: 2px;
        }
        
        .btn-process {
            width: 100%;
            padding: 15px;
            background: #27ae60;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: background 0.3s ease;
        }
        
        .btn-process:hover {
            background: #229954;
        }
        
        .btn-process:disabled {
            background: #bdc3c7;
            cursor: not-allowed;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <!-- Sidebar -->
        <?php 
        $role = $_SESSION['user_role'];
        require_once 'sidebar.php'; ?>

        <!-- Main Content -->
        <main class="main-content">
            <!-- Top Navigation -->
            <header class="top-nav">
                <h1>Point of Sale (POS)</h1>
                <div class="user-info">
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($_SESSION['nama_lengkap'], 0, 1)); ?>
                    </div>
                    <div class="user-details">
                        <div class="user-name"><?php echo $_SESSION['nama_lengkap']; ?></div>
                        <div class="user-role"><?php echo ucfirst($_SESSION['user_role']); ?></div>
                    </div>
                </div>
            </header>

            <!-- Content -->
            <div class="content">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $message_type; ?>">
                        <?php echo $message; ?>
                    </div>
                <?php endif; ?>

                <div class="pos-container">
                    <!-- Product Section -->
                    <div class="product-section">
                        <div class="search-box">
                            <input type="text" id="searchInput" placeholder="Cari barang..." onkeyup="searchProducts()">
                        </div>
                        
                        <div id="productGrid" class="product-grid">
                            <!-- Products will be loaded here -->
                        </div>
                    </div>

                    <!-- Cart Section -->
                    <div class="cart-section">
                        <h3>Keranjang Belanja</h3>
                        
                        <div class="cart-items" id="cartItems">
                            <p style="text-align: center; color: #7f8c8d; padding: 20px;">
                                Keranjang kosong
                            </p>
                        </div>
                        
                        <div class="cart-summary">
                            <div class="summary-row">
                                <span>Subtotal:</span>
                                <span id="subtotal">Rp 0</span>
                            </div>
                            <div class="summary-row">
                                <span>Diskon:</span>
                                <span id="diskonDisplay">Rp 0</span>
                            </div>
                            <div class="summary-row">
                                <span>PPN (<?php echo $ppn_persen; ?>%):</span>
                                <span id="ppn">Rp 0</span>
                            </div>
                            <div class="summary-row total">
                                <span>Total:</span>
                                <span id="total">Rp 0</span>
                            </div>
                        </div>
                        
                        <div class="payment-section">
                            <div class="form-group">
                                <label for="customer_id">Customer</label>
                                <select id="customer_id" name="customer_id">
                                    <option value="">Pilih customer</option>
                                    <?php 
                                    while ($row = $customer_stmt->fetch(PDO::FETCH_ASSOC)): ?>
                                        <option value="<?php echo $row['id']; ?>"><?php echo $row['nama_customer']; ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="diskonInput">Diskon (Rp)</label>
                                <input type="number" id="diskonInput" placeholder="Masukkan diskon" value="0" min="0" onkeyup="updateSummary()" onchange="updateSummary()">
                            </div>
                            <div class="form-group">
                                <label>Metode Pembayaran</label>
                                <div class="payment-methods" role="radiogroup" aria-label="Metode Pembayaran">
                                    <label class="payment-method-option">
                                        <input type="radio" name="metode_pembayaran" value="cash" checked onchange="handlePaymentMethodChange()">
                                        <span class="payment-method-btn">💵 Cash</span>
                                    </label>
                                    <label class="payment-method-option">
                                        <input type="radio" name="metode_pembayaran" value="qris" onchange="handlePaymentMethodChange()">
                                        <span class="payment-method-btn">📱 QRIS</span>
                                    </label>
                                    <label class="payment-method-option">
                                        <input type="radio" name="metode_pembayaran" value="debit" onchange="handlePaymentMethodChange()">
                                        <span class="payment-method-btn">💳 Debit</span>
                                    </label>
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="paymentInput">Jumlah Bayar (Rp)</label>
                                <div class="currency-input-group">
                                    <span class="currency-prefix">Rp</span>
                                    <input type="text" id="paymentInput" inputmode="decimal" placeholder="0,00" oninput="formatPaymentInput(this, event)" onblur="cleanPaymentOnBlur(this)" autocomplete="off">
                                </div>
                            </div>
                            <div class="summary-row">
                                <span>Kembalian:</span>
                                <span id="change">Rp 0</span>
                            </div>
                            <input type="text" id="note" placeholder="Catatan">
                            <button class="btn-process" id="processBtn" onclick="processTransaction()" disabled>
                                Proses Transaksi
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        let cart = [];
        let products = [];

        // Load products on page load
        window.onload = function() {
            searchProducts();
        };

        function searchProducts() {
            const keyword = document.getElementById('searchInput').value;
            
            fetch(`penjualan.php?action=search_barang&keyword=${encodeURIComponent(keyword)}`)
                .then(response => response.json())
                .then(data => {
                    products = data;
                    displayProducts(data);
                })
                .catch(error => console.error('Error:', error));
        }

        function displayProducts(products) {
            const grid = document.getElementById('productGrid');
            grid.innerHTML = '';

            products.forEach(product => {
                const productCard = document.createElement('div');
                productCard.className = 'product-card';
                productCard.onclick = () => addToCart(product);
                
                const hargaJual = parseFloat(product.harga_jual) || 0;
                productCard.innerHTML = `
                    <div class="product-name">${product.nama_barang}</div>
                    <div class="product-price">${formatCurrency(hargaJual)}</div>
                    <div class="product-stock">Stok: ${product.stok} ${product.satuan}</div>
                `;
                
                grid.appendChild(productCard);
            });
        }

        function addToCart(product) {
            if (product.stok <= 0) {
                alert('Stok barang habis!');
                return;
            }

            const existingItem = cart.find(item => item.id === product.id);
            
            if (existingItem) {
                if (existingItem.quantity < product.stok) {
                    existingItem.quantity++;
                } else {
                    alert('Stok tidak mencukupi!');
                    return;
                }
                // Update diskon jika belum ada atau tetap gunakan yang sudah ada
                if (existingItem.diskon === undefined || existingItem.diskon === 0) {
                    existingItem.diskon = parseFloat(product.diskon || 0);
                }
            } else {
                cart.push({
                    id: product.id,
                    kode_barang: product.kode_barang,
                    nama_barang: product.nama_barang,
                    price: parseFloat(product.harga_jual),
                    diskon: parseFloat(product.diskon || 0),
                    quantity: 1,
                    max_stock: product.stok
                });
            }
            
            updateCartDisplay();
        }

        function updateCartDisplay() {
            const cartItems = document.getElementById('cartItems');
            
            if (cart.length === 0) {
                cartItems.innerHTML = `
                    <div class="empty-cart">
                        <div class="empty-cart-icon">🛒</div>
                        <p style="font-size: 14px; margin: 0;">Keranjang kosong</p>
                        <p style="font-size: 12px; margin: 5px 0 0 0; opacity: 0.7;">Pilih barang untuk menambahkannya ke keranjang</p>
                    </div>
                `;
                updateSummary();
                return;
            }

            cartItems.innerHTML = '';
            
            cart.forEach((item, index) => {
                const cartItem = document.createElement('div');
                cartItem.className = 'cart-item';
                
                cartItem.innerHTML = `
                    <div class="item-header-row">
                        <div class="item-info">
                            <div class="item-name">${item.nama_barang}</div>
                            <div class="item-price">${formatCurrency(item.price)} / item</div>
                        </div>
                        <div class="item-controls">
                        <div class="control-group">
                            <label class="control-label">Jumlah</label>
                            <div class="quantity-control">
                                <input type="number" value="${item.quantity}" min="1" max="${item.max_stock}" 
                                       onchange="setQuantity(${index}, this.value)">
                                <div class="quantity-buttons">
                                    <button onclick="updateQuantity(${index}, 1)" title="Tambah" aria-label="Tambah jumlah">↑</button>
                                    <button onclick="updateQuantity(${index}, -1)" title="Kurangi" aria-label="Kurangi jumlah">↓</button>
                                </div>
                            </div>
                        </div>
                        <div class="control-group">
                            <label class="control-label">Diskon (Rp)</label>
                            <div class="diskon-input-group">
                                <input type="number" value="${item.diskon || 0}" min="0" step="100" 
                                       placeholder="0"
                                       onchange="updateItemDiskon(${index}, this.value)">
                            </div>
                        </div>
                    </div>
                    </div>
                    <button onclick="removeFromCart(${index})" class="btn-remove" title="Hapus dari keranjang">
                            🗑️ Hapus
                        </button>
                `;
                
                cartItems.appendChild(cartItem);
            });
            
            updateSummary();
        }

        function updateQuantity(index, change) {
            const item = cart[index];
            const newQuantity = item.quantity + change;
            
            if (newQuantity >= 1 && newQuantity <= item.max_stock) {
                item.quantity = newQuantity;
                updateCartDisplay();
            }
        }

        function setQuantity(index, value) {
            const item = cart[index];
            const newQuantity = parseInt(value);
            
            if (newQuantity >= 1 && newQuantity <= item.max_stock) {
                item.quantity = newQuantity;
                updateCartDisplay();
            }
        }

        function removeFromCart(index) {
            cart.splice(index, 1);
            updateCartDisplay();
        }

        function updateItemDiskon(index, diskonValue) {
            const item = cart[index];
            item.diskon = parseFloat(diskonValue) || 0;
            updateCartDisplay();
        }

        function calculateCartTotals() {
            const subtotal = cart.reduce((sum, item) => {
                const itemSubtotal = (item.price * item.quantity) - (item.diskon || 0);
                return sum + Math.max(0, itemSubtotal);
            }, 0);

            const diskon = parseFloat(document.getElementById('diskonInput').value) || 0;
            const subtotalAfterDiskon = Math.max(0, subtotal - diskon);
            const ppnPersen = <?php echo $ppn_persen; ?>;
            const ppn = roundCurrency(subtotalAfterDiskon * (ppnPersen / 100));
            const total = roundCurrency(subtotalAfterDiskon + ppn);

            return { subtotal, diskon, ppn, total };
        }

        function getSelectedPaymentMethod() {
            const selected = document.querySelector('input[name="metode_pembayaran"]:checked');
            return selected ? selected.value : 'cash';
        }

        function formatDecimalDisplay(amount) {
            return new Intl.NumberFormat('id-ID', {
                maximumFractionDigits: 2
            }).format(roundCurrency(amount));
        }

        function syncCashlessPaymentAmount(total) {
            const paymentInput = document.getElementById('paymentInput');
            const method = getSelectedPaymentMethod();
            const isCashless = method === 'qris' || method === 'debit';

            paymentInput.readOnly = isCashless;
            if (isCashless) {
                paymentInput.value = total > 0 ? formatDecimalDisplay(total) : '';
            }
        }

        function handlePaymentMethodChange() {
            const { total } = calculateCartTotals();
            const paymentInput = document.getElementById('paymentInput');
            const method = getSelectedPaymentMethod();

            if (method === 'cash') {
                paymentInput.readOnly = false;
                paymentInput.value = '';
                paymentInput.focus();
            } else {
                syncCashlessPaymentAmount(total);
            }

            calculateChange();
        }

        function updateSummary() {
            const { subtotal, diskon, ppn, total } = calculateCartTotals();

            document.getElementById('subtotal').textContent = formatCurrency(subtotal);
            document.getElementById('diskonDisplay').textContent = formatCurrency(diskon);
            document.getElementById('ppn').textContent = formatCurrency(ppn);
            document.getElementById('total').textContent = formatCurrency(total);

            syncCashlessPaymentAmount(total);
            calculateChange();
        }

        function roundCurrency(amount) {
            const numeric = Number(amount);
            if (!Number.isFinite(numeric)) {
                return 0;
            }
            return Math.round((numeric + Number.EPSILON) * 100) / 100;
        }

        function formatPaymentInput(input, event) {
            let raw = input.value;
            const cursorPos = input.selectionStart || 0;

            // Convert a newly typed decimal dot (e.g. numpad '.') into ',' if no comma exists yet
            if (event && event.inputType === 'insertText' && event.data === '.' && cursorPos > 0) {
                const withoutNewDot = raw.slice(0, cursorPos - 1) + raw.slice(cursorPos);
                if (!withoutNewDot.includes(',')) {
                    raw = raw.slice(0, cursorPos - 1) + ',' + raw.slice(cursorPos);
                }
            } else if (!raw.includes(',') && /^\d+\.\d{1,2}$/.test(raw.trim())) {
                raw = raw.trim().replace('.', ',');
            }

            const beforeCursor = raw.slice(0, cursorPos);
            const charsBefore = beforeCursor.replace(/[^0-9,]/g, '').length;

            let cleaned = raw.replace(/[^0-9,]/g, '');
            const commaIndex = cleaned.indexOf(',');
            let integerPart = commaIndex !== -1 ? cleaned.slice(0, commaIndex) : cleaned;
            const decimalPart = commaIndex !== -1 ? cleaned.slice(commaIndex + 1).replace(/,/g, '').slice(0, 2) : '';

            integerPart = integerPart.replace(/^0+(?=\d)/, '');
            const formattedInt = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            const formatted = commaIndex !== -1 ? `${formattedInt || '0'},${decimalPart}` : formattedInt;

            input.value = formatted;

            let newPos = 0;
            let counted = 0;
            while (newPos < formatted.length && counted < charsBefore) {
                if (formatted[newPos] !== '.') {
                    counted++;
                }
                newPos++;
            }
            input.setSelectionRange(newPos, newPos);
            calculateChange();
        }

        function cleanPaymentOnBlur(input) {
            if (input.value.endsWith(',')) {
                input.value = input.value.slice(0, -1);
                calculateChange();
            }
        }

        function parsePaymentAmount() {
            const raw = document.getElementById('paymentInput').value.trim();
            if (!raw) return 0;
            const normalized = raw.replace(/\./g, '').replace(',', '.');
            const parsed = parseFloat(normalized);
            return Number.isFinite(parsed) ? parsed : 0;
        }

        function calculateChange() {
            const { total: totalWithPPN } = calculateCartTotals();
            const payment = parsePaymentAmount();
            const change = roundCurrency(payment - totalWithPPN);

            document.getElementById('change').textContent = formatCurrency(Math.max(0, change));

            const processBtn = document.getElementById('processBtn');
            processBtn.disabled = cart.length === 0 || payment < totalWithPPN;
        }

        function processTransaction() {
            const { diskon, ppn, total: totalWithPPN } = calculateCartTotals();
            const payment = parsePaymentAmount();
            const change = roundCurrency(payment - totalWithPPN);
            const customerId = document.getElementById('customer_id').value;
            const metodePembayaran = getSelectedPaymentMethod();
            const note = document.getElementById('note').value;

            if (payment < totalWithPPN) {
                alert('Jumlah bayar kurang!');
                return;
            }
            
            // Calculate subtotal for each item (with item discount, without PPN)
            cart.forEach(item => {
                item.subtotal = Math.max(0, (item.price * item.quantity) - (item.diskon || 0));
            });
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="process_transaction">
                <input type="hidden" name="items" value='${JSON.stringify(cart)}'>
                <input type="hidden" name="customer_id" value="${customerId}">
                <input type="hidden" name="metode_pembayaran" value="${metodePembayaran}">
                <input type="hidden" name="diskon" value="${diskon}">
                <input type="hidden" name="ppn" value="${ppn}">
                <input type="hidden" name="total_harga" value="${totalWithPPN}">
                <input type="hidden" name="total_bayar" value="${payment}">
                <input type="hidden" name="kembalian" value="${change}">
                <input type="hidden" name="note" value="${note}">
            `;
            
            document.body.appendChild(form);
            form.submit();
        }

        function formatCurrency(amount) {
            return 'Rp ' + formatDecimalDisplay(amount);
        }
    </script>
</body>
</html>
