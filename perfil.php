<?php
require_once "auth.php";
require_once "conexion.php";

// Comprobar que exista una sesión iniciada.
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["rol"])
) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$rol = $_SESSION["rol"];

$errores = [];
$mensaje = "";

// Crear token de seguridad para los formularios.
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

// Función para proteger la salida HTML.
function e($valor) {
    return htmlspecialchars(
        (string) ($valor ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Consultar exclusivamente al usuario de la sesión.
function obtenerPerfil($conexion, $userId) {
    $sql = "SELECT
                u.id,
                u.full_name,
                u.username,
                u.email,
                u.phone,
                u.password_hash,
                u.role,
                c.company_name,
                c.address
            FROM users u
            LEFT JOIN customers c ON c.user_id = u.id
            WHERE u.id = :id
            LIMIT 1";

    $stmt = $conexion->prepare($sql);
    $stmt->execute(["id" => $userId]);

    return $stmt->fetch();
}

$perfil = obtenerPerfil($conexion, $userId);

if (!$perfil) {
    session_destroy();
    header("Location: login.php");
    exit;
}

// PROCESAR FORMULARIOS
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validar token CSRF.
    $tokenRecibido = $_POST["csrf_token"] ?? "";

    if (
        !is_string($tokenRecibido) ||
        !hash_equals($csrfToken, $tokenRecibido)
    ) {
        $errores[] = "La solicitud no es válida. Recarga la página e inténtalo nuevamente.";

    } else {

        $accion = $_POST["accion"] ?? "";

        // ACTUALIZAR DATOS DEL PERFIL
        if ($accion === "actualizar_perfil") {

            $nombre = trim($_POST["full_name"] ?? "");
            $username = trim($_POST["username"] ?? "");
            $correo = trim($_POST["email"] ?? "");
            $telefono = trim($_POST["phone"] ?? "");

            $empresa = trim($_POST["company_name"] ?? "");
            $direccion = trim($_POST["address"] ?? "");

            // Validaciones.
            if ($nombre === "" || mb_strlen($nombre) > 120) {
                $errores[] = "Ingresa un nombre válido de máximo 120 caracteres.";
            }

            if (!preg_match('/^[A-Za-z0-9._-]{4,50}$/', $username)) {
                $errores[] = "El usuario debe tener entre 4 y 50 caracteres y solo puede contener letras, números, puntos, guiones y guiones bajos.";
            }

            if (
                !filter_var($correo, FILTER_VALIDATE_EMAIL) ||
                mb_strlen($correo) > 150
            ) {
                $errores[] = "Ingresa un correo electrónico válido.";
            }

            if (mb_strlen($telefono) > 25) {
                $errores[] = "El teléfono no debe superar los 25 caracteres.";
            }

            if (
                $rol === "customer" &&
                (
                    mb_strlen($empresa) > 150 ||
                    mb_strlen($direccion) > 255
                )
            ) {
                $errores[] = "La empresa o dirección supera la longitud permitida.";
            }

            // Verificar que username y correo no pertenezcan a otro usuario.
            if (empty($errores)) {
                $sql = "SELECT id
                        FROM users
                        WHERE (username = :username OR email = :email)
                          AND id <> :id
                        LIMIT 1";

                $stmt = $conexion->prepare($sql);
                $stmt->execute([
                    "username" => $username,
                    "email" => $correo,
                    "id" => $userId
                ]);

                if ($stmt->fetch()) {
                    $errores[] = "El nombre de usuario o correo electrónico ya está registrado.";
                }
            }

            // Guardar cambios.
            if (empty($errores)) {

                try {
                    $conexion->beginTransaction();

                    $sql = "UPDATE users
                            SET
                                full_name = :nombre,
                                username = :username,
                                email = :email,
                                phone = :telefono,
                                updated_at = CURRENT_TIMESTAMP
                            WHERE id = :id";

                    $stmt = $conexion->prepare($sql);

                    $stmt->execute([
                        "nombre" => $nombre,
                        "username" => $username,
                        "email" => $correo,
                        "telefono" => $telefono !== "" ? $telefono : null,
                        "id" => $userId
                    ]);
 
                    // Sincronizar únicamente el teléfono del cliente.
                    if ($rol === "customer") {

                        $sql = "UPDATE customers
                                SET phone = :phone
                                WHERE user_id = :user_id";

                        $stmt = $conexion->prepare($sql);

                        $stmt->execute([
                            "phone" => $telefono !== "" ? $telefono : null,
                            "user_id" => $userId
                        ]);
                    }

                    $conexion->commit();

                    // Actualizar los datos de la sesión.
                    $_SESSION["nombre"] = $nombre;
                    $_SESSION["username"] = $username;
                    $_SESSION["correo"] = $correo;
                    $_SESSION["telefono"] = $telefono;

                    $mensaje = "Los datos de tu perfil se actualizaron correctamente.";

                } catch (PDOException $e) {

                    if ($conexion->inTransaction()) {
                        $conexion->rollBack();
                    }

                    error_log($e->getMessage());

                    if ($e->getCode() === "23000") {
                        $errores[] = "El nombre de usuario o correo ya está registrado.";
                    } else {
                        $errores[] = "No fue posible actualizar el perfil. Inténtalo nuevamente.";
                    }
                }
            }
        }

        // CAMBIAR CONTRASEÑA
        elseif ($accion === "cambiar_password") {

            $actual = $_POST["password_actual"] ?? "";
            $nueva = $_POST["password_nueva"] ?? "";
            $confirmacion = $_POST["password_confirmacion"] ?? "";

            if ($actual === "" || $nueva === "" || $confirmacion === "") {
                $errores[] = "Completa los tres campos de contraseña.";
            } elseif (!password_verify($actual, $perfil["password_hash"])) {
                $errores[] = "La contraseña actual es incorrecta.";
            } elseif (strlen($nueva) < 10) {
                $errores[] = "La nueva contraseña debe tener al menos 10 caracteres.";
            } elseif ($nueva !== $confirmacion) {
                $errores[] = "La nueva contraseña y su confirmación no coinciden.";
            } elseif ($actual === $nueva) {
                $errores[] = "La nueva contraseña debe ser diferente de la actual.";
            }

            if (empty($errores)) {
                try {
                    $nuevoHash = password_hash(
                        $nueva,
                        PASSWORD_DEFAULT
                    );

                    $sql = "UPDATE users
                            SET password_hash = :password
                            WHERE id = :id";

                    $stmt = $conexion->prepare($sql);

                    $stmt->execute([
                        "password" => $nuevoHash,
                        "id" => $userId
                    ]);

                    $mensaje = "Tu contraseña se cambió correctamente.";

                } catch (PDOException $e) {
                    error_log($e->getMessage());
                    $errores[] = "No fue posible cambiar la contraseña.";
                }
            }
        }

        else {
            $errores[] = "La acción solicitada no es válida.";
        }
    }

    // Consultar nuevamente los datos actualizados.
    $perfil = obtenerPerfil($conexion, $userId);
}

// Determinar la etiqueta del rol.
$nombreRol = $rol === "admin" ? "Administrador" : "Cliente";
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Mi perfil | Footly</title>

    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="CSS/general.css">
    <link rel="stylesheet" href="CSS/perfil.css">
    <link rel="stylesheet" href="CSS/notificaciones.css">
    <script src="JS/notificaciones.js"></script>
</head>

<body>

<div class="profile-page">

    <header class="profile-header">

        <a href="<?= $rol === "admin" ? "admin_pedidos_conectados.php" : "catalogo.php" ?>"
           class="profile-logo">
            Footly<span>.</span>
        </a>

        <a class="back-link"
           href="<?= $rol === "admin" ? "admin_pedidos_conectados.php" : "catalogo.php" ?>">
            ← Volver al <?= $rol === "admin" ? "panel administrativo" : "catálogo" ?>
        </a>

    </header>

    <main class="profile-container">

        <div class="profile-intro">
            <span class="profile-eyebrow">CUENTA / CONFIGURACIÓN</span>
            <h1>Mi perfil<span>.</span></h1>
            <p>Consulta y administra la información de tu cuenta.</p>
        </div>

        <?php if (!empty($mensaje)): ?>
            <div class="profile-alert success" role="status">
                <?= e($mensaje) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errores)): ?>
            <div class="profile-alert error" role="alert">
                <strong>No se pudieron completar los cambios:</strong>
                <ul>
                    <?php foreach ($errores as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <section class="profile-card">

            <div class="profile-card-heading">
                <div class="profile-avatar">
                    <?= e(mb_strtoupper(mb_substr($perfil["full_name"], 0, 1))) ?>
                </div>

                <div>
                    <h2><?= e($perfil["full_name"]) ?></h2>
                    <p><?= e($perfil["email"]) ?></p>
                </div>

                <span class="role-badge">
                    <?= e($nombreRol) ?>
                </span>
            </div>

            <div class="profile-divider"></div>

            <form method="POST" action="perfil.php" class="profile-form">

                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="accion" value="actualizar_perfil">

                <div class="form-section-heading">
                    <span>01 / INFORMACIÓN PERSONAL</span>
                    <h3>Datos de la cuenta</h3>
                    <p>Actualiza la información asociada a tu usuario.</p>
                </div>

                <div class="profile-grid">

                    <label class="profile-field">
                        Nombre completo
                        <input
                            type="text"
                            name="full_name"
                            maxlength="120"
                            value="<?= e($perfil["full_name"]) ?>"
                            required
                        >
                    </label>

                    <label class="profile-field">
                        Nombre de usuario
                        <input
                            type="text"
                            name="username"
                            minlength="4"
                            maxlength="50"
                            pattern="[A-Za-z0-9._-]{4,50}"
                            value="<?= e($perfil["username"]) ?>"
                            required
                        >
                        <small>De 4 a 50 caracteres. Se permiten letras, números, puntos, guiones y guiones bajos.</small>
                    </label>

                    <label class="profile-field">
                        Correo electrónico
                        <input
                            type="email"
                            name="email"
                            maxlength="150"
                            value="<?= e($perfil["email"]) ?>"
                            required
                        >
                    </label>

                    <label class="profile-field">
                        Teléfono
                        <input
                            type="tel"
                            name="phone"
                            maxlength="25"
                            value="<?= e($perfil["phone"]) ?>"
                            placeholder="Ej. 441 123 4567"
                        >
                    </label>

                    <label class="profile-field">
                        Tipo de cuenta
                        <input
                            type="text"
                            value="<?= e($nombreRol) ?>"
                            readonly
                            class="readonly-field"
                        >
                        <small>El tipo de cuenta no puede modificarse desde el perfil.</small>
                    </label>

                    <?php if ($rol === "customer"): ?>

                        <div class="profile-field">
    <label for="company_name">Nombre de empresa o negocio</label>
    <input
        type="text"
        id="company_name"
        value="<?= e($perfil["company_name"] ?? "") ?>"
        readonly
        disabled
    >
    <small>Este dato únicamente puede ser modificado por el administrador.</small>
</div>

<div class="profile-field">
    <label for="address">Dirección</label>
    <input
        type="text"
        id="address"
        value="<?= e($perfil["address"] ?? "") ?>"
        readonly
        disabled
    >
    <small>Este dato únicamente puede ser modificado por el administrador.</small>
</div>

                    <?php endif; ?>

                </div>

                <div class="profile-actions">
                    <button type="submit" class="profile-button">
                        Guardar cambios ↗
                    </button>
                </div>

            </form>

        </section>

        <section class="profile-card password-card">

            <div class="form-section-heading">
                <span>02 / SEGURIDAD</span>
                <h3>Cambiar contraseña</h3>
                <p>Para actualizar tu contraseña, primero confirma la que utilizas actualmente.</p>
            </div>

            <form method="POST" action="perfil.php" class="profile-form">

                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="accion" value="cambiar_password">

                <div class="profile-grid">

                    <label class="profile-field full-width">
                        Contraseña actual
                        <input
                            type="password"
                            name="password_actual"
                            autocomplete="current-password"
                            required
                        >
                    </label>

                    <label class="profile-field">
                        Nueva contraseña
                        <input
                            type="password"
                            name="password_nueva"
                            minlength="10"
                            autocomplete="new-password"
                            required
                        >
                        <small>Debe tener al menos 10 caracteres.</small>
                    </label>

                    <label class="profile-field">
                        Confirmar nueva contraseña
                        <input
                            type="password"
                            name="password_confirmacion"
                            minlength="10"
                            autocomplete="new-password"
                            required
                        >
                    </label>

                </div>

                <div class="profile-actions">
                    <button type="submit" class="profile-button secondary-button">
                        Actualizar contraseña ↗
                    </button>
                </div>

            </form>

        </section>

        <footer class="profile-footer">
            <span>Footly · Catálogo digital de calzado</span>
            <a href="logout.php">Cerrar sesión</a>
        </footer>

    </main>

</div>

</body>
</html>
