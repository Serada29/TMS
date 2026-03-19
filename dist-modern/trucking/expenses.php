<?php
// expenses.php

// --- BEGIN BACKEND PHP (AJAX/DOWNLOAD HANDLER) ---
if (!empty($_REQUEST['action'])) {
    
    require_once '../includes/db_connect.php';

    $action = $_REQUEST['action'];
    
    // --- Handle AJAX Requests (POST) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json; charset=utf-8');

        // ADD EXPENSE
        if ($action === 'add_expense') {
            $date = $_POST['expense_date'] ?? '';
            $or = $_POST['or_number'] ?? '';
            $qty = intval($_POST['qty'] ?? 1);
            $desc = trim($_POST['description'] ?? '');
            $price = floatval($_POST['unit_price'] ?? 0);
            $plate = trim($_POST['plate_no'] ?? ''); // Use trim() for text input
            $total = $qty * $price; // Server-side calculation

            if (empty($date) || empty($desc) || $qty <= 0 || empty($plate)) { // Added plate check
                echo json_encode(['success' => false, 'message' => 'Date, Plate No., Description, and Qty are required.']);
                exit;
            }

            $stmt = $conn->prepare("INSERT INTO expenses (expense_date, or_number, qty, description, unit_price, total_amount, plate_no) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssisdds", $date, $or, $qty, $desc, $price, $total, $plate);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Expense added successfully.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            }
            exit;
        }
        
        // GET EXPENSES (for DataTable)
        if ($action === 'get_expenses') {
            // MODIFIED: Default to empty strings to load all by default if no range
            $start_date = $_POST['start_date'] ?? '';
            $end_date = $_POST['end_date'] ?? '';

            // 1. Get list of expenses
            $params = [];
            $sql = "SELECT * FROM expenses";
            if (!empty($start_date) && !empty($end_date)) {
                $sql .= " WHERE expense_date BETWEEN ? AND ?";
                $params[] = $start_date;
                $params[] = $end_date;
            }
            $sql .= " ORDER BY expense_date DESC";
            
            $stmt = $conn->prepare($sql);
            if (!empty($params)) {
                $stmt->bind_param("ss", ...$params);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            $expenses = $result->fetch_all(MYSQLI_ASSOC);

            // 2. Get summary by plate
            $summary_params = [];
            $summary_sql = "SELECT plate_no, SUM(total_amount) as total FROM expenses";
            if (!empty($start_date) && !empty($end_date)) {
                $summary_sql .= " WHERE expense_date BETWEEN ? AND ?";
                $summary_params[] = $start_date;
                $summary_params[] = $end_date;
            }
            $summary_sql .= " GROUP BY plate_no ORDER BY total DESC";

            $stmt = $conn->prepare($summary_sql);
            if (!empty($summary_params)) {
                $stmt->bind_param("ss", ...$summary_params);
            }
            $stmt->execute();
            $summary_res = $stmt->get_result();
            $summary = $summary_res->fetch_all(MYSQLI_ASSOC);

            // 3. Get overall total
            $total_all = 0;
            foreach($summary as $s) {
                $total_all += $s['total'];
            }
            
            echo json_encode([
                'data' => $expenses, // `data` is required by DataTables
                'summary_by_plate' => $summary,
                'total_all' => $total_all
            ]);
            exit;
        }

        // GET SINGLE EXPENSE (for Edit Modal)
        if ($action === 'get_expense') {
            $id = intval($_POST['id'] ?? 0);
            $stmt = $conn->prepare("SELECT * FROM expenses WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            if ($result) {
                echo json_encode(['success' => true, 'expense' => $result]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Expense not found.']);
            }
            exit;
        }
        
        // UPDATE EXPENSE
        if ($action === 'update_expense') {
            $id = intval($_POST['id'] ?? 0);
            $date = $_POST['expense_date'] ?? '';
            $or = $_POST['or_number'] ?? '';
            $qty = intval($_POST['qty'] ?? 1);
            $desc = trim($_POST['description'] ?? '');
            $price = floatval($_POST['unit_price'] ?? 0);
            $plate = trim($_POST['plate_no'] ?? ''); // Use trim() for text input
            $total = $qty * $price;

            if ($id <= 0 || empty($date) || empty($desc) || $qty <= 0 || empty($plate)) { // Added plate check
                echo json_encode(['success' => false, 'message' => 'Invalid data provided.']);
                exit;
            }

            $stmt = $conn->prepare("UPDATE expenses SET expense_date = ?, or_number = ?, qty = ?, description = ?, unit_price = ?, total_amount = ?, plate_no = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("ssisddsi", $date, $or, $qty, $desc, $price, $total, $plate, $id);
            
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    echo json_encode(['success' => true, 'message' => 'Expense updated.']);
                } else {
                    echo json_encode(['success' => true, 'message' => 'No changes made.']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            }
            exit;
        }
        
        // DELETE EXPENSE
        if ($action === 'delete_expense') {
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid ID.']);
                exit;
            }
            $stmt = $conn->prepare("DELETE FROM expenses WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute() && $stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'Expense deleted.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Could not delete or find expense.']);
            }
            exit;
        }
    }
    
    // --- Handle CSV Download (GET) ---
    if ($action === 'export_csv') {
        // MODIFIED: Default to empty strings
        $start_date = $_GET['start_date'] ?? '';
        $end_date = $_GET['end_date'] ?? '';
        
        $filename = "Expenses_Report_All.csv";
        if (!empty($start_date) && !empty($end_date)) {
            $filename = "Expenses_{$start_date}_to_{$end_date}.csv";
        }
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        
        // Header Row
        fputcsv($output, ['Date', 'OR #', 'Qty', 'Description', 'Unit Price', 'Total Amount', 'Plate No.']);
        
        // Data Rows
        // MODIFIED: Handle empty dates
        $params = [];
        $sql = "SELECT expense_date, or_number, qty, description, unit_price, total_amount, plate_no FROM expenses";
        if (!empty($start_date) && !empty($end_date)) {
            $sql .= " WHERE expense_date BETWEEN ? AND ?";
            $params[] = $start_date;
            $params[] = $end_date;
        }
        $sql .= " ORDER BY expense_date ASC";
        
        $stmt = $conn->prepare($sql);
        if (!empty($params)) {
            $stmt->bind_param("ss", ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, $row);
        }
        
        fclose($output);
        exit;
    }

    // --- END BACKEND PHP ---
}
?>

