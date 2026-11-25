<?php

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/../auth.php";
require_once __DIR__ . "/../conexion.php";

/* ================= RESPUESTA JSON ================= */

function responder($exito, $mensaje, $codigo = 200, $datos = []) {

    http_response_code($codigo);

    echo json_encode(
        array_merge([
            "exito" => $exito,
            "mensaje" => $mensaje
        ], $datos),
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

/* ================= VALIDAR SESIÓN ================= */

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["rol"]) ||
    $_SESSION["rol"] !== "customer"
) {
    responder(
        false,
        "Debes iniciar sesión como cliente.",
        401
    );
}

$userId = (int) $_SESSION["user_id"];

/* ================= CONSULTAR FAVORITOS ================= */

try {

    $metodo = $_SERVER["REQUEST_METHOD"];

    if ($metodo === "GET") {

        $sql = "
            SELECT product_id
            FROM product_favorites
            WHERE user_id = ?
            ORDER BY created_at DESC
        ";

        $stmt = $conexion->prepare($sql);
        $stmt->execute([$userId]);

        $favoritos = array_map(
            "intval",
            $stmt->fetchAll(PDO::FETCH_COLUMN)
        );

        responder(
            true,
            "Favoritos consultados correctamente.",
            200,
            ["favoritos" => $favoritos]
        );
    }

    /* ================= AGREGAR O ELIMINAR ================= */

    if ($metodo === "POST") {

        $datos = json_decode(
            file_get_contents("php://input"),
            true
        );

        if (!is_array($datos)) {
            responder(false, "Solicitud no válida.", 400);
        }

        $accion = $datos["accion"] ?? "";
        $productoId = filter_var(
            $datos["product_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$productoId || $productoId <= 0) {
            responder(false, "Producto no válido.", 400);
        }

        if (!in_array($accion, ["agregar", "eliminar"], true)) {
            responder(false, "Acción no válida.", 400);
        }

        /* Verificar que el producto exista y esté activo */

        $sql = "
            SELECT id
            FROM products
            WHERE id = ?
              AND is_active = 1
            LIMIT 1
        ";

        $stmt = $conexion->prepare($sql);
        $stmt->execute([$productoId]);

        if (!$stmt->fetch()) {
            responder(
                false,
                "El producto no existe o está inactivo.",
                404
            );
        }

        /* Agregar favorito */

        if ($accion === "agregar") {

            $sql = "
                INSERT INTO product_favorites
                    (user_id, product_id)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE
                    created_at = created_at
            ";

            $stmt = $conexion->prepare($sql);
            $stmt->execute([$userId, $productoId]);

            responder(
                true,
                "Producto agregado a favoritos."
            );
        }

        /* Eliminar favorito */

        if ($accion === "eliminar") {

            $sql = "
                DELETE FROM product_favorites
                WHERE user_id = ?
                  AND product_id = ?
            ";

            $stmt = $conexion->prepare($sql);
            $stmt->execute([$userId, $productoId]);

            responder(
                true,
                "Producto eliminado de favoritos."
            );
        }
    }

    responder(
        false,
        "Método no permitido.",
        405
    );

} catch (Throwable $e) {

    error_log("API favoritos: " . $e->getMessage());

    responder(
        false,
        "Ocurrió un error al gestionar los favoritos.",
        500
    );
}
