<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../auth.php';
verificarRol("admin");

require_once __DIR__ . '/../conexion.php';

function responder($exito, $mensaje, $codigo = 200) {
    http_response_code($codigo);

    echo json_encode([
        "exito" => $exito,
        "mensaje" => $mensaje
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

try {
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        responder(false, "Método no permitido.", 405);
    }

    $datos = json_decode(file_get_contents("php://input"), true);

    if (!is_array($datos)) {
        responder(false, "Los datos enviados no son válidos.", 400);
    }

    $orderId = filter_var(
        $datos["order_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$orderId || $orderId < 1) {
        responder(false, "El identificador del pedido no es válido.", 400);
    }

    $conexion->beginTransaction();

    // Bloquear el pedido para evitar eliminaciones simultáneas.
    $consulta = $conexion->prepare("
        SELECT id, deleted_at
        FROM orders
        WHERE id = :id
        FOR UPDATE
    ");

    $consulta->execute([
        "id" => $orderId
    ]);

    $pedido = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) {
        $conexion->rollBack();
        responder(false, "No se encontró el pedido.", 404);
    }

    if ($pedido["deleted_at"] !== null) {
        $conexion->rollBack();
        responder(false, "Este pedido ya fue eliminado.", 409);
    }

    // Eliminación lógica: no borra el pedido físicamente.
    // No modifica pagos, estados ni inventario.
    $actualizar = $conexion->prepare("
        UPDATE orders
        SET deleted_at = NOW()
        WHERE id = :id
          AND deleted_at IS NULL
    ");

    $actualizar->execute([
        "id" => $orderId
    ]);

    $conexion->commit();

    responder(true, "El pedido se eliminó correctamente.");

} catch (Throwable $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log("Error al eliminar pedido: " . $e->getMessage());

    responder(false, "No fue posible eliminar el pedido.", 500);
}
