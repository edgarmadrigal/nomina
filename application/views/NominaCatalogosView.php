<div class="page-wrapper">
    <div class="container-fluid" id="nomcat">
        <div class="row">
            <div class="col-12">
                <h4 class="card-title"><i class="fa fa-book"></i> Catálogos de nómina <span class="badge badge-danger" style="font-size:11px;">Solo administrador</span></h4>
                <p class="text-muted">Tarifas, parámetros, cuotas del IMSS, conceptos y datos fiscales de los empleados que usa el cálculo de nómina. <b>Importar de Microsip</b> los trae (y actualiza) sin borrar nada.</p>

                <div class="card"><div class="card-body">
                    <div class="nc-fila">
                        <label class="mb-0">Empresa:</label>
                        <select class="form-control form-control-sm" id="ncEmpresa" style="max-width:280px;"></select>
                        <button type="button" class="btn btn-info btn-sm" id="ncImportar"><i class="fa fa-download"></i> Importar de Microsip</button>
                        <span id="ncEstado" class="text-muted" style="font-size:13px;"></span>
                    </div>
                </div></div>

                <ul class="nav nav-tabs" role="tablist">
                    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#ncEmpleados" role="tab">Empleados <span class="badge badge-secondary" id="ncNumEmp"></span></a></li>
                    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#ncConceptos" role="tab">Conceptos <span class="badge badge-secondary" id="ncNumCon"></span></a></li>
                    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#ncTarifas" role="tab">Tarifas ISR / subsidio</a></li>
                    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#ncParametros" role="tab">Parámetros (UMA, salario mínimo)</a></li>
                    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#ncIMSS" role="tab">Cuotas IMSS</a></li>
                </ul>
                <div class="tab-content card"><div class="card-body">
                    <div class="tab-pane active" id="ncEmpleados" role="tabpanel">
                        <div class="nc-fila mb-2">
                            <input type="text" class="form-control form-control-sm" id="ncBuscar" placeholder="Buscar número, nombre, RFC…" style="max-width:280px;">
                            <label class="mb-0"><input type="checkbox" id="ncTodos"> Incluir bajas</label>
                            <span class="text-muted" id="ncRegPat" style="font-size:12px;"></span>
                        </div>
                        <div class="table-responsive nc-scroll"><table class="table table-sm table-hover table-striped nc-tabla" id="ncTablaEmp">
                            <thead><tr><th>Núm.</th><th>Nombre</th><th>RFC</th><th>CURP</th><th>NSS</th><th>Ingreso</th><th class="text-right">SD</th><th class="text-right">SBC</th><th>Reg. patronal</th><th>Est.</th></tr></thead>
                            <tbody></tbody></table></div>
                    </div>
                    <div class="tab-pane" id="ncConceptos" role="tabpanel">
                        <div class="table-responsive nc-scroll"><table class="table table-sm table-hover table-striped nc-tabla" id="ncTablaCon">
                            <thead><tr><th>Clave</th><th>Nombre</th><th>Tipo</th><th>SAT</th><th>ISR</th><th class="text-right">Días UMA exentos</th><th>Fórmula (Microsip)</th><th>Activo</th></tr></thead>
                            <tbody></tbody></table></div>
                    </div>
                    <div class="tab-pane" id="ncTarifas" role="tabpanel">
                        <div class="nc-fila mb-2"><label class="mb-0">Año:</label><select class="form-control form-control-sm" id="ncAnio" style="max-width:110px;"></select></div>
                        <div class="row" id="ncTablasTarifa"></div>
                    </div>
                    <div class="tab-pane" id="ncParametros" role="tabpanel">
                        <p class="text-muted" style="font-size:13px;">Cada valor aplica desde su fecha de vigencia. Para el año nuevo agrega un renglón (ej. la UMA nueva desde el 1 de febrero).</p>
                        <div class="nc-fila mb-2">
                            <input type="text" class="form-control form-control-sm" id="npClave" placeholder="Clave (UMA)" style="max-width:190px;">
                            <input type="date" class="form-control form-control-sm" id="npDesde" style="max-width:160px;">
                            <input type="number" step="0.000001" class="form-control form-control-sm" id="npValor" placeholder="Valor" style="max-width:130px;">
                            <input type="text" class="form-control form-control-sm" id="npDesc" placeholder="Descripción" style="max-width:260px;">
                            <button type="button" class="btn btn-success btn-sm" id="npGuardar"><i class="fa fa-save"></i> Guardar</button>
                        </div>
                        <table class="table table-sm table-striped nc-tabla" id="ncTablaPar" style="max-width:850px;">
                            <thead><tr><th>Clave</th><th>Vigente desde</th><th class="text-right">Valor</th><th>Descripción</th></tr></thead><tbody></tbody></table>
                    </div>
                    <div class="tab-pane" id="ncIMSS" role="tabpanel">
                        <table class="table table-sm table-striped nc-tabla" id="ncTablaIMSS" style="max-width:850px;">
                            <thead><tr><th>Ramo</th><th>Base</th><th class="text-right">Trabajador %</th><th class="text-right">Patrón %</th><th>Desde</th></tr></thead><tbody></tbody></table>
                        <p class="text-muted" style="font-size:12px;">Cesantía y vejez del patrón va por la tabla de cesantía (pestaña Tarifas), según el SBC en veces UMA.</p>
                    </div>
                </div></div>
            </div>
        </div>
    </div>
</div>
<style>
#nomcat .nc-fila { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
#nomcat .nc-tabla { font-size:12px; }
#nomcat .nc-tabla td, #nomcat .nc-tabla th { padding:2px 6px; white-space:nowrap; }
#nomcat .nc-scroll { max-height:65vh; overflow:auto; }
#nomcat .nc-expr { max-width:380px; overflow:hidden; text-overflow:ellipsis; font-family:monospace; font-size:11px; }
</style>
<script src="assets/js/nominaCatalogos.js?v=<?php echo filemtime(FCPATH.'assets/js/nominaCatalogos.js'); ?>"></script>