<?php $activePage = 'expenses'; ?>
<?php include 'header.php'; ?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

        <main class="admin-main">
            <div class="container-fluid p-4 p-lg-5">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="h3 mb-0">Expenses</h1>
                        <p class="text-muted mb-0">Track and manage all expenses.</p>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
                            <i class="bi bi-plus-lg me-2"></i>
                            New Expense
                        </button>
                    </div>
                </div>

                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label for="expensePeriod" class="form-label">Select Date Range</label>
                                <div class="input-group">
                                    <input type="text" id="expensePeriod" class="form-control" placeholder="Select date range...">
                                    <button class="btn btn-primary" type="button" id="loadDataBtn">
                                        <i class="bi bi-search"></i> Load
                                    </button>
                                    <button class="btn btn-outline-secondary" type="button" id="loadAllBtn">
                                        <i class="bi bi-arrow-clockwise"></i> Load All
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <h6 class="text-muted mb-1">Total Expenses</h6>
                                <h3 class="mb-0" id="totalExpensesDisplay">₱ 0.00</h3>
                            </div>
                            <div class="col-md-4">
                                <h6 class="text-muted mb-1">Totals by Plate No.</h6>
                                <div id="summaryByPlate" class="d-flex flex-wrap gap-2" style="max-height: 60px; overflow-y: auto;">
                                    <span class="text-muted">No data loaded.</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm border-0">
                    <div class="card-header bg-light-subtle d-flex justify-content-between align-items-center">
                         <h5 class="mb-0">Expense List</h5>
                         <button type="button" class="btn btn-sm btn-outline-success" id="exportCsvBtn">
                            <i class="bi bi-file-earmark-spreadsheet me-2"></i>
                            Export to Excel
                        </button>
                    </div>
                    <div class="card-body">
                        <table id="expensesTable" class="table table-hover table-bordered" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>OR #</th>
                                    <th>Plate No.</th>
                                    <th>Description</th>
                                    <th>Qty</th>
                                    <th>Unit Price</th>
                                    <th>Total Amount</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>

