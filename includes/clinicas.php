<?php
// Configuración de las clínicas en HMS (modo de facturación y módulos), alta completa de una
// clínica nueva y enlaces de acceso para que cada usuario cree su propia contraseña.

// Deben coincidir con CLINICA_MODULOS y CLINICA_MODOS_FACTURACION de HMS (config/clinica.php).
// "eps" y "particular" no están aquí porque los decide el modo de facturación.
const MODULOS_HMS = [
    'caja'                => 'Arqueo de caja (abrir caja para poder cobrar)',
    'avisos_citas'        => 'Avisos de citas al paciente por correo',
    'farmacia'            => 'Farmacia (inventario, fórmulas y despacho)',
    'inventario'          => 'Inventario de artículos',
    'rips'                => 'RIPS en JSON',
    'factura_electronica' => 'Factura electrónica DIAN',
];
const MODOS_FACTURACION = [
    'mixto'      => 'Particular y EPS',
    'particular' => 'Solo particular',
    'eps'        => 'Solo EPS',
];

const ROL_ADMIN_CLINICA = 1;
const DIAS_ENLACE_ACCESO = 3;

// Modo de facturación y módulos apagados que llegan del formulario.
// El formulario envía los módulos ENCENDIDOS (modulos[]); en la base se guardan los apagados.
function configuracionPost() {
    $modo = $_POST['modo_facturacion'] ?? '';
    if (!is_string($modo) || !isset(MODOS_FACTURACION[$modo])) errorValidacion("Modo de facturación no válido");
    $activos = (array)($_POST['modulos'] ?? []);
    foreach ($activos as $m) {
        if (!is_string($m) || !isset(MODULOS_HMS[$m])) errorValidacion("Módulo no válido");
    }
    $apagados = array_values(array_diff(array_keys(MODULOS_HMS), $activos));
    return ['modo' => $modo, 'inactivos' => $apagados ? implode(',', $apagados) : null];
}

// Datos de la primera sede y del administrador de una clínica nueva, ya validados
function datosAltaPost(PDO $db, $nombreClinica) {
    $usuario = textoPost('admin_usuario', 'El usuario del administrador', 50);
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $usuario)) {
        errorValidacion("El usuario del administrador debe tener al menos 3 caracteres: letras, números, punto, guion o guion bajo");
    }
    $email = emailPost('admin_email', 'El email del administrador');
    $habilitacion = preg_replace('/\D/', '', (string)($_POST['sede_habilitacion'] ?? ''));
    if ($habilitacion !== '' && strlen($habilitacion) !== 12) {
        errorValidacion("El código de habilitación REPS debe tener 12 dígitos");
    }

    // En HMS se entra con el usuario o con el email: ninguno puede repetirse entre el personal activo
    $stmt = $db->prepare("SELECT usuario, email FROM usuarios_clinicas u
        WHERE u.estado = 1 AND " . SIN_PACIENTES . " AND (u.usuario IN (:a, :b) OR u.email IN (:c, :d)) LIMIT 1");
    $stmt->execute([":a" => $usuario, ":b" => $email, ":c" => $usuario, ":d" => $email]);
    if ($otro = $stmt->fetch(PDO::FETCH_ASSOC)) {
        errorValidacion(strcasecmp((string)$otro["email"], $email) === 0
            ? "Ese email ya lo usa otro usuario de HMS. El administrador necesita uno propio."
            : "Ya existe un usuario activo con ese nombre de usuario");
    }

    return [
        'sede_nombre'       => textoPost('sede_nombre', 'El nombre de la sede', 150, false) ?: mb_substr($nombreClinica, 0, 150),
        'sede_ciudad'       => textoPost('sede_ciudad', 'El campo Ciudad de la sede', 50),
        'sede_direccion'    => textoPost('sede_direccion', 'El campo Dirección de la sede', 250, false),
        'sede_habilitacion' => $habilitacion ?: null,
        'admin_nombre'      => textoPost('admin_nombre', 'El nombre del administrador', 150),
        'admin_usuario'     => $usuario,
        'admin_email'       => $email,
    ];
}

