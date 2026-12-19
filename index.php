<?php
session_start();
require_once 'db.php';

$provider_options = ["Cubic", "Desura", "DIG", "Fanatical", "Flying", "GoGo", "GreenMan", "Groupees", "Humble", "Indiegala", "LazyGuys", "Otaku", "OTHER"];
sort($provider_options);
$system_options = ["EA", "DESURA", "GOG", "ITCH", "STEAM", "OTHER"];
sort($system_options);

$default_provider = isset($_SESSION['add_provider']) && in_array($_SESSION['add_provider'], $provider_options) ? $_SESSION['add_provider'] : 'Indiegala';
$default_system = isset($_SESSION['add_system']) && in_array($_SESSION['add_system'], $system_options) ? $_SESSION['add_system'] : 'STEAM';
$default_bundle = $_SESSION['add_bundle'] ?? '';
$default_used = 0;

$filter_provider = $_GET['filter_provider'] ?? '';
$filter_system = $_GET['filter_system'] ?? '';
$filter_used = $_GET['filter_used'] ?? '';
$filter_search = $_GET['filter_search'] ?? '';

$valid_limits = [25, 50, 100];
$limit = isset($_GET['limit']) && in_array((int) $_GET['limit'], $valid_limits, true) ? (int) $_GET['limit'] : 25;
$sortable_fields = ['id', 'provider', 'system', 'bundle', 'game', 'code', 'comment', 'used'];
$sort = $_GET['sort'] ?? 'id';
$sort = in_array($sort, $sortable_fields, true) ? $sort : 'id';
$order = strtolower($_GET['order'] ?? 'desc');
$order = $order === 'asc' ? 'asc' : 'desc';
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;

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

$count_stmt = $conn->prepare("SELECT COUNT(*) FROM gamekeys $where_sql");
$count_stmt->execute($params);
$total_rows = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total_rows / $limit));
$page = min($page, $total_pages);
$offset = ($page - 1) * $limit;

$sql = "SELECT * FROM gamekeys $where_sql ORDER BY $sort $order LIMIT :limit OFFSET :offset";
$stmt = $conn->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue(":$key", $val);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$result = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (isset($_POST['update'])) {
    verify_csrf_token();
    $stmt2 = $conn->prepare('UPDATE gamekeys SET provider=:provider, system=:system, bundle=:bundle, game=:game, code=:code, comment=:comment, used=:used WHERE id=:id');
    $stmt2->execute([
        'provider' => $_POST['provider'],
        'system' => $_POST['system'],
        'bundle' => $_POST['bundle'],
        'game' => $_POST['game'],
        'code' => $_POST['code'],
        'comment' => $_POST['comment'],
        'used' => isset($_POST['used']) ? 1 : 0,
        'id' => (int) $_POST['id'],
    ]);
    header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
    exit;
}

$batch_success = [];
$batch_errors = [];
if (isset($_POST['batch_add'])) {
    verify_csrf_token();
    foreach (explode("\n", (string) ($_POST['batch_data'] ?? '')) as $lineno => $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $parts = explode(';', $line);
        if (count($parts) < 7) {
            $batch_errors[] = t('batch_err_fields', ['line' => $lineno + 1]);
            continue;
        }
        [$provider, $system, $bundle, $game, $code, $comment, $used] = $parts;
        $used = trim($used);
        $used = ($used === '1' || strtolower($used) === 'yes' || strtolower($used) === 'ja') ? 1 : 0;
        $stmt2 = $conn->prepare('INSERT INTO gamekeys (provider, system, bundle, game, code, comment, used) VALUES (:provider,:system,:bundle,:game,:code,:comment,:used)');
        try {
            $stmt2->execute([
                'provider' => trim($provider),
                'system' => trim($system),
                'bundle' => trim($bundle),
                'game' => trim($game),
                'code' => trim($code),
                'comment' => trim($comment),
                'used' => $used,
            ]);
            $batch_success[] = t('batch_ok_inserted', ['line' => $lineno + 1]);
        } catch (Exception $e) {
            $batch_errors[] = t('batch_err_insert', ['line' => $lineno + 1]);
        }
    }
}

if (isset($_POST['add'])) {
    verify_csrf_token();
    $stmt2 = $conn->prepare('INSERT INTO gamekeys (provider, system, bundle, game, code, comment, used) VALUES (:provider,:system,:bundle,:game,:code,:comment,:used)');
    $stmt2->execute([
        'provider' => $_POST['provider'],
        'system' => $_POST['system'],
        'bundle' => $_POST['bundle'],
        'game' => $_POST['game'],
        'code' => $_POST['code'],
        'comment' => $_POST['comment'],
        'used' => isset($_POST['used']) ? 1 : 0,
    ]);
    $_SESSION['add_provider'] = $_POST['provider'];
    $_SESSION['add_system'] = $_POST['system'];
    $_SESSION['add_bundle'] = $_POST['bundle'];
    header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
    exit;
}

