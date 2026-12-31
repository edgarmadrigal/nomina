<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Motor de cálculo de nómina (sin base de datos: recibe tarifas y parámetros ya leídos).
 * Reproduce el cálculo de Microsip Nómina:
 *   - ISR: la percepción gravable del periodo se lleva a mensual (÷ días del periodo × 30.4), se aplica la
 *     tarifa mensual (art. 96 LISR) y se regresa al periodo (× días ÷ 30.4).
 *   - Subsidio para el empleo 2026: % de la UMA (NomParametro SUBSIDIO_PCT) × días del periodo, si el ingreso
 *     mensual no pasa del tope. Solo reduce el ISR; si es mayor, el ISR queda en 0 (ya no se paga en efectivo).
 *   - Percepciones irregulares (prima vacacional, aguinaldo): art. 174 RLISR, tasa marginal sobre el excedente.
 *   - IMSS del trabajador: ramos de NomCuotaIMSS sobre el SBC (tope 25 UMA) por días cotizados.
 */
class NominaMotor {

    /** @var array tarifas por tipo: [ ['li'=>, 'cuota'=>, 'pct'=>], ... ] ordenadas por límite inferior */
    private $tarifas = array();
    /** @var array parámetros vigentes: UMA, SUBSIDIO_PCT, SUBSIDIO_TOPE_MENSUAL, PERIODO_MENSUAL */
    private $p = array();
    /** @var array cuotas IMSS: clave => ['base'=>, 'obrero'=>%, 'patron'=>%] */
    private $imss = array();

    public function __construct($cfg = array())
    {
        if (!empty($cfg)) $this->configurar($cfg['tarifas'], $cfg['parametros'], $cfg['imss']);
    }

    public function configurar(array $tarifas, array $parametros, array $imss)
    {
        foreach ($tarifas as $tipo => $renglones) {
            usort($renglones, function ($a, $b) { return $a['li'] < $b['li'] ? -1 : 1; });
            $this->tarifas[$tipo] = $renglones;
        }
        $this->p = $parametros + array('PERIODO_MENSUAL' => 30.4);
        $this->imss = $imss;
        return $this;
    }

    public function parametro($clave) { return isset($this->p[$clave]) ? (float) $this->p[$clave] : 0.0; }

    /** Aplica una tarifa (límite inferior, cuota fija, % sobre excedente) a una base. */
    public function aplicarTarifa($tipo, $base)
    {
        if ($base <= 0 || empty($this->tarifas[$tipo])) return 0.0;
        $r = null;
        foreach ($this->tarifas[$tipo] as $t) { if ($base >= $t['li']) $r = $t; else break; }
        if (!$r) return 0.0;
        return $r['cuota'] + ($base - $r['li']) * $r['pct'] / 100;
    }

    /** % del renglón de una tarifa por rangos (cesantía y vejez patronal: base = SBC en veces UMA). */
    public function porcentajeTarifa($tipo, $base)
    {
        $pct = 0.0;
        if (empty($this->tarifas[$tipo])) return $pct;
        foreach ($this->tarifas[$tipo] as $t) { if ($base >= $t['li']) $pct = $t['pct']; else break; }
        return (float) $pct;
    }

    /** ISR del periodo (antes de subsidio) con la tarifa mensual proporcionada. */
    public function isrPeriodo($gravable, $diasPeriodo, $mensual = 0)
    {
        if ($gravable + $mensual <= 0 || $diasPeriodo <= 0) return 0.0;
        $mes = $this->parametro('PERIODO_MENSUAL');
        // $mensual: percepciones de tipo "mensual" (Microsip CONCEPTOS_NO.TIPO_PERCEP = 'B', p. ej. VPA vacaciones pagadas):
        // se suman completas al ingreso mensual, sin proporcionarlas por días
        return round($this->aplicarTarifa('ISR_MENSUAL', round($gravable / $diasPeriodo * $mes, 2) + $mensual), 2) * $diasPeriodo / $mes;   // como Microsip: mensual e ISR a centavos
    }

