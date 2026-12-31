<div class="page-wrapper">
    <div class="container-fluid" id="nomcalc">
        <div class="row">
            <div class="col-12">
                <h4 class="card-title"><i class="fa fa-calculator"></i> Cálculo de nómina <span class="badge badge-danger" style="font-size:11px;">Solo administrador</span></h4>
                <p class="text-muted">El sistema recalcula una nómina ya hecha en Microsip y muestra en qué empleados no da igual, para afinar el cálculo hasta que cuadre al centavo antes de dejar Microsip.
                    Con <b>Entradas: las del sistema</b>, los días, vacaciones, faltas, horas extra y premios salen del TXT de excepciones que genera el sistema, los conceptos periódicos y préstamos de lo que cada empleado tiene asignado en Microsip, y se marca qué entrada se cambió o capturó a mano en Microsip.
                    <b>Calcular y comparar</b>: solo ISR e IMSS (con las percepciones de Microsip). <b>Cálculo completo</b>: con las mismas entradas que recibió Microsip (días, faltas, vacaciones, horas extra, conceptos asignados e importes capturados) calcula todos los conceptos, exentos, bases del IMSS, ISR y neto.</p>

                <div class="card"><div class="card-body">
                    <div class="nk-fila">
                        <label class="mb-0">Empresa:</label>
                        <select class="form-control form-control-sm" id="nkEmpresa" style="max-width:260px;"></select>
                        <label class="mb-0">Nómina de Microsip:</label>
                        <select class="form-control form-control-sm" id="nkNomina" style="max-width:330px;"></select>
                        <button type="button" class="btn btn-info btn-sm" id="nkComparar"><i class="fa fa-balance-scale"></i> Calcular y comparar</button>
                        <button type="button" class="btn btn-success btn-sm" id="nkCompleto"><i class="fa fa-list-alt"></i> Cálculo completo</button>
                        <button type="button" class="btn btn-warning btn-sm" id="nkProyectada" title="La semana siguiente a la última nómina de Microsip, calculada solo con lo del sistema: TXT de excepciones, ajustes de la semana y asignaciones"><i class="fa fa-forward"></i> Nómina proyectada</button>
                        <label class="mb-0 ml-2" title="De dónde salen días, vacaciones, faltas, horas extra y premios en el cálculo completo">Entradas:</label>
                        <select class="form-control form-control-sm" id="nkFuente" style="max-width:250px;">
                            <option value="microsip">Las que usó Microsip</option>
                            <option value="sistema">Las del sistema (TXT de excepciones)</option>
                        </select>
                        <label class="mb-0 ml-2"><input type="checkbox" id="nkSoloDif" checked> Solo con diferencia</label>
                        <button type="button" class="btn btn-primary btn-sm ml-auto" id="nkGuardar" title="Calcula con las entradas elegidas y guarda la nómina en el sistema (si ya estaba guardada y sigue abierta, la reemplaza)"><i class="fa fa-save"></i> Guardar nómina</button>
                    </div>
                </div></div>

                <div class="card" id="nkCardGuardadas" style="display:none;"><div class="card-body py-2">
                    <h5 class="mb-1">Nóminas guardadas en el sistema</h5>
                    <div class="table-responsive" style="max-height:240px; overflow:auto;">
                        <table class="table table-sm table-hover nk-tabla" id="nkGuardadas">
                            <thead><tr><th>Periodo</th><th>Pago</th><th>Entradas</th><th class="text-right">Empleados</th><th class="text-right" title="Empleados que dieron igual que Microsip al guardar">Iguales a Microsip</th>
                                <th class="text-right">Neto sistema</th><th class="text-right">Neto Microsip</th><th>Estatus</th><th>Guardó</th><th></th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div></div>

                <div id="nkResumen" class="row" style="display:none;"></div>

                <div class="card" id="nkCardCompleto" style="display:none;"><div class="card-body">
                    <div class="row">
                        <div class="col-lg-6">
                            <h5>Por concepto</h5>
                            <div class="table-responsive nk-scroll">
                                <table class="table table-sm table-hover table-striped nk-tabla" id="nkConceptos">
                                    <thead><tr><th>Clave</th><th>Concepto</th><th title="calculado = lo calcula el sistema; capturado = importe capturado (entrada); microsip = aún se toma de Microsip">Origen</th>
                                        <th class="text-right">Iguales</th><th class="text-right">Sistema</th><th class="text-right">Microsip</th><th class="text-right">Dif.</th></tr></thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <h5>Empleados con diferencia</h5>
                            <div class="table-responsive nk-scroll">
                                <table class="table table-sm table-hover table-striped nk-tabla" id="nkEmpDif">
                                    <thead><tr><th>Núm.</th><th>Nombre</th><th>Concepto</th><th class="text-right">Sistema</th><th class="text-right">Microsip</th><th class="text-right">Dif.</th></tr></thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div></div>

                <div class="card" id="nkCardProy" style="display:none;"><div class="card-body">
                    <div class="row">
                        <div class="col-lg-4">
                            <h5>Por concepto</h5>
                            <div class="table-responsive nk-scroll">
                                <table class="table table-sm table-hover table-striped nk-tabla" id="nkProyConceptos">
                                    <thead><tr><th>Clave</th><th>Concepto</th><th class="text-right">Importe</th></tr></thead><tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="col-lg-8">
                            <h5>Por empleado <small class="text-muted">(clic en el renglón para ver sus conceptos)</small></h5>
                            <div class="table-responsive nk-scroll">
                                <table class="table table-sm table-hover table-striped nk-tabla" id="nkProyEmp">
                                    <thead><tr><th>Núm.</th><th>Nombre</th><th class="text-right">SD</th><th class="text-right">Días</th><th class="text-right">Vac.</th><th class="text-right">Faltas</th><th class="text-right">H. extra</th>
                                        <th class="text-right">Percepciones</th><th class="text-right">Retenciones</th><th class="text-right">Neto</th></tr></thead><tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div></div>

                <div class="card" id="nkCardEntradas" style="display:none;"><div class="card-body">
                    <h5>Entradas distintas entre el sistema y Microsip</h5>
                    <div class="table-responsive nk-scroll">
                        <table class="table table-sm table-hover table-striped nk-tabla" id="nkEntradas">
                            <thead><tr><th>Núm.</th><th>Nombre</th><th>Excepción en Microsip</th><th>Entrada</th><th class="text-right">Sistema</th><th class="text-right">Microsip</th><th class="text-right">Neto sistema</th><th class="text-right">Neto Microsip</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div></div>

                <div class="card" id="nkCardIsr"><div class="card-body">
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
