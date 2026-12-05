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
$offset = ($page - 1) * $limit;

$where = [];$params = [];
if ($filter_provider !== '') {$where[] = 'provider = :provider'; $params['provider'] = $filter_provider;}
if ($filter_system !== '') {$where[] = 'system = :system'; $params['system'] = $filter_system;}
if ($filter_used !== '') {$where[] = 'used = :used'; $params['used'] = $filter_used;}
if ($filter_search !== '') {$where[] = '(bundle ILIKE :search OR game ILIKE :search OR code ILIKE :search OR comment ILIKE :search)'; $params['search'] = "%$filter_search%";}
$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$count_stmt = $conn->prepare("SELECT COUNT(*) FROM gamekeys $where_sql");
$count_stmt->execute($params);
$total_rows = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total_rows / $limit));
$sql = "SELECT * FROM gamekeys $where_sql ORDER BY $sort $order LIMIT :limit OFFSET :offset";
$stmt = $conn->prepare($sql);
foreach ($params as $key => $val) {$stmt->bindValue(":$key", $val);}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$result = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (isset($_POST['update'])) {
    verify_csrf_token();
    $stmt2 = $conn->prepare('UPDATE gamekeys SET provider=:provider, system=:system, bundle=:bundle, game=:game, code=:code, comment=:comment, used=:used WHERE id=:id');
    $stmt2->execute(['provider'=>$_POST['provider'],'system'=>$_POST['system'],'bundle'=>$_POST['bundle'],'game'=>$_POST['game'],'code'=>$_POST['code'],'comment'=>$_POST['comment'],'used'=>isset($_POST['used'])?1:0,'id'=>(int)$_POST['id']]);
    header('Location: '.$_SERVER['PHP_SELF'].'?'.http_build_query($_GET)); exit;
}

$batch_success=[];$batch_errors=[];
if (isset($_POST['batch_add'])) {
    verify_csrf_token();
    foreach (explode("\n", (string)($_POST['batch_data'] ?? '')) as $lineno=>$line) {
        $line=trim($line); if($line==='')continue;
        $parts=explode(';',$line); if(count($parts)<7){$batch_errors[]='Zeile '.($lineno+1).': Zu wenig Felder';continue;}
        [$provider,$system,$bundle,$game,$code,$comment,$used]=$parts;
        $used=trim($used); $used=(($used==='1'||strtolower($used)==='yes'||strtolower($used)==='ja'))?1:0;
        $stmt2=$conn->prepare('INSERT INTO gamekeys (provider, system, bundle, game, code, comment, used) VALUES (:provider,:system,:bundle,:game,:code,:comment,:used)');
        try {$stmt2->execute(['provider'=>trim($provider),'system'=>trim($system),'bundle'=>trim($bundle),'game'=>trim($game),'code'=>trim($code),'comment'=>trim($comment),'used'=>$used]);$batch_success[]='Zeile '.($lineno+1).': Erfolgreich eingefügt';}
        catch(Exception $e){$batch_errors[]='Zeile '.($lineno+1).': Fehler beim Einfügen';}
    }
}

if (isset($_POST['add'])) {
    verify_csrf_token();
    $stmt2=$conn->prepare('INSERT INTO gamekeys (provider, system, bundle, game, code, comment, used) VALUES (:provider,:system,:bundle,:game,:code,:comment,:used)');
    $stmt2->execute(['provider'=>$_POST['provider'],'system'=>$_POST['system'],'bundle'=>$_POST['bundle'],'game'=>$_POST['game'],'code'=>$_POST['code'],'comment'=>$_POST['comment'],'used'=>isset($_POST['used'])?1:0]);
    $_SESSION['add_provider']=$_POST['provider'];$_SESSION['add_system']=$_POST['system'];$_SESSION['add_bundle']=$_POST['bundle'];
    header('Location: '.$_SERVER['PHP_SELF'].'?'.http_build_query($_GET)); exit;
}
if (isset($_POST['delete'])) {
    verify_csrf_token();
    $stmt2=$conn->prepare('DELETE FROM gamekeys WHERE id=:id');$stmt2->execute(['id'=>(int)$_POST['id']]);
    header('Location: '.$_SERVER['PHP_SELF'].'?'.http_build_query($_GET)); exit;
}

