<?php
$activePage = 'client_monitoring';
require_once '../includes/db_connect.php';

// Handle Add Client
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_client') {
    $client_name = trim($_POST['client_name']);
    if (!empty($client_name)) {
        $stmt = $conn->prepare("INSERT INTO clients (client_name) VALUES (?)");
        $stmt->bind_param("s", $client_name);
        if ($stmt->execute()) {
            // Success
        } else {
            // Error
        }
        $stmt->close();
    }
    header("Location: client_monitoring.php");
    exit;
}

// Handle Delete Client
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_client') {
    $client_id = intval($_POST['client_id']);
    if ($client_id > 0) {
        $stmt = $conn->prepare("DELETE FROM clients WHERE id = ?");
        $stmt->bind_param("i", $client_id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: client_monitoring.php");
    exit;
}

// Handle Add Client Item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_client_item') {
    $client_id = intval($_POST['client_id']);
    $eta = $_POST['eta'] ?? null;
    $pod = $_POST['pod'] ?? null;
    $shipment = $_POST['shipment'] ?? null;
    $bl_no = $_POST['bl_no'] ?? null;
    $entry_no = $_POST['entry_no'] ?? null;
    $status = $_POST['status'] ?? null;
    $cro_no = $_POST['cro_no'] ?? null;
    $client_code = $_POST['client_code'] ?? null;

    if ($client_id > 0) {
        $stmt = $conn->prepare("INSERT INTO client_items (client_id, eta, pod, shipment, bl_no, entry_no, status, cro_no, client_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issssssss", $client_id, $eta, $pod, $shipment, $bl_no, $entry_no, $status, $cro_no, $client_code);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: client_monitoring.php");
    exit;
}

// Handle Edit Client Item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_client_item') {
    $item_id = intval($_POST['item_id']);
    $eta = $_POST['eta'] ?? null;
    $pod = $_POST['pod'] ?? null;
    $shipment = $_POST['shipment'] ?? null;
    $bl_no = $_POST['bl_no'] ?? null;
    $entry_no = $_POST['entry_no'] ?? null;
    $status = $_POST['status'] ?? null;
    $cro_no = $_POST['cro_no'] ?? null;
    $client_code = $_POST['client_code'] ?? null;

    if ($item_id > 0) {
        $stmt = $conn->prepare("UPDATE client_items SET eta=?, pod=?, shipment=?, bl_no=?, entry_no=?, status=?, cro_no=?, client_code=? WHERE id=?");
        $stmt->bind_param("ssssssssi", $eta, $pod, $shipment, $bl_no, $entry_no, $status, $cro_no, $client_code, $item_id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: client_monitoring.php");
    exit;
}

// Handle Delete Client Item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_client_item') {
    $item_id = intval($_POST['item_id']);
    if ($item_id > 0) {
        $stmt = $conn->prepare("DELETE FROM client_items WHERE id = ?");
        $stmt->bind_param("i", $item_id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: client_monitoring.php");
    exit;
}

// Fetch Clients and their Items with Dynamic Status Logic
$clients = [];
$result = $conn->query("SELECT * FROM clients ORDER BY id ASC");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $row['items'] = []; // Initialize items array
        // Fetch items for this client
        $item_stmt = $conn->prepare("SELECT * FROM client_items WHERE client_id = ? ORDER BY created_at DESC");
        $item_stmt->bind_param("i", $row['id']);
        $item_stmt->execute();
        $item_result = $item_stmt->get_result();
        while ($item = $item_result->fetch_assoc()) {
            $item['raw_status'] = $item['status']; // Store original status for editing

            // Dynamic Status Logic
            $current_status = strtoupper(trim($item['status']));
            if (strpos($current_status, 'FOR DELIVERY') === 0 && !empty($item['bl_no'])) {
                // Check gatepass and containers
                $gp_stmt = $conn->prepare("SELECT id FROM gatepass WHERE bl_no = ? LIMIT 1");
                $gp_stmt->bind_param("s", $item['bl_no']);
                $gp_stmt->execute();
                $gp_res = $gp_stmt->get_result();
                if ($gp_row = $gp_res->fetch_assoc()) {
                    $gatepass_id = $gp_row['id'];
                    // Count pending containers
                    $cnt_stmt = $conn->prepare("SELECT COUNT(*) as count FROM containers WHERE gatepass_id = ? AND status = 'Pending'");
                    $cnt_stmt->bind_param("i", $gatepass_id);
                    $cnt_stmt->execute();
                    $cnt_res = $cnt_stmt->get_result()->fetch_assoc();
                    $pending_count = $cnt_res['count'];

                    if ($pending_count > 0) {
                        $item['status'] = "FOR DELIVERY - LAST $pending_count CNTRS";
                    } else {
                        // Check if there were any containers at all to assume "DELIVERED"
                        $all_cnt_stmt = $conn->prepare("SELECT COUNT(*) as count FROM containers WHERE gatepass_id = ?");
                        $all_cnt_stmt->bind_param("i", $gatepass_id);
                        $all_cnt_stmt->execute();
                        $all_cnt = $all_cnt_stmt->get_result()->fetch_assoc()['count'];
                        if ($all_cnt > 0) {
                            $item['status'] = "DELIVERED";
                        }
                    }
                }
            }
            $row['items'][] = $item;
        }
        $item_stmt->close();
        $clients[] = $row;
    }
}
?>
<?php include 'header.php'; ?>

<!-- Main Content -->

<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">
        <!-- Page Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0">Client Monitoring</h1>
                <p class="text-muted mb-0">Manage and monitor your clients.</p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addClientModal">
                    <i class="bi bi-plus-lg me-2"></i>
                    Add Client
                </button>
            </div>
        </div>

        <!-- Client Tabs -->
        <ul class="nav nav-tabs mb-4" id="clientTabs" role="tablist">
            <?php foreach ($clients as $index => $client): ?>
                <li class="nav-item" role="presentation">
                    <div class="nav-link <?= $index === 0 ? 'active' : '' ?> d-flex align-items-center justify-content-between gap-2"
                        id="tab-client-<?= $client['id'] ?>" data-bs-toggle="tab"
                        data-bs-target="#content-client-<?= $client['id'] ?>" role="tab"
                        aria-controls="content-client-<?= $client['id'] ?>"
                        aria-selected="<?= $index === 0 ? 'true' : 'false' ?>" style="cursor: pointer; min-width: 150px;">
                        <span><?= htmlspecialchars($client['client_name']) ?></span>
                        <form method="POST" class="d-inline m-0 p-0"
                            onsubmit="return confirm('Are you sure you want to delete this client?');">
                            <input type="hidden" name="action" value="delete_client">
                            <input type="hidden" name="client_id" value="<?= $client['id'] ?>">
                            <button type="submit" class="btn btn-link p-0 text-danger ms-2"
                                style="text-decoration: none; z-index: 10; position: relative;" title="Delete Client">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>

        <!-- Client Content -->
        <div class="tab-content" id="clientTabsContent">
            <?php if (empty($clients)): ?>
                <div class="alert alert-info">No clients found. Click "Add Client" to get started.</div>
            <?php else: ?>
                <?php foreach ($clients as $index => $client): ?>
                    <div class="tab-pane fade <?= $index === 0 ? 'show active' : '' ?>" id="content-client-<?= $client['id'] ?>"
                        role="tabpanel" aria-labelledby="tab-client-<?= $client['id'] ?>">
                        <div class="card shadow-sm border-0">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h5 class="card-title mb-0"><?= htmlspecialchars($client['client_name']) ?> Details</h5>
                                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal"
                                        data-bs-target="#addClientItemModal"
                                        onclick="document.getElementById('itemClientId').value = <?= $client['id'] ?>; document.getElementById('itemClientName').textContent = '<?= htmlspecialchars($client['client_name']) ?>';">
                                        <i class="bi bi-plus-lg me-1"></i> Add Item
                                    </button>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle" id="table-client-<?= $client['id'] ?>">
                                        <thead class="table-light">
                                            <tr>
                                                <th>ETA</th>
                                                <th>POD</th>
                                                <th>Shipment</th>
                                                <th>BL No.</th>
                                                <th>Entry No.</th>
                                                <th>Status</th>
                                                <th>CRO No.</th>
                                                <th>Client Code</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($client['items'])): ?>
                                                <!-- Empty row for DataTables compatibility -->
                                            <?php else: ?>
                                                <?php foreach ($client['items'] as $item): ?>
                                                    <tr>
                                                        <td><?= $item['eta'] ? date('M d, Y', strtotime($item['eta'])) : '' ?></td>
                                                        <td><?= htmlspecialchars($item['pod']) ?></td>
                                                        <td><?= htmlspecialchars($item['shipment']) ?></td>
                                                        <td><?= htmlspecialchars($item['bl_no']) ?></td>
                                                        <td><?= htmlspecialchars($item['entry_no']) ?></td>
                                                        <td>
                                                            <span
                                                                class="badge bg-<?= strpos($item['status'], 'DELIVERED') !== false ? 'success' : (strpos($item['status'], 'FOR DELIVERY') !== false ? 'info' : 'secondary') ?>">
                                                                <?= htmlspecialchars($item['status']) ?>
                                                            </span>
                                                        </td>
                                                        <td><?= htmlspecialchars($item['cro_no']) ?></td>
                                                        <td><?= htmlspecialchars($item['client_code']) ?></td>
                                                        <td>
                                                            <div class="d-flex gap-2">
                                                                <button class="btn btn-sm btn-outline-primary"
                                                                    onclick='editItem(<?= json_encode($item) ?>)' data-bs-toggle="modal"
                                                                    data-bs-target="#editClientItemModal">
                                                                    <i class="bi bi-pencil"></i>
                                                                </button>
                                                                <form method="POST" class="d-inline"
                                                                    onsubmit="return confirm('Delete this item?');">
                                                                    <input type="hidden" name="action" value="delete_client_item">
                                                                    <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                                                        <i class="bi bi-trash"></i>
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

    </div>
