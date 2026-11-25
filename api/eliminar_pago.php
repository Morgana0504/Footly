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

    $paymentId = filter_var(
        $datos["payment_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$paymentId || $paymentId < 1) {
        responder(false, "El identificador del pago no es válido.", 400);
    }

    $conexion->beginTransaction();

    // Bloquear el pago para evitar eliminaciones simultáneas.
    $consulta = $conexion->prepare("
        SELECT id, deleted_at
        FROM payments
        WHERE id = :id
        FOR UPDATE
    ");

    $consulta->execute([
        "id" => $paymentId
    ]);

    $pago = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$pago) {
        $conexion->rollBack();
        responder(false, "No se encontró el pago.", 404);
    }

    if ($pago["deleted_at"] !== null) {
        $conexion->rollBack();
        responder(false, "Este pago ya fue eliminado.", 409);
    }

    // Eliminación lógica: conserva el registro histórico.
    // No modifica el pedido ni el inventario.
    $actualizar = $conexion->prepare("
        UPDATE payments
        SET deleted_at = NOW()
        WHERE id = :id
          AND deleted_at IS NULL
    ");

    $actualizar->execute([
        "id" => $paymentId
    ]);

    $conexion->commit();

    responder(true, "El pago se eliminó correctamente.");

} catch (Throwable $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log("Error al eliminar pago: " . $e->getMessage());

    responder(false, "No fue posible eliminar el pago.", 500);
}