    /** Subsidio para el empleo del periodo (0 si el ingreso mensual pasa del tope). */
    public function subsidioPeriodo($gravable, $diasPeriodo, $diasSubsidio = null, $irregularPrevio = 0, $mensual = 0)
    {
        if ($diasPeriodo <= 0) return 0.0;
        $mes = $this->parametro('PERIODO_MENSUAL');
        $tope = $this->parametro('SUBSIDIO_TOPE_MENSUAL');
        // El aguinaldo ya pagado en el mes cuenta para el tope con su parte mensual (irregular / 365 × 30.4)
        if ($tope > 0 && $gravable / $diasPeriodo * $mes + $mensual + $irregularPrevio / 365 * $mes > $tope) return 0.0;
        // El subsidio del mes no pasa de un mes (30.4 días), aunque el mes de nómina tenga 5 semanas
        if ($diasSubsidio === null) $diasSubsidio = min($diasPeriodo, $mes);
        return $this->parametro('UMA') * $this->parametro('SUBSIDIO_PCT') / 100 * $diasSubsidio;
    }

    /**
     * ISR de percepciones irregulares (art. 174 RLISR): tasa = diferencia de ISR mensual al sumar
     * irregular/365×30.4 a la percepción ordinaria mensual, aplicada al monto irregular.
     */
    public function isrIrregular($gravableOrdinario, $irregular, $diasPeriodo)
    {
        // Mismo redondeo que Microsip (ver isrIrregularAjuste): validado al centavo contra 12 nóminas
        return $this->isrIrregularAjuste($gravableOrdinario, $irregular, $diasPeriodo);
    }

    /**
     * ISR a retener del periodo.
     * @return array isr (antes de subsidio), subsidio, retencion (>= 0), isrIrregular
     */
    public function isr($gravableOrdinario, $irregular, $diasPeriodo, $diasSubsidio = null)
    {
        $isr = round($this->isrPeriodo($gravableOrdinario, $diasPeriodo), 2);
        $sub = round($this->subsidioPeriodo($gravableOrdinario, $diasPeriodo, $diasSubsidio), 2);
        $irr = round($this->isrIrregular($gravableOrdinario, $irregular, $diasPeriodo), 2);
        return array('isr' => $isr, 'subsidio' => $sub, 'isrIrregular' => $irr,
                     'retencion' => round(max($isr - $sub, 0) + $irr, 2));
    }

