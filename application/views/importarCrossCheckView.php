<div class="page-wrapper">
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <h4 class="card-title">Importar checadas de CrossCheck &mdash; <?= htmlspecialchars($empresaNombre) ?></h4>
                <div class="card">
                    <div class="card-body">
                        <p class="text-muted mb-2">
                            En CrossCheck exporta las checadas a Excel (.xls) y súbelo aquí. Primero verás una vista previa;
                            nada se guarda hasta que presiones <b>Importar</b>. Los registros marcados como
                            <i>Registro inválido</i> no se importan.
                        </p>
                        <form id="ccForm" class="form-inline" onsubmit="return false;">
                            <input type="file" id="ccArchivo" name="archivo" accept=".xls,.xlsx,.csv" class="form-control mr-2 mb-2">
                            <button type="button" id="ccAnalizar" class="btn btn-info mb-2"><i class="fa fa-search"></i> Ver vista previa</button>
                        </form>
                    </div>
                </div>

                <div class="card" id="ccPrevia" style="display:none;">
                    <div class="card-body">
                        <div id="ccResumen" class="mb-3"></div>
                        <p class="mb-2">
                            Captura el <b>número de empleado</b> de cada persona del reloj (se guarda y la próxima vez ya sale).
                            Cada quien va a la empresa de su departamento (Segura Flores o La Goma); si ese número no existe ahí, se da de alta con el nombre y departamento del archivo.
                            Quien quede sin número no se importa.
                            <button type="button" id="ccUsarReloj" class="btn btn-sm btn-outline-secondary ml-2">Usar el número del reloj en los vacíos</button>
                        </p>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered table-hover" id="ccTabla">
                                <thead>
                                    <tr>
                                        <th>Empresa</th>
                                        <th>No. reloj</th>
                                        <th>Nombre en el reloj</th>
                                        <th>Departamento</th>
                                        <th class="text-right">Checadas</th>
                                        <th style="width:160px;">No. de empleado</th>
                                        <th>En el sistema</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                        <button type="button" id="ccImportar" class="btn btn-success"><i class="fa fa-upload"></i> Importar</button>
                        <button type="button" id="ccCancelar" class="btn btn-secondary ml-2">Cancelar</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="assets/js/jquery.blockUI.js"></script>
<script src="assets/js/importarCrossCheck.js?v=<?php echo filemtime(FCPATH.'assets/js/importarCrossCheck.js'); ?>"></script>