if (isset($_POST['toggle_used'])) {
    verify_csrf_token();
    $id = (int) ($_POST['id'] ?? 0);
    $new_used = false;
    if ($id > 0) {
        $stmt2 = $conn->prepare('UPDATE gamekeys SET used = CASE WHEN used = 1 THEN 0 ELSE 1 END WHERE id = :id RETURNING used');
        $stmt2->execute(['id' => $id]);
        $new_used = $stmt2->fetchColumn();
    }
    $wants_json = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch')
        || strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    if ($wants_json) {
        header('Content-Type: application/json; charset=UTF-8');
        if ($new_used === false) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => t('err_entry_not_found')]);
        } else {
            echo json_encode(['ok' => true, 'id' => $id, 'used' => (int) $new_used]);
        }
        exit;
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
    exit;
}

if (isset($_POST['delete'])) {
    verify_csrf_token();
    $stmt2 = $conn->prepare('DELETE FROM gamekeys WHERE id=:id');
    $stmt2->execute(['id' => (int) $_POST['id']]);
    header('Location: ' . $_SERVER['PHP_SELF'] . '?' . http_build_query($_GET));
    exit;
}

function sort_link($field, $label, $sort, $order) {
    $new_order = ($sort == $field && $order == 'asc') ? 'desc' : 'asc';
    $arrow = $sort == $field ? ($order == 'asc' ? ' ▲' : ' ▼') : '';
    $params = $_GET;
    $params['sort'] = $field;
    $params['order'] = $new_order;
    return '<a href="' . h($_SERVER['PHP_SELF']) . '?' . h(http_build_query($params)) . '">' . h($label) . $arrow . '</a>';
}

function sort_aria($field, $sort, $order) {
    if ($sort !== $field) {
        return '';
    }
    return ' aria-sort="' . ($order === 'asc' ? 'ascending' : 'descending') . '" class="sort-active"';
}

function render_pagination($page, $total_pages) {
    $html = '<nav class="pagination" aria-label="' . h(t('pagination_aria')) . '">';
    if ($page > 1) {
        $html .= '<a href="?' . h(http_build_query(array_merge($_GET, ['page' => 1]))) . '" aria-label="' . h(t('pagination_first')) . '">«</a>';
        $html .= '<a href="?' . h(http_build_query(array_merge($_GET, ['page' => $page - 1]))) . '" rel="prev">' . h(t('pagination_prev')) . '</a>';
    } else {
        $html .= '<span class="disabled" aria-hidden="true">«</span>';
        $html .= '<span class="disabled">' . h(t('pagination_prev')) . '</span>';
    }
    $html .= '<span class="page-info">' . h(t('pagination_info', ['page' => $page, 'pages' => $total_pages])) . '</span>';
    if ($page < $total_pages) {
        $html .= '<a href="?' . h(http_build_query(array_merge($_GET, ['page' => $page + 1]))) . '" rel="next">' . h(t('pagination_next')) . '</a>';
        $html .= '<a href="?' . h(http_build_query(array_merge($_GET, ['page' => $total_pages]))) . '" aria-label="' . h(t('pagination_last')) . '">»</a>';
    } else {
        $html .= '<span class="disabled">' . h(t('pagination_next')) . '</span>';
        $html .= '<span class="disabled" aria-hidden="true">»</span>';
    }
    $html .= '</nav>';
    return $html;
}

