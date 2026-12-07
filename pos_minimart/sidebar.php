<?php
// Deteksi halaman saat ini
$current_page = basename($_SERVER['PHP_SELF']);
?>
<button type="button" class="sidebar-toggle" id="sidebarToggle"
        aria-label="Buka menu navigasi" aria-controls="sidebarMenu" aria-expanded="false">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="3" y1="6" x2="21" y2="6"></line>
        <line x1="3" y1="12" x2="21" y2="12"></line>
        <line x1="3" y1="18" x2="21" y2="18"></line>
    </svg>
</button>
<button type="button" class="sidebar-backdrop" id="sidebarBackdrop"
        aria-label="Tutup menu navigasi" hidden></button>
<nav class="sidebar" id="sidebarMenu" aria-label="Navigasi utama" aria-hidden="true">
            <div class="sidebar-header">
                <h2><?php echo APP_NAME; ?></h2>
                <button type="button" class="sidebar-close" id="sidebarClose" aria-label="Tutup menu navigasi">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
            
            <ul class="sidebar-nav">
                <li class="nav-item">
                    <a href="dashboard.php" class="nav-link <?php echo ($current_page === 'dashboard.php') ? 'active' : ''; ?>">
                        <i>📊</i> Dashboard
                    </a>
                </li>
                
                <?php if ($role === 'admin' || $role === 'kasir'): ?>
                <li class="nav-item">
                    <a href="penjualan.php" class="nav-link <?php echo ($current_page === 'penjualan.php') ? 'active' : ''; ?>">
                        <i>🛒</i> Penjualan
                    </a>
                </li>
                <li class="nav-item">
                    <a href="laporan_penjualan.php" class="nav-link <?php echo ($current_page === 'laporan_penjualan.php') ? 'active' : ''; ?>">
                        <i>📈</i> Laporan Penjualan
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if ($role === 'admin' || $role === 'gudang'): ?>
                <li class="nav-item">
                    <a href="barang.php" class="nav-link <?php echo ($current_page === 'barang.php') ? 'active' : ''; ?>">
                        <i>💊</i> Data barang
                    </a>
                </li>
                <li class="nav-item">
                    <a href="pembelian.php" class="nav-link <?php echo ($current_page === 'pembelian.php') ? 'active' : ''; ?>">
                        <i>📦</i> Pembelian
                    </a>
                </li>
                <li class="nav-item">
                    <a href="laporan_pembelian.php" class="nav-link <?php echo ($current_page === 'laporan_pembelian.php') ? 'active' : ''; ?>">
                        <i>📉</i> Laporan Pembelian
                    </a>
                </li>
                <li class="nav-item">
                    <a href="stok.php" class="nav-link <?php echo ($current_page === 'stok.php') ? 'active' : ''; ?>">
                        <i>📋</i> Manajemen Stok
                    </a>
                </li>
                <?php endif; ?>
                
                <?php if ($role === 'admin'): ?>
                <li class="nav-item">
                    <a href="kategori.php" class="nav-link <?php echo ($current_page === 'kategori.php') ? 'active' : ''; ?>">
                        <i>🏷️</i> Kategori barang
                    </a>
                </li>
                <li class="nav-item">
                    <a href="vendor.php" class="nav-link <?php echo ($current_page === 'vendor.php') ? 'active' : ''; ?>">
                        <i>🏢</i> Vendor
                    </a>
                </li>
                <li class="nav-item">
                    <a href="customer.php" class="nav-link <?php echo ($current_page === 'customer.php') ? 'active' : ''; ?>">
                        <i>🏢</i> Customer
                    </a>
                </li>
                <li class="nav-item">
                    <a href="users.php" class="nav-link <?php echo ($current_page === 'users.php') ? 'active' : ''; ?>">
                        <i>👥</i> Manajemen User
                    </a>
                </li>
                <li class="nav-item">
                    <a href="pengaturan.php" class="nav-link <?php echo ($current_page === 'pengaturan.php') ? 'active' : ''; ?>">
                        <i>⚙️</i> Pengaturan
                    </a>
                </li>
                <?php endif; ?>
                
                <li class="nav-item">
                    <a href="logout.php" class="nav-link <?php echo ($current_page === 'logout.php') ? 'active' : ''; ?>">
                        <i>🚪</i> Logout
                    </a>
                </li>
            </ul>
        </nav>

<script>
    (function () {
        const toggle = document.getElementById('sidebarToggle');
        const closeBtn = document.getElementById('sidebarClose');
        const sidebar = document.getElementById('sidebarMenu');
        const backdrop = document.getElementById('sidebarBackdrop');

        function setDrawerOpen(isOpen, restoreFocus) {
            if (!isOpen && restoreFocus) {
                toggle.focus();
            }

            sidebar.classList.toggle('is-open', isOpen);
            sidebar.setAttribute('aria-hidden', String(!isOpen));
            backdrop.hidden = !isOpen;
            toggle.setAttribute('aria-expanded', String(isOpen));
            toggle.setAttribute('aria-label', isOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi');
            document.body.classList.toggle('drawer-open', isOpen);

            if (isOpen && closeBtn) {
                closeBtn.focus();
            }
        }

        toggle.addEventListener('click', function () {
            const willOpen = !sidebar.classList.contains('is-open');
            setDrawerOpen(willOpen, !willOpen);
        });

        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                setDrawerOpen(false, true);
            });
        }

        backdrop.addEventListener('click', function () {
            setDrawerOpen(false, true);
        });

        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                setDrawerOpen(false, false);
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
                setDrawerOpen(false, true);
            }
        });

        setDrawerOpen(false, false);
    })();
</script>