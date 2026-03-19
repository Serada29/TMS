<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-content">
        <nav class="sidebar-nav">
            <ul class="nav flex-column">

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'dashboard') ? 'active' : ''; ?>" href="index.php">
                        <i class="bi bi-speedometer2"></i>
                        <span>Dashboard</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'accounts') ? 'active' : ''; ?>" href="accounts.php">
                        <i class="bi bi-people"></i>
                        <span>Accounts</span>
                    </a>
                </li>


            </ul>
        </nav>
    </div>
</aside>