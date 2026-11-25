<?php
require_once "../auth.php";
verificarRol("admin");

require_once "../conexion.php";

header("Content-Type: application/json; charset=utf-8");

function responder($exito, $mensaje, $codigo = 200) {
    http_response_code($codigo);

    echo json_encode([
        "exito" => $exito,
        "mensaje" => $mensaje
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// Generar username único a partir del correo.
function generarUsername(PDO $conexion, string $correo): string {
    $parteCorreo = strstr($correo, "@", true);

    $base = strtolower($parteCorreo ?: "cliente");

    $base = preg_replace('/[^a-z0-9._-]/', '', $base);
    $base = trim($base, '._-');

    if ($base === "") {
        $base = "cliente";
    }

    $base = substr($base, 0, 45);

    $username = $base;
    $contador = 1;

    $consulta = $conexion->prepare(
        "SELECT id FROM users WHERE username = ? LIMIT 1"
    );

    while (true) {
        $consulta->execute([$username]);

        if (!$consulta->fetch()) {
            return $username;
        }

        $sufijo = (string)$contador;

        $username = substr(
            $base,
            0,
            50 - strlen($sufijo)
        ) . $sufijo;

        $contador++;
    }
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    responder(false, "Método no permitido.", 405);
}

$accion = $_POST["accion"] ?? "";
$id = filter_var($_POST["id"] ?? null, FILTER_VALIDATE_INT);

try {

    // ==========================================
    // AGREGAR CLIENTE
    // ==========================================

    if ($accion === "agregar") {

        $nombre = trim($_POST["nombre"] ?? "");
        $correo = trim($_POST["correo"] ?? "");
        $telefono = trim($_POST["telefono"] ?? "");
        $tipoCliente = trim($_POST["customer_type"] ?? "");
        $empresa = trim($_POST["empresa"] ?? "");
        $direccion = trim($_POST["direccion"] ?? "");
        $password = $_POST["password"] ?? "";

        if (
            $nombre === "" ||
            !filter_var($correo, FILTER_VALIDATE_EMAIL)
        ) {
            responder(
                false,
                "Ingresa un nombre y un correo electrónico válido.",
                422
            );
        }

        if (!in_array($tipoCliente, ["particular", "business"], true)) {
            responder(false, "Selecciona un tipo de cliente válido.", 422);
        }

        if ($tipoCliente === "business" && $empresa === "") {
            responder(false, "Ingresa el nombre del negocio.", 422);
        }

        if (strlen($password) < 8) {
            responder(
                false,
                "La contraseña debe tener al menos 8 caracteres.",
                422
            );
        }

        // Los particulares no tienen nombre de empresa.
        if ($tipoCliente === "particular") {
            $empresa = null;
        }

        $conexion->beginTransaction();

        $username = generarUsername($conexion, $correo);

        // Crear usuario.
        $sqlUsuario = "INSERT INTO users
            (
                full_name,
                username,
                email,
                phone,
                password_hash,
                role,
                is_active
            )
            VALUES (?, ?, ?, ?, ?, 'customer', 1)";

        $stmt = $conexion->prepare($sqlUsuario);

        $stmt->execute([
            $nombre,
            $username,
            $correo,
            $telefono ?: null,
            password_hash($password, PASSWORD_DEFAULT)
        ]);

        $userId = $conexion->lastInsertId();

        // Crear registro del cliente.
        $sqlCliente = "INSERT INTO customers
            (
                user_id,
                customer_type,
                phone,
                company_name,
                address
            )
            VALUES (?, ?, ?, ?, ?)";

        $stmt = $conexion->prepare($sqlCliente);

        $stmt->execute([
            $userId,
            $tipoCliente,
            $telefono ?: null,
            $empresa,
            $direccion ?: null
        ]);

        $conexion->commit();

        responder(
            true,
            "Cliente registrado correctamente. Usuario de acceso: " . $username
        );
    }

    // ==========================================
    // MODIFICAR CLIENTE
    // ==========================================

    if ($accion === "editar") {

        if (!$id) {
            responder(false, "Identificador de cliente no válido.", 422);
        }

        $nombre = trim($_POST["nombre"] ?? "");
        $correo = trim($_POST["correo"] ?? "");
        $telefono = trim($_POST["telefono"] ?? "");
        $tipoCliente = trim($_POST["customer_type"] ?? "");
        $empresa = trim($_POST["empresa"] ?? "");
        $direccion = trim($_POST["direccion"] ?? "");

        if (
            $nombre === "" ||
            !filter_var($correo, FILTER_VALIDATE_EMAIL)
        ) {
            responder(
                false,
                "Ingresa un nombre y un correo electrónico válido.",
                422
            );
        }

        if (!in_array($tipoCliente, ["particular", "business"], true)) {
            responder(false, "Selecciona un tipo de cliente válido.", 422);
        }

        if ($tipoCliente === "business" && $empresa === "") {
            responder(false, "Ingresa el nombre del negocio.", 422);
        }

        if ($tipoCliente === "particular") {
            $empresa = null;
        }

        $conexion->beginTransaction();

        // Verificar que exista el cliente.
        $check = $conexion->prepare(
            "SELECT u.id
             FROM users u
             INNER JOIN customers c ON c.user_id = u.id
             WHERE u.id = ?
               AND u.role = 'customer'
             FOR UPDATE"
        );

        $check->execute([$id]);

        if (!$check->fetch()) {
            $conexion->rollBack();

            responder(false, "No se encontró el cliente.", 404);
        }

        // Actualizar usuario.
        $stmt = $conexion->prepare(
            "UPDATE users
             SET full_name = ?,
                 email = ?,
                 phone = ?
             WHERE id = ?
               AND role = 'customer'"
        );

        $stmt->execute([
            $nombre,
            $correo,
            $telefono ?: null,
            $id
        ]);

        // Actualizar información del cliente.
        $stmt = $conexion->prepare(
            "UPDATE customers
             SET phone = ?,
                 customer_type = ?,
                 company_name = ?,
                 address = ?
             WHERE user_id = ?"
        );

        $stmt->execute([
            $telefono ?: null,
            $tipoCliente,
            $empresa,
            $direccion ?: null,
            $id
        ]);

        $conexion->commit();

        responder(true, "Información del cliente actualizada.");
    }

    // ==========================================
    // DAR DE BAJA (SIN BORRAR SUS REGISTROS)
    // ==========================================

    if ($accion === "eliminar") {

        if (!$id) {
            responder(false, "Identificador de cliente no válido.", 422);
        }

        $stmt = $conexion->prepare(
            "UPDATE users
             SET is_active = 0
             WHERE id = ?
               AND role = 'customer'
               AND is_active = 1"
        );

        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            responder(
                false,
                "No se encontró el cliente o ya está inactivo.",
                404
            );
        }

        responder(true, "Cliente dado de baja correctamente.");
    }

    responder(false, "Acción no reconocida.", 400);

} catch (PDOException $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    if ($e->getCode() === "23000") {
        responder(
            false,
            "El correo electrónico o nombre de usuario ya está registrado.",
            409
        );
    }

    responder(
        false,
        "Ocurrió un error al procesar la solicitud.",
        500
    );

} catch (Throwable $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    responder(
        false,
        "No fue posible completar la operación.",
        500
    );
}
