<?php
session_start();
require_once 'db.php';

// Provider- und System-Optionen
$provider_options = [
    "Cubic", "Desura", "DIG", "Fanatical", "Flying", "GoGo", "GreenMan",
    "Groupees", "Humble", "Indiegala", "LazyGuys", "Otaku", "OTHER"
];
sort($provider_options);

$system_options = ["EA", "DESURA", "GOG", "ITCH", "STEAM", "OTHER"];
sort($system_options);

$default_provider = isset($_SESSION['add_provider']) && in_array($_SESSION['add_provider'], $provider_options) ? $_SESSION['add_provider'] : "Indiegala";
$default_system = isset($_SESSION['add_system']) && in_array($_SESSION['add_system'], $system_options) ? $_SESSION['add_system'] : "STEAM";
$default_bundle = $_SESSION['add_bundle'] ?? "";
$default_used = 0;

// --- Filter-Logik ---
$filter_provider = $_GET['filter_provider'] ?? '';
$filter_system   = $_GET['filter_system'] ?? '';
$filter_used     = $_GET['filter_used'] ?? '';
$filter_search   = $_GET['filter_search'] ?? '';

// --- Zeilenanzahl-Logik ---
$valid_limits = [25, 50, 100];
$limit = isset($_GET['limit']) && in_array(intval($_GET['limit']), $valid_limits) ? intval($_GET['limit']) : 25;

// --- Sortier-Logik ---
$sortable_fields = ['id', 'provider', 'system', 'bundle', 'game', 'code', 'comment', 'used'];
$sort = $_GET['sort'] ?? 'id';
$sort = in_array($sort, $sortable_fields) ? $sort : 'id';
$order = strtolower($_GET['order'] ?? 'desc');
$order = ($order === 'asc') ? 'asc' : 'desc';

// --- Pagination-Logik ---
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $limit;

// WHERE-Bedingungen aufbauen
$where = [];
$params = [];

if ($filter_provider !== '') {
    $where[] = 'provider = :provider';
    $params['provider'] = $filter_provider;
}
if ($filter_system !== '') {
    $where[] = 'system = :system';
    $params['system'] = $filter_system;
}
if ($filter_used !== '') {
    $where[] = 'used = :used';
    $params['used'] = $filter_used;
}
if ($filter_search !== '') {
    $where[] = '(bundle ILIKE :search OR game ILIKE :search OR code ILIKE :search OR comment ILIKE :search)';
    $params['search'] = "%$filter_search%";
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Gesamtanzahl für die Pagination
$count_sql = "SELECT COUNT(*) FROM gamekeys $where_sql";
$count_stmt = $conn->prepare($count_sql);
$count_stmt->execute($params);
$total_rows = $count_stmt->fetchColumn();
$total_pages = max(1, ceil($total_rows / $limit));

// Daten für die aktuelle Seite holen
$sql = "SELECT * FROM gamekeys $where_sql ORDER BY $sort $order LIMIT :limit OFFSET :offset";
$stmt = $conn->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue(":$key", $val);
}
$stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
$stmt->execute();
$result = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Datensatz bearbeiten
if (isset($_POST['update'])) {
    $id = intval($_POST['id']);
    $provider = $_POST['provider'];
    $system = $_POST['system'];
    $bundle = $_POST['bundle'];
    $game = $_POST['game'];
    $code = $_POST['code'];
    $comment = $_POST['comment'];
    $used = isset($_POST['used']) ? 1 : 0;
    $stmt2 = $conn->prepare("UPDATE gamekeys SET provider=:provider, system=:system, bundle=:bundle, game=:game, code=:code, comment=:comment, used=:used WHERE id=:id");
    $stmt2->execute([
        'provider' => $provider,
        'system' => $system,
        'bundle' => $bundle,
        'game' => $game,
        'code' => $code,
        'comment' => $comment,
        'used' => $used,
        'id' => $id
    ]);
    header("Location: ".$_SERVER['PHP_SELF']."?".http_build_query($_GET)); exit;
}

