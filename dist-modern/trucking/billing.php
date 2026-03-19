<?php
// billing.php
require_once '../includes/db_connect.php'; // Ensure this path is correct

// --- Helper function to safely output data ---
function safe_output($data)
{
    return htmlspecialchars($data ?? '', ENT_QUOTES, 'UTF-8');
}

// --- Helper to format currency ---
function format_currency($amount)
{
    // Return empty string if null, empty or not numeric to avoid '0.00' display for empty fields
    if ($amount === null || $amount === '' || !is_numeric($amount))
        return '';
    // Format with commas for PHP side if needed anywhere else, JS handles display formatting
    return number_format((float) $amount, 2);
}
// --- Helper to format date for input type="date" ---
function format_date_input($date_string)
{
    if (empty($date_string))
        return '';
    try {
        // Handle potential datetime values from DB
        if (strpos($date_string, ' ') !== false) {
            $date_string = substr($date_string, 0, strpos($date_string, ' '));
        }
        $date = new DateTime($date_string);
        return $date->format('Y-m-d');
    } catch (Exception $e) {
        error_log("Invalid date format for input: " . $date_string . " - Error: " . $e->getMessage());
        return ''; // Return empty if date is invalid
    }
}


// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Set headers early, check action type for content type
    $action = $_POST['action'] ?? '';

    // --- Specific header for HTML response ---
    if ($action === 'get_billing_list') {
        header('Content-Type: text/html; charset=utf-8');
    } else {
        header('Content-Type: application/json; charset=utf-8');
    }

    set_exception_handler(function ($e) {
        // Log the detailed error server-side
        error_log("Billing AJAX Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());

        if (!headers_sent()) {
            http_response_code(500);
            if (($_POST['action'] ?? '') !== 'get_billing_list') { // Check action again
                header('Content-Type: application/json; charset=utf-8');
            }
        }
        // Respond with JSON for JS processing, even for HTML requests if error occurs before output
        echo json_encode([
            'success' => false,
            'message' => 'Server Error occurred. Please check server logs. Details: ' . $e->getMessage(),
        ]);
        exit;
    });

    try {
        // --- ACTION: Get Billing List (HTML for Table Body) ---
        if ($action === 'get_billing_list') {
            $status = $_POST['status'] ?? '';
            if (!in_array($status, ['Active', 'Pending', 'Finished'])) {
                echo "<!-- Invalid status provided: " . safe_output($status) . " -->";
                exit;
            }

            $stmt = $conn->prepare("
                SELECT id, shipment, consignee, eta, hbl_no, mbl_no, entry_no, selectivity
                FROM gatepass
                WHERE status = ?
                ORDER BY created_at DESC
            ");
            if (!$stmt) {
                error_log("Prepare failed (get_billing_list): " . $conn->error);
                echo "<!-- Database prepare error -->";
                exit;
            }

            $stmt->bind_param("s", $status);
            if (!$stmt->execute()) {
                error_log("Execute failed (get_billing_list): " . $stmt->error); // Log error
                echo "<!-- Database execute error -->";
                $stmt->close();
                exit;
            }

            $result = $stmt->get_result();
            $html = '';
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $html .= '<tr data-gatepass-id="' . safe_output($row['id']) . '" style="cursor: pointer;">';
                    $html .= '<td>' . safe_output($row['shipment']) . '</td>';
                    $html .= '<td>' . safe_output($row['consignee']) . '</td>';
                    $html .= '<td>' . safe_output(format_date_input($row['eta'])) . '</td>'; // Format date
                    $html .= '<td>' . safe_output($row['hbl_no']) . '</td>';
                    $html .= '<td>' . safe_output($row['mbl_no']) . '</td>';
                    $html .= '<td>' . safe_output($row['entry_no']) . '</td>';
                    $html .= '<td>' . safe_output($row['selectivity']) . '</td>';
                    $html .= '</tr>';
                }
            }
            // No need for 'else' block, DataTables shows "No data available"

            $stmt->close();
            echo $html;
            exit;
        }

        // --- ACTION: Get Billing Details (JSON) ---
        elseif ($action === 'get_billing_details') {
            // No transaction needed for SELECT
            $gatepass_id = intval($_POST['gatepass_id'] ?? 0);
            if ($gatepass_id <= 0)
                throw new Exception("Invalid Gatepass ID.");

            $stmt = $conn->prepare("SELECT * FROM gatepass WHERE id = ?");
            if (!$stmt)
                throw new Exception("Prepare failed (get_billing_details): " . $conn->error);

            $stmt->bind_param("i", $gatepass_id);
            if (!$stmt->execute())
                throw new Exception("Execute failed (get_billing_details): " . $stmt->error);

            $result = $stmt->get_result();
            $details = $result->fetch_assoc();
            $stmt->close();

            $containers = [];
            if ($details) {
                $stmt_containers = $conn->prepare("SELECT container_no FROM containers WHERE gatepass_id = ? ORDER BY container_no ASC");
                if ($stmt_containers) {
                    $stmt_containers->bind_param("i", $gatepass_id);
                    if ($stmt_containers->execute()) {
                        $res_containers = $stmt_containers->get_result();
                        while ($cont = $res_containers->fetch_assoc()) {
                            $containers[] = $cont['container_no'];
                        }
                        $stmt_containers->close();
                    } else {
                        error_log("Execute failed (get containers for billing): " . $stmt_containers->error);
                        $stmt_containers->close();
                    }
                } else {
                    error_log("Prepare failed (get containers for billing): " . $conn->error);
                }
                $details['container_numbers'] = implode(', ', $containers);
            }

            if ($details) {
                // Format dates for input fields before sending
                $details['eta'] = format_date_input($details['eta']);
                $details['delivery_date'] = format_date_input($details['delivery_date']);
                // Format other dates if added

                echo json_encode(['success' => true, 'details' => $details]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Billing details not found.']);
            }
            exit;
        }

        // --- ACTION: Update Billing Details ---
        elseif ($action === 'update_billing_details') {
            $conn->begin_transaction(); // Start transaction for update
            $gatepass_id = intval($_POST['gatepass_id'] ?? 0);
            if ($gatepass_id <= 0)
                throw new Exception("Invalid Gatepass ID for update.");

            // Get editable fields from POST data
            // Use filter_var for floats, allowing for potential comma formatting from JS (remove commas before filtering)
            $parse_float_from_string = function ($value) {
                if ($value === null || $value === '')
                    return null;
                // Remove commas before validation
                $cleaned_value = str_replace(',', '', $value);
                $float_val = filter_var($cleaned_value, FILTER_VALIDATE_FLOAT);
                return ($float_val === false) ? null : $float_val;
            };

            $vat_percentage = $parse_float_from_string($_POST['vat_percentage'] ?? '12');
            if ($vat_percentage === null || $vat_percentage < 0)
                $vat_percentage = 12.00; // Default if invalid


            $filter_float_or_null = function ($post_key) use ($parse_float_from_string) {
                return $parse_float_from_string($_POST[$post_key] ?? null);
            };

            $thc_amount = $filter_float_or_null('thc_amount');
            $forwarder_charges_amount = $filter_float_or_null('forwarder_charges_amount');
            $container_deposit_amount = $filter_float_or_null('container_deposit_amount');
            $arrastre_amount = $filter_float_or_null('arrastre_amount');
            $wharfage_amount = $filter_float_or_null('wharfage_amount');
            $storage_amount = $filter_float_or_null('storage_amount');
            $demurrage_amount = $filter_float_or_null('demurrage_amount');
            $detention_amount = $filter_float_or_null('detention_amount');

            $validate_date_or_null = function ($post_key) {
                $date_str = $_POST[$post_key] ?? null;
                if (empty($date_str) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_str)) {
                    return null;
                }
                return $date_str;
            };

            $delivery_date = $validate_date_or_null('delivery_date');
            $eta = $validate_date_or_null('eta'); // Now editable

            // Get newly editable string fields
            $client_code = trim($_POST['client_code'] ?? '') ?: null;
            $consignee = trim($_POST['consignee'] ?? '') ?: null;
            $port_destination = trim($_POST['port_destination'] ?? '') ?: null;
            $hbl_no = trim($_POST['hbl_no'] ?? '') ?: null;
            $mbl_no = trim($_POST['mbl_no'] ?? '') ?: null;
            $shipping_line_forwarder = trim($_POST['shipping_line_forwarder'] ?? '') ?: null;
            $billing_notes = trim($_POST['billing_notes'] ?? '') ?: null;


            $stmt = $conn->prepare("
                UPDATE gatepass SET
                    client_code = ?, consignee = ?, eta = ?, port_destination = ?,
                    hbl_no = ?, mbl_no = ?, shipping_line_forwarder = ?, delivery_date = ?,
                    vat_percentage = ?, thc_amount = ?, forwarder_charges_amount = ?,
                    container_deposit_amount = ?, arrastre_amount = ?, wharfage_amount = ?,
                    storage_amount = ?, demurrage_amount = ?, detention_amount = ?,
                    billing_notes = ?, /* Add notes */
                    updated_at = NOW()
                WHERE id = ?
            ");
            if (!$stmt)
                throw new Exception("Prepare failed (update_billing): " . $conn->error);

            // Bind parameters (18 placeholders + id = 19)
            $stmt->bind_param(
                "sssssssdsddddddddsi",
                $client_code,
                $consignee,
                $eta,
                $port_destination,
                $hbl_no,
                $mbl_no,
                $shipping_line_forwarder,
                $delivery_date,
                $vat_percentage,
                $thc_amount,
                $forwarder_charges_amount,
                $container_deposit_amount,
                $arrastre_amount,
                $wharfage_amount,
                $storage_amount,
                $demurrage_amount,
                $detention_amount,
                $billing_notes, // Bind notes
                $gatepass_id
            );

            if (!$stmt->execute())
                throw new Exception("Execute failed (update_billing): " . $stmt->error);

            if ($stmt->affected_rows > 0) {
                $conn->commit(); // Commit successful update
                echo json_encode(['success' => true, 'message' => 'Billing details updated successfully.']);
            } else {
                // Check if the record exists
                $check_stmt = $conn->prepare("SELECT id FROM gatepass WHERE id = ?");
                if ($check_stmt) {
                    $check_stmt->bind_param("i", $gatepass_id);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    $record_exists = $check_result->num_rows > 0;
                    $check_stmt->close();

                    if (!$record_exists) {
                        $conn->rollback();
                        echo json_encode(['success' => false, 'message' => 'Record not found.']);
                    } else {
                        // Record exists, but nothing changed
                        $conn->rollback();
                        echo json_encode(['success' => false, 'message' => 'No changes were made.']);
                    }
                } else {
                    $conn->rollback();
                    echo json_encode(['success' => false, 'message' => 'No changes made (verification failed).']);
                }
            }
            $stmt->close();
            exit;
        }

        // --- Unknown Action ---
        else {
            throw new Exception("Unknown action requested: " . safe_output($action));
        }

    } catch (Exception $e) {
        // --- Ensure rollback happens on exception ---
        if ($conn && $conn->in_transaction) { // Check connection exists
            $conn->rollback();
        }
        // Let the exception handler manage the output
        throw $e; // Re-throw to be caught by set_exception_handler
    }
}
?>

