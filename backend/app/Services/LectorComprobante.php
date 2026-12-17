<?php

namespace App\Services;

/**
 * Lee el texto de un comprobante de transferencia (lo que devuelve el OCR de la foto que manda el
 * cliente) y saca lo que sirve para compararlo con la notificación del banco. Cálculo puro, probado en
 * tests/Unit/LectorComprobanteTest.php.
 *
 * Los comprobantes cambian según la app (Bancolombia, Nequi, Daviplata, otros bancos) y el OCR se
 * equivoca, así que todo es opcional: lo que no se reconoce con seguridad queda en null (nunca se
 * adivina) y una persona lo puede escribir a mano. Nada de esto valida un pago: solo ayuda a revisar.
 */
final class LectorComprobante
{
    private const MESES = [
        'ENERO' => 1, 'ENE' => 1, 'FEBRERO' => 2, 'FEB' => 2, 'MARZO' => 3, 'MAR' => 3, 'ABRIL' => 4, 'ABR' => 4,
        'MAYO' => 5, 'MAY' => 5, 'JUNIO' => 6, 'JUN' => 6, 'JULIO' => 7, 'JUL' => 7, 'AGOSTO' => 8, 'AGO' => 8,
        'SEPTIEMBRE' => 9, 'SETIEMBRE' => 9, 'SEP' => 9, 'SEPT' => 9, 'SET' => 9, 'OCTUBRE' => 10, 'OCT' => 10,
        'NOVIEMBRE' => 11, 'NOV' => 11, 'DICIEMBRE' => 12, 'DIC' => 12,
    ];

    // Apps y bancos que se reconocen (informativo). El orden importa: lo más específico primero.
    private const APPS = [
        'NEQUI' => 'Nequi', 'DAVIPLATA' => 'Daviplata', 'BANCOLOMBIA' => 'Bancolombia', 'DAVIVIENDA' => 'Davivienda',
        'BBVA' => 'BBVA', 'BANCO DE BOGOTA' => 'Banco de Bogotá', 'BANCO DE OCCIDENTE' => 'Banco de Occidente',
        'BANCO POPULAR' => 'Banco Popular', 'AV VILLAS' => 'AV Villas', 'CAJA SOCIAL' => 'Banco Caja Social',
        'COLPATRIA' => 'Scotiabank Colpatria', 'SCOTIABANK' => 'Scotiabank Colpatria', 'ITAU' => 'Itaú',
        'BANCO AGRARIO' => 'Banco Agrario', 'FALABELLA' => 'Banco Falabella', 'LULO' => 'Lulo Bank',
        'MOVII' => 'Movii', 'DALE' => 'Dale', 'NU COLOMBIA' => 'Nu', 'NUBANK' => 'Nu', 'TRANSFIYA' => 'Transfiya',
    ];

    // Palabras junto a las que suele estar el valor transferido, y las de otros valores que no lo son
    private const CLAVES_VALOR = '/\b(VALOR|MONTO|TOTAL|ENVIASTE|TRANSFERISTE|PAGASTE|CANTIDAD|TRANSFERENCIA POR|ENVIO POR|RECIBE)\b/';
    private const OTROS_VALORES = '/\b(COSTO|COMISION|SALDO|CUOTA|IVA|GMF|4\s*X\s*1000|IMPUESTO|DISPONIBLE|CUPO|TARIFA)\b/';

    // Palabras que anteceden el número de comprobante o de la transacción
    private const CLAVES_REFERENCIA = '/\b(COMPROBANTE|REFERENCIA|REF|APROBACION|AUTORIZACION|TRANSACCION|CUS|CODIGO|RECIBO|OPERACION|ID)\b/';
    private const RELLENO_REFERENCIA = ['NO', 'NRO', 'NUM', 'NUMERO', 'N', 'DE', 'DEL', 'LA', 'EL', 'TRANSACCION', 'TRANSFERENCIA', 'APROBACION', 'OPERACION', ''];

    /**
     * @return array{valor: ?float, fecha: ?string, hora: ?string, referencia: ?string, cuenta_destino: ?string, cuentas: list<string>, app: ?string}
     *         fecha AAAA-MM-DD y hora HH:MM (24 h), como se ven en el comprobante (hora de Colombia).
     */
    public static function analizar(string $texto): array
    {
        $lineas = array_values(array_filter(array_map(
            fn ($l) => trim(preg_replace('/[ \t]+/', ' ', self::normalizar($l))),
            preg_split('/\R/u', $texto) ?: [],
        ), fn ($l) => $l !== ''));

        [$cuentaDestino, $cuentas] = self::cuentas($lineas);

        return [
            'valor' => self::valor($lineas),
            'fecha' => self::fecha($lineas),
            'hora' => self::hora($lineas),
            'referencia' => self::referencia($lineas),
            'cuenta_destino' => $cuentaDestino,
            'cuentas' => $cuentas,
            'app' => self::app(implode(' ', $lineas)),
        ];
    }