// Mehrere Datensätze einfügen (Batch-Import)
$batch_success = [];
$batch_errors = [];
if (isset($_POST['batch_add'])) {
    $lines = explode("\n", $_POST['batch_data']);
    foreach ($lines as $lineno => $line) {
        $line = trim($line);
        if ($line === '') continue;
        // Erwartetes Format: Provider;System;Bundle;Game;Code;Comment;Used
        $parts = explode(';', $line);
        if (count($parts) < 7) {
            $batch_errors[] = "Zeile ".($lineno+1).": Zu wenig Felder";
            continue;
        }
        list($provider, $system, $bundle, $game, $code, $comment, $used) = $parts;
        $provider = trim($provider);
        $system = trim($system);
        $bundle = trim($bundle);
        $game = trim($game);
        $code = trim($code);
        $comment = trim($comment);
        $used = trim($used);
        if ($used === '') $used = 0;
        $used = ($used == '1' || strtolower($used) == 'yes' || strtolower($used) == 'ja') ? 1 : 0;
        $stmt2 = $conn->prepare("INSERT INTO gamekeys (provider, system, bundle, game, code, comment, used) VALUES (:provider, :system, :bundle, :game, :code, :comment, :used)");
        try {
            $stmt2->execute([
                'provider' => $provider,
                'system' => $system,
                'bundle' => $bundle,
                'game' => $game,
                'code' => $code,
                'comment' => $comment,
                'used' => $used
            ]);
            $batch_success[] = "Zeile ".($lineno+1).": Erfolgreich eingefügt";
        } catch (Exception $e) {
            $batch_errors[] = "Zeile ".($lineno+1).": Fehler beim Einfügen";
        }
    }
}

// Einzelnen Datensatz einfügen
if (isset($_POST['add'])) {
    $provider = $_POST['provider'];
    $system = $_POST['system'];
    $bundle = $_POST['bundle'];
    $game = $_POST['game'];
    $code = $_POST['code'];
    $comment = $_POST['comment'];
    $used = isset($_POST['used']) ? 1 : 0;
    $stmt2 = $conn->prepare("INSERT INTO gamekeys (provider, system, bundle, game, code, comment, used) VALUES (:provider, :system, :bundle, :game, :code, :comment, :used)");
    $stmt2->execute([
        'provider' => $provider,
        'system' => $system,
        'bundle' => $bundle,
        'game' => $game,
        'code' => $code,
        'comment' => $comment,
        'used' => $used
    ]);
    $_SESSION['add_provider'] = $provider;
    $_SESSION['add_system'] = $system;
    $_SESSION['add_bundle'] = $bundle;
    header("Location: ".$_SERVER['PHP_SELF']."?".http_build_query($_GET)); exit;
}

// Datensatz löschen
if (isset($_POST['delete'])) {
    $id = intval($_POST['id']);
    $stmt2 = $conn->prepare("DELETE FROM gamekeys WHERE id=:id");
    $stmt2->execute(['id' => $id]);
    header("Location: ".$_SERVER['PHP_SELF']."?".http_build_query($_GET)); exit;
}

