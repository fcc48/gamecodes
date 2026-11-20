<?php
// db.php
$host = '192.168.1.10';
$dbname = 'gamekeys';
$user = 'dbuser';
$pass = 'dbpassword';

try {
    $conn = new PDO("pgsql:host=$host;dbname=$dbname", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Verbindungsfehler: " . $e->getMessage());
}
?>
