<?php
$grupos = array('Nóminas' => array(), 'Movimientos' => array(), 'Catálogos' => array());
foreach ($carpetas as $k => $c) $grupos[$c['grupo']][$k] = $c;
$reportes = array(
    'Reportes de la nómina' => array('Listado de la nómina', 'Listado de la nómina tabular', 'Desglose de moneda', 'Relación de pagos de nómina', 'Relaciones de la nómina',
        'Determinación de los días de aguinaldo', 'Determinación del reparto de utilidades'),
    '-otros' => array('Impuestos de nómina', 'Subsidio para el empleo', 'Auxiliares de los empleados', 'Relaciones de nómina', 'Viáticos', 'PTU del ejercicio',
        'Períodos vacacionales', 'Empleados', 'Ahorro de los empleados', 'Incidencias', 'CFDI cancelados de pagos de nómina', 'CFDI cancelados de viáticos',
        'Relaciones de conceptos periódicos', 'Simulación de cambio de sueldos', 'Contratos LFT vencidos', 'Contratos LFT de los empleados',
        'Impuesto anual de los empleados', 'Declaración anual de riesgos de trabajo'),
);
$herramientas = array('Preferencias de la empresa', 'Período de trabajo', '-', 'Exportar información para el SUA', 'Exportar información para el IDSE',
    'Exportar información para el DIM', '-', 'Crear vacaciones a grupos de empleados', 'Crear períodos vacacionales', 'Períodos vacacionales de los empleados',
    'Días inhábiles', '-', 'Cambiar sueldos y salarios integrados', 'Actualizar porcentajes de integración', 'Crear y cambiar conceptos periódicos',
    'Generar la PTU (reparto de utilidades)', 'Liquidar el ahorro', '-', 'Exportar comprobantes fiscales digitales', 'Simular pagos de nómina', 'Eliminar la historia');
// Lo que ya existe en el sistema
$repHechos = array('Listado de la nómina' => 'listado', 'Listado de la nómina tabular' => 'tabular', 'Desglose de moneda' => 'moneda',
    'Relación de pagos de nómina' => 'pagos', 'Relaciones de la nómina' => 'relaciones',
    'Determinación de los días de aguinaldo' => 'aguinaldo', 'Impuestos de nómina' => 'impuestos', 'Subsidio para el empleo' => 'subsidio', 'Auxiliares de los empleados' => 'auxiliares', 'Ahorro de los empleados' => 'ahorro', 'Incidencias' => 'incidencias', 'PTU del ejercicio' => 'ptu', 'Empleados' => 'empleados', 'CFDI cancelados de pagos de nómina' => 'cfdicancel', 'Determinación del reparto de utilidades' => 'ptudet', 'Períodos vacacionales' => 'vacaciones', 'Declaración anual de riesgos de trabajo' => 'riesgos', 'Impuesto anual de los empleados' => 'isranual', 'Relaciones de conceptos periódicos' => 'periodicos', 'Simulación de cambio de sueldos' => 'simsueldos', 'Relaciones de nómina' => 'relperiodo', 'Contratos LFT vencidos' => 'ctrvenc', 'Contratos LFT de los empleados' => 'ctremp', 'Viáticos' => 'viaticos', 'CFDI cancelados de viáticos' => 'cfdiviat');
