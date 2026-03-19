<?php
// booking.php
require_once '../includes/db_connect.php';

// --- NEW HELPER FUNCTION ---
// This function checks all containers for a gatepass and updates its status
function _checkAndUpdateGatepassStatus($conn, $gatepass_id)
{
    if (empty($gatepass_id) || $gatepass_id <= 0) {
        return; // Do nothing if gatepass_id is invalid
    }

    // Use a separate transaction for this helper to avoid conflicts
    $conn->begin_transaction();
    try {
        // Count how many containers for this gatepass are NOT 'Done'
        $stmt_check = $conn->prepare("SELECT COUNT(id) as pending_count FROM containers WHERE gatepass_id = ? AND status != 'Done'");
        if (!$stmt_check)
            throw new Exception("Prepare failed (_check GP status count): " . $conn->error);
        $stmt_check->bind_param("i", $gatepass_id);
        if (!$stmt_check->execute())
            throw new Exception("Execute failed (_check GP status count): " . $stmt_check->error);
        $result = $stmt_check->get_result()->fetch_assoc();
        $pending_count = $result['pending_count'] ?? 0;

        // --- UPDATED LOGIC: Use 'Active' instead of 'Pending' ---
        $new_status = ($pending_count == 0) ? 'Finished' : 'Active';

        // Update the gatepass
        $stmt_update = $conn->prepare("UPDATE gatepass SET status = ? WHERE id = ?");
        if (!$stmt_update)
            throw new Exception("Prepare failed (_check GP status update): " . $conn->error);
        $stmt_update->bind_param("si", $new_status, $gatepass_id);
        if (!$stmt_update->execute())
            throw new Exception("Execute failed (_check GP status update): " . $stmt_update->error);

        $conn->commit();
    } catch (Exception $e) {
        $conn->rollback();
        // Log this error instead of throwing, as it might happen after main commit
        error_log("Error in _checkAndUpdateGatepassStatus for gatepass_id $gatepass_id: " . $e->getMessage());
    }
}
// --- END NEW HELPER FUNCTION ---


// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // --- START OF FIX: Error Handling ---
    header('Content-Type: application/json; charset=utf-8');

    // This will catch any fatal errors or exceptions
    set_exception_handler(function ($e) {
        // Ensure JSON output even for fatal errors before headers are sent
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8', true, 500); // Internal Server Error
        }
        echo json_encode([
            'success' => false,
            'message' => 'PHP Exception: ' . $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]);
        exit;
    });

    // Wrap all database logic in a try...catch block
    try {
        // --- END OF FIX ---

        $action = $_POST['action'] ?? '';

        // --- UPDATED: GET BOOKINGS (by date OR search) ---
        if ($action === 'get_bookings') {
            $booking_date = $_POST['date'] ?? null; // Can be null now
            $search_term = trim($_POST['search'] ?? '');
            $params = [];
            $types = '';

            $sql = "
                 SELECT
                     b.id, b.booking_date, b.location, g.shipment, d.driver_name, c.container_no,
                     b.empty_location, b.empty_container_no, b.booking_time
                 FROM bookings b
                 LEFT JOIN gatepass g ON b.gatepass_id = g.id
                 LEFT JOIN drivers d ON b.driver_id = d.id
                 LEFT JOIN containers c ON b.container_id = c.id
             ";

            // --- SEARCH LOGIC ---
            if (!empty($search_term)) {
                $sql .= " WHERE (
                     g.shipment LIKE ? OR 
                     c.container_no LIKE ? OR 
                     d.driver_name LIKE ? OR 
                     d.pahinante_name LIKE ? OR 
                     b.location LIKE ? OR 
                     b.empty_location LIKE ? OR 
                     b.empty_container_no LIKE ? OR
                     b.po_no LIKE ? 
                 )";
                $search_like = "%" . $search_term . "%";
                // Add 8 parameters for the 8 LIKE clauses
                $params = array_fill(0, 8, $search_like);
                $types = str_repeat('s', 8);
                $sql .= " ORDER BY b.booking_date DESC, b.id DESC LIMIT 100"; // Add ORDER and LIMIT for broad search
            }
            // --- DATE FILTER LOGIC ---
            else if (!empty($booking_date)) {
                $sql .= " WHERE b.booking_date = ?";
                $params[] = $booking_date;
                $types = 's';
                $sql .= " ORDER BY b.id DESC"; // Order by ID for specific date
            }
            // --- DEFAULT (Should not happen with current JS, but safety) ---
            else {
                // If neither date nor search, load today's date by default
                $today = date('Y-m-d');
                $sql .= " WHERE b.booking_date = ?";
                $params[] = $today;
                $types = 's';
                $sql .= " ORDER BY b.id DESC";
            }

            $stmt = $conn->prepare($sql);
            if (!$stmt)
                throw new Exception("Prepare failed (get_bookings): " . $conn->error);

            // Dynamically bind parameters if any exist
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }

            if (!$stmt->execute())
                throw new Exception("Execute failed (get_bookings): " . $stmt->error);

            $res = $stmt->get_result();
            $rows = [];
            while ($r = $res->fetch_assoc())
                $rows[] = $r;

            echo json_encode(['success' => true, 'bookings' => $rows]);
            exit;
        }

        // GET AVAILABLE GATEPASSES (for dropdown)
        if ($action === 'get_available_gatepasses') {
            $sql = "SELECT id, shipment, entry_no FROM gatepass
                     WHERE status = 'Active' OR status = 'Pending'
                     ORDER BY shipment ASC"; // Allow booking for 'Pending' gatepasses too
            $res = $conn->query($sql);
            if (!$res)
                throw new Exception("Error fetching gatepasses: " . $conn->error);
            $rows = [];
            while ($r = $res->fetch_assoc())
                $rows[] = $r;
            echo json_encode(['success' => true, 'gatepasses' => $rows]);
            exit;
        }

        // GET AVAILABLE CONTAINERS FOR A GATEPASS
        if ($action === 'get_available_containers') {
            $gatepass_id = intval($_POST['gatepass_id'] ?? 0);

            $stmt = $conn->prepare("
                 SELECT id, container_no, reference, priority
                 FROM containers
                 WHERE gatepass_id = ? AND status = 'Pending'
                 ORDER BY priority ASC, container_no ASC
             ");
            if (!$stmt)
                throw new Exception("Prepare failed (get_available_containers): " . $conn->error);
            $stmt->bind_param("i", $gatepass_id);
            if (!$stmt->execute())
                throw new Exception("Execute failed (get_available_containers): " . $stmt->error);
            $res = $stmt->get_result();
            $rows = [];
            while ($r = $res->fetch_assoc())
                $rows[] = $r;
            echo json_encode(['success' => true, 'containers' => $rows]);
            exit;
        }

        // GET AVAILABLE DRIVERS (for dropdown)
        if ($action === 'get_available_drivers') {
            $sql = "SELECT id, driver_name, pahinante_name, truck_plate FROM drivers
                     WHERE status = 'Active'
                     ORDER BY driver_name ASC";
            $res = $conn->query($sql);
            if (!$res)
                throw new Exception("Error fetching drivers: " . $conn->error);
            $rows = [];
            while ($r = $res->fetch_assoc())
                $rows[] = $r;
            echo json_encode(['success' => true, 'drivers' => $rows]);
            exit;
        }

        // GET DRIVERS FOR EDIT MODAL (Available + Currently Assigned)
        if ($action === 'get_drivers_for_edit') {
            $booking_id = intval($_POST['booking_id'] ?? 0);
            if ($booking_id <= 0) {
                throw new Exception("Invalid booking ID for get_drivers_for_edit");
            }

            $stmt = $conn->prepare("
                 (
                     SELECT id, driver_name, pahinante_name, truck_plate FROM drivers
                     WHERE status = 'Active'
                 )
                 UNION
                 (
                     SELECT d.id, d.driver_name, d.pahinante_name, d.truck_plate
                     FROM drivers d
                     JOIN bookings b ON d.id = b.driver_id
                     WHERE b.id = ?
                 )
                 ORDER BY driver_name ASC
             ");
            if (!$stmt)
                throw new Exception("Prepare failed (get_drivers_for_edit): " . $conn->error);
            $stmt->bind_param("i", $booking_id);
            if (!$stmt->execute())
                throw new Exception("Execute failed (get_drivers_for_edit): " . $stmt->error);
            $res = $stmt->get_result();
            $rows = [];
            while ($r = $res->fetch_assoc())
                $rows[] = $r;
            echo json_encode(['success' => true, 'drivers' => $rows]);
            exit;
        }

        // --- UPDATED: ADD BOOKING ---
        if ($action === 'add_booking') {
            $gatepass_id = intval($_POST['gatepass_id'] ?? 0);
            $driver_id = intval($_POST['driver_id'] ?? 0);
            $container_id = intval($_POST['container_id'] ?? 0);
            $booking_date = trim($_POST['booking_date'] ?? '');
            $status = 'Pending'; // Status of the booking itself

            $location = trim($_POST['location'] ?? '');
            $booking_time = trim($_POST['booking_time'] ?? '');
            $empty_container_no = trim($_POST['empty_container_no'] ?? '');
            $empty_location = trim($_POST['empty_location'] ?? '');
            $po_no = trim($_POST['po_no'] ?? '');


            if ($gatepass_id <= 0 || $driver_id <= 0 || $container_id <= 0 || empty($booking_date)) {
                echo json_encode(['success' => false, 'message' => 'Description, Container, Driver, and Date are required.']);
                exit;
            }

            // --- ADDED CHECK for 'booking_date' ---
            // Re-validate booking_date from the date picker
            $add_booking_date_picker = trim($_POST['add_booking_date_picker'] ?? '');
            if ($booking_date !== $add_booking_date_picker) {
                // This is a safety check. The main date comes from the hidden input.
                // If you want the picker to *override* the smart-paste, use $add_booking_date_picker instead.
                // For now, we'll just log if they're different, but use the hidden $booking_date
                error_log("Booking date mismatch: hidden input '$booking_date' vs picker '$add_booking_date_picker'");
                // If the picker should *always* be the source of truth, uncomment the next line:
                // $booking_date = $add_booking_date_picker;
            }
            // --- END ADDED CHECK ---


            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare("INSERT INTO bookings (gatepass_id, driver_id, container_id, booking_date, location, booking_time, empty_container_no, empty_location, po_no, status, created_at) VALUES ( ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                if (!$stmt)
                    throw new Exception("Prepare failed (add_booking insert): " . $conn->error);
                $stmt->bind_param("iiisssssss", $gatepass_id, $driver_id, $container_id, $booking_date, $location, $booking_time, $empty_container_no, $empty_location, $po_no, $status);
                if (!$stmt->execute())
                    throw new Exception("Execute failed (add_booking insert): " . $stmt->error);

                // Set the container status to 'Done'
                $stmt_container = $conn->prepare("UPDATE containers SET status = 'Done' WHERE id = ?");
                if (!$stmt_container)
                    throw new Exception("Prepare failed (add_booking update container): " . $conn->error);
                $stmt_container->bind_param("i", $container_id);
                if (!$stmt_container->execute())
                    throw new Exception("Execute failed (add_booking update container): " . $stmt_container->error);

                $conn->commit();

                // Check and update the gatepass status AFTER committing
                _checkAndUpdateGatepassStatus($conn, $gatepass_id);

                echo json_encode(['success' => true, 'message' => 'Booking added! Container status set to Done.']);

            } catch (Exception $e) {
                $conn->rollback();
                // Re-throw the exception to be caught by the main handler
                throw new Exception("DB Add Booking Error: " . $e->getMessage());
            }
            exit;
        }

        // GET SINGLE BOOKING (for edit modal)
        if ($action === 'get_booking') {
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0)
                throw new Exception("Invalid ID for get_booking.");

            $stmt = $conn->prepare("SELECT * FROM bookings WHERE id = ?");
            if (!$stmt)
                throw new Exception("Prepare failed (get_booking): " . $conn->error);
            $stmt->bind_param("i", $id);
            if (!$stmt->execute())
                throw new Exception("Execute failed (get_booking): " . $stmt->error);
            $result = $stmt->get_result()->fetch_assoc();

            // Also get container reference and number
            if ($result && isset($result['container_id']) && $result['container_id'] > 0) { // Check if container_id exists and is valid
                $stmt_container = $conn->prepare("SELECT reference, container_no FROM containers WHERE id = ?");
                if (!$stmt_container)
                    throw new Exception("Prepare failed (get_booking get ref): " . $conn->error);
                $stmt_container->bind_param("i", $result['container_id']);
                if (!$stmt_container->execute())
                    throw new Exception("Execute failed (get_booking get ref): " . $stmt_container->error);
                $container_res = $stmt_container->get_result()->fetch_assoc();
                $result['reference_no'] = $container_res['reference'] ?? '';
                $result['container_no'] = $container_res['container_no'] ?? '';
            } else if ($result) {
                $result['reference_no'] = ''; // Ensure reference_no is set even if container_id is missing/invalid
                $result['container_no'] = '';
            }

            if ($result) {
                echo json_encode(['success' => true, 'booking' => $result]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Booking not found']);
            }
            exit;
        }

        // --- UPDATED: UPDATE BOOKING ---
        if ($action === 'update_booking') {
            $id = intval($_POST['booking_id'] ?? 0);
            $new_gatepass_id = intval($_POST['gatepass_id'] ?? 0);
            $new_driver_id = intval($_POST['driver_id'] ?? 0);
            $new_container_id = intval($_POST['container_id'] ?? 0);
            $new_status = trim($_POST['status'] ?? '');

            $new_location = trim($_POST['location'] ?? '');
            $new_booking_time = trim($_POST['booking_time'] ?? '');
            $new_empty_container_no = trim($_POST['empty_container_no'] ?? '');
            $new_empty_location = trim($_POST['empty_location'] ?? '');
            $new_po_no = trim($_POST['po_no'] ?? '');


            if ($id <= 0 || $new_gatepass_id <= 0 || $new_driver_id <= 0 || $new_container_id <= 0 || empty($new_status)) {
                echo json_encode(['success' => false, 'message' => 'All fields are required.']);
                exit;
            }

            $conn->begin_transaction();
            try {
                // 1. Get old booking data BEFORE updating
                $stmt_old = $conn->prepare("SELECT container_id, gatepass_id, status as old_booking_status FROM bookings WHERE id = ?");
                if (!$stmt_old)
                    throw new Exception("Prepare failed (update_booking get old): " . $conn->error);
                $stmt_old->bind_param("i", $id);
                if (!$stmt_old->execute())
                    throw new Exception("Execute failed (update_booking get old): " . $stmt_old->error);
                $old_data = $stmt_old->get_result()->fetch_assoc();
                if (!$old_data) {
                    $conn->rollback(); // Ensure rollback if booking not found
                    throw new Exception("Booking to update not found.");
                }
                $old_container_id = $old_data['container_id'] ?? 0;
                $old_gatepass_id = $old_data['gatepass_id'] ?? 0;
                $old_booking_status = $old_data['old_booking_status'] ?? '';


                // 2. Update the booking
                $stmt = $conn->prepare("UPDATE bookings SET
                     gatepass_id = ?, driver_id = ?, container_id = ?, status = ?, location = ?,
                     booking_time = ?, empty_container_no = ?, empty_location = ?, po_no = ?,
                     updated_at = NOW()
                     WHERE id = ?");
                if (!$stmt)
                    throw new Exception("Prepare failed (update_booking update): " . $conn->error);
                $stmt->bind_param("iiissssssi", $new_gatepass_id, $new_driver_id, $new_container_id, $new_status, $new_location, $new_booking_time, $new_empty_container_no, $new_empty_location, $new_po_no, $id);
                if (!$stmt->execute())
                    throw new Exception("Execute failed (update_booking update): " . $stmt->error);

                $affected_rows = $stmt->affected_rows;

                // Check if container was physically changed OR if booking status changed regarding cancellation
                $container_changed = ($old_container_id != $new_container_id);
                $status_changed_to_cancel = ($old_booking_status != 'Cancelled' && $new_status == 'Cancelled');
                $status_changed_from_cancel = ($old_booking_status == 'Cancelled' && $new_status != 'Cancelled');

                if ($container_changed) {
                    // Revert old container to 'Pending'
                    if ($old_container_id > 0) {
                        $stmt_revert = $conn->prepare("UPDATE containers SET status = 'Pending' WHERE id = ?");
                        if (!$stmt_revert)
                            throw new Exception("Prepare failed (update_booking revert old container): " . $conn->error);
                        $stmt_revert->bind_param("i", $old_container_id);
                        if (!$stmt_revert->execute())
                            throw new Exception("Execute failed (update_booking revert old container): " . $stmt_revert->error);
                    }
                    // Set new container status based on NEW booking status
                    $new_container_status = ($new_status == 'Cancelled') ? 'Pending' : 'Done';
                    if ($new_container_id > 0) { // Make sure new container ID is valid before updating
                        $stmt_set = $conn->prepare("UPDATE containers SET status = ? WHERE id = ?");
                        if (!$stmt_set)
                            throw new Exception("Prepare failed (update_booking set new container): " . $conn->error);
                        $stmt_set->bind_param("si", $new_container_status, $new_container_id);
                        if (!$stmt_set->execute())
                            throw new Exception("Execute failed (update_booking set new container): " . $stmt_set->error);
                    }

                } else { // Container ID did NOT change, check only booking status change
                    if ($status_changed_to_cancel && $old_container_id > 0) {
                        // Revert current container to 'Pending'
                        $stmt_revert = $conn->prepare("UPDATE containers SET status = 'Pending' WHERE id = ?");
                        if (!$stmt_revert)
                            throw new Exception("Prepare failed (update_booking revert on cancel): " . $conn->error);
                        $stmt_revert->bind_param("i", $old_container_id); // Use old_container_id as it's the same
                        if (!$stmt_revert->execute())
                            throw new Exception("Execute failed (update_booking revert on cancel): " . $stmt_revert->error);
                    } else if ($status_changed_from_cancel && $old_container_id > 0) {
                        // Set current container back to 'Done'
                        $stmt_set = $conn->prepare("UPDATE containers SET status = 'Done' WHERE id = ?");
                        if (!$stmt_set)
                            throw new Exception("Prepare failed (update_booking set on un-cancel): " . $conn->error);
                        $stmt_set->bind_param("i", $old_container_id); // Use old_container_id as it's the same
                        if (!$stmt_set->execute())
                            throw new Exception("Execute failed (update_booking set on un-cancel): " . $stmt_set->error);
                    }
                }

                $conn->commit();

                // 4. Update gatepass statuses AFTER commit
                if ($new_gatepass_id > 0) { // Check if new gatepass ID is valid
                    _checkAndUpdateGatepassStatus($conn, $new_gatepass_id);
                }
                // Also update the old gatepass status if it was changed
                if ($old_gatepass_id != $new_gatepass_id && $old_gatepass_id > 0) {
                    _checkAndUpdateGatepassStatus($conn, $old_gatepass_id);
                }

                if ($affected_rows > 0 || $container_changed || $status_changed_to_cancel || $status_changed_from_cancel) {
                    echo json_encode(['success' => true, 'message' => 'Booking updated successfully!']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'No changes detected.']);
                }


            } catch (Exception $e) {
                $conn->rollback();
                // Re-throw the exception to be caught by the main handler
                throw new Exception("DB Update Booking Error: " . $e->getMessage());
            }
            exit;
        }


        // --- UPDATED: DELETE BOOKING ---
        if ($action === 'delete_booking') {
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid ID']);
                exit;
            }

            $conn->begin_transaction();
            try {
                // 1. Get booking data BEFORE deleting
                $stmt_old = $conn->prepare("SELECT container_id, gatepass_id FROM bookings WHERE id = ?");
                if (!$stmt_old)
                    throw new Exception("Prepare failed (delete_booking get old): " . $conn->error);
                $stmt_old->bind_param("i", $id);
                if (!$stmt_old->execute())
                    throw new Exception("Execute failed (delete_booking get old): " . $stmt_old->error);
                $old_data = $stmt_old->get_result()->fetch_assoc();

                if (!$old_data) { // Check if booking exists before trying to delete
                    $conn->rollback(); // Rollback potential transaction start
                    echo json_encode(['success' => false, 'message' => 'Booking not found']);
                    exit;
                }

                $old_container_id = $old_data['container_id'] ?? 0;
                $old_gatepass_id = $old_data['gatepass_id'] ?? 0;

                // 2. Delete the booking
                $stmt = $conn->prepare("DELETE FROM bookings WHERE id = ?");
                if (!$stmt)
                    throw new Exception("Prepare failed (delete_booking delete): " . $conn->error);
                $stmt->bind_param("i", $id);
                if (!$stmt->execute())
                    throw new Exception("Execute failed (delete_booking delete): " . $stmt->error);

                $affected_rows = $stmt->affected_rows;

                // Only revert container if delete was successful
                if ($affected_rows > 0) {
                    // 3. Revert container to 'Pending'
                    if ($old_container_id > 0) {
                        $stmt_revert = $conn->prepare("UPDATE containers SET status = 'Pending' WHERE id = ?");
                        if (!$stmt_revert)
                            throw new Exception("Prepare failed (delete_booking revert container): " . $conn->error);
                        $stmt_revert->bind_param("i", $old_container_id);
                        if (!$stmt_revert->execute())
                            throw new Exception("Execute failed (delete_booking revert container): " . $stmt_revert->error);
                    }
                }

                $conn->commit();

                // 4. Update gatepass status AFTER commit (only if delete was successful)
                if ($affected_rows > 0 && $old_gatepass_id > 0) { // Check if gatepass ID is valid
                    _checkAndUpdateGatepassStatus($conn, $old_gatepass_id);
                    echo json_encode(['success' => true, 'message' => 'Booking deleted successfully.']);
                } else if ($affected_rows > 0) {
                    echo json_encode(['success' => true, 'message' => 'Booking deleted, but associated gatepass ID was invalid.']);
                } else {
                    // This case should technically be caught earlier, but added for safety
                    echo json_encode(['success' => false, 'message' => 'Booking could not be deleted or was already gone.']);
                }

            } catch (Exception $e) {
                $conn->rollback();
                // Re-throw the exception to be caught by the main handler
                throw new Exception("DB Delete Booking Error: " . $e->getMessage());
            }
            exit;
        }


        echo json_encode(['success' => false, 'message' => 'Unknown action']);
        exit;

        // --- START OF FIX: Catch Block ---
    } catch (Exception $e) {
        // This will catch any exceptions thrown manually or by PHP
        if (!headers_sent()) { // Check if headers already sent by PHP error reporting
            header('Content-Type: application/json; charset=utf-8', true, 500); // Set 500 status on exception
        }
        echo json_encode([
            'success' => false,
            'message' => 'Caught Exception: ' . $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]);
        exit;
    }
    // --- END OF FIX ---
}
?>

