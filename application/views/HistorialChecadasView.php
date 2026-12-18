<div class="page-wrapper">
    <div class="container-fluid" id="histchk">
        <div class="row">
            <div class="col-12">
                <h4 class="card-title"><i class="fa fa-history"></i> Historial de checadas</h4>
                <p class="text-muted">Copia a prueba de cambios de cada checada desde que entra al sistema (bajada del reloj, importada o capturada) y de todo cambio o borrado posterior: quién, cuándo y cómo estaba. Este historial <b>no se puede modificar ni borrar</b>.</p>

                <div class="card"><div class="card-body">
                    <div class="hc-fila">
                        <label class="mb-0">Empresa:</label>
                        <select class="form-control form-control-sm" id="hcPlanta" style="max-width:250px;"></select>
                        <label class="mb-0">Del</label>
                        <input type="date" class="form-control form-control-sm" id="hcDesde" style="max-width:150px;">
                        <label class="mb-0">al</label>
                        <input type="date" class="form-control form-control-sm" id="hcHasta" style="max-width:150px;">
                        <select class="form-control form-control-sm" id="hcPorFecha" style="max-width:190px;">
                            <option value="C">por fecha de la checada</option>
                            <option value="M">por fecha del movimiento</option>
                        </select>
                        <input type="text" class="form-control form-control-sm" id="hcEmpleado" placeholder="Núm. empleado (opcional)" style="max-width:180px;">
                        <select class="form-control form-control-sm" id="hcAccion" style="max-width:150px;">
                            <option value="">Todos los movimientos</option>
                            <option value="A">Altas</option>
                            <option value="C">Cambios</option>
                            <option value="B">Borradas</option>
                            <option value="R">Restauradas</option>
                        </select>
                        <button type="button" class="btn btn-info btn-sm" id="hcConsultar"><i class="fa fa-search"></i> Consultar</button>
                    </div>
                </div></div>

                <div id="hcResumen" class="mb-2" style="display:none;"></div>

                <div class="card"><div class="card-body">
                    <div class="table-responsive hc-scroll">
                        <table class="table table-sm table-hover table-striped hc-tabla" id="hcTabla">
                            <thead><tr><th>Checada</th><th>Empleado</th><th>Reloj / origen</th><th>Movimiento</th><th>Cuándo</th><th>Quién</th><th>Antes</th><th></th></tr></thead>
                            <tbody><tr><td colspan="8" class="text-muted text-center">Elige empresa y fechas, y da <b>Consultar</b>.</td></tr></tbody>
                        </table>
                    </div>
                </div></div>
            </div>
        </div>
    </div>
</div>
<style>
#histchk .hc-fila { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
#histchk .hc-tabla { font-size:12px; }
#histchk .hc-tabla td, #histchk .hc-tabla th { padding:2px 6px; white-space:nowrap; }
#histchk .hc-scroll { max-height:65vh; overflow:auto; }
#histchk .hc-A { color:#2e7d32; } #histchk .hc-C { color:#e65100; } #histchk .hc-B { color:#c62828; font-weight:bold; } #histchk .hc-R { color:#1565c0; font-weight:bold; }
#histchk .hc-chip { display:inline-block; padding:2px 10px; border-radius:12px; background:rgba(127,127,127,.12); margin-right:6px; font-size:13px; }
</style>
<script>var HC_ADMIN = <?php echo !empty($esAdmin) ? 'true' : 'false'; ?>;</script>
<script src="assets/js/historialChecadas.js?v=<?php echo filemtime(FCPATH.'assets/js/historialChecadas.js'); ?>"></script>
