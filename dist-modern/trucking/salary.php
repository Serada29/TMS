<?php
// salary.php

// --- BEGIN BACKEND PHP (AJAX/DOWNLOAD HANDLER) ---
if (!empty($_REQUEST['action'])) {

    require_once '../includes/db_connect.php';

    $action = $_REQUEST['action'];

    // --- HELPER FUNCTION to run the main query ---
    // MODIFIED: Added WHERE clause to exclude OTHER TRUCKING
    function getSalaryData($conn, $start_date, $end_date) {
        $stmt = $conn->prepare("
            SELECT
                d.id, d.driver_name, d.pahinante_name,
                COALESCE(e.total_trips, 0) AS total_trips,
                COALESCE(e.total_driver_earnings, 0) AS total_driver_earnings,
                COALESCE(e.total_pahinante_earnings, 0) AS total_pahinante_earnings
            FROM
                drivers d
            LEFT JOIN (
                SELECT
                    driver_id,
                    COUNT(b.id) AS total_trips,
                    SUM(COALESCE(r.rate * (r.drate / 100), 0)) AS total_driver_earnings,
                    SUM(COALESCE(r.rate * (r.prate / 100), 0)) AS total_pahinante_earnings
                FROM
                    bookings b
                LEFT JOIN
                    rates r ON b.location = r.location
                WHERE
                    b.booking_date BETWEEN ? AND ?
                GROUP BY
                    driver_id
            ) e ON d.id = e.driver_id
            WHERE d.driver_name NOT LIKE '%OTHER TRUCKING%' -- <<< ADDED THIS FILTER
            ORDER BY
                d.driver_name;
        ");
        // <<<< END OF MODIFIED QUERY >>>>

        $stmt->bind_param("ss", $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result();
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        return $data;
    }

    // --- Handle AJAX Requests ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json; charset=utf-8');

        // GET SALARY SUMMARY (for main table)
        if ($action === 'get_salary_summary') {
            $start_date = $_POST['start_date'] ?? date('Y-m-d');
            $end_date = $_POST['end_date'] ?? date('Y-m-d');
            $data = getSalaryData($conn, $start_date, $end_date);
            echo json_encode(['data' => $data]);
            exit;
        }

        // GET PAYSLIP DETAILS (for modal)
        if ($action === 'get_payslip_details') {
            $driver_id = intval($_POST['driver_id'] ?? 0);
            $start_date = $_POST['start_date'] ?? date('Y-m-d');
            $end_date = $_POST['end_date'] ?? date('Y-m-d');

            // 1. Get Trips/Earnings
            $stmt = $conn->prepare("
                SELECT
                    b.booking_date,
                    c.container_no,
                    b.location,
                    COALESCE(r.rate, 0) AS rate,
                    COALESCE(r.drate, 0) AS drate,
                    COALESCE(r.prate, 0) AS prate,
                    COALESCE(r.rate * (r.drate / 100), 0) AS driver_earning,
                    COALESCE(r.rate * (r.prate / 100), 0) AS pahinante_earning
                FROM
                    bookings b
                JOIN
                    containers c ON b.container_id = c.id
                LEFT JOIN
                    rates r ON b.location = r.location
                WHERE
                    b.driver_id = ? AND b.booking_date BETWEEN ? AND ?
                ORDER BY
                    b.booking_date ASC
            ");
            $stmt->bind_param("iss", $driver_id, $start_date, $end_date);
            $stmt->execute();
            $trips = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

            echo json_encode(['success' => true, 'trips' => $trips]);
            exit;
        }
    }

    // --- END BACKEND PHP ---
}
?>

<?php $activePage = 'salary'; ?>
<?php include 'header.php'; ?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

        <main class="admin-main">
            <div class="container-fluid p-4 p-lg-5">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="h3 mb-0">Salary Report</h1>
                        <p class="text-muted mb-0">Generate payroll summaries and download reports.</p>
                    </div>
                    <div class="d-flex gap-2">
                        </div>
                </div>

                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-body">
                        <div class="row g-3 align-items-center">
                            <div class="col-md-5">
                                <label for="payrollPeriod" class="form-label">Select Payroll Period</label>
                                <div class="input-group">
                                    <input type="text" id="payrollPeriod" class="form-control" placeholder="Select date range...">
                                    <button class="btn btn-primary" type="button" id="loadSalaryBtn">
                                        <i class="bi bi-search"></i> Load
                                    </button>
                                </div>
                                </div>
                            <div class="col-md-7 text-md-end">
                                <h5 class="mb-1 text-muted">Total Earnings (Selected Period)</h5>
                                <h3 class="mb-0" id="totalEarningsDisplay">₱ 0.00</h3>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm border-0">
                    <div class="card-header bg-light-subtle">
                        <h5 class="mb-0">Payroll Summary</h5>
                    </div>
                    <div class="card-body">
                        <table id="salarySummaryTable" class="table table-hover table-bordered" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th>Driver</th>
                                    <th>Pahinante</th>
                                    <th>Trips</th>
                                    <th>Driver Earnings</th>
                                    <th>Pahinante Earnings</th>
                                    <th class="text-center">View</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>

<div class="modal fade" id="viewPayslipModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen modal-dialog-centered">
        <div class="modal-content rounded-4">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">View Payslip</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row">
                    <div class="col-lg-6 mb-4 mb-lg-0 border-end">
                        <h4 class="text-center">DRIVER</h4>
                        <div class="d-flex justify-content-between mb-2">
                            <span>EMPLOYEE NAME:</span>
                            <strong id="payslip_driver_name"></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3 border-bottom pb-2">
                            <span>PAYROLL PERIOD:</span>
                            <strong id="payslip_period_driver"></strong>
                        </div>

                        <h5>Net Pay Computation</h5>
                        <table class="table table-sm table-bordered" id="driver_trips_table">
                            <thead class="table-light">
                                <tr>
                                    <th>Container #</th>
                                    <th>Date</th>
                                    <th>Location</th>
                                    <th>Rate</th>
                                    <th>%</th>
                                    <th>Earning</th>
                                </tr>
                            </thead>
                            <tbody>
                                </tbody>
                            <tfoot>
                                <tr class="table-light">
                                    <th colspan="5" class="text-end">Total Earnings:</th>
                                    <th class="text-end" id="driver_total_earnings"></th>
                                </tr>
                            </tfoot>
                        </table>

                        <div class="text-end bg-light-subtle p-3 rounded">
                            <h4 class="mb-0">TOTAL PAY: <span class="text-success" id="driver_total_pay_display"></span></h4>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <h4 class="text-center">HELPER</h4>
                        <div class="d-flex justify-content-between mb-2">
                            <span>EMPLOYEE NAME:</span>
                            <strong id="payslip_pahinante_name"></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3 border-bottom pb-2">
                            <span>PAYROLL PERIOD:</span>
                            <strong id="payslip_period_pahinante"></strong>
                        </div>

                        <h5>Net Pay Computation</h5>
                        <table class="table table-sm table-bordered" id="pahinante_trips_table">
                            <thead class="table-light">
                                <tr>
                                    <th>Container #</th>
                                    <th>Date</th>
                                    <th>Location</th>
                                    <th>Rate</th>
                                    <th>%</th>
                                    <th>Earning</th>
                                </tr>
                            </thead>
                            <tbody>
                                </tbody>
                            <tfoot>
                                <tr class="table-light">
                                    <th colspan="5" class="text-end">Total Earnings:</th>
                                    <th class="text-end" id="pahinante_total_earnings"></th>
                                </tr>
                            </tfoot>
                        </table>

                        <div class="text-end bg-light-subtle p-3 rounded">
                            <h4 class="mb-0">TOTAL PAY: <span class="text-success" id="pahinante_total_pay_display"></span></h4>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>


<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
$(document).ready(function() {

    // --- SweetAlert Toast ---
    const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
        didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer)
            toast.addEventListener('mouseleave', Swal.resumeTimer)
        }
    });

    // --- State for selected dates ---
    let currentStartDate = '';
    let currentEndDate = '';

    // --- Format Currency ---
    function formatCurrency(num) {
        return '₱ ' + parseFloat(num).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    // --- Initialize Date Pickers ---
    const fpRange = flatpickr("#payrollPeriod", {
        mode: "range",
        dateFormat: "Y-m-d",
        // MODIFIED: Removed onChange reload
        onChange: function(selectedDates, dateStr, instance) {
            if (selectedDates.length === 2) {
                currentStartDate = dateStr.split(' to ')[0];
                currentEndDate = dateStr.split(' to ')[1];
                // salaryTable.ajax.reload(); // <<< REMOVED THIS LINE
            } else {
                 // Clear dates if range is incomplete/cleared
                 currentStartDate = '';
                 currentEndDate = '';
            }
        }
    });

    // Set default range to last 7 days and initialize state variables
    const today = new Date();
    const lastWeek = new Date();
    lastWeek.setDate(today.getDate() - 6);
    currentStartDate = fpRange.formatDate(lastWeek, "Y-m-d"); // Set state
    currentEndDate = fpRange.formatDate(today, "Y-m-d");   // Set state
    fpRange.setDate([currentStartDate, currentEndDate], false); // Set UI, don't trigger onChange

    // --- Initialize DataTable ---
    var salaryTable = $('#salarySummaryTable').DataTable({
        ajax: {
            url: 'salary.php',
            type: 'POST',
            data: function(d) {
                d.action = 'get_salary_summary';
                d.start_date = currentStartDate; // Use state variables
                d.end_date = currentEndDate;   // Use state variables
            },
            dataSrc: 'data'
        },
        columns: [
            { data: 'driver_name' },
            { data: 'pahinante_name' },
            { data: 'total_trips' },
            {
                data: 'total_driver_earnings',
                render: formatCurrency
            },
            {
                data: 'total_pahinante_earnings',
                render: formatCurrency
            },
            {
                data: null,
                className: 'text-center',
                orderable: false,
                searchable: false,
                render: function(data, type, row) {
                    return `<button class="btn btn-sm btn-info view-payslip-btn" data-row='${JSON.stringify(row)}' title="View Payslip">
                                <i class="bi bi-eye"></i>
                            </button>`;
                }
            }
        ],
        responsive: true,
        order: [[0, 'asc']],
        drawCallback: function( settings ) {
            let totalEarnings = 0;
            // Ensure data exists before trying to iterate
            const tableData = this.api().rows({ page: 'current' }).data();
            if (tableData && tableData.length > 0) {
                 tableData.each(function (row) {
                    totalEarnings += parseFloat(row.total_driver_earnings || 0);
                    totalEarnings += parseFloat(row.total_pahinante_earnings || 0);
                 });
            }
            $('#totalEarningsDisplay').text(formatCurrency(totalEarnings));
        }
    });

    // --- START: Added Load Button Click Listener ---
    $('#loadSalaryBtn').on('click', function() {
        if (!currentStartDate || !currentEndDate) {
            Swal.fire('Error', 'Please select a valid date range.', 'error');
            return;
        }
        salaryTable.ajax.reload(); // Reload table data with current dates
    });
    // --- END: Added Load Button Click Listener ---


    // --- VIEW PAYSLIP MODAL ---
    $('#salarySummaryTable tbody').on('click', '.view-payslip-btn', function() {
        const rowData = $(this).data('row');
         // Use the current state dates for the payslip period
        const periodText = `${currentStartDate} - ${currentEndDate}`;

        // Set basic info
        $('#payslip_driver_name').text(rowData.driver_name);
        $('#payslip_pahinante_name').text(rowData.pahinante_name);
        $('#payslip_period_driver, #payslip_period_pahinante').text(periodText);


        // Show loading
        $('#driver_trips_table tbody').html('<tr><td colspan="6" class="text-center">Loading trips...</td></tr>');
        $('#pahinante_trips_table tbody').html('<tr><td colspan="6" class="text-center">Loading trips...</td></tr>');

        // Fetch detailed trips using the current state dates
        fetch('salary.php', {
            method: 'POST',
            body: new URLSearchParams({
                action: 'get_payslip_details',
                driver_id: rowData.id,
                start_date: currentStartDate, // Use state variable
                end_date: currentEndDate    // Use state variable
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                let driverTbody = '';
                let pahinanteTbody = '';
                let driverTotal = 0;
                let pahinanteTotal = 0;

                data.trips.forEach(trip => {
                    driverTbody += `
                        <tr>
                            <td>${trip.container_no}</td>
                            <td>${trip.booking_date}</td>
                            <td>${trip.location}</td>
                            <td class="text-end">${formatCurrency(trip.rate)}</td>
                            <td class="text-end">${trip.drate}%</td>
                            <td class="text-end">${formatCurrency(trip.driver_earning)}</td>
                        </tr>
                    `;
                    driverTotal += parseFloat(trip.driver_earning);

                    pahinanteTbody += `
                        <tr>
                            <td>${trip.container_no}</td>
                            <td>${trip.booking_date}</td>
                            <td>${trip.location}</td>
                            <td class="text-end">${formatCurrency(trip.rate)}</td>
                            <td class="text-end">${trip.prate}%</td>
                            <td class="text-end">${formatCurrency(trip.pahinante_earning)}</td>
                        </tr>
                    `;
                    pahinanteTotal += parseFloat(trip.pahinante_earning);
                });

                if(data.trips.length === 0) {
                    driverTbody = '<tr><td colspan="6" class="text-center">No trips found for this period.</td></tr>';
                    pahinanteTbody = '<tr><td colspan="6" class="text-center">No trips found for this period.</td></tr>';
                }

                $('#driver_trips_table tbody').html(driverTbody);
                $('#pahinante_trips_table tbody').html(pahinanteTbody);

                // Set footer totals
                $('#driver_total_earnings').text(formatCurrency(driverTotal));
                $('#pahinante_total_earnings').text(formatCurrency(pahinanteTotal));

                // Set TOTAL PAY display in modal footer
                $('#driver_total_pay_display').text(formatCurrency(driverTotal));
                $('#pahinante_total_pay_display').text(formatCurrency(pahinanteTotal));

            } else {
                Swal.fire('Error', 'Could not load payslip details.', 'error');
            }
        });

        new bootstrap.Modal($('#viewPayslipModal')).show();
    });

     // Initial load after setting dates
     $('#loadSalaryBtn').trigger('click');

});
</script>
<?php include 'footer.php'; ?>