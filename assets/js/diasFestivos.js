Modulo = {
    baseurl: "",
    festivos: [],
    editando: false,

    fnEsc: function (t) {
        return $('<div>').text(t == null ? '' : String(t)).html();
    },

    fnCargarAnios: function () {
        var anioActual = new Date().getFullYear();
        var $select = $('#filtroAnio');
        $select.html('');
        for (var y = anioActual - 2; y <= anioActual + 3; y++) {
            $select.append('<option value="' + y + '">' + y + '</option>');
        }
        $select.val(anioActual);
    },

    fnCargarFestivos: function (anio) {
        $(".loadTable").css("display", "block");
        var varURL = Modulo.baseurl + "controllerDiasFestivos/listar";
        $.ajax({
            url: varURL,
            type: 'post',
            data: { anio: anio, empresa: $('#filtroEmpresa').val() || '' },
            dataType: 'json'
        }).done(function (data) {
            $(".loadTable").css("display", "none");
            Modulo.festivos = data;
            Modulo.fnPintarTabla(data);
        }).fail(function () {
            $(".loadTable").css("display", "none");
            alert('Error al cargar los días festivos');
        });
    },

    fnPintarTabla: function (data) {
        var dias = ['Domingo', 'Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado'];
        var html = '';
        $.each(data, function (i, item) {
            // 'T00:00:00' fuerza a que el navegador interprete la fecha
            // en hora local en vez de UTC -- si no, en algunos husos
            // horarios el día de la semana calculado sale corrido.
            var fechaObj = new Date(item.fecha + 'T00:00:00');
            var diaSemana = dias[fechaObj.getDay()];
            html += '<tr>';
            html += '<td>' + item.fecha + '</td>';
            html += '<td>' + diaSemana + '</td>';
            var esGeneral = item.empresa_id === null || item.empresa_id === '' || item.empresa_id === undefined;
            html += '<td>' + Modulo.fnEsc(item.descripcion) + '</td>';
            html += '<td>' + (esGeneral ? '<b>Todas</b>' : Modulo.fnEsc(item.empresa || ('Empresa ' + item.empresa_id))) + '</td>';
            html += '<td>' + item.anio + '</td>';
            html += '<td>';
            if (!esGeneral || (typeof FESTIVO_ES_ADMIN !== 'undefined' && FESTIVO_ES_ADMIN)) {
                html += '<button class="btn btn-sm btn-warning btnEditar" data-id="' + item.id + '" title="Editar"><i class="fa fa-edit"></i></button> ';
                html += '<button class="btn btn-sm btn-danger btnEliminar" data-id="' + item.id + '" title="Eliminar"><i class="fa fa-trash"></i></button>';
            } else {
                html += '<small class="text-muted" title="Solo el administrador cambia los festivos de todas las empresas">oficial</small>';
            }
            html += '</td>';
            html += '</tr>';
        });
        if (html === '') {
            html = '<tr><td colspan="6" class="text-center">No hay días festivos registrados para este filtro.</td></tr>';
        }
        $('#cuerpoTablaFestivos').html(html);
    },

    fnAbrirModalNuevo: function () {
        $('#festivoId').val('');
        $('#festivoFecha').val('');
        $('#festivoDescripcion').val('');
        Modulo.editando = false;
        $('.chkFestEmp').prop('checked', false);
        var emp = $('#filtroEmpresa').val();
        if (emp) $('#festEmp_' + emp).prop('checked', true);
        $('#festivoEmpresaAyuda').text('Marca la empresa o empresas donde es festivo; las demás no se afectan.');
        $('#modalFestivoTitulo').text('Agregar día festivo');
        $('#modalFestivo').modal('show');
    },

    fnAbrirModalEditar: function (id) {
        var item = null;
        $.each(Modulo.festivos, function (i, f) {
            if (String(f.id) === String(id)) {
                item = f;
                return false;
            }
        });
        if (!item) return;

        $('#festivoId').val(item.id);
        $('#festivoFecha').val(item.fecha);
        $('#festivoDescripcion').val(item.descripcion);
        Modulo.editando = true;
        $('.chkFestEmp').prop('checked', false);
        $('#festEmp_' + (item.empresa_id ? item.empresa_id : 0)).prop('checked', true);
        $('#festivoEmpresaAyuda').text('Al editar, el festivo es de una sola empresa (o de todas).');
        $('#modalFestivoTitulo').text('Editar día festivo');
        $('#modalFestivo').modal('show');
    },

    fnGuardar: function () {
        var id = $('#festivoId').val();
        var fecha = $('#festivoFecha').val();
        var descripcion = $('#festivoDescripcion').val().trim();

        if (!fecha || !descripcion) {
            alert('Favor de capturar fecha y descripción');
            return;
        }

        var esEdicion = !!id;
        var varURL = Modulo.baseurl + 'controllerDiasFestivos/' + (esEdicion ? 'actualizar' : 'guardar');
        var datos = { fecha: fecha, descripcion: descripcion };
        if (esEdicion) datos.id = id;
        if (typeof FESTIVO_POR_EMPRESA !== 'undefined' && FESTIVO_POR_EMPRESA) {
            var marcadas = $('.chkFestEmp:checked').map(function () { return $(this).val(); }).get();
            if (!marcadas.length) {
                alert('Marca la empresa donde es festivo' + (FESTIVO_ES_ADMIN ? ' (o "Todas las empresas")' : '') + '.');
                return;
            }
            var todas = marcadas.indexOf('0') >= 0;
            if (esEdicion) datos.empresa = todas ? 0 : marcadas[0];
            else datos.empresas = todas ? [] : marcadas;
            if (todas && !confirm('Este festivo aplicará a TODAS las empresas. ¿Continuar?')) return;
        }

        $.ajax({
            url: varURL,
            type: 'post',
            data: datos,
            dataType: 'json'
        }).done(function (resp) {
            if (resp.exito) {
                $('#modalFestivo').modal('hide');
                Modulo.fnCargarFestivos($('#filtroAnio').val());
            } else {
                alert(resp.mensaje);
            }
        }).fail(function () {
            alert('Error al guardar el día festivo');
        });
    },

    fnEliminar: function (id) {
        if (!confirm('¿Seguro que quieres eliminar este día festivo?')) return;

        var varURL = Modulo.baseurl + 'controllerDiasFestivos/eliminar';
        $.ajax({
            url: varURL,
            type: 'post',
            data: { id: id },
            dataType: 'json'
        }).done(function (resp) {
            if (resp.exito) {
                Modulo.fnCargarFestivos($('#filtroAnio').val());
            } else {
                alert(resp.mensaje);
            }
        }).fail(function () {
            alert('Error al eliminar el día festivo');
        });
    },

    fnGenerar: function () {
        var anio = $('#filtroAnio').val();
        if (!anio) {
            alert('Selecciona un año primero');
            return;
        }
        if (!confirm('¿Generar los festivos oficiales de ' + anio + '? No se duplican los que ya existan.')) return;

        var varURL = Modulo.baseurl + 'controllerDiasFestivos/generar';
        $.ajax({
            url: varURL,
            type: 'post',
            data: { anio: anio, empresa: $('#filtroEmpresa').val() || '' },
            dataType: 'json'
        }).done(function (resp) {
            alert(resp.mensaje);
            Modulo.fnCargarFestivos(anio);
        }).fail(function () {
            alert('Error al generar los festivos');
        });
    },

    fnInicializar: function () {
        Modulo.fnCargarAnios();
        Modulo.fnCargarFestivos($('#filtroAnio').val());

        $('#filtroAnio').on('change', function () {
            Modulo.fnCargarFestivos($(this).val());
        });

        $('#filtroEmpresa').on('change', function () {
            Modulo.fnCargarFestivos($('#filtroAnio').val());
        });

        // "Todas las empresas" excluye a las demás; al editar solo se marca una
        $(document).on('change', '.chkFestEmp', function () {
            if (!this.checked) return;
            if (this.value === '0' || Modulo.editando) $('.chkFestEmp').not(this).prop('checked', false);
            else $('#festEmp_0').prop('checked', false);
        });

        $('#btnNuevo').on('click', function () {
            Modulo.fnAbrirModalNuevo();
        });

        $('#btnGuardarFestivo').on('click', function () {
            Modulo.fnGuardar();
        });

        $('#btnGenerar').on('click', function () {
            Modulo.fnGenerar();
        });

        $(document).on('click', '.btnEditar', function () {
            Modulo.fnAbrirModalEditar($(this).data('id'));
        });

        $(document).on('click', '.btnEliminar', function () {
            Modulo.fnEliminar($(this).data('id'));
        });
    }
};

$(document).ready(function () {
    Modulo.fnInicializar();
});
