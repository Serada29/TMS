<?php
// rates.php

// --- BEGIN BACKEND PHP (AJAX HANDLER) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    
    require_once '../includes/db_connect.php';
    header('Content-Type: application/json; charset=utf-8');

    $action = $_POST['action'];

    // ADD RATE
    if ($action === 'add_rate') {
        $location = trim($_POST['location'] ?? '');
        $rate = floatval($_POST['rate'] ?? 0);
        $drate = floatval($_POST['drate'] ?? 0);
        $prate = floatval($_POST['prate'] ?? 0);

        if (empty($location) || $rate <= 0) {
            echo json_encode(['success' => false, 'message' => 'Location and a valid Rate are required.']);
            exit;
        }

        try {
            $stmt = $conn->prepare("INSERT INTO rates (location, rate, drate, prate, created_at) VALUES (?, ?, ?, ?, NOW())");
            $stmt->bind_param("sddd", $location, $rate, $drate, $prate);
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Rate added successfully.']);
            } else {
                throw new Exception($conn->error);
            }
        } catch (Exception $e) {
            // Check for duplicate entry error (code 1062)
            if ($conn->errno == 1062) {
                echo json_encode(['success' => false, 'message' => 'Error: A rate for this location already exists.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
            }
        }
        exit;
    }

    // GET ALL RATES (for DataTable)
    if ($action === 'get_rates') {
        $stmt = $conn->prepare("
            SELECT 
                *,
                (rate * (drate / 100)) AS drate_value,
                (rate * (prate / 100)) AS prate_value
            FROM rates 
            ORDER BY location ASC
        ");
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        
        // Format for DataTables
        $data = [];
        foreach ($rows as $row) {
            $data[] = [
                "location" => htmlspecialchars($row['location']),
                "rate" => number_format($row['rate'], 2),
                // Calculated values
                "drate_value" => number_format($row['drate_value'], 2),
                "prate_value" => number_format($row['prate_value'], 2),
                // Raw values for editing
                "raw_rate" => $row['rate'],
                "raw_drate" => $row['drate'],
                "raw_prate" => $row['prate'],
                "id" => $row['id']
            ];
        }
        echo json_encode(['data' => $data]);
        exit;
    }

    // GET SINGLE RATE (for Edit Modal)
    if ($action === 'get_rate') {
        $id = intval($_POST['id'] ?? 0);
        $stmt = $conn->prepare("SELECT * FROM rates WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        if ($result) {
            echo json_encode(['success' => true, 'rate' => $result]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Rate not found.']);
        }
        exit;
    }

    // UPDATE RATE
    if ($action === 'update_rate') {
        $id = intval($_POST['id'] ?? 0);
        $location = trim($_POST['location'] ?? '');
        $rate = floatval($_POST['rate'] ?? 0);
        $drate = floatval($_POST['drate'] ?? 0);
        $prate = floatval($_POST['prate'] ?? 0);

        if ($id <= 0 || empty($location) || $rate <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid data provided.']);
            exit;
        }

        try {
            $stmt = $conn->prepare("UPDATE rates SET location = ?, rate = ?, drate = ?, prate = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("sdddi", $location, $rate, $drate, $prate, $id);
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    echo json_encode(['success' => true, 'message' => 'Rate updated successfully.']);
                } else {
                    echo json_encode(['success' => true, 'message' => 'No changes were made.']);
                }
            } else {
                 throw new Exception($conn->error);
            }
        } catch (Exception $e) {
             if ($conn->errno == 1062) {
                echo json_encode(['success' => false, 'message' => 'Error: A rate for this location already exists.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
            }
        }
        exit;
    }

    // DELETE RATE
    if ($action === 'delete_rate') {
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid ID.']);
            exit;
        }
        $stmt = $conn->prepare("DELETE FROM rates WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'Rate deleted successfully.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Rate not found.']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        }
        exit;
    }

    // --- END BACKEND PHP ---
}
?>

<?php $activePage = 'rates'; ?>
<?php include 'header.php'; ?>

        <main class="admin-main">
            <div class="container-fluid p-4 p-lg-5">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="h3 mb-0">Rates Management</h1>
                        <p class="text-muted mb-0">Manage location rates and driver/helper percentages.</p>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addRateModal">
                            <i class="bi bi-plus-lg me-2"></i>
                            New Rate
                        </button>
                    </div>
                </div>

                <div class="card shadow-sm border-0">
                    <div class="card-body">
                        <table id="ratesTable" class="table table-hover table-bordered" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th>Location</th>
                                    <th>Rate</th>
                                    <th>DRATE (Value)</th>
                                    <th>PRATE (Value)</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>

<div class="modal fade" id="addRateModal" tabindex="-1" aria-labelledby="addRateModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4">
            <form id="addRateForm">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="addRateModalLabel">Add New Rate</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="location" class="form-label">Location *</label>
                        <input type="text" class="form-control" id="location" name="location" required>
                    </div>
                    <div class="mb-3">
                        <label for="rate" class="form-label">Rate (PHP) *</label>
                        <input type="number" class="form-control" id="rate" name="rate" step="0.01" min="0" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="drate" class="form-label">DRATE (%)</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="drate" name="drate" step="0.01" min="0" placeholder="e.g., 15">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="prate" class="form-label">PRATE (%)</label>
                             <div class="input-group">
                                <input type="number" class="form-control" id="prate" name="prate" step="0.01" min="0" placeholder="e.g., 8">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Rate</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editRateModal" tabindex="-1" aria-labelledby="editRateModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4">
            <form id="editRateForm">
                <input type="hidden" name="id" id="editRateId">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="editRateModalLabel">Edit Rate</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="editLocation" class="form-label">Location *</label>
                        <input type="text" class="form-control" id="editLocation" name="location" required>
                    </div>
                    <div class="mb-3">
                        <label for="editRate" class="form-label">Rate (PHP) *</label>
                        <input type="number" class="form-control" id="editRate" name="rate" step="0.01" min="0" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="editDrate" class="form-label">DRATE (%)</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="editDrate" name="drate" step="0.01" min="0" placeholder="e.g., 15">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="editPrate" class="form-label">PRATE (%)</label>
                             <div class="input-group">
                                <input type="number" class="form-control" id="editPrate" name="prate" step="0.01" min="0" placeholder="e.g., 8">
                                <span class="input-group-text">%</span>
                            </div>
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

    // --- Initialize DataTable ---
    var ratesTable = $('#ratesTable').DataTable({
        ajax: {
            url: 'rates.php',
            type: 'POST',
            data: { action: 'get_rates' }
        },
        columns: [
            { data: 'location' },
            { 
                data: 'rate',
                className: 'text-end',
                render: function(data) {
                    return `₱ ${data}`;
                } 
            },
            { 
                data: 'drate_value',
                className: 'text-end',
                 render: function(data, type, row) {
                    return `₱ ${data} <small class="text-muted">(${row.raw_drate}%)</small>`;
                }
            },
            { 
                data: 'prate_value',
                className: 'text-end',
                render: function(data, type, row) {
                    return `₱ ${data} <small class="text-muted">(${row.raw_prate}%)</small>`;
                }
            },
            {
                data: 'id',
                className: 'text-center',
                orderable: false,
                searchable: false,
                render: function(data, type, row) {
                    return `
                        <button class="btn btn-sm btn-info edit-btn" data-id="${data}" title="Edit Rate">
                            <i class="bi bi-pencil-square"></i>
                        </button>
                        <button class="btn btn-sm btn-danger delete-btn" data-id="${data}" title="Delete Rate">
                            <i class="bi bi-trash"></i>
                        </button>
                    `;
                }
            }
        ],
        responsive: true,
        order: [[0, 'asc']] // Default sort by location
    });

    // --- ADD RATE ---
    $('#addRateForm').on('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        formData.append('action', 'add_rate');

        fetch('rates.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                Toast.fire({ icon: 'success', title: data.message });
                bootstrap.Modal.getInstance($('#addRateModal')).hide();
                $('#addRateForm')[0].reset();
                ratesTable.ajax.reload();
            } else {
                Swal.fire('Error', data.message, 'error');
            }
        })
        .catch(error => Swal.fire('Error', 'An unexpected error occurred.', 'error'));
    });

    // --- OPEN EDIT MODAL ---
    $('#ratesTable tbody').on('click', '.edit-btn', function() {
        const rateId = $(this).data('id');
        
        fetch('rates.php', {
            method: 'POST',
            body: new URLSearchParams({ action: 'get_rate', id: rateId })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const rate = data.rate;
                $('#editRateId').val(rate.id);
                $('#editLocation').val(rate.location);
                $('#editRate').val(rate.rate);
                $('#editDrate').val(rate.drate);
                $('#editPrate').val(rate.prate);
                new bootstrap.Modal($('#editRateModal')).show();
            } else {
                Swal.fire('Error', data.message, 'error');
            }
        })
        .catch(error => Swal.fire('Error', 'An unexpected error occurred.', 'error'));
    });

    // --- UPDATE RATE ---
    $('#editRateForm').on('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        formData.append('action', 'update_rate');

        fetch('rates.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                Toast.fire({ icon: 'success', title: data.message });
                bootstrap.Modal.getInstance($('#editRateModal')).hide();
                ratesTable.ajax.reload();
            } else {
                Swal.fire('Error', data.message, 'error');
            }
        })
        .catch(error => Swal.fire('Error', 'An unexpected error occurred.', 'error'));
    });

    // --- DELETE RATE ---
    $('#ratesTable tbody').on('click', '.delete-btn', function() {
        const rateId = $(this).data('id');
        
        Swal.fire({
            title: 'Are you sure?',
            text: "You won't be able to revert this!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('rates.php', {
                    method: 'POST',
                    body: new URLSearchParams({ action: 'delete_rate', id: rateId })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        Toast.fire({ icon: 'success', title: data.message });
                        ratesTable.ajax.reload();
                    } else {
                        Swal.fire('Error', data.message, 'error');
                    }
                })
                .catch(error => Swal.fire('Error', 'An unexpected error occurred.', 'error'));
            }
        });
    });

});
</script>