<?php $activePage = 'booking'; ?>
<?php include 'header.php'; ?>

<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">

        <!-- START: MODIFIED LAYOUT -->

        <!-- Page Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0">Bookings</h1>
                <p class="text-muted mb-0">Bookings for <strong id="selectedDateText">Today</strong></p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addBookingModal">
                    <i class="bi bi-plus-lg me-2"></i>
                    Add Booking
                </button>
            </div>
        </div>

        <!-- NEW: Date Picker Card (from reports.php) -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <!-- MODIFIED: Changed col size -->
                    <div class="col-md-4">
                        <label for="bookingDate" class="form-label">Select Booking Date</label>
                        <!-- CHANGED ID from 'bookingCalendar' to 'bookingDate' -->
                        <input type="text" id="bookingDate" class="form-control flatpickr-input"
                            placeholder="Select date...">
                    </div>
                    <!-- NEW: Search Input Column -->
                    <div class="col-md-5">
                        <label for="bookingSearchInput" class="form-label">Search Bookings</label>
                        <input type="text" id="bookingSearchInput" class="form-control" placeholder="Search table...">
                    </div>
                    <!-- MODIFIED: Adjusted remaining col size -->
                    <div class="col-md-3">
                    </div>
                </div>
            </div>
        </div>

        <!-- DELETED: The entire 2-column <div class="row"> and the left <div class="col-lg-4 ..."> for the inline calendar are gone. -->

        <!-- Main Bookings Table Card (was previously in the right column) -->
        <div class="card shadow border-0 rounded-4">
            <div class="card-body">
                <table id="bookingsTable" class="table table-hover align-middle dt-responsive nowrap"
                    style="width:100%">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Shipment</th>
                            <th>Container</th>
                            <th>Driver</th>
                            <th>Location</th>
                            <th>Empty</th>
                            <th>Empty Container</th>
                            <th>Time</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- END: MODIFIED LAYOUT -->

    </div>
