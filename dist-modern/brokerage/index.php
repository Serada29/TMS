<?php
// index.php (Dashboard)

// --- BEGIN BACKEND PHP (AJAX HANDLER for Dashboard Data) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action']) && $_POST['action'] === 'get_dashboard_data') {

    require_once '../includes/db_connect.php';
    header('Content-Type: application/json; charset=utf-8');

    $output = [
        'success' => true,
        'counts' => [
            'active_gatepasses' => 0,
            'pending_gatepasses' => 0,
            'finished_gatepasses' => 0,
            'todays_bookings' => 0,
            'active_drivers' => 0,
            'pending_containers' => 0,
            'done_containers' => 0,
        ],
        'charts' => [
            'bookings_last_7_days' => ['labels' => [], 'data' => []],
            'expenses_last_30_days' => ['labels' => [], 'data' => []],
        ]
    ];

    try {
        // 1. Gatepass Status Counts
        $gp_res = $conn->query("SELECT status, COUNT(*) as count FROM gatepass GROUP BY status");
        if ($gp_res) {
            while ($row = $gp_res->fetch_assoc()) {
                if ($row['status'] == 'Active') $output['counts']['active_gatepasses'] = $row['count'];
                if ($row['status'] == 'Pending') $output['counts']['pending_gatepasses'] = $row['count'];
                if ($row['status'] == 'Finished') $output['counts']['finished_gatepasses'] = $row['count'];
            }
        } else { throw new Exception("Error fetching gatepass counts: " . $conn->error); }

        // 2. Today's Bookings Count
        $today = date('Y-m-d');
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM bookings WHERE booking_date = ?");
        $stmt->bind_param("s", $today);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $output['counts']['todays_bookings'] = $result['count'] ?? 0;

        // 3. Active Drivers Count
        $drv_res = $conn->query("SELECT COUNT(*) as count FROM drivers WHERE status = 'Active'");
         if ($drv_res) {
             $output['counts']['active_drivers'] = $drv_res->fetch_assoc()['count'] ?? 0;
         } else { throw new Exception("Error fetching driver counts: " . $conn->error); }


        // 4. Container Status Counts
        $cont_res = $conn->query("SELECT status, COUNT(*) as count FROM containers GROUP BY status");
        if ($cont_res) {
            while ($row = $cont_res->fetch_assoc()) {
                if ($row['status'] == 'Pending') $output['counts']['pending_containers'] = $row['count'];
                if ($row['status'] == 'Done') $output['counts']['done_containers'] = $row['count'];
            }
         } else { throw new Exception("Error fetching container counts: " . $conn->error); }


        // 5. Bookings Last 7 Days (Chart Data)
        $seven_days_ago = date('Y-m-d', strtotime('-6 days')); // Include today
        $stmt = $conn->prepare("SELECT booking_date, COUNT(*) as count FROM bookings WHERE booking_date BETWEEN ? AND ? GROUP BY booking_date ORDER BY booking_date ASC");
        $stmt->bind_param("ss", $seven_days_ago, $today);
        $stmt->execute();
        $result = $stmt->get_result();
        $bookings_chart_data = [];
        while ($row = $result->fetch_assoc()) {
             $bookings_chart_data[$row['booking_date']] = $row['count'];
        }
        // Fill gaps for days with 0 bookings
        for ($i = 0; $i < 7; $i++) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $output['charts']['bookings_last_7_days']['labels'][] = date('M d', strtotime($date)); // Format date like "Oct 26"
            $output['charts']['bookings_last_7_days']['data'][] = $bookings_chart_data[$date] ?? 0;
        }
        // Reverse arrays so the chart shows oldest to newest
        $output['charts']['bookings_last_7_days']['labels'] = array_reverse($output['charts']['bookings_last_7_days']['labels']);
        $output['charts']['bookings_last_7_days']['data'] = array_reverse($output['charts']['bookings_last_7_days']['data']);

        // 6. Expenses Last 30 Days (Chart Data)
        $thirty_days_ago = date('Y-m-d', strtotime('-29 days')); // Include today
        $stmt = $conn->prepare("SELECT expense_date, SUM(total_amount) as total FROM expenses WHERE expense_date BETWEEN ? AND ? GROUP BY expense_date ORDER BY expense_date ASC");
        $stmt->bind_param("ss", $thirty_days_ago, $today);
        $stmt->execute();
        $result = $stmt->get_result();
        $expenses_chart_data = [];
        while ($row = $result->fetch_assoc()) {
             $expenses_chart_data[$row['expense_date']] = $row['total'];
        }
        // Fill gaps for days with 0 expenses
         for ($i = 0; $i < 30; $i++) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $output['charts']['expenses_last_30_days']['labels'][] = date('M d', strtotime($date));
            $output['charts']['expenses_last_30_days']['data'][] = $expenses_chart_data[$date] ?? 0;
        }
        $output['charts']['expenses_last_30_days']['labels'] = array_reverse($output['charts']['expenses_last_30_days']['labels']);
        $output['charts']['expenses_last_30_days']['data'] = array_reverse($output['charts']['expenses_last_30_days']['data']);


    } catch (Exception $e) {
        $output['success'] = false;
        $output['message'] = $e->getMessage();
         // Ensure correct status code on error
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
                             <div class="card-header bg-light-subtle">Bookings (Last 7 Days)</div>
                            <div class="card-body">
                                <canvas id="bookingsChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                         <div class="card shadow-sm border-0 h-100">
                             <div class="card-header bg-light-subtle">Gatepass Status Distribution</div>
                            <div class="card-body d-flex justify-content-center align-items-center">
                                <div style="max-width: 300px; width: 100%;">
                                    <canvas id="gatepassStatusChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>

                     <div class="col-lg-12 mt-4">
                        <div class="card shadow-sm border-0 h-100">
                             <div class="card-header bg-light-subtle">Total Expenses (Last 30 Days)</div>
                            <div class="card-body">
                                <canvas id="expensesChart"></canvas>
                            </div>
                        </div>
                    </div>

                </div></div>
        </main>

<?php include 'footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {

    let bookingsChartInstance = null;
    let gatepassStatusChartInstance = null;
    let expensesChartInstance = null;

    // Function to fetch data and update dashboard
    function loadDashboardData() {
        fetch('index.php', { // Assuming index.php handles the request
            method: 'POST',
            body: new URLSearchParams({ action: 'get_dashboard_data' })
        })
        .then(response => {
            if (!response.ok) {
                 // Try to get error text for better debugging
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
                updateBookingsChart(data.charts.bookings_last_7_days);
                updateGatepassStatusChart(data.counts); // Pass all counts for pie chart
                updateExpensesChart(data.charts.expenses_last_30_days);

            } else {
                Swal.fire('Error Loading Data', data.message || 'An unknown error occurred.', 'error');
                // Display 'Error' in cards on failure
                document.getElementById('countActiveGatepasses').textContent = 'Error';
                document.getElementById('countTodaysBookings').textContent = 'Error';
                document.getElementById('countActiveDrivers').textContent = 'Error';
                document.getElementById('countPendingContainers').textContent = 'Error';
            }
        })
        .catch(error => {
            console.error('Fetch Dashboard Data Error:', error);
            Swal.fire('Request Failed', 'Could not load dashboard data. ' + error.message, 'error');
             // Display 'Error' in cards on failure
            document.getElementById('countActiveGatepasses').textContent = 'Error';
            document.getElementById('countTodaysBookings').textContent = 'Error';
            document.getElementById('countActiveDrivers').textContent = 'Error';
            document.getElementById('countPendingContainers').textContent = 'Error';
        });
    }

    // --- Chart Initialization/Update Functions ---

    function updateBookingsChart(chartData) {
        const ctx = document.getElementById('bookingsChart').getContext('2d');
        if (bookingsChartInstance) {
            bookingsChartInstance.destroy(); // Destroy previous instance if exists
        }
        bookingsChartInstance = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: chartData.labels,
                datasets: [{
                    label: 'Bookings',
                    data: chartData.data,
                    backgroundColor: 'rgba(54, 162, 235, 0.6)', // Blue
                    borderColor: 'rgba(54, 162, 235, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                             stepSize: 1 // Ensure integer steps for counts
                        }
                    }
                },
                plugins: {
                    legend: { display: false },
                    title: { display: false }
                }
            }
        });
    }

     function updateGatepassStatusChart(counts) {
        const ctx = document.getElementById('gatepassStatusChart').getContext('2d');
         if (gatepassStatusChartInstance) {
             gatepassStatusChartInstance.destroy();
         }
        gatepassStatusChartInstance = new Chart(ctx, {
            type: 'pie',
            data: {
                labels: ['Active', 'Pending', 'Finished'],
                datasets: [{
                    label: 'Gatepass Status',
                    data: [
                        counts.active_gatepasses || 0,
                        counts.pending_gatepasses || 0,
                        counts.finished_gatepasses || 0
                    ],
                    backgroundColor: [
                        'rgba(255, 206, 86, 0.6)', // Yellow (Active - using warning color)
                        'rgba(54, 162, 235, 0.6)',  // Blue (Pending)
                        'rgba(75, 192, 192, 0.6)'   // Green (Finished)
                    ],
                     borderColor: [
                         'rgba(255, 206, 86, 1)',
                         'rgba(54, 162, 235, 1)',
                         'rgba(75, 192, 192, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false, // Allow resizing within container
                 plugins: {
                    legend: {
                        position: 'top',
                    },
                    title: { display: false }
                }
            }
        });
    }

     function updateExpensesChart(chartData) {
        const ctx = document.getElementById('expensesChart').getContext('2d');
         if (expensesChartInstance) {
             expensesChartInstance.destroy();
         }
        expensesChartInstance = new Chart(ctx, {
            type: 'line',
            data: {
                labels: chartData.labels,
                datasets: [{
                    label: 'Total Expenses (PHP)',
                    data: chartData.data,
                    fill: false,
                    borderColor: 'rgb(255, 99, 132)', // Red
                    tension: 0.1
                }]
            },
            options: {
                 responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                         ticks: {
                            // Format Y-axis as currency
                             callback: function(value, index, values) {
                                return '₱ ' + value.toLocaleString();
                            }
                        }
                    }
                },
                plugins: {
                     legend: { display: false },
                    title: { display: false },
                     tooltip: {
                         callbacks: {
                             label: function(context) {
                                let label = context.dataset.label || '';
                                if (label) { label += ': '; }
                                if (context.parsed.y !== null) {
                                    label += '₱ ' + context.parsed.y.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                                }
                                return label;
                            }
                        }
                    }
                }
            }
        });
    }

    // Initial Load
    loadDashboardData();

});
</script>