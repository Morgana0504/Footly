<?php
require_once "conexion.php";

$mensaje = "";
$adminExiste = (int)$conexion->query(
    "SELECT COUNT(*) FROM users WHERE role = 'admin'"
)->fetchColumn() > 0;

if ($_SERVER["REQUEST_METHOD"] === "POST" && !$adminExiste) {

    $nombre = trim($_POST["nombre"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $correo = trim($_POST["correo"] ?? "");
    $password = $_POST["password"] ?? "";

    if (
        $nombre === "" ||
        !preg_match('/^[A-Za-z0-9._-]{4,50}$/', $username) ||
        !filter_var($correo, FILTER_VALIDATE_EMAIL) ||
        strlen($password) < 10
    ) {
        $mensaje = "Verifica los datos. El usuario debe tener de 4 a 50 caracteres (letras, números, punto, guion o guion bajo) y la contraseña al menos 10 caracteres.";
    } else {

        $hash = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO users (full_name, username, email, password_hash, role)
                VALUES (?, ?, ?, ?, 'admin')";

        $stmt = $conexion->prepare($sql);

        try {
            $stmt->execute([$nombre, $username, $correo, $hash]);
            $mensaje = "Administrador creado correctamente.";
            $adminExiste = true;
        } catch (PDOException $e) {
            $mensaje = "No se pudo crear la cuenta. Comprueba que el usuario y el correo no estén registrados.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Crear administrador | Footly</title>
</head>
<body>

<h2>Crear administrador de Footly</h2>

<p><?= htmlspecialchars($mensaje) ?></p>

<?php if (!$adminExiste): ?>

<form method="POST">
    <label>Nombre completo</label>
    <input type="text" name="nombre" required>

    <br><br>

    <label>Nombre de usuario</label>
    <input type="text" name="username" pattern="[A-Za-z0-9._\-]{4,50}" required>

    <br><br>

    <label>Correo electrónico</label>
    <input type="email" name="correo" required>

    <br><br>

    <label>Contraseña</label>
    <input type="password" name="password" minlength="10" required>

    <br><br>

    <button type="submit">Crear administrador</button>
</form>

<?php else: ?>

<p>Ya existe una cuenta administrativa. No es posible crear otra desde este archivo.</p>

<?php endif; ?>

</body>
</html>
