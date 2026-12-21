<?php

use Carbon\Carbon;

if (! function_exists('formatearFecha')) {
    function formatearFecha($fecha): string
    {
        if (empty($fecha)) {
            return '';
        }
        try {
            return Carbon::parse($fecha)->format('d-m-Y');
        } catch (Exception $e) {
            return '';
        }
    }
}

if (! function_exists('formatearFechaLarga')) {
    function formatearFechaLarga($fecha): string
    {
        if (empty($fecha)) {
            return '';
        }
        try {
            return Carbon::parse($fecha)->locale('es_AR')->translatedFormat('j \d\e F \d\e\l Y');
        } catch (Exception $e) {
            return '';
        }
    }
}

if (! function_exists('normalizarMonto')) {
    /**
     * Lee un monto escrito a mano (formato argentino "1.500.000,50", "$ 12.500" o "1500.5") y lo
     * devuelve como número con punto decimal ("1500000.50"). Null si no es un monto.
     * Lo comparten formatearMoneda y num2letras para que el número y las letras coincidan.
     */
    function normalizarMonto($monto): ?string
    {
        $limpio = preg_replace('/[\$\s]+/u', '', trim((string) ($monto ?? '')));

        if ($limpio === '' || $limpio === null) {
            return null;
        }

        if (str_contains($limpio, ',')) {
            return preg_match('/^-?(?:\d+|\d{1,3}(?:\.\d{3})+),\d+$/', $limpio)
                ? str_replace(['.', ','], ['', '.'], $limpio)
                : null;
        }
        if (preg_match('/^-?\d+\.\d{1,2}$/', $limpio) || preg_match('/^-?\d+$/', $limpio)) {
            return $limpio;
        }
        if (preg_match('/^-?\d{1,3}(?:\.\d{3})+$/', $limpio)) {
            return str_replace('.', '', $limpio);
        }

        return null;
    }
}

if (! function_exists('formatearMoneda')) {
    function formatearMoneda($monto): string
    {
        $original = (string) ($monto ?? '');
        if (trim($original) === '') {
            return '';
        }

        $normalizado = normalizarMonto($original);

        return $normalizado === null ? $original : number_format((float) $normalizado, 2, ',', '.');
    }
}

if (! function_exists('num2letras')) {
    function num2letras($numero): string
    {
        if (empty($numero)) {
            return '';
        }
        $normalizado = normalizarMonto($numero);
        if ($normalizado === null) {
            return '';
        }
        $numero = (float) $normalizado;
        if ($numero == 0) {
            return 'CERO';
        }

        $integerPart = (int) floor($numero);
        $decimalPart = (int) round(($numero - $integerPart) * 100);

        $letters = convertNumberToLetters($integerPart);
        $result = $letters.' con '.str_pad((string) $decimalPart, 2, '0', STR_PAD_LEFT).'/100';

        return $result;
    }
}

function convertNumberToLetters(int $number): string
{
    if ($number < 0) {
        return 'MENOS '.convertNumberToLetters(-$number);
    }
    if ($number == 0) {
        return '';
    }

    if ($number < 1000) {
        return convertirCentenas($number);
    }

    if ($number < 1000000) {
        $miles = intdiv($number, 1000);
        $resto = $number % 1000;
        // 1000 = "MIL" (no "UN MIL"); 21000 = "VEINTIÚN MIL".
        $palabra = $miles == 1 ? 'MIL' : apocoparUno(convertirCentenas($miles)).' MIL';

        return trim($palabra.' '.convertirCentenas($resto));
    }

    $millones = intdiv($number, 1000000);
    $resto = $number % 1000000;
    $palabra = $millones == 1 ? 'UN MILLÓN' : apocoparUno(convertNumberToLetters($millones)).' MILLONES';

    return trim($palabra.' '.convertNumberToLetters($resto));
}

/**
 * 0-999 en letras. 100 = "CIEN", 30 = "TREINTA" (sin "Y" colgando).
 */
function convertirCentenas(int $number): string
{
    $hasta29 = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
        'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
        'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];
    $decenas = [3 => 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];
    $centenas = [1 => 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

    if ($number == 100) {
        return 'CIEN';
    }

    $partes = [];
    if ($number >= 100) {
        $partes[] = $centenas[intdiv($number, 100)];
        $number %= 100;
    }

    if ($number >= 30) {
        $unidad = $number % 10;
        $partes[] = $decenas[intdiv($number, 10)].($unidad ? ' Y '.$hasta29[$unidad] : '');
    } elseif ($number > 0) {
        $partes[] = $hasta29[$number];
    }

    return implode(' ', $partes);
}

/**
 * "UNO" delante de MIL/MILLONES se apocopa: "VEINTIÚN MIL", "TREINTA Y UN MIL".
 */
function apocoparUno(string $letras): string
{
    return preg_replace(['/VEINTIUNO$/u', '/\bUNO$/u'], ['VEINTIÚN', 'UN'], $letras);
}
