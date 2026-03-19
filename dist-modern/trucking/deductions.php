<?php
require_once '../includes/db_connect.php';

// --- BACKEND LOGIC ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    ob_clean();
    header('Content-Type: application/json');

    try {
        // GET EMPLOYEES WITH FIXED DEDUCTIONS
        if ($action === 'get_employees_deductions') {
            $sql = "SELECT id, name, sss_amount, philhealth_amount, pagibig_amount, medicard_amount 
                    FROM employees 
                    WHERE status = 'Active' 
                    ORDER BY name ASC";
            $result = $conn->query($sql);
            $employees = $result->fetch_all(MYSQLI_ASSOC);
            echo json_encode(['success' => true, 'employees' => $employees]);
            exit;
        }

        // UPDATE FIXED DEDUCTIONS
        if ($action === 'update_fixed_deductions') {
            $id = intval($_POST['id'] ?? 0);
            $sss = floatval($_POST['sss_amount'] ?? 0);
            $philhealth = floatval($_POST['philhealth_amount'] ?? 0);
            $pagibig = floatval($_POST['pagibig_amount'] ?? 0);
            $medicard = floatval($_POST['medicard_amount'] ?? 0);

            if ($id <= 0)
                throw new Exception("Invalid Employee ID.");

            $stmt = $conn->prepare("UPDATE employees SET sss_amount = ?, philhealth_amount = ?, pagibig_amount = ?, medicard_amount = ? WHERE id = ?");
            $stmt->bind_param("ddddi", $sss, $philhealth, $pagibig, $medicard, $id);

            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Deductions updated successfully!']);
            } else {
                throw new Exception("Database error: " . $stmt->error);
            }
            exit;
        }

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

$activePage = 'deductions';
include 'header.php';
?>

<!-- Main Content -->
<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">
        <!-- Page Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0">Fixed Deductions</h1>
                <p class="text-muted mb-0">Manage recurring deductions (SSS, PhilHealth, etc.) for employees.</p>
            </div>
        </div>

        <!-- Deductions Table -->
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="deductionsTable" class="table table-hover align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th>Employee</th>
                                <th>SSS</th>
                                <th>PhilHealth</th>
                                <th>Pag-IBIG</th>
                                <th>Medicard</th>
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
</main>

<!-- Edit Deductions Modal -->
<div class="modal fade" id="editDeductionsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4">
            <form id="editDeductionsForm">
                <input type="hidden" name="id" id="editEmployeeId">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Edit Deductions</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold" id="editEmployeeName">Employee Name</label>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">SSS Amount</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" step="0.01" class="form-control" name="sss_amount" id="editSSS"
                                    placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">PhilHealth Amount</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" step="0.01" class="form-control" name="philhealth_amount"
                                    id="editPhilHealth" placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Pag-IBIG Amount</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" step="0.01" class="form-control" name="pagibig_amount"
                                    id="editPagIBIG" placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Medicard Amount</label>
                            <div class="input-group">
                                <span class="input-group-text">₱</span>
                                <input type="number" step="0.01" class="form-control" name="medicard_amount"
                                    id="editMedicard" placeholder="0.00">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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

        // --- DataTable Initialization ---
        let deductionsTable = $('#deductionsTable').DataTable({
            processing: true,
            ajax: {
                url: 'deductions.php',
                type: 'POST',
                data: { action: 'get_employees_deductions' },
                dataSrc: function (json) {
                    if (!json.success) {
                        Toast.fire({ icon: 'error', title: json.message || 'Error loading data' });
                        return [];
                    }
                    return json.employees;
                },
                error: function (xhr, error, thrown) {
                    Toast.fire({ icon: 'error', title: 'Failed to load data.' });
                }
            },
            columns: [
                { data: 'name', className: 'fw-bold' },
                {
                    data: 'sss_amount',
                    render: function (data) { return parseFloat(data).toLocaleString('en-US', { style: 'currency', currency: 'PHP' }); }
                },
                {
                    data: 'philhealth_amount',
                    render: function (data) { return parseFloat(data).toLocaleString('en-US', { style: 'currency', currency: 'PHP' }); }
                },
                {
                    data: 'pagibig_amount',
                    render: function (data) { return parseFloat(data).toLocaleString('en-US', { style: 'currency', currency: 'PHP' }); }
                },
                {
                    data: 'medicard_amount',
                    render: function (data) { return parseFloat(data).toLocaleString('en-US', { style: 'currency', currency: 'PHP' }); }
                },
                {
                    data: null,
                    className: 'text-center',
                    orderable: false,
                    render: function (data, type, row) {
                        return `
                        <button class="btn btn-sm btn-primary editDeductionBtn" 
                            data-id="${row.id}" 
                            data-name="${row.name}"
                            data-sss="${row.sss_amount}"
                            data-philhealth="${row.philhealth_amount}"
                            data-pagibig="${row.pagibig_amount}"
                            data-medicard="${row.medicard_amount}">
                            <i class="bi bi-pencil"></i> Edit
                        </button>
                    `;
                    }
                }
            ],
            responsive: true,
            order: [[0, 'asc']]
        });

        // --- Open Edit Modal ---
        $('#deductionsTable').on('click', '.editDeductionBtn', function () {
            const btn = $(this);
            $('#editEmployeeId').val(btn.data('id'));
            $('#editEmployeeName').text(btn.data('name'));
            $('#editSSS').val(btn.data('sss'));
            $('#editPhilHealth').val(btn.data('philhealth'));
            $('#editPagIBIG').val(btn.data('pagibig'));
            $('#editMedicard').val(btn.data('medicard'));

            const modal = new bootstrap.Modal(document.getElementById('editDeductionsModal'));
            modal.show();
        });

        // --- Save Changes ---
        document.getElementById('editDeductionsForm').addEventListener('submit', function (e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('action', 'update_fixed_deductions');

            const modalEl = document.getElementById('editDeductionsModal');
            const modal = bootstrap.Modal.getInstance(modalEl);

            fetch('deductions.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        Toast.fire({ icon: 'success', title: data.message });
                        deductionsTable.ajax.reload();
                        modal.hide();
                    } else {
                        Toast.fire({ icon: 'error', title: data.message });
                    }
                })
                .catch(err => Toast.fire({ icon: 'error', title: 'An error occurred.' }));
        });

    });
</script>

<?php include 'footer.php'; ?>