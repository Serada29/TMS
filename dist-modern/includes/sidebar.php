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
                    <a class="nav-link <?= ($activePage === 'gatepass') ? 'active' : ''; ?>" href="gatepass.php">
                        <i class="bi bi-card-checklist"></i>
                        <span>Gatepass</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'booking') ? 'active' : ''; ?>" href="booking.php">
                        <i class="bi bi-calendar-check"></i>
                        <span>Booking</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'drivers') ? 'active' : ''; ?>" href="drivers.php">
                        <i class="bi bi-truck"></i>
                        <span>Driver's Details</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'reports') ? 'active' : ''; ?>" href="reports.php">
                        <i class="bi bi-file-earmark-bar-graph"></i>
                        <span>Reports</span>
                    </a>
                </li>

            </ul>
        </nav>
    </div>
</aside>