<div class="modal fade" id="addExpenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4">
            <form id="addExpenseForm">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Add New Expense</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Date *</label>
                            <input type="text" class="form-control" name="expense_date" id="addExpenseDate" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">OR #</label>
                            <input type="text" class="form-control" name="or_number">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Plate No. / Reference *</label>
                        <input type="text" class="form-control" name="plate_no" placeholder="e.g., CBP8455, MEKANIKO, WELDER" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description *</label>
                        <input type="text" class="form-control" name="description" required>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Qty *</label>
                            <input type="number" class="form-control expense-calc" name="qty" value="1" min="1" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Unit Price *</label>
                            <input type="number" class="form-control expense-calc" name="unit_price" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Total Amount</label>
                            <input type="text" class="form-control" name="total_amount_display" readonly>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Expense</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editExpenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4">
            <form id="editExpenseForm">
                <input type="hidden" name="id" id="editExpenseId">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title">Edit Expense</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Date *</label>
                            <input type="text" class="form-control" name="expense_date" id="editExpenseDate" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">OR #</label>
                            <input type="text" class="form-control" name="or_number" id="editOrNumber">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Plate No. / Reference *</label>
                        <input type="text" class="form-control" name="plate_no" id="editPlateNo" placeholder="e.g., CBP8455, MEKANIKO, WELDER" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description *</label>
                        <input type="text" class="form-control" name="description" id="editDescription" required>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Qty *</label>
                            <input type="number" class="form-control expense-calc" name="qty" id="editQty" min="1" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Unit Price *</label>
                            <input type="number" class="form-control expense-calc" name="unit_price" id="editUnitPrice" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Total Amount</label>
                            <input type="text" class="form-control" name="total_amount_display" id="editTotalAmountDisplay" readonly>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info">Save Changes</button>
                </div>
            </form>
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

    // --- State for selected dates and load mode ---
    let currentStartDate = '';
    let currentEndDate = '';
    let loadMode = 'range'; // 'range' or 'all'

    // --- Format Currency ---
    function formatCurrency(num) {
        return '₱ ' + parseFloat(num).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    // --- Format Date (e.g., Oct 24, 2025) ---
    function formatDisplayDate(dateStr) {
        if (!dateStr) return '';
        const options = { year: 'numeric', month: 'short', day: 'numeric' };
        return new Date(dateStr + 'T00:00:00').toLocaleDateString('en-US', options);
    }

    // --- Initialize Date Pickers ---
    const fpRange = flatpickr("#expensePeriod", {
        mode: "range",
        dateFormat: "Y-m-d",
        defaultDate: [new Date().fp_incr(-30), new Date()], // Default to last 30 days
        onChange: function(selectedDates, dateStr, instance) {
            if (selectedDates.length === 2) {
                currentStartDate = dateStr.split(' to ')[0];
                currentEndDate = dateStr.split(' to ')[1];
                loadMode = 'range'; // Set mode to range when date is selected
            }
        }
    });
    // Set initial dates
    if (fpRange.selectedDates.length === 2) {
        currentStartDate = fpRange.formatDate(fpRange.selectedDates[0], "Y-m-d");
        currentEndDate = fpRange.formatDate(fpRange.selectedDates[1], "Y-m-d");
    }

    flatpickr("#addExpenseDate, #editExpenseDate", {
        dateFormat: "Y-m-d",
        defaultDate: "today"
    });

    // --- Total Amount Auto-Calculation ---
    function calculateTotal(modalId) {
        const qty = parseFloat($(modalId).find('input[name="qty"]').val()) || 0;
        const price = parseFloat($(modalId).find('input[name="unit_price"]').val()) || 0;
        const total = qty * price;
        $(modalId).find('input[name="total_amount_display"]').val(formatCurrency(total));
    }
    $('#addExpenseModal, #editExpenseModal').on('input', '.expense-calc', function() {
        calculateTotal($(this).closest('.modal'));
    });

    // --- Initialize DataTable ---
    var expensesTable = $('#expensesTable').DataTable({
        ajax: {
            url: 'expenses.php',
            type: 'POST',
            data: function(d) {
                d.action = 'get_expenses';
                // MODIFIED: Send dates only if in 'range' mode
                if (loadMode === 'range' && currentStartDate && currentEndDate) {
                    d.start_date = currentStartDate;
                    d.end_date = currentEndDate;
                } else {
                    d.start_date = '';
                    d.end_date = '';
                }
            },
            dataSrc: function(json) {
                // Update summary cards
                $('#totalExpensesDisplay').text(formatCurrency(json.total_all));
                
                if (json.summary_by_plate.length > 0) {
                    let summaryHtml = '';
                    json.summary_by_plate.forEach(item => {
                        let plate = item.plate_no ? item.plate_no : 'N/A';
                        summaryHtml += `<span class="badge bg-secondary">${plate}: ${formatCurrency(item.total)}</span> `;
                    });
                    $('#summaryByPlate').html(summaryHtml);
                } else {
                    $('#summaryByPlate').html('<span class="text-muted">No data for this period.</span>');
                }
                
                // Return data for table
                return json.data;
            }
        },
        columns: [
            { 
                data: 'expense_date',
                render: function(data) {
                    return formatDisplayDate(data);
                }
            },
            { data: 'or_number' },
            { data: 'plate_no' },
            { data: 'description' },
            { data: 'qty', className: 'text-end' },
            { data: 'unit_price', className: 'text-end', render: formatCurrency },
            { data: 'total_amount', className: 'text-end', render: formatCurrency },
            {
                data: 'id',
                className: 'text-center',
                orderable: false,
                searchable: false,
                render: function(data, type, row) {
                    return `
                        <button class="btn btn-sm btn-info edit-btn" data-id="${data}" title="Edit Expense">
                            <i class="bi bi-pencil-square"></i>
                        </button>
                        <button class="btn btn-sm btn-danger delete-btn" data-id="${data}" title="Delete Expense">
                            <i class="bi bi-trash"></i>
                        </button>
                    `;
                }
            }
        ],
        responsive: true,
        order: [[0, 'desc']], // Default sort by date descending
        processing: true
    });

    // --- Load Data Button ---
    $('#loadDataBtn').on('click', function() {
        if (!currentStartDate || !currentEndDate) {
            Swal.fire('Error', 'Please select a valid date range.', 'error');
            return;
        }
        loadMode = 'range'; // Set mode
        expensesTable.ajax.reload();
    });
    
    // --- NEW: Load All Button ---
    $('#loadAllBtn').on('click', function() {
        loadMode = 'all'; // Set mode
        fpRange.clear(); // Clear the date picker
        expensesTable.ajax.reload();
    });

    // Initial load
    $('#loadDataBtn').trigger('click');

    // --- ADD EXPENSE ---
    $('#addExpenseForm').on('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        formData.append('action', 'add_expense');

        fetch('expenses.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                Toast.fire({ icon: 'success', title: data.message });
                bootstrap.Modal.getInstance($('#addExpenseModal')).hide();
                $('#addExpenseForm')[0].reset();
                expensesTable.ajax.reload();
            } else {
                Swal.fire('Error', data.message, 'error');
            }
        });
    });

    // --- OPEN EDIT MODAL ---
    $('#expensesTable tbody').on('click', '.edit-btn', function() {
        const expenseId = $(this).data('id');
        
        fetch('expenses.php', {
            method: 'POST',
            body: new URLSearchParams({ action: 'get_expense', id: expenseId })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const ex = data.expense;
                $('#editExpenseId').val(ex.id);
                $('#editExpenseDate').val(ex.expense_date);
                $('#editOrNumber').val(ex.or_number);
                $('#editPlateNo').val(ex.plate_no);
                $('#editDescription').val(ex.description);
                $('#editQty').val(ex.qty);
                $('#editUnitPrice').val(ex.unit_price);
                
                new bootstrap.Modal($('#editExpenseModal')).show();
                calculateTotal('#editExpenseModal'); // Calculate total on load
            } else {
                Swal.fire('Error', data.message, 'error');
            }
        });
    });

    // --- UPDATE EXPENSE ---
    $('#editExpenseForm').on('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        formData.append('action', 'update_expense');

        fetch('expenses.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                Toast.fire({ icon: 'success', title: data.message });
                bootstrap.Modal.getInstance($('#editExpenseModal')).hide();
                expensesTable.ajax.reload();
            } else {
                Swal.fire('Error', data.message, 'error');
            }
        });
    });

    // --- DELETE EXPENSE ---
    $('#expensesTable tbody').on('click', '.delete-btn', function() {
        const expenseId = $(this).data('id');
        
        Swal.fire({
            title: 'Delete this expense?',
            text: "This action cannot be undone.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('expenses.php', {
                    method: 'POST',
                    body: new URLSearchParams({ action: 'delete_expense', id: expenseId })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        Toast.fire({ icon: 'success', title: data.message });
                        expensesTable.ajax.reload();
                    } else {
                        Swal.fire('Error', data.message, 'error');
                    }
                });
            }
        });
    });

    // --- EXPORT CSV ---
    $('#exportCsvBtn').on('click', function() {
        // MODIFIED: Smart export URL
        let url = `expenses.php?action=export_csv`;
        if (loadMode === 'range' && currentStartDate && currentEndDate) {
            url += `&start_date=${currentStartDate}&end_date=${currentEndDate}`;
        }
        // If loadMode is 'all', no dates are added, and backend will export all
        window.location.href = url;
    });

});
</script>