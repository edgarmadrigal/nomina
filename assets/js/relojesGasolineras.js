var RelojesGas = {
    url: 'RelojesGasolineras/',
    relojes: [],

    fnEsc: function (s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    },

    fnHoy: function () {
        var d = new Date();
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    },

    fnListar: function () {
        $.post(RelojesGas.url + 'listar', {}, null, 'json').done(function (data) {
            if (!$.isArray(data)) { $('#tbRelojes').html('<tr><td colspan="8" class="text-danger">' + RelojesGas.fnEsc(data.mensaje || 'No se pudo cargar') + '</td></tr>'); return; }
            RelojesGas.relojes = data;
            RelojesGas.fnPintar();
        }).fail(function () {
            $('#tbRelojes').html('<tr><td colspan="8" class="text-danger">Error al cargar los relojes.</td></tr>');
        });
    },

    fnEstado: function (r) {
        if (r.ultimoError) {
            var corto = /no contesta|conectar|timed out|tiempo/i.test(r.ultimoError)
                ? 'No contesta (la laptop no está en esa gasolinera o está apagada)' : r.ultimoError;
            return '<span class="badge badge-danger" title="' + RelojesGas.fnEsc(r.ultimoError) + '"><i class="fa fa-exclamation-triangle"></i> ' + RelojesGas.fnEsc(corto) + '</span>';
        }
        if (!r.ultimaDescarga) return '<span class="badge badge-secondary">Sin descargas</span>';
        return '<span class="badge badge-success"><i class="fa fa-check"></i> Bajó bien</span>';
    },

    fnPintar: function () {
        var html = '';
        $.each(RelojesGas.relojes, function (i, r) {
            var n = r.ultimasChecadas;
            var bajadas = (n == null || n === '') ? '' :
                (parseInt(n, 10) > 0 ? '<a href="#" class="lnkBajadas" data-id="' + r.id + '">' + n + ' <i class="fa fa-list"></i></a>' : '0');
            html += '<tr>' +
                '<td>' + RelojesGas.fnEsc(r.descripcion) + '</td>' +
                '<td>' + RelojesGas.fnEsc(r.planta) + '</td>' +
                '<td>' + RelojesGas.fnEsc(r.ultimaDescarga || '—') + '</td>' +
                '<td class="celdaEstado" data-id="' + r.id + '">' + RelojesGas.fnEstado(r) + '</td>' +
                '<td>' + RelojesGas.fnEsc(r.ultimaChecada || '') + '</td>' +
                '<td class="text-right">' + (r.checadasHoy || 0) + '</td>' +
                '<td class="text-right">' + bajadas + '</td>' +
                '<td style="white-space:nowrap;">' +
                '<button class="btn btn-sm btn-success btnDescargar" data-id="' + r.id + '" title="Descargar del reloj ahora"><i class="fa fa-download"></i> Descargar reloj</button> ' +
                '<button class="btn btn-sm btn-info btnEmpleados" data-id="' + r.id + '" title="Empleados que checaron por día"><i class="fa fa-users"></i></button>' +
                '</td></tr>';
        });
        $('#tbRelojes').html(html || '<tr><td colspan="8" class="text-center text-muted">No hay relojes de gasolineras.</td></tr>');
    },

    fnDescargar: function (id, $btn) {
        var $botones = $btn ? $btn : $('.btnDescargar, #btnDescargarTodos');
        $botones.prop('disabled', true);
        if (id) $('.celdaEstado[data-id="' + id + '"]').html('<i class="fa fa-spinner fa-spin text-info"></i> Descargando…');
        else $('.celdaEstado').html('<i class="fa fa-spinner fa-spin text-info"></i> Descargando…');
        $.ajax({ url: RelojesGas.url + 'descargar', type: 'POST', data: id ? { id: id } : {}, dataType: 'json', timeout: 0 })
            .done(function (r) {
                var txt = RelojesGas.fnEsc(r.mensaje || '').replace(/\n/g, '<br>');
                swal(r.exito ? 'Descarga terminada' : 'Aviso', $('<div>').html(txt).text(), r.exito ? 'success' : 'warning');
            })
            .fail(function () { swal('Aviso', 'El servidor no respondió; revisa en un momento con Actualizar.', 'warning'); })
            .always(function () { $botones.prop('disabled', false); RelojesGas.fnListar(); });
    },

    fnBajadas: function (id) {
        var r = RelojesGas.fnReloj(id);
        $('#modalDetalleTitulo').text('Checadas de la última descarga — ' + (r ? r.descripcion : ''));
        $('#filtroFecha').hide();
        $('#thDetalle').html('<tr><th>Número</th><th>Nombre</th><th>Empresa</th><th>Fecha y hora</th><th>Resultado</th></tr>');
        $('#tbDetalle').html('<tr><td colspan="5" class="text-muted">Cargando…</td></tr>');
        $('#modalDetalle').modal('show');
        $.post(RelojesGas.url + 'bajadas', { id: id }, null, 'json').done(function (data) {
            var html = '';
            $.each(data || [], function (i, f) {
                html += '<tr><td>' + RelojesGas.fnEsc(f.numero) + '</td><td>' + RelojesGas.fnEsc(f.nombre) + '</td><td>' + RelojesGas.fnEsc(f.planta) +
                        '</td><td>' + RelojesGas.fnEsc(f.fechahora) + '</td><td>' + RelojesGas.fnEsc(f.resultado) + '</td></tr>';
            });
            $('#tbDetalle').html(html || '<tr><td colspan="5" class="text-muted">Sin checadas.</td></tr>');
        });
    },

    fnEmpleados: function (id) {
        var r = RelojesGas.fnReloj(id);
        $('#modalDetalleTitulo').text('Empleados que checaron — ' + (r ? r.descripcion : ''));
        $('#filtroFecha').show();
        $('#fechaEmpleados').val(RelojesGas.fnHoy()).data('id', id);
        $('#thDetalle').html('<tr><th>Número</th><th>Nombre</th><th>Empresa</th><th class="text-right">Checadas</th><th>Primera</th><th>Última</th></tr>');
        $('#modalDetalle').modal('show');
        RelojesGas.fnCargarEmpleados();
    },

    fnCargarEmpleados: function () {
        var id = $('#fechaEmpleados').data('id');
        $('#tbDetalle').html('<tr><td colspan="6" class="text-muted">Cargando…</td></tr>');
        $.post(RelojesGas.url + 'empleados', { id: id, fecha: $('#fechaEmpleados').val() }, null, 'json').done(function (data) {
            var html = '';
            $.each(data || [], function (i, f) {
                html += '<tr><td>' + RelojesGas.fnEsc(f.numero) + '</td><td>' + RelojesGas.fnEsc(f.nombre) + '</td><td>' + RelojesGas.fnEsc(f.planta) +
                        '</td><td class="text-right">' + f.checadas + '</td><td>' + RelojesGas.fnEsc(f.primera) + '</td><td>' + RelojesGas.fnEsc(f.ultima) + '</td></tr>';
            });
            $('#tbDetalle').html(html || '<tr><td colspan="6" class="text-muted">Nadie checó ese día (o todavía no se ha bajado el reloj).</td></tr>');
        });
    },

    fnReloj: function (id) {
        return $.grep(RelojesGas.relojes, function (r) { return String(r.id) === String(id); })[0];
    }
};

$(function () {
    RelojesGas.fnListar();
    $('#btnActualizar').on('click', RelojesGas.fnListar);
    $('#btnDescargarTodos').on('click', function () { RelojesGas.fnDescargar(null, null); });
    $(document).on('click', '.btnDescargar', function () { RelojesGas.fnDescargar($(this).data('id'), $(this)); });
    $(document).on('click', '.btnEmpleados', function () { RelojesGas.fnEmpleados($(this).data('id')); });
    $(document).on('click', '.lnkBajadas', function (e) { e.preventDefault(); RelojesGas.fnBajadas($(this).data('id')); });
    $('#fechaEmpleados').on('change', RelojesGas.fnCargarEmpleados);
});
