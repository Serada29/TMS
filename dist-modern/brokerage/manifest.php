<?php
// manifest.php
// --- BEGIN BACKEND PHP (AJAX HANDLER) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {

    require_once '../includes/db_connect.php';
    header('Content-Type: application/json; charset=utf-8');

    $action = $_POST['action'];

    // Action to get manifests for a specific date
    if ($action === 'get_manifests') {
        $date = $_POST['date'] ?? '';

        if (empty($date)) {
            echo json_encode(['success' => false, 'message' => 'No date provided.']);
            exit;
        }

        // MODIFIED: Added d.description AS container_description AND added filter for driver_name
        $stmt = $conn->prepare("
            SELECT
                b.booking_time, b.location, b.po_no, b.empty_location, b.empty_container_no,
                c.container_no, c.reference AS container_reference,
                c.description AS container_description, -- Added this line
                g.shipment,
                d.driver_name, d.pahinante_name, d.driver_license, d.driver_contact, d.truck_plate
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
                AND d.driver_name NOT LIKE '%OTHER TRUCKING%' -- <<< ADDED THIS LINE TO EXCLUDE
            ORDER BY
                b.booking_time ASC, d.driver_name ASC
        ");
        // <<<< END OF MODIFIED QUERY >>>>

        $stmt->bind_param("s", $date);
        $stmt->execute();
        $result = $stmt->get_result();
        $bookings = [];
        while ($row = $result->fetch_assoc()) {
            $bookings[] = $row;
        }

        echo json_encode(['success' => true, 'bookings' => $bookings]);
        exit;
    }

    // --- END BACKEND PHP ---
}
?>

<?php $activePage = 'manifest'; ?>
<?php include 'header.php'; ?>

