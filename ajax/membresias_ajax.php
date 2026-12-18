<?php
error_reporting(0);
ini_set('display_errors', 0);
header('Content-Type: application/json');

require_once "../includes/sesion.php";
require_once "../includes/csrf.php";
require_once "../includes/validacion.php";
require_once "../includes/bitacora.php";
require_once "../includes/planes.php";
require_once "../includes/correo.php";
require_once "../includes/clinicas.php";

verificarSesion(["superadmin"], true);

// Datos de una clínica para la bitácora
function fotoClinica(PDO $db, $id) {
    $stmt = $db->prepare("SELECT nit_empresa, nombre_clinica, representante_legal, telefono, email_contacto,
            plan_contratado, modo_facturacion, modulos_inactivos, limite_medicos, limite_usuarios, fecha_activacion, fecha_vencimiento
        FROM clientes_clinicas WHERE id = :id");
    $stmt->execute([":id" => $id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Todo lo que no sea listar modifica o lee datos concretos: solo por POST con token CSRF
if ($action !== 'listar') {
    verificarCsrf();
}

try {
    $db = Conexion::conectar();

    if ($action == 'listar') {
        // Filtro de estado: 1 = activas (por defecto), 0 = inactivas, todas
        $estado = $_GET['estado'] ?? '1';
        $where = ($estado === '1' || $estado === '0') ? "WHERE c.estado = " . (int)$estado : "";

        // Con el nombre del plan y el uso y límite de médicos y de usuarios de cada clínica
        $stmt = $db->prepare("SELECT c.*, p.nombre AS plan_nombre,
                " . USO_MEDICOS . " AS medicos, " . LIMITE_MEDICOS . " AS limite_med,
                " . USO_USUARIOS . " AS usuarios, " . LIMITE_USUARIOS . " AS limite_usu,
                DATEDIFF(c.fecha_vencimiento, CURDATE()) AS dias
            FROM clientes_clinicas c
            LEFT JOIN planes p ON p.codigo = c.plan_contratado
            $where ORDER BY c.estado DESC, c.id DESC");
        $stmt->execute();
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }

    if ($action == 'guardar') {
        $id = idPost('idCliente');

        $nit = textoPost('nit_empresa', 'El NIT', 20);
        if (!preg_match('/^[0-9A-Za-z.\- ]+$/', $nit)) errorValidacion("El NIT solo admite números, letras, puntos y guiones");
        $telefono = textoPost('telefono', 'El teléfono', 20, false);
        if ($telefono !== '' && !preg_match('/^[0-9+\-() ]+$/', $telefono)) errorValidacion("El teléfono solo admite números, espacios y + - ( )");
        $plan = $_POST['plan_contratado'] ?? '';
        $planes = obtenerPlanes($db);
        if (!isset($planes[$plan])) errorValidacion("Plan no válido");

        $activacion = fechaPost('fecha_activacion', 'La fecha de activación');
        $vencimiento = fechaPost('fecha_vencimiento', 'La fecha de vencimiento');
        if ($vencimiento <= $activacion) errorValidacion("La fecha de vencimiento debe ser posterior a la de activación");

        $configHms = configuracionPost();
        $datos = [
            ":nit" => $nit,
            ":nom" => textoPost('nombre_clinica', 'El nombre de la clínica', 200),
            ":rep" => textoPost('representante_legal', 'El representante legal', 150, false),
            ":tel" => $telefono,
            ":ema" => emailPost('email_contacto', 'El email de contacto', false),
            ":pla" => $plan,
            ":f_a" => $activacion,
            ":f_v" => $vencimiento,
            ":modo" => $configHms['modo'],
            ":inac" => $configHms['inactivos'],
            ":lmed" => limitePost('limite_medicos', 'El límite propio de médicos', 0),
            ":lusu" => limitePost('limite_usuarios', 'El límite propio de usuarios', 0)
        ];
        // Una clínica nueva se crea lista para entrar: con su sede y su administrador
        $alta = $id === null ? datosAltaPost($db, $datos[":nom"]) : null;

        $antes = $id !== null ? fotoClinica($db, $id) : null;

        if ($id !== null) {
            // EDITAR
            $sql = "UPDATE clientes_clinicas SET nit_empresa=:nit, nombre_clinica=:nom, representante_legal=:rep,
                    telefono=:tel, email_contacto=:ema, plan_contratado=:pla, fecha_activacion=:f_a,
                    fecha_vencimiento=:f_v, modo_facturacion=:modo, modulos_inactivos=:inac,
                    limite_medicos=:lmed, limite_usuarios=:lusu WHERE id=:id";
            $stmt = $db->prepare($sql);
            $stmt->bindValue(":id", $id, PDO::PARAM_INT);
        } else {
            // NUEVO
            $sql = "INSERT INTO clientes_clinicas (nit_empresa, nombre_clinica, representante_legal, telefono,
                    email_contacto, plan_contratado, fecha_activacion, fecha_vencimiento, modo_facturacion, modulos_inactivos,
                    limite_medicos, limite_usuarios, estado)
                    VALUES (:nit, :nom, :rep, :tel, :ema, :pla, :f_a, :f_v, :modo, :inac, :lmed, :lusu, 1)";
            $stmt = $db->prepare($sql);
        }

        foreach ($datos as $key => $val) {
            $stmt->bindValue($key, $val);
        }

        $adminId = null;
        $db->beginTransaction();
        try {
            $stmt->execute();
            $idGuardado = $id ?? (int)$db->lastInsertId();
            if ($alta) {
                $adminId = completarAltaClinica($db, $idGuardado, $alta, ['nit' => $nit, 'telefono' => $telefono, 'email' => $datos[":ema"]]);
            }
            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            if (esDuplicado($e)) errorValidacion("Ya existe una clínica con ese NIT (puede estar inactiva)");
            throw $e;
        }

        $cambios = cambiosEntre($antes, fotoClinica($db, $idGuardado));
        $etiqueta = $datos[":nom"] . " (NIT " . $nit . ")";
        if ($id === null) {
            registrarBitacora($db, "crear", "clinica", $idGuardado, "Creó la clínica $etiqueta", $cambios);
        } elseif ($cambios) {
            registrarBitacora($db, "editar", "clinica", $idGuardado, "Editó la clínica $etiqueta", $cambios);
            if (isset($cambios["modo_facturacion"]) || isset($cambios["modulos_inactivos"])) {
                auditarEnClinica($db, $idGuardado, "Configuración del proveedor: facturación " . MODOS_FACTURACION[$configHms['modo']]
                    . "; módulos apagados: " . ($configHms['inactivos'] ?? 'ninguno'));
            }
        }

        // Si la clínica ya supera sus límites, se avisa (no se desactiva a nadie)
        $aviso = null;
        if ($id !== null) {
            $c = cupoDeClinica($db, $idGuardado);
            $excesos = [];
            if ($c["limite_med"] !== null && (int)$c["medicos"] > (int)$c["limite_med"]) $excesos[] = (int)$c["medicos"] . " médicos activos (límite " . (int)$c["limite_med"] . ")";
            if ($c["limite_usu"] !== null && (int)$c["usuarios"] > (int)$c["limite_usu"]) $excesos[] = (int)$c["usuarios"] . " usuarios activos (límite " . (int)$c["limite_usu"] . ")";
            if ($excesos) $aviso = "La clínica tiene " . implode(" y ", $excesos) . ". No se desactiva a nadie, pero no podrá agregar más hasta bajar de ese número.";
        }

        $respuesta = ["status" => "success", "aviso" => $aviso];
        if ($adminId !== null) {
            registrarBitacora($db, "crear", "usuario_clinica", $adminId, "Creó el administrador " . $alta['admin_usuario'] . " de la clínica $etiqueta");
            auditarEnClinica($db, $idGuardado, "El proveedor creó la clínica, su sede {$alta['sede_nombre']} y el administrador {$alta['admin_nombre']}");
            $enlace = crearEnlaceAcceso($db, $adminId);
            $respuesta += ["nueva" => true, "usuario" => $alta['admin_usuario'], "enlace" => $enlace, "dias" => DIAS_ENLACE_ACCESO,
                "enviado" => ($_POST['enviar_acceso'] ?? '') === '1'
                    && enviarEnlaceAcceso($alta['admin_email'], $alta['admin_nombre'], $alta['admin_usuario'], $datos[":nom"], $enlace)];
        }
        echo json_encode($respuesta);
        exit;
    }

    // Renovar: suma meses desde el vencimiento actual, o desde hoy si ya venció
    if ($action == 'renovar') {
        $id = idPost('id');
        if ($id === null) errorValidacion("Identificador no válido");
        $meses = $_POST['meses'] ?? '';
        if (!in_array($meses, ['1', '3', '6', '12'], true)) errorValidacion("Periodo no válido");
        $antes = fotoClinica($db, $id);
        if (!$antes) errorValidacion("La clínica no existe");

        $db->prepare("UPDATE clientes_clinicas SET fecha_vencimiento = GREATEST(COALESCE(fecha_vencimiento, CURDATE()), CURDATE()) + INTERVAL " . (int)$meses . " MONTH WHERE id = :id")
           ->execute([":id" => $id]);
        $despues = fotoClinica($db, $id);
        registrarBitacora($db, "editar", "clinica", $id, "Renovó por $meses mes(es) la clínica " . $antes["nombre_clinica"] . " (NIT " . $antes["nit_empresa"] . ")",
            cambiosEntre($antes, $despues));
        echo json_encode(["status" => "success", "fecha" => $despues["fecha_vencimiento"]]);
        exit;
    }

    if ($action == 'obtener') {
        $stmt = $db->prepare("SELECT * FROM clientes_clinicas WHERE id = :id");
        $stmt->bindValue(":id", idPost('id'), PDO::PARAM_INT);
        $stmt->execute();
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
        exit;
    }

    // Suspender / reactivar: HMS cierra la sesión de los usuarios de una clínica suspendida en menos
    // de un minuto y no los deja entrar. La clínica nunca se borra: sus usuarios, pacientes,
    // historias clínicas, facturas, etc. dependen de ella.
    if ($action == 'cambiar_estado') {
        $id = idPost('id');
        if ($id === null) errorValidacion("Identificador no válido");
        $nuevo = $_POST['estado'] ?? '';
        if ($nuevo !== '0' && $nuevo !== '1') errorValidacion("Estado no válido");
        $nuevo = (int)$nuevo;

        $antes = fotoClinica($db, $id);
        if (!$antes) errorValidacion("La clínica no existe");

        $stmt = $db->prepare("UPDATE clientes_clinicas SET estado = :nuevo WHERE id = :id AND estado <> :nuevo2");
        $stmt->execute([":nuevo" => $nuevo, ":id" => $id, ":nuevo2" => $nuevo]);
        if ($stmt->rowCount() > 0) {
            registrarBitacora($db, $nuevo ? "activar" : "desactivar", "clinica", $id,
                ($nuevo ? "Reactivó" : "Suspendió") . " la clínica " . $antes["nombre_clinica"] . " (NIT " . $antes["nit_empresa"] . ")",
                ["estado" => ["antes" => $nuevo ? "Suspendida" : "Activa", "despues" => $nuevo ? "Activa" : "Suspendida"]]);
            auditarEnClinica($db, $id, $nuevo ? "El proveedor reactivó la clínica" : "El proveedor suspendió la clínica");
        }

        // Al reactivar se avisa si la membresía ya venció
        $aviso = null;
        if ($nuevo === 1 && $antes["fecha_vencimiento"] < $db->query("SELECT CURDATE()")->fetchColumn()) {
            $aviso = "La clínica está activa de nuevo, pero su membresía venció el " . $antes["fecha_vencimiento"]
                   . ". Sus usuarios no podrán entrar hasta que la renueves.";
        }
        echo json_encode(["status" => "success", "aviso" => $aviso]);
        exit;
    }

    echo json_encode(["status" => "error", "message" => "Acción no válida"]);
} catch (Exception $e) {
    error_log("membresias_ajax: " . $e->getMessage());
    echo json_encode(["status" => "error", "message" => "Error al procesar la solicitud"]);
}
