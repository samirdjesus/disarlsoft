<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Saca el texto de la foto de un comprobante con Tesseract (local: la imagen no sale del servidor).
 *
 * Antes de leer, la imagen se pasa a escala de grises y se agranda si es pequeña (las capturas de
 * celular leen mucho mejor así). Los PDF no se leen: se pide escribir los datos a mano.
 * Lanza RuntimeException con un mensaje para la persona cuando no se puede leer.
 */
final class OcrComprobante
{
    private const ANCHO_MINIMO = 1400;

    public static function leer(string $ruta): string
    {
        if (strtolower(pathinfo($ruta, PATHINFO_EXTENSION)) === 'pdf') {
            throw new RuntimeException('Los comprobantes en PDF no se leen solos: escribe los datos a mano.');
        }

        $temporal = self::preparar($ruta);
        try {
            $resultado = Process::timeout(60)->run([
                (string) config('transferencias.ocr.tesseract'), $temporal, 'stdout',
                '-l', (string) config('transferencias.ocr.idioma'),
                '--psm', (string) config('transferencias.ocr.psm'),
            ]);
        } catch (\Throwable $e) {
            throw new RuntimeException('No está instalado el lector de comprobantes (Tesseract) o su ruta no es correcta. Escribe los datos a mano.');
        } finally {
            @unlink($temporal);
        }

        if (! $resultado->successful()) {
            $error = $resultado->errorOutput();
            throw new RuntimeException(match (true) {
                str_contains($error, 'traineddata') || str_contains($error, 'language') => 'Al lector de comprobantes le falta el idioma español. Escribe los datos a mano.',
                $resultado->exitCode() === 1 && str_contains(strtolower($error), 'not recognized') => 'No está instalado el lector de comprobantes (Tesseract). Escribe los datos a mano.',
                default => 'No se pudo leer la imagen del comprobante. Escribe los datos a mano.',
            });
        }

        return trim($resultado->output());
    }

    // Copia temporal en PNG, gris y de buen tamaño
    private static function preparar(string $ruta): string
    {
        $contenido = @file_get_contents($ruta);
        $imagen = $contenido === false ? false : @imagecreatefromstring($contenido);
        if ($imagen === false) {
            throw new RuntimeException('El archivo del comprobante no es una imagen que se pueda leer. Escribe los datos a mano.');
        }

        $ancho = imagesx($imagen);
        if ($ancho < self::ANCHO_MINIMO) {
            $escalada = imagescale($imagen, $ancho * 2, -1, IMG_BICUBIC);
            if ($escalada !== false) {
                imagedestroy($imagen);
                $imagen = $escalada;
            }
        }
        imagefilter($imagen, IMG_FILTER_GRAYSCALE);

        $base = tempnam(sys_get_temp_dir(), 'ocr');
        @unlink($base);
        $temporal = $base.'.png';
        imagepng($imagen, $temporal);
        imagedestroy($imagen);

        return $temporal;
    }
}
