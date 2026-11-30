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
    $rutasCompartidas = [];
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

    // ── TIC: login ────────────────────────────────────────────────────────────
    if ($path === '/tic/login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_input();
        $password = trim($data['password'] ?? '');
        if ($password === getenv('TIC_PASSWORD')) {
            respond(['ok' => true, 'token' => crear_sesion($pdo, 'tic')]);
        }
        respond(['ok' => false, 'error' => 'Clave incorrecta.'], 401);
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

    // ── Materias por carrera ──────────────────────────────────────────────────
    if ($path === '/materias' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $idCarrera = (int) ($_GET['id_carrera'] ?? 0);
        if ($idCarrera === 0) respond(['ok' => false, 'error' => 'Falta id_carrera.'], 400);
        $stmt = $pdo->prepare("SELECT id_materia, nombre_materia, codigo_materia, formato, cuatrimestre, anio_plan FROM materias WHERE id_carrera = ? AND activa = TRUE ORDER BY anio_plan, nombre_materia");
        $stmt->execute([$idCarrera]);
        respond($stmt->fetchAll());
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
            "SELECT mf.id_mesa, mf.turno, mf.anio, mf.fecha_mesa, mf.hora_mesa, mf.aula, mf.condicion, mf.activa,
                    m.nombre_materia, c.nombre_carrera,
                    COALESCE(d.apellido || ', ' || d.nombre, '') AS docente_nombre,
                    (im.id_inscripcion IS NOT NULL) AS inscripto
             FROM mesas_finales mf
             JOIN materias m ON m.id_materia = mf.id_materia
             JOIN carreras c ON c.id_carrera = m.id_carrera
             LEFT JOIN docentes d ON d.id_docente = mf.id_docente
             LEFT JOIN inscripciones_mesas im ON im.id_mesa = mf.id_mesa AND im.id_estudiante = ?
             -- Mesas abiertas, y también las cerradas del turno actual en las que el alumno
             -- está anotado y todavía no tiene nota (no las de turnos anteriores)
             WHERE (mf.activa = TRUE
                    OR (im.id_inscripcion IS NOT NULL AND im.resultado IS NULL
                        AND (mf.fecha_mesa >= CURRENT_DATE - 45
                             OR (mf.fecha_mesa IS NULL AND mf.anio >= EXTRACT(YEAR FROM CURRENT_DATE)))))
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

    // ── Directivos: login ───────────────────────────────────────────────────
    if ($path === '/directivos/login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data     = json_input();
        $password = trim($data['password'] ?? '');
        if ($password === getenv('DIRECTIVOS_PASSWORD')) {
            respond(['ok' => true, 'token' => crear_sesion($pdo, 'directivos')]);
        }
        respond(['ok' => false, 'error' => 'Clave incorrecta.'], 401);
    }

    respond(['ok' => false, 'error' => 'Ruta no encontrada.'], 404);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    // En producción no exponer el mensaje real
    respond(['ok' => false, 'error' => 'Error interno del servidor.'], 500);
}