    /**
     * ISR con ajuste mensual (Microsip FRECUENCIAS_PAGO.HACER_AJUSTE = S): en cada nómina del mes se calcula
     * el ISR sobre lo ACUMULADO del mes (gravable ordinario y días de todas las nóminas del mes, incluida
     * esta), menos el subsidio de esos días, y se le resta lo ya retenido en las nóminas anteriores del mes.
     * El mes de nómina va de la nómina siguiente a la marcada "última del mes" hasta la siguiente marcada.
     * @return array isr, subsidio, isrIrregular, retencion, ajuste (negativo si ya se retuvo de más)
     */
    public function isrAjustado($gravableAcumulado, $diasAcumulados, $retenidoPrevio, $irregular = 0, $salarioDiario = null,
                                $irregularPrevio = 0, $isrIrregularPrevio = 0, $percepcionesMes = null, $mensualAcumulado = 0, $diasTopeSM = null)
    {
        // $gravableAcumulado incluye $mensualAcumulado (lo de tipo mensual, que no se proporciona por días)
        $prop = $gravableAcumulado - $mensualAcumulado;
        $isr = $this->isrPeriodo($prop, $diasAcumulados, $mensualAcumulado);
        // El tope del subsidio cuenta también lo irregular de esta nómina (prima vacacional), como el aguinaldo previo
        $sub = $this->subsidioPeriodo($prop, $diasAcumulados, null, $irregularPrevio + $irregular, $mensualAcumulado);
        // Sin tope en 0: lo que el subsidio pasa del ISR y lo retenido de más en el mes compensan el ISR de lo irregular
        $neto = round($isr, 2) - round($sub, 2) - $retenidoPrevio;
        // Aguinaldo (u otra nómina especial) pagado antes en el mes: Microsip vuelve a calcular su ISR (art. 174)
        // con el ordinario acumulado del mes y descuenta lo que ya se le retuvo en esa nómina
        $irrPrev = 0.0;
        if ($irregularPrevio > 0) {
            $irrPrev = $this->isrIrregularAjuste($prop, $irregularPrevio, $diasAcumulados, $mensualAcumulado);
            $neto += $irrPrev - $isrIrregularPrevio;
        }
        // Art. 174 RLISR: el sueldo ordinario mensual es el acumulado del mes
        $irr = $this->isrIrregularAjuste($prop, $irregular, $diasAcumulados, $mensualAcumulado);
        // Art. 96 LISR: no se retiene a quien gana el salario mínimo y en el mes no percibe más que eso
        $sm = $this->parametro('SALARIO_MINIMO');
        if ($sm > 0 && ($salarioDiario === null || $salarioDiario <= $sm) && ($percepcionesMes === null ? $gravableAcumulado : $percepcionesMes) + $irregularPrevio <= round($sm * ($diasTopeSM === null ? $diasAcumulados : $diasTopeSM), 2)) {
            return array('isr' => round($isr, 2), 'subsidio' => round($sub, 2), 'isrIrregular' => $irr,
                         'retencion' => $irr, 'ajuste' => 0.0, 'exentoSalarioMinimo' => 1);
        }
        return array('isr' => round($isr, 2), 'subsidio' => round($sub, 2), 'isrIrregular' => $irr, 'isrIrregularPrevio' => $irrPrev,
                     'retencion' => round(max($neto + $irr, 0), 2), 'ajuste' => round(min($neto + $irr, 0), 2));
    }

    /**
     * ISR del aguinaldo ya pagado, recalculado en el ajuste mensual (art. 174 RLISR) con el redondeo de Microsip:
     * ordinario mensual y parte mensual del irregular a centavos, ISR de tarifa a centavos, y la diferencia
     * entre la parte mensual sin redondear por el monto irregular.
     */
    public function isrIrregularAjuste($gravableOrdinario, $irregular, $diasPeriodo, $mensual = 0)
    {
        if ($irregular <= 0 || $diasPeriodo <= 0) return 0.0;
        $mes = $this->parametro('PERIODO_MENSUAL');
        $ord = round($gravableOrdinario / $diasPeriodo * $mes, 2) + $mensual;
        $extra = $irregular / 365 * $mes;
        $dif = round($this->aplicarTarifa('ISR_MENSUAL', $ord + round($extra, 2)), 2) - round($this->aplicarTarifa('ISR_MENSUAL', $ord), 2);
        return round($dif / $extra * $irregular, 2);
    }

    /** Qué base del periodo usa cada ramo (como PAGOS_NOMINA.SBC_* de Microsip). */
    private static $baseRamo = array(
        'EM_CUOTA_FIJA' => 'smdf', 'EM_EXCEDENTE' => 'exc', 'EM_DINERO' => 'din', 'EM_PENSIONADOS' => 'din',
        'INVALIDEZ_VIDA' => 'ivcv', 'CESANTIA_VEJEZ' => 'ivcv', 'RETIRO' => 'ret', 'GUARDERIAS' => 'din', 'INFONAVIT' => 'inf');

