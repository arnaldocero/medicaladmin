<?php
// Catálogo de diagnósticos (CIE), común a todas las clínicas. En HMS solo se consulta.
error_reporting(0);
ini_set('display_errors', 0);
header('Content-Type: application/json');

require_once "../includes/sesion.php";
require_once "../includes/csrf.php";
require_once "../includes/validacion.php";
require_once "../includes/bitacora.php";

verificarSesion(["superadmin"], true);

$action = $_POST['action'] ?? $_GET['action'] ?? '';
if ($action !== 'listar') {
    verificarCsrf();
}

const MAX_DIAGNOSTICOS = 200;

function fotoDiagnostico(PDO $db, $id) {
    $stmt = $db->prepare("SELECT codigo_cie, descripcion, version FROM diagnosticos WHERE id = :id");
    $stmt->execute([":id" => $id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Ya está en alguna historia o fórmula: cambiarle el código alteraría documentos firmados y RIPS
function diagnosticoUsado(PDO $db, $id, $codigo) {
    $stmt = $db->prepare("SELECT EXISTS(SELECT 1 FROM historias_clinicas WHERE diagnostico_id = ? OR diagnostico_rel1_id = ? OR diagnostico_rel2_id = ? OR diagnostico_rel3_id = ?)
                              OR EXISTS(SELECT 1 FROM formulas_medicas WHERE diagnostico_cie10 = ?)");
    $stmt->execute([$id, $id, $id, $id, $codigo]);
    return (bool)$stmt->fetchColumn();
}

try {
    $db = Conexion::conectar();

    if ($action == 'listar') {
        $where = ["1 = 1"];
        $params = [];
        $estado = $_GET['estado'] ?? '';
        if ($estado === '1' || $estado === '0') {
            $where[] = "estado = ?";
            $params[] = (int)$estado;
        }
        $buscar = trim((string)($_GET['buscar'] ?? ''));
        if ($buscar !== '') {
            $where[] = "(codigo_cie LIKE ? OR descripcion LIKE ?)";
            $texto = addcslashes($buscar, '%_\\');
            array_push($params, "$texto%", "%$texto%");
        }
        $filtro = implode(" AND ", $where);

        $stmt = $db->prepare("SELECT COUNT(*) FROM diagnosticos WHERE $filtro");
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();
        $stmt = $db->prepare("SELECT id, codigo_cie, descripcion, version, estado FROM diagnosticos WHERE $filtro ORDER BY codigo_cie LIMIT " . MAX_DIAGNOSTICOS);
        $stmt->execute($params);
        echo json_encode(["total" => $total, "filas" => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    if ($action == 'obtener') {
        $id = idPost('id');
        $d = $id ? fotoDiagnostico($db, $id) : null;
        if (!$d) errorValidacion("El diagnóstico no existe");
        echo json_encode(["status" => "success", "id" => $id, "usado" => diagnosticoUsado($db, $id, $d["codigo_cie"])] + $d);
        exit;
    }

    if ($action == 'guardar') {
        $id = idPost('idDiagnostico');
        $antes = $id ? fotoDiagnostico($db, $id) : null;
        if ($id && !$antes) errorValidacion("El diagnóstico no existe");

        $version = $_POST['version'] ?? '';
        if (!in_array($version, ['CIE-10', 'CIE-11'], true)) errorValidacion("La versión no es válida");
        $codigo = strtoupper(textoPost('codigo_cie', 'El código', 10));
        $descripcion = textoPost('descripcion', 'La descripción', 255);

        if (!$antes || $codigo !== $antes["codigo_cie"]) {
            // El RIPS recibe los códigos CIE-10 sin punto (E119, I10X)
            if ($version === 'CIE-10' && !preg_match('/^[A-Z][0-9]{2}[0-9X]$/', $codigo)) {
                errorValidacion("El código CIE-10 es una letra, dos números y un número o X, sin punto. Ej: E119, I10X");
            }
            if ($version === 'CIE-11' && !preg_match('/^[A-Z0-9.]{4,10}$/', $codigo)) errorValidacion("El código CIE-11 no es válido");
            if ($antes && diagnosticoUsado($db, $id, $antes["codigo_cie"])) {
                errorValidacion("El código " . $antes["codigo_cie"] . " ya está en historias o fórmulas: no se puede cambiar. Desactívalo y crea el correcto.");
            }
        }

        if ($id) {
            $db->prepare("UPDATE diagnosticos SET codigo_cie = ?, descripcion = ?, version = ? WHERE id = ?")->execute([$codigo, $descripcion, $version, $id]);
        } else {
            $db->prepare("INSERT INTO diagnosticos (codigo_cie, descripcion, version, estado) VALUES (?, ?, ?, 1)")->execute([$codigo, $descripcion, $version]);
            $id = (int)$db->lastInsertId();
        }
        $cambios = cambiosEntre($antes, fotoDiagnostico($db, $id));
        if ($cambios) registrarBitacora($db, $antes ? "editar" : "crear", "diagnostico", $id, ($antes ? "Editó" : "Creó") . " el diagnóstico $codigo", $cambios);
        echo json_encode(["status" => "success"]);
        exit;
    }

    if ($action == 'cambiar_estado') {
        $id = idPost('id');
        $d = $id ? fotoDiagnostico($db, $id) : null;
        if (!$d) errorValidacion("El diagnóstico no existe");
        $nuevo = $_POST['estado'] ?? '';
        if ($nuevo !== '0' && $nuevo !== '1') errorValidacion("Estado no válido");

        $stmt = $db->prepare("UPDATE diagnosticos SET estado = ? WHERE id = ? AND estado <> ?");
        $stmt->execute([$nuevo, $id, $nuevo]);
        if ($stmt->rowCount()) {
            registrarBitacora($db, $nuevo ? "activar" : "desactivar", "diagnostico", $id, ($nuevo ? "Reactivó" : "Desactivó") . " el diagnóstico " . $d["codigo_cie"]);
        }
        echo json_encode(["status" => "success"]);
        exit;
    }

    echo json_encode(["status" => "error", "message" => "Acción no válida"]);
} catch (Exception $e) {
    if (esDuplicado($e)) errorValidacion("Ese código ya existe en el catálogo");
    error_log("diagnosticos_ajax: " . $e->getMessage());
    echo json_encode(["status" => "error", "message" => "Error al procesar la solicitud"]);
}
