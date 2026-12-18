<?php
// Planes de membresía (tabla planes) y límite de usuarios por clínica.

// Los pacientes se guardan en usuarios_clinicas (roles 5, 8 y 9) pero no entran al sistema:
// no cuentan para el límite del plan ni se listan como usuarios. Usar con el alias "u".
const SIN_PACIENTES = "u.rol_id NOT IN (5, 8, 9)";

// Médicos (ROLES_MEDICOS de HMS, config/roles.php) y resto del personal se limitan por separado
const ES_MEDICO = "u.rol_id IN (2, 6, 7, 12)";
const ES_PERSONAL = "u.rol_id NOT IN (2, 6, 7, 12, 5, 8, 9)";

// Uso y límite de cada clínica. Necesitan los alias "c" (clientes_clinicas) y "p" (planes).
// El límite propio de la clínica manda sobre el del plan; 0 = sin límite (NULL en el resultado).
const USO_MEDICOS = "(SELECT COUNT(*) FROM usuarios_clinicas u WHERE u.clinica_id = c.id AND u.estado = 1 AND " . ES_MEDICO . ")";
const USO_USUARIOS = "(SELECT COUNT(*) FROM usuarios_clinicas u WHERE u.clinica_id = c.id AND u.estado = 1 AND " . ES_PERSONAL . ")";
const LIMITE_MEDICOS = "IF(c.limite_medicos IS NULL, p.max_medicos, NULLIF(c.limite_medicos, 0))";
const LIMITE_USUARIOS = "IF(c.limite_usuarios IS NULL, p.max_usuarios, NULLIF(c.limite_usuarios, 0))";

// Planes indexados por código (Basico, Medio, Alto), en su orden
function obtenerPlanes(PDO $db) {
    return $db->query("SELECT codigo, id, nombre, precio_mensual, max_medicos, max_usuarios FROM planes ORDER BY orden, id")
              ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
}

// Límite del POST: entero desde $min, o null si viene vacío
function limitePost($campo, $etiqueta, $min) {
    $valor = trim((string)($_POST[$campo] ?? ''));
    if ($valor === '') return null;
    if (!ctype_digit($valor) || (int)$valor < $min || (int)$valor > 100000) {
        errorValidacion("$etiqueta debe ser un número entero de $min en adelante, o vacío");
    }
    return (int)$valor;
}

// Uso y límites de una clínica: nombre_clinica, medicos, limite_med, usuarios, limite_usu
function cupoDeClinica(PDO $db, $clinicaId) {
    $stmt = $db->prepare("SELECT c.nombre_clinica, " . USO_MEDICOS . " AS medicos, " . LIMITE_MEDICOS . " AS limite_med, "
        . USO_USUARIOS . " AS usuarios, " . LIMITE_USUARIOS . " AS limite_usu
        FROM clientes_clinicas c LEFT JOIN planes p ON p.codigo = c.plan_contratado WHERE c.id = :id");
    $stmt->execute([":id" => $clinicaId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// true si el rol es de médico
function esRolMedico(PDO $db, $rolId) {
    $stmt = $db->prepare("SELECT " . ES_MEDICO . " FROM (SELECT :rol AS rol_id) u");
    $stmt->execute([":rol" => (int)$rolId]);
    return (bool)$stmt->fetchColumn();
}

// 1234567.5 -> "$ 1.234.568" (pesos, sin decimales)
function formatoPesos($valor) {
    return '$ ' . number_format((float)$valor, 0, ',', '.');
}

// Impide superar el límite de médicos o de usuarios del personal, según el rol que va a ocupar cupo.
// Llamar solo cuando el usuario todavía no cuenta en esa clínica con ese tipo de rol.
function verificarLimiteUsuarios(PDO $db, $clinicaId, $rolId) {
    $c = cupoDeClinica($db, $clinicaId);
    if (!$c) return;
    [$usados, $limite, $que] = esRolMedico($db, $rolId)
        ? [$c["medicos"], $c["limite_med"], "médicos"]
        : [$c["usuarios"], $c["limite_usu"], "usuarios del personal"];
    if ($limite !== null && (int)$usados >= (int)$limite) {
        errorValidacion("La clínica " . $c["nombre_clinica"] . " llegó a su límite: " . (int)$usados . " de " . (int)$limite
            . " $que activos. Cambia el plan, dale un límite propio o desactiva a otro.");
    }
}