    /**
     * Cuotas IMSS a partir de las bases ya armadas del periodo (importe = SBC × días de cada ramo):
     * smdf (UMA × días), exc (excedente de 3 UMA × días), din (enf. y mat.), ivcv (invalidez, cesantía),
     * ret (retiro), inf (INFONAVIT), rie (riesgo de trabajo). Así salen igual las semanas que cruzan
     * de mes o de bimestre (días con SBC distinto) y los ausentismos.
     * @param float $sbc SBC diario (para la tasa patronal de cesantía por veces UMA)
     * @param float $primaRiesgo prima de riesgo del registro patronal en %
     */
    public function imssPorBases(array $bases, $sbc, $primaRiesgo = 0)
    {
        $uma = $this->parametro('UMA');
        $det = array(); $to = 0; $tp = 0;
        foreach ($this->imss as $clave => $c) {
            $campo = isset(self::$baseRamo[$clave]) ? self::$baseRamo[$clave] : 'din';
            $b = isset($bases[$campo]) ? (float) $bases[$campo] : 0;
            $o = $b * $c['obrero'] / 100;
            $pt = $clave === 'CESANTIA_VEJEZ' ? $b * $this->porcentajeTarifa('CESANTIA', $uma > 0 ? $sbc / $uma : 0) / 100 : $b * $c['patron'] / 100;
            $det[$clave] = array('obrero' => round($o, 2), 'patron' => round($pt, 2));
            $to += round($o, 2); $tp += round($pt, 2);   // como Microsip: cada ramo a centavos y luego se suma
        }
        if ($primaRiesgo > 0 && isset($bases['rie'])) {
            $r = (float) $bases['rie'] * $primaRiesgo / 100;
            $det['RIESGO_TRABAJO'] = array('obrero' => 0, 'patron' => round($r, 2));
            $tp += $r;
        }
        return array('obrero' => round($to, 2), 'patron' => round($tp, 2), 'detalle' => $det);
    }

    // ======================= Cálculo completo del pago =======================

    /**
     * Bases del IMSS del periodo como las arma Microsip (PAGOS_NOMINA.SBC_*):
     * cuota fija = UMA × días; excedente, prestaciones en dinero e INFONAVIT = SBC × días;
     * invalidez y vida, cesantía, retiro y riesgo = SBC × (días − ausentismos).
     * $sbc puede ser un número o tramos [['sbc' => , 'dias' => ], ...] cuando el SBC cambió dentro del
     * periodo (bimestre nuevo, aumento): los días antes del cambio van con el SBC anterior y los ausentismos
     * se descuentan del último tramo.
     */
    public function basesImss($sbc, $diasCot, $ausencias = 0, $incapacidad = 0)
    {
        $uma = $this->parametro('UMA');
        $d = max((float) $diasCot - (float) $incapacidad, 0);
        $tramos = is_array($sbc) ? $sbc : array(array('sbc' => (float) $sbc, 'dias' => $d));
        $b = array('smdf' => 0, 'exc' => 0, 'din' => 0, 'inf' => 0, 'ivcv' => 0);
        $resto = $d; $n = count($tramos); $dias = array();
        foreach (array_values($tramos) as $k => $t) {
            $dias[$k] = $k === $n - 1 ? $resto : min((float) $t['dias'], $resto);
            $resto -= $dias[$k];
        }
        $ultimo = 0; foreach ($dias as $k => $x) if ($x > 0) $ultimo = $k;   // los ausentismos salen del último tramo con días
        foreach (array_values($tramos) as $k => $t) {
            $s = min((float) $t['sbc'], round(25 * $uma, 2)); $x = $dias[$k];
            $b['smdf'] += self::r2($uma * $x); $b['exc'] += self::r2(max(round($s - 3 * $uma, 2), 0) * $x);
            $b['din'] += self::r2($s * $x); $b['inf'] += self::r2($s * $x);
            $b['ivcv'] += self::r2($s * ($k === $ultimo ? max($x - (float) $ausencias, 0) : $x));
        }
        foreach ($b as $k => $v) $b[$k] = self::r2($v);
        $b['ret'] = $b['ivcv']; $b['rie'] = $b['ivcv'];
        return $b;
    }
    /** Redondeo a centavos como en decimal (7.58 × 7.75 = 58.745 → 58.75; en punto flotante da 58.74499…). */
    public static function r2($v)
    {
        return round($v + ($v >= 0 ? 1e-9 : -1e-9), 2);
    }