// Hilfsfunktion für Sortier-Links
function sort_link($field, $label, $sort, $order) {
    $new_order = ($sort == $field && $order == 'asc') ? 'desc' : 'asc';
    $arrow = '';
    if ($sort == $field) $arrow = $order == 'asc' ? ' ▲' : ' ▼';
    $params = $_GET;
    $params['sort'] = $field;
    $params['order'] = $new_order;
    $url = $_SERVER['PHP_SELF'] . '?' . http_build_query($params);
    return "<a href=\"$url\">$label$arrow</a>";
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>GameKey Verwaltung</title>
    <meta charset="UTF-8">
    <style>
        table { border-collapse: collapse; }
        td, th { padding: 4px 8px; }
        th { position: relative; min-width: 60px; }
        .resizer {
            position: absolute;
            right: 0;
            top: 0;
            width: 5px;
            height: 100%;
            cursor: col-resize;
            user-select: none;
        }
        form.inline { display:inline; }
        .pagination { margin: 16px 0; }
        .pagination a, .pagination span {
            margin: 0 3px;
            padding: 4px 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            text-decoration: none;
            color: #333;
        }
        .pagination .active {
            background: #4CAF50;
            color: #fff;
            border-color: #4CAF50;
        }
        .pagination .disabled {
            color: #aaa;
            border-color: #eee;
            background: #f9f9f9;
        }
        .switch {
            position: relative;
            display: inline-block;
            width: 46px;
            height: 24px;
            vertical-align: middle;
        }
        .switch input { display:none; }
        .slider {
            position: absolute;
            cursor: pointer;
            top: 0; left: 0; right: 0; bottom: 0;
            background-color: #4CAF50;
            transition: .4s;
            border-radius: 24px;
        }
        .slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        input:checked + .slider {
            background-color: #e53935;
        }
        input:checked + .slider:before {
            transform: translateX(22px);
        }
        .switch-label {
            margin-left: 8px;
            font-size: 0.95em;
        }
        .comment-cell { max-width: 180px; word-break: break-word; }
        th a { color: inherit; text-decoration: none; }
        th a:hover { text-decoration: underline; }
        .batch-success { color: green; }
        .batch-error { color: red; }

	td input[type="text"],
	td select,
	td textarea {
    		width: 100%;
    		box-sizing: border-box;
    		min-width: 0;
	}
    </style>
    <script>
    function copyGameCode(game, code) {
        const text = game + "\t" + code;
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text).then(function() {
                // optional: Feedback
            }, function(err) {
                alert('Kopieren fehlgeschlagen');
            });
        } else {
            // Fallback für alte Browser
            const textarea = document.createElement('textarea');
            textarea.value = text;
            document.body.appendChild(textarea);
            textarea.select();
            try {
                document.execCommand('copy');
            } catch (err) {
                alert('Kopieren fehlgeschlagen');
            }
            document.body.removeChild(textarea);
        }
    }
    </script>
</head>
<body>
<h2>Neuen GameKey hinzufügen</h2>
<form method="post" id="addForm">
    Provider:
    <select name="provider" required>
        <?php foreach($provider_options as $option): ?>
            <option value="<?php echo htmlspecialchars($option); ?>" <?php if($option == $default_provider) echo "selected"; ?>>
                <?php echo htmlspecialchars($option); ?>
            </option>
        <?php endforeach; ?>
    </select>
    System:
    <select name="system" required>
        <?php foreach($system_options as $sys): ?>
            <option value="<?php echo htmlspecialchars($sys); ?>" <?php if($sys == $default_system) echo "selected"; ?>>
                <?php echo htmlspecialchars($sys); ?>
            </option>
        <?php endforeach; ?>
    </select>
    Bundle: <input type="text" name="bundle" value="<?php echo htmlspecialchars($default_bundle); ?>" required>
    Game: <input type="text" name="game" required>
    Code: <input type="text" name="code" required>
    Comment: <input type="text" name="comment">
    Used:
    <label class="switch">
        <input type="checkbox" name="used" value="1" <?php if($default_used==1) echo "checked"; ?>>
        <span class="slider"></span>
    </label>
    <span class="switch-label">No / Yes</span>
    <input type="submit" name="add" value="Hinzufügen">
</form>

<h3>Mehrere GameKeys auf einmal einfügen (CSV, eine Zeile pro Key)</h3>
<form method="post">
    <textarea name="batch_data" rows="5" cols="120" placeholder="Provider;System;Bundle;Game;Code;Comment;Used"></textarea><br>
    <input type="submit" name="batch_add" value="Mehrere GameKeys hinzufügen">
</form>
<?php if (!empty($batch_success)): ?>
    <div class="batch-success"><?php echo implode("<br>", $batch_success); ?></div>
<?php endif; ?>
<?php if (!empty($batch_errors)): ?>
    <div class="batch-error"><?php echo implode("<br>", $batch_errors); ?></div>
<?php endif; ?>

