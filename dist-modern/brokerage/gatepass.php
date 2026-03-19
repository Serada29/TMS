<?php
// gatepass.php
require_once '../includes/db_connect.php';


// Handle AJAX requests (JSON responses)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    header('Content-Type: application/json; charset=utf-8');

    // GET GATEPASSES (by status)
    // MODIFIED: Added container counts
    if ($action === 'get_gatepasses') {
        $status = $_POST['status'] ?? '';
        if (!in_array($status, ['Active', 'Pending', 'Finished'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid status']);
            exit;
        }
        
        // Updated query to LEFT JOIN containers and get counts
        $stmt = $conn->prepare("
            SELECT 
                g.*,
                COUNT(c.id) AS total_containers,
                SUM(CASE WHEN c.status = 'Pending' THEN 1 ELSE 0 END) AS pending_containers
            FROM 
                gatepass g
            LEFT JOIN 
                containers c ON g.id = c.gatepass_id
            WHERE 
                g.status = ?
            GROUP BY
                g.id
            ORDER BY 
                g.id DESC
        ");
        
        $stmt->bind_param("s", $status);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode(['success' => true, 'gatepasses' => $rows]);
        exit;
    }

    // ADD GATEPASS
    if ($action === 'add_gatepass') {
        $shipment = trim($_POST['shipment'] ?? '');
        $entry = trim($_POST['entry'] ?? '');
        $sl = trim($_POST['sl'] ?? '');
        $bl = trim($_POST['bl'] ?? '');
        $sto = trim($_POST['sto'] ?? '');
        $cro = trim($_POST['cro'] ?? '');
        $status = 'Pending';

        if ($shipment === '' || $entry === '' || $sl === '' || $bl === '') {
            echo json_encode(['success' => false, 'message' => 'Please fill required fields.']);
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO gatepass (shipment, entry_no, sl_no, bl_no, sto_no, cro_no, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("sssssss", $shipment, $entry, $sl, $bl, $sto, $cro, $status);

        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Gatepass added successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'DB Error: ' . $conn->error]);
        }
        exit;
    }

    // GET SINGLE GATEPASS
    if ($action === 'get_gatepass') {
        $id = intval($_POST['id'] ?? 0);
        $stmt = $conn->prepare("SELECT * FROM gatepass WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        if ($result) {
            echo json_encode(['success' => true, 'gatepass' => $result]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Not found']);
        }
        exit;
    }

    // UPDATE GATEPASS (MODIFIED: Removed status)
    if ($action === 'update_gatepass') {
        $id = intval($_POST['id'] ?? 0);
        $shipment = trim($_POST['shipment'] ?? '');
        $entry = trim($_POST['entry'] ?? '');
        $sl = trim($_POST['sl'] ?? '');
        $bl = trim($_POST['bl'] ?? '');
        $sto = trim($_POST['sto'] ?? '');
        $cro = trim($_POST['cro'] ?? '');

        if ($id <= 0 || $shipment === '' || $entry === '' || $sl === '' || $bl === '') {
            echo json_encode(['success' => false, 'message' => 'Invalid input']);
            exit;
        }

        $stmt = $conn->prepare("UPDATE gatepass SET shipment = ?, entry_no = ?, sl_no = ?, bl_no = ?, sto_no = ?, cro_no = ?, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param("ssssssi", $shipment, $entry, $sl, $bl, $sto, $cro, $id);

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'Gatepass updated']);
            } else {
                echo json_encode(['success' => false, 'message' => 'No changes made or gatepass not found']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'DB Error: ' . $conn->error]);
        }
        exit;
    }

    // DELETE GATEPASS
    if ($action === 'delete_gatepass') {
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid id']);
            exit;
        }
        $stmt = $conn->prepare("DELETE FROM gatepass WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'Gatepass deleted']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Gatepass not found']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'DB Error: ' . $conn->error]);
        }
        exit;
    }
    
    // GET containers
    if ($action === 'get_containers') {
        $gatepass_id = intval($_POST['gatepass_id']);
        // MODIFIED: Select id and order by id
        $stmt = $conn->prepare("SELECT * FROM containers WHERE gatepass_id = ? ORDER BY id ASC");
        $stmt->bind_param("i", $gatepass_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($r = $result->fetch_assoc()) $rows[] = $r;
        echo json_encode(['success' => true, 'containers' => $rows]);
        exit;
    }

    // ADD container (MODIFIED: Bulk add + Status change + Optional Description)
    if ($action === 'add_container') {
        $gatepass_id = intval($_POST['gatepass_id'] ?? 0);
        $bulk_containers = trim($_POST['bulk_containers'] ?? '');

        if ($gatepass_id <= 0 || $bulk_containers === '') {
            echo json_encode(['success' => false, 'message' => 'No container data provided.']);
            exit;
        }

        $lines = explode("\n", $bulk_containers);
        $added_count = 0;
        
        $conn->begin_transaction();
        
        try {
            $stmt = $conn->prepare("INSERT INTO containers (gatepass_id, container_no, description, reference, status) VALUES (?, ?, ?, ?, 'Pending')");
            
            foreach ($lines as $index => $line) {
                $line = trim($line);
                if (empty($line)) continue;

                // Remove numbering like "1. ", "10. ", etc.
                $line = preg_replace('/^\d+\.\s*/', '', $line);

                // MODIFIED: Smart parsing for optional description
                $parts = array_map('trim', explode(" - ", $line, 3));
                
                $container_no = '';
                $description = ''; // Default to empty
                $reference = '';

                if (count($parts) === 3) {
                    // Format: Container - Description - Reference
                    $container_no = $parts[0];
                    $description = $parts[1];
                    $reference = $parts[2];
                } elseif (count($parts) === 2) {
                    // Format: Container - Reference
                    $container_no = $parts[0];
                    $reference = $parts[1];
                    // description remains ""
                } else {
                    throw new Exception("Invalid format on line " . ($index + 1) . ": Expected 'Container - Description - Reference' OR 'Container - Reference'");
                }

                // MODIFIED: Description is no longer required
                if (empty($container_no) || empty($reference)) {
                     throw new Exception("Missing data on line " . ($index + 1) . ". 'Container' and 'Reference' are required.");
                }

                $stmt->bind_param("isss", $gatepass_id, $container_no, $description, $reference);
                if (!$stmt->execute()) {
                    throw new Exception("Database error on line " . ($index + 1) . ": " . $stmt->error);
                }
                $added_count++;
            }
            $stmt->close();

            if ($added_count > 0) {
                // UPDATE Gatepass status to Active
                $updateStmt = $conn->prepare("UPDATE gatepass SET status = 'Active', updated_at = NOW() WHERE id = ? AND status = 'Pending'");
                $updateStmt->bind_param("i", $gatepass_id);
                $updateStmt->execute();
                $updateStmt->close();
            }

            $conn->commit();
            echo json_encode(['success' => true, 'message' => "$added_count containers added successfully. Gatepass activated."]);

        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // NEW: DELETE CONTAINER
    if ($action === 'delete_container') {
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid container ID']);
            exit;
        }
        $stmt = $conn->prepare("DELETE FROM containers WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'Container deleted']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Container not found']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'DB Error: ' . $conn->error]);
        }
        exit;
    }


    // Unknown action
    echo json_encode(['success' => false, 'message' => 'Unknown action']);
    exit;
}
?>

<?php $activePage = 'gatepass'; ?>
<?php include 'header.php'; ?>

<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0">Gatepass Management</h1>
                <p class="text-muted mb-0">Manage gatepasses and container lists</p>
            </div>
            <div>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addGatepassModal">
                    <i class="bi bi-plus-lg me-2"></i>Add Gatepass
                </button>
            </div>
        </div>

        <ul class="nav nav-tabs" id="gatepassTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-active" data-bs-toggle="tab" data-bs-target="#tabActive" type="button">Active</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-pending" data-bs-toggle="tab" data-bs-target="#tabPending" type="button">Pending</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-finished" data-bs-toggle="tab" data-bs-target="#tabFinished" type="button">Finished</button>
            </li>
        </ul>

        <div class="tab-content pt-3">
            <div class="tab-pane fade show active" id="tabActive" role="tabpanel">
                <div class="card shadow-sm border-0">
                    <div class="card-body">
                        <table id="activeTable" class="table table-hover table-bordered" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>Date</th>
                                    <th>Shipment</th>
                                    <th>Entry</th>
                                    <th>S/L</th>
                                    <th>BL</th>
                                    <th>STO</th>
                                    <th>CRO</th>
                                    <th>Containers</th>
                                    <th>Status</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="tabPending" role="tabpanel">
                <div class="card shadow-sm border-0">
                    <div class="card-body">
                        <table id="pendingTable" class="table table-hover table-bordered" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>Date</th>
                                    <th>Shipment</th>
                                    <th>Entry</th>
                                    <th>S/L</th>
                                    <th>BL</th>
                                    <th>STO</th>
                                    <th>CRO</th>
                                    <th>Containers</th>
                                    <th>Status</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="tabFinished" role="tabpanel">
                <div class="card shadow-sm border-0">
                    <div class="card-body">
                        <table id="finishedTable" class="table table-hover table-bordered" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>Date</th>
                                    <th>Shipment</th>
                                    <th>Entry</th>
                                    <th>S/L</th>
                                    <th>BL</th>
                                    <th>STO</th>
                                    <th>CRO</th>
                                    <th>Containers</th>
                                    <th>Status</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<div class="modal fade" id="addGatepassModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Add Gatepass</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="addGatepassForm">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Shipment *</label>
                        <input type="text" name="shipment" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Entry *</label>
                        <input type="text" name="entry" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">S/L *</label>
                        <input type="text" name="sl" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">BL *</label>
                        <input type="text" name="bl" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">STO</label>
                        <input type="text" name="sto" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">CRO</label>
                        <input type="text" name="cro" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Gatepass</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editGatepassModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">Edit Gatepass</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="editGatepassForm">
                <input type="hidden" name="id" id="editGatepassId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Shipment *</label>
                        <input type="text" name="shipment" id="editShipment" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Entry *</label>
                        <input type="text" name="entry" id="editEntry" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">S/L *</label>
                        <input type="text" name="sl" id="editSl" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">BL *</label>
                        <input type="text" name="bl" id="editBl" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">STO</label>
                        <input type="text" name="sto" id="editSto" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">CRO</label>
                        <input type="text" name="cro" id="editCro" class="form-control">
                    </div>
                    </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="saveEditGatepass" class="btn btn-info">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>


<div class="modal fade" id="containerModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered"> <div class="modal-content rounded-4">
      <div class="modal-header bg-secondary text-white">
        <h5 class="modal-title">Gatepass Containers - ID: <span id="gatepassContainerId"></span></h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">

        <form id="addContainerForm" class="row g-2 mb-3">
          <input type="hidden" id="gatepassIdForContainer" name="gatepass_id">
          <div class="col-12">
            <label for="bulkContainerInput" class="form-label">Bulk Add Containers</label>
            <textarea class="form-control" id="bulkContainerInput" name="bulk_containers" rows="10" placeholder="One container per line. Format:&#10;ContainerNo - Description - ReferenceNo&#10;OR&#10;ContainerNo - ReferenceNo (Description will be blank)"></textarea>
            <div class="form-text">
                Example (with desc): HASU4219930 - URINARY - 1404786848<br>
                Example (no desc): TCNU1234567 - 1404786849
            </div>
          </div>
          <div class="col-12 text-end">
            <button type="submit" class="btn btn-success">Add Containers</button>
          </div>
        </form>

        <table class="table table-bordered table-sm" id="containerTable">
          <thead class="table-light">
            <tr>
              <th>Container No.</th>
              <th>Description</th>
              <th>Reference</th>
              <th>Status</th>
              <th>Actions</th> </tr>
          </thead>
          <tbody>
            </tbody>
        </table>

      </div>
    </div>
  </div>
</div>


    
<script>
document.addEventListener('DOMContentLoaded', () => {
    // DataTables references
    let dtActive, dtPending, dtFinished;

    function initTable(tableSelector, status) {
        if ($.fn.DataTable.isDataTable(tableSelector)) {
            $(tableSelector).DataTable().clear().destroy();
            $(tableSelector).find('tbody').empty();
        }

        return fetch('gatepass.php', {
            method: 'POST',
            body: new URLSearchParams({ action: 'get_gatepasses', status })
        })
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                Swal.fire('Error', res.message || 'Could not load data', 'error');
                return;
            }

            // MODIFIED: Added container count
            const data = res.gatepasses.map(row => [
                row.id,
                row.created_at,
                escapeHtml(row.shipment),
                escapeHtml(row.entry_no),
                escapeHtml(row.sl_no),
                escapeHtml(row.bl_no),
                escapeHtml(row.sto_no ?? ''),
                escapeHtml(row.cro_no ?? ''),
                // New column for container count
                `<span class="badge bg-info">${row.pending_containers ?? 0} / ${row.total_containers ?? 0}</span>`,
                `<span class="badge ${
                    row.status === 'Active' ? 'bg-success' :
                    row.status === 'Finished' ? 'bg-secondary' : 'bg-warning text-dark'
                }">${row.status}</span>`,
                `<button class="btn btn-sm text-dark view-btn" data-id="${row.id}" title="View Containers">
                    <i class="bi bi-eye text-dark fs-5"></i>
                </button>
                <button class="btn btn-sm text-warning edit-btn" data-id="${row.id}" title="Edit Gatepass">
                    <i class="bi bi-pencil-square"></i>
                </button>
                <button class="btn btn-sm text-danger delete-btn" data-id="${row.id}" title="Delete Gatepass">
                    <i class="bi bi-trash"></i>
                </button>`
            ]);

            const dt = $(tableSelector).DataTable({
                data,
                destroy: true,
                // MODIFIED: Added Containers column definition
                columns: [
                    { title: "ID" },
                    { title: "Date" },
                    { title: "Shipment" },
                    { title: "Entry" },
                    { title: "S/L" },
                    { title: "BL" },
                    { title: "STO" },
                    { title: "CRO" },
                    { title: "Containers", orderable: false, searchable: false, className: 'text-center' }, // New
                    { title: "Status" },
                    { title: "Actions", orderable: false, searchable: false, className: 'text-center' }
                ],
                order: [[0, 'desc']],
                pageLength: 10,
                lengthChange: false,
                responsive: true
            });

            $(tableSelector + ' tbody').off('click', '.view-btn').on('click', '.view-btn', function() {
                const id = $(this).data('id');
                openContainerModal(id);
            });

            $(tableSelector + ' tbody').off('click', '.edit-btn').on('click', '.edit-btn', function() {
                const id = $(this).data('id');
                openEditModal(id);
            });

            $(tableSelector + ' tbody').off('click', '.delete-btn').on('click', '.delete-btn', function() {
                const id = $(this).data('id');
                confirmDelete(id);
            });

            return dt;
        })
        .catch(err => {
            Swal.fire('Error', 'Failed to load data', 'error');
            console.error(err);
        });
    }

    // Initial load
    initTable('#activeTable', 'Active');
    initTable('#pendingTable', 'Pending');
    initTable('#finishedTable', 'Finished');

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    // Add Gatepass
    document.getElementById('addGatepassForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const form = e.target;
        const formData = new FormData(form);
        formData.append('action', 'add_gatepass');

        fetch('gatepass.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    Swal.fire('Saved', res.message, 'success');
                    bootstrap.Modal.getInstance(document.getElementById('addGatepassModal')).hide();
                    form.reset();
                    initTable('#activeTable', 'Active');
                    initTable('#pendingTable', 'Pending');
                    initTable('#finishedTable', 'Finished');
                } else {
                    Swal.fire('Error', res.message || 'Failed to save', 'error');
                }
            });
    });

    // Open Edit Modal
    function openEditModal(id) {
        const data = new URLSearchParams({ action: 'get_gatepass', id });
        fetch('gatepass.php', { method: 'POST', body: data })
            .then(r => r.json())
            .then(res => {
                if (!res.success) {
                    Swal.fire('Error', res.message || 'Not found', 'error');
                    return;
                }
                const g = res.gatepass;
                document.getElementById('editGatepassId').value = g.id;
                document.getElementById('editShipment').value = g.shipment;
                document.getElementById('editEntry').value = g.entry_no;
                document.getElementById('editSl').value = g.sl_no;
                document.getElementById('editBl').value = g.bl_no;
                document.getElementById('editSto').value = g.sto_no;
                document.getElementById('editCro').value = g.cro_no;
                // Status field removed
                new bootstrap.Modal(document.getElementById('editGatepassModal')).show();
            });
    }

    // Save Edit
    document.getElementById('saveEditGatepass').addEventListener('click', () => {
        const form = document.getElementById('editGatepassForm');
        const formData = new FormData(form);
        formData.append('action', 'update_gatepass');

        fetch('gatepass.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    Swal.fire('Updated', res.message, 'success');
                    bootstrap.Modal.getInstance(document.getElementById('editGatepassModal')).hide();
                    initTable('#activeTable', 'Active');
                    initTable('#pendingTable', 'Pending');
                    initTable('#finishedTable', 'Finished');
                } else {
                    Swal.fire('Error', res.message || 'Failed to update', 'error');
                }
            });
    });

    // Confirm Delete
    function confirmDelete(id) {
        Swal.fire({
            title: 'Delete gatepass?',
            text: 'This will also delete all associated containers! This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            confirmButtonText: 'Delete'
        }).then(result => {
            if (result.isConfirmed) {
                const data = new URLSearchParams({ action: 'delete_gatepass', id });
                fetch('gatepass.php', { method: 'POST', body: data })
                    .then(r => r.json())
                    .then(res => {
                        if (res.success) {
                            Swal.fire('Deleted', res.message, 'success');
                            initTable('#activeTable', 'Active');
                            initTable('#pendingTable', 'Pending');
                            initTable('#finishedTable', 'Finished');
                        } else {
                            Swal.fire('Error', res.message || 'Failed to delete', 'error');
                        }
                    });
            }
        });
    }

    // Tab refresh
    document.querySelectorAll('#gatepassTabs button[data-bs-toggle="tab"]').forEach(btn => {
        btn.addEventListener('shown.bs.tab', (e) => {
            const target = e.target.getAttribute('data-bs-target');
            if (target === '#tabActive') initTable('#activeTable', 'Active');
            if (target === '#tabPending') initTable('#pendingTable', 'Pending');
            if (target === '#tabFinished') initTable('#finishedTable', 'Finished');
        });
    });

    // --- Container Modal Logic ---
    const containerModalEl = document.getElementById('containerModal');
    const containerModal = new bootstrap.Modal(containerModalEl);
    const containerTbody = document.querySelector('#containerTable tbody');
    const addContainerForm = document.getElementById('addContainerForm');

    // Function to load containers into the modal
    function loadContainers(gatepass_id) {
        containerTbody.innerHTML = `<tr><td colspan="5">Loading...</td></tr>`; // MODIFIED: colspan 5
        
        fetch('gatepass.php', {
            method: 'POST',
            body: new URLSearchParams({ action: 'get_containers', gatepass_id: gatepass_id })
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                containerTbody.innerHTML = ''; 
                if (res.containers.length === 0) {
                     containerTbody.innerHTML = `<tr><td colspan="5">No containers added yet.</td></tr>`; // MODIFIED: colspan 5
                     return;
                }
                res.containers.forEach(c => {
                    containerTbody.innerHTML += `
                        <tr>
                            <td>${escapeHtml(c.container_no)}</td>
                            <td>${escapeHtml(c.description)}</td>
                            <td>${escapeHtml(c.reference)}</td>
                            <td><span class="badge ${c.status == 'Done' ? 'bg-success' : 'bg-warning text-dark'}">${escapeHtml(c.status)}</span></td>
                            <td class="text-center">
                                <button class="btn btn-sm btn-danger delete-container-btn" data-id="${c.id}" title="Delete Container">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>`;
                });
            } else {
                containerTbody.innerHTML = `<tr><td colspan="5">Error loading containers.</td></tr>`; // MODIFIED: colspan 5
                Swal.fire('Error', res.message || 'Could not load containers', 'error');
            }
        });
    }

    // Function to open the modal (called by view-btn)
    function openContainerModal(id) {
        document.getElementById('gatepassContainerId').textContent = id;
        document.getElementById('gatepassIdForContainer').value = id;
        loadContainers(id); 
        containerModal.show();
    }

    // Add submit handler for the container form
    addContainerForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const formData = new FormData(addContainerForm);
        formData.append('action', 'add_container');
        const gatepass_id = document.getElementById('gatepassIdForContainer').value;

        fetch('gatepass.php', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                Swal.fire('Added!', res.message, 'success');
                // MODIFIED: Clear the textarea
                document.getElementById('bulkContainerInput').value = ''; 
                loadContainers(gatepass_id); 
                
                // MODIFIED: Refresh main tables
                initTable('#activeTable', 'Active');
                initTable('#pendingTable', 'Pending');
            } else {
                Swal.fire('Error', res.message || 'Failed to add container(s)', 'error');
            }
        });
    });

    // NEW: Add event listener for deleting containers
    containerModalEl.addEventListener('click', (e) => {
        const deleteBtn = e.target.closest('.delete-container-btn');
        if (deleteBtn) {
            const container_id = deleteBtn.dataset.id;
            const gatepass_id = document.getElementById('gatepassIdForContainer').value;
            
            Swal.fire({
                title: 'Delete this container?',
                text: 'This action cannot be undone.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Yes, delete it'
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('gatepass.php', {
                        method: 'POST',
                        body: new URLSearchParams({ action: 'delete_container', id: container_id })
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (res.success) {
                            Swal.fire('Deleted!', res.message, 'success');
                            loadContainers(gatepass_id); // Reload list
                            
                            // MODIFIED: Refresh main tables to update counts
                            initTable('#activeTable', 'Active');
                            initTable('#pendingTable', 'Pending');
                            initTable('#finishedTable', 'Finished');
                        } else {
                            Swal.fire('Error', res.message, 'error');
                        }
                    });
                }
            });
        }
    });

    // MODIFIED: Refresh counts when modal is closed (in case status was changed)
    containerModalEl.addEventListener('hidden.bs.modal', () => {
        initTable('#activeTable', 'Active');
        initTable('#pendingTable', 'Pending');
        initTable('#finishedTable', 'Finished');
    });

});
</script>

<?php include 'footer.php'; ?>