<?php
// reports.php

// --- BEGIN BACKEND PHP (AJAX HANDLER) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {

    require_once '../includes/db_connect.php';
    header('Content-Type: application/json; charset=utf-8');

    $action = $_POST['action'];

    // Action to get report data
    if ($action === 'get_report_data') {
        $report_type = $_POST['type'] ?? 'daily'; // daily, monthly, yearly
        $date_value = $_POST['date'] ?? date('Y-m-d');

        if (empty($date_value)) {
            echo json_encode(['success' => false, 'message' => 'No date provided.']);
            exit;
        }

        // Build Date Filter Clause
        $date_clause = "b.booking_date = ?";
        $param_type = "s";
        $param_val = $date_value;

        if ($report_type === 'monthly') {
            // Expecting "YYYY-MM"
            $date_clause = "DATE_FORMAT(b.booking_date, '%Y-%m') = ?";
        } elseif ($report_type === 'yearly') {
            // Expecting "YYYY"
            $date_clause = "DATE_FORMAT(b.booking_date, '%Y') = ?";
        }

        // Fetch all necessary booking details
        $stmt = $conn->prepare("
            SELECT
                b.booking_date, b.booking_time, b.location, b.po_no,
                c.container_no, c.description AS container_desc,
                g.shipment, g.bl_no,
                d.driver_name, d.pahinante_name, d.truck_plate
            FROM
                bookings b
            JOIN
                containers c ON b.container_id = c.id
            JOIN
                drivers d ON b.driver_id = d.id
            JOIN
                gatepass g ON b.gatepass_id = g.id
            WHERE
                $date_clause
            ORDER BY
                b.booking_date ASC,
                -- Sort OTHER TRUCKING last, then by time/driver
                CASE WHEN d.driver_name LIKE '%OTHER TRUCKING%' THEN 1 ELSE 0 END,
                b.booking_time ASC,
                d.driver_name ASC
        ");

        $stmt->bind_param($param_type, $param_val);
        $stmt->execute();
        $result = $stmt->get_result();
        $all_bookings = [];
        while ($row = $result->fetch_assoc()) {
            $all_bookings[] = $row;
        }

        // Separate bookings
        $company_bookings = [];
        $other_trucking_bookings_raw = [];

        foreach ($all_bookings as $booking) {
            if (strpos($booking['driver_name'], 'OTHER TRUCKING') !== false) {
                // Try to extract company name
                $parts = explode('/', $booking['driver_name'], 2);
                $company_name = isset($parts[1]) ? trim($parts[1]) : 'Unknown Other';
                if ($company_name === 'Unknown Other' && strpos($booking['pahinante_name'], 'TRUCKING') !== false) {
                    $company_name = trim($booking['pahinante_name']);
                }

                $other_trucking_bookings_raw[] = array_merge($booking, ['trucking_company' => $company_name]);
            } else {
                $company_bookings[] = $booking;
            }
        }

        // Group other trucking bookings by company
        $other_trucking_grouped = [];
        foreach ($other_trucking_bookings_raw as $booking) {
            $company = $booking['trucking_company'];
            if (!isset($other_trucking_grouped[$company])) {
                $other_trucking_grouped[$company] = [
                    'shipment' => $booking['shipment'],
                    'containers' => []
                ];
            }
            $other_trucking_grouped[$company]['containers'][] = [
                'container_no' => $booking['container_no'],
                'container_desc' => $booking['container_desc']
            ];
        }

        // Calculate Container Summary & BL Summary
        $container_summary = [];
        $bl_summary = []; // Format: ['12X40' => ['BL1', 'BL2']]

        foreach ($all_bookings as $booking) {
            // Basic parsing: Look for patterns like "2X20", "20X40", "12x20"
            if (preg_match('/(\d+)\s*X\s*(\d+)/i', $booking['shipment'], $matches)) {
                $count = intval($matches[1]);
                $size = $matches[2];
                $type = "{$count}X{$size}"; // Standardize type string

                // Container Count
                if (!isset($container_summary[$type])) {
                    $container_summary[$type] = 0;
                }
                $container_summary[$type]++;

                // BL Summary
                if (!isset($bl_summary[$type])) {
                    $bl_summary[$type] = [];
                }
                if (!empty($booking['bl_no']) && !in_array($booking['bl_no'], $bl_summary[$type])) {
                    $bl_summary[$type][] = $booking['bl_no'];
                }

            } else {
                // Fallback
                $type = 'Unknown Size';
                if (!isset($container_summary[$type])) {
                    $container_summary[$type] = 0;
                }
                $container_summary[$type]++;
            }
        }

        echo json_encode([
            'success' => true,
            'company_bookings' => $company_bookings,
            'other_trucking_grouped' => $other_trucking_grouped,
            'container_summary' => $container_summary,
            'bl_summary' => $bl_summary,
            'report_type' => $report_type
        ]);
        exit;
    }

    // --- END BACKEND PHP ---
}
?>

<?php $activePage = 'reports'; ?>
<?php include 'header.php'; ?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/plugins/monthSelect/style.css">

