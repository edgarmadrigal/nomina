/**
 * Ajustes de la semana (controllers/AjustesSemana.php). Por empleado: horas extra a pagar, faltas
 * justificadas por día, premios / descanso trabajado / prima dominical / festivo (sí, no o lo del
 * sistema) e importes capturados (063...). Cada cambio se guarda al momento.
 */
var AJ = {
    filas: [],
    estado: {},     // [numero] => ajuste actual
    dias: ['L', 'M', 'Mi', 'J', 'V', 'S', 'D'],
    flags: ['premioPuntualidad', 'premioAsistencia', 'descansoTrabajado', 'primaDominical', 'diaFestivo'],
    modalEmp: null,

    esc: function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); },
    money: function (n) { return Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    hhmm: function (h) { var m = Math.round(Number(h || 0) * 60); return Math.floor(m / 60) + ':' + ('0' + (m % 60)).slice(-2); },
    params: function () { return { planta: $('#ajPlanta').val(), anio: $('#ajAnio').val(), semana: $('#ajSemana').val() }; },

    fnPlantas: function () {
        $.post('ajustesSemana/plantas', {}, null, 'json').done(function (lista) {
            var html = '<option value="">Selecciona</option>';
            $.each(lista || [], function (i, e) { html += '<option value="' + Number(e.id) + '">' + AJ.esc(e.nombre) + '</option>'; });
            $('#ajPlanta').html(html);
            try { var g = localStorage.getItem('ajPlanta'); if (g && $('#ajPlanta option[value="' + g + '"]').length) $('#ajPlanta').val(g); } catch (e) {}
        });
    },

    fnConsultar: function () {
        if (!$('#ajPlanta').val()) { swal('Aviso', 'Elige una empresa.', 'warning'); return; }
        try { localStorage.setItem('ajPlanta', $('#ajPlanta').val()); } catch (e) {}
        var btn = $('#ajConsultar').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Consultando…');
        $('#ajAviso').hide();
        $.post('ajustesSemana/datos', AJ.params(), null, 'json').done(function (r) {
            if (!r.exito) { swal('Aviso', r.mensaje, 'warning'); return; }
            AJ.filas = r.filas || [];
            AJ.estado = {};
            $.each(AJ.filas, function (i, f) { AJ.estado[f.numero] = AJ.normal(f.ajuste); });
            var deptos = {};
            $.each(AJ.filas, function (i, f) { if (f.depto) deptos[f.depto] = 1; });
            var sel = $('#ajDepto').val(), html = '<option value="">Todos</option>';
            $.each(Object.keys(deptos).sort(), function (i, d) { html += '<option>' + AJ.esc(d) + '</option>'; });
            $('#ajDepto').html(html).val(deptos[sel] ? sel : '');
            if (r.avisos && r.avisos.length) $('#ajAviso').html('<i class="fa fa-exclamation-triangle"></i> ' + $.map(r.avisos, AJ.esc).join('<br>')).show();
            AJ.fnPintar();
        }).fail(function () {
            swal('No se pudo', 'No se pudieron consultar los datos de la semana.', 'error');
        }).always(function () {
            btn.prop('disabled', false).html('<i class="fa fa-search"></i> Consultar');
        });
    },

    normal: function (a) {
        a = a || {};
        var e = { teHoras: a.teHoras === null || a.teHoras === undefined ? '' : AJ.hhmm(a.teHoras),
                  dias: (a.diasJustificados || '0000000').split(''), nota: a.nota || '', conceptos: [] };
        $.each(AJ.flags, function (i, k) { e[k] = a[k] === null || a[k] === undefined ? '' : String(a[k]); });
        $.each(a.conceptos || {}, function (cl, imp) { e.conceptos.push({ clave: cl, importe: Number(imp) }); });
        return e;
    },

    tieneAjuste: function (e) {
        if (e.teHoras !== '' || e.nota !== '' || e.conceptos.length || e.dias.join('').indexOf('1') >= 0) return true;
        for (var i = 0; i < AJ.flags.length; i++) if (e[AJ.flags[i]] !== '') return true;
        return false;
    },

    // Cómo queda el renglón con el ajuste (lo mismo que hace AjusteSemanaModel al armar el TXT)
    final: function (f, e) {
        var s = f.sis, n = 0, j = 0;
        $.each(s.fechasFalta, function (i, v) { if (v) { n++; if (e.dias[i] === '1') j++; } });
        var r = { faltas: n && j ? Math.round(s.faltas * (n - j) / n * 100) / 100 : s.faltas, te: s.te };
        if (e.teHoras !== '') { var m = /^(\d{1,2}):([0-5]\d)$/.exec(e.teHoras); r.te = m ? Number(m[1]) + Number(m[2]) / 60 : Number(e.teHoras); }
        $.each(AJ.flags, function (i, k) { r[k] = e[k] === '' ? s[k] : Number(e[k]); });
        return r;
    },

    fnPintar: function () {
        var depto = $('#ajDepto').val(), q = $.trim($('#ajBuscar').val()).toLowerCase(), solo = $('#ajSoloAjustados').is(':checked');
        var vis = 0, ajust = 0, html = '';
        $.each(AJ.filas, function (i, f) {
            var e = AJ.estado[f.numero], con = AJ.tieneAjuste(e);
            if (con) ajust++;
            if (depto && f.depto !== depto) return;
            if (q && (f.numero + ' ' + f.nombre).toLowerCase().indexOf(q) < 0) return;
            if (solo && !con) return;
            vis++;
            html += AJ.fila(f, e);
        });
        $('#ajCuerpo').html(html || '<tr><td colspan="14" class="text-center text-muted">Sin empleados con esos filtros.</td></tr>');
        $('#ajResumen').html('<b>' + AJ.filas.length + '</b> empleados en el TXT de la semana · <b>' + ajust + '</b> con ajuste' + (vis !== AJ.filas.length ? ' · mostrando ' + vis : ''));
    },

    fila: function (f, e) {
        var fin = AJ.final(f, e), s = f.sis, con = AJ.tieneAjuste(e);
        var chips = $.map(AJ.dias, function (d, i) {
            if (!s.fechasFalta[i]) return '<span class="aj-dia sin">' + d + '</span>';
            var just = e.dias[i] === '1';
            return '<span class="aj-dia ' + (just ? 'just' : 'falta') + '" data-i="' + i + '" title="' + (just ? 'Falta justificada: clic para quitar la justificación' : 'Falta: clic para justificarla') + '">' + d + '</span>';
        }).join('');
        var falt = fin.faltas !== s.faltas ? '<span class="aj-cambio">' + fin.faltas + '</span> <small class="text-muted">(' + s.faltas + ')</small>' : String(s.faltas);
        var flags = $.map(AJ.flags, function (k) {
            var sis = s[k] ? '✓' : '—';
            return '<td><select class="aj-flag" data-k="' + k + '" title="Sistema: ' + (s[k] ? 'sí' : 'no') + '">' +
                '<option value=""' + (e[k] === '' ? ' selected' : '') + '>' + sis + '</option>' +
                '<option value="1"' + (e[k] === '1' ? ' selected' : '') + '>Sí</option>' +
                '<option value="0"' + (e[k] === '0' ? ' selected' : '') + '>No</option></select></td>';
        }).join('');
        var imp = $.map(e.conceptos, function (c) { return AJ.esc(c.clave) + ': ' + AJ.money(c.importe); }).join(', ');
        return '<tr data-emp="' + AJ.esc(f.numero) + '"' + (con ? ' class="aj-ajustado"' : '') + '>' +
            '<td>' + AJ.esc(f.numero) + '</td><td class="aj-nom" title="' + AJ.esc(f.nombre) + '">' + AJ.esc(f.nombre) + '</td>' +
            '<td>' + AJ.esc(f.depto) + '</td><td class="text-right">' + s.dias + (s.vac ? ' <small class="text-muted">+' + s.vac + ' vac</small>' : '') + '</td>' +
            '<td>' + chips + ' <span class="ml-1">' + falt + '</span></td>' +
            '<td class="text-right">' + AJ.esc(s.teTxt) + '</td>' +
            '<td><input type="text" class="form-control aj-te" placeholder="' + AJ.esc(s.teTxt) + '" value="' + AJ.esc(e.teHoras) + '" title="Horas extra a pagar (h:mm). Vacío = lo del sistema; 0 = quitarlas."></td>' +
            flags +
            '<td><button type="button" class="btn btn-outline-secondary aj-btn aj-imp">' + (imp || '<i class="fa fa-plus"></i>') + (e.nota ? ' <i class="fa fa-sticky-note-o" title="' + AJ.esc(e.nota) + '"></i>' : '') + '</button></td>' +
            '<td>' + (con ? '<button type="button" class="btn btn-link text-danger aj-btn aj-quitar" title="Quitar todos los ajustes del empleado"><i class="fa fa-undo"></i></button>' : '') + '</td></tr>';
    },

    fnGuardar: function (emp) {
        var e = AJ.estado[emp], p = AJ.params();
        p.empleado = emp; p.teHoras = e.teHoras; p.diasJustificados = e.dias.join(''); p.nota = e.nota;
        $.each(AJ.flags, function (i, k) { p[k] = e[k]; });
        p.conceptos = e.conceptos;
        var tr = $('#ajCuerpo tr[data-emp="' + emp + '"]').css('opacity', 0.6);
        return $.post('ajustesSemana/guardar', p, null, 'json').done(function (r) {
            if (!r.exito) { swal('No se guardó', r.mensaje, 'warning'); AJ.fnConsultar(); return; }
            var f = null; $.each(AJ.filas, function (i, x) { if (x.numero === emp) f = x; });
            if (f) tr.replaceWith(AJ.fila(f, e));
            AJ.fnResumen();
        }).fail(function () { swal('No se pudo', 'No se pudo guardar el ajuste.', 'error'); tr.css('opacity', 1); });
    },

    fnResumen: function () {
        var n = 0; $.each(AJ.estado, function (k, e) { if (AJ.tieneAjuste(e)) n++; });
        $('#ajResumen').html($('#ajResumen').html().replace(/<b>\d+<\/b> con ajuste/, '<b>' + n + '</b> con ajuste'));
    },

    fnModal: function (emp) {
        AJ.modalEmp = emp;
        var e = AJ.estado[emp];
        $('#ajModalEmp').text(emp);
        $('#ajConceptos tbody').html('');
        $.each(e.conceptos, function (i, c) { AJ.fnFilaConcepto(c.clave, c.importe); });
        if (!e.conceptos.length) AJ.fnFilaConcepto('', '');
        $('#ajNota').val(e.nota);
        $('#ajModal').modal('show');
    },

    fnFilaConcepto: function (clave, imp) {
        $('#ajConceptos tbody').append('<tr><td><input type="text" class="form-control form-control-sm aj-cl" maxlength="10" style="width:90px" placeholder="063" value="' + AJ.esc(clave) + '"></td>' +
            '<td><input type="number" step="0.01" class="form-control form-control-sm aj-im" style="width:130px" value="' + (imp === '' ? '' : Number(imp)) + '"></td>' +
            '<td><button type="button" class="btn btn-link text-danger btn-sm aj-quitarc"><i class="fa fa-times"></i></button></td></tr>');
    }
};

