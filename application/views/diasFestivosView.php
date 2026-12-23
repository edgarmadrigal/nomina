<div class="page-wrapper">
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <h4 class="card-title">Catálogo de Días Festivos</h4>
                <div class="card">
                    <div class="card-body">
                        <div class="row align-items-end">
                            <div class="col-2">
                                <div class="form-group">
                                    <label style="font-weight: bold!important;">Año</label>
                                    <select class="custom-select col-12" id="filtroAnio"></select>
                                </div>
                            </div>
                            <div class="col-3"<?php echo $festivosPorEmpresa ? '' : ' style="display:none;"'; ?>>
                                <div class="form-group">
                                    <label style="font-weight: bold!important;">Empresa</label>
                                    <select class="custom-select col-12" id="filtroEmpresa">
                                        <option value="">Todas las empresas</option>
                                        <?php foreach ($empresasFestivo as $e): ?>
                                        <option value="<?php echo (int) $e['id']; ?>"><?php echo htmlspecialchars($e['nombre']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-3"<?php echo $esAdminFestivo ? '' : ' style="display:none;"'; ?>>
                                <div class="form-group">
                                    <label style="font-weight: bold!important;">&nbsp;</label><br>
                                    <button id="btnGenerar" class="btn btn-info">
                                        <i class="fa fa-magic"></i> Generar festivos de ese año
                                    </button>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="form-group">
                                    <label style="font-weight: bold!important;">&nbsp;</label><br>
                                    <button id="btnNuevo" class="btn btn-success">
                                        <i class="fa fa-plus"></i> Agregar festivo
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-12" style="text-align: -webkit-center;">
                                <center>
                                    <div class="loadTable" style="display:none;"></div>
                                </center>
                            </div>
                        </div>

                        <div class="row mt-3">
                            <div class="col-12">
                                <table class="table table-striped table-bordered" id="tablaFestivos">
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th>Día</th>
                                            <th>Descripción</th>
                                            <th>Empresa</th>
                                            <th>Año</th>
                                            <th style="width:120px;">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody id="cuerpoTablaFestivos"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Agregar/Editar -->
<div class="modal fade" id="modalFestivo" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalFestivoTitulo">Agregar día festivo</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="festivoId" value="">
                <div class="form-group">
                    <label style="font-weight: bold!important;">Fecha</label>
                    <input type="date" class="form-control" id="festivoFecha">
                </div>
                <div class="form-group">
                    <label style="font-weight: bold!important;">Descripción</label>
                    <input type="text" class="form-control" id="festivoDescripcion" maxlength="100"
                           placeholder="Ej. Día de la Independencia">
                </div>
                <div class="form-group"<?php echo $festivosPorEmpresa ? '' : ' style="display:none;"'; ?>>
                    <label style="font-weight: bold!important;">Empresa</label>
                    <small class="form-text text-muted" id="festivoEmpresaAyuda" style="margin-top:0;">Marca la empresa o empresas donde es festivo; las demás no se afectan.</small>
                    <div id="festivoEmpresas" style="max-height:260px; overflow-y:auto; border:1px solid rgba(128,128,128,.4); border-radius:4px; padding:6px 10px;">
                        <?php if ($esAdminFestivo): ?>
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input chkFestEmp" id="festEmp_0" value="0">
                            <label class="custom-control-label" for="festEmp_0"><b>Todas las empresas</b> (festivo oficial)</label>
                        </div>
                        <?php endif; ?>
                        <?php foreach ($empresasFestivo as $e): ?>
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input chkFestEmp" id="festEmp_<?php echo (int) $e['id']; ?>" value="<?php echo (int) $e['id']; ?>">
                            <label class="custom-control-label" for="festEmp_<?php echo (int) $e['id']; ?>"><?php echo htmlspecialchars($e['nombre']); ?></label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btnGuardarFestivo">Guardar</button>
            </div>
        </div>
    </div>
</div>

<script>var FESTIVO_ES_ADMIN = <?php echo $esAdminFestivo ? 'true' : 'false'; ?>, FESTIVO_POR_EMPRESA = <?php echo $festivosPorEmpresa ? 'true' : 'false'; ?>;</script>
<script src="assets/js/diasFestivos.js?v=20261223"></script>
