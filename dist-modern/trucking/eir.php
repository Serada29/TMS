<?php
// eir.php
require_once '../includes/db_connect.php';

// --- Helper function to get style based on selectivity ---
// Moved to top to be accessible by PHP
function getSelectivityStyle($selectivity)
{
    if (!$selectivity)
        return '';
    $lowerSelectivity = strtolower($selectivity);
    $color = '';
    switch ($lowerSelectivity) {
        case 'orange':
            $color = 'orange';
            break;
        case 'yellow':
            $color = '#B8860B';
            break; // Darker yellow
        case 'red':
            $color = 'red';
            break;
        case 'green':
            $color = 'green';
            break;
        default:
            return '';
    }
    return "style=\"color: $color; font-weight: bold;\"";
}

// Handle AJAX requests (JSON responses OR HTML)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // GET EIR LIST (Main Table) - NOW BY STATUS
        if ($action === 'get_eir_list') {
            header('Content-Type: text/html; charset=utf-8'); // <-- Return HTML

            $status = $_POST['status'] ?? '';
            if (!in_array($status, ['Active', 'Pending', 'Finished'])) {
                throw new Exception("Invalid status provided.");
            }

            $sql = "
                SELECT
                    g.id, g.port, g.sl_no, g.selectivity, g.created_at, g.entry_no,
                    g.client_code, g.shipment, g.bl_no
                FROM
                    gatepass g
                WHERE
                    g.status = ?
                ORDER BY 
                    g.created_at DESC
            ";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $status);

            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }

            $res = $stmt->get_result();
            if ($res->num_rows === 0) {
                echo "<tr><td colspan='9' class='text-center'>No EIRs found with status: $status</td></tr>";
                exit;
            }

            $html_rows = '';
            while ($r = $res->fetch_assoc()) {
                $selectivityStyle = getSelectivityStyle($r['selectivity']);
                $dateFiled = htmlspecialchars(date('m/d/Y', strtotime($r['created_at'])), ENT_QUOTES, 'UTF-8');

                $html_rows .= "<tr>";
                $html_rows .= "<td data-label='Port'>" . htmlspecialchars($r['port'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                $html_rows .= "<td data-label='Client Code'>" . htmlspecialchars($r['client_code'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                $html_rows .= "<td data-label='Selectivity'><span $selectivityStyle>" . htmlspecialchars($r['selectivity'] ?? '', ENT_QUOTES, 'UTF-8') . "</span></td>";
                $html_rows .= "<td data-label='Date Filed'>$dateFiled</td>";
                $html_rows .= "<td data-label='Entry No.'>" . htmlspecialchars($r['entry_no'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                $html_rows .= "<td data-label='Item Description'>" . htmlspecialchars($r['shipment'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                $html_rows .= "<td data-label='BL No.'>" . htmlspecialchars($r['bl_no'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                $html_rows .= "<td data-label='Shipping Line'>" . htmlspecialchars($r['sl_no'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                $html_rows .= "<td data-label='Actions' class='text-center'>";
                $html_rows .= "<button class='btn btn-sm text-secondary view-eir-btn' data-id='" . htmlspecialchars($r['id'], ENT_QUOTES, 'UTF-8') . "' title='View Container Details'>";
                $html_rows .= "<i class='bi bi-box-seam-fill fs-5'></i>";
                $html_rows .= "</button>";
                $html_rows .= "</td>";
                $html_rows .= "</tr>";
            }
            echo $html_rows; // Return the HTML rows
            exit;
        }

        // --- All other actions return JSON ---
        header('Content-Type: application/json; charset=utf-8');

        // GET EIR CONTAINER DETAILS (Modal Table)
        if ($action === 'get_eir_containers') {
            $gatepass_id = intval($_POST['gatepass_id'] ?? 0);
            if ($gatepass_id <= 0) {
                throw new Exception("Invalid Gatepass ID.");
            }

            // --- MODIFIED SQL QUERY ---
            // Changed JOIN to LEFT JOIN to include all containers
            // Added c.id AS container_master_id to distinguish container PK
            // MODIFIED SUBQUERIES to use FIND_IN_SET and REPLACE
            $stmt = $conn->prepare("
                SELECT
                    c.id AS container_master_id, -- Need container PK
                    c.container_no,
                    b.id AS booking_id, -- Will be NULL if no booking
                    d.driver_name,      -- Will be NULL if no booking
                    d.pahinante_name,   -- Will be NULL if no booking
                    d.truck_plate,      -- Will be NULL if no booking
                    b.booking_date AS date_of_delivery, -- NULL if no booking
                    b.eir_fcl_status,   -- NULL if no booking
                    b.eir_mty_status,   -- NULL if no booking
                    
                    (SELECT b_return.booking_date 
                     FROM bookings b_return 
                     WHERE FIND_IN_SET(c.container_no, REPLACE(b_return.empty_container_no, ' ', '')) > 0
                     -- Only look for returns after the potential delivery date
                     AND (b.booking_date IS NULL OR b_return.booking_date >= b.booking_date)
                     ORDER BY b_return.booking_date ASC 
                     LIMIT 1
                    ) AS eir_empty_return_date,
                    
                    (SELECT b_return.empty_location 
                     FROM bookings b_return 
                     WHERE FIND_IN_SET(c.container_no, REPLACE(b_return.empty_container_no, ' ', '')) > 0
                     -- Only look for returns after the potential delivery date
                     AND (b.booking_date IS NULL OR b_return.booking_date >= b.booking_date)
                     ORDER BY b_return.booking_date ASC 
                     LIMIT 1
                    ) AS return_location
                    
                FROM
                    containers c -- Start with containers
                LEFT JOIN 
                    bookings b ON c.id = b.container_id -- Left join bookings
                LEFT JOIN 
                    drivers d ON b.driver_id = d.id -- Left join drivers (depends on booking)
                WHERE
                    c.gatepass_id = ? -- Filter containers by gatepass
                ORDER BY
                    c.container_no ASC
            ");
            // --- END OF MODIFIED SQL QUERY ---

            $stmt->bind_param("i", $gatepass_id);

            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }

            $res = $stmt->get_result();
            $rows = [];
            while ($r = $res->fetch_assoc()) {
                // --- MODIFIED LOGIC ---
                // Check if there was a booking associated
                if ($r['booking_id']) {
                    // Apply Trucking/Plate logic based on driver_name
                    if ($r['driver_name'] && strpos($r['driver_name'], 'OTHER TRUCKING') !== false) {
                        $r['trucking'] = $r['pahinante_name'] ?: 'N/A'; // Use pahinante if available
                        $r['plate_no'] = ''; // Blank
                    } else if ($r['driver_name']) {
                        $r['trucking'] = 'MUTIA TRUCKING SERVICES';
                        $r['plate_no'] = $r['truck_plate'] ?: 'N/A';
                    } else {
                        // Booking exists but driver info missing (shouldn't happen with FKs)
                        $r['trucking'] = 'Unknown';
                        $r['plate_no'] = 'Unknown';
                    }
                    // Keep existing booking details: date_of_delivery, statuses, return info
                    $r['eir_fcl_status'] = $r['eir_fcl_status'] ?: 'NOT'; // Default to NOT if NULL
                    $r['eir_mty_status'] = $r['eir_mty_status'] ?: 'NOT'; // Default to NOT if NULL
                } else {
                    // No booking found for this container
                    $r['trucking'] = ''; // Blank
                    $r['plate_no'] = ''; // Blank
                    $r['date_of_delivery'] = null; // Use null for dates
                    $r['eir_fcl_status'] = 'NOT'; // Default to NOT
                    $r['eir_mty_status'] = 'NOT'; // Default to NOT
                    // The subqueries for return date/location might still find something
                    // if the container was used as an *empty* return later, even without
                    // its own delivery booking record. This seems correct based on logic.
                }
                $rows[] = $r;
            }
            // --- END MODIFIED LOGIC ---

            echo json_encode(['success' => true, 'data' => $rows]);
            exit;
        }

        // UPDATE EIR STATUS (FCL/MTY) - REMAINS THE SAME
        if ($action === 'update_eir_status') {
            $booking_id = intval($_POST['booking_id'] ?? 0);
            $field = $_POST['field'] ?? ''; // 'fcl' or 'mty'
            $new_status = $_POST['new_status'] ?? ''; // 'OK' or 'NOT'

            // ADDED Check: Ensure booking_id exists before updating
            if ($booking_id <= 0) {
                throw new Exception("Cannot update status for an unbooked container.");
            }

            if (!in_array($field, ['fcl', 'mty']) || !in_array($new_status, ['OK', 'NOT'])) {
                throw new Exception("Invalid update parameters.");
            }

            $column_to_update = ($field === 'fcl') ? 'eir_fcl_status' : 'eir_mty_status';

            $stmt = $conn->prepare("UPDATE bookings SET $column_to_update = ? WHERE id = ?");
            $stmt->bind_param("si", $new_status, $booking_id);

            if (!$stmt->execute()) {
                throw new Exception("Update failed: " . $stmt->error);
            }

            if ($stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => "Status updated to $new_status"]);
            } else {
                // Return success=true even if no rows affected, as the status might already be correct
                // throw new Exception("Booking not found or status was already $new_status.");
                echo json_encode(['success' => true, 'message' => "Status is already $new_status"]);
            }
            exit;
        }

        // Unknown action
        throw new Exception("Unknown action.");

    } catch (Exception $e) {
        // Catch all errors and return JSON (or HTML for list)
        if ($action === 'get_eir_list') {
            header('Content-Type: text/html; charset=utf-8');
            echo "<tr><td colspan='9' class='text-center text-danger'>Error: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</td></tr>";
        } else {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}
?>

<?php $activePage = 'eir'; ?>
<?php include 'header.php'; ?>

<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0">EIR Management</h1>
                <p class="text-muted mb-0">Equipment Interchange Receipt Overview</p>
            </div>
        </div>

        <ul class="nav nav-tabs" id="eirTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-finished" data-bs-toggle="tab" data-bs-target="#tabFinished"
                    type="button">Finished</button>
            </li>

            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-active" data-bs-toggle="tab" data-bs-target="#tabActive"
                    type="button">Active</button>
            </li>

            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-pending" data-bs-toggle="tab" data-bs-target="#tabPending"
                    type="button">Pending</button>
            </li>
        </ul>

        <div class="tab-content pt-3" id="eirTabContent">

            <div class="tab-pane fade show active" id="tabFinished" role="tabpanel">
                <div class="card shadow-sm border-0">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="finishedTable" class="table table-hover table-bordered" style="width:100%">
                                <thead class="table-light">
                                    <tr>
                                        <th>Port</th>
                                        <th>Client Code</th>
                                        <th>Selectivity</th>
                                        <th>Date Filed</th>
                                        <th>Entry No.</th>
                                        <th>Item Description</th>
                                        <th>BL No.</th>
                                        <th>Shipping Line</th>
                                        <th class="text-center">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="tabPending" role="tabpanel">
                <div class="card shadow-sm border-0">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="pendingTable" class="table table-hover table-bordered" style="width:100%">
                                <thead class="table-light">
                                    <tr>
                                        <th>Port</th>
                                        <th>Client Code</th>
                                        <th>Selectivity</th>
                                        <th>Date Filed</th>
                                        <th>Entry No.</th>
                                        <th>Item Description</th>
                                        <th>BL No.</th>
                                        <th>Shipping Line</th>
                                        <th class="text-center">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="tabActive" role="tabpanel">
                <div class="card shadow-sm border-0">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="activeTable" class="table table-hover table-bordered" style="width:100%">
                                <thead class="table-light">
                                    <tr>
                                        <th>Port</th>
                                        <th>Client Code</th>
                                        <th>Selectivity</th>
                                        <th>Date Filed</th>
                                        <th>Entry No.</th>
                                        <th>Item Description</th>
                                        <th>BL No.</th>
                                        <th>Shipping Line</th>
                                        <th class="text-center">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</main>

<div class="modal fade" id="eirContainerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title">EIR Container Details - Gatepass ID: <span id="modalGatepassId"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info" role="alert">
                    <i class="bi bi-info-circle-fill me-2"></i>
                    Click on the <span class="badge text-bg-success">OK</span> or <span
                        class="badge text-bg-danger">NOT</span> badges in the FCL/MTY columns to toggle the status.
                    Status cannot be changed for unbooked containers.
                </div>
                <table class="table table-bordered table-sm" id="eirContainerTable" style="width:100%;">
                    <thead class="table-light">
                        <tr>
                            <th>Container</th>
                            <th>Trucking</th>
                            <th>Plate No.</th>
                            <th>Date Of Delivery</th>
                            <th>FCL</th>
                            <th>MTY</th>
                            <th>Date Of Empty Return</th>
                            <th>Return Location</th>
                        </tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

<style>
    #eirContainerModal {
        z-index: 1060 !important;
    }

    /* Responsive styles for simple table */
    @media (max-width: 767.98px) {
        .table-responsive>.table-bordered {
            border: 0;
        }

        .table-responsive>.table-bordered>thead {
            display: none;
        }

        .table-responsive>.table-bordered>tbody>tr {
            display: block;
            margin-bottom: 0.625rem;
            border: 1px solid #dee2e6;
            border-radius: 0.25rem;
        }

        .table-responsive>.table-bordered>tbody>tr>td {
            display: block;
            width: 100%;
            text-align: right;
            border: 0;
            border-bottom: 1px solid #dee2e6;
            padding-left: 50%;
            position: relative;
        }

        .table-responsive>.table-bordered>tbody>tr>td:last-child {
            border-bottom: 0;
        }

        .table-responsive>.table-bordered>tbody>tr>td[data-label]:before {
            content: attr(data-label);
            position: absolute;
            left: 0.5rem;
            width: 45%;
            padding-right: 0.5rem;
            text-align: left;
            font-weight: bold;
        }

        .table-responsive>.table-bordered>tbody>tr>td.text-center {
            text-align: right !important;
            /* Override center for mobile */
        }
    }
</style>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
    document.addEventListener('DOMContentLoaded', () => {

        // DELETED: dtFinished, dtPending, dtActive variables

        let eirContainerTable; // Modal table (still a DataTable)

        // --- Helper function to get style based on selectivity ---
        // (This is now only used in PHP but left here in case)
        function getSelectivityStyle(selectivity) {
            if (!selectivity) return '';
            const lowerSelectivity = selectivity.toLowerCase();
            let color = '';
            switch (lowerSelectivity) {
                case 'orange': color = 'orange'; break;
                case 'yellow': color = '#B8860B'; break; // Darker yellow
                case 'red': color = 'red'; break;
                case 'green': color = 'green'; break;
                default: return '';
            }
            return `style="color: ${color}; font-weight: bold;"`;
        }

        // --- Helper to escape HTML ---
        function escapeHtml(str) {
            if (!str) return '';
            const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#x27;' };
            return String(str).replace(/[&<>"']/g, m => map[m]);
        }

        // --- NEW: Function to load table HTML ---
        function loadTableHTML(status, tableBodySelector) {
            const tableBody = $(tableBodySelector);
            if (!tableBody.length) {
                console.error("Table body selector not found:", tableBodySelector);
                return;
            }

            // Show loading state
            tableBody.html("<tr><td colspan='9' class='text-center'><div class='spinner-border spinner-border-sm' role='status'><span class='visually-hidden'>Loading...</span></div></td></tr>");

            fetch('eir.php', {
                method: 'POST',
                body: new URLSearchParams({
                    action: 'get_eir_list',
                    status: status
                })
            })
                .then(response => {
                    if (!response.ok) {
                        // Try to get error message from response body if possible
                        return response.text().then(text => {
                            throw new Error(`Network response error: ${response.statusText}. Server message: ${text}`);
                        });
                    }
                    return response.text(); // We are expecting HTML
                })
                .then(html => {
                    tableBody.html(html); // Inject the HTML rows
                })
                .catch(error => {
                    console.error('Error loading table HTML:', error);
                    // Display a more informative error if available
                    const errorMessage = error.message.includes("Server message:")
                        ? error.message.split("Server message:")[1].trim()
                        : error.message;
                    tableBody.html(`<tr><td colspan='9' class='text-center text-danger'>Error loading data: ${escapeHtml(errorMessage)}</td></tr>`);
                });
        }

        // --- DELETED: initEirTable function ---

        // --- Main Table "View" Button Click (delegated) ---
        // This listener is now on the whole tab-content
        // FIX: Changed selector from '#eirTabs .tab-content' to '#eirTabContent'
        $('#eirTabContent').on('click', '.view-eir-btn', function () {
            const gatepass_id = $(this).data('id');
            openContainerModal(gatepass_id);
        });

        // --- Open and Populate Modal ---
        const containerModal = new bootstrap.Modal(document.getElementById('eirContainerModal'));

        function openContainerModal(gatepass_id) {
            $('#modalGatepassId').text(gatepass_id);

            if ($.fn.DataTable.isDataTable('#eirContainerTable')) {
                eirContainerTable.destroy();
                $('#eirContainerTable tbody').empty();
            }

            eirContainerTable = $('#eirContainerTable').DataTable({
                processing: true,
                serverSide: false, // Data loaded client-side via AJAX
                ajax: {
                    url: 'eir.php',
                    type: 'POST',
                    data: {
                        action: 'get_eir_containers',
                        gatepass_id: gatepass_id
                    },
                    dataSrc: 'data' // Expecting { success: true, data: [...] }
                },
                columns: [
                    { data: 'container_no', render: escapeHtml },
                    { data: 'trucking', render: escapeHtml },
                    { data: 'plate_no', render: escapeHtml },
                    { data: 'date_of_delivery', render: (data) => data ? new Date(data + 'T00:00:00').toLocaleDateString('en-US') : '' }, // MODIFIED for US date
                    {
                        data: 'eir_fcl_status',
                        className: 'toggle-status',
                        render: (data, type, row) => {
                            const status = data || 'NOT';
                            const bg = status === 'OK' ? 'text-bg-success' : 'text-bg-danger';
                            // Add disabled state if no booking_id
                            const clickable = row.booking_id ? 'style="cursor: pointer;"' : 'style="cursor: not-allowed; opacity: 0.6;"';
                            return `<span class="badge ${bg} w-100 p-2" 
                                      data-booking-id="${row.booking_id || ''}" 
                                      data-field="fcl" 
                                      data-status="${status}" 
                                      ${clickable}>
                                    ${status}
                                </span>`;
                        }
                    },
                    {
                        data: 'eir_mty_status',
                        className: 'toggle-status',
                        render: (data, type, row) => {
                            const status = data || 'NOT';
                            const bg = status === 'OK' ? 'text-bg-success' : 'text-bg-danger';
                            // Add disabled state if no booking_id
                            const clickable = row.booking_id ? 'style="cursor: pointer;"' : 'style="cursor: not-allowed; opacity: 0.6;"';
                            return `<span class="badge ${bg} w-100 p-2" 
                                      data-booking-id="${row.booking_id || ''}" 
                                      data-field="mty" 
                                      data-status="${status}" 
                                      ${clickable}>
                                    ${status}
                                </span>`;
                        }
                    },
                    { data: 'eir_empty_return_date', render: (data) => data ? new Date(data + 'T00:00:00').toLocaleDateString('en-US') : '' }, // MODIFIED for US date
                    { data: 'return_location', render: escapeHtml }
                ],
                paging: false,
                searching: false,
                info: false,
                responsive: true,
                language: {
                    emptyTable: "No containers found for this gatepass." // Changed message slightly
                }
            });

            containerModal.show();
        }

        // --- Modal Click Listener (Toggle Status) ---
        $('#eirContainerTable tbody').on('click', '.toggle-status span', function () {
            const span = $(this);
            const booking_id = span.data('booking-id');

            // --- ADDED CHECK: Don't allow click if no booking_id ---
            if (!booking_id) {
                Swal.fire('Info', 'Status cannot be changed for unbooked containers.', 'info');
                return;
            }

            const field = span.data('field');
            const current_status = span.data('status');
            const new_status = (current_status === 'OK') ? 'NOT' : 'OK';

            // Optimistic update (change UI first)
            const new_bg = new_status === 'OK' ? 'text-bg-success' : 'text-bg-danger';
            span.removeClass('text-bg-success text-bg-danger').addClass(new_bg).text(new_status).data('status', new_status);

            // Send AJAX request to server
            fetch('eir.php', {
                method: 'POST',
                body: new URLSearchParams({
                    action: 'update_eir_status',
                    booking_id: booking_id,
                    field: field,
                    new_status: new_status
                })
            })
                .then(r => r.json())
                .then(res => {
                    if (!res.success) {
                        // Revert on failure
                        const old_bg = current_status === 'OK' ? 'text-bg-success' : 'text-bg-danger';
                        span.removeClass('text-bg-success text-bg-danger').addClass(old_bg).text(current_status).data('status', current_status);
                        Swal.fire('Error', res.message || 'Failed to update status.', 'error');
                    }
                    // On success, do nothing - the optimistic update is already correct.
                })
                .catch(err => {
                    // Revert on failure
                    const old_bg = current_status === 'OK' ? 'text-bg-success' : 'text-bg-danger';
                    span.removeClass('text-bg-success text-bg-danger').addClass(old_bg).text(current_status).data('status', current_status);
                    Swal.fire('Error', 'Request failed: ' + err.message, 'error');
                });
        });

        // --- Initial Load ---
        // Load the 'Finished' table by default
        loadTableHTML('Finished', '#finishedTable tbody');

        // --- FIX for Tab Click Listener ---
        // This is now much simpler.
        $('#eirTabs button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
            let status = $(e.target).attr('id').replace('tab-', ''); // e.g., pending
            // FIX: Corrected typo e.target to e.target
            const tableBodySelector = $(e.target).attr('data-bs-target') + ' tbody'; // e.g., #tabPending tbody

            // --- FIX: Capitalize first letter ---
            const capitalizedStatus = status.charAt(0).toUpperCase() + status.slice(1);

            loadTableHTML(capitalizedStatus, tableBodySelector);
        });

    });
</script>

<?php include 'footer.php'; ?>