<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0">Delivery Reports</h1>
                <p class="text-muted mb-0">Generate daily, monthly, or yearly delivery summaries.</p>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Report Type</label>
                        <select id="reportType" class="form-select">
                            <option value="daily">Daily</option>
                            <option value="monthly">Monthly</option>
                            <option value="yearly">Yearly</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="reportDate" class="form-label">Select Date/Period</label>
                        <input type="text" id="reportDate" class="form-control flatpickr-input"
                            placeholder="Select date...">
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-header bg-light-subtle d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Report for <span id="reportDateDisplay"
                        class="text-primary"><?php echo date('m/d (l)'); ?></span></h5>
                <button class="btn btn-sm btn-primary" id="copyReportBtn" style="display: none;">
                    <i class="bi bi-clipboard-fill me-1"></i> Copy Report Text
                </button>
            </div>
            <div class="card-body" id="report-container" style="min-height: 300px;">
                <div class="text-center text-muted p-5" id="report-placeholder">
                    <i class="bi bi-calendar-week fs-1"></i>
                    <p class="mt-2">Select a date/period to generate the report.</p>
                </div>
                <pre id="report-output" class="bg-light p-3 rounded"
                    style="white-space: pre-wrap; word-break: break-all; font-size: 0.9rem; display: none;"></pre>
            </div>
        </div>
    </div>
