<?php

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../includes/pdf/generador.php';
require_once __DIR__ . '/../includes/mail/servicio.php';

date_default_timezone_set('America/Mexico_City');


// ==========================================
// VALIDAR SESIÓN Y ROL
// ==========================================

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['rol'])
) {
    http_response_code(401);
    exit('Debes iniciar sesión para consultar el comprobante.');
}

$usuarioId = (int) $_SESSION['user_id'];
$rol = $_SESSION['rol'];

if (!in_array($rol, ['admin', 'customer'], true)) {
    http_response_code(403);
    exit('No tienes autorización para consultar este comprobante.');
}


// ==========================================
// IDENTIFICAR TIPO DE SOLICITUD
// ==========================================

$metodoSolicitud = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$esEnvioCorreo = $metodoSolicitud === 'POST';

if (!in_array($metodoSolicitud, ['GET', 'POST'], true)) {
    http_response_code(405);
    exit('Método de solicitud no permitido.');
}

if ($esEnvioCorreo && $rol !== 'customer') {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'exito' => false,
        'mensaje' => 'No tienes autorización para enviar este comprobante.'
    ]);

    exit;
}

// ==========================================
// VALIDAR TOKEN CSRF PARA ENVÍO DE CORREO
// ==========================================

if ($esEnvioCorreo) {

    $tokenRecibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    if (
        !isset($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        !is_string($tokenRecibido) ||
        !hash_equals($_SESSION['csrf_token'], $tokenRecibido)
    ) {

        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode([
            'exito' => false,
            'mensaje' => 'La solicitud no es válida. Recarga la página e inténtalo nuevamente.'
        ]);

        exit;
    }
}

// ==========================================
// VALIDAR IDENTIFICADOR DEL PEDIDO
// ==========================================

if ($esEnvioCorreo) {

    $datosSolicitud = json_decode(
        file_get_contents('php://input'),
        true
    );

    $orderId = filter_var(
        is_array($datosSolicitud)
            ? ($datosSolicitud['order_id'] ?? null)
            : null,
        FILTER_VALIDATE_INT
    );

} else {

    $orderId = filter_input(
        INPUT_GET,
        'order_id',
        FILTER_VALIDATE_INT
    );
}

if (!$orderId || $orderId <= 0) {

    http_response_code(400);

    if ($esEnvioCorreo) {

        header('Content-Type: application/json; charset=utf-8');

        echo json_encode([
            'exito' => false,
            'mensaje' => 'El identificador del pedido no es válido.'
        ]);

    } else {

        exit('El identificador del pedido no es válido.');
    }

    exit;
}


try {

    // ==========================================
    // CONSULTAR PEDIDO Y CLIENTE
    // ==========================================

    $sqlPedido = "
        SELECT
            o.id,
            o.order_number,
            o.order_date,
            o.status,
            o.total,
            o.delivery_method,
            o.delivery_address,
            o.delivery_date,
            o.delivery_time,

            u.full_name,
            u.email,
            COALESCE(c.phone, u.phone) AS customer_phone,

            c.customer_type,
            c.company_name

        FROM orders o

        INNER JOIN customers c
            ON c.id = o.customer_id

        INNER JOIN users u
            ON u.id = c.user_id

        WHERE o.id = :order_id
          AND o.deleted_at IS NULL
    ";

    if ($rol === 'customer') {
        $sqlPedido .= " AND c.user_id = :user_id";
    }

    $sqlPedido .= " LIMIT 1";

    $consultaPedido = $conexion->prepare($sqlPedido);

    $consultaPedido->bindValue(':order_id', $orderId, PDO::PARAM_INT);

    if ($rol === 'customer') {
        $consultaPedido->bindValue(':user_id', $usuarioId, PDO::PARAM_INT);
    }

    $consultaPedido->execute();

    $pedido = $consultaPedido->fetch();

    if (!$pedido) {
        http_response_code(404);
        exit('No se encontró el pedido o no tienes autorización para consultarlo.');
    }

    // ==========================================
    // CONSULTAR PAGO ACTUAL
    // ==========================================

    $consultaPago = $conexion->prepare("
        SELECT
            method,
            status,
            amount,
            payment_date
        FROM payments
        WHERE order_id = :order_id
          AND deleted_at IS NULL
        ORDER BY id DESC
        LIMIT 1
    ");

    $consultaPago->execute([
        ':order_id' => $orderId
    ]);

    $pago = $consultaPago->fetch();

    if (!$pago) {
        http_response_code(404);
        exit('No se encontró información del pago.');
    }

    // ==========================================
    // CONSULTAR PRODUCTOS DEL PEDIDO
    // ==========================================

    $consultaProductos = $conexion->prepare("
        SELECT
            product_name,
            variant_description,
            quantity,
            unit_price,
            subtotal
        FROM order_items
        WHERE order_id = :order_id
        ORDER BY id ASC
    ");

    $consultaProductos->execute([
        ':order_id' => $orderId
    ]);

    $productos = $consultaProductos->fetchAll();

    if (!$productos) {
        http_response_code(404);
        exit('El pedido no contiene productos.');
    }

    // ==========================================
    // FUNCIONES DE FORMATO
    // ==========================================

    function escaparPdf($valor): string
    {
        return htmlspecialchars(
            (string) ($valor ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }

    function monedaPdf($cantidad): string
    {
        return '$' . number_format((float) $cantidad, 2) . ' MXN';
    }

    // ==========================================
    // DATOS DEL DOCUMENTO
    // ==========================================

    $numeroPedido = escaparPdf($pedido['order_number']);

    $nombreCliente = escaparPdf($pedido['full_name']);
    $correoCliente = escaparPdf($pedido['email']);
    $telefonoCliente = escaparPdf($pedido['customer_phone']);

    $tipoCliente = $pedido['customer_type'] === 'business'
        ? 'Negocio'
        : 'Particular';

    $empresa = $pedido['customer_type'] === 'business'
        ? escaparPdf($pedido['company_name'])
        : '';

    $fechaPedido = date(
        'd/m/Y H:i',
        strtotime($pedido['order_date'])
    );

    $metodoEntrega = $pedido['delivery_method'] === 'pickup'
        ? 'Recoger en sucursal'
        : 'Entrega a domicilio';

    $direccionEntrega = escaparPdf($pedido['delivery_address']);

    $fechaEntrega = !empty($pedido['delivery_date'])
        ? date('d/m/Y', strtotime($pedido['delivery_date']))
        : 'No especificada';

    $horaInicio = $pedido['delivery_time'] ?? '';

    $horario = 'No especificado';

    if ($horaInicio !== '') {
        $inicio = strtotime($horaInicio);
        $fin = strtotime('+1 hour', $inicio);

        $horario = date('H:i', $inicio)
            . ' - '
            . date('H:i', $fin);
    }

    $metodosPago = [
        'cash' => 'Efectivo',
        'transfer' => 'Transferencia bancaria',
        'card' => 'Tarjeta',
        'mercadopago' => 'Mercado Pago',
        'other' => 'Otro'
    ];

    $estadosPago = [
        'pending' => 'Pendiente',
        'paid' => 'Pagado',
        'refunded' => 'Reembolsado',
        'cancelled' => 'Cancelado'
    ];

    $metodoPago = $metodosPago[$pago['method']] ?? 'No especificado';
    $estadoPago = $estadosPago[$pago['status']] ?? 'No especificado';

    // ==========================================
    // CONSTRUIR TABLA DE PRODUCTOS
    // ==========================================

    $filasProductos = '';

    foreach ($productos as $producto) {

        $filasProductos .= '
            <tr>
                <td>
                    <strong>' . escaparPdf($producto['product_name']) . '</strong>
                    <br>
                    <span class="detalle">'
                        . escaparPdf($producto['variant_description']) .
                    '</span>
                </td>

                <td class="centro">'
                    . (int) $producto['quantity'] .
                '</td>

                <td class="derecha">'
                    . monedaPdf($producto['unit_price']) .
                '</td>

                <td class="derecha">'
                    . monedaPdf($producto['subtotal']) .
                '</td>
            </tr>
        ';
    }

    // ==========================================
    // HTML DEL COMPROBANTE
    // ==========================================

    $html = '
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">

        <style>

            @page {
                margin: 35px;
            }

            body {
                font-family: DejaVu Sans, sans-serif;
                color: #171916;
                font-size: 10px;
            }

            .encabezado {
                border-bottom: 3px solid #d4f36a;
                padding-bottom: 15px;
                margin-bottom: 20px;
            }

            .marca {
                font-size: 27px;
                font-weight: bold;
                color: #171916;
            }

            .marca span {
                color: #3c794e;
            }

            .subtitulo {
                color: #666;
                font-size: 10px;
                margin-top: 5px;
            }

            h2 {
                font-size: 17px;
                margin-bottom: 5px;
            }

            h3 {
                font-size: 12px;
                margin-bottom: 8px;
                color: #3c794e;
            }

            .numero {
                font-size: 12px;
                font-weight: bold;
                margin-top: 15px;
            }

            .seccion {
                margin-top: 20px;
            }

            .datos {
                width: 100%;
                border-collapse: collapse;
            }

            .datos td {
                padding: 5px;
                vertical-align: top;
            }

            .etiqueta {
                color: #666;
                width: 32%;
            }

            table.productos {
                width: 100%;
                border-collapse: collapse;
                margin-top: 10px;
            }

            .productos th {
                background: #171916;
                color: white;
                padding: 9px 6px;
                text-align: left;
            }

            .productos td {
                border-bottom: 1px solid #ddd;
                padding: 9px 6px;
            }

            .centro {
                text-align: center;
            }

            .derecha {
                text-align: right;
            }

            .detalle {
                color: #666;
                font-size: 8px;
            }

            .total {
                margin-top: 15px;
                text-align: right;
                font-size: 17px;
                font-weight: bold;
            }

            .estado {
                background: #f1f4e8;
                padding: 12px;
                margin-top: 18px;
                border-left: 4px solid #d4f36a;
            }

            .aviso {
                margin-top: 18px;
                color: #666;
                font-size: 9px;
                line-height: 1.5;
            }

            .pie {
                border-top: 1px solid #ddd;
                margin-top: 25px;
                padding-top: 10px;
                text-align: center;
                color: #666;
                font-size: 9px;
            }

        </style>
    </head>

    <body>

        <div class="encabezado">

            <div class="marca">FOOT<span>LY</span></div>

            <div class="subtitulo">
                Distribuidora de calzado
            </div>

            <div class="subtitulo">
                Heroico Colegio Militar 3, Centro,
                Pinal de Amoles, Querétaro, México
            </div>

            <div class="subtitulo">
                WhatsApp: +52 441 106 8269
            </div>

        </div>

        <h2>Comprobante de solicitud de pedido</h2>

        <div class="numero">
            Pedido: ' . $numeroPedido . '
        </div>

        <div class="subtitulo">
            Fecha de registro: ' . escaparPdf($fechaPedido) . '
        </div>

        <div class="seccion">

            <h3>Datos del cliente</h3>

            <table class="datos">

                <tr>
                    <td class="etiqueta">Nombre:</td>
                    <td>' . $nombreCliente . '</td>
                </tr>

                <tr>
                    <td class="etiqueta">Correo:</td>
                    <td>' . $correoCliente . '</td>
                </tr>

                <tr>
                    <td class="etiqueta">Teléfono:</td>
                    <td>' . $telefonoCliente . '</td>
                </tr>

                <tr>
                    <td class="etiqueta">Tipo de cliente:</td>
                    <td>' . escaparPdf($tipoCliente) . '</td>
                </tr>

                ' . ($empresa !== '' ? '
                <tr>
                    <td class="etiqueta">Negocio:</td>
                    <td>' . $empresa . '</td>
                </tr>
                ' : '') . '

            </table>

        </div>

        <div class="seccion">

            <h3>Información de entrega</h3>

            <table class="datos">

                <tr>
                    <td class="etiqueta">Modalidad:</td>
                    <td>' . escaparPdf($metodoEntrega) . '</td>
                </tr>

                <tr>
                    <td class="etiqueta">Dirección:</td>
                    <td>' . $direccionEntrega . '</td>
                </tr>

                <tr>
                    <td class="etiqueta">Fecha:</td>
                    <td>' . escaparPdf($fechaEntrega) . '</td>
                </tr>

                <tr>
                    <td class="etiqueta">Horario:</td>
                    <td>' . escaparPdf($horario) . '</td>
                </tr>

            </table>

        </div>

        <div class="seccion">

            <h3>Productos solicitados</h3>

            <table class="productos">

                <thead>
                    <tr>
                        <th>Producto</th>
                        <th class="centro">Cant.</th>
                        <th class="derecha">Precio</th>
                        <th class="derecha">Subtotal</th>
                    </tr>
                </thead>

                <tbody>
                    ' . $filasProductos . '
                </tbody>

            </table>

            <div class="total">
                Total: ' . monedaPdf($pedido['total']) . '
            </div>

        </div>

        <div class="estado">

            <strong>Método de pago:</strong>
            ' . escaparPdf($metodoPago) . '

            <br><br>

            <strong>Estado del pago:</strong>
            ' . escaparPdf($estadoPago) . '

        </div>

        <div class="aviso">
            Este documento acredita el registro de una solicitud de pedido.
            No constituye por sí mismo un comprobante de pago.
            El estado del pago indicado corresponde al registrado en el sistema
            al momento de generar este documento.
        </div>

        <div class="pie">
            FOOTLY · Gracias por tu preferencia.
        </div>

    </body>
    </html>
    ';

    
    // ==========================================
    // GENERAR PDF
    // ==========================================

    $nombreArchivo = 'comprobante_' . $pedido['order_number'] . '.pdf';

    $rutaPdf = generarPdf($html, $nombreArchivo);

    // ==========================================
    // ENVIAR POR CORREO O DESCARGAR
    // ==========================================

    if ($esEnvioCorreo) {

        enviarComprobantePorCorreo(
            $pedido['email'],
            $pedido['full_name'],
            $pedido['order_number'],
            $rutaPdf
        );

        if (ob_get_length()) {
            ob_end_clean();
        }

        header('Content-Type: application/json; charset=utf-8');

        echo json_encode([
            'exito' => true,
            'mensaje' => 'El comprobante fue enviado correctamente a tu correo.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    // Descarga normal mediante GET

    if (ob_get_length()) {
        ob_end_clean();
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    header('Content-Length: ' . filesize($rutaPdf));
    header('X-Content-Type-Options: nosniff');

    readfile($rutaPdf);
    exit;


} catch (Throwable $e) {

    error_log(
        'Error en comprobante PDF/correo: ' . $e->getMessage()
    );

    http_response_code(500);

    if ($esEnvioCorreo) {

        header('Content-Type: application/json; charset=utf-8');

        echo json_encode([
            'exito' => false,
            'mensaje' => 'No fue posible enviar el comprobante por correo. Puedes descargarlo desde esta página.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    exit('No fue posible generar el comprobante.');
}