    /** Mayúsculas sin tildes; el OCR suele confundir la S de "$" y algunos signos, se dejan como vienen. */
    public static function normalizar(string $texto): string
    {
        $sin = strtr(mb_strtoupper($texto, 'UTF-8'), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);

        return preg_replace('/[^\P{C}\n]/u', ' ', $sin);
    }

    /**
     * "299.000", "299,000", "$ 1.250.000,50", "1,250,000.50", "299 000" → número. Si un separador va
     * seguido de exactamente tres dígitos es de miles; con uno o dos, decimal. Null si no es claro.
     */
    public static function aNumero(string $cifra): ?float
    {
        $c = preg_replace('/(?<=\d)\s(?=\d{3}\b)/', '', trim($cifra));
        if (! preg_match('/^\d{1,3}([.,]\d{3})*([.,]\d{1,2})?$|^\d+([.,]\d{1,2})?$/', $c)) {
            return null;
        }
        if (preg_match('/[.,](\d{1,2})$/', $c, $m)) {
            $entero = preg_replace('/[.,]/', '', substr($c, 0, -strlen($m[0])));

            return (float) ($entero.'.'.$m[1]);
        }

        return (float) preg_replace('/[.,]/', '', $c);
    }

    /** @param list<string> $lineas */
    private static function valor(array $lineas): ?float
    {
        $cifra = '(\d{1,3}(?:[.,\s]\d{3})+(?:[.,]\d{1,2})?|\d+(?:[.,]\d{1,2})?)';
        $conClave = [];
        $conSigno = [];

        foreach ($lineas as $i => $linea) {
            if (preg_match(self::OTROS_VALORES, $linea)) {
                continue;
            }
            $clave = preg_match(self::CLAVES_VALOR, $linea) || ($i > 0 && preg_match(self::CLAVES_VALOR, $lineas[$i - 1]) && ! preg_match('/\d/', $lineas[$i - 1]));

            // Con signo de pesos (o COP); con palabra clave también se acepta sin signo
            if (preg_match_all('/(?:\$|COP)\s*'.$cifra.'/', $linea, $m)) {
                foreach ($m[1] as $c) {
                    if (($n = self::aNumero($c)) !== null && $n > 0) {
                        $clave ? $conClave[] = $n : $conSigno[] = $n;
                    }
                }
            } elseif ($clave && preg_match('/(?:\bPOR\b|:)?\s*'.$cifra.'\s*(?:COP|PESOS)?\s*$/', $linea, $m) && str_contains($m[0], (string) $m[1])) {
                $n = self::aNumero($m[1]);
                // Sin signo, solo si parece dinero (con separador de miles) para no tomar fechas u horas
                if ($n !== null && $n >= 1000 && preg_match('/[.,\s]\d{3}/', $m[1])) {
                    $conClave[] = $n;
                }
            }
        }

        if ($conClave) {
            return count(array_unique($conClave)) === 1 ? $conClave[0] : null;
        }

        return count(array_unique($conSigno)) === 1 ? $conSigno[0] : null; // varios valores distintos: no se adivina
    }

    /** @param list<string> $lineas */
    private static function fecha(array $lineas): ?string
    {
        $meses = implode('|', array_keys(self::MESES));
        foreach ($lineas as $linea) {
            $candidatas = [];
            if (preg_match('/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})\b/', $linea, $m)) {
                $candidatas[] = [(int) $m[3], (int) $m[2], (int) $m[1]];
            }
            if (preg_match('/\b(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})\b/', $linea, $m)) {
                $candidatas[] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            }
            if (preg_match('/\b(\d{1,2})\s*(?:DE\s+)?('.$meses.')\.?\s*(?:DE\s+|DEL\s+)?,?\s*(\d{4})\b/', $linea, $m)) {
                $candidatas[] = [(int) $m[3], self::MESES[$m[2]], (int) $m[1]];
            }
            if (preg_match('/\b('.$meses.')\.?\s*(\d{1,2})\s*(?:DE\s+|,)?\s*(\d{4})\b/', $linea, $m)) {
                $candidatas[] = [(int) $m[3], self::MESES[$m[1]], (int) $m[2]];
            }
            foreach ($candidatas as [$a, $mes, $d]) {
                if ($a >= 2020 && $a <= 2100 && checkdate($mes, $d, $a)) {
                    return sprintf('%04d-%02d-%02d', $a, $mes, $d);
                }
            }
        }

        return null;
    }