<?php $activePage = 'billing'; ?>
<?php include 'header.php'; ?>

<!-- Include SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- Include DataTables CSS and JS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
<!-- Make sure jQuery is loaded BEFORE DataTables -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>


<style>
    /* Styling for the detail modal */
    #billingDetailModal .modal-body {
        padding: 1.5rem;
    }

    #billingDetailModal h5.modal-title {
        color: #0d6efd;
    }

    #billingDetailModal .detail-label {
        font-weight: bold;
        color: #6c757d;
        margin-bottom: 0.2rem;
        display: block;
        font-size: 0.85em;
    }

    #billingDetailModal .detail-value-static {
        margin-bottom: 0.8rem;
        min-height: calc(1.5em + 0.5rem + 2px);
        /* Match input height */
        font-size: 0.9em;
        padding: 0.25rem 0.5rem;
        background-color: #e9ecef;
        border: 1px solid #ced4da;
        border-radius: 0.25rem;
        width: 100%;
        display: block;
        overflow-wrap: break-word;
    }

    #billingDetailModal .form-control {
        /* General styling for inputs */
        font-size: 0.9em;
    }

    #billingDetailModal .amount-input {
        text-align: right;
    }

    #billingDetailModal .total-amount {
        font-weight: bold;
        font-size: 1.1em;
        color: #198754;
        text-align: right;
        margin-top: 0.5rem;
        display: block;
        padding: 0.25rem 0.5rem;
        min-height: calc(1.5em + 0.5rem + 2px);
        /* Match input height */
    }

    #billingDetailModal .form-control-sm {
        min-height: calc(1.5em + 0.5rem + 2px);
        padding: 0.25rem 0.5rem;
        font-size: .875rem;
    }

    #billingDetailModal .input-group-sm .form-control {
        font-size: .875rem;
    }

    #billingDetailModal hr {
        margin-top: 1rem;
        margin-bottom: 1rem;
    }

    /* Print styles */
    @media print {
        @page {
            size: landscape;
            margin: 1cm;
        }

        body * {
            visibility: hidden;
        }

        #billingDetailModal .modal-content,
        #billingDetailModal .modal-content * {
            visibility: visible;
        }

        #billingDetailModal {
            position: absolute !important;
            left: 0 !important;
            top: 0 !important;
            width: 100% !important;
            height: auto !important;
            overflow: visible !important;
            display: block !important;
            background-color: white !important;
        }

        #billingDetailModal .modal-dialog {
            max-width: none !important;
            margin: 0 !important;
        }

        #billingDetailModal .modal-content {
            border: none !important;
            box-shadow: none !important;
        }

        #billingDetailModal .modal-header,
        #billingDetailModal .modal-footer {
            display: none !important;
        }

        #billingDetailModal .modal-body {
            padding: 0 !important;
        }

        #billingDetailModal input.form-control,
        #billingDetailModal textarea.form-control,
        #billingDetailModal span.detail-value-static {
            border: none !important;
            box-shadow: none !important;
            padding: 1px 0 !important;
            background-color: transparent !important;
            font-size: 9pt !important;
            min-height: auto !important;
            height: auto !important;
            display: block !important;
            width: 100% !important;
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            color: black !important;
            /* Ensure text is black */
        }

        /* Display formatted numbers in print */
        #billingDetailModal input.amount-input::before {
            content: attr(data-formatted-value);
            /* Use a data attribute if needed, or rely on JS setting value */
            display: block;
        }

        #billingDetailModal input.amount-input {
            /* Hide the actual input number, show formatted value */
            color: transparent !important;
            -webkit-text-fill-color: transparent !important;
            text-align: right !important;
            /* Keep alignment */
        }

        #billingDetailModal .detail-label {
            font-size: 8pt !important;
            margin-bottom: 0 !important;
        }

        #billingDetailModal .input-group-text {
            display: none;
        }

        #billingDetailModal .row {
            display: flex !important;
            flex-wrap: wrap !important;
            margin-right: -5px !important;
            margin-left: -5px !important;
        }

        #billingDetailModal .row>[class^="col-"] {
            padding-right: 5px !important;
            padding-left: 5px !important;
            margin-bottom: 0.3rem !important;
        }

        /* Reduce bottom margin */

        /* Force specific column widths for print */
        #billingDetailModal .print-col-6 {
            flex: 0 0 50% !important;
            max-width: 50% !important;
        }

        #billingDetailModal .print-col-4 {
            flex: 0 0 33.33% !important;
            max-width: 33.33% !important;
        }

        #billingDetailModal .print-col-3 {
            flex: 0 0 25% !important;
            max-width: 25% !important;
        }

        #billingDetailModal .print-col-2 {
            flex: 0 0 16.66% !important;
            max-width: 16.66% !important;
        }

        #billingDetailModal .print-col-label {
            flex: 0 0 66.66% !important;
            max-width: 66.66% !important;
        }

        /* For labels like THC */
        #billingDetailModal .print-col-input {
            flex: 0 0 33.33% !important;
            max-width: 33.33% !important;
        }

        /* For amount inputs */


        hr {
            display: none;
        }

        .mb-3 {
            margin-bottom: 0.3rem !important;
        }

        .mb-2 {
            margin-bottom: 0.15rem !important;
        }

        #detailTotalAmount {
            text-align: right !important;
            font-size: 10pt !important;
        }

        #detailBillingNotes {
            font-size: 8pt !important;
        }

        /* Smaller notes */
    }
