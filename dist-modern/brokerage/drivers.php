<?php
require_once '../includes/db_connect.php';

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ADD DRIVER
    if ($action === 'add_driver') {
        $driver_name = trim($_POST['driver_name']);
        $pahinante_name = trim($_POST['pahinante_name']);
        $truck_plate = trim($_POST['truck_plate']);
        $driver_license = trim($_POST['driver_license']);
        $driver_contact = trim($_POST['driver_contact']);
        $status = $_POST['status'];

        // Validate required fields
        if (empty($driver_name) || empty($pahinante_name) || empty($truck_plate) || empty($driver_license) || empty($driver_contact)) {
            echo json_encode(['success' => false, 'message' => 'All fields are required']);
            exit;
        }

        // Check if driver with same license already exists
        $check_sql = "SELECT id FROM drivers WHERE driver_license = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("s", $driver_license);
        $check_stmt->execute();
        $result = $check_stmt->get_result();

        if ($result->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Driver with this license number already exists']);
            exit;
        }

        // Check if truck plate is already assigned
        $check_plate_sql = "SELECT id FROM drivers WHERE truck_plate = ?";
        $check_plate_stmt = $conn->prepare($check_plate_sql);
        $check_plate_stmt->bind_param("s", $truck_plate);
        $check_plate_stmt->execute();
        $plate_result = $check_plate_stmt->get_result();

        if ($plate_result->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Truck plate is already assigned to another driver']);
            exit;
        }

        // Insert new driver
        $stmt = $conn->prepare("INSERT INTO drivers (driver_name, pahinante_name, truck_plate, driver_license, driver_contact, status, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("ssssss", $driver_name, $pahinante_name, $truck_plate, $driver_license, $driver_contact, $status);

        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Driver added successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error adding driver: ' . $conn->error]);
        }
        exit;
    }

    // UPDATE DRIVER
    if ($action === 'update_driver') {
        $id = intval($_POST['driver_id']);
        $driver_name = trim($_POST['driver_name']);
        $pahinante_name = trim($_POST['pahinante_name']);
        $truck_plate = trim($_POST['truck_plate']);
        $driver_license = trim($_POST['driver_license']);
        $driver_contact = trim($_POST['driver_contact']);
        $status = $_POST['status'];

        // Validate required fields
        if (empty($driver_name) || empty($pahinante_name) || empty($truck_plate) || empty($driver_license) || empty($driver_contact)) {
            echo json_encode(['success' => false, 'message' => 'All fields are required']);
            exit;
        }

        // Check if driver with same license already exists (excluding current driver)
        $check_sql = "SELECT id FROM drivers WHERE driver_license = ? AND id != ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("si", $driver_license, $id);
        $check_stmt->execute();
        $result = $check_stmt->get_result();

        if ($result->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Driver with this license number already exists']);
            exit;
        }

        // Check if truck plate is already assigned to another driver
        $check_plate_sql = "SELECT id FROM drivers WHERE truck_plate = ? AND id != ?";
        $check_plate_stmt = $conn->prepare($check_plate_sql);
        $check_plate_stmt->bind_param("si", $truck_plate, $id);
        $check_plate_stmt->execute();
        $plate_result = $check_plate_stmt->get_result();

        if ($plate_result->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Truck plate is already assigned to another driver']);
            exit;
        }

        // Update driver
        $stmt = $conn->prepare("UPDATE drivers SET driver_name = ?, pahinante_name = ?, truck_plate = ?, driver_license = ?, driver_contact = ?, status = ?, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param("ssssssi", $driver_name, $pahinante_name, $truck_plate, $driver_license, $driver_contact, $status, $id);

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'Driver updated successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'No changes made or driver not found']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Error updating driver: ' . $conn->error]);
        }
        exit;
    }

    // DELETE DRIVER
    if ($action === 'delete_driver') {
        $id = intval($_POST['id']);

        // Check if driver exists
        $check_sql = "SELECT id FROM drivers WHERE id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $id);
        $check_stmt->execute();
        $result = $check_stmt->get_result();

        if ($result->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Driver not found']);
            exit;
        }

        // Delete driver
        $stmt = $conn->prepare("DELETE FROM drivers WHERE id = ?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'Driver deleted successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'No driver was deleted']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Error deleting driver: ' . $conn->error]);
        }
        exit;
    }

    // GET DRIVER
    if ($action === 'get_driver') {
        $id = intval($_POST['id']);
        $stmt = $conn->prepare("SELECT * FROM drivers WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();

        echo json_encode(['success' => true, 'driver' => $result]);
        exit;
    }
}
?>