<h2>Filter</h2>
<form method="get" id="filterForm">
    Provider:
    <select name="filter_provider">
        <option value="">Alle</option>
        <?php foreach($provider_options as $option): ?>
            <option value="<?php echo htmlspecialchars($option); ?>" <?php if($option == $filter_provider) echo "selected"; ?>>
                <?php echo htmlspecialchars($option); ?>
            </option>
        <?php endforeach; ?>
    </select>
    System:
    <select name="filter_system">
        <option value="">Alle</option>
        <?php foreach($system_options as $sys): ?>
            <option value="<?php echo htmlspecialchars($sys); ?>" <?php if($sys == $filter_system) echo "selected"; ?>>
                <?php echo htmlspecialchars($sys); ?>
            </option>
        <?php endforeach; ?>
    </select>
    Used:
    <select name="filter_used">
        <option value="">Alle</option>
        <option value="1" <?php if($filter_used==='1') echo "selected"; ?>>Yes</option>
        <option value="0" <?php if($filter_used==='0') echo "selected"; ?>>No</option>
    </select>
    Zeilen je Seite:
    <select name="limit" onchange="this.form.submit()">
        <option value="25" <?php if($limit==25) echo "selected"; ?>>25</option>
        <option value="50" <?php if($limit==50) echo "selected"; ?>>50</option>
        <option value="100" <?php if($limit==100) echo "selected"; ?>>100</option>
    </select>
    Suche (Bundle/Game/Code/Comment):
    <input type="text" name="filter_search" value="<?php echo htmlspecialchars($filter_search); ?>">
    <input type="submit" value="Filtern">
    <a href="<?php echo $_SERVER['PHP_SELF']; ?>">Filter zurücksetzen</a>
</form>

<h2>Alle GameKeys</h2>
<div class="pagination">
    <?php if ($page > 1): ?>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['page'=>$page-1])); ?>">&laquo; Zurück</a>
    <?php else: ?>
        <span class="disabled">&laquo; Zurück</span>
    <?php endif; ?>
    <span>Seite <?php echo $page; ?> von <?php echo $total_pages; ?></span>
    <?php if ($page < $total_pages): ?>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['page'=>$page+1])); ?>">Vor &raquo;</a>
    <?php else: ?>
        <span class="disabled">Vor &raquo;</span>
    <?php endif; ?>
</div>
<table border="1">
    <tr>
        <th><?php echo sort_link('id', 'ID', $sort, $order); ?><div class="resizer"></div></th>
        <th><?php echo sort_link('provider', 'Provider', $sort, $order); ?><div class="resizer"></div></th>
        <th><?php echo sort_link('system', 'System', $sort, $order); ?><div class="resizer"></div></th>
        <th><?php echo sort_link('bundle', 'Bundle', $sort, $order); ?><div class="resizer"></div></th>
        <th><?php echo sort_link('game', 'Game', $sort, $order); ?><div class="resizer"></div></th>
        <th><?php echo sort_link('code', 'Code', $sort, $order); ?><div class="resizer"></div></th>
        <th><?php echo sort_link('comment', 'Comment', $sort, $order); ?><div class="resizer"></div></th>
        <th><?php echo sort_link('used', 'Used', $sort, $order); ?><div class="resizer"></div></th>
        <th>Kopieren<div class="resizer"></div></th>
        <th>Bearbeiten<div class="resizer"></div></th>
        <th>Löschen<div class="resizer"></div></th>
    </tr>
    <?php foreach($result as $row): ?>
    <tr>
        <form method="post" class="inline">
            <td>
                <?php echo htmlspecialchars($row['id']); ?>
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($row['id']); ?>">
            </td>
            <td>
                <select name="provider" required>
                    <?php foreach($provider_options as $option): ?>
                        <option value="<?php echo htmlspecialchars($option); ?>" <?php if($row['provider']==$option) echo "selected"; ?>>
                            <?php echo htmlspecialchars($option); ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if(!in_array($row['provider'], $provider_options)): ?>
                        <option value="<?php echo htmlspecialchars($row['provider']); ?>" selected><?php echo htmlspecialchars($row['provider']); ?></option>
                    <?php endif; ?>
                </select>
            </td>
            <td>
                <select name="system" required>
                    <?php foreach($system_options as $sys): ?>
                        <option value="<?php echo htmlspecialchars($sys); ?>" <?php if($row['system']==$sys) echo "selected"; ?>>
                            <?php echo htmlspecialchars($sys); ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if(!in_array($row['system'], $system_options)): ?>
                        <option value="<?php echo htmlspecialchars($row['system']); ?>" selected><?php echo htmlspecialchars($row['system']); ?></option>
                    <?php endif; ?>
                </select>
            </td>
            <td><input type="text" name="bundle" value="<?php echo htmlspecialchars($row['bundle']); ?>" required></td>
            <td><input type="text" name="game" value="<?php echo htmlspecialchars($row['game']); ?>" required></td>
            <td><input type="text" name="code" value="<?php echo htmlspecialchars($row['code']); ?>" required></td>
            <td class="comment-cell"><input type="text" name="comment" value="<?php echo htmlspecialchars($row['comment']); ?>"></td>
            <td>
                <label class="switch">
                    <input type="checkbox" name="used" value="1" <?php if($row['used']==1) echo "checked"; ?>>
                    <span class="slider"></span>
                </label>
                <span class="switch-label">No / Yes</span>
            </td>
            <td>
                <button type="button" onclick="copyGameCode('<?php echo htmlspecialchars($row['game']); ?>', '<?php echo htmlspecialchars($row['code']); ?>')">Kopieren</button>
            </td>
            <td>
                <input type="submit" name="update" value="Speichern">
            </td>
        </form>
        <form method="post" class="inline" onsubmit="return confirm('Wirklich löschen?');">
            <input type="hidden" name="id" value="<?php echo htmlspecialchars($row['id']); ?>">
            <td>
                <input type="submit" name="delete" value="Löschen">
            </td>
        </form>
    </tr>
    <?php endforeach; ?>
