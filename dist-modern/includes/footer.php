<div aria-live="polite" aria-atomic="true" class="position-fixed top-0 end-0 p-3" style="z-index: 11">
    <div id="toast-container"></div>
</div>




<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- Bootstrap Bundle JS (includes Popper) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- Hamburger Menu Toggle Script -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    const toggleButton = document.querySelector('[data-sidebar-toggle]');
    const wrapper = document.getElementById('admin-wrapper');

    if (toggleButton && wrapper) {
        // Set initial state from localStorage
        const isCollapsed = localStorage.getItem('sidebar-collapsed') === 'true';
        if (isCollapsed) {
            wrapper.classList.add('sidebar-collapsed');
            toggleButton.classList.add('is-active');
        }

        // Attach click listener
        toggleButton.addEventListener('click', () => {
            const isCurrentlyCollapsed = wrapper.classList.contains('sidebar-collapsed');
            
            if (isCurrentlyCollapsed) {
                wrapper.classList.remove('sidebar-collapsed');
                toggleButton.classList.remove('is-active');
                localStorage.setItem('sidebar-collapsed', 'false');
            } else {
                wrapper.classList.add('sidebar-collapsed');
                toggleButton.classList.add('is-active');
                localStorage.setItem('sidebar-collapsed', 'true');
            }
        });
    }
});
</script>

</body>
<?php include('dataTables.php'); ?>
<script> 

</html>