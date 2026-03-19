<?php
require_once '../includes/db_connect.php';

// --- BACKEND LOGIC ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    // Clear any previous output
    ob_clean();
    header('Content-Type: application/json');

    try {
        if ($action === 'get_employees') {
            $stmt = $conn->prepare("SELECT * FROM employees ORDER BY id DESC");
            $stmt->execute();
            $result = $stmt->get_result();
            $employees = $result->fetch_all(MYSQLI_ASSOC);
            echo json_encode(['success' => true, 'employees' => $employees]);
            exit;
        }

        if ($action === 'add_employee') {
            $name = trim($_POST['name'] ?? '');
            $age = intval($_POST['age'] ?? 0);
            $gender = $_POST['gender'] ?? '';
            $address = trim($_POST['address'] ?? '');
            $date_of_employment = $_POST['date_of_employment'] ?? '';
            $contact_number = trim($_POST['contact_number'] ?? '');
            $status = $_POST['status'] ?? 'Active';
            $rate = floatval($_POST['rate'] ?? 0);
            $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
            $emergency_contact_number = trim($_POST['emergency_contact_number'] ?? '');
            $emergency_relationship = trim($_POST['emergency_relationship'] ?? '');
            $tin_number = trim($_POST['tin_number'] ?? '');
            $sss_number = trim($_POST['sss_number'] ?? '');
            $philhealth_number = trim($_POST['philhealth_number'] ?? '');
            $pagibig_number = trim($_POST['pagibig_number'] ?? '');

            if (empty($name))
                throw new Exception("Name is required.");

            $stmt = $conn->prepare("INSERT INTO employees (name, age, gender, address, date_of_employment, contact_number, status, rate, emergency_contact_name, emergency_contact_number, emergency_relationship, tin_number, sss_number, philhealth_number, pagibig_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sisssssdsssssss", $name, $age, $gender, $address, $date_of_employment, $contact_number, $status, $rate, $emergency_contact_name, $emergency_contact_number, $emergency_relationship, $tin_number, $sss_number, $philhealth_number, $pagibig_number);

            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Employee added successfully!']);
            } else {
                throw new Exception("Database error: " . $stmt->error);
            }
            exit;
        }

        if ($action === 'get_employee') {
            $id = intval($_POST['id'] ?? 0);
            $stmt = $conn->prepare("SELECT * FROM employees WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $employee = $stmt->get_result()->fetch_assoc();
            if ($employee) {
                echo json_encode(['success' => true, 'employee' => $employee]);
            } else {
                throw new Exception("Employee not found.");
            }
            exit;
        }

        if ($action === 'update_employee') {
            $id = intval($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $age = intval($_POST['age'] ?? 0);
            $gender = $_POST['gender'] ?? '';
            $address = trim($_POST['address'] ?? '');
            $date_of_employment = $_POST['date_of_employment'] ?? '';
            $contact_number = trim($_POST['contact_number'] ?? '');
            $status = $_POST['status'] ?? 'Active';
            $rate = floatval($_POST['rate'] ?? 0);
            $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
            $emergency_contact_number = trim($_POST['emergency_contact_number'] ?? '');
            $emergency_relationship = trim($_POST['emergency_relationship'] ?? '');
            $tin_number = trim($_POST['tin_number'] ?? '');
            $sss_number = trim($_POST['sss_number'] ?? '');
            $philhealth_number = trim($_POST['philhealth_number'] ?? '');
            $pagibig_number = trim($_POST['pagibig_number'] ?? '');

            if ($id <= 0)
                throw new Exception("Invalid ID.");
            if (empty($name))
                throw new Exception("Name is required.");

            $stmt = $conn->prepare("UPDATE employees SET name=?, age=?, gender=?, address=?, date_of_employment=?, contact_number=?, status=?, rate=?, emergency_contact_name=?, emergency_contact_number=?, emergency_relationship=?, tin_number=?, sss_number=?, philhealth_number=?, pagibig_number=? WHERE id=?");
            $stmt->bind_param("sisssssdsssssssi", $name, $age, $gender, $address, $date_of_employment, $contact_number, $status, $rate, $emergency_contact_name, $emergency_contact_number, $emergency_relationship, $tin_number, $sss_number, $philhealth_number, $pagibig_number, $id);

            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Employee updated successfully!']);
            } else {
                throw new Exception("Database error: " . $stmt->error);
            }
            exit;
        }

        if ($action === 'delete_employee') {
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0)
                throw new Exception("Invalid ID.");

            $stmt = $conn->prepare("DELETE FROM employees WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Employee deleted successfully!']);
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

$activePage = 'employees';
include 'header.php';
?>

<!-- Main Content -->
<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">
        <!-- Page Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0">Employees</h1>
                <p class="text-muted mb-0">Manage your employee records.</p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addEmployeeModal">
                    <i class="bi bi-plus-lg me-2"></i>
                    New Employee
                </button>
            </div>
        </div>

        <!-- Employees Table -->
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="employeesTable" class="table table-hover align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Position/Role</th> <!-- Placeholder if needed, or remove -->
                                <th>Contact</th>
                                <th>Status</th>
                                <th>Date Hired</th>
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

<!-- Add Employee Modal -->
<div class="modal fade" id="addEmployeeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4">
            <form id="addEmployeeForm">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">New Employee</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h6 class="text-primary mb-3">Personal Information</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Full Name *</label>
                            <input type="text" class="form-control" name="name" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Age</label>
                            <input type="number" class="form-control" name="age">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Gender</label>
                            <select class="form-select" name="gender">
                                <option value="">Select</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <input type="text" class="form-control" name="address">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Number</label>
                            <input type="text" class="form-control" name="contact_number">
                        </div>
                    </div>

                    <h6 class="text-primary mt-4 mb-3">Employment Details</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Date of Employment</label>
                            <input type="date" class="form-control" name="date_of_employment">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status</label>
                            <select class="form-select" name="status">
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                                <option value="Terminated">Terminated</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Rate</label>
                            <input type="number" step="0.01" class="form-control" name="rate">
                        </div>
                    </div>

                    <h6 class="text-primary mt-4 mb-3">Government IDs</h6>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">TIN</label>
                            <input type="text" class="form-control" name="tin_number">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">SSS</label>
                            <input type="text" class="form-control" name="sss_number">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">PhilHealth</label>
                            <input type="text" class="form-control" name="philhealth_number">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Pag-IBIG</label>
                            <input type="text" class="form-control" name="pagibig_number">
                        </div>
                    </div>

                    <h6 class="text-primary mt-4 mb-3">Emergency Contact</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Name</label>
                            <input type="text" class="form-control" name="emergency_contact_name">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Number</label>
                            <input type="text" class="form-control" name="emergency_contact_number">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Relationship</label>
                            <input type="text" class="form-control" name="emergency_relationship">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Employee</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Employee Modal -->
<div class="modal fade" id="editEmployeeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4">
            <form id="editEmployeeForm">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title">Edit Employee</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="editId">

                    <h6 class="text-info mb-3">Personal Information</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Full Name *</label>
                            <input type="text" class="form-control" name="name" id="editName" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Age</label>
                            <input type="number" class="form-control" name="age" id="editAge">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Gender</label>
                            <select class="form-select" name="gender" id="editGender">
                                <option value="">Select</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <input type="text" class="form-control" name="address" id="editAddress">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Number</label>
                            <input type="text" class="form-control" name="contact_number" id="editContactNumber">
                        </div>
                    </div>

                    <h6 class="text-info mt-4 mb-3">Employment Details</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Date of Employment</label>
                            <input type="date" class="form-control" name="date_of_employment" id="editDateOfEmployment">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status</label>
                            <select class="form-select" name="status" id="editStatus">
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                                <option value="Terminated">Terminated</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Rate</label>
                            <input type="number" step="0.01" class="form-control" name="rate" id="editRate">
                        </div>
                    </div>

                    <h6 class="text-info mt-4 mb-3">Government IDs</h6>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">TIN</label>
                            <input type="text" class="form-control" name="tin_number" id="editTinNumber">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">SSS</label>
                            <input type="text" class="form-control" name="sss_number" id="editSssNumber">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">PhilHealth</label>
                            <input type="text" class="form-control" name="philhealth_number" id="editPhilhealthNumber">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Pag-IBIG</label>
                            <input type="text" class="form-control" name="pagibig_number" id="editPagibigNumber">
                        </div>
                    </div>

                    <h6 class="text-info mt-4 mb-3">Emergency Contact</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Name</label>
                            <input type="text" class="form-control" name="emergency_contact_name"
                                id="editEmergencyContactName">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Number</label>
                            <input type="text" class="form-control" name="emergency_contact_number"
                                id="editEmergencyContactNumber">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Relationship</label>
                            <input type="text" class="form-control" name="emergency_relationship"
                                id="editEmergencyRelationship">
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
        let employeesTable = $('#employeesTable').DataTable({
            processing: true,
            ajax: {
                url: 'employees.php',
                type: 'POST',
                data: { action: 'get_employees' },
                dataSrc: function (json) {
                    if (!json.success) {
                        Toast.fire({ icon: 'error', title: json.message || 'Error loading data' });
                        return [];
                    }
                    return json.employees;
                },
                error: function (xhr, error, thrown) {
                    Toast.fire({ icon: 'error', title: 'Failed to load employees.' });
                }
            },
            columns: [
                { data: 'name' },
                {
                    data: null,
                    render: function (data, type, row) {
                        // Placeholder logic for role/position if needed, or just display rate
                        return `Rate: ${row.rate}`;
                    }
                },
                { data: 'contact_number' },
                {
                    data: 'status',
                    render: function (data) {
                        let badgeClass = 'bg-secondary';
                        if (data === 'Active') badgeClass = 'bg-success';
                        else if (data === 'Inactive') badgeClass = 'bg-warning text-dark';
                        else if (data === 'Terminated') badgeClass = 'bg-danger';
                        return `<span class="badge ${badgeClass}">${data}</span>`;
                    }
                },
                { data: 'date_of_employment' },
                {
                    data: 'id',
                    className: 'text-center',
                    orderable: false,
                    render: function (id) {
                        return `
                        <button class="btn btn-sm btn-warning editEmployeeBtn" data-id="${id}"><i class="bi bi-pencil-square"></i></button>
                        <button class="btn btn-sm btn-danger deleteEmployeeBtn" data-id="${id}"><i class="bi bi-trash"></i></button>
                    `;
                    }
                }
            ],
            responsive: true,
            order: [[0, 'asc']]
        });

        // --- Add Employee ---
        document.getElementById('addEmployeeForm').addEventListener('submit', function (e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('action', 'add_employee');

            const modalEl = document.getElementById('addEmployeeModal');
            const modal = bootstrap.Modal.getInstance(modalEl);

            fetch('employees.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        Toast.fire({ icon: 'success', title: data.message });
                        employeesTable.ajax.reload();
                        this.reset();
                        modal.hide();
                    } else {
                        Toast.fire({ icon: 'error', title: data.message });
                    }
                })
                .catch(err => Toast.fire({ icon: 'error', title: 'An error occurred.' }));
        });

        // --- Edit Employee ---
        $('#employeesTable').on('click', '.editEmployeeBtn', function () {
            const id = $(this).data('id');
            fetch('employees.php', { method: 'POST', body: new URLSearchParams({ action: 'get_employee', id: id }) })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        const emp = data.employee;
                        $('#editId').val(emp.id);
                        $('#editName').val(emp.name);
                        $('#editAge').val(emp.age);
                        $('#editGender').val(emp.gender);
                        $('#editAddress').val(emp.address);
                        $('#editContactNumber').val(emp.contact_number);
                        $('#editDateOfEmployment').val(emp.date_of_employment);
                        $('#editStatus').val(emp.status);
                        $('#editRate').val(emp.rate);
                        $('#editTinNumber').val(emp.tin_number);
                        $('#editSssNumber').val(emp.sss_number);
                        $('#editPhilhealthNumber').val(emp.philhealth_number);
                        $('#editPagibigNumber').val(emp.pagibig_number);
                        $('#editEmergencyContactName').val(emp.emergency_contact_name);
                        $('#editEmergencyContactNumber').val(emp.emergency_contact_number);
                        $('#editEmergencyRelationship').val(emp.emergency_relationship);

                        const modal = new bootstrap.Modal(document.getElementById('editEmployeeModal'));
                        modal.show();
                    } else {
                        Toast.fire({ icon: 'error', title: data.message });
                    }
                })
                .catch(err => Toast.fire({ icon: 'error', title: 'Failed to fetch employee details.' }));
        });

        document.getElementById('editEmployeeForm').addEventListener('submit', function (e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('action', 'update_employee');

            const modalEl = document.getElementById('editEmployeeModal');
            const modal = bootstrap.Modal.getInstance(modalEl);

            fetch('employees.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        Toast.fire({ icon: 'success', title: data.message });
                        employeesTable.ajax.reload();
                        modal.hide();
                    } else {
                        Toast.fire({ icon: 'error', title: data.message });
                    }
                })
                .catch(err => Toast.fire({ icon: 'error', title: 'An error occurred.' }));
        });

        // --- Delete Employee ---
        $('#employeesTable').on('click', '.deleteEmployeeBtn', function () {
            const id = $(this).data('id');
            Swal.fire({
                title: 'Delete Employee?',
                text: "You won't be able to revert this!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Yes, delete it!'
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('employees.php', { method: 'POST', body: new URLSearchParams({ action: 'delete_employee', id: id }) })
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                Toast.fire({ icon: 'success', title: data.message });
                                employeesTable.ajax.reload();
                            } else {
                                Toast.fire({ icon: 'error', title: data.message });
                            }
                        })
                        .catch(err => Toast.fire({ icon: 'error', title: 'An error occurred.' }));
                }
            });
        });

    });
</script>

<?php include 'footer.php'; ?>