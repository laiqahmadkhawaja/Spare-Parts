    </main>
</div>

<!-- Mobile Bottom Quick Navigation -->
<nav class="mobile-bottom-nav">
    <a href="index.php" class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">
        <i class="bi bi-speedometer2"></i><span>Home</span>
    </a>
    <a href="pos.php" class="<?= $currentPage === 'pos.php' ? 'active' : '' ?>">
        <i class="bi bi-cart-check"></i><span>POS</span>
    </a>
    <a href="products.php" class="<?= $currentPage === 'products.php' ? 'active' : '' ?>">
        <i class="bi bi-box-seam"></i><span>Parts</span>
    </a>
    <a href="customers.php" class="<?= in_array($currentPage, ['customers.php', 'customer_ledger.php']) ? 'active' : '' ?>">
        <i class="bi bi-people"></i><span>Khata</span>
    </a>
    <a href="sales.php" class="<?= $currentPage === 'sales.php' ? 'active' : '' ?>">
        <i class="bi bi-receipt"></i><span>Bills</span>
    </a>
</nav>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    document.getElementById('spSidebar').classList.toggle('show');
    document.getElementById('sidebarBackdrop').classList.toggle('show');
}
</script>
</body>
</html>
