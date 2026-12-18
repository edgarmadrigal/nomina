/**
 * Nómina > Cálculo de nómina (controllers/NominaCalculo.php). Solo administrador.
 * Etapa 1: compara el ISR/IMSS del motor propio contra una nómina ya hecha en Microsip.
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
    },

    fnComparar: function () {
        if (!$('#nkEmpresa').val() || !$('#nkNomina').val()) { swal('Aviso', 'Elige empresa y nómina.', 'warning'); return; }
        var b = $('#nkComparar').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Calculando…');
        $.post('NominaCalculo/comparar', { empresa: $('#nkEmpresa').val(), nomina: $('#nkNomina').val() }, null, 'json').done(function (r) {
            if (!r || !Number(r.exito)) { swal('No se pudo', (r && r.mensaje) || 'Error', 'error'); return; }
            NomCalc.filas = r.filas;
            NomCalc.fnResumen(r.resumen);
            NomCalc.fnPintar();
        }).fail(function (x) { swal('No se pudo', 'Error ' + x.status, 'error'); })
          .always(function () { b.prop('disabled', false).html('<i class="fa fa-balance-scale"></i> Calcular y comparar'); });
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
            tarjeta('Tarifas usadas', s.anioTarifa, 'Tolerancia de 2 centavos', '#555')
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
    $('#nkSoloDif').on('change', NomCalc.fnPintar);
});
