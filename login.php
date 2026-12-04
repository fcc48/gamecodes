<?php
require_once __DIR__ . '/db.php';

$error = '';
$setup_mode = auth_user_count($conn) === 0;
$return_to = $_GET['return'] ?? 'index.php';
// Only allow local relative return paths to prevent open redirects.
if (!is_string($return_to) || $return_to === '' || $return_to[0] !== '/' || substr($return_to, 0, 2) === '//') {
    $return_to = 'index.php';
}

if (current_user() !== null) {
    header('Location: settings.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($setup_mode) {
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.@-]{3,64}$/', $username)) {
            $error = 'Username must be 3–64 characters and use letters, numbers, or . _ @ -.';
        } elseif (strlen($password) < 12) {
            $error = 'Choose a password with at least 12 characters.';
        } elseif ($password !== $confirm) {
            $error = 'The passwords do not match.';
        } else {
            try {
                // Serialize first-account setup so concurrent requests cannot
                // accidentally create more than one initial administrator.
                $conn->beginTransaction();
                $conn->exec('LOCK TABLE app_users IN EXCLUSIVE MODE');
                if (auth_user_count($conn) !== 0) {
                    $conn->rollBack();
                    $setup_mode = false;
                    $error = 'Initial setup has already been completed. Please sign in.';
                } else {
                    $stmt = $conn->prepare('INSERT INTO app_users (username, password_hash, role, enabled) VALUES (:username, :password_hash, :role, TRUE)');
                    $stmt->execute([
                        'username' => $username,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'role' => 'admin',
                    ]);
                    $conn->commit();
                    $stmt = $conn->prepare('SELECT id, username, role FROM app_users WHERE username = :username');
                    $stmt->execute(['username' => $username]);
                    $_SESSION['user'] = $stmt->fetch();
                    session_regenerate_id(true);
                    header('Location: settings.php');
                    exit;
                }
            } catch (PDOException $e) {
                if ($conn->inTransaction()) $conn->rollBack();
                error_log('Initial administrator setup failed: ' . $e->getMessage());
                $error = 'Could not create the administrator. The username may already be in use.';
            }
        }
    } else {
        $stmt = $conn->prepare('SELECT id, username, password_hash, role FROM app_users WHERE username = :username AND enabled = TRUE');
        $stmt->execute(['username' => $username]);
        $account = $stmt->fetch();
        if ($account && password_verify($password, $account['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int) $account['id'],
                'username' => $account['username'],
                'role' => $account['role'],
            ];
            header('Location: ' . $return_to);
            exit;
        }
        $error = 'Invalid username or password, or this account is disabled.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $setup_mode ? 'Create administrator' : 'Sign in'; ?> - GameKeys</title>
</head>
<body>
    <h1><?php echo $setup_mode ? 'Create the first administrator' : 'Sign in to GameKeys'; ?></h1>
    <?php if ($error !== ''): ?><p role="alert"><?php echo h($error); ?></p><?php endif; ?>
    <form method="post" autocomplete="<?php echo $setup_mode ? 'off' : 'on'; ?>">
        <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
        <label>Username <input name="username" required minlength="3" maxlength="64" autocomplete="username"></label><br>
        <label>Password <input type="password" name="password" required <?php echo $setup_mode ? 'minlength="12"' : ''; ?> autocomplete="<?php echo $setup_mode ? 'new-password' : 'current-password'; ?>"></label><br>
        <?php if ($setup_mode): ?>
            <label>Confirm password <input type="password" name="confirm_password" required minlength="12" autocomplete="new-password"></label><br>
        <?php endif; ?>
        <button type="submit"><?php echo $setup_mode ? 'Create administrator' : 'Sign in'; ?></button>
    </form>
</body>
</html>
