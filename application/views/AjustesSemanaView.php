<div class="page-wrapper">
    <div class="container-fluid" id="ajsem">
        <div class="row">
            <div class="col-12">
                <h4 class="card-title"><i class="fa fa-sliders"></i> Ajustes de la semana (TXT)</h4>
                <p class="text-muted aj-ayuda">Lo que antes se cambiaba a mano en Microsip después de importar el TXT de excepciones se ajusta aquí <b>antes de descargarlo</b>: quitar o autorizar horas extra, justificar faltas (clic en el día), dar o quitar premios, descanso trabajado, prima dominical y festivo, y capturar importes como el <b>063 de producción</b>. El TXT del <b>Reporte Asistencia Txt</b> y el cálculo de nómina salen ya con los ajustes. Lo que calculó el sistema no se borra: si reprocesas la semana, los ajustes se conservan.</p>

                <div class="card"><div class="card-body">
                    <div class="aj-fila">
                        <label class="mb-0">Empresa:</label>
                        <select class="form-control form-control-sm" id="ajPlanta" style="max-width:240px;"></select>
                        <label class="mb-0">Semana:</label>
                        <input type="number" class="form-control form-control-sm" id="ajSemana" min="1" max="53" style="max-width:80px;" value="<?php echo (int) $semanaActual['semana']; ?>">
                        <label class="mb-0">Año:</label>
                        <input type="number" class="form-control form-control-sm" id="ajAnio" min="2020" max="2100" style="max-width:90px;" value="<?php echo (int) $semanaActual['anio']; ?>">
                        <button type="button" class="btn btn-info btn-sm" id="ajConsultar"><i class="fa fa-search"></i> Consultar</button>
                        <span class="aj-sep"></span>
                        <label class="mb-0">Departamento:</label>
                        <select class="form-control form-control-sm" id="ajDepto" style="max-width:200px;"><option value="">Todos</option></select>
                        <input type="text" class="form-control form-control-sm" id="ajBuscar" placeholder="Buscar número o nombre" style="max-width:200px;">
                        <label class="mb-0 aj-chk"><input type="checkbox" id="ajSoloAjustados"> Solo con ajuste</label>
                    </div>
                    <div id="ajAviso" class="text-warning mt-2" style="display:none;font-size:13px;"></div>
                    <div id="ajResumen" class="mt-2" style="font-size:13px;"></div>
                </div></div>

                <div class="card"><div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover" id="ajTabla" style="width:100%">
                            <thead><tr>
                                <th>Núm.</th><th>Nombre</th><th>Depto.</th><th class="text-right">Días</th>
                                <th>Faltas <small class="text-muted">(clic en el día = justificar)</small></th>
                                <th class="text-right">T.E. sistema</th><th>T.E. a pagar</th>
                                <th title="Premio de puntualidad">Punt.</th><th title="Premio de asistencia">Asist.</th>
                                <th title="Descanso trabajado">Desc. trab.</th><th title="Prima dominical">P. dom.</th><th title="Día festivo">Fest.</th>
                                <th>Importes / nota</th><th></th>
                            </tr></thead>
                            <tbody id="ajCuerpo"><tr><td colspan="14" class="text-center text-muted">Elige empresa, semana y año, y da <b>Consultar</b>.</td></tr></tbody>
                        </table>
                    </div>
                </div></div>
            </div>
        </div>
    </div>
</div>

<!-- Modal importes y nota -->
<div class="modal fade" id="ajModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title"><i class="fa fa-money"></i> Importes y nota — <span id="ajModalEmp"></span></h5>
            <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
        <div class="modal-body">
            <p class="text-muted" style="font-size:13px;">Conceptos de importe que se capturaban en la excepción de Microsip (clave de Microsip e importe), p. ej. <b>063</b> incentivo de producción. Van en el TXT como <code>|1.1|clave,importe</code>.</p>
            <table class="table table-sm" id="ajConceptos"><thead><tr><th>Clave</th><th>Importe</th><th></th></tr></thead><tbody></tbody></table>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="ajAgregarConcepto"><i class="fa fa-plus"></i> Agregar concepto</button>
            <div class="form-group mt-3"><label>Nota (por qué se ajustó)</label><textarea class="form-control" id="ajNota" rows="2" maxlength="300"></textarea></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
            <button type="button" class="btn btn-success" id="ajModalGuardar"><i class="fa fa-save"></i> Guardar</button>
        </div>
    </div></div>
</div>

<style>
#ajsem .aj-ayuda { font-size: 13px; }
#ajsem .aj-fila { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
#ajsem .aj-sep { width: 14px; }
#ajsem .aj-chk { font-weight: normal; white-space: nowrap; }
#ajTabla { font-size: 11.5px; }
#ajTabla td, #ajTabla th { padding: 2px 4px; vertical-align: middle; white-space: nowrap; }
#ajTabla .aj-nom { max-width: 190px; overflow: hidden; text-overflow: ellipsis; }
#ajTabla .aj-dia { display: inline-block; min-width: 20px; padding: 0 3px; margin-right: 1px; border-radius: 3px; text-align: center; font-size: 10.5px; border: 1px solid transparent; }
#ajTabla .aj-dia.sin { color: #aaa; }
#ajTabla .aj-dia.falta { background: #f8d7da; color: #8a1c24; border-color: #e5a0a7; cursor: pointer; }
#ajTabla .aj-dia.just { background: #d4edda; color: #1d5e2c; border-color: #8fd19e; cursor: pointer; text-decoration: line-through; }
#ajTabla .aj-te { width: 62px; height: 22px; padding: 0 4px; font-size: 11.5px; }
#ajTabla select.aj-flag { width: 58px; height: 22px; padding: 0 2px; font-size: 11px; }
#ajTabla tr.aj-ajustado > td { background: rgba(255, 193, 7, 0.16); }
#ajTabla .aj-cambio { font-weight: bold; color: #b36b00; }
#ajTabla .aj-btn { padding: 0 6px; font-size: 11px; }
html.modo-nocturno #ajTabla .aj-dia.falta { background: #5c1f26; color: #ffd6da; border-color: #8a3a43; }
html.modo-nocturno #ajTabla .aj-dia.just { background: #1f4d2b; color: #c9f2d3; border-color: #3d7a4d; }
html.modo-nocturno #ajTabla .aj-cambio { color: #ffc861; }
</style>

<script src="assets/js/ajustesSemana.js?v=<?php echo filemtime(FCPATH.'assets/js/ajustesSemana.js'); ?>"></script>