</main>
<div class="modal fade" id="addBookingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4">
            <form id="addBookingForm">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Add New Booking</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">

                    <div class="mb-3">
                        <label for="smartPasteArea" class="form-label">Smart Paste</label>
                        <textarea class="form-control" id="smartPasteArea" rows="8"
                            placeholder="Loading available data..." disabled></textarea>
                    </div>
                    <hr>

                    <!-- This hidden input is still populated by the calendar's 'onChange' event -->
                    <input type="hidden" name="booking_date" id="addBookingDate">

                    <!-- NEW: This input field corresponds to the date picker in the modal, in case smart-paste date is wrong -->
                    <!-- We'll give it a 'name' so it submits, and can be checked against the hidden field -->
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Booking Date (from Calendar) *</label>
                            <input type="text" class="form-control" name="add_booking_date_picker"
                                id="addBookingDatePicker" readonly>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Description (from Gatepass) *</label>
                            <select class="form-select" name="gatepass_id" id="addGatepassId" required>
                                <option value="">Loading available gatepasses...</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Container Number *</label>
                            <select class="form-select" name="container_id" id="addContainerId" required disabled>
                                <option value="">-- Select Description First --</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Reference Number *</label>
                            <input type="text" class="form-control" name="reference_no" id="addReferenceNo" readonly
                                placeholder="Auto-filled from container">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Location *</label>
                            <input type="text" class="form-control" name="location" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Driver / Pahenante *</label>
                            <select class="form-select" name="driver_id" id="addDriverId" required>
                                <option value="">Loading available drivers...</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Time *</label>
                            <input type="time" class="form-control" name="booking_time" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Empty Container</label>
                            <input type="text" class="form-control" name="empty_container_no">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Empty Location</label>
                            <input type="text" class="form-control" name="empty_location">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">PO# *</label>
                            <input type="text" class="form-control" name="po_no" required>
                        </div>

                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Booking</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editBookingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4">
            <form id="editBookingForm">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title">Edit Booking</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="booking_id" id="editBookingId">
                    <input type="hidden" id="editContainerNoHidden">

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Description (from Gatepass) *</label>
                            <select class="form-select" name="gatepass_id" id="editGatepassId" required>
                                <option value="">Loading...</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Container Number *</label>
                            <select class="form-select" name="container_id" id="editContainerId" required>
                                <option value="">-- Select Description First --</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Reference Number *</label>
                            <input type="text" class="form-control" name="reference_no" id="editReferenceNo" readonly>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Location *</label>
                            <input type="text" class="form-control" name="location" id="editLocation" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Driver / Pahenante *</label>
                            <select class="form-select" name="driver_id" id="editDriverId" required>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Time *</label>
                            <input type="time" class="form-control" name="booking_time" id="editBookingTime" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Empty Container</label>
                            <input type="text" class="form-control" name="empty_container_no" id="editEmptyContainerNo">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Empty Location</label>
                            <input type="text" class="form-control" name="empty_location" id="editEmptyLocation">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">PO# *</label>
                            <input type="text" class="form-control" name="po_no" id="editPoNo" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status *</label>
                            <select class="form-select" name="status" id="editStatus" required>
                                <option value="Pending">Pending</option>
                                <option value="In Progress">In Progress</option>
                                <option value="Completed">Completed</option>
                                <option value="Cancelled">Cancelled</option>
                            </select>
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