// Herramientas que se generan desde el diálogo de los reportes (archivos para descargar)
$herrRep = array('Exportar comprobantes fiscales digitales' => 'xmlcfdi', 'Actualizar porcentajes de integración' => 'pctinteg', 'Exportar información para el IDSE' => 'idse');
$hechos = array('Simular pagos de nómina' => 'NominaCalculo', 'Preferencias de la empresa' => 'NominaCatalogos');
?>
<style>
    .ms-ventana { border: 1px solid #6b8fc7; background: #f4f6fa; font-family: Tahoma, 'Segoe UI', Arial, sans-serif; font-size: 12px; color: #000;
        display: flex; flex-direction: column; height: calc(100vh - 150px); min-height: 480px; box-shadow: 0 2px 6px rgba(0,0,0,.25); }
    /* Modo nocturno (assets/css/modo-nocturno.css pinta span/td/th/label de claro): la ventana tipo Microsip es clara,
       así que su texto hereda los colores de la ventana (negro; blanco en el título y en el renglón seleccionado). */
    html.modo-nocturno .ms-ventana span, html.modo-nocturno .ms-ventana td, html.modo-nocturno .ms-ventana th, html.modo-nocturno .ms-ventana label,
    html.modo-nocturno .ms-ventana p, html.modo-nocturno .ms-ventana b, html.modo-nocturno .ms-ventana h1, html.modo-nocturno .ms-ventana h2,
    html.modo-nocturno .ms-ventana h3, html.modo-nocturno .ms-ventana h4, html.modo-nocturno .ms-ventana h5, html.modo-nocturno .ms-ventana h6 { color: inherit; }
    html.modo-nocturno .ms-ventana small, html.modo-nocturno .ms-ventana .text-muted { color: #666 !important; }
    html.modo-nocturno .ms-ventana .ms-cab input, html.modo-nocturno .ms-ventana .ms-cab select { background-color: #fff !important; color: #000 !important; border-color: #9fb2d1 !important; }
    .ms-titulo { background: linear-gradient(#3d7bd9, #1f5bbf); color: #fff; font-weight: bold; padding: 4px 8px; font-size: 13px; display: flex; align-items: center; gap: 8px; }
    .ms-titulo select { font-size: 12px; height: 22px; padding: 0 4px; border: 1px solid #1b4a9a; }
    .ms-menu { background: #eef1f6; border-bottom: 1px solid #c5cfdf; display: flex; padding: 1px 4px; position: relative; user-select: none; }
    .ms-menu > div { position: relative; }
    .ms-menu > div > span { display: inline-block; padding: 3px 9px; cursor: default; }
    .ms-menu > div > span:hover, .ms-menu > div.abierto > span { background: #c1d2ee; outline: 1px solid #7da2ce; }
    .ms-sub { display: none; position: absolute; left: 0; top: 100%; background: #fbfbfb; border: 1px solid #8a8a8a; box-shadow: 2px 2px 4px rgba(0,0,0,.3);
        z-index: 1000; min-width: 260px; padding: 2px 0; max-height: 70vh; overflow-y: auto; }
    .ms-menu > div.abierto .ms-sub { display: block; }
    /* El tema oscuro del sistema pinta enlaces y fondos: el menú lleva sus colores con !important */
    .ms-menu .ms-sub { background: #fbfbfb !important; text-align: left !important; }
    .ms-menu .ms-sub a { display: block; padding: 3px 24px 3px 26px; color: #000 !important; background: transparent !important; text-decoration: none !important;
        white-space: nowrap; cursor: default; text-align: left !important; font-weight: normal; }
    .ms-menu .ms-sub a:hover, .ms-menu .ms-sub a:focus { background: #c1d2ee !important; color: #000 !important; }
    .ms-menu .ms-sub a.pend { color: #8a8a8a !important; }
    .ms-menu .ms-sub a.pend:hover { background: #e8e8e8 !important; color: #6a6a6a !important; }
    .ms-menu .ms-sub a i { width: 18px; margin-left: -20px; color: #2f5da8 !important; }
    .ms-menu .ms-sub a.pend i { color: #a0a0a0 !important; }
    .ms-menu .ms-sub hr { margin: 3px 2px; border: 0; border-top: 1px solid #d5d5d5 !important; }
    .ms-menu .ms-sub .ms-sec { padding: 3px 10px; font-weight: bold; color: #1f4f9a !important; background: #eef1f6 !important; text-align: left !important; }
    .ms-barra { background: linear-gradient(#fdfdfd, #e3e8f1); border-bottom: 1px solid #b9c4d6; padding: 2px 4px; display: flex; align-items: center; gap: 1px; }
    .ms-barra button { background: transparent; border: 1px solid transparent; padding: 2px 6px; font-size: 12px; color: #000; display: flex; align-items: center; gap: 4px; }
    .ms-barra button:hover:not(:disabled) { background: #dbe6f7; border-color: #7da2ce; }
    .ms-barra button:disabled { opacity: .45; }
    .ms-barra button i { font-size: 15px; }
    .ms-barra .sep { width: 1px; height: 20px; background: #b9c4d6; margin: 0 4px; }
    .ms-cuerpo { flex: 1; display: flex; min-height: 0; }
    .ms-vertical { width: 150px; background: #fff; border-right: 1px solid #9fb2d1; display: flex; flex-direction: column; }
    .ms-grupo { background: linear-gradient(#f5f8fc, #d9e3f1); border-bottom: 1px solid #9fb2d1; padding: 4px; text-align: center; cursor: pointer; font-weight: bold; color: #1b3f7a; }
    .ms-grupo:hover { background: linear-gradient(#fff, #c9daf2); }
    .ms-iconos { flex: 1; overflow-y: auto; padding: 6px 0; display: none; }
    .ms-iconos.activo { display: block; }
    .ms-icono { text-align: center; padding: 6px 4px; cursor: pointer; margin: 2px 8px; border: 1px solid transparent; }
    .ms-icono i { font-size: 30px; display: block; margin-bottom: 3px; }
    .ms-icono:hover { border-color: #9fb2d1; background: #eef4fc; }
    .ms-icono.sel { background: #d3e2f7; border-color: #6b8fc7; }
    .ms-carpeta { flex: 1; display: flex; flex-direction: column; min-width: 0; background: #fff; }
    .ms-cab { display: flex; align-items: center; gap: 10px; padding: 6px 10px; background: linear-gradient(#fff, #edf2fa); border-bottom: 1px solid #c5cfdf; }
    .ms-cab i { font-size: 30px; }
    .ms-cab .ms-nombre { font-size: 22px; color: #1b3f7a; font-family: 'Segoe UI', Tahoma, sans-serif; }
    .ms-cab .ms-filtro { margin-left: auto; display: flex; gap: 6px; align-items: center; }
    .ms-cab .ms-filtro select, .ms-cab .ms-filtro input { font-size: 12px; height: 22px; padding: 0 3px; }
    .ms-tabla-c { flex: 1; overflow: auto; }
    table.ms-tabla { border-collapse: collapse; width: max-content; min-width: 100%; }
    .ms-tabla th { position: sticky; top: 0; background: linear-gradient(#fff, #e4e9f2); border: 1px solid #c5cfdf; border-top: 0; padding: 3px 6px; font-weight: normal;
        text-align: left; cursor: pointer; white-space: nowrap; z-index: 1; }
    .ms-tabla th:first-child { width: 14px; padding: 0; }
    .ms-tabla th .fa { color: #6b8fc7; margin-left: 4px; }
    .ms-tabla td { padding: 2px 6px; border-right: 1px solid #eef0f4; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 380px; }
    .ms-tabla td:first-child { width: 14px; padding: 0 2px; color: #000; font-size: 9px; }
    .ms-tabla tbody tr:nth-child(even) { background: #fafbfd; }
    .ms-tabla tbody tr.sel { background: #316ac5; color: #fff; }
    .ms-tabla td.n { text-align: right; }
    .ms-estado { display: flex; border-top: 1px solid #b9c4d6; background: #eef1f6; }
    .ms-estado span { padding: 2px 8px; border-right: 1px solid #c5cfdf; }
    .ms-estado span:first-child { flex: 1; }
    .ms-vacio { padding: 30px; color: #777; text-align: center; }
    #msReporte .modal-title { color: #fff; font-weight: bold; font-size: 13px; }
    #msReporte fieldset { display: block !important; }
    #msReporte fieldset > div { display: block !important; width: 100%; margin-bottom: 2px; }
    #msReporte fieldset > div.d-flex { display: flex !important; }
    #msReporte fieldset > div:not(.d-flex) > label { display: flex; width: max-content; }
    #msReporte label { display: inline-flex; align-items: center; gap: 5px; font-weight: normal; font-size: 12px; cursor: pointer; white-space: nowrap; float: none !important; }
    #msReporte input[type=radio], #msReporte input[type=checkbox] { position: static !important; left: auto !important; opacity: 1 !important;
        visibility: visible !important; pointer-events: auto !important; margin: 0; width: 13px; height: 13px; }
    #msReporte select { font-size: 12px; height: 26px; padding: 0 4px; }
    #msReporte fieldset.ms-oculto, #msReporte fieldset > div.ms-oculto, #msReporte fieldset > div.d-flex.ms-oculto, #msReporte fieldset label.ms-oculto { display: none !important; }
    /* ===== Ventana "Empleado" como la de Microsip (solo consulta) ===== */
    #msEmpleado .modal-dialog { max-width: 820px; }
    #msEmpleado .modal-content, html.modo-nocturno #msEmpleado .modal-content { background: #f0f0f0 !important; color: #000 !important; border: 1px solid #7a7a7a; border-radius: 0;
        font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 12px; box-shadow: 0 6px 24px rgba(0,0,0,.45); }
    html.modo-nocturno #msEmpleado div, html.modo-nocturno #msEmpleado span, html.modo-nocturno #msEmpleado td, html.modo-nocturno #msEmpleado th,
    html.modo-nocturno #msEmpleado b, html.modo-nocturno #msEmpleado u, html.modo-nocturno #msEmpleado small { color: inherit; }
    .mse-tit { display: flex; align-items: center; gap: 7px; padding: 6px 4px 6px 10px; background: #fff; color: #444; font-size: 13px; }
    .mse-tit i { color: #c0392b; }
    .mse-tit .mse-x { margin-left: auto; width: 34px; text-align: center; cursor: pointer; font-size: 15px; color: #333; }
    .mse-tit .mse-x:hover { background: #e81123; color: #fff; }
    .mse-menu { padding: 3px 8px; background: #fff; border-bottom: 1px solid #e3e3e3; }
    .mse-menu span { margin-right: 14px; color: #000; }
    .mse-barra { display: flex; align-items: center; gap: 3px; padding: 3px 8px; background: #fff; border-bottom: 1px solid #d6d6d6; }
    .mse-barra .mse-zoom { border: 1px solid #b7b7b7; padding: 0 18px 0 4px; height: 20px; line-height: 18px; position: relative; color: #000; background: #fff; }
    .mse-barra .mse-zoom:after { content: '\25BE'; position: absolute; right: 4px; color: #555; }
    .mse-barra button { background: transparent; border: 1px solid transparent; padding: 1px 6px; font-size: 12px; color: #000; display: flex; align-items: center; gap: 4px; }
    .mse-barra button:disabled { color: #9a9a9a; }
    .mse-barra button:disabled i { opacity: .45; }
    .mse-barra button:hover:not(:disabled) { background: #dbe6f7; border-color: #7da2ce; }
    .mse-barra .mse-sep { width: 1px; height: 18px; background: #ccc; margin: 0 3px; }
    .mse-tabs { display: flex; padding: 6px 8px 0; background: #f0f0f0; border-bottom: 1px solid #adadad; }
    .mse-tabs div { padding: 3px 7px; margin-bottom: -1px; border: 1px solid transparent; border-bottom: 0; cursor: pointer; color: #000; }
    .mse-tabs div:hover { background: #e5f1fb; }
    .mse-tabs div.act { background: #fff; border-color: #adadad; }
    .mse-cuerpo { background: #fff; margin: 0 8px; padding: 10px 12px; height: 500px; overflow: auto; border: 1px solid #adadad; border-top: 0; color: #000; }
    .mse-pie { display: flex; align-items: center; padding: 6px 8px; color: #555; }
    .mse-pie button { margin-left: auto; border: 1px solid #adadad; background: linear-gradient(#fdfdfd, #e5e5e5); padding: 2px 16px; color: #000; }
    .mse-fila { display: flex; align-items: center; gap: 6px; margin: 5px 0; }
    .mse-et { width: 104px; flex: none; color: #000; }
    .mse-et.dis { color: #9a9a9a; }
    .mse-v { border: 1px solid #b7b7b7; background: #fff; min-height: 21px; line-height: 15px; padding: 2px 5px; flex: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #000; }
    .mse-v.combo { position: relative; padding-right: 20px; }
    .mse-v.combo:after { content: '\25BE'; position: absolute; right: 5px; top: 2px; color: #555; }
    .mse-v.dis { background: #f4f4f4; color: #8a8a8a; }
    .mse-v.n { text-align: right; flex: none; }
    .mse-btn { border: 1px solid #adadad; background: linear-gradient(#fdfdfd, #e5e5e5); padding: 2px 6px; width: 82px; flex: none; text-align: center; color: #000; }
    .mse-chk { display: inline-flex; align-items: center; gap: 4px; color: #000; }
    .mse-chk:before { content: ''; width: 13px; height: 13px; border: 1px solid #333; background: #fff; display: inline-block; font-size: 11px; line-height: 11px; text-align: center; }
    .mse-chk.si:before { content: '\2714'; }
    .mse-hr { border-top: 1px solid #c8c8c8; margin: 10px 0; }
    .mse-caja { border: 1px solid #c8c8c8; padding: 6px 10px 4px; margin-top: 8px; }
    .mse-caja > .mse-cap { margin: -14px 0 2px -4px; background: #fff; padding: 0 4px; display: inline-block; color: #000; }
    .mse-foto { width: 112px; height: 124px; border: 1px solid #7a7a7a; box-shadow: inset 1px 1px 2px #999; display: flex; align-items: center; justify-content: center; color: #333; background: #fff; overflow: hidden; }
    .mse-foto img { max-width: 100%; max-height: 100%; }
    table.mse-t { border-collapse: collapse; width: 100%; }
    table.mse-t th { background: linear-gradient(#fff, #ececec); border: 1px solid #d0d0d0; padding: 2px 6px; font-weight: normal; text-align: left; color: #000; white-space: nowrap; }
    table.mse-t td { border: 1px solid #e6e6e6; padding: 2px 6px; color: #000; white-space: nowrap; }
    table.mse-t td.n, table.mse-t th.n { text-align: right; }
    table.mse-t tr.gris td { color: #8a8a8a; }
    .mse-vacio { color: #888; padding: 20px; text-align: center; }
    .mse-cuerpo.auto { height: auto; min-height: 240px; max-height: 500px; }
    .mse-gen { display: grid; grid-template-columns: 1fr 1fr; gap: 0 22px; }
    .mse-gen .mse-et { width: 128px; }
    /* Ventanas de diálogo (Período, Datos para la impresión) con el mismo marco de Microsip */
    .ms-dlg .modal-content, html.modo-nocturno .ms-dlg .modal-content { background: #f0f0f0 !important; color: #000 !important; border: 1px solid #7a7a7a; border-radius: 0;
        font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 12px; box-shadow: 0 6px 24px rgba(0,0,0,.45); }
    .ms-dlg .modal-header { background: #fff !important; color: #444 !important; border-bottom: 1px solid #d6d6d6; border-radius: 0; padding: 6px 4px 6px 10px !important; align-items: center; }
    .ms-dlg .modal-header .modal-title { font-size: 13px; font-weight: normal; color: #444; }
    .ms-dlg .modal-header .modal-title:before { content: '\f02f'; font-family: FontAwesome; color: #c0392b; margin-right: 7px; }
    #msPeriodo.ms-dlg .modal-header .modal-title:before { content: '\f073'; }
    .ms-dlg .modal-header .close { margin: 0 0 0 auto; padding: 0; width: 34px; height: 24px; opacity: 1; color: #333 !important; text-shadow: none; font-weight: normal; font-size: 20px; line-height: 22px; }
    .ms-dlg .modal-header .close:hover { background: #e81123; color: #fff !important; }
    .ms-dlg .modal-body { background: #f0f0f0 !important; color: #000; }
    .ms-dlg fieldset { border-color: #c8c8c8 !important; background: transparent; }
    .ms-dlg .form-control { border-radius: 0; border-color: #b7b7b7; background: #fff; color: #000; font-size: 12px; }
    .ms-dlg .modal-footer { background: #f0f0f0; border-top: 0; }
    .ms-dlg .modal-footer .btn { border-radius: 0; border: 1px solid #adadad; background: linear-gradient(#fdfdfd, #e5e5e5); color: #000; padding: 2px 16px; font-size: 12px; box-shadow: none; }
    .ms-dlg .modal-footer .btn-primary { border-color: #0078d7; box-shadow: inset 0 0 0 1px #0078d7; }
    .ms-dlg .modal-footer .btn:hover { background: #e5f1fb; border-color: #0078d7; }
    html.modo-nocturno .ms-dlg div, html.modo-nocturno .ms-dlg span, html.modo-nocturno .ms-dlg label, html.modo-nocturno .ms-dlg legend, html.modo-nocturno .ms-dlg small,
    html.modo-nocturno .ms-dlg b, html.modo-nocturno .ms-dlg h6 { color: inherit; }
</style>
<div class="page-wrapper">
    <div class="container-fluid" style="padding-top: 8px;">
        <div class="ms-ventana" id="msVentana">
            <div class="ms-titulo"><i class="fa fa-users"></i> Nómina —
                <select id="msEmpresa">
                    <?php foreach ($empresas as $e) { ?><option value="<?php echo (int) $e['id']; ?>"><?php echo htmlspecialchars($e['nombre']); ?></option><?php } ?>
                </select>
                <small style="margin-left:auto; font-weight:normal; opacity:.85;">Datos de Microsip (solo consulta)</small>
            </div>
            <div class="ms-menu" id="msMenu">
                <div><span>Archivo</span><div class="ms-sub">
                    <a data-acc="imprimir"><i class="fa fa-print"></i>Imprimir la carpeta</a>
                    <a data-acc="exportar"><i class="fa fa-file-excel-o"></i>Exportar la carpeta a Excel</a>
                    <hr><a data-acc="salir"><i class="fa fa-sign-out"></i>Salir</a></div></div>
                <div><span>Edición</span><div class="ms-sub">
                    <a data-acc="abrir"><i class="fa fa-folder-open-o"></i>Abrir<small class="float-right">&nbsp; Enter</small></a>
                    <a data-acc="buscar"><i class="fa fa-search"></i>Buscar<small class="float-right">&nbsp; F3</small></a>
                    <a class="pend" data-pend="Nuevo"><i class="fa fa-file-o"></i>Nuevo</a>
                    <a class="pend" data-pend="Eliminar"><i class="fa fa-times"></i>Eliminar</a></div></div>
                <div><span>Ver</span><div class="ms-sub">
                    <a data-acc="refrescar"><i class="fa fa-refresh"></i>Actualizar<small class="float-right">&nbsp; F5</small></a>
                    <a data-acc="periodo"><i class="fa fa-calendar"></i>Período de la vista</a></div></div>
                <div><span>Ir</span><div class="ms-sub">
                    <?php foreach ($grupos as $g => $cs) { ?><div class="ms-sec"><?php echo $g; ?></div>
                        <?php foreach ($cs as $k => $c) { ?><a data-ir="<?php echo $k; ?>"><i class="fa <?php echo $c['icono']; ?>"></i><?php echo $c['titulo']; ?></a><?php } ?>
                    <?php } ?></div></div>
                <div><span>Reportes</span><div class="ms-sub">
                    <?php foreach ($reportes as $sec => $rs) { if (substr((string) $sec, 0, 1) !== '-') { ?><div class="ms-sec"><?php echo $sec; ?></div><?php } else { ?><hr><?php } ?>
                        <?php foreach ($rs as $r) { if (isset($repHechos[$r])) { ?><a data-rep="<?php echo $repHechos[$r]; ?>"><i class="fa fa-file-text-o"></i><?php echo $r; ?></a><?php } else { ?><a class="pend" data-pend="<?php echo htmlspecialchars($r); ?>"><i class="fa fa-file-text-o"></i><?php echo $r; ?></a><?php } } ?>
                    <?php } ?></div></div>
                <div><span>Herramientas</span><div class="ms-sub">
                    <?php foreach ($herramientas as $h) { if ($h === '-') { echo '<hr>'; continue; } ?>
                        <?php if (isset($herrRep[$h])) { ?><a data-rep="<?php echo $herrRep[$h]; ?>"><i class="fa fa-wrench"></i><?php echo $h; ?></a>
                        <?php } elseif (isset($hechos[$h])) { ?><a href="<?php echo base_url($hechos[$h]); ?>"><i class="fa fa-wrench"></i><?php echo $h; ?></a>
                        <?php } else { ?><a class="pend" data-pend="<?php echo htmlspecialchars($h); ?>"><i class="fa fa-wrench"></i><?php echo $h; ?></a><?php } ?>
                    <?php } ?></div></div>
                <div><span>?</span><div class="ms-sub"><a data-acc="ayuda"><i class="fa fa-question-circle"></i>Acerca de esta pantalla</a></div></div>
            </div>
            <div class="ms-barra">
                <button disabled title="Nuevo (próximamente)"><i class="fa fa-file-o" style="color:#2f5da8"></i> Nuevo</button>
                <button data-acc="abrir" title="Abrir (Enter)"><i class="fa fa-folder-open" style="color:#d9a400"></i></button>
                <span class="sep"></span>
                <button data-acc="imprimir" title="Imprimir"><i class="fa fa-print" style="color:#555"></i></button>
                <button disabled title="Eliminar (próximamente)"><i class="fa fa-times" style="color:#c0392b"></i></button>
                <span class="sep"></span>
                <button data-acc="buscar" title="Buscar (F3)"><i class="fa fa-search" style="color:#2f5da8"></i></button>
                <button data-acc="periodo" title="Período de la vista"><i class="fa fa-calendar" style="color:#2f5da8"></i></button>
                <button data-acc="refrescar" title="Actualizar (F5)"><i class="fa fa-refresh" style="color:#27ae60"></i></button>
                <span class="sep"></span>
                <button data-acc="exportar" title="Exportar a Excel"><i class="fa fa-file-excel-o" style="color:#1e7e34"></i></button>
                <button data-acc="ayuda" title="Ayuda"><i class="fa fa-question-circle" style="color:#2f5da8"></i></button>
            </div>
            <div class="ms-cuerpo">
                <div class="ms-vertical">
                    <?php foreach ($grupos as $g => $cs) { ?>
                    <div class="ms-grupo" data-grupo="<?php echo $g; ?>"><?php echo $g; ?></div>
                    <div class="ms-iconos" data-grupo="<?php echo $g; ?>">
                        <?php foreach ($cs as $k => $c) { ?>
                        <div class="ms-icono" data-carpeta="<?php echo $k; ?>"><i class="fa <?php echo $c['icono']; ?>" style="color:<?php echo $c['color']; ?>"></i><?php echo $c['titulo']; ?></div>
                        <?php } ?>
                    </div>
                    <?php } ?>
                </div>
                <div class="ms-carpeta">
                    <div class="ms-cab"><i class="fa" id="msIcono"></i><span class="ms-nombre" id="msNombre"></span>
                        <div class="ms-filtro">
                            <span id="msPeriodoTxt" class="text-muted"></span>
                            <select id="msEstatus" style="display:none;"><option value="A">Activos</option><option value="B">Bajas</option><option value="T">Todos</option></select>
                            <input type="text" id="msBuscar" placeholder="Buscar en la vista…" style="width:180px;">
                        </div>
                    </div>
                    <div class="ms-tabla-c" id="msTablaC"><table class="ms-tabla" id="msTabla"><thead></thead><tbody></tbody></table></div>
                    <div class="ms-estado"><span id="msEstado">Listo</span><span><?php echo htmlspecialchars($user->usuario ?? ''); ?></span><span id="msFecha"></span></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade ms-dlg" id="msPeriodo" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-sm" role="document"><div class="modal-content">
        <div class="modal-header py-2"><h6 class="modal-title">Período de la vista</h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
        <div class="modal-body">
            <label class="mb-0">Del</label><input type="date" class="form-control form-control-sm mb-2" id="msDesde">
            <label class="mb-0">Al</label><input type="date" class="form-control form-control-sm" id="msHasta">
        </div>
        <div class="modal-footer py-2"><button class="btn btn-primary btn-sm" id="msPeriodoOk">Aceptar</button><button class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button></div>
    </div></div>
</div>
<div class="modal fade" id="msEmpleado" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document"><div class="modal-content">
        <div class="mse-tit"><i class="fa fa-user"></i> <span id="mseTitulo">Empleado</span><span class="mse-x" data-dismiss="modal" title="Cerrar">&#10005;</span></div>
        <div class="mse-menu"><span><u>A</u>rchivo</span><span><u>E</u>dición</span><span><u>V</u>er</span><span><u>?</u></span></div>
        <div class="mse-barra"><span class="mse-zoom">100%</span>
            <button disabled title="Solo consulta"><i class="fa fa-floppy-o" style="color:#2f5da8"></i> Guardar y cerrar</button>
            <button disabled title="Solo consulta"><i class="fa fa-plus-square" style="color:#27ae60"></i> Guardar y nuevo</button><span class="mse-sep"></span>
            <button disabled title="Solo consulta"><i class="fa fa-pencil" style="color:#d9a400"></i></button>
            <button disabled title="Solo consulta"><i class="fa fa-times" style="color:#c0392b"></i></button><span class="mse-sep"></span>
            <button id="mseAnt" title="Empleado anterior"><i class="fa fa-arrow-up" style="color:#2f5da8"></i></button>
            <button id="mseSig" title="Empleado siguiente"><i class="fa fa-arrow-down" style="color:#2f5da8"></i></button><span class="mse-sep"></span>
            <button disabled><i class="fa fa-question-circle" style="color:#2f5da8"></i></button></div>
        <div class="mse-tabs" id="mseTabs"><div data-t="general" class="act">General</div><div data-t="salario">Salario</div><div data-t="periodicos">Conceptos periódicos</div>
            <div data-t="personales">Datos personales</div><div data-t="particulares">Datos particulares</div><div data-t="historial">Historial</div></div>
        <div class="mse-cuerpo" id="mseCuerpo"></div>
        <div class="mse-pie"><small id="mseAudit"></small><button data-dismiss="modal">Cerrar</button></div>
    </div></div>
</div>
<div class="modal fade ms-dlg" id="msReporte" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document" style="max-width:620px"><div class="modal-content" style="font-family:Tahoma,'Segoe UI',Arial; font-size:12px;">
        <div class="modal-header py-2"><h6 class="modal-title" id="msRepTitulo"></h6>
            <button type="button" class="close" data-dismiss="modal">&times;</button></div>
        <form id="msRepForm" method="post" action="NominaEntorno/reporte" target="_blank">
        <div class="modal-body">
            <input type="hidden" name="empresa"><input type="hidden" name="reporte"><input type="hidden" name="grupoTexto">
            <fieldset class="border p-2 mb-2" id="msRepNomFs"><legend class="w-auto px-1 mb-0" style="font-size:12px">Nómina</legend>
                <select name="nomina" id="msRepNomina" class="form-control form-control-sm"></select></fieldset>
            <fieldset class="border p-2 mb-2 ms-oculto" id="msRepPeriodo"><legend class="w-auto px-1 mb-0" style="font-size:12px" id="msRepPerLeyenda">Período (fecha de pago, del mismo año)</legend>
                <div class="d-flex align-items-center" style="gap:8px"><span>Del</span><input type="date" name="del" id="msRepDel" class="form-control form-control-sm" style="width:auto">
                    <span>al</span><input type="date" name="al" id="msRepAl" class="form-control form-control-sm" style="width:auto"></div></fieldset>
            <fieldset class="border p-2 mb-2 ms-oculto" id="msRepEjeFs"><legend class="w-auto px-1 mb-0" style="font-size:12px">Ejercicio de pago</legend>
                <select name="ejercicio" id="msRepEjercicio" class="form-control form-control-sm" style="width:auto"></select></fieldset>
            <fieldset class="border p-2 mb-2"><legend class="w-auto px-1 mb-0" style="font-size:12px">Grupo de empleados</legend>
                <div><label class="mb-0"><input type="radio" name="grupo" value="todos" checked> Todos los empleados</label></div>
                <div><label class="mb-0"><input type="radio" name="grupo" value="empleado"> Un empleado</label></div>
                <div class="d-flex align-items-center"><label class="mb-0 mr-2"><input type="radio" name="grupo" value="agrupados"> Los empleados agrupados en:</label>
                    <select id="msRepAgrupa" class="form-control form-control-sm" style="width:auto">
                        <option value="forma">Una forma de pago</option><option value="departamento">Un departamento</option>
                        <option value="puesto">Un puesto</option><option value="registro">Un registro patronal</option></select></div>
                <select name="valor" id="msRepValor" class="form-control form-control-sm mt-1" style="display:none"></select>
            </fieldset>
            <fieldset class="border p-2 mb-2" id="msRepOpciones"><legend class="w-auto px-1 mb-0" style="font-size:12px">Opciones</legend>
                <div class="d-flex align-items-center mb-2" data-rep="relaciones auxiliares ahorro periodicos relperiodo"><label class="mb-0 mr-2"><input type="checkbox" name="unConcepto" value="1"> Un concepto</label>
                    <select name="concepto" id="msRepConcepto" class="form-control form-control-sm" style="width:auto; max-width:380px" disabled></select></div>
                <div class="d-flex align-items-center mb-2" data-rep="incidencias"><span class="mr-2">Tipo de incidencia:</span>
                    <select name="tipoInc" class="form-control form-control-sm" style="width:auto">
                        <option value="">Todas</option><option value="I">Ingresos</option><option value="R">Reingresos</option><option value="B">Bajas</option>
                        <option value="S">Cambios de salario</option><option value="P">Cambios de registro patronal</option></select></div>
                <div class="d-flex align-items-center flex-wrap mb-2" data-rep="periodicos" style="gap:6px 10px"><span>Empleados:</span>
                    <select name="estatusCp" class="form-control form-control-sm" style="width:auto"><option value="A">Activos</option><option value="AI">Activos e inactivos</option><option value="T">Todos (incluye bajas)</option></select>
                    <label class="mb-0"><input type="checkbox" name="suspendidosCp" value="1" checked> Incluir los suspendidos</label>
                    <label class="mb-0"><input type="checkbox" name="vencidosCp" value="1"> Incluir los de vigencia terminada</label></div>
                <div class="mb-2" data-rep="simsueldos">
                    <div class="d-flex align-items-center flex-wrap mb-1" style="gap:6px 10px"><span>Aumento:</span>
                        <select name="tipoSim" id="msSimTipo" class="form-control form-control-sm" style="width:auto"><option value="P">Porcentaje (%)</option><option value="I">Importe diario ($)</option><option value="M">Llevar al salario mínimo</option></select>
                        <input type="number" name="valorSim" id="msSimValor" step="0.01" min="0" class="form-control form-control-sm" style="width:110px" placeholder="%"></div>
                    <div class="d-flex align-items-center flex-wrap mb-1" style="gap:6px 10px"><span>Garantizar salario diario mínimo de $</span>
                        <input type="number" name="minimoSim" step="0.01" min="0" class="form-control form-control-sm" style="width:110px" placeholder="0 = no">
                        <span>Aplicar sólo a quien gana hasta $</span><input type="number" name="topeSim" step="0.01" min="0" class="form-control form-control-sm" style="width:110px" placeholder="0 = a todos"></div>
                    <div class="d-flex align-items-center flex-wrap" style="gap:6px 10px"><span>Redondeo:</span>
                        <select name="redondeoSim" class="form-control form-control-sm" style="width:auto"><option value="c">A centavos</option><option value="p">Al peso más cercano</option><option value="s">Al peso superior</option></select>
                        <span>Empleados:</span><select name="estatusSim" class="form-control form-control-sm" style="width:auto"><option value="A">Activos</option><option value="AI">Activos e inactivos</option></select></div>
                    <div class="text-muted" style="font-size:11px;margin-top:3px">Solo simula: no cambia ningún salario en Microsip.</div></div>
                <div class="d-flex align-items-center flex-wrap mb-2" data-rep="isranual" style="gap:6px 10px"><span>Ejercicio:</span><select name="anioIa" class="form-control form-control-sm" style="width:auto"><?php for ($y = (int) date('Y'); $y >= (int) date('Y') - 6; $y--) { ?><option value="<?php echo $y; ?>"><?php echo $y; ?></option><?php } ?></select>
                    <label class="mb-0"><input type="checkbox" name="soloAplican" value="1"> Sólo los empleados con cálculo anual</label></div>
                <div class="d-flex align-items-center flex-wrap mb-2" data-rep="riesgos" style="gap:6px 10px"><span>Año:</span><select name="anioRt" class="form-control form-control-sm" style="width:auto"><?php for ($y = (int) date('Y'); $y >= (int) date('Y') - 6; $y--) { ?><option value="<?php echo $y; ?>"<?php echo $y === (int) date('Y') - 1 ? ' selected' : ''; ?>><?php echo $y; ?></option><?php } ?></select>
                    <label class="mb-0"><input type="checkbox" name="todasRt" value="1" checked> Sumar las demás empresas con el mismo registro patronal</label></div>
                <div class="d-flex align-items-center flex-wrap mb-2" data-rep="vacaciones" style="gap:6px 10px"><span>Al</span><input type="date" name="corte" id="msRepCorte" class="form-control form-control-sm" style="width:auto">
                    <span>Períodos:</span><select name="periodosVac" class="form-control form-control-sm" style="width:auto"><option value="1">El último</option><option value="2">Los 2 últimos</option><option value="3" selected>Los 3 últimos</option><option value="5">Los 5 últimos</option><option value="0">Todos</option></select>
                    <select name="estatusVac" class="form-control form-control-sm" style="width:auto"><option value="A">Activos</option><option value="AI">Activos e inactivos</option></select>
                    <label class="mb-0"><input type="checkbox" name="soloPendientes" value="1"> Solo con días pendientes</label></div>
                <div class="d-flex align-items-center flex-wrap mb-2" data-rep="idse" style="gap:6px 10px"><span>Movimientos:</span>
                    <label class="mb-0"><input type="checkbox" name="idseAltas" value="1" checked> Altas y reingresos</label>
                    <label class="mb-0"><input type="checkbox" name="idseMod" value="1" checked> Modificaciones de salario</label>
                    <label class="mb-0"><input type="checkbox" name="idseBajas" value="1" checked> Bajas</label>
                    <span style="color:#555">Se muestra la lista con sus avisos y desde ahí se descarga el archivo.</span></div>
                <div class="d-flex align-items-center flex-wrap mb-2" data-rep="pctinteg" style="gap:6px 10px"><span>Al</span><input type="date" name="cortePi" id="msRepCortePi" class="form-control form-control-sm" style="width:auto">
                    <select name="estatusPi" class="form-control form-control-sm" style="width:auto"><option value="A">Activos</option><option value="AI">Activos e inactivos</option></select>
                    <label class="mb-0"><input type="checkbox" name="soloCambiosPi" value="1" checked> Solo los que cambian</label>
                    <span style="color:#555">Vista previa: no cambia nada en Microsip.</span></div>
                <div class="d-flex align-items-center flex-wrap mb-2" data-rep="xmlcfdi" style="gap:6px 10px"><span>Tipo de nómina:</span>
                    <select name="tipoXml" class="form-control form-control-sm" style="width:auto"><option value="">Todas</option><option value="N">Ordinaria</option><option value="A">Aguinaldo</option><option value="L">Liquidación</option><option value="R">Reparto de utilidades</option></select>
                    <span style="color:#555">Se descarga un ZIP con el XML timbrado de cada recibo (tal como lo guarda Microsip) y un índice en CSV.</span></div>
                <div class="d-flex align-items-center mb-2" data-rep="viaticos"><span class="mr-2">Estatus:</span>
                    <select name="estatusVia" class="form-control form-control-sm" style="width:auto"><option value="">Todos</option><option value="A">Abiertos</option><option value="E">Entregados</option><option value="C">Cerrados</option></select></div>
                <div class="d-flex align-items-center flex-wrap mb-2" data-rep="ctrvenc ctremp" style="gap:6px 10px"><span>Al</span><input type="date" name="corteCt" id="msRepCorteCt" class="form-control form-control-sm" style="width:auto">
                    <span data-rep="ctrvenc">y los que vencen en los próximos</span><input data-rep="ctrvenc" type="number" name="diasCt" value="30" min="0" max="365" class="form-control form-control-sm" style="width:70px"><span data-rep="ctrvenc">días</span>
                    <select name="estatusCt" class="form-control form-control-sm" style="width:auto"><option value="A">Activos</option><option value="AI">Activos e inactivos</option><option value="T">Todos (incluye bajas)</option></select></div>
                <div class="d-flex align-items-center mb-2" data-rep="empleados"><span class="mr-2">Empleados:</span>
                    <select name="estatusEmp" class="form-control form-control-sm" style="width:auto">
                        <option value="A">Activos</option><option value="AI">Activos e inactivos</option><option value="T">Todos (incluye bajas)</option></select>
                    <label class="mb-0 ml-3"><input type="checkbox" name="particulares" value="1"> Imprimir los campos particulares</label></div>
                <div class="d-flex flex-wrap" style="gap:4px 14px; flex-wrap:wrap">
                    <label class="mb-0" data-rep="listado"><input type="checkbox" name="conceptos" value="1" checked> Conceptos</label>
                    <label class="mb-0" data-rep="listado"><input type="checkbox" name="moneda" value="1"> Desglose de moneda</label>
                    <label class="mb-0" data-rep="listado"><input type="checkbox" name="obligaciones" value="1"> Obligaciones patronales</label>
                    <label class="mb-0" data-rep="listado moneda pagos relaciones aguinaldo impuestos subsidio auxiliares ahorro incidencias ptu cfdicancel ptudet vacaciones isranual periodicos simsueldos relperiodo ctrvenc ctremp viaticos cfdiviat pctinteg idse"><input type="checkbox" name="soloTotales" value="1"> Sólo totales</label>
                    <label class="mb-0" data-rep="listado moneda pagos relaciones aguinaldo impuestos subsidio auxiliares ahorro incidencias ptu cfdicancel ptudet vacaciones isranual periodicos simsueldos relperiodo ctrvenc ctremp viaticos cfdiviat pctinteg idse"><input type="checkbox" name="paginaNueva" value="1"> <span id="msRepPagNueva">Página nueva</span></label>
                </div>
                <div class="d-flex align-items-center mt-2" data-rep="listado moneda pagos relaciones aguinaldo impuestos subsidio auxiliares ahorro incidencias ptu empleados cfdicancel ptudet vacaciones isranual periodicos simsueldos relperiodo ctrvenc ctremp viaticos cfdiviat pctinteg idse"><span class="mr-2">Orden del reporte:</span>
                    <select name="orden" id="msRepOrden" class="form-control form-control-sm" style="width:auto">
                        <option value="numero">Por número</option><option value="nombre">Por nombre</option><option value="departamento">Por departamento</option>
                        <option value="cuenta">Por cuenta bancaria (cheques y transferencias)</option></select></div>
            </fieldset>
        </div>
        <div class="modal-footer py-2">
            <button type="submit" class="btn btn-primary btn-sm" id="msRepVer"><i class="fa fa-eye"></i> Vista previa</button>
            <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button></div>
        </form>
    </div></div>
</div>
<script>var MS_CARPETAS =<?php echo json_encode($carpetas, JSON_UNESCAPED_UNICODE); ?>;</script>
<script src="assets/js/jquery.blockUI.js"></script>
<script src="assets/js/nominaEntorno.js?v=<?php echo filemtime(FCPATH . 'assets/js/nominaEntorno.js'); ?>"></script>
