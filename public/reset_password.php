<?php
session_start();
if (!isset($_SESSION['reset_authorized']) || $_SESSION['reset_authorized'] !== true) {
    header("Location: forgot_password.html");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { display: flex; align-items: center; justify-content: center; height: 100vh; background-color: #f5f7fb; }
        .card { width: 100%; max-width: 400px; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        .input-group-text { cursor: pointer; }
    </style>
</head>
<body>
    <div class="card bg-white">
        <h3 class="text-center mb-3">New Password</h3>
        <form action="API/reset_password_action.php" method="POST">
            <div class="mb-3">
                <label class="form-label">New Password</label>
                <div class="input-group">
                    <input type="password" name="password" class="form-control" id="passwordInput" required minlength="6">
                    <span class="input-group-text" id="togglePassword">
                        <i class="bi bi-eye-slash"></i>
                    </span>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Confirm Password</label>
                <div class="input-group">
                    <input type="password" name="cPassword" class="form-control" id="cPasswordInput" required minlength="6">
                    <span class="input-group-text" id="toggleCPassword">
                        <i class="bi bi-eye-slash"></i>
                    </span>
                </div>
            </div>
            <button type="submit" class="btn btn-success w-100">Update Password</button>
        </form>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const toggles = [
                { btn: '#togglePassword', input: '#passwordInput' },
                { btn: '#toggleCPassword', input: '#cPasswordInput' }
            ];
            toggles.forEach(t => {
                document.querySelector(t.btn).addEventListener('click', function() {
                    const input = document.querySelector(t.input);
                    input.type = input.type === 'password' ? 'text' : 'password';
                    this.querySelector('i').classList.toggle('bi-eye');
                    this.querySelector('i').classList.toggle('bi-eye-slash');
                });
            });
        });
    </script>
</body>
</html>