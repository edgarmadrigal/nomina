<div class="page-wrapper">
    <div class="container-fluid" id="nomcalc">
        <div class="row">
            <div class="col-12">
                <h4 class="card-title"><i class="fa fa-calculator"></i> Cálculo de nómina <span class="badge badge-danger" style="font-size:11px;">Solo administrador</span></h4>
                <p class="text-muted">Etapa 1: el sistema <b>recalcula el ISR y el IMSS</b> de una nómina ya hecha en Microsip (con las mismas percepciones, días y SBC) y muestra en qué empleados no da igual. Sirve para afinar el cálculo hasta que cuadre al centavo antes de dejar Microsip.</p>

                <div class="card"><div class="card-body">
                    <div class="nk-fila">
                        <label class="mb-0">Empresa:</label>
                        <select class="form-control form-control-sm" id="nkEmpresa" style="max-width:260px;"></select>
                        <label class="mb-0">Nómina de Microsip:</label>
                        <select class="form-control form-control-sm" id="nkNomina" style="max-width:330px;"></select>
                        <button type="button" class="btn btn-info btn-sm" id="nkComparar"><i class="fa fa-balance-scale"></i> Calcular y comparar</button>
                        <label class="mb-0 ml-2"><input type="checkbox" id="nkSoloDif" checked> Solo con diferencia</label>
                    </div>
                </div></div>

                <div id="nkResumen" class="row" style="display:none;"></div>

                <div class="card"><div class="card-body">
                    <div class="table-responsive nk-scroll">
                        <table class="table table-sm table-hover table-striped nk-tabla" id="nkTabla">
                            <thead><tr>
                                <th>Núm.</th><th>Nombre</th><th class="text-right">SBC</th><th class="text-right">Días cot.</th><th class="text-right">Gravable</th>
                                <th class="text-right" title="Gravable acumulado del mes de nómina">Acum. mes</th><th class="text-right">Días mes</th>
                                <th class="text-right">ISR tarifa</th><th class="text-right">Subsidio</th><th class="text-right" title="Retenido en las nóminas anteriores del mes">Ya retenido</th>
                                <th class="text-right">ISR sistema</th><th class="text-right">ISR Microsip</th><th class="text-right">Dif.</th>
                                <th class="text-right">IMSS sistema</th><th class="text-right">IMSS Microsip</th><th class="text-right">Dif.</th>
                                <th class="text-right" title="Cuotas del patrón (informativo)">IMSS patrón</th>
                            </tr></thead>
                            <tbody><tr><td colspan="17" class="text-muted text-center">Elige empresa y nómina, y da <b>Calcular y comparar</b>.</td></tr></tbody>
                        </table>
                    </div>
                </div></div>
            </div>
        </div>
    </div>
</div>
<style>
#nomcalc .nk-fila { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
#nomcalc .nk-tabla { font-size:12px; }
#nomcalc .nk-tabla td, #nomcalc .nk-tabla th { padding:2px 6px; white-space:nowrap; }
#nomcalc .nk-tabla td.nk-nombre { max-width:220px; overflow:hidden; text-overflow:ellipsis; }
#nomcalc .nk-scroll { max-height:65vh; overflow:auto; }
#nomcalc .nk-dif { color:#e53935; font-weight:bold; }
#nomcalc .nk-ok { color:#2e7d32; }
</style>
<script src="assets/js/nominaCalculo.js?v=<?php echo filemtime(FCPATH.'assets/js/nominaCalculo.js'); ?>"></script>
