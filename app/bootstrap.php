<?php
declare(strict_types=1);

$sessionDir = dirname(__DIR__) . '/storage/sessions';
if (!is_dir($sessionDir)) {
    mkdir($sessionDir, 0777, true);
}
session_save_path($sessionDir);
session_start();
date_default_timezone_set('Europe/Madrid');

const APP_NAME = 'Plan de recuperación';
// Claves y datos de conexion: en app/config.php (no se sube a git).
// En el PC de desarrollo, app/config.local.php (si existe) tiene prioridad:
// sirve para probar con un MySQL local. No subir config.local.php al servidor.
$configFile = is_file(__DIR__ . '/config.local.php') ? __DIR__ . '/config.local.php' : __DIR__ . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Falta app/config.php. Copia app/config.example.php como app/config.php y rellenalo.');
}
require $configFile;
const DEFAULT_MAIL_FROM_NAME = APP_NAME;

function env_value(string $name, string $default = ''): string
{
    $value = getenv($name);
    return $value === false || $value === '' ? $default : $value;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = DEFAULT_MYSQL_HOST;
    $port = DEFAULT_MYSQL_PORT;
    $name = DEFAULT_MYSQL_DATABASE;
    $user = DEFAULT_MYSQL_USER;
    $pass = DEFAULT_MYSQL_PASSWORD;

    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    return $pdo;
}

