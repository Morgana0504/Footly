<?php
require_once "../auth.php";
verificarRol("admin");

require_once "../conexion.php";

header("Content-Type: application/json; charset=utf-8");

function responder($exito, $mensaje, $datos = []) {
    echo json_encode(
        array_merge([
            "exito" => $exito,
            "mensaje" => $mensaje
        ], $datos),
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

try {

    // ==========================================
    // CONSULTAR PAGOS
    // ==========================================

    if ($_SERVER["REQUEST_METHOD"] === "GET") {

        $sql = "
            SELECT
                p.id AS payment_id,
                p.order_id,
                p.amount,
                p.method,
                p.status,
                p.payment_date,
                p.notes AS payment_notes,

                o.order_number,

                u.full_name AS customer_name,
                u.email AS customer_email,

                c.company_name

            FROM payments p

            INNER JOIN orders o
                ON p.order_id = o.id

            INNER JOIN customers c
                ON o.customer_id = c.id

            INNER JOIN users u
                ON c.user_id = u.id

            WHERE p.deleted_at IS NULL

            ORDER BY p.id DESC
        ";

        $stmt = $conexion->prepare($sql);
        $stmt->execute();

        $pagos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        responder(true, "Pagos consultados correctamente.", [
            "pagos" => $pagos,
            "total" => count($pagos)
        ]);
    }

    // ==========================================
    // ACTUALIZAR ESTADO DEL PAGO
    // ==========================================

    
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $datos = json_decode(
            file_get_contents("php://input"),
            true
        );

        if (!is_array($datos)) {
            responder(false, "La solicitud no contiene datos válidos.");
        }

        $paymentId = filter_var(
            $datos["payment_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $nuevoEstado = $datos["status"] ?? "";

        if (!$paymentId || $paymentId < 1) {
            responder(false, "El identificador del pago no es válido.");
        }

        // Desde este módulo solo se permiten confirmar y reembolsar.
        if (!in_array($nuevoEstado, ["paid", "refunded"], true)) {
            responder(false, "La acción solicitada no está permitida.");
        }

        $conexion->beginTransaction();

        // Bloquear el registro mientras se actualiza.
        $consulta = $conexion->prepare("
            SELECT id, status, method
            FROM payments
            WHERE id = :id
            FOR UPDATE
        ");

        $consulta->execute([
            ":id" => $paymentId
        ]);

        $pago = $consulta->fetch(PDO::FETCH_ASSOC);

        if (!$pago) {
            $conexion->rollBack();
            http_response_code(404);
            responder(false, "No se encontró el pago solicitado.");
        }

        // Mercado Pago debe confirmar sus pagos automáticamente.
        // El administrador no puede aprobarlos manualmente.
        if (
            $pago["method"] === "mercadopago" &&
            $nuevoEstado === "paid"
        ) {
            $conexion->rollBack();
            http_response_code(409);

            responder(
                false,
                "Los pagos de Mercado Pago se confirman automáticamente. No puedes marcarlos como pagados manualmente."
            );
        }

        $estadoActual = $pago["status"];

        // Permitir únicamente las transiciones correspondientes.
        $transicionesPermitidas = [
            "pending" => ["paid"],
            "paid" => ["refunded"],
            "refunded" => [],
            "cancelled" => []
        ];

        if (
            !in_array(
                $nuevoEstado,
                $transicionesPermitidas[$estadoActual] ?? [],
                true
            )
        ) {
            $conexion->rollBack();
            http_response_code(409);

            responder(false,
                "No se puede cambiar el pago de " .
                $estadoActual . " a " . $nuevoEstado . "."
            );
        }

        // Actualizar el estado del pago. Al confirmarlo como pagado,
        // se registra la fecha y hora reales de la confirmación.
        $actualizar = $conexion->prepare(
            $nuevoEstado === "paid"
                ? "UPDATE payments
                   SET status = :status, payment_date = NOW()
                   WHERE id = :id"
                : "UPDATE payments
                   SET status = :status
                   WHERE id = :id"
        );

        $actualizar->execute([
            ":status" => $nuevoEstado,
            ":id" => $paymentId
        ]);

        $conexion->commit();

        responder(true, "Estado del pago actualizado correctamente.", [
            "payment_id" => $paymentId,
            "estado_anterior" => $estadoActual,
            "status" => $nuevoEstado
        ]);
    }


    responder(false, "Método de solicitud no permitido.");


} catch (PDOException $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log("Error en admin_pagos.php: " . $e->getMessage());

    http_response_code(500);

    responder(false, "Ocurrió un error al consultar o actualizar los pagos.");

} catch (Throwable $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log("Error en admin_pagos.php: " . $e->getMessage());

    http_response_code(500);

    responder(false, "Ocurrió un error inesperado.");
}
