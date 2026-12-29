<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Numeración de semanas del sistema (la misma que los SP, DATEPART(wk) con DATEFIRST 1):
 * semanas de lunes a domingo; la semana 1 es la que contiene el 1 de enero.
 *
 * AJUSTE 2026-12-29: la semana que cruza de un año a otro (p. ej. 28-dic-2026 al 03-ene-2027)
 * es SOLO la semana 1 del año nuevo (como en Microsip, donde esa nómina ya es del año nuevo).
 * Ya no existe como "semana 53" del año anterior: el último número de un año es el de la
 * última semana que termina (domingo) dentro de ese año.
 */

/** Lunes de la semana 1 del año (el lunes de la semana que contiene el 1 de enero). */
function semana_lunes1($anio)
{
    $d = new DateTime(sprintf('%04d-01-01', (int) $anio), new DateTimeZone('America/Mexico_City'));
    $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
    return $d;
}

/** Lunes de la semana $semana del año $anio. */
function semana_lunes($anio, $semana)
{
    return semana_lunes1($anio)->modify('+' . (((int) $semana - 1) * 7) . ' days');
}

/** Cuántas semanas tiene el año (52 o 53): la última es la que termina en domingo dentro del año. */
function semana_max($anio)
{
    $dic31 = new DateTime(sprintf('%04d-12-31', (int) $anio), new DateTimeZone('America/Mexico_City'));
    $dom = (clone $dic31)->modify('-' . ((int) $dic31->format('N') % 7) . ' days');   // último domingo del año
    $dias = (int) semana_lunes1($anio)->diff($dom)->format('%a');
    return intdiv($dias + 1, 7);
}

/** Año y semana de una fecha: array('anio' => 2027, 'semana' => 1). */
function semana_de($fecha = 'now')
{
    $mx = new DateTimeZone('America/Mexico_City');
    $d = ($fecha instanceof DateTime) ? clone $fecha : new DateTime($fecha, $mx);
    $d->setTime(0, 0);
    $lunes = (clone $d)->modify('-' . ((int) $d->format('N') - 1) . ' days');
    $domingo = (clone $lunes)->modify('+6 days');
    $anio = (int) $domingo->format('Y');          // si la semana cruza de año, es del año nuevo
    $dias = (int) semana_lunes1($anio)->diff($lunes)->format('%a');
    return array('anio' => $anio, 'semana' => intdiv($dias, 7) + 1);
}