    /**
     * Evalúa una fórmula de concepto de Microsip (CONCEPTOS_NO.EXPRESION): números, + − × ÷, paréntesis,
     * V("Variable") y C("clave de concepto"). Lanza Exception si trae algo que no conoce (p. ej. "Función").
     */
    public function evaluar($expr, array $vars, array $conceptos = array())
    {
        $s = trim((string) $expr);
        if ($s === '') throw new Exception('Sin fórmula');
        $i = 0;
        $tok = array();
        $n = strlen($s);
        while ($i < $n) {
            $c = $s[$i];
            if (ctype_space($c)) { $i++; continue; }
            if (ctype_digit($c) || $c === '.') {
                $j = $i; while ($j < $n && (ctype_digit($s[$j]) || $s[$j] === '.')) $j++;
                $tok[] = array('n', (float) substr($s, $i, $j - $i)); $i = $j; continue;
            }
            if (strpos('+-*/()', $c) !== false) { $tok[] = array('o', $c); $i++; continue; }
            if (preg_match('/\G([VC])\s*\(\s*"([^"]*)"\s*\)/A', $s, $m, 0, $i)) {
                $nombre = trim($m[2]);
                if ($m[1] === 'V') {
                    if (!array_key_exists($nombre, $vars)) throw new Exception('Variable desconocida ' . $nombre);
                    $tok[] = array('n', (float) $vars[$nombre]);
                } else {
                    $tok[] = array('n', isset($conceptos[$nombre]) ? (float) $conceptos[$nombre] : 0.0);
                }
                $i += strlen($m[0]); continue;
            }
            throw new Exception('Fórmula no soportada: ' . $s);
        }
        $p = 0;
        $v = $this->exprSuma($tok, $p);
        if ($p !== count($tok)) throw new Exception('Fórmula mal formada: ' . $s);
        return $v;
    }

    private function exprSuma(array $t, &$p)
    {
        $v = $this->exprProducto($t, $p);
        while ($p < count($t) && $t[$p][0] === 'o' && ($t[$p][1] === '+' || $t[$p][1] === '-')) {
            $op = $t[$p++][1]; $w = $this->exprProducto($t, $p);
            $v = self::f32($op === '+' ? $v + $w : $v - $w);
        }
        return $v;
    }

    /**
     * Microsip evalúa las fórmulas en precisión simple (float de 32 bits) en cada operación y luego redondea normal:
     * Infonavit 728.84 / 30.4 × 7 = 167.82499695 → 167.82 y 2726.12 / 30.4 × 7 = 627.72503662 → 627.73.
     */
    public static function f32($v)
    {
        $r = unpack('g', pack('g', (float) $v));
        return $r[1];
    }

    private function exprProducto(array $t, &$p)
    {
        $v = $this->exprFactor($t, $p);
        while ($p < count($t) && $t[$p][0] === 'o' && ($t[$p][1] === '*' || $t[$p][1] === '/')) {
            $op = $t[$p++][1]; $w = $this->exprFactor($t, $p);
            $v = self::f32($op === '*' ? $v * $w : ($w == 0 ? 0 : $v / $w));
        }
        return $v;
    }

    private function exprFactor(array $t, &$p)
    {
        if ($p >= count($t)) throw new Exception('Fórmula incompleta');
        $x = $t[$p++];
        if ($x[0] === 'n') return self::f32($x[1]);
        if ($x[1] === '-') return -$this->exprFactor($t, $p);
        if ($x[1] === '+') return $this->exprFactor($t, $p);
        if ($x[1] === '(') {
            $v = $this->exprSuma($t, $p);
            if ($p >= count($t) || $t[$p][1] !== ')') throw new Exception('Falta cerrar paréntesis');
            $p++;
            return $v;
        }
        throw new Exception('Fórmula mal formada');
    }