<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0">Manifest</h1>
                <p class="text-muted mb-0">Select a date to view and copy manifest details.</p>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-4 col-xl-3 mb-4 mb-lg-0">
                <div class="card shadow-sm border-0 rounded-4">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center"
                         id="calendarHeader"
                         data-bs-toggle="collapse"
                         data-bs-target="#calendarCollapse"
                         aria-expanded="true"
                         aria-controls="calendarCollapse"
                         style="cursor: pointer;">
                        <h5 class="mb-0">Select Date</h5>
                        <i class="bi bi-chevron-down" id="calendarChevron"></i>
                    </div>
                    <div class="collapse show" id="calendarCollapse">
                        <div class="card-body">
                            <input type="text" id="bookingCalendar" class="form-control">
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-8 col-xl-9">
                <div class="card shadow-sm border-0 rounded-4">
                    <div class="card-header bg-light-subtle d-flex justify-content-between align-items-center">
                         <h5 class="mb-0">Manifest Details for <span id="selectedDateText" class="text-primary"><?php echo date('F j, Y'); ?></span></h5>
                         <button class="btn btn-sm btn-primary" id="copyAllBtn" style="display: none;">
                            <i class="bi bi-clipboard-fill me-1"></i> Copy All
                         </button>
                    </div>
                    <div class="card-body" id="manifest-container" style="min-height: 300px;">

                        <div class="text-center text-muted p-5" id="manifest-placeholder">
                            <i class="bi bi-calendar-week fs-1"></i>
                            <p class="mt-2">Select a date from the calendar to load bookings.</p>
                        </div>

                        <pre id="manifest-output" class="bg-light p-3 rounded" style="white-space: pre-wrap; word-break: break-all; font-size: 0.9rem; display: none;"></pre>

                    </div>
                </div>
            </div>
        </div>

    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', () => {

    const manifestOutput = document.getElementById('manifest-output');
    const manifestPlaceholder = document.getElementById('manifest-placeholder');
    const selectedDateText = document.getElementById('selectedDateText');
    const copyAllBtn = document.getElementById('copyAllBtn');

    /**
     * Formats a date object or string into YYYY-MM-DD
     */
    function formatDbDate(date) {
        const d = new Date(date);
        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    /**
     * Formats a date object or string into "Month D, YYYY"
     */
    function formatDisplayDate(date) {
         return new Date(date).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'long',
            day: 'numeric'
        });
    }

    /**
     * Converts 24-hour time string (e.g., "17:00") to 12-hour format (e.g., "5PM" or "5:30PM")
     */
    function formatTime12hr(timeStr) {
        if (!timeStr) return ''; // Return empty string if no time

        const parts = timeStr.split(':');
        if (parts.length < 2) return timeStr; // Return original if not in expected format

        let hours = parseInt(parts[0], 10);
        let minutes = parts[1];

        const ampm = hours >= 12 ? 'PM' : 'AM';

        hours = hours % 12;
        hours = hours ? hours : 12; // The hour '0' should be '12'

        // If minutes are '00', just show the hour + AM/PM (e.g., "5PM")
        if (minutes === '00') {
            return `${hours}${ampm}`;
        }

        // If minutes are not '00', include them (e.g., "5:30PM")
        return `${hours}:${minutes}${ampm}`;
    }

    /**
     * Fetches manifest data from the server for a given date
     */
    function fetchManifests(dateStr) {
        const dbDate = formatDbDate(dateStr);
        selectedDateText.textContent = formatDisplayDate(dateStr);

        // Show loading state
        manifestPlaceholder.innerHTML = `
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-2">Loading bookings for ${formatDisplayDate(dateStr)}...</p>`;
        manifestPlaceholder.style.display = 'block';
        manifestOutput.style.display = 'none';
        copyAllBtn.style.display = 'none';


        fetch('manifest.php', {
            method: 'POST',
            body: new URLSearchParams({
                action: 'get_manifests',
                date: dbDate
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success && data.bookings.length > 0) {

                let combinedText = '';
                data.bookings.forEach((booking, index) => {

                    // *** MODIFIED: Text block format changed ***
                    const manifestText = `DP : ( ${booking.driver_name || ''} / ${booking.pahinante_name || ''} )
CN#  : ${booking.container_no || ''}
EMPTY CN# : ${booking.empty_container_no || ''}
EMPTY LOC : ${booking.empty_location || ''}
PN#  : ${booking.truck_plate || ''}
DL :  ${booking.driver_license || ''}
CN :  ${booking.driver_contact || ''}
CR :  ${booking.container_reference || ''}`;
                    // *** END OF MODIFICATION ***

                    combinedText += manifestText;

                    // Add separator if it's not the last item
                    if (index < data.bookings.length - 1) {
                        combinedText += '\n\n---------------------------\n\n';
                    }
                });

                // Set the text content of the <pre> block
                manifestOutput.textContent = combinedText;

                // Show the output and hide the placeholder
                manifestPlaceholder.style.display = 'none';
                manifestOutput.style.display = 'block';
                copyAllBtn.style.display = 'block';

            } else {
                 // No bookings found
                 manifestPlaceholder.innerHTML = `
                    <i class="bi bi-calendar-x fs-1"></i>
                    <p class="mt-2">No bookings found for ${formatDisplayDate(dateStr)}.</p>`;
                 manifestPlaceholder.style.display = 'block';
                 manifestOutput.style.display = 'none';
                 copyAllBtn.style.display = 'none';
            }
        })
        .catch(error => {
            console.error('Error fetching manifests:', error);
            manifestPlaceholder.innerHTML = `
                <i class="bi bi-exclamation-triangle-fill text-danger fs-1"></i>
                <p class="mt-2 text-danger">Failed to load data. Please try again.</p>`;
            manifestPlaceholder.style.display = 'block';
            manifestOutput.style.display = 'none';
            copyAllBtn.style.display = 'none';
        });
    }


    // Click listener for the "Copy All" button
    copyAllBtn.addEventListener('click', () => {
        const textToCopy = manifestOutput.textContent;

        if (!textToCopy) {
            Swal.fire('Nothing to copy', 'There is no manifest text.', 'info');
            return;
        }

        navigator.clipboard.writeText(textToCopy).then(() => {
            // Success feedback
            copyAllBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i> Copied!';
            copyAllBtn.classList.remove('btn-primary');
            copyAllBtn.classList.add('btn-success');

            setTimeout(() => {
                copyAllBtn.innerHTML = '<i class="bi bi-clipboard-fill me-1"></i> Copy All';
                copyAllBtn.classList.remove('btn-success');
                copyAllBtn.classList.add('btn-primary');
            }, 2000);

        }).catch(err => {
            console.error('Failed to copy text: ', err);
            Swal.fire('Error', 'Failed to copy text. Please try again.', 'error');
        });
    });


    /**
     * Handles the Bootstrap collapse event for the calendar chevron
     */
    const calendarCollapse = document.getElementById('calendarCollapse');
    const calendarChevron = document.getElementById('calendarChevron');

    calendarCollapse.addEventListener('shown.bs.collapse', () => {
        calendarChevron.classList.remove('bi-chevron-down');
        calendarChevron.classList.add('bi-chevron-up');
    });

    calendarCollapse.addEventListener('hidden.bs.collapse', () => {
        calendarChevron.classList.remove('bi-chevron-up');
        calendarChevron.classList.add('bi-chevron-down');
    });

    /**
     * Initialize Flatpickr calendar
     */
    const fp = flatpickr("#bookingCalendar", {
        inline: true,          // Show the calendar inline
        defaultDate: "today",  // Default to today's date
        onChange: function(selectedDates, dateStr, instance) {
            // Make sure dateStr is a valid YYYY-MM-DD string
             if (selectedDates.length > 0 && dateStr) {
                if (/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) {
                     fetchManifests(dateStr);
                } else {
                     if(selectedDates[0]) {
                          const formattedDate = instance.formatDate(selectedDates[0], "Y-m-d");
                          fetchManifests(formattedDate);
                     } else {
                           console.error("Invalid date selected or formatted:", dateStr);
                           Swal.fire('Error', 'Invalid date selected.', 'error');
                     }
                }
            } else if (selectedDates.length > 0) {
                 const formattedDate = instance.formatDate(selectedDates[0], "Y-m-d");
                 fetchManifests(formattedDate);
            }
        }
    });


    // Manually trigger fetch for today's date on initial load
    const initialDate = fp.selectedDates.length > 0 ? fp.formatDate(fp.selectedDates[0], "Y-m-d") : new Date().toISOString().split('T')[0];
    fetchManifests(initialDate);


    // --- End of DOMContentLoaded ---
});
</script>
<?php include 'footer.php'; ?>