</style>

<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">
        <!-- Page Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0">Billing</h1>
                <p class="text-muted mb-0">Manage gatepass billing details.</p>
            </div>
        </div>

        <!-- Tabs -->
        <ul class="nav nav-tabs mb-3" id="billingTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-finished" data-bs-toggle="tab" data-bs-target="#tabPaneFinished"
                    type="button" role="tab" aria-controls="tabPaneFinished" aria-selected="true">Finished</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-active" data-bs-toggle="tab" data-bs-target="#tabPaneActive"
                    type="button" role="tab" aria-controls="tabPaneActive" aria-selected="false">Active</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-pending" data-bs-toggle="tab" data-bs-target="#tabPanePending"
                    type="button" role="tab" aria-controls="tabPanePending" aria-selected="false">Pending</button>
            </li>
        </ul>

        <!-- Tab Content & Tables -->
        <div class="tab-content" id="billingTabContent">
            <div class="tab-pane fade show active" id="tabPaneFinished" role="tabpanel" aria-labelledby="tab-finished">
                <div class="card shadow border-0 rounded-4">
                    <div class="card-body">
                        <table id="finishedTable" class="table table-hover align-middle dt-responsive nowrap"
                            style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th>Shipment</th>
                                    <th>Consignee</th>
                                    <th>ETA</th>
                                    <th>HBL No.</th>
                                    <th>MBL No.</th>
                                    <th>Entry No.</th>
                                    <th>Selectivity</th>
                                </tr>
                            </thead>
                            <tbody><!-- AJAX content --></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="tab-pane fade" id="tabPaneActive" role="tabpanel" aria-labelledby="tab-active">
                <div class="card shadow border-0 rounded-4">
                    <div class="card-body">
                        <table id="activeTable" class="table table-hover align-middle dt-responsive nowrap"
                            style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th>Shipment</th>
                                    <th>Consignee</th>
                                    <th>ETA</th>
                                    <th>HBL No.</th>
                                    <th>MBL No.</th>
                                    <th>Entry No.</th>
                                    <th>Selectivity</th>
                                </tr>
                            </thead>
                            <tbody><!-- AJAX content --></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="tab-pane fade" id="tabPanePending" role="tabpanel" aria-labelledby="tab-pending">
                <div class="card shadow border-0 rounded-4">
                    <div class="card-body">
                        <table id="pendingTable" class="table table-hover align-middle dt-responsive nowrap"
                            style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th>Shipment</th>
                                    <th>Consignee</th>
                                    <th>ETA</th>
                                    <th>HBL No.</th>
                                    <th>MBL No.</th>
                                    <th>Entry No.</th>
                                    <th>Selectivity</th>
                                </tr>
                            </thead>
                            <tbody><!-- AJAX content --></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div><!-- /#billingTabContent -->

    </div><!-- /.container-fluid -->

    <!-- Toast Container -->
    <div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1151"></div>
    <!-- Increased z-index -->

