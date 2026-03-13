<?php
// Conexion a la base de datos (datos reales).
$servername = "localhost";
$username_db = "cbtisco9_sistem1t4";
$password_db = "S15t3m4CBTis24_";
$dbname = "cbtisco9_cbtis242";

$link = new mysqli($servername, $username_db, $password_db, $dbname);

if ($link->connect_error) {
    die("Error de conexion: " . $link->connect_error);
}

if (!$link->set_charset("utf8mb4")) {
    die("No se pudo establecer charset utf8mb4: " . $link->error);
}
?>