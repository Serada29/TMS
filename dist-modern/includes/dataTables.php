<script>
    $(document).ready(function () {
        $('#myTable').DataTable({
            responsive: true,
            pageLength: 10
        });
    });
</script>


<?php
// Ensure $response is defined to avoid PHP notices breaking page output
if (!isset($response)) {
    $response = null;
}
?>
<script>
    document.addEventListener("DOMContentLoaded", function () {
        // Safely embed PHP value into JS (null or object)
        const response = <?php echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;

        // If there's no response (null), do nothing
        if (!response) return;

        if (response.status === "success") {
            Swal.fire({
                icon: "success",
                title: "Success",
                text: response.message,
                showConfirmButton: false,
                timer: 2000
            }).then(() => {
                if (response.redirect) {
                    window.location.href = response.redirect;
                }
            });
        } else {
            Swal.fire({
                icon: "error",
                title: "Oops...",
                text: response.message || 'An error occurred.'
            }).then(() => {
                window.history.back();
            });
        }
    });
</script>