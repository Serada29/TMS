<?php
require_once '../includes/db_connect.php';

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ADD USER
    if ($action === 'add_user') {
        $fullname = $_POST['fullname'];
        $email = $_POST['email'];
        $role = $_POST['role'];
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

        $stmt = $conn->prepare("INSERT INTO users (fullname, email, password, role, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->bind_param("ssss", $fullname, $email, $password, $role);
        $stmt->execute();

        echo json_encode(['success' => true, 'message' => 'User added successfully']);
        exit;
    }

    // UPDATE USER
    if ($action === 'update_user') {
        $id = $_POST['id'];
        $fullname = $_POST['fullname'];
        $email = $_POST['email'];
        $role = $_POST['role'];
        $password = $_POST['password'];

        if (!empty($password)) {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET fullname=?, email=?, role=?, password=? WHERE id=?");
            $stmt->bind_param("ssssi", $fullname, $email, $role, $hashed, $id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET fullname=?, email=?, role=? WHERE id=?");
            $stmt->bind_param("sssi", $fullname, $email, $role, $id);
        }

        $stmt->execute();
        echo json_encode(['success' => true, 'message' => 'User updated successfully']);
        exit;
    }

    // DELETE USER
    if ($action === 'delete_user') {
        $id = $_POST['id'];
        $stmt = $conn->prepare("DELETE FROM users WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();

        echo json_encode(['success' => true, 'message' => 'User deleted successfully']);
        exit;
    }

    // GET USER
    if ($action === 'get_user') {
        $id = $_POST['id'];
        $stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();

        echo json_encode(['success' => true, 'user' => $result]);
        exit;
    }
}
?>

<?php include '../includes/header.php'; ?>
<main class="admin-main">
    <div class="container-fluid p-4 p-lg-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4>User Management</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#basicModal">
                Add User
            </button>
        </div>

        <div class="card shadow border-0 rounded-4">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0">User List</h5>
                <i class="bi bi-people-fill fs-4"></i>
            </div>
            <div class="card-body">
                <table id="myTable" class="table align-middle table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Created At</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $result = $conn->query("SELECT * FROM users ORDER BY id DESC");
                        while ($row = $result->fetch_assoc()) {
                            echo "
                            <tr>
                                <td>{$row['id']}</td>
                                <td>{$row['fullname']}</td>
                                <td>{$row['email']}</td>
                                <td class='text-uppercase'>{$row['role']}</td>
                                <td>" . date('M d, Y', strtotime($row['created_at'])) . "</td>
                                <td class='text-center'>
                                    <button class='btn btn-sm btn-warning editUserBtn' data-id='{$row['id']}'><i class='bi bi-pencil-square'></i></button>
                                    <button class='btn btn-sm btn-danger deleteUserBtn' data-id='{$row['id']}'><i class='bi bi-trash'></i></button>
                                </td>
                            </tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<!-- ADD USER MODAL -->
<div class="modal fade" id="basicModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="addUserForm">
                <div class="modal-header">
                    <h5 class="modal-title">Add New User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Full Name</label>
                        <input type="text" class="form-control" name="fullname" required>
                    </div>
                    <div class="mb-3"><label class="form-label">Email</label>
                        <input type="email" class="form-control" name="email" required>
                    </div>
                    <div class="mb-3"><label class="form-label">Password</label>
                        <input type="password" class="form-control" name="password" required>
                    </div>
                    <div class="mb-3"><label class="form-label">Role</label>
                        <select class="form-select" name="role" required>
                            <option value="">Select Role</option>
                            <option value="admin">Admin</option>
                            <option value="trucking">Trucking</option>
                            <option value="accounting">Accounting</option>
                            <option value="brokerage">Brokerage</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-success" id="saveUser">Add User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- EDIT USER MODAL -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="editUserForm">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Edit User</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="editUserId">
                    <div class="mb-3"><label class="form-label">Full Name</label>
                        <input type="text" class="form-control" id="editFullname" name="fullname" required>
                    </div>
                    <div class="mb-3"><label class="form-label">Email</label>
                        <input type="email" class="form-control" id="editEmail" name="email" required>
                    </div>
                    <div class="mb-3"><label class="form-label">Password (leave blank to keep current)</label>
                        <input type="password" class="form-control" id="editPassword" name="password">
                    </div>
                    <div class="mb-3"><label class="form-label">Role</label>
                        <select class="form-select" id="editRole" name="role" required>
                            <option value="admin">Admin</option>
                            <option value="trucking">Trucking</option>
                            <option value="accounting">Accounting</option>
                            <option value="brokerage">Brokerage</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="updateUser">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        // ADD USER
        document.getElementById('saveUser').addEventListener('click', () => {
            const form = document.getElementById('addUserForm');
            const data = new FormData(form);
            data.append('action', 'add_user');

            fetch('accounts.php', { method: 'POST', body: data })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        Swal.fire('Success', res.message, 'success');
                        setTimeout(() => location.reload(), 1200);
                    }
                });
        });

        // EDIT USER (open modal)
        document.querySelectorAll('.editUserBtn').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = btn.getAttribute('data-id');
                const data = new FormData();
                data.append('action', 'get_user');
                data.append('id', id);

                fetch('accounts.php', { method: 'POST', body: data })
                    .then(r => r.json())
                    .then(res => {
                        if (res.success) {
                            const u = res.user;
                            document.getElementById('editUserId').value = u.id;
                            document.getElementById('editFullname').value = u.fullname;
                            document.getElementById('editEmail').value = u.email;
                            document.getElementById('editRole').value = u.role;
                            document.getElementById('editPassword').value = '';
                            new bootstrap.Modal(document.getElementById('editUserModal')).show();
                        }
                    });
            });
        });

        // UPDATE USER
        document.getElementById('updateUser').addEventListener('click', () => {
            const form = document.getElementById('editUserForm');
            const data = new FormData(form);
            data.append('action', 'update_user');

            fetch('accounts.php', { method: 'POST', body: data })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        Swal.fire('Updated', res.message, 'success');
                        setTimeout(() => location.reload(), 1200);
                    }
                });
        });

        // DELETE USER
        document.querySelectorAll('.deleteUserBtn').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = btn.getAttribute('data-id');
                Swal.fire({
                    title: 'Delete User?',
                    text: 'This action cannot be undone.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Delete',
                }).then(result => {
                    if (result.isConfirmed) {
                        const data = new FormData();
                        data.append('action', 'delete_user');
                        data.append('id', id);

                        fetch('accounts.php', { method: 'POST', body: data })
                            .then(r => r.json())
                            .then(res => {
                                if (res.success) {
                                    Swal.fire('Deleted', res.message, 'success');
                                    setTimeout(() => location.reload(), 1200);
                                }
                            });
                    }
                });
            });
        });
    });
</script>
<?php include '../includes/footer.php'; ?>