$css_ver = @filemtime(__DIR__ . '/assets/theme.css') ?: 1;
$js_ver = @filemtime(__DIR__ . '/assets/theme.js') ?: 1;
$has_batch_feedback = !empty($batch_success) || !empty($batch_errors);
$has_active_filter = ($filter_provider !== '' || $filter_system !== '' || $filter_used !== '' || $filter_search !== '');
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="<?php echo h(current_lang()); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <title><?php echo h(t('index_title')); ?></title>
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
            <a href="index.php" aria-current="page"><?php echo h(t('nav_keys')); ?></a>
            <?php if ((current_user()['role'] ?? '') === 'admin'): ?>
                <a href="settings.php"><?php echo h(t('nav_users')); ?></a>
            <?php endif; ?>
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
            <h1><?php echo h(t('index_heading')); ?></h1>
            <p class="subtitle"><?php echo h(t('index_subtitle')); ?></p>
        </div>
        <span class="stat-pill"><?php echo $total_rows; ?> <?php echo h($total_rows === 1 ? t('entry_singular') : t('entry_plural')); ?><?php echo $has_active_filter ? ' ' . h(t('filtered_suffix')) : ''; ?></span>
    </div>

    <details class="card card-collapsible" data-collapsible-key="add-key" data-default-open="desktop">
        <summary>
            <span><?php echo h(t('add_section_title')); ?><span class="summary-meta"><?php echo h(t('add_section_meta')); ?></span></span>
        </summary>
        <div class="card-collapsible-body">
            <form method="post" id="addForm">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                <div class="grid grid-3">
                    <label><?php echo h(t('field_provider')); ?>
                        <select name="provider" required>
                            <?php foreach ($provider_options as $option): ?>
                                <option value="<?php echo h($option); ?>" <?php if ($option == $default_provider) echo 'selected'; ?>><?php echo h($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label><?php echo h(t('field_system')); ?>
                        <select name="system" required>
                            <?php foreach ($system_options as $sys): ?>
                                <option value="<?php echo h($sys); ?>" <?php if ($sys == $default_system) echo 'selected'; ?>><?php echo h($sys); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label><?php echo h(t('field_bundle')); ?>
                        <input type="text" name="bundle" value="<?php echo h($default_bundle); ?>" required>
                    </label>
                    <label><?php echo h(t('field_game')); ?>
                        <input type="text" name="game" required>
                    </label>
                    <label><?php echo h(t('field_code')); ?>
                        <input type="text" name="code" required autocapitalize="none" autocorrect="off" spellcheck="false">
                    </label>
                    <label><?php echo h(t('field_comment')); ?>
                        <input type="text" name="comment">
                    </label>
                </div>
                <div class="form-footer">
                    <label class="switch">
                        <input type="checkbox" name="used" value="1">
                        <?php echo h(t('field_used')); ?>
                    </label>
                    <button class="btn btn-primary" type="submit" name="add"><?php echo h(t('btn_add')); ?></button>
                </div>
            </form>
        </div>
    </details>

    <details class="card card-collapsible" data-collapsible-key="batch-import" <?php if ($has_batch_feedback) echo 'open data-force-open="1"'; ?>>
        <summary>
            <span><?php echo h(t('batch_section_title')); ?><span class="summary-meta"><?php echo h(t('batch_section_meta')); ?></span></span>
        </summary>
        <div class="card-collapsible-body">
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                <label><?php echo h(t('batch_label')); ?>
                    <textarea name="batch_data" rows="5" placeholder="<?php echo h(t('batch_placeholder')); ?>" autocapitalize="none" autocorrect="off" spellcheck="false"></textarea>
                </label>
                <div class="form-footer">
                    <span class="muted"><?php echo h(t('batch_format_hint')); ?></span>
                    <button class="btn btn-primary" type="submit" name="batch_add"><?php echo h(t('batch_submit')); ?></button>
                </div>
            </form>
            <?php if ($batch_success): ?>
                <div class="alert alert-success" role="status"><?php echo implode('<br>', array_map('h', $batch_success)); ?></div>
            <?php endif; ?>
            <?php if ($batch_errors): ?>
                <div class="alert alert-error" role="alert"><?php echo implode('<br>', array_map('h', $batch_errors)); ?></div>
            <?php endif; ?>
        </div>
    </details>

    <section class="card" aria-labelledby="filter-heading">
        <h2 id="filter-heading"><?php echo h(t('filter_heading')); ?></h2>
        <form method="get" id="filterForm">
            <div class="filter-grid">
                <label class="filter-search-field"><?php echo h(t('filter_search')); ?>
                    <input type="search" name="filter_search" value="<?php echo h($filter_search); ?>" placeholder="<?php echo h(t('filter_search_placeholder')); ?>" enterkeyhint="search">
                </label>
                <label><?php echo h(t('field_provider')); ?>
                    <select name="filter_provider">
                        <option value=""><?php echo h(t('option_all')); ?></option>
                        <?php foreach ($provider_options as $option): ?>
                            <option value="<?php echo h($option); ?>" <?php if ($option == $filter_provider) echo 'selected'; ?>><?php echo h($option); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><?php echo h(t('field_system')); ?>
                    <select name="filter_system">
                        <option value=""><?php echo h(t('option_all')); ?></option>
                        <?php foreach ($system_options as $sys): ?>
                            <option value="<?php echo h($sys); ?>" <?php if ($sys == $filter_system) echo 'selected'; ?>><?php echo h($sys); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><?php echo h(t('filter_status')); ?>
                    <select name="filter_used">
                        <option value=""><?php echo h(t('option_all')); ?></option>
                        <option value="1" <?php if ($filter_used === '1') echo 'selected'; ?>><?php echo h(t('status_used')); ?></option>
                        <option value="0" <?php if ($filter_used === '0') echo 'selected'; ?>><?php echo h(t('status_unused_filter')); ?></option>
                    </select>
                </label>
                <label><?php echo h(t('filter_per_page')); ?>
                    <select name="limit" onchange="this.form.submit()">
                        <?php foreach ($valid_limits as $value): ?>
                            <option value="<?php echo $value; ?>" <?php if ($limit == $value) echo 'selected'; ?>><?php echo $value; ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="filter-actions">
                    <button class="btn btn-primary" type="submit"><?php echo h(t('btn_filter')); ?></button>
                    <a class="btn" href="<?php echo h($_SERVER['PHP_SELF']); ?>"><?php echo h(t('btn_reset')); ?></a>
                </div>
            </div>
        </form>
    </section>

    <section class="card card-table" aria-labelledby="keys-heading">
        <div class="card-table-header">
            <h2 id="keys-heading"><?php echo h(t('table_heading')); ?></h2>
            <span class="muted"><?php echo h(t('table_meta', ['total' => $total_rows, 'page' => $page, 'pages' => $total_pages])); ?></span>
        </div>

        <?php echo render_pagination($page, $total_pages); ?>

        <div class="table-wrap">
            <table class="responsive-table keys-table">
                <thead>
                    <tr>
                        <th<?php echo sort_aria('id', $sort, $order); ?>><?php echo sort_link('id', t('field_id'), $sort, $order); ?></th>
                        <th<?php echo sort_aria('provider', $sort, $order); ?>><?php echo sort_link('provider', t('field_provider'), $sort, $order); ?></th>
                        <th<?php echo sort_aria('system', $sort, $order); ?>><?php echo sort_link('system', t('field_system'), $sort, $order); ?></th>
                        <th<?php echo sort_aria('bundle', $sort, $order); ?>><?php echo sort_link('bundle', t('field_bundle'), $sort, $order); ?></th>
                        <th<?php echo sort_aria('game', $sort, $order); ?>><?php echo sort_link('game', t('field_game'), $sort, $order); ?></th>
                        <th<?php echo sort_aria('code', $sort, $order); ?>><?php echo sort_link('code', t('field_code'), $sort, $order); ?></th>
                        <th<?php echo sort_aria('comment', $sort, $order); ?>><?php echo sort_link('comment', t('field_comment'), $sort, $order); ?></th>
                        <th<?php echo sort_aria('used', $sort, $order); ?>><?php echo sort_link('used', t('field_used'), $sort, $order); ?></th>
                        <th><?php echo h(t('field_actions')); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($result)): ?>
                        <tr>
                            <td colspan="9" class="empty-state"><?php echo h(t('empty_state')); ?><?php if ($has_active_filter): ?> <?php echo h(t('empty_state_filtered')); ?><?php endif; ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($result as $row): ?>
                            <?php $is_used = !empty($row['used']); ?>
                            <tr class="<?php echo $is_used ? 'is-used' : ''; ?>">
                                <td class="cell-id" data-label="<?php echo h(t('field_id')); ?>">#<?php echo h($row['id']); ?></td>
                                <td class="cell-provider" data-label="<?php echo h(t('field_provider')); ?>"><?php echo h($row['provider']); ?></td>
                                <td class="cell-system" data-label="<?php echo h(t('field_system')); ?>"><?php echo h($row['system']); ?></td>
                                <td class="cell-bundle<?php echo trim((string) $row['bundle']) === '' ? ' is-empty' : ''; ?>" data-label="<?php echo h(t('field_bundle')); ?>"><?php echo h($row['bundle']); ?></td>
                                <td class="cell-game" data-label="<?php echo h(t('field_game')); ?>"><?php echo h($row['game']); ?></td>
                                <td class="cell-code" data-label="<?php echo h(t('field_code')); ?>"><span class="code-value"><?php echo h($row['code']); ?></span></td>
                                <td class="cell-comment<?php echo trim((string) $row['comment']) === '' ? ' is-empty' : ''; ?>" data-label="<?php echo h(t('field_comment')); ?>"><?php echo h($row['comment']); ?></td>
                                <td class="cell-used" data-label="<?php echo h(t('field_used')); ?>">
                                    <span class="badge <?php echo $is_used ? 'badge-used' : 'badge-free'; ?>"><?php echo h($is_used ? t('status_used') : t('status_open')); ?></span>
                                </td>
                                <td class="cell-actions" data-label="<?php echo h(t('field_actions')); ?>">
                                    <div class="row-actions">
                                        <button
                                            class="btn btn-sm btn-copy"
                                            type="button"
                                            data-copy-btn
                                            data-game="<?php echo h($row['game']); ?>"
                                            data-code="<?php echo h($row['code']); ?>"
                                        ><?php echo h(t('btn_copy')); ?></button>
                                        <form method="post" class="inline toggle-used-form" data-toggle-used-form>
                                            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                                            <input type="hidden" name="id" value="<?php echo h($row['id']); ?>">
                                            <input type="hidden" name="toggle_used" value="1">
                                            <button
                                                class="btn btn-sm btn-toggle-used<?php echo $is_used ? ' is-used-state' : ''; ?>"
                                                type="submit"
                                                aria-pressed="<?php echo $is_used ? 'true' : 'false'; ?>"
                                                title="<?php echo h($is_used ? t('btn_mark_open_title') : t('btn_mark_used_title')); ?>"
                                            ><?php echo h($is_used ? t('btn_mark_open') : t('btn_mark_used')); ?></button>
                                        </form>
                                        <button
                                            class="btn btn-sm"
                                            type="button"
                                            data-edit-btn
                                            data-id="<?php echo h($row['id']); ?>"
                                            data-provider="<?php echo h($row['provider']); ?>"
                                            data-system="<?php echo h($row['system']); ?>"
                                            data-bundle="<?php echo h($row['bundle']); ?>"
                                            data-game="<?php echo h($row['game']); ?>"
                                            data-code="<?php echo h($row['code']); ?>"
                                            data-comment="<?php echo h($row['comment']); ?>"
                                            data-used="<?php echo $is_used ? '1' : '0'; ?>"
                                        ><?php echo h(t('btn_edit')); ?></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
            <?php echo render_pagination($page, $total_pages); ?>
        <?php endif; ?>
    </section>
