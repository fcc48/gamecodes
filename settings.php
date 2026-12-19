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
            if (!preg_match('/^[A-Za-z0-9_.@-]{3,64}$/', $username)) throw new RuntimeException(t('err_invalid_username'));
            if (strlen($password) < 12) throw new RuntimeException(t('err_password_min'));
            if (!in_array($role, ['admin', 'user'], true)) throw new RuntimeException(t('err_invalid_role'));
            $stmt = $conn->prepare('INSERT INTO users (username, password_hash, role, enabled) VALUES (:username, :password_hash, :role, TRUE)');
            $stmt->execute(['username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role]);
            $message = t('msg_user_added');
        } elseif ($action === 'save') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $role = (string) ($_POST['role'] ?? 'user');
            $enabled = isset($_POST['enabled']);
            $password = (string) ($_POST['password'] ?? '');
            if (!$id || !in_array($role, ['admin', 'user'], true)) throw new RuntimeException(t('err_invalid_input'));
            $stmt = $conn->prepare('SELECT id, role, enabled FROM users WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $target = $stmt->fetch();
            if (!$target) throw new RuntimeException(t('err_user_not_found'));
            if ($target['role'] === 'admin' && (!$enabled || $role !== 'admin')) {
                $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND enabled = TRUE AND id <> :id");
                $stmt->execute(['id' => $id]);
                if ((int) $stmt->fetchColumn() === 0) throw new RuntimeException(t('err_last_admin_modify'));
            }
            if ($password !== '' && strlen($password) < 12) throw new RuntimeException(t('err_new_password_min'));
            $stmt = $conn->prepare('UPDATE users SET role = :role, enabled = :enabled WHERE id = :id');
            $stmt->execute(['role' => $role, 'enabled' => $enabled, 'id' => $id]);
            if ($password !== '') {
                $stmt = $conn->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
                $stmt->execute(['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id]);
            }
            $message = t('msg_user_updated');
        } elseif ($action === 'delete') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id || $id === (int) current_user()['id']) throw new RuntimeException(t('err_self_delete'));
            $stmt = $conn->prepare('SELECT role FROM users WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $target = $stmt->fetch();
            if (!$target) throw new RuntimeException(t('err_user_not_found'));
            if ($target['role'] === 'admin') {
                $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND enabled = TRUE AND id <> :id");
                $stmt->execute(['id' => $id]);
                if ((int) $stmt->fetchColumn() === 0) throw new RuntimeException(t('err_last_admin_delete'));
            }
            $stmt = $conn->prepare('DELETE FROM users WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $message = t('msg_user_deleted');
        }
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (PDOException $e) {
        error_log('User administration failed: ' . $e->getMessage());
        $error = t('err_user_save');
    }
}

$users = $conn->query('SELECT id, username, role, enabled, created_at FROM users ORDER BY username')->fetchAll();
$css_ver = @filemtime(__DIR__ . '/assets/theme.css') ?: 1;
$js_ver = @filemtime(__DIR__ . '/assets/theme.js') ?: 1;
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="<?php echo h(current_lang()); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <title><?php echo h(t('settings_title')); ?> – <?php echo h(t('brand')); ?></title>
    <script type="application/json" id="app-i18n"><?php echo js_translations_json(); ?></script>
    <script src="assets/theme.js?v=<?php echo $js_ver; ?>"></script>
    <link rel="stylesheet" href="assets/theme.css?v=<?php echo $css_ver; ?>">
</head>
<body>
<header class="topbar shell">
    <a class="brand" href="index.php">
        <span class="brand-mark">GK</span>
        <span><?php echo h(t('brand')); ?></span>
    </a>
    <nav class="nav" aria-label="<?php echo h(t('nav_aria')); ?>">
        <div class="nav-links">
            <a href="index.php"><?php echo h(t('nav_keys')); ?></a>
            <a href="settings.php" aria-current="page"><?php echo h(t('nav_users')); ?></a>
        </div>
        <div class="nav-controls">
            <span class="nav-user" title="<?php echo h(t('nav_signed_in_as', ['user' => current_user()['username']])); ?>"><?php echo h(current_user()['username']); ?></span>
            <?php echo render_lang_switch(); ?>
            <button class="theme-toggle" type="button" data-theme-toggle aria-label="<?php echo h(t('theme_toggle')); ?>">◐</button>
            <form method="post" action="logout.php" class="inline">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                <button type="submit"><?php echo h(t('nav_logout')); ?></button>
            </form>
        </div>
    </nav>
</header>

<main class="shell">
    <div class="page-header">
        <div>
            <h1><?php echo h(t('settings_heading')); ?></h1>
            <p class="subtitle"><?php echo h(t('settings_subtitle')); ?></p>
        </div>
        <span class="stat-pill"><?php echo count($users); ?> <?php echo h(count($users) === 1 ? t('account_singular') : t('account_plural')); ?></span>
    </div>

    <?php if ($message !== '' || $error !== ''): ?>
        <div style="padding-inline:clamp(16px,2vw,24px)">
            <?php if ($message !== ''): ?><div class="alert alert-success alert-first" role="status"><?php echo h($message); ?></div><?php endif; ?>
            <?php if ($error !== ''): ?><div class="alert alert-error alert-first" role="alert"><?php echo h($error); ?></div><?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <h2><?php echo h(t('users_add_heading')); ?></h2>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="action" value="add">
            <div class="grid grid-3">
                <label><?php echo h(t('field_username')); ?>
                    <input name="username" required minlength="3" maxlength="64" autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="off">
                </label>
                <label><?php echo h(t('field_initial_password')); ?>
                    <input type="password" name="password" required minlength="12" autocomplete="new-password">
                </label>
                <label><?php echo h(t('field_role')); ?>
                    <select name="role">
                        <option value="user"><?php echo h(t('role_user')); ?></option>
                        <option value="admin"><?php echo h(t('role_admin')); ?></option>
                    </select>
                </label>
            </div>
            <div class="form-footer">
                <span class="muted"><?php echo h(t('password_hint')); ?></span>
                <button class="btn btn-primary" type="submit"><?php echo h(t('users_add_heading')); ?></button>
            </div>
        </form>
    </section>

    <section class="card card-table">
        <div class="card-table-header">
            <h2><?php echo h(t('users_existing_heading')); ?></h2>
        </div>
        <div class="table-wrap">
            <table class="responsive-table users-table">
                <thead>
                    <tr>
                        <th><?php echo h(t('field_username')); ?></th>
                        <th><?php echo h(t('field_created')); ?></th>
                        <th><?php echo h(t('field_role')); ?></th>
                        <th><?php echo h(t('field_enabled')); ?></th>
                        <th><?php echo h(t('field_new_password')); ?></th>
                        <th><?php echo h(t('field_actions')); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <?php $uid = (int) $user['id']; $is_self = ($uid === (int) current_user()['id']); $form_id = 'save-user-' . $uid; ?>
                        <tr>
                            <td class="cell-title" data-label="<?php echo h(t('field_username')); ?>">
                                <?php echo h($user['username']); ?><?php echo $is_self ? ' <span class="badge badge-free">' . h(t('badge_self')) . '</span>' : ''; ?>
                            </td>
                            <td data-label="<?php echo h(t('field_created')); ?>" class="muted cell-created"><?php echo h($user['created_at']); ?></td>
                            <td data-label="<?php echo h(t('field_role')); ?>">
                                <select name="role" form="<?php echo $form_id; ?>" aria-label="<?php echo h(t('aria_role_for', ['user' => $user['username']])); ?>">
                                    <option value="user" <?php echo $user['role'] === 'user' ? 'selected' : ''; ?>><?php echo h(t('role_user')); ?></option>
                                    <option value="admin" <?php echo $user['role'] === 'admin' ? 'selected' : ''; ?>><?php echo h(t('role_admin')); ?></option>
                                </select>
                            </td>
                            <td data-label="<?php echo h(t('field_enabled')); ?>">
                                <label class="switch">
                                    <input type="checkbox" name="enabled" value="1" form="<?php echo $form_id; ?>" <?php echo $user['enabled'] ? 'checked' : ''; ?> aria-label="<?php echo h(t('aria_enabled_for', ['user' => $user['username']])); ?>">
                                    <span><?php echo h(t('switch_active')); ?></span>
                                </label>
                            </td>
                            <td class="cell-password" data-label="<?php echo h(t('field_new_password')); ?>">
                                <input type="password" name="password" form="<?php echo $form_id; ?>" minlength="12" autocomplete="new-password" placeholder="<?php echo h(t('password_placeholder_keep')); ?>" aria-label="<?php echo h(t('aria_new_password_for', ['user' => $user['username']])); ?>">
                            </td>
                            <td class="cell-actions" data-label="<?php echo h(t('field_actions')); ?>">
                                <div class="row-actions">
                                    <button class="btn btn-sm btn-primary" type="submit" form="<?php echo $form_id; ?>"><?php echo h(t('btn_save')); ?></button>
                                    <?php if (!$is_self): ?>
                                        <form method="post" class="inline" onsubmit="return confirm(<?php echo h(json_encode(t('delete_user_confirm'))); ?>);">
                                            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $uid; ?>">
                                            <button class="btn btn-sm btn-danger" type="submit"><?php echo h(t('btn_delete')); ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php foreach ($users as $user): ?>
            <?php $uid = (int) $user['id']; ?>
            <form id="save-user-<?php echo $uid; ?>" method="post" hidden>
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo $uid; ?>">
            </form>
        <?php endforeach; ?>
    </section>
</main>
</body>
</html>
