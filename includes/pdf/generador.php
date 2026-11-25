<?php

use Dompdf\Dompdf;
use Dompdf\Options;

function generarPdf(string $html, string $nombreArchivo): string
{
    $raizProyecto = dirname(__DIR__, 2);

    $rutaAutoload = $raizProyecto . '/vendor/autoload.php';
    $directorioDestino = $raizProyecto . '/storage/comprobantes';

    if (!file_exists($rutaAutoload)) {
        throw new RuntimeException('No se encontró el autoload de Composer.');
    }

    require_once $rutaAutoload;

    if (!class_exists(Dompdf::class)) {
        throw new RuntimeException('Dompdf no está disponible.');
    }

    $nombreArchivo = basename($nombreArchivo);
    $nombreArchivo = preg_replace('/[^a-zA-Z0-9._-]/', '_', $nombreArchivo);

    if ($nombreArchivo === '' || $nombreArchivo === null) {
        throw new RuntimeException('El nombre del archivo no es válido.');
    }

    if (strtolower(pathinfo($nombreArchivo, PATHINFO_EXTENSION)) !== 'pdf') {
        $nombreArchivo .= '.pdf';
    }

    if (!is_dir($directorioDestino)) {
        if (!mkdir($directorioDestino, 0750, true) && !is_dir($directorioDestino)) {
            throw new RuntimeException('No se pudo crear el directorio de comprobantes.');
        }
    }

    $archivoPrueba = $directorioDestino . '/.prueba-escritura-' . bin2hex(random_bytes(8));

$resultadoEscritura = @file_put_contents(
    $archivoPrueba,
    'Prueba de escritura',
    LOCK_EX
);

if ($resultadoEscritura === false) {
    throw new RuntimeException(
        'No se pudo escribir en el directorio de comprobantes.'
    );
}

if (!unlink($archivoPrueba)) {
    throw new RuntimeException(
        'No se pudo eliminar el archivo temporal de comprobación.'
    );
}

    $opciones = new Options();
    $opciones->set('isRemoteEnabled', false);
    $opciones->set('defaultFont', 'DejaVu Sans');
    $opciones->setChroot($raizProyecto);

    $dompdf = new Dompdf($opciones);

    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $contenidoPdf = $dompdf->output();

    $rutaArchivo = $directorioDestino . '/' . $nombreArchivo;

    if (file_put_contents($rutaArchivo, $contenidoPdf, LOCK_EX) === false) {
        throw new RuntimeException('No se pudo guardar el documento PDF.');
    }

    return $rutaArchivo;
}
