<?php
require_once __DIR__ . '/db.php';

$error = '';
$setup_mode = auth_user_count($conn) === 0;
$return_to = $_GET['return'] ?? 'index.php';
if (!is_string($return_to) || $return_to === '' || $return_to[0] !== '/' || str_starts_with($return_to, '//')) {
    $return_to = 'index.php';
}

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($setup_mode) {
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.@-]{3,64}$/', $username)) {
            $error = 'Der Benutzername muss 3–64 Zeichen lang sein und darf nur Buchstaben, Zahlen sowie . _ @ - enthalten.';
        } elseif (strlen($password) < 12) {
            $error = 'Das Passwort muss mindestens 12 Zeichen lang sein.';
        } elseif ($password !== $confirm) {
            $error = 'Die Passwörter stimmen nicht überein.';
        } else {
            try {
                $conn->beginTransaction();
                $conn->exec('LOCK TABLE users IN EXCLUSIVE MODE');
                if (auth_user_count($conn) !== 0) {
                    $conn->rollBack();
                    $setup_mode = false;
                    $error = 'Die Einrichtung wurde bereits abgeschlossen. Bitte melden Sie sich an.';
                } else {
                    $stmt = $conn->prepare('INSERT INTO users (username, password_hash, role, enabled) VALUES (:username, :password_hash, :role, TRUE)');
                    $stmt->execute(['username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'admin']);
                    $conn->commit();
                    $stmt = $conn->prepare('SELECT id, username, role FROM users WHERE username = :username');
                    $stmt->execute(['username' => $username]);
                    $_SESSION['user'] = $stmt->fetch();
                    session_regenerate_id(true);
                    header('Location: index.php');
                    exit;
                }
            } catch (PDOException $e) {
                if ($conn->inTransaction()) $conn->rollBack();
                error_log('Initial administrator setup failed: ' . $e->getMessage());
                $error = 'Der Administrator konnte nicht erstellt werden.';
            }
        }
    } else {
        $stmt = $conn->prepare('SELECT id, username, password_hash, role FROM users WHERE username = :username AND enabled = TRUE');
        $stmt->execute(['username' => $username]);
        $account = $stmt->fetch();
        if ($account && password_verify($password, $account['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int) $account['id'], 'username' => $account['username'], 'role' => $account['role']];
            header('Location: ' . $return_to);
            exit;
        }
        $error = 'Benutzername oder Passwort ungültig oder das Konto ist deaktiviert.';
    }
}
?>
<?php
$css_ver = @filemtime(__DIR__ . '/assets/theme.css') ?: 1;
$js_ver = @filemtime(__DIR__ . '/assets/theme.js') ?: 1;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <title><?php echo $setup_mode ? 'Administrator einrichten' : 'Anmelden'; ?> – GameKeys</title>
    <script src="assets/theme.js?v=<?php echo $js_ver; ?>"></script>
    <link rel="stylesheet" href="assets/theme.css?v=<?php echo $css_ver; ?>">
</head>
<body>
<main class="auth-shell">
    <section class="card auth-card" aria-labelledby="login-title">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px">
            <a class="brand" href="login.php" aria-label="GameKeys Startseite">
                <span class="brand-mark">GK</span><span>GameKeys</span>
            </a>
            <button class="theme-toggle" type="button" data-theme-toggle aria-label="Theme wechseln">◐</button>
        </div>
        <h1 id="login-title" style="margin-top:24px"><?php echo $setup_mode ? 'Ersteinrichtung' : 'Willkommen zurück'; ?></h1>
        <p class="subtitle"><?php echo $setup_mode ? 'Erstellen Sie den ersten Administrator.' : 'Melden Sie sich für die Verwaltung Ihrer GameKeys an.'; ?></p>
        <?php if ($error !== ''): ?><div class="alert alert-error alert-first" role="alert"><?php echo h($error); ?></div><?php endif; ?>
        <form method="post" autocomplete="<?php echo $setup_mode ? 'off' : 'on'; ?>">
            <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
            <div class="grid">
                <label for="username">Benutzername
                    <input id="username" name="username" required minlength="3" maxlength="64" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" enterkeyhint="next">
                </label>
                <label for="password">Passwort
                    <input id="password" type="password" name="password" required <?php echo $setup_mode ? 'minlength="12"' : ''; ?> autocomplete="<?php echo $setup_mode ? 'new-password' : 'current-password'; ?>" enterkeyhint="<?php echo $setup_mode ? 'next' : 'done'; ?>">
                </label>
                <?php if ($setup_mode): ?>
                <label for="confirm_password">Passwort bestätigen
                    <input id="confirm_password" type="password" name="confirm_password" required minlength="12" autocomplete="new-password" enterkeyhint="done">
                </label>
                <?php endif; ?>
                <button class="btn btn-primary btn-block" type="submit"><?php echo $setup_mode ? 'Administrator erstellen' : 'Anmelden'; ?></button>
            </div>
        </form>
    </section>
</main>
</body>
</html>
