<?php
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

verify_csrf_token();
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid game key.');
}

$stmt = $conn->prepare('UPDATE gamekeys SET used = CASE WHEN used = 1 THEN 0 ELSE 1 END WHERE id = :id');
$stmt->execute(['id' => $id]);

// Only accept a URL query string, never an arbitrary redirect target.
$returnQuery = (string) ($_POST['return_query'] ?? '');
if ($returnQuery !== '' && $returnQuery[0] === '?') {
    $query = [];
    parse_str(substr($returnQuery, 1), $query);
    $suffix = $query ? '?' . http_build_query($query) : '';
} else {
    $suffix = '';
}

header('Location: index.php' . $suffix, true, 303);
exit;
