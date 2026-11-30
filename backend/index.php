<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require 'db.php';

function json_input(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function respond($data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data);
    exit();
}

function get_path(): string {
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
    return rtrim($path, '/') ?: '/';
}

// ── Sesiones (token) ───────────────────────────────
function crear_sesion(PDO $pdo, string $rol, ?string $dni = null): string {
    $token = bin2hex(random_bytes(32));
    $pdo->exec("DELETE FROM sesiones WHERE expira < NOW()");
    $st = $pdo->prepare("INSERT INTO sesiones (token, rol, dni, expira) VALUES (?, ?, ?, NOW() + INTERVAL '8 hours')");
    $st->execute([$token, $rol, $dni]);
    return $token;
}

function sesion_actual(PDO $pdo): ?array {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($h === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strtolower($k) === 'authorization') $h = $v;
        }
    }
    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($h), $m)) return null;
    $st = $pdo->prepare("SELECT rol, dni FROM sesiones WHERE token = ? AND expira > NOW()");
    $st->execute([strtolower($m[1])]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function assign_initial_subjects(PDO $pdo, int $studentId): void {
    $studentStmt = $pdo->prepare("SELECT id_carrera, anio_actual FROM estudiantes WHERE id_estudiante = ?");
    $studentStmt->execute([$studentId]);
    $student = $studentStmt->fetch();
    if (!$student) return;

    // Solo se inscriben automáticamente las materias del 1° cuatrimestre del 1° año.
    // Alumnos de años superiores deben solicitar inscripción a Secretaría.
    if ((int) $student['anio_actual'] !== 1) return;

    $anioLectivo = (int) date('Y');
    $subjectStmt = $pdo->prepare(
        "SELECT id_materia
         FROM materias
         WHERE id_carrera = ?
           AND anio_plan = 1
           AND activa = TRUE
           AND formato = 'cuatrimestral'
           AND cuatrimestre = 1"
    );
    $subjectStmt->execute([$student['id_carrera']]);
    $subjects = $subjectStmt->fetchAll();

    $insert = $pdo->prepare(
        "INSERT INTO inscripciones_materias
            (id_estudiante, id_materia, anio_lectivo, tipo_inscripcion, estado_secretaria, habilitada, observaciones)
         VALUES (?, ?, ?, 'automatica', 'habilitado', TRUE, 'Alta inicial — 1° cuatrimestre 1° año')
         ON CONFLICT (id_estudiante, id_materia, anio_lectivo) DO NOTHING"
    );
    foreach ($subjects as $subject) {
        $insert->execute([$studentId, $subject['id_materia'], $anioLectivo]);
    }
}

try {
    $path = get_path();

    // ── Control de acceso ──────────────────────────────
    // AUTH_MODO: 'registro' (solo anota en el log) o 'bloquear' (rechaza)
    $authModo = getenv('AUTH_MODO') ?: 'registro';
    $metodo = $_SERVER['REQUEST_METHOD'];
    $rutasPublicas = ['/health', '/carreras', '/carreras-inscripcion', '/materias', '/inscripcion',
        '/login', '/docente/registro', '/docente/login', '/secretaria/login', '/tic/login', '/directivos/login'];
    $rutasCompartidas = [
        '/tic/materias-por-carrera' => ['tic', 'secretaria'],
        '/docente/mesas/resultado'  => ['docente', 'secretaria'],
    ];
    if ($metodo !== 'OPTIONS' && !in_array($path, $rutasPublicas, true)) {
        if (isset($rutasCompartidas[$path]))            { $rolesOk = $rutasCompartidas[$path]; }
        elseif (strpos($path, '/secretaria/') === 0)    { $rolesOk = ['secretaria']; }
        elseif (strpos($path, '/tic/') === 0)           { $rolesOk = ['tic']; }
        elseif (strpos($path, '/directivos/') === 0)    { $rolesOk = ['directivos']; }
        elseif (strpos($path, '/docente/') === 0)       { $rolesOk = ['docente']; }
        elseif (strpos($path, '/alumno/') === 0 || $path === '/estudiante') { $rolesOk = ['estudiante']; }
        else                                            { $rolesOk = null; }

        $ses = sesion_actual($pdo);
        $motivo = null;
        if ($rolesOk === null) {
            $motivo = 'sin regla';
        } elseif (!$ses) {
            $motivo = 'sin token';
        } elseif (!in_array($ses['rol'], $rolesOk, true)) {
            $motivo = 'rol incorrecto (' . $ses['rol'] . ')';
        } elseif ($ses['rol'] === 'estudiante') {
            $cuerpo = json_decode(file_get_contents('php://input') ?: '', true);
            $dniPedido = $_GET['dni'] ?? (is_array($cuerpo) ? ($cuerpo['dni'] ?? null) : null);
            if ($dniPedido !== null && (string)$dniPedido !== (string)$ses['dni']) {
                $motivo = 'dni ajeno';
            }
        }
        if ($motivo !== null) {
            error_log("AUTH [$authModo] $metodo $path -> $motivo");
            if ($authModo === 'bloquear' && $motivo !== 'sin regla') {
                respond(['ok' => false, 'error' => 'No autorizado.', 'motivo' => $motivo],
                        $motivo === 'sin token' ? 401 : 403);
            }
        }
    }

    // ── Health check ──────────────────────────────────────────────────────────
    if ($path === '/health') {
        respond(['ok' => true, 'service' => 'backend']);
    }

    // ── Carreras ──────────────────────────────────────────────────────────────
    if ($path === '/carreras' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query("SELECT id_carrera, nombre_carrera FROM carreras WHERE activa = TRUE ORDER BY nombre_carrera");
        respond($stmt->fetchAll());
    }

    // Carreras para el formulario publico de inscripcion (incluye inactivas, con cupo cerrado)
    if ($path === '/carreras-inscripcion' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query("SELECT id_carrera, nombre_carrera, activa FROM carreras ORDER BY nombre_carrera");
        respond($stmt->fetchAll());
    }

    // ── Login estudiante por DNI ───────────────────────────────────────────────
    // El estudiante ingresa con DNI + contraseña (inicialmente su mismo DNI).
    // Se busca el usuario vinculado al estudiante cuyo dni coincide.
    if ($path === '/login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data     = json_input();
        $dni      = trim($data['dni'] ?? '');
        $password = trim($data['password'] ?? '');

        if ($dni === '' || $password === '') {
            respond(['ok' => false, 'error' => 'DNI y contraseña son obligatorios.'], 400);
        }

        // Buscar el usuario a través del estudiante
        $stmt = $pdo->prepare(
            "SELECT u.id_usuario, u.password_hash, u.activo, e.dni
             FROM usuarios u
             JOIN estudiantes e ON e.id_usuario = u.id_usuario
             WHERE e.dni = ?"
        );
        $stmt->execute([$dni]);
        $user = $stmt->fetch();

        if (!$user || !$user['activo'] || !password_verify($password, $user['password_hash'])) {
            respond(['ok' => false, 'error' => 'DNI o contraseña incorrectos.'], 401);
        }

        respond(['ok' => true, 'dni' => $dni, 'token' => crear_sesion($pdo, 'estudiante', $dni)]);
    }

    // ── Perfil del estudiante por DNI ─────────────────────────────────────────
    if ($path === '/estudiante' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $dni = trim($_GET['dni'] ?? '');
        if ($dni === '') {
            respond(['ok' => false, 'error' => 'Falta el DNI.'], 400);
        }

        $stmt = $pdo->prepare(
            "SELECT e.*, c.nombre_carrera
             FROM estudiantes e
             JOIN carreras c ON c.id_carrera = e.id_carrera
             WHERE e.dni = ?"
        );
        $stmt->execute([$dni]);
        $student = $stmt->fetch();

        if (!$student) {
            respond(['ok' => true, 'inscripto' => false]);
        }

        // Traer carreras del alumno
        $cStmt = $pdo->prepare(
            "SELECT ec.id_carrera, ec.anio_actual, ec.anio_cohorte, c.nombre_carrera
             FROM estudiante_carreras ec
             JOIN carreras c ON c.id_carrera = ec.id_carrera
             WHERE ec.id_estudiante = ?"
        );
        $cStmt->execute([$student['id_estudiante']]);
        $carreras = $cStmt->fetchAll();

        respond(['ok' => true, 'inscripto' => true, 'data' => $student, 'carreras' => $carreras]);
    }

    // ── Inscripción (primer registro + actualizaciones) ───────────────────────
    // Al inscribirse por primera vez:
    //   1. Se crea el usuario con password = hash(DNI)
    //   2. Se crea el estudiante vinculado
    //   3. Se genera revision_secretaria en 'pendiente'
    // Si ya existe el estudiante (reenvío), solo se actualizan sus datos.
    if ($path === '/inscripcion' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $apellido        = trim($_POST['apellido'] ?? '');
        $nombre          = trim($_POST['nombre'] ?? '');
        $dni             = trim($_POST['dni'] ?? '');
        $correo          = trim($_POST['correo'] ?? '');
        $telefono        = trim($_POST['telefono'] ?? '');
        $fechaNacimiento = trim($_POST['fecha_nacimiento'] ?? '');
        $domicilio       = trim($_POST['domicilio'] ?? '');
        $localidad       = trim($_POST['localidad'] ?? '');
        $anioCohorte     = (int) ($_POST['anio_cohorte'] ?? 0);

        // Carreras múltiples desde JSON
        $carrerasJson = trim($_POST['carreras_json'] ?? '');
        $carreras     = $carrerasJson ? json_decode($carrerasJson, true) : [];
        $idCarrera    = !empty($carreras) ? (int) $carreras[0] : 0; // carrera principal

        // Validaciones básicas
        if ($apellido === '' || $nombre === '' || $dni === '' || empty($carreras)) {
            respond(['ok' => false, 'error' => 'Faltan campos obligatorios.'], 400);
        }

        if (!preg_match('/^\d{7,8}$/', $dni)) {
            respond(['ok' => false, 'error' => 'El DNI debe tener 7 u 8 dígitos numéricos.'], 400);
        }

        // Guardar PDFs
        $uploadsDir = __DIR__ . '/uploads';
        if (!is_dir($uploadsDir)) mkdir($uploadsDir, 0755, true);

        $savePdf = function (string $field, string $prefix) use ($uploadsDir): ?string {
            if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
            $tmp  = $_FILES[$field]['tmp_name'];
            $name = $_FILES[$field]['name'];
            $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($ext !== 'pdf') {
                respond(['ok' => false, 'error' => 'Los archivos deben ser PDF.'], 400);
            }
            // Validar MIME real
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $tmp);
            finfo_close($finfo);
            if ($mime !== 'application/pdf') {
                respond(['ok' => false, 'error' => 'El archivo no es un PDF válido.'], 400);
            }
            $filename = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
            move_uploaded_file($tmp, $uploadsDir . '/' . $filename);
            return 'uploads/' . $filename;
        };

        $pdfDni    = $savePdf('pdf_dni', 'dni');
        $pdfTitulo = $savePdf('pdf_titulo_secundario', 'titulo');

        $pdo->beginTransaction();

        // ¿Ya existe el estudiante con este DNI?
        $studentStmt = $pdo->prepare("SELECT id_estudiante, id_usuario FROM estudiantes WHERE dni = ?");
        $studentStmt->execute([$dni]);
        $existing = $studentStmt->fetch();

        if ($existing) {
            // ── Actualización ──
            $studentId = (int) $existing['id_estudiante'];
            $update = $pdo->prepare(
                "UPDATE estudiantes SET
                    apellido = ?, nombre = ?, correo = ?, telefono = ?,
                    fecha_nacimiento = ?, domicilio = ?, localidad = ?,
                    id_carrera = ?, anio_actual = 1, anio_cohorte = ?,
                    estado_general = 'pendiente_secretaria'
                 WHERE id_estudiante = ?"
            );
            $update->execute([
                $apellido, $nombre, $correo ?: null, $telefono ?: null,
                $fechaNacimiento ?: null, $domicilio ?: null, $localidad ?: null,
                $idCarrera, $anioCohorte ?: null,
                $studentId
            ]);
        } else {
            // ── Primer registro ──

            // Verificar que el correo no esté en uso (si se proveyó)
            if ($correo !== '') {
                $checkCorreo = $pdo->prepare("SELECT id_estudiante FROM estudiantes WHERE correo = ?");
                $checkCorreo->execute([$correo]);
                if ($checkCorreo->fetch()) {
                    $pdo->rollBack();
                    respond(['ok' => false, 'error' => 'Ese correo ya está registrado con otro estudiante.'], 409);
                }
            }

            // Crear usuario: email = dni@ifdc.local si no se proveyó correo real
            $emailUsuario = $correo !== '' ? $correo : ($dni . '@ifdc.local');
            $hash  = password_hash($dni, PASSWORD_DEFAULT); // contraseña inicial = DNI
            $token = bin2hex(random_bytes(16));

            $insUser = $pdo->prepare(
                "INSERT INTO usuarios (email, password_hash, email_validado, token_validacion)
                 VALUES (?, ?, TRUE, ?)"
            );
            $insUser->execute([$emailUsuario, $hash, $token]);
            $userId = (int) $pdo->lastInsertId();

            // Crear estudiante
            $insEst = $pdo->prepare(
                "INSERT INTO estudiantes
                 (id_usuario, apellido, nombre, dni, correo, telefono, fecha_nacimiento,
                  domicilio, localidad, id_carrera, anio_actual, anio_cohorte, estado_general)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 'pendiente_secretaria')"
            );
            $insEst->execute([
                $userId, $apellido, $nombre, $dni, $correo ?: null, $telefono ?: null,
                $fechaNacimiento ?: null, $domicilio ?: null, $localidad ?: null,
                $idCarrera, $anioCohorte ?: null
            ]);
            $studentId = (int) $pdo->lastInsertId();
        }

        // Registrar todas las carreras en estudiante_carreras
        $insCarrera = $pdo->prepare(
            "INSERT INTO estudiante_carreras (id_estudiante, id_carrera, anio_actual, anio_cohorte)
             VALUES (?, ?, 1, ?)
             ON CONFLICT (id_estudiante, id_carrera) DO UPDATE SET anio_cohorte = EXCLUDED.anio_cohorte"
        );
        foreach ($carreras as $cid) {
            $insCarrera->execute([$studentId, (int) $cid, $anioCohorte ?: null]);
        }

        // Documentos
        $docStmt = $pdo->prepare("SELECT id_documento, pdf_dni, pdf_titulo_secundario FROM documentos_estudiante WHERE id_estudiante = ?");
        $docStmt->execute([$studentId]);
        $doc = $docStmt->fetch();
        if ($doc) {
            $updDoc = $pdo->prepare(
                "UPDATE documentos_estudiante SET pdf_dni = ?, pdf_titulo_secundario = ?, fecha_subida = CURRENT_TIMESTAMP WHERE id_estudiante = ?"
            );
            $updDoc->execute([$pdfDni ?: $doc['pdf_dni'], $pdfTitulo ?: $doc['pdf_titulo_secundario'], $studentId]);
        } else {
            $insDoc = $pdo->prepare("INSERT INTO documentos_estudiante (id_estudiante, pdf_dni, pdf_titulo_secundario) VALUES (?, ?, ?)");
            $insDoc->execute([$studentId, $pdfDni, $pdfTitulo]);
        }

        // Revisión secretaría
        $revStmt = $pdo->prepare("SELECT id_revision FROM revision_secretaria WHERE id_estudiante = ?");
        $revStmt->execute([$studentId]);
        if ($revStmt->fetch()) {
            $pdo->prepare(
                "UPDATE revision_secretaria SET documentacion_completa = FALSE, datos_correctos = FALSE,
                  estado_secretaria = 'pendiente', observaciones_secretaria = NULL, fecha_revision = NULL
                 WHERE id_estudiante = ?"
            )->execute([$studentId]);
        } else {
            $pdo->prepare("INSERT INTO revision_secretaria (id_estudiante) VALUES (?)")->execute([$studentId]);
        }

        $pdo->commit();
        respond(['ok' => true, 'dni' => $dni, 'message' => '¡Inscripción enviada! Ya podés ingresar al sistema con tu DNI. Tus datos quedan pendientes de revisión por Secretaría.']);
    }

    // ── Secretaría: login ──────────────────────────────────────────────────────
    if ($path === '/secretaria/login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $password = trim($data['password'] ?? '');
        if ($password === getenv('SECRETARIA_PASSWORD')) {
            respond(['ok' => true, 'token' => crear_sesion($pdo, 'secretaria')]);
        }
        respond(['ok' => false, 'error' => 'Clave incorrecta.'], 401);
    }

    // ── Secretaría: listado ────────────────────────────────────────────────────
    if ($path === '/secretaria/inscriptos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query(
            "SELECT e.id_estudiante, e.apellido, e.nombre, e.dni, e.correo, e.telefono,
                    e.fecha_nacimiento, e.domicilio, e.localidad, e.anio_actual, e.anio_cohorte,
                    e.estado_general,
                    c.nombre_carrera, r.estado_secretaria, r.observaciones_secretaria,
                    d.pdf_dni, d.pdf_titulo_secundario
             FROM estudiantes e
             JOIN carreras c ON c.id_carrera = e.id_carrera
             LEFT JOIN revision_secretaria r ON r.id_estudiante = e.id_estudiante
             LEFT JOIN documentos_estudiante d ON d.id_estudiante = e.id_estudiante
             ORDER BY e.fecha_registro DESC"
        );
        $rows = $stmt->fetchAll();

        // Agregar carreras de estudiante_carreras
        foreach ($rows as &$row) {
            $cStmt = $pdo->prepare(
                "SELECT ec.id_carrera, ec.anio_actual, ec.anio_cohorte, c.nombre_carrera
                 FROM estudiante_carreras ec
                 JOIN carreras c ON c.id_carrera = ec.id_carrera
                 WHERE ec.id_estudiante = ?"
            );
            $cStmt->execute([$row['id_estudiante']]);
            $carreras = $cStmt->fetchAll();
            $row['carreras'] = !empty($carreras) ? $carreras : [[
                'id_carrera'     => null,
                'nombre_carrera' => $row['nombre_carrera'],
                'anio_actual'    => $row['anio_actual'],
            ]];
        }
        unset($row);

        respond($rows);
    }

    // ── Secretaría: acción ────────────────────────────────────────────────────
    if ($path === '/secretaria/accion' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data        = json_input();
        $studentId   = (int) ($data['id_estudiante'] ?? 0);
        $accion      = trim($data['accion'] ?? '');
        $observaciones = trim($data['observaciones'] ?? '');

        if ($studentId === 0 || !in_array($accion, ['aprobar', 'observar', 'rechazar'], true)) {
            respond(['ok' => false, 'error' => 'Datos inválidos.'], 400);
        }

        $pdo->beginTransaction();

        $map = [
            'aprobar' => ['estado_general' => 'aprobado_secretaria', 'estado_secretaria' => 'aprobado', 'documentacion' => true,  'datos' => true],
            'observar' => ['estado_general' => 'observado_secretaria','estado_secretaria' => 'observado','documentacion' => false, 'datos' => false],
            'rechazar' => ['estado_general' => 'rechazado_secretaria','estado_secretaria' => 'rechazado','documentacion' => false, 'datos' => false],
        ][$accion];

        $pdo->prepare("UPDATE estudiantes SET estado_general = ? WHERE id_estudiante = ?")
            ->execute([$map['estado_general'], $studentId]);

        $pdo->prepare(
            "UPDATE revision_secretaria
             SET documentacion_completa = ?, datos_correctos = ?, estado_secretaria = ?,
                 observaciones_secretaria = ?, fecha_revision = CURRENT_TIMESTAMP, usuario_secretaria = 'Secretaría'
             WHERE id_estudiante = ?"
        )->execute([$map['documentacion'], $map['datos'], $map['estado_secretaria'], $observaciones ?: null, $studentId]);

        if ($accion === 'aprobar') {
            $ticCheck = $pdo->prepare("SELECT id_carga FROM carga_tic WHERE id_estudiante = ?");
            $ticCheck->execute([$studentId]);
            if ($ticCheck->fetch()) {
                $pdo->prepare("UPDATE carga_tic SET estado_tic = 'pendiente', observaciones_tic = NULL, fecha_carga_plataforma = NULL, usuario_tic = NULL WHERE id_estudiante = ?")
                    ->execute([$studentId]);
            } else {
                $pdo->prepare("INSERT INTO carga_tic (id_estudiante) VALUES (?)")->execute([$studentId]);
            }
            // assign_initial_subjects($pdo, $studentId); // Deshabilitado: el estudiante elige sus materias desde su panel
        }

        $pdo->commit();
        respond(['ok' => true, 'message' => 'Acción registrada correctamente.']);
    }

    // ── TIC: login ────────────────────────────────────────────────────────────
    if ($path === '/tic/login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $password = trim($data['password'] ?? '');
        if ($password === getenv('TIC_PASSWORD')) {
            respond(['ok' => true, 'token' => crear_sesion($pdo, 'tic')]);
        }
        respond(['ok' => false, 'error' => 'Clave incorrecta.'], 401);
    }

