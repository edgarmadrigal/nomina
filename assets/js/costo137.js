  
Modulo = {
    baseurl: "",
    //http://192.168.128.24:8080/nomina/
    validator: false,
    datosTabla: []    
    //Obtiene los datos
    /*, fnObtenerDatos: function (fechaInicio,fechaFin,em) {
        $("#costo137").css("display", "none");
        $(".loadTable").css("display", "block");
        var varURL = Modulo.baseurl + "controller137/exportar";
        $.ajax({
            url: varURL,
            type: 'post',
            data: {
                fechaInicio: fechaInicio,
                fechaFin:fechaFin,
                empresa_id: parseInt(em),
            },
        }).done(function (data) {
            $("#costo137").css("display", "inline-table");
            $(".loadTable").css("display", "none");
            //Modulo.datosTabla=data;
 
            var a = document.createElement('a'); 
            var file_name = "137_"+$('#planta option:selected').html()+fechaFin;
            a.href = window.location.origin +"/nomina/costo137.txt";
            a.download = file_name;
            a.click();
        });
    }*/
   ,fnObtenerDatos: function (fechaInicio, fechaFin, em) {
    var varURL = Modulo.baseurl + "controller137/exportar";
    var file_name = "137_" + $('#planta option:selected').html() + fechaFin + ".txt";

    // Usamos un form/iframe oculto o window.location para forzar la descarga
    // directamente desde la respuesta del POST, en vez de un <a href> a un
    // archivo estatico que puede pertenecer a otra exportacion concurrente.
    var form = $('<form>', {
        method: 'POST',
        action: varURL
    });
    form.append($('<input>', {type: 'hidden', name: 'fechaInicio', value: fechaInicio}));
    form.append($('<input>', {type: 'hidden', name: 'fechaFin', value: fechaFin}));
    form.append($('<input>', {type: 'hidden', name: 'empresa_id', value: parseInt(em)}));
    $('body').append(form);
    form.submit();
    form.remove();

    $("#costo137").css("display", "inline-table");
    $(".loadTable").css("display", "none");
}
    //Construye la tabla 
    , fnConstruitTabla: function () {
        table=$('#costo137').DataTable({
                data: Modulo.datosTabla,               
                "bDestroy": true,
                "scrollX": false,//"100%",
                "draw": true,
                //"order": [[ 1, "asc" ]],
                "iDisplayLength": 30               
                , "oLanguage": {
                    "sProcessing": "Procesando...",
                    "sLengthMenu": "_MENU_ Registro por página",
                    "zeroRecords": "No se encontraron resultados",
                    "sEmptyTable": " " + TablaVacia,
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
                        "mData": function (source, type, val) {
                            return source.CENTRO_costo137;
                             }
                    },    
                   {
                       "aTargets": [1],
                       "mData": function (source, type, val) {
                           return source.DEPARTAMENTO;
                            }
                   },    
                   {
                       "aTargets": [2],
                       "mData": function (source, type, val) {
                           return source.PLANILLA;
                            }
                   },    
                   {
                       "aTargets": [3],
                       "mData": function (source, type, val) {
                           return source.PERCEP;
                            }
                   },    
                   {
                       "aTargets": [4],
                       "mData": function (source, type, val) {
                           return source.HOREXT;
                            }
                   },        
                   {
                       "aTargets": [5],
                       "mData": function (source, type, val) {
                           return source.GRATIF;
                            }
                   },    
                   {
                       "aTargets": [6],
                       "mData": function (source, type, val) {
                           return source.INCENT;
                            }
                   },   
                   {
                       "aTargets": [7],
                       "mData": function (source, type, val) {
                           return source.PPYADE;
                            }
                   },   
                   {
                       "aTargets": [8],
                       "mData": function (source, type, val) {
                           return source.CROM;
                            }
                   },   
                   {
                       "aTargets": [9],
                       "mData": function (source, type, val) {
                           return source.TOTPER;
                            }
                   },   
                   {
                       "aTargets": [10],
                       "mData": function (source, type, val) {
                           return source.SUBEMP;
                            }
                   },   
                   {
                       "aTargets": [11],
                       "mData": function (source, type, val) {
                           return source.ISPT;
                            }
                   },   
                   {
                       "aTargets": [12],
                       "mData": function (source, type, val) {
                           return source.IMSS;
                            }
                   },   
                   {
                       "aTargets": [13],
                       "mData": function (source, type, val) {
                           return source.CAJAAHO;
                            }
                   },   
                   {
                       "aTargets": [14],
                       "mData": function (source, type, val) {
                           return source.INFONAVIT;
                            }
                   },   
                   {
                       "aTargets": [15],
                       "mData": function (source, type, val) {
                           return source.PREAHO;
                            }
                   },   
                   {
                       "aTargets": [16],
                       "mData": function (source, type, val) {
                           return source.PREEMP;
                            }
                   },   
                   {
                       "aTargets": [17],
                       "mData": function (source, type, val) {
                           return source.INTERGAS;
                            }
                   },   
                   {
                       "aTargets": [18],
                       "mData": function (source, type, val) {
                           return source.OTRASRET;
                            }
                   },   
                   {
                       "aTargets": [19],
                       "mData": function (source, type, val) {
                           return source.TOTAL;
                            }
                   },   
                ]
                ,"oAria": {
                    "sSortAscending": ": Activar para ordenar la columna de manera ascendente",
                    "sSortDescending": ": Activar para ordenar la columna de manera descendente"
                }
                //"aaData": Solicitud.datosCredito.Proyecciones,
                //,dom: 'Bfrtip',flBip
                ,"dom": '<"top"flBip<"clear">>rt<"bottom"flBip<"clear">>'
                //, "dom": "<'row'<'col-sm-12'<'pull-right'><'pull-left'B>>>    <'row-fluid'<'span8'l><'span4'<'pull-right'f><'pull-left'T>r<'clearfix'>>>t<'row'<'col-sm-12'<'pull-left'i><'pull-right'p>>>"
                ,buttons: [
                    $.extend( true, {}, buttonCommon, {
                        extend: 'copyHtml5',
                        exportOptions: {
                            columns: [ 0, 1, 2, 3, 4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19]
                        }
                        ,title: 'RELACION DE SOLICITUDES'
                    } ),
                    $.extend( true, {}, buttonCommon, {
                        extend: 'excelHtml5',
                        exportOptions: {
                            columns: [ 0, 1, 2, 3, 4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19]
                        }
                        ,title: 'RELACION DE SOLICITUDES'
                    } ),
                    $.extend( true, {}, buttonCommon, {
                        extend: 'csvHtml5',
                        exportOptions: {
                            columns: [ 0, 1, 2, 3, 4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19]
                        }
                        ,title: 'RELACION DE SOLICITUDES'
                    } ),
                    $.extend( true, {}, buttonCommon, {
                        extend: 'pdfHtml5',
                        exportOptions: {
                            columns: [ 0, 1, 2, 3, 4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19]
                        }
                        ,title: ''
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
        $("#costo137").css("display", "inline-table");
        $(".loadTable").css("display", "none");
       //$(table.column(1).header()).text('My title');
    }
   
    , fnCargarSelect(){
        var varURL = Modulo.baseurl + "checadasBiostar/consultaPlanta";
        $.ajax({
            url:  varURL,
            type: 'post',
            data: { historicas: 1 },   // también las plantas de Torreón anteriores a la unificación (hasta 27-dic-2026)
            dataType: 'json'
        }).done(function (data) {                
            perfiles= JSON.parse(JSON.stringify(data));
            $('#planta').append('<option value="0">Selecciona una planta</option>');
            // Todos los grupos de pago de Torreón en un solo archivo (ver Costo137Model::$gruposTorreon)
            $('#planta').append('<option value="-1">TORREÓN UNIFICADO</option>');
            $.each(perfiles, function( index, value ) { 
                $('#planta').append('<option value="'+value.id+'">'+value.nombre+'</option>');
              });
        });
    }
    //Load
    , Init: function () {
        Modulo.fnCargarSelect();
    }
}
var buttonCommon = {
    exportOptions: {
        format: {
            body: function ( data, row, column, node ) {
                return data;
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
        //Load        
        $("#descargar").css("display", "none");
        $("#costo137").css("display", "none");
        table = $('#example').DataTable();
        Modulo.Init();
        $("#example").dataTable().fnDestroy();
        base_url="";
        //http://127.0.0.1:8080/nomina/
        TablaVacia = "No se encontraron resultados";
        empleadosTabla=[];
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
        
        $('#empresa').on('change', function() {
            var empresa=parseInt($('#empresa').val());
        });
        $(document).on('click', '#buscar', function (e) {
            
     $("#costo137").css("display", "none");
        $(".loadTable").css("display", "block");
            var fechaInicio=$('#fecha1').val();
            var fechaFin=$('#fecha2').val();
            var empresa=$('#planta').val();
            Modulo.fnObtenerDatos(fechaInicio,fechaFin,empresa);
            
        });

        

    });