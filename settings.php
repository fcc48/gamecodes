<?php
require_once __DIR__ . '/db.php';
require_admin();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'add') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $role = (string) ($_POST['role'] ?? 'user');
            if (!preg_match('/^[A-Za-z0-9_.@-]{3,64}$/', $username)) {
                throw new RuntimeException('Username must be 3–64 characters and use letters, numbers, or . _ @ -.');
            }
            if (strlen($password) < 12) {
                throw new RuntimeException('Passwords must contain at least 12 characters.');
            }
            if (!in_array($role, ['admin', 'user'], true)) {
                throw new RuntimeException('Select a valid role.');
            }
            $stmt = $conn->prepare('INSERT INTO app_users (username, password_hash, role, enabled) VALUES (:username, :password_hash, :role, TRUE)');
            $stmt->execute(['username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role]);
            $message = 'User added.';
        } elseif ($action === 'save') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $role = (string) ($_POST['role'] ?? 'user');
            $enabled = isset($_POST['enabled']);
            $password = (string) ($_POST['password'] ?? '');
            if (!$id || !in_array($role, ['admin', 'user'], true)) {
                throw new RuntimeException('Invalid user or role.');
            }
            $stmt = $conn->prepare('SELECT id, role, enabled FROM app_users WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $target = $stmt->fetch();
            if (!$target) throw new RuntimeException('User not found.');
            if ($target['role'] === 'admin' && (!$enabled || $role !== 'admin')) {
                $stmt = $conn->prepare("SELECT COUNT(*) FROM app_users WHERE role = 'admin' AND enabled = TRUE AND id <> :id");
                $stmt->execute(['id' => $id]);
                if ((int) $stmt->fetchColumn() === 0) {
                    throw new RuntimeException('The last enabled administrator cannot be disabled or demoted.');
                }
            }
            if ($password !== '' && strlen($password) < 12) {
                throw new RuntimeException('New passwords must contain at least 12 characters.');
            }
            $stmt = $conn->prepare('UPDATE app_users SET role = :role, enabled = :enabled WHERE id = :id');
            $stmt->execute(['role' => $role, 'enabled' => $enabled, 'id' => $id]);
            if ($password !== '') {
                $stmt = $conn->prepare('UPDATE app_users SET password_hash = :password_hash WHERE id = :id');
                $stmt->execute(['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id]);
            }
            $message = 'User updated.';
        } elseif ($action === 'delete') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id || $id === (int) current_user()['id']) {
                throw new RuntimeException('You cannot delete your own account.');
            }
            $stmt = $conn->prepare('SELECT role FROM app_users WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $target = $stmt->fetch();
            if (!$target) throw new RuntimeException('User not found.');
            if ($target['role'] === 'admin') {
                $stmt = $conn->prepare("SELECT COUNT(*) FROM app_users WHERE role = 'admin' AND enabled = TRUE AND id <> :id");
                $stmt->execute(['id' => $id]);
                if ((int) $stmt->fetchColumn() === 0) {
                    throw new RuntimeException('The last enabled administrator cannot be deleted.');
                }
            }
            $stmt = $conn->prepare('DELETE FROM app_users WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $message = 'User deleted.';
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (PDOException $e) {
        error_log('User administration failed: ' . $e->getMessage());
        $error = 'Could not save this user. The username may already exist.';
    }
}

$users = $conn->query('SELECT id, username, role, enabled, created_at FROM app_users ORDER BY username')->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>User settings - GameKeys</title>
    <style>table{border-collapse:collapse}th,td{border:1px solid #ccc;padding:8px}form{margin:0 0 1em}</style>
</head>
<body>
    <nav><a href="index.php">Game keys</a> | <a href="settings.php">User settings</a> | Signed in as <?php echo h(current_user()['username']); ?>
        <form method="post" action="logout.php" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><button type="submit">Sign out</button></form>
    </nav>
    <h1>User access settings</h1>
    <?php if ($message !== ''): ?><p role="status"><?php echo h($message); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p role="alert"><?php echo h($error); ?></p><?php endif; ?>

    <h2>Add user</h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
        <input type="hidden" name="action" value="add">
        <label>Username <input name="username" required minlength="3" maxlength="64"></label>
        <label>Initial password <input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
        <label>Role <select name="role"><option value="user">User</option><option value="admin">Administrator</option></select></label>
        <button type="submit">Add user</button>
    </form>

    <h2>Existing users</h2>
    <table>
        <thead><tr><th>Username</th><th>Created</th><th>Role</th><th>Enabled</th><th>Reset password</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($users as $user): ?>
            <tr>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?php echo (int) $user['id']; ?>">
                    <td><?php echo h($user['username']); ?><?php echo (int) $user['id'] === (int) current_user()['id'] ? ' (you)' : ''; ?></td>
                    <td><?php echo h($user['created_at']); ?></td>
                    <td><select name="role"><option value="user" <?php echo $user['role'] === 'user' ? 'selected' : ''; ?>>User</option><option value="admin" <?php echo $user['role'] === 'admin' ? 'selected' : ''; ?>>Administrator</option></select></td>
                    <td><input type="checkbox" name="enabled" value="1" <?php echo $user['enabled'] ? 'checked' : ''; ?> aria-label="Enabled"></td>
                    <td><input type="password" name="password" minlength="12" autocomplete="new-password" placeholder="Leave blank to keep"></td>
                    <td><button type="submit">Save</button></td>
                </form>
                <?php if ((int) $user['id'] !== (int) current_user()['id']): ?>
                    <td><form method="post" onsubmit="return confirm('Delete this user?');"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int) $user['id']; ?>"><button type="submit">Delete</button></form></td>
                <?php else: ?><td>Current account</td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</body>
</html>