<!-- Header -->
<?php $activePage = 'drivers'; ?>
<?php include 'header.php'; ?>

        <!-- Main Content -->
        <main class="admin-main">
            <div class="container-fluid p-4 p-lg-5">
                <!-- Page Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="h3 mb-0">Driver's Details</h1>
                        <p class="text-muted mb-0">Welcome back! Here's what's happening.</p>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#basicModal">
                            <i class="bi bi-plus-lg me-2"></i>
                            Add Driver
                        </button>
                    </div>
                </div>

                <div class="card shadow border-0 rounded-4">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Drivers List</h5>
                        <i class="bi bi-truck fs-4"></i>
                    </div>
                    <div class="card-body">
                        <table id="myTable" class="table align-middle table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>Driver's Name</th>
                                    <th>Pahinante Name</th>
                                    <th>Truck Plate (TP)</th>
                                    <th>Driver's License</th>
                                    <th>Driver's Contact</th>
                                    <th>Status</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $result = $conn->query("SELECT * FROM drivers ORDER BY id DESC");
                                while ($row = $result->fetch_assoc()) {
                                    echo "
                                    <tr>
                                        <td>{$row['id']}</td>
                                        <td>{$row['driver_name']}</td>
                                        <td>{$row['pahinante_name']}</td>
                                        <td>{$row['truck_plate']}</td>
                                        <td>{$row['driver_license']}</td>
                                        <td>{$row['driver_contact']}</td>
                                        <td><span class='badge " . ($row['status'] === 'Active' ? 'bg-success' : 'bg-secondary') . "'>{$row['status']}</span></td>
                                        <td class='text-center'>
                                            <button class='btn btn-sm btn-warning editDriverBtn' data-id='{$row['id']}'><i class='bi bi-pencil-square'></i></button>
                                            <button class='btn btn-sm btn-danger deleteDriverBtn' data-id='{$row['id']}'><i class='bi bi-trash'></i></button>
                                        </td>
                                    </tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                 <!-- ADD DRIVER MODAL -->
        <div class="modal fade" id="basicModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form id="addDriverForm">
                        <div class="modal-header">
                            <h5 class="modal-title">Add New Driver</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3"><label class="form-label">Driver's Name</label>
                                <input type="text" class="form-control" name="driver_name" required>
                            </div>
                            <div class="mb-3"><label class="form-label">Pahinante Name</label>
                                <input type="text" class="form-control" name="pahinante_name" required>
                            </div>
                            <div class="mb-3"><label class="form-label">Truck Plate (TP)</label>
                                <input type="text" class="form-control" name="truck_plate" required>
                            </div>
                            <div class="mb-3"><label class="form-label">Driver's License</label>
                                <input type="text" class="form-control" name="driver_license" required>
                            </div>
                            <div class="mb-3"><label class="form-label">Driver's Contact</label>
                                <input type="tel" class="form-control" name="driver_contact" required>
                            </div>
                            <div class="mb-3"><label class="form-label">Status</label>
                                <select class="form-select" name="status" required>
                                    <option value="">Select Status</option>
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Close</button>
                            <button type="button" class="btn btn-success" id="saveDriver">Add Driver</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- EDIT DRIVER MODAL -->
        <div class="modal fade" id="editDriverModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form id="editDriverForm">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title">Edit Driver</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="driver_id" id="editDriverId">
                            <div class="mb-3"><label class="form-label">Driver's Name</label>
                                <input type="text" class="form-control" id="editDriverName" name="driver_name" required>
                            </div>
                            <div class="mb-3"><label class="form-label">Pahinante Name</label>
                                <input type="text" class="form-control" id="editPahinanteName" name="pahinante_name" required>
                            </div>
                            <div class="mb-3"><label class="form-label">Truck Plate (TP)</label>
                                <input type="text" class="form-control" id="editTruckPlate" name="truck_plate" required>
                            </div>
                            <div class="mb-3"><label class="form-label">Driver's License</label>
                                <input type="text" class="form-control" id="editDriverLicense" name="driver_license" required>
                            </div>
                            <div class="mb-3"><label class="form-label">Driver's Contact</label>
                                <input type="tel" class="form-control" id="editDriverContact" name="driver_contact" required>
                            </div>
                            <div class="mb-3"><label class="form-label">Status</label>
                                <select class="form-select" id="editDriverStatus" name="status" required>
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary" id="updateDriver">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

               

            </div>
        </main>


        <script>
        document.addEventListener('DOMContentLoaded', () => {
            // ADD DRIVER
            document.getElementById('saveDriver').addEventListener('click', () => {
                const form = document.getElementById('addDriverForm');
                const data = new FormData(form);
                data.append('action', 'add_driver');

                fetch('drivers.php', { method: 'POST', body: data })
                    .then(r => r.json())
                    .then(res => {
                        if (res.success) {
                            Swal.fire('Success', res.message, 'success');
                            setTimeout(() => location.reload(), 1200);
                        } else {
                            Swal.fire('Error', res.message, 'error');
                        }
                    });
            });

            // EDIT DRIVER (open modal)
            document.querySelectorAll('.editDriverBtn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = btn.getAttribute('data-id');
                    const data = new FormData();
                    data.append('action', 'get_driver');
                    data.append('id', id);

                    fetch('drivers.php', { method: 'POST', body: data })
                        .then(r => r.json())
                        .then(res => {
                            if (res.success) {
                                const d = res.driver;
                                document.getElementById('editDriverId').value = d.id;
                                document.getElementById('editDriverName').value = d.driver_name;
                                document.getElementById('editPahinanteName').value = d.pahinante_name;
                                document.getElementById('editTruckPlate').value = d.truck_plate;
                                document.getElementById('editDriverLicense').value = d.driver_license;
                                document.getElementById('editDriverContact').value = d.driver_contact;
                                document.getElementById('editDriverStatus').value = d.status;
                                new bootstrap.Modal(document.getElementById('editDriverModal')).show();
                            }
                        });
                });
            });

            // UPDATE DRIVER
            document.getElementById('updateDriver').addEventListener('click', () => {
                const form = document.getElementById('editDriverForm');
                const data = new FormData(form);
                data.append('action', 'update_driver');

                fetch('drivers.php', { method: 'POST', body: data })
                    .then(r => r.json())
                    .then(res => {
                        if (res.success) {
                            Swal.fire('Updated', res.message, 'success');
                            setTimeout(() => location.reload(), 1200);
                        } else {
                            Swal.fire('Error', res.message, 'error');
                        }
                    });
            });

            // DELETE DRIVER
            document.querySelectorAll('.deleteDriverBtn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = btn.getAttribute('data-id');
                    Swal.fire({
                        title: 'Delete Driver?',
                        text: 'This action cannot be undone.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        confirmButtonText: 'Delete',
                    }).then(result => {
                        if (result.isConfirmed) {
                            const data = new FormData();
                            data.append('action', 'delete_driver');
                            data.append('id', id);

                            fetch('drivers.php', { method: 'POST', body: data })
                                .then(r => r.json())
                                .then(res => {
                                    if (res.success) {
                                        Swal.fire('Deleted', res.message, 'success');
                                        setTimeout(() => location.reload(), 1200);
                    } else {
                                        Swal.fire('Error', res.message, 'error');
                                    }
                                });
                        }
                    });
                });
            });
        });
    </script>

<?php include 'footer.php'; ?>