$(function () {
    AJ.fnPlantas();
    $('#ajConsultar').on('click', AJ.fnConsultar);
    $('#ajDepto, #ajSoloAjustados').on('change', AJ.fnPintar);
    $('#ajBuscar').on('input', function () { clearTimeout(AJ._t); AJ._t = setTimeout(AJ.fnPintar, 250); });

    $('#ajCuerpo').on('click', '.aj-dia.falta, .aj-dia.just', function () {
        var emp = String($(this).closest('tr').attr('data-emp')), i = Number($(this).data('i'));
        var e = AJ.estado[emp]; e.dias[i] = e.dias[i] === '1' ? '0' : '1';
        AJ.fnGuardar(emp);
    });
    $('#ajCuerpo').on('change', '.aj-te', function () {
        var emp = String($(this).closest('tr').attr('data-emp')), v = $.trim($(this).val());
        if (v !== '' && !/^\d{1,2}(:[0-5]\d)?$/.test(v) && !/^\d+(\.\d+)?$/.test(v)) { swal('Aviso', 'Escribe las horas como h:mm (2:30) o en decimal (2.5).', 'warning'); return; }
        if (/^\d{1,2}$/.test(v)) v = v + ':00';
        if (/^\d+\.\d+$/.test(v)) v = AJ.hhmm(Number(v));
        AJ.estado[emp].teHoras = v;
        AJ.fnGuardar(emp);
    });
    $('#ajCuerpo').on('change', '.aj-flag', function () {
        var emp = String($(this).closest('tr').attr('data-emp'));
        AJ.estado[emp][$(this).data('k')] = $(this).val();
        AJ.fnGuardar(emp);
    });
    $('#ajCuerpo').on('click', '.aj-imp', function () { AJ.fnModal(String($(this).closest('tr').attr('data-emp'))); });
    $('#ajCuerpo').on('click', '.aj-quitar', function () {
        var emp = String($(this).closest('tr').attr('data-emp'));
        swal({ title: '¿Quitar los ajustes?', text: 'El empleado ' + emp + ' vuelve a lo que calculó el sistema.',
               icon: 'warning', buttons: ['Cancelar', 'Sí, quitar'], dangerMode: true }).then(function (ok) {
            if (!ok) return;
            AJ.estado[emp] = AJ.normal(null);
            AJ.fnGuardar(emp);
        });
    });
    $('#ajAgregarConcepto').on('click', function () { AJ.fnFilaConcepto('', ''); });
    $('#ajConceptos').on('click', '.aj-quitarc', function () { $(this).closest('tr').remove(); });
    $('#ajModalGuardar').on('click', function () {
        var lista = [], error = false;
        $('#ajConceptos tbody tr').each(function () {
            var cl = $.trim($(this).find('.aj-cl').val()).toUpperCase(), im = $.trim($(this).find('.aj-im').val());
            if (cl === '' && im === '') return;
            if (!/^[A-Z0-9]{1,10}$/.test(cl) || im === '' || isNaN(Number(im))) { error = true; return; }
            lista.push({ clave: cl, importe: Number(im) });
        });
        if (error) { swal('Aviso', 'Cada concepto lleva su clave de Microsip (p. ej. 063) y su importe.', 'warning'); return; }
        var e = AJ.estado[AJ.modalEmp];
        e.conceptos = lista; e.nota = $.trim($('#ajNota').val());
        $('#ajModal').modal('hide');
        AJ.fnGuardar(AJ.modalEmp);
    });
});