    /**
     * Calcula los conceptos de un pago como Microsip (percepciones y deducciones, sin ISR ni IMSS).
     * $e: sd, sh (salario por hora), sbc, diasPeriodo, diasTrab, diasVac, horasExt, septimos (séptimos por periodo)
     * $conceptos: lista en el orden de cálculo; cada uno con
     *   clave, naturaleza P/R, tipoCalc ($ F D H %), idInterno, tipoSat, exencion (G T E A I t), diasExentos,
     *   expresion, cuota (de la excepción o del concepto periódico), importe (capturado, solo para tipo $),
     *   exentoPrevio (exento ya dado en el año para los de tope anual)
     * @return array clave => [unidades, importe, gravable, exento, origen] (origen: calculado / capturado / microsip)
     */
    public function calcularPago(array $e, array $conceptos)
    {
        $sd = (float) $e['sd']; $sh = (float) $e['sh'];
        $uma = $this->parametro('UMA'); $sm = $this->parametro('SALARIO_MINIMO');
        $dt = (float) $e['diasTrab']; $dv = (float) $e['diasVac'];
        $di = isset($e['diasIncap']) ? (float) $e['diasIncap'] : 0.0;   // la incapacidad no le quita el séptimo
        $conSeptimo = false; foreach ($conceptos as $c) if ((string) $c['idInterno'] === '2') $conSeptimo = true;   // en una baja a media semana no hay séptimo
        $dp = (float) $e['diasPeriodo'] > 0 ? (float) $e['diasPeriodo'] : 7;
        $septimos = isset($e['septimos']) ? (float) $e['septimos'] : round($dp / 7, 6);
        $r = array(); $imp = array(); $grav = 0.0; $exen = 0.0;
        $vars = array('SalDia' => $sd, 'SalDiaInteg' => (float) $e['sbc'], 'DiasTrabNom' => $dt, 'DiasVacNom' => $dv,
                      'DiasHrsTrabNom' => $dt, 'DiasPeriodo' => $dp, 'SeguroInfonavit' => isset($e['seguroInfonavit']) ? (float) $e['seguroInfonavit'] : 0.0,
                      'SalDiaAguinaldoVariable' => 0.0, 'SalMin' => $sm, 'UMA' => $uma);
        foreach ($conceptos as $c) {
            $u = 0.0; $i = null; $origen = 'calculado'; $crudo = null;
            $vars['MontoCapturado'] = (float) $c['cuota'];
            $vars['PercepGravNom'] = $grav; $vars['PercepExenNom'] = $exen;
            try {
                switch ((string) $c['idInterno']) {
                    case '1':   // sueldo = días trabajados menos su parte de séptimo (como Microsip: total a centavos − séptimo a centavos)
                        $sep = $conSeptimo ? round(($dt + $dv + $di) / $dp * $septimos, 2) : 0.0;   // unidades del séptimo a 2 decimales (faltas por horas)
                        $u = round($dt - $sep, 6); $i = round($sd * $dt, 2) - round($sd * $sep, 2); break;
                    case '2':   // séptimo día proporcional a lo trabajado y vacaciones
                        $u = round(($dt + $dv + $di) / $dp * $septimos, 2); $i = $sd * $u; break;
                    case '3':
                        $u = $dv; $i = $sd * $dv; break;
                    case '4':   // horas extra: dobles hasta 9 a la semana, las demás triples
                        $h = (float) $e['horasExt']; $u = $h;
                        $dob = min($h, 9 * $dp / 7); $tri = max($h - $dob, 0);
                        $crudo = $dob * $sh * 2 + $tri * $sh * 3;
                        $i = round($dob * $sh * 2, 2) + round($tri * $sh * 3, 2); break;
                    case '5':   // horas especiales (triples), todas gravadas
                        $u = isset($e['horasEsp']) ? (float) $e['horasEsp'] : 0.0; $i = round($u * $sh * 3, 2); break;
                    default:
                        if ($c['idInterno'] !== null && $c['idInterno'] !== '') throw new Exception('Interno ' . $c['idInterno']);
                        if ($c['tipoCalc'] === '$') { $i = (float) $c['importe']; $origen = 'capturado'; break; }
                        $v = $this->evaluar($c['expresion'], $vars, $imp);
                        if ($c['tipoCalc'] === '%') $i = $v * (float) $c['cuota'] / 100;
                        elseif ($c['tipoCalc'] === 'D' || $c['tipoCalc'] === 'H') throw new Exception('Por unidades');
                        else $i = $v;
                }
            } catch (Exception $ex) {
                $i = null;
            }
            if ($i === null) { $origen = 'microsip'; $i = (float) $c['importe']; $u = (float) (isset($c['unidades']) ? $c['unidades'] : 0); }
            $i = round($i, 2);
            // Exención de ISR (solo percepciones)
            $x = 0.0;
            if ($c['naturaleza'] === 'P') {
                switch ($c['exencion']) {
                    case 'T': $x = $i; break;
                    case 'E':   // horas extra (art. 93-I LISR): todo si gana el mínimo; si no, 50% hasta 5 UMA por semana; las triples (interno 5) gravan
                        if ((string) $c['idInterno'] === '5') { $x = 0.0; break; }
                        $x = $sd <= $sm ? $i : min(round(($crudo !== null ? $crudo : $i) / 2, 2), round(5 * $uma * $dp / 7, 2)); break;   // mitad del importe sin redondear
                    case 'A':   // tope anual en UMA (prima vacacional 15, aguinaldo 30, prima dominical según el concepto)
                        $x = max(min($i, round((float) $c['diasExentos'] * $uma - (float) $c['exentoPrevio'], 2)), 0); break;
                    case 'G': $x = 0.0; break;
                    default:    // otros (indemnización, etc.): como lo dejó Microsip
                        $x = isset($c['exentoMicrosip']) ? (float) $c['exentoMicrosip'] : 0.0;
                        if ($origen === 'calculado') $origen = 'exencion-microsip';
                }
                $grav += $i - $x; $exen += $x;
            }
            $imp[trim($c['clave'])] = $i;
            $r[trim($c['clave'])] = array('unidades' => round($u, 4), 'importe' => $i, 'gravable' => round($c['naturaleza'] === 'P' ? $i - $x : $i, 2),
                                          'exento' => round($x, 2), 'origen' => $origen);
        }
        return $r;
    }

