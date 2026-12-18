/**
 * Nómina > Catálogos de nómina (controllers/NominaCatalogos.php). Solo administrador.
 */
var NomCat = {
    datos: null,
    esc: function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); },
    num: function (n, d) { return Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: d, maximumFractionDigits: d }); },
    tipos: { ISR_MENSUAL: 'ISR mensual (art. 96)', SUBSIDIO: 'Subsidio para el empleo (mensual)', CESANTIA: 'Cesantía y vejez patrón (veces UMA)', ISR_ANUAL: 'ISR anual (art. 152)' },

    fnEmpresas: function () {
        $.post('NominaCatalogos/empresas', {}, null, 'json').done(function (lista) {
            var h = '<option value="">Selecciona</option>';
            $.each(lista || [], function (i, e) { h += '<option value="' + Number(e.id) + '">' + NomCat.esc(e.nombre) + '</option>'; });
            $('#ncEmpresa').html(h);
            try { var g = localStorage.getItem('ncEmpresa'); if (g && $('#ncEmpresa option[value="' + g + '"]').length) $('#ncEmpresa').val(g); } catch (e) {}
            NomCat.fnCargar();
        });
    },

    fnCargar: function () {
        $('#ncEstado').text('Cargando…');
        $.post('NominaCatalogos/datos', { empresa: $('#ncEmpresa').val(), anio: $('#ncAnio').val(), todos: $('#ncTodos').is(':checked') ? 1 : 0 }, null, 'json')
            .done(function (d) { NomCat.datos = d; NomCat.fnPintar(); $('#ncEstado').text(''); })
            .fail(function (x) { $('#ncEstado').text('No se pudo cargar (' + x.status + ').'); });
    },

    fnPintar: function () {
        var d = NomCat.datos, h = '';
        var anios = ''; $.each(d.anios, function (i, a) { anios += '<option' + (a == d.anio ? ' selected' : '') + '>' + a + '</option>'; });
        $('#ncAnio').html(anios);

        NomCat.fnPintarEmpleados();
        $('#ncRegPat').html($.map(d.registros, function (r) { return 'Registro patronal <b>' + NomCat.esc(r.registro) + '</b>, prima de riesgo ' + NomCat.num(r.primaRiesgo, 5) + '%'; }).join(' · '));

        h = '';
        $.each(d.conceptos, function (i, c) {
            h += '<tr' + (c.activo == 1 ? '' : ' class="text-muted"') + '><td>' + NomCat.esc(c.clave) + '</td><td>' + NomCat.esc(c.nombre) + '</td><td>'
               + (c.naturaleza === 'P' ? '<span class="text-success">Percepción</span>' : '<span class="text-danger">Retención</span>') + '</td><td>' + NomCat.esc(c.tipoSAT)
               + '</td><td>' + NomCat.esc({ G: 'Gravado', E: 'Exento T.E.', A: 'Exento UMA', T: 'Exento' }[c.exencionISR] || c.exencionISR) + '</td><td class="text-right">'
               + (Number(c.diasExentos) ? NomCat.num(c.diasExentos, 0) : '') + '</td><td class="nc-expr" title="' + NomCat.esc(c.expresion) + '">' + NomCat.esc(c.expresion)
               + '</td><td>' + (c.activo == 1 ? 'Sí' : 'No') + '</td></tr>';
        });
        $('#ncTablaCon tbody').html(h || '<tr><td colspan="8" class="text-muted">Elige una empresa e importa de Microsip.</td></tr>');
        $('#ncNumCon').text(d.conceptos.length || '');

        var porTipo = {};
        $.each(d.tarifas, function (i, t) { (porTipo[t.tipo] = porTipo[t.tipo] || []).push(t); });
        h = '';
        $.each(['ISR_MENSUAL', 'SUBSIDIO', 'CESANTIA', 'ISR_ANUAL'], function (i, tipo) {
            if (!porTipo[tipo]) return;
            var ces = tipo === 'CESANTIA';
            h += '<div class="col-lg-6"><h6 class="mt-2">' + NomCat.tipos[tipo] + ' ' + d.anio + '</h6><table class="table table-sm table-striped nc-tabla"><thead><tr><th class="text-right">'
               + (ces ? 'Desde (veces UMA)' : 'Límite inferior') + '</th>' + (ces ? '' : '<th class="text-right">Cuota fija</th>') + '<th class="text-right">%</th></tr></thead><tbody>';
            $.each(porTipo[tipo], function (j, t) {
                h += '<tr><td class="text-right">' + NomCat.num(t.limiteInferior, 2) + '</td>' + (ces ? '' : '<td class="text-right">' + NomCat.num(t.cuotaFija, 2) + '</td>')
                   + '<td class="text-right">' + NomCat.num(t.porcentaje, 4) + '</td></tr>';
            });
            h += '</tbody></table></div>';
        });
        $('#ncTablasTarifa').html(h || '<div class="col-12 text-muted">No hay tarifas de ese año. Importa de Microsip.</div>');

        h = '';
        $.each(d.parametros, function (i, p) {
            h += '<tr><td>' + NomCat.esc(p.clave) + '</td><td>' + NomCat.esc(p.vigenteDesde) + '</td><td class="text-right">' + NomCat.num(p.valor, 2) + '</td><td>' + NomCat.esc(p.descripcion) + '</td></tr>';
        });
        $('#ncTablaPar tbody').html(h);

        h = '';
        $.each(d.imss, function (i, c) {
            h += '<tr><td>' + NomCat.esc(c.nombre) + '</td><td>' + NomCat.esc({ SBC: 'SBC', EXCEDENTE_3UMA: 'Excedente de 3 UMA', UMA: 'UMA' }[c.base] || c.base) + '</td><td class="text-right">'
               + NomCat.num(c.obrero, 3) + '</td><td class="text-right">' + (c.clave === 'CESANTIA_VEJEZ' ? 'por tabla' : NomCat.num(c.patron, 3)) + '</td><td>' + NomCat.esc(c.vigenteDesde) + '</td></tr>';
        });
        $('#ncTablaIMSS tbody').html(h);
    },

    fnPintarEmpleados: function () {
        var q = $.trim($('#ncBuscar').val()).toLowerCase(), h = '', n = 0;
        $.each(NomCat.datos ? NomCat.datos.empleados : [], function (i, e) {
            if (q && (e.empleado_id + ' ' + e.nombre + ' ' + e.rfc + ' ' + e.curp + ' ' + e.nss).toLowerCase().indexOf(q) < 0) return;
            n++;
            if (n > 1500) return;
            h += '<tr><td>' + NomCat.esc(e.empleado_id) + '</td><td>' + NomCat.esc(e.nombre) + '</td><td>' + NomCat.esc(e.rfc) + '</td><td>' + NomCat.esc(e.curp)
               + '</td><td>' + NomCat.esc(e.nss) + '</td><td>' + NomCat.esc(e.fechaIngreso) + '</td><td class="text-right">' + NomCat.num(e.salarioDiario, 2)
               + '</td><td class="text-right">' + NomCat.num(e.sbc, 2) + '</td><td>' + NomCat.esc(e.registroPatronal) + '</td><td>' + NomCat.esc(e.estatus) + '</td></tr>';
        });
        $('#ncTablaEmp tbody').html(h || '<tr><td colspan="10" class="text-muted">' + ($('#ncEmpresa').val() ? 'Sin empleados. Da Importar de Microsip.' : 'Elige una empresa.') + '</td></tr>');
        $('#ncNumEmp').text(n || '');
    },

    fnImportar: function () {
        if (!$('#ncEmpresa').val()) { swal('Aviso', 'Elige una empresa.', 'warning'); return; }
        var b = $('#ncImportar').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Importando…');
        $.post('NominaCatalogos/importar', { empresa: $('#ncEmpresa').val() }, null, 'json').done(function (r) {
            if (r && Number(r.exito)) {
                swal('Listo', r.mensaje + '\nEmpleados: ' + r.empleados + ', conceptos: ' + r.conceptos + ', registros patronales: ' + r.registros + ', renglones de tarifas: ' + r.tarifas, 'success');
                NomCat.fnCargar();
            } else swal('No se pudo', (r && r.mensaje) || 'Error al importar.', 'error');
        }).fail(function (x) { swal('No se pudo', 'Error ' + x.status, 'error'); })
          .always(function () { b.prop('disabled', false).html('<i class="fa fa-download"></i> Importar de Microsip'); });
    },

    fnGuardarParametro: function () {
        $.post('NominaCatalogos/guardarParametro', { clave: $('#npClave').val(), vigenteDesde: $('#npDesde').val(), valor: $('#npValor').val(), descripcion: $('#npDesc').val() }, null, 'json')
            .done(function (r) {
                if (r && Number(r.exito)) { $('#npClave,#npDesde,#npValor,#npDesc').val(''); NomCat.fnCargar(); }
                else swal('Aviso', (r && r.mensaje) || 'No se guardó.', 'warning');
            });
    }
};

$(function () {
    NomCat.fnEmpresas();
    $('#ncEmpresa').on('change', function () { try { localStorage.setItem('ncEmpresa', $(this).val()); } catch (e) {} NomCat.fnCargar(); });
    $('#ncAnio, #ncTodos').on('change', NomCat.fnCargar);
    $('#ncBuscar').on('input', NomCat.fnPintarEmpleados);
    $('#ncImportar').on('click', NomCat.fnImportar);
    $('#npGuardar').on('click', NomCat.fnGuardarParametro);
});
