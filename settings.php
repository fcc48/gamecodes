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
            if (!preg_match('/^[A-Za-z0-9_.@-]{3,64}$/', $username)) throw new RuntimeException('Ungültiger Benutzername.');
            if (strlen($password) < 12) throw new RuntimeException('Das Passwort muss mindestens 12 Zeichen lang sein.');
            if (!in_array($role, ['admin', 'user'], true)) throw new RuntimeException('Ungültige Rolle.');
            $stmt = $conn->prepare('INSERT INTO users (username, password_hash, role, enabled) VALUES (:username, :password_hash, :role, TRUE)');
            $stmt->execute(['username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role]);
            $message = 'Benutzer wurde hinzugefügt.';
        } elseif ($action === 'save') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $role = (string) ($_POST['role'] ?? 'user');
            $enabled = isset($_POST['enabled']);
            $password = (string) ($_POST['password'] ?? '');
            if (!$id || !in_array($role, ['admin', 'user'], true)) throw new RuntimeException('Ungültige Eingabe.');
            $stmt = $conn->prepare('SELECT id, role, enabled FROM users WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $target = $stmt->fetch();
            if (!$target) throw new RuntimeException('Benutzer nicht gefunden.');
            if ($target['role'] === 'admin' && (!$enabled || $role !== 'admin')) {
                $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND enabled = TRUE AND id <> :id");
                $stmt->execute(['id' => $id]);
                if ((int) $stmt->fetchColumn() === 0) throw new RuntimeException('Der letzte aktive Administrator kann nicht entfernt werden.');
            }
            if ($password !== '' && strlen($password) < 12) throw new RuntimeException('Das neue Passwort muss mindestens 12 Zeichen lang sein.');
            $stmt = $conn->prepare('UPDATE users SET role = :role, enabled = :enabled WHERE id = :id');
            $stmt->execute(['role' => $role, 'enabled' => $enabled, 'id' => $id]);
            if ($password !== '') {
                $stmt = $conn->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
                $stmt->execute(['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id]);
            }
            $message = 'Benutzer wurde aktualisiert.';
        } elseif ($action === 'delete') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id || $id === (int) current_user()['id']) throw new RuntimeException('Das eigene Konto kann nicht gelöscht werden.');
            $stmt = $conn->prepare('SELECT role FROM users WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $target = $stmt->fetch();
            if (!$target) throw new RuntimeException('Benutzer nicht gefunden.');
            if ($target['role'] === 'admin') {
                $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND enabled = TRUE AND id <> :id");
                $stmt->execute(['id' => $id]);
                if ((int) $stmt->fetchColumn() === 0) throw new RuntimeException('Der letzte aktive Administrator kann nicht gelöscht werden.');
            }
            $stmt = $conn->prepare('DELETE FROM users WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $message = 'Benutzer wurde gelöscht.';
        }
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (PDOException $e) {
        error_log('User administration failed: ' . $e->getMessage());
        $error = 'Der Benutzer konnte nicht gespeichert werden.';
    }
}

$users = $conn->query('SELECT id, username, role, enabled, created_at FROM users ORDER BY username')->fetchAll();
$css_ver = @filemtime(__DIR__ . '/assets/theme.css') ?: 1;
$js_ver = @filemtime(__DIR__ . '/assets/theme.js') ?: 1;
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <title>Benutzereinstellungen – GameKeys</title>
    <script src="assets/theme.js?v=<?php echo $js_ver; ?>"></script>
    <link rel="stylesheet" href="assets/theme.css?v=<?php echo $css_ver; ?>">
</head>
<body>
<header class="topbar shell">
    <a class="brand" href="index.php">
        <span class="brand-mark">GK</span>
        <span>GameKeys</span>
    </a>
    <nav class="nav" aria-label="Hauptnavigation">
        <div class="nav-links">
            <a href="index.php">GameKeys</a>
            <a href="settings.php" aria-current="page">Benutzer</a>
        </div>
        <div class="nav-controls">
            <span class="nav-user" title="Angemeldet als <?php echo h(current_user()['username']); ?>"><?php echo h(current_user()['username']); ?></span>
            <button class="theme-toggle" type="button" data-theme-toggle aria-label="Theme wechseln">◐</button>
            <form method="post" action="logout.php" class="inline">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                <button type="submit">Abmelden</button>
            </form>
        </div>
    </nav>
</header>

<main class="shell">
    <div class="page-header">
        <div>
            <h1>Benutzereinstellungen</h1>
            <p class="subtitle">Konten und Zugriffsrechte verwalten.</p>
        </div>
        <span class="stat-pill"><?php echo count($users); ?> <?php echo count($users) === 1 ? 'Konto' : 'Konten'; ?></span>
    </div>

    <?php if ($message !== '' || $error !== ''): ?>
        <div style="padding-inline:clamp(16px,2vw,24px)">
            <?php if ($message !== ''): ?><div class="alert alert-success alert-first" role="status"><?php echo h($message); ?></div><?php endif; ?>
            <?php if ($error !== ''): ?><div class="alert alert-error alert-first" role="alert"><?php echo h($error); ?></div><?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <h2>Benutzer hinzufügen</h2>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="action" value="add">
            <div class="grid grid-3">
                <label>Benutzername
                    <input name="username" required minlength="3" maxlength="64" autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="off">
                </label>
                <label>Anfangspasswort
                    <input type="password" name="password" required minlength="12" autocomplete="new-password">
                </label>
                <label>Rolle
                    <select name="role">
                        <option value="user">Benutzer</option>
                        <option value="admin">Administrator</option>
                    </select>
                </label>
            </div>
            <div class="form-footer">
                <span class="muted">Passwort mind. 12 Zeichen</span>
                <button class="btn btn-primary" type="submit">Benutzer hinzufügen</button>
            </div>
        </form>
    </section>

    <section class="card card-table">
        <div class="card-table-header">
            <h2>Vorhandene Benutzer</h2>
        </div>
        <div class="table-wrap">
            <table class="responsive-table users-table">
                <thead>
                    <tr>
                        <th>Benutzername</th>
                        <th>Erstellt</th>
                        <th>Rolle</th>
                        <th>Aktiviert</th>
                        <th>Neues Passwort</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <?php $uid = (int) $user['id']; $is_self = ($uid === (int) current_user()['id']); $form_id = 'save-user-' . $uid; ?>
                        <tr>
                            <td class="cell-title" data-label="Benutzername">
                                <?php echo h($user['username']); ?><?php echo $is_self ? ' <span class="badge badge-free">Sie</span>' : ''; ?>
                            </td>
                            <td data-label="Erstellt" class="muted cell-created"><?php echo h($user['created_at']); ?></td>
                            <td data-label="Rolle">
                                <select name="role" form="<?php echo $form_id; ?>" aria-label="Rolle für <?php echo h($user['username']); ?>">
                                    <option value="user" <?php echo $user['role'] === 'user' ? 'selected' : ''; ?>>Benutzer</option>
                                    <option value="admin" <?php echo $user['role'] === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                                </select>
                            </td>
                            <td data-label="Aktiviert">
                                <label class="switch">
                                    <input type="checkbox" name="enabled" value="1" form="<?php echo $form_id; ?>" <?php echo $user['enabled'] ? 'checked' : ''; ?> aria-label="Konto <?php echo h($user['username']); ?> aktiviert">
                                    <span>Aktiv</span>
                                </label>
                            </td>
                            <td class="cell-password" data-label="Neues Passwort">
                                <input type="password" name="password" form="<?php echo $form_id; ?>" minlength="12" autocomplete="new-password" placeholder="Leer lassen" aria-label="Neues Passwort für <?php echo h($user['username']); ?>">
                            </td>
                            <td class="cell-actions" data-label="Aktionen">
                                <div class="row-actions">
                                    <button class="btn btn-sm btn-primary" type="submit" form="<?php echo $form_id; ?>">Speichern</button>
                                    <?php if (!$is_self): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Benutzer wirklich löschen?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $uid; ?>">
                                            <button class="btn btn-sm btn-danger" type="submit">Löschen</button>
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
