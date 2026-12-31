        jQuery.extend(jQuery.validator.messages, {
            required: "Campo obligatorio.",
            remote: "Please fix this field.",
            email: "Please enter a valid email address.",
            url: "Please enter a valid URL.",
            date: "Please enter a valid date.",
            dateISO: "Please enter a valid date (ISO).",
            number: "Please enter a valid number.",
            digits: "Please enter only digits.",
            creditcard: "Please enter a valid credit card number.",
            equalTo: "Please enter the same value again.",
            accept: "Please enter a value with a valid extension.",
            maxlength: jQuery.validator.format("Please enter no more than {0} characters."),
            minlength: jQuery.validator.format("Please enter at least {0} characters."),
            rangelength: jQuery.validator.format("Please enter a value between {0} and {1} characters long."),
            range: jQuery.validator.format("Please enter a value between {0} and {1}."),
            max: jQuery.validator.format("Please enter a value less than or equal to {0}."),
            min: jQuery.validator.format("Please enter a value greater than or equal to {0}.")
        });
        $("#formulario").validate();
     
ModuloChecada = {
    baseurl: "",
    //http://192.168.128.24:8080/nomina/
    validator: false,
    datosTablaChecadas: []
    //Válida campos Obligatorios

	, fnEsHora: function (valor) {
    if (valor === null || valor === undefined) return false;
    return /^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/.test($.trim(valor));
}

	, fnValorCelda: function (source, campoEntrada, campo) {
		var dia = campoEntrada.replace('Entrada', '');
		// Si el día es FALTA se muestra FALTA en todas las columnas del día (como un día sin checadas).
		if (ModuloChecada.fnEsFalta(source, dia)) {
			return '<span class="chk-falta" title="Día laboral sin ninguna checada real">FALTA</span>';
		}
		// Día festivo sin checadas ni incidencia: se marca FESTIVO (no es falta).
		if (ModuloChecada.fnEsFestivoLibre(source, dia)) {
			return '<span class="chk-festivo" title="' + ModuloChecada.fnFestivo(source, dia) + '">FESTIVO</span>';
		}
		var entrada = source[campoEntrada], valor = source[campo];
		var vacio = function (v) { return v == null || $.trim(v) === ''; };
		// Si "Entrada" no es una hora válida es un concepto (VAC/INC/PER/etc.) y se repite en las
		// columnas vacías del día. Las incidencias parciales (solo algunas checadas, como "tran")
		// dejan las checadas reales en las demás columnas y esas se respetan; si les falta una
		// checada esa columna queda vacía (Cubre<Dia> viene del SP; '1111' = todo el día).
		var cubre = source['Cubre' + dia];
		var completa = cubre == null || String(cubre) === '1111';

		// VACACIONES con checadas reales: el día es VAC (día completo) pero el empleado SÍ checó.
		// Se muestra "VAC / hora" en cada columna (las horas reales vienen de dbo.checadas) para
		// que RH lo revise. Las horas van en orden; la 1a a Entrada, 2a a EntradaComedor, etc.
		var concepto = (entrada && !ModuloChecada.fnEsHora(entrada)) ? $.trim(entrada) : '';
		if (concepto && completa && /VAC/i.test(concepto)) {
			var reales = String(source[dia + 'Reales'] || '').split('|').filter(function (h) { return h; });
			if (reales.length) {
				var slot = { 'Entrada': 0, 'EntradaComedor': 1, 'SalidaComedor': 2, 'Salida': 3 }[campo.substring(dia.length)];
				var h = reales[slot];
				// Al hacer clic lleva a la incidencia de ese empleado (empresa + número) para revisarla.
				var url = 'incidencia?empresa=' + encodeURIComponent(source.empresa_id)
				        + '&empleado=' + encodeURIComponent(source.Numero)
				        + '&nombre=' + encodeURIComponent(source.NombreCompleto || '');
				return '<a href="' + url + '" target="_blank" class="chk-vac-chk" '
				     + 'title="Tiene VACACIONES pero SÍ registró checadas. Revisar con RH. Clic para ir a la incidencia.">'
				     + (h ? 'VAC / ' + h : 'VAC') + '</a>';
			}
		}

		if (vacio(valor) && entrada && !ModuloChecada.fnEsHora(entrada)) return completa ? entrada : '';
		return valor;
	}
	/**
	 * Falta: día laboral de su horario (no DESCANSO), que ya pasó, SIN ninguna checada REAL (hora)
	 * y sin una incidencia que cubra TODO el día. Una incidencia PARCIAL (p. ej. "tran", que solo
	 * cubre la entrada) NO evita la falta: si no hay checadas reales, es falta. Una de día completo
	 * (VAC, Cubre='1111') sí justifica y no es falta.
	 */
	/** Descripción del festivo si la fecha de ese día de la fila está en el catálogo; '' si no. */
	, fnFestivo: function (source, dia) {
		if (typeof DIAS_FESTIVOS !== 'object' || !DIAS_FESTIVOS) return '';
		var dias = ['Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado', 'Domingo'];
		var l = String(source.FechaInicio || '').substr(0, 10).split('-');
		if (l.length !== 3) return '';
		var f = new Date(+l[0], +l[1] - 1, +l[2] + dias.indexOf(dia));
		var clave = f.getFullYear() + '-' + ('0' + (f.getMonth() + 1)).slice(-2) + '-' + ('0' + f.getDate()).slice(-2);
		// AJUSTE 2026-12-23: festivo de todas las empresas ('0') o solo de la empresa de la fila
		var d = DIAS_FESTIVOS[clave];
		if (!d) return '';
		if (typeof d === 'string') return d;
		return d['0'] || d[String(source.empresa_id)] || '';
	}
	/** Festivo en que no checó y no tiene incidencia (se muestra FESTIVO en vez de vacío). */
	, fnEsFestivoLibre: function (source, dia) {
		if (!ModuloChecada.fnFestivo(source, dia)) return false;
		var esHora = ModuloChecada.fnEsHora, vacio = function (v) { return v == null || $.trim(v) === ''; };
		var cols = ['Entrada', 'EntradaComedor', 'SalidaComedor', 'Salida'];
		for (var i = 0; i < cols.length; i++) {
			var v = source[dia + cols[i]];
			if (esHora(v) || !vacio(v)) return false;   // checó o trae concepto de incidencia
		}
		var horario = source['idhorario_' + dia.toLowerCase()];
		return !(horario == null || String(horario) === '1');
	}
	, fnEsFalta: function (source, dia) {
		var esHora = ModuloChecada.fnEsHora;
		// ¿Hay al menos una checada real (una hora) ese día?
		if (esHora(source[dia + 'Entrada']) || esHora(source[dia + 'EntradaComedor']) ||
			esHora(source[dia + 'SalidaComedor']) || esHora(source[dia + 'Salida'])) return false;
		// ¿Incidencia que cubre TODO el día? (VAC / permiso de día completo) -> justificado, no es falta
		var entrada = source[dia + 'Entrada'];
		var hayConcepto = entrada != null && $.trim(entrada) !== '' && !esHora(entrada);
		var cubre = source['Cubre' + dia];
		if (hayConcepto && String(cubre) === '1111') return false;
		var horario = source['idhorario_' + dia.toLowerCase()];
		if (horario == null || String(horario) === '1') return false;   // 1 = DESCANSO
		// AJUSTE 2026-11-23: día del catálogo de Días Festivos -> no es falta (igual que el SP).
		// Solo una incidencia de día completo sin goce lo haría falta, y esa ya sale con su concepto.
		if (ModuloChecada.fnFestivo(source, dia)) return false;
		var dias = ['Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado', 'Domingo'];
		var lunes = String(source.FechaInicio || '').substr(0, 10).split('-');
		if (lunes.length !== 3) return true;
		var fecha = new Date(+lunes[0], +lunes[1] - 1, +lunes[2] + dias.indexOf(dia));
		var hoy = new Date(); hoy.setHours(0, 0, 0, 0);
		return fecha < hoy;
	}
	/*
    ,fnDayStatus: function(entrada, entradaComedor, salidaComedor, salida) {
        var e = (entrada || '').trim();
        var ec = (entradaComedor || '').trim();
        var sc = (salidaComedor || '').trim();
        var s = (salida || '').trim();
        if (!e && !ec && !sc && !s) {
            return '<span class="badge badge-danger" style="font-size:90%">FALTA</span>';
        }
        return '<span class="badge badge-success" style="font-size:90%">ASISTE</span>';
    }/*/
    , fnValidarObligatorios: function () {
        var estatusValidacion =
        $("#formSolicitud").valid({
            highlight: function (element) {
                $(element).closest('.control-group').removeClass('valid').addClass('error');
            },
            success: function (element) {
                $(element).closest('.control-group').removeClass('error');
                $(element).remove();
            },
            errorPlacement: function (error, element) {
                element.parent().append(error);
            }
        });
        return estatusValidacion;
    }    
	, fnMostrarUltimoProceso: function (planta, NoSemana, anio) {
    var varURL = ModuloChecada.baseurl + "checadasBiostar/ultimoProceso";
    $.ajax({
        url: varURL,
        data: { planta, NoSemana, anio },
        type: 'post',
    }).done(function (data) {
        var res = JSON.parse(data);
        var info = res[0] || {};
        var $div = $('#infoUltimoProceso');

        if (info.Texto) { $div.html(info.Texto); return; }   // Torreón unificado: resumen de todas las plantas
        if (info.YaProcesado) {
            var fecha = info.FechaUltimoProceso ? info.FechaUltimoProceso : '';
            var texto = 'Última vez procesado por <b>' + info.UsuarioUltimoProceso + '</b> el <b>' + fecha + '</b>';
            if (info.EsReproceso == 1) {
                texto += ' (reproceso)';
            }
            $div.html(texto);
        } else {
            $div.html('Esta semana aún no ha sido procesada.');
        }
    });
}

, fnProcesarSemana: function (planta,departamento,puesto,noempleado,NoSemana,anio,forzar) {
    $.blockUI({ message: '<h1><img src="assets/js/busy.gif" /> Procesando...</h1>' });
    var varURL = ModuloChecada.baseurl + "checadasBiostar/procesar";
    $.ajax({
        url: varURL,
        data: { planta, departamento, puesto, noempleado, NoSemana, anio, forzar: forzar ? 1 : 0 },
        type: 'post',
    }).done(function (data) {
        $.unblockUI();
        var res = JSON.parse(data);
        var info = res[0] || {};

        if (info.Exito) {
            alert(info.Mensaje);
            ModuloChecada.fnObtenerDatos(planta,departamento,puesto,noempleado,NoSemana,anio);
            ModuloChecada.fnMostrarUltimoProceso(planta, NoSemana, anio);
            return;
        }

        if (info.YaProcesado) {
            if (confirm(info.Mensaje)) {
                ModuloChecada.fnProcesarSemana(planta,departamento,puesto,noempleado,NoSemana,anio, true);
            }
            return;
        }
		//alert('Error: ' + info.Mensaje);
    });
}
    , fnDescargarReloj: function () {
        $.blockUI({ message: '<h1><img src="assets/js/busy.gif" /> Descargando checadas del reloj...</h1>' });
        var varURL = ModuloChecada.baseurl + "checadasBiostar/descargarReloj";
        $.ajax({
            url: varURL,
            type: 'post',
        }).done(function (data) {
            $.unblockUI();
            var res = JSON.parse(data);
            alert(res.Mensaje);
            ModuloChecada.fnResumenRelojes();
        }).fail(function () {
            $.unblockUI();
            alert('No se pudo descargar del reloj.');
            ModuloChecada.fnResumenRelojes();
        });
    }
    /**
     * Gasolineras: baja los relojes Anviz de sus empresas (RelojesGasolineras/descargar). Solo contesta
     * el reloj de la gasolinera donde está la laptop; el otro "no contesta" es normal.
     * Si entraron checadas nuevas, ofrece procesar la semana seleccionada.
     */
    , fnDescargarRelojGas: function () {
        $.blockUI({ message: '<h1><img src="assets/js/busy.gif" /> Descargando checadas del reloj...</h1>' });
        $.ajax({
            url: ModuloChecada.baseurl + 'RelojesGasolineras/descargar',
            type: 'post',
            dataType: 'json'
        }).done(function (res) {
            $.unblockUI();
            var bien = [], sinRespuesta = [], nuevas = 0, otros = [];
            $.each(String(res.mensaje || '').split('\n'), function (i, l) {
                var m;
                if ((m = /^(.*?) \([\d.]+\): (\d+) eventos nuevos/.exec(l))) bien.push(m[1] + ': ' + m[2] + ' checada(s) leída(s)');
                else if ((m = /ERROR (.*?) \([\d.]+\):.*no contesta/.exec(l))) sinRespuesta.push(m[1]);
                else if ((m = /Checadas insertadas: (\d+)/.exec(l))) nuevas += parseInt(m[1], 10);
                else if (/ERROR/.test(l)) otros.push(l);
            });
            var txt = '';
            if (bien.length) txt += 'Reloj descargado:\n  ' + bien.join('\n  ') + '\n\nChecadas nuevas en el sistema: ' + nuevas + '\n';
            if (sinRespuesta.length) txt += (txt ? '\n' : '') + 'No contestó (la laptop no está en esa gasolinera o está apagada):\n  ' + sinRespuesta.join('\n  ') + '\n';
            if (otros.length) txt += '\n' + otros.join('\n') + '\n';
            if (!txt) txt = res.mensaje || 'Sin respuesta.';
            if (nuevas > 0) {
                if (confirm(txt + '\n¿Procesar ahora la semana seleccionada para que salgan en el reporte?')) $('#procesarSemana').trigger('click');
            } else {
                alert(txt);
            }
        }).fail(function () {
            $.unblockUI();
            alert('No se pudo descargar del reloj.');
        });
    }
    // ---- Resumen de relojes (última descarga de cada uno) ----
    , relojes: []
    , fnEsc: function (t) {
        return $('<div>').text(t == null ? '' : String(t)).html();
    }
    , fnResumenRelojes: function () {
        if ($('#resumenRelojes').length === 0) return;   // solo usuarios de Torreón
        $.ajax({
            url: ModuloChecada.baseurl + 'controllerRelojes/listar',
            type: 'post',
            dataType: 'json'
        }).done(function (data) {
            ModuloChecada.relojes = data;
            var html = '';
            $.each(data, function (i, r) {
                if (String(r.activo) !== '1') return;
                var hora = r.ultimaDescarga ? r.ultimaDescarga.substring(5, 16) : 'sin descargar';
                var n = r.ultimasChecadas == null ? '' : parseInt(r.ultimasChecadas, 10);
                var etiqueta, fondo;
                if (r.ultimoError) {
                    etiqueta = '<i class="fa fa-times-circle"></i> Error'; fondo = '#dc3545';
                } else {
                    etiqueta = n === '' ? '—' : n; fondo = n > 0 ? '#17a2b8' : '#6c757d';
                }
                html += '<a href="#" class="lnkBajadasReloj" data-id="' + r.id + '" title="Ver las checadas de la última descarga" ' +
                        'style="display:inline-flex; align-items:center; gap:6px; border:1px solid ' + fondo + '; border-radius:4px; padding:2px 4px 2px 8px; font-size:12px; text-decoration:none;">' +
                        '<span>' + ModuloChecada.fnEsc(r.descripcion) + ' <small style="opacity:.75;">' + hora + '</small></span>' +
                        '<span style="background:' + fondo + '; color:#fff !important; font-weight:600; border-radius:3px; padding:1px 7px;">' + etiqueta + ' <i class="fa fa-search"></i></span>' +
                        '</a>';
            });
            $('#resumenRelojes').html(html ? '<span style="font-size:12px; align-self:center;"><b>Última descarga por reloj:</b></span>' + html : '');
        });
    }
    , fnVerBajadasReloj: function (id) {
        var r = $.grep(ModuloChecada.relojes, function (x) { return String(x.id) === String(id); })[0];
        $('#modalBajadasRelojTitulo').text('Última descarga' + (r ? ' — ' + r.descripcion : ''));
        $('#bajadasRelojBuscar').val('');
        $('#resumenBajadasReloj').text('');
        var det = '';
        if (r && r.ultimoError) {
            var partes = /^(.*?)\s*\[Detalle: (.*)\]$/.exec(r.ultimoError);
            det = '<div class="alert alert-danger"><strong><i class="fa fa-times-circle"></i> La última descarga falló.</strong><br>' +
                  ModuloChecada.fnEsc(partes ? partes[1] : r.ultimoError) +
                  (partes ? '<br><small>Detalle técnico: ' + ModuloChecada.fnEsc(partes[2]) + '</small>' : '') + '</div>';
        } else if (r) {
            det = '<div class="alert alert-info"><i class="fa fa-info-circle"></i> Última descarga: <b>' + ModuloChecada.fnEsc(r.ultimaDescarga || '—') + '</b>' +
                  ((r.ultimasChecadas | 0) === 0 ? '. El reloj respondió bien, pero no había checadas nuevas.' : '') + '</div>';
        }
        $('#detalleBajadasReloj').html(det);
        $('#cuerpoBajadasReloj').html('<tr><td colspan="5" class="text-center"><i class="fa fa-spinner fa-spin"></i> Cargando...</td></tr>');
        $('#modalBajadasReloj').modal('show');
        $.ajax({
            url: ModuloChecada.baseurl + 'controllerRelojes/bajadas',
            type: 'post',
            data: { id: id },
            dataType: 'json'
        }).done(function (data) {
            var html = '', nuevas = 0;
            $.each(data, function (i, b) {
                var nueva = b.resultado.indexOf('insertada') === 0;
                if (nueva) nuevas++;
                html += '<tr' + (b.nombre ? '' : ' style="background:#fff3cd;"') + '>';
                html += '<td>' + ModuloChecada.fnEsc(b.fechahora) + '</td>';
                html += '<td>' + ModuloChecada.fnEsc(b.numero) + '</td>';
                html += '<td>' + (b.nombre ? ModuloChecada.fnEsc(b.nombre) : '<span class="text-warning">No existe en empleados</span>') + '</td>';
                html += '<td>' + ModuloChecada.fnEsc(b.planta) + '</td>';
                html += '<td><span class="badge ' + (nueva ? 'badge-success' : 'badge-secondary') + '" style="color:#fff !important;">' + ModuloChecada.fnEsc(b.resultado) + '</span></td>';
                html += '</tr>';
            });
            if (html === '') html = '<tr><td colspan="5" class="text-center">La última descarga no trajo checadas.</td></tr>';
            $('#cuerpoBajadasReloj').html(html);
            $('#resumenBajadasReloj').text(data.length + ' checadas, ' + nuevas + ' pasaron a nómina');
        }).fail(function () {
            $('#cuerpoBajadasReloj').html('<tr><td colspan="5" class="text-center text-danger">Error al cargar</td></tr>');
        });
    }
    , fnActualizarChecadasNomiplus: function (){
        var varURL = ModuloChecada.baseurl + "checadasBiostar/ActualizarChecadasNomiplus";
        /**Ajax */
        $.ajax({
            url: varURL,
            type: 'post',
        }).done(function (data) {            
            alert("Se actualizo con exito");
            $.unblockUI();
            $("#tablaEmp").css("display", "block");
            $(".loadTable").css("display", "none");
        });
    }
    //Obtiene los datos
    /** Incidencia del día de una fila: 'FALTA', el concepto (VAC/INC/PER/...) en mayúsculas, o '' si trabajó/descansó. */
    , fnIncidenciaDia: function (source, dia) {
        if (ModuloChecada.fnEsFalta(source, dia)) return 'FALTA';
        if (ModuloChecada.fnEsFestivoLibre(source, dia)) return 'FESTIVO';
        var e = source[dia + 'Entrada'];
        if (e != null && $.trim(e) !== '' && !ModuloChecada.fnEsHora(e)) return $.trim(e).toUpperCase();
        return '';
    }
    /** Llena el combo de incidencias con las que aparecen en los datos cargados. */
    , fnLlenarFiltroInc: function () {
        var dias = ['Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo'];
        var set = {};
        $.each(ModuloChecada.datosTablaChecadas, function (i, s) {
            $.each(dias, function (j, d) { var v = ModuloChecada.fnIncidenciaDia(s, d); if (v) set[v] = true; });
        });
        var vals = Object.keys(set).sort();
        var actual = $('#cbFiltroInc').val();
        var html = '<option value="">Todas</option>';
        $.each(vals, function (i, v) { html += '<option value="' + v + '"' + (v === actual ? ' selected' : '') + '>' + v + '</option>'; });
        $('#cbFiltroInc').html(html);
        $('#cbFiltroIncidencias').toggle(vals.length > 0);
    }
    , fnObtenerDatos: function (planta,departamento,puesto,noempleado,NoSemana,anio) {
        $("#tablaEmp").css("display", "none");
        $(".loadTable").css("display", "block");
        var varURL = ModuloChecada.baseurl + "checadasBiostar/consulta";
        /**Ajax */
        $.ajax({
            url: varURL,
            data: {
                planta:planta,
                departamento: departamento,
                puesto: puesto,
                noempleado:noempleado,
                NoSemana:NoSemana,
                anio:anio,
            },
            type: 'post',
            //contentType: 'application/json; charset=utf-8',
        }).done(function (data) {
            ModuloChecada.datosTablaChecadas=JSON.parse(data);
            ModuloChecada.fnConstruitTabla();
            ModuloChecada.fnAplicarColumnas();
            ModuloChecada.fnLlenarFiltroInc();

        });
    }
    // Casillas "Mostrar columnas": oculta las checadas de comida (2a y 3a de cada día), departamento y/o
    // puesto. Se recuerda en este navegador. Lo oculto tampoco se exporta (exportOptions ':visible').
    , fnAplicarColumnas: function () {
        if (!$.fn.DataTable.isDataTable('#example')) return;
        var t = $('#example').DataTable();
        var comida = [];
        for (var d = 0; d < 7; d++) comida.push(9 + 4 * d, 10 + 4 * d);
        t.columns(comida).visible($('#cbColComida').is(':checked'), false);
        t.column(2).visible($('#cbColEmpresa').is(':checked'), false);
        t.column(3).visible($('#cbColSemana').is(':checked'), false);
        t.columns([4, 5]).visible($('#cbColFechas').is(':checked'), false);
        t.column(6).visible($('#cbColDepto').is(':checked'), false);
        t.column(7).visible($('#cbColPuesto').is(':checked'), false);
        t.columns.adjust().draw(false);
    }
    // Número de semana de una fecha YYYY-MM-DD con la numeración del sistema (la de los SP y helpers/semana_helper.php):
    // lunes a domingo, semana 1 = la que contiene el 1 de enero; la que cruza de año es la 1 del año nuevo.
    // AJUSTE 2026-12-29: antes era ISO (28-dic-2026 salía 53 y en 2027 todas salían una menos).
    , fnSemanaISO: function (f) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(f || '');
        if (!m) return '';
        var d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
        var lunes = new Date(d); lunes.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7));
        var domingo = new Date(lunes); domingo.setUTCDate(lunes.getUTCDate() + 6);
        var y = domingo.getUTCFullYear();                       // si cruza de año, es del año nuevo
        var ene1 = new Date(Date.UTC(y, 0, 1));
        var lunes1 = new Date(ene1); lunes1.setUTCDate(ene1.getUTCDate() - ((ene1.getUTCDay() + 6) % 7));
        return Math.round((lunes - lunes1) / 86400000 / 7) + 1;
    }
    , fnPrepararColumnas: function () {
        var guardado = {};
        try { guardado = JSON.parse(localStorage.getItem('checadas.columnas.v3') || '{}') || {}; } catch (e) { }
        // por omisión: solo el No. semana; comida, fechas, departamento y puesto quitados; se respeta lo que el usuario dejó
        $.each({ cbColComida: 'comida', cbColDepto: 'depto', cbColPuesto: 'puesto', cbColSemana: 'semana', cbColFechas: 'fechas', cbColEmpresa: 'empresa' }, function (id, clave) {
            if (typeof guardado[clave] === 'boolean') $('#' + id).prop('checked', guardado[clave]);
        });
        $('#cbColComida, #cbColDepto, #cbColPuesto, #cbColSemana, #cbColFechas, #cbColEmpresa').on('change', function () {
            try {
                localStorage.setItem('checadas.columnas.v3', JSON.stringify({
                    comida: $('#cbColComida').is(':checked'), depto: $('#cbColDepto').is(':checked'), puesto: $('#cbColPuesto').is(':checked'),
                    semana: $('#cbColSemana').is(':checked'), fechas: $('#cbColFechas').is(':checked'), empresa: $('#cbColEmpresa').is(':checked') }));
            } catch (e) { }
            ModuloChecada.fnAplicarColumnas();
        });
    }
    /** Letras de la lista de asistencia de gasolineras (los mismos colores del Excel). A no se pinta. */
    , codigosGas: {
        'A':  { texto: 'Asistencia', fondo: '', letra: '' },
        'R':  { texto: 'Retardo', fondo: '#FFFF00', letra: '#000' },
        'D':  { texto: 'Descanso', fondo: '#00B0F0', letra: '#000' },
        'DT': { texto: 'Descanso trabajado', fondo: '#DDEBF7', letra: '#000' },
        'DX': { texto: 'Doble turno', fondo: '#F8A5A5', letra: '#000' },
        'F':  { texto: 'Falta', fondo: '#FF8A80', letra: '#000' },
        'V':  { texto: 'Vacaciones', fondo: '#D9B3E6', letra: '#000' },
        'IN': { texto: 'Incapacidad', fondo: '#FFC000', letra: '#000' },
        '*':  { texto: 'Trabajó en la otra gasolinera', fondo: '#FFE0A3', letra: '#000' },
        'NI': { texto: 'Nuevo ingreso', fondo: '#FF33CC', letra: '#000' },
        '.':  { texto: 'Aún no ingresaba', fondo: '#FCE4D6', letra: '#000' },
        'FE': { texto: 'Festivo', fondo: '#C6EFCE', letra: '#000' }
    }
    /** Leyenda de colores arriba de la tabla, solo si hay empleados de gasolineras en la consulta. */
    , fnLeyendaGas: function () {
        var hay = $.grep(ModuloChecada.datosTablaChecadas || [], function (r) { return r && r.CodigoLunes !== undefined; }).length > 0;
        var $l = $('#cbLeyendaGas');
        if (!hay) { $l.remove(); return; }
        if ($l.length) return;
        var html = '<div id="cbLeyendaGas"><b>Colores:</b>';
        $.each(ModuloChecada.codigosGas, function (cod, info) {
            if (!info.fondo) return;
            html += '<span class="cb-ley"><span class="cb-ley-c" style="background:' + info.fondo + ';">' + cod + '</span>' + info.texto + '</span>';
        });
        $('#example').closest('.cb-scroll').prevAll('.cb-scroll-aviso').first().before(html + '</div>');
        if (!$('#cbLeyendaGas').length) $('#example').closest('.cb-scroll').before(html + '</div>');
    }
    /**
     * Barra de scroll también ARRIBA de la tabla (sincronizada con la de abajo) y un aviso de que
     * hay que moverla para ver de lunes a domingo. Solo se muestran si la tabla no cabe a lo ancho.
     */
    , fnScrollDoble: function () {
        var $abajo = $('#example').closest('.cb-scroll');
        if (!$abajo.length) return;
        var $arriba = $abajo.prev('.cb-scroll-top');
        if (!$arriba.length) {
            $abajo.before(
                '<div class="cb-scroll-aviso"><i class="fa fa-arrows-h"></i> La semana no cabe completa: ' +
                'mueve la barra azul (arriba o abajo) hacia la derecha para ver de <b>lunes a domingo</b>. ' +
                '<span class="cb-scroll-tip">También con <b>Shift + rueda del ratón</b>.</span></div>' +
                '<div class="cb-scroll-top"><div></div></div>');
            $arriba = $abajo.prev('.cb-scroll-top');
            // Solo se copia si es distinto: así una barra no rebota a la otra
            $arriba.on('scroll', function () {
                if ($abajo.scrollLeft() !== $arriba.scrollLeft()) $abajo.scrollLeft($arriba.scrollLeft());
            });
            $abajo.on('scroll', function () {
                if ($arriba.scrollLeft() !== $abajo.scrollLeft()) $arriba.scrollLeft($abajo.scrollLeft());
            });
            $(window).on('resize', function () { ModuloChecada.fnScrollDoble(); });
        }
        var ancho = $('#example')[0].scrollWidth, visible = $abajo[0].clientWidth;
        $arriba.children('div').width(ancho);
        var sobra = ancho > visible + 2;
        $arriba.toggle(sobra);
        $abajo.prevAll('.cb-scroll-aviso').first().toggle(sobra);
        $arriba.scrollLeft($abajo.scrollLeft());
    }

    //Construye la tabla
    , fnConstruitTabla: function () {
        
        table=$('#example').DataTable({
                data: ModuloChecada.datosTablaChecadas,               
                "bDestroy": true,
                "scrollX": false,//"100%",
                "draw": true,
                "order": [[ 5, "asc" ]],
                "iDisplayLength": 10
                // En celular y laptop las horas se ven sin segundos (07:59) para que quepa más; Copy/Excel/CSV no cambian
                // Gasolineras: cada día se pinta del color de su letra (A, D, F, V...), como su lista de asistencia
                , "createdRow": function (row, data, dataIndex, cells) {
                    if (!data || data.CodigoLunes === undefined || !cells) return;
                    $.each(['Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado', 'Domingo'], function (i, dia) {
                        var info = ModuloChecada.codigosGas[data['Codigo' + dia]];
                        if (!info || !info.fondo) return;
                        for (var c = 8 + i * 4; c < 12 + i * 4; c++) {
                            if (!cells[c]) continue;
                            cells[c].style.setProperty('background-color', info.fondo, 'important');
                            cells[c].style.setProperty('color', info.letra, 'important');
                            cells[c].title = data['Codigo' + dia] + ' = ' + info.texto;
                        }
                    });
                }
                , "drawCallback": function () {
                    setTimeout(ModuloChecada.fnScrollDoble, 0);
                    ModuloChecada.fnLeyendaGas();
                    if (!window.matchMedia || !window.matchMedia('(max-width: 1600px)').matches) return;
                    $('#example tbody td').each(function () {
                        if (this.children.length) return;
                        var t = this.textContent, c = t.replace(/^\s*(\d{2}:\d{2}):\d{2}\s*$/, '$1');
                        if (c !== t) this.textContent = c;
                    });
                }
                , "oLanguage": {
                    "sProcessing": "Procesando...",
                    "sLengthMenu": "_MENU_ Registro por página",
                    "zeroRecords": "No se encontraron resultados",
                    //"sEmptyTable": "No se encontraron resultados",
                    "sInfo": "Listado del _START_ al _END_ de _TOTAL_",
                    "sInfoEmpty": "No se encontraron resultados",
                    "sInfoFiltered": "(filtrado de un total de _MAX_ registros)",
                    "sInfoPostFix": "",
                    "sSearch": "Filtrar:",
                    "sUrl": "",
                    "sInfoThousands": ",",
                    "sLoadingRecords": "Cargando...",
                    "oPaginate": {
                        "sFirst": "Primero",
                        "sLast": "Último",
                        "sNext": "Siguiente",
                        "sPrevious": "Anterior"
                    },
                    "oAria": {
                        "sSortAscending": ": Activar para ordenar la columna de manera ascendente",
                        "sSortDescending": ": Activar para ordenar la columna de manera descendente"
                    }
                }
                ,
                "aoColumns": [
    {
        "aTargets": [0],
        "mData": function (source, type, val) { return source.Numero; },
        "defaultContent": ""
    },  
    {
        "aTargets": [1],
        "mData": function (source, type, val) { return source.NombreCompleto; },
        "defaultContent": ""
    },
    {
        // Empresa (planta) de cada empleado; útil sobre todo en Torreón unificado
        "aTargets": [2],
        "mData": function (source, type, val) { return source.nombreEmpresa; },
        "defaultContent": ""
    },
    {
        "aTargets": [3],
        "mData": function (source, type, val) { return ModuloChecada.fnSemanaISO(source.FechaInicio); },
        "defaultContent": ""
    },
    {
        "aTargets": [4],
        "mData": function (source, type, val) { return source.FechaInicio; },
        "defaultContent": ""
    },
    {
        "aTargets": [5],
        "mData": function (source, type, val) { return source.FechaFin; },
        "defaultContent": ""
    },
    {
        "aTargets": [6],
        "mData": function (source, type, val) { return source.nombreDepartamento; },
        "defaultContent": ""
    },
    {
        "aTargets": [7],
        "mData": function (source, type, val) { return source.nombrePuesto; },
        "defaultContent": ""
    },

    // LUNES
    { "aTargets": [8],  "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'LunesEntrada', 'LunesEntrada'); }, "defaultContent": "" },
    { "aTargets": [9],  "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'LunesEntrada', 'LunesEntradaComedor'); }, "defaultContent": "" },
    { "aTargets": [10],  "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'LunesEntrada', 'LunesSalidaComedor'); }, "defaultContent": "" },
    { "aTargets": [11],  "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'LunesEntrada', 'LunesSalida'); }, "defaultContent": "" },

    // MARTES
    { "aTargets": [12], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'MartesEntrada', 'MartesEntrada'); }, "defaultContent": "" },
    { "aTargets": [13], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'MartesEntrada', 'MartesEntradaComedor'); }, "defaultContent": "" },
    { "aTargets": [14], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'MartesEntrada', 'MartesSalidaComedor'); }, "defaultContent": "" },
    { "aTargets": [15], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'MartesEntrada', 'MartesSalida'); }, "defaultContent": "" },

    // MIERCOLES
    { "aTargets": [16], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'MiercolesEntrada', 'MiercolesEntrada'); }, "defaultContent": "" },
    { "aTargets": [17], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'MiercolesEntrada', 'MiercolesEntradaComedor'); }, "defaultContent": "" },
    { "aTargets": [18], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'MiercolesEntrada', 'MiercolesSalidaComedor'); }, "defaultContent": "" },
    { "aTargets": [19], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'MiercolesEntrada', 'MiercolesSalida'); }, "defaultContent": "" },

    // JUEVES
    { "aTargets": [20], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'JuevesEntrada', 'JuevesEntrada'); }, "defaultContent": "" },
    { "aTargets": [21], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'JuevesEntrada', 'JuevesEntradaComedor'); }, "defaultContent": "" },
    { "aTargets": [22], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'JuevesEntrada', 'JuevesSalidaComedor'); }, "defaultContent": "" },
    { "aTargets": [23], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'JuevesEntrada', 'JuevesSalida'); }, "defaultContent": "" },

    // VIERNES
    { "aTargets": [24], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'ViernesEntrada', 'ViernesEntrada'); }, "defaultContent": "" },
    { "aTargets": [25], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'ViernesEntrada', 'ViernesEntradaComedor'); }, "defaultContent": "" },
    { "aTargets": [26], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'ViernesEntrada', 'ViernesSalidaComedor'); }, "defaultContent": "" },
    { "aTargets": [27], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'ViernesEntrada', 'ViernesSalida'); }, "defaultContent": "" },

    // SABADO
    { "aTargets": [28], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'SabadoEntrada', 'SabadoEntrada'); }, "defaultContent": "" },
    { "aTargets": [29], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'SabadoEntrada', 'SabadoEntradaComedor'); }, "defaultContent": "" },
    { "aTargets": [30], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'SabadoEntrada', 'SabadoSalidaComedor'); }, "defaultContent": "" },
    { "aTargets": [31], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'SabadoEntrada', 'SabadoSalida'); }, "defaultContent": "" },

    // DOMINGO
    { "aTargets": [32], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'DomingoEntrada', 'DomingoEntrada'); }, "defaultContent": "" },
    { "aTargets": [33], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'DomingoEntrada', 'DomingoEntradaComedor'); }, "defaultContent": "" },
    { "aTargets": [34], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'DomingoEntrada', 'DomingoSalidaComedor'); }, "defaultContent": "" },
    { "aTargets": [35], "mData": function (s) { return ModuloChecada.fnValorCelda(s, 'DomingoEntrada', 'DomingoSalida'); }, "defaultContent": "" }
]
                ,"oAria": {
                    "sSortAscending": ": Activar para ordenar la columna de manera ascendente",
                    "sSortDescending": ": Activar para ordenar la columna de manera descendente"
                }
                // La tabla va dentro de .cb-scroll (recuadro con scroll propio); abajo solo el conteo y las páginas
                ,"dom": '<"top"flBip<"clear">>r<"cb-scroll"t><"bottom"ip<"clear">>'
                ,buttons: [
                    $.extend( true, {}, buttonCommon, {
                        extend: 'copyHtml5',
                       exportOptions: {
    columns: ':visible'   // lo que se ocultó con las casillas (comida, departamento, puesto) no se exporta
}
                    } ),
                    $.extend( true, {}, buttonCommon, {
                        extend: 'excelHtml5',
                        exportOptions: {
    columns: ':visible'   // lo que se ocultó con las casillas (comida, departamento, puesto) no se exporta
}
                    } ),
                    $.extend( true, {}, buttonCommon, {
                        extend: 'csvHtml5',
                        exportOptions: {
    columns: ':visible'   // lo que se ocultó con las casillas (comida, departamento, puesto) no se exporta
}
                    } ),
                ]
        });
        
        table.columns().every( function () {
            var that = this;         
            $( 'input', this.header() ).on( 'keyup change', function () {
                if ( that.search() !== this.value ) {
                    that
                        .search( this.value )
                        .draw();
                }
            } );
        } );
        table.columns().every( function () {
            var that = this;
     
            $( 'input', this.footer() ).on( 'keyup change', function () {
                if ( that.search() !== this.value ) {
                    that
                        .search( this.value )
                        .draw();
                }
            } );
        } );
        
        $("#tablaEmp").css("display", "block");
        $(".loadTable").css("display", "none");
    }
    , fnCargarSelect(){
        // Reporte fijo de una empresa (Checadas IBF): solo esa planta, sin poder cambiarla
        if (typeof SOLO_EMPRESA !== 'undefined' && SOLO_EMPRESA) {
            var ops = SOLO_EMPRESA.opciones && SOLO_EMPRESA.opciones.length ? SOLO_EMPRESA.opciones : [SOLO_EMPRESA];
            $('#planta').html(ops.map(function (o, i) {
                return '<option value="' + Number(o.id) + '"' + (i === 0 ? ' selected' : '') + '>' + $('<div>').text(o.nombre).html() + '</option>';
            }).join('')).prop('disabled', ops.length < 2);   // con varias (IBF / IBF LAVANDERIA) se puede elegir
            return;
        }
        var varURL = ModuloChecada.baseurl + "checadasBiostar/consultaPlanta";
        $.ajax({
            url:  varURL,
            data: { unificado: 1, historicas: 1 },   // plantas de Torreón anteriores (solo consulta); agrega "Torreón unificado" si el usuario tiene varias plantas de Torreón
            type: 'post',
            dataType: 'json'
        }).done(function (data) {
            perfiles= JSON.parse(JSON.stringify(data));
            $('#planta').append('<option value="">Selecciona una planta</option>');
            $.each(perfiles, function( index, value ) { 
                $('#planta').append('<option value="'+value.id+'">'+value.nombre+'</option>');
              });
        });
    }
    //Load
    , Init: function () {
        ModuloChecada.fnCargarSelect();
        ModuloChecada.fnPrepararColumnas();
        //ModuloChecada.fnObtenerDatos('2','','','','','');
    }
}
var buttonCommon = {
    exportOptions: {
        format: {
            body: function ( data, row, column, node ) {
                // Copiar / Excel / CSV: sin el HTML de las celdas (la marca roja de falta sale solo "FALTA")
                return typeof data === 'string' && data.indexOf('<') >= 0 ? $.trim($('<div>').html(data).text()) : data;
            }
        }
    }
};  
    var table;
    var id_edit;
    $.extend(jQuery.fn.dataTableExt.oSort, {
        "date-uk-pre": function (a) {
            var x;
            try {
                var dateA = a.replace(/ /g, '').split("/");
                var day = parseInt(dateA[0], 10);
                var month = parseInt(dateA[1], 10);
                var year = parseInt(dateA[2], 10);
                var date = new Date(year, month - 1, day)
                x = date.getTime();
            }
            catch (err) {
                x = new Date().getTime();
            }

            return x;
        },

        "date-uk-asc": function (a, b) {
            return a - b;
        },

        "date-uk-desc": function (a, b) {
            return b - a;
        }
    });
    
    $(document).ready(function () {

        ModuloChecada.fnResumenRelojes();
        $(document).on('click', '.lnkBajadasReloj', function (e) {
            e.preventDefault();
            ModuloChecada.fnVerBajadasReloj($(this).data('id'));
        });
        $(document).on('keyup', '#bajadasRelojBuscar', function () {
            var t = $(this).val().toLowerCase();
            $('#cuerpoBajadasReloj tr').each(function () {
                $(this).toggle($(this).text().toLowerCase().indexOf(t) >= 0);
            });
        });

		$(document).on('click', '#procesarSemana', function (e) {
    var planta=$('#planta').val();
    var departamento=$('#departamento').val();
    var puesto=$('#puesto').val();
    var noempleado=$('#noempleado').val();
    var NoSemana=$('#NoSemana').val();
    var anio=$('#anio').val();
    ModuloChecada.fnProcesarSemana(planta,departamento,puesto,noempleado,NoSemana,anio, false);
});


$(document).on('click', '#buscar', function (e) {
    var planta=$('#planta').val();
    var departamento=$('#departamento').val();
    var puesto=$('#puesto').val();
    var noempleado=$('#noempleado').val();
    var NoSemana=$('#NoSemana').val();
    var anio=$('#anio').val();
    ModuloChecada.fnObtenerDatos(planta,departamento,puesto,noempleado,NoSemana,anio);
    ModuloChecada.fnMostrarUltimoProceso(planta, NoSemana, anio);
});
        table = $('#example').DataTable();
        ModuloChecada.Init();
        $("#example").dataTable().fnDestroy();
        baseurl= "",
        TablaVacia = "No se encontraron resultados";
        checadasTabla=[];
            $('#id').val(0);

            $('#example tfoot th').each( function () {
                var title = $(this).text();
                if(title!="Opciones"){
                    $(this).html( title+'<br><input type="text" placeholder="Buscar '+title+'" />' );
                }else{
                    $(this).html(title);
                }
            });
            $('#example thead th').each( function () {
                var title = $(this).text();
                if(title!="Opciones"){
                    $(this).html( title+'<br><input type="text" placeholder="Buscar '+title+'" />' );
                }else{
                    $(this).html(title);
                }
            });  
/*
            $('#planta').on('change', function() {
                $('#departamento').empty();   
                $('#puesto').empty();
                var planta=parseInt($('#planta').val());                
                var varURL = ModuloChecada.baseurl + "checadasBiostar/consultaDepartamento";
                $.ajax({
                    url:  varURL,
                    data: {
                        planta:planta,
                    },
                    type: 'post',
                    dataType: 'json'
                }).done(function (data) {                
                    perfiles= JSON.parse(JSON.stringify(data));                     
                    $('#departamento').empty();                   
                    $('#puesto').empty();  
                    $('#departamento').append('<option value="">Selecciona un departamento</option>');
                    $.each(perfiles, function( index, value ) { 
                        $('#departamento').append('<option value="'+value.ID+'">'+value.NOMBRE+'</option>');
                    });
                });
            });
            */
    /*
            $('#departamento').on('change', function() {
                var planta=parseInt($('#planta').val());                       
                var varURL = ModuloChecada.baseurl + "checadasBiostar/consultaPuesto";
                $.ajax({
                    url:  varURL,
                    data: {
                        planta:planta
                    },
                    type: 'post',
                    dataType: 'json'
                }).done(function (data) {                
                    perfiles= JSON.parse(JSON.stringify(data));                  
                    $('#puesto').empty();  
                    $('#puesto').append('<option value="">Selecciona una puesto</option>');
                    $.each(perfiles, function( index, value ) { 
                        $('#puesto').append('<option value="'+value.ID+'">'+value.descripcion+'</option>');
                    });
                });                
            });
*/


        $(document).on('click', '#buscar', function (e) {
            var planta=$('#planta').val();
            var departamento=$('#departamento').val();
            var puesto=$('#puesto').val();
            var noempleado=$('#noempleado').val();
            var NoSemana=$('#NoSemana').val();
            var anio=$('#anio').val();
            ModuloChecada.fnObtenerDatos(planta,departamento,puesto,noempleado,NoSemana,anio);
        });


        $(document).on('click', '#descargarReloj', function (e) {
            e.preventDefault();
            ModuloChecada.fnDescargarReloj();
        });
        // Reporte diario de registros (Excel estilo CrossChex) de la semana y planta seleccionadas
        $(document).on('click', '#reporteDiario', function (e) {
            e.preventDefault();
            var NoSemana = $('#NoSemana').val(), anio = $('#anio').val();
            if (!NoSemana || !anio) { alert('Elige la semana y el año.'); return; }
            window.location = ModuloChecada.baseurl + 'checadasBiostar/reporteDiario?' +
                $.param({ NoSemana: NoSemana, anio: anio, planta: $('#planta').val() || '' });
        });
        // Lista de asistencia de gasolineras (Excel con letras de color por día)
        $(document).on('click', '#listaAsistencia', function (e) {
            e.preventDefault();
            var NoSemana = $('#NoSemana').val(), anio = $('#anio').val();
            if (!NoSemana || !anio) { alert('Elige la semana y el año.'); return; }
            window.location = ModuloChecada.baseurl + 'checadasBiostar/listaAsistencia?' +
                $.param({ NoSemana: NoSemana, anio: anio, planta: $('#planta').val() || '' });
        });
        $(document).on('click', '#descargarRelojGas', function (e) {
            e.preventDefault();
            ModuloChecada.fnDescargarRelojGas();
        });

        $(document).on('click', '#actualizarNomi', function (e) {
            $.blockUI({ message: '<h1><img src="assets/js/busy.gif" /> Procesando...</h1>' });
            $("#tablaEmp").css("display", "none");
            $(".loadTable").css("display", "block");
            ModuloChecada.fnActualizarChecadasNomiplus();
        });

        // Filtro por incidencia y día (se aplica sobre las filas ya cargadas)
        if (!ModuloChecada._filtroReg) {
            ModuloChecada._filtroReg = true;
            $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
                if (settings.nTable.id !== 'example') return true;
                var inc = $('#cbFiltroInc').val();
                if (!inc) return true;
                var dia = $('#cbFiltroDia').val();
                var source = settings.aoData[dataIndex]._aData;
                if (!source) return true;
                var dias = dia ? [dia] : ['Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo'];
                for (var i = 0; i < dias.length; i++) {
                    if (ModuloChecada.fnIncidenciaDia(source, dias[i]) === inc) return true;
                }
                return false;
            });
        }
        var fnBotonLimpiar = function () {
            var hayFiltro = !!($('#cbFiltroInc').val() || $('#cbFiltroDia').val());
            $('#cbFiltroLimpiar').toggle(hayFiltro);
        };
        $(document).on('change', '#cbFiltroDia, #cbFiltroInc', function () { fnBotonLimpiar(); if (table) table.draw(); });
        $(document).on('click', '#cbFiltroLimpiar', function () { $('#cbFiltroDia').val(''); $('#cbFiltroInc').val(''); fnBotonLimpiar(); if (table) table.draw(); });


    });