// TIC: resetear contrasena de docente
if ($path === '/tic/reset-password-docente' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_input();
    $password = trim($data['password'] ?? '');
    $dni = trim($data['dni'] ?? '');
    $passwordNueva = trim($data['password_nueva'] ?? '');
    if ($password !== getenv('TIC_PASSWORD')) {
        respond(['ok' => false, 'error' => 'Clave de TIC incorrecta.'], 401);
    }
    if ($dni === '' || $passwordNueva === '') {
        respond(['ok' => false, 'error' => 'DNI y nueva contrasena son obligatorios.'], 400);
    }
    if (strlen($passwordNueva) < 6) {
        respond(['ok' => false, 'error' => 'La nueva contrasena debe tener al menos 6 caracteres.'], 400);
    }
    $stmt = $pdo->prepare("SELECT id_docente FROM docentes WHERE dni = ?");
    $stmt->execute([$dni]);
    $docente = $stmt->fetch();
    if (!$docente) {
        respond(['ok' => false, 'error' => 'No existe un docente con ese DNI.'], 404);
    }
    $nuevoHash = password_hash($passwordNueva, PASSWORD_DEFAULT);
    $upd = $pdo->prepare("UPDATE docentes SET password_hash = ? WHERE id_docente = ?");
    $upd->execute([$nuevoHash, $docente['id_docente']]);
    respond(['ok' => true, 'mensaje' => 'Contrasena del docente actualizada correctamente.']);
}