function init_database(): void
{
    $pdo = db();
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS usuarios (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    apellidos VARCHAR(160) NOT NULL,
    email VARCHAR(180) NOT NULL UNIQUE,
    telefono VARCHAR(30) NULL,
    observaciones VARCHAR(500) NULL,
    password VARCHAR(255) NOT NULL,
    acceso_concedido TINYINT(1) NOT NULL DEFAULT 0,
    role VARCHAR(20) NOT NULL DEFAULT 'USER',
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    ensure_runtime_columns();
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS mensajes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    email VARCHAR(180) NOT NULL,
    mensaje VARCHAR(2000) NOT NULL,
    leido TINYINT(1) NOT NULL DEFAULT 0,
    respondido TINYINT(1) NOT NULL DEFAULT 0,
    archivado TINYINT(1) NOT NULL DEFAULT 0,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS configuracion_web (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email_contacto VARCHAR(180) NOT NULL DEFAULT '',
    direccion_contacto VARCHAR(300) NULL DEFAULT '',
    whatsapp_contacto VARCHAR(40) NULL DEFAULT '',
    mantenimiento_activo TINYINT(1) NOT NULL DEFAULT 0,
    mensaje_mantenimiento VARCHAR(300) NOT NULL DEFAULT 'Estamos haciendo cambios en la web. Vuelve a intentarlo en unos minutos.',
    ultima_copia_descargada DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS historial_admin (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_email VARCHAR(180) NOT NULL,
    accion VARCHAR(80) NOT NULL,
    detalle VARCHAR(500) NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    // Ejercicios marcados como hechos por cada usuario (video_id = id de YouTube en app/videos.php)
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS progreso (
    usuario_id BIGINT UNSIGNED NOT NULL,
    video_id VARCHAR(32) NOT NULL,
    hecho_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (usuario_id, video_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    ensure_runtime_columns();
    $pdo->exec('UPDATE usuarios SET email_verificado=1 WHERE email_verificado=0 AND email_token IS NULL');

    if ((int)$pdo->query('SELECT COUNT(*) FROM configuracion_web')->fetchColumn() === 0) {
        $pdo->exec('INSERT INTO configuracion_web () VALUES ()');
    }

    $adminEmail = env_value('ADMIN_EMAIL', DEFAULT_ADMIN_EMAIL);
    $adminPass = env_value('ADMIN_PASSWORD', DEFAULT_ADMIN_PASSWORD);
    $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE LOWER(email) = LOWER(?)');
    $stmt->execute([$adminEmail]);
    if (!$stmt->fetch()) {
        $insert = $pdo->prepare('INSERT INTO usuarios (nombre, apellidos, email, password, acceso_concedido, role, creado_en, email_verificado) VALUES (?, ?, ?, ?, 1, ?, ?, 1)');
        $insert->execute(['Administrador', 'Plan de recuperación', $adminEmail, password_hash($adminPass, PASSWORD_DEFAULT), 'ADMIN', madrid_now()]);
    }
}

// Carga un archivo de datos (app/videos.php, app/historia.php) que devuelve un array.
// Si alguien abre la web justo mientras se sube el archivo por FTP, PHP puede leerlo
// a medias y OPcache guardar esa version rota; en ese caso se descarta y se vuelve a leer.
function load_data_file(string $file): array
{
    $data = require $file;
    if (!is_array($data) && function_exists('opcache_invalidate')) {
        opcache_invalidate($file, true);
        clearstatcache(true, $file);
        $data = require $file;
    }
    if (!is_array($data)) {
        throw new RuntimeException('No se pudo leer ' . basename($file) . '. Vuelve a cargar la página en unos segundos.');
    }
    return $data;
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function redirect_to(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM usuarios WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function is_admin(?array $user = null): bool
{
    $user = $user ?? current_user();
    return $user && $user['role'] === 'ADMIN';
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect_to('/login');
    }
    return $user;
}

function require_approved_user(): array
{
    $user = require_login();
    if (!(bool)$user['acceso_concedido']) {
        redirect_to('/sin-acceso');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_approved_user();
    if (!is_admin($user)) {
        redirect_to('/sin-acceso');
    }
    return $user;
}

function flash(string $key, ?string $value = null): ?string
{
    if ($value !== null) {
        $_SESSION['flash'][$key] = $value;
        return null;
    }
    $message = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $message;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function check_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) {
        http_response_code(419);
        exit('Sesión caducada. Vuelve atrás e inténtalo de nuevo.');
    }
}

function site_config(): array
{
    $config = db()->query('SELECT * FROM configuracion_web ORDER BY id LIMIT 1')->fetch();
    if (!$config) {
        init_database();
        $config = db()->query('SELECT * FROM configuracion_web ORDER BY id LIMIT 1')->fetch();
    }
    return $config;
}

function whatsapp_url(array $config): string
{
    $digits = preg_replace('/[^0-9]/', '', (string)($config['whatsapp_contacto'] ?? ''));
    return $digits ? 'https://wa.me/' . $digits : '';
}

function admin_log(string $action, string $detail): void
{
    $user = current_user();
    $email = $user['email'] ?? 'admin';
    $stmt = db()->prepare('INSERT INTO historial_admin (admin_email, accion, detalle, creado_en) VALUES (?, ?, ?, ?)');
    $stmt->execute([$email, $action, $detail, madrid_now()]);
}

function ensure_runtime_columns(): void
{
    add_column_if_missing('usuarios', 'reset_token', 'VARCHAR(100) NULL');
    add_column_if_missing('usuarios', 'reset_expira_en', 'DATETIME NULL');
    add_column_if_missing('usuarios', 'ultimo_login_en', 'DATETIME NULL');
    add_column_if_missing('usuarios', 'email_verificado', 'TINYINT(1) NOT NULL DEFAULT 0');
    add_column_if_missing('usuarios', 'email_token', 'VARCHAR(100) NULL');
    add_column_if_missing('mensajes', 'leido', 'TINYINT(1) NOT NULL DEFAULT 0');
    add_column_if_missing('mensajes', 'respondido', 'TINYINT(1) NOT NULL DEFAULT 0');
    add_column_if_missing('mensajes', 'archivado', 'TINYINT(1) NOT NULL DEFAULT 0');
    add_column_if_missing('mensajes', 'prioridad', "VARCHAR(20) NOT NULL DEFAULT 'normal'");
    add_column_if_missing('configuracion_web', 'ultima_copia_descargada', 'DATETIME NULL');
}

function add_column_if_missing(string $table, string $column, string $definition): void
{
    try {
        $stmt = db()->prepare("SHOW COLUMNS FROM `{$table}` LIKE ?");
        $stmt->execute([$column]);
        if (!$stmt->fetch()) {
            db()->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    } catch (Throwable $e) {
        // Some free hosts restrict schema changes at runtime. The app still works
        // except for the feature that needs the missing column.
    }
}

function madrid_now(): string
{
    return date('Y-m-d H:i:s');
}

function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host;
}

function app_email_from(): string
{
    $configured = env_value('MAIL_FROM_EMAIL', DEFAULT_MAIL_FROM_EMAIL);
    if (valid_email($configured)) {
        return $configured;
    }
    $host = preg_replace('/[^a-zA-Z0-9.-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    return 'no-reply@' . ($host ?: 'localhost');
}

function app_email_from_name(): string
{
    return env_value('MAIL_FROM_NAME', DEFAULT_MAIL_FROM_NAME);
}

function send_app_email(string $to, string $subject, string $body): bool
{
    if (!valid_email($to)) {
        return false;
    }
    $brevoKey = env_value('BREVO_API_KEY', DEFAULT_BREVO_API_KEY);
    if ($brevoKey !== '') {
        return send_brevo_email($brevoKey, $to, $subject, $body);
    }
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . app_email_from_name() . ' <' . app_email_from() . '>',
    ];
    return @mail($to, $subject, $body, implode("\r\n", $headers));
}

function send_brevo_email(string $apiKey, string $to, string $subject, string $body): bool
{
    $payload = json_encode([
        'sender' => [
            'name' => app_email_from_name(),
            'email' => app_email_from(),
        ],
        'to' => [
            ['email' => $to],
        ],
        'subject' => $subject,
        'textContent' => $body,
    ], JSON_UNESCAPED_UNICODE);

    if ($payload === false) {
        return false;
    }

    $url = 'https://api.brevo.com/v3/smtp/email';
    $headers = [
        'accept: application/json',
        'api-key: ' . $apiKey,
        'content-type: application/json',
    ];

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $status >= 200 && $status < 300;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $payload,
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ]);
    @file_get_contents($url, false, $context);
    $statusLine = $http_response_header[0] ?? '';
    return preg_match('/\s2\d\d\s/', $statusLine) === 1;
}

function admin_notification_email(): string
{
    $config = site_config();
    $email = trim((string)($config['email_contacto'] ?? ''));
    return valid_email($email) ? $email : DEFAULT_ADMIN_EMAIL;
}

function post_value(string $key): string
{
    return trim((string)($_POST[$key] ?? ''));
}

function valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function page_catalog(): array
{
    return [
        ['tipo' => 'Pública', 'titulo' => 'Inicio', 'descripcion' => 'Página principal de la web.', 'url' => '/index', 'texto' => 'Plan de recuperación fases recursos consejos proceso paso a paso'],
        ['tipo' => 'Pública', 'titulo' => 'Presentación', 'descripcion' => 'Qué es la guía y preguntas frecuentes.', 'url' => '/presentacion', 'texto' => 'Presentacion preguntas frecuentes faq acceso cuenta aprobacion'],
        ['tipo' => 'Pública', 'titulo' => 'Contacto', 'descripcion' => 'Escríbenos si tienes dudas.', 'url' => '/contacto', 'texto' => 'Contacto mensaje email whatsapp dudas'],
        ['tipo' => 'Fases', 'titulo' => 'Fases', 'descripcion' => 'Resumen de todas las fases.', 'url' => '/fases', 'texto' => 'Fases recuperación semana ejercicios organizados'],
        ['tipo' => 'Fases', 'titulo' => 'Fase 0', 'descripcion' => 'Pre-operatorio (Semanas -2 a 0).', 'url' => '/fase0', 'texto' => 'Fase 0 Pre-operatorio Semanas -2 a 0 videos ejercicios'],
        ['tipo' => 'Fases', 'titulo' => 'Fase 1', 'descripcion' => 'Post-operatorio (Semanas 0 a 6).', 'url' => '/fase1', 'texto' => 'Fase 1 Post-operatorio Semanas 0 a 6 videos ejercicios'],
        ['tipo' => 'Fases', 'titulo' => 'Fase 2', 'descripcion' => 'Post-operatorio (Semanas 6 a 8).', 'url' => '/fase2', 'texto' => 'Fase 2 Post-operatorio Semanas 6 a 8 videos ejercicios'],
        ['tipo' => 'Fases', 'titulo' => 'Fase 3', 'descripcion' => 'Post-operatorio (Semanas 8 a 12).', 'url' => '/fase3', 'texto' => 'Fase 3 Post-operatorio Semanas 8 a 12 videos ejercicios'],
        ['tipo' => 'Fases', 'titulo' => 'Fase 4', 'descripcion' => 'Post-operatorio (Semanas 12 a 20).', 'url' => '/fase4', 'texto' => 'Fase 4 Post-operatorio Semanas 12 a 20 videos ejercicios'],
        ['tipo' => 'Fases', 'titulo' => 'Fase 5', 'descripcion' => 'Post-operatorio (Semanas 20 a 24).', 'url' => '/fase5', 'texto' => 'Fase 5 Post-operatorio Semanas 20 a 24 videos ejercicios'],
        ['tipo' => 'Fases', 'titulo' => 'Fase 6', 'descripcion' => 'Post-operatorio (Semanas 24 a 32).', 'url' => '/fase6', 'texto' => 'Fase 6 Post-operatorio Semanas 24 a 32 videos ejercicios'],
        ['tipo' => 'Fases', 'titulo' => 'Fase 7', 'descripcion' => 'Return to train (Semanas 32 a 36).', 'url' => '/fase7', 'texto' => 'Fase 7 Return to train Semanas 32 a 36 videos ejercicios'],
        ['tipo' => 'Fases', 'titulo' => 'Fase 8', 'descripcion' => 'Return to play (Semanas 36 a 40).', 'url' => '/fase8', 'texto' => 'Fase 8 Return to play Semanas 36 a 40 videos ejercicios'],
        ['tipo' => 'Fases', 'titulo' => 'Fase 9', 'descripcion' => 'Return to complete (Semana 40 en adelante).', 'url' => '/fase9', 'texto' => 'Fase 9 Return to complete Semana 40 en adelante videos ejercicios'],
        ['tipo' => 'Recursos', 'titulo' => 'Recursos', 'descripcion' => 'Vídeos, PDFs, enlaces e imágenes.', 'url' => '/recursos', 'texto' => 'Recursos video pdf documento imagen apoyo'],
        ['tipo' => 'Consejos', 'titulo' => 'Consejos', 'descripcion' => 'Consejos sobre ejercicios.', 'url' => '/consejos', 'texto' => 'Consejos ejercicios ayuda seguridad constancia'],
    ];
}
