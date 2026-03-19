<?php
// index.php (Dashboard)

// --- BEGIN BACKEND PHP (AJAX HANDLER for Dashboard Data) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action']) && $_POST['action'] === 'get_dashboard_data') {

    require_once '../includes/db_connect.php';
    header('Content-Type: application/json; charset=utf-8');

    // Default dates
    $today = date('Y-m-d');
    $seven_days_ago = date('Y-m-d', strtotime('-6 days'));
    $thirty_days_ago = date('Y-m-d', strtotime('-29 days'));

    // Get dates from request or use defaults
    $start_date_bookings = $_POST['start_date_bookings'] ?? $seven_days_ago;
    $end_date_bookings = $_POST['end_date_bookings'] ?? $today;
    $start_date_expenses = $_POST['start_date_expenses'] ?? $thirty_days_ago;
    $end_date_expenses = $_POST['end_date_expenses'] ?? $today;


    $output = [
        'success' => true,
        'counts' => [
            'active_gatepasses' => 0,
            'pending_gatepasses' => 0,
            'finished_gatepasses' => 0,
            'todays_bookings' => 0,
            'active_drivers' => 0, // Will be calculated below
            'pending_containers' => 0,
            'done_containers' => 0,
        ],
        'charts' => [
            'bookings_chart' => ['labels' => [], 'data' => []],
            'expenses_chart' => ['labels' => [], 'data' => []],
        ],
        'recent_activity' => [] // New array for activities
    ];

    try {
        // 1. Gatepass Status Counts (Same as before)
        $gp_res = $conn->query("SELECT status, COUNT(*) as count FROM gatepass GROUP BY status");
        if ($gp_res) {
            while ($row = $gp_res->fetch_assoc()) {
                if ($row['status'] == 'Active') $output['counts']['active_gatepasses'] = $row['count'];
                if ($row['status'] == 'Pending') $output['counts']['pending_gatepasses'] = $row['count'];
                if ($row['status'] == 'Finished') $output['counts']['finished_gatepasses'] = $row['count'];
            }
        } else { throw new Exception("Error fetching gatepass counts: " . $conn->error); }

        // 2. Today's Bookings Count (Same as before)
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM bookings WHERE booking_date = ?");
        $stmt->bind_param("s", $today);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $output['counts']['todays_bookings'] = $result['count'] ?? 0;

        // 3. Active Drivers Count (MODIFIED: Exclude OTHER TRUCKING)
        $drv_res = $conn->query("SELECT COUNT(*) as count FROM drivers WHERE status = 'Active' AND driver_name NOT LIKE '%OTHER TRUCKING%'");
         if ($drv_res) {
             $output['counts']['active_drivers'] = $drv_res->fetch_assoc()['count'] ?? 0;
         } else { throw new Exception("Error fetching driver counts: " . $conn->error); }

        // 4. Container Status Counts (Same as before)
        $cont_res = $conn->query("SELECT status, COUNT(*) as count FROM containers GROUP BY status");
        if ($cont_res) {
            while ($row = $cont_res->fetch_assoc()) {
                if ($row['status'] == 'Pending') $output['counts']['pending_containers'] = $row['count'];
                if ($row['status'] == 'Done') $output['counts']['done_containers'] = $row['count'];
            }
         } else { throw new Exception("Error fetching container counts: " . $conn->error); }

        // 5. Bookings Chart Data (MODIFIED: Use dynamic dates)
        $stmt = $conn->prepare("SELECT booking_date, COUNT(*) as count FROM bookings WHERE booking_date BETWEEN ? AND ? GROUP BY booking_date ORDER BY booking_date ASC");
        $stmt->bind_param("ss", $start_date_bookings, $end_date_bookings);
        $stmt->execute();
        $result = $stmt->get_result();
        $bookings_chart_data_raw = [];
        while ($row = $result->fetch_assoc()) {
             $bookings_chart_data_raw[$row['booking_date']] = $row['count'];
        }
        // Fill gaps based on the selected range
        $current_date = new DateTime($start_date_bookings);
        $end = new DateTime($end_date_bookings);
        $end->modify('+1 day'); // Include the end date
        $interval = new DateInterval('P1D');
        $period = new DatePeriod($current_date, $interval, $end);
        foreach ($period as $date) {
            $date_str = $date->format('Y-m-d');
            $output['charts']['bookings_chart']['labels'][] = $date->format('M d');
            $output['charts']['bookings_chart']['data'][] = $bookings_chart_data_raw[$date_str] ?? 0;
        }

        // 6. Expenses Chart Data (MODIFIED: Use dynamic dates)
        $stmt = $conn->prepare("SELECT expense_date, SUM(total_amount) as total FROM expenses WHERE expense_date BETWEEN ? AND ? GROUP BY expense_date ORDER BY expense_date ASC");
        $stmt->bind_param("ss", $start_date_expenses, $end_date_expenses);
        $stmt->execute();
        $result = $stmt->get_result();
        $expenses_chart_data_raw = [];
        while ($row = $result->fetch_assoc()) {
             $expenses_chart_data_raw[$row['expense_date']] = $row['total'];
        }
        // Fill gaps based on the selected range
        $current_date = new DateTime($start_date_expenses);
        $end = new DateTime($end_date_expenses);
        $end->modify('+1 day');
        $interval = new DateInterval('P1D');
        $period = new DatePeriod($current_date, $interval, $end);
         foreach ($period as $date) {
            $date_str = $date->format('Y-m-d');
            $output['charts']['expenses_chart']['labels'][] = $date->format('M d');
            $output['charts']['expenses_chart']['data'][] = $expenses_chart_data_raw[$date_str] ?? 0;
        }

        // 7. Recent Activity (NEW)
        // Combine latest 5 entries from gatepass, bookings, expenses
        $activity_limit = 5;
        $sql_activity = "
            (SELECT 'gatepass' as type, id, shipment as description, created_at as activity_time FROM gatepass ORDER BY created_at DESC LIMIT $activity_limit)
            UNION ALL
            (SELECT 'booking' as type, b.id, CONCAT(g.shipment, ' / ', c.container_no) as description, b.created_at as activity_time FROM bookings b JOIN gatepass g ON b.gatepass_id = g.id JOIN containers c ON b.container_id = c.id ORDER BY b.created_at DESC LIMIT $activity_limit)
            UNION ALL
            (SELECT 'expense' as type, id, description, created_at as activity_time FROM expenses ORDER BY created_at DESC LIMIT $activity_limit)
            ORDER BY activity_time DESC
            LIMIT $activity_limit
        ";
        $activity_res = $conn->query($sql_activity);
        if ($activity_res) {
             while ($row = $activity_res->fetch_assoc()) {
                 $output['recent_activity'][] = $row;
             }
        } else {
             error_log("Error fetching recent activity: " . $conn->error); // Log error but don't fail dashboard
        }


    } catch (Exception $e) {
        $output['success'] = false;
        $output['message'] = $e->getMessage();
         if (!headers_sent()) {
             http_response_code(500);
         }
    }

    echo json_encode($output);
    exit;
}
// --- END BACKEND PHP ---
?>

