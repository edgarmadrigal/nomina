// Permisos por usuario dentro de la ventana Agregar/Editar usuario (todo en una sola ventana):
// pantallas del menú (por sección) a la derecha; las plantas que puede ver las maneja UsuPlantas (usuarios.js).
// Se guardan junto con el usuario (usuarios/edit e insert reciben conPermisos=1 y opciones[]).
var Permisos = {
    titulos: { 'General': 'General', 'Catalogos': 'Catálogos', 'Reportes': 'Reportes', 'Importar/Exportar': 'Importar / Exportar', 'Nomina': 'Nómina (sueldos: solo de las plantas que puede ver)' },
    cargado: false,
    turno: 0,

    fnEsc: function (t) {
        return $('<div>').text(t == null ? '' : String(t)).html();
    },

    fnCasilla: function (clase, valor, texto) {
        return '<label class="custom-control custom-checkbox" style="margin:2px 0;">' +
               '<input type="checkbox" class="custom-control-input ' + clase + '" value="' + valor + '">' +
               '<span class="custom-control-label">' + texto + '</span></label>';
    },

    /** Carga las pantallas del menú y las que tiene el usuario (0 = usuario nuevo). Solo el administrador las ve. */
    fnCargar: function (id) {
        var turno = ++Permisos.turno;
        Permisos.cargado = false;
        $('#myModal_agregar .up-permisos').show();
        $('#permisosOpciones').html('<i class="fa fa-spinner fa-spin"></i> Cargando...');
        $('#permisosCopiarDe').html('');
        $.ajax({ url: base_url + 'usuarios/permisos', type: 'post', data: { id: id || 0 }, dataType: 'json' })
            .done(function (resp) {
                if (turno !== Permisos.turno) return;
                if (!resp || !resp.exito) { $('#myModal_agregar .up-permisos').hide(); return; }
                Permisos.fnPintar(resp, id);
                Permisos.cargado = true;
            })
            .fail(function () { if (turno === Permisos.turno) $('#myModal_agregar .up-permisos').hide(); });   // no es administrador
    },

    fnPintar: function (resp, id) {
        var grupos = {}, orden = [];
        $.each(resp.opciones, function (i, o) {
            if (!grupos[o.seccion]) { grupos[o.seccion] = []; orden.push(o.seccion); }
            grupos[o.seccion].push(o);
        });
        var html = '';
        $.each(orden, function (i, sec) {
            var claveSec = 'sec' + i;
            html += '<div class="mb-2" style="border:1px solid rgba(128,128,128,.35); border-radius:4px; padding:6px 10px;">' +
                    '<div style="display:flex; justify-content:space-between; border-bottom:1px solid rgba(128,128,128,.2); margin-bottom:4px;">' +
                    '<b>' + Permisos.fnEsc(Permisos.titulos[sec] || sec) + '</b>' +
                    Permisos.fnCasilla('chkSeccion', claveSec, '<small>Marcar todo</small>') + '</div>' +
                    '<div class="row">';
            $.each(grupos[sec], function (j, o) {
                html += '<div class="col-6">' + Permisos.fnCasilla('chkOpcion ' + claveSec, o.id, Permisos.fnEsc(o.nombre)) + '</div>';
            });
            html += '</div></div>';
        });
        $('#permisosOpciones').html(html);

        var copiar = '<option value="">Copiar pantallas y plantas de otro usuario…</option>';
        $.each(resp.usuarios, function (i, u) {
            if (String(u.id) === String(id)) return;
            copiar += '<option value="' + u.id + '">' + Permisos.fnEsc(u.usuario) + ' (' + Permisos.fnEsc(u.nombre) + ')</option>';
        });
        $('#permisosCopiarDe').html(copiar);
        Permisos.fnMarcar(resp.usuario.opciones);
    },

    fnMarcar: function (opciones) {
        var op = {};
        $.each(opciones || [], function (i, x) { op[x] = true; });
        $('.chkOpcion').each(function () { $(this).prop('checked', !!op[$(this).val()]); });
        Permisos.fnRefrescarSecciones();
    },

    fnRefrescarSecciones: function () {
        $('.chkSeccion').each(function () {
            var $de = $('.chkOpcion.' + $(this).val());
            $(this).prop('checked', $de.length > 0 && $de.filter(':checked').length === $de.length);
        });
    },

    /** Copia de otro usuario sus pantallas y también sus plantas. */
    fnCopiar: function () {
        var de = $('#permisosCopiarDe').val();
        if (!de) return;
        $.ajax({ url: base_url + 'usuarios/permisosDe', type: 'post', data: { id: de }, dataType: 'json' })
            .done(function (resp) {
                if (!resp.exito) { alert(resp.mensaje); return; }
                Permisos.fnMarcar(resp.usuario.opciones);
                var em = {};
                $.each(resp.usuario.empresas || [], function (i, x) { em[String(x)] = true; });
                $('#myModal_agregar .up-items input').each(function () { if (!this.disabled) this.checked = !!em[this.value]; });
                UsuPlantas.fnPonerModo(Object.keys(em).length ? 'elegir' : 'todas');
                UsuPlantas.fnPrincipal();
            })
            .always(function () { $('#permisosCopiarDe').val(''); });
    },

    /** Lo que se manda al guardar el usuario. */
    fnDatos: function () {
        if (!Permisos.cargado) return {};
        return { conPermisos: '1', opciones: $('.chkOpcion:checked').map(function () { return $(this).val(); }).get() };
    }
};

// "Permisos" del menú Acciones: abre la misma ventana del usuario
function permisos(id) {
    editar(id);
    $('#myModal_agregar').modal('show');
}

$(document).ready(function () {
    $(document).on('change', '.chkSeccion', function () {
        $('.chkOpcion.' + $(this).val()).prop('checked', $(this).is(':checked'));
    });
    $(document).on('change', '.chkOpcion', Permisos.fnRefrescarSecciones);
    $('#permisosCopiarDe').on('change', Permisos.fnCopiar);
});
