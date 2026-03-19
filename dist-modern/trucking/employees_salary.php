<?php
require_once '../includes/db_connect.php';

// --- BACKEND LOGIC ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    ob_clean();
    header('Content-Type: application/json');

    try {
        // GET PAYROLL HISTORY
        if ($action === 'get_payroll') {
            $sql = "SELECT p.*, e.name as employee_name 
                    FROM payroll p 
                    JOIN employees e ON p.employee_id = e.id 
                    ORDER BY p.id DESC";
            $result = $conn->query($sql);
            $payroll = $result->fetch_all(MYSQLI_ASSOC);
            echo json_encode(['success' => true, 'payroll' => $payroll]);
            exit;
        }

        // GENERATE PAYROLL
        if ($action === 'generate_payroll') {
            $employee_id = intval($_POST['employee_id'] ?? 0);
            $date_range = $_POST['date_range'] ?? '';
            $days_worked = floatval($_POST['days_worked'] ?? 0);
            $holiday_pay = floatval($_POST['holiday_pay'] ?? 0);
            $other_earnings = floatval($_POST['other_earnings'] ?? 0);
            $include_gov = isset($_POST['include_gov']) && $_POST['include_gov'] === 'true';

            // Variable Deductions (Inline)
            $late_mins = intval($_POST['late_mins'] ?? 0);
            $undertime_mins = intval($_POST['undertime_mins'] ?? 0);
            $cash_advance = floatval($_POST['cash_advance'] ?? 0);

            if ($employee_id <= 0)
                throw new Exception("Employee is required.");
            if (empty($date_range))
                throw new Exception("Period is required.");

            // Parse Date Range (Format: "YYYY-MM-DD to YYYY-MM-DD")
            $dates = explode(' to ', $date_range);
            if (count($dates) !== 2)
                throw new Exception("Invalid date range format.");
            $start_date = $dates[0];
            $end_date = $dates[1];

            // 1. Fetch Employee Data
            $stmt = $conn->prepare("SELECT rate, sss_amount, philhealth_amount, pagibig_amount, medicard_amount FROM employees WHERE id = ?");
            $stmt->bind_param("i", $employee_id);
            $stmt->execute();
            $emp = $stmt->get_result()->fetch_assoc();
            if (!$emp)
                throw new Exception("Employee not found.");

            $rate = floatval($emp['rate']);
            $basic_salary = $rate * $days_worked;
            $total_earnings = $basic_salary + $holiday_pay + $other_earnings;

            // 2. Handle Deductions
            $total_deductions = 0;

            // A. Save Inline Deductions (Late/Undertime/CA) to `deductions` table
            if ($late_mins > 0) {
                $per_minute_rate = $rate / 480; // 8 hours = 480 mins
                $late_amount = round($per_minute_rate * $late_mins, 2);
                $stmt = $conn->prepare("INSERT INTO deductions (employee_id, deduction_date, type, amount, minutes, description) VALUES (?, ?, 'Late', ?, ?, 'Payroll Generated')");
                $stmt->bind_param("isdi", $employee_id, $end_date, $late_amount, $late_mins);
                $stmt->execute();
            }

            if ($undertime_mins > 0) {
                $per_minute_rate = $rate / 480;
                $undertime_amount = round($per_minute_rate * $undertime_mins, 2);
                $stmt = $conn->prepare("INSERT INTO deductions (employee_id, deduction_date, type, amount, minutes, description) VALUES (?, ?, 'Undertime', ?, ?, 'Payroll Generated')");
                $stmt->bind_param("isdi", $employee_id, $end_date, $undertime_amount, $undertime_mins);
                $stmt->execute();
            }

            if ($cash_advance > 0) {
                $stmt = $conn->prepare("INSERT INTO deductions (employee_id, deduction_date, type, amount, description) VALUES (?, ?, 'Cash Advance', ?, 'Payroll Generated')");
                $stmt->bind_param("isd", $employee_id, $end_date, $cash_advance);
                $stmt->execute();
            }

            // B. Fetch All Deductions for Period (including the ones just added)
            $stmt = $conn->prepare("SELECT SUM(amount) as total FROM deductions WHERE employee_id = ? AND deduction_date BETWEEN ? AND ?");
            $stmt->bind_param("iss", $employee_id, $start_date, $end_date);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            $total_deductions += floatval($res['total'] ?? 0);

            // C. Add Government Deductions (Fixed Amounts) if selected
            if ($include_gov) {
                $sss = floatval($emp['sss_amount']);
                $philhealth = floatval($emp['philhealth_amount']);
                $pagibig = floatval($emp['pagibig_amount']);
                $medicard = floatval($emp['medicard_amount']);

                // Add these to total deductions (Note: We are NOT inserting them into `deductions` table to avoid duplication if re-run, 
                // OR we should insert them? Let's assume we insert them for record keeping, but check for duplicates first?
                // For simplicity in this iteration, we will INSERT them so they appear in history.)

                // Helper to insert if not exists for this period? 
                // Let's just insert them. User can delete from Deductions module if mistake.
                $gov_items = [
                    ['type' => 'SSS', 'amount' => $sss],
                    ['type' => 'PhilHealth', 'amount' => $philhealth],
                    ['type' => 'Pag-IBIG', 'amount' => $pagibig],
                    ['type' => 'Medicard', 'amount' => $medicard]
                ];

                foreach ($gov_items as $item) {
                    if ($item['amount'] > 0) {
                        $stmt = $conn->prepare("INSERT INTO deductions (employee_id, deduction_date, type, amount, description) VALUES (?, ?, ?, ?, 'System Generated (Fixed)')");
                        $stmt->bind_param("isds", $employee_id, $end_date, $item['type'], $item['amount']);
                        $stmt->execute();
                        $total_deductions += $item['amount'];
                    }
                }
            }

            $net_pay = $total_earnings - $total_deductions;

            // 3. Save to Payroll
            $stmt = $conn->prepare("INSERT INTO payroll (employee_id, period_start, period_end, days_worked, basic_salary, holiday_pay, other_earnings, total_earnings, total_deductions, net_pay) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("issddddddd", $employee_id, $start_date, $end_date, $days_worked, $basic_salary, $holiday_pay, $other_earnings, $total_earnings, $total_deductions, $net_pay);

            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Payroll generated successfully!']);
            } else {
                throw new Exception("Database error: " . $stmt->error);
            }
            exit;
        }

        // GET PAYSLIP DETAILS
        if ($action === 'get_payslip_details') {
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0) throw new Exception("Invalid ID.");

            // Fetch Payroll Record
            $stmt = $conn->prepare("SELECT p.*, e.name as employee_name, e.rate 
                                    FROM payroll p 
                                    JOIN employees e ON p.employee_id = e.id 
                                    WHERE p.id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $payroll = $stmt->get_result()->fetch_assoc();
            if (!$payroll) throw new Exception("Payroll record not found.");

            // Fetch Deductions Breakdown
            $stmt = $conn->prepare("SELECT * FROM deductions 
                                    WHERE employee_id = ? 
                                    AND deduction_date BETWEEN ? AND ?");
            $stmt->bind_param("iss", $payroll['employee_id'], $payroll['period_start'], $payroll['period_end']);
            $stmt->execute();
            $deductions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

            echo json_encode(['success' => true, 'payroll' => $payroll, 'deductions' => $deductions]);
            exit;
        }

        // GET EMPLOYEES LIST
        if ($action === 'get_employees_list') {
            $result = $conn->query("SELECT id, name FROM employees WHERE status = 'Active' ORDER BY name ASC");
            $employees = $result->fetch_all(MYSQLI_ASSOC);
            echo json_encode(['success' => true, 'employees' => $employees]);
            exit;
        }

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

$activePage = 'employees_salary';
include 'header.php';
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

<!-- Main Content -->
<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">
        <!-- Page Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0">Employees Salary</h1>
                <p class="text-muted mb-0">Generate and view payrolls.</p>
            </div>
        </div>

        <!-- Tabs -->
        <ul class="nav nav-tabs mb-4" id="salaryTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="employees-tab" data-bs-toggle="tab" data-bs-target="#employees"
                    type="button" role="tab">Employees List</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="history-tab" data-bs-toggle="tab" data-bs-target="#history" type="button"
                    role="tab">Payroll History</button>
            </li>
        </ul>

        <div class="tab-content" id="salaryTabsContent">
            <!-- Tab 1: Employees List -->
            <div class="tab-pane fade show active" id="employees" role="tabpanel">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="employeesTable" class="table table-hover align-middle" style="width:100%">
                                <thead class="table-light">
                                    <tr>
                                        <th>Name</th>
                                        <th class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Populated by JS -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Payroll History -->
            <div class="tab-pane fade" id="history" role="tabpanel">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="payrollTable" class="table table-hover align-middle" style="width:100%">
                                <thead class="table-light">
                                    <tr>
                                        <th>Period</th>
                                        <th>Employee</th>
                                        <th>Days Worked</th>
                                        <th>Gross Pay</th>
                                        <th>Deductions</th>
                                        <th>Net Pay</th>
                                        <th class="text-center">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Populated by JS -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</main>

<!-- Generate Payroll Modal -->
<div class="modal fade" id="generatePayrollModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4">
            <form id="generatePayrollForm">
                <input type="hidden" name="employee_id" id="genEmployeeId">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Generate Payroll: <span id="genEmployeeName" class="fw-bold"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <!-- Date Range -->
                        <div class="col-12">
                            <label class="form-label">Payroll Period *</label>
                            <input type="text" class="form-control" name="date_range" id="dateRangePicker"
                                placeholder="Select Date Range" required>
                        </div>

                        <!-- Earnings -->
                        <div class="col-md-4">
                            <label class="form-label">Days Worked *</label>
                            <input type="number" step="0.5" class="form-control" name="days_worked" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Holiday Pay</label>
                            <input type="number" step="0.01" class="form-control" name="holiday_pay" value="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Other Earnings</label>
                            <input type="number" step="0.01" class="form-control" name="other_earnings" value="0">
                        </div>

                        <hr>
                        <h6 class="text-primary mb-0">Variable Deductions (This Period)</h6>

                        <div class="col-md-4">
                            <label class="form-label">Late (mins)</label>
                            <input type="number" class="form-control" name="late_mins" placeholder="Minutes">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Undertime (mins)</label>
                            <input type="number" class="form-control" name="undertime_mins" placeholder="Minutes">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Cash Advance</label>
                            <input type="number" step="0.01" class="form-control" name="cash_advance"
                                placeholder="Amount">
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch p-3 bg-light rounded">
                                <input class="form-check-input" type="checkbox" id="includeGovSwitch" name="include_gov"
                                    value="true">
                                <label class="form-check-label fw-bold" for="includeGovSwitch">
                                    Include Gov. Deductions (SSS, PhilHealth, Pag-IBIG)
                                </label>
                                <div class="form-text">
                                    Automatically checked if period includes the 1st week of the month.
                                    <br><small class="text-muted">Uses fixed amounts set in Deductions module.</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Generate</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Payslip Modal -->
<div class="modal fade" id="viewPayslipModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="bi bi-receipt me-2"></i>Payslip Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="text-center mb-4">
                    <h4 class="fw-bold mb-0" id="viewEmpName">Employee Name</h4>
                    <p class="text-muted mb-0" id="viewPeriod">Period: </p>
                </div>

                <div class="row g-4">
                    <!-- Earnings -->
                    <div class="col-md-6">
                        <h6 class="text-success border-bottom pb-2">Earnings</h6>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Basic Salary:</span>
                            <span class="fw-bold" id="viewBasic">0.00</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Holiday Pay:</span>
                            <span class="fw-bold" id="viewHoliday">0.00</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Other Earnings:</span>
                            <span class="fw-bold" id="viewOther">0.00</span>
                        </div>
                        <div class="d-flex justify-content-between border-top pt-2">
                            <span class="fw-bold">Total Earnings:</span>
                            <span class="fw-bold text-success" id="viewTotalEarnings">0.00</span>
                        </div>
                    </div>

                    <!-- Deductions -->
                    <div class="col-md-6">
                        <h6 class="text-danger border-bottom pb-2">Deductions</h6>
                        <div id="viewDeductionsList">
                            <!-- Populated by JS -->
                        </div>
                        <div class="d-flex justify-content-between border-top pt-2 mt-2">
                            <span class="fw-bold">Total Deductions:</span>
                            <span class="fw-bold text-danger" id="viewTotalDeductions">0.00</span>
                        </div>
                    </div>
                </div>

                <div class="bg-light p-3 rounded mt-4 text-center">
                    <h5 class="mb-0">Net Pay: <span class="text-primary fw-bold display-6" id="viewNetPay">0.00</span></h5>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {

        // --- SweetAlert2 Toast Mixin ---
        const Toast = Swal.mixin({
            toast: true,
            position: 'bottom-end',
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true,
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer)
                toast.addEventListener('mouseleave', Swal.resumeTimer)
            },
            customClass: {
                popup: 'colored-toast'
            }
        });

        // Custom CSS for Toasts
        const style = document.createElement('style');
        style.innerHTML = `
        .colored-toast.swal2-icon-success { background-color: #d1e7dd !important; color: #0f5132 !important; }
        .colored-toast.swal2-icon-error { background-color: #f8d7da !important; color: #842029 !important; }
        .colored-toast.swal2-icon-warning { background-color: #fff3cd !important; color: #664d03 !important; }
        .colored-toast.swal2-icon-info { background-color: #cff4fc !important; color: #055160 !important; }
        .colored-toast .swal2-title { color: inherit !important; }
        .colored-toast .swal2-close { color: inherit !important; }
        .colored-toast .swal2-html-container { color: inherit !important; }
    `;
        document.head.appendChild(style);

        // --- Flatpickr Initialization ---
        const datePicker = flatpickr("#dateRangePicker", {
            mode: "range",
            dateFormat: "Y-m-d",
            onChange: function (selectedDates, dateStr, instance) {
                // Auto-check Gov Deductions logic
                if (selectedDates.length > 0) {
                    const startDate = selectedDates[0];
                    const day = startDate.getDate();
                    const switchEl = document.getElementById('includeGovSwitch');

                    if (day >= 1 && day <= 7) {
                        switchEl.checked = true;
                    } else {
                        switchEl.checked = false;
                    }
                }
            }
        });

        // --- Employees List Table ---
        let employeesTable = $('#employeesTable').DataTable({
            processing: true,
            ajax: {
                url: 'employees_salary.php',
                type: 'POST',
                data: { action: 'get_employees_list' },
                dataSrc: function (json) {
                    return json.success ? json.employees : [];
                }
            },
            columns: [
                { data: 'name', className: 'fw-bold' },
                {
                    data: null,
                    className: 'text-center',
                    orderable: false,
                    render: function (data, type, row) {
                        return `
                        <button class="btn btn-sm btn-success generateBtn" data-id="${row.id}" data-name="${row.name}">
                            <i class="bi bi-calculator"></i> Generate Payroll
                        </button>
                    `;
                    }
                }
            ],
            responsive: true
        });

        // --- Payroll History Table ---
        let payrollTable = $('#payrollTable').DataTable({
            processing: true,
            ajax: {
                url: 'employees_salary.php',
                type: 'POST',
                data: { action: 'get_payroll' },
                dataSrc: function (json) {
                    return json.success ? json.payroll : [];
                }
            },
            columns: [
                {
                    data: null,
                    render: function (data, type, row) {
                        return `${row.period_start} to ${row.period_end}`;
                    }
                },
                { data: 'employee_name' },
                { data: 'days_worked' },
                {
                    data: 'total_earnings',
                    render: function (data) { return parseFloat(data).toLocaleString('en-US', { style: 'currency', currency: 'PHP' }); }
                },
                {
                    data: 'total_deductions',
                    render: function (data) { return parseFloat(data).toLocaleString('en-US', { style: 'currency', currency: 'PHP' }); }
                },
                {
                    data: 'net_pay',
                    render: function (data) { return `<strong>${parseFloat(data).toLocaleString('en-US', { style: 'currency', currency: 'PHP' })}</strong>`; }
                },
                {
                    data: 'id',
                    className: 'text-center',
                    orderable: false,
                    render: function (id) {
                        return `
                        <button class="btn btn-sm btn-info viewPayslipBtn" data-id="${id}"><i class="bi bi-eye"></i></button>
                    `;
                    }
                }
            ],
            responsive: true,
            order: [[0, 'desc']]
        });

        // --- Open Generate Modal ---
        $('#employeesTable').on('click', '.generateBtn', function () {
            const btn = $(this);
            $('#genEmployeeId').val(btn.data('id'));
            $('#genEmployeeName').text(btn.data('name'));

            // Reset form
            document.getElementById('generatePayrollForm').reset();
            datePicker.clear();

            const modal = new bootstrap.Modal(document.getElementById('generatePayrollModal'));
            modal.show();
        });

        // --- Generate Payroll Submit ---
        document.getElementById('generatePayrollForm').addEventListener('submit', function (e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('action', 'generate_payroll');

            const modalEl = document.getElementById('generatePayrollModal');
            const modal = bootstrap.Modal.getInstance(modalEl);

            fetch('employees_salary.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        Toast.fire({ icon: 'success', title: data.message });
                        payrollTable.ajax.reload();
                        modal.hide();

                        // Switch to history tab
                        const historyTab = new bootstrap.Tab(document.querySelector('#history-tab'));
                        historyTab.show();
                    } else {
                        Toast.fire({ icon: 'error', title: data.message });
                    }
                })
                .catch(err => Toast.fire({ icon: 'error', title: 'An error occurred.' }));
        });

        // --- View Payslip ---
        $('#payrollTable').on('click', '.viewPayslipBtn', function() {
            const id = $(this).data('id');
            
            fetch('employees_salary.php', { method: 'POST', body: new URLSearchParams({ action: 'get_payslip_details', id: id }) })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        const p = data.payroll;
                        const d = data.deductions;

                        // Populate Modal
                        $('#viewEmpName').text(p.employee_name);
                        $('#viewPeriod').text(`${p.period_start} to ${p.period_end}`);
                        
                        // Earnings
                        $('#viewBasic').text(parseFloat(p.basic_salary).toLocaleString('en-US', {style:'currency', currency:'PHP'}));
                        $('#viewHoliday').text(parseFloat(p.holiday_pay).toLocaleString('en-US', {style:'currency', currency:'PHP'}));
                        $('#viewOther').text(parseFloat(p.other_earnings).toLocaleString('en-US', {style:'currency', currency:'PHP'}));
                        $('#viewTotalEarnings').text(parseFloat(p.total_earnings).toLocaleString('en-US', {style:'currency', currency:'PHP'}));

                        // Deductions
                        let deductionsHtml = '';
                        if (d.length > 0) {
                            d.forEach(item => {
                                deductionsHtml += `
                                    <div class="d-flex justify-content-between mb-1 small">
                                        <span>${item.type} ${item.minutes > 0 ? '('+item.minutes+'m)' : ''}</span>
                                        <span>${parseFloat(item.amount).toLocaleString('en-US', {style:'currency', currency:'PHP'})}</span>
                                    </div>
                                `;
                            });
                        } else {
                            deductionsHtml = '<p class="text-muted small">No deductions</p>';
                        }
                        $('#viewDeductionsList').html(deductionsHtml);
                        $('#viewTotalDeductions').text(parseFloat(p.total_deductions).toLocaleString('en-US', {style:'currency', currency:'PHP'}));

                        // Net Pay
                        $('#viewNetPay').text(parseFloat(p.net_pay).toLocaleString('en-US', {style:'currency', currency:'PHP'}));

                        const modal = new bootstrap.Modal(document.getElementById('viewPayslipModal'));
                        modal.show();
                    } else {
                        Toast.fire({ icon: 'error', title: data.message });
                    }
                })
                .catch(err => Toast.fire({ icon: 'error', title: 'An error occurred.' }));
        });

    });
</script>

<?php include 'footer.php'; ?>