// TIC: resetear contrasena de alumno
if ($path === '/tic/reset-password-alumno' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_input();
    $password = trim($data['password'] ?? '');
    $dni = trim($data['dni'] ?? '');
    $passwordNueva = trim($data['password_nueva'] ?? '');
    if ($password !== getenv('TIC_PASSWORD')) {
        respond(['ok' => false, 'error' => 'Clave de TIC incorrecta.'], 401);
    }
    if ($dni === '' || $passwordNueva === '') {
        respond(['ok' => false, 'error' => 'DNI y nueva contrasena son obligatorios.'], 400);
    }
    if (strlen($passwordNueva) < 6) {
        respond(['ok' => false, 'error' => 'La nueva contrasena debe tener al menos 6 caracteres.'], 400);
    }
    $stmt = $pdo->prepare("SELECT id_usuario FROM estudiantes WHERE dni = ?");
    $stmt->execute([$dni]);
    $estudiante = $stmt->fetch();
    if (!$estudiante || !$estudiante['id_usuario']) {
        respond(['ok' => false, 'error' => 'No existe un alumno con cuenta de usuario para ese DNI.'], 404);
    }
    $nuevoHash = password_hash($passwordNueva, PASSWORD_DEFAULT);
    $upd = $pdo->prepare("UPDATE usuarios SET password_hash = ? WHERE id_usuario = ?");
    $upd->execute([$nuevoHash, $estudiante['id_usuario']]);
    respond(['ok' => true, 'mensaje' => 'Contrasena del alumno actualizada correctamente.']);
}

    // ── TIC: listado ──────────────────────────────────────────────────────────
    if ($path === '/tic/estudiantes' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query(
            "SELECT e.id_estudiante, e.apellido, e.nombre, e.dni, e.correo, e.anio_actual, e.estado_general,
                    c.nombre_carrera, t.estado_tic, t.fecha_carga_plataforma, t.observaciones_tic,
                    u.activo AS cuenta_activa
             FROM estudiantes e
             JOIN carreras c ON c.id_carrera = e.id_carrera
             LEFT JOIN carga_tic t ON t.id_estudiante = e.id_estudiante
             LEFT JOIN usuarios u ON u.id_usuario = e.id_usuario
             WHERE e.estado_general = 'aprobado_secretaria' OR e.estado_general = 'cargado_plataforma'
             ORDER BY e.apellido, e.nombre"
        );
        $estudiantes = $stmt->fetchAll();

        // Agregar carreras y materias a cada estudiante
        foreach ($estudiantes as &$est) {
            // Carreras
            $cStmt = $pdo->prepare(
                "SELECT ec.id_carrera, c.nombre_carrera
                 FROM estudiante_carreras ec
                 JOIN carreras c ON c.id_carrera = ec.id_carrera
                 WHERE ec.id_estudiante = ?"
            );
            $cStmt->execute([$est['id_estudiante']]);
            $carreras = $cStmt->fetchAll();
            $est['carreras'] = !empty($carreras) ? $carreras : [['id_carrera' => $est['id_carrera'], 'nombre_carrera' => $est['nombre_carrera']]];

            // Materias inscriptas del año lectivo actual
            $mStmt = $pdo->prepare(
                "SELECT m.nombre_materia, m.codigo_materia
                 FROM inscripciones_materias im
                 JOIN materias m ON m.id_materia = im.id_materia
                 WHERE im.id_estudiante = ? AND im.anio_lectivo = ?
                 ORDER BY m.nombre_materia"
            );
            $mStmt->execute([$est['id_estudiante'], (int) date('Y')]);
            $est['materias'] = $mStmt->fetchAll();
        }
        unset($est);

        respond($estudiantes);
    }

    // ── TIC: marcar cargado ───────────────────────────────────────────────────
    if ($path === '/tic/cargar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data        = json_input();
        $studentId   = (int) ($data['id_estudiante'] ?? 0);
        $observaciones = trim($data['observaciones'] ?? '');
        if ($studentId === 0) {
            respond(['ok' => false, 'error' => 'Falta el estudiante.'], 400);
        }

        $pdo->beginTransaction();
        $pdo->prepare("UPDATE estudiantes SET estado_general = 'cargado_plataforma' WHERE id_estudiante = ?")
            ->execute([$studentId]);
        $pdo->prepare(
            "UPDATE carga_tic
             SET estado_tic = 'cargado', fecha_carga_plataforma = CURRENT_TIMESTAMP,
                 observaciones_tic = ?, usuario_tic = 'Área TIC'
             WHERE id_estudiante = ?"
        )->execute([$observaciones ?: null, $studentId]);
        $pdo->commit();
        respond(['ok' => true, 'message' => 'Estudiante marcado como cargado en plataforma.']);
    }

    // --- Panel TIC: habilitar/deshabilitar cuenta de estudiante ---
    if ($path === '/tic/estudiante/deshabilitar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data       = json_input();
        $studentId  = (int) ($data['id_estudiante'] ?? 0);
        $activo     = filter_var($data['activo'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($studentId === 0) {
            respond(['ok' => false, 'error' => 'Falta el estudiante.'], 400);
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT id_usuario FROM estudiantes WHERE id_estudiante = ?"
        );
        $stmt->execute([$studentId]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            respond(['ok' => false, 'error' => 'Estudiante no encontrado.'], 404);
        }

        $pdo->prepare("UPDATE usuarios SET activo = ? WHERE id_usuario = ?")
            ->execute([$activo, $row['id_usuario']]);

        $pdo->commit();

        respond([
            'ok' => true,
            'message' => $activo
                ? 'Cuenta habilitada correctamente.'
                : 'Cuenta deshabilitada correctamente.'
        ]);
    }

    // TIC: ABM estudiantes - buscar
    if ($path === '/tic/estudiantes-abm-buscar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $q = trim($_GET['q'] ?? '');
        $idCarrera = $_GET['id_carrera'] ?? '0';

        $sql = "SELECT e.id_estudiante, e.apellido, e.nombre, e.dni, e.correo, e.telefono,
                       e.fecha_nacimiento, e.domicilio, e.localidad, e.id_carrera, e.anio_actual,
                       e.anio_cohorte, e.estado_general, c.nombre_carrera, u.activo AS cuenta_activa
                FROM estudiantes e
                JOIN carreras c ON c.id_carrera = e.id_carrera
                LEFT JOIN usuarios u ON u.id_usuario = e.id_usuario
                WHERE 1=1";
        $params = [];
        if ($q !== '') {
            $sql .= " AND (e.apellido ILIKE ? OR e.nombre ILIKE ? OR e.dni ILIKE ?)";
            $like = "%$q%";
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        if ($idCarrera !== '0' && $idCarrera !== '') {
            $sql .= " AND e.id_carrera = ?";
            $params[] = (int)$idCarrera;
        }
        $sql .= " ORDER BY e.apellido, e.nombre";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $estudiantes = $stmt->fetchAll();
        respond(['ok' => true, 'estudiantes' => $estudiantes]);
    }

    // TIC: ABM estudiantes - crear
    if ($path === '/tic/estudiante-crear' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $apellido = trim($data['apellido'] ?? '');
        $nombre = trim($data['nombre'] ?? '');
        $dni = trim($data['dni'] ?? '');
        $correo = trim($data['correo'] ?? '');
        $telefono = trim($data['telefono'] ?? '') ?: null;
        $fechaNacimiento = trim($data['fecha_nacimiento'] ?? '') ?: null;
        $domicilio = trim($data['domicilio'] ?? '') ?: null;
        $localidad = trim($data['localidad'] ?? '') ?: null;
        $idCarrera = (int)($data['id_carrera'] ?? 0);
        $anioActual = (int)($data['anio_actual'] ?? 1);
        $anioCohorte = (int)($data['anio_cohorte'] ?? 0) ?: null;

        if ($apellido === '' || $nombre === '' || $dni === '' || $idCarrera === 0) {
            respond(['ok' => false, 'error' => 'Apellido, nombre, DNI y carrera son obligatorios.'], 400);
        }

        $checkDni = $pdo->prepare("SELECT id_estudiante FROM estudiantes WHERE dni = ?");
        $checkDni->execute([$dni]);
        if ($checkDni->fetch()) {
            respond(['ok' => false, 'error' => 'Ya existe un estudiante con ese DNI.'], 409);
        }

        if ($correo !== '') {
            $checkCorreo = $pdo->prepare("SELECT id_estudiante FROM estudiantes WHERE correo = ?");
            $checkCorreo->execute([$correo]);
            if ($checkCorreo->fetch()) {
                respond(['ok' => false, 'error' => 'Ese correo ya está registrado con otro estudiante.'], 409);
            }
        }

        $pdo->beginTransaction();

        $emailUsuario = $correo !== '' ? $correo : ($dni . '@ifdc.local');
        $hash = password_hash($dni, PASSWORD_DEFAULT);
        $token = bin2hex(random_bytes(16));

        $insUser = $pdo->prepare(
            "INSERT INTO usuarios (email, password_hash, email_validado, token_validacion)
             VALUES (?, ?, TRUE, ?)"
        );
        $insUser->execute([$emailUsuario, $hash, $token]);
        $userId = (int) $pdo->lastInsertId();

        $insEst = $pdo->prepare(
            "INSERT INTO estudiantes
                (id_usuario, apellido, nombre, dni, correo, telefono, fecha_nacimiento,
                 domicilio, localidad, id_carrera, anio_actual, anio_cohorte, estado_general)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'cargado_plataforma')"
        );
        $insEst->execute([
            $userId, $apellido, $nombre, $dni, $correo ?: null, $telefono,
            $fechaNacimiento, $domicilio, $localidad,
            $idCarrera, $anioActual, $anioCohorte
        ]);
        $studentId = (int) $pdo->lastInsertId();

        $insCarrera = $pdo->prepare(
            "INSERT INTO estudiante_carreras (id_estudiante, id_carrera, anio_actual, anio_cohorte)
             VALUES (?, ?, ?, ?)
             ON CONFLICT (id_estudiante, id_carrera) DO UPDATE SET anio_cohorte = EXCLUDED.anio_cohorte"
        );
        $insCarrera->execute([$studentId, $idCarrera, $anioActual, $anioCohorte]);

        $insCarga = $pdo->prepare(
            "INSERT INTO carga_tic (id_estudiante, estado_tic, fecha_carga_plataforma, usuario_tic)
             VALUES (?, 'cargado', CURRENT_TIMESTAMP, 'Área TIC')
             ON CONFLICT (id_estudiante) DO UPDATE SET estado_tic = 'cargado', fecha_carga_plataforma = CURRENT_TIMESTAMP, usuario_tic = 'Área TIC'"
        );
        $insCarga->execute([$studentId]);

        $pdo->commit();

        respond(['ok' => true, 'message' => 'Estudiante creado correctamente.', 'id_estudiante' => $studentId]);
    }

    // TIC: ABM estudiantes - editar
    if ($path === '/tic/estudiante-editar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $studentId = (int) ($data['id_estudiante'] ?? 0);
        $apellido = trim($data['apellido'] ?? '');
        $nombre = trim($data['nombre'] ?? '');
        $dni = trim($data['dni'] ?? '');
        $correo = trim($data['correo'] ?? '');
        $telefono = trim($data['telefono'] ?? '') ?: null;
        $fechaNacimiento = trim($data['fecha_nacimiento'] ?? '') ?: null;
        $domicilio = trim($data['domicilio'] ?? '') ?: null;
        $localidad = trim($data['localidad'] ?? '') ?: null;
        $idCarrera = (int)($data['id_carrera'] ?? 0);
        $anioActual = (int)($data['anio_actual'] ?? 1);
        $anioCohorte = (int)($data['anio_cohorte'] ?? 0) ?: null;

        if ($studentId === 0 || $apellido === '' || $nombre === '' || $dni === '' || $idCarrera === 0) {
            respond(['ok' => false, 'error' => 'Faltan datos obligatorios.'], 400);
        }

        $checkDni = $pdo->prepare("SELECT id_estudiante FROM estudiantes WHERE dni = ? AND id_estudiante != ?");
        $checkDni->execute([$dni, $studentId]);
        if ($checkDni->fetch()) {
            respond(['ok' => false, 'error' => 'Ya existe otro estudiante con ese DNI.'], 409);
        }

        $pdo->beginTransaction();

        $upd = $pdo->prepare(
            "UPDATE estudiantes SET
                apellido = ?, nombre = ?, dni = ?, correo = ?, telefono = ?,
                fecha_nacimiento = ?, domicilio = ?, localidad = ?,
                id_carrera = ?, anio_actual = ?, anio_cohorte = ?
             WHERE id_estudiante = ?"
        );
        $upd->execute([
            $apellido, $nombre, $dni, $correo ?: null, $telefono,
            $fechaNacimiento, $domicilio, $localidad,
            $idCarrera, $anioActual, $anioCohorte, $studentId
        ]);

        $insCarrera = $pdo->prepare(
            "INSERT INTO estudiante_carreras (id_estudiante, id_carrera, anio_actual, anio_cohorte)
             VALUES (?, ?, ?, ?)
             ON CONFLICT (id_estudiante, id_carrera) DO UPDATE SET anio_cohorte = EXCLUDED.anio_cohorte"
        );
        $insCarrera->execute([$studentId, $idCarrera, $anioActual, $anioCohorte]);

        $pdo->commit();

        respond(['ok' => true, 'message' => 'Estudiante actualizado correctamente.']);
    }

    // ── Panel alumno: materias inscriptas agrupadas por carrera ─────────────
    if ($path === '/alumno/materias' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $dni = trim($_GET['dni'] ?? '');
        if ($dni === '') respond(['ok' => false, 'error' => 'Falta el DNI.'], 400);

        $estStmt = $pdo->prepare("SELECT id_estudiante FROM estudiantes WHERE dni = ?");
        $estStmt->execute([$dni]);
        $est = $estStmt->fetch();
        if (!$est) respond(['ok' => false, 'error' => 'Estudiante no encontrado.'], 404);

        // Traer materias agrupadas por carrera
        $stmt = $pdo->prepare(
            "SELECT im.id_inscripcion_materia, im.estado_secretaria, im.observaciones,
                    m.id_materia, m.nombre_materia, m.codigo_materia, m.formato, m.cuatrimestre, m.anio_plan,
                    m.id_carrera,
                    cu.resultado AS resultado_cursada
             FROM inscripciones_materias im
             JOIN materias m ON m.id_materia = im.id_materia
             LEFT JOIN cursadas cu ON cu.id_estudiante = im.id_estudiante
               AND cu.id_materia = im.id_materia
               AND cu.anio_cursada = im.anio_lectivo
             WHERE im.id_estudiante = ? AND im.anio_lectivo = ?
             ORDER BY m.id_carrera, m.anio_plan, m.cuatrimestre, m.nombre_materia"
        );
        $stmt->execute([$est['id_estudiante'], (int) date('Y')]);
        $rows = $stmt->fetchAll();

        // Agrupar por id_carrera
        $porCarrera = [];
        foreach ($rows as $row) {
            $cid = $row['id_carrera'];
            if (!isset($porCarrera[$cid])) $porCarrera[$cid] = [];
            $porCarrera[$cid][] = $row;
        }

        respond(['ok' => true, 'porCarrera' => $porCarrera]);
    }

    // ── Panel alumno: materias disponibles para inscribirse (por carrera) ──────
    if ($path === '/alumno/materias-disponibles' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $dni       = trim($_GET['dni'] ?? '');
        $idCarrera = (int) ($_GET['id_carrera'] ?? 0);
        if ($dni === '') respond(['ok' => false, 'error' => 'Falta el DNI.'], 400);
        if ($idCarrera === 0) respond(['ok' => false, 'error' => 'Falta id_carrera.'], 400);

        $estStmt = $pdo->prepare("SELECT id_estudiante FROM estudiantes WHERE dni = ?");
        $estStmt->execute([$dni]);
        $est = $estStmt->fetch();
        if (!$est) respond(['ok' => false, 'error' => 'Estudiante no encontrado.'], 404);

        $stmt = $pdo->prepare(
            "SELECT m.id_materia, m.nombre_materia, m.codigo_materia, m.formato, m.cuatrimestre, m.anio_plan
             FROM materias m
             WHERE m.id_carrera = ?
               AND m.activa = TRUE
               AND m.id_materia NOT IN (
                   SELECT id_materia FROM inscripciones_materias
                   WHERE id_estudiante = ? AND anio_lectivo = ?
               )
             ORDER BY m.anio_plan, m.cuatrimestre, m.nombre_materia"
        );
        $stmt->execute([$idCarrera, $est['id_estudiante'], (int) date('Y')]);
        respond(['ok' => true, 'materias' => $stmt->fetchAll()]);
    }

    // ── Panel alumno: inscribirse a una materia ───────────────────────────────
    if ($path === '/alumno/inscribir-materia' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data      = json_input();
        $dni       = trim($data['dni'] ?? '');
        $idMateria = (int) ($data['id_materia'] ?? 0);

        if ($dni === '' || $idMateria === 0) {
            respond(['ok' => false, 'error' => 'Datos incompletos.'], 400);
        }

        $estStmt = $pdo->prepare(
            "SELECT id_estudiante, estado_general FROM estudiantes WHERE dni = ?"
        );
        $estStmt->execute([$dni]);
        $est = $estStmt->fetch();
        if (!$est) respond(['ok' => false, 'error' => 'Estudiante no encontrado.'], 404);

        if (!in_array($est['estado_general'], ['aprobado_secretaria', 'cargado_plataforma'])) {
            respond(['ok' => false, 'error' => 'Tu inscripción todavía no fue aprobada por Secretaría.'], 403);
        }

        $anioLectivo = (int) date('Y');

        // Verificar que no esté ya inscripto
        $check = $pdo->prepare(
            "SELECT id_inscripcion_materia FROM inscripciones_materias
             WHERE id_estudiante = ? AND id_materia = ? AND anio_lectivo = ?"
        );
        $check->execute([$est['id_estudiante'], $idMateria, $anioLectivo]);
        if ($check->fetch()) {
            respond(['ok' => false, 'error' => 'Ya estás inscripto a esa materia.'], 409);
        }

        $pdo->prepare(
            "INSERT INTO inscripciones_materias
             (id_estudiante, id_materia, anio_lectivo, tipo_inscripcion, estado_secretaria, habilitada)
             VALUES (?, ?, ?, 'manual', 'pendiente', FALSE)"
        )->execute([$est['id_estudiante'], $idMateria, $anioLectivo]);

        respond(['ok' => true, 'message' => 'Inscripción registrada. Quedará pendiente de verificación por Secretaría.']);
    }

    // ── Secretaría: listado de alumnos cursando con correlativas ─────────────
    // Devuelve todos los alumnos activos con sus inscripciones a materias
    // y el estado de cada correlativa requerida.
    if ($path === '/secretaria/cursadas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->query(
        "SELECT e.id_estudiante, e.apellido, e.nombre, e.dni, e.correo, e.anio_actual,
                c.nombre_carrera
         FROM estudiantes e
         JOIN carreras c ON c.id_carrera = e.id_carrera
         WHERE e.estado_general IN ('cargado_plataforma','aprobado_secretaria')
         ORDER BY e.apellido, e.nombre"
    );
    $alumnos = $stmt->fetchAll();

    $idsEstudiantes = array_column($alumnos, 'id_estudiante');

    if (!$idsEstudiantes) {
        respond($alumnos);
    }

    $placeholders = implode(',', array_fill(0, count($idsEstudiantes), '?'));
    $anioActual   = (int) date('Y');

    // --- 1 sola consulta: todas las materias inscriptas de todos los alumnos ---
    $mStmt = $pdo->prepare(
        "SELECT im.id_estudiante, im.id_inscripcion_materia, im.estado_secretaria AS estado_condicion,
                im.observaciones, m.id_materia, m.nombre_materia, m.codigo_materia,
                m.formato, m.cuatrimestre, m.anio_plan,
                c2.nombre_carrera AS carrera_materia,
                cu.resultado AS resultado_cursada
         FROM inscripciones_materias im
         JOIN materias m ON m.id_materia = im.id_materia
         JOIN carreras c2 ON c2.id_carrera = m.id_carrera
         LEFT JOIN cursadas cu ON cu.id_estudiante = im.id_estudiante
           AND cu.id_materia = im.id_materia
           AND cu.anio_cursada = im.anio_lectivo
         WHERE im.id_estudiante IN ($placeholders) AND im.anio_lectivo = ?"
    );
    $mStmt->execute([...$idsEstudiantes, $anioActual]);
    $todasMaterias = $mStmt->fetchAll();

    $materiasPorAlumno = [];
    $idsMateriasUnicas = [];
    foreach ($todasMaterias as $fila) {
        $materiasPorAlumno[$fila['id_estudiante']][] = $fila;
        $idsMateriasUnicas[$fila['id_materia']] = true;
    }
    $idsMateriasUnicas = array_keys($idsMateriasUnicas);

    // --- 1 sola consulta: todas las correlativas de esas materias ---
    $correlativasPorMateria = [];
    if ($idsMateriasUnicas) {
        $ph2 = implode(',', array_fill(0, count($idsMateriasUnicas), '?'));
        $cStmt = $pdo->prepare(
            "SELECT cor.id_materia, cor.tipo, cor.id_materia_requerida, m2.nombre_materia
             FROM correlativas cor
             JOIN materias m2 ON m2.id_materia = cor.id_materia_requerida
             WHERE cor.id_materia IN ($ph2)"
        );
        $cStmt->execute($idsMateriasUnicas);
        foreach ($cStmt->fetchAll() as $c) {
            $correlativasPorMateria[$c['id_materia']][] = $c;
        }
    }

    // --- 1 sola consulta: todas las cursadas (con resultado) de estos alumnos ---
    $resultadosPorAlumnoMateria = [];
    $cuStmt = $pdo->prepare(
        "SELECT id_estudiante, id_materia, resultado
         FROM cursadas
         WHERE id_estudiante IN ($placeholders) AND resultado IS NOT NULL"
    );
    $cuStmt->execute($idsEstudiantes);
    foreach ($cuStmt->fetchAll() as $r) {
        $resultadosPorAlumnoMateria[$r['id_estudiante']][$r['id_materia']][] = $r['resultado'];
    }

    // --- Armar la respuesta final en PHP, sin más consultas a la base ---
    foreach ($alumnos as &$alumno) {
        $materias = $materiasPorAlumno[$alumno['id_estudiante']] ?? [];

        foreach ($materias as &$materia) {
            $materia['correlativas_ok']   = [];
            $materia['correlativas_fail'] = [];

            $reqs = $correlativasPorMateria[$materia['id_materia']] ?? [];
            foreach ($reqs as $req) {
                $resultados = $resultadosPorAlumnoMateria[$alumno['id_estudiante']][$req['id_materia_requerida']] ?? [];

                if ($req['tipo'] === 'aprobada') {
                    $cumple = !empty(array_intersect($resultados, ['aprobado', 'promocion']));
                } else {
                    $cumple = !empty($resultados);
                }

                $label = $req['nombre_materia'] . ($req['tipo'] === 'cursada' ? ' (cursada)' : ' (aprobada)');
                if ($cumple) {
                    $materia['correlativas_ok'][] = $label;
                } else {
                    $materia['correlativas_fail'][] = $label;
                }
            }
        }
        unset($materia);

        $alumno['materias'] = $materias;
    }
    unset($alumno);

    respond($alumnos);
}

    // ── Secretaría: cursadas pendientes (para badge del menú) ─────────────────
    if ($path === '/secretaria/cursadas/pendientes' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare(
            "SELECT im.id_inscripcion_materia
             FROM inscripciones_materias im
             JOIN estudiantes e ON e.id_estudiante = im.id_estudiante
             WHERE im.estado_secretaria = 'pendiente'
               AND e.estado_general IN ('cargado_plataforma','aprobado_secretaria')
               AND im.anio_lectivo = ?"
        );
        $stmt->execute([(int) date('Y')]);
        respond($stmt->fetchAll());
    }

    // ── Secretaría: verificar condición de cursada ────────────────────────────
    if ($path === '/secretaria/cursadas/verificar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data       = json_input();
        $idInsc     = (int) ($data['id_inscripcion_materia'] ?? 0);
        $estado     = trim($data['estado'] ?? '');
        $obs        = trim($data['observaciones'] ?? '');

        if ($idInsc === 0 || !in_array($estado, ['pendiente', 'apto', 'no_apto', 'habilitado', 'rechazado'], true)) {
            respond(['ok' => false, 'error' => 'Datos inválidos.'], 400);
        }

        // Mapear estado UI → estado DB
        $estadoDB  = match($estado) {
            'apto'     => 'habilitado',
            'no_apto'  => 'rechazado',
            default    => 'pendiente'
        };
        $habilitada = $estado === 'apto' ? 'true' : 'false';

        $pdo->prepare(
            "UPDATE inscripciones_materias
             SET estado_secretaria = ?, habilitada = ?, observaciones = ?
             WHERE id_inscripcion_materia = ?"
        )->execute([$estadoDB, $habilitada, $obs ?: null, $idInsc]);

        respond(['ok' => true]);
    }

    // ── Secretaria: listado de alumnos por materia (para actas de cursado) ─────
    if ($path === '/secretaria/actas/alumnos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idMateria = (int) ($_GET['id_materia'] ?? 0);
        $anio      = (int) ($_GET['anio'] ?? 0);
        if ($idMateria === 0 || $anio === 0) {
            respond(['ok' => false, 'error' => 'Faltan parametros (id_materia, anio).'], 400);
        }

        $stmtMateria = $pdo->prepare(
            "SELECT m.nombre_materia, m.codigo_materia, m.formato, m.cuatrimestre,
                    c.nombre_carrera
             FROM materias m
             JOIN carreras c ON c.id_carrera = m.id_carrera
             WHERE m.id_materia = ?"
        );
        $stmtMateria->execute([$idMateria]);
        $materia = $stmtMateria->fetch();
        if (!$materia) {
            respond(['ok' => false, 'error' => 'Materia no encontrada.'], 404);
        }

        // Docente(s) asignados a la materia
        $stmtDoc = $pdo->prepare(
            "SELECT string_agg(d.apellido || ', ' || d.nombre, ' / ' ORDER BY d.apellido, d.nombre)
             FROM docente_materias dm
             JOIN docentes d ON d.id_docente = dm.id_docente
             WHERE dm.id_materia = ? AND d.activo = TRUE"
        );
        $stmtDoc->execute([$idMateria]);
        $materia['docentes'] = $stmtDoc->fetchColumn() ?: '';

        // Una fila por alumno: si hay más de una cursada en el año, se toma la que tiene resultado más reciente
        $stmtAlumnos = $pdo->prepare(
            "SELECT e.apellido, e.nombre, e.dni,
                    cu.resultado AS resultado_cursada,
                    to_char(cu.fecha_resultado, 'DD/MM/YYYY') AS fecha_resultado,
                    cu.obs_cursada
             FROM inscripciones_materias im
             JOIN estudiantes e ON e.id_estudiante = im.id_estudiante
             LEFT JOIN LATERAL (
                 SELECT c.resultado, c.fecha_resultado, c.obs_cursada
                 FROM cursadas c
                 WHERE c.id_estudiante = im.id_estudiante
                   AND c.id_materia   = im.id_materia
                   AND c.anio_cursada = im.anio_lectivo
                 ORDER BY (c.resultado IS NULL), c.fecha_resultado DESC NULLS LAST, c.id_cursada DESC
                 LIMIT 1
             ) cu ON TRUE
             WHERE im.id_materia = ? AND im.anio_lectivo = ?
              AND im.estado_secretaria = 'habilitado'
             ORDER BY e.apellido, e.nombre"
        );
        $stmtAlumnos->execute([$idMateria, $anio]);
        $alumnos = $stmtAlumnos->fetchAll();

        respond(['ok' => true, 'materia' => $materia, 'anio' => $anio, 'alumnos' => $alumnos]);
    }

    // ── Materias por carrera ──────────────────────────────────────────────────
    if ($path === '/materias' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idCarrera = (int) ($_GET['id_carrera'] ?? 0);
        if ($idCarrera === 0) respond(['ok' => false, 'error' => 'Falta id_carrera.'], 400);
        $stmt = $pdo->prepare("SELECT id_materia, nombre_materia, codigo_materia, formato, cuatrimestre, anio_plan FROM materias WHERE id_carrera = ? AND activa = TRUE ORDER BY anio_plan, nombre_materia");
        $stmt->execute([$idCarrera]);
        respond($stmt->fetchAll());
    }

    // ── Secretaría: listado de docentes ───────────────────────────────────────
    if ($path === '/secretaria/docentes' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query("SELECT id_docente, apellido, nombre, email FROM docentes WHERE activo = TRUE ORDER BY apellido, nombre");
        respond($stmt->fetchAll());
    }

    // ── Secretaría: mesas — listado ───────────────────────────────────────────
    if ($path === '/secretaria/mesas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $soloInscriptos = isset($_GET['solo_con_inscriptos']) && $_GET['solo_con_inscriptos'] == '1';

        $having  = $soloInscriptos ? "HAVING COUNT(im.id_inscripcion) > 0" : "";
        $orderBy = $soloInscriptos
            ? "ORDER BY mf.fecha_mesa ASC NULLS LAST"
            : "ORDER BY mf.anio DESC, mf.fecha_mesa DESC NULLS LAST";

        $stmt = $pdo->query(
            "SELECT mf.id_mesa, mf.id_materia, mf.id_docente, mf.anio, mf.turno,
                    mf.fecha_mesa, mf.aula, mf.activa, mf.condicion,
                    m.nombre_materia, m.id_carrera,
                    c.nombre_carrera,
                    d.apellido || ', ' || d.nombre AS docente_nombre,
                    COUNT(im.id_inscripcion) AS total_inscriptos
             FROM mesas_finales mf
             JOIN materias m ON m.id_materia = mf.id_materia
             JOIN carreras c ON c.id_carrera = m.id_carrera
             LEFT JOIN docentes d ON d.id_docente = mf.id_docente
             LEFT JOIN inscripciones_mesas im ON im.id_mesa = mf.id_mesa
             GROUP BY mf.id_mesa, m.nombre_materia, m.id_carrera, c.nombre_carrera, d.apellido, d.nombre
             $having
             $orderBy"
        );
        respond($stmt->fetchAll());
    }

    // ── Secretaría: mesas — crear ─────────────────────────────────────────────
    if ($path === '/secretaria/mesas' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data       = json_input();
        $idMateria  = (int) ($data['id_materia'] ?? 0);
        $turno      = trim($data['turno'] ?? '');
        $anio       = (int) ($data['anio'] ?? 0);
        $fechaMesa  = trim($data['fecha_mesa'] ?? '') ?: null;
        $aula       = trim($data['aula'] ?? '') ?: null;
        $horaMesa = trim($data['hora_mesa'] ?? '') ?: null;
        $tribunal = trim($data['tribunal'] ?? '') ?: null;
        $idDocente  = (int) ($data['id_docente'] ?? 0) ?: null;
        $activa     = (bool) ($data['activa'] ?? true);

        if ($idMateria === 0 || $turno === '' || $anio === 0) {
            respond(['ok' => false, 'error' => 'Faltan campos obligatorios.'], 400);
        }
        if (!in_array($turno, ['feb_mar','julio','septiembre','nov_dic'], true)) {
            respond(['ok' => false, 'error' => 'Turno inválido.'], 400);
        }

        $pdo->prepare(
            "INSERT INTO mesas_finales (id_materia, id_docente, anio, turno, fecha_mesa, hora_mesa, aula, activa, tribunal, condicion)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([$idMateria, $idDocente, $anio, $turno, $fechaMesa, $horaMesa, $aula, $activa, $tribunal, (($data['condicion'] ?? '') === 'libre' ? 'libre' : 'regular')]);

        respond(['ok' => true, 'message' => 'Mesa creada correctamente.']);
    }

    // ── Secretaría: mesas — editar ────────────────────────────────────────────
    if (preg_match('#^/secretaria/mesas/(\d+)$#', $path, $m) && $_SERVER['REQUEST_METHOD'] === 'PUT') {
        $idMesa    = (int) $m[1];
        $data      = json_input();

        // Puede venir solo 'activa' (toggle) o todos los campos
        if (isset($data['activa']) && count($data) === 1) {
            $activa = filter_var($data['activa'], FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
            $pdo->prepare("UPDATE mesas_finales SET activa = ?::boolean WHERE id_mesa = ?")
                ->execute([$activa, $idMesa]);
        } else {
            $idMateria = (int) ($data['id_materia'] ?? 0);
            $turno     = trim($data['turno'] ?? '');
            $anio      = (int) ($data['anio'] ?? 0);
            $fechaMesa = trim($data['fecha_mesa'] ?? '') ?: null;
            $aula      = trim($data['aula'] ?? '') ?: null;
            $horaMesa = trim($data['hora_mesa'] ?? '') ?: null;
            $tribunal = trim($data['tribunal'] ?? '') ?: null;
            $idDocente = (int) ($data['id_docente'] ?? 0) ?: null;
            $activa    = (bool) ($data['activa'] ?? true);

            if ($idMateria === 0 || $turno === '' || $anio === 0) {
                respond(['ok' => false, 'error' => 'Faltan campos obligatorios.'], 400);
            }
            $pdo->prepare(
                "UPDATE mesas_finales SET id_materia=?, id_docente=?, anio=?, turno=?, fecha_mesa=?, hora_mesa=?, aula=?, activa=?, tribunal=?, condicion=COALESCE(?, condicion) WHERE id_mesa=?"
            )->execute([$idMateria, $idDocente, $anio, $turno, $fechaMesa, $horaMesa, $aula, $activa, $tribunal, (isset($data['condicion']) ? ($data['condicion'] === 'libre' ? 'libre' : 'regular') : null), $idMesa]);
        }
        respond(['ok' => true]);
    }

    // ── Secretaría: mesas — inscriptos ────────────────────────────────────────
        // — Secretaria: mesas — eliminar ——————————————————————————
    // — Secretaria: actas de examen — mesas cerradas por materia ——
    if ($path === '/secretaria/actas-mesas/mesas-por-materia' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idMateria = (int) ($_GET['id_materia'] ?? 0);
        if ($idMateria === 0) respond(['ok' => false, 'error' => 'Falta id_materia.'], 400);

        $stmt = $pdo->prepare(
            "SELECT id_mesa, turno, anio, fecha_mesa
             FROM mesas_finales
             WHERE id_materia = ?
             ORDER BY anio DESC, fecha_mesa DESC NULLS LAST"
        );
        $stmt->execute([$idMateria]);
        respond(['ok' => true, 'mesas' => $stmt->fetchAll()]);
    }

    // — Secretaria: actas de examen — detalle de una mesa ——————
    if ($path === '/secretaria/actas-mesas/detalle' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idMesa = (int) ($_GET['id_mesa'] ?? 0);
        if ($idMesa === 0) respond(['ok' => false, 'error' => 'Falta id_mesa.'], 400);

        $stmtMesa = $pdo->prepare(
            "SELECT mf.id_mesa, mf.turno, mf.anio, mf.fecha_mesa, mf.tribunal,
                    m.nombre_materia, c.nombre_carrera,
                    d.nombre AS docente_nombre, d.apellido AS docente_apellido
             FROM mesas_finales mf
             JOIN materias m ON m.id_materia = mf.id_materia
             JOIN carreras c ON c.id_carrera = m.id_carrera
             LEFT JOIN docentes d ON d.id_docente = mf.id_docente
             WHERE mf.id_mesa = ?"
        );
        $stmtMesa->execute([$idMesa]);
        $mesa = $stmtMesa->fetch();
        if (!$mesa) respond(['ok' => false, 'error' => 'Mesa no encontrada.'], 404);

        $stmtAlumnos = $pdo->prepare(
            "SELECT im.id_inscripcion, e.apellido, e.nombre, e.dni, im.resultado, im.nota_obtenida
             FROM inscripciones_mesas im
             JOIN estudiantes e ON e.id_estudiante = im.id_estudiante
             WHERE im.id_mesa = ?
             ORDER BY e.apellido, e.nombre"
        );
        $stmtAlumnos->execute([$idMesa]);
        $alumnos = $stmtAlumnos->fetchAll();

        respond(['ok' => true, 'mesa' => $mesa, 'alumnos' => $alumnos]);
    }

    if (preg_match('#^/secretaria/mesas/(\d+)$#', $path, $m) && $_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $idMesa = (int) $m[1];
        try {
            $pdo->prepare("DELETE FROM mesas_finales WHERE id_mesa = ?")->execute([$idMesa]);
            respond(['ok' => true, 'message' => 'Mesa eliminada correctamente.']);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23503') {
                respond(['ok' => false, 'error' => 'No se puede eliminar: la mesa tiene estudiantes inscriptos.'], 409);
            }
            throw $e;
        }
    }

    if (preg_match('#^/secretaria/mesas/(\d+)/inscriptos$#', $path, $m) && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idMesa = (int) $m[1];
        $stmt   = $pdo->prepare(
            "SELECT im.id_inscripcion, im.estado_condicion, im.resultado, im.nota_obtenida, im.obs_mesa,
                    e.apellido, e.nombre, e.dni, e.correo
             FROM inscripciones_mesas im
             JOIN estudiantes e ON e.id_estudiante = im.id_estudiante
             WHERE im.id_mesa = ?
             ORDER BY e.apellido, e.nombre"
        );
        $stmt->execute([$idMesa]);
        respond(['ok' => true, 'inscriptos' => $stmt->fetchAll()]);
    }

    // ── Secretaría: mesas — verificar condición ───────────────────────────────
    if ($path === '/secretaria/mesas/verificar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data   = json_input();
        $idInsc = (int) ($data['id_inscripcion'] ?? 0);
        $estado = trim($data['estado_condicion'] ?? '');
        if ($idInsc === 0 || !in_array($estado, ['pendiente','apto','no_apto'], true)) {
            respond(['ok' => false, 'error' => 'Datos inválidos.'], 400);
        }
        $pdo->prepare(
            "UPDATE inscripciones_mesas SET estado_condicion = ?, condicion_verificada = ? WHERE id_inscripcion = ?"
        )->execute([$estado, $estado !== 'pendiente', $idInsc]);
        respond(['ok' => true]);
    }

    // ── Secretaría: mesas — cargar resultado ──────────────────────────────────
    if ($path === '/secretaria/mesas/resultado' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data      = json_input();
        $idInsc    = (int) ($data['id_inscripcion'] ?? 0);
        $resultado = trim($data['resultado'] ?? '');
        $nota      = isset($data['nota_obtenida']) && $data['nota_obtenida'] !== null ? (float) $data['nota_obtenida'] : null;
        $obs       = trim($data['obs_mesa'] ?? '') ?: null;

        if ($idInsc === 0 || !in_array($resultado, ['aprobado','reprobado','ausente'], true)) {
            respond(['ok' => false, 'error' => 'Datos inválidos.'], 400);
        }

        $pdo->prepare(
            "UPDATE inscripciones_mesas SET resultado = ?, nota_obtenida = ?, obs_mesa = ? WHERE id_inscripcion = ?"
        )->execute([$resultado, $nota, $obs, $idInsc]);

        respond(['ok' => true, 'message' => 'Resultado cargado correctamente.']);
    }

    // ── Docente: registro ─────────────────────────────────────────────────────
    if ($path === '/docente/registro' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data     = json_input();
        $apellido = trim($data['apellido'] ?? '');
        $nombre   = trim($data['nombre']   ?? '');
        $dni      = trim($data['dni']      ?? '');
        $email    = trim($data['email']    ?? '') ?: null;
        $materias = $data['materias']      ?? [];

        if ($apellido === '' || $nombre === '' || $dni === '') {
            respond(['ok' => false, 'error' => 'Apellido, nombre y DNI son obligatorios.'], 400);
        }
        if (!preg_match('/^\d{7,8}$/', $dni)) {
            respond(['ok' => false, 'error' => 'El DNI debe tener 7 u 8 dígitos numéricos.'], 400);
        }
        if (!is_array($materias) || count($materias) === 0) {
            respond(['ok' => false, 'error' => 'Seleccioná al menos una materia.'], 400);
        }

        // Verificar DNI único
        $check = $pdo->prepare("SELECT id_docente FROM docentes WHERE dni = ?");
        $check->execute([$dni]);
        if ($check->fetch()) {
            respond(['ok' => false, 'error' => 'Ya existe un docente con ese DNI.'], 409);
        }

        // Contraseña inicial = DNI
        $hash = password_hash($dni, PASSWORD_DEFAULT);

        $pdo->beginTransaction();

        // Insertar docente
        $pdo->prepare(
            "INSERT INTO docentes (apellido, nombre, dni, email, password_hash) VALUES (?, ?, ?, ?, ?)"
        )->execute([$apellido, $nombre, $dni, $email, $hash]);
        $idDocente = (int) $pdo->lastInsertId();

        // Asignar solo las materias seleccionadas por el docente
        $insMat = $pdo->prepare(
            "INSERT INTO docente_materias (id_docente, id_materia)
             VALUES (?, ?)
             ON CONFLICT DO NOTHING"
        );
        foreach ($materias as $idMateria) {
            $insMat->execute([$idDocente, (int) $idMateria]);
        }

        $pdo->commit();

        respond(['ok' => true, 'docente' => [
            'id_docente' => $idDocente,
            'apellido'   => $apellido,
            'nombre'     => $nombre,
            'dni'        => $dni,
            'email'      => $email,
        ]]);
    }

    // ── Docente: login por DNI ────────────────────────────────────────────────
    if ($path === '/docente/login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data     = json_input();
        $dni      = trim($data['dni'] ?? '');
        $password = trim($data['password'] ?? '');

        if ($dni === '' || $password === '') {
            respond(['ok' => false, 'error' => 'DNI y contraseña son obligatorios.'], 400);
        }

        $stmt = $pdo->prepare("SELECT * FROM docentes WHERE dni = ? AND activo = TRUE");
        $stmt->execute([$dni]);
        $docente = $stmt->fetch();

        if (!$docente || !password_verify($password, $docente['password_hash'])) {
            respond(['ok' => false, 'error' => 'DNI o contraseña incorrectos.'], 401);
        }

        respond(['ok' => true, 'token' => crear_sesion($pdo, 'docente', $dni), 'docente' => [
            'id_docente' => $docente['id_docente'],
            'apellido'   => $docente['apellido'],
            'nombre'     => $docente['nombre'],
            'dni'        => $docente['dni'],
            'email'      => $docente['email'],
        ]]);
    }

// Docente: cambiar su propia contrasena
if ($path === '/docente/cambiar-password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_input();
    $dni = trim($data['dni'] ?? '');
    $passwordActual = trim($data['password_actual'] ?? '');
    $passwordNueva = trim($data['password_nueva'] ?? '');
    if ($dni === '' || $passwordActual === '' || $passwordNueva === '') {
        respond(['ok' => false, 'error' => 'DNI, contrasena actual y nueva contrasena son obligatorios.'], 400);
    }
    if (strlen($passwordNueva) < 6) {
        respond(['ok' => false, 'error' => 'La nueva contrasena debe tener al menos 6 caracteres.'], 400);
    }
    $stmt = $pdo->prepare("SELECT * FROM docentes WHERE dni = ? AND activo = TRUE");
    $stmt->execute([$dni]);
    $docente = $stmt->fetch();
    if (!$docente || !password_verify($passwordActual, $docente['password_hash'])) {
        respond(['ok' => false, 'error' => 'DNI o contrasena actual incorrectos.'], 401);
    }
    $nuevoHash = password_hash($passwordNueva, PASSWORD_DEFAULT);
    $upd = $pdo->prepare("UPDATE docentes SET password_hash = ? WHERE id_docente = ?");
    $upd->execute([$nuevoHash, $docente['id_docente']]);
    respond(['ok' => true, 'mensaje' => 'Contrasena actualizada correctamente.']);
}

    // ── Docente: materias asignadas ───────────────────────────────────────────
    if ($path === '/docente/materias' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idDocente = (int) ($_GET['id_docente'] ?? 0);
        if ($idDocente === 0) respond(['ok' => false, 'error' => 'Falta id_docente.'], 400);

        $stmt = $pdo->prepare(
            "SELECT m.id_materia, m.nombre_materia, m.codigo_materia, m.formato, m.cuatrimestre, m.anio_plan,
                    c.nombre_carrera
             FROM docente_materias dm
             JOIN materias m ON m.id_materia = dm.id_materia
             JOIN carreras c ON c.id_carrera = m.id_carrera
             WHERE dm.id_docente = ? AND m.activa = TRUE
             ORDER BY c.nombre_carrera, m.nombre_materia"
        );
        $stmt->execute([$idDocente]);
        respond(['ok' => true, 'materias' => $stmt->fetchAll()]);
    }

    // ── Docente: alumnos de una cursada ───────────────────────────────────────
    if ($path === '/docente/cursadas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idMateria   = (int) ($_GET['id_materia'] ?? 0);
        $anioLectivo = (int) ($_GET['anio_cursada'] ?? date('Y'));

        if ($idMateria === 0) respond(['ok' => false, 'error' => 'Falta id_materia.'], 400);

        $stmt = $pdo->prepare(
            "SELECT im.id_inscripcion_materia, im.estado_secretaria, im.observaciones,
                    im.habilitada,
                    e.apellido, e.nombre, e.dni, e.correo,
                    cu.resultado AS resultado_cursada
             FROM inscripciones_materias im
             JOIN estudiantes e ON e.id_estudiante = im.id_estudiante
             LEFT JOIN cursadas cu ON cu.id_estudiante = im.id_estudiante
               AND cu.id_materia = im.id_materia
               AND cu.anio_cursada = im.anio_lectivo
             WHERE im.id_materia = ? AND im.anio_lectivo = ?
          AND im.estado_secretaria = 'habilitado'
             ORDER BY e.apellido, e.nombre"
        );
        $stmt->execute([$idMateria, $anioLectivo]);
        respond(['ok' => true, 'alumnos' => $stmt->fetchAll()]);
    }

    // ── Docente: guardar resultado de cursada ─────────────────────────────────
    if ($path === '/docente/cursadas/resultado' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data          = json_input();
        $idInscripcion = (int) ($data['id_inscripcion_materia'] ?? 0);
        $resultado     = trim($data['resultado'] ?? '');

        if ($idInscripcion === 0 || !in_array($resultado, ['aprobado','desaprobado','promocion','ausente','abandono'], true)) {
            respond(['ok' => false, 'error' => 'Datos inválidos.'], 400);
        }

        // Obtener datos de la inscripción
        $insc = $pdo->prepare(
            "SELECT id_estudiante, id_materia, anio_lectivo FROM inscripciones_materias WHERE id_inscripcion_materia = ?"
        );
        $insc->execute([$idInscripcion]);
        $ins = $insc->fetch();
        if (!$ins) respond(['ok' => false, 'error' => 'Inscripción no encontrada.'], 404);

        // Verificar si ya existe registro en cursadas
        $existeStmt = $pdo->prepare(
            "SELECT id_cursada FROM cursadas
             WHERE id_estudiante = ? AND id_materia = ? AND anio_cursada = ?
               AND cuatrimestre_cursada IS NULL"
        );
        $existeStmt->execute([$ins['id_estudiante'], $ins['id_materia'], $ins['anio_lectivo']]);
        $existe = $existeStmt->fetch();

        if ($existe) {
            $pdo->prepare(
                "UPDATE cursadas SET resultado = ?, fecha_resultado = CURRENT_DATE WHERE id_cursada = ?"
            )->execute([$resultado, $existe['id_cursada']]);
        } else {
            $pdo->prepare(
                "INSERT INTO cursadas (id_estudiante, id_materia, anio_cursada, cuatrimestre_cursada, resultado, fecha_resultado)
                 VALUES (?, ?, ?, NULL, ?, CURRENT_DATE)"
            )->execute([$ins['id_estudiante'], $ins['id_materia'], $ins['anio_lectivo'], $resultado]);
        }

        respond(['ok' => true]);
    }

    // ── Docente: mesas asignadas ──────────────────────────────────────────────
    if ($path === '/docente/mesas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idDocente = (int) ($_GET['id_docente'] ?? 0);
        if ($idDocente === 0) respond(['ok' => false, 'error' => 'Falta id_docente.'], 400);

        $stmt = $pdo->prepare(
            "SELECT mf.id_mesa, mf.anio, mf.turno, mf.fecha_mesa, mf.aula, mf.activa,
                    m.nombre_materia, c.nombre_carrera,
                    COUNT(im.id_inscripcion) AS total_inscriptos
             FROM mesas_finales mf
             JOIN materias m ON m.id_materia = mf.id_materia
             JOIN carreras c ON c.id_carrera = m.id_carrera
             LEFT JOIN inscripciones_mesas im ON im.id_mesa = mf.id_mesa
             WHERE mf.id_docente = ?
             GROUP BY mf.id_mesa, m.nombre_materia, c.nombre_carrera
             ORDER BY mf.anio DESC, mf.fecha_mesa DESC NULLS LAST"
        );
        $stmt->execute([$idDocente]);
        respond(['ok' => true, 'mesas' => $stmt->fetchAll()]);
    }

    // ── Docente: inscriptos de una mesa ───────────────────────────────────────
    if (preg_match('#^/docente/mesas/(\d+)/inscriptos$#', $path, $m) && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idMesa = (int) $m[1];
        $stmt   = $pdo->prepare(
            "SELECT im.id_inscripcion, im.estado_condicion, im.resultado, im.nota_obtenida,
                    e.apellido, e.nombre, e.dni
             FROM inscripciones_mesas im
             JOIN estudiantes e ON e.id_estudiante = im.id_estudiante
             WHERE im.id_mesa = ?
             ORDER BY e.apellido, e.nombre"
        );
        $stmt->execute([$idMesa]);
        respond(['ok' => true, 'inscriptos' => $stmt->fetchAll()]);
    }

    // ── Docente: guardar nota de examen final ─────────────────────────────────
    if ($path === '/docente/mesas/resultado' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data      = json_input();
        $idInsc    = (int) ($data['id_inscripcion'] ?? 0);
        $resultado = trim($data['resultado'] ?? '');
        $nota      = isset($data['nota_obtenida']) && $data['nota_obtenida'] !== null ? (float) $data['nota_obtenida'] : null;

        if ($idInsc === 0 || !in_array($resultado, ['aprobado','reprobado','ausente'], true)) {
            respond(['ok' => false, 'error' => 'Datos inválidos.'], 400);
        }

        $pdo->prepare(
            "UPDATE inscripciones_mesas SET resultado = ?, nota_obtenida = ? WHERE id_inscripcion = ?"
        )->execute([$resultado, $nota, $idInsc]);

        respond(['ok' => true]);
    }

    // ── TIC: nuevas materias pendientes de carga ─────────────────────────────
    if ($path === '/docente/materias/baja' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data       = json_input();
    $idDocente  = (int)($data['id_docente'] ?? 0);
    $idMateria  = (int)($data['id_materia'] ?? 0);

    if ($idDocente === 0 || $idMateria === 0) {
        respond(['ok' => false, 'error' => 'Faltan id_docente o id_materia.'], 400);
    }

    $del = $pdo->prepare("DELETE FROM docente_materias WHERE id_docente = ? AND id_materia = ?");
    $del->execute([$idDocente, $idMateria]);

    if ($del->rowCount() === 0) {
        respond(['ok' => false, 'error' => 'No se encontro esa materia asignada al docente.'], 404);
    }

    respond(['ok' => true, 'message' => 'Materia dada de baja correctamente.']);
}

if ($path === '/docente/materias/alta' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data       = json_input();
    $idDocente  = (int)($data['id_docente'] ?? 0);
    $idMateria  = (int)($data['id_materia'] ?? 0);

    if ($idDocente === 0 || $idMateria === 0) {
        respond(['ok' => false, 'error' => 'Faltan id_docente o id_materia.'], 400);
    }

    $check = $pdo->prepare("SELECT id_materia FROM materias WHERE id_materia = ?");
    $check->execute([$idMateria]);
    if (!$check->fetch()) {
        respond(['ok' => false, 'error' => 'La materia indicada no existe.'], 404);
    }

    $dup = $pdo->prepare("SELECT 1 FROM docente_materias WHERE id_docente = ? AND id_materia = ?");
    $dup->execute([$idDocente, $idMateria]);
    if ($dup->fetch()) {
        respond(['ok' => false, 'error' => 'El docente ya tiene asignada esa materia.'], 409);
    }

    $ins = $pdo->prepare("INSERT INTO docente_materias (id_docente, id_materia) VALUES (?, ?)");
    $ins->execute([$idDocente, $idMateria]);

    respond(['ok' => true, 'message' => 'Materia agregada correctamente.']);
}

if ($path === '/tic/nuevas-materias' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query(
            "SELECT im.id_inscripcion_materia, im.tipo_inscripcion,
                    e.id_estudiante, e.apellido, e.nombre, e.dni, e.correo,
                    m.nombre_materia, c.nombre_carrera
             FROM inscripciones_materias im
             JOIN estudiantes e ON e.id_estudiante = im.id_estudiante
             JOIN materias m ON m.id_materia = im.id_materia
             JOIN carreras c ON c.id_carrera = m.id_carrera
             WHERE im.tipo_inscripcion = 'manual'
               AND im.habilitada = TRUE
               AND im.ingresado_plataforma = FALSE
               AND e.estado_general IN ('aprobado_secretaria','cargado_plataforma')
             ORDER BY e.apellido, e.nombre, m.nombre_materia"
        );
        respond(['ok' => true, 'materias' => $stmt->fetchAll()]);
    }

    // -- TIC: inscriptos actuales por materia (en curso) --
    // -- TIC: materias de un profesorado --
    if ($path === '/tic/materias-por-carrera' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idCarrera = (int) ($_GET['id_carrera'] ?? 0);
        if ($idCarrera === 0) respond(['ok' => false, 'error' => 'Falta id_carrera.'], 400);

        $stmt = $pdo->prepare(
            "SELECT id_materia, nombre_materia
             FROM materias
             WHERE id_carrera = ?
             ORDER BY nombre_materia"
        );
        $stmt->execute([$idCarrera]);
        respond(['ok' => true, 'materias' => $stmt->fetchAll()]);
    }

    // -- TIC: alumnos inscriptos (en curso) de una materia especifica --
    if ($path === '/tic/alumnos-por-materia' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idMateria = (int) ($_GET['id_materia'] ?? 0);
        if ($idMateria === 0) respond(['ok' => false, 'error' => 'Falta id_materia.'], 400);

        $stmt = $pdo->prepare(
            "SELECT e.apellido, e.nombre, e.dni, e.correo
             FROM inscripciones_materias im
             JOIN estudiantes e ON e.id_estudiante = im.id_estudiante
             WHERE im.id_materia = ?
               AND im.estado_secretaria = 'habilitado'
             ORDER BY e.apellido, e.nombre"
        );
        $stmt->execute([$idMateria]);
        $alumnos = $stmt->fetchAll();
        respond(['ok' => true, 'alumnos' => $alumnos, 'cantidad' => count($alumnos)]);
    }

    if ($path === '/tic/inscriptos-por-materia' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idCarrera = (int) ($_GET['id_carrera'] ?? 0);

        $sql = "SELECT c.nombre_carrera, m.nombre_materia, m.id_materia,
                       COUNT(im.id_inscripcion_materia) AS inscriptos
                FROM materias m
                JOIN carreras c ON c.id_carrera = m.id_carrera
                LEFT JOIN inscripciones_materias im
                    ON im.id_materia = m.id_materia
                   AND im.estado_secretaria = 'habilitado'";

        $params = [];
        if ($idCarrera !== 0) {
            $sql .= " WHERE c.id_carrera = ?";
            $params[] = $idCarrera;
        }

        $sql .= " GROUP BY c.nombre_carrera, m.nombre_materia, m.id_materia
                  ORDER BY c.nombre_carrera, m.nombre_materia";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        respond(['ok' => true, 'materias' => $stmt->fetchAll()]);
    }

    // ── TIC: marcar materia como cargada en plataforma ────────────────────────
    if ($path === '/tic/cargar-materia' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data  = json_input();
        $idInsc = (int) ($data['id_inscripcion_materia'] ?? 0);
        if ($idInsc === 0) respond(['ok' => false, 'error' => 'Datos inválidos.'], 400);

        $pdo->prepare(
            "UPDATE inscripciones_materias SET ingresado_plataforma = TRUE WHERE id_inscripcion_materia = ?"
        )->execute([$idInsc]);

        respond(['ok' => true]);
    }

    // ── Alumno: historial completo de cursadas ───────────────────────────────
    if ($path === '/alumno/historial-cursadas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $dni = trim($_GET['dni'] ?? '');
        if ($dni === '') respond(['ok' => false, 'error' => 'Falta el DNI.'], 400);

        $estStmt = $pdo->prepare("SELECT id_estudiante FROM estudiantes WHERE dni = ?");
        $estStmt->execute([$dni]);
        $est = $estStmt->fetch();
        if (!$est) respond(['ok' => false, 'error' => 'Estudiante no encontrado.'], 404);

        $stmt = $pdo->prepare(
            "SELECT cu.resultado, cu.anio_cursada, cu.fecha_resultado,
                    m.nombre_materia, c.nombre_carrera
             FROM cursadas cu
             JOIN materias m ON m.id_materia = cu.id_materia
             JOIN carreras c ON c.id_carrera = m.id_carrera
             WHERE cu.id_estudiante = ?
               AND cu.resultado IS NOT NULL
             ORDER BY cu.anio_cursada DESC, c.nombre_carrera, m.nombre_materia"
        );
        $stmt->execute([$est['id_estudiante']]);
        respond(['ok' => true, 'cursadas' => $stmt->fetchAll()]);
    }

    // ── Alumno: mesas disponibles para inscribirse ───────────────────────────
    if ($path === '/alumno/mesas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $dni = trim($_GET['dni'] ?? '');
        if ($dni === '') respond(['ok' => false, 'error' => 'Falta el DNI.'], 400);

        $estStmt = $pdo->prepare("SELECT id_estudiante FROM estudiantes WHERE dni = ?");
        $estStmt->execute([$dni]);
        $est = $estStmt->fetch();
        if (!$est) respond(['ok' => false, 'error' => 'Estudiante no encontrado.'], 404);

        $stmt = $pdo->prepare(
            "SELECT mf.id_mesa, mf.turno, mf.anio, mf.fecha_mesa, mf.aula, mf.condicion,
                    m.nombre_materia, c.nombre_carrera,
                    COALESCE(d.apellido || ', ' || d.nombre, '') AS docente_nombre,
                    EXISTS(
                        SELECT 1 FROM inscripciones_mesas im2
                        WHERE im2.id_mesa = mf.id_mesa AND im2.id_estudiante = ?
                    ) AS inscripto
             FROM mesas_finales mf
             JOIN materias m ON m.id_materia = mf.id_materia
             JOIN carreras c ON c.id_carrera = m.id_carrera
             LEFT JOIN docentes d ON d.id_docente = mf.id_docente
             WHERE mf.activa = TRUE
               AND m.id_carrera IN (
                   SELECT id_carrera FROM estudiante_carreras WHERE id_estudiante = ?
                   UNION
                   SELECT id_carrera FROM estudiantes WHERE id_estudiante = ?
               )
             ORDER BY mf.fecha_mesa ASC NULLS LAST, m.nombre_materia"
        );
        $stmt->execute([$est['id_estudiante'], $est['id_estudiante'], $est['id_estudiante']]);
        respond(['ok' => true, 'mesas' => $stmt->fetchAll()]);
    }

    // ── Alumno: inscribirse a una mesa ────────────────────────────────────────
    if ($path === '/alumno/inscribir-mesa' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data   = json_input();
        $dni    = trim($data['dni'] ?? '');
        $idMesa = (int) ($data['id_mesa'] ?? 0);

        if ($dni === '' || $idMesa === 0) respond(['ok' => false, 'error' => 'Datos incompletos.'], 400);

        $estStmt = $pdo->prepare("SELECT id_estudiante, estado_general FROM estudiantes WHERE dni = ?");
        $estStmt->execute([$dni]);
        $est = $estStmt->fetch();
        if (!$est) respond(['ok' => false, 'error' => 'Estudiante no encontrado.'], 404);

        if (!in_array($est['estado_general'], ['aprobado_secretaria','cargado_plataforma'])) {
            respond(['ok' => false, 'error' => 'Tu inscripción todavía no fue aprobada por Secretaría.'], 403);
        }

        $mesaStmt = $pdo->prepare("SELECT id_mesa FROM mesas_finales WHERE id_mesa = ? AND activa = TRUE");
        $mesaStmt->execute([$idMesa]);
        if (!$mesaStmt->fetch()) respond(['ok' => false, 'error' => 'La mesa no está disponible.'], 400);

        $pdo->prepare(
            "INSERT INTO inscripciones_mesas (id_estudiante, id_mesa)
             VALUES (?, ?) ON CONFLICT (id_estudiante, id_mesa) DO NOTHING"
        )->execute([$est['id_estudiante'], $idMesa]);

        respond(['ok' => true, 'message' => 'Inscripción registrada. Secretaría verificará tu condición.']);
    }

    // — Alumno: constancia de inscripcion a mesa —————————————
    if ($path === '/alumno/constancia-mesa' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $dni    = trim($_GET['dni'] ?? '');
        $idMesa = (int) ($_GET['id_mesa'] ?? 0);
        if ($dni === '' || $idMesa === 0) {
            respond(['ok' => false, 'error' => 'Datos incompletos.'], 400);
        }

        $stmt = $pdo->prepare(
            "SELECT e.nombre, e.apellido, e.dni,
                    c.nombre_carrera,
                    m.nombre_materia,
                    mf.turno, mf.anio, mf.fecha_mesa, mf.hora_mesa, mf.aula,
                    d.nombre AS docente_nombre, d.apellido AS docente_apellido,
                    im.fecha_inscripcion
             FROM inscripciones_mesas im
             JOIN estudiantes e   ON e.id_estudiante = im.id_estudiante
             JOIN mesas_finales mf ON mf.id_mesa = im.id_mesa
             JOIN materias m      ON m.id_materia = mf.id_materia
             JOIN carreras c      ON c.id_carrera = m.id_carrera
             LEFT JOIN docentes d ON d.id_docente = mf.id_docente
             WHERE e.dni = ? AND im.id_mesa = ?"
        );
        $stmt->execute([$dni, $idMesa]);
        $row = $stmt->fetch();
        if (!$row) {
            respond(['ok' => false, 'error' => 'No se encontro la inscripcion.'], 404);
        }

        respond(['ok' => true, 'constancia' => $row]);
    }

    // ── Alumno: resultados de exámenes finales ────────────────────────────────
    if ($path === '/alumno/resultados-finales' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $dni = trim($_GET['dni'] ?? '');
        if ($dni === '') respond(['ok' => false, 'error' => 'Falta el DNI.'], 400);

        $estStmt = $pdo->prepare("SELECT id_estudiante FROM estudiantes WHERE dni = ?");
        $estStmt->execute([$dni]);
        $est = $estStmt->fetch();
        if (!$est) respond(['ok' => false, 'error' => 'Estudiante no encontrado.'], 404);

        $stmt = $pdo->prepare(
            "SELECT im.resultado, im.nota_obtenida,
                    mf.turno, mf.anio, mf.fecha_mesa,
                    m.nombre_materia, c.nombre_carrera
             FROM inscripciones_mesas im
             JOIN mesas_finales mf ON mf.id_mesa = im.id_mesa
             JOIN materias m ON m.id_materia = mf.id_materia
             JOIN carreras c ON c.id_carrera = m.id_carrera
             WHERE im.id_estudiante = ?
               AND im.resultado IS NOT NULL
             ORDER BY mf.fecha_mesa DESC NULLS LAST"
        );
        $stmt->execute([$est['id_estudiante']]);
        respond(['ok' => true, 'resultados' => $stmt->fetchAll()]);
    }

    // ── Directivos: estadísticas de mesas finales ─────
    if ($path === '/directivos/estadisticas-finales' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        // Filtros: anio (año de la mesa), turno, condicion (regular/libre), id_carrera (detalle por materia)
        $anio      = (int) ($_GET['anio'] ?? 0);
        $turno     = trim($_GET['turno'] ?? '');
        $condicion = trim($_GET['condicion'] ?? '');
        $idCarrera = (int) ($_GET['id_carrera'] ?? 0);
        $where = [];
        $params = [];
        if ($anio > 0)        { $where[] = "m.anio = ?";       $params[] = $anio; }
        if ($turno !== '')    { $where[] = "m.turno = ?";      $params[] = $turno; }
        if (in_array($condicion, ['regular', 'libre'], true)) { $where[] = "m.condicion = ?"; $params[] = $condicion; }
        if ($idCarrera > 0)   { $where[] = "ma.id_carrera = ?"; $params[] = $idCarrera; }
        // Sin carrera: una fila por turno y carrera. Con carrera: una fila por turno y materia.
        $grupo = $idCarrera > 0
            ? "ma.id_materia AS id_grupo, ma.nombre_materia AS grupo"
            : "c.id_carrera AS id_grupo, c.nombre_carrera AS grupo";
        $sql = "SELECT m.anio, m.turno, $grupo,
                       COUNT(*)::int AS anotados,
                       (COUNT(*) FILTER (WHERE im.resultado IN ('aprobado','reprobado')))::int AS presentes,
                       (COUNT(*) FILTER (WHERE im.resultado = 'aprobado'))::int  AS aprobados,
                       (COUNT(*) FILTER (WHERE im.resultado = 'reprobado'))::int AS desaprobados,
                       (COUNT(*) FILTER (WHERE im.resultado = 'ausente'))::int   AS ausentes,
                       (COUNT(*) FILTER (WHERE im.resultado IS NULL))::int       AS sin_cargar,
                       ROUND(AVG(im.nota_obtenida) FILTER (WHERE im.resultado IN ('aprobado','reprobado')), 2) AS promedio
                FROM inscripciones_mesas im
                JOIN mesas_finales m ON m.id_mesa = im.id_mesa
                JOIN materias ma     ON ma.id_materia = m.id_materia
                JOIN carreras c      ON c.id_carrera = ma.id_carrera"
             . ($where ? " WHERE " . implode(' AND ', $where) : "")
             . " GROUP BY 1, 2, 3, 4 ORDER BY 1 DESC, 2, 4";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $filas  = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $anios  = $pdo->query("SELECT DISTINCT anio FROM mesas_finales ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN);
        $turnos = $pdo->query("SELECT DISTINCT turno FROM mesas_finales ORDER BY turno")->fetchAll(PDO::FETCH_COLUMN);
        $carrera = null;
        if ($idCarrera > 0) {
            $st = $pdo->prepare("SELECT nombre_carrera FROM carreras WHERE id_carrera = ?");
            $st->execute([$idCarrera]);
            $carrera = $st->fetchColumn() ?: null;
        }
        respond(['ok' => true, 'anios' => $anios, 'turnos' => $turnos, 'carrera' => $carrera, 'filas' => $filas]);
    }

    // ── Directivos: estadísticas de cursadas ──────────
    if ($path === '/directivos/estadisticas-cursadas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        // Base: inscripciones habilitadas por secretaría, con el resultado de su cursada (si existe).
        // Las cursadas con resultado pero sin inscripción habilitada se informan aparte (historial).
        $anio      = (int) ($_GET['anio'] ?? 0);
        $idCarrera = (int) ($_GET['id_carrera'] ?? 0);
        $porMateria = $idCarrera > 0;

        $fi = []; $pi = [];
        $fc = []; $pc = [];
        if ($anio > 0)      { $fi[] = "im.anio_lectivo = ?"; $pi[] = $anio; $fc[] = "c.anio_cursada = ?"; $pc[] = $anio; }
        if ($idCarrera > 0) { $fi[] = "ma.id_carrera = ?";   $pi[] = $idCarrera; $fc[] = "ma.id_carrera = ?"; $pc[] = $idCarrera; }
        $keyCol = $porMateria ? "ma.id_materia" : "ma.id_carrera";

        $stmt = $pdo->prepare(
            "SELECT im.anio_lectivo AS anio, $keyCol AS id_grupo,
                    COUNT(*)::int AS inscriptos,
                    (COUNT(*) FILTER (WHERE cu.resultado = 'aprobado'))::int    AS aprobados,
                    (COUNT(*) FILTER (WHERE cu.resultado = 'promocion'))::int   AS promocionados,
                    (COUNT(*) FILTER (WHERE cu.resultado = 'desaprobado'))::int AS desaprobados,
                    (COUNT(*) FILTER (WHERE cu.resultado = 'abandono'))::int    AS abandonos,
                    (COUNT(*) FILTER (WHERE cu.resultado = 'ausente'))::int     AS ausentes,
                    (COUNT(*) FILTER (WHERE cu.resultado IS NULL))::int         AS sin_resultado
             FROM inscripciones_materias im
             JOIN materias ma ON ma.id_materia = im.id_materia
             LEFT JOIN LATERAL (
                 SELECT c.resultado FROM cursadas c
                 WHERE c.id_estudiante = im.id_estudiante
                   AND c.id_materia   = im.id_materia
                   AND c.anio_cursada = im.anio_lectivo
                 ORDER BY (c.resultado IS NULL), c.fecha_resultado DESC NULLS LAST, c.id_cursada DESC
                 LIMIT 1
             ) cu ON TRUE
             WHERE im.estado_secretaria = 'habilitado'" . ($fi ? " AND " . implode(' AND ', $fi) : "") . "
             GROUP BY 1, 2"
        );
        $stmt->execute($pi);
        $base = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare(
            "SELECT c.anio_cursada AS anio, $keyCol AS id_grupo, COUNT(*)::int AS historial
             FROM cursadas c
             JOIN materias ma ON ma.id_materia = c.id_materia
             WHERE c.resultado IS NOT NULL
               AND NOT EXISTS (
                   SELECT 1 FROM inscripciones_materias im
                   WHERE im.id_estudiante = c.id_estudiante
                     AND im.id_materia    = c.id_materia
                     AND im.anio_lectivo  = c.anio_cursada
                     AND im.estado_secretaria = 'habilitado')" . ($fc ? " AND " . implode(' AND ', $fc) : "") . "
             GROUP BY 1, 2"
        );
        $stmt->execute($pc);
        $hist = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Nombres de los grupos
        $nombres = $porMateria
            ? $pdo->query("SELECT id_materia, nombre_materia FROM materias")->fetchAll(PDO::FETCH_KEY_PAIR)
            : $pdo->query("SELECT id_carrera, nombre_carrera FROM carreras")->fetchAll(PDO::FETCH_KEY_PAIR);

        $vacio = ['inscriptos' => 0, 'aprobados' => 0, 'promocionados' => 0, 'desaprobados' => 0,
                  'abandonos' => 0, 'ausentes' => 0, 'sin_resultado' => 0, 'historial' => 0];
        $filas = [];
        foreach ($base as $r) {
            $k = $r['anio'] . '-' . $r['id_grupo'];
            $filas[$k] = array_merge($vacio, $r);
        }
        foreach ($hist as $r) {
            $k = $r['anio'] . '-' . $r['id_grupo'];
            if (!isset($filas[$k])) $filas[$k] = array_merge($vacio, ['anio' => $r['anio'], 'id_grupo' => $r['id_grupo']]);
            $filas[$k]['historial'] = (int) $r['historial'];
        }
        foreach ($filas as &$f) {
            $f['anio'] = (int) $f['anio'];
            $f['id_grupo'] = (int) $f['id_grupo'];
            $f['grupo'] = $nombres[$f['id_grupo']] ?? '—';
        }
        unset($f);
        $filas = array_values($filas);
        usort($filas, fn($a, $b) => [$b['anio'], $a['grupo']] <=> [$a['anio'], $b['grupo']]);

        $anios = $pdo->query("SELECT anio FROM (SELECT anio_lectivo AS anio FROM inscripciones_materias
                              UNION SELECT anio_cursada FROM cursadas) x
                              WHERE anio IS NOT NULL ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN);
        $carrera = $porMateria ? ($pdo->query("SELECT nombre_carrera FROM carreras WHERE id_carrera = " . $idCarrera)->fetchColumn() ?: null) : null;
        respond(['ok' => true, 'anios' => $anios, 'carrera' => $carrera, 'filas' => $filas]);
    }

    // ── Directivos: login ───────────────────────────────────────────────────
    if ($path === '/directivos/login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data     = json_input();
        $password = trim($data['password'] ?? '');
        if ($password === getenv('DIRECTIVOS_PASSWORD')) {
            respond(['ok' => true, 'token' => crear_sesion($pdo, 'directivos')]);
        }
        respond(['ok' => false, 'error' => 'Clave incorrecta.'], 401);
    }

    // ── Directivos: alumnos activos por carrera ─────────────────────────────
    if ($path === '/directivos/alumnos-por-carrera' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query(
            "SELECT c.nombre_carrera, COUNT(e.id_estudiante) AS total_activos
             FROM carreras c
             LEFT JOIN estudiantes e ON e.id_carrera = c.id_carrera
               AND e.estado_general NOT IN ('rechazado', 'inactivo')
             GROUP BY c.nombre_carrera
             ORDER BY c.nombre_carrera"
        );
        respond(['ok' => true, 'reporte' => $stmt->fetchAll()]);
    }

    // ── Directivos: alumnos por anio ────────────────────────────────────────
    if ($path === '/directivos/alumnos-por-anio' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmtGen = $pdo->query(
            "SELECT anio_actual, COUNT(*) AS total
             FROM estudiantes
             WHERE estado_general NOT IN ('rechazado', 'inactivo')
             GROUP BY anio_actual
             ORDER BY anio_actual"
        );
        $stmtCar = $pdo->query(
            "SELECT c.nombre_carrera, e.anio_actual, COUNT(*) AS total
             FROM estudiantes e
             JOIN carreras c ON c.id_carrera = e.id_carrera
             WHERE e.estado_general NOT IN ('rechazado', 'inactivo')
             GROUP BY c.nombre_carrera, e.anio_actual
             ORDER BY c.nombre_carrera, e.anio_actual"
        );
        respond(['ok' => true, 'general' => $stmtGen->fetchAll(), 'por_carrera' => $stmtCar->fetchAll()]);
    }

    // ── Directivos: docentes por carrera ────────────────────────────────────
    if ($path === '/directivos/docentes-por-carrera' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query(
            "SELECT c.nombre_carrera, COUNT(DISTINCT dm.id_docente) AS total_docentes
             FROM carreras c
             JOIN materias m ON m.id_carrera = c.id_carrera
             JOIN docente_materias dm ON dm.id_materia = m.id_materia
             JOIN docentes d ON d.id_docente = dm.id_docente AND d.activo = TRUE
             GROUP BY c.nombre_carrera
             ORDER BY c.nombre_carrera"
        );
        respond(['ok' => true, 'reporte' => $stmt->fetchAll()]);
    }

    // ── Directivos: buscar alumnos ──────────────────────────────────────────
    if ($path === '/directivos/alumnos-buscar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $q         = trim($_GET['q'] ?? '');
        $idCarrera = (int) ($_GET['id_carrera'] ?? 0);
        $anio      = (int) ($_GET['anio'] ?? 0);

        $sql = "SELECT e.apellido, e.nombre, e.dni, c.nombre_carrera, e.anio_actual, e.estado_general
                FROM estudiantes e
                JOIN carreras c ON c.id_carrera = e.id_carrera
                WHERE 1=1";
        $params = [];
        if ($q !== '') {
            $sql .= " AND (e.apellido ILIKE ? OR e.nombre ILIKE ? OR e.dni ILIKE ?)";
            $like = '%' . $q . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        if ($idCarrera > 0) {
            $sql .= " AND e.id_carrera = ?";
            $params[] = $idCarrera;
        }
        if ($anio > 0) {
            $sql .= " AND e.anio_actual = ?";
            $params[] = $anio;
        }
        $sql .= " ORDER BY e.apellido, e.nombre LIMIT 100";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        respond(['ok' => true, 'alumnos' => $stmt->fetchAll()]);
    }

    // ── Directivos: buscar docentes ─────────────────────────────────────────
    if ($path === '/directivos/docentes-buscar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $q         = trim($_GET['q'] ?? '');
        $idCarrera = (int) ($_GET['id_carrera'] ?? 0);

        $sql = "SELECT d.id_docente, d.apellido, d.nombre, d.email,
                       STRING_AGG(DISTINCT c.nombre_carrera, ', ' ORDER BY c.nombre_carrera) AS carreras_str
                FROM docentes d
                JOIN docente_materias dm ON dm.id_docente = d.id_docente
                JOIN materias m ON m.id_materia = dm.id_materia
                JOIN carreras c ON c.id_carrera = m.id_carrera
                WHERE d.activo = TRUE";
        $params = [];
        if ($q !== '') {
            $sql .= " AND (d.apellido ILIKE ? OR d.nombre ILIKE ?)";
            $like = '%' . $q . '%';
            $params[] = $like; $params[] = $like;
        }
        if ($idCarrera > 0) {
            $sql .= " AND c.id_carrera = ?";
            $params[] = $idCarrera;
        }
        $sql .= " GROUP BY d.id_docente, d.apellido, d.nombre, d.email
                  ORDER BY d.apellido, d.nombre LIMIT 100";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $docentes = $stmt->fetchAll();
        foreach ($docentes as &$doc) {
            $doc['carreras'] = $doc['carreras_str'] ? explode(', ', $doc['carreras_str']) : [];
            unset($doc['carreras_str']);
        }
        unset($doc);
        respond(['ok' => true, 'docentes' => $docentes]);
    }


    // TIC: generar y descargar backup de la base de datos
    
    // ========== RECURSOS (TIC + Docente) ==========

    // TIC: listar catalogo de recursos
    if ($path === '/tic/recursos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query("SELECT id_recurso, nombre, cantidad, estado, activo FROM recursos ORDER BY nombre");
        respond(['ok' => true, 'recursos' => $stmt->fetchAll()]);
    }

    // TIC: crear recurso
    
    // TIC: cambiar estado de un recurso (disponible / en_reparacion / baja)
    if ($path === '/tic/recursos/estado' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $idRecurso = (int) ($data['id_recurso'] ?? 0);
        $estado = $data['estado'] ?? '';

        if ($idRecurso === 0) {
            respond(['ok' => false, 'error' => 'Falta id_recurso.'], 400);
        }
        if (!in_array($estado, ['disponible', 'en_reparacion', 'baja'], true)) {
            respond(['ok' => false, 'error' => 'Estado invalido.'], 400);
        }

        $stmt = $pdo->prepare("UPDATE recursos SET estado = ? WHERE id_recurso = ?");
        $stmt->execute([$estado, $idRecurso]);

        respond(['ok' => true, 'message' => 'Estado actualizado correctamente.']);
    }

    if ($path === '/tic/recursos/crear' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $nombre = trim($data['nombre'] ?? '');
        $cantidad = (int) ($data['cantidad'] ?? 1);
        $estado = $data['estado'] ?? 'disponible';

        if ($nombre === '') {
            respond(['ok' => false, 'error' => 'Falta el nombre del recurso.'], 400);
        }
        if ($cantidad < 1) {
            respond(['ok' => false, 'error' => 'La cantidad debe ser al menos 1.'], 400);
        }
        if (!in_array($estado, ['disponible', 'en_reparacion', 'baja'], true)) {
            respond(['ok' => false, 'error' => 'Estado invalido.'], 400);
        }

        $stmt = $pdo->prepare("INSERT INTO recursos (nombre, cantidad, estado) VALUES (?, ?, ?)");
        $stmt->execute([$nombre, $cantidad, $estado]);

        respond(['ok' => true, 'message' => 'Recurso creado correctamente.']);
    }

    // TIC: listado completo de reservas (para saber a quien armarle el recurso)
    if ($path === '/tic/reservas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query(
            "SELECT r.id_reserva, r.fecha, r.hora_inicio, r.hora_fin, r.aula, r.estado,
                    rec.nombre AS recurso,
                    d.apellido AS docente_apellido, d.nombre AS docente_nombre,
                    m.nombre_materia AS materia
             FROM reservas_recursos r
             JOIN recursos rec ON rec.id_recurso = r.id_recurso
             JOIN docentes d ON d.id_docente = r.id_docente
             LEFT JOIN materias m ON m.id_materia = r.id_materia
             WHERE r.estado != 'cancelada'
             ORDER BY r.fecha, r.hora_inicio"
        );
        respond(['ok' => true, 'reservas' => $stmt->fetchAll()]);
    }

    // TIC: dar de baja cualquier reserva
    if ($path === '/tic/reservas/baja' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $idReserva = (int) ($data['id_reserva'] ?? 0);
        if ($idReserva === 0) {
            respond(['ok' => false, 'error' => 'Falta id_reserva.'], 400);
        }
        $stmt = $pdo->prepare("UPDATE reservas_recursos SET estado = 'cancelada' WHERE id_reserva = ?");
        $stmt->execute([$idReserva]);
        respond(['ok' => true, 'message' => 'Reserva cancelada correctamente.']);
    }

    // Docente: recursos disponibles para reservar
    if ($path === '/docente/recursos-disponibles' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query("SELECT id_recurso, nombre FROM recursos WHERE activo = TRUE AND estado = 'disponible' ORDER BY nombre");
        respond(['ok' => true, 'recursos' => $stmt->fetchAll()]);
    }

    // Docente: crear reserva
    if ($path === '/docente/reservas/crear' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $idDocente = (int) ($data['id_docente'] ?? 0);
        $idRecurso = (int) ($data['id_recurso'] ?? 0);
        $idMateria = isset($data['id_materia']) && $data['id_materia'] !== '' ? (int) $data['id_materia'] : null;
        $fecha = trim($data['fecha'] ?? '');
        $horaInicio = trim($data['hora_inicio'] ?? '');
        $aula = trim($data['aula'] ?? '');

        if ($idDocente === 0 || $idRecurso === 0 || $fecha === '' || $horaInicio === '') {
            respond(['ok' => false, 'error' => 'Faltan datos obligatorios.'], 400);
        }

        $fechaObj = DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$fechaObj) {
            respond(['ok' => false, 'error' => 'Fecha invalida.'], 400);
        }

        $hoy = new DateTime('today');
        $limite = (clone $hoy)->modify('+3 days');
        if ($fechaObj < $hoy || $fechaObj > $limite) {
            respond(['ok' => false, 'error' => 'La reserva debe hacerse con hasta 3 dias de anticipacion.'], 400);
        }

        $diaSemana = (int) $fechaObj->format('N'); // 1=lunes .. 7=domingo
        if ($diaSemana > 5) {
            respond(['ok' => false, 'error' => 'Solo se puede reservar de lunes a viernes.'], 400);
        }

        $horaInicioObj = DateTime::createFromFormat('H:i', $horaInicio);
        if (!$horaInicioObj) {
            respond(['ok' => false, 'error' => 'Hora invalida.'], 400);
        }
        $horaFinObj = (clone $horaInicioObj)->modify('+2 hours');
        $horaFin = $horaFinObj->format('H:i');

        $chkRecurso = $pdo->prepare("SELECT 1 FROM recursos WHERE id_recurso = ? AND activo = TRUE AND estado = 'disponible'");
        $chkRecurso->execute([$idRecurso]);
        if (!$chkRecurso->fetch()) {
            respond(['ok' => false, 'error' => 'El recurso no esta disponible.'], 404);
        }

        // Validar superposicion de horarios para ese recurso y fecha
        $solap = $pdo->prepare(
            "SELECT 1 FROM reservas_recursos
             WHERE id_recurso = ? AND fecha = ? AND estado = 'activa'
               AND NOT (hora_fin <= ? OR hora_inicio >= ?)"
        );
        $solap->execute([$idRecurso, $fecha, $horaInicio, $horaFin]);
        if ($solap->fetch()) {
            respond(['ok' => false, 'error' => 'El recurso ya esta reservado en ese horario.'], 409);
        }

        $ins = $pdo->prepare(
            "INSERT INTO reservas_recursos (id_recurso, id_docente, id_materia, fecha, hora_inicio, hora_fin, aula)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $ins->execute([$idRecurso, $idDocente, $idMateria, $fecha, $horaInicio, $horaFin, $aula !== '' ? $aula : null]);

        respond(['ok' => true, 'message' => 'Reserva realizada correctamente.']);
    }

    // Docente: listar mis reservas
    if ($path === '/docente/reservas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idDocente = (int) ($_GET['id_docente'] ?? 0);
        if ($idDocente === 0) {
            respond(['ok' => false, 'error' => 'Falta id_docente.'], 400);
        }
        $stmt = $pdo->prepare(
            "SELECT r.id_reserva, r.fecha, r.hora_inicio, r.hora_fin, r.aula, r.estado,
                    rec.nombre AS recurso,
                    m.nombre_materia AS materia
             FROM reservas_recursos r
             JOIN recursos rec ON rec.id_recurso = r.id_recurso
             LEFT JOIN materias m ON m.id_materia = r.id_materia
             WHERE r.id_docente = ? AND r.estado != 'cancelada'
             ORDER BY r.fecha, r.hora_inicio"
        );
        $stmt->execute([$idDocente]);
        respond(['ok' => true, 'reservas' => $stmt->fetchAll()]);
    }

    // Docente: dar de baja mi reserva
    if ($path === '/docente/reservas/baja' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $idDocente = (int) ($data['id_docente'] ?? 0);
        $idReserva = (int) ($data['id_reserva'] ?? 0);
        if ($idDocente === 0 || $idReserva === 0) {
            respond(['ok' => false, 'error' => 'Faltan datos.'], 400);
        }
        $stmt = $pdo->prepare("UPDATE reservas_recursos SET estado = 'cancelada' WHERE id_reserva = ? AND id_docente = ?");
        $stmt->execute([$idReserva, $idDocente]);
        if ($stmt->rowCount() === 0) {
            respond(['ok' => false, 'error' => 'No se encontro la reserva.'], 404);
        }
        respond(['ok' => true, 'message' => 'Reserva cancelada correctamente.']);
    }

    // ========== FIN RECURSOS ==========

    if ($path === '/tic/backup-db' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $password = trim($data['password'] ?? '');
        if ($password !== getenv('TIC_PASSWORD')) {
            respond(['ok' => false, 'error' => 'Clave de TIC incorrecta.'], 401);
        }

        $dbHost = getenv('DB_HOST') ?: 'db';
        $dbName = getenv('DB_NAME') ?: 'ifdc';
        $dbUser = getenv('DB_USER') ?: 'ifdc_user';
        $dbPass = getenv('DB_PASS') ?: 'ifdc_pass';

        $fecha = date('Ymd_His');
        $nombreArchivo = "sysifdc_db_{$fecha}.sql";
        $rutaArchivo = "/tmp/{$nombreArchivo}";

        putenv("PGPASSWORD={$dbPass}");
        $comando = sprintf(
            'pg_dump -h %s -U %s -d %s > %s 2>&1',
            escapeshellarg($dbHost),
            escapeshellarg($dbUser),
            escapeshellarg($dbName),
            escapeshellarg($rutaArchivo)
        );
        exec($comando, $salida, $codigoRetorno);
        putenv('PGPASSWORD');

        if ($codigoRetorno !== 0 || !file_exists($rutaArchivo)) {
            respond(['ok' => false, 'error' => 'No se pudo generar el backup.'], 500);
        }

        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
        header('Content-Length: ' . filesize($rutaArchivo));
        readfile($rutaArchivo);
        unlink($rutaArchivo);
        exit;
    }

    respond(['ok' => false, 'error' => 'Ruta no encontrada.'], 404);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    // En producción no exponer el mensaje real
    respond(['ok' => false, 'error' => 'Error interno del servidor.'], 500);
}