    /**
     * La hora de la transferencia, no la del reloj del celular (que sale arriba en las capturas): se
     * prefiere la que está junto a la fecha o a la palabra HORA; si no, una sola hora fuera de las dos
     * primeras líneas.
     *
     * @param  list<string>  $lineas
     */
    private static function hora(array $lineas): ?string
    {
        // Solo con dos puntos: con punto se confundiría con valores ("$ 12.500" no son las 12:50)
        $patron = '/\b(\d{1,2}):(\d{2})(?::\d{2})?(?!\d)\s*(?:([AP])\.?\s*M\b\.?)?/';
        $conContexto = [];
        $otras = [];

        foreach ($lineas as $i => $linea) {
            if (! preg_match_all($patron, $linea, $m, PREG_SET_ORDER)) {
                continue;
            }
            $contexto = preg_match('/\bHORA\b|\d{4}|\b(\d{1,2})[\/\-](\d{1,2})\b/', $linea)
                || ($i > 0 && preg_match('/\b(HORA|FECHA)\b/', $lineas[$i - 1]));
            foreach ($m as $h) {
                $hora = (int) $h[1];
                $min = (int) $h[2];
                $ampm = $h[3] ?? '';
                if ($min > 59 || $hora > 23 || ($ampm !== '' && ($hora < 1 || $hora > 12))) {
                    continue;
                }
                if ($ampm === 'P' && $hora < 12) {
                    $hora += 12;
                } elseif ($ampm === 'A' && $hora === 12) {
                    $hora = 0;
                }
                $valor = sprintf('%02d:%02d', $hora, $min);
                if ($contexto) {
                    $conContexto[] = $valor;
                } elseif ($i >= 2) {
                    $otras[] = $valor;
                }
            }
        }

        if ($conContexto) {
            return $conContexto[0];
        }

        return count(array_unique($otras)) === 1 ? $otras[0] : null;
    }

    /**
     * Número del comprobante o de la transacción: el primer código (4 a 30 caracteres, con al menos 4
     * dígitos) que sigue a una palabra como COMPROBANTE, REFERENCIA, CUS o APROBACIÓN, en la misma línea
     * o en la siguiente. Se devuelve sin espacios ni guiones.
     *
     * @param  list<string>  $lineas
     */
    private static function referencia(array $lineas): ?string
    {
        foreach ($lineas as $i => $linea) {
            if (! preg_match_all(self::CLAVES_REFERENCIA, $linea, $claves, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($claves[0] as [$palabra, $pos]) {
                $resto = substr($linea, $pos + strlen($palabra)).' '.($lineas[$i + 1] ?? '');
                foreach (preg_split('/[\s:#°º.]+/', $resto) as $token) {
                    if (in_array($token, self::RELLENO_REFERENCIA, true)) {
                        continue;
                    }
                    $codigo = str_replace('-', '', $token);
                    if (preg_match('/^[A-Z0-9]{4,30}$/', $codigo) && preg_match_all('/\d/', $codigo) >= 4) {
                        return $codigo;
                    }
                    break; // la primera palabra después de la clave no es un código: probar otra clave
                }
            }
        }

        return null;
    }

    /**
     * Cuentas enmascaradas ("*0331", "**0331", "•••• 0331", "XX0331", "terminada en 0331"). La de destino
     * es la de la sección de destino: desde una línea con DESTINO, PARA, DESTINATARIO… hasta una con
     * ORIGEN o DESDE (en la app de Bancolombia la cuenta va dos líneas debajo de "Producto destino").
     * Si no hay secciones y hay una sola cuenta, se toma esa.
     *
     * @param  list<string>  $lineas
     * @return array{0: ?string, 1: list<string>}
     */
    private static function cuentas(array $lineas): array
    {
        $todas = [];
        $destino = [];
        $seccion = null;
        foreach ($lineas as $linea) {
            $origen = preg_match('/\b(ORIGEN|DESDE|DEBITO|DE TU CUENTA|DE DONDE)\b/', $linea);
            $haciaDestino = preg_match('/\b(DESTINO|PARA|DESTINATARIO|ABONO|RECEPTOR|A LA CUENTA|ENVIASTE A|PASASTE PLATA A)\b/', $linea);
            if ($origen) {
                $seccion = 'origen';
            } elseif ($haciaDestino) {
                $seccion = 'destino';
            }
            if (! preg_match_all('/(?:[*•·]+\s*|X{2,}\s*|TERMINAD[AO] EN\s+)(\d{3,6})\b/u', $linea, $m)) {
                continue;
            }
            foreach ($m[1] as $cuenta) {
                $todas[] = $cuenta;
                if ($seccion === 'destino') {
                    $destino[] = $cuenta;
                }
            }
        }
        $todas = array_values(array_unique($todas));
        $destino = array_values(array_unique($destino));

        $cuenta = count($destino) === 1 ? $destino[0] : (! $destino && count($todas) === 1 ? $todas[0] : null);

        return [$cuenta, $todas];
    }

    private static function app(string $texto): ?string
    {
        $mejor = null;
        $posicion = PHP_INT_MAX;
        foreach (self::APPS as $clave => $nombre) {
            if (preg_match('/\b'.$clave.'\b/', $texto, $m, PREG_OFFSET_CAPTURE) && $m[0][1] < $posicion) {
                $mejor = $nombre;
                $posicion = $m[0][1];
            }
        }

        return $mejor; // la que aparece primero (el encabezado del comprobante)
    }
}