</main>

<!-- =================================================
     NEW: Billing Detail Modal
================================================== -->
<div class="modal fade" id="billingDetailModal" tabindex="-1" aria-labelledby="billingDetailModalLabel"
    aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable"> <!-- Use modal-xl for wider view -->
        <div class="modal-content rounded-4">
            <div class="modal-header">
                <h5 class="modal-title" id="billingDetailModalLabel">Billing Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <!-- Form now inside the modal body -->
                <form id="billingDetailForm">
                    <input type="hidden" id="detailGatepassId" name="gatepass_id">

                    <div class="row">
                        <!-- Column 1: Client Info (Editable) - Add print-col-* classes -->
                        <div class="col-md-6 print-col-6">
                            <div class="mb-3">
                                <label for="detailClientCodeInput" class="detail-label">CLIENT CODE:</label>
                                <input type="text" class="form-control form-control-sm" id="detailClientCodeInput"
                                    name="client_code">
                            </div>
                            <div class="mb-3">
                                <label for="detailConsigneeInput" class="detail-label">CONSIGNEE:</label>
                                <input type="text" class="form-control form-control-sm" id="detailConsigneeInput"
                                    name="consignee">
                            </div>
                            <div class="mb-3">
                                <label for="detailEtaInput" class="detail-label">ETA:</label>
                                <input type="date" class="form-control form-control-sm" id="detailEtaInput" name="eta">
                            </div>
                            <div class="mb-3">
                                <label class="detail-label">SHIPMENT:</label>
                                <span id="detailShipment" class="detail-value-static"></span>
                            </div>
                            <div class="mb-3">
                                <label for="detailPortDestinationInput" class="detail-label">PORT OF
                                    DESTINATION:</label>
                                <input type="text" class="form-control form-control-sm" id="detailPortDestinationInput"
                                    name="port_destination">
                            </div>
                            <hr class="d-md-none">
                        </div>

                        <!-- Column 2: Billing Amounts - Add print-col-* classes -->
                        <div class="col-md-6 print-col-6">
                            <div class="row">
                                <div class="col-sm-8 print-col-label"><label for="detailThcAmount"
                                        class="detail-label">TERMINAL HANDLING CHARGES:</label></div>
                                <div class="col-sm-4 print-col-input"><input type="text" inputmode="decimal"
                                        class="form-control form-control-sm amount-input mb-2 format-currency"
                                        id="detailThcAmount" name="thc_amount"></div>
                            </div>
                            <div class="row">
                                <div class="col-sm-8 print-col-label"><label for="detailForwarderChargesAmount"
                                        class="detail-label">FORWARDER CHARGES:</label></div>
                                <div class="col-sm-4 print-col-input"><input type="text" inputmode="decimal"
                                        class="form-control form-control-sm amount-input mb-2 format-currency"
                                        id="detailForwarderChargesAmount" name="forwarder_charges_amount"></div>
                            </div>
                            <div class="row">
                                <div class="col-sm-8 print-col-label"><label for="detailContainerDepositAmount"
                                        class="detail-label">CONTAINER DEPOSIT:</label></div>
                                <div class="col-sm-4 print-col-input"><input type="text" inputmode="decimal"
                                        class="form-control form-control-sm amount-input mb-2 format-currency"
                                        id="detailContainerDepositAmount" name="container_deposit_amount"></div>
                            </div>
                            <div class="my-2"></div>
                            <div class="row">
                                <div class="col-sm-8 print-col-label"><label for="detailArrastreAmount"
                                        class="detail-label">ARRASTE ( VAT INCLUSIVE ):</label></div>
                                <div class="col-sm-4 print-col-input"><input type="text" inputmode="decimal"
                                        class="form-control form-control-sm amount-input mb-2 calculation-input format-currency"
                                        id="detailArrastreAmount" name="arrastre_amount"></div>
                            </div>
                            <div class="row">
                                <div class="col-sm-8 print-col-label"><label for="detailWharfageAmount"
                                        class="detail-label">WHARFAGE ( VAT INCLUSIVE ):</label></div>
                                <div class="col-sm-4 print-col-input"><input type="text" inputmode="decimal"
                                        class="form-control form-control-sm amount-input mb-2 calculation-input format-currency"
                                        id="detailWharfageAmount" name="wharfage_amount"></div>
                            </div>
                            <div class="row align-items-center">
                                <div class="col-sm-8 print-col-label"><label for="vatPercentageInput"
                                        class="detail-label">VAT (%):</label></div>
                                <div class="col-sm-4 print-col-input">
                                    <div class="input-group input-group-sm mb-2">
                                        <input type="number" step="0.01" min="0" class="form-control calculation-input"
                                            id="vatPercentageInput" name="vat_percentage" value="12.00">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-8 print-col-label"><label class="detail-label">TOTAL ( VAT INCLUSIVE
                                        ):</label></div>
                                <div class="col-sm-4 print-col-input"><span id="detailTotalAmount"
                                        class="detail-value total-amount">0.00</span></div>
                            </div>
                        </div>
                    </div>

                    <hr>

                    <div class="row">
                        <div class="col-md-6 print-col-6 mb-3">
                            <label for="detailHblNoInput" class="detail-label">HOUSE BILL OF LADING NO.:</label>
                            <input type="text" class="form-control form-control-sm" id="detailHblNoInput" name="hbl_no">
                        </div>
                        <div class="col-md-6 print-col-6 mb-3">
                            <label for="detailMblNoInput" class="detail-label">MASTER BILL OF LADING NO.:</label>
                            <input type="text" class="form-control form-control-sm" id="detailMblNoInput" name="mbl_no">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="detail-label">CONTAINER NO.:</label>
                        <span id="detailContainerNumbers" class="detail-value-static"
                            style="word-break: break-word;"></span>
                    </div>

                    <hr>

                    <div class="row">
                        <div class="col-md-4 print-col-4 mb-3">
                            <label for="detailShippingLineInput" class="detail-label">SHIPPING LINE/FORWARDER:</label>
                            <input type="text" class="form-control form-control-sm" id="detailShippingLineInput"
                                name="shipping_line_forwarder">
                        </div>
                        <div class="col-md-3 print-col-3 mb-3">
                            <label class="detail-label">ENTRY NO.:</label>
                            <span id="detailEntryNo" class="detail-value-static"></span>
                        </div>
                        <div class="col-md-2 print-col-2 mb-3">
                            <label class="detail-label">SELECTIVITY:</label>
                            <span id="detailSelectivity" class="detail-value-static"></span>
                        </div>
                        <div class="col-md-3 print-col-3 mb-3">
                            <label for="detailDeliveryDate" class="detail-label">DELIVERY DATE:</label>
                            <input type="date" class="form-control form-control-sm" id="detailDeliveryDate"
                                name="delivery_date">
                        </div>
                    </div>

                    <hr>

                    <div class="row">
                        <div class="col-md-4 print-col-4 mb-3">
                            <label for="detailStorageAmount" class="detail-label">STORAGE:</label>
                            <input type="text" inputmode="decimal"
                                class="form-control form-control-sm amount-input format-currency"
                                id="detailStorageAmount" name="storage_amount">
                        </div>
                        <div class="col-md-4 print-col-4 mb-3">
                            <label for="detailDemurrageAmount" class="detail-label">DEMURRAGE:</label>
                            <input type="text" inputmode="decimal"
                                class="form-control form-control-sm amount-input format-currency"
                                id="detailDemurrageAmount" name="demurrage_amount">
                        </div>
                        <div class="col-md-4 print-col-4 mb-3">
                            <label for="detailDetentionAmount" class="detail-label">DETENTION:</label>
                            <input type="text" inputmode="decimal"
                                class="form-control form-control-sm amount-input format-currency"
                                id="detailDetentionAmount" name="detention_amount">
                        </div>
                    </div>

                    <hr>

                    <!-- Billing Notes -->
                    <div class="mb-3">
                        <label for="detailBillingNotes" class="detail-label">Billing Notes (Use for multiple
                            Storage/Demurrage/Detention entries):</label>
                        <textarea class="form-control form-control-sm" id="detailBillingNotes" name="billing_notes"
                            rows="3"
                            placeholder="Example:&#10;Storage Oct 1-5: 1,300.00&#10;Storage Oct 6-10: 1,500.00&#10;Demurrage Nov 1: 500.00"></textarea>
                    </div>

                </form> <!-- /#billingDetailForm -->
            </div><!-- /.modal-body -->
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" id="printBillingBtn"><i
                        class="bi bi-printer me-2"></i>Download / Print</button>
                <button type="submit" class="btn btn-primary" id="updateBillingBtn" form="billingDetailForm"><i
                        class="bi bi-save me-2"></i>Update Billing</button>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>


