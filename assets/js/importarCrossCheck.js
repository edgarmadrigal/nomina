/* Importar/Exportar > Importar CrossCheck (controllers/importarCrossCheck.php). */
$(function () {
    var cc = { token: null, empleados: {} };
    var esc = function (s) { return $('<div>').text(s == null ? '' : s).html(); };
    var bloquear = function (m) { $.blockUI({ message: '<h3><img src="assets/js/busy.gif" /> ' + m + '</h3>' }); };

    function enSistema(emp, num) {
        num = $.trim(num);
        if (num === '') return '<span class="text-muted">No se importa</span>';
        if (!/^\d{1,10}$/.test(num)) return '<span class="text-danger">Solo dígitos</span>';
        var e = cc.empleados[emp + '|' + num];
        if (!e) return '<span class="text-success">Se da de alta</span>';
        return esc(e.nombre) + (e.estatus !== 'A' ? ' <span class="badge badge-warning">baja</span>' : '');
    }

    function revisarRepetidos() {
        var vistos = {};
        $('#ccTabla .cc-num').each(function () {
            var v = $.trim(this.value), k = $(this).closest('tr').data('emp') + '|' + v;
            $(this).toggleClass('is-invalid', v !== '' && !!vistos[k]);
            if (v !== '') vistos[k] = true;
        });
    }

    $('#ccAnalizar').on('click', function () {
        var f = $('#ccArchivo')[0].files[0];
        if (!f) { alert('Selecciona el archivo de CrossCheck.'); return; }
        var fd = new FormData();
        fd.append('archivo', f);
        bloquear('Leyendo archivo...');
        $.ajax({ url: 'importarCrossCheck/analizar', type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' })
            .done(function (r) {
                if (!r || !r.exito) { alert(r && r.mensaje ? r.mensaje : 'No se pudo leer el archivo.'); return; }
                cc.token = r.token;
                cc.empleados = r.empleados || {};
                $('#ccResumen').html(
                    '<b>' + esc(r.archivo) + '</b>: ' + r.validas + ' checadas válidas' +
                    (r.invalidas ? ', ' + r.invalidas + ' inválidas que no se importan' : '') +
                    ' &middot; del <b>' + esc(r.desde.substr(0, 16)) + '</b> al <b>' + esc(r.hasta.substr(0, 16)) + '</b>' +
                    ' &middot; ' + r.personas.length + ' personas');
                var html = $.map(r.personas, function (p) {
                    return '<tr data-reloj="' + esc(p.numReloj) + '" data-emp="' + esc(p.empresaId) + '">' +
                        '<td>' + esc(p.empresa) + '</td>' +
                        '<td>' + esc(p.numReloj) + '</td>' +
                        '<td>' + esc(p.nombre) + '</td>' +
                        '<td>' + esc(p.departamento) + '</td>' +
                        '<td class="text-right">' + p.checadas + (p.invalidas ? ' <small class="text-muted">(+' + p.invalidas + ' inv.)</small>' : '') + '</td>' +
                        '<td><input type="text" class="form-control form-control-sm cc-num" maxlength="10" inputmode="numeric" value="' + esc(p.empleado_id) + '"></td>' +
                        '<td class="cc-sistema">' + enSistema(p.empresaId, p.empleado_id) + '</td>' +
                        '</tr>';
                }).join('');
                $('#ccTabla tbody').html(html);
                revisarRepetidos();
                $('#ccPrevia').show();
            })
            .fail(function () { alert('No se pudo leer el archivo.'); })
            .always(function () { $.unblockUI(); });
    });

    $(document).on('input', '#ccTabla .cc-num', function () {
        var $tr = $(this).closest('tr');
        $tr.find('.cc-sistema').html(enSistema($tr.data('emp'), this.value));
        revisarRepetidos();
    });

    $('#ccUsarReloj').on('click', function () {
        $('#ccTabla tbody tr').each(function () {
            var $i = $(this).find('.cc-num');
            if ($.trim($i.val()) === '') { $i.val($(this).data('reloj')).trigger('input'); }
        });
    });

    $('#ccCancelar').on('click', function () {
        cc.token = null;
        $('#ccPrevia').hide();
        $('#ccTabla tbody').empty();
        $('#ccArchivo').val('');
    });

    $('#ccImportar').on('click', function () {
        if (!cc.token) return;
        if ($('#ccTabla .cc-num.is-invalid').length) { alert('Hay números de empleado repetidos en la misma empresa.'); return; }
        var datos = { token: cc.token }, n = 0;
        $('#ccTabla tbody tr').each(function () {
            var v = $.trim($(this).find('.cc-num').val());
            if (v !== '') { datos['mapa[' + $(this).data('reloj') + ']'] = v; n++; }
        });
        if (!n) { alert('Captura el número de empleado de al menos una persona.'); return; }
        if (!confirm('¿Importar las checadas de ' + n + ' persona(s)?')) return;
        bloquear('Importando...');
        $.post('importarCrossCheck/importar', datos, null, 'json')
            .done(function (r) {
                alert(r && r.mensaje ? r.mensaje : 'Sin respuesta.');
                if (r && r.exito) $('#ccCancelar').trigger('click');
            })
            .fail(function () { alert('No se pudo importar.'); })
            .always(function () { $.unblockUI(); });
    });
});
