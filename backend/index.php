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

try {
    $path = get_path();

    // Todo lo que queda acá son los logins (públicos): el resto ya lo atiende la API nueva (/api/v2)

    // ── Health check ──────────────────────────────────────────────────────────
    if ($path === '/health') {
        respond(['ok' => true, 'service' => 'backend']);
    }

    // ── Carreras ──────────────────────────────────────────────────────────────
    if ($path === '/carreras' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query("SELECT id_carrera, nombre_carrera FROM carreras WHERE activa = TRUE ORDER BY nombre_carrera");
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