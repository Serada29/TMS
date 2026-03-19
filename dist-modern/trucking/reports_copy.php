<?php
// reports.php

// --- BEGIN BACKEND PHP (AJAX HANDLER) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    
    require_once '../includes/db_connect.php';
    header('Content-Type: application/json; charset=utf-8');

    $action = $_POST['action'];

    // Action to get report data for a specific date
    if ($action === 'get_report_data') {
        $report_date = $_POST['date'] ?? date('Y-m-d');

        if (empty($report_date)) {
            echo json_encode(['success' => false, 'message' => 'No date provided.']);
            exit;
        }

        // Fetch all necessary booking details for the selected date
        $stmt = $conn->prepare("
            SELECT
                b.booking_time, b.location, b.po_no,
                c.container_no, c.description AS container_desc,
                g.shipment,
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
                b.booking_date = ?
            ORDER BY
                -- Sort OTHER TRUCKING last, then by time/driver
                CASE WHEN d.driver_name LIKE '%OTHER TRUCKING%' THEN 1 ELSE 0 END,
                b.booking_time ASC,
                d.driver_name ASC
        ");
        
        $stmt->bind_param("s", $report_date);
        $stmt->execute();
        $result = $stmt->get_result();
        $all_bookings = [];
        while ($row = $result->fetch_assoc()) {
            $all_bookings[] = $row;
        }

        // Separate bookings
        $company_bookings = [];
        $other_trucking_bookings_raw = []; // Temporary array before grouping
        
        foreach ($all_bookings as $booking) {
            if (strpos($booking['driver_name'], 'OTHER TRUCKING') !== false) {
                 // Try to extract company name (assuming format like "OTHER TRUCKING / COMPANY NAME")
                 $parts = explode('/', $booking['driver_name'], 2);
                 $company_name = isset($parts[1]) ? trim($parts[1]) : 'Unknown Other';
                 // Use pahinante name if driver name doesn't have slash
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
        foreach($other_trucking_bookings_raw as $booking) {
            $company = $booking['trucking_company'];
            if (!isset($other_trucking_grouped[$company])) {
                 $other_trucking_grouped[$company] = [
                     'shipment' => $booking['shipment'], // Assuming one shipment type per company per day for simplicity
                     'containers' => []
                 ];
            }
            $other_trucking_grouped[$company]['containers'][] = [
                'container_no' => $booking['container_no'],
                'container_desc' => $booking['container_desc']
            ];
        }

        // Calculate Container Summary (using all_bookings before separation)
        $container_summary = [];
        foreach ($all_bookings as $booking) {
             // Basic parsing: Look for patterns like "2X20", "20X40", "12x20"
             if (preg_match('/(\d+)\s*X\s*(\d+)/i', $booking['shipment'], $matches)) {
                 $count = intval($matches[1]);
                 $size = $matches[2]; // e.g., "20" or "40"
                 $type = "{$count}X{$size}"; // Reconstruct "2X20" or "20X40"
                 
                 if (!isset($container_summary[$type])) {
                     $container_summary[$type] = 0;
                 }
                 // IMPORTANT: Assume each booking represents ONE container movement despite shipment desc like "2X20"
                 // If a shipment "2X20" actually implies *two* container movements in a single booking row, this logic needs adjustment.
                 // Current logic counts each booking row as one instance of the described type.
                 $container_summary[$type]++; 

             } else {
                 // Fallback if no pattern match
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
            'container_summary' => $container_summary
        ]);
        exit;
    }

    // --- END BACKEND PHP ---
}
?>

<?php $activePage = 'reports'; ?>
<?php include 'header.php'; ?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

        <main class="admin-main">
            <div class="container-fluid p-4 p-lg-5">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="h3 mb-0">Daily Delivery Report</h1>
                        <p class="text-muted mb-0">Generate a summary of deliveries for a selected date.</p>
                    </div>
                     </div>

                 <div class="card shadow-sm border-0 mb-4">
                    <div class="card-body">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label for="reportDate" class="form-label">Select Report Date</label>
                                <input type="text" id="reportDate" class="form-control flatpickr-input" placeholder="Select date...">
                            </div>
                             <div class="col-md-7">
                                </div>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm border-0">
                     <div class="card-header bg-light-subtle d-flex justify-content-between align-items-center">
                         <h5 class="mb-0">Report for <span id="reportDateDisplay" class="text-primary"><?php echo date('m/d (l)'); ?></span></h5>
                         <button class="btn btn-sm btn-primary" id="copyReportBtn" style="display: none;">
                            <i class="bi bi-clipboard-fill me-1"></i> Copy Report Text
                         </button>
                    </div>
                    <div class="card-body" id="report-container" style="min-height: 300px;">
                        <div class="text-center text-muted p-5" id="report-placeholder">
                            <i class="bi bi-calendar-week fs-1"></i>
                            <p class="mt-2">Select a date to generate the report.</p>
                        </div>
                        <pre id="report-output" class="bg-light p-3 rounded" style="white-space: pre-wrap; word-break: break-all; font-size: 0.9rem; display: none;"></pre>
                    </div>
                </div>
            </div>
        </main>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
document.addEventListener('DOMContentLoaded', () => {

    const reportOutputEl = document.getElementById('report-output');
    const reportPlaceholderEl = document.getElementById('report-placeholder');
    const reportDateDisplayEl = document.getElementById('reportDateDisplay');
    const copyReportBtn = document.getElementById('copyReportBtn');

    // --- Format Currency (Not strictly needed here, but good utility) ---
    function formatCurrency(num) {
        return '₱ ' + parseFloat(num).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }
    
    // --- Format Date for Header (MM/DD (DAY)) ---
    function formatHeaderDate(date) {
        if (!date) return '';
        const options = { month: '2-digit', day: '2-digit', weekday: 'long' };
        let formatted = date.toLocaleDateString('en-US', options).toUpperCase();
        // Extract parts and reformat: "SATURDAY, 10/26" -> "10/26 ( SATURDAY )"
        let parts = formatted.split(', ');
        if (parts.length === 2) {
             return `${parts[1]} ( ${parts[0]} )`;
        }
        return formatted; // Fallback
    }

    // --- Format Time (12hr AM/PM) ---
    function formatTime12hr(timeStr) {
        if (!timeStr || timeStr === '-') return '-'; // Handle explicit '-'
        const parts = timeStr.split(':');
        if (parts.length < 2) return timeStr; 
        let hours = parseInt(parts[0], 10);
        let minutes = parts[1];
        const ampm = hours >= 12 ? 'PM' : 'AM';
        hours = hours % 12;
        hours = hours ? hours : 12; // 0 hour = 12 AM
        if (minutes === '00') return `${hours}${ampm}`;
        return `${hours}:${minutes}${ampm}`;
    }


    // --- Fetch and Display Report Data ---
    function fetchAndDisplayReport(dateStr) {
        if (!dateStr) {
             reportPlaceholderEl.innerHTML = `<i class="bi bi-calendar-x fs-1"></i><p class="mt-2">Please select a valid date.</p>`;
             reportPlaceholderEl.style.display = 'block';
             reportOutputEl.style.display = 'none';
             copyReportBtn.style.display = 'none';
             reportDateDisplayEl.textContent = 'Invalid Date';
            return;
        }

        const reportDate = new Date(dateStr + 'T00:00:00'); // Ensure correct date object
        reportDateDisplayEl.textContent = formatHeaderDate(reportDate);

        // Show loading state
        reportPlaceholderEl.innerHTML = `
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-2">Loading report for ${dateStr}...</p>`;
        reportPlaceholderEl.style.display = 'block';
        reportOutputEl.style.display = 'none';
        copyReportBtn.style.display = 'none';

        fetch('reports.php', {
            method: 'POST',
            body: new URLSearchParams({
                action: 'get_report_data',
                date: dateStr
            })
        })
        .then(response => {
            if (!response.ok) {
                 return response.text().then(text => { throw new Error(`HTTP error ${response.status}: ${text}`) });
            }
            return response.json();
         })
        .then(data => {
            if (data.success) {
                const reportText = formatReportText(data, reportDate);
                reportOutputEl.textContent = reportText;
                reportPlaceholderEl.style.display = 'none';
                reportOutputEl.style.display = 'block';
                copyReportBtn.style.display = 'block'; // Show copy button only if data is loaded
            } else {
                throw new Error(data.message || 'Failed to load report data.');
            }
        })
        .catch(error => {
            console.error('Error fetching report:', error);
            reportPlaceholderEl.innerHTML = `
                <i class="bi bi-exclamation-triangle-fill text-danger fs-1"></i>
                <p class="mt-2 text-danger">Failed to load report. ${error.message}</p>`;
            reportPlaceholderEl.style.display = 'block';
            reportOutputEl.style.display = 'none';
            copyReportBtn.style.display = 'none';
        });
    }

    // --- Format the final report string ---
    function formatReportText(data, dateObject) {
        let output = `Summary of delivery today ${formatHeaderDate(dateObject)}\n\n\n`;

        // Company Bookings
        data.company_bookings.forEach(booking => {
            let descrLine = booking.shipment || '';
            if (booking.container_desc) {
                descrLine += ` ( ${booking.container_desc} )`;
            }
            output += `CN#  : ${booking.container_no || ''}\n`;
            output += `TIME : ${formatTime12hr(booking.booking_time)}\n`;
            output += `DESCR: ${descrLine}\n`;
            output += `LOC  : ${booking.location || ''}\n`;
            output += `PN#  : ${booking.truck_plate || ''} (${booking.driver_name || ''}/${booking.pahinante_name || ''} )\n`;
            output += `PO#  : ${booking.po_no || ''}\n\n\n`; // Add extra newline
        });

        // Other Trucking Bookings
        if (Object.keys(data.other_trucking_grouped).length > 0) {
            output += `OTHER TRUCKING\n\n`;
            for (const company in data.other_trucking_grouped) {
                const group = data.other_trucking_grouped[company];
                output += `( ${company.toUpperCase()} )\n\n`; // Use extracted company name
                output += `${group.shipment || 'N/A Shipment'}\n`;
                group.containers.forEach(container => {
                     let containerLine = container.container_no || 'N/A Container';
                     if (container.container_desc) {
                         containerLine += ` - (${container.container_desc})`;
                     }
                     output += `${containerLine}\n`;
                });
                output += '\n\n'; // Add extra newline between companies
            }
        }

        // Container Summary
        let summaryParts = [];
        if (data.container_summary && Object.keys(data.container_summary).length > 0) {
             // Sort keys if needed, e.g., numerically by size
             const sortedTypes = Object.keys(data.container_summary).sort((a, b) => {
                 const matchA = a.match(/(\d+)X(\d+)/);
                 const matchB = b.match(/(\d+)X(\d+)/);
                 if (matchA && matchB) {
                      return parseInt(matchA[2]) - parseInt(matchB[2]) || parseInt(matchA[1]) - parseInt(matchB[1]);
                 }
                 return a.localeCompare(b); // Fallback sort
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

        return output.trim(); // Trim trailing newlines
    }

    // --- Initialize Flatpickr ---
    const fp = flatpickr("#reportDate", {
        dateFormat: "Y-m-d",
        defaultDate: "today",
        onChange: function(selectedDates, dateStr, instance) {
            if (selectedDates.length > 0) {
                fetchAndDisplayReport(dateStr);
            }
        }
    });

    // --- Copy Button ---
    copyReportBtn.addEventListener('click', () => {
        const textToCopy = reportOutputEl.textContent;
        if (!textToCopy) {
            Swal.fire('Nothing to copy', 'Report text is empty.', 'info');
            return;
        }

        navigator.clipboard.writeText(textToCopy).then(() => {
            copyReportBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i> Copied!';
            copyReportBtn.classList.remove('btn-primary');
            copyReportBtn.classList.add('btn-success');
            setTimeout(() => {
                copyReportBtn.innerHTML = '<i class="bi bi-clipboard-fill me-1"></i> Copy Report Text';
                copyReportBtn.classList.remove('btn-success');
                copyReportBtn.classList.add('btn-primary');
            }, 2000);
        }).catch(err => {
            console.error('Failed to copy text: ', err);
            Swal.fire('Error', 'Failed to copy text. Please try again.', 'error');
        });
    });

    // --- Initial Load ---
    fetchAndDisplayReport(fp.formatDate(new Date(), "Y-m-d")); // Load today's report initially

});
</script>