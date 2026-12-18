<?php
$rolRequerido = "superadmin";
include "includes/header.php";
?>
<?php include "includes/menu.php"; ?>

<div id="right-panel" class="right-panel">
<?php include "includes/barra_superior.php"; ?>
    <div class="content">
        <div class="animated fadeIn">
            <div class="row">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header">
                            <strong class="card-title">Diagnósticos (CIE)</strong>
                            <button type="button" class="btn btn-primary btn-sm float-right" id="btnNuevoDiagnostico"><i class="fa fa-plus"></i> Nuevo diagnóstico</button>
                        </div>
                        <div class="card-body">
                            <p class="text-muted small">
                                Este catálogo es común a todas las clínicas: lo que cambies aquí lo ven todas. Un diagnóstico
                                desactivado ya no se puede elegir, pero sigue en las historias donde se usó.
                            </p>
                            <div class="row">
                                <div class="col-md-6 form-group">
                                    <label for="buscarDiagnostico" class="small">Buscar</label>
                                    <input type="search" id="buscarDiagnostico" class="form-control form-control-sm" placeholder="Código o descripción. Ej: E119, diabetes">
                                </div>
                                <div class="col-md-3 form-group">
                                    <label for="filtroEstadoDiagnostico" class="small">Estado</label>
                                    <select id="filtroEstadoDiagnostico" class="form-control form-control-sm">
                                        <option value="">Todos</option>
                                        <option value="1">Activos</option>
                                        <option value="0">Inactivos</option>
                                    </select>
                                </div>
                            </div>
                            <p class="small text-muted" id="resumenDiagnosticos"></p>
                            <table class="table table-striped table-bordered">
                                <thead class="thead-dark">
                                    <tr>
                                        <th>Código</th>
                                        <th>Descripción</th>
                                        <th>Versión</th>
                                        <th>Estado</th>
                                        <th class="text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="tablaDiagnosticos"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div> </div>

<div class="modal fade" id="modalDiagnostico" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="tituloModalDiagnostico">Nuevo diagnóstico</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="formDiagnostico">
                <div class="modal-body">
                    <input type="hidden" id="idDiagnostico" name="idDiagnostico">
                    <div class="form-group">
                        <label for="version">Versión</label>
                        <select id="version" name="version" class="form-control">
                            <option value="CIE-10">CIE-10</option>
                            <option value="CIE-11">CIE-11</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="codigo_cie">Código</label>
                        <input type="text" id="codigo_cie" name="codigo_cie" class="form-control text-uppercase" maxlength="10" placeholder="Ej: E119, I10X (sin punto)" required>
                        <small class="text-muted" id="avisoCodigoUsado">Ya está en historias o fórmulas, por eso el código no se puede cambiar.</small>
                    </div>
                    <div class="form-group">
                        <label for="descripcion">Descripción</label>
                        <textarea id="descripcion" name="descripcion" class="form-control" rows="3" maxlength="255" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$paginaJs = "diagnosticos.js";
include "includes/footer.php";
?>
