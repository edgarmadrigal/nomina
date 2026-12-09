<div class="page-wrapper">
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <h4 class="card-title">Relojes Gasolineras</h4>
                <div class="card">
                    <div class="card-body">
                        <p class="text-muted mb-2">
                            Las checadas se bajan solas cada media hora mientras la laptop de las gasolineras esté prendida y conectada
                            en la gasolinera del reloj. Si no está ahí, el reloj sale como <strong>"no contesta"</strong> y se vuelve a intentar después.
                        </p>
                        <div class="form-group">
                            <button id="btnActualizar" class="btn btn-info"><i class="fa fa-refresh"></i> Actualizar</button>
                            <button id="btnDescargarTodos" class="btn btn-primary"><i class="fa fa-download"></i> Descargar todos</button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Reloj</th>
                                        <th>Empresa</th>
                                        <th>Última descarga</th>
                                        <th>Estado</th>
                                        <th>Última checada</th>
                                        <th class="text-right">Checadas hoy</th>
                                        <th class="text-right">Bajadas en la última descarga</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="tbRelojes"><tr><td colspan="8" class="text-center text-muted">Cargando…</td></tr></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalDetalle" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalDetalleTitulo"></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div id="filtroFecha" class="form-inline mb-2" style="display:none;">
                    <label class="mr-2">Día</label>
                    <input type="date" id="fechaEmpleados" class="form-control form-control-sm">
                </div>
                <div class="table-responsive" style="max-height:60vh; overflow:auto;">
                    <table class="table table-sm table-striped">
                        <thead id="thDetalle"></thead>
                        <tbody id="tbDetalle"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/relojesGasolineras.js?v=<?php echo filemtime(FCPATH.'assets/js/relojesGasolineras.js'); ?>"></script>
