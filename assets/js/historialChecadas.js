/**
 * Reportes > Historial de checadas (controllers/HistorialChecadas.php).
 */
var HistChk = {
    nombres: { A: 'Alta', C: 'Cambio', B: 'Borrada', R: 'Restaurada' },
    esc: function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); },

    fnPlantas: function () {
        $.post('historialChecadas/plantas', { historicas: 1 }, null, 'json').done(function (lista) {
            var h = '<option value="">Selecciona</option>';
            $.each(lista || [], function (i, e) { h += '<option value="' + Number(e.id) + '">' + HistChk.esc(e.nombre) + '</option>'; });
            $('#hcPlanta').html(h);
            try { var g = localStorage.getItem('hcPlanta'); if (g && $('#hcPlanta option[value="' + g + '"]').length) $('#hcPlanta').val(g); } catch (e) {}
        });
    },

    fnConsultar: function () {
        if (!$('#hcPlanta').val()) { swal('Aviso', 'Elige una empresa.', 'warning'); return; }
        var b = $('#hcConsultar').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Consultando…');
        $.post('historialChecadas/consultar', {
            planta: $('#hcPlanta').val(), desde: $('#hcDesde').val(), hasta: $('#hcHasta').val(),
            empleado: $.trim($('#hcEmpleado').val()), accion: $('#hcAccion').val(), porFecha: $('#hcPorFecha').val()
        }, null, 'json').done(function (r) {
            if (!r || !Number(r.exito)) { swal('Aviso', (r && r.mensaje) || 'No se pudo consultar.', 'warning'); return; }
            HistChk.fnPintar(r);
        }).fail(function (x) { swal('No se pudo', 'Error ' + x.status, 'error'); })
          .always(function () { b.prop('disabled', false).html('<i class="fa fa-search"></i> Consultar'); });
    },

    fnPintar: function (r) {
        var s = r.resumen;
        $('#hcResumen').html(
            '<span class="hc-chip hc-A">Altas: ' + s.A + '</span><span class="hc-chip hc-C">Cambios: ' + s.C + '</span>' +
            '<span class="hc-chip hc-B">Borradas: ' + s.B + '</span><span class="hc-chip hc-R">Restauradas: ' + s.R + '</span>' +
            (r.limite ? '<span class="text-warning">Se muestran los primeros 5,000; acorta el rango o filtra por empleado.</span>' : '')
        ).show();
        var h = '';
        $.each(r.filas, function (i, f) {
            var antes = '';
            if (f.accion === 'C') {
                var d = [];
                if (f.antesFechahora && f.antesFechahora !== f.fechahora) d.push('fecha ' + f.antesFechahora);
                if (f.antesUsuarioid && f.antesUsuarioid !== f.usuarioid) d.push('empleado ' + f.antesUsuarioid);
                if (f.antesReloj !== null && f.antesReloj !== f.reloj) d.push('reloj ' + (f.antesReloj || '(vacío)'));
                if (f.antesIdPlanta !== null && String(f.antesIdPlanta) !== String(f.idPlanta)) d.push('empresa ' + f.antesIdPlanta);
                antes = d.join(', ');
            }
            var boton = '';
            if (HC_ADMIN && f.accion === 'B' && Number(f.restaurable)) {
                boton = '<button type="button" class="btn btn-outline-primary btn-sm py-0 hc-restaurar" data-id="' + HistChk.esc(f.id) + '"><i class="fa fa-undo"></i> Restaurar</button>';
            }
            h += '<tr><td>' + HistChk.esc(f.fechahora) + '</td><td>' + HistChk.esc(f.usuarioid) + '</td><td>' + HistChk.esc(f.reloj) + '</td>'
               + '<td class="hc-' + f.accion + '">' + HistChk.nombres[f.accion] + (f.origen ? ' <small class="text-muted">(' + HistChk.esc(f.origen.toLowerCase()) + ')</small>' : '') + '</td>'
               + '<td>' + HistChk.esc(f.cuando) + '</td><td title="' + HistChk.esc((f.programa || '') + (f.equipo ? ' · ' + f.equipo : '')) + '">' + HistChk.esc(f.quien) + '</td>'
               + '<td>' + HistChk.esc(antes) + '</td><td>' + boton + '</td></tr>';
        });
        $('#hcTabla tbody').html(h || '<tr><td colspan="8" class="text-muted text-center">Sin movimientos con esos filtros.</td></tr>');
    },

    fnRestaurar: function (id) {
        swal({ title: '¿Restaurar esta checada?', text: 'Se vuelve a poner tal como estaba. Después procesa la semana.',
               icon: 'warning', buttons: ['Cancelar', 'Sí, restaurar'] }).then(function (ok) {
            if (!ok) return;
            $.post('historialChecadas/restaurar', { id: id }, null, 'json').done(function (r) {
                if (r && Number(r.exito)) { swal('Listo', r.mensaje, 'success'); HistChk.fnConsultar(); }
                else swal('Aviso', (r && r.mensaje) || 'No se pudo restaurar.', 'warning');
            });
        });
    }
};

$(function () {
    var hoy = new Date(), hace = new Date(); hace.setDate(hoy.getDate() - 7);
    var iso = function (d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); };
    $('#hcDesde').val(iso(hace)); $('#hcHasta').val(iso(hoy));
    HistChk.fnPlantas();
    $('#hcPlanta').on('change', function () { try { localStorage.setItem('hcPlanta', $(this).val()); } catch (e) {} });
    $('#hcConsultar').on('click', HistChk.fnConsultar);
    $('#hcTabla').on('click', '.hc-restaurar', function () { HistChk.fnRestaurar($(this).data('id')); });
});