<?php $activePage = 'dashboard'; ?>
<?php include 'header.php'; ?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

        <main class="admin-main">
            <div class="container-fluid p-4 p-lg-5">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="h3 mb-0">Dashboard</h1>
                        <p class="text-muted mb-0">Welcome back! Here's an overview of the trucking operations.</p>
                    </div>
                </div>

                <div class="row g-4 mb-4">
                    <div class="col-md-6 col-xl-3">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-body d-flex align-items-center">
                                <div class="bg-primary text-white rounded-3 p-3 me-3">
                                    <i class="bi bi-card-checklist fs-2"></i>
                                </div>
                                <div>
                                    <h6 class="card-subtitle mb-1 text-muted">Active Gatepasses</h6>
                                    <h2 class="card-title mb-0" id="countActiveGatepasses">...</h2>
                                    <a href="gatepass.php" class="stretched-link"></a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <div class="card shadow-sm border-0 h-100">
                             <div class="card-body d-flex align-items-center">
                                <div class="bg-success text-white rounded-3 p-3 me-3">
                                    <i class="bi bi-calendar-check fs-2"></i>
                                </div>
                                <div>
                                    <h6 class="card-subtitle mb-1 text-muted">Bookings Today</h6>
                                    <h2 class="card-title mb-0" id="countTodaysBookings">...</h2>
                                     <a href="booking.php" class="stretched-link"></a>
                                </div>
                            </div>
                        </div>
                    </div>
                     <div class="col-md-6 col-xl-3">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-body d-flex align-items-center">
                                <div class="bg-info text-white rounded-3 p-3 me-3">
                                    <i class="bi bi-truck fs-2"></i>
                                </div>
                                <div>
                                    <h6 class="card-subtitle mb-1 text-muted">Active Drivers</h6>
                                    <h2 class="card-title mb-0" id="countActiveDrivers">...</h2>
                                     <a href="drivers.php" class="stretched-link"></a>
                                </div>
                            </div>
                        </div>
                    </div>
                     <div class="col-md-6 col-xl-3">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-body d-flex align-items-center">
                                <div class="bg-warning text-dark rounded-3 p-3 me-3">
                                     <i class="bi bi-box-seam fs-2"></i>
                                </div>
                                <div>
                                    <h6 class="card-subtitle mb-1 text-muted">Pending Containers</h6>
                                    <h2 class="card-title mb-0" id="countPendingContainers">...</h2>
                                     <a href="gatepass.php" class="stretched-link"></a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div><div class="row g-4">
                    <div class="col-lg-6">
                        <div class="card shadow-sm border-0 h-100">
                             <div class="card-header bg-light-subtle d-flex justify-content-between align-items-center">
                                 <span>Bookings</span>
                                 <div class="input-group input-group-sm" style="max-width: 250px;">
                                     <input type="text" id="bookingsDateRange" class="form-control form-control-sm" placeholder="Select date range...">
                                     <button class="btn btn-outline-secondary btn-sm" type="button" id="loadBookingsChartBtn">
                                         <i class="bi bi-search"></i>
                                     </button>
                                 </div>
                                 </div>
                            <div class="card-body">
                                <canvas id="bookingsChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card shadow-sm border-0 mb-4">
                             <div class="card-header bg-light-subtle">Gatepass Status Distribution</div>
                            <div class="card-body d-flex justify-content-center align-items-center" style="min-height: 250px;">
                                <div style="max-width: 300px; width: 100%;">
                                    <canvas id="gatepassStatusChart"></canvas>
                                </div>
                            </div>
                        </div>
                        <div class="card shadow-sm border-0">
                             <div class="card-header bg-light-subtle">Recent Activity</div>
                             <div class="card-body pt-2" style="max-height: 250px; overflow-y: auto;"> 
                                <ul class="list-group list-group-flush" id="recentActivityList">
                                    <li class="list-group-item text-muted">Loading activities...</li>
                                    </ul>
                             </div>
                        </div>
                        </div>

                     <div class="col-lg-12 mt-4">
                        <div class="card shadow-sm border-0 h-100">
                             <div class="card-header bg-light-subtle d-flex justify-content-between align-items-center">
                                 <span>Total Expenses</span>
                                  <div class="input-group input-group-sm" style="max-width: 250px;">
                                     <input type="text" id="expensesDateRange" class="form-control form-control-sm" placeholder="Select date range...">
                                     <button class="btn btn-outline-secondary btn-sm" type="button" id="loadExpensesChartBtn">
                                         <i class="bi bi-search"></i>
                                     </button>
                                 </div>
                                 </div>
                            <div class="card-body">
                                <canvas id="expensesChart"></canvas>
                            </div>
                        </div>
                    </div>

                </div></div>
        </main>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
