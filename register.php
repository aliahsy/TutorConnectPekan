<?php
session_start();
require 'config/db.php';

$errors = [];
$name = '';
$email = '';
$role = 'student';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'student';

    // Server-side validation
    if ($name === '') {
        $errors[] = "Name is required.";
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Valid email is required.";
    }
    if (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters.";
    }
    if (!in_array($role, ['student', 'tutor'])) {
        $errors[] = "Invalid role selected.";
    }

    // Check duplicate email
    if (empty($errors)) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) {
            $errors[] = "Email is already registered.";
        }
        $stmt->close();
    }

    // Insert user
    if (empty($errors)) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $name, $email, $passwordHash, $role);
        if ($stmt->execute()) {
            $_SESSION['success'] = "Registration successful! Please log in.";
            header("Location: login.php");
            exit;
        } else {
            $errors[] = "Registration failed. Please try again.";
        }
        $stmt->close();
    }
}

$pageTitle = 'Register - TutorConnect Pekan';
include 'config/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <h2 class="mb-3">Register Account</h2>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <ul class="mb-0">
                    <?php foreach ($errors as $err): ?>
                        <li><?= htmlspecialchars($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" id="registerForm" novalidate>
            <div class="mb-3">
                <label for="name" class="form-label">Full Name</label>
                <input type="text" name="name" id="name" class="form-control" value="<?= htmlspecialchars($name) ?>" required>
                <div class="invalid-feedback">Please enter your name.</div>
            </div>
            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" name="email" id="email" class="form-control" value="<?= htmlspecialchars($email) ?>" required>
                <div class="invalid-feedback">Please enter a valid email address.</div>
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Password (min 6 characters)</label>
                <input type="password" name="password" id="password" class="form-control" minlength="6" required>
                <div class="invalid-feedback">Password must be at least 6 characters.</div>
            </div>
            <div class="mb-3">
                <label for="role" class="form-label">Register As</label>
                <select name="role" id="role" class="form-select" required>
                    <option value="student" <?= $role === 'student' ? 'selected' : '' ?>>Student</option>
                    <option value="tutor" <?= $role === 'tutor' ? 'selected' : '' ?>>Volunteer Tutor</option>
                </select>
                <div class="invalid-feedback">Please choose a valid role.</div>
            </div>
            <button type="submit" class="btn btn-primary w-100">Register</button>
        </form>

        <script>
        document.getElementById('registerForm').addEventListener('submit', function (e) {
            var name = document.getElementById('name');
            var email = document.getElementById('email');
            var password = document.getElementById('password');
            var role = document.getElementById('role');
            var ok = true;

            if (name.value.trim() === '') {
                name.classList.add('is-invalid');
                ok = false;
            } else {
                name.classList.remove('is-invalid');
            }

            if (email.value.trim() === '' || !email.checkValidity()) {
                email.classList.add('is-invalid');
                ok = false;
            } else {
                email.classList.remove('is-invalid');
            }

            if (password.value.length < 6) {
                password.classList.add('is-invalid');
                ok = false;
            } else {
                password.classList.remove('is-invalid');
            }

            if (role.value !== 'student' && role.value !== 'tutor') {
                role.classList.add('is-invalid');
                ok = false;
            } else {
                role.classList.remove('is-invalid');
            }

            if (!ok) {
                e.preventDefault();
            }
        });
        </script>
        <p class="mt-3 text-center">Already have an account? <a href="login.php">Login here</a></p>
    </div>
</div>

<?php include 'config/includes/footer.php'; ?>