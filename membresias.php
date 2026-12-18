<?php
$rolRequerido = "superadmin";
include "includes/header.php";
?>
<?php include "includes/menu.php"; ?>
<?php
require_once "includes/planes.php";
require_once "includes/clinicas.php";
$planes = obtenerPlanes(Conexion::conectar());
?>

<div id="right-panel" class="right-panel">
<?php include "includes/barra_superior.php"; ?>
    <div class="content">
        <div class="animated fadeIn">
            <div class="row">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <strong class="card-title">Clientes / Clínicas Contratadas</strong>
                            <button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#modalClinica" onclick="limpiarClinica()">
                                <i class="fa fa-plus"></i> Registrar Clínica
                            </button>
                        </div>
                        <div class="card-body">
                            <div class="form-row mb-3">
                                <div class="col-sm-6 col-lg-3">
                                    <label for="filtroEstadoClinica" class="small mb-1">Estado</label>
                                    <select id="filtroEstadoClinica" class="form-control form-control-sm">
                                        <option value="1">Activas</option>
                                        <option value="0">Suspendidas</option>
                                        <option value="todas">Todas</option>
                                    </select>
                                </div>
                            </div>
                            <table class="table table-striped table-bordered">
                                <thead class="thead-dark">
                                    <tr>
                                        <th>NIT / Clínica</th>
                                        <th>Representante</th>
                                        <th>Plan</th>
                                        <th>Médicos / Usuarios</th>
                                        <th>Configuración</th>
                                        <th>Vencimiento</th>
                                        <th class="text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="tablaClinicas"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalClinica" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Nueva Clínica</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="formClinica">
                <div class="modal-body">
                    <input type="hidden" id="idCliente" name="idCliente">
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label>NIT Empresa</label>
                            <input type="text" name="nit_empresa" id="nit_empresa" class="form-control" required>
                        </div>
                        <div class="col-md-8 form-group">
                            <label>Nombre de la Clínica</label>
                            <input type="text" name="nombre_clinica" id="nombre_clinica" class="form-control" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>Representante Legal</label>
                            <input type="text" name="representante_legal" id="representante_legal" class="form-control">
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Teléfono</label>
                            <input type="text" name="telefono" id="telefono" class="form-control">
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Email Contacto</label>
                            <input type="email" name="email_contacto" id="email_contacto" class="form-control">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label>Plan Contratado</label>
                            <select name="plan_contratado" id="plan_contratado" class="form-control">
                                <?php foreach ($planes as $codigo => $p): ?>
                                <option value="<?php echo htmlspecialchars($codigo, ENT_QUOTES, "UTF-8"); ?>" data-medicos="<?php echo $p["max_medicos"] ?? "sin límite"; ?>" data-usuarios="<?php echo $p["max_usuarios"] ?? "sin límite"; ?>"><?php echo htmlspecialchars($p["nombre"], ENT_QUOTES, "UTF-8") . " — " . formatoPesos($p["precio_mensual"]) . "/mes"; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>Fecha Activación</label>
                            <input type="date" name="fecha_activacion" id="fecha_activacion" class="form-control" required>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>Fecha Vencimiento</label>
                            <input type="date" name="fecha_vencimiento" id="fecha_vencimiento" class="form-control" required>
                        </div>
                    </div>

                    <h6 class="border-top pt-3 mt-1"><i class="fa fa-users"></i> Límites</h6>
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label for="limite_medicos">Médicos</label>
                            <input type="number" name="limite_medicos" id="limite_medicos" class="form-control" min="0" step="1">
                        </div>
                        <div class="col-md-4 form-group">
                            <label for="limite_usuarios">Usuarios</label>
                            <input type="number" name="limite_usuarios" id="limite_usuarios" class="form-control" min="0" step="1">
                        </div>
                        <div class="col-md-4 form-group small text-muted align-self-center mb-0">
                            Vacío = el de su plan. 0 = sin límite. Los usuarios son el personal que no es médico, incluido el administrador.
                        </div>
                    </div>

                    <h6 class="border-top pt-3 mt-1"><i class="fa fa-sliders"></i> Configuración en HMS</h6>
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label for="modo_facturacion">Facturación</label>
                            <select name="modo_facturacion" id="modo_facturacion" class="form-control">
                                <?php foreach (MODOS_FACTURACION as $clave => $nombre): ?>
                                <option value="<?php echo $clave; ?>"><?php echo htmlspecialchars($nombre, ENT_QUOTES, "UTF-8"); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-8 form-group">
                            <label class="d-block">Módulos encendidos</label>
                            <?php foreach (MODULOS_HMS as $clave => $nombre): ?>
                            <div class="custom-control custom-switch">
                                <input type="checkbox" class="custom-control-input" name="modulos[]" value="<?php echo $clave; ?>" id="mod_<?php echo $clave; ?>" checked>
                                <label class="custom-control-label" for="mod_<?php echo $clave; ?>"><?php echo htmlspecialchars($nombre, ENT_QUOTES, "UTF-8"); ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <fieldset id="bloqueAlta">
                        <h6 class="border-top pt-3 mt-1"><i class="fa fa-map-marker"></i> Primera sede</h6>
                        <div class="row">
                            <div class="col-md-6 form-group">
                                <label for="sede_nombre">Nombre de la sede</label>
                                <input type="text" name="sede_nombre" id="sede_nombre" class="form-control" maxlength="150" placeholder="Vacío = el nombre de la clínica">
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="sede_ciudad">Ciudad</label>
                                <input type="text" name="sede_ciudad" id="sede_ciudad" class="form-control" maxlength="50" required>
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="sede_direccion">Dirección</label>
                                <input type="text" name="sede_direccion" id="sede_direccion" class="form-control" maxlength="250">
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="sede_habilitacion">Código de habilitación REPS <small class="text-muted">(12 dígitos, opcional)</small></label>
                                <input type="text" name="sede_habilitacion" id="sede_habilitacion" class="form-control" maxlength="20" inputmode="numeric">
                            </div>
                        </div>
                        <h6 class="border-top pt-3 mt-1"><i class="fa fa-user"></i> Administrador de la clínica</h6>
                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label for="admin_nombre">Nombre</label>
                                <input type="text" name="admin_nombre" id="admin_nombre" class="form-control" maxlength="150" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="admin_usuario">Usuario</label>
                                <input type="text" name="admin_usuario" id="admin_usuario" class="form-control" maxlength="50" pattern="[A-Za-z0-9._\-]{3,50}" title="Mínimo 3: letras, números, punto, guion o guion bajo" autocomplete="off" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="admin_email">Email</label>
                                <input type="email" name="admin_email" id="admin_email" class="form-control" maxlength="100" required>
                            </div>
                        </div>
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input" name="enviar_acceso" value="1" id="enviar_acceso" checked>
                            <label class="custom-control-label" for="enviar_acceso">Enviarle por correo el enlace para crear su contraseña</label>
                        </div>
                    </fieldset>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Guardar Clínica</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$paginaJs = "membresias.js";
include "includes/footer.php";
?>