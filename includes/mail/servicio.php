<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function enviarComprobantePorCorreo(
    string $destinatario,
    string $nombreCliente,
    string $numeroPedido,
    string $rutaPdf
): void {

    $raizProyecto = dirname(__DIR__, 2);

    $autoload = $raizProyecto . '/vendor/autoload.php';
    $rutaConfiguracion = $raizProyecto . '/config/mail.php';

    if (!is_file($autoload) || !is_file($rutaConfiguracion)) {
        throw new RuntimeException(
            'No se encontró la configuración necesaria para enviar correos.'
        );
    }

    require_once $autoload;

    $config = require $rutaConfiguracion;

    foreach (['host', 'port', 'username', 'password', 'from_email'] as $campo) {
        if (empty($config[$campo])) {
            throw new RuntimeException(
                'Falta configurar un dato del servicio de correo.'
            );
        }
    }

    if (!filter_var($destinatario, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('El correo destinatario no es válido.');
    }

    if (!is_file($rutaPdf) || !is_readable($rutaPdf)) {
        throw new RuntimeException('No se encontró el comprobante PDF.');
    }

    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host = $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['username'];
    $mail->Password = $config['password'];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int) $config['port'];
    $mail->Timeout = 20;

    $mail->CharSet = 'UTF-8';

    $mail->setFrom(
        $config['from_email'],
        $config['from_name'] ?? 'Footly'
    );

    $mail->addAddress($destinatario, $nombreCliente);

    $mail->Subject = 'Comprobante de tu pedido ' . $numeroPedido . ' | Footly';

    $nombreSeguro = htmlspecialchars(
        $nombreCliente,
        ENT_QUOTES,
        'UTF-8'
    );

    $pedidoSeguro = htmlspecialchars(
        $numeroPedido,
        ENT_QUOTES,
        'UTF-8'
    );

    $mail->isHTML(true);

    $mail->Body = '
        <div style="font-family:Arial,sans-serif;color:#171916;max-width:600px;margin:auto;">
            <h2 style="color:#3c794e;">¡Gracias por tu pedido!</h2>

            <p>Hola, ' . $nombreSeguro . '.</p>

            <p>
                Hemos registrado correctamente tu solicitud
                en <strong>Footly</strong>.
            </p>

            <p>
                <strong>Número de pedido:</strong> ' . $pedidoSeguro . '
            </p>

            <p>
                Adjuntamos tu comprobante en formato PDF.
                Puedes conservarlo para consultar los datos de tu solicitud.
            </p>

            <p>
                Si tienes alguna duda, puedes comunicarte con nosotros
                por WhatsApp al +52 441 106 8269.
            </p>

            <p>Gracias por tu preferencia.</p>
            <strong>Equipo Footly</strong>
        </div>
    ';

    $mail->AltBody =
        "Hola, {$nombreCliente}.\n\n" .
        "Tu solicitud de pedido {$numeroPedido} fue registrada correctamente.\n" .
        "Adjuntamos el comprobante PDF.\n\n" .
        "Gracias por tu preferencia.\nEquipo Footly.";

    $mail->addAttachment(
        $rutaPdf,
        basename($rutaPdf),
        'base64',
        'application/pdf'
    );

    $mail->send();
}