<script>
    jQuery(document).ready(function ($) { // Use jQuery wrapper

        let currentGatepassId = null;
        let billingTables = {};
        let billingDetailModalEl = document.getElementById('billingDetailModal');
        let billingDetailModal = new bootstrap.Modal(billingDetailModalEl);

        // --- Toast Function ---
        function showToast(message, type = 'success') {
            const toastContainer = document.querySelector('.toast-container');
            const existingToast = toastContainer.querySelector('.toast');
            if (existingToast) {
                const toastInstance = bootstrap.Toast.getInstance(existingToast);
                if (toastInstance) toastInstance.hide();
            }
            const toastId = 'toast-' + Date.now();
            const bgClass = type === 'success' ? 'bg-success' : 'bg-danger';
            const toastHTML = `
            <div id="${toastId}" class="toast align-items-center text-white ${bgClass} border-0" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="3000">
                <div class="d-flex">
                    <div class="toast-body">${escapeHtml(message)}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>`;
            toastContainer.insertAdjacentHTML('beforeend', toastHTML);
            const toastElement = document.getElementById(toastId);
            const toast = new bootstrap.Toast(toastElement);
            toast.show();
            toastElement.addEventListener('hidden.bs.toast', () => toastElement.remove());
        }

        // --- Helper to escape HTML ---
        function escapeHtml(str) {
            if (str === null || typeof str === 'undefined') return '';
            const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;', '/': '&#x2F;', '`': '&#x60;', '=': '&#x3D;' };
            return String(str).replace(/[&<>"'`=\/]/g, function (s) { return map[s]; });
        }

        // --- NEW: Format number with commas ---
        function formatNumberWithCommas(number) {
            if (number === null || typeof number === 'undefined' || number === '') return '';
            const num = parseFloat(number);
            if (isNaN(num)) return '';
            // Ensure two decimal places and add commas
            return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        // --- NEW: Parse formatted number back to float ---
        function parseFormattedNumber(formattedString) {
            if (!formattedString) return 0;
            // Remove commas before parsing
            return parseFloat(String(formattedString).replace(/,/g, '')) || 0;
        }

        // --- Load Table Data via AJAX ---
        function loadTableData(status, tableSelector) {
            const tableBodySelector = tableSelector + ' tbody';
            const loadingHtml = `<tr><td colspan="7" class="text-center"><div class="spinner-border spinner-border-sm" role="status"><span class="visually-hidden">Loading...</span></div> Loading...</td></tr>`;
            $(tableBodySelector).html(loadingHtml);

            // Ensure DataTable instance is properly destroyed before re-initializing
            if ($.fn.DataTable.isDataTable(tableSelector)) {
                try {
                    $(tableSelector).DataTable().destroy();
                } catch (e) { console.error("Error destroying table:", e); }
                $(tableBodySelector).empty(); // Clear content after destroy
                // No need to delete from billingTables map, it will be overwritten
            }

            fetch('billing.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'get_billing_list', status: status })
            })
                .then(response => {
                    if (!response.ok) {
                        return response.text().then(text => {
                            // Basic check if it's likely HTML before throwing full text
                            const errorHint = text.length > 500 ? text.substring(0, 500) + '...' : text;
                            if (!text || (!text.trim().startsWith('<tr') && !text.trim().startsWith('<!--'))) {
                                throw new Error(`Server returned unexpected content (Status: ${response.status}). Check PHP logs or Network tab.`);
                            }
                            // Throwing potentially large HTML might clutter console, consider logging instead
                            console.error("Server Response (Error):", text);
                            throw new Error(`HTTP error ${response.status}. Check Network tab for full response.`);
                        });
                    }
                    return response.text();
                })
                .then(html => {
                    // Inject content or clear if empty/comment
                    if (!html || html.trim() === '' || html.trim().startsWith('<!--')) {
                        $(tableBodySelector).empty();
                    } else {
                        $(tableBodySelector).html(html);
                    }

                    // Initialize DataTables *after* content is loaded or cleared
                    try {
                        billingTables[status] = $(tableSelector).DataTable({
                            responsive: true,
                            destroy: true, // Safe to keep destroy: true
                            // Language setting for "No data available" message
                            language: {
                                emptyTable: "No " + status.toLowerCase() + " billing records found."
                            }
                        });
                    } catch (dtError) {
                        console.error("DataTables initialization error:", dtError);
                        $(tableBodySelector).html(`<tr><td colspan="7" class="text-center text-danger">Error initializing table: ${escapeHtml(dtError.message)}</td></tr>`);
                    }
                })
                .catch(error => {
                    console.error(`Error loading table for status ${status}:`, error);
                    // Attempt destroy again just in case initialization failed mid-way leaving zombie instance
                    if ($.fn.DataTable.isDataTable(tableSelector)) {
                        try { $(tableSelector).DataTable().destroy(); } catch (e) { /* ignore */ }
                    }
                    $(tableBodySelector).html(`<tr><td colspan="7" class="text-center text-danger">Error loading data: ${escapeHtml(error.message)}</td></tr>`);
                });
        }


        // --- Tab Click Listener ---
        $('#billingTabs button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
            const status = e.target.id.replace('tab-', '');
            const capitalizedStatus = status.charAt(0).toUpperCase() + status.slice(1);
            const tablePaneSelector = $(e.target).attr('data-bs-target');
            const tableSelector = tablePaneSelector.replace('Pane', '') + 'Table';

            loadTableData(capitalizedStatus, tableSelector);

            // Hide modal if it's currently shown
            var modalInstance = bootstrap.Modal.getInstance(billingDetailModalEl);
            if (modalInstance && modalInstance._isShown) {
                modalInstance.hide();
            }
            currentGatepassId = null;
        });

        // --- Table Row Click Listener (Event Delegation) ---
        $('.tab-content').on('click', 'tbody tr', function () {
            if ($(this).find('td[colspan]').length > 0) return; // Ignore loading/error rows

            const gatepassId = $(this).data('gatepass-id');
            if (!gatepassId) { console.warn("Clicked row without data-gatepass-id"); return; }

            $(this).siblings().removeClass('table-active');
            $(this).addClass('table-active');

            currentGatepassId = gatepassId;
            $('#billingDetailForm')[0].reset(); // Reset form first
            $('#detailGatepassId').val(gatepassId);


            fetch('billing.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'get_billing_details', gatepass_id: gatepassId })
            })
                .then(response => {
                    if (!response.ok) {
                        return response.text().then(text => { throw new Error(`HTTP error ${response.status}: ${text}`); });
                    }
                    return response.json();
                })
                .then(res => {
                    if (res.success && res.details) {
                        const details = res.details;
                        // Populate Editable fields
                        $('#detailClientCodeInput').val(details.client_code || '');
                        $('#detailConsigneeInput').val(details.consignee || '');
                        $('#detailEtaInput').val(details.eta || '');
                        $('#detailPortDestinationInput').val(details.port_destination || '');
                        $('#detailHblNoInput').val(details.hbl_no || '');
                        $('#detailMblNoInput').val(details.mbl_no || '');
                        $('#detailShippingLineInput').val(details.shipping_line_forwarder || '');
                        $('#detailDeliveryDate').val(details.delivery_date || '');

                        // Populate Static fields
                        $('#detailShipment').text(details.shipment || '-');
                        $('#detailContainerNumbers').text(details.container_numbers || '-');
                        $('#detailEntryNo').text(details.entry_no || '-');
                        $('#detailSelectivity').text(details.selectivity || '-');

                        // Populate Amount/VAT fields & Format Display
                        $('#vatPercentageInput').val(details.vat_percentage !== null ? parseFloat(details.vat_percentage).toFixed(2) : '12.00'); // Keep VAT plain for input type=number
                        $('#detailThcAmount').val(details.thc_amount !== null ? details.thc_amount : '').trigger('blur'); // Set raw value, trigger blur to format
                        $('#detailForwarderChargesAmount').val(details.forwarder_charges_amount !== null ? details.forwarder_charges_amount : '').trigger('blur');
                        $('#detailContainerDepositAmount').val(details.container_deposit_amount !== null ? details.container_deposit_amount : '').trigger('blur');
                        $('#detailArrastreAmount').val(details.arrastre_amount !== null ? details.arrastre_amount : '').trigger('blur');
                        $('#detailWharfageAmount').val(details.wharfage_amount !== null ? details.wharfage_amount : '').trigger('blur');
                        $('#detailStorageAmount').val(details.storage_amount !== null ? details.storage_amount : '').trigger('blur');
                        $('#detailDemurrageAmount').val(details.demurrage_amount !== null ? details.demurrage_amount : '').trigger('blur');
                        $('#detailDetentionAmount').val(details.detention_amount !== null ? details.detention_amount : '').trigger('blur');

                        $('#detailBillingNotes').val(details.billing_notes || '');

                        calculateTotals(); // Calculate initial total AFTER populating amounts
                        billingDetailModal.show(); // Show the modal

                    } else {
                        Swal.fire('Error', res.message || 'Could not load details.', 'error');
                        currentGatepassId = null;
                    }
                })
                .catch(error => {
                    console.error("Error fetching details:", error);
                    Swal.fire('Fetch Error', 'Could not fetch details: ' + (error.message || error), 'error');
                    currentGatepassId = null;
                });
        });


        // --- Calculate Totals Function ---
        function calculateTotals() {
            // Use the parse function to read potentially formatted numbers
            const arrastre = parseFormattedNumber($('#detailArrastreAmount').val());
            const wharfage = parseFormattedNumber($('#detailWharfageAmount').val());
            const total = arrastre + wharfage;
            // Format the display output
            $('#detailTotalAmount').text(formatNumberWithCommas(total));
        }

        // --- Listeners for Amount Input Formatting ---
        $('#billingDetailModal').on('blur', '.format-currency', function () {
            const rawValue = $(this).val();
            $(this).val(formatNumberWithCommas(rawValue));
        });

        $('#billingDetailModal').on('focus', '.format-currency', function () {
            const formattedValue = $(this).val();
            $(this).val(parseFormattedNumber(formattedValue) || ''); // Show raw number or empty on focus
        });

        // Also apply calculation listener to format-currency inputs
        $('#billingDetailModal').on('input', '.calculation-input.format-currency', calculateTotals);
        // Apply calculation listener to VAT input (not formatted with commas)
        $('#billingDetailModal').on('input', '#vatPercentageInput', calculateTotals);


        // --- Update Button Listener (Attached to form submit) ---
        $('#billingDetailForm').on('submit', function (e) {
            e.preventDefault();
            if (!currentGatepassId) {
                Swal.fire('Error', 'No billing record selected.', 'error');
                return;
            }

            // --- Important: Unformat currency before submitting ---
            $('.format-currency', this).each(function () {
                $(this).val(parseFormattedNumber($(this).val()) || '');
            });

            const formData = new FormData(this);
            formData.append('action', 'update_billing_details');

            // --- Re-format after getting FormData, before fetch potentially finishes ---
            $('.format-currency', this).trigger('blur'); // Trigger blur to re-apply formatting


            fetch('billing.php', {
                method: 'POST',
                body: formData
            })
                .then(response => {
                    if (!response.ok) {
                        return response.text().then(text => { throw new Error(`HTTP error ${response.status}: ${text}`); });
                    }
                    return response.json();
                })
                .then(res => {
                    if (res.success) {
                        showToast(res.message);
                        billingDetailModal.hide();

                        const currentTabButton = $('#billingTabs .nav-link.active');
                        if (currentTabButton.length) {
                            const status = currentTabButton.attr('id').replace('tab-', '');
                            const capitalizedStatus = status.charAt(0).toUpperCase() + status.slice(1);
                            const tablePaneSelector = currentTabButton.attr('data-bs-target');
                            const tableSelector = tablePaneSelector.replace('Pane', '') + 'Table';
                            loadTableData(capitalizedStatus, tableSelector);
                        } else {
                            loadTableData('Finished', '#finishedTable');
                        }

                    } else {
                        Swal.fire('Update Failed', res.message || 'Could not update details.', 'error');
                        // Re-format again in case of error (optional, but good UX)
                        $('.format-currency', '#billingDetailForm').trigger('blur');
                    }
                })
                .catch(error => {
                    console.error('Update Billing Error:', error);
                    Swal.fire('Request Failed', 'Could not save updates: ' + error.message, 'error');
                    // Re-format again in case of error
                    $('.format-currency', '#billingDetailForm').trigger('blur');
                });
        });


        // --- Print Button Listener (Inside Modal) ---
        $('#printBillingBtn').on('click', function () {
            if (!currentGatepassId) {
                Swal.fire('Error', 'Please select a billing record first.', 'error');
                return;
            }
            // Temporarily format numbers for printing before calling print
            $('.format-currency', '#billingDetailForm').each(function () {
                const rawValue = parseFormattedNumber($(this).val());
                $(this).attr('data-formatted-value', formatNumberWithCommas(rawValue)); // Store formatted value if needed by CSS
                $(this).val(formatNumberWithCommas(rawValue)); // Set input value to formatted for print CSS that reads value
            });

            window.print();

            // Optional: Revert to raw numbers after print dialog is closed (might need timeout)
            setTimeout(() => {
                $('.format-currency', '#billingDetailForm').each(function () {
                    // Re-trigger focus/blur could work, or just set raw value
                    $(this).val(parseFormattedNumber($(this).val()) || '');
                });
            }, 500); // Adjust timeout as needed
        });

        // --- Initial Load ---
        loadTableData('Finished', '#finishedTable'); // Load the 'Finished' table by default

    }); // End jQuery ready
</script>

<?php include 'footer.php'; ?>