</main>

<!-- Add Client Modal -->
<div class="modal fade" id="addClientModal" tabindex="-1" aria-labelledby="addClientModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addClientModalLabel">Add New Client</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_client">
                    <div class="mb-3">
                        <label for="clientName" class="form-label">Client Name</label>
                        <input type="text" class="form-control" id="clientName" name="client_name" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Add Client</button>
                </div>
            </form>
        </div>
    </div>
</div>


<!-- Add Client Item Modal -->
<div class="modal fade" id="addClientItemModal" tabindex="-1" aria-labelledby="addClientItemModalLabel"
    aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addClientItemModalLabel">Add Item for <span id="itemClientName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_client_item">
                    <input type="hidden" name="client_id" id="itemClientId">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="itemEta" class="form-label">ETA</label>
                            <input type="date" class="form-control" id="itemEta" name="eta" required>
                        </div>
                        <div class="col-md-6">
                            <label for="itemPod" class="form-label">POD</label>
                            <input type="text" class="form-control" id="itemPod" name="pod">
                        </div>
                        <div class="col-md-6">
                            <label for="itemShipment" class="form-label">Shipment</label>
                            <input type="text" class="form-control" id="itemShipment" name="shipment">
                        </div>
                        <div class="col-md-6">
                            <label for="itemBl" class="form-label">BL No.</label>
                            <input type="text" class="form-control" id="itemBl" name="bl_no">
                        </div>
                        <div class="col-md-6">
                            <label for="itemEntry" class="form-label">Entry No.</label>
                            <input type="text" class="form-control" id="itemEntry" name="entry_no">
                        </div>
                        <div class="col-md-6">
                            <label for="itemStatus" class="form-label">Status</label>
                            <input type="text" class="form-control" id="itemStatus" name="status"
                                placeholder="e.g., FOR DELIVERY">
                        </div>
                        <div class="col-md-6">
                            <label for="itemCro" class="form-label">CRO No.</label>
                            <input type="text" class="form-control" id="itemCro" name="cro_no">
                        </div>
                        <div class="col-md-6">
                            <label for="itemClientCode" class="form-label">Client Code</label>
                            <input type="text" class="form-control" id="itemClientCode" name="client_code">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Save Item</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Client Item Modal -->