// Deja la clínica lista para entrar: primera sede, formato de historia predeterminado y administrador.
// Se llama dentro de una transacción. Devuelve el id del administrador.
function completarAltaClinica(PDO $db, $clinicaId, array $alta, array $contacto) {
    $db->prepare("INSERT INTO centros_medicos (clinica_id, nombre_centro, nit, codigo_habilitacion, telefono, email, direccion, ciudad, estado)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)")
       ->execute([$clinicaId, $alta['sede_nombre'], $contacto['nit'], $alta['sede_habilitacion'], $contacto['telefono'] ?: null,
                  $contacto['email'] ?: null, $alta['sede_direccion'], $alta['sede_ciudad']]);
    $sedeId = (int)$db->lastInsertId();

    // Sin un formato predeterminado los médicos no pueden abrir historias clínicas
    $db->prepare("INSERT INTO formatos_historia (clinica_id, nombre, descripcion, secciones, es_predeterminado, estado, created_at)
                  VALUES (?, 'Historia Clínica General', 'Consulta general', ?, 1, 1, NOW())")
       ->execute([$clinicaId, json_encode(['signos_vitales', 'examen_fisico', 'plan_formula', 'anexos'])]);

    // Contraseña aleatoria que nadie conoce: el administrador crea la suya con el enlace de acceso
    $db->prepare("INSERT INTO usuarios_clinicas (clinica_id, nombre, usuario, email, password, rol_id, estado) VALUES (?, ?, ?, ?, ?, ?, 1)")
       ->execute([$clinicaId, $alta['admin_nombre'], $alta['admin_usuario'], $alta['admin_email'],
                  password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), ROL_ADMIN_CLINICA]);
    $adminId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO asignacion_centros (clinica_id, usuario_id, centro_id) VALUES (?, ?, ?)")
       ->execute([$clinicaId, $adminId, $sedeId]);
    return $adminId;
}

// URL de HMS. Si config.php no define 'hms_url' se deduce de la del panel: HMSadmin → HMS, Medicaladmin → Medical
function urlHms() {
    $url = rtrim((string)config('hms_url', ''), '/');
    return $url !== '' ? $url : preg_replace('#admin$#i', '', urlBase());
}

// Enlace de un solo uso para que el usuario cree su contraseña (usa restablecer_password.php de HMS).
// En la base solo se guarda el hash. Un enlace nuevo invalida el anterior.
function crearEnlaceAcceso(PDO $db, $usuarioId) {
    $token = bin2hex(random_bytes(32));
    $db->prepare("UPDATE usuarios_clinicas SET token_recuperacion = ?, expira_recuperacion = NOW() + INTERVAL " . DIAS_ENLACE_ACCESO . " DAY WHERE id = ?")
       ->execute([hash('sha256', $token), $usuarioId]);
    return urlHms() . "/restablecer_password.php?token=" . $token;
}

function enviarEnlaceAcceso($email, $nombre, $usuario, $clinica, $enlace) {
    $h = fn($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
    return enviarCorreo($email, "Acceso al sistema: $clinica", "
        <p>Hola " . $h($nombre) . ",</p>
        <p>Este es tu acceso al sistema de <b>" . $h($clinica) . "</b>. Tu usuario es <b>" . $h($usuario) . "</b>.</p>
        <p style=\"margin:24px 0;\"><a href=\"" . $h($enlace) . "\" style=\"background:#28a745;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none;\">Crear mi contraseña</a></p>
        <p style=\"font-size:13px;color:#666;\">El enlace vence en " . DIAS_ENLACE_ACCESO . " días y solo se puede usar una vez. Después entra en " . $h(urlHms()) . "/login.php</p>
        <p style=\"font-size:12px;color:#999;word-break:break-all;\">Si el botón no funciona, copia este enlace: " . $h($enlace) . "</p>");
}

// Deja constancia en la auditoría que ve la propia clínica en HMS. Si falla, la operación sigue.
function auditarEnClinica(PDO $db, $clinicaId, $descripcion) {
    try {
        $db->prepare("INSERT INTO auditoria (clinica_id, usuario_nombre, modulo, accion, registro_id, descripcion) VALUES (?, 'Proveedor (panel)', 'clinica', 'configurar', ?, ?)")
           ->execute([$clinicaId, $clinicaId, mb_substr($descripcion, 0, 500)]);
    } catch (Exception $e) {
        error_log("auditarEnClinica: " . $e->getMessage());
    }
}