</table>
<div class="pagination">
    <?php if ($page > 1): ?>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['page'=>$page-1])); ?>">&laquo; Zurück</a>
    <?php else: ?>
        <span class="disabled">&laquo; Zurück</span>
    <?php endif; ?>
    <span>Seite <?php echo $page; ?> von <?php echo $total_pages; ?></span>
    <?php if ($page < $total_pages): ?>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['page'=>$page+1])); ?>">Vor &raquo;</a>
    <?php else: ?>
        <span class="disabled">Vor &raquo;</span>
    <?php endif; ?>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const table = document.querySelector('table');
    const thElements = table.querySelectorAll('th');
    thElements.forEach(function(th) {
        const resizer = th.querySelector('.resizer');
        if (!resizer) return;
        let startX, startWidth;

        resizer.addEventListener('mousedown', function(e) {
            startX = e.pageX;
            startWidth = th.offsetWidth;
            document.documentElement.style.cursor = 'col-resize';

            function onMouseMove(e) {
                const newWidth = startWidth + (e.pageX - startX);
                th.style.width = newWidth + 'px';
            }
            function onMouseUp() {
                document.removeEventListener('mousemove', onMouseMove);
                document.removeEventListener('mouseup', onMouseUp);
                document.documentElement.style.cursor = '';
            }
            document.addEventListener('mousemove', onMouseMove);
            document.addEventListener('mouseup', onMouseUp);
        });
    });
});
document.addEventListener('DOMContentLoaded', function() {
    const table = document.getElementById('gamekey-table');
    const ths = table.querySelectorAll('th');
    ths.forEach(function(th, i) {
        const resizer = th.querySelector('.resizer');
        if (!resizer) return;
        let startX, startWidth;
        resizer.addEventListener('mousedown', function(e) {
            startX = e.pageX;
            startWidth = th.offsetWidth;
            document.documentElement.style.cursor = 'col-resize';

            function onMouseMove(e) {
                const newWidth = Math.max(40, startWidth + (e.pageX - startX));
                // Setze die Breite für das th und alle tds in dieser Spalte
                th.style.width = newWidth + 'px';
                Array.from(table.rows).forEach(row => {
                    if (row.cells[i]) row.cells[i].style.width = newWidth + 'px';
                });
            }
            function onMouseUp() {
                document.removeEventListener('mousemove', onMouseMove);
                document.removeEventListener('mouseup', onMouseUp);
                document.documentElement.style.cursor = '';
            }
            document.addEventListener('mousemove', onMouseMove);
            document.addEventListener('mouseup', onMouseUp);
        });
    });
});
</script>
</body>
</html>