<div class="modal fade" id="editClientItemModal" tabindex="-1" aria-labelledby="editClientItemModalLabel"
    aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editClientItemModalLabel">Edit Item</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit_client_item">
                    <input type="hidden" name="item_id" id="editItemId">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="editItemEta" class="form-label">ETA</label>
                            <input type="date" class="form-control" id="editItemEta" name="eta" required>
                        </div>
                        <div class="col-md-6">
                            <label for="editItemPod" class="form-label">POD</label>
                            <input type="text" class="form-control" id="editItemPod" name="pod">
                        </div>
                        <div class="col-md-6">
                            <label for="editItemShipment" class="form-label">Shipment</label>
                            <input type="text" class="form-control" id="editItemShipment" name="shipment">
                        </div>
                        <div class="col-md-6">
                            <label for="editItemBl" class="form-label">BL No.</label>
                            <input type="text" class="form-control" id="editItemBl" name="bl_no">
                        </div>
                        <div class="col-md-6">
                            <label for="editItemEntry" class="form-label">Entry No.</label>
                            <input type="text" class="form-control" id="editItemEntry" name="entry_no">
                        </div>
                        <div class="col-md-6">
                            <label for="editItemStatus" class="form-label">Status</label>
                            <input type="text" class="form-control" id="editItemStatus" name="status">
                        </div>
                        <div class="col-md-6">
                            <label for="editItemCro" class="form-label">CRO No.</label>
                            <input type="text" class="form-control" id="editItemCro" name="cro_no">
                        </div>
                        <div class="col-md-6">
                            <label for="editItemClientCode" class="form-label">Client Code</label>
                            <input type="text" class="form-control" id="editItemClientCode" name="client_code">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Update Item</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function editItem(item) {
        document.getElementById('editItemId').value = item.id;
        document.getElementById('editItemEta').value = item.eta;
        document.getElementById('editItemPod').value = item.pod;
        document.getElementById('editItemShipment').value = item.shipment;
        document.getElementById('editItemBl').value = item.bl_no;
        document.getElementById('editItemEntry').value = item.entry_no;
        document.getElementById('editItemStatus').value = item.raw_status || item.status; // Use raw status if available
        document.getElementById('editItemCro').value = item.cro_no;
        document.getElementById('editItemClientCode').value = item.client_code;
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Initialize DataTables for all client tables
        $('table[id^="table-client-"]').DataTable({
            responsive: true,
            order: [[0, 'desc']], // Sort by ETA desc by default
            columnDefs: [
                { orderable: false, targets: -1 } // Disable sorting on Actions column
            ]
        });

        // Fix for DataTables in tabs (adjust columns when tab is shown)
        $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        });
    });
</script>

<?php include 'footer.php'; ?>