</main>

<dialog id="editDialog" class="modal" aria-labelledby="editDialogTitle">
    <div class="modal-header">
        <h2 id="editDialogTitle" data-edit-title><?php echo h(t('edit_dialog_default_title')); ?></h2>
        <button class="btn modal-close" type="button" data-dialog-close aria-label="<?php echo h(t('dialog_close_aria')); ?>">×</button>
    </div>
    <div class="modal-body">
        <form id="editForm" method="post">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="id" value="">
            <div class="grid grid-2">
                <label><?php echo h(t('field_provider')); ?>
                    <input name="provider" list="provider-options" required>
                </label>
                <label><?php echo h(t('field_system')); ?>
                    <input name="system" list="system-options" required>
                </label>
            </div>
            <div class="grid" style="margin-top:14px">
                <label><?php echo h(t('field_bundle')); ?>
                    <input name="bundle" required>
                </label>
                <label><?php echo h(t('field_game')); ?>
                    <input name="game" required>
                </label>
                <label><?php echo h(t('field_code')); ?>
                    <input name="code" required autocapitalize="none" autocorrect="off" spellcheck="false">
                </label>
                <label><?php echo h(t('field_comment')); ?>
                    <input name="comment">
                </label>
                <label class="switch">
                    <input type="checkbox" name="used" value="1">
                    <?php echo h(t('field_used')); ?>
                </label>
            </div>
        </form>
        <form id="deleteForm" method="post" onsubmit="return confirm(<?php echo h(json_encode(t('delete_key_confirm'))); ?>);">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="id" value="">
        </form>
        <div class="modal-footer">
            <button class="btn btn-danger" type="submit" name="delete" form="deleteForm"><?php echo h(t('btn_delete')); ?></button>
            <div class="modal-footer-right">
                <button class="btn" type="button" data-dialog-close><?php echo h(t('btn_cancel')); ?></button>
                <button class="btn btn-primary" type="submit" name="update" form="editForm"><?php echo h(t('btn_save')); ?></button>
            </div>
        </div>
    </div>
</dialog>

<datalist id="provider-options">
    <?php foreach ($provider_options as $option): ?>
        <option value="<?php echo h($option); ?>"></option>
    <?php endforeach; ?>
</datalist>
<datalist id="system-options">
    <?php foreach ($system_options as $sys): ?>
        <option value="<?php echo h($sys); ?>"></option>
    <?php endforeach; ?>
</datalist>
</body>
</html>