</main>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/plugins/monthSelect/index.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', () => {

        const reportOutputEl = document.getElementById('report-output');
        const reportPlaceholderEl = document.getElementById('report-placeholder');
        const reportDateDisplayEl = document.getElementById('reportDateDisplay');
        const copyReportBtn = document.getElementById('copyReportBtn');
        const reportTypeSelect = document.getElementById('reportType');
        const reportDateInput = document.getElementById('reportDate');

        let fpInstance;

        // --- Format Time (12hr AM/PM) ---
        function formatTime12hr(timeStr) {
            if (!timeStr || timeStr === '-') return '-';
            const parts = timeStr.split(':');
            if (parts.length < 2) return timeStr;
            let hours = parseInt(parts[0], 10);
            let minutes = parts[1];
            const ampm = hours >= 12 ? 'PM' : 'AM';
            hours = hours % 12;
            hours = hours ? hours : 12;
            if (minutes === '00') return `${hours}${ampm}`;
            return `${hours}:${minutes}${ampm}`;
        }

        // --- Initialize Flatpickr based on Type ---
        function initFlatpickr(type) {
            if (fpInstance) fpInstance.destroy();

            let config = {
                defaultDate: "today",
                onChange: function (selectedDates, dateStr, instance) {
                    if (selectedDates.length > 0 || type === 'yearly') {
                        fetchAndDisplayReport(dateStr, type);
                    }
                }
            };

            if (type === 'daily') {
                config.dateFormat = "Y-m-d";
            } else if (type === 'monthly') {
                config.plugins = [
                    new flatpickr.plugins.monthSelect({
                        shorthand: true,
                        dateFormat: "Y-m",
                        altFormat: "F Y",
                        theme: "light"
                    })
                ];
            } else if (type === 'yearly') {
                config.dateFormat = "Y";
            }

            if (type === 'yearly') {
                // Manual Input for Year
                reportDateInput.type = 'number';
                reportDateInput.value = new Date().getFullYear();
                reportDateInput.placeholder = "Enter Year (e.g. 2024)";
                reportDateInput.classList.remove('flatpickr-input');
                reportDateInput.readOnly = false;

                reportDateInput.onchange = () => fetchAndDisplayReport(reportDateInput.value, 'yearly');
            } else {
                reportDateInput.type = 'text';
                reportDateInput.readOnly = true;
                fpInstance = flatpickr("#reportDate", config);
            }
        }

        // --- Handle Type Change ---
        reportTypeSelect.addEventListener('change', function () {
            initFlatpickr(this.value);
            // Trigger fetch for current value if valid
            const val = reportDateInput.value;
            if (val) fetchAndDisplayReport(val, this.value);
        });


        // --- Fetch and Display Report Data ---
        function fetchAndDisplayReport(dateStr, type) {
            if (!dateStr) return;

            // Update Header Display
            reportDateDisplayEl.textContent = dateStr;

            // Show loading
            reportPlaceholderEl.innerHTML = `
            <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>
            <p class="mt-2">Loading...</p>`;
            reportPlaceholderEl.style.display = 'block';
            reportOutputEl.style.display = 'none';
            copyReportBtn.style.display = 'none';

            fetch('reports.php', {
                method: 'POST',
                body: new URLSearchParams({
                    action: 'get_report_data',
                    date: dateStr,
                    type: type
                })
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        const reportText = formatReportText(data, dateStr, type);
                        reportOutputEl.textContent = reportText;
                        reportPlaceholderEl.style.display = 'none';
                        reportOutputEl.style.display = 'block';
                        copyReportBtn.style.display = 'block';
                    } else {
                        throw new Error(data.message);
                    }
                })
                .catch(error => {
                    reportPlaceholderEl.innerHTML = `<p class="text-danger">Error: ${error.message}</p>`;
                });
        }

        // --- Format the final report string ---
        function formatReportText(data, dateStr, type) {
            let titleDate = dateStr;
            if (type === 'daily') {
                const d = new Date(dateStr);
                titleDate = d.toLocaleDateString('en-US', { month: '2-digit', day: '2-digit', weekday: 'long' }).toUpperCase();
                // Reformat to "10/26 ( SATURDAY )"
                let parts = titleDate.split(', ');
                if (parts.length === 2) titleDate = `${parts[1]} ( ${parts[0]} )`;
            } else if (type === 'monthly') {
                // dateStr is YYYY-MM
                const [y, m] = dateStr.split('-');
                const d = new Date(y, m - 1);
                titleDate = d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }).toUpperCase();
            }

            let output = `Summary of delivery ${type === 'daily' ? 'today' : 'for'} ${titleDate}\n\n\n`;

            // Company Bookings
            data.company_bookings.forEach(booking => {
                let descrLine = booking.shipment || '';
                if (booking.container_desc) {
                    descrLine += ` ( ${booking.container_desc} )`;
                }

                // For monthly/yearly, maybe show date?
                let datePrefix = '';
                if (type !== 'daily') {
                    datePrefix = `[${booking.booking_date}] `;
                }

                output += `CN#  : ${booking.container_no || ''}\n`;
                output += `TIME : ${datePrefix}${formatTime12hr(booking.booking_time)}\n`;
                output += `DESCR: ${descrLine}\n`;
                output += `LOC  : ${booking.location || ''}\n`;
                output += `PN#  : ${booking.truck_plate || ''} (${booking.driver_name || ''}/${booking.pahinante_name || ''} )\n`;
                output += `PO#  : ${booking.po_no || ''}\n\n\n`;
            });

            // Other Trucking Bookings
            if (Object.keys(data.other_trucking_grouped).length > 0) {
                output += `OTHER TRUCKING\n\n`;
                for (const company in data.other_trucking_grouped) {
                    const group = data.other_trucking_grouped[company];
                    output += `( ${company.toUpperCase()} )\n\n`;
                    output += `${group.shipment || 'N/A Shipment'}\n`;
                    group.containers.forEach(container => {
                        let containerLine = container.container_no || 'N/A Container';
                        if (container.container_desc) {
                            containerLine += ` - (${container.container_desc})`;
                        }
                        output += `${containerLine}\n`;
                    });
                    output += '\n\n';
                }
            }

            // Container Summary
            let summaryParts = [];
            if (data.container_summary && Object.keys(data.container_summary).length > 0) {
                const sortedTypes = Object.keys(data.container_summary).sort((a, b) => {
                    const matchA = a.match(/(\d+)X(\d+)/);
                    const matchB = b.match(/(\d+)X(\d+)/);
                    if (matchA && matchB) {
                        return parseInt(matchA[2]) - parseInt(matchB[2]) || parseInt(matchA[1]) - parseInt(matchB[1]);
                    }
                    return a.localeCompare(b);
                });

                sortedTypes.forEach(type => {
                    summaryParts.push(`${type} = ${data.container_summary[type]}`);
                });
            }

            if (summaryParts.length > 0) {
                output += summaryParts.join(', ');
            } else {
                output += 'No container summary available.';
            }

            // BL Summary (New Requirement)
            // Format: 12x40 = 257610604, 1X40 = 257127829
            output += '\n\n'; // Spacing
            let blParts = [];
            if (data.bl_summary && Object.keys(data.bl_summary).length > 0) {
                // Use same sort order as container summary
                const sortedTypes = Object.keys(data.bl_summary).sort((a, b) => {
                    const matchA = a.match(/(\d+)X(\d+)/);
                    const matchB = b.match(/(\d+)X(\d+)/);
                    if (matchA && matchB) {
                        return parseInt(matchA[2]) - parseInt(matchB[2]) || parseInt(matchA[1]) - parseInt(matchB[1]);
                    }
                    return a.localeCompare(b);
                });

                sortedTypes.forEach(type => {
                    const bls = data.bl_summary[type];
                    if (bls && bls.length > 0) {
                        blParts.push(`${type} = ${bls.join(', ')}`);
                    }
                });
            }

            if (blParts.length > 0) {
                output += blParts.join(', ');
            }

            return output.trim();
        }

        // --- Copy Button ---
        copyReportBtn.addEventListener('click', () => {
            const textToCopy = reportOutputEl.textContent;
            if (!textToCopy) return;

            navigator.clipboard.writeText(textToCopy).then(() => {
                copyReportBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i> Copied!';
                copyReportBtn.classList.remove('btn-primary');
                copyReportBtn.classList.add('btn-success');
                setTimeout(() => {
                    copyReportBtn.innerHTML = '<i class="bi bi-clipboard-fill me-1"></i> Copy Report Text';
                    copyReportBtn.classList.remove('btn-success');
                    copyReportBtn.classList.add('btn-primary');
                }, 2000);
            });
        });

        // --- Initial Load ---
        initFlatpickr('daily');
        fetchAndDisplayReport(new Date().toISOString().split('T')[0], 'daily');

    });
</script>