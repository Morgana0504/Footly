<?php
require_once "../auth.php";
verificarRol("admin");

require_once "../conexion.php";

header("Content-Type: application/json; charset=utf-8");

function responder($exito, $mensaje, $datos = [], $codigo = 200) {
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

try {

    // ==========================================
    // 1. FECHA Y HORA DE CONSULTA
    // ==========================================

    $stmtFecha = $conexion->query("
        SELECT
            NOW() AS fecha_hora,
            CURDATE() AS fecha_actual
    ");

    $fechaDB = $stmtFecha->fetch(PDO::FETCH_ASSOC);

    $fechaActual = $fechaDB["fecha_actual"];

    // Formato de fecha en español.
    $fechaObjeto = new DateTime($fechaDB["fecha_hora"]);

    $dias = [
        "domingo",
        "lunes",
        "martes",
        "miércoles",
        "jueves",
        "viernes",
        "sábado"
    ];

    $meses = [
        1 => "enero",
        2 => "febrero",
        3 => "marzo",
        4 => "abril",
        5 => "mayo",
        6 => "junio",
        7 => "julio",
        8 => "agosto",
        9 => "septiembre",
        10 => "octubre",
        11 => "noviembre",
        12 => "diciembre"
    ];

    $fechaConsulta =
        strtoupper($dias[(int)$fechaObjeto->format("w")]) . " " .
        $fechaObjeto->format("d") . " DE " .
        strtoupper($meses[(int)$fechaObjeto->format("n")]) . " " .
        $fechaObjeto->format("Y");

    $horaConsulta = $fechaObjeto->format("H:i:s");

    // ==========================================
    // 2. PEDIDOS AGRUPADOS POR ESTADO
    // ==========================================

    $sqlPedidos = "
        SELECT
            status,
            COUNT(*) AS cantidad
        FROM orders
        GROUP BY status
        ORDER BY cantidad DESC
    ";

    $stmtPedidos = $conexion->prepare($sqlPedidos);
    $stmtPedidos->execute();

    $resultadosPedidos = $stmtPedidos->fetchAll(PDO::FETCH_ASSOC);

    $etiquetasEstados = [
        "pending"   => "Pendiente",
        "confirmed" => "Confirmado",
        "preparing" => "En preparación",
        "ready"     => "Listo para entrega",
        "delivered" => "Entregado",
        "cancelled" => "Cancelado",
        "completed" => "Completado"
    ];

    $pedidosPorEstado = [];
    $totalPedidos = 0;

    foreach ($resultadosPedidos as $pedido) {

        $estado = $pedido["status"];
        $cantidad = (int)$pedido["cantidad"];

        $totalPedidos += $cantidad;

        $pedidosPorEstado[] = [
            "estado" => $estado,
            "etiqueta" => $etiquetasEstados[$estado] ?? ucfirst($estado),
            "cantidad" => $cantidad
        ];
    }

    foreach ($pedidosPorEstado as &$pedido) {
        $pedido["porcentaje"] = $totalPedidos > 0
            ? round(($pedido["cantidad"] / $totalPedidos) * 100, 1)
            : 0;
    }

    unset($pedido);

    // ==========================================
    // 3. VENTAS DE LOS ÚLTIMOS SIETE DÍAS
    // ==========================================

    $fechaInicio = (new DateTime($fechaActual))
        ->modify("-6 days")
        ->format("Y-m-d");

    $sqlVentas = "
        SELECT
            DATE(payment_date) AS fecha,
            SUM(amount) AS total
        FROM payments
        WHERE status = 'paid'
          AND payment_date >= :fecha_inicio
          AND payment_date < DATE_ADD(:fecha_actual, INTERVAL 1 DAY)
        GROUP BY DATE(payment_date)
        ORDER BY fecha ASC
    ";

    $stmtVentas = $conexion->prepare($sqlVentas);

    $stmtVentas->execute([
        ":fecha_inicio" => $fechaInicio,
        ":fecha_actual" => $fechaActual
    ]);

    $resultadosVentas = $stmtVentas->fetchAll(PDO::FETCH_ASSOC);

    // Inicializar los siete días en cero.
    $ventasPorFecha = [];

    for ($i = 0; $i < 7; $i++) {

        $fecha = (new DateTime($fechaInicio))
            ->modify("+{$i} days")
            ->format("Y-m-d");

        $ventasPorFecha[$fecha] = 0;
    }

    foreach ($resultadosVentas as $venta) {

        $fecha = $venta["fecha"];

        if (isset($ventasPorFecha[$fecha])) {
            $ventasPorFecha[$fecha] = (float)$venta["total"];
        }
    }

    $abreviaturasDias = [
        "sun" => "Dom",
        "mon" => "Lun",
        "tue" => "Mar",
        "wed" => "Mié",
        "thu" => "Jue",
        "fri" => "Vie",
        "sat" => "Sáb"
    ];

    $ventasSieteDias = [];
    $totalVentas = 0;

    foreach ($ventasPorFecha as $fecha => $total) {

        $objetoFecha = new DateTime($fecha);

        $diaSemana = $abreviaturasDias[
            strtolower($objetoFecha->format("D"))
        ] ?? $objetoFecha->format("D");

        $ventasSieteDias[] = [
            "fecha" => $fecha,
            "dia" => $diaSemana,
            "total" => round($total, 2)
        ];

        $totalVentas += $total;
    }

    // ==========================================
    // 4. ACTIVIDAD RECIENTE
    // ==========================================

    $sqlActividad = "
        SELECT *
        FROM (

            SELECT
                'cliente' AS tipo,
                c.created_at AS fecha,
                u.full_name AS nombre,
                NULL AS referencia,
                NULL AS estado
            FROM customers c
            INNER JOIN users u
                ON c.user_id = u.id

            UNION ALL

            SELECT
                'pedido' AS tipo,
                o.order_date AS fecha,
                u.full_name AS nombre,
                o.order_number AS referencia,
                o.status AS estado
            FROM orders o
            INNER JOIN customers c
                ON o.customer_id = c.id
            INNER JOIN users u
                ON c.user_id = u.id

            UNION ALL

            SELECT
                'pago' AS tipo,
                p.payment_date AS fecha,
                u.full_name AS nombre,
                o.order_number AS referencia,
                p.status AS estado
            FROM payments p
            INNER JOIN orders o
                ON p.order_id = o.id
            INNER JOIN customers c
                ON o.customer_id = c.id
            INNER JOIN users u
                ON c.user_id = u.id

        ) AS actividades

        ORDER BY fecha DESC
        LIMIT 8
    ";

    $stmtActividad = $conexion->prepare($sqlActividad);
    $stmtActividad->execute();

    $actividadReciente = $stmtActividad->fetchAll(PDO::FETCH_ASSOC);

    // ==========================================
    // 5. RESPUESTA
    // ==========================================

    responder(true, "Resumen administrativo consultado correctamente.", [

        "fecha_consulta" => $fechaConsulta,
        "hora_consulta" => $horaConsulta,

        "total_pedidos" => $totalPedidos,
        "pedidos_por_estado" => $pedidosPorEstado,

        "ventas_7_dias" => $ventasSieteDias,
        "total_ventas_7_dias" => round($totalVentas, 2),

        "actividad_reciente" => $actividadReciente

    ]);

} catch (PDOException $e) {

    error_log("Error en admin_resumen.php: " . $e->getMessage());

    responder(
        false,
        "No fue posible consultar el resumen administrativo.",
        [],
        500
    );

} catch (Exception $e) {

    error_log("Error en admin_resumen.php: " . $e->getMessage());

    responder(
        false,
        "Ocurrió un error al generar el resumen.",
        [],
        500
    );
}