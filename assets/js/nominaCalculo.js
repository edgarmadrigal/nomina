/**
 * Nómina > Cálculo de nómina (controllers/NominaCalculo.php). Solo administrador.
 * Compara contra una nómina ya hecha en Microsip: solo ISR/IMSS (comparar) o todos los conceptos (conceptos).
 * Guardar nómina: la guarda en el sistema (guardar); se cierra, y se imprime el listado con los recibos (imprimir).
 */
var NomCalc = {
    filas: [],
    esc: function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); },
    m: function (n) { return Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },

    fnEmpresas: function () {
        $.post('NominaCalculo/empresas', {}, null, 'json').done(function (lista) {
            var h = '<option value="">Selecciona</option>';
            $.each(lista || [], function (i, e) { h += '<option value="' + Number(e.id) + '">' + NomCalc.esc(e.nombre) + '</option>'; });
            $('#nkEmpresa').html(h);
            try { var g = localStorage.getItem('nkEmpresa'); if (g && $('#nkEmpresa option[value="' + g + '"]').length) { $('#nkEmpresa').val(g); NomCalc.fnNominas(); } } catch (e) {}
        });
    },

    fnNominas: function () {
        $('#nkNomina').html('<option value="">Cargando…</option>');
        if (!$('#nkEmpresa').val()) { $('#nkNomina').html(''); return; }
        $.post('NominaCalculo/nominas', { empresa: $('#nkEmpresa').val() }, null, 'json').done(function (r) {
            if (!r || !Number(r.exito)) { $('#nkNomina').html('<option value="">' + NomCalc.esc((r && r.mensaje) || 'Error') + '</option>'); return; }
            var h = '';
            $.each(r.nominas, function (i, n) {
                h += '<option value="' + Number(n.ID) + '">' + NomCalc.esc(n.FI + ' a ' + n.FF + ' · pago ' + n.FP + ' · ' + n.EMPLEADOS + ' emp.' + (Number(n.U) ? ' · última del mes' : '')) + '</option>';
            });
            $('#nkNomina').html(h || '<option value="">Sin nóminas</option>');
        });
        NomCalc.fnGuardadas();
    },

    fnGuardadas: function () {
        if (!$('#nkEmpresa').val()) { $('#nkCardGuardadas').hide(); return; }
        $.post('NominaCalculo/guardadas', { empresa: $('#nkEmpresa').val() }, null, 'json').done(function (r) {
            var h = '';
            $.each((r && r.nominas) || [], function (i, n) {
                var c = n.estatus === 'C', dif = Math.abs(Number(n.totalNeto) - Number(n.netoMicrosip)) >= 0.005;
                h += '<tr><td>' + NomCalc.esc(n.fi + ' a ' + n.ff) + (n.tipo !== 'N' ? ' <small class="text-muted">(especial)</small>' : '') + '</td><td>' + NomCalc.esc(n.fp) + '</td>'
                   + '<td>' + (n.fuente === 'sistema' ? 'Sistema' : 'Microsip') + '</td><td class="text-right">' + Number(n.empleados) + '</td>'
                   + '<td class="text-right ' + (Number(n.identicos) === Number(n.empleados) ? 'nk-ok' : 'nk-dif') + '">' + Number(n.identicos) + '</td>'
                   + '<td class="text-right"><b>' + NomCalc.m(n.totalNeto) + '</b></td><td class="text-right ' + (dif ? 'nk-dif' : 'nk-ok') + '">' + NomCalc.m(n.netoMicrosip) + '</td>'
                   + '<td>' + (c ? '<span class="badge badge-success">Cerrada</span> <small class="text-muted">' + NomCalc.esc(n.fechaCierre) + '</small>' : '<span class="badge badge-warning">Abierta</span>') + '</td>'
                   + '<td><small>' + NomCalc.esc((n.usuario || '') + ' ' + n.fecha) + '</small></td>'
                   + '<td class="text-nowrap"><a class="btn btn-outline-secondary btn-sm py-0" target="_blank" href="NominaCalculo/imprimir/' + Number(n.id) + '"><i class="fa fa-print"></i> Listado y recibos</a>'
                   + (c ? '' : ' <button type="button" class="btn btn-outline-success btn-sm py-0 nk-cerrar" data-id="' + Number(n.id) + '" data-p="' + NomCalc.esc(n.fi + ' a ' + n.ff) + '"><i class="fa fa-lock"></i> Cerrar</button>') + '</td></tr>';
            });
            $('#nkGuardadas tbody').html(h);
            $('#nkCardGuardadas').toggle(!!h);
        });
    },

    fnGuardar: function () {
        if (!$('#nkEmpresa').val() || !$('#nkNomina').val()) { swal('Aviso', 'Elige empresa y nómina.', 'warning'); return; }
        var fuente = $('#nkFuente').val(), txt = $('#nkNomina option:selected').text();
        swal({ title: '¿Guardar la nómina?', text: txt + '\nEntradas: ' + (fuente === 'sistema' ? 'las del sistema' : 'las que usó Microsip')
               + '.\nSi ya estaba guardada y sigue abierta se reemplaza.', icon: 'info', buttons: ['Cancelar', 'Guardar'] }).then(function (si) {
            if (!si) return;
            var b = $('#nkGuardar').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Guardando…');
            $.post('NominaCalculo/guardar', { empresa: $('#nkEmpresa').val(), nomina: $('#nkNomina').val(), fuente: fuente }, null, 'json').done(function (r) {
                if (!r || !Number(r.exito)) { swal('No se pudo', (r && r.mensaje) || 'Error', 'error'); return; }
                swal('Nómina guardada', (r.reemplazo ? 'Se reemplazó la que estaba guardada. ' : '') + r.empleados + ' empleados, ' + r.renglones + ' renglones.\n'
                     + 'Neto $' + NomCalc.m(r.neto) + ' (Microsip $' + NomCalc.m(r.netoMicrosip) + '). Iguales a Microsip: ' + r.identicos + ' de ' + r.empleados + '.', 'success');
                NomCalc.fnGuardadas();
            }).fail(function (x) { swal('No se pudo', 'Error ' + x.status, 'error'); })
              .always(function () { b.prop('disabled', false).html('<i class="fa fa-save"></i> Guardar nómina'); });
        });
    },

    fnCerrar: function () {
        var id = $(this).data('id'), p = $(this).data('p');
        swal({ title: '¿Cerrar la nómina?', text: 'Nómina del ' + p + '. Ya cerrada no se puede volver a calcular ni guardar.', icon: 'warning', buttons: ['Cancelar', 'Cerrar nómina'], dangerMode: true }).then(function (si) {
            if (!si) return;
            $.post('NominaCalculo/cerrar', { id: id }, null, 'json').done(function (r) {
                if (!r || !Number(r.exito)) { swal('No se pudo', (r && r.mensaje) || 'Error', 'error'); return; }
                NomCalc.fnGuardadas();
            }).fail(function (x) { swal('No se pudo', 'Error ' + x.status, 'error'); });
        });
    },

    fnComparar: function () {
        if (!$('#nkEmpresa').val() || !$('#nkNomina').val()) { swal('Aviso', 'Elige empresa y nómina.', 'warning'); return; }
        var b = $('#nkComparar').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Calculando…');
        $.post('NominaCalculo/comparar', { empresa: $('#nkEmpresa').val(), nomina: $('#nkNomina').val() }, null, 'json').done(function (r) {
            if (!r || !Number(r.exito)) { swal('No se pudo', (r && r.mensaje) || 'Error', 'error'); return; }
            NomCalc.filas = r.filas;
            NomCalc.fnResumen(r.resumen);
            NomCalc.fnPintar();
            $('#nkCardCompleto, #nkCardEntradas, #nkCardProy').hide(); $('#nkCardIsr').show();
        }).fail(function (x) { swal('No se pudo', 'Error ' + x.status, 'error'); })
          .always(function () { b.prop('disabled', false).html('<i class="fa fa-balance-scale"></i> Calcular y comparar'); });
    },

    completo: null,

    /** Avisos del cálculo (p. ej. Microsip de la empresa con UMA o salario mínimo atrasados). */
    fnAvisos: function (avisos) {
        if (!avisos || !avisos.length) return '';
        return '<div class="col-12"><div class="alert alert-warning py-2 mb-2"><i class="fa fa-exclamation-triangle"></i> '
             + $.map(avisos, function (a) { return NomCalc.esc(a); }).join('<br>') + '</div></div>';
    },

    fnCompleto: function () {
        if (!$('#nkEmpresa').val() || !$('#nkNomina').val()) { swal('Aviso', 'Elige empresa y nómina.', 'warning'); return; }
        var b = $('#nkCompleto').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Calculando…');
        $.post('NominaCalculo/conceptos', { empresa: $('#nkEmpresa').val(), nomina: $('#nkNomina').val(), fuente: $('#nkFuente').val() }, null, 'json').done(function (r) {
            if (!r || !Number(r.exito)) { swal('No se pudo', (r && r.mensaje) || 'Error', 'error'); return; }
            NomCalc.completo = r;
            var s = r.resumen, n = 0, bien = 0;
            $.each(r.conceptos, function (i, c) { n += c.n; bien += c.ok; });
            var pct = function (a, b) { return b ? Math.round(a * 1000 / b) / 10 : 0; };
            var tarjeta = function (titulo, valor, sub, color) {
                return '<div class="col-md-4"><div class="card"><div class="card-body py-2"><div class="text-muted" style="font-size:12px;">' + titulo
                     + '</div><h4 class="mb-0" style="color:' + color + '">' + valor + '</h4><small class="text-muted">' + sub + '</small></div></div></div>';
            };
            $('#nkResumen').html(
                tarjeta('Empleados idénticos a Microsip', s.ok + ' de ' + s.empleados + ' (' + pct(s.ok, s.empleados) + '%)', 'Todos sus conceptos, ISR, IMSS y neto al centavo', s.ok === s.empleados ? '#2e7d32' : '#e65100') +
                tarjeta('Renglones iguales', bien + ' de ' + n + ' (' + pct(bien, n) + '%)', 'Nómina del ' + s.periodo + ' · pago ' + s.pago, bien === n ? '#2e7d32' : '#e65100') +
                (s.fuente === 'sistema'
                    ? tarjeta('Entradas iguales a Microsip', s.entradasOk + ' de ' + s.empleados + ' (' + pct(s.entradasOk, s.empleados) + '%)', 'TXT del sistema, semana ' + s.semanaTxt + (s.sinTxt ? ' · ' + s.sinTxt + ' sin renglón' : ''), s.entradasOk === s.empleados ? '#2e7d32' : '#e65100')
                    : tarjeta('Tarifas usadas', s.anioTarifa, s.nominasDelMes + ' nómina(s) en el mes para el ajuste del ISR', '#555')) + NomCalc.fnAvisos(s.avisos)
            ).show();
            NomCalc.fnPintarCompleto();
            $('#nkCardIsr, #nkCardProy').hide(); $('#nkCardCompleto').show(); $('#nkCardEntradas').toggle(s.fuente === 'sistema');
        }).fail(function (x) { swal('No se pudo', 'Error ' + x.status, 'error'); })
          .always(function () { b.prop('disabled', false).html('<i class="fa fa-list-alt"></i> Cálculo completo'); });
    },

    fnProyectada: function () {
        if (!$('#nkEmpresa').val()) { swal('Aviso', 'Elige la empresa.', 'warning'); return; }
        var b = $('#nkProyectada').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Calculando…');
        $.post('NominaCalculo/proyectada', { empresa: $('#nkEmpresa').val() }, null, 'json').done(function (r) {
            if (!r || !Number(r.exito)) { swal('No se pudo', (r && r.mensaje) || 'Error', 'error'); return; }
            var s = r.resumen, py = s.proyectada, tp = 0, tr = 0, tn = 0;
            $.each(r.filas, function (i, f) { tp += f.percep; tr += f.reten; tn += f.neto; });
            var tarjeta = function (titulo, valor, sub, color) {
                return '<div class="col-md-4"><div class="card"><div class="card-body py-2"><div class="text-muted" style="font-size:12px;">' + titulo
                     + '</div><h4 class="mb-0" style="color:' + color + '">' + valor + '</h4><small class="text-muted">' + sub + '</small></div></div></div>';
            };
            $('#nkResumen').html(
                tarjeta('Nómina proyectada', py.fi + ' a ' + py.ff, 'Pago ' + py.fp + (Number(py.ultimaDelMes) ? ' · última del mes' : '') + ' · semana anterior: Microsip al ' + py.plantilla, '#1976d2') +
                tarjeta('Neto a pagar', '$' + NomCalc.m(tn), r.filas.length + ' empleados · percepciones $' + NomCalc.m(tp) + ' · retenciones $' + NomCalc.m(tr), '#2e7d32') +
                tarjeta('Sin renglón en el TXT', py.sinTxt.length, py.sinTxt.length ? 'Se calculan con la semana completa: ' + NomCalc.esc(py.sinTxt.slice(0, 12).join(', ')) + (py.sinTxt.length > 12 ? '…' : '') : 'Todos tienen sus entradas del sistema', py.sinTxt.length ? '#e65100' : '#2e7d32')
                + NomCalc.fnAvisos(s.avisos)
            ).show();
            var h = '';
            $.each(r.conceptos, function (i, c) { h += '<tr><td>' + NomCalc.esc(c.clave) + '</td><td>' + NomCalc.esc(c.nombre) + '</td><td class="text-right">' + NomCalc.m(c.importe) + '</td></tr>'; });
            $('#nkProyConceptos tbody').html(h);
            h = '';
            $.each(r.filas, function (i, f) {
                var det = $.map(f.conceptos, function (c) { return (c.nat === 'P' ? '' : '−') + NomCalc.esc(c.clave + ' ' + c.nombre) + ' ' + NomCalc.m(c.importe); }).join(' · ');
                h += '<tr class="nk-proy" style="cursor:pointer;"><td>' + NomCalc.esc(f.numero) + '</td><td class="nk-nombre" title="' + NomCalc.esc(f.nombre) + '">' + NomCalc.esc(f.nombre) + '</td>'
                   + '<td class="text-right">' + NomCalc.m(f.sd) + '</td><td class="text-right">' + f.diasTrab + '</td><td class="text-right">' + (f.diasVac || '') + '</td><td class="text-right">' + (f.faltas || '') + '</td>'
                   + '<td class="text-right">' + (f.horasExt || '') + '</td><td class="text-right">' + NomCalc.m(f.percep) + '</td><td class="text-right">' + NomCalc.m(f.reten) + '</td><td class="text-right"><b>' + NomCalc.m(f.neto) + '</b></td></tr>'
                   + '<tr style="display:none;"><td></td><td colspan="9" class="text-muted" style="white-space:normal;">' + det + '</td></tr>';
            });
            $('#nkProyEmp tbody').html(h);
            $('#nkCardIsr, #nkCardCompleto, #nkCardEntradas').hide(); $('#nkCardProy').show();
        }).fail(function (x) { swal('No se pudo', 'Error ' + x.status, 'error'); })
          .always(function () { b.prop('disabled', false).html('<i class="fa fa-forward"></i> Nómina proyectada'); });
    },

    fnPintarCompleto: function () {
        var r = NomCalc.completo; if (!r) return;
        var solo = $('#nkSoloDif').is(':checked'), h = '';
        var orig = { calculado: 'Sistema', capturado: 'Capturado', microsip: 'De Microsip', 'exencion-microsip': 'Exento de Microsip' };
        $.each(r.conceptos, function (i, c) {
            var d = Math.round((c.sis - c.ms) * 100) / 100, mal = c.ok < c.n;
            if (solo && !mal) return;
            var o = $.map(String(c.origen).split(', '), function (x) { return orig[x] || x; }).join(', ');
            h += '<tr><td>' + NomCalc.esc(String(c.clave).replace('·ex', ' ·ex').replace('·neto', '')) + '</td><td>' + NomCalc.esc(c.nombre) + '</td><td class="text-muted">' + NomCalc.esc(o) + '</td>'
               + '<td class="text-right ' + (mal ? 'nk-dif' : 'nk-ok') + '">' + c.ok + '/' + c.n + '</td>'
               + '<td class="text-right">' + NomCalc.m(c.sis) + '</td><td class="text-right">' + NomCalc.m(c.ms) + '</td>'
               + '<td class="text-right ' + (Math.abs(d) >= 0.005 ? 'nk-dif' : 'nk-ok') + '">' + (Math.abs(d) >= 0.005 ? NomCalc.m(d) : '✓') + '</td></tr>';
        });
        $('#nkConceptos tbody').html(h || '<tr><td colspan="7" class="text-center nk-ok">Todos los conceptos dan igual que en Microsip.</td></tr>');
        h = '';
        $.each(r.filas, function (i, f) {
            $.each(f.difs, function (j, d) {
                var x = Math.round((d.sis - d.ms) * 100) / 100;
                var ex = d.msEx != null && Math.abs(d.msEx - d.sisEx) >= 0.005 ? '<br><small class="text-muted">exento ' + NomCalc.m(d.sisEx) + ' vs ' + NomCalc.m(d.msEx) + '</small>' : '';
                h += '<tr><td>' + (j ? '' : NomCalc.esc(f.numero)) + '</td><td class="nk-nombre" title="' + NomCalc.esc(f.nombre) + '">' + (j ? '' : NomCalc.esc(f.nombre)) + '</td>'
                   + '<td>' + NomCalc.esc(d.clave + (d.nombre ? ' ' + d.nombre : '')) + '</td><td class="text-right">' + NomCalc.m(d.sis) + ex + '</td><td class="text-right">' + NomCalc.m(d.ms) + '</td>'
                   + '<td class="text-right ' + (Math.abs(x) >= 0.005 ? 'nk-dif' : '') + '">' + NomCalc.m(x) + '</td></tr>';
            });
        });
        $('#nkEmpDif tbody').html(h || '<tr><td colspan="6" class="text-center nk-ok">Todos los empleados dan igual que en Microsip.</td></tr>');
        if (r.resumen.fuente !== 'sistema') return;
        h = '';
        var val = function (v) { return typeof v === 'number' ? NomCalc.m(v) : NomCalc.esc(v); };
        $.each(r.filas, function (i, f) {
            $.each(f.entradas || [], function (j, e) {
                h += '<tr><td>' + (j ? '' : NomCalc.esc(f.numero)) + '</td><td class="nk-nombre" title="' + NomCalc.esc(f.nombre) + '">' + (j ? '' : NomCalc.esc(f.nombre)) + '</td>'
                   + '<td class="text-muted">' + (j ? '' : NomCalc.esc(f.excepcion)) + '</td><td>' + NomCalc.esc(e.campo) + '</td>'
                   + '<td class="text-right">' + val(e.sis) + '</td><td class="text-right">' + val(e.ms) + '</td>'
                   + '<td class="text-right">' + (j ? '' : NomCalc.m(f.netoSis)) + '</td><td class="text-right">' + (j ? '' : NomCalc.m(f.netoMs)) + '</td></tr>';
            });
        });
        $('#nkEntradas tbody').html(h || '<tr><td colspan="8" class="text-center nk-ok">Las entradas del sistema son las mismas que usó Microsip.</td></tr>');
    },
    fnResumen: function (s) {
        var pct = function (a, b) { return b ? Math.round(a * 1000 / b) / 10 : 0; };
        var tarjeta = function (titulo, valor, sub, color) {
            return '<div class="col-md-3"><div class="card"><div class="card-body py-2"><div class="text-muted" style="font-size:12px;">' + titulo
                 + '</div><h4 class="mb-0" style="color:' + color + '">' + valor + '</h4><small class="text-muted">' + sub + '</small></div></div></div>';
        };
        var ci = s.isrOk === s.empleados ? '#2e7d32' : '#e65100', cm = s.imssOk === s.empleados ? '#2e7d32' : '#e65100';
        $('#nkResumen').html(
            tarjeta('Empleados', s.empleados, 'Nómina al ' + s.periodo + ' · ' + s.nominasDelMes + ' nómina(s) en el mes', '#1976d2') +
            tarjeta('ISR igual a Microsip', s.isrOk + ' de ' + s.empleados + ' (' + pct(s.isrOk, s.empleados) + '%)', 'Sistema $' + NomCalc.m(s.isrSis) + ' · Microsip $' + NomCalc.m(s.isrMs), ci) +
            tarjeta('IMSS igual a Microsip', s.imssOk + ' de ' + s.empleados + ' (' + pct(s.imssOk, s.empleados) + '%)', 'Sistema $' + NomCalc.m(s.imssSis) + ' · Microsip $' + NomCalc.m(s.imssMs), cm) +
            tarjeta('Tarifas usadas', s.anioTarifa, 'Comparación al centavo', '#555') + NomCalc.fnAvisos(s.avisos)
        ).show();
    },

    fnPintar: function () {
        var solo = $('#nkSoloDif').is(':checked'), h = '';
        var dif = function (v) { return '<td class="text-right ' + (Math.abs(v) >= 0.005 ? 'nk-dif' : 'nk-ok') + '">' + (Math.abs(v) >= 0.005 ? NomCalc.m(v) : '✓') + '</td>'; };
        $.each(NomCalc.filas, function (i, f) {
            if (solo && Math.abs(f.isrDif) < 0.005 && Math.abs(f.imssDif) < 0.005) return;
            h += '<tr><td>' + NomCalc.esc(f.numero) + '</td><td class="nk-nombre" title="' + NomCalc.esc(f.nombre) + '">' + NomCalc.esc(f.nombre)
               + (f.salarioMinimo ? ' <span class="badge badge-light" title="Salario mínimo: el patrón paga su cuota del IMSS">SM</span>' : '') + '</td>'
               + '<td class="text-right">' + NomCalc.m(f.sbc) + '</td><td class="text-right">' + NomCalc.m(f.diasCot) + '</td><td class="text-right">' + NomCalc.m(f.gravable)
               + (f.irregular ? '<br><small class="text-muted">irreg. ' + NomCalc.m(f.irregular) + '</small>' : '') + '</td>'
               + '<td class="text-right">' + NomCalc.m(f.acumGravable) + '</td><td class="text-right">' + f.acumDias + '</td>'
               + '<td class="text-right">' + NomCalc.m(f.isrTarifa) + '</td><td class="text-right">' + NomCalc.m(f.subsidio) + '</td><td class="text-right">' + NomCalc.m(f.retenidoPrevio) + '</td>'
               + '<td class="text-right"><b>' + NomCalc.m(f.isrSistema) + '</b></td><td class="text-right">' + NomCalc.m(f.isrMicrosip) + '</td>' + dif(f.isrDif)
               + '<td class="text-right"><b>' + NomCalc.m(f.imssSistema) + '</b></td><td class="text-right">' + NomCalc.m(f.imssMicrosip) + '</td>' + dif(f.imssDif)
               + '<td class="text-right text-muted">' + NomCalc.m(f.imssPatron) + '</td></tr>';
        });
        $('#nkTabla tbody').html(h || '<tr><td colspan="17" class="text-center nk-ok">Todos los empleados dan igual que en Microsip.</td></tr>');
    }
};

$(function () {
    NomCalc.fnEmpresas();
    $('#nkEmpresa').on('change', function () { try { localStorage.setItem('nkEmpresa', $(this).val()); } catch (e) {} NomCalc.fnNominas(); });
    $('#nkComparar').on('click', NomCalc.fnComparar);
    $('#nkCompleto').on('click', NomCalc.fnCompleto);
    $('#nkProyectada').on('click', NomCalc.fnProyectada);
    $('#nkProyEmp').on('click', 'tr.nk-proy', function () { $(this).next().toggle(); });
    $('#nkGuardar').on('click', NomCalc.fnGuardar);
    $('#nkGuardadas').on('click', '.nk-cerrar', NomCalc.fnCerrar);
    $('#nkSoloDif').on('change', function () { NomCalc.fnPintar(); NomCalc.fnPintarCompleto(); });
});