    /**
     * Cuotas IMSS del periodo.
     * @param float $sbc salario base de cotización diario
     * @param float $dias días cotizados
     * @param float $ausencias días de ausentismo (no cotizan en los ramos sobre SBC salvo enfermedad y maternidad)
     * @return array obrero, patron, detalle[clave => [obrero, patron]]
     */
    public function imss($sbc, $dias, $ausencias = 0)
    {
        $uma = $this->parametro('UMA');
        $sbc = min($sbc, 25 * $uma);
        $det = array(); $to = 0; $tp = 0;
        foreach ($this->imss as $clave => $c) {
            $d = $dias;
            if (in_array($clave, array('INVALIDEZ_VIDA', 'CESANTIA_VEJEZ', 'RETIRO', 'INFONAVIT'), true)) $d = max($dias - $ausencias, 0);
            if ($c['base'] === 'UMA') $b = $uma;
            elseif ($c['base'] === 'EXCEDENTE_3UMA') $b = max($sbc - 3 * $uma, 0);
            else $b = $sbc;
            $o = $b * $d * $c['obrero'] / 100;
            $pt = $b * $d * $c['patron'] / 100;
            if ($clave === 'CESANTIA_VEJEZ') $pt = $b * $d * $this->porcentajeTarifa('CESANTIA', $sbc / $uma) / 100;
            $det[$clave] = array('obrero' => round($o, 2), 'patron' => round($pt, 2));
            $to += round($o, 2); $tp += round($pt, 2);   // como Microsip: cada ramo a centavos y luego se suma
        }
        return array('obrero' => round($to, 2), 'patron' => round($tp, 2), 'detalle' => $det);
    }
}