<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1100">
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>


<script>
    document.addEventListener('DOMContentLoaded', () => {

        let bookingsTable;
        let currentDate = new Date().toISOString().split('T')[0];
        let availableDrivers = [];
        let availableGatepasses = [];

        let addModalContainers = [];
        let editModalContainers = [];

        let pendingContainerToSelect = "";

        // --- MODIFIED: Flatpickr initialization ---
        const fp = flatpickr("#bookingDate", { // Changed ID from #bookingCalendar
            // inline: true, // REMOVED
            dateFormat: "Y-m-d", // Added for consistency
            defaultDate: "today",
            onChange: function (selectedDates, dateStr, instance) {
                currentDate = dateStr;
                // Clear search input when date changes
                $('#bookingSearchInput').val('');
                // Update header text for date
                document.getElementById('selectedDateText').textContent = instance.formatDate(selectedDates[0], "F j, Y");
                // Load bookings for the selected date (null search term)
                loadBookings(currentDate, null);

                // Also update the 'Add Booking' modal's date field
                document.getElementById('addBookingDate').value = dateStr; // The hidden input
                document.getElementById('addBookingDatePicker').value = dateStr; // The visible readonly input
            }
        });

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

        // Custom CSS for Toasts (injected dynamically)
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


        function escapeHtml(str) {
            if (!str) return '';
            return String(str).replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m]);
        }

        function populateSelect(selectId, items, valueField, textField, subTextField = '') {
            const select = document.getElementById(selectId);
            select.innerHTML = `<option value="">-- Select --</option>`;
            items.forEach(item => {
                let text;
                // Priority check
                const priorityPrefix = (item.priority && item.priority > 0) ? `${item.priority} ` : '';

                if (textField === 'driver_name' && subTextField) {
                    text = `${escapeHtml(item[textField])} / ${escapeHtml(item[subTextField])}`;
                } else if (subTextField) {
                    text = `${escapeHtml(item[textField])} (${escapeHtml(item[subTextField])})`;
                } else {
                    text = escapeHtml(item[textField]);
                }
                select.innerHTML += `<option value="${item[valueField]}">${priorityPrefix}${text}</option>`;
            });
        }

        // --- MODIFIED Load Bookings Table ---
        function loadBookings(date = null, search = null) {

            // Update header text based on mode
            if (search) {
                document.getElementById('selectedDateText').innerHTML = `Search results for '<span class="text-primary">${escapeHtml(search)}</span>'`;
            } else if (date) {
                // Ensure currentDate is updated if called directly with date
                currentDate = date;
                const displayDate = fp.formatDate(new Date(date + 'T00:00:00'), "F j, Y"); // Format nicely
                document.getElementById('selectedDateText').textContent = displayDate;
            } else {
                // Fallback to today if neither is provided
                currentDate = new Date().toISOString().split('T')[0];
                document.getElementById('selectedDateText').textContent = fp.formatDate(new Date(), "F j, Y");
                date = currentDate; // Set date for the AJAX request
            }

            // Prepare data for AJAX request
            let requestData = { action: 'get_bookings' };
            if (search) {
                requestData.search = search;
            } else {
                requestData.date = date; // Send date only if not searching
            }

            // Destroy and empty if table exists
            if ($.fn.DataTable.isDataTable('#bookingsTable')) {
                bookingsTable.clear().destroy();
                $('#bookingsTable tbody').empty();
            }

            bookingsTable = $('#bookingsTable').DataTable({
                processing: true,
                ajax: {
                    url: 'booking.php',
                    type: 'POST',
                    data: requestData, // Use the prepared data
                    dataSrc: function (json) {
                        if (!json.success) {
                            Toast.fire({ icon: 'error', title: json.message || 'An unknown error occurred.' });
                            return [];
                        }
                        // Add feedback for empty search results
                        if (search && json.bookings.length === 0) {
                            $('#selectedDateText').append(' <span class="text-muted">(No results found)</span>');
                        }
                        return json.bookings;
                    },
                    error: function (xhr, status, error) {
                        Toast.fire({ icon: 'error', title: `Failed to communicate with the server. Status: ${status}, Error: ${error}` });
                    }
                },
                columns: [
                    { data: 'booking_date', render: data => escapeHtml(data) },
                    { data: 'shipment', render: data => escapeHtml(data) },
                    { data: 'container_no', render: data => escapeHtml(data) },
                    { data: 'driver_name', render: data => escapeHtml(data) },
                    { data: 'location', render: data => escapeHtml(data) },
                    { data: 'empty_location', render: data => escapeHtml(data) },
                    { data: 'empty_container_no', render: data => escapeHtml(data) },
                    { data: 'booking_time', render: data => escapeHtml(data ? data.substring(0, 5) : '') },
                    {
                        data: 'id',
                        orderable: false,
                        searchable: false,
                        className: 'text-center',
                        render: (id) => `
                         <button class="btn btn-sm btn-warning editBookingBtn" data-id="${id}" title="Edit Booking"><i class="bi bi-pencil-square"></i></button>
                         <button class="btn btn-sm btn-danger deleteBookingBtn" data-id="${id}" title="Delete Booking"><i class="bi bi-trash"></i></button>
                     `
                    }
                ],
                responsive: true,
                // Order by ID (desc) if date filtering, maybe irrelevant/removed if searching?
                // Keep it for now, SQL order might be sufficient for search
                order: [[0, 'desc']],
                pageLength: 10,
                lengthChange: false,
                searching: false, // Use our custom search, disable DataTable's default
                dom: 'lrtip' // Remove 'f' from default dom string
            });
        }

        // --- MODIFIED: Search Input Listener ---
        // Debounce search input to avoid excessive AJAX calls
        let searchTimeout;
        $('#bookingSearchInput').on('input', function () {
            clearTimeout(searchTimeout);
            const searchTerm = this.value;

            searchTimeout = setTimeout(() => {
                // If search term is empty, load data for the current date
                if (searchTerm.trim() === '') {
                    loadBookings(currentDate, null);
                } else {
                    // Otherwise, perform the global search (passing null for date)
                    loadBookings(null, searchTerm);
                }
            }, 300); // Wait 300ms after user stops typing
        });

        // Fetch initial dropdown data
        function fetchDropdownData() {
            const smartPasteEl = document.getElementById('smartPasteArea');
            smartPasteEl.placeholder = 'Loading available drivers/gatepasses...';
            smartPasteEl.disabled = true;

            const fetchGatepasses = fetch('booking.php', { method: 'POST', body: new URLSearchParams({ action: 'get_available_gatepasses' }) }).then(response => response.ok ? response.json() : Promise.reject('Failed to load gatepasses'));
            const fetchDrivers = fetch('booking.php', { method: 'POST', body: new URLSearchParams({ action: 'get_available_drivers' }) }).then(response => response.ok ? response.json() : Promise.reject('Failed to load drivers'));


            Promise.all([fetchGatepasses, fetchDrivers])
                .then(([gatepassRes, driverRes]) => {
                    if (gatepassRes.success) availableGatepasses = gatepassRes.gatepasses;
                    else Toast.fire({ icon: 'error', title: 'Could not load gatepasses: ' + (gatepassRes.message || 'Unknown error') });

                    if (driverRes.success) availableDrivers = driverRes.drivers;
                    else Toast.fire({ icon: 'error', title: 'Could not load drivers: ' + (driverRes.message || 'Unknown error') });

                    populateSelect('addGatepassId', availableGatepasses, 'id', 'shipment', 'entry_no');
                    populateSelect('addDriverId', availableDrivers, 'id', 'driver_name', 'pahinante_name');

                    smartPasteEl.placeholder = `Paste your booking details here...
 
 Example:\n20X40 PET FOOD ITALY\nBAESA/UGONG\nTLLU5342300\n5PM OCTOBER 24, FRIDAY\nREX/NICK\nEMPTY MIP : SUDU5826740`;
                    smartPasteEl.disabled = false;
                })
                .catch(err => {
                    Toast.fire({ icon: 'error', title: 'Failed to load dropdown data. ' + (err.message || err) });
                    smartPasteEl.placeholder = 'Error loading data. Parsing may fail.';
                    smartPasteEl.disabled = false; // Still enable if fetch fails
                });
        }

        // Set initial header text
        document.getElementById('selectedDateText').textContent = fp.formatDate(new Date(), "F j, Y");

        // Modal Listeners (remain the same)
        document.getElementById('addBookingModal').addEventListener('show.bs.modal', () => {
            // Set date inputs from the 'currentDate' variable
            document.getElementById('addBookingDate').value = currentDate; // Hidden
            document.getElementById('addBookingDatePicker').value = currentDate; // Visible

            document.getElementById('addBookingForm').reset();

            // Reset date inputs again AFTER reset() to ensure they have the correct date
            document.getElementById('addBookingDate').value = currentDate;
            document.getElementById('addBookingDatePicker').value = currentDate;

            document.getElementById('addContainerId').innerHTML = '<option value="">-- Select Description First --</option>';
            document.getElementById('addContainerId').disabled = true;
            addModalContainers = [];
            pendingContainerToSelect = "";
            fetchDropdownData();
        });

        // Submit Add Form (remain the same)
        document.getElementById('addBookingForm').addEventListener('submit', (e) => {
            e.preventDefault();
            const formData = new FormData(e.target);
            formData.append('action', 'add_booking');

            // Ensure the hidden booking_date is set from the calendar, not just smart-paste
            // If a search is active, the currentDate might not be the visible date,
            // but using currentDate seems safer for adding a booking.
            formData.set('booking_date', currentDate);

            const modalElement = document.getElementById('addBookingModal');
            const modalInstance = bootstrap.Modal.getInstance(modalElement);
            const submitBtn = e.target.querySelector('button[type="submit"]');

            // Disable button to prevent freeze/double submit
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';

            fetch('booking.php', { method: 'POST', body: formData })
                .then(response => {
                    if (!response.ok) {
                        return response.text().then(text => {
                            throw new Error(`HTTP error! status: ${response.status}, response: ${text}`);
                        });
                    }
                    return response.json();
                })
                .then(res => {
                    if (res.success) {
                        Toast.fire({ icon: 'success', title: res.message });
                        if (modalInstance) modalInstance.hide();
                        // Reload data for the current date after adding
                        loadBookings(currentDate, null);
                        $('#bookingSearchInput').val(''); // Clear search after adding
                        document.getElementById('smartPasteArea').value = '';
                    } else {
                        Toast.fire({ icon: 'error', title: res.message || 'An unknown error occurred.' });
                    }
                })
                .catch(error => {
                    console.error('Add Booking Fetch Error:', error);
                    Toast.fire({ icon: 'error', title: 'Could not save the booking. Error: ' + error.message });
                })
                .finally(() => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Save Booking';
                });
        });

        // SMART PASTE PARSER (remains the same)
        document.getElementById('smartPasteArea').addEventListener('input', (e) => {
            parseAndFillBooking(e.target.value);
        });

        function parseAndFillBooking(text) {
            if (!text || text.trim() === '') return;
            const lines = text.split('\n');
            const extracted = {};
            const patterns = {
                container: /[A-Z]{4}\d{7}/i,
                driver: /([A-Z\s]+)\s*\/\s*([A-Z\s]+)/i, // Allow spaces in names
                date: /(\d{1,2}(?:AM|PM))\s+([A-Z]+)\s+(\d{1,2}),?\s*([A-Z]+)?/i,
                empty: /EMPTY\s+([A-Z\s]+)\s*:\s*([A-Z]{4}\d{7})/i,
                location: /(BAESA|UGONG|MANILA|PIER|ICT|MIP|TUNAZAN)/i // Added more locations
            };
            let shipmentLine = lines[0] ? lines[0].trim() : '';
            let locationLine = ''; // Initialize location line

            // Find potential location line (often the second, but check keywords)
            for (let i = 1; i < lines.length; i++) {
                if (lines[i] && lines[i].trim().match(patterns.location)) {
                    locationLine = lines[i].trim();
                    break; // Found a likely location, stop checking
                }
            }
            // Fallback to second line if no keyword match
            if (!locationLine && lines[1]) {
                locationLine = lines[1].trim();
                // Basic check to avoid mistaking other data for location
                if (locationLine.match(patterns.container) || locationLine.match(patterns.driver) || locationLine.match(patterns.date) || locationLine.match(patterns.empty) || locationLine.length > 50) {
                    locationLine = ''; // Probably not a location
                }
            }


            if (shipmentLine) {
                const gatepass = availableGatepasses.find(gp => gp.shipment.toLowerCase() === shipmentLine.toLowerCase());
                if (gatepass) extracted.gatepassId = gatepass.id;
            }

            if (locationLine) {
                extracted.location = locationLine;
            }

            for (const line of lines) {
                let match;
                if (!extracted.container && (match = line.match(patterns.container))) extracted.container = match[0].toUpperCase();
                if (!extracted.driver && (match = line.match(patterns.driver))) {
                    const driverName = match[1].trim().toLowerCase();
                    const pahinanteName = match[2].trim().toLowerCase();
                    const driver = availableDrivers.find(d => d.driver_name.toLowerCase() === driverName && d.pahinante_name.toLowerCase() === pahinanteName);
                    if (driver) extracted.driverId = driver.id;
                }
                if (!extracted.date && (match = line.match(patterns.date))) {
                    let timePart = match[1].match(/(\d{1,2})([AP]M)/i);
                    if (timePart && timePart.length >= 3) {
                        let time = timePart[1];
                        let modifier = timePart[2];
                        let hour = parseInt(time);
                        if (modifier.toLowerCase() === 'pm' && hour < 12) hour += 12;
                        if (modifier.toLowerCase() === 'am' && hour === 12) hour = 0; // Midnight case
                        extracted.time = hour.toString().padStart(2, '0') + ':00';
                    }

                    const year = new Date().getFullYear();
                    const monthNames = ["JANUARY", "FEBRUARY", "MARCH", "APRIL", "MAY", "JUNE", "JULY", "AUGUST", "SEPTEMBER", "OCTOBER", "NOVEMBER", "DECEMBER"];
                    const monthIndex = monthNames.indexOf(match[2].toUpperCase());
                    const day = parseInt(match[3]);

                    if (monthIndex > -1) {
                        // Still don't change main calendar from smart paste
                    }
                }
                if (!extracted.empty && (match = line.match(patterns.empty))) {
                    extracted.emptyLocation = match[1].trim();
                    extracted.emptyContainer = match[2].trim().toUpperCase();
                }
            }
            const form = document.getElementById('addBookingForm');
            if (extracted.location) form.querySelector('input[name="location"]').value = extracted.location;
            if (extracted.time) form.querySelector('input[name="booking_time"]').value = extracted.time;
            if (extracted.emptyLocation) form.querySelector('input[name="empty_location"]').value = extracted.emptyLocation;
            if (extracted.emptyContainer) form.querySelector('input[name="empty_container_no"]').value = extracted.emptyContainer;
            if (extracted.driverId) {
                form.querySelector('select[name="driver_id"]').value = extracted.driverId;
                form.querySelector('select[name="driver_id"]').dispatchEvent(new Event('change'));
            }

            if (extracted.container) pendingContainerToSelect = extracted.container;
            if (extracted.gatepassId) {
                const gpSelect = form.querySelector('select[name="gatepass_id"]');
                gpSelect.value = extracted.gatepassId;
                gpSelect.dispatchEvent(new Event('change')); // Trigger container load
            }
        }


        // Dependent Dropdown Logic (ADD MODAL) (remains the same)
        document.getElementById('addGatepassId').addEventListener('change', (e) => {
            const gatepass_id = e.target.value;
            const containerSelect = document.getElementById('addContainerId');
            const refInput = document.getElementById('addReferenceNo');
            containerSelect.innerHTML = '<option value="">-- Select Description First --</option>';
            containerSelect.disabled = true; refInput.value = ''; addModalContainers = [];
            if (gatepass_id) {
                containerSelect.innerHTML = '<option value="">Loading...</option>';
                fetch('booking.php', { method: 'POST', body: new URLSearchParams({ action: 'get_available_containers', gatepass_id: gatepass_id }) })
                    .then(response => response.ok ? response.json() : Promise.reject('Failed to load containers'))
                    .then(res => {
                        if (res.success) {
                            addModalContainers = res.containers;
                            populateSelect('addContainerId', res.containers, 'id', 'container_no');
                            containerSelect.disabled = false;
                            if (pendingContainerToSelect) {
                                const container = addModalContainers.find(c => c.container_no === pendingContainerToSelect);
                                if (container) { containerSelect.value = container.id; containerSelect.dispatchEvent(new Event('change')); }
                                pendingContainerToSelect = "";
                            }
                        } else {
                            containerSelect.innerHTML = '<option value="">-- Error loading --</option>'; Toast.fire({ icon: 'error', title: res.message });
                        }
                    })
                    .catch(error => {
                        console.error('Fetch Containers Error:', error);
                        containerSelect.innerHTML = '<option value="">-- Error loading --</option>';
                        Toast.fire({ icon: 'error', title: 'Could not load containers: ' + (error.message || error) });
                    });
            }
        });
        document.getElementById('addContainerId').addEventListener('change', (e) => {
            const container_id = e.target.value;
            const refInput = document.getElementById('addReferenceNo');
            if (container_id) { const container = addModalContainers.find(c => c.id == container_id); if (container) refInput.value = container.reference; }
            else { refInput.value = ''; }
        });

        // OTHER TRUCKING Logic (remains the same)
        document.getElementById('addDriverId').addEventListener('change', (e) => {
            const selectedOption = e.target.options[e.target.selectedIndex];
            const selectedText = selectedOption ? selectedOption.text : '';
            const form = document.getElementById('addBookingForm');
            const timeInput = form.querySelector('input[name="booking_time"]');
            const emptyContainerInput = form.querySelector('input[name="empty_container_no"]');
            const emptyLocationInput = form.querySelector('input[name="empty_location"]');
            const poInput = form.querySelector('input[name="po_no"]');

            if (selectedText.includes('OTHER TRUCKING')) {
                timeInput.value = '-';
                emptyContainerInput.value = '-';
                emptyLocationInput.value = '-';
                poInput.value = '-';
            } else {
                if (timeInput.value === '-') timeInput.value = '';
                if (emptyContainerInput.value === '-') emptyContainerInput.value = '';
                if (emptyLocationInput.value === '-') emptyLocationInput.value = '';
                if (poInput.value === '-') poInput.value = '';
            }
        });

        // Edit/Delete Button Clicks (remain the same)
        $('#bookingsTable').on('click', '.editBookingBtn', function () {
            openEditModal($(this).data('id'));
        });
        $('#bookingsTable').on('click', '.deleteBookingBtn', function () {
            confirmDelete($(this).data('id'));
        });


        // Edit Booking Modal Logic (remains the same)
        function openEditModal(id) {
            fetch('booking.php', { method: 'POST', body: new URLSearchParams({ action: 'get_available_gatepasses' }) })
                .then(response => response.ok ? response.json() : Promise.reject('Failed to load gatepasses for edit'))
                .then(gpRes => { if (gpRes.success) populateSelect('editGatepassId', gpRes.gatepasses, 'id', 'shipment', 'entry_no'); })
                .catch(error => Toast.fire({ icon: 'error', title: 'Could not load gatepasses for edit: ' + (error.message || error) }));

            fetch('booking.php', { method: 'POST', body: new URLSearchParams({ action: 'get_booking', id: id }) })
                .then(response => response.ok ? response.json() : Promise.reject('Failed to load booking details'))
                .then(res => {
                    if (res.success) {
                        const b = res.booking;
                        $('#editBookingId').val(b.id); $('#editStatus').val(b.status); $('#editLocation').val(b.location);
                        $('#editBookingTime').val(b.booking_time); $('#editEmptyContainerNo').val(b.empty_container_no);
                        $('#editEmptyLocation').val(b.empty_location); $('#editPoNo').val(b.po_no); $('#editReferenceNo').val(b.reference_no);
                        
                        // Store current container number for display if not in available list
                        $('#editContainerNoHidden').val(b.container_no); 

                        $('#editGatepassId').val(b.gatepass_id);
                        loadContainersForEdit(b.gatepass_id, b.container_id);
                        loadDriversForEdit(b.id, b.driver_id);
                        let modalElement = document.getElementById('editBookingModal');
                        let modalInstance = bootstrap.Modal.getInstance(modalElement);
                        if (!modalInstance) {
                            modalInstance = new bootstrap.Modal(modalElement);
                        }
                        modalInstance.show();

                    } else { Toast.fire({ icon: 'error', title: res.message }); }
                })
                .catch(error => Toast.fire({ icon: 'error', title: 'Could not load booking details: ' + (error.message || error) }));
        }
        function loadDriversForEdit(booking_id, selected_driver_id) {
            const driverSelect = document.getElementById('editDriverId'); driverSelect.innerHTML = '<option value="">Loading...</option>';
            fetch('booking.php', { method: 'POST', body: new URLSearchParams({ action: 'get_drivers_for_edit', booking_id: booking_id }) })
                .then(response => response.ok ? response.json() : Promise.reject('Failed to load drivers for edit'))
                .then(res => {
                    if (res.success) { populateSelect('editDriverId', res.drivers, 'id', 'driver_name', 'pahinante_name'); driverSelect.value = selected_driver_id; }
                    else { Toast.fire({ icon: 'error', title: 'Could not load drivers: ' + res.message }); }
                })
                .catch(error => Toast.fire({ icon: 'error', title: 'Could not load drivers for edit: ' + (error.message || error) }));
        }
        function loadContainersForEdit(gatepass_id, selected_container_id) {
            const containerSelect = document.getElementById('editContainerId'); const refInput = document.getElementById('editReferenceNo');
            containerSelect.innerHTML = '<option value="">Loading...</option>';
            fetch('booking.php', { method: 'POST', body: new URLSearchParams({ action: 'get_available_containers', gatepass_id: gatepass_id }) })
                .then(response => response.ok ? response.json() : Promise.reject('Failed to load containers for edit'))
                .then(res => {
                    if (res.success) {
                        editModalContainers = res.containers; const isSelectedAvailable = editModalContainers.some(c => c.id == selected_container_id);
                        populateSelect('editContainerId', editModalContainers, 'id', 'container_no');
                        if (!isSelectedAvailable && selected_container_id > 0) {
                            const currentRef = document.getElementById('editReferenceNo').value;
                            const currentContainerNo = document.getElementById('editContainerNoHidden').value; // Get stored container no
                            
                            // Use container number if available, otherwise fallback to Ref
                            const label = currentContainerNo ? escapeHtml(currentContainerNo) : `Ref: ${escapeHtml(currentRef)}`;
                            
                            containerSelect.innerHTML += `<option value="${selected_container_id}" selected>${label} (Current)</option>`;
                        } else {
                            containerSelect.value = selected_container_id;
                            const container = editModalContainers.find(c => c.id == selected_container_id);
                            if (container) refInput.value = container.reference;
                        }
                        containerSelect.disabled = false;
                    } else { Toast.fire({ icon: 'error', title: 'Could not load containers: ' + res.message }); }
                })
                .catch(error => Toast.fire({ icon: 'error', title: 'Could not load containers for edit: ' + (error.message || error) }));
        }
        document.getElementById('editGatepassId').addEventListener('change', (e) => {
            loadContainersForEdit(e.target.value, 0);
            document.getElementById('editReferenceNo').value = '';
        });
        document.getElementById('editContainerId').addEventListener('change', (e) => {
            const container_id = e.target.value; const refInput = document.getElementById('editReferenceNo');
            if (container_id) { const container = editModalContainers.find(c => c.id == container_id); if (container) refInput.value = container.reference; }
            else { refInput.value = ''; }
        });


        // Submit Edit Form (remains the same)
        document.getElementById('editBookingForm').addEventListener('submit', (e) => {
            e.preventDefault();
            const formData = new FormData(e.target);
            formData.append('action', 'update_booking');
            const modalElement = document.getElementById('editBookingModal');
            const modalInstance = bootstrap.Modal.getInstance(modalElement);
            const submitBtn = e.target.querySelector('button[type="submit"]');

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';

            fetch('booking.php', { method: 'POST', body: formData })
                .then(response => {
                    if (!response.ok) {
                        return response.text().then(text => {
                            throw new Error(`HTTP error! status: ${response.status}, response: ${text}`);
                        });
                    }
                    return response.json();
                })
                .then(res => {
                    if (res.success) {
                        Toast.fire({ icon: 'success', title: res.message });
                        if (modalInstance) modalInstance.hide();
                        // Reload based on current view (date or search)
                        const currentSearch = $('#bookingSearchInput').val();
                        if (currentSearch) {
                            loadBookings(null, currentSearch);
                        } else {
                            loadBookings(currentDate, null);
                        }
                    } else {
                        Toast.fire({ icon: 'error', title: res.message || 'An unknown error occurred.' });
                    }
                })
                .catch(error => {
                    console.error('Update Booking Fetch Error:', error);
                    Toast.fire({ icon: 'error', title: 'Could not update the booking. Error: ' + error.message });
                })
                .finally(() => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Save Changes';
                });
        });

        // Delete Confirmation (remains the same)
        function confirmDelete(id) {
            Swal.fire({ title: 'Delete Booking?', text: 'Cannot be undone.', icon: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Delete' })
                .then(result => {
                    if (result.isConfirmed) {
                        fetch('booking.php', { method: 'POST', body: new URLSearchParams({ action: 'delete_booking', id: id }) })
                            .then(response => {
                                if (!response.ok) {
                                    return response.text().then(text => {
                                        throw new Error(`HTTP error! status: ${response.status}, response: ${text}`);
                                    });
                                }
                                return response.json();
                            })
                            .then(res => {
                                if (res.success) {
                                    Toast.fire({ icon: 'success', title: res.message });
                                    // Reload based on current view (date or search)
                                    const currentSearch = $('#bookingSearchInput').val();
                                    if (currentSearch) {
                                        loadBookings(null, currentSearch);
                                    } else {
                                        loadBookings(currentDate, null);
                                    }
                                } else {
                                    Toast.fire({ icon: 'error', title: res.message || 'An unknown error occurred.' });
                                }
                            })
                            .catch(error => {
                                console.error('Delete Booking Fetch Error:', error);
                                Toast.fire({ icon: 'error', title: 'Could not delete the booking. Error: ' + error.message });
                            });
                    }
                });
        }


        // Initial Load
        loadBookings(currentDate, null); // Load today's data initially
        fetchDropdownData();

    });
</script>

<?php include 'footer.php'; ?>