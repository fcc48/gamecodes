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
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Benutzereinstellungen – GameKeys</title>
    <script src="assets/theme.js"></script>
    <link rel="stylesheet" href="assets/theme.css">
</head>
<body>
<header class="topbar shell">
    <a class="brand" href="index.php"><span class="brand-mark">GK</span><span>GameKeys</span></a>
    <nav class="nav" aria-label="Hauptnavigation">
        <a href="index.php">GameKeys</a><a href="settings.php" aria-current="page">Benutzer</a>
        <span>Angemeldet: <?php echo h(current_user()['username']); ?></span>
        <button class="theme-toggle" type="button" data-theme-toggle aria-label="Theme wechseln">◐</button>
        <form method="post" action="logout.php" class="inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><button type="submit">Abmelden</button></form>
    </nav>
</header>
<main class="shell">
    <header class="card" style="margin-bottom:16px"><h1>Benutzereinstellungen</h1><p class="subtitle">Konten, Zugriffsrechte und Darstellung verwalten.</p></header>
    <?php if ($message !== ''): ?><div class="alert alert-success" role="status"><?php echo h($message); ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?php echo h($error); ?></div><?php endif; ?>

    <section class="card" style="margin-bottom:16px">
        <h2>Darstellung</h2>
        <form method="post" class="grid grid-3">
            <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
            <input type="hidden" name="action" value="width">
            <label for="shell-width">Breite der Anwendung <span data-shell-width-value>1180 px</span>
                <input id="shell-width" type="range" name="shell_width" min="800" max="2400" step="10" value="1180" data-shell-width>
            </label>
            <div></div>
            <div style="align-self:end"><button class="btn btn-primary" type="submit">Breite speichern</button></div>
        </form>
    </section>

    <section class="card" style="margin-bottom:16px">
        <h2>Benutzer hinzufügen</h2>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="add">
            <div class="grid grid-3">
                <label>Benutzername<input name="username" required minlength="3" maxlength="64"></label>
                <label>Anfangspasswort<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
                <label>Rolle<select name="role"><option value="user">Benutzer</option><option value="admin">Administrator</option></select></label>
            </div>
            <button class="btn btn-primary" type="submit">Benutzer hinzufügen</button>
        </form>
    </section>

    <section class="card">
        <h2>Vorhandene Benutzer</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>Benutzername</th><th>Erstellt</th><th>Rolle</th><th>Aktiviert</th><th>Neues Passwort</th><th>Aktionen</th></tr></thead>
            <tbody><?php foreach ($users as $user): ?><tr>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?php echo (int) $user['id']; ?>">
                    <td><?php echo h($user['username']); ?><?php echo (int) $user['id'] === (int) current_user()['id'] ? ' (Sie)' : ''; ?></td>
                    <td><?php echo h($user['created_at']); ?></td>
                    <td><select name="role"><option value="user" <?php echo $user['role'] === 'user' ? 'selected' : ''; ?>>Benutzer</option><option value="admin" <?php echo $user['role'] === 'admin' ? 'selected' : ''; ?>>Administrator</option></select></td>
                    <td><label class="switch"><input type="checkbox" name="enabled" value="1" <?php echo $user['enabled'] ? 'checked' : ''; ?> aria-label="Konto aktiviert"></label></td>
                    <td><input type="password" name="password" minlength="12" autocomplete="new-password" placeholder="Leer lassen"></td>
                    <td><button class="btn" type="submit">Speichern</button></td>
                </form>
                <?php if ((int) $user['id'] !== (int) current_user()['id']): ?><td><form method="post" class="inline" onsubmit="return confirm('Benutzer wirklich löschen?');"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int) $user['id']; ?>"><button class="btn btn-danger" type="submit">Löschen</button></form></td>
                <?php else: ?><td>Aktuelles Konto</td><?php endif; ?>
            </tr><?php endforeach; ?></tbody>
        </table></div>
    </section>
</main>
</body>
</html>