function sort_link($field,$label,$sort,$order){$new_order=($sort==$field&&$order=='asc')?'desc':'asc';$arrow=$sort==$field?($order=='asc'?' ▲':' ▼'):'';$params=$_GET;$params['sort']=$field;$params['order']=$new_order;return '<a href="'.h($_SERVER['PHP_SELF']).'?'.h(http_build_query($params)).'">'.$label.$arrow.'</a>';}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light dark">
    <title>GameKey-Verwaltung</title>
    <script src="assets/theme.js"></script><link rel="stylesheet" href="assets/theme.css">
</head>
<body>
<header class="topbar shell">
    <a class="brand" href="index.php"><span class="brand-mark">GK</span><span>GameKeys</span></a>
    <nav class="nav" aria-label="Hauptnavigation"><a href="index.php" aria-current="page">GameKeys</a><?php if((current_user()['role']??'')==='admin'):?><a href="settings.php">Benutzer</a><?php endif;?><span>Angemeldet: <?php echo h(current_user()['username']);?></span><button class="theme-toggle" type="button" data-theme-toggle aria-label="Theme wechseln">◐</button><form method="post" action="logout.php" class="inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token());?>"><button type="submit">Abmelden</button></form></nav>
</header>
<main class="shell">
    <section class="card"><h1>GameKeys verwalten</h1><p class="subtitle">Hinzufügen, filtern und verwalten Sie Ihre Aktivierungsschlüssel.</p>
        <form method="post" id="addForm"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token());?>"><div class="grid grid-3">
            <label>Provider<select name="provider" required><?php foreach($provider_options as $option):?><option value="<?php echo h($option);?>" <?php if($option==$default_provider)echo'selected';?>><?php echo h($option);?></option><?php endforeach;?></select></label>
            <label>System<select name="system" required><?php foreach($system_options as $sys):?><option value="<?php echo h($sys);?>" <?php if($sys==$default_system)echo'selected';?>><?php echo h($sys);?></option><?php endforeach;?></select></label>
            <label>Bundle<input type="text" name="bundle" value="<?php echo h($default_bundle);?>" required></label>
            <label>Spiel<input type="text" name="game" required></label><label>Code<input type="text" name="code" required></label><label>Kommentar<input type="text" name="comment"></label>
        </div><div style="display:flex;align-items:center;justify-content:space-between;margin-top:16px"><label class="switch"><input type="checkbox" name="used" value="1"> Verwendet</label><button class="btn btn-primary" type="submit" name="add">Hinzufügen</button></div></form>
    </section>

    <section class="card" style="margin-top:16px"><h2>Mehrfachimport</h2><form method="post"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token());?>"><label>Semikolon-getrennte Daten<textarea name="batch_data" rows="5" placeholder="Provider;System;Bundle;Spiel;Code;Kommentar;Used"></textarea></label><button class="btn" type="submit" name="batch_add">Mehrere GameKeys hinzufügen</button></form><?php if($batch_success):?><div class="alert alert-success"><?php echo h(implode('<br>', $batch_success));?></div><?php endif;?><?php if($batch_errors):?><div class="alert alert-error"><?php echo h(implode('<br>', $batch_errors));?></div><?php endif;?></section>

    <section class="card" style="margin-top:16px"><h2>Filter</h2><form method="get" id="filterForm"><div class="grid grid-3"><label>Provider<select name="filter_provider"><option value="">Alle</option><?php foreach($provider_options as $option):?><option value="<?php echo h($option);?>" <?php if($option==$filter_provider)echo'selected';?>><?php echo h($option);?></option><?php endforeach;?></select></label><label>System<select name="filter_system"><option value="">Alle</option><?php foreach($system_options as $sys):?><option value="<?php echo h($sys);?>" <?php if($sys==$filter_system)echo'selected';?>><?php echo h($sys);?></option><?php endforeach;?></select></label><label>Status<select name="filter_used"><option value="">Alle</option><option value="1" <?php if($filter_used==='1')echo'selected';?>>Verwendet</option><option value="0" <?php if($filter_used==='0')echo'selected';?>>Nicht verwendet</option></select></label></div><div class="grid grid-2" style="margin-top:16px"><label>Suche<input type="search" name="filter_search" value="<?php echo h($filter_search);?>" placeholder="Bundle, Spiel, Code oder Kommentar"></label><label>Einträge pro Seite<select name="limit" onchange="this.form.submit()"><?php foreach([25,50,100] as $value):?><option value="<?php echo $value;?>" <?php if($limit==$value)echo'selected';?>><?php echo $value;?></option><?php endforeach;?></select></label></div><div style="display:flex;gap:8px;margin-top:16px"><button class="btn btn-primary" type="submit">Filtern</button><a class="btn" href="<?php echo h($_SERVER['PHP_SELF']);?>">Zurücksetzen</a></div></form></section>

    <section class="card" style="margin-top:16px"><h2>Alle GameKeys</h2><div class="pagination"><?php if($page>1):?><a href="?<?php echo h(http_build_query(array_merge($_GET,['page'=>$page-1])));?>">‹ Zurück</a><?php else:?><span class="disabled">‹ Zurück</span><?php endif;?><span>Seite <?php echo $page;?> von <?php echo $total_pages;?></span><?php if($page<$total_pages):?><a href="?<?php echo h(http_build_query(array_merge($_GET,['page'=>$page+1])));?>">Weiter ›</a><?php else:?><span class="disabled">Weiter ›</span><?php endif;?></div>
        <div class="table-wrap"><table><thead><tr><th><?php echo sort_link('id','ID',$sort,$order);?></th><th><?php echo sort_link('provider','Provider',$sort,$order);?></th><th><?php echo sort_link('system','System',$sort,$order);?></th><th><?php echo sort_link('bundle','Bundle',$sort,$order);?></th><th><?php echo sort_link('game','Spiel',$sort,$order);?></th><th><?php echo sort_link('code','Code',$sort,$order);?></th><th><?php echo sort_link('comment','Kommentar',$sort,$order);?></th><th><?php echo sort_link('used','Verwendet',$sort,$order);?></th><th>Kopieren</th><th>Aktionen</th></tr></thead><tbody>
        <?php foreach($result as $row):?><tr>
            <td><?php echo h($row['id']);?></td>
            <td><?php echo h($row['provider']);?></td><td><?php echo h($row['system']);?></td><td><?php echo h($row['bundle']);?></td><td><?php echo h($row['game']);?></td><td><?php echo h($row['code']);?></td><td><?php echo h($row['comment']);?></td><td><?php echo $row['used']?'Ja':'Nein';?></td>
            <td><button class="btn" type="button" onclick="copyGameCode(<?php echo h(json_encode($row['game']));?>,<?php echo h(json_encode($row['code']));?>)">Kopieren</button></td>
            <td><details><summary class="btn">Bearbeiten</summary><form method="post" style="margin-top:8px;min-width:300px"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token());?>"><input type="hidden" name="id" value="<?php echo h($row['id']);?>"><div class="grid"><label>Provider<input name="provider" value="<?php echo h($row['provider']);?>" required></label><label>System<input name="system" value="<?php echo h($row['system']);?>" required></label><label>Bundle<input name="bundle" value="<?php echo h($row['bundle']);?>" required></label><label>Spiel<input name="game" value="<?php echo h($row['game']);?>" required></label><label>Code<input name="code" value="<?php echo h($row['code']);?>" required></label><label>Kommentar<input name="comment" value="<?php echo h($row['comment']);?>"></label><label class="switch"><input type="checkbox" name="used" value="1" <?php if($row['used'])echo'checked';?>> Verwendet</label><button class="btn btn-primary" type="submit" name="update">Speichern</button></div></form><form method="post" class="inline" onsubmit="return confirm('Wirklich löschen?');"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token());?>"><input type="hidden" name="id" value="<?php echo h($row['id']);?>"><button class="btn btn-danger" type="submit" name="delete">Löschen</button></form></details></td>
        </tr><?php endforeach;?></tbody></table></div>
    </section>
</main>
<script>async function copyGameCode(game,code){try{await navigator.clipboard.writeText(game+'\t'+code)}catch(e){const t=document.createElement('textarea');t.value=game+'\t'+code;document.body.appendChild(t);t.select();document.execCommand('copy');t.remove()}}</script>
</body>
</html>
