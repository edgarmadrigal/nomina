/* Nómina con el entorno de Microsip (controllers/NominaEntorno.php) */
$(function () {
    var actual = null, filas = [], vista = [], orden = { campo: null, asc: true }, sel = -1;
    var periodo = { desde: '', hasta: '' };
    var ETIQ = {
        tiponom: { N: 'Ordinaria', A: 'Aguinaldo', L: 'Liquidación', R: 'Reparto de utilidades' },
        estemp: { A: 'Activo', B: 'Baja' },
        tipoinc: { I: 'Alta', B: 'Baja', R: 'Reingreso', S: 'Cambio de salario' },
        estpres: { A: 'Activo', C: 'Cancelado', L: 'Liquidado', S: 'Suspendido' },
        estvac: { A: 'Aplicada', P: 'Pendiente' },
        ramo: { E: 'Enfermedad general', M: 'Maternidad', R: 'Riesgo de trabajo' },
        naturaleza: { P: 'Percepción', D: 'Deducción' }
    };

    function esc(t) { return $('<div>').text(t == null ? '' : String(t)).html(); }
    function hoy() { var d = new Date(); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function fecha(v) { if (!v) return ''; var p = String(v).substr(0, 10).split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
    function aviso(t, m, i) { if (window.swal) swal({ title: t, text: m, icon: i || 'info' }); else alert(t + '\n' + m); }
    function bloquear(m) { if ($.blockUI) $.blockUI({ message: '<h5><i class="fa fa-spinner fa-spin"></i> ' + m + '</h5>', baseZ: 3000 }); }
    function desbloquear() { if ($.unblockUI) $.unblockUI(); }

    function formato(v, tipo) {
        if (v == null || v === '') return '';
        switch (tipo) {
            case 'dinero': return Number(v).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            case 'num': return isNaN(v) ? v : String(Number(v));
            case 'fecha': return fecha(v);
            case 'fechahora': return fecha(v) + ' ' + String(v).substr(11, 5);
            case 'sino': return (v === 'S' || v === 1 || v === '1' || v === true) ? 'Sí' : 'No';
            default:
                if (ETIQ[tipo]) return ETIQ[tipo][v] || v;
                return v;
        }
    }
    function esNum(t) { return t === 'dinero' || t === 'num'; }

    /* ---------- carpetas ---------- */
    function abrirGrupo(g) {
        $('.ms-iconos').removeClass('activo');
        $('.ms-iconos[data-grupo="' + g + '"]').addClass('activo');
    }
    function irA(clave) {
        var c = MS_CARPETAS[clave]; if (!c) return;
        actual = clave; orden = { campo: null, asc: true }; sel = -1;
        abrirGrupo(c.grupo);
        $('.ms-icono').removeClass('sel'); $('.ms-icono[data-carpeta="' + clave + '"]').addClass('sel');
        $('#msIcono').attr('class', 'fa ' + c.icono).css('color', c.color);
        $('#msNombre').text(c.titulo);
        $('#msEstatus').toggle(!!c.filtroEstatus);
        $('#msBuscar').val('');
        try { localStorage.setItem('msCarpeta', clave); } catch (e) {}
        cargar();
    }
    function cargar() {
        var c = MS_CARPETAS[actual];
        $('#msPeriodoTxt').text(c.periodo ? 'Del ' + fecha(periodo.desde) + ' al ' + fecha(periodo.hasta) : '');
        $('#msEstado').text('Leyendo ' + c.titulo.toLowerCase() + '…');
        $('#msTabla tbody').html('<tr><td colspan="30" class="ms-vacio"><i class="fa fa-spinner fa-spin"></i> Leyendo de Microsip…</td></tr>');
        $.ajax({ url: 'NominaEntorno/carpeta', type: 'POST', dataType: 'json', timeout: 120000,
            data: { empresa: $('#msEmpresa').val(), carpeta: actual, desde: periodo.desde, hasta: periodo.hasta, estatus: $('#msEstatus').val() } })
            .done(function (r) {
                if (!r.exito) { filas = []; pintar(); $('#msEstado').text(r.mensaje); aviso('No se pudo leer', r.mensaje, 'error'); return; }
                filas = r.filas; pintar();
                if (r.mas) $('#msEstado').append(' — se muestran los primeros ' + r.maximo.toLocaleString() + '; acorta el período');
            })
            .fail(function (x, s) { $('#msEstado').text('No se pudo leer (' + (x.status || s) + ')'); });
    }
    function filtrar() {
        var q = $.trim($('#msBuscar').val()).toLowerCase(), c = MS_CARPETAS[actual];
        vista = !q ? filas.slice() : filas.filter(function (f) {
            for (var k in c.columnas) { var v = formato(f[k], c.columnas[k][1]); if (v && String(v).toLowerCase().indexOf(q) >= 0) return true; }
            return false;
        });
        if (orden.campo) {
            var t = c.columnas[orden.campo][1], k = orden.campo, s = orden.asc ? 1 : -1;
            vista.sort(function (a, b) {
                var x = a[k], y = b[k];
                if (esNum(t)) { x = Number(x) || 0; y = Number(y) || 0; return (x - y) * s; }
                return String(x == null ? '' : x).localeCompare(String(y == null ? '' : y), 'es', { numeric: true }) * s;
            });
        }
    }
    function pintar() {
        var c = MS_CARPETAS[actual];
        filtrar();
        var h = '<tr><th></th>';
        $.each(c.columnas, function (k, col) {
            h += '<th data-campo="' + k + '" style="min-width:' + col[2] + 'px">' + esc(col[0])
                + (orden.campo === k ? ' <i class="fa fa-sort-' + (orden.asc ? 'asc' : 'desc') + '"></i>' : '') + '</th>';
        });
        $('#msTabla thead').html(h + '</tr>');
        if (!vista.length) {
            $('#msTabla tbody').html('<tr><td colspan="30" class="ms-vacio">No hay elementos en esta vista' + (c.periodo ? ' para el período.' : '.') + '</td></tr>');
        } else {
            var b = [];
            for (var i = 0; i < vista.length; i++) {
                var f = vista[i], r = '<tr data-i="' + i + '"><td></td>';
                $.each(c.columnas, function (k, col) { r += '<td' + (esNum(col[1]) ? ' class="n"' : '') + '>' + esc(formato(f[k], col[1])) + '</td>'; });
                b.push(r + '</tr>');
            }
            $('#msTabla tbody').html(b.join(''));
        }
        sel = vista.length ? 0 : -1; marcar();
        var n = vista.length, txt = n.toLocaleString() + ' ' + (n === 1 ? 'elemento' : 'elementos');
        if (vista.length !== filas.length) txt += ' (de ' + filas.length.toLocaleString() + ')';
        $('#msEstado').text(txt);
    }
    function marcar() {
        $('#msTabla tbody tr').removeClass('sel').find('td:first').html('');
        if (sel < 0) return;
        var tr = $('#msTabla tbody tr[data-i="' + sel + '"]').addClass('sel');
        tr.find('td:first').html('&#9654;');
        var c = $('#msTablaC'), top = tr.position() ? tr.position().top : 0;
        if (top < 30) c.scrollTop(c.scrollTop() + top - 30); else if (top > c.height() - 20) c.scrollTop(c.scrollTop() + top - c.height() + 30);
    }

    /* ---------- acciones ---------- */
    function abrir() {
        if (sel < 0) return;
        var c = MS_CARPETAS[actual], f = vista[sel], h = '<table class="w-100">';
        $.each(c.columnas, function (k, col) { h += '<tr><td>' + esc(col[0]) + '</td><td><b>' + esc(formato(f[k], col[1])) + '</b></td></tr>'; });
        $.each(f, function (k, v) { if (!c.columnas[k] && k !== 'ID' && v !== null && v !== '') h += '<tr><td>' + esc(k) + '</td><td>' + esc(v) + '</td></tr>'; });
        $('#msElementoTitulo').text(c.titulo);
        $('#msElemento .modal-body').html(h + '</table>');
        $('#msElemento').modal('show');
    }
    function exportar() {
        var c = MS_CARPETAS[actual], cols = Object.keys(c.columnas);
        var lineas = [cols.map(function (k) { return '"' + c.columnas[k][0] + '"'; }).join(',')];
        vista.forEach(function (f) {
            lineas.push(cols.map(function (k) {
                var t = c.columnas[k][1], v = esNum(t) ? (f[k] == null ? '' : f[k]) : formato(f[k], t);
                return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"';
            }).join(','));
        });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['\ufeff' + lineas.join('\r\n')], { type: 'text/csv;charset=utf-8' }));
        a.download = c.titulo + ' ' + $('#msEmpresa option:selected').text() + '.csv';
        document.body.appendChild(a); a.click(); a.remove();
    }
    function imprimir() {
        var c = MS_CARPETAS[actual];
        var w = window.open('', '_blank');
        w.document.write('<html><head><title>' + esc(c.titulo) + '</title><style>body{font-family:Tahoma,Arial;font-size:11px}table{border-collapse:collapse;width:100%}'
            + 'th,td{border:1px solid #bbb;padding:2px 5px}th{background:#e4e9f2}td.n{text-align:right}</style></head><body>'
            + '<h3>' + esc($('#msEmpresa option:selected').text()) + ' — ' + esc(c.titulo) + '</h3>'
            + (c.periodo ? '<p>Del ' + fecha(periodo.desde) + ' al ' + fecha(periodo.hasta) + '</p>' : '')
            + $('#msTabla').prop('outerHTML').replace(/&#9654;|▶/g, '') + '</body></html>');
        w.document.close(); w.focus(); w.print();
    }
    var acciones = {
        abrir: abrir, exportar: exportar, imprimir: imprimir, refrescar: cargar,
        buscar: function () { $('#msBuscar').focus().select(); },
        periodo: function () { $('#msDesde').val(periodo.desde); $('#msHasta').val(periodo.hasta); $('#msPeriodo').modal('show'); },
        salir: function () { location.href = 'home'; },
        ayuda: function () {
            aviso('Nómina', 'Mismo acomodo que Microsip Nómina: barra vertical (Nóminas, Movimientos, Catálogos), carpetas con su vista, '
                + 'menús de Reportes y Herramientas. Por ahora las carpetas muestran lo que hay en Microsip (solo consulta). '
                + 'Teclas: flechas para moverse, Enter abre, F3 busca, F5 actualiza.', 'info');
        }
    };

    /* ---------- reportes (Datos para la impresión) ---------- */
    var repOpc = {}, REPORTES = { listado: 'Listado de la nómina', tabular: 'Listado de la nómina tabular', moneda: 'Desglose de moneda',
        pagos: 'Relación de pagos de nómina', relaciones: 'Relaciones de la nómina', aguinaldo: 'Determinación de los días de aguinaldo',
        impuestos: 'Impuestos de nómina', subsidio: 'Subsidio para el empleo', auxiliares: 'Auxiliares de los empleados', ahorro: 'Ahorro de los empleados', incidencias: 'Incidencias', ptu: 'PTU del ejercicio', empleados: 'Empleados', cfdicancel: 'CFDI cancelados de pagos de nómina', ptudet: 'Determinación del reparto de utilidades', vacaciones: 'Períodos vacacionales', riesgos: 'Declaración anual de riesgos de trabajo', isranual: 'Impuesto anual de los empleados', periodicos: 'Relaciones de conceptos periódicos', simsueldos: 'Simulación de cambio de sueldos' };
    var POR_EJERCICIO = { ptu: 'R' };   // por año de pago de las nóminas de ese tipo (como Microsip)
    var POR_PERIODO = { impuestos: 1, subsidio: 1, auxiliares: 1, ahorro: 1, incidencias: 1, cfdicancel: 1 };   // por rango de fechas (de pago o de la incidencia), no por una nómina
    var CUALQUIER_ANIO = { incidencias: 1, cfdicancel: 1 };   // período que puede abarcar varios años
    var SIN_NOMINA = { empleados: 1, vacaciones: 1, riesgos: 1, isranual: 1, periodicos: 1, simsueldos: 1 };   // del catálogo de empleados, no de una nómina
    var EXCEL = { tabular: 1, empleados: 1 };   // se descargan como Excel
    var TIPO_REPORTE = { aguinaldo: 'A', ptudet: 'R' };   // reportes que solo aplican a un tipo de nómina (como Microsip)
    var TIPO_NOM = ETIQ.tiponom;
    function llenarValor() {
        var g = $('input[name="grupo"]:checked').val(), o = repOpc[$('#msEmpresa').val()], lista = null;
        if (g === 'empleado') lista = o.empleados;
        else if (g === 'agrupados') lista = o[{ forma: 'formasPago', departamento: 'departamentos', puesto: 'puestos', registro: 'registros' }[$('#msRepAgrupa').val()]];
        if (!lista) { $('#msRepValor').hide().empty(); return; }
        $('#msRepValor').html(lista.map(function (x) { return '<option value="' + esc(x.id) + '">' + esc(x.nombre) + '</option>'; }).join('')).show();
    }
    function abrirReporte(clave) {
        var emp = $('#msEmpresa').val();
        var mostrar = function () {
            var o = repOpc[emp];
            var noms = TIPO_REPORTE[clave] ? o.nominas.filter(function (n) { return n.tipo === TIPO_REPORTE[clave]; }) : o.nominas;
            var eje = !!POR_EJERCICIO[clave];
            if (eje) {   // años con nóminas de ese tipo, del más reciente
                var anios = [];
                o.nominas.forEach(function (n) { var y = String(n.pago).substr(0, 4); if (n.tipo === POR_EJERCICIO[clave] && anios.indexOf(y) < 0) anios.push(y); });
                anios.sort().reverse();
                if (!anios.length) { aviso(REPORTES[clave], 'La empresa no tiene nóminas de ' + (TIPO_NOM[POR_EJERCICIO[clave]] || POR_EJERCICIO[clave]).toLowerCase() + ' calculadas en Microsip.', 'info'); return; }
                $('#msRepEjercicio').html(anios.map(function (y) { return '<option value="' + y + '">' + y + '</option>'; }).join(''));
            }
            var sinNom = !!SIN_NOMINA[clave];
            if (!noms.length && !sinNom) { aviso(REPORTES[clave], TIPO_REPORTE[clave] ? 'La empresa no tiene nóminas de ' + (TIPO_NOM[TIPO_REPORTE[clave]] || TIPO_REPORTE[clave]).toLowerCase() + ' calculadas en Microsip.' : 'La empresa no tiene nóminas calculadas en Microsip.', 'info'); return; }
            $('#msRepTitulo').text(REPORTES[clave] + ' — Datos para la impresión');
            $('#msRepForm [name="empresa"]').val(emp);
            $('#msRepForm [name="reporte"]').val(clave);
            $('#msRepNomina').html(noms.map(function (n) {
                return '<option value="' + n.id + '">' + fecha(n.pago) + '  ' + (TIPO_NOM[n.tipo] || n.tipo) + '  ' + esc(n.frecuencia || '')
                    + (n.del ? '  (del ' + fecha(n.del) + ' al ' + fecha(n.al) + ')' : '') + '  — ' + n.pagos + ' pagos</option>';
            }).join(''));
            // Como Microsip: la nómina seleccionada en la carpeta de aperturas
            if (actual === 'aperturas' && sel >= 0 && vista[sel] && $('#msRepNomina option[value="' + vista[sel].ID + '"]').length) $('#msRepNomina').val(vista[sel].ID);
            var tab = clave === 'tabular', per = !!POR_PERIODO[clave];
            $('#msRepNomFs').toggleClass('ms-oculto', per || eje || sinNom); $('#msRepNomina').prop('disabled', per || eje || sinNom);
            $('#msRepEjeFs').toggleClass('ms-oculto', !eje); $('#msRepEjercicio').prop('disabled', !eje);
            $('#msRepPeriodo').toggleClass('ms-oculto', !per); $('#msRepDel, #msRepAl').prop('disabled', !per);
            $('#msRepPerLeyenda').text(clave === 'incidencias' ? 'Período (fecha de la incidencia)' : clave === 'cfdicancel' ? 'Período (fecha de cancelación)' : 'Período (fecha de pago, del mismo año)');
            if (per && !$('#msRepDel').val()) {   // como Microsip: el mes de la nómina más reciente
                var f0 = String(noms[0].pago).substr(0, 10), y = +f0.substr(0, 4), mo = +f0.substr(5, 2);
                var ult = new Date(y, mo, 0).getDate();
                $('#msRepDel').val(f0.substr(0, 8) + '01'); $('#msRepAl').val(f0.substr(0, 8) + (ult < 10 ? '0' : '') + ult);
            }
            // Cada reporte muestra solo sus opciones (data-rep = reportes que la usan)
            $('#msRepOpciones [data-rep]').each(function () { $(this).toggleClass('ms-oculto', (' ' + $(this).data('rep') + ' ').indexOf(' ' + clave + ' ') < 0); });
            $('#msRepOpciones').toggleClass('ms-oculto', tab);
            $('#msRepOrden option[value="cuenta"]').prop('disabled', clave !== 'pagos').toggle(clave === 'pagos');
            if (clave !== 'pagos' && $('#msRepOrden').val() === 'cuenta') $('#msRepOrden').val('numero');
            $('#msRepPagNueva').text(clave === 'relaciones' || clave === 'periodicos' ? 'Página nueva por concepto' : (clave === 'listado' ? 'Página nueva' : (clave === 'auxiliares' ? 'Página nueva por empleado' : 'Página nueva por grupo')));
            $('#msRepConcepto').html((o.conceptos || []).map(function (c) { return '<option value="' + esc(c.id) + '">' + esc(c.nombre) + '</option>'; }).join(''));
            $('#msRepVer').html(EXCEL[clave] ? '<i class="fa fa-file-excel-o"></i> Generar Excel' : '<i class="fa fa-eye"></i> Vista previa');
            if (clave === 'vacaciones' && !$('#msRepCorte').val()) $('#msRepCorte').val(new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().substr(0, 10));
            llenarValor();
            $('#msReporte').modal('show');
        };
        if (repOpc[emp]) { mostrar(); return; }
        bloquear('Leyendo nóminas de Microsip…');
        $.ajax({ url: 'NominaEntorno/reporteOpciones', type: 'POST', dataType: 'json', data: { empresa: emp }, timeout: 120000 })
            .done(function (r) {
                desbloquear();
                if (!r.exito) { aviso('No se pudo leer', r.mensaje, 'error'); return; }
                repOpc[emp] = r; mostrar();
            })
            .fail(function (x, s) { desbloquear(); aviso('No se pudo leer', 'Error ' + (x.status || s), 'error'); });
    }
    $('input[name="grupo"], #msRepAgrupa').on('change', llenarValor);
    $('#msReporte input[name="unConcepto"]').on('change', function () { $('#msRepConcepto').prop('disabled', !this.checked); });
    $('#msRepAgrupa').on('focus click', function () { $('input[name="grupo"][value="agrupados"]').prop('checked', true); llenarValor(); });
    // Simulación de cambio de sueldos: el valor es %, $ por día o el nuevo salario mínimo
    $('#msSimTipo').on('change', function () { $('#msSimValor').attr('placeholder', { P: '%', I: '$ por día', M: 'Nuevo mínimo $' }[this.value]); });
    $('#msRepForm').on('submit', function () {
        if ($('#msRepForm [name="reporte"]').val() === 'simsueldos') {
            var v = parseFloat($('#msSimValor').val()) || 0, mn = parseFloat($('#msRepForm [name="minimoSim"]').val()) || 0;
            if (v <= 0 && mn <= 0) { aviso('Simulación de cambio de sueldos', $('#msSimTipo').val() === 'M' ? 'Escribe el nuevo salario mínimo diario.' : 'Escribe el aumento (o un salario mínimo a garantizar).', 'info'); return false; }
            if ($('#msSimTipo').val() === 'P' && v > 100) { aviso('Simulación de cambio de sueldos', 'El porcentaje de aumento parece muy alto (' + v + ' %). Revísalo.', 'info'); return false; }
        }
        if (!$('#msRepPeriodo').hasClass('ms-oculto')) {
            var d1 = $('#msRepDel').val(), d2 = $('#msRepAl').val();
            if (!d1 || !d2) { aviso('Período', 'Indica las dos fechas del período.', 'info'); return false; }
            if (!CUALQUIER_ANIO[$('#msRepForm [name="reporte"]').val()] && d1.substr(0, 4) !== d2.substr(0, 4)) { aviso('Período', 'El período debe ser del mismo año.', 'info'); return false; }
        }
        var radio = $('input[name="grupo"]:checked'), g = radio.val(), txt = '';
        if (g === 'agrupados') { radio.val($('#msRepAgrupa').val()); txt = $('#msRepAgrupa option:selected').text().replace(/^Un[a]? /, '') + ': '; }
        if (g !== 'todos') txt += $('#msRepValor option:selected').text();
        $('#msRepForm [name="grupoTexto"]').val(txt);
        setTimeout(function () { radio.val(g); }, 0);   // el envío ya tomó el valor
    });

    /* ---------- eventos ---------- */
    $('#msMenu > div > span').on('click', function (e) {
        var d = $(this).parent(), ab = d.hasClass('abierto');
        $('#msMenu > div').removeClass('abierto'); if (!ab) d.addClass('abierto'); e.stopPropagation();
    });
    $('#msMenu > div > span').on('mouseenter', function () {
        if ($('#msMenu > div.abierto').length) { $('#msMenu > div').removeClass('abierto'); $(this).parent().addClass('abierto'); }
    });
    $(document).on('click', function () { $('#msMenu > div').removeClass('abierto'); });
    $('#msMenu').on('click', 'a', function () {
        var a = $(this);
        if (a.attr('href')) return;
        if (a.data('ir')) irA(a.data('ir'));
        else if (a.data('rep')) abrirReporte(a.data('rep'));
        else if (a.data('acc')) acciones[a.data('acc')]();
        else if (a.data('pend')) aviso(a.data('pend'), 'Esta opción de Microsip todavía se está construyendo en el sistema.', 'info');
        $('#msMenu > div').removeClass('abierto');
    });
    $('.ms-barra button[data-acc]').on('click', function () { acciones[$(this).data('acc')](); });
    $('.ms-grupo').on('click', function () { abrirGrupo($(this).data('grupo')); });
    $('.ms-icono').on('click', function () { irA($(this).data('carpeta')); });
    $('#msTabla').on('click', 'tbody tr[data-i]', function () { sel = +$(this).data('i'); marcar(); });
    $('#msTabla').on('dblclick', 'tbody tr[data-i]', function () { sel = +$(this).data('i'); marcar(); abrir(); });
    $('#msTabla').on('click', 'th[data-campo]', function () {
        var k = $(this).data('campo');
        orden = { campo: k, asc: orden.campo === k ? !orden.asc : true }; pintar();
    });
    $('#msBuscar').on('input', function () { pintar(); });
    $('#msEstatus').on('change', cargar);
    $('#msEmpresa').on('change', function () { try { localStorage.setItem('msEmpresa', $(this).val()); } catch (e) {} cargar(); });
    $('#msPeriodoOk').on('click', function () {
        if (!$('#msDesde').val() || !$('#msHasta').val()) return;
        periodo = { desde: $('#msDesde').val(), hasta: $('#msHasta').val() };
        $('#msPeriodo').modal('hide'); cargar();
    });
    $(document).on('keydown', function (e) {
        if ($('.modal.show').length) return;
        if (e.key === 'F3') { e.preventDefault(); acciones.buscar(); return; }
        if (e.key === 'F5') { e.preventDefault(); cargar(); return; }
        if ($(e.target).is('input, select, textarea')) { if (e.key === 'Enter' || e.key === 'ArrowDown') { $(e.target).blur(); } else return; }
        if (e.key === 'ArrowDown' && sel < vista.length - 1) { sel++; marcar(); e.preventDefault(); }
        else if (e.key === 'ArrowUp' && sel > 0) { sel--; marcar(); e.preventDefault(); }
        else if (e.key === 'Enter') { abrir(); e.preventDefault(); }
    });

    /* ---------- inicio ---------- */
    var d = new Date(); d.setMonth(d.getMonth() - 2); d.setDate(1);
    periodo = { desde: d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-01', hasta: hoy() };
    $('#msFecha').text(new Date().toLocaleDateString('es-MX', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' }));
    try {
        var emp = localStorage.getItem('msEmpresa');
        if (emp && $('#msEmpresa option[value="' + emp + '"]').length) $('#msEmpresa').val(emp);
    } catch (e) {}
    var ini = 'empleados';
    try { if (MS_CARPETAS[localStorage.getItem('msCarpeta')]) ini = localStorage.getItem('msCarpeta'); } catch (e) {}
    irA(ini);
});
