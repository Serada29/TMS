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
                    <a class="nav-link <?= ($activePage === 'manifest') ? 'active' : ''; ?>" href="manifest.php">
                        <i class="bi bi-file-earmark-text"></i>
                        <span>Manifest</span>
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



                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'salary') ? 'active' : ''; ?>" href="salary.php">
                        <i class="bi bi-cash-stack"></i>
                        <span>Salary</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'rates') ? 'active' : ''; ?>" href="rates.php">
                        <i class="bi bi-tags"></i>
                        <span>Rate</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'expenses') ? 'active' : ''; ?>" href="expenses.php">
                        <i class="bi bi-receipt"></i>
                        <span>Expenses</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'eir') ? 'active' : ''; ?>" href="eir.php">
                        <i class="bi bi-receipt"></i>
                        <span>EIR</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'billing') ? 'active' : ''; ?>" href="billing.php">
                        <i class="bi bi-receipt"></i>
                        <span>Billing</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'employees') ? 'active' : ''; ?>" href="employees.php">
                        <i class="bi bi-people"></i>
                        <span>Employees</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'deductions') ? 'active' : ''; ?>" href="deductions.php">
                        <i class="bi bi-dash"></i>
                        <span>Deductions</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'employees_salary') ? 'active' : ''; ?>"
                        href="employees_salary.php">
                        <i class="bi bi-cash-stack"></i>
                        <span>Employee Salary</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'client_monitoring') ? 'active' : ''; ?>"
                        href="client_monitoring.php">
                        <i class="bi bi-people"></i>
                        <span>Client Monitoring</span>
                    </a>
                </li>

                <li class="nav-item mt-auto pt-3 border-top">
                    <a class="nav-link" href="logout.php">
                        <i class="bi bi-box-arrow-right"></i>
                        <span>Logout</span>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
</aside>

<!-- Floating Hamburger Menu -->
<button class="hamburger-menu" type="button" data-sidebar-toggle aria-label="Toggle sidebar">
    <i class="bi bi-list"></i>
</button>