document.addEventListener('DOMContentLoaded', () => {

    let bookingsChartInstance = null;
    let gatepassStatusChartInstance = null;
    let expensesChartInstance = null;

    // --- State for chart dates ---
    let currentBookingsStartDate = '';
    let currentBookingsEndDate = '';
    let currentExpensesStartDate = '';
    let currentExpensesEndDate = '';

     // --- Initialize Date Pickers ---
    const fpBookings = flatpickr("#bookingsDateRange", {
        mode: "range",
        dateFormat: "Y-m-d",
        defaultDate: [new Date().fp_incr(-6), new Date()], // Default last 7 days
        onChange: function(selectedDates, dateStr, instance) {
            if (selectedDates.length === 2) {
                currentBookingsStartDate = dateStr.split(' to ')[0];
                currentBookingsEndDate = dateStr.split(' to ')[1];
            } else {
                 currentBookingsStartDate = ''; currentBookingsEndDate = ''; // Clear if not range
            }
        }
    });
     // Set initial booking dates
    if (fpBookings.selectedDates.length === 2) {
        currentBookingsStartDate = fpBookings.formatDate(fpBookings.selectedDates[0], "Y-m-d");
        currentBookingsEndDate = fpBookings.formatDate(fpBookings.selectedDates[1], "Y-m-d");
    }

    const fpExpenses = flatpickr("#expensesDateRange", {
        mode: "range",
        dateFormat: "Y-m-d",
        defaultDate: [new Date().fp_incr(-29), new Date()], // Default last 30 days
        onChange: function(selectedDates, dateStr, instance) {
             if (selectedDates.length === 2) {
                currentExpensesStartDate = dateStr.split(' to ')[0];
                currentExpensesEndDate = dateStr.split(' to ')[1];
            } else {
                 currentExpensesStartDate = ''; currentExpensesEndDate = ''; // Clear if not range
            }
        }
    });
     // Set initial expense dates
     if (fpExpenses.selectedDates.length === 2) {
        currentExpensesStartDate = fpExpenses.formatDate(fpExpenses.selectedDates[0], "Y-m-d");
        currentExpensesEndDate = fpExpenses.formatDate(fpExpenses.selectedDates[1], "Y-m-d");
    }

    // --- Format Currency ---
    function formatCurrency(num) {
        return '₱ ' + parseFloat(num).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    // --- Relative Time Function (Reviewed Logic) ---
    function timeAgo(timestamp) {
        if (!timestamp) return 'Unknown time';
        try {
            // Attempt to parse the timestamp. Assumes format like 'YYYY-MM-DD HH:MM:SS'
            // The replace and 'Z' treat the DB time as UTC. Adjust if your DB uses local time.
            const past = new Date(timestamp.replace(' ', 'T') + 'Z');
             // Check if the date is valid after parsing
            if (isNaN(past.getTime())) {
                 console.error("Invalid date timestamp received:", timestamp);
                 return "Invalid date";
            }
            const now = new Date();
            const diffInSeconds = Math.floor((now - past) / 1000);

            // Handle future timestamps (shouldn't happen, but good practice)
            if (diffInSeconds < 0) return 'in the future';
            if (diffInSeconds < 2) return `1 second ago`; // Singular
            if (diffInSeconds < 60) return `${diffInSeconds} seconds ago`;

            const diffInMinutes = Math.floor(diffInSeconds / 60);
            if (diffInMinutes < 2) return `1 minute ago`; // Singular
            if (diffInMinutes < 60) return `${diffInMinutes} minutes ago`;

            const diffInHours = Math.floor(diffInMinutes / 60);
             if (diffInHours < 2) return `1 hour ago`; // Singular
            if (diffInHours < 24) return `${diffInHours} hours ago`;

            const diffInDays = Math.floor(diffInHours / 24);
            if (diffInDays === 1) return `Yesterday`;
            if (diffInDays < 7) return `${diffInDays} days ago`;

            // Older than a week, show the date
            return past.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
        } catch (e) {
             console.error("Error parsing timestamp:", timestamp, e);
             return "Invalid date format";
        }
    }


    // --- Function to fetch data and update dashboard ---
    function loadDashboardData() {
        const payload = new URLSearchParams({ action: 'get_dashboard_data' });
        if (currentBookingsStartDate && currentBookingsEndDate) {
            payload.append('start_date_bookings', currentBookingsStartDate);
            payload.append('end_date_bookings', currentBookingsEndDate);
        }
         if (currentExpensesStartDate && currentExpensesEndDate) {
            payload.append('start_date_expenses', currentExpensesStartDate);
            payload.append('end_date_expenses', currentExpensesEndDate);
        }

        fetch('index.php', {
            method: 'POST',
            body: payload
        })
        .then(response => {
            if (!response.ok) {
                 return response.text().then(text => {
                     throw new Error(`HTTP error! status: ${response.status}, response: ${text}`);
                 });
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                // Update Counts
                document.getElementById('countActiveGatepasses').textContent = data.counts.active_gatepasses || 0;
                document.getElementById('countTodaysBookings').textContent = data.counts.todays_bookings || 0;
                document.getElementById('countActiveDrivers').textContent = data.counts.active_drivers || 0;
                document.getElementById('countPendingContainers').textContent = data.counts.pending_containers || 0;

                // Update Charts
                updateBookingsChart(data.charts.bookings_chart);
                updateGatepassStatusChart(data.counts);
                updateExpensesChart(data.charts.expenses_chart);

                // Update Recent Activity
                updateRecentActivity(data.recent_activity);

            } else {
                Swal.fire('Error Loading Data', data.message || 'An unknown error occurred.', 'error');
                ['countActiveGatepasses', 'countTodaysBookings', 'countActiveDrivers', 'countPendingContainers'].forEach(id => {
                     document.getElementById(id).textContent = 'Error';
                });
                 document.getElementById('recentActivityList').innerHTML = '<li class="list-group-item text-danger">Failed to load activities</li>';
            }
        })
        .catch(error => {
            console.error('Fetch Dashboard Data Error:', error);
            Swal.fire('Request Failed', 'Could not load dashboard data. ' + error.message, 'error');
             ['countActiveGatepasses', 'countTodaysBookings', 'countActiveDrivers', 'countPendingContainers'].forEach(id => {
                 document.getElementById(id).textContent = 'Error';
            });
             document.getElementById('recentActivityList').innerHTML = '<li class="list-group-item text-danger">Failed to load activities</li>';
        });
    }

    // --- Chart Initialization/Update Functions ---
    function updateBookingsChart(chartData) {
        const ctx = document.getElementById('bookingsChart').getContext('2d');
        if (bookingsChartInstance) bookingsChartInstance.destroy();
        bookingsChartInstance = new Chart(ctx, {
            type: 'bar', data: { labels: chartData.labels, datasets: [{ label: 'Bookings', data: chartData.data, backgroundColor: 'rgba(54, 162, 235, 0.6)', borderColor: 'rgba(54, 162, 235, 1)', borderWidth: 1 }] },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }, plugins: { legend: { display: false } } }
        });
    }

     function updateGatepassStatusChart(counts) {
        const ctx = document.getElementById('gatepassStatusChart').getContext('2d');
        if (gatepassStatusChartInstance) gatepassStatusChartInstance.destroy();
        gatepassStatusChartInstance = new Chart(ctx, {
            type: 'pie', data: { labels: ['Active', 'Pending', 'Finished'], datasets: [{ label: 'Gatepass Status', data: [ counts.active_gatepasses || 0, counts.pending_gatepasses || 0, counts.finished_gatepasses || 0 ], backgroundColor: ['rgba(255, 206, 86, 0.6)', 'rgba(54, 162, 235, 0.6)', 'rgba(75, 192, 192, 0.6)'], borderColor: ['rgba(255, 206, 86, 1)', 'rgba(54, 162, 235, 1)', 'rgba(75, 192, 192, 1)'], borderWidth: 1 }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top' } } }
        });
    }

     function updateExpensesChart(chartData) {
        const ctx = document.getElementById('expensesChart').getContext('2d');
        if (expensesChartInstance) expensesChartInstance.destroy();
        expensesChartInstance = new Chart(ctx, {
            type: 'line', data: { labels: chartData.labels, datasets: [{ label: 'Total Expenses (PHP)', data: chartData.data, fill: false, borderColor: 'rgb(255, 99, 132)', tension: 0.1 }] },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { callback: value => '₱ ' + value.toLocaleString() } } }, plugins: { legend: { display: false }, tooltip: { callbacks: { label: context => `${context.dataset.label || ''}: ₱ ${context.parsed.y.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}` } } } }
        });
    }

    // --- Update Recent Activity Feed ---
    function updateRecentActivity(activities) {
        const listElement = document.getElementById('recentActivityList');
        listElement.innerHTML = ''; // Clear previous items

        if (!activities || activities.length === 0) {
            listElement.innerHTML = '<li class="list-group-item text-muted">No recent activity found.</li>';
            return;
        }

        const icons = {
             gatepass: 'bi-card-checklist text-primary',
             booking: 'bi-calendar-check text-success',
             expense: 'bi-receipt text-danger'
        };

        activities.forEach(activity => {
            const iconClass = icons[activity.type] || 'bi-info-circle text-secondary';
            const timeStr = timeAgo(activity.activity_time); // Use the updated function
            let description = '';

            switch (activity.type) {
                case 'gatepass': description = `New Gatepass: ${activity.description}`; break;
                case 'booking': description = `New Booking: ${activity.description}`; break;
                case 'expense': description = `New Expense: ${activity.description}`; break;
                default: description = activity.description || 'Unknown activity';
            }
             // Limit description length for display
            const maxDescLength = 50;
             if (description.length > maxDescLength) {
                 description = description.substring(0, maxDescLength) + '...';
             }


            const listItem = `
                <li class="list-group-item d-flex align-items-start border-0 pb-3">
                    <i class="bi ${iconClass} me-3 fs-5 pt-1"></i> 
                    <div>
                        <div class="fw-bold">${description}</div>
                        <small class="text-muted">${timeStr}</small>
                    </div>
                </li>`;
            listElement.insertAdjacentHTML('beforeend', listItem);
        });
    }

    // --- Load Button Listeners ---
    document.getElementById('loadBookingsChartBtn').addEventListener('click', loadDashboardData);
    document.getElementById('loadExpensesChartBtn').addEventListener('click', loadDashboardData);


    // Initial Load
    loadDashboardData();

});
</script>