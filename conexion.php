<?php

/*
|--------------------------------------------------------------------------
| CONEXIÓN A LA BASE DE DATOS
|--------------------------------------------------------------------------
| Las credenciales nunca se escriben en el código:
| 1. En Docker se leen de variables de entorno (DB_HOST, DB_NAME, ...),
|    que Docker Compose toma del archivo .env.
| 2. En XAMPP se leen del archivo local config/database.local.php.
| Ninguno de los dos archivos se sube al repositorio.
*/

$configuracionLocal = [];

$rutaLocal = __DIR__ . '/config/database.local.php';

if (file_exists($rutaLocal)) {
    $configuracionLocal = require $rutaLocal;
}

$host = getenv('DB_HOST') ?: ($configuracionLocal['host'] ?? 'localhost');
$dbname = getenv('DB_NAME') ?: ($configuracionLocal['dbname'] ?? 'footly');
$username = getenv('DB_USER') ?: ($configuracionLocal['username'] ?? 'root');
$port = getenv('DB_PORT') ?: ($configuracionLocal['port'] ?? '3306');

$password = getenv('DB_PASSWORD');

if ($password === false) {
    $password = $configuracionLocal['password'] ?? '';
}

try {

    $conexion = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $conexion->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $conexion->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    // Se registra el error sin mostrar credenciales al usuario.
    error_log($e->getMessage());

    die("Error: No se pudo conectar con la base de datos.");

}
?>
