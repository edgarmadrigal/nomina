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
    public function isrPeriodo($gravable, $diasPeriodo)
    {
        if ($gravable <= 0 || $diasPeriodo <= 0) return 0.0;
        $mes = $this->parametro('PERIODO_MENSUAL');
        return round($this->aplicarTarifa('ISR_MENSUAL', round($gravable / $diasPeriodo * $mes, 2)), 2) * $diasPeriodo / $mes;   // como Microsip: mensual e ISR a centavos
    }

    /** Subsidio para el empleo del periodo (0 si el ingreso mensual pasa del tope). */
    public function subsidioPeriodo($gravable, $diasPeriodo, $diasSubsidio = null, $irregularPrevio = 0)
    {
        if ($diasPeriodo <= 0) return 0.0;
        $mes = $this->parametro('PERIODO_MENSUAL');
        $tope = $this->parametro('SUBSIDIO_TOPE_MENSUAL');
        // El aguinaldo ya pagado en el mes cuenta para el tope con su parte mensual (irregular / 365 × 30.4)
        if ($tope > 0 && $gravable / $diasPeriodo * $mes + $irregularPrevio / 365 * $mes > $tope) return 0.0;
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
                                $irregularPrevio = 0, $isrIrregularPrevio = 0, $percepcionesMes = null)
    {
        $isr = $this->isrPeriodo($gravableAcumulado, $diasAcumulados);
        $sub = $this->subsidioPeriodo($gravableAcumulado, $diasAcumulados, null, $irregularPrevio);
        $neto = max(round($isr, 2) - round($sub, 2), 0) - $retenidoPrevio;
        // Aguinaldo (u otra nómina especial) pagado antes en el mes: Microsip vuelve a calcular su ISR (art. 174)
        // con el ordinario acumulado del mes y descuenta lo que ya se le retuvo en esa nómina
        $irrPrev = 0.0;
        if ($irregularPrevio > 0) {
            $irrPrev = $this->isrIrregularAjuste($gravableAcumulado, $irregularPrevio, $diasAcumulados);
            $neto += $irrPrev - $isrIrregularPrevio;
        }
        // Art. 174 RLISR: el sueldo ordinario mensual es el acumulado del mes
        $irr = $this->isrIrregularAjuste($gravableAcumulado, $irregular, $diasAcumulados);
        // Art. 96 LISR: no se retiene a quien gana el salario mínimo y en el mes no percibe más que eso
        $sm = $this->parametro('SALARIO_MINIMO');
        if ($sm > 0 && ($salarioDiario === null || $salarioDiario <= $sm) && ($percepcionesMes === null ? $gravableAcumulado : $percepcionesMes) + $irregularPrevio <= round($sm * $diasAcumulados, 2)) {
            return array('isr' => round($isr, 2), 'subsidio' => round($sub, 2), 'isrIrregular' => $irr,
                         'retencion' => $irr, 'ajuste' => 0.0, 'exentoSalarioMinimo' => 1);
        }
        return array('isr' => round($isr, 2), 'subsidio' => round($sub, 2), 'isrIrregular' => $irr, 'isrIrregularPrevio' => $irrPrev,
                     'retencion' => round(max($neto, 0) + $irr, 2), 'ajuste' => round(min($neto, 0), 2));
    }

    /**
     * ISR del aguinaldo ya pagado, recalculado en el ajuste mensual (art. 174 RLISR) con el redondeo de Microsip:
     * ordinario mensual y parte mensual del irregular a centavos, ISR de tarifa a centavos, y la diferencia
     * entre la parte mensual sin redondear por el monto irregular.
     */
    public function isrIrregularAjuste($gravableOrdinario, $irregular, $diasPeriodo)
    {
        if ($irregular <= 0 || $diasPeriodo <= 0) return 0.0;
        $mes = $this->parametro('PERIODO_MENSUAL');
        $ord = round($gravableOrdinario / $diasPeriodo * $mes, 2);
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
