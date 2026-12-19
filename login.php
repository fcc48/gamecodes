<?php
require_once __DIR__ . '/db.php';

$error = '';
$setup_mode = auth_user_count($conn) === 0;
$return_to = $_GET['return'] ?? 'index.php';
if (!is_string($return_to) || $return_to === '' || $return_to[0] !== '/' || strpos($return_to, '//') === 0) {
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
            $error = t('err_invalid_username_rule');
        } elseif (strlen($password) < 12) {
            $error = t('err_password_min');
        } elseif ($password !== $confirm) {
            $error = t('err_password_mismatch');
        } else {
            try {
                $conn->beginTransaction();
                $conn->exec('LOCK TABLE users IN EXCLUSIVE MODE');
                if (auth_user_count($conn) !== 0) {
                    $conn->rollBack();
                    $setup_mode = false;
                    $error = t('err_setup_done');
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
                $error = t('err_admin_create');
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
        $error = t('err_login_invalid');
    }
}

$css_ver = @filemtime(__DIR__ . '/assets/theme.css') ?: 1;
$js_ver = @filemtime(__DIR__ . '/assets/theme.js') ?: 1;
?>
<!DOCTYPE html>
<html lang="<?php echo h(current_lang()); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <title><?php echo h($setup_mode ? t('setup_title') : t('login_title')); ?> – <?php echo h(t('brand')); ?></title>
    <script type="application/json" id="app-i18n"><?php echo js_translations_json(); ?></script>
    <script src="assets/theme.js?v=<?php echo $js_ver; ?>"></script>
    <link rel="stylesheet" href="assets/theme.css?v=<?php echo $css_ver; ?>">
</head>
<body>
<main class="auth-shell">
    <section class="card auth-card" aria-labelledby="login-title">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px">
            <a class="brand" href="login.php" aria-label="<?php echo h(t('home_aria')); ?>">
                <span class="brand-mark">GK</span><span><?php echo h(t('brand')); ?></span>
            </a>
            <div class="auth-controls">
                <?php echo render_lang_switch(); ?>
                <button class="theme-toggle" type="button" data-theme-toggle aria-label="<?php echo h(t('theme_toggle')); ?>">◐</button>
            </div>
        </div>
        <h1 id="login-title" style="margin-top:24px"><?php echo h($setup_mode ? t('setup_heading') : t('login_heading')); ?></h1>
        <p class="subtitle"><?php echo h($setup_mode ? t('setup_subtitle') : t('login_subtitle')); ?></p>
        <?php if ($error !== ''): ?><div class="alert alert-error alert-first" role="alert"><?php echo h($error); ?></div><?php endif; ?>
        <form method="post" autocomplete="<?php echo $setup_mode ? 'off' : 'on'; ?>">
            <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
            <div class="grid">
                <label for="username"><?php echo h(t('field_username')); ?>
                    <input id="username" name="username" required minlength="3" maxlength="64" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" enterkeyhint="next">
                </label>
                <label for="password"><?php echo h(t('field_password')); ?>
                    <input id="password" type="password" name="password" required <?php echo $setup_mode ? 'minlength="12"' : ''; ?> autocomplete="<?php echo $setup_mode ? 'new-password' : 'current-password'; ?>" enterkeyhint="<?php echo $setup_mode ? 'next' : 'done'; ?>">
                </label>
                <?php if ($setup_mode): ?>
                <label for="confirm_password"><?php echo h(t('field_confirm_password')); ?>
                    <input id="confirm_password" type="password" name="confirm_password" required minlength="12" autocomplete="new-password" enterkeyhint="done">
                </label>
                <?php endif; ?>
                <button class="btn btn-primary btn-block" type="submit"><?php echo h($setup_mode ? t('setup_submit') : t('login_submit')); ?></button>
            </div>
        </form>
    </section>
</main>
</body>
</html>
